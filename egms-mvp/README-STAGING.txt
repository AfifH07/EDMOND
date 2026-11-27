EGMS Unified 5.3.5-beta.10-rc1-warranty-sync1 — TAMBAHAN SINKRONISASI GARANSI
Tanggal: 2026-11-14

Tab Garansi membaca status garansi PKB langsung dari egms_cases, sedangkan
riwayat klaim dan kendaraan kembali tetap menggunakan egms_warranty_returns.
Baca README-WARRANTY-SYNC.txt untuk daftar perubahan dan batasannya.

PENTING: Versi ini dibuat dari rc1 yang diunggah pengguna, bukan rc2.
JANGAN PASANG KE WEBSITE UTAMA tanpa backup teruji dan uji staging.

----- PETUNJUK BASIS RC1 -----
EGMS Unified 5.3.5-beta.10-rc1 — KANDIDAT UJI COBA
Tanggal: 2026-11-02

Paket ini menggabungkan beta.9-hotfix (migrasi kendaraan/PKB) dengan
beta.9-uang-dp, menambah pemeriksaan migrasi skema, dan melindungi DP lama
agar tidak diubah diam-diam saat total nota dihitung ulang.

PENTING:
- HANYA untuk staging/website salinan, belum diuji pada server bengkel.
- BACKUP penuh database, uploads, dan folder plugin aktif sebelum pemasangan.
- Rekonsiliasi catatan DP lama terhadap transaksi nyata; jangan bayar dua kali.
- Validasi Chrome Android/CLabel dan uji restore sebelum mempertimbangkan produksi.

Laporan dan checklist: EGMS_Audit_Tahap_2_Perbaikan_dan_Pengujian_2026-11-02.md
(dibagikan terpisah bersama ZIP)
