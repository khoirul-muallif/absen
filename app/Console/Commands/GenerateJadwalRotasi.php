<?php

namespace App\Console\Commands;

use App\Support\PembuatJadwalRotasi;
use Carbon\Carbon;
use Illuminate\Console\Command;

class GenerateJadwalRotasi extends Command
{
    protected $signature = 'jadwal:generate-rotasi
                            {bulan : Bulan target (1-12)}
                            {tahun : Tahun target (contoh: 2026)}
                            {--unit= : Filter unit_kerja tertentu}
                            {--overwrite-generate : Timpa ulang baris yang sumbernya generate; baris manual tetap tidak disentuh}';

    protected $description = 'Generate Jadwal bulanan untuk karyawan tipe_jadwal=rotasi berdasarkan pola_rotasi yang di-assign';

    /**
     * Logikanya ada di PembuatJadwalRotasi — command ini cuma membaca
     * argumen dan merakit teks terminal dari angka yang dikembalikannya.
     */
    public function handle(): int
    {
        $bulan = (int) $this->argument('bulan');
        $tahun = (int) $this->argument('tahun');

        $hasil = PembuatJadwalRotasi::untuk(
            Carbon::create($tahun, $bulan, 1)->startOfDay(),
            $this->option('unit') ?: null,
            (bool) $this->option('overwrite-generate'),
        );

        if ($hasil->tidakAdaAssignment) {
            $this->warn('Tidak ada assignment pola rotasi aktif untuk bulan ini.');

            return self::SUCCESS;
        }

        $this->info("Jadwal dibuat: {$hasil->get('dibuat')}");
        $this->info("Jadwal diperbarui: {$hasil->get('diperbarui')}");
        $this->info("Dilewati (sudah ada & tidak ditimpa): {$hasil->get('dilewati')}");

        return self::SUCCESS;
    }
}
