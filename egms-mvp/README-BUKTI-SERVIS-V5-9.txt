EGMS v5.9 — BUKTI SERVIS DIGITAL (STAGING ONLY)
Basis: EGMS v5.8.2 WhatsApp Bertahap yang telah dinyatakan berhasil diuji oleh pengguna.

APA YANG DITAMBAHKAN
- Tombol 'Bukti Servis' pada aksi cepat Detail PKB.
- Panel 'Bukti Servis Digital' di halaman detail PKB khusus Owner/Admin.
- Form koreksi catatan teknis (diagnosis, repair, testing, QC) tanpa masuk WP Admin.
- Checklist kelengkapan: status selesai/diserahkan, tanggal selesai, 4 catatan teknis dan minimal 1 foto.
- Konfirmasi eksplisit Owner/Admin sebelum laporan dapat dilihat customer.
- Dokumen publik read-only yang tersambung melalui QR PKB lama (tidak ada QR baru).
- Tampilan ramah HP dan versi cetak A4 lewat browser (Cetak / Simpan PDF).
- Detail laporan: PKB, mobil/modul, keluhan, diagnosis, tindakan, testing, QC, sparepart, 6 foto, garansi.
- Jika laporan teknis, foto, sparepart, status, atau tanggal berubah setelah dipublikasikan, tautan laporan otomatis berhenti menampilkan konten sampai admin melakukan review dan publikasi ulang.
- Admin bisa menarik publikasi sewaktu-waktu.

PENTING TENTANG KEAMANAN
- QR PKB dan semua foto yang tampil di halaman QR versi sebelumnya TIDAK DIUBAH.
- Pemeriksaan laporan di sini TIDAK menyembunyikan foto dari QR PKB lama.
- Laporan baru tetap memerlukan QR token valid dan status publikasi disetujui.
- Tidak menampilkan nomor WhatsApp, nama customer, internal_notes maupun harga/modal.
- Jangan menyetujui publikasi jika foto/diagnosis berisi informasi sensitif.
- Laporan ini tidak menggantikan nota dan bukan bukti pembayaran.

SKEMA DATA
- Tambah SATU tabel wp_egms_service_reports sesuai prefix WordPress (id,case_id,revision,published,published_by,published_at).
- Tidak memodifikasi skema utama PKB, stok, kasir, pembayaran, garansi, WhatsApp, approval, atau QR.
- Catatan teknis diperbarui dalam kolom PKB yang SUDAH ADA, tidak dibuat database duplikat.
- Aktivasi tabel versi 1 diperiksa lewat egms_service_report_schema. Jika gagal ada notice Owner di wp-admin.

PANDUAN UJI STAGING
1. Backup database, folder wp-content/uploads, plugin v5.8.2 yang sudah berhasil, dan konfigurasi.
2. Pasang ZIP v5.9 pada staging terlebih dahulu. Jangan langsung produksi.
3. Buka PKB ujicoba; pastikan aksi cepat 'Bukti Servis' tampil pada Owner/Admin.
4. Pada PKB yang belum selesai, pastikan tombol publikasi belum tersedia.
5. Isi diagnosis, repair, testing, QC lewat panel Bukti Servis.
6. Isi tanggal selesai lewat QR PKB & Garansi; masukkan minimal satu foto.
7. Atur status Selesai, lihat checklist menjadi lengkap.
8. Centang review admin lalu Publikasikan; buka tautan 'Lihat / Cetak Bukti Servis'.
9. Dari QR PKB lama, pastikan tombol 'Lihat Bukti Servis' muncul dan membuka laporan sama.
10. Uji Cetak / Simpan PDF melalui menu cetak browser; foto dan laporan tidak boleh terpotong.
11. Ubah salah satu catatan teknis; pastikan tautan lama berhenti menampilkan detail sampai review ulang.
12. Publikasikan ulang; lalu Nonaktifkan Publikasi dan pastikan pelanggan tidak bisa membaca lagi.
13. Uji ulang alur penting yang sudah berhasil: approval estimasi ACC, WA semi-otomatis 3 tahap, QR CLabel, foto, DP/nota, garansi.
14. Periksa log PHP/MySQL dan riwayat publikasi pada log PKB.

BATASAN UJI YANG SUDAH DILAKUKAN
- 18 file PHP lolos 'php -l'.
- 7 file JavaScript lolos 'node --check'.
- Uji lokal fungsi readiness, hash revisi, auto-invalidation, HTML report, escaping, no private notes, print dan penolakan link usang.
- BELUM ada uji pada database MySQL/WordPress sesungguhnya, perangkat Android/Chrome, atau printer CLabel.
- Perubahan status WA/ACC lain tidak disentuh oleh pembaruan ini.
