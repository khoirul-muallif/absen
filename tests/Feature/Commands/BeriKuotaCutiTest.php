<?php

use App\Models\Instansi;
use App\Models\JenisCuti;
use App\Models\Karyawan;
use App\Models\KuotaCuti;
use Illuminate\Support\Facades\Artisan;

beforeEach(function () {
    $this->instansi = Instansi::factory()->create();

    JenisCuti::factory()->create([
        'nama' => 'Cuti Tahunan',
        'periode_kuota' => JenisCuti::PERIODE_SEMESTERAN,
        'default_kuota' => 6,
        'potong_kuota' => true,
        'is_active' => true,
    ]);
});

test('command terdaftar dan membuat baris kuota', function () {
    // Command ini sempat tersimpan di tests/Feature/Commands, jadi Laravel
    // tidak pernah mendaftarkannya dan `php artisan cuti:beri-kuota` tidak
    // ada sama sekali. Test ini menangkap kesalahan itu.
    Karyawan::factory()->create([
        'instansi_id' => $this->instansi->id,
        'tanggal_bergabung' => '2026-01-01',
    ]);

    Artisan::call('cuti:beri-kuota', ['tahun' => 2027]);

    expect(KuotaCuti::count())->toBe(2);
});

test('--dry-run tidak menyimpan apa pun', function () {
    Karyawan::factory()->create([
        'instansi_id' => $this->instansi->id,
        'tanggal_bergabung' => '2026-01-01',
    ]);

    Artisan::call('cuti:beri-kuota', ['tahun' => 2027, '--dry-run' => true]);

    expect(KuotaCuti::count())->toBe(0);
});

test('--semester membatasi ke satu periode', function () {
    $karyawan = Karyawan::factory()->create([
        'instansi_id' => $this->instansi->id,
        'tanggal_bergabung' => '2026-01-01',
    ]);

    Artisan::call('cuti:beri-kuota', ['tahun' => 2027, '--semester' => 2]);

    expect(KuotaCuti::count())->toBe(1)
        ->and(KuotaCuti::first()->semester)->toBe(2);
});
