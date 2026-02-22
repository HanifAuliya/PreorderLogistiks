<?php

use Livewire\Component;
use Livewire\WithPagination;
use App\Models\Logistik;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\Attributes\On; // Import ini di atas

new class extends Component {
    use WithPagination; // Menyimpan status search di URL agar saat di-refresh tidak hilang

    #[Url]
    public $search = '';

    public $perPage = 10;

    #[Url]
    public $filterBulan = '';

    #[Computed]
    public function listBulan()
    {
        return Logistik::select('on_site_date')->orderBy('on_site_date', 'desc')->get()->groupBy(fn($date) => \Carbon\Carbon::parse($date->on_site_date)->format('Y-m'));
    }

    // Tampilan data logistik dengan pagination, search, dan filter bulan

    #[Url]
    public $filterSheet = ''; // Menyimpan status filter sheet di URL

    // Reset halaman jika filter sheet berubah
    public function updatingFilterSheet()
    {
        $this->resetPage();
    }

    #[Computed]
    public function listSheets()
    {
        // Mengambil daftar nama sheet yang unik dari database
        return Logistik::select('sheet_name')->distinct()->whereNotNull('sheet_name')->orderBy('sheet_name', 'asc')->pluck('sheet_name');
    }

    #[Computed]
    public function logistikData()
    {
        return Logistik::query()
            ->when($this->search, fn($q) => $q->where('nama_barang', 'like', '%' . $this->search . '%'))
            // Filter Bulan (Universal)
            ->when($this->filterBulan, function ($q) {
                $date = \Carbon\Carbon::parse($this->filterBulan);
                $q->whereYear('on_site_date', $date->year)->whereMonth('on_site_date', $date->month);
            })
            // Filter Sheet Name
            ->when($this->filterSheet, fn($q) => $q->where('sheet_name', $this->filterSheet))
            ->selectRaw('nama_barang, SUM(jumlah) as total_volume, SUM(total_harga) as grand_total, MAX(on_site_date) as max_onsite')
            ->groupBy('nama_barang')
            ->orderBy($this->sortField, $this->sortDirection)
            ->paginate($this->perPage);
    }

    public function updatingFilterBulan()
    {
        $this->resetPage();
    }

    public $suggestions = [];

    // Cek typo saat input Nama Barang berubah
    // Tambahkan fungsi ini agar user bisa klik saran nama
    public function applySuggestion($correctName)
    {
        $this->editNama = $correctName;
        $this->suggestions = [];
    }

    public $showEditModal = false;

    // Properti untuk Form Edit
    public $editingId;
    public $editNama, $editJumlah, $editHarga, $editPoDate, $editOnSiteDate;

    // Cek typo saat input Nama Barang berubah
    public function updatedEditNama($value)
    {
        $this->suggestions = [];
        if (strlen($value) < 3) {
            return;
        }

        // Ambil nama unik saja dari DB
        $existingNames = Logistik::where('id', '!=', $this->editingId)->distinct()->pluck('nama_barang');

        foreach ($existingNames as $name) {
            $distance = levenshtein(strtolower($value), strtolower($name));
            $similarity = (1 - $distance / max(strlen($value), strlen($name))) * 100;

            if ($similarity >= 80 && $similarity < 100) {
                $this->suggestions[] = [
                    'word' => $name,
                    'percent' => round($similarity, 1),
                ];
            }
        }
        // Urutkan berdasarkan kemiripan tertinggi
        usort($this->suggestions, fn($a, $b) => $b['percent'] <=> $a['percent']);
    }

    public function update()
    {
        try {
            // Validasi input
            $this->validate(
                [
                    'editNama' => 'required|min:3',
                    'editPoDate' => 'required|date',
                    'editOnSiteDate' => 'required|date|after_or_equal:editPoDate',
                ],
                [
                    'editOnSiteDate.after_or_equal' => 'Tanggal ON SITE tidak boleh sebelum tanggal PO.',
                ],
            );

            // Cek Duplikat Manual (Konversi ke UPPER untuk pengecekan akurat)
            $namaUpper = Str::upper($this->editNama);
            $isDuplicate = Logistik::where('nama_barang', $namaUpper)->where('po_date', $this->editPoDate)->where('id', '!=', $this->editingId)->exists();

            if ($isDuplicate) {
                $this->dispatch('error-updated', type: 'warning', title: 'DATA DUPLIKAT!', message: "Barang [{$namaUpper}] sudah terdaftar di tanggal PO ini.", details: ['Database menolak nama yang sama pada tanggal yang sama.']);
                return;
            }

            // Proses Simpan (Huruf Kapital Semua)
            $item = Logistik::findOrFail($this->editingId);
            $item->update([
                'nama_barang' => $namaUpper,
                'jumlah' => $this->editJumlah,
                'total_harga' => $this->editHarga,
                'po_date' => $this->editPoDate,
                'on_site_date' => $this->editOnSiteDate,
            ]);

            $this->showEditModal = false;

            // Notifikasi SUKSES (Warna Hijau)
            $this->dispatch('error-updated', type: 'success', title: 'BERHASIL!', message: 'Data logistik telah diperbarui dengan sukses.', details: []);
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->dispatch('error-updated', type: 'warning', title: 'VALIDASI GAGAL', message: 'Ada kesalahan pada input data:', details: $e->validator->errors()->all());
        } catch (\Exception $e) {
            $this->dispatch('error-updated', type: 'error', title: 'SISTEM ERROR', message: $e->getMessage(), details: []);
        }
    }

    public function updatingSearch()
    {
        $this->resetPage();
    }

    public function edit($id)
    {
        $item = Logistik::findOrFail($id);
        $this->editingId = $item->id;
        $this->editNama = $item->nama_barang;
        $this->editJumlah = $item->jumlah;
        $this->editHarga = $item->total_harga;
        $this->editPoDate = $item->po_date;
        $this->editOnSiteDate = $item->on_site_date;

        $this->showEditModal = true;
    }

    public function delete($id)
    {
        // Cari data
        $item = Logistik::find($id);

        if ($item) {
            $item->delete();

            // Kirim sinyal sukses untuk memicu SweetAlert sukses (jika ada)
            $this->dispatch('error-updated', type: 'success', title: 'Terhapus', message: 'Data logistik berhasil dihapus.');
        }
    }

    // Tambahkan property untuk melacak baris mana yang dibuka
    public $expandedRows = [];

    public function toggleRow($namaBarang)
    {
        if (in_array($namaBarang, $this->expandedRows)) {
            $this->expandedRows = array_diff($this->expandedRows, [$namaBarang]);
        } else {
            $this->expandedRows[] = $namaBarang;
        }
    }

    // Di dalam class komponen kamu
    public $sortField = 'max_onsite'; // Default sort
    public $sortDirection = 'desc';

    public function sortBy($field)
    {
        if ($this->sortField === $field) {
            $this->sortDirection = $this->sortDirection === 'asc' ? 'desc' : 'asc';
        } else {
            $this->sortField = $field;
            $this->sortDirection = 'asc';
        }
    }

    #[On('triggerDelete')]
    public function triggerDelete($id)
    {
        $this->delete($id);
    }
};
?>



