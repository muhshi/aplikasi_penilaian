<?php

namespace App\Exports;

use App\Models\NilaiPegawai;
use App\Models\Pegawai;
use App\Support\PeriodeHelper;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Template Excel pre-filled untuk penilaian pegawai.
 *
 * Kolom:
 * - nip: NIP pegawai (prefixed "'" agar tetap berupa teks di Excel)
 * - nama: Nama lengkap pegawai
 * - periode: Periode penilaian (mis. Januari atau Triwulan I)
 * - tahun: Tahun penilaian
 * - kualitas: Nilai kualitas (0–100)
 * - kuantitas: Nilai kuantitas (0–100)
 * - perilaku: Nilai perilaku (0–100)
 * - nilai_akhir: Formula Excel otomatis rata-rata E..G
 */
class NilaiPegawaiTemplateExport implements FromCollection, ShouldAutoSize, WithHeadings, WithStyles
{
    protected int $tahun;

    protected string $bulan;

    protected ?int $penilaiId;

    public function __construct(?int $tahun = null, ?string $bulan = null, ?int $penilaiId = null)
    {
        $this->tahun = $tahun ?? PeriodeHelper::activeYear();
        $this->bulan = ($bulan !== null && trim($bulan) !== '')
            ? PeriodeHelper::formatPeriodLabel(trim($bulan))
            : PeriodeHelper::defaultPeriodForYear($this->tahun, excludeAnnual: true);
        $this->penilaiId = $penilaiId ?? (auth()->id() !== null ? (int) auth()->id() : null);
    }

    public function headings(): array
    {
        return [
            'nip',
            'nama',
            'periode',
            'tahun',
            'kualitas',
            'kuantitas',
            'perilaku',
            'nilai_akhir',
        ];
    }

    public function collection(): Collection
    {
        $pegawais = $this->resolveTargetPegawais();

        $existingScores = collect();
        if ($this->penilaiId !== null && $pegawais->isNotEmpty()) {
            $existingScores = NilaiPegawai::query()
                ->where('penilai_id', $this->penilaiId)
                ->where('tahun', $this->tahun)
                ->whereIn('bulan', PeriodeHelper::monthAliases($this->bulan))
                ->whereIn('user_id', $pegawais->pluck('user_id')->all())
                ->get()
                ->keyBy('user_id');
        }

        return $pegawais->values()->map(function (Pegawai $pegawai, int $index) use ($existingScores): array {
            $rowNum = $index + 2;
            /** @var NilaiPegawai|null $existing */
            $existing = $existingScores->get($pegawai->user_id);

            $nipValue = $pegawai->nip ?: ($pegawai->nip_baru ?: ($pegawai->nip_lama ?? ''));

            return [
                'nip' => $nipValue !== '' ? "'" . $nipValue : '',
                'nama' => $pegawai->user?->name ?? '-',
                'periode' => $this->bulan,
                'tahun' => $this->tahun,
                'kualitas' => ($existing && $existing->kualitas !== null) ? (float) $existing->kualitas : '',
                'kuantitas' => ($existing && $existing->kuantitas !== null) ? (float) $existing->kuantitas : '',
                'perilaku' => ($existing && $existing->perilaku !== null) ? (float) $existing->perilaku : '',
                'nilai_akhir' => "=IF(COUNTA(E{$rowNum}:G{$rowNum})=3,ROUND(AVERAGE(E{$rowNum}:G{$rowNum}),2),\"\")",
            ];
        });
    }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => [
                'font' => [
                    'bold' => true,
                    'color' => ['argb' => 'FFFFFFFF'],
                ],
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['argb' => 'FF005596'],
                ],
                'alignment' => [
                    'horizontal' => Alignment::HORIZONTAL_CENTER,
                    'vertical' => Alignment::VERTICAL_CENTER,
                ],
            ],
        ];
    }

    /**
     * @return Collection<int, Pegawai>
     */
    protected function resolveTargetPegawais(): Collection
    {
        if ($this->penilaiId !== null) {
            $subordinates = Pegawai::with('user')
                ->where('penilai_id', $this->penilaiId)
                ->where('user_id', '!=', $this->penilaiId)
                ->whereHas('user', fn ($q) => $q->where('is_active', true))
                ->get();

            if ($subordinates->isNotEmpty()) {
                return $subordinates
                    ->sortBy(fn (Pegawai $p): string => mb_strtolower($p->user?->name ?? ''))
                    ->values();
            }
        }

        return Pegawai::with('user')
            ->whereHas('user', fn ($q) => $q->where('is_active', true))
            ->when($this->penilaiId !== null, fn ($q) => $q->where('user_id', '!=', $this->penilaiId))
            ->get()
            ->sortBy(fn (Pegawai $p): string => mb_strtolower($p->user?->name ?? ''))
            ->values();
    }
}
