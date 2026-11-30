<?php

use App\Models\Absensi;
use App\Models\Cuti;
use App\Models\Instansi;
use App\Models\Jadwal;
use App\Models\JenisCuti;
use App\Models\Karyawan;
use App\Models\KaryawanShift;
use App\Models\QrInstansi;
use App\Models\Shift;
use App\Models\User;
use App\Notifications\AbsenTerlambat;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

afterEach(function () {
    Carbon::setTestNow(); // pastikan freeze time nggak bocor ke test lain
});

function loginSebagai(Karyawan $karyawan): void
{
    Sanctum::actingAs($karyawan, ['*']);
}

function buatInstansiDenganTitik(): Instansi
{
    return Instansi::factory()->create([
        'latitude' => -6.9800000,
        'longitude' => 110.4000000,
        'radius_meter' => 100,
    ]);
}
function requestPulang(): array
{
    return [
        'latitude'    => -6.9800000,
        'longitude'   => 110.4000000,
        'foto_pulang' => UploadedFile::fake()->image('pulang.jpg'),
    ];
}

describe('pulang: shift malam & jendela dua hari', function () {
    beforeEach(function () {
        Storage::fake('public');

        $this->instansi = buatInstansiDenganTitik();
        $this->karyawan = Karyawan::factory()->umum()->create(['instansi_id' => $this->instansi->id]);
        $this->shiftMalam = Shift::factory()->create([
            'instansi_id' => $this->instansi->id,
            'nama_shift'  => 'Malam',
            'jam_masuk'   => '22:00:00',
            'jam_pulang'  => '07:00:00',
        ]);

        loginSebagai($this->karyawan);
    });

    it('shift malam bisa absen pulang di pagi hari berikutnya', function () {
        $absensi = Absensi::factory()->create([
            'karyawan_id'  => $this->karyawan->id,
            'shift_id'     => $this->shiftMalam->id,
            'tanggal'      => '2026-10-06',
            'waktu_masuk'  => Carbon::parse('2026-10-06 21:55:00'),
            'waktu_pulang' => null,
        ]);

        $this->travelTo(Carbon::parse('2026-10-07 07:05:00'));

        $this->postJson('/api/absensi/pulang', requestPulang())
            ->assertSuccessful()
            ->assertJsonPath('success', true);

        expect($absensi->fresh()->waktu_pulang)->not->toBeNull();
    });

    it('memilih absensi terbuka terbaru jika ada dua baris terbuka', function () {
        $lama = Absensi::factory()->create([
            'karyawan_id'  => $this->karyawan->id,
            'shift_id'     => $this->shiftMalam->id,
            'tanggal'      => '2026-10-06',
            'waktu_masuk'  => Carbon::parse('2026-10-06 21:55:00'),
            'waktu_pulang' => null,
        ]);
        $baru = Absensi::factory()->create([
            'karyawan_id'  => $this->karyawan->id,
            'shift_id'     => $this->shiftMalam->id,
            'tanggal'      => '2026-10-07',
            'waktu_masuk'  => Carbon::parse('2026-10-07 21:55:00'),
            'waktu_pulang' => null,
        ]);

        // Dua-duanya masuk jendela (6 & 7 Okt) sehingga urutan benar-benar diuji
        $this->travelTo(Carbon::parse('2026-10-07 23:00:00'));

        $this->postJson('/api/absensi/pulang', requestPulang())->assertSuccessful();

        expect($baru->fresh()->waktu_pulang)->not->toBeNull()
            ->and($lama->fresh()->waktu_pulang)->toBeNull();
    });

    it('menolak pulang kalau absen masuk di luar jendela dua hari', function () {
        Absensi::factory()->create([
            'karyawan_id'  => $this->karyawan->id,
            'shift_id'     => $this->shiftMalam->id,
            'tanggal'      => '2026-10-03',
            'waktu_masuk'  => Carbon::parse('2026-10-03 21:55:00'),
            'waktu_pulang' => null,
        ]);

        $this->travelTo(Carbon::parse('2026-10-07 07:05:00'));

        $this->postJson('/api/absensi/pulang', requestPulang())
            ->assertStatus(422)
            ->assertJsonPath('message', 'Anda belum melakukan absen masuk hari ini.');
    });

    it('menolak pulang kedua dengan pesan sudah pulang', function () {
        Absensi::factory()->create([
            'karyawan_id'  => $this->karyawan->id,
            'shift_id'     => $this->shiftMalam->id,
            'tanggal'      => '2026-10-07',
            'waktu_masuk'  => Carbon::parse('2026-10-07 21:55:00'),
            'waktu_pulang' => Carbon::parse('2026-10-08 07:00:00'),
        ]);

        $this->travelTo(Carbon::parse('2026-10-08 07:30:00'));

        $this->postJson('/api/absensi/pulang', requestPulang())
            ->assertStatus(422)
            ->assertJsonPath('message', 'Anda sudah melakukan absen pulang.');
    });
});


