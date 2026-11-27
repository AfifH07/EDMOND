## EGMS v5.8 — Notifikasi WhatsApp Tahap 3 (STAGING ONLY)
- Berbasis v5.7.5 (perbaikan ACC POST origin dipertahankan).
- Notifikasi status PKB melalui Meta WhatsApp Cloud API menggunakan template Utility yang disetujui, hanya jika global LIVE dan izin per-PKB valid.
- Antrean WP-Cron, mode simulasi, audit minimal, keamanan nomor dan duplikasi.
- Default nonaktif; DB baru untuk izin dan antrean; tidak mengubah skema transaksi atau approval.
- Belum diuji pada produksi/Meta; testing offline saja.

## 2026-11-22 — v5.7.4 STAGING ONLY — Perbaikan asal permintaan ACC customer

- Persetujuan customer menerima origin dari host resmi WordPress (home/site/admin) dan varian tepat www/non-www; origin eksternal tetap ditolak.
- Token otorisasi, pengecekan status, snapshot biaya, dan transaksi DB dipertahankan.
- Tidak mengubah skema atau data.

## 5.3.5-beta.10-rc1-warranty-sync1-ownerui5-4-purchase-dates-staging (22 November 2026)

- **Pembelian**: admin dapat memasukkan dan mengedit tanggal penerimaan barang dari halaman detail.
- **Pembayaran supplier**: input tanggal pembayaran aktual, serta tanggal lunas otomatis ketika utang mencapai nol; tanggal dapat dikoreksi pada transaksi lunas.
- Migrasi tambahan dua kolom tanggal nullable khusus pembelian, tanpa menjalankan ulang migrasi skema global.
- Penambahan tanggal tidak mengubah rumus kas, DP, pembelian, atau pergerakan stok.
- Khusus pengujian staging. Belum diuji langsung dengan database WordPress atau HP bengkel.

## EGMS Owner UI v5 — 20 November 2026 (STAGING ONLY)
- Empat KPI Owner diarahkan ke daftar transaksi/status Kasir/Laporan dengan periode terpilih.
- Sinkronkan sumber pembayaran+DP lama (DP dipetakan ke tanggal nota), istilah Tagihan Customer.
- Detail pembelian: tambah/edit/hapus item, koreksi stok transaksi, penolakan stok negatif/overpaid,
  audit tindakan pada tabel tambahan yang dibuat saat pertama kali dibutuhkan.
- Customer lookup AJAX saat membuat PKB & master; server-side reuse customer, edit dan merge manual,
  transaksi pembuatan PKB Mobile dibungkus rollback.
- Lihat README-OWNER-UI-V5.txt untuk batasan, risiko, uji staging dan rollback.

## 5.3.5-beta.10-rc1-warranty-sync1-ownerui4compact (20 November 2026) — STAGING ONLY

- Memadatkan tampilan halaman internal Owner (PKB, kasir, stok, laporan,
  garansi, pembelian, supplier) mengikuti dashboard utama v2.
- Simpan indikator tambahan serta rincian laporan dalam panel ekspansi;
  tampilkan 3 data awal pada HP, sisanya lewat tombol "Lihat lainnya".
- Ringkaskan topbar/judul/hero, tempatkan navigasi modul di "Menu terkait",
  dan sembunyikan filter PKB lanjutan sampai diperlukan.
- Dua aset baru khusus Owner, tanpa perubahan DB/logic kasir/PKB/garansi.
- Hanya pengujian kode + simulasi browser; belum diuji runtime WordPress.

## 2026-11-19 — Owner UI v2 compact (STAGING ONLY)
- Owner dashboard adopts dark-blue compact layout based on approved mockup.
- Four main KPI cards remain immediately visible: Tagihan, Penerimaan, Piutang, Laba Kotor.
- Supplier debt and cash difference preserved in a collapsible finance section.
- Five quick action tiles and one Menu Lainnya; all prior menu routes preserved in expanding list.
- Existing alerts, PKB search, workshop ranking, operational summaries and technicians preserved in collapsible insights.
- Default period, filters, analytics sources, user capabilities and backend business calculations unchanged.
- Only mobile owner landing screen UI changed, plus conditional header and JavaScript expansion.

