EGMS v5.7.3 — KOREKSI PENGIRIMAN/PENYIMPANAN PERSETUJUAN ESTIMASI
STATUS: STAGING ONLY. Belum diuji pada website/db produksi.

MASALAH YANG DILAPORKAN
Customer memilih "Setujui" tetapi EGMS tetap "Menunggu jawaban" dan link yang sama menampilkan formulir ulang.
Hal itu berarti status dari URL saat itu masih "pending"; notifikasi/refresh tidak dapat mengatasi keputusan yang belum masuk database.

PERBAIKAN KODE
- Tombol customer POST ke endpoint WordPress admin-post.php dengan action egms_estimate_respond (menerima pengguna login maupun tamu).
- Tidak lagi mengandalkan POST ke URL halaman utama WordPress, yang dapat dipengaruhi cache/pengaturan keamanan server.
- Setelah update, status pengajuan dan status PKB diverifikasi ulang dari DB.
- Jika berhasil, browser dialihkan dengan HTTP 303 ke bukti keputusan (mode hanya baca) dan tidak diminta Setujui kembali.
- Jika gagal, tampil pesan 'Persetujuan belum tersimpan' bukan sukses semu; error detail teknis dicatat ke PHP error log tanpa token pelanggan.
- Kiriman formulir versi lama (v5.7.2) tetap diterima pada rute lama sebagai kompatibilitas.
- Tidak mengubah struktur database / nilai estimasi / stok / tagihan.
- Menangani konfigurasi WordPress dengan domain site/admin berbeda pada CSP form-action.

PENGUJIAN SEBELUM PRODUKSI
1. Backup database dan wp-content/uploads dan simpan ZIP plugin aktif sebagai cadangan.
2. Pasang ZIP pada staging, bukan di domain produksi. Kosongkan cache situs/CDN/browser yang relevan.
3. Buat PKB dan satu estimasi UJI, lalu buat satu link. CATAT nomor pengajuannya.
4. Buka LINK TERBARU di browser incognito sebagai customer, isi nama, centang pernyataan, tekan SETUJUI satu kali.
5. HARUS muncul halaman bukti 'Disetujui' setelah kembali dari POST. Tutup/buka lagi link sama; tombol Setujui/Tolak TIDAK BOLEH muncul lagi.
6. Di EGMS Staff buka PKB yang sama, tekan 'Periksa Status Sekarang'; pengajuan #yang sama HARUS 'Disetujui'.
7. Ulangi menggunakan PKB uji kedua untuk TOLAK, lalu uji klik ganda dan link pengajuan lama/dibatalkan.
8. Jika gagal: foto layar SETELAH tekan setuju, catat waktu lokal, nomor case, nomor pengajuan, tipe error. Periksa PHP error_log untuk '[EGMS estimate approval]' dan status tabel wp_egms_estimate_approvals (prefix WP mungkin bukan 'wp_'). JANGAN mengirim token link lengkap di chat.
9. Uji akses & navigasi dashboard, PKB, notifikasi, QR, dan garansi; hanya setelah lolos baru pertimbangkan produksi.

PENTING
- Tidak ada mekanisme retroaktif untuk "ACC" yang belum pernah disimpan. Jangan menganggap pengajuan lama otomatis disetujui hanya karena pelanggan sempat menekan tombol.
- Jika muncul 'Status belum terkonfirmasi' atau 'Persetujuan belum tersimpan', jangan buat pengajuan baru berulang-ulang; gunakan log dan pemeriksaan DB untuk mencari penyebab.
- Tidak ada akses langsung ke database pengguna pada proses pembuatan paket; sumber penyebab aktual di hosting tetap perlu dipastikan lewat uji staging/log.
