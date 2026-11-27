<?php
if (!defined('ABSPATH')) exit;

class EGMS_Inventory {
    public static function init(){
        add_action('admin_menu',[__CLASS__,'menu']);
        add_action('admin_post_egms_inventory_save_part',[__CLASS__,'save_part']);
        add_action('admin_post_egms_inventory_stock_move',[__CLASS__,'stock_move']);
        add_action('admin_post_egms_inventory_case_use',[__CLASS__,'case_use']);
        add_action('admin_post_egms_inventory_add_external_part',[__CLASS__,'add_external_part']);
        add_action('admin_post_egms_inventory_update_external_part',[__CLASS__,'update_external_part']);
        add_action('admin_post_egms_inventory_delete_external_part',[__CLASS__,'delete_external_part']);
        add_action('admin_post_egms_inventory_save_estimate',[__CLASS__,'save_estimate']);
        add_action('admin_post_egms_inventory_delete_estimate',[__CLASS__,'delete_estimate']);
    }

    public static function activate(){
        global $wpdb;
        $charset=$wpdb->get_charset_collate();
        $t=self::tables();
        require_once ABSPATH.'wp-admin/includes/upgrade.php';
        dbDelta("CREATE TABLE {$t['parts']} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            part_code VARCHAR(40) NOT NULL,
            name VARCHAR(180) NOT NULL,
            category VARCHAR(100) NULL,
            brand VARCHAR(100) NULL,
            unit VARCHAR(30) NOT NULL DEFAULT 'pcs',
            location VARCHAR(100) NULL,
            minimum_stock DECIMAL(12,2) NOT NULL DEFAULT 0,
            current_stock DECIMAL(12,2) NOT NULL DEFAULT 0,
            purchase_price DECIMAL(18,2) NOT NULL DEFAULT 0,
            selling_price DECIMAL(18,2) NOT NULL DEFAULT 0,
            notes TEXT NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY(id),
            UNIQUE KEY part_code(part_code),
            KEY name(name),
            KEY category(category),
            KEY stock_alert(current_stock,minimum_stock)
        ) $charset;");
        dbDelta("CREATE TABLE {$t['movements']} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            part_id BIGINT UNSIGNED NOT NULL,
            case_id BIGINT UNSIGNED NULL,
            movement_type VARCHAR(30) NOT NULL,
            qty DECIMAL(12,2) NOT NULL DEFAULT 0,
            stock_before DECIMAL(12,2) NOT NULL DEFAULT 0,
            stock_after DECIMAL(12,2) NOT NULL DEFAULT 0,
            unit_cost DECIMAL(18,2) NOT NULL DEFAULT 0,
            unit_price DECIMAL(18,2) NOT NULL DEFAULT 0,
            reference VARCHAR(150) NULL,
            note TEXT NULL,
            actor VARCHAR(100) NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY(id),
            KEY part_id(part_id),
            KEY case_id(case_id),
            KEY movement_type(movement_type),
            KEY created_at(created_at)
        ) $charset;");
    }

    public static function tables(){
        global $wpdb;
        return [
            'parts'=>$wpdb->prefix.'egms_parts',
            'movements'=>$wpdb->prefix.'egms_stock_movements',
            'cases'=>$wpdb->prefix.'egms_cases',
            'items'=>$wpdb->prefix.'egms_case_items',
            'vehicles'=>$wpdb->prefix.'egms_vehicles',
            'customers'=>$wpdb->prefix.'egms_customers',
        ];
    }

    private static function can_manage(){
        return current_user_can('egms_admin_access');
    }

    private static function can_view(){
        return is_user_logged_in() && (
            current_user_can('egms_mobile_access') ||
            current_user_can('egms_owner_access') ||
            current_user_can('egms_admin_access') ||
            current_user_can('egms_mechanic_access')
        );
    }

    private static function can_use_case($case_id){
        if(self::can_manage()) return true;
        if(!current_user_can('egms_mechanic_access')) return false;
        global $wpdb; $t=self::tables();
        $technician=(string)$wpdb->get_var($wpdb->prepare("SELECT technician FROM {$t['cases']} WHERE id=%d",absint($case_id)));
        return $technician!=='' && strcasecmp(trim($technician),trim(wp_get_current_user()->display_name))===0;
    }

    public static function menu(){
        add_submenu_page('egms-dashboard','Stok Sparepart','Stok Sparepart','egms_admin_access','egms-inventory',[__CLASS__,'admin_page']);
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

    private static function next_code(){
        global $wpdb; $t=self::tables();
        $next=(int)$wpdb->get_var("SELECT COALESCE(MAX(id),0)+1 FROM {$t['parts']}");
        do{
            $code='SP-'.str_pad((string)$next,4,'0',STR_PAD_LEFT);
            $exists=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$t['parts']} WHERE part_code=%s",$code));
            $next++;
        }while($exists);
        return $code;
    }

    private static function redirect($default,$message){
        $target=isset($_POST['redirect_to'])?wp_unslash($_POST['redirect_to']):$default;
        $target=wp_validate_redirect($target,$default);
        wp_safe_redirect(add_query_arg('egms_msg',$message,$target));
        exit;
    }

    public static function save_part(){
        if(!self::can_manage()) wp_die('Akses admin/owner diperlukan.');
        check_admin_referer('egms_inventory_save_part');
        global $wpdb; $t=self::tables();
        $id=absint($_POST['part_id']??0);
        $name=sanitize_text_field(wp_unslash($_POST['name']??''));
        if($name==='') wp_die('Nama sparepart wajib diisi.');
        $code=strtoupper(sanitize_text_field(wp_unslash($_POST['part_code']??'')));
        if($code==='') $code=self::next_code();
        $data=[
            'part_code'=>$code,
            'name'=>$name,
            'category'=>sanitize_text_field(wp_unslash($_POST['category']??'')),
            'brand'=>sanitize_text_field(wp_unslash($_POST['brand']??'')),
            'unit'=>sanitize_text_field(wp_unslash($_POST['unit']??'pcs'))?:'pcs',
            'location'=>sanitize_text_field(wp_unslash($_POST['location']??'')),
            'minimum_stock'=>max(0,(float)($_POST['minimum_stock']??0)),
            'purchase_price'=>max(0,(float)($_POST['purchase_price']??0)),
            'selling_price'=>max(0,(float)($_POST['selling_price']??0)),
            'notes'=>sanitize_textarea_field(wp_unslash($_POST['notes']??'')),
            'updated_at'=>current_time('mysql'),
        ];
        if($id){
            $exists=(int)$wpdb->get_var($wpdb->prepare("SELECT id FROM {$t['parts']} WHERE id=%d",$id));
            if(!$exists) wp_die('Sparepart tidak ditemukan.');
            $ok=$wpdb->update($t['parts'],$data,['id'=>$id]);
            if($ok===false) wp_die('Gagal menyimpan sparepart: '.esc_html($wpdb->last_error));
            $message='Data sparepart berhasil diperbarui.';
        }else{
            $initial=max(0,(float)($_POST['initial_stock']??0));
            $data['current_stock']=0;
            $data['created_at']=current_time('mysql');
            $ok=$wpdb->insert($t['parts'],$data);
            if(!$ok) wp_die('Gagal menambah sparepart: '.esc_html($wpdb->last_error));
            $id=(int)$wpdb->insert_id;
            if($initial>0){
                $result=self::process_movement($id,'in',$initial,0,'Stok awal','Pembukaan stok',$data['purchase_price']);
                if(!$result['ok']) wp_die(esc_html($result['message']));
            }
            $message='Sparepart baru berhasil ditambahkan.';
        }
        self::redirect(self::mobile_url(['screen'=>'inventory']),$message);
    }

    public static function stock_move(){
        if(!self::can_manage()) wp_die('Akses admin/owner diperlukan.');
        check_admin_referer('egms_inventory_stock_move');
        $part_id=absint($_POST['part_id']??0);
        $type=sanitize_key($_POST['movement_type']??'');
        $qty=max(0,(float)($_POST['qty']??0));
        $case_id=absint($_POST['case_id']??0);
        $note=sanitize_textarea_field(wp_unslash($_POST['note']??''));
        $reference=sanitize_text_field(wp_unslash($_POST['reference']??''));
        $unit_cost=max(0,(float)($_POST['unit_cost']??0));
        if(!in_array($type,['in','out'],true) || $qty<=0) wp_die('Jenis transaksi dan jumlah stok tidak valid.');
        $result=self::process_movement($part_id,$type,$qty,$case_id,$note,$reference,$unit_cost);
        if(!$result['ok']) wp_die(esc_html($result['message']));
        if($case_id && $type==='out' && class_exists('EGMS_Estimate_Approval')) EGMS_Estimate_Approval::estimate_changed($case_id);
        $label=$type==='in'?'Stok masuk berhasil dicatat.':'Stok keluar berhasil dicatat.';
        self::redirect(self::mobile_url(['screen'=>'inventory']),$label);
    }

