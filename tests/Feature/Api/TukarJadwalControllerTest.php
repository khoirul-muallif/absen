<?php

use App\Models\Cuti;
use App\Models\Dinas;
use App\Models\Instansi;
use App\Models\Jadwal;
use App\Models\Karyawan;
use App\Models\Shift;
use App\Models\TukarJadwal;
use Laravel\Sanctum\Sanctum;

function loginKaryawanSebagai(Karyawan $karyawan): void
{
    Sanctum::actingAs($karyawan, ['*']);
}

beforeEach(function () {
    $this->instansi = Instansi::factory()->create();
    $this->shift = Shift::factory()->create(['instansi_id' => $this->instansi->id]);
});

// ── Mode pindah ──────────────────────────────────────────────────────────

it('bisa mengajukan pindah jadwal sendiri', function () {
    $karyawan = Karyawan::factory()->create(['instansi_id' => $this->instansi->id]);
    $jadwal = Jadwal::factory()->create([
        'karyawan_id' => $karyawan->id,
        'shift_id' => $this->shift->id,
        'tanggal' => today()->addDays(3),
    ]);

    loginKaryawanSebagai($karyawan);

    $this->postJson('/api/tukar-jadwal', [
        'mode' => 'pindah',
        'jadwal_id' => $jadwal->id,
        'tanggal_baru' => today()->addDays(10)->toDateString(),
        'alasan' => 'Ada acara keluarga',
    ])->assertCreated()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.status', 'menunggu_admin');

    $this->assertDatabaseHas('tukar_jadwals', [
        'jadwal_id' => $jadwal->id,
        'karyawan_pengaju_id' => $karyawan->id,
        'status' => 'menunggu_admin',
    ]);
});

it('menolak pindah kalau jadwal bukan milik sendiri', function () {
    $karyawan = Karyawan::factory()->create(['instansi_id' => $this->instansi->id]);
    $oranglain = Karyawan::factory()->create(['instansi_id' => $this->instansi->id]);
    $jadwal = Jadwal::factory()->create([
        'karyawan_id' => $oranglain->id,
        'shift_id' => $this->shift->id,
        'tanggal' => today()->addDays(3),
    ]);

    loginKaryawanSebagai($karyawan);

    $this->postJson('/api/tukar-jadwal', [
        'mode' => 'pindah',
        'jadwal_id' => $jadwal->id,
        'tanggal_baru' => today()->addDays(10)->toDateString(),
        'alasan' => 'Test',
    ])->assertStatus(403)
        ->assertJsonPath('message', 'Jadwal ini bukan milik Anda.');
});

it('menolak pindah ke tanggal yang sudah ada jadwal sendiri', function () {
    $karyawan = Karyawan::factory()->create(['instansi_id' => $this->instansi->id]);
    $jadwal = Jadwal::factory()->create([
        'karyawan_id' => $karyawan->id,
        'shift_id' => $this->shift->id,
        'tanggal' => today()->addDays(3),
    ]);
    $tanggalBentrok = today()->addDays(9);
    Jadwal::factory()->create([
        'karyawan_id' => $karyawan->id,
        'shift_id' => $this->shift->id,
        'tanggal' => $tanggalBentrok,
    ]);

    loginKaryawanSebagai($karyawan);

    $this->postJson('/api/tukar-jadwal', [
        'mode' => 'pindah',
        'jadwal_id' => $jadwal->id,
        'tanggal_baru' => $tanggalBentrok->toDateString(),
        'alasan' => 'Test',
    ])->assertStatus(422)
        ->assertJsonPath('message', 'Anda sudah punya jadwal di tanggal tersebut.');
});

it('menolak pindah ke tanggal yang bentrok dengan cuti/dinas approved', function () {
    $karyawan = Karyawan::factory()->create(['instansi_id' => $this->instansi->id]);
    $jadwal = Jadwal::factory()->create([
        'karyawan_id' => $karyawan->id,
        'shift_id' => $this->shift->id,
        'tanggal' => today()->addDays(3),
    ]);
    $tanggalCuti = today()->addDays(15);
    Cuti::factory()->create([
        'karyawan_id' => $karyawan->id,
        'status' => 'approved',
        'tanggal_mulai' => $tanggalCuti,
        'tanggal_selesai' => $tanggalCuti,
    ]);

    loginKaryawanSebagai($karyawan);

    $this->postJson('/api/tukar-jadwal', [
        'mode' => 'pindah',
        'jadwal_id' => $jadwal->id,
        'tanggal_baru' => $tanggalCuti->toDateString(),
        'alasan' => 'Test',
    ])->assertStatus(422)
        ->assertJsonPath('message', 'Anda sedang cuti/dinas (disetujui) pada tanggal tersebut.');
});

