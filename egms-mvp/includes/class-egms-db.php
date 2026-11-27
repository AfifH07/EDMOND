<?php
if (!defined('ABSPATH')) exit;
class EGMS_DB {
    public static function tables() {
        global $wpdb;
        return [
            'customers'=>$wpdb->prefix.'egms_customers','vehicles'=>$wpdb->prefix.'egms_vehicles',
            'cases'=>$wpdb->prefix.'egms_cases','logs'=>$wpdb->prefix.'egms_case_logs','media'=>$wpdb->prefix.'egms_case_media',
            'checks'=>$wpdb->prefix.'egms_case_checks','items'=>$wpdb->prefix.'egms_case_items',
            'parts'=>$wpdb->prefix.'egms_parts','stock_movements'=>$wpdb->prefix.'egms_stock_movements',
            'qr_tokens'=>$wpdb->prefix.'egms_case_qr_tokens',
            'returns'=>$wpdb->prefix.'egms_warranty_returns'
        ];
    }
    public static function activate() {
        global $wpdb; $charset=$wpdb->get_charset_collate(); $t=self::tables();
        require_once ABSPATH.'wp-admin/includes/upgrade.php';
        dbDelta("CREATE TABLE {$t['customers']} (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,customer_code VARCHAR(30) NOT NULL,name VARCHAR(150) NOT NULL,customer_type VARCHAR(30) NOT NULL DEFAULT 'perorangan',workshop_name VARCHAR(150) NULL,whatsapp VARCHAR(50) NULL,address TEXT NULL,notes TEXT NULL,created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,PRIMARY KEY(id),UNIQUE KEY customer_code(customer_code)) $charset;");
        dbDelta("CREATE TABLE {$t['vehicles']} (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,vehicle_code VARCHAR(30) NOT NULL,customer_id BIGINT UNSIGNED NOT NULL,plate_number VARCHAR(30) NOT NULL,brand VARCHAR(80) NULL,model VARCHAR(100) NULL,year VARCHAR(10) NULL,transmission VARCHAR(50) NULL,vin VARCHAR(100) NULL,engine_number VARCHAR(100) NULL,color VARCHAR(50) NULL,created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,PRIMARY KEY(id),UNIQUE KEY vehicle_code(vehicle_code),KEY customer_id(customer_id),KEY plate_number(plate_number)) $charset;");
        dbDelta("CREATE TABLE {$t['cases']} (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,case_code VARCHAR(30) NOT NULL,customer_id BIGINT UNSIGNED NOT NULL,vehicle_id BIGINT UNSIGNED NOT NULL,intake_date DATE NOT NULL,due_date DATE NULL,completion_date DATE NULL,technician VARCHAR(100) NULL,odometer VARCHAR(30) NULL,system_type VARCHAR(80) NULL,module_vendor VARCHAR(80) NULL,module_code VARCHAR(80) NULL,complaint TEXT NULL,initial_findings TEXT NULL,diagnosis TEXT NULL,repair_actions TEXT NULL,testing_notes TEXT NULL,qc_notes TEXT NULL,internal_notes TEXT NULL,estimated_days VARCHAR(30) NULL,status VARCHAR(50) NOT NULL DEFAULT 'data_belum_lengkap',priority VARCHAR(20) NOT NULL DEFAULT 'normal',approval_status VARCHAR(30) NOT NULL DEFAULT 'belum_diajukan',approval_note TEXT NULL,approval_at DATETIME NULL,result_status VARCHAR(50) NULL,result_notes TEXT NULL,warranty_days INT NOT NULL DEFAULT 0,warranty_until DATE NULL,handover_at DATETIME NULL,created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,PRIMARY KEY(id),UNIQUE KEY case_code(case_code),KEY customer_id(customer_id),KEY vehicle_id(vehicle_id),KEY status(status),KEY intake_date(intake_date),KEY due_date(due_date),KEY technician_status(technician,status),KEY status_due(status,due_date),KEY updated_at(updated_at),KEY approval_status(approval_status)) $charset;");
        dbDelta("CREATE TABLE {$t['logs']} (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,case_id BIGINT UNSIGNED NOT NULL,status VARCHAR(50) NULL,note TEXT NULL,actor VARCHAR(100) NULL,created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,PRIMARY KEY(id),KEY case_id(case_id)) $charset;");
        dbDelta("CREATE TABLE {$t['media']} (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,case_id BIGINT UNSIGNED NOT NULL,file_url TEXT NOT NULL,file_type VARCHAR(80) NULL,category VARCHAR(50) NULL,caption VARCHAR(255) NULL,uploaded_by VARCHAR(100) NULL,created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,PRIMARY KEY(id),KEY case_id(case_id)) $charset;");
        dbDelta("CREATE TABLE {$t['checks']} (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,case_id BIGINT UNSIGNED NOT NULL,section VARCHAR(50) NOT NULL,item_name VARCHAR(180) NOT NULL,result VARCHAR(30) NOT NULL DEFAULT 'belum_dicek',note TEXT NULL,updated_by VARCHAR(100) NULL,updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,PRIMARY KEY(id),KEY case_id(case_id),KEY section(section)) $charset;");
        dbDelta("CREATE TABLE {$t['items']} (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,case_id BIGINT UNSIGNED NOT NULL,item_type VARCHAR(30) NOT NULL DEFAULT 'jasa',description VARCHAR(200) NOT NULL,qty DECIMAL(12,2) NOT NULL DEFAULT 1,unit VARCHAR(30) NOT NULL DEFAULT 'pcs',cost_price DECIMAL(18,2) NOT NULL DEFAULT 0,unit_price DECIMAL(18,2) NOT NULL DEFAULT 0,total DECIMAL(18,2) NOT NULL DEFAULT 0,note TEXT NULL,source_reference VARCHAR(150) NULL,created_by VARCHAR(100) NULL,created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,PRIMARY KEY(id),KEY case_id(case_id),KEY item_type(item_type)) $charset;");
        dbDelta("CREATE TABLE {$t['parts']} (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,part_code VARCHAR(40) NOT NULL,name VARCHAR(180) NOT NULL,category VARCHAR(100) NULL,brand VARCHAR(100) NULL,unit VARCHAR(30) NOT NULL DEFAULT 'pcs',location VARCHAR(100) NULL,minimum_stock DECIMAL(12,2) NOT NULL DEFAULT 0,current_stock DECIMAL(12,2) NOT NULL DEFAULT 0,purchase_price DECIMAL(18,2) NOT NULL DEFAULT 0,selling_price DECIMAL(18,2) NOT NULL DEFAULT 0,notes TEXT NULL,is_active TINYINT(1) NOT NULL DEFAULT 1,created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,PRIMARY KEY(id),UNIQUE KEY part_code(part_code),KEY name(name),KEY category(category),KEY stock_alert(current_stock,minimum_stock)) $charset;");
        dbDelta("CREATE TABLE {$t['stock_movements']} (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,part_id BIGINT UNSIGNED NOT NULL,case_id BIGINT UNSIGNED NULL,movement_type VARCHAR(30) NOT NULL,qty DECIMAL(12,2) NOT NULL DEFAULT 0,stock_before DECIMAL(12,2) NOT NULL DEFAULT 0,stock_after DECIMAL(12,2) NOT NULL DEFAULT 0,unit_cost DECIMAL(18,2) NOT NULL DEFAULT 0,unit_price DECIMAL(18,2) NOT NULL DEFAULT 0,reference VARCHAR(150) NULL,note TEXT NULL,actor VARCHAR(100) NULL,created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,PRIMARY KEY(id),KEY part_id(part_id),KEY case_id(case_id),KEY movement_type(movement_type),KEY created_at(created_at)) $charset;");
        dbDelta("CREATE TABLE {$t['qr_tokens']} (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,case_id BIGINT UNSIGNED NOT NULL,token VARCHAR(64) NOT NULL,scan_count BIGINT UNSIGNED NOT NULL DEFAULT 0,last_scanned_at DATETIME NULL,created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,PRIMARY KEY(id),UNIQUE KEY case_id(case_id),UNIQUE KEY token(token),KEY last_scanned_at(last_scanned_at)) $charset;");
        self::ensure_case_columns();
        self::ensure_vehicle_columns();
        self::ensure_item_columns();
        self::seed_case_0001();
        self::migrate_v040_checklists();
    }

