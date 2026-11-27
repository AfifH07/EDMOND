EGMS Unified 5.3.5-beta.4

Pembaruan v5.3.5-beta.4 — Filter Jenis Pekerjaan:
- Menu PKB memiliki filter Jenis Pekerjaan yang diambil langsung dari field Sistem/Modul.
- Pilihan menampilkan jumlah data, termasuk Belum diisi, ECU, ABS, Wiring Harness, EPS, dan nilai lain yang ada di PKB.
- Pilih Belum diisi untuk menampilkan PKB yang Sistem/Modul-nya masih kosong.
- Filter dapat digabung dengan urutan, kelompok, teknisi, pencarian, dan tab Aktif/Semua/Selesai.
- Layanan / Modul Terbanyak di Dashboard Owner dapat ditekan untuk langsung membuka filter PKB terkait.

Pembaruan v5.3.5-beta.3 — Filter pekerjaan PKB:
- Filter urutan: Prioritas, Pekerjaan Terlama, Pekerjaan Terbaru, Target Selesai Terdekat, dan Nopol A-Z.
- Filter kategori Sistem/Modul: ECU, EPS, ABS, Wiring, Lainnya, atau semua pekerjaan.
- Owner/Admin dapat memilih teknisi tertentu atau pekerjaan yang belum ditentukan teknisinya.
- Filter tetap aktif saat pindah tab Aktif/Semua/Selesai maupun berpindah halaman.
- Reset Filter tersedia untuk kembali ke daftar standar.

Pembaruan v5.3.5-beta.2 — CLabel CT221B:
- Tombol Print Label CLabel tersedia langsung pada detail PKB.
- QR, nomor PKB, nopol, dan kendaraan dirender otomatis menjadi label thermal.
- Direct print memakai Bluetooth Classic/SPP melalui Web Serial di Chrome Android.
- Pemilihan/izin CT221B dilakukan satu kali pada print pertama; setelah izin tersimpan, print berikutnya cukup tekan tombol Print Label CLabel.
- Pilihan ukuran label: 40x30, 50x30, dan 50x40 mm. Pilihan terakhir disimpan di HP admin.
- Jika print gagal terhubung, pastikan printer menyala dan aplikasi CLabel tidak sedang memegang koneksi Bluetooth.
- Direct print harus dibuka melalui HTTPS dan Google Chrome Android yang mendukung Web Serial Bluetooth.

Pembaruan v5.3.3:
- Nota online langsung menampilkan total tagihan dan tujuan transfer.
- Rekening tujuan: BCA 2711746490 a.n. Aris Hudiansyah.
- Cetak / Simpan PDF menggunakan layout A4 ringkas satu halaman dengan penyesuaian skala otomatis.
- Detail customer, kendaraan, item tagihan, status, dan riwayat pembayaran tetap tersedia.
- Tidak ada perubahan database atau data lama.

Perbaikan v5.3.2:
- Ikon dashboard Admin/Mekanik memakai SVG internal agar tidak menjadi gambar rusak.
- Akun Mekanik dapat ditautkan ke nama teknisi yang sudah dipakai pada PKB.
- Jumlah pekerjaan, daftar aktif, pekerjaan selesai, dan akses detail membaca pemetaan teknisi yang sama.
- Form PKB baru dan edit PKB memakai nama teknisi yang sudah ditautkan.
- Hak akses Owner, Admin Bengkel, dan Mekanik tetap terpisah.

Cara sinkron mekanik:
1. Login sebagai Owner.
2. Buka EGMS Owner > Hak Akses.
3. Pada akun Mekanik, pilih role Mekanik.
4. Pilih Nama teknisi pada PKB yang sesuai.
5. Tekan Simpan, lalu login ulang akun mekanik.

Hotfix v5.3.2: perbaikan performa role database, cache dashboard Owner, pagination PKB, index database, dan optimasi foto.