describe('status() & masuk(): sesi terbuka shift malam (fase 57)', function () {
    beforeEach(function () {
        Storage::fake('public');

        $this->instansi = buatInstansiDenganTitik();
        $this->karyawan = Karyawan::factory()->umum()->create(['instansi_id' => $this->instansi->id]);
        $this->shiftMalam = Shift::factory()->create([
            'instansi_id' => $this->instansi->id,
            'nama_shift'  => 'Malam',
            'jam_masuk'   => '22:00:00',
            'jam_pulang'  => '07:00:00',
        ]);
        $this->qr = QrInstansi::factory()->create(['instansi_id' => $this->instansi->id]);

        loginSebagai($this->karyawan);
    });

    // ── status() ──────────────────────────────────────────────────────

    it('status: mendeteksi sesi kemarin yang masih terbuka (shift malam belum pulang)', function () {
        Absensi::factory()->create([
            'karyawan_id'  => $this->karyawan->id,
            'shift_id'     => $this->shiftMalam->id,
            'tanggal'      => '2026-10-06',
            'waktu_masuk'  => Carbon::parse('2026-10-06 21:55:00'),
            'waktu_pulang' => null,
        ]);

        $this->travelTo(Carbon::parse('2026-10-07 07:05:00'));

        $this->getJson('/api/absensi/status')
            ->assertOk()
            ->assertJsonPath('data.sudah_masuk', true)
            ->assertJsonPath('data.sudah_pulang', false);
    });

    it('status: fallback ke baris hari ini kalau tidak ada sesi terbuka (sudah lengkap masuk+pulang)', function () {
        Absensi::factory()->create([
            'karyawan_id'  => $this->karyawan->id,
            'shift_id'     => $this->shiftMalam->id,
            'tanggal'      => today(),
            'waktu_masuk'  => today()->setTime(7, 30),
            'waktu_pulang' => today()->setTime(16, 0),
        ]);

        $this->getJson('/api/absensi/status')
            ->assertOk()
            ->assertJsonPath('data.sudah_masuk', true)
            ->assertJsonPath('data.sudah_pulang', true);
    });

    it('status: tidak keliru pakai sesi terbuka yang sudah di luar jendela kemarin-hari ini', function () {
        // Sesi terbuka 3 hari lalu — di luar jendela, tidak boleh dianggap "sedang berjalan"
        Absensi::factory()->create([
            'karyawan_id'  => $this->karyawan->id,
            'shift_id'     => $this->shiftMalam->id,
            'tanggal'      => today()->subDays(3),
            'waktu_masuk'  => today()->subDays(3)->setTime(21, 55),
            'waktu_pulang' => null,
        ]);

        $this->getJson('/api/absensi/status')
            ->assertOk()
            ->assertJsonPath('data.sudah_masuk', false)
            ->assertJsonPath('data.sudah_pulang', false);
    });

    // ── masuk() guard ─────────────────────────────────────────────────

    it('masuk: ditolak kalau masih ada sesi kemarin yang belum di-pulang-kan', function () {
        Absensi::factory()->create([
            'karyawan_id'  => $this->karyawan->id,
            'shift_id'     => $this->shiftMalam->id,
            'tanggal'      => today()->subDay(),
            'waktu_masuk'  => today()->subDay()->setTime(21, 55),
            'waktu_pulang' => null,
        ]);

        $this->postJson('/api/absensi/masuk', [
            'latitude'   => $this->instansi->latitude,
            'longitude'  => $this->instansi->longitude,
            'kode_qr'    => $this->qr->kode_qr,
            'foto_masuk' => UploadedFile::fake()->image('masuk.jpg'),
        ])->assertStatus(422)
            ->assertJsonPath('message', 'Anda masih memiliki sesi absen kemarin yang belum di-pulang-kan. Lakukan absen pulang terlebih dahulu.');

        // Guard harus mencegah SEBELUM insert — tidak ada baris baru untuk hari ini
        $this->assertDatabaseMissing('absensi', [
            'karyawan_id' => $this->karyawan->id,
            'tanggal'     => today()->toDateString(),
        ]);
    });

    it('masuk: tidak menolak kalau sesi kemarin sudah di-pulang-kan', function () {
        Absensi::factory()->create([
            'karyawan_id'  => $this->karyawan->id,
            'shift_id'     => $this->shiftMalam->id,
            'tanggal'      => today()->subDay(),
            'waktu_masuk'  => today()->subDay()->setTime(21, 55),
            'waktu_pulang' => today()->setTime(7, 0),
        ]);

        KaryawanShift::factory()->create([
            'karyawan_id'     => $this->karyawan->id,
            'shift_id'        => $this->shiftMalam->id,
            'tanggal_berlaku' => today()->subDay(),
        ]);

        $this->postJson('/api/absensi/masuk', [
            'latitude'   => $this->instansi->latitude,
            'longitude'  => $this->instansi->longitude,
            'kode_qr'    => $this->qr->kode_qr,
            'foto_masuk' => UploadedFile::fake()->image('masuk.jpg'),
        ])->assertOk();

        $this->assertDatabaseHas('absensi', [
            'karyawan_id' => $this->karyawan->id,
            'tanggal'     => today()->toDateString(),
        ]);
    });

    it('masuk: tidak menolak kalau tidak ada sesi kemarin sama sekali', function () {
        KaryawanShift::factory()->create([
            'karyawan_id'     => $this->karyawan->id,
            'shift_id'        => $this->shiftMalam->id,
            'tanggal_berlaku' => today()->subDay(),
        ]);

        $this->postJson('/api/absensi/masuk', [
            'latitude'   => $this->instansi->latitude,
            'longitude'  => $this->instansi->longitude,
            'kode_qr'    => $this->qr->kode_qr,
            'foto_masuk' => UploadedFile::fake()->image('masuk.jpg'),
        ])->assertOk();
    });
});


// ── status() ─────────────────────────────────────────────────────────────

it('status: belum ada absensi hari ini', function () {
    $karyawan = Karyawan::factory()->create();
    loginSebagai($karyawan);

    $this->getJson('/api/absensi/status')
        ->assertOk()
        ->assertJsonPath('data.sudah_masuk', false)
        ->assertJsonPath('data.sudah_pulang', false)
        ->assertJsonPath('data.absensi', null);
});

// ── masuk() — jalur sukses, karyawan tipe umum ──────────────────────────

it('masuk: berhasil untuk karyawan umum dalam radius, QR valid, tepat waktu', function () {
    Storage::fake('public');
    Notification::fake();
    Carbon::setTestNow(Carbon::parse('2026-07-23 07:15:00'));

    $instansi = buatInstansiDenganTitik();
    $shift = Shift::factory()->create(['instansi_id' => $instansi->id, 'jam_masuk' => '07:30:00']);
    $karyawan = Karyawan::factory()->umum()->create(['instansi_id' => $instansi->id]);
    KaryawanShift::factory()->create([
        'karyawan_id' => $karyawan->id,
        'shift_id' => $shift->id,
        'tanggal_berlaku' => today()->subDay(),
    ]);
    $qr = QrInstansi::factory()->create(['instansi_id' => $instansi->id]);

    loginSebagai($karyawan);

    $response = $this->postJson('/api/absensi/masuk', [
        'latitude' => $instansi->latitude,
        'longitude' => $instansi->longitude,
        'kode_qr' => $qr->kode_qr,
        'foto_masuk' => UploadedFile::fake()->image('masuk.jpg'),
    ]);

    $response->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.status', 'tepat_waktu')
        ->assertJsonPath('data.terlambat', null);

    $this->assertDatabaseHas('absensi', [
        'karyawan_id' => $karyawan->id,
        'shift_id' => $shift->id,
        'status' => 'tepat_waktu',
        'menit_terlambat' => 0,
    ]);

    Notification::assertNothingSent();
});

