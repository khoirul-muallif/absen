<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use App\Models\Cuti;
use App\Models\Dinas;
use App\Models\HariLibur;
use App\Models\Shift;
use Carbon\Carbon;
use App\Models\Concerns\MembersihkanBerkas;
use App\Support\PemberiKuotaCuti;

class Karyawan extends Authenticatable
{
    use HasApiTokens, Notifiable, HasFactory, MembersihkanBerkas;

    protected $table = 'karyawan';

    const TIPE_UMUM = 'umum';

    const TIPE_ROTASI = 'rotasi';

    /**
     * Password awal untuk karyawan baru (import) dan untuk reset oleh admin.
     * Panjangnya TEPAT di batas min:8 milik AuthController::ubahPassword() —
     * memperpendeknya membuat karyawan dapat password yang lebih lemah
     * daripada yang boleh dia pilih sendiri. Dikunci test.
     */
    const PASSWORD_DEFAULT = 'password';

    protected $fillable = [
        'instansi_id',
        'nip',
        'nama',
        'username',
        'email',
        'password',
        'nomor_telepon',
        'foto_profil',
        'foto_wajah',
        'status_pegawai',
        'role',
        'unit_kerja',
        'jabatan',
        'tanggal_bergabung',
        'harus_ganti_password',
        'is_active',
        'tipe_jadwal',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'foto_wajah',
    ];

    protected array $kolomBerkas = [
        'foto_profil' => 'public',
        'foto_wajah'  => 'public',
    ];

    protected $casts = [
        'tanggal_bergabung' => 'date',
        'is_active'         => 'boolean',
        'password'          => 'hashed',
        'harus_ganti_password' => 'boolean',
    ];

    // ── Routing notifikasi ───────────────────────────────────────────────

    /**
     * Null = karyawan tidak punya email. Laravel MailChannel berhenti
     * sendiri kalau route-nya kosong, jadi notifikasi mail dilewati
     * tanpa error. Return type sebelumnya `string` — begitu ada satu
     * karyawan tanpa email, memanggil ini melempar TypeError.
     */
    public function routeNotificationForMail(): ?string
    {
        return $this->email;
    }

    // ── Relasi ───────────────────────────────────────────────────────────

    public function instansi(): BelongsTo
    {
        return $this->belongsTo(Instansi::class);
    }

    public function shift(): BelongsToMany
    {
        return $this->belongsToMany(Shift::class, 'karyawan_shift')
            ->withPivot(['tanggal_berlaku', 'tanggal_berakhir'])
            ->withTimestamps();
    }

    public function shiftAktif(): HasOne
    {
        return $this->hasOne(KaryawanShift::class)
            ->where('tanggal_berlaku', '<=', today())
            ->where(fn ($q) => $q->whereNull('tanggal_berakhir')
                ->orWhere('tanggal_berakhir', '>=', today()))
            ->latestOfMany('tanggal_berlaku');
    }

    public function absensi(): HasMany
    {
        return $this->hasMany(Absensi::class);
    }

