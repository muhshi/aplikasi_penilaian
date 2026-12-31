<?php

namespace Tests\Feature;

use App\Models\Pegawai;
use App\Models\User;
use App\Services\SipetraSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SipetraSyncServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_sync_all_from_api_creates_user_and_pegawai_for_new_employee(): void
    {
        config()->set('services.sipetra.base_url', 'https://sipetra.test');
        config()->set('services.sipetra.api_token', 'valid-token');

        Role::firstOrCreate(['name' => 'pegawai']);

        Http::fake([
            'https://sipetra.test/api/master/users*' => Http::response([
                'data' => [
                    [
                        'sipetra_id' => '43',
                        'name' => 'Adib Sulthon Muammal, S.Tr.Stat.',
                        'email' => 'muammal.adib@bps.go.id',
                        'avatar_url' => 'https://sipetra.test/storage/avatars/adib.webp',
                        'identity_type' => 'pegawai',
                        'is_active' => true,
                        'nip' => '340066059',
                        'nip_baru' => '200301142026031001',
                        'sobat_id' => null,
                        'jabatan' => 'Staf BPS Kabupaten/Kota',
                        'unit_kerja' => 'BPS Kabupaten/Kota',
                        'kd_satker' => '3321',
                        'gender' => 'L',
                        'golongan' => 'III/a',
                        'period' => null,
                        'contract_start' => null,
                        'contract_end' => null,
                    ],
                ],
                'meta' => ['last_page' => 1],
                'synced_at' => '2026-12-31T09:00:00+07:00',
            ], 200),
        ]);

        $result = app(SipetraSyncService::class)->syncAllFromApi(full: true);

        $this->assertTrue($result['success']);
        $this->assertSame(1, $result['created']);
        $this->assertSame(0, $result['updated']);
        $this->assertSame(1, $result['pegawai_synced']);

        $user = User::where('sipetra_id', '43')->first();
        $this->assertNotNull($user);
        $this->assertSame('Adib Sulthon Muammal, S.Tr.Stat.', $user->name);
        $this->assertTrue($user->hasRole('pegawai'));

        $pegawai = Pegawai::where('user_id', $user->id)->first();
        $this->assertNotNull($pegawai);
        $this->assertSame('340066059', $pegawai->nip);
        $this->assertSame('200301142026031001', $pegawai->nip_baru);
        $this->assertSame('III/a', $pegawai->golongan);
    }

    public function test_sync_all_from_api_returns_error_on_http_401_without_updating_cache(): void
    {
        config()->set('services.sipetra.base_url', 'https://sipetra.test');
        config()->set('services.sipetra.api_token', 'expired-token');
        Cache::forget('sipetra_last_synced_at');

        Http::fake([
            'https://sipetra.test/api/master/users*' => Http::response(['message' => 'Unauthenticated.'], 401),
        ]);

        $result = app(SipetraSyncService::class)->syncAllFromApi(full: true);

        $this->assertFalse($result['success']);
        $this->assertSame(401, $result['status']);
        $this->assertNull(Cache::get('sipetra_last_synced_at'));
    }

    public function test_sync_from_oauth_payload_creates_missing_pegawai_record(): void
    {
        $user = User::factory()->create([
            'sipetra_id' => '43',
            'name' => 'Adib Sulthon Muammal, S.Tr.Stat.',
            'email' => 'muammal.adib@bps.go.id',
        ]);

        $pegawai = app(SipetraSyncService::class)->syncFromOAuthPayload($user, [
            'id' => '43',
            'name' => 'Adib Sulthon Muammal, S.Tr.Stat.',
            'nip' => '340066059',
            'nip_baru' => '200301142026031001',
            'identity_type' => 'pegawai',
            'is_active' => true,
            'jenis_kelamin' => 'L',
            'employee' => [
                'jabatan' => 'Staf BPS Kabupaten/Kota',
                'golongan' => 'III/a',
                'unit_kerja' => 'BPS Kabupaten/Kota',
                'kd_satker' => '3321',
            ],
        ], 'https://sipetra.test/storage/avatars/adib.webp');

        $this->assertNotNull($pegawai);
        $this->assertSame($user->id, $pegawai->user_id);
        $this->assertSame('340066059', $pegawai->nip);
        $this->assertSame('Staf BPS Kabupaten/Kota', $pegawai->jabatan);

        $user->refresh();
        $this->assertSame('340066059', $user->nip);
        $this->assertSame('https://sipetra.test/storage/avatars/adib.webp', $user->avatar_url);
    }

    public function test_sync_users_command_succeeds_with_full_option(): void
    {
        config()->set('services.sipetra.base_url', 'https://sipetra.test');
        config()->set('services.sipetra.api_token', 'valid-token');

        Http::fake([
            'https://sipetra.test/api/master/users*' => Http::response([
                'data' => [
                    [
                        'sipetra_id' => '43',
                        'name' => 'Adib Sulthon Muammal, S.Tr.Stat.',
                        'email' => 'muammal.adib@bps.go.id',
                        'avatar_url' => null,
                        'identity_type' => 'pegawai',
                        'is_active' => true,
                        'nip' => '340066059',
                        'nip_baru' => '200301142026031001',
                        'sobat_id' => null,
                        'jabatan' => 'Staf BPS Kabupaten/Kota',
                        'unit_kerja' => 'BPS Kabupaten/Kota',
                        'kd_satker' => '3321',
                        'gender' => 'L',
                        'golongan' => 'III/a',
                        'period' => null,
                        'contract_start' => null,
                        'contract_end' => null,
                    ],
                ],
                'meta' => ['last_page' => 1],
            ], 200),
        ]);

        $this->artisan('sync:users', ['--full' => true])
            ->expectsOutputToContain('Dibuat: 1')
            ->assertExitCode(0);
    }

    public function test_sync_users_command_fails_cleanly_on_401(): void
    {
        config()->set('services.sipetra.base_url', 'https://sipetra.test');
        config()->set('services.sipetra.api_token', 'invalid-token');

        Http::fake([
            'https://sipetra.test/api/master/users*' => Http::response([], 401),
        ]);

        $this->artisan('sync:users', ['--full' => true])
            ->expectsOutputToContain('HTTP 401')
            ->assertExitCode(1);
    }

    public function test_sync_matches_existing_pegawai_by_nip_lama_without_duplicate_error(): void
    {
        $existingUser = User::factory()->create([
            'name' => 'Pegawai Lama',
            'email' => 'pegawai.lama@bps.go.id',
        ]);

        $existingPegawai = Pegawai::create([
            'user_id' => $existingUser->id,
            'nip' => '198910102025211087',
            'nip_lama' => '340065595',
            'jabatan' => 'Staf Lama',
        ]);

        $result = app(SipetraSyncService::class)->syncFromMasterApiRow([
            'sipetra_id' => '42',
            'name' => 'Pegawai Lama Updated',
            'email' => 'pegawai.baru@bps.go.id',
            'identity_type' => 'pegawai',
            'is_active' => true,
            'nip' => '340065595',
            'nip_baru' => '198910102025211087',
            'jabatan' => 'Staf BPS Kabupaten/Kota',
            'unit_kerja' => 'BPS Kabupaten/Kota',
            'kd_satker' => '3321',
            'gender' => 'L',
            'golongan' => 'IX',
        ]);

        $this->assertNotNull($result['pegawai']);
        $this->assertSame($existingPegawai->id, $result['pegawai']->id);
        $this->assertSame('42', $result['pegawai']->sipetra_id);
        $this->assertSame(1, Pegawai::where('nip_lama', '340065595')->count());
    }

    public function test_sync_skips_new_inactive_or_retired_employees(): void
    {
        config()->set('services.sipetra.base_url', 'https://sipetra.test');
        config()->set('services.sipetra.api_token', 'valid-token');

        $existingRetiringUser = User::factory()->create([
            'sipetra_id' => '22',
            'name' => 'Pegawai Pensiun Lama',
            'email' => 'pensiun.lama@bps.go.id',
            'is_active' => true,
        ]);

        Http::fake([
            'https://sipetra.test/api/master/users*' => Http::response([
                'data' => [
                    [
                        'sipetra_id' => '2',
                        'name' => 'Moeljono Mardjan',
                        'email' => '340000388@bps.go.id',
                        'identity_type' => 'pegawai',
                        'is_active' => false,
                        'nip' => '340000388',
                    ],
                    [
                        'sipetra_id' => '22',
                        'name' => 'Pegawai Pensiun Lama',
                        'email' => 'pensiun.lama@bps.go.id',
                        'identity_type' => 'pegawai',
                        'is_active' => false,
                        'nip' => '340012345',
                    ],
                ],
                'meta' => ['last_page' => 1],
            ], 200),
        ]);

        $result = app(SipetraSyncService::class)->syncAllFromApi(full: true);

        $this->assertTrue($result['success']);
        $this->assertSame(0, $result['created']);
        $this->assertSame(0, $result['updated']);
        $this->assertSame(2, $result['skipped']);
        $this->assertNull(User::where('sipetra_id', '2')->first());
        $this->assertNull(Pegawai::where('nip', '340000388')->first());

        $existingRetiringUser->refresh();
        $this->assertFalse($existingRetiringUser->is_active);
    }
}
