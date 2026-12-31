# Gap MORHUMAN → aplikasi sendiri

> Dibuka 31 Des 2026. **Dokumen hidup** — ditambahi tiap kali ada temuan
> baru dari menjelajah MORHUMAN, bukan ditulis sekali lalu ditinggal.

## Konteks

RSU Banyumanik 2 memakai **MORHUMAN** (`banyumanik2.morhuman.id`), dan
berencana **berhenti berlangganan** lalu memakai aplikasi ini.

Itu mengubah sifat proyek. Sampai 3 Des 2026 ini aplikasi absensi yang
tumbuh dari nol dengan keputusan sendiri. Sejak 31 Des 2026 ia adalah
**penggantian sistem yang sudah berjalan** dengan data nyata: 256 baris
jadwal pegawai, 212 pegawai aktif di tab jadwal terpenuhi, dan tujuh
belas menu di sidebar.

Artinya kesenjangan fitur bukan lagi "enak kalau ada", melainkan
"hilang saat langganan berhenti".

## Cara baca dokumen ini

Tiap temuan ditandai sumbernya, karena kepercayaannya berbeda:

- **[repo]** — diperiksa langsung di kode kita, pasti.
- **[morhuman]** — terlihat di layar MORHUMAN, pasti ada tapi cara
  kerjanya di belakang layar belum tentu seperti dugaan.
- **[dugaan]** — tafsiran dari apa yang terlihat. Perlu dipastikan
  sebelum dijadikan dasar keputusan.
- **[RS]** — pertanyaan yang hanya bisa dijawab pihak rumah sakit.

---

## 1. Satu pegawai, dua jadwal dalam sehari

**Ini kesenjangan paling dalam, dan prasyarat bagi yang lain.**

**[morhuman]** Di tampilan matriks pegawai × tanggal, Alfin Syahri punya
dua label di Jumat 25 Des: `S` dan `M`. Siang lalu malam.

**[repo]** Aplikasi kita tidak bisa menyimpan itu sama sekali — bukan
belum dibuat, tapi dilarang di level database:

```php
// 2026_07_10_081439_create_jadwals_table.php
$table->unique(['karyawan_id', 'tanggal']);
```

Dan kita sudah membangun di atas larangan itu. Yang ikut berubah kalau
dicabut:

| Tempat | Ketergantungannya |
|---|---|
| `TukarJadwal::approveAndSwap()` | Fase 96 mencatat "Unique membuat timpa mustahil" — seluruh cabang tukar dua-orang bersandar pada itu |
| Dua generator jadwal | `insertOrIgnore` + hitungan `skip_sudah_ada` |
| `TerapkanHariLibur` | `whereDate()->update()` menganggap satu baris per orang per tanggal |
| `JadwalController::sayaPadaTanggal()` | `first()` |
| `RekapHarian` | satu shift yang diharapkan per hari |
| Absensi | tidak ada yang menentukan absen ini untuk shift yang mana |
| Flutter `JadwalScreen` | `_jadwalSayaByTanggal` itu `Map` dengan tanggal sebagai kunci |
| Flutter `TukarJadwalFormScreen` | peta yang sama |

**[RS]** Seberapa sering dobel shift terjadi, dan apakah aturannya ada
(mis. tidak boleh malam lalu pagi)? Jawabannya menentukan apakah ini
dikerjakan sekarang atau ditunda.

Catatan: menundanya berarti tiap fitur baru menambah tempat yang harus
ikut diubah nanti. Kalau diputuskan dikerjakan, sebaiknya lebih dulu.

---

## 2. Label shift

**[morhuman]** Master Label punya: nama, **kode** (huruf pendek),
**warna**, jam mulai–selesai, penanda **WFH**, dan keterangan. Baris
bawaan sistem ditandai "DATA DEFAULT SISTEM" dan tampaknya tidak bisa
dihapus.

Namanya sangat spesifik per unit: `Pagi Gizi jam 5`, `Pagi Gizi jam 8`,
`P1 Gizi`, `M1`, `Pagi M`, `Shift Siang`. Instalasi Gizi mulai 05:00 dan
08:00 — bukan jam yang sama dengan perawat.

**[repo]** Tabel `shifts` kita:

```
id, instansi_id, nama_shift, jam_masuk, jam_pulang,
toleransi_menit, mode_toleransi, hari_kerja, is_active
```

Tidak ada `kode`, tidak ada `warna`, tidak ada pengelompokan per unit
kerja. Jumlah barisnya sebenarnya tidak dibatasi — seeder saja yang cuma
membuat empat (umum, pagi, siang, malam).