## 2026-11-19 — Owner Dashboard UI v1 (staging only)
- Tata letak owner mobile mengikuti konsep menu 3 kolom, kartu PKB/piutang, 6 KPI, dan navigasi bawah.
- Shortcut ditautkan ke halaman EGMS yang sudah ada; Absensi/Payroll ditandai belum terhubung.
- Data Owner tetap memakai analytics/report_data existing dan tidak mengubah formula.
- Tidak ada perubahan skema database, transaksi, atau data pelanggan.

# 5.3.5-beta.10-rc1-warranty-sync1 (14 November 2026) — STAGING ONLY

- Dashboard Garansi disinkronkan dengan `egms_cases` (data yang digunakan badge QR PKB), bukan hanya tabel klaim/kembali.
- KPI: jumlah PKB bergaransi, aktif, lewat, segera habis (30 hari), menunggu tanggal selesai; kunjungan ulang/klaim/keputusan tetap dihitung dari `egms_warranty_returns`.
- Filter dan kartu detail PKB bergaransi, pencarian PKB, customer, plat, modul; tautan langsung ke PKB/QR dan klaim.
- Snapshot historis status pada saat kendaraan kembali tetap utuh; tidak mengubah data ataupun skema.
- Berdasarkan beta.10-rc1 yang diunggah; perubahan di rc2 sebelumnya tidak termasuk.
- Belum diuji pada WordPress/DB operasional. Wajib backup & uji staging.

---

## 5.3.5-beta.10-rc1 — Kandidat penggabungan hotfix PKB + DP (belum untuk produksi)
- Menggabungkan migrasi kendaraan dari beta.9-hotfix dan kolom/aksi/antarmuka DP dari beta.9-uang-dp.
- Nomor versi skema baru memastikan migrasi dicoba saat upgrade dari keduanya.
- Versi skema hanya ditandai terbarui jika field kendaraan dan DP sudah tersedia.
- Menghindari pengubahan nominal DP tersimpan saat perhitungan ulang nota; tampilkan peringatan untuk kelebihan pembayaran.
- Tidak menjalankan rekonsiliasi pembayaran lama secara otomatis. Staging & backup wajib sebelum produksi.

## 5.3.5-beta.9 — Hotfix database kendaraan / field Tahun
- Memperbaiki migrasi database untuk instalasi lama yang belum memiliki kolom `year` pada tabel kendaraan.
- Memastikan kolom kendaraan (`year`, transmisi, VIN, nomor mesin, warna) tersedia saat migrasi versi berjalan.
- Memperbaiki error saat membuat PKB baru yang sebelumnya dapat berhenti pada field `year`.
- Tidak menghapus atau mengubah data PKB/customer/kendaraan yang sudah ada.

## 5.3.5-beta.8 — Edit Penggunaan Sparepart Luar Stok
- Menambahkan tombol **Edit** di samping **Hapus** pada item **Sparepart di Luar Stok** di menu Penggunaan Sparepart PKB.
- Form edit dapat mengubah nama part, jumlah, satuan, modal/unit, harga customer/unit, supplier/referensi, dan keterangan.
- Setelah disimpan, total penggunaan sparepart, keuntungan, dan item nota yang sudah tersinkron ikut diperbarui otomatis.
- Pemakaian sparepart dari stok inventory tetap terkunci agar pergerakan stok lama tidak berubah tanpa transaksi koreksi.
- Tidak mengubah database dan tidak menghapus data lama.

## 5.3.5-beta.7
- Label QR CLabel PKB sekarang menampilkan nama customer.
- Link/payload QR tetap sama (mode baca detail PKB); perubahan hanya pada informasi visual label cetak.
- Tetap kompatibel dengan pilihan label 40x30, 50x30, dan 50x40 mm.

## 5.3.5-beta.6 — Edit Tanggal Masuk PKB
- Menambahkan field **Tanggal Masuk** di **Edit Informasi Pekerjaan** pada EGMS Mobile.
- Menambahkan field **Tanggal Masuk** di panel **QR PKB & Garansi → Atur tanggal masuk, selesai & garansi**.
- Tanggal masuk sekarang benar-benar disimpan ke data PKB dan otomatis memperbarui perhitungan **Lama penanganan** setelah halaman dimuat ulang.
- Validasi mencegah tanggal selesai lebih awal daripada tanggal masuk.

