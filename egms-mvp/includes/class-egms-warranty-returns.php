<?php
if (!defined('ABSPATH')) exit;

/**
 * Klaim garansi dan kendaraan kembali.
 * Setiap kunjungan kembali dibuat sebagai PKB baru dan ditautkan ke PKB asal,
 * sehingga riwayat pekerjaan, usia garansi, dan keputusan garansi tetap dapat dilacak.
 */
class EGMS_Warranty_Returns {
    private static $return_types = [
        'warranty_claim' => 'Klaim Garansi',
        'vehicle_return' => 'Kendaraan Kembali',
    ];

    private static $decisions = [
        'pending'  => 'Menunggu Keputusan',
        'covered'  => 'Ditanggung Garansi',
        'partial'  => 'Garansi Sebagian',
        'rejected' => 'Tidak Ditanggung',
        'paid'     => 'Pekerjaan Berbayar',
    ];

    public static function init(){
        add_action('admin_post_egms_create_vehicle_return',[__CLASS__,'create_vehicle_return']);
        add_action('admin_post_egms_update_warranty_decision',[__CLASS__,'update_decision']);
    }

    public static function activate(){
        global $wpdb;
        $t=self::tables();
        $charset=$wpdb->get_charset_collate();
        require_once ABSPATH.'wp-admin/includes/upgrade.php';
        dbDelta("CREATE TABLE {$t['returns']} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            original_case_id BIGINT UNSIGNED NOT NULL,
            return_case_id BIGINT UNSIGNED NOT NULL,
            vehicle_id BIGINT UNSIGNED NOT NULL,
            return_type VARCHAR(30) NOT NULL DEFAULT 'vehicle_return',
            returned_at DATE NOT NULL,
            warranty_state_at_return VARCHAR(30) NOT NULL DEFAULT 'unset',
            warranty_until_snapshot DATE NULL,
            decision VARCHAR(30) NOT NULL DEFAULT 'pending',
            decision_note TEXT NULL,
            created_by VARCHAR(100) NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY(id),
            UNIQUE KEY return_case_id(return_case_id),
            KEY original_case_id(original_case_id),
            KEY vehicle_id(vehicle_id),
            KEY return_type(return_type),
            KEY returned_at(returned_at),
            KEY decision(decision)
        ) $charset;");
    }

    private static function tables(){
        if(class_exists('EGMS_DB')) return EGMS_DB::tables();
        global $wpdb;
        return [
            'customers'=>$wpdb->prefix.'egms_customers','vehicles'=>$wpdb->prefix.'egms_vehicles',
            'cases'=>$wpdb->prefix.'egms_cases','logs'=>$wpdb->prefix.'egms_case_logs',
            'returns'=>$wpdb->prefix.'egms_warranty_returns'
        ];
    }

    private static function can_manage(){
        return current_user_can('egms_admin_access');
    }

    private static function mobile_url($args=[]){
        return add_query_arg($args,home_url('/egms-mobile/'));
    }

    private static function valid_date($value){
        $value=sanitize_text_field(wp_unslash((string)$value));
        if($value==='') return '';
        $date=DateTimeImmutable::createFromFormat('Y-m-d',$value,wp_timezone());
        return ($date && $date->format('Y-m-d')===$value)?$value:'';
    }

    private static function format_date($date){
        if(!$date) return '-';
        $ts=strtotime((string)$date);
        return $ts?wp_date('d/m/Y',$ts):'-';
    }

    private static function return_label($type){
        return self::$return_types[$type]??ucwords(str_replace('_',' ',(string)$type));
    }

    private static function decision_label($decision){
        return self::$decisions[$decision]??ucwords(str_replace('_',' ',(string)$decision));
    }

    private static function warranty_state_label($state){
        $labels=[
            'active'=>'Garansi aktif saat kembali',
            'expired'=>'Garansi sudah berakhir saat kembali',
            'pending'=>'Garansi menunggu tanggal selesai',
            'unset'=>'Garansi belum ditetapkan',
        ];
        return $labels[$state]??'Status garansi tidak diketahui';
    }

    private static function warranty_state_at($case,$date){
        $date=self::valid_date($date)?:wp_date('Y-m-d');
        $until=trim((string)($case->warranty_until??''));
        if($until!=='') return $date<=$until?'active':'expired';
        if((int)($case->warranty_days??0)>0) return 'pending';
        return 'unset';
    }

    public static function mobile($screen='returns'){
        if(!self::can_manage()){
            echo '<main class="egmsm-main"><section class="egmsm-card"><h2>Akses klaim garansi hanya untuk Owner/Admin.</h2></section></main>';
            return;
        }
        self::mobile_dashboard();
    }

