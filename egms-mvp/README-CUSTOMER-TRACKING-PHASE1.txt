EGMS — Integrasi Komunikasi Pelanggan, Tahap 1
Basis: EGMS_Unified_Owner_UI_v5_4_TANGGAL_PENERIMAAN_LUNAS_STAGING_ONLY.zip
Status: KANDIDAT STAGING SAJA — belum diinstal dan belum diuji di WordPress/MySQL produksi.

FUNGSI YANG DIIMPLEMENTASIKAN
1. Detail PKB bagi Owner/Admin sekarang punya kartu Tracking PKB Pelanggan.
2. Aktifkan link tracking 30 / 90 / 180 hari. Satu link aktif per PKB.
3. Customer melihat CASE, status, tanggal masuk, update terakhir, jenis layanan, dan
   timeline status singkat, seluruhnya baca-saja.
4. Copy link atau buka WhatsApp dengan pesan siap dikirim ke nomor WA customer.
   Admin wajib memeriksa penerima lalu menekan Kirim; TIDAK ADA auto-send.
5. Link bisa dibuat ulang (link sebelumnya tidak berlaku), dicabut, atau kedaluwarsa.
6. Perubahan status berasal dari alur Update Laporan PKB saat mekanik/admin mengubah
   status EGMS. Catatan progress internal tidak dibagikan ke customer.

BATASAN KEAMANAN / PRIVASI
- Tidak ada foto, diagnosis internal, biaya, data kontak customer, maupun daftar
  PKB lain yang ditampilkan di portal tracking tahap 1.
- URL adalah bearer link rahasia; siapa pun yang punya URL masih bisa membacanya
  sebelum dicabut/kedaluwarsa. Kirim hanya ke kontak customer yang benar.
- Tidak ada persetujuan biaya otomatis. Status 'Menunggu konfirmasi' saja.
- Link terenkripsi secara autentikasi (HMAC berbasis WP salt + rahasia acak per PKB).
  Mengganti WP salts otomatis membatalkan token lama.
- Header halaman memblokir indeks mesin pencari, cache, dan referer URL.
- Tombol pembuatan/pencabutan link terbatas Owner/Admin + nonce.
- Aktivasi membuat tabel baru wp_egms_customer_tracking (prefix sesuai instalasi).
  Tidak menghapus atau mengubah tabel PKB, nota, sparepart, stok, atau garansi.
- Link QR PKB bawaan adalah fitur terpisah. JANGAN anggap QR existing sama dengan
  portal tracking tahap 1; untuk pelanggan gunakan tombol Tracking.

CARA UJI DI STAGING
A. Backup database, uploads, dan ZIP aktif. Siapkan staging berisi data samaran.
B. Pasang ZIP. Verifikasi tabel baru dan tidak ada error skema EGMS.
C. Login sebagai Owner/Admin, buka PKB uji, klik 'Tracking', aktifkan 30 hari.
D. Cek URL & WA pada HP; akses dari browser tanpa login dan lihat status.
E. Update status PKB dari akun mekanik, reload halaman pelanggan, bandingkan status.
F. Pastikan portal TIDAK menampilkan nama customer, nomor WA, diagnosis,
   catatan internal, foto privat, dan total tagihan.
G. Buat ulang link. Pastikan URL sebelumnya menjadi 404; cek yang baru berfungsi.
H. Nonaktifkan link. Pastikan URL yang sudah dibagikan menjadi 404.
I. Bandingkan PKB, transaksi Kasir/DP, Stok, Garansi, Pembelian, dan QR CLabel.
J. Konfirmasi keamanan server, konfigurasi cache/CDN, dan pengiriman WA manual.

TAHAP BERIKUTNYA (BELUM ADA DALAM ZIP INI)
- Tahap 2: estimasi + persetujuan/penolakan pelanggan dengan audit trail dan kontrol otorisasi.
- Tahap 3: notifikasi WhatsApp otomatis (provider resmi, izin/opt-in, template,
  pengamanan duplikasi, error/retry dan log pengiriman).
- Tahap 4: publikasi foto/bukti servis berbasis pilihan admin & pengingat servis.

RILIS BELUM SIAP PRODUKSI karena memerlukan uji WordPress/MySQL, pengiriman WA
melalui perangkat admin, dan validasi keamanan oleh pemilik.
