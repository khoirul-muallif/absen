<?php

namespace App\Console\Commands;

use App\Support\PemberiKuotaCuti;
use Carbon\Carbon;
use Illuminate\Console\Command;

class BeriKuotaCuti extends Command
{
    protected $signature = 'cuti:beri-kuota
                            {tahun : Tahun target (contoh: 2027)}
                            {--semester= : Batasi ke satu semester (1 atau 2); default keduanya}
                            {--dry-run : Cuma hitung, tidak menulis apa pun}';

    protected $description = 'Berikan kuota cuti berbasis masa kerja untuk satu tahun/periode';

    /**
     * Logikanya di PemberiKuotaCuti — command ini cuma membaca argumen dan
     * merakit teks terminal. Panel merakit kalimatnya sendiri (fase 97).
     */
    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $semester = $this->option('semester') !== null ? (int) $this->option('semester') : null;

        $hasil = PemberiKuotaCuti::untuk((int) $this->argument('tahun'), $semester, $dryRun);

        foreach ($hasil->tanpaTanggalBergabung as $karyawan) {
            $this->warn("  → Lewati: {$karyawan->nama} tidak punya tanggal bergabung, masa kerjanya tidak bisa dihitung.");
        }

        $this->newLine();
        $this->info($dryRun ? '[DRY-RUN] Tidak ada data yang disimpan.' : 'Selesai.');
        $this->info("Baris kuota dibuat: {$hasil->dibuat} ({$hasil->totalHari} hari)");
        $this->info("Dilewati (sudah ada): {$hasil->sudahAda}");
        $this->info("Dilewati (belum berhak): {$hasil->belumBerhak}");

        return self::SUCCESS;
    }
}
