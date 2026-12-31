<?php

namespace Tests\Feature;

use App\Exports\NilaiPegawaiTemplateExport;
use App\Filament\Resources\NilaiPegawais\Pages\ListNilaiPegawais;
use App\Filament\Resources\NilaiPegawais\Widgets\NilaiPegawaiRekapWidget;
use App\Imports\NilaiPegawaiImport;
use App\Models\NilaiPegawai;
use App\Models\Pegawai;
use App\Models\PeriodeTahun;
use App\Models\User;
use App\Support\PeriodeHelper;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;
use ReflectionMethod;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class NilaiPegawaiImportExportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        PeriodeHelper::clearCache();
    }

    private function createEmployee(
        string $name,
        string $nip,
        string $nipLama,
        ?string $nipBaru = null,
        bool $isActive = true,
        ?int $penilaiId = null,
        ?string $role = 'pegawai',
    ): array {
        $user = User::factory()->create([
            'name' => $name,
            'is_active' => $isActive,
        ]);

        if ($role !== null) {
            $roleModel = Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
            $user->assignRole($roleModel);
        }

        $pegawai = Pegawai::create([
            'user_id' => $user->id,
            'penilai_id' => $penilaiId,
            'nip' => $nip,
            'nip_lama' => $nipLama,
            'nip_baru' => $nipBaru ?? $nip,
            'jabatan' => 'Statistisi',
        ]);

        return [$user, $pegawai];
    }

    public function test_template_export_prefills_active_employees_existing_scores_and_excel_formula(): void
    {
        PeriodeTahun::create([
            'tahun' => 2026,
            'is_active' => true,
            'periode_aktif' => ['Triwulan I', 'Triwulan II', 'Triwulan III', 'Triwulan IV'],
        ]);
        PeriodeHelper::clearCache();

        [$penilai] = $this->createEmployee('Ketua Tim', '198001012005011001', '340000001', role: 'ketua_tim');
        [$zara] = $this->createEmployee('Zara Active', '199201012020012002', '340000002');
        [$andi] = $this->createEmployee('Andi Active', '199101012020011003', '340000003');
        $this->createEmployee('Budi Inactive', '197001011995011004', '340000004', isActive: false);

        NilaiPegawai::create([
            'user_id' => $andi->id,
            'penilai_id' => $penilai->id,
            'bulan' => 'Triwulan I',
            'tahun' => 2026,
            'kualitas' => 90,
            'kuantitas' => 85,
            'perilaku' => 95,
            'nilai_akhir' => 90,
        ]);

        $export = new NilaiPegawaiTemplateExport(2026, 'Triwulan I', $penilai->id);

        $this->assertSame(
            ['nip', 'nama', 'periode', 'tahun', 'kualitas', 'kuantitas', 'perilaku', 'nilai_akhir'],
            $export->headings()
        );

        $rows = $export->collection()->values();

        // Hanya pegawai aktif selain penilai sendiri (Andi & Zara), terurut berdasarkan nama
        $this->assertCount(2, $rows);

        $firstRow = $rows[0];
        $this->assertSame("'199101012020011003", $firstRow['nip']);
        $this->assertSame('Andi Active', $firstRow['nama']);
        $this->assertSame('Triwulan I', $firstRow['periode']);
        $this->assertSame(2026, $firstRow['tahun']);
        $this->assertEquals(90.0, $firstRow['kualitas']);
        $this->assertEquals(85.0, $firstRow['kuantitas']);
        $this->assertEquals(95.0, $firstRow['perilaku']);
        $this->assertSame('=IF(COUNTA(E2:G2)=3,ROUND(AVERAGE(E2:G2),2),"")', $firstRow['nilai_akhir']);

        $secondRow = $rows[1];
        $this->assertSame("'199201012020012002", $secondRow['nip']);
        $this->assertSame('Zara Active', $secondRow['nama']);
        $this->assertSame('Triwulan I', $secondRow['periode']);
        $this->assertSame(2026, $secondRow['tahun']);
        $this->assertSame('', $secondRow['kualitas']);
        $this->assertSame('', $secondRow['kuantitas']);
        $this->assertSame('', $secondRow['perilaku']);
        $this->assertSame('=IF(COUNTA(E3:G3)=3,ROUND(AVERAGE(E3:G3),2),"")', $secondRow['nilai_akhir']);
    }

    public function test_template_export_prefers_assigned_subordinates_and_matches_month_aliases(): void
    {
        [$penilai] = $this->createEmployee('Ketua Tim', '198001012005011011', '340000011', role: 'ketua_tim');
        [$subordinate] = $this->createEmployee('Bawahan Satu', '199301012020011012', '340000012', penilaiId: $penilai->id);
        $this->createEmployee('Bawahan Nonaktif', '199301012020011013', '340000013', isActive: false, penilaiId: $penilai->id);
        $this->createEmployee('Pegawai Lain', '199401012020011014', '340000014', penilaiId: null);

        // Nilai historis tersimpan dengan angka '1'
        NilaiPegawai::create([
            'user_id' => $subordinate->id,
            'penilai_id' => $penilai->id,
            'bulan' => '1',
            'tahun' => 2025,
            'kualitas' => 88.5,
            'kuantitas' => 87.0,
            'perilaku' => 89.5,
            'nilai_akhir' => 88.33,
        ]);

        $export = new NilaiPegawaiTemplateExport(2025, 'Januari', $penilai->id);
        $rows = $export->collection()->values();

        $this->assertCount(1, $rows);
        $this->assertSame('Bawahan Satu', $rows[0]['nama']);
        $this->assertSame('Januari', $rows[0]['periode']);
        $this->assertSame(2025, $rows[0]['tahun']);
        $this->assertEquals(88.5, $rows[0]['kualitas']);
        $this->assertEquals(87.0, $rows[0]['kuantitas']);
        $this->assertEquals(89.5, $rows[0]['perilaku']);
    }

    public function test_download_template_route_requires_auth_and_downloads_for_authenticated_user(): void
    {
        $guestResponse = $this->get('/download/template-nilai-pegawai');
        $guestResponse->assertStatus(302);

        [$ketuaTim] = $this->createEmployee('Ketua Tim', '198101012005011021', '340000021', role: 'ketua_tim');
        $this->createEmployee('Pegawai Aktif', '199501012020011022', '340000022');

        $response = $this->actingAs($ketuaTim)
            ->get('/download/template-nilai-pegawai?tahun=2026&bulan=Triwulan%20I');

        $response->assertStatus(200);
        $this->assertStringContainsString(
            'template-nilai-pegawai-2026-triwulan-i.xlsx',
            (string) $response->headers->get('content-disposition')
        );
    }

    public function test_import_skips_blank_rows_validates_scores_prevents_self_rating_and_updates_without_duplicates(): void
    {
        [$ketuaTim] = $this->createEmployee('Ketua Tim', '198201012005011031', '340000031', role: 'ketua_tim');
        [$empNip] = $this->createEmployee('Pegawai NIP', '199101012020011032', '340000032');
        [$empNipLama] = $this->createEmployee('Pegawai NIP Lama', '199201012020011033', '340000033');
        [$empNipBaru] = $this->createEmployee('Pegawai NIP Baru', '199301012020011034', '340000034', nipBaru: '199301012020019999');
        [$empBlank] = $this->createEmployee('Pegawai Kosong', '199401012020011035', '340000035');
        [$empInactive] = $this->createEmployee('Pegawai Nonaktif', '199501012020011036', '340000036', isActive: false);

        // Existing legacy record with numeric bulan '1' for empNip -> should update, not duplicate
        $existing = NilaiPegawai::create([
            'user_id' => $empNip->id,
            'penilai_id' => $ketuaTim->id,
            'bulan' => '1',
            'tahun' => 2025,
            'kualitas' => 70,
            'kuantitas' => 70,
            'perilaku' => 70,
            'nilai_akhir' => 70,
        ]);

        $this->actingAs($ketuaTim);

        $import = new NilaiPegawaiImport(
            penilaiId: $ketuaTim->id,
            defaultTahun: 2025,
            defaultBulan: 'Januari',
        );

        $rows = new Collection([
            // 1. Update existing legacy '1' via 'Januari' + decimal comma + leading quote on NIP
            collect([
                'nip' => "'199101012020011032",
                'periode' => 'Januari',
                'tahun' => 2025,
                'kualitas' => '88,5',
                'kuantitas' => '90,5',
                'perilaku' => '91',
            ]),
            // 2. Match via nip_lama + legacy 'bulan' column (create)
            collect([
                'nip' => '340000033',
                'bulan' => 'Triwulan I',
                'tahun' => 2026,
                'kualitas' => 80,
                'kuantitas' => 85,
                'perilaku' => 90,
            ]),
            // 3. Match via nip_baru + fallback defaultBulan & defaultTahun (create, including 0 as valid score)
            collect([
                'nip' => '199301012020019999',
                'periode' => '',
                'tahun' => '',
                'kualitas' => 0,
                'kuantitas' => 60,
                'perilaku' => 90,
            ]),
            // 4. Blank scores -> MUST SKIP (DO NOT save 0!)
            collect([
                'nip' => "'199401012020011035",
                'periode' => 'Januari',
                'tahun' => 2025,
                'kualitas' => '',
                'kuantitas' => null,
                'perilaku' => '   ',
            ]),
            // 5. Self-rating -> MUST SKIP
            collect([
                'nip' => '198201012005011031',
                'periode' => 'Januari',
                'tahun' => 2025,
                'kualitas' => 100,
                'kuantitas' => 100,
                'perilaku' => 100,
            ]),
            // 6. Inactive employee -> MUST SKIP
            collect([
                'nip' => '199501012020011036',
                'periode' => 'Januari',
                'tahun' => 2025,
                'kualitas' => 85,
                'kuantitas' => 85,
                'perilaku' => 85,
            ]),
            // 7. Out of range (> 100) -> invalid
            collect([
                'nip' => '199401012020011035',
                'periode' => 'Februari',
                'tahun' => 2025,
                'kualitas' => 105,
                'kuantitas' => 80,
                'perilaku' => 80,
            ]),
            // 8. Out of range (< 0) -> invalid
            collect([
                'nip' => '199401012020011035',
                'periode' => 'Maret',
                'tahun' => 2025,
                'kualitas' => -1,
                'kuantitas' => 80,
                'perilaku' => 80,
            ]),
            // 9. Partially filled -> invalid
            collect([
                'nip' => '199401012020011035',
                'periode' => 'April',
                'tahun' => 2025,
                'kualitas' => 85,
                'kuantitas' => '',
                'perilaku' => 90,
            ]),
            // 10. Non-numeric -> invalid
            collect([
                'nip' => '199401012020011035',
                'periode' => 'Mei',
                'tahun' => 2025,
                'kualitas' => 'bagus',
                'kuantitas' => 80,
                'perilaku' => 80,
            ]),
        ]);

        $import->collection($rows);

        $this->assertSame(2, $import->created);
        $this->assertSame(1, $import->updated);
        $this->assertSame(3, $import->skipped);
        $this->assertSame(4, $import->invalid);

        $summary = $import->getSummaryMessage();
        $this->assertStringContainsString('2', $summary);
        $this->assertStringContainsString('1', $summary);
        $this->assertStringContainsString('3', $summary);
        $this->assertStringContainsString('4', $summary);

        // Verify updated existing record (no duplicate)
        $this->assertSame(1, NilaiPegawai::where('user_id', $empNip->id)->where('penilai_id', $ketuaTim->id)->count());
        $existing->refresh();
        $this->assertSame('Januari', $existing->bulan);
        $this->assertEquals(88.50, (float) $existing->kualitas);
        $this->assertEquals(90.50, (float) $existing->kuantitas);
        $this->assertEquals(91.00, (float) $existing->perilaku);
        $this->assertEquals(90.00, (float) $existing->nilai_akhir);

        // Verify nip_lama created
        $nipLamaRecord = NilaiPegawai::where('user_id', $empNipLama->id)->first();
        $this->assertNotNull($nipLamaRecord);
        $this->assertSame('Triwulan I', $nipLamaRecord->bulan);
        $this->assertSame(2026, $nipLamaRecord->tahun);
        $this->assertEquals(85.00, (float) $nipLamaRecord->nilai_akhir);

        // Verify nip_baru created with fallback periode/tahun & valid 0 score
        $nipBaruRecord = NilaiPegawai::where('user_id', $empNipBaru->id)->first();
        $this->assertNotNull($nipBaruRecord);
        $this->assertSame('Januari', $nipBaruRecord->bulan);
        $this->assertSame(2025, $nipBaruRecord->tahun);
        $this->assertEquals(0.00, (float) $nipBaruRecord->kualitas);
        $this->assertEquals(50.00, (float) $nipBaruRecord->nilai_akhir);

        // Verify blank row, self-rating, inactive employee, and invalid rows were NOT saved
        $this->assertSame(0, NilaiPegawai::where('user_id', $empBlank->id)->count());
        $this->assertSame(0, NilaiPegawai::where('user_id', $ketuaTim->id)->count());
        $this->assertSame(0, NilaiPegawai::where('user_id', $empInactive->id)->count());
    }

    public function test_list_nilai_pegawais_exposes_expected_header_actions_and_widget_guards(): void
    {
        $createPerm = Permission::firstOrCreate(['name' => 'Create:NilaiPegawai', 'guard_name' => 'web']);
        $ketuaTimRole = Role::firstOrCreate(['name' => 'ketua_tim', 'guard_name' => 'web']);
        $ketuaTimRole->givePermissionTo($createPerm);
        $viewerRole = Role::firstOrCreate(['name' => 'viewer', 'guard_name' => 'web']);
        $pegawaiRole = Role::firstOrCreate(['name' => 'pegawai', 'guard_name' => 'web']);

        $ketuaTim = User::factory()->create();
        $ketuaTim->assignRole($ketuaTimRole);

        $viewer = User::factory()->create();
        $viewer->assignRole($viewerRole);

        $pegawai = User::factory()->create();
        $pegawai->assignRole($pegawaiRole);

        $actionsMethod = new ReflectionMethod(ListNilaiPegawais::class, 'getHeaderActions');
        $widgetsMethod = new ReflectionMethod(ListNilaiPegawais::class, 'getHeaderWidgets');
        $page = new ListNilaiPegawais;

        // Ketua Tim: sees input_cepat, download_template, import, export, create
        $this->actingAs($ketuaTim);
        $actions = $actionsMethod->invoke($page);
        $actionNames = array_map(fn ($action) => $action->getName(), $actions);

        $this->assertSame(['input_cepat', 'download_template', 'import', 'export', 'create'], $actionNames);
        $this->assertTrue($actions[0]->isVisible());
        $this->assertTrue($actions[1]->isVisible());
        $this->assertTrue($actions[2]->isVisible());
        $this->assertTrue($actions[3]->isVisible());
        $this->assertTrue($actions[4]->isVisible());
        $this->assertSame([NilaiPegawaiRekapWidget::class], $widgetsMethod->invoke($page));

        // Viewer: sees export and widget, NOT input_cepat / download_template / import / create
        $this->actingAs($viewer);
        $viewerActions = $actionsMethod->invoke($page);
        $this->assertFalse($viewerActions[0]->isVisible());
        $this->assertFalse($viewerActions[1]->isVisible());
        $this->assertFalse($viewerActions[2]->isVisible());
        $this->assertTrue($viewerActions[3]->isVisible());
        $this->assertFalse($viewerActions[4]->isVisible());
        $this->assertSame([NilaiPegawaiRekapWidget::class], $widgetsMethod->invoke($page));

        // Pegawai: widget hidden
        $this->actingAs($pegawai);
        $this->assertSame([], $widgetsMethod->invoke($page));
    }

    public function test_exported_xlsx_template_can_be_reimported_without_saving_blank_rows(): void
    {
        [$ketuaTim] = $this->createEmployee('Ketua Tim', '198301012005011041', '340000041', role: 'ketua_tim');
        [$rated] = $this->createEmployee('Pegawai Sudah Dinilai', '199101012020011042', '340000042');
        [$unrated] = $this->createEmployee('Pegawai Belum Dinilai', '199201012020011043', '340000043');

        NilaiPegawai::create([
            'user_id' => $rated->id,
            'penilai_id' => $ketuaTim->id,
            'bulan' => 'Triwulan II',
            'tahun' => 2026,
            'kualitas' => 92,
            'kuantitas' => 90,
            'perilaku' => 88,
            'nilai_akhir' => 90,
        ]);

        $tempPath = 'imports/test-roundtrip-template.xlsx';
        Excel::store(new NilaiPegawaiTemplateExport(2026, 'Triwulan II', $ketuaTim->id), $tempPath, 'local');

        $fullPath = Storage::disk('local')->path($tempPath);

        try {
            $import = new NilaiPegawaiImport($ketuaTim->id);
            Excel::import($import, $fullPath);

            $this->assertSame(0, $import->created);
            $this->assertSame(1, $import->updated);
            $this->assertSame(1, $import->skipped);
            $this->assertSame(0, $import->invalid);

            $this->assertSame(1, NilaiPegawai::where('user_id', $rated->id)->count());
            $this->assertSame(0, NilaiPegawai::where('user_id', $unrated->id)->count());
        } finally {
            Storage::disk('local')->delete($tempPath);
        }
    }
}
