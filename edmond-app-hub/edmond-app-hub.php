<?php
/**
 * Plugin Name: Edmond App Hub - EGMS + EOMS
 * Description: Satu pintu login Edmond Auto Garage untuk memilih EGMS atau EOMS menggunakan akun WordPress yang sama.
 * Version: 1.0.1
 * Author: Edmond Auto Garage
 */

if (!defined('ABSPATH')) exit;

define('EDMOND_HUB_VERSION', '1.0.1');
define('EDMOND_HUB_URL', plugin_dir_url(__FILE__));

class Edmond_App_Hub {
    const PAGE_SLUG = 'edmond-app';

    public static function init(){
        register_activation_hook(__FILE__, [__CLASS__, 'activate']);
        add_shortcode('edmond_app_hub', [__CLASS__, 'shortcode']);
        add_action('wp_enqueue_scripts', [__CLASS__, 'assets']);
        add_filter('login_redirect', [__CLASS__, 'login_redirect'], 50, 3);
        add_action('wp_footer', [__CLASS__, 'system_switcher']);
        add_action('admin_bar_menu', [__CLASS__, 'admin_bar'], 90);
    }

    public static function activate(){
        $page = get_page_by_path(self::PAGE_SLUG);
        if (!$page) {
            wp_insert_post([
                'post_title'   => 'Edmond App',
                'post_name'    => self::PAGE_SLUG,
                'post_status'  => 'publish',
                'post_type'    => 'page',
                'post_content' => '[edmond_app_hub]',
            ]);
        } elseif (strpos((string)$page->post_content, '[edmond_app_hub]') === false) {
            wp_update_post([
                'ID' => $page->ID,
                'post_content' => '[edmond_app_hub]',
            ]);
        }
        flush_rewrite_rules();
    }

    public static function hub_url(){
        return home_url('/'.self::PAGE_SLUG.'/');
    }

    private static function user_has_egms($user){
        if (!$user || !($user instanceof WP_User) || !$user->ID) return false;
        foreach (['egms_mobile_access','egms_owner_access','egms_admin_access','egms_mechanic_access'] as $cap) {
            if (user_can($user, $cap)) return true;
        }
        return false;
    }

    private static function egms_role($user){
        if (!$user || !($user instanceof WP_User)) return '';
        if (user_can($user, 'egms_owner_access')) return 'Owner';
        if (user_can($user, 'egms_admin_access')) return 'Admin Bengkel';
        if (user_can($user, 'egms_mechanic_access')) return 'Mekanik';
        if (user_can($user, 'egms_mobile_access')) return 'Pengguna';
        return '';
    }

    private static function user_has_eoms($user){
        if (!$user || !($user instanceof WP_User) || !$user->ID) return false;
        if (user_can($user, 'administrator') || user_can($user, 'eoms_owner')) return true;
        $access = get_user_meta($user->ID, 'eoms_access', true);
        return in_array($access, ['hr','employee'], true);
    }

    private static function eoms_role($user){
        if (!$user || !($user instanceof WP_User)) return '';
        if (user_can($user, 'administrator') || user_can($user, 'eoms_owner')) return 'Owner';
        $access = get_user_meta($user->ID, 'eoms_access', true);
        if ($access === 'hr') return 'Admin HR';
        if ($access === 'employee') return 'Karyawan';
        return '';
    }

    private static function has_any_access($user){
        return self::user_has_egms($user) || self::user_has_eoms($user);
    }

    public static function login_redirect($redirect_to, $requested_redirect_to, $user){
        if (is_wp_error($user) || !($user instanceof WP_User) || !$user->ID) return $redirect_to;
        if (!self::has_any_access($user)) return $redirect_to;

        $requested = (string)$requested_redirect_to;
        $is_owner = user_can($user, 'egms_owner_access') || user_can($user, 'manage_options');

        // Owner yang memang login menuju wp-admin tetap diarahkan ke wp-admin.
        if ($is_owner && $requested && strpos($requested, '/wp-admin') !== false) return $redirect_to;

        // Login dari EGMS, EOMS, Hub, atau akun operasional diarahkan ke satu portal.
        if (
            !$requested ||
            strpos($requested, '/egms-mobile') !== false ||
            strpos($requested, '/eoms-mobile') !== false ||
            strpos($requested, '/edmond-app') !== false ||
            user_can($user, 'egms_admin_access') ||
            user_can($user, 'egms_mechanic_access') ||
            in_array(get_user_meta($user->ID, 'eoms_access', true), ['hr','employee'], true)
        ) {
            return self::hub_url();
        }

        return $redirect_to;
    }

