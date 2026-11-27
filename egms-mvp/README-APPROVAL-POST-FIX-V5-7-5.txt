EGMS v5.7.5 – Perbaikan formulir ACC customer (STAGING ONLY)

MASALAH YANG DIATASI
Pelanggan melihat: "Persetujuan belum tersimpan – Alamat halaman dan server berbeda" saat mengirim keputusan.

PERUBAHAN TERBATAS
1. Formulir pelanggan mengirim POST ke admin-post.php memakai path lokal (relative to origin), bukan admin_url() absolut. Host browser tidak lagi dipindahkan saat submit meski konfigurasi WordPress home/site/admin memakai alias/proxy berbeda.
2. Pemeriksaan Origin terhadap host yang dikonfigurasi di WordPress tidak lagi menghalangi pelanggan yang memiliki token persetujuan valid. Identitas tindakan tetap dibuktikan melalui HMAC 64 karakter pada tiap pengajuan; perlindungan Fetch Metadata menolak browser cross-site, dan ada validasi keputusan, konfirmasi kewenangan, masa berlaku, hash snapshot, transaksi serta verifikasi baca balik database.
3. Endpoint penyimpanan, status, isi estimasi, skema database, dan mekanisme nota TIDAK diubah.

CATATAN KEAMANAN
Link estimasi adalah bearer link rahasia. Jangan membagikan link/token kepada orang yang tidak berwenang. Link lama yang masih 'pending' tidak perlu dibuat ulang untuk pengujian.

CEK AWAL
- BACKUP database, uploads, dan plugin lama.
- Uji pada salinan WordPress (staging) terlebih dahulu.
- Pastikan plugin yang terpasang benar versi ownerui5-7-5-approval-samehost-fix-staging.
- Buka link approval yang masih 'Menunggu Jawaban' dari tab Chrome baru. Refresh untuk mengambil formulir versi baru.
- Pastikan alamat tujuan tombol Setujui berada pada domain yang sama seperti halaman customer.
- Klik Setujui; harus muncul bukti keputusan sukses. Jika gagal, catat pesan error dan waktu.
- Reload detail PKB / Periksa Status Sekarang dan periksa status pengajuan sama.
- Buka link yang sama kembali; tombol ACC harus hilang bila sudah berhasil tersimpan.

STATUS
Pemeriksaan PHP/JS dan simulasi kode lokal berhasil. Belum diuji pada WordPress/MySQL/hosting nyata atau CDN yang mungkin memiliki aturan tambahan; jangan dipasang langsung ke produksi tanpa uji.
