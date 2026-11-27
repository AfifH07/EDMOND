<?php
if (!defined('ABSPATH')) exit;

class EGMS_Unified_Mobile {
    private static $statuses = [
        'data_belum_lengkap'=>'Registrasi','menunggu_pemeriksaan'=>'Pemeriksaan','sedang_diagnosis'=>'Diagnosis',
        'menunggu_approval'=>'Menunggu Approval','estimasi_biaya'=>'Estimasi Biaya','sedang_repair'=>'Repair','sedang_testing'=>'Testing',
        'qc'=>'QC','selesai'=>'Selesai','tidak_dapat_direpair'=>'Tidak Dapat Direpair','diserahkan'=>'Diserahkan'
    ];

    public static function init(){
        // Role disinkronkan saat aktivasi / migrasi versi saja. Memanggilnya di
        // setiap request menulis wp_user_roles berulang kali dan memperlambat situs.
        add_shortcode('egms_mobile_app',[__CLASS__,'shortcode']);
        add_action('wp_enqueue_scripts',[__CLASS__,'assets']);
        add_action('admin_post_egms_mobile_progress',[__CLASS__,'save_progress']);
        add_action('admin_post_egms_mobile_create_pkb',[__CLASS__,'create_pkb']);
        add_action('admin_post_egms_mobile_update_case',[__CLASS__,'update_case_info']);
        add_action('admin_post_egms_mobile_photo',[__CLASS__,'upload_photo']);
        add_action('admin_post_egms_mobile_update_photo',[__CLASS__,'update_photo']);
        add_action('admin_post_egms_mobile_delete_photos',[__CLASS__,'delete_photos']);
        add_action('admin_post_egms_mobile_delete_case',[__CLASS__,'delete_case']);
        add_action('admin_post_egms_mobile_logout',[__CLASS__,'logout']);
        add_action('init',[__CLASS__,'manifest_routes']);
        add_filter('query_vars',function($vars){$vars[]='egms_mobile_manifest';$vars[]='egms_mobile_sw';return $vars;});
        add_action('template_redirect',[__CLASS__,'serve_pwa_files']);
        add_action('wp_head',[__CLASS__,'pwa_head']);
    }

    public static function activate(){
        self::ensure_roles();
        if(!get_page_by_path('egms-mobile')){
            wp_insert_post(['post_title'=>'EGMS Mobile','post_name'=>'egms-mobile','post_status'=>'publish','post_type'=>'page','post_content'=>'[egms_mobile_app]']);
        }
        flush_rewrite_rules();
    }

    public static function ensure_roles(){
        static $done=false;if($done)return;$done=true;
        if(class_exists('EGMS_Access')) EGMS_Access::ensure_roles();
    }

    public static function assets(){
        if(!is_page('egms-mobile'))return;
        wp_enqueue_style('egms-mobile',EGMS_URL.'assets/mobile.css',[],EGMS_VERSION);
        wp_enqueue_script('egms-mobile',EGMS_URL.'assets/mobile.js',[],EGMS_VERSION,true);
        if (current_user_can('egms_admin_access') && class_exists('EGMS_Customers')) EGMS_Customers::enqueue();
        if (current_user_can('egms_admin_access') && class_exists('EGMS_Estimate_Approval')) {
            wp_enqueue_style('egms-estimate-live', EGMS_URL.'assets/estimate-live.css', ['egms-mobile'], EGMS_VERSION);
            wp_enqueue_script('egms-estimate-live', EGMS_URL.'assets/estimate-live.js', [], EGMS_VERSION, true);
        }
        if (current_user_can('egms_owner_access')) {
            wp_enqueue_style('egms-owner-compact', EGMS_URL.'assets/owner-compact.css', ['egms-mobile'], EGMS_VERSION);
            wp_enqueue_script('egms-owner-compact', EGMS_URL.'assets/owner-compact.js', ['egms-mobile'], EGMS_VERSION, true);
        }
    }

    private static function tables(){
        global $wpdb;return [
            'customers'=>$wpdb->prefix.'egms_customers','vehicles'=>$wpdb->prefix.'egms_vehicles',
            'cases'=>$wpdb->prefix.'egms_cases','logs'=>$wpdb->prefix.'egms_case_logs','media'=>$wpdb->prefix.'egms_case_media',
            'checks'=>$wpdb->prefix.'egms_case_checks','items'=>$wpdb->prefix.'egms_case_items',
            'parts'=>$wpdb->prefix.'egms_parts','stock_movements'=>$wpdb->prefix.'egms_stock_movements',
            'qr_tokens'=>$wpdb->prefix.'egms_case_qr_tokens',
            'returns'=>$wpdb->prefix.'egms_warranty_returns'
        ];
    }
    private static function is_owner(){return current_user_can('egms_owner_access');}
    private static function is_admin(){return current_user_can('egms_admin_access');}
    private static function is_mechanic(){return current_user_can('egms_mechanic_access');}
    private static function allowed(){return current_user_can('egms_mobile_access')||self::is_owner()||self::is_admin()||self::is_mechanic();}
    private static function mobile_url($args=[]){return add_query_arg($args,home_url('/egms-mobile/'));}
    private static function role_label(){if(self::is_owner())return 'Owner';if(self::is_admin())return 'Admin';return 'Mekanik';}

    private static function linked_technician_name(){
        $user=wp_get_current_user();
        if(!$user || !$user->ID) return '';
        if(class_exists('EGMS_Access') && method_exists('EGMS_Access','linked_technician_name')){
            return trim((string)EGMS_Access::linked_technician_name($user->ID));
        }
        return trim((string)get_user_meta($user->ID,'egms_technician_name',true));
    }

    /**
     * Nama yang boleh dibaca akun mekanik. Bila Owner sudah memilih nama
     * teknisi PKB, hanya nama itu yang dipakai. Alias akun hanya menjadi
     * fallback untuk instalasi lama.
     */
    private static function mechanic_names(){
        $user=wp_get_current_user();
        if(!$user || !$user->ID) return [];
        $linked=self::linked_technician_name();
        if($linked!=='') return [$linked];
        $aliases=[
            trim((string)$user->display_name),
            trim((string)$user->user_login),
            trim((string)get_user_meta($user->ID,'nickname',true)),
            trim((string)get_user_meta($user->ID,'first_name',true).' '.(string)get_user_meta($user->ID,'last_name',true)),
        ];
        $out=[];
        foreach($aliases as $alias){
            if($alias==='') continue;
            $exists=false;
            foreach($out as $saved){if(strcasecmp($saved,$alias)===0){$exists=true;break;}}
            if(!$exists) $out[]=$alias;
        }
        return $out;
    }

    private static function mechanic_label(){
        $linked=self::linked_technician_name();
        return $linked!==''?$linked:wp_get_current_user()->display_name;
    }

    private static function mechanic_scope_sql($column,&$args){
        $names=self::mechanic_names();
        if(!$names) return '1=0';
        $holders=implode(',',array_fill(0,count($names),'%s'));
        foreach($names as $name) $args[]=strtolower(trim((string)$name));
        return "LOWER(TRIM({$column})) IN ({$holders})";
    }

    private static function technician_matches($technician){
        $value=trim((string)$technician);
        if($value==='') return false;
        foreach(self::mechanic_names() as $name){
            if(strcasecmp($value,trim((string)$name))===0) return true;
        }
        return false;
    }

    private static function icon($name){
        $paths=[
            'clipboard'=>'<rect x="6" y="5" width="12" height="15" rx="2"></rect><path d="M9 5.5V4h6v1.5M9 10h6M9 14h6"></path>',
            'tools'=>'<path d="M14.7 6.3a4 4 0 0 0-5-5l2.1 2.1-2.8 2.8-2.1-2.1a4 4 0 0 0 5 5L19 16.2a2 2 0 1 1-2.8 2.8L9.1 11.9"></path>',
            'test'=>'<path d="M9 3h6M10 3v5l-4 8a3 3 0 0 0 2.7 4h6.6A3 3 0 0 0 18 16l-4-8V3M8.5 14h7"></path>',
            'check'=>'<circle cx="12" cy="12" r="9"></circle><path d="m8 12 2.5 2.5L16 9"></path>',
            'inbox'=>'<path d="M4 5h16v14H4zM4 14h4l2 3h4l2-3h4"></path>',
            'clock'=>'<circle cx="12" cy="12" r="9"></circle><path d="M12 7v5l3 2"></path>',
            'warning'=>'<path d="M12 3 2.8 20h18.4L12 3zM12 9v4M12 17h.01"></path>',
            'plus'=>'<circle cx="12" cy="12" r="9"></circle><path d="M12 8v8M8 12h8"></path>',
            'car'=>'<path d="m5 16-1 2v2h2v-2h12v2h2v-2l-1-2-2-7H7l-2 7zM6 16h12M8 12h8"></path><circle cx="7.5" cy="16.5" r=".8"></circle><circle cx="16.5" cy="16.5" r=".8"></circle>',
            'box'=>'<path d="m4 7 8-4 8 4-8 4-8-4zM4 7v10l8 4 8-4V7M12 11v10"></path>',
            'receipt'=>'<path d="M6 3h12v18l-2-1.5L14 21l-2-1.5L10 21l-2-1.5L6 21V3zM9 8h6M9 12h6M9 16h4"></path>',
            'card'=>'<rect x="3" y="5" width="18" height="14" rx="2"></rect><path d="M3 10h18M7 15h4"></path>',
            'shield'=>'<path d="M12 3 5 6v5c0 4.5 2.8 8 7 10 4.2-2 7-5.5 7-10V6l-7-3zM9 12l2 2 4-4"></path>',
            'cart'=>'<circle cx="9" cy="20" r="1"></circle><circle cx="19" cy="20" r="1"></circle><path d="M2 3h3l2.5 12h12l2-9H6"></path>',
            'user'=>'<circle cx="12" cy="8" r="4"></circle><path d="M4.5 21v-2a7.5 7.5 0 0 1 15 0v2"></path>',
            'users'=>'<circle cx="9" cy="8" r="3"></circle><path d="M2 20v-2a7 7 0 0 1 14 0v2M17 5a3 3 0 0 1 0 6M19 14a5 5 0 0 1 3 5v1"></path>',
            'truck'=>'<path d="M2 6h12v12H2zM14 10h4l4 4v4h-8"></path><circle cx="6" cy="19" r="2"></circle><circle cx="18" cy="19" r="2"></circle>',
            'download'=>'<path d="M12 3v13m-5-5 5 5 5-5M4 20h16"></path>',
            'history'=>'<path d="M3 11a9 9 0 1 1 3 7M3 5v6h6"></path><path d="M12 7v5l3 2"></path>',
            'chart'=>'<path d="M3 20h18M5 20v-7h4v7m2 0V5h4v15m2 0v-10h4v10"></path>',
            'settings'=>'<circle cx="12" cy="12" r="3"></circle><path d="M10 2h4l.7 2.3 2.1.9 2.1-1.1 2.8 2.8-1.1 2.1.9 2.1L24 12l-2.5.9-.9 2.1 1.1 2.1-2.8 2.8-2.1-1.1-2.1.9L14 22h-4l-.7-2.3-2.1-.9-2.1 1.1-2.8-2.8 1.1-2.1-.9-2.1L0 12l2.5-.9.9-2.1-1.1-2.1 2.8-2.8 2.1 1.1 2.1-.9z" transform="translate(1 0) scale(.92 1)"></path>',
            'home'=>'<path d="m3 10 9-7 9 7v11h-6v-7H9v7H3z"></path>',
            'grid'=>'<rect x="3" y="3" width="7" height="7" rx="1"></rect><rect x="14" y="3" width="7" height="7" rx="1"></rect><rect x="3" y="14" width="7" height="7" rx="1"></rect><rect x="14" y="14" width="7" height="7" rx="1"></rect>',
        ];
        $body=$paths[$name]??$paths['clipboard'];
        return '<svg class="egmsm-svg-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">'.$body.'</svg>';
    }

    private static function can_access_case($case_id){
        if(self::is_admin())return true;
        if(!self::is_mechanic())return false;
        global $wpdb;$t=self::tables();
        $technician=(string)$wpdb->get_var($wpdb->prepare("SELECT technician FROM {$t['cases']} WHERE id=%d",absint($case_id)));
        return self::technician_matches($technician);
    }
    private static function notice(){if(empty($_GET['egms_msg']))return;echo '<div class="egmsm-notice">'.esc_html(wp_unslash($_GET['egms_msg'])).'</div>';}

    public static function shortcode(){
        if(!is_user_logged_in())return self::login_screen();
        if(!self::allowed())return '<div class="egmsm-shell"><div class="egmsm-card"><h2>Akses belum aktif</h2><p>Akun ini belum diberi peran EGMS Owner, EGMS Admin, atau EGMS Mekanik.</p></div></div>';
        $case_id=absint($_GET['case_id']??0);
        ob_start();
        $screen=sanitize_key($_GET['screen']??'');
        $is_owner=self::is_owner();
        $owner_home=$is_owner && !$case_id && ($screen==='' || $screen==='owner');
        // Owner UI v3: one consistent visual shell for every in-app screen.
        // The underlying forms, AJAX actions, reports and permission checks stay unchanged.
        $owner_classes=$is_owner?' egmsm-owner-unified'.($owner_home?' egmsm-owner-home':' egmsm-owner-subpage'):'';
        echo '<div class="egmsm-app'.$owner_classes.'">';
        self::topbar(); self::notice();
        if (self::is_admin() && class_exists('EGMS_Estimate_Approval')) EGMS_Estimate_Approval::staff_notifications($case_id);
        if($is_owner && !$owner_home)self::owner_subpage_context($screen,$case_id);
        if($case_id)self::case_detail($case_id);else self::dashboard();
        if($is_owner && !$owner_home)self::owner_subpage_bottom_nav($screen,$case_id);
        echo '</div>';
        return ob_get_clean();
    }

    private static function login_screen(){
        $redirect=home_url('/egms-mobile/');
        ob_start(); ?>
        <div class="egmsm-login"><div class="egmsm-login-card"><div class="egmsm-logo"><img src="<?php echo esc_url(EGMS_URL . "assets/edmond-logo.png"); ?>" alt="Logo Edmond Auto Garage" width="38" height="38"></div><h1>EGMS Mobile</h1><p>Edmond Auto Garage</p>
        <?php wp_login_form(['redirect'=>$redirect,'remember'=>true,'label_username'=>'Nama pengguna','label_password'=>'Kata sandi','label_remember'=>'Tetap masuk','label_log_in'=>'Masuk']); ?>
        </div></div><?php return ob_get_clean();
    }

    private static function topbar(){
        $u=wp_get_current_user();
        $screen=sanitize_key($_GET['screen']??'');
        $owner_home=self::is_owner() && !absint($_GET['case_id']??0) && ($screen==='' || $screen==='owner');
        ?>
        <header class="egmsm-topbar"><a href="<?php echo esc_url(self::mobile_url());?>" class="egmsm-brand"><span class="egmsm-logo"><img src="<?php echo esc_url(EGMS_URL . "assets/edmond-logo.png"); ?>" alt="Logo Edmond Auto Garage" width="38" height="38"></span><b><?php if(self::is_owner()):?>EGMS Owner<em class="egmsm-brand-subtitle">Edmond Garage Management System</em><?php else:?>EGMS <em style="font-size:11px;font-style:normal;opacity:.65">v<?php echo esc_html(EGMS_VERSION);?></em><?php endif;?></b></a><div class="egmsm-userbox"><span class="egmsm-role"><?php echo esc_html(self::role_label());?></span><small><?php echo esc_html($u->display_name);?></small>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php'));?>"><input type="hidden" name="action" value="egms_mobile_logout"><?php wp_nonce_field('egms_mobile_logout');?><button type="submit">Keluar</button></form></div></header>
    <?php }

