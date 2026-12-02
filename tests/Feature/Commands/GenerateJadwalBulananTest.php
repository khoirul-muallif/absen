<?php

use App\Models\Cuti;
use App\Models\HariLibur;
use App\Models\Instansi;
use App\Models\Jadwal;
use App\Models\Karyawan;
use App\Models\KaryawanShift;
use App\Models\Shift;
use Illuminate\Support\Facades\Artisan;

function jalankanGeneratorBulanan(int $bulan, int $tahun, array $options = []): void
{
    Artisan::call('jadwal:generate-bulanan', array_merge(['--bulan' => $bulan, '--tahun' => $tahun], $options));
}

beforeEach(function () {
    $instansi = Instansi::factory()->create();
    $this->instansi = $instansi;});

test('generate jadwal reguler untuk hari kerja sesuai KaryawanShift', function () {
    $shift = Shift::factory()->create(['instansi_id' => $this->instansi->id, 'hari_kerja' => []]);
    $karyawan = Karyawan::factory()->umum()->create(['instansi_id' => $this->instansi->id]);
    KaryawanShift::factory()->openEnded()->create([
        'karyawan_id' => $karyawan->id,
        'shift_id' => $shift->id,
        'tanggal_berlaku' => '2026-07-01',
    ]);

    jalankanGeneratorBulanan(8, 2026);

    $jadwal = Jadwal::where('karyawan_id', $karyawan->id)->whereDate('tanggal', '2026-08-03')->first();
    expect($jadwal)->not->toBeNull()
        ->and($jadwal->jenis)->toBe('reguler')
        ->and($jadwal->shift_id)->toBe($shift->id)
        ->and($jadwal->sumber ?? 'generate')->not->toBeNull();

    expect(Jadwal::where('karyawan_id', $karyawan->id)->count())->toBe(31);
});

test('tidak menimpa Jadwal yang sudah ada di tanggal tersebut', function () {
    $shift = Shift::factory()->create(['instansi_id' => $this->instansi->id, 'hari_kerja' => []]);
    $karyawan = Karyawan::factory()->umum()->create(['instansi_id' => $this->instansi->id]);
    KaryawanShift::factory()->openEnded()->create([
        'karyawan_id' => $karyawan->id,
        'shift_id' => $shift->id,
        'tanggal_berlaku' => '2026-07-01',
    ]);

    Jadwal::create([
        'karyawan_id' => $karyawan->id,
        'tanggal' => '2026-08-05',
        'shift_id' => null,
        'jenis' => 'piket',
        'sumber' => 'manual',
    ]);

    jalankanGeneratorBulanan(8, 2026);

    $jadwal = Jadwal::where('karyawan_id', $karyawan->id)->whereDate('tanggal', '2026-08-05')->first();
    expect($jadwal->jenis)->toBe('piket')->and($jadwal->sumber)->toBe('manual');
});

test('generate jadwal libur eksplisit untuk hari yang bukan hari kerja (libur mingguan)', function () {
    $shift = Shift::factory()->create([
        'instansi_id' => $this->instansi->id,
        'hari_kerja' => [1, 2, 3, 4, 5], // Senin-Jumat
    ]);
    $karyawan = Karyawan::factory()->umum()->create(['instansi_id' => $this->instansi->id]);
    KaryawanShift::factory()->openEnded()->create([
        'karyawan_id' => $karyawan->id,
        'shift_id' => $shift->id,
        'tanggal_berlaku' => '2026-07-01',
    ]);

    jalankanGeneratorBulanan(8, 2026);

    // 2026-08-01 & 2026-08-02 = Sabtu & Minggu
    $sabtu = Jadwal::where('karyawan_id', $karyawan->id)->whereDate('tanggal', '2026-08-01')->first();
    $minggu = Jadwal::where('karyawan_id', $karyawan->id)->whereDate('tanggal', '2026-08-02')->first();

    expect($sabtu)->not->toBeNull()
        ->and($sabtu->jenis)->toBe('libur')
        ->and($sabtu->shift_id)->toBeNull()
        ->and($sabtu->libur_nasional)->toBeFalse()
        ->and($minggu)->not->toBeNull()
        ->and($minggu->jenis)->toBe('libur')
        ->and($minggu->shift_id)->toBeNull()
        ->and($minggu->libur_nasional)->toBeFalse();
});

