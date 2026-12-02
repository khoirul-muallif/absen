<?php

namespace App\Support;

use App\Models\Karyawan;

class HasilTerapkanHariLibur
{
    public int $diubah = 0;

    /** Sudah berjenis libur sebelum ini — tidak ada yang perlu diubah. */
    public int $sudahLibur = 0;

    /** @var array<int, Karyawan> Baris manual: hasil TukarJadwal atau input admin. */
    public array $dilewatiManual = [];

    /** @var array<int, Karyawan> Polanya berlaku saat libur nasional — mereka memang masuk. */
    public array $dilewatiTetapMasuk = [];

    /**
     * @var array<int, Karyawan> Cuti/dinas yang sudah disetujui. Menimpanya
     * membatalkan sinkronisasi Cuti::afterApprove() sementara
     * KuotaCuti.terpakai sudah terlanjur dipotong — cutinya hilang dari
     * jadwal tapi kuotanya tetap habis.
     */
    public array $dilewatiCutiDinas = [];

    public function adaYangDilewati(): bool
    {
        return $this->dilewatiManual !== []
            || $this->dilewatiTetapMasuk !== []
            || $this->dilewatiCutiDinas !== [];
    }
}
