<?php

namespace App\Filament\Resources\CkpKipapps\Schemas;

use App\Models\CkpKipapp;
use App\Models\User;
use App\Support\PeriodeHelper;
use Asmit\FilamentUpload\Forms\Components\AdvancedFileUpload;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;

/**
 * Form schema untuk input data CKP KIPAPP.
 */
class CkpKipappForm
{
    public static function configure(Schema $schema): Schema
    {
        $isSuperAdmin = (bool) auth()->user()?->hasRole('super_admin');

        return $schema
            ->components([
                ...($isSuperAdmin ? [] : [
                    Hidden::make('user_id')
                        ->default(fn () => auth()->id()),
                ]),

                Section::make('Detail Periode')
                    ->description('Pilih periode dan tahun laporan CKP')
                    ->icon('heroicon-o-calendar')
                    ->schema([
                        Grid::make(2)
                            ->schema([
                                ...($isSuperAdmin ? [
                                    Select::make('user_id')
                                        ->label('Pegawai')
                                        ->options(function (?CkpKipapp $record): array {
                                            return User::query()
                                                ->where(function ($query) use ($record): void {
                                                    $query->where('is_active', true)
                                                        ->whereHas('pegawai');

                                                    if ($record?->user_id) {
                                                        $query->orWhere('id', $record->user_id);
                                                    }
                                                })
                                                ->orderBy('name')
                                                ->pluck('name', 'id')
                                                ->toArray();
                                        })
                                        ->default(fn () => auth()->id())
                                        ->searchable()
                                        ->preload()
                                        ->required()
                                        ->columnSpanFull(),
                                ] : []),

                                Select::make('tahun')
                                    ->label('Tahun')
                                    ->options(fn (): array => PeriodeHelper::availableYears())
                                    ->default(fn (): int => PeriodeHelper::activeYear())
                                    ->required()
                                    ->live()
                                    ->afterStateUpdated(fn (Set $set) => $set('bulan', null)),

                                Select::make('bulan')
                                    ->label('Bulan / Periode')
                                    ->options(function (Get $get): array {
                                        $tahun = $get('tahun');

                                        if (! $tahun) {
                                            return [];
                                        }

                                        return PeriodeHelper::periodOptionsForYear((int) $tahun);
                                    })
                                    ->required()
                                    ->live(),

                                TextInput::make('keterangan')
                                    ->label('Keterangan / Jabatan (Opsional)')
                                    ->placeholder('Misal: CKP Jabatan Statistisi Ahli Pertama')
                                    ->maxLength(255)
                                    ->columnSpanFull(),
                            ]),
                    ])->collapsible(),

                Section::make('Dokumen CKP')
                    ->description('Unggah dan pratinjau dokumen hasil CKP Anda')
                    ->icon('heroicon-o-document-arrow-up')
                    ->schema([
                        AdvancedFileUpload::make('nama_file')
                            ->label('Dokumen CKP (PDF)')
                            ->disk('public')
                            ->directory('ckp-documents')
                            ->acceptedFileTypes(['application/pdf'])
                            ->maxSize(10240)
                            ->validationAttribute('Dokumen CKP')
                            ->pdfPreviewHeight(480)
                            ->pdfDisplayPage(1)
                            ->pdfToolbar(true)
                            ->pdfZoomLevel(100)
                            ->required(),
                    ])->collapsible(),
            ]);
    }
}
