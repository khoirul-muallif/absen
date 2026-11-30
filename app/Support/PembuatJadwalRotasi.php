<?php

namespace App\Support;

use App\Models\HariLibur;
use App\Models\Jadwal;
use App\Models\KaryawanPolaRotasi;
use Carbon\Carbon;

class PembuatJadwalRotasi
{
    public const KUNCI_STAT = ['dibuat', 'diperbarui', 'dilewati'];

    public static function untuk(Carbon $bulan, ?string $unit = null, bool $overwriteGenerate = false): HasilGenerateJadwal
    {
        $awalBulan = $bulan->copy()->startOfMonth()->startOfDay();
        $akhirBulan = $awalBulan->copy()->endOfMonth();

        $hasil = new HasilGenerateJadwal(self::KUNCI_STAT);

        $query = KaryawanPolaRotasi::query()
            ->with(['karyawan', 'polaRotasi'])
            ->whereHas('karyawan', fn ($q) => $q->where('tipe_jadwal', 'rotasi'))
            ->where('tanggal_mulai', '<=', $akhirBulan)
            ->where(function ($q) use ($awalBulan) {
                $q->whereNull('tanggal_berakhir')->orWhere('tanggal_berakhir', '>=', $awalBulan);
            });

        if ($unit) {
            $query->whereHas('polaRotasi', fn ($q) => $q->where('unit_kerja', $unit));
        }

        $assignments = $query->get();

        if ($assignments->isEmpty()) {
            $hasil->tidakAdaAssignment = true;

            return $hasil;
        }

        // Cache hari libur nasional sebulan ini, per instansi karyawan, biar
        // nggak query berulang tiap hari.
        $hariLiburPerInstansi = HariLibur::meliburkan()
            ->whereBetween('tanggal', [$awalBulan, $akhirBulan])
            ->get()
            ->groupBy('instansi_id')
            ->map(fn ($grup) => $grup->pluck('tanggal')->map(fn ($t) => $t->format('Y-m-d'))->flip());

        foreach ($assignments as $assignment) {
            $karyawan = $assignment->karyawan;
            $pola = $assignment->polaRotasi;
            $liburNasional = $hariLiburPerInstansi->get($karyawan->instansi_id, collect());

            $tanggal = $awalBulan->copy();
            while ($tanggal->lte($akhirBulan)) {
                if (! $assignment->berlakuPada($tanggal)) {
                    $tanggal->addDay();
                    continue;
                }

                $existing = Jadwal::where('karyawan_id', $karyawan->id)
                    ->whereDate('tanggal', $tanggal)
                    ->first();

                if ($existing && ($existing->sumber === 'manual' || ! $overwriteGenerate)) {
                    $hasil->tambah('dilewati');
                    $tanggal->addDay();
                    continue;
                }

                $posisi = $assignment->posisiSiklusPada($tanggal);
                $langkah = $pola->langkahKe($posisi);

                $isLiburNasional = $liburNasional->has($tanggal->format('Y-m-d'));
                $karenaLiburNasional = false;

                if ($isLiburNasional && ! $pola->berlaku_saat_libur_nasional) {
                    $jenis = 'libur';
                    $shiftId = null;
                    $karenaLiburNasional = true;
                } elseif ($langkah['libur']) {
                    $jenis = 'libur';
                    $shiftId = null;
                } else {
                    $jenis = 'piket';
                    $shiftId = $langkah['shift_id'];
                }

                Jadwal::updateOrCreate(
                    ['karyawan_id' => $karyawan->id, 'tanggal' => $tanggal->format('Y-m-d')],
                    [
                        'shift_id'       => $shiftId,
                        'jenis'          => $jenis,
                        'libur_nasional' => $karenaLiburNasional,
                        'sumber'         => 'generate',
                    ]
                );

                // Dipisah 30 Nov 2026: sebelumnya satu angka "dibuat/diupdate".
                // Tanpa --overwrite-generate keduanya identik, tapi DENGAN flag
                // itu "310" bisa berarti 310 baris ditimpa — beda arti besar
                // untuk admin yang membacanya.
                $hasil->tambah($existing ? 'diperbarui' : 'dibuat');
                $tanggal->addDay();
            }
        }

        return $hasil;
    }
}
