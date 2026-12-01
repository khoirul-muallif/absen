<?php

namespace App\Filament\Resources\KuotaCutis\Schemas;

use App\Models\JenisCuti;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;

class KuotaCutiForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('karyawan_id')
                    ->relationship('karyawan', 'nama')
                    ->searchable()
                    ->preload()
                    ->live()
                    ->required(),

                Select::make('jenis_cuti_id')
                    ->relationship('jenisCuti', 'nama')
                    ->searchable()
                    ->preload()
                    ->live()
                    ->required()
                    ->afterStateUpdated(function ($state, Set $set) {
                        $jenis = $state ? JenisCuti::find($state) : null;

                        $set('kuota', $jenis?->default_kuota ?? 0);

                        // Jenis tahunan memakai sentinel 0; jenis semesteran
                        // harus dipilih admin. Direset tiap ganti jenis supaya
                        // nilai dari jenis sebelumnya tidak tertinggal.
                        $set('semester', $jenis?->periode_kuota === JenisCuti::PERIODE_SEMESTERAN ? null : 0);
                    }),

                // Semester 0 adalah sentinel internal ("tidak semesteran"),
                // bukan pilihan yang bermakna bagi admin — jadi tidak
                // ditampilkan sebagai opsi. Untuk jenis tahunan field ini
                // disembunyikan dan nilainya dipaksa 0.
                //
                // Ini WAJIB ada sejak fallback dicabut (fase 100): baris
                // semester 0 untuk jenis semesteran tidak akan pernah
                // ditemukan afterApprove(), karena semesterDari()
                // mengembalikan 1 atau 2. Admin memberi kuota, approve tetap
                // ditolak, tanpa petunjuk kenapa.
                Select::make('semester')
                    ->label('Semester')
                    ->options([1 => 'Semester 1 (Jan–Jun)', 2 => 'Semester 2 (Jul–Des)'])
                    ->native(false)
                    ->live()
                    ->visible(fn (Get $get) => self::semesteran($get('jenis_cuti_id')))
                    ->required(fn (Get $get) => self::semesteran($get('jenis_cuti_id')))
                    ->dehydrateStateUsing(fn ($state) => $state ?? 0)
                    ->default(0)
                    ->helperText('Jenis cuti ini kuotanya di-reset tiap semester, jadi tiap periode punya barisnya sendiri.'),

                TextInput::make('tahun')
                    ->required()
                    ->numeric()
                    ->default(now()->year)
                    ->minValue(2020)
                    ->maxValue(2100)
                    ->live()
                    ->rule(function (Get $get, $record) {
                        return function (string $attribute, $value, \Closure $fail) use ($get, $record) {
                            $karyawanId = $get('karyawan_id');
                            $jenisCutiId = $get('jenis_cuti_id');

                            if (! $karyawanId || ! $jenisCutiId || ! $value) {
                                return;
                            }

                            // Unique-nya (karyawan, jenis, tahun, SEMESTER).
                            // Tanpa semester di sini, admin tidak bisa membuat
                            // baris semester 2 begitu semester 1 ada — dan
                            // pesannya menyuruh mengedit baris periode lain.
                            $semester = self::semesteran($jenisCutiId) ? ($get('semester') ?? 0) : 0;

                            $sudahAda = \App\Models\KuotaCuti::where('karyawan_id', $karyawanId)
                                ->where('jenis_cuti_id', $jenisCutiId)
                                ->where('tahun', $value)
                                ->where('semester', $semester)
                                ->when($record, fn ($q) => $q->where('id', '!=', $record->id))
                                ->exists();

                            if ($sudahAda) {
                                $fail($semester > 0
                                    ? "Kuota untuk karyawan, jenis cuti, tahun, dan semester {$semester} ini sudah ada. Edit data yang sudah ada, jangan buat duplikat."
                                    : 'Kuota untuk karyawan, jenis cuti, dan tahun ini sudah ada. Edit data yang sudah ada, jangan buat duplikat.');
                            }
                        };
                    }),

                TextInput::make('kuota')
                    ->required()
                    ->numeric()
                    ->helperText('Otomatis terisi dari default kuota jenis cuti, bisa diubah manual. Untuk jenis semesteran, angkanya berlaku PER SEMESTER.'),

                TextInput::make('terpakai')
                    ->required()
                    ->numeric()
                    ->default(0)
                    ->live(onBlur: true)
                    ->helperText(function (Get $get) {
                        $kuota = (int) ($get('kuota') ?? 0);
                        $terpakai = (int) ($get('terpakai') ?? 0);

                        if ($terpakai > $kuota) {
                            return "⚠ Melebihi kuota ({$kuota}) — sisa akan menjadi negatif.";
                        }

                        return 'Biasanya otomatis bertambah saat cuti disetujui, edit manual hanya untuk koreksi.';
                    }),
            ]);
    }

    protected static function semesteran(?int $jenisCutiId): bool
    {
        return $jenisCutiId
            && JenisCuti::find($jenisCutiId)?->periode_kuota === JenisCuti::PERIODE_SEMESTERAN;
    }
}
