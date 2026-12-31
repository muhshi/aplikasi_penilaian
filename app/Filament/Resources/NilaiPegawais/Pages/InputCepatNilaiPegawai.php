<?php

namespace App\Filament\Resources\NilaiPegawais\Pages;

use App\Filament\Resources\NilaiPegawais\NilaiPegawaiResource;
use App\Models\NilaiPegawai;
use App\Models\Pegawai;
use App\Models\User;
use App\Support\PeriodeHelper;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Filament\Support\Enums\Width;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Computed;

class InputCepatNilaiPegawai extends Page
{
    protected static string $resource = NilaiPegawaiResource::class;

    protected static ?string $title = 'Input Cepat Nilai Pegawai';

    protected string $view = 'filament.resources.nilai-pegawais.pages.input-cepat-nilai-pegawai';

    public int $tahun;

    public string $bulan = '';

    public int $penilaiId;

    public string $search = '';

    public bool $onlyUnrated = false;

    public ?int $defaultScore = 85;

    /**
     * @var array<int, array{user_id: int, name: string, nip: string, jabatan: string, kualitas: string, kuantitas: string, perilaku: string, saved: bool}>
     */
    public array $rows = [];

    public static function canAccess(array $parameters = []): bool
    {
        return auth()->user()?->hasAnyRole(['super_admin', 'ketua_tim']) ?? false;
    }

    public static function authorizeResourceAccess(): void
    {
        abort_unless(static::canAccess(), 403);
    }

    public function getMaxContentWidth(): Width|string|null
    {
        return Width::Full;
    }

    public function mount(): void
    {
        $this->tahun = PeriodeHelper::activeYear();
        $this->bulan = PeriodeHelper::defaultPeriodForYear($this->tahun, excludeAnnual: true);
        $this->penilaiId = (int) auth()->id();

        $this->loadRows();
    }

    public function updatedTahun(): void
    {
        $this->bulan = PeriodeHelper::defaultPeriodForYear($this->tahun, excludeAnnual: true);
        unset($this->availablePeriods, $this->filteredRows, $this->summary);

        $this->loadRows();
    }

    public function updatedBulan(): void
    {
        unset($this->filteredRows, $this->summary);

        $this->loadRows();
    }

    public function updatedPenilaiId(): void
    {
        if (! auth()->user()?->hasRole('super_admin')) {
            $this->penilaiId = (int) auth()->id();
        } elseif ($this->penilaiId <= 0) {
            $this->penilaiId = (int) auth()->id();
        }

        unset($this->filteredRows, $this->summary);

        $this->loadRows();
    }

    public function updatedSearch(): void
    {
        unset($this->filteredRows);
    }

    public function updatedOnlyUnrated(): void
    {
        unset($this->filteredRows);
    }

