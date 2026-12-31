<?php

namespace App\Filament\Widgets;

use App\Models\CkpKipapp;
use App\Models\User;
use App\Support\PeriodeHelper;
use Filament\Widgets\ChartWidget;
use Filament\Widgets\Concerns\InteractsWithPageFilters;

class CkpProgressChart extends ChartWidget
{
    use InteractsWithPageFilters;

    protected static ?int $sort = 2;

    protected ?string $maxHeight = '290px';

    public static function canView(): bool
    {
        return auth()->user()?->hasAnyRole(['super_admin', 'ketua_tim', 'viewer']) ?? false;
    }

    public function getHeading(): ?string
    {
        $tahun = (int) ($this->pageFilters['tahun'] ?? PeriodeHelper::activeYear());

        return "Progres Upload CKP KIPAPP ({$tahun})";
    }

    public function getDescription(): ?string
    {
        return 'Perbandingan jumlah pegawai aktif yang sudah dan belum mengunggah CKP per periode.';
    }

    protected function getType(): string
    {
        return 'bar';
    }

    protected function getData(): array
    {
        $tahun = (int) ($this->pageFilters['tahun'] ?? PeriodeHelper::activeYear());
        $periods = PeriodeHelper::periodsForYear($tahun);

        $totalPegawai = User::query()
            ->where('is_active', true)
            ->whereHas('pegawai')
            ->count();

        $countsByRawPeriod = CkpKipapp::query()
            ->selectRaw('bulan, COUNT(DISTINCT user_id) as total')
            ->where('tahun', $tahun)
            ->whereHas('user', fn ($q) => $q->where('is_active', true)->whereHas('pegawai'))
            ->groupBy('bulan')
            ->pluck('total', 'bulan');

        $countsByLabel = [];
        foreach ($countsByRawPeriod as $rawBulan => $count) {
            $label = PeriodeHelper::formatPeriodLabel($rawBulan);
            $countsByLabel[$label] = ($countsByLabel[$label] ?? 0) + (int) $count;
        }

        $labels = [];
        $sudah = [];
        $belum = [];

        foreach ($periods as $period) {
            $uploaded = min($countsByLabel[$period] ?? 0, $totalPegawai);
            $labels[] = $this->shortenLabel($period);
            $sudah[] = $uploaded;
            $belum[] = max($totalPegawai - $uploaded, 0);
        }

        return [
            'datasets' => [
                [
                    'label' => 'Sudah Upload',
                    'data' => $sudah,
                    'backgroundColor' => '#005596',
                    'borderRadius' => 4,
                ],
                [
                    'label' => 'Belum Upload',
                    'data' => $belum,
                    'backgroundColor' => '#cbd5e1',
                    'borderRadius' => 4,
                ],
            ],
            'labels' => $labels,
        ];
    }

    protected function getOptions(): array
    {
        return [
            'maintainAspectRatio' => false,
            'plugins' => [
                'legend' => [
                    'display' => true,
                    'position' => 'bottom',
                ],
            ],
            'scales' => [
                'x' => [
                    'stacked' => true,
                ],
                'y' => [
                    'stacked' => true,
                    'beginAtZero' => true,
                    'ticks' => [
                        'stepSize' => 5,
                    ],
                ],
            ],
        ];
    }

    protected function shortenLabel(string $period): string
    {
        return match ($period) {
            'Tahunan Penetapan' => 'Thn. Penetapan',
            'Tahunan Penilaian' => 'Thn. Penilaian',
            'Tahunan Dokumen Evaluasi' => 'Thn. Evaluasi',
            'Januari' => 'Jan',
            'Februari' => 'Feb',
            'Maret' => 'Mar',
            'April' => 'Apr',
            'Juni' => 'Jun',
            'Juli' => 'Jul',
            'Agustus' => 'Agu',
            'September' => 'Sep',
            'Oktober' => 'Okt',
            'November' => 'Nov',
            'Desember' => 'Des',
            default => $period,
        };
    }
}