test('skip tanggal yang bentrok dengan Cuti approved', function () {
    $shift = Shift::factory()->create(['instansi_id' => $this->instansi->id, 'hari_kerja' => []]);
    $karyawan = Karyawan::factory()->umum()->create(['instansi_id' => $this->instansi->id]);
    KaryawanShift::factory()->openEnded()->create([
        'karyawan_id' => $karyawan->id,
        'shift_id' => $shift->id,
        'tanggal_berlaku' => '2026-07-01',
    ]);

    Cuti::factory()->create([
        'karyawan_id' => $karyawan->id,
        'status' => 'approved',
        'tanggal_mulai' => '2026-08-10',
        'tanggal_selesai' => '2026-08-12',
    ]);

    jalankanGeneratorBulanan(8, 2026);

    expect(Jadwal::where('karyawan_id', $karyawan->id)->whereDate('tanggal', '2026-08-11')->exists())->toBeFalse();
});

test('hari libur nasional tetap digenerate eksplisit sebagai jenis libur', function () {
    $shift = Shift::factory()->create(['instansi_id' => $this->instansi->id, 'hari_kerja' => []]);
    $karyawan = Karyawan::factory()->umum()->create(['instansi_id' => $this->instansi->id]);
    KaryawanShift::factory()->openEnded()->create([
        'karyawan_id' => $karyawan->id,
        'shift_id' => $shift->id,
        'tanggal_berlaku' => '2026-07-01',
    ]);
    HariLibur::create([
        'instansi_id' => $this->instansi->id,
        'tanggal' => '2026-08-17',
        'nama' => 'HUT RI',
        'is_cuti_bersama' => false,
    ]);

    jalankanGeneratorBulanan(8, 2026);

    $jadwal = Jadwal::where('karyawan_id', $karyawan->id)->whereDate('tanggal', '2026-08-17')->first();
        expect($jadwal->jenis)->toBe('libur')
        ->and($jadwal->shift_id)->toBeNull()
        ->and($jadwal->libur_nasional)->toBeTrue();
});

test('--dry-run tidak menyimpan apapun ke database', function () {
    $shift = Shift::factory()->create(['instansi_id' => $this->instansi->id, 'hari_kerja' => []]);
    $karyawan = Karyawan::factory()->umum()->create(['instansi_id' => $this->instansi->id]);
    KaryawanShift::factory()->openEnded()->create([
        'karyawan_id' => $karyawan->id,
        'shift_id' => $shift->id,
        'tanggal_berlaku' => '2026-07-01',
    ]);

    jalankanGeneratorBulanan(8, 2026, ['--dry-run' => true]);

    expect(Jadwal::where('karyawan_id', $karyawan->id)->count())->toBe(0);
});

test('karyawan tipe rotasi yang salah punya KaryawanShift dilewati (guard pengaman)', function () {
    $shift = Shift::factory()->create(['instansi_id' => $this->instansi->id, 'hari_kerja' => []]);
    $karyawan = Karyawan::factory()->rotasi()->create(['instansi_id' => $this->instansi->id]);
    KaryawanShift::factory()->openEnded()->create([
        'karyawan_id' => $karyawan->id,
        'shift_id' => $shift->id,
        'tanggal_berlaku' => '2026-07-01',
    ]);

    jalankanGeneratorBulanan(8, 2026);

    expect(Jadwal::where('karyawan_id', $karyawan->id)->exists())->toBeFalse();
});

