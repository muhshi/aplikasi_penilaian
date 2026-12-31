<?php

namespace App\Filament\Pages;

use App\Support\PeriodeHelper;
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