    private static function nav(){ ?>
        <nav class="egmsm-role-nav egmsm-stock-nav">
            <?php if(current_user_can('egms_owner_access')):?><a href="<?php echo esc_url(self::mobile_url(['screen'=>'owner']));?>">Owner Dashboard</a><?php endif;?>
            <a href="<?php echo esc_url(self::mobile_url(['screen'=>'jobs']));?>">PKB</a>
            <a class="active" href="<?php echo esc_url(self::mobile_url(['screen'=>'returns']));?>">Garansi &amp; Kembali</a>
            <a href="<?php echo esc_url(self::mobile_url(['screen'=>'inventory']));?>">Stok</a>
            <a href="<?php echo esc_url(self::mobile_url(['screen'=>'suppliers']));?>">Supplier</a>
            <a href="<?php echo esc_url(self::mobile_url(['screen'=>'purchases']));?>">Pembelian</a>
            <a href="<?php echo esc_url(self::mobile_url(['screen'=>'cashier']));?>">Kasir</a>
        </nav><?php
    }

    /**
     * Kunjungan kembali adalah data klaim, BUKAN sumber data seluruh garansi.
     * Snapshot status saat kembali sengaja dipertahankan untuk audit historis.
     */
    private static function dashboard_rows($filter,$q){
        global $wpdb;$t=self::tables();
        $where='1=1';$args=[];
        if(in_array($filter,['warranty_claim','vehicle_return'],true)){$where.=' AND r.return_type=%s';$args[]=$filter;}
        elseif($filter==='pending'){$where.=" AND r.decision='pending'";}
        if($q!==''){
            $like='%'.$wpdb->esc_like($q).'%';
            $where.=' AND (rc.case_code LIKE %s OR oc.case_code LIKE %s OR v.plate_number LIKE %s OR v.brand LIKE %s OR v.model LIKE %s OR cu.name LIKE %s OR cu.workshop_name LIKE %s OR rc.complaint LIKE %s OR rc.system_type LIKE %s OR rc.module_vendor LIKE %s OR rc.module_code LIKE %s)';
            for($i=0;$i<11;$i++)$args[]=$like;
        }
        $sql="SELECT r.*,rc.case_code return_case_code,rc.status return_status,rc.complaint return_complaint,rc.technician,rc.system_type,rc.module_vendor,rc.module_code,
            oc.case_code original_case_code,oc.warranty_until original_warranty_until,
            v.plate_number,v.brand,v.model,v.year,cu.name customer_name,cu.workshop_name
            FROM {$t['returns']} r
            LEFT JOIN {$t['cases']} rc ON rc.id=r.return_case_id
            LEFT JOIN {$t['cases']} oc ON oc.id=r.original_case_id
            LEFT JOIN {$t['vehicles']} v ON v.id=r.vehicle_id
            LEFT JOIN {$t['customers']} cu ON cu.id=rc.customer_id
            WHERE $where ORDER BY r.returned_at DESC,r.id DESC LIMIT 300";
        return $args?$wpdb->get_results($wpdb->prepare($sql,$args)):$wpdb->get_results($sql);
    }

    /** Sumber garansi sama dengan QR PKB: egms_cases.warranty_until/warranty_days. */
    private static function valid_until_sql(){
        return "(c.warranty_until IS NOT NULL AND c.warranty_until <> '0000-00-00')";
    }

    private static function warranty_rows($filter,$q,$today,$soon_until){
        global $wpdb;$t=self::tables();
        $has_until=self::valid_until_sql();
        $where="($has_until OR COALESCE(c.warranty_days,0)>0)";
        $args=[];
        if($filter==='active'){$where.=" AND $has_until AND c.warranty_until >= %s";$args[]=$today;}
        elseif($filter==='expired'){$where.=" AND $has_until AND c.warranty_until < %s";$args[]=$today;}
        elseif($filter==='expiring'){$where.=" AND $has_until AND c.warranty_until BETWEEN %s AND %s";$args[]=$today;$args[]=$soon_until;}
        elseif($filter==='waiting'){$where.=" AND NOT $has_until AND COALESCE(c.warranty_days,0)>0";}
        if($q!==''){
            $like='%'.$wpdb->esc_like($q).'%';
            $where.=' AND (c.case_code LIKE %s OR v.plate_number LIKE %s OR v.brand LIKE %s OR v.model LIKE %s OR cu.name LIKE %s OR cu.workshop_name LIKE %s OR c.complaint LIKE %s OR c.system_type LIKE %s OR c.module_vendor LIKE %s OR c.module_code LIKE %s)';
            for($i=0;$i<10;$i++) $args[]=$like;
        }
        // Dahulukan garansi aktif yang paling dekat jatuh tempo.
        // Untuk Semua, status menunggu tanggal selesai menyusul, baru garansi lama.
        if($filter==='active'||$filter==='expiring') $order='c.warranty_until ASC,c.id DESC';
        elseif($filter==='expired') $order='c.warranty_until DESC,c.id DESC';
        elseif($filter==='waiting') $order='c.intake_date DESC,c.id DESC';
        else {
            $order="CASE WHEN $has_until AND c.warranty_until >= %s THEN 0 WHEN NOT $has_until THEN 1 ELSE 2 END, c.warranty_until ASC, c.id DESC";
            $args[]=$today;
        }
        $sql="SELECT c.id,c.case_code,c.intake_date,c.completion_date,c.warranty_days,c.warranty_until,c.status,c.system_type,c.module_vendor,c.module_code,c.complaint,
            v.plate_number,v.brand,v.model,v.year,cu.name customer_name,cu.workshop_name
            FROM {$t['cases']} c
            LEFT JOIN {$t['vehicles']} v ON v.id=c.vehicle_id
            LEFT JOIN {$t['customers']} cu ON cu.id=c.customer_id
            WHERE $where ORDER BY $order LIMIT 300";
        return $args?$wpdb->get_results($wpdb->prepare($sql,$args)):$wpdb->get_results($sql);
    }