// ── Mode tukar ───────────────────────────────────────────────────────────

it('bisa mengajukan tukar jadwal dengan rekan, status awal menunggu_rekan', function () {
    $pengaju = Karyawan::factory()->create(['instansi_id' => $this->instansi->id]);
    $tujuan = Karyawan::factory()->create(['instansi_id' => $this->instansi->id]);

    $jadwalAsal = Jadwal::factory()->create([
        'karyawan_id' => $pengaju->id,
        'shift_id' => $this->shift->id,
        'tanggal' => today()->addDays(3),
    ]);
    $jadwalTujuan = Jadwal::factory()->create([
        'karyawan_id' => $tujuan->id,
        'shift_id' => $this->shift->id,
        'tanggal' => today()->addDays(5),
    ]);

    loginKaryawanSebagai($pengaju);

    $this->postJson('/api/tukar-jadwal', [
        'mode' => 'tukar',
        'jadwal_id' => $jadwalAsal->id,
        'jadwal_tujuan_id' => $jadwalTujuan->id,
        'alasan' => 'Ada keperluan',
    ])->assertCreated()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.status', 'menunggu_rekan');

    $this->assertDatabaseHas('tukar_jadwals', [
        'jadwal_id' => $jadwalAsal->id,
        'jadwal_tujuan_id' => $jadwalTujuan->id,
        'karyawan_pengaju_id' => $pengaju->id,
        'karyawan_tujuan_id' => $tujuan->id,
        'status' => 'menunggu_rekan',
    ]);
});

it('menolak tukar dengan jadwal milik sendiri', function () {
    $pengaju = Karyawan::factory()->create(['instansi_id' => $this->instansi->id]);

    $jadwalAsal = Jadwal::factory()->create([
        'karyawan_id' => $pengaju->id,
        'shift_id' => $this->shift->id,
        'tanggal' => today()->addDays(3),
    ]);
    $jadwalLain = Jadwal::factory()->create([
        'karyawan_id' => $pengaju->id,
        'shift_id' => $this->shift->id,
        'tanggal' => today()->addDays(5),
    ]);

    loginKaryawanSebagai($pengaju);

    $this->postJson('/api/tukar-jadwal', [
        'mode' => 'tukar',
        'jadwal_id' => $jadwalAsal->id,
        'jadwal_tujuan_id' => $jadwalLain->id,
        'alasan' => 'Test',
    ])->assertStatus(422)
        ->assertJsonPath('message', 'Tidak bisa menukar dengan jadwal milik sendiri.');
});

it('menolak tukar kalau salah satu karyawan sedang cuti/dinas approved', function () {
    $pengaju = Karyawan::factory()->create(['instansi_id' => $this->instansi->id]);
    $tujuan = Karyawan::factory()->create(['instansi_id' => $this->instansi->id]);

    $jadwalAsal = Jadwal::factory()->create([
        'karyawan_id' => $pengaju->id,
        'shift_id' => $this->shift->id,
        'tanggal' => today()->addDays(3),
    ]);
    $jadwalTujuan = Jadwal::factory()->create([
        'karyawan_id' => $tujuan->id,
        'shift_id' => $this->shift->id,
        'tanggal' => today()->addDays(5),
    ]);

    Dinas::factory()->create([
        'karyawan_id' => $tujuan->id,
        'status' => 'approved',
        'tanggal_mulai' => $jadwalTujuan->tanggal,
        'tanggal_selesai' => $jadwalTujuan->tanggal,
    ]);

    loginKaryawanSebagai($pengaju);

    $this->postJson('/api/tukar-jadwal', [
        'mode' => 'tukar',
        'jadwal_id' => $jadwalAsal->id,
        'jadwal_tujuan_id' => $jadwalTujuan->id,
        'alasan' => 'Test',
    ])->assertStatus(422)
        ->assertJsonPath('message', 'Tidak bisa ditukar: salah satu karyawan sedang cuti/dinas (disetujui) di tanggal yang terlibat.');
});