    /** Validate required columns after an upgrade before committing schema version. */
    public static function required_columns_ready() {
        global $wpdb;
        $t=self::tables();
        foreach (['year','transmission','vin','engine_number','color'] as $col) {
            if (!$wpdb->get_var($wpdb->prepare("SHOW COLUMNS FROM {$t['vehicles']} LIKE %s", $col))) return false;
        }
        return true;
    }

    private static function ensure_case_columns(){
        global $wpdb; $t=self::tables();
        // Repair installations upgraded from older EGMS versions. Some sites have
        // a partial cases table because dbDelta does not always add every column.
        $required=[
            'due_date'=>"DATE NULL AFTER intake_date",
            'completion_date'=>"DATE NULL AFTER due_date",
            'technician'=>"VARCHAR(100) NULL AFTER completion_date",
            'odometer'=>"VARCHAR(30) NULL AFTER technician",
            'system_type'=>"VARCHAR(80) NULL AFTER odometer",
            'module_vendor'=>"VARCHAR(80) NULL AFTER system_type",
            'module_code'=>"VARCHAR(80) NULL AFTER module_vendor",
            'complaint'=>"TEXT NULL AFTER module_code",
            'initial_findings'=>"TEXT NULL AFTER complaint",
            'diagnosis'=>"TEXT NULL AFTER initial_findings",
            'repair_actions'=>"TEXT NULL AFTER diagnosis",
            'testing_notes'=>"TEXT NULL AFTER repair_actions",
            'qc_notes'=>"TEXT NULL AFTER testing_notes",
            'internal_notes'=>"TEXT NULL AFTER qc_notes",
            'estimated_days'=>"VARCHAR(30) NULL AFTER internal_notes",
            'status'=>"VARCHAR(50) NOT NULL DEFAULT 'data_belum_lengkap' AFTER estimated_days",
            'priority'=>"VARCHAR(20) NOT NULL DEFAULT 'normal' AFTER status",
            'approval_status'=>"VARCHAR(30) NOT NULL DEFAULT 'belum_diajukan' AFTER priority",
            'approval_note'=>"TEXT NULL AFTER approval_status",
            'approval_at'=>"DATETIME NULL AFTER approval_note",
            'result_status'=>"VARCHAR(50) NULL AFTER approval_at",
            'result_notes'=>"TEXT NULL AFTER result_status",
            'warranty_days'=>"INT NOT NULL DEFAULT 0 AFTER result_notes",
            'warranty_until'=>"DATE NULL AFTER warranty_days",
            'handover_at'=>"DATETIME NULL AFTER warranty_until",
            'created_at'=>"DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP AFTER handover_at",
            'updated_at'=>"DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP AFTER created_at"
        ];
        foreach($required as $column=>$definition){
            $exists=$wpdb->get_var($wpdb->prepare("SHOW COLUMNS FROM {$t['cases']} LIKE %s",$column));
            if(!$exists){
                $wpdb->query("ALTER TABLE {$t['cases']} ADD COLUMN `{$column}` {$definition}");
            }
        }
    }

