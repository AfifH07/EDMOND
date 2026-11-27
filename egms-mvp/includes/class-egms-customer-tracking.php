<?php
if (!defined('ABSPATH')) exit;

/**
 * EGMS Customer Tracking - Tahap 1.
 * Public read-only tracking with a revocable, expiring, per-PKB capability link.
 * No internal notes, photo library, financial data, or customer contact data are exposed.
 */
class EGMS_Customer_Tracking {
    const SCHEMA_OPTION = 'egms_customer_tracking_schema';
    const SCHEMA_VERSION = '1';
    private static $public_statuses = [
        'data_belum_lengkap' => 'Registrasi diterima',
        'menunggu_pemeriksaan' => 'Menunggu pemeriksaan',
        'sedang_diagnosis' => 'Sedang diagnosis',
        'menunggu_approval' => 'Menunggu konfirmasi',
        'estimasi_biaya' => 'Penyusunan estimasi',
        'sedang_repair' => 'Dalam proses perbaikan',
        'sedang_testing' => 'Dalam proses pengujian',
        'qc' => 'Pemeriksaan akhir (QC)',
        'selesai' => 'Pekerjaan selesai',
        'tidak_dapat_direpair' => 'Tidak dapat diperbaiki',
        'diserahkan' => 'Unit telah diserahkan',
    ];

    public static function init() {
        add_action('admin_post_egms_tracking_manage', [__CLASS__, 'manage_link']);
        add_action('template_redirect', [__CLASS__, 'serve_public_tracking'], -10);
    }

    private static function table() {
        global $wpdb;
        return $wpdb->prefix . 'egms_customer_tracking';
    }

