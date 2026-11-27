<?php
if (!defined('ABSPATH')) exit;

class EGMS_Cashier {
    private static $payment_methods = [
        'cash' => 'Tunai',
        'transfer_bca' => 'Transfer BCA',
        'transfer_mandiri' => 'Transfer Mandiri',
        'qris' => 'QRIS',
        'other' => 'Lainnya',
    ];

    public static function init(){
        add_action('admin_menu',[__CLASS__,'menu']);
        add_action('admin_post_egms_cashier_create_invoice',[__CLASS__,'create_invoice']);
        add_action('admin_post_egms_cashier_save_invoice',[__CLASS__,'save_invoice']);
        add_action('admin_post_egms_cashier_add_item',[__CLASS__,'add_item']);
        add_action('admin_post_egms_cashier_delete_item',[__CLASS__,'delete_item']);
        add_action('admin_post_egms_cashier_import_estimate',[__CLASS__,'import_estimate']);
        add_action('admin_post_egms_cashier_sync_parts',[__CLASS__,'sync_parts']);
        add_action('admin_post_egms_cashier_sync_job_costs',[__CLASS__,'sync_job_costs']);
        add_action('admin_post_egms_cashier_add_payment',[__CLASS__,'add_payment']);
        add_action('admin_post_egms_cashier_delete_payment',[__CLASS__,'delete_payment']);
        add_action('admin_post_egms_cashier_save_down_payment',[__CLASS__,'save_down_payment']);
        add_action('template_redirect',[__CLASS__,'maybe_render_receipt'],0);
    }

    public static function activate(){
        global $wpdb;
        $charset=$wpdb->get_charset_collate();
        $t=self::tables();
        require_once ABSPATH.'wp-admin/includes/upgrade.php';
        dbDelta("CREATE TABLE {$t['invoices']} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            invoice_number VARCHAR(40) NOT NULL,
            case_id BIGINT UNSIGNED NOT NULL,
            receipt_token VARCHAR(64) NOT NULL,
            invoice_status VARCHAR(20) NOT NULL DEFAULT 'issued',
            payment_status VARCHAR(20) NOT NULL DEFAULT 'unpaid',
            subtotal DECIMAL(18,2) NOT NULL DEFAULT 0,
            discount DECIMAL(18,2) NOT NULL DEFAULT 0,
            down_payment DECIMAL(18,2) NOT NULL DEFAULT 0,
            grand_total DECIMAL(18,2) NOT NULL DEFAULT 0,
            paid_total DECIMAL(18,2) NOT NULL DEFAULT 0,
            balance_due DECIMAL(18,2) NOT NULL DEFAULT 0,
            due_date DATE NULL,
            notes TEXT NULL,
            issued_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            created_by VARCHAR(100) NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY(id),
            UNIQUE KEY invoice_number(invoice_number),
            UNIQUE KEY case_id(case_id),
            UNIQUE KEY receipt_token(receipt_token),
            KEY payment_status(payment_status),
            KEY due_date(due_date)
        ) $charset;");
        dbDelta("CREATE TABLE {$t['invoice_items']} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            invoice_id BIGINT UNSIGNED NOT NULL,
            source_type VARCHAR(30) NULL,
            source_id BIGINT UNSIGNED NULL,
            item_type VARCHAR(30) NOT NULL DEFAULT 'service',
            description VARCHAR(220) NOT NULL,
            qty DECIMAL(12,2) NOT NULL DEFAULT 1,
            unit_price DECIMAL(18,2) NOT NULL DEFAULT 0,
            total DECIMAL(18,2) NOT NULL DEFAULT 0,
            note TEXT NULL,
            sort_order INT NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY(id),
            KEY invoice_id(invoice_id),
            KEY source_lookup(invoice_id,source_type,source_id)
        ) $charset;");
        dbDelta("CREATE TABLE {$t['payments']} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            invoice_id BIGINT UNSIGNED NOT NULL,
            amount DECIMAL(18,2) NOT NULL DEFAULT 0,
            payment_method VARCHAR(30) NOT NULL DEFAULT 'cash',
            reference VARCHAR(150) NULL,
            note TEXT NULL,
            paid_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            actor VARCHAR(100) NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY(id),
            KEY invoice_id(invoice_id),
            KEY paid_at(paid_at),
            KEY payment_method(payment_method)
        ) $charset;");
        // Pastikan instalasi lama ikut mendapat kolom DP tanpa perlu hapus data/nota.
        $has_dp=$wpdb->get_var($wpdb->prepare("SHOW COLUMNS FROM {$t['invoices']} LIKE %s",'down_payment'));
        if(!$has_dp){
            $wpdb->query("ALTER TABLE {$t['invoices']} ADD COLUMN down_payment DECIMAL(18,2) NOT NULL DEFAULT 0 AFTER discount");
        }
    }

    /** Confirm the DP column actually exists after an upgrade. */
    public static function down_payment_column_ready() {
        global $wpdb;
        $t=self::tables();
        return (bool)$wpdb->get_var($wpdb->prepare("SHOW COLUMNS FROM {$t['invoices']} LIKE %s", 'down_payment'));
    }

    public static function tables(){
        global $wpdb;
        return [
            'invoices'=>$wpdb->prefix.'egms_invoices',
            'invoice_items'=>$wpdb->prefix.'egms_invoice_items',
            'payments'=>$wpdb->prefix.'egms_payments',
            'cases'=>$wpdb->prefix.'egms_cases',
            'customers'=>$wpdb->prefix.'egms_customers',
            'vehicles'=>$wpdb->prefix.'egms_vehicles',
            'case_items'=>$wpdb->prefix.'egms_case_items',
            'movements'=>$wpdb->prefix.'egms_stock_movements',
            'parts'=>$wpdb->prefix.'egms_parts',
            'logs'=>$wpdb->prefix.'egms_case_logs',
        ];
    }

    private static function can_manage(){
        return is_user_logged_in() && (
            current_user_can('egms_owner_access') ||
            current_user_can('egms_admin_access')
        );
    }

    private static function mobile_url($args=[]){
        return add_query_arg($args,home_url('/egms-mobile/'));
    }

    private static function money($value){
        return 'Rp'.number_format_i18n((float)$value,0);
    }

    private static function qty($value){
        $value=(float)$value;
        return abs($value-round($value))<0.00001 ? number_format_i18n($value,0) : number_format_i18n($value,2);
    }

    private static function token(){
        try{return bin2hex(random_bytes(20));}
        catch(Exception $e){return wp_generate_password(40,false,false);}
    }

