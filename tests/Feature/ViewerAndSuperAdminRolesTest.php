<?php

namespace Tests\Feature;

use App\Filament\Pages\MonitoringCkpKipapp;
use App\Filament\Widgets\MasterTokenWidget;
use App\Models\NilaiPegawai;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ViewerAndSuperAdminRolesTest extends TestCase
{
    use RefreshDatabase;

    public function test_configure_command_assigns_super_admin_and_viewer_roles(): void
    {
        Permission::firstOrCreate(['name' => 'ViewAny:NilaiPegawai', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'View:NilaiPegawai', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'Create:NilaiPegawai', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'Update:NilaiPegawai', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'Delete:NilaiPegawai', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'View:MonitoringCkpKipapp', 'guard_name' => 'web']);

        $superAdmin = Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']);
        $pegawai = Role::firstOrCreate(['name' => 'pegawai', 'guard_name' => 'web']);

        $legacyAdmin = User::factory()->create(['email' => 'admin@gmail.com']);
        $legacyAdmin->assignRole($superAdmin);

        $muhshi = User::factory()->create(['email' => 'abdul.muhshi@bps.go.id']);
        $muhshi->assignRole([$superAdmin, $pegawai]);

        $adib = User::factory()->create(['email' => 'muammal.adib@bps.go.id']);
        $adib->assignRole($pegawai);

        $this->artisan('app:configure-viewer-and-super-admins')->assertSuccessful();

        $this->assertSame(['viewer'], $legacyAdmin->fresh()->getRoleNames()->all());
        $this->assertTrue($muhshi->fresh()->hasRole('super_admin'));
        $this->assertTrue($adib->fresh()->hasRole('super_admin'));

        $this->actingAs($legacyAdmin->fresh());

        $this->assertTrue(Gate::allows('viewAny', NilaiPegawai::class));
        $this->assertFalse(Gate::allows('create', NilaiPegawai::class));
        $this->assertFalse(Gate::allows('deleteAny', NilaiPegawai::class));
        $this->assertTrue(MonitoringCkpKipapp::canAccess());
        $this->assertFalse(MasterTokenWidget::canView());
    }
}
