EGMS v5.9.1 — MODE VIEW PELANGGAN RINGKAS (STAGING ONLY)

Basis: EGMS v5.9 Bukti Servis Digital.
Perubahan: hanya antarmuka Mode View QR PKB pada includes/class-egms-qr.php dan penanda versi plugin.

- Header, status pekerjaan, garansi, serta tanggal penting diringkas.
- Menu pintasan 3 kolom (Pekerjaan, Progres, Foto, Riwayat, Sparepart, Waktu).
- Semua panel detail memakai elemen <details>/<summary> yang bisa buka/tutup; isi PKB, riwayat, foto, sparepart dan garansi tetap ada.
- Tombol Bukti Servis Digital tampil singkat ketika laporan sudah dipublikasikan.
- Klik menu Foto membuka galeri yang sama, termasuk viewer zoom/foto.
- Tidak ada perubahan database, URL QR, token, hak akses atau logika ACC/WhatsApp/kasir.
- Link QR lama tetap membuka URL yang sama dan akan memakai tampilan baru setelah update.

PENGUJIAN
1. Backup DB, uploads, dan plugin lama. Uji ZIP di staging/salinan WordPress lebih dulu.
2. Buka QR PKB contoh dan periksa status, garansi, tanggal masuk/selesai.
3. Coba pintasan Pekerjaan/Progres/Foto/Riwayat/Sparepart/Waktu.
4. Coba buka-tutup langsung dengan judul setiap panel.
5. Periksa tampilan 320, 360, 390, 430px dan rotasi.
6. Klik foto, geser/tutup viewer, lalu tekan tombol kembali Android.
7. Pastikan Bukti Servis muncul jika sudah dipublikasikan dan tidak muncul jika belum.
8. Uji QR printer CLabel, ACC, WA semi-otomatis, garansi, dan seluruh proses PKB.

Status: Pemeriksaan lokal, bukan bukti lolos staging/produksi.
