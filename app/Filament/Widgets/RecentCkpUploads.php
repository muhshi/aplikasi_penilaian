<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\CkpKipapps\CkpKipappResource;
use App\Models\CkpKipapp;
use App\Support\PeriodeHelper;
use Filament\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\TableWidget as BaseWidget;
use Illuminate\Support\Str;

class RecentCkpUploads extends BaseWidget
{
    use InteractsWithPageFilters;

    protected static ?int $sort = 3;

    public static function canView(): bool
    {
        return auth()->check();
    }

    public function table(Table $table): Table
    {
        $tahun = (int) ($this->pageFilters['tahun'] ?? PeriodeHelper::activeYear());
        $user = auth()->user();
        $isGlobal = $user?->hasAnyRole(['super_admin', 'ketua_tim', 'viewer']) ?? false;

        $query = CkpKipapp::query()
            ->with('user:id,name')
            ->where('tahun', $tahun)
            ->whereHas('user', fn ($q) => $q->where('is_active', true));

        if (! $isGlobal) {
            $query->where('user_id', $user?->id ?? 0);
        }

        return $table
            ->query($query->latest('created_at')->limit(6))
            ->heading($isGlobal ? "Unggahan CKP Terbaru ({$tahun})" : "Unggahan CKP Saya ({$tahun})")
            ->description($isGlobal ? 'Dokumen CKP KIPAPP yang paling baru diunggah pegawai.' : 'Riwayat dokumen CKP KIPAPP yang sudah Anda unggah.')
            ->columns([
                TextColumn::make('user.name')
                    ->label('Pegawai')
                    ->weight('medium')
                    ->visible($isGlobal),

                TextColumn::make('bulan')
                    ->label('Periode')
                    ->badge()
                    ->color('info')
                    ->formatStateUsing(fn (string|int|null $state): string => PeriodeHelper::formatPeriodLabel($state)),

                TextColumn::make('created_at')
                    ->label('Diunggah')
                    ->since()
                    ->color('gray'),
            ])
            ->recordActions([
                Action::make('preview')
                    ->label('PDF')
                    ->icon('heroicon-o-document-text')
                    ->color('primary')
                    ->url(function (CkpKipapp $record): ?string {
                        if (! $record->nama_file) {
                            return null;
                        }

                        $slugName = Str::slug(($record->user?->name ?? 'pegawai') . '-' . $record->bulan . '-' . $record->tahun);

                        return route('file.preview', ['path' => $record->nama_file]) . '?name=' . urlencode($slugName . '.pdf');
                    }, shouldOpenInNewTab: true)
                    ->visible(fn (CkpKipapp $record): bool => filled($record->nama_file)),
            ])
            ->headerActions([
                Action::make('all_ckp')
                    ->label('Lihat Semua')
                    ->icon('heroicon-m-arrow-right')
                    ->color('gray')
                    ->size('sm')
                    ->url(CkpKipappResource::getUrl('index')),
            ])
            ->paginated(false)
            ->emptyStateHeading('Belum ada dokumen CKP')
            ->emptyStateDescription("Belum ada dokumen CKP KIPAPP yang diunggah untuk tahun {$tahun}.")
            ->emptyStateIcon('heroicon-o-document-text');
    }
}