**Akibat yang sudah terasa**: kalender Flutter mewarnai titik berdasarkan
`jenis`, bukan shift. Perawat rotasi melihat titik hijau "Piket" yang
sama persis untuk pagi, siang, dan malam. Tidak terbedakan sama sekali.

Yang perlu ditambahkan: `kode`, `warna`, dan kemungkinan `unit_kerja`.

**[RS]** Apakah tiap unit benar-benar punya jam sendiri, atau granularitas
MORHUMAN itu hasil penumpukan bertahun-tahun yang bisa disederhanakan?

---

## 3. Shift lintas tengah malam

**[morhuman]** Tabel Detail Jadwal Kerja memisahkan **Tanggal Awal** dan
**Tanggal Akhir**, masing-masing dengan nama hari dan jamnya. Jadi shift
yang berakhir keesokan harinya tercatat apa adanya.

**[repo]** Kita hanya punya `jam_masuk` dan `jam_pulang` di `shifts`,
tanpa tanggal akhir. Shift malam 23:00 → 07:00 perlu diperiksa: apakah
absensi pulangnya tercatat benar, dan masuk ke rekap tanggal yang mana.

Catatan lintas tengah malam sudah ada di `todo.md` tapi khusus untuk
accessor Lembur, belum untuk Jadwal/Absensi.

**[dugaan]** Ini kemungkinan sudah jadi masalah sekarang, bukan cuma
kalau dobel shift didukung. Layak diperiksa lebih dulu dari yang lain
karena murah.

---

## 4. Peran dan approval

**[morhuman]** Login sebagai `Muhammad Erfan Huda (LEADER)`. Halaman
"Verifikasi Pengajuan Cuti" berjudul *"Data pengajuan cuti belum mendapat
persetujuan"*, statusnya `MENUNGGU VERIF`, tombolnya `VERIFIKASI` —
bukan "Setujui". Filternya Unit Kerja / Jabatan / Nama Pegawai.

**[repo]** Tiga lubang terpisah:

**a. Dua sistem identitas yang tidak bertemu.** `karyawans` login ke
Flutter lewat Sanctum; `users` login ke Filament. Seluruh approval
menunjuk ke yang kedua:

```php
$table->foreignId('approved_by')->nullable()->constrained('users')
```

Sama di `cutis`, `dinas`, `izins`, `lemburs`. Tabel `users` masih bawaan
Laravel — `id, name, email, password`. Tidak ada `karyawan_id`, tidak ada
`unit_kerja`.

Jadi Kabid, yang jelas seorang karyawan, tidak punya jalan menyetujui apa
pun. Diberi akun Filament pun `approved_by` menunjuk ke `User` yang tidak
tahu dia karyawan yang mana.

**b. `role` cuma dua nilai, dan tidak pernah dibaca.**

```php
enum('role', ['admin', 'karyawan'])->default('karyawan')
```

`Karyawan::isAdmin()` ada di model dan **nol pemakai** — dicari ke
seluruh `app/` dan `routes/`, tidak ada satu pun pemanggil. Form admin
mengisinya, tabel menampilkannya, filter menyaringnya, tapi tidak ada
satu baris pun yang berubah perilaku karenanya.

Itu bentuk yang sama dengan `is_tahunan` yang dibuang di fase 100:
ditulis di mana-mana, tidak menentukan apa pun. Bedanya yang ini belum
sempat berbohong.

**c. Tidak ada pembatasan lingkup.** Siapa pun yang bisa masuk Filament
melihat seluruh RS. Pembatasan per unit kerja cuma ada di satu tempat,
`TukarJadwalForm::opsiRekan()`, dan itu untuk mencari rekan tukar —
bukan untuk membatasi siapa boleh menyetujui apa.

**[RS]** Pertanyaan yang menentukan bentuk perbaikannya:

1. Berapa tingkat peran yang sebenarnya dipakai? Terlihat minimal tiga:
   pegawai, LEADER, Kabid.
2. Apakah verifikasi berjenjang — Kabid verifikasi lalu HRD menyetujui —
   atau satu tahap dengan nama tombol yang kebetulan "Verifikasi"?
3. Kalau berjenjang, apakah sama untuk semua modul, atau cuma Cuti?

Catatan: pola dua tahap sudah kita punya di TukarJadwal
(`menunggu_rekan → menunggu_admin`), jadi bentuknya bukan hal baru.
Cuti/Izin/Lembur/Dinas masih `pending → approved/rejected`.

---

## 5. Jam kerja dan saldo

