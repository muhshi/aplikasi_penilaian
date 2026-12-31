<?php

namespace Tests\Feature;

use App\Filament\Resources\NilaiKipapps\Pages\ListNilaiKipapps;
use App\Filament\Resources\NilaiKipapps\Tables\NilaiKipappsTable;
use App\Imports\NilaiKipappImport;
use App\Models\NilaiKipapp;
use App\Models\PeriodeTahun;
use App\Models\User;
use App\Support\PeriodeHelper;
use Filament\Actions\CreateAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Maatwebsite\Excel\Facades\Excel;
use ReflectionMethod;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class NilaiKipappImportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        PeriodeHelper::clearCache();
    }

    public function test_imports_decimal_comma_values_accurately(): void
    {
        $import = new NilaiKipappImport();

        $model = $import->model([
            'nip_lama' => '340012345',
            'bulan' => 'Januari',
            'tahun' => 2025,
            'rata_rata_hasil_kerja' => '98,5',
            'rata_rata_perilaku' => '95,25',
            'nilai_rata_rata' => '96,88',
            'predikat_kinerja' => 'Sangat Baik',
            'nilai_prestasi' => '97,50',
        ]);

        $this->assertInstanceOf(NilaiKipapp::class, $model);
        $this->assertSame(1, $import->created);
        $this->assertSame(0, $import->updated);
        $this->assertSame(0, $import->skipped);

        $saved = NilaiKipapp::where('nip_lama', '340012345')->firstOrFail();
        $this->assertSame('Januari', $saved->bulan);
        $this->assertSame(2025, $saved->tahun);
        $this->assertSame('98.50', $saved->rata_rata_hasil_kerja);
        $this->assertSame('95.25', $saved->rata_rata_perilaku);
        $this->assertSame('96.88', $saved->nilai_rata_rata);
        $this->assertSame('Sangat Baik', $saved->predikat_kinerja);
        $this->assertSame('97.50', $saved->nilai_prestasi);
    }

    public function test_imports_2026_quarterly_periods_and_updates_without_duplicating(): void
    {
        $import = new NilaiKipappImport();

        $import->model([
            'nip_lama' => '340054321',
            'bulan' => 'Triwulan I',
            'tahun' => 2026,
            'rata_rata_hasil_kerja' => '92,4',
            'rata_rata_perilaku' => '94,6',
            'nilai_rata_rata' => '93,5',
            'predikat_kinerja' => 'Baik',
            'nilai_prestasi' => '93,5',
        ]);

        $import->model([
            'nip_lama' => '340054321',
            'bulan' => 'triwulan i',
            'tahun' => 2026,
            'rata_rata_hasil_kerja' => '96,2',
            'rata_rata_perilaku' => '97,8',
            'nilai_rata_rata' => '97,0',
            'predikat_kinerja' => 'Sangat Baik',
            'nilai_prestasi' => '97,0',
        ]);

        $import->model([
            'nip_lama' => '340054321',
            'periode' => 'Triwulan II',
            'tahun' => 2026,
            'rata_rata_hasil_kerja' => '90,0',
            'rata_rata_perilaku' => '91,0',
            'nilai_rata_rata' => '90,5',
            'predikat_kinerja' => 'Baik',
            'nilai_prestasi' => '90,5',
        ]);

        $this->assertSame(2, $import->created);
        $this->assertSame(1, $import->updated);
        $this->assertSame(0, $import->skipped);
        $this->assertSame(2, NilaiKipapp::where('nip_lama', '340054321')->where('tahun', 2026)->count());

        $tw1 = NilaiKipapp::where('nip_lama', '340054321')
            ->where('bulan', 'Triwulan I')
            ->where('tahun', 2026)
            ->firstOrFail();

        $this->assertSame('96.20', $tw1->rata_rata_hasil_kerja);
        $this->assertSame('Sangat Baik', $tw1->predikat_kinerja);
        $this->assertSame('97.00', $tw1->nilai_prestasi);
    }

    public function test_imports_monthly_period_and_updates_legacy_numeric_row_without_duplicating(): void
    {
        NilaiKipapp::create([
            'nip_lama' => '340099999',
            'bulan' => '1',
            'tahun' => 2025,
            'rata_rata_hasil_kerja' => 80.00,
            'rata_rata_perilaku' => 80.00,
            'nilai_rata_rata' => 80.00,
            'predikat_kinerja' => 'Cukup',
            'nilai_prestasi' => 80.00,
        ]);

        NilaiKipapp::create([
            'nip_lama' => '340099999',
            'bulan' => '2',
            'tahun' => 2025,
            'rata_rata_hasil_kerja' => 82.00,
            'rata_rata_perilaku' => 82.00,
            'nilai_rata_rata' => 82.00,
            'predikat_kinerja' => 'Baik',
            'nilai_prestasi' => 82.00,
        ]);

        $import = new NilaiKipappImport();

        $import->model([
            'nip_lama' => '340099999',
            'bulan' => 'Januari',
            'tahun' => 2025,
            'rata_rata_hasil_kerja' => '95,5',
            'rata_rata_perilaku' => '94,5',
            'nilai_rata_rata' => '95,0',
            'predikat_kinerja' => 'Sangat Baik',
            'nilai_prestasi' => '95,0',
        ]);

        $import->model([
            'nip_lama' => '340099999',
            'bulan' => 2,
            'tahun' => 2025,
            'rata_rata_hasil_kerja' => '91,25',
            'rata_rata_perilaku' => '92,75',
            'nilai_rata_rata' => '92,00',
            'predikat_kinerja' => 'Baik',
            'nilai_prestasi' => '92,00',
        ]);

        $this->assertSame(0, $import->created);
        $this->assertSame(2, $import->updated);
        $this->assertSame(0, $import->skipped);
        $this->assertSame(2, NilaiKipapp::where('nip_lama', '340099999')->where('tahun', 2025)->count());

        $januari = NilaiKipapp::where('nip_lama', '340099999')
            ->where('bulan', 'Januari')
            ->where('tahun', 2025)
            ->firstOrFail();

        $this->assertSame('95.50', $januari->rata_rata_hasil_kerja);
        $this->assertSame('Sangat Baik', $januari->predikat_kinerja);

        $februari = NilaiKipapp::where('nip_lama', '340099999')
            ->where('bulan', 'Februari')
            ->where('tahun', 2025)
            ->firstOrFail();

        $this->assertSame('91.25', $februari->rata_rata_hasil_kerja);
    }

    public function test_skips_incomplete_rows_and_builds_summary_message(): void
    {
        NilaiKipapp::create([
            'nip_lama' => '340011111',
            'bulan' => '1',
            'tahun' => 2025,
            'rata_rata_hasil_kerja' => 85.00,
            'rata_rata_perilaku' => 85.00,
            'nilai_rata_rata' => 85.00,
            'predikat_kinerja' => 'Baik',
            'nilai_prestasi' => 85.00,
        ]);

        $import = new NilaiKipappImport();

        // Missing nip_lama
        $this->assertNull($import->model([
            'nip_lama' => '',
            'bulan' => 'Januari',
            'tahun' => 2025,
        ]));

        // Missing bulan
        $this->assertNull($import->model([
            'nip_lama' => '340022222',
            'bulan' => null,
            'tahun' => 2025,
        ]));

        // Missing tahun
        $this->assertNull($import->model([
            'nip_lama' => '340022222',
            'bulan' => 'Januari',
            'tahun' => '',
        ]));

        // Valid create
        $import->model([
            'nip_lama' => '340022222',
            'bulan' => 'Triwulan I',
            'tahun' => 2026,
            'rata_rata_hasil_kerja' => '98,5',
            'rata_rata_perilaku' => '97,5',
            'nilai_rata_rata' => '98,0',
            'predikat_kinerja' => 'Sangat Baik',
            'nilai_prestasi' => '98,0',
        ]);

        // Valid update
        $import->model([
            'nip_lama' => '340011111',
            'bulan' => 'Januari',
            'tahun' => 2025,
            'rata_rata_hasil_kerja' => '90,5',
            'rata_rata_perilaku' => '91,5',
            'nilai_rata_rata' => '91,0',
            'predikat_kinerja' => 'Baik',
            'nilai_prestasi' => '91,0',
        ]);

        $this->assertSame(1, $import->created);
        $this->assertSame(1, $import->updated);
        $this->assertSame(3, $import->skipped);

        $summary = $import->getSummaryMessage();
        $this->assertStringContainsString('1', $summary);
        $this->assertStringContainsString('3', $summary);
    }

    public function test_excel_csv_import_end_to_end(): void
    {
        $tempPath = tempnam(sys_get_temp_dir(), 'kipapp_');
        $csvPath = $tempPath . '.csv';
        rename($tempPath, $csvPath);

        $csvContent = implode("\n", [
            'Nip lama,Nama,Bulan,Tahun,Rata-rata hasil kerja,Rata-rata perilaku,Nilai rata-rata,Predikat kinerja,Nilai prestasi',
            '340077777,Pegawai Satu,Triwulan I,2026,"98,5","96,25","97,38",Sangat Baik,"97,5"',
            ',Tanpa NIP,Triwulan I,2026,"90,0","90,0","90,0",Baik,"90,0"',
        ]);
        file_put_contents($csvPath, $csvContent);

        try {
            $import = new NilaiKipappImport();
            Excel::import($import, $csvPath);

            $this->assertSame(1, $import->created);
            $this->assertSame(0, $import->updated);
            $this->assertSame(1, $import->skipped);

            $record = NilaiKipapp::where('nip_lama', '340077777')
                ->where('bulan', 'Triwulan I')
                ->where('tahun', 2026)
                ->firstOrFail();

            $this->assertSame('98.50', $record->rata_rata_hasil_kerja);
            $this->assertSame('96.25', $record->rata_rata_perilaku);
            $this->assertSame('97.38', $record->nilai_rata_rata);
            $this->assertSame('97.50', $record->nilai_prestasi);
        } finally {
            @unlink($csvPath);
        }
    }

    public function test_list_nilai_kipapps_header_actions_remove_create_and_gate_import(): void
    {
        $superAdminRole = Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']);
        $pegawaiRole = Role::firstOrCreate(['name' => 'pegawai', 'guard_name' => 'web']);
        $createPermission = Permission::firstOrCreate(['name' => 'Create:NilaiKipapp', 'guard_name' => 'web']);

        $superAdmin = User::factory()->create();
        $superAdmin->assignRole($superAdminRole);

        $permittedUser = User::factory()->create();
        $permittedUser->givePermissionTo($createPermission);

        $pegawai = User::factory()->create();
        $pegawai->assignRole($pegawaiRole);

        $method = new ReflectionMethod(ListNilaiKipapps::class, 'getHeaderActions');
        $page = new ListNilaiKipapps();

        // Super admin: has import (primary, 'Import Excel KIPAPP'), no CreateAction
        $this->actingAs($superAdmin);
        $adminActions = $method->invoke($page);
        $this->assertTrue(array_is_list($adminActions));
        $this->assertEmpty(array_filter($adminActions, fn ($a) => $a instanceof CreateAction));
        $importAction = collect($adminActions)->first(fn ($a) => $a->getName() === 'import');
        $this->assertNotNull($importAction);
        $this->assertSame('Import Excel KIPAPP', $importAction->getLabel());
        $this->assertSame('primary', $importAction->getColor());

        // User with Create:NilaiKipapp permission: also sees import
        $this->actingAs($permittedUser);
        $permittedActions = $method->invoke($page);
        $this->assertTrue(array_is_list($permittedActions));
        $this->assertNotNull(collect($permittedActions)->first(fn ($a) => $a->getName() === 'import'));

        // Plain pegawai: no import action, sequential array
        $this->actingAs($pegawai);
        $pegawaiActions = $method->invoke($page);
        $this->assertTrue(array_is_list($pegawaiActions));
        $this->assertNull(collect($pegawaiActions)->first(fn ($a) => $a->getName() === 'import'));
    }

    public function test_nilai_kipapps_table_period_filter_options_and_aliases(): void
    {
        PeriodeTahun::create([
            'tahun' => 2026,
            'is_active' => true,
            'periode_aktif' => ['Triwulan I', 'Triwulan II', 'Triwulan III', 'Triwulan IV'],
        ]);
        PeriodeHelper::clearCache();

        $options = NilaiKipappsTable::periodFilterOptions();

        $this->assertArrayHasKey('Triwulan I', $options);
        $this->assertArrayHasKey('Triwulan IV', $options);
        $this->assertArrayHasKey('Januari', $options);
        $this->assertArrayHasKey('Desember', $options);

        NilaiKipapp::create([
            'nip_lama' => '340000001',
            'bulan' => '1',
            'tahun' => 2025,
            'nilai_prestasi' => 88.00,
        ]);
        NilaiKipapp::create([
            'nip_lama' => '340000002',
            'bulan' => 'Januari',
            'tahun' => 2025,
            'nilai_prestasi' => 91.00,
        ]);
        NilaiKipapp::create([
            'nip_lama' => '340000003',
            'bulan' => 'Triwulan I',
            'tahun' => 2026,
            'nilai_prestasi' => 95.00,
        ]);

        $januariMatches = NilaiKipapp::query()
            ->whereIn('bulan', PeriodeHelper::monthAliases('Januari'))
            ->pluck('nip_lama')
            ->sort()
            ->values()
            ->all();

        $this->assertSame(['340000001', '340000002'], $januariMatches);

        $triwulanMatches = NilaiKipapp::query()
            ->whereIn('bulan', PeriodeHelper::monthAliases('Triwulan I'))
            ->pluck('nip_lama')
            ->all();

        $this->assertSame(['340000003'], $triwulanMatches);
    }
}
