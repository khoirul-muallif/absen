<?php

namespace App\Filament\Resources\TukarJadwals;

use App\Filament\Resources\TukarJadwals\Pages\CreateTukarJadwal;
use App\Filament\Resources\TukarJadwals\Pages\EditTukarJadwal;
use App\Filament\Resources\TukarJadwals\Pages\ListTukarJadwals;
use App\Filament\Resources\TukarJadwals\Pages\ViewTukarJadwal;
use App\Filament\Resources\TukarJadwals\Schemas\TukarJadwalForm;
use App\Filament\Resources\TukarJadwals\Schemas\TukarJadwalInfolist;
use App\Filament\Resources\TukarJadwals\Tables\TukarJadwalsTable;
use App\Models\TukarJadwal;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

class TukarJadwalResource extends Resource
{
    protected static ?string $model = TukarJadwal::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static string|UnitEnum|null $navigationGroup = 'Pengajuan & Cuti';

    protected static ?int $navigationSort = 5;

    /**
     * Badge jumlah pengajuan yang menunggu admin. Dipilih daripada
     * notifikasi per-pengajuan (9 Nov 2026): dengan 150 karyawan,
     * puluhan cuti menjelang Lebaran akan membanjiri lonceng sampai
     * admin berhenti membacanya. Badge tidak pernah membanjir, dan
     * menjawab pertanyaan yang sebenarnya: "berapa yang menunggu saya".
     *
     * Yang sudah lewat tenggat TIDAK dihitung (2 Des 2026): approve-nya
     * akan ditolak approveAndSwap(), jadi memasukkannya ke badge berarti
     * menyuruh admin membuka sesuatu yang tidak bisa dia kerjakan.
     * Membersihkannya ada di filter "Lewat tenggat" di tabel.
     */
    public static function getNavigationBadge(): ?string
    {
        $jumlah = static::getModel()::pending()
            ->get()
            ->reject(fn (TukarJadwal $t) => $t->lewatTenggat())
            ->count();

        return $jumlah > 0 ? (string) $jumlah : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function form(Schema $schema): Schema
    {
        return TukarJadwalForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return TukarJadwalInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return TukarJadwalsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListTukarJadwals::route('/'),
            'create' => CreateTukarJadwal::route('/create'),
            'view' => ViewTukarJadwal::route('/{record}'),
            'edit' => EditTukarJadwal::route('/{record}/edit'),
        ];
    }
}
