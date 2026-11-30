<?php

use App\Models\Instansi;
use App\Models\JenisCuti;
use App\Models\Karyawan;
use App\Models\KuotaCuti;
use App\Support\PemberiKuotaCuti;
use Carbon\Carbon;

// ── hitungKuota(): rumusnya sendiri ──────────────────────────────────────
//
// Diuji terpisah dari generator supaya kasus-kasus batasnya murah ditulis.
// Plafon 6 = default_kuota Cuti Tahunan yang semesteran.

/** @param array{0:int,1:int} $harapan [semester 1, semester 2] */
function harapkanKuota(string $bergabung, int $tahun, array $harapan): void
{
    $tanggal = Carbon::parse($bergabung);

    expect(PemberiKuotaCuti::hitungKuota($tanggal, $tahun, 1, 6))->toBe($harapan[0])
        ->and(PemberiKuotaCuti::hitungKuota($tanggal, $tahun, 2, 6))->toBe($harapan[1]);
}

it('belum berhak sama sekali di tahun pertama', function () {
    harapkanKuota('2026-03-15', 2026, [0, 0]);
});

it('masuk Maret: semester 1 empat hari (Mar-Jun), semester 2 penuh', function () {
    // Kasus yang dipakai pihak RS saat menjelaskan aturannya.
    harapkanKuota('2026-03-15', 2027, [4, 6]);
});

it('tanggal dalam bulan tidak berpengaruh, hanya bulannya', function () {
    // Masuk 1 Maret dan 31 Maret sama-sama berhak mulai 1 Maret.
    expect(PemberiKuotaCuti::hitungKuota(Carbon::parse('2026-03-01'), 2027, 1, 6))
        ->toBe(PemberiKuotaCuti::hitungKuota(Carbon::parse('2026-03-31'), 2027, 1, 6));
});

it('masuk Januari: dua semester penuh di tahun berhak', function () {
    harapkanKuota('2026-01-01', 2027, [6, 6]);
});

it('masuk Agustus: semester 1 nol, semester 2 lima hari (Agu-Des)', function () {
    harapkanKuota('2026-08-10', 2027, [0, 5]);
});

it('masuk Desember: semester 2 cuma satu hari', function () {
    harapkanKuota('2026-12-31', 2027, [0, 1]);
});

it('masuk Juni: semester 1 satu hari, batas persis sebelum pergantian semester', function () {
    harapkanKuota('2026-06-20', 2027, [1, 6]);
});

it('masuk Juli: semester 1 nol, semester 2 penuh — batas persis sesudahnya', function () {
    harapkanKuota('2026-07-01', 2027, [0, 6]);
});

it('tahun-tahun sesudah tahun berhak selalu penuh', function () {
    harapkanKuota('2026-08-10', 2028, [6, 6]);
    harapkanKuota('2026-12-31', 2030, [6, 6]);
});

it('plafon membatasi: jenis tahunan dengan plafon 12 tidak melebihi 12', function () {
    // semester 0 = rentang Januari-Desember, 12 bulan.
    expect(PemberiKuotaCuti::hitungKuota(Carbon::parse('2026-01-01'), 2027, 0, 12))->toBe(12)
        ->and(PemberiKuotaCuti::hitungKuota(Carbon::parse('2026-01-01'), 2027, 0, 6))->toBe(6);
});

it('jenis tahunan menghitung dari bulan berhak sampai Desember', function () {
    // Masuk Oktober -> berhak Okt 2027 -> Okt, Nov, Des = 3 hari.
    expect(PemberiKuotaCuti::hitungKuota(Carbon::parse('2026-10-05'), 2027, 0, 12))->toBe(3);
});

// ── Generator ────────────────────────────────────────────────────────────

beforeEach(function () {
    $this->instansi = Instansi::factory()->create();

    $this->tahunan = JenisCuti::factory()->create([
        'nama' => 'Cuti Tahunan',
        'periode_kuota' => JenisCuti::PERIODE_SEMESTERAN,
        'default_kuota' => 6,
        'potong_kuota' => true,
        'is_active' => true,
    ]);
});

it('membuat baris untuk karyawan yang sudah berhak, dua semester sekaligus', function () {
    $karyawan = Karyawan::factory()->create([
        'instansi_id' => $this->instansi->id,
        'tanggal_bergabung' => '2026-03-15',
    ]);

    $hasil = PemberiKuotaCuti::untuk(2027);

    expect($hasil->dibuat)->toBe(2)
        ->and($hasil->totalHari)->toBe(10);

    expect(KuotaCuti::untuk($karyawan->id, $this->tahunan->id, 2027, 1)->kuota)->toBe(4)
        ->and(KuotaCuti::untuk($karyawan->id, $this->tahunan->id, 2027, 2)->kuota)->toBe(6);
});