it('menolak tukar kalau jadwal sudah dipakai pengajuan lain yang masih aktif', function () {
    $pengaju = Karyawan::factory()->create(['instansi_id' => $this->instansi->id]);
    $tujuan = Karyawan::factory()->create(['instansi_id' => $this->instansi->id]);

    $jadwalAsal = Jadwal::factory()->create([
        'karyawan_id' => $pengaju->id,
        'shift_id' => $this->shift->id,
        'tanggal' => today()->addDays(3),
    ]);
    $jadwalTujuan = Jadwal::factory()->create([
        'karyawan_id' => $tujuan->id,
        'shift_id' => $this->shift->id,
        'tanggal' => today()->addDays(5),
    ]);

    TukarJadwal::factory()->create([
        'jadwal_id' => $jadwalAsal->id,
        'status' => 'menunggu_rekan',
    ]);

    loginKaryawanSebagai($pengaju);

    $this->postJson('/api/tukar-jadwal', [
        'mode' => 'tukar',
        'jadwal_id' => $jadwalAsal->id,
        'jadwal_tujuan_id' => $jadwalTujuan->id,
        'alasan' => 'Test rebutan',
    ])->assertStatus(422)
        ->assertJsonPath('message', 'Jadwal ini sudah dipakai di pengajuan tukar/pindah lain yang masih diproses.');
});

// ── Respon rekan ─────────────────────────────────────────────────────────

it('rekan tujuan bisa menyetujui pengajuan, status berubah ke menunggu_admin', function () {
    $pengaju = Karyawan::factory()->create(['instansi_id' => $this->instansi->id]);
    $tujuan = Karyawan::factory()->create(['instansi_id' => $this->instansi->id]);

    $jadwalAsal = Jadwal::factory()->create(['karyawan_id' => $pengaju->id, 'shift_id' => $this->shift->id]);
    $jadwalTujuan = Jadwal::factory()->create(['karyawan_id' => $tujuan->id, 'shift_id' => $this->shift->id]);

    $tukarJadwal = TukarJadwal::factory()->create([
        'jadwal_id' => $jadwalAsal->id,
        'jadwal_tujuan_id' => $jadwalTujuan->id,
        'status' => 'menunggu_rekan',
    ]);

    loginKaryawanSebagai($tujuan);

    $this->postJson("/api/tukar-jadwal/{$tukarJadwal->id}/respon-rekan", [
        'setuju' => true,
    ])->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.status', 'menunggu_admin');

    expect($tukarJadwal->fresh()->status)->toBe('menunggu_admin');
});

it('rekan tujuan bisa menolak pengajuan, status berubah ke ditolak_rekan', function () {
    $pengaju = Karyawan::factory()->create(['instansi_id' => $this->instansi->id]);
    $tujuan = Karyawan::factory()->create(['instansi_id' => $this->instansi->id]);

    $jadwalAsal = Jadwal::factory()->create(['karyawan_id' => $pengaju->id, 'shift_id' => $this->shift->id]);
    $jadwalTujuan = Jadwal::factory()->create(['karyawan_id' => $tujuan->id, 'shift_id' => $this->shift->id]);

    $tukarJadwal = TukarJadwal::factory()->create([
        'jadwal_id' => $jadwalAsal->id,
        'jadwal_tujuan_id' => $jadwalTujuan->id,
        'status' => 'menunggu_rekan',
    ]);

    loginKaryawanSebagai($tujuan);

    $this->postJson("/api/tukar-jadwal/{$tukarJadwal->id}/respon-rekan", [
        'setuju' => false,
        'catatan' => 'Saya juga ada acara di tanggal itu',
    ])->assertOk()
        ->assertJsonPath('data.status', 'ditolak_rekan');

    expect($tukarJadwal->fresh())
        ->status->toBe('ditolak_rekan')
        ->catatan_penolakan_rekan->toBe('Saya juga ada acara di tanggal itu');
});

