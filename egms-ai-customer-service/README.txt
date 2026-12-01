EGMS AI CUSTOMER SERVICE — Beta 1 (0.1.0-beta.1) — STAGING ONLY
Edmond Auto Garage | 1 Desember 2026

BACA DAHULU
Plugin tambahan untuk EGMS Unified v5.10.3 WA ACC Satu Link Diagnostik (ZIP sumber pengguna).
Tidak mengganti, mengaktifkan ulang, atau memigrasikan plugin EGMS Unified. Plugin baru hanya membuat tabel antrean sendiri (prefix egai_beta_queue), opsi, cron, dan transient sendiri. PKB dibaca melalui EGMS_DB::tables() dan JOIN cases/customer. Tidak ada SQL tulis ke tabel EGMS. Default mode OFF, PKB OFF, OpenAI OFF. Seluruh pengiriman dibatasi pada satu nomor penerima penguji dan Phone Number ID yang dikonfigurasi. ID tidak diverifikasi otomatis sebagai nomor sandbox; admin wajib memilih ID nomor tes Meta. Pengiriman/simulasi terkunci jika WordPress environment production. JANGAN ubah environment situs utama untuk membuka kunci.

A. INSTALASI & SIMULASI TANPA API
1. Backup dan buat staging terpisah dari situs utama; gunakan data fiktif, jangan salin data pelanggan asli untuk uji eksternal. PHP >=7.4, WP >=6.2. HTTPS untuk webhook. Situs staging harus bisa diakses Meta pada endpoint webhook; jangan membuka seluruh wp-admin atau database.
2. Pada wp-config.php STAGING saja, jika belum ditetapkan: define('WP_ENVIRONMENT_TYPE', 'staging'); sebelum baris stop editing. Jangan menduplikasi konstanta.
3. Pastikan EGMS Unified sudah aktif di staging (jangan reinstall hanya untuk plugin ini). Upload ZIP AI melalui WP Admin > Plugin > Tambah Baru > Unggah Plugin; aktifkan.
4. Buka menu EGMS AI. Biarkan mode nonaktif. Aktifkan cek PKB, simpan. Buat PKB fiktif melalui EGMS, gunakan nomor WA penguji. Simulasikan 'Cek CASE-XXXX' dengan nomor cocok dan tidak cocok. Tidak ada pesan WA/OpenAI dikirim oleh simulasi.
5. Bila hasil salah, matikan izin PKB dan laporkan kode/status (tanpa data sensitif).

B. WHATSAPP CLOUD API SANDBOX
1. Meta for Developers > aplikasi EGMS AI CUSTOMER SERVICE > WhatsApp > API setup / Cobalah. Buat access token tes, tambah nomor WA pribadi sebagai penerima terverifikasi. Jangan masukkan nomor kantor. Coba kirim pesan bawaan Meta. Token tes dapat kedaluwarsa.
2. Salin Phone Number ID nomor tes (bukan nomor HP), versi Graph API dari contoh curl, token tes, dan App Secret (App settings > Basic). Buat verify token acak yang berbeda dari secret lain (misalnya 32 karakter acak).
3. Isi panel EGMS AI pada staging. Simpan mode OFF. Jangan kirim token, OTP atau secret ke chat.
4. Pada menu Webhooks/Configuration Meta, masukkan Callback URL yang ditampilkan panel dan verify token yang sama; verifikasi. Berlangganan field messages pada objek WhatsApp Business Account. Pastikan test WABA terhubung/subscribed ke app sesuai pengaturan Meta. URL harus reachable dari internet via HTTPS dan tidak diblokir Basic Auth/firewall/cache. Cek bahwa request POST dan header X-Hub-Signature-256 diteruskan utuh.
5. Setelah tersimpan, pilih Aktif 24 jam (uji coba), centang konfirmasi nomor tes, simpan ulang. Dari nomor pribadi kirim pesan teks ke nomor tes Meta. Tunggu cron atau klik Proses antrean sekarang. Periksa log dan pesan nyata. Status sent berarti API menerima permintaan, bukan delivery/read. Tidak mengirim template atau pesan proaktif.
6. Uji mode OFF, jam kerja, nomor salah, PKB tidak cocok, replay, dan ambil alih. Jangan beralih ke nomor kantor; versi produksi berbeda diperlukan.