    public static function activate() {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $table = self::table();
        $charset = $wpdb->get_charset_collate();
        dbDelta("CREATE TABLE {$table} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            case_id BIGINT UNSIGNED NOT NULL,
            secret VARCHAR(64) NOT NULL,
            active TINYINT(1) NOT NULL DEFAULT 1,
            expires_at DATETIME NOT NULL,
            created_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            view_count BIGINT UNSIGNED NOT NULL DEFAULT 0,
            last_viewed_at DATETIME NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY case_id (case_id),
            KEY expires_at (expires_at)
        ) {$charset};");
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) === $table) {
            update_option(self::SCHEMA_OPTION, self::SCHEMA_VERSION, false);
            return true;
        }
        update_option('egms_customer_tracking_schema_error', 'Tabel tracking customer belum berhasil dibuat.');
        return false;
    }

    public static function maybe_install() {
        if (get_option(self::SCHEMA_OPTION) === self::SCHEMA_VERSION) return;
        if (get_transient('egms_customer_tracking_install_lock')) return;
        set_transient('egms_customer_tracking_install_lock', '1', 5 * MINUTE_IN_SECONDS);
        if (self::activate()) delete_option('egms_customer_tracking_schema_error');
    }

    private static function allowed() {
        return is_user_logged_in() && current_user_can('egms_admin_access');
    }

    private static function get_record($case_id) {
        global $wpdb;
        $table = self::table();
        return $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE case_id=%d LIMIT 1", absint($case_id)));
    }

    private static function make_token($case_id, $secret) {
        return hash_hmac('sha256', absint($case_id) . ':' . (string) $secret, wp_salt('auth'));
    }

    private static function public_url($case_id, $record) {
        if (!$record || !$record->active || self::is_expired($record)) return '';
        return add_query_arg([
            'egms_tracking' => absint($case_id),
            'token' => self::make_token($case_id, $record->secret),
        ], home_url('/'));
    }

    /** Existing active customer link, for manual WhatsApp status drafts only. */
    public static function shareable_link($case_id) {
        if (!is_user_logged_in() || !current_user_can('egms_admin_access')) return '';
        $case_id = absint($case_id);
        return $case_id ? self::public_url($case_id, self::get_record($case_id)) : '';
    }

    private static function is_expired($record) {
        $expiry = strtotime((string) $record->expires_at . ' UTC');
        return !$expiry || $expiry <= time();
    }

    private static function safe_phone($raw) {
        $num = preg_replace('/\D+/', '', (string) $raw);
        if (!$num || strlen($num) > 16) return '';
        if (strpos($num, '0') === 0) $num = '62' . substr($num, 1);
        elseif (strpos($num, '8') === 0) $num = '62' . $num;
        // Only direct Indonesian WhatsApp numbers; do not silently send to unknown destinations.
        return preg_match('/^628\d{7,12}$/', $num) ? $num : '';
    }

    public static function mobile_case_panel($case_id, $case = null) {
        if (!self::allowed()) return;
        global $wpdb;
        $case_id = absint($case_id);
        if (!$case_id) return;
        if (!$case) {
            $cases = $wpdb->prefix . 'egms_cases';
            $case = $wpdb->get_row($wpdb->prepare("SELECT id,case_code,customer_id,status FROM {$cases} WHERE id=%d", $case_id));
        }
        if (!$case) return;
        $record = self::get_record($case_id);
        $url = self::public_url($case_id, $record);
        $whatsapp = trim((string) ($case->whatsapp ?? ''));
        if (!$whatsapp && !empty($case->customer_id)) {
            $customers = $wpdb->prefix . 'egms_customers';
            $whatsapp = (string) $wpdb->get_var($wpdb->prepare("SELECT whatsapp FROM {$customers} WHERE id=%d", (int) $case->customer_id));
        }
        $message = "Halo, berikut link pelacakan pekerjaan " . (string) $case->case_code . " di Edmond Auto Garage:\n" . $url . "\n\nLink hanya untuk penerima, mohon tidak dibagikan ke orang lain.";
        $phone = self::safe_phone($whatsapp);
        $wa_link = 'https://wa.me/' . $phone . '?text=' . rawurlencode($message);
        ?>
        <section class="egmsm-card egms-tracking-staff" id="egms-customer-tracking">
            <div class="egmsm-info-head"><div><h2>📱 Tracking PKB Pelanggan</h2><p>Link khusus untuk pelanggan memantau status pekerjaan. Tahap 1: baca saja, belum mengirim WhatsApp otomatis.</p></div></div>
            <?php if ($record && $url): ?>
                <div class="egms-tracking-badge is-active">● Link aktif sampai <?php echo esc_html(wp_date('d/m/Y H:i', strtotime($record->expires_at . ' UTC'))); ?></div>
                <div class="egms-tracking-link"><input type="url" aria-label="Link tracking customer" readonly id="egms-customer-tracking-url" value="<?php echo esc_attr($url); ?>"><button type="button" data-egms-copy-tracking="egms-customer-tracking-url">📋 Salin</button></div>
                <div class="egms-tracking-actions">
                    <a class="egmsm-primary egmsm-link-button" href="<?php echo esc_url($wa_link); ?>" target="_blank" rel="noopener noreferrer">💬 Kirim lewat WhatsApp</a>
                    <a class="egmsm-secondary" href="<?php echo esc_url($url); ?>" target="_blank" rel="noopener noreferrer">👁️ Lihat halaman pelanggan</a>
                </div>
                <p class="egms-tracking-note">WhatsApp hanya dibuka dengan pesan siap kirim. <strong>Admin tetap harus menekan Kirim sendiri.</strong><?php if (!$phone): ?> Nomor WA tidak valid/belum terisi, pilih penerima secara manual di WhatsApp.<?php endif; ?></p>
            <?php else: ?>
                <p class="egms-tracking-note"><?php echo $record ? 'Link telah kedaluwarsa atau dinonaktifkan. Buat ulang untuk membagikan link baru.' : 'Belum ada link tracking untuk PKB ini.'; ?></p>
            <?php endif; ?>
            <div class="egms-tracking-actions">
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                    <input type="hidden" name="action" value="egms_tracking_manage"><input type="hidden" name="case_id" value="<?php echo esc_attr($case_id); ?>"><input type="hidden" name="operation" value="rotate">
                    <?php wp_nonce_field('egms_tracking_manage_' . $case_id); ?>
                    <label>Link berlaku <select name="valid_days"><option value="30">30 hari</option><option value="90" selected>90 hari</option><option value="180">180 hari</option></select></label>
                    <button type="submit" class="egmsm-secondary" data-egms-confirm-rotate><?php echo $record ? '🔄 Buat Ulang Link' : '🔗 Aktifkan Tracking'; ?></button>
                </form>
                <?php if ($record && $record->active): ?>
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                    <input type="hidden" name="action" value="egms_tracking_manage"><input type="hidden" name="case_id" value="<?php echo esc_attr($case_id); ?>"><input type="hidden" name="operation" value="revoke">
                    <?php wp_nonce_field('egms_tracking_manage_' . $case_id); ?>
                    <button type="submit" class="egmsm-secondary" data-egms-confirm-revoke>🚫 Nonaktifkan Link</button>
                </form>
                <?php endif; ?>
            </div>
            <small class="egms-tracking-note">Aman untuk berbagi status saja: tidak menampilkan catatan internal, biaya, nomor WA, seluruh riwayat kendaraan, atau galeri privat. Link dapat dibatalkan kapan saja.</small>
        </section>
        <?php
    }

    public static function manage_link() {
        if (!self::allowed()) wp_die('Akses Owner atau Admin diperlukan.', '', ['response' => 403]);
        $case_id = absint($_POST['case_id'] ?? 0);
        check_admin_referer('egms_tracking_manage_' . $case_id);
        $operation = sanitize_key(wp_unslash($_POST['operation'] ?? ''));
        global $wpdb;
        $cases = $wpdb->prefix . 'egms_cases';
        if (!$case_id || !(int) $wpdb->get_var($wpdb->prepare("SELECT id FROM {$cases} WHERE id=%d", $case_id))) {
            wp_die('PKB tidak ditemukan.', '', ['response' => 404]);
        }
        $table = self::table();
        if ($operation === 'rotate') {
            $days = absint($_POST['valid_days'] ?? 90);
            if (!in_array($days, [30,90,180], true)) wp_die('Masa berlaku tidak valid.', '', ['response' => 400]);
            try { $secret = bin2hex(random_bytes(32)); }
            catch (Throwable $e) { wp_die('Gagal menghasilkan link aman.'); }
            $now = current_time('mysql', true); // UTC
            $expires = gmdate('Y-m-d H:i:s', time() + $days * DAY_IN_SECONDS);
            $data = [
                'secret' => $secret, 'active' => 1, 'expires_at' => $expires,
                'updated_at' => $now, 'created_by' => get_current_user_id(),
                'view_count' => 0, 'last_viewed_at' => null,
            ];
            $existing = self::get_record($case_id);
            if ($existing) $ok = $wpdb->update($table, $data, ['case_id' => $case_id]);
            else $ok = $wpdb->insert($table, array_merge($data, ['case_id' => $case_id, 'created_at' => $now]));
            if ($ok === false) wp_die('Tidak dapat menyimpan link tracking. Periksa database.');
            $notice = 'Link tracking berhasil dibuat. Link lama (jika ada) sudah tidak berlaku.';
        } elseif ($operation === 'revoke') {
            $ok = $wpdb->update($table, ['active' => 0, 'updated_at' => current_time('mysql', true)], ['case_id' => $case_id]);
            if ($ok === false) wp_die('Gagal menonaktifkan link.');
            $notice = 'Link tracking dinonaktifkan.';
        } else {
            wp_die('Aksi tidak valid.', '', ['response' => 400]);
        }
        wp_safe_redirect(add_query_arg([
            'case_id' => $case_id,
            'egms_msg' => $notice,
        ], home_url('/egms-mobile/')) . '#egms-customer-tracking');
        exit;
    }

    public static function serve_public_tracking() {
        if (!isset($_GET['egms_tracking'])) return;
        $case_id = absint($_GET['egms_tracking']);
        $token = sanitize_text_field(wp_unslash($_GET['token'] ?? ''));
        self::private_headers();
        if (!$case_id || !preg_match('/^[a-f0-9]{64}$/D', $token)) {
            self::error_page(); exit;
        }
        $record = self::get_record($case_id);
        if (!$record || !(int) $record->active || self::is_expired($record) || !hash_equals(self::make_token($case_id, $record->secret), $token)) {
            self::error_page(); exit;
        }
        global $wpdb;
        $cases = $wpdb->prefix . 'egms_cases';
        $row = $wpdb->get_row($wpdb->prepare("SELECT id,case_code,intake_date,completion_date,system_type,status,updated_at FROM {$cases} WHERE id=%d LIMIT 1", $case_id));
        if (!$row) { self::error_page(); exit; }
        $logs = $wpdb->prefix . 'egms_case_logs';
        $events = $wpdb->get_results($wpdb->prepare("SELECT status,created_at FROM {$logs} WHERE case_id=%d ORDER BY id DESC LIMIT 45", $case_id));
        $timeline = [];
        $last_status = null;
        foreach ((array) $events as $event) {
            $key = (string) $event->status;
            if (!isset(self::$public_statuses[$key]) || $key === $last_status) continue;
            $timeline[] = ['label' => self::$public_statuses[$key], 'date' => (string) $event->created_at];
            $last_status = $key;
            if (count($timeline) === 8) break;
        }
        $table = self::table();
        $wpdb->query($wpdb->prepare("UPDATE {$table} SET view_count=view_count+1,last_viewed_at=%s WHERE id=%d", current_time('mysql', true), (int) $record->id));
        self::render_public_page($row, $timeline);
        exit;
    }

    private static function private_headers() {
        nocache_headers();
        header('X-Robots-Tag: noindex, nofollow, noarchive', true);
        header('Referrer-Policy: no-referrer', true);
        header('Cache-Control: private, no-store, max-age=0', true);
        header('Content-Security-Policy: default-src \'none\'; style-src \'unsafe-inline\'; base-uri \'none\'; form-action \'none\'; frame-ancestors \'none\'', true);
        header('Content-Type: text/html; charset=' . get_bloginfo('charset'), true);
    }

    private static function error_page() {
        status_header(404);
        echo '<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Tracking tidak tersedia</title><style>body{margin:0;background:#edf2f9;font-family:system-ui;color:#17253d;min-height:100vh;display:grid;place-items:center;padding:20px}.card{max-width:420px;background:white;border-radius:18px;padding:30px;text-align:center}p{color:#64748b;line-height:1.55}</style></head><body><div class="card"><h1>Tracking tidak tersedia</h1><p>Link tidak valid, kedaluwarsa, atau sudah dinonaktifkan. Hubungi Edmond Auto Garage untuk mendapatkan link terbaru.</p></div></body></html>';
    }

    private static function format_site_date($value, $format) {
        if (!$value) return '-';
        try {
            // PKB/log timestamps are stored in WordPress local time, not UTC.
            $date = new DateTimeImmutable((string) $value, wp_timezone());
            return wp_date($format, $date->getTimestamp());
        } catch (Exception $e) {
            return '-';
        }
    }

    private static function render_public_page($case, $timeline) {
        $status = self::$public_statuses[$case->status] ?? 'Status sedang diperbarui';
        $updated = self::format_site_date($case->updated_at, 'd M Y, H:i');
        $intake = self::format_site_date($case->intake_date, 'd M Y');
        ?>
<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="theme-color" content="#0c1b36"><meta name="robots" content="noindex,nofollow,noarchive"><title>Tracking <?php echo esc_html($case->case_code); ?> · Edmond Auto Garage</title>
<style>
*{box-sizing:border-box}body{margin:0;font-family:system-ui,-apple-system,Segoe UI,Roboto,sans-serif;background:#eff3f9;color:#14233d}header{background:linear-gradient(135deg,#0c1b36,#1555b5);color:white;padding:22px 17px 31px}header .wrap,main,footer{max-width:680px;margin:auto}.brand{font-weight:800;font-size:19px;display:flex;gap:12px;align-items:center}.logo{background:#050505;border-radius:13px;width:44px;height:44px;display:grid;place-items:center;overflow:hidden;flex:none}.logo img{display:block;width:100%;height:100%;object-fit:cover}.muted{color:#aec9ed;font-size:13px}header h1{font-size:28px;margin:24px 0 6px}main{padding:18px 14px}.card{background:white;border:1px solid #e1e7f0;padding:18px;border-radius:19px;margin-bottom:14px;box-shadow:0 7px 26px #14233d0b}.eyebrow{text-transform:uppercase;font-size:12px;color:#55708e;font-weight:850;letter-spacing:.07em}.status{padding:13px 15px;background:#dbeafe;color:#1d4ed8;border-radius:12px;font-size:22px;font-weight:900;line-height:1.3;margin:12px 0}.grid{display:grid;grid-template-columns:1fr 1fr;gap:14px}.grid div{border-top:1px solid #e2e8f0;padding-top:10px;min-width:0}.grid small{color:#64748b;display:block;margin-bottom:5px}.grid b{overflow-wrap:anywhere}.timeline{border-left:3px solid #93c5fd;margin-left:7px}.event{padding:0 0 18px 17px;position:relative}.event:last-child{padding-bottom:0}.event:before{content:"";position:absolute;left:-8px;top:3px;width:11px;height:11px;border-radius:50%;background:#2563eb;border:3px solid #dbeafe}.event small{color:#64748b;display:block;margin-top:4px}footer{text-align:center;padding:0 15px 27px;font-size:12px;color:#64748b}.callout{background:#eff6ff;border-left:4px solid #3b82f6;padding:12px;border-radius:9px;font-size:13px;line-height:1.55}@media(max-width:360px){.grid{grid-template-columns:1fr}}
</style></head><body>
<header><div class="wrap"><div class="brand"><span class="logo"><img src="<?php echo esc_url(EGMS_URL . "assets/edmond-logo.png"); ?>" alt="Logo Edmond Auto Garage" width="44" height="44"></span><div>Edmond Auto Garage<div class="muted">Spesialis ECU &amp; elektrikal mobil</div></div></div><h1>Tracking Pekerjaan</h1><div class="muted">Pantau status perbaikan melalui EGMS</div></div></header>
<main>
<section class="card"><div class="eyebrow">Nomor PKB</div><h2><?php echo esc_html($case->case_code); ?></h2><div class="eyebrow">Status saat ini</div><div class="status"><?php echo esc_html($status); ?></div><div class="grid"><div><small>Diterima</small><b><?php echo esc_html($intake); ?></b></div><div><small>Update terakhir</small><b><?php echo esc_html($updated); ?></b></div><?php if (!empty($case->system_type)): ?><div><small>Jenis layanan</small><b><?php echo esc_html($case->system_type); ?></b></div><?php endif; ?><?php if (!empty($case->completion_date)): ?><div><small>Tanggal selesai</small><b><?php echo esc_html(self::format_site_date($case->completion_date, 'd M Y')); ?></b></div><?php endif; ?></div></section>
<section class="card"><h2>Riwayat status</h2><?php if (!$timeline): ?><p>Belum ada pembaruan status.</p><?php else: ?><div class="timeline"><?php foreach ($timeline as $event): ?><div class="event"><b><?php echo esc_html($event['label']); ?></b><small><?php echo esc_html(self::format_site_date($event['date'], 'd M Y H:i')); ?></small></div><?php endforeach; ?></div><?php endif; ?></section>
<section class="card"><div class="callout">🔒 Ini halaman pemantauan status, bukan halaman persetujuan biaya. Detail teknis, dokumen, dan foto hanya akan dibagikan jika sudah disetujui admin. Jika ada informasi yang perlu dikonfirmasi, silakan hubungi Edmond Auto Garage.</div></section>
</main><footer>© Edmond Auto Garage · Powered by EGMS</footer></body></html>
        <?php
    }
}
