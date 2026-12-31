<?php

namespace App\Services;

use App\Models\Pegawai;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

class SipetraSyncService
{
    /**
     * Sinkronkan seluruh data pegawai aktif dari endpoint Master API SIPETRA.
     *
     * @return array{success: bool, created: int, updated: int, skipped: int, pegawai_synced: int, message: string, status: ?int}
     */
    public function syncAllFromApi(bool $full = false): array
    {
        $baseUrl = rtrim((string) config('services.sipetra.base_url'), '/');
        $token = (string) config('services.sipetra.api_token');

        if ($baseUrl === '' || $token === '') {
            return [
                'success' => false,
                'created' => 0,
                'updated' => 0,
                'skipped' => 0,
                'pegawai_synced' => 0,
                'message' => 'Konfigurasi SIPETRA_BASE_URL atau SIPETRA_API_TOKEN belum diatur.',
                'status' => null,
            ];
        }

        $lastSync = $full ? null : Cache::get('sipetra_last_synced_at');
        $page = 1;
        $created = 0;
        $updated = 0;
        $skipped = 0;
        $pegawaiSynced = 0;
        $syncedAt = now()->toIso8601String();

        $rolePegawai = Role::where('name', 'pegawai')->first();
        $roleMitra = Role::where('name', 'mitra')->first();

        do {
            $response = Http::withToken($token)
                ->acceptJson()
                ->timeout(30)
                ->get("{$baseUrl}/api/master/users", array_filter([
                    'page' => $page,
                    'per_page' => 100,
                    'type' => 'pegawai',
                    'updated_after' => $lastSync,
                ]));

            if ($response->failed()) {
                $status = $response->status();
                $reason = $status === 401
                    ? 'Token API SIPETRA tidak valid atau kedaluwarsa (HTTP 401). Periksa SIPETRA_API_TOKEN di .env.'
                    : "Gagal menghubungi server SIPETRA (HTTP {$status}).";

                return [
                    'success' => false,
                    'created' => $created,
                    'updated' => $updated,
                    'skipped' => $skipped,
                    'pegawai_synced' => $pegawaiSynced,
                    'message' => $reason,
                    'status' => $status,
                ];
            }

            $payload = $response->json();
            $rows = is_array($payload['data'] ?? null) ? $payload['data'] : [];
            $lastPage = (int) ($payload['meta']['last_page'] ?? 1);
            $syncedAt = $payload['synced_at'] ?? $syncedAt;

            foreach ($rows as $row) {
                $result = $this->syncFromMasterApiRow($row, $rolePegawai, $roleMitra);

                if ($result['skipped']) {
                    $skipped++;
                    continue;
                }

                if ($result['created']) {
                    $created++;
                } else {
                    $updated++;
                }

                if ($result['pegawai'] !== null) {
                    $pegawaiSynced++;
                }
            }

            $page++;
        } while ($page <= $lastPage);

        Cache::put('sipetra_last_synced_at', $syncedAt, now()->addDays(30));

        return [
            'success' => true,
            'created' => $created,
            'updated' => $updated,
            'skipped' => $skipped,
            'pegawai_synced' => $pegawaiSynced,
            'message' => "Sinkronisasi selesai. Dibuat: {$created}, Diperbarui: {$updated}, Dilewati (non-aktif/pensiun): {$skipped}, Pegawai aktif tersinkron: {$pegawaiSynced}.",
            'status' => 200,
        ];
    }

    /**
     * Upsert satu baris User + Pegawai dari payload `/api/master/users`.
     * Pegawai non-aktif/pensiun yang belum ada di sistem dilewati; jika sudah ada,
     * status `is_active` diperbarui menjadi false tanpa menghapus riwayat penilaian.
     *
     * @param  array<string, mixed>  $data
     * @return array{user: ?User, pegawai: ?Pegawai, created: bool, skipped: bool}
     */
    public function syncFromMasterApiRow(array $data, ?Role $rolePegawai = null, ?Role $roleMitra = null): array
    {
        $sipetraId = (string) $data['sipetra_id'];
        $isActive = (bool) ($data['is_active'] ?? true);

        $user = User::where('sipetra_id', $sipetraId)->first();

        if (! $user && ! empty($data['email'])) {
            $user = User::where('email', $data['email'])->first();
            if ($user) {
                $user->update(['sipetra_id' => $sipetraId]);
            }
        }

        // Jangan masukkan pegawai pensiun / non-aktif baru dari SIPETRA
        if (! $isActive) {
            if ($user && $user->is_active) {
                $user->update(['is_active' => false]);
            }

            return [
                'user' => $user,
                'pegawai' => null,
                'created' => false,
                'skipped' => true,
            ];
        }

        $userData = [
            'name' => $data['name'],
            'email' => $data['email'] ?? "no-email-{$sipetraId}@bps.go.id",
            'avatar_url' => $data['avatar_url'] ?? null,
            'identity_type' => $data['identity_type'] ?? 'pegawai',
            'is_active' => $data['is_active'] ?? true,
            'nip' => $data['nip'] ?? null,
            'jabatan' => $data['jabatan'] ?? null,
        ];

        if (! $user) {
            $userData['password'] = Hash::make(Str::random(32));
        }

        $user = User::updateOrCreate(
            ['sipetra_id' => $sipetraId],
            $userData
        );

        $created = $user->wasRecentlyCreated;

        if ($created) {
            $identityType = $data['identity_type'] ?? null;
            if ($identityType === 'pegawai' && $rolePegawai) {
                $user->assignRole($rolePegawai);
            } elseif ($identityType === 'mitra' && $roleMitra) {
                $user->assignRole($roleMitra);
            }
        }

        $pegawai = $this->upsertPegawai($user, [
            'sipetra_id' => $sipetraId,
            'nip' => $data['nip'] ?? null,
            'nip_baru' => $data['nip_baru'] ?? null,
            'sobat_id' => $data['sobat_id'] ?? null,
            'jabatan' => $data['jabatan'] ?? '-',
            'unit_kerja' => $data['unit_kerja'] ?? null,
            'kd_satker' => $data['kd_satker'] ?? null,
            'jenis_kelamin' => $data['gender'] ?? ($data['jenis_kelamin'] ?? null),
            'golongan' => $data['golongan'] ?? null,
            'period' => $data['period'] ?? null,
            'contract_start' => $data['contract_start'] ?? null,
            'contract_end' => $data['contract_end'] ?? null,
        ]);

        return [
            'user' => $user,
            'pegawai' => $pegawai,
            'created' => $created,
            'skipped' => false,
        ];
    }