## 5.3.5-beta.5 — Pilihan Kamera / Galeri Foto PKB
- Panel **Kirim Foto** di EGMS Mobile kini mempunyai dua pilihan yang jelas: **Ambil dari Kamera** dan **Pilih dari Galeri**.
- Tombol kamera memakai kamera belakang perangkat bila browser mendukung `capture=environment`.
- Pilihan galeri membuka pemilih foto perangkat tanpa memaksa kamera.
- Menambahkan preview foto dan nama file sebelum tombol Upload Foto ditekan.
- Saat satu sumber dipilih, pilihan sumber lain otomatis dikosongkan agar tidak terjadi salah upload.
- Handler upload tetap kompatibel dengan field `case_file` versi lama untuk menghindari masalah dari halaman yang masih tercache.
- Tidak mengubah database, foto lama, PKB, CLabel, QR, kasir, stok, filter, maupun hak akses.

## 5.3.5-beta.4 — Filter Jenis Pekerjaan PKB
- Menambahkan filter **Jenis Pekerjaan** yang membaca langsung nilai Sistem/Modul pada data PKB, bukan hanya kelompok ECU/EPS/ABS/Wiring.
- Opsi filter menampilkan jumlah PKB per jenis, misalnya **Belum diisi (21)**, **ECU (13)**, **ABS (6)**, **Wiring Harness (3)**, dan jenis lain yang memang ada pada database.
- Menambahkan opsi khusus **Belum diisi** untuk menemukan PKB yang field Sistem/Modul-nya masih kosong agar mudah dirapikan.
- Filter jenis pekerjaan dapat digabung dengan tab Aktif/Semua/Selesai, urutan, kelompok, teknisi, pencarian, dan pagination.
- Daftar **Layanan / Modul Terbanyak** pada Dashboard Owner sekarang dapat ditekan untuk langsung membuka PKB dengan filter jenis tersebut.
- Tidak mengubah database, data PKB, fitur CLabel, QR, kasir, stok, maupun hak akses.

## 5.3.5-beta.3 — Filter & Urutkan Pekerjaan PKB
- Menambahkan filter langsung pada menu Pekerjaan/PKB tanpa mengubah data lama.
- Pilihan urutan: Prioritas, Pekerjaan Terlama, Pekerjaan Terbaru, Target Selesai Terdekat, dan Nopol A–Z.
- Menambahkan klasifikasi pekerjaan: Semua, ECU, EPS, ABS, Wiring, dan Lainnya berdasarkan field Sistem/Modul PKB.
- Owner/Admin dapat menyaring daftar berdasarkan teknisi, termasuk pekerjaan yang belum memiliki teknisi.
- Pencarian, tab Aktif/Semua/Selesai, filter, dan pagination sekarang mempertahankan pilihan satu sama lain.
- Tombol Reset Filter mengembalikan daftar ke tampilan standar.

## 5.3.5-beta.2 — Direct Print CLabel CT221B
- Tambah tombol **Print Label CLabel** langsung di detail PKB.
- Direct Bluetooth Classic/SPP melalui Web Serial di Chrome Android.
- Izin printer dipakai ulang setelah pemilihan pertama agar print berikutnya cukup satu klik.
- Label QR dirender otomatis dari PKB (QR, nomor PKB, nopol, kendaraan) dan dikirim sebagai bitmap 1-bit ke CT221B.
- Pilihan ukuran label 40×30, 50×30, dan 50×40 mm tersimpan di perangkat admin.
- Pesan diagnosis untuk browser/HTTPS, izin Bluetooth, printer sibuk, dan aplikasi CLabel yang masih terhubung.

## 5.3.5-beta.1
- Memperbaiki data customer/bengkel yang ikut berubah pada PKB lain.
- Edit PKB kini memakai copy-on-write: data bersama dipisahkan otomatis sebelum disimpan.
- Form edit PKB dilengkapi jenis customer, nama bengkel, WhatsApp, tahun, dan transmisi.
- Pembuatan PKB tidak lagi menimpa master customer/kendaraan lama hanya karena nama atau plat sama.
- Tetap membawa fitur nota satu halaman, logo, rekening BCA, dan nomor izin usaha AHU.

## 5.3.4-beta.1
- Nota online: tambah logo bengkel pada header layar dan PDF.
- Nota online: tambah nomor izin usaha AHU-0054551-AH.01.14.2023 pada tampilan layar dan PDF.

# Changelog EGMS Unified

## 5.3.3-beta.1 — Nota Online Satu Halaman
- Ringkasan total tagihan, pembayaran, sisa tagihan, dan tujuan transfer kini langsung terlihat saat nota online dibuka.
- Menambahkan tujuan transfer BCA 2711746490 atas nama Aris Hudiansyah.
- Tampilan PDF memakai layout A4 khusus yang lebih ringkas dan otomatis menyesuaikan skala agar menjadi satu halaman.
- Riwayat pembayaran dan detail lengkap tetap tersedia pada tampilan nota online.
- Tidak mengubah data nota, pembayaran, PKB, stok, maupun database.

