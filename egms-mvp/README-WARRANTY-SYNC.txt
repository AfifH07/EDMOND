EGMS v5.3.5-beta.10-rc1-warranty-sync1 — KANDIDAT UJI, BUKAN PRODUKSI
Basis: file EGMS_Unified_5.3.5-beta.10-rc1_STAGING.zip yang diberikan pengguna.

Masalah lama:
- Dashboard Garansi mengukur PKB yang pernah kembali saja, dari egms_warranty_returns.
- Badge QR mengukur masa garansi dari egms_cases.warranty_until dan warranty_days.
  Akibatnya badge bisa Aktif namun dashboard 0.

Perubahan:
- Statistik Garansi Aktif/Lewat/Segera Habis/Belum Dimulai dihitung langsung dari PKB.
- Daftar Semua, Aktif, Lewat, Segera Habis, Belum Dimulai mengambil PKB bergaransi.
- Riwayat klaim/kembali dan keputusan masih memakai tabel kunjungan kembali yang lama.
- Keterangan "Status saat kembali" menegaskan sifat historis snapshot.
- Pencarian mencakup customer, nomor PKB, plat, kendaraan, modul, keluhan.
- Tidak menulis, memindahkan, atau mengubah data existing, tidak ada perubahan skema.
- Jumlah per PKB, bukan per kendaraan; tanggal garansi sampai hari ini masih aktif.
- Garansi belum mulai berarti warranty_days>0 tapi warranty_until belum diisi.
- Pembacaan daftar dibatasi 300 catatan terbaru per bagian; perlu pagination bila lebih banyak.

Wajib sebelum instalasi ke website utama:
1. Siapkan backup database, uploads, dan plugin AKTIF yang bisa dipulihkan.
2. Uji paket di salinan WordPress + database yang telah disamarkan (staging).
3. Bandingkan beberapa PKB (aktif, lewat, belum dimulai) dengan QR.
4. Pastikan catatan DP lama sudah direkonsiliasi dan pekerjaan kasir tidak berubah.
5. Uji akses Owner/Admin, Chrome Android, serta navigasi filter.

Catatan: Paket ini dibuat dari rc1 yang diunggah, bukan rc2. Perbaikan di rc2
(audit tahap 3) tidak otomatis disertakan. Jangan menimpa plugin aktif tanpa validasi.