    private static function ensure_vehicle_columns(){
        global $wpdb; $t=self::tables();
        // Repair installations upgraded from older EGMS versions where the
        // vehicle table did not yet contain all identity fields.
        $required=[
            'year'=>"VARCHAR(10) NULL AFTER model",
            'transmission'=>"VARCHAR(50) NULL AFTER year",
            'vin'=>"VARCHAR(100) NULL AFTER transmission",
            'engine_number'=>"VARCHAR(100) NULL AFTER vin",
            'color'=>"VARCHAR(50) NULL AFTER engine_number"
        ];
        foreach($required as $column=>$definition){
            $exists=$wpdb->get_var($wpdb->prepare("SHOW COLUMNS FROM {$t['vehicles']} LIKE %s",$column));
            if(!$exists){
                $wpdb->query("ALTER TABLE {$t['vehicles']} ADD COLUMN `{$column}` {$definition}");
            }
        }
    }

    private static function ensure_item_columns(){
        global $wpdb; $t=self::tables();
        $required=[
            'unit'=>"VARCHAR(30) NOT NULL DEFAULT 'pcs' AFTER qty",
            'cost_price'=>"DECIMAL(18,2) NOT NULL DEFAULT 0 AFTER unit",
            'source_reference'=>"VARCHAR(150) NULL AFTER note",
            'created_by'=>"VARCHAR(100) NULL AFTER source_reference"
        ];
        foreach($required as $column=>$definition){
            $exists=$wpdb->get_var($wpdb->prepare("SHOW COLUMNS FROM {$t['items']} LIKE %s",$column));
            if(!$exists) $wpdb->query("ALTER TABLE {$t['items']} ADD COLUMN `{$column}` {$definition}");
        }
        $index=$wpdb->get_var("SHOW INDEX FROM {$t['items']} WHERE Key_name='item_type'");
        if(!$index) $wpdb->query("ALTER TABLE {$t['items']} ADD KEY item_type (item_type)");
    }

