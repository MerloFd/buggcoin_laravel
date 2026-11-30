<?php

namespace App\Jobs;

use App\Actions\SyncBank;
use App\Enums\ConnectionStatus;
use App\Models\BankConnection;
use App\Services\Pluggy\PluggyException;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Syncs one bank connection. Runs on the database queue, one at a time per connection.
 */
class SyncBankConnection implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** Release the unique lock if a worker dies mid-sync. */
    public int $uniqueFor = 600;

    public function __construct(public BankConnection $bankConnection) {}

    public function uniqueId(): string
    {
        return (string) $this->bankConnection->id;
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [30, 120];
    }

    public function handle(SyncBank $sync): void
    {
        $this->bankConnection->update(['status' => ConnectionStatus::Syncing]);

        $partial = $sync->handle($this->bankConnection);

        $this->bankConnection->update([
            'status' => ConnectionStatus::Synced,
            'last_error' => $partial ? 'partial' : null,
            'last_synced_at' => now(),
        ]);
    }

    /**
     * After the last attempt: record a code, never the provider's text, and keep
     * last_synced_at and every transaction as they were.
     */
    public function failed(?Throwable $exception): void
    {
        $this->bankConnection->update([
            'status' => ConnectionStatus::Error,
            'last_error' => self::errorCode($exception),
        ]);
    }

    public static function errorCode(?Throwable $exception): string
    {
        if (! $exception instanceof PluggyException) {
            return 'provider_error';
        }

        return match (true) {
            $exception->codeDescription === 'CONSENT_EXPIRED' => 'consent_expired',
            in_array($exception->status, [401, 403], true) => 'auth_failed',
            $exception->status === 429 => 'rate_limited',
            default => 'provider_error',
        };
    }
}
