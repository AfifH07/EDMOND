EGMS v5.8.2 — PESAN WHATSAPP BERDASARKAN TAHAP PKB
STATUS: STAGING ONLY (belum diuji pada WordPress, database dan HP kantor yang sebenarnya)
Basis: EGMS v5.8.1 — WA Semi-Otomatis, turunan v5.7.5 yang ACC-nya telah dikonfirmasi berfungsi.

KEPUTUSAN OPERASIONAL
- Tidak ada WhatsApp dikirim otomatis oleh server.
- Admin memeriksa izin, nomor, isi pesan; membuka WA lalu menekan Kirim sendiri.
- EGMS hanya menyiapkan draf dan mencatat pernyataan admin bahwa pesan telah dikirim.

KONDISI PESAN
1) REGISTRASI: pada PKB baru disimpan, draf registrasi dibuat (jika nomor valid).
   Setelah tracking diaktifkan dari panel Tracking PKB Pelanggan, pesan penerimaan memuat link tracking aktif.
   Tombol Buka WhatsApp tidak aktif jika link tracking belum aktif / kedaluwarsa.
2) UPDATE STATUS: ketika status pekerjaan berubah, draf baru berisi nomor case dan status terkini,
   tanpa mengulang link tracking. Tidak otomatis menyatakan unit sudah siap saat testing/QC.
3) SELESAI: saat status selesai/diserahkan, draf menyediakan link QR PKB yang berisi
   dokumentasi & informasi garansi. Admin wajib memeriksa foto/garansi dan memberi konfirmasi
   sebelum membuka WhatsApp atau mencatat pengiriman. QR tetap memakai token existing.

PENGAMANAN DAN DAMPAK UPGRADE
- Semua antrean pengiriman API otomatis tetap nonaktif.
- Log historis yang sudah dikirim / tercatat admin tetap dipertahankan.
- Draf lama 'prepared' ditandai 'skipped' saat migrasi skema WA 2 -> 3 untuk menghindari
  penggunaan pesan format lama yang berulang-ulang mencantumkan link.
- Tambah kolom wp_egms_wa_outbox.message_kind via dbDelta, versi skema WA -> 3.
- Tabel PKB, kasir, stok, approval customer, QR, galeri, garansi TIDAK dimigrasi.
- Kalau migrasi kolom message_kind gagal, panel WA menampilkan peringatan, jangan gunakan pencatatan pengiriman.

PANDUAN UJI STAGING
1. Backup database, file uploads dan ZIP plugin sebelum update. Pasang pada staging.
2. Pastikan EGMS > WhatsApp Manual menampilkan pengiriman otomatis LIVE nonaktif.
3. Buat PKB baru memakai nomor WA penguji yang sudah menyetujui notifikasi. Simpan izin pelanggan.
4. Aktifkan link Tracking PKB (misalnya 90 hari) di detail PKB.
5. Buka WA Manual: pesan REGISTRASI berisi link tracking, periksa nomor, lalu kirim manual.
6. Ubah status PKB menjadi Sedang Diagnosis: pastikan pesan hanya menyebut status (tanpa link).
7. Ubah status ke Testing/QC: pastikan pesan tidak mengklaim unit siap diambil.
8. Ubah status ke Selesai: pastikan draf menampilkan link QR yang sama dengan cetakan label;
   tombol WA meminta konfirmasi foto; periksa halaman QR beserta semua foto sebelum dicentang.
9. Ubah ke Diserahkan dan pastikan draf mengakui penyerahan unit dengan benar.
10. Periksa riwayat admin & kelanjutan fungsi ACC digital v5.7.5, nota, DP, QR print.
11. Ubah nomor WA pelanggan: izin lama harus invalid, tombol kirim nonaktif.
12. Pastikan tidak ada notifikasi terkirim hanya karena mengubah status (tanpa klik admin).

CATATAN
- Link tracking 30/90/180 hari tidak sama dengan masa garansi; tidak dibuat otomatis tanpa tindakan admin.
- QR dokumentasi menampilkan foto yang tersimpan di PKB. Admin harus mengecek apakah aman dibagikan.
- Penanda 'sudah dikirim' adalah input admin, BUKAN verifikasi status pengiriman WhatsApp.
- Bila link tracking tidak aktif, sistem tidak mengirim teks registrasi dengan tautan palsu.
