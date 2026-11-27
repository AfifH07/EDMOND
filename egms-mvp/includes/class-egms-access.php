<?php
if (!defined('ABSPATH')) exit;

/**
 * Pemisahan hak akses EGMS.
 *
 * Owner memakai akun WordPress Administrator dengan capability owner yang
 * diberikan per pengguna. Admin bengkel dan mekanik memakai role EGMS khusus,
 * sehingga tidak dapat membuka plugin, pengguna, pengaturan, maupun dashboard
 * owner WordPress.
 */
class EGMS_Access {
    const VERSION = '5.3.2-beta.1';
    const OPTION_VERSION = 'egms_access_version';
    const OPTION_PRIMARY_OWNER = 'egms_primary_owner_user_id';
    const USER_META_TECHNICIAN = 'egms_technician_name';

    private static $egms_caps = [
        'egms_mobile_access',
        'egms_owner_access',
        'egms_admin_access',
        'egms_mechanic_access',
    ];

    public static function init(){
        // Jangan menulis ulang wp_user_roles pada setiap page load. Proses ini
        // sebelumnya menjalankan banyak update_option dan menjadi bottleneck
        // utama EGMS. Sinkronisasi role cukup saat aktivasi / perubahan versi.
        self::maybe_migrate();
        add_action('admin_menu',[__CLASS__,'menu']);
        add_action('admin_post_egms_update_user_access',[__CLASS__,'update_user_access']);
        add_action('admin_notices',[__CLASS__,'access_notice']);
    }

    public static function activate(){
        self::ensure_roles();
        self::bootstrap_primary_owner();
        update_option(self::OPTION_VERSION,self::VERSION,false);
    }

    public static function ensure_roles(){
        $roles=[
            'egms_owner'=>[
                'label'=>'EGMS Owner',
                'caps'=>[
                    'read'=>true,
                    'upload_files'=>true,
                    'egms_mobile_access'=>true,
                    'egms_owner_access'=>true,
                    'egms_admin_access'=>true,
                ],
            ],
            'egms_admin'=>[
                'label'=>'EGMS Admin Bengkel',
                'caps'=>[
                    'read'=>true,
                    'upload_files'=>true,
                    'egms_mobile_access'=>true,
                    'egms_admin_access'=>true,
                ],
            ],
            'egms_mechanic'=>[
                'label'=>'EGMS Mekanik',
                'caps'=>[
                    'read'=>true,
                    'upload_files'=>true,
                    'egms_mobile_access'=>true,
                    'egms_mechanic_access'=>true,
                ],
            ],
        ];

        foreach($roles as $slug=>$config){
            if(!get_role($slug)) add_role($slug,$config['label'],$config['caps']);
            $role=get_role($slug);
            if(!$role) continue;
            foreach(self::$egms_caps as $cap) $role->remove_cap($cap);
            foreach($config['caps'] as $cap=>$grant){
                if($grant) $role->add_cap($cap,true); else $role->remove_cap($cap);
            }
        }

        // Penting: WordPress Administrator tidak otomatis menjadi Owner EGMS.
        // Hak owner diberikan per pengguna agar akun admin bengkel tidak ikut
        // melihat dashboard owner hanya karena pernah memakai role Administrator.
        $administrator=get_role('administrator');
        if($administrator){
            foreach(self::$egms_caps as $cap) $administrator->remove_cap($cap);
        }
    }

    private static function maybe_migrate(){
        if(get_option(self::OPTION_VERSION)===self::VERSION) return;
        self::ensure_roles();
        self::bootstrap_primary_owner();
        self::migrate_mechanic_links();
        update_option(self::OPTION_VERSION,self::VERSION,false);
    }

