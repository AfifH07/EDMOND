EGMS v5.9.3 - AUDIT FIX - STAGING ONLY

Perubahan kode terarah:
- Pembuatan PKB mobile: nomor CASE dan VEH memakai ID auto-increment sesudah insert, dalam transaksi.
- Pembuatan nota dari PKB: nomor INV memakai ID auto-increment.
- Pembuatan pembelian supplier: nomor PUR memakai ID auto-increment di dalam transaksi.
- Penambahan pembayaran kasir: kunci nota FOR UPDATE, hitung ulang, validasi saldo terbaru, insert+recalculate+log+COMMIT atomik.
- Stok masuk manual: harga modal persediaan rata-rata tertimbang, konsisten dengan pembelian supplier.

Belum disentuh/masih perlu tahap lanjutan:
- Input PKB melalui admin klasik dan alur retur garansi juga diganti nomor berbasis ID setelah insert.
- Simpan/edit DP dan perubahan item nota saat pembayaran bersamaan belum memakai penguncian nota yang sama.
- DP historis tak memiliki tanggal kas sebenarnya, tidak boleh direkayasa.
- Koreksi pembelian supplier yang sudah dipakai memerlukan uji integrasi untuk valuasi modal.
- Pengujian konkuren nyata dan DB MySQL belum dilakukan, jadi STAGING ONLY.
- DILARANG instal langsung ke domain produksi tanpa backup dan validasi staging.