    public static function case_use(){
        $case_id=absint($_POST['case_id']??0);
        if(!self::can_use_case($case_id)) wp_die('Anda tidak memiliki akses memakai stok untuk PKB ini.');
        check_admin_referer('egms_inventory_case_use_'.$case_id);
        $part_id=absint($_POST['part_id']??0);
        $qty=max(0,(float)($_POST['qty']??0));
        $note=sanitize_textarea_field(wp_unslash($_POST['note']??''));
        if($qty<=0) wp_die('Jumlah pemakaian harus lebih dari nol.');
        $result=self::process_movement($part_id,'out',$qty,$case_id,$note,'Pemakaian PKB',0);
        if(!$result['ok']) wp_die(esc_html($result['message']));
        if(class_exists('EGMS_Estimate_Approval')) EGMS_Estimate_Approval::estimate_changed($case_id);
        self::redirect(self::mobile_url(['case_id'=>$case_id]),'Pemakaian sparepart berhasil dicatat dan stok otomatis berkurang.');
    }


    public static function add_external_part(){
        $case_id=absint($_POST['case_id']??0);
        if(!self::can_manage()) wp_die('Akses admin/owner diperlukan untuk menambahkan sparepart luar stok.');
        check_admin_referer('egms_inventory_add_external_part_'.$case_id);
        global $wpdb; $t=self::tables();
        $case_exists=(int)$wpdb->get_var($wpdb->prepare("SELECT id FROM {$t['cases']} WHERE id=%d",$case_id));
        if(!$case_exists) wp_die('PKB tidak ditemukan.');

        $description=sanitize_text_field(wp_unslash($_POST['description']??''));
        $qty=max(0.01,(float)($_POST['qty']??1));
        $unit=sanitize_text_field(wp_unslash($_POST['unit']??'pcs'))?:'pcs';
        $cost=max(0,(float)($_POST['cost_price']??0));
        $price=max(0,(float)($_POST['unit_price']??0));
        $source=sanitize_text_field(wp_unslash($_POST['source_reference']??''));
        $note=sanitize_textarea_field(wp_unslash($_POST['note']??''));
        if($description==='') wp_die('Nama sparepart wajib diisi.');

        $ok=$wpdb->insert($t['items'],[
            'case_id'=>$case_id,
            'item_type'=>'external_part',
            'description'=>$description,
            'qty'=>$qty,
            'unit'=>$unit,
            'cost_price'=>$cost,
            'unit_price'=>$price,
            'total'=>$qty*$price,
            'note'=>$note,
            'source_reference'=>$source,
            'created_by'=>wp_get_current_user()->display_name,
            'created_at'=>current_time('mysql')
        ]);
        if(!$ok) wp_die('Gagal menambahkan sparepart luar stok: '.esc_html($wpdb->last_error));
        $item_id=(int)$wpdb->insert_id;

        $wpdb->insert($wpdb->prefix.'egms_case_logs',[
            'case_id'=>$case_id,
            'status'=>'sparepart',
            'note'=>'Sparepart luar stok ditambahkan: '.$description.' sebanyak '.self::qty($qty).' '.$unit.'.',
            'actor'=>wp_get_current_user()->display_name,
            'created_at'=>current_time('mysql')
        ]);
        $wpdb->update($t['cases'],['updated_at'=>current_time('mysql')],['id'=>$case_id]);

        if(class_exists('EGMS_Cashier') && method_exists('EGMS_Cashier','sync_case_parts_from_case')){
            EGMS_Cashier::sync_case_parts_from_case($case_id);
        }

        if(class_exists('EGMS_Estimate_Approval')) EGMS_Estimate_Approval::estimate_changed($case_id);
        self::redirect(self::mobile_url(['case_id'=>$case_id]).'#egms-sparepart','Sparepart luar stok berhasil ditambahkan tanpa masuk database inventory.');
    }

    public static function update_external_part(){
        $case_id=absint($_POST['case_id']??0);
        $item_id=absint($_POST['item_id']??0);
        if(!self::can_manage()) wp_die('Akses admin/owner diperlukan untuk mengedit sparepart luar stok.');
        check_admin_referer('egms_inventory_update_external_part_'.$case_id.'_'.$item_id);
        global $wpdb; $t=self::tables();
        $item=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$t['items']} WHERE id=%d AND case_id=%d AND item_type='external_part'",$item_id,$case_id));
        if(!$item) wp_die('Sparepart luar stok tidak ditemukan.');

        $description=sanitize_text_field(wp_unslash($_POST['description']??''));
        $qty=max(0.01,(float)($_POST['qty']??1));
        $unit=sanitize_text_field(wp_unslash($_POST['unit']??'pcs'))?:'pcs';
        $cost=max(0,(float)($_POST['cost_price']??0));
        $price=max(0,(float)($_POST['unit_price']??0));
        $source=sanitize_text_field(wp_unslash($_POST['source_reference']??''));
        $note=sanitize_textarea_field(wp_unslash($_POST['note']??''));
        if($description==='') wp_die('Nama sparepart wajib diisi.');

        $ok=$wpdb->update($t['items'],[
            'description'=>$description,
            'qty'=>$qty,
            'unit'=>$unit,
            'cost_price'=>$cost,
            'unit_price'=>$price,
            'total'=>$qty*$price,
            'note'=>$note,
            'source_reference'=>$source,
        ],['id'=>$item_id,'case_id'=>$case_id,'item_type'=>'external_part']);
        if($ok===false) wp_die('Gagal memperbarui sparepart luar stok: '.esc_html($wpdb->last_error));

        $changes=[];
        if(abs((float)$item->unit_price-$price)>0.00001) $changes[]='harga customer '.self::money($item->unit_price).' → '.self::money($price);
        if(abs((float)$item->cost_price-$cost)>0.00001) $changes[]='modal '.self::money($item->cost_price).' → '.self::money($cost);
        if(abs((float)$item->qty-$qty)>0.00001) $changes[]='jumlah '.self::qty($item->qty).' → '.self::qty($qty).' '.$unit;
        $change_note=$changes?' ('.implode('; ',$changes).')':'';
        $wpdb->insert($wpdb->prefix.'egms_case_logs',[
            'case_id'=>$case_id,
            'status'=>'sparepart',
            'note'=>'Sparepart luar stok diperbarui: '.$description.$change_note.'.',
            'actor'=>wp_get_current_user()->display_name,
            'created_at'=>current_time('mysql')
        ]);
        $wpdb->update($t['cases'],['updated_at'=>current_time('mysql')],['id'=>$case_id]);

        if(class_exists('EGMS_Cashier') && method_exists('EGMS_Cashier','sync_case_parts_from_case')){
            EGMS_Cashier::sync_case_parts_from_case($case_id);
        }