    /**
     * Hubungkan akun mekanik lama dengan nama teknisi di PKB bila ada kecocokan
     * yang benar-benar sama. Tidak menebak nama agar pekerjaan mekanik lain
     * tidak ikut terbuka.
     */
    private static function migrate_mechanic_links(){
        $technicians=self::technician_names_from_cases();
        if(!$technicians) return;
        foreach(get_users(['role'=>'egms_mechanic','fields'=>'all']) as $user){
            if(trim((string)get_user_meta($user->ID,self::USER_META_TECHNICIAN,true))!=='') continue;
            $match=self::suggest_technician_name($user,$technicians);
            if($match!=='') update_user_meta($user->ID,self::USER_META_TECHNICIAN,$match);
        }
    }

    private static function technician_names_from_cases(){
        global $wpdb;
        $table=$wpdb->prefix.'egms_cases';
        $rows=$wpdb->get_col("SELECT DISTINCT TRIM(technician) FROM {$table} WHERE technician IS NOT NULL AND TRIM(technician)<>'' ORDER BY TRIM(technician)");
        return array_values(array_filter(array_map('trim',(array)$rows)));
    }

    private static function suggest_technician_name(WP_User $user,$technicians){
        $aliases=[
            trim((string)$user->display_name),
            trim((string)$user->user_login),
            trim((string)get_user_meta($user->ID,'nickname',true)),
            trim((string)get_user_meta($user->ID,'first_name',true).' '.(string)get_user_meta($user->ID,'last_name',true)),
        ];
        foreach($technicians as $technician){
            foreach($aliases as $alias){
                if($alias!=='' && strcasecmp($alias,trim((string)$technician))===0) return trim((string)$technician);
            }
        }
        return '';
    }

    public static function linked_technician_name($user_id){
        return trim((string)get_user_meta(absint($user_id),self::USER_META_TECHNICIAN,true));
    }

    private static function bootstrap_primary_owner(){
        $owner_id=absint(get_option(self::OPTION_PRIMARY_OWNER));
        $owner=$owner_id?get_user_by('id',$owner_id):false;

        if(!$owner){
            $current_id=get_current_user_id();
            if($current_id && user_can($current_id,'manage_options')){
                $owner_id=$current_id;
                $owner=get_user_by('id',$owner_id);
            }
        }

        if(!$owner){
            $admins=get_users([
                'role'=>'administrator',
                'orderby'=>'ID',
                'order'=>'ASC',
                'number'=>1,
                'fields'=>'all',
            ]);
            if($admins){
                $owner=$admins[0];
                $owner_id=(int)$owner->ID;
            }
        }

        if($owner){
            self::clear_egms_caps($owner);
            $owner->add_cap('egms_mobile_access',true);
            $owner->add_cap('egms_owner_access',true);
            $owner->add_cap('egms_admin_access',true);
            update_option(self::OPTION_PRIMARY_OWNER,$owner_id,false);
        }
    }

    private static function clear_egms_caps(WP_User $user){
        foreach(self::$egms_caps as $cap) $user->remove_cap($cap);
    }

    private static function count_owner_users(){
        $count=0;
        foreach(get_users(['fields'=>'all']) as $user){
            if(user_can($user,'egms_owner_access')) $count++;
        }
        return $count;
    }

    public static function menu(){
        add_submenu_page(
            'egms-owner-dashboard',
            'Hak Akses EGMS',
            'Hak Akses',
            'egms_owner_access',
            'egms-access',
            [__CLASS__,'page']
        );
    }

