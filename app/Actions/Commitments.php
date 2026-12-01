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
                $thisMonth = Carbon::today()->startOfMonth();
                // Doc rule: an installment is paid when that month's transaction exists. Some
                // banks send the next months ahead, PENDING and dated in the future: those
                // belong to months still to come, so they are still to pay.
                $past = $charges->filter(fn (Transaction $t): bool => $t->occurred_on->copy()->startOfMonth()->lte($thisMonth))->sortBy('installment_number');
                $future = $charges->filter(fn (Transaction $t): bool => $t->occurred_on->copy()->startOfMonth()->gt($thisMonth))->sortBy('installment_number');

                /** @var Transaction $reference */
                $reference = $past->last() ?? $future->first();
                $total = (int) $reference->installment_total;
                $paid = $past->isNotEmpty()
                    ? (int) $reference->installment_number
                    : max(0, (int) $reference->installment_number - 1);
                $remaining = max(0, $total - $paid);

                /** @var Transaction|null $next */
                $next = $future->first();
                $nextOn = match (true) {
                    $remaining === 0 => null,
                    $next !== null => $next->occurred_on->copy(),
                    default => $reference->occurred_on->copy()->addMonthNoOverflow(),
                };

                return [
                    'description' => $reference->description,
                    'category' => $reference->category,
                    'installmentCents' => $reference->amount_cents,
                    'paid' => $paid,
                    'total' => $total,
                    'remaining' => $remaining,
                    'remainingCents' => $remaining * $reference->amount_cents,
                    'nextOn' => $nextOn?->toDateString(),
                    'endsOn' => ($nextOn ?? $reference->occurred_on->copy())
                        ->copy()
                        ->addMonthsNoOverflow(max(0, $remaining - 1))
                        ->toDateString(),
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