it('masuk: terlambat mengirim notifikasi AbsenTerlambat', function () {
    Storage::fake('public');
    Notification::fake();
    Carbon::setTestNow(Carbon::parse('2026-07-23 08:00:00'));

    $instansi = buatInstansiDenganTitik();
    $shift = Shift::factory()->create(['instansi_id' => $instansi->id, 'jam_masuk' => '07:30:00']);
    $karyawan = Karyawan::factory()->umum()->create(['instansi_id' => $instansi->id]);
    KaryawanShift::factory()->create([
        'karyawan_id' => $karyawan->id,
        'shift_id' => $shift->id,
        'tanggal_berlaku' => today()->subDay(),
    ]);
    $qr = QrInstansi::factory()->create(['instansi_id' => $instansi->id]);

    loginSebagai($karyawan);

    $this->postJson('/api/absensi/masuk', [
        'latitude' => $instansi->latitude,
        'longitude' => $instansi->longitude,
        'kode_qr' => $qr->kode_qr,
        'foto_masuk' => UploadedFile::fake()->image('masuk.jpg'),
    ])->assertOk()
        ->assertJsonPath('data.status', 'terlambat')
        ->assertJsonPath('data.terlambat', '30 menit');

    Notification::assertSentTo($karyawan, AbsenTerlambat::class);
});

// ── masuk() — validasi GPS & QR ─────────────────────────────────────────

it('masuk: ditolak kalau di luar radius instansi', function () {
    Storage::fake('public');

    $instansi = buatInstansiDenganTitik();
    $shift = Shift::factory()->create(['instansi_id' => $instansi->id]);
    $karyawan = Karyawan::factory()->umum()->create(['instansi_id' => $instansi->id]);
    KaryawanShift::factory()->create([
        'karyawan_id' => $karyawan->id,
        'shift_id' => $shift->id,
        'tanggal_berlaku' => today()->subDay(),
    ]);
    $qr = QrInstansi::factory()->create(['instansi_id' => $instansi->id]);

    loginSebagai($karyawan);

    $this->postJson('/api/absensi/masuk', [
        'latitude' => $instansi->latitude + 0.01, // ~1.1km, jauh di luar radius 100m
        'longitude' => $instansi->longitude,
        'kode_qr' => $qr->kode_qr,
        'foto_masuk' => UploadedFile::fake()->image('masuk.jpg'),
    ])->assertStatus(422)
        ->assertJsonStructure(['data' => ['jarak_meter']]);

    $this->assertDatabaseCount('absensi', 0);
});

it('masuk: ditolak kalau kode QR salah', function () {
    Storage::fake('public');

    $instansi = buatInstansiDenganTitik();
    $shift = Shift::factory()->create(['instansi_id' => $instansi->id]);
    $karyawan = Karyawan::factory()->umum()->create(['instansi_id' => $instansi->id]);
    KaryawanShift::factory()->create([
        'karyawan_id' => $karyawan->id,
        'shift_id' => $shift->id,
        'tanggal_berlaku' => today()->subDay(),
    ]);

    loginSebagai($karyawan);

    $this->postJson('/api/absensi/masuk', [
        'latitude' => $instansi->latitude,
        'longitude' => $instansi->longitude,
        'kode_qr' => 'KODE-NGACO',
        'foto_masuk' => UploadedFile::fake()->image('masuk.jpg'),
    ])->assertStatus(422)
        ->assertJsonPath('message', 'QR code tidak valid atau sudah kadaluarsa.');
});

it('masuk: ditolak kalau QR sudah expired', function () {
    Storage::fake('public');

    $instansi = buatInstansiDenganTitik();
    $shift = Shift::factory()->create(['instansi_id' => $instansi->id]);
    $karyawan = Karyawan::factory()->umum()->create(['instansi_id' => $instansi->id]);
    KaryawanShift::factory()->create([
        'karyawan_id' => $karyawan->id,
        'shift_id' => $shift->id,
        'tanggal_berlaku' => today()->subDay(),
    ]);
    $qr = QrInstansi::factory()->expired()->create(['instansi_id' => $instansi->id]);

    loginSebagai($karyawan);

    $this->postJson('/api/absensi/masuk', [
        'latitude' => $instansi->latitude,
        'longitude' => $instansi->longitude,
        'kode_qr' => $qr->kode_qr,
        'foto_masuk' => UploadedFile::fake()->image('masuk.jpg'),
    ])->assertStatus(422);
});

it('masuk: ditolak kalau sudah absen masuk hari ini', function () {
    Storage::fake('public');

    $instansi = buatInstansiDenganTitik();
    $shift = Shift::factory()->create(['instansi_id' => $instansi->id]);
    $karyawan = Karyawan::factory()->umum()->create(['instansi_id' => $instansi->id]);
    KaryawanShift::factory()->create([
        'karyawan_id' => $karyawan->id,
        'shift_id' => $shift->id,
        'tanggal_berlaku' => today()->subDay(),
    ]);
    $qr = QrInstansi::factory()->create(['instansi_id' => $instansi->id]);

    $karyawan->absensi()->create([
        'shift_id' => $shift->id,
        'tanggal' => today(),
        'waktu_masuk' => now(),
    ]);

    loginSebagai($karyawan);

    $this->postJson('/api/absensi/masuk', [
        'latitude' => $instansi->latitude,
        'longitude' => $instansi->longitude,
        'kode_qr' => $qr->kode_qr,
        'foto_masuk' => UploadedFile::fake()->image('masuk.jpg'),
    ])->assertStatus(422)
        ->assertJsonPath('message', 'Anda sudah melakukan absen masuk hari ini.');
});

