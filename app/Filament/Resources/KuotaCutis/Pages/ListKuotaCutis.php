<?php

namespace App\Filament\Resources\KuotaCutis\Pages;

use App\Filament\Resources\KuotaCutis\KuotaCutiResource;
use App\Support\HasilPemberianKuota;
use App\Support\PemberiKuotaCuti;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\HtmlString;

class ListKuotaCutis extends ListRecords
{
    protected static string $resource = KuotaCutiResource::class;

    protected function getHeaderActions(): array
    {
        return [
            $this->actionBeriKuota(),
            CreateAction::make(),
        ];
    }

    /**
     * Ditaruh DI SINI, bukan di halaman Generate Jadwal: admin yang
     * menekannya langsung melihat baris-baris yang terbentuk beserta
     * semesternya, di tabel yang sama. Kalau di halaman terpisah, dia harus
     * pindah menu untuk memastikan hasilnya.
     */
    protected function actionBeriKuota(): Action
    {
        return Action::make('beriKuota')
            ->label('Berikan Kuota Otomatis')
            ->icon('heroicon-o-sparkles')
            ->color('primary')
            ->modalHeading('Berikan kuota cuti berbasis masa kerja')
            ->modalDescription('Kuota dihitung dari tanggal bergabung tiap karyawan: berhak setelah satu tahun, lalu bertambah satu hari per bulan yang dilalui. Baris yang sudah ada TIDAK ditimpa — kuota yang pernah Anda ubah manual tetap utuh.')
            ->modalSubmitActionLabel('Berikan kuota')
            ->schema([
                TextInput::make('tahun')
                    ->label('Tahun')
                    ->numeric()
                    ->default(now()->year)
                    ->minValue(2020)
                    ->maxValue(2100)
                    ->required(),

                Select::make('semester')
                    ->label('Periode')
                    ->options([
                        '' => 'Kedua semester',
                        1 => 'Semester 1 saja',
                        2 => 'Semester 2 saja',
                    ])
                    ->default('')
                    ->native(false)
                    ->helperText('Hanya berpengaruh untuk jenis cuti yang kuotanya per semester.'),
            ])
            ->action(function (array $data) {
                $hasil = PemberiKuotaCuti::untuk(
                    (int) $data['tahun'],
                    $data['semester'] !== '' && $data['semester'] !== null ? (int) $data['semester'] : null,
                );

                $this->beritahuHasil((int) $data['tahun'], $hasil);
            });
    }

    private function beritahuHasil(int $tahun, HasilPemberianKuota $hasil): void
    {
        $baris = [
            e("Baris kuota dibuat: {$hasil->dibuat} ({$hasil->totalHari} hari)"),
            e("Dilewati, sudah ada: {$hasil->sudahAda}"),
            e("Dilewati, belum berhak: {$hasil->belumBerhak}"),
        ];

        if ($hasil->tanpaTanggalBergabung !== []) {
            $nama = collect($hasil->tanpaTanggalBergabung)
                ->map(fn ($karyawan) => '• ' . e($karyawan->nama))
                ->implode('<br>');

            $baris[] = '<br><strong>Dilewati — tidak punya tanggal bergabung, masa kerjanya tidak bisa dihitung:</strong><br>'
                . $nama
                . '<br>Lengkapi tanggal bergabungnya di menu Karyawan, lalu jalankan lagi.';
        }

        Notification::make()
            ->title($hasil->dibuat > 0
                ? "{$hasil->dibuat} baris kuota dibuat untuk {$tahun}"
                : "Tidak ada baris kuota baru untuk {$tahun}")
            ->body(new HtmlString(implode('<br>', $baris)))
            ->color($hasil->adaAnomali() ? 'warning' : 'success')
            ->persistent()
            ->send();
    }
}
