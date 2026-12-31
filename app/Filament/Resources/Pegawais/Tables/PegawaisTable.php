<?php

namespace App\Filament\Resources\Pegawais\Tables;

use App\Exports\PegawaiTemplateExport;
use App\Imports\PegawaiImport;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;

class PegawaisTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->headerActions([
                /**
                 * Action untuk import data Pegawai dari file Excel
                 * 
                 * Fitur:
                 * - Upload file Excel (.xlsx, .xls)
                 * - Validasi format file
                 * - Import data menggunakan PegawaiImport class
                 * - Otomatis membuat User baru jika email belum terdaftar
                 * - Update data Pegawai jika sudah ada
                 * - Notifikasi sukses setelah import selesai
                 */
                Action::make('import')
                    ->label('Import Pegawai')
                    ->color('success')
                    ->icon('heroicon-o-arrow-up-tray')
                    ->visible(fn (): bool => auth()->user()?->hasRole('super_admin') ?? false)
                    ->form([
                        FileUpload::make('file')
                            ->label('File Excel')
                            ->disk('local')
                            // Hanya terima file Excel (.xlsx, .xls)
                            ->acceptedFileTypes(['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/vnd.ms-excel'])
                            ->required(),
                    ])
                    ->action(function (array $data): void {
                        try {
                            $path = Storage::disk('local')->path($data['file']);
                            Excel::import(new PegawaiImport, $path);

                            Notification::make()
                                ->title('Import Berhasil')
                                ->success()
                                ->send();
                        } catch (\Throwable $e) {
                            Notification::make()
                                ->title('Gagal Import')
                                ->body($e->getMessage())
                                ->danger()
                                ->send();
                        } finally {
                            if (! empty($data['file'])) {
                                Storage::disk('local')->delete($data['file']);
                            }
                        }
                    }),
                /**
                 * Action untuk download template Excel kosong
                 * 
                 * Template berisi header kolom yang sesuai dengan format import.
                 * User dapat mengisi data pegawai di template ini, kemudian upload kembali.
                 */
                Action::make('download_template')
                    ->label('Download Template')
                    ->color('primary')
                    ->icon('heroicon-o-arrow-down-tray')
                    ->action(function () {
                        // Generate dan download file Excel template
                        return Excel::download(new PegawaiTemplateExport, 'template_pegawai.xlsx');
                    }),
            ])
            ->columns([
                TextColumn::make('user.name')
                    ->label('Nama')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('user.email')
                    ->label('Email')
                    ->searchable(),
                IconColumn::make('user.is_active')
                    ->label('Aktif')
                    ->boolean()
                    ->sortable(),
                TextColumn::make('nip')
                    ->searchable(),
                TextColumn::make('nip_lama')
                    ->searchable(),
                TextColumn::make('no_hp')
                    ->searchable(),
                TextColumn::make('jabatan')
                    ->searchable(),
                TextColumn::make('pangkat')
                    ->searchable(),
                TextColumn::make('golongan')
                    ->searchable(),
                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('updated_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                TernaryFilter::make('is_active')
                    ->label('Status Pegawai')
                    ->placeholder('Semua')
                    ->trueLabel('Pegawai Aktif')
                    ->falseLabel('Pensiun / Nonaktif')
                    ->default(true)
                    ->queries(
                        true: fn (Builder $query): Builder => $query->whereHas('user', fn (Builder $q): Builder => $q->where('is_active', true)),
                        false: fn (Builder $query): Builder => $query->whereHas('user', fn (Builder $q): Builder => $q->where('is_active', false)),
                        blank: fn (Builder $query): Builder => $query,
                    ),
            ])
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