        if(class_exists('EGMS_Estimate_Approval')) EGMS_Estimate_Approval::estimate_changed($case_id);
        self::redirect(self::mobile_url(['case_id'=>$case_id]).'#egms-sparepart','Sparepart luar stok berhasil diperbarui. Harga dan total nota ikut disinkronkan.');
    }

    public static function delete_external_part(){
        $case_id=absint($_POST['case_id']??0);
        $item_id=absint($_POST['item_id']??0);
        if(!self::can_manage()) wp_die('Akses admin/owner diperlukan untuk menghapus sparepart luar stok.');
        check_admin_referer('egms_inventory_delete_external_part_'.$case_id.'_'.$item_id);
        global $wpdb; $t=self::tables();
        $item=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$t['items']} WHERE id=%d AND case_id=%d AND item_type='external_part'",$item_id,$case_id));
        if(!$item) wp_die('Sparepart luar stok tidak ditemukan.');

        $ok=$wpdb->delete($t['items'],['id'=>$item_id,'case_id'=>$case_id,'item_type'=>'external_part']);
        if(!$ok) wp_die('Gagal menghapus sparepart luar stok.');

        if(class_exists('EGMS_Cashier') && method_exists('EGMS_Cashier','delete_synced_case_source')){
            EGMS_Cashier::delete_synced_case_source($case_id,'external_part',$item_id);
        }

        $wpdb->insert($wpdb->prefix.'egms_case_logs',[
            'case_id'=>$case_id,
            'status'=>'sparepart',
            'note'=>'Sparepart luar stok dihapus: '.$item->description.'.',
            'actor'=>wp_get_current_user()->display_name,
            'created_at'=>current_time('mysql')
        ]);
        $wpdb->update($t['cases'],['updated_at'=>current_time('mysql')],['id'=>$case_id]);
        if(class_exists('EGMS_Estimate_Approval')) EGMS_Estimate_Approval::estimate_changed($case_id);
        self::redirect(self::mobile_url(['case_id'=>$case_id]).'#egms-sparepart','Sparepart luar stok berhasil dihapus.');
    }

    public static function save_estimate(){
        $case_id=absint($_POST['case_id']??0);
        if(!self::can_manage()) wp_die('Akses admin/owner diperlukan untuk membuat estimasi.');
        check_admin_referer('egms_inventory_save_estimate_'.$case_id);
        global $wpdb; $t=self::tables();
        $case_exists=(int)$wpdb->get_var($wpdb->prepare("SELECT id FROM {$t['cases']} WHERE id=%d",$case_id));
        if(!$case_exists) wp_die('PKB tidak ditemukan.');
        $kind=sanitize_key($_POST['estimate_type']??'service');
        // Form baru tidak lagi membuat estimate_part yang menagih sparepart ganda.
        if(!in_array($kind,['service','other'],true)) wp_die('Sparepart masukkan melalui bagian Sparepart pada Biaya Pekerjaan.');
        $description=sanitize_text_field(wp_unslash($_POST['description']??''));
        $qty=max(0.01,(float)($_POST['qty']??1));
        $cost=max(0,(float)($_POST['cost_price']??0));
        $price=max(0,(float)($_POST['unit_price']??0));
        $note=sanitize_textarea_field(wp_unslash($_POST['note']??''));
        if($description==='') wp_die('Deskripsi estimasi wajib diisi.');
        $data=[
            'case_id'=>$case_id,
            'item_type'=>'estimate_'.$kind,
            'description'=>$description,
            'qty'=>$qty,
            'cost_price'=>$cost,
            'unit_price'=>$price,
            'total'=>$qty*$price,
            'note'=>$note,
            'created_at'=>current_time('mysql')
        ];
        $ok=$wpdb->insert($t['items'],$data);
        if(!$ok) wp_die('Gagal menyimpan estimasi: '.esc_html($wpdb->last_error));
        if(class_exists('EGMS_Estimate_Approval')) EGMS_Estimate_Approval::estimate_changed($case_id);
        $status=(string)$wpdb->get_var($wpdb->prepare("SELECT status FROM {$t['cases']} WHERE id=%d",$case_id));
        $wpdb->insert($wpdb->prefix.'egms_case_logs',[
            'case_id'=>$case_id,
            'status'=>'estimasi_biaya',
            'note'=>'Estimasi biaya ditambahkan: '.$description.' sebesar '.self::money($qty*$price).'.',
            'actor'=>wp_get_current_user()->display_name,
            'created_at'=>current_time('mysql')
        ]);
        $wpdb->update($t['cases'],['updated_at'=>current_time('mysql')],['id'=>$case_id]);
        self::redirect(self::mobile_url(['case_id'=>$case_id]),'Estimasi biaya berhasil ditambahkan.');
    }

    public static function delete_estimate(){
        $case_id=absint($_POST['case_id']??0);
        $item_id=absint($_POST['item_id']??0);
        if(!self::can_manage()) wp_die('Akses admin/owner diperlukan untuk menghapus estimasi.');
        check_admin_referer('egms_inventory_delete_estimate_'.$case_id.'_'.$item_id);
        global $wpdb; $t=self::tables();
        $item=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$t['items']} WHERE id=%d AND case_id=%d AND item_type LIKE 'estimate_%%'",$item_id,$case_id));
        if(!$item) wp_die('Item estimasi tidak ditemukan.');
        $ok=$wpdb->delete($t['items'],['id'=>$item_id,'case_id'=>$case_id]);
        if(!$ok) wp_die('Gagal menghapus estimasi.');
        if(class_exists('EGMS_Estimate_Approval')) EGMS_Estimate_Approval::estimate_changed($case_id);
        $wpdb->insert($wpdb->prefix.'egms_case_logs',[
            'case_id'=>$case_id,
            'status'=>'estimasi_biaya',
            'note'=>'Item estimasi dihapus: '.$item->description.'.',
            'actor'=>wp_get_current_user()->display_name,
            'created_at'=>current_time('mysql')
        ]);
        $wpdb->update($t['cases'],['updated_at'=>current_time('mysql')],['id'=>$case_id]);
        self::redirect(self::mobile_url(['case_id'=>$case_id]),'Item estimasi berhasil dihapus.');
    }

    private static function process_movement($part_id,$type,$qty,$case_id=0,$note='',$reference='',$unit_cost=0){
        global $wpdb; $t=self::tables();
        $part_id=absint($part_id); $case_id=absint($case_id); $qty=(float)$qty;
        if(!$part_id || $qty<=0) return ['ok'=>false,'message'=>'Sparepart atau jumlah tidak valid.'];
        $wpdb->query('START TRANSACTION');
        $part=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$t['parts']} WHERE id=%d AND is_active=1 FOR UPDATE",$part_id));
        if(!$part){$wpdb->query('ROLLBACK');return ['ok'=>false,'message'=>'Sparepart tidak ditemukan atau tidak aktif.'];}
        $before=(float)$part->current_stock;
        if($type==='out' && $qty>$before){$wpdb->query('ROLLBACK');return ['ok'=>false,'message'=>'Stok tidak cukup. Tersedia '.self::qty($before).' '.$part->unit.'.'];}
        $after=$type==='in'?$before+$qty:$before-$qty;
        $update=['current_stock'=>$after,'updated_at'=>current_time('mysql')];
        if($type==='in' && $unit_cost>0){
            // Rata-rata tertimbang, sejalan dengan alur Pembelian Supplier.
            $update['purchase_price']=$after>0
                ? (($before*(float)$part->purchase_price)+($qty*$unit_cost))/$after
                : $unit_cost;
        }
        $ok=$wpdb->update($t['parts'],$update,['id'=>$part_id]);
        if($ok===false){$error=$wpdb->last_error;$wpdb->query('ROLLBACK');return ['ok'=>false,'message'=>'Gagal memperbarui stok: '.$error];}
        $movement=[
            'part_id'=>$part_id,'case_id'=>$case_id?:null,'movement_type'=>$type,'qty'=>$qty,
            'stock_before'=>$before,'stock_after'=>$after,'unit_cost'=>$type==='in'&&$unit_cost>0?$unit_cost:(float)$part->purchase_price,
            'unit_price'=>(float)$part->selling_price,'reference'=>$reference,'note'=>$note,
            'actor'=>wp_get_current_user()->display_name,'created_at'=>current_time('mysql')
        ];
        $ok=$wpdb->insert($t['movements'],$movement);
        if(!$ok){$error=$wpdb->last_error;$wpdb->query('ROLLBACK');return ['ok'=>false,'message'=>'Gagal menyimpan riwayat stok: '.$error];}
        $movement_id=(int)$wpdb->insert_id;
        if($type==='out' && $case_id){
            $case_exists=(int)$wpdb->get_var($wpdb->prepare("SELECT id FROM {$t['cases']} WHERE id=%d",$case_id));
            if(!$case_exists){$wpdb->query('ROLLBACK');return ['ok'=>false,'message'=>'PKB tujuan tidak ditemukan.'];}
            $unit_price=(float)$part->selling_price;
            $item=[
                'case_id'=>$case_id,'item_type'=>'sparepart','description'=>$part->part_code.' - '.$part->name,
                'qty'=>$qty,'cost_price'=>(float)$movement['unit_cost'],'unit_price'=>$unit_price,'total'=>$qty*$unit_price,
                'note'=>'Terhubung stok EGMS #'.$movement_id.($note?' · '.$note:''),'created_at'=>current_time('mysql')
            ];
            $ok=$wpdb->insert($t['items'],$item);
            if(!$ok){$error=$wpdb->last_error;$wpdb->query('ROLLBACK');return ['ok'=>false,'message'=>'Gagal menghubungkan sparepart ke PKB: '.$error];}
        }
        $wpdb->query('COMMIT');
        return ['ok'=>true,'message'=>'Berhasil','movement_id'=>$movement_id,'stock_after'=>$after];
    }

    private static function summary($period='all'){
        global $wpdb; $t=self::tables();
        $summary=$wpdb->get_row("SELECT COUNT(*) total_sku,COALESCE(SUM(current_stock),0) total_units,COALESCE(SUM(CASE WHEN minimum_stock>0 AND current_stock<=minimum_stock THEN 1 ELSE 0 END),0) low_stock,COALESCE(SUM(current_stock*purchase_price),0) stock_value,COALESCE(SUM(current_stock*GREATEST(selling_price-purchase_price,0)),0) potential_profit FROM {$t['parts']} WHERE is_active=1");
        $period=(string)$period;
        $date_where=in_array($period,['30','90','365'],true)?' AND created_at >= DATE_SUB(NOW(), INTERVAL '.absint($period).' DAY)':'';
        $realized=$wpdb->get_row("SELECT COALESCE(SUM(CASE WHEN movement_type='out' AND case_id IS NOT NULL THEN qty*unit_price ELSE 0 END),0) realized_sales,COALESCE(SUM(CASE WHEN movement_type='out' AND case_id IS NOT NULL THEN qty*unit_cost ELSE 0 END),0) realized_cost,COALESCE(SUM(CASE WHEN movement_type='out' AND case_id IS NOT NULL THEN qty*(unit_price-unit_cost) ELSE 0 END),0) realized_profit FROM {$t['movements']} WHERE 1=1 {$date_where}");
        $item_date=in_array($period,['30','90','365'],true)?' AND created_at >= DATE_SUB(NOW(), INTERVAL '.absint($period).' DAY)':'';
        $external=$wpdb->get_row("SELECT COUNT(*) external_count,COALESCE(SUM(qty*unit_price),0) external_sales,COALESCE(SUM(qty*cost_price),0) external_cost,COALESCE(SUM(qty*(unit_price-cost_price)),0) external_profit FROM {$t['items']} WHERE item_type='external_part' {$item_date}");
        $summary->external_count=(int)($external->external_count??0);
        $summary->external_sales=(float)($external->external_sales??0);
        $summary->external_cost=(float)($external->external_cost??0);
        $summary->external_profit=(float)($external->external_profit??0);
        $summary->realized_sales=(float)($realized->realized_sales??0)+$summary->external_sales;
        $summary->realized_cost=(float)($realized->realized_cost??0)+$summary->external_cost;
        $summary->realized_profit=(float)($realized->realized_profit??0)+$summary->external_profit;
        return $summary;
    }

    public static function profit_summary($period='all'){
        return self::summary($period);
    }

    private static function parts($q='',$only_available=false){
        global $wpdb; $t=self::tables();
        $where='is_active=1'; $args=[];
        if($only_available) $where.=' AND current_stock>0';
        $q=trim((string)$q);
        if($q!==''){
            $like='%'.$wpdb->esc_like($q).'%';
            $where.=' AND (part_code LIKE %s OR name LIKE %s OR category LIKE %s OR brand LIKE %s OR location LIKE %s)';
            $args=array_fill(0,5,$like);
        }
        $sql="SELECT * FROM {$t['parts']} WHERE {$where} ORDER BY (minimum_stock>0 AND current_stock<=minimum_stock) DESC,name ASC";
        return $args?$wpdb->get_results($wpdb->prepare($sql,$args)):$wpdb->get_results($sql);
    }

    private static function cases(){
        global $wpdb; $t=self::tables();
        return $wpdb->get_results("SELECT c.id,c.case_code,v.plate_number,COALESCE(v.brand,'') brand,COALESCE(v.model,'') model FROM {$t['cases']} c LEFT JOIN {$t['vehicles']} v ON v.id=c.vehicle_id WHERE c.status NOT IN ('selesai','diserahkan','tidak_dapat_direpair') ORDER BY c.id DESC LIMIT 200");
    }

    private static function movements($limit=100,$part_id=0){
        global $wpdb; $t=self::tables();
        $where='1=1';$args=[];
        if($part_id){$where.=' AND m.part_id=%d';$args[]=$part_id;}
        $args[]=max(1,min(500,absint($limit)));
        $sql="SELECT m.*,p.part_code,p.name part_name,p.unit,c.case_code,v.plate_number
            FROM {$t['movements']} m
            LEFT JOIN {$t['parts']} p ON p.id=m.part_id
            LEFT JOIN {$t['cases']} c ON c.id=m.case_id
            LEFT JOIN {$t['vehicles']} v ON v.id=c.vehicle_id
            WHERE {$where} ORDER BY m.id DESC LIMIT %d";
        return $wpdb->get_results($wpdb->prepare($sql,$args));
    }

    public static function mobile($screen='inventory'){
        if(!self::can_view()){echo '<main class="egmsm-main"><section class="egmsm-card"><h2>Akses stok belum tersedia</h2></section></main>';return;}
        switch($screen){
            case 'inventory-new': self::mobile_part_form(0); break;
            case 'inventory-edit': self::mobile_part_form(absint($_GET['part_id']??0)); break;
            case 'inventory-in': self::mobile_move_form('in'); break;
            case 'inventory-out': self::mobile_move_form('out'); break;
            case 'inventory-history': self::mobile_history(); break;
            default: self::mobile_dashboard();
        }
    }

    private static function mobile_nav($active='inventory'){
        ?>
        <nav class="egmsm-role-nav egmsm-stock-nav">
            <?php if(current_user_can('egms_owner_access')):?><a href="<?php echo esc_url(self::mobile_url(['screen'=>'owner']));?>">Owner Dashboard</a><?php endif;?>
            <a href="<?php echo esc_url(self::mobile_url(['screen'=>'jobs']));?>">PKB</a>
            <?php if(self::can_manage()):?><a href="<?php echo esc_url(self::mobile_url(['screen'=>'returns']));?>">Garansi &amp; Kembali</a><?php endif;?>
            <a class="<?php echo $active==='inventory'?'active':'';?>" href="<?php echo esc_url(self::mobile_url(['screen'=>'inventory']));?>">Stok Sparepart</a>
            <?php if(self::can_manage()):?><a href="<?php echo esc_url(self::mobile_url(['screen'=>'suppliers']));?>">Supplier</a><a href="<?php echo esc_url(self::mobile_url(['screen'=>'purchases']));?>">Pembelian</a><a href="<?php echo esc_url(self::mobile_url(['screen'=>'cashier']));?>">Kasir</a><?php endif;?>
            <?php if($active==='history'):?><a class="active" href="<?php echo esc_url(self::mobile_url(['screen'=>'inventory-history']));?>">Riwayat Stok</a><?php endif;?>
        </nav><?php
    }

    private static function mobile_dashboard(){
        $q=isset($_GET['q'])?sanitize_text_field(wp_unslash($_GET['q'])):'';
        $s=self::summary();$parts=self::parts($q,false);$manage=self::can_manage();
        ?>
        <main class="egmsm-main egmsm-inventory-main egmsm-resource-dashboard">
            <?php self::mobile_nav('inventory');?>
            <section class="egmsm-stock-hero egmsm-resource-hero egmsm-resource-hero-inventory"><div><span>📦 INVENTORY</span><h1>Stok Sparepart</h1><p>Pantau stok, stok minimum, barang masuk, dan pemakaian untuk PKB.</p></div><?php if($manage):?><a class="egmsm-primary egmsm-link-button" href="<?php echo esc_url(self::mobile_url(['screen'=>'inventory-new']));?>">＋ Sparepart Baru</a><?php endif;?></section>
            <section class="egmsm-owner-summary egmsm-stock-summary egmsm-resource-kpis"><div><small>Total SKU</small><strong><?php echo (int)($s->total_sku??0);?></strong></div><div><small>Total Unit</small><strong><?php echo esc_html(self::qty($s->total_units??0));?></strong></div><div><small>Stok Menipis</small><strong><?php echo (int)($s->low_stock??0);?></strong></div><div><small>Nilai Stok</small><strong class="egmsm-stock-money"><?php echo esc_html(self::money($s->stock_value??0));?></strong></div><div><small>Potensi Keuntungan Stok</small><strong class="egmsm-stock-money"><?php echo esc_html(self::money($s->potential_profit??0));?></strong></div><div><small>Keuntungan Terealisasi</small><strong class="egmsm-stock-money"><?php echo esc_html(self::money($s->realized_profit??0));?></strong></div></section>
            <?php if($manage):?><section class="egmsm-stock-actions egmsm-resource-actions"><a href="<?php echo esc_url(self::mobile_url(['screen'=>'inventory-in']));?>">⬇️ Stok Masuk</a><a href="<?php echo esc_url(self::mobile_url(['screen'=>'inventory-out']));?>">⬆️ Stok Keluar</a><a href="<?php echo esc_url(self::mobile_url(['screen'=>'inventory-history']));?>">🧾 Riwayat</a></section><?php else:?><section class="egmsm-stock-actions"><a href="<?php echo esc_url(self::mobile_url(['screen'=>'inventory-history']));?>">🧾 Riwayat Pemakaian</a></section><?php endif;?>
            <section class="egmsm-card egmsm-search-card egmsm-resource-tools"><form method="get" action="<?php echo esc_url(home_url('/egms-mobile/'));?>" class="egmsm-search-form"><input type="hidden" name="screen" value="inventory"><input type="search" name="q" value="<?php echo esc_attr($q);?>" placeholder="Cari kode, nama, kategori, merek, atau lokasi"><button type="submit" class="egmsm-primary">🔎 Cari</button><?php if($q!==''):?><a class="egmsm-secondary" href="<?php echo esc_url(self::mobile_url(['screen'=>'inventory']));?>">Bersihkan</a><?php endif;?></form></section>
            <section class="egmsm-resource-list-wrap"><div class="egmsm-resource-list-head"><div><h2>Daftar Sparepart</h2><p>Pilih barang untuk mengubah data atau mencatat pergerakan stok.</p></div><span><?php echo count($parts);?> item</span></div><div class="egmsm-stock-list egmsm-resource-list"><?php if(!$parts):?><div class="egmsm-card egmsm-empty"><h3>Sparepart belum ditemukan</h3><p><?php echo $q!==''?'Coba kata pencarian lain.':'Tambahkan master sparepart pertama.';?></p></div><?php endif;?><?php foreach($parts as $p):$low=(float)$p->minimum_stock>0 && (float)$p->current_stock<=(float)$p->minimum_stock;?>
                <article class="egmsm-card egmsm-stock-card egmsm-resource-card <?php echo $low?'is-low':'';?>"><div class="egmsm-stock-card-head"><div><small><?php echo esc_html($p->part_code);?></small><h2><?php echo esc_html($p->name);?></h2><p><?php echo esc_html(trim(($p->brand?:'').' · '.($p->category?:'Tanpa kategori'),' ·'));?></p></div><span class="egmsm-stock-badge"><?php echo esc_html(self::qty($p->current_stock).' '.$p->unit);?></span></div><dl><div><dt>Minimum</dt><dd><?php echo esc_html(self::qty($p->minimum_stock).' '.$p->unit);?></dd></div><div><dt>Lokasi</dt><dd><?php echo esc_html($p->location?:'-');?></dd></div><div><dt>Harga beli</dt><dd><?php echo esc_html(self::money($p->purchase_price));?></dd></div><div><dt>Harga jual</dt><dd><?php echo esc_html(self::money($p->selling_price));?></dd></div><div><dt>Untung / unit</dt><dd><?php $profit=(float)$p->selling_price-(float)$p->purchase_price;echo esc_html(self::money($profit));?></dd></div><div><dt>Margin</dt><dd><?php echo (float)$p->selling_price>0?esc_html(number_format_i18n(($profit/(float)$p->selling_price)*100,1).'%'):'-';?></dd></div></dl><?php if($low):?><p class="egmsm-stock-warning">⚠️ Stok sudah menyentuh batas minimum.</p><?php endif;?><?php if($manage):?><div class="egmsm-action-row egmsm-resource-card-actions"><a class="egmsm-secondary" href="<?php echo esc_url(self::mobile_url(['screen'=>'inventory-edit','part_id'=>$p->id]));?>">✏️ Edit</a><a class="egmsm-secondary" href="<?php echo esc_url(self::mobile_url(['screen'=>'inventory-in','part_id'=>$p->id]));?>">＋ Masuk</a><a class="egmsm-secondary" href="<?php echo esc_url(self::mobile_url(['screen'=>'inventory-out','part_id'=>$p->id]));?>">− Keluar</a></div><?php endif;?></article>
            <?php endforeach;?></div></section>
        </main><?php
    }

    private static function mobile_part_form($id=0){
        if(!self::can_manage()){echo '<main class="egmsm-main"><section class="egmsm-card">Akses admin/owner diperlukan.</section></main>';return;}
        global $wpdb;$t=self::tables();
        $p=$id?$wpdb->get_row($wpdb->prepare("SELECT * FROM {$t['parts']} WHERE id=%d",$id)):null;
        if($id&&!$p){echo '<main class="egmsm-main"><section class="egmsm-card">Sparepart tidak ditemukan.</section></main>';return;}
        ?>
        <main class="egmsm-main egmsm-resource-form-page"><a class="egmsm-back" href="<?php echo esc_url(self::mobile_url(['screen'=>'inventory']));?>">← Kembali ke Stok</a><section class="egmsm-card egmsm-resource-form-card"><div class="egmsm-form-title"><div><h1><?php echo $p?'Edit Sparepart':'Sparepart Baru';?></h1><p>Lengkapi master barang dan batas minimum stok.</p></div><span class="egmsm-step">Inventory</span></div>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php'));?>" class="egmsm-form"><input type="hidden" name="action" value="egms_inventory_save_part"><input type="hidden" name="part_id" value="<?php echo esc_attr($id);?>"><input type="hidden" name="redirect_to" value="<?php echo esc_url(self::mobile_url(['screen'=>'inventory']));?>"><?php wp_nonce_field('egms_inventory_save_part');?>
        <div class="egmsm-form-grid"><label>Kode Sparepart<input name="part_code" value="<?php echo esc_attr($p->part_code??'');?>" placeholder="Kosongkan untuk kode otomatis"></label><label>Nama Sparepart *<input name="name" required value="<?php echo esc_attr($p->name??'');?>" placeholder="Contoh: Relay Omron G8HN"></label><label>Kategori<input name="category" list="egms-part-category" value="<?php echo esc_attr($p->category??'');?>" placeholder="IC / Relay / Sensor / Connector"><datalist id="egms-part-category"><option value="IC"><option value="Relay"><option value="Sensor"><option value="Connector"><option value="Komponen ECU"><option value="Komponen ABS"><option value="Komponen EPS"><option value="Chemical"><option value="Kabel"><option value="Lainnya"></datalist></label><label>Merek<input name="brand" value="<?php echo esc_attr($p->brand??'');?>" placeholder="Omron / Bosch / Denso"></label><label>Satuan<select name="unit"><?php foreach(['pcs','set','meter','liter','ml','tube','roll','box'] as $unit):?><option value="<?php echo esc_attr($unit);?>" <?php selected($p->unit??'pcs',$unit);?>><?php echo esc_html($unit);?></option><?php endforeach;?></select></label><label>Lokasi Rak<input name="location" value="<?php echo esc_attr($p->location??'');?>" placeholder="Contoh: Rak A2"></label><?php if(!$p):?><label>Stok Awal<input type="number" name="initial_stock" min="0" step="0.01" value="0"></label><?php endif;?><label>Stok Minimum<input type="number" name="minimum_stock" min="0" step="0.01" value="<?php echo esc_attr($p->minimum_stock??0);?>"></label><label>Harga Beli<input type="number" name="purchase_price" min="0" step="1" value="<?php echo esc_attr($p->purchase_price??0);?>"></label><label>Harga Jual<input type="number" name="selling_price" min="0" step="1" value="<?php echo esc_attr($p->selling_price??0);?>"></label></div><label>Catatan<textarea name="notes" rows="3" placeholder="Spesifikasi, kompatibilitas, supplier, dll."><?php echo esc_textarea($p->notes??'');?></textarea></label><button class="egmsm-primary" type="submit">Simpan Sparepart</button></form></section></main><?php
    }

    private static function mobile_move_form($type){
        if(!self::can_manage()){echo '<main class="egmsm-main"><section class="egmsm-card">Akses admin/owner diperlukan.</section></main>';return;}
        $is_in=$type==='in';$parts=self::parts('',!$is_in);$cases=self::cases();$selected=absint($_GET['part_id']??0);
        ?>
        <main class="egmsm-main"><a class="egmsm-back" href="<?php echo esc_url(self::mobile_url(['screen'=>'inventory']));?>">← Kembali ke Stok</a><section class="egmsm-card"><div class="egmsm-form-title"><div><h1><?php echo $is_in?'Stok Masuk':'Stok Keluar';?></h1><p><?php echo $is_in?'Catat pembelian atau penambahan stok.':'Catat pemakaian barang dan hubungkan ke PKB bila perlu.';?></p></div><span class="egmsm-step"><?php echo $is_in?'IN':'OUT';?></span></div>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php'));?>" class="egmsm-form"><input type="hidden" name="action" value="egms_inventory_stock_move"><input type="hidden" name="movement_type" value="<?php echo esc_attr($type);?>"><input type="hidden" name="redirect_to" value="<?php echo esc_url(self::mobile_url(['screen'=>'inventory']));?>"><?php wp_nonce_field('egms_inventory_stock_move');?>
        <label>Sparepart *<select name="part_id" required><option value="">Pilih sparepart</option><?php foreach($parts as $p):?><option value="<?php echo esc_attr($p->id);?>" <?php selected($selected,$p->id);?>><?php echo esc_html($p->part_code.' · '.$p->name.' ('.self::qty($p->current_stock).' '.$p->unit.')');?></option><?php endforeach;?></select></label><div class="egmsm-form-grid"><label>Jumlah *<input type="number" name="qty" min="0.01" step="0.01" required></label><?php if($is_in):?><label>Harga Beli per Unit<input type="number" name="unit_cost" min="0" step="1" placeholder="Opsional, memperbarui harga beli"></label><label>Supplier / Referensi<input name="reference" placeholder="Nama supplier / nomor nota"></label><?php else:?><label>Hubungkan ke PKB<select name="case_id"><option value="0">Tanpa PKB</option><?php foreach($cases as $c):?><option value="<?php echo esc_attr($c->id);?>"><?php echo esc_html($c->case_code.' · '.$c->plate_number.' · '.trim($c->brand.' '.$c->model));?></option><?php endforeach;?></select></label><label>Referensi<input name="reference" value="Pemakaian bengkel" placeholder="Pemakaian / retur / lainnya"></label><?php endif;?></div><label>Catatan<textarea name="note" rows="3" placeholder="Keterangan transaksi"></textarea></label><button class="egmsm-primary" type="submit"><?php echo $is_in?'Simpan Stok Masuk':'Simpan Stok Keluar';?></button></form></section></main><?php
    }

    private static function mobile_history(){
        $rows=self::movements(200);?>
        <main class="egmsm-main"><?php self::mobile_nav('history');?><section class="egmsm-stock-hero"><div><span>🧾 LEDGER</span><h1>Riwayat Stok</h1><p>Catatan setiap barang masuk dan keluar beserta pengguna dan PKB terkait.</p></div></section><section class="egmsm-card egmsm-stock-history"><?php if(!$rows):?><p>Belum ada transaksi stok.</p><?php endif;foreach($rows as $r):?><article><span class="egmsm-move-icon <?php echo $r->movement_type==='in'?'is-in':'is-out';?>"><?php echo $r->movement_type==='in'?'＋':'−';?></span><div><strong><?php echo esc_html($r->part_code.' · '.$r->part_name);?></strong><p><?php echo esc_html(($r->movement_type==='in'?'Masuk ':'Keluar ').self::qty($r->qty).' '.$r->unit.' · stok '.self::qty($r->stock_before).' → '.self::qty($r->stock_after));?></p><?php if($r->movement_type==='out' && $r->case_id):?><p class="egmsm-profit-line">Penjualan <?php echo esc_html(self::money((float)$r->qty*(float)$r->unit_price));?> · keuntungan <?php echo esc_html(self::money((float)$r->qty*((float)$r->unit_price-(float)$r->unit_cost)));?></p><?php endif;?><small><?php echo esc_html(trim(($r->case_code?($r->case_code.' '.$r->plate_number.' · '):'').($r->reference?:'').' · '.$r->actor.' · '.$r->created_at,' ·'));?></small><?php if($r->note):?><em><?php echo esc_html($r->note);?></em><?php endif;?></div></article><?php endforeach;?></section></main><?php
    }

    public static function mobile_case_panel($case_id){
        if(!self::can_view() || !self::can_use_case($case_id)) return;
        global $wpdb;$t=self::tables();
        $manage=self::can_manage();
        $used=$wpdb->get_results($wpdb->prepare("SELECT m.*,p.part_code,p.name part_name,p.unit FROM {$t['movements']} m LEFT JOIN {$t['parts']} p ON p.id=m.part_id WHERE m.case_id=%d AND m.movement_type='out' ORDER BY m.id ASC",$case_id));
        $external=$wpdb->get_results($wpdb->prepare("SELECT * FROM {$t['items']} WHERE case_id=%d AND item_type='external_part' ORDER BY id ASC",$case_id));
        $edit_external=null;
        $edit_external_id=$manage?absint($_GET['edit_external_part']??0):0;
        if($edit_external_id){
            $edit_external=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$t['items']} WHERE id=%d AND case_id=%d AND item_type='external_part'",$edit_external_id,$case_id));
        }
        $estimates=$wpdb->get_results($wpdb->prepare("SELECT * FROM {$t['items']} WHERE case_id=%d AND item_type LIKE 'estimate_%%' ORDER BY id ASC",$case_id));
        $parts=self::parts('',true);
        $used_total=0;$used_profit=0;
        foreach($used as $u){$used_total+=(float)$u->qty*(float)$u->unit_price;$used_profit+=(float)$u->qty*((float)$u->unit_price-(float)$u->unit_cost);}
        foreach($external as $u){$used_total+=(float)$u->qty*(float)$u->unit_price;$used_profit+=(float)$u->qty*((float)$u->unit_price-(float)$u->cost_price);}
        $estimate_total=0;$estimate_profit=0;
        foreach($estimates as $e){$estimate_total+=(float)$e->total;$estimate_profit+=(float)$e->qty*((float)$e->unit_price-(float)$e->cost_price);}
        $estimate_labels=['estimate_service'=>'Jasa','estimate_part'=>'Sparepart','estimate_other'=>'Lainnya'];
        ?>
        <section id="egms-sparepart" class="egmsm-card egmsm-case-parts">
            <div class="egmsm-info-head"><div><h2>Biaya Pekerjaan</h2><p>Satu tempat untuk rincian jasa dan sparepart. Biaya masuk ke pengajuan ACC digital; pemakaian stok tetap dicatat hanya saat barang benar-benar digunakan.</p></div><a class="egmsm-secondary" href="<?php echo esc_url(self::mobile_url(['screen'=>'inventory']));?>">Lihat Stok</a></div>
            <?php if($used || $external):?>
                <div class="egmsm-table-scroll"><table class="egmsm-cost-table"><thead><tr><th>Sparepart</th><th>Jumlah</th><th>Harga</th><th>Total</th><?php if($manage):?><th>Keuntungan</th><th>Aksi</th><?php endif;?></tr></thead><tbody>
                <?php foreach($used as $u):$line_total=(float)$u->qty*(float)$u->unit_price;$line_profit=(float)$u->qty*((float)$u->unit_price-(float)$u->unit_cost);?><tr><td><strong><?php echo esc_html($u->part_code.' · '.$u->part_name);?></strong><small><span class="egmsm-part-source is-stock">Stok Inventory</span> <?php echo esc_html($u->actor.' · '.wp_date('d/m/Y H:i',strtotime($u->created_at)));?></small><?php if($u->note):?><small><?php echo esc_html($u->note);?></small><?php endif;?></td><td><?php echo esc_html(self::qty($u->qty).' '.$u->unit);?></td><td><?php echo esc_html(self::money($u->unit_price));?></td><td><b><?php echo esc_html(self::money($line_total));?></b></td><?php if($manage):?><td><b><?php echo esc_html(self::money($line_profit));?></b><small>Modal <?php echo esc_html(self::money((float)$u->qty*(float)$u->unit_cost));?></small></td><td><span class="egmsm-muted-action">Terkunci stok</span></td><?php endif;?></tr><?php endforeach;?>
                <?php foreach($external as $u):$line_total=(float)$u->qty*(float)$u->unit_price;$line_profit=(float)$u->qty*((float)$u->unit_price-(float)$u->cost_price);?><tr class="is-external-part"><td><strong><?php echo esc_html($u->description);?></strong><small><span class="egmsm-part-source is-external">Di Luar Stok</span> <?php echo esc_html(trim(($u->source_reference?:'').($u->created_by?' · '.$u->created_by:'').' · '.wp_date('d/m/Y H:i',strtotime($u->created_at)),' ·'));?></small><?php if($u->note):?><small><?php echo esc_html($u->note);?></small><?php endif;?></td><td><?php echo esc_html(self::qty($u->qty).' '.($u->unit?:'pcs'));?></td><td><?php echo esc_html(self::money($u->unit_price));?></td><td><b><?php echo esc_html(self::money($line_total));?></b></td><?php if($manage):?><td><b><?php echo esc_html(self::money($line_profit));?></b><small>Modal <?php echo esc_html(self::money((float)$u->qty*(float)$u->cost_price));?></small></td><td><div class="egmsm-table-actions"><a class="egmsm-small-edit" href="<?php echo esc_url(self::mobile_url(['case_id'=>$case_id,'edit_external_part'=>$u->id]).'#egms-sparepart-edit');?>">Edit</a><form method="post" action="<?php echo esc_url(admin_url('admin-post.php'));?>" onsubmit="return confirm('Hapus sparepart luar stok ini dari PKB dan nota?');"><input type="hidden" name="action" value="egms_inventory_delete_external_part"><input type="hidden" name="case_id" value="<?php echo esc_attr($case_id);?>"><input type="hidden" name="item_id" value="<?php echo esc_attr($u->id);?>"><?php wp_nonce_field('egms_inventory_delete_external_part_'.$case_id.'_'.$u->id);?><button class="egmsm-small-danger" type="submit">Hapus</button></form></div></td><?php endif;?></tr><?php endforeach;?>
                </tbody><tfoot><tr><th colspan="3">Total Sparepart</th><th><?php echo esc_html(self::money($used_total));?></th><?php if($manage):?><th><?php echo esc_html(self::money($used_profit));?></th><th></th><?php endif;?></tr></tfoot></table></div>
            <?php else:?><p>Belum ada sparepart yang dicatat pada PKB ini.</p><?php endif;?>

            <?php if($manage && $edit_external):?>
                <div id="egms-sparepart-edit" class="egmsm-edit-external">
                    <div class="egmsm-edit-external-head"><div><h3>Edit Sparepart di Luar Stok</h3><p>Ubah harga, modal, jumlah, atau keterangan. Total penggunaan dan nota akan diperbarui otomatis.</p></div><a class="egmsm-edit-cancel" href="<?php echo esc_url(self::mobile_url(['case_id'=>$case_id]).'#egms-sparepart');?>">Tutup</a></div>
                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php'));?>" class="egmsm-form egmsm-external-part-form egmsm-external-edit-form">
                        <input type="hidden" name="action" value="egms_inventory_update_external_part"><input type="hidden" name="case_id" value="<?php echo esc_attr($case_id);?>"><input type="hidden" name="item_id" value="<?php echo esc_attr($edit_external->id);?>"><?php wp_nonce_field('egms_inventory_update_external_part_'.$case_id.'_'.$edit_external->id);?>
                        <label>Nama Sparepart / Bahan *<input name="description" required value="<?php echo esc_attr($edit_external->description);?>"></label>
                        <div class="egmsm-form-grid">
                            <label>Jumlah<input type="number" name="qty" min="0.01" step="0.01" value="<?php echo esc_attr($edit_external->qty);?>" required></label>
                            <label>Satuan<select name="unit"><?php $external_units=['pcs','set','botol','liter','ml','tube','kaleng','pack','meter','lainnya'];if($edit_external->unit && !in_array($edit_external->unit,$external_units,true))array_unshift($external_units,$edit_external->unit);foreach($external_units as $unit):?><option value="<?php echo esc_attr($unit);?>" <?php selected($edit_external->unit,$unit);?>><?php echo esc_html($unit);?></option><?php endforeach;?></select></label>
                            <label>Modal / unit <small>(internal)</small><input type="number" name="cost_price" min="0" step="1" value="<?php echo esc_attr($edit_external->cost_price);?>"></label>
                            <label>Harga ke customer / unit<input type="number" name="unit_price" min="0" step="1" value="<?php echo esc_attr($edit_external->unit_price);?>" required></label>
                            <label>Supplier / Referensi<input name="source_reference" value="<?php echo esc_attr($edit_external->source_reference);?>"></label>
                            <label>Keterangan<input name="note" value="<?php echo esc_attr($edit_external->note);?>"></label>
                        </div>
                        <div class="egmsm-edit-actions"><button class="egmsm-primary" type="submit">Simpan Perubahan</button><a class="egmsm-secondary egmsm-link-button" href="<?php echo esc_url(self::mobile_url(['case_id'=>$case_id]).'#egms-sparepart');?>">Batal</a></div>
                    </form>
                </div>
            <?php endif;?>

            <h3 class="egmsm-biaya-subhead">🔧 Sparepart Terpakai</h3>
            <div class="egmsm-part-entry-grid">
                <div class="egmsm-part-entry">
                    <h3>Ambil dari Stok Inventory</h3>
                    <p>Stok otomatis berkurang dan transaksi masuk riwayat inventory.</p>
                    <?php if($parts):?><form method="post" action="<?php echo esc_url(admin_url('admin-post.php'));?>" class="egmsm-form egmsm-case-part-form"><input type="hidden" name="action" value="egms_inventory_case_use"><input type="hidden" name="case_id" value="<?php echo esc_attr($case_id);?>"><?php wp_nonce_field('egms_inventory_case_use_'.$case_id);?><label>Pilih Sparepart<select name="part_id" required><option value="">Pilih stok</option><?php foreach($parts as $p):?><option value="<?php echo esc_attr($p->id);?>"><?php echo esc_html($p->part_code.' · '.$p->name.' ('.self::qty($p->current_stock).' '.$p->unit.')');?></option><?php endforeach;?></select></label><div class="egmsm-form-grid"><label>Jumlah<input type="number" name="qty" min="0.01" step="0.01" required></label><label>Keterangan<input name="note" placeholder="Contoh: Diganti saat repair"></label></div><button class="egmsm-primary" type="submit">Gunakan Sparepart Stok</button></form><?php else:?><p class="egmsm-stock-warning">Tidak ada stok tersedia. Admin dapat memakai form sparepart luar stok di bawah.</p><?php endif;?>
                </div>

                <?php if($manage):?><div class="egmsm-part-entry is-external">
                    <h3>Tambah Sparepart di Luar Stok</h3>
                    <p>Untuk oli, minyak rem, chemical, barang pembelian khusus, atau part yang tidak ingin disimpan di master inventory.</p>
                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php'));?>" class="egmsm-form egmsm-external-part-form"><input type="hidden" name="action" value="egms_inventory_add_external_part"><input type="hidden" name="case_id" value="<?php echo esc_attr($case_id);?>"><?php wp_nonce_field('egms_inventory_add_external_part_'.$case_id);?>
                        <label>Nama Sparepart / Bahan *<input name="description" required placeholder="Contoh: Minyak rem DOT 4 atau Master Rem Honda CR-V"></label>
                        <div class="egmsm-form-grid">
                            <label>Jumlah<input type="number" name="qty" min="0.01" step="0.01" value="1" required></label>
                            <label>Satuan<select name="unit"><?php foreach(['pcs','set','botol','liter','ml','tube','kaleng','pack','meter','lainnya'] as $unit):?><option value="<?php echo esc_attr($unit);?>"><?php echo esc_html($unit);?></option><?php endforeach;?></select></label>
                            <label>Modal / unit <small>(internal)</small><input type="number" name="cost_price" min="0" step="1" value="0"></label>
                            <label>Harga ke customer / unit<input type="number" name="unit_price" min="0" step="1" value="0" required></label>
                            <label>Supplier / Referensi<input name="source_reference" placeholder="Opsional: toko, supplier, nomor nota"></label>
                            <label>Keterangan<input name="note" placeholder="Contoh: Habis pakai / dibeli khusus unit ini"></label>
                        </div>
                        <button class="egmsm-secondary egmsm-external-submit" type="submit">＋ Tambahkan Tanpa Masuk Database Stok</button>
                    </form>
                    <p class="egmsm-external-note">Item tetap masuk riwayat PKB, QR customer, perhitungan keuntungan, dan nota. Stok inventory tidak berubah.</p>
                </div><?php endif;?>
            </div>
        </section>

        <section class="egmsm-card egmsm-case-estimate" id="egms-section-estimate">
            <div class="egmsm-info-head"><div><h2>Jasa & Biaya Lainnya</h2><p>Isi biaya jasa atau biaya tambahan di sini; sparepart cukup dicatat satu kali pada bagian Sparepart di atas.</p></div></div>
            <?php if(array_filter($estimates,static function($item){return $item->item_type==='estimate_part';})):?>
              <p class="egmsm-stock-warning">⚠️ Data lama: masih ada estimasi bertipe Sparepart. Periksa apakah barang tersebut juga ada di Sparepart Terpakai agar tidak tertagih dua kali. Hapus baris estimasi ganda bila perlu.</p>
            <?php endif;?>
            <div class="egmsm-biaya-total"><strong>Total Biaya Pekerjaan</strong><strong><?php echo esc_html(self::money($estimate_total+$used_total));?></strong></div>
            <p class="egmsm-estimate-note">Rincian di atas digabung untuk ACC digital. Jangan mencatat sparepart yang sama pada estimasi lama dan pemakaian aktual.</p>
            <?php if($estimates):?>
                <div class="egmsm-table-scroll"><table class="egmsm-cost-table"><thead><tr><th>Uraian</th><th>Qty</th><th>Harga</th><th>Total</th><?php if($manage):?><th>Keuntungan</th><th>Aksi</th><?php endif;?></tr></thead><tbody>
                <?php foreach($estimates as $e):$line_profit=(float)$e->qty*((float)$e->unit_price-(float)$e->cost_price);?><tr><td><strong><?php echo esc_html($e->description);?></strong><small><?php echo esc_html($estimate_labels[$e->item_type]??'Estimasi');?><?php echo $e->note?' · '.esc_html($e->note):'';?></small></td><td><?php echo esc_html(self::qty($e->qty));?></td><td><?php echo esc_html(self::money($e->unit_price));?></td><td><b><?php echo esc_html(self::money($e->total));?></b></td><?php if($manage):?><td><b><?php echo esc_html(self::money($line_profit));?></b><small>Modal <?php echo esc_html(self::money((float)$e->qty*(float)$e->cost_price));?></small></td><td><form method="post" action="<?php echo esc_url(admin_url('admin-post.php'));?>" onsubmit="return confirm('Hapus item estimasi ini?');"><input type="hidden" name="action" value="egms_inventory_delete_estimate"><input type="hidden" name="case_id" value="<?php echo esc_attr($case_id);?>"><input type="hidden" name="item_id" value="<?php echo esc_attr($e->id);?>"><?php wp_nonce_field('egms_inventory_delete_estimate_'.$case_id.'_'.$e->id);?><button class="egmsm-small-danger" type="submit">Hapus</button></form></td><?php endif;?></tr><?php endforeach;?>
                </tbody><tfoot><tr><th colspan="3">Total Estimasi</th><th><?php echo esc_html(self::money($estimate_total));?></th><?php if($manage):?><th><?php echo esc_html(self::money($estimate_profit));?></th><th></th><?php endif;?></tr></tfoot></table></div>
                <p class="egmsm-estimate-note">ACC digital memuat biaya jasa di sini beserta sparepart yang sudah dicatat. Perubahan setelah ACC harus diajukan ulang.</p>
            <?php else:?><p>Belum ada estimasi biaya pada PKB ini.</p><?php endif;?>
            <?php if($manage):?><form method="post" action="<?php echo esc_url(admin_url('admin-post.php'));?>" class="egmsm-form egmsm-estimate-form"><input type="hidden" name="action" value="egms_inventory_save_estimate"><input type="hidden" name="case_id" value="<?php echo esc_attr($case_id);?>"><?php wp_nonce_field('egms_inventory_save_estimate_'.$case_id);?><div class="egmsm-form-grid"><label>Jenis<select name="estimate_type"><option value="service">Jasa Perbaikan</option><option value="other">Biaya Lainnya</option></select></label><label>Uraian Kerusakan / Pekerjaan *<input name="description" required placeholder="Contoh: Repair ECU akibat korsleting"></label><label>Jumlah<input type="number" name="qty" min="0.01" step="0.01" value="1" required></label><label>Modal / unit <small>(internal)</small><input type="number" name="cost_price" min="0" step="1" value="0"></label><label>Harga ke customer / unit<input type="number" name="unit_price" min="0" step="1" value="0" required></label><label>Catatan<input name="note" placeholder="Contoh: Menunggu persetujuan customer"></label></div><button class="egmsm-primary" type="submit">＋ Tambahkan Estimasi</button></form><?php endif;?>
        </section><?php
    }

    public static function admin_page(){
        if(!self::can_manage()) wp_die('Akses admin/owner diperlukan.');
        $q=isset($_GET['q'])?sanitize_text_field(wp_unslash($_GET['q'])):'';
        $s=self::summary();$parts=self::parts($q,false);$moves=self::movements(30);$cases=self::cases();
        ?>
        <div class="wrap egms-wrap egms-inventory-admin"><h1>Stok Sparepart</h1><p>Master sparepart, stok minimum, barang masuk, dan pemakaian untuk PKB.</p>
        <?php if(!empty($_GET['egms_msg'])):?><div class="notice notice-success is-dismissible"><p><?php echo esc_html(wp_unslash($_GET['egms_msg']));?></p></div><?php endif;?>
        <div class="egms-owner-cards"><div><span>Total SKU</span><strong><?php echo (int)($s->total_sku??0);?></strong></div><div><span>Total Unit</span><strong><?php echo esc_html(self::qty($s->total_units??0));?></strong></div><div><span>Stok Menipis</span><strong><?php echo (int)($s->low_stock??0);?></strong></div><div><span>Nilai Stok</span><strong><?php echo esc_html(self::money($s->stock_value??0));?></strong></div><div><span>Potensi Keuntungan</span><strong><?php echo esc_html(self::money($s->potential_profit??0));?></strong></div><div><span>Keuntungan Terealisasi</span><strong><?php echo esc_html(self::money($s->realized_profit??0));?></strong></div></div>
        <div class="egms-inventory-admin-grid"><section class="egms-panel"><h2>Tambah Sparepart</h2><form method="post" action="<?php echo esc_url(admin_url('admin-post.php'));?>"><input type="hidden" name="action" value="egms_inventory_save_part"><input type="hidden" name="redirect_to" value="<?php echo esc_url(admin_url('admin.php?page=egms-inventory'));?>"><?php wp_nonce_field('egms_inventory_save_part');?><table class="form-table"><tr><th>Nama *</th><td><input class="regular-text" name="name" required></td></tr><tr><th>Kode</th><td><input name="part_code" placeholder="Otomatis bila kosong"></td></tr><tr><th>Kategori</th><td><input name="category"></td></tr><tr><th>Merek</th><td><input name="brand"></td></tr><tr><th>Satuan</th><td><select name="unit"><option>pcs</option><option>set</option><option>meter</option><option>liter</option><option>ml</option><option>tube</option><option>roll</option><option>box</option></select></td></tr><tr><th>Lokasi</th><td><input name="location"></td></tr><tr><th>Stok awal</th><td><input type="number" name="initial_stock" min="0" step="0.01" value="0"></td></tr><tr><th>Stok minimum</th><td><input type="number" name="minimum_stock" min="0" step="0.01" value="0"></td></tr><tr><th>Harga beli</th><td><input type="number" name="purchase_price" min="0" step="1" value="0"></td></tr><tr><th>Harga jual</th><td><input type="number" name="selling_price" min="0" step="1" value="0"></td></tr></table><button class="button button-primary">Simpan Sparepart</button></form></section>
        <section class="egms-panel"><h2>Transaksi Stok</h2><form method="post" action="<?php echo esc_url(admin_url('admin-post.php'));?>"><input type="hidden" name="action" value="egms_inventory_stock_move"><input type="hidden" name="redirect_to" value="<?php echo esc_url(admin_url('admin.php?page=egms-inventory'));?>"><?php wp_nonce_field('egms_inventory_stock_move');?><table class="form-table"><tr><th>Jenis</th><td><select name="movement_type"><option value="in">Stok Masuk</option><option value="out">Stok Keluar</option></select></td></tr><tr><th>Sparepart</th><td><select name="part_id" required><option value="">Pilih</option><?php foreach($parts as $p):?><option value="<?php echo esc_attr($p->id);?>"><?php echo esc_html($p->part_code.' · '.$p->name.' ('.self::qty($p->current_stock).' '.$p->unit.')');?></option><?php endforeach;?></select></td></tr><tr><th>Jumlah</th><td><input type="number" name="qty" min="0.01" step="0.01" required></td></tr><tr><th>PKB (opsional)</th><td><select name="case_id"><option value="0">Tanpa PKB</option><?php foreach($cases as $c):?><option value="<?php echo esc_attr($c->id);?>"><?php echo esc_html($c->case_code.' · '.$c->plate_number);?></option><?php endforeach;?></select></td></tr><tr><th>Harga beli/unit</th><td><input type="number" name="unit_cost" min="0" step="1"></td></tr><tr><th>Referensi</th><td><input name="reference"></td></tr><tr><th>Catatan</th><td><textarea name="note"></textarea></td></tr></table><button class="button button-primary">Simpan Transaksi</button></form></section></div>
        <section class="egms-panel"><form method="get"><input type="hidden" name="page" value="egms-inventory"><input type="search" name="q" value="<?php echo esc_attr($q);?>" placeholder="Cari sparepart"><button class="button">Cari</button></form><h2>Daftar Sparepart</h2><div class="egms-owner-table"><table class="widefat striped"><thead><tr><th>Kode</th><th>Nama</th><th>Kategori</th><th>Lokasi</th><th>Stok</th><th>Minimum</th><th>Harga Beli</th><th>Harga Jual</th><th>Untung/Unit</th><th>Margin</th></tr></thead><tbody><?php if(!$parts):?><tr><td colspan="10">Belum ada sparepart.</td></tr><?php endif;foreach($parts as $p):$profit=(float)$p->selling_price-(float)$p->purchase_price;$margin=(float)$p->selling_price>0?($profit/(float)$p->selling_price)*100:0;?><tr class="<?php echo ((float)$p->minimum_stock>0 && (float)$p->current_stock<=(float)$p->minimum_stock)?'egms-low-stock-row':'';?>"><td><?php echo esc_html($p->part_code);?></td><td><b><?php echo esc_html($p->name);?></b><br><small><?php echo esc_html($p->brand);?></small></td><td><?php echo esc_html($p->category);?></td><td><?php echo esc_html($p->location);?></td><td><b><?php echo esc_html(self::qty($p->current_stock).' '.$p->unit);?></b></td><td><?php echo esc_html(self::qty($p->minimum_stock));?></td><td><?php echo esc_html(self::money($p->purchase_price));?></td><td><?php echo esc_html(self::money($p->selling_price));?></td><td><b><?php echo esc_html(self::money($profit));?></b></td><td><?php echo esc_html(number_format_i18n($margin,1).'%');?></td></tr><?php endforeach;?></tbody></table></div></section>
        <section class="egms-panel"><h2>30 Transaksi Terakhir</h2><div class="egms-owner-table"><table class="widefat striped"><thead><tr><th>Waktu</th><th>Sparepart</th><th>Jenis</th><th>Jumlah</th><th>Stok</th><th>PKB</th><th>Pengguna</th></tr></thead><tbody><?php if(!$moves):?><tr><td colspan="7">Belum ada transaksi.</td></tr><?php endif;foreach($moves as $m):?><tr><td><?php echo esc_html($m->created_at);?></td><td><?php echo esc_html($m->part_code.' · '.$m->part_name);?></td><td><?php echo $m->movement_type==='in'?'Masuk':'Keluar';?></td><td><?php echo esc_html(self::qty($m->qty).' '.$m->unit);?></td><td><?php echo esc_html(self::qty($m->stock_before).' → '.self::qty($m->stock_after));?></td><td><?php echo esc_html($m->case_code?:'-');?></td><td><?php echo esc_html($m->actor);?></td></tr><?php endforeach;?></tbody></table></div></section></div><?php
    }
}
