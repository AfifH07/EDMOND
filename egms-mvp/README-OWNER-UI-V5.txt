EGMS Owner UI v5 — DASHBOARD KLIK, KOREKSI PEMBELIAN, CUSTOMER ANTI-DUPLIKAT
Status: STAGING ONLY — 20 November 2026
Plugin version: 5.3.5-beta.10-rc1-warranty-sync1-ownerui5-staging
Database version dasar: 5.3.5-beta.10-rc1 (tetap; migrasi audit tambahan dibuat saat dibutuhkan)
Dasar: EGMS Owner UI v4 COMPACT ALL MENUS; seluruh layar v4 tetap ada.

A. DASHBOARD OWNER
- Empat kartu sekarang urut: Pembayaran Masuk, Total Tagihan, Tagihan Customer, Laba Kotor.
- Kartu bisa diklik: pembayaran -> daftar pembayaran Kasir, total tagihan -> semua nota Kasir,
  tagihan customer -> daftar seluruh nota dengan sisa > 0, laba kotor -> Laporan Owner bagian laba.
- Filter 30/90/365/semua diteruskan ke daftar tagihan dan laporan.
- Tagihan Customer adalah outstanding SAAT INI dari seluruh periode, bukan outstanding berdasarkan tanggal nota.
- Penerimaan = transaksi pembayaran resmi (pembayaran paid_at) + down_payment lama dari kolom invoice.
  Karena tanggal DP dari kolom lama tidak tersedia, DP historis dikelompokkan berdasarkan issued_at nota.
- Total tagihan = total grand_total nota berstatus issued berdasarkan issued_at.
- Dashboard dan Kasir memakai perhitungan periode dari modul Laporan yang sama.
- Cache ringkasan Owner dibersihkan setelah perubahan Kasir, Pembelian, atau master Customer.
- Nota periode tidak sama dengan pembayaran periode: pembayaran invoice lama bisa masuk pada periode ini.
- Rincian metode pembayaran historis DP yang tidak punya record pembayaran tidak dapat dipastikan.

B. PEMBELIAN / SPAREPART DIBELI
- Tambah, edit, hapus item pada pembelian yang sudah ada, dari halaman Detail Pembelian.
- Form menampilkan part, Qty, harga/unit. POST admin-post dengan nonce dan cek role Owner/Admin.
- MySQL transaction + lock purchase dan parts, stok dikoreksi via mutasi in/out yang dapat ditelusuri.
- Total pembelian, subtotal dan sisa utang diperbarui sesuai pembayaran supplier tercatat.
- Tolak jika stok menjadi negatif, tidak ada item tersisa, atau total baru kurang dari pembayaran yang sudah dicatat.
- Tabel riwayat EGMS egms_purchase_item_audit merekam aksi, state, pelaku, waktu; tampil 15 terakhir.
- Biaya pokok stock moving-average saat koreksi harga terhadap pembelian historis tidak dapat direkonstruksi
  sempurna jika stok sudah keluar/terpakai. Nilai pembelian/sisa utang dihitung ulang; penyesuaian
  harga modal persediaan lama mungkin memerlukan pemeriksaan akuntansi manual.
- Penyimpanan ke tabel InnoDB / engine transaksi dibutuhkan agar rollback/locking efektif.

C. CUSTOMER MASTER & FORM PKB
- Pencarian nama customer melalui AJAX admin untuk layar PKB Mobile, PKB Baru WP admin, master customer.
- Menampilkan nama, bengkel, nomor WA, jumlah PKB, dan pilihan untuk menggunakan ID yang sudah ada.
- Server-side resolve() mendeteksi nama sama termasuk prefiks "Bengkel" jika jenis bengkel cocok.
- Hindari duplikasi baru; jika kandidat ambigu, wajib pilih salah satu ID (bukan digabung otomatis).
- Admin dapat mengedit profil dan melakukan penggabungan duplikat secara manual setelah verifikasi.
- Gabung customer memindahkan customer_id di PKB dan kendaraan secara transaksional,
  merekam snapshot profil sumber pada egms_customer_merge_audit, lalu menghapus profil sumber.
- Tidak ada pembersihan data customer ganda otomatis saat plugin diunggah.
- Form PKB Mobile kini atomik untuk pembuatan customer + kendaraan + PKB (transaction / rollback).

D. BATASAN UJI
- Code lint PHP/JS dan tes offline terbatas. BELUM ada pengujian runtime WordPress/MySQL/PWA/Android.
- Fungsi laba kotor lama dan seluruh rute lainnya tidak diubah. Audit tabel membutuhkan izin CREATE TABLE.
- Plugin ini tidak mengunggah atau memperbarui website secara otomatis.

E. TAHAP PENGUJIAN STAGING
1. BACKUP database + uploads foto dan ZIP plugin v4 yang sudah dipakai.
2. Pasang ZIP v5 di WordPress STAGING, bukan produksi, dan bersihkan cache browser/PWA.
3. Login Owner: periksa 4 KPI serta link masing-masing untuk 30/90/365/semua.
4. Bandingkan total tagihan, pembayaran+DP, sisa tagihan dan laba kotor dengan nota nyata.
5. Buat pembelian uji: tambah, edit qty naik/turun, edit harga, ganti part, hapus item.
   Verifikasi mutasi stok, riwayat, subtotal, utang supplier, dan larangan minus/overpaid.
6. Form PKB baru: ketik "Malika", "Bengkel Malika"; pilih customer lama dan simpan PKB.
   Verifikasi customer_id sama; coba nama kembar agar muncul peringatan.
7. Di master pelanggan, edit satu pelanggan, lalu uji gabung dua customer duplikat memakai data uji.
8. Uji role mekanik tidak bisa melakukan koreksi pembelian, cari pelanggan, atau gabung.
9. Uji seluruh alur existing: kasir/DP, pembayaran, stok, QR, foto, CLabel, garansi, nota publik.
10. Lakukan uji pemulihan backup di staging. Jangan deploy jika ada perbedaan saldo.

ROLLBACK: restore dari backup, kembalikan ZIP v4, clear cache/PWA.
