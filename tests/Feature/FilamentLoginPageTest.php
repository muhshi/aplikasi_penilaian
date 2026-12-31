<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FilamentLoginPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_login_page_focuses_on_sipetra_sso(): void
    {
        $response = $this->get('/admin/login');

        $response->assertOk()
            ->assertSee('Masuk ke Portal CKP')
            ->assertSee('Sistem Informasi Penilaian Capaian Kinerja Pegawai BPS Kab. Demak')
            ->assertSee('Masuk dengan SIPETRA SSO')
            ->assertSee(route('sipetra.login'))
            ->assertSee('Opsi Darurat / Pengembang')
            ->assertDontSee('sipetra-sso-text');
    }

    public function test_admin_login_page_displays_flash_error_and_status(): void
    {
        $response = $this->withSession([
            'error' => 'Login SSO dibatalkan oleh pengguna.',
            'status' => 'Sesi diperbarui.',
        ])->get('/admin/login');

        $response->assertOk()
            ->assertSee('Gagal Masuk')
            ->assertSee('Login SSO dibatalkan oleh pengguna.')
            ->assertSee('Sesi diperbarui.');
    }

    public function test_sso_callback_error_redirects_directly_to_filament_login(): void
    {
        $response = $this->get('/auth/sipetra/callback?error=access_denied&error_description=Dibatalkan');

        $response->assertRedirect(route('filament.admin.auth.login'))
            ->assertSessionHas('error', 'Dibatalkan');
    }
}