    public static function assets(){
        if (is_page(self::PAGE_SLUG)) {
            wp_enqueue_style('edmond-app-hub', EDMOND_HUB_URL.'assets/hub.css', [], EDMOND_HUB_VERSION);
        }
    }

    private static function technician_label($user){
        if (!$user || !$user->ID) return '';
        return trim((string)get_user_meta($user->ID, 'egms_technician_name', true));
    }

    private static function employee_name($user){
        if (!$user || !$user->ID) return '';
        global $wpdb;
        $table = $wpdb->prefix.'eoms_employees';
        $exists = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table));
        if ($exists !== $table) return '';
        return trim((string)$wpdb->get_var($wpdb->prepare("SELECT full_name FROM $table WHERE wp_user_id=%d LIMIT 1", $user->ID)));
    }

    public static function shortcode(){
        if (!is_user_logged_in()) return self::login_screen();

        $user = wp_get_current_user();
        $has_egms = self::user_has_egms($user);
        $has_eoms = self::user_has_eoms($user);
        $egms_role = self::egms_role($user);
        $eoms_role = self::eoms_role($user);
        $employee_name = self::employee_name($user);
        $technician = self::technician_label($user);
        $name = $employee_name ?: $user->display_name;

        ob_start(); ?>
        <div class="edmond-hub-shell">
          <section class="edmond-hub-head">
            <div class="edmond-hub-mark">EA</div>
            <div class="edmond-hub-user">
              <span>EDMOND AUTO GARAGE</span>
              <h1>Halo, <?php echo esc_html($name); ?></h1>
              <p>Satu akun untuk sistem bengkel dan sistem kantor.</p>
            </div>
            <a class="edmond-hub-logout" href="<?php echo esc_url(wp_logout_url(self::hub_url())); ?>">Keluar</a>
          </section>

          <div class="edmond-hub-note">
            <strong>Pilih sistem yang ingin dibuka.</strong>
            <span>Tidak perlu login ulang saat berpindah EGMS ↔ EOMS.</span>
          </div>

          <div class="edmond-hub-grid">
            <?php if ($has_egms): ?>
              <a class="edmond-system-card egms" href="<?php echo esc_url(home_url('/egms-mobile/')); ?>">
                <div class="edmond-system-icon"><?php echo self::svg('wrench'); ?></div>
                <div class="edmond-system-main">
                  <span class="edmond-system-kicker">SISTEM BENGKEL</span>
                  <h2>EGMS</h2>
                  <p>PKB, pekerjaan, progres, foto, sparepart, kasir dan operasional bengkel.</p>
                  <div class="edmond-badges"><b><?php echo esc_html($egms_role ?: 'Aktif'); ?></b><?php if($technician): ?><em>Teknisi: <?php echo esc_html($technician); ?></em><?php endif; ?></div>
                </div>
                <div class="edmond-system-open">Masuk EGMS <span>→</span></div>
              </a>
            <?php else: ?>
              <div class="edmond-system-card disabled">
                <div class="edmond-system-icon"><?php echo self::svg('wrench'); ?></div>
                <div class="edmond-system-main"><span class="edmond-system-kicker">SISTEM BENGKEL</span><h2>EGMS</h2><p>Akun ini belum memiliki akses EGMS.</p></div>
                <div class="edmond-system-open">Akses belum aktif</div>
              </div>
            <?php endif; ?>

            <?php if ($has_eoms): ?>
              <a class="edmond-system-card eoms" href="<?php echo esc_url(home_url('/eoms-mobile/')); ?>">
                <div class="edmond-system-icon"><?php echo self::svg('office'); ?></div>
                <div class="edmond-system-main">
                  <span class="edmond-system-kicker">SISTEM KANTOR</span>
                  <h2>EOMS</h2>
                  <p>Absensi, izin, kasbon, payroll, kas kantor dan administrasi karyawan.</p>
                  <div class="edmond-badges"><b><?php echo esc_html($eoms_role ?: 'Aktif'); ?></b></div>
                </div>
                <div class="edmond-system-open">Masuk EOMS <span>→</span></div>
              </a>
            <?php else: ?>
              <div class="edmond-system-card disabled">
                <div class="edmond-system-icon"><?php echo self::svg('office'); ?></div>
                <div class="edmond-system-main"><span class="edmond-system-kicker">SISTEM KANTOR</span><h2>EOMS</h2><p>Akun ini belum dihubungkan ke Hak Akses EOMS.</p></div>
                <div class="edmond-system-open">Akses belum aktif</div>
              </div>
            <?php endif; ?>
          </div>

          <?php if (!$has_egms || !$has_eoms): ?>
          <div class="edmond-hub-help">Menu yang belum aktif cukup diatur oleh Owner melalui <b>Hak Akses EGMS</b> atau <b>Hak Akses EOMS</b>. Tidak perlu membuat akun baru.</div>
          <?php endif; ?>

          <footer class="edmond-hub-foot">Edmond App Hub · v<?php echo esc_html(EDMOND_HUB_VERSION); ?></footer>
        </div>
        <?php return ob_get_clean();
    }

    private static function login_screen(){
        ob_start(); ?>
        <div class="edmond-hub-shell login">
          <section class="edmond-login-card">
            <div class="edmond-hub-mark big">EA</div>
            <span class="edmond-login-kicker">EDMOND AUTO GARAGE</span>
            <h1>Masuk Edmond App</h1>
            <p>Satu kali login untuk membuka EGMS dan EOMS sesuai hak akses akun.</p>
            <?php wp_login_form([
                'redirect' => self::hub_url(),
                'remember' => true,
                'label_username' => 'Nama pengguna / Email',
                'label_password' => 'Kata sandi',
                'label_remember' => 'Tetap masuk',
                'label_log_in' => 'Masuk',
            ]); ?>
          </section>
        </div>
        <?php return ob_get_clean();
    }

    private static function svg($name){
        if ($name === 'office') {
            return '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 21V5a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2v16M16 9h2a2 2 0 0 1 2 2v10M8 7h4M8 11h4M8 15h4M3 21h18M9 21v-3h3v3"/></svg>';
        }
        return '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M14.7 6.3a4 4 0 0 0-5-5l2.1 2.1-2.8 2.8-2.1-2.1a4 4 0 0 0 5 5L19 16.2a2 2 0 1 1-2.8 2.8L9.1 11.9"/></svg>';
    }

    public static function system_switcher(){
        if (!is_user_logged_in()) return;
        if (!is_page('egms-mobile') && !is_page('eoms-mobile')) return;
        $user = wp_get_current_user();
        if (!self::has_any_access($user)) return;
        ?>
        <style>
          .edmond-hub-switcher{position:fixed;right:14px;bottom:18px;z-index:99999;display:flex;gap:8px;align-items:center;font-family:system-ui,-apple-system,Segoe UI,Roboto,sans-serif}
          .edmond-hub-switcher a{display:inline-flex;align-items:center;gap:7px;text-decoration:none!important;padding:11px 14px;border-radius:999px;background:#111827;color:#fff!important;font-size:13px;font-weight:800;box-shadow:0 8px 30px rgba(0,0,0,.25);border:1px solid rgba(255,255,255,.15)}
          .edmond-hub-switcher a:hover{background:#1f2937;color:#fff!important}
        </style>
        <div class="edmond-hub-switcher"><a href="<?php echo esc_url(self::hub_url()); ?>">⌂ Menu Utama</a></div>
        <?php
    }

    public static function admin_bar($bar){
        if (!is_user_logged_in()) return;
        $user = wp_get_current_user();
        if (!self::has_any_access($user)) return;
        $bar->add_node([
            'id' => 'edmond-app-hub',
            'title' => 'Edmond App',
            'href' => self::hub_url(),
        ]);
    }
}

Edmond_App_Hub::init();
