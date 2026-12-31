<?php

namespace App\Observers;

use App\Models\PeriodeTahun;
use App\Support\PeriodeHelper;

class PeriodeTahunObserver
{
    /**
     * Handle the PeriodeTahun "saving" event.
     */
    public function saving(PeriodeTahun $periodeTahun): void
    {
        if ($periodeTahun->is_active) {
            PeriodeTahun::query()
                ->when($periodeTahun->exists, fn ($query) => $query->where('id', '!=', $periodeTahun->id))
                ->update(['is_active' => false]);
        }
    }

    /**
     * Handle the PeriodeTahun "saved" event.
     */
    public function saved(PeriodeTahun $periodeTahun): void
    {
        PeriodeHelper::clearCache();
    }

    /**
     * Handle the PeriodeTahun "deleted" event.
     */
    public function deleted(PeriodeTahun $periodeTahun): void
    {
        PeriodeHelper::clearCache();
    }
}
