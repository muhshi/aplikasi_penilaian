<?php

namespace App\Filament\Widgets;

use App\Models\User;
use App\Support\PeriodeHelper;
use BezhanSalleh\FilamentShield\Traits\HasWidgetShield;
use Filament\Actions\Action;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\TableWidget as BaseWidget;

class MonitoringPending extends BaseWidget
{
    use HasWidgetShield;
    use InteractsWithPageFilters;

    protected static ?int $sort = 4;

    protected int|string|array $columnSpan = 'full';

    public function table(Table $table): Table
    {
        $tahun = (int) ($this->pageFilters['tahun'] ?? PeriodeHelper::activeYear());
        $bulan = $this->pageFilters['bulan'] ?? null;

        if ($bulan === null || $bulan === '') {
            $bulan = PeriodeHelper::defaultPeriodForYear($tahun, excludeAnnual: true);
        }

        $namaBulan = PeriodeHelper::formatPeriodLabel($bulan);
        $aliases = PeriodeHelper::monthAliases($bulan);

        return $table
            ->query(
                User::query()
                    ->where('is_active', true)
                    ->whereHas('pegawai')
                    ->whereDoesntHave('ckpKipapps', function ($query) use ($aliases, $tahun) {
                        $query->whereIn('bulan', $aliases)->where('tahun', $tahun);
                    })
                    ->with('pegawai')
                    ->withExists([
                        'ckpKipapps as has_ckp' => fn ($q) => $q->whereIn('bulan', $aliases)->where('tahun', $tahun),
                        'nilaiPegawais as has_nilai' => fn ($q) => $q->whereIn('bulan', $aliases)->where('tahun', $tahun),
                    ])
                    ->orderBy('name')
            )
            ->heading('Pegawai Belum Melengkapi CKP')
            ->description("Daftar pegawai aktif yang belum mengunggah dokumen CKP periode {$namaBulan} {$tahun}.")
            ->columns([
                TextColumn::make('name')
                    ->label('Nama Pegawai')
                    ->searchable()
                    ->weight('medium'),

                IconColumn::make('has_ckp')
                    ->label('Dokumen CKP')
                    ->boolean()
                    ->trueIcon('heroicon-o-check-circle')
                    ->falseIcon('heroicon-o-x-circle')
                    ->trueColor('success')
                    ->falseColor('danger')
                    ->alignCenter(),

                IconColumn::make('has_nilai')
                    ->label('Nilai Pegawai')
                    ->boolean()
                    ->trueIcon('heroicon-o-check-circle')
                    ->falseIcon('heroicon-o-x-circle')
                    ->trueColor('success')
                    ->falseColor('danger')
                    ->alignCenter(),

                TextColumn::make('pegawai.jabatan')
                    ->label('Jabatan')
                    ->badge()
                    ->color('gray'),
            ])
            ->recordActions([
                Action::make('remind')
                    ->label('Ingatkan')
                    ->icon('heroicon-m-chat-bubble-left-ellipsis')
                    ->color('warning')
                    ->url(function (User $record) use ($namaBulan, $tahun): ?string {
                        $phone = PeriodeHelper::normalizeWhatsappPhone($record->pegawai?->no_hp);

                        if ($phone === null) {
                            return null;
                        }

                        $message = "Halo {$record->name}, mengingatkan untuk melengkapi dokumen CKP periode {$namaBulan} {$tahun}. Terima kasih.";

                        return 'https://wa.me/' . $phone . '?text=' . urlencode($message);
                    }, shouldOpenInNewTab: true)
                    ->visible(fn (User $record): bool => PeriodeHelper::normalizeWhatsappPhone($record->pegawai?->no_hp) !== null),
            ])
            ->emptyStateHeading('Semua pegawai aktif sudah lengkap')
            ->emptyStateDescription("Seluruh pegawai aktif telah mengunggah dokumen CKP pada periode {$namaBulan} {$tahun}.")
            ->emptyStateIcon('heroicon-o-check-circle');
    }
}
