<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\KuotaCutiTidakCukupException;
use App\Http\Controllers\Controller;
use App\Models\Cuti;
use App\Models\JenisCuti;
use App\Models\KuotaCuti;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CutiController extends Controller
{
    /**
     * GET /api/cuti/kuota?tahun=2026
     * Lihat sisa kuota semua jenis cuti untuk karyawan yang login
     */
    public function kuota(Request $request): JsonResponse
    {
        $tahun = (int) $request->query('tahun', now()->year);
        $karyawan = $request->user();

        $jenisCutiAktif = JenisCuti::where('is_active', true)->get();

        $data = collect();

        foreach ($jenisCutiAktif as $jenis) {
            $semesterList = $jenis->periode_kuota === JenisCuti::PERIODE_SEMESTERAN ? [1, 2] : [0];

            foreach ($semesterList as $semester) {
                $kuota = KuotaCuti::untuk($karyawan->id, $jenis->id, $tahun, $semester);

                $data->push([
                    'jenis_cuti_id'  => $jenis->id,
                    'nama'           => $jenis->nama,
                    'semester'       => $semester > 0 ? $semester : null,
                    'potong_kuota'   => $jenis->potong_kuota,
                    'perlu_lampiran' => $jenis->perlu_lampiran,
                    // Jenis ber-potong_kuota tanpa baris = belum berhak, jadi
                    // nol. Jenis tanpa potong_kuota tidak pernah dibatasi, jadi
                    // default_kuota-nya tetap ditampilkan sebagai keterangan.
                    'belum_berhak'   => $jenis->potong_kuota && $kuota === null,
                    'kuota'          => $kuota->kuota ?? ($jenis->potong_kuota ? 0 : $jenis->default_kuota),
                    'terpakai'       => $kuota->terpakai ?? 0,
                    'sisa'           => $kuota?->sisa ?? ($jenis->potong_kuota ? 0 : $jenis->default_kuota),
                ]);
            }
        }

        return response()->json([
            'success' => true,
            'data'    => [
                'tahun'   => $tahun,
                'records' => $data->values(),
            ],
        ]);
    }

    /**
     * POST /api/cuti
     * Ajukan cuti baru
     */
    public function ajukan(Request $request): JsonResponse
    {
        $request->validate([
            'jenis_cuti_id'   => 'required|exists:jenis_cutis,id',
            'tanggal_mulai'   => 'required|date|after_or_equal:today',
            'tanggal_selesai' => 'required|date|after_or_equal:tanggal_mulai',
            'alasan'          => 'required|string|max:1000',
            'lampiran'        => 'nullable|file|max:2048',
        ]);

        $karyawan  = $request->user();
        $jenisCuti = JenisCuti::findOrFail($request->jenis_cuti_id);

        if (! $jenisCuti->is_active) {
            return response()->json([
                'success' => false,
                'message' => 'Jenis cuti ini sudah tidak aktif.',
            ], 422);
        }

        if ($jenisCuti->perlu_lampiran && ! $request->hasFile('lampiran')) {
            return response()->json([
                'success' => false,
                'message' => "Jenis cuti \"{$jenisCuti->nama}\" wajib melampirkan surat keterangan.",
            ], 422);
        }

        $tanggalMulai   = Carbon::parse($request->tanggal_mulai);
        $tanggalSelesai = Carbon::parse($request->tanggal_selesai);

        // Penjaga tahun DIBATASI ke jenis ber-potong_kuota (31 Des 2026),
        // sejajar dengan penjaga semester di bawah yang dibatasi ke jenis
        // semesteran.
        //
        // Alasan penjaga ini sejak fase 23 murni soal kuota: baris KuotaCuti
        // di-key per tahun, dan sisa akhir tahun hangus. Jenis tanpa
        // potong_kuota tidak pernah menyentuh baris kuota sama sekali —
        // Cuti::afterApprove() membungkus seluruh logika kuotanya dalam
        // `if ($this->jenisCuti->potong_kuota)`.
        //
        // Yang kena aturan lama: Cuti Melahirkan, default_kuota 90 hari.
        // Yang mulai sejak awal Oktober pasti melintasi tahun — seperempat
        // dari kemungkinan tanggal mulai — dan ditolak tanpa jalan keluar,
        // karena form admin punya penjaga yang sama persis (CHANGELOG fase 23
        // menulis "admin yang handle kasus mepet akhir tahun", padahal admin
        // ikut diblokir sebelum jenis cutinya dilihat).
        //
        // Keputusan RS 31 Des 2026: cuti melahirkan boleh diajukan sekali
        // walau melintasi pergantian tahun.
        if ($jenisCuti->potong_kuota && $tanggalMulai->year !== $tanggalSelesai->year) {
            return response()->json([
                'success' => false,
                'message' => "Pengajuan \"{$jenisCuti->nama}\" tidak boleh melintasi pergantian tahun karena kuotanya dihitung per tahun. Ajukan terpisah untuk masing-masing tahun (mis. sisa hari di Desember, lalu pengajuan baru di Januari).",
            ], 422);
        }

        if ($jenisCuti->periode_kuota === JenisCuti::PERIODE_SEMESTERAN
            && $jenisCuti->semesterDari($tanggalMulai) !== $jenisCuti->semesterDari($tanggalSelesai)) {
            return response()->json([
                'success' => false,
                'message' => "Pengajuan \"{$jenisCuti->nama}\" tidak boleh melintasi pergantian semester. Ajukan terpisah untuk masing-masing semester.",
            ], 422);
        }

        $jumlahHari = $tanggalMulai->diffInDays($tanggalSelesai) + 1;

        $bentrok = $karyawan->cutis()
            ->where('status', 'approved')
            ->where('tanggal_mulai', '<=', $tanggalSelesai)
            ->where('tanggal_selesai', '>=', $tanggalMulai)
            ->exists()
            || $karyawan->dinas()
            ->where('status', 'approved')
            ->where('tanggal_mulai', '<=', $tanggalSelesai)
            ->where('tanggal_selesai', '>=', $tanggalMulai)
            ->exists();

        if ($bentrok) {
            return response()->json([
                'success' => false,
                'message' => 'Anda sudah tercatat cuti/dinas (disetujui) yang bentrok dengan rentang tanggal ini.',
            ], 422);
        }

        // KEPUTUSAN RS (27 Nov 2026) + pencabutan fallback (30 Nov 2026):
        // kuota cuti berbasis masa kerja, diberikan PemberiKuotaCuti per
        // periode. Ketiadaan baris sekarang berarti BELUM BERHAK, bukan
        // "tidak ada dasar untuk menolak" (kebijakan fase 22 yang dicabut
        // di sini). Bedanya jadi dua pesan berbeda ke karyawan.
        //
        // Pencabutan ini hanya mengenai jenis cuti ber-potong_kuota, dan
        // saat ini cuma Cuti Tahunan. Sakit/melahirkan/menikah tidak
        // pernah masuk cabang ini. Kalau nanti ada jenis lain dibuat
        // potong_kuota = true, dia ikut mewarisi syarat masa kerja tanpa
        // ada yang memutuskan — pertimbangkan kolom penanda saat itu.
        if ($jenisCuti->potong_kuota) {
            $semester = $jenisCuti->semesterDari($tanggalMulai);
            $labelPeriode = $semester > 0
                ? "semester {$semester} tahun {$tanggalMulai->year}"
                : "tahun {$tanggalMulai->year}";

            $sisaTercatat = KuotaCuti::sisaUntuk($karyawan->id, $jenisCuti->id, $tanggalMulai->year, $semester);

            if ($sisaTercatat === null) {
                return response()->json([
                    'success' => false,
                    'message' => "Anda belum punya hak {$jenisCuti->nama} untuk {$labelPeriode}. "
                        . 'Hak cuti tahunan mulai berlaku setelah satu tahun masa kerja. '
                        . 'Kalau Anda merasa seharusnya sudah berhak, hubungi admin.',
                    'data'    => ['sisa_kuota' => 0, 'belum_berhak' => true],
                ], 422);
            }

            $hariPendingLain = Cuti::hariPendingUntuk(
                $karyawan->id,
                $jenisCuti->id,
                $tanggalMulai->year,
                null,
                $semester
            );

            $sisaKuota = $sisaTercatat - $hariPendingLain;

            if ($jumlahHari > $sisaKuota) {
                return response()->json([
                    'success' => false,
                    'message' => "Sisa kuota {$jenisCuti->nama} Anda {$labelPeriode} tinggal {$sisaKuota} hari (memperhitungkan pengajuan pending lain), tidak cukup untuk {$jumlahHari} hari yang diajukan.",
                    'data'    => ['sisa_kuota' => $sisaKuota],
                ], 422);
            }
        }

        $lampiranPath = $request->hasFile('lampiran')
            ? $request->file('lampiran')->store('lampiran-cuti', 'public')
            : null;

        $cuti = Cuti::create([
            'karyawan_id'     => $karyawan->id,
            'jenis_cuti_id'   => $jenisCuti->id,
            'tanggal_mulai'   => $tanggalMulai,
            'tanggal_selesai' => $tanggalSelesai,
            'jumlah_hari'     => $jumlahHari,
            'alasan'          => $request->alasan,
            'lampiran'        => $lampiranPath,
            'status'          => 'pending',
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Pengajuan cuti berhasil dikirim, menunggu persetujuan.',
            'data'    => [
                'id'          => $cuti->id,
                'jenis_cuti'  => $jenisCuti->nama,
                'tanggal_mulai'   => $cuti->tanggal_mulai->format('d M Y'),
                'tanggal_selesai' => $cuti->tanggal_selesai->format('d M Y'),
                'jumlah_hari' => $cuti->jumlah_hari,
                'status'      => $cuti->status,
            ],
        ], 201);
    }

    /**
     * GET /api/cuti?status=pending
     * Riwayat pengajuan cuti milik karyawan yang login
     */
    public function riwayat(Request $request): JsonResponse
    {
        $query = $request->user()->cutis()->with('jenisCuti')->latest('tanggal_mulai');

        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }

        $cuti = $query->get()->map(fn ($c) => [
            'id'               => $c->id,
            'jenis_cuti'       => $c->jenisCuti->nama,
            'tanggal_mulai'    => $c->tanggal_mulai->format('d M Y'),
            'tanggal_selesai'  => $c->tanggal_selesai->format('d M Y'),
            'jumlah_hari'      => $c->jumlah_hari,
            'alasan'           => $c->alasan,
            'status'           => $c->status,
            'catatan_approval' => $c->catatan_approval,
            'diajukan_at'      => $c->created_at->format('d M Y H:i'),
        ]);

        return response()->json([
            'success' => true,
            'data'    => [
                'total'   => $cuti->count(),
                'records' => $cuti,
            ],
        ]);
    }

    /**
     * DELETE /api/cuti/{id}
     * Batalkan pengajuan cuti — hanya boleh kalau masih pending
     * (setelah approved, sudah menyentuh kuota + Absensi — pembatalan
     * harus lewat admin, bukan self-service)
     */
    public function batalkan(Request $request, string $id): JsonResponse
    {
        $cuti = $request->user()->cutis()->where('id', $id)->first();

        if (! $cuti) {
            return response()->json([
                'success' => false,
                'message' => 'Pengajuan cuti tidak ditemukan.',
            ], 404);
        }

        if (! $cuti->isPending()) {
            return response()->json([
                'success' => false,
                'message' => 'Pengajuan cuti yang sudah diproses tidak bisa dibatalkan sendiri. Hubungi admin.',
            ], 422);
        }

        $cuti->delete();

        return response()->json([
            'success' => true,
            'message' => 'Pengajuan cuti dibatalkan.',
        ]);
    }
}
