<?php

use App\Filament\Resources\Karyawans\Pages\ListKaryawans;
use App\Models\Instansi;
use App\Models\Karyawan;
use App\Models\KaryawanPolaRotasi;
use App\Models\KaryawanShift;
use App\Models\PolaRotasi;
use App\Models\Shift;

use function Pest\Livewire\livewire;

beforeEach(function () {
    actingAsAdmin();

    $this->instansi = Instansi::factory()->create();
    $this->shift = Shift::factory()->create([
        'instansi_id' => $this->instansi->id,
        'is_active' => true,
    ]);
});
/**
 * Yang TIDAK bisa diuji di sini: pratinjau (`Text::make` di skema modal).
 *
 * Diperiksa 30 Nov 2026 dengan dua probe — harness Livewire tidak merender
 * body modal setelah mountTableBulkAction(); kontainer
 * wire:partial="action-modals" keluar kosong di ->html(), bahkan untuk label
 * statis seperti "Berlaku mulai". Jadi assertSee() tidak akan pernah
 * menemukan isi modal, apa pun yang dicari.
 *
 * Konsekuensinya: injection $livewire ke closure Text::make — yang dipakai
 * pratinjau membaca getSelectedTableRecords() — tidak tersentuh test mana
 * pun. Kalau rusak karena upgrade Filament, baru ketahuan saat admin
 * membuka modalnya. Verifikasi manualnya ada di todo.md.
 */
// ── Mekanika modal: yang 16 test PerencanaAssignment tidak sentuh ────────

it('modal assign shift bisa dibuka', function () {
    $karyawan = Karyawan::factory()->umum()->create(['instansi_id' => $this->instansi->id]);

    livewire(ListKaryawans::class)
        ->mountTableBulkAction('assignShift', [$karyawan])
        ->assertOk();
});

it('assign shift hanya menulis untuk karyawan yang DICENTANG', function () {
    $dicentang = Karyawan::factory()->umum()->count(2)->create(['instansi_id' => $this->instansi->id]);
    $tidakDicentang = Karyawan::factory()->umum()->create(['instansi_id' => $this->instansi->id]);

    livewire(ListKaryawans::class)
        ->callTableBulkAction('assignShift', $dicentang, data: [
            'shift_id' => $this->shift->id,
            'tanggal_berlaku' => today()->toDateString(),
        ])
        ->assertHasNoTableBulkActionErrors();

    // Ini yang mengunci getSelectedTableRecords(): kalau yang terbaca
    // seluruh tabel dan bukan yang dicentang, orang ketiga ikut dapat baris.
    expect(KaryawanShift::count())->toBe(2)
        ->and(KaryawanShift::where('karyawan_id', $tidakDicentang->id)->exists())->toBeFalse();

    foreach ($dicentang as $karyawan) {
        expect(KaryawanShift::where('karyawan_id', $karyawan->id)
            ->where('shift_id', $this->shift->id)
            ->exists())->toBeTrue();
    }
});

it('assign shift tidak menulis apa pun kalau semua karyawan ditolak', function () {
    // Rotasi ditolak PerencanaAssignment::umum() — transaksi tidak boleh jalan
    $rotasi = Karyawan::factory()->rotasi()->count(2)->create(['instansi_id' => $this->instansi->id]);

    livewire(ListKaryawans::class)
        ->callTableBulkAction('assignShift', $rotasi, data: [
            'shift_id' => $this->shift->id,
            'tanggal_berlaku' => today()->toDateString(),
        ]);

    expect(KaryawanShift::count())->toBe(0);
});

it('assign shift menulis yang lolos dan melewati yang ditolak dalam satu aksi', function () {
    $umum = Karyawan::factory()->umum()->create(['instansi_id' => $this->instansi->id]);
    $rotasi = Karyawan::factory()->rotasi()->create(['instansi_id' => $this->instansi->id]);

    livewire(ListKaryawans::class)
        ->callTableBulkAction('assignShift', [$umum, $rotasi], data: [
            'shift_id' => $this->shift->id,
            'tanggal_berlaku' => today()->toDateString(),
        ]);

    expect(KaryawanShift::count())->toBe(1)
        ->and(KaryawanShift::where('karyawan_id', $umum->id)->exists())->toBeTrue();
});

it('modal assign pola rotasi menulis KaryawanPolaRotasi untuk yang dicentang', function () {
    $pola = PolaRotasi::factory()->create([
        'instansi_id' => $this->instansi->id,
        'unit_kerja' => 'IGD',
        'is_active' => true,
        'langkah' => [
            ['shift_id' => $this->shift->id, 'libur' => false],
            ['shift_id' => null, 'libur' => true],
        ],
    ]);

    $karyawans = Karyawan::factory()->rotasi()->count(2)->create([
        'instansi_id' => $this->instansi->id,
        'unit_kerja' => 'IGD',
    ]);

    livewire(ListKaryawans::class)
        ->callTableBulkAction('assignPolaRotasi', $karyawans, data: [
            'pola_rotasi_id' => $pola->id,
            'tanggal_mulai' => today()->toDateString(),
        ])
        ->assertHasNoTableBulkActionErrors();

    expect(KaryawanPolaRotasi::count())->toBe(2);

    // Anchor di-stagger, jadi dua orang TIDAK boleh punya anchor sama.
    // Logikanya sendiri sudah dikunci 16 test PerencanaAssignment — yang
    // diuji di sini: hasilnya benar-benar sampai ke DB lewat modal.
    expect(KaryawanPolaRotasi::distinct()->pluck('tanggal_mulai')->count())->toBe(2);
});

it('assign pola rotasi tidak menulis apa pun kalau unit kerjanya beda', function () {
    $pola = PolaRotasi::factory()->create([
        'instansi_id' => $this->instansi->id,
        'unit_kerja' => 'IGD',
        'is_active' => true,
        'langkah' => [['shift_id' => $this->shift->id, 'libur' => false]],
    ]);

    $karyawan = Karyawan::factory()->rotasi()->create([
        'instansi_id' => $this->instansi->id,
        'unit_kerja' => 'ICU',
    ]);

    livewire(ListKaryawans::class)
        ->callTableBulkAction('assignPolaRotasi', [$karyawan], data: [
            'pola_rotasi_id' => $pola->id,
            'tanggal_mulai' => today()->toDateString(),
        ]);

    expect(KaryawanPolaRotasi::count())->toBe(0);
});

