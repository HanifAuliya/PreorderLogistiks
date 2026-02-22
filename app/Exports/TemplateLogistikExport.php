<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class TemplateLogistikExport implements FromArray, WithStyles
{
    public function array(): array
    {
        return [
            ['PO DATE :', '2025-09-20'],      // Baris 1
            ['ON SITE DATE :', '2025-09-20'], // Baris 2
            [''],                             // Baris 3 (Spasi)
            ['Nama Barang', 'Satuan', 'Jumlah', 'Total Harga'], // Baris 4 (Header Tabel)
            ['CONTOH BARANG A', 'PCS', 10, 1000000],
        ];
    }

    public function styles(Worksheet $sheet)
    {
        return [
            // Tebalkan label tanggal dan header tabel
            1    => ['font' => ['bold' => true]],
            2    => ['font' => ['bold' => true]],
            4    => ['font' => ['bold' => true], 'fill' => ['fillType' => 'solid', 'startColor' => ['rgb' => 'E2E8F0']]],
        ];
    }
}
