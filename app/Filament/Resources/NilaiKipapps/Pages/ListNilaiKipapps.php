<?php

namespace App\Filament\Resources\NilaiKipapps\Pages;

use App\Exports\NilaiKipappExport;
use App\Filament\Resources\NilaiKipapps\NilaiKipappResource;
use App\Imports\NilaiKipappImport;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;

class ListNilaiKipapps extends ListRecords
{
    protected static string $resource = NilaiKipappResource::class;

    protected function getHeaderActions(): array
    {
        $user = auth()->user();
        $canImport = (bool) ($user?->hasRole('super_admin') || $user?->can('Create:NilaiKipapp'));

        return array_values(array_filter([
            $canImport ? Action::make('import')
                ->label('Import Excel KIPAPP')
                ->color('primary')
                ->icon('heroicon-o-arrow-up-tray')
                ->schema([
                    FileUpload::make('file')
                        ->label('File Excel KIPAPP')
                        ->disk('local')
                        ->directory('imports')
                        ->acceptedFileTypes([
                            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                            'application/vnd.ms-excel',
                            'text/csv',
                        ])
                        ->helperText('Mendukung format .xlsx, .xls, dan .csv (periode bulanan maupun triwulanan).')
                        ->required(),
                ])
                ->action(function (array $data): void {
                    $disk = Storage::disk('local');
                    $filePath = $disk->path($data['file']);

                    try {
                        set_time_limit(300);

                        $import = new NilaiKipappImport();
                        Excel::import($import, $filePath);

                        Notification::make()
                            ->title('Import Nilai KIPAPP Berhasil')
                            ->body($import->getSummaryMessage())
                            ->success()
                            ->send();
                    } catch (\Throwable $e) {
                        Notification::make()
                            ->title('Import Gagal')
                            ->body($e->getMessage())
                            ->danger()
                            ->send();
                    } finally {
                        $disk->delete($data['file']);
                    }
                }) : null,
            Action::make('export')
                ->label('Export Excel')
                ->color('success')
                ->icon('heroicon-o-arrow-down-tray')
                ->visible(fn (): bool => (bool) $user?->hasAnyRole(['super_admin', 'ketua_tim']))
                ->action(function () {
                    return Excel::download(
                        new NilaiKipappExport(),
                        'nilai-kipapp-' . now()->format('Y-m-d') . '.xlsx'
                    );
                }),
        ]));
    }
}
