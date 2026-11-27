<?php
if (!defined('ABSPATH')) exit;

class EGMS_Purchasing {
    private static $payment_methods = [
        'cash' => 'Tunai',
        'transfer_bca' => 'Transfer BCA',
        'transfer_mandiri' => 'Transfer Mandiri',
        'qris' => 'QRIS',
        'other' => 'Lainnya',
    ];

    public static function init(){
        add_action('admin_menu',[__CLASS__,'menu']);
        add_action('admin_post_egms_supplier_save',[__CLASS__,'save_supplier']);
        add_action('admin_post_egms_purchase_create',[__CLASS__,'create_purchase']);
        add_action('admin_post_egms_purchase_add_payment',[__CLASS__,'add_payment']);
        add_action('admin_post_egms_purchase_void_payment',[__CLASS__,'void_payment']);
        add_action('admin_post_egms_purchase_save_dates',[__CLASS__,'save_purchase_dates']);
        add_action('admin_post_egms_purchase_item_save',[__CLASS__,'save_item']);
        add_action('admin_post_egms_purchase_item_delete',[__CLASS__,'delete_item']);
    }

    public static function activate(){
        global $wpdb;
        $charset=$wpdb->get_charset_collate();
        $t=self::tables();
        require_once ABSPATH.'wp-admin/includes/upgrade.php';
        dbDelta("CREATE TABLE {$t['suppliers']} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            supplier_code VARCHAR(40) NOT NULL,
            name VARCHAR(180) NOT NULL,
            contact_name VARCHAR(150) NULL,
            whatsapp VARCHAR(50) NULL,
            phone VARCHAR(50) NULL,
            email VARCHAR(150) NULL,
            address TEXT NULL,
            payment_terms_days INT NOT NULL DEFAULT 0,
            notes TEXT NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY(id),
            UNIQUE KEY supplier_code(supplier_code),
            KEY name(name),
            KEY is_active(is_active)
        ) $charset;");
        dbDelta("CREATE TABLE {$t['purchases']} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            purchase_number VARCHAR(50) NOT NULL,
            supplier_id BIGINT UNSIGNED NOT NULL,
            supplier_invoice_no VARCHAR(100) NULL,
            purchase_date DATE NOT NULL,
            received_date DATE NULL,
            due_date DATE NULL,
            payment_type VARCHAR(20) NOT NULL DEFAULT 'cash',
            purchase_status VARCHAR(20) NOT NULL DEFAULT 'received',
            payment_status VARCHAR(20) NOT NULL DEFAULT 'unpaid',
            subtotal DECIMAL(18,2) NOT NULL DEFAULT 0,
            discount DECIMAL(18,2) NOT NULL DEFAULT 0,
            shipping_cost DECIMAL(18,2) NOT NULL DEFAULT 0,
            grand_total DECIMAL(18,2) NOT NULL DEFAULT 0,
            paid_total DECIMAL(18,2) NOT NULL DEFAULT 0,
            paid_off_date DATE NULL,
            balance_due DECIMAL(18,2) NOT NULL DEFAULT 0,
            notes TEXT NULL,
            created_by VARCHAR(100) NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY(id),
            UNIQUE KEY purchase_number(purchase_number),
            KEY supplier_id(supplier_id),
            KEY purchase_date(purchase_date),
            KEY payment_status(payment_status),
            KEY due_date(due_date)
        ) $charset;");
        dbDelta("CREATE TABLE {$t['purchase_items']} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            purchase_id BIGINT UNSIGNED NOT NULL,
            part_id BIGINT UNSIGNED NOT NULL,
            description VARCHAR(220) NOT NULL,
            qty DECIMAL(12,2) NOT NULL DEFAULT 0,
            unit_cost DECIMAL(18,2) NOT NULL DEFAULT 0,
            total DECIMAL(18,2) NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY(id),
            KEY purchase_id(purchase_id),
            KEY part_id(part_id)
        ) $charset;");
        dbDelta("CREATE TABLE {$t['purchase_payments']} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            purchase_id BIGINT UNSIGNED NOT NULL,
            amount DECIMAL(18,2) NOT NULL DEFAULT 0,
            payment_method VARCHAR(30) NOT NULL DEFAULT 'cash',
            reference VARCHAR(150) NULL,
            note TEXT NULL,
            paid_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            actor VARCHAR(100) NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            voided_at DATETIME NULL,
            voided_by BIGINT UNSIGNED NULL,
            void_reason TEXT NULL,
            PRIMARY KEY(id),
            KEY purchase_id(purchase_id),
            KEY paid_at(paid_at),
            KEY payment_method(payment_method)
        ) $charset;");
    }

