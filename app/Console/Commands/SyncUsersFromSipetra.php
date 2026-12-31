<?php

namespace App\Console\Commands;

use App\Services\SipetraSyncService;
use Illuminate\Console\Command;

class SyncUsersFromSipetra extends Command
{
    protected $signature = 'sync:users {--full : Abaikan timestamp, sync semua data}';

    protected $description = 'Sinkronisasi master data pengguna (pegawai) dari Sipetra';

    public function handle(SipetraSyncService $syncService): int
    {
        $full = (bool) $this->option('full');
        $this->info($full ? 'Menjalankan full sync dari SIPETRA...' : 'Menjalankan incremental sync dari SIPETRA...');

        $result = $syncService->syncAllFromApi($full);

        if (! $result['success']) {
            $this->error($result['message']);

            return self::FAILURE;
        }

        $this->info($result['message']);

        return self::SUCCESS;
    }
}
