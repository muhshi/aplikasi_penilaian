<?php

namespace App\Filament\Resources\NilaiPegawais\Pages;

use App\Exports\NilaiPegawaiExport;
use App\Filament\Resources\NilaiPegawais\NilaiPegawaiResource;
use App\Filament\Resources\NilaiPegawais\Widgets\NilaiPegawaiRekapWidget;
use App\Imports\NilaiPegawaiImport;
use App\Support\PeriodeHelper;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;

class ListNilaiPegawais extends ListRecords
{
    protected static string $resource = NilaiPegawaiResource::class;

    protected function getHeaderActions(): array
    {
        $user = auth()->user();

        return array_values(array_filter([
            Action::make('input_cepat')
                ->label('Input Cepat (Tabel)')
                ->icon('heroicon-o-table-cells')
                ->color('primary')
                ->url(fn (): ?string => NilaiPegawaiResource::hasPage('input-cepat')
                    ? NilaiPegawaiResource::getUrl('input-cepat')
                    : null)
                ->visible(fn (): bool => $user?->hasAnyRole(['super_admin', 'ketua_tim']) ?? false),

            Action::make('import')
                ->label('Import Excel')
                ->icon('heroicon-o-arrow-up-tray')
                ->color('warning')
                ->visible(fn (): bool => $user?->hasAnyRole(['super_admin', 'ketua_tim']) ?? false)
                ->modalHeading('Import Nilai Pegawai dari Excel')
                ->modalDescription('Download template yang sudah terisi daftar pegawai aktif, isi nilainya di Excel, lalu unggah kembali. Baris kosong dilewati otomatis.')
                ->modalSubmitActionLabel('Import Sekarang')
                ->schema([
                    Section::make('1. Download Template Excel')
                        ->description('Pilih tahun & periode lalu klik tombol di kanan untuk mengunduh template siap isi.')
                        ->compact()
                        ->headerActions([
                            Action::make('download_template')
                                ->label('Download Template')
                                ->icon('heroicon-o-document-arrow-down')
                                ->color('info')
                                ->size('sm')
                                ->url(function (Get $get): string {
                                    $tahun = is_numeric($get('template_tahun'))
                                        ? (int) $get('template_tahun')
                                        : PeriodeHelper::activeYear();
                                    $bulan = filled($get('template_bulan'))
                                        ? (string) $get('template_bulan')
                                        : PeriodeHelper::defaultPeriodForYear($tahun, excludeAnnual: true);

                                    return route('download.template.nilai_pegawai', [
                                        'tahun' => $tahun,
                                        'bulan' => $bulan,
                                    ]);
                                }),
                        ])
                        ->schema([
                            Grid::make(2)
                                ->schema([
                                    Select::make('template_tahun')
                                        ->label('Tahun Template')
                                        ->options(fn (): array => PeriodeHelper::availableYears())
                                        ->default(fn (): int => PeriodeHelper::activeYear())
                                        ->live()
                                        ->dehydrated(false)
                                        ->afterStateUpdated(function (Set $set, mixed $state): void {
                                            if (is_numeric($state)) {
                                                $set('template_bulan', PeriodeHelper::defaultPeriodForYear((int) $state, excludeAnnual: true));
                                            }
                                        }),

                                    Select::make('template_bulan')
                                        ->label('Periode Template')
                                        ->options(function (Get $get): array {
                                            $tahun = $get('template_tahun');
                                            $resolvedYear = is_numeric($tahun) ? (int) $tahun : PeriodeHelper::activeYear();

                                            return PeriodeHelper::periodOptionsForYear($resolvedYear, excludeAnnual: true);
                                        })
                                        ->default(fn (): string => PeriodeHelper::defaultPeriodForYear(PeriodeHelper::activeYear(), excludeAnnual: true))
                                        ->live()
                                        ->dehydrated(false),
                                ]),
                        ]),

                    FileUpload::make('file')
                        ->label('2. Unggah File Excel / CSV')
                        ->disk('local')
                        ->directory('imports')
                        ->acceptedFileTypes([
                            'text/csv',
                            'application/vnd.ms-excel',
                            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                        ])
                        ->helperText('Kolom: nip, nama, periode (atau bulan), tahun, kualitas, kuantitas, perilaku. Nilai 0–100 (mendukung desimal koma atau titik).')
                        ->required(),
                ])
                ->action(function (array $data): void {
                    $disk = Storage::disk('local');
                    $filePath = $disk->path($data['file']);

                    try {
                        $import = new NilaiPegawaiImport(auth()->id());
                        Excel::import($import, $filePath);

                        $notification = Notification::make()
                            ->title('Import Nilai Pegawai Selesai')
                            ->body($import->getSummaryMessage());

                        if ($import->invalid > 0 && ($import->created + $import->updated) === 0) {
                            $notification->warning();
                        } else {
                            $notification->success();
                        }

                        $notification->send();
                    } catch (\Throwable $e) {
                        Notification::make()
                            ->title('Import Gagal')
                            ->body('Terjadi kesalahan: ' . $e->getMessage())
                            ->danger()
                            ->send();
                    } finally {
                        $disk->delete($data['file']);
                    }
                }),

            Action::make('export')
                ->label('Export Excel')
                ->color('success')
                ->icon('heroicon-o-arrow-down-tray')
                ->visible(fn (): bool => $user?->hasAnyRole(['super_admin', 'ketua_tim', 'viewer']) ?? false)
                ->action(function () {
                    return Excel::download(
                        new NilaiPegawaiExport,
                        'nilai-pegawai-' . now()->format('Y-m-d') . '.xlsx'
                    );
                }),
        ]));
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
