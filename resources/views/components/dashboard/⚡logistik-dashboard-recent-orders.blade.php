<?php

use Livewire\Component;

use App\Models\Logistik;
use Carbon\Carbon;

new class extends Component {
    // Fungsi untuk mendapatkan warna status sesuai template
    public function getStatusClasses($status)
    {
        $baseClasses = 'rounded-full px-2 py-0.5 text-[10px] font-bold uppercase tracking-wider';

        return match ($status) {
            'ARRIVED' => $baseClasses . ' bg-success-50 text-success-600 dark:bg-success-500/15 dark:text-success-500',
            'TRANSIT' => $baseClasses . ' bg-warning-50 text-warning-600 dark:bg-warning-500/15 dark:text-orange-400',
            default => $baseClasses . ' bg-gray-50 text-gray-600 dark:bg-gray-500/15 dark:text-gray-400',
        };
    }

    // Mengambil 5 data terbaru langsung dari Database
    public function with(): array
    {
        return [
            'recentOrders' => Logistik::orderBy('on_site_date', 'desc')
                ->limit(10)
                ->get()
                ->map(function ($item) {
                    $isArrived = Carbon::now()->greaterThanOrEqualTo($item->on_site_date);
                    return [
                        'name' => $item->nama_barang,
                        'sheet' => $item->sheet_name,
                        'date' => Carbon::parse($item->on_site_date)->translatedFormat('d M Y'),
                        'price' => 'Rp ' . number_format($item->total_harga, 0, ',', '.'),
                        'status' => $isArrived ? 'ARRIVED' : 'TRANSIT',
                        'quantity' => $item->jumlah . ' ' . $item->satuan,
                    ];
                }),
        ];
    }
};
?>

<div
    class="overflow-hidden rounded-2xl border border-gray-200 bg-white px-4 pb-3 pt-4 dark:border-gray-800 dark:bg-white/[0.03] sm:px-6">
    <!-- Header -->
    <div class="flex flex-col gap-2 mb-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h3 class="text-lg font-semibold text-gray-800 dark:text-white/90">Recent Inbound</h3>
            <p class="text-xs text-gray-500 dark:text-gray-400 italic">Latest logistics updates from site</p>
        </div>

        {{-- <div class="flex items-center gap-3">
            <button
                class="inline-flex items-center gap-2 rounded-lg border border-gray-300 bg-white px-3 py-2 text-xs font-bold uppercase text-gray-700 shadow-theme-xs hover:bg-gray-50 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-400">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path
                        d="M3 4a1 1 0 011-1h16a1 1 0 011 1v2.586a1 1 0 01-.293.707l-6.414 6.414a1 1 0 00-.293.707V17l-4 4v-6.586a1 1 0 00-.293-.707L3.293 7.293A1 1 0 013 6.586V4z"
                        stroke-width="2" />
                </svg>
                Filter
            </button>
            <a href="/logistik" wire:navigate
                class="inline-flex items-center gap-2 rounded-lg border border-gray-300 bg-white px-3 py-2 text-xs font-bold uppercase text-gray-700 shadow-theme-xs hover:bg-gray-50 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-400">
                See all
            </a>
        </div> --}}
    </div>

    <!-- Table -->
    <div class="max-w-full overflow-x-auto custom-scrollbar">
        <table class="min-w-full text-left">
            <thead>
                <tr class="border-t border-gray-100 dark:border-gray-800">
                    <th class="py-3 text-[10px] font-black uppercase text-gray-500 dark:text-gray-400">Items / Sheet
                    </th>
                    <th class="py-3 text-[10px] font-black uppercase text-gray-500 dark:text-gray-400">Arrival Date</th>
                    <th class="py-3 text-[10px] font-black uppercase text-gray-500 dark:text-gray-400">Total Price</th>
                    <th class="py-3 text-[10px] font-black uppercase text-gray-500 dark:text-gray-400 text-right">Status
                    </th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                @foreach ($recentOrders as $order)
                    <tr>
                        <td class="py-3 whitespace-nowrap">
                            <div class="flex items-center gap-3">
                                <div
                                    class="flex-none h-10 w-10 flex items-center justify-center rounded-lg bg-amber-50 text-amber-600 dark:bg-amber-500/10 font-black text-xs">
                                    {{ substr($order['name'], 0, 2) }}
                                </div>
                                <div>
                                    <p
                                        class="font-bold text-gray-800 text-xs dark:text-white/90 uppercase tracking-tighter">
                                        {{ $order['name'] }}
                                    </p>
                                    <span class="text-amber-600 font-bold text-[9px] uppercase tracking-widest">
                                        {{ $order['sheet'] }}
                                    </span>
                                </div>
                            </div>
                        </td>
                        <td class="py-3 whitespace-nowrap">
                            <p class="text-gray-600 text-xs font-medium dark:text-gray-400 tracking-tight">
                                {{ $order['date'] }}</p>
                        </td>
                        <td class="py-3 whitespace-nowrap">
                            <p class="text-gray-800 text-xs font-bold dark:text-gray-300">{{ $order['price'] }}</p>
                            <span class="text-[9px] text-gray-400 font-medium uppercase">{{ $order['quantity'] }}</span>
                        </td>
                        <td class="py-3 whitespace-nowrap text-right">
                            <span class="{{ $this->getStatusClasses($order['status']) }}">
                                {{ $order['status'] }}
                            </span>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
