<?php
if (!defined('ABSPATH')) exit;

class EOMS_Office_Cash {
    const DB_VERSION='1.5.0';
    public static function table(){ global $wpdb; return $wpdb->prefix.'eoms_office_cash'; }
    public static function init(){
        add_action('plugins_loaded',[__CLASS__,'maybe_upgrade'],30);
        add_action('admin_post_eoms_save_office_cash',[__CLASS__,'save']);
        add_action('admin_post_eoms_approve_office_cash',[__CLASS__,'approve']);
        add_action('admin_post_eoms_void_office_cash',[__CLASS__,'void']);
        add_action('admin_post_eoms_export_office_cash',[__CLASS__,'export']);
    }
    public static function maybe_upgrade(){
        $v=get_option('eoms_office_cash_db_version',''); if(version_compare((string)$v,self::DB_VERSION,'>=')) return;
        global $wpdb; require_once ABSPATH.'wp-admin/includes/upgrade.php'; $t=self::table(); $charset=$wpdb->get_charset_collate();
        dbDelta("CREATE TABLE $t (
          id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
          transaction_date DATE NOT NULL,
          flow_type VARCHAR(20) NOT NULL,
          category VARCHAR(80) NOT NULL,
          description VARCHAR(255) NOT NULL,
          counterparty VARCHAR(190) DEFAULT '',
          amount DECIMAL(16,2) NOT NULL DEFAULT 0,
          payment_method VARCHAR(60) DEFAULT '',
          attachment_id BIGINT UNSIGNED NULL,
          status VARCHAR(20) NOT NULL DEFAULT 'pending',
          source_type VARCHAR(40) DEFAULT 'manual',
          source_id BIGINT UNSIGNED NULL,
          notes TEXT NULL,
          created_by BIGINT UNSIGNED NOT NULL,
          approved_by BIGINT UNSIGNED NULL,
          approved_at DATETIME NULL,
          created_at DATETIME NOT NULL,
          updated_at DATETIME NOT NULL,
          PRIMARY KEY (id),
          KEY transaction_date (transaction_date), KEY status (status), KEY flow_type (flow_type),
          KEY source_ref (source_type,source_id), KEY category (category)
        ) $charset;");
        update_option('eoms_office_cash_db_version',self::DB_VERSION,false);
    }
    public static function categories(){ return ['Gaji Karyawan','Kasbon Karyawan','Operasional Bengkel','Listrik','Internet','Sewa','Konsumsi','Transport / Bensin','Alat Kantor','Perawatan Fasilitas','Pajak / Iuran','Pembelian Aset','Pribadi Owner','Transfer Internal','Pendapatan Lain','Koreksi','Lainnya']; }
    public static function methods(){ return ['Tunai','Transfer BCA','Transfer Mandiri','QRIS','E-Wallet','Lainnya']; }
    public static function status_label($s){ return ['pending'=>'Menunggu Approval','approved'=>'Disetujui','void'=>'Dibatalkan'][$s]??ucfirst($s); }
    public static function month_default(){ return current_time('Y-m'); }
    public static function month_bounds($month){ if(!preg_match('/^\\d{4}-\\d{2}$/',$month)) $month=self::month_default(); return [$month.'-01',date('Y-m-t',strtotime($month.'-01'))]; }
    public static function summary($month=''){
        global $wpdb; $month=$month?:self::month_default(); [$from,$to]=self::month_bounds($month); $t=self::table();
        $income=(float)$wpdb->get_var($wpdb->prepare("SELECT COALESCE(SUM(amount),0) FROM $t WHERE status='approved' AND flow_type='income' AND transaction_date BETWEEN %s AND %s",$from,$to));
        $expense=(float)$wpdb->get_var($wpdb->prepare("SELECT COALESCE(SUM(amount),0) FROM $t WHERE status='approved' AND flow_type='expense' AND transaction_date BETWEEN %s AND %s",$from,$to));
        $pending=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $t WHERE status='pending' AND transaction_date BETWEEN %s AND %s",$from,$to));
        return ['income'=>$income,'expense'=>$expense,'net'=>$income-$expense,'pending'=>$pending];
    }
    public static function record_auto($source_type,$source_id,$flow,$category,$description,$amount,$method,$date,$counterparty='',$notes=''){
        if((float)$amount<=0) return false; global $wpdb; $t=self::table();
        $exists=(int)$wpdb->get_var($wpdb->prepare("SELECT id FROM $t WHERE source_type=%s AND source_id=%d AND status<>'void' LIMIT 1",$source_type,$source_id));
        if($exists) return $exists;
        $now=current_time('mysql'); $wpdb->insert($t,[
            'transaction_date'=>$date,'flow_type'=>$flow,'category'=>$category,'description'=>$description,'counterparty'=>$counterparty,
            'amount'=>$amount,'payment_method'=>$method,'status'=>'approved','source_type'=>$source_type,'source_id'=>$source_id,'notes'=>$notes,
            'created_by'=>get_current_user_id()?:1,'approved_by'=>get_current_user_id()?:1,'approved_at'=>$now,'created_at'=>$now,'updated_at'=>$now
        ]); return (int)$wpdb->insert_id;
    }
    public static function upload_attachment($field){
        if(empty($_FILES[$field]['name'])) return 0; if((int)$_FILES[$field]['size']>8*1024*1024) wp_die('Bukti transaksi maksimal 8 MB.');
        require_once ABSPATH.'wp-admin/includes/file.php'; require_once ABSPATH.'wp-admin/includes/media.php'; require_once ABSPATH.'wp-admin/includes/image.php';
        $id=media_handle_upload($field,0,[],['test_form'=>false,'mimes'=>['jpg|jpeg|jpe'=>'image/jpeg','png'=>'image/png','webp'=>'image/webp','pdf'=>'application/pdf']]);
        if(is_wp_error($id)) wp_die('Bukti gagal diunggah: '.esc_html($id->get_error_message())); return (int)$id;
    }
    public static function page(){
        if(!EOMS_Office::manager()) wp_die('Akses ditolak.'); global $wpdb; $t=self::table();
        $month=sanitize_text_field($_GET['month']??self::month_default()); if(!preg_match('/^\\d{4}-\\d{2}$/',$month)) $month=self::month_default();
        $status=sanitize_text_field($_GET['status']??'all'); [$from,$to]=self::month_bounds($month); $where='transaction_date BETWEEN %s AND %s'; $args=[$from,$to];
        if(in_array($status,['pending','approved','void'],true)){ $where.=' AND status=%s'; $args[]=$status; }
        $rows=$wpdb->get_results($wpdb->prepare("SELECT * FROM $t WHERE $where ORDER BY transaction_date DESC,id DESC",...$args)); $sum=self::summary($month);
        $export=wp_nonce_url(admin_url('admin-post.php?action=eoms_export_office_cash&month='.$month),'eoms_export_office_cash_'.$month);
        ?>
        <div class="wrap eoms-wrap"><div class="eoms-head"><div><span>KEUANGAN KANTOR</span><h1>Kas Kantor & Operasional</h1><p>Catat arus kas internal, bukti transaksi, payroll, dan kasbon.</p></div><a class="eoms-btn" href="<?php echo esc_url(admin_url('admin.php?page=eoms')); ?>">← Dashboard</a></div>
        <?php if(!empty($_GET['cash_saved'])) echo '<div class="notice notice-success"><p>Transaksi kas kantor tersimpan.</p></div>'; if(!empty($_GET['cash_approved'])) echo '<div class="notice notice-success"><p>Transaksi disetujui.</p></div>'; ?>
        <div class="eoms-grid eoms-office-cash-grid"><div class="eoms-stat"><small>Pemasukan</small><strong class="eoms-office-money in"><?php echo esc_html(EOMS_Office::money($sum['income'])); ?></strong></div><div class="eoms-stat"><small>Pengeluaran</small><strong class="eoms-office-money out"><?php echo esc_html(EOMS_Office::money($sum['expense'])); ?></strong></div><div class="eoms-stat"><small>Arus Kas Bersih</small><strong class="eoms-office-money"><?php echo esc_html(EOMS_Office::money($sum['net'])); ?></strong></div><div class="eoms-stat"><small>Menunggu Approval</small><strong><?php echo (int)$sum['pending']; ?></strong></div></div>
        <div class="eoms-card"><details><summary><b>➕ Catat Transaksi Kantor</b></summary><form class="eoms-form eoms-office-form" method="post" enctype="multipart/form-data" action="<?php echo esc_url(admin_url('admin-post.php')); ?>"><?php wp_nonce_field('eoms_save_office_cash'); ?><input type="hidden" name="action" value="eoms_save_office_cash"><div class="eoms-formgrid">
        <label>Tanggal<input type="date" name="transaction_date" required value="<?php echo esc_attr(EOMS_Office::today()); ?>"></label><label>Jenis<select name="flow_type"><option value="expense">Pengeluaran</option><option value="income">Pemasukan</option></select></label>
        <label>Kategori<select name="category"><?php foreach(self::categories() as $c) echo '<option>'.esc_html($c).'</option>'; ?></select></label><label>Nominal<input type="number" min="1" step="1000" name="amount" required></label>
        <label class="wide">Keterangan<input name="description" required placeholder="Contoh: Beli ATK / Service AC kantor"></label><label>Pihak / Penerima<input name="counterparty" placeholder="Nama toko / penerima"></label>
        <label>Metode<select name="payment_method"><?php foreach(self::methods() as $m) echo '<option>'.esc_html($m).'</option>'; ?></select></label><label>Bukti <small>(opsional, foto/PDF maks. 8 MB)</small><input type="file" name="cash_attachment" accept="image/*,application/pdf"></label>
        <label class="wide">Catatan<textarea name="notes" rows="2"></textarea></label></div><button class="eoms-btn primary">Simpan Transaksi</button></form></details></div>
        <div class="eoms-card"><div class="eoms-office-toolbar"><form method="get"><input type="hidden" name="page" value="eoms-office-cash"><label>Periode<input type="month" name="month" value="<?php echo esc_attr($month); ?>"></label><label>Status<select name="status"><option value="all">Semua</option><?php foreach(['pending'=>'Menunggu','approved'=>'Disetujui','void'=>'Dibatalkan'] as $k=>$v) echo '<option value="'.esc_attr($k).'" '.selected($status,$k,false).'>'.esc_html($v).'</option>'; ?></select></label><button class="eoms-btn">Tampilkan</button></form><a class="eoms-btn primary" href="<?php echo esc_url($export); ?>">⬇ Export Excel/CSV</a></div>
        <div class="eoms-tablewrap"><table class="eoms-table"><thead><tr><th>Tanggal</th><th>Jenis</th><th>Kategori</th><th>Keterangan</th><th>Nominal</th><th>Metode</th><th>Status</th><th>Bukti</th><th>Aksi</th></tr></thead><tbody>
        <?php if(!$rows) echo '<tr><td colspan="9">Belum ada transaksi.</td></tr>'; else foreach($rows as $r){ $att=$r->attachment_id?wp_get_attachment_url($r->attachment_id):''; echo '<tr><td>'.esc_html(wp_date('d/m/Y',strtotime($r->transaction_date),wp_timezone())).'</td><td><span class="eoms-flow '.esc_attr($r->flow_type).'">'.($r->flow_type==='income'?'Masuk':'Keluar').'</span></td><td>'.esc_html($r->category).'</td><td><b>'.esc_html($r->description).'</b><small class="eoms-block">'.esc_html($r->counterparty).'</small><small class="eoms-block">Sumber: '.esc_html($r->source_type).'</small></td><td><b>'.esc_html(EOMS_Office::money($r->amount)).'</b></td><td>'.esc_html($r->payment_method).'</td><td><span class="eoms-cash-badge '.esc_attr($r->status).'">'.esc_html(self::status_label($r->status)).'</span></td><td>'.($att?'<a target="_blank" href="'.esc_url($att).'">Lihat</a>':'-').'</td><td>'; if(EOMS_Office::owner() && $r->status==='pending') echo '<a class="eoms-btn approve" href="'.esc_url(wp_nonce_url(admin_url('admin-post.php?action=eoms_approve_office_cash&id='.$r->id.'&month='.$month),'eoms_approve_office_cash_'.$r->id)).'">Setujui</a>'; if(EOMS_Office::owner() && $r->status!=='void') echo ' <a class="danger" onclick="return confirm(\'Batalkan transaksi ini?\')" href="'.esc_url(wp_nonce_url(admin_url('admin-post.php?action=eoms_void_office_cash&id='.$r->id.'&month='.$month),'eoms_void_office_cash_'.$r->id)).'">Batalkan</a>'; echo '</td></tr>'; } ?>
        </tbody></table></div></div></div><?php
    }
    public static function save(){
        if(!EOMS_Office::manager()) wp_die('Akses ditolak.'); check_admin_referer('eoms_save_office_cash');
        $date=sanitize_text_field($_POST['transaction_date']??EOMS_Office::today()); if(!preg_match('/^\\d{4}-\\d{2}-\\d{2}$/',$date)) $date=EOMS_Office::today();
        $flow=sanitize_text_field($_POST['flow_type']??'expense'); if(!in_array($flow,['income','expense'],true)) $flow='expense'; $amount=(float)($_POST['amount']??0); if($amount<=0) wp_die('Nominal harus lebih dari Rp 0.');
        $cat=sanitize_text_field($_POST['category']??'Lainnya'); if(!in_array($cat,self::categories(),true)) $cat='Lainnya'; $method=sanitize_text_field($_POST['payment_method']??'Tunai'); if(!in_array($method,self::methods(),true)) $method='Lainnya';
        $desc=sanitize_text_field($_POST['description']??''); if(!$desc) wp_die('Keterangan wajib diisi.'); $att=self::upload_attachment('cash_attachment'); $now=current_time('mysql'); $status=EOMS_Office::owner()?'approved':'pending';
        global $wpdb; $wpdb->insert(self::table(),['transaction_date'=>$date,'flow_type'=>$flow,'category'=>$cat,'description'=>$desc,'counterparty'=>sanitize_text_field($_POST['counterparty']??''),'amount'=>$amount,'payment_method'=>$method,'attachment_id'=>$att?:null,'status'=>$status,'source_type'=>'manual','notes'=>sanitize_textarea_field($_POST['notes']??''),'created_by'=>get_current_user_id(),'approved_by'=>$status==='approved'?get_current_user_id():null,'approved_at'=>$status==='approved'?$now:null,'created_at'=>$now,'updated_at'=>$now]);
        if(!$wpdb->insert_id) wp_die('Transaksi gagal disimpan.'); wp_safe_redirect(admin_url('admin.php?page=eoms-office-cash&month='.substr($date,0,7).'&cash_saved=1')); exit;
    }
    public static function approve(){ if(!EOMS_Office::owner()) wp_die('Khusus Owner.'); $id=absint($_GET['id']??0); check_admin_referer('eoms_approve_office_cash_'.$id); global $wpdb; $wpdb->update(self::table(),['status'=>'approved','approved_by'=>get_current_user_id(),'approved_at'=>current_time('mysql'),'updated_at'=>current_time('mysql')],['id'=>$id,'status'=>'pending']); $m=sanitize_text_field($_GET['month']??self::month_default()); wp_safe_redirect(admin_url('admin.php?page=eoms-office-cash&month='.$m.'&cash_approved=1')); exit; }
    public static function void(){ if(!EOMS_Office::owner()) wp_die('Khusus Owner.'); $id=absint($_GET['id']??0); check_admin_referer('eoms_void_office_cash_'.$id); global $wpdb; $wpdb->update(self::table(),['status'=>'void','updated_at'=>current_time('mysql')],['id'=>$id]); $m=sanitize_text_field($_GET['month']??self::month_default()); wp_safe_redirect(admin_url('admin.php?page=eoms-office-cash&month='.$m)); exit; }
    public static function export(){
        if(!EOMS_Office::manager()) wp_die('Akses ditolak.'); $month=sanitize_text_field($_GET['month']??self::month_default()); check_admin_referer('eoms_export_office_cash_'.$month); [$from,$to]=self::month_bounds($month); global $wpdb; $rows=$wpdb->get_results($wpdb->prepare("SELECT * FROM ".self::table()." WHERE transaction_date BETWEEN %s AND %s AND status='approved' ORDER BY transaction_date ASC,id ASC",$from,$to));
        nocache_headers(); header('Content-Type: text/csv; charset=UTF-8'); header('Content-Disposition: attachment; filename="Kas-Kantor-'.$month.'-Edmond-Auto-Garage.csv"'); echo "\xEF\xBB\xBF"; $out=fopen('php://output','w');
        fputcsv($out,['No.','Tanggal','Pemasukan','Keterangan Pemasukan','Pengeluaran','Keterangan Pengeluaran','Kategori','Metode','Pihak','Sumber']); $no=1; $tin=0; $tout=0;
        foreach($rows as $r){ $isIn=$r->flow_type==='income'; if($isIn)$tin+=(float)$r->amount; else $tout+=(float)$r->amount; fputcsv($out,[$no++,$r->transaction_date,$isIn?$r->amount:'',$isIn?$r->description:'',$isIn?'':$r->amount,$isIn?'':$r->description,$r->category,$r->payment_method,$r->counterparty,$r->source_type]); }
        fputcsv($out,['','TOTAL',$tin,'Total Pemasukan',$tout,'Total Pengeluaran','','','','']); fputcsv($out,['','MASTER TOTAL','','',$tin-$tout,'Pemasukan - Pengeluaran','','','','']); fclose($out); exit;
    }
}
