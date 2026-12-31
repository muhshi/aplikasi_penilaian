<?php

namespace Tests\Feature;

use App\Filament\Resources\NilaiKipapps\Tables\NilaiKipappsTable;
use App\Filament\Resources\NilaiPegawais\Pages\ListNilaiPegawais;
use App\Filament\Resources\NilaiPegawais\Widgets\NilaiPegawaiRekapWidget;
use App\Http\Middleware\CheckPasswordChange;
use App\Models\Pegawai;
use App\Models\PeriodeTahun;
use App\Models\User;
use App\Support\PeriodeHelper;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use ReflectionMethod;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SupportingResourcesFixTest extends TestCase
{
    use RefreshDatabase;

    public function test_periode_tahun_observer_deactivates_previous_active_year_on_create_and_clears_cache(): void
    {
        PeriodeHelper::clearCache();

        $tahun2025 = PeriodeTahun::create([
            'tahun' => 2025,
            'is_active' => true,
            'periode_aktif' => ['Januari', 'Februari'],
        ]);

        $this->assertTrue($tahun2025->fresh()->is_active);
        $this->assertSame(2025, PeriodeHelper::activeYear());

        $tahun2026 = PeriodeTahun::create([
            'tahun' => 2026,
            'is_active' => true,
            'periode_aktif' => ['Triwulan I', 'Triwulan II'],
        ]);

        $this->assertFalse($tahun2025->fresh()->is_active);
        $this->assertTrue($tahun2026->fresh()->is_active);
        $this->assertSame(2026, PeriodeHelper::activeYear());
    }

    public function test_check_password_change_skips_sso_users_and_warns_local_users(): void
    {
        $middleware = new CheckPasswordChange;

        $ssoUser = User::factory()->create([
            'sipetra_id' => '43',
            'must_change_password' => true,
        ]);

        $this->actingAs($ssoUser);
        session()->forget('filament.notifications');

        $response = $middleware->handle(Request::create('/admin', 'GET'), fn () => new Response('ok'));
        $this->assertSame(200, $response->getStatusCode());
        $this->assertEmpty(session('filament.notifications', []));

        $localUser = User::factory()->create([
            'sipetra_id' => null,
            'must_change_password' => true,
        ]);

        $this->actingAs($localUser);
        session()->forget('filament.notifications');

        $response = $middleware->handle(Request::create('/admin', 'GET'), fn () => new Response('ok'));
        $this->assertSame(200, $response->getStatusCode());

        $notifications = session('filament.notifications', []);
        $this->assertNotEmpty($notifications);
        $first = reset($notifications);
        $this->assertSame('Keamanan Akun', $first['title'] ?? null);
    }

    public function test_nilai_kipapps_table_helpers_handle_string_numeric_and_null_without_type_error(): void
    {
        $this->assertSame('Triwulan I', NilaiKipappsTable::formatBulan('Triwulan I'));
        $this->assertSame('Januari', NilaiKipappsTable::formatBulan('1'));
        $this->assertSame('Desember', NilaiKipappsTable::formatBulan(12));
        $this->assertSame('-', NilaiKipappsTable::formatBulan(null));

        $this->assertSame('success', NilaiKipappsTable::predikatColor('Sangat Baik'));
        $this->assertSame('info', NilaiKipappsTable::predikatColor('Baik'));
        $this->assertSame('warning', NilaiKipappsTable::predikatColor('Cukup'));
        $this->assertSame('danger', NilaiKipappsTable::predikatColor('Kurang'));
        $this->assertSame('gray', NilaiKipappsTable::predikatColor(null));
    }

    public function test_pegawai_observer_syncs_valid_columns_without_overwriting_user_identity(): void
    {
        $user = User::factory()->create([
            'name' => 'Nama Asli User',
            'is_active' => true,
            'identity_type' => 'pegawai',
        ]);

        Pegawai::create([
            'user_id' => $user->id,
            'nip' => '199001012020011001',
            'nip_lama' => '340012345',
            'jabatan' => 'Statistisi Ahli Pertama',
        ]);

        $user->refresh();
        $this->assertSame('Nama Asli User', $user->name);
        $this->assertTrue($user->is_active);
        $this->assertSame('pegawai', $user->identity_type);
        $this->assertSame('199001012020011001', $user->nip);
        $this->assertSame('Statistisi Ahli Pertama', $user->jabatan);
    }

    public function test_list_nilai_pegawais_hides_rekap_widget_from_pegawai_role(): void
    {
        $pegawaiRole = Role::firstOrCreate(['name' => 'pegawai', 'guard_name' => 'web']);
        $ketuaTimRole = Role::firstOrCreate(['name' => 'ketua_tim', 'guard_name' => 'web']);

        $pegawai = User::factory()->create();
        $pegawai->assignRole($pegawaiRole);

        $ketuaTim = User::factory()->create();
        $ketuaTim->assignRole($ketuaTimRole);

        $method = new ReflectionMethod(ListNilaiPegawais::class, 'getHeaderWidgets');
        $page = new ListNilaiPegawais;

        $this->actingAs($pegawai);
        $this->assertSame([], $method->invoke($page));

        $this->actingAs($ketuaTim);
        $this->assertSame([NilaiPegawaiRekapWidget::class], $method->invoke($page));
    }
}
