<?php

namespace App\Console\Commands;

use App\Actions\ConnectBank;
use App\Enums\AccountType;
use App\Enums\Direction;
use App\Enums\TransactionSource;
use App\Jobs\SyncBankConnection;
use App\Models\Account;
use App\Models\BankConnection;
use App\Models\Transaction;
use App\Services\Pluggy\FakePluggyClient;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

#[Signature('bank:demo')]
#[Description('Conecta e sincroniza os bancos fictícios do Pluggy simulado (PLUGGY_FAKE=true)')]
class DemoBanksCommand extends Command
{
    public function handle(ConnectBank $connectBank): int
    {
        if (! config('services.pluggy.fake') || app()->isProduction()) {
            $this->error('Ligue PLUGGY_FAKE=true no .env (fora de produção) para usar os bancos fictícios.');

            return self::FAILURE;
        }

        foreach ([FakePluggyClient::ITEM_ALFA, FakePluggyClient::ITEM_BETA] as $itemId) {
            $connection = BankConnection::query()->where('pluggy_item_id', $itemId)->first()
                ?? $connectBank->handle($itemId);

            SyncBankConnection::dispatchSync($connection);
            $count = $connection->accounts()->withCount('transactions')->get()->sum('transactions_count');
            $this->info("{$connection->connector_name}: {$count} transações.");
        }

        $this->typeOneByHand();

        return self::SUCCESS;
    }

    /**
     * A purchase also typed by hand, rounded to whole reais as people do: reconciliation
     * suggests it as a duplicate. Only once, while there is no manual entry yet.
     */
    private function typeOneByHand(): void
    {
        if (Transaction::query()->where('source', TransactionSource::Manual)->exists()) {
            return;
        }

        $purchase = Transaction::query()
            ->where('source', TransactionSource::Pluggy)
            ->where('direction', Direction::Out)
            ->where('category', 'Mercado')
            ->where('amount_cents', '>=', 3000)
            ->whereDate('occurred_on', '<=', Carbon::today()->toDateString())
            ->orderByDesc('occurred_on')
            ->first();

        if ($purchase === null) {
            return;
        }

        $wallet = Account::query()->firstOrCreate(
            ['type' => AccountType::Manual, 'bank_connection_id' => null],
            ['name' => 'Carteira', 'balance_cents' => 0],
        );

        Transaction::query()->create([
            'account_id' => $wallet->id,
            'source' => TransactionSource::Manual,
            'direction' => Direction::Out,
            'amount_cents' => (int) (round($purchase->amount_cents / 100) * 100),
            'occurred_on' => $purchase->occurred_on->toDateString(),
            'description' => 'Mercado',
            'category' => 'Mercado',
        ]);

        $this->info('Lançamento manual de exemplo criado (vira sugestão de duplicata).');
    }
}
