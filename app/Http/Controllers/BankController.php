<?php

namespace App\Http\Controllers;

use App\Actions\ConnectBank;
use App\Enums\AccountType;
use App\Enums\ConnectionStatus;
use App\Jobs\SyncBankConnection;
use App\Models\BankConnection;
use App\Models\Transaction;
use App\Services\Pluggy\PluggyException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class BankController extends Controller
{
    public function index(): Response
    {
        $connections = BankConnection::query()->with('accounts')->orderBy('id')->get();
        $monthCounts = Transaction::query()
            ->inMonth()
            ->join('accounts', 'accounts.id', '=', 'transactions.account_id')
            ->selectRaw('accounts.bank_connection_id, count(*) as total')
            ->groupBy('accounts.bank_connection_id')
            ->pluck('total', 'accounts.bank_connection_id');

        return Inertia::render('banks/Index', [
            'connections' => $connections->map(fn (BankConnection $connection): array => [
                'id' => $connection->id,
                'name' => $connection->connector_name,
                'logoUrl' => $connection->connector_logo_url,
                'accounts' => $this->accountsLabel($connection),
                'status' => $connection->status->value,
                'lastError' => $connection->last_error,
                'syncEnabled' => $connection->sync_enabled,
                'lastSyncedAt' => $connection->last_synced_at?->toIso8601String(),
                'lastSyncedHuman' => $connection->last_synced_at === null ? null
                    : ($connection->last_synced_at->diffInSeconds(now()) < 60 ? 'agora' : $connection->last_synced_at->diffForHumans()),
                'consentDaysLeft' => $connection->consent_expires_at !== null
                    ? (int) Carbon::today()->diffInDays($connection->consent_expires_at->copy()->startOfDay(), false)
                    : null,
                'monthCount' => (int) ($monthCounts[$connection->id] ?? 0),
            ])->values(),
        ]);
    }

    public function store(Request $request, ConnectBank $connectBank): RedirectResponse
    {
        $request->validate(['item_id' => ['required', 'string', 'max:64']]);

        try {
            $connection = $connectBank->handle($request->string('item_id')->value());
        } catch (PluggyException) {
            throw ValidationException::withMessages(['item_id' => 'Não foi possível consultar o Pluggy agora. Tente de novo.']);
        }

        $this->dispatchSync($connection);
        Inertia::flash('toast', ['type' => 'success', 'message' => "{$connection->connector_name} conectado. Sincronizando…"]);

        return to_route('banks.index');
    }

    public function update(Request $request, BankConnection $bankConnection): RedirectResponse
    {
        $validated = $request->validate(['sync_enabled' => ['required', 'boolean']]);
        $bankConnection->update(['sync_enabled' => $validated['sync_enabled']]);

        return to_route('banks.index');
    }

    public function syncAll(): RedirectResponse
    {
        BankConnection::query()->syncEnabled()->get()->each(fn (BankConnection $connection) => $this->dispatchSync($connection));

        return to_route('banks.index');
    }

    public function sync(BankConnection $bankConnection): RedirectResponse
    {
        $this->dispatchSync($bankConnection);

        return to_route('banks.index');
    }

    private function dispatchSync(BankConnection $connection): void
    {
        // Shown at once, so the button stays disabled until the job finishes.
        $connection->update(['status' => ConnectionStatus::Syncing]);
        SyncBankConnection::dispatch($connection);
    }

    private function accountsLabel(BankConnection $connection): string
    {
        $types = $connection->accounts->map(fn ($account) => $account->type)->unique();
        $labels = [];

        if ($types->contains(AccountType::Checking)) {
            $labels[] = 'Conta corrente';
        }

        if ($types->contains(AccountType::CreditCard)) {
            $labels[] = 'cartão';
        }

        return $labels === [] ? 'Aguardando a primeira sincronização' : ucfirst(implode(' + ', $labels));
    }
}