    /** Pembatalan pembayaran hanya memakai tanda void, tidak menghapus bukti historis. */
    public static function ensure_payment_void_columns(){
        global $wpdb;
        if(get_option('egms_purchase_payment_void_schema','')==='1') return true;
        $table=self::tables()['purchase_payments'];
        if($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($table)))!==$table) return false;
        foreach(['voided_at'=>'DATETIME NULL','voided_by'=>'BIGINT UNSIGNED NULL','void_reason'=>'TEXT NULL'] as $field=>$definition){
            $found=$wpdb->get_var($wpdb->prepare("SHOW COLUMNS FROM {$table} LIKE %s",$field));
            if($found!==$field && $wpdb->query("ALTER TABLE {$table} ADD COLUMN {$field} {$definition}")===false){
                update_option('egms_purchase_payment_void_error',$wpdb->last_error);
                return false;
            }
        }
        update_option('egms_purchase_payment_void_schema','1');
        delete_option('egms_purchase_payment_void_error');
        return true;
    }

    /**
     * Migration tersendiri agar upgrade UI tidak memicu ulang migrasi global EGMS.
     * Kolom tanggal nullable: pembelian lama tidak diberi tanggal penerimaan palsu.
     */
    public static function ensure_date_columns(){
        global $wpdb;
        if(get_option('egms_purchase_dates_schema','')==='1') return true;
        $table=self::tables()['purchases'];
        $exists=$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($table)));
        if($exists!==$table){
            update_option('egms_purchase_dates_schema_error','Tabel pembelian EGMS tidak ditemukan.');
            return false;
        }
        foreach(['received_date'=>'purchase_date','paid_off_date'=>'paid_total'] as $field=>$after){
            $column=$wpdb->get_var($wpdb->prepare("SHOW COLUMNS FROM {$table} LIKE %s",$field));
            if($column!==$field){
                $ok=$wpdb->query("ALTER TABLE {$table} ADD COLUMN {$field} DATE NULL AFTER {$after}");
                if($ok===false){
                    update_option('egms_purchase_dates_schema_error','Gagal menambah kolom '.$field.': '.$wpdb->last_error);
                    return false;
                }
            }
        }
        update_option('egms_purchase_dates_schema','1');
        delete_option('egms_purchase_dates_schema_error');
        return true;
    }

    /** Strict ISO date validation prevents silently storing impossible dates. */
    private static function posted_date($key,$required=false){
        $value=isset($_POST[$key])?sanitize_text_field(wp_unslash($_POST[$key])):'';
        if($value===''){
            if($required) wp_die('Tanggal wajib diisi: '.esc_html($key));
            return null;
        }
        if(!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/',$value,$m) ||
            !checkdate((int)$m[2],(int)$m[3],(int)$m[1])){
            wp_die('Format tanggal tidak valid pada '.esc_html($key).'. Gunakan tanggal kalender yang benar.');
        }
        if($value>wp_date('Y-m-d')) wp_die('Tanggal faktual tidak boleh lebih dari hari ini: '.esc_html($key));
        return $value;
    }

    private static function format_optional_date($date){
        return $date?mysql2date('d/m/Y',$date):'Belum diisi';
    }

    public static function tables(){
        global $wpdb;
        return [
            'suppliers'=>$wpdb->prefix.'egms_suppliers',
            'purchases'=>$wpdb->prefix.'egms_purchases',
            'purchase_items'=>$wpdb->prefix.'egms_purchase_items',
            'purchase_payments'=>$wpdb->prefix.'egms_purchase_payments',
            'parts'=>$wpdb->prefix.'egms_parts',
            'movements'=>$wpdb->prefix.'egms_stock_movements',
            'item_audit'=>$wpdb->prefix.'egms_purchase_item_audit',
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

    private static function payment_label($method){
        return self::$payment_methods[$method]??ucwords(str_replace('_',' ',$method));
    }

    private static function status_label($status){
        return ['unpaid'=>'Belum Bayar','partial'=>'Bayar Sebagian','paid'=>'Lunas'][$status]??ucwords(str_replace('_',' ',$status));
    }

    private static function next_supplier_code(){
        global $wpdb;$t=self::tables();
        $next=(int)$wpdb->get_var("SELECT COALESCE(MAX(id),0)+1 FROM {$t['suppliers']}");
        do{
            $code='SUP-'.str_pad((string)$next,4,'0',STR_PAD_LEFT);
            $exists=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$t['suppliers']} WHERE supplier_code=%s",$code));
            $next++;
        }while($exists);
        return $code;
    }

    private static function next_purchase_number(){
        global $wpdb;$t=self::tables();
        $next=(int)$wpdb->get_var("SELECT COALESCE(MAX(id),0)+1 FROM {$t['purchases']}");
        $prefix='PUR-'.wp_date('Ym').'-';
        do{
            $number=$prefix.str_pad((string)$next,4,'0',STR_PAD_LEFT);
            $exists=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$t['purchases']} WHERE purchase_number=%s",$number));
            $next++;
        }while($exists);
        return $number;
    }

    private static function redirect($url,$message){
        // Fresh KPI totals after cashier and supplier/purchase edits.
        if(class_exists('EGMS_Owner'))EGMS_Owner::clear_cache();
        wp_safe_redirect(add_query_arg('egms_msg',$message,$url));
        exit;
    }

    private static function supplier($id){
        global $wpdb;$t=self::tables();
        return $wpdb->get_row($wpdb->prepare("SELECT * FROM {$t['suppliers']} WHERE id=%d",absint($id)));
    }

    private static function suppliers($q=''){
        global $wpdb;$t=self::tables();
        $where='is_active=1';$args=[];
        $q=trim((string)$q);
        if($q!==''){
            $like='%'.$wpdb->esc_like($q).'%';
            $where.=' AND (supplier_code LIKE %s OR name LIKE %s OR contact_name LIKE %s OR whatsapp LIKE %s OR phone LIKE %s OR email LIKE %s)';
            $args=array_fill(0,6,$like);
        }
        $sql="SELECT * FROM {$t['suppliers']} WHERE {$where} ORDER BY name ASC";
        return $args?$wpdb->get_results($wpdb->prepare($sql,$args)):$wpdb->get_results($sql);
    }

    private static function parts(){
        global $wpdb;$t=self::tables();
        return $wpdb->get_results("SELECT * FROM {$t['parts']} WHERE is_active=1 ORDER BY name ASC");
    }

    public static function summary_data($period='all'){
        global $wpdb;$t=self::tables();
        $period=(string)$period;
        $date_where=in_array($period,['30','90','365'],true)?' AND purchase_date >= DATE_SUB(CURDATE(), INTERVAL '.absint($period).' DAY)':'';
        $s=$wpdb->get_row("SELECT COUNT(*) purchase_count,COALESCE(SUM(grand_total),0) purchase_total,COALESCE(SUM(paid_total),0) paid_total,COALESCE(SUM(balance_due),0) debt_total FROM {$t['purchases']} WHERE purchase_status='received' {$date_where}");
        $s->supplier_count=(int)$wpdb->get_var("SELECT COUNT(*) FROM {$t['suppliers']} WHERE is_active=1");
        $s->overdue_count=(int)$wpdb->get_var("SELECT COUNT(*) FROM {$t['purchases']} WHERE purchase_status='received' AND payment_status<>'paid' AND due_date IS NOT NULL AND due_date<CURDATE()");
        return $s;
    }

    private static function purchase($id){
        global $wpdb;$t=self::tables();
        return $wpdb->get_row($wpdb->prepare("SELECT p.*,s.supplier_code,s.name supplier_name,s.contact_name,s.whatsapp,s.phone,s.email,s.address FROM {$t['purchases']} p LEFT JOIN {$t['suppliers']} s ON s.id=p.supplier_id WHERE p.id=%d",absint($id)));
    }

    private static function purchase_items($purchase_id){
        global $wpdb;$t=self::tables();
        return $wpdb->get_results($wpdb->prepare("SELECT i.*,p.part_code,p.name part_name,p.unit FROM {$t['purchase_items']} i LEFT JOIN {$t['parts']} p ON p.id=i.part_id WHERE i.purchase_id=%d ORDER BY i.id ASC",absint($purchase_id)));
    }

    private static function purchase_payments($purchase_id){
        global $wpdb;$t=self::tables();
        return $wpdb->get_results($wpdb->prepare("SELECT * FROM {$t['purchase_payments']} WHERE purchase_id=%d ORDER BY paid_at DESC,id DESC",absint($purchase_id)));
    }

    private static function purchases($status='all',$q=''){
        global $wpdb;$t=self::tables();
        $where="p.purchase_status='received'";$args=[];
        if(in_array($status,['unpaid','partial','paid','overdue'],true)){
            if($status==='overdue') $where.=" AND p.payment_status<>'paid' AND p.due_date IS NOT NULL AND p.due_date<CURDATE()";
            else{$where.=' AND p.payment_status=%s';$args[]=$status;}
        }
        $q=trim((string)$q);
        if($q!==''){
            $like='%'.$wpdb->esc_like($q).'%';
            $where.=' AND (p.purchase_number LIKE %s OR p.supplier_invoice_no LIKE %s OR s.name LIKE %s OR s.supplier_code LIKE %s OR EXISTS (SELECT 1 FROM '.$t['purchase_items'].' pi WHERE pi.purchase_id=p.id AND pi.description LIKE %s))';
            $args=array_merge($args,array_fill(0,5,$like));
        }
        $sql="SELECT p.*,s.name supplier_name,s.supplier_code FROM {$t['purchases']} p LEFT JOIN {$t['suppliers']} s ON s.id=p.supplier_id WHERE {$where} ORDER BY p.id DESC LIMIT 300";
        return $args?$wpdb->get_results($wpdb->prepare($sql,$args)):$wpdb->get_results($sql);
    }

    private static function recalculate_purchase($purchase_id){
        global $wpdb;$t=self::tables();
        $p=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$t['purchases']} WHERE id=%d",absint($purchase_id)));
        if(!$p) return false;
        $subtotal=(float)$wpdb->get_var($wpdb->prepare("SELECT COALESCE(SUM(total),0) FROM {$t['purchase_items']} WHERE purchase_id=%d",$purchase_id));
        $paid=(float)$wpdb->get_var($wpdb->prepare("SELECT COALESCE(SUM(amount),0) FROM {$t['purchase_payments']} WHERE purchase_id=%d AND voided_at IS NULL",$purchase_id));
        $discount=max(0,min((float)$p->discount,$subtotal+(float)$p->shipping_cost));
        $grand=max(0,$subtotal+(float)$p->shipping_cost-$discount);
        $balance=max(0,$grand-$paid);
        if($grand<=0.00001 || $paid<=0.00001) $status='unpaid';
        elseif($balance<=0.00001) $status='paid';
        else $status='partial';
        // Never call a partially paid supplier transaction 'lunas'.
        $paid_off_date=null;
        if($status==='paid'){
            $paid_off_date=$p->paid_off_date??null;
            if(!$paid_off_date){
                $paid_off_date=$wpdb->get_var($wpdb->prepare(
                    "SELECT DATE(paid_at) FROM {$t['purchase_payments']} WHERE purchase_id=%d AND voided_at IS NULL ORDER BY id DESC LIMIT 1",
                    $purchase_id
                ));
            }
        }
        return $wpdb->update($t['purchases'],[
            'subtotal'=>$subtotal,'grand_total'=>$grand,'paid_total'=>$paid,
            'balance_due'=>$balance,'payment_status'=>$status,'paid_off_date'=>$paid_off_date,
            'updated_at'=>current_time('mysql')
        ],['id'=>$purchase_id]);
    }

    public static function save_supplier(){
        if(!self::can_manage()) wp_die('Akses admin/owner diperlukan.');
        check_admin_referer('egms_supplier_save');
        global $wpdb;$t=self::tables();
        $id=absint($_POST['supplier_id']??0);
        $name=sanitize_text_field(wp_unslash($_POST['name']??''));
        if($name==='') wp_die('Nama supplier wajib diisi.');
        $code=strtoupper(sanitize_text_field(wp_unslash($_POST['supplier_code']??'')));
        if($code==='') $code=self::next_supplier_code();
        $data=[
            'supplier_code'=>$code,
            'name'=>$name,
            'contact_name'=>sanitize_text_field(wp_unslash($_POST['contact_name']??'')),
            'whatsapp'=>sanitize_text_field(wp_unslash($_POST['whatsapp']??'')),
            'phone'=>sanitize_text_field(wp_unslash($_POST['phone']??'')),
            'email'=>sanitize_email(wp_unslash($_POST['email']??'')),
            'address'=>sanitize_textarea_field(wp_unslash($_POST['address']??'')),
            'payment_terms_days'=>max(0,absint($_POST['payment_terms_days']??0)),
            'notes'=>sanitize_textarea_field(wp_unslash($_POST['notes']??'')),
            'updated_at'=>current_time('mysql'),
        ];
        if($id){
            if(!self::supplier($id)) wp_die('Supplier tidak ditemukan.');
            $ok=$wpdb->update($t['suppliers'],$data,['id'=>$id]);
            if($ok===false) wp_die('Gagal memperbarui supplier: '.esc_html($wpdb->last_error));
            $message='Data supplier berhasil diperbarui.';
        }else{
            $data['created_at']=current_time('mysql');
            $ok=$wpdb->insert($t['suppliers'],$data);
            if(!$ok) wp_die('Gagal menambah supplier: '.esc_html($wpdb->last_error));
            $message='Supplier baru berhasil ditambahkan.';
        }
        self::redirect(self::mobile_url(['screen'=>'suppliers']),$message);
    }

    public static function create_purchase(){
        if(!self::can_manage()) wp_die('Akses admin/owner diperlukan.');
        check_admin_referer('egms_purchase_create');
        if(!self::ensure_date_columns()) wp_die('Migrasi kolom tanggal pembelian belum berhasil. Hubungi administrator.');
        global $wpdb;$t=self::tables();
        $supplier_id=absint($_POST['supplier_id']??0);
        $supplier=self::supplier($supplier_id);
        if(!$supplier || !(int)$supplier->is_active) wp_die('Supplier tidak valid.');
        $purchase_date=sanitize_text_field(wp_unslash($_POST['purchase_date']??''));
        if(!$purchase_date || !preg_match('/^\d{4}-\d{2}-\d{2}$/',$purchase_date)) $purchase_date=wp_date('Y-m-d');
        $received_date=self::posted_date('received_date');
        $initial_payment_date=self::posted_date('initial_payment_date')?:wp_date('Y-m-d');
        $payment_type=sanitize_key($_POST['payment_type']??'cash');
        if(!in_array($payment_type,['cash','credit'],true)) $payment_type='cash';
        $due_date=sanitize_text_field(wp_unslash($_POST['due_date']??''));
        if($due_date && !preg_match('/^\d{4}-\d{2}-\d{2}$/',$due_date)) $due_date='';
        if(!$due_date){
            if($payment_type==='credit' && (int)$supplier->payment_terms_days>0){
                $due_date=wp_date('Y-m-d',strtotime($purchase_date.' +'.(int)$supplier->payment_terms_days.' days'));
            }elseif($payment_type==='cash') $due_date=$purchase_date;
        }
        $part_ids=array_map('absint',(array)($_POST['part_id']??[]));
        $qtys=(array)($_POST['qty']??[]);
        $costs=(array)($_POST['unit_cost']??[]);
        $lines=[];
        foreach($part_ids as $idx=>$part_id){
            $qty=max(0,(float)($qtys[$idx]??0));
            $cost=max(0,(float)($costs[$idx]??0));
            if($part_id && $qty>0) $lines[]=['part_id'=>$part_id,'qty'=>$qty,'cost'=>$cost];
        }
        if(!$lines) wp_die('Tambahkan minimal satu sparepart dengan jumlah lebih dari nol.');
        $discount=max(0,(float)($_POST['discount']??0));
        $shipping=max(0,(float)($_POST['shipping_cost']??0));
        $initial_payment=max(0,(float)($_POST['initial_payment']??0));
        $payment_method=sanitize_key($_POST['payment_method']??'cash');
        if(!isset(self::$payment_methods[$payment_method])) $payment_method='other';
        $purchase_number='PUR-TMP-'.bin2hex(random_bytes(10));
        $wpdb->query('START TRANSACTION');
        $ok=$wpdb->insert($t['purchases'],[
            'purchase_number'=>$purchase_number,
            'supplier_id'=>$supplier_id,
            'supplier_invoice_no'=>sanitize_text_field(wp_unslash($_POST['supplier_invoice_no']??'')),
            'purchase_date'=>$purchase_date,
            'received_date'=>$received_date,
            'due_date'=>$due_date?:null,
            'payment_type'=>$payment_type,
            'purchase_status'=>'received',
            'payment_status'=>'unpaid',
            'discount'=>$discount,
            'shipping_cost'=>$shipping,
            'notes'=>sanitize_textarea_field(wp_unslash($_POST['notes']??'')),
            'created_by'=>wp_get_current_user()->display_name,
            'created_at'=>current_time('mysql'),
            'updated_at'=>current_time('mysql'),
        ]);
        if(!$ok){$error=$wpdb->last_error;$wpdb->query('ROLLBACK');wp_die('Gagal membuat pembelian: '.esc_html($error));}
        $purchase_id=(int)$wpdb->insert_id;
        $purchase_number='PUR-'.wp_date('Ym').'-'.str_pad((string)$purchase_id,4,'0',STR_PAD_LEFT);
        $updated=$wpdb->update($t['purchases'],['purchase_number'=>$purchase_number],['id'=>$purchase_id]);
        if($updated!==1){$wpdb->query('ROLLBACK');wp_die('Gagal menetapkan nomor pembelian unik: '.esc_html($wpdb->last_error));}
        $subtotal=0;
        foreach($lines as $line){
            $part=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$t['parts']} WHERE id=%d AND is_active=1 FOR UPDATE",$line['part_id']));
            if(!$part){$wpdb->query('ROLLBACK');wp_die('Salah satu sparepart tidak ditemukan atau tidak aktif.');}
            $before=(float)$part->current_stock;
            $after=$before+$line['qty'];
            $old_cost=(float)$part->purchase_price;
            $new_average=$after>0 ? (($before*$old_cost)+($line['qty']*$line['cost']))/$after : $line['cost'];
            $line_total=$line['qty']*$line['cost'];
            $subtotal+=$line_total;
            $ok=$wpdb->insert($t['purchase_items'],[
                'purchase_id'=>$purchase_id,'part_id'=>$part->id,
                'description'=>$part->part_code.' - '.$part->name,
                'qty'=>$line['qty'],'unit_cost'=>$line['cost'],'total'=>$line_total,
                'created_at'=>current_time('mysql')
            ]);
            if(!$ok){$error=$wpdb->last_error;$wpdb->query('ROLLBACK');wp_die('Gagal menyimpan item pembelian: '.esc_html($error));}
            $ok=$wpdb->update($t['parts'],[
                'current_stock'=>$after,'purchase_price'=>$new_average,'updated_at'=>current_time('mysql')
            ],['id'=>$part->id]);
            if($ok===false){$error=$wpdb->last_error;$wpdb->query('ROLLBACK');wp_die('Gagal memperbarui stok: '.esc_html($error));}
            $ok=$wpdb->insert($t['movements'],[
                'part_id'=>$part->id,'case_id'=>null,'movement_type'=>'in','qty'=>$line['qty'],
                'stock_before'=>$before,'stock_after'=>$after,'unit_cost'=>$line['cost'],
                'unit_price'=>(float)$part->selling_price,'reference'=>$purchase_number,
                'note'=>'Pembelian dari '.$supplier->name.(!empty($_POST['supplier_invoice_no'])?' · Nota '.sanitize_text_field(wp_unslash($_POST['supplier_invoice_no'])):''),
                'actor'=>wp_get_current_user()->display_name,'created_at'=>current_time('mysql')
            ]);
            if(!$ok){$error=$wpdb->last_error;$wpdb->query('ROLLBACK');wp_die('Gagal menyimpan riwayat stok: '.esc_html($error));}
        }
        $grand=max(0,$subtotal+$shipping-min($discount,$subtotal+$shipping));
        if($initial_payment>$grand) $initial_payment=$grand;
        $ok=$wpdb->update($t['purchases'],[
            'subtotal'=>$subtotal,'grand_total'=>$grand,'balance_due'=>$grand,'updated_at'=>current_time('mysql')
        ],['id'=>$purchase_id]);
        if($ok===false){$error=$wpdb->last_error;$wpdb->query('ROLLBACK');wp_die('Gagal menghitung total pembelian: '.esc_html($error));}
        if($initial_payment>0){
            $ok=$wpdb->insert($t['purchase_payments'],[
                'purchase_id'=>$purchase_id,'amount'=>$initial_payment,'payment_method'=>$payment_method,
                'reference'=>sanitize_text_field(wp_unslash($_POST['payment_reference']??'')),
                'note'=>'Pembayaran saat pembelian dibuat','paid_at'=>$initial_payment_date.' 00:00:00',
                'actor'=>wp_get_current_user()->display_name,'created_at'=>current_time('mysql')
            ]);
            if(!$ok){$error=$wpdb->last_error;$wpdb->query('ROLLBACK');wp_die('Gagal mencatat pembayaran awal: '.esc_html($error));}
        }
        self::recalculate_purchase($purchase_id);
        if($wpdb->last_error){$error=$wpdb->last_error;$wpdb->query('ROLLBACK');wp_die('Gagal menyelesaikan pembelian: '.esc_html($error));}
        $wpdb->query('COMMIT');
        self::redirect(self::mobile_url(['screen'=>'purchase-detail','purchase_id'=>$purchase_id]),'Pembelian berhasil disimpan dan stok otomatis bertambah.');
    }

    public static function add_payment(){
        if(!self::can_manage()) wp_die('Akses admin/owner diperlukan.');
        $purchase_id=absint($_POST['purchase_id']??0);
        check_admin_referer('egms_purchase_add_payment_'.$purchase_id);
        global $wpdb;$t=self::tables();
        if(!self::ensure_payment_void_columns()) wp_die('Migrasi pembatalan pembayaran belum berhasil.');
        $amount=max(0,(float)($_POST['amount']??0));
        if($amount<=0) wp_die('Jumlah pembayaran harus lebih dari nol.');
        $paid_date=self::posted_date('payment_date',true);
        $method=sanitize_key($_POST['payment_method']??'cash');
        if(!isset(self::$payment_methods[$method])) $method='other';
        $wpdb->query('START TRANSACTION');
        $purchase=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$t['purchases']} WHERE id=%d FOR UPDATE",$purchase_id));
        if(!$purchase){$wpdb->query('ROLLBACK');wp_die('Pembelian tidak ditemukan.');}
        if($amount>(float)$purchase->balance_due+0.00001){$wpdb->query('ROLLBACK');wp_die('Pembayaran melebihi sisa utang supplier.');}
        $ok=$wpdb->insert($t['purchase_payments'],[
            'purchase_id'=>$purchase_id,'amount'=>$amount,'payment_method'=>$method,
            'reference'=>sanitize_text_field(wp_unslash($_POST['reference']??'')),
            'note'=>sanitize_textarea_field(wp_unslash($_POST['note']??'')),
            'paid_at'=>$paid_date.' 00:00:00','actor'=>wp_get_current_user()->display_name,
            'created_at'=>current_time('mysql')
        ]);
        if(!$ok || self::recalculate_purchase($purchase_id)===false){$error=$wpdb->last_error;$wpdb->query('ROLLBACK');wp_die('Gagal mencatat pembayaran: '.esc_html($error));}
        if($wpdb->query('COMMIT')===false) wp_die('Commit pembayaran gagal: '.esc_html($wpdb->last_error));
        self::redirect(self::mobile_url(['screen'=>'purchase-detail','purchase_id'=>$purchase_id]),'Pembayaran supplier berhasil dicatat.');
    }


    /** Void per pembayaran, bukan mengubah status lunas secara manual. */
    public static function void_payment(){
        if(!self::can_manage()) wp_die('Akses admin/owner diperlukan.');
        $purchase_id=absint($_POST['purchase_id']??0);
        $payment_id=absint($_POST['payment_id']??0);
        check_admin_referer('egms_purchase_void_payment_'.$purchase_id.'_'.$payment_id);
        $reason=trim(sanitize_textarea_field(wp_unslash($_POST['void_reason']??'')));
        if(strlen($reason)<8 || strlen($reason)>1000) wp_die('Alasan pembatalan wajib 8 sampai 500 karakter.');
        if(!self::ensure_payment_void_columns()) wp_die('Kolom audit pembatalan pembayaran belum tersedia.');
        global $wpdb; $t=self::tables();
        if($wpdb->query('START TRANSACTION')===false) wp_die('Gagal mulai transaksi database.');
        try{
            $purchase=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$t['purchases']} WHERE id=%d FOR UPDATE",$purchase_id));
            if(!$purchase) throw new Exception('Transaksi pembelian tidak ditemukan.');
            $payment=$wpdb->get_row($wpdb->prepare(
                "SELECT * FROM {$t['purchase_payments']} WHERE id=%d AND purchase_id=%d FOR UPDATE",$payment_id,$purchase_id));
            if(!$payment) throw new Exception('Pembayaran tidak ditemukan untuk transaksi ini.');
            if($payment->voided_at!==null) throw new Exception('Pembayaran ini sudah dibatalkan sebelumnya.');
            $ok=$wpdb->update($t['purchase_payments'],[
                'voided_at'=>current_time('mysql'),'voided_by'=>get_current_user_id(),
                'void_reason'=>$reason
            ],['id'=>$payment_id,'purchase_id'=>$purchase_id,'voided_at'=>null],['%s','%d','%s'],['%d','%d','%s']);
            if($ok!==1) throw new Exception('Gagal menandai pembatalan pembayaran.');
            if(self::recalculate_purchase($purchase_id)===false) throw new Exception('Gagal menghitung ulang utang supplier.');
            if($wpdb->query('COMMIT')===false) throw new Exception('Gagal menyelesaikan transaksi database.');
        }catch(Exception $e){
            $wpdb->query('ROLLBACK');
            wp_die(esc_html($e->getMessage()));
        }
        self::redirect(self::mobile_url(['screen'=>'purchase-detail','purchase_id'=>$purchase_id]),
            'Catatan pembayaran dibatalkan; status dan sisa utang supplier telah dihitung ulang.');
    }

    /** Tanggal faktual dapat dikoreksi admin tanpa mengubah stok dan nominal. */
    public static function save_purchase_dates(){
        if(!self::can_manage()) wp_die('Akses admin/owner diperlukan.');
        $id=absint($_POST['purchase_id']??0);
        check_admin_referer('egms_purchase_save_dates_'.$id);
        if(!self::ensure_date_columns()) wp_die('Migrasi kolom tanggal belum berhasil.');
        $p=self::purchase($id);
        if(!$p) wp_die('Transaksi pembelian tidak ditemukan.');
        $received=self::posted_date('received_date');
        $paid_off=self::posted_date('paid_off_date');
        if($p->payment_status!=='paid' && $paid_off!==null){
            wp_die('Tanggal lunas hanya boleh diisi ketika pembayaran supplier benar-benar sudah lunas.');
        }
        if($p->payment_status!=='paid') $paid_off=null;
        global $wpdb;
        $t=self::tables();
        $updated=$wpdb->update($t['purchases'],[
            'received_date'=>$received,
            'paid_off_date'=>$paid_off,
            'updated_at'=>current_time('mysql')
        ],['id'=>$id]);
        if($updated===false) wp_die('Gagal menyimpan tanggal: '.esc_html($wpdb->last_error));
        self::redirect(self::mobile_url(['screen'=>'purchase-detail','purchase_id'=>$id]),'Tanggal penerimaan dan pelunasan pembelian berhasil disimpan.');
    }

    /** Auxiliary audit table, installed lazily for upgraded plugins without touching PKB schema. */
    private static function ensure_item_audit(){
        global $wpdb; $t=self::tables(); $table=$t['item_audit'];
        $exists=$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($table)));
        if($exists===$table)return true;
        require_once ABSPATH.'wp-admin/includes/upgrade.php';
        $charset=$wpdb->get_charset_collate();
        dbDelta("CREATE TABLE {$table} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            purchase_id BIGINT UNSIGNED NOT NULL,
            item_id BIGINT UNSIGNED NULL,
            action_type VARCHAR(15) NOT NULL,
            before_state TEXT NULL,
            after_state TEXT NULL,
            actor_id BIGINT UNSIGNED NOT NULL,
            actor_name VARCHAR(100) NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            KEY purchase_id (purchase_id),
            KEY item_id (item_id)
        ) $charset;");
        return $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($table)))===$table;
    }

    private static function item_edit_url($purchase_id){
        return self::mobile_url(['screen'=>'purchase-detail','purchase_id'=>absint($purchase_id)]);
    }

    /** Single transactional item operation; compensating stock movements preserve history. */
    private static function mutate_item($action){
        if(!self::can_manage())wp_die('Akses Owner/Admin diperlukan.');
        $purchase_id=absint($_POST['purchase_id']??0);
        $item_id=absint($_POST['item_id']??0);
        check_admin_referer('egms_purchase_item_'.$action.'_'.$purchase_id.'_'.$item_id);
        if(!$purchase_id || !in_array($action,['add','edit','delete'],true))wp_die('Permintaan tidak valid.');
        if(!self::ensure_item_audit())wp_die('Tabel audit pembelian belum tersedia; tidak ada data yang diubah.');
        global $wpdb;$t=self::tables();
        $qty=($action==='delete')?0:(float)($_POST['qty']??0);
        $cost=($action==='delete')?0:(float)($_POST['unit_cost']??0);
        if($action!=='delete'&&(!is_finite($qty)||$qty<=0||$qty>1000000||!is_finite($cost)||$cost<0||$cost>10000000000))wp_die('Jumlah/harga tidak valid.');
        $wpdb->query('START TRANSACTION');
        try{
            $purchase=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$t['purchases']} WHERE id=%d AND purchase_status='received' FOR UPDATE",$purchase_id));
            if(!$purchase)throw new Exception('Pembelian tidak ditemukan.');
            $item=null;
            if($action!=='add'){
                $item=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$t['purchase_items']} WHERE id=%d AND purchase_id=%d FOR UPDATE",$item_id,$purchase_id));
                if(!$item)throw new Exception('Item pembelian tidak ditemukan.');
            }
            $old_part=$item?(int)$item->part_id:0;
            $part_id=$action==='delete'?0:absint($_POST['part_id']??0);
            if($action!=='delete'&&!$part_id)throw new Exception('Pilih sparepart.');
            // Lock both parts by ascending IDs to reduce cross-edit deadlocks.
            $locked=[];
            $ids=array_unique(array_filter([$old_part,$part_id]));sort($ids,SORT_NUMERIC);
            foreach($ids as $id){
                $part=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$t['parts']} WHERE id=%d FOR UPDATE",$id));
                if(!$part || ($id===$part_id && !(int)$part->is_active))throw new Exception('Sparepart tidak tersedia/aktif.');
                $locked[$id]=$part;
            }
            $old_qty=$item?(float)$item->qty:0;
            $old_cost=$item?(float)$item->unit_cost:0;
            $delta=[];
            if($old_part)$delta[$old_part]=-$old_qty;
            if($part_id)$delta[$part_id]=($delta[$part_id]??0)+$qty;
            $changes=[];
            foreach($delta as $id=>$diff){
                if(abs($diff)<0.00001)continue;
                $part=$locked[$id];$before=(float)$part->current_stock;$after=$before+$diff;
                if($after < -0.00001)throw new Exception('Stok '.($part->name??$id).' sudah dipakai; koreksi menyebabkan stok negatif.');
                $data=['current_stock'=>max(0,$after),'updated_at'=>current_time('mysql')];
                if($diff>0){
                    $unit_cost=($id===$part_id)?$cost:$old_cost;
                    $data['purchase_price']=$after>0?($before*(float)$part->purchase_price+$diff*$unit_cost)/$after:$unit_cost;
                }
                if($wpdb->update($t['parts'],$data,['id'=>$id])===false)throw new Exception('Gagal memperbarui stok.');
                $ok=$wpdb->insert($t['movements'],[
                    'part_id'=>$id,'case_id'=>null,'movement_type'=>$diff>0?'in':'out',
                    'qty'=>abs($diff),'stock_before'=>$before,'stock_after'=>max(0,$after),
                    'unit_cost'=>($id===$part_id)?$cost:$old_cost,
                    'unit_price'=>(float)$part->selling_price,'reference'=>$purchase->purchase_number,
                    'note'=>'KOREKSI PEMBELIAN '.$action.' · item '.($item_id?:'baru').' · pembelian '.$purchase->purchase_number,
                    'actor'=>wp_get_current_user()->display_name,'created_at'=>current_time('mysql')
                ]);
                if(!$ok)throw new Exception('Gagal mencatat mutasi stok.');
                $changes[]=$id.':'.$before.'>'.$after;
            }
            $before_state=$item?wp_json_encode(['part_id'=>(int)$item->part_id,'qty'=>$old_qty,'unit_cost'=>$old_cost,'total'=>(float)$item->total]):null;
            if($action==='delete'){
                if(!$wpdb->delete($t['purchase_items'],['id'=>$item_id,'purchase_id'=>$purchase_id]))throw new Exception('Gagal menghapus item.');
                $after_state=null;
            }else{
                $part=$locked[$part_id];
                $data=['part_id'=>$part_id,'description'=>$part->part_code.' - '.$part->name,'qty'=>$qty,'unit_cost'=>$cost,'total'=>round($qty*$cost,2)];
                if($action==='add'){
                    $data['purchase_id']=$purchase_id;$data['created_at']=current_time('mysql');
                    if(!$wpdb->insert($t['purchase_items'],$data))throw new Exception('Gagal menambah item.');
                    $item_id=(int)$wpdb->insert_id;
                }elseif($wpdb->update($t['purchase_items'],$data,['id'=>$item_id,'purchase_id'=>$purchase_id])===false)throw new Exception('Gagal menyimpan perubahan item.');
                $after_state=$data;
            }
            $subtotal=(float)$wpdb->get_var($wpdb->prepare("SELECT COALESCE(SUM(total),0) FROM {$t['purchase_items']} WHERE purchase_id=%d",$purchase_id));
            $item_count=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$t['purchase_items']} WHERE purchase_id=%d",$purchase_id));
            if($item_count<1)throw new Exception('Pembelian harus memiliki minimal satu item; tidak boleh menghapus item terakhir.');
            $grand=max(0,$subtotal+(float)$purchase->shipping_cost-min((float)$purchase->discount,$subtotal+(float)$purchase->shipping_cost));
            $paid=(float)$wpdb->get_var($wpdb->prepare("SELECT COALESCE(SUM(amount),0) FROM {$t['purchase_payments']} WHERE purchase_id=%d AND voided_at IS NULL",$purchase_id));
            if($grand+0.00001<$paid)throw new Exception('Total baru lebih kecil daripada pembayaran supplier yang sudah dicatat. Koreksi pembayaran terlebih dahulu sebelum mengubah item.');
            if(self::recalculate_purchase($purchase_id)===false)throw new Exception('Gagal menghitung ulang tagihan supplier.');
            if(!$wpdb->insert($t['item_audit'],[
                'purchase_id'=>$purchase_id,'item_id'=>$item_id,'action_type'=>$action,
                'before_state'=>$before_state,'after_state'=>wp_json_encode(['item'=>$after_state,'stock_changes'=>$changes]),
                'actor_id'=>get_current_user_id(),'actor_name'=>wp_get_current_user()->display_name,'created_at'=>current_time('mysql')
            ]))throw new Exception('Gagal mencatat audit perubahan.');
            if($wpdb->query('COMMIT')===false)throw new Exception('Gagal menyelesaikan transaksi.');
        }catch(Throwable $e){$wpdb->query('ROLLBACK');wp_die('Koreksi pembelian dibatalkan: '.esc_html($e->getMessage()));}
        self::redirect(self::item_edit_url($purchase_id),'Sparepart pembelian berhasil '.($action==='delete'?'dihapus':($action==='add'?'ditambahkan':'diperbarui')).'; stok dan utang sudah disesuaikan.');
    }
    public static function save_item(){self::mutate_item(absint($_POST['item_id']??0)?'edit':'add');}
    public static function delete_item(){self::mutate_item('delete');}

    public static function menu(){
        add_submenu_page('egms-dashboard','Supplier & Pembelian','Supplier & Pembelian','egms_admin_access','egms-purchasing',[__CLASS__,'admin_page']);
    }

    public static function mobile($screen='purchases'){
        if(!self::can_manage()){
            echo '<main class="egmsm-main"><section class="egmsm-card"><h2>Akses supplier dan pembelian hanya untuk Owner/Admin.</h2></section></main>';
            return;
        }
        switch($screen){
            case 'suppliers': self::mobile_suppliers(); break;
            case 'supplier-new': self::mobile_supplier_form(0); break;
            case 'supplier-edit': self::mobile_supplier_form(absint($_GET['supplier_id']??0)); break;
            case 'purchase-new': self::mobile_purchase_form(); break;
            case 'purchase-detail': self::mobile_purchase_detail(absint($_GET['purchase_id']??0)); break;
            default: self::mobile_purchases();
        }
    }

    private static function mobile_nav($active='purchases'){
        ?>
        <nav class="egmsm-role-nav egmsm-stock-nav">
            <?php if(current_user_can('egms_owner_access')):?><a href="<?php echo esc_url(self::mobile_url(['screen'=>'owner']));?>">Owner Dashboard</a><?php endif;?>
            <a href="<?php echo esc_url(self::mobile_url(['screen'=>'jobs']));?>">PKB</a>
            <a href="<?php echo esc_url(self::mobile_url(['screen'=>'returns']));?>">Garansi &amp; Kembali</a>
            <a href="<?php echo esc_url(self::mobile_url(['screen'=>'inventory']));?>">Stok</a>
            <a class="<?php echo $active==='suppliers'?'active':'';?>" href="<?php echo esc_url(self::mobile_url(['screen'=>'suppliers']));?>">Supplier</a>
            <a class="<?php echo $active==='purchases'?'active':'';?>" href="<?php echo esc_url(self::mobile_url(['screen'=>'purchases']));?>">Pembelian</a>
            <a href="<?php echo esc_url(self::mobile_url(['screen'=>'cashier']));?>">Kasir</a>
        </nav><?php
    }

    private static function notice(){
        if(!empty($_GET['egms_msg'])) echo '<div class="egmsm-notice egmsm-notice-success">'.esc_html(wp_unslash($_GET['egms_msg'])).'</div>';
    }

    private static function mobile_suppliers(){
        $q=isset($_GET['q'])?sanitize_text_field(wp_unslash($_GET['q'])):'';
        $rows=self::suppliers($q);
        ?>
        <main class="egmsm-main egmsm-purchasing-main egmsm-resource-dashboard egmsm-supplier-dashboard">
            <?php self::mobile_nav('suppliers');self::notice();?>
            <section class="egmsm-stock-hero egmsm-resource-hero egmsm-resource-hero-supplier"><div><span>🏭 MASTER SUPPLIER</span><h1>Supplier Sparepart</h1><p>Simpan kontak, alamat, dan termin pembayaran supplier.</p></div><a class="egmsm-primary egmsm-link-button" href="<?php echo esc_url(self::mobile_url(['screen'=>'supplier-new']));?>">＋ Supplier Baru</a></section>
            <section class="egmsm-card egmsm-search-card egmsm-resource-tools"><form method="get" action="<?php echo esc_url(home_url('/egms-mobile/'));?>" class="egmsm-search-form"><input type="hidden" name="screen" value="suppliers"><input type="search" name="q" value="<?php echo esc_attr($q);?>" placeholder="Cari nama, kode, kontak, atau nomor telepon"><button type="submit" class="egmsm-primary">🔎 Cari</button><?php if($q!==''):?><a class="egmsm-secondary" href="<?php echo esc_url(self::mobile_url(['screen'=>'suppliers']));?>">Bersihkan</a><?php endif;?></form></section>
            <section class="egmsm-resource-list-wrap"><div class="egmsm-resource-list-head"><div><h2>Daftar Supplier</h2><p>Kontak pemasok dan termin pembayaran yang tersimpan.</p></div><span><?php echo count($rows);?> supplier</span></div><div class="egmsm-stock-list egmsm-resource-list"><?php if(!$rows):?><div class="egmsm-card egmsm-empty"><h3>Supplier belum ditemukan</h3><p>Tambahkan supplier pertama untuk memulai pembelian sparepart.</p></div><?php endif;?><?php foreach($rows as $s):?>
                <article class="egmsm-card egmsm-supplier-card egmsm-resource-card"><div class="egmsm-stock-card-head"><div><small><?php echo esc_html($s->supplier_code);?></small><h2><?php echo esc_html($s->name);?></h2><p><?php echo esc_html($s->contact_name?:'Kontak belum diisi');?></p></div><span class="egmsm-stock-badge"><?php echo (int)$s->payment_terms_days;?> hari</span></div><dl><div><dt>WhatsApp</dt><dd><?php echo esc_html($s->whatsapp?:'-');?></dd></div><div><dt>Telepon</dt><dd><?php echo esc_html($s->phone?:'-');?></dd></div><div><dt>Email</dt><dd><?php echo esc_html($s->email?:'-');?></dd></div><div><dt>Alamat</dt><dd><?php echo esc_html($s->address?:'-');?></dd></div></dl><div class="egmsm-action-row egmsm-resource-card-actions"><a class="egmsm-secondary" href="<?php echo esc_url(self::mobile_url(['screen'=>'supplier-edit','supplier_id'=>$s->id]));?>">✏️ Edit</a><a class="egmsm-primary egmsm-link-button" href="<?php echo esc_url(self::mobile_url(['screen'=>'purchase-new','supplier_id'=>$s->id]));?>">＋ Pembelian</a></div></article>
            <?php endforeach;?></div></section>
        </main><?php
    }

    private static function mobile_supplier_form($id=0){
        $s=$id?self::supplier($id):null;
        if($id&&!$s){echo '<main class="egmsm-main"><section class="egmsm-card">Supplier tidak ditemukan.</section></main>';return;}
        ?>
        <main class="egmsm-main egmsm-resource-form-page"><a class="egmsm-back" href="<?php echo esc_url(self::mobile_url(['screen'=>'suppliers']));?>">← Kembali ke Supplier</a><section class="egmsm-card egmsm-resource-form-card"><div class="egmsm-form-title"><div><h1><?php echo $s?'Edit Supplier':'Supplier Baru';?></h1><p>Lengkapi data supplier dan termin pembayaran default.</p></div><span class="egmsm-step">Supplier</span></div>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php'));?>" class="egmsm-form"><input type="hidden" name="action" value="egms_supplier_save"><input type="hidden" name="supplier_id" value="<?php echo esc_attr($id);?>"><?php wp_nonce_field('egms_supplier_save');?><div class="egmsm-form-grid"><label>Kode Supplier<input name="supplier_code" value="<?php echo esc_attr($s->supplier_code??'');?>" placeholder="Kosongkan untuk kode otomatis"></label><label>Nama Supplier *<input name="name" required value="<?php echo esc_attr($s->name??'');?>" placeholder="Contoh: Sumber Elektronik Surabaya"></label><label>Nama Kontak<input name="contact_name" value="<?php echo esc_attr($s->contact_name??'');?>" placeholder="Nama sales / PIC"></label><label>WhatsApp<input name="whatsapp" inputmode="tel" value="<?php echo esc_attr($s->whatsapp??'');?>" placeholder="08xxxxxxxxxx"></label><label>Telepon<input name="phone" inputmode="tel" value="<?php echo esc_attr($s->phone??'');?>"></label><label>Email<input type="email" name="email" value="<?php echo esc_attr($s->email??'');?>"></label><label>Termin Pembayaran<input type="number" name="payment_terms_days" min="0" step="1" value="<?php echo esc_attr($s->payment_terms_days??0);?>"><small>0 = tunai, contoh 7 atau 30 hari untuk tempo.</small></label></div><label>Alamat<textarea name="address" rows="3"><?php echo esc_textarea($s->address??'');?></textarea></label><label>Catatan<textarea name="notes" rows="3" placeholder="Rekening, jam operasional, kebijakan retur, dll."><?php echo esc_textarea($s->notes??'');?></textarea></label><button class="egmsm-primary" type="submit">Simpan Supplier</button></form></section></main><?php
    }

    private static function mobile_purchases(){
        $status=sanitize_key($_GET['status']??'all');
        if(!in_array($status,['all','unpaid','partial','paid','overdue'],true))$status='all';
        $q=isset($_GET['q'])?sanitize_text_field(wp_unslash($_GET['q'])):'';
        $rows=self::purchases($status,$q);$s=self::summary_data();
        ?>
        <main class="egmsm-main egmsm-purchasing-main egmsm-resource-dashboard egmsm-purchase-dashboard"><?php self::mobile_nav('purchases');self::notice();?>
            <section class="egmsm-stock-hero egmsm-resource-hero egmsm-resource-hero-purchase"><div><span>🛒 PURCHASING</span><h1>Pembelian Sparepart</h1><p>Catat nota supplier, stok masuk, pembayaran tunai/tempo, dan utang.</p></div><a class="egmsm-primary egmsm-link-button" href="<?php echo esc_url(self::mobile_url(['screen'=>'purchase-new']));?>">＋ Pembelian Baru</a></section>
            <section class="egmsm-owner-summary egmsm-stock-summary egmsm-resource-kpis"><div><small>Supplier Aktif</small><strong><?php echo (int)$s->supplier_count;?></strong></div><div><small>Total Pembelian</small><strong><?php echo (int)($s->purchase_count??0);?></strong></div><div><small>Nilai Pembelian</small><strong class="egmsm-stock-money"><?php echo esc_html(self::money($s->purchase_total??0));?></strong></div><div><small>Sudah Dibayar</small><strong class="egmsm-stock-money"><?php echo esc_html(self::money($s->paid_total??0));?></strong></div><div><small>Utang Supplier</small><strong class="egmsm-stock-money"><?php echo esc_html(self::money($s->debt_total??0));?></strong></div><div><small>Jatuh Tempo</small><strong><?php echo (int)$s->overdue_count;?></strong></div></section>
            <nav class="egmsm-tabs egmsm-resource-tabs"><a class="<?php echo $status==='all'?'active':'';?>" href="<?php echo esc_url(self::mobile_url(['screen'=>'purchases','status'=>'all']));?>">Semua</a><a class="<?php echo $status==='unpaid'?'active':'';?>" href="<?php echo esc_url(self::mobile_url(['screen'=>'purchases','status'=>'unpaid']));?>">Belum Bayar</a><a class="<?php echo $status==='partial'?'active':'';?>" href="<?php echo esc_url(self::mobile_url(['screen'=>'purchases','status'=>'partial']));?>">Sebagian</a><a class="<?php echo $status==='overdue'?'active':'';?>" href="<?php echo esc_url(self::mobile_url(['screen'=>'purchases','status'=>'overdue']));?>">Jatuh Tempo</a><a class="<?php echo $status==='paid'?'active':'';?>" href="<?php echo esc_url(self::mobile_url(['screen'=>'purchases','status'=>'paid']));?>">Lunas</a></nav>
            <section class="egmsm-card egmsm-search-card egmsm-resource-tools"><form method="get" action="<?php echo esc_url(home_url('/egms-mobile/'));?>" class="egmsm-search-form"><input type="hidden" name="screen" value="purchases"><input type="hidden" name="status" value="<?php echo esc_attr($status);?>"><input type="search" name="q" value="<?php echo esc_attr($q);?>" placeholder="Cari nomor pembelian, nota supplier, supplier, atau sparepart"><button type="submit" class="egmsm-primary">🔎 Cari</button><?php if($q!==''):?><a class="egmsm-secondary" href="<?php echo esc_url(self::mobile_url(['screen'=>'purchases','status'=>$status]));?>">Bersihkan</a><?php endif;?></form></section>
            <section class="egmsm-resource-list-wrap"><div class="egmsm-resource-list-head"><div><h2>Riwayat Pembelian</h2><p>Pantau nota masuk, pembayaran, dan sisa utang supplier.</p></div><span><?php echo count($rows);?> transaksi</span></div><div class="egmsm-case-list egmsm-resource-list egmsm-purchase-list"><?php if(!$rows):?><div class="egmsm-card egmsm-empty"><h3>Data pembelian belum ditemukan</h3><p>Buat pembelian baru saat barang dari supplier diterima.</p></div><?php endif;?><?php foreach($rows as $p):$overdue=$p->payment_status!=='paid'&&$p->due_date&&$p->due_date<wp_date('Y-m-d');?>
                <a class="egmsm-case-card egmsm-purchase-card egmsm-resource-card" href="<?php echo esc_url(self::mobile_url(['screen'=>'purchase-detail','purchase_id'=>$p->id]));?>"><div class="egmsm-case-top"><strong><?php echo esc_html($p->purchase_number);?></strong><span class="status egmsm-pay-<?php echo esc_attr($p->payment_status);?>"><?php echo esc_html(self::status_label($p->payment_status));?></span></div><h2><?php echo esc_html($p->supplier_name);?></h2><p><?php echo esc_html(($p->supplier_invoice_no?'Nota '.$p->supplier_invoice_no.' · ':'').mysql2date('d/m/Y',$p->purchase_date));?></p><dl><div><dt>Total</dt><dd><?php echo esc_html(self::money($p->grand_total));?></dd></div><div><dt>Terbayar</dt><dd><?php echo esc_html(self::money($p->paid_total));?></dd></div><div><dt>Sisa</dt><dd><?php echo esc_html(self::money($p->balance_due));?></dd></div><div><dt>Jatuh Tempo</dt><dd><?php echo esc_html($p->due_date?mysql2date('d/m/Y',$p->due_date):'-');?></dd></div></dl><?php if($overdue):?><p class="egmsm-stock-warning">⚠️ Pembayaran supplier melewati jatuh tempo.</p><?php endif;?></a>
            <?php endforeach;?></div></section>
        </main><?php
    }

    private static function mobile_purchase_form(){
        $suppliers=self::suppliers();$parts=self::parts();$selected_supplier=absint($_GET['supplier_id']??0);
        if(!$suppliers){
            echo '<main class="egmsm-main"><a class="egmsm-back" href="'.esc_url(self::mobile_url(['screen'=>'purchases'])).'">← Kembali</a><section class="egmsm-card"><h2>Supplier belum tersedia</h2><p>Tambahkan supplier terlebih dahulu sebelum mencatat pembelian.</p><a class="egmsm-primary egmsm-link-button" href="'.esc_url(self::mobile_url(['screen'=>'supplier-new'])).'">＋ Supplier Baru</a></section></main>';return;
        }
        if(!$parts){
            echo '<main class="egmsm-main"><a class="egmsm-back" href="'.esc_url(self::mobile_url(['screen'=>'purchases'])).'">← Kembali</a><section class="egmsm-card"><h2>Master sparepart belum tersedia</h2><p>Tambahkan sparepart di menu Stok sebelum mencatat pembelian.</p><a class="egmsm-primary egmsm-link-button" href="'.esc_url(self::mobile_url(['screen'=>'inventory-new'])).'">＋ Sparepart Baru</a></section></main>';return;
        }
        ?>
        <main class="egmsm-main egmsm-resource-form-page"><a class="egmsm-back" href="<?php echo esc_url(self::mobile_url(['screen'=>'purchases']));?>">← Kembali ke Pembelian</a><section class="egmsm-card egmsm-resource-form-card"><div class="egmsm-form-title"><div><h1>Pembelian Sparepart Baru</h1><p>Stok langsung bertambah setelah transaksi disimpan.</p></div><span class="egmsm-step">Purchasing</span></div>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php'));?>" class="egmsm-form egmsm-purchase-form" id="egmsPurchaseForm"><input type="hidden" name="action" value="egms_purchase_create"><?php wp_nonce_field('egms_purchase_create');?><fieldset><legend>1. Supplier & Nota</legend><div class="egmsm-form-grid"><label>Supplier *<select name="supplier_id" id="egmsSupplierSelect" required><option value="">Pilih Supplier</option><?php foreach($suppliers as $s):?><option value="<?php echo esc_attr($s->id);?>" data-terms="<?php echo esc_attr($s->payment_terms_days);?>" <?php selected($selected_supplier,$s->id);?>><?php echo esc_html($s->supplier_code.' · '.$s->name);?></option><?php endforeach;?></select></label><label>Nomor Nota Supplier<input name="supplier_invoice_no" placeholder="Nomor nota/faktur supplier"></label><label>Tanggal Pembelian *<input type="date" name="purchase_date" id="egmsPurchaseDate" required value="<?php echo esc_attr(wp_date('Y-m-d'));?>"></label><label>Tanggal Penerimaan Barang<input type="date" name="received_date" max="<?php echo esc_attr(wp_date('Y-m-d'));?>"><small>Isi tanggal barang benar-benar diterima. Tidak mengubah stok secara retroaktif.</small></label><label>Jenis Pembayaran<select name="payment_type" id="egmsPaymentType"><option value="cash">Tunai</option><option value="credit">Tempo</option></select></label><label>Jatuh Tempo<input type="date" name="due_date" id="egmsPurchaseDueDate"><small>Untuk tempo, akan mengikuti termin supplier bila dikosongkan.</small></label></div></fieldset>
        <fieldset><legend>2. Daftar Sparepart</legend><div id="egmsPurchaseLines" class="egmsm-purchase-lines"><div class="egmsm-purchase-line"><label>Sparepart *<select name="part_id[]" class="egms-purchase-part" required><option value="">Pilih sparepart</option><?php foreach($parts as $p):?><option value="<?php echo esc_attr($p->id);?>" data-cost="<?php echo esc_attr($p->purchase_price);?>"><?php echo esc_html($p->part_code.' · '.$p->name.' · stok '.self::qty($p->current_stock).' '.$p->unit);?></option><?php endforeach;?></select></label><div class="egmsm-form-grid"><label>Jumlah *<input type="number" name="qty[]" class="egms-purchase-qty" min="0.01" step="0.01" value="1" required></label><label>Harga Beli / Unit *<input type="number" name="unit_cost[]" class="egms-purchase-cost" min="0" step="1" value="0" required></label></div><button type="button" class="egmsm-small-danger egms-remove-purchase-line" hidden>Hapus Baris</button></div></div><button type="button" class="egmsm-secondary" id="egmsAddPurchaseLine">＋ Tambah Sparepart Lain</button></fieldset>
        <fieldset><legend>3. Total & Pembayaran</legend><div class="egmsm-form-grid"><label>Diskon Pembelian<input type="number" name="discount" min="0" step="1" value="0"></label><label>Biaya Kirim<input type="number" name="shipping_cost" min="0" step="1" value="0"></label><label>Pembayaran Awal<input type="number" name="initial_payment" min="0" step="1" value="0"></label><label>Tanggal Pembayaran Awal<input type="date" name="initial_payment_date" max="<?php echo esc_attr(wp_date('Y-m-d'));?>" value="<?php echo esc_attr(wp_date('Y-m-d'));?>"><small>Digunakan bila ada pembayaran awal.</small></label><label>Metode Pembayaran<select name="payment_method"><?php foreach(self::$payment_methods as $key=>$label):?><option value="<?php echo esc_attr($key);?>"><?php echo esc_html($label);?></option><?php endforeach;?></select></label><label>Referensi Pembayaran<input name="payment_reference" placeholder="Nomor transfer / bukti bayar"></label></div><label>Catatan Pembelian<textarea name="notes" rows="3" placeholder="Keterangan barang, pengiriman, atau kesepakatan supplier"></textarea></label></fieldset><button class="egmsm-primary" type="submit">Simpan Pembelian & Tambah Stok</button></form></section></main>
        <script>(function(){
            const lines=document.getElementById('egmsPurchaseLines');
            const add=document.getElementById('egmsAddPurchaseLine');
            function bind(line){
                const part=line.querySelector('.egms-purchase-part');
                const cost=line.querySelector('.egms-purchase-cost');
                const remove=line.querySelector('.egms-remove-purchase-line');
                part.addEventListener('change',function(){const o=this.options[this.selectedIndex];if(o&&o.dataset.cost!==undefined)cost.value=Math.round(parseFloat(o.dataset.cost||0));});
                remove.addEventListener('click',function(){if(lines.children.length>1){line.remove();refresh();}});
            }
            function refresh(){lines.querySelectorAll('.egms-remove-purchase-line').forEach(b=>b.hidden=lines.children.length<=1);}
            bind(lines.firstElementChild);refresh();
            add.addEventListener('click',function(){const clone=lines.firstElementChild.cloneNode(true);clone.querySelector('.egms-purchase-part').value='';clone.querySelector('.egms-purchase-qty').value='1';clone.querySelector('.egms-purchase-cost').value='0';lines.appendChild(clone);bind(clone);refresh();});
            const supplier=document.getElementById('egmsSupplierSelect'),type=document.getElementById('egmsPaymentType'),date=document.getElementById('egmsPurchaseDate'),due=document.getElementById('egmsPurchaseDueDate');
            function suggestDue(){if(type.value!=='credit'||due.value)return;const o=supplier.options[supplier.selectedIndex];const days=parseInt(o&&o.dataset.terms||0,10);if(days>0&&date.value){const d=new Date(date.value+'T00:00:00');d.setDate(d.getDate()+days);due.value=d.toISOString().slice(0,10);}}
            supplier.addEventListener('change',suggestDue);type.addEventListener('change',suggestDue);date.addEventListener('change',suggestDue);
        })();</script><?php
    }

    private static function mobile_purchase_detail($id){
        $p=self::purchase($id);
        if(!$p){echo '<main class="egmsm-main"><section class="egmsm-card">Pembelian tidak ditemukan.</section></main>';return;}
        $items=self::purchase_items($id);$payments=self::purchase_payments($id);$active_parts=self::parts();
        $audit=[];
        if(self::ensure_item_audit()){
            global $wpdb;$table=self::tables()['item_audit'];
            $audit=$wpdb->get_results($wpdb->prepare("SELECT * FROM {$table} WHERE purchase_id=%d ORDER BY id DESC LIMIT 15",$id));
        }
        $overdue=$p->payment_status!=='paid'&&$p->due_date&&$p->due_date<wp_date('Y-m-d');
        ?>
        <main class="egmsm-main egmsm-purchase-detail-page"><a class="egmsm-back" href="<?php echo esc_url(self::mobile_url(['screen'=>'purchases']));?>">← Kembali ke Pembelian</a><?php self::notice();?><section class="egmsm-card egmsm-purchase-detail-head egmsm-resource-detail-hero"><div class="egmsm-case-top"><strong><?php echo esc_html($p->purchase_number);?></strong><span class="status egmsm-pay-<?php echo esc_attr($p->payment_status);?>"><?php echo esc_html(self::status_label($p->payment_status));?></span></div><h1><?php echo esc_html($p->supplier_name);?></h1><p><?php echo esc_html(($p->supplier_invoice_no?'Nota supplier '.$p->supplier_invoice_no.' · ':'').mysql2date('d/m/Y',$p->purchase_date));?></p><?php if($overdue):?><p class="egmsm-stock-warning">⚠️ Utang supplier sudah melewati jatuh tempo.</p><?php endif;?></section>
        <section class="egmsm-owner-summary egmsm-stock-summary egmsm-resource-kpis egmsm-purchase-detail-kpis"><div><small>Subtotal</small><strong class="egmsm-stock-money"><?php echo esc_html(self::money($p->subtotal));?></strong></div><div><small>Diskon</small><strong class="egmsm-stock-money"><?php echo esc_html(self::money($p->discount));?></strong></div><div><small>Biaya Kirim</small><strong class="egmsm-stock-money"><?php echo esc_html(self::money($p->shipping_cost));?></strong></div><div><small>Total</small><strong class="egmsm-stock-money"><?php echo esc_html(self::money($p->grand_total));?></strong></div><div><small>Terbayar</small><strong class="egmsm-stock-money"><?php echo esc_html(self::money($p->paid_total));?></strong></div><div><small>Sisa Utang</small><strong class="egmsm-stock-money"><?php echo esc_html(self::money($p->balance_due));?></strong></div></section>
        <section class="egmsm-card egmsm-resource-detail-card"><div class="egmsm-resource-section-title"><span>📋</span><div><h2>Informasi Pembelian</h2><p>Supplier, termin, pembuat transaksi, dan catatan.</p></div></div><dl class="egmsm-purchase-info"><div><dt>Supplier</dt><dd><?php echo esc_html($p->supplier_code.' · '.$p->supplier_name);?></dd></div><div><dt>Kontak</dt><dd><?php echo esc_html(trim(($p->contact_name?:'').' · '.($p->whatsapp?:$p->phone),' ·')?:'-');?></dd></div><div><dt>Jenis Pembayaran</dt><dd><?php echo $p->payment_type==='credit'?'Tempo':'Tunai';?></dd></div><div><dt>Jatuh Tempo</dt><dd><?php echo esc_html($p->due_date?mysql2date('d/m/Y',$p->due_date):'-');?></dd></div><div><dt>Tanggal Penerimaan Barang</dt><dd><?php echo esc_html(self::format_optional_date($p->received_date??null));?></dd></div><div><dt>Tanggal Lunas</dt><dd><?php echo esc_html($p->payment_status==='paid'?self::format_optional_date($p->paid_off_date??null):'Belum lunas');?></dd></div><div><dt>Dibuat Oleh</dt><dd><?php echo esc_html($p->created_by?:'-');?></dd></div><div><dt>Catatan</dt><dd><?php echo esc_html($p->notes?:'-');?></dd></div></dl>
        <details class="egmsm-purchase-date-editor"><summary>📅 Isi / Edit Tanggal Penerimaan &amp; Lunas</summary>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php'));?>" class="egmsm-form">
                <input type="hidden" name="action" value="egms_purchase_save_dates">
                <input type="hidden" name="purchase_id" value="<?php echo (int)$p->id;?>">
                <?php wp_nonce_field('egms_purchase_save_dates_'.$p->id);?>
                <div class="egmsm-form-grid">
                    <label>Tanggal Penerimaan Barang<input type="date" name="received_date" max="<?php echo esc_attr(wp_date('Y-m-d'));?>" value="<?php echo esc_attr($p->received_date??'');?>"><small>Diisi berdasarkan tanggal barang diterima fisik.</small></label>
                    <label>Tanggal Lunas<input type="date" name="paid_off_date" max="<?php echo esc_attr(wp_date('Y-m-d'));?>" value="<?php echo esc_attr($p->payment_status==='paid'?($p->paid_off_date??''):'');?>" <?php disabled($p->payment_status!=='paid');?>>
                    <small><?php echo $p->payment_status==='paid'?'Tanggal terakhir pembayaran supplier sampai lunas.':'Belum dapat diisi karena supplier belum dibayar lunas.';?></small></label>
                </div>
                <p class="egmsm-estimate-note">Mengubah tanggal hanya memperbarui catatan pembelian, bukan jumlah stok atau pembayaran.</p>
                <button class="egmsm-primary" type="submit">💾 Simpan Tanggal</button>
            </form>
        </details></section>
        <section class="egmsm-card egmsm-resource-detail-card egmsm-purchase-items-v5"><div class="egmsm-resource-section-title"><span>📦</span><div><h2>Sparepart Dibeli</h2><p>Tambah, edit, atau hapus barang dengan riwayat koreksi stok.</p></div></div>
        <?php foreach($items as $i):?>
        <details class="egmsm-v5-line"><summary><strong><?php echo esc_html($i->part_name?:$i->description);?></strong><span><?php echo esc_html(self::qty($i->qty).' '.$i->unit.' · '.self::money($i->total));?></span><em>✏️ Edit</em></summary>
        <form class="egmsm-form egmsm-v5-purchase-form" method="post" action="<?php echo esc_url(admin_url('admin-post.php'));?>"><input type="hidden" name="action" value="egms_purchase_item_save"><input type="hidden" name="purchase_id" value="<?php echo (int)$p->id;?>"><input type="hidden" name="item_id" value="<?php echo (int)$i->id;?>"><?php wp_nonce_field('egms_purchase_item_edit_'.$p->id.'_'.$i->id);?>
        <label>Sparepart<select name="part_id" required><?php foreach($active_parts as $part):?><option value="<?php echo (int)$part->id;?>" <?php selected($part->id,$i->part_id);?>><?php echo esc_html($part->part_code.' · '.$part->name);?></option><?php endforeach;?></select></label>
        <div class="egmsm-form-grid"><label>Qty<input type="number" name="qty" min="0.01" step="0.01" required value="<?php echo esc_attr($i->qty);?>"></label><label>Harga Beli / Unit<input type="number" name="unit_cost" min="0" step="0.01" required value="<?php echo esc_attr($i->unit_cost);?>"></label></div><button class="egmsm-primary" type="submit">💾 Simpan Perubahan</button></form>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php'));?>" onsubmit="return confirm('Hapus item dari pembelian ini? Stok akan dikoreksi.');"><input type="hidden" name="action" value="egms_purchase_item_delete"><input type="hidden" name="purchase_id" value="<?php echo (int)$p->id;?>"><input type="hidden" name="item_id" value="<?php echo (int)$i->id;?>"><?php wp_nonce_field('egms_purchase_item_delete_'.$p->id.'_'.$i->id);?><button class="egmsm-secondary egmsm-v5-delete" type="submit">🗑️ Hapus Item</button></form>
        </details><?php endforeach;?>
        <details class="egmsm-v5-line egmsm-v5-add" id="egms-purchase-item-add"><summary>＋ Tambah Sparepart</summary><form method="post" class="egmsm-form egmsm-v5-purchase-form" action="<?php echo esc_url(admin_url('admin-post.php'));?>"><input type="hidden" name="action" value="egms_purchase_item_save"><input type="hidden" name="purchase_id" value="<?php echo (int)$p->id;?>"><input type="hidden" name="item_id" value="0"><?php wp_nonce_field('egms_purchase_item_add_'.$p->id.'_0');?><label>Pilih Sparepart<select name="part_id" required><option value="">— Pilih stok —</option><?php foreach($active_parts as $part):?><option value="<?php echo (int)$part->id;?>"><?php echo esc_html($part->part_code.' · '.$part->name);?></option><?php endforeach;?></select></label><div class="egmsm-form-grid"><label>Qty<input type="number" name="qty" min="0.01" step="0.01" value="1" required></label><label>Harga Beli / Unit<input type="number" name="unit_cost" min="0" step="0.01" value="0" required></label></div><button class="egmsm-primary" type="submit">＋ Simpan Sparepart</button></form></details>
        <p class="egmsm-estimate-note">Setiap koreksi QTY membentuk mutasi stok, memperbarui nilai pembelian dan sisa utang, serta terekam dalam audit. Stok tidak boleh negatif; total tidak boleh lebih kecil dari pembayaran yang sudah dicatat.</p>
        <?php if($audit):?><details class="egmsm-v5-line"><summary>🕓 Riwayat Koreksi (<?php echo count($audit);?> terbaru)</summary><ol><?php foreach($audit as $change):?><li><strong><?php echo esc_html(['add'=>'Tambah','edit'=>'Edit','delete'=>'Hapus'][$change->action_type]??$change->action_type);?></strong> · Item #<?php echo (int)$change->item_id;?> · <?php echo esc_html($change->actor_name.' · '.mysql2date('d/m/Y H:i',$change->created_at));?></li><?php endforeach;?></ol></details><?php endif;?></section>
        <section class="egmsm-card egmsm-resource-detail-card"><div class="egmsm-resource-section-title"><span>💳</span><div><h2>Riwayat Pembayaran Supplier</h2><p>Catatan pembayaran dan sisa utang transaksi.</p></div></div><?php if($payments):?><div class="egmsm-payment-list"><?php foreach($payments as $pay):?><article><div><strong><?php echo esc_html(self::payment_label($pay->payment_method));?></strong><small><?php echo esc_html(mysql2date(substr($pay->paid_at,-8)==='00:00:00'?'d/m/Y':'d/m/Y H:i',$pay->paid_at).($pay->reference?' · '.$pay->reference:''));?></small><?php if($pay->note):?><small><?php echo esc_html($pay->note);?></small><?php endif;?>
        <?php if($pay->voided_at):?><small style="color:#9a3412;font-weight:700">DIBATALKAN · <?php echo esc_html(mysql2date('d/m/Y H:i',$pay->voided_at));?></small><small>Alasan: <?php echo esc_html($pay->void_reason);?></small>
        <?php else:?><details style="margin-top:10px"><summary style="cursor:pointer;color:#9a3412;font-weight:700">↩ Batalkan Catatan Pembayaran</summary>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php'));?>" onsubmit="return confirm('Batalkan catatan pembayaran supplier ini? Sisa utang akan bertambah. Pastikan dana memang belum keluar atau transaksi salah input.');" style="margin-top:8px">
        <input type="hidden" name="action" value="egms_purchase_void_payment"><input type="hidden" name="purchase_id" value="<?php echo (int)$p->id;?>"><input type="hidden" name="payment_id" value="<?php echo (int)$pay->id;?>">
        <?php wp_nonce_field('egms_purchase_void_payment_'.$p->id.'_'.$pay->id);?>
        <label>Alasan koreksi (wajib)<textarea name="void_reason" required minlength="8" maxlength="500" rows="2" placeholder="Contoh: Salah klik lunas, dana belum ditransfer" style="width:100%"></textarea></label>
        <button type="submit" class="egmsm-secondary" style="margin-top:6px">Konfirmasi Batalkan Pembayaran</button>
        </form></details><?php endif;?></div><b><?php echo esc_html(self::money($pay->amount));?></b></article><?php endforeach;?></div><?php else:?><p>Belum ada pembayaran kepada supplier.</p><?php endif;?><?php if((float)$p->balance_due>0):?><form method="post" action="<?php echo esc_url(admin_url('admin-post.php'));?>" class="egmsm-form egmsm-purchase-payment-form"><input type="hidden" name="action" value="egms_purchase_add_payment"><input type="hidden" name="purchase_id" value="<?php echo esc_attr($p->id);?>"><?php wp_nonce_field('egms_purchase_add_payment_'.$p->id);?><div class="egmsm-form-grid"><label>Jumlah Pembayaran *<input type="number" name="amount" min="1" max="<?php echo esc_attr($p->balance_due);?>" step="1" required value="<?php echo esc_attr($p->balance_due);?>"></label><label>Tanggal Pembayaran *<input type="date" name="payment_date" required max="<?php echo esc_attr(wp_date('Y-m-d'));?>" value="<?php echo esc_attr(wp_date('Y-m-d'));?>"><small>Tanggal aktual transfer/tunai ke supplier. Bila pembayaran ini melunasi tagihan, otomatis menjadi tanggal lunas.</small></label><label>Metode<select name="payment_method"><?php foreach(self::$payment_methods as $key=>$label):?><option value="<?php echo esc_attr($key);?>"><?php echo esc_html($label);?></option><?php endforeach;?></select></label><label>Referensi<input name="reference" placeholder="Nomor transfer / bukti bayar"></label><label>Catatan<input name="note"></label></div><button class="egmsm-primary" type="submit">Catat Pembayaran Supplier</button></form><?php else:?><div class="egmsm-paid-box">LUNAS</div><?php endif;?></section></main><?php
    }

    public static function admin_page(){
        if(!self::can_manage()) wp_die('Akses admin/owner diperlukan.');
        $s=self::summary_data();$rows=self::purchases('all','');
        ?>
        <div class="wrap"><h1>Supplier &amp; Pembelian Sparepart</h1><p>Kelola supplier, transaksi pembelian, stok masuk otomatis, dan utang supplier.</p><p><a class="button button-primary" href="<?php echo esc_url(self::mobile_url(['screen'=>'purchases']));?>">Buka Pembelian Mobile</a> <a class="button" href="<?php echo esc_url(self::mobile_url(['screen'=>'suppliers']));?>">Kelola Supplier</a></p><div class="egms-owner-cards"><div><span>Supplier Aktif</span><strong><?php echo (int)$s->supplier_count;?></strong></div><div><span>Total Pembelian</span><strong><?php echo (int)($s->purchase_count??0);?></strong></div><div><span>Nilai Pembelian</span><strong><?php echo esc_html(self::money($s->purchase_total??0));?></strong></div><div><span>Utang Supplier</span><strong><?php echo esc_html(self::money($s->debt_total??0));?></strong></div><div><span>Jatuh Tempo</span><strong><?php echo (int)$s->overdue_count;?></strong></div></div><table class="widefat striped"><thead><tr><th>Pembelian</th><th>Supplier</th><th>Tanggal</th><th>Total</th><th>Terbayar</th><th>Sisa</th><th>Status</th></tr></thead><tbody><?php if(!$rows):?><tr><td colspan="7">Belum ada transaksi pembelian.</td></tr><?php endif;foreach(array_slice($rows,0,100) as $p):?><tr><td><a href="<?php echo esc_url(self::mobile_url(['screen'=>'purchase-detail','purchase_id'=>$p->id]));?>"><?php echo esc_html($p->purchase_number);?></a><br><small><?php echo esc_html($p->supplier_invoice_no?:'');?></small></td><td><?php echo esc_html($p->supplier_name);?></td><td><?php echo esc_html(mysql2date('d/m/Y',$p->purchase_date));?></td><td><?php echo esc_html(self::money($p->grand_total));?></td><td><?php echo esc_html(self::money($p->paid_total));?></td><td><?php echo esc_html(self::money($p->balance_due));?></td><td><?php echo esc_html(self::status_label($p->payment_status));?></td></tr><?php endforeach;?></tbody></table></div><?php
    }
}