    public static function page(){
        if(!current_user_can('egms_owner_access')) wp_die('Akses owner diperlukan.');
        $users=get_users(['orderby'=>'display_name','order'=>'ASC']);
        $technicians=self::technician_names_from_cases();
        $message=isset($_GET['egms_msg'])?sanitize_text_field(wp_unslash($_GET['egms_msg'])):'';
        ?>
        <div class="wrap egms-access-wrap">
            <h1>Hak Akses EGMS</h1>
            <p class="description">Pisahkan akun Owner, Admin Bengkel, dan Mekanik. Hanya Owner yang memperoleh akses WordPress Administrator dan Dashboard Owner.</p>
            <?php if($message!==''):?><div class="notice notice-success is-dismissible"><p><?php echo esc_html($message);?></p></div><?php endif;?>
            <div class="notice notice-info inline"><p><strong>Aturan akses:</strong> Owner = Dashboard Owner + seluruh operasional + WordPress Administrator. Admin Bengkel = PKB, stok, supplier, pembelian, kasir, dan garansi tanpa akses Owner/Plugin/Pengaturan/Pengguna. Mekanik = pekerjaan yang ditugaskan, laporan, foto, dan pemakaian sparepart.</p></div>
            <table class="widefat striped" style="max-width:1180px;margin-top:16px">
                <thead><tr><th>Pengguna</th><th>Email</th><th>Akses saat ini</th><th style="width:500px">Ubah hak akses &amp; sinkron teknisi</th></tr></thead>
                <tbody>
                <?php foreach($users as $user):
                    $access=self::access_label($user);
                    $is_current=((int)$user->ID===get_current_user_id());
                    $linked_technician=self::linked_technician_name($user->ID);
                    if($linked_technician==='' && user_can($user,'egms_mechanic_access')){
                        $linked_technician=self::suggest_technician_name($user,$technicians);
                    }
                    ?>
                    <tr>
                        <td><strong><?php echo esc_html($user->display_name);?></strong><?php if($is_current):?> <span style="color:#2271b1">(akun Anda)</span><?php endif;?><br><code><?php echo esc_html($user->user_login);?></code></td>
                        <td><?php echo esc_html($user->user_email);?></td>
                        <td><strong><?php echo esc_html($access);?></strong><br><small>Role WP: <?php echo esc_html(implode(', ',$user->roles)?:'-');?></small></td>
                        <td>
                            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php'));?>" style="display:flex;gap:7px;align-items:center;flex-wrap:wrap">
                                <input type="hidden" name="action" value="egms_update_user_access">
                                <input type="hidden" name="user_id" value="<?php echo (int)$user->ID;?>">
                                <?php wp_nonce_field('egms_update_user_access_'.$user->ID);?>
                                <select name="access_level" aria-label="Hak akses <?php echo esc_attr($user->display_name);?>">
                                    <option value="owner" <?php selected(user_can($user,'egms_owner_access'));?>>Owner</option>
                                    <option value="admin" <?php selected(!user_can($user,'egms_owner_access')&&user_can($user,'egms_admin_access'));?>>Admin Bengkel</option>
                                    <option value="mechanic" <?php selected(user_can($user,'egms_mechanic_access'));?>>Mekanik</option>
                                    <option value="none" <?php selected(!user_can($user,'egms_owner_access')&&!user_can($user,'egms_admin_access')&&!user_can($user,'egms_mechanic_access'));?>>Tanpa akses EGMS</option>
                                </select>
                                <select name="technician_name" aria-label="Nama teknisi PKB <?php echo esc_attr($user->display_name);?>" title="Wajib dipilih untuk akun mekanik agar pekerjaan tersinkron">
                                    <option value="">— Nama teknisi pada PKB —</option>
                                    <?php foreach($technicians as $technician):?>
                                        <option value="<?php echo esc_attr($technician);?>" <?php selected($linked_technician,$technician);?>><?php echo esc_html($technician);?></option>
                                    <?php endforeach;?>
                                </select>
                                <button type="submit" class="button button-primary">Simpan</button>
                                <?php if(user_can($user,'egms_mechanic_access')):?><small style="width:100%;color:#646970">Terhubung ke PKB: <strong><?php echo esc_html($linked_technician?:'belum dipilih');?></strong></small><?php endif;?>
                            </form>
                        </td>
                    </tr>
                <?php endforeach;?>
                </tbody>
            </table>
            <p style="max-width:980px;margin-top:16px"><strong>Sinkron mekanik:</strong> pada akun Mekanik, pilih nama teknisi yang selama ini tertulis di PKB, lalu tekan <em>Simpan</em>. Dashboard mekanik akan membaca seluruh PKB dengan nama teknisi tersebut. Hak akses Owner dan Admin Bengkel tetap terpisah.</p>
        </div>
        <?php
    }

