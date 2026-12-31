<?php

namespace App\Filament\Pages;

use App\Filament\Resources\CkpKipapps\CkpKipappResource;
use App\Models\CkpKipapp;
use App\Models\NilaiPegawai;
use App\Models\Pegawai;
use App\Models\User;
use App\Support\PeriodeHelper;
use BackedEnum;
use BezhanSalleh\FilamentShield\Traits\HasPageShield;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use UnitEnum;

class MonitoringCkpKipapp extends Page
{
    use HasPageShield;

    protected static string|UnitEnum|null $navigationGroup = 'CKP & KIPAPP';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBarSquare;

    protected static ?string $navigationLabel = 'Monitoring CKP';

    protected static ?string $title = 'Monitoring CKP KIPAPP';

    protected static ?string $slug = 'monitoring-ckp-kipapp';

    protected static ?int $navigationSort = 2;

    protected string $view = 'filament.pages.monitoring-ckp-kipapp';

    public int $tahun;

    public string $activeTab = 'ckp';

    public string $search = '';

    public bool $onlyIncomplete = false;

    /**
     * Request-scoped cache so monitoringCkpData and ckpSummary share a single query pass.
     *
     * @var array{rows: Collection<int, array<string, mixed>>, summary: array<string, mixed>}|null
     */
    protected ?array $ckpDatasetCache = null;

    protected ?int $ckpDatasetYear = null;

    public function mount(): void
    {
        $this->tahun = PeriodeHelper::activeYear();
    }

    public function updatedTahun(): void
    {
        $this->ckpDatasetCache = null;
        $this->ckpDatasetYear = null;

        unset(
            $this->periods,
            $this->nonAnnualPeriods,
            $this->monitoringCkpData,
            $this->ckpSummary,
            $this->monitoringNilaiData,
            $this->monitoringProgresData,
        );
    }

    public function updatedSearch(): void
    {
        unset(
            $this->monitoringCkpData,
            $this->monitoringNilaiData,
            $this->monitoringProgresData,
        );
    }

    public function updatedOnlyIncomplete(): void
    {
        unset(
            $this->monitoringCkpData,
            $this->monitoringNilaiData,
            $this->monitoringProgresData,
        );
    }

    public function getCkpResourceUrl(): string
    {
        return CkpKipappResource::getUrl('index');
    }

    /**
     * @return array<int, int>
     */
    #[Computed]
    public function availableYears(): array
    {
        return PeriodeHelper::availableYears();
    }

    /**
     * @return array<int, string>
     */
    #[Computed]
    public function periods(): array
    {
        return PeriodeHelper::periodsForYear($this->tahun);
    }

