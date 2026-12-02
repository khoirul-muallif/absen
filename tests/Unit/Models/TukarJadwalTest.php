<?php

use App\Models\Instansi;
use App\Models\Jadwal;
use App\Models\Karyawan;
use App\Models\Shift;
use App\Models\TukarJadwal;
use App\Models\User;
use App\Models\HariLibur;

beforeEach(function () {
    $this->instansi = Instansi::factory()->create();
    $this->admin = User::factory()->create();
});

it('mode pindah: mengubah tanggal jadwal milik pengaju saja', function () {
    $karyawan = Karyawan::factory()->for($this->instansi)->create();
    $jadwal = Jadwal::factory()
        ->for($karyawan)
        ->for(Shift::factory()->for($this->instansi))
        ->create(['tanggal' => '2026-08-01']);

    $tukar = TukarJadwal::factory()
        ->create(['jadwal_id' => $jadwal->id, 'tanggal_baru' => '2026-08-05']);

    $tukar->approveAndSwap($this->admin);

    expect($jadwal->fresh()->tanggal->toDateString())->toBe('2026-08-05')
        ->and($jadwal->fresh()->karyawan_id)->toBe($karyawan->id)
        ->and($tukar->fresh()->status)->toBe('approved');
});

it('mode tukar: menukar karyawan_id di kedua jadwal', function () {
    $karyawanA = Karyawan::factory()->for($this->instansi)->create();
    $karyawanB = Karyawan::factory()->for($this->instansi)->create();
    $shift = Shift::factory()->for($this->instansi)->create();

    $jadwalA = Jadwal::factory()->for($karyawanA)->for($shift)->create(['tanggal' => '2026-08-01']);
    $jadwalB = Jadwal::factory()->for($karyawanB)->for($shift)->create(['tanggal' => '2026-08-02']);

    $tukar = TukarJadwal::factory()
        ->create(['jadwal_id' => $jadwalA->id, 'jadwal_tujuan_id' => $jadwalB->id]);

    $tukar->approveAndSwap($this->admin);

    expect($jadwalA->fresh()->karyawan_id)->toBe($karyawanB->id)
        ->and($jadwalB->fresh()->karyawan_id)->toBe($karyawanA->id)
        ->and($jadwalA->fresh()->tanggal->toDateString())->toBe('2026-08-01')
        ->and($jadwalB->fresh()->tanggal->toDateString())->toBe('2026-08-02');
});

it('menolak approve jika kepemilikan jadwal pengaju sudah berubah sejak pengajuan', function () {
    $karyawanAsli = Karyawan::factory()->for($this->instansi)->create();
    $karyawanLain = Karyawan::factory()->for($this->instansi)->create();
    $shift = Shift::factory()->for($this->instansi)->create();

    $jadwal = Jadwal::factory()->for($karyawanAsli)->for($shift)->create(['tanggal' => '2026-08-01']);

    $tukar = TukarJadwal::factory()
        ->create(['jadwal_id' => $jadwal->id, 'tanggal_baru' => '2026-08-05']);

    // kepemilikan berubah SETELAH pengajuan dibuat (snapshot sudah terlanjur simpan karyawanAsli)
    $jadwal->update(['karyawan_id' => $karyawanLain->id]);

    expect(fn () => $tukar->approveAndSwap($this->admin))->toThrow(\Exception::class);

    expect($tukar->fresh()->status)->toBe('menunggu_admin');
});

it('menolak approve jika kepemilikan jadwal tujuan sudah berubah sejak pengajuan (race condition mode tukar)', function () {
    $karyawanA = Karyawan::factory()->for($this->instansi)->create();
    $karyawanTujuanAsli = Karyawan::factory()->for($this->instansi)->create();
    $karyawanLain = Karyawan::factory()->for($this->instansi)->create();
    $shift = Shift::factory()->for($this->instansi)->create();

    $jadwalA = Jadwal::factory()->for($karyawanA)->for($shift)->create(['tanggal' => '2026-08-01']);
    $jadwalB = Jadwal::factory()->for($karyawanTujuanAsli)->for($shift)->create(['tanggal' => '2026-08-02']);

    $tukar = TukarJadwal::factory()
        ->create(['jadwal_id' => $jadwalA->id, 'jadwal_tujuan_id' => $jadwalB->id]);

    // jadwal tujuan direbut duluan oleh pengajuan lain sebelum ini di-approve
    $jadwalB->update(['karyawan_id' => $karyawanLain->id]);

    expect(fn () => $tukar->approveAndSwap($this->admin))->toThrow(\Exception::class);

    expect($tukar->fresh()->status)->toBe('menunggu_admin')
        ->and($jadwalA->fresh()->karyawan_id)->toBe($karyawanA->id);
});