    public function absensiHariIni(): HasOne
    {
        return $this->hasOne(Absensi::class)
            ->whereDate('tanggal', today());
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    public function jadwals(): HasMany
    {
        return $this->hasMany(Jadwal::class);
    }

    public function cutis(): HasMany
    {
        return $this->hasMany(Cuti::class);
    }

    public function izins(): HasMany
    {
        return $this->hasMany(Izin::class);
    }

    public function lemburs(): HasMany
    {
        return $this->hasMany(Lembur::class);
    }

    public function dinas(): HasMany
    {
        return $this->hasMany(Dinas::class);
    }

    public function kuotaCutis(): HasMany
    {
        return $this->hasMany(KuotaCuti::class);
    }

    public function karyawanShift(): HasMany
    {
        return $this->hasMany(KaryawanShift::class);
    }

    /**
     * Assignment pola rotasi. Pasangan dari karyawanShift() untuk tipe rotasi —
     * sebelumnya relasi ini tidak pernah didefinisikan di model.
     */
    public function karyawanPolaRotasis(): HasMany
    {
        return $this->hasMany(KaryawanPolaRotasi::class);
    }

    public function isRotasi(): bool
    {
        return $this->tipe_jadwal === self::TIPE_ROTASI;
    }

    public function isUmum(): bool
    {
        return $this->tipe_jadwal === self::TIPE_UMUM;
    }

    /**
     * Apakah karyawan ini punya assignment penjadwalan (shift periode untuk
     * tipe umum, atau pola rotasi untuk tipe rotasi)?
     *
     * Dipakai guard di KaryawanForm: mengubah tipe_jadwal saat assignment masih
     * ada akan meninggalkan baris yang menurut guard fase 18 seharusnya
     * mustahil — karyawan rotasi yang punya KaryawanShift, atau sebaliknya.
     * Anomali itu selama ini baru terdeteksi belakangan oleh command
     * karyawan:cek-tipe-jadwal (fase 13); lebih masuk akal dicegah di sumbernya.
     */
    public function punyaAssignmentJadwal(): bool
    {
        return $this->karyawanShift()->exists()
            || $this->karyawanPolaRotasis()->exists();
    }

    /**
     * Apakah karyawan ini sudah punya riwayat transaksi?
     *
     * SELURUH FK ke karyawan_id memakai ON DELETE CASCADE (lihat SCHEMA.md),
     * jadi menghapus satu karyawan melenyapkan absensi, cuti, izin, lembur,
     * dinas, jadwal, kuota, dan assignment-nya sekaligus — permanen, tanpa
     * jejak. Untuk karyawan yang sudah berhenti bekerja, yang benar adalah
     * menonaktifkan (is_active = false), bukan menghapus.
     */
    public function punyaRiwayat(): bool
    {
        return $this->absensi()->exists()
            || $this->cutis()->exists()
            || $this->izins()->exists()
            || $this->lemburs()->exists()
            || $this->dinas()->exists()
            || $this->jadwals()->exists()
            || $this->kuotaCutis()->exists()
            || $this->punyaAssignmentJadwal();
    }



    /**
     * Shift yang SEHARUSNYA dijalani karyawan pada tanggal ini.
     * Null = tidak ada kewajiban masuk.
     *
     * Sumber kebenaran tunggal untuk pengingat & rekap harian.
     * Urutan cek: cuti/dinas approved -> libur instansi -> jadwal -> fallback shift periode.
     */
    public function shiftYangDiharapkanPada(Carbon $tanggal): ?Shift
    {
        // Cuti/Dinas approved menang atas semua (tidak berubah)
        $cutiAtauDinas = Cuti::where('karyawan_id', $this->id)
                ->where('status', 'approved')
                ->whereDate('tanggal_mulai', '<=', $tanggal)
                ->whereDate('tanggal_selesai', '>=', $tanggal)
                ->exists()
            || Dinas::where('karyawan_id', $this->id)
                ->where('status', 'approved')
                ->whereDate('tanggal_mulai', '<=', $tanggal)
                ->whereDate('tanggal_selesai', '>=', $tanggal)
                ->exists();

        if ($cutiAtauDinas) {
            return null;
        }

        // Rotasi: Jadwal adalah satu-satunya sumber kebenaran.
        // Libur nasional sudah diperhitungkan generator (flag berlaku_saat_libur_nasional),
        // jadi TIDAK dicek ulang lewat HariLibur di sini.
        if ($this->isRotasi()) {
            $jadwal = $this->jadwals()
                ->whereDate('tanggal', $tanggal)
                ->with('shift')
                ->first();

            if (! $jadwal || $jadwal->jenis === Jadwal::JENIS_LIBUR) {
                return null;
            }

            return $jadwal->shift;
        }

        // Umum: libur instansi berlaku (cuti bersama tetap tidak meliburkan, lewat scope)
        $adaLibur = HariLibur::where('instansi_id', $this->instansi_id)
            ->meliburkan()
            ->whereDate('tanggal', $tanggal)
            ->exists();

        if ($adaLibur) {
            return null;
        }

        $jadwal = $this->jadwals()
            ->whereDate('tanggal', $tanggal)
            ->with('shift')
            ->first();

        if ($jadwal) {
            if ($jadwal->jenis === Jadwal::JENIS_LIBUR) {
                return null;
            }

            return in_array($jadwal->jenis, [Jadwal::JENIS_REGULER, Jadwal::JENIS_PIKET], true)
                ? $jadwal->shift
                : null;
        }

        $ks = $this->karyawanShift()
            ->whereDate('tanggal_berlaku', '<=', $tanggal)
            ->where(fn ($q) => $q->whereNull('tanggal_berakhir')
                ->orWhereDate('tanggal_berakhir', '>=', $tanggal))
            ->with('shift')
            ->latest('tanggal_berlaku')
            ->first();

        $shift = $ks?->shift;

        if (! $shift || ! $shift->adalahHariKerja($tanggal)) {
            return null;
        }

        return $shift;
    }

    /**
     * Anomali: karyawan rotasi yang seharusnya masuk tapi tidak punya Jadwal.
     * Dipakai RekapHarian untuk stat jadwal_hilang. Pengingat TIDAK mengirim
     * notifikasi untuk kondisi ini, karena bukan tanggung jawab karyawan.
     */
    public function jadwalRotasiHilangPada(Carbon $tanggal): bool
    {
        return $this->isRotasi()
            && ! $this->jadwals()->whereDate('tanggal', $tanggal)->exists();
    }

    /**
     * Karyawan aktif yang tidak punya dasar penjadwalan apa pun pada tanggal
     * ini — tidak punya KaryawanShift yang berlaku, DAN tidak punya baris
     * Jadwal. Mereka inilah yang akan ditolak AbsensiController::masuk()
     * dengan "Tidak ada shift aktif untuk hari ini".
     *
     * Kondisi tanggalnya SALINAN langkah 5 controller. Kalau yang di sana
     * berubah, yang di sini harus ikut — kalau tidak, filter ini berbohong.
     *
     * Rotasi yang hari ini libur TIDAK ikut: dia punya baris jenis='libur',
     * dan controller memberinya pesan sendiri, bukan pesan ambigu ini.
     *
     * Baris Jadwal yang ada tapi shift_id-nya null (anomali) juga tidak
     * ikut, walau controller menolaknya dengan pesan yang sama. Itu kasus
     * cuti/dinas yang sinkronisasinya pincang, sudah punya detektor sendiri
     * di RekapHarian ('jadwal_hilang') — bukan "belum disiapkan admin".
     */
    public function scopeTidakBisaAbsenPada($query, ?Carbon $tanggal = null)
    {
        $tanggal ??= today();

        return $query
            ->where('is_active', true)
            ->whereDoesntHave('karyawanShift', fn ($q) => $q
                ->whereDate('tanggal_berlaku', '<=', $tanggal)
                ->where(fn ($sub) => $sub
                    ->whereNull('tanggal_berakhir')
                    ->orWhereDate('tanggal_berakhir', '>=', $tanggal)))
            ->whereDoesntHave('jadwals', fn ($q) => $q
                ->whereDate('tanggal', $tanggal));
    }

    /**
     * Username default dari nama: gelar dibuang, huruf kecil, hanya huruf
     * dan angka, maksimal 30 karakter. Kalau sudah terpakai, ditambahi
     * angka urut (aguspranowo, aguspranowo2, ...).
     *
     * $kecualikanId dipakai saat EDIT — supaya username milik karyawan
     * itu sendiri tidak dianggap bentrok dengan dirinya sendiri.
     */
    public static function generateUsername(string $nama, ?int $kecualikanId = null): string
    {
        // Buang gelar di akhir: S.Kom, M.Kom, S.E, A.Md, S.Kep, Ns, dll.
        // Polanya: satu-dua huruf, titik, lalu huruf — berulang di akhir nama.
        $bersih = preg_replace('/[\s,]+(?:[A-Za-z]{1,4}\.)+[A-Za-z]*\.?$/u', '', trim($nama));
        $bersih = $bersih !== '' ? $bersih : $nama;

        $dasar = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $bersih));
        $dasar = substr($dasar, 0, 30);

