# TODO — absensi-app

> Isi aktif aja — kalau item selesai, hapus (bukan di-checklist doang) biar
> file ini tetep pendek dan gampang di-scan. Detail alasan/histori tetap di
> CHANGELOG.md, bukan di sini.

**Terakhir dibersihkan:** 31 Desember 2026 (setelah fase 108)

> **BACA DULU: `gap-morhuman.md`.** Sejak 31 Des 2026 proyek ini bukan
> lagi aplikasi absensi yang tumbuh sendiri, melainkan **penggantian
> MORHUMAN** yang dipakai RS sekarang dan akan dihentikan langganannya.
> Daftar di bawah ini masih berlaku, tapi ukurannya mengecil dibanding
> kesenjangan yang dicatat di dokumen itu — termasuk beberapa yang
> menyentuh fondasi, seperti satu pegawai dua jadwal dalam sehari.

## Posisi sekarang

Backend solid, FE praktis beres. Tidak ada yang memblokir deploy *sebagai
aplikasi absensi*; sebagai pengganti MORHUMAN, lihat `gap-morhuman.md`.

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

Karyawan yang tertinggal di langkah 2, 3, atau 4 bisa dilihat lewat
filter di tabel karyawan: "Belum bisa absen hari ini" (fase 91) untuk
langkah 2-3, dan "Belum punya kuota cuti tahun ini" (2 Des 2026) untuk
langkah 4. Jumlah yang belum bisa absen juga muncul di notifikasi setelah
import.

Sisa pekerjaan: satu menunggu masukan pihak RS, dua catatan saat deploy,
dan empat catatan kecil di Lain-lain. Tidak ada lagi yang berukuran satu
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



