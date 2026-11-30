<?php

namespace App\Support;

use App\Models\JenisCuti;
use App\Models\Karyawan;
use App\Models\KuotaCuti;
use App\Support\HasilPemberianKuota;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Pemberian kuota cuti berbasis masa kerja.
 *
 * Sebelum ini tidak ada mekanisme pemberian kuota sama sekali: baris
 * kuota_cutis HANYA lahir dari KuotaCuti::pastikanUntuk() saat approve
 * pertama, dengan default_kuota penuh tanpa melihat tanggal_bergabung.
 *
 * Aturan RS (27 Nov 2026):
 * - Patokan BULAN, bukan tanggal. Masuk 15 Mar 2026 -> berhak 1 Mar 2027.
 * - Kuota mengalir 1 hari per bulan yang dilalui dalam periode itu.
 * - Sisa semester 1 HANGUS, tidak mengalir ke semester 2. Tidak butuh kode:
 *   baris di-key per (tahun, semester) dan tidak ada yang membaca sisa
 *   periode sebelumnya. Yang perlu dilakukan justru TIDAK menambahkan
 *   carry-over.
 * - Kontrak/magang tidak dibedakan, jadi status_pegawai tidak disaring.
 *
 * Idempoten: insertOrIgnore, dan baris yang sudah ada tidak pernah ditimpa.
 * Itu disengaja — admin boleh menimpa kuota lewat form, dan menjalankan
 * ulang generator tidak boleh membatalkan keputusannya.
 */
class PemberiKuotaCuti
{
    public static function untuk(int $tahun, ?int $semester = null, bool $dryRun = false): HasilPemberianKuota
    {
        $hasil = new HasilPemberianKuota();

        $jenisBerkuota = JenisCuti::where('is_active', true)
            ->where('potong_kuota', true)
            ->get();

        if ($jenisBerkuota->isEmpty()) {
            return $hasil;
        }

        $karyawans = Karyawan::where('is_active', true)->get();

        foreach ($karyawans as $karyawan) {
            if (! $karyawan->tanggal_bergabung) {
                $hasil->tanpaTanggalBergabung[] = $karyawan;
                continue;
            }

            foreach ($jenisBerkuota as $jenis) {
                foreach (self::periodeUntuk($jenis, $semester) as $sem) {
                    $kuota = self::hitungKuota($karyawan->tanggal_bergabung, $tahun, $sem, $jenis->default_kuota);

                    if ($kuota === 0) {
                        // TIDAK dibuat, bukan dibuat berisi nol. Bedanya jadi
                        // dasar pesan ke karyawan: baris berkuota 0 berarti
                        // "berhak tapi habis", ketiadaan baris berarti
                        // "belum berhak".
                        $hasil->belumBerhak++;
                        continue;
                    }

                    if (KuotaCuti::untuk($karyawan->id, $jenis->id, $tahun, $sem) !== null) {
                        $hasil->sudahAda++;
                        continue;
                    }

                    if (! $dryRun) {
                        DB::table('kuota_cutis')->insertOrIgnore([
                            'karyawan_id'   => $karyawan->id,
                            'jenis_cuti_id' => $jenis->id,
                            'tahun'         => $tahun,
                            'semester'      => $sem,
                            'kuota'         => $kuota,
                            'terpakai'      => 0,
                        ]);
                    }

                    $hasil->dibuat++;
                    $hasil->totalHari += $kuota;
                }
            }
        }

        return $hasil;
    }

    /** @return array<int> semester yang berlaku untuk jenis ini */
    protected static function periodeUntuk(JenisCuti $jenis, ?int $semester): array
    {
        if ($jenis->periode_kuota !== JenisCuti::PERIODE_SEMESTERAN) {
            return [0];
        }

        return $semester !== null ? [$semester] : [1, 2];
    }

    /**
     * Jumlah bulan dalam periode ini yang sudah berada pada atau sesudah
     * bulan berhak, dibatasi plafon jenisnya.
     *
     * Bulan berhak = bulan yang sama dengan bulan bergabung, setahun
     * sesudahnya. Tanggalnya diabaikan: masuk 15 Maret dan 1 Maret
     * sama-sama berhak mulai 1 Maret tahun berikutnya.
     */
    public static function hitungKuota(Carbon $tanggalBergabung, int $tahun, int $semester, int $plafon): int
    {
        $tahunBerhak = $tanggalBergabung->year + 1;

        if ($tahun < $tahunBerhak) {
            return 0;
        }

        [$bulanAwal, $bulanAkhir] = match ($semester) {
            1 => [1, 6],
            2 => [7, 12],
            default => [1, 12],
        };

        // Tahun-tahun sesudah tahun berhak: periode penuh.
        $bulanMulaiBerhak = $tahun > $tahunBerhak ? 1 : $tanggalBergabung->month;

        if ($bulanMulaiBerhak > $bulanAkhir) {
            return 0;
        }

        $bulanTerhitung = $bulanAkhir - max($bulanMulaiBerhak, $bulanAwal) + 1;

        return min($bulanTerhitung, $plafon);
    }
}
