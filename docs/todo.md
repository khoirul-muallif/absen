# TODO — absensi-app

> Isi aktif aja — kalau item selesai, hapus (bukan di-checklist doang) biar
> file ini tetep pendek dan gampang di-scan. Detail alasan/histori tetap di
> CHANGELOG.md, bukan di sini.

**Terakhir dibersihkan:** 1 Desember 2026 (setelah fase 101)

## Posisi sekarang

Backend solid, FE praktis beres. Tidak ada yang memblokir deploy.

**Prasyarat deploy pertama ada EMPAT langkah.**
`AbsensiController::masuk()` langkah 5 membaca `KaryawanShift` lalu
fallback ke baris `Jadwal` hari ini — BUKAN ke `KaryawanPolaRotasi`.
Jadi untuk rotasi, punya baris `karyawan_pola_rotasis` belum cukup:

1. Import karyawan (fase 82)
2. Bulk action assignment (fase 83)
3. Buat jadwal rotasi lewat menu Generate Jadwal — khusus rotasi,
   setelah langkah 2
4. Berikan kuota cuti lewat menu Kuota Cuti, tombol "Berikan Kuota
   Otomatis" (fase 101) — tanpa ini tidak ada cuti tahunan yang bisa
   disetujui, karena ketiadaan baris berarti belum berhak. Diulang tiap
   awal periode, bukan sekali saja.

Karyawan yang tertinggal di langkah 2 atau 3 bisa dilihat lewat filter
"Belum bisa absen hari ini" di tabel karyawan (fase 91), dan jumlahnya
ikut muncul di notifikasi setelah import. Untuk langkah 4 belum ada
penanda serupa — yang ketahuan cuma saat approve ditolak.

Sisa pekerjaan: satu menunggu masukan pihak RS, dua catatan saat deploy,
dan enam catatan kecil di Lain-lain. Tidak ada lagi yang berukuran satu
sesi sendiri, dan tidak ada yang bisa digarap sambil lalu.

## Kebutuhan masukan dari pihak RS

- [ ] **Proporsi staf per unit/tim rotasi** — `SimulasiMassalSeeder`
      membagi rata 120 karyawan rotasi ke 3 unit (Rawat Inap/IGD/ICU).
      Belum tentu realistis (Rawat Inap biasanya butuh lebih banyak staf
      daripada ICU) — baru relevan kalau data dummy ini mulai dipakai
      buat demo/keputusan ke pihak RS, bukan sekadar testing internal.
      Catatan: sejak redesign rotasi-individu (fase 65), setiap karyawan
      rotasi dalam satu unit memakai SATU pola yang sama (bukan lagi
      dibagi ke 3 tim shift terpisah) — pembagian 40/40/40 sekarang murni
      per unit, tidak ada lagi sub-pembagian tim.

- [ ] **Jenis cuti selain yang empat di seeder** — seeder punya Cuti
      Tahunan, Sakit, Melahirkan, dan Menikah. Kalau RS punya jenis lain,
      perlu diputuskan apakah `potong_kuota`-nya true: pencabutan fallback
      (fase 100) ikut mengenai jenis apa pun yang true, jadi jenis baru
      otomatis mewarisi syarat masa kerja tanpa ada yang memutuskan.
      Sekarang aman karena cuma Cuti Tahunan. Dicatat 30 Nov 2026.

## Saat deploy pertama

- [ ] **Jalankan `absensi:audit-menit-terlambat --fix` kalau nanti ada data
      production dari sebelum fase 27** — kolom `melebihi_toleransi_bulanan`
      tidak pernah tersimpan sejak fase 9, jadi SEMUA baris lama salah di
      kolom itu. Tidak relevan sekarang (belum ada production), tapi jangan
      sampai terlewat saat deploy pertama.

- [ ] Verifikasi `tipe_jadwal` di data production asli.

## Lain-lain

- [ ] **Pengajuan TukarJadwal yang macet di `menunggu_rekan` tidak
      terhitung di mana pun** — badge menu (fase 77) hanya menghitung
      `menunggu_admin`. Admin tidak punya cara tahu ada pengajuan
      menggantung berminggu-minggu kecuali membuka menunya dan
      menghitung manual (terlihat 5 pengajuan macet di data dummy,
      tertua 5 hari). Butuh filter umur, bukan sekadar status — itu
      sebabnya sengaja tidak dimasukkan ke badge. Dicatat 9 Nov 2026.

- [ ] Tambah accessor `Lembur::getDurasiMenitAttribute()` (computed, bukan
      kolom DB) kalau nanti ada kebutuhan laporan/payroll lembur — aware
      kasus lintas tengah malam (jam_selesai < jam_mulai → +1 hari).

- [ ] **Arti `jadwals.libur_nasional` ditulis berbeda di dua tempat** —
      untuk baris libur MINGGUAN yang kebetulan jatuh di tanggal libur
      nasional, `GenerateJadwalBulanan` menulis `false` (cek hari kerja
      di langkah 2 berjalan sebelum cek hari libur di langkah 4),
      sementara `BackfillLiburNasionalJadwal` menandainya `true` dan
      docblock-nya menyatakan itu disengaja.

      CHANGELOG fase 95 menulis kolomnya menjawab "jatuh KARENA libur
      nasional"; docblock backfill menulis "jatuh DI libur nasional".
      Dua dokumen, dua arti, ditulis di hari yang sama. Jadi dua baris
      identik bisa berbeda nilai tergantung mana yang jalan duluan.

      Belum merugikan: belum ada laporan yang membaca kolom ini, dan
      jejak fase 96 benar di kedua tafsir. Taruhannya naik begitu ada
      yang membacanya. Dicatat 30 Nov 2026.

- [ ] **Hari libur dummy kurang berguna untuk dilihat** —
      `HariLiburSeeder` sekarang memakai tanggal relatif (`today()-20`
      dan `today()+25`), perbaikan dari tanggal tetap 2026 yang sudah
      usang. Tapi offset tetap tidak bisa menjamin tanggalnya jatuh di
      hari kerja: 1 Des 2026 menghasilkan 11 Nov (lampau, Rabu — bagus)
      dan 26 Des (Sabtu — karyawan umum sudah libur mingguan di sana,
      jadi tidak terlihat bedanya).

      Kalau mau yang mendatang selalu terlihat, cari hari kerja terdekat
      dari offset, bukan offset mentah. Dicatat 1 Des 2026.

- [ ] **Langkah 4 deploy tidak punya penanda "siapa yang tertinggal"** —
      langkah 2 dan 3 punya filter "Belum bisa absen hari ini" di tabel
      karyawan (fase 91). Untuk kuota cuti tidak ada apa-apa: admin baru
      tahu ada yang terlewat saat approve ditolak, satu per satu.

      Kandidat: filter "Belum punya kuota cuti periode ini", atau angka
      di notifikasi setelah "Berikan Kuota Otomatis" yang menyebut berapa
      karyawan masih tanpa baris. Yang kedua lebih murah dan sudah
      setengah ada — `belumBerhak` sudah dihitung, tinggal dibedakan dari
      "belum berhak" yang memang wajar. Dicatat 1 Des 2026.

