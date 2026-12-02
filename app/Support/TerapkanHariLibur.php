<?php

namespace App\Support;

use App\Models\HariLibur;
use App\Models\Jadwal;
use App\Models\KaryawanPolaRotasi;
use Illuminate\Support\Facades\DB;

/**
 * Mengubah baris Jadwal di satu tanggal jadi libur nasional.
 *
 * KEPUTUSAN LAMA yang dipertahankan: menambah HariLibur TIDAK otomatis
 * menyentuh Jadwal yang sudah digenerate. Form dan halaman View sudah
 * memperingatkan admin soal itu sejak awal, dan admin yang memutuskan
 * kapan menerapkannya.
 *
 * Yang kurang selama ini ALATNYA. Peringatan itu menyuruh "jalankan ulang
 * generator jadwal" — untuk karyawan umum itu jalan buntu, karena
 * GenerateJadwalBulanan tidak punya --overwrite-generate dan melewati
 * semua baris yang sudah ada (terbukti 2 Des 2026: 992 dilewati, nol
 * berubah). Yang tersisa cuma mengubah baris satu per satu di menu Jadwal.
 *
 * Empat golongan TIDAK disentuh:
 * - baris yang sudah berjenis libur — tidak ada yang perlu diubah,
 *   termasuk libur mingguan yang kebetulan jatuh di tanggal itu.
 * - cuti dan dinas yang sudah disetujui. Barisnya bersumber 'generate'
 *   (disinkronkan Cuti::afterApprove), jadi lolos saringan manual dan
 *   harus disaring sendiri. Menimpanya menghapus cuti dari jadwal
 *   sementara KuotaCuti.terpakai sudah terlanjur dipotong.
 * - karyawan rotasi yang polanya berlaku_saat_libur_nasional = true —
 *   IGD dan ICU memang masuk di tanggal merah.
 * - sumber 'manual' — hasil TukarJadwal yang sudah disetujui, atau input
 *   admin. Menimpanya membatalkan keputusan yang sudah diambil seseorang,
 *   diam-diam. Berlaku untuk karyawan umum juga: mode Pindah menghasilkan
 *   baris manual.
 */
class TerapkanHariLibur
{
    public static function untuk(HariLibur $libur, bool $dryRun = false): HasilTerapkanHariLibur
    {
        $hasil = new HasilTerapkanHariLibur();

        // Cuti bersama tidak meliburkan (kebijakan RS, scope meliburkan()).
        if ($libur->is_cuti_bersama) {
            return $hasil;
        }

        $tanggal = $libur->tanggal->toDateString();

        $jadwals = Jadwal::with('karyawan')
            ->whereDate('tanggal', $tanggal)
            ->whereHas('karyawan', fn ($q) => $q->where('instansi_id', $libur->instansi_id))
            ->get();

        $tetapMasuk = self::karyawanYangTetapMasuk($tanggal);

        $idUntukDiubah = [];

        foreach ($jadwals as $jadwal) {
            if ($jadwal->jenis === Jadwal::JENIS_LIBUR) {
                $hasil->sudahLibur++;
                continue;
            }

            if (in_array($jadwal->jenis, [Jadwal::JENIS_CUTI, Jadwal::JENIS_DINAS], true)) {
                $hasil->dilewatiCutiDinas[] = $jadwal->karyawan;
                continue;
            }

            if (in_array($jadwal->karyawan_id, $tetapMasuk, true)) {
                $hasil->dilewatiTetapMasuk[] = $jadwal->karyawan;
                continue;
            }

            if ($jadwal->sumber === 'manual') {
                $hasil->dilewatiManual[] = $jadwal->karyawan;
                continue;
            }

            $idUntukDiubah[] = $jadwal->id;
        }

        if ($idUntukDiubah !== [] && ! $dryRun) {
            DB::transaction(function () use ($idUntukDiubah, $libur) {
                Jadwal::whereIn('id', $idUntukDiubah)->update([
                    'jenis' => Jadwal::JENIS_LIBUR,
                    'shift_id' => null,
                    'libur_nasional' => true,
                    'keterangan' => "Libur nasional: {$libur->nama} (diterapkan dari menu Hari Libur)",
                ]);
            });
        }

        $hasil->diubah = count($idUntukDiubah);

        return $hasil;
    }

    /**
     * karyawan_id yang pola rotasinya berlaku saat libur nasional dan
     * assignment-nya aktif pada tanggal itu.
     *
     * @return array<int>
     */
    protected static function karyawanYangTetapMasuk(string $tanggal): array
    {
        return KaryawanPolaRotasi::query()
            ->whereHas('polaRotasi', fn ($q) => $q->where('berlaku_saat_libur_nasional', true))
            ->where('tanggal_mulai', '<=', $tanggal)
            ->where(fn ($q) => $q->whereNull('tanggal_berakhir')
                ->orWhere('tanggal_berakhir', '>=', $tanggal))
            ->pluck('karyawan_id')
            ->unique()
            ->all();
    }
}