it('menolak respon rekan dari karyawan yang bukan pihak tujuan', function () {
    $pengaju = Karyawan::factory()->create(['instansi_id' => $this->instansi->id]);
    $tujuan = Karyawan::factory()->create(['instansi_id' => $this->instansi->id]);
    $bukanSiapaSiapa = Karyawan::factory()->create(['instansi_id' => $this->instansi->id]);

    $jadwalAsal = Jadwal::factory()->create(['karyawan_id' => $pengaju->id, 'shift_id' => $this->shift->id]);
    $jadwalTujuan = Jadwal::factory()->create(['karyawan_id' => $tujuan->id, 'shift_id' => $this->shift->id]);

    $tukarJadwal = TukarJadwal::factory()->create([
        'jadwal_id' => $jadwalAsal->id,
        'jadwal_tujuan_id' => $jadwalTujuan->id,
        'status' => 'menunggu_rekan',
    ]);

    loginKaryawanSebagai($bukanSiapaSiapa);

    $this->postJson("/api/tukar-jadwal/{$tukarJadwal->id}/respon-rekan", [
        'setuju' => true,
    ])->assertStatus(422)
        ->assertJsonPath('message', 'Anda bukan pihak yang dituju pada pengajuan ini.');
});

it('menolak respon rekan kalau status sudah bukan menunggu_rekan', function () {
    $pengaju = Karyawan::factory()->create(['instansi_id' => $this->instansi->id]);
    $tujuan = Karyawan::factory()->create(['instansi_id' => $this->instansi->id]);

    $jadwalAsal = Jadwal::factory()->create(['karyawan_id' => $pengaju->id, 'shift_id' => $this->shift->id]);
    $jadwalTujuan = Jadwal::factory()->create(['karyawan_id' => $tujuan->id, 'shift_id' => $this->shift->id]);

    $tukarJadwal = TukarJadwal::factory()->create([
        'jadwal_id' => $jadwalAsal->id,
        'jadwal_tujuan_id' => $jadwalTujuan->id,
        'status' => 'menunggu_admin',
    ]);

    loginKaryawanSebagai($tujuan);

    $this->postJson("/api/tukar-jadwal/{$tukarJadwal->id}/respon-rekan", [
        'setuju' => true,
    ])->assertStatus(422)
        ->assertJsonPath('message', 'Pengajuan ini bukan lagi tahap menunggu respon rekan.');
});

// ── Riwayat ──────────────────────────────────────────────────────────────

it('riwayat menampilkan pengajuan sebagai pengaju maupun sebagai tujuan', function () {
    $karyawan = Karyawan::factory()->create(['instansi_id' => $this->instansi->id]);
    $lain = Karyawan::factory()->create(['instansi_id' => $this->instansi->id]);

    $jadwalMilikSendiri = Jadwal::factory()->create([
        'karyawan_id' => $karyawan->id,
        'shift_id' => $this->shift->id,
        'tanggal' => today()->addDays(1),
    ]);
    $jadwalMilikSendiri2 = Jadwal::factory()->create([
        'karyawan_id' => $karyawan->id,
        'shift_id' => $this->shift->id,
        'tanggal' => today()->addDays(2),
    ]);
    $jadwalLain = Jadwal::factory()->create([
        'karyawan_id' => $lain->id,
        'shift_id' => $this->shift->id,
        'tanggal' => today()->addDays(3),
    ]);
    $jadwalLain2 = Jadwal::factory()->create([
        'karyawan_id' => $lain->id,
        'shift_id' => $this->shift->id,
        'tanggal' => today()->addDays(4),
    ]);

    // karyawan sebagai pengaju
    TukarJadwal::factory()->create([
        'jadwal_id' => $jadwalMilikSendiri->id,
        'tanggal_baru' => today()->addDays(20),
    ]);

    // karyawan sebagai tujuan (rekan lain yang mengajukan ke jadwalnya)
    TukarJadwal::factory()->create([
        'jadwal_id' => $jadwalLain->id,
        'jadwal_tujuan_id' => $jadwalMilikSendiri2->id,
    ]);

    // punya orang lain, tidak boleh muncul
    TukarJadwal::factory()->create([
        'jadwal_id' => $jadwalLain2->id,
        'tanggal_baru' => today()->addDays(25),
    ]);

    loginKaryawanSebagai($karyawan);

    $response = $this->getJson('/api/tukar-jadwal')->assertOk();

    expect($response->json('data'))->toHaveCount(2);
});

// ── Batalkan ─────────────────────────────────────────────────────────────

it('bisa membatalkan pengajuan sendiri yang masih aktif', function () {
    $karyawan = Karyawan::factory()->create(['instansi_id' => $this->instansi->id]);
    $jadwal = Jadwal::factory()->create(['karyawan_id' => $karyawan->id, 'shift_id' => $this->shift->id]);

    $tukarJadwal = TukarJadwal::factory()->create([
        'jadwal_id' => $jadwal->id,
        'tanggal_baru' => today()->addDays(20),
    ]);

    loginKaryawanSebagai($karyawan);

    $this->deleteJson("/api/tukar-jadwal/{$tukarJadwal->id}")
        ->assertOk()
        ->assertJsonPath('success', true);

    $this->assertDatabaseMissing('tukar_jadwals', ['id' => $tukarJadwal->id]);
});

