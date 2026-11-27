EGMS OWNER UI v5.2 — REKONSILIASI KOHORT NOTA DAN VALIDASI MODAL (STAGING ONLY)
Tanggal: 20 November 2026.

PERBAIKAN:
1. Dashboard Owner dan Kasir memakai SET NOTA YANG SAMA untuk semua KPI saat filter 30/90/365 hari: tanggal TERBIT nota. Total Tagihan = SUM(grand_total); Pembayaran atas nota = SUM(paid_total); Tagihan Customer = SUM(balance_due). Ketiganya hanya dari issued invoices periode terpilih.
2. Pembayaran atas nota adalah uang yang sudah dibayarkan untuk nota pada periode terpilih sampai sekarang, bukan semua uang yang masuk ke rekening selama 30 hari. True cash masuk menurut paid_at tetap ada di Laporan Arus Kas. Jumlah transaksi pembayaran TIDAK harus sama dengan jumlah nota: nota dapat dicicil beberapa kali atau pembayaran untuk nota lama.
3. Pada kartu Owner jumlah yang tampil adalah NOTA YANG TELAH DIBAYAR dibanding semua nota, bukan hitungan seluruh catatan pembayaran yang berlainan unit.
4. Daftar Kasir/daftar pembayaran/link tagihan memakai tanggal terbit nota untuk filter terpilih, dan tagihan customer periode yang sama. Link lalu lintas tetap aktif.
5. Laba Kotor: bila modal sparepart Rp0 pada nota bernilai positif, atau ada item sparepart manual/tak terhubung dan penggunaan tanpa modal, nominal disembunyikan sebagai "Perlu cek modal"; halaman Laporan menunjukkan penyebab agar tagihan tidak salah dianggap laba. Tidak ada angka laba palsu.
6. Tidak mengubah isi nota, tanggal pembayaran, jumlah pembayaran, persediaan, SQL schema, atau data customer. Versi plugin ditingkatkan untuk menghindari cache asset lama.

PERINGATAN:
- Jika nota mempunyai bayar lebih (SUM paid_total > SUM grand_total), angka pembayaran + tagihan customer tidak harus persis sama dengan total tagihan; butuh audit nota lebih bayar.
- Status modal adalah kontrol konservatif, bukan audit akuntansi lengkap. Tanpa input harga beli, laba kotor tidak dapat disimpulkan.
- Data screenshot user belum divalidasi di database asli. Uji staging, restore backup, dan transaksi sebelum memakai di produksi.

UJI:
- Compare Kasir vs Owner pada periode all/30/90/365 (nota, tagihan, pembayaran atas nota, sisa tagihan).
- Test with invoice paid several times, invoice from last month paid today, DP legacy, void invoices, overpaid invoices.
- Verify kasir payments detail and outstanding list have same invoice cohort.
- Verify profit warning with no stock cost / manual part entries; valid profit with complete costs.
- Verify Owner report and cash-flow amounts remain clearly distinguished; QR, PKB, purchasing, customers unchanged.