    /**
     * Compact, reusable heading for all internal Owner screens. Do not replace
     * screen renderers: cashier, PKB, inventory, purchasing and warranty keep
     * exactly their existing routes and authorization logic.
     */
    private static function owner_subpage_context($screen,$case_id){
        $key=$case_id?'case-detail':$screen;
        $cfg=['PKB','tools','blue','Pantau pekerjaan dan progres bengkel.'];
        if($key==='new')$cfg=['PKB Baru','plus','blue','Input pekerjaan dan identitas kendaraan.'];
        elseif($key==='case-detail')$cfg=['Detail PKB','tools','blue','Data pekerjaan, foto dan status unit.'];
        elseif(strpos($key,'cashier')===0)$cfg=['Kasir','cart','green','Nota, pembayaran dan piutang.'];
        elseif(strpos($key,'inventory')===0)$cfg=['Stok Sparepart','box','orange','Persediaan dan pergerakan barang.'];
        elseif(strpos($key,'purchase')===0)$cfg=['Pembelian','receipt','amber','Pembelian dan tagihan supplier.'];
        elseif(strpos($key,'supplier')===0)$cfg=['Supplier','truck','brown','Kontak dan data supplier.'];
        elseif(strpos($key,'returns')===0)$cfg=['Garansi','shield','slate','Monitoring klaim dan kendaraan kembali.'];
        elseif($key==='owner-report')$cfg=['Laporan','chart','purple','Analisis keuangan dan operasional.'];
        elseif($key==='hr')$cfg=['EGMS HR','users','violet','Absensi, payroll, dan manajemen karyawan.'];
        $name=$cfg[0];$icon=$cfg[1];$color=$cfg[2];$description=$cfg[3];
        ?>
        <div class="egmsm-module-context" aria-label="Lokasi menu">
            <a class="egmsm-module-back" href="<?php echo esc_url(self::mobile_url(['screen'=>'owner']));?>" aria-label="Kembali ke beranda"><?php echo self::icon('home');?></a>
            <span class="egmsm-owner-menu-icon is-<?php echo esc_attr($color);?>" aria-hidden="true"><?php echo self::icon($icon);?></span>
            <div class="egmsm-module-title"><small>EGMS OWNER / <?php echo esc_html($name);?></small><strong><?php echo esc_html($name);?></strong><span><?php echo esc_html($description);?></span></div>
        </div>
        <?php
    }

    /** Global navigation for Owner subpages, matching the approved Owner home. */
    private static function owner_subpage_bottom_nav($screen,$case_id){
        $key=$case_id?'jobs':$screen;
        $active='menu';
        if($key==='jobs'||$key==='new')$active='jobs';
        elseif(strpos($key,'cashier')===0)$active='cashier';
        elseif($key==='owner-report')$active='report';
        $links=[
            ['key'=>'owner','label'=>'Beranda','icon'=>'home','href'=>self::mobile_url(['screen'=>'owner'])],
            ['key'=>'jobs','label'=>'PKB','icon'=>'tools','href'=>self::mobile_url(['screen'=>'jobs','view'=>'active'])],
            ['key'=>'cashier','label'=>'Kasir','icon'=>'cart','href'=>self::mobile_url(['screen'=>'cashier'])],
            ['key'=>'report','label'=>'Laporan','icon'=>'chart','href'=>self::mobile_url(['screen'=>'owner-report'])],
            ['key'=>'menu','label'=>'Menu','icon'=>'grid','href'=>self::mobile_url(['screen'=>'owner','show_menu'=>1]).'#egms-owner-menu'],
        ];
        echo '<nav class="egmsm-owner-bottom-nav" aria-label="Navigasi cepat owner">';
        foreach($links as $link){
            $selected=$link['key']===$active;
            echo '<a href="'.esc_url($link['href']).'"'.($selected?' class="is-active" aria-current="page"':'').'>'.self::icon($link['icon']).'<span>'.esc_html($link['label']).'</span></a>';
        }
        echo '</nav>';
    }

    private static function dashboard(){
        $screen=sanitize_key($_GET['screen']??'');
        if($screen==='hr' && class_exists('EGMS_HR')){EGMS_HR::render();return;}
        if(strpos($screen,'inventory')===0 && class_exists('EGMS_Inventory')){EGMS_Inventory::mobile($screen?:'inventory');return;}
        if((strpos($screen,'supplier')===0 || strpos($screen,'purchase')===0) && class_exists('EGMS_Purchasing')){EGMS_Purchasing::mobile($screen?:'purchases');return;}
        if(strpos($screen,'cashier')===0 && class_exists('EGMS_Cashier')){EGMS_Cashier::mobile($screen?:'cashier');return;}
        if(strpos($screen,'returns')===0 && class_exists('EGMS_Warranty_Returns')){EGMS_Warranty_Returns::mobile($screen?:'returns');return;}
        if(self::is_owner() && $screen==='owner-report' && class_exists('EGMS_Owner')){EGMS_Owner::mobile_reports();return;}
        if(self::is_owner() && ($screen===''||$screen==='owner')){self::owner_dashboard();return;}
        // Owner berhak meninjau semua PKB, sekalipun akun khusus Owner tidak memiliki role Admin.
        if(self::is_owner() && $screen==='jobs'){self::operations_dashboard(true);return;}
        if(self::is_admin()){
            if($screen==='new'){self::pkb_form();return;}
            self::operations_dashboard(true);return;
        }
        self::operations_dashboard(false);
    }

