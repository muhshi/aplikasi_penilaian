<?php

namespace App\Imports;

use App\Models\NilaiPegawai;
use App\Models\Pegawai;
use App\Support\PeriodeHelper;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\SkipsEmptyRows;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithChunkReading;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

/**
 * Import data Nilai Pegawai dari file Excel/CSV.
 *
 * Mendukung template baru (kolom `periode`) maupun lama (kolom `bulan`).
 * Baris dengan kolom nilai (kualitas, kuantitas, perilaku) kosong seluruhnya
 * dilewati tanpa menyimpan nilai 0.
 */
class NilaiPegawaiImport implements SkipsEmptyRows, ToCollection, WithChunkReading, WithHeadingRow
{
    public int $created = 0;

    public int $updated = 0;

    public int $skipped = 0;

    public int $invalid = 0;

    private int $penilaiId;

    private ?int $defaultTahun;

    private ?string $defaultBulan;

    public function __construct(?int $penilaiId = null, ?int $defaultTahun = null, ?string $defaultBulan = null)
    {
        $this->penilaiId = $penilaiId ?? (int) auth()->id();
        $this->defaultTahun = $defaultTahun;
        $this->defaultBulan = ($defaultBulan !== null && trim($defaultBulan) !== '') ? trim($defaultBulan) : null;
    }

    public function collection(Collection $rows): void
    {
        foreach ($rows as $row) {
            $rawKualitas = $row['kualitas'] ?? null;
            $rawKuantitas = $row['kuantitas'] ?? null;
            $rawPerilaku = $row['perilaku'] ?? null;

            // KRITIS: Jika ketiga komponen nilai kosong, lewati baris dan JANGAN simpan 0
            if ($this->isBlank($rawKualitas) && $this->isBlank($rawKuantitas) && $this->isBlank($rawPerilaku)) {
                $this->skipped++;

                continue;
            }

            $nip = trim(ltrim(trim((string) ($row['nip'] ?? '')), "'"));

            $rawPeriode = $row['periode'] ?? null;
            if ($this->isBlank($rawPeriode)) {
                $rawPeriode = $row['bulan'] ?? null;
            }
            if ($this->isBlank($rawPeriode)) {
                $rawPeriode = $this->defaultBulan;
            }

            $rawTahun = $row['tahun'] ?? null;
            if ($this->isBlank($rawTahun)) {
                $rawTahun = $this->defaultTahun;
            }

            $bulan = $this->parseBulan($rawPeriode);
            $tahun = is_numeric($rawTahun) ? (int) $rawTahun : null;

            if ($nip === '' || $bulan === null || $tahun === null || $tahun < 2000 || $tahun > 2100) {
                $this->invalid++;

                continue;
            }

            $kualitas = $this->parseScore($rawKualitas);
            $kuantitas = $this->parseScore($rawKuantitas);
            $perilaku = $this->parseScore($rawPerilaku);

            if ($kualitas === null || $kuantitas === null || $perilaku === null) {
                $this->invalid++;

                continue;
            }

            if ($this->penilaiId <= 0) {
                $this->skipped++;

                continue;
            }

            $pegawai = Pegawai::query()
                ->whereHas('user', fn ($q) => $q->where('is_active', true))
                ->where(function ($q) use ($nip): void {
                    $q->where('nip', $nip)
                        ->orWhere('nip_lama', $nip)
                        ->orWhere('nip_baru', $nip);
                })
                ->first();

            if (! $pegawai) {
                $this->skipped++;

                continue;
            }

            $userId = (int) $pegawai->user_id;

            // Cegah penilai menilai dirinya sendiri
            if ($userId === $this->penilaiId) {
                $this->skipped++;

                continue;
            }

            $nilaiAkhir = round(($kualitas + $kuantitas + $perilaku) / 3, 2);
            $aliases = PeriodeHelper::monthAliases($bulan);

            $existing = NilaiPegawai::query()
                ->where('user_id', $userId)
                ->where('penilai_id', $this->penilaiId)
                ->where('tahun', $tahun)
                ->whereIn('bulan', $aliases)
                ->first();

            if ($existing) {
                $existing->update([
                    'bulan' => $bulan,
                    'kualitas' => $kualitas,
                    'kuantitas' => $kuantitas,
                    'perilaku' => $perilaku,
                    'nilai_akhir' => $nilaiAkhir,
                ]);
                $this->updated++;
            } else {
                NilaiPegawai::create([
                    'user_id' => $userId,
                    'penilai_id' => $this->penilaiId,
                    'bulan' => $bulan,
                    'tahun' => $tahun,
                    'kualitas' => $kualitas,
                    'kuantitas' => $kuantitas,
                    'perilaku' => $perilaku,
                    'nilai_akhir' => $nilaiAkhir,
                ]);
                $this->created++;
            }
        }
    }

    public function getSummaryMessage(): string
    {
        return sprintf(
            'Import selesai: %d baru, %d diperbarui, %d dilewati, %d tidak valid.',
            $this->created,
            $this->updated,
            $this->skipped,
            $this->invalid,
        );
    }

    public function chunkSize(): int
    {
        return 200;
    }

    private function isBlank(mixed $value): bool
    {
        return $value === null || (is_string($value) && trim($value) === '');
    }

    private function parseScore(mixed $value): ?float
    {
        if ($this->isBlank($value)) {
            return null;
        }

        if (is_int($value) || is_float($value)) {
            $num = (float) $value;
        } elseif (is_string($value)) {
            $normalized = str_replace(',', '.', trim($value));
            if (! is_numeric($normalized)) {
                return null;
            }
            $num = (float) $normalized;
        } else {
            return null;
        }

        if ($num < 0 || $num > 100) {
            return null;
        }

        return round($num, 2);
    }

    private function parseBulan(mixed $bulanValue): ?string
    {
        if ($this->isBlank($bulanValue)) {
            return null;
        }

        if (is_numeric($bulanValue)) {
            $num = (int) $bulanValue;

            return ($num >= 1 && $num <= 12)
                ? PeriodeHelper::formatPeriodLabel($num)
                : null;
        }

        $trimmed = trim((string) $bulanValue);
        $lower = strtolower($trimmed);

        $prefixMap = [
            'jan' => 1,
            'feb' => 2,
            'mar' => 3,
            'apr' => 4,
            'mei' => 5,
            'may' => 5,
            'jun' => 6,
            'jul' => 7,
            'agu' => 8,
            'aug' => 8,
            'sep' => 9,
            'okt' => 10,
            'oct' => 10,
            'nov' => 11,
            'des' => 12,
            'dec' => 12,
        ];

        foreach ($prefixMap as $prefix => $monthNum) {
            if (str_starts_with($lower, $prefix)) {
                return PeriodeHelper::formatPeriodLabel($monthNum);
            }
        }

        $triwulanMap = [
            'triwulan 1' => 'Triwulan I',
            'triwulan i' => 'Triwulan I',
            'triwulan 2' => 'Triwulan II',
            'triwulan ii' => 'Triwulan II',
            'triwulan 3' => 'Triwulan III',
            'triwulan iii' => 'Triwulan III',
            'triwulan 4' => 'Triwulan IV',
            'triwulan iv' => 'Triwulan IV',
        ];

        if (isset($triwulanMap[$lower])) {
            return $triwulanMap[$lower];
        }

        return PeriodeHelper::formatPeriodLabel($trimmed);
    }
}
