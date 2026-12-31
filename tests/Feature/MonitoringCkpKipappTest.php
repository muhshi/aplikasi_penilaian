<?php

namespace Tests\Feature;

use App\Filament\Pages\MonitoringCkpKipapp;
use App\Models\CkpKipapp;
use App\Models\NilaiPegawai;
use App\Models\Pegawai;
use App\Models\PeriodeTahun;
use App\Models\User;
use App\Support\PeriodeHelper;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class MonitoringCkpKipappTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        PeriodeHelper::clearCache();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    protected function createAdminUser(): User
    {
        $role = Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']);
        $perm = Permission::firstOrCreate(['name' => 'View:MonitoringCkpKipapp', 'guard_name' => 'web']);
        $role->givePermissionTo($perm);

        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole($role);

        return $admin;
    }

    protected function createEmployee(
        string $name,
        bool $isActive = true,
        ?int $penilaiId = null,
        ?string $nip = null,
        int $seq = 1,
    ): User {
        $user = User::factory()->create([
            'name' => $name,
            'is_active' => $isActive,
        ]);

        $nipValue = $nip ?? sprintf('19900101201503%04d', $seq);
        $nipLama = sprintf('34005%04d', $seq);

        Pegawai::create([
            'user_id' => $user->id,
            'penilai_id' => $penilaiId,
            'nip' => $nipValue,
            'nip_lama' => $nipLama,
            'jabatan' => 'Statistisi Ahli Pertama',
        ]);

        return $user;
    }

    public function test_excludes_inactive_users_from_ckp_matrix_and_kpi_summary(): void
    {
        PeriodeTahun::create([
            'tahun' => 2026,
            'is_active' => true,
            'periode_aktif' => ['Triwulan I', 'Triwulan II', 'Tahunan Penetapan'],
        ]);
        PeriodeHelper::clearCache();

        $activeComplete = $this->createEmployee('Andi Aktif', true, null, null, 1);
        $activePartial = $this->createEmployee('Budi Parsial', true, null, null, 2);
        $retired = $this->createEmployee('Candra Pensiun', false, null, null, 3);

        foreach (['Triwulan I', 'Triwulan II', 'Tahunan Penetapan'] as $period) {
            CkpKipapp::create([
                'user_id' => $activeComplete->id,
                'nama_file' => "ckp-documents/andi-{$period}.pdf",
                'bulan' => $period,
                'tahun' => 2026,
            ]);
            CkpKipapp::create([
                'user_id' => $retired->id,
                'nama_file' => "ckp-documents/candra-{$period}.pdf",
                'bulan' => $period,
                'tahun' => 2026,
            ]);
        }

        CkpKipapp::create([
            'user_id' => $activePartial->id,
            'nama_file' => 'ckp-documents/budi-tw1.pdf',
            'bulan' => 'Triwulan I',
            'tahun' => 2026,
        ]);

        $this->actingAs($this->createAdminUser());

        $component = Livewire::test(MonitoringCkpKipapp::class);
        $instance = $component->instance();

        $rows = $instance->monitoringCkpData;
        $summary = $instance->ckpSummary;

        $this->assertCount(2, $rows);
        $this->assertSame(['Andi Aktif', 'Budi Parsial'], $rows->pluck('name')->all());
        $this->assertSame(2, $summary['total_pegawai']);
        $this->assertSame(1, $summary['lengkap_count']);
        $this->assertSame(1, $summary['belum_count']);
        $this->assertSame(66.7, $summary['rata_kelengkapan_persen']);
        $this->assertSame([
            'Triwulan I' => 2,
            'Triwulan II' => 1,
            'Tahunan Penetapan' => 1,
        ], $summary['per_period_counts']);

        $component
            ->assertSee('Andi Aktif')
            ->assertSee('Budi Parsial')
            ->assertDontSee('Candra Pensiun');
    }

    public function test_supports_2026_quarterly_periods_across_all_three_tabs(): void
    {
        PeriodeTahun::create([
            'tahun' => 2026,
            'is_active' => true,
            'periode_aktif' => ['Triwulan I', 'Triwulan II', 'Tahunan Penetapan'],
        ]);
        PeriodeHelper::clearCache();

        $ketuaRole = Role::firstOrCreate(['name' => 'ketua_tim', 'guard_name' => 'web']);

        $activeKetua = User::factory()->create(['name' => 'Ketua Tim Aktif', 'is_active' => true]);
        $activeKetua->assignRole($ketuaRole);

        $inactiveKetua = User::factory()->create(['name' => 'Ketua Tim Nonaktif', 'is_active' => false]);
        $inactiveKetua->assignRole($ketuaRole);

        $pegawai1 = $this->createEmployee('Dina Pertama', true, $activeKetua->id, null, 11);
        $pegawai2 = $this->createEmployee('Eko Kedua', true, $activeKetua->id, null, 12);
        $retiredPegawai = $this->createEmployee('Fajar Pensiun', false, $activeKetua->id, null, 13);

        CkpKipapp::create([
            'user_id' => $pegawai1->id,
            'nama_file' => 'ckp-documents/dina-tw1.pdf',
            'bulan' => 'Triwulan I',
            'tahun' => 2026,
        ]);

        // NilaiPegawai untuk Triwulan I & II
        NilaiPegawai::create([
            'user_id' => $pegawai1->id,
            'penilai_id' => $activeKetua->id,
            'bulan' => 'Triwulan I',
            'tahun' => 2026,
            'nilai_akhir' => 95,
        ]);
        NilaiPegawai::create([
            'user_id' => $pegawai1->id,
            'penilai_id' => $activeKetua->id,
            'bulan' => 'Triwulan II',
            'tahun' => 2026,
            'nilai_akhir' => 92,
        ]);
        NilaiPegawai::create([
            'user_id' => $pegawai2->id,
            'penilai_id' => $activeKetua->id,
            'bulan' => 'Triwulan I',
            'tahun' => 2026,
            'nilai_akhir' => 90,
        ]);
        // Penilaian terhadap pegawai pensiun tidak boleh dihitung
        NilaiPegawai::create([
            'user_id' => $retiredPegawai->id,
            'penilai_id' => $activeKetua->id,
            'bulan' => 'Triwulan II',
            'tahun' => 2026,
            'nilai_akhir' => 88,
        ]);

        $this->actingAs($this->createAdminUser());

        $component = Livewire::test(MonitoringCkpKipapp::class);
        $instance = $component->instance();

        // Tab 1: CKP
        $this->assertSame(['Triwulan I', 'Triwulan II', 'Tahunan Penetapan'], $instance->periods);
        $ckpDina = $instance->monitoringCkpData->firstWhere('name', 'Dina Pertama');
        $this->assertTrue($ckpDina['status']['Triwulan I']);
        $this->assertFalse($ckpDina['status']['Triwulan II']);

        // Tab 2: Penilaian oleh Ketua Tim
        $this->assertSame(['Triwulan I', 'Triwulan II'], $instance->nonAnnualPeriods);
        $nilaiRows = $instance->monitoringNilaiData;
        $this->assertCount(1, $nilaiRows);
        $this->assertSame('Ketua Tim Aktif', $nilaiRows->first()['name']);
        $this->assertSame(['sudah' => 2, 'total' => 2, 'selesai' => true], $nilaiRows->first()['status']['Triwulan I']);
        $this->assertSame(['sudah' => 1, 'total' => 2, 'selesai' => false], $nilaiRows->first()['status']['Triwulan II']);

        // Tab 3: Progres Nilai Pegawai
        $progresRows = $instance->monitoringProgresData;
        $this->assertCount(2, $progresRows);
        $progresDina = $progresRows->firstWhere('name', 'Dina Pertama');
        $progresEko = $progresRows->firstWhere('name', 'Eko Kedua');
        $this->assertSame(['sudah' => 1, 'total' => 1, 'lengkap' => true], $progresDina['status']['Triwulan I']);
        $this->assertSame(['sudah' => 1, 'total' => 1, 'lengkap' => true], $progresDina['status']['Triwulan II']);
        $this->assertSame(['sudah' => 1, 'total' => 1, 'lengkap' => true], $progresEko['status']['Triwulan I']);
        $this->assertSame(['sudah' => 0, 'total' => 1, 'lengkap' => false], $progresEko['status']['Triwulan II']);

        // Switching tabs renders cleanly
        $component->set('activeTab', 'penilai')
            ->assertSee('Ketua Tim Aktif')
            ->assertDontSee('Ketua Tim Nonaktif')
            ->set('activeTab', 'progres')
            ->assertSee('Dina Pertama')
            ->assertSee('Eko Kedua')
            ->assertDontSee('Fajar Pensiun');
    }

    public function test_supports_2025_monthly_periods_with_legacy_numeric_bulan(): void
    {
        PeriodeTahun::create([
            'tahun' => 2025,
            'is_active' => false,
            'periode_aktif' => ['Januari', 'Februari'],
        ]);
        PeriodeTahun::create([
            'tahun' => 2026,
            'is_active' => true,
            'periode_aktif' => ['Triwulan I', 'Triwulan II'],
        ]);
        PeriodeHelper::clearCache();

        $ketuaRole = Role::firstOrCreate(['name' => 'ketua_tim', 'guard_name' => 'web']);
        $ketua = User::factory()->create(['name' => 'Ketua 2025', 'is_active' => true]);
        $ketua->assignRole($ketuaRole);

        $pegawai = $this->createEmployee('Gita 2025', true, $ketua->id, null, 21);

        // Legacy integer-as-string '1' should normalize to 'Januari'
        CkpKipapp::create([
            'user_id' => $pegawai->id,
            'nama_file' => 'ckp-documents/gita-jan.pdf',
            'bulan' => '1',
            'tahun' => 2025,
        ]);

        NilaiPegawai::create([
            'user_id' => $pegawai->id,
            'penilai_id' => $ketua->id,
            'bulan' => '1',
            'tahun' => 2025,
            'nilai_akhir' => 94,
        ]);

        $this->actingAs($this->createAdminUser());

        $component = Livewire::test(MonitoringCkpKipapp::class)
            ->set('tahun', 2025);

        $instance = $component->instance();

        $this->assertSame(['Januari', 'Februari'], $instance->periods);
        $this->assertTrue($instance->monitoringCkpData->first()['status']['Januari']);
        $this->assertFalse($instance->monitoringCkpData->first()['status']['Februari']);
        $this->assertTrue($instance->monitoringNilaiData->first()['status']['Januari']['selesai']);
        $this->assertFalse($instance->monitoringNilaiData->first()['status']['Februari']['selesai']);
        $this->assertTrue($instance->monitoringProgresData->first()['status']['Januari']['lengkap']);
        $this->assertFalse($instance->monitoringProgresData->first()['status']['Februari']['lengkap']);
    }

    public function test_search_and_only_incomplete_filters_work_correctly(): void
    {
        PeriodeTahun::create([
            'tahun' => 2026,
            'is_active' => true,
            'periode_aktif' => ['Triwulan I', 'Triwulan II'],
        ]);
        PeriodeHelper::clearCache();

        $budi = $this->createEmployee('Budi Santoso', true, null, '198801012010011001', 31);
        $siti = $this->createEmployee('Siti Aminah', true, null, '199001012015032001', 32);
        $andi = $this->createEmployee('Andi Pratama', true, null, '199202022018011002', 33);

        // Budi lengkap
        foreach (['Triwulan I', 'Triwulan II'] as $period) {
            CkpKipapp::create([
                'user_id' => $budi->id,
                'nama_file' => "ckp-documents/budi-{$period}.pdf",
                'bulan' => $period,
                'tahun' => 2026,
            ]);
        }

        // Siti baru Triwulan I
        CkpKipapp::create([
            'user_id' => $siti->id,
            'nama_file' => 'ckp-documents/siti-tw1.pdf',
            'bulan' => 'Triwulan I',
            'tahun' => 2026,
        ]);

        // Andi belum sama sekali (no CKP records)
        $this->assertNotNull($andi);

        $this->actingAs($this->createAdminUser());

        $component = Livewire::test(MonitoringCkpKipapp::class);

        // Search by name (case-insensitive)
        $component->set('search', 'siti');
        $this->assertSame(['Siti Aminah'], $component->instance()->monitoringCkpData->pluck('name')->all());

        // Search by NIP
        $component->set('search', '19920202');
        $this->assertSame(['Andi Pratama'], $component->instance()->monitoringCkpData->pluck('name')->all());

        // Toggle onlyIncomplete
        $component->set('search', '')->set('onlyIncomplete', true);
        $this->assertSame(['Andi Pratama', 'Siti Aminah'], $component->instance()->monitoringCkpData->pluck('name')->all());

        // KPI summary stays anchored to all active employees
        $this->assertSame(3, $component->instance()->ckpSummary['total_pegawai']);
        $this->assertSame(1, $component->instance()->ckpSummary['lengkap_count']);
        $this->assertSame(2, $component->instance()->ckpSummary['belum_count']);
    }

    public function test_query_count_stays_within_budget_for_many_employees(): void
    {
        PeriodeTahun::create([
            'tahun' => 2026,
            'is_active' => true,
            'periode_aktif' => ['Triwulan I', 'Triwulan II', 'Triwulan III', 'Triwulan IV'],
        ]);
        PeriodeHelper::clearCache();

        for ($i = 1; $i <= 20; $i++) {
            $emp = $this->createEmployee(sprintf('Pegawai %02d', $i), true, null, null, 100 + $i);
            CkpKipapp::create([
                'user_id' => $emp->id,
                'nama_file' => "ckp-documents/pegawai-{$i}-tw1.pdf",
                'bulan' => 'Triwulan I',
                'tahun' => 2026,
            ]);
            if ($i % 2 === 0) {
                CkpKipapp::create([
                    'user_id' => $emp->id,
                    'nama_file' => "ckp-documents/pegawai-{$i}-tw2.pdf",
                    'bulan' => 'Triwulan II',
                    'tahun' => 2026,
                ]);
            }
        }

        $page = new MonitoringCkpKipapp();
        $page->mount();

        PeriodeHelper::clearCache();
        DB::enableQueryLog();
        DB::flushQueryLog();

        $rows = $page->monitoringCkpData;
        $summary = $page->ckpSummary;

        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertCount(20, $rows);
        $this->assertSame(20, $summary['total_pegawai']);
        $this->assertLessThanOrEqual(
            10,
            count($queries),
            'Expected <= 10 SQL queries for loading monitoringCkpData + ckpSummary, got ' . count($queries)
        );

        // Verify rendering default 'ckp' tab runs zero queries against nilai_pegawai (inactive tabs are lazy)
        $this->actingAs($this->createAdminUser());
        PeriodeHelper::clearCache();
        DB::enableQueryLog();
        DB::flushQueryLog();

        Livewire::test(MonitoringCkpKipapp::class)
            ->assertOk()
            ->assertSee('Matriks Kelengkapan Dokumen CKP KIPAPP');

        $renderQueries = DB::getQueryLog();
        DB::disableQueryLog();

        $nilaiQueries = array_filter(
            $renderQueries,
            fn (array $q): bool => str_contains(strtolower($q['query'] ?? ''), 'nilai_pegawai')
        );

        $this->assertCount(0, $nilaiQueries, 'Inactive tabs must not query nilai_pegawai when activeTab is ckp.');
    }
}
