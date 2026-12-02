<?php

namespace App\Filament\Resources\TukarJadwals\Schemas;

use App\Models\Cuti;
use App\Models\Dinas;
use App\Models\HariLibur;
use App\Models\Jadwal;
use App\Models\Karyawan;
use App\Models\TukarJadwal;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

class TukarJadwalForm
{
    /**
     * Jendela tanggal yang dimuat ke kalender: N bulan ke belakang s/d N
     * bulan ke depan dari hari ini. Di luar jendela ini tidak dimuat ke
     * tanggalJadwalMap() — sengaja dibatasi supaya minDate/maxDate dan
     * loop tanggalDisabled() tidak membentang bertahun-tahun seiring data
     * menumpuk (item todo.md).
     */
    protected const RENTANG_BULAN_SEBELUM = 1;
    protected const RENTANG_BULAN_SESUDAH = 3;

    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Radio::make('mode')
                    ->label('Jenis Pengajuan')
                    ->options([
                        'tukar' => 'Tukar dengan rekan kerja',
                        'pindah' => 'Pindah tanggal sendiri (tanpa rekan)',
                    ])
                    ->default('tukar')
                    ->live()
                    ->dehydrated(false)
                    ->required()
                    ->columnSpanFull()
                    ->afterStateHydrated(function ($component, $record) {
                        if ($record) {
                            $component->state($record->isPindahSendiri() ? 'pindah' : 'tukar');
                        }
                    })
                    ->afterStateUpdated(function (Get $get, $set, $state) {
                        if ($state === 'pindah') {
                            $tersedia = self::tanggalJadwalMap($get('karyawan_pengaju_filter'));
                            $tanggal = $get('tanggal_pengajuan');
                            if ($tanggal && isset($tersedia[$tanggal]) && $tersedia[$tanggal]['libur']) {
                                $set('tanggal_pengajuan', null);
                                $set('jadwal_id', null);
                            }
                        }
                    }),

                Select::make('karyawan_pengaju_filter')
                    ->label('Karyawan pengaju')
                    ->options(fn () => self::opsiKaryawanPengaju())
                    ->searchable()
                    ->preload()
                    ->live()
                    ->dehydrated(false)
                    ->required()
                    ->afterStateHydrated(function ($component, $record) {
                        if ($record) {
                            $component->state($record->karyawan_pengaju_id);
                        }
                    })
                    ->afterStateUpdated(function ($set) {
                        $set('tanggal_pengajuan', null);
                        $set('jadwal_id', null);
                        $set('karyawan_tujuan_filter', null);
                        $set('tanggal_tujuan_pengajuan', null);
                        $set('jadwal_tujuan_id', null);
                    }),

                // ── Tanggal Jadwal pengaju ───────────────────────────────────
                // Diganti dari Select (daftar panjang semua tanggal) jadi
                // DatePicker kalender — hanya tanggal yang benar-benar punya
                // Jadwal (dan bukan cuti/dinas) yang bisa diklik. jadwal_id
                // (Hidden) yang sebenarnya dikirim ke server, diisi otomatis
                // lewat afterStateUpdated begitu tanggal dipilih.
                DatePicker::make('tanggal_pengajuan')
                    ->label('Tanggal Jadwal yang mau diajukan')
                    ->native(false)
                    ->live()
                    ->dehydrated(false)
                    ->disabled(fn (Get $get) => ! $get('karyawan_pengaju_filter'))
                    ->helperText(function (Get $get) {
                        if (! $get('karyawan_pengaju_filter')) {
                            return 'Pilih karyawan pengaju dulu';
                        }

                        return $get('mode') === 'pindah'
                            ? 'Mode Pindah: cuma tanggal hari KERJA yang bisa dipilih di sini — tujuannya (di bawah) harus tanggal Libur. Untuk memindah hari libur itu sendiri, pakai mode Tukar dengan rekan.'
                            : 'Tanggal yang bisa diklik adalah semua tanggal yang sudah punya Jadwal, termasuk tanggal Libur (hari libur boleh jadi objek tukar). Tanggal yang tidak bisa diklik berarti belum punya Jadwal sama sekali atau sedang cuti/dinas.';
                    })
                    ->minDate(fn (Get $get, ?TukarJadwal $record) => self::tanggalPalingAwal(
                        $get('karyawan_pengaju_filter'), [$record?->jadwal?->tanggal]
                    ))
                    ->maxDate(fn (Get $get, ?TukarJadwal $record) => self::tanggalPalingAkhir(
                        $get('karyawan_pengaju_filter'), [$record?->jadwal?->tanggal]
                    ))
                    ->disabledDates(fn (Get $get, ?TukarJadwal $record) => self::tanggalDisabled(
                        $get('karyawan_pengaju_filter'),
                        [$record?->jadwal?->tanggal],
                        $get('mode') === 'pindah'
                    ))
                    ->afterStateHydrated(function ($component, $record) {
                        if ($record && $record->jadwal) {
                            $component->state($record->jadwal->tanggal->format('Y-m-d'));
                        }
                    })
                    ->afterStateUpdated(function (Get $get, $set, $state, ?TukarJadwal $record) {
                        $tersedia = self::tanggalJadwalMap($get('karyawan_pengaju_filter'), [$record?->jadwal?->tanggal]);
                        $set('jadwal_id', $state && isset($tersedia[$state]) ? $tersedia[$state]['id'] : null);
                    }),

