@extends('layouts.app')

@section('content')
    <div class="grid grid-cols-12 gap-4 md:gap-6">
        <!-- SISI KIRI (Metrics + Chart) -->
        <div class="col-span-12 space-y-6 xl:col-span-7">
            <livewire:dashboard.logistik-dashboard-metrics />
            <livewire:dashboard.logistik-dashboard-monthly />
        </div>

        <!-- SISI KANAN (Recent Orders) -->
        <!-- Tambahkan class h-full di sini -->
        <div class="col-span-12 xl:col-span-5 h-full">
            <livewire:dashboard.logistik-dashboard-recent-orders />
        </div>
        <div class="col-span-12">
            {{-- <x-ecommerce.statistics-chart /> --}}
            <livewire:dashboard.logistik-dashboard-chart />
        </div>

        <div class="col-span-12 xl:col-span-5">
            {{-- <x-ecommerce.customer-demographic /> --}}
        </div>

        <div class="col-span-12 xl:col-span-7">
            {{-- <x-ecommerce.recent-orders /> --}}
        </div>

    </div>
@endsection