    /** Status dihitung hari ini, tidak disalin ke database dan tidak mengubah PKB. */
    private static function warranty_current_state($case,$today){
        $until=trim((string)($case->warranty_until??''));
        if($until!=='' && $until!=='0000-00-00'){
            $date=DateTimeImmutable::createFromFormat('!Y-m-d',$until,wp_timezone());
            if($date && $date->format('Y-m-d')===$until){
                $start=DateTimeImmutable::createFromFormat('!Y-m-d',$today,wp_timezone());
                $remaining=(int)$start->diff($date)->format('%r%a');
                return $remaining>=0
                    ?['key'=>'active','label'=>'Garansi aktif','detail'=>$remaining===0?'Berakhir hari ini':'Tersisa '.$remaining.' hari','remaining'=>$remaining]
                    :['key'=>'expired','label'=>'Garansi berakhir','detail'=>'Lewat '.abs($remaining).' hari','remaining'=>$remaining];
            }
        }
        if((int)($case->warranty_days??0)>0){
            return ['key'=>'pending','label'=>'Menunggu tanggal selesai','detail'=>(int)$case->warranty_days.' hari (belum dimulai)','remaining'=>null];
        }
        return ['key'=>'unset','label'=>'Garansi belum ditetapkan','detail'=>'-','remaining'=>null];
    }

    private static function dashboard_summary($today,$soon_until){
        global $wpdb;$t=self::tables();$has_until=self::valid_until_sql();
        $cases_sql="SELECT
            SUM(CASE WHEN $has_until OR COALESCE(c.warranty_days,0)>0 THEN 1 ELSE 0 END) total_warranty,
            SUM(CASE WHEN $has_until AND c.warranty_until >= %s THEN 1 ELSE 0 END) active_warranty,
            SUM(CASE WHEN $has_until AND c.warranty_until < %s THEN 1 ELSE 0 END) expired_warranty,
            SUM(CASE WHEN $has_until AND c.warranty_until BETWEEN %s AND %s THEN 1 ELSE 0 END) expiring_warranty,
            SUM(CASE WHEN NOT $has_until AND COALESCE(c.warranty_days,0)>0 THEN 1 ELSE 0 END) waiting_warranty
            FROM {$t['cases']} c";
        $cases=$wpdb->get_row($wpdb->prepare($cases_sql,[$today,$today,$today,$soon_until]));
        $returns=$wpdb->get_row("SELECT COUNT(*) total,SUM(return_type='warranty_claim') claims,SUM(return_type='vehicle_return') vehicle_returns,SUM(decision='pending') pending FROM {$t['returns']}");
        return (object)[
            'total_warranty'=>(int)($cases->total_warranty??0),
            'active_warranty'=>(int)($cases->active_warranty??0),
            'expired_warranty'=>(int)($cases->expired_warranty??0),
            'expiring_warranty'=>(int)($cases->expiring_warranty??0),
            'waiting_warranty'=>(int)($cases->waiting_warranty??0),
            'total'=>(int)($returns->total??0),
            'claims'=>(int)($returns->claims??0),
            'vehicle_returns'=>(int)($returns->vehicle_returns??0),
            'pending'=>(int)($returns->pending??0),
        ];
    }

