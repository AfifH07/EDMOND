EGMS Owner UI v5.1 — SINKRON TOTAL KASIR (STAGING ONLY)
Tanggal: 20 November 2026

Perubahan:
1. Dashboard Owner Mobile dan WP Admin sekarang menampilkan DATA SELURUH PERIODE secara default, sama dengan tampilan Kasir tanpa filter (93 nota pada screenshot pengguna tanggal 20 November 2026).
2. Tiga indikator Owner: Total Tagihan, Pembayaran Masuk, dan Tagihan Customer memakai satu metode EGMS_Cashier::financial_summary(), yang juga dipakai halaman Kasir. Tidak ada angka yang diprogram tetap.
3. Kartu tetap bisa diklik menuju Kasir, daftar pembayaran, dan nota belum lunas. Laba Kotor tetap dihitung dari laporan EGMS untuk periode yang sama.
4. Dropdown tetap bisa memilih 30/90/365 hari. Saat dipilih, baik Kasir maupun Owner menggunakan filter periode sesuai parameter yang sama. Tagihan Customer tetap seluruh sisa tagihan saat ini.
5. Tidak ada perubahan struktur database, nota, pembayaran, rumus laba, stok, atau relasi customer.

PERHATIAN: All-time 239.897.400 = 236.397.400 + 3.500.000 berasal dari screenshot saat itu, bukan angka hardcoded dan bukan hasil query langsung ke hosting. Angka akan mengikuti database nyata saat plugin dijalankan. Laporan ringkas 30 hari berbeda dari semua periode karena filter tanggal. Untuk periode terbatas, billed - incoming belum tentu sama dengan tagihan customer (tanggal bayar tidak sama dengan tanggal terbit nota).

UJI DI STAGING SEBELUM PRODUKSI:
- Backup database, plugin lama, dan folder wp-content/uploads. Uji kemampuan restore.
- Pastikan Kasir default dan Owner default mempunyai total nota/total tagihan/pembayaran masuk/sisa tagihan sama, terutama semua periode.
- Uji dropdown 30, 90, 365 hari; cek tautan kartu Owner dan rincian Kasir, DP lama, pembayaran terbaru, void/cancel nota.
- Uji dengan akun Owner dan Admin, serta semua fitur EGMS v5 (PKB, stok, pembelian, customer, garansi, QR).
- Jangan install langsung ke produksi sebelum pengujian pada WordPress/MySQL dan HP kantor selesai.