// ── masuk() — fallback shift untuk karyawan rotasi ──────────────────────

it('masuk: karyawan rotasi pakai shift dari Jadwal hari ini (bukan KaryawanShift)', function () {
    Storage::fake('public');
    Carbon::setTestNow(Carbon::parse('2026-07-23 07:00:00'));

    $instansi = buatInstansiDenganTitik();
    $shift = Shift::factory()->create(['instansi_id' => $instansi->id, 'jam_masuk' => '07:00:00']);
    $karyawan = Karyawan::factory()->rotasi()->create(['instansi_id' => $instansi->id]);
    Jadwal::factory()->create([
        'karyawan_id' => $karyawan->id,
        'shift_id' => $shift->id,
        'tanggal' => today(),
        'jenis' => 'piket',
    ]);
    $qr = QrInstansi::factory()->create(['instansi_id' => $instansi->id]);

    loginSebagai($karyawan);

    $this->postJson('/api/absensi/masuk', [
        'latitude' => $instansi->latitude,
        'longitude' => $instansi->longitude,
        'kode_qr' => $qr->kode_qr,
        'foto_masuk' => UploadedFile::fake()->image('masuk.jpg'),
    ])->assertOk();

    $this->assertDatabaseHas('absensi', [
        'karyawan_id' => $karyawan->id,
        'shift_id' => $shift->id,
    ]);
});

it('masuk: karyawan rotasi tanpa Jadwal hari ini ditolak dengan pesan jelas', function () {
    Storage::fake('public');

    $instansi = buatInstansiDenganTitik();
    $karyawan = Karyawan::factory()->rotasi()->create(['instansi_id' => $instansi->id]);
    $qr = QrInstansi::factory()->create(['instansi_id' => $instansi->id]);

    loginSebagai($karyawan);

    $this->postJson('/api/absensi/masuk', [
        'latitude' => $instansi->latitude,
        'longitude' => $instansi->longitude,
        'kode_qr' => $qr->kode_qr,
        'foto_masuk' => UploadedFile::fake()->image('masuk.jpg'),
    ])->assertStatus(422)
        ->assertJsonPath('message', 'Tidak ada shift aktif untuk hari ini. Hubungi admin.');
});

// ── pulang() ─────────────────────────────────────────────────────────────

it('pulang: berhasil setelah absen masuk', function () {
    Storage::fake('public');

    $instansi = buatInstansiDenganTitik();
    $shift = Shift::factory()->create(['instansi_id' => $instansi->id]);
    $karyawan = Karyawan::factory()->umum()->create(['instansi_id' => $instansi->id]);

    $karyawan->absensi()->create([
        'shift_id' => $shift->id,
        'tanggal' => today(),
        'waktu_masuk' => today()->setTime(7, 30),
        'status' => 'tepat_waktu',
    ]);

    loginSebagai($karyawan);

    $this->postJson('/api/absensi/pulang', [
        'latitude' => $instansi->latitude,
        'longitude' => $instansi->longitude,
        'foto_pulang' => UploadedFile::fake()->image('pulang.jpg'),
    ])->assertOk()
        ->assertJsonPath('success', true);

    $this->assertDatabaseHas('absensi', [
        'karyawan_id' => $karyawan->id,
        'shift_id' => $shift->id,
    ]);
});

it('pulang: ditolak kalau belum absen masuk', function () {
    Storage::fake('public');
    $instansi = buatInstansiDenganTitik();
    $karyawan = Karyawan::factory()->umum()->create(['instansi_id' => $instansi->id]);

    loginSebagai($karyawan);

    $this->postJson('/api/absensi/pulang', [
        'latitude' => $instansi->latitude,
        'longitude' => $instansi->longitude,
        'foto_pulang' => UploadedFile::fake()->image('pulang.jpg'),
    ])->assertStatus(422)
        ->assertJsonPath('message', 'Anda belum melakukan absen masuk hari ini.');
});

it('pulang: ditolak kalau sudah absen pulang', function () {
    Storage::fake('public');
    $instansi = buatInstansiDenganTitik();
    $shift = Shift::factory()->create(['instansi_id' => $instansi->id]);
    $karyawan = Karyawan::factory()->umum()->create(['instansi_id' => $instansi->id]);

    $karyawan->absensi()->create([
        'shift_id' => $shift->id,
        'tanggal' => today(),
        'waktu_masuk' => today()->setTime(7, 30),
        'waktu_pulang' => today()->setTime(16, 0),
        'status' => 'tepat_waktu',
    ]);

    loginSebagai($karyawan);

    $this->postJson('/api/absensi/pulang', [
        'latitude' => $instansi->latitude,
        'longitude' => $instansi->longitude,
        'foto_pulang' => UploadedFile::fake()->image('pulang.jpg'),
    ])->assertStatus(422)
            ->assertJsonPath('message', 'Anda sudah melakukan absen pulang.');
});

it('absen masuk ditolak kalau hari ini sudah berstatus dinas', function () {
    Storage::fake('public');

    $instansi = buatInstansiDenganTitik();
    $karyawan = Karyawan::factory()->umum()->create(['instansi_id' => $instansi->id]);
    $qr = QrInstansi::factory()->create(['instansi_id' => $instansi->id]);

    Absensi::factory()->create([
        'karyawan_id' => $karyawan->id,
        'tanggal' => today(),
        'status' => 'dinas',
        'waktu_masuk' => null,
    ]);

    loginSebagai($karyawan);

    $this->postJson('/api/absensi/masuk', [
        'latitude' => $instansi->latitude,
        'longitude' => $instansi->longitude,
        'kode_qr' => $qr->kode_qr,
        'foto_masuk' => UploadedFile::fake()->image('masuk.jpg'),
    ])->assertStatus(422)
        ->assertJsonPath('message', 'Anda tercatat dinas hari ini.');
});

