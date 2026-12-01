<?php

namespace App\Actions;

use App\Enums\AccountType;
use App\Enums\Direction;
use App\Enums\TransactionStatus;
use App\Models\Transaction;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Descriptive numbers of one month for the Início screen: what came in, what went
 * out, where it went and how it compares with the month before.
 *
 * Not the "saldo livre" rule (income − spending − commitments still to pay): that
 * one waits for the owner's test cases.
 *
 * What counts:
 * - Card bill payments and transfers between own accounts are left out of every
 *   total (Transaction::movesOwnMoney), so a purchase is not counted twice.
 * - Money back on a card (refund, cashback) reduces spending; it is not income.
 * - Only what already happened: entries dated after today (scheduled payments,
 *   future installments) are not spent yet.
 * - Pending purchases are spending, shown separately because they can still change.
 */
class MonthSummary
{
    /**
     * @return array<string, mixed>
     */
    public function handle(Carbon $month): array
    {
        $month = $month->copy()->startOfMonth();
        $today = Carbon::today();
        $isCurrent = $month->isSameMonth($today);
        $daysInMonth = $month->daysInMonth;
        // Elapsed days: up to today in the current month, the whole month otherwise.
        $elapsedDays = $isCurrent ? $today->day : $daysInMonth;

        $current = $this->transactions($month);
        $previous = $this->transactions($month->copy()->subMonth());

        // Spending: purchases (+) and money back on a card (−).
        $spending = $current->filter(fn (Transaction $t): bool => $this->spendingSign($t) !== 0);
        $purchases = $current->filter(fn (Transaction $t): bool => $t->direction === Direction::Out);
        $income = $current->filter(fn (Transaction $t): bool => $t->direction === Direction::In && $this->spendingSign($t) === 0);
        $previousSpending = $previous->filter(fn (Transaction $t): bool => $this->spendingSign($t) !== 0);

        $spent = $this->net($spending);
        $received = (int) $income->sum('amount_cents');

        // Same point of the previous month, so a half month is never compared with a whole one.
        $previousDaysInMonth = $month->copy()->subMonth()->daysInMonth;
        $comparableDay = min($elapsedDays, $previousDaysInMonth);
        $previousUntilSameDay = $this->net($previousSpending->filter(fn (Transaction $t): bool => $t->occurred_on->day <= $comparableDay));
        $spentUntilToday = $this->net($spending->filter(fn (Transaction $t): bool => $t->occurred_on->day <= $elapsedDays));

        $biggest = $purchases->sortByDesc('amount_cents')->first();
        $pending = $purchases->filter(fn (Transaction $t): bool => $t->status === TransactionStatus::Pending);

        return [
            'isCurrent' => $isCurrent,
            'hasData' => $current->isNotEmpty(),
            'daysInMonth' => $daysInMonth,
            'elapsedDays' => $elapsedDays,
            'incomeCents' => $received,
            'expenseCents' => $spent,
            // Reference for the pace bar while there is no monthly limit yet.
            'previousTotalCents' => $this->net($previousSpending),
            'balanceCents' => $received - $spent,
            'dailyAverageCents' => $elapsedDays > 0 ? intdiv($spentUntilToday, $elapsedDays) : 0,
            // Part of the spending that can still change before the bill closes.
            'pending' => ['count' => $pending->count(), 'cents' => (int) $pending->sum('amount_cents')],
            'comparison' => [
                'day' => $comparableDay,
                'currentCents' => $spentUntilToday,
                'previousCents' => $previousUntilSameDay,
                // Null when there is nothing to compare with.
                'percent' => $previousUntilSameDay > 0
                    ? (int) round(($spentUntilToday - $previousUntilSameDay) * 100 / $previousUntilSameDay)
                    : null,
            ],
            'biggestExpense' => $biggest === null ? null : [
                'description' => $biggest->description,
                'cents' => $biggest->amount_cents,
                'date' => $biggest->occurred_on->toDateString(),
            ],
            'categories' => $this->categories($spending, $spent),
            'places' => $this->places($purchases),
            'daily' => $this->daily($spending, $income, $previousSpending, $daysInMonth, $previousDaysInMonth),
        ];
    }