it('TIDAK membuat baris untuk periode yang belum berhak', function () {
    $karyawan = Karyawan::factory()->create([
        'instansi_id' => $this->instansi->id,
        'tanggal_bergabung' => '2026-08-10',
    ]);

    $hasil = PemberiKuotaCuti::untuk(2027);

    // Ketiadaan baris = belum berhak. Baris berkuota 0 akan berarti
    // "berhak tapi habis" — dua keadaan yang tidak boleh disamakan.
    expect($hasil->dibuat)->toBe(1)
        ->and($hasil->belumBerhak)->toBe(1)
        ->and(KuotaCuti::untuk($karyawan->id, $this->tahunan->id, 2027, 1))->toBeNull()
        ->and(KuotaCuti::untuk($karyawan->id, $this->tahunan->id, 2027, 2)->kuota)->toBe(5);
});

it('idempoten: dijalankan dua kali tidak menambah apa pun', function () {
    Karyawan::factory()->create([
        'instansi_id' => $this->instansi->id,
        'tanggal_bergabung' => '2026-01-01',
    ]);

    PemberiKuotaCuti::untuk(2027);
    $kedua = PemberiKuotaCuti::untuk(2027);

    expect($kedua->dibuat)->toBe(0)
        ->and($kedua->sudahAda)->toBe(2)
        ->and(KuotaCuti::count())->toBe(2);
});

it('tidak menimpa kuota yang sudah ditimpa admin', function () {
    $karyawan = Karyawan::factory()->create([
        'instansi_id' => $this->instansi->id,
        'tanggal_bergabung' => '2026-03-15',
    ]);

    // Admin memberi kelonggaran 6 hari di semester 1, padahal rumus bilang 4.
    KuotaCuti::create([
        'karyawan_id' => $karyawan->id,
        'jenis_cuti_id' => $this->tahunan->id,
        'tahun' => 2027,
        'semester' => 1,
        'kuota' => 6,
        'terpakai' => 2,
    ]);

    PemberiKuotaCuti::untuk(2027);

    // Menjalankan ulang generator tidak boleh membatalkan keputusan admin,
    // dan tidak boleh menghapus `terpakai` yang sudah tercatat.
    $kuota = KuotaCuti::untuk($karyawan->id, $this->tahunan->id, 2027, 1);
    expect($kuota->kuota)->toBe(6)
        ->and($kuota->terpakai)->toBe(2);
});

it('dry-run tidak menulis apa pun tapi tetap menghitung', function () {
    Karyawan::factory()->create([
        'instansi_id' => $this->instansi->id,
        'tanggal_bergabung' => '2026-01-01',
    ]);

    $hasil = PemberiKuotaCuti::untuk(2027, dryRun: true);

    expect($hasil->dibuat)->toBe(2)
        ->and($hasil->totalHari)->toBe(12)
        ->and(KuotaCuti::count())->toBe(0);
});

it('bisa dibatasi ke satu semester saja', function () {
    $karyawan = Karyawan::factory()->create([
        'instansi_id' => $this->instansi->id,
        'tanggal_bergabung' => '2026-01-01',
    ]);

    PemberiKuotaCuti::untuk(2027, semester: 2);

    expect(KuotaCuti::untuk($karyawan->id, $this->tahunan->id, 2027, 1))->toBeNull()
        ->and(KuotaCuti::untuk($karyawan->id, $this->tahunan->id, 2027, 2))->not->toBeNull();
});

it('melewati jenis cuti yang tidak memotong kuota', function () {
    JenisCuti::factory()->create([
        'nama' => 'Cuti Sakit',
        'periode_kuota' => JenisCuti::PERIODE_TAHUNAN,
        'default_kuota' => 0,
        'potong_kuota' => false,
        'is_active' => true,
    ]);

    Karyawan::factory()->create([
        'instansi_id' => $this->instansi->id,
        'tanggal_bergabung' => '2026-01-01',
    ]);

    PemberiKuotaCuti::untuk(2027);

    // Cuti sakit tidak berkuota, jadi tidak ada baris untuknya sama sekali.
    expect(KuotaCuti::where('jenis_cuti_id', '!=', $this->tahunan->id)->count())->toBe(0);
});

it('karyawan tanpa tanggal_bergabung dikumpulkan sebagai anomali', function () {
    $karyawan = Karyawan::factory()->create([
        'instansi_id' => $this->instansi->id,
        'tanggal_bergabung' => null,
        'nama' => 'Tanpa Tanggal Masuk',
    ]);

    $hasil = PemberiKuotaCuti::untuk(2027);

    expect($hasil->tanpaTanggalBergabung)->toHaveCount(1)
        ->and($hasil->tanpaTanggalBergabung[0]->nama)->toBe('Tanpa Tanggal Masuk')
        ->and($hasil->adaAnomali())->toBeTrue()
        ->and(KuotaCuti::where('karyawan_id', $karyawan->id)->exists())->toBeFalse();
});

it('karyawan nonaktif dilewati', function () {
    Karyawan::factory()->create([
        'instansi_id' => $this->instansi->id,
        'tanggal_bergabung' => '2026-01-01',
        'is_active' => false,
    ]);

    expect(PemberiKuotaCuti::untuk(2027)->dibuat)->toBe(0);
});