    private static function owner_dashboard(){
        $period=EGMS_Owner::normalize_period($_GET['period']??'all');
        $q=isset($_GET['q'])?sanitize_text_field(wp_unslash($_GET['q'])):'';
        $d=EGMS_Owner::analytics($period);$s=$d['summary'];
        $report=EGMS_Owner::report_data($period);
        $cashier_summary=EGMS_Cashier::financial_summary($period);
        // Pekerjaan aktif = status belum terminal, sama dengan filter PKB > Aktif.
        // Sengaja tidak memakai periode nota: ini adalah backlog terkini dari SELURUH PKB.
        global $wpdb;
        $active_cases_table=$wpdb->prefix.'egms_cases';
        $active_jobs=(int)$wpdb->get_var(
            "SELECT COUNT(*) FROM {$active_cases_table} WHERE status NOT IN ('selesai','diserahkan','tidak_dapat_direpair')"
        );
        $search_results=$q!==''?EGMS_Owner::search_cases($q,$period,50):[];
        $inv=$report['invoice'];$income=$report['income'];$out=$report['outstanding'];$debt=$report['supplier_debt'];$stock=$report['stock'];$cases=$report['case_summary'];
        $max_workshop=1;foreach($d['top_workshops'] as $row)$max_workshop=max($max_workshop,(int)$row->total_cases);
        $workshop_cases=(int)($d['customer_split']->workshop_cases??0);$personal_cases=(int)($d['customer_split']->personal_cases??0);$split_total=max(1,$workshop_cases+$personal_cases);
        $completion_rate=(int)($s->total??0)>0?round(((int)($s->done??0)/(int)$s->total)*100):0;
        ?>
        <main class="egmsm-main egmsm-owner-dashboard egmsm-owner-executive egmsm-owner-dashboard-v2">
            <?php
            $hour=(int)wp_date('G');
            $greeting=$hour<11?'pagi':($hour<15?'siang':($hour<18?'sore':'malam'));
            $menu_items=[
                ['label'=>'Kasir', 'icon'=>'cart', 'color'=>'green', 'href'=>self::mobile_url(['screen'=>'cashier'])],
                ['label'=>'Work Order', 'icon'=>'tools', 'color'=>'blue', 'href'=>self::mobile_url(['screen'=>'jobs','view'=>'active'])],
                ['label'=>'Stok', 'icon'=>'box', 'color'=>'orange', 'href'=>self::mobile_url(['screen'=>'inventory'])],
                ['label'=>'Pelanggan', 'icon'=>'user', 'color'=>'pink', 'href'=>admin_url('admin.php?page=egms-customers'), 'hint'=>'Panel admin'],
                ['label'=>'Kendaraan', 'icon'=>'car', 'color'=>'cyan', 'href'=>admin_url('admin.php?page=egms-vehicles'), 'hint'=>'Panel admin'],
                ['label'=>'Akun Tim', 'icon'=>'users', 'color'=>'violet', 'href'=>admin_url('admin.php?page=egms-access'), 'hint'=>'Hak akses'],
                ['label'=>'Supplier', 'icon'=>'truck', 'color'=>'brown', 'href'=>self::mobile_url(['screen'=>'suppliers'])],
                ['label'=>'Pembelian', 'icon'=>'receipt', 'color'=>'amber', 'href'=>self::mobile_url(['screen'=>'purchases'])],
                ['label'=>'Garansi', 'icon'=>'shield', 'color'=>'slate', 'href'=>self::mobile_url(['screen'=>'returns'])],
                ['label'=>'Arus Kas', 'icon'=>'download', 'color'=>'red', 'href'=>self::mobile_url(['screen'=>'owner-report','report_period'=>$period]).'#egms-report-trend', 'hint'=>'Kas & supplier'],
                ['label'=>'Riwayat PKB', 'icon'=>'history', 'color'=>'teal', 'href'=>self::mobile_url(['screen'=>'jobs','view'=>'done'])],
                ['label'=>'Laporan', 'icon'=>'chart', 'color'=>'purple', 'href'=>self::mobile_url(['screen'=>'owner-report','report_period'=>$period])],
                ['label'=>'EGMS HR', 'icon'=>'users', 'color'=>'violet', 'href'=>self::mobile_url(['screen'=>'hr']), 'hint'=>'Manajemen karyawan'],
                ['label'=>'Pengaturan', 'icon'=>'settings', 'color'=>'gray', 'href'=>admin_url('admin.php?page=egms-access'), 'hint'=>'Akses EGMS'],
            ];
            $open_more=isset($_GET['show_menu']) && sanitize_key($_GET['show_menu'])==='1';
            $quick_menu_labels=['Kasir','Work Order','Stok','Laporan','Pembelian'];
            $quick_menu_items=array_values(array_filter($menu_items,static function($item)use($quick_menu_labels){return in_array($item['label'],$quick_menu_labels,true);}));
            $extra_menu_items=array_values(array_filter($menu_items,static function($item)use($quick_menu_labels){return !in_array($item['label'],$quick_menu_labels,true);}));
            // Use menu order matching the approved mockup, independent of the full menu list.
            usort($quick_menu_items,static function($a,$b)use($quick_menu_labels){return array_search($a['label'],$quick_menu_labels,true)<=>array_search($b['label'],$quick_menu_labels,true);});
            ?>
            <section class="egmsm-owner-welcome" aria-label="Dasbor pemilik">
                <p>Selamat datang, Owner 👑</p>
                <div class="egmsm-owner-welcome-title"><h1>Dashboard Owner</h1><time datetime="<?php echo esc_attr(wp_date('Y-m-d'));?>"><?php echo esc_html(wp_date('d M Y'));?></time></div>
            </section>

            <section class="egmsm-owner-finances" aria-labelledby="egms-owner-finance-heading">
                <div class="egmsm-owner-finance-hero">
                    <div class="egmsm-owner-finance-eyebrow">👑 OWNER CONTROL CENTER</div>
                    <div class="egmsm-owner-finance-head"><h2 id="egms-owner-finance-heading">Ringkasan Bisnis</h2>
                        <form method="get" action="<?php echo esc_url(home_url('/egms-mobile/'));?>"><input type="hidden" name="screen" value="owner"><?php if($q!==''):?><input type="hidden" name="q" value="<?php echo esc_attr($q);?>"><?php endif;?><label class="screen-reader-text" for="egms-owner-period">Periode ringkasan</label><select id="egms-owner-period" name="period" onchange="this.form.submit()"><option value="all" <?php selected($period,'all');?>>Semua periode</option><option value="30" <?php selected($period,'30');?>>30 hari</option><option value="90" <?php selected($period,'90');?>>90 hari</option><option value="365" <?php selected($period,'365');?>>1 tahun</option></select></form>
                    </div>
                    <p><?php echo $period==='all'?'Keuangan seluruh periode; PKB aktif saat ini.':'Keuangan sesuai periode terpilih; PKB aktif saat ini.';?></p>
                </div>
                <div class="egmsm-owner-finance-grid egmsm-owner-finance-quick" aria-label="Empat indikator utama - ketuk untuk rincian">
                    <a class="egms-v5-finance-link is-positive" href="<?php echo esc_url(self::mobile_url(['screen'=>'cashier','view'=>'payments','period'=>$period]));?>"><span class="egmsm-kpi-icon is-positive"><?php echo self::icon('card');?></span><small>Pembayaran Masuk</small><strong><?php echo esc_html(EGMS_Owner::money_public($cashier_summary->paid));?></strong><span><?php echo (int)$cashier_summary->paid_invoice_count;?> dari <?php echo (int)$cashier_summary->total;?> nota dibayar · Lihat rincian →</span></a>
                    <a class="egms-v5-finance-link is-primary" href="<?php echo esc_url(self::mobile_url(['screen'=>'cashier','filter'=>'all','period'=>$period]));?>"><span class="egmsm-kpi-icon is-primary"><?php echo self::icon('chart');?></span><small>Total Tagihan</small><strong><?php echo esc_html(EGMS_Owner::money_public($cashier_summary->billed));?></strong><span><?php echo (int)$cashier_summary->total;?> nota · Lihat kasir →</span></a>
                    <a class="egms-v5-finance-link is-warning" href="<?php echo esc_url(self::mobile_url(['screen'=>'cashier','filter'=>'owing','period'=>$period]));?>"><span class="egmsm-kpi-icon is-warning"><?php echo self::icon('card');?></span><small>Tagihan Customer</small><strong><?php echo esc_html(EGMS_Owner::money_public($cashier_summary->outstanding));?></strong><span><?php echo (int)$cashier_summary->overdue_count;?> lewat tempo · Nota periode →</span></a>
                    <a class="egms-v5-finance-link is-profit" href="<?php echo esc_url(self::mobile_url(['screen'=>'jobs','view'=>'active']));?>"><span class="egmsm-kpi-icon is-profit"><?php echo self::icon('tools');?></span><small>Pekerjaan Aktif</small><strong><?php echo (int)$active_jobs;?> PKB</strong><span>Belum selesai · Semua periode · Lihat PKB →</span></a>
                </div>
                <?php if($cashier_summary->overpaid>0):?><p class="egms-v52-warning">⚠️ Ada kelebihan pembayaran pada nota terpilih sebesar <?php echo esc_html(EGMS_Owner::money_public($cashier_summary->overpaid));?>. Total tagihan mungkin tidak sama dengan pembayaran + sisa; cek nota lebih bayar.</p><?php endif;?>
                <details class="egms-v5-finance-help"><summary>ℹ️ Cara hitung ringkasan</summary><p>Semua kartu Kasir memakai nota yang diterbitkan pada periode terpilih. “Pembayaran Masuk” berarti jumlah yang sudah dibayarkan atas nota tersebut hingga sekarang, termasuk DP; bukan kas masuk berdasarkan tanggal transaksi. Satu nota bisa dibayar berkali-kali, sehingga jumlah pembayaran tidak harus sama dengan jumlah nota. Untuk arus kas berdasarkan tanggal bayar gunakan Laporan → Arus Kas. “Pekerjaan Aktif” adalah seluruh PKB yang statusnya belum selesai, diserahkan, atau tidak dapat direpair; angka ini selalu dari semua periode, tidak mengikuti filter tanggal nota. Rincian laba kotor dan pemeriksaan modal tetap tersedia di Laporan.</p></details>
            </section>

            <section class="egmsm-owner-menu-wrap" id="egms-owner-menu" aria-labelledby="egms-owner-menu-title">
                <h2 class="egmsm-owner-menu-heading" id="egms-owner-menu-title">Menu Utama</h2>
                <nav class="egmsm-owner-quick-grid" aria-label="Menu cepat owner">
                    <?php foreach($quick_menu_items as $item):?>
                        <a class="egmsm-owner-quick-item" href="<?php echo esc_url($item['href']);?>"><span class="egmsm-owner-menu-icon is-<?php echo esc_attr($item['color']);?>"><?php echo self::icon($item['icon']);?></span><span class="egmsm-owner-menu-label"><?php echo esc_html($item['label']==='Work Order'?'PKB':$item['label']);?></span></a>
                    <?php endforeach;?>
                    <button class="egmsm-owner-quick-item egmsm-owner-menu-trigger" type="button" data-egms-owner-menu-toggle aria-expanded="<?php echo $open_more?'true':'false';?>" aria-controls="egms-owner-extra"><span class="egmsm-owner-menu-icon is-gray"><?php echo self::icon('grid');?></span><span class="egmsm-owner-menu-label">Menu Lainnya</span></button>
                </nav>
                <nav class="egmsm-owner-menu-grid egmsm-owner-extra" id="egms-owner-extra" <?php if(!$open_more)echo 'hidden';?> aria-label="Menu lainnya owner">
                    <?php foreach($extra_menu_items as $item):?>
                        <?php if($item['href']!==''):?>
                            <a class="egmsm-owner-menu-item" href="<?php echo esc_url($item['href']);?>"<?php if(!empty($item['hint'])):?> title="<?php echo esc_attr($item['hint']);?>"<?php endif;?>><span class="egmsm-owner-menu-icon is-<?php echo esc_attr($item['color']);?>"><?php echo self::icon($item['icon']);?></span><span class="egmsm-owner-menu-label"><?php echo esc_html($item['label']);?></span><?php if(!empty($item['hint'])):?><small><?php echo esc_html($item['hint']);?></small><?php endif;?></a>
                        <?php else:?>
                            <span class="egmsm-owner-menu-item is-unavailable" aria-label="<?php echo esc_attr($item['label'].' belum terhubung');?>"><span class="egmsm-owner-menu-icon is-<?php echo esc_attr($item['color']);?>"><?php echo self::icon($item['icon']);?></span><span class="egmsm-owner-menu-label"><?php echo esc_html($item['label']);?></span><small>Belum terhubung</small></span>
                        <?php endif;?>
                    <?php endforeach;?>
                    <p class="egmsm-owner-menu-info">Absensi, Payroll, dan pengelolaan karyawan kini dikelompokkan di EGMS HR. Sambungan data EOMS lama perlu disiapkan secara terpisah.</p>
                </nav>
            </section>

            <details class="egmsm-owner-finance-more">
                <summary>Lihat rincian keuangan lainnya <span>Utang Supplier &amp; Selisih Kas</span></summary>
                <div class="egmsm-owner-finance-grid egmsm-owner-finance-extra-grid">
                    <article class="is-danger"><small>Utang Supplier</small><strong><?php echo esc_html(EGMS_Owner::money_public($debt->debt??0));?></strong><span><?php echo (int)($debt->overdue_count??0);?> lewat tempo</span></article>
                    <article class="is-neutral"><small>Selisih Kas*</small><strong><?php echo esc_html(EGMS_Owner::money_public($report['cash_difference']));?></strong><span>Masuk - supplier</span></article>
                </div>
                <p class="egmsm-owner-note">*Selisih kas belum menghitung gaji, sewa, listrik, pajak, dan biaya operasional lain. Laba kotor bukan laba bersih.</p>
            </details>

            <details class="egmsm-owner-insights" <?php if($q!=='')echo 'open';?>>
                <summary>Aktivitas &amp; Analisis <small><?php echo (int)($s->active??0);?> PKB aktif · <?php echo (int)($stock->low_stock??0);?> stok menipis</small></summary>
                <div class="egmsm-owner-insights-body">
            <section class="egmsm-card egmsm-owner-attention-card"><div class="egmsm-owner-card-head"><div><h2>⚠️ Perlu Perhatian</h2><p>Prioritas yang perlu diperiksa.</p></div></div><div class="egmsm-owner-attention-list"><a href="<?php echo esc_url(self::mobile_url(['screen'=>'jobs']));?>"><span>PKB aktif</span><b><?php echo (int)($s->active??0);?></b></a><a href="<?php echo esc_url(self::mobile_url(['screen'=>'cashier']));?>"><span>Piutang lewat tempo</span><b><?php echo esc_html(EGMS_Owner::money_public($out->overdue_receivable??0));?></b></a><a href="<?php echo esc_url(self::mobile_url(['screen'=>'purchases']));?>"><span>Utang lewat tempo</span><b><?php echo esc_html(EGMS_Owner::money_public($debt->overdue_debt??0));?></b></a><a href="<?php echo esc_url(self::mobile_url(['screen'=>'inventory']));?>"><span>Stok menipis</span><b><?php echo (int)($stock->low_stock??0);?> SKU</b></a></div></section>

            <section class="egmsm-card egmsm-search-card"><form method="get" action="<?php echo esc_url(home_url('/egms-mobile/'));?>" class="egmsm-search-form"><input type="hidden" name="screen" value="owner"><input type="hidden" name="period" value="<?php echo esc_attr($period);?>"><input type="search" name="q" value="<?php echo esc_attr($q);?>" placeholder="Cari PKB, bengkel, plat, kendaraan, modul, teknisi"><button type="submit" class="egmsm-primary">🔎 Cari</button><?php if($q!==''):?><a class="egmsm-secondary" href="<?php echo esc_url(self::mobile_url(['screen'=>'owner','period'=>$period]));?>">Bersihkan</a><?php endif;?></form></section>

            <?php if($q!==''):?><section class="egmsm-card egmsm-owner-card egmsm-search-results-card"><div class="egmsm-owner-card-head"><div><h2>Hasil Pencarian</h2><p>“<?php echo esc_html($q);?>”</p></div><span><?php echo count($search_results);?> hasil</span></div><?php if(!$search_results):?><div class="egmsm-search-empty"><strong>Data tidak ditemukan</strong><p>Coba kata lain atau ubah periode dashboard.</p></div><?php else:?><div class="egmsm-search-results"><?php foreach($search_results as $row):$status=self::$statuses[$row->status]??ucwords(str_replace('_',' ',(string)$row->status));?><a class="egmsm-search-result" href="<?php echo esc_url(self::mobile_url(['case_id'=>(int)$row->id]));?>"><div class="egmsm-search-result-top"><strong><?php echo esc_html($row->case_code);?></strong><span class="status status-<?php echo esc_attr($row->status);?>"><?php echo esc_html($status);?></span></div><h3><?php echo esc_html($row->plate_number?:'-');?></h3><p><?php echo esc_html(trim($row->brand.' '.$row->model.' '.$row->year));?></p><dl><div><dt>Customer / Bengkel</dt><dd><?php echo esc_html($row->customer_label?:$row->customer_name);?></dd></div><div><dt>Modul</dt><dd><?php echo esc_html(trim($row->system_type.' '.$row->module_vendor.' '.$row->module_code)?:'-');?></dd></div><div><dt>Teknisi</dt><dd><?php echo esc_html($row->technician?:'-');?></dd></div></dl></a><?php endforeach;?></div><?php endif;?></section><?php endif;?>

            <section class="egmsm-card egmsm-owner-card"><div class="egmsm-owner-card-head"><div><h2>🏆 Bengkel Pelanggan Terbanyak</h2><p>Ranking berdasarkan jumlah PKB.</p></div><span>Top 10</span></div><?php if(!$d['top_workshops']):?><div class="egmsm-search-empty"><strong>Belum ada data bengkel</strong></div><?php else:?><div class="egmsm-owner-ranking"><?php foreach($d['top_workshops'] as $i=>$row):$pct=round(((int)$row->total_cases/$max_workshop)*100);?><article><a class="egmsm-owner-row-link" href="<?php echo esc_url(add_query_arg(['screen'=>'jobs','view'=>'all','workshop'=>$row->workshop_name,'period'=>$period],home_url('/egms-mobile/')));?>"><div><b>#<?php echo $i+1;?></b><span><strong><?php echo esc_html($row->workshop_name);?></strong><small><?php echo esc_html((int)$row->contact_count>1?(int)$row->contact_count.' kontak/customer':($row->contact_names?:'Kontak belum diisi'));?></small></span><em><?php echo (int)$row->total_cases;?> PKB</em></div><i><u style="width:<?php echo esc_attr($pct);?>%"></u></i><small><?php echo (int)$row->active_cases;?> aktif · <?php echo (int)$row->done_cases;?> selesai · Lihat PKB ›</small></a></article><?php endforeach;?></div><?php endif;?></section>

            <section class="egmsm-owner-two"><div class="egmsm-card egmsm-owner-card"><div class="egmsm-owner-card-head"><div><h2>📌 Kesehatan Operasional</h2><p><?php echo $completion_rate;?>% PKB selesai.</p></div></div><div class="egmsm-owner-health-mobile"><div class="egmsm-owner-progress-circle" style="--egms-progress:<?php echo esc_attr($completion_rate);?>"><span><?php echo $completion_rate;?>%</span></div><dl><div><dt>Total PKB</dt><dd><?php echo (int)($s->total??0);?></dd></div><div><dt>Aktif</dt><dd><?php echo (int)($s->active??0);?></dd></div><div><dt>Selesai</dt><dd><?php echo (int)($s->done??0);?></dd></div><div><dt>Rata-rata</dt><dd><?php echo esc_html(number_format_i18n((float)($cases->avg_turnaround??0),1));?> hari</dd></div></dl></div></div><div class="egmsm-card egmsm-owner-card"><h2>Komposisi Customer</h2><div class="egmsm-owner-split"><article><span>Bengkel / B2B</span><strong><?php echo $workshop_cases;?></strong><i><u style="width:<?php echo esc_attr(round($workshop_cases/$split_total*100));?>%"></u></i></article><article><span>Perorangan</span><strong><?php echo $personal_cases;?></strong><i><u style="width:<?php echo esc_attr(round($personal_cases/$split_total*100));?>%"></u></i></article></div></div></section>

            <section class="egmsm-card egmsm-owner-card"><div class="egmsm-owner-card-head"><div><h2>👨‍🔧 Produktivitas Teknisi</h2><p>Beban kerja dan penyelesaian.</p></div></div><div class="egmsm-owner-tech"><?php if(!$d['technicians']):?><p>Belum ada teknisi pada periode ini.</p><?php endif;foreach($d['technicians'] as $row):?><article><a class="egmsm-owner-row-link" href="<?php echo esc_url(add_query_arg(['screen'=>'jobs','view'=>'all','technician'=>$row->technician,'period'=>$period],home_url('/egms-mobile/')));?>"><div><strong><?php echo esc_html($row->technician);?></strong><small><?php echo (int)$row->active_cases;?> aktif · <?php echo (int)$row->done_cases;?> selesai · Lihat PKB ›</small></div><b><?php echo (int)$row->total_cases;?> PKB</b></a></article><?php endforeach;?></div></section>

            <section class="egmsm-card egmsm-owner-card"><div class="egmsm-owner-card-head"><div><h2>⚙️ Layanan / Modul Terbanyak</h2><p>Pekerjaan yang paling sering masuk. Tekan jenis pekerjaan untuk membuka filter PKB.</p></div></div><ol class="egmsm-owner-list egmsm-owner-work-links"><?php foreach($d['top_systems'] as $row):$work_filter=trim((string)$row->label)==='Belum diisi'?'__empty__':trim((string)$row->label);?><li><a href="<?php echo esc_url(self::mobile_url(['screen'=>'jobs','view'=>'all','work_type'=>$work_filter,'period'=>$period]));?>"><span><?php echo esc_html($row->label);?></span><b><?php echo (int)$row->total;?></b></a></li><?php endforeach;?></ol></section>
                </div>
            </details>
        </main>
        <nav class="egmsm-owner-bottom-nav" aria-label="Navigasi cepat owner">
            <a class="<?php echo $open_more?'':'is-active';?>" href="<?php echo esc_url(self::mobile_url(['screen'=>'owner']));?>" <?php if(!$open_more)echo 'aria-current="page"';?>><?php echo self::icon('home');?><span>Beranda</span></a>
            <a href="<?php echo esc_url(self::mobile_url(['screen'=>'jobs','view'=>'active']));?>"><?php echo self::icon('tools');?><span>PKB</span></a>
            <a href="<?php echo esc_url(self::mobile_url(['screen'=>'cashier']));?>"><?php echo self::icon('cart');?><span>Kasir</span></a>
            <a href="<?php echo esc_url(self::mobile_url(['screen'=>'owner-report','report_period'=>$period]));?>"><?php echo self::icon('chart');?><span>Laporan</span></a>
            <button type="button" data-egms-owner-menu-toggle aria-expanded="<?php echo $open_more?'true':'false';?>" aria-controls="egms-owner-extra"><?php echo self::icon('grid');?><span>Menu</span></button>
        </nav><?php
    }

