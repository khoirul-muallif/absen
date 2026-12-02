<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Jadwal extends Model
{
    use HasFactory;

    protected $fillable = [
        'karyawan_id', 'shift_id', 'tanggal', 'jenis', 'libur_nasional','keterangan','sumber',
    ];

    protected $casts = [
        'tanggal' => 'date',
        'libur_nasional' => 'boolean',
    ];

    const JENIS_REGULER = 'reguler';
    const JENIS_PIKET = 'piket';
    const JENIS_LIBUR = 'libur';
    const JENIS_CUTI = 'cuti';
    const JENIS_DINAS = 'dinas';

    public function karyawan(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class);
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class);
    }

    public function tukarJadwalDiajukan(): HasOne
    {
        return $this->hasOne(TukarJadwal::class, 'jadwal_id');
    }

    public function tukarJadwalDitujukan(): HasOne
    {
        return $this->hasOne(TukarJadwal::class, 'jadwal_tujuan_id');
    }

    /**
     * Nama hari libur nasional di tanggal baris ini, dari `hari_liburs`.
     *
     * TIDAK memeriksa kolom `libur_nasional` lagi (diubah 2 Des 2026).
     * Kolom itu menandai BARIS yang jatuh KARENA libur nasional (fase 95),
     * jadi rotasi yang liburnya datang dari langkah pola mendapat `false`
     * walau tanggalnya tanggal merah — terlihat di data dummy: 72 baris
     * `true` dan 20 `false` di tanggal yang sama.
     *
     * Yang ditanyakan pemakainya adalah "tanggal ini libur nasional?",
     * bukan "baris ini menandainya?". Sumbernya `hari_liburs`, sejalan
     * dengan API (fase 102) dan TerapkanHariLibur (fase 103).
     */
    public function namaLiburNasional(): ?string
    {
        return HariLibur::where('instansi_id', $this->karyawan?->instansi_id)
            ->meliburkan()
            ->whereDate('tanggal', $this->tanggal)
            ->value('nama');
    }

    /**
     * Kalimat jejak yang dititipkan ke baris jadwal yang BERTAHAN saat baris
     * libur ini diserap/ditimpa oleh TukarJadwal::approveAndSwap().
     *
     * Dipanggil SEBELUM baris ini di-delete/di-update — sesudahnya
     * tanggalnya sudah tidak bisa dibaca lagi.
     */
    public function jejakLiburNasional(int $tukarJadwalId): ?string
    {
        $nama = $this->namaLiburNasional();

        if ($nama === null) {
            return null;
        }

        return "[Tukar #{$tukarJadwalId}] menggantikan libur nasional: {$nama}"
            . ' (' . $this->tanggal->format('d M Y') . ')';
    }

    /**
     * Append, bukan timpa: keterangan lama (mis. "Otomatis dari generator
     * jadwal bulanan") tetap berguna untuk melacak asal baris.
     */
    public static function gabungKeterangan(?string $lama, ?string $tambahan): ?string
    {
        if (! $tambahan) {
            return $lama;
        }

        return $lama ? trim($lama) . ' | ' . $tambahan : $tambahan;
    }
}
