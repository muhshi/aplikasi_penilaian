<?php

namespace Tests\Feature;

use App\Filament\Resources\CkpKipapps\CkpKipappResource;
use App\Models\CkpKipapp;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CkpKipappSecurityTest extends TestCase
{
    use RefreshDatabase;

    protected function seedRolesAndPermissions(): array
    {
        $permissions = [
            'ViewAny:CkpKipapp',
            'View:CkpKipapp',
            'Create:CkpKipapp',
            'Update:CkpKipapp',
            'Delete:CkpKipapp',
            'DeleteAny:CkpKipapp',
        ];

        foreach ($permissions as $perm) {
            Permission::firstOrCreate(['name' => $perm, 'guard_name' => 'web']);
        }

        $superAdmin = Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']);
        $ketuaTim = Role::firstOrCreate(['name' => 'ketua_tim', 'guard_name' => 'web']);
        $viewer = Role::firstOrCreate(['name' => 'viewer', 'guard_name' => 'web']);
        $pegawai = Role::firstOrCreate(['name' => 'pegawai', 'guard_name' => 'web']);

        $ketuaTim->syncPermissions(['ViewAny:CkpKipapp', 'View:CkpKipapp', 'Create:CkpKipapp', 'Update:CkpKipapp', 'Delete:CkpKipapp']);
        $viewer->syncPermissions(['ViewAny:CkpKipapp', 'View:CkpKipapp']);
        $pegawai->syncPermissions(['ViewAny:CkpKipapp', 'View:CkpKipapp', 'Create:CkpKipapp', 'Update:CkpKipapp', 'Delete:CkpKipapp']);

        return compact('superAdmin', 'ketuaTim', 'viewer', 'pegawai');
    }

    public function test_delete_any_policy_restricts_non_authorized_roles_and_allows_super_admin(): void
    {
        $roles = $this->seedRolesAndPermissions();

        $superAdmin = User::factory()->create();
        $superAdmin->assignRole($roles['superAdmin']);

        $ketuaTim = User::factory()->create();
        $ketuaTim->assignRole($roles['ketuaTim']);

        $viewer = User::factory()->create();
        $viewer->assignRole($roles['viewer']);

        $pegawai = User::factory()->create();
        $pegawai->assignRole($roles['pegawai']);

        $bulkDeleter = User::factory()->create();
        $bulkDeleter->givePermissionTo('DeleteAny:CkpKipapp');

        $this->assertTrue(Gate::forUser($superAdmin)->allows('deleteAny', CkpKipapp::class));
        $this->assertTrue(Gate::forUser($bulkDeleter)->allows('deleteAny', CkpKipapp::class));
        $this->assertFalse(Gate::forUser($ketuaTim)->allows('deleteAny', CkpKipapp::class));
        $this->assertFalse(Gate::forUser($viewer)->allows('deleteAny', CkpKipapp::class));
        $this->assertFalse(Gate::forUser($pegawai)->allows('deleteAny', CkpKipapp::class));
    }

    public function test_policy_enforces_ownership_for_pegawai_and_allows_global_reviewers(): void
    {
        $roles = $this->seedRolesAndPermissions();

        $pegawaiA = User::factory()->create();
        $pegawaiA->assignRole($roles['pegawai']);

        $pegawaiB = User::factory()->create();
        $pegawaiB->assignRole($roles['pegawai']);

        $viewer = User::factory()->create();
        $viewer->assignRole($roles['viewer']);

        $ketuaTim = User::factory()->create();
        $ketuaTim->assignRole($roles['ketuaTim']);

        $ckpA = CkpKipapp::create([
            'user_id' => $pegawaiA->id,
            'nama_file' => 'ckp-documents/pegawai-a.pdf',
            'bulan' => 'Januari',
            'tahun' => 2026,
        ]);

        // Pegawai A owns ckpA
        $this->assertTrue(Gate::forUser($pegawaiA)->allows('view', $ckpA));
        $this->assertTrue(Gate::forUser($pegawaiA)->allows('update', $ckpA));
        $this->assertTrue(Gate::forUser($pegawaiA)->allows('delete', $ckpA));

        // Pegawai B cannot view, update, or delete Pegawai A's CKP
        $this->assertFalse(Gate::forUser($pegawaiB)->allows('view', $ckpA));
        $this->assertFalse(Gate::forUser($pegawaiB)->allows('update', $ckpA));
        $this->assertFalse(Gate::forUser($pegawaiB)->allows('delete', $ckpA));

        // Viewer can view, but cannot update or delete
        $this->assertTrue(Gate::forUser($viewer)->allows('view', $ckpA));
        $this->assertFalse(Gate::forUser($viewer)->allows('update', $ckpA));
        $this->assertFalse(Gate::forUser($viewer)->allows('delete', $ckpA));

        // Ketua Tim can view, update, and delete
        $this->assertTrue(Gate::forUser($ketuaTim)->allows('view', $ckpA));
        $this->assertTrue(Gate::forUser($ketuaTim)->allows('update', $ckpA));
        $this->assertTrue(Gate::forUser($ketuaTim)->allows('delete', $ckpA));
    }

    public function test_preview_route_blocks_other_pegawai_and_allows_owner_and_reviewers(): void
    {
        Storage::fake('public');
        $roles = $this->seedRolesAndPermissions();

        $pegawaiA = User::factory()->create();
        $pegawaiA->assignRole($roles['pegawai']);

        $pegawaiB = User::factory()->create();
        $pegawaiB->assignRole($roles['pegawai']);

        $superAdmin = User::factory()->create();
        $superAdmin->assignRole($roles['superAdmin']);

        $ketuaTim = User::factory()->create();
        $ketuaTim->assignRole($roles['ketuaTim']);

        $viewer = User::factory()->create();
        $viewer->assignRole($roles['viewer']);

        $path = 'ckp-documents/sample-ckp.pdf';
        Storage::disk('public')->put($path, '%PDF-1.4 sample content');

        CkpKipapp::create([
            'user_id' => $pegawaiA->id,
            'nama_file' => $path,
            'bulan' => 'Januari',
            'tahun' => 2026,
        ]);

        // Other pegawai is forbidden
        $this->actingAs($pegawaiB)
            ->get(route('file.preview', ['path' => $path]))
            ->assertForbidden();

        // Owner is allowed and display name is sanitized
        $ownerResponse = $this->actingAs($pegawaiA)
            ->get(route('file.preview', ['path' => $path]) . '?name=' . urlencode('Budi "Test"/../file.pdf'));
        $ownerResponse->assertOk();
        $this->assertSame('inline; filename="file.pdf"', $ownerResponse->headers->get('Content-Disposition'));

        // Global roles are allowed
        $this->actingAs($superAdmin)
            ->get(route('file.preview', ['path' => $path]))
            ->assertOk();

        $this->actingAs($ketuaTim)
            ->get(route('file.preview', ['path' => $path]))
            ->assertOk();

        $this->actingAs($viewer)
            ->get(route('file.preview', ['path' => $path]))
            ->assertOk();
    }

    public function test_updating_and_deleting_ckp_removes_old_pdf_from_public_disk(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();
        $oldPath = 'ckp-documents/old.pdf';
        $newPath = 'ckp-documents/new.pdf';

        Storage::disk('public')->put($oldPath, '%PDF-1.4 old');
        Storage::disk('public')->put($newPath, '%PDF-1.4 new');

        $ckp = CkpKipapp::create([
            'user_id' => $user->id,
            'nama_file' => $oldPath,
            'bulan' => 'Januari',
            'tahun' => 2026,
        ]);

        // Updating nama_file removes old file and keeps new file
        $ckp->update(['nama_file' => $newPath]);

        Storage::disk('public')->assertMissing($oldPath);
        Storage::disk('public')->assertExists($newPath);

        // Deleting record removes current file
        $ckp->delete();

        Storage::disk('public')->assertMissing($newPath);
    }

    public function test_resource_eloquent_query_is_fail_closed(): void
    {
        $roles = $this->seedRolesAndPermissions();

        $pegawaiA = User::factory()->create();
        $pegawaiA->assignRole($roles['pegawai']);

        $pegawaiB = User::factory()->create();
        $pegawaiB->assignRole($roles['pegawai']);

        $rolelessUser = User::factory()->create();

        $viewer = User::factory()->create();
        $viewer->assignRole($roles['viewer']);

        $superAdmin = User::factory()->create();
        $superAdmin->assignRole($roles['superAdmin']);

        $ckpA = CkpKipapp::create([
            'user_id' => $pegawaiA->id,
            'nama_file' => 'ckp-documents/a.pdf',
            'bulan' => 'Januari',
            'tahun' => 2026,
        ]);

        $ckpB = CkpKipapp::create([
            'user_id' => $pegawaiB->id,
            'nama_file' => 'ckp-documents/b.pdf',
            'bulan' => 'Januari',
            'tahun' => 2026,
        ]);

        // Pegawai A only sees own record
        $this->actingAs($pegawaiA);
        $this->assertSame([$ckpA->id], CkpKipappResource::getEloquentQuery()->pluck('id')->all());

        // Roleless user is fail-closed (sees only own records, i.e., none here)
        $this->actingAs($rolelessUser);
        $this->assertSame([], CkpKipappResource::getEloquentQuery()->pluck('id')->all());

        // Viewer & Super Admin see all records
        $this->actingAs($viewer);
        $this->assertEqualsCanonicalizing([$ckpA->id, $ckpB->id], CkpKipappResource::getEloquentQuery()->pluck('id')->all());

        $this->actingAs($superAdmin);
        $this->assertEqualsCanonicalizing([$ckpA->id, $ckpB->id], CkpKipappResource::getEloquentQuery()->pluck('id')->all());

        // Unauthenticated is fail-closed
        auth()->logout();
        $this->assertSame([], CkpKipappResource::getEloquentQuery()->pluck('id')->all());
    }

    public function test_create_and_edit_pages_enforce_user_id_server_side_for_non_super_admin(): void
    {
        $roles = $this->seedRolesAndPermissions();

        $pegawaiA = User::factory()->create();
        $pegawaiA->assignRole($roles['pegawai']);

        $pegawaiB = User::factory()->create();
        $pegawaiB->assignRole($roles['pegawai']);

        $superAdmin = User::factory()->create();
        $superAdmin->assignRole($roles['superAdmin']);

        $createPage = new \App\Filament\Resources\CkpKipapps\Pages\CreateCkpKipapp();
        $mutateCreate = new \ReflectionMethod($createPage, 'mutateFormDataBeforeCreate');
        $mutateCreate->setAccessible(true);

        // Pegawai attempting to spoof another user_id is forced to auth()->id()
        $this->actingAs($pegawaiA);
        $result = $mutateCreate->invoke($createPage, ['user_id' => $pegawaiB->id, 'bulan' => 'Januari', 'tahun' => 2026]);
        $this->assertSame($pegawaiA->id, $result['user_id']);

        // Super admin can assign another user_id
        $this->actingAs($superAdmin);
        $adminResult = $mutateCreate->invoke($createPage, ['user_id' => $pegawaiB->id, 'bulan' => 'Januari', 'tahun' => 2026]);
        $this->assertSame($pegawaiB->id, $adminResult['user_id']);

        $ckpA = CkpKipapp::create([
            'user_id' => $pegawaiA->id,
            'nama_file' => 'ckp-documents/edit-test.pdf',
            'bulan' => 'Januari',
            'tahun' => 2026,
        ]);

        $editPage = new \App\Filament\Resources\CkpKipapps\Pages\EditCkpKipapp();
        $editPage->record = $ckpA;
        $mutateSave = new \ReflectionMethod($editPage, 'mutateFormDataBeforeSave');
        $mutateSave->setAccessible(true);

        $this->actingAs($pegawaiA);
        $editResult = $mutateSave->invoke($editPage, ['user_id' => $pegawaiB->id]);
        $this->assertSame($pegawaiA->id, $editResult['user_id']);

        $this->actingAs($superAdmin);
        $adminEditResult = $mutateSave->invoke($editPage, ['user_id' => $pegawaiB->id]);
        $this->assertSame($pegawaiB->id, $adminEditResult['user_id']);
    }

    public function test_ckp_resource_pages_render_for_pegawai_and_super_admin(): void
    {
        $roles = $this->seedRolesAndPermissions();

        \App\Models\PeriodeTahun::create([
            'tahun' => 2026,
            'is_active' => true,
            'periode_aktif' => ['Triwulan I', 'Triwulan II', 'Tahunan Penetapan'],
        ]);
        \App\Support\PeriodeHelper::clearCache();

        $pegawai = User::factory()->create(['is_active' => true]);
        $pegawai->assignRole($roles['pegawai']);

        $superAdmin = User::factory()->create(['is_active' => true]);
        $superAdmin->assignRole($roles['superAdmin']);

        $ckp = CkpKipapp::create([
            'user_id' => $pegawai->id,
            'nama_file' => 'ckp-documents/render-test.pdf',
            'bulan' => 'Triwulan I',
            'tahun' => 2026,
            'keterangan' => 'CKP Statistisi',
        ]);

        // List, Create, Edit render cleanly for super_admin
        $this->actingAs($superAdmin);
        \Livewire\Livewire::test(\App\Filament\Resources\CkpKipapps\Pages\ListCkpKipapps::class)
            ->assertSuccessful()
            ->assertCanSeeTableRecords([$ckp]);

        \Livewire\Livewire::test(\App\Filament\Resources\CkpKipapps\Pages\CreateCkpKipapp::class)
            ->assertSuccessful();

        \Livewire\Livewire::test(\App\Filament\Resources\CkpKipapps\Pages\EditCkpKipapp::class, ['record' => $ckp->getRouteKey()])
            ->assertSuccessful();

        // List and Create render cleanly for pegawai
        $this->actingAs($pegawai);
        \Livewire\Livewire::test(\App\Filament\Resources\CkpKipapps\Pages\ListCkpKipapps::class)
            ->assertSuccessful()
            ->assertCanSeeTableRecords([$ckp]);

        \Livewire\Livewire::test(\App\Filament\Resources\CkpKipapps\Pages\CreateCkpKipapp::class)
            ->assertSuccessful();
    }
}