    private static function access_label(WP_User $user){
        if(user_can($user,'egms_owner_access')) return 'Owner';
        if(user_can($user,'egms_admin_access')) return 'Admin Bengkel';
        if(user_can($user,'egms_mechanic_access')) return 'Mekanik';
        return 'Tanpa akses EGMS';
    }

    public static function update_user_access(){
        if(!current_user_can('egms_owner_access')) wp_die('Akses owner diperlukan.');
        $user_id=absint($_POST['user_id']??0);
        $level=sanitize_key($_POST['access_level']??'none');
        $technician_name=sanitize_text_field(wp_unslash($_POST['technician_name']??''));
        check_admin_referer('egms_update_user_access_'.$user_id);
        $user=get_user_by('id',$user_id);
        if(!$user) wp_die('Pengguna tidak ditemukan.');

        $was_owner=user_can($user,'egms_owner_access');
        if($was_owner && $level!=='owner' && self::count_owner_users()<=1){
            self::redirect('Minimal harus ada satu akun Owner. Buat Owner lain terlebih dahulu sebelum menurunkan akses ini.');
        }

        self::clear_egms_caps($user);
        switch($level){
            case 'owner':
                $user->set_role('administrator');
                $user->add_cap('egms_mobile_access',true);
                $user->add_cap('egms_owner_access',true);
                $user->add_cap('egms_admin_access',true);
                delete_user_meta($user_id,self::USER_META_TECHNICIAN);
                update_option(self::OPTION_PRIMARY_OWNER,$user_id,false);
                $message=$user->display_name.' sekarang menjadi Owner.';
                break;
            case 'admin':
                $user->set_role('egms_admin');
                $user->add_cap('egms_mobile_access',true);
                $user->add_cap('egms_admin_access',true);
                delete_user_meta($user_id,self::USER_META_TECHNICIAN);
                $message=$user->display_name.' sekarang menjadi Admin Bengkel tanpa akses Administrator/Owner.';
                break;
            case 'mechanic':
                $user->set_role('egms_mechanic');
                $user->add_cap('egms_mobile_access',true);
                $user->add_cap('egms_mechanic_access',true);
                if($technician_name===''){
                    $technician_name=self::suggest_technician_name($user,self::technician_names_from_cases());
                }
                if($technician_name!=='') update_user_meta($user_id,self::USER_META_TECHNICIAN,$technician_name);
                else delete_user_meta($user_id,self::USER_META_TECHNICIAN);
                $message=$user->display_name.' sekarang menjadi Mekanik'.($technician_name!==''?' dan tersinkron ke teknisi '.$technician_name:'; pilih nama teknisi PKB agar jumlah pekerjaan muncul').'.';
                break;
            default:
                $user->set_role('subscriber');
                delete_user_meta($user_id,self::USER_META_TECHNICIAN);
                $message='Akses EGMS '.$user->display_name.' dinonaktifkan.';
                break;
        }
        self::redirect($message);
    }

    private static function redirect($message){
        wp_safe_redirect(admin_url('admin.php?page=egms-access&egms_msg='.rawurlencode($message)));
        exit;
    }

    public static function access_notice(){
        if(!current_user_can('egms_owner_access')) return;
        if(!isset($_GET['page']) || $_GET['page']==='egms-access') return;
        $other_admins=0;
        foreach(get_users(['role'=>'administrator','fields'=>'all']) as $user){
            if((int)$user->ID===get_current_user_id()) continue;
            if(!user_can($user,'egms_owner_access')) $other_admins++;
        }
        if($other_admins<1) return;
        $url=admin_url('admin.php?page=egms-access');
        echo '<div class="notice notice-warning"><p><strong>EGMS:</strong> Ada '.(int)$other_admins.' akun WordPress Administrator lain. Untuk memisahkan akun admin bengkel dari hak Owner/Administrator, buka <a href="'.esc_url($url).'">Hak Akses EGMS</a> dan ubah menjadi <strong>Admin Bengkel</strong>.</p></div>';
    }
}
