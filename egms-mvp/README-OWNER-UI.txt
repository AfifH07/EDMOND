EGMS Unified — Owner Dashboard UI v1
Tanggal: 19 November 2026
Basis: 5.3.5-beta.10-rc1-warranty-sync1 (arsip yang diberikan pengguna)
Plugin version: 5.3.5-beta.10-rc1-warranty-sync1-ownerui1
Database schema version: TETAP 5.3.5-beta.10-rc1

HALAMAN YANG DIUBAH
- Dashboard EGMS Owner di /egms-mobile/ atau /egms-mobile/?screen=owner.
- Hanya tampilan Owner Home yang memakai desain baru.
- Data ringkasan langsung dibaca dari EGMS_Owner::analytics() dan report_data(),
  tetap menggunakan sumber, perhitungan, dan periode yang sama dengan kode asal.
- Menu berikon tiga kolom seperti inspirasi foto Kasgo, dua ringkasan cepat,
  enam KPI keuangan, pencarian PKB, ringkasan operasional, dan bottom-navigation.

KONEKSI MENU
- Kasir, Work Order/PKB, Stok, Supplier, Pembelian, Garansi,
  Riwayat PKB, Arus Kas (laporan tren), Laporan: rute EGMS Mobile yang ada.
- Pelanggan, Kendaraan: membuka halaman master data di wp-admin.
- Akun Tim, Pengaturan: membuka Hak Akses EGMS di wp-admin.
- Absensi & Payroll: tampak sebagai BELUM TERHUBUNG. Modul tersebut tidak
  teridentifikasi dalam paket EGMS Unified ini; tidak dibuat tautan palsu.
- Arus Kas adalah rekap pembayaran pelanggan dan supplier, BUKAN seluruh
  pengeluaran operasional, sesuai definisi laporan existing.

BATASAN DAN VERIFIKASI
- Belum diuji di database WordPress produksi maupun dengan browser HP asli.
- BELUM DITERAPKAN KE WEBSITE AKTIF. File ZIP ini untuk staging/uji dahulu.
- Tidak ada migrasi skema baru atau perubahan data transaksi.
- Modul garansi, kasir, DP, stok, PKB, QR/label, dan fungsi upload tidak diubah.
- Rekap tetap mengikuti data backend asli (termasuk cache laporan existing).

URUTAN AMAN
1. Backup database dan wp-content/uploads, serta cadangkan ZIP plugin aktif.
2. Uji pada salinan situs staging; lakukan upgrade dengan folder plugin yang sama.
3. Buka EGMS sebagai Owner dari HP, coba menu & filter periode.
4. Periksa 6 KPI vs nota/PKB/rekap existing; uji tambah/edit 1 PKB & QR/garansi.
5. Jika lancar, lakukan upgrade produksi setelah backup dan di luar jam sibuk.
6. Jika ada error, pulihkan ZIP plugin lama beserta backup sesuai kebutuhan.

PEMERIKSAAN OFFLINE
- Lint 13 PHP: lulus.
- Syntax 4 JavaScript: lulus.
- Rendering mock: 15 menu / 2 kartu KPI / 5 navigasi bawah berhasil.
- Browser test viewport 320, 360, 390, 430, 768: tidak overflow horizontal.
- Ini BUKAN pengganti tes langsung pada WordPress/MySQL/HP.
