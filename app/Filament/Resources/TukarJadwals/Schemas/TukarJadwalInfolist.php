<?php

namespace App\Filament\Resources\TukarJadwals\Schemas;

use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Schema;

class TukarJadwalInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextEntry::make('karyawanPengaju.nama')
                    ->label('Pengaju'),
                TextEntry::make('tanggal_asal')
                    ->label('Tanggal jadwal semula')
                    ->date(),
                TextEntry::make('shiftAsal.nama_shift')
                    ->label('Shift semula'),
                TextEntry::make('mode')
                    ->label('Jenis Pengajuan')
                    ->state(fn ($record) => $record->isPindahSendiri() ? 'Pindah tanggal sendiri' : 'Tukar dengan rekan'),
                TextEntry::make('karyawanTujuan.nama')
                    ->label('Rekan tujuan')
                    ->visible(fn ($record) => ! $record->isPindahSendiri())
                    ->placeholder('-'),
                TextEntry::make('tanggal_tujuan')
                    ->label('Tanggal jadwal tujuan')
                    ->date()
                    ->visible(fn ($record) => ! $record->isPindahSendiri()),
                TextEntry::make('shiftTujuan.nama_shift')
                    ->label('Shift tujuan')
                    ->visible(fn ($record) => ! $record->isPindahSendiri()),
                TextEntry::make('tanggal_baru')
                    ->label('Pindah ke tanggal')
                    ->date()
                    ->visible(fn ($record) => $record->isPindahSendiri()),
                TextEntry::make('alasan')
                    ->columnSpanFull(),
                TextEntry::make('alasan')
                    ->columnSpanFull(),
                // Hanya tampil selama pengajuan masih bisa diproses:
                // sesudah approve baris liburnya sudah diserap/ditimpa,
                // jadi query-nya kosong dan kalimat ini akan berbohong
                // kalau tetap dipaksa muncul. Jejak pasca-approve ada di
                // `keterangan` baris jadwal (fase 96).
                TextEntry::make('libur_nasional_terdampak')
                    ->label('⚠️ Libur nasional yang terdampak')
                    ->state(fn ($record) => $record->ringkasanLiburNasionalTerdampak())
                    ->helperText('Hari libur nasional ini akan hilang dari jadwal karyawan yang bersangkutan kalau pengajuan disetujui.')
                    ->color('warning')
                    ->columnSpanFull()
                    ->visible(fn ($record) => $record->isPending()
                        && $record->ringkasanLiburNasionalTerdampak() !== null),
                TextEntry::make('status')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'menunggu_rekan' => 'warning',
                        'menunggu_admin' => 'info',
                        'ditolak_rekan' => 'danger',
                        'approved' => 'success',
                        'rejected' => 'danger',
                        default => 'gray',
                    }),
                TextEntry::make('approver.name')
                    ->label('Disetujui oleh')
                    ->placeholder('-'),
                TextEntry::make('approved_at')
                    ->dateTime()
                    ->placeholder('-'),
                TextEntry::make('catatan_approval')
                    ->placeholder('-')
                    ->columnSpanFull(),
                TextEntry::make('created_at')
                    ->dateTime(),
            ]);
    }
}
