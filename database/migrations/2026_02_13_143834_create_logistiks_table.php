<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('logistiks', function (Blueprint $table) {
            $table->id();
            $table->string('nama_barang');
            $table->string('satuan');
            $table->integer('jumlah');
            $table->decimal('total_harga', 15, 2);
            $table->date('tanggal'); // Kamu bisa gunakan ini atau ganti/tambah po_date
            $table->date('po_date')->nullable();
            $table->date('on_site_date')->nullable();
            $table->string('sheet_name')->nullable();
            $table->timestamps();

            // Definisikan unique constraint di sini
            $table->unique(['nama_barang', 'satuan', 'po_date']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('logistiks');
    }
};
