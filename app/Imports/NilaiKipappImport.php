<?php

namespace App\Imports;

use App\Models\NilaiKipapp;
use App\Support\PeriodeHelper;
use Maatwebsite\Excel\Concerns\SkipsEmptyRows;
use Maatwebsite\Excel\Concerns\ToModel;
use Maatwebsite\Excel\Concerns\WithChunkReading;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

/**
 * Class NilaiKipappImport
 *
 * Class untuk menghandle import data Nilai KIPAPP dari file Excel/CSV.
 *
 * Format Excel yang diharapkan (header baris pertama):
 * | Nip lama | Nama | Bulan | Tahun | Jabatan | Rata-rata hasil kerja | Rata-rata perilaku | Nilai rata-rata | Predikat kinerja | Status | Nilai prestasi |
 *
 * Catatan:
 * - Kolom "Bulan" (atau "Periode") mendukung nama bulan ('Januari'..'Desember'),
 *   angka (1-12), maupun periode triwulanan 2026 ('Triwulan I'..'Triwulan IV').
 * - Nilai desimal mendukung format koma ('98,5') maupun titik ('98.5').
 */
class NilaiKipappImport implements ToModel, WithHeadingRow, SkipsEmptyRows, WithChunkReading
{
    public int $created = 0;

    public int $updated = 0;

    public int $skipped = 0;

    /**
     * Normalisasi angka desimal dari Excel/CSV (mendukung koma '98,5' dan titik '98.5').
     */
    private function parseDecimal(mixed $value): float
    {
        if ($value === null || $value === '') {
            return 0.0;
        }

        if (is_int($value) || is_float($value)) {
            return (float) $value;
        }

        $normalized = str_replace(["\xc2\xa0", ' '], '', trim((string) $value));

        if ($normalized === '') {
            return 0.0;
        }

        $hasComma = str_contains($normalized, ',');
        $hasDot = str_contains($normalized, '.');

        if ($hasComma && $hasDot) {
            if (strrpos($normalized, ',') > strrpos($normalized, '.')) {
                $normalized = str_replace('.', '', $normalized);
                $normalized = str_replace(',', '.', $normalized);
            } else {
                $normalized = str_replace(',', '', $normalized);
            }
        } elseif ($hasComma) {
            $normalized = str_replace(',', '.', $normalized);
        }

        return is_numeric($normalized) ? (float) $normalized : 0.0;
    }

    /**
     * Normalisasi nilai bulan/periode menjadi label standar via PeriodeHelper::formatPeriodLabel().
     */
    private function parseBulan(mixed $bulanValue): ?string
    {
        if ($bulanValue === null) {
            return null;
        }

        if (is_int($bulanValue) || is_float($bulanValue)) {
            $num = (int) $bulanValue;

            return ($num >= 1 && $num <= 12) ? PeriodeHelper::formatPeriodLabel($num) : null;
        }

        $raw = trim((string) $bulanValue);

        if ($raw === '') {
            return null;
        }

        if (is_numeric($raw)) {
            $num = (int) $raw;

            return ($num >= 1 && $num <= 12) ? PeriodeHelper::formatPeriodLabel($num) : null;
        }

        $lower = mb_strtolower($raw);

        foreach (PeriodeHelper::BULAN_MAP as $monthName) {
            if (mb_strtolower($monthName) === $lower) {
                return PeriodeHelper::formatPeriodLabel($monthName);
            }
        }

        $quarterMap = [
            'triwulan i' => 'Triwulan I',
            'triwulan 1' => 'Triwulan I',
            'triwulan ii' => 'Triwulan II',
            'triwulan 2' => 'Triwulan II',
            'triwulan iii' => 'Triwulan III',
            'triwulan 3' => 'Triwulan III',
            'triwulan iv' => 'Triwulan IV',
            'triwulan 4' => 'Triwulan IV',
        ];

        if (isset($quarterMap[$lower])) {
            return PeriodeHelper::formatPeriodLabel($quarterMap[$lower]);
        }

        $formatted = PeriodeHelper::formatPeriodLabel($raw);

        return $formatted === '-' ? null : $formatted;
    }

    /**
     * Proses setiap baris data dari Excel/CSV.
     */
    public function model(array $row): ?NilaiKipapp
    {
        $nipLama = isset($row['nip_lama']) ? trim((string) $row['nip_lama']) : '';
        $bulan = $this->parseBulan($row['bulan'] ?? $row['periode'] ?? null);
        $tahunRaw = $row['tahun'] ?? null;
        $tahun = is_numeric($tahunRaw) ? (int) $tahunRaw : null;

        if ($nipLama === '' || $bulan === null || $tahun === null || $tahun <= 0) {
            $this->skipped++;

            return null;
        }

        $nilai = NilaiKipapp::where('nip_lama', $nipLama)
            ->whereIn('bulan', PeriodeHelper::monthAliases($bulan))
            ->where('tahun', $tahun)
            ->orderByRaw('CASE WHEN bulan = ? THEN 0 ELSE 1 END', [$bulan])
            ->first();

        $data = [
            'nip_lama' => $nipLama,
            'bulan' => $bulan,
            'tahun' => $tahun,
            'rata_rata_hasil_kerja' => $this->parseDecimal($row['rata_rata_hasil_kerja'] ?? $row['rata-rata_hasil_kerja'] ?? null),
            'rata_rata_perilaku' => $this->parseDecimal($row['rata_rata_perilaku'] ?? $row['rata-rata_perilaku'] ?? null),
            'nilai_rata_rata' => $this->parseDecimal($row['nilai_rata_rata'] ?? $row['nilai_rata-rata'] ?? null),
            'predikat_kinerja' => isset($row['predikat_kinerja']) ? trim((string) $row['predikat_kinerja']) : '',
            'nilai_prestasi' => $this->parseDecimal($row['nilai_prestasi'] ?? $row['nilasi_prestasi'] ?? null),
        ];

        if ($nilai) {
            $nilai->update($data);
            $this->updated++;

            return $nilai;
        }

        $created = NilaiKipapp::create($data);
        $this->created++;

        return $created;
    }

    public function getSummaryMessage(): string
    {
        return sprintf(
            'Import selesai: %d data baru ditambahkan, %d diperbarui, %d dilewati.',
            $this->created,
            $this->updated,
            $this->skipped
        );
    }

    /**
     * Jumlah baris per batch (chunk).
     */
    public function chunkSize(): int
    {
        return 200;
    }
}
