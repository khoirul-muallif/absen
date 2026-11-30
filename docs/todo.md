# TODO — absensi-app

> Isi aktif aja — kalau item selesai, hapus (bukan di-checklist doang) biar
> file ini tetep pendek dan gampang di-scan. Detail alasan/histori tetap di
> CHANGELOG.md, bukan di sini.

**Terakhir dibersihkan:** 30 November 2026 (setelah fase 96)

## Posisi sekarang

Backend solid, FE praktis beres. Tidak ada yang memblokir deploy.

**Prasyarat deploy pertama ada TIGA langkah, bukan dua.**
`AbsensiController::masuk()` langkah 5 membaca `KaryawanShift` lalu
fallback ke baris `Jadwal` hari ini — BUKAN ke `KaryawanPolaRotasi`.
Jadi untuk rotasi, punya baris `karyawan_pola_rotasis` belum cukup:

1. Import karyawan (fase 82)
2. Bulk action assignment (fase 83)
3. Buat jadwal rotasi lewat menu Generate Jadwal — khusus rotasi,
   setelah langkah 2

Karyawan yang tertinggal di langkah 2 atau 3 bisa dilihat lewat filter
"Belum bisa absen hari ini" di tabel karyawan (fase 91), dan jumlahnya
ikut muncul di notifikasi setelah import.

Sisa pekerjaan: satu menunggu masukan pihak RS, satu berukuran satu sesi
sendiri (cuti tahunan: beri jalan memberikan kuota), dua catatan saat
deploy, dan empat catatan kecil di Lain-lain. Tidak ada lagi yang bisa digarap sambil lalu.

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

## Saat deploy pertama

- [ ] **Jalankan `absensi:audit-menit-terlambat --fix` kalau nanti ada data
      production dari sebelum fase 27** — kolom `melebihi_toleransi_bulanan`
      tidak pernah tersimpan sejak fase 9, jadi SEMUA baris lama salah di
      kolom itu. Tidak relevan sekarang (belum ada production), tapi jangan
      sampai terlewat saat deploy pertama.

- [ ] Verifikasi `tipe_jadwal` di data production asli.



## Yang ukurannya satu sesi sendiri

- [ ] **Cuti tahunan: beri jalan memberikan kuota** — mekanismenya sudah
      ada (fase 100), tapi belum bisa dijalankan dari mana pun. Akibatnya
      SEKARANG: tidak ada cuti tahunan yang bisa disetujui sama sekali,
      karena ketiadaan baris `kuota_cutis` berarti belum berhak.

      **Yang sudah selesai:** `PemberiKuotaCuti` (20 test) menghitung
      kuota per periode dari `tanggal_bergabung` — berhak mulai bulan
      yang sama setahun sesudah masuk, 1 hari per bulan yang dilalui,
      dibatasi `default_kuota`. Idempoten, tidak pernah menimpa baris
      yang sudah ada. Fallback `?? default_kuota` dicabut di tiga tempat.

      **Yang belum, dua hal:**

      1. Command + halaman panel untuk menjalankan generatornya. Pola
         Generate Jadwal (fase 97): kelas `App\Support` sudah ada, tinggal
         command tipis + action di panel. Dijalankan admin tiap awal
         periode. CATATAN: ini menambah prasyarat KEEMPAT di daftar deploy
         pertama, dan daftar itu sudah tiga langkah.

      2. Form admin Kuota Cuti untuk menimpa kasus khusus. Menunya sudah
         ada di sidebar, jadi kemungkinan tinggal memastikan admin bisa
         membuat baris baru (bukan cuma mengedit yang ada). Pesan error
         di `afterApprove()` sudah menunjuk ke sana — kalau menunya tidak
         bisa membuat baris, pesannya berbohong.

      Belum ditanyakan ke RS: jenis cuti selain yang empat di seeder
      mungkin ada, dan pencabutan fallback ikut mengenai jenis apa pun
      yang `potong_kuota = true`. Sekarang aman karena cuma Cuti Tahunan.

      Dicatat 10 Nov 2026, ditulis ulang 30 Nov 2026 setelah fase 100.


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
      