it('tidak bisa membatalkan pengajuan yang sudah approved', function () {
    $karyawan = Karyawan::factory()->create(['instansi_id' => $this->instansi->id]);
    $jadwal = Jadwal::factory()->create(['karyawan_id' => $karyawan->id, 'shift_id' => $this->shift->id]);

    $tukarJadwal = TukarJadwal::factory()->create([
        'jadwal_id' => $jadwal->id,
        'tanggal_baru' => today()->addDays(20),
        'status' => 'approved',
    ]);

    loginKaryawanSebagai($karyawan);

    $this->deleteJson("/api/tukar-jadwal/{$tukarJadwal->id}")
        ->assertStatus(422)
        ->assertJsonPath('message', 'Pengajuan ini sudah tidak bisa dibatalkan (sudah diproses).');
});

it('404 kalau membatalkan pengajuan milik karyawan lain', function () {
    $karyawan = Karyawan::factory()->create(['instansi_id' => $this->instansi->id]);
    $lain = Karyawan::factory()->create(['instansi_id' => $this->instansi->id]);
    $jadwal = Jadwal::factory()->create(['karyawan_id' => $lain->id, 'shift_id' => $this->shift->id]);

    $tukarJadwal = TukarJadwal::factory()->create([
        'jadwal_id' => $jadwal->id,
        'tanggal_baru' => today()->addDays(20),
    ]);

    loginKaryawanSebagai($karyawan);

    $this->deleteJson("/api/tukar-jadwal/{$tukarJadwal->id}")
        ->assertStatus(404);
});

it('bisa pindah ke tanggal yang sudah berstatus libur milik sendiri', function () {
    $karyawan = Karyawan::factory()->create(['instansi_id' => $this->instansi->id]);
    $jadwal = Jadwal::factory()->create([
        'karyawan_id' => $karyawan->id,
        'shift_id' => $this->shift->id,
        'tanggal' => today()->addDays(3),
    ]);
    $tanggalLibur = today()->addDays(9);
    Jadwal::factory()->create([
        'karyawan_id' => $karyawan->id,
        'shift_id' => null,
        'jenis' => Jadwal::JENIS_LIBUR,
        'tanggal' => $tanggalLibur,
    ]);

    loginKaryawanSebagai($karyawan);

    $this->postJson('/api/tukar-jadwal', [
        'mode' => 'pindah',
        'jadwal_id' => $jadwal->id,
        'tanggal_baru' => $tanggalLibur->toDateString(),
        'alasan' => 'Test',
    ])->assertCreated()
        ->assertJsonPath('success', true);
});

it('menolak pindah kalau jadwal asal berjenis libur (harus lewat mode tukar)', function () {
    $karyawan = Karyawan::factory()->create(['instansi_id' => $this->instansi->id]);
    $jadwalLibur = Jadwal::factory()->create([
        'karyawan_id' => $karyawan->id,
        'shift_id' => null,
        'jenis' => Jadwal::JENIS_LIBUR,
        'tanggal' => today()->addDays(3),
    ]);

    loginKaryawanSebagai($karyawan);

    $this->postJson('/api/tukar-jadwal', [
        'mode' => 'pindah',
        'jadwal_id' => $jadwalLibur->id,
        'tanggal_baru' => today()->addDays(10)->toDateString(),
        'alasan' => 'Test',
    ])->assertStatus(422)
        ->assertJsonPath('message', 'Hari libur hanya bisa dipindah lewat mode Tukar dengan rekan, bukan Pindah Tanggal.');
});

// ── Validasi tanggal lewat (30 Okt 2026) ───────────────────────────────

it('menolak pindah kalau jadwal asal tanggalnya sudah lewat', function () {
    $karyawan = Karyawan::factory()->create(['instansi_id' => $this->instansi->id]);
    $jadwal = Jadwal::factory()->create([
        'karyawan_id' => $karyawan->id,
        'shift_id' => $this->shift->id,
        'tanggal' => today()->subDay(),
    ]);

    loginKaryawanSebagai($karyawan);

    $this->postJson('/api/tukar-jadwal', [
        'mode' => 'pindah',
        'jadwal_id' => $jadwal->id,
        'tanggal_baru' => today()->addDays(10)->toDateString(),
        'alasan' => 'Test',
    ])->assertStatus(422)
        ->assertJsonPath('message', 'Jadwal ini sudah lewat tenggat. Pengajuan tukar/pindah paling lambat sehari sebelum tanggalnya.');
});