## 5.3.2-beta.1 — Performance Hotfix
- Menghentikan sinkronisasi role/capability berulang pada setiap page load yang sebelumnya menulis database berkali-kali.
- Cache singkat 45 detik untuk analitik dan laporan dashboard Owner.
- Pagination daftar pekerjaan: 25 PKB per halaman, 40 saat pencarian.
- Menambahkan index database untuk status, teknisi, tanggal masuk, target selesai, approval, dan waktu pembaruan.
- Foto baru otomatis diperkecil maksimal 1600 px dan dikompresi; galeri memakai lazy loading.
- Tidak mengubah atau menghapus data PKB, customer, stok, transaksi, maupun foto lama.

# 5.3.1-beta.1 — Sinkron Mekanik & Ikon Dashboard

- Menambahkan pemetaan akun Mekanik ke nama teknisi pada data PKB.
- Dashboard mekanik, filter pekerjaan, statistik, dan izin membuka detail PKB menggunakan pemetaan yang sama.
- Menambahkan fallback aman untuk instalasi lama berdasarkan nama akun yang sama persis.
- Mengganti ikon emoji dashboard operasional dengan SVG internal agar tidak tampil sebagai gambar rusak.
- Menambahkan pemberitahuan bila akun Mekanik belum ditautkan ke nama teknisi PKB.
- Mempertahankan pemisahan akses Owner, Admin Bengkel, dan Mekanik.

# 5.3.0-beta.1 — Pemisahan Hak Akses

- Administrator WordPress tidak lagi otomatis memperoleh akses Owner EGMS.
- Owner diberikan capability khusus per akun.
- Admin Bengkel memakai role `EGMS Admin Bengkel`, sehingga tidak dapat membuka Dashboard Owner, Plugin, Pengaturan, atau Pengguna.
- Mekanik tetap dibatasi pada pekerjaan yang ditugaskan.
- Menu Owner baru **Hak Akses** untuk mengubah pengguna menjadi Owner, Admin Bengkel, Mekanik, atau tanpa akses EGMS.
- Semua fallback `manage_options` pada modul mobile, stok, pembelian, kasir, QR, dan garansi dihapus agar pemisahan akses konsisten.
- Migrasi menjaga akun yang melakukan pembaruan sebagai Owner utama dan menghapus capability EGMS dari role Administrator umum.

## 5.2.0-beta.1
- Redesign tahap lanjutan untuk Kasir, Pembayaran, Nota Online, QR PKB, Garansi, dan Kendaraan Kembali.
- Dashboard Kasir kini memiliki KPI berikon, filter berjumlah, kartu nota responsif, serta penanda piutang/jatuh tempo yang lebih jelas.
- Form Tambah Item, Pengaturan Nota, dan Pembayaran di Detail PKB diringkas menjadi panel buka/tutup agar halaman tidak terlalu panjang.
- Panel QR PKB dan pengaturan garansi ditata ulang dengan aksi utama yang lebih mudah dijangkau dari HP.
- Dashboard Klaim Garansi dan Kendaraan Kembali memakai kartu KPI, daftar dua kolom di desktop, dan kartu mobile yang lebih mudah dibaca.
- Nota Online dan halaman hasil scan QR memiliki navigasi cepat yang tetap berada di atas saat customer menggulir halaman.
- Tidak mengubah database, token QR, perhitungan kasir, pembayaran, nota, atau logika masa garansi.

## 5.1.0-beta.1
- Redesign Dashboard Owner menjadi control center bisnis yang lebih ringkas dan mudah dipakai di HP maupun WP Admin.
- Menampilkan angka final dari kasir: total tagihan, pembayaran masuk, laba kotor terukur, piutang, utang supplier, dan selisih kas.
- Menambahkan blok **Perlu Perhatian** untuk PKB aktif, piutang lewat tempo, utang supplier lewat tempo, dan stok menipis.
- Menambahkan akses cepat ke Laporan Owner, Kasir, Pembelian, Stok, dan seluruh PKB.
- Merapikan ranking bengkel pelanggan, kesehatan operasional, produktivitas teknisi, layanan/modul terbanyak, dan PKB terbaru.
- Menambahkan navigasi cepat pada Laporan Owner untuk berpindah ke ringkasan, laba, tren kas, pelanggan, tim, serta piutang/utang tanpa scroll panjang.
- Tidak mengubah database, perhitungan keuangan, stok, PKB, supplier, atau fitur versi 5.0.

