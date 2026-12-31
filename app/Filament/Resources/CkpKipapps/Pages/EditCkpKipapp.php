<?php

namespace App\Filament\Resources\CkpKipapps\Pages;

use App\Filament\Resources\CkpKipapps\CkpKipappResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditCkpKipapp extends EditRecord
{
    protected static string $resource = CkpKipappResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $user = auth()->user();

        if (! $user?->hasRole('super_admin')) {
            $data['user_id'] = ($user?->hasRole('ketua_tim') && $this->record?->user_id)
                ? $this->record->user_id
                : auth()->id();
        }

        return $data;
    }
}
