<?php

namespace App\Console\Commands;

use App\Support\PembuatJadwalBulanan;
use Carbon\Carbon;
use Illuminate\Console\Command;

class GenerateJadwalBulanan extends Command
{
    protected $signature   = 'jadwal:generate-bulanan
                                {--bulan= : Bulan target (1-12), default bulan depan}
                                {--tahun= : Tahun target, default tahun bulan depan}
                                {--dry-run : Cuma preview, gak nyimpen apa-apa}';

    protected $description = 'Generate Jadwal bulanan otomatis dari KaryawanShift (assignment periode), skip hari libur mingguan/nasional & cuti/dinas approved';

    /**
     * Logikanya ada di PembuatJadwalBulanan — command ini cuma membaca opsi
     * dan merakit teks terminal dari angka yang dikembalikannya. Panel
     * Filament merakit kalimatnya sendiri dari objek yang sama.
     */
    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');

        $bulanDepan = today()->addMonthNoOverflow();
        $bulan = (int) ($this->option('bulan') ?? $bulanDepan->month);
        $tahun = (int) ($this->option('tahun') ?? $bulanDepan->year);

        $awalBulan = Carbon::create($tahun, $bulan, 1)->startOfMonth();
        $akhirBulan = $awalBulan->copy()->endOfMonth();

        $this->info(($dryRun ? '[DRY-RUN] ' : '') . "Generate Jadwal untuk periode: {$awalBulan->format('d M Y')} s/d {$akhirBulan->format('d M Y')}");

        $hasil = PembuatJadwalBulanan::untuk($awalBulan, $dryRun);

        foreach ($hasil->assignmentRusak as $assignment) {
            $this->warn("  → Lewati: KaryawanShift #{$assignment->id} tidak punya shift (data rusak?).");
        }

        // Nama command sengaja tidak disebut: pesan ini ikut Artisan::output()
        // dan ditampilkan ke admin di halaman Generate Jadwal, yang tidak punya
        // terminal. Nama command-nya di runbook.md.
        foreach ($hasil->karyawanRotasiSalahAssign as $karyawan) {
            $this->warn("  → Lewati: {$karyawan->nama} bertipe ROTASI tapi masih punya penugasan shift periode. Lepas penugasannya di menu Shift Karyawan Umum, atau ubah tipe jadwalnya.");
        }

        $this->newLine();
        $this->info($dryRun ? 'Preview selesai, belum ada data yang disimpan.' : 'Selesai.');

        // Bukan $this->table(): halaman Generate Jadwal menampilkan
        // Artisan::output() apa adanya, dan bingkai ASCII tabel larut jadi
        // dinding karakter di notifikasi Filament. Satu baris per angka
        // terbaca di terminal maupun di panel.
        $this->info("Jadwal reguler dibuat: {$hasil->get('dibuat_reguler')}");
        $this->info("Libur mingguan dibuat: {$hasil->get('dibuat_libur_mingguan')}");
        $this->info("Libur nasional dibuat: {$hasil->get('dibuat_libur_nasional')}");
        $this->info("Dilewati (sudah ada jadwal): {$hasil->get('skip_sudah_ada')}");
        $this->info("Dilewati (cuti/dinas approved): {$hasil->get('skip_cuti_dinas')}");

        return self::SUCCESS;
    }
}
