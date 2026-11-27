EGMS OWNER UI v4 — SEMUA DASHBOARD MENU LEBIH RINGKAS (STAGING ONLY)
Tanggal: 20 November 2026
Versi plugin: 5.3.5-beta.10-rc1-warranty-sync1-ownerui4compact
Versi schema database: 5.3.5-beta.10-rc1 (tidak berubah)
Basis: EGMS Owner UI v3 ALL MENUS yang sudah dirilis di percakapan ini.

PERUBAHAN (KHUSUS AKUN OWNER DI EGMS MOBILE)
- Topbar dan judul sub-menu dipadatkan; heading besar ganda dihapus secara visual.
- PKB/Work Order, Kasir, Stok, Garansi, Pembelian, Supplier, Laporan,
  Riwayat dan halaman detail/form owner memakai ukuran/spacing ringkas.
- Menu terkait tetap tersedia di panel "Menu terkait" yang bisa dibuka.
- PKB tetap menampilkan 4 indikator + tombol PKB Baru, pencarian,
  tab Aktif/Semua/Selesai; filter tambahan menjadi panel terbuka/tutup.
- Kasir tetap menampilkan 4 indikator inti, semua tab status dan pencarian.
- Stok: 4 indikator utama; 2 indikator profit tersimpan dalam "Lihat
  indikator lainnya". Tombol masuk/keluar/riwayat tetap tersedia.
- Pembelian: prioritaskan total nilai pembelian, utang supplier, tempo,
  pembayaran; 2 indikator lain bisa dibuka kapan pun.
- Garansi: 4 indikator prioritas (total/aktif/hampir habis/perlu keputusan),
  5 indikator lain tersedia di panel ekspansi.
- Laporan: 4 KPI inti, 4 KPI tambahan di panel ekspansi; rincian tren,
  operasional, utang/piutang, tim, dan ranking dalam 5 panel laporan.
  Klik menu navigasi laporan akan membuka panel terkait sebelum scroll;
  cetak laporan otomatis membuka semuanya, lalu mengembalikan tampilan.
- Daftar PKB/nota/stok/pembelian/supplier/garansi tampilkan 3 kartu awal
  pada HP (jika tidak sedang mencari/memfilter), dengan tombol "Lihat X
  data lainnya". Semua record tetap tersedia tanpa pagination baru.
- Data, query, backend, hak akses, endpoint, form, DP, QR, foto, garansi,
  sinkronisasi, perhitungan dan struktur DB tidak diubah.

PERUBAHAN FILE DARI V3
- egms-mvp.php: ubah versi plugin untuk cache busting.
- includes/class-egms-mobile.php: enqueue 2 file aset UI baru untuk Owner.
- assets/owner-compact.css: CSS ringkas owner-only.
- assets/owner-compact.js: progressive enhancement tanpa AJAX/database.
- README-OWNER-UI-V4.txt dan CHANGELOG.md: dokumentasi.

PERLU DIPERHATIKAN
- Masih STAGING, belum ada tes WordPress/MySQL nyata di produksi.
- Modul pelanggan/kendaraan/hak akses yang membuka wp-admin tidak berubah.
- Absensi dan Payroll belum tersedia dalam ZIP EGMS Unified yang diuji.
- Untuk menjaga data real, backup database, berkas uploads, ZIP aktif.
- Uji tiap dashboard di staging, semua filter, form PKB, foto, nota/DP,
  pembayaran, stok, garansi, laporan CSV dan print, QR serta CLabel.
- Jika terjadi kendala, kembalikan ZIP v3 dan bersihkan cache browser/PWA.

TES OFFLINE (BUKAN TES PRODUKSI)
- PHP syntax lint 13/13; JavaScript syntax 5/5; CSS parser 3/3 berhasil.
- Simulasi Chromium PKB/Kasir/Stok 320/360/390/430px tanpa overflow horizontal.
- Simulasi JS laporan, garansi, pembelian: jumlah KPI tetap benar; tombol
  rincian, filter, daftar dan navigasi bekerja; tidak ada error JS.
