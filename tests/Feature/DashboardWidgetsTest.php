<?php

namespace Tests\Feature;

use App\Filament\Pages\Dashboard;
use App\Filament\Widgets\CkpProgressChart;
use App\Filament\Widgets\MonitoringPending;
use App\Filament\Widgets\NilaiDistributionChart;
use App\Filament\Widgets\RecentCkpUploads;
use App\Filament\Widgets\StatsOverview;
use App\Filament\Widgets\TopPegawai;
use App\Models\CkpKipapp;
use App\Models\NilaiPegawai;
use App\Models\Pegawai;
use App\Models\PeriodeTahun;
use App\Models\User;
use App\Support\PeriodeHelper;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use ReflectionMethod;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class DashboardWidgetsTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        PeriodeHelper::clearCache();

        $superAdminRole = Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']);
        $this->admin = User::factory()->create([
            'name' => 'Admin Portal',
            'is_active' => true,
        ]);
        $this->admin->assignRole($superAdminRole);

        $this->actingAs($this->admin);
    }

    protected function createEmployee(string $name, bool $isActive = true, ?string $noHp = null): User
    {
        static $seq = 1;
        $num = $seq++;

        $user = User::factory()->create([
            'name' => $name,
            'is_active' => $isActive,
        ]);

        Pegawai::create([
            'user_id' => $user->id,
            'nip' => sprintf('19900101202001%04d', $num),
            'nip_lama' => sprintf('3400%05d', $num),
            'no_hp' => $noHp,
            'jabatan' => 'Statistisi Ahli Pertama',
        ]);

        return $user;
    }

    public function test_stats_overview_counts_only_active_pegawai_calculates_ckp_and_per_employee_average(): void
    {
        PeriodeTahun::create([
            'tahun' => 2026,
            'is_active' => true,
            'periode_aktif' => ['Triwulan I', 'Triwulan II', 'Tahunan Penetapan'],
        ]);
        PeriodeHelper::clearCache();

        $pegawaiA = $this->createEmployee('Andi Aktif', true);
        $pegawaiB = $this->createEmployee('Budi Aktif', true);
        $pegawaiInactive = $this->createEmployee('Candra Pensiun', false);

        $penilai1 = User::factory()->create(['is_active' => true]);
        $penilai2 = User::factory()->create(['is_active' => true]);
        $penilai3 = User::factory()->create(['is_active' => true]);

        // CKP: pegawaiA uploaded, inactive uploaded (must be ignored), pegawaiB missing
        CkpKipapp::create([
            'user_id' => $pegawaiA->id,
            'nama_file' => 'ckp-documents/andi-tw1.pdf',
            'bulan' => 'Triwulan I',
            'tahun' => 2026,
        ]);
        CkpKipapp::create([
            'user_id' => $pegawaiInactive->id,
            'nama_file' => 'ckp-documents/candra-tw1.pdf',
            'bulan' => 'Triwulan I',
            'tahun' => 2026,
        ]);

        // Nilai: pegawaiA rated by 3 ketua tim (avg = 90), pegawaiB rated by 1 ketua tim (70)
        // Per-employee average = (90 + 70) / 2 = 80.00 (raw average would be 85.00)
        // Inactive user score 100 must be excluded
        NilaiPegawai::create([
            'user_id' => $pegawaiA->id,
            'penilai_id' => $penilai1->id,
            'bulan' => 'Triwulan I',
            'tahun' => 2026,
            'nilai_akhir' => 80,
        ]);
        NilaiPegawai::create([
            'user_id' => $pegawaiA->id,
            'penilai_id' => $penilai2->id,
            'bulan' => 'Triwulan I',
            'tahun' => 2026,
            'nilai_akhir' => 90,
        ]);
        NilaiPegawai::create([
            'user_id' => $pegawaiA->id,
            'penilai_id' => $penilai3->id,
            'bulan' => 'Triwulan I',
            'tahun' => 2026,
            'nilai_akhir' => 100,
        ]);
        NilaiPegawai::create([
            'user_id' => $pegawaiB->id,
            'penilai_id' => $penilai1->id,
            'bulan' => 'Triwulan I',
            'tahun' => 2026,
            'nilai_akhir' => 70,
        ]);
        NilaiPegawai::create([
            'user_id' => $pegawaiInactive->id,
            'penilai_id' => $penilai1->id,
            'bulan' => 'Triwulan I',
            'tahun' => 2026,
            'nilai_akhir' => 100,
        ]);

        Livewire::test(StatsOverview::class, [
            'pageFilters' => ['tahun' => 2026, 'bulan' => 'Triwulan I'],
        ])
            ->assertSee('Pegawai Aktif')
            ->assertSee('SDM aktif BPS Kab. Demak')
            ->assertSee('CKP KIPAPP (Triwulan I)')
            ->assertSee('1 / 2')
            ->assertSee('50% dokumen terkumpul')
            ->assertSee('Belum Upload CKP')
            ->assertSee('Menunggu kelengkapan periode ini')
            ->assertSee('Rata-rata Nilai (Triwulan I)')
            ->assertSee('80.00');

        // Period without any score should show '-'
        Livewire::test(StatsOverview::class, [
            'pageFilters' => ['tahun' => 2026, 'bulan' => 'Triwulan II'],
        ])
            ->assertSee('Rata-rata Nilai (Triwulan II)')
            ->assertSee('Belum ada penilaian periode ini')
            ->assertSee('0 / 2');

        // When all active employees have uploaded CKP, Belum Upload CKP shows complete message
        CkpKipapp::create([
            'user_id' => $pegawaiB->id,
            'nama_file' => 'ckp-documents/budi-tw1.pdf',
            'bulan' => 'Triwulan I',
            'tahun' => 2026,
        ]);

        Livewire::test(StatsOverview::class, [
            'pageFilters' => ['tahun' => 2026, 'bulan' => 'Triwulan I'],
        ])
            ->assertSee('2 / 2')
            ->assertSee('100% dokumen terkumpul')
            ->assertSee('Seluruh pegawai sudah lengkap');
    }

    public function test_top_pegawai_and_nilai_distribution_chart_deduplicate_multi_penilai_rows(): void
    {
        PeriodeTahun::create([
            'tahun' => 2026,
            'is_active' => true,
            'periode_aktif' => ['Triwulan I', 'Triwulan II'],
        ]);
        PeriodeHelper::clearCache();

        $pegawaiA = $this->createEmployee('Dina Unggul', true);
        $pegawaiB = $this->createEmployee('Eko Baik', true);
        $pegawaiInactive = $this->createEmployee('Fajar Nonaktif', false);

        $penilai1 = User::factory()->create(['is_active' => true]);
        $penilai2 = User::factory()->create(['is_active' => true]);
        $penilai3 = User::factory()->create(['is_active' => true]);

        // pegawaiA rated 3 times: 90, 92, 94 -> AVG 92.00 (Sangat Baik, counts as 1 employee)
        foreach ([[$penilai1, 90], [$penilai2, 92], [$penilai3, 94]] as [$penilai, $score]) {
            NilaiPegawai::create([
                'user_id' => $pegawaiA->id,
                'penilai_id' => $penilai->id,
                'bulan' => 'Triwulan I',
                'tahun' => 2026,
                'nilai_akhir' => $score,
            ]);
        }

        // pegawaiB rated once: 80.00 (Baik)
        NilaiPegawai::create([
            'user_id' => $pegawaiB->id,
            'penilai_id' => $penilai1->id,
            'bulan' => 'Triwulan I',
            'tahun' => 2026,
            'nilai_akhir' => 80,
        ]);

        // Inactive user rated 99 (must be excluded)
        NilaiPegawai::create([
            'user_id' => $pegawaiInactive->id,
            'penilai_id' => $penilai1->id,
            'bulan' => 'Triwulan I',
            'tahun' => 2026,
            'nilai_akhir' => 99,
        ]);

        $topComponent = Livewire::test(TopPegawai::class, [
            'pageFilters' => ['tahun' => 2026, 'bulan' => 'Triwulan I'],
        ])
            ->assertSee('Pegawai Terbaik (Triwulan I)')
            ->assertDontSee('🏆')
            ->assertSee('Dina Unggul')
            ->assertSee('Eko Baik')
            ->assertDontSee('Fajar Nonaktif');

        $records = $topComponent->instance()->getTableRecords();
        $this->assertCount(2, $records);
        $this->assertSame($pegawaiA->id, $records[0]->user_id);
        $this->assertEquals(92.0, (float) $records[0]->nilai_akhir);
        $this->assertSame($pegawaiB->id, $records[1]->user_id);
        $this->assertEquals(80.0, (float) $records[1]->nilai_akhir);

        $chartComponent = Livewire::test(NilaiDistributionChart::class, [
            'pageFilters' => ['tahun' => 2026, 'bulan' => 'Triwulan I'],
        ]);

        $chartInstance = $chartComponent->instance();
        $this->assertSame('Distribusi Predikat Kinerja (Triwulan I)', $chartInstance->getHeading());

        $getDataMethod = new ReflectionMethod(NilaiDistributionChart::class, 'getData');
        $getDataMethod->setAccessible(true);
        $chartData = $getDataMethod->invoke($chartInstance);

        $this->assertSame([1, 1, 0, 0], $chartData['datasets'][0]['data']);
    }

    public function test_monitoring_pending_excludes_inactive_normalizes_whatsapp_and_avoids_n_plus_one(): void
    {
        PeriodeTahun::create([
            'tahun' => 2026,
            'is_active' => true,
            'periode_aktif' => ['Triwulan I', 'Triwulan II'],
        ]);
        PeriodeHelper::clearCache();

        // 10 active employees without CKP
        $pendingFirst = $this->createEmployee('Pegawai Pending 01', true, '0812-3456-7890');
        for ($i = 2; $i <= 10; $i++) {
            $this->createEmployee(sprintf('Pegawai Pending %02d', $i), true, '0813000000' . $i);
        }

        // 1 active employee WITH CKP
        $completed = $this->createEmployee('Pegawai Lengkap', true, '081299999999');
        CkpKipapp::create([
            'user_id' => $completed->id,
            'nama_file' => 'ckp-documents/lengkap-tw1.pdf',
            'bulan' => 'Triwulan I',
            'tahun' => 2026,
        ]);

        // 1 inactive employee without CKP
        $this->createEmployee('Pegawai Pensiun', false, '081288888888');

        DB::flushQueryLog();
        DB::enableQueryLog();

        $component = Livewire::test(MonitoringPending::class, [
            'pageFilters' => ['tahun' => 2026, 'bulan' => 'Triwulan I'],
        ])
            ->assertSee('Pegawai Belum Melengkapi CKP')
            ->assertDontSee('⚠️')
            ->assertSee($pendingFirst->name)
            ->assertDontSee('Pegawai Lengkap')
            ->assertDontSee('Pegawai Pensiun')
            ->assertSee('https://wa.me/6281234567890?text=');

        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertCount(10, $component->instance()->getTableRecords());
        // With 10 rows, old 2N N+1 ran 22+ queries; withExists keeps it <= 8 queries
        $this->assertLessThanOrEqual(8, count($queries), 'Expected no N+1 queries; ran ' . count($queries) . ' queries.');

        // Empty state when all active employees have uploaded CKP for Triwulan II
        foreach (User::where('is_active', true)->whereHas('pegawai')->get() as $emp) {
            CkpKipapp::create([
                'user_id' => $emp->id,
                'nama_file' => "ckp-documents/emp-{$emp->id}-tw2.pdf",
                'bulan' => 'Triwulan II',
                'tahun' => 2026,
            ]);
        }

        Livewire::test(MonitoringPending::class, [
            'pageFilters' => ['tahun' => 2026, 'bulan' => 'Triwulan II'],
        ])->assertSee('Semua pegawai aktif sudah lengkap');
    }

    public function test_dashboard_resets_stale_period_when_switching_year(): void
    {
        PeriodeTahun::create([
            'tahun' => 2025,
            'is_active' => false,
            'periode_aktif' => ['Januari', 'Februari', 'Tahunan Penetapan'],
        ]);
        PeriodeTahun::create([
            'tahun' => 2026,
            'is_active' => true,
            'periode_aktif' => ['Triwulan I', 'Triwulan II', 'Tahunan Penetapan'],
        ]);
        PeriodeHelper::clearCache();

        Livewire::test(Dashboard::class)
            ->assertSet('filters.tahun', 2026)
            ->set('filters.tahun', 2025)
            ->assertSet('filters.bulan', 'Januari');
    }

    public function test_ckp_progress_chart_and_recent_uploads_reflect_active_employees_and_master_token_widget_removed(): void
    {
        $this->assertFalse(class_exists(\App\Filament\Widgets\MasterTokenWidget::class));

        PeriodeTahun::create([
            'tahun' => 2026,
            'is_active' => true,
            'periode_aktif' => ['Triwulan I', 'Triwulan II', 'Tahunan Penetapan'],
        ]);
        PeriodeHelper::clearCache();

        $empA = User::factory()->create(['name' => 'Pegawai Aktif A', 'is_active' => true]);
        Pegawai::create(['user_id' => $empA->id, 'nip' => '111111111', 'nip_lama' => '111111111', 'jabatan' => 'Statistisi']);

        $empB = User::factory()->create(['name' => 'Pegawai Aktif B', 'is_active' => true]);
        Pegawai::create(['user_id' => $empB->id, 'nip' => '222222222', 'nip_lama' => '222222222', 'jabatan' => 'Statistisi']);

        $retired = User::factory()->create(['name' => 'Pegawai Pensiun', 'is_active' => false]);
        Pegawai::create(['user_id' => $retired->id, 'nip' => '333333333', 'nip_lama' => '333333333', 'jabatan' => 'Pensiun']);

        CkpKipapp::create([
            'user_id' => $empA->id,
            'nama_file' => 'ckp-documents/emp-a-tw1.pdf',
            'bulan' => 'Triwulan I',
            'tahun' => 2026,
        ]);

        CkpKipapp::create([
            'user_id' => $retired->id,
            'nama_file' => 'ckp-documents/retired-tw1.pdf',
            'bulan' => 'Triwulan I',
            'tahun' => 2026,
        ]);

        $chart = new CkpProgressChart;
        $chart->pageFilters = ['tahun' => 2026];
        $method = new \ReflectionMethod($chart, 'getData');
        $data = $method->invoke($chart);

        $this->assertSame(['Triwulan I', 'Triwulan II', 'Thn. Penetapan'], $data['labels']);
        // 2 active employees: 1 uploaded TW I, 0 uploaded TW II & Tahunan
        $this->assertSame([1, 0, 0], $data['datasets'][0]['data']);
        $this->assertSame([1, 2, 2], $data['datasets'][1]['data']);

        Livewire::test(RecentCkpUploads::class, [
            'pageFilters' => ['tahun' => 2026],
        ])
            ->assertSee('Pegawai Aktif A')
            ->assertDontSee('Pegawai Pensiun');
    }
}
