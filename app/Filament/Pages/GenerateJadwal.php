<?php

namespace App\Filament\Pages;

use App\Models\PolaRotasi;
use BackedEnum;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use App\Support\HasilGenerateJadwal;
use App\Support\PembuatJadwalBulanan;
use App\Support\PembuatJadwalRotasi;
use Illuminate\Support\HtmlString;
use UnitEnum;

class GenerateJadwal extends Page implements HasForms, HasActions
{
    use InteractsWithForms;
    use InteractsWithActions;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;
    protected static string|UnitEnum|null $navigationGroup = 'Presensi';
    protected static ?string $title = 'Generate Jadwal';
    protected string $view = 'filament.pages.generate-jadwal';

    public ?array $dataBulanan = [];
    public ?array $dataRotasi = [];

    public function mount(): void
    {
        $bulanDepan = now()->addMonthNoOverflow();

        $this->formBulanan->fill([
            'bulan' => $bulanDepan->month,
            'tahun' => $bulanDepan->year,
        ]);

        $this->formRotasi->fill([
            'bulan' => $bulanDepan->month,
            'tahun' => $bulanDepan->year,
            'unit' => null,
        ]);
    }

    protected function getForms(): array
    {
        return ['formBulanan', 'formRotasi'];
    }

    public function formBulanan(Schema $schema): Schema
    {
        return $schema
            ->components(self::komponenBulanTahun())
            ->statePath('dataBulanan');
    }

    public function formRotasi(Schema $schema): Schema
    {
        return $schema
            ->components([
                ...self::komponenBulanTahun(),
                Select::make('unit')
                    ->label('Unit Kerja')
                    ->placeholder('Semua unit')
                    ->options(fn () => PolaRotasi::query()
                        ->distinct()
                        ->orderBy('unit_kerja')
                        ->pluck('unit_kerja', 'unit_kerja')),
            ])
            ->statePath('dataRotasi');
    }

    protected static function komponenBulanTahun(): array
    {
        return [
            Select::make('bulan')
                ->label('Bulan')
                ->options(collect(range(1, 12))
                    ->mapWithKeys(fn (int $b) => [$b => Carbon::create(2000, $b, 1)->translatedFormat('F')]))
                ->native(false)
                ->required(),
            TextInput::make('tahun')
                ->label('Tahun')
                ->numeric()
                ->minValue(2024)
                ->maxValue(2100)
                ->required(),
        ];
    }

    public function generateBulananAction(): Action
    {
        return Action::make('generateBulanan')
            ->label('Buat Jadwal Karyawan Umum')
            ->color('primary')
            ->icon(Heroicon::OutlinedCalendarDays)
            ->requiresConfirmation()
            ->modalHeading('Buat jadwal karyawan umum?')
            ->modalDescription('Jadwal yang sudah ada (manual maupun hasil pembuatan sebelumnya) di bulan ini tidak akan diubah — hanya tanggal yang belum punya jadwal yang akan diisi.')
            ->action(function () {
                $state = $this->formBulanan->getState();
                $bulan = Carbon::create($state['tahun'], $state['bulan'], 1);

                $hasil = PembuatJadwalBulanan::untuk($bulan);

                $this->notifikasiHasil($bulan, 'karyawan umum', $hasil, [
                    'Jadwal reguler dibuat' => $hasil->get('dibuat_reguler'),
                    'Libur mingguan dibuat' => $hasil->get('dibuat_libur_mingguan'),
                    'Libur nasional dibuat' => $hasil->get('dibuat_libur_nasional'),
                    'Dilewati (sudah ada jadwal)' => $hasil->get('skip_sudah_ada'),
                    'Dilewati (cuti/dinas disetujui)' => $hasil->get('skip_cuti_dinas'),
                ]);
            });
    }

