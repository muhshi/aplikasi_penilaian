<?php

namespace App\Observers;

use App\Models\Pegawai;
use App\Models\User;

class PegawaiObserver
{
    /**
     * Handle the Pegawai "creating" event.
     */
    public function creating(Pegawai $pegawai): void
    {
        // Link user_id ditangani secara eksplisit oleh UI/Command/SyncService.
    }

    /**
     * Handle the Pegawai "saved" event (created or updated).
     */
    public function saved(Pegawai $pegawai): void
    {
        if (! $pegawai->user_id) {
            return;
        }

        $user = User::find($pegawai->user_id);
        if (! $user) {
            return;
        }

        $updates = array_filter([
            'nip' => $pegawai->nip,
            'jabatan' => $pegawai->jabatan,
        ], static fn ($value): bool => $value !== null && $value !== '');

        if ($updates !== []) {
            $user->update($updates);
        }
    }
}
