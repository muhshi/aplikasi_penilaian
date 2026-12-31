<?php

namespace App\Filament\Widgets;

use App\Models\NilaiPegawai;
use App\Support\PeriodeHelper;
use BezhanSalleh\FilamentShield\Traits\HasWidgetShield;
use Filament\Widgets\ChartWidget;
use Filament\Widgets\Concerns\InteractsWithPageFilters;

/**
 * Menampilkan distribusi predikat kinerja pegawai aktif berdasarkan rata-rata nilai akhir
 * per pegawai pada periode terpilih dalam bentuk grafik batang (bar chart).
 */
class NilaiDistributionChart extends ChartWidget
{
    use HasWidgetShield;
    use InteractsWithPageFilters;

    protected static ?int $sort = 6;

    protected ?string $maxHeight = '280px';

    /**
     * @return array{tahun: int, bulan: string|int, nama_bulan: string, aliases: array<int, string>}
     */
    protected function resolveFilterPeriod(): array
    {
        $tahun = (int) ($this->pageFilters['tahun'] ?? PeriodeHelper::activeYear());
        $bulan = $this->pageFilters['bulan'] ?? null;

        if ($bulan === null || $bulan === '') {
            $bulan = PeriodeHelper::defaultPeriodForYear($tahun, excludeAnnual: true);
        }

        return [
            'tahun' => $tahun,
            'bulan' => $bulan,
            'nama_bulan' => PeriodeHelper::formatPeriodLabel($bulan),
            'aliases' => PeriodeHelper::monthAliases($bulan),
        ];
    }

    public function getHeading(): ?string
    {
        $period = $this->resolveFilterPeriod();

        return "Distribusi Predikat Kinerja ({$period['nama_bulan']})";
    }

    protected function getType(): string
    {
        return 'bar';
    }

    protected function getData(): array
    {
        $period = $this->resolveFilterPeriod();

        $rows = NilaiPegawai::query()
            ->selectRaw('user_id, AVG(nilai_akhir) as avg_nilai')
            ->whereIn('bulan', $period['aliases'])
            ->where('tahun', $period['tahun'])
            ->whereHas('user', fn ($q) => $q->where('is_active', true))
            ->groupBy('user_id')
            ->get();

        $counts = [
            'Sangat Baik' => 0,
            'Baik' => 0,
            'Cukup' => 0,
            'Kurang' => 0,
        ];

        foreach ($rows as $row) {
            $avg = min((float) $row->avg_nilai, 100.0);

            if ($avg >= 90) {
                $counts['Sangat Baik']++;
            } elseif ($avg >= 75) {
                $counts['Baik']++;
            } elseif ($avg >= 60) {
                $counts['Cukup']++;
            } else {
                $counts['Kurang']++;
            }
        }

        return [
            'datasets' => [
                [
                    'label' => 'Jumlah Pegawai',
                    'data' => array_values($counts),
                    'backgroundColor' => [
                        '#2E8B57', // Sangat Baik
                        '#005596', // Baik (BPS Blue)
                        '#F2911B', // Cukup (BPS Orange)
                        '#E11D48', // Kurang
                    ],
                    'borderRadius' => 4,
                ],
            ],
            'labels' => array_keys($counts),
        ];
    }

    protected function getOptions(): array
    {
        return [
            'plugins' => [
                'legend' => [
                    'display' => false,
                ],
            ],
            'scales' => [
                'y' => [
                    'beginAtZero' => true,
                    'ticks' => [
                        'stepSize' => 1,
                    ],
                ],
            ],
        ];
    }
}
