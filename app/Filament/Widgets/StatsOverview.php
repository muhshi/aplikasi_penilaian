<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\MonitoringCkpKipapp;
use App\Filament\Resources\Pegawais\PegawaiResource;
use App\Models\CkpKipapp;
use App\Models\NilaiPegawai;
use App\Models\User;
use App\Support\PeriodeHelper;
use BezhanSalleh\FilamentShield\Traits\HasWidgetShield;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class StatsOverview extends BaseWidget
{
    use HasWidgetShield;
    use InteractsWithPageFilters;

    protected static ?int $sort = 1;

    protected function getStats(): array
    {
        $tahun = (int) ($this->pageFilters['tahun'] ?? PeriodeHelper::activeYear());
        $bulan = $this->pageFilters['bulan'] ?? null;

        if ($bulan === null || $bulan === '') {
            $bulan = PeriodeHelper::defaultPeriodForYear($tahun, excludeAnnual: true);
        }

        $namaBulan = PeriodeHelper::formatPeriodLabel($bulan);
        $aliases = PeriodeHelper::monthAliases($bulan);

        $totalPegawai = User::query()
            ->where('is_active', true)
            ->whereHas('pegawai')
            ->count();

        $totalCkp = CkpKipapp::query()
            ->whereIn('bulan', $aliases)
            ->where('tahun', $tahun)
            ->whereHas('user', fn ($q) => $q->where('is_active', true)->whereHas('pegawai'))
            ->distinct('user_id')
            ->count('user_id');

        $belumCkp = max($totalPegawai - $totalCkp, 0);
        $persenCkp = $totalPegawai > 0 ? round(($totalCkp / $totalPegawai) * 100, 1) : 0;

        $perEmployeeAvgs = NilaiPegawai::query()
            ->selectRaw('user_id, AVG(nilai_akhir) as avg_nilai')
            ->whereIn('bulan', $aliases)
            ->where('tahun', $tahun)
            ->whereHas('user', fn ($q) => $q->where('is_active', true))
            ->groupBy('user_id')
            ->pluck('avg_nilai');

        $assessedCount = $perEmployeeAvgs->count();
        $avgNilai = $assessedCount > 0
            ? min((float) $perEmployeeAvgs->avg(), 100.0)
            : null;

        return [
            Stat::make('Pegawai Aktif', $totalPegawai)
                ->description('SDM aktif BPS Kab. Demak')
                ->descriptionIcon('heroicon-m-users')
                ->color('info')
                ->url(PegawaiResource::getUrl('index')),

            Stat::make("CKP KIPAPP ({$namaBulan})", "{$totalCkp} / {$totalPegawai}")
                ->description("{$persenCkp}% dokumen terkumpul")
                ->descriptionIcon('heroicon-m-document-check')
                ->color($belumCkp === 0 && $totalPegawai > 0 ? 'success' : 'primary')
                ->url(MonitoringCkpKipapp::getUrl()),

            Stat::make('Belum Upload CKP', $belumCkp)
                ->description($belumCkp === 0 ? 'Seluruh pegawai sudah lengkap' : 'Menunggu kelengkapan periode ini')
                ->descriptionIcon($belumCkp === 0 ? 'heroicon-m-check-circle' : 'heroicon-m-clock')
                ->color($belumCkp === 0 ? 'success' : 'warning')
                ->url(MonitoringCkpKipapp::getUrl()),

            Stat::make("Rata-rata Nilai ({$namaBulan})", $avgNilai !== null ? number_format($avgNilai, 2) : '-')
                ->description($assessedCount > 0 ? "Rata-rata {$assessedCount} pegawai dinilai" : 'Belum ada penilaian periode ini')
                ->descriptionIcon($avgNilai === null ? 'heroicon-m-minus-circle' : ($avgNilai >= 75 ? 'heroicon-m-arrow-trending-up' : 'heroicon-m-arrow-trending-down'))
                ->color($avgNilai === null ? 'gray' : ($avgNilai >= 75 ? 'success' : 'warning')),
        ];
    }
}
