<?php

namespace App\Support;

use App\Models\Karyawan;

class HasilPemberianKuota
{
    public int $dibuat = 0;
    public int $sudahAda = 0;
    public int $belumBerhak = 0;
    public int $totalHari = 0;

    /** @var array<int, Karyawan> tanggal_bergabung kosong — tidak bisa dihitung. */
    public array $tanpaTanggalBergabung = [];

    public function adaAnomali(): bool
    {
        return $this->tanpaTanggalBergabung !== [];
    }
}
