<?php

namespace App\Actions;

use App\Enums\AccountType;
use App\Models\Account;
use App\Models\Transaction;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * "Quanto devo nos próximos meses": open card bills plus the installments still to come.
 *
 * Rules from the data model doc:
 * - An installment counts as paid when that month's transaction exists, so the plan's
 *   progress is the highest installment number the bank has reported.
 * - Total owed = the remaining installments of every plan + the open bill. The open bill
 *   already holds this month's charge, so "remaining" starts after the last one seen.
 */
class Commitments
{
    private const MONTHS_AHEAD = 6;

    /**
     * @return array<string, mixed>
     */
    public function handle(): array
    {
        $bills = Account::query()
            ->with('bankConnection')
            ->where('type', AccountType::CreditCard)
            ->where('balance_cents', '>', 0)
            ->orderBy('id')
            ->get()
            ->map(fn (Account $card): array => [
                'account' => $card->name,
                'bank' => $card->bankConnection->connector_name ?? 'Banco',
                'cents' => $card->balance_cents,
                'dueOn' => $card->bill_due_on?->toDateString(),
                'limitCents' => $card->credit_limit_cents,
            ]);

        $plans = $this->plans();
        $owed = (int) $bills->sum('cents') + (int) $plans->sum('remainingCents');

        return [
            'totalOwedCents' => $owed,
            'bills' => $bills->values()->all(),
            'plans' => $plans->values()->all(),
            'months' => $this->months($bills, $plans),
        ];
    }

    /**
     * One plan per purchase: the latest installment the bank reported tells how far it went.
     *
     * @return Collection<int, array{description: string, category: string|null, installmentCents: int, paid: int, total: int, remaining: int, remainingCents: int, nextOn: string|null, endsOn: string}>
     */
    private function plans(): Collection
    {
        return Transaction::query()
            ->where('installment_total', '>', 1)
            ->get()
            ->groupBy(fn (Transaction $t): string => $t->account_id.'|'.$t->description.'|'.$t->installment_total)
            ->map(function (Collection $charges): array {
                /** @var Transaction $last */
                $last = $charges->sortBy('installment_number')->last();
                $total = (int) $last->installment_total;
                $paid = (int) $last->installment_number;
                $remaining = max(0, $total - $paid);

                return [
                    'description' => $last->description,
                    'category' => $last->category,
                    'installmentCents' => $last->amount_cents,
                    'paid' => $paid,
                    'total' => $total,
                    'remaining' => $remaining,
                    'remainingCents' => $remaining * $last->amount_cents,
                    'nextOn' => $remaining > 0 ? $last->occurred_on->copy()->addMonthNoOverflow()->toDateString() : null,
                    'endsOn' => $last->occurred_on->copy()->addMonthsNoOverflow($remaining)->toDateString(),
                ];
            })
            ->sortBy([['remaining', 'desc'], ['description', 'asc']])
            ->values();
    }

    /**
     * Month by month, starting now: installments falling in each month, plus each open
     * bill in the month it is due.
     *
     * @param  Collection<int, array{account: string, bank: string, cents: int, dueOn: string|null, limitCents: int|null}>  $bills
     * @param  Collection<int, array{description: string, category: string|null, installmentCents: int, paid: int, total: int, remaining: int, remainingCents: int, nextOn: string|null, endsOn: string}>  $plans
     * @return list<array{month: string, installmentsCents: int, billsCents: int, totalCents: int}>
     */
    private function months(Collection $bills, Collection $plans): array
    {
        $start = Carbon::today()->startOfMonth();
        $months = [];

        for ($i = 0; $i < self::MONTHS_AHEAD; $i++) {
            $month = $start->copy()->addMonthsNoOverflow($i);
            $installments = 0;

            foreach ($plans as $plan) {
                for ($k = 1; $k <= $plan['remaining']; $k++) {
                    $charge = Carbon::parse((string) $plan['nextOn'])->addMonthsNoOverflow($k - 1);

                    if ($charge->isSameMonth($month)) {
                        $installments += $plan['installmentCents'];
                    }
                }
            }

            $billsDue = (int) $bills
                ->filter(fn (array $bill): bool => $bill['dueOn'] !== null
                    ? Carbon::parse($bill['dueOn'])->isSameMonth($month)
                    : $i === 0)
                ->sum('cents');

            $months[] = [
                'month' => $month->format('Y-m'),
                'installmentsCents' => $installments,
                'billsCents' => $billsDue,
                'totalCents' => $installments + $billsDue,
            ];
        }

        return $months;
    }
}
