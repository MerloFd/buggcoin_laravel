<?php

namespace App\Http\Controllers;

use App\Enums\AccountType;
use App\Enums\Direction;
use App\Enums\TransactionSource;
use App\Enums\TransactionStatus;
use App\Models\Account;
use App\Models\Transaction;
use App\Support\TypedAmount;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * Manual entries: what the bank has not brought yet, or never will (cash).
 */
class ManualEntryController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        // Manual entries live in a "Carteira" account with no bank behind it.
        $wallet = Account::query()->firstOrCreate(
            ['type' => AccountType::Manual, 'bank_connection_id' => null],
            ['name' => 'Carteira', 'balance_cents' => 0],
        );

        Transaction::query()->create([
            'account_id' => $wallet->id,
            'source' => TransactionSource::Manual,
            'status' => TransactionStatus::Posted,
            ...$this->validated($request),
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Lançamento salvo.']);

        return back();
    }

    public function update(Request $request, Transaction $transaction): RedirectResponse
    {
        // Bank transactions come from the bank and are never changed here.
        abort_if($transaction->source !== TransactionSource::Manual, 403);

        $transaction->update($this->validated($request));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Lançamento atualizado.']);

        return back();
    }

    public function destroy(Transaction $transaction): RedirectResponse
    {
        // Bank transactions come from the bank and are never deleted here.
        abort_if($transaction->source !== TransactionSource::Manual, 403);

        $transaction->delete();
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Lançamento excluído.']);

        return back();
    }

    /**
     * @return array{direction: string, amount_cents: int, occurred_on: string, description: string, category: string|null}
     */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'direction' => ['required', Rule::enum(Direction::class)],
            'amount' => ['required', 'string', 'max:20'],
            'description' => ['required', 'string', 'max:120'],
            'category' => ['nullable', 'string', 'max:60'],
            'occurred_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.now()->addYear()->toDateString()],
        ]);

        $category = trim((string) ($data['category'] ?? ''));

        return [
            'direction' => $data['direction'],
            'amount_cents' => TypedAmount::toCents($data['amount']),
            'occurred_on' => $data['occurred_on'],
            'description' => trim($data['description']),
            'category' => $category === '' ? null : $category,
        ];
    }
}