it('menolak pindah kalau tanggal_baru sudah lewat', function () {
    $karyawan = Karyawan::factory()->create(['instansi_id' => $this->instansi->id]);
    // Asalnya mendatang supaya yang menolak benar-benar tanggal TUJUAN,
    // bukan tenggat jadwal asal — sejak isLewat() diperketat ke lte()
    // (3 Des 2026), today() sudah terhitung lewat.
    $jadwal = Jadwal::factory()->create([
        'karyawan_id' => $karyawan->id,
        'shift_id' => $this->shift->id,
        'tanggal' => today()->addDays(3),
    ]);

    loginKaryawanSebagai($karyawan);

    $this->postJson('/api/tukar-jadwal', [
        'mode' => 'pindah',
        'jadwal_id' => $jadwal->id,
        'tanggal_baru' => today()->subDay()->toDateString(),
        'alasan' => 'Test',
    ])->assertStatus(422)
        ->assertJsonPath('message', 'Tanggal tujuan sudah lewat tenggat. Pemindahan paling lambat diajukan sehari sebelum tanggalnya.');
});

it('menolak tukar kalau jadwal tujuan tanggalnya sudah lewat', function () {
    $pengaju = Karyawan::factory()->create(['instansi_id' => $this->instansi->id]);
    $tujuan = Karyawan::factory()->create(['instansi_id' => $this->instansi->id]);

    $jadwalAsal = Jadwal::factory()->create([
        'karyawan_id' => $pengaju->id,
        'shift_id' => $this->shift->id,
        'tanggal' => today()->addDays(3),
    ]);
    $jadwalTujuan = Jadwal::factory()->create([
        'karyawan_id' => $tujuan->id,
        'shift_id' => $this->shift->id,
        'tanggal' => today()->subDay(),
    ]);

    loginKaryawanSebagai($pengaju);

    $this->postJson('/api/tukar-jadwal', [
        'mode' => 'tukar',
        'jadwal_id' => $jadwalAsal->id,
        'jadwal_tujuan_id' => $jadwalTujuan->id,
        'alasan' => 'Test',
    ])->assertStatus(422)
        ->assertJsonPath('message', 'Jadwal rekan tujuan sudah lewat tenggat. Pengajuan paling lambat sehari sebelum tanggalnya.');
});

it('menolak pengajuan untuk tanggal HARI INI — tenggat H-1', function () {
    $karyawan = Karyawan::factory()->create(['instansi_id' => $this->instansi->id]);
    $jadwal = Jadwal::factory()->create([
        'karyawan_id' => $karyawan->id,
        'shift_id' => $this->shift->id,
        'tanggal' => today(),
    ]);

    loginKaryawanSebagai($karyawan);

    // Sebelum 3 Des 2026 ini LOLOS: controller memakai lt() sementara
    // TukarJadwal::lewatTenggat() memakai lte(). Pengajuannya tersimpan,
    // rekannya dapat notifikasi, lalu tidak ada yang bisa memprosesnya —
    // lahir langsung mati.
    $this->postJson('/api/tukar-jadwal', [
        'mode' => 'pindah',
        'jadwal_id' => $jadwal->id,
        'tanggal_baru' => today()->addDays(10)->toDateString(),
        'alasan' => 'Test',
    ])->assertStatus(422);

    $this->assertDatabaseEmpty('tukar_jadwals');
});