                Placeholder::make('shift_pengajuan_info')
                    ->label('Shift pada tanggal ini')
                    ->content(function (Get $get, ?TukarJadwal $record) {
                        $tersedia = self::tanggalJadwalMap($get('karyawan_pengaju_filter'), [$record?->jadwal?->tanggal]);
                        $tanggal = $get('tanggal_pengajuan');

                        return ($tanggal && isset($tersedia[$tanggal])) ? $tersedia[$tanggal]['label'] : '-';
                    })
                    ->visible(fn (Get $get) => (bool) $get('tanggal_pengajuan')),
                Hidden::make('jadwal_id')
                    ->required()
                    ->rule(function (Get $get, $record) {
                        return function (string $attribute, $value, \Closure $fail) use ($get, $record) {
                            if (! $value) return;

                            $konflik = TukarJadwal::whereIn('status', ['menunggu_rekan', 'menunggu_admin'])
                                ->where(fn ($q) => $q->where('jadwal_id', $value)->orWhere('jadwal_tujuan_id', $value))
                                ->when($record, fn ($q) => $q->where('id', '!=', $record->id))
                                ->exists();

                            if ($konflik) {
                                $fail('Jadwal ini sudah dipakai di pengajuan tukar/pindah lain yang masih pending.');
                                return;
                            }

                            if ($get('mode') === 'pindah') {
                                $jadwal = Jadwal::find($value);
                                if ($jadwal && $jadwal->jenis === Jadwal::JENIS_LIBUR) {
                                    $fail('Mode Pindah cuma untuk memindah hari KERJA ke tanggal libur. Untuk memindah hari libur sendiri, gunakan mode Tukar dengan rekan.');
                                }
                            }
                        };
                    }),

