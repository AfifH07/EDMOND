EGMS OWNER v5.8.1 — TAHAP 3: WHATSAPP SEMI-OTOMATIS
STATUS: STAGING ONLY — BELUM DIUJI PADA WORDPRESS/MYSQL/HP KANTOR NYATA
Tanggal: 22 November 2026
Basis: EGMS v5.8 (berbasis v5.7.5 perbaikan ACC yang telah dikonfirmasi berhasil oleh owner).

TUJUAN
- Mengutamakan keamanan informasi pelanggan, kontrol Admin, dan kemudahan kerja.
- Mekanik mengubah status PKB; EGMS hanya MENYIAPKAN draf pesan.
- Admin memilih, memeriksa, boleh mengedit, dan mengirim langsung via aplikasi WhatsApp.
- Admin boleh mencatat sesudah benar-benar menekan Kirim di WhatsApp.
- Tidak ada API Meta, antrean otomatis yang mengirim, pengiriman tanpa aksi admin, atau biaya Cloud API dari plugin ini.

PERUBAHAN
1. Menu PKB Detail > shortcut 'WA Manual' menuju panel 'WhatsApp Semi-Otomatis'.
2. Perubahan status membuat draf baru selama nomor customer valid.
3. Draf bisa diperiksa/diedit, termasuk link Tracking PKB HANYA jika masih aktif.
4. Tombol 'Buka WhatsApp — Cek & Kirim' membuka wa.me dengan isi pesan tersebut.
5. Tombol 'Catat: Saya Sudah Mengirim' membutuhkan konfirmasi; mencatat teks final,
   ID user, waktu, dan status pencatatan manual (bukan bukti diterima customer).
6. Izin customer per PKB dipertahankan. Tombol buka WA aktif hanya setelah izin
   untuk nomor yang sama dicatat dan draf valid.
7. Draf lama untuk status/nomor berbeda dibatalkan, tidak dikirim.
8. Semua pengaturan lama enabled/LIVE dipaksa NONAKTIF/MANUAL dalam rilis baru.
   Endpoint Cron lama hanya menandai antrean tertunda sebagai skipped.
9. Antrean lama (v5.8) tidak dihapus; riwayat dilestarikan sebagai bahan audit.
10. Alur estimasi ACC v5.7.5, QR, galeri foto, kasir, garansi tidak diubah.

MIGRASI DATABASE
- Memakai tabel wp_egms_wa_case_consent dan wp_egms_wa_outbox dari v5.8.
- Menambahkan kolom ke outbox: manual_text, manual_by, manual_at.
- Schema option 'egms_wa_notifications_schema' naik dari '1' ke '2'.
- Sebelum update: backup database, wp-content/uploads dan ZIP plugin sebelumnya.
- Jika server gagal ALTER TABLE, jangan gunakan pencatatan manual dulu.

LANGKAH UJI STAGING (WA PENGUJI YANG SUDAH MEMBERI IZIN)
1. Sebelum ganti plugin, pada versi v5.8 pastikan opsi LIVE dan antrean otomatis NONAKTIF.
2. Backup database, uploads, dan plugin saat ini. Buat staging dari salinan data aman.
3. Update plugin ke v5.8.1 di staging dan pastikan tidak ada error aktivasi.
4. Buka WordPress Admin > EGMS > WhatsApp Manual. Pastikan tertulis Nonaktif LIVE.
5. Buka PKB uji -> shortcut WA Manual. Isi izin customer + bukti izin, simpan.
6. Ubah status PKB uji, buka lagi WA Manual. Harus terlihat draf baru dan status terbaru.
7. Periksa dan edit pesan jika perlu; klik Buka WhatsApp. Periksa nomor penerima,
   pesan, dan link tracking. Belum ada pesan dikirim sampai tombol Kirim di WA ditekan.
8. Jika benar-benar dikirim, kembali ke PKB lalu klik Catat: Saya Sudah Mengirim.
   Periksa riwayat: 'Dicatat admin: sudah dikirim'.
9. Ubah status lagi. Draf lama tidak boleh digunakan; draf baru mengikuti status baru.
10. Ubah nomor customer uji. Izin lama harus tidak berlaku; perbaharui izin.
11. Coba akun mekanik, Owner dan Admin. Pastikan akses mengikuti role EGMS.
12. Coba ACC estimasi digital v5.7.5 dan pastikan keputusan tetap tersimpan.
13. Pastikan tidak ada pengiriman WA ketika hanya mengganti status PKB.

CATATAN
- Tautan wa.me memerlukan perangkat yang punya akses ke WhatsApp dan koneksi internet.
- EGMS tidak bisa mengetahui apakah Admin sudah menekan Kirim atau pesan telah delivered/read.
- Tindakan 'Catat sudah dikirim' adalah pelaporan manual internal.
- Link tracking adalah URL privat untuk penerima, jangan disebarkan luas.
- Jika link tracking belum tersedia/kedaluwarsa, buat link lewat menu Tracking terpisah.
- Belum diuji pada database/hosting produksi. Jangan menyebut hasil uji offline sebagai bukti runtime.
