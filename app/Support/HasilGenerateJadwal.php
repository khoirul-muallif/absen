<?php

namespace App\Support;

use App\Models\Karyawan;
use App\Models\KaryawanShift;

/**
 * Hasil satu kali jalan generator jadwal, sebagai DATA — bukan kalimat.
 *
 * Alasannya sama dengan RencanaAssignment (fase 83): satu kelas dipakai dua
 * pemanggil supaya keduanya tidak bisa berbeda pendapat. Command merakit
 * teks terminal dari angka di sini, panel Filament merakit kalimatnya
 * sendiri. Sebelum ini panel menampilkan Artisan::output() mentah, jadi
 * teks CLI dan teks admin terpaksa jadi satu benda.
 *
 * Anomali disimpan sebagai model, bukan string peringatan — supaya panel
 * bisa menampilkannya sebagai daftar nama yang bisa ditindaklanjuti.
 */
class HasilGenerateJadwal
{
    public array $stat = [];

    /** @var array<int, Karyawan> Tipe ROTASI tapi punya KaryawanShift periode. */
    public array $karyawanRotasiSalahAssign = [];

    /** @var array<int, KaryawanShift> Assignment tanpa baris shift (data rusak). */
    public array $assignmentRusak = [];

    /** Rotasi: tidak ada assignment pola aktif sama sekali di bulan itu. */
    public bool $tidakAdaAssignment = false;

    public function __construct(array $kunciStat = [])
    {
        $this->stat = array_fill_keys($kunciStat, 0);
    }

    public function tambah(string $kunci, int $jumlah = 1): void
    {
        $this->stat[$kunci] = ($this->stat[$kunci] ?? 0) + $jumlah;
    }

    public function get(string $kunci): int
    {
        return $this->stat[$kunci] ?? 0;
    }

    public function adaAnomali(): bool
    {
        return $this->karyawanRotasiSalahAssign !== [] || $this->assignmentRusak !== [];
    }

    public function adaPerubahan(): bool
    {
        foreach (['dibuat_reguler', 'dibuat_libur_mingguan', 'dibuat_libur_nasional', 'dibuat', 'diperbarui'] as $kunci) {
            if ($this->get($kunci) > 0) {
                return true;
            }
        }

        return false;
    }
}
