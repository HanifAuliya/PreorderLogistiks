<?php

use Livewire\Component;

use App\Models\Logistik;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Carbon; // Pastikan import ini di atas

new class extends Component {
    public string $selected = 'tren';
    public ?string $startDate = null;
    public ?string $endDate = null;
    public array $chartData = [];

    public function mount()
    {
        $firstRecord = \App\Models\Logistik::oldest('on_site_date')->first();

        // Gunakan Carbon::parse() untuk membungkus string tanggal
        $this->startDate = $firstRecord ? Carbon::parse($firstRecord->on_site_date)->format('Y-m-d') : now()->subMonths(6)->format('Y-m-d');

        $this->endDate = now()->format('Y-m-d');
        $this->loadData();
    }

    // Fungsi tunggal untuk update filter agar tersinkron
    public function updateFilter($type, $start = null, $end = null)
    {
        $this->selected = $type;
        if ($start) {
            $this->startDate = $start;
        }
        if ($end) {
            $this->endDate = $end;
        }

        $this->loadData();
    }

    // Di dalam class Livewire kamu
    public function loadData()
    {
        $query = \App\Models\Logistik::query()->whereBetween('on_site_date', [$this->startDate, $this->endDate]);

        if ($this->selected === 'distribusi') {
            // DONUT CHART: Melihat porsi volume barang (Unit/Volume)
            $data = $query->select('nama_barang', DB::raw('SUM(jumlah) as total'))->groupBy('nama_barang')->orderByDesc('total')->limit(8)->get();

            $this->chartData = [
                'type' => 'donut',
                'labels' => $data->pluck('nama_barang')->toArray(),
                'series' => $data->pluck('total')->map(fn($v) => (float) $v)->toArray(),
            ];
        } elseif ($this->selected === 'biaya') {
            // BAR CHART: Perbandingan total harga (Rupiah)
            $data = $query->select('nama_barang', DB::raw('SUM(total_harga) as total'))->groupBy('nama_barang')->orderByDesc('total')->limit(10)->get();

            $this->chartData = [
                'type' => 'bar',
                'horizontal' => true,
                'labels' => $data->pluck('nama_barang')->toArray(),
                'series' => $data->pluck('total')->map(fn($v) => (float) $v)->toArray(),
            ];
        } else {
            // TREN BULANAN: Deteksi Driver Database (SQLite vs MySQL)
            $driver = DB::connection()->getDriverName();

            // Format bulan: %Y-%m (2025-12, 2026-01, dll)
            $dateField = $driver === 'mysql' ? "DATE_FORMAT(on_site_date, '%Y-%m')" : "strftime('%Y-%m', on_site_date)";

            $data = $query
                ->selectRaw("$dateField as bulan, SUM(total_harga) as total")
                ->groupBy('bulan')
                ->orderBy('bulan', 'asc') // PENTING: Urutkan agar garis tidak acak
                ->get();

            $this->chartData = [
                'type' => 'line',
                'labels' => $data
                    ->pluck('bulan')
                    ->map(function ($item) {
                        // Mengubah "2025-12" menjadi "Desember 2025"
                        return \Carbon\Carbon::parse($item)->translatedFormat('F Y');
                    })
                    ->toArray(),
                'series' => $data->pluck('total')->map(fn($v) => (float) $v)->toArray(),
            ];
        }

        $this->dispatch('refreshChart', data: $this->chartData);
    }
};
?>
<div
    class="rounded-2xl border border-gray-200 bg-white px-5 pb-5 pt-5 dark:border-gray-800 dark:bg-white/[0.03] sm:px-6 sm:pt-6">

    <div class="inline-flex w-fit items-center gap-0.5 rounded-lg bg-gray-100 p-0.5 dark:bg-gray-900">
        @foreach ([
        'distribusi' => 'Distribusi Volume',
        'biaya' => 'Total Biaya',
        'tren' => 'Pengeluaran Tren Bulanan',
    ] as $val => $label)
            <button wire:click="updateFilter('{{ $val }}')" {{-- Cek apakah nilai $selected sama dengan value tombol ini --}}
                class="px-3 py-2 font-medium rounded-md text-theme-sm transition-all {{ $selected === $val ? 'bg-white shadow-sm text-gray-900 dark:bg-gray-800 dark:text-white' : 'text-gray-500 hover:text-gray-700' }}">
                {{ $label }}
            </button>
        @endforeach
    </div>

    <!-- Container Chart -->
    <div class="mt-6" wire:ignore>
        <div id="logistikChart" style="min-height: 400px;"></div>
    </div>

