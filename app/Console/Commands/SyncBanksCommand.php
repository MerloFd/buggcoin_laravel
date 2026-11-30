<?php

namespace App\Console\Commands;

use App\Jobs\SyncBankConnection;
use App\Models\BankConnection;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

#[Signature('bank:sync {--now : Sincroniza agora, sem passar pela fila}')]
#[Description('Sincroniza as conexões com o sync ligado')]
class SyncBanksCommand extends Command
{
    public function handle(): int
    {
        $connections = BankConnection::query()->syncEnabled()->get();

        if ($connections->isEmpty()) {
            $this->info('Nenhuma conexão com o sync ligado.');

            return self::SUCCESS;
        }

        $failed = 0;

        foreach ($connections as $connection) {
            if (! $this->option('now')) {
                SyncBankConnection::dispatch($connection);
                $this->line("Na fila: {$connection->connector_name}.");

                continue;
            }

            try {
                SyncBankConnection::dispatchSync($connection);
                $this->info("Sincronizado: {$connection->connector_name}.");
            } catch (Throwable $exception) {
                $failed++;
                $this->error("Falhou: {$connection->connector_name} ({$connection->fresh()?->last_error}).");
            }
        }

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