    /**
     * What already happened in the month, without money moving between own accounts.
     *
     * @return Collection<int, Transaction>
     */
    private function transactions(Carbon $month): Collection
    {
        return Transaction::query()
            ->with('account')
            ->inMonth($month)
            ->whereDate('occurred_on', '<=', Carbon::today()->toDateString())
            ->get()
            ->reject(fn (Transaction $t): bool => $t->movesOwnMoney())
            ->values();
    }

    /**
     * +1 for a purchase, −1 for money back on a card, 0 for income.
     */
    private function spendingSign(Transaction $t): int
    {
        if ($t->direction === Direction::Out) {
            return 1;
        }

        return $t->account->type === AccountType::CreditCard ? -1 : 0;
    }

    /**
     * Purchases minus refunds, never below zero.
     *
     * @param  Collection<int, Transaction>  $spending
     */
    private function net(Collection $spending): int
    {
        return max(0, (int) $spending->sum(fn (Transaction $t): int => $this->spendingSign($t) * $t->amount_cents));
    }

    /**
     * Top 5 categories plus the rest together, with their share of the spending.
     * A refund lowers its own category.
     *
     * @param  Collection<int, Transaction>  $spending
     * @return list<array{name: string, cents: int, share: int}>
     */
    private function categories(Collection $spending, int $spent): array
    {
        $totals = $spending
            ->groupBy(fn (Transaction $t): string => $t->category ?? 'Sem categoria')
            ->map(fn (Collection $items): int => $this->net($items))
            ->filter(fn (int $cents): bool => $cents > 0)
            ->sortDesc();

        $top = $totals->take(5);
        $rest = (int) $totals->skip(5)->sum();

        if ($rest > 0) {
            $top->put('Outras', $rest);
        }

        return array_values($top
            ->map(fn (int $cents, string $name): array => [
                'name' => $name,
                'cents' => $cents,
                'share' => $spent > 0 ? (int) round($cents * 100 / $spent) : 0,
            ])
            ->all());
    }

    /**
     * Where the money went most often: top 5 descriptions by total.
     *
     * @param  Collection<int, Transaction>  $purchases
     * @return list<array{name: string, cents: int, count: int}>
     */
    private function places(Collection $purchases): array
    {
        return array_values($purchases
            ->groupBy('description')
            ->map(fn (Collection $items, string $name): array => [
                'name' => $name,
                'cents' => (int) $items->sum('amount_cents'),
                'count' => $items->count(),
            ])
            ->sortByDesc('cents')
            ->take(5)
            ->all());
    }

    /**
     * Per day: what was spent (purchases minus refunds) and what came in, the running
     * total spent this month and, for comparison, the previous month's on the same day.
     *
     * @param  Collection<int, Transaction>  $spending
     * @param  Collection<int, Transaction>  $income
     * @param  Collection<int, Transaction>  $previousSpending
     * @return list<array{day: int, outCents: int, inCents: int, cumulativeCents: int, previousCumulativeCents: int|null}>
     */
    private function daily(Collection $spending, Collection $income, Collection $previousSpending, int $daysInMonth, int $previousDaysInMonth): array
    {
        $byDay = fn (Collection $items): Collection => $items->groupBy(fn (Transaction $t): int => $t->occurred_on->day);
        $out = $byDay($spending)->map(fn (Collection $items): int => (int) $items->sum(fn (Transaction $t): int => $this->spendingSign($t) * $t->amount_cents));
        $in = $byDay($income)->map(fn (Collection $items): int => (int) $items->sum('amount_cents'));
        $previousOut = $byDay($previousSpending)->map(fn (Collection $items): int => (int) $items->sum(fn (Transaction $t): int => $this->spendingSign($t) * $t->amount_cents));

        $days = [];
        $cumulative = 0;
        $previousCumulative = 0;

        for ($day = 1; $day <= $daysInMonth; $day++) {
            $cumulative += (int) ($out[$day] ?? 0);
            $previousCumulative += (int) ($previousOut[$day] ?? 0);

            $days[] = [
                'day' => $day,
                'outCents' => max(0, (int) ($out[$day] ?? 0)),
                'inCents' => (int) ($in[$day] ?? 0),
                'cumulativeCents' => max(0, $cumulative),
                'previousCumulativeCents' => $day <= $previousDaysInMonth ? max(0, $previousCumulative) : null,
            ];
        }

        return $days;
    }
}
