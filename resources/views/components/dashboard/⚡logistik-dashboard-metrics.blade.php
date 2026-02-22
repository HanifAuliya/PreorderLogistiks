<?php

use Livewire\Component;
use App\Models\Logistik;
use Illuminate\Support\Facades\DB;

new class extends Component {
    public $totalBarang;
    public $totalTransaksi;
    public $totalVolume;
    public $totalNilai;

    public function mount()
    {
        $this->totalBarang = Logistik::distinct('nama_barang')->count('nama_barang');
        $this->totalTransaksi = Logistik::count();
        $this->totalVolume = Logistik::sum('jumlah');
        $this->totalNilai = Logistik::sum('total_harga');
    }
};
?>

<div>
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 md:gap-6">

        <!-- Total Barang -->
        <div class="rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/[0.03] md:p-6">
            <div class="flex items-center justify-center w-12 h-12 bg-gray-100 rounded-xl dark:bg-gray-800">
                📦
            </div>
            <div class="flex items-end justify-between mt-5">
                <div>
                    <span class="text-sm text-gray-500 dark:text-gray-400">Total Barang</span>
                    <h4 class="mt-2 font-bold text-gray-800 text-title-sm dark:text-white/90">
                        {{ number_format($totalBarang) }}
                    </h4>
                </div>
            </div>
        </div>

        <!-- Total Transaksi -->
        <div class="rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/[0.03] md:p-6">
            <div class="flex items-center justify-center w-12 h-12 bg-gray-100 rounded-xl dark:bg-gray-800">
                🧾
            </div>
            <div class="flex items-end justify-between mt-5">
                <div>
                    <span class="text-sm text-gray-500 dark:text-gray-400">Total Transaksi</span>
                    <h4 class="mt-2 font-bold text-gray-800 text-title-sm dark:text-white/90">
                        {{ number_format($totalTransaksi) }}
                    </h4>
                </div>
            </div>
        </div>

        <!-- Total Volume -->
        <div class="rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/[0.03] md:p-6">
            <div class="flex items-center justify-center w-12 h-12 bg-gray-100 rounded-xl dark:bg-gray-800">
                ⚖️
            </div>
            <div class="flex items-end justify-between mt-5">
                <div>
                    <span class="text-sm text-gray-500 dark:text-gray-400">Total Volume</span>
                    <h4 class="mt-2 font-bold text-gray-800 text-title-sm dark:text-white/90">
                        {{ number_format($totalVolume) }}
                    </h4>
                </div>
            </div>
        </div>

        <!-- Total Nilai -->
        <div class="rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/[0.03] md:p-6">
            <div class="flex items-center justify-center w-12 h-12 bg-gray-100 rounded-xl dark:bg-gray-800">
                💰
            </div>
            <div class="flex items-end justify-between mt-5">
                <div>
                    <span class="text-sm text-gray-500 dark:text-gray-400">Total Nilai</span>
                    <h4 class="mt-2 font-bold text-gray-800 text-title-sm dark:text-white/90">
                        Rp{{ number_format($totalNilai, 0, ',', '.') }}
                    </h4>
                </div>
            </div>
        </div>

    </div>
</div>