    private static function operations_dashboard($is_admin){
        global $wpdb;$t=self::tables();
        $tech=self::mechanic_label();
        $view=sanitize_key($_GET['view']??'active');
        $q=isset($_GET['q'])?sanitize_text_field(wp_unslash($_GET['q'])):'';
        $sort=sanitize_key($_GET['sort']??'priority');
        $category=sanitize_key($_GET['category']??'all');
        $work_type=isset($_GET['work_type'])?sanitize_text_field(wp_unslash($_GET['work_type'])):'all';
        if($work_type==='')$work_type='all';
        $technician_filter=$is_admin && isset($_GET['technician'])?sanitize_text_field(wp_unslash($_GET['technician'])):'';
        // v5.3: accept drilldown from Owner reports, using identical PKB intake-date scope.
        $period_filter=isset($_GET['period'])?sanitize_key(wp_unslash($_GET['period'])):'';
        if(!in_array($period_filter,['today','7','30','month','last_month','90','365','all'],true))$period_filter='';
        $workshop_filter=$is_admin && isset($_GET['workshop'])?trim(sanitize_text_field(wp_unslash($_GET['workshop']))):'';
        $workshop_filter=substr($workshop_filter,0,160);
        $period_source=isset($_GET['period_source']) && sanitize_key(wp_unslash($_GET['period_source']))==='invoice'?'invoice':'case';

        if(!in_array($view,['active','all','done'],true))$view='active';
        $sort_options=[
            'priority'=>'Prioritas',
            'oldest'=>'Pekerjaan Terlama',
            'newest'=>'Pekerjaan Terbaru',
            'due'=>'Target Selesai Terdekat',
            'plate'=>'Nopol A–Z',
        ];
        $category_options=[
            'all'=>'Semua Pekerjaan',
            'ecu'=>'ECU',
            'eps'=>'EPS',
            'abs'=>'ABS',
            'wiring'=>'Wiring',
            'other'=>'Lainnya',
        ];
        if(!isset($sort_options[$sort]))$sort='priority';
        if(!isset($category_options[$category]))$category='all';

        $where='1=1';$args=[];
        if($period_filter!==''){
            if($period_source==='invoice'){
                $invoice_table=$wpdb->prefix.'egms_invoices';
                $date_condition=EGMS_Owner::report_condition($period_filter,'inv.issued_at');
                $where.=" AND EXISTS (SELECT 1 FROM {$invoice_table} inv WHERE inv.case_id=c.id AND inv.invoice_status='issued' {$date_condition})";
            }else{
                $where.=EGMS_Owner::report_condition($period_filter,'c.intake_date');
            }
        }
        if($workshop_filter!==''){
            $where.=" AND LOWER(TRIM(COALESCE(NULLIF(cu.workshop_name,''),cu.name)))=%s";
            $args[]=strtolower($workshop_filter);
        }

        if(!$is_admin){$where.=' AND '.self::mechanic_scope_sql('c.technician',$args);}
        if($view==='active')$where.=" AND c.status NOT IN ('selesai','diserahkan','tidak_dapat_direpair')";
        elseif($view==='done')$where.=" AND c.status IN ('selesai','diserahkan','tidak_dapat_direpair')";
        if(in_array($category,['ecu','eps','abs','wiring'],true)){
            $where.=' AND c.system_type LIKE %s';
            $args[]='%'.$wpdb->esc_like(strtoupper($category)).'%';
        }elseif($category==='other'){
            $where.=" AND (COALESCE(c.system_type,'')='' OR (c.system_type NOT LIKE %s AND c.system_type NOT LIKE %s AND c.system_type NOT LIKE %s AND c.system_type NOT LIKE %s))";
            foreach(['ECU','EPS','ABS','WIRING'] as $known_system)$args[]='%'.$wpdb->esc_like($known_system).'%';
        }
        if($work_type==='__empty__'){
            $where.=" AND (c.system_type IS NULL OR TRIM(c.system_type)='')";
        }elseif($work_type!=='all'){
            $where.=' AND TRIM(c.system_type)=%s';
            $args[]=$work_type;
        }
        if($is_admin && $technician_filter!==''){
            if($technician_filter==='__unassigned__')$where.=" AND (c.technician IS NULL OR c.technician='')";
            else{$where.=' AND TRIM(c.technician)=%s';$args[]=$technician_filter;}
        }
        if($q!==''){
            $like='%'.$wpdb->esc_like($q).'%';
            $where.=" AND (c.case_code LIKE %s OR cu.name LIKE %s OR cu.workshop_name LIKE %s OR v.plate_number LIKE %s OR v.brand LIKE %s OR v.model LIKE %s OR c.system_type LIKE %s OR c.module_vendor LIKE %s OR c.module_code LIKE %s OR c.technician LIKE %s OR c.complaint LIKE %s)";
            for($i=0;$i<11;$i++)$args[]=$like;
        }
        $page=max(1,absint($_GET['pg']??1));
        $per_page=$q!==''?40:25;
        $count_sql="SELECT COUNT(*) FROM {$t['cases']} c LEFT JOIN {$t['customers']} cu ON c.customer_id=cu.id LEFT JOIN {$t['vehicles']} v ON c.vehicle_id=v.id WHERE $where";
        $filtered_total=(int)($args?$wpdb->get_var($wpdb->prepare($count_sql,$args)):$wpdb->get_var($count_sql));
        $max_pages=max(1,(int)ceil($filtered_total/$per_page));
        if($page>$max_pages)$page=$max_pages;
        $offset=($page-1)*$per_page;
        switch($sort){
            case 'oldest':$order_by='c.intake_date ASC,c.id ASC';break;
            case 'newest':$order_by='c.intake_date DESC,c.id DESC';break;
            case 'due':$order_by="CASE WHEN c.due_date IS NULL OR c.due_date='' THEN 1 ELSE 0 END,c.due_date ASC,c.id DESC";break;
            case 'plate':$order_by='v.plate_number ASC,c.id DESC';break;
            default:$order_by="FIELD(c.priority,'tinggi','normal','rendah'),CASE WHEN c.due_date IS NULL OR c.due_date='' THEN 1 ELSE 0 END,c.due_date ASC,c.id DESC";break;
        }
        $sql="SELECT c.*,COALESCE(cu.name,'Customer tidak ditemukan') customer_name,COALESCE(cu.workshop_name,'') workshop_name,COALESCE(v.plate_number,'-') plate_number,COALESCE(v.brand,'') brand,COALESCE(v.model,'') model,COALESCE(v.year,'') year FROM {$t['cases']} c LEFT JOIN {$t['customers']} cu ON c.customer_id=cu.id LEFT JOIN {$t['vehicles']} v ON c.vehicle_id=v.id WHERE $where ORDER BY $order_by LIMIT %d OFFSET %d";
        $query_args=array_merge($args,[$per_page,$offset]);
        $rows=$wpdb->get_results($wpdb->prepare($sql,$query_args));

        $technician_options=[];
        if($is_admin)$technician_options=$wpdb->get_col("SELECT DISTINCT technician FROM {$t['cases']} WHERE technician IS NOT NULL AND technician<>'' ORDER BY technician ASC");

        // Filter jenis pekerjaan mengikuti data nyata pada field Sistem/Modul PKB.
        // Opsi 'Belum diisi' sengaja dipisah agar data yang belum diklasifikasikan mudah ditemukan dan dirapikan.
        $work_scope='1=1';$work_scope_args=[];
        if(!$is_admin){$work_scope.=' AND '.self::mechanic_scope_sql('c.technician',$work_scope_args);}
        if($view==='active')$work_scope.=" AND c.status NOT IN ('selesai','diserahkan','tidak_dapat_direpair')";
        elseif($view==='done')$work_scope.=" AND c.status IN ('selesai','diserahkan','tidak_dapat_direpair')";
        if($is_admin && $technician_filter!==''){
            if($technician_filter==='__unassigned__')$work_scope.=" AND (c.technician IS NULL OR c.technician='')";
            else{$work_scope.=' AND c.technician=%s';$work_scope_args[]=$technician_filter;}
        }
        $work_sql="SELECT COALESCE(NULLIF(TRIM(c.system_type),''),'Belum diisi') label,COUNT(*) total FROM {$t['cases']} c WHERE $work_scope GROUP BY label ORDER BY total DESC,label ASC";
        $work_rows=$work_scope_args?$wpdb->get_results($wpdb->prepare($work_sql,$work_scope_args)):$wpdb->get_results($work_sql);
        $work_type_options=[];
        foreach($work_rows as $work_row){
            $label=trim((string)$work_row->label);
            $key=$label==='Belum diisi'?'__empty__':$label;
            $work_type_options[$key]=['label'=>$label,'total'=>(int)$work_row->total];
        }
        if($work_type!=='all' && !isset($work_type_options[$work_type])){
            $work_type_options[$work_type]=['label'=>$work_type==='__empty__'?'Belum diisi':$work_type,'total'=>0];
        }
        $work_type_label='Semua Jenis Pekerjaan';
        if($work_type!=='all')$work_type_label=$work_type_options[$work_type]['label']??($work_type==='__empty__'?'Belum diisi':$work_type);

        $base_where='1=1';$base_args=[];
        if(!$is_admin){$base_where.=' AND '.self::mechanic_scope_sql('technician',$base_args);}
        $count_sql="SELECT status,COUNT(*) total FROM {$t['cases']} WHERE $base_where GROUP BY status";
        $count_rows=$base_args?$wpdb->get_results($wpdb->prepare($count_sql,$base_args)):$wpdb->get_results($count_sql);
        $counts=[];$total_all=0;
        foreach($count_rows as $r){$counts[$r->status]=(int)$r->total;$total_all+=(int)$r->total;}
        $active_total=0;
        foreach($counts as $status=>$n)if(!in_array($status,['selesai','diserahkan','tidak_dapat_direpair'],true))$active_total+=$n;
        $done_total=$total_all-$active_total;
        $repair_total=(int)($counts['sedang_repair']??0);
        $testing_total=(int)($counts['sedang_testing']??0)+(int)($counts['qc']??0);
        $waiting_total=(int)($counts['menunggu_approval']??0)+(int)($counts['estimasi_biaya']??0);
        $today=current_time('Y-m-d');

        $scope_where='1=1';$scope_args=[];
        if(!$is_admin){$scope_where.=' AND '.self::mechanic_scope_sql('technician',$scope_args);}
        $today_in_sql="SELECT COUNT(*) FROM {$t['cases']} WHERE $scope_where AND intake_date=%s";
        $today_in_args=array_merge($scope_args,[$today]);
        $today_in=(int)$wpdb->get_var($wpdb->prepare($today_in_sql,$today_in_args));
        $today_done_sql="SELECT COUNT(*) FROM {$t['cases']} WHERE $scope_where AND status IN ('selesai','diserahkan') AND DATE(updated_at)=%s";
        $today_done_args=array_merge($scope_args,[$today]);
        $today_done=(int)$wpdb->get_var($wpdb->prepare($today_done_sql,$today_done_args));
        $overdue_sql="SELECT COUNT(*) FROM {$t['cases']} WHERE $scope_where AND due_date IS NOT NULL AND due_date<>'' AND due_date<%s AND status NOT IN ('selesai','diserahkan','tidak_dapat_direpair')";
        $overdue_args=array_merge($scope_args,[$today]);
        $overdue_total=(int)$wpdb->get_var($wpdb->prepare($overdue_sql,$overdue_args));

        $preserved_filters=[];
        if($q!=='')$preserved_filters['q']=$q;
        if($period_filter!=='')$preserved_filters['period']=$period_filter;
        if($period_source==='invoice')$preserved_filters['period_source']='invoice';
        if($workshop_filter!=='')$preserved_filters['workshop']=$workshop_filter;

        if($sort!=='priority')$preserved_filters['sort']=$sort;
        if($category!=='all')$preserved_filters['category']=$category;
        if($work_type!=='all')$preserved_filters['work_type']=$work_type;
        if($is_admin && $technician_filter!=='')$preserved_filters['technician']=$technician_filter;
        $tab_active=array_merge(['screen'=>'jobs','view'=>'active'],$preserved_filters);
        $tab_all=array_merge(['screen'=>'jobs','view'=>'all'],$preserved_filters);
        $tab_done=array_merge(['screen'=>'jobs','view'=>'done'],$preserved_filters);
        $view_title=$view==='done'?'Pekerjaan Selesai':($view==='all'?'Semua Pekerjaan':'Pekerjaan Aktif');
        $view_desc=$is_admin?'Pantau dan buka PKB yang membutuhkan tindakan.':'Pilih pekerjaan untuk memperbarui laporan, status, foto, atau pemakaian sparepart.';
        $is_drill_filter=($period_filter!==''||$workshop_filter!=='');
        ?>
        <main class="egmsm-main egmsm-ops-dashboard <?php echo $is_admin?'is-admin':'is-mechanic';?>">
            <nav class="egmsm-role-nav egmsm-ops-role-nav">
                <?php if(self::is_owner()):?><a href="<?php echo esc_url(self::mobile_url(['screen'=>'owner']));?>">Owner</a><?php endif;?>
                <a class="active" href="<?php echo esc_url(self::mobile_url(['screen'=>'jobs']));?>"><?php echo $is_admin?'Operasional':'Pekerjaan Saya';?></a>
                <?php if($is_admin):?><a href="<?php echo esc_url(self::mobile_url(['screen'=>'returns']));?>">Garansi</a><?php endif;?>
                <a href="<?php echo esc_url(self::mobile_url(['screen'=>'inventory']));?>">Stok</a>
                <a href="<?php echo esc_url(self::mobile_url(['screen'=>'hr']));?>">EGMS HR</a>
                <?php if($is_admin):?><a href="<?php echo esc_url(self::mobile_url(['screen'=>'purchases']));?>">Pembelian</a><a href="<?php echo esc_url(self::mobile_url(['screen'=>'cashier']));?>">Kasir</a><?php endif;?>
            </nav>

            <?php if(!$is_admin && self::linked_technician_name()===''):?>
                <section class="egmsm-sync-warning">
                    <strong>Akun mekanik belum ditautkan ke nama teknisi PKB.</strong>
                    <span>Owner perlu membuka <em>Hak Akses</em>, memilih nama teknisi pada PKB untuk akun ini, lalu menyimpan. Setelah itu jumlah pekerjaan akan langsung mengikuti PKB utama.</span>
                </section>
            <?php endif;?>

            <section class="egmsm-ops-hero">
                <div class="egmsm-ops-hero-copy">
                    <span class="egmsm-ops-eyebrow"><?php echo $is_admin?'DASHBOARD ADMIN':'DASHBOARD MEKANIK';?></span>
                    <h1><?php echo $is_admin?'Pusat Operasional Bengkel':'Pekerjaan '.$tech;?></h1>
                    <p><?php echo $is_admin?'Buat PKB, pantau progres, dan buka pekerjaan yang perlu ditindaklanjuti.':'Semua pekerjaan yang ditugaskan ke akun ini tampil di satu tempat.';?></p>
                </div>
                <div class="egmsm-ops-hero-actions">
                    <?php if($is_admin):?><a class="egmsm-primary egmsm-ops-main-action" href="<?php echo esc_url(self::mobile_url(['screen'=>'new']));?>"><span><?php echo self::icon('plus');?></span> Buat PKB Baru</a><?php else:?><a class="egmsm-primary egmsm-ops-main-action" href="<?php echo esc_url(self::mobile_url(['screen'=>'jobs','view'=>'active']));?>"><span><?php echo self::icon('tools');?></span> Buka Pekerjaan Aktif</a><?php endif;?>
                    <button class="egmsm-install" id="egmsInstall" hidden>Pasang Aplikasi</button>
                </div>
            </section>

            <section class="egmsm-ops-kpis">
                <?php if($is_admin):?>
                    <article><span class="egmsm-kpi-icon"><?php echo self::icon('inbox');?></span><div><small>PKB Masuk Hari Ini</small><strong><?php echo $today_in;?></strong><em>Unit baru tercatat</em></div></article>
                    <article><span class="egmsm-kpi-icon"><?php echo self::icon('tools');?></span><div><small>Pekerjaan Aktif</small><strong><?php echo $active_total;?></strong><em><?php echo $repair_total;?> sedang repair</em></div></article>
                    <article class="<?php echo $waiting_total?'is-warning':'';?>"><span class="egmsm-kpi-icon"><?php echo self::icon('clock');?></span><div><small>Menunggu Approval</small><strong><?php echo $waiting_total;?></strong><em>Estimasi / persetujuan</em></div></article>
                    <article class="<?php echo $overdue_total?'is-danger':'';?>"><span class="egmsm-kpi-icon"><?php echo self::icon('warning');?></span><div><small>Lewat Target</small><strong><?php echo $overdue_total;?></strong><em><?php echo $today_done;?> selesai hari ini</em></div></article>
                <?php else:?>
                    <article><span class="egmsm-kpi-icon"><?php echo self::icon('clipboard');?></span><div><small>Total Pekerjaan Saya</small><strong><?php echo $total_all;?></strong><em><?php echo $today_in;?> masuk hari ini</em></div></article>
                    <article><span class="egmsm-kpi-icon"><?php echo self::icon('tools');?></span><div><small>Masih Aktif</small><strong><?php echo $active_total;?></strong><em><?php echo $repair_total;?> sedang repair</em></div></article>
                    <article><span class="egmsm-kpi-icon"><?php echo self::icon('test');?></span><div><small>Testing / QC</small><strong><?php echo $testing_total;?></strong><em>Butuh penyelesaian</em></div></article>
                    <article class="<?php echo $overdue_total?'is-danger':'';?>"><span class="egmsm-kpi-icon"><?php echo self::icon('check');?></span><div><small>Selesai</small><strong><?php echo $done_total;?></strong><em><?php echo $today_done;?> selesai hari ini</em></div></article>
                <?php endif;?>
            </section>

            <section class="egmsm-ops-shortcuts" aria-label="Akses cepat">
                <?php if($is_admin):?>
                    <a class="is-primary" href="<?php echo esc_url(self::mobile_url(['screen'=>'new']));?>"><span><?php echo self::icon('plus');?></span><b>PKB Baru</b><small>Input unit masuk</small></a>
                    <a href="<?php echo esc_url(self::mobile_url(['screen'=>'jobs','view'=>'active']));?>"><span><?php echo self::icon('car');?></span><b>PKB Aktif</b><small><?php echo $active_total;?> pekerjaan</small></a>
                    <a href="<?php echo esc_url(self::mobile_url(['screen'=>'inventory']));?>"><span><?php echo self::icon('box');?></span><b>Stok</b><small>Cek sparepart</small></a>
                    <a href="<?php echo esc_url(self::mobile_url(['screen'=>'purchases']));?>"><span><?php echo self::icon('receipt');?></span><b>Pembelian</b><small>Supplier &amp; utang</small></a>
                    <a href="<?php echo esc_url(self::mobile_url(['screen'=>'cashier']));?>"><span><?php echo self::icon('card');?></span><b>Kasir</b><small>Nota &amp; pembayaran</small></a>
                    <a href="<?php echo esc_url(self::mobile_url(['screen'=>'returns']));?>"><span><?php echo self::icon('shield');?></span><b>Garansi</b><small>Unit kembali</small></a>
                <?php else:?>
                    <a class="is-primary" href="<?php echo esc_url(self::mobile_url(['screen'=>'jobs','view'=>'active']));?>"><span><?php echo self::icon('tools');?></span><b>Aktif</b><small><?php echo $active_total;?> pekerjaan</small></a>
                    <a href="<?php echo esc_url(self::mobile_url(['screen'=>'jobs','view'=>'all']));?>"><span><?php echo self::icon('clipboard');?></span><b>Semua</b><small><?php echo $total_all;?> PKB</small></a>
                    <a href="<?php echo esc_url(self::mobile_url(['screen'=>'jobs','view'=>'done']));?>"><span><?php echo self::icon('check');?></span><b>Selesai</b><small><?php echo $done_total;?> pekerjaan</small></a>
                    <a href="<?php echo esc_url(self::mobile_url(['screen'=>'inventory']));?>"><span><?php echo self::icon('box');?></span><b>Stok</b><small>Cek ketersediaan</small></a>
                <?php endif;?>
            </section>

            <section class="egmsm-card egmsm-ops-tools">
                <nav class="egmsm-ops-tabs">
                    <a class="<?php echo $view==='active'?'active':'';?>" href="<?php echo esc_url(self::mobile_url($tab_active));?>"><span>Aktif</span><b><?php echo $active_total;?></b></a>
                    <a class="<?php echo $view==='all'?'active':'';?>" href="<?php echo esc_url(self::mobile_url($tab_all));?>"><span>Semua</span><b><?php echo $total_all;?></b></a>
                    <a class="<?php echo $view==='done'?'active':'';?>" href="<?php echo esc_url(self::mobile_url($tab_done));?>"><span>Selesai</span><b><?php echo $done_total;?></b></a>
                </nav>
                <form method="get" action="<?php echo esc_url(home_url('/egms-mobile/'));?>" class="egmsm-ops-filter-form">
                    <input type="hidden" name="screen" value="jobs"><input type="hidden" name="view" value="<?php echo esc_attr($view);?>"><?php if($period_filter!==''):?><input type="hidden" name="period" value="<?php echo esc_attr($period_filter);?>"><?php endif;?><?php if($period_source==='invoice'):?><input type="hidden" name="period_source" value="invoice"><?php endif;?><?php if($workshop_filter!==''):?><input type="hidden" name="workshop" value="<?php echo esc_attr($workshop_filter);?>"><?php endif;?>
                    <div class="egmsm-ops-filter-grid">
                        <label><span>Jenis Pekerjaan</span><select name="work_type"><option value="all" <?php selected($work_type,'all');?>>Semua Jenis Pekerjaan</option><?php foreach($work_type_options as $work_key=>$work_info):?><option value="<?php echo esc_attr($work_key);?>" <?php selected($work_type,$work_key);?>><?php echo esc_html($work_info['label'].' ('.$work_info['total'].')');?></option><?php endforeach;?></select></label>
                        <label><span>Urutkan</span><select name="sort"><?php foreach($sort_options as $sort_key=>$sort_label):?><option value="<?php echo esc_attr($sort_key);?>" <?php selected($sort,$sort_key);?>><?php echo esc_html($sort_label);?></option><?php endforeach;?></select></label>
                        <label><span>Kelompok</span><select name="category"><?php foreach($category_options as $category_key=>$category_label):?><option value="<?php echo esc_attr($category_key);?>" <?php selected($category,$category_key);?>><?php echo esc_html($category_label);?></option><?php endforeach;?></select></label>
                        <?php if($is_admin):?><label><span>Teknisi</span><select name="technician"><option value="">Semua Teknisi</option><option value="__unassigned__" <?php selected($technician_filter,'__unassigned__');?>>Belum Ditentukan</option><?php foreach($technician_options as $technician_name):?><option value="<?php echo esc_attr($technician_name);?>" <?php selected($technician_filter,$technician_name);?>><?php echo esc_html($technician_name);?></option><?php endforeach;?></select></label><?php endif;?>
                    </div>
                    <div class="egmsm-ops-search">
                        <label><span>🔎</span><input type="search" name="q" value="<?php echo esc_attr($q);?>" placeholder="Cari PKB, plat, customer, bengkel, modul, teknisi"></label>
                        <button type="submit" class="egmsm-primary">Terapkan</button>
                        <?php if($q!=='' || $sort!=='priority' || $category!=='all' || $work_type!=='all' || $is_drill_filter || ($is_admin && $technician_filter!=='')):?><a class="egmsm-secondary" href="<?php echo esc_url(self::mobile_url(['screen'=>'jobs','view'=>$view]));?>">Reset Filter</a><?php endif;?>
                    </div>
                </form>
                <?php if($q!=='' || $sort!=='priority' || $category!=='all' || $work_type!=='all' || $is_drill_filter || ($is_admin && $technician_filter!=='')):?>
                    <div class="egmsm-filter-summary"><span><?php echo $filtered_total;?> PKB</span><?php if($work_type!=='all'):?><b>Jenis: <?php echo esc_html($work_type_label);?></b><?php endif;?><?php if($workshop_filter!==''):?><b>Bengkel: <?php echo esc_html($workshop_filter);?></b><?php endif;?><?php if($period_filter!==''):?><b>Periode <?php echo $period_source==='invoice'?'nota':'PKB';?>: <?php echo esc_html(EGMS_Owner::report_period_label_public($period_filter));?></b><?php endif;?><?php if($q!==''):?><b>Pencarian: <?php echo esc_html($q);?></b><?php endif;?><?php if($sort!=='priority'):?><b><?php echo esc_html($sort_options[$sort]);?></b><?php endif;?><?php if($category!=='all'):?><b><?php echo esc_html($category_options[$category]);?></b><?php endif;?><?php if($is_admin && $technician_filter!==''):?><b><?php echo esc_html($technician_filter==='__unassigned__'?'Teknisi belum ditentukan':'Teknisi: '.$technician_filter);?></b><?php endif;?></div>
                <?php endif;?>
            </section>

            <?php if($is_admin && $wpdb->last_error):?><div class="egmsm-notice">Database: <?php echo esc_html($wpdb->last_error);?></div><?php endif;?>

            <section class="egmsm-ops-list-head"><div><h2><?php echo esc_html($view_title);?></h2><p><?php echo esc_html($view_desc);?></p></div><span><?php echo $filtered_total;?> PKB</span></section>
            <section class="egmsm-job-list">
                <?php if(!$rows):?><div class="egmsm-card egmsm-empty egmsm-ops-empty"><span>🔍</span><h3><?php echo ($q!=='' || $work_type!=='all' || $category!=='all' || $is_drill_filter || $technician_filter!=='')?'Data tidak ditemukan':'Belum ada pekerjaan pada tampilan ini';?></h3><p><?php echo ($q!=='' || $work_type!=='all' || $category!=='all' || $is_drill_filter || $technician_filter!=='')?'Coba ubah jenis pekerjaan, kelompok, atau kata pencarian.':($is_admin?'PKB baru atau pekerjaan yang sesuai filter akan muncul di sini.':'Belum ada pekerjaan yang ditugaskan ke akun mekanik ini.');?></p></div><?php endif;?>
                <?php foreach($rows as $r):
                    $is_done=in_array($r->status,['selesai','diserahkan','tidak_dapat_direpair'],true);
                    $is_overdue=!$is_done && !empty($r->due_date) && $r->due_date<$today;
                    $customer_label=$r->workshop_name?trim($r->workshop_name.' · '.$r->customer_name):$r->customer_name;
                    $vehicle_label=trim($r->brand.' '.$r->model.' '.$r->year);
                    $module_label=trim($r->system_type.' '.$r->module_vendor.' '.$r->module_code);
                    $priority=sanitize_key($r->priority?:'normal');
                    $due_label=$r->due_date?wp_date('d M Y',strtotime($r->due_date)):'Belum ditentukan';
                ?>
                <a class="egmsm-job-card priority-<?php echo esc_attr($priority);?> <?php echo $is_overdue?'is-overdue':'';?>" href="<?php echo esc_url(self::mobile_url(['case_id'=>$r->id]));?>">
                    <div class="egmsm-job-card-head">
                        <div><span class="egmsm-job-code"><?php echo esc_html($r->case_code);?></span><?php if($priority==='tinggi'):?><span class="egmsm-job-priority">Prioritas Tinggi</span><?php endif;?></div>
                        <span class="status status-<?php echo esc_attr($r->status);?>"><?php echo esc_html(self::$statuses[$r->status]??$r->status);?></span>
                    </div>
                    <div class="egmsm-job-vehicle"><div><h3><?php echo esc_html($r->plate_number);?></h3><p><?php echo esc_html($vehicle_label?:'Data kendaraan belum lengkap');?></p></div><span>›</span></div>
                    <div class="egmsm-job-details">
                        <div><span>Customer / Bengkel</span><strong><?php echo esc_html($customer_label?:'-');?></strong></div>
                        <div><span>Sistem / Modul</span><strong><?php echo esc_html($module_label?:'-');?></strong></div>
                        <div><span>Teknisi</span><strong><?php echo esc_html($r->technician?:'Belum ditentukan');?></strong></div>
                        <div class="<?php echo $is_overdue?'is-overdue':'';?>"><span>Target Selesai</span><strong><?php echo esc_html($due_label);?></strong><?php if($is_overdue):?><small>Lewat target</small><?php endif;?></div>
                    </div>
                    <div class="egmsm-job-card-foot"><span><?php echo $is_admin?'Buka detail &amp; kelola PKB':'Buka dan update pekerjaan';?></span><b><?php echo $is_overdue?'⚠️ Perlu perhatian':'Lihat Detail';?> →</b></div>
                </a>
                <?php endforeach;?>
            </section>
            <?php if($max_pages>1):
                $page_args=array_merge(['screen'=>'jobs','view'=>$view],$preserved_filters);
            ?>
            <nav class="egmsm-pagination" aria-label="Halaman daftar PKB">
                <?php if($page>1):$prev=$page_args;$prev['pg']=$page-1;?><a class="egmsm-secondary" href="<?php echo esc_url(self::mobile_url($prev));?>">← Sebelumnya</a><?php else:?><span></span><?php endif;?>
                <strong>Halaman <?php echo $page;?> / <?php echo $max_pages;?></strong>
                <?php if($page<$max_pages):$next=$page_args;$next['pg']=$page+1;?><a class="egmsm-secondary" href="<?php echo esc_url(self::mobile_url($next));?>">Berikutnya →</a><?php endif;?>
            </nav>
            <?php endif;?>
        </main><?php
    }

