<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('landing');
});

// Route khusus untuk preview PDF agar aman dan tidak terblokir 403 Forbidden oleh server config
Route::get('/preview/{path}', function (string $path, \Illuminate\Http\Request $request) {
    // Cegah path traversal: pastikan file valid dan berada di dalam disk public
    $cleanPath = ltrim($path, '/\\');
    $basePath = realpath(\Illuminate\Support\Facades\Storage::disk('public')->path(''));
    $targetPath = realpath(\Illuminate\Support\Facades\Storage::disk('public')->path($cleanPath));

    if (! $basePath || ! $targetPath || ! str_starts_with($targetPath, $basePath . DIRECTORY_SEPARATOR) || ! is_file($targetPath)) {
        abort(404, 'File tidak ditemukan.');
    }

    $relativePath = str_replace('\\', '/', substr($targetPath, strlen($basePath) + 1));

    // Otorisasi kepemilikan untuk dokumen CKP KIPAPP
    $ckp = \App\Models\CkpKipapp::where('nama_file', $relativePath)->first();
    if ($ckp || str_starts_with($relativePath, 'ckp-documents/')) {
        $user = $request->user();
        $isGlobalViewer = $user && $user->hasAnyRole(['super_admin', 'ketua_tim', 'viewer']);
        $isOwner = $ckp && $user && (int) $ckp->user_id === (int) $user->id;

        if (! $isGlobalViewer && ! $isOwner) {
            abort(403, 'Anda tidak memiliki izin untuk mengakses dokumen ini.');
        }
    }

    // Jika ada query ?name=..., sanitasi dan gunakan sebagai nama tampilan file di browser
    $displayName = $request->query('name');
    if (is_string($displayName) && $displayName !== '') {
        $safeName = preg_replace('/[^A-Za-z0-9._-]/', '_', basename($displayName)) ?: 'document.pdf';

        return response()->file($targetPath, [
            'Content-Disposition' => 'inline; filename="' . $safeName . '"',
        ]);
    }

    return response()->file($targetPath);
})->where('path', '.*')->middleware('auth')->name('file.preview');

Route::get('/download/template-nilai-pegawai', function (\Illuminate\Http\Request $request) {
    $tahunParam = $request->query('tahun');
    $tahun = is_numeric($tahunParam) ? (int) $tahunParam : \App\Support\PeriodeHelper::activeYear();

    $bulanParam = $request->query('bulan');
    $bulan = (is_string($bulanParam) && trim($bulanParam) !== '')
        ? \App\Support\PeriodeHelper::formatPeriodLabel(trim($bulanParam))
        : \App\Support\PeriodeHelper::defaultPeriodForYear($tahun, excludeAnnual: true);

    $slugBulan = \Illuminate\Support\Str::slug($bulan);
    $filename = "template-nilai-pegawai-{$tahun}-{$slugBulan}.xlsx";

    return \Maatwebsite\Excel\Facades\Excel::download(
        new \App\Exports\NilaiPegawaiTemplateExport($tahun, $bulan, auth()->id()),
        $filename
    );
})->middleware('auth')->name('download.template.nilai_pegawai');
 
use App\Http\Controllers\Auth\SsoController;
Route::get('/auth/sipetra/redirect', [SsoController::class, 'redirect'])->name('sipetra.login');
Route::get('/auth/sipetra/callback', [SsoController::class, 'callback']);

// Define default login route for Laravel middleware & SsoController redirects
Route::get('/login', function () {
    return redirect()->route('filament.admin.auth.login');
})->name('login');