    /**
     * Sinkronkan data User & Pegawai dari payload OAuth `/api/user` saat login SSO.
     *
     * @param  array<string, mixed>  $rawData
     */
    public function syncFromOAuthPayload(User $user, array $rawData, ?string $avatarUrl = null): ?Pegawai
    {
        $employee = is_array($rawData['employee'] ?? null) ? $rawData['employee'] : [];

        $nip = $rawData['nip'] ?? ($employee['nip'] ?? $user->nip);
        $jabatan = $employee['jabatan'] ?? ($rawData['jabatan'] ?? $user->jabatan);
        $resolvedAvatar = $avatarUrl
            ?? $rawData['avatar_url']
            ?? $rawData['avatar']
            ?? $user->avatar_url;

        $user->update(array_filter([
            'sipetra_id' => isset($rawData['id']) ? (string) $rawData['id'] : $user->sipetra_id,
            'name' => $rawData['name'] ?? $user->name,
            'avatar_url' => $resolvedAvatar,
            'identity_type' => $rawData['identity_type'] ?? $user->identity_type,
            'is_active' => $rawData['is_active'] ?? $user->is_active,
            'nip' => $nip,
            'jabatan' => $jabatan,
        ], fn ($value) => $value !== null));

        return $this->upsertPegawai($user, [
            'sipetra_id' => (string) ($rawData['id'] ?? $user->sipetra_id),
            'nip' => $nip,
            'nip_baru' => $rawData['nip_baru'] ?? ($employee['nip_baru'] ?? null),
            'sobat_id' => $rawData['sobat_id'] ?? null,
            'jabatan' => $jabatan ?? '-',
            'unit_kerja' => $employee['unit_kerja'] ?? ($rawData['unit_kerja'] ?? null),
            'kd_satker' => $employee['kd_satker'] ?? ($rawData['kd_satker'] ?? null),
            'jenis_kelamin' => $rawData['jenis_kelamin'] ?? ($rawData['gender'] ?? null),
            'golongan' => $employee['golongan'] ?? ($rawData['golongan'] ?? null),
            'period' => $rawData['period'] ?? null,
            'contract_start' => $rawData['contract_start'] ?? null,
            'contract_end' => $rawData['contract_end'] ?? null,
        ]);
    }

    /**
     * Upsert record Pegawai berdasarkan sipetra_id, user_id, atau nip.
     *
     * @param  array<string, mixed>  $attributes
     */
    protected function upsertPegawai(User $user, array $attributes): ?Pegawai
    {
        if (empty($attributes['nip'])) {
            return null;
        }

        $sipetraId = (string) $attributes['sipetra_id'];
        $nipBaru = $attributes['nip_baru'] ?? null;

        $pegawai = Pegawai::where('sipetra_id', $sipetraId)->first()
            ?? Pegawai::where('user_id', $user->id)->first()
            ?? Pegawai::where('nip', $attributes['nip'])->first()
            ?? Pegawai::where('nip_lama', $attributes['nip'])->first()
            ?? (! empty($nipBaru)
                ? (Pegawai::where('nip', $nipBaru)->first()
                    ?? Pegawai::where('nip_baru', $nipBaru)->first())
                : null);

        $payload = [
            'sipetra_id' => $sipetraId,
            'user_id' => $user->id,
            'nip' => $attributes['nip'],
            'nip_baru' => $attributes['nip_baru'] ?? $pegawai?->nip_baru,
            'nip_lama' => $pegawai?->nip_lama ?? $attributes['nip'],
            'sobat_id' => $attributes['sobat_id'] ?? $pegawai?->sobat_id,
            'jabatan' => $attributes['jabatan'] ?? $pegawai?->jabatan ?? '-',
            'unit_kerja' => $attributes['unit_kerja'] ?? $pegawai?->unit_kerja,
            'kd_satker' => $attributes['kd_satker'] ?? $pegawai?->kd_satker,
            'jenis_kelamin' => $attributes['jenis_kelamin'] ?? $pegawai?->jenis_kelamin,
            'golongan' => $attributes['golongan'] ?? $pegawai?->golongan,
            'period' => $attributes['period'] ?? $pegawai?->period,
            'contract_start' => $attributes['contract_start'] ?? $pegawai?->contract_start,
            'contract_end' => $attributes['contract_end'] ?? $pegawai?->contract_end,
        ];

        if ($pegawai) {
            $pegawai->update($payload);

            return $pegawai->refresh();
        }

        return Pegawai::create($payload);
    }
}
