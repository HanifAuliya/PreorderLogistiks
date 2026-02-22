<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Logistik;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class LogistikSeeder extends Seeder
{
    public function run(): void
    {
        // 1. Kosongkan tabel agar bersih (opsional)
        \App\Models\Logistik::truncate();

        $this->command->info('Memulai seeding 500 data logistik...');

        // 2. Loop untuk membuat data secara bertahap
        // Kita gunakan loop kecil agar jika ada yang bentrok, tidak langsung error satu blok
        for ($i = 0; $i < 500; $i++) {
            try {
                // Gunakan make() untuk buat data di memori dulu, lalu insert dengan ignore
                $data = \App\Models\Logistik::factory()->make()->toArray();

                // Masukkan data, jika ada duplikat UNIQUE constraint, abaikan (ignore)
                \App\Models\Logistik::insertOrIgnore($data);
            } catch (\Exception $e) {
                // Lewati jika terjadi error unik lainnya
                continue;
            }
        }

        $this->command->info('Selesai! Data berhasil di-seed tanpa merusak UNIQUE constraint.');
    }
}
