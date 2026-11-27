EGMS v5.8 (Tahap 3) — Notifikasi WhatsApp Otomatis untuk Perubahan Status PKB
STAGING ONLY — Dibangun dari versi 5.7.5 yang sudah berhasil ACC pada bengkel.

FUNGSI
- Notifikasi otomatis dipicu hanya ketika Admin atau Mekanik mengubah STATUS PKB lewat Update Laporan Mobile, atau Admin lewat Update Progres WP.
- Satu template Utility Meta WhatsApp (dua parameter BODY): nomor PKB dan status baru.
- Pemberitahuan TIDAK memuat catatan diagnosis, foto, biaya, atau link persetujuan rahasia.
- Pengiriman via antrean WordPress WP-Cron, dengan log per PKB.
- Mode default NONAKTIF; Mode SIMULASI untuk menguji alur tanpa menghubungi pelanggan.
- Memerlukan izin customer per PKB dan nomor WA Indonesia yang valid; nomor berubah = izin perlu diberikan ulang.
- Satu event status sama tidak mengirim dua kali; antrean di-claim secara atomik.
- Gagal/timeout TIDAK diulang otomatis supaya tidak mengirim ganda. Admin bisa melihat status log.

KONFIGURASI META WHATSAPP CLOUD API
1. Gunakan akun WhatsApp Business Platform (Meta) dan Phone Number ID.
2. Buat dan dapatkan persetujuan untuk template kategori Utility, bahasa Indonesia 'id',
   dengan PERSIS 2 variabel BODY: {{1}} kode PKB; {{2}} status.
   Contoh isi template yang harus diajukan ke Meta:
   'Pembaruan servis Edmond Auto Garage: pekerjaan {{1}} sekarang berstatus {{2}}. Hubungi admin jika membutuhkan informasi lebih lanjut.'
   (Nama template default 'egms_status_pkb'; sesuaikan jika nama yang disetujui berbeda.)
3. Simpan token Meta di wp-config.php (jangan kirim token lewat chat):
   define('EGMS_WA_ACCESS_TOKEN', 'ISI_TOKEN_RAHASIA_ANDA');
   Opsional untuk versi API: define('EGMS_WA_API_VERSION', 'v27.0');
   Token disimpan di server, bukan ZIP atau halaman publik EGMS.
4. Owner: WordPress Admin -> EGMS -> Notifikasi WhatsApp, isi Phone Number ID, nama template, bahasa.
5. Mulai dari Mode SIMULASI dengan 'Aktif'; simpan.
6. Admin: EGMS Mobile -> Detail PKB -> Notifikasi WhatsApp Otomatis -> centang izin customer dan tulis bukti.
7. Ubah status PKB sekali; pada riwayat seharusnya tertulis 'Simulasi (tidak dikirim)'.
8. Setelah siap dan dengan nomor uji sendiri yang setuju, Owner pilih mode LIVE, centang konfirmasi.
   Ubah status PKB uji; log 'Diterima Meta' belum membuktikan pesan sampai ke HP.
9. Konfirmasi penerimaan dari perangkat WA tujuan. Jika gagal, periksa status log/API, token, template, WP-Cron.
10. Jangan aktifkan untuk semua customer tanpa izin terdokumentasi. Matikan global jika ada masalah.

PENTING
- WP-Cron bergantung pada kunjungan website; jika hosting menonaktifkannya, perlu cron server.
- Template business-initiated harus disetujui oleh Meta; tidak cukup hanya mempunyai akun WhatsApp biasa.
- Pengiriman lewat Cloud API dapat berbiaya. Tidak ada pengiriman terjadwal harian/marketing di rilis ini.
- Log status 'Diterima Meta' menunjukkan API menerima permintaan, belum status delivered/read.
  Webhook delivery receipt dapat ditambahkan pada tahap lanjutan.
- Hak akses: konfigurasi global hanya Owner; izin pada PKB Owner/Admin; Mekanik hanya mengubah progres.
- Fitur tracking manual, QR + foto dokumentasi, dan ACC Estimasi Digital v5.7.5 tidak diubah.
- Tabel DB BARU: wp_egms_wa_case_consent & wp_egms_wa_outbox (prefix tergantung instalasi).
- Jangan aktivasi di produksi tanpa backup DB+uploads dan uji staging.

PENGUJIAN LOKAL
- php -l untuk seluruh 17 file PHP lulus.
- node --check untuk 7 file JS lulus.
- 14 skenario offline lulus dengan WordPress/database/API tiruan; belum uji MySQL/hosting/Meta nyata.