    private static function seed_case_0001() {
        global $wpdb; $t=self::tables();
        $existing=(int)$wpdb->get_var($wpdb->prepare("SELECT id FROM {$t['cases']} WHERE case_code=%s",'CASE-0001'));
        if ($existing) { self::seed_checks($existing); return; }
        $cid=(int)$wpdb->get_var($wpdb->prepare("SELECT id FROM {$t['customers']} WHERE customer_code=%s",'CUS-0001'));
        if(!$cid){$wpdb->insert($t['customers'],['customer_code'=>'CUS-0001','name'=>'Bapak Nata','customer_type'=>'belum_ditentukan','whatsapp'=>'12345','notes'=>'Data awal proyek EGMS.']);$cid=(int)$wpdb->insert_id;}
        $vid=(int)$wpdb->get_var($wpdb->prepare("SELECT id FROM {$t['vehicles']} WHERE vehicle_code=%s",'VEH-0001'));
        if(!$vid){$wpdb->insert($t['vehicles'],['vehicle_code'=>'VEH-0001','customer_id'=>$cid,'plate_number'=>'L 1564 ACG','brand'=>'Toyota','model'=>'Avanza FWD','year'=>'2022','transmission'=>'CVT / Matic']);$vid=(int)$wpdb->insert_id;}
        $wpdb->insert($t['cases'],['case_code'=>'CASE-0001','customer_id'=>$cid,'vehicle_id'=>$vid,'intake_date'=>'2026-07-20','due_date'=>'2026-07-25','technician'=>'Faruq','system_type'=>'ABS','module_vendor'=>'ADVICS','module_code'=>'XF','complaint'=>'Lampu indikator ABS menyala.','initial_findings'=>'Modul pernah direpair, kemasukan air, terjadi korsleting, dan terdapat bekas pekerjaan pada PCB.','estimated_days'=>'4-5 hari','status'=>'sedang_repair','priority'=>'tinggi']);
        $case=(int)$wpdb->insert_id;
        $wpdb->insert($t['logs'],['case_id'=>$case,'status'=>'sedang_repair','note'=>'CASE-0001 dibuat otomatis saat aktivasi plugin.','actor'=>'System']);
        self::seed_checks($case);
    }
    private static function seed_checks($case_id){
        global $wpdb;$t=self::tables();
        if((int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$t['checks']} WHERE case_id=%d",$case_id)))return;
        $items=['visual'=>['Kondisi kabel/harness','Bekas air atau korosi','Bekas pembongkaran/repair','Kode dan part number modul'],'diagnosis'=>['Komunikasi scanner','Baca DTC','Simpan freeze frame','Periksa live data'],'testing'=>['Clear DTC','Scan ulang','Komunikasi modul','Road test'],'qc'=>['Modul terpasang aman','Soket terkunci','Tidak ada DTC aktif','Dokumentasi sesudah repair','Catatan garansi lengkap']];
        foreach($items as $section=>$names)foreach($names as $name)$wpdb->insert($t['checks'],['case_id'=>$case_id,'section'=>$section,'item_name'=>$name]);
    }

    private static function migrate_v040_checklists(){
        global $wpdb; $t=self::tables();
        $removed=[
            'Tegangan aki','Sekring ABS','Soket modul ABS','Ground',
            'Power supply modul','Ground modul','Jaringan CAN','Sensor roda',
            'Lampu indikator ABS','Aktivasi ABS'
        ];
        $placeholders=implode(',',array_fill(0,count($removed),'%s'));
        $wpdb->query($wpdb->prepare("DELETE FROM {$t['checks']} WHERE item_name IN ($placeholders)",$removed));
    }
    public static function ensure_case_checks($case_id){self::seed_checks($case_id);}
    public static function next_code($key,$prefix){global $wpdb;$t=self::tables();$max=(int)$wpdb->get_var("SELECT MAX(id) FROM {$t[$key]}");return sprintf('%s-%04d',$prefix,$max+1);}
}
