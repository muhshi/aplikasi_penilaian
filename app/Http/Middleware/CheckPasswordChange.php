<?php

namespace App\Http\Middleware;

use Closure;
use Filament\Notifications\Notification;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CheckPasswordChange
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = auth()->user();

        if ($user && $user->must_change_password && blank($user->sipetra_id)) {
            Notification::make()
                ->title('Keamanan Akun')
                ->body('Anda menggunakan password default. Harap segera ganti password Anda.')
                ->warning()
                ->persistent()
                ->send();
        }

        return $next($request);
    }
}