    public function loadRows(): void
    {
        $this->resetValidation();

        $penilaiId = $this->resolvedPenilaiId();

        $hasSubordinates = Pegawai::query()
            ->where('penilai_id', $penilaiId)
            ->where('user_id', '!=', $penilaiId)
            ->whereHas('user', fn ($q) => $q->where('is_active', true))
            ->exists();

        $users = User::query()
            ->select(['id', 'name', 'nip', 'jabatan'])
            ->where('is_active', true)
            ->where('id', '!=', $penilaiId)
            ->whereHas('pegawai', function ($q) use ($hasSubordinates, $penilaiId): void {
                if ($hasSubordinates) {
                    $q->where('penilai_id', $penilaiId);
                }
            })
            ->with('pegawai:id,user_id,nip,jabatan')
            ->orderBy('name')
            ->get();

        $existingScores = $users->isEmpty()
            ? collect()
            : NilaiPegawai::query()
                ->where('penilai_id', $penilaiId)
                ->where('tahun', $this->tahun)
                ->whereIn('bulan', PeriodeHelper::monthAliases($this->bulan))
                ->whereIn('user_id', $users->pluck('id'))
                ->get()
                ->keyBy('user_id');

        $rows = [];

        foreach ($users as $user) {
            /** @var NilaiPegawai|null $existing */
            $existing = $existingScores->get($user->id);

            $rows[$user->id] = [
                'user_id' => (int) $user->id,
                'name' => (string) $user->name,
                'nip' => (string) ($user->pegawai?->nip ?? $user->nip ?? ''),
                'jabatan' => (string) ($user->pegawai?->jabatan ?? $user->jabatan ?? ''),
                'kualitas' => $existing ? $this->formatScoreForInput($existing->kualitas) : '',
                'kuantitas' => $existing ? $this->formatScoreForInput($existing->kuantitas) : '',
                'perilaku' => $existing ? $this->formatScoreForInput($existing->perilaku) : '',
                'saved' => $existing !== null,
            ];
        }

        $this->rows = $rows;

        unset($this->filteredRows, $this->summary);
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
     * @return array<string, string>
     */
    #[Computed]
    public function availablePeriods(): array
    {
        return PeriodeHelper::periodOptionsForYear($this->tahun, excludeAnnual: true);
    }

    /**
     * @return array<int, string>
     */
    #[Computed]
    public function availablePenilais(): array
    {
        $options = User::query()
            ->where('is_active', true)
            ->whereHas('roles', fn ($q) => $q->where('name', 'ketua_tim'))
            ->orderBy('name')
            ->pluck('name', 'id')
            ->all();

        $currentUser = auth()->user();
        if ($currentUser && ! array_key_exists($currentUser->id, $options)) {
            $options = [$currentUser->id => $currentUser->name] + $options;
        }

        return $options;
    }

    /**
     * @return array<int, array{user_id: int, name: string, nip: string, jabatan: string, kualitas: string, kuantitas: string, perilaku: string, saved: bool}>
     */
    #[Computed]
    public function filteredRows(): array
    {
        $needle = mb_strtolower(trim($this->search));

        return array_filter($this->rows, function (array $row) use ($needle): bool {
            if ($this->onlyUnrated && (bool) ($row['saved'] ?? false)) {
                return false;
            }

            if ($needle !== '') {
                $haystack = mb_strtolower(
                    ($row['name'] ?? '') . ' ' . ($row['nip'] ?? '') . ' ' . ($row['jabatan'] ?? '')
                );

                if (! str_contains($haystack, $needle)) {
                    return false;
                }
            }

            return true;
        });
    }

    /**
     * @return array{total: int, rated: int, unrated: int, percent: float}
     */
    #[Computed]
    public function summary(): array
    {
        $total = count($this->rows);
        $rated = 0;

        foreach ($this->rows as $row) {
            if (! empty($row['saved'])) {
                $rated++;
            }
        }

        $unrated = $total - $rated;
        $percent = $total > 0 ? round(($rated / $total) * 100, 1) : 0.0;

        return [
            'total' => $total,
            'rated' => $rated,
            'unrated' => $unrated,
            'percent' => $percent,
        ];
    }

    public function saveAll(): void
    {
        abort_unless(static::canAccess(), 403);

        $this->resetValidation();

        $penilaiId = $this->resolvedPenilaiId();
        $bulan = PeriodeHelper::formatPeriodLabel($this->bulan);
        $aliases = PeriodeHelper::monthAliases($bulan);

        $toSave = [];
        $errors = [];

        foreach ($this->rows as $userId => $row) {
            $uid = (int) ($row['user_id'] ?? $userId);

            if ($uid === $penilaiId) {
                continue;
            }

            if ($this->isRowCompletelyEmpty($row)) {
                continue;
            }

            $validated = $this->validateRowScores($row);

            if (is_string($validated)) {
                $this->addError("rows.{$uid}", $validated);
                $errors[] = $validated;

                continue;
            }

            $toSave[$uid] = $validated;
        }

        if (! empty($errors)) {
            $preview = array_slice($errors, 0, 3);
            $extraCount = count($errors) - count($preview);
            $body = implode(' ', $preview);

            if ($extraCount > 0) {
                $body .= " (+{$extraCount} kesalahan lainnya)";
            }

            Notification::make()
                ->title('Validasi Nilai Gagal')
                ->body($body)
                ->danger()
                ->send();

            return;
        }

        if (empty($toSave)) {
            Notification::make()
                ->title('Belum Ada Nilai untuk Disimpan')
                ->body('Isi minimal satu baris pegawai sebelum menyimpan.')
                ->warning()
                ->send();

            return;
        }

        DB::transaction(function () use ($toSave, $penilaiId, $bulan, $aliases): void {
            foreach ($toSave as $uid => $scores) {
                $this->persistRowScore($uid, $penilaiId, $this->tahun, $bulan, $aliases, $scores);
            }
        });

        foreach ($toSave as $uid => $scores) {
            if (isset($this->rows[$uid])) {
                $this->rows[$uid]['kualitas'] = $this->formatScoreForInput($scores['kualitas']);
                $this->rows[$uid]['kuantitas'] = $this->formatScoreForInput($scores['kuantitas']);
                $this->rows[$uid]['perilaku'] = $this->formatScoreForInput($scores['perilaku']);
                $this->rows[$uid]['saved'] = true;
            }
        }

        unset($this->filteredRows, $this->summary);

        $savedCount = count($toSave);

        Notification::make()
            ->title('Nilai Berhasil Disimpan')
            ->body("{$savedCount} nilai pegawai untuk periode {$bulan} {$this->tahun} berhasil disimpan.")
            ->success()
            ->send();
    }

    public function saveRow(int $userId): void
    {
        abort_unless(static::canAccess(), 403);

        $penilaiId = $this->resolvedPenilaiId();

        if ($userId === $penilaiId || ! isset($this->rows[$userId])) {
            Notification::make()
                ->title('Baris Tidak Valid')
                ->body('Pegawai target tidak ditemukan atau tidak diperkenankan menilai diri sendiri.')
                ->danger()
                ->send();

            return;
        }

        $this->resetErrorBag("rows.{$userId}");

        $row = $this->rows[$userId];
        $validated = $this->validateRowScores($row);

        if (is_string($validated)) {
            $this->addError("rows.{$userId}", $validated);

            Notification::make()
                ->title('Validasi Nilai Gagal')
                ->body($validated)
                ->danger()
                ->send();

            return;
        }

        $bulan = PeriodeHelper::formatPeriodLabel($this->bulan);
        $aliases = PeriodeHelper::monthAliases($bulan);

        DB::transaction(function () use ($userId, $penilaiId, $bulan, $aliases, $validated): void {
            $this->persistRowScore($userId, $penilaiId, $this->tahun, $bulan, $aliases, $validated);
        });

        $this->rows[$userId]['kualitas'] = $this->formatScoreForInput($validated['kualitas']);
        $this->rows[$userId]['kuantitas'] = $this->formatScoreForInput($validated['kuantitas']);
        $this->rows[$userId]['perilaku'] = $this->formatScoreForInput($validated['perilaku']);
        $this->rows[$userId]['saved'] = true;

        unset($this->filteredRows, $this->summary);

        Notification::make()
            ->title('Nilai Baris Disimpan')
            ->body("Nilai {$row['name']} ({$bulan} {$this->tahun}) berhasil disimpan.")
            ->success()
            ->send();
    }

    public function copyFromPreviousPeriod(): void
    {
        abort_unless(static::canAccess(), 403);

        $penilaiId = $this->resolvedPenilaiId();
        $currentPeriods = PeriodeHelper::nonAnnualPeriodsForYear($this->tahun);
        $currentIndex = array_search($this->bulan, $currentPeriods, true);

        $prevYear = $this->tahun;
        $prevPeriod = null;

        if ($currentIndex !== false && $currentIndex > 0) {
            $prevPeriod = $currentPeriods[$currentIndex - 1];
        } else {
            $prevYear = $this->tahun - 1;
            $prevPeriods = PeriodeHelper::nonAnnualPeriodsForYear($prevYear);
            if (! empty($prevPeriods)) {
                $prevPeriod = $prevPeriods[count($prevPeriods) - 1];
            }
        }

        if ($prevPeriod === null) {
            Notification::make()
                ->title('Periode Sebelumnya Tidak Tersedia')
                ->body('Tidak ditemukan periode sebelumnya untuk disalin.')
                ->warning()
                ->send();

            return;
        }

        $userIds = array_keys($this->rows);

        if (empty($userIds)) {
            Notification::make()
                ->title('Tidak Ada Pegawai Target')
                ->body('Tidak ada baris pegawai yang tersedia untuk diisi.')
                ->warning()
                ->send();

            return;
        }

        $previousScores = NilaiPegawai::query()
            ->where('penilai_id', $penilaiId)
            ->where('tahun', $prevYear)
            ->whereIn('bulan', PeriodeHelper::monthAliases($prevPeriod))
            ->whereIn('user_id', $userIds)
            ->get()
            ->keyBy('user_id');

        $copiedCount = 0;

        foreach ($this->rows as $uid => $row) {
            if (! $this->isRowCompletelyEmpty($row)) {
                continue;
            }

            /** @var NilaiPegawai|null $prev */
            $prev = $previousScores->get($uid);

            if (! $prev) {
                continue;
            }

            $this->rows[$uid]['kualitas'] = $this->formatScoreForInput($prev->kualitas);
            $this->rows[$uid]['kuantitas'] = $this->formatScoreForInput($prev->kuantitas);
            $this->rows[$uid]['perilaku'] = $this->formatScoreForInput($prev->perilaku);
            $copiedCount++;
        }

        unset($this->filteredRows, $this->summary);

        if ($copiedCount > 0) {
            Notification::make()
                ->title('Berhasil Menyalin Nilai')
                ->body("{$copiedCount} baris kosong diisi dari periode {$prevPeriod} {$prevYear}. Klik Simpan Semua untuk menyimpan ke database.")
                ->success()
                ->send();
        } else {
            Notification::make()
                ->title('Tidak Ada Baris yang Disalin')
                ->body("Tidak ditemukan nilai periode {$prevPeriod} {$prevYear} untuk baris yang masih kosong.")
                ->warning()
                ->send();
        }
    }

    public function applyDefaultScores(): void
    {
        abort_unless(static::canAccess(), 403);

        if ($this->defaultScore === null || $this->defaultScore < 0 || $this->defaultScore > 100) {
            Notification::make()
                ->title('Nilai Default Tidak Valid')
                ->body('Nilai default harus berupa angka antara 0 sampai 100.')
                ->danger()
                ->send();

            return;
        }

        $scoreText = (string) $this->defaultScore;
        $filledCount = 0;

        foreach ($this->rows as $uid => $row) {
            if (! $this->isRowCompletelyEmpty($row)) {
                continue;
            }

            $this->rows[$uid]['kualitas'] = $scoreText;
            $this->rows[$uid]['kuantitas'] = $scoreText;
            $this->rows[$uid]['perilaku'] = $scoreText;
            $filledCount++;
        }

        unset($this->filteredRows, $this->summary);

        if ($filledCount > 0) {
            Notification::make()
                ->title('Nilai Default Diterapkan')
                ->body("{$filledCount} baris kosong diisi nilai {$scoreText}. Klik Simpan Semua untuk menyimpan perubahan.")
                ->success()
                ->send();
        } else {
            Notification::make()
                ->title('Semua Baris Sudah Terisi')
                ->body('Tidak ada baris kosong yang perlu diisi nilai default.')
                ->info()
                ->send();
        }
    }

    protected function resolvedPenilaiId(): int
    {
        if (auth()->user()?->hasRole('super_admin') && $this->penilaiId > 0) {
            return $this->penilaiId;
        }

        return (int) auth()->id();
    }

    protected function isEmptyScore(mixed $value): bool
    {
        return $value === null || (is_string($value) && trim($value) === '');
    }

    /**
     * @param  array<string, mixed>  $row
     */
    protected function isRowCompletelyEmpty(array $row): bool
    {
        return $this->isEmptyScore($row['kualitas'] ?? null)
            && $this->isEmptyScore($row['kuantitas'] ?? null)
            && $this->isEmptyScore($row['perilaku'] ?? null);
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array{kualitas: float, kuantitas: float, perilaku: float, nilai_akhir: float}|string
     */
    protected function validateRowScores(array $row): array|string
    {
        $name = (string) ($row['name'] ?? 'Pegawai');
        $rawValues = [
            'kualitas' => $row['kualitas'] ?? null,
            'kuantitas' => $row['kuantitas'] ?? null,
            'perilaku' => $row['perilaku'] ?? null,
        ];

        $parsed = [];

        foreach ($rawValues as $field => $raw) {
            if ($this->isEmptyScore($raw)) {
                return "Semua komponen nilai (Kualitas, Kuantitas, Perilaku) wajib diisi untuk {$name}.";
            }

            $normalized = is_string($raw) ? str_replace(',', '.', trim($raw)) : $raw;

            if (! is_numeric($normalized)) {
                return "Nilai {$field} untuk {$name} harus berupa angka antara 0 sampai 100.";
            }

            $numeric = (float) $normalized;

            if ($numeric < 0 || $numeric > 100) {
                return "Nilai {$field} untuk {$name} harus berada di rentang 0 sampai 100.";
            }

            $parsed[$field] = round($numeric, 2);
        }

        $parsed['nilai_akhir'] = round(($parsed['kualitas'] + $parsed['kuantitas'] + $parsed['perilaku']) / 3, 2);

        return $parsed;
    }

    /**
     * @param  array<int, string>  $aliases
     * @param  array{kualitas: float, kuantitas: float, perilaku: float, nilai_akhir: float}  $scores
     */
    protected function persistRowScore(
        int $userId,
        int $penilaiId,
        int $tahun,
        string $bulan,
        array $aliases,
        array $scores,
    ): void {
        $existing = NilaiPegawai::query()
            ->where('user_id', $userId)
            ->where('penilai_id', $penilaiId)
            ->where('tahun', $tahun)
            ->whereIn('bulan', $aliases)
            ->first();

        if ($existing) {
            $existing->update([
                'bulan' => $bulan,
                'kualitas' => $scores['kualitas'],
                'kuantitas' => $scores['kuantitas'],
                'perilaku' => $scores['perilaku'],
                'nilai_akhir' => $scores['nilai_akhir'],
            ]);

            return;
        }

        NilaiPegawai::updateOrCreate(
            [
                'user_id' => $userId,
                'penilai_id' => $penilaiId,
                'tahun' => $tahun,
                'bulan' => $bulan,
            ],
            [
                'kualitas' => $scores['kualitas'],
                'kuantitas' => $scores['kuantitas'],
                'perilaku' => $scores['perilaku'],
                'nilai_akhir' => $scores['nilai_akhir'],
            ]
        );
    }

    protected function formatScoreForInput(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        $float = (float) $value;

        if (abs($float - round($float)) < 0.0001) {
            return (string) (int) round($float);
        }

        return rtrim(rtrim(number_format($float, 2, '.', ''), '0'), '.');
    }
}
