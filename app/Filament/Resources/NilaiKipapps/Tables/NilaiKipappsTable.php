<?php

namespace App\Filament\Resources\NilaiKipapps\Tables;

use App\Support\PeriodeHelper;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class NilaiKipappsTable
{
    public static function formatBulan(string|int|null $state): string
    {
        return PeriodeHelper::formatPeriodLabel($state);
    }

    public static function predikatColor(?string $state): string
    {
        return match ($state) {
            'Sangat Baik' => 'success',
            'Baik' => 'info',
            'Cukup' => 'warning',
            'Kurang' => 'danger',
            default => 'gray',
        };
    }

    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('pegawai.user.name')
                    ->label('Nama Pegawai')
                    ->searchable()
                    ->sortable()
                    ->placeholder('-'),
                TextColumn::make('nip_lama')
                    ->label('NIP Lama')
                    ->searchable(),
                TextColumn::make('bulan')
                    ->label('Periode')
                    ->formatStateUsing(fn (string|int|null $state): string => self::formatBulan($state))
                    ->sortable(),
                TextColumn::make('tahun')
                    ->numeric(decimalPlaces: 0, thousandsSeparator: '')
                    ->sortable(),
                TextColumn::make('rata_rata_hasil_kerja')
                    ->numeric()
                    ->sortable()
                    ->badge()
                    ->color('info')
                    ->alignCenter(),
                TextColumn::make('rata_rata_perilaku')
                    ->numeric()
                    ->sortable()
                    ->badge()
                    ->color('info')
                    ->alignCenter(),
                TextColumn::make('nilai_rata_rata')
                    ->numeric()
                    ->sortable()
                    ->badge()
                    ->color('primary')
                    ->alignCenter(),
                TextColumn::make('predikat_kinerja')
                    ->searchable()
                    ->badge()
                    ->color(fn (?string $state): string => self::predikatColor($state))
                    ->placeholder('-')
                    ->alignCenter(),
                TextColumn::make('nilai_prestasi')
                    ->numeric()
                    ->sortable()
                    ->badge()
                    ->color('success')
                    ->alignCenter(),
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
                TernaryFilter::make('active_only')
                    ->label('Status Pegawai')
                    ->placeholder('Semua')
                    ->trueLabel('Pegawai Aktif')
                    ->falseLabel('Pensiun / Nonaktif')
                    ->default(true)
                    ->queries(
                        true: fn (Builder $query): Builder => $query->whereHas('pegawai.user', fn (Builder $q): Builder => $q->where('is_active', true)),
                        false: fn (Builder $query): Builder => $query->whereHas('pegawai.user', fn (Builder $q): Builder => $q->where('is_active', false)),
                        blank: fn (Builder $query): Builder => $query,
                    ),
                SelectFilter::make('bulan')
                    ->label('Periode')
                    ->options([
                        1 => 'Januari',
                        2 => 'Februari',
                        3 => 'Maret',
                        4 => 'April',
                        5 => 'Mei',
                        6 => 'Juni',
                        7 => 'Juli',
                        8 => 'Agustus',
                        9 => 'September',
                        10 => 'Oktober',
                        11 => 'November',
                        12 => 'Desember',
                    ]),
                SelectFilter::make('tahun')
                    ->label('Tahun')
                    ->options(fn (): array => PeriodeHelper::availableYears()),
            ])
            ->recordActions(
                auth()->user()?->hasAnyRole(['super_admin', 'ketua_tim']) ? [
                    EditAction::make(),
                ] : []
            )
            ->toolbarActions(
                auth()->user()?->hasAnyRole(['super_admin', 'ketua_tim']) ? [
                    BulkActionGroup::make([
                        DeleteBulkAction::make(),
                    ]),
                ] : []
            );
    }
}
