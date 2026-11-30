<?php

namespace App\Filament\Resources\JenisCutis\Schemas;

use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;
use App\Models\JenisCuti;
use Filament\Forms\Components\Select;

class JenisCutiForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('nama')
                    ->required()
                    ->unique(ignoreRecord: true)
                    ->placeholder('Contoh: Cuti Tahunan, Cuti Sakit, Cuti Melahirkan'),
                TextInput::make('default_kuota')
                    ->label('Default kuota (hari)')
                    ->required()
                    ->numeric()
                    ->default(12)
                    ->helperText('Jumlah hari kuota PER PERIODE (lihat Periode kuota di bawah), diberikan otomatis ke karyawan.'),
                Select::make('periode_kuota')
                    ->label('Periode kuota')
                    ->options([
                        JenisCuti::PERIODE_TAHUNAN => 'Tahunan (reset tiap 1 Januari)',
                        JenisCuti::PERIODE_SEMESTERAN => 'Semesteran (reset tiap 1 Januari & 1 Juli)',
                    ])
                    ->default(JenisCuti::PERIODE_TAHUNAN)
                    ->required()
                    ->native(false)
                    // Mengubahnya setelah ada baris kuota membuat baris lama
                    // yatim: semesterDari() mulai mengembalikan nilai berbeda,
                    // dan `terpakai` yang sudah tercatat berhenti terhitung.
                    ->disabled(fn (?JenisCuti $record): bool => $record?->kuotaCutis()->exists() ?? false)
                    ->helperText(fn (?JenisCuti $record): string => $record?->kuotaCutis()->exists()
                        ? 'Tidak bisa diubah: sudah ada kuota karyawan yang tercatat memakai periode ini.'
                        : 'Menentukan kapan kuota di-reset. "Default kuota" di atas berlaku PER PERIODE — semesteran dengan default 6 berarti 6 hari tiap semester.')
                    ->default(true)
                    ->required(),
                Toggle::make('potong_kuota')
                    ->label('Memotong kuota')
                    ->helperText('Aktif jika pengajuan jenis ini mengurangi sisa kuota karyawan')
                    ->default(true)
                    ->required(),
                Toggle::make('perlu_lampiran')
                    ->label('Wajib lampiran')
                    ->helperText('Aktif jika pengajuan jenis ini wajib menyertakan surat/dokumen pendukung')
                    ->required(),
                Toggle::make('is_active')
                    ->label('Aktif')
                    ->helperText('Nonaktifkan untuk menyembunyikan dari pilihan tanpa menghapus datanya')
                    ->default(true)
                    ->required(),
            ]);
    }
}
