<?php

namespace App\Actions;

use App\Enums\Direction;
use App\Models\Budget;
use Illuminate\Support\Carbon;

/**
 * "Quanto ainda posso gastar": the number of the Início screen.
 *
 * Rules from the data model doc (owner to review the test cases):
 *
 *   livre = entradas do mês − saídas do mês − compromissos ainda a pagar no mês
 *
 * - Transfers and merged entries are out of every total (MonthSummary does it).
 * - Por dia = livre ÷ dias restantes, contando hoje.
 * - Compromissos a pagar = parcelas e contas do mês que ainda não apareceram como
 *   transação: the next installment of each plan, scheduled bank entries and the
 *   monthly repeats still expected this month. The card bill itself is not one:
 *   its purchases were already counted when made, and paying it moves own money.
 * - The limit is a fixed amount per month, independent of income.
 */
class FreeToSpend
{
    public function __construct(
        private readonly MonthSummary $summary,
        private readonly UpcomingItems $upcoming,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function handle(Carbon $month): array
    {
        $month = $month->copy()->startOfMonth();
        $today = Carbon::today();
        $summary = $this->summary->handle($month);
        $isCurrent = (bool) $summary['isCurrent'];

        $commitments = $isCurrent ? $this->toPayThisMonth($today) : [];
        $toPay = array_sum(array_column($commitments, 'cents'));

        $free = (int) $summary['incomeCents'] - (int) $summary['expenseCents'] - $toPay;
        // Remaining days counting today; a closed month has none left.
        $remainingDays = $isCurrent ? $month->daysInMonth - $today->day + 1 : 0;
        $limit = Budget::limitFor($month);

        return [
            'isCurrent' => $isCurrent,
            'freeCents' => $free,
            'remainingDays' => $remainingDays,
            'perDayCents' => $remainingDays > 0 && $free > 0 ? intdiv($free, $remainingDays) : 0,
            'toPayCents' => $toPay,
            'toPay' => $commitments,
            'limitCents' => $limit,
            // What the limit still allows once this month's commitments are paid.
            'limitLeftCents' => $limit === null ? null : $limit - (int) $summary['expenseCents'] - $toPay,
        ];
    }

    /**
     * What is still to be paid this month and has not shown up as a transaction yet.
     *
     * @return list<array{description: string, date: string, cents: int, kind: string}>
     */
    private function toPayThisMonth(Carbon $today): array
    {
        $items = [];

        foreach ($this->upcoming->handle() as $item) {
            $date = $item['date'] ?? null;

            if ($item['kind'] === 'bill'
                || $item['direction'] !== Direction::Out->value
                || ! is_string($date)
                || ! Carbon::parse($date)->isSameMonth($today)) {
                continue;
            }

            $items[] = [
                'description' => $item['description'],
                'date' => $date,
                'cents' => $item['cents'],
                'kind' => $item['kind'],
            ];
        }

        return $items;
    }
}
