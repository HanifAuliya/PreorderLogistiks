<?php

use Livewire\Component;
use App\Models\Logistik;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

new class extends Component {
    public $selectedFilter = 'monthly_sales';
    public $chartData = [];

    public function mount()
    {
        $this->loadChartData();
    }

    public function loadChartData()
    {
        $isMysql = DB::connection()->getDriverName() === 'mysql';

        $data = Logistik::query()
            ->selectRaw($isMysql ? "DATE_FORMAT(on_site_date, '%Y-%m') as bulan, SUM(total_harga) as total_nilai" : "strftime('%Y-%m', on_site_date) as bulan, SUM(total_harga) as total_nilai")
            ->groupBy('bulan')
            ->orderBy('bulan', 'asc')
            ->limit(12)
            ->get();

        $this->chartData = [
            'type' => 'bar',
            'labels' => $data->pluck('bulan')->map(fn($b) => Carbon::parse($b)->translatedFormat('M Y'))->toArray(),
            'series' => $data->pluck('total_nilai')->map(fn($v) => (float) $v)->toArray(),
        ];

        $this->dispatch('refreshChart', data: $this->chartData);
    }
};
?>

<div
    class="overflow-hidden rounded-2xl border border-gray-200 bg-white px-5 pt-5 sm:px-6 sm:pt-6 dark:border-gray-800 dark:bg-white/[0.03]">
    <div class="flex items-center justify-between mb-4">
        <h3 class="text-lg font-semibold text-gray-800 dark:text-white/90">
            Monthly Sales
        </h3>
        {{-- <x-common.dropdown-menu /> --}}
    </div>

    <div class="max-w-full overflow-x-auto custom-scrollbar">
        <!-- Container Chart -->
        <div wire:ignore>
            <div id="monthlySalesChart" class="-ml-5 h-[350px] min-w-[600px] pl-2 xl:min-w-full"></div>
        </div>
    </div>
</div>

@script
    <script>
        let chart = null;

        $wire.on('refreshChart', ({
            data
        }) => {
            const el = document.getElementById('monthlySalesChart');
            if (!el || !data) return;

            if (chart) chart.destroy();

            const options = {
                chart: {
                    type: 'bar',
                    height: 350,
                    toolbar: {
                        show: false
                    },
                    fontFamily: 'Inter, sans-serif',
                },
                colors: ['#3B82F6'], // Warna Biru Solid seperti di gambar
                series: [{
                    name: 'Pesanan',
                    data: data.series
                }],
                xaxis: {
                    categories: data.labels,
                    axisBorder: {
                        show: false
                    },
                    axisTicks: {
                        show: false
                    },
                    labels: {
                        style: {
                            colors: '#9CA3AF',
                            fontSize: '12px'
                        }
                    }
                },
                // Di dalam options ApexCharts:
                yaxis: {
                    labels: {
                        formatter: (val) => "Rp " + val.toLocaleString('id-ID'), // Format angka ribuan
                        style: {
                            colors: '#9CA3AF'
                        }
                    }
                },
                plotOptions: {
                    bar: {
                        borderRadius: 6, // Membuat bar membulat
                        columnWidth: '40%',
                    }
                },
                grid: {
                    show: true,
                    borderColor: '#F3F4F6',
                    strokeDashArray: 4,
                    xaxis: {
                        lines: {
                            show: false
                        }
                    }
                },
                dataLabels: {
                    enabled: false
                },
                tooltip: {
                    y: {
                        formatter: (val) => "Rp " + val.toLocaleString('id-ID')
                    }
                }
            };

            chart = new ApexCharts(el, options);
            chart.render();

            // Perbaikan: Paksa resize agar tidak keluar dari card
            setTimeout(() => window.dispatchEvent(new Event('resize')), 100);
        });
    </script>
@endscript