    private static function pkb_form(){
        global $wpdb; $t=self::tables();
        $techs=$wpdb->get_col("SELECT DISTINCT technician FROM {$t['cases']} WHERE technician IS NOT NULL AND technician<>'' ORDER BY technician");
        $users=get_users(['role__in'=>['egms_mechanic','egms_admin','egms_owner','administrator'],'orderby'=>'display_name','order'=>'ASC']);
        foreach($users as $u){
            $name=user_can($u,'egms_mechanic_access')?trim((string)get_user_meta($u->ID,'egms_technician_name',true)):'';
            if($name==='') $name=trim((string)$u->display_name);
            if($name!=='' && !in_array($name,$techs,true)) $techs[]=$name;
        }
        sort($techs,SORT_NATURAL|SORT_FLAG_CASE);
        ?>
        <main class="egmsm-main"><a class="egmsm-back" href="<?php echo esc_url(self::mobile_url());?>">← Kembali ke Dashboard</a>
        <section class="egmsm-card"><div class="egmsm-form-title"><div><h1>PKB Baru</h1><p>Isi customer, kendaraan, dan pekerjaan dalam satu halaman.</p></div><span class="egmsm-step">Admin</span></div>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php'));?>" class="egmsm-form egmsm-pkb-form">
        <input type="hidden" name="action" value="egms_mobile_create_pkb"><?php wp_nonce_field('egms_mobile_create_pkb');?>
        <fieldset><legend>1. Data Customer</legend><div class="egmsm-form-grid">
        <label>Nama Customer *<input name="customer_name" required placeholder="Contoh: Bapak Budi"></label>
        <label>Nomor WhatsApp<input name="whatsapp" inputmode="tel" placeholder="08xxxxxxxxxx"></label>
        <label>Jenis Customer<select name="customer_type"><option value="perorangan">Perorangan</option><option value="bengkel">Bengkel / B2B</option></select></label>
        <label>Nama Bengkel<input name="workshop_name" placeholder="Isi jika customer bengkel"></label>
        </div><label>Alamat<textarea name="address" rows="2" placeholder="Alamat customer (opsional)"></textarea></label></fieldset>
        <fieldset><legend>2. Data Kendaraan</legend><div class="egmsm-form-grid">
        <label>Nomor Polisi *<input name="plate_number" required placeholder="L 1234 AB"></label>
        <label>Merk *<input name="brand" required placeholder="Toyota"></label>
        <label>Tipe / Model *<input name="model" required placeholder="Avanza FWD"></label>
        <label>Tahun<input name="year" inputmode="numeric" placeholder="2022"></label>
        <label>Transmisi<select name="transmission"><option value="">Pilih</option><option>Manual</option><option>AT / Matic</option><option>CVT</option><option>DCT</option></select></label>
        <label>Odometer<input name="odometer" placeholder="Contoh: 85.000 km"></label>
        </div></fieldset>
        <fieldset><legend>3. Pekerjaan / PKB</legend><div class="egmsm-form-grid">
        <label>Tanggal Masuk *<input type="date" name="intake_date" required value="<?php echo esc_attr(wp_date('Y-m-d'));?>"></label>
        <label>Target Selesai<input type="date" name="due_date"></label>
        <label>Teknisi<input name="technician" list="egms-tech-list" placeholder="Pilih / ketik nama"><datalist id="egms-tech-list"><?php foreach($techs as $tech):?><option value="<?php echo esc_attr($tech);?>"><?php endforeach;?></datalist></label>
        <label>Prioritas<select name="priority"><option value="normal">Normal</option><option value="tinggi">Tinggi</option><option value="rendah">Rendah</option></select></label>
        <label>Sistem<input name="system_type" placeholder="ABS / ECU / EPS / Wiring"></label>
        <label>Vendor Modul<input name="module_vendor" placeholder="ADVICS / Denso / Bosch"></label>
        <label>Kode Modul<input name="module_code" placeholder="Contoh: XF"></label>
        <label>Estimasi Waktu<input name="estimated_days" placeholder="Contoh: 4-5 hari"></label>
        </div>
        <label>Keluhan Customer *<textarea name="complaint" rows="4" required placeholder="Tuliskan keluhan utama kendaraan atau modul"></textarea></label>
        <label>Temuan Awal<textarea name="initial_findings" rows="4" placeholder="Kondisi awal, bekas repair, korosi, korsleting, dan lain-lain"></textarea></label>
        <label>Catatan Internal<textarea name="internal_notes" rows="3" placeholder="Catatan khusus untuk admin/teknisi"></textarea></label>
        </fieldset>
        <button class="egmsm-primary egmsm-save-pkb" type="submit">Simpan dan Buat PKB</button>
        </form></section></main><?php
    }

