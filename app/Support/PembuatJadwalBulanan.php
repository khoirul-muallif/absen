<?php

namespace App\Support;

use App\Models\Cuti;
use App\Models\Dinas;
use App\Models\HariLibur;
use App\Models\Jadwal;
use App\Models\KaryawanShift;
use Carbon\Carbon;

class PembuatJadwalBulanan
{
    public const KUNCI_STAT = [
        'dibuat_reguler',
        'dibuat_libur_nasional',
        'dibuat_libur_mingguan',
        'skip_sudah_ada',
        'skip_cuti_dinas',
    ];

    /**
     * Generate Jadwal bulanan dari KaryawanShift (assignment periode).
     *
     * $bulan boleh tanggal berapa pun dalam bulan target — dinormalkan ke
     * awal/akhir bulan di sini.
     */
    public static function untuk(Carbon $bulan, bool $dryRun = false): HasilGenerateJadwal
    {
        $awalBulan = $bulan->copy()->startOfMonth();
        $akhirBulan = $awalBulan->copy()->endOfMonth();

        $hasil = new HasilGenerateJadwal(self::KUNCI_STAT);

        $assignments = KaryawanShift::with(['karyawan.instansi', 'shift'])
            ->whereHas('karyawan', fn ($q) => $q->where('is_active', true))
            ->where('tanggal_berlaku', '<=', $akhirBulan)
            ->where(fn ($q) => $q->whereNull('tanggal_berakhir')
                ->orWhere('tanggal_berakhir', '>=', $awalBulan))
            ->get();

        foreach ($assignments as $assignment) {
            if (! $assignment->shift) {
                $hasil->assignmentRusak[] = $assignment;
                continue;
            }

            $karyawan = $assignment->karyawan;

            // Pengaman: seharusnya gak mungkin lolos sampai sini
            // (KaryawanShiftForm udah membatasi cuma karyawan tipe umum), tapi
            // kalau ada yang lolos lewat tinker/seeder manual, jangan ikut
            // digenerate — bisa bentrok sama Jadwal manual yang dibuat admin
            // untuk karyawan rotasi ini.
            if ($karyawan->isRotasi()) {
                $hasil->karyawanRotasiSalahAssign[] = $karyawan;
                continue;
            }

            $instansiId = $karyawan->instansi_id;

            $mulai = $assignment->tanggal_berlaku->greaterThan($awalBulan) ? $assignment->tanggal_berlaku : $awalBulan;
            $selesai = $assignment->tanggal_berakhir && $assignment->tanggal_berakhir->lessThan($akhirBulan)
                ? $assignment->tanggal_berakhir
                : $akhirBulan;

            for ($tanggal = $mulai->copy(); $tanggal->lte($selesai); $tanggal->addDay()) {
                // 1. Udah ada Jadwal eksplisit di tanggal ini?
                //    (manual override / tukar jadwal / assignment lain)
                $sudahAda = Jadwal::where('karyawan_id', $karyawan->id)
                    ->where('tanggal', $tanggal->toDateString())
                    ->exists();

                if ($sudahAda) {
                    $hasil->tambah('skip_sudah_ada');
                    continue;
                }

                // 2. Bukan hari kerja pola shift ini? -> generate eksplisit
                //    jenis 'libur' (opsi A dari todo.md) — supaya "Pindah
                //    Tanggal" TukarJadwal punya tanggal tujuan valid untuk
                //    karyawan umum, konsisten dengan rotasi yang juga punya
                //    baris eksplisit untuk hari liburnya sendiri.
                if (! $assignment->shift->adalahHariKerja($tanggal)) {
                    if (! $dryRun) {
                        Jadwal::create([
                            'karyawan_id'    => $karyawan->id,
                            'shift_id'       => null,
                            'tanggal'        => $tanggal->toDateString(),
                            'jenis'          => Jadwal::JENIS_LIBUR,
                            'libur_nasional' => false,
                            'keterangan'     => 'Libur mingguan - otomatis dari generator jadwal bulanan',
                        ]);
                    }
                    $hasil->tambah('dibuat_libur_mingguan');
                    continue;
                }

                // 3. Cuti/Dinas approved di tanggal ini? -> skip, biar gak
                //    bentrok (konsisten dengan validasi manual di JadwalForm)
                $bentrokCutiDinas = Cuti::where('karyawan_id', $karyawan->id)
                    ->where('status', 'approved')
                    ->whereDate('tanggal_mulai', '<=', $tanggal)
                    ->whereDate('tanggal_selesai', '>=', $tanggal)
                    ->exists()
                    || Dinas::where('karyawan_id', $karyawan->id)
                    ->where('status', 'approved')
                    ->whereDate('tanggal_mulai', '<=', $tanggal)
                    ->whereDate('tanggal_selesai', '>=', $tanggal)
                    ->exists();

                if ($bentrokCutiDinas) {
                    $hasil->tambah('skip_cuti_dinas');
                    continue;
                }

                // 4. Hari libur nasional/cuti bersama? -> generate eksplisit
                //    jenis 'libur' supaya tabel jadwal lengkap keliatan, bukan
                //    cuma "gap kosong"
                $adalahHariLibur = HariLibur::where('instansi_id', $instansiId)
                    ->meliburkan()
                    ->whereDate('tanggal', $tanggal)
                    ->exists();

                if ($adalahHariLibur) {
                    if (! $dryRun) {
                        Jadwal::create([
                            'karyawan_id'    => $karyawan->id,
                            'shift_id'       => null,
                            'tanggal'        => $tanggal->toDateString(),
                            'jenis'          => Jadwal::JENIS_LIBUR,
                            'libur_nasional' => true,
                            'keterangan'     => 'Hari libur nasional - otomatis dari generator jadwal bulanan',
                        ]);
                    }
                    $hasil->tambah('dibuat_libur_nasional');
                    continue;
                }

                // 5. Hari kerja normal -> generate jenis reguler
                if (! $dryRun) {
                    Jadwal::create([
                        'karyawan_id' => $karyawan->id,
                        'shift_id'    => $assignment->shift_id,
                        'tanggal'     => $tanggal->toDateString(),
                        'jenis'       => Jadwal::JENIS_REGULER,
                        'keterangan'  => 'Otomatis dari generator jadwal bulanan',
                    ]);
                }
                $hasil->tambah('dibuat_reguler');
            }
        }

        return $hasil;
    }
}