    /**
     * @return array<int, string>
     */
    #[Computed]
    public function nonAnnualPeriods(): array
    {
        return PeriodeHelper::nonAnnualPeriodsForYear($this->tahun);
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    #[Computed]
    public function monitoringCkpData(): Collection
    {
        return $this->applyRowFilters($this->resolveCkpDataset()['rows']);
    }

    /**
     * @return array{
     *     total_pegawai: int,
     *     lengkap_count: int,
     *     belum_count: int,
     *     rata_kelengkapan_persen: float,
     *     per_period_counts: array<string, int>,
     *     per_period_percentages: array<string, float>
     * }
     */
    #[Computed]
    public function ckpSummary(): array
    {
        return $this->resolveCkpDataset()['summary'];
    }

    /**
     * Tab 2: Monitoring penilaian kinerja yang dilakukan oleh setiap Ketua Tim aktif.
     *
     * @return Collection<int, array<string, mixed>>
     */
    #[Computed]
    public function monitoringNilaiData(): Collection
    {
        $periods = $this->nonAnnualPeriods;
        $totalPeriods = count($periods);

        $ketuaTimUsers = User::query()
            ->where('is_active', true)
            ->whereHas('roles', fn ($query) => $query->where('name', 'ketua_tim'))
            ->with('pegawai:id,user_id,nip,jabatan')
            ->orderBy('name')
            ->get(['id', 'name']);

        if ($ketuaTimUsers->isEmpty()) {
            return collect();
        }

        $totalPegawai = User::query()
            ->where('is_active', true)
            ->whereHas('pegawai')
            ->count();

        $assignedCounts = Pegawai::query()
            ->whereNotNull('penilai_id')
            ->whereHas('user', fn ($query) => $query->where('is_active', true))
            ->selectRaw('penilai_id, COUNT(*) as total')
            ->groupBy('penilai_id')
            ->pluck('total', 'penilai_id');

        $nilaiRows = NilaiPegawai::query()
            ->where('tahun', $this->tahun)
            ->whereNotNull('penilai_id')
            ->whereHas('user', fn ($query) => $query->where('is_active', true))
            ->whereHas('penilai', fn ($query) => $query->where('is_active', true))
            ->get(['penilai_id', 'user_id', 'bulan']);

        $penilaiMap = [];
        foreach ($nilaiRows as $row) {
            $periodLabel = PeriodeHelper::formatPeriodLabel($row->bulan);
            $penilaiMap[(int) $row->penilai_id][$periodLabel][(int) $row->user_id] = true;
        }

        $rows = $ketuaTimUsers->map(function (User $ketuaTim) use (
            $periods,
            $totalPeriods,
            $assignedCounts,
            $totalPegawai,
            $penilaiMap,
        ): array {
            $assignedCount = (int) ($assignedCounts[$ketuaTim->id] ?? 0);
            $target = $assignedCount > 0 ? $assignedCount : $totalPegawai;

            $status = [];
            $completedCount = 0;

            foreach ($periods as $period) {
                $jumlahDinilai = isset($penilaiMap[$ketuaTim->id][$period])
                    ? count($penilaiMap[$ketuaTim->id][$period])
                    : 0;
                $selesai = ($target > 0) && ($jumlahDinilai >= $target);

                if ($selesai) {
                    $completedCount++;
                }

                $status[$period] = [
                    'sudah' => $jumlahDinilai,
                    'total' => $target,
                    'selesai' => $selesai,
                ];
            }

            return [
                'user_id' => $ketuaTim->id,
                'name' => $ketuaTim->name,
                'nip' => $ketuaTim->pegawai?->nip ?? '',
                'jabatan' => $ketuaTim->pegawai?->jabatan ?? 'Ketua Tim',
                'status' => $status,
                'completed_count' => $completedCount,
                'total_periods' => $totalPeriods,
                'is_complete' => ($totalPeriods > 0) && ($completedCount >= $totalPeriods),
            ];
        });

        return $this->applyRowFilters($rows);
    }

    /**
     * Tab 3: Monitoring progres kelengkapan nilai kinerja untuk setiap pegawai aktif.
     *
     * @return Collection<int, array<string, mixed>>
     */
    #[Computed]
    public function monitoringProgresData(): Collection
    {
        $periods = $this->nonAnnualPeriods;
        $totalPeriods = count($periods);

        $totalPenilai = User::query()
            ->where('is_active', true)
            ->whereHas('roles', fn ($query) => $query->where('name', 'ketua_tim'))
            ->count();

        $pegawais = User::query()
            ->where('is_active', true)
            ->whereHas('pegawai')
            ->with('pegawai:id,user_id,nip,jabatan,penilai_id')
            ->orderBy('name')
            ->get(['id', 'name']);

        if ($pegawais->isEmpty()) {
            return collect();
        }

        $nilaiRows = NilaiPegawai::query()
            ->where('tahun', $this->tahun)
            ->whereNotNull('penilai_id')
            ->whereHas('user', fn ($query) => $query->where('is_active', true))
            ->whereHas('penilai', fn ($query) => $query->where('is_active', true))
            ->get(['user_id', 'penilai_id', 'bulan']);

        $progresMap = [];
        foreach ($nilaiRows as $row) {
            $periodLabel = PeriodeHelper::formatPeriodLabel($row->bulan);
            $progresMap[(int) $row->user_id][$periodLabel][(int) $row->penilai_id] = true;
        }

        $rows = $pegawais->map(function (User $pegawaiUser) use (
            $periods,
            $totalPeriods,
            $totalPenilai,
            $progresMap,
        ): array {
            $assignedPenilaiId = $pegawaiUser->pegawai?->penilai_id;
            $target = $assignedPenilaiId ? 1 : $totalPenilai;

            $status = [];
            $completedCount = 0;

            foreach ($periods as $period) {
                $jumlahAktual = isset($progresMap[$pegawaiUser->id][$period])
                    ? count($progresMap[$pegawaiUser->id][$period])
                    : 0;
                $lengkap = ($target > 0) && ($jumlahAktual >= $target);

                if ($lengkap) {
                    $completedCount++;
                }

                $status[$period] = [
                    'sudah' => $jumlahAktual,
                    'total' => $target,
                    'lengkap' => $lengkap,
                ];
            }

            return [
                'user_id' => $pegawaiUser->id,
                'name' => $pegawaiUser->name,
                'nip' => $pegawaiUser->pegawai?->nip ?? '',
                'jabatan' => $pegawaiUser->pegawai?->jabatan ?? '',
                'status' => $status,
                'completed_count' => $completedCount,
                'total_periods' => $totalPeriods,
                'is_complete' => ($totalPeriods > 0) && ($completedCount >= $totalPeriods),
            ];
        });

        return $this->applyRowFilters($rows);
    }

    /**
     * Build the full active-employee CKP matrix and KPI summary in a single query pass.
     *
     * @return array{rows: Collection<int, array<string, mixed>>, summary: array<string, mixed>}
     */
    protected function resolveCkpDataset(): array
    {
        if ($this->ckpDatasetCache !== null && $this->ckpDatasetYear === $this->tahun) {
            return $this->ckpDatasetCache;
        }

        $periods = $this->periods;
        $totalPeriods = count($periods);

        $users = User::query()
            ->where('is_active', true)
            ->whereHas('pegawai')
            ->with('pegawai:id,user_id,nip,jabatan')
            ->orderBy('name')
            ->get(['id', 'name']);

        $ckpRows = CkpKipapp::query()
            ->where('tahun', $this->tahun)
            ->select(['user_id', 'bulan'])
            ->distinct()
            ->get();

        $uploadedMap = [];
        foreach ($ckpRows as $row) {
            $userId = (int) $row->user_id;
            $rawBulan = (string) $row->bulan;
            $normalizedBulan = PeriodeHelper::formatPeriodLabel($row->bulan);

            $uploadedMap[$userId][$rawBulan] = true;
            $uploadedMap[$userId][$normalizedBulan] = true;
        }

        $perPeriodCounts = array_fill_keys($periods, 0);
        $lengkapCount = 0;
        $totalCompletedCells = 0;

        $rows = $users->map(function (User $user) use (
            $periods,
            $totalPeriods,
            $uploadedMap,
            &$perPeriodCounts,
            &$lengkapCount,
            &$totalCompletedCells,
        ): array {
            $status = [];
            $completedCount = 0;

            foreach ($periods as $period) {
                $uploaded = isset($uploadedMap[$user->id][$period]);
                $status[$period] = $uploaded;

                if ($uploaded) {
                    $completedCount++;
                    $perPeriodCounts[$period]++;
                }
            }

            $isComplete = ($totalPeriods > 0) && ($completedCount >= $totalPeriods);
            if ($isComplete) {
                $lengkapCount++;
            }

            $totalCompletedCells += $completedCount;

            return [
                'user_id' => $user->id,
                'name' => $user->name,
                'nip' => $user->pegawai?->nip ?? '',
                'jabatan' => $user->pegawai?->jabatan ?? '',
                'status' => $status,
                'completed_count' => $completedCount,
                'total_periods' => $totalPeriods,
                'completion_percent' => $totalPeriods > 0
                    ? round(($completedCount / $totalPeriods) * 100, 1)
                    : 0.0,
                'is_complete' => $isComplete,
            ];
        });

        $totalPegawai = $users->count();
        $totalPossibleCells = $totalPegawai * $totalPeriods;

        $perPeriodPercentages = [];
        foreach ($perPeriodCounts as $period => $count) {
            $perPeriodPercentages[$period] = $totalPegawai > 0
                ? round(($count / $totalPegawai) * 100, 1)
                : 0.0;
        }

        $this->ckpDatasetYear = $this->tahun;
        $this->ckpDatasetCache = [
            'rows' => $rows,
            'summary' => [
                'total_pegawai' => $totalPegawai,
                'lengkap_count' => $lengkapCount,
                'belum_count' => max($totalPegawai - $lengkapCount, 0),
                'rata_kelengkapan_persen' => $totalPossibleCells > 0
                    ? round(($totalCompletedCells / $totalPossibleCells) * 100, 1)
                    : 0.0,
                'per_period_counts' => $perPeriodCounts,
                'per_period_percentages' => $perPeriodPercentages,
            ],
        ];

        return $this->ckpDatasetCache;
    }

    /**
     * Filter rows by employee name/NIP substring and completion toggle.
     *
     * @param  Collection<int, array<string, mixed>>  $rows
     * @return Collection<int, array<string, mixed>>
     */
    protected function applyRowFilters(Collection $rows): Collection
    {
        $needle = mb_strtolower(trim($this->search));

        return $rows
            ->filter(function (array $row) use ($needle): bool {
                if ($this->onlyIncomplete && ($row['is_complete'] ?? false)) {
                    return false;
                }

                if ($needle === '') {
                    return true;
                }

                $name = mb_strtolower((string) ($row['name'] ?? ''));
                $nip = mb_strtolower((string) ($row['nip'] ?? ''));

                return str_contains($name, $needle) || str_contains($nip, $needle);
            })
            ->values();
    }
}
