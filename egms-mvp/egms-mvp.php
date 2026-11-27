<?php
/**
 * Plugin Name: EGMS Unified
 * Description: Edmond Garage Management System v5.3.5 — uang DP + perbaikan migrasi kolom kendaraan + edit harga sparepart luar stok + direct print CLabel + filter PKB + kamera/galeri + edit tanggal masuk PKB.
 * Version: 5.3.5-beta.10-rc1-ownerui5-10-3-wa-approval-link-diagnostic-staging
 * Author: Edmond Auto Garage
 */
if (!defined('ABSPATH')) exit;
define('EGMS_VERSION', '5.3.5-beta.10-rc1-ownerui5-10-2-wa-approval-link-staging');
define('EGMS_DB_VERSION', '5.3.5-beta.10-rc1');
define('EGMS_PATH', plugin_dir_path(__FILE__));
define('EGMS_URL', plugin_dir_url(__FILE__));
require_once EGMS_PATH . 'includes/class-egms-db.php';
require_once EGMS_PATH . 'includes/class-egms-customers.php';
require_once EGMS_PATH . 'includes/class-egms-admin.php';
require_once EGMS_PATH . 'includes/class-egms-owner.php';
require_once EGMS_PATH . 'includes/class-egms-access.php';
require_once EGMS_PATH . 'includes/class-egms-inventory.php';
require_once EGMS_PATH . 'includes/class-egms-purchasing.php';
require_once EGMS_PATH . 'includes/class-egms-warranty-returns.php';
require_once EGMS_PATH . 'includes/class-egms-qr.php';
require_once EGMS_PATH . 'includes/class-egms-service-report.php';
require_once EGMS_PATH . 'includes/class-egms-customer-tracking.php';
require_once EGMS_PATH . 'includes/class-egms-estimate-approval.php';
require_once EGMS_PATH . 'includes/class-egms-whatsapp-notifications.php';
require_once EGMS_PATH . 'includes/class-egms-cashier.php';
require_once EGMS_PATH . 'includes/class-egms-shortcodes.php';
require_once EGMS_PATH . 'includes/class-egms-beta.php';
require_once EGMS_PATH . 'includes/class-egms-mobile.php';
require_once EGMS_PATH . 'includes/class-egms-hr.php';

/**
 * Upgrade idempoten: tandai versi skema baru hanya setelah kolom PKB dan DP
 * benar-benar ada. Jangan menganggap migrasi berhasil hanya karena dbDelta
 * dipanggil (mis. akses ALTER TABLE di hosting tidak cukup).
 */
function egms_unified_upgrade_schema() {
    EGMS_DB::activate();
    EGMS_Inventory::activate();
    EGMS_Purchasing::activate();
    EGMS_Warranty_Returns::activate();
    EGMS_QR::activate();
    EGMS_Cashier::activate();
    if (EGMS_DB::required_columns_ready() && EGMS_Cashier::down_payment_column_ready()) {
        update_option('egms_db_version', EGMS_DB_VERSION);
        delete_option('egms_schema_upgrade_error');
        delete_transient('egms_schema_retry_lock');
        return true;
    }
    update_option('egms_schema_upgrade_error', 'Migrasi EGMS belum lengkap: kolom kendaraan atau DP belum tersedia. Periksa izin DB / log WordPress sebelum melanjutkan.');
    return false;
}

function egms_unified_activate() {
    egms_unified_upgrade_schema();
    EGMS_Access::activate();
    EGMS_Unified_Mobile::activate();
    EGMS_Customer_Tracking::activate();
    EGMS_Estimate_Approval::activate();
    EGMS_WhatsApp_Notifications::activate();
    // Cegah dua tampilan mobile berebut shortcode yang sama.
    if (function_exists('deactivate_plugins')) {
        deactivate_plugins('egms-mobile-edition/egms-mobile-edition.php', true);
    }
}
register_activation_hook(__FILE__, 'egms_unified_activate');

add_action('admin_notices', function () {
    if (!current_user_can('manage_options')) return;
    $problem = get_option('egms_schema_upgrade_error');
    if ($problem) {
        echo '<div class="notice notice-error"><p><strong>EGMS:</strong> ' . esc_html($problem) . '</p></div>';
    }
    $tracking_problem = get_option('egms_customer_tracking_schema_error');
    if ($tracking_problem) echo '<div class="notice notice-error"><p><strong>EGMS Tracking:</strong> ' . esc_html($tracking_problem) . '</p></div>';
    $estimate_problem = get_option('egms_estimate_approval_schema_error');
    if ($estimate_problem) echo '<div class="notice notice-error"><p><strong>EGMS Estimasi:</strong> ' . esc_html($estimate_problem) . '</p></div>';
    $service_report_problem = get_option('egms_service_report_schema_error');
    if ($service_report_problem) echo '<div class="notice notice-error"><p><strong>EGMS Bukti Servis:</strong> ' . esc_html($service_report_problem) . '</p></div>';
    $purchase_date_problem = get_option('egms_purchase_dates_schema_error');
    if ($purchase_date_problem) {
        echo '<div class="notice notice-error"><p><strong>EGMS Pembelian:</strong> ' . esc_html($purchase_date_problem) . '</p></div>';
    }
});

add_action('plugins_loaded', function () {
    if (get_option('egms_db_version') !== EGMS_DB_VERSION && !get_transient('egms_schema_retry_lock')) {
        // Jika DB gagal, batasi retry agar tidak berulang pada setiap request.
        set_transient('egms_schema_retry_lock', '1', 15 * MINUTE_IN_SECONDS);
        egms_unified_upgrade_schema();
    }
    EGMS_Customers::init();
    EGMS_Admin::init();
    EGMS_Owner::init();
    EGMS_Access::init();
    EGMS_Inventory::init();
    EGMS_Purchasing::ensure_date_columns();
    EGMS_Purchasing::ensure_payment_void_columns();
    EGMS_Purchasing::init();
    EGMS_Warranty_Returns::init();
    EGMS_QR::init();
    EGMS_Service_Report::maybe_install();
    EGMS_Service_Report::init();
    EGMS_Customer_Tracking::maybe_install();
    EGMS_Customer_Tracking::init();
    EGMS_Estimate_Approval::maybe_install();
    EGMS_Estimate_Approval::init();
    EGMS_WhatsApp_Notifications::maybe_install();
    EGMS_WhatsApp_Notifications::init();
    EGMS_Cashier::init();
    EGMS_Shortcodes::init();
    EGMS_Beta::init();
    EGMS_Unified_Mobile::init();
    EGMS_HR::init();
});
