<?php

namespace App\Actions;

use App\Enums\AccountType;
use App\Enums\Direction;
use App\Enums\TransactionSource;
use App\Enums\TransactionStatus;
use App\Models\Account;
use App\Models\BankConnection;
use App\Models\Transaction;
use App\Services\Pluggy\PluggyClient;
use App\Services\Pluggy\PluggyException;
use App\Services\Pluggy\PluggyTransactionMapper;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Pulls accounts and transactions of one connection from Pluggy and stores them
 * idempotently. Never deletes anything.
 */
class SyncBank
{
    /** Every sync re-reads this many days: late arrivals and pending → posted. */
    private const WINDOW_DAYS = 90;

    /** Minimum description similarity for a recreated transaction (percent). */
    private const TWIN_SIMILARITY = 70;

    public function __construct(
        private readonly PluggyClient $pluggy,
        private readonly PluggyTransactionMapper $mapper,
    ) {}

    /**
     * @return bool true when some transactions could not be stored (partial sync)
     */
    public function handle(BankConnection $connection): bool
    {
        $item = $this->pluggy->item($connection->pluggy_item_id);
        $this->recordConsent($connection, $item['consentExpiresAt'] ?? null);

        if ($connection->consent_expires_at?->isPast()) {
            // Pluggy answers empty lists after it expires: stop instead of reading "nothing".
            throw new PluggyException('Meu Pluggy authorization expired.', codeDescription: 'CONSENT_EXPIRED');
        }

        $partial = false;
        $dateFrom = Carbon::today()->subDays(self::WINDOW_DAYS)->toDateString();

        foreach ($this->pluggy->accounts($connection->pluggy_item_id) as $data) {
            $type = match ($data['subtype'] ?? null) {
                'CHECKING_ACCOUNT' => AccountType::Checking,
                'CREDIT_CARD' => AccountType::CreditCard,
                default => null, // Savings and investments stay out of this change.
            };
            $pluggyAccountId = $data['id'] ?? null;

            if ($type === null || ! is_string($pluggyAccountId)) {
                continue;
            }

            $account = $this->storeAccount($connection, $type, $pluggyAccountId, $data);
            $transactions = $this->pluggy->transactions($pluggyAccountId, $dateFrom);
            $partial = $this->storeTransactions($account, $transactions) || $partial;
        }

        return $partial;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function storeAccount(BankConnection $connection, AccountType $type, string $pluggyAccountId, array $data): Account
    {
        $name = $data['marketingName'] ?? $data['name'] ?? null;
        $balance = $data['balance'] ?? 0;
        $limit = data_get($data, 'creditData.creditLimit');
        // Account.creditData.balanceDueDate: when the open bill is due (the bank's calendar day).
        $dueDate = data_get($data, 'creditData.balanceDueDate');

        return Account::query()->updateOrCreate(['pluggy_account_id' => $pluggyAccountId], [
            'bill_due_on' => is_string($dueDate) && preg_match('/^\d{4}-\d{2}-\d{2}/', $dueDate) === 1 ? substr($dueDate, 0, 10) : null,
            'bank_connection_id' => $connection->id,
            'type' => $type,
            'name' => is_string($name) && $name !== '' ? $name : $type->label(),
            // Signed on purpose: a balance is a position.
            'balance_cents' => is_numeric($balance) ? (int) round((float) $balance * 100) : 0,
            'credit_limit_cents' => is_numeric($limit) ? (int) round(abs((float) $limit) * 100) : null,
        ]);
    }

    /**
     * @param  list<array<string, mixed>>  $transactions
     * @return bool true when at least one transaction was skipped
     */
    private function storeTransactions(Account $account, array $transactions): bool
    {
        $skipped = false;
        $batchIds = array_values(array_filter(array_map(
            fn (array $transaction): mixed => $transaction['id'] ?? null,
            $transactions,
        ), 'is_string'));
        $claimed = [];

        DB::transaction(function () use ($account, $transactions, $batchIds, &$claimed, &$skipped): void {
            foreach ($transactions as $data) {
                $pluggyId = $data['id'] ?? null;
                $attributes = $this->mapper->map($data);

                if (! is_string($pluggyId) || $attributes === null) {
                    $skipped = true;

                    continue;
                }

                $existing = Transaction::query()->where('pluggy_transaction_id', $pluggyId)->first()
                    ?? $this->findTwin($account, $attributes, $batchIds, $claimed);

                if ($existing === null) {
                    Transaction::query()->create($attributes + [
                        'account_id' => $account->id,
                        'source' => TransactionSource::Pluggy,
                        'pluggy_transaction_id' => $pluggyId,
                    ]);

                    continue;
                }

                $claimed[] = $existing->id;

                // A settled row never goes back to pending through a recreated id.
                if ($existing->pluggy_transaction_id !== $pluggyId
                    && $existing->status === TransactionStatus::Posted
                    && $attributes['status'] === TransactionStatus::Pending) {
                    continue;
                }

                $existing->update($attributes + ['pluggy_transaction_id' => $pluggyId]);
            }
        });

        return $skipped;
    }

    /**
     * A row Pluggy deleted and recreated with a new id: same account, day, amount and
     * direction, the other status, a similar description, and an id absent from this read.
     *
     * @param  array{direction: Direction, amount_cents: int, occurred_on: string, description: string, status: TransactionStatus}  $attributes
     * @param  list<string>  $batchIds
     * @param  list<int>  $claimed
     */
    private function findTwin(Account $account, array $attributes, array $batchIds, array $claimed): ?Transaction
    {
        return Transaction::query()
            ->where('account_id', $account->id)
            ->where('source', TransactionSource::Pluggy)
            ->whereDate('occurred_on', $attributes['occurred_on'])
            ->where('amount_cents', $attributes['amount_cents'])
            ->where('direction', $attributes['direction'])
            ->where('status', '!=', $attributes['status'])
            ->whereNotIn('pluggy_transaction_id', $batchIds)
            ->whereNotIn('id', $claimed)
            ->orderBy('id')
            ->get()
            ->first(fn (Transaction $candidate): bool => $this->similar($candidate->description, $attributes['description']));
    }

    private function similar(string $a, string $b): bool
    {
        $a = Str::of($a)->ascii()->lower()->replaceMatches('/[^a-z0-9]/', '')->value();
        $b = Str::of($b)->ascii()->lower()->replaceMatches('/[^a-z0-9]/', '')->value();

        if ($a === '' || $b === '') {
            return false;
        }

        // Banks often only append to the description ("iFood" → "IFOOD *RESTAURANTE").
        if (str_contains($a, $b) || str_contains($b, $a)) {
            return true;
        }

        similar_text($a, $b, $percent);

        return $percent >= self::TWIN_SIMILARITY;
    }

    private function recordConsent(BankConnection $connection, mixed $consentExpiresAt): void
    {
        $connection->update([
            'consent_expires_at' => is_string($consentExpiresAt)
                ? Carbon::parse($consentExpiresAt)->setTimezone(config()->string('app.timezone'))
                : null,
        ]);
    }
}