it('gagal tukar jika salah satu karyawan sudah punya jadwal sendiri di tanggal pasangannya', function () {
    $karyawanA = Karyawan::factory()->for($this->instansi)->create();
    $karyawanB = Karyawan::factory()->for($this->instansi)->create();
    $shift = Shift::factory()->for($this->instansi)->create();

    $jadwalA = Jadwal::factory()->for($karyawanA)->for($shift)->create(['tanggal' => '2026-08-01']);
    $jadwalB = Jadwal::factory()->for($karyawanB)->for($shift)->create(['tanggal' => '2026-08-02']);

    // karyawanB SUDAH punya jadwal lain di tanggal yang sama dengan jadwalA (2026-08-01)
    // ini bikin unique constraint (karyawan_id, tanggal) bentrok pas swap
    Jadwal::factory()->for($karyawanB)->for($shift)->create(['tanggal' => '2026-08-01']);

    $tukar = TukarJadwal::factory()
        ->create(['jadwal_id' => $jadwalA->id, 'jadwal_tujuan_id' => $jadwalB->id]);

    expect(fn () => $tukar->approveAndSwap($this->admin))->toThrow(\Exception::class);
});

it('snapshot kolom terisi otomatis saat create, tidak perlu diisi manual', function () {
    $karyawan = Karyawan::factory()->for($this->instansi)->create();
    $shift = Shift::factory()->for($this->instansi)->create();
    $jadwal = Jadwal::factory()->for($karyawan)->for($shift)->create(['tanggal' => '2026-08-10']);

    $tukar = TukarJadwal::factory()
        ->create(['jadwal_id' => $jadwal->id, 'tanggal_baru' => '2026-08-15']);

    expect($tukar->karyawan_pengaju_id)->toBe($karyawan->id)
        ->and($tukar->tanggal_asal->toDateString())->toBe('2026-08-10')
        ->and($tukar->shift_asal_id)->toBe($shift->id);
});

it('isPindahSendiri true kalau jadwal_tujuan_id kosong', function () {
    $jadwal = Jadwal::factory()
        ->for(Karyawan::factory()->for($this->instansi))
        ->for(Shift::factory()->for($this->instansi))
        ->create();

    $tukar = TukarJadwal::factory()
        ->create(['jadwal_id' => $jadwal->id, 'tanggal_baru' => '2026-08-20']);

    expect($tukar->isPindahSendiri())->toBeTrue();
});

it('isPindahSendiri false kalau jadwal_tujuan_id terisi', function () {
    $shift = Shift::factory()->for($this->instansi)->create();
    $jadwalA = Jadwal::factory()->for(Karyawan::factory()->for($this->instansi))->for($shift)->create();
    $jadwalB = Jadwal::factory()->for(Karyawan::factory()->for($this->instansi))->for($shift)->create();

    $tukar = TukarJadwal::factory()
        ->create(['jadwal_id' => $jadwalA->id, 'jadwal_tujuan_id' => $jadwalB->id]);

    expect($tukar->isPindahSendiri())->toBeFalse();
});

// ── fase 96: jejak libur nasional ────────────────────────────────────────