                Select::make('karyawan_tujuan_filter')
                    ->label('Karyawan rekan tujuan')
                    ->options(fn (Get $get) => self::opsiKaryawanTujuan($get('karyawan_pengaju_filter')))
                    ->searchable()
                    ->preload()
                    ->live()
                    ->dehydrated(false)
                    ->visible(fn (Get $get) => $get('mode') !== 'pindah')
                    ->required(fn (Get $get) => $get('mode') !== 'pindah')
                    ->disabled(fn (Get $get) => ! $get('karyawan_pengaju_filter'))
                    ->helperText(fn (Get $get) => ! $get('karyawan_pengaju_filter') ? 'Pilih karyawan pengaju dulu' : null)
                    ->afterStateHydrated(function ($component, $record) {
                        if ($record && $record->jadwalTujuan) {
                            $component->state($record->jadwalTujuan->karyawan_id);
                        }
                    })
                    ->afterStateUpdated(function ($set) {
                        $set('tanggal_tujuan_pengajuan', null);
                        $set('jadwal_tujuan_id', null);
                    })
                    ->rule(function (Get $get, $record) {
                        return function (string $attribute, $value, \Closure $fail) use ($get, $record) {
                            $jadwalIdAsal = $get('jadwal_id');
                            $jadwalIdTujuan = $get('jadwal_tujuan_id');
                            if (! $jadwalIdAsal || ! $jadwalIdTujuan) return;

                            // Cek 1: rebutan pending dengan pengajuan lain
                            $konflikPending = TukarJadwal::whereIn('status', ['menunggu_rekan', 'menunggu_admin'])
                                ->where(fn ($q) => $q->where('jadwal_id', $jadwalIdTujuan)->orWhere('jadwal_tujuan_id', $jadwalIdTujuan))
                                ->when($record, fn ($q) => $q->where('id', '!=', $record->id))
                                ->exists();

                            if ($konflikPending) {
                                $fail('Jadwal rekan ini sudah dipakai di pengajuan tukar/pindah lain yang masih pending.');
                                return;
                            }

                            // Cek 2: konflik jadwal existing (sudah ada sebelumnya)
                            $jadwalAsal   = Jadwal::find($jadwalIdAsal);
                            $jadwalTujuan = Jadwal::find($jadwalIdTujuan);
                            if (! $jadwalAsal || ! $jadwalTujuan) return;

                             // BUG DITEMUKAN & DIPERBAIKI (3 Nov 2026, fase 71 lanjutan): sebelumnya
                            // exists() biner, sama persis masalah yang sudah ditutup di
                            // TukarJadwalController::ajukanTukar() (commit 68bef8f) tapi tidak
                            // pernah ikut diupdate di form admin ini. Baris existing berjenis
                            // LIBUR tetap diizinkan (diserap saat approve), cuma baris KERJA
                            // yang menolak.
                            $existingDiTujuan = Jadwal::where('karyawan_id', $jadwalAsal->karyawan_id)
                                ->where('tanggal', $jadwalTujuan->tanggal)
                                ->where('id', '!=', $jadwalAsal->id)
                                ->first();

                            $existingDiAsal = Jadwal::where('karyawan_id', $jadwalTujuan->karyawan_id)
                                ->where('tanggal', $jadwalAsal->tanggal)
                                ->where('id', '!=', $jadwalTujuan->id)
                                ->first();

                            if (($existingDiTujuan && $existingDiTujuan->jenis !== Jadwal::JENIS_LIBUR)
                                || ($existingDiAsal && $existingDiAsal->jenis !== Jadwal::JENIS_LIBUR)
                            ) {
                            $pesan = [];

                                if ($existingDiTujuan && $existingDiTujuan->jenis !== Jadwal::JENIS_LIBUR) {
                                    $pesan[] = sprintf(
                                        '%s sudah punya jadwal %s (shift %s) di tanggal %s',
                                        $jadwalAsal->karyawan->nama,
                                        $existingDiTujuan->jenis,
                                        $existingDiTujuan->shift->nama_shift ?? '-',
                                        $jadwalTujuan->tanggal->format('d M Y'),
                                    );
                                }

                                if ($existingDiAsal && $existingDiAsal->jenis !== Jadwal::JENIS_LIBUR) {
                                    $pesan[] = sprintf(
                                        '%s sudah punya jadwal %s (shift %s) di tanggal %s',
                                        $jadwalTujuan->karyawan->nama,
                                        $existingDiAsal->jenis,
                                        $existingDiAsal->shift->nama_shift ?? '-',
                                        $jadwalAsal->tanggal->format('d M Y'),
                                    );
                                }

                                $fail('Tidak bisa ditukar: '.implode('; ', $pesan).'. Butuh pihak ketiga buat nutup shift yang ditinggalkan — di luar scope tukar 2-arah ini.');
                                 return;
                            }

                            // Cek 3: salah satu pihak sedang cuti/dinas approved di
                            // tanggal yang terlibat (baik tanggal asalnya sendiri
                            // maupun tanggal barunya hasil tukar)
                            if (TukarJadwal::karyawanCutiDinasApproved($jadwalAsal->karyawan_id, $jadwalAsal->tanggal)
                                || TukarJadwal::karyawanCutiDinasApproved($jadwalAsal->karyawan_id, $jadwalTujuan->tanggal)
                                || TukarJadwal::karyawanCutiDinasApproved($jadwalTujuan->karyawan_id, $jadwalTujuan->tanggal)
                                || TukarJadwal::karyawanCutiDinasApproved($jadwalTujuan->karyawan_id, $jadwalAsal->tanggal)
                            ) {
                                $fail('Tidak bisa ditukar: salah satu karyawan sedang cuti/dinas (disetujui) di tanggal yang terlibat.');
                            }
                        };
                    }),

