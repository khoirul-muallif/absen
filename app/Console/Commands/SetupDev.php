<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;

class SetupDev extends Command
{
    protected $signature = 'dev:setup
                            {--tanpa-simulasi : Lewati SimulasiMassalSeeder (lebih cepat, tapi cuma 6 karyawan)}';

    protected $description = 'Bangun ulang database pengembangan dari nol: migrate:fresh --seed, admin Filament, lalu simulasi massal';

    protected const ADMIN_EMAIL = 'admin@rsb.com';
    protected const ADMIN_PASSWORD = 'admin';

    /**
     * Tiga perintah yang selalu dijalankan berurutan saat membangun ulang
     * data pengembangan, digabung karena urutannya tidak boleh salah:
     * SimulasiMassalSeeder butuh Instansi dari seeder dasar, dan generator
     * jadwal di dalamnya butuh PolaRotasi.
     *
     * Password admin sengaja TIDAK bisa diatur dan TIDAK aman. Itu
     * alasannya command ini menolak jalan di luar environment local.
     */
    public function handle(): int
    {
        if (! app()->environment('local')) {
            $this->error('dev:setup hanya untuk environment local — command ini membuat admin berpassword "admin" dan menghapus SELURUH database.');

            return self::FAILURE;
        }

        if (! $this->confirm('Ini MENGHAPUS seluruh isi database dan membangunnya ulang. Lanjut?', false)) {
            $this->info('Dibatalkan.');

            return self::SUCCESS;
        }

        $this->components->info('Membangun ulang database...');
        Artisan::call('migrate:fresh', ['--seed' => true], $this->output);

        $this->components->info('Membuat admin Filament...');
        User::updateOrCreate(
            ['email' => self::ADMIN_EMAIL],
            ['name' => 'admin', 'password' => self::ADMIN_PASSWORD],
        );
        $this->line('  '.self::ADMIN_EMAIL.' / '.self::ADMIN_PASSWORD);

        if ($this->option('tanpa-simulasi')) {
            $this->components->warn('SimulasiMassalSeeder dilewati — cuma ada 6 karyawan dari KaryawanSeeder, tanpa absensi dan tanpa kuota cuti dari generator.');
        } else {
            $this->components->info('Menjalankan simulasi massal (butuh ~1-2 menit)...');
            Artisan::call('db:seed', ['--class' => 'SimulasiMassalSeeder'], $this->output);
        }

        $this->newLine();
        $this->components->info('Selesai. Login admin di /admin dengan '.self::ADMIN_EMAIL.' / '.self::ADMIN_PASSWORD);

        return self::SUCCESS;
    }
}