    private static function mobile_dashboard(){
        $filter=sanitize_key($_GET['filter']??'all');
        $warranty_filters=['all','active','expired','expiring','waiting'];
        $return_filters=['all','warranty_claim','vehicle_return','pending'];
        $valid_filters=['all','active','expired','expiring','waiting','warranty_claim','vehicle_return','pending'];
        if(!in_array($filter,$valid_filters,true)) $filter='all';
        $q=isset($_GET['q'])?sanitize_text_field(wp_unslash($_GET['q'])):'';
        $today=wp_date('Y-m-d');
        $soon_until=(new DateTimeImmutable($today,wp_timezone()))->modify('+30 days')->format('Y-m-d');
        $cases=in_array($filter,$warranty_filters,true)?self::warranty_rows($filter,$q,$today,$soon_until):[];
        $returns=in_array($filter,$return_filters,true)?self::dashboard_rows($filter,$q):[];
        $summary=self::dashboard_summary($today,$soon_until);
        ?>
        <main class="egmsm-main egmsm-returns-main">
            <?php self::nav();?>
            <section class="egmsm-returns-hero"><div><span>🛡️ GARANSI &amp; KENDARAAN KEMBALI</span><h1>Monitoring Garansi PKB</h1><p>Garansi ditampilkan langsung dari data PKB (sama seperti QR), sedangkan klaim dan kendaraan kembali dicatat sebagai riwayat terpisah.</p></div></section>
            <section class="egmsm-returns-kpis">
                <article><span>▦</span><div><small>Total PKB Bergaransi</small><strong><?php echo (int)$summary->total_warranty;?></strong></div></article>
                <article class="is-active"><span>✓</span><div><small>Garansi Aktif (PKB)</small><strong><?php echo (int)$summary->active_warranty;?></strong></div></article>
                <article class="is-expired"><span>!</span><div><small>Garansi Lewat (PKB)</small><strong><?php echo (int)$summary->expired_warranty;?></strong></div></article>
                <article class="is-pending"><span>◷</span><div><small>Berakhir ≤30 Hari</small><strong><?php echo (int)$summary->expiring_warranty;?></strong></div></article>
                <article><span>⌛</span><div><small>Menunggu Tanggal Selesai</small><strong><?php echo (int)$summary->waiting_warranty;?></strong></div></article>
                <article><span>↩</span><div><small>Total Kunjungan Ulang</small><strong><?php echo (int)$summary->total;?></strong></div></article>
                <article class="is-claim"><span>🛡</span><div><small>Klaim Garansi</small><strong><?php echo (int)$summary->claims;?></strong></div></article>
                <article class="is-return"><span>🚗</span><div><small>Kendaraan Kembali</small><strong><?php echo (int)$summary->vehicle_returns;?></strong></div></article>
                <article class="is-pending"><span>⏳</span><div><small>Klaim/Kembali Perlu Keputusan</small><strong><?php echo (int)$summary->pending;?></strong></div></article>
            </section>
            <p class="egmsm-warranty-sync-note">Status garansi dihitung dari tanggal berlaku pada setiap PKB per <?php echo esc_html(self::format_date($today));?>. Jumlah dihitung per PKB, bukan per kendaraan. Garansi berakhir hari ini masih dihitung aktif.</p>
            <nav class="egmsm-tabs egmsm-warranty-sync-tabs" aria-label="Filter garansi">
                <?php foreach([
                    'all'=>'Semua', 'active'=>'Garansi Aktif', 'expiring'=>'Segera Habis', 'expired'=>'Garansi Lewat',
                    'waiting'=>'Belum Dimulai', 'warranty_claim'=>'Klaim', 'vehicle_return'=>'Kembali', 'pending'=>'Perlu Keputusan'
                ] as $key=>$label):?>
                <a class="<?php echo $filter===$key?'active':'';?>" href="<?php echo esc_url(self::mobile_url($key==='all'?['screen'=>'returns']:['screen'=>'returns','filter'=>$key]));?>"><?php echo esc_html($label);?></a>
                <?php endforeach;?>
            </nav>
            <section class="egmsm-card egmsm-search-card"><form method="get" action="<?php echo esc_url(home_url('/egms-mobile/'));?>" class="egmsm-search-form"><input type="hidden" name="screen" value="returns"><input type="hidden" name="filter" value="<?php echo esc_attr($filter);?>"><input type="search" name="q" value="<?php echo esc_attr($q);?>" placeholder="Cari PKB, plat, customer, kendaraan, atau modul"><button class="egmsm-primary" type="submit">🔎 Cari</button><?php if($q!==''):?><a class="egmsm-secondary" href="<?php echo esc_url(self::mobile_url(['screen'=>'returns','filter'=>$filter]));?>">Bersihkan</a><?php endif;?></form></section>
            <?php if(in_array($filter,$warranty_filters,true)):?>
                <div class="egmsm-returns-section-title"><h2><?php echo esc_html(['all'=>'Daftar Garansi PKB','active'=>'PKB dengan Garansi Aktif','expired'=>'PKB dengan Garansi Lewat','expiring'=>'PKB: Garansi Segera Habis','waiting'=>'PKB: Menunggu Tanggal Selesai'][$filter]);?></h2><small>Data langsung dari PKB · Maksimal 300 data terbaru</small></div>
                <section class="egmsm-returns-list egmsm-warranty-case-list">
                    <?php if(!$cases):?><div class="egmsm-card egmsm-empty"><h3>Tidak ada PKB bergaransi pada filter ini</h3><p>Periksa tanggal selesai, masa garansi (hari), dan tanggal garansi sampai pada panel “QR PKB &amp; Garansi”.</p></div><?php endif;?>
                    <?php foreach($cases as $c):
                        $state=self::warranty_current_state($c,$today);
                        $customer=$c->workshop_name?trim($c->workshop_name.' · '.$c->customer_name):$c->customer_name;
                        $module=trim((string)$c->system_type.' '.(string)$c->module_vendor.' '.(string)$c->module_code);
                        $vehicle=trim((string)$c->brand.' '.(string)$c->model.' '.(string)$c->year);
                    ?>
                    <article class="egmsm-card egmsm-return-card egmsm-warranty-case-card">
                        <div class="egmsm-return-card-head"><div><small><?php echo esc_html($c->case_code);?></small><h2><?php echo esc_html($c->plate_number?:'PKB / Modul');?></h2><p><?php echo esc_html($vehicle?:'-');?></p></div><span class="egmsm-return-state is-<?php echo esc_attr($state['key']);?>"><?php echo esc_html($state['label']);?></span></div>
                        <div class="egmsm-warranty-remaining is-<?php echo esc_attr($state['key']);?>"><?php echo esc_html($state['detail']);?></div>
                        <dl><div><dt>Customer / Bengkel</dt><dd><?php echo esc_html($customer?:'-');?></dd></div><div><dt>Garansi sampai</dt><dd><?php echo esc_html(self::format_date($c->warranty_until));?></dd></div><div><dt>Masa garansi</dt><dd><?php echo esc_html((int)$c->warranty_days>0?(int)$c->warranty_days.' hari':'Sesuai tanggal');?></dd></div><div><dt>Tanggal masuk</dt><dd><?php echo esc_html(self::format_date($c->intake_date));?></dd></div><div><dt>Tanggal selesai</dt><dd><?php echo esc_html(self::format_date($c->completion_date));?></dd></div><div><dt>Sistem / Modul</dt><dd><?php echo esc_html($module?:'-');?></dd></div></dl>
                        <?php if($c->complaint):?><p class="egmsm-return-complaint"><?php echo esc_html(wp_trim_words($c->complaint,23));?></p><?php endif;?>
                        <div class="egmsm-action-row"><a class="egmsm-primary egmsm-link-button" href="<?php echo esc_url(self::mobile_url(['case_id'=>$c->id]));?>#egms-qr-pkb">Buka PKB &amp; Garansi</a><a class="egmsm-secondary" href="<?php echo esc_url(self::mobile_url(['case_id'=>$c->id]));?>#egms-warranty-return">Klaim / Kembali</a></div>
                    </article>
                    <?php endforeach;?>
                </section>
            <?php endif;?>
            <?php if(in_array($filter,$return_filters,true)):?>
                <div class="egmsm-returns-section-title"><h2><?php echo $filter==='all'?'Riwayat Klaim &amp; Kendaraan Kembali':'Daftar Klaim &amp; Kendaraan Kembali';?></h2><small>Status garansi saat kendaraan kembali disimpan sebagai riwayat · Maksimal 300 data terbaru</small></div>
                <section class="egmsm-returns-list">
                    <?php if(!$returns):?><div class="egmsm-card egmsm-empty"><h3>Belum ada catatan klaim atau kunjungan kembali<?php echo $filter==='all'?'':' untuk filter ini';?></h3><p>Garansi aktif tetap muncul pada daftar PKB di atas. Untuk mencatat klaim, buka PKB asal dan gunakan panel “Klaim Garansi &amp; Kendaraan Kembali”.</p></div><?php endif;?>
                    <?php foreach($returns as $r):
                        $customer=$r->workshop_name?trim($r->workshop_name.' · '.$r->customer_name):$r->customer_name;
                        $module=trim((string)$r->system_type.' '.(string)$r->module_vendor.' '.(string)$r->module_code);
                    ?>
                    <article class="egmsm-card egmsm-return-card"><div class="egmsm-return-card-head"><div><small><?php echo esc_html($r->original_case_code.' → '.$r->return_case_code);?></small><h2><?php echo esc_html($r->plate_number);?></h2><p><?php echo esc_html(trim((string)$r->brand.' '.(string)$r->model.' '.(string)$r->year));?></p></div><span class="egmsm-return-type is-<?php echo esc_attr($r->return_type);?>"><?php echo esc_html(self::return_label($r->return_type));?></span></div><dl><div><dt>Tanggal kembali</dt><dd><?php echo esc_html(self::format_date($r->returned_at));?></dd></div><div><dt>Customer</dt><dd><?php echo esc_html($customer?:'-');?></dd></div><div><dt>Status saat kembali</dt><dd><span class="egmsm-return-state is-<?php echo esc_attr($r->warranty_state_at_return);?>"><?php echo esc_html(self::warranty_state_label($r->warranty_state_at_return));?></span></dd></div><div><dt>Keputusan</dt><dd><?php echo esc_html(self::decision_label($r->decision));?></dd></div><div><dt>Teknisi</dt><dd><?php echo esc_html($r->technician?:'-');?></dd></div><div><dt>Sistem / Modul</dt><dd><?php echo esc_html($module?:'-');?></dd></div></dl><p class="egmsm-return-complaint"><?php echo esc_html(wp_trim_words($r->return_complaint?:'-',26));?></p><div class="egmsm-action-row"><a class="egmsm-primary egmsm-link-button" href="<?php echo esc_url(self::mobile_url(['case_id'=>$r->return_case_id]));?>#egms-warranty-return">Buka PKB Kembali</a><a class="egmsm-secondary" href="<?php echo esc_url(self::mobile_url(['case_id'=>$r->original_case_id]));?>#egms-warranty-return">PKB Asal</a></div></article>
                    <?php endforeach;?>
                </section>
            <?php endif;?>
        </main><?php
    }

