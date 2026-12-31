<?php

namespace App\Filament\Resources\NilaiPegawais\Pages;

use App\Exports\NilaiPegawaiExport;
use App\Exports\NilaiPegawaiTemplateExport;
use App\Filament\Resources\NilaiPegawais\NilaiPegawaiResource;
use App\Filament\Resources\NilaiPegawais\Widgets\NilaiPegawaiRekapWidget;
use App\Imports\NilaiPegawaiImport;
use App\Support\PeriodeHelper;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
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

            Action::make('download_template')
                ->label('Template Excel')
                ->icon('heroicon-o-document-arrow-down')
                ->color('info')
                ->visible(fn (): bool => $user?->hasAnyRole(['super_admin', 'ketua_tim']) ?? false)
                ->modalHeading('Download Template Nilai Pegawai')
                ->modalDescription('Template sudah berisi daftar pegawai aktif, periode terpilih, nilai eksisting (jika ada), dan formula Nilai Akhir otomatis.')
                ->modalSubmitActionLabel('Download Template')
                ->schema([
                    Select::make('tahun')
                        ->label('Tahun')
                        ->options(fn (): array => PeriodeHelper::availableYears())
                        ->default(fn (): int => PeriodeHelper::activeYear())
                        ->required()
                        ->live()
                        ->afterStateUpdated(function (Set $set, mixed $state): void {
                            if (is_numeric($state)) {
                                $set('bulan', PeriodeHelper::defaultPeriodForYear((int) $state, excludeAnnual: true));
                            }
                        }),

                    Select::make('bulan')
                        ->label('Periode / Bulan')
                        ->options(function (Get $get): array {
                            $tahun = $get('tahun');
                            $resolvedYear = is_numeric($tahun) ? (int) $tahun : PeriodeHelper::activeYear();

                            return PeriodeHelper::periodOptionsForYear($resolvedYear, excludeAnnual: true);
                        })
                        ->default(fn (): string => PeriodeHelper::defaultPeriodForYear(PeriodeHelper::activeYear(), excludeAnnual: true))
                        ->required(),
                ])
                ->action(function (array $data) {
                    $tahun = (int) ($data['tahun'] ?? PeriodeHelper::activeYear());
                    $bulan = (string) ($data['bulan'] ?? PeriodeHelper::defaultPeriodForYear($tahun, excludeAnnual: true));
                    $slugBulan = Str::slug($bulan);

                    return Excel::download(
                        new NilaiPegawaiTemplateExport($tahun, $bulan, auth()->id()),
                        "template-nilai-pegawai-{$tahun}-{$slugBulan}.xlsx"
                    );
                }),

            Action::make('import')
                ->label('Import Excel')
                ->icon('heroicon-o-arrow-up-tray')
                ->color('warning')
                ->visible(fn (): bool => $user?->hasAnyRole(['super_admin', 'ketua_tim']) ?? false)
                ->modalHeading('Import Nilai Pegawai dari Excel')
                ->modalDescription('Unggah file hasil pengisian Template Excel. Baris yang nilainya kosong dilewati otomatis dan tidak disimpan sebagai 0.')
                ->modalSubmitActionLabel('Import Sekarang')
                ->schema([
                    FileUpload::make('file')
                        ->label('File Excel / CSV')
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

            CreateAction::make()
                ->label('Input Manual')
                ->color('gray')
                ->visible(fn (): bool => $user?->can('Create:NilaiPegawai') ?? false),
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