it('mode tukar: jejak libur nasional yang diserap masuk ke baris yang menempati slotnya', function () {
    $karyawanA = Karyawan::factory()->for($this->instansi)->create();
    $karyawanB = Karyawan::factory()->for($this->instansi)->create();
    $shift = Shift::factory()->for($this->instansi)->create();

    // Dua libur nasional berbeda nama, satu di tiap tanggal — kalau jejaknya
    // tertukar antar baris, nama yang muncul akan terbalik dan test ini merah.
    HariLibur::create([
        'instansi_id' => $this->instansi->id, 'tanggal' => '2026-08-01',
        'nama' => 'Tahun Baru Islam', 'is_cuti_bersama' => false,
    ]);
    HariLibur::create([
        'instansi_id' => $this->instansi->id, 'tanggal' => '2026-08-02',
        'nama' => 'HUT RI', 'is_cuti_bersama' => false,
    ]);

    $jadwalA = Jadwal::factory()->for($karyawanA)->for($shift)->create(['tanggal' => '2026-08-01']);
    $jadwalB = Jadwal::factory()->for($karyawanB)->for($shift)->create(['tanggal' => '2026-08-02']);

    // A libur nasional di tanggal B, B libur nasional di tanggal A — keduanya
    // diserap saat swap.
    Jadwal::factory()->liburNasional()->for($karyawanA)->create(['tanggal' => '2026-08-02']);
    Jadwal::factory()->liburNasional()->for($karyawanB)->create(['tanggal' => '2026-08-01']);

    $tukar = TukarJadwal::factory()
        ->create(['jadwal_id' => $jadwalA->id, 'jadwal_tujuan_id' => $jadwalB->id]);

    $tukar->approveAndSwap($this->admin);

    // jadwalB berakhir di (karyawanA, 2026-08-02) -> jejaknya HUT RI
    // jadwalA berakhir di (karyawanB, 2026-08-01) -> jejaknya Tahun Baru Islam
    expect($jadwalB->fresh()->keterangan)->toContain('HUT RI')
        ->and($jadwalB->fresh()->keterangan)->not->toContain('Tahun Baru Islam')
        ->and($jadwalA->fresh()->keterangan)->toContain('Tahun Baru Islam')
        ->and($jadwalA->fresh()->keterangan)->not->toContain('HUT RI');
});

it('mode tukar: libur MINGGUAN yang diserap tidak meninggalkan jejak apa pun', function () {
    $karyawanA = Karyawan::factory()->for($this->instansi)->create();
    $karyawanB = Karyawan::factory()->for($this->instansi)->create();
    $shift = Shift::factory()->for($this->instansi)->create();

    $jadwalA = Jadwal::factory()->for($karyawanA)->for($shift)->create(['tanggal' => '2026-08-01']);
    $jadwalB = Jadwal::factory()->for($karyawanB)->for($shift)
        ->create(['tanggal' => '2026-08-02', 'keterangan' => 'Otomatis dari generator jadwal bulanan']);

    Jadwal::factory()->libur()->for($karyawanA)->create(['tanggal' => '2026-08-02']);

    $tukar = TukarJadwal::factory()
        ->create(['jadwal_id' => $jadwalA->id, 'jadwal_tujuan_id' => $jadwalB->id]);

    $tukar->approveAndSwap($this->admin);

    expect($jadwalB->fresh()->keterangan)->toBe('Otomatis dari generator jadwal bulanan');
});

it('mode tukar: jejak di-append, keterangan lama tidak hilang', function () {
    $karyawanA = Karyawan::factory()->for($this->instansi)->create();
    $karyawanB = Karyawan::factory()->for($this->instansi)->create();
    $shift = Shift::factory()->for($this->instansi)->create();

    HariLibur::create([
        'instansi_id' => $this->instansi->id, 'tanggal' => '2026-08-02',
        'nama' => 'HUT RI', 'is_cuti_bersama' => false,
    ]);

    $jadwalA = Jadwal::factory()->for($karyawanA)->for($shift)->create(['tanggal' => '2026-08-01']);
    $jadwalB = Jadwal::factory()->for($karyawanB)->for($shift)
        ->create(['tanggal' => '2026-08-02', 'keterangan' => 'Otomatis dari generator jadwal bulanan']);

    Jadwal::factory()->liburNasional()->for($karyawanA)->create(['tanggal' => '2026-08-02']);

    $tukar = TukarJadwal::factory()
        ->create(['jadwal_id' => $jadwalA->id, 'jadwal_tujuan_id' => $jadwalB->id]);

    $tukar->approveAndSwap($this->admin);

    expect($jadwalB->fresh()->keterangan)
        ->toContain('Otomatis dari generator jadwal bulanan')
        ->toContain('HUT RI');
});

