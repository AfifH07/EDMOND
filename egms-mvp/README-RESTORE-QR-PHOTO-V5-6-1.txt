EGMS Owner UI v5.6.1 — RESTORE QR & FOTO DOKUMENTASI (STAGING ONLY)
22 November 2026

Alasan:
Owner meminta kembali pola menu sebelum penyatuan di v5.6 karena QR PKB
sebelumnya menyajikan foto dokumentasi dan lebih lengkap daripada tracking ringkas.

Perubahan dari v5.6:
- Kembalikan dua menu terpisah pada detail PKB: "QR PKB" dan "Tracking".
- QR PKB membuka halaman read-only versi sebelumnya dengan status pekerjaan,
  riwayat kunjungan untuk kendaraan, rencana, penggunaan part, progres, garansi,
  dan GALERI FOTO DOKUMENTASI (dengan penampil foto layar penuh).
- Tracking WhatsApp tetap tersedia melalui tombol terpisah, masa aktif
  30 / 90 / 180 hari, dapat dibatalkan/dibuat ulang; portal ini hanya
  menampilkan status/timeline (tanpa foto) seperti tahap 1 sebelumnya.
- Tidak menghapus, memindahkan, atau mengubah foto yang tersimpan.
- Fitur kasir, PKB, pembelian, garansi, dashboard, pelanggan dari v5.5 tetap
  sama. Tidak ada migrasi database baru; versi skema tetap beta.10-rc1.
- Nomor versi plugin dinaikkan menjadi v5.6.1 untuk memudahkan identifikasi
  paket restore, tetapi implementasi fiturnya kembali sama dengan v5.5.

PERINGATAN PRIVASI:
Pada mode QR lama, SEMUA foto yang tercatat untuk PKB tersebut dapat dilihat
oleh siapa pun yang memiliki tautan atau QR. Selain itu, mode lama memuat
riwayat kendaraan dan sebagian catatan progres/estimasi. Pastikan tidak ada
informasi atau foto rahasia dalam PKB sebelum membagikan QR kepada pelanggan.
Tahap berikutnya sebaiknya menyediakan pilihan "Tampilkan kepada pelanggan"
per foto dan pembatasan data publik secara lebih rinci.

CARA CEK DI STAGING:
1. Cadangkan DB+uploads+plugin aktif dan UJI pemulihan backup.
2. Upgrade / replace ZIP sebagai plugin EGMS Unified di situs staging saja.
3. Buka detail PKB; cek tombol "QR PKB" dan "Tracking" muncul terpisah.
4. Buka QR mode view dari browser inkognito; foto yang sebelumnya tampil di
   galeri QR tersedia, viewer dapat dibuka dan ditutup menggunakan tombol kembali.
5. Test QR lama yang sudah tercetak, cetak CLabel, scan via Android.
6. Buat link tracking sementara dan periksa expire/revoke/rotate masih bekerja.
7. Uji kasir, stok, pembelian supplier, DP, garansi dan hak akses.

STATUS: Belum ada uji runtime WordPress/MySQL maupun CLabel, hanya pemeriksaan
kode offline. JANGAN DIPASANG LANGSUNG KE PRODUKSI.
