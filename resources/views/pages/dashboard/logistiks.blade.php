@extends('layouts.app')
@section('content')
    {{-- Letakkan di bagian mana saja di file blade komponen logistik kamu --}}
    @push('styles')
        <style>
            @keyframes slideIn {
                0% {
                    opacity: 0;
                    transform: translateY(-20px);
                    /* Muncul dari atas lebih jauh */
                    background-color: rgba(245, 158, 11, 0.1);
                    /* Flash warna amber dikit */
                }

                100% {
                    opacity: 1;
                    transform: translateY(0);
                    background-color: transparent;
                }
            }

            .animate-fadeIn {
                /* Kita bikin 0.4 detik biar lebih berasa "nongolnya" */
                animation: slideIn 0.4s cubic-bezier(0.175, 0.885, 0.32, 1.275) forwards;
            }

            /* Paksa kolom di dalam baris detail ikut animasi biar gak kaku */
            .animate-fadeIn td {
                padding-top: 12px;
                padding-bottom: 12px;
                transition: all 0.3s ease;
            }
        </style>
    @endpush

    <livewire:logistik.logistiks />

    @push('scripts')
        <script>
            document.addEventListener('alpine:init', () => {
                window.addEventListener('confirm-delete', (event) => {
                    const data = event.detail;
                    const isDark = document.documentElement.classList.contains('dark');

                    Swal.fire({
                        title: 'HAPUS DATA?',
                        html: `Barang <b style="color: #f68b1e">${data.name}</b> akan dihapus permanen.<br>Yakin mau lanjut?`,
                        icon: 'warning',
                        showCancelButton: true,
                        confirmButtonColor: '#ef4444',
                        cancelButtonColor: '#6b7280',
                        confirmButtonText: 'YA, PERBAIKI (HAPUS)!',
                        cancelButtonText: 'GAK JADI',
                        background: isDark ? '#1a222c' : '#fff',
                        color: isDark ? '#fff' : '#000',
                    }).then((result) => {
                        if (result.isConfirmed) {
                            // CARA SAKTI: Cari komponen berdasarkan ID-nya di DOM
                            const el = document.querySelector('[wire\\:id]');
                            if (el) {
                                const componentId = el.getAttribute('wire:id');
                                // Gunakan Livewire.find().call('namaFungsi', parameter)
                                Livewire.find(componentId).call('delete', data.id);
                            } else {
                                console.error('Komponen Livewire tidak ditemukan di halaman ini.');
                            }
                        }
                    });
                });

            });
        </script>
    @endpush
@endsection
