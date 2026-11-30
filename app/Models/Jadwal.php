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
     * Sumbernya BUKAN `keterangan`: GenerateJadwalRotasi tidak menulis
     * keterangan sama sekali, dan GenerateJadwalBulanan cuma menulis
     * kalimat generik tanpa nama liburnya. Pilihan sumber ini sama dengan
     * command backfill (jadwal:backfill-libur-nasional).
     *
     * Null kalau barisnya bukan libur nasional, atau kalau baris
     * hari_liburs-nya sudah dihapus admin sesudah jadwal digenerate.
     */
    public function namaLiburNasional(): ?string
    {
        if (! $this->libur_nasional) {
            return null;
        }

        return HariLibur::where('instansi_id', $this->karyawan?->instansi_id)
            ->meliburkan()
            ->whereDate('tanggal', $this->tanggal)
            ->value('nama');
    }

    /**
     * Kalimat jejak yang dititipkan ke baris jadwal yang BERTAHAN saat baris
     * libur nasional ini diserap/ditimpa oleh TukarJadwal::approveAndSwap().
     *
     * Dipanggil SEBELUM baris ini di-delete/di-update — sesudahnya
     * libur_nasional dan tanggalnya sudah tidak bisa dibaca lagi.
     */
    public function jejakLiburNasional(int $tukarJadwalId): ?string
    {
        if (! $this->libur_nasional) {
            return null;
        }

        $nama = $this->namaLiburNasional();

        return "[Tukar #{$tukarJadwalId}] menggantikan libur nasional"
            . ($nama ? ": {$nama}" : '')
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
