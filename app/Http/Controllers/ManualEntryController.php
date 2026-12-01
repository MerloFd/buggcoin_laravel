<?php

namespace App\Http\Controllers;

use App\Enums\AccountType;
use App\Enums\Direction;
use App\Enums\TransactionSource;
use App\Enums\TransactionStatus;
use App\Models\Account;
use App\Models\Transaction;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * Manual entries: what the bank has not brought yet, or never will (cash).
 */
class ManualEntryController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'direction' => ['required', Rule::enum(Direction::class)],
            'amount' => ['required', 'string', 'max:20'],
            'description' => ['required', 'string', 'max:120'],
            'category' => ['nullable', 'string', 'max:60'],
            'occurred_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.now()->addYear()->toDateString()],
        ]);

        $cents = $this->cents($data['amount']);

        // Manual entries live in a "Carteira" account with no bank behind it.
        $wallet = Account::query()->firstOrCreate(
            ['type' => AccountType::Manual, 'bank_connection_id' => null],
            ['name' => 'Carteira', 'balance_cents' => 0],
        );

        Transaction::query()->create([
            'account_id' => $wallet->id,
            'source' => TransactionSource::Manual,
            'direction' => $data['direction'],
            'amount_cents' => $cents,
            'occurred_on' => $data['occurred_on'],
            'description' => trim($data['description']),
            'category' => isset($data['category']) && trim($data['category']) !== '' ? trim($data['category']) : null,
            'status' => TransactionStatus::Posted,
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Lançamento salvo.']);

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
     * "52,90", "1.234,56", "R$ 10" or "10.5" → integer cents, never through a float.
     */
    private function cents(string $amount): int
    {
        $clean = preg_replace('/[^\d,.]/', '', $amount) ?? '';

        // The last separator followed by 1–2 digits is the decimal one; the others group thousands.
        if (preg_match('/^(.*?)[,.](\d{1,2})$/', $clean, $parts) === 1) {
            $whole = preg_replace('/\D/', '', $parts[1]) ?? '';
            $fraction = str_pad($parts[2], 2, '0');
        } else {
            $whole = preg_replace('/\D/', '', $clean) ?? '';
            $fraction = '00';
        }

        $cents = (int) (($whole === '' ? '0' : $whole).$fraction);

        if ($cents <= 0 || $cents > 99_999_999_99) {
            throw ValidationException::withMessages(['amount' => 'Informe um valor maior que zero.']);
        }

        return $cents;
    }
}
