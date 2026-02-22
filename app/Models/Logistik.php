<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Logistik extends Model
{
    use HasFactory;
    protected $fillable = [
        'nama_barang',
        'satuan',
        'jumlah',
        'total_harga',
        'tanggal',
        'po_date',
        'on_site_date',
        'sheet_name'
    ];
}
