<?php

namespace Database\Seeders;

use App\Models\HariLibur;
use App\Models\Instansi;
use Illuminate\Database\Seeder;

class HariLiburSeeder extends Seeder
{
    public function run(): void
    {
        $instansi = Instansi::firstOrFail();

        HariLibur::insert([
            [
                'instansi_id' => $instansi->id,
                // Relatif, bukan hardcode: tanggal tetap jadi usang dan
                // keluar dari jendela mana pun begitu waktu bergeser —
                // itu sebabnya libur nasional tidak pernah terlihat di
                // data dummy (1 Des 2026).
                'tanggal' => today()->subDays(20)->toDateString(),
                'nama' => 'Libur Nasional (contoh)',
                'keterangan' => 'Data dummy untuk testing',
                'is_cuti_bersama' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'instansi_id' => $instansi->id,
                'tanggal' => today()->addDays(25)->toDateString(),
                'nama' => 'Cuti Bersama (contoh)',
                'keterangan' => 'Data dummy untuk testing',
                'is_cuti_bersama' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);
    }
}
