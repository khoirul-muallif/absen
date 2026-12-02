<?php

namespace Database\Seeders;

use App\Models\HariLibur;
use App\Models\Instansi;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

class HariLiburSeeder extends Seeder
{
    public function run(): void
    {
        $instansi = Instansi::firstOrFail();

        // Tanggal relatif, bukan hardcode: tanggal tetap jadi usang dan
        // keluar dari jendela mana pun begitu waktu bergeser — itu sebabnya
        // libur nasional tidak pernah terlihat di data dummy (1 Des 2026).
        //
        // Dan dijepit ke HARI KERJA: offset mentah bisa jatuh di akhir pekan,
        // dan karyawan umum sudah libur mingguan di sana — bedanya tidak
        // terlihat sama sekali. Dua hari berturut-turut (1-2 Des 2026) fitur
        // libur nasional harus diuji dengan tanggal buatan lewat tinker
        // karena ini.
        $lampau = self::hariKerjaTerdekat(today()->subDays(20));
        $mendatang = self::hariKerjaTerdekat(today()->addDays(25));

        $baris = [
            self::baris($instansi->id, $lampau, 'Libur Nasional Lampau (contoh)',
                'Di dalam jendela simulasi ke belakang — baris jadwalnya sudah ditandai generator.'),

            self::baris($instansi->id, $mendatang, 'Libur Nasional Mendatang (contoh)',
                'Di dalam jendela 90 hari TukarJadwal — dipakai menguji peringatan libur nasional.'),
        ];

        // Cuti bersama BERURUTAN sesudah libur nasional mendatang, pola yang
        // lazim di Indonesia (Lebaran, Natal, Nyepi). Berguna untuk menguji
        // dua hal sekaligus: rentang beberapa hari, dan bahwa cuti bersama
        // TIDAK meliburkan — karyawan tetap masuk, yang ingin libur
        // mengajukan cuti biasa (kebijakan RS).
        $cutiBersama = $mendatang->copy();
        for ($i = 0; $i < 2; $i++) {
            $cutiBersama = self::hariKerjaTerdekat($cutiBersama->addDay());

            $baris[] = self::baris($instansi->id, $cutiBersama,
                'Cuti Bersama (contoh) hari ke-'.($i + 1),
                'Cuti bersama tidak meliburkan — karyawan tetap masuk.',
                isCutiBersama: true);
        }

        HariLibur::insert($baris);
    }

    /**
     * Hari kerja terdekat MAJU dari tanggal yang diberikan.
     *
     * Maju, bukan mundur: untuk cuti bersama berurutan, mundur bisa
     * menghasilkan tanggal yang sudah dipakai baris sebelumnya dan kena
     * unique(instansi_id, tanggal).
     */
    protected static function hariKerjaTerdekat(Carbon $tanggal): Carbon
    {
        $hasil = $tanggal->copy();

        while ($hasil->isWeekend()) {
            $hasil->addDay();
        }

        return $hasil;
    }

    protected static function baris(
        int $instansiId,
        Carbon $tanggal,
        string $nama,
        string $keterangan,
        bool $isCutiBersama = false,
    ): array {
        return [
            'instansi_id' => $instansiId,
            'tanggal' => $tanggal->toDateString(),
            'nama' => $nama,
            'keterangan' => $keterangan,
            'is_cuti_bersama' => $isCutiBersama,
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }
}
