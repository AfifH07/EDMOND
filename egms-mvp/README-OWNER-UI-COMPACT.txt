EGMS Owner Dashboard UI v2 Compact — STAGING ONLY
Basis: version ownerui1 user-approved preview; no changes to DB schema.
EGMS_VERSION: 5.3.5-beta.10-rc1-warranty-sync1-ownerui2compact
EGMS_DB_VERSION: 5.3.5-beta.10-rc1 (unchanged).

UI: Dark theme. Ringkasan Bisnis top with 4 KPI, 6 shortcut tiles, expandable 10 other menus.
Keep all links and calculations intact. Utang Supplier and Selisih Kas collapsed below menus.
All searches, ranking, reports and operational dashboards preserved in expanded Analisis section.
Absensi & Payroll links remain deliberately inactive; not present in source plugin.

This ZIP is not installed on production. Backup database/uploads and active plugin before staging tests.
Test Android owner home 320/360/390/430, period filter, expansion, screen links; compare KPI to active backend.
Run cash/DP, PKB, warranty, QR and stock tests before a production release.
Rollback: restore old plugin ZIP; no migration introduced in this owner UI update.