C. OPENAI (OPSIONAL)
1. Buat project API key di platform.openai.com, aktifkan billing dan batas pemakaian proyek sesuai kebutuhan; langganan ChatGPT tidak mencakup API.
2. Isi model yang tersedia (default gpt-4.1-mini, belum diuji live) dan API key. Tinjau FAQ awal dan edit menurut SOP. Format Pertanyaan|Jawaban, satu per baris, maksimal 30.
3. Aktifkan klasifikasi FAQ. AI mengirim teks pertanyaan umum ke OpenAI dengan penyamaran nomor/email sederhana dan store=false, memilih satu FAQ atau eskalasi. Ini bukan AI generatif bebas. PKB direspons lokal dengan data publik saja, tidak dikirim ke OpenAI pada jalur cek PKB. Pertanyaan umum mungkin masih memuat data pribadi; pastikan kebijakan privasi dan persetujuan yang sesuai sebelum produksi. Gunakan data fiktif untuk uji.
4. Handoff membuat balasan standar dan menahan nomor penguji 12 jam; tombol Lanjutkan penguji menghapus hold. Tidak ada alert admin otomatis atau sinkronisasi reply HP pada beta ini.

D. KREDENSIAL
Panel password tidak menampilkan kembali nilai tersimpan. Nilai dari panel disimpan plaintext di wp_options (non-autoload), akses admin dan nonce. Lebih baik isi wp-config.php staging (di luar version control), menggunakan konstanta berikut; konstanta mengalahkan nilai panel:
EGAI_VERIFY, EGAI_APP_SECRET, EGAI_WA_TOKEN, EGAI_OPENAI_KEY.
Gunakan define('EGAI_VERIFY', 'nilai-acak-anda'); dan seterusnya. Jangan tempel secret ke ZIP atau screenshot. Batasi akses admin/DB, HTTPS, rotasi token jika bocor. Kosongkan nilai panel jika memakai konstanta.

E. BATASAN / OPERASIONAL
- Jadwal WIB default Senin–Sabtu 16.00–07.00, Minggu 24 jam. Ini asumsi yang bisa diedit (Minggu tetap aktif). Tidak mendeteksi online HP, hari libur, atau jam istirahat otomatis.
- Antrean WP-Cron setiap 60 detik, bergantung traffic/cron hosting; untuk tes klik proses sekarang. Atur cron server sebelum produksi. Pesan >10 menit atau tidak lagi eligible dibuang. API timeout tidak diulang agar tidak dobel; cek log. Batas 1–100 upaya/24 jam bukan batas biaya. MySQL/MariaDB GET_LOCK diperlukan; jika tidak tersedia, worker tidak berjalan.
- Dedup berdasarkan hash message id, HMAC webhook, pembatasan sender dan ID, akses admin, tidak ada endpoint publik untuk baca PKB. Nomor pengirim + nomor PKB wajib cocok; untuk rekanan hanya PKB dengan nomor yang tercatat; nomor bersama/daur ulang perlu kebijakan lebih kuat sebelum produksi.
- Penyimpanan teks hanya selama antrean; setelah selesai teks/nomor dibersihkan; metadata dihapus setelah 7 hari jika worker berjalan. Backup DB bisa menyimpan data sebelumnya. Tidak ada transkrip atau dashboard mobile EGMS pada beta ini; panel WP Admin responsif. Hanya pesan teks.
- STOP mengubah mode dan membatalkan antrean; pesan yang sudah dikirim atau request yang sedang berlangsung tidak dapat ditarik. Deaktivasi menghentikan cron dan membatalkan antrean; opsi/tabel tersisa untuk audit, hapus manual bila dibutuhkan setelah backup. Jangan gunakan fungsi uninstall untuk EGMS utama.
- Coexistence nomor kantor, pengambilalihan otomatis dari HP, persyaratan/kelayakan Meta, produksi, uji perangkat Android, uji hosting/WordPress/MySQL dan koneksi API nyata belum dilakukan. Nomor kantor tidak otomatis terhubung. Jangan migrasikan akun kantor.

F. RUJUKAN
Meta Webhooks: https://developers.facebook.com/docs/graph-api/webhooks/getting-started/
WhatsApp API: https://developers.facebook.com/documentation/business-messaging/whatsapp/overview
OpenAI Responses API: https://platform.openai.com/docs/api-reference/responses/create
