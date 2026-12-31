<?php

namespace App\Filament\Resources\CkpKipapps;

use App\Filament\Resources\CkpKipapps\Pages\CreateCkpKipapp;
use App\Filament\Resources\CkpKipapps\Pages\EditCkpKipapp;
use App\Filament\Resources\CkpKipapps\Pages\ListCkpKipapps;
use App\Filament\Resources\CkpKipapps\Schemas\CkpKipappForm;
use App\Filament\Resources\CkpKipapps\Tables\CkpKipappsTable;
use App\Models\CkpKipapp;
use BackedEnum;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Joaopaulolndev\FilamentPdfViewer\Infolists\Components\PdfViewerEntry;
use UnitEnum;

class CkpKipappResource extends Resource
{
    protected static ?string $model = CkpKipapp::class;

    protected static ?string $modelLabel = 'Dokumen CKP KIPAPP';

    protected static ?string $pluralModelLabel = 'Dokumen CKP KIPAPP';

    protected static string|UnitEnum|null $navigationGroup = 'CKP & KIPAPP';

    protected static ?string $navigationLabel = 'Dokumen CKP KIPAPP';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static ?int $navigationSort = 1;

    public static function form(Schema $schema): Schema
    {
        return CkpKipappForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return CkpKipappsTable::configure($table);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->schema([
                Section::make('Informasi Laporan CKP')
                    ->icon('heroicon-m-document-check')
                    ->columns(2)
                    ->schema([
                        TextEntry::make('user.name')
                            ->label('Nama Pegawai')
                            ->placeholder('-'),
                        TextEntry::make('bulan')
                            ->label('Periode')
                            ->badge()
                            ->color('info'),
                        TextEntry::make('tahun')
                            ->label('Tahun')
                            ->badge()
                            ->color('primary'),
                        TextEntry::make('keterangan')
                            ->label('Keterangan')
                            ->default('-')
                            ->columnSpanFull(),
                    ]),

                Section::make('Pratinjau Dokumen')
                    ->icon('heroicon-m-eye')
                    ->schema([
                        TextEntry::make('nama_file')
                            ->label('Buka File Langsung')
                            ->formatStateUsing(fn ($state): string => filled($state) ? 'Klik untuk Membuka PDF' : 'Belum ada file')
                            ->url(fn ($record): ?string => filled($record?->nama_file) ? route('file.preview', ['path' => $record->nama_file]) : null, true)
                            ->color(fn ($state): string => filled($state) ? 'primary' : 'gray')
                            ->icon('heroicon-m-arrow-top-right-on-square'),
                        PdfViewerEntry::make('nama_file_viewer')
                            ->label('Pratinjau PDF')
                            ->minHeight('65vh')
                            ->fileUrl(fn ($record): string => filled($record?->nama_file) ? route('file.preview', ['path' => $record->nama_file]) : '')
                            ->visible(fn ($record): bool => filled($record?->nama_file))
                            ->columnSpanFull(),
                    ]),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()->with('user');
        $user = auth()->user();

        if ($user?->hasAnyRole(['super_admin', 'ketua_tim', 'viewer'])) {
            return $query;
        }

        return $query->where('user_id', $user?->id ?? 0);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCkpKipapps::route('/'),
            'create' => CreateCkpKipapp::route('/create'),
            'edit' => EditCkpKipapp::route('/{record}/edit'),
        ];
    }
}
