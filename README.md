# 📦 Sistem Manajemen Logistik

> **Laravel 12 • Livewire 4 • TailAdmin**

Aplikasi ini adalah sistem manajemen logistik berbasis **Laravel 12**, **Livewire 4**, dan **TailAdmin (Tailwind CSS v4)** yang dirancang untuk mengelola data distribusi barang secara terstruktur, efisien, dan interaktif.

Sistem mendukung **import data multi-sheet Excel**, validasi otomatis, deteksi duplikat, fuzzy matching (anti typo), serta visualisasi data dalam bentuk grafik interaktif.

---

## ✨ Fitur Utama

### 📥 Import Excel Multi-Sheet

- Upload file `.xlsx` / `.xls`
- Membaca semua sheet secara otomatis
- Mengambil tanggal **PO** & **On Site**
- Parsing otomatis format tanggal (Excel numeric & string)
- Preview data sebelum disimpan ke database

---

### 🔎 Fuzzy Matching (Anti Typo)

- Deteksi kemiripan nama barang menggunakan algoritma **Levenshtein**
- Menampilkan persentase kemiripan
- Mencegah duplikasi data akibat kesalahan penulisan

---

### 📊 Dashboard & Analitik

- 📈 **Grafik Tren Bulanan** (Line Chart)
- 🍩 **Distribusi Volume Barang** (Donut Chart)
- 📊 **Perbandingan Total Biaya** (Bar Chart)
- Filter berdasarkan rentang tanggal
- Auto refresh chart via Livewire event

---

### 📂 Manajemen Data Logistik

- Pagination
- Realtime search
- Filter berdasarkan bulan
- Filter berdasarkan nama sheet
- Sorting kolom dinamis
- Expandable row detail
- Edit & hapus data
- Validasi tanggal (**On Site ≥ PO**)
- Proteksi duplikasi (unique per nama + tanggal PO)

---

### ⚡ Sistem Notifikasi Modern

- Modal notifikasi interaktif
- Status: Success / Warning / Error
- Detail error validasi ditampilkan secara jelas

---

### 🔄 Optimasi Penyimpanan Data

- Penyimpanan batch menggunakan `upsert`
- Optimasi performa untuk data besar
- Transaksi database untuk keamanan data

---

## 🛠️ Teknologi yang Digunakan

- Laravel 12
- Livewire 4
- TailAdmin (Tailwind CSS v4)
- Alpine.js
- Maatwebsite Excel
- PhpSpreadsheet
- MySQL / SQLite

---

## 🧩 Arsitektur Sistem

Aplikasi terdiri dari 3 modul utama:

### 1️⃣ Data Table Logistik

- Query aggregation (`SUM jumlah`, `SUM total_harga`)
- Filter & grouping per bulan
- Sorting dinamis
- Validasi & pengecekan duplikasi

### 2️⃣ Import Excel Engine

- Multi-sheet reader
- Transformasi tanggal otomatis
- Fuzzy duplicate detection
- Data preview sebelum commit

### 3️⃣ Analytics Engine

- Trend aggregation (MySQL / SQLite compatible)
- Grouping by month
- Dynamic chart rendering via event dispatch

---

## 🚀 Instalasi

```bash
git clone <repository-url>
cd project-folder
composer install
npm install
cp .env.example .env
php artisan key:generate
```
