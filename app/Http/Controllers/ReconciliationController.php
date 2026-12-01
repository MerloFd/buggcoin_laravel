<?php

namespace App\Http\Controllers;

use App\Models\Reconciliation;
use App\Models\Transaction;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

/**
 * The owner's answer to a reconciliation suggestion.
 */
class ReconciliationController extends Controller
{
    public function accept(Reconciliation $reconciliation): RedirectResponse
    {
        abort_if($reconciliation->status !== 'pending', 409);

        $a = $reconciliation->transactionA;
        $b = $reconciliation->transactionB;
        abort_if($a === null || $b === null, 409);

        DB::transaction(function () use ($reconciliation, $a, $b): void {
            if ($reconciliation->kind === Reconciliation::DUPLICATE) {
                // "É o mesmo": the manual entry points to the bank one, the source of truth.
                $a->update(['merged_into_id' => $b->id]);
            } else {
                // Confirmed transfer: both leave the totals.
                $a->update(['is_transfer' => true]);
                $b->update(['is_transfer' => true]);
            }

            $reconciliation->update(['status' => 'accepted', 'decided_at' => Carbon::now()]);

            // Other open suggestions about these two no longer make sense.
            $this->dropOpenSuggestionsOf([$a->id, $b->id], $reconciliation->id);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => $reconciliation->kind === Reconciliation::DUPLICATE
            ? 'Lançamentos unidos. Vale o do banco.'
            : 'Marcado como transferência. Saiu dos totais.']);

        return back();
    }

    public function reject(Reconciliation $reconciliation): RedirectResponse
    {
        abort_if($reconciliation->status !== 'pending', 409);

        // "São diferentes": the pair is never suggested again.
        $reconciliation->update(['status' => 'rejected', 'decided_at' => Carbon::now()]);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Certo, ficam separados.']);

        return back();
    }

    /**
     * @param  list<int>  $ids
     */
    private function dropOpenSuggestionsOf(array $ids, int $except): void
    {
        Reconciliation::query()
            ->pending()
            ->whereKeyNot($except)
            ->where(fn ($q) => $q->whereIn('transaction_a_id', $ids)->orWhereIn('transaction_b_id', $ids))
            ->delete();
    }

    /**
     * Open suggestions, as the Transactions screen shows them.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function pending(): array
    {
        $side = fn (Transaction $t): array => [
            'id' => $t->id,
            'description' => $t->description,
            'date' => $t->occurred_on->format('d/m'),
            'amountCents' => $t->amount_cents,
            'direction' => $t->direction->value,
            'account' => $t->account->name,
            'source' => $t->source->value,
        ];

        return Reconciliation::query()
            ->pending()
            ->with(['transactionA.account', 'transactionB.account'])
            ->orderBy('id')
            ->get()
            ->filter(fn (Reconciliation $r): bool => $r->transactionA !== null && $r->transactionB !== null)
            ->map(fn (Reconciliation $r): array => [
                'id' => $r->id,
                'kind' => $r->kind,
                'a' => $side($r->transactionA),
                'b' => $side($r->transactionB),
            ])
            ->values()
            ->all();
    }
}