## 5.0.0-beta.1
- Redesign modul Stok Sparepart, Supplier, dan Pembelian dengan struktur mobile-first.
- Menambahkan hero, KPI, quick action, heading daftar, dan kartu data yang lebih konsisten.
- Merapikan form master sparepart, supplier, dan pembelian.
- Merapikan detail pembelian dan riwayat pembayaran supplier.
- Tidak mengubah skema database maupun logika stok/pembayaran.

## 4.9.0-beta.1
- Redesign Dashboard Admin dan Mekanik dengan struktur mobile-first yang lebih ringkas.
- Menambahkan hero operasional dan tombol aksi utama berdasarkan peran.
- Menambahkan kartu KPI berbeda untuk Admin dan Mekanik.
- Menambahkan akses cepat ke modul yang relevan sesuai hak akses.
- Memperbarui filter pekerjaan dengan jumlah PKB pada setiap tab.
- Memperbarui pencarian dan kartu pekerjaan agar status, prioritas, customer, modul, teknisi, target, dan keterlambatan lebih mudah dibaca.
- Tidak mengubah skema database atau fitur Detail PKB v4.8.

## 4.8.0-beta.1
- Redesign total halaman Detail PKB agar lebih rapi, ringkas, dan nyaman di HP.
- Menambahkan header PKB informatif: customer/bengkel, teknisi, tanggal masuk, target selesai, prioritas, dan status.
- Menambahkan bar aksi cepat untuk Edit Data, Update Laporan, Foto, Sparepart, Kasir, QR, dan Garansi.
- Memperbarui accordion dengan ikon, deskripsi singkat, badge informasi, dan navigasi anchor yang otomatis membuka panel tujuan.
- Menata Informasi Pekerjaan menjadi grid yang mudah dibaca dan mempertahankan semua fungsi v4.7.
- Tidak ada perubahan skema database.

# EGMS Unified 4.7.0-beta.1

## Sparepart di Luar Stok
- Menambahkan form pada PKB untuk mencatat sparepart/bahan yang tidak ingin dimasukkan ke master inventory.
- Cocok untuk oli, minyak rem, chemical, bahan habis pakai, atau part yang dibeli khusus untuk satu unit.
- Mendukung jumlah, satuan, modal internal, harga customer, supplier/referensi, dan catatan.
- Item tidak mengurangi stok dan tidak membuat master sparepart baru.
- Tetap tampil pada riwayat PKB, QR mode view customer, nota, dan laporan keuntungan owner.
- Item dapat dihapus oleh Owner/Admin; item nota yang tersinkron ikut dihapus dan total nota dihitung ulang.
- Sinkronisasi kasir sekarang mencakup sparepart inventory dan sparepart luar stok.
- Laporan owner memisahkan modal sparepart stok dan modal sparepart luar stok.

# EGMS Unified 4.6.0-beta.1

- Menambahkan menu **Laporan Owner** khusus akun Owner.
- Ringkasan tagihan, pembayaran masuk, piutang, pembelian, utang supplier, laba kotor terukur, dan selisih kas.
- Tren tagihan, kas masuk, dan pembayaran supplier.
- Peringkat pekerjaan paling menguntungkan dan bengkel pelanggan terbesar.
- Produktivitas teknisi, layanan/modul, klaim garansi, stok menipis, serta nilai persediaan.
- Daftar piutang customer dan utang supplier termasuk penanda jatuh tempo.
- Export CSV yang dapat dibuka di Excel serta tombol cetak/simpan PDF.
- Tidak mengubah tabel atau data lama.

# EGMS Unified Changelog