**[morhuman]** Halaman detail per pegawai menutup dengan ringkasan:

```
Jumlah Hari Kalender       31      Standar Jam Kerja Per Hari    7
Jumlah Hari Kerja          25      Total Jam Kerja Pegawai     175
Jumlah Hari Libur Nasional  0      Standar Jam Kerja Per Periode 0
Jumlah Hari Libur           5      Saldo                   +175 jam
Jumlah Cuti                 1
```

Tiap baris jadwal punya badge `7 Jam Kerja` / `Hari Libur` / `Cuti`, dan
legenda tiga warna: terpenuhi, melebihi standar, kurang terpenuhi.

**[repo]** Kita punya `menit_terlambat` dan `melebihi_toleransi_bulanan`,
tapi **tidak punya total jam kerja** sama sekali. Ini yang nanti
menyuapi penggajian.

---

## 6. Cetak

**[morhuman]** "Bukti Lampiran Jadwal Kerja Pegawai" — PDF berkop RSU
Banyumanik 2 lengkap dengan alamat, telepon, email, dan blok tanda tangan
"Mengetahui". Satu halaman tabel per tanggal, satu halaman keterangan
naratif.

**[repo]** Tidak ada pencetakan apa pun. Di RS ini rutin — bukti untuk
HRD, untuk audit, untuk pegawai yang memintanya.

---

## 7. Tampilan matriks

**[morhuman]** Pegawai sebagai baris, tanggal sebagai kolom, isinya chip
berwarna berkode. Satu layar memperlihatkan seluruh unit dalam sebulan,
dan sel kosong (pegawai tanpa jadwal) langsung terlihat.

**[repo]** Tabel Jadwal kita satu baris per record. Untuk 150 pegawai ×
31 hari itu tidak terbaca.

Tiga tab mereka: **Jadwal Kerja Pegawai**, **Sudah Terpenuhi**, **Belum
Terpenuhi**. Yang ketiga menjawab pertanyaan yang kita sama sekali tidak
bisa jawab: *tanggal sekian shift malam di ICU ada yang jaga atau tidak*.

Rotasi kita menjamin cakupan lewat offset individual, tapi jaminan itu
bocor begitu ada yang cuti, dinas, atau memindahkan jadwalnya lewat
TukarJadwal — barisnya berubah jenis dan tidak ada yang menggantikan.

---

## 8. Kunci jadwal yang sudah berlaku

**[morhuman]** Panel Informasi Penggunaan menulis eksplisit:

> *"Sistem akan melakukan kunci akses data apabila data jadwal kerja sudah
> berlaku atau sudah di lakukan presensi oleh pegawai."*

**[repo]** Kita menjaganya di TukarJadwal lewat tenggat H-1 (fase 105),
tapi `JadwalForm` di Filament perlu diperiksa: apakah admin masih bisa
mengubah baris Jadwal yang absensinya sudah tercatat. Kalau bisa, itu
jalan untuk desync.

---

## 9. Pengajuan mundur

**[morhuman]** Baris pertama daftar verifikasi: Tgl Pengajuan
**29-12-2026**, Tanggal Awal **20-12-2026**, keperluan *"dicutikan
mendadak"*. Diajukan sembilan hari setelah cutinya terjadi.

**[repo]** API kita menolaknya mentah-mentah — `after_or_equal:today`,
keputusan fase 23, dengan catatan "admin yang handle". Filament memang
membolehkan backdate.

**[RS]** "Dicutikan mendadak" itu nyata — orang dipulangkan karena sakit,
administrasinya menyusul. Apakah menyerahkannya ke admin sudah cukup,
atau karyawan perlu bisa mengajukan mundur dengan batas tertentu
(mis. 7 hari)?

---

## 10. Modul yang belum ada sama sekali

Dari sidebar MORHUMAN, yang tidak punya padanan di aplikasi kita:

| Modul | Catatan |
|---|---|
| Penggajian | Bergantung pada jam kerja (bagian 5) |
| Piket | Di kita `piket` cuma salah satu `jenis` jadwal, bukan modul |
| On Call | Berbeda dari piket — siaga di rumah, dipanggil kalau perlu |
| Tugas Lapangan | |
| Reimbursement | |
| Pelaporan Biaya Dinas | Kita punya Dinas, tapi tanpa sisi biaya |
| Kasbon | |
| Inventaris | Kemungkinan di luar lingkup absensi sepenuhnya |
| Kalender | Kemungkinan tampilan, bukan modul |
| Agenda | Terlihat di demo, belum dilihat di instance RS |

