<?php

namespace App\Filament\Resources\Users\Tables;

use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;
use Spatie\Permission\Models\Role;

class UsersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label('Nama')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('email')
                    ->label('Email')
                    ->searchable(),
                ToggleColumn::make('is_active')
                    ->label('Aktif')
                    ->disabled(fn ($record): bool => $record->id === auth()->id()),
                TextColumn::make('roles.name')
                    ->label('Peran')
                    ->badge()
                    ->searchable(),
                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                TernaryFilter::make('is_active')
                    ->label('Status Akun')
                    ->placeholder('Semua')
                    ->trueLabel('Aktif')
                    ->falseLabel('Pensiun / Nonaktif')
                    ->default(true),
                SelectFilter::make('roles')
                    ->label('Peran')
                    ->relationship('roles', 'name')
                    ->multiple()
                    ->preload(),
            ])
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                    BulkAction::make('assign_roles')
                        ->label('Assign Role Massal')
                        ->icon('heroicon-o-users')
                        ->visible(fn (): bool => auth()->user()?->hasRole('super_admin') ?? false)
                        ->form([
                            Select::make('role_ids')
                                ->label('Pilih Role')
                                ->multiple()
                                ->options(fn (): array => Role::pluck('name', 'id')->toArray())
                                ->required(),
                        ])
                        ->action(function (Collection $records, array $data): void {
                            $roles = Role::whereIn('id', $data['role_ids'])->pluck('name')->toArray();
                            foreach ($records as $record) {
                                $record->assignRole($roles);
                            }
                        })
                        ->deselectRecordsAfterCompletion(),
                ]),
            ]);
    }
}
