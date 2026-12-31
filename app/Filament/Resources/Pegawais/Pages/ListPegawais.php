<?php

namespace App\Filament\Resources\Pegawais\Pages;

use App\Filament\Resources\Pegawais\PegawaiResource;
use App\Services\SipetraSyncService;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;

class ListPegawais extends ListRecords
{
    protected static string $resource = PegawaiResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('sync_sipetra')
                ->label('Sync dari Sipetra')
                ->icon('heroicon-o-arrow-path')
                ->color('info')
                ->visible(fn (): bool => auth()->user()?->hasRole('super_admin') ?? false)
                ->requiresConfirmation()
                ->modalHeading('Sinkronisasi Pegawai dari SIPETRA')
                ->modalDescription('Mengambil data terbaru seluruh pegawai dari server SIPETRA dan memperbarui daftar pegawai.')
                ->action(function (SipetraSyncService $syncService) {
                    $result = $syncService->syncAllFromApi(full: true);

                    if ($result['success']) {
                        Notification::make()
                            ->title('Sinkronisasi Berhasil')
                            ->body($result['message'])
                            ->success()
                            ->send();

                        return;
                    }

                    Notification::make()
                        ->title('Sinkronisasi Gagal')
                        ->body($result['message'])
                        ->danger()
                        ->send();
                }),
            CreateAction::make(),
        ];
    }
}
