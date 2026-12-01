<?php

namespace Database\Factories;

use App\Models\Instansi;
use App\Models\Karyawan;
use Illuminate\Database\Eloquent\Factories\Factory;

class KaryawanFactory extends Factory
{
    public function definition(): array
    {
        return [
            'instansi_id'       => Instansi::factory(),
            'nip'               => $this->faker->unique()->numerify('##########'),
            'nama'              => $this->faker->name(),
            // Unik per baris: generateUsername() mengecek bentrok ke DB,
            // jadi factory yang membuat banyak karyawan tetap aman.
            'username' => fn (array $attributes) => Karyawan::generateUsername(
                $attributes['nama'] ?? fake()->name()
            ),
            'email'             => null,
            'password'          => 'password', // otomatis di-hash karena cast 'hashed' di model
            'nomor_telepon'     => '08'.fake()->numerify('##########'),
            'foto_profil'       => null,
            'foto_wajah'        => null,
            'status_pegawai'    => 'tetap',
            'role'              => 'karyawan',
            'tipe_jadwal'       => 'umum',
            'unit_kerja'        => 'Rawat Inap',
            'jabatan'           => 'Staff',
            // Tersebar 0–5 tahun ke belakang, bukan faker->date() yang
            // default-nya 1970–sekarang. Sejak fase 100, tanggal_bergabung
            // menentukan hak cuti — jadi rentangnya harus masuk akal, dan
            // harus ada yang belum setahun supaya kasus "belum berhak"
            // benar-benar ada di data dummy.
            'tanggal_bergabung' => $this->faker->dateTimeBetween('-5 years', 'now')->format('Y-m-d'),
            'is_active'         => true,
        ];
    }

    public function admin(): static
    {
        return $this->state(fn () => ['role' => 'admin']);
    }

    public function rotasi(): static
    {
        return $this->state(fn () => ['tipe_jadwal' => 'rotasi']);
    }

    public function umum(): static
    {
        return $this->state(fn () => ['tipe_jadwal' => 'umum']);
    }
}
