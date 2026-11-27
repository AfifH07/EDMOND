EGMS Owner UI v3 UNIFIED — STAGING ONLY
Tanggal: 20 November 2026
Plugin version: 5.3.5-beta.10-rc1-warranty-sync1-ownerui3unified
DB schema version: 5.3.5-beta.10-rc1 (unchanged)
Basis: Owner UI v2 COMPACT dari ZIP yang diberikan pada percakapan ini.

CAKUPAN PEMBARUAN
- Tampilan Owner pada SEMUA rute internal EGMS Mobile: PKB/operasional,
  detail dan input PKB, Kasir/nota, Stok/persediaan, Supplier, Pembelian,
  Garansi/klaim, dan Laporan Owner.
- Topbar identitas EGMS Owner konsisten (tidak menampilkan string versi panjang).
- Aksen biru, kartu putih yang jelas dibaca, ikon warna kategori,
  hero ringkas dan 2 kolom KPI di layar kecil, navigasi modul horizontal.
- Navigasi bawah 5 tombol tetap terlihat pada halaman internal Owner.
  Tombol Menu membuka menu lengkap di Owner Home (?show_menu=1).
- Semua route, kalkulasi backend, AJAX, form POST, nonce, validasi role,
  database, QR, DP, garansi dan logika transaksi dari sumber tetap sama.
- Perubahan kode: class-egms-mobile.php, mobile.js, mobile.css,
  egms-mvp.php (nomor versi plugin); file readme/changelog.

LUAR CAKUPAN
- Halaman master Pelanggan, Kendaraan, Akun Tim & Pengaturan yang membuka
  wp-admin bukan EGMS Mobile; UI wp-admin belum diubah.
- Modul Absensi/Payroll memang belum ada pada paket Unified ini.
- Halaman nota online customer/QR publik tidak berubah.
- Tidak ada pembuatan sinkronisasi baru atau koneksi sistem eksternal.

HASIL TES OFFLINE
- PHP lint 13/13 dan JavaScript syntax 4/4 lolos.
- CSS parse tanpa error.
- Test simulasi browser Chromium untuk PKB, Kasir, Stok pada lebar
  320,360,390,430px, tidak overflow horizontal; nav fixed.
- Test route & bottom navigation 9/9 lolos dengan stub PHP.
- Uji browser menggunakan konten simulasi, bukan database asli.

STATUS & CARA UJI
Ini paket STAGING, BUKAN bukti pemasangan ke website produksi.
1. Backup database, wp-content/uploads serta ZIP plugin yang sedang aktif.
2. Install di staging (folder plugin egms-mvp sama); jangan pasang paralel.
3. Login sebagai Owner dari HP; buka semua menu & submenu.
4. Bandingkan total nota, DP, piutang, stok, dan garansi terhadap sistem lama.
5. Uji tambah/edit PKB; foto kamera/galeri; status, QR, CLabel;
   nota, tambah DP/pelunasan; pembelian supplier; garansi; dan ekspor laporan.
6. Cek juga akses Admin/Mekanik (diharapkan tidak berubah).
7. Bila sukses dan backup/restore sudah diuji, baru promosi ke produksi.
Rollback: pasang kembali ZIP plugin lama, bersihkan cache CSS/PWA bila perlu.