it('mode pindah: baris libur nasional ditimpa, flag-nya tidak ikut terbawa ke baris kerja', function () {
    $karyawan = Karyawan::factory()->for($this->instansi)->create();
    $shift = Shift::factory()->for($this->instansi)->create();

    HariLibur::create([
        'instansi_id' => $this->instansi->id, 'tanggal' => '2026-08-05',
        'nama' => 'HUT RI', 'is_cuti_bersama' => false,
    ]);

    $jadwalKerja = Jadwal::factory()->for($karyawan)->for($shift)
        ->create(['tanggal' => '2026-08-01', 'jenis' => Jadwal::JENIS_REGULER]);

    $liburNasional = Jadwal::factory()->liburNasional()->for($karyawan)
        ->create(['tanggal' => '2026-08-05']);

    $tukar = TukarJadwal::factory()
        ->create(['jadwal_id' => $jadwalKerja->id, 'tanggal_baru' => '2026-08-05']);

    $tukar->approveAndSwap($this->admin);

    // Baris yang jadi hari KERJA: flag wajib false, jejaknya tersimpan
    expect($liburNasional->fresh()->jenis)->toBe(Jadwal::JENIS_REGULER)
        ->and($liburNasional->fresh()->shift_id)->toBe($shift->id)
        ->and($liburNasional->fresh()->libur_nasional)->toBeFalse()
        ->and($liburNasional->fresh()->keterangan)->toContain('HUT RI');

    // Baris libur yang lahir di tanggal asal: ada KARENA tukar, bukan karena
    // hari libur — flag-nya false.
    expect($jadwalKerja->fresh()->jenis)->toBe(Jadwal::JENIS_LIBUR)
        ->and($jadwalKerja->fresh()->shift_id)->toBeNull()
        ->and($jadwalKerja->fresh()->libur_nasional)->toBeFalse()
        ->and($jadwalKerja->fresh()->tanggal->toDateString())->toBe('2026-08-01');
});

it('liburNasionalYangTerdampak hanya menghitung baris libur nasional, bukan libur mingguan', function () {
    $karyawanA = Karyawan::factory()->for($this->instansi)->create(['nama' => 'Si Pengaju']);
    $karyawanB = Karyawan::factory()->for($this->instansi)->create();
    $shift = Shift::factory()->for($this->instansi)->create();

    HariLibur::create([
        'instansi_id' => $this->instansi->id, 'tanggal' => '2026-08-02',
        'nama' => 'HUT RI', 'is_cuti_bersama' => false,
    ]);

    $jadwalA = Jadwal::factory()->for($karyawanA)->for($shift)->create(['tanggal' => '2026-08-01']);
    $jadwalB = Jadwal::factory()->for($karyawanB)->for($shift)->create(['tanggal' => '2026-08-02']);

    Jadwal::factory()->liburNasional()->for($karyawanA)->create(['tanggal' => '2026-08-02']);
    Jadwal::factory()->libur()->for($karyawanB)->create(['tanggal' => '2026-08-01']);

    $tukar = TukarJadwal::factory()
        ->create(['jadwal_id' => $jadwalA->id, 'jadwal_tujuan_id' => $jadwalB->id]);

    $terdampak = $tukar->liburNasionalYangTerdampak();

    expect($terdampak)->toHaveCount(1)
        ->and($terdampak[0]['nama_karyawan'])->toBe('Si Pengaju')
        ->and($terdampak[0]['nama_libur'])->toBe('HUT RI')
        ->and($tukar->ringkasanLiburNasionalTerdampak())->toContain('HUT RI');
});

it('liburNasionalYangTerdampak kosong kalau tidak ada libur nasional yang terlibat', function () {
    $karyawan = Karyawan::factory()->for($this->instansi)->create();
    $shift = Shift::factory()->for($this->instansi)->create();

    $jadwalKerja = Jadwal::factory()->for($karyawan)->for($shift)->create(['tanggal' => '2026-08-01']);
    Jadwal::factory()->libur()->for($karyawan)->create(['tanggal' => '2026-08-05']);

    $tukar = TukarJadwal::factory()
        ->create(['jadwal_id' => $jadwalKerja->id, 'tanggal_baru' => '2026-08-05']);

    expect($tukar->liburNasionalYangTerdampak())->toBeEmpty()
        ->and($tukar->ringkasanLiburNasionalTerdampak())->toBeNull();
});

// ── approvePaksa (2 Des 2026) ────────────────────────────────────────────