## 4.4.0-beta.1
- Menambahkan modul **Supplier & Pembelian Sparepart** khusus Owner/Admin.
- Menambahkan master supplier: kode, PIC, WhatsApp, telepon, email, alamat, catatan, dan termin pembayaran.
- Pembelian dapat memuat beberapa sparepart dalam satu transaksi.
- Stok otomatis bertambah ketika pembelian disimpan dan riwayat stok mencatat nomor pembelian.
- Harga beli persediaan diperbarui dengan perhitungan harga rata-rata setelah barang masuk.
- Mendukung pembelian tunai/tempo, nomor nota supplier, diskon, biaya kirim, jatuh tempo, dan catatan.
- Mendukung pembayaran awal serta pembayaran supplier bertahap.
- Status pembayaran otomatis: Belum Bayar, Bayar Sebagian, dan Lunas.
- Menambahkan ringkasan total pembelian, pembayaran, utang supplier, dan transaksi jatuh tempo.
- Menambahkan pencarian transaksi berdasarkan supplier, nota, nomor pembelian, dan sparepart.
- Menambahkan menu Supplier/Pembelian pada EGMS Mobile, WP Admin, dan ringkasan Dashboard Owner.
- Hak akses pembelian dibatasi untuk Owner/Admin; Mekanik tidak dapat melihat harga beli atau utang supplier.

## 4.3.1-beta.1
- Mengubah bagian detail PKB menjadi panel **expand/minimize** agar halaman lebih ringkas.
- Panel mencakup QR PKB & Garansi, Informasi Pekerjaan, Penggunaan Sparepart, Estimasi Biaya, Kasir, Update Laporan, Kirim Foto, Foto Dokumentasi, Riwayat Aktivitas, dan Hapus PKB.
- Semua panel tertutup secara default dan dapat dibuka dengan mengetuk judulnya.
- Panel yang sedang digunakan tetap terbuka setelah form disimpan selama sesi browser yang sama.
- Tautan ber-anchor seperti Kasir dan Foto Dokumentasi otomatis membuka panel tujuan.
- Form edit informasi dan edit foto tetap langsung terbuka agar proses koreksi tidak terganggu.
- Tidak mengubah struktur database, data PKB, stok, nota, pembayaran, foto, QR, atau garansi.

## 4.3.0-beta.1
- Menambahkan modul **Kasir, Pembayaran, dan Nota Online** khusus Owner/Admin.
- Setiap PKB dapat memiliki satu nomor nota permanen dengan token publik yang aman.
- Menambahkan item tagihan jasa, sparepart, dan biaya lain.
- Menambahkan sinkronisasi pemakaian sparepart aktual serta tombol mengambil item estimasi.
- Menambahkan diskon total, tanggal jatuh tempo, dan catatan customer.
- Menambahkan pembayaran bertahap melalui Tunai, Transfer BCA, Transfer Mandiri, QRIS, atau metode lain.
- Status pembayaran dihitung otomatis menjadi Belum Bayar, Bayar Sebagian, atau Lunas.
- Menambahkan Dashboard Kasir dengan ringkasan total tagihan, terbayar, piutang, pencarian, serta filter jatuh tempo.
- Menambahkan nota online mode view yang dapat dibagikan, dicetak, atau disimpan sebagai PDF.
- Nota online tidak menampilkan data internal dan tidak memberi akses edit.
- Data nota dan pembayaran ikut dibersihkan ketika PKB dihapus permanen.

## 4.2.2-beta.1
- Menghapus tombol **Bagikan Progres ke Customer** yang langsung membuka WhatsApp dari detail PKB.
- Menghapus endpoint tautan progres lama beserta JavaScript dan CSS yang tidak lagi digunakan.
- Semua pembagian progres customer sekarang dipusatkan pada **QR PKB & Garansi** melalui Buka Mode View, Unduh QR, atau Bagikan tautan QR.
- Tidak mengubah data PKB, stok, estimasi, foto, riwayat, token QR, maupun garansi.

## 4.2.1-beta.1
- Memperbaiki tautan **Bagikan ke Customer** yang dapat dianggap tidak valid karena parameter token terpotong saat melewati WhatsApp/aplikasi pesan.
- Mengubah tautan progres menjadi format satu parameter (`egms_progress`) agar ID PKB dan token selalu terkirim utuh.
- Menambahkan kompatibilitas untuk tautan lama, termasuk kasus parameter berubah menjadi `amp;egms_token`.
- Tidak mengubah data PKB, stok, QR, estimasi, foto, maupun garansi.

