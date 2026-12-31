<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\SipetraSyncService;
use Exception;
use Filament\Notifications\Notification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;

class SsoController extends Controller
{
    public function redirect(Request $request)
    {
        // Samakan host dengan APP_URL di local agar session state cocok dengan SIPETRA_REDIRECT_URI (mis. localhost vs 127.0.0.1)
        if (app()->environment('local')) {
            $appUrl = rtrim((string) config('app.url'), '/');
            $targetHost = parse_url($appUrl, PHP_URL_HOST);

            if ($targetHost && $request->getHost() !== $targetHost) {
                return redirect()->away($appUrl . $request->getRequestUri());
            }
        }

        return Socialite::driver('sipetra')->redirect();
    }

    public function callback(Request $request)
    {
        if ($request->has('error')) {
            $errorDescription = $request->get('error_description') ?? 'Login SSO dibatalkan oleh pengguna.';

            return redirect()->route('filament.admin.auth.login')->with('error', $errorDescription);
        }

        try {
            $ssoUser = Socialite::driver('sipetra')->user();
        } catch (Exception $e) {
            Log::error('SIPETRA SSO Callback error: ' . $e->getMessage(), [
                'exception' => $e,
            ]);

            return redirect()->route('filament.admin.auth.login')->with(
                'error',
                'Gagal terhubung dengan server SIPETRA atau otentikasi tidak valid. Silakan coba kembali.'
            );
        }

        $rawData = $ssoUser->getRaw();

        $user = User::where('sipetra_id', $ssoUser->getId())->first()
            ?? User::where('email', $ssoUser->getEmail())->first();

        $data = [
            'sipetra_id' => (string) $ssoUser->getId(),
            'name' => $ssoUser->getName(),
            'email' => $ssoUser->getEmail(),
            'sipetra_token' => $ssoUser->token,
            'sipetra_refresh_token' => $ssoUser->refreshToken,
        ];

        if ($user) {
            $user->update($data);
        } else {
            $data['password'] = Str::random(32);
            $user = User::create($data);

            if (method_exists($user, 'assignRole')) {
                try {
                    $user->assignRole('pegawai');
                } catch (Exception $e) {
                    // Abaikan jika role 'pegawai' belum dibuat
                }
            }
        }

        app(SipetraSyncService::class)->syncFromOAuthPayload(
            $user,
            $rawData,
            $ssoUser->getAvatar()
        );

        Auth::login($user);
        Notification::make()
            ->title('Profil Berhasil Disinkronkan dari SIPETRA')
            ->success()
            ->send();

        return redirect()->intended('/admin');
    }
}
