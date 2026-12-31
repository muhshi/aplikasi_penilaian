<?php

namespace App\Filament\Resources\NilaiPegawais\Pages;

use App\Exports\NilaiPegawaiExport;
use App\Filament\Resources\NilaiPegawais\NilaiPegawaiResource;
use App\Filament\Resources\NilaiPegawais\Widgets\NilaiPegawaiRekapWidget;
use App\Imports\NilaiPegawaiImport;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Placeholder;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\HtmlString;
use Maatwebsite\Excel\Facades\Excel;

class ListNilaiPegawais extends ListRecords
{
    protected static string $resource = NilaiPegawaiResource::class;

    protected function getHeaderActions(): array
    {
        $user = auth()->user();

        return array_filter([
            $user?->hasRole('super_admin') ? Action::make('import')
                ->label('Import CSV')
                ->color('warning')
                ->icon('heroicon-o-arrow-up-tray')
                ->form([
                    FileUpload::make('file')
                        ->label('File CSV/Excel')
                        ->disk('local')
                        ->directory('imports')
                        ->acceptedFileTypes([
                            'text/csv',
                            'application/vnd.ms-excel',
                            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                        ])
                        ->required(),
                    // ->helperText('Format: nip, bulan, tahun, kualitas, kuantitas, perilaku.'),
                    Placeholder::make('download_template')
                        ->label('')
                        ->content(new HtmlString('
                            <div style="font-size: 0.875rem; color: rgb(107 114 128);">
                                Download template: 
                                <a href="'.route('download.template.nilai_pegawai').'" 
                                   style="color: rgb(59 130 246); text-decoration: none;"
                                   onmouseover="this.style.textDecoration=\'underline\'"
                                   onmouseout="this.style.textDecoration=\'none\'">
                                    template-nilai-pegawai.xlsx
                                </a>
                            </div>
                        ')),
                ])
                ->action(function (array $data) {
                    $disk = Storage::disk('local');
                    $filePath = $disk->path($data['file']);

                    try {
                        Excel::import(
                            new NilaiPegawaiImport,
                            $filePath
                        );

                        Notification::make()
                            ->title('Import berhasil!')
                            ->body('Data nilai pegawai berhasil diimport.')
                            ->success()
                            ->send();
                    } catch (\Exception $e) {
                        Notification::make()
                            ->title('Import gagal')
                            ->body('Terjadi kesalahan: '.$e->getMessage())
                            ->danger()
                            ->send();
                    } finally {
                        // Hapus file temporary setelah import
                        $disk->delete($data['file']);
                    }
                }) : null,
            Action::make('export')
                ->label('Export Excel')
                ->color('success')
                ->icon('heroicon-o-arrow-down-tray')
                ->visible(fn () => $user?->hasAnyRole(['super_admin', 'ketua_tim', 'viewer']))
                ->action(function () {
                    return Excel::download(
                        new NilaiPegawaiExport,
                        'nilai-pegawai-'.now()->format('Y-m-d').'.xlsx'
                    );
                }),
            CreateAction::make()->visible(fn () => $user?->can('Create:NilaiPegawai') ?? false),
        ]);
    }

    protected function getHeaderWidgets(): array
    {
        if (! auth()->user()?->hasAnyRole(['super_admin', 'ketua_tim', 'viewer'])) {
            return [];
        }

        return [
            NilaiPegawaiRekapWidget::class,
        ];
    }
}
