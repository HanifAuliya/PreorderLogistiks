<?php

use Livewire\Component;
use App\Models\Logistik;
use App\Exports\TemplateLogistikExport;
use Livewire\WithFileUploads;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Support\Facades\DB; // Tambahkan untuk transaksi database

new class extends Component {
    use WithFileUploads;

    public $file;
    public $rows = [];

    public $activeSheet = 'all';
    public $editingRow = null;
    public $editForm = [];

    public $showModal = false;
    public $searchSheet = ''; // 1. Tambahkan properti ini

    public $suggestions = [];
    public $showSuggestions = true; // Tambahkan ini di bagian atas class

    protected $rules = [
        'file' => 'required|file|mimes:xlsx,xls|max:2048',
    ];

    public function uploadexcel()
    {
        $this->validate();
        try {
            $path = $this->file->getRealPath();

            // 1. Ambil semua data (Collection)
            $sheetsCollection = Excel::toCollection(null, $path);

            // 2. Ambil semua NAMA SHEET asli dari file Excel
            $reader = \PhpOffice\PhpSpreadsheet\IOFactory::createReaderForFile($path);
            $reader->setReadDataOnly(true);
            $spreadsheet = $reader->load($path);
            $sheetNames = $spreadsheet->getSheetNames(); // Ini isinya ['Januari', 'Februari', dst]

            $this->rows = [];

            // 3. Loop menggunakan index agar bisa mencocokkan Collection dengan Nama Sheet
            foreach ($sheetsCollection as $index => $collection) {
                // Ambil nama asli berdasarkan urutan index-nya
                $sheetName = $sheetNames[$index] ?? 'Sheet ' . ($index + 1);

                $poDateRaw = $collection[0][1] ?? null;
                $onSiteDateRaw = $collection[1][1] ?? null;
                $poDate = $this->transformDate($poDateRaw);
                $onSiteDate = $this->transformDate($onSiteDateRaw);

                $sheetData = [];
                foreach ($collection->skip(4) as $row) {
                    if (empty($row[0])) {
                        continue;
                    }

                    $sheetData[] = [
                        'nama_barang' => strtoupper(trim($row[0])),
                        'satuan' => strtoupper(trim($row[1] ?? '-')),
                        'jumlah' => (int) ($row[2] ?? 0),
                        'total_harga' => (float) ($row[3] ?? 0),
                        'sheet_name' => $sheetName, // Nama asli masuk ke sini
                    ];
                }

                if (!empty($sheetData)) {
                    $this->rows[] = [
                        'name' => $sheetName, // Nama asli muncul di Tab Modal
                        'po_date' => $poDate,
                        'on_site_date' => $onSiteDate,
                        'data' => $sheetData,
                    ];
                }
            }

            $this->activeSheet = 'all';
            $this->checkFuzzyMatching();
            $this->searchSheet = '';
            $this->dispatchChart();
            $this->file = null;
        } catch (\Exception $e) {
            $this->addError('file', 'Gagal: ' . $e->getMessage());
        }
    }

    // Tambahkan ini di dalam class component Anda
    private function transformDate($value)
    {
        if (!$value) {
            return null;
        }

        try {
            // Cek apakah ini objek tanggal dari Excel (Numeric)
            if (is_numeric($value)) {
                return \Carbon\Carbon::instance(\PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject($value))->format('Y-m-d');
            }

            // Jika berupa string (Contoh: Saturday, 20 September 2025)
            // Kita bersihkan dulu nama harinya agar Carbon tidak bingung
            $cleanDate = preg_replace('/^[A-Za-z]+,\s+/', '', $value);
            return \Carbon\Carbon::parse($cleanDate)->format('Y-m-d');
        } catch (\Exception $e) {
            // Jika gagal parsing, kembalikan null atau data aslinya untuk dicek manual
            return null;
        }
    }

    public function checkFuzzyMatching()
    {
        $this->suggestions = [];

        // Ambil semua data unik beserta sheet_name-nya
        $allData = collect($this->rows)->pluck('data')->flatten(1);

        // Buat daftar nama unik dan petakan ke sheet mana saja dia muncul
        $nameMap = $allData->groupBy('nama_barang')->map(function ($items) {
            return $items->pluck('sheet_name')->unique()->implode(', ');
        });

        $allNames = $nameMap->keys()->toArray();

        foreach ($allNames as $i => $name1) {
            foreach ($allNames as $j => $name2) {
                if ($i >= $j) {
                    continue;
                }

                $distance = levenshtein($name1, $name2);
                $maxLength = max(strlen($name1), strlen($name2));
                if ($maxLength == 0) {
                    continue;
                }

                $similarity = (1 - $distance / $maxLength) * 100;

                if ($similarity >= 80 && $similarity < 100) {
                    $this->suggestions[] = [
                        'word1' => $name1,
                        'sheet1' => $nameMap[$name1], // Nama Sheet untuk kata pertama
                        'word2' => $name2,
                        'sheet2' => $nameMap[$name2], // Nama Sheet untuk kata kedua
                        'percent' => round($similarity, 0),
                    ];
                }
            }
        }
    }

    public function dispatchChart()
    {
        $data =
            $this->activeSheet === 'all'
                ? collect($this->rows)
                    ->pluck('data')
                    ->flatten(1)
                    ->groupBy('nama_barang')
                    ->map(
                        fn($g) => [
                            'nama_barang' => $g->first()['nama_barang'],
                            'satuan' => $g->first()['satuan'],
                            'jumlah' => $g->sum('jumlah'),
                            'total_harga' => $g->sum('total_harga'),
                        ],
                    )
                    ->values()
                    ->toArray()
                : $this->rows[$this->activeSheet]['data'] ?? [];

        $this->dispatch('renderChart', data: $data);
    }

    public function updatedActiveSheet($value)
    {
        $this->activeSheet = is_numeric($value) ? (int) $value : $value;
        $this->dispatchChart();
    }

    public function editItem($sheetIndex, $rowIndex)
    {
        $this->editingRow = [$sheetIndex, $rowIndex];
        $this->editForm = $this->rows[$sheetIndex]['data'][$rowIndex];
    }

    public function saveEdit()
    {
        if (!$this->editingRow) {
            return;
        }
        [$sheetIndex, $rowIndex] = $this->editingRow;

        // Ambil sheet_name lama agar tidak hilang saat diupdate
        $oldSheetName = $this->rows[$sheetIndex]['data'][$rowIndex]['sheet_name'];

        $this->rows[$sheetIndex]['data'][$rowIndex] = [
            'nama_barang' => strtoupper(trim($this->editForm['nama_barang'])),
            'satuan' => strtoupper(trim($this->editForm['satuan'])),
            'jumlah' => (int) $this->editForm['jumlah'],
            'total_harga' => (float) $this->editForm['total_harga'],
            'sheet_name' => $oldSheetName, // Tetapkan sheet_name aslinya
        ];

        $this->editingRow = null;
        $this->checkFuzzyMatching();
        $this->dispatchChart();
    }

    public function cancelEdit()
    {
        $this->editingRow = null;
    }

    public function openModal()
    {
        $this->checkFuzzyMatching();
        $this->showModal = true;
    }

    public function closeModal()
    {
        $this->showModal = false;
        $this->editingRow = null;
    }

    public function downloadTemplate()
    {
        return Excel::download(new TemplateLogistikExport(), 'template_logistik.xlsx');
    }

    // Tambahkan fungsi pembantu ini di dalam class component
    public function isDateInvalid($sheetIndex)
    {
        if ($sheetIndex === 'all') {
            return false;
        }

        $sheet = $this->rows[$sheetIndex] ?? null;
        if (!$sheet || !$sheet['po_date'] || !$sheet['on_site_date']) {
            return false;
        }

        // Bandingkan: Jika On Site Date LEBIH KECIL dari PO Date
        return $sheet['on_site_date'] < $sheet['po_date'];
    }

    public function saveToDatabase()
    {
        if (empty($this->rows)) {
            $this->dispatch('error-updated', title: 'Data Kosong', message: 'Tidak ada data untuk disimpan.', details: []);
            return;
        }

        try {
            $validationErrors = [];
            foreach ($this->rows as $index => $sheet) {
                $sheetLabel = $sheet['name'] ?? 'Sheet ' . ($index + 1);

                if (empty($sheet['po_date']) || empty($sheet['on_site_date'])) {
                    $validationErrors[] = "[$sheetLabel]: Tanggal PO atau On Site masih kosong.";
                } elseif ($sheet['on_site_date'] < $sheet['po_date']) {
                    $validationErrors[] = "[$sheetLabel]: Tanggal On Site mendahului tanggal PO.";
                }

                if (empty($sheet['data'])) {
                    $validationErrors[] = "[$sheetLabel]: Tidak memiliki data barang.";
                }
            }
            // Jika ada error validasi, kirim detailnya ke Alpine
            if (!empty($validationErrors)) {
                $this->dispatch('error-updated', title: 'Validasi Gagal!', message: 'Ditemukan kesalahan pada beberapa sheet:', details: $validationErrors);
                return;
            }

            \Illuminate\Support\Facades\DB::transaction(function () {
                $dataToUpsert = [];
                foreach ($this->rows as $sheet) {
                    foreach ($sheet['data'] as $item) {
                        // Validasi internal per baris (Proteksi ganda)
                        if (empty($item['nama_barang'])) {
                            continue;
                        }

                        $dataToUpsert[] = [
                            'nama_barang' => $item['nama_barang'],
                            'satuan' => $item['satuan'],
                            'jumlah' => (int) $item['jumlah'],
                            'total_harga' => (float) $item['total_harga'],
                            'sheet_name' => $item['sheet_name'],
                            'tanggal' => $sheet['po_date'],
                            'po_date' => $sheet['po_date'],
                            'on_site_date' => $sheet['on_site_date'],
                            'created_at' => now()->format('Y-m-d H:i:s'),
                            'updated_at' => now()->format('Y-m-d H:i:s'),
                        ];
                    }
                }

                // GANTI JADI INI:
                foreach (array_chunk($dataToUpsert, 500) as $chunk) {
                    \App\Models\Logistik::upsert($chunk, ['nama_barang', 'satuan', 'po_date'], ['jumlah', 'total_harga', 'on_site_date', 'sheet_name', 'updated_at']);
                }
            });

            $this->showModal = false;
            $this->rows = [];
            $this->dispatch('renderChart', data: []); // Bersihkan chart
            session()->flash('success', 'Data berhasil Ditambahkan!');
        } catch (\Exception $e) {
            $this->dispatch('error-updated', title: 'Sistem Error', message: 'Terjadi kegagalan saat menyimpan data:', details: [$e->getMessage()]);
        }
    }
};
?>