it('bisa mengajukan tukar beda tanggal kalau existing di tujuan berjenis libur', function () {
    $pengaju = Karyawan::factory()->create(['instansi_id' => $this->instansi->id]);
    $tujuan = Karyawan::factory()->create(['instansi_id' => $this->instansi->id]);

    $jadwalAsal = Jadwal::factory()->create([
        'karyawan_id' => $pengaju->id,
        'shift_id' => $this->shift->id,
        'tanggal' => today()->addDays(3),
    ]);
    $jadwalTujuan = Jadwal::factory()->create([
        'karyawan_id' => $tujuan->id,
        'shift_id' => $this->shift->id,
        'tanggal' => today()->addDays(5),
    ]);

    // Pengaju (si A) kebetulan sudah punya baris LIBUR sendiri di tanggal tujuan (5)
    Jadwal::factory()->create([
        'karyawan_id' => $pengaju->id,
        'shift_id' => null,
        'jenis' => Jadwal::JENIS_LIBUR,
        'tanggal' => today()->addDays(5),
    ]);

    loginKaryawanSebagai($pengaju);

    $this->postJson('/api/tukar-jadwal', [
        'mode' => 'tukar',
        'jadwal_id' => $jadwalAsal->id,
        'jadwal_tujuan_id' => $jadwalTujuan->id,
        'alasan' => 'Test tukar beda tanggal, sisi sendiri libur',
    ])->assertCreated()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.status', 'menunggu_rekan');
});

it('bisa mengajukan tukar beda tanggal kalau existing di asal (milik rekan tujuan) berjenis libur', function () {
    $pengaju = Karyawan::factory()->create(['instansi_id' => $this->instansi->id]);
    $tujuan = Karyawan::factory()->create(['instansi_id' => $this->instansi->id]);

    $jadwalAsal = Jadwal::factory()->create([
        'karyawan_id' => $pengaju->id,
        'shift_id' => $this->shift->id,
        'tanggal' => today()->addDays(3),
    ]);
    $jadwalTujuan = Jadwal::factory()->create([
        'karyawan_id' => $tujuan->id,
        'shift_id' => $this->shift->id,
        'tanggal' => today()->addDays(5),
    ]);

    // Rekan tujuan (B) kebetulan sudah punya baris LIBUR sendiri di tanggal asal (3)
    Jadwal::factory()->create([
        'karyawan_id' => $tujuan->id,
        'shift_id' => null,
        'jenis' => Jadwal::JENIS_LIBUR,
        'tanggal' => today()->addDays(3),
    ]);

    loginKaryawanSebagai($pengaju);

    $this->postJson('/api/tukar-jadwal', [
        'mode' => 'tukar',
        'jadwal_id' => $jadwalAsal->id,
        'jadwal_tujuan_id' => $jadwalTujuan->id,
        'alasan' => 'Test tukar beda tanggal, sisi rekan libur',
    ])->assertCreated()
        ->assertJsonPath('success', true);
});

it('menolak tukar beda tanggal kalau existing di tujuan berjenis KERJA (bukan libur)', function () {
    $pengaju = Karyawan::factory()->create(['instansi_id' => $this->instansi->id]);
    $tujuan = Karyawan::factory()->create(['instansi_id' => $this->instansi->id]);

    $jadwalAsal = Jadwal::factory()->create([
        'karyawan_id' => $pengaju->id,
        'shift_id' => $this->shift->id,
        'tanggal' => today()->addDays(3),
    ]);
    $jadwalTujuan = Jadwal::factory()->create([
        'karyawan_id' => $tujuan->id,
        'shift_id' => $this->shift->id,
        'tanggal' => today()->addDays(5),
    ]);

    // Pengaju sudah punya shift KERJA sendiri (bukan libur) di tanggal tujuan (5)
    Jadwal::factory()->create([
        'karyawan_id' => $pengaju->id,
        'shift_id' => $this->shift->id,
        'jenis' => Jadwal::JENIS_REGULER,
        'tanggal' => today()->addDays(5),
    ]);

    loginKaryawanSebagai($pengaju);

    $this->postJson('/api/tukar-jadwal', [
        'mode' => 'tukar',
        'jadwal_id' => $jadwalAsal->id,
        'jadwal_tujuan_id' => $jadwalTujuan->id,
        'alasan' => 'Test tukar beda tanggal, dua-duanya kerja',
    ])->assertStatus(422)
        ->assertJsonPath('message', 'Tidak bisa ditukar: salah satu karyawan sudah punya jadwal KERJA sendiri di tanggal pasangannya.');
});