                // ── Tanggal Jadwal tujuan (rekan) ────────────────────────────
                DatePicker::make('tanggal_tujuan_pengajuan')
                    ->label('Tanggal Jadwal tujuan (rekan)')
                    ->native(false)
                    ->live()
                    ->dehydrated(false)
                    ->visible(fn (Get $get) => $get('mode') !== 'pindah')
                    ->disabled(fn (Get $get) => ! $get('karyawan_tujuan_filter'))
                    ->helperText(fn (Get $get) => ! $get('karyawan_tujuan_filter')
                        ? 'Pilih karyawan rekan dulu'
                        : 'Hanya tanggal yang sudah punya Jadwal yang bisa dipilih.')
                    ->minDate(fn (Get $get) => self::tanggalPalingAwal($get('karyawan_tujuan_filter')))
                    ->maxDate(fn (Get $get) => self::tanggalPalingAkhir($get('karyawan_tujuan_filter')))
                    ->disabledDates(fn (Get $get) => self::tanggalDisabled($get('karyawan_tujuan_filter')))
                    ->afterStateHydrated(function ($component, $record) {
                        if ($record && $record->jadwalTujuan) {
                            $component->state($record->jadwalTujuan->tanggal->format('Y-m-d'));
                        }
                    })
                    ->afterStateUpdated(function (Get $get, $set, $state) {
                        $tersedia = self::tanggalJadwalMap($get('karyawan_tujuan_filter'));
                        $set('jadwal_tujuan_id', $state && isset($tersedia[$state]) ? $tersedia[$state]['id'] : null);
                    }),

                Placeholder::make('shift_tujuan_info')
                    ->label('Shift pada tanggal ini')
                    ->content(function (Get $get, ?TukarJadwal $record) {
                        $tersedia = self::tanggalJadwalMap($get('karyawan_tujuan_filter'), [$record?->jadwalTujuan?->tanggal]);
                        $tanggal = $get('tanggal_tujuan_pengajuan');

                        return ($tanggal && isset($tersedia[$tanggal])) ? $tersedia[$tanggal]['label'] : '-';
                    })
                    ->visible(fn (Get $get) => $get('mode') !== 'pindah' && (bool) $get('tanggal_tujuan_pengajuan')),

                Hidden::make('jadwal_tujuan_id')
                    ->different('jadwal_id')
                    ->visible(fn (Get $get) => $get('mode') !== 'pindah')
                    ->required(fn (Get $get) => $get('mode') !== 'pindah')
                    ->dehydrated(fn (Get $get) => $get('mode') !== 'pindah'),

                Placeholder::make('preview_konflik_tukar')
                    ->label('')
                    ->content(function (Get $get) {
                        $jadwalIdAsal = $get('jadwal_id');
                        $jadwalIdTujuan = $get('jadwal_tujuan_id');

                        if (! $jadwalIdAsal || ! $jadwalIdTujuan) {
                            return null;
                        }

                        $jadwalAsal = Jadwal::find($jadwalIdAsal);
                        $jadwalTujuan = Jadwal::find($jadwalIdTujuan);
                        if (! $jadwalAsal || ! $jadwalTujuan) {
                            return null;
                        }

                        $existingDiTujuan = Jadwal::where('karyawan_id', $jadwalAsal->karyawan_id)
                            ->where('tanggal', $jadwalTujuan->tanggal)
                            ->where('id', '!=', $jadwalAsal->id)
                            ->first();

                        $existingDiAsal = Jadwal::where('karyawan_id', $jadwalTujuan->karyawan_id)
                            ->where('tanggal', $jadwalAsal->tanggal)
                            ->where('id', '!=', $jadwalTujuan->id)
                            ->first();

                        $bentrok = [];
                        if ($existingDiTujuan && $existingDiTujuan->jenis !== Jadwal::JENIS_LIBUR) {
                            $bentrok[] = sprintf(
                                '%s sudah ada jadwal %s (shift %s) di %s',
                                $jadwalAsal->karyawan->nama,
                                $existingDiTujuan->jenis,
                                $existingDiTujuan->shift->nama_shift ?? '-',
                                $jadwalTujuan->tanggal->format('d M Y'),
                            );
                        }
                        if ($existingDiAsal && $existingDiAsal->jenis !== Jadwal::JENIS_LIBUR) {
                            $bentrok[] = sprintf(
                                '%s sudah ada jadwal %s (shift %s) di %s',
                                $jadwalTujuan->karyawan->nama,
                                $existingDiAsal->jenis,
                                $existingDiAsal->shift->nama_shift ?? '-',
                                $jadwalAsal->tanggal->format('d M Y'),
                            );
                        }

                        return $bentrok
                            ? '🔴 Kemungkinan DITOLAK: '.implode('; ', $bentrok).'.'
                            : '🟢 Tidak ada konflik terdeteksi — kombinasi tanggal ini kemungkinan bisa diajukan.';
                    })
                    ->visible(fn (Get $get) => $get('mode') === 'tukar' && $get('jadwal_id') && $get('jadwal_tujuan_id')),

