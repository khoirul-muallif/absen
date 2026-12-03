<?php

namespace Database\Seeders;

use App\Models\Cuti;
use App\Models\Dinas;
use App\Models\Instansi;
use App\Models\Jadwal;
use App\Models\JenisCuti;
use App\Models\Karyawan;
use App\Models\PolaRotasi;
use App\Models\QrInstansi;
use App\Models\Shift;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

class SimulasiMassalSeeder extends Seeder
{
    protected int $jumlahKaryawanBaru = 150;
    protected float $porsiRotasi = 0.8; // ~120 rotasi tersebar ke unit 24/7, sisanya umum
    protected int $jumlahBulanKeBelakang = 3;

    /// Jadwal ke depan TIDAK dipakai absensi (loop absensi dibatasi
    /// window ke belakang), tapi wajib ada supaya pengajuan Cuti dan
    /// TukarJadwal punya tanggal yang bisa dipilih — keduanya menolak
    /// tanggal yang sudah lewat. Tanpa ini, data dummy kehabisan tanggal
    /// masa depan begitu bulan berjalan habis.
    protected int $jumlahBulanKeDepan = 2;

    protected array $unitRotasi = ['Rawat Inap', 'IGD', 'ICU'];

    protected float $peluangAlpha = 0.05;
    protected float $peluangTerlambat = 0.20;
    protected float $porsiKaryawanDapatCuti = 0.10;
    protected float $porsiKaryawanDapatDinas = 0.05;

    protected int $seedAcak = 12345;

