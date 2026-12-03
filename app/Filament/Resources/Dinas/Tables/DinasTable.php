<?php

namespace App\Filament\Resources\Dinas\Tables;

use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class DinasTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('karyawan.nama')
                    ->label('Karyawan')
                    ->searchable()
                    ->sortable()
                    ->description(fn ($record) => $record->tanggal_mulai?->format('d M Y')
                        . ' s/d ' . $record->tanggal_selesai?->format('d M Y')),

                TextColumn::make('tujuan')
                    ->searchable()
                    // Keperluan pindah ke deskripsi: dua kolom teks panjang
                    // berdampingan yang sama-sama wrap() membuat baris
                    // setinggi tiga baris teks (3 Des 2026).
                    ->description(fn ($record) => str($record->keperluan)->limit(50)),

                TextColumn::make('status')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'pending' => 'warning',
                        'approved' => 'success',
                        'rejected' => 'danger',
                        default => 'gray',
                    }),

                TextColumn::make('approver.name')
                    ->label('Disetujui oleh')
                    ->placeholder('-')
                    ->description(fn ($record) => $record->approved_at?->format('d M Y H:i'))
                    ->toggleable(),

                TextColumn::make('created_at')
                    ->label('Diajukan')
                    ->dateTime('d M Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('status')
                    ->options([
                        'pending' => 'Pending',
                        'approved' => 'Approved',
                        'rejected' => 'Rejected',
                    ]),
            ])
            ->recordActions([
                ActionGroup::make([
                    ViewAction::make(),
                    EditAction::make()
                        ->visible(fn ($record) => $record->isPending()),
                    Action::make('approve')
                        ->label('Setujui')
                        ->icon('heroicon-o-check')
                        ->color('success')
                        ->visible(fn ($record) => $record->isPending())
                        ->requiresConfirmation()
                        ->action(function ($record) {
                            $record->approve(auth()->user());

                            Notification::make()
                                ->title('Dinas disetujui')
                                ->success()
                                ->send();
                        }),
                    Action::make('reject')
                        ->label('Tolak')
                        ->icon('heroicon-o-x-mark')
                        ->color('danger')
                        ->visible(fn ($record) => $record->isPending())
                        ->requiresConfirmation()
                        ->schema([
                            Textarea::make('catatan_approval')
                                ->label('Alasan penolakan')
                                ->required(),
                        ])
                        ->action(function ($record, array $data) {
                            $record->reject(auth()->user(), $data['catatan_approval']);

                            Notification::make()
                                ->title('Dinas ditolak')
                                ->success()
                                ->send();
                        }),
                ]),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