        if ($dasar === '') {
            $dasar = 'karyawan';
        }

        $kandidat = $dasar;
        $urutan = 1;

        while (static::query()
            ->where('username', $kandidat)
            ->when($kecualikanId, fn ($q) => $q->where('id', '!=', $kecualikanId))
            ->exists()
        ) {
            $urutan++;
            // Potong dasarnya supaya total tetap <= 30 setelah ditambah angka.
            $kandidat = substr($dasar, 0, 30 - strlen((string) $urutan)) . $urutan;
        }

        return $kandidat;
    }

    /**
     * Karyawan aktif yang BERHAK kuota cuti periode ini tapi barisnya belum
     * dibuat — langkah 4 prasyarat deploy yang tertinggal.
     *
     * BEDA dari scopeTidakBisaAbsenPada() di atas yang murni query: syarat
     * "berhak" itu rumus masa kerja di PemberiKuotaCuti::hitungKuota(), dan
     * menyalinnya ke SQL berarti rumusnya hidup di dua tempat. Scope ini
     * menyaring KASAR di SQL (aktif, punya tanggal_bergabung, belum punya
     * baris), lalu menyaring halus di PHP lewat hitungKuota() — satu-satunya
     * tempat rumusnya ditulis.
     *
     * Harganya satu query tambahan plus aritmetika per karyawan yang lolos
     * saringan kasar. Karyawan yang sudah punya baris tidak pernah sampai ke
     * PHP.
     *
     * Karyawan yang belum setahun masa kerja TIDAK ikut: mereka memang belum
     * berhak, dan menampilkannya sebagai "tertinggal" akan berbohong.
     */
    public function scopeBelumPunyaKuotaCuti($query, ?int $tahun = null, ?int $semester = null)
    {
        $tahun ??= today()->year;

        $jenisBerkuota = JenisCuti::where('is_active', true)
            ->where('potong_kuota', true)
            ->get();

        if ($jenisBerkuota->isEmpty()) {
            return $query->whereRaw('1 = 0');
        }

        $kandidat = static::query()
            ->where('is_active', true)
            ->whereNotNull('tanggal_bergabung')
            ->get(['id', 'tanggal_bergabung']);

        $tertinggal = [];

        foreach ($kandidat as $karyawan) {
            foreach ($jenisBerkuota as $jenis) {
                $periode = $jenis->periode_kuota === JenisCuti::PERIODE_SEMESTERAN
                    ? ($semester !== null ? [$semester] : [1, 2])
                    : [0];

                foreach ($periode as $sem) {
                    $kuota = PemberiKuotaCuti::hitungKuota(
                        $karyawan->tanggal_bergabung, $tahun, $sem, $jenis->default_kuota
                    );

                    if ($kuota === 0) {
                        continue; // belum berhak — bukan tertinggal
                    }

                    if (KuotaCuti::untuk($karyawan->id, $jenis->id, $tahun, $sem) === null) {
                        $tertinggal[] = $karyawan->id;
                        break 2;
                    }
                }
            }
        }

        return $query->whereIn('id', $tertinggal);
    }

}
