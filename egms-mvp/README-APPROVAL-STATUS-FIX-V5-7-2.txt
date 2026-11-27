EGMS v5.7.2 — FIX STATUS PERSETUJUAN ESTIMASI / PENGAJUAN GANDA
Kandidat STAGING ONLY. Basis EGMS v5.7.1 (QR/foto lama dipertahankan).

MASALAH YANG DITUJU
- Admin membuka PKB tetapi teks pengajuan terakhir masih 'Menunggu jawaban' setelah customer ACC.
- Versi sebelumnya hanya melakukan polling indikator approval di bagian atas PKB, bukan teks pengajuan di panel.
- Tombol 'Ajukan Estimasi Baru' mudah disangka tombol refresh. Padahal memunculkan #2
  serta membatalkan link pengajuan pending sebelumnya (#1).
- Kesalahan submit atau database belum terkonfirmasi harus terdeteksi, bukan dilaporkan sebagai berhasil.

PERBAIKAN
1. Panel persetujuan saat terbuka sinkron dengan server melalui AJAX saat loading,
   setiap 25 detik, ketika tab aktif lagi, serta tombol 'Periksa Status Sekarang'.
2. Perbarui status/identitas/jam jawaban, serta daftar 5 riwayat pengajuan
   pada PKB secara otomatis. Tunjukkan nomor pengajuan agar tidak tertukar.
3. Riwayat memperlihatkan pengajuan sebelumnya yang disetujui, ditolak, atau
   dibatalkan/diganti; pengajuan terbaru tetap menentukan status saat ini.
4. Formulir membuat pengajuan baru ada di bagian tertutup dan diberi peringatan.
   Saat link pending sama masih aktif, diperlukan centang konfirmasi. Server
   mencegah penimpaan pengajuan aktif tanpa konfirmasi itu (HTTP 409).
5. Sesudah pelanggan ACC, backend mengecek ulang status pada dua tabel agar
   halaman tidak mengklaim sukses tanpa terkonfirmasi di database.
6. Tidak ada migrasi database. Tidak mengubah harga, stok, foto, nota atau garansi.

JANGAN SALAH INTERPRETASI
- Screenshot #2 'Menunggu jawaban' tidak membuktikan #1 tidak pernah disetujui.
  Jika #2 dibuat setelah #1, maka #2 tetap menunggu sampai link #2 diproses.
- 'Setuju' dinyatakan tercatat hanya bila halaman pelanggan menampilkan
  'Keputusan berhasil dicatat' atau pemilik mendapati pengajuan yang sama
  berstatus Disetujui di pemeriksaan server.
- Notifikasi ini berupa pemberitahuan dalam aplikasi (bukan push OS/WA).

UJI PADA STAGING DENGAN SALINAN DB
1. Backup database WordPress, wp-content/uploads, plugin. Uji restore.
2. Instal v5.7.2 di staging, buat satu PKB uji dengan item estimasi.
3. Klik Buat Link Persetujuan satu kali; catat ID, mis. #1, gunakan link itu.
4. Dari browser incognito/HP pelanggan, isi nama+checkbox lalu klik Setujui.
   Harus tampak konfirmasi 'Keputusan berhasil dicatat'.
5. Buka PKB yang sama; tombol Periksa Status Sekarang harus menampilkan
   Disetujui + identitas pemberi keputusan; banner atas juga ikut berubah.
6. Pastikan log dan database selaras; uji penolakan dan 2 admin terbuka bersamaan.
7. Uji pembuatan ulang: saat pending, tanpa checkbox harus ditolak.
   Dengan checkbox, pengajuan lama batal, link baru memiliki ID berbeda.
8. Uji perubahan item estimasi: persetujuan lama tidak bisa dipakai untuk harga baru.
9. Uji QR PKB, foto, kasir, DP, inventory, garansi dan pembelian.
10. Jika masih menunggu, jangan buat pengajuan lagi dulu. Ambil ID pengajuan
    di PKB dan screenshot halaman pelanggan setelah tombol Setujui ditekan.

STATUS PENGUJIAN:
- Pemeriksaan statis kode, lint PHP/JS, dan simulasi refresh browser dilakukan.
- Belum ada akses atau pengujian ke database/hosting WordPress asli.
- Tidak boleh dipastikan berfungsi di produksi tanpa uji staging.
