EOMS Office v1.8.3

Revisi Galeri Selfie Absensi:
- Klik "Lihat Foto" sekarang membuka galeri di dalam EOMS, bukan tab/gambar terpisah.
- Tombol Back Android menutup galeri dan kembali ke Rekap Absensi, tidak keluar dari aplikasi.
- Swipe kiri/kanan untuk berpindah ke selfie karyawan lain pada tanggal rekap yang sama.
- Tombol panah kiri/kanan + nama/NIK + indikator urutan foto.
- Semua fitur v1.8.2 tetap dipertahankan, termasuk bonus absensi efektif 1 September 2026.

EOMS - Edmond Office Management System
Version 1.8.0

Fitur berjalan:
- Master Karyawan & Hak Akses
- Absensi GPS + Selfie
- Izin, Sakit, Cuti & Approval
- Kasbon Karyawan + Cicilan
- Payroll bulanan + Slip Gaji
- Kas Kantor & Pengeluaran Operasional
- Rekonsiliasi Mutasi Bank CSV/XLSX

Baru v1.7.0 - Dashboard Owner & Laporan Kantor Terpadu:
- Menu Owner-only "Laporan Owner"
- Filter laporan per bulan
- Ringkasan karyawan aktif, kehadiran, keterlambatan, izin
- Total kas masuk, kas keluar, arus kas bersih
- Total payroll dan status pembayaran
- Sisa kasbon karyawan
- Ringkasan rekonsiliasi bank cocok/belum cocok
- Daftar item yang memerlukan perhatian Owner
- Ringkasan per karyawan: hadir, terlambat, izin, payroll, gaji bersih, sisa kasbon
- Ringkasan pengeluaran per kategori
- Export Excel/CSV dan Cetak/Simpan PDF
- Widget ringkas otomatis tampil pada Dashboard EOMS Owner

Catatan:
- Laporan Owner hanya dapat dibuka oleh akun Owner/Administrator EOMS.
- Tidak membuat tabel database baru; menggunakan data modul EOMS yang sudah ada.

v1.7.1 - Geofence Absensi Bengkel
- Owner dapat menetapkan titik bengkel dari GPS HP di EOMS > Lokasi Absensi.
- Radius default 100 meter, dapat diubah.
- Akurasi GPS maksimal default 100 meter.
- Validasi dilakukan di tampilan HP dan di server WordPress.
- Absensi masuk/pulang di luar radius ditolak.
- Rekap absensi menampilkan jarak titik absen dari bengkel.


v1.7.2 - Admin/HR tetap dapat absensi pribadi
- Akun Owner/Admin HR yang terhubung ke Master Karyawan sekarang mendapatkan Panel Pribadi di EOMS Mobile.
- Panel Pribadi menyediakan Absensi GPS + Selfie, Izin/Cuti, Kasbon, Slip Gaji, dan Profil Saya.
- Hak pengelola tetap aktif; dashboard HR/Owner tetap tampil di atas panel pribadi.
- Jika akun pengelola belum terhubung ke karyawan, muncul petunjuk untuk menghubungkannya melalui EOMS > Hak Akses.
- Geofence radius bengkel tetap berlaku untuk semua akun yang melakukan absensi.


v1.8.0 - Bonus Absensi Otomatis 4 Minggu
- Bonus maksimal Rp200.000 per periode payroll.
- Dibagi menjadi 4 minggu, masing-masing Rp50.000.
- Periode bonus dihitung tanggal 1-28 pada bulan payroll (4 x 7 hari).
- Hari Minggu libur dan tidak dihitung sebagai ketidakhadiran.
- Batas masuk tepat waktu maksimal pukul 07.15; setelah 07.15 dianggap terlambat.
- Minimal 1x terlambat atau 1 hari tidak masuk dalam satu minggu membuat Rp50.000 minggu tersebut hangus.
- Banyak pelanggaran dalam minggu yang sama tetap hanya menghanguskan Rp50.000 minggu tersebut.
- Bonus absensi masuk otomatis ke Payroll dan Slip Gaji sebagai komponen terpisah dari Bonus Lain.
- Tombol Buat / Lengkapi Payroll menghitung ulang bonus untuk payroll yang masih Draft.
- Payroll Approved / Paid tidak diubah otomatis agar slip yang sudah disetujui tetap konsisten.
- Karyawan dapat melihat progres bonus per minggu dari EOMS Mobile.

v1.8.1 - Monitoring Bonus Absensi Langsung di Payroll
- Halaman Payroll menampilkan "Bonus Absensi Saat Ini" yang dihitung langsung dari data absensi, walaupun payroll sudah Approved/Paid.
- Setiap karyawan menampilkan status Minggu 1-4: Lolos, Hangus, Berjalan, atau Belum Bekerja.
- Detail penyebab minggu hangus menampilkan tanggal terlambat dan/atau tidak masuk.
- Bonus yang sudah tersimpan pada payroll Approved/Paid tetap tidak diubah; monitoring ditampilkan terpisah.
- Jika bonus Draft berbeda dari kondisi absensi terkini, sistem memberi petunjuk untuk menyegarkan payroll.


v1.8.2 - Tanggal Efektif Bonus Absensi
- Program bonus absensi resmi mulai berlaku 1 September 2026.
- Data absensi sebelum 1 September 2026 tidak dihitung sebagai keterlambatan/tidak masuk untuk bonus.
- Payroll Agustus akan menampilkan Minggu 1-4 sebagai "Belum berlaku", bukan "Hangus".
- Mulai periode September: Senin-Sabtu dihitung, Minggu libur, setelah 07.15 terlambat.
- Minimal 1 kali terlambat atau 1 hari tidak masuk dalam satu minggu menghanguskan Rp50.000 minggu tersebut.
