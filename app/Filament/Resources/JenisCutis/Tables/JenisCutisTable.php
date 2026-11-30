<?php

namespace App\Filament\Resources\JenisCutis\Tables;

use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use App\Models\JenisCuti;
use Filament\Tables\Filters\SelectFilter;

class JenisCutisTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('nama')
                    ->searchable()
                    ->sortable()
                    ->weight('medium'),
                TextColumn::make('default_kuota')
                    ->label('Default kuota')
                    ->numeric()
                    ->suffix(' hari')
                    ->sortable(),
                TextColumn::make('periode_kuota')
                    ->label('Periode')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => $state === JenisCuti::PERIODE_SEMESTERAN ? 'Semesteran' : 'Tahunan')
                    ->color(fn (string $state): string => $state === JenisCuti::PERIODE_SEMESTERAN ? 'warning' : 'gray'),
                IconColumn::make('potong_kuota')
                    ->label('Potong kuota')
                    ->boolean(),
                IconColumn::make('perlu_lampiran')
                    ->label('Wajib lampiran')
                    ->boolean(),
                IconColumn::make('is_active')
                    ->label('Aktif')
                    ->boolean(),
                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('nama')
            ->filters([
                TernaryFilter::make('is_active')
                    ->label('Status aktif'),
                SelectFilter::make('periode_kuota')
                    ->label('Periode kuota')
                    ->options([
                        JenisCuti::PERIODE_TAHUNAN => 'Tahunan',
                        JenisCuti::PERIODE_SEMESTERAN => 'Semesteran',
                    ]),
            ])
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
