<?php

use App\Models\HariLibur;
use App\Models\Instansi;
use App\Models\Jadwal;
use App\Models\Karyawan;
use App\Models\KaryawanPolaRotasi;
use App\Models\PolaRotasi;
use App\Models\Shift;
use App\Support\TerapkanHariLibur;

beforeEach(function () {
    $this->instansi = Instansi::factory()->create();
    $this->shift = Shift::factory()->create(['instansi_id' => $this->instansi->id]);

    $this->libur = HariLibur::create([
        'instansi_id' => $this->instansi->id,
        'tanggal' => '2027-01-13',
        'nama' => 'HUT RI',
        'is_cuti_bersama' => false,
    ]);
});

function jadwalDi(string $tanggal, array $atribut = []): Jadwal
{
    return Jadwal::factory()->create(array_merge([
        'tanggal' => $tanggal,
        'jenis' => Jadwal::JENIS_REGULER,
        'sumber' => 'generate',
    ], $atribut));
}

it('mengubah baris generate jadi libur nasional', function () {
    $karyawan = Karyawan::factory()->create(['instansi_id' => $this->instansi->id]);
    $jadwal = jadwalDi('2027-01-13', [
        'karyawan_id' => $karyawan->id,
        'shift_id' => $this->shift->id,
    ]);

    $hasil = TerapkanHariLibur::untuk($this->libur);

    expect($hasil->diubah)->toBe(1);

    $jadwal->refresh();
    expect($jadwal->jenis)->toBe(Jadwal::JENIS_LIBUR)
        ->and($jadwal->shift_id)->toBeNull()
        ->and($jadwal->libur_nasional)->toBeTrue()
        ->and($jadwal->keterangan)->toContain('HUT RI');
});

it('TIDAK menyentuh baris manual — hasil TukarJadwal yang sudah disetujui', function () {
    $karyawan = Karyawan::factory()->create([
        'instansi_id' => $this->instansi->id,
        'nama' => 'Si Pindah Jadwal',
    ]);
    $jadwal = jadwalDi('2027-01-13', [
        'karyawan_id' => $karyawan->id,
        'shift_id' => $this->shift->id,
        'sumber' => 'manual',
    ]);

    $hasil = TerapkanHariLibur::untuk($this->libur);

    expect($hasil->diubah)->toBe(0)
        ->and($hasil->dilewatiManual)->toHaveCount(1)
        ->and($hasil->dilewatiManual[0]->nama)->toBe('Si Pindah Jadwal')
        ->and($jadwal->fresh()->jenis)->toBe(Jadwal::JENIS_REGULER);
});

it('TIDAK menyentuh cuti yang sudah disetujui', function () {
    // Barisnya bersumber 'generate' (disinkronkan afterApprove), jadi lolos
    // saringan manual. Menimpanya menghapus cuti dari jadwal sementara
    // KuotaCuti.terpakai sudah dipotong.
    $karyawan = Karyawan::factory()->create(['instansi_id' => $this->instansi->id]);
    $jadwal = jadwalDi('2027-01-13', [
        'karyawan_id' => $karyawan->id,
        'shift_id' => null,
        'jenis' => Jadwal::JENIS_CUTI,
    ]);

    $hasil = TerapkanHariLibur::untuk($this->libur);

    expect($hasil->diubah)->toBe(0)
        ->and($hasil->dilewatiCutiDinas)->toHaveCount(1)
        ->and($jadwal->fresh()->jenis)->toBe(Jadwal::JENIS_CUTI);
});

it('TIDAK menyentuh karyawan yang polanya berlaku saat libur nasional', function () {
    $pola = PolaRotasi::factory()->create([
        'instansi_id' => $this->instansi->id,
        'unit_kerja' => 'IGD',
        'berlaku_saat_libur_nasional' => true,
        'langkah' => [['shift_id' => $this->shift->id, 'libur' => false]],
    ]);

    $karyawan = Karyawan::factory()->rotasi()->create([
        'instansi_id' => $this->instansi->id,
        'unit_kerja' => 'IGD',
        'nama' => 'Perawat IGD',
    ]);

    KaryawanPolaRotasi::factory()->create([
        'karyawan_id' => $karyawan->id,
        'pola_rotasi_id' => $pola->id,
        'tanggal_mulai' => '2027-01-01',
        'tanggal_berakhir' => null,
    ]);

    $jadwal = jadwalDi('2027-01-13', [
        'karyawan_id' => $karyawan->id,
        'shift_id' => $this->shift->id,
        'jenis' => Jadwal::JENIS_PIKET,
    ]);

    $hasil = TerapkanHariLibur::untuk($this->libur);

    expect($hasil->diubah)->toBe(0)
        ->and($hasil->dilewatiTetapMasuk)->toHaveCount(1)
        ->and($hasil->dilewatiTetapMasuk[0]->nama)->toBe('Perawat IGD')
        ->and($jadwal->fresh()->jenis)->toBe(Jadwal::JENIS_PIKET);
});

it('menghitung baris yang sudah libur, tidak mengubahnya', function () {
    $karyawan = Karyawan::factory()->create(['instansi_id' => $this->instansi->id]);
    jadwalDi('2027-01-13', [
        'karyawan_id' => $karyawan->id,
        'shift_id' => null,
        'jenis' => Jadwal::JENIS_LIBUR,
    ]);

    $hasil = TerapkanHariLibur::untuk($this->libur);

    expect($hasil->diubah)->toBe(0)
        ->and($hasil->sudahLibur)->toBe(1);
});

it('cuti bersama tidak meliburkan siapa pun', function () {
    $cutiBersama = HariLibur::create([
        'instansi_id' => $this->instansi->id,
        'tanggal' => '2027-01-20',
        'nama' => 'Cuti Bersama',
        'is_cuti_bersama' => true,
    ]);

    $karyawan = Karyawan::factory()->create(['instansi_id' => $this->instansi->id]);
    $jadwal = jadwalDi('2027-01-20', [
        'karyawan_id' => $karyawan->id,
        'shift_id' => $this->shift->id,
    ]);

    $hasil = TerapkanHariLibur::untuk($cutiBersama);

    expect($hasil->diubah)->toBe(0)
        ->and($jadwal->fresh()->jenis)->toBe(Jadwal::JENIS_REGULER);
});

it('tidak menyentuh karyawan instansi lain', function () {
    $instansiLain = Instansi::factory()->create();
    $karyawanLain = Karyawan::factory()->create(['instansi_id' => $instansiLain->id]);
    $jadwal = jadwalDi('2027-01-13', [
        'karyawan_id' => $karyawanLain->id,
        'shift_id' => Shift::factory()->create(['instansi_id' => $instansiLain->id])->id,
    ]);

    $hasil = TerapkanHariLibur::untuk($this->libur);

    expect($hasil->diubah)->toBe(0)
        ->and($jadwal->fresh()->jenis)->toBe(Jadwal::JENIS_REGULER);
});

it('dry-run menghitung tanpa menulis', function () {
    $karyawan = Karyawan::factory()->create(['instansi_id' => $this->instansi->id]);
    $jadwal = jadwalDi('2027-01-13', [
        'karyawan_id' => $karyawan->id,
        'shift_id' => $this->shift->id,
    ]);

    $hasil = TerapkanHariLibur::untuk($this->libur, dryRun: true);

    expect($hasil->diubah)->toBe(1)
        ->and($jadwal->fresh()->jenis)->toBe(Jadwal::JENIS_REGULER);
});