    public static function mobile_case_panel($case_id,$case=null){
        global $wpdb;$t=self::tables();$case_id=absint($case_id);
        if(!$case) $case=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$t['cases']} WHERE id=%d",$case_id));
        if(!$case) return;
        $relation=$wpdb->get_row($wpdb->prepare("SELECT r.*,oc.case_code original_case_code FROM {$t['returns']} r LEFT JOIN {$t['cases']} oc ON oc.id=r.original_case_id WHERE r.return_case_id=%d",$case_id));
        $children=$wpdb->get_results($wpdb->prepare("SELECT r.*,rc.case_code return_case_code,rc.status return_status,rc.complaint return_complaint FROM {$t['returns']} r LEFT JOIN {$t['cases']} rc ON rc.id=r.return_case_id WHERE r.original_case_id=%d ORDER BY r.returned_at DESC,r.id DESC",$case_id));
        $can_manage=self::can_manage();
        $today=wp_date('Y-m-d');
        $current_state=self::warranty_state_at($case,$today);
        $techs=[];
        if($can_manage){
            $techs=$wpdb->get_col("SELECT DISTINCT technician FROM {$t['cases']} WHERE technician IS NOT NULL AND technician<>'' ORDER BY technician");
            $users=get_users(['role__in'=>['egms_mechanic','egms_admin','egms_owner','administrator'],'orderby'=>'display_name','order'=>'ASC']);
            foreach($users as $u) if($u->display_name && !in_array($u->display_name,$techs,true)) $techs[]=$u->display_name;
            sort($techs,SORT_NATURAL|SORT_FLAG_CASE);
        }
        ?>
        <section class="egmsm-card egmsm-warranty-return-panel" id="egms-warranty-return">
            <div class="egmsm-info-head"><div><h2>Klaim Garansi &amp; Kendaraan Kembali</h2><p>Buat PKB kunjungan baru tanpa kehilangan hubungan dengan pekerjaan sebelumnya.</p></div><?php if($can_manage):?><a class="egmsm-secondary" href="<?php echo esc_url(self::mobile_url(['screen'=>'returns']));?>">Lihat Semua</a><?php endif;?></div>
            <?php if($relation):?>
                <div class="egmsm-return-origin"><span class="egmsm-return-type is-<?php echo esc_attr($relation->return_type);?>"><?php echo esc_html(self::return_label($relation->return_type));?></span><h3>PKB ini adalah kunjungan kembali</h3><p>Terhubung ke <a href="<?php echo esc_url(self::mobile_url(['case_id'=>$relation->original_case_id]));?>#egms-warranty-return"><strong><?php echo esc_html($relation->original_case_code);?></strong></a> · kembali <?php echo esc_html(self::format_date($relation->returned_at));?>.</p><div class="egmsm-return-badges"><span class="egmsm-return-state is-<?php echo esc_attr($relation->warranty_state_at_return);?>"><?php echo esc_html(self::warranty_state_label($relation->warranty_state_at_return));?></span><span class="egmsm-return-decision is-<?php echo esc_attr($relation->decision);?>"><?php echo esc_html(self::decision_label($relation->decision));?></span></div><?php if($relation->decision_note):?><p class="egmsm-return-note"><?php echo nl2br(esc_html($relation->decision_note));?></p><?php endif;?></div>
                <?php if($can_manage):?><form method="post" action="<?php echo esc_url(admin_url('admin-post.php'));?>" class="egmsm-form egmsm-return-decision-form"><input type="hidden" name="action" value="egms_update_warranty_decision"><input type="hidden" name="return_id" value="<?php echo esc_attr($relation->id);?>"><input type="hidden" name="case_id" value="<?php echo esc_attr($case_id);?>"><?php wp_nonce_field('egms_update_warranty_decision_'.$relation->id);?><h3>Keputusan Penanganan</h3><div class="egmsm-form-grid"><label>Keputusan<select name="decision"><?php foreach(self::$decisions as $key=>$label):?><option value="<?php echo esc_attr($key);?>" <?php selected($relation->decision,$key);?>><?php echo esc_html($label);?></option><?php endforeach;?></select></label></div><label>Catatan keputusan<textarea name="decision_note" rows="3" placeholder="Contoh: Ditanggung garansi karena segel masih utuh."><?php echo esc_textarea($relation->decision_note);?></textarea></label><button class="egmsm-secondary" type="submit">Simpan Keputusan</button></form><?php endif;?>
            <?php else:?>
                <div class="egmsm-return-current-state"><span class="egmsm-return-state is-<?php echo esc_attr($current_state);?>"><?php echo esc_html(self::warranty_state_label($current_state));?></span><small>Garansi sampai: <?php echo esc_html(self::format_date($case->warranty_until??''));?></small></div>
            <?php endif;?>

