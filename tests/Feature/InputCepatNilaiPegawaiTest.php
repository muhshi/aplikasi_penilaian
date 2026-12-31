<?php

namespace Tests\Feature;

use App\Filament\Resources\NilaiPegawais\NilaiPegawaiResource;
use App\Filament\Resources\NilaiPegawais\Pages\InputCepatNilaiPegawai;
use App\Models\NilaiPegawai;
use App\Models\Pegawai;
use App\Models\PeriodeTahun;
use App\Models\User;
use App\Support\PeriodeHelper;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class InputCepatNilaiPegawaiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        PeriodeHelper::clearCache();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    protected function createRoleWithViewPermission(string $roleName): Role
    {
        $role = Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
        $viewAny = Permission::firstOrCreate(['name' => 'ViewAny:NilaiPegawai', 'guard_name' => 'web']);
        $role->givePermissionTo($viewAny);

        return $role;
    }

    protected function createEmployee(
        string $name,
        bool $isActive = true,
        ?int $penilaiId = null,
        int $seq = 1,
        ?string $roleName = 'pegawai',
    ): User {
        $user = User::factory()->create([
            'name' => $name,
            'is_active' => $isActive,
        ]);

        if ($roleName !== null) {
            $role = $this->createRoleWithViewPermission($roleName);
            $user->assignRole($role);
        }

        Pegawai::create([
            'user_id' => $user->id,
            'penilai_id' => $penilaiId,
            'nip' => sprintf('19900101201503%04d', $seq),
            'nip_lama' => sprintf('34006%04d', $seq),
            'jabatan' => 'Statistisi Ahli Pertama',
        ]);

        return $user;
    }

    public function test_only_super_admin_and_ketua_tim_can_access_input_cepat(): void
    {
        PeriodeTahun::create([
            'tahun' => 2026,
            'is_active' => true,
            'periode_aktif' => ['Triwulan I', 'Triwulan II', 'Tahunan Penetapan'],
        ]);
        PeriodeHelper::clearCache();

        $superAdmin = $this->createEmployee('Admin Utama', true, null, 1, 'super_admin');
        $ketuaTim = $this->createEmployee('Ketua Tim Satu', true, null, 2, 'ketua_tim');
        $pegawai = $this->createEmployee('Pegawai Biasa', true, $ketuaTim->id, 3, 'pegawai');
        $viewer = $this->createEmployee('Viewer Monitoring', true, null, 4, 'viewer');

        $url = NilaiPegawaiResource::getUrl('input-cepat');

        $this->actingAs($superAdmin)
            ->get($url)
            ->assertOk();
        $this->assertTrue(InputCepatNilaiPegawai::canAccess());

        $this->actingAs($ketuaTim)
            ->get($url)
            ->assertOk();
        $this->assertTrue(InputCepatNilaiPegawai::canAccess());

        $this->actingAs($pegawai)
            ->get($url)
            ->assertForbidden();
        $this->assertFalse(InputCepatNilaiPegawai::canAccess());

        $this->actingAs($viewer)
            ->get($url)
            ->assertForbidden();
        $this->assertFalse(InputCepatNilaiPegawai::canAccess());
    }

    public function test_loads_active_employees_only_and_excludes_penilai_self(): void
    {
        PeriodeTahun::create([
            'tahun' => 2026,
            'is_active' => true,
            'periode_aktif' => ['Triwulan I', 'Triwulan II'],
        ]);
        PeriodeHelper::clearCache();

        $ketua = $this->createEmployee('Ketua Penilai', true, null, 10, 'ketua_tim');
        $activeEmp1 = $this->createEmployee('Andi Aktif', true, null, 11);
        $activeEmp2 = $this->createEmployee('Budi Aktif', true, null, 12);
        $inactiveEmp = $this->createEmployee('Candra Pensiun', false, null, 13);

        // Existing score for Andi on Triwulan I
        NilaiPegawai::create([
            'user_id' => $activeEmp1->id,
            'penilai_id' => $ketua->id,
            'bulan' => 'Triwulan I',
            'tahun' => 2026,
            'kualitas' => 88,
            'kuantitas' => 90,
            'perilaku' => 92,
            'nilai_akhir' => 90.00,
        ]);

        $this->actingAs($ketua);

        $component = Livewire::test(InputCepatNilaiPegawai::class)
            ->set('bulan', 'Triwulan I');

        $rows = $component->get('rows');

        $this->assertArrayHasKey($activeEmp1->id, $rows);
        $this->assertArrayHasKey($activeEmp2->id, $rows);
        $this->assertArrayNotHasKey($inactiveEmp->id, $rows);
        $this->assertArrayNotHasKey($ketua->id, $rows);

        $this->assertTrue($rows[$activeEmp1->id]['saved']);
        $this->assertSame('88', (string) $rows[$activeEmp1->id]['kualitas']);
        $this->assertFalse($rows[$activeEmp2->id]['saved']);
        $this->assertSame('', (string) $rows[$activeEmp2->id]['kualitas']);

        // When penilai has specific active subordinates, only those subordinates are loaded
        $subordinate = $this->createEmployee('Dina Bawahan', true, $ketua->id, 14);
        $inactiveSubordinate = $this->createEmployee('Eko Bawahan Pensiun', false, $ketua->id, 15);

        $component->call('loadRows');
        $scopedRows = $component->get('rows');

        $this->assertSame([$subordinate->id], array_keys($scopedRows));
        $this->assertArrayNotHasKey($inactiveSubordinate->id, $scopedRows);
        $this->assertArrayNotHasKey($activeEmp1->id, $scopedRows);
    }

    public function test_save_all_persists_valid_rows_skips_empty_and_rejects_invalid_scores(): void
    {
        PeriodeTahun::create([
            'tahun' => 2026,
            'is_active' => true,
            'periode_aktif' => ['Triwulan I', 'Triwulan II'],
        ]);
        PeriodeHelper::clearCache();

        $ketua = $this->createEmployee('Ketua Penilai', true, null, 20, 'ketua_tim');
        $emp1 = $this->createEmployee('Pegawai Satu', true, $ketua->id, 21);
        $emp2 = $this->createEmployee('Pegawai Dua', true, $ketua->id, 22);
        $emp3 = $this->createEmployee('Pegawai Tiga', true, $ketua->id, 23);

        $this->actingAs($ketua);

        $component = Livewire::test(InputCepatNilaiPegawai::class)
            ->set('bulan', 'Triwulan I')
            ->set("rows.{$emp1->id}.kualitas", '90')
            ->set("rows.{$emp1->id}.kuantitas", '90')
            ->set("rows.{$emp1->id}.perilaku", '90')
            ->set("rows.{$emp2->id}.kualitas", '80')
            ->set("rows.{$emp2->id}.kuantitas", '85')
            ->set("rows.{$emp2->id}.perilaku", '90')
            ->call('saveAll');

        $this->assertDatabaseCount('nilai_pegawai', 2);

        $this->assertDatabaseHas('nilai_pegawai', [
            'user_id' => $emp1->id,
            'penilai_id' => $ketua->id,
            'tahun' => 2026,
            'bulan' => 'Triwulan I',
            'kualitas' => 90.00,
            'kuantitas' => 90.00,
            'perilaku' => 90.00,
            'nilai_akhir' => 90.00,
        ]);

        $this->assertDatabaseHas('nilai_pegawai', [
            'user_id' => $emp2->id,
            'penilai_id' => $ketua->id,
            'tahun' => 2026,
            'bulan' => 'Triwulan I',
            'nilai_akhir' => 85.00,
        ]);

        $this->assertDatabaseMissing('nilai_pegawai', [
            'user_id' => $emp3->id,
        ]);

        $rows = $component->get('rows');
        $this->assertTrue($rows[$emp1->id]['saved']);
        $this->assertTrue($rows[$emp2->id]['saved']);
        $this->assertFalse($rows[$emp3->id]['saved']);

        // Reject score > 100
        $component
            ->set("rows.{$emp3->id}.kualitas", '105')
            ->set("rows.{$emp3->id}.kuantitas", '80')
            ->set("rows.{$emp3->id}.perilaku", '80')
            ->call('saveAll')
            ->assertHasErrors();

        $this->assertDatabaseMissing('nilai_pegawai', [
            'user_id' => $emp3->id,
        ]);

        // Reject score < 0
        $component
            ->set("rows.{$emp3->id}.kualitas", '-5')
            ->set("rows.{$emp3->id}.kuantitas", '80')
            ->set("rows.{$emp3->id}.perilaku", '80')
            ->call('saveAll')
            ->assertHasErrors();

        $this->assertDatabaseMissing('nilai_pegawai', [
            'user_id' => $emp3->id,
        ]);

        // Reject partially filled row
        $component
            ->set("rows.{$emp3->id}.kualitas", '85')
            ->set("rows.{$emp3->id}.kuantitas", '')
            ->set("rows.{$emp3->id}.perilaku", '85')
            ->call('saveAll')
            ->assertHasErrors();

        $this->assertDatabaseMissing('nilai_pegawai', [
            'user_id' => $emp3->id,
        ]);

        // Single-row saveRow works cleanly
        $component
            ->set("rows.{$emp3->id}.kualitas", '75')
            ->set("rows.{$emp3->id}.kuantitas", '75')
            ->set("rows.{$emp3->id}.perilaku", '75')
            ->call('saveRow', $emp3->id)
            ->assertHasNoErrors();

        $this->assertDatabaseHas('nilai_pegawai', [
            'user_id' => $emp3->id,
            'penilai_id' => $ketua->id,
            'tahun' => 2026,
            'bulan' => 'Triwulan I',
            'nilai_akhir' => 75.00,
        ]);
    }

    public function test_updates_legacy_numeric_month_without_creating_duplicate(): void
    {
        PeriodeTahun::create([
            'tahun' => 2025,
            'is_active' => true,
            'periode_aktif' => ['Januari', 'Februari'],
        ]);
        PeriodeHelper::clearCache();

        $ketua = $this->createEmployee('Ketua Legacy', true, null, 60, 'ketua_tim');
        $emp = $this->createEmployee('Pegawai Legacy', true, $ketua->id, 61);

        // Legacy numeric month '1' stored from old import
        NilaiPegawai::create([
            'user_id' => $emp->id,
            'penilai_id' => $ketua->id,
            'bulan' => '1',
            'tahun' => 2025,
            'kualitas' => 70,
            'kuantitas' => 70,
            'perilaku' => 70,
            'nilai_akhir' => 70.00,
        ]);

        $this->actingAs($ketua);

        Livewire::test(InputCepatNilaiPegawai::class)
            ->set('tahun', 2025)
            ->set('bulan', 'Januari')
            ->assertSet("rows.{$emp->id}.saved", true)
            ->assertSet("rows.{$emp->id}.kualitas", '70')
            ->set("rows.{$emp->id}.kualitas", '88')
            ->set("rows.{$emp->id}.kuantitas", '88')
            ->set("rows.{$emp->id}.perilaku", '88')
            ->call('saveAll')
            ->assertHasNoErrors();

        $this->assertDatabaseCount('nilai_pegawai', 1);
        $this->assertDatabaseHas('nilai_pegawai', [
            'user_id' => $emp->id,
            'penilai_id' => $ketua->id,
            'tahun' => 2025,
            'bulan' => 'Januari',
            'nilai_akhir' => 88.00,
        ]);
    }

    public function test_copy_from_previous_period_copies_only_into_empty_rows(): void
    {
        PeriodeTahun::create([
            'tahun' => 2025,
            'is_active' => false,
            'periode_aktif' => ['November', 'Desember', 'Tahunan Penilaian'],
        ]);
        PeriodeTahun::create([
            'tahun' => 2026,
            'is_active' => true,
            'periode_aktif' => ['Triwulan I', 'Triwulan II'],
        ]);
        PeriodeHelper::clearCache();

        $ketua = $this->createEmployee('Ketua Penilai', true, null, 30, 'ketua_tim');
        $emp1 = $this->createEmployee('Pegawai Sudah Diisi', true, $ketua->id, 31);
        $emp2 = $this->createEmployee('Pegawai Kosong', true, $ketua->id, 32);

        // Scores in Triwulan I 2026
        NilaiPegawai::create([
            'user_id' => $emp1->id,
            'penilai_id' => $ketua->id,
            'bulan' => 'Triwulan I',
            'tahun' => 2026,
            'kualitas' => 80,
            'kuantitas' => 81,
            'perilaku' => 82,
            'nilai_akhir' => 81.00,
        ]);
        NilaiPegawai::create([
            'user_id' => $emp2->id,
            'penilai_id' => $ketua->id,
            'bulan' => 'Triwulan I',
            'tahun' => 2026,
            'kualitas' => 87,
            'kuantitas' => 88,
            'perilaku' => 89,
            'nilai_akhir' => 88.00,
        ]);

        // Scores in Desember 2025 for cross-year copy test
        NilaiPegawai::create([
            'user_id' => $emp2->id,
            'penilai_id' => $ketua->id,
            'bulan' => 'Desember',
            'tahun' => 2025,
            'kualitas' => 91,
            'kuantitas' => 92,
            'perilaku' => 93,
            'nilai_akhir' => 92.00,
        ]);

        $this->actingAs($ketua);

        // Move to Triwulan II, pre-fill emp1 manually, keep emp2 blank
        $component = Livewire::test(InputCepatNilaiPegawai::class)
            ->set('bulan', 'Triwulan II')
            ->set("rows.{$emp1->id}.kualitas", '95')
            ->set("rows.{$emp1->id}.kuantitas", '96')
            ->set("rows.{$emp1->id}.perilaku", '97')
            ->call('copyFromPreviousPeriod');

        $rows = $component->get('rows');

        // emp1 must NOT be overwritten
        $this->assertSame('95', (string) $rows[$emp1->id]['kualitas']);
        $this->assertSame('96', (string) $rows[$emp1->id]['kuantitas']);
        $this->assertSame('97', (string) $rows[$emp1->id]['perilaku']);

        // emp2 gets copied from Triwulan I
        $this->assertSame('87', (string) $rows[$emp2->id]['kualitas']);
        $this->assertSame('88', (string) $rows[$emp2->id]['kuantitas']);
        $this->assertSame('89', (string) $rows[$emp2->id]['perilaku']);

        // Cross-year boundary: delete emp2's Triwulan I score, switch to Triwulan I, copy from Desember 2025
        NilaiPegawai::where('user_id', $emp2->id)->where('tahun', 2026)->delete();

        $component
            ->set('bulan', 'Triwulan I')
            ->call('copyFromPreviousPeriod');

        $crossYearRows = $component->get('rows');
        $this->assertSame('91', (string) $crossYearRows[$emp2->id]['kualitas']);
        $this->assertSame('92', (string) $crossYearRows[$emp2->id]['kuantitas']);
        $this->assertSame('93', (string) $crossYearRows[$emp2->id]['perilaku']);
    }

    public function test_apply_default_scores_fills_only_empty_rows(): void
    {
        PeriodeTahun::create([
            'tahun' => 2026,
            'is_active' => true,
            'periode_aktif' => ['Triwulan I', 'Triwulan II'],
        ]);
        PeriodeHelper::clearCache();

        $ketua = $this->createEmployee('Ketua Penilai', true, null, 40, 'ketua_tim');
        $emp1 = $this->createEmployee('Pegawai Sudah Terisi', true, $ketua->id, 41);
        $emp2 = $this->createEmployee('Pegawai Masih Kosong', true, $ketua->id, 42);

        $this->actingAs($ketua);

        $component = Livewire::test(InputCepatNilaiPegawai::class)
            ->set('bulan', 'Triwulan I')
            ->set("rows.{$emp1->id}.kualitas", '92')
            ->set("rows.{$emp1->id}.kuantitas", '93')
            ->set("rows.{$emp1->id}.perilaku", '94')
            ->set('defaultScore', 85)
            ->call('applyDefaultScores');

        $rows = $component->get('rows');

        $this->assertSame('92', (string) $rows[$emp1->id]['kualitas']);
        $this->assertSame('93', (string) $rows[$emp1->id]['kuantitas']);
        $this->assertSame('94', (string) $rows[$emp1->id]['perilaku']);

        $this->assertSame('85', (string) $rows[$emp2->id]['kualitas']);
        $this->assertSame('85', (string) $rows[$emp2->id]['kuantitas']);
        $this->assertSame('85', (string) $rows[$emp2->id]['perilaku']);
    }

    public function test_ketua_tim_cannot_switch_penilai_id(): void
    {
        PeriodeTahun::create([
            'tahun' => 2026,
            'is_active' => true,
            'periode_aktif' => ['Triwulan I'],
        ]);
        PeriodeHelper::clearCache();

        $ketua1 = $this->createEmployee('Ketua Satu', true, null, 50, 'ketua_tim');
        $ketua2 = $this->createEmployee('Ketua Dua', true, null, 51, 'ketua_tim');

        $this->actingAs($ketua1);

        $component = Livewire::test(InputCepatNilaiPegawai::class)
            ->set('penilaiId', $ketua2->id);

        $this->assertSame($ketua1->id, $component->get('penilaiId'));
    }
}