{{-- CARD WRAPPER UTAMA --}}
<div class="rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/[0.03] md:p-6 shadow-sm">

    {{-- Header & Search Inside Card --}}

    <!-- Header & Search -->
    <div class="flex flex-col gap-2 px-5 mb-4 sm:flex-row sm:items-center sm:justify-between sm:px-6">
        <div>
            <h3 class="text-lg font-semibold text-gray-800 dark:text-white/90">Logistics Inventory</h3>
        </div>
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center">
            {{-- isi --}}
        </div>
    </div>
    <div class="rounded-2xl border border-gray-200 bg-white pt-4 dark:border-gray-800 dark:bg-white/[0.03]">
        <!-- Header & Search -->
        <div class="flex flex-col gap-4 px-5 mb-6 sm:flex-row sm:items-center sm:justify-between sm:px-6">

            <!-- SISI KIRI: SEARCH -->
            <div class="relative">
                <button type="button" class="absolute -translate-y-1/2 left-4 top-1/2">
                    <svg class="fill-gray-500 dark:fill-gray-400" width="20" height="20" viewBox="0 0 20 20"
                        fill="none">
                        <path fill-rule="evenodd" clip-rule="evenodd"
                            d="M3.04199 9.37381C3.04199 5.87712 5.87735 3.04218 9.37533 3.04218C12.8733 3.04218 15.7087 5.87712 15.7087 9.37381C15.7087 12.8705 12.8733 15.7055 9.37533 15.7055C5.87735 15.7055 3.04199 12.8705 3.04199 9.37381ZM9.37533 1.54218C5.04926 1.54218 1.54199 5.04835 1.54199 9.37381C1.54199 13.6993 5.04926 17.2055 9.37533 17.2055C11.2676 17.2055 13.0032 16.5346 14.3572 15.4178L17.1773 18.2381C17.4702 18.531 17.945 18.5311 18.2379 18.2382C18.5308 17.9453 18.5309 17.4704 18.238 17.1775L15.4182 14.3575C16.5367 13.0035 17.2087 11.2671 17.2087 9.37381C17.2087 5.04835 13.7014 1.54218 9.37533 1.54218Z" />
                    </svg>
                </button>
                <input wire:model.live.debounce.300ms="search" type="text" placeholder="Search items or sheet..."
                    class="h-[42px] w-full rounded-lg border border-gray-300 bg-transparent py-2.5 pl-[42px] pr-4 text-sm text-gray-800 shadow-theme-xs placeholder:text-gray-400 focus:border-blue-300 focus:outline-none focus:ring-2 focus:ring-blue-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90 dark:placeholder:text-white/30 dark:focus:border-blue-800 xl:w-[300px]" />
            </div>

            <!-- SISI KANAN: GROUP CONTROLS -->
            <div class="flex flex-wrap items-center gap-3 sm:gap-4">

                <!-- Entries Control -->
                <div
                    class="flex items-center gap-2 px-3 py-1.5 bg-gray-50 dark:bg-white/5 rounded-lg border border-gray-100 dark:border-white/10">
                    <label class="text-[10px] font-black uppercase text-gray-400">Show</label>
                    <select wire:model.live="perPage"
                        class="bg-transparent border-none p-0 text-xs font-bold text-amber-600 outline-none focus:ring-0">
                        <option value="5">5</option>
                        <option value="10">10</option>
                        <option value="25">25</option>
                        <option value="50">50</option>
                    </select>
                </div>

                <!-- Filter Sheet Name (Gaya Template) -->
                <div x-data="{ openSheet: false }" class="relative">
                    <button @click="openSheet = !openSheet"
                        class="flex h-[42px] items-center gap-2 px-3 rounded-lg border border-gray-200 bg-white text-xs font-semibold text-gray-700 hover:border-blue-500 transition-all dark:bg-gray-900 dark:border-gray-800 dark:text-gray-300">
                        <svg class="w-4 h-4 text-blue-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path
                                d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"
                                stroke-width="2" stroke-linecap="round" />
                        </svg>
                        <span class="truncate max-w-[80px]">{{ $filterSheet ?: 'All Sheets' }}</span>
                        <svg class="w-3 h-3 transition-transform" :class="openSheet ? 'rotate-180' : ''" fill="none"
                            stroke="currentColor" viewBox="0 0 24 24">
                            <path d="M19 9l-7 7-7-7" stroke-width="2" />
                        </svg>
                    </button>

                    <div x-show="openSheet" @click.outside="openSheet = false" x-transition
                        class="absolute right-0 mt-2 z-50 w-48 bg-white border border-gray-100 shadow-xl rounded-xl dark:bg-gray-dark dark:border-gray-800 overflow-hidden">
                        <div class="max-h-[200px] overflow-y-auto p-1.5 custom-scrollbar">
                            <button wire:click="$set('filterSheet', '')" @click="openSheet = false"
                                class="flex w-full px-3 py-2 text-[10px] font-bold uppercase {{ $filterSheet == '' ? 'bg-blue-50 text-blue-600' : 'text-gray-500 hover:bg-gray-50' }} rounded-lg">
                                All Sheets
                            </button>
                            <div class="my-1 border-t border-gray-50"></div>
                            @foreach ($this->listSheets as $sheet)
                                <button wire:click="$set('filterSheet', '{{ $sheet }}')"
                                    @click="openSheet = false"
                                    class="flex w-full px-3 py-2 text-xs font-semibold {{ $filterSheet == $sheet ? 'bg-blue-50 text-blue-600' : 'text-gray-600 hover:bg-gray-50' }} rounded-lg">
                                    {{ $sheet }}
                                </button>
                            @endforeach
                        </div>
                    </div>
                </div>


                <!-- Filter Bulan -->
                <div x-data="{ openFilter: false }" class="relative">
                    <button @click="openFilter = !openFilter"
                        class="flex items-center h-[42px] gap-2 px-4 py-2 text-sm font-medium text-gray-700 bg-white border border-gray-200 rounded-lg hover:bg-gray-50 dark:bg-gray-900 dark:border-gray-800 dark:text-gray-300 transition-all">
                        <svg class="w-4 h-4 text-amber-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path
                                d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"
                                stroke-width="2" stroke-linecap="round" />
                        </svg>
                        <span
                            class="truncate max-w-[100px]">{{ $filterBulan ? \Carbon\Carbon::parse($filterBulan)->translatedFormat('M Y') : 'Pilih Bulan' }}</span>
                        <svg class="w-3 h-3 transition-transform duration-200" :class="openFilter ? 'rotate-180' : ''"
                            fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path d="M19 9l-7 7-7-7" stroke-width="2" />
                        </svg>
                    </button>

                    <!-- Dropdown List dengan Scroll -->
                    <div x-show="openFilter" @click.outside="openFilter = false" x-transition
                        class="absolute right-0 mt-2 z-50 w-52 bg-white border border-gray-200 shadow-xl rounded-xl dark:bg-gray-dark dark:border-gray-800 overflow-hidden">
                        <div class="max-h-[250px] overflow-y-auto p-1.5">
                            <button wire:click="$set('filterBulan', '')" @click="openFilter = false"
                                class="flex w-full px-3 py-2 text-xs font-bold uppercase tracking-widest {{ $filterBulan == '' ? 'bg-amber-50 text-amber-600' : 'text-gray-500 hover:bg-gray-50' }} rounded-lg">
                                All Data
                            </button>
                            <div class="my-1 border-t border-gray-100 dark:border-white/5"></div>
                            @foreach ($this->listBulan as $bulan => $items)
                                <button wire:click="$set('filterBulan', '{{ $bulan }}')"
                                    @click="openFilter = false"
                                    class="flex w-full px-3 py-2 text-xs font-semibold {{ $filterBulan == $bulan ? 'bg-amber-50 text-amber-600' : 'text-gray-600 hover:bg-gray-50' }} rounded-lg">
                                    {{ \Carbon\Carbon::parse($bulan)->translatedFormat('F Y') }}
                                </button>
                            @endforeach
                        </div>
                    </div>
                </div>

                <!-- Reset Button (Sekarang sejajar di kanan) -->
                @if ($filterBulan || $search)
                    <button wire:click="$set('filterBulan', ''); $set('search', '')"
                        class="flex items-center justify-center w-[42px] h-[42px] text-red-500 bg-red-50 dark:bg-red-500/10 rounded-lg border border-red-100 dark:border-red-500/20 hover:bg-red-100 transition-colors"
                        title="Reset Filter">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path d="M6 18L18 6M6 6l12 12" stroke-width="2" stroke-linecap="round" />
                        </svg>
                    </button>
                @endif

            </div>
        </div>



        {{-- Modal edit --}}
        <div x-data="{ open: @entangle('showEditModal') }" x-show="open"
            class="fixed inset-0 z-[999] flex items-center justify-center p-4 bg-black/50 backdrop-blur-sm" x-cloak>

            <div
                class="w-full max-w-md bg-white dark:bg-[#1a1f2b] rounded-2xl p-6 shadow-2xl border border-white/5 overflow-hidden">
                <h3 class="text-xs font-black text-gray-400 mb-4 uppercase tracking-[0.2em]">Edit Logistics Entry</h3>

                <div class="space-y-4">
                    {{-- Input Nama & Typo Warning --}}
                    <div>
                        <label class="text-[10px] font-bold text-gray-500 uppercase tracking-widest">Nama Barang</label>
                        <input type="text" wire:model.live.debounce.500ms="editNama"
                            class="w-full mt-1 bg-gray-50 dark:bg-gray-900 border border-gray-200 dark:border-gray-700 rounded-xl px-4 py-2.5 text-xs text-gray-800 dark:text-white outline-none focus:border-blue-500 transition-all">

                        {{-- Floating Typo Alert Inside Modal --}}
                        @if (!empty($suggestions))
                            <div class="mt-2 p-2 bg-yellow-500/10 border border-yellow-500/20 rounded-lg">
                                <div class="flex items-center gap-2 mb-1">
                                    <span class="relative flex h-2 w-2">
                                        <span
                                            class="animate-ping absolute inline-flex h-full w-full rounded-full bg-yellow-400 opacity-75"></span>
                                        <span class="relative inline-flex rounded-full h-2 w-2 bg-yellow-500"></span>
                                    </span>
                                    <span class="text-[10px] font-bold text-yellow-600 uppercase">Kemiripan
                                        Terdeteksi</span>
                                </div>
                                @foreach ($suggestions as $s)
                                    <div class="text-[9px] text-gray-500 dark:text-gray-400 mb-1">
                                        Nama mirip dengan
                                        <button type="button" wire:click="$set('editNama', '{{ $s['word'] }}')"
                                            {{-- Agar bisa diklik untuk memperbaiki --}}
                                            class="font-bold text-gray-700 dark:text-gray-200 hover:text-blue-500 underline decoration-dotted">
                                            "{{ $s['word'] }}"
                                        </button>
                                        ({{ $s['percent'] }}%)
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    </div>

                    <div class="grid grid-cols-2 gap-4">
                        {{-- Date Picker PO --}}
                        <div x-data x-init="flatpickr($refs.po_date, { dateFormat: 'Y-m-d' })">
                            <label class="text-[10px] font-bold text-gray-500 uppercase tracking-widest">Tanggal
                                PO</label>
                            <div class="relative mt-1">
                                <input x-ref="po_date" type="text" wire:model="editPoDate" readonly
                                    class="w-full bg-gray-50 dark:bg-gray-900 border border-gray-200 dark:border-gray-700 rounded-xl px-4 py-2.5 text-[11px] text-gray-800 dark:text-white outline-none">
                            </div>
                        </div>

                        {{-- Date Picker On Site --}}
                        <div x-data x-init="flatpickr($refs.os_date, { dateFormat: 'Y-m-d' })">
                            <label class="text-[10px] font-bold text-gray-500 uppercase tracking-widest">Tanggal On
                                Site</label>
                            <div class="relative mt-1">
                                <input x-ref="os_date" type="text" wire:model="editOnSiteDate" readonly
                                    class="w-full bg-gray-50 dark:bg-gray-900 border border-gray-200 dark:border-gray-700 rounded-xl px-4 py-2.5 text-[11px] text-gray-800 dark:text-white outline-none">
                            </div>
                        </div>
                    </div>

                    {{-- Volume & Harga --}}
                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="text-[10px] font-bold text-gray-500 uppercase tracking-widest">Volume</label>
                            <input type="number" wire:model="editJumlah"
                                class="w-full mt-1 bg-gray-50 dark:bg-gray-900 border border-gray-200 dark:border-gray-700 rounded-xl px-4 py-2.5 text-xs text-gray-800 dark:text-white outline-none">
                        </div>
                        <div>
                            <label class="text-[10px] font-bold text-gray-500 uppercase tracking-widest">Total
                                Harga</label>
                            <input type="number" wire:model="editHarga"
                                class="w-full mt-1 bg-gray-50 dark:bg-gray-900 border border-gray-200 dark:border-gray-700 rounded-xl px-4 py-2.5 text-xs text-gray-800 dark:text-white outline-none">
                        </div>
                    </div>
                </div>

                {{-- Footer Buttons --}}
                <div class="mt-8 flex gap-3">
                    <button @click="open = false"
                        class="flex-1 px-4 py-3 text-[11px] font-black uppercase tracking-widest text-gray-400 hover:text-gray-600 transition-all">Cancel</button>
                    <button wire:click="update" wire:loading.attr="disabled"
                        class="flex-1 px-4 py-3 text-[11px] font-black uppercase tracking-widest text-white bg-blue-600 rounded-xl shadow-lg shadow-blue-500/20 hover:bg-blue-700 transition-all active:scale-95 disabled:opacity-50 disabled:cursor-not-allowed">
                        <div class="flex items-center justify-center gap-2">
                            {{-- Spinner Loading --}}
                            <svg wire:loading class="animate-spin h-4 w-4 text-white" xmlns="http://www.w3.org"
                                fill="none" viewBox="0 0 24 24">
                                <circle class="opacity-25" cx="12" cy="12" r="10"
                                    stroke="currentColor" stroke-width="4"></circle>
                                <path class="opacity-75" fill="currentColor"
                                    d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z">
                                </path>
                            </svg>
                            <span wire:loading.remove>Update Data</span>
                            <span wire:loading>Processing...</span>
                        </div>
                    </button>

                </div>
            </div>
        </div>

        <div x-data="{
            show: false,
            title: '',
            message: '',
            details: [],
            type: 'warning'
        }"
            x-on:error-updated.window="
        show = true; 
        type = $event.detail.type || 'warning';
        title = $event.detail.title || 'Alert!';
        message = $event.detail.message || '';
        details = $event.detail.details || [];
        if(type === 'success') setTimeout(() => show = false, 8000);
    "
            x-show="show" x-transition:enter="transition ease-out duration-300"
            x-transition:enter-start="opacity-0 scale-90 -translate-y-10"
            x-transition:enter-end="opacity-100 scale-100 translate-y-0"
            class="fixed inset-0 z-[99999]  flex items-center justify-center overflow-y-auto" x-cloak>

            <div
                class="relative w-full max-w-[400px] bg-[#1a1f2b] rounded-[32px] p-8 shadow-2xl border border-white/5">
                {{-- Icon Dinamis --}}
                <div class="flex justify-center mb-6">
                    {{-- Icon Success (Green) --}}
                    {{-- Icon Success (Green Check) --}}
                    <template x-if="type === 'success'">
                        <div
                            class="relative flex h-20 w-20 items-center justify-center rounded-full bg-green-500/10 text-green-500">
                            {{-- Efek Lingkaran Pulse --}}
                            <div class="absolute inset-0 animate-ping rounded-full bg-green-500/5"></div>

                            <svg class="h-12 w-12 text-green-500" fill="none" viewBox="0 0 24 24"
                                stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="3"
                                    d="M5 13l4 4L19 7" />
                            </svg>
                        </div>
                    </template>
                    {{-- Icon Warning/Error (Orange/Red) --}}
                    <template x-if="type !== 'success'">
                        <div
                            class="h-20 w-20 flex items-center justify-center rounded-full bg-orange-500/10 text-[#f68b1e]">
                            <svg class="h-10 w-10" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                            </svg>
                        </div>
                    </template>
                </div>

                <h3 class="mb-2 text-xl font-black text-white text-center uppercase tracking-tight" x-text="title">
                </h3>
                <p class="mb-6 text-sm text-gray-400 text-center leading-relaxed" x-text="message"></p>

                <template x-if="details.length > 0">
                    <div
                        class="mb-6 max-h-32 overflow-y-auto bg-black/40 rounded-2xl p-4 border border-white/5 custom-scrollbar">
                        <template x-for="error in details">
                            <div class="flex gap-2 mb-2 text-[11px] text-gray-300 items-start">
                                <span class="text-orange-500">•</span>
                                <span x-text="error"></span>
                            </div>
                        </template>
                    </div>
                </template>

                <button @click="show = false"
                    :class="type === 'success' ? 'bg-green-600 shadow-green-500/20' : 'bg-[#f68b1e] shadow-[#f68b1e]/20'"
                    class="w-full rounded-2xl py-4 text-xs font-black uppercase tracking-[0.2em] text-white shadow-lg transition-all active:scale-95">
                    <span x-text="type === 'success' ? 'Selesai' : 'Perbaiki Sekarang'"></span>
                </button>
            </div>
        </div>

        <!-- Table -->
        <div class=>
            <div class="max-w-full overflow-x-auto">
                {{-- ================= MOBILE VIEW ================= --}}
                <div class="md:hidden space-y-4">
                    @forelse($this->logistikData as $group)
                        @php
                            $details = \App\Models\Logistik::where('nama_barang', $group->nama_barang)->get();
                        @endphp

                        <div
                            class="bg-white dark:bg-gray-900 rounded-xl shadow-sm border border-gray-100 dark:border-white/5 overflow-hidden">

                            <!-- HEADER GROUP -->
                            <div class="p-4 border-b border-gray-100 dark:border-white/5">
                                <div class="text-xs font-black uppercase text-amber-600 tracking-widest">
                                    {{ $group->nama_barang }}
                                </div>

                                <div class="mt-2 grid grid-cols-2 gap-3 text-[11px]">
                                    <div>
                                        <div class="text-gray-400 text-[9px] uppercase">Latest</div>
                                        <div class="text-gray-400">
                                            {{ \Carbon\Carbon::parse($group->max_onsite)->format('d M Y') }}
                                        </div>
                                    </div>
                                    <div>
                                        <div class="text-gray-400 text-[9px] uppercase">Volume</div>
                                        <div class="text-gray-400">
                                            {{ number_format($group->total_volume) }}
                                        </div>
                                    </div>
                                    <div class="col-span-2">
                                        <div class="text-gray-400 text-[9px] uppercase">Total Harga</div>
                                        <div class="font-black text-amber-600">
                                            Rp{{ number_format($group->grand_total, 0, ',', '.') }}
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- DETAIL ITEMS -->
                            <!-- DETAIL TOGGLE BUTTON -->
                            <div x-data="{ open: false }">

                                <button @click="open = !open"
                                    class="w-full p-3 flex justify-between items-center bg-gray-50 dark:bg-white/[0.03] text-[10px] font-black uppercase tracking-widest text-gray-500">

                                    <span>Lihat Detail ({{ $details->count() }})</span>

                                    <svg :class="open ? 'rotate-180 text-amber-500' : 'text-gray-400'"
                                        class="w-3 h-3 transition-transform duration-300" fill="none"
                                        stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="3"
                                            d="M19 9l-7 7-7-7" />
                                    </svg>
                                </button>

                                <!-- SCROLLABLE DETAIL AREA -->
                                <div x-show="open" x-transition
                                    class="max-h-72 overflow-y-auto divide-y divide-gray-100 dark:divide-white/5">

                                    @foreach ($details as $item)
                                        @php
                                            $isArrived = \Carbon\Carbon::now()->greaterThanOrEqualTo(
                                                $item->on_site_date,
                                            );
                                        @endphp

                                        <div class="p-4 space-y-2 bg-gray-50/50 dark:bg-white/[0.02]">

                                            <div class="flex justify-between items-start">
                                                <div>
                                                    <div class="text-[11px] font-bold uppercase">
                                                        {{ $item->nama_barang }}
                                                    </div>
                                                    <div class="text-[9px] text-amber-500 font-black">
                                                        {{ $item->sheet_name }}
                                                    </div>
                                                </div>

                                                <div class="text-right">
                                                    <div class="text-[10px] font-bold">
                                                        Rp{{ number_format($item->total_harga, 0, ',', '.') }}
                                                    </div>
                                                </div>
                                            </div>

                                            <div class="flex justify-between text-[10px]">
                                                <div>
                                                    {{ \Carbon\Carbon::parse($item->on_site_date)->translatedFormat('d M Y') }}
                                                </div>
                                                <div class="font-bold">
                                                    {{ number_format($item->jumlah) }} {{ $item->satuan }}
                                                </div>
                                            </div>

                                            <div class="flex justify-between items-center">
                                                <div class="flex items-center gap-2 text-[9px] font-bold">
                                                    <span
                                                        class="h-2 w-2 rounded-full {{ $isArrived ? 'bg-green-500' : 'bg-orange-400' }}"></span>
                                                    <span
                                                        class="{{ $isArrived ? 'text-green-600' : 'text-orange-500' }}">
                                                        {{ $isArrived ? 'ARRIVED' : 'TRANSIT' }}
                                                    </span>
                                                </div>

                                                <div class="flex gap-2">
                                                    <button wire:click="edit({{ $item->id }})"
                                                        class="px-2 py-1 text-[9px] bg-gray-100 dark:bg-gray-800 rounded-md">
                                                        Edit
                                                    </button>

                                                    <button type="button"
                                                        @click="$dispatch('confirm-delete', { id: {{ $item->id }}, name: '{{ $item->nama_barang }}' })"
                                                        class="px-2 py-1 text-[9px] bg-red-100 text-red-600 rounded-md">
                                                        Delete
                                                    </button>
                                                </div>
                                            </div>

                                        </div>
                                    @endforeach

                                </div>
                            </div>

                        </div>
                    @empty
                        <div class="text-center text-gray-400 text-sm py-10">
                            No logistics data found.
                        </div>
                    @endforelse
                </div>
                <table class="hidden md:table w-full table-fixed"> {{-- Gunakan table-fixed agar lebar kolom konsisten --}}
                    <thead
                        class="border-t border-gray-100 border-y bg-gray-50 dark:border-white/[0.05] dark:bg-gray-900">
                        <tr>
                            <th wire:click="sortBy('nama_barang')"
                                class="cursor-pointer group w-1/3 px-4 py-3 text-start">
                                <div
                                    class="flex items-center gap-1 text-[10px] font-black uppercase text-gray-500 dark:text-gray-400">
                                    Barang @if ($sortField === 'nama_barang')
                                        <span class="text-amber-500">{{ $sortDirection === 'asc' ? '↑' : '↓' }}</span>
                                    @endif
                                </div>
                            </th>
                            <th wire:click="sortBy('max_onsite')" class="cursor-pointer group px-4 py-3 text-start">
                                <div
                                    class="flex items-center gap-1 text-[10px] font-black uppercase text-gray-500 dark:text-gray-400">
                                    Terbaru @if ($sortField === 'max_onsite')
                                        <span class="text-amber-500">{{ $sortDirection === 'asc' ? '↑' : '↓' }}</span>
                                    @endif
                                </div>
                            </th>
                            <th wire:click="sortBy('total_volume')"
                                class="cursor-pointer group px-4 py-3 text-center">
                                <div
                                    class="flex items-center justify-center gap-1 text-[10px] font-black uppercase text-gray-500 dark:text-gray-400">
                                    Vol @if ($sortField === 'total_volume')
                                        <span class="text-amber-500">{{ $sortDirection === 'asc' ? '↑' : '↓' }}</span>
                                    @endif
                                </div>
                            </th>
                            <th wire:click="sortBy('grand_total')" class="cursor-pointer group px-4 py-3 text-start">
                                <div
                                    class="flex items-center gap-1 text-[10px] font-black uppercase text-gray-500 dark:text-gray-400">
                                    Total Harga @if ($sortField === 'grand_total')
                                        <span class="text-amber-500">{{ $sortDirection === 'asc' ? '↑' : '↓' }}</span>
                                    @endif
                                </div>
                            </th>
                            <th
                                class="px-4 py-3 text-start text-[10px] font-black uppercase text-gray-500 dark:text-gray-400">
                                Status</th>
                            <th
                                class="w-20 px-4 py-3 text-end text-[10px] font-black uppercase text-gray-500 dark:text-gray-400 text-right">
                                Action</th>
                        </tr>
                    </thead>

                    <tbody class="divide-y divide-gray-100 dark:divide-white/[0.05]">
                        @forelse($this->logistikData as $group)
                            @php
                                $details = \App\Models\Logistik::where('nama_barang', $group->nama_barang)->get();
                                $isExpanded = in_array($group->nama_barang, $this->expandedRows);
                            @endphp

                            <!-- Baris Utama (Summary) -->
                            <tr wire:click="toggleRow('{{ $group->nama_barang }}')"
                                class="cursor-pointer bg-white hover:bg-gray-50 dark:bg-gray-900 dark:hover:bg-gray-800/50 transition-all">
                                <td class="px-4 py-4">
                                    <div class="flex items-center gap-3">
                                        <!-- Icon Panah dengan warna Amber -->
                                        <div class="flex-none">
                                            <svg class="transition-transform duration-300 h-3 w-3 {{ $isExpanded ? 'rotate-180 text-amber-500' : 'text-gray-400' }}"
                                                fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="3"
                                                    d="M19 9l-7 7-7-7" />
                                            </svg>
                                        </div>
                                        <div class="flex flex-col min-w-0">
                                            <span
                                                class="text-xs font-bold uppercase tracking-wide text-amber-600 dark:text-amber-500 leading-none mb-1">
                                                {{ $group->nama_barang }}
                                            </span>
                                            <span
                                                class="text-[9px] font-medium text-gray-400 dark:text-gray-500 uppercase italic">
                                                {{ $details->count() }} Records Found
                                            </span>
                                        </div>
                                    </div>
                                </td>
                                <td class="px-4 py-3">
                                    <div class="text-[10px] text-gray-400 uppercase leading-none mb-1">Latest Site
                                    </div>
                                    <div class="text-[11px] font-bold text-gray-700 dark:text-gray-300">
                                        {{ \Carbon\Carbon::parse($group->max_onsite)->format('d M Y') }}
                                    </div>
                                </td>
                                <td class="px-4 py-3 text-center">
                                    <div class="text-[11px] font-black text-gray-800 dark:text-white">
                                        {{ number_format($group->total_volume) }}
                                    </div>
                                </td>
                                <td class="px-4 py-3">
                                    <div class="text-[11px] font-black text-amber-600 dark:text-amber-400">
                                        Rp{{ number_format($group->grand_total, 0, ',', '.') }}
                                    </div>
                                </td>
                                <td colspan="2" class="px-4 py-3 text-right">
                                    <span
                                        class="px-2.5 py-1 text-[9px] font-black uppercase tracking-widest bg-amber-50 text-amber-700 dark:bg-amber-500/10 dark:text-amber-500 rounded border border-amber-200 dark:border-amber-500/20">
                                        Summary
                                    </span>
                                </td>
                            </tr>

                            @if ($isExpanded)
                                @foreach ($details as $item)
                                    <tr wire:key="detail-{{ $item->id }}"
                                        class="animate-fadeIn bg-gray-50/80 dark:bg-white/[0.03] border-b border-gray-200 dark:border-white/5 border-l-[4px] border-l-amber-500 transition-all">

                                        <!-- 1. Kolom Nama Barang -->
                                        <td class="pl-6 md:pl-10 px-4 py-3">
                                            <div class="flex flex-col gap-0.5">
                                                <div
                                                    class="text-[11px] font-bold text-gray-700 dark:text-gray-200 uppercase tracking-tight leading-tight">
                                                    {{ $item->nama_barang }}
                                                </div>

                                                <!-- INFO KHUSUS MOBILE (Muncul di bawah nama saat layar HP) -->
                                                <div class="flex items-center gap-3 mt-1 md:hidden">
                                                    <span class="text-[10px] text-orange-500 font-bold">
                                                        {{ \Carbon\Carbon::parse($item->on_site_date)->translatedFormat('d M Y') }}
                                                    </span>
                                                    <span
                                                        class="text-[10px] font-bold text-gray-700 dark:text-gray-200">
                                                        Rp{{ number_format($item->total_harga, 0, ',', '.') }}
                                                    </span>
                                                </div>

                                                <div class="flex items-center gap-1 opacity-70 mt-0.5">
                                                    <svg class="w-2.5 h-2.5 text-amber-500" fill="none"
                                                        stroke="currentColor" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round"
                                                            stroke-width="2.5"
                                                            d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2" />
                                                    </svg>
                                                    <span
                                                        class="text-[9px] font-black text-amber-600 dark:text-amber-500 uppercase tracking-widest">
                                                        {{ $item->sheet_name }}
                                                    </span>
                                                </div>
                                            </div>
                                        </td>

                                        <!-- 2. Kolom Tanggal (Sembunyi di Mobile agar tidak sempit) -->
                                        <td class="px-4 py-3 hidden md:table-cell">
                                            <div class="text-[10px] text-orange-500 font-bold">
                                                {{ \Carbon\Carbon::parse($item->on_site_date)->translatedFormat('d M Y') }}
                                            </div>
                                            <div
                                                class="text-[8px] text-gray-400 dark:text-gray-600 font-medium uppercase">
                                                PO:
                                                {{ \Carbon\Carbon::parse($item->po_date)->translatedFormat('d M Y') }}
                                            </div>
                                        </td>

                                        <!-- 3. Kolom Jumlah (Tetap Muncul) -->
                                        <td class="px-4 py-3 text-center">
                                            <span class="text-[10px] font-bold text-gray-600 dark:text-gray-300">
                                                {{ number_format($item->jumlah) }} <small
                                                    class="text-[8px] text-gray-400">{{ $item->satuan }}</small>
                                            </span>
                                        </td>

                                        <!-- 4. Kolom Harga (Sembunyi di Mobile karena sudah ada di bawah nama) -->
                                        <td class="px-4 py-3 hidden md:table-cell">
                                            <span class="text-[10px] font-bold text-gray-700 dark:text-gray-200">
                                                Rp{{ number_format($item->total_harga, 0, ',', '.') }}
                                            </span>
                                        </td>

                                        <!-- 5. Kolom Status -->
                                        <td class="px-4 py-3">
                                            @php $isArrived = \Carbon\Carbon::now()->greaterThanOrEqualTo($item->on_site_date); @endphp
                                            <div class="flex items-center gap-1.5">
                                                <span
                                                    class="font-bold text-[9px] {{ $isArrived ? 'text-green-600' : 'text-orange-500' }}"></span>
                                                <span
                                                    class="text-[9px] font-bold {{ $isArrived ? 'text-green-600' : 'text-orange-500' }}">
                                                    {{ $isArrived ? 'ARRIVED' : 'TRANSIT' }}
                                                </span>
                                            </div>
                                        </td>

                                        <!-- 6. Kolom Aksi -->
                                        <td class="px-4 py-3 text-right">
                                            <div class="flex justify-end gap-2">
                                                <button wire:click.stop="edit({{ $item->id }})"
                                                    class="p-1.5 bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-md hover:border-amber-500 transition-all shadow-sm">
                                                    <svg class="w-3.5 h-3.5 text-gray-400" fill="none"
                                                        stroke="currentColor" viewBox="0 0 24 24">
                                                        <path
                                                            d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"
                                                            stroke-width="2" stroke-linecap="round"
                                                            stroke-linejoin="round" />
                                                    </svg>
                                                </button>
                                                <button type="button"
                                                    @click="$dispatch('confirm-delete', { id: {{ $item->id }}, name: '{{ $item->nama_barang }}' })"
                                                    class="p-1.5 bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-md hover:border-red-500 transition-all shadow-sm">
                                                    <svg class="w-3.5 h-3.5 text-gray-400" fill="none"
                                                        stroke="currentColor" viewBox="0 0 24 24">
                                                        <path
                                                            d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-4v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"
                                                            stroke-width="2" stroke-linecap="round"
                                                            stroke-linejoin="round" />
                                                    </svg>
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                            @endif

                        @empty
                            <tr>
                                <td colspan="6" class="px-6 py-12 text-center">
                                    <div class="flex flex-col items-center justify-center space-y-2">
                                        <svg class="w-8 h-8 text-gray-300 dark:text-gray-700" fill="none"
                                            stroke="currentColor" viewBox="0 0 24 24">
                                            <path
                                                d="M20 13V6a2 2 0 00-2-2H6a2 2 0 00-2 2v7m16 0v5a2 2 0 01-2 2H6a2 2 0 01-2-2v-5m16 0h-2.586a1 1 0 00-.707.293l-2.414 2.414a1 1 0 01-.707.293h-3.172a1 1 0 01-.707-.293l-2.414-2.414A1 1 0 006.586 13H4"
                                                stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                                        </svg>
                                        <span
                                            class="text-[11px] text-gray-400 font-medium italic uppercase tracking-widest">No
                                            logistics data found.</span>
                                    </div>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>


                </table>


            </div>
        </div>

        <!-- Pagination -->
        <div class="px-6 py-4 border-t border-gray-200 dark:border-white/[0.05]">
            <div class="flex items-center justify-between">
                <!-- Button Previous -->
                <button wire:click="previousPage" wire:loading.attr="disabled"
                    {{ $this->logistikData->onFirstPage() ? 'disabled' : '' }}
                    class="flex items-center gap-2 rounded-lg border border-gray-300 bg-white px-3 py-3 text-theme-sm font-medium text-gray-700 shadow-theme-xs hover:bg-gray-50 disabled:opacity-50 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-400 sm:px-3.5">
                    <svg width="20" height="20" viewBox="0 0 20 20" fill="none"
                        xmlns="http://www.w3.org/2000/svg">
                        <path fill-rule="evenodd" clip-rule="evenodd"
                            d="M2.58301 9.99868C2.58272 10.1909 2.65588 10.3833 2.80249 10.53L7.79915 15.5301C8.09194 15.8231 8.56682 15.8233 8.85981 15.5305C9.15281 15.2377 9.15297 14.7629 8.86018 14.4699L5.14009 10.7472L16.6675 10.7472C17.0817 10.7472 17.4175 10.4114 17.4175 9.99715C17.4175 9.58294 17.0817 9.24715 16.6675 9.24715L5.14554 9.24715L8.86017 5.53016C9.15297 5.23717 9.15282 4.7623 8.85983 4.4695C8.56684 4.1767 8.09197 4.17685 7.79917 4.46984L2.84167 9.43049C2.68321 9.568 2.58301 9.77087 2.58301 9.99715C2.58301 9.99766 2.58301 9.99817 2.58301 9.99868Z"
                            fill="currentColor" />
                    </svg>
                    <span class="hidden sm:inline">Previous</span>
                </button>

                <!-- Page Info (Mobile) -->
                <span class="block text-sm font-medium text-gray-700 dark:text-gray-400 sm:hidden">
                    Page {{ $this->logistikData->currentPage() }} of {{ $this->logistikData->lastPage() }}
                </span>

                <!-- Numbers (Desktop) -->
                <ul class="hidden items-center gap-0.5 sm:flex">
                    @foreach ($this->logistikData->getUrlRange(1, $this->logistikData->lastPage()) as $page => $url)
                        <li>
                            <button wire:click="gotoPage({{ $page }})"
                                class="flex h-10 w-10 items-center justify-center rounded-lg text-theme-sm font-medium {{ $page == $this->logistikData->currentPage() ? 'bg-blue-500 text-white' : 'text-gray-700 hover:bg-blue-500/[0.08] hover:text-blue-500 dark:text-gray-400 dark:hover:text-blue-500' }}">
                                {{ $page }}
                            </button>
                        </li>
                    @endforeach
                </ul>

                <!-- Button Next -->
                <button wire:click="nextPage" wire:loading.attr="disabled"
                    {{ !$this->logistikData->hasMorePages() ? 'disabled' : '' }}
                    class="flex items-center gap-2 rounded-lg border border-gray-300 bg-white px-3 py-3 text-theme-sm font-medium text-gray-700 shadow-theme-xs hover:bg-gray-50 disabled:opacity-50 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-400 sm:px-3.5">
                    <span class="hidden sm:inline">Next</span>
                    <svg width="20" height="20" viewBox="0 0 20 20" fill="none"
                        xmlns="http://www.w3.org/2000/svg">
                        <path fill-rule="evenodd" clip-rule="evenodd"
                            d="M17.4175 9.9986C17.4178 10.1909 17.3446 10.3832 17.198 10.53L12.2013 15.5301C11.9085 15.8231 11.4337 15.8233 11.1407 15.5305C10.8477 15.2377 10.8475 14.7629 11.1403 14.4699L14.8604 10.7472L3.33301 10.7472C2.91879 10.7472 2.58301 10.4114 2.58301 9.99715C2.58301 9.58294 2.91879 9.24715 3.33301 9.24715L14.8549 9.24715L11.1403 5.53016C10.8475 5.23717 10.8477 4.7623 11.1407 4.4695C11.4336 4.1767 11.9085 4.17685 12.2013 4.46984L17.1588 9.43049C17.3173 9.568 17.4175 9.77087 17.4175 9.99715C17.4175 9.99763 17.4175 9.99812 17.4175 9.9986Z"
                            fill="currentColor" />
                    </svg>
                </button>
            </div>
        </div>
    </div>

</div>