it('absen masuk ditolak kalau hari ini sudah berstatus cuti', function () {
    Storage::fake('public');

    $instansi = buatInstansiDenganTitik();
    $karyawan = Karyawan::factory()->umum()->create(['instansi_id' => $instansi->id]);
    $qr = QrInstansi::factory()->create(['instansi_id' => $instansi->id]);

    Absensi::factory()->create([
        'karyawan_id' => $karyawan->id,
        'tanggal' => today(),
        'status' => 'cuti',
        'waktu_masuk' => null,
    ]);

    loginSebagai($karyawan);

    $this->postJson('/api/absensi/masuk', [
        'latitude' => $instansi->latitude,
        'longitude' => $instansi->longitude,
        'kode_qr' => $qr->kode_qr,
        'foto_masuk' => UploadedFile::fake()->image('masuk.jpg'),
    ])->assertStatus(422)
        ->assertJsonPath('message', 'Anda tercatat cuti hari ini.');
});

it('masuk: race condition — insert kedua ditolak 422 bukan 500, foto orphan terhapus', function () {
    Storage::fake('public');

    $instansi = buatInstansiDenganTitik();
    $shift = Shift::factory()->create(['instansi_id' => $instansi->id]);
    $karyawan = Karyawan::factory()->umum()->create(['instansi_id' => $instansi->id]);
    KaryawanShift::factory()->create([
        'karyawan_id' => $karyawan->id,
        'shift_id' => $shift->id,
        'tanggal_berlaku' => today()->subDay(),
    ]);
    $qr = QrInstansi::factory()->create(['instansi_id' => $instansi->id]);

    loginSebagai($karyawan);

    // Simulasikan race condition: sisipkan row Absensi "dari request lain"
    // tepat sebelum insert asli terjadi — melewati pengecekan awal di controller
    // (yang tadi masih melihat belum ada row sama sekali), sehingga insert asli
    // kena unique constraint DB, bukan pengecekan aplikasi.
    Absensi::creating(function () use ($karyawan, $shift) {
        if (! Absensi::where('karyawan_id', $karyawan->id)->whereDate('tanggal', today())->exists()) {
            \Illuminate\Support\Facades\DB::table('absensi')->insert([
                'karyawan_id' => $karyawan->id,
                'shift_id' => $shift->id,
                'tanggal' => today(),
                'waktu_masuk' => now(),
                'status' => 'tepat_waktu',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    });

    $response = $this->postJson('/api/absensi/masuk', [
        'latitude' => $instansi->latitude,
        'longitude' => $instansi->longitude,
        'kode_qr' => $qr->kode_qr,
        'foto_masuk' => UploadedFile::fake()->image('masuk.jpg'),
    ]);

    $response->assertStatus(422)
        ->assertJsonPath('message', 'Anda sudah melakukan absen masuk hari ini.');

    expect(Absensi::where('karyawan_id', $karyawan->id)->whereDate('tanggal', today())->count())->toBe(1);

    // Pastikan tidak ada foto tersisa di storage (foto orphan sudah dihapus)
    Storage::disk('public')->assertDirectoryEmpty('foto-absen/masuk');
});

// ============================================================================
// TAMBAHAN untuk tests/Feature/Api/AbsensiControllerTest.php
//
// Tempel di akhir file. Setup di bawah sengaja ditulis lengkap (tidak
// bergantung pada beforeEach) — kalau file itu sudah punya helper/fixture
// sendiri untuk karyawan+instansi+qr, silakan disesuaikan biar tidak dobel.
// ============================================================================

// --- REGRESSION GUARD: melebihi_toleransi_bulanan benar-benar tersimpan ---
//
// Kolom ini dihitung di AbsensiController::masuk() sejak fase 9, tapi TIDAK
// ada di $fillable Absensi sampai fase 26. Akibatnya nilainya dibuang diam-diam
// oleh mass assignment dan kolomnya selalu false di seluruh data — tidak ada
// satu pun dari 15 test di file ini yang memeriksanya, jadi tidak pernah
// ketahuan. Pola yang sama dengan kolom `sumber` di Jadwal (fase 15).

it('masuk: menyimpan melebihi_toleransi_bulanan saat akumulasi bulan ini tembus toleransi', function () {
    \Illuminate\Support\Facades\Storage::fake('public');

    // Waktu dibekukan: status & menit_terlambat dihitung dari now().
    $this->travelTo(\Illuminate\Support\Carbon::parse('2026-08-10 08:20:00'));

    $instansi = \App\Models\Instansi::factory()->create([
        'latitude' => -7.0784947,
        'longitude' => 110.4119292,
        'radius_meter' => 100,
    ]);

    $karyawan = \App\Models\Karyawan::factory()->create([
        'instansi_id' => $instansi->id,
        'tipe_jadwal' => \App\Models\Karyawan::TIPE_UMUM,
    ]);

    $shift = \App\Models\Shift::factory()->create([
        'instansi_id' => $instansi->id,
        'jam_masuk' => '08:00:00',
        'toleransi_menit' => 30,
        'mode_toleransi' => 'akumulasi_bulanan',
    ]);

    \App\Models\KaryawanShift::factory()->create([
        'karyawan_id' => $karyawan->id,
        'shift_id' => $shift->id,
        'tanggal_berlaku' => '2026-08-01',
        'tanggal_berakhir' => null,
    ]);

    $qr = \App\Models\QrInstansi::factory()->create([
        'instansi_id' => $instansi->id,
        'is_active' => true,
        'expired_at' => null,
    ]);

    // Sudah telat 20 menit di bulan yang sama. Hari ini telat 20 menit lagi
    // -> total 40, melewati toleransi 30.
    \App\Models\Absensi::factory()->create([
        'karyawan_id' => $karyawan->id,
        'shift_id' => $shift->id,
        'tanggal' => '2026-08-05',
        'waktu_masuk' => '2026-08-05 08:20:00',
        'menit_terlambat' => 20,
        'status' => 'terlambat',
    ]);

    \Laravel\Sanctum\Sanctum::actingAs($karyawan);

    $response = $this->postJson('/api/absensi/masuk', [
        'latitude' => -7.0784947,
        'longitude' => 110.4119292,
        'kode_qr' => $qr->kode_qr,
        'foto_masuk' => \Illuminate\Http\UploadedFile::fake()->image('wajah.jpg'),
    ]);

    $response->assertStatus(200);

    $absensiHariIni = \App\Models\Absensi::where('karyawan_id', $karyawan->id)
        ->where('tanggal', '2026-08-10')
        ->first();

    expect($absensiHariIni)
        ->menit_terlambat->toBe(20)
        ->melebihi_toleransi_bulanan->toBeTrue();
});

it('masuk: melebihi_toleransi_bulanan tetap false kalau akumulasi masih di bawah toleransi', function () {
    \Illuminate\Support\Facades\Storage::fake('public');

    $this->travelTo(\Illuminate\Support\Carbon::parse('2026-08-10 08:05:00'));

    $instansi = \App\Models\Instansi::factory()->create([
        'latitude' => -7.0784947,
        'longitude' => 110.4119292,
        'radius_meter' => 100,
    ]);

    $karyawan = \App\Models\Karyawan::factory()->create([
        'instansi_id' => $instansi->id,
        'tipe_jadwal' => \App\Models\Karyawan::TIPE_UMUM,
    ]);

    $shift = \App\Models\Shift::factory()->create([
        'instansi_id' => $instansi->id,
        'jam_masuk' => '08:00:00',
        'toleransi_menit' => 30,
        'mode_toleransi' => 'akumulasi_bulanan',
    ]);

    \App\Models\KaryawanShift::factory()->create([
        'karyawan_id' => $karyawan->id,
        'shift_id' => $shift->id,
        'tanggal_berlaku' => '2026-08-01',
        'tanggal_berakhir' => null,
    ]);

    $qr = \App\Models\QrInstansi::factory()->create([
        'instansi_id' => $instansi->id,
        'is_active' => true,
        'expired_at' => null,
    ]);

    \Laravel\Sanctum\Sanctum::actingAs($karyawan);

    $this->postJson('/api/absensi/masuk', [
        'latitude' => -7.0784947,
        'longitude' => 110.4119292,
        'kode_qr' => $qr->kode_qr,
        'foto_masuk' => \Illuminate\Http\UploadedFile::fake()->image('wajah.jpg'),
    ])->assertStatus(200);

    expect(\App\Models\Absensi::where('karyawan_id', $karyawan->id)->first())
        ->menit_terlambat->toBe(5)
        ->melebihi_toleransi_bulanan->toBeFalse();
});

// --- Format jam di riwayat ---
//
// `jam_masuk` sebelumnya dikirim sebagai objek Carbon mentah, yang
// di-json_encode jadi ISO8601 penuh ("2026-08-10T08:00:00.000000Z") — bukan
// "08:00" seperti yang tersirat dari nama fieldnya. Cast 'datetime:H:i' cuma
// berlaku saat serialisasi lewat model, bukan saat objeknya ditaruh langsung
// ke array respons.

it('riwayat: jam_masuk shift dikirim sebagai H:i, bukan timestamp ISO', function () {
    $karyawan = \App\Models\Karyawan::factory()->create();

    $shift = \App\Models\Shift::factory()->create(['jam_masuk' => '08:00:00']);

    \App\Models\Absensi::factory()->create([
        'karyawan_id' => $karyawan->id,
        'shift_id' => $shift->id,
        'tanggal' => '2026-08-10',
        'waktu_masuk' => '2026-08-10 08:00:00',
    ]);

    \Laravel\Sanctum\Sanctum::actingAs($karyawan);

    $response = $this->getJson('/api/absensi/riwayat?bulan=8&tahun=2026');

    $response->assertStatus(200);

    expect($response->json('data.records.0.jam_masuk'))->toBe('08:00');
});

it('masuk: karyawan rotasi dengan Jadwal libur ditolak dengan pesan yang jelas, bukan "hubungi admin"', function () {
    Storage::fake('public');

    $instansi = buatInstansiDenganTitik();
    $karyawan = Karyawan::factory()->rotasi()->create(['instansi_id' => $instansi->id]);
    Jadwal::factory()->create([
        'karyawan_id' => $karyawan->id,
        'shift_id'    => null,
        'tanggal'     => today(),
        'jenis'       => 'libur',
    ]);
    $qr = QrInstansi::factory()->create(['instansi_id' => $instansi->id]);

    loginSebagai($karyawan);

    $this->postJson('/api/absensi/masuk', [
        'latitude'   => $instansi->latitude,
        'longitude'  => $instansi->longitude,
        'kode_qr'    => $qr->kode_qr,
        'foto_masuk' => UploadedFile::fake()->image('masuk.jpg'),
    ])->assertStatus(422)
        ->assertJsonPath('message', 'Hari ini jadwal Anda libur, tidak perlu absen masuk.');
});

// ── riwayat() dengan baris tanpa shift (fase 84) ─────────────────────────
//
// absensi.shift_id nullable dan ADA ISINYA: baris cuti/dinas lahir dari
// HasApprovalWorkflow::sinkronisasiJadwalDanAbsensi() yang tidak pernah
// menyentuh shift_id, dan baris libur nasional dari RekapHarian juga tidak.
// Sebelum fase 84, riwayat() membaca $a->shift->nama_shift tanpa penjagaan —
// satu baris cuti saja membuat seluruh endpoint 500 untuk bulan itu.

it('riwayat tidak 500 kalau ada baris cuti tanpa shift', function () {
    $karyawan = Karyawan::factory()->create();

    Absensi::factory()->create([
        'karyawan_id' => $karyawan->id,
        'shift_id'    => null,
        'tanggal'     => '2026-11-05',
        'status'      => 'cuti',
        'waktu_masuk' => null,
    ]);

    $this->actingAs($karyawan, 'sanctum')
        ->getJson('/api/absensi/riwayat?bulan=11&tahun=2026')
        ->assertOk()
        ->assertJsonPath('data.records.0.shift', 'Cuti')
        ->assertJsonPath('data.records.0.jam_masuk', '-');
});

it('riwayat memberi label yang sesuai statusnya untuk baris tanpa shift', function (string $status, string $label) {
    $karyawan = Karyawan::factory()->create();

    Absensi::factory()->create([
        'karyawan_id' => $karyawan->id,
        'shift_id'    => null,
        'tanggal'     => '2026-11-05',
        'status'      => $status,
        'waktu_masuk' => null,
    ]);

    $this->actingAs($karyawan, 'sanctum')
        ->getJson('/api/absensi/riwayat?bulan=11&tahun=2026')
        ->assertOk()
        ->assertJsonPath('data.records.0.shift', $label);
})->with([
    ['cuti', 'Cuti'],
    ['dinas', 'Dinas'],
    ['libur', 'Libur'],
    ['izin', 'Izin'],
]);

it('riwayat tetap menampilkan nama shift untuk baris kehadiran biasa', function () {
    // Memastikan perbaikan null-safety tidak diam-diam mengganti semua
    // nama shift jadi label status.
    $shift = Shift::factory()->create(['nama_shift' => 'Pagi']);
    $karyawan = Karyawan::factory()->create();

    Absensi::factory()->create([
        'karyawan_id' => $karyawan->id,
        'shift_id'    => $shift->id,
        'tanggal'     => '2026-11-05',
        'status'      => 'tepat_waktu',
    ]);

    $this->actingAs($karyawan, 'sanctum')
        ->getJson('/api/absensi/riwayat?bulan=11&tahun=2026')
        ->assertOk()
        ->assertJsonPath('data.records.0.shift', 'Pagi');
});

it('riwayat menangani bulan bercampur: baris kehadiran dan baris cuti sekaligus', function () {
    // Bentuk yang sebenarnya terjadi di produksi — bukan bulan yang isinya
    // cuti semua, tapi sebulan kerja normal dengan beberapa hari cuti.
    $shift = Shift::factory()->create(['nama_shift' => 'Pagi']);
    $karyawan = Karyawan::factory()->create();

    Absensi::factory()->create([
        'karyawan_id' => $karyawan->id,
        'shift_id'    => $shift->id,
        'tanggal'     => '2026-11-03',
        'status'      => 'tepat_waktu',
    ]);

    Absensi::factory()->create([
        'karyawan_id' => $karyawan->id,
        'shift_id'    => null,
        'tanggal'     => '2026-11-04',
        'status'      => 'cuti',
        'waktu_masuk' => null,
    ]);

    $this->actingAs($karyawan, 'sanctum')
        ->getJson('/api/absensi/riwayat?bulan=11&tahun=2026')
        ->assertOk()
        ->assertJsonCount(2, 'data.records');
});

// ── Sumber barisnya ──────────────────────────────────────────────────────

it('sinkronisasi cuti approved membuat baris absensi tanpa shift', function () {
    // Mengunci asal-usulnya, bukan cuma gejalanya. Kalau suatu saat
    // sinkronisasi mulai mengisi shift_id, test riwayat di atas tetap hijau
    // tapi alasannya hilang.
    $karyawan = Karyawan::factory()->create();
    $admin = User::factory()->create();

    $cuti = Cuti::factory()->create([
        'karyawan_id'     => $karyawan->id,
        'jenis_cuti_id'   => JenisCuti::factory()->tanpaPotongKuota()->create()->id,
        'tanggal_mulai'   => '2026-11-05',
        'tanggal_selesai' => '2026-11-05',
        'status'          => 'pending',
    ]);

    $cuti->approve($admin);

    expect(Absensi::where('karyawan_id', $karyawan->id)
        ->whereDate('tanggal', '2026-11-05')
        ->first())
        ->status->toBe('cuti')
        ->shift_id->toBeNull();
});

it('cuti approved mengosongkan shift_id baris absensi yang sudah ada', function () {
    // Karyawan sudah absen pagi, lalu cutinya di-approve belakangan.
    // Sebelum fase 84, shift_id lama tertinggal — baris berstatus cuti
    // dengan shift terisi dari absen yang datanya sudah dihapus.
    $shift = Shift::factory()->create();
    $karyawan = Karyawan::factory()->create();
    $admin = User::factory()->create();

    Absensi::factory()->create([
        'karyawan_id' => $karyawan->id,
        'shift_id'    => $shift->id,
        'tanggal'     => '2026-11-05',
        'status'      => 'tepat_waktu',
    ]);

    $cuti = Cuti::factory()->create([
        'karyawan_id'     => $karyawan->id,
        'jenis_cuti_id'   => JenisCuti::factory()->tanpaPotongKuota()->create()->id,
        'tanggal_mulai'   => '2026-11-05',
        'tanggal_selesai' => '2026-11-05',
        'status'          => 'pending',
    ])->approve($admin);

    expect(Absensi::where('karyawan_id', $karyawan->id)
        ->whereDate('tanggal', '2026-11-05')
        ->first()->shift_id)->toBeNull();
});

it('menitTerlambat mengembalikan 0 untuk baris tanpa shift', function () {
    // Jalur fallback di model juga memanggil $this->shift-> tanpa penjagaan.
    // Jarang terpicu, tapi riwayat() memanggilnya untuk TIAP baris.
    $absensi = new Absensi([
        'status'      => 'cuti',
        'waktu_masuk' => null,
    ]);

    expect($absensi->menitTerlambat())->toBe(0);
});

it('menandai sesi kemarin yang belum ditutup', function () {
    $karyawan = Karyawan::factory()->create();
    Sanctum::actingAs($karyawan);

    Absensi::factory()->create([
        'karyawan_id'  => $karyawan->id,
        'tanggal'      => today()->subDay(),
        'waktu_masuk'  => today()->subDay()->setTime(22, 0),
        'waktu_pulang' => null,
    ]);

    $this->getJson('/api/absensi/status')
        ->assertOk()
        ->assertJsonPath('data.sudah_masuk', true)
        ->assertJsonPath('data.sudah_pulang', false)
        ->assertJsonPath('data.sesi_kemarin', true);
});

it('sesi_kemarin false untuk baris hari ini', function () {
    $karyawan = Karyawan::factory()->create();
    Sanctum::actingAs($karyawan);

    Absensi::factory()->create([
        'karyawan_id'  => $karyawan->id,
        'tanggal'      => today(),
        'waktu_masuk'  => now()->setTime(7, 30),
        'waktu_pulang' => null,
    ]);

    $this->getJson('/api/absensi/status')
        ->assertOk()
        ->assertJsonPath('data.sesi_kemarin', false);
});


// ── Scope tidakBisaAbsenPada() vs kenyataan controller (fase 91) ──────────
//
// Scope itu SALINAN kondisi langkah 5 masuk(). Test di
// KaryawanTidakBisaAbsenTest cuma membuktikan scope setuju dengan dirinya
// sendiri — kalau langkah 5 berubah dan scope tidak, semuanya tetap hijau
// sementara filter di panel admin mulai berbohong.
//
// Yang di bawah ini menjalankan keduanya dalam SATU test: scope menandai,
// lalu endpoint sungguhan dipanggil untuk orang yang sama. Keduanya harus
// sepakat atau test merah.

describe('fase 91: scope filter sepakat dengan AbsensiController::masuk()', function () {
    beforeEach(function () {
        Storage::fake('public');
        $this->travelTo(Carbon::parse('2026-06-15 07:15:00'));

        $this->instansi = buatInstansiDenganTitik();
        $this->shift = Shift::factory()->create([
            'instansi_id' => $this->instansi->id,
            'jam_masuk'   => '07:30:00',
        ]);
        $this->qr = QrInstansi::factory()->create(['instansi_id' => $this->instansi->id]);
    });

    function requestMasuk(Instansi $instansi, QrInstansi $qr): array
    {
        return [
            'latitude'   => $instansi->latitude,
            'longitude'  => $instansi->longitude,
            'kode_qr'    => $qr->kode_qr,
            'foto_masuk' => UploadedFile::fake()->image('masuk.jpg'),
        ];
    }

    it('rotasi yang polanya sudah di-assign tapi jadwalnya belum digenerate: ditandai DAN ditolak', function () {
        // Berhenti di langkah 2 dari tiga prasyarat deploy. Inilah alasan
        // seluruh filter ini ada.
        $karyawan = Karyawan::factory()->rotasi()->create([
            'instansi_id' => $this->instansi->id,
        ]);

        expect(Karyawan::tidakBisaAbsenPada()->pluck('id'))->toContain($karyawan->id);

        loginSebagai($karyawan);

        $this->postJson('/api/absensi/masuk', requestMasuk($this->instansi, $this->qr))
            ->assertStatus(422)
            ->assertJsonPath('message', 'Tidak ada shift aktif untuk hari ini. Hubungi admin.');
    });

    it('umum yang KaryawanShift-nya habis di pergantian bulan: ditandai DAN ditolak', function () {
        // Known Gap #4: assignment seeder dibatasi per bulan. Begitu
        // tanggal_berakhir lewat dan generator bulanan juga belum jalan,
        // orang ini tidak bisa absen — kasus yang tidak punya test sendiri
        // sebelum ini.
        $karyawan = Karyawan::factory()->umum()->create([
            'instansi_id' => $this->instansi->id,
        ]);

        KaryawanShift::factory()->create([
            'karyawan_id'      => $karyawan->id,
            'shift_id'         => $this->shift->id,
            'tanggal_berlaku'  => '2026-05-01',
            'tanggal_berakhir' => '2026-05-31',
        ]);

        expect(Karyawan::tidakBisaAbsenPada()->pluck('id'))->toContain($karyawan->id);

        loginSebagai($karyawan);

        $this->postJson('/api/absensi/masuk', requestMasuk($this->instansi, $this->qr))
            ->assertStatus(422)
            ->assertJsonPath('message', 'Tidak ada shift aktif untuk hari ini. Hubungi admin.');
    });

    it('rotasi yang hari ini libur: TIDAK ditandai, dan pesannya memang berbeda', function () {
        // Mengunci pengecualian yang disengaja. Kalau suatu saat controller
        // menghapus cabang libur dan melemparkannya ke pesan ambigu, test
        // ini merah — dan filternya memang harus ikut berubah.
        $karyawan = Karyawan::factory()->rotasi()->create([
            'instansi_id' => $this->instansi->id,
        ]);

        Jadwal::factory()->libur()->create([
            'karyawan_id' => $karyawan->id,
            'tanggal'     => today(),
        ]);

        expect(Karyawan::tidakBisaAbsenPada()->pluck('id'))->not->toContain($karyawan->id);

        loginSebagai($karyawan);

        $this->postJson('/api/absensi/masuk', requestMasuk($this->instansi, $this->qr))
            ->assertStatus(422)
            ->assertJsonPath('message', 'Hari ini jadwal Anda libur, tidak perlu absen masuk.');
    });

    it('umum dengan KaryawanShift berlaku: TIDAK ditandai, dan absennya berhasil', function () {
        // Arah sebaliknya. Tanpa ini, scope yang menandai SEMUA orang juga
        // akan meloloskan ketiga test di atas.
        $karyawan = Karyawan::factory()->umum()->create([
            'instansi_id' => $this->instansi->id,
        ]);

        KaryawanShift::factory()->create([
            'karyawan_id'      => $karyawan->id,
            'shift_id'         => $this->shift->id,
            'tanggal_berlaku'  => '2026-06-01',
            'tanggal_berakhir' => null,
        ]);

        expect(Karyawan::tidakBisaAbsenPada()->pluck('id'))->not->toContain($karyawan->id);

        loginSebagai($karyawan);

        $this->postJson('/api/absensi/masuk', requestMasuk($this->instansi, $this->qr))
            ->assertOk()
            ->assertJsonPath('success', true);
    });
});
