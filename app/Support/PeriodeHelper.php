<?php

namespace App\Support;

use App\Models\PeriodeTahun;

class PeriodeHelper
{
    public const BULAN_MAP = [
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
    ];

    /** @var array<int, PeriodeTahun|null> */
    protected static array $yearCache = [];

    protected static ?int $activeYearCache = null;

    /** @var array<int, int>|null */
    protected static ?array $allYearsCache = null;

    public static function clearCache(): void
    {
        self::$yearCache = [];
        self::$activeYearCache = null;
        self::$allYearsCache = null;
    }

    public static function activeYear(): int
    {
        if (self::$activeYearCache !== null) {
            return self::$activeYearCache;
        }

        $active = PeriodeTahun::where('is_active', true)->first();

        return self::$activeYearCache = $active ? (int) $active->tahun : (int) now()->year;
    }

    /**
     * @return array<int, int>
     */
    public static function availableYears(): array
    {
        if (self::$allYearsCache !== null) {
            return self::$allYearsCache;
        }

        $years = PeriodeTahun::orderByDesc('tahun')->pluck('tahun', 'tahun')->map(fn ($y) => (int) $y)->toArray();

        if (empty($years)) {
            $current = (int) now()->year;
            $years = [$current => $current];
        }

        return self::$allYearsCache = $years;
    }

    /**
     * @return array<int, string>
     */
    public static function periodsForYear(int $tahun): array
    {
        if (! array_key_exists($tahun, self::$yearCache)) {
            self::$yearCache[$tahun] = PeriodeTahun::where('tahun', $tahun)->first();
        }

        $record = self::$yearCache[$tahun];
        if ($record && is_array($record->periode_aktif) && count($record->periode_aktif) > 0) {
            return array_values($record->periode_aktif);
        }

        return [
            ...array_values(self::BULAN_MAP),
            'Tahunan Penetapan',
            'Tahunan Penilaian',
            'Tahunan Dokumen Evaluasi',
        ];
    }

    /**
     * Daftar periode non-tahunan (bulanan atau triwulanan) untuk Dashboard / Nilai.
     *
     * @return array<int, string>
     */
    public static function nonAnnualPeriodsForYear(int $tahun): array
    {
        return array_values(array_filter(
            self::periodsForYear($tahun),
            fn (string $p): bool => stripos($p, 'tahunan') === false
        ));
    }

    /**
     * @return array<string, string>
     */
    public static function periodOptionsForYear(int $tahun, bool $excludeAnnual = false): array
    {
        $periods = $excludeAnnual ? self::nonAnnualPeriodsForYear($tahun) : self::periodsForYear($tahun);

        return array_combine($periods, $periods) ?: [];
    }

    public static function defaultPeriodForYear(int $tahun, bool $excludeAnnual = true): string
    {
        $periods = $excludeAnnual ? self::nonAnnualPeriodsForYear($tahun) : self::periodsForYear($tahun);

        if (empty($periods)) {
            return self::BULAN_MAP[(int) now()->month] ?? 'Januari';
        }

        // Jika periode memakai nama bulan kalender, prioritaskan bulan saat ini jika tersedia
        $currentMonthName = self::BULAN_MAP[(int) now()->month] ?? null;
        if ($currentMonthName && in_array($currentMonthName, $periods, true)) {
            return $currentMonthName;
        }

        // Jika periode memakai triwulan, pilih triwulan saat ini jika tersedia
        $quarterMap = [1 => 'Triwulan I', 2 => 'Triwulan II', 3 => 'Triwulan III', 4 => 'Triwulan IV'];
        $currentQuarter = $quarterMap[(int) ceil(now()->month / 3)] ?? null;
        if ($currentQuarter && in_array($currentQuarter, $periods, true)) {
            return $currentQuarter;
        }

        return $periods[0];
    }

    /**
     * Mengubah nilai bulan ('1' atau 'Januari' atau 'Triwulan I') menjadi label terbaca.
     */
    public static function formatPeriodLabel(string|int|null $bulan): string
    {
        if ($bulan === null || $bulan === '') {
            return '-';
        }

        if (is_numeric($bulan)) {
            return self::BULAN_MAP[(int) $bulan] ?? (string) $bulan;
        }

        return (string) $bulan;
    }

    /**
     * Mengembalikan seluruh alias format DB yang cocok (mis. 'Januari' -> ['1', 'Januari'])
     * agar data historis import Excel (integer) & data form baru (string) selalu cocok.
     *
     * @return array<int, string>
     */
    public static function monthAliases(string|int $bulan): array
    {
        $label = self::formatPeriodLabel($bulan);
        $num = array_search($label, self::BULAN_MAP, true);

        if ($num !== false) {
            return [(string) $num, $label];
        }

        return [$label];
    }

    /**
     * Normalisasi nomor HP Indonesia ke format wa.me (628xxxxxxxxxx).
     */
    public static function normalizeWhatsappPhone(?string $phone): ?string
    {
        if ($phone === null) {
            return null;
        }

        $digits = preg_replace('/\D+/', '', $phone) ?? '';
        if ($digits === '') {
            return null;
        }

        if (str_starts_with($digits, '0')) {
            $digits = '62' . substr($digits, 1);
        } elseif (! str_starts_with($digits, '62')) {
            $digits = '62' . $digits;
        }

        return strlen($digits) >= 10 ? $digits : null;
    }
}
