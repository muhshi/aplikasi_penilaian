<?php

namespace App\Filament\Pages;

use App\Filament\Pages\MonitoringCkpKipapp;
use App\Filament\Resources\CkpKipapps\CkpKipappResource;
use App\Filament\Resources\NilaiPegawais\NilaiPegawaiResource;
use App\Support\PeriodeHelper;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Pages\Dashboard\Concerns\HasFiltersForm;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;

class Dashboard extends BaseDashboard
{
    use HasFiltersForm;

    protected function getHeaderActions(): array
    {
        $user = auth()->user();

        return array_values(array_filter([
            Action::make('upload_ckp')
                ->label('Upload CKP')
                ->icon('heroicon-o-arrow-up-tray')
                ->color('primary')
                ->url(fn (): string => CkpKipappResource::getUrl('create'))
                ->visible(fn (): bool => $user?->can('Create:CkpKipapp') ?? false),

            Action::make('monitoring_ckp')
                ->label('Monitoring CKP')
                ->icon('heroicon-o-chart-bar-square')
                ->color('gray')
                ->url(fn (): string => MonitoringCkpKipapp::getUrl())
                ->visible(fn (): bool => $user?->hasAnyRole(['super_admin', 'ketua_tim', 'viewer']) ?? false),

            Action::make('input_cepat_nilai')
                ->label('Input Cepat Nilai')
                ->icon('heroicon-o-table-cells')
                ->color('info')
                ->url(fn (): ?string => NilaiPegawaiResource::hasPage('input-cepat')
                    ? NilaiPegawaiResource::getUrl('input-cepat')
                    : null)
                ->visible(fn (): bool => $user?->hasAnyRole(['super_admin', 'ketua_tim']) ?? false),
        ]));
    }

    public function filtersForm(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->schema([
                Grid::make(['default' => 1, 'sm' => 2])
                    ->columnSpanFull()
                    ->schema([
                        Select::make('tahun')
                            ->label('Tahun')
                            ->options(fn (): array => PeriodeHelper::availableYears())
                            ->default(fn (): int => PeriodeHelper::activeYear())
                            ->searchable()
                            ->live()
                            ->afterStateUpdated(fn (Set $set, $state) => $set(
                                'bulan',
                                $state ? PeriodeHelper::defaultPeriodForYear((int) $state, excludeAnnual: true) : null
                            )),

                        Select::make('bulan')
                            ->label('Periode')
                            ->options(function (Get $get): array {
                                $tahun = (int) ($get('tahun') ?: PeriodeHelper::activeYear());

                                return PeriodeHelper::periodOptionsForYear($tahun, excludeAnnual: true);
                            })
                            ->default(function (Get $get): string {
                                $tahun = (int) ($get('tahun') ?: PeriodeHelper::activeYear());

                                return PeriodeHelper::defaultPeriodForYear($tahun, excludeAnnual: true);
                            })
                            ->searchable()
                            ->live(),
                    ]),
            ]);
    }
}
