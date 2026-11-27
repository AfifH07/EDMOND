EGMS v5.7.4 — FIX ASAL PERMINTAAN PERSETUJUAN ESTIMASI (STAGING ONLY)
Tanggal: 22 November 2026

Gejala pada v5.7.3:
- Customer menekan Setujui, muncul pesan: "Persetujuan belum tersimpan / Asal permintaan tidak cocok".
- Status di EGMS tetap "Menunggu jawaban" karena proses dihentikan sebelum pembaruan database.

Temuan kode:
- Handler receive_decision membandingkan host HTTP_ORIGIN hanya ke host home_url.
- WordPress dapat mengarahkan www/non-www atau mempunyai host home/site/admin yang berbeda.
- Meskipun request berasal dari domain situs sah, pengecekan lama menolaknya dengan HTTP 403.

Perbaikan:
- Terima hanya hostname yang memang tercantum pada konfigurasi WordPress home_url, site_url, atau admin_url, beserta varian tepat www/non-www masing-masing.
- Host yang tidak terkait, mis. attacker.edmondautogarage.com dan domain eksternal, tetap ditolak.
- Token rahasia 64 karakter, pemeriksaan status, expiry, snapshot estimasi,
  validasi input, transaksi database, serta verifikasi sesudah commit tetap aktif.
- Nomor versi plugin diperbarui, versi skema database tidak berubah.
- Log kegagalan tidak menuliskan tautan/token pelanggan.

Uji lokal:
- Simulasi halaman customer pada host non-www sementara konfigurasi WP www:
  ACC diterima, dua tabel status berubah, diarahkan ke bukti keputusan (HTTP 303).
- Origin domain asing dan subdomain tidak terdaftar: HTTP 403.
- Simulasi Tolak: tersimpan, dialihkan ke bukti keputusan.
- Syntax PHP dan JS paket lulus.

LANGKAH UJI
1. Backup database, folder upload foto, dan plugin terpasang.
2. Pasang versi ini pada situs staging, bukan langsung produksi.
3. Buka PKB uji dan gunakan pengajuan AKTIF yang sudah ada (jangan membuat pengajuan baru).
4. Buka link yang sama di browser Chrome, lalu klik Setujui.
5. Pastikan halaman bukti keputusan "Disetujui" dan formulir tidak muncul saat link dibuka ulang.
6. Masuk EGMS, buka PKB yang sama, tekan "Periksa Status Sekarang".
7. Pastikan pengajuan terbaru dan status PKB menjadi Disetujui.
8. Jika masih error, catat pesan persis dan waktu uji. Periksa PHP error_log untuk prefiks [EGMS estimate approval].

PENTING: Ini bukan validasi produksi. Server WordPress/hosting/DB asli belum
tersedia untuk pengujian. Jika muncul error berikutnya, cek log serta status
pengajuan aktual sebelum mengambil tindakan lain. Hindari membuat pengajuan
baru yang akan membatalkan link aktif.