    public function run(): void
    {
        mt_srand($this->seedAcak);
        fake()->seed($this->seedAcak);

        $instansi = Instansi::firstOrFail();
        $admin = User::firstOrFail();
        $shiftUmum = Shift::where('instansi_id', $instansi->id)->where('nama_shift', 'umum')->firstOrFail();
        $jenisCutiTahunan = JenisCuti::where('nama', 'Cuti Tahunan')->firstOrFail();

        // $polaPerUnit['Rawat Inap'] = PolaRotasi, dst -- satu pola rotasi
        // individu per unit (bukan per tim shift lagi, lihat PolaRotasiSeeder).
        $polaPerUnit = [];
        foreach ($this->unitRotasi as $unit) {
            $pola = PolaRotasi::where('unit_kerja', $unit)
                ->where('nama_pola', 'Rotasi 2 Pagi - 2 Siang - 2 Malam - 2 Libur')
                ->first();

            if (! $pola) {
                throw new \RuntimeException("PolaRotasi rotasi-individu untuk unit \"{$unit}\" belum ada -- jalankan PolaRotasiSeeder dulu.");
            }

            $polaPerUnit[$unit] = $pola;
        }

        $awalWindow = today()->subMonths($this->jumlahBulanKeBelakang - 1)->startOfMonth();
        $akhirWindow = today();

        $this->command->info("Window simulasi: {$awalWindow->toDateString()} s/d {$akhirWindow->toDateString()}");

        // ── 1. Karyawan dummy baru ──
        $jumlahRotasi = (int) round($this->jumlahKaryawanBaru * $this->porsiRotasi);
        $jumlahUmum = $this->jumlahKaryawanBaru - $jumlahRotasi;

        $karyawanUmumBaru = Karyawan::factory()
            ->umum()
            ->count($jumlahUmum)
            ->create(['instansi_id' => $instansi->id]);

        foreach ($karyawanUmumBaru as $k) {
            $k->karyawanShift()->create([
                'shift_id' => $shiftUmum->id,
                'tanggal_berlaku' => $awalWindow,
                'tanggal_berakhir' => null,
            ]);
        }

        // Sebar rotasi: rata ke tiap unit. Tiap karyawan di-assign ke SATU
        // pola rotasi-individu unitnya, dengan tanggal_mulai di-offset
        // menyebar ke seluruh 8 posisi siklus (index % panjangSiklus) --
        // supaya pada hari yang sama, anggota unit itu tersebar di posisi
        // Pagi/Siang/Malam/Libur yang berbeda-beda, bukan serentak di
        // posisi yang sama.
        $karyawanRotasiBaru = collect();
        $jumlahPerUnit = intdiv($jumlahRotasi, count($this->unitRotasi));
        $sisaRotasi = $jumlahRotasi;

        foreach ($this->unitRotasi as $i => $unit) {
            $jumlahUnitIni = ($i === count($this->unitRotasi) - 1) ? $sisaRotasi : $jumlahPerUnit;
            $sisaRotasi -= $jumlahUnitIni;

            $pola = $polaPerUnit[$unit];
            $panjangSiklus = $pola->panjangSiklus();

            $karyawanUnitIni = Karyawan::factory()
                ->rotasi()
                ->count($jumlahUnitIni)
                ->create(['instansi_id' => $instansi->id, 'unit_kerja' => $unit]);

            foreach ($karyawanUnitIni as $index => $k) {
                $k->karyawanPolaRotasis()->create([
                    'pola_rotasi_id' => $pola->id,
                    'tanggal_mulai' => $awalWindow->copy()->subDays($index % $panjangSiklus),
                    'tanggal_berakhir' => null,
                ]);
            }

            $karyawanRotasiBaru = $karyawanRotasiBaru->concat($karyawanUnitIni);
        }

        $this->command->info("Karyawan baru: {$jumlahUmum} umum, {$jumlahRotasi} rotasi (".
            $karyawanRotasiBaru->countBy('unit_kerja')->map(fn ($n, $u) => "{$u}: {$n}")->implode(', ')
        .").");

        // ── 2. Generate Jadwal lewat command resmi, bulan per bulan ──
        $periodeBulan = [];
        for ($i = $this->jumlahBulanKeBelakang - 1; $i >= 0; $i--) {
            $periodeBulan[] = today()->subMonthsNoOverflow($i);
        }
        for ($i = 1; $i <= $this->jumlahBulanKeDepan; $i++) {
            $periodeBulan[] = today()->addMonthsNoOverflow($i);
        }

        foreach ($periodeBulan as $p) {
            Artisan::call('jadwal:generate-bulanan', ['--bulan' => $p->month, '--tahun' => $p->year]);
            $this->command->line("  generate-bulanan {$p->format('M Y')}: selesai.");

            Artisan::call('jadwal:generate-rotasi', ['bulan' => $p->month, 'tahun' => $p->year]);
            $this->command->line("  generate-rotasi {$p->format('M Y')}: selesai.");
        }

        // ── 2b. Kuota cuti lewat mekanisme resmi ──
        //
        // Sejak fallback dicabut (fase 100), ketiadaan baris kuota berarti
        // belum berhak — dan tanpa langkah ini seluruh 15 cuti simulasi
        // ditolak, jadi data dummy tidak punya satu pun cuti approved.
        //
        // Dipanggil lewat PemberiKuotaCuti, BUKAN create() manual: ini
        // persis yang admin lakukan di panel, jadi data dummy mencerminkan
        // alur sungguhan termasuk siapa yang belum berhak.
        foreach ([today()->year, today()->addYear()->year] as $tahun) {
            $hasilKuota = \App\Support\PemberiKuotaCuti::untuk($tahun);
            $this->command->line("  kuota cuti {$tahun}: {$hasilKuota->dibuat} baris, {$hasilKuota->belumBerhak} periode belum berhak.");
        }

        // ── 3. Inject sebagian Cuti/Dinas approved secara acak ──
        $semuaKaryawanBaru = $karyawanUmumBaru->concat($karyawanRotasiBaru);

        $dapatCuti = $semuaKaryawanBaru->random((int) round($semuaKaryawanBaru->count() * $this->porsiKaryawanDapatCuti));
        $cutiBerhasil = 0;
        foreach ($dapatCuti as $k) {
            $mulai = Carbon::parse(fake()->dateTimeBetween($awalWindow, $akhirWindow->copy()->subDays(5)));
            $selesai = $mulai->copy()->addDays(fake()->numberBetween(0, 2));

            $cuti = Cuti::create([
                'karyawan_id' => $k->id,
                'jenis_cuti_id' => $jenisCutiTahunan->id,
                'tanggal_mulai' => $mulai,
                'tanggal_selesai' => $selesai,
                'jumlah_hari' => $mulai->diffInDays($selesai) + 1,
                'alasan' => 'Simulasi massal',
                'status' => 'pending',
            ]);

            try {
                $cuti->approve($admin);
                $cutiBerhasil++;
            } catch (\Throwable $e) {
                //
            }
        }

        $dapatDinas = $semuaKaryawanBaru->random((int) round($semuaKaryawanBaru->count() * $this->porsiKaryawanDapatDinas));
        foreach ($dapatDinas as $k) {
            $mulai = Carbon::parse(fake()->dateTimeBetween($awalWindow, $akhirWindow->copy()->subDays(3)));
            $selesai = $mulai->copy()->addDays(fake()->numberBetween(0, 1));

            Dinas::create([
                'karyawan_id' => $k->id,
                'tanggal_mulai' => $mulai,
                'tanggal_selesai' => $selesai,
                'tujuan' => 'Simulasi massal',
                'keperluan' => 'Simulasi massal',
                'status' => 'pending',
            ])->approve($admin);
        }

        $this->command->info("Cuti approved: {$cutiBerhasil}/{$dapatCuti->count()}, Dinas approved: {$dapatDinas->count()}.");

        if ($cutiBerhasil < $dapatCuti->count()) {
            $this->command->warn('  Sebagian cuti ditolak — biasanya karyawan belum berhak (masa kerja kurang dari setahun) atau kuota periodenya habis. Itu wajar dan memang ada di data nyata.');
        }

        // ── 3b. TukarJadwal dalam berbagai keadaan ──
        //
        // Modul dengan percabangan terbanyak di sistem ini — dua mode, lima
        // status, tenggat H-1, libur nasional — dan sampai 2 Des 2026 tidak
        // punya satu baris pun di data dummy. Akibatnya badge, filter lewat
        // tenggat, tombol approve paksa, dan peringatan libur nasional tidak
        // bisa dilihat sama sekali setelah dev:setup.
        //
        // Dibuat lewat TukarJadwal::create() biasa, BUKAN approveAndSwap():
        // yang diinginkan justru keadaan MENGGANTUNG, bukan hasil akhirnya.
        $rotasiPerUnit = $karyawanRotasiBaru->groupBy('unit_kerja');
        $statTukar = ['menunggu_rekan' => 0, 'lewat_tenggat' => 0, 'menunggu_admin' => 0];

        foreach ($rotasiPerUnit as $unit => $anggota) {
            if ($anggota->count() < 2) {
                continue;
            }

            // Tiga keadaan per unit, masing-masing sepasang karyawan berbeda.
            $kasus = [
                // Mendatang: badge menghitungnya, tombol approve paksa muncul.
                ['status' => 'menunggu_rekan', 'offset' => 12, 'kunci' => 'menunggu_rekan'],
                // Lampau: lewat tenggat. Filter "Lewat tenggat" menemukannya,
                // approve-nya ditolak approveAndSwap().
                ['status' => 'menunggu_rekan', 'offset' => -4, 'kunci' => 'lewat_tenggat'],
                // Rekan sudah setuju, tinggal admin.
                ['status' => 'menunggu_admin', 'offset' => 20, 'kunci' => 'menunggu_admin'],
            ];

            foreach ($kasus as $i => $k) {
                $pengaju = $anggota->get($i * 2);
                $tujuan = $anggota->get($i * 2 + 1);

                if (! $pengaju || ! $tujuan) {
                    continue;
                }

                // Rotasi punya hari libur di siklusnya, jadi satu tanggal tetap
                // sering meleset untuk salah satu pihak — itu sebabnya kasus
                // menunggu_admin tidak pernah terbentuk (terlihat 2 Des).
                // Dicari tanggal pertama yang KEDUANYA punya jadwal kerja.
                $jadwalPengaju = null;
                $jadwalTujuan = null;

                foreach (range(0, 9) as $geser) {
                    $coba = today()->addDays($k['offset'] + ($k['offset'] < 0 ? -$geser : $geser));

                    $a = Jadwal::where('karyawan_id', $pengaju->id)
                        ->whereDate('tanggal', $coba)->whereNotNull('shift_id')->first();
                    $b = Jadwal::where('karyawan_id', $tujuan->id)
                        ->whereDate('tanggal', $coba)->whereNotNull('shift_id')->first();

                    if ($a && $b) {
                        $jadwalPengaju = $a;
                        $jadwalTujuan = $b;
                        break;
                    }
                }

                if (! $jadwalPengaju || ! $jadwalTujuan) {
                    continue;
                }

                \App\Models\TukarJadwal::create([
                    'jadwal_id' => $jadwalPengaju->id,
                    'jadwal_tujuan_id' => $jadwalTujuan->id,
                    'alasan' => 'Simulasi massal — keadaan: '.$k['kunci'],
                    'status' => $k['status'],
                    'direspon_rekan_at' => $k['status'] === 'menunggu_admin' ? now() : null,
                    'direspon_oleh_rekan_id' => $k['status'] === 'menunggu_admin' ? $tujuan->id : null,
                ]);

                $statTukar[$k['kunci']]++;
            }
        }

        $this->command->info(
            "TukarJadwal: {$statTukar['menunggu_rekan']} menunggu rekan, "
            ."{$statTukar['lewat_tenggat']} lewat tenggat, "
            ."{$statTukar['menunggu_admin']} menunggu admin."
        );

        // ── 3c. Satu karyawan dengan kuota cuti HABIS ──
        //
        // Cuti acak di atas porsinya kecil (10% karyawan, 1-3 hari), jadi
        // tidak ada yang pernah mencapai 6 hari sesemester — keadaan "kuota
        // habis" tidak bisa dilihat tanpa menaikkannya manual lewat tinker.
        //
        // Itu keadaan yang dibedakan dari "belum berhak" di layar pengajuan
        // (fase 102: merah+mati vs oranye+hidup), dan membandingkan keduanya
        // berdampingan satu-satunya cara memastikan bedanya terasa.
        //
        // Dihabiskan lewat kolom terpakai, BUKAN dengan membuat cuti approved
        // sebanyak kuotanya: cuti approved ikut menulis Jadwal dan Absensi,
        // dan enam hari libur mendadak di tengah window mengacaukan rekap.
        $kuotaDihabiskan = \App\Models\KuotaCuti::where('jenis_cuti_id', $jenisCutiTahunan->id)
            ->where('tahun', today()->year)
            ->where('semester', $jenisCutiTahunan->semesterDari(today()))
            ->whereColumn('terpakai', '<', 'kuota')
            ->first();

        if ($kuotaDihabiskan) {
            $kuotaDihabiskan->update(['terpakai' => $kuotaDihabiskan->kuota]);

            $this->command->info(
                "Kuota cuti dihabiskan untuk {$kuotaDihabiskan->karyawan->nama} "
                ."({$kuotaDihabiskan->kuota}/{$kuotaDihabiskan->kuota}) — "
                .'untuk menguji keadaan "kuota habis" di layar pengajuan.'
            );
        }

        // ── 4. Simulasikan Absensi untuk Jadwal reguler/piket yang sudah lewat ──
        $shiftCache = Shift::all()->keyBy('id');
        $qrInstansi = QrInstansi::where('instansi_id', $instansi->id)->first();

        $jadwalUntukDiabsen = Jadwal::whereIn('jenis', [Jadwal::JENIS_REGULER, Jadwal::JENIS_PIKET])
            ->whereNotNull('shift_id')
            ->whereBetween('tanggal', [$awalWindow->toDateString(), $akhirWindow->toDateString()])
            ->orderBy('karyawan_id')
            ->orderBy('tanggal')
            ->get(['karyawan_id', 'shift_id', 'tanggal']);

        $akumulasiPerKaryawanBulan = [];
        $baris = [];
        $totalAlpha = 0;
        $totalHadir = 0;
        $now = now();

        foreach ($jadwalUntukDiabsen as $jadwal) {
            if (fake()->randomFloat(2, 0, 1) < $this->peluangAlpha) {
                $totalAlpha++;
                continue;
            }

            $shift = $shiftCache[$jadwal->shift_id];
            $kunciBulan = $jadwal->tanggal->format('Y-m');
            $akumulasiPerKaryawanBulan[$jadwal->karyawan_id][$kunciBulan] ??= 0;

            $menitTelat = fake()->randomFloat(2, 0, 1) < $this->peluangTerlambat
                ? fake()->numberBetween(1, 45)
                : 0;

            $waktuMasuk = Carbon::parse($jadwal->tanggal->toDateString().' '.$shift->jamMasukString())
                ->addMinutes($menitTelat);

            $akumulasiPerKaryawanBulan[$jadwal->karyawan_id][$kunciBulan] += $menitTelat;
            $status = $shift->tentukanStatus($waktuMasuk);
            $melebihi = $shift->sudahMelebihiToleransiBulanan(
                $akumulasiPerKaryawanBulan[$jadwal->karyawan_id][$kunciBulan]
            );

            $baris[] = [
                'karyawan_id' => $jadwal->karyawan_id,
                'shift_id' => $jadwal->shift_id,
                'qr_instansi_id' => $qrInstansi?->id,
                'tanggal' => $jadwal->tanggal->toDateString(),
                'waktu_masuk' => $waktuMasuk,
                'menit_terlambat' => $menitTelat,
                'melebihi_toleransi_bulanan' => $melebihi,
                'status' => $status,
                'latitude_masuk' => -7.0784947,
                'longitude_masuk' => 110.4119292,
                'created_at' => $now,
                'updated_at' => $now,
            ];
            $totalHadir++;

            if (count($baris) >= 500) {
                DB::table('absensi')->insert($baris);
                $baris = [];
            }
        }

        if (! empty($baris)) {
            DB::table('absensi')->insert($baris);
        }

        $this->command->info("Absensi dibuat: {$totalHadir}, sengaja dilewati (alpha): {$totalAlpha}.");

        // ── 5. Audit otomatis ──
        $this->command->info('Menjalankan audit akhir...');
        Artisan::call('karyawan:cek-tipe-jadwal');
        $this->command->line(trim(Artisan::output()));

        Artisan::call('absensi:audit-menit-terlambat');
        $this->command->line(trim(Artisan::output()));
    }
}
