# CHANGELOG — absensi-app versi 2

> History detail per-fase. **Jangan upload file ini ke chat baru** — cukup dibuka lokal, atau minta Claude baca kalau lagi butuh nelusurin keputusan/bug lama. Ringkasan status terkini ada di `PROJECT_CONTEXT.md`.

> Catatan teknis: seluruh history commit (fase 1 s/d fase 10) pernah dirapikan lewat `git rebase -i --root` pada 16 Juli 2026 dan di-push paksa (`git push --force-with-lease`). Kalau clone repo ini di device lain dan histori terasa aneh, sync ulang dengan `git fetch` + `git reset --hard origin/main`.

---
## fase 108: aturan yang alasannya tidak ikut tersalin

Commit `b8abb71`, `7633043`.

Pekerjaan pertama setelah hampir empat minggu jeda, dan dipicu tanggalnya
sendiri: 31 Desember, sehari sebelum pergantian tahun **sekaligus**
pergantian semester. Dua batas paling sensitif di aplikasi ini bergeser
bersamaan, dan belum pernah dilalui sejak kuota semesteran dibuat
(fase 100).

### Yang ternyata sudah aman

Kekhawatiran awalnya: cuti yang melintasi batas tahun akan memotong kuota
semester yang salah. Ternyata tidak mungkin terjadi — fase 23 sudah
menolak rentang yang menyeberang tahun, dan fase 100 menambahkan penolakan
untuk yang menyeberang semester.

Suite juga tetap hijau. 31 Desember justru hari terburuk untuk fixture
bertanggal relatif — apa pun `today()->addDays(n)` jatuh di tahun
berikutnya — dan 867 test lolos. Yang bertanggal tetap `2026-12-30 →
2027-01-02` semuanya aman: dua dibekukan `travelTo('2026-08-01')`, dua
lagi di form admin yang memang boleh backdate.

### Asimetri yang menyembunyikan bug

Dua penjaga berdampingan di `CutiController::ajukan()`, dan hanya satu
yang dibatasi:

```php
if ($tanggalMulai->year !== $tanggalSelesai->year) { ... }          // semua jenis

if ($jenisCuti->periode_kuota === JenisCuti::PERIODE_SEMESTERAN      // dibatasi
    && $jenisCuti->semesterDari(...) !== ...) { ... }
```

Alasan penjaga tahun, dari CHANGELOG fase 23, murni soal kuota: *"kuota
sisa di akhir tahun yang tidak terpakai memang hangus, kuota tahun baru
baru muncul di Januari"*. Itu hanya berlaku untuk jenis ber-`potong_kuota`
— dan `Cuti::afterApprove()` membungkus **seluruh** logika kuotanya dalam
`if ($this->jenisCuti->potong_kuota)`, jadi Sakit, Melahirkan dan Menikah
tidak pernah menyentuh baris kuota sama sekali.

Yang kena: **Cuti Melahirkan, `default_kuota` 90 hari.** Yang mulai sejak
awal Oktober pasti melintasi tahun — seperempat dari kemungkinan tanggal
mulai — dan ditolak. Di RS dengan 150 karyawan yang sebagian besar
perawat, itu bukan kasus langka.

### Dan jalan keluarnya tidak pernah ada

CHANGELOG fase 23 menulis *"admin yang handle kasus mepet akhir tahun"*.
Tapi `CutiForm` punya penjaga yang sama persis, dan memeriksa tahun
**sebelum** `$jenisCutiId` dibaca sama sekali:

```php
if ($tanggalMulai->year !== $tanggalSelesai->year) {
    $fail('...');
    return;                      // ← keluar sebelum jenis cutinya dilihat
}
```

Pola yang sama dengan seluruh pekerjaan 1–3 Des: pesan yang menunjuk jalan
keluar yang tidak ada. Kali ini yang menunjuk bukan pesan ke pengguna,
melainkan catatan ke diri sendiri — dan bertahan 85 fase tanpa ada yang
memeriksanya.

**Keputusan RS 31 Des 2026**: cuti melahirkan boleh diajukan sekali walau
melintasi pergantian tahun.

Perbaikannya membuat kedua penjaga simetris. Di form admin, pencarian
`JenisCuti` dinaikkan ke atas supaya penjaganya tahu jenis apa yang sedang
dibuat sebelum memutuskan.

Pesannya juga menyebut sebabnya sekarang — *"karena kuotanya dihitung per
tahun"* — yang jadi perlu begitu aturannya tidak lagi berlaku untuk semua
jenis. Tanpa itu admin akan bingung kenapa Melahirkan boleh dan Tahunan
tidak.

### Dinas: disalin bersama alasannya yang tidak ikut

Fase 23 menulis Dinas *"diberi pola sama persis dengan CutiForm.php"*.
Aturan lintas tahun ikut tersalin — padahal **Dinas tidak punya kuota sama
sekali**, jadi aturan itu tidak punya alasan di sana sejak menit pertama.

Yang terblokir tanpa alasan: penugasan yang berjalan melewati tahun baru,
mis. 28 Des – 3 Jan. Penjaganya dicabut; sinkronisasi Jadwal/Absensi
memutar `CarbonPeriod` apa adanya dan tidak peduli batas tahun.

Dua test yang menguncinya dibalik artinya.

### Catatan

**Aturan yang disalin antar modul membawa bentuknya, bukan alasannya.**
Dinas mendapat penjaga kuota tanpa punya kuota, dan tidak ada yang
menyadarinya selama 85 fase karena bentuknya benar.

Dikerjakan lewat repo yang di-clone langsung, bukan tempel-menempel file
— jalur yang pertama kali dipakai di sesi ini. Test tetap dijalankan di
lokal karena `phpunit.xml` menunjuk MySQL Laragon di port 3308.

869 test, 2464 assertions.

---
## fase 107: sisi karyawan untuk Cuti

Commit `87d40a0`. Sisi FE: `2a68dbc`.

Melanjutkan pola fase 106 — aturan backend berubah beberapa hari lalu,
sisi karyawannya belum dilihat utuh. Kali ini Cuti, yang fallback
kuotanya dicabut di fase 100 dan `belum_berhak` ditambahkan di fase 102.

### Membandingkan dua keadaan berdampingan

Pembedaan "belum berhak" dari "kuota habis" dibuat 1 Des, tapi belum
pernah dilihat bersebelahan — dan itu satu-satunya cara memastikan
bedanya terasa bagi orang yang tidak tahu konteksnya.

Data dummy punya 89 periode belum-berhak, tapi **nol** yang kuotanya
habis: cuti acak porsinya kecil (10% karyawan, 1–3 hari), jadi tidak ada
yang pernah mencapai 6 hari sesemester.

Dibuat satu lewat tinker, lalu dibandingkan:

- **Belum berhak** — merah dengan ikon gembok, muncul begitu jenis
  dipilih tanpa perlu tanggal, tombol Ajukan mati.
- **Kuota habis** — oranye setelah rentang dipilih, tombol tetap hidup,
  backend yang menolak dengan pesan yang menyebut pending lain.
- **Kuota habis + bentrok tanggal** — oranye dan merah berdampingan, dan
  merah yang mematikan tombol.

Yang ketiga itu bukti terbaik bahwa bahasa warnanya konsisten: dua
peringatan dengan akibat berbeda terlihat berbeda.

### "Cuti Sakit (sisa 0 hari)"

Dan di situ ketahuan bug yang kena semua platform. Cuti Sakit,
Melahirkan, dan Menikah punya `potong_kuota = false` — tidak ada batasnya
sama sekali. Tapi `default_kuota` Cuti Sakit adalah 0, jadi dropdown
berbunyi "Cuti Sakit (sisa 0 hari)" dan memilih rentang memunculkan
peringatan oranye "sisa kuota cuma 0 hari".

Karyawan yang membacanya akan mengira jatah sakitnya habis, padahal
backend tidak pernah memeriksa kuota untuk jenis ini. Dan justru jenis
inilah jalan keluar bagi yang kuota tahunannya habis.

Diperbaiki dengan memakai `potongKuota` yang sudah ada di model, di dua
tempat: label dropdown dan ringkasan kuota.

Terbukti di panel: Budi yang kuota tahunannya habis berhasil mengajukan
Cuti Menikah 8 hari.

### Data dummy yang bisa memperagakan dirinya

`SimulasiMassalSeeder` sekarang menghabiskan kuota satu karyawan — yang
pertama ditemukan, dan di data dummy itu Budi, akun yang sudah dikenal.

Lewat kolom `terpakai`, bukan dengan membuat cuti approved sebanyak
kuotanya: cuti approved ikut menulis Jadwal dan Absensi, dan enam hari
libur mendadak di tengah window mengacaukan rekap.

Pola yang sama dengan tiga keadaan TukarJadwal (fase 105) dan hari libur
mendatang (3 Des) — **data dummy yang tidak bisa memperagakan fiturnya
sendiri adalah utang yang menagih tiap sesi.**


867 test, 2461 assertions.

---
## fase 106: sisi karyawan menyusul tenggat

Commit `232f64a`, `77639f6`. Sisi FE: `525881a`, `807a18a`, `75bae94`.

Tenggat H-1 dibuat kemarin dari sisi admin (fase 105). Hari ini
memeriksanya dari sisi karyawan, dan menemukan tiga hal yang belum
mengikutinya.

### Satu hari selisih yang membuat pengajuan lahir langsung mati

`TukarJadwalController::isLewat()` memakai `lt()` — lebih kecil dari hari
ini. `TukarJadwal::lewatTenggat()` memakai `lte()` — lebih kecil atau
sama dengan.

Jadi pengajuan untuk **tanggal hari ini** lolos validasi controller,
tersimpan sebagai `menunggu_rekan`, rekannya dapat notifikasi — lalu
tidak ada yang bisa memprosesnya. `responRekan()` dan `approveAndSwap()`
sama-sama menolaknya.

`isLewat()` diperketat ke `lte()` supaya satu aturan berlaku di kedua
tempat. Dan pesannya menyebut tenggatnya ("paling lambat sehari sebelum
tanggalnya") — untuk tanggal hari ini, kalimat "sudah lewat"
membingungkan.

Dua fixture test memakai `today()` sebagai tanggal asal yang sah, dan
sekarang ditolak lebih dulu; dimajukan supaya yang diuji tetap sisi
tujuan.

### FE masih menawarkan tanggal yang pasti ditolak

Kedua picker dan tombol "Ajukan Tukar/Pindah" di layar Jadwal masih
mulai dari hari ini. User memilihnya, mengisi alasan, menekan Ajukan,
lalu dapat snackbar merah.

Semuanya mulai dari besok sekarang.

Dan teks penjelas di kartu detail jadi menyesatkan: untuk jadwal piket
hari ini, bunyinya "Jadwal Piket tidak bisa ditukar atau dipindah" —
terbaca seperti aturan permanen, padahal piket **sebenarnya** bisa
ditukar dan yang tidak bisa tanggalnya. Dipisah jadi dua sebab, tenggat
diperiksa dulu karena berlaku untuk semua jenis.

### Satu field, bukan aturan yang disalin

Rekan yang membuka layar "Menunggu Respon Saya" melihat pengajuan yang
sudah mati sebagai bisa disetujui. Menekan Setuju, lalu dapat pesan error
dari backend.

FE bisa menghitung sendiri dari tanggal yang sudah dikirim — tapi itu
berarti aturan H-1 hidup di dua tempat, dan kalau RS mengubahnya jadi H-2
keduanya harus ikut. Jadi backend mengirim `lewat_tenggat` sebagai
boolean, sama dengan keputusan `tanggal_libur_nasional` kemarin: biarkan
backend menjawab, FE menampilkan.

Dibatasi ke status pending. Tanpa itu seluruh riwayat lama ikut
bertanda, padahal pengajuan yang sudah approved tidak menunggu siapa pun
— "lewat tenggat" di sana terbaca seperti ada yang gagal.

Dua layar memakainya: riwayat pengaju menyebutkan pengajuannya tidak bisa
diproses lagi (hint geser tetap ada, membatalkan satu-satunya tindakan
yang masuk akal), dan layar Menunggu Respon mematikan tombol
Setuju/Tolak.

### Catatan

Ketiga temuan ini tidak ada di todo mana pun. Semuanya muncul dari
memeriksa konsekuensi aturan yang baru dibuat kemarin — aturan yang
menyentuh API selalu punya sisi yang belum mengikutinya.

867 test, 2461 assertions.

---
## fase 105: satu catatan kecil yang ternyata modul

Commit `3b57b63`, `3e1da4e`, `990135d`, `ecb60d3`, `1d8baa5`, `7912a46`.

Item todo-nya satu baris: "pengajuan TukarJadwal yang macet di
`menunggu_rekan` tidak terhitung di mana pun". Yang keluar jauh lebih
luas, karena tiap jawaban membuka pertanyaan berikutnya.

### Berapa lama baru disebut macet?

Jawaban yang diharapkan: ambang tetap, tiga hari atau seminggu.

Jawaban yang datang dari RS: **H-1 dari tanggal jadwalnya**. Pengajuan
untuk 25 Des yang diajukan 1 Des punya waktu 23 hari; yang diajukan 23
Des punya satu hari. Lebih masuk akal daripada ambang tetap — yang
mendesak bukan umur pengajuan, melainkan dekatnya tanggal.

Acuannya **tanggal paling awal** dari yang terlibat (`tanggal_asal` vs
`tanggal_tujuan`/`tanggal_baru`), karena itu yang duluan tiba. FE
mengunci keduanya sama di mode Tukar, tapi admin bisa membuat yang beda
lewat panel.

### Ditegakkan saat dibaca, bukan lewat scheduler

Bentuk yang jelas untuk "sampai hari H belum direspon = batal" adalah
command terjadwal yang membatalkan di tengah malam. Ditolak karena dua
hal, dan yang kedua lebih penting.

VPS yang terbatas tidak harus menjalankan `schedule:work` terus-menerus
untuk satu aturan yang bisa ditegakkan tanpa itu.

Dan **proses yang mengubah status diam-diam membuat "kenapa pengajuan
saya ditolak" cuma terjawab di log.** Kalau besok ada yang bertanya,
jawabannya harus ada di layar.

Jadi barisnya tetap `menunggu_rekan` di database, dan yang menolaknya
jalur yang berakibat: `responRekan()` dan `approveAndSwap()`. Badge
berhenti menghitungnya — memasukkannya berarti menyuruh admin membuka
sesuatu yang tidak bisa dia kerjakan.

Sembilan test lama merah begitu aturannya masuk, semuanya karena fixture
bertanggal Agustus/Oktober 2026 yang sudah lewat. Aturannya bekerja
persis seperti yang dimaksud; seluruh tanggal fixture `TukarJadwalTest`
jadi relatif terhadap `today()`.

### Approve paksa

Kasus yang disebut RS dan tidak ada di catatan mana pun: dua karyawan
sudah sepakat lewat WhatsApp atau bicara langsung, lalu menghubungi
admin. Tanpa jalan untuk itu, pengajuan menggantung sampai rekan sempat
membuka aplikasi — padahal kesepakatannya sudah ada.

Konsekuensinya besar: admin memindahkan jadwal orang tanpa orang itu
menekan setuju di sistem. Jadi catatan **wajib**, disimpan di
`catatan_approval` dengan penanda, dan `direspon_oleh_rekan_id` sengaja
dibiarkan null — supaya terlihat jelas rekan tidak pernah merespons,
bukan menyetujui.

Status dinaikkan ke `menunggu_admin` sebelum memanggil `approveAndSwap()`
supaya seluruh pemeriksaan race condition di sana tetap jalan. Kalau swap
gagal, status itu tidak ikut rollback transaksi — dikembalikan di `catch`,
dan itu yang dikunci test terakhir.

### Penanda, filter, bulk action

Setelah badge berhenti menghitung yang lewat tenggat, pengajuan itu jadi
tidak terlihat di mana pun — lebih buruk dari sebelumnya. Kolom "Tenggat"
menandainya, filter menemukannya, bulk action membatalkannya sekaligus.

Bulk action-nya melewati baris yang belum lewat tenggat walau ikut
tercentang: admin mungkin memilih semua baris di halaman tanpa memeriksa
satu per satu.

### Data dummy yang bisa memperagakan dirinya

`SimulasiMassalSeeder` tidak pernah membuat TukarJadwal sama sekali —
modul dengan percabangan terbanyak di sistem ini (dua mode, lima status,
tenggat, libur nasional) tidak punya satu baris pun setelah `dev:setup`.
Seluruh pekerjaan fase ini tidak bisa dilihat di panel.

Sekarang tiga keadaan per unit: menunggu rekan (mendatang), lewat
tenggat, dan menunggu admin. Tanggalnya dicari, bukan tetap — rotasi
punya hari libur di siklusnya, jadi offset tetap sering meleset untuk
salah satu pihak dan kasus `menunggu_admin` tidak pernah terbentuk.

### Dua test yang hijau karena alasan salah

**`assertSee()` menemukan teks di tempat lain.** Test kolom Tenggat lolos
karena "Lewat tenggat" juga nama filter di panel atas — kolomnya tidak
pernah terisi. Diganti `assertTableColumnStateSet()` yang memeriksa baris
tertentu. Jadi pola bug test kelima di `QUICK_CONTEXT.md`.

**Snapshot TukarJadwal tidak bisa diatur lewat `create()`.** `booted()`
mengisinya dari jadwal saat `creating`, jadi fixture bertanggal lampau
yang diberikan langsung dibuang diam-diam: `lewatTenggat()` false, bodinya
melewati semuanya, dan `assertHasNoTableBulkActionErrors()` tetap lolos
karena action-nya memang berjalan. Yang membongkarnya assertion ke efek
samping — pola yang sama dengan temuan 29 Nov.

`modePindah()` tidak bermasalah, `modeTukar()` bermasalah. Bedanya baru
ketahuan setelah ketiga test tetangganya ikut diperiksa dengan
`expect(lewatTenggat())`.

863 test, 2453 assertions.
---
## fase 104: kolom yang menjawab pertanyaan lain

Commit `42a4d97`, `76bdb96`, `12b3440`.

### Dua angka di tanggal yang sama

Memeriksa data dummy untuk hal lain, dan menemukan ini: di 12 November
2026 ada **72 baris libur dengan `libur_nasional = true` dan 20 dengan
`false`** — tanggal yang sama, hari libur yang sama di `hari_liburs`.

Bukan bug. `PembuatJadwalRotasi` menulis `libur_nasional =
$karenaLiburNasional`, yang `false` kalau liburnya datang dari langkah
pola, bukan dari libur nasional. Itu persis arti yang dikunci fase 95:
kolomnya menjawab "baris ini jatuh KARENA libur nasional".

Masalahnya tiga tempat di panel TukarJadwal memakai kolom itu untuk
menjawab pertanyaan **lain**: "tanggal ini libur nasional?".

### Akibatnya: peringatan yang melewatkan 20 orang

`TukarJadwal::liburNasionalYangTerdampak()` mencari `libur_nasional =
true`. Untuk 20 orang itu, barisnya libur di tanggal merah tapi flag-nya
`false` — jadi kalau pengajuan tukar akan menyerap baris mereka, modal
approval **tidak memperingatkan admin** bahwa mereka kehilangan libur di
tanggal merah.

Peringatan itu ada justru karena keputusan RS: boleh pindah/tukar ke
libur nasional, tapi harus terlihat. Untuk seperlima kasus, tidak
terlihat.

Sumbernya pindah ke `hari_liburs` di ketiga tempat — sejalan dengan API
(fase 102) dan `TerapkanHariLibur` (fase 103). Kolomnya tidak berubah
artinya.

### Satu query, bukan seratus dua puluh

`tanggalJadwalMap()` sempat memanggil `namaLiburNasional()` per baris,
dua kali masing-masing. Untuk jendela empat bulan itu ratusan query.
Diganti peta sekali untuk seluruh jendela, pola yang sama dengan
`JadwalController::petaLiburNasional()` dan `GenerateJadwalRotasi`.

### Dan sesudahnya: nol pembaca

Setelah ketiganya pindah, diperiksa siapa yang masih membaca kolom itu.
Yang tersisa cuma penulis — dua generator, `TerapkanHariLibur`,
`approveAndSwap()`, command backfill — plus `$fillable`/`$casts` dan
sejumlah nama yang kebetulan mirip (`override_libur_nasional` di pola
rotasi, kunci stat di `RekapHarian`).

**Empat tempat menulis, nol membaca.** Bentuk yang sama dengan
`is_tahunan` yang dibuang dua hari sebelumnya, tapi bedanya penting:
`is_tahunan` tidak pernah punya pembaca. Kolom ini punya, lalu semuanya
pindah ke sumber yang lebih benar dalam tiga hari.

Yang hilang bukan kolomnya, melainkan pertanyaan yang dia jawab. Dan
pertanyaan itu tidak bisa dijawab `hari_liburs`: tabel itu tahu tanggal
mana yang libur nasional, tapi tidak tahu baris jadwal mana yang liburnya
datang dari pola rotasi.

Jadi dipertahankan dengan sadar. Kalau dihapus lalu ternyata dibutuhkan —
laporan yang membedakan alasan libur, misalnya — backfill-nya mustahil.

### Yang ikut tertutup

Item "arti `libur_nasional` ditulis berbeda di dua tempat" (generator
bulanan `false`, backfill `true`, untuk libur mingguan di tanggal merah)
sekarang tidak berakibat apa-apa. Tidak perlu diperbaiki selama tidak ada
pembaca.

### Cuti bersama, diverifikasi

Sekalian memastikan kebijakan RS yang tersebar di tiga tempat lewat
`scopeMeliburkan()`: 29 Des 2026 di data dummy punya 32 reguler + 91
piket, dan 30 libur yang semuanya rotasi di langkah libur siklusnya.
`RekapHarian` juga memakai scope yang sama di dua tempat. Dikunci satu
test, sepasang dengan test libur nasional yang sudah ada.

849 test, 2409 assertions.

---
## fase 103: alat untuk peringatan yang sudah lama ada

Commit `e065e68`.

### Peringatan yang menunjuk jalan buntu

`HariLiburForm` punya Placeholder yang menghitung berapa jadwal kerja
terdampak dan memperingatkan bahwa menyimpan hari libur tidak
mengubahnya. `HariLiburInfolist` punya seksi "Dampak ke Modul Lain"
dengan hitungan yang sama. Dua tempat, ditulis dengan sadar — keputusan
desainnya memang "admin diberi tahu, lalu membereskannya sendiri".

Keduanya menyuruh "jalankan ulang generator jadwal". Untuk karyawan
UMUM itu tidak melakukan apa-apa: `GenerateJadwalBulanan` tidak punya
`--overwrite-generate`, jadi semua baris yang sudah ada dilewati.
Terbukti 2 Des 2026 — admin menambah hari libur lalu menjalankan
generator: 992 dilewati, nol berubah.

Yang tersisa cuma mengubah baris satu per satu di menu Jadwal, untuk
semua karyawan umum di tanggal itu.

Pola yang berulang hari ini: pesan yang menunjuk ke jalan keluar yang
tidak ada. Sama dengan `afterApprove()` yang menunjuk menu Kuota Cuti
sebelum menunya mengenal semester (fase 101), dan legenda kalender yang
menjanjikan dua warna yang tidak pernah muncul (fase 102).

### Alatnya, bukan hook

Pilihan yang sempat dipertimbangkan: hook di `HariLibur::created` yang
menyinkronkan otomatis, mengikuti pola `Cuti::afterApprove()`.

Ditolak. Keputusan "admin yang memutuskan kapan" sudah diambil dan masuk
akal — menerapkan hari libur mengubah jadwal puluhan orang, dan itu bukan
efek samping yang pantas terjadi diam-diam saat menyimpan form. Yang
kurang alatnya, bukan otomatisasinya.

Dan hook penghapusan punya masalahnya sendiri: baris yang sudah jadi
libur kehilangan `shift_id`, jadi mengembalikannya berarti menghitung
ulang dari `KaryawanShift` atau pola rotasi — generate ulang satu
tanggal, bentuk yang berbeda dari penerapan.

### Empat golongan yang tidak disentuh

- **Sudah berjenis libur** — termasuk libur mingguan yang kebetulan jatuh
  di tanggal itu.
- **Cuti dan dinas yang sudah disetujui.** Ini yang hampir terlewat:
  barisnya bersumber `generate` karena disinkronkan
  `Cuti::afterApprove()`, jadi lolos saringan manual. Menimpanya
  menghapus cuti dari jadwal sementara `KuotaCuti.terpakai` sudah
  terlanjur dipotong — cutinya hilang, kuotanya tetap habis.
- **Karyawan yang polanya `berlaku_saat_libur_nasional = true`** — IGD
  dan ICU memang masuk di tanggal merah.
- **Baris `manual`** — hasil TukarJadwal yang sudah disetujui, atau input
  admin. Berlaku untuk karyawan umum juga: mode Pindah menghasilkan baris
  manual, jadi menimpanya membatalkan pemindahan yang sudah disetujui.

### Daftar nama hanya untuk yang perlu ditindaklanjuti

Versi pertama mendaftar nama untuk ketiga golongan yang dilewati.
Hasilnya di data nyata: 60 nama "tetap masuk" memenuhi layar dan
notifikasinya terpotong.

"Tetap masuk karena polanya" bukan anomali — itu perilaku normal unit
24 jam, dan tidak ada yang bisa dilakukan admin dengan daftar itu. Cukup
angkanya. Yang didaftar namanya hanya cuti/dinas dan manual, dua golongan
yang mungkin perlu diperiksa karena keduanya keputusan yang pernah
diambil seseorang. Dibatasi 15, mengikuti pola `daftarDitolak()` di bulk
action assignment.

### Catatan

Dua peringatan lama sekarang menunjuk ke tombol ini. Tapi admin baru tahu
perlu menekannya kalau membuka form atau halaman View — tidak ada penanda
di daftar Hari Libur bahwa suatu tanggal masih punya jadwal terdampak.
Dicatat di `todo.md`.

Delapan test untuk `TerapkanHariLibur`. 842 test, 2396 assertions.

---
## fase 102: kalender menampilkan apa yang benar-benar terjadi

Commit `7a89d11`, `38bffd7`. Sisi FE di repo frontend (`03b1a9c`,
`f635655`).

### Dua entri legenda yang tidak pernah berfungsi

`/api/jadwal/saya` menyaring `whereNotIn('jenis', [CUTI, DINAS])`.
Docblock-nya menyebut alasannya: "sumber picker jadwal_id di form Tukar
Jadwal". Benar untuk pemakai itu — cuti yang sudah disetujui tidak bisa
ditukar.

Lalu JadwalScreen memakai endpoint yang sama, dan ikut kehilangan
keduanya. Karyawan tidak bisa melihat cutinya sendiri di kalender,
padahal itu tempat paling wajar untuk melihatnya. Dan dua dari lima entri
legenda ("Cuti", "Dinas") tidak pernah bisa muncul sejak awal.

Terlihat 1 Des 2026 saat menguji hal lain: cuti approved tanggal 10
tampil sebagai tanggal kosong tanpa titik sama sekali, tidak terbedakan
dari hari di luar bulan.

**Endpoint yang melayani dua kebutuhan akan melayani salah satunya dengan
buruk.** Pola yang sama dengan `Artisan::output()` yang melayani terminal
dan panel sekaligus (fase 97).

Filternya dicabut; aturan "apa yang bisa ditukar" pindah ke
`TukarJadwalFormScreen._asalValidPredicate()`, tempat aturan TukarJadwal
memang berada. `rekan()` TIDAK ikut dicabut — di sana tidak ada kebutuhan
kedua, dan test yang mengunci filternya sekarang jadi penjaga bahwa
pencabutan ini tidak merembet.

### Satu field, bukan dua yang artinya beda tipis

Kolom `jadwals.libur_nasional` menandai BARIS LIBUR (fase 95). Karyawan
IGD/ICU yang polanya `berlaku_saat_libur_nasional = true` masuk kerja di
tanggal merah, dan baris `piket` mereka bernilai `false` — benar menurut
arti kolomnya, tapi berarti **tidak ada yang memberi tahu mereka bahwa
mereka masuk di hari libur**. Informasi yang biasanya berhubungan dengan
kompensasi.

Jalan yang jelas adalah menambah field kedua. Tapi itu menghasilkan dua
nama bersebelahan di response yang sama — `libur_nasional` dan sesuatu
seperti `tanggal_libur_nasional` — yang artinya beda tipis dan mudah
tertukar. Persis jenis kebingungan yang baru dibersihkan dua hari
sebelumnya saat `is_tahunan` dibuang (fase 100), dan di sana biayanya
sudah jauh lebih besar karena telanjur dipakai berbulan-bulan.

Jadi diganti, bukan ditambah. Satu field `tanggal_libur_nasional`
menjawab "TANGGAL ini libur nasional?", dan FE menurunkan dua keadaan
darinya:

- `liburNasionalSaya` = tanggalnya libur nasional DAN barisnya libur
- `masukDiTanggalMerah` = tanggalnya libur nasional DAN barisnya bukan

Ternyata lebih murah dari menambah: `format()` berhenti membaca kolomnya
dan cukup membaca peta `hari_liburs` yang sudah dimuat untuk nama
liburnya.

**Kolom `jadwals.libur_nasional` TIDAK berubah artinya.** Generator,
backfill, dan test fase 95 tetap seperti sebelumnya. Yang berubah hanya
bentuk response.

### Satu perubahan perilaku yang disengaja

Sumber `tanggal_libur_nasional` adalah `hari_liburs`, bukan kolom
`jadwals`. Kalau admin menghapus baris hari libur sesudah jadwal
digenerate, dulu response tetap bilang `libur_nasional = true` dengan
`nama_libur = null`; sekarang bilang `false`.

Lebih benar — `hari_liburs` memang otoritatif, dan itu alasan yang sama
yang dipakai `BackfillLiburNasionalJadwal` (fase 95) saat memilih sumber.

### Sisi FE

Cincin oranye di kalender sekarang menandai TANGGALNYA, jadi muncul untuk
kedua keadaan. Yang membedakan warna titik di dalamnya — abu-abu untuk
libur, hijau tua untuk piket — dan teks di kartu detail.

Cincin dipilih alih-alih warna keenam karena warna dipetakan dari `jenis`
dan legenda mengikuti daftar yang sama: warna baru berarti
`_jenisDisplay()` harus menerima sesuatu yang bukan jenis.

### Catatan

Endpoint ini punya test sejak lama, tapi `libur_nasional` di response
tidak pernah dikunci satu pun — penggantiannya lolos tanpa ada yang
merah. Dua test baru menutupnya, termasuk kasus piket di tanggal merah
yang jadi inti fase ini.

834 test, 2372 assertions. Daftar "Belum dibuat" di `todo-fr.md` kosong
untuk pertama kalinya.

---
## fase 101: jalan untuk memberikan kuota cuti

Commit `3304d89`, `0f37082`, `4180585`, plus perbaikan form `7e40834`.

### Menu Kuota Cuti tidak mengenal semester

Fase 100 mencabut fallback, dan pesan error `afterApprove()` menunjuk ke
menu Kuota Cuti sebagai jalan keluar untuk kasus khusus. Diperiksa 1 Des:
menunya tidak bisa melakukannya.

Form tidak punya field `semester` sama sekali, jadi baris buatan admin
selalu bersemester 0. Untuk Cuti Tahunan yang semesteran, `semesterDari()`
mengembalikan 1 atau 2 — baris itu tidak akan pernah ditemukan. Admin
memberi kuota, approve tetap ditolak, tanpa petunjuk kenapa. Pesan error
itu berbohong sejak ditulis.

Rule uniknya juga memeriksa `(karyawan, jenis, tahun)` tanpa semester,
padahal unique-nya menyertakan semester. Akibatnya admin tidak bisa
membuat baris semester 2 begitu semester 1 ada, dan pesannya menyuruh
"edit data yang sudah ada" — padahal itu baris periode lain.

Dan tabel menampilkan dua baris itu identik: nama, jenis, tahun, angka.

### Semester 0 bukan pilihan

Field-nya Select dengan dua opsi (1 dan 2), disembunyikan untuk jenis
tahunan dengan nilai dipaksa 0. Sentinel internal tidak ditampilkan
sebagai pilihan: memperlihatkannya mengundang salah pilih, dan salah
pilih di sini menghasilkan baris yatim yang gagalnya diam-diam —
persis masalah yang sedang diperbaiki.

### Tombol ditaruh di halaman Kuota Cuti, bukan Generate Jadwal

Generate Jadwal jadi halaman tersendiri karena dua generator berbeda
dengan form masing-masing. Di sini cuma satu, dan tempat paling masuk
akal untuk menekannya adalah tempat admin melihat hasilnya: admin yang
menekan tombol langsung melihat baris yang terbentuk beserta semesternya,
di tabel yang sama. Kalau di halaman terpisah, dia harus pindah menu
untuk memastikan.

Command `cuti:beri-kuota` tetap ada untuk terminal, pembungkus tipis di
atas `PemberiKuotaCuti` — pola fase 97.

### Judul notifikasi menyebut hasilnya

"Tidak ada baris kuota baru untuk 2027" kalau nol, bukan "selesai
diproses". Memakai pelajaran fase 97: notifikasi hijau berjudul netral
membuat admin mengira ada yang terjadi padahal tidak.

Diverifikasi di panel, dua kali jalan: pertama 156 baris (914 hari —
pro-rata untuk yang baru berhak di tengah semester), kedua nol dibuat dan
156 sudah ada.

### Dua kesalahan kecil yang terungkap

`TextColumn::make('tahun')->numeric()` menampilkan "2.027" dengan pemisah
ribuan. Tahun bukan besaran yang dihitung. Cacat ini sudah ada sebelum
fase ini, cuma baru terlihat setelah kolomnya jadi ramai.

Dan command-nya sempat tersimpan di `tests/Feature/Commands/`, jadi
Laravel tidak pernah mendaftarkannya — `php artisan cuti:beri-kuota`
tidak ada sama sekali. Tombol di panel tetap jalan karena memanggil
`PemberiKuotaCuti` langsung, jadi tidak ada gejala apa pun. Ditangkap
test yang menjalankan command-nya lewat `Artisan::call()`.

### Bom waktu yang meledak tepat waktu

Satu test di `TukarJadwalResourceTest` merah pada 1 Des tanpa ada
perubahan kode: tanggalnya hardcode Oktober 2026, sementara
`tanggalJadwalMap()` memakai jendela relatif (-1/+3 bulan dari hari ini).
Begitu bulan bergeser, Oktober keluar dari jendela.

Pola yang sudah dicatat di `CutiControllerTest` dengan rujukan fase 14 dan
23, tapi belum diterapkan di file ini. Dua test diberi `travelTo`.

### Prasyarat deploy naik jadi empat

Tanpa langkah pemberian kuota, tidak ada cuti tahunan yang bisa disetujui.
Dan berbeda dari langkah 2 dan 3, langkah ini belum punya penanda "siapa
yang tertinggal" — yang ketahuan cuma saat approve ditolak. Dicatat apa
adanya di `todo.md`.

830 test, 2362 assertions. Tidak ada lagi item yang berukuran satu sesi
sendiri.

---
## fase 100: cuti tahunan berbasis masa kerja

Commit `e76717f`, `4cff80d`, `1ff1ce6`, `d6232dd`. Mekanismenya selesai;
jalan untuk menjalankannya belum (lihat Terbuka).

### Tiga klaim catatan yang keliru, lagi

**"Fallback memberi 12 hari penuh."** Seeder sudah lama diubah: Cuti
Tahunan `periode_kuota = 'semesteran'` dengan `default_kuota = 6`. Jadi
fallback-nya 6 per semester, bukan 12 setahun. Masih salah menurut aturan
RS, tapi salahnya lebih kecil — dan migrasi konfigurasi yang sempat
direncanakan tidak perlu.

**"Perlu kolom penanda jenis cuti berbasis masa kerja."** Tidak perlu.
Blok kuota di `ajukan()` dan `afterApprove()` dua-duanya dibungkus
`if (potong_kuota)`, dan hanya Cuti Tahunan yang bernilai true. Sakit,
melahirkan, dan menikah tidak pernah masuk jalur itu.

**"`is_tahunan` kandidat alami untuk penanda itu."** Kolomnya ternyata
mati — 16 kemunculan di repo, semuanya penulisan atau tampilan. Dan
isinya berbohong: Cuti Tahunan `is_tahunan = true` sementara
`periode_kuota = 'semesteran'`, dengan helper text yang menjanjikan
"kuota di-reset tiap tahun". Sementara `periode_kuota` yang
benar-benar menentukan perilaku tidak muncul di panel sama sekali.

Admin memegang tuas yang tidak tersambung, dan tidak punya kendali atas
yang tersambung. Dibuang, diganti Select `periode_kuota` yang di-disable
begitu ada baris kuota — mengubahnya membuat baris lama yatim.

### Satu keputusan RS yang ternyata tidak butuh kode

"Sisa semester 1 hangus." Baris `kuota_cutis` sudah di-key per
`(tahun, semester)` dan tidak ada satu pun tempat yang membaca sisa
periode sebelumnya. Jadi hangus sudah menjadi perilaku bawaan — yang
perlu dilakukan justru TIDAK menambahkan carry-over.

Begitu juga "kontrak/magang diabaikan": generator tidak menyaring
`status_pegawai`, satu cabang lebih sedikit.

### PemberiKuotaCuti

Berhak mulai bulan yang sama setahun sesudah bergabung (tanggalnya
diabaikan: masuk 15 Maret dan 1 Maret sama-sama berhak 1 Maret). Kuota
satu periode = jumlah bulan periode itu yang berada pada atau sesudah
bulan berhak, dibatasi `default_kuota`.

Periode yang nol TIDAK dibuat barisnya, bukan dibuat berisi nol. Bedanya
jadi dasar pesan ke karyawan: baris berkuota 0 berarti "berhak tapi
habis", ketiadaan baris berarti "belum berhak".

Idempoten, dan tidak pernah menimpa baris yang sudah ada — admin boleh
menaikkan kuota untuk kasus khusus, dan menjalankan ulang generator tidak
boleh membatalkan keputusannya.

Dua puluh test, termasuk batas persis di pergantian semester: masuk Juni
dapat 1 hari di semester 1, masuk Juli dapat 0.

### Fallback ada di TIGA tempat, bukan satu

Catatan todo cuma menyebut `CutiController::ajukan()`.

`CutiController::kuota()` juga: karyawan yang belum berhak MELIHAT kuota
penuh di aplikasi, lalu ditolak saat mengajukan. Field `belum_berhak`
ditambahkan supaya FE bisa membedakan 0-karena-habis dari
0-karena-belum-berhak.

Dan yang paling serius, tidak ada di catatan mana pun:
`Cuti::afterApprove()` memanggil `pastikanUntuk()` yang membuat baris
berkuota `default_kuota` penuh kalau belum ada — lalu pengecekan
`terpakai + jumlah_hari > kuota` membandingkan terhadap kuota yang baru
dibuatnya sendiri. Approve untuk karyawan yang belum berhak selalu lolos.
Admin mengira sistem menolak, padahal menyetujui. Di jalur approve, dan
tidak terlihat dari mana pun.

`firstOrFail()` jadi `first()`: ketiadaan baris sekarang keadaan wajar
yang perlu dijelaskan, bukan `ModelNotFoundException` yang jadi 500.

### Dua puluh dua test menyesuaikan diri

Semuanya fixture yang mengandalkan fallback lama — tidak satu pun
menyingkap bug. Dua test dibalik artinya karena memang menguji kebijakan
fase 22 yang dicabut; `KuotaCutiTanpaRowTest` sekarang tidak cocok lagi
namanya.

Satu pelajaran soal cara kerja: perbaikan ditempel ke `beforeEach` dan
membuat 16 test merah sekaligus karena variabel yang dipakai baru lahir
di dalam tiap test. Setelah itu dikerjakan per file, selesai satu baru
lanjut — dan sisanya lurus.

### Terbuka

Generator belum bisa dijalankan dari mana pun, jadi SEKARANG tidak ada
cuti tahunan yang bisa disetujui sama sekali. Command + halaman panel,
dan form admin Kuota Cuti, dicatat di `todo.md`.

823 test, 2336 assertions.

---
## fase 99: verifikasi panel, dan bug yang cuma terlihat dari sana

Commit `4e7e697`, plus tiga test penutup fase 97.

### Modal import tidak pernah muncul

`actionKonfirmasiImport()` diberi `->hidden(true)` dengan alasan yang
masuk akal: action itu tidak pernah diklik, cuma di-mount lewat
`replaceMountedAction()`. Ternyata Filament menolak merender modal milik
action yang tersembunyi. Jadi langkah 1 selesai, modalnya tertutup, dan
tidak ada apa pun yang menggantikannya.

Tanpa error. Tanpa jejak di laravel.log. Alur import dua langkah rusak
total di panel, dan 797 test hijau.

`hidden()` sekarang diikat ke `berkasImport`: null saat halaman dimuat
biasa, terisi persis saat langkah 1 selesai.

### Semua yang lain terbukti benar

Generate Jadwal: baris baru terpisah (masalah inti fase 97), `HtmlString`
dirender sebagai HTML, angka rotasi terpisah dibuat/diperbarui, daftar
nama anomali muncul lengkap dengan kalimat tindak lanjutnya, dan jalan
kedua untuk bulan yang sama memberi nol di semua angka buat — idempoten.

Bulk action: pratinjau terisi di kedua modal, artinya injection
`$livewire` ke closure `Text::make` memang bekerja. Dan tetap akurat
setelah filter tabel diterapkan — tiga yang dicentang, bukan 40 yang
terlihat.

### Pola ketiga berturut-turut

Tiga hal dalam satu sesi lolos dari test karena menyangkut modal Filament:
`callAction()` menolak action tersembunyi, `callMountedAction()` menolak
diam-diam, dan body modal tidak pernah masuk ke `->html()` sehingga
`assertSee()` tidak menemukan apa pun.

Yang ketiga ternyata bukan sekadar batasan alat uji — dua yang pertama
menyembunyikan bug produksi sungguhan.

**Aturan praktis keempat:** apa pun yang bergantung pada modal Filament —
visibilitas, render, perpindahan state antar langkah — tidak bisa
dipercaya sampai dibuka di panel. Bukan kelalaian test; alat ujinya memang
tidak sampai ke sana.

### Penutup fase 97

Tiga test menyusul untuk perilaku yang sebelumnya tidak dikunci apa pun:
pemisahan `dibuat`/`diperbarui` saat `--overwrite-generate`, `dilewati`
saat tanpa flag itu, dan `karyawanRotasiSalahAssign` yang berisi model.
Ketiganya memanggil `App\Support` langsung — yang baru mungkin setelah
generatornya diekstrak.

800 test, 2278 assertions.

---
## fase 98: test dua modal Filament, dan satu lubang yang ditemukan

Commit `7775a97` (bulk action), `6a0fa52` (import).

### Berkas hilang saat commit: halaman error 500

Langkah 2 import hanya menangkap `SheetNotFoundException`. Kalau path-nya
masih tersimpan di properti Livewire tapi berkasnya sudah tidak ada di
disk, maatwebsite melempar `FileNotFoundException` dari
`TemporaryFile.php` — dan admin dapat halaman error.

Jalurnya nyata, bukan karangan: `$berkasImport` bertahan lintas request,
sementara `bersihkanBerkasLama()` menghapus apa pun di folder itu yang
lebih tua dari sehari. Admin yang membuka pratinjau, meninggalkannya
semalam, lalu kembali dan menekan Impor — berkasnya sudah dibersihkan
oleh import admin lain. Penjaga `berkasImport === null` tidak menolong:
nilainya tidak pernah jadi null dengan sendirinya.

### hidden(true) membuat action tidak terjangkau alat uji

`konfirmasiImportKaryawan` sengaja `hidden(true)` — di-mount lewat
`replaceMountedAction()`, tidak pernah diklik. Konsekuensi yang tidak
pernah diperhitungkan: `callAction()` menolaknya terang-terangan, dan
`callMountedAction()` menolaknya DIAM-DIAM. Body-nya tidak pernah
berjalan, tanpa pesan apa pun.

Isi langkah 2 dipisah ke method publik `jalankanImport()`, action-nya
jadi pemanggil satu baris. Pola yang sama dengan fase 97: logika di satu
tempat, pembungkus tipis di atasnya.

### Pratinjau kedua modal tidak bisa diuji sama sekali

Dua probe membuktikan harness Livewire tidak merender body modal setelah
`mountTableBulkAction()`: kontainer `wire:partial="action-modals"` keluar
kosong di `->html()`, bahkan untuk label statis seperti "Berlaku mulai".
Jadi `assertSee()` tidak akan menemukan isi modal apa pun.

Akibatnya injection `$livewire` ke closure `Text::make` — yang dipakai
pratinjau membaca `getSelectedTableRecords()` — tidak tersentuh test mana
pun. Masuk ke item verifikasi manual di `todo.md`, digabung dengan
verifikasi panel Generate Jadwal.

### Pola bug ketiga di test-nya sendiri: hijau palsu

Test berkas-hilang LULUS sebelum perbaikan apa pun dibuat. Bukan karena
ditangani, melainkan karena body-nya tidak pernah berjalan — dan
satu-satunya assertion-nya `Karyawan::count()` nol, yang benar di kedua
keadaan.

Yang membongkarnya: assertion ke EFEK SAMPING, bukan cuma ke hasil.
`berkasImport` harus jadi null setelah ditangani; kalau tetap berisi
path, berarti tidak ada yang berjalan.

Keluarga yang sama dengan aturan `assertStatus(422)` (fase 26): test
hijau karena alasan yang salah. Ditambahkan ke QUICK_CONTEXT sebagai pola
ketiga.

797 test, 2268 assertions.

---
## fase 97: ekstrak generator jadwal dari command

Commit `2eb1f8b` (ekstraksi), `3a5d858` (panel).

### Tiga masalah yang dicatat, satu yang nyata

Todo menyebut tiga sisa kebocoran. Dibuka sumbernya 30 Nov: prefix
`[DRY-RUN]` tidak mungkin bocor ke panel. Prefix itu lahir dari
`($dryRun ? '[DRY-RUN] ' : '')`, dan kedua action di `GenerateJadwal`
memanggil `Artisan::call()` tanpa `--dry-run`. `GenerateJadwalRotasi`
bahkan tidak punya opsi itu sama sekali.

Yang nyata tinggal satu: baris baru hilang di `Notification::body()`,
sehingga lima kalimat statistik menyambung jadi satu paragraf. Klaim
ketiga dalam dua sesi yang terbantah saat sumbernya dibuka.

Itu mengubah alasan mengerjakannya. Bukan "memperbaiki tiga kebocoran",
melainkan satu masalah tampilan kecil plus perbaikan struktural yang
nilainya ada di tempat lain: anomali yang bisa ditindaklanjuti, dan
generator yang bisa dites tanpa `Artisan::call()`.

### Angka sebagai data, bukan kalimat

`HasilGenerateJadwal` membawa stat, daftar karyawan anomali (sebagai
MODEL, bukan string peringatan), dan flag `tidakAdaAssignment`. Command
merakit teks terminal darinya; panel merakit kalimatnya sendiri. Pola
`PerencanaAssignment` (fase 83): satu kelas dipakai dua pemanggil supaya
keduanya tidak bisa berbeda pendapat.

Dikerjakan dua commit: ekstraksi murni dulu, panel menyusul. Enam belas
test generator yang ada semuanya lewat `Artisan::call()`, jadi mereka
menguji seluruh rantai — jaring yang tepat untuk membuktikan ekstraksi
tidak mengubah apa pun. Hijau tanpa satu test pun disentuh.

### Dua perubahan perilaku

**Angka rotasi dipisah.** `updateOrCreate()` dipakai, tapi `$dibuat++`
tidak membedakan baris baru dari baris yang ditimpa. Tanpa
`--overwrite-generate` keduanya identik, jadi tidak pernah salah dari
panel. Dengan flag itu, "Jadwal dibuat/diupdate: 310" bisa berarti 310
baris ditimpa — arti yang jauh berbeda bagi yang membacanya.

**Rotasi tanpa assignment naik jadi warning.** Sebelumnya `warn()` itu
masuk ke body notifikasi SUKSES, jadi admin melihat judul hijau "selesai
diproses" padahal tidak ada satu baris pun dibuat. Ini kegagalan yang
tidak kelihatan dari panel — kelas yang sama dengan fase 91.

Stat `skip_libur_mingguan` dihapus: tidak pernah dinaikkan dan tidak
pernah dicetak sejak ditulis.

### Terbuka

Panel belum dilihat langsung, dan test yang ada tidak menyentuhnya sama
sekali. Plus dua test untuk perilaku baru. Dicatat di `todo.md`.

783 test, 2224 assertions — tidak bertambah, karena fase ini belum
menambah test sendiri.

---
## fase 96 lanjutan: visibilitas, kontrak API, dan dua klaim yang keliru

Commit `6f1c527`, `8af195a`, `2f17161`, `0c77f69`.

### Label kalender yang hampir mematikan fiturnya sendiri

Rencana langkah 2 sederhana: ganti label `'Libur'` jadi `'Libur Nasional'`
di `TukarJadwalForm::tanggalJadwalMap()`, satu sumber kebenaran, selesai.

Memeriksa pemakaiannya membalik itu. `label` bukan cuma ditampilkan — tiga
tempat memakainya sebagai LOGIKA (`$info['label'] === 'Libur'`), termasuk
`disabledDates` kalender mode Pindah. Mengganti string-nya membuat ketiganya
diam-diam `false` untuk baris libur nasional, dan akibatnya tepat kebalikan
dari keputusan RS: tanggal libur nasional berhenti bisa dipilih sebagai
tujuan, tanpa error apa pun.

Kelas kegagalan yang sama dengan yang dihindari fase 95 saat menolak memecah
`jenis`. Logikanya dipindah ke flag `'libur'` eksplisit, `label` dikembalikan
ke urusan tampilan, dan satu test mengunci supaya orang berikutnya yang
merapikan string itu tidak mematikannya lagi.

### Peringatan di modal, bukan badge di tabel

Rencana awal menaruh badge di kolom tabel. Dibatalkan: dua query per baris
× 25 baris, untuk informasi yang tetap muncul di modal konfirmasi tepat
sebelum tombol Setujui ditekan. Dipindah ke halaman View — satu record, tanpa
N+1, sekalian menutup celah "test tabel tidak meng-cover halaman View".

`ViewTukarJadwal` diperiksa karena diduga punya tombol approve sendiri yang
deskripsinya akan tertinggal. Ternyata tidak ada — cuma Kembali dan Edit.
Dugaan meleset, tapi memeriksanya tetap benar: kalau ada, bug itu tidak akan
terlihat dari test mana pun.

`liburNasionalYangTerdampak()` sengaja alat bantu lihat, BUKAN validasi.
Dihitung dari keadaan DB saat halaman dimuat, jadi bisa basi saat tombol
ditekan; yang menjaga kebenaran tetap `approveAndSwap()` di dalam transaksi.

### Kontrak API: nama libur ikut dikirim

Kekhawatiran N+1 ditarik setelah membaca kedua endpoint. `/api/jadwal/saya`
dan `/api/jadwal/rekan` sudah tersekat ke satu instansi, jadi nama libur bisa
diambil satu query per request — pola `$hariLiburPerInstansi` yang sudah
dipakai `GenerateJadwalRotasi`.

Status `libur_nasional` tetap dibaca dari kolomnya, BUKAN dari peta tanggal.
Membacanya dari peta berarti menjawab "tanggal ini libur nasional?", yang akan
menandai rotasi `berlaku_saat_libur_nasional` juga — justru perbedaan yang
seharusnya dijaga fase 95.

`formatTukarJadwal()` sengaja tidak disentuh: pengaju di layar riwayat sudah
tidak sedang memilih tanggal, jadi field itu tidak akan ada pembacanya.

### Dua klaim catatan sendiri yang keliru

**"Dikunci test tersendiri" (fase 95) tidak benar.** Perbedaan baris `piket`
di tanggal libur nasional tetap `false` tidak dijaga apa pun. Sembilan test
generator rotasi dan tujuh test generator bulanan hanya meng-assert `jenis`
dan `shift_id`; kolomnya tidak pernah disentuh satu pun. Ditutup dengan lima
assertion yang menempel ke test yang sudah ada.

Bedanya dari pola 27 Nov: ini bukan catatan lama yang basi, melainkan klaim
yang ditulis di hari yang sama dengan kodenya, sambil mengira sudah
dikerjakan.

**Aturan praktis ketiga:** klaim "sudah dikunci test" di CHANGELOG dicocokkan
ke file test-nya sebelum ditulis, bukan diingat dari niat.

### Terbuka

Generator bulanan dan command backfill memberi nilai berbeda untuk baris
libur mingguan yang jatuh di tanggal libur nasional. Dicatat di `todo.md`,
belum merugikan karena belum ada pembaca kolomnya.

783 test, 2224 assertions.

## fase 96: jejak libur nasional di TukarJadwal

Commit `41ff505`. Langkah 1 dari 4 (visibilitas, kontrak API, dan test
menyusul).

### Kolom fase 95 tidak pernah sampai ke approveAndSwap()

`approveAndSwap()` ditulis jauh sebelum kolom `libur_nasional` ada, dan
tidak ikut diperbarui saat kolomnya ditambahkan. Akibatnya berbeda di
dua cabangnya.

**Pindah-sendiri** menukar isi dua baris, tapi tidak menyentuh kolom
baru. Baris libur nasional di tanggal tujuan berubah jadi
`reguler`/`piket` sementara flag-nya tetap `true` — baris non-libur yang
mengaku libur nasional, persis kebalikan dari arti yang dikunci fase 95.
Sudah terjadi sejak kolomnya lahir, cuma belum pernah dieksekusi di data
nyata.

**Tukar dua-orang** menghapus baris libur yang diserap, jadi tidak ada
baris yang bisa diberi flag sama sekali.

### Dua cabang memang tidak bisa disamakan

Pertanyaan todo "haruskah kedua cabang disamakan?" dijawab: tidak, dan
alasannya struktural, bukan selera.

Pindah-sendiri = satu karyawan, dua tanggal → yang bertukar ISI baris,
jumlah barisnya tetap. Tukar = dua karyawan, tanggal terpaku → yang
bertukar KEPEMILIKAN, sehingga baris libur existing dan jadwal
pasangannya sama-sama menuju slot `(karyawan_id, tanggal)` yang sama.
`Unique(karyawan_id, tanggal)` cuma mengizinkan satu bertahan.

"Timpa" di cabang tukar berarti menyalin isi `$jadwalB` ke baris libur
lalu menghapus `$jadwalB` — yang memutus `tukar_jadwals.jadwal_tujuan_id`
dan mengorbankan histori pengajuan demi menyelamatkan baris jadwal.
Pertukaran yang jelas merugikan. Alasan ini sekarang jadi komentar di
kode supaya tidak ditanyakan ulang.

### Yang dipilih: timpa di satu cabang, serap + jejak di cabang lain

Pindah-sendiri: kedua baris disetel `libur_nasional => false` eksplisit.
Baris libur yang lahir dari swap ada KARENA swap, bukan karena hari
liburnya.

Tukar: jejaknya dititipkan ke baris yang bertahan di slot yang sama,
lewat `keterangan`, dibaca sebelum `delete()`. Append dengan pemisah
` | `, bukan menimpa — keterangan generator tetap berguna melacak asal
baris.

Taruhannya memang lebih rendah dari dugaan awal: tanggalnya tetap ada di
`hari_liburs`, karena kolom fase 95 menandai baris, bukan tanggal. Yang
hilang cuma jejak naratif di baris jadwal.

### Nama libur dari hari_liburs, bukan keterangan

`GenerateJadwalRotasi` tidak menulis `keterangan` sama sekali, dan
`GenerateJadwalBulanan` cuma menulis kalimat generik tanpa nama
liburnya. Sumber yang sama dipakai `jadwal:backfill-libur-nasional`,
dengan alasan yang sama.

### Terbuka

776 test tetap hijau, dan tidak ada satu pun yang menyentuh perilaku
baru ini — tidak ada test lama yang meng-assert `keterangan` baris hasil
swap. Dikunci di langkah 4.

## fase 95: kolom libur_nasional untuk membedakan dua jenis libur

Commit `d01b862`, dokumen di `5f45769`.

### Satu kata untuk dua hal

Baris `jadwals` dengan `jenis='libur'` bisa berarti libur mingguan
(pola rotasi, atau hari bukan-kerja shift) atau libur nasional. Kode
tidak punya cara membedakannya: satu-satunya petunjuk adalah string
`keterangan`, yang cuma ada di baris hasil generator, plus tabel
`hari_liburs` yang tidak pernah dicek siapa pun selain generator itu
sendiri.

### Kolom boolean, bukan memecah `jenis`

Memecah jadi `libur_mingguan`/`libur_nasional` terlihat lebih bersih,
tapi berbahaya: puluhan tempat membandingkan `jenis === JENIS_LIBUR`,
dan semuanya akan diam-diam jadi `false` untuk kedua nilai baru. Baris
libur berhenti dikenali sebagai libur di `AbsensiController`, di
`shiftYangDiharapkanPada()`, di rekap. Gagal diam-diam — kelas yang
sama dengan masalah yang sedang diperbaiki.

Dengan kolom boolean, semua pengecekan lama tetap benar, dan nilainya
sudah diketahui generator saat baris dibuat, jadi tidak ada join ke
`hari_liburs` di mana pun.

### Yang ditandai adalah BARIS, bukan TANGGAL

Karyawan rotasi dengan `PolaRotasi.berlaku_saat_libur_nasional = true`
tetap bekerja di hari libur nasional — barisnya `piket`, bukan `libur`,
jadi kolomnya `false`. Kolom ini menjawab "baris libur ini jatuh karena
libur nasional?", bukan "tanggal ini libur nasional?".

Perbedaan halus yang gampang terbalik saat kode ini disentuh lagi, jadi
dikunci test tersendiri.

### Satu poin catatan lama ternyata sudah tidak berlaku

Todo (9 Nov) menyatakan akhir pekan karyawan umum tidak punya baris
`jadwals` sama sekali, sehingga asimetris dengan rotasi. Dibaca ke
source 27 Nov: `GenerateJadwalBulanan` SUDAH membuat baris `libur`
eksplisit untuk hari bukan-kerja, dengan komentar yang menyebut "opsi A
dari todo.md". Keputusan itu sudah diambil dan dikerjakan, cuma
catatannya tidak ikut diperbarui.

Asimetri umum-vs-rotasi karena itu sudah hilang sebelum fase ini, dan
pekerjaannya jadi lebih kecil dari yang diperkirakan.

### Backfill lewat command, bukan migration

Logika di dalam migration jadi misteri setahun kemudian. Sumbernya
`hari_liburs`, bukan string `keterangan`: otoritatif, dan ikut
menangkap baris libur yang dibuat admin manual. Idempoten — hanya
menyentuh baris yang masih `false`.

Konsekuensi yang disengaja: baris libur MINGGUAN yang kebetulan jatuh
di tanggal libur nasional ikut ditandai. Itu benar, hari itu memang
libur nasional juga.

### TukarJadwal sengaja tidak disentuh

Di `approveAndSwap()` cabang tukar dua-orang, baris libur yang
"diserap" benar-benar `delete()`. Kalau itu libur nasional, catatannya
lenyap dari `jadwals` sama sekali — kolom ini tidak menolong karena
barisnya sudah tidak ada.

Dan dua cabang memperlakukannya berbeda: pindah-sendiri MENUKAR baris
libur (simetris, reversibel), tukar dua-orang MENGHAPUS. Belum pernah
diputuskan apakah itu disengaja.

Perlu keputusan serap-vs-timpa, bukan tempelan. Sesi sendiri.

### Ikut diperbaiki

Keterangan generator bulanan berbunyi "libur nasional/cuti bersama",
padahal scope `meliburkan()` justru mengecualikan cuti bersama — baris
itu tidak akan pernah lahir untuk cuti bersama. Teks usang dari sebelum
keputusan itu.

### Test

6 test backfill + 4 test generator. Yang paling berharga: *"karyawan
rotasi yang tetap bekerja saat libur nasional TIDAK ditandai"* (mengunci
perbedaan baris-vs-tanggal) dan *"tidak menandai baris karyawan dari
instansi lain"* (filter instansi mudah terlupa, akibatnya baru terlihat
kalau ada lebih dari satu instansi).

766 → 776 (2171 → 2192).

## fase 94: kolom Telat Kembali di Rekap Bulanan

Commit `968ef20`.

### Dua kolom yang dibuat sebelum konsekuensinya diputuskan

`jam_kembali_rencana` dan `jam_kembali_aktual` dipisah 24 Nov walau
belum ada yang tahu apa artinya kalau aktual lewat dari rencana. Todo
mencatat: kalau beberapa bulan tidak terpakai, pertimbangkan
menggabungkan balik jadi satu kolom.

Diputuskan 27 Nov: admin bisa melihat, tanpa toleransi, dalam bentuk
hitungan berapa kali per karyawan. Jadi pemisahannya terbukti benar dan
usul penggabungan gugur.

### Rekap Bulanan, bukan Rekap Pelanggaran

Bentuk "berapa kali per karyawan, diurutkan dari yang terbanyak"
sebenarnya persis Rekap Pelanggaran. Tapi halaman itu cuma memuat
karyawan yang punya alpha atau terlambat — orang yang sering telat
kembali tapi absensinya bersih tidak akan muncul sama sekali.

Memperbaikinya berarti mengubah struktur `agregasi()`, yang dipakai
bersama oleh halaman, Excel, dan PDF: enam keluaran dari satu query
yang sudah terbukti. Rekap Bulanan sudah memuat semua karyawan, jadi
masalahnya tidak ada.

### Lebih murah dari perkiraan

Dugaan awal: butuh join ke `izins`, mahal. Ternyata `agregasi()` sudah
menyentuh tabel itu — `$rekapIzin` menghitung izin approved per
karyawan dengan pola yang sama persis. Molor cuma query kedua dengan
bentuk identik, tanpa join dan tanpa perubahan struktur.

### Dua detail yang menentukan artinya

`whereColumn(..., '>', ...)`, bukan `'>='`: kembali tepat di jam
rencana bukan pelanggaran. Perbedaan satu karakter yang mengubah arti
"tanpa toleransi", dan itu test yang paling berharga di sini.

`whereNotNull('jam_kembali_aktual')` eksplisit walau MySQL sudah
mengeluarkan baris null dari perbandingan. Hasilnya sama, tapi tanpa
baris itu kebenarannya bergantung pada perilaku null SQL, bukan pada
sesuatu yang disengaja.

### Penamaan

Kunci array tetap `'molor'` mengikuti catatan todo — bahasa internal.
Label yang dilihat admin "Telat Kembali" di ketiga keluaran, karena itu
istilah yang dipakai pihak RS sendiri saat menjawab.

### Ikut diperbaiki

`colspan` baris kosong di view Filament tertulis 11 padahal kolomnya
12. Salah sejak sebelum ini, baru terlihat saat menambah kolom ketiga
belas.

762 → 766 (2167 → 2171).

## fase 93: dua asumsi di import yang baru terlihat dari sisi admin

Commit `6b34c4e`, `ad4527a`, `b7be0e3`, `dda3791`.

### Sheet dipilih dari urutannya, bukan namanya

Importer memproses sheet pertama, dan yang menahan pemanggilan kedua
cuma penanda `$sudahDiproses` — yang artinya "sheet pertama adalah
sheet data". Admin yang mengirim file hasil edit dengan urutan sheet
terbalik membuat importer memproses "Petunjuk" lalu menolak semua
barisnya dengan pesan yang tidak masuk akal, sementara sheet datanya
tidak pernah tersentuh.

Sekarang `WithMultipleSheets` memetakan nama sheet ke handler, jadi
`collection()` tidak pernah dipanggil untuk sheet lain dan penjaganya
tidak dibutuhkan lagi.

Nama sheet dipindah ke `KaryawanTemplateExport::SHEET_DATA`, dirujuk
`title()` milik sheet-nya dan `sheets()` milik importer. Tanpa itu,
importer yang mencari nama sheet jadi sumber kebenaran kedua — pola
yang sama dengan password default di commit sebelumnya.

**Pencocokan berdasarkan header sengaja tidak ditambahkan.** Tombol
unduh template ada tepat di sebelah tombol import, jadi jalan keluarnya
satu klik. Menambah jalur tebakan kedua sekarang berarti menebak
kebiasaan admin yang belum pernah terlihat.

### Fixture .xlsx: yang dulu bikin bagian ini tidak pernah diuji

Perbaikan di atas awalnya cuma punya test yang memeriksa pemetaannya
benar — bukan bahwa file sungguhan dengan sheet terbalik terbaca.
Perbaikan berdasarkan pembacaan kode saja, dan sesi ini sudah dua kali
menunjukkan itu tidak cukup.

Lima test membaca .xlsx lewat `Excel::import()`. Yang paling berharga
bukan soal sheet: *"nomor baris dari .xlsx cocok dengan yang dilihat
admin di Excel"*. Di `KaryawanImportTest` index Collection ditentukan
test itu sendiri, jadi angkanya tidak bisa meleset; lewat file
sungguhan yang menentukan maatwebsite.

Fixture dibuat di test memakai PhpSpreadsheet, bukan file biner yang
di-commit — supaya tidak ada fixture usang yang diam-diam menguji
format template lama. `buatBerkasXlsx()` ini yang membuat item todo
"bagian import yang tidak diuji" jauh lebih murah dikerjakan nanti.

### Ejaan unit kerja: pertama kalinya importer mengubah data admin

"igd" dan "IGD" masuk sebagai dua unit berbeda. Untuk karyawan ROTASI
itu fatal: fase 33 mencocokkan `unit_kerja` dengan unit pola secara
persis, jadi karyawan ber-unit "igd" tidak bisa di-assign pola "IGD"
sama sekali — dan satu typo di import tersalin ke puluhan baris.

Keputusannya ditahan sejak 10 Nov justru karena ini mengubah data yang
diketik admin tanpa diminta, kelas yang sama dengan larangan "jangan
menebak `tipe_jadwal`". Diputuskan 27 Nov: dicocokkan, tapi
perubahannya **terlihat** — peringatan tersendiri di pratinjau,
terpisah dari peringatan "unit belum pernah dipakai" yang sudah ada.

**Ejaan dari PolaRotasi menang** kalau ada dua versi di DB. Bukan
aturan sembarang: ejaan pola satu-satunya yang membuat karyawan rotasi
bisa di-assign, jadi memilih ejaan karyawan justru bisa menghasilkan
unit yang tidak cocok dengan pola mana pun — persis masalah yang mau
diselesaikan. Kalau cuma ada di karyawan, yang terbanyak menang, seri
diputus alfabetis supaya hasilnya tidak bergantung urutan query.

Itu juga test yang paling berharga di sini, karena satu-satunya bagian
yang hasilnya bisa diam-diam salah tanpa terlihat.

### Dua method bernama sama, bentuk berbeda

`unitYangSudahAda()` ada di `ListKaryawans` (daftar datar untuk
datalist template) dan di `KaryawanImport`. Dulu identik; sekarang yang
kedua mengembalikan peta `lowercase => ejaan kanonik`, jadi namanya
yang sama justru menyesatkan. Diganti `petaUnitKerja()`.

Penggantian ini tertinggal dari commit utamanya dan baru masuk di
`dda3791` — pesan commit `b7be0e3` sudah menyebutnya padahal kodenya
belum ikut. Ketiga kalinya hari ini sesuatu tertinggal di langkah
terakhir.

752 → 762 (2146 → 2167).

## fase 92: pembersihan berkas & disk foto karyawan

Commit `3637a53`.

### Berkas yatim

FileUpload Filament menyimpan berkas baru dan meninggalkan yang lama di
disk tanpa ada baris DB yang menunjuknya. Tidak terlihat dari mana pun,
dan tidak ikut terhapus saat karyawan atau instansinya dihapus —
padahal seluruh FK ke `karyawan_id` cascade, jadi barisnya hilang
sementara berkasnya tinggal.

Todo cuma menyebut `logo` dan menduga `foto_profil`. Ternyata tiga:
`foto_wajah` juga, dan itu yang paling layak dibereskan — berkas
biometrik yang sengaja disembunyikan dari API lewat `$hidden`.

### Trait, bukan observer

Proyek ini belum punya satu observer pun, jadi memakainya berarti
memperkenalkan pola baru. Event di model sudah jadi polanya sejak
`shift_asal_id` di TukarJadwal (fase 71–73), jadi trait
`MembersihkanBerkas` mengikuti yang sudah ada.

Dipasang di model, bukan sebagai hook Filament, supaya jalur tinker dan
seeder ikut tertutup — dan supaya bisa diuji tanpa `livewire()`.

### `updated`, bukan `updating`

Berkas lama dibuang setelah penyimpanan sukses. Kalau dihapus lebih
dulu dan simpannya gagal, barisnya kembali ke nilai lama sementara
berkasnya sudah hilang — kolom yang menunjuk file tidak ada.

### Disk foto karyawan: bug laten yang ditemukan di tengah jalan

Kedua FileUpload di `KaryawanForm` tidak menyetel `->disk()`, jadi
memakai `default_filesystem_disk` Filament yang bernilai `local`
(storage/app/private). Sementara API merakit URL-nya dengan
`asset('storage/'.$path)`, yang cuma berlaku untuk disk public.

Jadi foto profil akan tersimpan tapi tidak pernah tampil di aplikasi.
Belum pernah merugikan siapa pun: `storage/app/private/foto-profil`
maupun yang di `public` dua-duanya belum terbentuk, artinya belum ada
satu pun yang pernah diunggah. Tidak ada berkas yang perlu dipindah.

Ketahuan karena `$kolomBerkas => 'public'` harus dipastikan cocok
dengan disk yang benar-benar dipakai. Kalau tidak diperiksa, trait-nya
tidak akan menghapus apa pun dan test-nya tetap hijau.

Komentar di `InstansiForm` yang berbunyi "samakan dengan foto_profil
karyawan: disk public" menggambarkan sesuatu yang tidak pernah benar.

### Yang sengaja tidak ikut

`Absensi.foto_masuk`/`foto_pulang`: itu bukti kehadiran, bukan berkas
yang diganti. Menghapusnya saat baris absensi dihapus adalah keputusan
retensi data, bukan kebersihan disk.

### Test

7 test. Dua yang paling berharga: *"hanya kolom yang berubah"* — tanpa
`wasChanged()` per kolom, mengganti foto profil akan ikut melenyapkan
foto wajah yang masih dipakai — dan *"tidak menghapus apa pun kalau
kolom berkasnya tidak berubah"*.

743 → 750 (2132 → 2142).

## fase 91: filter "belum bisa absen hari ini"

Commit `64c6bd1` + commit ini (test integrasi).

### Kegagalan yang tidak kelihatan dari panel

Prasyarat deploy pertama ada TIGA langkah: import (fase 82) → bulk
action assignment (fase 83) → generate jadwal rotasi. Karyawan rotasi
yang berhenti di langkah 2 punya baris `karyawan_pola_rotasis`, tapi
`AbsensiController::masuk()` langkah 5 tidak pernah membaca tabel itu —
dia membaca `KaryawanShift`, lalu fallback ke baris `Jadwal`.

Jadi dia ditolak dengan pesan IDENTIK dengan yang belum di-assign sama
sekali: "Tidak ada shift aktif untuk hari ini". Admin tidak punya cara
membedakan keduanya, maupun cara tahu bahwa ada yang tertinggal.
Kegagalannya muncul sebagai keluhan karyawan, bukan sebagai sesuatu
yang terlihat di panel.

### Kenapa bukan filter "tanpa assignment"

Filter berbasis assignment akan meloloskan persis kelompok yang paling
ingin dilihat — rotasi yang polanya sudah ada tapi jadwalnya belum
digenerate. `karyawan_pola_rotasis` sengaja tidak dilihat sama sekali:
yang menentukan bisa absen atau tidak cuma `KaryawanShift` dan
`Jadwal`.

### Pesan ambigu itu punya dua jalur, filter cuma mencakup satu

Langkah 5 melempar pesan yang sama di dua tempat: (A) tidak ada
`KaryawanShift` aktif dan tidak ada baris `Jadwal`, dan (C) ada baris
`Jadwal` bukan libur tapi `shift_id` null.

Filter sengaja cuma mencakup A. C terjadi pada baris cuti/dinas yang
sinkronisasinya pincang — memasukkannya berarti daftar "siapa yang
belum saya siapkan" ikut menampilkan orang yang sedang cuti, dan untuk
mengeluarkan mereka dengan benar langkah 1 controller harus ikut
direplikasi. C sudah punya detektor sendiri di `RekapHarian`
(`jadwal_hilang`, fase 13).

Definisinya karena itu digeser: bukan "siapa yang akan kena error A",
melainkan "siapa yang belum punya dasar penjadwalan apa pun hari ini".

### Rotasi yang kebetulan libur tidak ikut

Diperiksa ke source sebelum menulis query, bukan diasumsikan: langkah 5
memberi baris libur pesannya sendiri ("Hari ini jadwal Anda libur"),
dan orang itu PUNYA baris `jadwals`. Jadi kondisi dua-`whereDoesntHave`
sudah mengeluarkannya tanpa pengecualian tambahan. Kalau tidak, filter
jadi berisik justru di kasus paling normal.

### Nilainya melampaui deploy pertama

Known Gap #4: assignment `KaryawanShift` di seeder dibatasi per bulan.
Begitu `tanggal_berakhir` lewat tanpa diperpanjang, karyawan umum jatuh
ke cabang `Jadwal` — dan kalau generator bulanan juga belum jalan, dia
tidak bisa absen. Filter ini menangkapnya, jadi dia juga penjaga
pergantian bulan, bukan alat sekali pakai.

### Scope, bukan query di filter

Dua pemanggil (filter tabel + hitungan di notifikasi setelah import)
harus memakai definisi yang sama persis. Scope juga bisa diuji Pest
langsung tanpa `livewire()` — relevan mengingat dua item todo lain
justru mengeluhkan modal Filament yang belum pernah diuji.

Catatan: kondisi tanggal yang sama kini ada di EMPAT tempat (langkah 5
controller, `shiftYangDiharapkanPada()`, `shiftAktif()`, dan scope ini).
Tiga yang pertama sudah terlanjur ada sejak lama; menyatukannya menyentuh
jalur absen produksi, jadi ditunda.

### `is_active` ditambahkan, tidak ada di catatan todo

Karyawan nonaktif memang tidak bisa absen dan memang tidak perlu
diperbaiki. Tanpa ini daftarnya berisik permanen.

### Test

8 test scope + 4 test integrasi. Yang 8 cuma membuktikan scope setuju
dengan dirinya sendiri; yang 4 memanggil scope DAN endpoint sungguhan
dalam satu test, untuk orang yang sama.

Yang paling mudah diremehkan: *"umum dengan KaryawanShift berlaku —
tidak ditandai, dan absennya berhasil"*. Tanpa arah sebaliknya, scope
yang menandai semua orang akan membuat tiga test lainnya hijau.

731 → 743 (2111 → 2132).

## fase 90: status() kirim tanggal dan tandai sesi kemarin

Satu commit, `f0f2d3e`.

`status()` memprioritaskan sesi terbuka (masuk terisi, pulang null)
dalam rentang kemarin–hari ini, supaya shift malam yang masuk kemarin
diarahkan ke absen pulang. Itu benar untuk rotasi malam, dan sudah
dikunci test sejak fase 57.

Yang tidak pernah ada: responsnya tidak menyebut barisnya dari tanggal
berapa. Jadi aplikasi tidak punya cara membedakan "Anda belum absen
pulang hari ini" dari "sesi kemarin belum ditutup".

### Akibatnya pada karyawan umum

Karyawan umum yang lupa absen pulang kemarin membuka layar Absen hari
ini dan melihatnya mengarahkan ke "Absen Pulang". Kalau ditekan, yang
tertutup adalah sesi KEMARIN — lalu dia belum absen masuk hari ini,
tanpa pernah diberi tahu bahwa tombol itu untuk hari lain.

Terlihat 26 Nov saat menguji kartu penutup di AbsenMenuScreen: layarnya
menampilkan "Sudah absen masuk pukul 08:26" padahal baris hari ini
sudah lengkap masuk+pulang. Sempat dikira bug, ternyata aturan yang
memang berlaku — cuma tidak pernah terlihat dari sisi aplikasi.

### Dua field, sengaja redundan

- `absensi.tanggal` — untuk ditampilkan ("Sesi 25 Nov belum ditutup")
- `sesi_kemarin` (boolean) — untuk dicabangkan FE

`sesi_kemarin` bisa dihitung dari `tanggal`, tapi keduanya terpakai
untuk hal yang berbeda, dan menghitung ulang tanggal di FE berarti
menyalin aturan "hari ini" ke sisi klien.

### Test

**731 passed (2111 assertions)**, naik 2: sesi kemarin yang belum
ditutup, dan baris hari ini yang bukan sesi kemarin.

### Belum dipakai FE

Dicatat di `todo-fr.md`: tombol Absen Pulang perlu memberi keterangan
tanggal saat `sesi_kemarin` true.

## fase 89: kolom harus_ganti_password

Satu commit, `f671dd5`. Migration: kolom baru di tabel `karyawan`.

Menutup simpul tiga hal yang saling menunggu sejak fase 78. Dua yang
lain sudah ada: endpoint `POST /api/auth/ubah-password` (fase 86) dan
layar FE-nya (`e2ff9b3` di repo frontend, terbukti jalan di device
24 Nov). Yang ketiga ini sengaja ditahan sampai keduanya terbukti —
tanpa itu, memaksa ganti password justru mengunci karyawan di luar
aplikasi.

Reset password admin di `KaryawansTable` menyalakan flag;
`AuthController::ubahPassword()` mematikannya. `login()` dan `me()`
mengirimkannya ke aplikasi.

### Mengarahkan, bukan memaksa

TIDAK ada middleware yang memblokir endpoint lain saat flag true.
Dipertimbangkan tiga pilihan (tanpa blokir / blokir semua kecuali
auth / blokir endpoint yang menulis saja), dipilih yang pertama.

Alasannya: password default dari admin bukan rahasia yang bocor ke
publik, melainkan diberikan langsung ke karyawan yang bersangkutan,
jadi risikonya rendah. Memblokir absen justru bisa mengunci orang dari
kewajiban hariannya kalau ada bug di alur ganti password — taruhan yang
tidak sepadan untuk aplikasi yang satu-satunya fungsi wajibnya adalah
absen harian.

### Nama tabelnya `karyawan`, bukan `karyawans`

Migration pertama ditulis dengan `Schema::table('karyawans', ...)` dan
akan gagal. Model menimpanya dengan `protected $table = 'karyawan'`,
ikut pola instansi/shift/absensi. Ketahuan sebelum dijalankan.

### Test

**729 passed (2105 assertions)**, naik 3.

Yang paling berharga: test yang memanggil aksi Filament `resetPassword`
lewat `callTableAction()` dan memeriksa DB setelahnya. **Separuh fitur
ini ada di panel admin**, dan aksi Filament tidak pernah diuji
sebelumnya — persis jenis hal yang lolos sebagai hijau palsu di
`IzinResourceTest` dua hari lalu, di mana form menulis ke kolom yang
sudah tidak ada dan semua test tetap hijau.

Test itu juga memastikan passwordnya benar-benar kembali ke default
(`Hash::check('password', ...)`), bukan cuma flagnya yang berubah.

`SCHEMA.md` ikut diperbarui.

### Ditutup dari ujung ke ujung

Pasangan FE-nya menyusul hari yang sama (`9738e6a` di repo frontend).
Diverifikasi di device dua arah: ditutup tanpa mengganti → peringatan
muncul lagi saat aplikasi dibuka; password diganti → peringatan hilang.

## fase 88: pisah jam kembali Izin jadi rencana dan aktual

Satu commit, `dc5bc9b`. Migration: rename + kolom baru.

### Kolom lama ambigu, dan itu akar keluhannya

`jam_kembali` menerima dua hal yang berbeda sifatnya. `ajukan()`
menerimanya saat submit (= rencana), dan `PATCH /izin/{id}/jam-kembali`
mengisinya setelah karyawan kembali (= aktual). Tidak ada cara
membedakan keduanya dari data.

Dipisah jadi `jam_kembali_rencana` dan `jam_kembali_aktual`. Yang lama
di-rename ke `rencana` karena mulai sekarang kolom itu wajib diisi saat
submit — itu arti barunya. Lima baris dummy di-truncate sebelum migrate
supaya tidak ada yang salah label.

### Alurnya berubah, bukan cuma kolomnya

Item todo FE 6 Nov mencatat alur jam kembali "terasa janggal" dan
berakhir dengan dugaan bahwa jawabannya mungkin bukan memperbaiki
tampilan. Referensi UI yang dikirim 24 Nov membenarkan itu: di sana
rencana kembali diisi **di depan**, sebaris dengan jam keluar, dan
kembalinya ditandai lewat tombol.

Jadi rencana diisi saat masih tenang sebelum pergi, bukan sambil
buru-buru kembali kerja. Itu menghapus keluhan utamanya — salah pilih
jam tidak lagi berarti harus menghubungi admin, karena yang diisi
memang perkiraan dan wajar meleset.

### Aktual dari server, dan endpoint tidak lagi menerima body

`PATCH` sekarang tanpa body sama sekali; waktunya `now()`. Kalau jamnya
dikirim client, jam kembali bisa dikarang dan seluruh gunanya sebagai
catatan hilang.

Konsekuensinya diterima sadar: karyawan yang lupa menekan sampai
keesokan harinya tercatat kembali besok. Terlihat salah, tapi jujur —
lebih baik daripada angka rapi yang dikarang.

Validasi "harus setelah jam_keluar" dicabut dari endpoint ini. Waktunya
dari server, jadi satu-satunya cara lebih awal adalah jam server yang
salah, dan menolaknya berarti karyawan tidak bisa mencatat apa pun.

### Rencana WAJIB

Sebelumnya `nullable`. Seluruh gunanya sebagai pembanding hilang kalau
sering kosong. Karyawan yang benar-benar tidak tahu kapan kembali
diarahkan menghubungi admin, yang bisa mengisi lewat Filament tanpa
batasan ini.

### Guard `batalkan()` yang nyaris tertinggal

`batalkan()` menolak kalau jam kembali sudah terisi. Kalau guard itu
tertinggal di kolom rencana, **tidak akan ada izin yang bisa dibatalkan
lagi** — rencana sekarang selalu terisi. Kerusakan yang tidak muncul
sebagai error: endpoint tetap jalan, cuma selalu menolak. Dipindah ke
`jam_kembali_aktual` dan dikunci test tersendiri.

### Filament rusak tanpa satu pun test merah

`IzinForm`, `IzinInfolist`, dan `IzinsTable` masih menulis dan membaca
kolom yang sudah tidak ada. `IzinResourceTest` tetap **hijau seluruhnya**:
validasi form jalan di level form, bukan DB, dan nilainya hilang
diam-diam saat simpan karena kolomnya tidak lagi di `$fillable`.

Ditambah satu test yang benar-benar membaca DB setelah `create` —
`assertHasNoFormErrors()` saja tidak membuktikan apa pun tersimpan.
Pelajaran yang sama dengan `assertStatus(422)` polos di fase 26.

### Selisihnya belum dipakai

Konsekuensi "aktual lewat dari rencana" BELUM diputuskan pihak RS; untuk
sekarang murni catatan. Dicatat di `todo.md` sebagai utang sadar, dengan
usul membatalkan pemisahan ini kalau beberapa bulan tidak ada yang
memakai selisihnya.

### Test

**726 passed (2095 assertions)**. Jumlah test tetap — beberapa diganti,
bukan ditambah: dua test lama dibuang karena menguji validasi yang sudah
tidak ada (`jam_kembali` lebih awal dari `jam_keluar`, dan boundary
`H:i` vs `H:i:s` di endpoint PATCH).

Yang paling berharga: test yang mengirim body berisi jam karangan ke
`PATCH` dan memastikan diabaikan. Tanpa itu, kalau suatu saat
`$request->jam_kembali_aktual` dipakai lagi, semuanya tetap hijau.

`SCHEMA.md` dan `runbook.md` ikut diperbarui.
## fase 87: logo instansi

Satu commit, `bd514e0`.

Kolom `logo` (string, nullable) di tabel `instansi`, `FileUpload` di
`InstansiForm`, `ImageEntry` di `InstansiInfolist`, dan `instansi.logo`
ikut dikirim di `login()` serta `me()` sebagai URL penuh lewat
`asset('storage/'...)`.

Nullable karena instansi yang sudah ada tidak punya logo — memaksanya
berarti migration gagal di data yang sudah jalan. Disk `public` dengan
directory `logo-instansi`, mengikuti pola `foto_profil` karyawan: path
relatif tersimpan di DB, URL dirakit di API.

### Keputusan di sisi FE yang membentuk ini

LoginScreen dan SplashScreen tampil sebelum ada yang login, jadi aplikasi
belum punya token. Tiga jalan dipertimbangkan; dipilih **menyimpan
identitas instansi secara lokal setelah login pertama**, bukan endpoint
publik — walau jawaban "selamanya satu instansi" sebenarnya membuat
endpoint publik sah.

Alasannya: endpoint publik tanpa cara memilih instansi memaksa asumsi
instansi tunggal masuk ke API, asumsi yang justru ingin dihindari. Karena
itu **tidak ada endpoint baru di fase ini** — logo cukup menumpang
response `login()` dan `me()` yang sudah ada.

### Test

**726 passed (2087 assertions)**, naik 2. `AuthControllerTest` 15 → 17.

Yang menjaga adalah test kedua: `logo` harus `null`, bukan URL, saat
instansi belum punya logo. `asset(null)` mengembalikan URL ke root
storage — lolos tanpa ketahuan, dan bikin FE menampilkan ikon gambar
rusak alih-alih placeholder.

`SCHEMA.md` ikut diperbarui.

## fase 86: endpoint ganti password sendiri

Satu commit, `f3eacf8`.

`POST /api/auth/ubah-password`, di belakang `auth:sanctum`.

Memutus simpul tiga hal yang saling menunggu sejak fase 78: endpoint,
layar FE, dan "paksa ganti password setelah reset admin" — yang terakhir
baru masuk akal kalau dua yang pertama ada. `todo.md` sudah menyimpulkan
yang memutusnya adalah mengerjakan FE-nya, dan itu yang dilakukan hari
yang sama (`e2ff9b3` di repo frontend).

### Scope dipersempit jadi password saja

"Ganti email" dibuang. Email tidak dipakai untuk login (username sejak
fase 79), tidak dipakai untuk reset (ditolak fase 78), tidak dipakai
untuk notifikasi, dan sejak fase 81 nullable karena ~110 dari 150
karyawan RS tidak punya. Mengedit field yang tidak melakukan apa-apa
bukan fitur.

### Yang dijaga

Password lama WAJIB dikirim dan dicek `Hash::check()`. Tanpa itu, token
yang bocor cukup untuk mengambil alih akun secara permanen — dan karena
`login()` menghapus semua token lama tiap login, korban tidak punya cara
melihat ada sesi lain.

Password baru `min:8`, `confirmed`, dan ditolak kalau sama dengan yang
lama supaya karyawan tidak mengira sudah mengganti padahal tidak.

Disimpan sebagai string mentah. Kolom `password` punya cast `'hashed'`;
`Hash::make()` manual menghasilkan hash ganda dan mengunci karyawan di
luar aplikasi — risiko yang sama yang sudah dicatat di fase 78.

Token tidak disentuh: tidak pernah ada sesi lain untuk dicabut.

Tidak ada migration — menulis ke kolom yang sudah ada, `SCHEMA.md` tidak
berubah.

### Test

**724 passed (2083 assertions)**, naik 7. `AuthControllerTest` 8 → 15.

Yang sebenarnya menjaga bukan test `Hash::check()`, tapi test yang
benar-benar memanggil `/api/auth/login` dengan password baru: hash ganda
bisa lolos pemeriksaan yang salah arah, tapi tidak pernah lolos login
sungguhan. Tiga test penolakan pakai `assertJsonValidationErrors`, bukan
`assertUnprocessable()` saja — endpoint ini punya empat sebab penolakan,
dan assert 422 polos bisa hijau karena sebab yang salah (fase 26).

## fase 85: kunci kontrak `tipe` & `aksi` notifikasi

Commit ini. Tindak lanjut temuan 9 Nov.

### Masalahnya

Helper `buatNotifikasi()` di test notifikasi memakai `'tipe' => 'warning'`,
nilai yang **tidak pernah ada di produksi**. Jadi test selama ini menguji
bentuk yang tidak pernah dikirim siapa pun.

Tidak merusak apa-apa — `NotifikasiController` generik, meneruskan `data`
apa adanya tanpa membacanya. Tapi artinya tidak ada yang mengunci field
yang justru dipakai FE untuk memilih ikon, warna, dan tujuan tap.

### Daftar lengkapnya adalah kontrak dengan FE

Empat nilai `tipe`:

| `tipe` | Asal |
|---|---|
| `terlambat` | `AbsenTerlambat` |
| `belum_absen_masuk` | `BelumAbsen('masuk', ...)` |
| `belum_absen_pulang` | `BelumAbsen('pulang', ...)` |
| `tukar_jadwal` | keempat notifikasi TukarJadwal |

Dan tujuh nilai `aksi`, semuanya di bawah `tipe: 'tukar_jadwal'`:
`diajukan`, `approved`, `rejected`, `dibatalkan_admin`,
`disetujui_rekan`, `ditolak_rekan`, `dibatalkan_pengaju`.

`aksi` lebih berkonsekuensi daripada `tipe` untuk FE: tanpa membacanya,
"disetujui admin" dan "ditolak admin" tampil identik — dua hal yang
berlawanan arti. Keduanya sekarang dikunci.

### Satu file, bukan assertion tersebar

Catatan 9 Nov menyarankan menambah assertion di test `AbsenTerlambat` dan
`BelumAbsen`. Dibuat satu file terpisah (`KontrakNotifikasiTest`) karena
yang sebenarnya perlu dikunci bukan "dua test punya assertion", tapi
**daftar lengkap nilai yang bisa sampai ke FE**. Tersebar di beberapa
file, daftarnya tidak pernah terlihat utuh oleh siapa pun.

Satu test sengaja dibuat rapuh: dia membandingkan kumpulan `tipe` dari
semua notifikasi dengan daftar literal. Kalau ada notifikasi baru dengan
tipe baru, dia merah — dan itu yang diinginkan, karena nilai yang tidak
dikenal `NotifikasiScreen` berarti ikon kosong atau crash di HP 150 orang.
Pesannya: kalau merah, tambahkan nilainya di test **dan** di `todo-fr.md`
sekaligus.

### `BelumAbsen` membangun `tipe` lewat interpolasi

`"belum_absen_{$label}"` dari `$jenisAbsen`, yang cuma didokumentasikan
lewat komentar `// 'masuk' | 'pulang'` — tidak ada enum, tidak ada
validasi. Kalau ada pemanggil yang mengirim nilai lain, `tipe`-nya jadi
sesuatu yang tidak dikenal FE dan tidak ada yang mencegahnya. Kedua nilai
dikunci eksplisit, bukan satu lalu menganggap yang lain beres.

### Yang ternyata sudah benar

Catatan `todo.md` menyebut keempat notifikasi TukarJadwal mengirim
`tipe: 'tukar_jadwal'` — terkonfirmasi, desainnya memang konsisten, dan
`todo-fr.md` sudah memuat ketujuh nilai `aksi` beserta catatan bahwa
`dibatalkan_pengaju` membawa `tukar_jadwal_id` yang barisnya sudah
dihapus. Tidak ada kejutan di sisi FE.

704 → 717 test (2019 → 2064 assertions).

---
## fase 84: riwayat() 500 kalau ada baris absensi tanpa shift

Commit ini. Ditemukan 10 Nov 2026 saat membaca `AbsensiController` untuk
keperluan lain — bukan dari laporan pengguna, karena belum ada pengguna.

### Masalahnya

`riwayat()` memanggil `$a->shift->nama_shift` dan `$a->shift->jam_masuk`
tanpa penjagaan, padahal `absensi.shift_id` nullable. Satu baris tanpa
shift membuat **seluruh endpoint 500 untuk bulan itu** — bukan
menampilkan satu baris dengan shift kosong.

Dan barisnya bukan hipotetis. Data dummy saja sudah punya 39:

cuti 28
dinas 11


Artinya setiap karyawan yang pernah cuti atau dinas dalam sebulan tidak
bisa membuka riwayat bulan itu sama sekali. Cuti pasti terjadi.

### Tiga sumber, bukan satu

1. **Cuti/dinas** — `HasApprovalWorkflow::sinkronisasiJadwalDanAbsensi()`
   memakai `firstOrNew` lalu mengosongkan hampir semua field, tapi tidak
   pernah menyentuh `shift_id`. Untuk baris baru, nilainya tidak pernah
   di-set.
2. **Libur nasional** — `RekapHarian` membuat baris `status = 'libur'`
   tanpa `shift_id`. Belum muncul di data dummy (rekap belum pernah
   dijalankan pada tanggal merah), tapi pasti muncul di produksi.
3. **Baris lama** yang sudah terlanjur ada.

Ketiganya benar secara bisnis — hari cuti memang tidak punya shift. Yang
salah bukan datanya, tapi pembacanya.

### Bug kedua di sinkronisasi, lebih halus

`firstOrNew` berarti baris yang **sudah ada** ikut dipakai ulang. Kalau
karyawan sudah absen pagi lalu cutinya di-approve belakangan, `shift_id`
lama tertinggal — baris berstatus `cuti` dengan shift dari absen yang
seluruh datanya sudah dihapus.

Tidak menyebabkan 500, tapi tidak konsisten: sebagian baris cuti punya
shift, sebagian tidak, tergantung urutan kejadian. Diperbaiki dengan
`$absensi->shift_id = null;` eksplisit.

### Label, bukan strip kosong

`'shift' => $a->shift?->nama_shift ?? $this->labelTanpaShift($a->status)`
— baris cuti menampilkan "Cuti", dinas "Dinas", dan seterusnya. Karyawan
yang membuka riwayat di HP lebih terbantu oleh label yang menyebutkan
alasannya daripada `-` kosong yang tidak menjelaskan apa-apa.

`jam_masuk` tetap `-`: tidak ada jam yang bisa ditampilkan.

### `menitTerlambat()` ikut dijaga

Jalur fallback di model juga memanggil `$this->shift->` tanpa penjagaan.
Jarang terpicu (hanya kalau atribut `menit_terlambat` tidak di-set), tapi
`riwayat()` memanggilnya untuk tiap baris, jadi murah dijaga.

### Yang ternyata aman

`rekap()` tidak menyentuh relasi shift sama sekali. `LaporanBulananExport`
murni agregasi `COUNT`. `LaporanHarianExport` sudah punya
`$shift ? ... : '-'` sejak fase 56 — jadi masalah ini pernah disadari di
satu tempat dan tidak di tempat lain. Gejalanya memang cuma di satu
endpoint, tapi endpoint yang dipakai 150 orang di HP mereka.

### Backfill

`php artisan absensi:backfill-cuti-dinas` dijalankan untuk merapikan baris
lama: 16 Cuti dan 8 Dinas approved diproses ulang. Baris yang `shift_id`
sudah null tidak berubah; yang tertinggal ikut dibereskan oleh perbaikan
di atas.

### Test

10 test. Selain menguji endpoint-nya tidak lagi 500, dua di antaranya
mengunci **asal-usul** barisnya: bahwa approve cuti memang menghasilkan
`shift_id` null, dan bahwa baris lama yang shift-nya terisi ikut
dikosongkan. Tanpa itu, kalau suatu saat sinkronisasi mulai mengisi
`shift_id`, test endpoint tetap hijau tapi alasannya hilang.

Satu test memastikan perbaikan null-safety tidak diam-diam mengganti
semua nama shift jadi label status, dan satu lagi menguji bulan bercampur
— bentuk yang sebenarnya terjadi: sebulan kerja normal dengan beberapa
hari cuti, bukan bulan yang isinya cuti semua.

694 → 704 test (2000 → 2019 assertions).

---
## fase 83: bulk action assign shift & pola rotasi

Commit `37a90c5` + commit ini (test). Pasangan wajib fase 82.

### Kenapa ini harus ada bersama import

Import sendirian menghasilkan 150 karyawan tanpa shift. Tanpa bulk action,
admin tetap assign 150 kali — masalah yang justru mau dihilangkan, cuma
pindah tempat.

Dua action terpisah, bukan satu bercabang: umum dan rotasi punya masukan
berbeda (shift vs pola), validasi berbeda, dan cuma rotasi yang butuh
stagger. Modal bercabang akan lebih sulit dibaca daripada dua action yang
masing-masing lurus.

### Stagger anchor — inti seluruh fase ini

`karyawan_pola_rotasis.tanggal_mulai` adalah satu-satunya hal yang
membedakan karyawan dalam satu unit sejak redesign fase 65, dan yang
menentukan jadwal 24/7 benar-benar tertutup. Kalau semua orang di ICU
punya anchor sama, mereka semua masuk shift yang sama di hari yang sama
dan tidak ada yang jaga malam.

Itu sebabnya anchor tidak boleh jadi kolom Excel di fase 82: admin akan
mengisi tanggal yang sama untuk semua orang atau tanggal bergabung
masing-masing, dan **tidak ada satu baris pun yang bisa divalidasi sebagai
salah** karena tiap baris valid sendiri-sendiri. Rusaknya baru kelihatan
sebulan kemudian waktu generate rotasi menghasilkan shift malam kosong.
Penyebaran anchor itu perhitungan, bukan entri data.

### Arah stagger: mundur, bukan maju

`KaryawanPolaRotasi::posisiSiklusPada()` menghitung
`diffInDays(tanggal_mulai -> tanggal)` dengan tanda — jadi anchor lebih
awal berarti posisi lebih maju.

```php
$anchor = $tanggalMulai->copy()->subDays($urutan % $panjangSiklus);
```

Kalau arahnya dibalik jadi `addDays`, `berlakuPada()` menolak orang ke-n
selama n hari pertama dan generator melewatinya diam-diam — sementara
sebaran di pratinjau tetap terlihat merata. Arah mundur juga kebetulan
aman untuk `berlakuPada()`: semua anchor jatuh pada atau sebelum tanggal
yang dipilih admin.

Urutan stagger memakai `id`: deterministik, dan untuk karyawan hasil
import berarti urutan baris di file Excel. Urutan `nama` terlihat lebih
netral tapi mengelompokkan orang berdasarkan abjad, yang tidak ada
hubungannya dengan apa pun.

### Diverifikasi dengan menjalankan generator, bukan melihat pratinjau

Pratinjau yang merata belum membuktikan apa-apa — orang bisa tersebar rata
tapi berada di langkah yang bukan seharusnya.

php artisan jadwal:generate-rotasi 12 2026 --unit=IGD


Hasilnya 10/10/10/10 (pagi/siang/malam/libur) **persis setiap hari**,
tujuh hari berturut-turut, pada bulan yang benar-benar baru digenerate.
Itu bukti yang dicari.

Catatan: menjalankan untuk November menghasilkan 0 dibuat, 1200 dilewati —
baris November sudah ada dari seeder dan generator tidak menimpa tanpa
`--overwrite-generate`. Jadi angka November bukan hasil assignment ini.

### Pratinjau di modal yang sama

Bukan modal kedua seperti import. Begitu admin memilih pola, pratinjau
muncul di bawahnya dan ikut berubah kalau pilihannya diganti.

Konsekuensinya: tidak ada state di properti Livewire, dihitung ulang tiap
render dari pilihan yang sedang aktif, jadi tidak ada yang bisa basi.
Sekaligus menghindari `replaceMountedAction` yang untuk bulk action punya
nama berbeda lagi — fase 82 sudah kena sekali.

`PerencanaAssignment` dipakai pratinjau **dan** eksekusi. Kalau keduanya
menghitung sendiri-sendiri, admin melihat satu hal lalu mendapat hal lain.

Yang ditampilkan: jumlah yang akan di-assign, **sebaran per langkah**
(itu yang sebenarnya ingin dilihat admin — apakah malam terisi), anchor
tiap orang, dan daftar yang dilewati beserta alasannya.

### Assignment yang sudah ada: ditolak, bukan ditimpa

Tiga pilihan dipertimbangkan: tolak, tutup-yang-lama-otomatis, atau
lewati diam-diam. Dipilih tolak.

Menutup otomatis lebih canggih tapi membuat bulk action bisa mengubah
riwayat 40 orang sekaligus, dan ini fitur yang dipakai beberapa kali
seumur hidup aplikasi. Menolak lalu menyuruh admin melepas manual jauh
lebih mudah dipahami daripada penutupan otomatis yang salah tanggal.

### Penolakan lain

- Tipe jadwal tidak cocok. Bulk action memilih baris apa adanya — admin
  bisa mencentang campuran umum dan rotasi. Kalau diloloskan, hasilnya
  anomali yang guard fase 18 anggap mustahil, dan
  `karyawan:cek-tipe-jadwal` (fase 13) baru menemukannya belakangan.
- Instansi berbeda. Dua instansi bisa sama-sama punya shift "Pagi".
- Unit kerja tidak sama persis, termasuk kapitalisasi (fase 33). Terbukti
  menolak karyawan ber-unit `igd` dari pola `IGD`; pesannya menyebut kedua
  ejaan supaya admin tahu persis apa yang salah.
- Pola tanpa langkah. `minItems(1)` cuma berlaku di form, jadi seeder atau
  insert langsung bisa membuatnya; tanpa guard, modulo nol melempar
  `DivisionByZeroError` di tengah pratinjau.

Karyawan yang ditolak **tidak menggeser posisi** karyawan berikutnya —
`$urutan` cuma naik untuk yang lolos. Kalau ikut naik, akan ada posisi
yang bolong dan sebarannya pincang.

Untuk karyawan umum, `tanggal_bergabung` dipakai kalau lebih lambat dari
tanggal yang dipilih: assignment tidak boleh berlaku sebelum orangnya
bekerja.

### Test

16 test di `PerencanaAssignmentTest`, menyasar `PerencanaAssignment`
langsung, bukan modal Filament — di situlah seluruh keputusannya berada,
dan dia murni fungsi. Karena pratinjau dan eksekusi dua-duanya memanggil
kelas ini, menguncinya mengunci keduanya sekaligus.

Yang paling berharga: *"anchor hasil stagger menghasilkan posisi siklus
yang benar"* — anchor yang ditulis perencana, dibaca balik oleh
`posisiSiklusPada()` milik model, harus menghasilkan posisi yang
dijanjikan pratinjau. Dua perhitungan terpisah yang harus sepakat, dan
persis tempat bug arah akan bersembunyi.

678 → 694 test (1966 → 2000 assertions).

Yang belum diuji: modal Filament dan bulk action-nya sendiri.

---

## fase 82: import karyawan massal dari Excel

Commit `f038944` (template) + commit ini (importer, pratinjau, test).

### Masalahnya

Menginput ~150 karyawan RS lewat form Filament satu per satu adalah
pekerjaan berjam-jam, dan itu terjadi tepat saat deploy pertama — momen
paling sibuk, oleh admin yang baru pertama kali melihat panelnya.

Infrastruktur sudah ada: `maatwebsite/excel` dipakai Export Laporan
Presensi sejak fase 56, jadi tinggal sisi import-nya.

### Keputusan: import TIDAK mengisi assignment shift/pola

Pertanyaan terbuka di `todo.md` adalah apakah import sekalian mengisi
`KaryawanShift`/`KaryawanPolaRotasi` — kalau tidak, admin tetap input
assignment 150 kali dan masalahnya pindah tempat.

Jawabannya tidak, untuk keduanya. Alasannya: **assignment homogen per
unit, bukan per orang.** Karyawan umum praktis cuma pakai 1–2 shift jam
kantor (dikonfirmasi pihak RS), dan karyawan rotasi satu unit memakai
SATU pola yang sama sejak fase 65. Jadi 150 assignment sebetulnya ~3
operasi lewat bulk action, dan 150 sel Excel untuk 3 nilai berbeda cuma
menambah tempat salah ketik.

Untuk rotasi ada alasan kedua yang lebih keras.
`karyawan_pola_rotasis.tanggal_mulai` adalah anchor siklus — satu-satunya
hal yang membedakan karyawan dalam satu unit, dan yang menentukan jadwal
24/7 benar-benar tertutup. Kalau diisi tangan, admin akan mengisi tanggal
yang sama untuk semua orang; itu salah, dan **tidak ada satu baris pun
yang bisa divalidasi sebagai salah** karena tiap baris valid
sendiri-sendiri. Rusaknya baru kelihatan sebulan kemudian waktu generate
rotasi menghasilkan shift malam kosong. Stagger anchor itu perhitungan,
bukan entri data.

Catatan: rekomendasi awal memasukkan kolom `shift` untuk tipe umum,
dengan alasan assignment umum "ringan". Dibantah — ringan bukan alasan,
dan kalau diuji dengan logika yang dipakai menolak rotasi, kolom `shift`
juga gugur. Dua kasus identik diperlakukan berbeda cuma karena yang satu
datanya lebih sederhana.

### Prasyarat deploy ternyata TIGA langkah

`AbsensiController::masuk()` langkah 5 membaca `KaryawanShift` dulu, lalu
fallback ke baris `Jadwal` hari ini — **bukan** ke `KaryawanPolaRotasi`.
Jadi untuk rotasi, punya baris `karyawan_pola_rotasis` belum cukup:

1. Import karyawan (fase ini)
2. Bulk action assignment (belum ada)
3. `jadwal:generate-rotasi` — khusus rotasi, setelah langkah 2

Karyawan rotasi yang berhenti di langkah 2 tetap tidak bisa absen, dengan
pesan error IDENTIK dengan yang belum di-assign sama sekali ("Tidak ada
shift aktif untuk hari ini"). Admin tidak punya cara membedakan keduanya.

### Koreksi: panel ini TIDAK multi-tenant

Catatan lama menulis "`instansi_id` di-scope, bukan kolom template (admin
tidak seharusnya bisa memasukkan karyawan ke instansi lain)". Itu
menggambarkan sistem yang tidak ada: `KaryawanForm` memakai
`Select::make('instansi_id')->relationship(...)` biasa, admin bebas
memilih instansi mana pun, tidak ada global scope.

Yang benar: instansi dipilih sekali di modal import. Hasilnya sama (tidak
ada 150 sel yang bisa salah instansi), tapi alasannya berbeda — jangan
sampai ada yang mengira ada tenancy yang perlu dijaga.

### Template: dua sheet

`KaryawanTemplateExport` (`WithMultipleSheets`) → `KaryawanTemplateDataSheet`
+ `KaryawanTemplatePetunjukSheet`. 10 kolom, dropdown enum untuk
`status_pegawai` dan `tipe_jadwal`, format TEXT untuk `nip`,
`nomor_telepon` dan `tanggal_bergabung` supaya nol di depan tidak hilang.

Tiga keputusan yang diambil sadar:

- **Header memakai nama kolom DB apa adanya** (`nip`, bukan "NIP").
  Importer mencocokkan lewat nama ini; label manusiawi berarti ada
  pemetaan yang harus dijaga sinkron, dan admin yang mengetik ulang header
  menghasilkan file tidak terbaca tanpa pesan yang jelas.
- **TIDAK ada contoh baris di sheet data** — kebalikan dari kebiasaan
  umum. Admin yang lupa menghapusnya mengimpor karyawan fiktif, dan tidak
  ada cara andal membedakan contoh dari data asli; menyaring NIP sentinel
  cuma memindahkan masalah ke admin yang kebetulan memakai NIP itu.
  Contohnya ditaruh di kolom D sheet Petunjuk, di sebelah penjelasan.
- **`unit_kerja` sengaja tidak di-dropdown** walaupun daftarnya ada. Unit
  baru itu sah, dan dropdown ketat akan menolaknya. Pengawasannya pindah
  ke peringatan saat pratinjau.

Jebakan: `KaryawanTemplateExport` perlu `implements Export` selain
`WithMultipleSheets`. `WithMultipleSheets` TIDAK meng-extend `Export`
(dia pengubah perilaku, bukan sumber data), jadi tanpa itu
`Excel::download()` menolak dengan TypeError.

### Importer: ToCollection, dua mode, satu kelas

`ToCollection`, bukan `ToModel` — duplikat **di dalam file itu sendiri**
cuma bisa ditangkap kalau semua baris terlihat sekaligus. Daftar NIP /
username / email "dipesan" dibawa antar baris.

Dry-run dan commit dalam **satu kelas**, dibedakan flag konstruktor.
Kalau dua kelas, aturan validasinya bisa menyimpang — pratinjau bilang
148 siap, commit menerima jumlah lain.

Commit **membaca ulang berkasnya**, tidak memakai hasil dry-run yang
disimpan. Kalau hasil dry-run yang ditulis, pengecekan unik jadi bohong
begitu ada admin lain menambah karyawan di sela-sela pratinjau. Harganya:
berkas perlu disimpan sementara dan dibersihkan — dilakukan berbasis umur
saat import berikutnya, bukan lewat scheduler baru.

**Impor sebagian diizinkan.** 2 baris salah tidak menolak 148 yang benar:
deploy pertama, admin tanpa terminal, dan tiap siklus unggah-perbaiki
adalah kesempatan baru merusak baris yang tadinya benar. Atomicity tetap
terjaga — yang 148 itu satu `DB::transaction()`. Syaratnya tombol
konfirmasi menyebut angkanya ("Impor 148 baris, lewati 2") supaya admin
tidak bisa tidak sadar ada yang tertinggal.

### `generateUsername()` tidak aman untuk batch — dan sengaja tidak diubah

Loop-nya cuma mengecek DB, jadi dalam satu import dua "Agus Pranowo"
sama-sama dapat `aguspranowo` dan yang kedua meledak di INSERT dengan SQL
mentah, bukan laporan per-baris.

Bukan kelemahan fungsinya — dirancang untuk form satu-per-satu, dan untuk
itu benar. Dia sumber aturan tunggal sejak fase 79 dan dipakai
`KaryawanForm`; menambah parameter mengubah arti pemanggilan yang sudah
ada. Penyesuaiannya di importer: daftar username "dipesan" dicek
bersamaan dengan DB.

### Parser tanggal: menerima cara admin menulis, bukan sebaliknya

Uji coba pertama menolak **keenam baris** dengan "tanggal bergabung bukan
tanggal yang valid" — admin menulis `12 desember 2024`, dan PHP tidak
mengenal nama bulan Indonesia.

Itu kesalahan desain, bukan kesalahan admin. Petunjuk memang bilang
`YYYY-MM-DD`, tapi menyuruh orang mengetik ulang 150 tanggal dalam format
asing membuat fitur ini kalah berguna dibanding input manual.

Diterima: ISO, nama bulan Indonesia (penuh & singkatan), berangka dengan
`/ . -`, dan serial number Excel. Format berangka dibaca **HARI DULU**
(`12/01/2024` = 12 Januari) — konteksnya Indonesia, dan ini asumsi yang
ditulis eksplisit di kode dan di sheet Petunjuk, bukan dibiarkan diam:
salah tebak menghasilkan tanggal yang terlihat masuk akal.
`checkdate()` menolak tanggal mustahil (31 Februari) alih-alih
menggesernya diam-diam jadi 2 Maret, yang akan dilakukan Carbon.

### `tanggal_bergabung` dipertahankan karena hak cuti

Sempat dipertimbangkan dikeluarkan dari template — satu kolom hilang,
satu sumber kegagalan hilang. Dibatalkan setelah pihak RS menyebut cuti
baru didapat setelah bekerja satu tahun.

Aturan itu belum ada di kode sama sekali (dicatat terpisah di `todo.md`),
tapi justru itu alasannya: mengeluarkan kolomnya berarti 150 karyawan
masuk tanpa tanggal, dan saat aturan masa kerja dibuat nanti tidak ada
data untuk menjalankannya.

### `collection()` dipanggil SEKALI PER SHEET

Bug yang baru ketahuan saat uji coba: template punya sheet "Petunjuk",
jadi `collection()` jalan dua kali. `$this->hasil->siap` masih berisi
baris dari sheet pertama, `simpan()` jalan lagi, dan baris yang sama
di-insert ulang → duplicate NIP.

Ditangani penjaga `$sudahDiproses`. Asumsi yang dipegang: sheet pertama
adalah sheet data — dicatat di `todo.md` sebagai kelemahan yang perlu
diperbaiki kalau admin mengirim file dengan urutan sheet berbeda.

### Test

26 test (`KaryawanImportTest`), memanggil `collection()` langsung dengan
Collection buatan — bukan lewat file .xlsx. Yang perlu dikunci adalah
aturan validasinya; membaca file biner di tiap test bikin suite lambat
dan fixture-nya tidak bisa dibaca saat review.

Satu test terpisah mengunci `KaryawanTemplateDataSheet::headings()` cocok
persis dengan `KaryawanImport::KOLOM` — kalau keduanya menyimpang, admin
mengisi kolom yang diabaikan dan importer mencari kolom yang tidak ada,
keduanya gagal diam-diam tanpa error.

Suite 652 → 678 test (1925 → 1966 assertions).

Yang BELUM diuji: modal Filament dua langkah, baca-ulang berkas saat
commit, pembersihan berkas yatim, dan pembacaan .xlsx sungguhan. Dicatat
di `todo.md`.

---
## fase 81: email karyawan jadi nullable, notifikasi mail keterlambatan dicabut

Commit `62ae765`. Prasyarat fase 82.

### Masalahnya

Pihak RS mengonfirmasi tidak semua karyawan punya email — kira-kira 40
dari 150. Selama kolomnya `required`, import Excel akan menolak ~110 baris
dan admin terpaksa mengarang alamat.

Email karangan lebih buruk daripada email kosong: notifikasi terkirim ke
alamat yang tidak ada, dan tidak ada yang tahu. Gejalanya adalah
**ketiadaan** email, dan ketiadaan tidak pernah muncul di log.

### Baru bisa dikerjakan setelah fase 79

Selama email masih kredensial login, membuatnya kosong berarti ada
karyawan yang terkunci di luar. Setelah login pindah ke username, email
turun jadi data profil biasa dan tidak ada yang bergantung padanya untuk
masuk.

### Unique index dipertahankan

MySQL mengizinkan banyak `NULL` dalam unique index, jadi 110 baris kosong
tidak saling bentrok sementara dua email terisi yang sama tetap ditolak.
Itu persis perilaku yang dibutuhkan, bukan kompromi — dan dikunci test,
karena perilaku NULL dalam unique index berbeda antar database dan kalau
asumsinya runtuh, runtuhnya saat import 110 baris di hari deploy.

`routeNotificationForMail(): string` → `?string`. Return type
non-nullable melempar TypeError begitu ada satu karyawan tanpa email;
`MailChannel` sudah berhenti sendiri kalau route-nya kosong.

### `AbsenTerlambat` berhenti mengirim email

`grep "'mail'" app/Notifications/` menemukan satu pemakai:
`AbsenTerlambat::via()` mengembalikan `['database', 'mail']`. Satu-satunya
notifikasi yang mengirim email, dan kebetulan yang paling sering terkirim.

Dicabut jadi `['database']` saja. Dua alasan:

1. Email tiap kali seseorang terlambat 3 menit itu spam, dan spam punya
   efek yang lebih buruk daripada tidak berguna — orang berhenti membaca
   email dari sistem sama sekali, termasuk yang nanti penting.
2. Setelah email nullable, ~110 dari 150 karyawan tidak punya alamat. Satu
   channel untuk semua orang lebih baik daripada dua channel untuk
   sebagian; notifikasinya tetap muncul di aplikasi.

`toMail()` **sengaja dibiarkan** sebagai kode mati. Kalau keputusan ini
dibalik, mengembalikan satu baris `via()` jauh lebih murah daripada
menulis ulang template emailnya.

Akibatnya `routeNotificationForMail()` sekarang tidak dipanggil siapa pun.
Perubahan tipenya jadi murni jaga-jaga — tetap dipertahankan supaya
notifikasi mail berikutnya yang ditambahkan orang lain langsung aman.

### Konsekuensi FE

Response profil `AuthController` bisa mengirim `email: null`. Kalau model
Dart-nya `String` bukan `String?`, parsing melempar dan layar profil mati
untuk ~110 orang. Dicatat di `todo-fr.md` (commit FE `aa74f68`).

Urutan deploy: perbaiki FE **sebelum** import pertama jalan. Migration
sendiri tidak memicu apa-apa selama baris existing masih punya email.

Suite 647 → 652 test (1917 → 1925 assertions).

---

## fase 80: pesan validasi Laravel diterjemahkan ke bahasa Indonesia

Commit `daf9730`. Tindak lanjut temuan fase 79.

### Masalahnya

Locale aplikasi `id`, tapi `lang/id/validation.php` tidak pernah ada —
Laravel tidak menyertakan `lang/` sejak v9 dan tidak punya terjemahan
`id` sama sekali. Jadi `trans('validation.required')` mengembalikan
string kuncinya apa adanya, dan **setiap pesan validasi sampai ke
pengguna sebagai kunci mentah**: karyawan yang lupa mengisi alasan cuti
melihat `validation.required` di layar HP-nya.

Kena ke seluruh API (Cuti, Izin, Lembur, Dinas, TukarJadwal, Absensi,
Auth) dan panel admin. Lebih luas daripada kebocoran terjemahan Filament
(fase 75), dan kena ke 150 pengguna mobile, bukan satu admin.

Ditemukan tidak sengaja dari output error test auth fase 79 yang
kebetulan mencetak isi response: `"username": ["validation.required"]`.

### Seluruh 150 kunci, bukan hanya yang dipakai

Pindai semua `validate()` di API menunjukkan 15 aturan yang benar-benar
dipakai (`required`, `required_if`, `string`, `integer`, `boolean`,
`date`, `date_format`, `after`, `after_or_equal`, `in`, `exists`,
`different`, `image`, `max`, `nullable`), plus beberapa lagi dari
Filament (`unique`, `email`, `min`, `numeric`).

Tetap diterjemahkan semuanya. Alasannya: tidak ada perbaikan upstream
yang akan menyusul untuk `id`, jadi file ini memang dirawat sendiri —
kalau cuma 15 aturan, suatu saat seseorang menambah `->min(3)` di sebuah
form dan pesannya keluar sebagai kunci mentah lagi tanpa ada yang tahu
sampai pengguna mengeluh.

Blok `attributes` yang paling berdampak: tanpa itu pesannya berbunyi
*"jenis_cuti_id yang dipilih tidak valid"*. Diisi hanya field yang
benar-benar dikirim lewat API, bukan semua kolom.

`auth.php` dan `passwords.php` ikut dibuat (`passwords.php` untuk
jaga-jaga kalau reset lewat email nanti dipakai). `pagination.php`
dilewati — Filament punya sendiri, dan response paging
`InformasiController` tidak memuat teks Previous/Next.

### KEBALIKAN dari pendekatan Filament — jangan tertukar

| | Filament (fase 75) | Laravel (fase 80) |
|---|---|---|
| Upstream punya `id`? | Ya, tapi tidak lengkap | Tidak sama sekali |
| Pendekatan | override per-kunci di `lang/vendor/` | file utuh di `lang/id/` |
| `vendor:publish` utuh? | **TIDAK** | Boleh, tapi `lang/en/` dibuang |

`lang/en/` ikut ter-publish lalu dihapus: identik dengan bawaan
framework, dan menyimpannya berarti perbaikan upstream di `en` tidak
akan pernah terpakai. Pelajaran yang sama dengan Filament, tapi
kesimpulannya berbeda untuk `id` karena upstream-nya memang tidak ada.
Dicatat di runbook supaya tidak tertukar.

### TEMUAN: tidak ada test yang pernah memeriksa isi pesan validasi

Setelah seluruh terjemahan terpasang, suite **tetap 645 hijau, tidak
satu pun berubah**. Artinya tidak ada satu pun dari 645 test yang pernah
memeriksa isi pesan validasi — semuanya
`assertJsonValidationErrors('field')` yang cuma mengecek kunci field-nya
ada, tidak peduli isinya.

Kebocoran ini bisa bertahan selamanya tanpa ketahuan. Konsisten dengan
peringatan lama di QUICK_CONTEXT soal `assertStatus(422)` yang hijau
karena alasan salah — ini variannya untuk isi pesan.

2 test baru di `ValidasiBahasaTest` menutup celah itu. Yang pertama
assert `not->toStartWith('validation.')`, jadi kalau `lang/id/` terhapus
atau locale berubah, test merah dengan pesan yang langsung menjelaskan
sebabnya.

### Test

**647 passed (1917 assertions)**, naik 2 dari 645.

## fase 79: login pakai username

Commit `1c47719`. Menutup item yang diusulkan 6 Nov saat audit FE
`login_screen`.

### Tiga keputusan

1. **Username bebas**, defaultnya nama asli tanpa spasi, hanya admin
   yang bisa mengubahnya. Sempat dipertimbangkan memakai NIP (sudah
   ada, sudah unique, sudah dipakai sehari-hari) tapi username yang
   terbaca lebih mudah diingat dan diketik di HP.
2. **Email dipertahankan**, tetap NOT NULL. Bukan kredensial login
   lagi, tapi masih dipakai `AbsenTerlambat::toMail()` dan ditampilkan
   di layar profil FE. Membuangnya berarti mengembalikannya lagi saat
   fitur ganti email digarap.
3. **Tidak ada migrasi data lama** — belum ada production.

### Regex pembuang gelar diuji dulu, bukan diasumsikan

`Karyawan::generateUsername()` jadi satu-satunya sumber aturan (dipakai
backfill, form Filament, nanti import Excel): gelar di akhir dibuang,
huruf kecil, hanya huruf dan angka, maksimal 30 karakter, bentrok dapat
angka urut.

Sebelum dipakai membackfill 156 baris, regex-nya dijalankan dulu ke
seluruh nama dummy lewat script sementara. Hasilnya **156 username
unik, nol bentrok**, dan semua pola gelar terbuang tepat: `S.Psi`,
`M.Kom.`, `S.I.Kom`, `S.E.I`, `M.TI.`, `S.Farm`, `S.Ked`, `M.Ak`.
Yang khusus diperiksa dan aman: nama tanpa gelar tidak ikut terpotong
(`Kawaya Waskita`, `Nasab Dabukke`) dan nama berulang tetap utuh
(`Elon Elon Lazuardi`).

Nol bentrok di dummy bukan jaminan untuk data asli — dua "Siti Aminah"
di RS sungguhan sangat mungkin — tapi setidaknya terbukti regex-nya
tidak menciptakan bentrok palsu.

### Auto-isi HANYA saat create

Form Filament mengisi username dari nama lewat `live(onBlur: true)` +
`afterStateUpdated`, dengan guard `$operation !== 'create'`. Saat edit
sengaja tidak: admin yang memperbaiki typo di nama karyawan lama tidak
boleh mengganti username yang sudah dipakai login — karyawan akan
terkunci di luar tanpa tahu sebabnya.

`onBlur`, bukan per-keystroke, karena `generateUsername()` query ke DB
untuk cek bentrok.

### Factory sengaja TIDAK memakai generateUsername()

Memakai `faker->unique()->userName()`. `SimulasiMassalSeeder` membuat
150 karyawan, dan `generateUsername()` per baris berarti 150 query
tambahan plus kemungkinan loop saat bentrok. Username di test tidak
perlu mencerminkan nama.

### TEMUAN: AbsensiSimulasiSeeder mencari karyawan by email hardcode

Tiga test seeder merah karena `beforeEach`-nya mengganti `email` jadi
`username`, padahal `AbsensiSimulasiSeeder:15` mencari
`where('email', 'budi@rsb.com')->firstOrFail()`. Diperbaiki dengan
menyetel keduanya.

Pelajarannya: *login pindah ke username* tidak berarti *email berhenti
dipakai di tempat lain*. Dan seeder yang mengandalkan nilai hardcode
sebagai penanda itu rapuh dengan cara yang sama seperti "deteksi
pengajuan saya lewat cocok nama" di FE — kalau email itu berubah di
`DatabaseSeeder`, seeder ini berhenti bekerja dengan
`ModelNotFoundException` yang tidak menjelaskan apa-apa. Prioritas
rendah (seeder development, bukan jalur produksi).

### TEMUAN BESAR: pesan validasi Laravel tampil sebagai kunci mentah

Output test memunculkan `"username": ["validation.required"]` — dan
ternyata `trans('validation.required')` memang mengembalikan string
kuncinya apa adanya. Locale `id`, dan `lang/id/validation.php` tidak
ada sama sekali.

Artinya **setiap pesan validasi yang sampai ke karyawan berbentuk kunci
mentah**: karyawan yang lupa mengisi alasan cuti melihat
`validation.required` di layar HP-nya. Lebih parah daripada kebocoran
terjemahan Filament (fase 75) karena kena ke 150 pengguna mobile, bukan
ke satu admin.

Beda dari kasus Filament: Laravel memang tidak menyertakan `lang/` sejak
v9 dan tidak punya terjemahan `id` sama sekali, jadi tidak ada
perbaikan upstream yang akan menyusul — tidak perlu pendekatan override
per-kunci, file ini memang harus dirawat sendiri. Dicatat di `todo.md`
beserta daftar 15 aturan yang benar-benar dipakai di API.

### BLOCKER RILIS untuk FE

FE masih mengirim `email` saat login, jadi **tidak ada satu pun
karyawan yang bisa masuk** setelah backend ini dideploy. Item di
`todo-fr.md` statusnya berubah dari "menunggu keputusan backend" jadi
blocker rilis.

### Test

**645 passed (1912 assertions)**, naik 4 dari 641 — semuanya untuk
`generateUsername()`, termasuk dua jalur yang tidak pernah tersentuh
data dummy (penanganan bentrok dan `$kecualikanId` saat edit).

## fase 78: reset password oleh admin, dan index `status` yang menyusul badge

Dua commit kecil, `6007e96` dan `c6dfbbf`.

### Reset password dari panel admin

Jaga-jaga kalau karyawan lupa password.

Dipilih reset oleh admin, **bukan reset lewat email** (mekanisme bawaan
Laravel, tabel `password_reset_tokens` sudah ada sejak awal). Dua
alasan: karyawan RS belum tentu punya atau bisa mengakses email
kerjanya — itu justru alasan di balik item "login pakai username" di
`todo.md` — dan reset lewat email membuka jalur masuk ke akun lewat
alamat yang mungkin tidak lagi dikuasai karyawan (email kantor lama,
email yang dibuatkan HRD). Untuk aplikasi yang mencatat kehadiran,
risiko itu tidak sebanding dengan kemudahannya.

Password dikembalikan ke default yang sama dengan saat karyawan dibuat.
Kolom `password` punya cast `'hashed'`, jadi string mentah otomatis
di-hash — `Hash::make()` manual akan menghasilkan **hash ganda** dan
mengunci karyawan di luar aplikasi. Ada test yang mengunci ini dari dua
arah: nilainya benar-benar ter-hash, dan `Hash::check()` lolos.

Action ditaruh di dalam `ActionGroup` bersama View/Edit, di atas dua
DeleteAction supaya tidak tertukar dengan yang berbahaya. Modal sengaja
**tidak menyebut nilai passwordnya** di layar — panel admin bisa
terlihat orang lain yang lewat, dan admin sudah tahu nilainya.

**Tidak ada pemaksaan ganti password saat login berikutnya.** Itu butuh
kolom baru (`harus_ganti_password`), guard di `AuthController`, dan
layar ganti password di FE yang belum ada — dan tanpa layar itu,
memaksa ganti justru mengunci karyawan di luar aplikasi. Digarap
bersama fitur "ganti email & password" di FE.

Catatan jujur soal test-nya: yang diuji adalah perilaku hash, bukan
bahwa tombolnya ada. Kalau action-nya dihapus dari tabel, test tetap
hijau.

### Index `status` di lima tabel approval

Tindak lanjut langsung dari fase 77. `getNavigationBadge()` menjalankan
`COUNT ... WHERE status = ...` di **setiap page load** panel, dan
kelima tabel approval tidak punya index di kolom itu — hanya `absensi`
yang punya, lewat `(karyawan_id, status)`.

Belum terasa dengan data belasan baris, tapi dengan 150 karyawan
setelah setahun jadi lima full table scan per halaman. Ditambahkan di
`cutis`, `izins`, `lemburs`, `dinas`, `tukar_jadwals`.

### Test

**641 passed (1906 assertions)**, naik satu dari 640.

## fase 77: badge jumlah pengajuan menunggu di menu approval

Commit `aad36e0`. Menutup item "notifikasi admin di panel Filament"
yang dicatat pagi ini — tapi dengan bentuk yang berbeda dari yang
direncanakan.

### Kenapa badge, bukan notifikasi

Rencana awal: kelas notifikasi yang dikirim ke `User` tiap ada
pengajuan masuk, plus `->databaseNotifications()` di
`AdminPanelProvider` (yang ternyata belum pernah diaktifkan).

Dibatalkan setelah memperhitungkan volume. Dengan 150 karyawan,
pengajuan cuti menjelang Lebaran bisa puluhan dalam sehari — dan
lonceng berisi 40 "ada pengajuan baru" sama tidak bergunanya dengan
tidak ada notifikasi sama sekali, karena admin akan berhenti
membacanya. Notifikasi per-kejadian cocok untuk hal yang jarang dan
spesifik (seperti notifikasi TukarJadwal ke karyawan di fase 74); untuk
antrean kerja admin, yang dibutuhkan bukan "ada yang baru" melainkan
"berapa yang menunggu saya".

Badge menjawab itu, tidak bisa membanjir, dan jauh lebih murah: satu
method per Resource, tanpa kelas notifikasi, tanpa infrastruktur baru.

### Implementasi

`getNavigationBadge()` di lima Resource (Cuti, Izin, Lembur, Dinas,
TukarJadwal), memakai `scopePending()` yang sudah ada di
`HasApprovalWorkflow` — jadi TukarJadwal otomatis benar lewat
override-nya sendiri (`menunggu_admin`, bukan `pending`).

Mengembalikan **`null` saat nol, bukan `"0"`** — Filament menyembunyikan
badge-nya, jadi menu yang bersih tetap terlihat bersih. Badge "0" cuma
menambah bising.

**TukarJadwal: yang macet di `menunggu_rekan` sengaja tidak dihitung.**
Belum tentu perlu ditindak — rekannya bisa saja baru dikirimi
notifikasi lima menit lalu. Yang macet berminggu-minggu memang perlu
perhatian admin (ada tombol "Batalkan — rekan tidak respons" untuk
itu), tapi membedakannya butuh filter umur, bukan status. Pekerjaan
lain.

**Izin ikut dipasang** walau izin auto-approve sejak keputusan RS 8 Okt.
`IzinController` menyiratkan masih ada jalur lain yang bisa menghasilkan
status pending ("izin tidak pernah berstatus pending **dari jalur
ini**"), jadi badge-nya akan jarang muncul — dan itu tidak apa-apa,
karena `null` menyembunyikannya.

### Tidak di-scope ke instansi

KEPUTUSAN 9 Nov 2026: RS cuma punya satu instansi, dan tabel `users`
belum punya `instansi_id` sama sekali. Menambah scoping nanti lebih
mudah daripada membongkar kolom yang selalu bernilai sama. Konsekuensi
yang disadari: begitu ada instansi kedua, badge akan menghitung
pengajuan semua instansi.

### Dicatat untuk nanti: index `status`

`getNavigationBadge()` menjalankan lima `COUNT ... WHERE status = ...`
di **setiap page load** panel, dan kelima tabel approval (`cutis`,
`izins`, `lemburs`, `dinas`, `tukar_jadwals`) **tidak punya index di
kolom `status`** — hanya `absensi` yang punya, lewat
`(karyawan_id, status)`.

Tidak terasa sekarang (data belasan baris), tapi dengan 150 karyawan
setelah setahun jadi lima full table scan per halaman. Dicatat di
`todo.md`.

### Test

Tidak ada test baru, dan suite tetap **640 passed**. Perlu dicatat
jujur: **tidak ada test yang menguji badge** — tidak ada yang merender
navigasi panel, jadi 640 hijau cuma berarti tidak ada yang rusak.
Verifikasinya manual lewat panel. Kalau nanti badge dianggap cukup
penting untuk dikunci, perlu test yang memanggil
`XResource::getNavigationBadge()` langsung dengan data pending yang
disiapkan.

## fase 76: `'sakit'` dicabut dari enum `absensi.status` — dead value

Commit `85daf98`. Menutup **Known Gap #5** yang berdiri sejak awal
project.

### Keputusannya

`'sakit'` bukan fitur yang belum dibuat, melainkan nilai mati. Cuti
sakit sudah dicover modul Cuti (jenis "Cuti Sakit" + lampiran surat
dokter), dan `Cuti::afterApprove()` menulis status `'cuti'` ke Absensi,
bukan `'sakit'`. Tidak ada satu pun controller, command, atau seeder
yang pernah menulis nilai itu.

Yang menarik: `AbsensiForm` sudah menuliskan keputusan ini di helper
text-nya sejak lama — *"Cuti sakit sekarang diajukan lewat modul Cuti
(jenis Cuti Sakit), bukan dipilih di sini."* Jadi keputusannya sudah
pernah diambil; yang tidak pernah menyusul cuma enumnya, dan tiga
dokumen yang terus mencatatnya sebagai "perlu diklarifikasi".

### Migration

Diverifikasi sebelum jalan: **0 baris** berstatus `'sakit'`.

Pakai `DB::statement`, bukan `Schema::table()->change()` — doctrine/dbal
tidak menangani perubahan enum MySQL dengan andal.

`down()` mengembalikan enum dengan **urutan nilai persis seperti
semula** (`izin`, `sakit`, `cuti`, ...). Itu bukan kosmetik: MySQL
menyimpan enum sebagai indeks integer, jadi urutan yang berbeda akan
mengubah arti baris-baris lama saat rollback.

### TEMUAN: widget dashboard menampilkan grafik yang menyesatkan

`RekapBulanIni` menghitung `where('status','sakit')->count()` dan
memberinya label di chart — artinya admin selama ini melihat segmen
**"Sakit" yang permanen 0** di dashboard. Bukan sekadar kode mati, tapi
grafik yang salah.

Dihapus beserta labelnya, dan kedua array dipastikan tetap sejajar (7
data, 7 label). Ini bagian yang paling mudah merusak diam-diam: kalau
jumlahnya meleset satu, chart menampilkan angka Cuti dengan label
Dinas, dan tidak ada yang akan menyadarinya karena angkanya tetap
"masuk akal".

### Jejak lain yang dibersihkan

`AbsensiInfolist` (warna + label), `AbsensisTable` (3 tempat: warna,
label kolom, label filter), `AbsensiHariIni` (warna + label).

`AbsensiController::rekap()` ternyata **tidak pernah punya key `sakit`
sama sekali** — jadi angka 0 yang muncul di kartu rekap FE bukan dari
backend yang mengirim nol, melainkan dari model FE yang mengisi default
untuk field yang tidak ada. Konsisten dengan keputusan ini; FE tinggal
mencabut field-nya (dicatat di `todo-fr.md`).

SCHEMA.md, QUICK_CONTEXT.md (Known Gap #5), dan PROJECT_CONTEXT.md
(dua tempat) ikut dibersihkan.

### Dicatat untuk nanti: libur mingguan vs libur nasional

Item baru di `todo.md`, diangkat karena sudah beberapa kali jadi bug
diam-diam di TukarJadwal. Satu kata `libur` dipakai untuk dua hal yang
berbeda sifatnya, dan kode tidak bisa membedakannya:

- Karyawan **umum** tidak punya baris `jadwals` sama sekali di akhir
  pekan (generator bulanan skip hari non-`hari_kerja`), sementara
  karyawan **rotasi** dengan langkah LIBUR mendapat baris
  `jenis='libur'`. Dua keadaan yang secara bisnis sama, terwakili
  berbeda di DB.
- **Libur nasional** justru digenerate eksplisit sebagai
  `jenis='libur'` — jadi baris `libur` bisa berarti libur mingguan
  ATAU libur nasional, dan satu-satunya pembeda ada di tabel lain
  (`hari_liburs`) yang tidak pernah dicek TukarJadwal.
- `approveAndSwap()` **menyerap** baris libur (ditimpa/dihapus), jadi
  karyawan bisa berakhir bekerja di hari libur nasional tanpa ada yang
  memberi tahu siapa pun. Untuk karyawan umum lebih longgar lagi:
  akhir pekannya tidak punya baris, jadi masuk cabang "tidak ada baris
  sama sekali, tinggal dipindah" dan lolos tanpa pengecekan apa pun.
- `PolaRotasi.berlaku_saat_libur_nasional` sudah mengakui kedua hal ini
  berbeda, tapi hanya di generator rotasi.

Semua poin di atas **belum diverifikasi ke source** — itu daftar tempat
yang perlu dibuka, bukan kesimpulan. Perlu sesi tersendiri, karena
jawabannya menentukan bentuk data, bukan sekadar menambah guard. Garap
bersama dua item sekerabat: keputusan "tidak menambahkan cek
jadwal/libur di client" (fase 43) dan temuan tertunda "tombol Ajukan
Tukar/Pindah muncul juga untuk cuti/dinas/libur".

### Test

Tidak ada test baru — tidak ada perilaku baru yang bisa diuji, dan
suite tetap **640 passed (1904 assertions)**. Itu sendiri informasi:
tidak satu pun dari 640 test menyentuh `'sakit'`, yang mengonfirmasi
nilai itu memang tidak pernah dipakai.

## fase 75: modul Informasi/Pengumuman — model, API, dan Filament Resource

Commit `2523c74`. Menutup blocker FE terakhir yang tersisa: tab
"Informasi" di bottom nav `absensi_frontapp` sudah ada sejak 5 Nov
tapi hardcoded empty state, karena backend belum punya apa pun.

Referensi UI dari aplikasi lama (screenshot 9 Nov): kartu dengan
tanggal, judul, dan cuplikan isi, plus kolom pencarian "Cari berita"
di atas. Kolom pencarian itu tidak ada di catatan `todo.md` asli —
baru ketahuan dari screenshot, dan ikut mengubah bentuk endpoint.

### Tabel `informasi` (singular)

instansi_id, judul, isi (text), tanggal_terbit (date), is_aktif,
created_by (nullable → users). Index (instansi_id, is_aktif,
tanggal_terbit) sesuai pola query utama endpoint karyawan.

Nama tabel singular lewat `protected $table`, bukan default
`informasis` — ikut pola instansi/shift/absensi yang memang sengaja
tidak konsisten, dan "informasi" sudah jamak sendiri di bahasa
Indonesia.

Belum ada kolom gambar/lampiran, walau `todo.md` menyebutnya sebagai
kemungkinan. Screenshot menampilkan ikon generik yang SAMA di tiap
kartu, bukan thumbnail — jadi tidak ada indikasi pengumuman punya
gambar sendiri. Menambahkannya nanti cuma satu migration, sementara
memasukkannya sekarang menyeret urusan upload + storage tanpa
kebutuhan yang jelas.

### Endpoint

GET /api/informasi [?q=] [?page=] — 10 per halaman
GET /api/informasi/{id}


Keduanya auto-scoped ke `instansi_id` karyawan yang login (keputusan
9 Nov, konsisten dengan resource lain). Konsekuensi yang disadari:
kalau nanti RS punya lebih dari satu instansi, pengumuman dari pusat
tidak akan terlihat siapa pun kecuali dibuat ulang per instansi.

**Empat keputusan kontrak dengan FE:**

1. **Pencarian di JUDUL saja**, tidak di isi. Mencari di isi bikin
   hasilnya penuh pengumuman yang kata kuncinya cuma lewat di tengah
   paragraf, tanpa petunjuk kenapa baris itu muncul. Ada test yang
   mengunci ("q TIDAK mencari di isi") supaya tidak "dirapikan" jadi
   ikut mencari isi.
2. **List mengirim `ringkasan`** (150 karakter, accessor di model),
   isi penuh hanya di endpoint detail — supaya payload list tidak
   membengkak kalau pengumumannya panjang. Accessor memakai
   `strip_tags()` sebagai pengaman kalau `isi` nanti diisi lewat
   RichEditor; tanpa itu cuplikan bisa terpotong di tengah tag HTML.
3. **Paging 10 per halaman.** Ini satu-satunya modul yang datanya
   menumpuk terus dari tahun ke tahun, jadi sengaja beda dari modul
   lain yang mengembalikan semua record sekaligus
   (`data.records` + `total` tanpa paging).
4. **`tanggal_terbit` format `'d M Y'`**, ikut konvensi FE yang
   sudah dipakai Dinas/Cuti/Jadwal.

**`orderByDesc('id')` sebagai pengurut kedua BUKAN kosmetik.**
`tanggal_terbit` bertipe date, jadi dua pengumuman di tanggal yang
sama urutannya tidak ditentukan — dan urutan tidak stabil bikin baris
yang sama muncul dua kali di halaman berbeda, atau hilang sama
sekali. Kelas bug yang baru ketahuan setelah data menumpuk di
production. Ada test khusus untuk ini.

Informasi non-aktif dan milik instansi lain sama-sama **404** di
`show()`, bukan 403 — supaya tidak membocorkan bahwa id itu ada.

### Filament Resource

`isi` pakai Textarea biasa, bukan RichEditor — screenshot menunjukkan
paragraf polos, dan RichEditor berarti `isi` berisi HTML yang harus
dirender Flutter (butuh paket tambahan di FE).

`created_by` diisi dari `auth()->id()` di
`mutateFormDataBeforeCreate()`, tidak ada di form sama sekali supaya
admin tidak bisa mengaku-aku sebagai orang lain. **Sengaja tidak ada
padanannya di `EditInformasi`** — kolom itu harus tetap menunjuk
pembuat asli, bukan orang terakhir yang mengedit. Ada test untuk
keduanya.

`getPluralModelLabel()` di-override jadi "Informasi" — tanpa itu
Filament menampilkan "Informasis" di menu, judul halaman, dan tombol.
`navigationGroup` = 'Master Data'; tidak benar-benar pas (isinya
konten, bukan data acuan) tapi grup baru berisi satu menu lebih
mengganggu daripada penempatan yang kurang tepat. Pindahkan kalau
nanti notifikasi admin digarap dan ada penghuni kedua.

### TEMUAN: terjemahan Filament `id` tidak lengkap

Kolom `is_aktif` menampilkan
`filament-tables::table.columns.icon.boolean.true` alih-alih ikon
centang. Locale aplikasi `id`, dan terjemahan Indonesia bawaan
Filament tertinggal dari versi Inggrisnya (125 kunci di `en`, 113 di
`id`). Publish percobaan tidak memperbaiki apa pun — file yang
tersalin sama persis dengan yang sebelumnya dibaca dari `vendor/`,
sudah di-revert.

**BUKAN bug resource ini** — ada 11 `IconColumn` lain di 8 resource
yang kena hal yang sama, dan `filament-tables` cuma 1 dari 4 paket
yang punya kunci sendiri. Perlu audit menyeluruh, bukan tambal
per-kolom. Dicatat di `todo.md` dengan tiga opsi beserta
konsekuensinya.

### Lanjutan: terjemahan ditambal (commit `9776a10`)

Audit menyeluruh lewat `scripts/cek-terjemahan.php` (dibuat di commit
ini): **41 kunci hilang** — panels 5, forms 29, tables 7, actions 0.
Selisih `=>` mentah yang terukur sebelumnya (74) ternyata ikut
menghitung baris array bersarang, bukan kunci sesungguhnya.

**Opsi keempat yang tidak ada di daftar awal, dan itu yang dipilih:**
file override di `lang/vendor/` yang HANYA berisi kunci yang hilang,
bukan hasil `vendor:publish` utuh.

Ini berangkat dari koreksi atas premis opsi 1. Catatan awal menulis
"`lang/vendor/` tidak ikut terupdate saat `composer update`, jadi harus
diulang tiap upgrade" — benar, tapi menyembunyikan hal yang lebih
penting: begitu SELURUH file tersalin, Filament berhenti membaca
terjemahan bawaan untuk paket itu **selamanya**, termasuk perbaikan di
versi berikutnya. Jadi opsi 1 bukan "lengkapi sekali lalu selesai",
tapi "ambil alih perawatan ~790 kunci permanen".

Yang membuat opsi 4 mungkin: Laravel menggabungkan file di
`lang/vendor/` ke atas terjemahan paket **per-kunci**
(`FileLoader::loadNamespaceOverrides` → `array_replace_recursive`),
bukan mengganti per-file. Ini **diverifikasi dulu, tidak diasumsikan** —
file percobaan berisi satu kunci, lalu dicek bahwa kunci itu memakai
terjemahan kita sementara kunci lain di file yang sama tetap terbaca
dari paket. Hasilnya: 41 kunci ditambal, 790 sisanya tetap ikut
upstream.

Sinyal yang ikut mendukung: `filament-actions` selisihnya 0. Terjemahan
`id` bukan ditinggalkan, cuma tertinggal di sebagian paket — artinya
upgrade berikutnya memang berpeluang membawa perbaikan gratis, dan
publish utuh akan membuangnya.

`scripts/cek-terjemahan.php` membandingkan `en` vs `id` langsung di
`vendor/` dan mencetak kunci yang hilang per paket, supaya audit setelah
upgrade Filament murah. Script ini membaca paket, bukan override kita,
jadi daftarnya selalu lengkap — bandingkan manual dengan isi
`lang/vendor/`. Cara pakai di `runbook.md`.

### Sekalian: runbook dipangkas dan diperbaiki

Dibuang: dua blok arsip `make:model`/`make:filament-resource` (~60
baris, semua sudah lama jadi), satu command nyasar yang tidak ada
hubungannya dengan project, template prompt yang sudah tercakup
QUICK_CONTEXT, satu section kosong, dan beberapa command umum yang
bukan pengetahuan project.

Dipertahankan meski panjang: peringatan `afterApprove()` massal dan SQL
backfill KuotaCuti — keduanya berisi pengetahuan yang bisa merusak data
production kalau hilang, dan keduanya baru dipakai saat deploy pertama.

**BUG DITEMUKAN DI PROSEDUR: SQL backfill KuotaCuti sudah tidak akurat.**
Ketiga query ditulis di fase 42, sebelum kolom `kuota_cutis.semester`
ada. Unique-nya sekarang 4 kolom, jadi query lama menggabungkan dua
semester jadi satu baris — angka `terpakai` salah untuk setiap jenis
cuti `periode_kuota = 'semesteran'`. Tidak pernah ketahuan karena
prosedur ini memang belum pernah dijalankan (belum ada production).

Ketiganya diperbaiki dengan menyalin logika `JenisCuti::semesterDari()`
ke SQL (`0` untuk tahunan, bulan 1–6 = semester 1, 7–12 = semester 2).
SQL tidak bisa memanggil method PHP, jadi ini duplikasi yang disengaja
dan sudah ditandai di runbook: kalau `semesterDari()` berubah, ketiga
query harus ikut.

Dua hal yang diverifikasi ke source sebelum menulis ulang, bukan
ditebak dari nama kolom: batas semester (`JenisCuti::semesterDari()`
baris 45) dan perlakuan `default_kuota` untuk baris semesteran
(`KuotaCuti::pastikanUntuk()` — dipakai apa adanya, tidak dibagi dua).

Catatan yang muncul dari situ dan belum terjawab: jenis cuti semesteran
dengan `default_kuota = 12` berarti 12 hari PER SEMESTER, total 24
setahun. Kemungkinan memang disengaja, tapi tidak ada konfirmasinya di
dokumen manapun — kalau nanti ada jenis cuti semesteran yang
benar-benar dipakai RS, pastikan dulu ke pihak RS. Masuk kategori yang
sama dengan `is_cuti_bersama`: keputusan bisnis, bukan kerja teknis.

### Test

15 test API + 2 test Resource.
Suite: **640 passed (1904 assertions)**, naik dari 623/1857.

## fase 74: notifikasi TukarJadwal untuk karyawan — tiga titik alur, plus `karyawan_id` di riwayat API

Dua commit: `16acdbd` (notifikasi) dan `d18f93c` (kontrak API).
Keduanya menutup item yang dicatat saat audit FE 6 Nov 2026, dan
yang pertama adalah blocker untuk perombakan navigasi di frontend.

### Notifikasi TukarJadwal — dibuat dari nol

Sebelum ini `app/Notifications/` cuma berisi `AbsenTerlambat` dan
`BelumAbsen`. TukarJadwal tidak pernah memanggil `notify()` sedikit
pun di jalur manapun: rekan tujuan tidak punya cara tahu ada
pengajuan menunggu dijawab kecuali membuka layar Menunggu Respon
sendiri, dan pengaju tidak pernah diberi tahu hasilnya.

Tiga kelas, channel `['database']` saja:

| Kelas | Penerima | Kapan |
|---|---|---|
| `TukarJadwalDiajukan` | rekan tujuan | pengajuan tukar masuk |
| `TukarJadwalDiresponRekan` | pengaju | rekan setuju/tolak |
| `TukarJadwalDiproses` | kedua pihak | admin approve/tolak/batalkan |

Mail sengaja TIDAK dipakai, beda dari `AbsenTerlambat`: email
karyawan RS belum tentu valid (itu justru alasan di balik item
"login pakai username" di todo), dan notifikasi ini sifatnya minta
tindakan cepat, bukan arsip.

Mode pindah tidak punya rekan — tidak ada notifikasi saat ajukan,
dan hanya pengaju yang diberi tahu hasilnya. `TukarJadwalDiproses`
sudah aman terhadap `karyawan_tujuan_id` null, ada test-nya.

### Keputusan penempatan hook (tiga, semuanya punya alasan)

**1. Hook "diajukan" di controller, BUKAN di model event `created`.**
Factory dan `SimulasiMassalSeeder` juga membuat baris TukarJadwal —
kalau dipasang di model event, seeding memuntahkan notifikasi massal
ke ratusan karyawan dummy.

**2. Notifikasi hasil admin dikirim DI LUAR `DB::transaction()` di
`approveAndSwap()`, bukan di dalam `afterApprove()`.** Kalau swap
gagal di tengah (`TukarJadwalKonflikException`), transaksi rollback
tapi notifikasi yang terlanjur terkirim tidak bisa ikut ditarik.
Bentuk method diubah dari `return DB::transaction(...)` jadi
`$berhasil = DB::transaction(...)` + kirim notifikasi + `return`.
Ada test yang mengunci ini ("approve GAGAL karena konflik: tidak ada
notifikasi terkirim sama sekali") — kalau nanti ada yang memindahkan
pemanggilannya ke dalam transaksi, test itu yang merah duluan.

**3. `reject()` di-override di `TukarJadwal`, bukan ditambahi di
`HasApprovalWorkflow`.** Trait itu dipakai 5 model (Cuti, Izin,
Lembur, Dinas, TukarJadwal) dan notifikasi ini khusus TukarJadwal.
Isinya menduplikasi trait, bukan `parent::` (trait tidak bisa
dipanggil begitu) — konsekuensinya kalau trait berubah, override ini
tidak ikut. Diterima karena isi `reject()` di trait cuma satu
`update()` empat kolom.

Diverifikasi lewat `findstr` bahwa ketiga jalur admin
(`approveAndSwap`, `reject`, `batalkanOlehAdmin`) cuma dipanggil dari
`TukarJadwalsTable.php` — tidak ada action kedua di halaman View yang
terlewat. Ini kelas celah yang sama dengan bug EditAction tanpa guard
di fase 25.

### Bentuk `data` — satu `tipe` untuk ketiganya

`data['tipe']` sengaja satu nilai `'tukar_jadwal'` untuk ketiga
kelas, detail kejadian disimpan di field terpisah `'aksi'`
(`diajukan`/`disetujui_rekan`/`ditolak_rekan`/`approved`/`rejected`/
`dibatalkan_admin`), plus `'tukar_jadwal_id'`. Alasannya
`NotifikasiController` generik dan FE memilih ikon/warna dari `tipe`
— menambah enam nilai `tipe` baru memaksa enam cabang baru di FE.
Ada test yang mengunci nilai ini.

**Belum diverifikasi di FE:** apakah `NotifikasiScreen` punya
`default` di switch ikon/warna `tipe`. Nilai `'tukar_jadwal'` belum
pernah ada sebelumnya; kalau tidak ada `default`, bisa ikon kosong
atau crash. Satu-satunya hal yang masih bisa menggagalkan fitur ini
di device.

### TEMUAN: `TukarJadwalFactory` memaksa `status = 'menunggu_admin'`

Lima dari sepuluh test baru merah di percobaan pertama dengan
"Pengajuan ini bukan lagi tahap menunggu respon rekan." Sebabnya
factory mengisi `status` eksplisit, dan hook `creating` di model cuma
mengisi kalau masih kosong (`if (! $tukarJadwal->status)`) — jadi
nilai factory menang.

Artinya baris TukarJadwal mode tukar yang lahir dari factory selalu
berada di tahap yang mustahil di dunia nyata (mode tukar seharusnya
lahir `menunggu_rekan`). Tidak merusak test lama karena semuanya
memang langsung menguji `approveAndSwap()`, tapi konsekuensinya
**tidak ada satu pun test lama yang pernah melewati jalur
`menunggu_rekan` lewat factory**. Ditutup sementara dengan mengisi
`'status' => 'menunggu_rekan'` eksplisit di helper test baru.
Membersihkan factory-nya ditunda — berisiko membuat test lama merah,
lebih baik jadi perubahan terpisah.

### `karyawan_id` di `formatTukarJadwal()` (commit `d18f93c`)

`riwayat()` cuma mengirim nama karyawan, dan FE memakai pencocokan
nama itu untuk memutuskan "ini pengajuan saya sendiri" — yang
menentukan tombol batal muncul atau tidak. Dua karyawan bernama sama
persis bikin tombol batal muncul di pengajuan orang lain. Ditambahkan
`karyawan_id` di `jadwal_asal` dan `jadwal_tujuan`; field lama tetap
ada, jadi FE yang belum diupdate tidak pecah.

### Lanjutan: notifikasi saat pengaju membatalkan sendiri (commit `c4b3e11`)

Titik keempat yang terlewat dari rencana awal. Rekan tujuan sudah
dapat `TukarJadwalDiajukan`, lalu pengaju membatalkan lewat
`DELETE /api/tukar-jadwal/{id}` dan rekan membuka layar Menunggu
Respon yang kosong — persis keluhan yang bikin lonceng + badge itu
ada.

`TukarJadwalDibatalkanPengaju` dikirim di KEDUA status yang boleh
dibatalkan, dengan pesan berbeda. Rencana awal cuma `menunggu_rekan`,
diperluas setelah membaca ulang `batalkan()`: status `menunggu_admin`
untuk mode tukar berarti rekan **sudah menyetujui** dan sedang
menunggu jadwalnya berubah, jadi pembatalan di tahap itu justru lebih
mengganggu daripada di tahap sebelumnya. Mode pindah tidak mengirim
apa pun.

**Dua hal halus di urutan eksekusi `batalkan()`:**

1. Objek notifikasi dibuat **sebelum** `delete()`. Setelah barisnya
   hilang, `karyawanTujuan`/`shiftAsal` tidak bisa di-load lagi dan
   `labelJadwalAsal()` kehilangan datanya. Model yang sudah di-delete
   tetap memegang atribut dan relasi yang sudah ter-load di memori,
   jadi `toDatabase()` tetap jalan. Ada test yang mengunci ini
   ("notifikasi pembatalan tetap punya label jadwal meski barisnya
   sudah dihapus") — kalau ada yang memindahkan pembuatan objeknya ke
   setelah penghapusan, test itu merah.
2. `notify()` dipanggil **sesudah** `delete()`, supaya rekan tidak
   pernah diberi tahu kalau penghapusannya ternyata gagal.

Status di-snapshot ke properti `$statusSaatDibatalkan`, bukan dibaca
dari `$tukarJadwal->status` saat `toDatabase()` — barisnya sudah
dihapus saat notifikasi diproses.

**KEPUTUSAN: `tukar_jadwal_id` tetap dikirim walau barisnya sudah
hilang.** Tiga opsi dipertimbangkan (tetap kirim / kirim null / tidak
kirim sama sekali). Dipilih tetap kirim: bentuk `data` seragam di
ketujuh aksi, dan FE lebih aman mengecek "ada isinya tapi mungkin
sudah hilang" daripada menemukan field yang kadang ada kadang tidak.
Konsekuensinya kalau nanti notifikasi dibuat bisa di-tap untuk
membuka detail, yang satu ini akan 404 — sudah dicatat di
`todo-fr.md`.

4 test tambahan, total 14 di `TukarJadwalNotifikasiTest`.
Suite: **623 passed (1857 assertions)**.

### Dicatat untuk nanti

- **Notifikasi admin di panel Filament** belum ada, di kelima modul
  approval. `->databaseNotifications()` juga belum pernah
  diaktifkan di `AdminPanelProvider`. Sengaja tidak dikerjakan di
  sini: bukan blocker siapa pun, dan mengerjakan TukarJadwal saja
  bikin tidak konsisten dengan 4 modul lain. Lihat `todo.md`.
- **Dicatat di `todo-fr.md`:** `NotifikasiScreen` belum pernah melihat
  `tipe: 'tukar_jadwal'` — perlu dicek apakah switch ikon/warna punya
  cabang `default`. Satu-satunya hal yang masih bisa menggagalkan
  fitur ini di device. Sekalian dicatat bahwa blocker untuk mencabut
  lonceng + badge di `TukarJadwalScreen` sudah hilang, jadi
  perombakan navigasi FE yang tertahan sejak 6 Nov bisa jalan.
- **Nilai `data['tipe']` di notifikasi lama tidak pernah diuji** —
  helper test memakai `'warning'`, produksi mengirim `'terlambat'`.
  Lihat `todo.md`.

### Test

10 test baru di `tests/Feature/TukarJadwalNotifikasiTest.php`.
Suite: **619 passed (1847 assertions)**, naik dari 609/1818.

## fase 73: TukarJadwal × rotasi beda tanggal — form admin menyusul fix fase 71, pesan error diperjelas, preview konflik

Tiga perbaikan berurutan di form Filament (`TukarJadwalForm.php`),
ditemukan saat verifikasi manual fix fase 71 lewat panel admin —
fase 71 asli cuma menutup `TukarJadwalController::ajukanTukar()`
(API) dan `TukarJadwal::approveAndSwap()` (model), form create
Filament ketinggalan. Commit `f375146`, `68b2131`, dan satu lagi
(preview placeholder, commit sesi ini).

### BUG DITEMUKAN & DIPERBAIKI: `tanggal_baru` (mode Pindah) tidak punya `minDate()`/`maxDate()`

Ditemukan nggak sengaja pas nguji percobaan pewarnaan kalender yang
akhirnya dibatalkan (lihat bawah): admin bisa navigasi kalender
"Pindah ke tanggal" ke bulan manapun, termasuk jauh di luar jendela
`RENTANG_BULAN_SEBELUM`/`RENTANG_BULAN_SESUDAH` (-1/+3 bulan dari
hari ini). `tanggalJadwalMap()` untuk bulan di luar jendela itu
selalu kosong total, dan `disabledDates()` jadi array kosong (karena
`reject()` di collection kosong tetap kosong) — bukan cuma soal
visual, SEMUA tanggal di bulan itu kelihatan "bisa diklik" padahal
sama sekali belum ada data.

Lebih parah: `rule()` validasi server-side ikut lolos diam-diam.
Kondisi lama `if ($existing && $existing->jenis !== JENIS_LIBUR)`
cuma menolak kalau ADA baris Jadwal yang bukan libur — kalau
`$existing` null (tidak ada Jadwal SAMA SEKALI di tanggal itu, beda
dari "libur" yang beneran ada barisnya), validasi dianggap lolos.
Admin bisa submit pindah ke tanggal yang jadwalnya belum pernah
digenerate sama sekali.

Fix: `minDate()`/`maxDate()` ditambah ke `tanggal_baru` (pola sama
dengan `tanggal_pengajuan`/`tanggal_tujuan_pengajuan`), dan `rule()`
sekarang menolak baik `$existing` null maupun `$existing` yang
bukan libur (`if (! $existing || $existing->jenis !== JENIS_LIBUR)`).

Test lama "bisa membuat pengajuan mode pindah sendiri dengan data
valid" ikut diperbaiki — fixture-nya selama ini numpang di bug yang
sama (`tanggal_baru` nggak pernah dibuatkan baris Libur, kebetulan
lolos karena `$existing` null dianggap valid).

### BUG DITEMUKAN & DIPERBAIKI: form admin (mode Tukar) belum ikut fix fase 71

`rule()` di `karyawan_tujuan_filter` masih pakai `exists()` biner
buat cek konflik jadwal di tanggal pasangan — persis masalah yang
sudah ditutup di `ajukanTukar()` (commit `68bef8f`), tapi tidak ikut
diupdate di form Filament ini. Akibatnya pengajuan yang seharusnya
valid (sisi existing-nya LIBUR) ikut ditolak lewat panel admin,
padahal API karyawan sudah benar menerimanya sejak fase 71. Fix:
pola per-baris yang sama (`first()`, cek `jenis`, LIBUR lolos &
diserap saat approve, KERJA tetap ditolak) dipasang di sini juga.

Sempat salah curiga sebagai bug baru untuk satu kasus manual
(Adiarja↔Daruna) — dikonfirmasi lewat Tinker: pengaju punya baris
`piket` (shift kerja beneran, bukan libur) sendiri persis di
tanggal tujuan. Validasinya BENAR menolak, sesuai batasan "dua sisi
bentrok kerja tetap ditolak" dari fase 71. Bukan bug, cuma perlu
diverifikasi.

### Pesan error diperjelas

Pesan generik ("salah satu karyawan sudah punya jadwal KERJA
sendiri di tanggal pasangannya") diganti eksplisit — menyebut nama
karyawan, jenis jadwal, shift, dan tanggal yang bentrok, termasuk
kedua sisi sekaligus kalau dua-duanya bentrok. Dikonfirmasi di
browser: "Agus Pranowo sudah punya jadwal piket (shift malam) di
tanggal 14 Nov 2026; Elon Elon Lazuardi sudah punya jadwal piket
(shift pagi) di tanggal 08 Nov 2026."

### Fitur baru: preview konflik sebelum submit

`Placeholder::make('preview_konflik_tukar')` — reaktif begitu
`jadwal_id` dan `jadwal_tujuan_id` dua-duanya terisi (mode tukar),
reuse persis logic `rule()` (nggak ada drift antara preview dan
validasi beneran). 🟢 kalau nggak ada konflik terdeteksi, 🔴 +
detail spesifik kalau ada. Disclaimer eksplisit ("Kemungkinan") —
preview, bukan jaminan, validasi beneran tetap di `rule()`.

Murni Filament reaktif, TIDAK pakai Alpine.js — pelajaran dari dua
percobaan pewarnaan kalender "Pindah ke tanggal" yang DIBATALKAN di
sesi sebelumnya (`extraAlpineAttributes()`/`extraInputAttributes()`
Filament nggak konsisten nempel ke DOM node yang sama, `$el` scope
meleset dari `<input>` yang beneran dipakai Flatpickr; dicoba patch
config Flatpickr lalu observe DOM langsung, dua-duanya gagal).
Diganti penanda teks biasa untuk item itu (item todo.md lama
dihapus, lihat catatan di bawah).

**KEPUTUSAN: tidak diterapkan ke frontend** (absensi_frontapp) —
dipertimbangkan tapi ditolak, konsisten keputusan fase 70 (menu
Absen): menduplikasi logic konflik ke Dart adalah kelas masalah
single-source-of-truth yang sama dengan `KuotaCuti::sisaUntuk()`
(fase 26) dan `Shift::jamMasukString()` (fase 14/27). FE cukup
merelay pesan error backend yang sudah diperjelas apa adanya.

### Test

3 test baru di `TukarJadwalResourceTest`: pindah ke tanggal jauh di
luar jendela (tidak ada Jadwal sama sekali) → ditolak 422;
`minDate`/`maxDate` `tanggal_baru` ikut jendela Jadwal karyawan
pengaju; admin bisa membuat pengajuan tukar beda tanggal lewat form
kalau sisi existing libur (regression guard fase 71 untuk form
admin, bukan cuma API).

Full suite: **609 test passing (1818 assertions)** — naik dari 605.

### Item todo.md ditutup

"Kalender Pindah ke tanggal tidak punya indikator visual" dihapus —
percobaan coloring dibatalkan, tapi 2 bug fungsional yang ketemu
selagi nyoba (minDate/maxDate hilang, form admin belum ikut fase 71)
sudah ditutup, lebih berharga dari fitur visual yang dicari semula.

## fase 72: tolak tanggal lewat untuk Izin & Lembur + cleanup Known Gap basi

Menutup item `todo-fr.md` "Izin & Lembur belum dicek apakah bisa
diajukan untuk tanggal yang sudah lewat" — Cuti/Dinas (fase 23) dan
TukarJadwal (commit `1211100`) sudah aman duluan, dua modul ini belum
pernah diperiksa sama sekali. Commit `6ba3003`.

### Perubahan

`IzinController::ajukan()` & `LemburController::ajukan()`: rule
`tanggal` ditambah `after_or_equal:today`, pola yang sama dengan
modul approval lain. Untuk Izin, sempat dipertimbangkan dibatasi lebih
ketat ke hari ini saja (sifatnya darurat/insidental, bukan
direncanakan) — **KEPUTUSAN:** tetap `after_or_equal:today` seperti
modul lain, tidak dipersempit, karena tidak ada alasan operasional
kuat untuk melarang pengajuan izin untuk besok (mis. sudah tahu ada
keperluan besok pagi, ingin ajukan malam ini).

### Cleanup: 2 item Known Gap di `QUICK_CONTEXT.md` ternyata sudah basi

Ditemukan saat menelusuri daftar "lubang murah" yang tersisa — dua
item ternyata sudah selesai di sesi lain tanpa `QUICK_CONTEXT.md` ikut
dirapikan:
- Known Gap #9 (`LaporanBulananExport::$nomor` dynamic property) —
  `protected int $nomor = 0;` sudah dideklarasikan eksplisit.
- Known Gap #10 (`navigationGroup = 'Laporan'` belum lengkap) — sudah
  diterapkan ke ketiga halaman laporan (`LaporanPresensi`,
  `RekapBulananPresensi`, `RekapPelanggaranPresensi`).

Kedua item dihapus dari daftar tanpa perubahan kode.

### Fix test flaky yang ketemu sekalian

- `IzinControllerTest` & `LemburControllerTest`: semua test pakai
  tanggal hardcode `2026-08-01`, yang sudah lewat per hari ini — gagal
  422 `validation.after_or_equal` begitu rule baru dipasang. Pola yang
  sama dengan "tanggal hardcode = bom waktu" (fase 14, fase 26). Fix:
  `$this->travelTo(Carbon::parse('2026-07-25 08:00:00'))` di
  `beforeEach` kedua file.
- `AbsensiResourceTest` "akumulasi bulanan ... menjumlahkan menit
  terlambat sebelumnya": anchor tanggal pakai `today()` dan
  `today()->startOfMonth()->addDays(2)` — kebetulan jatuh di tanggal
  yang sama tiap tanggal 3 tiap bulan (hari eksekusi test ini), bikin
  dua baris Absensi collide di unique constraint
  `(karyawan_id, tanggal)` yang sudah ada sejak fase 27 batch A.
  Bukan regresi dari perubahan Izin/Lembur — murni kebetulan tanggal
  eksekusi. Fix: `travelTo('2026-08-15')` di awal test, supaya tidak
  bergantung tanggal hari ini lagi.

### Test

Tidak ada test baru ditambahkan — perubahan ini murni validasi 1 rule
di 2 controller, sudah dicakup pola `after_or_equal` yang sama seperti
modul lain. 3 test lama diperbaiki (2 file `travelTo` baru, 1 anchor
tanggal diperbaiki).

Full suite: **605 test passing (1802 assertions)**, tidak ada regresi.

## fase 71: TukarJadwal × rotasi beda tanggal — konflik diperhalus jadi per-baris, bukan exists() biner

Menutup item todo.md "Tukar jadwal beda hari gagal untuk karyawan rotasi"
(penyebabnya sudah dipersempit sejak commit `e4eb53b`/`1211100`). Commit
`68bef8f`.

### Akar masalah

Desain rotasi individu (fase 65) bikin setiap karyawan rotasi punya baris
Jadwal di SETIAP hari, termasuk hari liburnya sendiri. Akibatnya
`$konflikAsal`/`$konflikTujuan` di `ajukanTukar()` — yang cuma cek
`exists()` biner — SELALU match begitu dua karyawan rotasi coba tukar
beda tanggal, kecuali kebetulan tanggal pasangannya adalah hari libur
pengaju/rekan. Bukan bug di validasinya sendiri (logicnya konsisten sejak
fase 11) — ini konsekuensi struktural yang belum pernah dibahas
implikasinya ke modul TukarJadwal beda tanggal.

### KEPUTUSAN (opsi C revisi, dari 3 opsi yang dipertimbangkan: A —
longgarkan definisi konflik + swap 4-baris; B — terima sebagai
keterbatasan, perjelas pesan saja; C — serap baris libur pasangan)

Tukar beda tanggal diizinkan kalau baris existing di tanggal pasangan
berjenis **LIBUR** — baris itu diserap (dihapus) saat approve, karena
baris hasil swap jadi representasi final tanggal itu, konsisten dengan
pola "libur boleh diserap" yang sudah ada di mode Pindah sejak fase
50/66. Kalau baris existing-nya shift **KERJA**, tetap ditolak seperti
sebelumnya — menghilangkan cover shift orang lain tanpa ketahuan siapa
pun bukan sesuatu yang aman diotomatisasi lewat fitur tukar 2-arah ini.

Opsi A (swap 4-baris, benar-benar memindah kepemilikan tanggal di kedua
sisi) dipertimbangkan tapi ditolak: risiko regresi jauh lebih tinggi ke
`approveAndSwap()` yang sudah stabil sejak fase 65-66 untuk karyawan
umum, dan kompleksitas testing naik signifikan. Opsi C dipilih karena
scope perubahannya kecil (varian tambahan, bukan rewrite) dan hasil
akhirnya — "jadwal karyawan hari itu berubah" — sudah cukup menjawab
kebutuhan riil.

### Perubahan

**`ajukanTukar()` (controller):** konflik sekarang dicek per baris
(`first()`, bukan `exists()`) — baris libur di tanggal pasangan lolos,
baris kerja tetap ditolak dengan pesan eksplisit "jadwal KERJA sendiri"
(sebelumnya pesan generik "sudah punya jadwal sendiri").

**`approveAndSwap()` (model):** re-cek ulang di dalam transaksi dengan
`lockForUpdate()` — menutup race condition antara ajukan → approve
(baris yang tadinya libur bisa saja sudah berubah jadi kerja lewat
`jadwal:generate-rotasi --overwrite-generate` di antaranya). Baris libur
yang mau diserap diperiksa dulu tidak sedang dipakai pengajuan
tukar/pindah lain yang masih aktif (`menunggu_rekan`/`menunggu_admin`) —
kalau iya, approve ditolak dan diminta selesaikan pengajuan itu dulu.
Kalau lolos semua cek, baris libur dihapus sebelum swap `karyawan_id`
dijalankan.

### BUG DITEMUKAN & DIPERBAIKI (ketahuan dari test regression tukar
tanggal sama)

Versi awal query re-cek `existingDiTujuan`/`existingDiAsal` cuma
exclude SATU id masing-masing (`jadwalB->id` di query pertama,
`jadwalA->id` di query kedua). Untuk kasus `tanggalA == tanggalB`
(tukar tanggal sama — jalur lama & paling umum dipakai karyawan umum),
`jadwalA` ikut ter-match sebagai "existing" di query pertama terhadap
dirinya sendiri — karena bukan libur, approve gagal false-positive untuk
skenario yang sebelumnya selalu berhasil. Fix: exclude KEDUA id
(`whereNotIn('id', [$jadwalA->id, $jadwalB->id])`) di kedua query.

### Exception domain, konsisten dengan pola Cuti fase 22

`\Exception` generik diganti `TukarJadwalKonflikException` baru
(`app/Exceptions/`) di seluruh `approveAndSwap()`, `responRekan()`, dan
`batalkanOlehAdmin()` — pola yang sama dengan `KuotaCutiTidakCukupException`
(fase 22). `TukarJadwalsTable` action approve sekarang catch exception
ini dan tampilkan `Notification::danger()` dengan pesan asli, bukan
membiarkan 500 mentah sampai ke admin.

### Test

Baru di `TukarJadwalControllerTest`/`TukarJadwalResourceTest`:
- `ajukanTukar` beda tanggal, sisi sendiri/rekan libur → diterima (2 test)
- `ajukanTukar` beda tanggal, kedua sisi kerja → ditolak 422 (2 test)
- `approveAndSwap`: libur diserap, `sumber=manual` di kedua baris hasil
- `approveAndSwap`: baris libur dipakai pengajuan lain → ditolak, rollback
  penuh (tidak ada yang berubah, status tetap `menunggu_admin`)
- `approveAndSwap`: baris libur berubah jadi kerja sejak pengajuan dibuat
  (simulasi race) → ditolak
- Regression: tukar tanggal sama (karyawan umum) tetap jalan seperti
  sebelumnya — inilah yang menangkap bug exclude-id di atas

Full suite: **605 test passing (1802 assertions)** — naik dari 601.

### Belum dikerjakan

Kedua sisi sama-sama shift kerja di tanggal pasangan tetap ditolak —
butuh pihak ketiga menutup shift yang ditinggalkan, di luar scope tukar
2-arah. `todo.md` item ini ditutup sebagian; dicatat kalau RS nanti
butuh skenario itu, perlu keputusan desain terpisah (kemungkinan
melibatkan pihak ketiga eksplisit di alur pengajuan, bukan sekadar
pelonggaran validasi).

## fase 70: GenerateJadwalBulanan generate baris libur mingguan eksplisit (opsi A)

Menutup item todo.md "Keputusan arsitektur — libur mingguan karyawan umum
gak punya baris Jadwal". **KEPUTUSAN: opsi A** — konsisten dengan rotasi
yang sudah punya baris eksplisit untuk hari liburnya sendiri, dan supaya
"Pindah Tanggal" TukarJadwal punya tanggal tujuan valid untuk karyawan
umum (sebelumnya nyaris tidak kepake, cuma berlaku ke libur nasional).

### Perubahan

`GenerateJadwalBulanan`: cek "bukan hari kerja pola shift" (dulu `skip`,
`$stat['skip_libur_mingguan']`) sekarang generate baris `Jadwal` eksplisit
(`jenis=libur`, `shift_id=null`) seperti halnya libur nasional. Stat
dipecah jadi `dibuat_libur_nasional` / `dibuat_libur_mingguan` (sebelumnya
cuma `dibuat_libur` untuk nasional saja), tabel output disesuaikan.

### BUG DITEMUKAN & DIPERBAIKI (bukan cuma soal opsi A): RekapHarian salah
label baris libur nasional sebagai libur_personal

Diaudit sebagai bagian dari perubahan ini: `RekapHarian` cek #2 menandai
SEMUA baris `jenis=libur` sebagai `libur_personal` tanpa melihat sumbernya.
Ini sudah salah sejak sebelum opsi A — begitu `GenerateJadwalBulanan` sudah
pernah jalan dan membuat baris libur nasional eksplisit (cek #4 di command
itu, sudah ada dari awal), `RekapHarian` yang jalan belakangan akan
melabelinya `libur_personal`, bukan `libur_nasional`. Stat `libur_nasional`
di bawahnya cuma pernah kena untuk tanggal yang `GenerateJadwalBulanan`
BELUM pernah dijalankan (jalur lama, generate `Absensi` langsung).

Fix: cek #2 sekarang mengecek `HariLibur::meliburkan()` dulu untuk
tanggal itu sebelum memutuskan kategorinya — `libur_nasional` kalau match
HariLibur, `libur_mingguan` kalau karyawan umum dan tidak match, sisanya
(rotasi) tetap `libur_personal` seperti sebelumnya.

### Titik yang diaudit tapi TIDAK disentuh (sudah aman)

- `Karyawan::shiftYangDiharapkanPada()` — untuk karyawan umum, baris
  `jenis=libur` eksplisit (baru) dan fallback `KaryawanShift` +
  `adalahHariKerja()` (lama, kalau baris belum ada) sama-sama berujung
  `return null` untuk hari yang sama. Hasil akhir tidak berubah, jadi
  `PengingatBelumAbsen`/`PengingatBelumAbsenPulang` otomatis tidak
  terdampak.
- `GenerateJadwal.php` (halaman admin) — `notifikasiHasil()` cuma
  menampilkan `Artisan::output()` mentah, otomatis ikut berubah mengikuti
  tabel command tanpa perlu disentuh.

### Test

`GenerateJadwalBulananTest`: test lama "skip tanggal yang bukan hari
kerja pola shift (libur mingguan)" diganti "generate jadwal libur
eksplisit untuk hari yang bukan hari kerja (libur mingguan)" — sekarang
mengunci bahwa baris DIBUAT (`jenis=libur`, `shift_id=null`), bukan
tidak ada baris sama sekali.

Full suite: 592 test passing (1769 assertions) — naik dari 592 (1763)
sebelumnya (soal jumlah assertion naik meski jumlah test sama: test yang
diganti punya assertion lebih banyak dari versi lama).

Diverifikasi juga lewat `migrate:fresh --seed` + `SimulasiMassalSeeder`:
9265 baris Absensi, audit `tipe_jadwal` & `menit_terlambat`/
`melebihi_toleransi_bulanan` 0 salah.

## fase 69: gabung grup menu "Manajemen Shift" & "Manajemen Rotasi"

Menutup item todo.md "Shift Karyawan Umum & Shift Karyawan Rotasi tidak
lagi bersebelahan di menu" — fase 15 sengaja menaruh dua menu ini
berdampingan supaya jelas keduanya pasangan untuk 2 tipe_jadwal berbeda,
tapi reorganisasi sidebar fase 20 memisahkannya ke grup berbeda tanpa
keputusan tertulis. Fase 31 & 33 sempat menutup sebagian lewat helper
text yang menyebut grup pasangannya secara eksplisit, tapi tidak
menyelesaikan akar masalahnya.

### Perubahan

`Shift`, `PolaRotasi`, `KaryawanShift`, dan `KaryawanPolaRotasi`
digabung jadi satu `navigationGroup` **"Manajemen Shift & Rotasi"**,
dengan `navigationSort` direnumber eksplisit 1-4 (sebelumnya 1,1,2,2 —
dua pasang nilai sama yang urutan tie-break-nya tidak predictable kalau
digabung apa adanya):
1. Shift
2. Pola Rotasi
3. Shift Karyawan Umum
4. Shift Karyawan Rotasi

"Shift Karyawan Umum" dan "Shift Karyawan Rotasi" sekarang bersebelahan
persis (posisi 3-4), sesuai maksud asli fase 15.

Helper text yang menyebut nama grup lama dirapikan di 4 tempat:
- `KaryawanShiftForm` & `KaryawanPolaRotasiForm`: referensi grup
  dihapus sepenuhnya (diganti "sebelah menu ini") — sudah tidak perlu
  disebut eksplisit karena sekarang memang satu grup yang sama.
- `KaryawanForm` & `KaryawanInfolist` (helper text `tipe_jadwal`
  karyawan): nama grup diupdate ke "Manajemen Shift & Rotasi" — tetap
  disebut eksplisit di sini karena dibaca dari halaman Karyawan, bukan
  dari form shift itu sendiri, jadi nama grup tetap membantu orientasi
  admin yang belum tentu familiar sidebar-nya.

Dicek dengan grep menyeluruh (`Manajemen Shift`, `Manajemen Rotasi`) —
tidak ada referensi tersisa ke nama grup lama di mana pun.

### Urutan grup di sidebar — sengaja TIDAK diubah

Sempat dipertimbangkan menambah `->navigationGroups()` eksplisit di
`AdminPanelProvider.php` untuk mengatur urutan grup (saat ini murni
ikut urutan discovery Filament, bukan aturan eksplisit — tidak ada
`navigationGroups()` di provider). **KEPUTUSAN:** urutan yang ada
sekarang (Presensi, Laporan, Pengajuan & Cuti, Master Data, Manajemen
Shift & Rotasi) dikonfirmasi sudah cukup baik, tidak perlu diatur
ulang. Grup gabungan baru ini tetap di posisi terakhir — tidak masalah,
karena item todo.md aslinya cuma soal 2 resource individual bersebelahan
*di dalam* grup, bukan posisi grup itu sendiri di sidebar.

### Test

`--filter=Karyawan` (mencakup `KaryawanResourceTest`,
`KaryawanShiftResourceTest`, `KaryawanPolaRotasiResourceTest`): **135
test passing (404 assertions)**, tidak ada regresi.

## fase 68: hapus reorderableWithButtons() di Repeater langkah Pola Rotasi

Menutup item todo.md terakhir dari daftar "Ikon reorder di Repeater Pola
Rotasi — 3 ikon (↕️⬆️⬇️) yang fungsinya mirip-mirip. Bawaan Filament, jadi
opsinya antara mengatur ulang lewat konfigurasi Repeater atau menerima apa
adanya. Perlu dilihat langsung di browser dulu."

### Masalah

`Repeater::make('langkah')` sebelumnya memakai `reorderableWithButtons()`
di atas drag-handle default Filament, jadi tiap item langkah siklus
menampilkan 3 ikon sekaligus untuk satu fungsi yang sama (ubah urutan):
drag-handle (↕️) plus dua tombol panah (⬆️⬇️). Dikonfirmasi lewat
screenshot — persis seperti dugaan di todo.md.

### Percobaan pertama (GAGAL, dicatat supaya tidak diulang)

`reorderable(false)` dipasang sebelum `reorderableWithButtons()` dengan
asumsi itu mematikan drag-handle saja dan menyisakan tombol panah —
pola yang dikira independen satu sama lain. Diuji manual di browser:
hasilnya malah **nol ikon reorder sama sekali**, tombol panahnya ikut mati.
Berarti di Filament 4.15.1 yang dipakai project ini, `reorderableWithButtons()`
tidak independen dari `reorderable()`.

### Fix yang dipakai

Kedua method (`reorderable(false)` dan `reorderableWithButtons()`) dihapus
total, balik ke drag-handle default Filament (satu ikon ↕️ per item).

**KEPUTUSAN:** drag-and-drop dipilih ketimbang menggali source vendor
untuk mempertahankan tombol panah. Alasan:
- Drag dianggap lebih familiar untuk admin awam (bukan developer) —
  sejalan dengan catatan todo.md sendiri yang minta ini dites ke "admin
  awam, bukan developer", dan pola drag-reorder sudah umum (mirip reorder
  app/foto di HP).
- Risiko salah-geser dianggap kecil: reorder di sini cuma mengubah urutan
  hari siklus (bukan operasi destruktif), dan preview 14 hari langsung
  di bawah Repeater (fase 32, diperkuat anchor per-karyawan di fase 67)
  jadi verifikasi visual instan kalau ketuker.
- `reorderableWithButtons()` sendiri aslinya dipasang karena urutan di
  sini "punya makna" (posisi siklus) — niat itu tetap terjaga lewat drag
  bawaan Filament, cuma beda cara input, bukan hilang sepenuhnya.

Diuji manual di browser dengan 3 item langkah campuran (kerja + libur):
tersisa 1 ikon drag per item, tombol hapus tetap ada seperti sebelumnya.

Tidak ada perubahan test — perubahan ini murni pengaturan tampilan
Repeater, tidak menyentuh validasi atau logika `langkah` apa pun.

Full suite `--filter=PolaRotasi` dijalankan sebelum commit, tidak ada
regresi.

### Catatan

Kalau nanti ada kebutuhan balik ke tombol panah (mis. drag ternyata tetap
membingungkan di uji admin awam yang disebut todo.md), jalur yang belum
dicoba: baca langsung source `reorderableWithButtons()` di
`vendor/filament/forms` untuk versi 4.15.1 — kemungkinan ada flag atau
kombinasi method lain yang benar-benar independen dari `reorderable()`,
belum sempat digali di sesi ini.

## fase 67: PolaRotasiInfolist — preview siklus bisa di-anchor per karyawan

Menutup item todo.md "anchor preview siklus belum bisa dipilih di halaman
Pola Rotasi". Preview 14 hari sebelumnya selalu menganggap siklus dimulai
**hari ini**, padahal anchor sebenarnya `tanggal_mulai` per karyawan —
sudah benar di halaman Shift Karyawan Rotasi sejak fase 33, belum pernah
ikut diperbaiki di sini. `PolaRotasi::hitungPreviewSiklus()` sudah
menerima parameter `$mulai` sejak fase 32 (komentar CHANGELOG waktu itu
eksplisit menyebutnya), tapi tidak pernah ada jalan dari UI untuk
memilihnya.

### Desain: query string + link, bukan Select reaktif

Section "Preview 14 Hari" di halaman View sekarang menampilkan daftar
tautan karyawan yang di-assign ke pola ini (plus opsi "Preview generik"),
masing-masing membawa `?preview_karyawan=<id KaryawanPolaRotasi>`. Yang
aktif ditandai bold+underline.

**CATATAN PROSES:** percobaan pertama pakai `Select::live()` dengan
`TextEntry::state()` reaktif terhadap `Get` — pola yang biasa dipakai di
Form (mis. `TukarJadwalForm`, fase 64/66). Dites langsung di browser:
dropdown terisi dan menunjukkan pilihan yang benar, tapi `TextEntry` lain
tidak ikut re-render sama sekali — preview tetap anchor "hari ini" walau
dropdown sudah menunjuk karyawan lain. Kemungkinan `ViewRecord` tidak
menjalankan siklus `fill()`/state-array seperti form biasa, jadi `live()`
di konteks Infolist murni kosmetik di sini. Diganti ke query-string + link
biasa (full page reload per klik) — tidak bergantung reactivity Livewire
sama sekali, jadi predictable. Trade-off bukan AJAX, tapi wajar untuk
kebutuhan "lihat preview sekali-sekali" ini. Dicatat eksplisit supaya
kalau nanti ada yang coba pola Select-live di Infolist lagi, sudah ada
jejak kenapa itu tidak dipakai di sini.

### Guard

Assignment di-scope ke `pola_rotasi_id` milik record yang sedang dibuka
(`KaryawanPolaRotasi::where('pola_rotasi_id', $record->id)->find($assignmentId)`),
supaya query string tidak bisa dipakai nge-preview anchor dari assignment
milik pola lain.

### Perubahan pendukung

`PolaRotasiForm::tabelPreview()` (dipakai Form & Infolist) dapat parameter
opsional `$anchorLabel` — `null` tetap pakai teks lama ("menganggap siklus
dimulai hari ini"), diisi menghasilkan teks yang menyebut nama karyawan
yang sedang di-preview. Tidak ada perubahan di model atau validasi — murni
UI di Infolist plus satu parameter opsional di helper HTML yang sudah ada.

### Test

Tidak ada test baru ditulis khusus untuk perubahan ini —
`PolaRotasi::hitungPreviewSiklus()` sudah dikunci test sejak fase 32
(`PolaRotasiResourceTest`: "preview siklus mengulang langkah sesuai
panjang siklus", dll), dan perubahan ini murni memanggil method yang sama
dengan `$mulai` berbeda — tidak ada logic baru yang perlu dikunci.

Full suite `--filter=PolaRotasi`: **53 test passing (166 assertions)** —
tidak berubah dari sebelumnya.

### Belum dikerjakan

- Ikon reorder Repeater Pola Rotasi (3 ikon ↕️⬆️⬇️ bawaan Filament) — masih
  menunggu dilihat langsung di browser sebelum diputuskan, sesuai catatan
  todo.md asli.

## fase 66: TukarJadwalForm — batasi jendela kalender per bulan + balik kebijakan pindah hari libur rotasi

Menutup item todo.md "`tanggalJadwalMap`/`opsiJadwal` belum difilter per
bulan" (sejak fase 64), sekaligus satu keputusan RS yang sebelumnya
tertunda terkait mode Pindah.

### Jendela kalender dibatasi per bulan

`tanggalJadwalMap()` (dan seluruh turunannya — `tanggalPalingAwal()`,
`tanggalPalingAkhir()`, `tanggalDisabled()`) sebelumnya memuat SELURUH
histori Jadwal karyawan tanpa batas. `minDate()`/`maxDate()` kalender bisa
membentang bertahun-tahun untuk karyawan yang sudah lama bekerja dengan
banyak bulan ter-generate, meski sebagian besar tanggalnya `disabledDates()`
— belum masalah nyata saat data masih dummy/rentang pendek, tapi berpotensi
bikin kalender berat di-render seiring data menumpuk (persis seperti yang
sudah diprediksi di todo.md).

Sekarang dibatasi jendela **1 bulan ke belakang s/d 3 bulan ke depan** dari
hari ini (`RENTANG_BULAN_SEBELUM`/`RENTANG_BULAN_SESUDAH`, konstanta di
`TukarJadwalForm`). Supaya record yang sedang **diedit** tetap valid dibuka
walau tanggalnya di luar jendela default, tiap pemanggil menitip tanggal
yang wajib termasuk lewat parameter `$tanggalWajibTermasuk` — jendelanya
otomatis melebar mencakup bulan tanggal itu (`jadwal_id`/`jadwal_tujuan_id`/
`tanggal_baru` milik record).

### KEPUTUSAN RS: balik sebagian kebijakan fase 50 — mode Pindah untuk hari kerja, bukan hari libur

Fase 50 mengizinkan mode Pindah memindah **hari libur milik sendiri** ke
tanggal lain. Sekarang dibalik: mode Pindah hanya untuk memindah **hari
KERJA** ke tanggal yang sudah berstatus libur milik sendiri. Memindah hari
libur sendiri ke tanggal lain sekarang harus lewat mode Tukar dengan rekan.

**Tidak bertentangan dengan keputusan fase 65** yang mempertahankan
validasi `$konflikAsal`/`$konflikTujuan` tanpa pembatasan tambahan — itu
soal mode Tukar (termasuk skenario "satu sisi libur" fase 50 yang TETAP
diizinkan dan tidak disentuh sesi ini). Perubahan kali ini murni di mode
Pindah.

Guard dipasang 2 lapis:
- **UX** — `disabledDates()` di `tanggal_pengajuan` mengecualikan tanggal
  berstatus Libur dari pilihan sumber saat `mode === 'pindah'` (parameter
  baru `$kecualikanLibur` di `tanggalDisabled()`). `afterStateUpdated()` di
  Radio `mode` juga mereset `tanggal_pengajuan`/`jadwal_id` kalau admin
  ganti dari Tukar ke Pindah padahal sudah terlanjur pilih tanggal libur.
- **Server-side** — `rule()` baru di `Hidden::make('jadwal_id')` menolak
  submit kalau `mode === 'pindah'` dan `Jadwal` yang dipilih berjenis
  `libur`, supaya aturan ini tidak bisa dilewati lewat request langsung.

Sisi tujuan (`tanggal_baru`) tidak berubah — `rule()`-nya sejak fase 50
sudah benar menolak kalau tujuan bukan `JENIS_LIBUR`, sudah sejalan dengan
arah baru ini.

### BUG DITEMUKAN & DIPERBAIKI (saat assembling perubahan windowing)

`Placeholder::make('shift_tujuan_info')` (kolom "Shift pada tanggal ini" di
sisi rekan tujuan) salah pakai filter & tanggal milik **pengaju**
(`karyawan_pengaju_filter`/`tanggal_pengajuan`) alih-alih **tujuan**
(`karyawan_tujuan_filter`/`tanggal_tujuan_pengajuan`) — salin-tempel keliru
saat menambahkan parameter `$tanggalWajibTermasuk` ke seluruh closure
terkait. Admin yang membuka form tukar melihat shift pengaju di kolom yang
seharusnya menampilkan shift rekan tujuan. `shift_pengajuan_info` turut
dirapikan ikut `$tanggalWajibTermasuk` dari record saat edit, supaya
placeholder-nya tidak salah tampil "-" untuk record lama di luar jendela
default.

### Test

`TukarJadwalResourceTest`: test lama "bisa memindahkan jadwal libur milik
sendiri ke tanggal lain" (mengunci perilaku fase 50 lama yang sekarang
dibalik) diganti 2 test — "menolak memindahkan jadwal libur sendiri (mode
pindah cuma untuk hari kerja)" dan "bisa memindahkan hari kerja ke tanggal
libur milik sendiri". Tidak ada test lain yang tersentuh asumsi lama ini
(dicek: test "tukar libur-dengan-kerja berhasil" dari fase 50 — mode
Tukar, bukan Pindah — tidak berubah).

Full suite: **592 test passing (1763 assertions)** — naik dari 591 di akhir
fase 65.

### Belum dikerjakan

- Pewarnaan kalender "Pindah ke tanggal" — diselesaikan sebagai perjelas
  helperText (menjelaskan eksplisit kenapa sebuah tanggal tidak bisa
  diklik), bukan warna sungguhan di grid kalender. Filament tidak punya
  opsi per-hari-coloring bawaan untuk DatePicker.
- Anchor preview siklus Pola Rotasi belum bisa dipilih per-karyawan (item
  todo.md lama, `PolaRotasiResource`/`PolaRotasiForm`) — belum disentuh
  sesi ini.
- Ikon reorder Repeater Pola Rotasi — masih menunggu dilihat langsung di
  browser sebelum diputuskan.

## fase 65: redesign rotasi individu + investigasi & penyelesaian TukarJadwal × rotasi

Tiga pekerjaan berurutan dalam satu sesi, dipicu pertanyaan Khoirul soal
kejanggalan desain tim-tetap-per-shift (fase 56) dibanding praktik lazim RS.
Commit: `819b74e`, `7477e51`, `be17e7c`.

### Redesign rotasi: tim-tetap-per-shift → rotasi individu

Riset praktik RS Indonesia menunjukkan yang lazim adalah perawat **gentian**
pagi/siang/malam (bukan dikunci permanen di satu shift), dengan aturan
eksplisit seperti larangan >2-3 hari berturut shift sama dan wajib ada jeda
setelah shift malam. Desain tim-tetap fase 56 valid secara matematis
(coverage terjamin) tapi tidak mencerminkan itu.

`PolaRotasiSeeder` diubah dari 3 pola per unit (Tim Pagi/Siang/Malam, shift
tetap, 5 kerja 2 libur) menjadi **1 pola per unit**: "Rotasi 2 Pagi - 2 Siang
- 2 Malam - 2 Libur" (siklus 8 hari). Libur sengaja ditaruh tepat setelah
Malam (bukan setelah Pagi) — supaya tidak ada yang masuk pagi langsung
sehabis 2 hari shift malam. Coverage harian tetap dijamin dari offset
individual `tanggal_mulai` tiap karyawan (index % panjangSiklus), persis
prinsip fase 56, cuma levelnya di individu bukan tim.

`SimulasiMassalSeeder` disederhanakan mengikuti itu (hapus level pembagian
tim, `$polaPerUnit` ganti `$polaPerUnitTim`). `KaryawanSeeder` (referensi
demo Yono Pratama) disesuaikan ke nama pola baru.

**Verifikasi coverage** (sebelum commit): migrate:fresh --seed +
SimulasiMassalSeeder jalan bersih (150 karyawan baru, 120 rotasi rata
40/40/40 per unit), audit `karyawan:cek-tipe-jadwal` & `absensi:audit-menit-terlambat`
0 salah. Dicek eksplisit lewat SQL: tanggal 7 Okt 2026 (dulu bolong di
desain lama) sekarang 10 staf merata tiap unit×shift; scan seluruh window 3
bulan (Agustus-Oktober) — tidak ada satu pun kombinasi tanggal+unit+shift
yang kosong.

### Investigasi & penyelesaian "TukarJadwal × rotasi" (item lama todo.md)

Direproduksi manual lewat Tinker: dua karyawan rotasi unit sama (Adiarja
Manullang, Cici Lestari) coba tukar jadwal beda tanggal — dikonfirmasi BENAR
gagal karena masing-masing sudah punya baris Jadwal sendiri (hasil
`jadwal:generate-rotasi`, termasuk hari libur) persis di tanggal pasangannya.

Sempat dicoba dua pendekatan pembatasan (mode tukar dinonaktifkan total untuk
rotasi, lalu direvisi jadi "tukar hanya boleh tanggal sama") — keduanya
**di-revert**. Alasan: validasi `$konflikAsal`/`$konflikTujuan` yang sudah
ada sejak fase 11 terbukti CUKUP menangani semua kasus dengan benar,
termasuk kasus valid dari fase 50 (tukar libur↔kerja beda tanggal) yang
sempat tidak sengaja ikut terblokir oleh pembatasan baru itu.

**Keputusan final:** tidak ada pembatasan tambahan sama sekali. Validasi
lama dipertahankan apa adanya — kalau kombinasi tanggal memang konflik,
ditolak dengan pesan jelas di titik submit (bukan nyangkut diam-diam sampai
approve).

### BUG DITEMUKAN & DIPERBAIKI (dalam proses investigasi di atas)

1. **`approveAndSwap()` kehilangan branch `else`** (logic swap `karyawan_id`
   untuk mode tukar) saat iterasi awal perbaikan — membuat approve mode
   tukar "sukses" tanpa benar-benar menukar apa pun. Ditemukan lewat test
   suite (5 test mode-tukar gagal serentak). Branch dikembalikan utuh.
2. **`tanggal_baru` (mode pindah) kehilangan `rule()` validasi server-side**
   saat `disabledDates()` diperbarui untuk mendukung pindah ke tanggal libur
   milik sendiri (karyawan rotasi). Ditambahkan balik, disesuaikan: tanggal
   berjenis `libur` dianggap valid tujuan, bukan cuma tanggal benar-benar
   kosong.
3. **Pesan error validasi `jadwal_tujuan_id` tidak pernah terlihat admin** —
   `rule()` menempel error ke field `Hidden` yang tidak pernah dirender di
   layar. Form secara teknis MENOLAK submit dengan benar (dikonfirmasi lewat
   isi response Livewire di Network tab — `errors["data.jadwal_tujuan_id"]`
   terisi), tapi admin melihatnya sebagai "submit diam-diam tanpa reaksi".
   Fix: seluruh logic `rule()` (cek rebutan pending, konflik existing,
   bentrok cuti/dinas) dipindah ke `Select::make('karyawan_tujuan_filter')`
   — field yang sama secara makna, tapi versi visible-nya.

### Test

3 test lama di `TukarJadwalResourceTest` disesuaikan assertion key-nya dari
`jadwal_tujuan_id` ke `karyawan_tujuan_filter` (mengikuti pemindahan error
di atas) — tidak ada perubahan pada setup data atau ekspektasi perilaku.

Full suite: **591 test passing (1757 assertions)** — tidak berubah secara
angka dari sebelum sesi ini, karena seluruh pekerjaan ini perbaikan dan
investigasi, bukan fitur baru net.

### Catatan proses

Sesi ini jadi contoh kenapa "test hijau" tidak selalu berarti "perilaku
benar" — kegagalan `approveAndSwap()` di atas baru ketahuan karena test
suite dijalankan ulang setelah sebuah fix kecil, bukan karena ada yang
sengaja mengujinya. Begitu juga butir UX #3: tanpa membaca response Network
tab mentah-mentah, "tidak ada reaksi" mudah disalahartikan sebagai request
gagal terkirim, padahal validasinya jalan sempurna — cuma pesannya terjebak
di field yang tidak pernah dilihat siapa pun.

## fase 64: TukarJadwalForm — filter rekan tujuan per tipe_jadwal/unit + kalender tanggal dengan info shift

Dua penyempurnaan UX form TukarJadwal, ditemukan lewat pemakaian
langsung di browser (bukan dari todo.md), dalam satu commit `77efbdf`.

### Filter "Karyawan rekan tujuan" berdasarkan tipe_jadwal & unit pengaju

Sebelumnya dropdown rekan tujuan menampilkan SEMUA karyawan tanpa
filter apa pun — admin bisa memilih kombinasi yang pasti nggak masuk
akal secara operasional (karyawan umum ditukar dengan rotasi, atau
rotasi lintas unit kerja berbeda). Sekarang:
- Karyawan **umum** cuma ditawari rekan **umum** lain (unit_kerja tidak
  relevan buat umum — assignment-nya lewat `KaryawanShift`).
- Karyawan **rotasi** cuma ditawari rekan **rotasi di unit yang sama**.
- Karyawan nonaktif (`is_active=false`) disembunyikan dari kedua
  dropdown (pengaju maupun tujuan).
- Label kedua dropdown diseragamkan jadi "Nama - Unit (tipe)".

Catatan: ini mengurangi gejala temuan "TukarJadwal mode tukar hampir
selalu gagal untuk karyawan rotasi" (lihat todo.md) dengan mencegah
admin memilih kombinasi yang jelas-jelas tidak masuk akal di awal,
tapi TIDAK menyelesaikan isu strukturalnya — konflik `$konflikAsal`/
`$konflikTujuan` di titik validasi tetap bisa terjadi untuk kombinasi
rotasi×rotasi×unit-sama yang sudah difilter benar. Item itu tetap
menunggu keputusan RS.

### Dropdown tanggal (daftar panjang) diganti kalender

`opsiJadwal()` sebelumnya nggak difilter per bulan — daftar tanggal di
dropdown Select makin panjang seiring waktu, susah di-scan admin.
Diganti `DatePicker` kalender untuk kedua sisi (jadwal pengaju & jadwal
tujuan): tanggal tanpa Jadwal (atau Jadwal-nya cuti/dinas) otomatis
`disabledDates()`, shift pada tanggal terpilih ditampilkan di
`Placeholder` di bawahnya.

`jadwal_id`/`jadwal_tujuan_id` tetap jadi sumber kebenaran yang
dikirim ke server (sekarang sebagai `Hidden`, bukan `Select` lagi) —
`DatePicker` cuma alat bantu UI (`dehydrated(false)`), nge-set
Hidden-nya lewat `afterStateUpdated()`. `opsiJadwal()` diganti
`tanggalJadwalMap()` — bentuk return berubah dari flat `[id => label]`
jadi `[tanggal => ['id', 'label']]`, jadi sumber kebenaran tunggal
buat `DatePicker`, `Placeholder`, `minDate()`/`maxDate()`, dan
`disabledDates()` sekaligus.

`required()` dipindah murni ke field `Hidden`, bukan di `DatePicker` —
field UI cuma alat bantu klik, bukan sumber kebenaran; test yang
`fillForm()` langsung ke `jadwal_id` tanpa pernah "mengklik"
`DatePicker` tetap valid.

### Test

Dua test lama di `TukarJadwalResourceTest` yang pakai Reflection ke
`opsiJadwal()` disesuaikan ke `tanggalJadwalMap()` (nama & bentuk
return baru). Tidak ada test baru — perubahan ini murni UI/UX di
atas logika yang sudah dikunci test-test TukarJadwal yang ada.

Full suite: **591 test passing (1757 assertions)** — tidak berubah
dari sebelumnya.


## fase 63: scheduler otomatis jadwal:generate-bulanan/rotasi + halaman admin "Generate Jadwal"

Menutup item todo.md "Scheduler otomatis untuk jadwal:generate-bulanan
(masih manual)", sekaligus catatan lama CHANGELOG fase 54 soal tombol
panel untuk membuat ulang jadwal yang ternyata belum pernah dibuat —
sebelumnya teks admin cuma menyuruh "minta admin sistem".

### Scheduler (routes/console.php)

- `jadwal:generate-bulanan`: tanggal terakhir tiap bulan jam 23:30,
  tanpa opsi (default command-nya sendiri sudah generate bulan depan).
- `jadwal:generate-rotasi`: tanggal terakhir tiap bulan jam 23:35,
  tanpa `--unit` — dikonfirmasi dari source: tanpa opsi ini, query
  TIDAK difilter sama sekali, otomatis mencakup semua unit sekaligus
  (bukan perlu loop per unit). Dipakai `Schedule::call()` dengan
  `now()->addMonthNoOverflow()` dihitung dinamis saat scheduler jalan,
  bukan `Schedule::command()` dengan argumen statis.

### BUG DITEMUKAN & DIPERBAIKI (sebelum commit): urutan `->name()`/`->withoutOverlapping()`

`Schedule::call()` melempar `LogicException` kalau `->withoutOverlapping()`
dipanggil sebelum `->name()` — beda dari `Schedule::command()` yang
otomatis punya nama dari command-nya sendiri. Error ini bikin SEMUA
Artisan command gagal start (bukan cuma scheduler), karena
`routes/console.php` di-boot duluan. Fix: `->name()` dipindah ke atas
`->withoutOverlapping()`.

### Halaman admin baru: `GenerateJadwal` (Filament Page, grup Presensi)

- Dua form independen (`formBulanan`/`formRotasi`) lewat `getForms()`
  — masing-masing bulan+tahun (default bulan depan), form rotasi tambah
  filter unit opsional (dropdown dari `PolaRotasi.unit_kerja` yang ada).
- Dua `Action` terpisah dengan `requiresConfirmation()`. Hasil
  ditampilkan lewat `Notification` dari `Artisan::output()` — kedua
  command sudah menulis hasilnya dalam bahasa hasil ("Jadwal
  dibuat/diupdate: X"), tidak menyebut nama command sama sekali,
  konsisten larangan QUICK_CONTEXT (admin RS tidak punya akses terminal).
- Header action "Generate Jadwal" di `ListJadwals`, link ke halaman ini.

### Test

`GenerateJadwalTest` (baru): 8 test — halaman render, default bulan
depan di kedua form, `generateBulananAction` membuat Jadwal sesuai
bulan dipilih + tidak menimpa yang sudah ada + notifikasi muncul,
`generateRotasiAction` tanpa filter unit (semua unit) + dengan filter
unit (cuma unit tersebut) + notifikasi muncul.

Full suite: **591 test passing (1757 assertions)** — naik dari 583.

## fase 62: regression test untuk absensi:audit-menit-terlambat

Commit `bd0398c`. Menutup item todo.md "absensi:audit-menit-terlambat
belum punya test otomatis" — kemampuan deteksi & jalur --fix sudah
terbukti manual beberapa kali (termasuk 263 baris terkoreksi di fase
56), tapi tidak pernah meninggalkan jejak di suite.

### Test

7 test baru (`tests/Feature/Console/AuditMenitTerlambatTest.php`):
dry-run tidak mengubah data, `--fix` membetulkan `menit_terlambat` &
`melebihi_toleransi_bulanan`, akumulasi bulanan lewat toleransi + reset
saat ganti bulan, baris tanpa `shift_id` tidak ikut dihitung, filter
`--instansi`, idempotensi (run kedua: 0 salah), dan — yang paling
rawan — akumulasi bulanan tepat di batas `chunk(500)`: baris ke-500 vs
ke-501 sengaja diposisikan lewat 499 baris pengisi, supaya kalau state
akumulasi (`$akumulasi`/`$karyawanIdSaatIni`/`$bulanSaatIni`, dibawa
lewat reference lintas pemanggilan chunk) ter-reset keliru di batas
itu, test ini menangkapnya. Test ini cuma 0.45s, tidak perlu
dioptimasi ke raw insert.

Full suite: **583 test passing (1731 assertions)** — naik dari 576.

## fase 61: fix perbandingan jam_kembali rapuh di IzinController::isiJamKembali()

Commit `54a5186`. Menutup item todo yang baru dicatat di fase 60
(commit `73f2fa2`): perbandingan string `$request->jam_kembali` (H:i)
`<=` `$izin->jam_keluar` (H:i:s, raw dari kolom TIME yang tidak
di-cast) kebetulan selalu benar secara lexicographic — dua format itu
selalu zero-padded di posisi jam & menit, dan untuk kasus sama persis,
string H:i yang lebih pendek otomatis dianggap "lebih kecil" dari
H:i:s yang jadi prefix-nya. Jadi bukan bug aktif, tapi benar karena
kebetulan format, bukan karena eksplisit.

### Fix

Diganti `Carbon::parse()` di kedua sisi
(`Carbon::parse($request->jam_kembali)->lessThanOrEqualTo(Carbon::parse($izin->jam_keluar))`).
`jamKeluarString()`/`jamKembaliString()` di model (fase 60) tidak
disentuh — titik rapuhnya murni di controller ini.

### Test

1 regression test baru di `IzinControllerTest`: `jam_kembali` sama
persis dengan `jam_keluar` (boundary H:i vs H:i:s) ditolak — kasus ini
yang sebelumnya juga kebetulan sudah benar lewat perbandingan string,
sekarang terjaga eksplisit lewat Carbon, bukan kebetulan format.

Full suite: **576 test passing (1702 assertions)** — naik dari 575.

## fase 60: seragamkan format jam Izin & Lembur jadi H:i di respons API

Commit `eefe73a`. Menutup item todo.md "Format jam di respons Izin &
Lembur belum seragam" — item paling ringan dari sisa daftar, tidak
butuh keputusan desain.

### Penyebab

`jam_keluar`/`jam_kembali` (Izin) dan `jam_mulai`/`jam_selesai` (Lembur)
tersimpan sebagai kolom TIME di DB dan tidak di-cast Carbon (beda dari
`Shift::jam_masuk`/`jam_pulang`) — keluar dari DB sebagai string `H:i:s`
mentah ("08:00:00") di `riwayat()`, beda dari field jam lain di API yang
konsisten `H:i`.

### Fix

Accessor `jamKeluarString()`/`jamKembaliString()` di model `Izin`,
`jamMulaiString()`/`jamSelesaiString()` di model `Lembur` — pola yang
sama dengan `Shift::jamMasukString()`/`jamPulangString()` (fase 27).
Parse eksplisit lewat `Carbon::parse()` karena nilainya string, bukan
objek Carbon — memanggil `->format()` langsung di kolomnya akan fatal
error (`Call to undefined method`), persis seperti yang ditulis sebagai
peringatan di todo.md sebelum fix ini dikerjakan.

`riwayat()` di kedua controller dan response `isiJamKembali()` di
`IzinController` dipindah memakai accessor ini.

**Sengaja TIDAK disentuh di commit ini:** validasi `jam_kembali <=
jam_keluar` di `IzinController::isiJamKembali()` — ada perbandingan
string `H:i` vs `H:i:s` yang rapuh di situ (lexicographic, kebetulan
masih benar untuk kasus umum), tapi itu bug terpisah dari soal format
response. Dicatat sebagai item baru di todo.md.

### Catatan proses

Typo `jjamSelesaiString()` (double-j) sempat lolos ke
`LemburController.php` saat apply fix manual — ketahuan dari 3 test
`LemburControllerTest` gagal 500 dengan pesan
`Call to undefined method`, bukan dari assertion yang salah. Model-nya
sendiri benar (`jamSelesaiString()`), cuma pemanggilnya yang salah
ketik. Diperbaiki sebelum commit.

### Test

3 test regression baru (pola sama dengan test `jam_masuk` di
`AbsensiControllerTest` fase 27): `IzinControllerTest` 2 (riwayat
mengembalikan `H:i` bukan `H:i:s`, `jam_kembali` null tetap null bukan
string), `LemburControllerTest` 1 (riwayat mengembalikan `H:i`).

Full suite: **575 test passing (1700 assertions)** — naik dari 572.

## fase 59: fix LemburController API — lintas tengah malam tertolak padahal seharusnya diizinkan

Menutup item todo yang sejak fase 13 (FE, commit `a1132e6`) dicatat
sebagai "belum diselesaikan mana yang benar — validasi after:jam_mulai
ini bug/ketinggalan update, atau keputusannya memang sudah berubah".

### BUG DITEMUKAN & DIPERBAIKI: dua sumber kebenaran menyimpang sejak fase 25

`LemburForm.php` (Filament) sudah benar sejak fase 25 — komentar
CHANGELOG fase 25 eksplisit mencatat keputusan bisnis "lembur boleh
lintas tengah malam... karena sifat lembur per-shift, beda dari cuti
yang per-hari-kalender. Yang tetap ditolak: durasi nol." Tapi
`LemburController::ajukan()` (API) tidak pernah ikut diperbaiki —
masih `'jam_selesai' => 'required|date_format:H:i|after:jam_mulai'`,
yang menolak SEMUA jam_selesai <= jam_mulai, termasuk kasus lintas
tengah malam yang sah.

Baru ketahuan nyata saat audit FE (fase 13 absensi_frontapp, 15 Okt
2026) membandingkan LemburController.php asli dengan asumsi form FE —
bukan dari test backend manapun, karena LemburControllerTest.php lama
justru MENGUNCI perilaku salah ini ("menolak jam_selesai sebelum
jam_mulai" sebagai hasil yang diharapkan).

### Fix

Rule `jam_selesai` diganti closure yang hanya menolak durasi nol
(`jam_selesai` sama persis dengan `jam_mulai`), logikanya disalin
persis dari closure yang sudah ada di `LemburForm.php` (pakai
`Carbon::equalTo`, bukan perbandingan string) — dua tempat ini sekarang
identik secara logika, mengurangi risiko menyimpang lagi di masa
depan (meski tetap duplikat kode, bukan diekstrak ke satu tempat;
tidak ada shared validation layer antara FormRequest Filament dan
request API di project ini).

### Test

`LemburControllerTest.php`: 1 test lama dihapus ("menolak jam_selesai
sebelum jam_mulai" — mengunci bug), diganti 2 test ("bisa mengajukan
lembur lintas tengah malam", "menolak durasi nol" dengan
`assertJsonValidationErrors`, bukan cuma `assertStatus(422)` — pola
fase 26).

Full suite: **572 test passing (1693 assertions)** — naik dari 571.

### Dampak ke frontend (belum dikerjakan)

`absensi_frontapp` fase 13 (commit `a1132e6`) sengaja mengikuti
validasi backend yang salah ini — form FE menolak submit kalau
`jam_selesai <= jam_mulai`. Sekarang backend sudah benar, FE jadi
LEBIH ketat dari yang seharusnya (menolak kasus sah lintas tengah
malam sebelum sempat dikirim ke server). Perlu revert validasi
client-side itu di sesi FE berikutnya. Dicatat di `todo-fr.md`.

## fase 58: Endpoint GET /api/jadwal/saya & /api/jadwal/rekan — blocker TukarJadwal frontend selesai

Menutup item todo "Endpoint GET /api/jadwal belum ada — blocker modul
TukarJadwal frontend" (dicatat saat audit frontend TukarJadwal, lihat
CHANGELOG-fr.md fase 15). Dua commit: `876b418` (controller awal) dan
`2d8b4c3` (fix exclude jenis cuti/dinas + test).

### Endpoint baru

`JadwalController` (API, Sanctum), mengikuti pola controller approval
yang sudah ada (scoped via `$request->user()`, response
`{success, data:{total,records}}`):

- `GET /api/jadwal/saya?tanggal_mulai=&tanggal_selesai=` — jadwal milik
  sendiri dalam rentang tanggal, sumber picker `jadwal_id` di form Tukar
  Jadwal (mode tukar maupun pindah).
- `GET /api/jadwal/rekan?tanggal=` — jadwal rekan pada satu tanggal,
  sumber picker `jadwal_tujuan_id` untuk mode tukar.

### KEPUTUSAN RS: scope `GET /api/jadwal/rekan` dibatasi instansi + unit_kerja sama

Sebelumnya BUTUH KEPUTUSAN (lihat todo.md versi lama) — tiga opsi
dipertimbangkan: sebatas instansi saja, instansi+unit_kerja, atau tanpa
batas. Dipilih **instansi+unit_kerja**: karyawan rotasi unit lain punya
shift yang tidak relevan untuk ditukar, dan ini membatasi exposure data
jadwal karyawan lain seminimal mungkin sambil tetap berguna untuk
use case-nya.

### BUG DITEMUKAN & DIPERBAIKI (sebelum push): jenis cuti/dinas tidak dikecualikan

Versi awal controller (`876b418`) mengambil SEMUA baris Jadwal tanpa
filter jenis, termasuk `jenis='cuti'`/`'dinas'` (baris hasil
sinkronisasi approval, `shift_id` null) — kontradiksi langsung dengan
kebijakan `TukarJadwalForm::opsiJadwal()` sejak fase 50 (baris hasil
sinkronisasi dikunci dari modul lain). Kalau dibiarkan, FE bisa
menampilkan "jadwal" yang sebenarnya cuti/dinas orang lain sebagai opsi
tukar.

Fix: `whereNotIn('jenis', [Jadwal::JENIS_CUTI, Jadwal::JENIS_DINAS])`
ditambahkan di kedua endpoint. `jenis='libur'` sengaja tetap
ditampilkan — konsisten keputusan RS fase 50 (libur boleh jadi objek
tukar).

### `bisa_diajukan` — ditambahkan saat implementasi, bukan dari todo awal

Tiap record Jadwal di kedua endpoint ditandai `bisa_diajukan: false`
kalau jadwal itu sedang terikat pengajuan TukarJadwal aktif (status
`menunggu_rekan`/`menunggu_admin`), baik sebagai `jadwal_id` maupun
`jadwal_tujuan_id`. Dihitung sekali per request (satu query ke
`tukar_jadwals`, bukan per-record) supaya tidak N+1.

Menutup sebagian gap "rebutan jadwal" dari sisi UX picker FE — validasi
rebutannya sendiri sudah ada sejak fase 11 di titik submit
(`TukarJadwalController::ajukan()`), tapi sebelumnya user baru tahu
setelah mencoba submit. Sekarang kelihatan di picker lebih awal.

### Test

`JadwalControllerTest.php` (baru): 12 test — scope unit_kerja+instansi
(satu unit diterima, beda unit ditolak, beda instansi ditolak walau
unit sama), exclude cuti/dinas (saya & rekan), exclude diri sendiri,
exclude karyawan nonaktif, `bisa_diajukan` true/false, validasi tanggal
wajib (saya & rekan).

Full suite: **565 test passing (1673 assertions)**.

### Belum dikerjakan

- `TukarJadwalFormScreen` di `absensi_frontapp` (blocker aslinya) belum
  disentuh di sesi ini — endpoint sumbernya sekarang sudah tersedia.
  Lihat `CHANGELOG-fr.md`/`todo-fr.md` kalau lanjut ke situ.

## fase 57: fix shift malam T+1 belum ikuti jendela 2 hari di status() & masuk() (lanjutan fase 40)

Commit `b0dbee6`. Ditemukan lewat audit sinkronisasi kontrak API saat
mulai lanjut kerja frontend, bukan dari test otomatis.

### BUG DITEMUKAN & DIPERBAIKI: status() tidak ikut perbaikan jendela 2 hari fase 40

`pulang()` sudah benar mencari sesi terbuka dalam jendela kemarin-hari
ini sejak fase 40 (shift malam masuk tanggal T, pulang T+1 pagi), tapi
`status()` masih `whereDate('tanggal', today())` polos — tidak pernah
ikut diperbaiki waktu itu. Akibatnya karyawan shift malam yang sudah
absen masuk tapi belum absen pulang, saat membuka app di T+1, dibaca
"belum absen masuk hari ini" oleh `status()`. Di sisi frontend
(`absen-frapp`) ini salah arahkan home screen ke flow absen masuk,
padahal seharusnya flow absen pulang.

Fix: `status()` sekarang memprioritaskan sesi terbuka (`waktu_masuk`
terisi, `waktu_pulang` masih null) dalam jendela kemarin-hari ini;
fallback ke baris hari ini kalau tidak ada sesi terbuka (termasuk kasus
sudah lengkap masuk+pulang hari ini, atau belum absen sama sekali).

### Guard baru: masuk() menolak kalau sesi kemarin masih terbuka

Tanpa guard ini, bug di atas sebenarnya punya celah susulan: kalau FE
(sebelum fix) salah arahkan ke flow absen masuk padahal harusnya
pulang, `masuk()` bisa saja berhasil membuat baris Absensi BARU untuk
hari ini, padahal sesi kemarin (shift malam) masih menggantung tanpa
`waktu_pulang`. `masuk()` sekarang cek dulu: kalau ada sesi kemarin
dengan `waktu_masuk` terisi dan `waktu_pulang` masih null, tolak dengan
422 ("masih memiliki sesi absen kemarin yang belum di-pulang-kan").

`pulang()` sendiri tidak disentuh — query jendela 2 harinya sudah benar
sejak fase 40.

### Test

6 test baru di `AbsensiControllerTest` (describe block baru): deteksi
sesi terbuka kemarin, fallback ke hari ini (lengkap masuk+pulang),
regression guard batas jendela 2 hari, guard masuk() menolak/tidak
menolak sesuai kondisi sesi kemarin.

Full suite:  571 passed (1688 assertions)

## fase 56: Laporan Presensi (Excel & PDF) + redesign simulasi rotasi 24/7

Tiga pekerjaan dalam rentang dua hari: fitur laporan baru, perbaikan seeder
simulasi yang terbukti punya bug matematis di desain rotasinya, dan
refactor tampilan ketiga halaman laporan (fase 56 lanjutan). Commit: `bd13eba`,
`7a11043`, `d0a1c02`, `584d2e8` (catatan: pesan commit `584d2e8` salah ketik
"fase 55 lanjutan" — seharusnya "fase 56 lanjutan").

### Fitur baru: Laporan Presensi — 3 laporan, Excel + PDF

Item baru dari brainstorming (bukan dari todo.md) — backend selama ini belum
punya cara admin melihat rekap presensi tanpa query manual.

- **Laporan Harian**: siapa saja yang presensi di tanggal tertentu, termasuk
  alpha. Filter tanggal + shift (filter literal `shift_id` — "Opsi B": cuti/
  dinas/alpha-tanpa-shift sengaja tidak ikut saat filter shift aktif,
  keputusan eksplisit dibanding alternatif "shift yang seharusnya" via
  lookup assignment).
- **Rekap Bulanan**: ringkasan per karyawan (hadir/terlambat/alpha/izin/
  cuti/dinas/melebihi toleransi bulanan), filter bulan+tahun+instansi.
- **Rekap Pelanggaran**: alpha+terlambat, diurutkan descending berdasarkan
  skor pelanggaran — bukan alfabetis, keputusan eksplisit supaya yang paling
  bermasalah tampil duluan.

Tiga halaman Filament baru (bukan 1 halaman gabungan — opsi yang dipilih
supaya tiap laporan punya filter sendiri yang relevan), dikelompokkan di
navigationGroup `'Laporan'`. Dependency baru: `maatwebsite/excel`,
`barryvdh/laravel-dompdf`.

**Pola arsitektur:** tiap Export class (`LaporanHarianExport`,
`LaporanBulananExport`, `LaporanPelanggaranExport`) punya method statis
`agregasi()` sebagai satu-satunya sumber kebenaran query — dipakai bersama
oleh preview on-screen di halaman Filament (`getRows()`) DAN oleh export
Excel/PDF. `LaporanPelanggaranExport::agregasi()` memanggil
`LaporanBulananExport::agregasi()` alih-alih menduplikasi query groupBy,
lalu menambah `total_menit_terlambat` dan sort ulang.

### Tiga bug Livewire/Blade yang ditemukan saat implementasi PDF

Semuanya spesifik ke interaksi Livewire action × Blade compiler, bukan bug
logika aplikasi:

1. **Exception renderer Laravel ketimpa.** Livewire's `ExtendBlade`
   mengintersep SEMUA compile Blade selama request Livewire aktif — termasuk
   template exception internal Laravel. Error asli jadi ketutup ParseError
   sekunder di `markdown.blade.php`. Pelajaran: untuk error di dalam
   `wire:click`, selalu cek `storage/logs/laravel.log` langsung, jangan
   percaya halaman error di browser.
2. **`@forelse`/`@foreach` + `@php` bersarang rusak saat dikompilasi.**
   Precompiler Livewire merusak `@php...@endphp` yang nested di dalam loop
   (membiarkan `@php` pembuka tidak terkonversi sementara `@endphp` jadi
   `?>` kosong) — menghasilkan PHP tidak valid meski source-nya benar.
   Fix: hindari `@forelse` (pakai `@if/@else/@foreach/@endforeach/@endif`)
   dan hindari `@php...@endphp` bersarang di loop — ganti dengan ekspresi
   Blade inline (mis. `match(true){...}` langsung di atribut komponen),
   bukan variabel yang di-assign lewat `@php` dulu. **Kambuh kedua kalinya**:
   pertama kali di 3 view PDF (dompdf), lalu lagi di
   `laporan-presensi.blade.php` (view Livewire native) saat refactor
   tampilan (fase 56 lanjutan) — jadi bug ini bukan spesifik ke dompdf,
   melainkan ke SEMUA Blade yang dirender dalam konteks request Livewire
   aktif, apapun tujuannya.
3. **Respons biner dompdf bikin Livewire gagal JSON-encode.**
   `Pdf::loadView(...)->download(...)` balikin `Response` biner mentah;
   Livewire coba JSON-encode-nya untuk respons AJAX-nya →
   `InvalidArgumentException: Malformed UTF-8 characters`. Fix:
   `response()->streamDownload(fn () => print($pdf->output()), $filename)`
   — `StreamedResponse` yang memang didukung eksplisit oleh Livewire untuk
   file download, beda dari `maatwebsite/excel` yang aman karena balikin
   `BinaryFileResponse`.

### Investigasi "data laporan janggal" — dua laporan positif-palsu

Setelah fitur jadi, user melaporkan Excel Rekap Bulanan/Pelanggaran
"janggal" di kolom Alpha/Izin/Cuti/Dinas. Investigasi (tinker, raw query)
membuktikan kode `agregasi()`/`map()` 100% benar — nilai 0 yang dihitung
memang nilai asli, bukan bug. Dua temuan:

- **Zero tampil blank di Excel**: bukan bug kode. Kemungkinan besar setting
  lokal Excel user ("Show a zero in cells that have zero value" nonaktif di
  File → Options → Advanced), karena pola blank-nya konsisten di semua file
  export yang berbeda dan semua kolom numerik, persis gejala setting
  aplikasi, bukan file.
- **"Melebihi Toleransi Bulanan" selalu Tidak**: bukan bug. Semua shift
  (umum/pagi/siang/malam) masih `mode_toleransi='harian'`, belum ada yang
  `'akumulasi_bulanan'` — `Shift::sudahMelebihiToleransiBulanan()` memang
  didesain selalu `false` di luar mode itu. Dikonfirmasi dengan mengubah
  satu shift ke `akumulasi_bulanan` + `audit-menit-terlambat --fix`, hasil
  langsung berubah sesuai ekspektasi (263 baris terkoreksi, angka akumulasi
  masuk akal).

### BUG DITEMUKAN & DIPERBAIKI: desain rotasi simulasi tidak bisa menjamin shift malam terisi

Permintaan user untuk simulasi rotasi 24/7 lebih realistis (banyak unit,
banyak karyawan) awalnya diimplementasikan sebagai: 1 `PolaRotasi` per unit
yang muter pagi→siang→malam→pagi→siang→libur→libur (siklus 7 hari), dengan
3 "grup" karyawan di-offset `tanggal_mulai`-nya buat saling melengkapi.

**Terbukti salah secara matematis**, ditemukan lewat laporan user: Laporan
Harian 7 Oktober 2026 menunjukkan 2 shift kosong total (pagi & malam). Akar
masalah: shift malam cuma menempati 1 dari 7 posisi siklus. Dengan offset
berapapun selama jumlah grup < 7, pasti ada hari di mana TIDAK ADA grup yang
jatuh di posisi malam — bukan kebetulan tanggal 7 Oktober, melainkan 6 dari
7 hari dalam siklus akan selalu kehilangan minimal satu jenis shift.

**Redesign:** bukan 1 tim yang muter 3 jenis shift, tapi 3 tim per unit
(Tim Pagi/Siang/Malam) dengan shift TETAP — cuma kerja/libur yang diputar
5-2. Coverage harian dijamin dari offset individual tiap karyawan dalam tim
(menyebar ke seluruh posisi siklus 0..6), bukan dari struktur pola rotasi.
Ini desain yang dipakai RS sungguhan (tim per shift, bukan 1 tim bergilir).

- `PolaRotasiSeeder`: generate 9 `PolaRotasi` (3 unit × 3 tim), idempotent
  lewat `updateOrCreate`.
- `SimulasiMassalSeeder`: 150 karyawan (30 umum, 120 rotasi tersebar rata ke
  3 unit [Rawat Inap/IGD/ICU] × 3 tim shift), `porsiRotasi` naik dari 0.3 ke
  0.8 supaya representatif untuk skenario RS 24/7. Tiap karyawan dalam tim
  di-offset `tanggal_mulai`-nya `index % panjangSiklus` hari — menyebar ke 7
  posisi siklus, bukan cuma 3.
- `KaryawanSeeder`: referensi nama pola untuk karyawan contoh (Yono Pratama)
  disesuaikan dari `'Rotasi 5 Kerja 2 Libur'` (sudah tidak ada) ke
  `'Tim Pagi - 5 Kerja 2 Libur'` unit Rawat Inap.

### Refactor tampilan: 3 halaman laporan dari tabel polos jadi card Filament (fase 56 lanjutan)

Ketiga `resources/views/filament/pages/*-presensi.blade.php` awalnya cuma
`<table>` Tailwind polos tanpa mengikuti gaya visual Filament. Diperbaiki:
dibungkus `<x-filament::section>` (card dengan heading + description jumlah
baris), header tabel pakai gaya standar Filament (uppercase, tracking-wide,
bg abu-abu), nilai status/pelanggaran (Tepat Waktu/Terlambat/Alpha/Melebihi
Toleransi/Belum Presensi Pulang) pakai `<x-filament::badge>` berwarna alih-
alih teks polos, tombol export dikasih icon + warna (hijau Excel, outline
merah PDF).

Sempat menabrak bug `@php` bersarang di poin 2 di atas (lihat catatan
"kambuh kedua kalinya") — `laporan-presensi.blade.php` sempat menaruh
`@php $warna = match(...); @endphp` di dalam `@foreach` untuk menentukan
warna badge status; diperbaiki jadi `match(true){...}` inline langsung di
atribut `:color`.

### Catatan

- Pembagian karyawan rata 40/40/40 antar unit dan rata antar 3 tim per unit
  — belum proporsional terhadap kebutuhan staf riil RS (mis. Rawat Inap
  biasanya butuh lebih banyak staf daripada ICU). Belum ada keputusan RS
  soal ini, dibiarkan rata dulu.
- Seeder ini (`SimulasiMassalSeeder`) tetap dev-only, dijalankan manual,
  bukan bagian `DatabaseSeeder` — konsisten dengan keputusan fase 49.
  
## fase 56: Laporan Presensi (Excel & PDF) + redesign simulasi rotasi 24/7

Dua pekerjaan terpisah dalam satu sesi: fitur laporan baru, dan perbaikan
seeder simulasi yang terbukti punya bug matematis di desain rotasinya.

### Fitur baru: Laporan Presensi — 3 laporan, Excel + PDF

Item baru dari brainstorming (bukan dari todo.md) — backend selama ini belum
punya cara admin melihat rekap presensi tanpa query manual.

- **Laporan Harian**: siapa saja yang presensi di tanggal tertentu, termasuk
  alpha. Filter tanggal + shift (filter literal `shift_id` — "Opsi B": cuti/
  dinas/alpha-tanpa-shift sengaja tidak ikut saat filter shift aktif,
  keputusan eksplisit dibanding alternatif "shift yang seharusnya" via
  lookup assignment).
- **Rekap Bulanan**: ringkasan per karyawan (hadir/terlambat/alpha/izin/
  cuti/dinas/melebihi toleransi bulanan), filter bulan+tahun+instansi.
- **Rekap Pelanggaran**: alpha+terlambat, diurutkan descending berdasarkan
  skor pelanggaran — bukan alfabetis, keputusan eksplisit supaya yang paling
  bermasalah tampil duluan.

Tiga halaman Filament baru (bukan 1 halaman gabungan — opsi yang dipilih
supaya tiap laporan punya filter sendiri yang relevan). Dependency baru:
`maatwebsite/excel`, `barryvdh/laravel-dompdf`.

**Pola arsitektur:** tiap Export class (`LaporanHarianExport`,
`LaporanBulananExport`, `LaporanPelanggaranExport`) punya method statis
`agregasi()` sebagai satu-satunya sumber kebenaran query — dipakai bersama
oleh preview on-screen di halaman Filament (`getRows()`) DAN oleh export
Excel/PDF. `LaporanPelanggaranExport::agregasi()` memanggil
`LaporanBulananExport::agregasi()` alih-alih menduplikasi query groupBy,
lalu menambah `total_menit_terlambat` dan sort ulang.

### Tiga bug Livewire/Blade yang ditemukan saat implementasi PDF

Semuanya spesifik ke interaksi Livewire action × Blade compiler, bukan bug
logika aplikasi:

1. **Exception renderer Laravel ketimpa.** Livewire's `ExtendBlade`
   mengintersep SEMUA compile Blade selama request Livewire aktif — termasuk
   template exception internal Laravel. Error asli jadi ketutup ParseError
   sekunder di `markdown.blade.php`. Pelajaran: untuk error di dalam
   `wire:click`, selalu cek `storage/logs/laravel.log` langsung, jangan
   percaya halaman error di browser.
2. **`@forelse` + `@php` bersarang rusak saat dikompilasi.** Precompiler
   Livewire merusak `@php...@endphp` yang nested di dalam loop `@forelse`
   (membiarkan `@php` pembuka tidak terkonversi sementara `@endphp` jadi
   `?>` kosong) — menghasilkan PHP tidak valid meski source-nya benar.
   Fix: hindari `@forelse` (pakai `@if/@else/@foreach/@endforeach/@endif`)
   dan hindari `@php...@endphp` bersarang di loop (akses property langsung).
3. **Respons biner dompdf bikin Livewire gagal JSON-encode.**
   `Pdf::loadView(...)->download(...)` balikin `Response` biner mentah;
   Livewire coba JSON-encode-nya untuk respons AJAX-nya →
   `InvalidArgumentException: Malformed UTF-8 characters`. Fix:
   `response()->streamDownload(fn () => print($pdf->output()), $filename)`
   — `StreamedResponse` yang memang didukung eksplisit oleh Livewire untuk
   file download, beda dari `maatwebsite/excel` yang aman karena balikin
   `BinaryFileResponse`.

### Investigasi "data laporan janggal" — dua laporan positif-palsu

Setelah fitur jadi, user melaporkan Excel Rekap Bulanan/Pelanggaran
"janggal" di kolom Alpha/Izin/Cuti/Dinas. Investigasi (tinker, raw query)
membuktikan kode `agregasi()`/`map()` 100% benar — nilai 0 yang dihitung
memang nilai asli, bukan bug. Dua temuan:

- **Zero tampil blank di Excel**: bukan bug kode. Kemungkinan besar setting
  lokal Excel user ("Show a zero in cells that have zero value" nonaktif di
  File → Options → Advanced), karena pola blank-nya konsisten di semua file
  export yang berbeda dan semua kolom numerik, persis gejala setting
  aplikasi, bukan file.
- **"Melebihi Toleransi Bulanan" selalu Tidak**: bukan bug. Semua shift
  (umum/pagi/siang/malam) masih `mode_toleransi='harian'`, belum ada yang
  `'akumulasi_bulanan'` — `Shift::sudahMelebihiToleransiBulanan()` memang
  didesain selalu `false` di luar mode itu. Dikonfirmasi dengan mengubah
  satu shift ke `akumulasi_bulanan` + `audit-menit-terlambat --fix`, hasil
  langsung berubah sesuai ekspektasi (263 baris terkoreksi, angka akumulasi
  masuk akal).

### BUG DITEMUKAN & DIPERBAIKI: desain rotasi simulasi tidak bisa menjamin shift malam terisi

Permintaan user untuk simulasi rotasi 24/7 lebih realistis (banyak unit,
banyak karyawan) awalnya diimplementasikan sebagai: 1 `PolaRotasi` per unit
yang muter pagi→siang→malam→pagi→siang→libur→libur (siklus 7 hari), dengan
3 "grup" karyawan di-offset `tanggal_mulai`-nya buat saling melengkapi.

**Terbukti salah secara matematis**, ditemukan lewat laporan user: Laporan
Harian 7 Oktober 2026 menunjukkan 2 shift kosong total (pagi & malam). Akar
masalah: shift malam cuma menempati 1 dari 7 posisi siklus. Dengan offset
berapapun selama jumlah grup < 7, pasti ada hari di mana TIDAK ADA grup yang
jatuh di posisi malam — bukan kebetulan tanggal 7 Oktober, melainkan 6 dari
7 hari dalam siklus akan selalu kehilangan minimal satu jenis shift.

**Redesign:** bukan 1 tim yang muter 3 jenis shift, tapi 3 tim per unit
(Tim Pagi/Siang/Malam) dengan shift TETAP — cuma kerja/libur yang diputar
5-2. Coverage harian dijamin dari offset individual tiap karyawan dalam tim
(menyebar ke seluruh posisi siklus 0..6), bukan dari struktur pola rotasi.
Ini desain yang dipakai RS sungguhan (tim per shift, bukan 1 tim bergilir).

- `PolaRotasiSeeder`: generate 9 `PolaRotasi` (3 unit × 3 tim), idempotent
  lewat `updateOrCreate`.
- `SimulasiMassalSeeder`: 150 karyawan (30 umum, 120 rotasi tersebar rata ke
  3 unit [Rawat Inap/IGD/ICU] × 3 tim shift), `porsiRotasi` naik dari 0.3 ke
  0.8 supaya representatif untuk skenario RS 24/7. Tiap karyawan dalam tim
  di-offset `tanggal_mulai`-nya `index % panjangSiklus` hari — menyebar ke 7
  posisi siklus, bukan cuma 3.
- `KaryawanSeeder`: referensi nama pola untuk karyawan contoh (Yono Pratama)
  disesuaikan dari `'Rotasi 5 Kerja 2 Libur'` (sudah tidak ada) ke
  `'Tim Pagi - 5 Kerja 2 Libur'` unit Rawat Inap.

### Catatan

- Pembagian karyawan rata 40/40/40 antar unit dan rata antar 3 tim per unit
  — belum proporsional terhadap kebutuhan staf riil RS (mis. Rawat Inap
  biasanya butuh lebih banyak staf daripada ICU). Belum ada keputusan RS
  soal ini, dibiarkan rata dulu.
- Seeder ini (`SimulasiMassalSeeder`) tetap dev-only, dijalankan manual,
  bukan bagian `DatabaseSeeder` — konsisten dengan keputusan fase 49.

## fase 55: verifikasi GenerateJadwalRotasi — berlakuPada() satu-satunya filter, tidak ada jalur lain

Menutup item terakhir di todo.md "Bug aktif". Pertanyaannya bukan apakah
hasil akhirnya benar (sudah dibuktikan `GenerateJadwalRotasiMasaBerlakuTest`
fase 33), tapi apakah itu benar karena `berlakuPada()` dipanggil eksplisit,
atau cuma kebetulan lewat jalur lain (mis. query SQL assignment-level) yang
bisa diam-diam berubah tanpa ketahuan.

### Hasil baca source

`GenerateJadwalRotasi::handle()` cuma punya satu jalur generate: loop
`while` per-tanggal di dalam `foreach` per-assignment. `berlakuPada($tanggal)`
dipanggil persis di awal badan loop, sebelum `posisiSiklusPada()`:

```php
if (! $assignment->berlakuPada($tanggal)) {
    $tanggal->addDay();
    continue;
}
...
$posisi = $assignment->posisiSiklusPada($tanggal);
```

`posisiSiklusPada()` tidak pernah dipanggil untuk tanggal yang `berlakuPada()`-
nya `false`. Query `KaryawanPolaRotasi` di awal `handle()` (filter
`tanggal_mulai <= akhirBulan` dst) cuma menyaring di level assignment/bulan
untuk efisiensi query — bukan pengganti cek per-hari, dan tidak membuat
`berlakuPada()` jadi redundan.

Tidak ada jalur generate lain untuk karyawan rotasi — TukarJadwal (fase 44,
50) cuma memodifikasi baris Jadwal yang sudah ada, tidak pernah membuat baris
baru dari pola rotasi.

### Verifikasi manual (non-destruktif)
```
php artisan jadwal:generate-rotasi 11 2026 --unit="Rawat Inap"
→ Jadwal dibuat/diupdate: 1380 | Dilewati: 0

php artisan jadwal:generate-rotasi 10 2026 --unit="Rawat Inap"
→ Jadwal dibuat/diupdate: 0 | Dilewati: 1426
```

Run kedua (bulan yang jadwalnya sudah pernah digenerate sebelumnya, tanpa
`--overwrite-generate`) sekalian mengkonfirmasi idempotensi: tidak ada baris
yang tertimpa ulang.

**KEPUTUSAN:** tidak ada perubahan kode. Item ditutup sebagai verifikasi,
bukan bugfix.

Tidak ada test baru — `GenerateJadwalRotasiMasaBerlakuTest` (fase 33) sudah
cukup mengunci perilaku ini di level hasil; verifikasi sesi ini murni
pembacaan source untuk memastikan mekanismenya, bukan kebetulan.

## fase 54: teks admin panel bebas nama command CLI

Menutup item todo.md "Teks di admin panel masih bahasa programmer".
Menegakkan larangan di QUICK_CONTEXT: teks yang dibaca admin lewat Filament
tidak boleh menyodorkan `php artisan ...` sebagai solusi, karena admin RS
tidak punya akses terminal.

### Cakupan: 5 tempat, bukan 3

todo.md mencatat 3 tempat (HariLiburForm, JadwalInfolist, HariLiburInfolist).
Grep ulang menemukan 2 tambahan: tooltip kolom `sumber` di `JadwalsTable` dan
helperText `tanggal_baru` di `TukarJadwalForm`. Daftar tulisan tangan di todo
kurang dua; grep ulang lebih andal.

- Semua teks diganti bahasa hasil ("minta admin sistem membuat ulang jadwal
  bulan ini", "dilindungi dari pembuatan ulang jadwal"). Nama command hanya
  tinggal di `runbook.md` dan komentar kode. Grep akhir hanya menyisakan
  komentar dan `Absensi::` biasa.
- `HariLiburInfolist::catatan_cuti_bersama` ternyata sudah usang sejak fase 38
  (menyebut penyesuaian belum dikerjakan, padahal sudah). Diperbarui.

### KEPUTUSAN: membalik keputusan fase 50

Fase 50 sengaja membiarkan peringatan `tanggal_baru` menyebut nama command,
dengan alasan panel dioperasikan IT internal. Dibalik di sini: admin
diperlakukan sebagai staf tanpa akses terminal, mengikuti larangan
QUICK_CONTEXT. Ini asumsi, belum dikonfirmasi ke RS siapa operator panel
sehari-hari. Kalau ternyata IT internal, teks fase 50 bisa dikembalikan.

### Perubahan tambahan: JadwalsTable kolom `sumber`

Closure `color()`, `formatStateUsing()`, dan `tooltip()` kini menerima
`?string` dan memakai `match` dengan cabang default ("Belum diketahui" /
"Sumber jadwal belum tercatat."), bukan `else` implisit yang menampilkan nilai
tak dikenal sebagai "Generate". Kolom `sumber` NOT NULL default `generate`,
jadi null tidak muncul di data nyata; penyebab tepat state null saat evaluasi
belum dipastikan, dan `?string` dipertahankan sebagai pertahanan.

### Test

- `HariLiburResourceTest`: 12 → 15 (View dan peringatan form tanpa nama
  command, catatan cuti bersama sesuai kebijakan fase 38).
- `JadwalResourceTest`: 19 → 22 (penjelasan `sumber` di View tanpa flag CLI
  dalam dua varian, tooltip tabel tanpa flag CLI).
- `TukarJadwalResourceTest`: tidak berubah (20 test). Test untuk helperText
  `tanggal_baru` ditulis lalu DIHAPUS: gagal tiga kali (`$this->instansi`
  tidak ada di `beforeEach` file itu, lalu helperText tidak ter-render lewat
  `fillForm`). Perubahan teksnya terjaga oleh grep bersih, bukan test. Sempat
  ter-commit sebagai test risky tanpa assertion sebelum dihapus (`18dc36c`).

Full suite: 553 test passing (1647 assertions), tanpa gagal dan tanpa risky.

### Catatan

- Test hanya membuktikan nama command TIDAK muncul, bukan bahwa kalimat
  penggantinya mudah dipahami admin awam (celah yang sama seperti fase 29).
  Verifikasi terbaik: buka formnya di browser.
- Pelajaran proses: untuk file test yang belum dilihat, minta potongan
  `beforeEach` dulu sebelum menulis test, jangan mengasumsikan fixture.
- todo.md: "Teks di admin panel masih bahasa programmer" dihapus (selesai).
  "composer audit" dihapus (ditangani fase 53; jalankan ulang sebelum deploy
  pertama). "Keterangan lokasi di halaman cetak QR" dihapus karena
  DIBATALKAN: lokasi fisik sudah ada di tabel `instansi`, satu instansi satu
  QR, label pintu tidak memengaruhi validasi absen. Tidak ada migration,
  SCHEMA.md tidak berubah.
- Item baru di todo.md: tombol aksi di panel untuk membuat ulang jadwal
  (`Artisan::call()` dengan konfirmasi dan ringkasan hasil), karena teks
  admin sekarang menyuruh "minta admin sistem".

## fase 53: audit keamanan dependensi — composer audit bersih

`composer audit` (dijalankan setelah install bacon-qr-code) melaporkan
25 advisory di 6 paket: filament, guzzle, laravel/framework,
league/commonmark, league/flysystem, livewire. Tidak ada dari paket dev
dan tidak dari bacon-qr-code.

### Penilaian keterjangkauan

- Filament (5 advisory, 4 soal MFA): panel TIDAK memakai MFA
  (`multiFactor` tidak ditemukan di PanelProvider), jadi tidak terjangkau.
  Sisanya (kebocoran validitas password di login) tetap ditutup.
- Guzzle, commonmark, flysystem, Laravel (XSS halaman debug), Livewire:
  ditutup lewat update; tidak ada input Markdown dari pihak tak tepercaya.

### Eksekusi (dua commit, tiap langkah diuji suite penuh)

- A: filament 4.11.7 → 4.15.1, livewire, commonmark. 25 → 8 advisory.
- B: laravel/framework 13.18 → 13.35, sanctum 4.3.3, flysystem 3.36,
  guzzle 7.13 → 8.2 (mayor, transitif). 8 → 0 advisory.
- Constraint `filament/filament: ~4.0` mencegah lompat ke v5.

Hasil: `composer audit` bersih. Suite 547 test hijau (1632 assertions)
setelah kedua langkah.

### Catatan

- QUICK_CONTEXT menyebut Filament v4.11.7; perlu diperbarui ke 4.15.1.
- Guzzle 8 tidak tersentuh test (app tidak memanggil HTTP keluar); uji
  khusus kalau nanti ada fitur `Http::` atau mailer berbasis API.
- Jalankan `composer audit` lagi sebelum deploy pertama.

## fase 52: Gambar QR Instansi — ditampilkan, bisa dicetak

Item terakhir dari review UX QrInstansiResource (fase 36): menu "QR Instansi"
sebelumnya cuma memberi string 32 karakter yang harus disalin ke generator
eksternal.

### Desain

- Paket `bacon/bacon-qr-code` (v3.1.1), renderer SVG murni PHP — tidak butuh
  Imagick/GD, tajam di ukuran cetak apa pun. `simple-qrcode` sengaja tidak
  dipakai karena hanya pembungkus paket yang sama.
- `QrInstansi::svg()` jadi satu-satunya sumber gambar QR (infolist dan halaman
  cetak sama-sama memanggilnya). Isi QR = `kode_qr` mentah, persis yang
  divalidasi `AbsensiController::masuk()` — frontend nanti cukup membaca
  string-nya tanpa parsing.
- Halaman cetak (`QrInstansiCetakController`, route
  `qr-instansi.cetak`): QR besar + nama instansi, `@page` A5 default, A4 lewat
  `?ukuran=a4`. Hanya untuk admin (guard `web`; tamu 403).
- QR yang Kedaluwarsa/Nonaktif tetap bisa dibuka, tapi halaman cetaknya memuat
  banner merah "TIDAK BERLAKU — JANGAN DITEMPEL" yang IKUT TERCETAK (bukan
  disembunyikan saat print), supaya QR mati tidak tertempel tanpa ketahuan.
- Infolist menampilkan gambar QR di atas latar putih tetap (terbaca di dark
  mode); helper text lama ("gambar QR belum dibuat di sini") dihapus.
- Tombol "Cetak QR" di tabel (ActionGroup) dan header halaman View, buka tab baru.

### Test

9 test baru di `QrInstansiResourceTest` (svg inline, svg berbeda untuk kode
berbeda, View menampilkan SVG, tombol cetak + URL + tab baru, cetak A5/A4,
peringatan kedaluwarsa & nonaktif, guest ditolak). QrInstansi: 17 → 26 test.
Full suite: 547 test passing (1632 assertions).

### Belum dikerjakan

- Kolom keterangan lokasi ("Pintu masuk utama IGD") di halaman cetak — butuh
  migration, ditunda menunggu keputusan.
- Test hanya membuktikan SVG berubah mengikuti kode, bukan bahwa QR terbaca
  pemindai. Verifikasi pindai fisik dilakukan manual.
- `composer audit` melaporkan 25 advisory di 6 paket (bukan dari paket baru).

## fase 51: KaryawanSeeder tipe_jadwal bug + PengingatBelumAbsenPulang dikunci test

### BUG DITEMUKAN & DIPERBAIKI: Dedi/Siti/Rina tidak pernah di-set tipe_jadwal='rotasi'

Ditemukan saat verifikasi item todo.md "Bug aktif" — user curiga `KaryawanSeeder`
jadi akar masalah "karyawan rotasi tapi tercatat umum" yang sebelumnya
disalahkan ke timing migration backfill (CHANGELOG fase 43). Narasi lama itu
KELIRU: pada `migrate:fresh --seed`, migration backfill jalan di tabel
`karyawan` yang masih kosong, jadi tidak berpengaruh ke data seeder sama
sekali. Penyebab asli: `buatKaryawan()` tidak pernah menerima/menyimpan
`tipe_jadwal`, dan loop karyawan rotasi (Dedi/Siti/Rina) tidak pernah
eksplisit meng-update kolom itu — beda dari Yono (ditambahkan belakangan di
fase 43) yang eksplisit `->update(['tipe_jadwal' => TIPE_ROTASI])`.

Fix: tambah `$karyawan->update(['tipe_jadwal' => Karyawan::TIPE_ROTASI])`
di loop karyawan rotasi. Known Gap #1 lama di PROJECT_CONTEXT.md (soal
backfill vs production) dan catatan "temuan sampingan" di status fase 49
sama-sama perlu dikoreksi — bukan keterbatasan backfill, melainkan bug
seeder yang baru ditutup di sini.

### `PengingatBelumAbsenPulang` × Jadwal T+1 — dikonfirmasi benar, dikunci test

Item todo.md "pengingat pulang rotasi yang Jadwal T+1-nya beda" diselidiki.
Kesimpulan: command ini TIDAK PERNAH melihat tabel `Jadwal` sama sekali —
deadline pulang murni dihitung dari `Absensi.shift_id` (snapshot shift yang
benar-benar dipakai saat clock-in) dan `Absensi.tanggal`. Ini desain yang
BENAR, bukan bug: deadline pulang adalah komitmen fisik terhadap shift yang
sedang dijalani, tidak terkait apa yang dijadwalkan untuk hari berikutnya.
Menghitung ulang deadline dari Jadwal T+1 justru akan SALAH — shift malam
bisa gagal terdeteksi deadline-nya kalau Jadwal T+1 beda jenis atau libur.

2 test baru mengunci independensi ini secara eksplisit (Jadwal T+1 diberi
shift berbeda, dan Jadwal T+1 diberi libur) — supaya kalau nanti ada yang
"merapikan" dengan menambah lookup ke Jadwal, test ini menangkapnya sebagai
regresi.

Full suite: [isi dari php artisan test setelah fix seeder].

### Verifikasi

`karyawan:cek-tipe-jadwal` setelah `migrate:fresh --seed`: **"Semua
konsisten, gak ada masalah ditemukan"** — sebelumnya selalu melaporkan 3
anomali (Dedi/Siti/Rina). Dijalankan ulang setelah `SimulasiMassalSeeder`
(150 karyawan tambahan): tetap bersih.

## fase 50: TukarJadwal × hari libur rotasi — ditelusuri dan ditutup

Item terakhir dari todo.md "Simulasi & data" yang belum pernah ditelusuri
sejak fase 11.

### BUG DITEMUKAN & DIPERBAIKI: `opsiJadwal()` tidak memfilter jenis sama sekali

Dropdown pemilihan Jadwal di `TukarJadwalForm` menawarkan SEMUA baris Jadwal
milik karyawan — termasuk yang `jenis='cuti'`/`'dinas'` hasil sinkronisasi
dari approval Cuti/Dinas. Untuk mode **tukar**, kebetulan tertutup oleh cek
`karyawanCutiDinasApproved()` di rule `jadwal_tujuan_id`. Tapi untuk mode
**pindah**, field itu `visible(false)`/non-`dehydrated` — rule-nya tidak
pernah dievaluasi, jadi TIDAK ADA guard apa pun yang mencegah admin memilih
baris cuti/dinas lalu memindahkan tanggalnya. Ini kontradiksi langsung
dengan kebijakan "baris hasil sinkronisasi dikunci dari modul lain" yang
sudah ditegakkan di `JadwalForm` sejak fase 21/28.

Fix: `opsiJadwal()` sekarang memfilter `whereNotIn('jenis', [JENIS_CUTI,
JENIS_DINAS])`. Jadwal berjenis `libur` SENGAJA TETAP ditampilkan (lihat
keputusan di bawah).

### KEPUTUSAN RS: hari libur (pola rotasi maupun HariLibur) BOLEH jadi objek Tukar/Pindah Jadwal

Dua skenario yang sebelumnya tidak punya keputusan bisnis sama sekali:

- **Mode tukar, satu sisi libur** — karyawan A (libur) menukar dengan B
  (kerja): A jadi kerja mengambil shift B, B jadi libur mengambil slot A.
  Diizinkan sepenuhnya; tidak ada guard tambahan.
- **Mode pindah, memindah hari libur sendiri** — karyawan rotasi memindah
  baris liburnya ke tanggal lain. Diizinkan.

**Keterbatasan yang diterima, BUKAN diperbaiki:** memindah (bukan menukar)
baris Jadwal milik karyawan rotasi meng-`UPDATE` tanggal di tempat (bukan
membuat baris baru + hapus lama), sehingga tanggal asal menjadi tidak punya
baris Jadwal sama sekali. Untuk rotasi, itu berarti ter-flag "Jadwal Hilang"
di Rekap Harian sampai `jadwal:generate-rotasi` dijalankan ulang untuk bulan
itu. Bukan false alarm — generator memang perlu dijalankan ulang untuk
mengisi posisi siklus yang benar di tanggal itu — tapi butuh tindak lanjut
manual karena generator belum terjadwal otomatis (item terpisah di todo.md).

**KEPUTUSAN: diterima sebagai known limitation, TIDAK ditutup dengan
mengisi ulang baris di tanggal asal secara otomatis.** Alternatif itu
dipertimbangkan dan ditolak: tidak ada nilai "benar" yang bisa diisi tanpa
menduplikasi logic `posisiSiklusPada()`/`langkahKe()`/override libur
nasional dari `GenerateJadwalRotasi` ke dalam `TukarJadwal` — persis kelas
masalah single-source-of-truth yang sudah berulang kali ditutup di tempat
lain (`KuotaCuti::sisaUntuk()` fase 26, `Shift::jamMasukString()` fase
14/27), bukan untuk dibuka baru di sini. Keterbatasan ini juga bukan
spesifik soal libur — memindah baris Jadwal kerja biasa milik rotasi
punya konsekuensi struktural yang sama; kemungkinan ini yang sebagian
dimaksud catatan lama fase 11 soal keterbatasan tukar-beda-tanggal.

Mitigasi: `tanggal_baru` di form sekarang menampilkan peringatan eksplisit
khusus untuk karyawan rotasi, menyebut nama command generator-nya (admin
panel ini dioperasikan developer/IT internal, bukan staf SDM awam — beda
konteks dari larangan "jangan sebut command CLI" di JadwalForm/HariLiburForm
yang memang dibaca admin non-teknis).

### Test

3 test baru: `opsiJadwal()` mengecualikan cuti/dinas tapi tetap menampilkan
libur, tukar libur-dengan-kerja berhasil, pindah libur milik sendiri
berhasil.

Full suite: 44/44 untuk filter TukarJadwal (154 assertions). Full suite
project belum dikonfirmasi — jalankan `php artisan test` sebelum push.

## fase 49: SimulasiMassalSeeder — simulasi data besar untuk verifikasi volume

Item dari todo.md "(B) Simulasi & data dummy yang realistis" — rotasi
ber-libur sendiri (satu karyawan) sudah ada sejak fase 43, tapi belum pernah
ada verifikasi di skala besar dengan kombinasi modul yang saling berinteraksi.

### `SimulasiMassalSeeder` baru

Seeder terpisah (BUKAN bagian `DatabaseSeeder`, dijalankan manual) yang
generate 150 karyawan dummy (105 umum, 45 rotasi), 3 bulan ke belakang,
dengan alur: karyawan baru → generate Jadwal lewat `jadwal:generate-bulanan`/
`jadwal:generate-rotasi` yang asli (bukan reimplementasi) → inject Cuti/
Dinas approved acak → simulasi Absensi acak (85% hadir normal, 20% dari itu
terlambat, 5% sengaja dilewati sebagai "lupa absen") → audit otomatis di
akhir (`karyawan:cek-tipe-jadwal`, `absensi:audit-menit-terlambat`).

Seeded (`fake()->seed()`) — hasilnya reproducible, bukan beda-beda tiap
`migrate:fresh --seed`. Insert Absensi pakai `DB::table()->insert()` chunked
500 baris, bukan `Absensi::create()` per baris — overhead event Eloquent
signifikan di volume ribuan baris.

### Verifikasi manual pasca-seed (query SQL + command), semua BERSIH

- Cuti/Dinas approved pada karyawan rotasi: 10/10 baris Jadwal dalam rentang
  cuti berhasil ketimpa `jenis='cuti'`, `shift_id=NULL` — termasuk rentang
  multi-hari yang mencakup hari libur pola rotasi. Mengkonfirmasi keputusan
  RS #6 (potong kuota penuh) kelihatan benar di data, bukan cuma di kode.
- `KuotaCuti.semester`: 15/15 baris sesuai bulan pengajuan (≤Juni=1, >Juni=2)
  — termasuk kasus Agustus (semester 2) yang sempat jadi area rawan salah
  hitung.
- Tidak ada duplikat row `kuota_cutis` per (karyawan, jenis, tahun, semester)
  — unique constraint fase 46 kerja dengan benar.
- Tidak ada Absensi `alpha` palsu untuk karyawan rotasi di hari yang
  Jadwal-nya `libur` menurut pola.
- `absensi:rekap-harian` end-to-end: 7 karyawan yang sengaja "dilewati" oleh
  seeder (simulasi lupa absen) berhasil ter-mark alpha dengan benar lewat
  command ini, termasuk 1 karyawan rotasi (shift piket).
- `absensi:audit-menit-terlambat`: 0 salah dari 7182 baris Absensi.

### Temuan (bukan bug baru, known gap lama ketangkep otomatis)

Audit `karyawan:cek-tipe-jadwal` di akhir seeder menandai Dedi/Siti/Rina
sebagai "tipe umum tapi tidak punya KaryawanShift" — ini known gap yang
sudah tercatat sejak CHANGELOG fase 43 (migration backfill `tipe_jadwal`
fase 13 jalan sebelum `KaryawanSeeder` mengisi data, defaultnya jatuh ke
'umum'). Tidak relevan untuk simulasi ini, tapi mengkonfirmasi command audit
otomatis di akhir seeder efektif menangkap drift data tanpa perlu
instrumentasi tambahan.

### Belum ditelusuri

TukarJadwal × hari libur rotasi tetap belum tersentuh simulasi ini — seeder
tidak membuat pengajuan TukarJadwal sama sekali. Masih item terbuka.

Full suite tidak berubah (seeder dev tools, tidak ada test otomatis untuk
seeder simulasi, sama seperti `AbsensiSimulasiSeeder`).

## fase 48: TukarJadwal — admin bisa membatalkan pengajuan macet di menunggu_rekan

Keputusan RS (8 Okt 2026, item terakhir dari 6 keputusan yang menggantung):
tombol manual "Batalkan", admin-only (bukan expiry otomatis lewat
scheduler).

### Desain

`menunggu_rekan` murni status flag — tidak ada reservasi ke tabel `Jadwal`
sama sekali. Baris jadwal pengaju & rekan tujuan tetap utuh di tangan
masing-masing sampai `approveAndSwap()` benar-benar dijalankan; "kuncian"
anti-rebutan di `TukarJadwalController::ajukan()` cuma query status, jadi
otomatis lepas begitu status berubah. Konsekuensinya: pembatalan ini aman
tanpa rollback apa pun.

Status akhirnya diarahkan ke `rejected` yang sudah ada di enum — TIDAK
menambah nilai enum baru (mis. `dibatalkan`) untuk satu tombol admin.
Dibedakan dari reject biasa lewat prefix eksplisit di `catatan_approval`
("[Dibatalkan admin — rekan tidak merespons] ..."), jadi tetap terbaca
jelas di histori siapa (`approved_by`), kapan (`approved_at`), kenapa.

`TukarJadwal::batalkanOlehAdmin()` menolak kalau status bukan
`menunggu_rekan` — pengajuan yang sudah `menunggu_admin` tetap lewat
tombol Tolak biasa, bukan tombol ini.

Tidak ada perubahan di `TukarJadwalController.php` (API) sama sekali —
keputusan RS eksplisit admin-only, dan Filament panel sudah terisolasi
dari karyawan, jadi syaratnya otomatis terpenuhi tanpa guard tambahan.

### Test

4 test baru: 2 model-level (`batalkanOlehAdmin()` sukses + ditolak kalau
status salah), 2 Filament (tombol visible/hidden sesuai status, klik
tombol beneran lewat `livewire()->callTableAction()`).

Full suite: ditunggu hasil `php artisan test` penuh.

---

## RINGKASAN: 6 keputusan RS (8 Okt 2026) — semua dieksekusi

Fase 45-48 menuntaskan seluruh backlog "Kebutuhan masukan dari pihak RS"
yang terakumulasi sejak fase 19-43:

1. Grace period 15 menit di pengingat masuk — dipertahankan, tidak ada
   perubahan kode.
2. Enum `absensi.status='sakit'` → jenis cuti "Sakit" lewat alur Cuti biasa
   (fase 45). Opsi `'sakit'` dicabut dari form admin & rekap API.
3. KuotaCuti semesteran khusus Cuti Tahunan (fase 46). Kolom
   `semester`/`periode_kuota` baru, sisa semester 1 hangus di semester 2.
4. Izin auto-approved, endpoint self-service `jam_kembali` (fase 47).
5. TukarJadwal: tombol "Batalkan" admin-only untuk status `menunggu_rekan`
   yang macet (fase 48).
6. Cuti/Dinas approved di hari libur pola rotasi tetap potong kuota penuh —
   dikonfirmasi disengaja, bukan bug (dokumentasi, tidak ada perubahan kode).

Test bertambah dari 517 (awal fase 45) menjadi [isi dari hasil full suite].

## fase 47: Izin auto-approved, endpoint jam_kembali self-service

Keputusan RS (8 Okt 2026): izin keluar sementara itu darurat/insidental,
tidak realistis menunggu approval admin dulu.

### Auto-approve

`IzinController::ajukan()` sekarang langsung menyimpan `status='approved'`,
`approved_by=null` (sengaja — bukan admin yang approve), `approved_at=now()`.
Tidak ada status enum baru; `scopeApproved()`/`isApproved()` dari
`HasApprovalWorkflow` sudah cukup.

Admin TETAP bisa menolak (reject) izin yang sudah auto-approved secara
retroaktif kalau ternyata tidak sah — itulah peran approval yang masih
tersisa. `IzinsTable::reject` guard-nya diubah dari `isPending()` jadi
`status !== 'rejected'`, karena sejak auto-approve izin dari API tidak
pernah lagi berstatus pending — guard lama akan membuat tombol Tolak mati
total untuk hampir semua kasus nyata.

### Endpoint baru: PATCH /api/izin/{id}/jam-kembali

Karyawan mengisi `jam_kembali` sendiri setelah balik dari izin. Cuma bisa
sekali (ditolak kalau `jam_kembali` sudah terisi) — "siapa & kapan mengisi"
cukup terbaca dari `updated_at` tanpa kolom/tabel log terpisah. Koreksi
setelah terisi harus lewat admin (Filament).

### `batalkan()` — dasar pembatalan diganti dari status ke jam_kembali

Guard lama (`isPending()`) tidak akan pernah terpenuhi lagi sejak
auto-approve. Diganti: boleh dibatalkan selama `jam_kembali` masih kosong
(izin masih "berjalan"; aman karena Izin sengaja tidak sync ke
Absensi/kuota — tidak ada efek samping yang perlu di-undo).

### Test

`IzinControllerTest`: assertion `batalkan()` & `ajukan()` disesuaikan ke
semantik baru (approved otomatis, bukan pending). 8 test baru untuk endpoint
`isiJamKembali()` (isi sukses, ditolak kalau sudah terisi, ditolak kalau
jam_kembali < jam_keluar, 404 milik orang lain).

Catatan proses: assertion `jam_kembali` sempat salah format dua kali
berturut-turut — field ini tidak di-cast ke Carbon (beda dari
`Shift::jam_masuk`), jadi keluar dari DB sebagai `H:i:s` (`11:30:00`) bukan
`H:i` yang dikirim di request. Kuirk ini sudah tercatat di todo.md sejak
lama ("Format jam di respons Izin & Lembur belum seragam") — insiden ini
menegaskan kenapa dia perlu diseragamkan suatu saat, bukan cuma kosmetik.

Full suite: **529 test passing (1572 assertions)** — naik dari 525.

## fase 46: KuotaCuti semesteran untuk Cuti Tahunan

Keputusan RS: kuota Cuti Tahunan dipecah per semester (bukan per tahun
kalender penuh), khusus jenis cuti ini — jenis cuti lain tetap tahunan.
Default_kuota 12 hari/tahun dibagi rata jadi 6/6 per semester. Sisa semester
1 yang tidak terpakai HANGUS saat masuk semester 2 — bukan carry-over.

### Skema

- `jenis_cutis.periode_kuota` enum(tahunan/semesteran), default tahunan.
- `kuota_cutis.semester` tinyint, default **0** (bukan nullable) — sentinel
  "tidak semesteran". Sengaja bukan NULL: MySQL tidak menganggap dua NULL
  sama di unique index, jadi kalau kolom ini nullable, constraint
  `(karyawan_id, jenis_cuti_id, tahun, semester)` bisa tembus diam-diam
  untuk jenis cuti tahunan.
- Index composite lama di-drop SETELAH yang baru dibuat, bukan sebelumnya —
  urutan terbalik gagal dengan error 1553 (`karyawan_id` butuh index yang
  menaunginya terus-menerus selama ada FK ke `karyawan`, InnoDB requirement).
- `JenisCuti::semesterDari(Carbon $tanggal): int` — bulan 1-6 = semester 1,
  7-12 = semester 2; return 0 untuk jenis cuti yang `periode_kuota`-nya
  tahunan (konsisten dengan sentinel `KuotaCuti.semester`).

### Dampak ke `default_kuota`

`default_kuota` sekarang konsisten berarti "kuota per baris periode" —
untuk jenis tahunan itu kuota setahun, untuk jenis semesteran itu kuota per
semester. Cuti Tahunan di seeder berubah dari 12 ke **6**. Tidak perlu logika
bagi-2 di mana pun.

### Titik yang disentuh

- `KuotaCuti::untuk()`/`sisaUntuk()`/`pastikanUntuk()` — tambah parameter
  `$semester = 0`, backward compatible untuk semua pemanggil jenis cuti
  tahunan (tidak perlu ubah signature call lama).
- `Cuti::hariPendingUntuk()` — tambah `$semester = 0`, scope ke bulan-bulan
  semester itu saja kalau diisi. `Cuti::afterApprove()` — hitung semester
  dari `JenisCuti::semesterDari()`, teruskan ke `pastikanUntuk()` & lock
  query.
- `CutiForm.php` (Filament) & `CutiController::ajukan()` (API) — dua-duanya
  dapat validasi cross-semester (sejajar dengan cek lintas-tahun yang sudah
  ada sejak fase 23) DAN cek kuota yang semester-aware. Sebelumnya sempat
  kelewat di API — form Filament duluan yang diperbaiki, baru ketahuan API
  belum disentuh saat scan test `--filter=Cuti` tidak menunjukkan satupun
  test yang menyentuh kolom semester.
- `CutisTable::infoKuota()` (warna tombol approve) — semester-aware.
- `CutiController::kuota()` — **perubahan bentuk response**: jenis cuti
  semesteran sekarang muncul sebagai 2 baris (`semester: 1` dan `semester: 2`)
  bukan 1 baris, field `semester` baru (null untuk jenis tahunan). Aman
  diubah sekarang karena modul Cuti belum pernah diimplementasikan di
  frontend Flutter sama sekali (lihat todo.md "Ditunda — Sinkronisasi
  Frontend") — tapi WAJIB diperhitungkan saat mulai sinkronisasi FE nanti.

### Catatan proses

Scan `--filter=Cuti` sempat lolos 100% (100 test) padahal tidak satu pun
menyentuh kolom semester — persis pola "0 salah dari populasi yang semuanya
cacat" di fase 26: hijau karena tidak diuji, bukan karena diverifikasi benar.
4 test model + 4 test API baru ditulis khusus untuk menutup celah itu
sebelum commit.

Test baru: `KuotaCutiSemesterTest` (4 test model-level), 
`CutiControllerSemesterTest` (4 test API-level, termasuk assert bentuk
response `kuota()` yang berubah).

Full suite: **525 test passing (1563 assertions)** — naik dari 517.

## fase 45: keputusan RS — migrasi 'sakit' ke alur Cuti, konfirmasi kuota rotasi

Dua keputusan RS yang sebelumnya menggantung (lihat Known Gap) sekarang final.

### Enum `absensi.status = 'sakit'` → jenis cuti "Cuti Sakit"

Keputusan RS: sakit diajukan lewat modul Cuti (perlu lampiran surat dokter,
kuota unlimited), bukan status Absensi manual. `JenisCutiSeeder` ternyata
sudah pas sejak awal (`perlu_lampiran=true`, `potong_kuota=false`, pola sama
dengan Cuti Melahirkan/Menikah) — tidak ada perubahan di sana.

Yang diubah:
- `AbsensiForm`: opsi `'sakit'` dicabut dari dropdown status. Dipilih manual
  di sini artinya baris Absensi tidak terhubung ke pengajuan Cuti apa pun
  (tidak ada lampiran surat dokter) — melawan dasar keputusan RS.
- `AbsensiController::rekap()`: baris `'sakit'` dihapus dari response.
  `absensi.status` sekarang tidak akan pernah lagi bernilai `'sakit'` —
  `Cuti::afterApprove()` selalu menulis `'cuti'` apapun jenis cutinya — jadi
  baris itu akan selalu 0 dan menyesatkan kalau dibiarkan.

**KEPUTUSAN:** kolom enum `absensi.status` di DB TETAP punya opsi `'sakit'`
— sengaja tidak di-migration-hapus. Jadi dead value permanen sekarang, tapi
menghapusnya dari enum MySQL berisiko (terutama kalau ada data lama yang
masih memakainya) untuk manfaat yang nol — opsi yang tidak pernah dipilih
UI dan tidak pernah ditulis sistem itu harmless.

### Cuti/Dinas di hari libur pola rotasi — potong kuota penuh dikonfirmasi

Test dokumentasi di fase 43 (`afterApprove()` tetap memotong kuota penuh
untuk tanggal yang menurut pola rotasi karyawan itu sebenarnya harinya
libur) dikonfirmasi RS sebagai perilaku yang DISENGAJA, bukan bug. Tidak ada
perubahan kode — item ini keluar dari daftar Known Gap.

Suite: 517 test passing (1543 assertions) — tidak berubah dari sebelumnya,
tidak ada test yang pernah menguji key `'sakit'` secara eksplisit.

## fase 44: TukarJadwal — label dropdown libur, Jadwal hasil swap dilindungi dari generator — selesai

Commit `799315a`.

### BUG: label dropdown error untuk Jadwal libur

`TukarJadwalForm::opsiJadwal()` mengakses `$jadwal->shift->nama_shift` tanpa
cek null. Untuk baris `jenis = libur` (`shift_id` null), `$jadwal->shift`
adalah null — warning "Attempt to read property on null", label tampil
rusak. Muncul setiap kali admin membuka form TukarJadwal untuk karyawan
rotasi yang punya hari libur di polanya. Sekarang tampil `"(Libur)"`.

### BUG LEBIH SERIUS: Jadwal hasil swap tidak dilindungi dari generator

`TukarJadwal::approveAndSwap()` mengubah `karyawan_id` dan `tanggal` pada
swap, tapi tidak pernah menandai `sumber = 'manual'`. Untuk karyawan rotasi,
baris Jadwal dibuat `jadwal:generate-rotasi` dengan `sumber = 'generate'`.
Kalau command itu dijalankan ulang dengan `--overwrite-generate` (misalnya
setelah pola rotasi diperbaiki), baris yang sudah ditukar lewat TukarJadwal
yang disetujui ikut **tertimpa diam-diam**, karena `sumber`-nya tidak pernah
diubah.

Ini bukan bug spesifik rotasi-libur — berlaku untuk semua TukarJadwal pada
karyawan rotasi, ditemukan lewat verifikasi simulasi rotasi berlibur (fase
43). Perbaikannya menerapkan kebijakan `sumber=manual` yang sudah ada sejak
fase 15 dan 28 ("manual = dilindungi dari generator"), bukan keputusan
bisnis baru. `approveAndSwap()` sekarang menandai kedua Jadwal (`jadwalA`
dan `jadwalB` pada mode tukar, atau `jadwalA` saja pada mode pindah) sebagai
`sumber = 'manual'` saat disetujui.

### Test

`TukarJadwalResourceTest`: 2 test baru — label dropdown tidak error untuk
Jadwal libur, `approveAndSwap()` menandai kedua Jadwal `sumber=manual`.

Full suite: 515 → 517 test passing.

---

## fase 43: simulasi rotasi berlibur — seeder, pesan masuk, dokumentasi kuota — selesai

Commit `3cd7eef`.

### Data simulasi baru

Seeder rotasi sebelumnya (Dedi/Siti/Rina) kerja nonstop 15 hari tanpa satu
pun langkah libur — jalur "karyawan rotasi sedang libur" tidak pernah
dilewati sama sekali, baik manual maupun di test. `PolaRotasiSeeder` baru
menambahkan pola "Rotasi 5 Kerja 2 Libur" (unit Rawat Inap, siklus 7 hari:
pagi/siang/malam/pagi/siang/libur/libur), sengaja `berlaku_saat_libur_nasional
= false` — kebalikan dari pola IGD yang sudah punya test di fase 39, supaya
jalur "libur nasional memaksa override untuk unit non-24-jam" juga punya
data uji. Karyawan baru Yono Pratama di-assign ke pola ini lewat
`KaryawanPolaRotasi`, bukan lewat Jadwal manual seperti Dedi/Siti/Rina —
supaya `jadwal:generate-rotasi` dan jalur rotasi-libur bisa diuji dan
diklik manual di admin panel.

Jadwal tidak digenerate otomatis di seeder; jalankan manual setelah seed:
`php artisan jadwal:generate-rotasi {bulan} {tahun}`. Terverifikasi siklus 7
hari berulang benar sepanjang bulan.

**Temuan sampingan:** setelah `migrate:fresh --seed`, Dedi/Siti/Rina
terverifikasi `tipe_jadwal = umum`, bukan `rotasi` — backfill migration fase
13 jalan sebelum seeder mengisi data, jadi tidak ada yang di-backfill. Bukan
bug baru, ini Known Gap #1 di PROJECT_CONTEXT yang sekarang terkonfirmasi
penyebabnya. `GenerateJadwalRotasi` tidak pernah menjangkau ketiganya karena
memfilter `tipe_jadwal = 'rotasi'` — tidak berdampak nyata karena mereka
memang tidak dijadwalkan lewat command itu.

### BUG: pesan absen masuk keliru untuk rotasi yang sedang libur

`AbsensiController::masuk()` menyamakan dua kasus berbeda: "tidak ada Jadwal
sama sekali" (anomali, lihat RekapHarian "jadwal_hilang") dan "Jadwal ada,
tapi hari ini memang libur sesuai pola" — keduanya mendapat pesan "Tidak ada
shift aktif untuk hari ini. Hubungi admin." Karyawan yang sedang libur sah
diberi pesan seolah ada yang salah di sistem. Sekarang dipisah tiga kasus:
tidak ada Jadwal (pesan lama, tetap "Hubungi admin"), Jadwal `jenis=libur`
("Hari ini jadwal Anda libur, tidak perlu absen masuk."), dan guard jaga-jaga
untuk Jadwal ada tapi `shift_id` null di luar kasus libur (seharusnya sudah
tertangkap cek cuti/dinas di atas).

### DIDOKUMENTASIKAN, BELUM DIPERBAIKI: Cuti/Dinas di hari libur rotasi tetap potong kuota penuh

`Cuti::afterApprove()` men-sync Jadwal dan memotong kuota untuk setiap
tanggal dalam rentang pengajuan, tanpa cek apakah tanggal itu sebenarnya
hari libur menurut pola rotasi karyawan. Berbeda dari karyawan umum (generator
skip hari non-`hari_kerja`, jadi tidak pernah "buang" kuota di hari libur),
karyawan rotasi yang mengajukan cuti mencakup hari liburnya sendiri tetap
kena potong kuota penuh, dan Jadwal `libur` tertimpa jadi `cuti`.

Ini keputusan bisnis yang belum pernah dibahas — bukan diperbaiki sekarang.
Perilaku saat ini dikunci lewat test dokumentasi di `CutiTest` (mengikuti
pola `is_cuti_bersama` fase 29), supaya kalau nanti dibalik, itu perubahan
sadar bukan kebetulan. Masuk ke "Kebutuhan masukan dari pihak RS" di
todo.md.

### Test

`AbsensiControllerTest`: 1 test baru (pesan rotasi-libur).
`CutiTest`: 1 test dokumentasi baru.

Full suite: 513 → 515 test passing.

## fase 42: menutup celah akumulatif KuotaCuti saat row belum ada — selesai

**KEPUTUSAN RS:** approve tidak boleh melebihi kuota, berlaku sama untuk
admin (Filament) dan API — tidak ada lagi asimetri longgar/ketat.

### Celah yang ditutup

Sejak fase 22, `Cuti::afterApprove()` membiarkan approve lolos tanpa
pemeriksaan kalau row `KuotaCuti` untuk kombinasi karyawan/jenis/tahun belum
pernah dibuat — row-nya tidak pernah di-increment, jadi cuti yang sudah
approved tidak pernah masuk hitungan `terpakai`. Fallback `default_kuota` di
`CutiController::ajukan()` cuma membatasi pengajuan yang masih pending.
Akibatnya karyawan bisa mengajukan `default_kuota` hari, approve, mengajukan
lagi, approve, tanpa batas sepanjang tahun selama row belum dibuat manual.

### Perbaikan

- `KuotaCuti::pastikanUntuk()` baru — `insertOrIgnore` row dengan
  `kuota = default_kuota`, `terpakai = 0`. Dipanggil HANYA dari
  `Cuti::afterApprove()`, sebelum `lockForUpdate()`, di dalam transaksi yang
  sama. Jalur baca (`untuk()`, `sisaUntuk()`, Infolist, tabel, endpoint kuota)
  TIDAK memanggil ini — row tetap tidak dibuat sekadar karena dibaca.
- `Cuti::afterApprove()`: row sekarang selalu ada sebelum dikunci, jadi
  cabang "row belum ada = dibiarkan lolos" dihapus. Approve yang melebihi
  kuota (termasuk saat row baru dibuat dari `default_kuota`) tetap melempar
  `KuotaCutiTidakCukupException` dan di-rollback oleh transaksi — row kuota
  yang baru dibuat ikut rollback, bukan tertinggal dengan `terpakai` salah.
- `CutiForm` (Filament): placeholder info kuota dan pesan validasi
  `tanggal_selesai` diperbarui — row belum ada sekarang berarti "dipakai
  default_kuota dan tetap diperiksa", bukan "tidak akan memotong kuota".
- `CutisTable::infoKuota()`: keadaan `belum_ada_row` (warna warning,
  "approve tetap bisa, tapi tidak akan memotong kuota") dihapus. 3 keadaan
  sekarang: `tidak_potong`, `aman`, `kurang` — sisa dihitung dari
  `default_kuota` saat row belum ada, sama seperti `CutiForm`.

### Data existing (dev, belum ada production)

Backfill dua langkah dijalankan manual di database dev untuk memverifikasi
query sebelum dipakai di deploy pertama:
1. `INSERT IGNORE` — isi row untuk kombinasi yang belum pernah punya row,
   `terpakai` dihitung dari `SUM(jumlah_hari)` cuti approved.
2. `UPDATE` — perbaiki `terpakai` untuk row yang SUDAH ada tapi nilainya
   tidak cocok dengan total cuti approved (mis. dibuat manual lewat
   Filament sebelum ada cuti approved).

Query selisih (`WHERE k.terpakai <> COALESCE(a.total, 0)`) WAJIB dijalankan
dan ditinjau manusia sebelum langkah 2 — row yang `terpakai`-nya LEBIH BESAR
dari seharusnya mengindikasikan koreksi manual admin yang bisa tertimpa.
Belum relevan sekarang (belum ada data production), tapi WAJIB dijalankan
saat deploy pertama kalau sudah ada histori Cuti approved dari sebelum fase
ini. Prosedur lengkap dicatat di `runbook.md` (bagian darurat/one-off).

### Test

- `KuotaCutiTanpaRowTest` (baru): approve tanpa row membuat row dengan
  `terpakai` benar, approve yang melebihi `default_kuota` ditolak dan
  row ikut rollback, dua approve berurutan tidak bisa melewati kuota total,
  membaca sisa kuota lewat API tidak membuat row.
- `CutiTest` (unit): test lama yang mengasumsikan "approve tanpa row tidak
  membuat KuotaCuti" diubah jadi mengunci perilaku baru.
- `CutiResourceTest`: test warna tombol approve untuk "row belum ada" dipecah
  jadi dua — `success` kalau `jumlah_hari` di bawah `default_kuota`, `danger`
  kalau melebihi. Keadaan `warning` untuk "row belum ada" dihapus karena
  tidak lagi berlaku.

Full suite: 507 → 513 test passing.

### Item todo yang ditutup

"KuotaCuti: tutup celah akumulatif saat row belum ada" — bagian (b) dari
item gabungan di todo.md selesai. Bagian (a) (periode semesteran) tetap
menunggu keputusan RS, dan sekarang tidak lagi mendesak karena celahnya
sudah tertutup secara independen.

## fase 41: AbsensiSimulasiSeeder dikunci test invarian — selesai

Commit `346da60`.

### Tiga perbaikan di seeder

- **Lookup shift per instansi.** `Shift::where('nama_shift', 'umum')` sebelumnya
  tanpa filter instansi. Karena `nama_shift` boleh duplikat antar instansi
  (fase 30), seeder bisa mengambil shift milik instansi lain. Sekarang dicari
  lewat `instansi_id` karyawan.
- **Akumulasi di-reset tiap ganti bulan.** Loop menjumlahkan menit telat tanpa
  melihat bulan. Simulasi yang dijalankan di awal bulan membawa menit telat
  bulan lalu ke KPI bulan ini, padahal mode akumulasi bulanan menghitung per
  bulan.
- **Hari bukan `hari_kerja` dilewati.** Seeder sebelumnya bisa menulis absensi
  di Sabtu atau Minggu. Sekarang hari itu dilewati dengan peringatan di konsol.

### Yang ternyata sudah benar

Invarian `DATE(waktu_masuk) == tanggal` sudah benar sejak fase 27, karena
`waktu_masuk` dibangun dari `$tanggal->copy()`. Item todo lama tentang bug itu
tidak perlu diperbaiki di kode, cukup dikunci test.

### Test

`AbsensiSimulasiSeederTest` (tests/Feature/Seeder/):
- `waktu_masuk` selalu jatuh di tanggal baris absensi
- tidak ada absensi di akhir pekan
- akumulasi di-reset saat simulasi melewati awal bulan

Full suite: 507 test passing (1520 assertions) sebelum test akumulasi lintas
bulan ditambahkan. Angka final perlu dicatat setelah suite dijalankan ulang.

## fase 40: absen pulang shift malam tidak lagi terkunci ke hari ini — selesai

Commit `f8a57a7`.

### BUG: karyawan shift malam tidak bisa absen pulang

`AbsensiController::pulang()` mencari absen masuk dengan `whereDate('tanggal', today())`.
Karyawan shift malam yang masuk tanggal T lalu pulang pagi T+1 mendapat
"Anda belum melakukan absen masuk hari ini" (422), padahal pengingat pulang
sudah benar mengirim notifikasi di jam yang sama.

Sekarang pencarian memakai jendela hari ini dan kemarin. Baris yang masih
terbuka (belum pulang) diutamakan, lalu yang paling baru. Pesan "sudah absen
pulang" tidak lagi menyebut "hari ini", karena baris yang sudah pulang bisa
bertanggal kemarin.

### Test

`AbsensiControllerTest`: 4 test baru di `describe('pulang: shift malam & jendela dua hari')`
(shift malam pulang T+1, dua baris terbuka memilih yang terbaru, di luar jendela ditolak,
pulang kedua ditolak dengan pesan yang benar).

Full suite: 505 test passing (1515 assertions).

---

## fase 39: pengingat absen per-absensi & rotasi ikut Jadwal saat libur nasional — selesai

Commit `409f357`.

### Pengingat pulang: dedup per absensi, bukan per hari

Dedup sebelumnya mencari notifikasi `belum_absen_pulang` yang dibuat hari ini. Akibatnya
notifikasi shift malam (T+1 pagi) bisa memblokir pengingat absensi lain yang deadline-nya
jatuh di hari yang sama. `BelumAbsen` sekarang menyimpan `absensi_id` dan `tanggal` shift
(bukan tanggal kirim), dan dedup pulang memakai `absensi_id`.

### Pengingat masuk: teks rusak & dedup per tanggal shift

Teks "Pulang: ..." ditulis `{jamPulangString()}` tanpa `$`, sehingga karyawan menerima
teks harfiah. Diperbaiki memakai helper. Dedup masuk memakai `data->tanggal`.

### KEPUTUSAN: rotasi ikut Jadwal, tidak dicek ulang lewat HariLibur

`shiftYangDiharapkanPada()` sebelumnya mengembalikan null untuk semua karyawan saat
ada libur nasional, termasuk rotasi. Padahal `GenerateJadwalRotasi` sengaja
mempertahankan shift untuk pola `berlaku_saat_libur_nasional = true` (IGD/ICU).
Sekarang rotasi hanya membaca Jadwal (sumber kebenaran tunggal untuk rotasi).
Libur instansi hanya berlaku untuk karyawan umum.

**Efek ke data:** rotasi IGD yang libur nasional lalu tidak absen akan tercatat
alpha oleh RekapHarian. Tim IGD perlu diberi tahu sebelum deploy.

### Test

`PengingatBelumAbsenPulangTest` (8 test) dan `PengingatBelumAbsenTest` (12 test),
termasuk regresi untuk rotasi IGD dan rotasi non-24 jam saat libur nasional.

Full suite: 481 → 501 test passing.

### Catatan

Notifikasi lama di database belum punya `absensi_id`, jadi dedup untuk notifikasi
yang sudah ada bisa meleset sekali di hari deploy. Dampaknya paling buruk satu
pengingat tambahan.

## fase 38 lanjutan: test generator rotasi untuk cuti bersama

- `CutiBersamaRotasiTest` (baru): cuti bersama tidak mengubah hasil
  `jadwal:generate-rotasi`, dan libur nasional tetap meng-override pola yang
  tidak berlaku saat libur nasional.
- Factory `PolaRotasiFactory` dan `KaryawanPolaRotasiFactory` dibuat. Tanggal
  dibuat tetap, dan `langkah` diisi dari test, bukan dari default factory.
- Suite: 476 → 478 test passing (1473 assertions).

## fase 38: cuti bersama tidak meliburkan (kebijakan BUMS)

### Keputusan

Di RS ini cuti bersama tidak meliburkan karyawan. Sebagai RS BUMS, cuti
bersama yang ditetapkan pemerintah hanya berlaku untuk ASN. Karyawan tetap
masuk, dan yang ingin libur harus mengajukan cuti biasa. Kebijakan ini tidak
bisa diketahui dari kode saja, sehingga dicatat di sini.

Libur nasional tetap meliburkan seperti sebelumnya.

### Perubahan

- `HariLibur::scopeMeliburkan()`: hanya baris dengan `is_cuti_bersama = false`.
  Dipakai di semua tempat yang memutuskan "libur atau tidak".
- `Karyawan::shiftYangDiharapkanPada()`: cek libur instansi memakai scope.
  TODO `is_cuti_bersama` di helper dihapus.
- `GenerateJadwalBulanan`: cuti bersama menghasilkan Jadwal `reguler`.
- `GenerateJadwalRotasi`: cuti bersama tidak menimpa pola rotasi.
- `RekapHarian`: cuti bersama tidak menghasilkan Absensi `libur`. Karyawan
  yang tidak absen dan tidak cuti approved menjadi alpha.
- `HariLiburForm`: peringatan "jangan didaftarkan" dihapus. Toggle menjadi
  reaktif dan helper text menjelaskan kebijakan. Peringatan dampak jadwal
  tidak muncul untuk cuti bersama.

### Data yang sudah ada

Tidak ada Jadwal `libur` untuk cuti bersama di database saat fase ini
dikerjakan (dicek dengan query join `jadwals` dan `hari_liburs`). Tidak ada
data yang perlu dibersihkan.

### Test

`CutiBersamaTest` (baru): shift tetap ditemukan pada tanggal cuti bersama,
rekap menghasilkan alpha, generator bulanan menghasilkan reguler, dan libur
nasional tetap menghasilkan libur.

Suite penuh: 472 → 476 test passing (1470 assertions).

### Belum dikerjakan

- Test `GenerateJadwalRotasi` untuk cuti bersama. Butuh factory `PolaRotasi`
  dan `KaryawanPolaRotasi` yang belum ditulis.

## fase 37: pengingat absen & rekap harian pakai sumber kebenaran tunggal + test

### Sumber kebenaran tunggal: `Karyawan::shiftYangDiharapkanPada()`

Sebelumnya `PengingatBelumAbsen` dan `RekapHarian` masing-masing punya logika
sendiri untuk menentukan "karyawan seharusnya kerja hari ini?". Dua versi itu
sudah menyimpang: pengingat tidak mengecek libur, cuti, atau dinas sama sekali,
dan rotasi tidak pernah masuk daftar notifikasi.

Helper baru menentukan shift yang diharapkan pada suatu tanggal. Urutan cek:
cuti/dinas approved, libur instansi, Jadwal (rotasi wajib punya Jadwal, umum
boleh fallback ke assignment shift periode + pola hari_kerja). `null` berarti
tidak wajib masuk.

`Karyawan::jadwalRotasiHilangPada()` dipisah dari helper di atas karena
`null` dan "jadwal hilang" adalah dua kondisi yang berbeda: yang pertama
normal, yang kedua anomali yang perlu dicek admin.

### Bug yang ditutup

- `PengingatBelumAbsen` dan `PengingatBelumAbsenPulang`: tidak ada guard libur,
  cuti, atau dinas approved. Karyawan yang sedang cuti dikirimi "belum absen".
- `PengingatBelumAbsenPulang`: shift malam salah hitung. Deadline sekarang
  dihitung dari tanggal absen masuk; jika jam pulang <= jam masuk, deadline
  digeser ke hari berikutnya.
- Karyawan rotasi tidak pernah dapat notifikasi, karena query dimulai dari
  KaryawanShift. Sekarang pengingat pulang mengambil kandidat dari Absensi yang
  sudah masuk, sehingga rotasi ikut tercakup.
- `RekapHarian`: `shift_id` sebelumnya dapat berisi objek, sekarang diisi id.
  Blok duplikat (alpha dan libur) di dalam loop dihapus, sehingga setiap
  karyawan paling banyak mendapat satu Absensi per hari.
- `RekapHarian`: statistik `libur_personal` sekarang terisi untuk Jadwal jenis
  `libur`. Sebelumnya jatuh ke `libur_mingguan`.

### Keputusan

- Grace period 15 menit di pengingat masuk (deadline = jam masuk + toleransi +
  15) dipertahankan sebagai perilaku saat ini. Belum dikonfirmasi ke RS;
  dicatat di todo.md.
- `is_cuti_bersama` sengaja TIDAK dibedakan dulu. Helper memperlakukan semua
  `HariLibur` sebagai libur, sama seperti command lain. Ada TODO di helper,
  dan perbaikannya menunggu fase tersendiri.

### Test

- `RekapHarianTest`: ditambah test cuti approved (tidak menjadi alpha) dan test
  statistik libur personal.
- `PengingatBelumAbsenTest` (baru): pengingat masuk dan pulang, termasuk
  batas waktu (1 menit sebelum dan sesudah), cuti, libur rotasi, rotasi yang
  punya Jadwal, shift malam, dan dedupe (command dijalankan dua kali).
  Waktu dikunci dengan `travelTo()`.

Suite penuh: 457 → 472 test passing (1463 assertions).

### Belum dikerjakan

- `is_cuti_bersama` (3 command + helper)
- Celah akumulatif KuotaCuti saat row belum ada
- Pengingat pulang untuk rotasi yang melewati tengah malam (lihat todo.md)

## fase 36: Review UX QR Instansi (QrInstansiResource) — selesai

Commit `5b8d1bd`. **Resource terakhir — seluruh 17 Filament Resource selesai
direview.**

### BUG: kolom "Aktif" menyesatkan untuk QR kedaluwarsa

Tabel cuma menampilkan `is_active`, jadi QR yang `expired_at`-nya sudah lewat
tetap bercentang hijau padahal pemindaiannya ditolak. `isValid()` sudah ada di
model sejak fase 1 tapi **tidak pernah dipakai di UI sama sekali** — kelas
masalah yang sama dengan label "Aktif" di KaryawanShift (fase 31).

Diganti kolom Status tiga keadaan lewat `QrInstansi::statusValiditas()`:
Berlaku / Kedaluwarsa / Nonaktif. Ditambah filter "Hanya yang masih berlaku"
yang benar-benar menjawab "QR mana yang bisa dipakai sekarang" — beda dari
filter `is_active` yang mengabaikan kedaluwarsa.

### BUG: helper text `kode_qr` menjanjikan yang mustahil

Tertulis "Kosongkan dan simpan untuk generate otomatis", padahal field-nya
`required()` sehingga mengosongkannya justru gagal validasi. Kodenya memang
sudah ter-generate otomatis sebagai `default()` — kalimatnya keliru arah.

### `kode_qr` bebas diubah kapan saja

Begitu QR pernah dipakai absen, fisiknya sudah dicetak dan ditempel. Mengubah
kodenya membuat semua QR terpasang jadi tidak valid — karyawan tidak bisa
absen dan tidak ada yang tahu penyebabnya. Sekarang terkunci, dengan arahan
membuat QR baru lalu menonaktifkan yang lama supaya riwayat absensinya tetap
bisa ditelusuri.

### Tidak ada guard hapus

`absensi.qr_instansi_id` memakai `ON DELETE RESTRICT`, jadi menghapus QR yang
pernah dipakai melempar `QueryException` 1451 mentah. Guard dipasang di tabel,
hapus massal, dan halaman View.

### Item todo `expired_at` null = permanen

Selain helper text, ditambah Placeholder reaktif yang menyatakan konsekuensinya
langsung: kosong berbunyi "♾️ PERMANEN — berlaku selamanya sampai dinonaktifkan
manual". Keadaan kosong jadi terbaca sebagai **pilihan**, bukan sebagai field
yang belum diisi. Kalau tanggalnya sudah lewat, langsung diperingatkan bahwa QR
akan mati begitu disimpan.

### Status

`QrInstansiResourceTest` dibuat dari nol: 17 test.
Full suite: **457 test passing (1447 assertions)** — naik dari 440.

**Belum dikerjakan:** gambar QR-nya sendiri tidak pernah ditampilkan. Menu
bernama "QR Instansi" cuma memberi string 32 karakter yang harus disalin ke
generator eksternal untuk dicetak. Butuh paket tambahan — masuk todo.

---

## fase 35: Review UX Instansi (InstansiResource) — selesai

Commit `3f06aa7`.

### Guard hapus dengan taruhan terbesar dari semua Resource

Lima tabel menggantung ke `instansi_id` — karyawan, shift, qr_instansi,
hari_liburs, pola_rotasis — dan lewat karyawan, **seluruh riwayat absensi &
pengajuan ikut** karena semua FK `karyawan_id` memakai `ON DELETE CASCADE`.
Menghapus satu instansi berpotensi melenyapkan hampir seluruh isi sistem, dan
selama baru ada satu instansi, itu berarti semuanya. Sebelumnya tanpa
peringatan apa pun.

`Instansi::sedangDipakai()` menutup kelimanya. Relasi `hariLiburs()` dan
`polaRotasis()` ditambahkan — sebelumnya tidak pernah didefinisikan walau
kedua tabel punya `instansi_id`.

### BUG: latitude & longitude tanpa batas nilai

Keduanya tertukar tersimpan tanpa keluhan. Akibatnya SEMUA absen ditolak "di
luar radius" tanpa petunjuk penyebabnya — dan tidak ada apa pun di UI yang
mengarahkan admin ke sana. Sekarang dibatasi -90..90 dan -180..180.

Batas itu saja belum cukup: lintang 11 dan bujur 7 dua-duanya sah secara angka
tapi jatuh di Afrika. Ditambah Placeholder reaktif yang mengecek apakah titik
masuk wilayah Indonesia, dan kalau tidak, memeriksa apakah nilainya cocok bila
lat-lng ditukar lalu **menyebut angka yang seharusnya**. Peringatan lunak,
tidak menolak submit — suatu saat bisa saja ada instansi di luar negeri.

### KEPUTUSAN: `kode_instansi` dikunci setelah ada karyawan atau QR

Helper text lama berbunyi "tidak bisa diubah setelah dipakai QR" — **dua-duanya
keliru**. Tidak ada apa pun yang mencegah perubahan, DAN kode ini tidak dipakai
pemindaian QR sama sekali: endpoint `/api/instansi/qr/{kode}` mencari
`QrInstansi.kode_qr`, kolom yang sepenuhnya terpisah. Yang benar, kode ini
dikirim ke aplikasi mobile lewat `/api/auth/me` sebagai identitas instansi.

### Status

`InstansiResourceTest` dibuat dari nol: 20 test, termasuk dua untuk
`dalamRadius()` yang selama ini dipakai validasi absen tapi tidak pernah dites
lewat Resource-nya.

Full suite: 420 → 440 test passing.

---

## fase 34: Review UX Karyawan (KaryawanResource) — selesai

Commit `f9f9f0a`.

### BUG PALING BERBAHAYA: menghapus karyawan melenyapkan seluruh riwayatnya

Semua FK ke `karyawan_id` memakai `ON DELETE CASCADE` (SCHEMA.md), jadi satu
klik Hapus ikut menghapus absensi, cuti, izin, lembur, dinas, jadwal, kuota,
dan penugasan shift orang itu — permanen, tanpa peringatan.
`DeleteBulkAction` bisa melakukannya untuk banyak orang sekaligus. Padahal
`is_active` sudah ada persis untuk kasus "karyawan sudah tidak bekerja".

`Karyawan::punyaRiwayat()` mengecek delapan relasi. Tombol hapus disembunyikan
kalau ada riwayat, diganti versi abu-abu yang menjelaskan apa yang akan hilang.

### `tipe_jadwal` tidak muncul di tabel sama sekali

Bukan kolom, bukan filter — padahal itu field yang paling banyak mencabangkan
perilaku sistem (fase 13) dan menentukan menu mana yang dipakai untuk
menjadwalkan orangnya. Admin tidak punya cara melihat siapa umum dan siapa
rotasi selain membuka satu per satu. Sekarang jadi kolom badge + filter, plus
filter `unit_kerja`.

### KEPUTUSAN: ubah `tipe_jadwal` ditolak selama masih punya penugasan

Sebelumnya bebas, dan hasilnya adalah baris yang menurut guard fase 18
seharusnya mustahil — karyawan rotasi yang punya `KaryawanShift`, atau
sebaliknya. Anomali itu selama ini baru terdeteksi **belakangan** oleh command
`karyawan:cek-tipe-jadwal` (fase 13); lebih masuk akal dicegah di sumbernya.
Guard cuma aktif kalau nilainya benar-benar berubah, jadi menyunting
jabatan/telepon tetap bisa.

### `unit_kerja` jadi wajib untuk tipe rotasi, plus datalist

Keputusan fase 33 membuat assignment pola ditolak kalau `unit_kerja` karyawan
tidak sama persis dengan unit pola — jadi kolom teks bebas ini berubah jadi
kunci keras, dan karyawan rotasi tanpa `unit_kerja` tidak akan pernah bisa
dijadwalkan. Datalist menggabungkan unit dari karyawan dan dari pola rotasi.

`Karyawan::karyawanPolaRotasis()` ditambahkan — pasangan dari
`karyawanShift()` untuk tipe rotasi, sebelumnya tidak pernah didefinisikan.

`Hash::make()` di form dihapus; model sudah punya cast `'password' => 'hashed'`.
Keduanya tidak bikin double hash (cast mengecek `Hash::isHashed()` dulu), tapi
menyisakan dua tempat yang seolah bertanggung jawab atas hal yang sama. Ada
test yang memastikan password tetap tersimpan sebagai hash.

### Catatan proses: 19 test dilewati diam-diam

File test sempat bernama `Karyawanresourcetest.php`. PHPUnit menemukan test
lewat suffix `Test.php` dengan T besar, jadi 19 test itu **dilewati tanpa pesan
error apa pun** — di Windows filesystem case-insensitive sehingga tidak ada
keluhan. Ketahuan cuma karena jumlah suite tidak bertambah (401 → 401).

Jebakan ketiga soal file test yang salah tempat/nama, dan yang paling senyap:
dua sebelumnya (fase 27 & 29) setidaknya melempar error.

Full suite: 401 → 420 test passing.

---

## fase 33: Review UX Shift Karyawan Rotasi (KaryawanPolaRotasiResource) — selesai

Commit `76b1a46`. Menuntaskan grup Manajemen Rotasi.

### BUG: `posisiSiklusPada()` bisa melempar DivisionByZeroError

Baris terakhirnya `$selisihHari % $panjangSiklus`, dan fase 32 baru saja
menetapkan bahwa pola dengan `langkah` array kosong memang mungkin terjadi
lewat seeder atau insert langsung. Yang memanggil method ini bukan cuma
Filament tapi `GenerateJadwalRotasi`, jadi generator bisa mati di tengah jalan.
Sekarang melempar `LogicException` yang menyebut pola mana yang bermasalah, dan
form menolak meng-assign pola tanpa langkah sejak awal.

### BUG: `diffInDays()` mengembalikan nilai absolut

Dipanggil tanpa argumen kedua, jadi untuk tanggal **sebelum** `tanggal_mulai`
posisinya tetap dihitung positif — assignment yang mulai 10 Agustus, ditanya
posisi 5 Agustus, menjawab seolah sudah berjalan 5 hari. Pola bug yang sama
dengan `hitungMenitTerlambat()` di fase 14; komentar di method ini bahkan
menyebut kemiripannya, tapi sisi tanggal-sebelum-anchor tidak ikut ditutup.

Sekarang selisihnya bertanda lalu dinormalisasi ke 0..n-1. Ditambah
`berlakuPada()` supaya pemanggil punya cara menyaring tanggal di luar masa
berlaku. **Belum diverifikasi** apakah `GenerateJadwalRotasi` sudah menyaring —
masuk todo.

### Irisan periode, dengan akibat lebih parah dari KaryawanShift

Dua assignment beririsan berarti dua `tanggal_mulai` berbeda sebagai anchor,
dan anchor itulah yang menentukan **seluruh urutan siklus** — bukan cuma shift
mana yang dipakai pada satu hari. Transisi berurutan tetap diizinkan.

### Dropdown pola tidak dibatasi apa pun

Kejadian **ketiga berturut-turut** setelah KaryawanShift (fase 31) dan
PolaRotasi (fase 32). Sekarang difilter dan divalidasi ke instansi karyawan.

**KEPUTUSAN:** pola yang `unit_kerja`-nya berbeda dari karyawan DITOLAK, bukan
sekadar diperingatkan. Pola IGD di-assign ke karyawan Rawat Jalan itu keliru
secara logika, dan karena `unit_kerja` sudah punya datalist di PolaRotasiForm
(fase 32), risiko penolakan gara-gara beda penulisan sudah berkurang.

### Infolist: preview ber-anchor assignment

Preview 14 harinya dihitung memakai anchor assignment ini, bukan "hari ini"
seperti preview generik di halaman Pola Rotasi — jadi tanggal yang ditampilkan
benar-benar sesuai jadwal yang akan digenerate untuk karyawan tersebut.
Menutup sebagian item todo "anchor preview siklus belum bisa dipilih".

Label "Aktif" diganti kolom Status tiga keadaan (sama seperti perbaikan di
KaryawanShift fase 31), ditambah kolom "Shift hari ini" yang menghitung posisi
siklus aktual.

### Status

`KaryawanPolaRotasiResourceTest`: 5 → 18 test (fixture lama harus disesuaikan
karena guard `unit_kerja`), plus 5 unit test baru untuk `posisiSiklusPada()`
dan `berlakuPada()`.

Full suite: 384 → 401 test passing.

---

## RINGKASAN: Review UX 17 Filament Resource selesai (fase 25–36)

Item Prioritas yang berjalan sejak fase 25 tuntas. Test naik **229 → 457**
(621 → 1447 assertions) sepanjang dua belas fase.

Pola bug yang berulang, dan berapa kali ditemukan:

| Pola | Ditemukan di |
|---|---|
| Constraint DB tidak divalidasi di form (1062/1451 bocor mentah) | KuotaCuti 25, Absensi 27, Shift 30, PolaRotasi 32, Karyawan 34, Instansi 35, QrInstansi 36 |
| Dropdown tidak dibatasi ke instansi terkait | KaryawanShift 31, PolaRotasi 32, KaryawanPolaRotasi 33 |
| Helper text menyatakan hal yang tidak benar | Shift 30 (toleransi), HariLibur 29 (cuti bersama), Instansi 35 (kode), QrInstansi 36 (generate) |
| Label status hanya membaca satu kolom, mengabaikan yang lain | KaryawanShift 31, KaryawanPolaRotasi 33, QrInstansi 36 |
| Guard ada di tabel tapi bolong di halaman lain | ViewCuti/Dinas/TukarJadwal 25, Shift 30 |
| Halaman View & Infolist tidak ada | 10 dari 17 Resource |
| Resource sama sekali tanpa test | HariLibur 29, Shift 30, Karyawan 34, Instansi 35, QrInstansi 36 |

Yang tidak terduga: sebagian besar bug paling serius bukan soal UX sama
sekali. Kolom KPI yang tidak pernah tersimpan (fase 27), jebakan cast
`datetime:H:i` di lima titik (fase 27), kuota terhitung ganda oleh command
backfill (fase 26), `DivisionByZeroError` yang menunggu di generator rotasi
(fase 33) — semuanya ketemu karena membaca kode Resource baris per baris,
bukan karena mencarinya.

## fase 32: Review UX Pola Rotasi (PolaRotasiResource) — selesai

Commit `69f1e2e` (batch A) dan `0382b4f` (batch B & C).

### BUG: dropdown shift di Repeater mengambil semua instansi

`Shift::query()->pluck('nama_shift', 'id')` — tanpa filter `instansi_id`,
padahal `pola_rotasis` punya kolom itu. Jadi pola milik satu instansi bisa
memakai shift milik instansi lain, dan **tidak ada guard server-side sama
sekali**. Bug yang sama dengan KaryawanShift di fase 31, tapi di sini tanpa
pembanding apa pun. Sekarang dropdown difilter DAN divalidasi, plus
`labelLengkap()` dipakai supaya dua shift bernama sama dengan jam berbeda bisa
dibedakan (fase 30).

### N+1 di itemLabel

`itemLabel` memanggil `Shift::find()` per baris. Siklus 21 hari berarti 21
query tiap kali Repeater dirender ulang — dan tiap toggle memicu render ulang.
Diganti cache per-request.

### `count($record->langkah)` di kolom tabel

Dipindah ke `PolaRotasi::panjangSiklus()`. Kolom `langkah` ternyata **NOT
NULL** di DB, jadi null-safety-nya murni defensif, bukan menutup bug nyata —
dua test yang sempat ditulis untuk skenario null gagal di level constraint dan
diganti dengan skenario array kosong. Array kosong memang bisa terjadi lewat
seeder atau insert langsung karena `minItems(1)` cuma berlaku di form; pola
seperti itu dilewati generator tanpa pesan apa pun, jadi sekarang ditandai
badge merah di tabel.

### Tidak ada guard hapus

Perilaku FK `karyawan_pola_rotasis.pola_rotasi_id` tidak disebut di SCHEMA.md
— kalau CASCADE, menghapus pola menghilangkan assignment diam-diam dan
karyawan rotasi kehilangan sumber jadwalnya; kalau RESTRICT, muncul
`QueryException` 1451 mentah. `PolaRotasi::sedangDipakai()` menutup kedua
kemungkinan, dengan pola tombol yang sama seperti Shift di fase 30 (versi
abu-abu yang menjelaskan, bukan tombol yang hilang begitu saja). Guard dipasang
di tabel, hapus massal, dan halaman View.

### KEPUTUSAN: `nama_pola` wajib unik per (instansi, unit_kerja)

Beda dari `nama_shift` yang sengaja dibiarkan boleh duplikat (fase 30), di sini
`unit_kerja` sudah jadi pembeda tersendiri — jadi nama kembar tidak punya
alasan struktural dan cuma bikin dropdown Shift Karyawan Rotasi ambigu. Nama
yang sama di unit berbeda tetap diizinkan.

### `unit_kerja` diberi datalist

Kolom ini adalah kunci yang dipakai opsi `--unit` pada generator rotasi. Satu
typo berarti polanya tidak pernah ikut tergenerate — tanpa pesan error apa pun,
karena generator cuma tidak menemukan apa-apa. Sekarang unit yang sudah ada
ditampilkan sebagai saran.

### Preview siklus (item todo lama, akhirnya dikerjakan)

Form sebelumnya cuma menampilkan data mentah — admin harus membayangkan
sendiri hasil jadwalnya.

Preview 14 hari ditambahkan, reaktif terhadap langkah yang sedang diisi.
Kalau `berlaku_saat_libur_nasional` mati dan ada libur nasional di rentang itu,
barisnya ditandai "di-override libur nasional" sehingga konsekuensi toggle
terlihat langsung. Di atas tabel ada peringatan bahwa preview menganggap siklus
dimulai hari ini, sementara anchor sebenarnya `tanggal_mulai` per karyawan —
urutan shift-nya benar, tanggalnya belum tentu.

**Perhitungannya dipindah ke `PolaRotasi::hitungPreviewSiklus()` di batch B**,
mengembalikan array alih-alih HTML. Versi batch A merakit HTML langsung di
dalam Placeholder, jadi satu-satunya assertion yang mungkin cuma mencocokkan
potongan kalimat — bukan kebenaran posisi siklusnya. Dibuat static supaya
dipakai form (state Repeater yang belum tersimpan) maupun infolist (record),
sehingga tidak ada dua versi perhitungan yang bisa menyimpang.

### Toggle "Hari Libur" diperjelas

Diganti jadi pertanyaan "Hari ini libur?" dengan helper text yang berubah
mengikuti posisinya: OFF → "KERJA — pilih shift-nya di sebelah", ON → "LIBUR —
karyawan tidak dijadwalkan". Menutup keluhan "tidak eksplisit OFF=kerja/
ON=libur" di todo. **Ikon reorder belum disentuh** — perlu dilihat langsung di
browser dulu.

### Halaman View + Infolist

Infolist menampilkan arti `berlaku_saat_libur_nasional` sebagai kalimat (bukan
cuma ikon centang), urutan siklus sebagai daftar "Hari ke-N → shift/libur",
preview 14 hari, dan section **"Dipakai Oleh"**: tiap karyawan yang di-assign
beserta `tanggal_mulai` DAN shift apa yang dia dapat hari ini lewat
`posisiSiklusPada(today())`. Staggered start — dua karyawan di pola sama dengan
anchor berbeda — selama ini cuma konsep di kepala; di sini jadi konkret.

### Catatan proses

Model `PolaRotasi` sempat punya `karyawanPolaRotasis()` dan `panjangSiklus()`
ter-deklarasi dua kali: blok tambahan ditempel utuh padahal dua method itu
sudah ada. Fatal error "Cannot redeclare method" sebelum apa pun jalan.
Pelajaran yang sama seperti file test yang dua kali tersimpan ke path salah —
lebih aman meminta file aslinya dulu daripada memberi blok tempel untuk file
yang belum pernah dilihat.

Batch A juga sempat di-commit **tanpa test sama sekali** (365 tetap 365)
meski menambahkan empat guard dan satu fitur; test menyusul lewat amend.

### Status

`PolaRotasiResourceTest`: 5 → 24 test. Full suite: **384 test passing (1222
assertions)** — naik dari 365.

---

## fase 31: Review UX Shift Karyawan Umum (KaryawanShiftResource) — selesai

Commit `7cc5053` (batch A) dan `c74e6e6` (batch B & C).

### BUG: tidak ada validasi periode tumpang tindih

Tabel `karyawan_shift` cuma punya index `(karyawan_id, tanggal_berlaku)`, bukan
unique, dan form tidak mengecek apa pun. Jadi satu karyawan bisa punya dua
penugasan yang periodenya beririsan.

Akibatnya bukan sekadar data berantakan: `AbsensiController::masuk()` memilih
penugasan lewat `latest('tanggal_berlaku')->first()`, sehingga dengan dua
penugasan ber-`tanggal_berlaku` sama, shift mana yang dipakai **tidak
deterministik** antar request — status dan `menit_terlambat` karyawan bisa
berbeda tergantung urutan baris yang dikembalikan MySQL.
`GenerateJadwalBulanan` juga mengambil penugasan yang overlap bulan target,
jadi jadwal yang digenerate bisa salah shift tanpa ada yang tahu.

**KEPUTUSAN: irisan apa pun ditolak.** Sempat dipertimbangkan melonggarkannya
untuk kasus "jadwal terpecah" — `Shift` punya kolom `hari_kerja`, jadi dua
penugasan beririsan dengan hari kerja yang tidak bertabrakan (Senin–Rabu pagi,
Kamis–Jumat siang) sebenarnya masuk akal secara model. Ditolak karena (a)
dikonfirmasi tidak ada staf umum yang begitu di RS ini, dan (b)
`AbsensiController::masuk()` tidak pernah melihat `hari_kerja` sama sekali,
jadi skenario itu akan tetap salah hitung walau datanya diizinkan. Kalau nanti
dibutuhkan, pelonggaran harus dikerjakan bersamaan dengan perbaikan controller.

Transisi berurutan (berakhir 31 Jul, berlaku mulai 1 Agu) sengaja TIDAK
dianggap beririsan. Penugasan lama yang open-ended juga terdeteksi — pesan
errornya menyebut shift mana dan periodenya supaya admin tahu yang mana harus
diakhiri dulu.

### BUG: dropdown shift tidak dibatasi ke instansi karyawan

Tidak ada `modifyQueryUsing` maupun rule server-side, jadi karyawan bisa
di-assign shift milik instansi lain tanpa ada yang menolak — sisi shift
terlewat waktu guard `karyawan_id` dipasang di fase 18. Sekarang dropdown
difilter DAN divalidasi server-side, simetris dengan pola `karyawan_id`.

### Label "Aktif" salah arti

Sebelumnya kolom tanggal berakhir punya description `'Aktif'` yang cuma
menandai `tanggal_berakhir` null — itu berarti "berlaku sampai diganti",
**BUKAN** "sedang berlaku". Penugasan yang mulai bulan depan & open-ended ikut
ditandai "Aktif", sementara penugasan yang berakhir akhir bulan ini — yang
justru sedang berlaku — tidak ditandai apa pun.

Diganti kolom Status dengan tiga keadaan (Sedang berlaku / Belum mulai / Sudah
berakhir) yang dihitung dari tanggal hari ini, plus filter toggle "Hanya yang
sedang berlaku".

### Halaman View + Infolist

Infolist menampilkan rincian shift (jam masuk/pulang, hari kerja, mode
toleransi) langsung di halaman penugasan — admin yang membukanya hampir pasti
ingin tahu jam kerjanya, dan tanpa ini harus pindah ke menu Shift lalu kembali.
Ada juga section riwayat penugasan lain karyawan yang sama, berguna justru
karena aturan irisan yang baru: kalau penugasan baru ditolak, admin bisa
langsung melihat mana yang bentrok.

`DeleteAction` diberi `modalDescription`. Menghapus penugasan aman secara
teknis (tidak ada FK RESTRICT ke `karyawan_shift`), tapi konsekuensinya nyata:
karyawan jadi tanpa shift pada periode itu, absennya ditolak API dengan "Tidak
ada shift aktif untuk hari ini", dan jadwalnya tidak ikut digenerate. Modalnya
menyarankan mengisi tanggal akhir alih-alih menghapus.

### Perbaikan kecil

- Ikon diganti ke `OutlinedUserGroup`. Sebelumnya `OutlinedCalendarDays`, yang
  jadi kembar dengan `HariLiburResource` setelah ikon itu diganti di fase 29.
- `Shift::labelLengkap()` dipasang di dropdown, menyisakan Repeater
  `PolaRotasiForm` (selesai di fase 32).
- Nama shift di tabel diberi description berisi jamnya.

### Test

5 → 17 test. Kelima test lama **harus** disesuaikan karena semuanya membuat
`Karyawan` dan `Shift` tanpa menyamakan instansi — guard baru menolak fixture
seperti itu. Test "menampilkan daftar" juga diperbaiki: sebelumnya cuma
`assertSuccessful()` tanpa memeriksa isi tabel, jadi halaman kosong pun lolos.

Full suite naik 352 → 365 (1167 assertions).

## fase 30: Review UX Shift (ShiftResource) — selesai

Commit `08894b1` (batch A), `fa4a7d6` (label dropdown), `3af8d4b` (batch B & C).

### BUG: helper text `toleransi_menit` menyatakan hal yang salah

Tertulis "Karyawan masih dianggap tepat waktu dalam batas ini" — padahal
`tentukanStatus()` menandai `'terlambat'` begitu lewat 0 menit dan **tidak
pernah melihat `toleransi_menit` sama sekali**. Perilaku itu sudah
terdokumentasi di QUICK_CONTEXT dan dikunci dataset eksplisit di `ShiftTest`
sejak fase 14 ("14 menit lewat, masih dalam toleransi_menit tapi tetap
terlambat").

Jadi form-nya justru menyebarkan kesalahpahaman yang ingin dicegah oleh item
todo ini. Helper text diganti jadi menyebut eksplisit bahwa angka itu TIDAK
memengaruhi status harian, dan helper `mode_toleransi` dibuat reaktif
mengikuti mode yang sedang dipilih.

### BUG: DeleteAction tanpa guard, padahal FK-nya RESTRICT

`absensi.shift_id` memakai `ON DELETE RESTRICT` (SCHEMA.md). Menghapus shift
yang pernah dipakai absensi melempar `QueryException` 1451 mentah ke layar —
kelas bug yang sama dengan 1062 di KuotaCuti (fase 25) dan Absensi (fase 27),
cuma beda nomor.

- `Shift::sedangDipakai()` mengecek **tiga** relasi: absensi, jadwals,
  karyawan_shift. Yang terdokumentasi RESTRICT cuma absensi, tapi perilaku FK
  dua relasi lain belum dipastikan — kalau ternyata CASCADE, penghapusan akan
  diam-diam menghilangkan jadwal atau assignment periode. Memblokir ketiganya
  aman untuk kedua kemungkinan.
- Guard dipasang di tabel, halaman Edit, DAN halaman View secara terpisah.
  Pola "tabel sudah benar tapi halaman lain bolong" sudah jadi bug di
  ViewCuti/ViewDinas/ViewTukarJadwal (fase 25).
- Tombol hapus tidak sekadar hilang: ada versi abu-abu yang menjelaskan kenapa
  dan menyarankan menonaktifkan shift.
- **KEPUTUSAN:** pada hapus massal, kalau satu shift dalam batch masih dipakai
  maka TIDAK ADA yang terhapus — termasuk yang sebenarnya bebas. Lebih aman
  daripada menghapus sebagian tanpa admin sadar mana yang lolos.

### Tidak ada validasi durasi nol

`jam_masuk == jam_pulang` lolos tersimpan. Shift malam (pulang di dini hari
keesokan harinya) tetap **SAH**, jadi aturannya bukan "pulang harus setelah
masuk" melainkan "tidak boleh sama" — keputusan yang sama sudah diambil untuk
Lembur di fase 25.

### KEPUTUSAN: `nama_shift` boleh duplikat dalam satu instansi

Dugaan awal: ini bug `JenisCuti.nama` fase 25 yang terulang. Ternyata bukan.

Tabel `shift` **tidak punya kolom `unit_kerja`** (yang punya itu
`pola_rotasis`). Jadi satu-satunya cara merepresentasikan jam masuk berbeda
antar unit — IGD masuk 07:00, Rawat Jalan 08:00 — adalah dua baris yang
sama-sama bernama "Pagi". Itu data yang sah. Melarang duplikat akan memaksa
penamaan "Pagi IGD", yang menyelundupkan informasi unit ke dalam kolom nama —
hal yang justru dilarang di project ini untuk `tipe_jadwal`.

Yang bermasalah cuma dropdown yang menampilkan keduanya sebagai teks identik.
Jadi yang diperbaiki labelnya: `Shift::labelLengkap()` mengembalikan
`"Pagi (07:00–14:00)"`. Sudah dipasang di dropdown `AbsensiForm` &
`JadwalForm`; `KaryawanShiftForm` dan Repeater langkah di `PolaRotasiForm`
menyusul saat gilirannya direview.

Duplikat **persis** (nama DAN jam sama) ditandai lewat peringatan di helper
text, bukan penolakan — mengikuti pola helper `terpakai` di KuotaCuti fase 25.

### Halaman View + Infolist

`ViewShift` + `ShiftInfolist` ditambahkan, `ViewAction` masuk ke `ActionGroup`.
Infolist tidak berhenti di menampilkan kolom:

- Section **"Toleransi Keterlambatan"** punya baris "Artinya" yang
  menerjemahkan kombinasi mode + angka jadi kalimat. Menampilkan "Per Hari" dan
  "15 menit" berdampingan justru mengundang kesimpulan keliru bahwa 15 menit
  itu batas toleransi harian.
- Section **"Pemakaian"** menampilkan jumlah penugasan karyawan, baris jadwal,
  dan baris absensi yang memakai shift ini, plus kalimat apakah shift bisa
  dihapus. Tombol hapus yang disembunyikan jadi punya penjelasan angkanya.
- Durasi shift dihitung sadar lintas tengah malam: 22:00→07:00 muncul sebagai
  "9 jam (melewati tengah malam)", bukan angka negatif.

### Celah test yang ditutup

`DeleteBulkAction::before()` dengan `$action->cancel()` (batch A) sama sekali
tidak tersentuh test, padahal API itu belum pernah dipakai di project ini —
error-nya baru akan muncul saat admin benar-benar memakai hapus massal.
Ditambahkan dua test di batch B: satu memastikan batch dibatalkan kalau ada
shift terpakai, satu memastikan hapus massal tetap jalan normal kalau semuanya
bebas.

### TEMUAN: grup menu di todo.md ternyata basi

Pengecekan `navigationGroup` di seluruh Resource mengungkap **lima** grup,
bukan tiga seperti yang tercatat:

| Grup | Isi |
|---|---|
| Presensi | Data Absensi, Jadwal, Hari Libur |
| Pengajuan & Cuti | Cuti, Izin, Lembur, Dinas, Tukar Jadwal, Jenis Cuti, Kuota Cuti |
| Manajemen Shift | Shift, Shift Karyawan Umum |
| Manajemen Rotasi | Pola Rotasi, Shift Karyawan Rotasi |
| Master Data | Karyawan, Instansi, QR Instansi |

`todo.md` menaruh Shift, Shift Karyawan Umum/Rotasi, dan Pola Rotasi di bawah
Master Data — pengelompokan dari sebelum commit `4257e23` ("fase 20:
merapikan sidebar menu"). Sudah dikoreksi.

**Efek samping reorganisasi itu yang belum pernah dicatat:** CHANGELOG fase 15
menyebut "Shift Karyawan Umum" dan "Shift Karyawan Rotasi" sengaja dinamai
paralel dan ditaruh bersebelahan supaya jelas keduanya pasangan untuk dua
`tipe_jadwal` yang berbeda. Sekarang keduanya berada di **grup yang berbeda**,
jadi tidak lagi bersebelahan — maksud desain itu hilang tanpa pernah
diputuskan. Admin yang salah pilih menu tidak punya petunjuk visual bahwa ada
pasangannya di grup lain. Relevan langsung dengan item todo "cek guard
tipe_jadwal sudah tervisualisasi jelas"; masuk todo.

### Perbaikan kecil

- Helper text `sumber` di `JadwalForm` yang menyebut
  `jadwal:generate-rotasi --overwrite-generate` diganti bahasa hasil, sesuai
  larangan yang masuk QUICK_CONTEXT di fase 29. Tiga tempat lain masih
  tercatat di todo.
- Kolom nama shift di tabel diberi `description` berisi jamnya.
- Badge toleransi jadi abu-abu kalau mode harian (angkanya memang tidak
  dipakai), dengan tooltip yang menjelaskan.
- Filter `mode_toleransi` ditambahkan.

### Status

`ShiftResourceTest` dibuat dari nol: 0 → 18 test. Resource ini sebelumnya
cuma punya unit test model.

Full suite: **352 test passing (1118 assertions)** — naik dari 334.

Sisa review UX Filament: 6 Resource — Shift Karyawan Umum (Manajemen Shift),
Pola Rotasi & Shift Karyawan Rotasi (Manajemen Rotasi), Karyawan, Instansi,
QR Instansi (Master Data).

## fase 29: Review UX Hari Libur (HariLiburResource) — selesai

Commit `c6328d7` (batch A) dan `a0939ad` (batch B & C).

### BUG: validasi unique salah cakupan — arahnya KEBALIKAN dari biasanya

Constraint DB-nya `unique(instansi_id, tanggal)`, tapi form cuma memvalidasi
kolom `tanggal` tanpa `modifyRuleUsing` untuk menyertakan `instansi_id`.
Efeknya form jadi **lebih ketat daripada DB**: instansi kedua tidak bisa
mendaftarkan tanggal yang sudah dipakai instansi pertama — data yang sah
ditolak.

Ini kebalikan dari tiga kasus sebelumnya (KuotaCuti fase 25, Absensi fase 27)
yang form-nya justru terlalu longgar sehingga QueryException 1062 bocor ke
admin. Pola yang benar sudah ada di `JadwalForm` sejak awal, cuma tidak
diterapkan di sini. Belum berdampak karena baru ada satu instansi — diam
sampai ada yang kedua.

### Menambah hari libur tidak menyentuh Jadwal yang sudah digenerate

Alurnya wajar dan gampang terjadi: `jadwal:generate-bulanan` dijalankan dulu,
baru admin sadar ada hari libur yang terlewat. Baris Jadwal tetap `reguler`
dan `RekapHarian` tetap menandai alpha bagi yang tidak absen — tanpa
peringatan apa pun.

Ditambahkan Placeholder reaktif di form yang menghitung berapa jadwal kerja
non-libur sudah ada di tanggal yang sedang diisi, beserta arahan cara
memperbaikinya. (Teks arahannya sendiri ternyata masih bahasa programmer —
lihat catatan di akhir entri ini.)

### TEMUAN: `is_cuti_bersama` bukan kolom mati, tapi sumber data salah

Dugaan awal: kolom mati seperti enum `'sakit'`. Ternyata bukan.

**Kebijakan RS: saat cuti bersama karyawan TETAP MASUK** — yang ingin libur
harus mengajukan cuti seperti hari biasa. Sementara sistem memperlakukan baris
ini persis sama dengan libur nasional:
- `GenerateJadwalBulanan` → Jadwal `jenis='libur'`
- `GenerateJadwalRotasi` → menimpa jadi libur, kecuali polanya punya
  `berlaku_saat_libur_nasional`
- `RekapHarian` → Absensi `status='libur'`, bukan alpha

Jadi begitu admin mendaftarkan cuti bersama, seluruh karyawan **umum**
tercatat libur padahal seharusnya masuk, dan yang tidak masuk tidak tertangkap
sebagai alpha. Karyawan rotasi unit 24 jam selamat lewat flag pola; karyawan
umum tidak punya perlindungan setara.

Flag `is_cuti_bersama` tidak dibaca di satu tempat pun — seharusnya dialah
pembedanya.

Perbaikannya menyentuh 3 command sekaligus, jadi ditunda ke fase tersendiri
(masuk todo.md). Untuk sekarang helper text-nya diubah jadi peringatan
eksplisit bahwa penandanya belum berpengaruh dan cuti bersama sebaiknya
**jangan** didaftarkan di sini dulu. Ada test yang mendokumentasikan keadaan
salah ini supaya pembalikannya nanti disengaja, bukan kebetulan.

### Test dari nol

`HariLiburResourceTest` dibuat dari nol — Resource ini sama sekali belum
pernah punya test sampai fase 29, padahal satu barisnya berpengaruh ke 4
tempat. `HariLiburFactory` juga baru dibuat (dengan state `cutiBersama()`),
sebelumnya belum pernah ada.

### Halaman View + Infolist

`ViewHariLibur` + `HariLiburInfolist` ditambahkan, `ViewAction` masuk ke
`ActionGroup`.

Infolist tidak berhenti di menampilkan kolom: ada section **"Dampak ke Modul
Lain"** yang menghitung berapa jadwal kerja non-libur masih tersisa di tanggal
itu, dan menyebut keempat tempat yang membaca baris ini. Informasi itu selama
ini cuma ada di kepala developer.

### Perbaikan kecil (batch C)

- Ikon diganti ke `OutlinedCalendarDays`. Sebelumnya `OutlinedRectangleStack`,
  persis sama dengan `JadwalResource` — dua menu berbeda di grup Presensi
  tampil dengan ikon identik.
- `navigationSort = 3` (Absensi 1, Jadwal 2). Sebelumnya kosong.
- Label eksplisit "Hari Libur" — default Filament memluralkannya jadi
  "Hari Liburs".
- Filter instansi & rentang tanggal. Tabel ini bertambah tiap tahun dengan
  default sort tanggal menaik, jadi libur lama menumpuk di atas.

### Catatan proses — dua hal

**Test file tersimpan ke path salah, lagi.** Isi
`HariLiburResourceTest.php` sempat masuk ke `HariLiburFactory.php`, dan Pest
lagi-lagi melaporkan `TestAlreadyExist ... in the filename vendor/...` yang
menyesatkan. Kejadian kedua setelah `AbsensiResource.php` di fase 27. Yang
informatif tetap baris `at ...` di bawah pesan errornya.

**Teks peringatan masih bahasa programmer.** Ketahuan karena form-nya dibuka
di browser, bukan dari membaca kode atau menjalankan test. Peringatan "Dampak
ke jadwal yang sudah ada" menyebut `jadwal:generate-bulanan` /
`jadwal:generate-rotasi --overwrite-generate` sebagai solusi — padahal admin
RS tidak punya akses terminal sama sekali, jadi teksnya memberitahu ada
masalah lalu menyodorkan jalan keluar yang mustahil dia lakukan. Pola yang
sama juga terlanjur ditulis di `JadwalForm`, `JadwalInfolist`, dan
`HariLiburInfolist` (fase 28-29). Masuk todo.md.

Semua test batch A/B/C untuk modul ini hijau — mereka memverifikasi
peringatannya **muncul**, bukan peringatannya **bisa dipahami**. Tidak ada
assertion yang bisa menangkap "kalimat ini ditulis untuk orang yang salah".

### Status

`HariLiburResourceTest`: 0 → 12 test. Full suite: **334 test passing (1066
assertions)** — naik dari 322.

Sisa review UX Filament: 7 Resource, semuanya di grup Master Data.

## fase 28: Review UX Jadwal (JadwalResource) — selesai

Commit `ba90b26` (batch A) dan `4b4cbb6` (batch B & C). Item todo aslinya cuma
"cek kejelasan field `sumber` di UI", tapi ternyata masalahnya lebih dalam
dari soal kejelasan.

### BUG: `sumber` tidak terlihat DAN tidak pernah bernilai benar

Kolom `sumber` (generate/manual) tidak muncul di mana pun — tidak di form,
tidak di tabel, tidak di filter. Padahal dialah yang menentukan apakah sebuah
baris bertahan saat `jadwal:generate-rotasi --overwrite-generate` dijalankan.

Lebih jauh: `sumber` **tidak pernah di-set `manual` dari jalur Filament**.
`CreateJadwal` tidak punya hook, jadi baris yang diinput admin memakai default
DB yaitu `generate` — dan ikut terhapus oleh generator. Fase 15 menambahkan
kolom ini dengan alasan eksplisit "supaya generator tidak menimpa entry yang
sudah diedit manual admin"; niat itu tidak pernah terwujud untuk jalur admin
panel selama 13 fase.

Catatan cakupan: `sumber` cuma berpengaruh di satu jalur.
`jadwal:generate-bulanan` idempoten (melewati tanggal yang sudah punya baris,
apa pun sumbernya) dan `generate-rotasi` juga tidak menimpa apa pun secara
default. Kolom ini baru menentukan nasib baris ketika `--overwrite-generate`
dijalankan secara sadar — jadi ini risiko saat tindakan pemulihan, bukan
risiko harian.

**KEPUTUSAN:** `sumber` jadi field yang diatur admin secara sadar, bukan
otomatis.
- Create lewat Filament default `manual` — baris itu memang tidak pernah
  dibuat generator, jadi menandainya `generate` memang salah.
- Edit **TIDAK** mengubah `sumber` otomatis. Auto-switch ke `manual` sempat
  dipertimbangkan (sesuai tersirat fase 15) tapi ditolak: itu opt-out senyap
  dan terlalu tumpul — admin yang cuma memperbaiki typo di `keterangan` ikut
  mengeluarkan barisnya dari kendali generator selamanya, tanpa diberi tahu,
  dan tanpa jalan kembali. Lama-lama makin banyak baris jadi `manual` dan
  `--overwrite-generate` kehilangan gunanya persis saat paling dibutuhkan
  (ketika pola rotasi diperbaiki dan jadwal perlu dibangun ulang). Ada
  regression test yang mengunci keputusan ini.
- Field-nya diberi helper text yang menyebut konsekuensinya, dan kolom +
  filter `sumber` ditambahkan ke tabel.

### BUG: baris hasil sinkronisasi tidak bisa disimpan lewat Edit

`shift_id` diberi `required()` untuk semua `jenis` kecuali `libur`. Baris
hasil sinkronisasi punya `jenis='cuti'`/`'dinas'` dengan `shift_id` null —
jadi begitu admin membukanya dan menekan simpan, form menuntut shift diisi,
padahal mengisinya justru merusak data. Sekarang `required()` & `visible()`
hanya untuk jenis `reguler`/`piket`.

### BUG: guard `disabled()` memakai state hidup, bukan nilai tersimpan

`->disabled(fn (Get $get, ?string $state) => in_array($state, ['cuti','dinas']))`
mengevaluasi state form yang sedang berjalan. Akibatnya saat admin membuat
jadwal baru lalu memilih "Cuti" di dropdown, field itu **langsung mengunci
dirinya sendiri** dan admin terjebak — tidak bisa mengembalikannya ke Reguler.

Guard sekarang dinilai dari `$record` (pola yang sama dengan `AbsensiForm`
fase 27). Sekalian opsi cuti/dinas dihapus dari form create — baris jenis itu
lahir dari approval, bukan diketik admin.

### Guard diperluas

Sebelumnya hanya field `jenis` yang dikunci pada baris tersinkronisasi,
sehingga baris cuti masih bisa dipindahkan ke karyawan atau tanggal lain tanpa
peringatan apa pun. Sekarang `karyawan_id`, `tanggal`, `shift_id`, dan
`sumber` ikut dikunci, plus Placeholder peringatan yang mengarahkan perbaikan
ke modul Cuti/Dinas. `keterangan` tetap terbuka, konsisten dengan keputusan di
AbsensiForm.

### Halaman View + Infolist

`getPages()` sebelumnya cuma index/create/edit dan `recordActions` cuma
`EditAction` — sama seperti Absensi sebelum fase 27 batch B.
`ViewJadwal` + `JadwalInfolist` ditambahkan, `ViewAction` masuk ke
`ActionGroup`.

Infolist tidak cuma menampilkan nilai `sumber`, tapi menerjemahkan
konsekuensinya jadi kalimat ("Baris ini DILINDUNGI, tidak akan ditimpa" vs
"BOLEH ditimpa oleh `--overwrite-generate`"). Nilai `generate`/`manual` itu
sendiri tidak mengatakan apa-apa bagi admin yang bukan developer — dan itulah
inti dari item todo aslinya. Asal data (sinkronisasi vs manual/generator) juga
ditampilkan eksplisit.

### Perbaikan kecil

- Badge `jenis` sebelumnya membuat `reguler` dan `libur` sama-sama abu-abu —
  dua jenis yang artinya berlawanan tampil identik. Kasus yang sama dengan
  badge status TukarJadwal di fase 25. Sekarang 5 jenis punya warna & label
  sendiri.
- Filter karyawan ditambahkan (filter rentang tanggal sudah ada sejak fase 11,
  tapi tabel tidak bisa dipersempit ke satu orang).
- Filter tanggal diberi `?? null` supaya tidak memicu warning undefined array
  key saat dibuka tanpa diisi.
- Kolom `shift` diberi `placeholder('-')` karena bisa null.

### Status

`JadwalResourceTest`: 7 → 19 test. Full suite: **322 test passing (1020
assertions)** — naik dari 310.

Sisa review UX Filament: 8 Resource (Hari Libur + 7 di grup Master Data).

## fase 27 lanjutan: Review UX Data Absensi — batch B & C (selesai)

Commit `430a031` dan `7eac0c5`. Melanjutkan batch A (integritas data form)
di entri fase 27.

### Batch B — guard baris hasil sinkronisasi

Baris Absensi berstatus `cuti`/`dinas` lahir dari
`HasApprovalWorkflow::sinkronisasiJadwalDanAbsensi()`, bukan dari entri
manual maupun absen fisik. Sebelumnya admin bisa membuka baris itu dan
mengubah status atau mengisi `waktu_masuk` **tanpa peringatan apa pun** —
lalu perubahannya bertentangan dengan record Cuti/Dinas yang masih
approved, dan tertimpa diam-diam begitu sinkronisasi dijalankan ulang
(mis. lewat `absensi:backfill-cuti-dinas`). Ini gap yang sudah tercatat di
todo sejak awal review Data Absensi.

- `status`, `waktu_masuk`, `waktu_pulang` dikunci untuk baris tersebut,
  plus Placeholder peringatan yang menjelaskan alasannya dan mengarahkan
  perbaikan ke modul Cuti/Dinas. Mengikuti pola `JadwalForm` fase 21
  (field di-`disabled()` kalau nilainya hasil sync).
- **KEPUTUSAN:** guard dibatasi ke status `cuti`/`dinas` SAJA. Status lain
  yang juga ditulis sistem (`alpha` & `libur` dari `RekapHarian`) sengaja
  TIDAK ikut dikunci — tidak ada record pengajuan di baliknya, dan
  mengoreksinya manual (mis. alpha → izin) itu pekerjaan admin yang wajar.
  Ada dua test yang mengunci pembedaan ini supaya tidak digeneralisasi
  nanti.
- `keterangan` juga sengaja dibiarkan terbuka: admin sering perlu mencatat
  konfirmasi tanpa mengubah data. Ada test yang memastikan mengisi
  keterangan pada baris tersinkronisasi tidak menggeser `status` maupun
  `waktu_masuk`.
- Satu test memakai `Cuti::approve()` sungguhan (bukan factory) untuk
  memastikan status yang benar-benar ditulis `afterApprove()` memang
  memicu guard-nya.

### Batch B — halaman View + Infolist

`getPages()` sebelumnya cuma index/create/edit dan `recordActions` cuma
`EditAction`. Akibatnya untuk sekadar melihat foto masuk/pulang dan
koordinat GPS, admin harus masuk ke **mode edit**. Semua modul approval
sudah punya halaman View read-only sejak fase 25; modul yang paling sering
dibuka justru belum.

- `ViewAbsensi` + `AbsensiInfolist` ditambahkan, `ViewAction` masuk ke
  `ActionGroup` bersama `EditAction`.
- Infolist menampilkan **asal data** secara eksplisit ("hasil sinkronisasi
  otomatis dari pengajuan Cuti/Dinas yang disetujui" vs "entri manual /
  hasil absen karyawan") — informasi yang sebelumnya tidak muncul di mana
  pun.
- Penanda KPI `melebihi_toleransi_bulanan` ditampilkan dengan helper text
  yang menjelaskan artinya, bukan cuma ikon.

### Batch C — filter tabel & label

- Filter **karyawan** dan **rentang tanggal** (dari–sampai) ditambahkan.
  Sebelumnya tabel cuma bisa disaring per status & per shift, padahal ini
  tabel yang paling sering dibuka untuk operasional harian. `JadwalsTable`
  sudah punya filter rentang tanggal sejak fase 11. Filter karyawan
  ditaruh paling atas karena itu yang paling sering dipakai — admin
  biasanya mencari orang tertentu, bukan status tertentu.
- **KEPUTUSAN:** sengaja TIDAK ada filter default (mis. bulan berjalan).
  Itu terasa membantu tapi menyesatkan — admin membuka halaman, tidak
  melihat data bulan lalu, lalu menyangka datanya tidak ada. Kalau nanti
  tabelnya berat karena data menumpuk, solusinya pagination atau default
  sort, bukan menyembunyikan baris diam-diam.
- Label kolom `melebihi_toleransi_bulanan` diperbaiki dari **"Batas Min."**
  (tidak terbaca sebagai apa pun) jadi "Lewat toleransi bulanan" + tooltip.
- Kolom `shift`, `waktu_masuk`, `waktu_pulang` diberi `placeholder('-')`
  karena ketiganya sekarang bisa null (akibat required kondisional di
  batch A dan sinkronisasi yang mengosongkan waktu absen).

### Status

Review UX **Data Absensi selesai**. `AbsensiResourceTest`: 5 → 22 test.
Sisa satu item yang bukan kerja teknis: keputusan enum
`absensi.status = 'sakit'` (Known Gap sejak SCHEMA.md) — butuh masukan soal
proses di RS, lihat todo.md.

Full suite: 310 test passing (934 assertions) — naik dari 299.

## fase 27: audit jebakan cast `datetime:H:i` + integritas data Absensi

Tiga commit: `73e0c8f`, `4d75947`, `03c182d`. Berawal dari satu baris yang
mau dirapikan, melebar jadi audit satu kelas bug yang ternyata tersebar di
5 titik dan satu kolom yang tidak pernah tersimpan selama 13 fase.

### Jebakan cast `datetime:H:i` — 5 titik, semua dari akar yang sama

`Shift::$casts` men-cast `jam_masuk`/`jam_pulang` sebagai `'datetime:H:i'`,
jadi nilainya **SELALU objek Carbon** — format `H:i` cuma memengaruhi
serialisasi lewat model, bukan tipe propertinya. Dari tempat pemanggilan
tidak ada petunjuk apa pun soal ini, dan itu yang bikin polanya terus
kambuh.

Dua manifestasi berbeda:

1. **Diserahkan ke `setTimeFromTimeString()`** → Carbon
   `__toString()`-kan jadi `"Y-m-d H:i:s"` (tanggal HARI INI + jam shift),
   lalu `modify()` di dalamnya ikut **menimpa tanggalnya**, bukan cuma
   jamnya.
2. **Ditaruh langsung ke array respons JSON** → `json_encode` memanggil
   `Carbon::jsonSerialize()` dan menghasilkan ISO8601 yang dikonversi ke
   UTC.

Titik yang ditemukan & diperbaiki:
- `Shift::hitungMenitTerlambat()` — sudah diperbaiki di **fase 14**, tapi
  waktu itu pemakaian pola yang sama di tempat lain tidak ikut disisir.
- `AbsensiSimulasiSeeder` — akibat langsungnya: SEMUA row Absensi hasil
  seeder punya `DATE(waktu_masuk) != tanggal`. Sudah diperbaiki;
  `migrate:fresh --seed` sekarang menghasilkan data benar dan query
  pemeriksa mengembalikan 0.
- `PengingatBelumAbsen` & `PengingatBelumAbsenPulang` — hasilnya kebetulan
  masih benar karena anchor-nya sudah `today()`, jadi penimpaan tanggal
  menghasilkan tanggal yang sama. Pola "benar karena kebetulan", persis
  yang bikin bug fase 14 lolos 41 test. Tetap diperbaiki.
- **Teks notifikasi** di kedua command — ini terlihat pengguna:
  `"Masuk: {$shift->jam_masuk}"` berbunyi
  `Masuk: 2026-07-21 07:30:00`, bukan `07:30`.
- `AbsensiController::riwayat()` & `AuthController::me()` — mobile app
  menerima `"2026-09-15T01:00:00.000000Z"` di field bernama `jam_masuk`.
  Bukan cuma formatnya salah: tanggalnya hari ini dan jamnya bergeser ke
  UTC, jadi isinya tidak menunjukkan jam shift sama sekali. `/me` paling
  sering terkena — dipanggil tiap kali aplikasi dibuka.

`Shift::jamMasukString()` / `jamPulangString()` ditambahkan supaya pemanggil
tidak perlu ingat kenapa `->format('H:i:s')` wajib. Komentar kode usang di
`Shift.php` yang masih menyimpan pola lama dihapus — contoh buruk yang
tersimpan rapi dan siap di-copy-paste.

Dicek dan **aman**: `Izin`/`Lembur` tidak meng-cast kolom jamnya sama
sekali, jadi keluar sebagai string `"08:00:00"` apa adanya. Bukan bug, cuma
`H:i:s` sementara respons lain memakai `H:i` — ketidakseragaman minor,
masuk todo. Menambahkan `->format()` di sana justru salah karena tipenya
string, bukan Carbon.

Test baru: 4 di `ShiftTest` — dua menguji format, dua benar-benar
menjalankan `setTimeFromTimeString()` terhadap 2026-03-15 dan memastikan
tanggalnya tidak bergeser. Yang kedua itu yang mengunci jebakannya.

### BUG: `melebihi_toleransi_bulanan` tidak pernah tersimpan (sejak fase 9)

Kolom ini dihitung di `AbsensiController::masuk()` sejak fase 9 dan di hook
`CreateAbsensi`, tapi **tidak pernah ada di `$fillable` model Absensi**.
Mass assignment membuang kunci yang tidak terdaftar tanpa error apa pun,
jadi kolomnya selalu tinggal di default DB (`false`) — di SELURUH data,
lewat jalur API maupun admin panel. Semua perhitungan akumulasi bulanan
untuk KPI berjalan benar lalu hasilnya menguap.

Kenapa bertahan 13 fase:
- Tidak ada satu pun dari 15 test di `AbsensiControllerTest` yang memeriksa
  kolom itu.
- Test Filament yang seharusnya memeriksanya justru berakhir dengan
  `expect($shift->sudahMelebihiToleransiBulanan(20 + 15))->toBeTrue()` —
  memanggil model dengan angka yang dihitung sendiri di test, tidak pernah
  melihat isi database.

Pola yang sama dengan kolom `sumber` di Jadwal (fase 15).

Ditambahkan juga cast `'boolean'` supaya pembanding tidak perlu ingat
melakukan casting terhadap `0`/`1` dari MySQL (`AuditMenitTerlambat` sudah
terlihat menulis `(bool)` justru karena itu).

**Konsekuensi untuk data lama:** karena kolomnya selalu `false`, seluruh
baris Absensi existing salah di kolom ini.
`absensi:audit-menit-terlambat --fix` bisa memperbaikinya (dia me-replay
akumulasi bulanan dan menulis ulang kedua kolom). Tidak relevan sekarang
(belum ada production), tapi WAJIB dijalankan kalau nanti ada data nyata
dari sebelum fase 27.

Test baru: 3 di `AbsensiControllerTest` (2 regression guard kolom KPI, 1
format jam di riwayat), 1 assert tambahan di `AuthControllerTest` untuk
`/me`.

### Review UX Data Absensi — batch A (integritas data form)

Absensi satu-satunya modul di mana admin bisa menyunting data yang ditulis
sistem (API absen, RekapHarian, sinkronisasi Cuti/Dinas), jadi risikonya
bukan "form kurang jelas" tapi "form bisa merusak data yang bukan miliknya".

- **Unique (karyawan_id, tanggal)** sudah ada di DB sejak fase 1 tapi tidak
  divalidasi di form — submit duplikat baru gagal sebagai QueryException
  1062 mentah. Peluang kejadiannya tinggi: entri susulan untuk tanggal yang
  sudah punya baris alpha dari RekapHarian justru skenario paling wajar.
  Pola yang sama dengan bug KuotaCuti fase 25.
- **`tanggal` ↔ `waktu_masuk`** sebelumnya sama sekali tidak terikat — admin
  bisa menyimpan kombinasi yang persis sama dengan data cacat yang baru
  dibersihkan di fase 26 lanjutan. **KEPUTUSAN:** aturan kecocokan tanggal
  SENGAJA tidak diterapkan ke `waktu_pulang` — shift malam pulang di dini
  hari keesokan harinya.
- **`EditAbsensi` tidak punya hook sama sekali.** Mengubah `waktu_masuk`
  menyimpan waktu barunya tapi meninggalkan `menit_terlambat`, `status`,
  dan `melebihi_toleransi_bulanan` pada nilai lama — padahal helper text di
  form menjanjikan "otomatis dihitung ulang". Logikanya diekstrak ke trait
  `MenghitungKeterlambatan` (dipakai Create & Edit) dengan parameter
  `$kecualiAbsensiId` supaya record yang sedang diedit tidak terjumlah dua
  kali ke akumulasi bulanan.
- Query akumulasi diperbaiki: bulannya diambil dari `tanggal`, bukan dari
  `waktu_masuk`. Versi lama mencampur keduanya
  (`whereYear('tanggal', $waktuMasuk->year)`).
- **`shift_id` & `qr_instansi_id` tidak lagi required tanpa syarat** —
  keduanya nullable di DB, dan `sinkronisasiJadwalDanAbsensi()` justru
  mengosongkan `qr_instansi_id`. Memaksa admin memilih QR untuk baris
  cuti/libur cuma bikin data berbohong. `shift_id` wajib hanya kalau
  `waktu_masuk` diisi.

Test: `AbsensiResourceTest` 5 → 14 test. Dua test lama diubah (yang menguji
required shift/QR tanpa syarat sudah tidak berlaku; yang menguji akumulasi
sebelumnya tidak pernah melihat isi database).

Batch B (guard baris hasil sinkronisasi Cuti/Dinas, ViewAbsensi + Infolist)
dan batch C (filter tabel, label) belum dikerjakan.

### Catatan proses

Sempat ada kegagalan 39-dari-40 test yang bikin bingung: isi
`AbsensiResourceTest.php` tidak sengaja tersimpan ke
`AbsensiResource.php`. Filament memindai semua Resource saat boot, jadi
kode test ikut dieksekusi di setiap test dan kegagalannya menyebar ke
seluruh suite. Pesan Pest `TestAlreadyExist ... in the filename
vendor\composer\ClassLoader.php` menyesatkan — nama file yang disebut
mengacu ke autoloader, bukan ke sumber masalah. Yang informatif justru
baris `at ...` di bawahnya.

Full suite: 299 test passing (866 assertions) — naik dari 287.

## fase 26 lanjutan: fix absensi:backfill-cuti-dinas + dokumentasi command one-off

Ditemukan saat merapikan `docs/runbook.md` — bukan dari audit terjadwal.

### BUG DITEMUKAN & DIPERBAIKI: backfill menghitung ganda kuota cuti

`BackfillAbsensiDariCutiDinas` memanggil `afterApprove()` dalam loop untuk
SEMUA Cuti/Dinas approved. Waktu ditulis (fase 10) itu aman — `afterApprove()`
cuma menyinkronkan Absensi, jadi idempoten. Sejak **fase 22** tidak lagi:
method itu juga menaikkan `KuotaCuti.terpakai`.

Efeknya kalau command dijalankan sekali:
- Seluruh `KuotaCuti.terpakai` terhitung **ganda**, tanpa error apa pun.
- Kalau di tengah loop ada yang melewati kuota,
  `KuotaCutiTidakCukupException` dilempar keluar dari `each()` dan command
  mati di tengah. Record itu sendiri ter-rollback (transaksi di
  `HasApprovalWorkflow::approve()` bersifat per-record), tapi yang sudah
  terlanjur di-increment sebelumnya tetap tinggal — state separuh jalan.
- Sejak fase 21 `afterApprove()` juga menimpa Jadwal bersumber `manual`.
  Untuk backfill itu memang tujuannya, tapi sebelumnya tidak pernah
  diberitahukan ke operator.

Nama dan `$description` command-nya sendiri sudah benar ("sinkronkan ulang
Absensi"). Pemotongan kuota ikut terbawa karena `afterApprove()` menumpuk
dua tanggung jawab, bukan karena diinginkan.

**Fix:** command sekarang memanggil `resyncJadwalDanAbsensi()`, bukan
`afterApprove()`.

- `Cuti::resyncJadwalDanAbsensi()` & `Dinas::resyncJadwalDanAbsensi()` baru
  — pintu masuk publik ke `HasApprovalWorkflow::sinkronisasiJadwalDanAbsensi()`
  yang `protected`.
- **KEPUTUSAN:** sengaja method per-model, BUKAN mengubah trait-nya jadi
  `public`. Dengan begitu string `'cuti'`/`'dinas'` tetap ditentukan model
  itu sendiri, dan pemanggil tidak punya cara mengirim `'dinas'` ke record
  Cuti (yang akan merusak data tanpa error).
- Dinas sebetulnya tidak menyentuh kuota sama sekali, jadi method-nya
  identik dengan `afterApprove()`-nya sekarang. Tetap dibuat terpisah supaya
  jalur re-sync tidak ikut terbawa diam-diam kalau nanti Dinas dapat efek
  samping baru — persis yang terjadi pada Cuti di fase 22.
- Ditambah `confirm()` sebelum jalan (penimpaan Jadwal manual sekarang
  disebut di layar) + opsi `--force` untuk test/CI.

Test baru: `BackfillAbsensiDariCutiDinasTest.php` (6 test) — sync Absensi &
Jadwal untuk Cuti dan Dinas, **regression guard bahwa `KuotaCuti.terpakai`
tidak berubah sama sekali**, idempoten saat dijalankan dua kali, pending/
rejected tidak disentuh, dan Jadwal `manual` memang ditimpa (perilaku yang
disengaja, dikunci eksplisit).

Full suite: 283 test passing (818 assertions) — naik dari 277.

### runbook.md

- Blok peringatan `afterApprove()` beserta dua snippet tinker massal
  (`Cuti::where('status','approved')->each(fn ($c) => $c->afterApprove())`)
  **dihapus seluruhnya** — sudah tidak relevan setelah fix di atas, dan
  membiarkannya justru mengundang copy-paste. Jalur re-sync satu record
  sekarang `$cuti->resyncJadwalDanAbsensi()`.
- `absensi:audit-menit-terlambat` didokumentasikan — sebelumnya tidak
  disebut di dokumen manapun (CHANGELOG/QUICK_CONTEXT/runbook), padahal
  command-nya sudah ada sejak 21 Juli 2026.
- Ditambah bagian Diagnostik (`karyawan:cek-tipe-jadwal`,
  `absensi:rekap-harian`, `schedule:list`), perintah test
  (`php artisan test` / pest --filter), opsi lengkap
  `jadwal:generate-rotasi`, dan duplikat
  `make:filament-resource Instansi` di bagian arsip dihapus.

### absensi:audit-menit-terlambat — dicek, tidak diubah

Command-nya direview dan ternyata sudah benar: akumulator bulanan dibawa
lintas chunk lewat reference, dan `chunk()` biasa (bukan `chunkById`) aman
di sini karena kolom yang di-update bukan kolom pengurutan. Default
dry-run, `--fix` harus eksplisit.

Dijalankan pertama kali: **5 baris dicek, 0 salah.** Angka ini JANGAN
dibaca sebagai "Known Gap fase 14 sudah beres" — command memfilter
`waktu_masuk NOT NULL` + `shift_id NOT NULL`, jadi mayoritas data dummy
(alpha/libur/cuti/dinas) tidak ikut terhitung, dan 5 baris itu kemungkinan
besar dibuat setelah fix fase 14. Belum ada data production sama sekali.

Karena "0 salah" dari populasi yang semuanya benar tidak membedakan
"audit bersih" dari "audit tidak mendeteksi apa-apa", kemampuan deteksinya
diuji manual: satu row sengaja dirusak (`menit_terlambat = 999`), audit
benar melaporkannya (Lama 999 / Benar 2), lalu `--fix` mengoreksinya
kembali. Jalur deteksi & jalur perbaikan dua-duanya terbukti jalan.
Command ini masih belum punya test otomatis.

Temuan sampingan (ditindaklanjuti di entri berikutnya): kelima row Absensi
yang punya waktu_masuk ternyata SEMUANYA punya DATE(waktu_masuk) != tanggal
— tanggal 16–20 Juli, tapi waktu_masuk semuanya 21 Juli (tanggal seeder
dijalankan) dengan cuma jamnya yang berbeda. Penyebabnya bukan anchor yang
salah di seeder (anchor-nya sudah benar ke $tanggal), melainkan jebakan cast
datetime:H:i yang sama dengan bug fase 14 — lihat entri di atas. Data ini
artefak dari kode lama; migrate:fresh --seed menghasilkan data yang benar.
Artinya "0 salah" dari audit di atas berasal dari populasi yang seluruhnya
cacat, jadi praktis tidak membuktikan kesehatan data.

## fase 26: sentralisasi query kuota cuti, sinyal approve 4 keadaan, audit ViewLembur

Trigger: menutup sisa item fase 25 (extract `KuotaCuti::sisaUntuk()` dan
audit `ViewLembur.php`) sebelum membuka review 10 Resource berikutnya.

### Sentralisasi query kuota (KuotaCuti + Cuti)

Query sisa kuota ternyata diduplikasi di **5** tempat (todo lama mencatat
4), dengan **3 penafsiran berbeda** untuk kasus row KuotaCuti yang belum
ada sama sekali:
- `CutiForm` rule tanggal_selesai & `Cuti::afterApprove()` → skip (benar,
  kebijakan fase 22)
- `CutiController::ajukan()` → fallback `default_kuota`
- `CutisTable` approve `color()` DAN `tooltip()` (query identik, ditulis
  2x) → di-treat sebagai **sisa 0**

- **BUG DITEMUKAN & DIPERBAIKI:** yang terakhir itu bug yang sama persis
  dengan yang sudah diperbaiki di CutiForm pada fase 25 — waktu itu cuma
  ditambal di satu tempat. Efeknya: karyawan yang belum punya row
  KuotaCuti bikin tombol "Setujui" berwarna **danger** dengan tooltip
  `⚠ Sisa kuota (0) kurang dari jumlah hari yang diajukan (3)`, padahal
  kebijakan fase 22 justru membolehkan approve itu dan operasinya akan
  SUKSES. Admin diberi peringatan bahaya untuk tindakan yang benar.

- `KuotaCuti::untuk(karyawanId, jenisCutiId, tahun): ?self` dan
  `KuotaCuti::sisaUntuk(...): ?int` jadi finder terpusat. `untuk()`
  dibutuhkan terpisah karena placeholder form & infolist perlu `kuota` +
  `terpakai` juga, bukan cuma sisa.
- **KEPUTUSAN:** `sisaUntuk()` sengaja return `?int`, BUKAN `int`.
  `null` = belum ada row = tidak ada dasar untuk menolak; `0` = row ada,
  kuota memang habis. Menyamakan keduanya sudah jadi bug dua kali, dan
  signature nullable itu yang memaksa tiap pemanggil memilih eksplisit —
  kebijakan fase 22 jadi terlihat di tipe, bukan cuma di komentar.
- **SENGAJA TIDAK dimigrasikan:** `Cuti::afterApprove()` tetap query
  sendiri dengan `lockForUpdate()` di dalam transaksi. Memanggil finder
  di sana justru menghapus proteksi race condition fase 22.
- `Cuti::hariPendingUntuk(karyawanId, jenisCutiId, tahun, ?kecualiCutiId)`
  baru — sebelumnya logika ini cuma hidup inline di CutiController.
  Parameter `$kecualiCutiId` wajib diisi kalau pemanggilnya sedang menilai
  satu record pending tertentu (tooltip approve, form edit), kalau tidak
  `jumlah_hari` record itu terhitung dua kali.

### Info kuota: breakdown, bukan satu angka

Sebelumnya ada 2 definisi "sisa" yang beredar: API memperhitungkan
pengajuan pending lain (fase 22), tampilan admin tidak. Risikonya
karyawan komplain "app saya bilang sisa 2, admin bilang 5" dan keduanya
tidak salah.
- Placeholder CutiForm, CutiInfolist, dan tooltip approve CutisTable
  sekarang menampilkan `Sisa · Pending lain · Efektif` (bagian pending
  cuma muncul kalau > 0, biar tidak berisik untuk kasus normal).
- Validasi form **tidak** diubah — pending lain cuma ditampilkan, tidak
  dipakai menolak submit. Yang menolak tetap sisa mentah.
- Label CutiInfolist diganti dari "Info kuota saat pengajuan" jadi "Info
  kuota saat ini" — angkanya di-query realtime, bukan snapshot; label
  lama menyesatkan.

### Warna tombol approve: 2 keadaan → 4

`CutisTable::infoKuota()` (helper baru, dipakai bersama `color()` &
`tooltip()`):
- `tidak_potong` / `aman` → success
- `belum_ada_row` → **warning** + tooltip "approve tetap bisa, tapi tidak
  akan memotong kuota" (sebelumnya danger — ini bug di atas)
- `kurang` → danger

**KEPUTUSAN:** `kurang` dinilai dari sisa MENTAH (kuota − terpakai),
bukan sisa efektif setelah dikurangi pending. Alasannya itulah yang
benar-benar dicek `afterApprove()`; pengajuan pending lain tidak membuat
approve ini gagal, jadi cuma diinformasikan lewat tooltip. Ada test yang
mengunci keputusan ini secara eksplisit.

Catatan: `color()` dan `tooltip()` masih memanggil `infoKuota()`
masing-masing (2 query per baris). Memoization sengaja tidak dipakai —
cache statis per-record bisa basi dalam request yang sama setelah approve,
menampilkan angka sebelum pemotongan. Duplikasi query lebih murah daripada
angka yang salah.

### Fallback default_kuota di API — dipertahankan, keterbatasan dicatat

**KEPUTUSAN:** asimetri API-ketat / Filament-longgar dipertahankan
(karyawan self-service butuh batas waras; admin dianggap sengaja kalau
approve tanpa kuota) — pola yang sama seperti kebijakan tanggal lewat di
fase 23.

**GAP DITEMUKAN (masuk todo, bukan diperbaiki sekarang):** fallback itu
sebenarnya tidak membatasi apa pun secara akumulatif. Selama row KuotaCuti
belum ada, `afterApprove()` tidak pernah menaikkan `terpakai`, jadi cuti
yang sudah approved tidak pernah masuk hitungan — yang dikurangi cuma
pengajuan yang masih pending. Karyawan bisa ajukan 12 hari → approve →
ajukan 12 hari lagi → approve, tanpa batas sepanjang tahun.
Solusi akarnya (`firstOrCreate` row dari default_kuota) SENGAJA ditunda
dan digabung ke item KuotaCuti semesteran di todo.md, karena item itu akan
mengubah kunci row-nya (`tahun` → `tahun`+`semester`) dan data yang
dibuat sekarang harus dimigrasikan lagi.

### ViewLembur — sudah benar, tapi tidak terjaga

`ViewLembur.php` ternyata SUDAH punya tombol kembali dan `EditAction`
dengan guard `isPending()`, konsisten dengan ViewCuti/ViewDinas/
ViewTukarJadwal. Tidak ada perubahan logika.
- Yang kurang: **tidak ada test yang menjaganya**. Dua test EditAction
  yang ada menguji `ListLemburs`, bukan halaman View — persis celah yang
  bikin bug ViewCuti/ViewDinas/ViewTukarJadwal lolos di fase 25. Ditambah
  2 test halaman View.
- **Test menyesatkan diperbaiki:** test berjudul "approve ... dan kirim
  notifikasi" ternyata memanggil `$lembur->approve()` langsung di model,
  tidak pernah menyentuh `Notification::make()` di LembursTable.
  Notifikasi approve/reject yang baru ditambahkan di fase 25 punya nol
  coverage. Diganti lewat `callTableAction` + `assertNotified`, plus test
  reject yang sebelumnya tidak ada sama sekali.

### Test: bom waktu tanggal hardcode & 422 yang menyamarkan

Saat menjalankan suite, 3 test merah — semuanya di
`tanggal_mulai: validation.after_or_equal`, bukan karena perubahan sesi
ini. Tanggal hardcode `2026-08-01` di CutiControllerTest &
DinasControllerTest sudah lewat, jadi aturan `after_or_equal:today` dari
fase 23 mulai menolaknya. Pola yang sama pernah menyamarkan bug
`hitungMenitTerlambat()` di fase 14 (test lolos karena tanggal hardcode
kebetulan = tanggal server saat test ditulis).
- Fix: `$this->travelTo(Carbon::parse('2026-08-01 08:00:00'))` di
  `beforeEach` kedua file. Dipilih ketimbang mengganti tiap tanggal jadi
  relatif (`today()->addDays(n)`) karena semua tanggal hardcode yang ada
  langsung bermakna lagi tanpa disentuh, tahun 2026 di fixture KuotaCuti
  tetap cocok, dan hasilnya deterministik selamanya.

- **LEBIH PENTING — celah yang ditemukan gara-gara ini:** beberapa test di
  kedua file itu HIJAU karena alasan yang salah. Assert-nya cuma
  `assertStatus(422)`, jadi penolakan dari validasi tanggal tidak bisa
  dibedakan dari penolakan karena kuota/lampiran/jenis nonaktif/bentrok —
  pengecekan yang seharusnya diuji bisa saja sudah mati tanpa ketahuan.
  Assert dipertajam ke `data.sisa_kuota`, pesan spesifik, atau
  `assertJsonValidationErrors`. Untuk DinasController (source-nya belum
  dibaca sesi ini) dipakai `expect($response->json('errors'))->toBeNull()`
  — cukup untuk memastikan 422-nya datang dari cek bentrok, bukan
  validasi.
- Dua test pending yang isinya identik (`sisa kuota memperhitungkan
  pengajuan pending lain` & `menolak pengajuan kalau total dengan pending
  lain melebihi sisa kuota` — setup, request, dan assert sama persis)
  diubah jadi sepasang boundary: yang pertama sekarang menguji pengajuan
  yang PAS dengan sisa efektif harus diterima (201).

Test baru: 5 warna approve (CutiResourceTest), 4 `hariPendingUntuk()`
(CutiTest unit), 3 Lembur (2 ViewLembur + reject lewat action).

Full suite: 277 test passing (789 assertions) — naik dari 265 (742) di
akhir fase 25.

Commit: `f4b6b2c`.

Item baru masuk todo dari sesi ini:
- Celah akumulatif KuotaCuti saat row belum ada (digabung ke item
  semesteran — lihat alasan di atas).
- Simulasi karyawan rotasi dengan langkah LIBUR di polanya (5 hari
  kerja/minggu). Muncul dari obrolan, bukan audit. Seeder rotasi sekarang
  nonstop tanpa libur, jadi seluruh jalur "rotasi sedang libur" tidak
  pernah dilewati. Yang paling dicurigai: `PengingatBelumAbsen` &
  `PengingatBelumAbsenPulang` tidak punya test sama sekali dan kemungkinan
  mengirim notifikasi ke karyawan rotasi yang sedang libur.

Item yang DIHAPUS dari todo (bukan dikerjakan): "Cek ulang error handling
— apakah sudah terpusat". Sudah kejawab di fase 24 (`bootstrap/app.php`
`withExceptions()` untuk route `/api/*`); item ini stale, tertinggal dari
daftar prioritas lama.

## Tambahan fase 25: Jenis Cuti & Kuota Cuti (pendukung modul Cuti)

Setelah 5 modul approval selesai, direview juga 2 Resource pendukung
yang field-nya krusial dipakai di validasi CutiForm (fase 25 bagian Cuti):

JenisCutiForm/JenisCutisTable — sudah rapi dari awal (helper text jelas
di semua toggle), 1 gap ditemukan:
- **BUG DITEMUKAN & DIPERBAIKI:** field `nama` tidak ada validasi unique.
  Kalau admin bikin 2 "Cuti Tahunan" secara tidak sengaja, keduanya
  tampil identik di dropdown jenis_cuti_id (CutiForm/KuotaCutiForm) —
  tidak ada cara bedain mana yang benar dipakai. Fix: `->unique(ignoreRecord: true)`
  ditambahkan ke TextInput nama.

KuotaCutiForm/KuotaCutisTable — 1 gap struktural ditemukan:
- **BUG DITEMUKAN & DIPERBAIKI:** tidak ada validasi form untuk unique
  constraint (karyawan_id, jenis_cuti_id, tahun) yang sudah ada di level
  DB (SCHEMA.md). Sebelumnya, submit duplikat lolos validasi Filament
  dan baru gagal di titik INSERT sebagai QueryException mentah (1062
  duplicate entry) — bukan pesan error ramah di form. Efek sampingnya
  lebih penting: kalau 2 row somehow ada untuk kombinasi yang sama,
  Cuti::afterApprove() (fase 22) cuma ambil row PERTAMA yang match
  lewat first() — row kedua jadi data mati yang membingungkan tapi
  tidak pernah kepakai. Fix: rule custom di field `tahun` (live ke
  karyawan_id + jenis_cuti_id) cek duplikat sebelum submit, exclude
  record sendiri saat edit (ignoreRecord pattern).
- Field `terpakai` ditambah helper text dinamis: warning kalau nilai
  yang diinput melebihi `kuota` (preventif visual, bukan validasi keras
  yang menolak submit — dianggap cukup karena badge danger di tabel
  sudah ada sebagai sinyal reaktif setelahnya).

Test baru: JenisCutiResourceTest (4 test — create, unique nama ditolak,
edit tidak kena unique diri sendiri), KuotaCutiResourceTest (5 test —
create, duplikat kombinasi ditolak, kombinasi beda tahun diizinkan,
edit tidak kena unique diri sendiri).

Full suite: 265 test passing (742 assertions) — naik dari 256 sebelum
tambahan ini (+9 test).

Item baru masuk todo (dampak luas, didiskusikan dulu sebelum dikerjakan):
KuotaCuti perlu dukung periode 6 bulanan (semester), bukan cuma tahunan
— pengaruh ke migration, unique constraint, dan 4 tempat query kuota
yang sudah ada (CutiForm placeholder, CutiInfolist, CutisTable approve
action, Cuti::afterApprove()).

## fase 25: Review UX Filament panel admin — 5 modul approval (Cuti, Izin, Lembur, Dinas, TukarJadwal)

Trigger: development kerasa lancar tanpa hambatan — sinyal curiga test
cuma cover happy path. Direview satu-satu (bukan disamakan buta) karena
tiap modul punya karakteristik beda: Cuti (kuota), Izin (jam_kembali
nullable, insidental), Lembur (durasi bisa lintas tengah malam), Dinas
(sync Absensi+Jadwal tanpa kuota), TukarJadwal (2 mode + snapshot).

### Cuti (CutiForm/CutisTable/CutiInfolist/ViewCuti)
- Info kuota sebelumnya SAMA SEKALI tidak ada di form maupun infolist.
  Ditambahkan Placeholder reaktif di form (live ke karyawan_id/
  jenis_cuti_id/tanggal_mulai) dan TextEntry computed di infolist.
- Tabel: kolom `alasan` ditambahkan (sebelumnya tidak tampil), actions
  dikelompokkan ke ActionGroup (sebelumnya 4 tombol bikin overflow
  horizontal).
- Approve action: warna dinamis (danger kalau sisa kuota < jumlah_hari)
  + tooltip peringatan SEBELUM diklik — preventif, bukan cuma reaktif.
- Lampiran: `required()` kondisional berdasar JenisCuti.perlu_lampiran
  (sebelumnya helper text bilang wajib tapi field tidak required sama
  sekali).
- Layout Section+Grid, DatePicker `native(false)`. Tombol "Kembali ke
  daftar" ditambah di ViewCuti (sebelumnya cuma breadcrumb).
- `jumlah_hari` jadi `disabled()->dehydrated()` (read-only computed).
- **BUG DITEMUKAN & DIPERBAIKI:** rule validasi tanggal_selesai salah
  treat `KuotaCuti` yang belum punya row sama sekali sebagai sisa=0,
  otomatis nolak berapa pun jumlah_hari-nya — kontradiksi langsung
  dengan kebijakan fase 22 ("kuota belum ada row = tidak ada dasar
  buat menolak"). Ketemu lewat CutiResourceTest yang sudah ada duluan
  (test "admin boleh membuat cuti untuk tanggal yang sudah lewat" jadi
  merah). Fix: validasi kuota di-skip total kalau `$kuota` null, bukan
  di-treat sebagai 0.
- **BUG DITEMUKAN & DIPERBAIKI:** `ViewCuti::getHeaderActions()` punya
  `EditAction::make()` tanpa `visible(isPending())`, padahal CutisTable
  sudah benar membatasinya — celah ini bikin Cuti yang sudah approved
  (yang sudah mentrigger potong kuota + sync Absensi/Jadwal) bisa diedit
  ulang lewat halaman View tanpa re-trigger sinkronisasi, berpotensi bikin
  3 tempat data stale. Fix: guard yang sama ditambahkan ke ViewCuti.
- Test baru: CutiResourceTest — 13 test (create, tanggal edge case,
  approve/reject, boundary kuota pas-pasan, regression guard kebijakan
  fase 22, EditAction visibility, lampiran conditional).

### Izin (IzinForm/IzinsTable/IzinInfolist/ViewIzin)
- Pola serupa Cuti: kolom `keperluan` ditambah ke tabel, actions masuk
  ActionGroup, layout Section+Grid, tombol kembali.
- Validasi jam_kembali harus setelah jam_keluar ditambahkan (sebelumnya
  tidak ada sama sekali).
- **BUG DITEMUKAN & DIPERBAIKI (regresi sesi ini):** TimePicker dengan
  `native(false)` menyimpan `00:00` sebagai default value begitu field
  disentuh sedikit, dianggap value valid oleh `required()` — beda dari
  native browser time input yang benar-benar kosong sampai dipilih.
  Fix: TimePicker jam_keluar & jam_kembali dibalikin ke native browser
  input (DatePicker tetap native(false), masalahnya khusus TimePicker).
  **Catatan ke depan:** hindari `TimePicker::native(false)` di project
  ini kecuali ada penanganan tambahan.
- **KEPUTUSAN STRUKTURAL:** awalnya `EditAction` IzinsTable/ViewIzin
  dipasang guard `visible(isPending())` sama seperti Cuti, tapi ini
  ditemukan salah konteks — `jam_kembali` bersifat nullable by design
  (baru diisi setelah karyawan balik dari izin, bisa terjadi SETELAH
  status sudah approved). Kalau dikunci ke isPending(), begitu admin
  approve (yang bisa terjadi sebelum karyawan balik), jam_kembali jadi
  tidak bisa pernah diisi lewat jalur normal. Guard DIREVERT — Izin
  sengaja dibiarkan tetap editable walau approved, sampai solusi
  struktural (auto-approve + endpoint jam_kembali terpisah, lihat
  todo.md "Nanti") benar-benar dikerjakan.
- Approve action: try-catch `\Throwable` generik yang sempat dipasang
  di awal DIHAPUS — Izin::approve() tidak punya afterApprove() custom
  atau exception domain apa pun (beda dari Cuti), jadi catch generik
  cuma berisiko menyamarkan bug non-bisnis sebagai notifikasi normal.
- Test baru: IzinResourceTest — 6 test (create dengan jam_kembali
  kosong, validasi jam, EditAction TETAP visible saat approved sebagai
  regression guard buat keputusan revert di atas, approve tanpa
  exception).

### Lembur (LemburForm/LembursTable/LemburInfolist)
- Kolom `alasan` diubah NULLABLE (migration baru) — sebelumnya wajib,
  padahal tidak semua lembur perlu alasan tertulis. `$fillable` model
  dirapikan (sempat ada duplikat entry 'alasan').
- **KEPUTUSAN BISNIS:** lembur boleh lintas tengah malam (jam_selesai
  < jam_mulai direpresentasikan sebagai 1 baris, BUKAN 2 pengajuan
  terpisah seperti kebijakan cuti lintas tahun di fase 23) — karena
  sifat lembur per-shift, beda dari cuti yang per-hari-kalender. Yang
  tetap ditolak: durasi nol (jam_selesai == jam_mulai).
- Layout Section+Grid, ActionGroup, Notification sukses/gagal
  ditambahkan (sebelumnya tidak ada feedback visual approve/reject
  sama sekali).
- Approve/reject tanpa try-catch (dikonfirmasi: Lembur::approve() tidak
  punya afterApprove() custom, tidak sync ke Absensi — konsisten dengan
  keputusan yang sama untuk Izin).
- Test baru: LemburResourceTest — 7 test (alasan nullable, durasi nol
  ditolak, lintas tengah malam diterima, EditAction visibility pending/
  approved, approve tanpa exception, alasan nullable di level DB).
- Item baru masuk todo: accessor `getDurasiMenitAttribute()` (computed,
  bukan kolom fisik) untuk kebutuhan laporan/payroll nanti — sengaja
  TIDAK disimpan sebagai kolom DB sekarang (belum ada consumer nyata,
  computed value gampang stale kalau disimpan fisik dan datanya diedit
  manual — pola yang sudah pernah jadi bug di Shift::hitungMenitTerlambat
  fase 14).

### Dinas (DinasForm/DinasTable/DinasInfolist/ViewDinas)
- Validasi tanggal (rentang terbalik, lintas tahun, bentrok cuti approved)
  ternyata SUDAH ada sebelum sesi ini — cuma perlu dirapikan Section+Grid,
  ActionGroup, Notification, kolom `keperluan` ditambah ke tabel.
- **BUG DITEMUKAN & DIPERBAIKI:** ViewDinas tidak punya tombol kembali
  DAN EditAction tidak ada guard `visible()` sama sekali (beda dari
  Izin — Dinas approved sync ke Absensi+Jadwal, tidak ada field yang
  "hidup" pasca-approval, jadi lock-on-approve itu benar untuk Dinas).
  Fix: tombol kembali + guard isPending() ditambahkan, konsisten
  dengan Cuti.
- Test baru: DinasResourceTest — 11 test (create, tanggal edge case,
  approve tanpa exception, approve men-sync Absensi untuk SETIAP
  tanggal dalam rentang, sync Jadwal, reject tidak menyentuh Absensi/
  Jadwal, EditAction visibility).

### TukarJadwal (TukarJadwalForm/TukarJadwalsTable/TukarJadwalInfolist/ViewTukarJadwal)
- TukarJadwalForm dikonfirmasi SUDAH matang (3 lapis validasi: rebutan
  jadwal pending, konflik jadwal existing, cuti/dinas approved 4
  kombinasi arah) — tidak ada perubahan di form.
- **BUG DITEMUKAN & DIPERBAIKI (paling signifikan sesi ini):**
  TukarJadwalInfolist mengambil data lewat relasi LIVE (`jadwal`/
  `jadwalTujuan`) alih-alih kolom snapshot (`tanggal_asal`/
  `tanggal_tujuan`/`shift_asal_id`/`shift_tujuan_id`) — kontradiksi
  langsung dengan alasan desain yang sudah ditegakkan di fase 11 & 24
  ("snapshot tetap mencatat kondisi saat pengajuan dibuat walau jadwal
  aslinya sudah berubah kepemilikan lewat pengajuan lain"). Efeknya:
  admin buka detail pengajuan LAMA yang sudah approved, infolist bisa
  nampilin data jadwal yang SUDAH BERUBAH karena pengajuan lain — beda
  dari TukarJadwalsTable yang sudah benar pakai kolom snapshot dari
  awal. Fix: Infolist disamakan pakai kolom snapshot yang sama seperti
  Table.
- Badge status TukarJadwalsTable & Infolist sebelumnya cuma cover 3
  dari 5 enum status yang sebenarnya ada sejak fase 20
  (menunggu_rekan/menunggu_admin/ditolak_rekan/approved/rejected) —
  3 status pertama fallback ke abu-abu generik. Fix: badge + filter
  status dilengkapi semua 5 opsi dengan warna & label yang jelas.
- ViewTukarJadwal: tombol kembali ditambah, EditAction dikasih guard
  isPending() (sebelumnya tidak ada sama sekali, sama seperti Dinas).
- **GAP DITEMUKAN (masuk todo, bukan bug):** selama status masih
  `menunggu_rekan`, SEMUA action (Edit/Setujui/Tolak) tersembunyi di
  tabel admin — cuma ViewAction yang muncul. Kalau rekan tidak kunjung
  merespons, admin tidak punya cara membatalkan/memaksa lanjut
  pengajuan itu lewat Filament. Belum ada keputusan solusi (cancel
  manual vs auto-expiry via scheduler) — dicatat di todo.md "Nanti".
- Test baru: TukarJadwalResourceTest — 11 test (mode tukar & pindah,
  snapshot otomatis dari creating(), rebutan jadwal, konflik tanggal,
  bentrok cuti/dinas 2 arah, alasan kosong ditolak).

### Ringkasan
Full suite: 256 test passing (703 assertions) — naik dari 229 di fase 24
(+27 test baru dari 5 ResourceTest modul approval).

Item baru masuk todo dari sesi ini:
- Extract `KuotaCuti::sisaUntuk()` — masih belum dikerjakan, query sisa
  kuota masih duplikat di beberapa tempat pada modul Cuti.
- Cek `ViewLembur.php` — belum sempat diaudit konsisten dengan 4 modul
  lain (kemungkinan besar kasus sama, EditAction butuh guard, tapi
  belum dikonfirmasi filenya).
- Accessor `Lembur::getDurasiMenitAttribute()` (lihat detail di atas).
- TukarJadwal: kebutuhan override admin saat status menunggu_rekan macet
  (lihat detail di atas).

## fase 24: audit konsistensi format respons API (error handling terpusat + transform data)

Sebelumnya tidak ada `Handler.php`/custom exception rendering sama
sekali (`bootstrap/app.php` cuma punya `shouldRenderJsonWhen`) —
`ValidationException` dan error bawaan Laravel lain (401/404) balik
dalam format `{message, errors}` tanpa `success`, berbeda total dari
semua response manual `{success, message, data}` yang ditulis di
controller. Client (mobile app) harus handle 2 bentuk error berbeda
tergantung jenis errornya.

`bootstrap/app.php` — `withExceptions()` sekarang render eksplisit
untuk route `/api/*`:
- `ValidationException` → `{success: false, message: "Data yang
  dikirim tidak valid.", errors: {...}}` (errors tetap dipertahankan
  buat highlight field di form client).
- `AuthenticationException` → 401 seragam.
- `ModelNotFoundException` & `NotFoundHttpException` → 404 seragam.
- `HttpExceptionInterface` generik → fallback pakai status code &
  message aslinya.
- Error 500 murni (`\Throwable` generik) sengaja TIDAK disentuh —
  tetap default Laravel (log + response generic), supaya tidak
  menyembunyikan stack trace penting saat `APP_DEBUG=true`.

`TukarJadwalController::riwayat()` & `menungguResponSaya()` — celah
konsistensi ditemukan: `data` sebelumnya berisi Eloquent collection
mentah dari `with()` (bukan hasil `map()` terkurasi seperti semua
controller lain), akibatnya:
- Struktur beda dari endpoint lain (semua endpoint lain punya
  `data.total` + `data.records`, ini cuma `data` array langsung).
- Kolom internal bocor ke response (FK mentah, timestamp mentah
  format `Y-m-d H:i:s` alih-alih `d M Y` yang konsisten dipakai di
  tempat lain).
- Fix: ditambah `formatTukarJadwal()` (private static helper) yang
  transform ke field terkurasi — pakai kolom snapshot
  (`tanggal_asal`/`tanggal_tujuan`/`shift_asal_id`/`shift_tujuan_id`)
  alih-alih relasi `jadwal`/`jadwalTujuan` langsung, karena snapshot
  tetap mencatat kondisi saat pengajuan dibuat walau jadwal aslinya
  sudah berubah kepemilikan lewat pengajuan lain. Dibungkus
  `{total, records}` konsisten dengan Cuti/Dinas/Izin/Lembur.

Temuan yang didokumentasikan tapi SENGAJA belum diubah (bukan bug,
keputusan menyusul):
- `AuthController::login()` — pesan root `message` generik ("Data
  yang dikirim tidak valid.") untuk kasus salah password, walau
  `errors.email` sudah berisi pesan spesifik yang benar. UX minor,
  bukan bug struktural.
- Response sukses Izin/Lembur cuma balikin `id`/`tanggal`/`status`,
  lebih sedikit field dibanding Cuti/Dinas. Belum diseragamkan,
  belum ada keputusan apakah perlu.

Test baru: `ErrorResponseFormatTest.php` (file baru) — validation
error, unauthenticated, route not found, semua assert struktur
`{success, message, errors?}`.

`NotifikasiController::index()` — dua celah ditemukan:
- Key response tidak konsisten: `data.notifikasi` (khusus endpoint ini)
  vs `data.records` (semua endpoint list lain).
- `paginate()->through()` menghasilkan objek LengthAwarePaginator
  bersarang di dalam `data.notifikasi` (`{current_page, data, ...}`),
  beda struktur nesting dari endpoint lain yang `data.records` selalu
  array langsung.
- Fix: disederhanakan jadi `limit($perPage)->get()` tanpa pagination
  (keputusan: app tidak butuh info halaman untuk notifikasi), key
  diseragamkan ke `data.records` + `data.total`. Test lama yang masih
  assert `data.notifikasi.data` disesuaikan ke `data.records`.

Audit ini sekarang mencakup seluruh 8 controller API (Absensi, Auth,
Cuti, Dinas, Izin, Lembur, TukarJadwal, Notifikasi) — tidak ada lagi
yang tersisa dari daftar controller di app/Http/Controllers/Api/.

Full suite: 229 test passing (621 assertions).

## fase 23: audit validasi tanggal edge case — Cuti & Dinas (rentang, lewat, lintas tahun, bentrok)

Kebijakan tanggal lewat (keputusan bisnis): karyawan lewat API TIDAK
boleh mengajukan cuti/dinas untuk tanggal_mulai yang sudah lewat;
admin lewat Filament BOLEH (buat entri susulan/backdate).

CutiController::ajukan() & DinasController::ajukan():
- tanggal_mulai sekarang wajib after_or_equal:today (khusus API,
  tidak berlaku di Filament).
- Rentang yang melintasi pergantian tahun (mis. 30 Des - 2 Jan)
  ditolak eksplisit — bukan di-split otomatis. Kebijakan: kuota sisa
  di akhir tahun yang tidak terpakai memang hangus, kuota tahun baru
  baru muncul di Januari; admin yang handle kasus mepet akhir tahun.
  Karyawan yang perlu cuti lintas tahun harus ajukan 2x terpisah.
- Ditambahkan cek bentrok terhadap Cuti/Dinas approved lain milik
  karyawan yang sama (sebelumnya tidak ada sama sekali di kedua
  controller — beda dengan TukarJadwalForm yang sudah punya guard
  serupa sejak fase 20).

CutiForm.php (Filament) — bug nyata ditemukan & diperbaiki:
- Sebelumnya SAMA SEKALI tidak ada validasi tanggal_selesai >=
  tanggal_mulai. Rentang terbalik (mis. mulai 10 Agu, selesai 5 Agu)
  lolos tersimpan karena hitungJumlahHari() pakai Carbon::diffInDays()
  yang mengembalikan nilai absolut (tidak peduli arah) - jumlah_hari
  tetap ke-generate angka valid walau rentangnya kebalik. Efek
  lanjutannya: CarbonPeriod::create() di sinkronisasiJadwalDanAbsensi()
  kemungkinan menghasilkan 0 iterasi kalau start > end, sehingga
  Jadwal/Absensi tidak ter-sync sama sekali walau Cuti sudah approved
  - silent failure yang sulit terdeteksi.
- Fix: DatePicker tanggal_selesai pakai ->afterOrEqual('tanggal_mulai').
  Ditambahkan juga guard cek lintas tahun dan bentrok Dinas approved.
  Sengaja TIDAK ada batas tanggal lewat (admin boleh backdate).

DinasForm.php (Filament):
- Sebelumnya tidak ada validasi tanggal apa pun. Diberi pola sama
  persis dengan CutiForm.php: afterOrEqual, cek lintas tahun, cek
  bentrok Cuti approved. Tidak ada batas tanggal lewat.

Test baru: 11 di CutiControllerTest/DinasControllerTest (tanggal
lewat, lintas tahun, bentrok cuti, bentrok dinas), 10 di
CutiResourceTest/DinasResourceTest (file baru — admin boleh tanggal
lewat, tolak rentang terbalik, tolak lintas tahun, tolak bentrok).

Full suite: 226 test passing (607 assertions).

## fase 22: audit race condition — kuota Cuti (approve) & unique constraint Jadwal/Absensi

Kuota Cuti — approve gagal eksplisit kalau kuota tidak cukup (bukan minus diam-diam):
- HasApprovalWorkflow::approve() dibungkus DB::transaction() — kalau
  afterApprove() throw, seluruh update status ikut rollback (Cuti
  balik ke pending, tidak ada Jadwal/Absensi/kuota yang ikut berubah).
- Cuti::afterApprove() sekarang lockForUpdate() row KuotaCuti lalu
  re-validasi final (terpakai + jumlah_hari > kuota) sebelum
  increment — bukan cuma percaya cek yang dilakukan saat pengajuan.
  Kalau tidak cukup, throw KuotaCutiTidakCukupException baru
  (app/Exceptions/KuotaCutiTidakCukupException.php). Kuota yang belum
  punya row KuotaCuti sama sekali tetap dibiarkan lolos seperti
  behavior lama (tidak ada dasar buat menolak).
- CutiController::ajukan() — sisa kuota saat pengajuan sekarang
  memperhitungkan jumlah_hari dari pengajuan lain yang masih pending
  (jenis+tahun sama), bukan cuma KuotaCuti.terpakai. Ini menutup
  celah sekuensial: dua pengajuan berurutan yang masing-masing lolos
  cek karena yang pertama belum di-approve, sehingga total pending
  bisa melebihi kuota tanpa ketahuan sampai admin approve keduanya.
- Filament CutisTable: action approve menangkap
  KuotaCutiTidakCukupException, tampilkan Notification danger dengan
  pesan sisa/diajukan — bukan crash / error page generik.

Unique constraint Jadwal/Absensi — race condition di titik insert:
- AbsensiController::masuk() — Absensi::create() dibungkus try-catch
  QueryException. Kalau kena unique violation (errorInfo[1] === 1062,
  MySQL duplicate entry) — skenario dua request nyaris bersamaan yang
  keduanya lolos pengecekan awal "belum ada absensi hari ini" — foto
  yang sudah terlanjur ke-upload dihapus dari storage, response 422
  dengan pesan yang sama seperti pengecekan aplikasi biasa. Error lain
  (bukan 1062) tetap dilempar ulang, tidak ditelan diam-diam.
- Constraint DB (unique karyawan_id+tanggal) di tabel absensi & jadwals
  dikonfirmasi sudah ada dari awal — pekerjaan fase ini murni menangani
  exception-nya di level aplikasi, bukan menambah constraint baru.

Test baru: KuotaCutiTidakCukupException saat approve + edge case pas
kuota pas-pasan (CutiTest), pending lain menghalangi pengajuan baru
(CutiControllerTest), race condition absen ganda tersimulasi lewat
model event Absensi::creating() yang menyisipkan row "dari request
lain" tepat sebelum insert asli (AbsensiControllerTest).

Full suite: 208 test passing (539 assertions).

## fase 21: audit interaksi lintas modul — Cuti/Dinas approved x Jadwal rotasi (item terakhir)

Cuti/Dinas x Jadwal:
- Ditemukan celah: sync sebelumnya (fase 20) cuma menyentuh Absensi,
  tidak pernah menyentuh Jadwal. Akibatnya karyawan rotasi yang lagi
  Cuti/Dinas approved tetap tampil dijadwalkan piket/reguler di
  Filament, walau Absensi sudah benar berstatus cuti/dinas. Root
  cause: GenerateJadwalRotasi generate Jadwal murni dari pola rotasi +
  HariLibur nasional, tanpa cek Cuti/Dinas approved sama sekali.
- Fix: Cuti::afterApprove() dan Dinas::afterApprove() sekarang juga
  updateOrCreate Jadwal (shift_id null, jenis cuti/dinas, sumber
  generate) untuk setiap tanggal dalam rentang — menimpa Jadwal apa
  pun yang sudah ada di tanggal itu, termasuk sumber manual, karena
  approval adalah fakta yang lebih valid daripada jadwal yang sudah
  diinput sebelumnya. Ini menutup celah dari kedua arah timing
  (generate-duluan-baru-cuti, atau cuti-duluan-baru-generate) —
  GenerateJadwalRotasi sendiri sengaja TIDAK diubah (lebih robust
  nutup di titik approve daripada di titik generate).
- Refactor sekalian: logika sync Absensi yang duplikat persis di
  Cuti::sinkronisasiAbsensi() dan Dinas::afterApprove() di-extract ke
  HasApprovalWorkflow::sinkronisasiJadwalDanAbsensi() (dipakai kedua
  model). Menutup item todo terpisah yang sebelumnya nunggu audit
  cross-module selesai dulu.
- Jadwal model: const JENIS_CUTI/JENIS_DINAS baru. Kolom `jenis` di DB
  tetap varchar bebas (bukan native ENUM) jadi tidak perlu migration.
- Filament JadwalForm: field jenis dapat opsi cuti/dinas, otomatis
  disabled kalau value-nya hasil sync (bukan manual) — mencegah admin
  asal ubah data yang sumbernya dari approval workflow.
- Filament JadwalsTable: badge warna & filter jenis mengenali opsi
  baru (cuti=info, dinas=success).

Full suite: 203 test passing (521 assertions).

## fase 20: audit interaksi lintas modul (Dinas/Cuti x Absensi, TukarJadwal x Cuti/Dinas + API)

Dinas x Absensi:
- Dinas::afterApprove() dan Cuti::sinkronisasiAbsensi() sekarang SELALU
  override status Absensi jadi dinas/cuti, tidak lagi skip kalau
  waktu_masuk sudah terisi. Semua kolom sesi fisik (waktu_masuk/pulang,
  foto, lat/long, menit_terlambat, melebihi_toleransi_bulanan,
  qr_instansi_id) dibersihkan (null/0/false sesuai constraint NOT NULL).
- AbsensiController::masuk() dapat guard baru: tolak absen fisik kalau
  hari itu sudah berstatus dinas atau cuti ("Anda tercatat X hari ini").

Izin/Lembur x Absensi:
- Dikonfirmasi: keputusan tidak sync Izin/Lembur ke Absensi tetap
  benar (kebijakan bisnis, beda per instansi). Ditambahkan test
  dokumentasi (IzinLemburAbsensiTest.php) mengunci behavior ini.

TukarJadwal x Cuti/Dinas + REST API baru:
- Redesain status TukarJadwal: menunggu_rekan -> menunggu_admin ->
  approved/rejected, dengan ditolak_rekan sebagai state akhir kalau
  rekan menolak. Migration ubah enum kolom status + tambah kolom
  direspon_oleh_rekan_id/direspon_rekan_at/catatan_penolakan_rekan.
- Model: method responRekan() untuk rekan tujuan approve/reject,
  scopePending()/isPending() di-override khusus TukarJadwal (pakai
  menunggu_admin, bukan pending dari trait HasApprovalWorkflow),
  helper statis karyawanCutiDinasApproved() dipindah dari Filament
  form ke model biar reusable oleh API.
- Validasi cuti/dinas approved di TukarJadwalForm (Filament) sekarang
  cek 4 kombinasi karyawan x tanggal (bukan cuma 1 sisi).
- REST API baru: POST /api/tukar-jadwal (ajukan, mode tukar & pindah),
  GET /api/tukar-jadwal (riwayat), GET /api/tukar-jadwal/menunggu-respon-saya,
  POST /api/tukar-jadwal/{id}/respon-rekan, DELETE /api/tukar-jadwal/{id}.

Full suite: 191 test passing (474 assertions).

## fase 19: REST API Cuti/Izin/Lembur/Dinas selesai (4/4)

- CutiController: ajukan (jumlah_hari dihitung server-side dari
  tanggal_mulai/tanggal_selesai, bukan dari input klien), riwayat
  (filter status), sisa kuota (GET /api/cuti/kuota, fallback ke
  default_kuota jenis cuti kalau belum ada row KuotaCuti untuk
  tahun itu), batalkan (cuma kalau pending). Validasi kuota
  dilakukan sebelum create — tolak di awal kalau jumlah_hari
  yang diajukan melebihi sisa kuota (bukan nyangkut pas approval).
  Validasi lampiran kondisional berdasar jenisCuti.perlu_lampiran.
  11 test PASS (17 assertions)
- IzinController: ajukan, riwayat (+filter status), batalkan
  (cuma kalau pending). Sengaja TIDAK sync ke Absensi (beda dari
  Cuti/Dinas — izin cuma partial per jam, bukan status harian
  penuh). 8 test PASS (15 assertions)
- LemburController: pola identik dengan Izin (ajukan/riwayat/
  batalkan, tanpa sync Absensi). LemburFactory.php dibuat dari
  nol (belum pernah ada). 8 test PASS (15 assertions)
- DinasController: pola sama dengan Cuti tapi tanpa bagian kuota
  (Dinas approve → sync Absensi.status='dinas', tapi tidak
  menyentuh kolom kuota apapun). 8 test PASS (14 assertions)
- Pola desain yang konsisten dipakai di semua 4 controller:
  scoped lewat $request->user()->{relasi}() (auto-terisolasi ke
  karyawan yang login, bukan query manual + cek karyawan_id),
  pembatalan cuma diizinkan selagi status masih pending (approve/
  reject yang sudah menyentuh Absensi/kuota harus lewat admin,
  bukan self-service), response format standar success/message/
  data konsisten dengan AbsensiController & NotifikasiController
  yang sudah ada duluan.
- Full suite: 166 test PASS (409 assertions) — naik dari 126 di
  fase 18 (+40 test dari 4 API baru). Tidak ada regresi ke test
  lama.
- Semua 4 endpoint dari "Prioritas 1" di todo.md selesai. Item
  yang masih terbuka dari fase ini: telisik lebih dalam soal
  field Karyawan.role vs HasApprovalWorkflow::approve() yang
  type-hint eksplisit ke model User (Filament admin) — bukan
  Karyawan, walau ada isAdmin() yang mirip. Belum ada jalur API
  approve dari sisi karyawan sekarang, tapi perlu dipastikan
  rencana ke depan tidak membuka celah karyawan ber-role admin
  ikut bisa approve pengajuannya sendiri/orang lain.
- Fokus berikutnya: Prioritas 2 di todo.md — evaluasi solidity
  & UX backend (reorganisasi navigationGroup Filament, audit
  interaksi lintas modul yang belum ditest, audit race condition
  kuota Cuti, review konsistensi response API, review UX admin
  panel).

## fase 18: guard server-side simetris tipe_jadwal + drop 2 item prioritas

- KaryawanShiftForm.karyawan_id sekarang punya rule server-side
  Rule::exists('karyawan','id')->where('tipe_jadwal', TIPE_UMUM),
  simetris dengan guard yang sudah ada di KaryawanPolaRotasiForm
  (TIPE_ROTASI) — sebelumnya cuma diproteksi modifyQueryUsing
  (UI-only, bisa dilewati manipulasi request langsung)
- KaryawanShiftResourceTest.php dibuat dari nol (belum pernah ada
  test untuk resource ini) — 5 test: list, create valid, validasi
  tanggal_berakhir < tanggal_berlaku, karyawan_id kosong, dan guard
  baru (menolak karyawan tipe rotasi)
- Full suite: 126 test PASS (327 assertions)
- Keputusan: 2 item dari daftar "Belum Dikerjakan" di-drop dari
  prioritas — konfirmasi 3 kasus dummy jadwal_hilang (Dedi/Siti/
  Rina) dan setup CI GitHub Actions. Dianggap kurang penting
  dibanding kerjaan lain saat ini.
- Fokus baru ditetapkan: REST API untuk Cuti/Izin/Lembur/Dinas
  (belum ada sama sekali — transaksi ini cuma bisa lewat admin
  panel Filament sekarang), dan evaluasi ulang solidity +
  user-friendliness backend secara keseluruhan sebelum lanjut
  nambah fitur baru.

## fase 17: regression test Shift + test command RekapHarian & GenerateJadwalBulanan

- ShiftTest: 3 regression test baru mengunci bahwa
  hitungMenitTerlambat()/tentukanStatus() anchor ke tanggal
  $waktuMasuk, bukan today() — guard supaya bug lama (selalu
  return 0 menit terlambat kalau today() beda tanggal dari
  absen) tidak kambuh. Termasuk kasus lintas tahun (31 Des ->
  5 Jan)
- RekapHarianTest (10 test): sudah-absen skip, libur mingguan
  (karyawan umum tanpa shift/di luar hari kerja), alpha untuk
  umum & rotasi, jadwal_hilang untuk rotasi tanpa Jadwal, libur
  nasional, qr_instansi_id assignment, karyawan tidak aktif
  dilewati
- GenerateJadwalBulananTest (7 test): generate reguler dari
  KaryawanShift, proteksi Jadwal manual, skip libur mingguan,
  skip bentrok Cuti approved, libur nasional digenerate
  eksplisit, --dry-run tidak persist, guard karyawan rotasi yang
  anomali masih punya KaryawanShift
- Full suite: 125 test PASS (321 assertions), commit & push

## fase 16: API test Sanctum lengkap (Auth, Absensi, Notifikasi)

- AuthControllerTest (8): login sukses, password salah, karyawan
  nonaktif ditolak, token lama dihapus saat login baru, logout
  invalidasi token, akses /me dengan & tanpa token
- AbsensiControllerTest (12): status, masuk() untuk karyawan umum
  (tepat waktu & terlambat + notifikasi AbsenTerlambat), validasi
  radius GPS (Haversine), validasi QR (salah/expired), sudah absen
  masuk hari ini, fallback shift rotasi lewat Jadwal harian (bukan
  KaryawanShift), pulang() sukses & validasi urutan
- NotifikasiControllerTest (9): list + filter belum_baca, isolasi
  antar karyawan (tidak bisa lihat/tandai/hapus punya orang lain),
  tandai satu/semua sudah dibaca, hapus, hitung badge belum_baca
- Fix kecil di sisi test: tabel Absensi ternyata singular absensi
  (bukan absensis) — konsisten dengan konvensi custom project
  (instansi, shift)
- Total suite: 108 test PASS (48 Unit + 60 Feature)

## fase 15: generator jadwal rotasi + Filament Resource + test lengkap

- Tabel baru: pola_rotasis (template pola per unit_kerja, kolom
  `langkah` json — urutan shift/libur, panjang siklus fleksibel
  per unit) dan karyawan_pola_rotasis (assignment + tanggal_mulai
  sebagai anchor siklus, mendukung staggered start antar karyawan)
- Tambah kolom `sumber` (generate/manual) ke jadwals supaya
  generator tidak menimpa entry yang sudah diedit manual admin
- Model KaryawanPolaRotasi::posisiSiklusPada() menghitung posisi
  di siklus dari tanggal_mulai — 7 unit test (wrap-around, lintas
  tahun, staggered antar karyawan)
- Command jadwal:generate-rotasi {bulan} {tahun} dengan opsi
  --unit dan --overwrite-generate, integrasi hari_liburs (flag
  berlaku_saat_libur_nasional untuk unit 24 jam seperti IGD/ICU)
  — 6 feature test
- Filament Resource PolaRotasi (form Repeater untuk `langkah`,
  grup Master Data) dan KaryawanPolaRotasi (grup Presensi, label
  "Shift Karyawan Rotasi" berpasangan dengan "Shift Karyawan
  Umum" biar jelas ini untuk 2 tipe_jadwal berbeda) — 9 feature
  test Filament Resource
- Fix kecil: kolom `sumber` sempat tidak ada di $fillable Jadwal
- Total suite: 79 test PASS (48 Unit + 31 Feature)

## fase 15 lanjutan: Filament Resource untuk pola rotasi

- Resource PolaRotasi: form dengan Repeater untuk kolom `langkah`
  (urutan shift/libur per posisi siklus), field instansi_id
  (sempat lupa di form awal -> fix NOT NULL constraint error)
- Resource KaryawanPolaRotasi: assignment karyawan rotasi ke pola
  + tanggal_mulai sebagai anchor siklus
- Rename label biar nggak bingung ke pengguna: "Jadwal Shift" ->
  "Shift Karyawan Umum", "Assignment Rotasi" -> "Shift Karyawan
  Rotasi" -- dua menu ini sengaja dibuat paralel/bersebelahan
  supaya jelas ini pasangan untuk 2 tipe_jadwal yang beda
- Helper text diperjelas di kedua form, saling menunjuk ke menu
  yang benar kalau admin pilih karyawan dengan tipe salah
- Belum dikerjakan: Feature test untuk kedua Filament Resource
  (menyusul, pola sama seperti TukarJadwalResourceTest/
  AbsensiResourceTest)

## fase 15: generator jadwal rotasi (pola_rotasis + karyawan_pola_rotasis)

- Tabel baru: pola_rotasis (template pola per unit_kerja, kolom `langkah`
  json berisi urutan shift/libur, panjang siklus fleksibel per unit) dan
  karyawan_pola_rotasis (assignment karyawan ke pola + tanggal_mulai
  sebagai anchor siklus, mendukung staggered start per karyawan)
- Tambah kolom `sumber` (generate/manual) ke tabel jadwals supaya
  generator tidak menimpa entry yang sudah diedit manual admin
- Model KaryawanPolaRotasi::posisiSiklusPada() menghitung posisi di
  siklus dari tanggal_mulai, dites eksplisit untuk kasus wrap-around,
  lintas tahun, dan staggered antar karyawan (7 unit test)
- Command jadwal:generate-rotasi {bulan} {tahun} generate Jadwal
  bulanan untuk karyawan tipe_jadwal=rotasi berdasarkan pola yang
  di-assign, dengan opsi --unit dan --overwrite-generate
- Integrasi hari_liburs: pola punya flag berlaku_saat_libur_nasional
  (unit 24 jam seperti IGD/ICU tetap masuk saat libur nasional,
  unit lain di-override jadi libur)
- 6 feature test untuk command generator, semua pass
- Fix kecil: kolom `sumber` sempat tidak ada di $fillable Jadwal,
  ditambahkan

## fase 14 lanjutan: Feature test Filament Resource + fix bug hitungMenitTerlambat()

- TukarJadwalResourceTest (9 test): mode tukar & pindah lewat form, validasi rebutan jadwal pending, konflik tanggal, bentrok cuti/dinas
- AbsensiResourceTest (5 test): list, create manual, preview status, akumulasi bulanan (verifikasi via model, bukan lewat form karena menit_terlambat aktual dihitung di AbsensiController::masuk(), bukan di form Filament admin)
- **KETEMU BUG:** `Shift::hitungMenitTerlambat()` selalu return 0, apapun waktu_masuk-nya. Root cause GANDA:
  1. `jam_masuk` di-cast `'datetime:H:i'` di model → `$this->jam_masuk` SELALU objek Carbon, bukan string, meski format tampilannya dibatasi H:i
  2. Objek Carbon itu di-pass langsung ke `setTimeFromTimeString()` yang expect string `"H:i:s"` → Carbon ke-convert otomatis ke string lewat `__toString()` jadi `"Y-m-d H:i:s"` (tanggal SEKARANG + jam shift), bukan format time yang benar → parsing gagal silent, selisih selalu ke-hitung 0
  - Kenapa lolos di 41 test awal: kebetulan tanggal hardcode di test (2026-07-17) waktu itu = tanggal server saat test ditulis, jadi perilaku salahnya "kebetulan" konsisten dengan ekspektasi test
  - **FIX:** tambah `->format('H:i:s')` saat ambil `$this->jam_masuk`, DAN anchor `$jamMasukShift` ke `$waktuMasuk->copy()` (bukan `today()`) supaya benar juga untuk tanggal yang berbeda dari hari ini
  - **DAMPAK:** `AbsensiController::masuk()` TIDAK terpengaruh secara visible (bug ini kebetulan juga bikin hasil 0 menit terlambat, match kalau selalu dipanggil real-time) — tapi kolom `menit_terlambat` & `melebihi_toleransi_bulanan` di SEMUA data yang sudah tersimpan berpotensi salah. PERLU AUDIT data production (lihat Known Gap di PROJECT_CONTEXT.md)
  - Tervalidasi via tinker: `hitungMenitTerlambat()` sekarang return 15 (sebelumnya 0) untuk kasus masuk 07:45 dengan jam_masuk 07:30
- Total: 57 test (41 Unit + 16 Feature — 9 TukarJadwal + 5 Absensi + 2 Example bawaan Laravel), semua PASS
- Commit & push: `c414e07` ke main (khoirul-muallif/absen)
- Belum dikerjakan: audit data Absensi production existing (menit_terlambat mungkin salah di semua row lama), regression test khusus tanggal-berbeda-dari-run-date di ShiftTest, API test (Sanctum), test RekapHarian command, test GenerateJadwalBulanan command

## fase 14: setup testing - Pest v4 + unit test business logic kritis

- Install pestphp/pest v4.7.5, pest-plugin-laravel, pest-plugin-livewire
- phpunit.xml pakai MySQL testing terpisah (absensi_app_test, port 3308, database SAMA mesin dengan absensi_app tapi database berbeda) — bukan SQLite in-memory, karena project pakai fitur MySQL-specific (JSON column shift.hari_kerja)
- tests/Pest.php: RefreshDatabase aktif untuk folder Feature & Unit, helper actingAsAdmin()/actingAsKaryawan()
- HasFactory ditambahkan ke seluruh 15 model (fase 14a, commit terpisah)
- Factory: Instansi, Shift, Karyawan, QrInstansi, KaryawanShift, Jadwal, TukarJadwal, Absensi, JenisCuti, Izin, KuotaCuti, Cuti, Dinas
- ShiftTest (17 test): dokumentasikan temuan penting dari source code — tentukanStatus() TIDAK mempertimbangkan toleransi_menit sama sekali, status harian selalu 'terlambat' begitu lewat 0 menit dari jam masuk. toleransi_menit HANYA dipakai di sudahMelebihiToleransiBulanan() untuk KPI bulanan (mode akumulasi_bulanan)
- TukarJadwalTest (8 test): mode tukar & pindah, race condition kepemilikan jadwal (sisi pengaju maupun tujuan), unique constraint violation saat swap
- HasApprovalWorkflowTest (7 test): pakai model Izin sebagai basis (paling sederhana, tanpa afterApprove() custom) — approve/reject, scope pending/approved/rejected, relasi approver()
- CutiTest (6 test) & DinasTest (3 test): cover afterApprove() — sinkronisasi Absensi untuk SETIAP tanggal dalam rentang (bukan cuma tanggal pertama), skip kalau Absensi sudah ada waktu_masuk asli, TETAP menimpa Absensi existing yang belum ada waktu_masuk, potong kuota KuotaCuti sesuai jenis_cuti.potong_kuota
- Total: 41 test, semua PASS
- Catatan encoding penting: Set-Content -Encoding UTF8 di Windows PowerShell 5.1 menyisipkan BOM yang bikin fatal error "namespace declaration statement harus jadi statement pertama". File .php baru via PowerShell wajib pakai [System.IO.File]::WriteAllText() dengan System.Text.UTF8Encoding($false), atau lebih simpel bikin file langsung lewat VS Code (klik kanan folder → New File)
- Belum dikerjakan: Feature test Filament Resource (livewire testing helpers, built-in di filament/filament v4 — TIDAK perlu install package filament/testing terpisah, itu tidak eksis), API test (Sanctum), test RekapHarian command, test GenerateJadwalBulanan command

## fase 13: tipe_jadwal eksplisit di Karyawan (umum vs rotasi)

Solidkan backend sebelum jumlah karyawan bertambah banyak.

- Migration: kolom karyawan.tipe_jadwal enum(umum/rotasi), default umum, + backfill sekali-jalan dari data KaryawanShift existing (terverifikasi: Budi & Khoirul → umum, Dedi/Siti/Rina → rotasi, sesuai pola seeder)
- Model Karyawan: TIPE_UMUM/TIPE_ROTASI const, isRotasi()/isUmum()
- **KETEMU BUG LATEN:** RekapHarian sebelumnya fallback ke cek KaryawanShift kalau gak ada Jadwal eksplisit — untuk karyawan rotasi yang emang gak pernah punya KaryawanShift, ini bikin "lupa dibuatkan jadwal" didiamkan sebagai libur_mingguan (silent, gak ketahuan). Sekarang RekapHarian branch eksplisit per tipe_jadwal:
  - rotasi: WAJIB ada Jadwal eksplisit, TIDAK ada fallback KaryawanShift. Kalau gak ketemu → stat baru "jadwal_hilang", di-warn ke console, TIDAK dibikin Absensi row (bukan alpha, bukan libur — anomali, perlu dicek manual)
  - umum: logic lama tetap (Jadwal override / fallback KaryawanShift)
- KaryawanShiftForm: Select karyawan_id difilter cuma tipe_jadwal=umum (karyawan rotasi gak akan muncul di dropdown assignment shift periode)
- KaryawanForm: section baru "Tipe Penjadwalan", helper text jelasin konsekuensi tiap tipe
- Command baru: karyawan:cek-tipe-jadwal — deteksi 2 kasus: (a) tipe rotasi tapi punya KaryawanShift (harusnya gak ada), (b) tipe umum tapi gak punya KaryawanShift aktif hari ini
- GenerateJadwalBulanan (fase 12): tambah defensive skip kalau ada karyawan rotasi yang somehow lolos punya KaryawanShift
- Keputusan desain: TIDAK infer tipe dari unit_kerja/jabatan (free-text, rawan typo, mencampur konsep organisasi dgn mekanisme penjadwalan) — pakai field eksplisit sebagai source of truth
- Teruji: karyawan:cek-tipe-jadwal bersih (0 masalah) pasca migrate; absensi:rekap-harian --tanggal=2026-07-15 berhasil flag 3 karyawan rotasi sbg "jadwal_hilang" (Dedi/Siti/Rina) — kemungkinan wajar krn data dummy seeder cuma cover rotasi nonstop 15 hari dari awal periode, 15 Jul kemungkinan di luar rentang itu (belum dikonfirmasi final, cek Jadwal::where('karyawan_id', X)->pluck('tanggal') buat pastikan rentang seeder)

## fase 12: generator Jadwal bulanan otomatis dari KaryawanShift

- Command jadwal:generate-bulanan {--bulan=} {--tahun=} {--dry-run}
- Generate Jadwal reguler dari KaryawanShift (assignment periode), cuma untuk karyawan tipe umum (fase 13) — karyawan rotasi gak disentuh, tetap manual per hari di tabel jadwals
- Skip hari yang bukan hari_kerja shift (libur mingguan wajar, gak bikin row) — konsisten sama fallback logic RekapHarian
- Skip tanggal dengan Cuti/Dinas approved — konsisten sama validasi manual di JadwalForm
- Hari libur nasional (HariLibur) di-generate eksplisit jenis='libur' (shift_id null) supaya tabel jadwal lengkap keliatan
- Idempotent: skip kalau Jadwal udah ada di tanggal tsb (manual override/tukar jadwal gak ketimpa)
- Tervalidasi dry-run bulan Juli 2026: 26 reguler, 14 libur mingguan skip, 22 sudah-ada skip — total 62 = 2 karyawan x 31 hari, cocok
- Catatan: assignment KaryawanShift di seeder dibatasi per bulan (tanggal_berakhir diisi) — generator butuh assignment yang masih cover periode target, extend manual tanggal_berakhir kalau perlu (keputusan sengaja: seeder TIDAK diubah jadi open-ended, per user)
- Belum dijadwalkan ke scheduler otomatis, dijalankan manual dulu sampai logic-nya kepercaya lewat beberapa bulan pemakaian nyata

## fase 11: fix TukarJadwal, filter & sort tanggal di Jadwal

- TukarJadwal: snapshot karyawan_tujuan_id, tanggal_tujuan, shift_asal_id, shift_tujuan_id saat creating() — dulu cuma ada snapshot sisi pengaju
- approveAndSwap(): validasi ulang kepemilikan jadwal sebelum eksekusi swap, cegah race condition (jadwal tujuan berubah kepemilikan sejak pengajuan dibuat)
- Form: validasi jadwal yang dipilih tidak sedang dipakai pengajuan pending lain (cegah 2 pengajuan rebutan jadwal yang sama)
- Form: dropdown jadwal difilter per-karyawan (pilih karyawan dulu, baru muncul jadwalnya) — sebelumnya semua jadwal semua karyawan nyampur jadi satu list
- Table: kolom shift asal & tujuan ditambahkan (sebelumnya cuma tanggal, ambigu kalau karyawan sama punya beberapa shift beda hari)
- Jadwal: default sort tanggal asc (dulu implicit desc, data terbaru ke depan nutupin data yang lebih lampau), tambah filter rentang tanggal (dari-sampai)
- Ditemukan & didokumentasikan: keterbatasan tukar-beda-tanggal untuk karyawan yang kerja nonstop tanpa hari libur
- TukarJadwal sekarang: jadwal_id, karyawan_pengaju_id, tanggal_asal, shift_asal_id, jadwal_tujuan_id (nullable), karyawan_tujuan_id (nullable), tanggal_tujuan (nullable), shift_tujuan_id (nullable), tanggal_baru (nullable, mode pindah), alasan, + kolom approval standar

## fase 10: pisah DatabaseSeeder, sinkronisasi Cuti/Dinas ke Absensi

- DatabaseSeeder jadi orchestrator, seeder dipecah per domain
- KaryawanSeeder: 2 karyawan shift umum (Budi Santoso, Khoirul Alif, Senin-Jumat) + 3 karyawan shift rotasi (Dedi Kurniawan, Siti Aminah, Rina Wulandari — rotasi pagi/siang/malam harian, kerja nonstop 15 hari tanpa libur di data dummy)
- ShiftSeeder: 4 shift (umum, pagi, siang, malam) dengan hari_kerja & mode_toleransi
- HariLiburSeeder: contoh 22 & 30 Juli — baru isi tabel, belum ada integrasi ke Jadwal/Absensi saat itu
- Fix afterApprove() Cuti/Dinas: skip sinkronisasi kalau Absensi sudah ada waktu_masuk asli
- BackfillAbsensiDariCutiDinas command untuk data lama
- Terverifikasi: prediksi akumulasi toleransi, sinkronisasi cuti→absensi, validasi bentrok jadwal

## fase 9.1: merapikan menu

## fase 9: mode toleransi akumulasi bulanan, pisah status harian vs pelanggaran KPI

- Shift: tambah mode_toleransi (harian/akumulasi_bulanan), hari_kerja (pola hari kerja)
- Absensi: tambah menit_terlambat & melebihi_toleransi_bulanan
- Shift::tentukanStatus() selalu berdasar keterlambatan hari itu (awareness karyawan)
- Shift::sudahMelebihiToleransiBulanan() terpisah, cuma buat KPI/admin
- AbsensiController::masuk() simpan menit_terlambat & cek akumulasi bulanan
- Filament: CreateAbsensi hook auto-hitung status & toleransi, preview real-time di form
- ShiftForm/Table: field mode_toleransi & hari_kerja (CheckboxList)
- Model HariLibur (libur nasional/instansi)

## fase 8: model HariLibur, fix duplikat field di JadwalForm

- Tambah model, migration, resource HariLibur (libur nasional/instansi, per tanggal, unique per instansi)
- JadwalForm: hapus field shift_id & jenis yang ke-duplicate, tambah opsi jenis "libur"
- shift_id di form otomatis hidden & non-required saat jenis dipilih "libur"

## fase 7: Filament Resource untuk cuti, izin, lembur, dinas, jadwal, tukar jadwal

- 8 resource: JenisCuti, KuotaCuti, Cuti, Izin, Lembur, Dinas, Jadwal, TukarJadwal
- Form/table/infolist dirapihin: Select pakai relationship nama (bukan ID), field approval (status/approved_by/approved_at) di-hide dari form manual
- Action Setujui/Tolak pakai trait HasApprovalWorkflow, approver = User (Filament admin)
- Jadwal: validasi unique per karyawan+tanggal
- TukarJadwal: approveAndSwap() dengan teknik parkir tanggal sementara buat hindari race condition unique constraint saat swap karyawan_id
- KuotaCuti: auto-fill kuota dari default_kuota JenisCuti, kolom sisa dengan badge warna

## fase 6: model & migration cuti/izin/lembur/dinas/jadwal/tukar jadwal

- Trait HasApprovalWorkflow (status pending/approved/rejected)
- Model: JenisCuti, KuotaCuti, Cuti, Izin, Lembur, Dinas, Jadwal, TukarJadwal
- Jadwal harian (jadwals) dipisah dari shift assignment periode (karyawan_shift)
- approved_by mengarah ke users (admin Filament), bukan karyawan

## fase 5.1: tambah CORS untuk API

## fase 5: scheduler - pengingat absen masuk/pulang, rekap harian alpha

- Command PengingatBelumAbsen & PengingatBelumAbsenPulang: cek karyawan yang belum absen sesuai jam shift, kirim notifikasi
- Command RekapHarian: tandai alpha otomatis untuk karyawan yang sama sekali tidak absen di hari itu — catatan saat itu: belum cek HariLibur (sudah dibenerin, lihat Known Gap di PROJECT_CONTEXT.md)
- Scheduler terdaftar tiap 30 menit (pengingat) & harian jam 23:59 (rekap)
- Teruji manual via artisan command + schedule:list

## fase 4: dashboard filament

- 4 widget: StatsOverview (card statistik), GrafikKehadiran (line chart 30 hari), RekapBulanIni (donut chart rekap status), AbsensiHariIni (tabel)
- Fix kompatibilitas Filament v4: $heading non-static di ChartWidget, tapi tetap static di TableWidget (inkonsistensi API Filament v4)
- Branding admin panel: primary color teal #1D9E75

## fase 3: API lengkap - absensi, notifikasi, logout, riwayat

- NotifikasiController: list, jumlah belum baca, tandai baca, hapus
- Notification class: AbsenTerlambat (auto-trigger saat absen masuk terlambat), BelumAbsen (untuk scheduler)
- Tabel notifications (Laravel notifiable)
- Teruji: notifikasi otomatis masuk saat status absen = terlambat

## fase 3: API absensi selesai - login, masuk, pulang, riwayat, rekap

- AuthController: login, logout, me
- AbsensiController: status, masuk (validasi GPS + QR + foto), pulang, riwayat, rekap bulanan
- Validasi radius GPS pakai Haversine, validasi QR & shift aktif
- Teruji lengkap via Postman: semua endpoint 200 OK

## fase 3: persiapan API

- Install Laravel Sanctum untuk auth token karyawan
- Tambah guard 'karyawan' di config/auth.php (provider terpisah dari admin)
- Uncomment HasApiTokens di model Karyawan

## fase 2: penyesuaian table dan form

- Rapikan semua form & table resource: Select relasi tampil nama (bukan ID)
- Instansi: form 3 section (info, lokasi GPS, status), filter status aktif
- Karyawan: password di-hash saat simpan, FileUpload foto profil/wajah, badge status pegawai & role
- Shift: TimePicker tanpa detik, filter by instansi
- QrInstansi: kode_qr auto-generate saat create
- Absensi: form 3 section (identitas, data masuk, data pulang - collapsed), FileUpload foto, badge status berwarna

## fase 2: resource utama absensi steril / no edit

- Generate 6 Filament Resource dari model (Instansi, QrInstansi, Karyawan, Shift, KaryawanShift, Absensi) via --generate
- Masih bentuk mentah bawaan Filament (select tampil ID, belum ada section)

## fase 1: model + migrate

- Setup 6 tabel inti: instansi, qr_instansi, karyawan, shift, karyawan_shift, absensi
- Urutan migration dijaga manual (bukan auto-generate Laravel) supaya FK aman: instansi → qr_instansi → karyawan → shift → karyawan_shift → absensi
- Model Karyawan extend Authenticatable + HasApiTokens (Sanctum) untuk auth API
- Fitur bawaan model: Instansi::dalamRadius(), QrInstansi::isValid(), Shift::tentukanStatus(), Absensi::durasiMenit()/menitTerlambat()
