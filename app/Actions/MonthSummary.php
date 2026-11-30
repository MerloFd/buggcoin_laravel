<?php

namespace App\Actions;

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
 * Until reconciliation exists, transfers between own accounts and card bill
 * payments are recognized by category and left out of every total, so a purchase
 * is not counted twice (once on the card, once when the bill is paid).
 */
class MonthSummary
{
    /** Categories Pluggy (pt-BR and en) and the app use for money moving between own accounts. */
    private const TRANSFER_CATEGORIES = ['transferências', 'transferência', 'transfer', 'transfers', 'credit card payment'];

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

        $expenses = $current->filter(fn (Transaction $t): bool => $t->direction === Direction::Out);
        $income = $current->filter(fn (Transaction $t): bool => $t->direction === Direction::In);
        $previousExpenses = $previous->filter(fn (Transaction $t): bool => $t->direction === Direction::Out);

        $spent = (int) $expenses->sum('amount_cents');
        $received = (int) $income->sum('amount_cents');

        // Same point of the previous month, so a half month is never compared with a whole one.
        $previousDaysInMonth = $month->copy()->subMonth()->daysInMonth;
        $comparableDay = min($elapsedDays, $previousDaysInMonth);
        $previousUntilSameDay = (int) $previousExpenses
            ->filter(fn (Transaction $t): bool => $t->occurred_on->day <= $comparableDay)
            ->sum('amount_cents');
        $spentUntilToday = (int) $expenses
            ->filter(fn (Transaction $t): bool => $t->occurred_on->day <= $elapsedDays)
            ->sum('amount_cents');

        $biggest = $expenses->sortByDesc('amount_cents')->first();
        $pending = $current->filter(fn (Transaction $t): bool => $t->status === TransactionStatus::Pending);

        return [
            'isCurrent' => $isCurrent,
            'hasData' => $current->isNotEmpty(),
            'daysInMonth' => $daysInMonth,
            'elapsedDays' => $elapsedDays,
            'incomeCents' => $received,
            'expenseCents' => $spent,
            // Reference for the pace bar while there is no monthly limit yet.
            'previousTotalCents' => (int) $previousExpenses->sum('amount_cents'),
            'balanceCents' => $received - $spent,
            'dailyAverageCents' => $elapsedDays > 0 ? intdiv($spentUntilToday, $elapsedDays) : 0,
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
            'categories' => $this->categories($expenses, $spent),
            'places' => $this->places($expenses),
            'daily' => $this->daily($expenses, $income, $previousExpenses, $daysInMonth, $previousDaysInMonth),
        ];
    }

    /**
     * @return Collection<int, Transaction>
     */
    private function transactions(Carbon $month): Collection
    {
        return Transaction::query()
            ->inMonth($month)
            ->get()
            ->reject(fn (Transaction $t): bool => in_array(
                mb_strtolower((string) $t->pluggy_category),
                self::TRANSFER_CATEGORIES,
                true,
            ))
            ->values();
    }

    /**
     * Top 5 categories plus the rest together, with their share of the spending.
     *
     * @param  Collection<int, Transaction>  $expenses
     * @return list<array{name: string, cents: int, share: int}>
     */
    private function categories(Collection $expenses, int $spent): array
    {
        $totals = $expenses
            ->groupBy(fn (Transaction $t): string => $t->pluggy_category ?? 'Sem categoria')
            ->map(fn (Collection $items): int => (int) $items->sum('amount_cents'))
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
     * @param  Collection<int, Transaction>  $expenses
     * @return list<array{name: string, cents: int, count: int}>
     */
    private function places(Collection $expenses): array
    {
        return array_values($expenses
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
     * Per day: what went out and came in, the running total spent this month and,
     * for comparison, the running total of the previous month on the same day.
     *
     * @param  Collection<int, Transaction>  $expenses
     * @param  Collection<int, Transaction>  $income
     * @param  Collection<int, Transaction>  $previousExpenses
     * @return list<array{day: int, outCents: int, inCents: int, cumulativeCents: int, previousCumulativeCents: int|null}>
     */
    private function daily(Collection $expenses, Collection $income, Collection $previousExpenses, int $daysInMonth, int $previousDaysInMonth): array
    {
        $out = $expenses->groupBy(fn (Transaction $t): int => $t->occurred_on->day)->map->sum('amount_cents');
        $in = $income->groupBy(fn (Transaction $t): int => $t->occurred_on->day)->map->sum('amount_cents');
        $previousOut = $previousExpenses->groupBy(fn (Transaction $t): int => $t->occurred_on->day)->map->sum('amount_cents');

        $days = [];
        $cumulative = 0;
        $previousCumulative = 0;

        for ($day = 1; $day <= $daysInMonth; $day++) {
            $cumulative += (int) ($out[$day] ?? 0);
            $previousCumulative += (int) ($previousOut[$day] ?? 0);

            $days[] = [
                'day' => $day,
                'outCents' => (int) ($out[$day] ?? 0),
                'inCents' => (int) ($in[$day] ?? 0),
                'cumulativeCents' => $cumulative,
                'previousCumulativeCents' => $day <= $previousDaysInMonth ? $previousCumulative : null,
            ];
        }

        return $days;
    }
}
