<?php

namespace App\Console\Commands;

use App\Actions\ConnectBank;
use App\Jobs\SyncBankConnection;
use App\Models\BankConnection;
use App\Services\Pluggy\FakePluggyClient;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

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

        return self::SUCCESS;
    }
}