## 4.2.0-beta.1
- Menambahkan QR Code permanen untuk setiap PKB dengan token acak yang tersimpan di database.
- QR membuka riwayat pekerjaan kendaraan dalam mode baca saja tanpa login.
- Menampilkan tanggal masuk, usia PKB, durasi penanganan, tanggal selesai, serah terima, dan status garansi.
- Menampilkan seluruh riwayat kunjungan untuk kendaraan yang sama.
- Menambahkan status garansi aktif, berakhir, menunggu tanggal selesai, dan belum ditetapkan.
- Menambahkan form mobile untuk tanggal selesai, masa garansi, tanggal akhir garansi, serah terima, serta syarat garansi.
- Menambahkan tombol buka mode view, unduh QR PNG, dan bagikan tautan QR.
- Menyimpan jumlah scan dan waktu scan terakhir.
- Halaman scan tidak menampilkan data pribadi customer, catatan internal, harga modal, atau kontrol edit.
- Membundel QRCode.js berlisensi MIT untuk pembuatan QR langsung di perangkat tanpa layanan QR eksternal.

## 4.1.0-beta.1
- Menambahkan keuntungan per unit, margin, potensi keuntungan stok, dan keuntungan sparepart terealisasi.
- Menambahkan tabel penggunaan sparepart lengkap pada detail PKB.
- Menampilkan sparepart yang digunakan dan total biaya pada tautan progres customer.
- Menambahkan form estimasi biaya berdasarkan kerusakan/diagnosis pada detail PKB.
- Estimasi mendukung jasa, sparepart, dan biaya lain, termasuk modal internal serta proyeksi keuntungan.
- Menampilkan estimasi biaya dan disclaimer pada halaman update customer.
- Menambahkan kartu keuntungan sparepart pada Dashboard Owner.

## 4.0.0-beta.1
- Modul stok sparepart mobile-first.
- Master sparepart, kode otomatis, kategori, satuan, lokasi rak, stok minimum, harga beli, dan harga jual.
- Transaksi stok masuk/keluar dengan riwayat permanen.
- Pemakaian sparepart langsung dari detail PKB; stok dan item PKB diperbarui otomatis.
- Dashboard stok dengan pencarian, peringatan stok menipis, nilai persediaan, dan riwayat transaksi.
- Owner/Admin dapat mengelola stok; Mekanik dapat melihat stok dan mencatat pemakaian pada PKB yang ditugaskan.

## 3.4.2-beta.1
- Menambahkan kolom pencarian pada Dashboard Owner versi mobile dan WP Admin.
- Owner dapat mencari kode PKB, nama bengkel, nama customer, plat nomor, kendaraan, sistem/modul, teknisi, dan keluhan.
- Menambahkan pencarian pada Dashboard Admin dan Dashboard Mekanik.
- Pencarian mekanik tetap dibatasi hanya pada pekerjaan yang ditugaskan kepada akun tersebut.
- Filter pencarian dapat dipakai bersama tab Aktif, Semua, Selesai, serta periode Owner Dashboard.

## 3.4.1-beta.1
- Perbaikan Owner Dashboard: ranking bengkel kini digabung berdasarkan Nama Bengkel, bukan per kontak/customer.
- Bengkel yang sama tidak lagi muncul berulang-ulang.
- Jumlah pelanggan bengkel dihitung sebagai bengkel unik.
- Nama kontak ditampilkan bila hanya satu; jika lebih dari satu ditampilkan jumlah kontak/customer.

## 3.4.0-beta.1
- Menambahkan tiga peran terpisah: **EGMS Owner**, **EGMS Admin**, dan **EGMS Mekanik**.
- Owner memperoleh dashboard analytics khusus yang menampilkan total PKB, pekerjaan aktif/selesai, pelanggan bengkel terbanyak, komposisi B2B vs perorangan, sistem/modul terbanyak, produktivitas teknisi, dan nilai estimasi PKB.
- Admin memperoleh dashboard operasional untuk membuat PKB, mengedit informasi, membagikan progres, mengelola foto, dan menghapus PKB.
- Mekanik hanya melihat CASE yang ditugaskan kepadanya serta dapat mengisi progres dan mengunggah foto.
- Menambahkan menu WP Admin **EGMS Owner** yang hanya dapat dibuka pemilik capability owner.
- Administrator WordPress tetap mendapat akses Owner dan Admin agar akun pemilik lama tidak terkunci setelah pembaruan.

## 3.3.0-beta.1
- Menambahkan tombol **Bagikan ke Customer** pada detail PKB.
- Membuat tautan progres customer yang aman menggunakan token dan dapat dibuka tanpa login EGMS.
- Jika nomor WhatsApp customer tersedia, tombol langsung membuka chat customer dengan pesan dan tautan yang sudah terisi.
- Jika nomor WhatsApp belum tersedia, tombol memakai menu Bagikan Android atau menyalin tautan.
- Halaman customer menampilkan status saat ini, informasi pekerjaan, riwayat progres, dan foto dokumentasi.
- Halaman customer tidak menampilkan nama customer, nomor WhatsApp, catatan internal, tombol admin, atau akses pengubahan data.
- Tautan diberi perlindungan noindex/noarchive dan tidak disimpan dalam cache.

