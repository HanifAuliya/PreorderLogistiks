<?php

namespace Database\Factories;

use App\Models\Logistik;
use Illuminate\Database\Eloquent\Factories\Factory;
use Carbon\Carbon;

class LogistikFactory extends Factory
{
    protected $model = Logistik::class;

    public function definition(): array
    {
        $barangs = [
            // SEMBAKO & KARBOHIDRAT
            ['nama' => 'BERAS CIANJUR PANDAN WANGI', 'satuan' => 'KARUNG', 'harga' => 350000],
            ['nama' => 'GULA MERAH TEBU', 'satuan' => 'KG', 'harga' => 15500],
            ['nama' => 'MINYAK GORENG SANIA 2L', 'satuan' => 'PCH', 'harga' => 38000],
            ['nama' => 'TERIGU SEGITIGA BIRU', 'satuan' => 'KG', 'harga' => 12000],
            ['nama' => 'MIE INSTAN GORENG', 'satuan' => 'DUS', 'harga' => 115000],
            ['nama' => 'GARAM DAPUR YODIUM', 'satuan' => 'BKS', 'harga' => 2500],
            ['nama' => 'TELUR AYAM NEGERI', 'satuan' => 'PIRING', 'harga' => 55000],

            // PROTEIN & DAGING
            ['nama' => 'DAGING SAPI HAS DALAM', 'satuan' => 'KG', 'harga' => 145000],
            ['nama' => 'DAGING AYAM BROILER', 'satuan' => 'KG', 'harga' => 35000],
            ['nama' => 'IKAN ASIN PATIN SIAM', 'satuan' => 'KG', 'harga' => 48000],
            ['nama' => 'IKAN KEMBUNG SEGAR', 'satuan' => 'KG', 'harga' => 40000],
            ['nama' => 'UDANG VANAME MEDIUM', 'satuan' => 'KG', 'harga' => 85000],
            ['nama' => 'CEKER AYAM BERSIH', 'satuan' => 'KG', 'harga' => 22000],

            // SAYURAN & BUMBU
            ['nama' => 'BAWANG MERAH BREBES', 'satuan' => 'KG', 'harga' => 32000],
            ['nama' => 'BAWANG PUTIH KATING', 'satuan' => 'KG', 'harga' => 38000],
            ['nama' => 'CABAI RAWIT MERAH', 'satuan' => 'KG', 'harga' => 75000],
            ['nama' => 'CABAI MERAH KERITING', 'satuan' => 'KG', 'harga' => 45000],
            ['nama' => 'TOMAT MERAH SEGAR', 'satuan' => 'KG', 'harga' => 18000],
            ['nama' => 'KENTANG DIENG XL', 'satuan' => 'KG', 'harga' => 22000],
            ['nama' => 'WORTEL LOKAL SUPER', 'satuan' => 'KG', 'harga' => 12000],
            ['nama' => 'KUBIS / KOL PUTIH', 'satuan' => 'KG', 'harga' => 8000],
            ['nama' => 'SAWI HIJAU / CAISIM', 'satuan' => 'IKAT', 'harga' => 4000],
            ['nama' => 'DAUN BAWANG & SELEDRI', 'satuan' => 'KG', 'harga' => 25000],

            // LAIN-LAIN
            ['nama' => 'KOPI BUBUK KAPAL API', 'satuan' => 'BKS', 'harga' => 28000],
            ['nama' => 'TEH CELUP SOSRO', 'satuan' => 'BOX', 'harga' => 6500],
            ['nama' => 'SUSU KENTAL MANIS FRISIAN', 'satuan' => 'KALENG', 'harga' => 12500],
            ['nama' => 'SABUN CUCI PIRING MAMA LEMON', 'satuan' => 'PCH', 'harga' => 15000],
            ['nama' => 'KERUPUK UDANG MATANG', 'satuan' => 'KG', 'harga' => 65000],
            ['nama' => 'TEMPE PAPAN BESAR', 'satuan' => 'PCS', 'harga' => 8000],
            ['nama' => 'TAHU PUTIH SUTRA', 'satuan' => 'BOX', 'harga' => 12000],
        ];

        $barang = $this->faker->randomElement($barangs);
        $jumlah = $this->faker->numberBetween(5, 150); // Volume lebih bervariasi

        // TANGGAL ACAK: Pastikan tersebar 12 bulan agar Tren Bulanan terlihat naik turun
        $randomDate = Carbon::now()->subMonths(rand(0, 11))->subDays(rand(0, 27));

        return [
            'nama_barang' => $barang['nama'],
            'satuan'      => $barang['satuan'],
            'jumlah'      => $jumlah,
            'total_harga' => $jumlah * $barang['harga'],
            'tanggal'      => $randomDate->format('Y-m-d'),
            // Detik acak di po_date agar UNIQUE constraint tidak error saat seeding massal
            'po_date'      => $randomDate->copy()->subDays(rand(2, 10))->format('Y-m-d H:i:s'),
            'on_site_date' => $randomDate->format('Y-m-d'),
            'sheet_name'   => $this->faker->randomElement(['GUDANG UTAMA', 'LOGISTIK SITE A', 'PROYEK KALIMANTAN', 'VENDOR PUSAT']),
        ];
    }
}
