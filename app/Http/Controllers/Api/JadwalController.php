<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\HariLibur;
use App\Models\Jadwal;
use App\Models\TukarJadwal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class JadwalController extends Controller
{
    /**
     * GET /api/jadwal/saya
     * Jadwal milik karyawan yang login dalam rentang tanggal.
     *
     * Dipakai DUA layar dengan kebutuhan berbeda: picker jadwal_id di form
     * Tukar Jadwal, dan kalender di JadwalScreen.
     *
     * TIDAK menyaring cuti/dinas (dicabut 2 Des 2026). Filter itu dulu ada
     * di sini untuk kebutuhan TukarJadwal, lalu kalender memakai endpoint
     * yang sama dan ikut kehilangan keduanya — karyawan tidak bisa melihat
     * cutinya sendiri di kalender, dan dua entri legenda ("Cuti", "Dinas")
     * tidak pernah bisa muncul sejak awal.
     *
     * Aturan "apa yang bisa ditukar" sekarang di TukarJadwalFormScreen
     * (_asalValidPredicate), tempat aturannya memang berada. Endpoint ini
     * mengembalikan jadwal orangnya, titik.
     *
     * rekan() TETAP menyaring: di sana tidak ada kebutuhan kedua, dan
     * menawarkan rekan yang sedang cuti sebagai pilihan tukar tidak ada
     * gunanya.
     */
    public function saya(Request $request): JsonResponse
    {
        $request->validate([
            'tanggal_mulai' => 'required|date',
            'tanggal_selesai' => 'required|date|after_or_equal:tanggal_mulai',
        ]);

        $karyawan = $request->user();

        $jadwals = Jadwal::where('karyawan_id', $karyawan->id)
            ->whereBetween('tanggal', [$request->tanggal_mulai, $request->tanggal_selesai])
            ->with('shift')
            ->orderBy('tanggal')
            ->get();

        $jadwalIdSedangDiajukan = self::jadwalIdSedangDiajukan($jadwals->pluck('id'));
        $petaLibur = self::petaLiburNasional(
            $karyawan->instansi_id, $request->tanggal_mulai, $request->tanggal_selesai
        );

        return response()->json([
            'success' => true,
            'data' => [
                'total' => $jadwals->count(),
                'records' => $jadwals->map(
                    fn ($j) => self::format($j, $jadwalIdSedangDiajukan, $petaLibur)
                ),
            ],
        ]);
    }

    /**
     * GET /api/jadwal/rekan?tanggal=YYYY-MM-DD
     * Jadwal rekan satu unit_kerja (dan satu instansi) pada tanggal
     * tertentu — sumber picker jadwal_tujuan_id di form Tukar Jadwal mode
     * tukar.
     *
     * Scope SENGAJA dibatasi ke unit_kerja + instansi yang sama (keputusan
     * RS, lihat todo.md) — bukan seluruh instansi, supaya satu karyawan
     * tidak bisa melihat jadwal semua karyawan lewat endpoint ini.
     */
    public function rekan(Request $request): JsonResponse
    {
        $request->validate([
            'tanggal' => 'required|date',
        ]);

        $karyawan = $request->user();

        $jadwals = Jadwal::whereHas('karyawan', function ($q) use ($karyawan) {
                $q->where('instansi_id', $karyawan->instansi_id)
                    ->where('unit_kerja', $karyawan->unit_kerja)
                    ->where('id', '!=', $karyawan->id)
                    ->where('is_active', true);
            })
            ->whereDate('tanggal', $request->tanggal)
            ->whereNotIn('jenis', [Jadwal::JENIS_CUTI, Jadwal::JENIS_DINAS])
            ->with(['shift', 'karyawan'])
            ->orderBy('karyawan_id')
            ->get();

        $jadwalIdSedangDiajukan = self::jadwalIdSedangDiajukan($jadwals->pluck('id'));

        // Semua baris di sini seinstansi dengan pemanggil (dijamin whereHas
        // di atas), jadi satu peta cukup.
        $petaLibur = self::petaLiburNasional(
            $karyawan->instansi_id, $request->tanggal, $request->tanggal
        );

        return response()->json([
            'success' => true,
            'data' => [
                'total' => $jadwals->count(),
                'records' => $jadwals->map(
                    fn ($j) => self::format($j, $jadwalIdSedangDiajukan, $petaLibur, sertakanKaryawan: true)
                ),
            ],
        ]);
    }

    /**
     * ID Jadwal yang sedang terikat pengajuan TukarJadwal aktif
     * (menunggu_rekan/menunggu_admin), baik sebagai jadwal_id maupun
     * jadwal_tujuan_id. Dihitung sekali per request (bukan per-record)
     * supaya tidak N+1 query ke tabel tukar_jadwals.
     */
    private static function jadwalIdSedangDiajukan($jadwalIds): array
    {
        return TukarJadwal::whereIn('status', ['menunggu_rekan', 'menunggu_admin'])
            ->where(fn ($q) => $q->whereIn('jadwal_id', $jadwalIds)
                ->orWhereIn('jadwal_tujuan_id', $jadwalIds))
            ->get(['jadwal_id', 'jadwal_tujuan_id'])
            ->flatMap(fn ($t) => [$t->jadwal_id, $t->jadwal_tujuan_id])
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    /**
     * ['Y-m-d' => nama libur] untuk satu instansi dalam satu rentang.
     *
     * SENGAJA sekali per request, bukan lewat Jadwal::namaLiburNasional()
     * per baris — itu akan jadi N+1 di endpoint yang mengembalikan jadwal
     * sebulan penuh. Pola yang sama dipakai GenerateJadwalRotasi.
     */
    private static function petaLiburNasional(?int $instansiId, string $mulai, string $selesai): array
    {
        if (! $instansiId) {
            return [];
        }

        return HariLibur::where('instansi_id', $instansiId)
            ->meliburkan()
            ->whereBetween('tanggal', [$mulai, $selesai])
            ->get()
            ->mapWithKeys(fn (HariLibur $h) => [$h->tanggal->format('Y-m-d') => $h->nama])
            ->all();
    }

    private static function format(
        Jadwal $j,
        array $jadwalIdSedangDiajukan,
        array $petaLiburNasional = [],
        bool $sertakanKaryawan = false
    ): array {
        // SATU field untuk tanggalnya, bukan dua yang artinya beda tipis
        // (diputuskan 2 Des 2026). Sebelumnya `libur_nasional` dikirim dari
        // kolom jadwals.libur_nasional, yang menandai BARIS LIBUR (fase 95)
        // — jadi karyawan rotasi yang piket di tanggal merah mendapat false,
        // dan tidak ada yang memberi tahu dia bahwa dia masuk di hari libur.
        //
        // Sekarang field ini menjawab "TANGGAL ini libur nasional?", apa pun
        // jenis barisnya. FE menurunkan dua keadaan darinya:
        //   libur nasional saya   = tanggal_libur_nasional && jenis == libur
        //   masuk di tanggal merah = tanggal_libur_nasional && jenis != libur
        //
        // Kolom jadwals.libur_nasional TIDAK berubah artinya — generator dan
        // test fase 95 tetap seperti sebelumnya. Yang berubah cuma bentuk
        // response.
        //
        // Sumbernya hari_liburs, bukan kolomnya: kalau admin menghapus baris
        // hari libur sesudah jadwal digenerate, kolomnya tertinggal true
        // sementara tanggalnya sudah bukan libur lagi. hari_liburs yang
        // otoritatif.
        $namaLibur = $petaLiburNasional[$j->tanggal->format('Y-m-d')] ?? null;

        $data = [
            'jadwal_id' => $j->id,
            'tanggal' => $j->tanggal->format('d M Y'),
            'jenis' => $j->jenis,
            'shift' => $j->shift?->nama_shift,
            'tanggal_libur_nasional' => $namaLibur !== null,
            'nama_libur' => $namaLibur,
            'bisa_diajukan' => ! in_array($j->id, $jadwalIdSedangDiajukan, true),
        ];

        if ($sertakanKaryawan) {
            $data['karyawan_id'] = $j->karyawan_id;
            $data['karyawan_nama'] = $j->karyawan->nama;
        }

        return $data;
    }
}