</div>
@script
    <script>
        let chart = null;

        $wire.on('refreshChart', (event) => {
            const data = event.data || event;
            const el = document.getElementById('logistikChart');
            if (!el || !data) return;

            if (chart) {
                chart.destroy();
            }
            el.innerHTML = '';

            const isDonut = data.type === 'donut';
            const isTren = data.type === 'line'; // Deteksi untuk menu Tren Bulanan

            const options = {
                chart: {
                    type: data.type || 'bar',
                    height: 450,
                    toolbar: {
                        show: false
                    },
                    animations: {
                        enabled: true
                    },
                    fontFamily: 'Inter, sans-serif'
                },
                // Tambahkan koleksi warna lebih banyak (30+) agar 30 jenis barang tidak satu warna
                colors: ['#F59E0B', '#3B82F6', '#10B981', '#EF4444', '#8B5CF6', '#EC4899', '#06B6D4', '#EAB308',
                    '#F97316', '#14B8A6', '#D946EF', '#6366F1'
                ],

                series: isDonut ? data.series : [{
                    name: 'Total',
                    data: data.series
                }],
                labels: data.labels,

                plotOptions: {
                    bar: {
                        horizontal: data.horizontal || false,
                        borderRadius: 6,
                        dataLabels: {
                            position: 'center'
                        }
                    },
                    pie: {
                        donut: {
                            size: '70%',
                            labels: {
                                show: true,
                                // Tulisan total di tengah donut
                                total: {
                                    show: true,
                                    label: 'Total Volume',
                                    color: '#374151',
                                    formatter: () => data.series.reduce((a, b) => a + b, 0).toLocaleString(
                                        'id-ID')
                                }
                            }
                        }
                    }
                },

                dataLabels: {
                    // Matikan label di atas garis Tren agar tidak berantakan (hanya muncul saat di-hover)
                    enabled: isTren ? false : true,
                    formatter: function(val, opts) {
                        if (isDonut) return val.toLocaleString('id-ID'); // Volume murni
                        return "Rp " + val.toLocaleString('id-ID'); // Biaya pakai Rp
                    },
                    style: {
                        fontSize: '11px',
                        fontWeight: 'bold',
                        colors: ['#ffffff'] // WAJIB PUTIH untuk semua tipe chart
                    },
                    dropShadow: {
                        enabled: true
                    }
                },

                xaxis: {
                    categories: data.labels,
                    labels: {
                        show: true,
                        rotate: -45, // Miringkan agar nama barang banyak tidak tabrakan
                        formatter: function(val) {
                            if (isDonut) return val; // Jangan kasih Rp di label barang
                            if (val >= 1000000) return "Rp " + (val / 1000000).toFixed(1) + "jt";
                            if (val >= 1000) return "Rp " + (val / 1000).toFixed(0) + "rb";
                            return val;
                        },
                        style: {
                            fontSize: '10px'
                        }
                    }
                },

                yaxis: {
                    min: 0, // Paksa mulai dari nol biar skalanya masuk akal
                    labels: {
                        formatter: (val) => "Rp " + val.toLocaleString('id-ID')
                    },
                    forceNiceScale: true
                },

                // Perbaikan Tren: Tooltip lebih informatif
                tooltip: {
                    y: {
                        formatter: function(val) {
                            if (isDonut) return val.toLocaleString('id-ID') + " Unit";
                            return "Rp " + val.toLocaleString('id-ID');
                        }
                    }
                },

                // Perbaikan Legend: Agar nama barang yang banyak tidak menutupi chart
                legend: {
                    position: 'bottom',
                    horizontalAlign: 'center',
                    fontSize: '12px',
                    markers: {
                        radius: 12
                    },
                    itemMargin: {
                        horizontal: 10,
                        vertical: 5
                    }
                },

                // Tambahkan marker (titik) khusus untuk TREN agar jelas
                markers: {
                    size: isTren ? 5 : 0,
                    strokeWidth: 2,
                    hover: {
                        size: 7
                    }
                },
                stroke: {
                    curve: 'smooth',
                    width: 3
                }
            };

            chart = new ApexCharts(el, options);
            chart.render();

            // TAMBAHKAN INI:
            setTimeout(() => {
                window.dispatchEvent(new Event('resize'));
            }, 100);
        });
    </script>
@endscript
