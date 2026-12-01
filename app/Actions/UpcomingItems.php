<?php

namespace App\Actions;

use App\Enums\AccountType;
use App\Enums\Direction;
use App\Models\Account;
use App\Models\Transaction;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * "O que vem aí": what is expected in the next 30 days.
 *
 * - Open card bills: the card balance Pluggy reports.
 * - Bank transactions dated in the future (scheduled payments, future installments).
 * - Probable repeats: a description seen in at least 2 of the last 3 months,
 *   on a similar day, that has not happened yet this cycle.
 *
 * Descriptive only: none of this enters any total.
 */
class UpcomingItems
{
    private const WINDOW_DAYS = 30;

    /**
     * @return list<array{kind: string, description: string, date: string|null, cents: int, direction: string, category: string|null}>
     */
    public function handle(): array
    {
        $today = Carbon::today();
        $until = $today->copy()->addDays(self::WINDOW_DAYS);

        $bills = Account::query()
            ->where('type', AccountType::CreditCard)
            ->where('balance_cents', '>', 0)
            ->get()
            ->map(fn (Account $card): array => [
                'kind' => 'bill',
                'description' => "Fatura {$card->name}",
                'date' => null,
                'cents' => $card->balance_cents,
                'direction' => Direction::Out->value,
                'category' => null,
            ]);

        $scheduled = Transaction::query()
            ->whereDate('occurred_on', '>', $today->toDateString())
            ->whereDate('occurred_on', '<=', $until->toDateString())
            // Future installments appear once, as 'installment', from the plan.
            ->where(fn ($q) => $q->whereNull('installment_total')->orWhere('installment_total', '<=', 1))
            ->orderBy('occurred_on')
            ->get()
            ->map(fn (Transaction $t): array => [
                'kind' => 'scheduled',
                'description' => $t->description,
                'date' => $t->occurred_on->toDateString(),
                'cents' => $t->amount_cents,
                'direction' => $t->direction->value,
                'category' => $t->category,
            ]);

        $items = $bills
            ->concat($scheduled)
            ->concat($this->probableRepeats($today, $until))
            ->concat($this->nextInstallments($today, $until))
            ->sortBy(fn (array $item): string => $item['date'] ?? '0000-00-00')
            ->values()
            ->all();

        return array_values($items);
    }

    /**
     * @return Collection<int, array{kind: string, description: string, date: string, cents: int, direction: string, category: string|null}>
     */
    private function probableRepeats(Carbon $today, Carbon $until): Collection
    {
        $since = $today->copy()->subMonthsNoOverflow(3)->startOfMonth();

        return Transaction::query()
            ->whereDate('occurred_on', '>=', $since->toDateString())
            ->whereDate('occurred_on', '<=', $today->toDateString())
            ->get()
            ->reject(fn (Transaction $t): bool => $t->movesOwnMoney())
            // Installments are not guessed: the bank says exactly which one comes next.
            ->reject(fn (Transaction $t): bool => ($t->installment_total ?? 0) > 1)
            ->groupBy(fn (Transaction $t): string => $t->direction->value.'|'.$t->description)
            ->map(function (Collection $items) use ($today, $until): ?array {
                /** @var Transaction $last */
                $last = $items->sortBy('occurred_on')->last();
                $months = $items->map(fn (Transaction $t): string => $t->occurred_on->format('Y-m'))->unique();
                $days = $items->map(fn (Transaction $t): int => $t->occurred_on->day);

                // Monthly habit: at least 2 different months, always around the same day.
                if ($months->count() < 2 || $days->max() - $days->min() > 3) {
                    return null;
                }

                $next = $last->occurred_on->copy()->addMonthNoOverflow();

                if ($next->lte($today) || $next->gt($until)) {
                    return null;
                }

                return [
                    'kind' => 'probable',
                    'description' => $last->description,
                    'date' => $next->toDateString(),
                    'cents' => (int) round($items->avg('amount_cents') ?? 0),
                    'direction' => $last->direction->value,
                    'category' => $last->category,
                ];
            })
            ->filter()
            ->values();
    }

    /**
     * The next charge of each purchase in installments, from what the bank reported.
     *
     * @return Collection<int, array{kind: string, description: string, date: string, cents: int, direction: string, category: string|null, installment: string}>
     */
    private function nextInstallments(Carbon $today, Carbon $until): Collection
    {
        /** @var list<array{description: string, category: string|null, installmentCents: int, paid: int, total: int, nextOn: string|null}> $plans */
        $plans = app(Commitments::class)->handle()['plans'];

        return collect($plans)
            ->filter(fn (array $plan): bool => $plan['nextOn'] !== null
                && Carbon::parse($plan['nextOn'])->gt($today)
                && Carbon::parse($plan['nextOn'])->lte($until))
            ->map(fn (array $plan): array => [
                'kind' => 'installment',
                'description' => $plan['description'],
                'date' => (string) $plan['nextOn'],
                'cents' => $plan['installmentCents'],
                'direction' => Direction::Out->value,
                'category' => $plan['category'],
                'installment' => ($plan['paid'] + 1).' de '.$plan['total'],
            ])
            ->values();
    }
}