    public static function create_pkb(){
        if(!is_user_logged_in() || !self::is_admin()) wp_die('Akses admin diperlukan.');
        check_admin_referer('egms_mobile_create_pkb');
        global $wpdb; $t=self::tables();
        $name=sanitize_text_field(wp_unslash($_POST['customer_name']??''));
        $plate=strtoupper(sanitize_text_field(wp_unslash($_POST['plate_number']??'')));
        $brand=sanitize_text_field(wp_unslash($_POST['brand']??''));
        $model=sanitize_text_field(wp_unslash($_POST['model']??''));
        $complaint=sanitize_textarea_field(wp_unslash($_POST['complaint']??''));
        if(!$name || !$plate || !$brand || !$model || !$complaint) wp_die('Nama customer, nomor polisi, merk, model, dan keluhan wajib diisi.');
        $wa=sanitize_text_field(wp_unslash($_POST['whatsapp']??''));
        $workshop_name=sanitize_text_field(wp_unslash($_POST['workshop_name']??''));
        $customer_type=sanitize_key($_POST['customer_type']??'perorangan');
        $wpdb->query('START TRANSACTION');
        try {
        $customer_id=EGMS_Customers::resolve($name,$wa,$workshop_name,$customer_type,absint($_POST['customer_id']??0),sanitize_textarea_field(wp_unslash($_POST['address']??'')));
        $year=sanitize_text_field(wp_unslash($_POST['year']??''));
        $transmission=sanitize_text_field(wp_unslash($_POST['transmission']??''));
        $vehicle_id=(int)$wpdb->get_var($wpdb->prepare("SELECT id FROM {$t['vehicles']} WHERE REPLACE(UPPER(plate_number),' ','')=%s AND customer_id=%d AND COALESCE(brand,'')=%s AND COALESCE(model,'')=%s AND COALESCE(year,'')=%s AND COALESCE(transmission,'')=%s ORDER BY id DESC LIMIT 1",str_replace(' ','',$plate),$customer_id,$brand,$model,$year,$transmission));
        $vehicle_data=['customer_id'=>$customer_id,'plate_number'=>$plate,'brand'=>$brand,'model'=>$model,'year'=>$year,'transmission'=>$transmission];
        if(!$vehicle_id){
            $vehicle_data['vehicle_code']='VEH-TMP-'.bin2hex(random_bytes(8));
            $ok=$wpdb->insert($t['vehicles'],$vehicle_data); if(!$ok) throw new Exception('Gagal membuat kendaraan: '.$wpdb->last_error);
            $vehicle_id=(int)$wpdb->insert_id;
            $final_vehicle_code=sprintf('VEH-%04d',$vehicle_id);
            $ok=$wpdb->update($t['vehicles'],['vehicle_code'=>$final_vehicle_code],['id'=>$vehicle_id]);
            if($ok!==1) throw new Exception('Gagal menetapkan kode kendaraan unik: '.$wpdb->last_error);
        }
        $case_code='CASE-TMP-'.bin2hex(random_bytes(8));
        $intake=sanitize_text_field($_POST['intake_date']??wp_date('Y-m-d'));
        $case_data=['case_code'=>$case_code,'customer_id'=>$customer_id,'vehicle_id'=>$vehicle_id,'intake_date'=>$intake,'due_date'=>sanitize_text_field($_POST['due_date']??''),'technician'=>sanitize_text_field(wp_unslash($_POST['technician']??'')),'odometer'=>sanitize_text_field(wp_unslash($_POST['odometer']??'')),'system_type'=>sanitize_text_field(wp_unslash($_POST['system_type']??'')),'module_vendor'=>sanitize_text_field(wp_unslash($_POST['module_vendor']??'')),'module_code'=>sanitize_text_field(wp_unslash($_POST['module_code']??'')),'complaint'=>$complaint,'initial_findings'=>sanitize_textarea_field(wp_unslash($_POST['initial_findings']??'')),'internal_notes'=>sanitize_textarea_field(wp_unslash($_POST['internal_notes']??'')),'estimated_days'=>sanitize_text_field(wp_unslash($_POST['estimated_days']??'')),'status'=>'data_belum_lengkap','priority'=>sanitize_key($_POST['priority']??'normal'),'updated_at'=>current_time('mysql')];
        if(!$case_data['due_date']) $case_data['due_date']=null;
        $ok=$wpdb->insert($t['cases'],$case_data); if(!$ok) throw new Exception('Gagal membuat PKB: '.$wpdb->last_error);
        $case_id=(int)$wpdb->insert_id;
        $case_code=sprintf('CASE-%04d',$case_id);
        $ok=$wpdb->update($t['cases'],['case_code'=>$case_code],['id'=>$case_id]);
        if($ok!==1) throw new Exception('Gagal menetapkan kode PKB unik: '.$wpdb->last_error);
        $wpdb->insert($t['logs'],['case_id'=>$case_id,'status'=>'data_belum_lengkap','note'=>'PKB dibuat dari EGMS Mobile oleh admin.','actor'=>wp_get_current_user()->display_name]);
        if(class_exists('EGMS_DB') && method_exists('EGMS_DB','ensure_case_checks')) EGMS_DB::ensure_case_checks($case_id);
        $wpdb->query('COMMIT');
        } catch (Throwable $e) {
            $wpdb->query('ROLLBACK');
            wp_die('Pembuatan PKB dibatalkan, data baru tidak disimpan: '.esc_html($e->getMessage()));
        }
        do_action('egms_case_created',$case_id); // Only after successful PKB commit; never sends WhatsApp.
        wp_safe_redirect(self::mobile_url(['case_id'=>$case_id,'egms_msg'=>$case_code.' berhasil dibuat.'])); exit;
    }

