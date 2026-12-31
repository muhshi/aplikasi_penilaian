<?php

namespace App\Filament\Resources\CkpKipapps\Pages;

use App\Filament\Resources\CkpKipapps\CkpKipappResource;
use Filament\Resources\Pages\CreateRecord;

class CreateCkpKipapp extends CreateRecord
{
    protected static string $resource = CkpKipappResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        if (! auth()->user()?->hasRole('super_admin')) {
            $data['user_id'] = auth()->id();
        }

        return $data;
    }
}