                DatePicker::make('tanggal_baru')
                    ->label('Pindah ke tanggal')
                    ->native(false)
                    ->live()
                    ->visible(fn (Get $get) => $get('mode') === 'pindah')
                    ->required(fn (Get $get) => $get('mode') === 'pindah')
                    ->dehydrated(fn (Get $get) => $get('mode') === 'pindah')
                    ->minDate(fn (Get $get) => self::tanggalPalingAwal($get('karyawan_pengaju_filter')))
                    ->maxDate(fn (Get $get) => self::tanggalPalingAkhir($get('karyawan_pengaju_filter')))
                    ->disabledDates(function (Get $get, ?TukarJadwal $record) {
                        $semua = self::tanggalJadwalMap(
                            $get('karyawan_pengaju_filter'),
                            [$record?->jadwal?->tanggal, $record?->tanggal_baru]
                        );

                        return collect($semua)
                            ->reject(fn ($info) => $info['libur'])
                            ->keys()
                            ->toArray();
                    })
                    ->helperText(
                        'Tanggal yang bisa diklik di kalender ini CUMA tanggal yang sudah berstatus '
                        .'Libur milik karyawan pengaju. Tanggal kerja (ada shift) atau tanggal yang '
                        .'belum punya Jadwal sama sekali tidak bisa dipilih — kalau tanggal yang '
                        .'diinginkan tidak muncul bisa diklik, kemungkinan jadwalnya belum pernah '
                        .'di-generate untuk bulan itu.'
                    )
                    ->rule(function (Get $get) {
                        return function (string $attribute, $value, \Closure $fail) use ($get) {
                            $jadwalId = $get('jadwal_id');
                            if (! $jadwalId || ! $value) {
                                return;
                            }

                            $jadwal = Jadwal::find($jadwalId);
                            if (! $jadwal) {
                                return;
                            }

                            $tanggalBaru = \Carbon\Carbon::parse($value);

                            $existing = Jadwal::where('karyawan_id', $jadwal->karyawan_id)
                                ->where('tanggal', $tanggalBaru->toDateString())
                                ->where('id', '!=', $jadwal->id)
                                ->first();

                        // BUG DITEMUKAN & DIPERBAIKI (3 Nov 2026): sebelumnya kondisi ini
                            // cuma menolak kalau $existing ADA dan bukan libur -- kalau tidak
                            // ada Jadwal SAMA SEKALI di tanggal itu (belum pernah di-generate,
                            // di luar jendela RENTANG_BULAN_SEBELUM/SESUDAH), validasi lolos
                            // diam-diam. "Tidak ada Jadwal" bukan "Libur" -- dua kondisi beda
                            // yang sebelumnya disamakan.
                            if (! $existing || $existing->jenis !== Jadwal::JENIS_LIBUR) {
                                $fail('Karyawan ini belum punya jadwal di tanggal tersebut, atau jadwalnya bukan Libur.');
                                 return;
                            }

                            if (TukarJadwal::karyawanCutiDinasApproved($jadwal->karyawan_id, $tanggalBaru)) {
                                $fail('Karyawan sedang cuti/dinas (disetujui) pada tanggal tersebut.');
                            }
                        };
                    }),

                Placeholder::make('info_tanggal_baru')
                    ->label('')
                    ->content('ℹ️ Tanggal yang abu-abu/tidak bisa diklik di kalender di atas berarti tanggal itu sudah ada jadwal kerja ATAU belum pernah ada Jadwal sama sekali. Kalau mau tahu pasti, isi "Tanggal Jadwal yang mau diajukan" dulu lalu lihat "Shift pada tanggal ini" di atas untuk cek jadwal pengaju saat ini.')
                    ->visible(fn (Get $get) => $get('mode') === 'pindah'),