test('karyawan rotasi yang salah punya KaryawanShift dikumpulkan sebagai model, bukan cuma dilewati', function () {
    $shift = Shift::factory()->create(['instansi_id' => $this->instansi->id, 'hari_kerja' => []]);
    $karyawan = Karyawan::factory()->rotasi()->create([
        'instansi_id' => $this->instansi->id,
        'nama' => 'Si Rotasi Salah Assign',
    ]);
    KaryawanShift::factory()->openEnded()->create([
        'karyawan_id' => $karyawan->id,
        'shift_id' => $shift->id,
        'tanggal_berlaku' => '2026-07-01',
    ]);

    $hasil = \App\Support\PembuatJadwalBulanan::untuk(\Carbon\Carbon::create(2026, 8, 1));

    // Model, bukan string peringatan — itu yang membuat panel bisa
    // menampilkannya sebagai daftar nama yang bisa ditindaklanjuti (fase 97).
    expect($hasil->karyawanRotasiSalahAssign)->toHaveCount(1)
        ->and($hasil->karyawanRotasiSalahAssign[0]->nama)->toBe('Si Rotasi Salah Assign')
        ->and($hasil->adaAnomali())->toBeTrue()
        ->and(Jadwal::where('karyawan_id', $karyawan->id)->exists())->toBeFalse();
});

test('adaPerubahan false kalau semua tanggal sudah punya jadwal', function () {
    $shift = Shift::factory()->create(['instansi_id' => $this->instansi->id, 'hari_kerja' => []]);
    $karyawan = Karyawan::factory()->umum()->create(['instansi_id' => $this->instansi->id]);
    KaryawanShift::factory()->openEnded()->create([
        'karyawan_id' => $karyawan->id,
        'shift_id' => $shift->id,
        'tanggal_berlaku' => '2026-07-01',
    ]);

    \App\Support\PembuatJadwalBulanan::untuk(\Carbon\Carbon::create(2026, 8, 1));
    $kedua = \App\Support\PembuatJadwalBulanan::untuk(\Carbon\Carbon::create(2026, 8, 1));

    // Judul notifikasi panel bergantung pada ini: "selesai diproses" vs
    // "tidak ada jadwal baru".
    expect($kedua->adaPerubahan())->toBeFalse()
        ->and($kedua->get('skip_sudah_ada'))->toBe(31);
});

test('adaPerubahan true kalau ada baris yang dibuat', function () {
    $shift = Shift::factory()->create(['instansi_id' => $this->instansi->id, 'hari_kerja' => []]);
    $karyawan = Karyawan::factory()->umum()->create(['instansi_id' => $this->instansi->id]);
    KaryawanShift::factory()->openEnded()->create([
        'karyawan_id' => $karyawan->id,
        'shift_id' => $shift->id,
        'tanggal_berlaku' => '2026-07-01',
    ]);

    expect(\App\Support\PembuatJadwalBulanan::untuk(\Carbon\Carbon::create(2026, 8, 1))->adaPerubahan())
        ->toBeTrue();
});
test('cuti bersama TIDAK meliburkan — karyawan umum tetap dijadwalkan kerja', function () {
    $shift = Shift::factory()->create(['instansi_id' => $this->instansi->id, 'hari_kerja' => []]);
    $karyawan = Karyawan::factory()->umum()->create(['instansi_id' => $this->instansi->id]);
    KaryawanShift::factory()->openEnded()->create([
        'karyawan_id' => $karyawan->id,
        'shift_id' => $shift->id,
        'tanggal_berlaku' => '2026-07-01',
    ]);

    // Kebijakan RS: saat cuti bersama karyawan tetap masuk, yang ingin
    // libur mengajukan cuti biasa. Dijaga scopeMeliburkan(), yang dipakai
    // generator ini, RekapHarian, dan TerapkanHariLibur.
    HariLibur::create([
        'instansi_id' => $this->instansi->id,
        'tanggal' => '2026-08-17',
        'nama' => 'Cuti Bersama',
        'is_cuti_bersama' => true,
    ]);

    jalankanGeneratorBulanan(8, 2026);

    $jadwal = Jadwal::where('karyawan_id', $karyawan->id)->whereDate('tanggal', '2026-08-17')->first();

    expect($jadwal->jenis)->toBe('reguler')
        ->and($jadwal->shift_id)->toBe($shift->id)
        ->and($jadwal->libur_nasional)->toBeFalse();
});
