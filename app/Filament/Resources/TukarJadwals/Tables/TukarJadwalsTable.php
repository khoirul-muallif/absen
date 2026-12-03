<?php

namespace App\Filament\Resources\TukarJadwals\Tables;

use App\Exceptions\TukarJadwalKonflikException;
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
use Filament\Tables\Filters\Filter;
use Illuminate\Database\Eloquent\Builder;
use Filament\Actions\BulkAction;
use Illuminate\Database\Eloquent\Collection;

class TukarJadwalsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('karyawanPengaju.nama')
                    ->label('Pengaju')
                    ->searchable()
                    ->sortable()
                    ->description(fn ($record) => $record->tanggal_asal?->format('d M Y')
                        . ' · ' . ($record->shiftAsal?->nama_shift ?? 'libur')),

                TextColumn::make('mode')
                    ->label('Jenis')
                    ->state(fn ($record) => $record->isPindahSendiri() ? 'Pindah' : 'Tukar')
                    ->badge()
                    ->color(fn ($record) => $record->isPindahSendiri() ? 'info' : 'gray'),

                TextColumn::make('tujuan')
                    ->label('Tujuan')
                    ->state(fn ($record) => $record->isPindahSendiri()
                        ? $record->tanggal_baru?->format('d M Y')
                        : $record->karyawanTujuan?->nama)
                    ->description(fn ($record) => $record->isPindahSendiri()
                        ? null
                        : $record->tanggal_tujuan?->format('d M Y')
                            . ' · ' . ($record->shiftTujuan?->nama_shift ?? 'libur')),

                TextColumn::make('status')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'menunggu_rekan' => 'Menunggu Rekan',
                        'menunggu_admin' => 'Menunggu Admin',
                        'ditolak_rekan' => 'Ditolak Rekan',
                        'approved' => 'Approved',
                        'rejected' => 'Rejected',
                        default => $state,
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'menunggu_rekan' => 'warning',
                        'menunggu_admin' => 'info',
                        'ditolak_rekan' => 'danger',
                        'approved' => 'success',
                        'rejected' => 'danger',
                        default => 'gray',
                    }),

                TextColumn::make('tenggat')
                    ->label('Tenggat')
                    ->badge()
                    // Pengajuan lewat tenggat tidak lagi terhitung di badge
                    // menu (2 Des 2026), jadi tanpa penanda di sini dia
                    // benar-benar tidak terlihat di mana pun.
                    //
                    // BUKAN isPending(): method itu cuma menunggu_admin,
                    // sementara yang macet justru paling sering menunggu_rekan.
                    ->state(function ($record): ?string {
                        if (! in_array($record->status, ['menunggu_rekan', 'menunggu_admin'], true)) {
                            return null;
                        }

                        if ($record->lewatTenggat()) {
                            return 'Lewat tenggat';
                        }

                        $sisa = today()->diffInDays($record->tanggalTerdekat(), false) - 1;

                        return $sisa <= 2 ? "Sisa {$sisa} hari" : null;
                    })
                    ->color(fn (?string $state): string => $state === 'Lewat tenggat' ? 'danger' : 'warning')
                    ->placeholder('-')
                    ->tooltip(fn ($record): ?string => $record->lewatTenggat()
                        && in_array($record->status, ['menunggu_rekan', 'menunggu_admin'], true)
                        ? 'Tanggalnya sudah tiba atau lewat. Approve akan ditolak — batalkan saja lewat menu.'
                        : null),

                // Tiga kolom berikut disembunyikan default (3 Des 2026): tabel
                // ini menuntut scroll horizontal di layar biasa, dan ketiganya
                // bukan yang dibaca sehari-hari. Alasan sudah ada di tooltip
                // dan halaman View.
                TextColumn::make('alasan')
                    ->limit(40)
                    ->tooltip(fn ($record) => $record->alasan)
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('approver.name')
                    ->label('Disetujui oleh')
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),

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
                        'menunggu_rekan' => 'Menunggu Rekan',
                        'menunggu_admin' => 'Menunggu Admin',
                        'ditolak_rekan' => 'Ditolak Rekan',
                        'approved' => 'Approved',
                        'rejected' => 'Rejected',
                    ]),
                Filter::make('lewat_tenggat')
                    ->label('Lewat tenggat')
                    ->toggle()
                    ->query(fn (Builder $query) => $query->lewatTenggat())
                    ->indicator('Lewat tenggat'),
            ])
            ->recordActions([
                ActionGroup::make([
                    ViewAction::make(),
                    EditAction::make()
                        ->visible(fn ($record) => $record->isPending()),
                    Action::make('approve')
                        ->label(fn ($record) => $record->isPindahSendiri() ? 'Setujui & Pindahkan' : 'Setujui & Tukar')
                        ->icon('heroicon-o-check')
                        ->color('success')
                        ->visible(fn ($record) => $record->isPending())
                        ->requiresConfirmation()
                        ->modalDescription(function ($record) {
                            $dasar = $record->isPindahSendiri()
                                ? 'Jadwal akan langsung dipindah ke tanggal baru setelah disetujui.'
                                : 'Jadwal kedua karyawan akan langsung tertukar setelah disetujui.';

                            $libur = $record->ringkasanLiburNasionalTerdampak();

                            return $libur
                                ? $dasar . ' ⚠️ Perhatikan: ' . $libur
                                    . '. Hari libur nasional itu akan hilang dari jadwalnya.'
                                : $dasar;
                        })
                        ->action(function ($record) {
                            try {
                                $record->approveAndSwap(auth()->user());

                                Notification::make()
                                    ->title('Tukar jadwal disetujui')
                                    ->success()
                                    ->send();
                            } catch (TukarJadwalKonflikException $e) {
                                Notification::make()
                                    ->title('Gagal menyetujui pengajuan')
                                    ->body($e->getMessage())
                                    ->danger()
                                    ->send();
                            }
                        }),
                    Action::make('approvePaksa')
                        ->label('Setujui tanpa respon rekan')
                        ->icon('heroicon-o-bolt')
                        ->color('warning')
                        ->visible(fn ($record) => $record->butuhResponRekan())
                        ->requiresConfirmation()
                        ->modalHeading('Setujui tanpa menunggu respon rekan?')
                        ->modalDescription(function ($record) {
                            $dasar = 'Jadwal kedua karyawan akan langsung tertukar, TANPA '
                                . ($record->karyawanTujuan?->nama ?? 'rekan tujuan')
                                . ' menyetujui di aplikasi. Pakai ini hanya kalau kesepakatannya '
                                . 'sudah dipastikan di luar sistem. Keduanya tetap dapat notifikasi.';

                            $libur = $record->ringkasanLiburNasionalTerdampak();

                            return $libur
                                ? $dasar . ' ⚠️ Perhatikan: ' . $libur
                                    . '. Hari libur nasional itu akan hilang dari jadwalnya.'
                                : $dasar;
                        })
                        ->modalSubmitActionLabel('Ya, setujui')
                        ->schema([
                            Textarea::make('catatan')
                                ->label('Dasar persetujuan')
                                ->required()
                                ->helperText('Mis. "kedua pihak konfirmasi lewat WhatsApp 2 Des" — disimpan di catatan approval sebagai bukti.'),
                        ])
                        ->action(function ($record, array $data) {
                            try {
                                $record->approvePaksa(auth()->user(), $data['catatan']);

                                Notification::make()
                                    ->title('Tukar jadwal disetujui tanpa respon rekan')
                                    ->body('Tercatat di catatan approval. Kedua karyawan sudah dapat notifikasi.')
                                    ->success()
                                    ->send();
                            } catch (TukarJadwalKonflikException $e) {
                                Notification::make()
                                    ->title('Gagal menyetujui pengajuan')
                                    ->body($e->getMessage())
                                    ->danger()
                                    ->send();
                            }
                        }),
                    Action::make('batalkanMenungguRekan')
                        ->label('Batalkan (rekan tidak respons)')
                        ->icon('heroicon-o-no-symbol')
                        ->color('danger')
                        ->visible(fn ($record) => $record->butuhResponRekan())
                        ->requiresConfirmation()
                        ->modalDescription('Pengajuan ini macet menunggu respon rekan tujuan. Membatalkannya akan menandainya sebagai rejected — jadwal kedua karyawan tidak berubah sama sekali (tidak ada yang perlu dikembalikan).')
                        ->schema([
                            Textarea::make('catatan')
                                ->label('Alasan pembatalan')
                                ->required()
                                ->helperText('Mis. "rekan sedang cuti panjang" atau "sudah ditanya langsung, tidak jadi tukar".'),
                        ])
                        ->action(function ($record, array $data) {
                            $record->batalkanOlehAdmin(auth()->user(), $data['catatan']);

                            Notification::make()
                                ->title('Pengajuan dibatalkan')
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
                                ->title('Tukar jadwal ditolak')
                                ->success()
                                ->send();
                        }),
                ]),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                    BulkAction::make('batalkanLewatTenggat')
                        ->label('Batalkan yang lewat tenggat')
                        ->icon('heroicon-o-clock')
                        ->color('danger')
                        ->requiresConfirmation()
                        ->modalHeading('Batalkan pengajuan yang lewat tenggat?')
                        ->modalDescription('Hanya baris terpilih yang masih pending DAN tanggalnya sudah lewat yang dibatalkan. Jadwal tidak berubah sama sekali — menunggu_rekan murni status, tidak ada yang perlu dikembalikan.')
                        ->schema([
                            Textarea::make('catatan')
                                ->label('Alasan pembatalan')
                                ->default('Tanggal pengajuan sudah terlewat tanpa respon rekan.')
                                ->required(),
                        ])
                        ->action(function (Collection $records, array $data) {
                            $dibatalkan = 0;
                            $dilewati = 0;

                            foreach ($records as $record) {
                                // Yang belum lewat tenggat TIDAK disentuh walau
                                // ikut tercentang — admin mungkin memilih semua
                                // baris di halaman tanpa memeriksa satu per satu.
                                if (! $record->butuhResponRekan() || ! $record->lewatTenggat()) {
                                    $dilewati++;

                                    continue;
                                }

                                $record->batalkanOlehAdmin(auth()->user(), $data['catatan']);
                                $dibatalkan++;
                            }

                            Notification::make()
                                ->title("{$dibatalkan} pengajuan dibatalkan")
                                ->body($dilewati > 0
                                    ? "{$dilewati} baris dilewati karena belum lewat tenggat atau bukan menunggu rekan."
                                    : null)
                                ->color($dibatalkan > 0 ? 'success' : 'warning')
                                ->send();
                        }),
                ]),
            ]);
    }
}
