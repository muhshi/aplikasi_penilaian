<?php

namespace App\Filament\Widgets;

use App\Models\NilaiPegawai;
use App\Support\PeriodeHelper;
use BezhanSalleh\FilamentShield\Traits\HasWidgetShield;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\TableWidget as BaseWidget;

class TopPegawai extends BaseWidget
{
    use HasWidgetShield;
    use InteractsWithPageFilters;

    protected static ?int $sort = 5;

    public function table(Table $table): Table
    {
        $tahun = (int) ($this->pageFilters['tahun'] ?? PeriodeHelper::activeYear());
        $bulan = $this->pageFilters['bulan'] ?? null;

        if ($bulan === null || $bulan === '') {
            $bulan = PeriodeHelper::defaultPeriodForYear($tahun, excludeAnnual: true);
        }

        $namaBulan = PeriodeHelper::formatPeriodLabel($bulan);
        $aliases = PeriodeHelper::monthAliases($bulan);

        return $table
            ->query(
                NilaiPegawai::query()
                    ->selectRaw('MIN(id) as id, user_id, ROUND(AVG(nilai_akhir), 2) as nilai_akhir')
                    ->whereIn('bulan', $aliases)
                    ->where('tahun', $tahun)
                    ->whereHas('user', fn ($q) => $q->where('is_active', true))
                    ->with('user:id,name')
                    ->groupBy('user_id')
                    ->orderByDesc('nilai_akhir')
                    ->limit(5)
            )
            ->defaultKeySort(false)
            ->heading("Pegawai Terbaik ({$namaBulan})")
            ->columns([
                TextColumn::make('user.name')
                    ->label('Nama Pegawai')
                    ->weight('semibold'),

                TextColumn::make('nilai_akhir')
                    ->label('Skor')
                    ->numeric(decimalPlaces: 2)
                    ->badge()
                    ->color(fn ($state): string => match (true) {
                        (float) $state >= 90 => 'success',
                        (float) $state >= 75 => 'info',
                        (float) $state >= 60 => 'warning',
                        default => 'danger',
                    })
                    ->alignCenter(),

                TextColumn::make('predikat')
                    ->label('Predikat')
                    ->state(fn (NilaiPegawai $record): string => match (true) {
                        (float) $record->nilai_akhir >= 90 => 'Sangat Baik',
                        (float) $record->nilai_akhir >= 75 => 'Baik',
                        (float) $record->nilai_akhir >= 60 => 'Cukup',
                        default => 'Kurang',
                    })
                    ->badge()
                    ->color(fn (NilaiPegawai $record): string => match (true) {
                        (float) $record->nilai_akhir >= 90 => 'success',
                        (float) $record->nilai_akhir >= 75 => 'info',
                        (float) $record->nilai_akhir >= 60 => 'warning',
                        default => 'danger',
                    }),
            ])
            ->paginated(false)
            ->emptyStateHeading('Belum ada data penilaian pada periode ini')
            ->emptyStateDescription("Data pegawai terbaik akan tampil setelah penilaian periode {$namaBulan} {$tahun} tersedia.")
            ->emptyStateIcon('heroicon-o-chart-bar');
    }
}