<div>
    @if (session()->has('success'))
        <div x-data="{ show: true }" x-init="setTimeout(() => show = false, 8000)" x-show="show"
            x-transition:enter="transition ease-out duration-300"
            x-transition:enter-start="opacity-0 scale-90 -translate-y-10"
            x-transition:enter-end="opacity-100 scale-100 translate-y-0"
            class="fixed inset-0 z-[99999] flex items-center justify-center overflow-y-auto" x-cloak>
            <div class="relative w-full max-w-[400px] bg-[#1a1f2b] rounded-[32px] p-8 shadow-2xl border border-white/5">

                <!-- Icon Success -->
                <div class="flex justify-center mb-6">
                    <div
                        class="relative flex h-20 w-20 items-center justify-center rounded-full bg-green-500/10 text-green-500">

                        <!-- Pulse Effect -->
                        <div class="absolute inset-0 animate-ping rounded-full bg-green-500/5"></div>

                        <svg class="h-12 w-12 text-green-500" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M5 13l4 4L19 7" />
                        </svg>
                    </div>
                </div>

                <!-- Title -->
                <h3 class="mb-2 text-xl font-black text-white text-center uppercase tracking-tight">
                    BERHASIL!
                </h3>

                <!-- Message -->
                <p class="mb-6 text-sm text-gray-400 text-center leading-relaxed">
                    {{ session('success') }}
                </p>

                <!-- Button -->
                <button @click="show = false"
                    class="w-full rounded-2xl py-4 text-xs font-black uppercase tracking-[0.2em] text-white bg-green-600 shadow-lg shadow-green-500/20 transition-all active:scale-95">
                    Selesai
                </button>
            </div>
        </div>
    @endif

    {{-- HEADER --}}
    <div class="flex justify-between items-center mb-2">
        <div>
            <h2 class="text-2xl font-semibold text-gray-800 dark:text-white">
                Dashboard Logistik
            </h2>
            <p class="text-sm text-gray-500 dark:text-gray-400">
                Upload & Visualisasi Data Excel
            </p>
        </div>

        @php
            $totalItem = collect($rows)->pluck('data')->flatten(1)->count();
        @endphp

        <span id="status-pill"
            class="px-3 py-1 text-sm rounded-full transition-all duration-300 
    {{ $totalItem > 0 ? 'bg-success-100 text-success-700 dark:bg-success-500/20 dark:text-success-400' : 'bg-gray-100 text-gray-600 dark:bg-gray-700 dark:text-gray-300' }}">

            <div class="flex items-center gap-2">
                {{-- Indikator Titik Berkedip jika ada data --}}
                @if ($totalItem > 0)
                    <span class="relative flex h-2 w-2">
                        <span
                            class="animate-ping absolute inline-flex h-full w-full rounded-full bg-success-400 opacity-75"></span>
                        <span class="relative inline-flex rounded-full h-2 w-2 bg-success-500"></span>
                    </span>
                    {{ $totalItem }} Baris Terdeteksi
                @else
                    Belum ada file
                @endif
            </div>
        </span>

    </div>

    {{-- GRID --}}
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">

        {{-- LEFT --}}
        <div
            class="lg:col-span-2 rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/[0.03] md:p-6 space-y-4">

            <div class="flex justify-between items-center">
                <h3 class="font-semibold text-gray-700 dark:text-gray-200">
                    Upload File Excel
                </h3>
                <button wire:click="downloadTemplate" type="button"
                    class="px-3 py-1 text-sm bg-gray-200 dark:bg-gray-700 dark:text-white rounded-lg">
                    <span wire:loading wire:target="downloadTemplate" class="animate-spin">🌀</span>
                    {{-- Optional: Icon loading --}}
                    Download Template
                </button>
            </div>

            <div>
                <label class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-400">
                    Pilih file Excel (.xlsx) untuk diupload
                </label>

                <input type="file" wire:model.live="file"
                    class="focus:border-brand-300 shadow-theme-xs focus:file:ring-brand-300 h-11 w-full overflow-hidden rounded-lg border border-gray-300 bg-transparent text-sm text-gray-500 transition-colors
                   file:mr-5 file:cursor-pointer file:rounded-l-lg file:border-0 file:border-r
                   file:border-gray-200 file:bg-gray-50 file:py-3 file:px-3 file:text-sm file:text-gray-700
                   hover:file:bg-gray-100 focus:outline-none
                   dark:border-gray-700 dark:bg-gray-900 dark:text-gray-400
                   dark:file:border-gray-800 dark:file:bg-white/[0.03] dark:file:text-gray-400" />

                @error('file')
                    <p class="mt-1 text-sm text-red-500">
                        {{ $message }}
                    </p>
                @enderror

                {{-- Loading indicator --}}
                <div wire:loading wire:target="file" class="mt-2 text-sm text-blue-500">
                    Uploading...
                </div>
            </div>

            <div class="mt-4">
                <button wire:click="uploadexcel" wire:loading.attr="disabled" wire:target="uploadexcel"
                    {{-- Ganti dari 'file' ke 'uploadexcel' --}} type="button"
                    class="inline-flex items-center gap-2 rounded-lg bg-brand-600 px-4 py-2 text-sm font-medium text-white hover:bg-brand-700">
                    <span wire:loading wire:target="uploadexcel" class="animate-spin">🌀</span>
                    {{-- Optional: Icon loading --}}
                    Upload & Preview
                </button>
            </div>

            <div id="meta" class="text-sm text-gray-500 dark:text-gray-400">
            </div>

            <div class="flex gap-4 text-sm">
                <span id="tag-total-jumlah"></span>
                <span id="tag-total-harga"></span>
            </div>

            <div
                class="overflow-hidden rounded-2xl border border-gray-200 bg-white pt-4 dark:border-gray-800 dark:bg-white/[0.03]">
                {{-- Header --}}
                <div class="flex justify-between items-center px-6 mb-4">
                    <h3 class="text-lg font-semibold text-gray-800 dark:text-white/90">Detail Pesanan</h3>
                    {{-- Tombol Full Screen Review --}}
                    @if ($rows)
                        <div class="mt-4 flex justify-end">
                            <button wire:click="$set('showModal', true)"
                                class="inline-flex items-center gap-2 rounded-md bg-brand-500 px-3 py-1.5 text-center text-[11px] font-bold text-white shadow-md shadow-brand-500/20 transition-all hover:bg-brand-600 active:scale-95 dark:shadow-brand-500/10 uppercase tracking-wider">

                                <!-- Ikon diperkecil ke h-4 w-4 -->
                                <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2.5"
                                    viewBox="0 0 24 24" xmlns="http://www.w3.org">
                                    <path stroke-linecap="round" stroke-linejoin="round"
                                        d="M9 12h3.75M9 15h3.75M9 18h3.75m3 .75H18a2.25 2.25 0 002.25-2.25V6.108c0-1.135-.845-2.098-1.976-2.192a48.424 48.424 0 00-1.123-.08m-5.801 0c-.065.21-.1.433-.1.664 0 .415.162.798.425 1.082.263.285.629.46 1.025.46s.762-.175 1.025-.46c.263-.284.425-.667.425-1.082 0-.23-.035-.454-.1-.664m-5.801 0A2.251 2.251 0 0111.25 2.25h3.25a2.251 2.251 0 012.25 2.25m-5.801 0a48.574 48.574 0 00-4.596.372C4.345 4.912 3.5 5.856 3.5 6.991v10.146c0 1.135.845 2.098 1.976 2.192a48.474 48.474 0 003.833.247m10.5 0a48.709 48.709 0 01-11.333 0">
                                    </path>
                                </svg>
                                Review Validasi Data
                            </button>

                        </div>
                    @endif
                </div>

                {{-- TAMPILAN MODAL --}}
                @if ($showModal)
                    <x-ui.modal wire:model="showModal"
                        class="max-w-[95vw] lg:max-w-[1200px] h-[90vh] flex flex-col overflow-hidden">
                        {{-- Karena x-modal kamu punya wrapper sendiri, kita langsung isi kontennya --}}

                        {{-- FLOATING WARNING ALERT --}}
                        <div x-data="{
                            show: false,
                            title: 'Warning Alert!',
                            message: '',
                            details: []
                        }"
                            x-on:error-updated.window="
                                show = true; 
                                title = $event.detail.title || 'Warning Alert!';
                                message = $event.detail.message || '';
                                details = $event.detail.details || [];
                                setTimeout(() => show = false, 50000); {{-- Durasi lebih lama agar user sempat baca detail --}}
                            "
                            x-show="show" x-transition:enter="transition ease-out duration-300"
                            x-transition:enter-start="opacity-0 scale-90 -translate-y-10"
                            x-transition:enter-end="opacity-100 scale-100 translate-y-0"
                            x-transition:leave="transition ease-in duration-200"
                            class="fixed inset-0 z-[999] flex items-center justify-center p-4 bg-black/40 backdrop-blur-[2px]"
                            style="display: none;">

                            <div
                                class="relative w-full max-w-[420px] bg-[#1a1f2b] rounded-[32px] p-8 shadow-2xl border border-white/5">
                                {{-- Tombol Close X --}}
                                <button @click="show = false"
                                    class="absolute right-6 top-6 text-gray-500 hover:text-white transition-colors">
                                    <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M6 18L18 6M6 6l12 12" />
                                    </svg>
                                </button>

                                {{-- Icon Warning --}}
                                <div class="flex justify-center mb-4">
                                    <div
                                        class="relative flex h-16 w-16 items-center justify-center rounded-full bg-[#f68b1e]/10">
                                        <div class="absolute inset-0 animate-pulse rounded-full bg-[#f68b1e]/5">
                                        </div>
                                        <svg class="h-8 w-8 text-[#f68b1e]" fill="none" viewBox="0 0 24 24"
                                            stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                                        </svg>
                                    </div>
                                </div>

                                {{-- Text Content --}}
                                <h3 class="mb-2 text-xl font-bold text-white text-center" x-text="title"></h3>
                                <p class="mb-4 text-sm leading-relaxed text-gray-400 text-center" x-text="message">
                                </p>

                                {{-- AREA DETAIL ERROR (Jika Ada) --}}
                                <template x-if="details.length > 0">
                                    <div
                                        class="mb-6 max-h-40 overflow-y-auto bg-black/20 rounded-2xl p-4 border border-white/5 custom-scrollbar">
                                        <template x-for="(error, index) in details" :key="index">
                                            <div class="flex gap-2 mb-2 last:mb-0">
                                                <span class="text-[#f68b1e]">•</span>
                                                <span class="text-xs text-left text-gray-300" x-text="error"></span>
                                            </div>
                                        </template>
                                    </div>
                                </template>

                                {{-- Action Button --}}
                                <button @click="show = false"
                                    class="w-full rounded-xl bg-[#f68b1e] py-3 text-sm font-bold text-white shadow-lg shadow-[#f68b1e]/20 hover:bg-[#e07a1b] transition-all active:scale-95">
                                    Perbaiki Sekarang
                                </button>
                            </div>
                        </div>

                        <!-- Header -->
                        <div
                            class="flex-none items-center justify-between p-6 border-b border-gray-100 dark:border-white/[0.05]">
                            <div>
                                <h3 class="text-xl font-bold text-gray-800 dark:text-white/90">Review & Validasi
                                    Data
                                    Data
                                </h3>
                                <p class="text-theme-sm text-gray-500 dark:text-gray-400 mt-1">Perbaiki typo atau
                                    kesalahan sebelum disimpan ke database</p>
                            </div>
                            {{-- Tombol close sudah ada di komponen x-modal kamu, jadi ini bisa dikosongkan atau biarkan --}}
                        </div>

                        <!-- Tab Navigasi  -->
                        <div
                            class="flex-none px-6 pt-4 bg-gray-50/50 dark:bg-white/[0.02] border-b border-gray-100 dark:border-white/[0.05]">
                            <div class="flex items-center gap-4 overflow-x-auto custom-scrollbar">
                                <button wire:click="$set('activeSheet', 'all')"
                                    class="pb-3 text-theme-sm font-medium relative transition-colors {{ $activeSheet === 'all' ? 'text-brand-500' : 'text-gray-500 dark:text-gray-400 hover:text-gray-700' }}">
                                    Semua Halaman
                                    @if ($activeSheet === 'all')
                                        <span
                                            class="absolute bottom-0 left-0 w-full h-0.5 bg-brand-500 rounded-full"></span>
                                    @endif
                                </button>

                                @foreach ($rows as $idx => $sheet)
                                    <button wire:click="$set('activeSheet', {{ $idx }})"
                                        class="pb-3 text-theme-sm font-medium relative transition-colors {{ $activeSheet === $idx ? 'text-brand-500' : 'text-gray-500 dark:text-gray-400 hover:text-gray-700' }}">
                                        {{ $sheet['name'] }}
                                        @if ($activeSheet === $idx)
                                            <span
                                                class="absolute bottom-0 left-0 w-full h-0.5 bg-brand-500 rounded-full"></span>
                                        @endif
                                    </button>
                                @endforeach
                            </div>
                        </div>

                        {{-- Date PO dan On site Date --}}
                        @if ($activeSheet !== 'all')
                            <div
                                class="px-6 py-3 bg-gray-50/50 dark:bg-white/[0.02] border-b border-gray-100 dark:border-white/[0.05]">
                                <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">

                                    {{-- BAGIAN KIRI: TANGGAL (Disederhanakan) --}}
                                    <div class="flex items-center gap-6">
                                        {{-- Input PO Date --}}
                                        <div class="flex items-center gap-2">
                                            <label
                                                class="text-[10px] font-bold {{ $this->isDateInvalid($activeSheet) ? 'text-red-500' : 'text-gray-400' }} uppercase">PO:</label>
                                            <input type="date" wire:model.live="rows.{{ $activeSheet }}.po_date"
                                                wire:key="po-date-{{ $activeSheet }}" onclick="this.showPicker()"
                                                class="bg-transparent border-b {{ $this->isDateInvalid($activeSheet) ? 'border-red-500 text-red-600' : 'border-brand-500 text-gray-800 dark:text-white' }} text-xs font-semibold outline-none cursor-pointer">
                                        </div>

                                        {{-- Input On Site Date --}}
                                        <div class="flex items-center gap-2">
                                            <label
                                                class="text-[10px] font-bold {{ $this->isDateInvalid($activeSheet) ? 'text-red-500' : 'text-gray-400' }} uppercase">On
                                                Site:</label>
                                            <input type="date"
                                                wire:model.live="rows.{{ $activeSheet }}.on_site_date"
                                                wire:key="onsite-date-{{ $activeSheet }}"
                                                onclick="this.showPicker()"
                                                class="bg-transparent border-b {{ $this->isDateInvalid($activeSheet) ? 'border-red-500 text-red-600' : 'border-brand-500 text-gray-800 dark:text-white' }} text-xs font-semibold outline-none cursor-pointer">
                                        </div>

                                        {{-- Error Icon (Hanya Icon agar hemat tempat) --}}
                                        @if ($this->isDateInvalid($activeSheet))
                                            <span title="On Site Date tidak boleh mendahului PO Date!"
                                                class="text-red-500 animate-pulse">
                                                <svg class="h-5 w-5" fill="currentColor" viewBox="0 0 20 20">
                                                    <path fill-rule="evenodd"
                                                        d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7 4a1 1 0 11-2 0 1 1 0 012 0zm-1-9a1 1 0 00-1 1v4a1 1 0 102 0V6a1 1 0 00-1-1z"
                                                        clip-rule="evenodd" />
                                                </svg>
                                            </span>
                                        @endif
                                    </div>

                                    {{-- BAGIAN KANAN: SEARCHING --}}
                                    <div class="relative w-full md:w-64">
                                        <span class="absolute inset-y-0 left-0 flex items-center pl-3 text-gray-400">
                                            <svg class="h-4 w-4" fill="none" stroke="currentColor"
                                                viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                    d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                                            </svg>
                                        </span>
                                        <input wire:model.live="searchSheet" type="text"
                                            placeholder="Cari barang di sheet ini..."
                                            class="w-full pl-9 pr-4 py-1.5 text-xs rounded-lg border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 dark:text-white focus:ring-1 focus:ring-brand-500 outline-none transition-all">
                                    </div>
                                </div>
                            </div>
                        @endif


                        <!-- Main Body (Table Area) -->
                        <div class="flex-1 overflow-y-auto min-h-0">
                            {{-- Typo Fuzzy cek --}}
                            @if (!empty($suggestions))
                                <div x-data="{ open: false }" class="px-6 pt-4">
                                    <x-ui.alert variant="warning">
                                        <div class="flex items-center justify-between">
                                            <div class="flex items-center gap-2">
                                                <span class="font-bold text-sm text-yellow-800 dark:text-yellow-500">
                                                    {{ count($suggestions) }} Typo Terdeteksi
                                                </span>
                                                <span class="text-xs text-yellow-700/70 hidden sm:inline">| Periksa
                                                    kemiripan nama barang</span>
                                            </div>

                                            {{-- Tombol mungil untuk buka/tutup --}}
                                            <button @click="open = !open" type="button"
                                                class="text-[10px] font-black uppercase tracking-widest bg-yellow-500/10 hover:bg-yellow-500/20 px-2 py-1 rounded-md transition-colors text-yellow-700">
                                                <span x-show="!open">Lihat Detail</span>
                                                <span x-show="open">Tutup</span>
                                            </button>
                                        </div>

                                        {{-- Detail Box: Dibatasi tingginya (max-h) agar tidak makan tempat --}}
                                        <div x-show="open" x-collapse
                                            class="mt-3 border-t border-yellow-500/10 pt-3">
                                            <div class="max-h-[100px] overflow-y-auto custom-scrollbar pr-2">
                                                <div class="grid grid-cols-1 md:grid-cols-2 gap-2">
                                                    @foreach ($suggestions as $sugg)
                                                        <div
                                                            class="flex flex-col bg-black/5 dark:bg-black/20 p-2 rounded-lg text-[11px] gap-1">
                                                            <div class="flex items-center justify-between">
                                                                <span class="truncate">
                                                                    <span
                                                                        class="font-bold text-gray-800 dark:text-white">{{ $sugg['word1'] }}</span>
                                                                    <span class="text-gray-400 mx-1">≈</span>
                                                                    <span
                                                                        class="font-bold text-gray-800 dark:text-white">{{ $sugg['word2'] }}</span>
                                                                </span>
                                                                <span
                                                                    class="shrink-0 text-yellow-600 font-mono font-bold">{{ $sugg['percent'] }}%</span>
                                                            </div>

                                                            {{-- Info Lokasi Sheet --}}
                                                            <div
                                                                class="flex flex-wrap gap-1 mt-1 pt-1 border-t border-yellow-500/10">
                                                                <span
                                                                    class="text-[9px] text-gray-400 uppercase">Lokasi:</span>
                                                                <span
                                                                    class="text-[9px] bg-yellow-500/10 text-yellow-700 px-1.5 rounded border border-yellow-500/20">
                                                                    {{ $sugg['word1'] }} ({{ $sugg['sheet1'] }})
                                                                </span>
                                                                <span
                                                                    class="text-[9px] bg-blue-500/10 text-blue-700 px-1.5 rounded border border-blue-500/20">
                                                                    {{ $sugg['word2'] }} ({{ $sugg['sheet2'] }})
                                                                </span>
                                                            </div>
                                                        </div>
                                                    @endforeach

                                                </div>
                                            </div>
                                        </div>
                                    </x-ui.alert>
                                </div>
                            @endif

                            {{-- tabel --}}
                            <table class="min-w-full text-left">
                                <thead class="sticky top-0 bg-white dark:bg-gray-900 z-10">
                                    <tr class="border-b border-gray-100 dark:border-white/[0.05]">
                                        <th
                                            class="px-6 py-3 text-theme-xs font-medium text-gray-500 uppercase dark:text-gray-400">
                                            Nama Barang</th>
                                        <th
                                            class="px-6 py-3 text-theme-xs font-medium text-gray-500 uppercase dark:text-gray-400">
                                            Satuan</th>
                                        <th
                                            class="px-6 py-3 text-theme-xs font-medium text-gray-500 uppercase dark:text-gray-400 text-right">
                                            Jumlah</th>
                                        <th
                                            class="px-6 py-3 text-theme-xs font-medium text-gray-500 uppercase dark:text-gray-400 text-right">
                                            Total Harga</th>
                                        <th class="px-6 py-3 text-right"></th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-100 dark:divide-white/[0.05]">
                                    @php
                                        if ($activeSheet === 'all') {
                                            // WAJIB: Agregasi agar Nama Barang yang sama terjumlah
                                            $dataReview = collect($rows)
                                                ->pluck('data')
                                                ->flatten(1)
                                                ->groupBy('nama_barang')
                                                ->map(function ($group) {
                                                    return [
                                                        'nama_barang' => $group->first()['nama_barang'],
                                                        'satuan' => $group->first()['satuan'],
                                                        'jumlah' => $group->sum('jumlah'),
                                                        'total_harga' => $group->sum('total_harga'),
                                                    ];
                                                })
                                                ->values()
                                                ->toArray();
                                        } else {
                                            $dataReview = $rows[$activeSheet]['data'] ?? [];
                                        }

                                        // 2. FILTER DATA BERDASARKAN SEARCH (TAMBAHKAN BLOK INI)
                                        if (!empty($searchSheet)) {
                                            $dataReview = collect($dataReview)
                                                ->filter(function ($item) {
                                                    return str_contains(
                                                        strtolower($item['nama_barang']),
                                                        strtolower($this->searchSheet),
                                                    );
                                                })
                                                ->toArray();
                                        }
                                    @endphp


                                    @foreach ($dataReview as $rIdx => $rData)
                                        <tr wire:key="modal-row-{{ $activeSheet }}-{{ $rIdx }}"
                                            class="hover:bg-gray-50/50 dark:hover:bg-white/[0.02]">
                                            @if ($activeSheet !== 'all' && $editingRow === [$activeSheet, $rIdx])
                                                {{-- MODE EDIT --}}
                                                <td class="px-6 py-3">
                                                    <input wire:model="editForm.nama_barang" type="text"
                                                        class="w-full px-2 py-1 text-theme-sm rounded border border-gray-300 bg-white shadow-sm focus:border-brand-500 focus:ring-1 focus:ring-brand-500 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
                                                </td>
                                                <td class="px-6 py-3">
                                                    <input wire:model="editForm.satuan" type="text"
                                                        class=" w-full px-2 py-1 text-theme-sm rounded border border-gray-300 bg-white shadow-sm focus:border-brand-500 focus:ring-1 focus:ring-brand-500 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
                                                </td>
                                                <td class="px-6 py-3 text-right">
                                                    <input wire:model="editForm.jumlah" type="number"
                                                        class=" w-full px-2 py-1 text-theme-sm rounded border border-gray-300 bg-white shadow-sm focus:border-brand-500 focus:ring-1 focus:ring-brand-500 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90 text-right">
                                                </td>
                                                <td class="px-6 py-3 text-right">
                                                    <input wire:model="editForm.total_harga" type="number"
                                                        class="w-full px-2 py-1 text-theme-sm border border-gray-300 rounded dark:border-gray-700 dark:bg-gray-900 dark:text-white/90 text-right">
                                                </td>
                                                <td class="px-6 py-3 text-right">
                                                    <div class="flex items-center justify-end gap-3">
                                                        {{-- Tombol Simpan dengan Animasi Loading --}}
                                                        <button wire:click="saveEdit" wire:loading.attr="disabled"
                                                            class="inline-flex items-center gap-2 rounded-lg bg-success-600 px-4 py-2 text-theme-xs font-bold text-white shadow-sm hover:bg-success-700 transition-all disabled:opacity-70 uppercase tracking-wider">

                                                            {{-- Ikon Spinner (Hanya muncul saat loading) --}}
                                                            <svg wire:loading wire:target="saveEdit"
                                                                class="h-3 w-3 animate-spin text-white"
                                                                xmlns="http://www.w3.org" fill="none"
                                                                viewBox="0 0 24 24">
                                                                <circle class="opacity-25" cx="12"
                                                                    cy="12" r="10" stroke="currentColor"
                                                                    stroke-width="4">
                                                                </circle>
                                                                <path class="opacity-75" fill="currentColor"
                                                                    d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z">
                                                                </path>
                                                            </svg>

                                                            {{-- Teks Berubah saat Loading --}}
                                                            <span wire:loading.remove
                                                                wire:target="saveEdit">Simpan</span>
                                                            <span wire:loading wire:target="saveEdit">Proses...</span>
                                                        </button>

                                                        {{-- Tombol Batal (Outline Style) --}}
                                                        <button wire:click="cancelEdit" type="button"
                                                            class="text-theme-xs font-bold text-gray-500 hover:text-red-500 dark:text-gray-400 dark:hover:text-red-400 uppercase tracking-wider transition-colors">
                                                            Batal
                                                        </button>
                                                    </div>

                                                </td>
                                            @else
                                                {{-- MODE TAMPIL --}}
                                                <td
                                                    class="px-6 py-3 text-theme-sm font-medium text-gray-800 dark:text-white/90">
                                                    {{ $rData['nama_barang'] }}</td>
                                                <td class="px-6 py-3 text-theme-sm text-gray-500 dark:text-gray-400">
                                                    {{ $rData['satuan'] }}</td>
                                                <td
                                                    class="px-6 py-3 text-theme-sm text-right text-gray-800 dark:text-white/90">
                                                    {{ number_format($rData['jumlah']) }}</td>
                                                <td
                                                    class="px-6 py-3 text-theme-sm text-right text-success-600 font-medium">
                                                    Rp {{ number_format($rData['total_harga'], 0, ',', '.') }}</td>

                                                <td class="px-6 py-3 text-right">
                                                    @if ($activeSheet !== 'all')
                                                        <button
                                                            wire:click="editItem({{ $activeSheet }}, {{ $rIdx }})"
                                                            class="inline-flex items-center gap-1.5 text-brand-500 hover:text-brand-600 p-1.5 rounded-lg transition-colors ml-auto">
                                                            {{-- Icon Edit --}}
                                                            <svg class="h-4 w-4" fill="none" stroke="currentColor"
                                                                viewBox="0 0 24 24">
                                                                <path stroke-linecap="round" stroke-linejoin="round"
                                                                    stroke-width="2"
                                                                    d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z" />
                                                            </svg>
                                                            {{-- Teks Edit dengan font mungil TailAdmin --}}
                                                            <span
                                                                class="text-theme-xs font-medium uppercase tracking-wider">Edit</span>
                                                        </button>
                                                    @endif
                                                </td>
                                            @endif
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>

                        <!-- Footer -->
                        <div
                            class="p-6 border-t border-gray-100 dark:border-white/[0.05] bg-gray-50 dark:bg-white/[0.02] flex flex-col sm:flex-row justify-between items-center gap-4">
                            <div class="text-theme-sm text-gray-500 dark:text-gray-400">
                                Total Item: <span
                                    class="font-bold text-gray-800 dark:text-white">{{ count($dataReview) }}</span>
                            </div>
                            <div class="flex gap-3 w-full sm:w-auto">
                                <button wire:click="saveToDatabase" wire:loading.attr="disabled"
                                    class="flex-1 sm:flex-none px-6 py-2 bg-success-600 text-white rounded-lg text-theme-sm font-bold shadow-lg shadow-success-600/20 hover:bg-success-700 transition-all">
                                    <span wire:loading.remove wire:target="saveToDatabase">Simpan Ke Database</span>
                                    <span wire:loading wire:target="saveToDatabase">Menyimpan...</span>
                                </button>

                            </div>
                        </div>

                    </x-ui.modal>
                @endif


                {{-- Detail Tabel --}}
                @if ($rows)
                    {{-- Navigasi Tab --}}
                    <div class="px-6 border-b border-gray-100 dark:border-white/[0.05]">
                        <div class="flex items-center gap-4 overflow-x-auto custom-scrollbar">

                            {{-- Tombol Semua Halaman --}}
                            <button wire:click="$set('activeSheet', 'all')"
                                class="pb-3 text-theme-sm font-medium transition-colors relative {{ $activeSheet === 'all' ? 'text-brand-600 dark:text-brand-500' : 'text-gray-500 hover:text-gray-700 dark:text-gray-400 dark:hover:text-gray-200' }}">
                                Semua Halaman (Total)
                                @if ($activeSheet === 'all')
                                    <span
                                        class="absolute bottom-0 left-0 w-full h-0.5 bg-brand-600 dark:bg-brand-500 rounded-full"></span>
                                @endif
                            </button>

                            {{-- Looping Sheet --}}
                            @foreach ($rows as $index => $sheet)
                                <button wire:click="$set('activeSheet', {{ $index }})"
                                    class="pb-3 text-theme-sm font-medium transition-colors relative {{ $activeSheet == $index && $activeSheet !== 'all' ? 'text-brand-600 dark:text-brand-500' : 'text-gray-500 hover:text-gray-700 dark:text-gray-400 dark:hover:text-gray-200' }}">
                                    {{ $sheet['name'] }}
                                    @if ($activeSheet == $index && $activeSheet !== 'all')
                                        <span
                                            class="absolute bottom-0 left-0 w-full h-0.5 bg-brand-600 dark:bg-brand-500 rounded-full"></span>
                                    @endif
                                </button>
                            @endforeach
                        </div>
                    </div>



                    {{-- Area Tabel --}}
                    <div class="overflow-auto max-h-96 border rounded-lg dark:border-gray-700">
                        <table class="min-w-full text-sm">
                            {{-- Tambahkan bg-white dan dark:bg-gray-900 (atau warna background card kamu) serta z-10 --}}
                            <thead
                                class="sticky top-0 z-10 bg-white dark:bg-gray-700 border-b border-gray-100 dark:border-white/[0.05]">
                                <tr>
                                    <th class="px-6 py-3 text-left">
                                        <p
                                            class="font-medium text-gray-500 text-theme-xs dark:text-gray-400 uppercase">
                                            Nama Barang</p>
                                    </th>
                                    <th class="px-6 py-3 text-left">
                                        <p
                                            class="font-medium text-gray-500 text-theme-xs dark:text-gray-400 uppercase">
                                            Satuan</p>
                                    </th>
                                    <th class="px-6 py-3 text-left">
                                        <p
                                            class="font-medium text-gray-500 text-theme-xs dark:text-gray-400 uppercase">
                                            Jumlah</p>
                                    </th>
                                    <th class="px-6 py-3 text-right">
                                        <p
                                            class="font-medium text-gray-500 text-theme-xs dark:text-gray-400 uppercase">
                                            Total Harga</p>
                                    </th>
                                    {{-- Kolom kosong untuk header tombol Edit agar sejajar --}}
                                    <th class="px-6 py-3 text-right"></th>
                                </tr>
                            </thead>

                            <tbody>
                                @php
                                    if ($activeSheet === 'all') {
                                        $displayData = collect($rows)
                                            ->pluck('data')
                                            ->flatten(1)
                                            ->groupBy('nama_barang')
                                            ->map(function ($group) {
                                                return [
                                                    'nama_barang' => $group->first()['nama_barang'],
                                                    'satuan' => $group->first()['satuan'],
                                                    'jumlah' => $group->sum('jumlah'),
                                                    'total_harga' => $group->sum('total_harga'),
                                                ];
                                            })
                                            ->values()
                                            ->toArray();
                                    } else {
                                        $displayData = $rows[$activeSheet]['data'] ?? [];
                                    }
                                @endphp

                                @foreach ($displayData as $rowIndex => $row)
                                    <tr wire:key="row-{{ $activeSheet }}-{{ $rowIndex }}"
                                        class="border-gray-100 border-b dark:border-white/[0.05] hover:bg-gray-50/50 dark:hover:bg-white/[0.02] transition-colors">
                                        @if ($activeSheet !== 'all' && $editingRow === [$activeSheet, $rowIndex])
                                            {{-- MODE EDIT --}}
                                            <td class="px-6 py-3">
                                                <input type="text" wire:model="editForm.nama_barang"
                                                    class="w-full px-2 py-1 text-theme-sm rounded border border-gray-300 bg-white shadow-sm focus:border-brand-500 focus:ring-1 focus:ring-brand-500 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
                                            </td>
                                            <td class="px-6 py-3">
                                                <input type="text" wire:model="editForm.satuan"
                                                    class="w-full px-2 py-1 text-theme-sm rounded border border-gray-300 bg-white shadow-sm focus:border-brand-500 focus:ring-1 focus:ring-brand-500 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
                                            </td>
                                            <td class="px-6 py-3">
                                                <input type="number" wire:model="editForm.jumlah"
                                                    class="w-full px-2 py-1 text-theme-sm rounded border border-gray-300 bg-white shadow-sm focus:border-brand-500 focus:ring-1 focus:ring-brand-500 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
                                            </td>
                                            <td class="px-6 py-3">
                                                <input type="number" wire:model="editForm.total_harga"
                                                    class="w-full px-2 py-1 text-theme-sm text-right rounded border border-gray-300 bg-white shadow-sm focus:border-brand-500 focus:ring-1 focus:ring-brand-500 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
                                            </td>
                                            <td class="px-6 py-3">
                                                <div class="flex items-center gap-3">
                                                    {{-- Button Simpan dengan Loading State --}}
                                                    <button wire:click="saveEdit" wire:loading.attr="disabled"
                                                        wire:target="saveEdit"
                                                        class="inline-flex items-center gap-1.5 rounded-lg bg-brand-500 px-3 py-1.5 text-theme-xs font-bold text-white shadow-md hover:bg-brand-600 transition-all disabled:opacity-70 uppercase tracking-wider">

                                                        {{-- Spinner Icon (Otomatis muncul saat proses simpan) --}}
                                                        <svg wire:loading wire:target="saveEdit"
                                                            class="h-3 w-3 animate-spin text-white"
                                                            xmlns="http://www.w3.org" fill="none"
                                                            viewBox="0 0 24 24">
                                                            <circle class="opacity-25" cx="12" cy="12"
                                                                r="10" stroke="currentColor" stroke-width="4">
                                                            </circle>
                                                            <path class="opacity-75" fill="currentColor"
                                                                d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z">
                                                            </path>
                                                        </svg>

                                                        {{-- Teks berubah saat loading --}}
                                                        <span wire:loading.remove wire:target="saveEdit">Simpan</span>
                                                        <span wire:loading wire:target="saveEdit">...</span>
                                                    </button>

                                                    {{-- Button Batal --}}
                                                    <button wire:click="cancelEdit" wire:loading.attr="disabled"
                                                        class="text-theme-xs font-bold text-gray-500 hover:text-red-500 dark:text-gray-400 dark:hover:text-red-400 uppercase tracking-wider transition-colors">
                                                        Batal
                                                    </button>
                                                </div>

                                            </td>
                                        @else
                                            {{-- MODE TAMPIL (Style TailAdmin) --}}
                                            <td class="px-6 py-3">
                                                <p class="font-medium text-gray-800 text-theme-sm dark:text-white/90">
                                                    {{ $row['nama_barang'] }}
                                                </p>
                                            </td>
                                            <td class="px-6 py-3">
                                                <p class="text-gray-500 text-theme-sm dark:text-gray-400">
                                                    {{ $row['satuan'] }}
                                                </p>
                                            </td>
                                            <td class="px-6 py-3">
                                                <p class="text-gray-800 text-theme-sm dark:text-white/90">
                                                    {{ number_format($row['jumlah'], 0, ',', '.') }}
                                                </p>
                                            </td>
                                            <td class="px-6 py-3 text-right">
                                                <p class="text-theme-sm font-medium text-success-600">
                                                    <span
                                                        class="text-xs mr-0.5">Rp</span>{{ number_format($row['total_harga'], 0, ',', '.') }}
                                                </p>
                                            </td>
                                            <td class="px-6 py-3 text-right">
                                                @if ($activeSheet !== 'all')
                                                    <button
                                                        wire:click="editItem({{ $activeSheet }}, {{ $rowIndex }})"
                                                        class="text-brand-500 hover:text-brand-600 text-theme-xs font-medium uppercase">
                                                        Edit
                                                    </button>
                                                @endif
                                            </td>
                                        @endif
                                    </tr>
                                @endforeach

                                @if (count($displayData) === 0)
                                    <tr>
                                        <td colspan="5" class="px-6 py-10 text-center">
                                            <p class="text-gray-500 text-theme-sm">Tidak ada data untuk ditampilkan
                                            </p>
                                        </td>
                                    </tr>
                                @endif

                            </tbody>

                        </table>
                    </div>
                @endif

            </div>

        </div>

        {{-- RIGHT --}}
        <div class="bg-white dark:border-gray-800 dark:bg-white/[0.03] rounded-xl shadow p-6 space-y-4">
            <h3 class="font-semibold text-gray-700 dark:text-gray-200">Visualisasi</h3>

            <div class="space-y-3">
                {{-- Dropdown Pilih Halaman / Sumber Data --}}
                <div>
                    <label class="block text-xs font-medium text-gray-500 mb-1">Pilih Sumber Data:</label>
                    <select wire:model.live="activeSheet"
                        class="w-full px-3 py-2 border rounded-lg dark:bg-gray-700 dark:border-gray-600 dark:text-white">
                        <option value="all">Semua Halaman (Gabungan Total)</option>
                        @foreach ($rows as $index => $sheet)
                            <option value="{{ $index }}">{{ $sheet['name'] }}</option>
                        @endforeach
                    </select>
                </div>


                {{-- Dropdown Metrik --}}
                <div>
                    <label class="block text-xs font-medium text-gray-500 mb-1">Metrik Visualisasi:</label>
                    <select id="metric"
                        class="w-full px-3 py-2 border rounded-lg dark:bg-gray-700 dark:border-gray-600 dark:text-white">
                        <option value="jumlah">Jumlah Permintaan</option>
                        <option value="total_harga">Total Harga</option>
                    </select>
                </div>

                {{-- Dropdown Limit --}}
                <div>
                    <label class="block text-xs font-medium text-gray-500 mb-1">Tampilkan Teratas:</label>
                    <select id="topN"
                        class="w-full px-3 py-2 border rounded-lg dark:bg-gray-700 dark:border-gray-600 dark:text-white">
                        <option value="5">Top 5</option>
                        <option value="10" selected>Top 10</option>
                        <option value="20">Top 20</option>
                    </select>
                </div>
            </div>

            <button id="btnRender"
                class="w-full px-4 py-2 bg-brand-600 text-white rounded-lg hover:bg-brand-700 transition-colors font-medium">
                Update Chart
            </button>

            {{-- Container Chart dengan Tinggi Tetap --}}
            <div class="relative h-[400px] w-full mt-4 border-t pt-4 dark:border-gray-700">
                <canvas id="barChart"></canvas>
            </div>
        </div>

    </div>
    @push('scripts')
        {{-- CDN --}}
        <script src="https://cdn.jsdelivr.net/npm/xlsx@0.18.5/dist/xlsx.full.min.js"></script>
        <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
        <script src="https://cdn.jsdelivr.net"></script>

        <script>
            let barChart;
            let currentData = [];

            function drawChart(dataInput) {
                if (!dataInput || dataInput.length === 0) return;

                const ctx = document.getElementById('barChart').getContext('2d');
                const metric = document.getElementById('metric').value;
                const topN = parseInt(document.getElementById('topN').value);

                // --- PROSES AGREGASI (PENGGABUNGAN NAMA YANG SAMA) ---
                let aggregated = dataInput.reduce((acc, curr) => {
                    const key = curr.nama_barang.toUpperCase().trim(); // Pastikan key seragam
                    if (!acc[key]) {
                        acc[key] = {
                            ...curr,
                            nama_barang: key
                        };
                    } else {
                        acc[key].jumlah += parseInt(curr.jumlah);
                        acc[key].total_harga += parseFloat(curr.total_harga);
                    }
                    return acc;
                }, {});

                // Ubah kembali dari object ke array agar bisa di-sort
                let finalData = Object.values(aggregated);

                // --- SORT DAN SLICE SEPERTI BIASA ---
                let sorted = [...finalData].sort((a, b) => b[metric] - a[metric]).slice(0, topN);

                if (barChart) barChart.destroy();

                barChart = new Chart(ctx, {
                    type: 'bar',
                    data: {
                        labels: sorted.map(item => item.nama_barang),
                        datasets: [{
                            label: metric === 'jumlah' ? 'Jumlah' : 'Total Harga',
                            data: sorted.map(item => item[metric]),
                            backgroundColor: metric === 'jumlah' ? '#3C50E0' : '#10B981',
                            borderRadius: 5
                        }]
                    },
                    options: {
                        indexAxis: 'y',
                        responsive: true,
                        maintainAspectRatio: false,
                        scales: {
                            y: {
                                ticks: {
                                    autoSkip: false, // <--- PAKSA SEMUA LABEL TAMPIL
                                    font: {
                                        size: 10 // Kecilkan sedikit font jika data sangat padat (misal Top 20)
                                    }
                                }
                            }
                        },
                        plugins: {
                            legend: {
                                display: false
                            }
                        }
                    }

                });
            }


            // 1. Tangkap event dari Livewire (saat ganti tab atau baru upload)
            window.addEventListener('renderChart', event => {
                currentData = event.detail.data;
                drawChart(currentData);
            });

            // 2. Listener untuk tombol Render/Filter manual
            document.getElementById('btnRender').addEventListener('click', () => {
                drawChart(currentData);
            });

            // 3. Listener jika dropdown diganti langsung berubah
            document.getElementById('metric').addEventListener('change', () => drawChart(currentData));
            document.getElementById('topN').addEventListener('change', () => drawChart(currentData));
        </script>
    @endpush

</div>