    private static function case_detail($id){
        global $wpdb;$t=self::tables();
        $c=$wpdb->get_row($wpdb->prepare("SELECT c.*,cu.name customer_name,cu.whatsapp,cu.workshop_name,cu.customer_type,v.plate_number,v.brand,v.model,v.year,v.transmission FROM {$t['cases']} c LEFT JOIN {$t['customers']} cu ON c.customer_id=cu.id LEFT JOIN {$t['vehicles']} v ON c.vehicle_id=v.id WHERE c.id=%d",$id));
        if(!$c){echo '<main class="egmsm-main"><div class="egmsm-card">CASE tidak ditemukan.</div></main>';return;}
        $is_admin=self::is_admin();
        if(!$is_admin && !self::technician_matches($c->technician)){echo '<main class="egmsm-main"><div class="egmsm-card">CASE ini tidak ditugaskan kepada akun Anda.</div></main>';return;}
        $logs=$wpdb->get_results($wpdb->prepare("SELECT * FROM {$t['logs']} WHERE case_id=%d ORDER BY id DESC LIMIT 30",$id));
        $media=$wpdb->get_results($wpdb->prepare("SELECT * FROM {$t['media']} WHERE case_id=%d ORDER BY id DESC LIMIT 100",$id));
        $edit_info=$is_admin && !empty($_GET['edit_info']);
        $manage_photos=$is_admin && !empty($_GET['manage_photos']);
        $edit_photo_id=$is_admin ? absint($_GET['edit_photo']??0) : 0;
        $edit_photo=null;
        if($edit_photo_id){
            foreach($media as $media_item){
                if((int)$media_item->id===$edit_photo_id){$edit_photo=$media_item;break;}
            }
        }
        $photo_categories=[
            'modul'=>'Modul','pcb_sebelum'=>'PCB sebelum repair','pcb_sesudah'=>'PCB sesudah repair',
            'testing'=>'Testing','qc'=>'QC','kendaraan'=>'Kendaraan','lainnya'=>'Lainnya'
        ];
        $techs=[];
        if($is_admin){
            $techs=$wpdb->get_col("SELECT DISTINCT technician FROM {$t['cases']} WHERE technician IS NOT NULL AND technician<>'' ORDER BY technician");
            $users=get_users(['role__in'=>['egms_mechanic','egms_admin','egms_owner','administrator'],'orderby'=>'display_name','order'=>'ASC']);
            foreach($users as $u){
                $name=user_can($u,'egms_mechanic_access')?trim((string)get_user_meta($u->ID,'egms_technician_name',true)):'';
                if($name==='') $name=trim((string)$u->display_name);
                if($name!=='' && !in_array($name,$techs,true)) $techs[]=$name;
            }
            sort($techs,SORT_NATURAL|SORT_FLAG_CASE);
        }
        $module_label=trim($c->system_type.' '.$c->module_vendor.' '.$c->module_code);
        $customer_label=!empty($c->workshop_name)?trim($c->workshop_name.' · '.$c->customer_name):$c->customer_name;
        $vehicle_label=trim($c->brand.' '.$c->model.' '.$c->year);
        $intake_label=!empty($c->intake_date)?wp_date('d M Y',strtotime($c->intake_date)):'-';
        $due_label=!empty($c->due_date)?wp_date('d M Y',strtotime($c->due_date)):'Belum ditentukan';
        $priority_key=sanitize_key($c->priority?:'normal');
        $priority_labels=['tinggi'=>'Prioritas Tinggi','normal'=>'Prioritas Normal','rendah'=>'Prioritas Rendah'];
        $role_key=self::is_owner()?'owner':($is_admin?'admin':'mechanic');
        ?>
        <main class="egmsm-main egmsm-case-detail" data-egms-role="<?php echo esc_attr($role_key);?>"><a class="egmsm-back egmsm-case-back" href="<?php echo esc_url(self::mobile_url());?>">← Kembali ke Dashboard</a>
        <section class="egmsm-case-hero egmsm-case-overview priority-<?php echo esc_attr($priority_key);?>">
            <div class="egmsm-case-hero-main">
                <div class="egmsm-case-kicker"><span><?php echo esc_html($c->case_code);?></span><span class="egmsm-priority-pill is-<?php echo esc_attr($priority_key);?>"><?php echo esc_html($priority_labels[$priority_key]??'Prioritas Normal');?></span></div>
                <div class="egmsm-case-title-row"><div><h1><?php echo esc_html($c->plate_number);?></h1><p><?php echo esc_html($vehicle_label?:'Kendaraan belum dilengkapi');?></p></div><span class="status status-<?php echo esc_attr($c->status);?>"><?php echo esc_html(self::$statuses[$c->status]??$c->status);?></span></div>
                <?php if($is_admin):?>
                <div class="egms-case-approval-indicator" data-egms-case-approval-indicator
                    data-egms-case-approval-status="<?php echo esc_attr($c->approval_status); ?>">
                    <span>Persetujuan Estimasi:</span>
                    <strong data-egms-approval-label><?php echo esc_html(class_exists('EGMS_Estimate_Approval') ? EGMS_Estimate_Approval::approval_label($c->approval_status) : $c->approval_status); ?></strong>
                    <a href="#egms-estimate-approval" data-egms-open-panel>Lihat rincian →</a>
                </div>
                <?php endif;?>
                <div class="egmsm-case-meta-grid">
                    <div><span>Customer / Bengkel</span><strong><?php echo esc_html($customer_label?:'-');?></strong></div>
                    <div><span>Teknisi</span><strong><?php echo esc_html($c->technician?:'Belum ditentukan');?></strong></div>
                    <div><span>Tanggal Masuk</span><strong><?php echo esc_html($intake_label);?></strong></div>
                    <div><span>Target Selesai</span><strong><?php echo esc_html($due_label);?></strong></div>
                </div>
            </div>
        </section>
        <nav class="egmsm-quick-actions" aria-label="Urutan pengisian PKB">
            <a href="#egms-section-info" data-egms-open-panel><span>1</span><b>Informasi</b></a>
            <a href="#egms-section-photo-upload" data-egms-open-panel><span>2</span><b>Kirim Foto</b></a>
            <a href="#egms-sparepart" data-egms-open-panel><span>3</span><b>Biaya Pekerjaan</b></a>
            <?php if($is_admin):?>
            <a href="#egms-customer-tracking" data-egms-open-panel><span>5</span><b>Tracking</b></a>
            <a href="#egms-estimate-approval" data-egms-open-panel><span>6</span><b>Approval</b></a>
            <?php endif;?>
            <a href="#egms-section-progress" data-egms-open-panel><span>7</span><b>Update</b></a>
            <?php if($is_admin):?>
            <a href="#egms-wa-notification"><span>8</span><b>WA Manual</b></a>
            <a href="#egms-service-report" data-egms-open-panel><span>9</span><b>Bukti Servis</b></a>
            <a href="#egms-qr-pkb" data-egms-open-panel><span>10</span><b>QR PKB</b></a>
            <a href="#egms-warranty-return" data-egms-open-panel><span>11</span><b>Garansi</b></a>
            <?php endif;?>
            <a href="#egms-photo-gallery" data-egms-open-panel><span>12</span><b>Dokumentasi</b></a>
            <?php if($is_admin):?><a href="#egms-kasir" data-egms-open-panel><span>13</span><b>Kasir</b></a><?php endif;?>
        </nav>
        <?php if(class_exists('EGMS_Warranty_Returns')) EGMS_Warranty_Returns::mobile_case_panel($id,$c);?>
        <?php if(class_exists('EGMS_QR')) EGMS_QR::mobile_case_panel($id,$c);?>
        <?php if(class_exists('EGMS_Service_Report')) EGMS_Service_Report::mobile_case_panel($id,$c);?>
        <?php if(class_exists('EGMS_Customer_Tracking')) EGMS_Customer_Tracking::mobile_case_panel($id,$c);?>
        <?php if($edit_info):?>
        <section class="egmsm-card egmsm-info-edit" id="egms-section-info">
            <div class="egmsm-info-head"><div><h2>Edit Informasi Pekerjaan</h2><p>Perbaiki data customer, kendaraan, teknisi, modul, atau keluhan.</p></div></div>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php'));?>" class="egmsm-form">
                <input type="hidden" name="action" value="egms_mobile_update_case">
                <input type="hidden" name="case_id" value="<?php echo esc_attr($id);?>">
                <?php wp_nonce_field('egms_mobile_update_case_'.$id);?>
                <div class="egmsm-form-grid">
                    <label>Nama Customer *<input name="customer_name" required value="<?php echo esc_attr($c->customer_name);?>"></label>
                    <label>Jenis Customer<select name="customer_type"><option value="perorangan" <?php selected($c->customer_type,'perorangan');?>>Perorangan</option><option value="bengkel_rekanan" <?php selected($c->customer_type,'bengkel_rekanan');?>>Bengkel Rekanan</option><option value="belum_ditentukan" <?php selected($c->customer_type,'belum_ditentukan');?>>Belum ditentukan</option></select></label>
                    <label>Nama Bengkel<input name="workshop_name" value="<?php echo esc_attr($c->workshop_name);?>" placeholder="Isi jika customer dari bengkel"></label>
                    <label>Nomor WhatsApp<input name="whatsapp" value="<?php echo esc_attr($c->whatsapp);?>"></label>
                    <label>Nomor Polisi *<input name="plate_number" required value="<?php echo esc_attr($c->plate_number);?>" autocapitalize="characters"></label>
                    <label>Merk<input name="brand" value="<?php echo esc_attr($c->brand);?>"></label>
                    <label>Tipe / Model<input name="model" value="<?php echo esc_attr($c->model);?>"></label>
                    <label>Tahun<input name="year" value="<?php echo esc_attr($c->year);?>"></label>
                    <label>Transmisi<input name="transmission" value="<?php echo esc_attr($c->transmission);?>"></label>
                    <label>Tanggal Masuk *<input type="date" name="intake_date" required value="<?php echo esc_attr($c->intake_date);?>"></label>
                    <label>Teknisi<input name="technician" list="egms-edit-tech-list" value="<?php echo esc_attr($c->technician);?>" placeholder="Pilih / ketik nama"><datalist id="egms-edit-tech-list"><?php foreach($techs as $tech):?><option value="<?php echo esc_attr($tech);?>"><?php endforeach;?></datalist></label>
                    <label>Sistem<input name="system_type" value="<?php echo esc_attr($c->system_type);?>" placeholder="ABS / ECU / EPS / Wiring"></label>
                    <label>Vendor Modul<input name="module_vendor" value="<?php echo esc_attr($c->module_vendor);?>" placeholder="ADVICS / Denso / Bosch"></label>
                    <label>Kode Modul<input name="module_code" value="<?php echo esc_attr($c->module_code);?>" placeholder="Contoh: XF"></label>
                </div>
                <label>Keluhan *<textarea name="complaint" rows="5" required><?php echo esc_textarea($c->complaint);?></textarea></label>
                <div class="egmsm-action-row"><button class="egmsm-primary" type="submit">Simpan Perubahan</button><a class="egmsm-secondary" href="<?php echo esc_url(self::mobile_url(['case_id'=>$id]));?>">Batal</a></div>
            </form>
        </section>
        <?php else:?>
        <section class="egmsm-card egmsm-info" id="egms-section-info"><div class="egmsm-info-head"><h2>Informasi Pekerjaan</h2><?php if($is_admin):?><a class="egmsm-secondary egmsm-edit-button" href="<?php echo esc_url(self::mobile_url(['case_id'=>$id,'edit_info'=>1]));?>">✏️ Edit Informasi</a><?php endif;?></div><dl class="egmsm-job-info-grid"><div><dt>Customer / Bengkel</dt><dd><?php echo esc_html($customer_label?:'-');?></dd></div><div><dt>WhatsApp</dt><dd><?php echo esc_html($c->whatsapp?:'-');?></dd></div><div><dt>Teknisi</dt><dd><?php echo esc_html($c->technician?:'-');?></dd></div><div><dt>Sistem / Modul</dt><dd><?php echo esc_html($module_label?:'-');?></dd></div><div><dt>Transmisi</dt><dd><?php echo esc_html($c->transmission?:'-');?></dd></div><div class="is-wide"><dt>Keluhan Customer</dt><dd><?php echo nl2br(esc_html($c->complaint?:'-'));?></dd></div></dl></section>
        <?php endif;?>

        <?php if(class_exists('EGMS_Inventory')) EGMS_Inventory::mobile_case_panel($id);?>
        <?php if(class_exists('EGMS_Estimate_Approval')) EGMS_Estimate_Approval::mobile_case_panel($id);?>
        <?php if(class_exists('EGMS_WhatsApp_Notifications')) EGMS_WhatsApp_Notifications::mobile_case_panel($id);?>
        <?php if(class_exists('EGMS_Cashier')) EGMS_Cashier::mobile_case_panel($id,$c);?>

        <section class="egmsm-card egmsm-progress-panel" id="egms-section-progress"><h2>Update Laporan</h2><form method="post" action="<?php echo esc_url(admin_url('admin-post.php'));?>" class="egmsm-form"><input type="hidden" name="action" value="egms_mobile_progress"><input type="hidden" name="case_id" value="<?php echo esc_attr($id);?>"><?php wp_nonce_field('egms_mobile_progress_'.$id);?><label>Status<select name="status"><?php foreach(self::$statuses as $key=>$label):?><option value="<?php echo esc_attr($key);?>" <?php selected($c->status,$key);?>><?php echo esc_html($label);?></option><?php endforeach;?></select></label><label>Laporan / catatan<textarea name="note" rows="5" placeholder="Contoh: Jalur PCB sudah direpair, lanjut testing..."></textarea></label><button class="egmsm-primary">Simpan Laporan</button></form></section>

        <section class="egmsm-card egmsm-photo-upload-panel" id="egms-section-photo-upload"><h2>Kirim Foto</h2><form method="post" enctype="multipart/form-data" action="<?php echo esc_url(admin_url('admin-post.php'));?>" class="egmsm-form egmsm-photo-form"><input type="hidden" name="action" value="egms_mobile_photo"><input type="hidden" name="case_id" value="<?php echo esc_attr($id);?>"><?php wp_nonce_field('egms_mobile_photo_'.$id);?><label>Kategori<select name="category"><?php foreach($photo_categories as $category_key=>$category_label):?><option value="<?php echo esc_attr($category_key);?>"><?php echo esc_html($category_label);?></option><?php endforeach;?></select></label><div class="egmsm-photo-source"><span class="egmsm-photo-source-title">Pilih sumber foto</span><div class="egmsm-photo-source-grid"><label class="egmsm-photo-source-option egmsm-photo-camera"><span class="egmsm-photo-source-icon" aria-hidden="true">📷</span><strong>Ambil dari Kamera</strong><small>Foto langsung dengan kamera belakang</small><input type="file" name="case_file_camera" accept="image/*" capture="environment" data-egms-photo-input="camera"></label><label class="egmsm-photo-source-option egmsm-photo-gallery"><span class="egmsm-photo-source-icon" aria-hidden="true">🖼️</span><strong>Pilih dari Galeri</strong><small>Gunakan foto yang sudah tersimpan</small><input type="file" name="case_file_gallery" accept="image/*" data-egms-photo-input="gallery"></label></div><div class="egmsm-photo-preview" data-egms-photo-preview hidden><img alt="Preview foto yang dipilih"><div><strong data-egms-photo-preview-title>Foto siap diupload</strong><small data-egms-photo-preview-name></small></div></div></div><label>Keterangan<input name="caption" placeholder="Keterangan foto"></label><button class="egmsm-primary">Upload Foto</button></form></section>

        <?php if($edit_photo):?>
        <section class="egmsm-card egmsm-photo-edit-card" id="egms-photo-edit"><div class="egmsm-info-head"><div><h2>Edit Foto</h2><p>Ubah kategori atau keterangan foto.</p></div></div>
            <div class="egmsm-photo-edit-preview"><img src="<?php echo esc_url($edit_photo->file_url);?>" alt="" loading="lazy" decoding="async"></div>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php'));?>" class="egmsm-form">
                <input type="hidden" name="action" value="egms_mobile_update_photo"><input type="hidden" name="case_id" value="<?php echo esc_attr($id);?>"><input type="hidden" name="media_id" value="<?php echo esc_attr($edit_photo->id);?>"><?php wp_nonce_field('egms_mobile_update_photo_'.$id.'_'.$edit_photo->id);?>
                <label>Kategori<select name="category"><?php foreach($photo_categories as $category_key=>$category_label):?><option value="<?php echo esc_attr($category_key);?>" <?php selected($edit_photo->category,$category_key);?>><?php echo esc_html($category_label);?></option><?php endforeach;?></select></label>
                <label>Keterangan<input name="caption" value="<?php echo esc_attr($edit_photo->caption);?>" placeholder="Keterangan foto"></label>
                <div class="egmsm-action-row"><button class="egmsm-primary" type="submit">Simpan Foto</button><a class="egmsm-secondary" href="<?php echo esc_url(self::mobile_url(['case_id'=>$id,'manage_photos'=>1]));?>#egms-photo-gallery">Batal</a></div>
            </form>
        </section>
        <?php endif;?>

        <section class="egmsm-card" id="egms-photo-gallery"><div class="egmsm-info-head"><div><h2>Foto Dokumentasi</h2><?php if($manage_photos && $media):?><p>Centang foto yang salah, lalu tekan Hapus Foto Terpilih.</p><?php endif;?></div><?php if($is_admin && $media):?><?php if($manage_photos):?><a class="egmsm-secondary egmsm-edit-button" href="<?php echo esc_url(self::mobile_url(['case_id'=>$id]));?>#egms-photo-gallery">✓ Selesai</a><?php else:?><a class="egmsm-secondary egmsm-edit-button" href="<?php echo esc_url(self::mobile_url(['case_id'=>$id,'manage_photos'=>1]));?>#egms-photo-gallery">✏️ Edit Foto</a><?php endif;?><?php endif;?></div>
        <?php if(!$media):?><p>Belum ada foto.</p><?php elseif($manage_photos):?>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php'));?>" class="egmsm-photo-manage" onsubmit="return confirm('Hapus semua foto yang dicentang? Tindakan ini tidak dapat dibatalkan.');">
                <input type="hidden" name="action" value="egms_mobile_delete_photos"><input type="hidden" name="case_id" value="<?php echo esc_attr($id);?>"><?php wp_nonce_field('egms_mobile_delete_photos_'.$id);?>
                <div class="egmsm-gallery egmsm-gallery-manage"><?php foreach($media as $m):$photo_title=$photo_categories[$m->category]??str_replace('_',' ',$m->category);?><article class="egmsm-photo-item"><label class="egmsm-photo-check"><input type="checkbox" name="media_ids[]" value="<?php echo esc_attr($m->id);?>"><span>Pilih</span></label><button type="button" class="egmsm-photo-link egmsm-photo-view" data-photo-url="<?php echo esc_url($m->file_url);?>" data-photo-title="<?php echo esc_attr($photo_title);?>" data-photo-caption="<?php echo esc_attr($m->caption);?>"><img src="<?php echo esc_url($m->file_url);?>" alt="<?php echo esc_attr($photo_title);?>" loading="lazy" decoding="async" fetchpriority="low"><span><?php echo esc_html($photo_title);?></span></button><?php if(!empty($m->caption)):?><small class="egmsm-photo-caption"><?php echo esc_html($m->caption);?></small><?php endif;?><a class="egmsm-photo-edit-button" href="<?php echo esc_url(self::mobile_url(['case_id'=>$id,'manage_photos'=>1,'edit_photo'=>$m->id]));?>#egms-photo-edit">✏️ Edit</a></article><?php endforeach;?></div>
                <button class="egmsm-danger egmsm-delete-selected" type="submit">🗑️ Hapus Foto Terpilih</button>
            </form>
        <?php else:?><div class="egmsm-gallery"><?php foreach($media as $m):$photo_title=$photo_categories[$m->category]??str_replace('_',' ',$m->category);?><button type="button" class="egmsm-photo-view" data-photo-url="<?php echo esc_url($m->file_url);?>" data-photo-title="<?php echo esc_attr($photo_title);?>" data-photo-caption="<?php echo esc_attr($m->caption);?>"><img src="<?php echo esc_url($m->file_url);?>" alt="<?php echo esc_attr($photo_title);?>" loading="lazy" decoding="async" fetchpriority="low"><span><?php echo esc_html($photo_title);?></span></button><?php endforeach;?></div><?php endif;?></section>
        <div class="egmsm-photo-viewer" id="egmsPhotoViewer" hidden aria-hidden="true">
            <div class="egmsm-photo-viewer-toolbar"><button type="button" class="egmsm-photo-back" id="egmsPhotoBack">← Kembali ke PKB</button><strong id="egmsPhotoViewerTitle">Foto Dokumentasi</strong></div>
            <div class="egmsm-photo-viewer-stage"><img id="egmsPhotoViewerImage" src="" alt=""></div>
            <div class="egmsm-photo-viewer-caption" id="egmsPhotoViewerCaption" hidden></div>
        </div>
        <section class="egmsm-card egmsm-activity-panel" id="egms-section-activity"><h2>Riwayat Aktivitas</h2><div class="egmsm-timeline"><?php if(!$logs):?><p>Belum ada aktivitas.</p><?php endif;foreach($logs as $l):?><article><b><?php echo esc_html(self::$statuses[$l->status]??ucwords(str_replace('_',' ',$l->status)));?></b><p><?php echo nl2br(esc_html($l->note));?></p><small><?php echo esc_html($l->actor.' · '.$l->created_at);?></small></article><?php endforeach;?></div></section>
        <?php if($is_admin):?><section class="egmsm-card egmsm-danger-zone" id="egms-section-delete"><h2>Hapus PKB</h2><p>PKB, riwayat aktivitas, checklist, item pekerjaan, dan seluruh foto pada CASE ini akan dihapus permanen. Data master customer dan kendaraan tetap disimpan.</p><form method="post" action="<?php echo esc_url(admin_url('admin-post.php'));?>" onsubmit="return confirm('Yakin ingin menghapus <?php echo esc_js($c->case_code);?> secara permanen?');"><input type="hidden" name="action" value="egms_mobile_delete_case"><input type="hidden" name="case_id" value="<?php echo esc_attr($id);?>"><?php wp_nonce_field('egms_mobile_delete_case_'.$id);?><button class="egmsm-danger egmsm-delete-case" type="submit">🗑️ Hapus PKB <?php echo esc_html($c->case_code);?></button></form></section><?php endif;?>
        </main><?php
    }