    public function generateRotasiAction(): Action
    {
        return Action::make('generateRotasi')
            ->label('Buat Jadwal Rotasi')
            ->color('primary')
            ->icon(Heroicon::OutlinedCalendarDays)
            ->requiresConfirmation()
            ->modalHeading('Buat jadwal rotasi?')
            ->modalDescription('Jadwal yang sudah ada (manual maupun hasil pembuatan sebelumnya) di bulan ini tidak akan diubah — hanya tanggal yang belum punya jadwal yang akan diisi.')
            ->action(function () {
                $state = $this->formRotasi->getState();
                $bulan = Carbon::create($state['tahun'], $state['bulan'], 1);

                $hasil = PembuatJadwalRotasi::untuk($bulan, $state['unit'] ?: null);

                $unitLabel = $state['unit'] ? " untuk unit {$state['unit']}" : '';

                if ($hasil->tidakAdaAssignment) {
                    Notification::make()
                        ->title('Tidak ada jadwal yang bisa dibuat')
                        ->body('Belum ada karyawan rotasi yang punya pola rotasi aktif di bulan itu'
                            . ($state['unit'] ? " untuk unit {$state['unit']}" : '')
                            . '. Pasang polanya dulu lewat menu Pola Rotasi Karyawan.')
                        ->warning()
                        ->send();

                    return;
                }

                $this->notifikasiHasil($bulan, "rotasi{$unitLabel}", $hasil, [
                    'Jadwal dibuat' => $hasil->get('dibuat'),
                    'Jadwal diperbarui' => $hasil->get('diperbarui'),
                    'Dilewati (sudah punya jadwal)' => $hasil->get('dilewati'),
                ]);
            });
    }

    /**
     * Kalimat untuk admin dirakit DI SINI dari angka, bukan dari
     * Artisan::output(). Sebelum 30 Nov 2026 panel menampilkan output CLI
     * mentah, jadi teks terminal dan teks admin terpaksa jadi satu benda —
     * dan baris barunya hilang di body notifikasi, sehingga lima kalimat
     * statistik menyambung jadi satu paragraf.
     *
     * @param array<string, int> $angka Label yang dibaca admin => nilainya.
     */
    private function notifikasiHasil(Carbon $bulan, string $label, HasilGenerateJadwal $hasil, array $angka): void
    {
        $namaBulan = $bulan->translatedFormat('F Y');

        $baris = collect($angka)
            ->map(fn (int $nilai, string $teks) => e("{$teks}: {$nilai}"))
            ->implode('<br>');

        if ($hasil->adaAnomali()) {
            $baris .= '<br><br>' . $this->teksAnomali($hasil);
        }

        $notifikasi = Notification::make()
            ->title($hasil->adaPerubahan()
                ? "Jadwal {$label} untuk {$namaBulan} selesai diproses"
                : "Tidak ada jadwal {$label} baru untuk {$namaBulan}")
            ->body(new HtmlString($baris))
            ->color($hasil->adaAnomali() ? 'warning' : 'success');

        // Persistent HANYA kalau ada anomali: daftar nama yang bisa
        // ditindaklanjuti perlu waktu dibaca, sedangkan notifikasi berisi
        // angka saja tidak — dan dua notifikasi persistent menumpuk
        // menutupi sebagian form (terlihat di panel 30 Nov).
        if ($hasil->adaAnomali()) {
            $notifikasi->persistent();
        }

        $notifikasi->send();
    }

    /**
     * Anomali ditampilkan sebagai daftar NAMA, bukan satu baris peringatan
     * yang hilang di tengah paragraf — supaya admin tahu persis siapa yang
     * harus dibereskan.
     */
    private function teksAnomali(HasilGenerateJadwal $hasil): string
    {
        $bagian = [];

        if ($hasil->karyawanRotasiSalahAssign !== []) {
            $nama = collect($hasil->karyawanRotasiSalahAssign)
                ->map(fn ($karyawan) => '• ' . e($karyawan->nama))
                ->implode('<br>');

            $bagian[] = '<strong>Dilewati — bertipe rotasi tapi masih punya penugasan shift periode:</strong><br>'
                . $nama
                . '<br>Lepas penugasannya di menu Shift Karyawan Umum, atau ubah tipe jadwalnya.';
        }

        if ($hasil->assignmentRusak !== []) {
            $jumlah = count($hasil->assignmentRusak);
            $bagian[] = "<strong>Dilewati — {$jumlah} penugasan shift tidak punya shift (data rusak).</strong>"
                . '<br>Periksa menu Shift Karyawan Umum, atau hubungi admin sistem.';
        }

        return implode('<br><br>', $bagian);
    }
}