it('menolak tukar beda tanggal kalau existing di asal (milik rekan tujuan) berjenis KERJA', function () {
    $pengaju = Karyawan::factory()->create(['instansi_id' => $this->instansi->id]);
    $tujuan = Karyawan::factory()->create(['instansi_id' => $this->instansi->id]);

    $jadwalAsal = Jadwal::factory()->create([
        'karyawan_id' => $pengaju->id,
        'shift_id' => $this->shift->id,
        'tanggal' => today()->addDays(3),
    ]);
    $jadwalTujuan = Jadwal::factory()->create([
        'karyawan_id' => $tujuan->id,
        'shift_id' => $this->shift->id,
        'tanggal' => today()->addDays(5),
    ]);

    Jadwal::factory()->create([
        'karyawan_id' => $tujuan->id,
        'shift_id' => $this->shift->id,
        'jenis' => Jadwal::JENIS_REGULER,
        'tanggal' => today()->addDays(3),
    ]);

    loginKaryawanSebagai($pengaju);

    $this->postJson('/api/tukar-jadwal', [
        'mode' => 'tukar',
        'jadwal_id' => $jadwalAsal->id,
        'jadwal_tujuan_id' => $jadwalTujuan->id,
        'alasan' => 'Test tukar beda tanggal, sisi rekan kerja',
    ])->assertStatus(422)
        ->assertJsonPath('message', 'Tidak bisa ditukar: salah satu karyawan sudah punya jadwal KERJA sendiri di tanggal pasangannya.');
});

it('riwayat menandai pengajuan yang sudah lewat tenggat', function () {
    $karyawan = Karyawan::factory()->create(['instansi_id' => $this->instansi->id]);
    $rekan = Karyawan::factory()->create(['instansi_id' => $this->instansi->id]);

    // Snapshot tanggal diisi booted() DARI JADWAL, jadi jadwalnya yang
    // harus bertanggal lampau — memberikannya lewat create() dibuang.
    $jadwalLewat = Jadwal::factory()->create([
        'karyawan_id' => $karyawan->id,
        'shift_id' => $this->shift->id,
        'tanggal' => today()->subDays(3),
    ]);
    $jadwalRekanLewat = Jadwal::factory()->create([
        'karyawan_id' => $rekan->id,
        'shift_id' => $this->shift->id,
        'tanggal' => today()->subDays(3),
    ]);

    TukarJadwal::create([
        'jadwal_id' => $jadwalLewat->id,
        'jadwal_tujuan_id' => $jadwalRekanLewat->id,
        'alasan' => 'uji',
        'status' => 'menunggu_rekan',
    ]);

    loginKaryawanSebagai($karyawan);

    $response = $this->getJson('/api/tukar-jadwal')->assertOk();

    expect($response->json('data.records.0.lewat_tenggat'))->toBeTrue();
});

it('riwayat tidak menandai pengajuan yang masih dalam tenggat', function () {
    $karyawan = Karyawan::factory()->create(['instansi_id' => $this->instansi->id]);
    $rekan = Karyawan::factory()->create(['instansi_id' => $this->instansi->id]);

    $jadwal = Jadwal::factory()->create([
        'karyawan_id' => $karyawan->id,
        'shift_id' => $this->shift->id,
        'tanggal' => today()->addDays(10),
    ]);
    $jadwalRekan = Jadwal::factory()->create([
        'karyawan_id' => $rekan->id,
        'shift_id' => $this->shift->id,
        'tanggal' => today()->addDays(10),
    ]);

    TukarJadwal::create([
        'jadwal_id' => $jadwal->id,
        'jadwal_tujuan_id' => $jadwalRekan->id,
        'alasan' => 'uji',
        'status' => 'menunggu_rekan',
    ]);

    loginKaryawanSebagai($karyawan);

    $response = $this->getJson('/api/tukar-jadwal')->assertOk();

    expect($response->json('data.records.0.lewat_tenggat'))->toBeFalse();
});

it('pengajuan yang sudah approved tidak ditandai lewat tenggat', function () {
    $karyawan = Karyawan::factory()->create(['instansi_id' => $this->instansi->id]);

    $jadwal = Jadwal::factory()->create([
        'karyawan_id' => $karyawan->id,
        'shift_id' => $this->shift->id,
        'tanggal' => today()->subDays(5),
    ]);

    // Tanggalnya memang sudah lewat — tapi pengajuannya sudah selesai,
    // tidak menunggu siapa pun. Menandainya "lewat tenggat" di riwayat
    // akan terbaca seperti ada yang gagal.
    TukarJadwal::create([
        'jadwal_id' => $jadwal->id,
        'tanggal_baru' => today()->subDays(2),
        'alasan' => 'uji',
        'status' => 'approved',
    ]);

    loginKaryawanSebagai($karyawan);

    $response = $this->getJson('/api/tukar-jadwal')->assertOk();

    expect($response->json('data.records.0.lewat_tenggat'))->toBeFalse();
});
