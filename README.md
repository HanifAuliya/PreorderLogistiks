📦 Sistem Manajemen Logistik

Laravel 12 + Livewire 4 + TailAdmin

Aplikasi ini adalah sistem manajemen logistik berbasis Laravel 12, Livewire 4, dan TailAdmin (Tailwind CSS v4) yang dirancang untuk mengelola data distribusi barang secara terstruktur, efisien, dan interaktif.

Aplikasi mendukung import data multi-sheet Excel, validasi otomatis, deteksi duplikat, fuzzy matching (anti typo), serta visualisasi data dalam bentuk grafik interaktif.

✨ Fitur Utama
📥 Import Excel Multi-Sheet

Upload file .xlsx / .xls

Membaca semua sheet secara otomatis

Mengambil tanggal PO & On Site

Parsing otomatis format tanggal (Excel numeric & string)

Preview data sebelum disimpan

🔎 Fuzzy Matching (Anti Typo)

Deteksi kemiripan nama barang menggunakan algoritma Levenshtein

Menampilkan persentase kemiripan

Mencegah duplikasi data akibat kesalahan penulisan

📊 Dashboard & Analitik

📈 Grafik Tren Bulanan (Line Chart)

🍩 Distribusi Volume Barang (Donut Chart)

📊 Perbandingan Total Biaya (Bar Chart)

Filter berdasarkan rentang tanggal

Auto refresh chart via Livewire event

📂 Manajemen Data Logistik

Pagination

Search realtime

Filter berdasarkan bulan

Filter berdasarkan nama sheet

Sorting kolom dinamis

Expandable row detail

Edit & hapus data

Validasi tanggal (On Site ≥ PO)

Proteksi duplikasi (unique per nama + tanggal PO)

⚡ Sistem Notifikasi Modern

Modal notifikasi interaktif

Success / Warning / Error state

Detail error validasi ditampilkan secara jelas

🔄 Upsert Database

Penyimpanan batch menggunakan upsert

Optimasi performa untuk data besar

Transaksi database untuk keamanan data

🛠️ Teknologi yang Digunakan

Laravel 12

Livewire 4

TailAdmin (Tailwind CSS v4)

Alpine.js

Maatwebsite Excel

PhpSpreadsheet

MySQL / SQLite Support

📊 Arsitektur Sistem

Aplikasi terdiri dari 3 modul utama:

Data Table Logistik

Query aggregation (SUM jumlah & total harga)

Filter & grouping per bulan

Sorting dinamis

Validasi & duplikasi check

Import Excel Engine

Multi-sheet reader

Date transformer

Fuzzy duplicate detection

Data preview sebelum commit

Analytics Engine

Trend aggregation berdasarkan driver database (MySQL / SQLite)

Grouping by month

Dynamic chart rendering via event dispatch

🚀 Instalasi
git clone <repository-url>
cd project-folder
composer install
npm install
cp .env.example .env
php artisan key:generate

Setup database di .env, lalu:

php artisan migrate
npm run dev
php artisan serve

Akses:

http://localhost:8000
📥 Upload & Penyimpanan Data

Upload file Excel

Sistem membaca seluruh sheet

Validasi otomatis:

Tanggal kosong

On Site sebelum PO

Data kosong

Sistem mendeteksi typo & kemiripan nama

Simpan ke database menggunakan transaksi

📈 Mode Visualisasi Data
Mode Fungsi
Tren Total biaya per bulan
Distribusi Porsi volume barang
Biaya Perbandingan total harga per barang
🔐 Validasi Sistem

Validasi tanggal PO & On Site

Prevent duplicate data (nama + PO date)

Batch upsert untuk performa tinggi

Error handling dengan notifikasi detail

📁 Struktur Utama
app/
├── Models/Logistik.php
├── Livewire/
├── Exports/
resources/
├── views/
├── js/
├── css/
database/
├── migrations/
🧪 Testing
php artisan test
🏷️ Lisensi

UI template menggunakan TailAdmin.

Silakan lihat ketentuan lisensi resmi TailAdmin di:

https://tailadmin.com/license

👨‍💻 Catatan

Aplikasi ini dirancang untuk:

Monitoring distribusi logistik

Analisis biaya & volume barang

Import data dari sistem eksternal berbasis Excel

Demo sistem manajemen logistik modern berbasis Laravel + Livewire
