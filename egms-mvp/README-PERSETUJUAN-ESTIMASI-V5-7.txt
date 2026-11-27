EGMS Owner UI v5.7 — TAHAP 2 PERSETUJUAN ESTIMASI DIGITAL (STAGING ONLY)
Basis: v5.6.1 (QR PKB dengan galeri foto + Tracking WA TERPISAH).
Tidak menyertakan v5.6.2 (tombol pilihan visibilitas foto), sesuai keputusan
owner untuk menunda fitur tersebut.

Fitur Tahap 2:
- PKB > Estimasi Biaya: susun item jasa/sparepart/lainnya seperti sebelumnya.
- PKB > Persetujuan Estimasi Digital: Owner/Admin membuat tautan berlaku 3/7/14 hari.
- Link berisi daftar item, jumlah, harga jual, total; TIDAK menampilkan modal/internal notes.
- Admin mengirim URL lewat WhatsApp secara MANUAL (tanpa integrasi API WA).
- Pelanggan mengisi nama, centang kewenangan, lalu pilih Setujui/Tolak.
- Keputusan dengan timestamp dicatat pada pengajuan dan kolom approval PKB + case logs.
- Pengajuan lama yang menunggu otomatis tidak berlaku ketika pengajuan baru dibuat,
  dan perubahan item estimasi membatalkan pengajuan pending serta memerlukan approval ulang.
- Pelanggan tidak bisa mengubah keputusan melalui tautan yang sudah diproses.
- Tidak otomatis memindahkan pekerjaan ke Repair, tidak otomatis membuat tagihan.
- QR PKB lama DAN foto dokumentasi tetap tersedia seperti di v5.6.1.

PERINGATAN:
- Tautan memiliki sifat bearer token; yang memiliki link dapat memutuskan.
  Konfirmasi nama hanya deklarasi, BUKAN verifikasi identitas kuat.
- Admin harus memastikan nomor dan penerima sebelum berbagi.
- QR versi lama masih dapat menampilkan seluruh foto, termasuk yang mungkin internal.
  Kurasi isi foto sebelum berbagi QR; pengamanan foto privat belum dilaksanakan.
- Persetujuan manual pada WP Admin tetap ada; uji agar tidak rancu dengan keputusan digital.
- Schema baru: wp_egms_estimate_approvals, dibuat saat aktivasi / migrasi idempoten.
- Belum ada uji WordPress+MySQL real, link WA, browser HP, CLabel. STAGING ONLY.
- Backup DB/uploads/plugin produksi, siapkan staging, uji restore dahulu.

UJI MINIMUM:
1. Buat PKB percobaan + 2 item estimasi dan buka panel persetujuan.
2. Buat permintaan 3 hari, buka URL lewat browser privat, cek angka item + total.
3. Masukkan nama dan klik Setujui; cek status disetujui dan case log.
4. Klik Setujui lagi; tak boleh mencatat keputusan kedua.
5. Buat permintaan kedua, tolak; cek status ditolak, alasan, waktu.
6. Buat permintaan ketiga, ubah item estimasi; URL lama ditolak, status perlu ulang.
7. Batalkan permintaan; link harus ditolak. Uji expired token dan URL salah.
8. Uji QR lama dan foto, Tracking lama, Kasir, DP, Garansi, Stok.
9. Uji akun admin vs mekanik; hanya admin/owner yang bisa membuat link.
10. Uji rollback backup, log audit, dan sanitasi input publik.
