<?php

namespace App\Filament\Resources\CkpKipapps\Tables;

use App\Models\CkpKipapp;
use App\Models\User;
use App\Support\PeriodeHelper;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use iio\libmergepdf\Merger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;
use ZipArchive;

class CkpKipappsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('user.name')
                    ->label('Pegawai')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('nama_file')
                    ->label('Dokumen')
                    ->formatStateUsing(fn ($state): string => filled($state) ? 'Lihat PDF' : 'Kosong')
                    ->icon(fn ($state): ?string => filled($state) ? 'heroicon-o-document-text' : null)
                    ->badge()
                    ->color(fn ($state): string => filled($state) ? 'success' : 'danger')
                    ->url(function (CkpKipapp $record): ?string {
                        if (blank($record->nama_file)) {
                            return null;
                        }

                        $displayName = self::buildSafePdfFilename($record);

                        return route('file.preview', ['path' => $record->nama_file]) . '?name=' . urlencode($displayName);
                    })
                    ->openUrlInNewTab(),
                TextColumn::make('bulan')
                    ->label('Periode')
                    ->searchable()
                    ->sortable()
                    ->badge()
                    ->color('info')
                    ->alignCenter(),
                TextColumn::make('tahun')
                    ->numeric(thousandsSeparator: '')
                    ->sortable()
                    ->badge()
                    ->color('primary')
                    ->alignCenter(),
                TextColumn::make('keterangan')
                    ->label('Keterangan')
                    ->searchable()
                    ->wrap()
                    ->limit(40)
                    ->placeholder('-'),
                TextColumn::make('created_at')
                    ->label('Diunggah')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('updated_at')
                    ->label('Diperbarui')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                TernaryFilter::make('active_only')
                    ->label('Status Pegawai')
                    ->placeholder('Semua')
                    ->trueLabel('Pegawai Aktif')
                    ->falseLabel('Pensiun / Nonaktif')
                    ->default(true)
                    ->queries(
                        true: fn (Builder $query): Builder => $query->whereHas('user', fn (Builder $q): Builder => $q->where('is_active', true)),
                        false: fn (Builder $query): Builder => $query->whereHas('user', fn (Builder $q): Builder => $q->where('is_active', false)),
                        blank: fn (Builder $query): Builder => $query,
                    )
                    ->visible(fn (): bool => (bool) auth()->user()?->hasAnyRole(['super_admin', 'ketua_tim', 'viewer'])),

                SelectFilter::make('user_id')
                    ->label('Pegawai')
                    ->options(fn (): array => User::query()
                        ->where('is_active', true)
                        ->whereHas('pegawai')
                        ->orderBy('name')
                        ->pluck('name', 'id')
                        ->toArray())
                    ->searchable()
                    ->preload()
                    ->visible(fn (): bool => (bool) auth()->user()?->hasAnyRole(['super_admin', 'ketua_tim', 'viewer'])),

                Filter::make('periode')
                    ->schema([
                        Select::make('tahun')
                            ->options(fn (): array => PeriodeHelper::availableYears())
                            ->label('Filter Tahun')
                            ->live()
                            ->afterStateUpdated(fn (Set $set) => $set('bulan', null)),
                        Select::make('bulan')
                            ->options(function (Get $get): array {
                                $tahun = $get('tahun');

                                if (! $tahun) {
                                    return [];
                                }

                                return PeriodeHelper::periodOptionsForYear((int) $tahun);
                            })
                            ->label('Filter Bulan / Periode')
                            ->live(),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when(
                                $data['tahun'] ?? null,
                                fn (Builder $query, $tahun): Builder => $query->where('tahun', (int) $tahun),
                            )
                            ->when(
                                $data['bulan'] ?? null,
                                fn (Builder $query, $bulan): Builder => $query->where('bulan', $bulan),
                            );
                    })
                    ->indicateUsing(function (array $data): array {
                        $indicators = [];
                        if ($data['tahun'] ?? null) {
                            $indicators['tahun'] = 'Tahun: ' . $data['tahun'];
                        }
                        if ($data['bulan'] ?? null) {
                            $indicators['bulan'] = 'Periode: ' . $data['bulan'];
                        }

                        return $indicators;
                    }),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
                Action::make('download')
                    ->label('Download')
                    ->icon('heroicon-o-arrow-down-tray')
                    ->color('success')
                    ->action(function (CkpKipapp $record) {
                        if (filled($record->nama_file) && Storage::disk('public')->exists($record->nama_file)) {
                            $fileAbsPath = Storage::disk('public')->path($record->nama_file);
                            $downloadName = self::buildSafePdfFilename($record);

                            return response()->download($fileAbsPath, $downloadName);
                        }

                        Notification::make()
                            ->title('File tidak ditemukan')
                            ->danger()
                            ->send();

                        return null;
                    })
                    ->visible(fn (CkpKipapp $record): bool => filled($record->nama_file)),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()
                        ->authorizeIndividualRecords(),
                    BulkAction::make('download_zip')
                        ->label('Download ZIP')
                        ->icon('heroicon-o-arrow-down-tray')
                        ->action(function (Collection $records) {
                            $tmpDir = storage_path('app/private/tmp');
                            File::ensureDirectoryExists($tmpDir);

                            $zipFileName = 'ckp_kipapp_' . now()->format('Y_m_d_His') . '_' . Str::lower(Str::random(6)) . '.zip';
                            $zipPath = $tmpDir . DIRECTORY_SEPARATOR . $zipFileName;

                            $zip = new ZipArchive();
                            if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                                Notification::make()
                                    ->title('Gagal membuat arsip ZIP')
                                    ->body('Terjadi kesalahan saat menyiapkan file arsip.')
                                    ->danger()
                                    ->send();

                                return null;
                            }

                            $usedNames = [];
                            $addedCount = 0;

                            foreach ($records as $record) {
                                if (blank($record->nama_file) || ! Storage::disk('public')->exists($record->nama_file)) {
                                    continue;
                                }

                                $fileAbsPath = Storage::disk('public')->path($record->nama_file);
                                $entryName = self::buildSafePdfFilename($record);

                                if (isset($usedNames[$entryName])) {
                                    $usedNames[$entryName]++;
                                    $entryName = self::buildSafePdfFilename($record, (string) $usedNames[$entryName]);
                                } else {
                                    $usedNames[$entryName] = 1;
                                }

                                $zip->addFile($fileAbsPath, $entryName);
                                $addedCount++;
                            }

                            $zip->close();

                            if ($addedCount === 0) {
                                @unlink($zipPath);

                                Notification::make()
                                    ->title('Tidak ada file PDF yang tersedia')
                                    ->body('Dokumen CKP pada data yang dipilih tidak ditemukan di penyimpanan.')
                                    ->danger()
                                    ->send();

                                return null;
                            }

                            return response()->download($zipPath, 'ckp_kipapp_' . now()->format('Y_m_d_His') . '.zip')
                                ->deleteFileAfterSend(true);
                        })
                        ->deselectRecordsAfterCompletion(),
                    BulkAction::make('download_merged_pdf')
                        ->label('Download PDF Gabungan')
                        ->icon('heroicon-o-document-duplicate')
                        ->color('success')
                        ->action(function (Collection $records) {
                            $merger = new Merger();
                            $mergedCount = 0;

                            foreach ($records as $record) {
                                if (filled($record->nama_file) && Storage::disk('public')->exists($record->nama_file)) {
                                    $fileAbsPath = Storage::disk('public')->path($record->nama_file);
                                    $merger->addFile($fileAbsPath);
                                    $mergedCount++;
                                }
                            }

                            if ($mergedCount === 0) {
                                Notification::make()
                                    ->title('Tidak ada file PDF yang bisa digabungkan.')
                                    ->danger()
                                    ->send();

                                return null;
                            }

                            try {
                                $createdPdf = $merger->merge();
                            } catch (Throwable $e) {
                                Notification::make()
                                    ->title('Gagal menggabungkan PDF')
                                    ->body('Salah satu file PDF kemungkinan rusak atau menggunakan versi kompresi yang tidak didukung. Gunakan Download ZIP sebagai alternatif.')
                                    ->danger()
                                    ->send();

                                return null;
                            }

                            $tmpDir = storage_path('app/private/tmp');
                            File::ensureDirectoryExists($tmpDir);

                            $mergedFileName = 'ckp_kipapp_merged_' . now()->format('Y_m_d_His') . '_' . Str::lower(Str::random(6)) . '.pdf';
                            $mergedPath = $tmpDir . DIRECTORY_SEPARATOR . $mergedFileName;

                            file_put_contents($mergedPath, $createdPdf);

                            return response()->download($mergedPath, 'ckp_kipapp_merged_' . now()->format('Y_m_d_His') . '.pdf')
                                ->deleteFileAfterSend(true);
                        })
                        ->deselectRecordsAfterCompletion(),
                ]),
            ])
            ->emptyStateHeading('Belum ada dokumen CKP KIPAPP')
            ->emptyStateDescription('Unggah dokumen CKP PDF Anda untuk periode berjalan melalui tombol di kanan atas.')
            ->defaultSort('created_at', 'desc');
    }

    protected static function buildSafePdfFilename(CkpKipapp $record, ?string $suffix = null): string
    {
        $userName = Str::slug($record->user?->name ?? 'pegawai', '_');
        $bulan = Str::slug((string) $record->bulan, '_');
        $tahun = (string) ($record->tahun ?? date('Y'));

        $base = trim(sprintf('%s_%s_%s', $userName !== '' ? $userName : 'pegawai', $bulan !== '' ? $bulan : 'periode', $tahun), '_');

        if ($suffix !== null && $suffix !== '') {
            $base .= '_' . $suffix;
        }

        return $base . '.pdf';
    }
}
