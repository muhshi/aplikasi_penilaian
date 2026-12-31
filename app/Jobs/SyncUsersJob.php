<?php

namespace App\Jobs;

use App\Services\SipetraSyncService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class SyncUsersJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(
        public bool $full = false
    ) {}

    public function handle(SipetraSyncService $syncService): void
    {
        $syncService->syncAllFromApi($this->full);
    }
}
