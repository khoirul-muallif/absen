<?php

// tests/Feature/Filament/KuotaCutiResourceTest.php

use App\Filament\Resources\KuotaCutis\Pages\CreateKuotaCuti;
use App\Filament\Resources\KuotaCutis\Pages\ListKuotaCutis;
use App\Models\JenisCuti;
use App\Models\Karyawan;
use App\Models\KuotaCuti;

use function Pest\Livewire\livewire;

beforeEach(function () {
    actingAsAdmin();
    $this->karyawan = Karyawan::factory()->create();
    $this->jenisCuti = JenisCuti::factory()->create(['default_kuota' => 12]);
});

it('menampilkan daftar kuota cuti', function () {
    $records = KuotaCuti::factory()->count(3)->create();

    livewire(ListKuotaCutis::class)
        ->assertCanSeeTableRecords($records);
});

it('bisa membuat kuota cuti dengan data valid', function () {
    livewire(CreateKuotaCuti::class)
        ->fillForm([
            'karyawan_id' => $this->karyawan->id,
            'jenis_cuti_id' => $this->jenisCuti->id,
            'tahun' => 2026,
            'kuota' => 12,
            'terpakai' => 0,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(KuotaCuti::where('karyawan_id', $this->karyawan->id)->exists())->toBeTrue();
});

it('menolak duplikat kuota untuk karyawan+jenis_cuti+tahun yang sama', function () {
    KuotaCuti::factory()->create([
        'karyawan_id' => $this->karyawan->id,
        'jenis_cuti_id' => $this->jenisCuti->id,
        'tahun' => 2026,
    ]);

    livewire(CreateKuotaCuti::class)
        ->fillForm([
            'karyawan_id' => $this->karyawan->id,
            'jenis_cuti_id' => $this->jenisCuti->id,
            'tahun' => 2026,
            'kuota' => 12,
            'terpakai' => 0,
        ])
        ->call('create')
        ->assertHasFormErrors(['tahun']);

    expect(KuotaCuti::where('karyawan_id', $this->karyawan->id)
        ->where('jenis_cuti_id', $this->jenisCuti->id)
        ->where('tahun', 2026)
        ->count())->toBe(1);
});

it('mengizinkan kuota sama untuk tahun yang berbeda', function () {
    KuotaCuti::factory()->create([
        'karyawan_id' => $this->karyawan->id,
        'jenis_cuti_id' => $this->jenisCuti->id,
        'tahun' => 2025,
    ]);

    livewire(CreateKuotaCuti::class)
        ->fillForm([
            'karyawan_id' => $this->karyawan->id,
            'jenis_cuti_id' => $this->jenisCuti->id,
            'tahun' => 2026, // tahun beda, harus boleh
            'kuota' => 12,
            'terpakai' => 0,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(KuotaCuti::where('karyawan_id', $this->karyawan->id)
        ->where('jenis_cuti_id', $this->jenisCuti->id)
        ->count())->toBe(2);
});

it('mengizinkan edit record tanpa kena unique constraint dirinya sendiri', function () {
    $kuota = KuotaCuti::factory()->create([
        'karyawan_id' => $this->karyawan->id,
        'jenis_cuti_id' => $this->jenisCuti->id,
        'tahun' => 2026,
        'kuota' => 12,
        'terpakai' => 0,
    ]);

    livewire(\App\Filament\Resources\KuotaCutis\Pages\EditKuotaCuti::class, [
        'record' => $kuota->id,
    ])
        ->fillForm([
            'karyawan_id' => $this->karyawan->id,
            'jenis_cuti_id' => $this->jenisCuti->id,
            'tahun' => 2026, // sama persis, harusnya boleh (edit diri sendiri)
            'kuota' => 15,
            'terpakai' => 2,
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($kuota->fresh())->kuota->toBe(15)->and($kuota->fresh()->terpakai)->toBe(2);
});

// ── Semester (fase 100) ──────────────────────────────────────────────────
//
// Jenis cuti semesteran punya SATU BARIS PER SEMESTER. Sebelum 30 Nov 2026
// form tidak mengenal kolom ini sama sekali, jadi baris buatan admin selalu
// bersemester 0 — dan tidak akan pernah ditemukan afterApprove(), yang
// mencari lewat semesterDari() (1 atau 2).

it('admin bisa membuat baris kuota untuk semester tertentu', function () {
    $semesteran = JenisCuti::factory()->create([
        'nama' => 'Cuti Tahunan Semesteran',
        'periode_kuota' => JenisCuti::PERIODE_SEMESTERAN,
        'default_kuota' => 6,
    ]);

    livewire(CreateKuotaCuti::class)
        ->fillForm([
            'karyawan_id' => $this->karyawan->id,
            'jenis_cuti_id' => $semesteran->id,
            'semester' => 1,
            'tahun' => 2027,
            'kuota' => 6,
            'terpakai' => 0,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(KuotaCuti::untuk($this->karyawan->id, $semesteran->id, 2027, 1))->not->toBeNull();
});

it('semester 2 bisa dibuat walau semester 1 sudah ada', function () {
    // Rule unik lama memeriksa (karyawan, jenis, tahun) tanpa semester, jadi
    // ini ditolak dengan pesan yang menyuruh mengedit baris periode LAIN.
    $semesteran = JenisCuti::factory()->create([
        'periode_kuota' => JenisCuti::PERIODE_SEMESTERAN,
        'default_kuota' => 6,
    ]);

    KuotaCuti::create([
        'karyawan_id' => $this->karyawan->id,
        'jenis_cuti_id' => $semesteran->id,
        'tahun' => 2027,
        'semester' => 1,
        'kuota' => 6,
        'terpakai' => 0,
    ]);

    livewire(CreateKuotaCuti::class)
        ->fillForm([
            'karyawan_id' => $this->karyawan->id,
            'jenis_cuti_id' => $semesteran->id,
            'semester' => 2,
            'tahun' => 2027,
            'kuota' => 6,
            'terpakai' => 0,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(KuotaCuti::where('karyawan_id', $this->karyawan->id)
        ->where('jenis_cuti_id', $semesteran->id)
        ->count())->toBe(2);
});

it('menolak duplikat di semester yang sama', function () {
    $semesteran = JenisCuti::factory()->create([
        'periode_kuota' => JenisCuti::PERIODE_SEMESTERAN,
        'default_kuota' => 6,
    ]);

    KuotaCuti::create([
        'karyawan_id' => $this->karyawan->id,
        'jenis_cuti_id' => $semesteran->id,
        'tahun' => 2027,
        'semester' => 1,
        'kuota' => 6,
        'terpakai' => 0,
    ]);

    livewire(CreateKuotaCuti::class)
        ->fillForm([
            'karyawan_id' => $this->karyawan->id,
            'jenis_cuti_id' => $semesteran->id,
            'semester' => 1,
            'tahun' => 2027,
            'kuota' => 6,
            'terpakai' => 0,
        ])
        ->call('create')
        ->assertHasFormErrors(['tahun']);

    expect(KuotaCuti::count())->toBe(1);
});

it('field semester disembunyikan untuk jenis tahunan, terlihat untuk semesteran', function () {
    $semesteran = JenisCuti::factory()->create(['periode_kuota' => JenisCuti::PERIODE_SEMESTERAN]);

    livewire(CreateKuotaCuti::class)
        ->fillForm(['jenis_cuti_id' => $this->jenisCuti->id])
        ->assertFormFieldHidden('semester')
        ->fillForm(['jenis_cuti_id' => $semesteran->id])
        ->assertFormFieldVisible('semester');
});