    public static function update_case_info(){
        $id=absint($_POST['case_id']??0);
        if(!is_user_logged_in() || !self::is_admin()) wp_die('Akses admin diperlukan.');
        check_admin_referer('egms_mobile_update_case_'.$id);
        global $wpdb; $t=self::tables();
        $case=$wpdb->get_row($wpdb->prepare("SELECT id,customer_id,vehicle_id FROM {$t['cases']} WHERE id=%d",$id));
        if(!$case) wp_die('CASE tidak ditemukan.');
        $customer=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$t['customers']} WHERE id=%d",(int)$case->customer_id),ARRAY_A);
        $vehicle=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$t['vehicles']} WHERE id=%d",(int)$case->vehicle_id),ARRAY_A);
        if(!$customer || !$vehicle) wp_die('Data customer atau kendaraan tidak ditemukan.');

        $customer_name=sanitize_text_field(wp_unslash($_POST['customer_name']??''));
        $plate_number=strtoupper(preg_replace('/\s+/',' ',trim(sanitize_text_field(wp_unslash($_POST['plate_number']??'')))));
        $complaint=sanitize_textarea_field(wp_unslash($_POST['complaint']??''));
        if(!$customer_name || !$plate_number || !$complaint) wp_die('Nama customer, nomor polisi, dan keluhan wajib diisi.');

        $customer_data=[
            'name'=>$customer_name,
            'customer_type'=>sanitize_key($_POST['customer_type']??($customer['customer_type']?:'perorangan')),
            'workshop_name'=>sanitize_text_field(wp_unslash($_POST['workshop_name']??'')),
            'whatsapp'=>sanitize_text_field(wp_unslash($_POST['whatsapp']??'')),
            'address'=>$customer['address']??'',
            'notes'=>$customer['notes']??''
        ];
        $vehicle_data=[
            'plate_number'=>$plate_number,
            'brand'=>sanitize_text_field(wp_unslash($_POST['brand']??'')),
            'model'=>sanitize_text_field(wp_unslash($_POST['model']??'')),
            'year'=>sanitize_text_field(wp_unslash($_POST['year']??'')),
            'transmission'=>sanitize_text_field(wp_unslash($_POST['transmission']??'')),
            'vin'=>$vehicle['vin']??'',
            'engine_number'=>$vehicle['engine_number']??'',
            'color'=>$vehicle['color']??''
        ];
        $intake_date=sanitize_text_field(wp_unslash($_POST['intake_date']??''));
        $intake_obj=$intake_date!==''?DateTimeImmutable::createFromFormat('!Y-m-d',$intake_date,wp_timezone()):false;
        if(!$intake_obj || $intake_obj->format('Y-m-d')!==$intake_date) wp_die('Tanggal masuk tidak valid.');

        $case_data=[
            'intake_date'=>$intake_date,
            'technician'=>sanitize_text_field(wp_unslash($_POST['technician']??'')),
            'system_type'=>sanitize_text_field(wp_unslash($_POST['system_type']??'')),
            'module_vendor'=>sanitize_text_field(wp_unslash($_POST['module_vendor']??'')),
            'module_code'=>sanitize_text_field(wp_unslash($_POST['module_code']??'')),
            'complaint'=>$complaint,
            'updated_at'=>current_time('mysql')
        ];

        $customer_changed=false;
        foreach(['name','customer_type','workshop_name','whatsapp'] as $field){
            if((string)($customer[$field]??'')!==(string)$customer_data[$field]){$customer_changed=true;break;}
        }
        $vehicle_changed=false;
        foreach(['plate_number','brand','model','year','transmission'] as $field){
            if((string)($vehicle[$field]??'')!==(string)$vehicle_data[$field]){$vehicle_changed=true;break;}
        }

        $wpdb->query('START TRANSACTION');
        try{
            $customer_id=(int)$case->customer_id;
            $vehicle_id=(int)$case->vehicle_id;
            $customer_refs=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$t['cases']} WHERE customer_id=%d",$customer_id));
            $vehicle_refs=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$t['cases']} WHERE vehicle_id=%d",$vehicle_id));
            $customer_cloned=false;

            if($customer_changed){
                if($customer_refs>1){
                    $insert_customer=$customer_data;
                    $insert_customer['customer_code']=class_exists('EGMS_DB')?EGMS_DB::next_code('customers','CUS'):sprintf('CUS-%04d',((int)$wpdb->get_var("SELECT MAX(id) FROM {$t['customers']}"))+1);
                    if($wpdb->insert($t['customers'],$insert_customer)===false) throw new Exception($wpdb->last_error?:'Gagal memisahkan data customer.');
                    $customer_id=(int)$wpdb->insert_id;
                    $customer_cloned=true;
                }elseif($wpdb->update($t['customers'],$customer_data,['id'=>$customer_id])===false){
                    throw new Exception($wpdb->last_error?:'Gagal memperbarui customer.');
                }
            }

            $vehicle_data['customer_id']=$customer_id;
            if($vehicle_changed || $customer_cloned){
                if($vehicle_refs>1){
                    $insert_vehicle=$vehicle_data;
                    $insert_vehicle['vehicle_code']=class_exists('EGMS_DB')?EGMS_DB::next_code('vehicles','VEH'):sprintf('VEH-%04d',((int)$wpdb->get_var("SELECT MAX(id) FROM {$t['vehicles']}"))+1);
                    if($wpdb->insert($t['vehicles'],$insert_vehicle)===false) throw new Exception($wpdb->last_error?:'Gagal memisahkan data kendaraan.');
                    $vehicle_id=(int)$wpdb->insert_id;
                }elseif($wpdb->update($t['vehicles'],$vehicle_data,['id'=>$vehicle_id])===false){
                    throw new Exception($wpdb->last_error?:'Gagal memperbarui kendaraan.');
                }
            }

            $case_data['customer_id']=$customer_id;
            $case_data['vehicle_id']=$vehicle_id;
            if($wpdb->update($t['cases'],$case_data,['id'=>$id])===false) throw new Exception($wpdb->last_error?:'Gagal memperbarui PKB.');
            $wpdb->insert($t['logs'],['case_id'=>$id,'status'=>'informasi_diperbarui','note'=>'Informasi customer, kendaraan, tanggal masuk, dan pekerjaan diperbarui khusus untuk PKB ini.','actor'=>wp_get_current_user()->display_name]);
            $wpdb->query('COMMIT');
        }catch(Throwable $e){
            $wpdb->query('ROLLBACK');
            wp_die('Gagal menyimpan perubahan: '.esc_html($e->getMessage()));
        }
        wp_safe_redirect(self::mobile_url(['case_id'=>$id,'egms_msg'=>'Informasi PKB berhasil diperbarui tanpa mengubah PKB lainnya.']));
        exit;
    }

    public static function save_progress(){
        $id=absint($_POST['case_id']??0);if(!is_user_logged_in()||!self::can_access_case($id))wp_die('CASE ini tidak ditugaskan kepada akun Anda.');check_admin_referer('egms_mobile_progress_'.$id);
        $status=sanitize_key($_POST['status']??'');if(!isset(self::$statuses[$status]))wp_die('Status tidak valid.');$note=sanitize_textarea_field(wp_unslash($_POST['note']??''));
        global $wpdb;$t=self::tables();
        $old_status=$wpdb->get_var($wpdb->prepare("SELECT status FROM {$t['cases']} WHERE id=%d",$id));
        if($old_status===null) wp_die('PKB tidak ditemukan.');
        $saved=$wpdb->update($t['cases'],['status'=>$status,'updated_at'=>current_time('mysql')],['id'=>$id]);
        if($saved===false) wp_die('Status gagal disimpan. Silakan coba lagi.');
        $wpdb->insert($t['logs'],['case_id'=>$id,'status'=>$status,'note'=>$note?:'Status diperbarui dari EGMS Mobile.','actor'=>wp_get_current_user()->display_name]);
        if((string)$old_status!==$status) do_action('egms_case_status_changed',$id,(string)$old_status,$status);
        wp_safe_redirect(self::mobile_url(['case_id'=>$id,'egms_msg'=>'Laporan berhasil disimpan.']));exit;
    }
    public static function upload_photo(){
        $id=absint($_POST['case_id']??0);if(!is_user_logged_in()||!self::can_access_case($id))wp_die('CASE ini tidak ditugaskan kepada akun Anda.');check_admin_referer('egms_mobile_photo_'.$id);
        $photo_file=null;
        foreach(['case_file_camera','case_file_gallery','case_file'] as $photo_field){
            if(!empty($_FILES[$photo_field]['name'])){$photo_file=$_FILES[$photo_field];break;}
        }
        if(!$photo_file)wp_die('Tidak ada foto. Pilih Ambil dari Kamera atau Pilih dari Galeri.');
        require_once ABSPATH.'wp-admin/includes/file.php';$upload=wp_handle_upload($photo_file,['test_form'=>false,'mimes'=>['jpg|jpeg|jpe'=>'image/jpeg','png'=>'image/png','webp'=>'image/webp','heic'=>'image/heic']]);if(isset($upload['error']))wp_die('Upload gagal: '.esc_html($upload['error']));
        self::optimize_uploaded_image($upload['file']??'',sanitize_text_field($upload['type']??''));
        global $wpdb;$t=self::tables();$wpdb->insert($t['media'],['case_id'=>$id,'file_url'=>esc_url_raw($upload['url']),'file_type'=>sanitize_text_field($upload['type']),'category'=>sanitize_key($_POST['category']??'lainnya'),'caption'=>sanitize_text_field(wp_unslash($_POST['caption']??'')),'uploaded_by'=>wp_get_current_user()->display_name]);$wpdb->insert($t['logs'],['case_id'=>$id,'status'=>'dokumentasi','note'=>'Foto dokumentasi diunggah dari EGMS Mobile.','actor'=>wp_get_current_user()->display_name]);
        wp_safe_redirect(self::mobile_url(['case_id'=>$id,'egms_msg'=>'Foto berhasil diunggah.']));exit;
    }
    public static function update_photo(){
        $case_id=absint($_POST['case_id']??0);
        $media_id=absint($_POST['media_id']??0);
        if(!is_user_logged_in() || !self::is_admin()) wp_die('Akses admin diperlukan.');
        check_admin_referer('egms_mobile_update_photo_'.$case_id.'_'.$media_id);
        global $wpdb; $t=self::tables();
        $media=$wpdb->get_row($wpdb->prepare("SELECT id FROM {$t['media']} WHERE id=%d AND case_id=%d",$media_id,$case_id));
        if(!$media) wp_die('Foto tidak ditemukan pada CASE ini.');
        $allowed_categories=['modul','pcb_sebelum','pcb_sesudah','testing','qc','kendaraan','lainnya'];
        $category=sanitize_key($_POST['category']??'lainnya');
        if(!in_array($category,$allowed_categories,true)) $category='lainnya';
        $caption=sanitize_text_field(wp_unslash($_POST['caption']??''));
        $ok=$wpdb->update($t['media'],['category'=>$category,'caption'=>$caption],['id'=>$media_id,'case_id'=>$case_id]);
        if($ok===false) wp_die('Gagal memperbarui foto: '.esc_html($wpdb->last_error));
        $wpdb->insert($t['logs'],['case_id'=>$case_id,'status'=>'dokumentasi','note'=>'Kategori atau keterangan foto diperbarui oleh admin.','actor'=>wp_get_current_user()->display_name]);
        wp_safe_redirect(self::mobile_url(['case_id'=>$case_id,'manage_photos'=>1,'egms_msg'=>'Informasi foto berhasil diperbarui.']).'#egms-photo-gallery');
        exit;
    }

    public static function delete_photos(){
        $case_id=absint($_POST['case_id']??0);
        if(!is_user_logged_in() || !self::is_admin()) wp_die('Akses admin diperlukan.');
        check_admin_referer('egms_mobile_delete_photos_'.$case_id);
        $media_ids=array_values(array_unique(array_filter(array_map('absint',(array)($_POST['media_ids']??[])))));
        if(!$media_ids) wp_die('Centang minimal satu foto yang ingin dihapus.');
        global $wpdb; $t=self::tables();
        $placeholders=implode(',',array_fill(0,count($media_ids),'%d'));
        $query=$wpdb->prepare("SELECT id,file_url FROM {$t['media']} WHERE case_id=%d AND id IN ($placeholders)",array_merge([$case_id],$media_ids));
        $rows=$wpdb->get_results($query);
        if(!$rows) wp_die('Foto yang dipilih tidak ditemukan pada CASE ini.');
        $valid_ids=array_map('intval',wp_list_pluck($rows,'id'));
        $valid_placeholders=implode(',',array_fill(0,count($valid_ids),'%d'));
        $delete_query=$wpdb->prepare("DELETE FROM {$t['media']} WHERE case_id=%d AND id IN ($valid_placeholders)",array_merge([$case_id],$valid_ids));
        $deleted=$wpdb->query($delete_query);
        if($deleted===false) wp_die('Gagal menghapus foto: '.esc_html($wpdb->last_error));
        foreach($rows as $row) self::delete_local_upload($row->file_url);
        $count=(int)$deleted;
        $wpdb->insert($t['logs'],['case_id'=>$case_id,'status'=>'dokumentasi','note'=>$count.' foto dokumentasi dihapus oleh admin.','actor'=>wp_get_current_user()->display_name]);
        wp_safe_redirect(self::mobile_url(['case_id'=>$case_id,'manage_photos'=>1,'egms_msg'=>$count.' foto berhasil dihapus.']).'#egms-photo-gallery');
        exit;
    }

    public static function delete_case(){
        $case_id=absint($_POST['case_id']??0);
        if(!is_user_logged_in() || !self::is_admin()) wp_die('Akses admin diperlukan.');
        check_admin_referer('egms_mobile_delete_case_'.$case_id);
        global $wpdb; $t=self::tables();
        $case=$wpdb->get_row($wpdb->prepare("SELECT id,case_code FROM {$t['cases']} WHERE id=%d",$case_id));
        if(!$case) wp_die('PKB tidak ditemukan.');
        $media=$wpdb->get_results($wpdb->prepare("SELECT file_url FROM {$t['media']} WHERE case_id=%d",$case_id));
        $wpdb->query('START TRANSACTION');
        $ok=true;
        if(class_exists('EGMS_Cashier') && !EGMS_Cashier::delete_case_data($case_id)) $ok=false;
        if($ok && class_exists('EGMS_Warranty_Returns') && !EGMS_Warranty_Returns::delete_case_links($case_id)) $ok=false;
        foreach(['media','logs','checks','items','qr_tokens'] as $table_key){
            $result=$wpdb->delete($t[$table_key],['case_id'=>$case_id],['%d']);
            if($result===false){$ok=false;break;}
        }
        if($ok){
            $result=$wpdb->delete($t['cases'],['id'=>$case_id],['%d']);
            if($result===false || $result===0) $ok=false;
        }
        if(!$ok){
            $error=$wpdb->last_error;
            $wpdb->query('ROLLBACK');
            wp_die('Gagal menghapus PKB: '.esc_html($error?:'Kesalahan database.'));
        }
        $wpdb->query('COMMIT');
        foreach($media as $row) self::delete_local_upload($row->file_url);
        wp_safe_redirect(self::mobile_url(['egms_msg'=>$case->case_code.' berhasil dihapus permanen.']));
        exit;
    }

    private static function optimize_uploaded_image($file_path,$mime_type=''){
        $file_path=(string)$file_path;
        if($file_path==='' || !is_file($file_path) || strpos((string)$mime_type,'image/')!==0) return false;
        require_once ABSPATH.'wp-admin/includes/image.php';
        $editor=wp_get_image_editor($file_path);
        if(is_wp_error($editor)) return false;
        $size=$editor->get_size();
        if(!empty($size['width']) && !empty($size['height']) && ($size['width']>1600 || $size['height']>1600)){
            $editor->resize(1600,1600,false);
        }
        if(method_exists($editor,'set_quality')) $editor->set_quality(82);
        $saved=$editor->save($file_path);
        return !is_wp_error($saved);
    }

    private static function delete_local_upload($file_url){
        $file_url=(string)$file_url;
        if($file_url==='') return false;
        $uploads=wp_upload_dir();
        $baseurl=rtrim((string)$uploads['baseurl'],'/');
        $basedir=wp_normalize_path((string)$uploads['basedir']);
        if(strpos($file_url,$baseurl.'/')!==0) return false;
        $relative=ltrim(rawurldecode(substr($file_url,strlen($baseurl))),'/');
        $path=wp_normalize_path($basedir.'/'.$relative);
        if(strpos($path,$basedir.'/')!==0 || !is_file($path)) return false;
        return wp_delete_file($path);
    }

    public static function logout(){check_admin_referer('egms_mobile_logout');wp_logout();wp_safe_redirect(home_url('/egms-mobile/'));exit;}

    public static function manifest_routes(){add_rewrite_rule('^egms-mobile-manifest\.json$','index.php?egms_mobile_manifest=1','top');add_rewrite_rule('^egms-mobile-sw\.js$','index.php?egms_mobile_sw=1','top');}
    public static function serve_pwa_files(){
        if(get_query_var('egms_mobile_manifest')){header('Content-Type: application/manifest+json');echo wp_json_encode(['name'=>'EGMS Mobile','short_name'=>'EGMS','start_url'=>home_url('/egms-mobile/'),'scope'=>home_url('/'),'display'=>'standalone','background_color'=>'#0f172a','theme_color'=>'#1d4ed8','icons'=>[['src'=>EGMS_URL.'assets/icon-192.png?v=5-9-2','sizes'=>'192x192','type'=>'image/png'],['src'=>EGMS_URL.'assets/icon-512.png?v=5-9-2','sizes'=>'512x512','type'=>'image/png']]]);exit;}
        if(get_query_var('egms_mobile_sw')){header('Content-Type: application/javascript');echo "self.addEventListener('install',e=>self.skipWaiting());self.addEventListener('activate',e=>e.waitUntil(clients.claim()));self.addEventListener('fetch',e=>{});";exit;}
    }
    public static function pwa_head(){if(!is_page('egms-mobile'))return;echo '<link rel="manifest" href="'.esc_url(home_url('/egms-mobile-manifest.json')).'"><meta name="theme-color" content="#1d4ed8"><meta name="mobile-web-app-capable" content="yes"><meta name="apple-mobile-web-app-capable" content="yes">';}
}
