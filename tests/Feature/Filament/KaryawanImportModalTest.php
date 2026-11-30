<?php

use App\Exports\KaryawanTemplateExport;
use App\Filament\Resources\Karyawans\Pages\ListKaryawans;
use App\Models\Instansi;
use App\Models\Karyawan;
use Illuminate\Support\Facades\Storage;

use function Pest\Livewire\livewire;

beforeEach(function () {
    actingAsAdmin();
    Storage::fake('local');

    $this->instansi = Instansi::factory()->create();
});

/** Menaruh .xlsx di folder import seperti yang dilakukan FileUpload. */
function simpanBerkasImport(array $sheets, string $nama = 'data.xlsx'): string
{
    $path = 'import-karyawan/' . $nama;

    Storage::disk('local')->put($path, file_get_contents(buatBerkasXlsx($sheets)));

    return $path;
}

function sheetDataValid(): array
{
    return [
        KaryawanTemplateExport::SHEET_DATA => [
            headerTemplate(),
            barisXlsx('NIP-001', 'Budi Santoso'),
            barisXlsx('NIP-002', 'Siti Aminah'),
        ],
        'Petunjuk' => sheetPetunjuk(),
    ];
}

// ── Pembersihan berkas yatim ─────────────────────────────────────────────

it('bersihkanBerkasLama menghapus berkas lebih tua dari sehari, menyisakan yang baru', function () {
    Storage::disk('local')->put('import-karyawan/lama.xlsx', 'isi');
    Storage::disk('local')->put('import-karyawan/baru.xlsx', 'isi');

    touch(
        Storage::disk('local')->path('import-karyawan/lama.xlsx'),
        now()->subDays(2)->timestamp,
    );

    (new ReflectionMethod(ListKaryawans::class, 'bersihkanBerkasLama'))
        ->invoke(new ListKaryawans());

    expect(Storage::disk('local')->exists('import-karyawan/lama.xlsx'))->toBeFalse()
        ->and(Storage::disk('local')->exists('import-karyawan/baru.xlsx'))->toBeTrue();
});

it('bersihkanBerkasLama tidak error kalau foldernya belum pernah ada', function () {
    expect(Storage::disk('local')->exists('import-karyawan'))->toBeFalse();

    (new ReflectionMethod(ListKaryawans::class, 'bersihkanBerkasLama'))
        ->invoke(new ListKaryawans());

    expect(Storage::disk('local')->exists('import-karyawan'))->toBeFalse();
});

// ── Commit: berkas dibaca ULANG, bukan dari hasil dry-run ────────────────

it('commit menulis karyawan dari berkas yang disimpan langkah 1', function () {
    $path = simpanBerkasImport(sheetDataValid());

    livewire(ListKaryawans::class)
        ->set('berkasImport', $path)
        ->set('instansiImport', $this->instansi->id)
        ->set('pratinjauImport', ['siap' => 2, 'ditolak' => [], 'peringatan' => [], 'ringkasan' => '2 siap'])
        ->call('jalankanImport');

    expect(Karyawan::count())->toBe(2)
        ->and(Karyawan::whereIn('nip', ['NIP-001', 'NIP-002'])->count())->toBe(2);
});

it('commit membaca ulang berkas, bukan memakai angka pratinjau', function () {
    // Pratinjau bilang 2 siap, tapi berkasnya cuma punya 1 baris valid.
    // Kalau commit memakai $pratinjauImport, angkanya akan menang atas isi
    // berkas — inilah yang dicegah desain dua-langkah ini.
    $path = simpanBerkasImport([
        KaryawanTemplateExport::SHEET_DATA => [
            headerTemplate(),
            barisXlsx('NIP-001', 'Budi Santoso'),
        ],
        'Petunjuk' => sheetPetunjuk(),
    ]);

    livewire(ListKaryawans::class)
        ->set('berkasImport', $path)
        ->set('instansiImport', $this->instansi->id)
        ->set('pratinjauImport', ['siap' => 2, 'ditolak' => [], 'peringatan' => [], 'ringkasan' => '2 siap'])
        ->call('jalankanImport');

    expect(Karyawan::count())->toBe(1);
});

it('commit membuang berkasnya setelah selesai', function () {
    $path = simpanBerkasImport(sheetDataValid());

    livewire(ListKaryawans::class)
        ->set('berkasImport', $path)
        ->set('instansiImport', $this->instansi->id)
        ->set('pratinjauImport', ['siap' => 2, 'ditolak' => [], 'peringatan' => [], 'ringkasan' => '2 siap'])
        ->call('jalankanImport');

    expect(Storage::disk('local')->exists($path))->toBeFalse();
});

it('commit tanpa berkas tidak menulis apa pun', function () {
    livewire(ListKaryawans::class)
        ->set('berkasImport', null)
        ->set('instansiImport', $this->instansi->id)
        ->call('jalankanImport');

    expect(Karyawan::count())->toBe(0);
});

it('commit dengan sheet yang hilang tidak menulis apa pun', function () {
    $path = simpanBerkasImport(['Sheet1' => [headerTemplate(), barisXlsx('NIP-001', 'Budi')]]);

    livewire(ListKaryawans::class)
        ->set('berkasImport', $path)
        ->set('instansiImport', $this->instansi->id)
        ->set('pratinjauImport', ['siap' => 1, 'ditolak' => [], 'peringatan' => [], 'ringkasan' => '1 siap'])
        ->call('jalankanImport');

    expect(Karyawan::count())->toBe(0)
        ->and(Storage::disk('local')->exists($path))->toBeFalse();
});

// ── Lubang yang belum ditutup ────────────────────────────────────────────

it('commit dengan berkas yang sudah terhapus dari disk tidak error', function () {
    // Jalur nyata: pratinjau dibuka, ditinggal semalam, berkasnya dibersihkan
    // bersihkanBerkasLama() milik import admin lain. berkasImport TIDAK null,
    // jadi penjaga di awal action tidak menolong. Sebelum 30 Nov 2026 ini
    // halaman error 500 — FileNotFoundException, bukan SheetNotFoundException.
    $komponen = livewire(ListKaryawans::class)
        ->set('berkasImport', 'import-karyawan/sudah-hilang.xlsx')
        ->set('instansiImport', $this->instansi->id)
        ->set('pratinjauImport', ['siap' => 1, 'ditolak' => [], 'peringatan' => [], 'ringkasan' => '1 siap'])
        ->call('jalankanImport');

    expect(Karyawan::count())->toBe(0)
        ->and($komponen->get('berkasImport'))->toBeNull()
        ->and($komponen->get('pratinjauImport'))->toBe([]);
});
