EGMS v5.7.1 — PERSETUJUAN ESTIMASI (TAMPILAN STATUS & NOTIFIKASI INTERNAL)
BASIS: v5.7 STAGING (QR dengan foto dokumentasi tetap ada).

PERUBAHAN:
1. Status persetujuan ditampilkan jelas pada bagian atas detail PKB.
2. Owner/Admin melihat daftar 6 keputusan estimasi valid terbaru (14 hari) dalam EGMS Mobile.
3. Saat halaman dibuka, aplikasi memeriksa perubahan status dari server setiap 25 detik
   (dan setiap kembali ke tab) via AJAX dengan nonce dan hak akses admin.
4. Jika ada keputusan baru, muncul pemberitahuan dalam halaman EGMS Mobile.
5. Tautan keputusan yang sudah diproses tetap bisa menampilkan konfirmasi; setelah
   kedaluwarsa hanya menampilkan tanda terima minimal tanpa rincian biaya.
6. Status PERSETUJUAN tidak sama dengan STATUS PROGRES. Persetujuan tidak secara
   otomatis memindahkan PKB ke tahap Repair; Owner/Admin menentukan tindak lanjut.
7. Notifikasi ini bukan push notification ponsel, WhatsApp API, atau email.

PENTING:
- Screenshot 'Estimasi tidak tersedia' BUKAN bukti persetujuan telah tersimpan.
- Di v5.7 layar itu muncul pada URL/token salah, link dibatalkan/diganti,
  atau link pending yang kedaluwarsa/item estimasinya berubah.
- Pastikan layar customer setelah klik Setujui menunjukkan 'Keputusan berhasil dicatat'.
- Bila v5.7 sebelumnya belum mencatat keputusan, v5.7.1 tidak mengubahnya secara
  otomatis menjadi disetujui. Ajukan ulang setelah cek database/PKB.
- Periksa status pada detail PKB dan catatan audit keputusan setelah customer Setujui.
- Uji pada situs STAGING + DB salinan sebelum memasang ke produksi.
- Backup database, uploads dan plugin dahulu.

UJI TAHAP STAGING:
1. Buat PKB uji, tambahkan estimasi, ajukan permintaan dan kirim link.
2. Klik Setujui dari browser customer, lihat layar konfirmasi keberhasilan.
3. Kembali ke tab Owner/Admin (atau refresh): lihat badge status persetujuan
   dan notifikasi. Klik notifikasi untuk menuju PKB yang benar.
4. Uji Tolak: status badge menjadi Ditolak customer; PKB progres tak berubah.
5. Batalkan permintaan, ubah estimasi, buat ulang link: link lama tidak boleh dipakai.
6. Uji link expired setelah keputusan: tanda terima minimal tanpa rincian biaya.
7. Uji QR foto, tracking, Kasir, stok, dan permintaan dari admin berbeda.
