EGMS OWNER UI V5.4 — TANGGAL PENERIMAAN & PELUNASAN SUPPLIER
Status: STAGING ONLY | 22 November 2026
Basis: EGMS Owner UI v5.3 DRILLDOWN STAGING ONLY

FITUR
1. Detail Pembelian -> Informasi Pembelian memperlihatkan:
   - Tanggal Penerimaan Barang (tanggal fisik diterima, opsional)
   - Tanggal Lunas (hanya jika status supplier benar-benar Lunas)
2. Pada bagian Informasi Pembelian, klik:
   "Isi / Edit Tanggal Penerimaan & Lunas" -> isi tanggal -> Simpan Tanggal.
3. Pada Pembelian Baru, admin dapat mengisi Tanggal Penerimaan Barang.
4. Pada Pembelian Baru, admin dapat mengisi Tanggal Pembayaran Awal.
5. Saat mencatat pembayaran supplier, admin dapat memilih Tanggal Pembayaran sebenarnya.
   Ketika nilai terbayar sudah melunasi total pembelian, Tanggal Lunas diisi otomatis
   dari pembayaran terakhir. Admin masih bisa mengoreksi tanggal lunas pada Detail.
6. Jika perubahan nilai item membuat tagihan tidak lunas kembali, Tanggal Lunas dikosongkan.

DATA DAN MIGRASI
- Menambah dua kolom nullable pada tabel wp_egms_purchases (prefix sesuai WordPress):
  received_date DATE NULL, paid_off_date DATE NULL.
- Migrasi bersifat idempoten dan menggunakan opsi egms_purchase_dates_schema=1.
- Tidak mengubah EGMS_DB_VERSION global; upgrader khusus untuk dua kolom ini.
- Tidak mengubah rumus total pembelian, saldo, harga beli, maupun stok saat tanggal diedit.
- Tanggal Penerimaan lama tidak diisi otomatis; admin harus memasukkan tanggal faktual.
- Untuk pembelian lama yang sudah lunas, tanggal lunas kosong hingga koreksi manual
  atau recalculation kemudian, yang dapat menggunakan tanggal pembayaran terakhir.
- Pembayaran baru disimpan pada tanggal yang dipilih (tanpa jam faktual yang tidak diketahui).

BATASAN
- Stok pada alur pembelian tetap otomatis bertambah pada saat pembelian disimpan,
  sebagaimana versi sebelumnya. Mengubah tanggal penerimaan TIDAK memindahkan mutasi stok.
- Kolom tanggal lunas tidak bisa diisi jika transaksi masih belum lunas/sebagian.
- Tanggal faktual masa depan tidak diizinkan.
- Tidak ada koneksi atau pengujian terhadap WordPress/MySQL produksi dalam lingkungan ini.

UJI DI STAGING SEBELUM PRODUKSI
A. Backup database DAN folder uploads serta simpan ZIP lama untuk rollback.
B. Pasang ZIP v5.4 di salinan staging, lalu cek bahwa dua kolom DB terbuat.
C. Buka pembelian lama PUR-202611-0012; isi tanggal penerimaan -> simpan -> reload.
D. Catat pembayaran sebagian dan cek Tanggal Lunas tetap 'Belum lunas'.
E. Catat pembayaran terakhir dengan tanggal yang dipilih -> cek status Lunas dan Tanggal Lunas.
F. Koreksi tanggal lunas dari Detail -> reload -> cek nilainya tersimpan.
G. Ubah jumlah pembelian yang menyebabkan utang tersisa -> cek Tanggal Lunas dikosongkan.
H. Periksa riwayat pembayaran, laporan utang supplier, dan perhitungan stok.
I. Uji akses role Owner/Admin vs Mekanik serta refresh halaman di HP kantor.

HASIL UJI LOKAL
- Seluruh berkas PHP lulus php -l.
- Seluruh JavaScript lulus node --check.
- Uji fungsi terisolasi (mock DB, bukan WordPress nyata): validasi tanggal,
  migrasi dua kolom idempoten, status sebagian/lunas, koreksi tanggal dan pembatalan
  tanggal lunas setelah utang muncul kembali.