it('approvePaksa menukar jadwal tanpa rekan merespons', function () {
    $karyawanA = Karyawan::factory()->for($this->instansi)->create();
    $karyawanB = Karyawan::factory()->for($this->instansi)->create();
    $shift = Shift::factory()->for($this->instansi)->create();

    $jadwalA = Jadwal::factory()->for($karyawanA)->for($shift)->create(['tanggal' => '2026-08-01']);
    $jadwalB = Jadwal::factory()->for($karyawanB)->for($shift)->create(['tanggal' => '2026-08-02']);

    $tukar = TukarJadwal::factory()->create([
        'jadwal_id' => $jadwalA->id,
        'jadwal_tujuan_id' => $jadwalB->id,
        'status' => 'menunggu_rekan',
    ]);

    // Kasusnya: dua karyawan sudah sepakat di luar sistem, lalu menghubungi
    // admin. Tanpa ini pengajuan menggantung sampai rekan membuka aplikasi.
    $tukar->approvePaksa($this->admin, 'konfirmasi WhatsApp 2 Des');

    expect($jadwalA->fresh()->karyawan_id)->toBe($karyawanB->id)
        ->and($jadwalB->fresh()->karyawan_id)->toBe($karyawanA->id)
        ->and($tukar->fresh()->status)->toBe('approved');
});

it('approvePaksa meninggalkan jejak di catatan approval', function () {
    $karyawanA = Karyawan::factory()->for($this->instansi)->create();
    $karyawanB = Karyawan::factory()->for($this->instansi)->create();
    $shift = Shift::factory()->for($this->instansi)->create();

    $jadwalA = Jadwal::factory()->for($karyawanA)->for($shift)->create(['tanggal' => '2026-08-01']);
    $jadwalB = Jadwal::factory()->for($karyawanB)->for($shift)->create(['tanggal' => '2026-08-02']);

    $tukar = TukarJadwal::factory()->create([
        'jadwal_id' => $jadwalA->id,
        'jadwal_tujuan_id' => $jadwalB->id,
        'status' => 'menunggu_rekan',
    ]);

    $tukar->approvePaksa($this->admin, 'konfirmasi WhatsApp 2 Des');

    $tukar->refresh();

    // Admin memindahkan jadwal orang tanpa orang itu menekan setuju, jadi
    // jejaknya harus jelas kalau rekan protes belakangan.
    expect($tukar->catatan_approval)->toContain('Disetujui paksa admin')
        ->and($tukar->catatan_approval)->toContain('konfirmasi WhatsApp 2 Des')
        ->and($tukar->approved_by)->toBe($this->admin->id)
        // SENGAJA null: rekan tidak pernah merespons, dan membedakannya
        // dari yang benar-benar menyetujui itu yang penting.
        ->and($tukar->direspon_oleh_rekan_id)->toBeNull();
});

it('approvePaksa ditolak kalau status bukan menunggu_rekan', function () {
    $tukar = TukarJadwal::factory()
        ->modePindah()
        ->create(['status' => 'menunggu_admin']);

    expect(fn () => $tukar->approvePaksa($this->admin, 'test'))
        ->toThrow(\App\Exceptions\TukarJadwalKonflikException::class);

    expect($tukar->fresh()->status)->toBe('menunggu_admin');
});

it('approvePaksa mengembalikan status ke menunggu_rekan kalau swap gagal', function () {
    $karyawanA = Karyawan::factory()->for($this->instansi)->create();
    $karyawanB = Karyawan::factory()->for($this->instansi)->create();
    $shift = Shift::factory()->for($this->instansi)->create();

    $jadwalA = Jadwal::factory()->for($karyawanA)->for($shift)->create(['tanggal' => '2026-08-01']);
    $jadwalB = Jadwal::factory()->for($karyawanB)->for($shift)->create(['tanggal' => '2026-08-02']);

    // karyawanB sudah punya jadwal KERJA di tanggal pasangannya — swap
    // ditolak approveAndSwap().
    Jadwal::factory()->for($karyawanB)->for($shift)->create(['tanggal' => '2026-08-01']);

    $tukar = TukarJadwal::factory()->create([
        'jadwal_id' => $jadwalA->id,
        'jadwal_tujuan_id' => $jadwalB->id,
        'status' => 'menunggu_rekan',
    ]);

    expect(fn () => $tukar->approvePaksa($this->admin, 'test'))->toThrow(\Exception::class);

    // Status dinaikkan ke menunggu_admin sebelum swap, dan itu TIDAK ikut
    // rollback transaksi swap — jadi harus dikembalikan sendiri. Tanpa itu
    // pengajuan tertinggal di menunggu_admin padahal rekan belum merespons.
    expect($tukar->fresh()->status)->toBe('menunggu_rekan')
        ->and($jadwalA->fresh()->karyawan_id)->toBe($karyawanA->id);
});