                Textarea::make('alasan')
                    ->required()
                    ->columnSpanFull(),
            ]);
    }

    /**
     * Tanggal -> ['id' => jadwal_id, 'label' => nama shift/"Libur"] untuk satu
     * karyawan, dibatasi jendela RENTANG_BULAN_SEBELUM..RENTANG_BULAN_SESUDAH
     * dari hari ini. $tanggalWajibTermasuk melebarkan jendela supaya tanggal
     * yang sudah tersimpan di record (mis. saat edit) tetap ikut termuat
     * walau di luar jendela default. Sumber kebenaran tunggal dipakai
     * DatePicker, Placeholder shift info, minDate/maxDate, dan disabledDates.
     */
    /**
     * Tanggal -> ['id' => jadwal_id, 'label' => nama shift/"Libur"] untuk satu
     * karyawan, dibatasi jendela RENTANG_BULAN_SEBELUM..RENTANG_BULAN_SESUDAH
     * dari hari ini. $tanggalWajibTermasuk melebarkan jendela supaya tanggal
     * yang sudah tersimpan di record (mis. saat edit) tetap ikut termuat
     * walau di luar jendela default. Sumber kebenaran tunggal dipakai
     * DatePicker, Placeholder shift info, minDate/maxDate, dan disabledDates.
     */
    protected static function tanggalJadwalMap(?int $karyawanId, array $tanggalWajibTermasuk = []): array
    {
        if (! $karyawanId) {
            return [];
        }

        [$mulai, $selesai] = self::rentangTanggal($tanggalWajibTermasuk);

        $jadwals = Jadwal::with('shift')
            ->where('karyawan_id', $karyawanId)
            ->whereBetween('tanggal', [$mulai->toDateString(), $selesai->toDateString()])
            // Baris hasil sinkronisasi Cuti/Dinas approved dikunci dari modul
            // lain sejak fase 21/28 (JadwalForm) — TukarJadwal harus konsisten.
            //
            // Jadwal berjenis 'libur' SENGAJA TETAP ditampilkan — boleh jadi
            // objek tukar/pindah (keputusan RS, fase 50).
            ->whereNotIn('jenis', [Jadwal::JENIS_CUTI, Jadwal::JENIS_DINAS])
            ->orderBy('tanggal')
            ->get();

        // Satu query untuk seluruh jendela, bukan namaLiburNasional() per
        // baris — itu satu query × 120 hari. Pola yang sama dipakai
        // JadwalController::petaLiburNasional() dan GenerateJadwalRotasi.
        //
        // Sumbernya hari_liburs, bukan kolom jadwals.libur_nasional (diubah
        // 2 Des 2026): kolom itu menandai baris yang jatuh KARENA libur
        // nasional, jadi rotasi yang liburnya datang dari langkah pola
        // mendapat false walau tanggalnya tanggal merah.
        $karyawan = Karyawan::find($karyawanId);
        $petaLibur = HariLibur::where('instansi_id', $karyawan?->instansi_id)
            ->meliburkan()
            ->whereBetween('tanggal', [$mulai->toDateString(), $selesai->toDateString()])
            ->get()
            ->mapWithKeys(fn (HariLibur $h) => [$h->tanggal->format('Y-m-d') => $h->nama])
            ->all();

        return $jadwals
            ->mapWithKeys(function (Jadwal $jadwal) use ($petaLibur) {
                $kunci = $jadwal->tanggal->format('Y-m-d');
                $liburNasional = isset($petaLibur[$kunci]);

                return [
                    $kunci => [
                        'id' => $jadwal->id,
                        // 'label' CUMA untuk ditampilkan. Jangan dipakai
                        // membandingkan apa pun — pakai 'libur' di bawah.
                        // Sebelum 30 Nov 2026 tiga tempat membandingkan
                        // label === 'Libur', jadi menambah varian teks apa
                        // pun akan mematikannya diam-diam.
                        'label' => $jadwal->shift
                            ? $jadwal->shift->nama_shift
                            : ($liburNasional ? 'Libur Nasional' : 'Libur'),
                        'libur' => ! $jadwal->shift,
                        'libur_nasional' => $liburNasional,
                    ],
                ];
            })
            ->toArray();
    }

    /**
     * @return array{0: \Carbon\Carbon, 1: \Carbon\Carbon}
     */
    protected static function rentangTanggal(array $tanggalWajibTermasuk = []): array
    {
        $mulai = now()->startOfMonth()->subMonthsNoOverflow(self::RENTANG_BULAN_SEBELUM);
        $selesai = now()->startOfMonth()->addMonthsNoOverflow(self::RENTANG_BULAN_SESUDAH)->endOfMonth();

        foreach ($tanggalWajibTermasuk as $tanggal) {
            if (! $tanggal) {
                continue;
            }

            $tanggal = \Carbon\Carbon::parse($tanggal);
            $mulai = $tanggal->copy()->startOfMonth()->lt($mulai) ? $tanggal->copy()->startOfMonth() : $mulai;
            $selesai = $tanggal->copy()->endOfMonth()->gt($selesai) ? $tanggal->copy()->endOfMonth() : $selesai;
        }

        return [$mulai, $selesai];
    }

    protected static function tanggalPalingAwal(?int $karyawanId, array $tanggalWajibTermasuk = []): ?string
    {
        $tersedia = array_keys(self::tanggalJadwalMap($karyawanId, $tanggalWajibTermasuk));

        return $tersedia ? min($tersedia) : null;
    }

    protected static function tanggalPalingAkhir(?int $karyawanId, array $tanggalWajibTermasuk = []): ?string
    {
        $tersedia = array_keys(self::tanggalJadwalMap($karyawanId, $tanggalWajibTermasuk));

        return $tersedia ? max($tersedia) : null;
    }

    /**
     * Semua tanggal DI DALAM rentang [min, max] milik karyawan ini (dalam
     * jendela yang sudah dibatasi tanggalJadwalMap) yang TIDAK punya Jadwal
     * (atau Jadwal-nya cuti/dinas) — ini yang di-disable di kalender.
     */
    protected static function tanggalDisabled(?int $karyawanId, array $tanggalWajibTermasuk = [], bool $kecualikanLibur = false): array
    {
        $tersedia = self::tanggalJadwalMap($karyawanId, $tanggalWajibTermasuk);
        if (empty($tersedia)) {
            return [];
        }

        $tanggalTersedia = array_keys($tersedia);
        $cursor = \Carbon\Carbon::parse(min($tanggalTersedia));
        $akhir = \Carbon\Carbon::parse(max($tanggalTersedia));

        $disabled = [];
        while ($cursor->lte($akhir)) {
            $key = $cursor->format('Y-m-d');
            if (! isset($tersedia[$key])) {
                $disabled[] = $key;
            } elseif ($kecualikanLibur && $tersedia[$key]['libur']) {
                $disabled[] = $key;
            }
            $cursor->addDay();
        }

        return $disabled;
    }

    protected static function labelKaryawan(Karyawan $k): string
    {
        $unit = $k->unit_kerja ?: '-';
        $tipe = $k->isRotasi() ? 'rotasi' : 'umum';

        return "{$k->nama} - {$unit} ({$tipe})";
    }

    protected static function opsiKaryawanPengaju(): array
    {
        return Karyawan::where('is_active', true)
            ->orderBy('nama')
            ->get()
            ->mapWithKeys(fn (Karyawan $k) => [$k->id => self::labelKaryawan($k)])
            ->toArray();
    }

    /**
     * Daftar rekan tujuan difilter berdasarkan tipe_jadwal pengaju: karyawan
     * umum cuma bisa ditawari rekan umum lain (unit_kerja tidak relevan buat
     * umum — assignment-nya lewat KaryawanShift, bukan pola per unit). Karyawan
     * rotasi cuma ditawari rekan rotasi DI UNIT YANG SAMA — menukar/meminjam
     * shift dari pola unit lain tidak masuk akal secara operasional.
     */
    protected static function opsiKaryawanTujuan(?int $karyawanPengajuId): array
    {
        if (! $karyawanPengajuId) {
            return [];
        }

        $pengaju = Karyawan::find($karyawanPengajuId);
        if (! $pengaju) {
            return [];
        }

        $query = Karyawan::where('is_active', true)
            ->where('id', '!=', $pengaju->id);

        if ($pengaju->isRotasi()) {
            $query->where('tipe_jadwal', Karyawan::TIPE_ROTASI)
                ->where('unit_kerja', $pengaju->unit_kerja);
        } else {
            $query->where('tipe_jadwal', Karyawan::TIPE_UMUM);
        }

        return $query->orderBy('nama')
            ->get()
            ->mapWithKeys(fn (Karyawan $k) => [$k->id => self::labelKaryawan($k)])
            ->toArray();
    }
}