**[RS]** Mana yang benar-benar dipakai sehari-hari, dan mana yang cuma
ada di menu? Jawabannya menentukan ukuran proyek ini — selisihnya bisa
berbulan-bulan.

Catatan `todo-fr.md` sudah menahan "menu Gaji & Piket" menunggu jawaban
RS sejak sebelum ini. Pertanyaannya sekarang jadi lebih besar.

---

## 11. Yang sengaja TIDAK ditiru

**Kelompok Shift.** Himpunan label tak berurutan (unit ini memakai
P, S, M, T, WFH). `PolaRotasi` kita siklus **berurutan** — 2 Pagi,
2 Siang, 2 Malam, 2 Libur, dengan Libur sengaja ditaruh sesudah Malam
supaya tidak ada yang masuk pagi sehabis dua malam. Itu keputusan 20 Okt
2026 yang mencerminkan praktik RS, dan lebih spesifik daripada punya
mereka.

**Kelompok Presensi.** Mengelompokkan pegawai lalu memberi grup itu satu
Kelompok Shift. Penugasan kita per-karyawan, dan justru itu yang membuat
cakupan rotasi bekerja: tiap orang punya offset berbeda sehingga tiap
shift terisi di hari yang sama. Pindah ke grup membuang mekanisme itu.

**Tiga cacat di keluaran MORHUMAN sendiri** — jangan ikut tersalin:

1. Baris Cuti tanggal 6 berbadge merah `Cuti`, tapi tanggal 23–25
   berbadge hijau `7 Jam Kerja`. Aturannya mungkin masuk akal (cuti di
   hari kerja dihitung terpenuhi, cuti di hari libur tidak) tapi dua
   label berbeda untuk kata yang sama membingungkan.
2. Ringkasan menulis `Jumlah Cuti: 1` padahal ada empat baris cuti di
   periode yang sama.
3. `Standar Jam Kerja Per Periode: 0`, sehingga semua orang otomatis
   "sudah memenuhi standar" dan seluruh tab "Sudah Terpenuhi" tidak
   berarti apa-apa. Angka yang tidak pernah dikonfigurasi.

---

## 12. Yang sudah kita punya dan jangan sampai hilang

Supaya penggantian tidak jadi kemunduran di sisi lain:

- Absensi dengan QR instansi dan foto wajah (`karyawans.foto_wajah`)
- Generator rotasi otomatis dengan offset individual, bukan input manual
- Kuota cuti berbasis masa kerja dan periode semesteran (fase 100)
- Tukar/pindah jadwal dengan persetujuan rekan, tenggat H-1, dan
  approve paksa untuk kesepakatan di luar sistem (fase 105)
- Penanda "siapa yang tertinggal": belum bisa absen, belum punya kuota
  cuti, hari libur yang jadwalnya belum diterapkan
- 869 test

**[RS]** Mana dari daftar MORHUMAN yang sebenarnya tidak terpakai, dan
mana dari daftar ini yang justru jadi alasan pindah? Dua-duanya perlu
diketahui sebelum menyusun urutan kerja.

---

## Urutan yang disarankan (sementara)

Belum keputusan — baru usulan, dan akan berubah setelah pertanyaan RS
terjawab.

1. **Jawab pertanyaan RS** (bagian 4, 10). Tanpa itu ukuran proyeknya
   tidak diketahui.
2. **Periksa shift lintas tengah malam** (bagian 3). Murah, dan
   kemungkinan sudah bermasalah sekarang.
3. **Putuskan dobel shift** (bagian 1). Prasyarat; makin lama ditunda
   makin banyak tempat yang ikut berubah.
4. `kode` + `warna` shift (bagian 2). Kecil, langsung terlihat di
   kalender karyawan.
5. Total jam kerja dan saldo (bagian 5). Fondasi penggajian.
6. Tampilan matriks dan tab "belum terpenuhi" (bagian 7).
7. Cetak (bagian 6).

---

## Sumber

Seluruh pengamatan MORHUMAN pada 31 Des 2026, dari:

- Video "Fitur Master Label, Master Kelompok Shift, Master Kelompok
  Presensi dan Manajemen Jadwal" (MORBIS Product, 23 Sep 2021) —
  `demo.morhuman.id`
- Instance RS sendiri: `banyumanik2.morhuman.id`, akun LEADER
- PDF "Bukti Lampiran Jadwal Kerja Pegawai" periode Des 2026, pegawai
  Achmad Noerhadi Anan (Instalasi Gizi)

Pemeriksaan sisi kita langsung di repo pada commit `26c9d4f`.