            <?php if($children):?><div class="egmsm-linked-returns"><h3>Riwayat kendaraan kembali dari PKB ini</h3><?php foreach($children as $child):?><article><div><strong><?php echo esc_html($child->return_case_code);?></strong><small><?php echo esc_html(self::format_date($child->returned_at).' · '.self::return_label($child->return_type));?></small><p><?php echo esc_html(wp_trim_words($child->return_complaint?:'-',18));?></p></div><div><span class="egmsm-return-decision is-<?php echo esc_attr($child->decision);?>"><?php echo esc_html(self::decision_label($child->decision));?></span><a class="egmsm-secondary" href="<?php echo esc_url(self::mobile_url(['case_id'=>$child->return_case_id]));?>#egms-warranty-return">Buka</a></div></article><?php endforeach;?></div><?php endif;?>

            <?php if($can_manage):?><details class="egmsm-create-return-wrap" <?php echo !empty($_GET['new_return'])?'open':'';?>><summary>＋ Buat PKB Kendaraan Kembali</summary><form method="post" action="<?php echo esc_url(admin_url('admin-post.php'));?>" class="egmsm-form egmsm-create-return-form"><input type="hidden" name="action" value="egms_create_vehicle_return"><input type="hidden" name="original_case_id" value="<?php echo esc_attr($case_id);?>"><?php wp_nonce_field('egms_create_vehicle_return_'.$case_id);?><div class="egmsm-form-grid"><label>Jenis Kunjungan<select name="return_type"><option value="warranty_claim">Klaim Garansi</option><option value="vehicle_return">Kendaraan Kembali / Pekerjaan Ulang</option></select></label><label>Tanggal Kembali<input type="date" name="returned_at" required value="<?php echo esc_attr(wp_date('Y-m-d'));?>"></label><label>Teknisi<input name="technician" list="egms-return-tech-list" placeholder="Pilih / ketik nama"><datalist id="egms-return-tech-list"><?php foreach($techs as $tech):?><option value="<?php echo esc_attr($tech);?>"><?php endforeach;?></datalist></label><label>Odometer Saat Kembali<input name="odometer" placeholder="Contoh: 90.500 km"></label><label>Sistem<input name="system_type" value="<?php echo esc_attr($case->system_type??'');?>" placeholder="ABS / ECU / EPS / Wiring"></label><label>Vendor Modul<input name="module_vendor" value="<?php echo esc_attr($case->module_vendor??'');?>"></label><label>Kode Modul<input name="module_code" value="<?php echo esc_attr($case->module_code??'');?>"></label></div><label>Keluhan / Alasan Kembali *<textarea name="complaint" rows="4" required placeholder="Tuliskan gejala saat unit kembali dan permintaan customer."></textarea></label><label>Catatan Internal<textarea name="internal_notes" rows="3" placeholder="Kondisi segel, bekas air, kelalaian pengguna, atau catatan pemeriksaan awal."></textarea></label><button class="egmsm-primary" type="submit">Buat PKB Kunjungan Kembali</button></form></details><?php endif;?>
        </section><?php
    }

    public static function create_vehicle_return(){
        $original_case_id=absint($_POST['original_case_id']??0);
        if(!is_user_logged_in() || !self::can_manage()) wp_die('Akses Owner/Admin diperlukan.');
        check_admin_referer('egms_create_vehicle_return_'.$original_case_id);
        global $wpdb;$t=self::tables();
        $original=$wpdb->get_row($wpdb->prepare("SELECT c.*,v.plate_number,v.brand,v.model,v.year FROM {$t['cases']} c LEFT JOIN {$t['vehicles']} v ON v.id=c.vehicle_id WHERE c.id=%d",$original_case_id));
        if(!$original) wp_die('PKB asal tidak ditemukan.');
        $return_type=sanitize_key($_POST['return_type']??'vehicle_return');
        if(!isset(self::$return_types[$return_type])) $return_type='vehicle_return';
        $returned_at=self::valid_date($_POST['returned_at']??'')?:wp_date('Y-m-d');
        $complaint=sanitize_textarea_field(wp_unslash($_POST['complaint']??''));
        if($complaint==='') wp_die('Keluhan atau alasan kendaraan kembali wajib diisi.');
        $case_code='CASE-TMP-'.bin2hex(random_bytes(8));
        $state=self::warranty_state_at($original,$returned_at);
        $system=sanitize_text_field(wp_unslash($_POST['system_type']??''));
        $vendor=sanitize_text_field(wp_unslash($_POST['module_vendor']??''));
        $module_code=sanitize_text_field(wp_unslash($_POST['module_code']??''));
        $internal=sanitize_textarea_field(wp_unslash($_POST['internal_notes']??''));
        $reference_note='Kunjungan kembali dari '.$original->case_code.' ('.self::return_label($return_type).').';
        if($internal!=='') $reference_note.="\n".$internal;
        $case_data=[
            'case_code'=>$case_code,'customer_id'=>(int)$original->customer_id,'vehicle_id'=>(int)$original->vehicle_id,
            'intake_date'=>$returned_at,'technician'=>sanitize_text_field(wp_unslash($_POST['technician']??'')),
            'odometer'=>sanitize_text_field(wp_unslash($_POST['odometer']??'')),
            'system_type'=>$system?:$original->system_type,'module_vendor'=>$vendor?:$original->module_vendor,'module_code'=>$module_code?:$original->module_code,
            'complaint'=>$complaint,'initial_findings'=>$reference_note,'internal_notes'=>$reference_note,
            'status'=>'menunggu_pemeriksaan','priority'=>$return_type==='warranty_claim'?'tinggi':'normal','updated_at'=>current_time('mysql')
        ];
        $wpdb->query('START TRANSACTION');
        $ok=$wpdb->insert($t['cases'],$case_data);
        if(!$ok){$error=$wpdb->last_error;$wpdb->query('ROLLBACK');wp_die('Gagal membuat PKB kembali: '.esc_html($error));}
        $return_case_id=(int)$wpdb->insert_id;
        $case_code=sprintf('CASE-%04d',$return_case_id);
        $updated=$wpdb->update($t['cases'],['case_code'=>$case_code],['id'=>$return_case_id]);
        if($updated!==1){$wpdb->query('ROLLBACK');wp_die('Gagal menetapkan nomor PKB kembali unik.');}
        $ok=$wpdb->insert($t['returns'],[
            'original_case_id'=>$original_case_id,'return_case_id'=>$return_case_id,'vehicle_id'=>(int)$original->vehicle_id,
            'return_type'=>$return_type,'returned_at'=>$returned_at,'warranty_state_at_return'=>$state,
            'warranty_until_snapshot'=>$original->warranty_until?:null,'decision'=>'pending','created_by'=>wp_get_current_user()->display_name,
            'updated_at'=>current_time('mysql')
        ]);
        if(!$ok){$error=$wpdb->last_error;$wpdb->query('ROLLBACK');wp_die('Gagal menautkan PKB kembali: '.esc_html($error));}
        $wpdb->insert($t['logs'],['case_id'=>$return_case_id,'status'=>'menunggu_pemeriksaan','note'=>$reference_note.' Status garansi saat kembali: '.self::warranty_state_label($state).'.','actor'=>wp_get_current_user()->display_name]);
        $wpdb->insert($t['logs'],['case_id'=>$original_case_id,'status'=>'kendaraan_kembali','note'=>'Kendaraan kembali dan dibuat '.$case_code.' sebagai '.self::return_label($return_type).'.','actor'=>wp_get_current_user()->display_name]);
        if(class_exists('EGMS_DB') && method_exists('EGMS_DB','ensure_case_checks')) EGMS_DB::ensure_case_checks($return_case_id);
        $wpdb->query('COMMIT');
        wp_safe_redirect(self::mobile_url(['case_id'=>$return_case_id,'egms_msg'=>$case_code.' berhasil dibuat dan ditautkan ke '.$original->case_code]).'#egms-warranty-return');
        exit;
    }

    public static function update_decision(){
        $return_id=absint($_POST['return_id']??0);$case_id=absint($_POST['case_id']??0);
        if(!is_user_logged_in() || !self::can_manage()) wp_die('Akses Owner/Admin diperlukan.');
        check_admin_referer('egms_update_warranty_decision_'.$return_id);
        global $wpdb;$t=self::tables();
        $row=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$t['returns']} WHERE id=%d AND return_case_id=%d",$return_id,$case_id));
        if(!$row) wp_die('Data kendaraan kembali tidak ditemukan.');
        $decision=sanitize_key($_POST['decision']??'pending');
        if(!isset(self::$decisions[$decision])) $decision='pending';
        $note=sanitize_textarea_field(wp_unslash($_POST['decision_note']??''));
        $ok=$wpdb->update($t['returns'],['decision'=>$decision,'decision_note'=>$note,'updated_at'=>current_time('mysql')],['id'=>$return_id]);
        if($ok===false) wp_die('Gagal menyimpan keputusan: '.esc_html($wpdb->last_error));
        $wpdb->insert($t['logs'],['case_id'=>$case_id,'status'=>'keputusan_garansi','note'=>'Keputusan penanganan: '.self::decision_label($decision).($note!==''?' — '.$note:''),'actor'=>wp_get_current_user()->display_name]);
        wp_safe_redirect(self::mobile_url(['case_id'=>$case_id,'egms_msg'=>'Keputusan penanganan berhasil disimpan.']).'#egms-warranty-return');
        exit;
    }

    public static function delete_case_links($case_id){
        global $wpdb;$t=self::tables();$case_id=absint($case_id);
        return $wpdb->query($wpdb->prepare("DELETE FROM {$t['returns']} WHERE original_case_id=%d OR return_case_id=%d",$case_id,$case_id))!==false;
    }
}
