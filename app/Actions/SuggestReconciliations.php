<?php

namespace App\Actions;

use App\Enums\Direction;
use App\Enums\TransactionSource;
use App\Models\Reconciliation;
use App\Models\Transaction;
use Illuminate\Database\Eloquent\Builder;

/**
 * Looks for reconciliation candidates of a transaction that just came in. It only
 * suggests: nothing changes in the totals until the owner answers.
 *
 * Rules from the data model doc:
 * - Duplicate (bank × manual): opposite source, same direction, amount within
 *   1 cent or 2% (whichever is larger), dates up to 3 days apart. The 2% is of the
 *   bank amount, the source of truth, so the order the two arrive in does not matter.
 * - Transfer between own accounts: an out in one account and an in in another,
 *   the exact same amount, up to 1 day apart.
 * - A pair is suggested once; a rejected pair is never suggested again.
 */
class SuggestReconciliations
{
    public function handle(Transaction $transaction): void
    {
        // Already settled one way or the other: nothing to suggest.
        if ($transaction->merged_into_id !== null || $transaction->movesOwnMoney()) {
            return;
        }

        $this->duplicates($transaction);
        $this->transfers($transaction);
    }

    /**
     * The tolerance of the duplicate rule, in cents: 1 cent or 2%, whichever is larger.
     */
    public static function duplicateTolerance(int $cents): int
    {
        return max(1, intdiv($cents * 2, 100));
    }

    private function duplicates(Transaction $t): void
    {
        // Generous range for the query; the exact rule is checked against the bank amount below.
        $range = self::duplicateTolerance(intdiv($t->amount_cents * 103, 100));
        $isManual = $t->source === TransactionSource::Manual;
        $opposite = $t->source === TransactionSource::Manual ? TransactionSource::Pluggy : TransactionSource::Manual;

        $candidate = $this->near($t, 3)
            ->where('source', $opposite)
            ->where('direction', $t->direction)
            ->whereBetween('amount_cents', [$t->amount_cents - $range, $t->amount_cents + $range])
            ->get()
            ->filter(function (Transaction $c) use ($t, $isManual): bool {
                $bankCents = $isManual ? $c->amount_cents : $t->amount_cents;

                return abs($c->amount_cents - $t->amount_cents) <= self::duplicateTolerance($bankCents);
            })
            // The closest in amount, then in date.
            ->sortBy(fn (Transaction $c): array => [abs($c->amount_cents - $t->amount_cents), abs($c->occurred_on->diffInDays($t->occurred_on))])
            ->first(fn (Transaction $c): bool => ! $c->movesOwnMoney() && ! $this->taken(Reconciliation::DUPLICATE, $c));

        if ($candidate !== null) {
            [$manual, $bank] = $isManual ? [$t, $candidate] : [$candidate, $t];
            $this->suggest(Reconciliation::DUPLICATE, $manual, $bank);
        }
    }

    private function transfers(Transaction $t): void
    {
        $candidate = $this->near($t, 1)
            ->where('account_id', '!=', $t->account_id)
            ->where('direction', $t->direction === Direction::Out ? Direction::In : Direction::Out)
            ->where('amount_cents', $t->amount_cents)
            ->get()
            ->sortBy(fn (Transaction $c): float => abs($c->occurred_on->diffInDays($t->occurred_on)))
            ->first(fn (Transaction $c): bool => ! $c->movesOwnMoney() && ! $this->taken(Reconciliation::TRANSFER, $c));

        if ($candidate !== null) {
            [$out, $in] = $t->direction === Direction::Out ? [$t, $candidate] : [$candidate, $t];
            $this->suggest(Reconciliation::TRANSFER, $out, $in);
        }
    }

    /**
     * Other transactions dated up to $days days from this one.
     *
     * @return Builder<Transaction>
     */
    private function near(Transaction $t, int $days): Builder
    {
        return Transaction::query()
            ->whereKeyNot($t->id)
            ->whereDate('occurred_on', '>=', $t->occurred_on->copy()->subDays($days)->toDateString())
            ->whereDate('occurred_on', '<=', $t->occurred_on->copy()->addDays($days)->toDateString());
    }

    /**
     * A candidate already in an open or accepted suggestion of this kind is not offered again.
     */
    private function taken(string $kind, Transaction $candidate): bool
    {
        return Reconciliation::query()
            ->where('kind', $kind)
            ->whereIn('status', ['pending', 'accepted'])
            ->where(fn (Builder $q) => $q->where('transaction_a_id', $candidate->id)->orWhere('transaction_b_id', $candidate->id))
            ->exists();
    }

    private function suggest(string $kind, Transaction $a, Transaction $b): void
    {
        // firstOrCreate: a rejected pair stays rejected and is never suggested again.
        Reconciliation::query()->firstOrCreate(
            ['kind' => $kind, 'transaction_a_id' => $a->id, 'transaction_b_id' => $b->id],
            ['status' => 'pending'],
        );
    }
}
