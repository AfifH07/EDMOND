<?php
if (!defined('ABSPATH')) exit;

class EGMS_Owner {
    public static function init(){
        add_action('admin_menu',[__CLASS__,'menu']);
        add_action('admin_enqueue_scripts',[__CLASS__,'assets']);
        add_action('admin_post_egms_owner_export_report',[__CLASS__,'export_report']);
    }

    public static function menu(){
        add_menu_page('EGMS Owner','EGMS Owner','egms_owner_access','egms-owner-dashboard',[__CLASS__,'dashboard'],'dashicons-chart-bar',2);
        add_submenu_page('egms-owner-dashboard','Owner Dashboard','Owner Dashboard','egms_owner_access','egms-owner-dashboard',[__CLASS__,'dashboard']);
        add_submenu_page('egms-owner-dashboard','Laporan Owner','Laporan Owner','egms_owner_access','egms-owner-reports',[__CLASS__,'reports_page']);
    }

    public static function assets($hook){
        if(strpos((string)$hook,'egms-owner')===false)return;
        wp_enqueue_style('egms-admin',EGMS_URL.'assets/admin.css',[],EGMS_VERSION);
    }

    public static function normalize_period($period){
        $period=(string)$period;
        return in_array($period,['30','90','365','all'],true)?$period:'30';
    }


    private static function cache_key($section,$period){
        return 'egms_owner_'.sanitize_key($section).'_'.sanitize_key((string)$period).'_v552';
    }

    /** Invalidate report/dashboard snapshots after a financial or customer write. */
    public static function clear_cache(){
        foreach(['today','7','30','month','last_month','90','365','all'] as $period){
            delete_transient(self::cache_key('report',$period));
            delete_transient(self::cache_key('analytics',$period));
        }
    }

    private static function cache_get($section,$period){
        return get_transient(self::cache_key($section,$period));
    }

    private static function cache_set($section,$period,$value){
        // Dashboard bersifat ringkasan. Cache singkat mengurangi puluhan query
        // ketika halaman dibuka berulang tanpa membuat data terasa tertinggal.
        set_transient(self::cache_key($section,$period),$value,45);
        return $value;
    }

    private static function period_where($period,$alias='c'){
        $period=self::normalize_period($period);
        if($period==='all')return '';
        return " AND {$alias}.intake_date >= DATE_SUB(CURDATE(), INTERVAL ".absint($period)." DAY)";
    }

