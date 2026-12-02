<?php

namespace App\Filament\Resources\HariLiburs\Tables;

use Filament\Actions\ActionGroup;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use App\Support\TerapkanHariLibur;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Support\HtmlString;

class HariLibursTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('tanggal')
                    ->date('d M Y')
                    ->sortable(),
                TextColumn::make('nama')
                    ->searchable()
                    ->weight('medium'),
                TextColumn::make('keterangan')
                    ->limit(40)
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),
                IconColumn::make('is_cuti_bersama')
                    ->label('Cuti bersama')
                    ->boolean()
                    ->tooltip('Cuti bersama TIDAK meliburkan — karyawan tetap masuk, yang ingin libur mengajukan cuti biasa. Generator jadwal dan rekap harian melewatinya (scope meliburkan()).'),
                TextColumn::make('perlu_diterapkan')
                    ->label('Jadwal')
                    ->badge()
                    // Dihitung lewat TerapkanHariLibur yang sama dengan
                    // tombolnya, BUKAN query agregat sendiri. Agregat
                    // berarti menyalin empat aturan penyaringan ke SQL,
                    // dan begitu aturannya berubah di satu tempat kolom
                    // ini diam-diam berbohong — duplikasi yang sama
                    // dengan yang dicatat runbook soal backfill KuotaCuti.
                    //
                    // Harganya dua query per baris. Dibatasi ke tanggal
                    // yang belum lewat: hari libur lampau tidak bisa
                    // ditindaklanjuti lagi, jadi tidak perlu dihitung.
                    ->state(function ($record): ?string {
                        if ($record->is_cuti_bersama || $record->tanggal->isPast()) {
                            return null;
                        }

                        $jumlah = TerapkanHariLibur::untuk($record, dryRun: true)->diubah;

                        return $jumlah > 0 ? "{$jumlah} perlu diterapkan" : 'Sudah diterapkan';
                    })
                    ->color(fn (?string $state): string => $state === 'Sudah diterapkan' ? 'success' : 'warning')
                    ->placeholder('—')
                    ->tooltip(fn ($record): ?string => $record->is_cuti_bersama
                        ? 'Cuti bersama tidak meliburkan, jadi tidak ada yang perlu diterapkan.'
                        : ($record->tanggal->isPast() ? 'Tanggal sudah lewat.' : null)),
                TextColumn::make('instansi.nama')
                    ->label('Instansi')
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('tanggal')
            ->filters([
                SelectFilter::make('instansi_id')
                    ->label('Instansi')
                    ->relationship('instansi', 'nama')
                    ->searchable()
                    ->preload(),

                TernaryFilter::make('is_cuti_bersama')
                    ->label('Cuti bersama'),

                // Tabel ini bertambah tiap tahun dan default sort-nya tanggal
                // menaik, jadi libur lama menumpuk di atas. Tanpa filter
                // periode, admin harus scroll untuk sampai ke tahun berjalan.
                Filter::make('rentang_tanggal')
                    ->schema([
                        DatePicker::make('dari')->label('Dari tanggal'),
                        DatePicker::make('sampai')->label('Sampai tanggal'),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['dari'] ?? null, fn (Builder $q, $tanggal): Builder => $q->whereDate('tanggal', '>=', $tanggal))
                        ->when($data['sampai'] ?? null, fn (Builder $q, $tanggal): Builder => $q->whereDate('tanggal', '<=', $tanggal)))
                    ->indicateUsing(function (array $data): array {
                        $indikator = [];

                        if ($data['dari'] ?? null) {
                            $indikator[] = 'Dari: '.\Carbon\Carbon::parse($data['dari'])->format('d M Y');
                        }

                        if ($data['sampai'] ?? null) {
                            $indikator[] = 'Sampai: '.\Carbon\Carbon::parse($data['sampai'])->format('d M Y');
                        }

                        return $indikator;
                    }),
            ])
            ->recordActions([
                ActionGroup::make([
                    ViewAction::make(),
                    EditAction::make(),
                    Action::make('terapkanKeJadwal')
                        ->label('Terapkan ke Jadwal')
                        ->icon('heroicon-o-arrow-path-rounded-square')
                        ->color('warning')
                        // Cuti bersama tidak meliburkan, jadi tidak ada yang
                        // perlu diterapkan.
                        ->visible(fn ($record): bool => ! $record->is_cuti_bersama)
                        ->requiresConfirmation()
                        ->modalHeading('Terapkan hari libur ini ke jadwal?')
                        ->modalDescription(function ($record): string {
                            $pratinjau = TerapkanHariLibur::untuk($record, dryRun: true);

                            if ($pratinjau->diubah === 0) {
                                return 'Tidak ada baris jadwal yang perlu diubah di tanggal ini.';
                            }

                            return "{$pratinjau->diubah} baris jadwal akan diubah jadi libur nasional. "
                                . 'Baris yang sumbernya manual, cuti/dinas yang sudah disetujui, dan karyawan '
                                . 'yang polanya tetap masuk saat libur nasional TIDAK disentuh.';
                        })
                        ->modalSubmitActionLabel('Terapkan')
                        ->action(function ($record) {
                            $hasil = TerapkanHariLibur::untuk($record);

                            $baris = [e("Baris jadwal diubah jadi libur: {$hasil->diubah}")];

                            if ($hasil->sudahLibur > 0) {
                                $baris[] = e("Sudah libur sebelumnya: {$hasil->sudahLibur}");
                            }

                            // Angka saja: "tetap masuk karena polanya" itu
                            // perilaku normal unit 24 jam, bukan anomali yang
                            // menuntut tindakan. Daftar 60 nama memenuhi layar
                            // tanpa ada yang bisa dilakukan admin dengannya.
                            if ($hasil->dilewatiTetapMasuk !== []) {
                                $jumlah = count($hasil->dilewatiTetapMasuk);
                                $baris[] = e("Tetap masuk (pola berlaku saat libur nasional): {$jumlah}");
                            }

                            // Dua ini DAFTAR NAMA: admin mungkin perlu
                            // memeriksanya satu per satu, karena keduanya
                            // keputusan yang pernah diambil seseorang.
                            foreach ([
                                'Cuti/dinas yang sudah disetujui' => $hasil->dilewatiCutiDinas,
                                'Jadwal manual (hasil tukar/pindah atau input admin)' => $hasil->dilewatiManual,
                            ] as $judul => $daftar) {
                                if ($daftar === []) {
                                    continue;
                                }

                                $nama = collect($daftar)
                                    ->take(15)
                                    ->map(fn ($karyawan) => '• ' . e($karyawan->nama))
                                    ->implode('<br>');

                                $sisa = count($daftar) > 15
                                    ? '<br>dan ' . (count($daftar) - 15) . ' lainnya.'
                                    : '';

                                $baris[] = '<br><strong>' . e($judul) . ' (' . count($daftar) . '):</strong><br>'
                                    . $nama . $sisa;
                            }

                            Notification::make()
                                ->title($hasil->diubah > 0
                                    ? "{$hasil->diubah} baris jadwal diubah jadi libur"
                                    : 'Tidak ada baris jadwal yang diubah')
                                ->body(new HtmlString(implode('<br>', $baris)))
                                ->color($hasil->adaYangDilewati() ? 'warning' : 'success')
                                ->persistent($hasil->adaYangDilewati())
                                ->send();
                        }),

                ]),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