    private static function next_invoice_number(){
        global $wpdb;$t=self::tables();
        $next=(int)$wpdb->get_var("SELECT COALESCE(MAX(id),0)+1 FROM {$t['invoices']}");
        $prefix='INV-'.wp_date('Ym').'-';
        do{
            $number=$prefix.str_pad((string)$next,4,'0',STR_PAD_LEFT);
            $exists=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$t['invoices']} WHERE invoice_number=%s",$number));
            $next++;
        }while($exists);
        return $number;
    }

    private static function redirect($url,$message){
        // Fresh KPI totals after cashier and supplier/purchase edits.
        if(class_exists('EGMS_Owner'))EGMS_Owner::clear_cache();
        wp_safe_redirect(add_query_arg('egms_msg',$message,$url));exit;
    }

    private static function invoice_by_case($case_id){
        global $wpdb;$t=self::tables();
        return $wpdb->get_row($wpdb->prepare("SELECT * FROM {$t['invoices']} WHERE case_id=%d",absint($case_id)));
    }

    private static function invoice($invoice_id){
        global $wpdb;$t=self::tables();
        return $wpdb->get_row($wpdb->prepare("SELECT * FROM {$t['invoices']} WHERE id=%d",absint($invoice_id)));
    }

    private static function recalculate($invoice_id){
        global $wpdb;$t=self::tables();
        $invoice=self::invoice($invoice_id);if(!$invoice)return false;
        $subtotal=(float)$wpdb->get_var($wpdb->prepare("SELECT COALESCE(SUM(total),0) FROM {$t['invoice_items']} WHERE invoice_id=%d",$invoice_id));
        $payment_total=(float)$wpdb->get_var($wpdb->prepare("SELECT COALESCE(SUM(amount),0) FROM {$t['payments']} WHERE invoice_id=%d",$invoice_id));
        $discount=max(0,min((float)$invoice->discount,$subtotal));
        $grand=max(0,$subtotal-$discount);
        // Jangan mengubah DP yang pernah tercatat hanya karena tagihan/diskon berubah.
        // Kelebihan bayar perlu diperiksa manual, bukan dihapus dari riwayat uang masuk.
        $down_payment=max(0,(float)($invoice->down_payment??0));
        $paid=max(0,$down_payment+$payment_total);
        $balance=max(0,$grand-$paid);
        if($paid<=0.00001)$status='unpaid';
        elseif($balance<=0.00001)$status='paid';
        else $status='partial';
        return $wpdb->update($t['invoices'],[
            'subtotal'=>$subtotal,'discount'=>$discount,'down_payment'=>$down_payment,'grand_total'=>$grand,
            'paid_total'=>$paid,'balance_due'=>$balance,'payment_status'=>$status,
            'updated_at'=>current_time('mysql')
        ],['id'=>$invoice_id]);
    }

    private static function payment_label($method){
        return self::$payment_methods[$method]??ucwords(str_replace('_',' ',$method));
    }

    private static function status_label($status){
        return ['unpaid'=>'Belum Bayar','partial'=>'Bayar Sebagian','paid'=>'Lunas'][$status]??ucwords($status);
    }

    public static function create_invoice(){
        if(!self::can_manage())wp_die('Akses kasir diperlukan.');
        $case_id=absint($_POST['case_id']??0);
        check_admin_referer('egms_cashier_create_invoice_'.$case_id);
        global $wpdb;$t=self::tables();
        $case=$wpdb->get_row($wpdb->prepare("SELECT id,case_code FROM {$t['cases']} WHERE id=%d",$case_id));
        if(!$case)wp_die('PKB tidak ditemukan.');
        $existing=self::invoice_by_case($case_id);
        if($existing)self::redirect(self::mobile_url(['case_id'=>$case_id]),'Nota untuk PKB ini sudah tersedia.');
        $wpdb->query('START TRANSACTION');
        // Serialisasi pembuatan nota untuk PKB yang sama.
        $locked_case=$wpdb->get_var($wpdb->prepare("SELECT id FROM {$t['cases']} WHERE id=%d FOR UPDATE",$case_id));
        if(!$locked_case){$wpdb->query('ROLLBACK');wp_die('PKB tidak ditemukan.');}
        $existing=self::invoice_by_case($case_id);
        if($existing){$wpdb->query('ROLLBACK');self::redirect(self::mobile_url(['case_id'=>$case_id]),'Nota untuk PKB ini sudah tersedia.');}
        $ok=$wpdb->insert($t['invoices'],[
            'invoice_number'=>'INV-TMP-'.bin2hex(random_bytes(10)),'case_id'=>$case_id,'receipt_token'=>self::token(),
            'invoice_status'=>'issued','payment_status'=>'unpaid','issued_at'=>current_time('mysql'),
            'created_by'=>wp_get_current_user()->display_name,'created_at'=>current_time('mysql'),'updated_at'=>current_time('mysql')
        ]);
        if(!$ok){$error=$wpdb->last_error;$wpdb->query('ROLLBACK');wp_die('Gagal membuat nota: '.esc_html($error));}
        $invoice_id=(int)$wpdb->insert_id;
        $invoice_number='INV-'.wp_date('Ym').'-'.str_pad((string)$invoice_id,4,'0',STR_PAD_LEFT);
        $updated=$wpdb->update($t['invoices'],['invoice_number'=>$invoice_number],['id'=>$invoice_id]);
        if($updated!==1){$wpdb->query('ROLLBACK');wp_die('Nomor nota tidak berhasil ditetapkan, transaksi dibatalkan.');}
        self::sync_part_items($invoice_id,$case_id);
        if(self::recalculate($invoice_id)===false){$wpdb->query('ROLLBACK');wp_die('Gagal menghitung nota, transaksi dibatalkan.');}
        $ok=$wpdb->insert($t['logs'],['case_id'=>$case_id,'status'=>'kasir','note'=>'Nota '.$wpdb->get_var($wpdb->prepare("SELECT invoice_number FROM {$t['invoices']} WHERE id=%d",$invoice_id)).' dibuat.','actor'=>wp_get_current_user()->display_name]);
        if(!$ok){$wpdb->query('ROLLBACK');wp_die('Gagal mencatat riwayat nota.');}
        if($wpdb->query('COMMIT')===false)wp_die('Gagal menyelesaikan nota.');
        self::redirect(self::mobile_url(['case_id'=>$case_id]),'Nota berhasil dibuat. Pemakaian sparepart sudah dimuat; estimasi dapat diambil bila diperlukan.');
    }

    public static function save_invoice(){
        if(!self::can_manage())wp_die('Akses kasir diperlukan.');
        $invoice_id=absint($_POST['invoice_id']??0);$case_id=absint($_POST['case_id']??0);
        check_admin_referer('egms_cashier_save_invoice_'.$invoice_id);
        global $wpdb;$t=self::tables();$invoice=self::invoice($invoice_id);
        if(!$invoice || (int)$invoice->case_id!==$case_id)wp_die('Nota tidak ditemukan.');
        $discount=max(0,(float)($_POST['discount']??0));
        $due=sanitize_text_field($_POST['due_date']??'');
        $notes=sanitize_textarea_field(wp_unslash($_POST['notes']??''));
        $wpdb->update($t['invoices'],['discount'=>$discount,'due_date'=>$due?:null,'notes'=>$notes,'updated_at'=>current_time('mysql')],['id'=>$invoice_id]);
        self::recalculate($invoice_id);
        self::redirect(self::mobile_url(['case_id'=>$case_id]),'Pengaturan nota berhasil disimpan.');
    }

    public static function add_item(){
        if(!self::can_manage())wp_die('Akses kasir diperlukan.');
        $invoice_id=absint($_POST['invoice_id']??0);$case_id=absint($_POST['case_id']??0);
        check_admin_referer('egms_cashier_add_item_'.$invoice_id);
        $invoice=self::invoice($invoice_id);if(!$invoice || (int)$invoice->case_id!==$case_id)wp_die('Nota tidak ditemukan.');
        $description=sanitize_text_field(wp_unslash($_POST['description']??''));
        $type=sanitize_key($_POST['item_type']??'service');
        if(!in_array($type,['service','part','other'],true))$type='other';
        $qty=max(0.01,(float)($_POST['qty']??1));$unit=max(0,(float)($_POST['unit_price']??0));
        $note=sanitize_text_field(wp_unslash($_POST['note']??''));
        if($description==='')wp_die('Uraian item wajib diisi.');
        global $wpdb;$t=self::tables();
        $ok=$wpdb->insert($t['invoice_items'],['invoice_id'=>$invoice_id,'item_type'=>$type,'description'=>$description,'qty'=>$qty,'unit_price'=>$unit,'total'=>$qty*$unit,'note'=>$note,'created_at'=>current_time('mysql')]);
        if(!$ok)wp_die('Gagal menambahkan item: '.esc_html($wpdb->last_error));
        self::recalculate($invoice_id);
        self::redirect(self::mobile_url(['case_id'=>$case_id]),'Item nota berhasil ditambahkan.');
    }

    public static function delete_item(){
        if(!self::can_manage())wp_die('Akses kasir diperlukan.');
        $invoice_id=absint($_POST['invoice_id']??0);$item_id=absint($_POST['item_id']??0);$case_id=absint($_POST['case_id']??0);
        check_admin_referer('egms_cashier_delete_item_'.$invoice_id.'_'.$item_id);
        $invoice=self::invoice($invoice_id);if(!$invoice || (int)$invoice->case_id!==$case_id)wp_die('Nota tidak ditemukan.');
        global $wpdb;$t=self::tables();
        $wpdb->delete($t['invoice_items'],['id'=>$item_id,'invoice_id'=>$invoice_id]);
        self::recalculate($invoice_id);
        self::redirect(self::mobile_url(['case_id'=>$case_id]),'Item nota berhasil dihapus.');
    }

    public static function import_estimate(){
        if(!self::can_manage())wp_die('Akses kasir diperlukan.');
        $invoice_id=absint($_POST['invoice_id']??0);$case_id=absint($_POST['case_id']??0);
        check_admin_referer('egms_cashier_import_estimate_'.$invoice_id);
        $invoice=self::invoice($invoice_id);if(!$invoice || (int)$invoice->case_id!==$case_id)wp_die('Nota tidak ditemukan.');
        $count=self::sync_estimate_items($invoice_id,$case_id);self::recalculate($invoice_id);
        self::redirect(self::mobile_url(['case_id'=>$case_id]),$count.' item estimasi disinkronkan ke nota.');
    }

    public static function sync_parts(){
        if(!self::can_manage())wp_die('Akses kasir diperlukan.');
        $invoice_id=absint($_POST['invoice_id']??0);$case_id=absint($_POST['case_id']??0);
        check_admin_referer('egms_cashier_sync_parts_'.$invoice_id);
        $invoice=self::invoice($invoice_id);if(!$invoice || (int)$invoice->case_id!==$case_id)wp_die('Nota tidak ditemukan.');
        $count=self::sync_part_items($invoice_id,$case_id);self::recalculate($invoice_id);
        self::redirect(self::mobile_url(['case_id'=>$case_id]),$count.' pemakaian sparepart disinkronkan ke nota.');
    }


    /** One action to populate the invoice from services and actual sparepart usage. */
    public static function sync_job_costs(){
        if(!self::can_manage()) wp_die('Akses kasir diperlukan.');
        $invoice_id=absint($_POST['invoice_id']??0);
        $case_id=absint($_POST['case_id']??0);
        check_admin_referer('egms_cashier_sync_job_costs_'.$invoice_id);
        $invoice=self::invoice($invoice_id);
        if(!$invoice || (int)$invoice->case_id!==$case_id) wp_die('Nota tidak ditemukan.');
        // Do not create double-charged quotes: legacy estimate_part rows
        // must be reviewed by admin before using the combined action.
        global $wpdb;$t=self::tables();
        $legacy=(int)$wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$t['case_items']} WHERE case_id=%d AND item_type='estimate_part'",$case_id
        ));
        $actual=(int)$wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$t['case_items']} WHERE case_id=%d AND item_type='external_part'",$case_id
        ));
        $actual+=(int)$wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$t['movements']} WHERE case_id=%d AND movement_type='out'",$case_id
        ));
        if($legacy && $actual) wp_die('Ada estimasi sparepart lama dan sparepart terpakai pada PKB ini. Periksa/hapus estimasi duplikat sebelum sinkronisasi nota agar tidak tertagih dua kali.');
        $count=self::sync_estimate_items($invoice_id,$case_id);
        $count+=self::sync_part_items($invoice_id,$case_id);
        if(self::recalculate($invoice_id)===false) wp_die('Gagal menghitung ulang nota. Periksa rincian tagihan.');
        self::redirect(self::mobile_url(['case_id'=>$case_id]),$count.' item Biaya Pekerjaan berhasil disinkronkan ke nota. Periksa total sebelum meminta pembayaran.');
    }

    public static function sync_case_parts_from_case($case_id){
        $case_id=absint($case_id);
        if(!$case_id) return 0;
        $invoice=self::invoice_by_case($case_id);
        if(!$invoice) return 0;
        $count=self::sync_part_items((int)$invoice->id,$case_id);
        self::recalculate((int)$invoice->id);
        return $count;
    }

    public static function delete_synced_case_source($case_id,$source_type,$source_id){
        $case_id=absint($case_id);
        $source_id=absint($source_id);
        $source_type=sanitize_key($source_type);
        if(!$case_id || !$source_id || $source_type==='') return false;
        $invoice=self::invoice_by_case($case_id);
        if(!$invoice) return false;
        global $wpdb;$t=self::tables();
        $wpdb->delete($t['invoice_items'],[
            'invoice_id'=>(int)$invoice->id,
            'source_type'=>$source_type,
            'source_id'=>$source_id
        ]);
        self::recalculate((int)$invoice->id);
        return true;
    }

    private static function sync_estimate_items($invoice_id,$case_id){
        global $wpdb;$t=self::tables();
        $rows=$wpdb->get_results($wpdb->prepare("SELECT * FROM {$t['case_items']} WHERE case_id=%d AND item_type LIKE 'estimate_%%' ORDER BY id",$case_id));
        $count=0;
        foreach($rows as $r){
            $type=$r->item_type==='estimate_service'?'service':($r->item_type==='estimate_part'?'part':'other');
            $existing=(int)$wpdb->get_var($wpdb->prepare("SELECT id FROM {$t['invoice_items']} WHERE invoice_id=%d AND source_type='estimate' AND source_id=%d",$invoice_id,$r->id));
            $data=['item_type'=>$type,'description'=>$r->description,'qty'=>(float)$r->qty,'unit_price'=>(float)$r->unit_price,'total'=>(float)$r->qty*(float)$r->unit_price,'note'=>$r->note];
            if($existing)$wpdb->update($t['invoice_items'],$data,['id'=>$existing]);
            else{$data['invoice_id']=$invoice_id;$data['source_type']='estimate';$data['source_id']=$r->id;$data['created_at']=current_time('mysql');$wpdb->insert($t['invoice_items'],$data);}
            $count++;
        }
        return $count;
    }

    private static function sync_part_items($invoice_id,$case_id){
        global $wpdb;$t=self::tables();
        $count=0;

        $rows=$wpdb->get_results($wpdb->prepare("SELECT m.id,m.qty,m.unit_price,m.note,p.part_code,p.name part_name,p.unit FROM {$t['movements']} m LEFT JOIN {$t['parts']} p ON p.id=m.part_id WHERE m.case_id=%d AND m.movement_type='out' ORDER BY m.id",$case_id));
        foreach($rows as $r){
            $description=trim(($r->part_code?($r->part_code.' - '):'').($r->part_name?:'Sparepart'));
            $existing=(int)$wpdb->get_var($wpdb->prepare("SELECT id FROM {$t['invoice_items']} WHERE invoice_id=%d AND source_type='stock_movement' AND source_id=%d",$invoice_id,$r->id));
            $data=['item_type'=>'part','description'=>$description,'qty'=>(float)$r->qty,'unit_price'=>(float)$r->unit_price,'total'=>(float)$r->qty*(float)$r->unit_price,'note'=>trim(($r->unit?'Satuan '.$r->unit:'').($r->note?' · '.$r->note:''),' ·')];
            if($existing)$wpdb->update($t['invoice_items'],$data,['id'=>$existing]);
            else{$data['invoice_id']=$invoice_id;$data['source_type']='stock_movement';$data['source_id']=$r->id;$data['created_at']=current_time('mysql');$wpdb->insert($t['invoice_items'],$data);}
            $count++;
        }

        $external=$wpdb->get_results($wpdb->prepare("SELECT * FROM {$t['case_items']} WHERE case_id=%d AND item_type='external_part' ORDER BY id",$case_id));
        foreach($external as $r){
            $existing=(int)$wpdb->get_var($wpdb->prepare("SELECT id FROM {$t['invoice_items']} WHERE invoice_id=%d AND source_type='external_part' AND source_id=%d",$invoice_id,$r->id));
            $note=trim('Di luar stok'.($r->unit?' · Satuan '.$r->unit:'').($r->source_reference?' · '.$r->source_reference:'').($r->note?' · '.$r->note:''),' ·');
            $data=['item_type'=>'part','description'=>$r->description,'qty'=>(float)$r->qty,'unit_price'=>(float)$r->unit_price,'total'=>(float)$r->qty*(float)$r->unit_price,'note'=>$note];
            if($existing)$wpdb->update($t['invoice_items'],$data,['id'=>$existing]);
            else{$data['invoice_id']=$invoice_id;$data['source_type']='external_part';$data['source_id']=$r->id;$data['created_at']=current_time('mysql');$wpdb->insert($t['invoice_items'],$data);}
            $count++;
        }
        return $count;
    }

    public static function add_payment(){
        if(!self::can_manage())wp_die('Akses kasir diperlukan.');
        $invoice_id=absint($_POST['invoice_id']??0);$case_id=absint($_POST['case_id']??0);
        check_admin_referer('egms_cashier_add_payment_'.$invoice_id);
        global $wpdb;$t=self::tables();
        $amount=isset($_POST['amount']) ? (float)($_POST['amount']) : 0;
        if(!is_finite($amount) || $amount<=0)wp_die('Nominal pembayaran harus lebih dari nol.');
        $method=sanitize_key($_POST['payment_method']??'cash');if(!isset(self::$payment_methods[$method]))$method='other';
        $paid_at=sanitize_text_field($_POST['paid_at']??'');if($paid_at==='')$paid_at=current_time('mysql');else $paid_at=str_replace('T',' ',$paid_at).(strlen($paid_at)===16?':00':'');
        // Kunci satu baris nota sampai pembayaran dan saldo terbaru berhasil disimpan.
        $wpdb->query('START TRANSACTION');
        $invoice=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$t['invoices']} WHERE id=%d FOR UPDATE",$invoice_id));
        if(!$invoice || (int)$invoice->case_id!==$case_id){$wpdb->query('ROLLBACK');wp_die('Nota tidak ditemukan.');}
        if(self::recalculate($invoice_id)===false){$wpdb->query('ROLLBACK');wp_die('Gagal menghitung ulang saldo nota.');}
        $invoice=self::invoice($invoice_id);
        if($amount>(float)$invoice->balance_due+0.005){
            $wpdb->query('ROLLBACK');
            wp_die('Nominal pembayaran melebihi sisa tagihan '.esc_html(self::money($invoice->balance_due)).'. Muat ulang halaman Kasir.');
        }
        $ok=$wpdb->insert($t['payments'],['invoice_id'=>$invoice_id,'amount'=>$amount,'payment_method'=>$method,'reference'=>sanitize_text_field(wp_unslash($_POST['reference']??'')),'note'=>sanitize_textarea_field(wp_unslash($_POST['note']??'')),'paid_at'=>$paid_at,'actor'=>wp_get_current_user()->display_name,'created_at'=>current_time('mysql')]);
        if(!$ok){$error=$wpdb->last_error;$wpdb->query('ROLLBACK');wp_die('Gagal menyimpan pembayaran: '.esc_html($error));}
        if(self::recalculate($invoice_id)===false){$wpdb->query('ROLLBACK');wp_die('Gagal memperbarui saldo pembayaran.');}
        $ok=$wpdb->insert($t['logs'],['case_id'=>$case_id,'status'=>'pembayaran','note'=>'Pembayaran '.self::money($amount).' melalui '.self::payment_label($method).' dicatat.','actor'=>wp_get_current_user()->display_name]);
        if(!$ok){$wpdb->query('ROLLBACK');wp_die('Gagal mencatat riwayat pembayaran.');}
        if($wpdb->query('COMMIT')===false)wp_die('Transaksi pembayaran gagal diselesaikan. Periksa Kasir sebelum mencoba ulang.');
        self::redirect(self::mobile_url(['case_id'=>$case_id]),'Pembayaran berhasil dicatat.');
    }

    public static function delete_payment(){
        if(!self::can_manage())wp_die('Akses kasir diperlukan.');
        $invoice_id=absint($_POST['invoice_id']??0);$payment_id=absint($_POST['payment_id']??0);$case_id=absint($_POST['case_id']??0);
        check_admin_referer('egms_cashier_delete_payment_'.$invoice_id.'_'.$payment_id);
        global $wpdb;$t=self::tables();
        $wpdb->query('START TRANSACTION');
        $invoice=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$t['invoices']} WHERE id=%d FOR UPDATE",$invoice_id));
        if(!$invoice || (int)$invoice->case_id!==$case_id){$wpdb->query('ROLLBACK');wp_die('Nota tidak ditemukan.');}
        $deleted=$wpdb->delete($t['payments'],['id'=>$payment_id,'invoice_id'=>$invoice_id]);
        if($deleted!==1){$wpdb->query('ROLLBACK');wp_die('Pembayaran tidak ditemukan atau gagal dihapus.');}
        if(self::recalculate($invoice_id)===false){$wpdb->query('ROLLBACK');wp_die('Gagal memperbarui saldo nota.');}
        if($wpdb->query('COMMIT')===false)wp_die('Gagal menyelesaikan perubahan pembayaran.');
        self::redirect(self::mobile_url(['case_id'=>$case_id]),'Catatan pembayaran berhasil dihapus.');
    }

    public static function save_down_payment(){
        if(!self::can_manage())wp_die('Akses kasir diperlukan.');
        $invoice_id=absint($_POST['invoice_id']??0);$case_id=absint($_POST['case_id']??0);
        check_admin_referer('egms_cashier_save_down_payment_'.$invoice_id);
        $raw=isset($_POST['down_payment'])?trim((string)wp_unslash($_POST['down_payment'])):'';
        if($raw!=='' && (!is_numeric($raw) || !is_finite((float)$raw) || (float)$raw<0))wp_die('Masukkan nominal DP yang valid dan tidak negatif.');
        $down_payment=$raw===''?0:(float)$raw;
        global $wpdb;$t=self::tables();
        $wpdb->query('START TRANSACTION');
        $invoice=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$t['invoices']} WHERE id=%d FOR UPDATE",$invoice_id));
        if(!$invoice || (int)$invoice->case_id!==$case_id){$wpdb->query('ROLLBACK');wp_die('Nota tidak ditemukan.');}
        if(self::recalculate($invoice_id)===false){$wpdb->query('ROLLBACK');wp_die('Gagal menghitung ulang nota.');}
        $invoice=self::invoice($invoice_id);
        $payment_total=(float)$wpdb->get_var($wpdb->prepare("SELECT COALESCE(SUM(amount),0) FROM {$t['payments']} WHERE invoice_id=%d",$invoice_id));
        $previous_dp=max(0,(float)($invoice->down_payment??0));
        $max_dp=max(0,(float)$invoice->grand_total-$payment_total);
        if($down_payment>$max_dp+0.005){$wpdb->query('ROLLBACK');wp_die('Uang DP melebihi kapasitas pembayaran. Perbarui halaman Kasir dan periksa transaksi lain.');}
        $ok=$wpdb->update($t['invoices'],['down_payment'=>$down_payment,'updated_at'=>current_time('mysql')],['id'=>$invoice_id]);
        if($ok===false){$wpdb->query('ROLLBACK');wp_die('Gagal menyimpan DP. Periksa database.');}
        if(self::recalculate($invoice_id)===false){$wpdb->query('ROLLBACK');wp_die('Gagal memperbarui saldo nota.');}
        $label=$down_payment>0?'Uang DP '.self::money($down_payment).' disimpan.':'Uang DP dikosongkan.';
        $audit='DP nota diubah dari '.self::money($previous_dp).' menjadi '.self::money($down_payment).'.';
        $ok=$wpdb->insert($t['logs'],['case_id'=>$case_id,'status'=>'pembayaran','note'=>$audit,'actor'=>wp_get_current_user()->display_name]);
        if(!$ok){$wpdb->query('ROLLBACK');wp_die('Gagal mencatat perubahan DP.');}
        if($wpdb->query('COMMIT')===false)wp_die('Gagal menyelesaikan perubahan DP.');
        self::redirect(self::mobile_url(['case_id'=>$case_id]).'#egms-dp',$label);
    }

    public static function mobile_case_panel($case_id,$case=null){
        if(!self::can_manage())return;
        global $wpdb;$t=self::tables();$invoice=self::invoice_by_case($case_id);
        if(!$invoice){?>
            <section class="egmsm-card egmsm-cashier-panel" id="egms-kasir"><div class="egmsm-info-head"><div><h2>Kasir &amp; Nota</h2><p>Buat tagihan final, catat pembayaran, dan bagikan nota online.</p></div><span class="egmsm-cashier-icon">🧾</span></div><form method="post" action="<?php echo esc_url(admin_url('admin-post.php'));?>"><input type="hidden" name="action" value="egms_cashier_create_invoice"><input type="hidden" name="case_id" value="<?php echo esc_attr($case_id);?>"><?php wp_nonce_field('egms_cashier_create_invoice_'.$case_id);?><button class="egmsm-primary" type="submit">Buat Nota dari PKB</button></form></section>
        <?php return;}
        self::recalculate($invoice->id);$invoice=self::invoice($invoice->id);
        $items=$wpdb->get_results($wpdb->prepare("SELECT * FROM {$t['invoice_items']} WHERE invoice_id=%d ORDER BY sort_order,id",$invoice->id));
        $payments=$wpdb->get_results($wpdb->prepare("SELECT * FROM {$t['payments']} WHERE invoice_id=%d ORDER BY paid_at DESC,id DESC",$invoice->id));
        $receipt=self::receipt_url($invoice);
        $overdue=$invoice->payment_status!=='paid' && $invoice->due_date && $invoice->due_date<wp_date('Y-m-d');
        $down_payment=(float)($invoice->down_payment??0);
        $other_paid=max(0,(float)$invoice->paid_total-$down_payment);
        $max_dp=max(0,(float)$invoice->grand_total-$other_paid);
        $overpaid=max(0,(float)$invoice->paid_total-(float)$invoice->grand_total);
        ?>
        <section class="egmsm-card egmsm-cashier-panel" id="egms-kasir"><div class="egmsm-info-head"><div><h2>Kasir &amp; Pembayaran</h2><p><?php echo esc_html($invoice->invoice_number);?> · dibuat <?php echo esc_html(mysql2date('d/m/Y H:i',$invoice->issued_at));?></p></div><span class="egmsm-payment-pill is-<?php echo esc_attr($invoice->payment_status);?>"><?php echo esc_html(self::status_label($invoice->payment_status));?></span></div>
            <div class="egmsm-cashier-summary"><div><small>Total Tagihan</small><strong><?php echo esc_html(self::money($invoice->grand_total));?></strong></div><div><small>Uang DP</small><strong><?php echo esc_html(self::money($down_payment));?></strong></div><div><small>Pembayaran Lain</small><strong><?php echo esc_html(self::money($other_paid));?></strong></div><div class="<?php echo $overdue?'is-overdue':'';?>"><small>Sisa Beban Customer</small><strong><?php echo esc_html(self::money($invoice->balance_due));?></strong><?php if($overdue):?><em>Jatuh tempo lewat</em><?php endif;?></div></div>
            <?php if($overpaid>0.01):?><p class="egmsm-stock-warning">⚠️ Kelebihan pembayaran <?php echo esc_html(self::money($overpaid));?>. Periksa DP, pembayaran lain, diskon, dan kemungkinan refund. Data pembayaran tidak diubah otomatis.</p><?php endif;?>
            <div class="egmsm-cashier-actions"><a class="egmsm-primary" target="_blank" rel="noopener" href="<?php echo esc_url($receipt);?>">🌐 Buka Nota Online</a><button type="button" class="egmsm-secondary" data-egms-share-url="<?php echo esc_url($receipt);?>" data-egms-share-title="<?php echo esc_attr('Nota '.$invoice->invoice_number);?>">📤 Bagikan Nota</button><button type="button" class="egmsm-secondary" data-egms-copy-url="<?php echo esc_url($receipt);?>">🔗 Salin Link</button></div>

            <h3>Rincian Tagihan</h3>
            <?php if($items):?><div class="egmsm-table-wrap"><table class="egmsm-data-table"><thead><tr><th>Uraian</th><th>Qty</th><th>Harga</th><th>Total</th><th></th></tr></thead><tbody><?php foreach($items as $i):?><tr><td><strong><?php echo esc_html($i->description);?></strong><small><?php echo esc_html(ucfirst($i->item_type).($i->note?' · '.$i->note:''));?></small></td><td><?php echo esc_html(self::qty($i->qty));?></td><td><?php echo esc_html(self::money($i->unit_price));?></td><td><b><?php echo esc_html(self::money($i->total));?></b></td><td><form method="post" action="<?php echo esc_url(admin_url('admin-post.php'));?>" onsubmit="return confirm('Hapus item tagihan ini?');"><input type="hidden" name="action" value="egms_cashier_delete_item"><input type="hidden" name="invoice_id" value="<?php echo esc_attr($invoice->id);?>"><input type="hidden" name="case_id" value="<?php echo esc_attr($case_id);?>"><input type="hidden" name="item_id" value="<?php echo esc_attr($i->id);?>"><?php wp_nonce_field('egms_cashier_delete_item_'.$invoice->id.'_'.$i->id);?><button class="egmsm-small-danger" type="submit">Hapus</button></form></td></tr><?php endforeach;?></tbody><tfoot><tr><th colspan="3">Subtotal</th><th><?php echo esc_html(self::money($invoice->subtotal));?></th><th></th></tr><tr><th colspan="3">Diskon</th><th>- <?php echo esc_html(self::money($invoice->discount));?></th><th></th></tr><tr><th colspan="3">Total Tagihan</th><th><?php echo esc_html(self::money($invoice->grand_total));?></th><th></th></tr><tr><th colspan="3">Uang DP</th><th>- <?php echo esc_html(self::money($down_payment));?></th><th></th></tr><tr><th colspan="3">Pembayaran Lain</th><th>- <?php echo esc_html(self::money($other_paid));?></th><th></th></tr><tr><th colspan="3">Sisa Beban Customer</th><th><?php echo esc_html(self::money($invoice->balance_due));?></th><th></th></tr></tfoot></table></div><?php else:?><p>Belum ada item tagihan. Tambahkan item atau sinkronkan dari estimasi/sparepart.</p><?php endif;?>
            <div class="egmsm-action-row egmsm-sync-actions"><form method="post" action="<?php echo esc_url(admin_url('admin-post.php'));?>"><input type="hidden" name="action" value="egms_cashier_sync_job_costs"><input type="hidden" name="invoice_id" value="<?php echo esc_attr($invoice->id);?>"><input type="hidden" name="case_id" value="<?php echo esc_attr($case_id);?>"><?php wp_nonce_field('egms_cashier_sync_job_costs_'.$invoice->id);?><button class="egmsm-secondary" type="submit">↻ Sinkron Biaya Pekerjaan ke Nota</button></form></div>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php'));?>" class="egmsm-form egmsm-cashier-add-item"><input type="hidden" name="action" value="egms_cashier_add_item"><input type="hidden" name="invoice_id" value="<?php echo esc_attr($invoice->id);?>"><input type="hidden" name="case_id" value="<?php echo esc_attr($case_id);?>"><?php wp_nonce_field('egms_cashier_add_item_'.$invoice->id);?><h3>Tambah Item Tagihan</h3><div class="egmsm-form-grid"><label>Jenis<select name="item_type"><option value="service">Jasa</option><option value="part">Sparepart</option><option value="other">Biaya Lain</option></select></label><label>Uraian *<input name="description" required placeholder="Contoh: Jasa repair ECU"></label><label>Jumlah<input type="number" name="qty" min="0.01" step="0.01" value="1" required></label><label>Harga / unit<input type="number" name="unit_price" min="0" step="1" value="0" required></label><label>Catatan<input name="note" placeholder="Opsional"></label></div><button class="egmsm-primary" type="submit">＋ Tambahkan ke Nota</button></form>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php'));?>" class="egmsm-form egmsm-invoice-setting"><input type="hidden" name="action" value="egms_cashier_save_invoice"><input type="hidden" name="invoice_id" value="<?php echo esc_attr($invoice->id);?>"><input type="hidden" name="case_id" value="<?php echo esc_attr($case_id);?>"><?php wp_nonce_field('egms_cashier_save_invoice_'.$invoice->id);?><h3>Pengaturan Nota</h3><div class="egmsm-form-grid"><label>Diskon Total<input type="number" name="discount" min="0" step="1" value="<?php echo esc_attr($invoice->discount);?>"></label><label>Jatuh Tempo<input type="date" name="due_date" value="<?php echo esc_attr($invoice->due_date);?>"></label></div><label>Catatan untuk Customer<textarea name="notes" rows="3" placeholder="Contoh: Pembayaran tempo maksimal 7 hari."><?php echo esc_textarea($invoice->notes);?></textarea></label><button class="egmsm-secondary" type="submit">Simpan Pengaturan Nota</button></form>
            <hr class="egmsm-divider"><h3>Pembayaran</h3>
            <?php if($payments):?><div class="egmsm-payment-list"><?php foreach($payments as $p):?><article><div><strong><?php echo esc_html(self::money($p->amount));?></strong><span><?php echo esc_html(self::payment_label($p->payment_method));?></span><small><?php echo esc_html(mysql2date('d/m/Y H:i',$p->paid_at).($p->reference?' · '.$p->reference:'').($p->actor?' · '.$p->actor:''));?></small><?php if($p->note):?><em><?php echo esc_html($p->note);?></em><?php endif;?></div><form method="post" action="<?php echo esc_url(admin_url('admin-post.php'));?>" onsubmit="return confirm('Hapus catatan pembayaran ini?');"><input type="hidden" name="action" value="egms_cashier_delete_payment"><input type="hidden" name="invoice_id" value="<?php echo esc_attr($invoice->id);?>"><input type="hidden" name="case_id" value="<?php echo esc_attr($case_id);?>"><input type="hidden" name="payment_id" value="<?php echo esc_attr($p->id);?>"><?php wp_nonce_field('egms_cashier_delete_payment_'.$invoice->id.'_'.$p->id);?><button class="egmsm-small-danger" type="submit">Hapus</button></form></article><?php endforeach;?></div><?php else:?><p>Belum ada pembayaran.</p><?php endif;?>
            <?php if((float)$invoice->balance_due>0):?><form method="post" action="<?php echo esc_url(admin_url('admin-post.php'));?>" class="egmsm-form egmsm-payment-form"><input type="hidden" name="action" value="egms_cashier_add_payment"><input type="hidden" name="invoice_id" value="<?php echo esc_attr($invoice->id);?>"><input type="hidden" name="case_id" value="<?php echo esc_attr($case_id);?>"><?php wp_nonce_field('egms_cashier_add_payment_'.$invoice->id);?><div class="egmsm-form-grid"><label>Nominal Bayar *<input type="number" name="amount" min="1" max="<?php echo esc_attr($invoice->balance_due);?>" step="1" value="<?php echo esc_attr($invoice->balance_due);?>" required></label><label>Metode<select name="payment_method"><?php foreach(self::$payment_methods as $key=>$label):?><option value="<?php echo esc_attr($key);?>"><?php echo esc_html($label);?></option><?php endforeach;?></select></label><label>Waktu Pembayaran<input type="datetime-local" name="paid_at" value="<?php echo esc_attr(wp_date('Y-m-d\TH:i'));?>"></label><label>Referensi<input name="reference" placeholder="Nomor transfer / nama pengirim"></label></div><label>Catatan<textarea name="note" rows="2" placeholder="Opsional"></textarea></label><button class="egmsm-primary" type="submit">💳 Catat Pembayaran</button></form><?php elseif($overpaid<=0.01):?><div class="egmsm-paid-banner">✅ Pembayaran lunas. Nota online otomatis menampilkan status LUNAS.</div><?php endif;?>
        </section>
        <section class="egmsm-card egmsm-dp-panel" id="egms-dp">
            <div class="egmsm-info-head"><div><h2>Uang DP</h2><p>Opsional. DP langsung mengurangi sisa beban customer.</p></div><span class="egmsm-dp-icon">💰</span></div>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php'));?>" class="egmsm-form egmsm-dp-form">
                <input type="hidden" name="action" value="egms_cashier_save_down_payment"><input type="hidden" name="invoice_id" value="<?php echo esc_attr($invoice->id);?>"><input type="hidden" name="case_id" value="<?php echo esc_attr($case_id);?>"><?php wp_nonce_field('egms_cashier_save_down_payment_'.$invoice->id);?>
                <label>Nominal Uang DP<input type="number" name="down_payment" min="0" max="<?php echo esc_attr($max_dp);?>" step="1" value="<?php echo $down_payment>0?esc_attr($down_payment):'';?>" placeholder="Kosongkan jika tidak ada DP"></label>
                <div class="egmsm-dp-calc"><div><small>Total Tagihan</small><strong><?php echo esc_html(self::money($invoice->grand_total));?></strong></div><span>−</span><div><small>Uang DP</small><strong><?php echo esc_html(self::money($down_payment));?></strong></div><?php if($other_paid>0):?><span>−</span><div><small>Pembayaran Lain</small><strong><?php echo esc_html(self::money($other_paid));?></strong></div><?php endif;?><span>=</span><div class="is-result"><small>Sisa Beban Customer</small><strong><?php echo esc_html(self::money($invoice->balance_due));?></strong></div></div>
                <p class="egmsm-dp-hint">Kosongkan atau isi 0 untuk menghapus DP. Jangan catat DP yang sama sekali lagi sebagai pembayaran biasa. Nilai DP tampil di nota online dan cetak.</p>
                <button class="egmsm-primary" type="submit">Simpan Uang DP</button>
            </form>
        </section><?php
    }

    public static function mobile($screen='cashier'){
        if(!self::can_manage()){echo '<main class="egmsm-main"><section class="egmsm-card">Akses kasir hanya untuk Owner/Admin.</section></main>';return;}
        self::mobile_dashboard();
    }

    private static function mobile_nav(){?>
        <nav class="egmsm-role-nav"><?php if(current_user_can('egms_owner_access')):?><a href="<?php echo esc_url(self::mobile_url(['screen'=>'owner']));?>">Owner Dashboard</a><?php endif;?><a href="<?php echo esc_url(self::mobile_url(['screen'=>'jobs']));?>">PKB</a><a href="<?php echo esc_url(self::mobile_url(['screen'=>'returns']));?>">Garansi &amp; Kembali</a><a href="<?php echo esc_url(self::mobile_url(['screen'=>'inventory']));?>">Stok Sparepart</a><a class="active" href="<?php echo esc_url(self::mobile_url(['screen'=>'cashier']));?>">Kasir</a></nav><?php
    }

    private static function dashboard_rows($filter,$q,$period='all'){
        global $wpdb;$t=self::tables();$where="i.invoice_status='issued'";$args=[];
        if(in_array($period,['30','90','365'],true)){
            $days=(int)$period-1;
            $where.=" AND i.issued_at >= DATE_SUB(CURDATE(), INTERVAL {$days} DAY)";
        }
        if($filter==='owing'){$where.=' AND i.balance_due>0';}
        elseif(in_array($filter,['unpaid','partial','paid'],true)){$where.=' AND i.payment_status=%s';$args[]=$filter;}
        elseif($filter==='overdue'){$where.=" AND i.payment_status<>'paid' AND i.due_date IS NOT NULL AND i.due_date<CURDATE()";}
        if($q!==''){$like='%'.$wpdb->esc_like($q).'%';$where.=' AND (i.invoice_number LIKE %s OR c.case_code LIKE %s OR cu.name LIKE %s OR cu.workshop_name LIKE %s OR v.plate_number LIKE %s OR v.brand LIKE %s OR v.model LIKE %s)';for($x=0;$x<7;$x++)$args[]=$like;}
        $sql="SELECT i.*,c.case_code,c.status case_status,cu.name customer_name,cu.workshop_name,v.plate_number,v.brand,v.model FROM {$t['invoices']} i LEFT JOIN {$t['cases']} c ON c.id=i.case_id LEFT JOIN {$t['customers']} cu ON cu.id=c.customer_id LEFT JOIN {$t['vehicles']} v ON v.id=c.vehicle_id WHERE $where ORDER BY i.id DESC LIMIT 200";
        return $args?$wpdb->get_results($wpdb->prepare($sql,$args)):$wpdb->get_results($sql);
    }

    /**
     * One invoice cohort, one reference date (issued_at) for the Kasir KPIs.
     * The selected period filters issued invoices; payments are sums already
     * attached to those SAME invoices up to now, not cash paid_at in that range.
     * True cash received by paid_at remains available in Owner -> Arus Kas.
     * This prevents mixing 34 recent invoices with 88 payments to older notes.
     * A single invoice can still have several payment transactions.
     */
    public static function financial_summary($period='all'){
        global $wpdb;
        $period=EGMS_Owner::normalize_report_period($period);
        $t=self::tables();
        $where=EGMS_Owner::report_condition($period,'i.issued_at');
        $summary=$wpdb->get_row("SELECT COUNT(*) total,
            COALESCE(SUM(i.grand_total),0) billed,
            COALESCE(SUM(i.paid_total),0) paid,
            COALESCE(SUM(i.balance_due),0) outstanding,
            COALESCE(SUM(CASE WHEN i.paid_total>0 THEN 1 ELSE 0 END),0) paid_invoice_count,
            COALESCE(SUM(CASE WHEN i.paid_total>i.grand_total THEN i.paid_total-i.grand_total ELSE 0 END),0) overpaid,
            COALESCE(SUM(i.payment_status='paid'),0) paid_count,
            COALESCE(SUM(i.payment_status='partial'),0) partial_count,
            COALESCE(SUM(i.payment_status='unpaid'),0) unpaid_count,
            COALESCE(SUM(CASE WHEN i.balance_due>0 AND i.due_date IS NOT NULL AND i.due_date<CURDATE() THEN 1 ELSE 0 END),0) overdue_count
            FROM {$t['invoices']} i WHERE i.invoice_status='issued' {$where}");
        if(!$summary)$summary=(object)[];
        foreach(['total','paid_invoice_count','paid_count','partial_count','unpaid_count','overdue_count'] as $key)$summary->$key=(int)($summary->$key??0);
        foreach(['billed','paid','outstanding','overpaid'] as $key)$summary->$key=(float)($summary->$key??0);
        // In the current Kasir model, paid_total includes recorded payments + legacy DP.
        // Payment count is a different unit than invoice count; never equate the two.
        $payment_count=$wpdb->get_var("SELECT COUNT(*) FROM {$t['payments']} p
            INNER JOIN {$t['invoices']} i ON i.id=p.invoice_id
            WHERE i.invoice_status='issued' {$where}");
        $legacy_count=$wpdb->get_var("SELECT COUNT(*) FROM {$t['invoices']} i
            WHERE i.invoice_status='issued' AND i.down_payment>0 {$where}");
        $summary->payment_count=(int)$payment_count+(int)$legacy_count;
        return $summary;
    }

    private static function mobile_dashboard(){
        global $wpdb;$t=self::tables();
        $filter=sanitize_key($_GET['filter']??'all');$q=isset($_GET['q'])?sanitize_text_field(wp_unslash($_GET['q'])):'';
        $period=EGMS_Owner::normalize_period($_GET['period']??'all');
        $view=sanitize_key($_GET['view']??'invoices');
        $rows=self::dashboard_rows($filter,$q,$period);
        $summary=self::financial_summary($period);
        $report=EGMS_Owner::report_data($period);
        if($view==='payments'){
            // Match Owner/Kasir KPIs: only payments for invoices issued in the chosen window.
            // Individual payment dates may be outside this window; they remain part of these invoices.
            $iw=in_array($period,['30','90','365'],true)?' AND i.issued_at >= DATE_SUB(CURDATE(), INTERVAL '.((int)$period-1).' DAY)':'';
            $pw=$iw;$dpw=$iw;
            $payments=$wpdb->get_results("SELECT p.amount,p.paid_at,i.case_id,i.invoice_number,c.case_code,cu.name customer_name,cu.workshop_name,'Pembayaran' source FROM {$t['payments']} p INNER JOIN {$t['invoices']} i ON i.id=p.invoice_id LEFT JOIN {$t['cases']} c ON c.id=i.case_id LEFT JOIN {$t['customers']} cu ON cu.id=c.customer_id WHERE i.invoice_status='issued' {$pw} ORDER BY p.paid_at DESC LIMIT 150");
            $dp_rows=$wpdb->get_results("SELECT i.down_payment amount,i.issued_at paid_at,i.case_id,i.invoice_number,c.case_code,cu.name customer_name,cu.workshop_name,'DP lama (tanggal nota)' source FROM {$t['invoices']} i LEFT JOIN {$t['cases']} c ON c.id=i.case_id LEFT JOIN {$t['customers']} cu ON cu.id=c.customer_id WHERE i.invoice_status='issued' AND i.down_payment>0 {$dpw} ORDER BY i.issued_at DESC LIMIT 150");
            $all_rows=array_merge($payments?:[],$dp_rows?:[]);
            usort($all_rows,static function($a,$b){return strcmp($b->paid_at,$a->paid_at);});
            $all_rows=array_slice($all_rows,0,150);
            ?>
            <main class="egmsm-main egmsm-cashier-main"><?php self::mobile_nav();?><section class="egmsm-cashier-hero"><div><h1>Pembayaran Masuk</h1><p>Pembayaran yang tercatat pada nota terbit <?php echo esc_html($period==='all'?'semua periode':$period.' hari terakhir');?>.</p></div></section>
            <section class="egmsm-cashier-kpis"><article class="is-paid"><span>✓</span><div><small>Pembayaran Masuk</small><strong><?php echo esc_html(self::money($summary->paid));?></strong><em><?php echo (int)$summary->paid_invoice_count;?> dari <?php echo (int)$summary->total;?> nota sudah menerima pembayaran</em></div></article></section>
            <p class="egmsm-estimate-note">Pembayaran ditautkan berdasarkan tanggal terbit nota, bukan tanggal uang diterima. DP lama ikut dihitung. Untuk kas masuk menurut tanggal bayar lihat Laporan → Arus Kas.</p>
            <p class="egmsm-estimate-note">Menampilkan hingga 150 catatan terbaru pada periode terpilih.</p>
            <a class="egmsm-secondary" href="<?php echo esc_url(self::mobile_url(['screen'=>'cashier','period'=>$period]));?>">← Lihat Semua Nota</a>
            <section class="egmsm-cashier-list"><?php if(!$all_rows):?><div class="egmsm-card">Belum ada pembayaran pada periode ini.</div><?php endif;?><?php foreach($all_rows as $r):?><a class="egmsm-card egmsm-invoice-card" href="<?php echo esc_url(self::mobile_url(['case_id'=>$r->case_id]));?>#egms-kasir"><div class="egmsm-invoice-card-head"><div><small><?php echo esc_html($r->invoice_number.' · '.$r->source);?></small><h2><?php echo esc_html($r->workshop_name?:$r->customer_name);?></h2><p><?php echo esc_html(mysql2date('d/m/Y H:i',$r->paid_at));?></p></div><strong><?php echo esc_html(self::money($r->amount));?></strong></div></a><?php endforeach;?></section></main><?php return;
        }
        ?>
        <main class="egmsm-main egmsm-cashier-main"><?php self::mobile_nav();?><?php if($period!=='all'):?><details class="egmsm-v52-filter-info"><summary>ℹ️ Info ringkasan <?php echo (int)$period;?> hari</summary><p>Ketiga angka Kasir dihitung dari nota yang diterbitkan dalam periode ini. Pembayaran adalah jumlah yang sudah dibayarkan pada nota tersebut sampai sekarang. Untuk uang masuk menurut tanggal pembayaran lihat Laporan → Arus Kas.</p></details><?php endif;?><section class="egmsm-cashier-hero"><div><span>🧾 KASIR</span><h1>Pembayaran &amp; Nota Online</h1><p>Tutup PKB menjadi tagihan, catat pelunasan, dan bagikan nota kepada customer.</p></div></section><section class="egmsm-cashier-kpis"><article class="is-note"><span>🧾</span><div><small>Total Nota</small><strong><?php echo (int)($summary->total??0);?></strong><em><?php echo $period==='all'?'Seluruh periode':$period.' hari terakhir';?></em></div></article><article class="is-billed"><span>💳</span><div><small>Total Tagihan</small><strong><?php echo esc_html(self::money($summary->billed??0));?></strong><em>Nilai nota dibuat</em></div></article><article class="is-paid"><span>✓</span><div><small>Pembayaran Masuk</small><strong><?php echo esc_html(self::money($summary->paid??0));?></strong><em><?php echo (int)$summary->paid_invoice_count;?> dari <?php echo (int)$summary->total;?> nota tercatat dibayar</em></div></article><article class="is-outstanding"><span>!</span><div><small>Tagihan Customer</small><strong><?php echo esc_html(self::money($summary->outstanding??0));?></strong><em>Sisa pada nota periode terpilih</em></div></article></section>
        <nav class="egmsm-tabs egmsm-cashier-tabs"><a class="<?php echo $filter==='all'?'active':'';?>" href="<?php echo esc_url(self::mobile_url(['screen'=>'cashier','filter'=>'all','period'=>$period]));?>"><span>Semua</span><b><?php echo (int)($summary->total??0);?></b></a><a class="<?php echo $filter==='owing'?'active':'';?>" href="<?php echo esc_url(self::mobile_url(['screen'=>'cashier','filter'=>'owing','period'=>$period]));?>"><span>Tagihan Customer</span><b>›</b></a><a class="<?php echo $filter==='unpaid'?'active':'';?>" href="<?php echo esc_url(self::mobile_url(['screen'=>'cashier','filter'=>'unpaid','period'=>$period]));?>"><span>Belum Bayar</span><b><?php echo (int)($summary->unpaid_count??0);?></b></a><a class="<?php echo $filter==='partial'?'active':'';?>" href="<?php echo esc_url(self::mobile_url(['screen'=>'cashier','filter'=>'partial','period'=>$period]));?>"><span>Sebagian</span><b><?php echo (int)($summary->partial_count??0);?></b></a><a class="<?php echo $filter==='paid'?'active':'';?>" href="<?php echo esc_url(self::mobile_url(['screen'=>'cashier','filter'=>'paid','period'=>$period]));?>"><span>Lunas</span><b><?php echo (int)($summary->paid_count??0);?></b></a><a class="<?php echo $filter==='overdue'?'active':'';?>" href="<?php echo esc_url(self::mobile_url(['screen'=>'cashier','filter'=>'overdue','period'=>$period]));?>"><span>Jatuh Tempo</span><b>!</b></a></nav>
        <section class="egmsm-card egmsm-search-card"><form method="get" action="<?php echo esc_url(home_url('/egms-mobile/'));?>" class="egmsm-search-form"><input type="hidden" name="screen" value="cashier"><input type="hidden" name="filter" value="<?php echo esc_attr($filter);?>"><input type="hidden" name="period" value="<?php echo esc_attr($period);?>"><input type="search" name="q" value="<?php echo esc_attr($q);?>" placeholder="Cari nota, PKB, customer, bengkel, atau plat"><button class="egmsm-primary">🔎 Cari</button><?php if($q!==''):?><a class="egmsm-secondary" href="<?php echo esc_url(self::mobile_url(['screen'=>'cashier','filter'=>$filter]));?>">Bersihkan</a><?php endif;?></form></section>
        <section class="egmsm-cashier-list"><?php if(!$rows):?><div class="egmsm-card egmsm-empty"><h3>Nota belum ditemukan</h3><p>Buka PKB lalu tekan “Buat Nota dari PKB”.</p></div><?php endif;foreach($rows as $r):$overdue=$r->payment_status!=='paid'&&$r->due_date&&$r->due_date<wp_date('Y-m-d');?><a class="egmsm-card egmsm-invoice-card <?php echo $overdue?'is-overdue':'';?>" href="<?php echo esc_url(self::mobile_url(['case_id'=>$r->case_id]));?>#egms-kasir"><div class="egmsm-invoice-card-head"><div><small><?php echo esc_html($r->invoice_number.' · '.$r->case_code);?></small><h2><?php echo esc_html($r->plate_number?:'-');?></h2><p><?php echo esc_html(trim($r->brand.' '.$r->model));?></p></div><span class="egmsm-payment-pill is-<?php echo esc_attr($r->payment_status);?>"><?php echo esc_html(self::status_label($r->payment_status));?></span></div><dl><div><dt>Customer</dt><dd><?php echo esc_html($r->workshop_name?:$r->customer_name);?></dd></div><div><dt>Total</dt><dd><?php echo esc_html(self::money($r->grand_total));?></dd></div><div><dt>Dibayar</dt><dd><?php echo esc_html(self::money($r->paid_total));?></dd></div><div><dt>Sisa</dt><dd><b><?php echo esc_html(self::money($r->balance_due));?></b></dd></div><div><dt>Jatuh tempo</dt><dd><?php echo esc_html($r->due_date?mysql2date('d/m/Y',$r->due_date):'-');?></dd></div></dl><?php if($overdue):?><p class="egmsm-stock-warning">⚠️ Pembayaran melewati jatuh tempo.</p><?php endif;?></a><?php endforeach;?></section></main><?php
    }

    public static function receipt_url($invoice){
        $token=is_object($invoice)?$invoice->receipt_token:(string)$invoice;
        return add_query_arg('egms_receipt',$token,home_url('/'));
    }

    public static function maybe_render_receipt(){
        if(empty($_GET['egms_receipt']))return;
        $token=sanitize_text_field(wp_unslash($_GET['egms_receipt']));
        global $wpdb;$t=self::tables();
        $invoice=$wpdb->get_row($wpdb->prepare("SELECT i.*,c.case_code,c.intake_date,c.system_type,c.module_vendor,c.module_code,cu.name customer_name,cu.workshop_name,cu.customer_type,v.plate_number,v.brand,v.model,v.year FROM {$t['invoices']} i LEFT JOIN {$t['cases']} c ON c.id=i.case_id LEFT JOIN {$t['customers']} cu ON cu.id=c.customer_id LEFT JOIN {$t['vehicles']} v ON v.id=c.vehicle_id WHERE i.receipt_token=%s",$token));
        if(!$invoice){self::render_invalid_receipt();exit;}
        self::recalculate($invoice->id);
        $invoice=$wpdb->get_row($wpdb->prepare("SELECT i.*,c.case_code,c.intake_date,c.system_type,c.module_vendor,c.module_code,cu.name customer_name,cu.workshop_name,cu.customer_type,v.plate_number,v.brand,v.model,v.year FROM {$t['invoices']} i LEFT JOIN {$t['cases']} c ON c.id=i.case_id LEFT JOIN {$t['customers']} cu ON cu.id=c.customer_id LEFT JOIN {$t['vehicles']} v ON v.id=c.vehicle_id WHERE i.id=%d",$invoice->id));
        $items=$wpdb->get_results($wpdb->prepare("SELECT * FROM {$t['invoice_items']} WHERE invoice_id=%d ORDER BY sort_order,id",$invoice->id));
        $payments=$wpdb->get_results($wpdb->prepare("SELECT amount,payment_method,reference,note,paid_at FROM {$t['payments']} WHERE invoice_id=%d ORDER BY paid_at,id",$invoice->id));
        self::render_receipt($invoice,$items,$payments);exit;
    }

    private static function render_invalid_receipt(){status_header(404);?><!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>Nota tidak tersedia</title><style>body{margin:0;background:#eef2f7;font-family:Arial,sans-serif;color:#172033;display:grid;min-height:100vh;place-items:center}.card{margin:24px;max-width:520px;background:#fff;border:1px solid #dbe2ea;border-radius:24px;padding:34px;text-align:center;box-shadow:0 15px 45px #0f172a18}.logo{width:70px;height:70px;border-radius:20px;background:#2454d6;color:#fff;display:grid;place-items:center;font-weight:800;font-size:25px;margin:auto}</style></head><body><main class="card"><div class="logo">EG</div><h1>Nota tidak tersedia</h1><p>Tautan nota tidak valid. Silakan hubungi Edmond Auto Garage untuk memperoleh tautan terbaru.</p></main></body></html><?php }

    private static function render_receipt($i,$items,$payments){
        $customer=$i->workshop_name?trim($i->workshop_name.' · '.$i->customer_name):$i->customer_name;
        $vehicle=trim($i->brand.' '.$i->model.' '.$i->year);
        $module=trim($i->system_type.' '.$i->module_vendor.' '.$i->module_code);
        $overdue=$i->payment_status!=='paid'&&$i->due_date&&$i->due_date<wp_date('Y-m-d');
        $down_payment=(float)($i->down_payment??0);
        $other_paid=max(0,(float)$i->paid_total-$down_payment);
        $bank_name='BCA';
        $bank_account='2711746490';
        $bank_holder='Aris Hudiansyah';
        $business_license='AHU-0054551-AH.01.14.2023';
        $logo_url=EGMS_URL.'assets/icon-192.png';
        ?><!doctype html><html lang="id"><head><meta charset="<?php echo esc_attr(get_bloginfo('charset'));?>"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover"><meta name="robots" content="noindex,nofollow,noarchive"><meta name="theme-color" content="#0f172a"><title><?php echo esc_html('Nota '.$i->invoice_number.' - Edmond Auto Garage');?></title><style>
        *{box-sizing:border-box}html{scroll-behavior:smooth}body{margin:0;background:#eef2f7;color:#172033;font-family:Arial,Helvetica,sans-serif}.wrap{max-width:760px;margin:auto;padding:20px}.head{background:linear-gradient(140deg,#0f172a,#1d4ed8 70%,#0ea5e9);color:#fff;padding:26px 0 34px}.brand{display:flex;justify-content:space-between;gap:16px;align-items:center}.brand-main{display:flex;align-items:center;gap:12px}.logo{width:54px;height:54px;border-radius:15px;background:#fff;display:grid;place-items:center;overflow:hidden;box-shadow:inset 0 0 0 1px #ffffff24}.logo img{width:100%;height:100%;object-fit:cover;display:block}.brand b{display:block;font-size:18px}.brand small{display:block;color:#bdc7d8;margin-top:4px}.view{border:1px solid #71809a;border-radius:999px;padding:8px 12px;font-size:12px}.title{margin:24px 0 0}.title h1{margin:0;font-size:30px}.title p{margin:7px 0 0;color:#c7d0df}.receipt-main{padding-top:0}.bill-hero{position:relative;margin-top:-18px;padding:22px;border-radius:22px;background:#fff;border:1px solid #d9e0e9;box-shadow:0 15px 40px #0f172a1a}.bill-top{display:flex;justify-content:space-between;align-items:flex-start;gap:14px}.bill-top small,.amount-main small,.amount-grid small,.bank-box small{display:block;color:#758097;font-size:12px}.bill-top h2{margin:5px 0 0;font-size:20px}.pill{display:inline-flex;padding:8px 12px;border-radius:999px;font-weight:800;font-size:13px;white-space:nowrap}.pill.unpaid{background:#fee2e2;color:#991b1b}.pill.partial{background:#fef3c7;color:#92400e}.pill.paid{background:#dcfce7;color:#166534}.amount-main{margin-top:18px;padding:18px;border-radius:17px;background:linear-gradient(135deg,#eff6ff,#eef2ff);border:1px solid #c7d7fe}.amount-main strong{display:block;margin-top:6px;font-size:34px;line-height:1;color:#12359b}.amount-grid{display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-top:10px}.amount-grid>div{padding:13px;border-radius:14px;background:#f8fafc;border:1px solid #e3e8ef}.amount-grid strong{display:block;margin-top:5px;font-size:18px}.amount-grid .balance strong{color:#b91c1c}.bank-box{display:flex;align-items:center;justify-content:space-between;gap:14px;margin-top:12px;padding:16px;border-radius:16px;background:#0f172a;color:#fff}.bank-copy{display:flex;align-items:center;gap:12px}.bank-icon{display:grid;place-items:center;width:42px;height:42px;border-radius:12px;background:#2454d6;font-weight:900}.bank-box small{color:#aebbd0}.bank-box strong{display:block;margin-top:4px;font-size:20px;letter-spacing:.04em}.bank-box em{display:block;margin-top:4px;color:#d6deea;font-size:12px;font-style:normal}.copy-account{border:0;border-radius:11px;padding:11px 13px;background:#fff;color:#172033;font-weight:800;cursor:pointer;white-space:nowrap}.overdue{background:#fee2e2;color:#991b1b;border-radius:12px;padding:11px;margin-top:12px}.receipt-jump{position:sticky;top:0;z-index:20;display:flex;gap:7px;overflow-x:auto;padding-top:10px;padding-bottom:10px;background:#eef2f7e8;backdrop-filter:blur(10px);scrollbar-width:none}.receipt-jump::-webkit-scrollbar{display:none}.receipt-jump a{flex:0 0 auto;padding:8px 12px;border:1px solid #d6deea;border-radius:999px;background:#fff;color:#334155;text-decoration:none;font-size:12px;font-weight:800;box-shadow:0 4px 12px #0f172a0d}.card{background:#fff;border:1px solid #d9e0e9;border-radius:20px;padding:22px;margin-top:18px;box-shadow:0 8px 26px #0f172a0d}.card[id]{scroll-margin-top:70px}.card h2{display:flex;align-items:center;gap:8px;font-size:18px;margin-top:0}.card h2:before{display:grid;place-items:center;width:31px;height:31px;border-radius:9px;background:#eff6ff;color:#1d4ed8;font-size:15px}.card#nota-customer h2:before{content:"👤"}.card#nota-tagihan h2:before{content:"🧾"}.card#nota-pembayaran h2:before{content:"💳"}.card#nota-tagihan{border-top:5px solid #7c3aed}.card#nota-pembayaran{border-top:5px solid #16a34a}.grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px}.info{background:#f7f9fc;border:1px solid #e4e9f0;border-radius:14px;padding:13px}.info span{display:block;color:#758097;font-size:12px;margin-bottom:5px}.info strong{display:block;overflow-wrap:anywhere}.table{width:100%;border-collapse:collapse}.table th,.table td{padding:12px 8px;border-bottom:1px solid #e5e9ef;text-align:left;vertical-align:top}.table th{color:#68758a;font-size:11px;text-transform:uppercase}.table td:nth-child(n+2),.table th:nth-child(n+2){text-align:right}.table small{display:block;color:#7b879c;margin-top:4px}.totals{margin-top:16px;padding:14px;border:1px solid #e2e8f0;border-radius:14px;background:#f8fafc}.totals>div{display:flex;justify-content:space-between;gap:16px;padding:8px 0}.totals .grand{border-radius:10px;padding-left:9px;padding-right:9px;background:#fff;font-size:17px}.totals .balance{color:#b91c1c}.paid-box{margin-top:13px;background:#dcfce7;color:#166534;border-radius:15px;padding:16px;text-align:center;font-size:20px;font-weight:900;letter-spacing:.12em}.payments article{display:flex;justify-content:space-between;gap:12px;padding:12px 0;border-bottom:1px solid #e5e9ef}.payments small{display:block;color:#7b879c;margin-top:4px}.actions{display:flex;gap:10px;flex-wrap:wrap;margin-top:18px}.actions button{min-height:45px;border:0;border-radius:12px;padding:13px 16px;font-weight:800;cursor:pointer}.print{background:#2454d6;color:#fff}.share{background:#e6ebf4;color:#172033}.foot{text-align:center;color:#7a8497;font-size:12px;padding:24px 12px 36px}.print-sheet{display:none}
        @media(max-width:560px){.wrap{padding:14px}.brand{align-items:flex-start}.view{font-size:10px}.title h1{font-size:25px}.bill-hero{margin-top:-12px;padding:17px}.bill-top{align-items:flex-start}.amount-main strong{font-size:29px}.amount-grid{grid-template-columns:1fr}.bank-box{align-items:flex-start;flex-direction:column}.bank-box .copy-account{width:100%}.receipt-jump{padding-left:14px;padding-right:14px}.grid{grid-template-columns:1fr}.card{padding:17px}.table{font-size:13px}.table th,.table td{padding:10px 5px}.actions{display:grid;grid-template-columns:1fr}.actions button{width:100%}}
        @page{size:A4 portrait;margin:6mm}
        @media print{
            html,body{margin:0!important;padding:0!important;background:#fff!important;width:auto!important;min-height:0!important;-webkit-print-color-adjust:exact;print-color-adjust:exact}
            .screen-receipt,.foot{display:none!important}
            .print-sheet{display:block!important;width:198mm;margin:0 auto;background:#fff;color:#111827;font-size:8.5px;line-height:1.15;zoom:var(--egms-print-scale,1)}
            .print-head{display:flex;justify-content:space-between;align-items:flex-start;padding-bottom:2mm;border-bottom:1.2px solid #1d4ed8}.print-brand{display:flex;gap:2mm;align-items:center}.print-logo{display:grid;place-items:center;width:10mm;height:10mm;border-radius:2.5mm;background:#fff;overflow:hidden;border:1px solid #dbe2ea}.print-logo img{width:100%;height:100%;object-fit:cover;display:block}.print-brand b{display:block;font-size:12px}.print-brand small{display:block;color:#64748b;margin-top:1mm}.print-title{text-align:right}.print-title h1{margin:0;font-size:15px}.print-title p{margin:1mm 0 0;color:#64748b}.print-status{display:inline-block;margin-top:1mm;padding:1mm 2mm;border-radius:99mm;background:#e2e8f0;font-weight:800}.print-status.paid{background:#dcfce7;color:#166534}.print-status.partial{background:#fef3c7;color:#92400e}.print-status.unpaid{background:#fee2e2;color:#991b1b}.print-meta{display:grid;grid-template-columns:repeat(4,1fr);gap:1.2mm;margin-top:2mm}.print-meta div{padding:1.3mm;border:1px solid #dbe2ea;border-radius:2mm;background:#f8fafc}.print-meta span{display:block;color:#64748b;font-size:8px;text-transform:uppercase}.print-meta strong{display:block;margin-top:.5mm;font-size:8.5px;overflow-wrap:anywhere}.print-items{width:100%;border-collapse:collapse;margin-top:2mm}.print-items th,.print-items td{padding:.9mm 1mm;border-bottom:1px solid #dbe2ea;text-align:left;vertical-align:top}.print-items th{background:#eff6ff;color:#334155;font-size:8px;text-transform:uppercase}.print-items td:nth-child(n+2),.print-items th:nth-child(n+2){text-align:right}.print-items small{display:block;color:#64748b;margin-top:.3mm;font-size:7px}.print-bottom{display:grid;grid-template-columns:1.1fr .9fr;gap:2mm;margin-top:2mm;break-inside:avoid}.print-bank{padding:2mm;border-radius:3mm;background:#0f172a;color:#fff}.print-bank small{display:block;color:#aebbd0;text-transform:uppercase}.print-bank strong{display:block;margin-top:.8mm;font-size:13px;letter-spacing:.05em}.print-bank span{display:block;margin-top:.6mm;color:#e2e8f0}.print-total{padding:1.5mm;border:1px solid #dbe2ea;border-radius:3mm}.print-total div{display:flex;justify-content:space-between;gap:3mm;padding:.6mm 0}.print-total .grand{margin-top:.6mm;padding-top:1mm;border-top:1px solid #94a3b8;font-size:11px;font-weight:900}.print-total .balance{color:#b91c1c}.print-note{margin-top:1.5mm;padding:1.5mm;border:1px solid #dbe2ea;border-radius:2.5mm}.print-note b{display:block;margin-bottom:.6mm}.print-thanks{display:flex;justify-content:space-between;gap:5mm;margin-top:1.8mm;padding-top:1.5mm;border-top:1px solid #cbd5e1;color:#64748b;font-size:7.5px}.print-thanks strong{color:#172033}.print-overdue{margin-top:1.2mm;padding:1.2mm;border-radius:2mm;background:#fee2e2;color:#991b1b;font-weight:800}
        }
        </style></head><body>
        <section class="print-sheet" id="egmsPrintSheet" aria-hidden="true"><header class="print-head"><div class="print-brand"><div class="print-logo"><img src="<?php echo esc_url($logo_url);?>" alt="Logo Edmond Auto Garage"></div><div><b>Edmond Auto Garage</b><small>Spesialis ECU &amp; Elektrikal Mobil</small><small>No. Izin Usaha: <?php echo esc_html($business_license);?></small></div></div><div class="print-title"><h1><?php echo esc_html($i->invoice_number);?></h1><p><?php echo esc_html($i->case_code.' · '.$i->plate_number);?></p><span class="print-status <?php echo esc_attr($i->payment_status);?>"><?php echo esc_html(self::status_label($i->payment_status));?></span></div></header><div class="print-meta"><div><span>Customer</span><strong><?php echo esc_html($customer?:'-');?></strong></div><div><span>Kendaraan</span><strong><?php echo esc_html($vehicle?:'-');?></strong></div><div><span>Sistem / Modul</span><strong><?php echo esc_html($module?:'-');?></strong></div><div><span>Tanggal Nota</span><strong><?php echo esc_html(mysql2date('d/m/Y H:i',$i->issued_at));?></strong></div></div><?php if($overdue):?><div class="print-overdue">Tagihan melewati jatuh tempo <?php echo esc_html(mysql2date('d/m/Y',$i->due_date));?>.</div><?php endif;?><table class="print-items"><thead><tr><th>Uraian</th><th>Qty</th><th>Harga</th><th>Total</th></tr></thead><tbody><?php if($items):foreach($items as $x):?><tr><td><strong><?php echo esc_html($x->description);?></strong><?php if($x->note):?><small><?php echo esc_html($x->note);?></small><?php endif;?></td><td><?php echo esc_html(self::qty($x->qty));?></td><td><?php echo esc_html(self::money($x->unit_price));?></td><td><strong><?php echo esc_html(self::money($x->total));?></strong></td></tr><?php endforeach;else:?><tr><td colspan="4">Belum ada rincian tagihan.</td></tr><?php endif;?></tbody></table><div class="print-bottom"><div class="print-bank"><small>Tujuan Transfer</small><strong><?php echo esc_html($bank_name.' '.$bank_account);?></strong><span>a.n. <?php echo esc_html($bank_holder);?></span></div><div class="print-total"><div><span>Subtotal</span><strong><?php echo esc_html(self::money($i->subtotal));?></strong></div><div><span>Diskon</span><strong>- <?php echo esc_html(self::money($i->discount));?></strong></div><div class="grand"><span>Total Tagihan</span><strong><?php echo esc_html(self::money($i->grand_total));?></strong></div><div><span>Uang DP</span><strong>- <?php echo esc_html(self::money($down_payment));?></strong></div><?php if($other_paid>0):?><div><span>Pembayaran Lain</span><strong>- <?php echo esc_html(self::money($other_paid));?></strong></div><?php endif;?><div class="grand balance"><span>Sisa Beban Customer</span><strong><?php echo esc_html(self::money($i->balance_due));?></strong></div></div></div><?php if($i->notes):?><div class="print-note"><b>Catatan</b><span><?php echo nl2br(esc_html($i->notes));?></span></div><?php endif;?><div class="print-thanks"><span>Terima kasih telah mempercayakan kendaraan Anda kepada Edmond Auto Garage.</span><strong>Nota digital EGMS · <?php echo esc_html($business_license);?></strong></div></section>
        <div class="screen-receipt"><header class="head"><div class="wrap"><div class="brand"><div class="brand-main"><div class="logo"><img src="<?php echo esc_url($logo_url);?>" alt="Logo Edmond Auto Garage"></div><div><b>Edmond Auto Garage</b><small>Spesialis ECU &amp; Elektrikal Mobil</small><small>No. Izin Usaha: <?php echo esc_html($business_license);?></small></div></div><span class="view">NOTA ONLINE</span></div><div class="title"><h1><?php echo esc_html($i->invoice_number);?></h1><p><?php echo esc_html($i->case_code.' · '.$i->plate_number);?></p></div></div></header><main class="wrap receipt-main"><section class="bill-hero" id="nota-ringkasan"><div class="bill-top"><div><small>Status Pembayaran</small><h2><?php echo esc_html(self::status_label($i->payment_status));?></h2></div><span class="pill <?php echo esc_attr($i->payment_status);?>"><?php echo esc_html(self::status_label($i->payment_status));?></span></div><div class="amount-main"><small>Total Tagihan</small><strong><?php echo esc_html(self::money($i->grand_total));?></strong></div><div class="amount-grid"><?php if($down_payment>0):?><div><small>Uang DP</small><strong><?php echo esc_html(self::money($down_payment));?></strong></div><?php endif;?><div><small>Total Dibayar</small><strong><?php echo esc_html(self::money($i->paid_total));?></strong></div><div class="balance"><small>Sisa Beban Customer</small><strong><?php echo esc_html(self::money($i->balance_due));?></strong></div></div><div class="bank-box"><div class="bank-copy"><span class="bank-icon">BCA</span><div><small>Tujuan Transfer</small><strong><?php echo esc_html($bank_account);?></strong><em>a.n. <?php echo esc_html($bank_holder);?></em></div></div><button class="copy-account" type="button" id="copyAccount" data-account="<?php echo esc_attr($bank_account);?>">Salin Rekening</button></div><?php if($overdue):?><div class="overdue">⚠️ Tagihan telah melewati tanggal jatuh tempo <?php echo esc_html(mysql2date('d/m/Y',$i->due_date));?>.</div><?php endif;?></section><nav class="receipt-jump" aria-label="Navigasi nota"><a href="#nota-ringkasan">Ringkasan</a><a href="#nota-customer">Customer</a><a href="#nota-tagihan">Tagihan</a><?php if($payments):?><a href="#nota-pembayaran">Pembayaran</a><?php endif;?></nav><section class="card" id="nota-customer"><h2>Informasi Customer &amp; Kendaraan</h2><div class="grid"><div class="info"><span>Customer</span><strong><?php echo esc_html($customer?:'-');?></strong></div><div class="info"><span>Nomor Polisi</span><strong><?php echo esc_html($i->plate_number?:'-');?></strong></div><div class="info"><span>Kendaraan</span><strong><?php echo esc_html($vehicle?:'-');?></strong></div><div class="info"><span>Sistem / Modul</span><strong><?php echo esc_html($module?:'-');?></strong></div><div class="info"><span>Tanggal Masuk</span><strong><?php echo esc_html($i->intake_date?mysql2date('d/m/Y',$i->intake_date):'-');?></strong></div><div class="info"><span>Tanggal Nota</span><strong><?php echo esc_html(mysql2date('d/m/Y H:i',$i->issued_at));?></strong></div></div></section><section class="card" id="nota-tagihan"><h2>Rincian Tagihan</h2><?php if($items):?><div style="overflow:auto"><table class="table"><thead><tr><th>Uraian</th><th>Qty</th><th>Harga</th><th>Total</th></tr></thead><tbody><?php foreach($items as $x):?><tr><td><strong><?php echo esc_html($x->description);?></strong><?php if($x->note):?><small><?php echo esc_html($x->note);?></small><?php endif;?></td><td><?php echo esc_html(self::qty($x->qty));?></td><td><?php echo esc_html(self::money($x->unit_price));?></td><td><strong><?php echo esc_html(self::money($x->total));?></strong></td></tr><?php endforeach;?></tbody></table></div><?php else:?><p>Belum ada rincian tagihan.</p><?php endif;?><div class="totals"><div><span>Subtotal</span><strong><?php echo esc_html(self::money($i->subtotal));?></strong></div><div><span>Diskon</span><strong>- <?php echo esc_html(self::money($i->discount));?></strong></div><div class="grand"><span>Total Tagihan</span><strong><?php echo esc_html(self::money($i->grand_total));?></strong></div><div><span>Uang DP</span><strong>- <?php echo esc_html(self::money($down_payment));?></strong></div><?php if($other_paid>0):?><div><span>Pembayaran Lain</span><strong>- <?php echo esc_html(self::money($other_paid));?></strong></div><?php endif;?><div><span>Total Dibayar</span><strong><?php echo esc_html(self::money($i->paid_total));?></strong></div><div class="grand balance"><span>Sisa Beban Customer</span><strong><?php echo esc_html(self::money($i->balance_due));?></strong></div><?php if($i->due_date):?><div><span>Jatuh Tempo</span><strong><?php echo esc_html(mysql2date('d/m/Y',$i->due_date));?></strong></div><?php endif;?></div><?php if($i->payment_status==='paid'):?><div class="paid-box">LUNAS</div><?php endif;?></section><?php if($payments):?><section class="card" id="nota-pembayaran"><h2>Riwayat Pembayaran</h2><div class="payments"><?php foreach($payments as $p):?><article><div><strong><?php echo esc_html(self::payment_label($p->payment_method));?></strong><small><?php echo esc_html(mysql2date('d/m/Y H:i',$p->paid_at).($p->reference?' · '.$p->reference:''));?></small><?php if($p->note):?><small><?php echo esc_html($p->note);?></small><?php endif;?></div><b><?php echo esc_html(self::money($p->amount));?></b></article><?php endforeach;?></div></section><?php endif;?><?php if($i->notes):?><section class="card"><h2>Catatan</h2><p style="white-space:pre-line;line-height:1.6"><?php echo esc_html($i->notes);?></p></section><?php endif;?><section class="card"><h2>Terima Kasih</h2><p>Terima kasih telah mempercayakan kendaraan Anda kepada Edmond Auto Garage. Simpan tautan nota ini sebagai bukti pembayaran dan riwayat transaksi.</p><div class="actions"><button class="print" onclick="window.print()">🖨️ Cetak / Simpan PDF</button><button class="share" id="shareNota">📤 Bagikan Nota</button></div></section></main></div><footer class="foot">Nota digital EGMS · Edmond Auto Garage · <?php echo esc_html($business_license);?></footer><script>
        (function(){
            var copyButton=document.getElementById('copyAccount');
            if(copyButton){copyButton.addEventListener('click',async function(){var account=this.getAttribute('data-account')||'';try{await navigator.clipboard.writeText(account);this.textContent='Tersalin ✓';setTimeout(()=>this.textContent='Salin Rekening',1800);}catch(e){window.prompt('Salin nomor rekening berikut:',account);}});}
            var shareButton=document.getElementById('shareNota');
            if(shareButton){shareButton.addEventListener('click',async function(){var data={title:document.title,text:'Nota <?php echo esc_js($i->invoice_number);?>',url:location.href};try{if(navigator.share){await navigator.share(data)}else{await navigator.clipboard.writeText(location.href);alert('Link nota disalin.')}}catch(e){}});}
            function fitPrintReceipt(){var sheet=document.getElementById('egmsPrintSheet');if(!sheet)return;var oldDisplay=sheet.style.display,oldPosition=sheet.style.position,oldVisibility=sheet.style.visibility,oldWidth=sheet.style.width,oldZoom=sheet.style.zoom;sheet.style.display='block';sheet.style.position='absolute';sheet.style.visibility='hidden';sheet.style.width='198mm';sheet.style.zoom='1';var available=283*(96/25.4);var content=Math.max(sheet.scrollHeight,1);var scale=Math.min(1,available/content);sheet.style.setProperty('--egms-print-scale',Math.max(.2,scale).toFixed(3));sheet.style.display=oldDisplay;sheet.style.position=oldPosition;sheet.style.visibility=oldVisibility;sheet.style.width=oldWidth;sheet.style.zoom=oldZoom;}
            window.addEventListener('beforeprint',fitPrintReceipt);window.addEventListener('load',function(){setTimeout(fitPrintReceipt,120);});
        })();
        </script></body></html><?php
    }

    public static function delete_case_data($case_id){
        global $wpdb;$t=self::tables();$invoice_id=(int)$wpdb->get_var($wpdb->prepare("SELECT id FROM {$t['invoices']} WHERE case_id=%d",absint($case_id)));
        if(!$invoice_id)return true;
        if($wpdb->delete($t['payments'],['invoice_id'=>$invoice_id])===false)return false;
        if($wpdb->delete($t['invoice_items'],['invoice_id'=>$invoice_id])===false)return false;
        if($wpdb->delete($t['invoices'],['id'=>$invoice_id])===false)return false;
        return true;
    }

    public static function menu(){
        add_submenu_page('egms-dashboard','Kasir & Pembayaran','Kasir & Pembayaran','egms_admin_access','egms-cashier',[__CLASS__,'admin_page']);
    }

    public static function admin_page(){
        if(!self::can_manage())wp_die('Akses kasir diperlukan.');
        $rows=self::dashboard_rows('all',isset($_GET['q'])?sanitize_text_field(wp_unslash($_GET['q'])):'');
        ?><div class="wrap"><h1>Kasir, Pembayaran &amp; Nota Online</h1><p>Kelola tagihan melalui EGMS Mobile. Halaman ini menampilkan ringkasan nota yang telah dibuat.</p><p><a class="button button-primary" href="<?php echo esc_url(self::mobile_url(['screen'=>'cashier']));?>">Buka Kasir Mobile</a></p><table class="widefat striped"><thead><tr><th>Nota</th><th>PKB</th><th>Customer</th><th>Kendaraan</th><th>Total</th><th>Terbayar</th><th>Sisa</th><th>Status</th></tr></thead><tbody><?php if(!$rows):?><tr><td colspan="8">Belum ada nota.</td></tr><?php endif;foreach($rows as $r):?><tr><td><a href="<?php echo esc_url(self::mobile_url(['case_id'=>$r->case_id]));?>#egms-kasir"><?php echo esc_html($r->invoice_number);?></a></td><td><?php echo esc_html($r->case_code);?></td><td><?php echo esc_html($r->workshop_name?:$r->customer_name);?></td><td><?php echo esc_html(trim($r->plate_number.' · '.$r->brand.' '.$r->model,' ·'));?></td><td><?php echo esc_html(self::money($r->grand_total));?></td><td><?php echo esc_html(self::money($r->paid_total));?></td><td><?php echo esc_html(self::money($r->balance_due));?></td><td><?php echo esc_html(self::status_label($r->payment_status));?></td></tr><?php endforeach;?></tbody></table></div><?php
    }
}
