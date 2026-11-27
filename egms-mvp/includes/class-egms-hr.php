<?php
if (!defined('ABSPATH')) exit;
/**
 * EGMS HR navigation hub. Explicitly does NOT replace EOMS attendance/payroll
 * database logic. Links are configured only after legacy module is verified.
 */
class EGMS_HR {
    private const OPTION = 'egms_hr_module_links';
    private static function mobile_url() { return home_url('/egms-mobile/?screen=hr'); }
    private static function is_staff() {
        return current_user_can('egms_owner_access') || current_user_can('egms_admin_access') || current_user_can('egms_mechanic_access');
    }
    public static function init() {
        add_action('admin_menu', [__CLASS__, 'settings_menu']);
        add_action('admin_post_egms_hr_links', [__CLASS__, 'save_links']);
    }
    private static function modules() {
        return [
            'attendance'=>['Absensi','Hadir, terlambat, izin','clock','cyan'],
            'payroll'=>['Payroll','Gaji dan bonus','wallet','purple'],
            'recap'=>['Rekap Absensi','Harian dan bulanan','chart','blue'],
            'payslip'=>['Slip Gaji','Riwayat gaji pribadi','receipt','amber'],
            'team'=>['Akun Tim','Pengguna dan hak akses','users','violet'],
            'hours'=>['Jam Kerja','Shift dan toleransi','calendar','teal'],
        ];
    }
    private static function allowed_module($key) {
        if (current_user_can('egms_owner_access')) return true;
        if (current_user_can('egms_admin_access')) return in_array($key,['attendance','recap','team','hours'],true);
        return in_array($key,['attendance','payslip'],true);
    }
    private static function linked_url($key) {
        if ($key==='team') {
            if (current_user_can('egms_owner_access')) return admin_url('admin.php?page=egms-access');
            return ''; // Existing admin access page is owner-only.
        }
        $links=get_option(self::OPTION,[]);
        $link=isset($links[$key]) ? trim((string)$links[$key]) : '';
        // Strictly same-origin legacy module links, configured by Owner.
        if (!$link || !wp_http_validate_url($link)) return '';
        $host=wp_parse_url($link,PHP_URL_HOST);
        $site_host=wp_parse_url(home_url(),PHP_URL_HOST);
        if (!$host || !$site_host || strcasecmp($host,$site_host)!==0) return '';
        if (wp_parse_url($link,PHP_URL_SCHEME)!=='https' && is_ssl()) return '';
        return $link;
    }
    public static function render() {
        if (!is_user_logged_in() || !self::is_staff()) {
            echo '<main class="egmsm-main"><section class="egmsm-card"><h2>Akses ditolak</h2></section></main>';
            return;
        }
        $modules=self::modules();
        ?>
        <main class="egmsm-main egms-hr-page">
            <section class="egms-hr-heading">
                <a class="egms-hr-back" href="<?php echo esc_url(home_url('/egms-mobile/?screen=owner&show_menu=1#egms-owner-menu')); ?>" aria-label="Kembali ke menu EGMS">←</a>
                <div><small>EDMOND AUTO GARAGE</small><h1>EGMS HR</h1><p>Manajemen karyawan · Satu aplikasi EGMS</p></div>
            </section>
            <p class="egms-hr-intro">Kelola absensi, penggajian, dan administrasi tim dalam satu tempat.</p>
            <nav class="egms-hr-grid" aria-label="Fitur EGMS HR">
                <?php foreach($modules as $key=>$item):
                    if (!self::allowed_module($key)) continue;
                    $url=self::linked_url($key); ?>
                    <?php if($url): ?>
                    <a class="egms-hr-tile" href="<?php echo esc_url($url); ?>" aria-label="Buka <?php echo esc_attr($item[0]); ?>">
                    <?php else: ?>
                    <div class="egms-hr-tile is-pending" aria-label="<?php echo esc_attr($item[0]); ?> belum terhubung">
                    <?php endif; ?>
                        <span class="egms-hr-symbol is-<?php echo esc_attr($item[3]); ?>" aria-hidden="true"><?php echo esc_html(['attendance'=>'◷','payroll'=>'▣','recap'=>'▥','payslip'=>'▤','team'=>'♙','hours'=>'▦'][$key]); ?></span>
                        <strong><?php echo esc_html($item[0]); ?></strong><small><?php echo esc_html($item[1]); ?></small>
                        <?php if(!$url): ?><em>Menunggu integrasi</em><?php endif; ?>
                    <?php echo $url ? '</a>' : '</div>'; ?>
                <?php endforeach; ?>
            </nav>
            <section class="egms-hr-info"><strong>Integrasi data EOMS lama</strong><p>Halaman ini sudah tersedia dengan akun EGMS yang sama. Absensi, Payroll, Rekap, Slip Gaji dan Jam Kerja baru aktif setelah modul aslinya tersambung. Data gaji dan absensi lama tidak diubah.</p>
            <?php if(current_user_can('egms_owner_access')): ?><a href="<?php echo esc_url(admin_url('admin.php?page=egms-hr-links')); ?>">Atur tautan modul →</a><?php endif; ?></section>
        </main>
        <?php
    }
    public static function settings_menu() {
        if (!current_user_can('egms_owner_access')) return;
        add_submenu_page('egms-owner-dashboard','EGMS HR · Tautan Modul','EGMS HR','egms_owner_access','egms-hr-links',[__CLASS__,'settings_page']);
    }
    public static function settings_page() {
        if (!current_user_can('egms_owner_access')) wp_die('Tidak memiliki akses');
        $links=get_option(self::OPTION,[]);
        echo '<div class="wrap"><h1>EGMS HR — Sambungan Modul</h1><p>Masukkan URL modul EOMS yang sudah benar-benar tersedia di situs WordPress yang sama. Menautkan URL tidak memigrasi database, payroll, atau membuat SSO ke sistem terpisah.</p>';
        if (isset($_GET['updated'])) echo '<div class="notice notice-success"><p>Konfigurasi tersimpan.</p></div>';
        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="egms_hr_links">'; wp_nonce_field('egms_hr_links');
        echo '<table class="form-table"><tbody>';
        foreach(self::modules() as $key=>$item) {
            if($key==='team') continue;
            echo '<tr><th><label for="hr-'.esc_attr($key).'">'.esc_html($item[0]).'</label></th><td><input id="hr-'.esc_attr($key).'" class="regular-text" type="url" name="hr_link['.esc_attr($key).']" value="'.esc_attr($links[$key]??'').'" placeholder="https://..." autocomplete="off"><p class="description">Kosongkan jika modul belum tersedia.</p></td></tr>';
        }
        echo '</tbody></table>'; submit_button('Simpan Konfigurasi'); echo '</form></div>';
    }
    public static function save_links() {
        if (!current_user_can('egms_owner_access')) wp_die('Tidak memiliki izin', '', ['response'=>403]);
        check_admin_referer('egms_hr_links');
        $raw=isset($_POST['hr_link']) && is_array($_POST['hr_link']) ? wp_unslash($_POST['hr_link']) : [];
        $allowed=array_keys(self::modules()); $out=[];
        foreach ($allowed as $key) {
            if($key==='team') continue;
            $url=isset($raw[$key]) && is_string($raw[$key]) ? esc_url_raw(trim($raw[$key]),['https','http']) : '';
            $host=$url?wp_parse_url($url,PHP_URL_HOST):'';
            $site_host=wp_parse_url(home_url(),PHP_URL_HOST);
            if($url && $host && strcasecmp($host,$site_host)===0 && wp_http_validate_url($url)) $out[$key]=$url;
        }
        update_option(self::OPTION,$out,false);
        wp_safe_redirect(admin_url('admin.php?page=egms-hr-links&updated=1')); exit;
    }
}