    public static function analytics($period='30'){
        global $wpdb;
        $t=EGMS_DB::tables();
        $period=self::normalize_period($period);
        $cached=self::cache_get('analytics',$period);
        if($cached!==false && is_array($cached)) return $cached;
        $date_where=self::period_where($period,'c');
        $workshop_expr="(cu.customer_type IN ('bengkel','bengkel_rekanan') OR (cu.workshop_name IS NOT NULL AND TRIM(cu.workshop_name)<>''))";
        // Satukan beberapa kontak/customer yang berasal dari bengkel yang sama.
        $workshop_key_expr="LOWER(TRIM(COALESCE(NULLIF(cu.workshop_name,''),cu.name)))";
        $workshop_label_expr="TRIM(COALESCE(NULLIF(cu.workshop_name,''),cu.name))";
        $done_expr="c.status IN ('selesai','diserahkan')";
        $active_expr="c.status NOT IN ('selesai','diserahkan','tidak_dapat_direpair')";

        $summary=$wpdb->get_row("SELECT
            COUNT(c.id) total,
            SUM(CASE WHEN {$active_expr} THEN 1 ELSE 0 END) active,
            SUM(CASE WHEN {$done_expr} THEN 1 ELSE 0 END) done,
            SUM(CASE WHEN c.status='sedang_repair' THEN 1 ELSE 0 END) repair,
            COUNT(DISTINCT CASE WHEN {$workshop_expr} THEN {$workshop_key_expr} END) workshop_customers,
            COUNT(DISTINCT CASE WHEN NOT {$workshop_expr} THEN cu.id END) personal_customers
            FROM {$t['cases']} c
            LEFT JOIN {$t['customers']} cu ON cu.id=c.customer_id
            WHERE 1=1 {$date_where}");

        $top_workshops=$wpdb->get_results("SELECT
            {$workshop_key_expr} workshop_key,
            MAX({$workshop_label_expr}) workshop_name,
            GROUP_CONCAT(DISTINCT NULLIF(TRIM(cu.name),'') ORDER BY cu.name SEPARATOR ', ') contact_names,
            COUNT(DISTINCT cu.id) contact_count,
            COUNT(c.id) total_cases,
            SUM(CASE WHEN {$done_expr} THEN 1 ELSE 0 END) done_cases,
            SUM(CASE WHEN {$active_expr} THEN 1 ELSE 0 END) active_cases,
            MAX(c.intake_date) last_intake
            FROM {$t['cases']} c
            INNER JOIN {$t['customers']} cu ON cu.id=c.customer_id
            WHERE {$workshop_expr} {$date_where}
            GROUP BY {$workshop_key_expr}
            ORDER BY total_cases DESC,last_intake DESC
            LIMIT 10");

        $top_systems=$wpdb->get_results("SELECT COALESCE(NULLIF(TRIM(c.system_type),''),'Belum diisi') label,COUNT(*) total
            FROM {$t['cases']} c WHERE 1=1 {$date_where}
            GROUP BY label ORDER BY total DESC LIMIT 8");

        $technicians=$wpdb->get_results("SELECT TRIM(c.technician) technician,COUNT(*) total_cases,
            SUM(CASE WHEN {$done_expr} THEN 1 ELSE 0 END) done_cases,
            SUM(CASE WHEN {$active_expr} THEN 1 ELSE 0 END) active_cases
            FROM {$t['cases']} c
            WHERE c.technician IS NOT NULL AND TRIM(c.technician)<>'' {$date_where}
            GROUP BY technician ORDER BY total_cases DESC,done_cases DESC LIMIT 10");

        $customer_split=$wpdb->get_row("SELECT
            SUM(CASE WHEN {$workshop_expr} THEN 1 ELSE 0 END) workshop_cases,
            SUM(CASE WHEN NOT {$workshop_expr} THEN 1 ELSE 0 END) personal_cases
            FROM {$t['cases']} c LEFT JOIN {$t['customers']} cu ON cu.id=c.customer_id
            WHERE 1=1 {$date_where}");

        $estimate=(float)$wpdb->get_var("SELECT COALESCE(SUM(i.total),0)
            FROM {$t['items']} i INNER JOIN {$t['cases']} c ON c.id=i.case_id
            WHERE i.item_type LIKE 'estimate_%' {$date_where}");

        $recent=$wpdb->get_results("SELECT c.id,c.case_code,c.intake_date,c.status,cu.name customer_name,
            COALESCE(NULLIF(TRIM(cu.workshop_name),''),cu.name) customer_label,v.plate_number,v.brand,v.model
            FROM {$t['cases']} c
            LEFT JOIN {$t['customers']} cu ON cu.id=c.customer_id
            LEFT JOIN {$t['vehicles']} v ON v.id=c.vehicle_id
            WHERE 1=1 {$date_where}
            ORDER BY c.id DESC LIMIT 8");

        $data=[
            'period'=>$period,
            'summary'=>$summary?: (object)[],
            'top_workshops'=>$top_workshops?:[],
            'top_systems'=>$top_systems?:[],
            'technicians'=>$technicians?:[],
            'customer_split'=>$customer_split?: (object)[],
            'estimate'=>$estimate,
            'recent'=>$recent?:[]
        ];
        return self::cache_set('analytics',$period,$data);
    }

    public static function search_cases($query,$period='30',$limit=50){
        global $wpdb;
        $t=EGMS_DB::tables();
        $query=trim(sanitize_text_field((string)$query));
        if($query==='')return [];
        $period=self::normalize_period($period);
        $date_where=self::period_where($period,'c');
        $like='%'.$wpdb->esc_like($query).'%';
        $limit=max(1,min(100,absint($limit)));
        $search="(c.case_code LIKE %s OR cu.name LIKE %s OR cu.workshop_name LIKE %s OR v.plate_number LIKE %s OR v.brand LIKE %s OR v.model LIKE %s OR c.system_type LIKE %s OR c.module_vendor LIKE %s OR c.module_code LIKE %s OR c.technician LIKE %s OR c.complaint LIKE %s)";
        $args=array_fill(0,11,$like);
        $args[]=$limit;
        $sql="SELECT c.id,c.case_code,c.intake_date,c.due_date,c.status,c.technician,c.system_type,c.module_vendor,c.module_code,c.complaint,
            cu.name customer_name,cu.workshop_name,cu.customer_type,
            COALESCE(NULLIF(TRIM(cu.workshop_name),''),cu.name) customer_label,
            v.plate_number,v.brand,v.model,v.year
            FROM {$t['cases']} c
            LEFT JOIN {$t['customers']} cu ON cu.id=c.customer_id
            LEFT JOIN {$t['vehicles']} v ON v.id=c.vehicle_id
            WHERE {$search} {$date_where}
            ORDER BY c.id DESC LIMIT %d";
        return $wpdb->get_results($wpdb->prepare($sql,$args))?:[];
    }

    private static function period_label($period){
        return ['30'=>'30 hari terakhir','90'=>'90 hari terakhir','365'=>'1 tahun terakhir','all'=>'Semua periode'][$period]??'30 hari terakhir';
    }

    public static function dashboard(){
        if(!current_user_can('egms_owner_access'))wp_die('Akses owner diperlukan.');
        $period=self::normalize_period($_GET['period']??'all');
        $q=isset($_GET['q'])?sanitize_text_field(wp_unslash($_GET['q'])):'';
        $d=self::analytics($period);
        $report=self::report_data($period);
        $cashier_summary=EGMS_Cashier::financial_summary($period);
        $search_results=$q!==''?self::search_cases($q,$period,50):[];
        $s=$d['summary'];$inv=$report['invoice'];$income=$report['income'];$out=$report['outstanding'];$debt=$report['supplier_debt'];$cases=$report['case_summary'];$stock=$report['stock'];
        $max_workshop=1;foreach($d['top_workshops'] as $row)$max_workshop=max($max_workshop,(int)$row->total_cases);
        $workshop_cases=(int)($d['customer_split']->workshop_cases??0);
        $personal_cases=(int)($d['customer_split']->personal_cases??0);
        $split_total=max(1,$workshop_cases+$personal_cases);
        $completion_rate=(int)($s->total??0)>0?round(((int)($s->done??0)/(int)$s->total)*100):0;
        $report_url=admin_url('admin.php?page=egms-owner-reports&report_period='.$period);
        ?>
        <div class="wrap egms-wrap egms-owner-wrap egms-owner-executive">
            <section class="egms-owner-executive-hero">
                <div class="egms-owner-executive-copy"><span>👑 OWNER CONTROL CENTER</span><h1>Ringkasan Bisnis</h1><p>Angka penting, pekerjaan yang perlu perhatian, pelanggan utama, dan kinerja tim dalam satu layar.</p></div>
                <div class="egms-owner-executive-tools">
                    <form method="get"><input type="hidden" name="page" value="egms-owner-dashboard"><?php if($q!==''):?><input type="hidden" name="q" value="<?php echo esc_attr($q);?>"><?php endif;?><label>Periode<select name="period" onchange="this.form.submit()"><option value="all" <?php selected($period,'all');?>>Semua periode</option><option value="30" <?php selected($period,'30');?>>30 hari</option><option value="90" <?php selected($period,'90');?>>90 hari</option><option value="365" <?php selected($period,'365');?>>1 tahun</option></select></label></form>
                    <a class="button button-primary" href="<?php echo esc_url($report_url);?>">📊 Buka Laporan Lengkap</a>
                </div>
            </section>

            <nav class="egms-owner-quick-nav" aria-label="Akses cepat Owner">
                <a href="<?php echo esc_url(admin_url('admin.php?page=egms-owner-reports&report_period='.$period));?>"><b>📈</b><span>Laporan Owner<small>Analisis lengkap</small></span></a>
                <a href="<?php echo esc_url(admin_url('admin.php?page=egms-cashier'));?>"><b>💳</b><span>Kasir<small>Tagihan & piutang</small></span></a>
                <a href="<?php echo esc_url(admin_url('admin.php?page=egms-purchasing'));?>"><b>🧾</b><span>Pembelian<small>Supplier & utang</small></span></a>
                <a href="<?php echo esc_url(admin_url('admin.php?page=egms-inventory'));?>"><b>📦</b><span>Stok<small>Persediaan & margin</small></span></a>
                <a href="<?php echo esc_url(admin_url('admin.php?page=egms-cases'));?>"><b>🛠️</b><span>Semua PKB<small>Operasional bengkel</small></span></a>
            </nav>

            <section class="egms-owner-finance-kpis">
                <article class="is-primary"><small>Total Tagihan</small><strong><?php echo esc_html(self::money($cashier_summary->billed));?></strong><span><?php echo (int)$cashier_summary->total;?> nota terbit</span></article>
                <article class="is-positive"><small>Pembayaran Masuk</small><strong><?php echo esc_html(self::money($cashier_summary->paid));?></strong><span><?php echo (int)$cashier_summary->paid_invoice_count;?> dari <?php echo (int)$cashier_summary->total;?> nota dibayar</span></article>
                <article class="is-profit"><small>Laba Kotor Terukur</small><strong><?php echo !empty($report['profit_verified'])?esc_html(self::money($report['gross_profit'])):'Perlu cek modal';?></strong><span><?php echo !empty($report['profit_verified'])?'Setelah modal sparepart':'Nilai belum dapat diverifikasi';?></span></article>
                <article class="is-warning"><small>Tagihan Customer</small><strong><?php echo esc_html(self::money($cashier_summary->outstanding));?></strong><span><?php echo (int)$cashier_summary->overdue_count;?> nota lewat tempo dalam periode</span></article>
                <article class="is-danger"><small>Utang Supplier</small><strong><?php echo esc_html(self::money($debt->debt??0));?></strong><span><?php echo (int)($debt->overdue_count??0);?> transaksi lewat tempo</span></article>
                <article class="is-neutral"><small>Selisih Kas*</small><strong><?php echo esc_html(self::money($report['cash_difference']));?></strong><span>Masuk dikurangi bayar supplier</span></article>
            </section>

            <section class="egms-owner-attention">
                <div class="egms-owner-attention-title"><span>⚠️</span><div><h2>Perlu Perhatian</h2><p>Prioritas yang sebaiknya diperiksa hari ini.</p></div></div>
                <div class="egms-owner-attention-grid">
                    <a href="<?php echo esc_url(admin_url('admin.php?page=egms-cases'));?>"><small>PKB Aktif</small><strong><?php echo (int)($s->active??0);?></strong><span>Lihat pekerjaan berjalan →</span></a>
                    <a href="<?php echo esc_url(admin_url('admin.php?page=egms-cashier'));?>"><small>Piutang Lewat Tempo</small><strong><?php echo esc_html(self::money($out->overdue_receivable??0));?></strong><span><?php echo (int)($out->overdue_count??0);?> nota perlu ditagih →</span></a>
                    <a href="<?php echo esc_url(admin_url('admin.php?page=egms-purchasing'));?>"><small>Utang Lewat Tempo</small><strong><?php echo esc_html(self::money($debt->overdue_debt??0));?></strong><span><?php echo (int)($debt->overdue_count??0);?> pembelian perlu dibayar →</span></a>
                    <a href="<?php echo esc_url(admin_url('admin.php?page=egms-inventory'));?>"><small>Stok Menipis</small><strong><?php echo (int)($stock->low_stock??0);?> SKU</strong><span>Periksa kebutuhan pembelian →</span></a>
                </div>
            </section>

            <section class="egms-panel egms-owner-search-panel egms-owner-search-clean">
                <form method="get" class="egms-owner-search-form">
                    <input type="hidden" name="page" value="egms-owner-dashboard"><input type="hidden" name="period" value="<?php echo esc_attr($period);?>">
                    <input type="search" name="q" value="<?php echo esc_attr($q);?>" placeholder="Cari PKB, bengkel, customer, plat nomor, kendaraan, modul, atau teknisi">
                    <button class="button button-primary" type="submit">🔎 Cari</button>
                    <?php if($q!==''):?><a class="button" href="<?php echo esc_url(admin_url('admin.php?page=egms-owner-dashboard&period='.$period));?>">Bersihkan</a><?php endif;?>
                </form>
                <?php if($q!==''):?><div class="egms-owner-search-head"><h2>Hasil pencarian “<?php echo esc_html($q);?>”</h2><span><?php echo count($search_results);?> hasil</span></div>
                    <?php if(!$search_results):?><div class="egms-owner-empty"><b>Data tidak ditemukan</b><p>Coba kata lain atau ubah periode dashboard.</p></div><?php else:?><div class="egms-owner-search-results">
                    <?php foreach($search_results as $row):$status=ucwords(str_replace('_',' ',(string)$row->status));?>
                        <a href="<?php echo esc_url(admin_url('admin.php?page=egms-cases&view='.(int)$row->id));?>">
                            <div><strong><?php echo esc_html($row->case_code.' · '.$row->plate_number);?></strong><small><?php echo esc_html(trim($row->brand.' '.$row->model.' '.$row->year));?></small></div>
                            <div><b><?php echo esc_html($row->customer_label?:$row->customer_name);?></b><small><?php echo esc_html(trim(($row->system_type?:'Belum ada modul').' · '.($row->technician?:'Belum ada teknisi')));?></small></div>
                            <span><?php echo esc_html($status);?></span>
                        </a>
                    <?php endforeach;?></div><?php endif;?>
                <?php endif;?>
            </section>

            <div class="egms-owner-executive-grid">
                <section class="egms-panel egms-owner-panel egms-owner-ranking-panel"><div class="egms-owner-section-head"><div><h2>🏆 Bengkel Pelanggan Terbanyak</h2><p>Ranking berdasarkan jumlah PKB masuk.</p></div><span>Top 10</span></div><?php if(!$d['top_workshops']):?><div class="egms-owner-empty"><b>Belum ada data bengkel</b><p>Nama bengkel akan muncul setelah PKB customer B2B tercatat.</p></div><?php else:?><div class="egms-owner-ranking"><?php foreach($d['top_workshops'] as $i=>$row):$pct=round(((int)$row->total_cases/$max_workshop)*100);?><article><div class="egms-owner-rank"><b>#<?php echo $i+1;?></b><div><strong><a href="<?php echo esc_url(add_query_arg(['screen'=>'jobs','view'=>'all','workshop'=>$row->workshop_name,'period'=>$period],home_url('/egms-mobile/')));?>"><?php echo esc_html($row->workshop_name);?> ↗</a></strong><small><?php echo esc_html(((int)$row->contact_count>1?(int)$row->contact_count.' kontak/customer':($row->contact_names?:'Kontak belum diisi')).' · terakhir '.($row->last_intake?:'-'));?></small></div><span><?php echo (int)$row->total_cases;?> PKB</span></div><div class="egms-owner-bar"><i style="width:<?php echo esc_attr($pct);?>%"></i></div><small><?php echo (int)$row->active_cases;?> aktif · <?php echo (int)$row->done_cases;?> selesai</small></article><?php endforeach;?></div><?php endif;?></section>
                <section class="egms-panel egms-owner-panel egms-owner-health-panel"><div class="egms-owner-section-head"><div><h2>📌 Kesehatan Operasional</h2><p>Ringkasan penyelesaian dan komposisi customer.</p></div><span><?php echo $completion_rate;?>% selesai</span></div><div class="egms-owner-progress-ring" style="--egms-progress:<?php echo esc_attr($completion_rate);?>"><div><strong><?php echo $completion_rate;?>%</strong><small>Penyelesaian</small></div></div><div class="egms-owner-health-stats"><article><span>Total PKB</span><b><?php echo (int)($s->total??0);?></b></article><article><span>Aktif</span><b><?php echo (int)($s->active??0);?></b></article><article><span>Selesai</span><b><?php echo (int)($s->done??0);?></b></article><article><span>Rata-rata pengerjaan</span><b><?php echo esc_html(number_format_i18n((float)($cases->avg_turnaround??0),1));?> hari</b></article></div><div class="egms-owner-customer-bars"><div><span>Bengkel / B2B <b><?php echo $workshop_cases;?></b></span><i><u style="width:<?php echo esc_attr(round($workshop_cases/$split_total*100));?>%"></u></i></div><div><span>Perorangan <b><?php echo $personal_cases;?></b></span><i><u style="width:<?php echo esc_attr(round($personal_cases/$split_total*100));?>%"></u></i></div></div></section>
            </div>

            <div class="egms-owner-executive-grid">
                <section class="egms-panel egms-owner-panel"><div class="egms-owner-section-head"><div><h2>👨‍🔧 Produktivitas Teknisi</h2><p>Total beban kerja dan penyelesaian.</p></div></div><div class="egms-owner-tech-cards"><?php if(!$d['technicians']):?><div class="egms-owner-empty"><b>Belum ada data teknisi</b></div><?php endif;foreach($d['technicians'] as $row):$tech_rate=(int)$row->total_cases>0?round((int)$row->done_cases/(int)$row->total_cases*100):0;?><article><div><strong><a href="<?php echo esc_url(add_query_arg(['screen'=>'jobs','view'=>'all','technician'=>$row->technician,'period'=>$period],home_url('/egms-mobile/')));?>"><?php echo esc_html($row->technician);?> ↗</a></strong><small><?php echo (int)$row->active_cases;?> aktif · <?php echo (int)$row->done_cases;?> selesai</small></div><b><?php echo (int)$row->total_cases;?> PKB</b><i><u style="width:<?php echo esc_attr($tech_rate);?>%"></u></i></article><?php endforeach;?></div></section>
                <section class="egms-panel egms-owner-panel"><div class="egms-owner-section-head"><div><h2>⚙️ Layanan / Modul Terbanyak</h2><p>Jenis pekerjaan yang paling sering masuk.</p></div></div><ol class="egms-owner-service-list"><?php if(!$d['top_systems']):?><li><span>Belum ada data layanan</span></li><?php endif;foreach($d['top_systems'] as $i=>$row):?><li><b><?php echo $i+1;?></b><span><a href="<?php echo esc_url(add_query_arg(['screen'=>'jobs','view'=>'all','work_type'=>$row->label==='Belum diisi'?'__empty__':$row->label,'period'=>$period],home_url('/egms-mobile/')));?>"><?php echo esc_html($row->label);?> ↗</a></span><strong><?php echo (int)$row->total;?> PKB</strong></li><?php endforeach;?></ol></section>
            </div>

            <section class="egms-panel egms-owner-panel egms-owner-recent-panel"><div class="egms-owner-section-head"><div><h2>🕒 PKB Terbaru</h2><p>Pekerjaan terakhir yang masuk pada periode ini.</p></div><a class="button" href="<?php echo esc_url(admin_url('admin.php?page=egms-cases'));?>">Lihat Semua PKB</a></div><div class="egms-owner-recent-grid"><?php if(!$d['recent']):?><div class="egms-owner-empty"><b>Belum ada PKB</b></div><?php endif;foreach($d['recent'] as $row):?><a href="<?php echo esc_url(admin_url('admin.php?page=egms-cases&view='.(int)$row->id));?>"><div><strong><?php echo esc_html($row->case_code);?></strong><span><?php echo esc_html(ucwords(str_replace('_',' ',(string)$row->status)));?></span></div><b><?php echo esc_html($row->plate_number?:'-');?></b><small><?php echo esc_html(trim($row->customer_label.' · '.$row->brand.' '.$row->model));?></small></a><?php endforeach;?></div></section>
            <p class="description egms-owner-footnote">*Selisih kas hanya menghitung pembayaran customer masuk dikurangi pembayaran supplier. Belum termasuk gaji, sewa, listrik, pajak, dan biaya operasional lain.</p>
        </div><?php
    }

    private static function report_periods(){
        return [
            'today'=>'Hari ini','7'=>'7 hari','30'=>'30 hari','month'=>'Bulan berjalan',
            'last_month'=>'Bulan lalu','90'=>'90 hari','365'=>'1 tahun','all'=>'Semua periode'
        ];
    }

    public static function normalize_report_period($period){
        $period=sanitize_key((string)$period);
        return array_key_exists($period,self::report_periods())?$period:'month';
    }

    public static function report_condition($period,$column){
        $period=self::normalize_report_period($period);
        $column=preg_replace('/[^a-zA-Z0-9_.]/','',(string)$column);
        if($period==='all')return '';
        if($period==='today')return " AND DATE({$column})=CURDATE()";
        if($period==='7')return " AND {$column} >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)";
        if($period==='30')return " AND {$column} >= DATE_SUB(CURDATE(), INTERVAL 29 DAY)";
        if($period==='90')return " AND {$column} >= DATE_SUB(CURDATE(), INTERVAL 89 DAY)";
        if($period==='365')return " AND {$column} >= DATE_SUB(CURDATE(), INTERVAL 364 DAY)";
        if($period==='month')return " AND {$column} >= DATE_FORMAT(CURDATE(),'%Y-%m-01') AND {$column} < DATE_ADD(LAST_DAY(CURDATE()),INTERVAL 1 DAY)";
        if($period==='last_month')return " AND {$column} >= DATE_FORMAT(DATE_SUB(CURDATE(),INTERVAL 1 MONTH),'%Y-%m-01') AND {$column} < DATE_FORMAT(CURDATE(),'%Y-%m-01')";
        return '';
    }

    public static function report_period_label_public($period){
        return self::report_periods()[self::normalize_report_period($period)]??'Semua periode';
    }

    private static function report_label($period){
        $period=self::normalize_report_period($period);
        return self::report_periods()[$period]??'Bulan berjalan';
    }

    private static function money($value){
        return 'Rp'.number_format_i18n((float)$value,0);
    }

    public static function money_public($value){
        return self::money($value);
    }

    /** Owner v5.3: deep links to the actual mobile detail or precisely filtered PKB list. */
    private static function drill_url($kind,$value,$period='all',$period_source='case'){
        $base=home_url('/egms-mobile/');
        $period=self::normalize_report_period($period);
        if($kind==='case') return add_query_arg(['case_id'=>absint($value)],$base).'#egms-section-info';
        if($kind==='invoice') return add_query_arg(['case_id'=>absint($value)],$base).'#egms-kasir';
        if($kind==='purchase') return add_query_arg(['screen'=>'purchase-detail','purchase_id'=>absint($value)],$base);
        $args=['screen'=>'jobs','view'=>'all','period'=>$period];
        $v=trim((string)$value);
        if($kind==='workshop' && $v!=='')$args['workshop']=$v;
        if($kind==='workshop' && $period_source==='invoice')$args['period_source']='invoice';
        if($kind==='service')$args['work_type']=$v==='Belum diisi'||$v===''?'__empty__':$v;
        if($kind==='technician' && $v!=='')$args['technician']=$v;
        return add_query_arg($args,$base);
    }

    private static function payment_method_label($method){
        $labels=['cash'=>'Tunai','transfer_bca'=>'Transfer BCA','transfer_mandiri'=>'Transfer Mandiri','qris'=>'QRIS','other'=>'Lainnya'];
        return $labels[$method]??ucwords(str_replace('_',' ',(string)$method));
    }

    public static function report_data($period='month'){
        global $wpdb;
        $period=self::normalize_report_period($period);
        $cached=self::cache_get('report',$period);
        if($cached!==false && is_array($cached)) return $cached;
        $base=EGMS_DB::tables();
        $cash=class_exists('EGMS_Cashier')?EGMS_Cashier::tables():[];
        $buy=class_exists('EGMS_Purchasing')?EGMS_Purchasing::tables():[];
        $invoices=$cash['invoices']??$wpdb->prefix.'egms_invoices';
        $invoice_items=$cash['invoice_items']??$wpdb->prefix.'egms_invoice_items';
        $payments=$cash['payments']??$wpdb->prefix.'egms_payments';
        $purchases=$buy['purchases']??$wpdb->prefix.'egms_purchases';
        $purchase_payments=$buy['purchase_payments']??$wpdb->prefix.'egms_purchase_payments';
        $suppliers=$buy['suppliers']??$wpdb->prefix.'egms_suppliers';

        $iw=self::report_condition($period,'i.issued_at');
        $pw=self::report_condition($period,'p.paid_at');
        $purw=self::report_condition($period,'pu.purchase_date');
        $suppw=self::report_condition($period,'pp.paid_at');
        $cw=self::report_condition($period,'c.intake_date');
        $rw=self::report_condition($period,'r.returned_at');

        $invoice=$wpdb->get_row("SELECT COUNT(*) invoice_count,COALESCE(SUM(i.subtotal),0) subtotal,COALESCE(SUM(i.discount),0) discount,COALESCE(SUM(i.grand_total),0) billed,COALESCE(AVG(NULLIF(i.grand_total,0)),0) average_invoice FROM {$invoices} i WHERE i.invoice_status='issued' {$iw}");
        // Payments are counted on paid_at; legacy down_payment lives in invoice only,
        // so its best available date is invoice issued_at (not the true DP date).
        $income=$wpdb->get_row("SELECT COALESCE(SUM(p.amount),0) received,COUNT(*) payment_count FROM {$payments} p INNER JOIN {$invoices} i ON i.id=p.invoice_id WHERE i.invoice_status='issued' {$pw}");
        $legacy_dp=$wpdb->get_row("SELECT COALESCE(SUM(i.down_payment),0) total,COALESCE(SUM(i.down_payment>0),0) counted FROM {$invoices} i WHERE i.invoice_status='issued' {$iw}");
        if(!$income)$income=(object)['received'=>0,'payment_count'=>0];
        $income->received=(float)$income->received+(float)($legacy_dp->total??0);
        $income->payment_count=(int)$income->payment_count+(int)($legacy_dp->counted??0);
        $outstanding=$wpdb->get_row("SELECT COALESCE(SUM(i.balance_due),0) receivable,COALESCE(SUM(CASE WHEN i.payment_status<>'paid' AND i.due_date IS NOT NULL AND i.due_date<CURDATE() THEN i.balance_due ELSE 0 END),0) overdue_receivable,SUM(CASE WHEN i.payment_status<>'paid' AND i.due_date IS NOT NULL AND i.due_date<CURDATE() THEN 1 ELSE 0 END) overdue_count FROM {$invoices} i WHERE i.invoice_status='issued'");
        $sales=$wpdb->get_row("SELECT COALESCE(SUM(CASE WHEN ii.item_type='service' THEN ii.total ELSE 0 END),0) service_sales,COALESCE(SUM(CASE WHEN ii.item_type='part' THEN ii.total ELSE 0 END),0) part_sales,COALESCE(SUM(CASE WHEN ii.item_type NOT IN ('service','part') THEN ii.total ELSE 0 END),0) other_sales FROM {$invoice_items} ii INNER JOIN {$invoices} i ON i.id=ii.invoice_id WHERE i.invoice_status='issued' {$iw}");
        $stock_part_cost=(float)$wpdb->get_var("SELECT COALESCE(SUM(m.qty*m.unit_cost),0) FROM {$base['stock_movements']} m INNER JOIN {$invoices} i ON i.case_id=m.case_id WHERE m.movement_type='out' AND m.case_id IS NOT NULL AND i.invoice_status='issued' {$iw}");
        $external_part_cost=(float)$wpdb->get_var("SELECT COALESCE(SUM(ci.qty*ci.cost_price),0) FROM {$base['items']} ci INNER JOIN {$invoices} i ON i.case_id=ci.case_id WHERE ci.item_type='external_part' AND i.invoice_status='issued' {$iw}");
        $part_cost=$stock_part_cost+$external_part_cost;
        $gross_profit=(float)($invoice->billed??0)-$part_cost;
        // Income is not profit. If no cost records exist, showing the entire
        // invoice value as "gross profit" can be badly misleading. Manually
        // entered part lines also lack a traceable unit-cost source.
        $part_audit=$wpdb->get_row("SELECT COUNT(*) part_lines,
            COALESCE(SUM(CASE WHEN ii.source_type IS NULL OR ii.source_type NOT IN ('stock_movement','external_part') THEN 1 ELSE 0 END),0) unlinked_lines
            FROM {$invoice_items} ii INNER JOIN {$invoices} i ON i.id=ii.invoice_id
            WHERE ii.item_type='part' AND i.invoice_status='issued' {$iw}");
        $unpriced_stock=(int)$wpdb->get_var("SELECT COUNT(*) FROM {$base['stock_movements']} m
            INNER JOIN {$invoices} i ON i.case_id=m.case_id
            WHERE m.movement_type='out' AND m.case_id IS NOT NULL AND m.qty>0 AND m.unit_cost<=0
            AND i.invoice_status='issued' {$iw}");
        $unpriced_external=(int)$wpdb->get_var("SELECT COUNT(*) FROM {$base['items']} ci
            INNER JOIN {$invoices} i ON i.case_id=ci.case_id
            WHERE ci.item_type='external_part' AND ci.qty>0 AND ci.cost_price<=0
            AND i.invoice_status='issued' {$iw}");
        $profit_issues=[];
        if((float)($invoice->billed??0)>0 && $part_cost<=0)$profit_issues[]='Belum ada modal sparepart tercatat untuk nilai tagihan periode ini';
        if((int)($part_audit->unlinked_lines??0)>0)$profit_issues[]='Ada item sparepart pada nota yang belum tersambung ke pemakaian stok/modal aktual';
        if($unpriced_stock>0)$profit_issues[]='Ada pemakaian stok dengan harga modal Rp0';
        if($unpriced_external>0)$profit_issues[]='Ada sparepart luar stok dengan harga modal Rp0';
        $profit_verified=empty($profit_issues);

        $purchase=$wpdb->get_row("SELECT COUNT(*) purchase_count,COALESCE(SUM(pu.grand_total),0) purchase_total FROM {$purchases} pu WHERE pu.purchase_status='received' {$purw}");
        $supplier_paid=(float)$wpdb->get_var("SELECT COALESCE(SUM(pp.amount),0) FROM {$purchase_payments} pp WHERE pp.voided_at IS NULL {$suppw}");
        $supplier_debt=$wpdb->get_row("SELECT COALESCE(SUM(pu.balance_due),0) debt,COALESCE(SUM(CASE WHEN pu.payment_status<>'paid' AND pu.due_date IS NOT NULL AND pu.due_date<CURDATE() THEN pu.balance_due ELSE 0 END),0) overdue_debt,SUM(CASE WHEN pu.payment_status<>'paid' AND pu.due_date IS NOT NULL AND pu.due_date<CURDATE() THEN 1 ELSE 0 END) overdue_count FROM {$purchases} pu WHERE pu.purchase_status='received'");

        $case_summary=$wpdb->get_row("SELECT COUNT(*) total_cases,SUM(c.status IN ('selesai','diserahkan')) completed_cases,SUM(c.status NOT IN ('selesai','diserahkan','tidak_dapat_direpair')) active_cases,COALESCE(AVG(CASE WHEN c.completion_date IS NOT NULL THEN DATEDIFF(c.completion_date,c.intake_date) END),0) avg_turnaround FROM {$base['cases']} c WHERE 1=1 {$cw}");
        $returns=$wpdb->get_row("SELECT COUNT(*) total_returns,SUM(r.return_type='warranty_claim') warranty_claims,SUM(r.decision='covered') covered_claims,SUM(r.decision='partial') partial_claims,SUM(r.decision='rejected') rejected_claims FROM {$base['returns']} r WHERE 1=1 {$rw}");
        $stock=class_exists('EGMS_Inventory')?EGMS_Inventory::profit_summary('all'):(object)[];

        $cost_sub="SELECT case_id,SUM(part_cost) part_cost FROM (
            SELECT case_id,SUM(qty*unit_cost) part_cost FROM {$base['stock_movements']} WHERE movement_type='out' AND case_id IS NOT NULL GROUP BY case_id
            UNION ALL
            SELECT case_id,SUM(qty*cost_price) part_cost FROM {$base['items']} WHERE item_type='external_part' GROUP BY case_id
        ) egms_part_costs GROUP BY case_id";
        $top_jobs=$wpdb->get_results("SELECT i.id invoice_id,i.case_id,i.invoice_number,i.grand_total,i.paid_total,i.balance_due,i.issued_at,c.case_code,c.system_type,c.technician,cu.name customer_name,COALESCE(NULLIF(TRIM(cu.workshop_name),''),cu.name) customer_label,v.plate_number,v.brand,v.model,COALESCE(sc.part_cost,0) part_cost,(i.grand_total-COALESCE(sc.part_cost,0)) gross_profit FROM {$invoices} i INNER JOIN {$base['cases']} c ON c.id=i.case_id LEFT JOIN {$base['customers']} cu ON cu.id=c.customer_id LEFT JOIN {$base['vehicles']} v ON v.id=c.vehicle_id LEFT JOIN ({$cost_sub}) sc ON sc.case_id=c.id WHERE i.invoice_status='issued' {$iw} ORDER BY gross_profit DESC,i.grand_total DESC LIMIT 10");

        $workshop_expr="(cu.customer_type IN ('bengkel','bengkel_rekanan') OR (cu.workshop_name IS NOT NULL AND TRIM(cu.workshop_name)<>''))";
        $workshop_key="LOWER(TRIM(COALESCE(NULLIF(cu.workshop_name,''),cu.name)))";
        $top_workshops=$wpdb->get_results("SELECT MAX(TRIM(COALESCE(NULLIF(cu.workshop_name,''),cu.name))) workshop_name,COUNT(DISTINCT i.case_id) total_cases,COALESCE(SUM(i.grand_total),0) billed,COALESCE(SUM(i.paid_total),0) paid,COALESCE(SUM(i.balance_due),0) receivable,MAX(i.issued_at) last_invoice FROM {$invoices} i INNER JOIN {$base['cases']} c ON c.id=i.case_id INNER JOIN {$base['customers']} cu ON cu.id=c.customer_id WHERE i.invoice_status='issued' AND {$workshop_expr} {$iw} GROUP BY {$workshop_key} ORDER BY billed DESC,total_cases DESC LIMIT 10");

        $technicians=$wpdb->get_results("SELECT TRIM(c.technician) technician,COUNT(DISTINCT c.id) total_cases,SUM(c.status IN ('selesai','diserahkan')) completed_cases,COALESCE(AVG(CASE WHEN c.completion_date IS NOT NULL THEN DATEDIFF(c.completion_date,c.intake_date) END),0) avg_days,COALESCE(SUM(iv.grand_total),0) billed,COUNT(DISTINCT CASE WHEN r.return_type='warranty_claim' THEN r.id END) warranty_claims FROM {$base['cases']} c LEFT JOIN {$invoices} iv ON iv.case_id=c.id LEFT JOIN {$base['returns']} r ON r.return_case_id=c.id WHERE c.technician IS NOT NULL AND TRIM(c.technician)<>'' {$cw} GROUP BY TRIM(c.technician) ORDER BY completed_cases DESC,total_cases DESC LIMIT 20");

        $systems=$wpdb->get_results("SELECT COALESCE(NULLIF(TRIM(c.system_type),''),'Belum diisi') system_name,COUNT(DISTINCT c.id) total_cases,COALESCE(SUM(iv.grand_total),0) billed,COALESCE(AVG(CASE WHEN c.completion_date IS NOT NULL THEN DATEDIFF(c.completion_date,c.intake_date) END),0) avg_days FROM {$base['cases']} c LEFT JOIN {$invoices} iv ON iv.case_id=c.id WHERE 1=1 {$cw} GROUP BY system_name ORDER BY billed DESC,total_cases DESC LIMIT 10");

        $methods=$wpdb->get_results("SELECT p.payment_method,COUNT(*) transactions,COALESCE(SUM(p.amount),0) total FROM {$payments} p WHERE 1=1 {$pw} GROUP BY p.payment_method ORDER BY total DESC");
        $receivables=$wpdb->get_results("SELECT i.case_id,i.invoice_number,i.grand_total,i.paid_total,i.balance_due,i.due_date,i.payment_status,c.case_code,COALESCE(NULLIF(TRIM(cu.workshop_name),''),cu.name) customer_label,v.plate_number FROM {$invoices} i INNER JOIN {$base['cases']} c ON c.id=i.case_id LEFT JOIN {$base['customers']} cu ON cu.id=c.customer_id LEFT JOIN {$base['vehicles']} v ON v.id=c.vehicle_id WHERE i.invoice_status='issued' AND i.balance_due>0 ORDER BY (i.due_date IS NOT NULL AND i.due_date<CURDATE()) DESC,i.due_date ASC,i.balance_due DESC LIMIT 20");
        $supplier_debts=$wpdb->get_results("SELECT pu.id,pu.purchase_number,pu.supplier_invoice_no,pu.grand_total,pu.paid_total,pu.balance_due,pu.due_date,s.name supplier_name FROM {$purchases} pu LEFT JOIN {$suppliers} s ON s.id=pu.supplier_id WHERE pu.purchase_status='received' AND pu.balance_due>0 ORDER BY (pu.due_date IS NOT NULL AND pu.due_date<CURDATE()) DESC,pu.due_date ASC,pu.balance_due DESC LIMIT 20");

        $daily=in_array($period,['today','7','30','month','last_month'],true);
        $fmt=$daily?'%Y-%m-%d':'%Y-%m';
        $income_trend=$wpdb->get_results("SELECT bucket,COALESCE(SUM(total),0) total FROM (
            SELECT DATE_FORMAT(p.paid_at,'{$fmt}') bucket,SUM(p.amount) total FROM {$payments} p INNER JOIN {$invoices} i ON i.id=p.invoice_id WHERE i.invoice_status='issued' {$pw} GROUP BY bucket
            UNION ALL SELECT DATE_FORMAT(i.issued_at,'{$fmt}') bucket,SUM(i.down_payment) total FROM {$invoices} i WHERE i.invoice_status='issued' AND i.down_payment>0 {$iw} GROUP BY bucket
        ) egms_incoming GROUP BY bucket ORDER BY bucket ASC");
        $billing_trend=$wpdb->get_results("SELECT DATE_FORMAT(i.issued_at,'{$fmt}') bucket,COALESCE(SUM(i.grand_total),0) total FROM {$invoices} i WHERE i.invoice_status='issued' {$iw} GROUP BY bucket ORDER BY bucket ASC");
        $supplier_trend=$wpdb->get_results("SELECT DATE_FORMAT(pp.paid_at,'{$fmt}') bucket,COALESCE(SUM(pp.amount),0) total FROM {$purchase_payments} pp WHERE pp.voided_at IS NULL {$suppw} GROUP BY bucket ORDER BY bucket ASC");
        $trend=[];
        foreach([['rows'=>$billing_trend,'key'=>'billed'],['rows'=>$income_trend,'key'=>'received'],['rows'=>$supplier_trend,'key'=>'supplier_paid']] as $set){
            foreach($set['rows'] as $row){$bucket=(string)$row->bucket;if(!isset($trend[$bucket]))$trend[$bucket]=['bucket'=>$bucket,'billed'=>0,'received'=>0,'supplier_paid'=>0];$trend[$bucket][$set['key']]=(float)$row->total;}
        }
        ksort($trend);$trend=array_values($trend);if(count($trend)>24)$trend=array_slice($trend,-24);

        $data=[
            'period'=>$period,'invoice'=>$invoice?: (object)[],'income'=>$income?: (object)[],'outstanding'=>$outstanding?: (object)[],
            'sales'=>$sales?: (object)[],'part_cost'=>$part_cost,'stock_part_cost'=>$stock_part_cost,'external_part_cost'=>$external_part_cost,'gross_profit'=>$gross_profit,'profit_verified'=>$profit_verified,'profit_issues'=>$profit_issues,'purchase'=>$purchase?: (object)[],
            'supplier_paid'=>$supplier_paid,'supplier_debt'=>$supplier_debt?: (object)[],'case_summary'=>$case_summary?: (object)[],
            'returns'=>$returns?: (object)[],'stock'=>$stock?: (object)[],'top_jobs'=>$top_jobs?:[],'top_workshops'=>$top_workshops?:[],
            'technicians'=>$technicians?:[],'systems'=>$systems?:[],'methods'=>$methods?:[],'receivables'=>$receivables?:[],
            'supplier_debts'=>$supplier_debts?:[],'trend'=>$trend,'cash_difference'=>(float)($income->received??0)-$supplier_paid
        ];
        return self::cache_set('report',$period,$data);
    }

    private static function report_url($period,$mobile=false){
        return $mobile?add_query_arg(['screen'=>'owner-report','report_period'=>$period],home_url('/egms-mobile/')):admin_url('admin.php?page=egms-owner-reports&report_period='.$period);
    }

    private static function export_url($period){
        return wp_nonce_url(admin_url('admin-post.php?action=egms_owner_export_report&report_period='.rawurlencode($period)),'egms_owner_export_report');
    }

    public static function export_report(){
        if(!current_user_can('egms_owner_access'))wp_die('Akses owner diperlukan.');
        check_admin_referer('egms_owner_export_report');
        $period=self::normalize_report_period($_GET['report_period']??'month');
        $d=self::report_data($period);
        $cashier_summary=EGMS_Cashier::financial_summary($period);
        $filename='laporan-owner-egms-'.wp_date('Ymd-His').'.csv';
        nocache_headers();
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="'.$filename.'"');
        echo "\xEF\xBB\xBF";
        $out=fopen('php://output','w');
        fputcsv($out,['LAPORAN OWNER EGMS',self::report_label($period)]);
        fputcsv($out,[]);
        $summary=[
            ['Total PKB',(int)($d['case_summary']->total_cases??0)],['PKB Selesai',(int)($d['case_summary']->completed_cases??0)],
            ['Total Tagihan (nota periode)',(float)$cashier_summary->billed],['Pembayaran atas Nota Periode',(float)$cashier_summary->paid],
            ['Tagihan Customer (nota periode)',(float)$cashier_summary->outstanding],['Kas diterima menurut tanggal bayar',(float)($d['income']->received??0)],['Penjualan Jasa',(float)($d['sales']->service_sales??0)],
            ['Penjualan Sparepart',(float)($d['sales']->part_sales??0)],['Modal Sparepart Stok',(float)($d['stock_part_cost']??0)],
            ['Modal Sparepart Luar Stok',(float)($d['external_part_cost']??0)],['Total Modal Sparepart',(float)$d['part_cost']],
            ['Laba Kotor Terukur',!empty($d['profit_verified'])?(float)$d['gross_profit']:'BELUM TERVERIFIKASI'],['Pembelian Sparepart',(float)($d['purchase']->purchase_total??0)],
            ['Pembayaran Supplier',(float)$d['supplier_paid']],['Utang Supplier Saat Ini',(float)($d['supplier_debt']->debt??0)],
            ['Selisih Kas Masuk - Bayar Supplier',(float)$d['cash_difference']]
        ];
        fputcsv($out,['RINGKASAN','NILAI']);foreach($summary as $row)fputcsv($out,$row);
        fputcsv($out,[]);fputcsv($out,[!empty($d['profit_verified'])?'PEKERJAAN PALING MENGUNTUNGKAN':'PEKERJAAN - MODAL BELUM TERVERIFIKASI']);fputcsv($out,['PKB','Customer','Kendaraan','Tagihan','Modal Sparepart','Laba Kotor']);
        foreach($d['top_jobs'] as $r)fputcsv($out,[$r->case_code,$r->customer_label,trim($r->plate_number.' '.$r->brand.' '.$r->model),(float)$r->grand_total,(float)$r->part_cost,!empty($d['profit_verified'])?(float)$r->gross_profit:'BELUM TERVERIFIKASI']);
        fputcsv($out,[]);fputcsv($out,['PELANGGAN BENGKEL']);fputcsv($out,['Bengkel','PKB','Tagihan','Terbayar','Piutang']);
        foreach($d['top_workshops'] as $r)fputcsv($out,[$r->workshop_name,(int)$r->total_cases,(float)$r->billed,(float)$r->paid,(float)$r->receivable]);
        fputcsv($out,[]);fputcsv($out,['PRODUKTIVITAS TEKNISI']);fputcsv($out,['Teknisi','Total PKB','Selesai','Rata-rata Hari','Tagihan','Klaim Garansi']);
        foreach($d['technicians'] as $r)fputcsv($out,[$r->technician,(int)$r->total_cases,(int)$r->completed_cases,round((float)$r->avg_days,1),(float)$r->billed,(int)$r->warranty_claims]);
        fputcsv($out,[]);fputcsv($out,['PIUTANG CUSTOMER']);fputcsv($out,['Nota','PKB','Customer','Plat','Total','Terbayar','Sisa','Jatuh Tempo']);
        foreach($d['receivables'] as $r)fputcsv($out,[$r->invoice_number,$r->case_code,$r->customer_label,$r->plate_number,(float)$r->grand_total,(float)$r->paid_total,(float)$r->balance_due,$r->due_date]);
        fputcsv($out,[]);fputcsv($out,['UTANG SUPPLIER']);fputcsv($out,['Pembelian','Supplier','Total','Terbayar','Sisa','Jatuh Tempo']);
        foreach($d['supplier_debts'] as $r)fputcsv($out,[$r->purchase_number,$r->supplier_name,(float)$r->grand_total,(float)$r->paid_total,(float)$r->balance_due,$r->due_date]);
        fclose($out);exit;
    }

    public static function reports_page(){
        if(!current_user_can('egms_owner_access'))wp_die('Akses owner diperlukan.');
        self::render_reports(false);
    }

    public static function mobile_reports(){
        if(!current_user_can('egms_owner_access')){echo '<main class="egmsm-main"><section class="egmsm-card">Akses owner diperlukan.</section></main>';return;}
        self::render_reports(true);
    }

    private static function render_reports($mobile=false){
        $period=self::normalize_report_period($_GET['report_period']??'month');
        $d=self::report_data($period);
        $cashier_summary=EGMS_Cashier::financial_summary($period);
        $inv=$d['invoice'];$income=$d['income'];$out=$d['outstanding'];$sales=$d['sales'];$pur=$d['purchase'];$debt=$d['supplier_debt'];$cases=$d['case_summary'];$returns=$d['returns'];$stock=$d['stock'];
        $max_trend=1;foreach($d['trend'] as $r)$max_trend=max($max_trend,$r['billed'],$r['received'],$r['supplier_paid']);
        $max_workshop=1;foreach($d['top_workshops'] as $r)$max_workshop=max($max_workshop,(float)$r->billed);
        $form_action=$mobile?home_url('/egms-mobile/'):admin_url('admin.php');
        $main_class=$mobile?'egmsm-main egmsm-owner-report':'wrap egms-wrap egms-owner-report';
        ?>
        <<?php echo $mobile?'main':'div';?> class="<?php echo esc_attr($main_class);?>">
            <?php if($mobile):?>
                <nav class="egmsm-role-nav"><a href="<?php echo esc_url(add_query_arg(['screen'=>'owner'],home_url('/egms-mobile/')));?>">Owner Dashboard</a><a class="active" href="<?php echo esc_url(self::report_url($period,true));?>">Laporan Owner</a><a href="<?php echo esc_url(add_query_arg(['screen'=>'jobs'],home_url('/egms-mobile/')));?>">Operasional</a><a href="<?php echo esc_url(add_query_arg(['screen'=>'cashier'],home_url('/egms-mobile/')));?>">Kasir</a><a href="<?php echo esc_url(add_query_arg(['screen'=>'purchases'],home_url('/egms-mobile/')));?>">Pembelian</a></nav>
                <section class="egmsm-owner-hero"><div><span>📊 EDMOND AUTO GARAGE</span><h1>Laporan Owner</h1><p>Ringkasan keuangan dan operasional bengkel.</p></div></section>
            <?php else:?><div class="egms-owner-head"><div><h1>Laporan Owner</h1><p>Laporan bisnis Edmond Auto Garage — <?php echo esc_html(self::report_label($period));?>.</p></div></div><?php endif;?>

            <section class="<?php echo $mobile?'egmsm-card':'egms-panel';?> egms-report-filter">
                <form method="get" action="<?php echo esc_url($form_action);?>">
                    <?php if($mobile):?><input type="hidden" name="screen" value="owner-report"><?php else:?><input type="hidden" name="page" value="egms-owner-reports"><?php endif;?>
                    <label>Periode<select name="report_period" onchange="this.form.submit()"><?php foreach(self::report_periods() as $key=>$label):?><option value="<?php echo esc_attr($key);?>" <?php selected($period,$key);?>><?php echo esc_html($label);?></option><?php endforeach;?></select></label>
                    <div class="egms-report-actions"><a class="<?php echo $mobile?'egmsm-secondary':'button';?>" href="<?php echo esc_url(self::export_url($period));?>">⬇️ Export Excel (CSV)</a><button type="button" class="<?php echo $mobile?'egmsm-secondary':'button';?>" onclick="window.print()">🖨️ Cetak PDF</button></div>
                </form>
            </section>

            <nav class="egms-report-jump" aria-label="Navigasi laporan"><a href="#egms-report-summary">Ringkasan</a><a href="#egms-report-profit">Pendapatan &amp; Operasional</a><a href="#egms-report-trend">Tren Kas</a><a href="#egms-report-ranking">Pelanggan &amp; Pekerjaan</a><a href="#egms-report-team">Tim &amp; Layanan</a><a href="#egms-report-debt">Piutang &amp; Utang</a></nav>

            <section id="egms-report-summary" class="<?php echo $mobile?'egmsm-owner-summary egms-report-summary':'egms-owner-cards egms-report-summary';?>">
                <div><small>Total Tagihan (nota periode)</small><strong><?php echo esc_html(self::money($cashier_summary->billed));?></strong></div>
                <div><small>Pembayaran atas nota periode</small><strong><?php echo esc_html(self::money($cashier_summary->paid));?></strong></div>
                <div><small>Tagihan Customer (nota periode)</small><strong><?php echo esc_html(self::money($cashier_summary->outstanding));?></strong></div>
                <div><small>Laba Kotor Terukur</small><strong><?php echo !empty($d['profit_verified'])?esc_html(self::money($d['gross_profit'])):'Perlu cek modal';?></strong></div>
                <div><small>Pembelian Sparepart</small><strong><?php echo esc_html(self::money($pur->purchase_total??0));?></strong></div>
                <div><small>Utang Supplier</small><strong><?php echo esc_html(self::money($debt->debt??0));?></strong></div>
                <div><small>Kas diterima pada periode (tgl bayar)</small><strong><?php echo esc_html(self::money($income->received??0));?></strong></div>
                <div><small>Selisih Kas*</small><strong><?php echo esc_html(self::money($d['cash_difference']));?></strong></div>
                <div><small>Rata-rata Nota</small><strong><?php echo esc_html(self::money($inv->average_invoice??0));?></strong></div>
            </section>

            <div id="egms-report-profit" class="egms-report-grid">
                <section class="<?php echo $mobile?'egmsm-card':'egms-panel';?> egms-report-card"><h2>Rincian Pendapatan &amp; Laba</h2><dl class="egms-report-kpi-list"><div><dt>Penjualan jasa</dt><dd><?php echo esc_html(self::money($sales->service_sales??0));?></dd></div><div><dt>Penjualan sparepart</dt><dd><?php echo esc_html(self::money($sales->part_sales??0));?></dd></div><div><dt>Biaya lainnya</dt><dd><?php echo esc_html(self::money($sales->other_sales??0));?></dd></div><div><dt>Diskon</dt><dd>- <?php echo esc_html(self::money($inv->discount??0));?></dd></div><div><dt>Modal sparepart stok</dt><dd>- <?php echo esc_html(self::money($d['stock_part_cost']??0));?></dd></div><div><dt>Modal sparepart luar stok</dt><dd>- <?php echo esc_html(self::money($d['external_part_cost']??0));?></dd></div><div><dt>Total modal sparepart</dt><dd>- <?php echo esc_html(self::money($d['part_cost']));?></dd></div><div class="is-total"><dt>Laba kotor terukur</dt><dd><?php echo !empty($d['profit_verified'])?esc_html(self::money($d['gross_profit'])):'Belum dapat diverifikasi';?></dd></div></dl><?php if(empty($d['profit_verified'])):?><p class="egms-v52-warning">⚠️ Data laba belum lengkap: <?php echo esc_html(implode('; ',$d['profit_issues']));?>. Nilai tagihan tidak boleh dianggap sebagai laba.</p><?php endif;?><p class="description">Laba kotor terukur = tagihan final dikurangi modal sparepart yang tercatat. Bukan laba bersih; gaji, listrik, sewa, pajak, dan biaya operasional belum dikurangi.</p></section>
                <section class="<?php echo $mobile?'egmsm-card':'egms-panel';?> egms-report-card"><h2>Operasional &amp; Garansi</h2><dl class="egms-report-kpi-list"><div><dt>Total PKB</dt><dd><?php echo (int)($cases->total_cases??0);?></dd></div><div><dt>PKB selesai</dt><dd><?php echo (int)($cases->completed_cases??0);?></dd></div><div><dt>PKB aktif</dt><dd><?php echo (int)($cases->active_cases??0);?></dd></div><div><dt>Rata-rata pengerjaan</dt><dd><?php echo esc_html(number_format_i18n((float)($cases->avg_turnaround??0),1));?> hari</dd></div><div><dt>Klaim garansi</dt><dd><?php echo (int)($returns->warranty_claims??0);?></dd></div><div><dt>Ditanggung garansi</dt><dd><?php echo (int)($returns->covered_claims??0);?></dd></div><div><dt>Stok menipis</dt><dd><?php echo (int)($stock->low_stock??0);?> SKU</dd></div><div><dt>Nilai persediaan</dt><dd><?php echo esc_html(self::money($stock->stock_value??0));?></dd></div></dl></section>
            </div>

            <section id="egms-report-trend" class="<?php echo $mobile?'egmsm-card':'egms-panel';?> egms-report-card"><h2>Tren Tagihan &amp; Arus Kas</h2><?php if(!$d['trend']):?><p>Belum ada transaksi pada periode ini.</p><?php else:?><div class="egms-report-trend"><?php foreach($d['trend'] as $r):$label=strlen($r['bucket'])===10?mysql2date('d/m',$r['bucket']):mysql2date('m/Y',$r['bucket'].'-01');?><article><div><strong><?php echo esc_html($label);?></strong><small>Tagihan <?php echo esc_html(self::money($r['billed']));?> · Masuk <?php echo esc_html(self::money($r['received']));?> · Supplier <?php echo esc_html(self::money($r['supplier_paid']));?></small></div><div class="egms-report-bars"><i class="is-billed" style="width:<?php echo esc_attr(round($r['billed']/$max_trend*100));?>%"></i><i class="is-income" style="width:<?php echo esc_attr(round($r['received']/$max_trend*100));?>%"></i><i class="is-out" style="width:<?php echo esc_attr(round($r['supplier_paid']/$max_trend*100));?>%"></i></div></article><?php endforeach;?></div><div class="egms-report-legend"><span>Tagihan</span><span>Pembayaran masuk</span><span>Bayar supplier</span></div><?php endif;?></section>

            <div id="egms-report-ranking" class="egms-report-grid">
                <section class="<?php echo $mobile?'egmsm-card':'egms-panel';?> egms-report-card"><h2><?php echo !empty($d['profit_verified'])?'Pekerjaan Paling Menguntungkan':'Pekerjaan — Perlu Cek Modal';?></h2>
                <?php if($mobile):?><div class="egms-report-drill-list" aria-label="Daftar pekerjaan, tekan untuk melihat atau mengedit PKB">
                    <?php if(!$d['top_jobs']):?><p>Belum ada nota pada periode ini.</p><?php endif;?>
                    <?php foreach($d['top_jobs'] as $r):?><a class="egms-report-drill-item" href="<?php echo esc_url(self::drill_url('case',$r->case_id,$period));?>"><span class="egms-report-drill-top"><strong><?php echo esc_html($r->case_code);?></strong><b>Detail &amp; Edit PKB ›</b></span><small><?php echo esc_html(trim($r->plate_number.' '.$r->brand.' '.$r->model));?></small><small><?php echo esc_html($r->customer_label);?></small><span class="egms-report-drill-meta"><span>Tagihan <b><?php echo esc_html(self::money($r->grand_total));?></b></span><span>Laba <b><?php echo !empty($d['profit_verified'])?esc_html(self::money($r->gross_profit)):'Perlu cek modal';?></b></span></span></a><?php endforeach;?>
                </div><?php else:?><div class="egms-report-table"><table><thead><tr><th>PKB</th><th>Customer</th><th>Tagihan</th><th>Laba Kotor</th></tr></thead><tbody>
                    <?php if(!$d['top_jobs']):?><tr><td colspan="4">Belum ada nota pada periode ini.</td></tr><?php endif;?>
                    <?php foreach($d['top_jobs'] as $r):?><tr><td><a href="<?php echo esc_url(self::drill_url('case',$r->case_id,$period));?>">Buka <?php echo esc_html($r->case_code);?> ↗</a><small><?php echo esc_html(trim($r->plate_number.' '.$r->brand.' '.$r->model));?></small></td><td><?php echo esc_html($r->customer_label);?></td><td><?php echo esc_html(self::money($r->grand_total));?></td><td><b><?php echo !empty($d['profit_verified'])?esc_html(self::money($r->gross_profit)):'Belum diverifikasi';?></b><small>Modal part <?php echo esc_html(self::money($r->part_cost));?></small></td></tr><?php endforeach;?></tbody></table></div><?php endif;?>
                </section>
                <section class="<?php echo $mobile?'egmsm-card':'egms-panel';?> egms-report-card"><h2>Bengkel Pelanggan Terbesar</h2><?php if(!$d['top_workshops']):?><p>Belum ada transaksi customer bengkel.</p><?php else:?><div class="egms-report-ranking egms-report-ranking-links">
                <?php foreach($d['top_workshops'] as $i=>$r):$pct=round((float)$r->billed/$max_workshop*100);?><a href="<?php echo esc_url(self::drill_url('workshop',$r->workshop_name,$period,'invoice'));?>" class="egms-report-workshop-link" aria-label="Lihat PKB bengkel <?php echo esc_attr($r->workshop_name);?>"><div><b>#<?php echo $i+1;?></b><span><strong><?php echo esc_html($r->workshop_name);?></strong><small><?php echo (int)$r->total_cases;?> PKB · tagihan customer <?php echo esc_html(self::money($r->receivable));?></small></span><em><?php echo esc_html(self::money($r->billed));?></em><span class="egms-report-drill-arrow">›</span></div><i><u style="width:<?php echo esc_attr($pct);?>%"></u></i></a><?php endforeach;?></div><?php endif;?></section>
            </div>

            <div id="egms-report-team" class="egms-report-grid">
                <section class="<?php echo $mobile?'egmsm-card':'egms-panel';?> egms-report-card"><h2>Produktivitas Teknisi</h2>
                <?php if($mobile):?><div class="egms-report-drill-list"><?php if(!$d['technicians']):?><p>Belum ada data teknisi.</p><?php endif;?><?php foreach($d['technicians'] as $r):?><a class="egms-report-drill-item" href="<?php echo esc_url(self::drill_url('technician',$r->technician,$period));?>"><span class="egms-report-drill-top"><strong><?php echo esc_html($r->technician);?></strong><b>Lihat PKB ›</b></span><small><?php echo (int)$r->total_cases;?> PKB · <?php echo (int)$r->completed_cases;?> selesai · <?php echo (int)$r->warranty_claims;?> klaim</small><span class="egms-report-drill-meta">Tagihan <b><?php echo esc_html(self::money($r->billed));?></b></span></a><?php endforeach;?></div>
                <?php else:?><div class="egms-report-table"><table><thead><tr><th>Teknisi</th><th>PKB</th><th>Selesai</th><th>Rata-rata</th><th>Tagihan</th><th>Klaim</th></tr></thead><tbody><?php if(!$d['technicians']):?><tr><td colspan="6">Belum ada data teknisi.</td></tr><?php endif;?><?php foreach($d['technicians'] as $r):?><tr><td><a href="<?php echo esc_url(self::drill_url('technician',$r->technician,$period));?>"><b><?php echo esc_html($r->technician);?> ↗</b></a></td><td><?php echo (int)$r->total_cases;?></td><td><?php echo (int)$r->completed_cases;?></td><td><?php echo esc_html(number_format_i18n((float)$r->avg_days,1));?> hari</td><td><?php echo esc_html(self::money($r->billed));?></td><td><?php echo (int)$r->warranty_claims;?></td></tr><?php endforeach;?></tbody></table></div><?php endif;?></section>
                <section class="<?php echo $mobile?'egmsm-card':'egms-panel';?> egms-report-card"><h2>Layanan / Modul</h2>
                <?php if($mobile):?><div class="egms-report-drill-list"><?php if(!$d['systems']):?><p>Belum ada data layanan.</p><?php endif;?><?php foreach($d['systems'] as $r):?><a class="egms-report-drill-item" href="<?php echo esc_url(self::drill_url('service',$r->system_name,$period));?>"><span class="egms-report-drill-top"><strong><?php echo esc_html($r->system_name);?></strong><b>Lihat PKB ›</b></span><small><?php echo (int)$r->total_cases;?> PKB · rata-rata <?php echo esc_html(number_format_i18n((float)$r->avg_days,1));?> hari</small><span class="egms-report-drill-meta">Tagihan <b><?php echo esc_html(self::money($r->billed));?></b></span></a><?php endforeach;?></div>
                <?php else:?><div class="egms-report-table"><table><thead><tr><th>Sistem</th><th>PKB</th><th>Tagihan</th><th>Rata-rata</th></tr></thead><tbody><?php if(!$d['systems']):?><tr><td colspan="4">Belum ada data layanan.</td></tr><?php endif;?><?php foreach($d['systems'] as $r):?><tr><td><a href="<?php echo esc_url(self::drill_url('service',$r->system_name,$period));?>"><b><?php echo esc_html($r->system_name);?> ↗</b></a></td><td><?php echo (int)$r->total_cases;?></td><td><?php echo esc_html(self::money($r->billed));?></td><td><?php echo esc_html(number_format_i18n((float)$r->avg_days,1));?> hari</td></tr><?php endforeach;?></tbody></table></div><?php endif;?></section>
            </div>

            <div id="egms-report-debt" class="egms-report-grid">
                <section class="<?php echo $mobile?'egmsm-card':'egms-panel';?> egms-report-card"><h2>Piutang Customer</h2><p><b><?php echo esc_html(self::money($out->receivable??0));?></b> belum diterima · <b><?php echo esc_html(self::money($out->overdue_receivable??0));?></b> jatuh tempo.</p>
                <?php if($mobile):?><div class="egms-report-drill-list"><?php if(!$d['receivables']):?><p>Tidak ada piutang.</p><?php endif;?><?php foreach($d['receivables'] as $r):$overdue=$r->due_date&&$r->due_date<wp_date('Y-m-d');?><a class="egms-report-drill-item <?php echo $overdue?'is-overdue':'';?>" href="<?php echo esc_url(self::drill_url('invoice',$r->case_id,$period));?>"><span class="egms-report-drill-top"><strong><?php echo esc_html($r->invoice_number);?></strong><b>Buka Kasir ›</b></span><small><?php echo esc_html($r->customer_label.' · '.$r->plate_number);?></small><span class="egms-report-drill-meta"><span>Sisa <b><?php echo esc_html(self::money($r->balance_due));?></b></span><span>Tempo <b><?php echo esc_html($r->due_date?mysql2date('d/m/Y',$r->due_date):'-');?></b></span></span></a><?php endforeach;?></div>
                <?php else:?><div class="egms-report-table"><table><thead><tr><th>Nota / Customer</th><th>Jatuh Tempo</th><th>Sisa</th></tr></thead><tbody><?php if(!$d['receivables']):?><tr><td colspan="3">Tidak ada piutang.</td></tr><?php endif;?><?php foreach($d['receivables'] as $r):?><tr><td><a href="<?php echo esc_url(self::drill_url('invoice',$r->case_id,$period));?>">Buka <?php echo esc_html($r->invoice_number);?> ↗</a><small><?php echo esc_html($r->customer_label.' · '.$r->plate_number);?></small></td><td><?php echo esc_html($r->due_date?mysql2date('d/m/Y',$r->due_date):'-');?></td><td><b><?php echo esc_html(self::money($r->balance_due));?></b></td></tr><?php endforeach;?></tbody></table></div><?php endif;?></section>
                <section class="<?php echo $mobile?'egmsm-card':'egms-panel';?> egms-report-card"><h2>Utang Supplier</h2><p><b><?php echo esc_html(self::money($debt->debt??0));?></b> belum dibayar · <b><?php echo esc_html(self::money($debt->overdue_debt??0));?></b> jatuh tempo.</p>
                <?php if($mobile):?><div class="egms-report-drill-list"><?php if(!$d['supplier_debts']):?><p>Tidak ada utang supplier.</p><?php endif;?><?php foreach($d['supplier_debts'] as $r):$overdue=$r->due_date&&$r->due_date<wp_date('Y-m-d');?><a class="egms-report-drill-item <?php echo $overdue?'is-overdue':'';?>" href="<?php echo esc_url(self::drill_url('purchase',$r->id,$period));?>"><span class="egms-report-drill-top"><strong><?php echo esc_html($r->purchase_number);?></strong><b>Buka Pembelian ›</b></span><small><?php echo esc_html($r->supplier_name);?></small><span class="egms-report-drill-meta"><span>Sisa <b><?php echo esc_html(self::money($r->balance_due));?></b></span><span>Tempo <b><?php echo esc_html($r->due_date?mysql2date('d/m/Y',$r->due_date):'-');?></b></span></span></a><?php endforeach;?></div>
                <?php else:?><div class="egms-report-table"><table><thead><tr><th>Pembelian / Supplier</th><th>Jatuh Tempo</th><th>Sisa</th></tr></thead><tbody><?php if(!$d['supplier_debts']):?><tr><td colspan="3">Tidak ada utang supplier.</td></tr><?php endif;?><?php foreach($d['supplier_debts'] as $r):?><tr><td><a href="<?php echo esc_url(self::drill_url('purchase',$r->id,$period));?>">Buka <?php echo esc_html($r->purchase_number);?> ↗</a><small><?php echo esc_html($r->supplier_name);?></small></td><td><?php echo esc_html($r->due_date?mysql2date('d/m/Y',$r->due_date):'-');?></td><td><b><?php echo esc_html(self::money($r->balance_due));?></b></td></tr><?php endforeach;?></tbody></table></div><?php endif;?></section>
            </div>

            <section class="<?php echo $mobile?'egmsm-card':'egms-panel';?> egms-report-card"><h2>Metode Pembayaran Customer</h2><div class="egms-report-methods"><?php if(!$d['methods']):?><p>Belum ada pembayaran pada periode ini.</p><?php endif;foreach($d['methods'] as $r):?><article><span><?php echo esc_html(self::payment_method_label($r->payment_method));?></span><strong><?php echo esc_html(self::money($r->total));?></strong><small><?php echo (int)$r->transactions;?> transaksi</small></article><?php endforeach;?></div></section>
            <p class="description egms-report-note">*Selisih kas hanya menghitung pembayaran customer yang masuk dikurangi pembayaran supplier. Belum termasuk gaji, sewa, listrik, pajak, dan pengeluaran operasional lain.</p>
        </<?php echo $mobile?'main':'div';?>>
        <?php
    }

}