## 3.2.2-beta.1
- Foto dokumentasi dibuka pada viewer di dalam EGMS.
- Tombol Back Android kembali ke detail PKB.

## 4.5.0-beta.1
- Menambahkan menu khusus **Garansi & Kendaraan Kembali** untuk Owner/Admin.
- Kendaraan yang kembali dibuat sebagai PKB baru dan ditautkan ke PKB asal.
- Menyimpan status masa garansi pada tanggal kendaraan kembali.
- Menambahkan keputusan penanganan: ditanggung, sebagian, ditolak, berbayar, atau menunggu.
- Menampilkan riwayat kunjungan kembali pada detail PKB dan halaman QR mode view.
- Menambahkan pencarian dan filter klaim garansi/kendaraan kembali.

## 5.3.5-beta.10-rc1-warranty-sync1-ownerui3unified (20 November 2026) — STAGING
- Tema mobile Owner v3 pada seluruh halaman internal: PKB, Kasir, Stok, Supplier,
  Pembelian, Garansi dan Laporan, juga form serta detail PKB.
- Topbar, breadcrumb, KPI, tombol, dan bottom navigation konsisten dengan
  owner dashboard v2 compact; menu lengkap terbuka saat dipanggil dari subpage.
- Backend, database version, query, pembayaran dan garansi tidak berubah.
- Scope hanya Owner EGMS Mobile. Admin/Mekanik serta panel WordPress tidak diubah.
- Offline: lint PHP/JS, parsing CSS, browser fixture 320–430px; belum dites live.

## 2026-11-20 — Owner UI v5.3 (STAGING ONLY)
- Laporan Owner: setiap baris Pekerjaan dapat ditekan untuk membuka detail PKB dan tindakan edit (untuk akun yang memiliki hak akses).
- Bengkel Pelanggan Terbesar → daftar PKB bengkel dengan identitas nama yang sama dan periode terbit nota; layanan/modul dan produktivitas teknisi → daftar PKB terfilter sesuai tanggal masuk.
- Piutang customer → panel Kasir pada PKB; utang supplier → detail pembelian.
- Peringkat bengkel dan teknisi pada dashboard mobile/owner admin dapat diklik.
- Layout daftar laporan di HP menjadi kartu per item sehingga tidak perlu geser tabel horizontal.
- Tidak ada perubahan skema, formula, nilai transaksi, atau aksi tulis; belum diuji dengan WordPress/MySQL staging.

## Owner UI v5.8.1 — WhatsApp Semi-Otomatis (STAGING ONLY, 2026-11-22)
- Mengganti pengiriman notifikasi WhatsApp Cloud API otomatis menjadi draf manual per status PKB.
- Memutus seluruh jalur LIVE: opsi dipaksa nonaktif, callback Cron lama hanya membatalkan job pending.
- Admin/Owner dapat memeriksa dan mengedit pesan, membuka wa.me, lalu mencatat telah mengirim secara manual.
- Perbaikan stale draft saat status atau nomor WA customer berubah; izin customer tetap wajib.
- Kolom audit manual_text, manual_by dan manual_at ditambahkan idempoten; data lama dipertahankan.
- Shortcut WA Manual di halaman detail PKB dan integrasi tautan tracking yang masih berlaku.
- Alur ACC pelanggan v5.7.5 tidak disentuh; pengujian langsung pada staging masih wajib.

## v5.8.2 — Pesan WhatsApp Semi-Otomatis Berdasarkan Tahap PKB (STAGING ONLY)
- Registrasi PKB: buat draf internal di saat penyimpanan PKB berhasil, berisi tautan tracking hanya saat link aktif.
- Update status: pesan ringkas tanpa pengulangan link dan tanpa konfirmasi siap ambil prematur.
- Selesai/diserahkan: sertakan tautan QR PKB untuk dokumentasi & garansi, dengan konfirmasi admin telah memeriksa foto.
- Pertahankan pengiriman manual, izin pelanggan, anti-stale-draft, dan pengamanan nonaktif otomatis.
- Migrasi WA outbox: `message_kind`, schema WA ke versi 3. Histori lama tetap tersimpan, draf lama ditandai tidak berlaku.
