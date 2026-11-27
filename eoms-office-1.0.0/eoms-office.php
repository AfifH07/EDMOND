<?php
/**
 * Plugin Name: EOMS - Edmond Office Management System
 * Description: EOMS v1.8.3 - Galeri Selfie Absensi + navigasi Back aman + Bonus Absensi mulai 1 September 2026.
 * Version: 1.8.3
 * Author: Edmond Auto Garage
 */
if (!defined('ABSPATH')) exit;

define('EOMS_VERSION','1.8.3');
define('EOMS_URL',plugin_dir_url(__FILE__));

class EOMS_Office {
    const META_ACCESS='eoms_access';
    const META_EMPLOYEE_ID='eoms_employee_id';
    const ATTENDANCE_BONUS_EFFECTIVE_DATE='2026-09-01';

    public static function init(){
        register_activation_hook(__FILE__,[__CLASS__,'activate']);
        add_action('admin_menu',[__CLASS__,'admin_menu']);
        add_action('admin_enqueue_scripts',[__CLASS__,'admin_assets']);
        add_action('wp_enqueue_scripts',[__CLASS__,'front_assets']);
        add_action('plugins_loaded',[__CLASS__,'maybe_upgrade']);
        add_shortcode('eoms_mobile',[__CLASS__,'shortcode_mobile']);
        add_action('admin_post_eoms_save_employee',[__CLASS__,'save_employee']);
        add_action('admin_post_eoms_delete_employee',[__CLASS__,'delete_employee']);
        add_action('admin_post_eoms_save_access',[__CLASS__,'save_access']);
        add_action('admin_post_eoms_submit_attendance',[__CLASS__,'submit_attendance']);
        add_action('admin_post_eoms_save_geofence',[__CLASS__,'save_geofence']);
        add_action('admin_post_eoms_submit_leave',[__CLASS__,'submit_leave']);
        add_action('admin_post_eoms_review_leave',[__CLASS__,'review_leave']);
        add_action('admin_post_eoms_cancel_leave',[__CLASS__,'cancel_leave']);
        add_action('admin_post_eoms_submit_cash_advance',[__CLASS__,'submit_cash_advance']);
        add_action('admin_post_eoms_review_cash_advance',[__CLASS__,'review_cash_advance']);
        add_action('admin_post_eoms_disburse_cash_advance',[__CLASS__,'disburse_cash_advance']);
        add_action('admin_post_eoms_record_cash_payment',[__CLASS__,'record_cash_payment']);
        add_action('admin_post_eoms_cancel_cash_advance',[__CLASS__,'cancel_cash_advance']);
        add_action('admin_post_eoms_generate_payroll',[__CLASS__,'generate_payroll']);
        add_action('admin_post_eoms_save_payroll',[__CLASS__,'save_payroll']);
        add_action('admin_post_eoms_approve_payroll',[__CLASS__,'approve_payroll']);
        add_action('admin_post_eoms_mark_payroll_paid',[__CLASS__,'mark_payroll_paid']);
        add_action('admin_post_eoms_export_payroll',[__CLASS__,'export_payroll']);
    }

    public static function table(){ global $wpdb; return $wpdb->prefix.'eoms_employees'; }
    public static function attendance_table(){ global $wpdb; return $wpdb->prefix.'eoms_attendance'; }
    public static function leave_table(){ global $wpdb; return $wpdb->prefix.'eoms_leave_requests'; }
    public static function cash_table(){ global $wpdb; return $wpdb->prefix.'eoms_cash_advances'; }
    public static function cash_payment_table(){ global $wpdb; return $wpdb->prefix.'eoms_cash_advance_payments'; }
    public static function payroll_table(){ global $wpdb; return $wpdb->prefix.'eoms_payroll'; }

    public static function activate(){
        self::maybe_upgrade(true);
    }

    public static function maybe_upgrade($force=false){
        $installed=get_option('eoms_db_version','');
        if(!$force && version_compare((string)$installed,EOMS_VERSION,'>=')) return;
        global $wpdb;
        require_once ABSPATH.'wp-admin/includes/upgrade.php';
        $table=self::table();
        $attendance=self::attendance_table();
        $leave=self::leave_table();
        $cash=self::cash_table();
        $cash_payments=self::cash_payment_table();
        $payroll=self::payroll_table();
        $charset=$wpdb->get_charset_collate();
        dbDelta("CREATE TABLE $table (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            nik VARCHAR(40) NOT NULL,
            wp_user_id BIGINT UNSIGNED NULL,
            full_name VARCHAR(190) NOT NULL,
            position VARCHAR(120) DEFAULT '',
            join_date DATE NULL,
            employment_status VARCHAR(40) DEFAULT 'Tetap',
            phone VARCHAR(50) DEFAULT '',
            address TEXT NULL,
            emergency_name VARCHAR(190) DEFAULT '',
            emergency_phone VARCHAR(50) DEFAULT '',
            basic_salary DECIMAL(16,2) DEFAULT 0,
            allowance DECIMAL(16,2) DEFAULT 0,
            bank_name VARCHAR(100) DEFAULT '',
            bank_account VARCHAR(100) DEFAULT '',
            active TINYINT(1) DEFAULT 1,
            notes TEXT NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (id), UNIQUE KEY nik (nik), KEY wp_user_id (wp_user_id), KEY active (active)
        ) $charset;");
        dbDelta("CREATE TABLE $attendance (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            employee_id BIGINT UNSIGNED NOT NULL,
            user_id BIGINT UNSIGNED NOT NULL,
            attendance_date DATE NOT NULL,
            checkin_time DATETIME NULL,
            checkout_time DATETIME NULL,
            attendance_status VARCHAR(40) DEFAULT '',
            late_minutes INT DEFAULT 0,
            checkin_lat DECIMAL(10,7) NULL,
            checkin_lng DECIMAL(10,7) NULL,
            checkin_accuracy DECIMAL(10,2) NULL,
            checkout_lat DECIMAL(10,7) NULL,
            checkout_lng DECIMAL(10,7) NULL,
            checkout_accuracy DECIMAL(10,2) NULL,
            checkin_photo_id BIGINT UNSIGNED NULL,
            checkout_photo_id BIGINT UNSIGNED NULL,
            notes TEXT NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY employee_day (employee_id,attendance_date),
            KEY attendance_date (attendance_date),
            KEY user_id (user_id),
            KEY attendance_status (attendance_status)
        ) $charset;");
        dbDelta("CREATE TABLE $leave (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            employee_id BIGINT UNSIGNED NOT NULL,
            user_id BIGINT UNSIGNED NOT NULL,
            request_type VARCHAR(40) NOT NULL,
            start_date DATE NOT NULL,
            end_date DATE NOT NULL,
            start_time TIME NULL,
            end_time TIME NULL,
            reason TEXT NOT NULL,
            attachment_id BIGINT UNSIGNED NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'pending',
            reviewer_user_id BIGINT UNSIGNED NULL,
            review_note TEXT NULL,
            reviewed_at DATETIME NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY employee_id (employee_id),
            KEY user_id (user_id),
            KEY status (status),
            KEY start_date (start_date),
            KEY end_date (end_date)
        ) $charset;");
        dbDelta("CREATE TABLE $cash (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            employee_id BIGINT UNSIGNED NOT NULL,
            user_id BIGINT UNSIGNED NOT NULL,
            requested_amount DECIMAL(16,2) NOT NULL DEFAULT 0,
            approved_amount DECIMAL(16,2) NOT NULL DEFAULT 0,
            requested_installment DECIMAL(16,2) NOT NULL DEFAULT 0,
            reason TEXT NOT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'pending',
            reviewer_user_id BIGINT UNSIGNED NULL,
            review_note TEXT NULL,
            reviewed_at DATETIME NULL,
            disbursed_at DATETIME NULL,
            disbursement_method VARCHAR(40) DEFAULT '',
            disbursement_note TEXT NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY employee_id (employee_id),
            KEY user_id (user_id),
            KEY status (status),
            KEY created_at (created_at)
        ) $charset;");
        dbDelta("CREATE TABLE $cash_payments (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            cash_advance_id BIGINT UNSIGNED NOT NULL,
            employee_id BIGINT UNSIGNED NOT NULL,
            amount DECIMAL(16,2) NOT NULL DEFAULT 0,
            payment_date DATE NOT NULL,
            payment_method VARCHAR(40) DEFAULT '',
            note TEXT NULL,
            recorded_by BIGINT UNSIGNED NOT NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY cash_advance_id (cash_advance_id),
            KEY employee_id (employee_id),
            KEY payment_date (payment_date)
        ) $charset;");
        dbDelta("CREATE TABLE $payroll (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            payroll_period VARCHAR(7) NOT NULL,
            employee_id BIGINT UNSIGNED NOT NULL,
            user_id BIGINT UNSIGNED NULL,
            basic_salary DECIMAL(16,2) NOT NULL DEFAULT 0,
            allowance DECIMAL(16,2) NOT NULL DEFAULT 0,
            overtime_pay DECIMAL(16,2) NOT NULL DEFAULT 0,
            bonus DECIMAL(16,2) NOT NULL DEFAULT 0,
            attendance_bonus DECIMAL(16,2) NOT NULL DEFAULT 0,
            attendance_bonus_weeks TINYINT UNSIGNED NOT NULL DEFAULT 0,
            attendance_bonus_detail TEXT NULL,
            other_addition DECIMAL(16,2) NOT NULL DEFAULT 0,
            cash_advance_deduction DECIMAL(16,2) NOT NULL DEFAULT 0,
            other_deduction DECIMAL(16,2) NOT NULL DEFAULT 0,
            gross_pay DECIMAL(16,2) NOT NULL DEFAULT 0,
            net_pay DECIMAL(16,2) NOT NULL DEFAULT 0,
            notes TEXT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'draft',
            approved_by BIGINT UNSIGNED NULL,
            approved_at DATETIME NULL,
            payment_method VARCHAR(40) DEFAULT '',
            payment_date DATE NULL,
            payment_note TEXT NULL,
            paid_by BIGINT UNSIGNED NULL,
            cash_applied TINYINT(1) NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY employee_period (employee_id,payroll_period),
            KEY payroll_period (payroll_period),
            KEY status (status),
            KEY employee_id (employee_id)
        ) $charset;");
        $admin=get_role('administrator');
        if($admin){ $admin->add_cap('eoms_owner'); }
        if(!get_page_by_path('eoms-mobile')){
            wp_insert_post(['post_title'=>'EOMS Mobile','post_name'=>'eoms-mobile','post_status'=>'publish','post_type'=>'page','post_content'=>'[eoms_mobile]']);
        }
        update_option('eoms_db_version',EOMS_VERSION,false);
    }

    public static function access($uid=0){
        $uid=$uid?:get_current_user_id(); if(!$uid) return '';
        $u=get_userdata($uid); if(!$u) return '';
        if(user_can($u,'administrator') || user_can($u,'eoms_owner')) return 'owner';
        $a=get_user_meta($uid,self::META_ACCESS,true);
        return in_array($a,['hr','employee'],true)?$a:'';
    }
    public static function owner(){ return self::access()==='owner'; }
    public static function manager(){ return in_array(self::access(),['owner','hr'],true); }

    public static function admin_menu(){
        $a=self::access(); if(!$a) return;
        add_menu_page('EOMS','EOMS','read','eoms',[__CLASS__,'dashboard'],'dashicons-building',3);
        add_submenu_page('eoms','Dashboard EOMS','Dashboard','read','eoms',[__CLASS__,'dashboard']);
        if(self::manager()) add_submenu_page('eoms','Master Karyawan','Master Karyawan','read','eoms-employees',[__CLASS__,'employees']);
        if(self::manager()) add_submenu_page('eoms','Absensi','Absensi','read','eoms-attendance',[__CLASS__,'attendance_page']);
        if(self::owner()) add_submenu_page('eoms','Lokasi Absensi','Lokasi Absensi','read','eoms-geofence',[__CLASS__,'geofence_page']);
        if(self::manager()) add_submenu_page('eoms','Izin & Cuti','Izin & Cuti','read','eoms-leave',[__CLASS__,'leave_page']);
        if(self::manager()) add_submenu_page('eoms','Kasbon Karyawan','Kasbon','read','eoms-cash-advance',[__CLASS__,'cash_advance_page']);
        if(self::manager()) add_submenu_page('eoms','Payroll & Slip Gaji','Payroll','read','eoms-payroll',[__CLASS__,'payroll_page']);
        if(self::manager()) add_submenu_page('eoms','Kas Kantor & Operasional','Kas Kantor','read','eoms-office-cash',['EOMS_Office_Cash','page']);
        if(self::manager()) add_submenu_page('eoms','Rekonsiliasi Mutasi Bank','Rekonsiliasi Bank','read','eoms-bank-reconcile',['EOMS_Office_Bank','page']);
        if(self::owner()) add_submenu_page('eoms','Dashboard Owner & Laporan Kantor','Laporan Owner','read','eoms-owner-report',['EOMS_Office_Owner_Report','page']);
        if(self::owner()) add_submenu_page('eoms','Hak Akses','Hak Akses','read','eoms-access',[__CLASS__,'access_page']);
    }

    public static function admin_assets($hook){
        if(strpos($hook,'eoms')!==false){
            wp_enqueue_style('eoms',EOMS_URL.'assets/eoms.css',[],EOMS_VERSION);
            wp_enqueue_script('eoms-attendance',EOMS_URL.'assets/eoms-attendance.js',[],EOMS_VERSION,true);
        }
    }
    public static function front_assets(){
        wp_enqueue_style('eoms',EOMS_URL.'assets/eoms.css',[],EOMS_VERSION);
        wp_enqueue_script('eoms-attendance',EOMS_URL.'assets/eoms-attendance.js',[],EOMS_VERSION,true);
    }

    public static function emp_by_user($uid){ global $wpdb; return $wpdb->get_row($wpdb->prepare('SELECT * FROM '.self::table().' WHERE wp_user_id=%d LIMIT 1',$uid)); }
    public static function emp_by_id($id){ global $wpdb; return $wpdb->get_row($wpdb->prepare('SELECT * FROM '.self::table().' WHERE id=%d LIMIT 1',$id)); }
    public static function counts(){ global $wpdb; $t=self::table(); return [
        'active'=>(int)$wpdb->get_var("SELECT COUNT(*) FROM $t WHERE active=1"),
        'inactive'=>(int)$wpdb->get_var("SELECT COUNT(*) FROM $t WHERE active=0"),
        'linked'=>(int)$wpdb->get_var("SELECT COUNT(*) FROM $t WHERE wp_user_id IS NOT NULL AND wp_user_id>0")
    ]; }
    public static function money($n){ return 'Rp '.number_format((float)$n,0,',','.'); }
    public static function today(){ return current_time('Y-m-d'); }
    public static function attendance_today($employee_id){
        global $wpdb;
        return $wpdb->get_row($wpdb->prepare('SELECT * FROM '.self::attendance_table().' WHERE employee_id=%d AND attendance_date=%s LIMIT 1',$employee_id,self::today()));
    }
    public static function attendance_summary($date=''){
        global $wpdb; $date=$date?:self::today(); $t=self::attendance_table();
        return [
            'present'=>(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $t WHERE attendance_date=%s AND checkin_time IS NOT NULL",$date)),
            'late'=>(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $t WHERE attendance_date=%s AND attendance_status='Terlambat'",$date)),
            'checkout'=>(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $t WHERE attendance_date=%s AND checkout_time IS NOT NULL",$date)),
        ];
    }
    public static function leave_types(){
        return [
            'Izin Tidak Masuk'=>'Izin Tidak Masuk',
            'Sakit'=>'Sakit',
            'Cuti'=>'Cuti',
            'Izin Terlambat'=>'Izin Terlambat',
            'Izin Keluar'=>'Izin Keluar Saat Kerja',
            'Lembur'=>'Lembur'
        ];
    }
    public static function leave_summary(){
        global $wpdb; $t=self::leave_table(); $today=self::today();
        return [
            'pending'=>(int)$wpdb->get_var("SELECT COUNT(*) FROM $t WHERE status='pending'"),
            'approved_today'=>(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $t WHERE status='approved' AND start_date<=%s AND end_date>=%s",$today,$today)),
        ];
    }
    public static function leave_by_id($id){ global $wpdb; return $wpdb->get_row($wpdb->prepare('SELECT * FROM '.self::leave_table().' WHERE id=%d LIMIT 1',$id)); }
    public static function approved_leave_for_day($employee_id,$date){
        global $wpdb; return $wpdb->get_row($wpdb->prepare("SELECT * FROM ".self::leave_table()." WHERE employee_id=%d AND status='approved' AND start_date<=%s AND end_date>=%s ORDER BY id DESC LIMIT 1",$employee_id,$date,$date));
    }
    public static function employee_leaves($employee_id,$limit=5){
        global $wpdb; $limit=max(1,min(50,(int)$limit));
        return $wpdb->get_results($wpdb->prepare('SELECT * FROM '.self::leave_table().' WHERE employee_id=%d ORDER BY created_at DESC LIMIT %d',$employee_id,$limit));
    }
    public static function leave_status_label($status){
        return ['all'=>'Semua','pending'=>'Menunggu','approved'=>'Disetujui','rejected'=>'Ditolak','cancelled'=>'Dibatalkan'][$status]??ucfirst((string)$status);
    }
    public static function attendance_status_label($row){
        if(!$row || !$row->checkin_time) return 'Belum Absen';
        return $row->attendance_status ?: 'Hadir';
    }
    public static function time_label($datetime){
        if(!$datetime) return '-';
        $dt=DateTimeImmutable::createFromFormat('Y-m-d H:i:s',$datetime,wp_timezone());
        return $dt?$dt->format('H:i'):'-';
    }


    public static function cash_advance_by_id($id){
        global $wpdb;
        return $wpdb->get_row($wpdb->prepare('SELECT * FROM '.self::cash_table().' WHERE id=%d LIMIT 1',$id));
    }
    public static function cash_paid_total($cash_advance_id){
        global $wpdb;
        return (float)$wpdb->get_var($wpdb->prepare('SELECT COALESCE(SUM(amount),0) FROM '.self::cash_payment_table().' WHERE cash_advance_id=%d',$cash_advance_id));
    }
    public static function cash_remaining($row){
        if(!$row || !in_array($row->status,['disbursed','settled'],true)) return 0;
        return max(0,(float)$row->approved_amount-self::cash_paid_total($row->id));
    }
    public static function employee_cash_advances($employee_id,$limit=8){
        global $wpdb; $limit=max(1,min(50,(int)$limit));
        return $wpdb->get_results($wpdb->prepare('SELECT * FROM '.self::cash_table().' WHERE employee_id=%d ORDER BY created_at DESC LIMIT %d',$employee_id,$limit));
    }
    public static function employee_cash_summary($employee_id){
        global $wpdb; $t=self::cash_table(); $p=self::cash_payment_table();
        $pending=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $t WHERE employee_id=%d AND status='pending'",$employee_id));
        $approved=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $t WHERE employee_id=%d AND status='approved'",$employee_id));
        $outstanding=(float)$wpdb->get_var($wpdb->prepare(
            "SELECT COALESCE(SUM(GREATEST(c.approved_amount-COALESCE(x.paid,0),0)),0)
             FROM $t c
             LEFT JOIN (SELECT cash_advance_id,SUM(amount) paid FROM $p GROUP BY cash_advance_id) x ON x.cash_advance_id=c.id
             WHERE c.employee_id=%d AND c.status='disbursed'",$employee_id
        ));
        return compact('pending','approved','outstanding');
    }
    public static function cash_summary(){
        global $wpdb; $t=self::cash_table(); $p=self::cash_payment_table();
        $pending=(int)$wpdb->get_var("SELECT COUNT(*) FROM $t WHERE status='pending'");
        $approved=(int)$wpdb->get_var("SELECT COUNT(*) FROM $t WHERE status='approved'");
        $active=(int)$wpdb->get_var("SELECT COUNT(*) FROM $t WHERE status='disbursed'");
        $outstanding=(float)$wpdb->get_var(
            "SELECT COALESCE(SUM(GREATEST(c.approved_amount-COALESCE(x.paid,0),0)),0)
             FROM $t c
             LEFT JOIN (SELECT cash_advance_id,SUM(amount) paid FROM $p GROUP BY cash_advance_id) x ON x.cash_advance_id=c.id
             WHERE c.status='disbursed'"
        );
        return compact('pending','approved','active','outstanding');
    }
    public static function cash_status_label($status){
        return [
            'pending'=>'Menunggu',
            'approved'=>'Disetujui · Belum Cair',
            'rejected'=>'Ditolak',
            'cancelled'=>'Dibatalkan',
            'disbursed'=>'Berjalan',
            'settled'=>'Lunas',
            'all'=>'Semua'
        ][$status]??ucfirst((string)$status);
    }
    public static function cash_payments($cash_advance_id){
        global $wpdb;
        return $wpdb->get_results($wpdb->prepare('SELECT * FROM '.self::cash_payment_table().' WHERE cash_advance_id=%d ORDER BY payment_date DESC,id DESC',$cash_advance_id));
    }

    public static function payroll_period_default(){ return current_time('Y-m'); }
    public static function payroll_period_label($period){
        if(!preg_match('/^(\d{4})-(\d{2})$/',(string)$period,$m)) return (string)$period;
        $months=[1=>'Januari',2=>'Februari',3=>'Maret',4=>'April',5=>'Mei',6=>'Juni',7=>'Juli',8=>'Agustus',9=>'September',10=>'Oktober',11=>'November',12=>'Desember'];
        return ($months[(int)$m[2]]??$m[2]).' '.$m[1];
    }
    public static function payroll_by_id($id){
        global $wpdb; return $wpdb->get_row($wpdb->prepare('SELECT * FROM '.self::payroll_table().' WHERE id=%d LIMIT 1',$id));
    }
    public static function employee_payrolls($employee_id,$limit=6){
        global $wpdb; $limit=max(1,min(24,(int)$limit));
        return $wpdb->get_results($wpdb->prepare('SELECT * FROM '.self::payroll_table().' WHERE employee_id=%d ORDER BY payroll_period DESC LIMIT %d',$employee_id,$limit));
    }
    public static function payroll_status_label($status){
        return ['draft'=>'Draft','approved'=>'Disetujui','paid'=>'Sudah Dibayar'][$status]??ucfirst((string)$status);
    }
    public static function suggested_cash_deduction($employee_id){
        global $wpdb; $cash=self::cash_table();
        $rows=$wpdb->get_results($wpdb->prepare("SELECT * FROM $cash WHERE employee_id=%d AND status='disbursed' ORDER BY disbursed_at ASC,id ASC",$employee_id));
        $total=0;
        foreach($rows as $r){
            $remaining=self::cash_remaining($r);
            if($remaining<=0) continue;
            $plan=(float)$r->requested_installment;
            if($plan>0) $total+=min($plan,$remaining);
        }
        $summary=self::employee_cash_summary($employee_id);
        return min($total,(float)$summary['outstanding']);
    }
    public static function attendance_bonus_summary($employee_id,$period=''){
        global $wpdb;
        $period=$period?:self::payroll_period_default();
        if(!preg_match('/^(\d{4})-(\d{2})$/',(string)$period,$m)){
            return ['amount'=>0,'earned_weeks'=>0,'weeks'=>[],'period_start'=>'','period_end'=>'','rule'=>''];
        }
        $employee=self::emp_by_id($employee_id);
        if(!$employee){
            return ['amount'=>0,'earned_weeks'=>0,'weeks'=>[],'period_start'=>'','period_end'=>'','rule'=>''];
        }

        $tz=wp_timezone();
        try{
            $start=new DateTimeImmutable($period.'-01 00:00:00',$tz);
        }catch(Exception $e){
            return ['amount'=>0,'earned_weeks'=>0,'weeks'=>[],'period_start'=>'','period_end'=>'','rule'=>''];
        }
        $period_end=$start->modify('+27 days'); // tepat 4 minggu / 28 hari
        $today=new DateTimeImmutable(self::today().' 00:00:00',$tz);
        $effective_date=new DateTimeImmutable(self::ATTENDANCE_BONUS_EFFECTIVE_DATE.' 00:00:00',$tz);
        $join_date=null;
        if(!empty($employee->join_date)){
            try{ $join_date=new DateTimeImmutable($employee->join_date.' 00:00:00',$tz); }catch(Exception $e){ $join_date=null; }
        }

        $att_table=self::attendance_table();
        $rows=$wpdb->get_results($wpdb->prepare(
            "SELECT attendance_date,checkin_time,attendance_status,late_minutes FROM $att_table WHERE employee_id=%d AND attendance_date BETWEEN %s AND %s",
            $employee_id,$start->format('Y-m-d'),$period_end->format('Y-m-d')
        ));
        $by_date=[];
        foreach($rows as $r) $by_date[$r->attendance_date]=$r;

        $weekly_value=50000;
        $earned=0;
        $weeks=[];
        for($w=1;$w<=4;$w++){
            $ws=$start->modify('+'.(($w-1)*7).' days');
            $we=$ws->modify('+6 days');
            $required=[];
            $has_workday_after_effective=false;
            for($i=0;$i<7;$i++){
                $d=$ws->modify('+'.$i.' days');
                // Minggu adalah hari libur dan tidak dihitung.
                if((int)$d->format('N')===7) continue;
                // Program bonus baru mulai berlaku 1 September 2026.
                if($d<$effective_date) continue;
                $has_workday_after_effective=true;
                // Hari sebelum tanggal masuk karyawan tidak dianggap mangkir.
                if($join_date && $d<$join_date) continue;
                $required[]=$d;
            }

            if(!$required){
                $pre_effective=($we<$effective_date || !$has_workday_after_effective);
                $weeks[]=[
                    'week'=>$w,'start'=>$ws->format('Y-m-d'),'end'=>$we->format('Y-m-d'),
                    'status'=>$pre_effective?'not_effective':'not_applicable',
                    'label'=>$pre_effective?'Belum berlaku':'Belum bekerja','bonus'=>0,
                    'late_dates'=>[],'absent_dates'=>[]
                ];
                continue;
            }

            $late_dates=[]; $absent_dates=[]; $pending=false;
            foreach($required as $d){
                $ds=$d->format('Y-m-d');
                if($d>$today){ $pending=true; continue; }
                $r=$by_date[$ds]??null;

                // Hari ini belum absen belum langsung dianggap mangkir; statusnya masih berjalan.
                if($d==$today && (!$r || !$r->checkin_time)){
                    $pending=true;
                    continue;
                }
                if(!$r || !$r->checkin_time){
                    $absent_dates[]=$ds;
                    continue;
                }

                $is_late=((int)$r->late_minutes>0 || (string)$r->attendance_status==='Terlambat');
                if(!$is_late && $r->checkin_time){
                    $time=substr((string)$r->checkin_time,11,8);
                    if($time>'07:15:00') $is_late=true;
                }
                if($is_late) $late_dates[]=$ds;
            }

            $violated=!empty($late_dates)||!empty($absent_dates);
            if($violated){
                $status='lost'; $label='Hangus'; $week_bonus=0;
            }elseif($pending){
                $status='running'; $label='Berjalan'; $week_bonus=0;
            }else{
                $status='earned'; $label='Lolos'; $week_bonus=$weekly_value; $earned++;
            }

            $weeks[]=[
                'week'=>$w,'start'=>$ws->format('Y-m-d'),'end'=>$we->format('Y-m-d'),
                'status'=>$status,'label'=>$label,'bonus'=>$week_bonus,
                'late_dates'=>$late_dates,'absent_dates'=>$absent_dates
            ];
        }

        return [
            'amount'=>$earned*$weekly_value,
            'earned_weeks'=>$earned,
            'weeks'=>$weeks,
            'period_start'=>$start->format('Y-m-d'),
            'period_end'=>$period_end->format('Y-m-d'),
            'weekly_value'=>$weekly_value,
            'max_bonus'=>200000,
            'cutoff'=>'07:15',
            'effective_date'=>self::ATTENDANCE_BONUS_EFFECTIVE_DATE,
            'is_pre_effective'=>$period_end<$effective_date,
            'rule'=>'Mulai 1 September 2026. Rp50.000 per minggu. Minimal 1x terlambat setelah 07.15 atau 1 hari tidak masuk membuat bonus minggu tersebut hangus. Minggu libur.'
        ];
    }

    public static function attendance_bonus_snapshot($employee_id,$period=''){
        $summary=self::attendance_bonus_summary($employee_id,$period);
        return wp_json_encode($summary,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    }

    public static function payroll_attendance_bonus_summary($row){
        if(!$row) return ['amount'=>0,'earned_weeks'=>0,'weeks'=>[]];
        if(!empty($row->attendance_bonus_detail)){
            $decoded=json_decode((string)$row->attendance_bonus_detail,true);
            if(is_array($decoded) && isset($decoded['weeks'])) return $decoded;
        }
        return self::attendance_bonus_summary((int)$row->employee_id,(string)$row->payroll_period);
    }

    public static function attendance_bonus_status_text($summary){
        if(empty($summary['weeks'])) return 'Belum ada perhitungan';
        $parts=[];
        foreach($summary['weeks'] as $w){
            $parts[]='M'.(int)$w['week'].' '.($w['label']??'-');
        }
        return implode(' · ',$parts);
    }

    public static function attendance_bonus_date_list($dates){
        if(empty($dates) || !is_array($dates)) return '';
        return implode(', ',array_map(function($d){
            $ts=strtotime((string)$d);
            return $ts?wp_date('d/m',$ts,wp_timezone()):(string)$d;
        },$dates));
    }

    public static function attendance_bonus_week_reason($week){
        $late=self::attendance_bonus_date_list($week['late_dates']??[]);
        $absent=self::attendance_bonus_date_list($week['absent_dates']??[]);
        $parts=[];
        if($late) $parts[]='Terlambat: '.$late;
        if($absent) $parts[]='Tidak masuk: '.$absent;
        if($parts) return implode(' · ',$parts);
        $status=$week['status']??'';
        if($status==='earned') return 'Hadir penuh dan tidak terlambat.';
        if($status==='running') return 'Minggu masih berjalan.';
        if($status==='not_effective') return 'Program bonus mulai 1 September 2026.';
        if($status==='not_applicable') return 'Belum masuk masa kerja.';
        return 'Tidak ada pelanggaran tercatat.';
    }

    public static function attendance_bonus_monitor_html($summary,$stored_amount=null,$payroll_status=''){
        if(empty($summary) || !is_array($summary)) return '';
        $amount=(float)($summary['amount']??0);
        $earned=(int)($summary['earned_weeks']??0);
        $weeks=$summary['weeks']??[];
        ob_start();
        ?>
        <div class="eoms-att-live-box">
          <small>BONUS ABSENSI SAAT INI</small>
          <div class="eoms-att-live-head"><b><?php echo esc_html(self::money($amount)); ?></b><em><?php echo $earned; ?>/4 minggu lolos</em></div>
          <span class="eoms-att-live-status"><?php echo esc_html(self::attendance_bonus_status_text($summary)); ?></span>
          <?php if(!empty($summary['is_pre_effective'])){ ?><p class="eoms-att-live-effective"><b>Mulai 1 September 2026.</b> Absensi sebelum tanggal tersebut tidak memotong bonus.</p><?php } ?>
          <details class="eoms-att-live-details">
            <summary>Detail Minggu 1–4 &amp; penyebab</summary>
            <div class="eoms-att-live-weeks">
              <?php foreach($weeks as $w){ ?>
                <div class="<?php echo esc_attr($w['status']??'running'); ?>">
                  <small>Minggu <?php echo (int)($w['week']??0); ?></small>
                  <b><?php echo esc_html($w['label']??'-'); ?></b>
                  <span><?php echo esc_html(self::money((float)($w['bonus']??0))); ?></span>
                  <em><?php echo esc_html(self::attendance_bonus_week_reason($w)); ?></em>
                </div>
              <?php } ?>
            </div>
          </details>
          <?php if($stored_amount!==null && in_array($payroll_status,['approved','paid'],true)){ ?>
            <p class="eoms-att-live-note">Payroll tersimpan: <b><?php echo esc_html(self::money((float)$stored_amount)); ?></b>. Monitoring ini tidak mengubah payroll yang sudah <?php echo esc_html(self::payroll_status_label($payroll_status)); ?>.</p>
          <?php } elseif($stored_amount!==null && abs((float)$stored_amount-$amount)>0.01){ ?>
            <p class="eoms-att-live-note">Bonus Draft tersimpan: <b><?php echo esc_html(self::money((float)$stored_amount)); ?></b>. Tekan <b>Buat / Lengkapi Payroll</b> atau Simpan untuk menyegarkan angka payroll.</p>
          <?php } ?>
        </div>
        <?php
        return ob_get_clean();
    }

    public static function payroll_summary($period=''){
        global $wpdb; $period=$period?:self::payroll_period_default(); $t=self::payroll_table();
        return [
            'count'=>(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $t WHERE payroll_period=%s",$period)),
            'draft'=>(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $t WHERE payroll_period=%s AND status='draft'",$period)),
            'approved'=>(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $t WHERE payroll_period=%s AND status='approved'",$period)),
            'paid'=>(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $t WHERE payroll_period=%s AND status='paid'",$period)),
            'total'=>(float)$wpdb->get_var($wpdb->prepare("SELECT COALESCE(SUM(net_pay),0) FROM $t WHERE payroll_period=%s",$period)),
            'paid_total'=>(float)$wpdb->get_var($wpdb->prepare("SELECT COALESCE(SUM(net_pay),0) FROM $t WHERE payroll_period=%s AND status='paid'",$period)),
            'attendance_bonus'=>(float)$wpdb->get_var($wpdb->prepare("SELECT COALESCE(SUM(attendance_bonus),0) FROM $t WHERE payroll_period=%s",$period)),
        ];
    }
    public static function apply_payroll_cash_deduction($payroll){
        if(!$payroll || (int)$payroll->cash_applied===1 || (float)$payroll->cash_advance_deduction<=0) return;
        global $wpdb; $cash=self::cash_table(); $payments=self::cash_payment_table();
        $remaining_to_apply=(float)$payroll->cash_advance_deduction;
        $rows=$wpdb->get_results($wpdb->prepare("SELECT * FROM $cash WHERE employee_id=%d AND status='disbursed' ORDER BY disbursed_at ASC,id ASC",$payroll->employee_id));
        $emp=self::emp_by_id($payroll->employee_id);
        foreach($rows as $ca){
            if($remaining_to_apply<=0) break;
            $outstanding=self::cash_remaining($ca); if($outstanding<=0) continue;
            $amount=min($outstanding,$remaining_to_apply);
            $wpdb->insert($payments,[
                'cash_advance_id'=>$ca->id,'employee_id'=>$payroll->employee_id,'amount'=>$amount,
                'payment_date'=>$payroll->payment_date?:self::today(),'payment_method'=>'Potong Gaji',
                'note'=>'Payroll '.$payroll->payroll_period.' - Gaji '.($emp?$emp->full_name:'Karyawan'),
                'recorded_by'=>get_current_user_id(),'created_at'=>current_time('mysql')
            ]);
            $remaining_to_apply-=$amount;
            if(self::cash_remaining($ca)<=0.01) $wpdb->update($cash,['status'=>'settled','updated_at'=>current_time('mysql')],['id'=>$ca->id]);
        }
        $wpdb->update(self::payroll_table(),['cash_applied'=>1,'updated_at'=>current_time('mysql')],['id'=>$payroll->id]);
    }

    public static function dashboard(){
        $a=self::access(); $c=self::counts(); $as=self::attendance_summary(); $ls=self::leave_summary(); $cs=self::cash_summary(); $ps=self::payroll_summary();
        echo '<div class="wrap eoms-wrap"><div class="eoms-head"><div><span>EOMS v'.esc_html(EOMS_VERSION).'</span><h1>Dashboard Kantor</h1><p>Mini HRD Edmond Auto Garage.</p></div><b class="eoms-badge">'.esc_html(strtoupper($a)).'</b></div>';
        if(in_array($a,['owner','hr'],true)){
            echo '<div class="eoms-grid"><div class="eoms-stat"><small>Karyawan Aktif</small><strong>'.$c['active'].'</strong></div><div class="eoms-stat"><small>Hadir Hari Ini</small><strong>'.$as['present'].'</strong></div><div class="eoms-stat"><small>Izin Menunggu</small><strong>'.$ls['pending'].'</strong></div><div class="eoms-stat"><small>Kasbon Menunggu</small><strong>'.$cs['pending'].'</strong></div><div class="eoms-stat"><small>Payroll Bulan Ini</small><strong>'.$ps['count'].'</strong></div></div>';
            if($a==='owner' && class_exists('EOMS_Office_Owner_Report')) EOMS_Office_Owner_Report::dashboard_widget();
            echo '<div class="eoms-card"><h2>Ringkasan Kasbon</h2><div class="eoms-cash-summary"><div><small>Belum Dicairkan</small><b>'.$cs['approved'].'</b></div><div><small>Kasbon Berjalan</small><b>'.$cs['active'].'</b></div><div><small>Total Sisa Kasbon</small><b>'.esc_html(self::money($cs['outstanding'])).'</b></div></div></div>';
            echo '<div class="eoms-card"><h2>Akses Cepat</h2><div class="eoms-actions"><a class="eoms-btn primary" href="'.esc_url(admin_url('admin.php?page=eoms-employees')).'">Master Karyawan</a><a class="eoms-btn" href="'.esc_url(admin_url('admin.php?page=eoms-attendance')).'">Absensi</a><a class="eoms-btn" href="'.esc_url(admin_url('admin.php?page=eoms-leave')).'">Izin & Cuti</a><a class="eoms-btn" href="'.esc_url(admin_url('admin.php?page=eoms-cash-advance')).'">Kasbon</a><a class="eoms-btn" href="'.esc_url(admin_url('admin.php?page=eoms-payroll')).'">Payroll</a><a class="eoms-btn" href="'.esc_url(admin_url('admin.php?page=eoms-office-cash')).'">Kas Kantor</a><a class="eoms-btn" href="'.esc_url(admin_url('admin.php?page=eoms-bank-reconcile')).'">Rekonsiliasi Bank</a>';
            if($a==='owner') echo '<a class="eoms-btn primary" href="'.esc_url(admin_url('admin.php?page=eoms-owner-report')).'">📊 Laporan Owner</a><a class="eoms-btn" href="'.esc_url(admin_url('admin.php?page=eoms-access')).'">🔐 Hak Akses</a>';
            echo '<a class="eoms-btn" target="_blank" href="'.esc_url(home_url('/eoms-mobile/')).'">📱 EOMS Mobile</a></div></div>';
        } else {
            $e=self::emp_by_user(get_current_user_id());
            echo '<div class="eoms-card"><h2>Profil Saya</h2>';
            if($e){
                $ecs=self::employee_cash_summary($e->id);
                echo '<div class="eoms-profile"><div><small>NIK</small><b>'.esc_html($e->nik).'</b></div><div><small>Nama</small><b>'.esc_html($e->full_name).'</b></div><div><small>Jabatan</small><b>'.esc_html($e->position?:'-').'</b></div><div><small>Sisa Kasbon</small><b>'.esc_html(self::money($ecs['outstanding'])).'</b></div></div>';
            } else echo '<div class="eoms-alert">Akun belum dihubungkan ke Master Karyawan.</div>';
            echo '</div>';
        }
        echo '<div class="eoms-card"><h2>Roadmap</h2><p><b>v1.0</b> Master Karyawan & Hak Akses ✅</p><p><b>v1.1</b> Absensi GPS & Selfie ✅</p><p><b>v1.2</b> Izin, Sakit & Cuti ✅</p><p><b>v1.3</b> Kasbon Karyawan ✅</p><p><b>v1.4</b> Payroll & Slip Gaji ✅</p><p><b>v1.5</b> Kas Kantor & Pengeluaran Operasional ✅</p><p><b>v1.6</b> Rekonsiliasi Mutasi Bank ✅</p><p><b>v1.7</b> Dashboard Owner & Laporan Kantor Terpadu ✅</p><p><b>v1.7.1</b> Geofence Absensi Bengkel ✅</p><p><b>v1.7.2</b> Admin/HR dapat absensi pribadi ✅</p><p><b>v1.8</b> Bonus Absensi Otomatis 4 Minggu ✅</p><p><b>v1.8.2</b> Efektif Bonus mulai 1 September 2026 ✅</p></div></div>';
    }

    public static function employees(){
        if(!self::manager()) wp_die('Akses ditolak.');
        global $wpdb; $t=self::table();
        $edit_id=isset($_GET['edit'])?absint($_GET['edit']):0; $edit=$edit_id?self::emp_by_id($edit_id):null;
        $list=$wpdb->get_results("SELECT * FROM $t ORDER BY active DESC, full_name ASC");
        $next='EAG-'.str_pad((string)((int)$wpdb->get_var("SELECT COALESCE(MAX(id),0)+1 FROM $t")),4,'0',STR_PAD_LEFT);
        ?>
        <div class="wrap eoms-wrap"><div class="eoms-head"><div><span>MINI HRD</span><h1>Master Karyawan</h1><p>Satu data karyawan untuk seluruh modul EOMS.</p></div><a class="eoms-btn" href="<?php echo esc_url(admin_url('admin.php?page=eoms')); ?>">← Dashboard</a></div>
        <?php if(!empty($_GET['saved'])) echo '<div class="notice notice-success"><p>Data karyawan tersimpan.</p></div>'; ?>
        <div class="eoms-card"><details <?php echo $edit?'open':''; ?>><summary><b><?php echo $edit?'✏️ Edit Karyawan':'➕ Tambah Karyawan'; ?></b></summary>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="eoms-form"><?php wp_nonce_field('eoms_save_employee'); ?>
        <input type="hidden" name="action" value="eoms_save_employee"><input type="hidden" name="id" value="<?php echo esc_attr($edit->id??0); ?>">
        <div class="eoms-formgrid">
        <label>NIK<input required name="nik" value="<?php echo esc_attr($edit->nik??$next); ?>"></label>
        <label>Nama Lengkap<input required name="full_name" value="<?php echo esc_attr($edit->full_name??''); ?>"></label>
        <label>Jabatan<input name="position" placeholder="Mekanik / Admin / Kepala Bengkel" value="<?php echo esc_attr($edit->position??''); ?>"></label>
        <label>Tanggal Masuk<input type="date" name="join_date" value="<?php echo esc_attr($edit->join_date??''); ?>"></label>
        <label>Status Kerja<select name="employment_status"><?php foreach(['Tetap','Kontrak','Harian','Magang'] as $s) echo '<option '.selected(($edit->employment_status??'Tetap'),$s,false).'>'.esc_html($s).'</option>'; ?></select></label>
        <label>Status Karyawan<select name="active"><option value="1" <?php selected((int)($edit->active??1),1); ?>>Aktif</option><option value="0" <?php selected((int)($edit->active??1),0); ?>>Nonaktif</option></select></label>
        <label>No. HP / WhatsApp<input name="phone" value="<?php echo esc_attr($edit->phone??''); ?>"></label>
        <label>Kontak Darurat<input name="emergency_name" value="<?php echo esc_attr($edit->emergency_name??''); ?>"></label>
        <label>No. Kontak Darurat<input name="emergency_phone" value="<?php echo esc_attr($edit->emergency_phone??''); ?>"></label>
        <label>Gaji Pokok<input type="number" min="0" name="basic_salary" value="<?php echo esc_attr($edit->basic_salary??0); ?>"></label>
        <label>Tunjangan Tetap<input type="number" min="0" name="allowance" value="<?php echo esc_attr($edit->allowance??0); ?>"></label>
        <label>Bank<input name="bank_name" value="<?php echo esc_attr($edit->bank_name??''); ?>"></label>
        <label>Nomor Rekening<input name="bank_account" value="<?php echo esc_attr($edit->bank_account??''); ?>"></label>
        <label class="wide">Alamat<textarea name="address" rows="3"><?php echo esc_textarea($edit->address??''); ?></textarea></label>
        <label class="wide">Catatan<textarea name="notes" rows="3"><?php echo esc_textarea($edit->notes??''); ?></textarea></label>
        </div><div class="eoms-actions"><button class="eoms-btn primary">Simpan Karyawan</button><?php if($edit) echo '<a class="eoms-btn" href="'.esc_url(admin_url('admin.php?page=eoms-employees')).'">Batal</a>'; ?></div></form></details></div>
        <div class="eoms-card"><h2>Daftar Karyawan</h2><div class="eoms-tablewrap"><table class="eoms-table"><thead><tr><th>NIK</th><th>Nama</th><th>Jabatan</th><th>Status</th><th>Akun</th><th>Gaji Pokok</th><th>Aksi</th></tr></thead><tbody>
        <?php if(!$list) echo '<tr><td colspan="7">Belum ada data.</td></tr>'; else foreach($list as $e){ $u=$e->wp_user_id?get_userdata($e->wp_user_id):null; echo '<tr><td><b>'.esc_html($e->nik).'</b></td><td>'.esc_html($e->full_name).'</td><td>'.esc_html($e->position?:'-').'</td><td>'.($e->active?'Aktif':'Nonaktif').'</td><td>'.($u?esc_html($u->display_name):'<span class="muted">Belum terhubung</span>').'</td><td>'.esc_html(self::money($e->basic_salary)).'</td><td><a href="'.esc_url(admin_url('admin.php?page=eoms-employees&edit='.$e->id)).'">Edit</a>'; if(self::owner()) echo ' · <a class="danger" onclick="return confirm(\'Hapus data karyawan ini?\')" href="'.esc_url(wp_nonce_url(admin_url('admin-post.php?action=eoms_delete_employee&id='.$e->id),'eoms_delete_employee_'.$e->id)).'">Hapus</a>'; echo '</td></tr>'; } ?>
        </tbody></table></div></div></div>
        <?php
    }

    public static function access_page(){
        if(!self::owner()) wp_die('Khusus Owner.');
        global $wpdb; $users=get_users(['orderby'=>'display_name']); $emps=$wpdb->get_results('SELECT * FROM '.self::table().' WHERE active=1 ORDER BY full_name');
        ?>
        <div class="wrap eoms-wrap"><div class="eoms-head"><div><span>OWNER ONLY</span><h1>Hak Akses EOMS</h1><p>Akses EOMS disimpan terpisah dari role EGMS.</p></div><a class="eoms-btn" href="<?php echo esc_url(admin_url('admin.php?page=eoms')); ?>">← Dashboard</a></div>
        <div class="eoms-card"><div class="eoms-alert info"><b>Penting:</b> perubahan di sini tidak mengubah role WordPress atau hak akses EGMS.</div>
        <?php foreach($users as $u){ $admin=user_can($u,'administrator'); $current=$admin?'owner':get_user_meta($u->ID,self::META_ACCESS,true); $empid=(int)get_user_meta($u->ID,self::META_EMPLOYEE_ID,true); ?>
        <form class="eoms-accessrow" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>"><?php wp_nonce_field('eoms_save_access_'.$u->ID); ?><input type="hidden" name="action" value="eoms_save_access"><input type="hidden" name="user_id" value="<?php echo esc_attr($u->ID); ?>">
        <div><b><?php echo esc_html($u->display_name); ?></b><small><?php echo esc_html($u->user_email); ?></small></div>
        <div><?php if($admin){ echo '<input type="hidden" name="access" value="owner"><b>Owner / Administrator</b>'; } else { ?><select name="access"><option value="" <?php selected($current,''); ?>>Tanpa Akses EOMS</option><option value="hr" <?php selected($current,'hr'); ?>>Admin HR</option><option value="employee" <?php selected($current,'employee'); ?>>Karyawan</option></select><?php } ?></div>
        <div><select name="employee_id"><option value="0">— Hubungkan ke karyawan —</option><?php foreach($emps as $e) echo '<option value="'.esc_attr($e->id).'" '.selected($empid,$e->id,false).'>'.esc_html($e->nik.' - '.$e->full_name).'</option>'; ?></select></div>
        <div><button class="eoms-btn primary">Simpan</button></div></form>
        <?php } ?></div></div>
        <?php
    }

    public static function geofence_settings(){
        $defaults=[
            'enabled'=>0,
            'lat'=>'',
            'lng'=>'',
            'radius'=>100,
            'max_accuracy'=>100,
            'name'=>'CV. Edmond Auto Garage',
            'address'=>'Jl. Raya Panjunan No.187, Dungus, Sukodono, Sidoarjo'
        ];
        $saved=get_option('eoms_attendance_geofence',[]);
        return wp_parse_args(is_array($saved)?$saved:[],$defaults);
    }

    public static function distance_meters($lat1,$lng1,$lat2,$lng2){
        $lat1=(float)$lat1; $lng1=(float)$lng1; $lat2=(float)$lat2; $lng2=(float)$lng2;
        $earth=6371000;
        $phi1=deg2rad($lat1); $phi2=deg2rad($lat2);
        $dphi=deg2rad($lat2-$lat1); $dlambda=deg2rad($lng2-$lng1);
        $a=sin($dphi/2)*sin($dphi/2)+cos($phi1)*cos($phi2)*sin($dlambda/2)*sin($dlambda/2);
        $c=2*atan2(sqrt($a),sqrt(max(0,1-$a)));
        return $earth*$c;
    }

    public static function geofence_validate($lat,$lng,$accuracy=0){
        $g=self::geofence_settings();
        if(empty($g['enabled'])) return ['ok'=>true,'distance'=>null,'message'=>'Geofence belum diaktifkan.'];
        $wlat=(float)$g['lat']; $wlng=(float)$g['lng'];
        if(!$wlat || !$wlng) return ['ok'=>false,'distance'=>null,'message'=>'Titik bengkel belum dikonfigurasi oleh Owner.'];
        $radius=max(20,(float)$g['radius']);
        $max_accuracy=max(20,(float)$g['max_accuracy']);
        if($accuracy>0 && $accuracy>$max_accuracy){
            return ['ok'=>false,'distance'=>null,'message'=>'Akurasi GPS terlalu lemah (±'.round($accuracy).' m). Maksimal ±'.round($max_accuracy).' m. Coba di area lebih terbuka.'];
        }
        $distance=self::distance_meters($lat,$lng,$wlat,$wlng);
        if($distance>$radius){
            return ['ok'=>false,'distance'=>$distance,'message'=>'Anda berada sekitar '.round($distance).' m dari bengkel. Absensi hanya diizinkan dalam radius '.round($radius).' m.'];
        }
        return ['ok'=>true,'distance'=>$distance,'message'=>'Lokasi valid · '.round($distance).' m dari titik bengkel.'];
    }

    public static function save_geofence(){
        if(!self::owner()) wp_die('Khusus Owner.');
        check_admin_referer('eoms_save_geofence');
        $lat=isset($_POST['workshop_lat'])?(float)$_POST['workshop_lat']:0;
        $lng=isset($_POST['workshop_lng'])?(float)$_POST['workshop_lng']:0;
        $radius=isset($_POST['radius'])?max(20,min(1000,(int)$_POST['radius'])):100;
        $max_accuracy=isset($_POST['max_accuracy'])?max(20,min(500,(int)$_POST['max_accuracy'])):100;
        $enabled=!empty($_POST['enabled'])?1:0;
        if($enabled && (!$lat || !$lng || $lat < -90 || $lat > 90 || $lng < -180 || $lng > 180)) wp_die('Koordinat titik bengkel belum valid. Gunakan tombol Ambil Titik Bengkel dari GPS lalu simpan.');
        $data=[
            'enabled'=>$enabled,
            'lat'=>$lat ? number_format($lat,7,'.','') : '',
            'lng'=>$lng ? number_format($lng,7,'.','') : '',
            'radius'=>$radius,
            'max_accuracy'=>$max_accuracy,
            'name'=>'CV. Edmond Auto Garage',
            'address'=>'Jl. Raya Panjunan No.187, Dungus, Sukodono, Sidoarjo'
        ];
        update_option('eoms_attendance_geofence',$data,false);
        wp_safe_redirect(admin_url('admin.php?page=eoms-geofence&saved=1')); exit;
    }

    public static function geofence_page(){
        if(!self::owner()) wp_die('Khusus Owner.');
        $g=self::geofence_settings();
        ?>
        <div class="wrap eoms-wrap">
          <div class="eoms-head"><div><span>ABSENSI · GEOFENCE</span><h1>Lokasi Absensi Bengkel</h1><p>Batasi absen masuk dan pulang agar hanya dapat dilakukan di sekitar CV. Edmond Auto Garage.</p></div><a class="eoms-btn" href="<?php echo esc_url(admin_url('admin.php?page=eoms')); ?>">← Dashboard</a></div>
          <?php if(!empty($_GET['saved'])){ ?><div class="notice notice-success is-dismissible"><p>Pengaturan lokasi absensi berhasil disimpan.</p></div><?php } ?>
          <div class="eoms-card">
            <div class="eoms-geofence-place"><b>CV. Edmond Auto Garage</b><span>Jl. Raya Panjunan No.187, Dungus, Sukodono, Sidoarjo</span></div>
            <p class="muted">Untuk titik paling akurat, buka halaman ini saat Owner berada di bengkel lalu tekan <b>Ambil Titik Bengkel dari GPS</b>. Ini lebih aman daripada menyalin titik perkiraan dari peta.</p>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" id="eoms-geofence-form">
              <?php wp_nonce_field('eoms_save_geofence'); ?>
              <input type="hidden" name="action" value="eoms_save_geofence">
              <label class="eoms-toggle-row"><input type="checkbox" name="enabled" value="1" <?php checked(!empty($g['enabled'])); ?>><span><b>Aktifkan pembatasan lokasi absensi</b><small>Jika aktif, absensi di luar radius akan ditolak oleh server.</small></span></label>
              <div class="eoms-form-grid">
                <label>Latitude<input id="eoms-workshop-lat" name="workshop_lat" inputmode="decimal" value="<?php echo esc_attr($g['lat']); ?>" placeholder="-7.xxxxxxx" required></label>
                <label>Longitude<input id="eoms-workshop-lng" name="workshop_lng" inputmode="decimal" value="<?php echo esc_attr($g['lng']); ?>" placeholder="112.xxxxxxx" required></label>
                <label>Radius Absensi (meter)<input type="number" name="radius" min="20" max="1000" value="<?php echo esc_attr((int)$g['radius']); ?>"></label>
                <label>Akurasi GPS Maksimal (meter)<input type="number" name="max_accuracy" min="20" max="500" value="<?php echo esc_attr((int)$g['max_accuracy']); ?>"></label>
              </div>
              <div id="eoms-workshop-gps-status" class="eoms-gps-status">Titik bengkel: <?php echo ($g['lat'] && $g['lng']) ? esc_html($g['lat'].', '.$g['lng']) : 'belum ditetapkan'; ?></div>
              <div class="eoms-actions"><button type="button" class="eoms-btn" id="eoms-set-workshop-gps">📍 Ambil Titik Bengkel dari GPS</button><button class="eoms-btn primary" type="submit">Simpan Pengaturan</button></div>
              <small class="eoms-help">Rekomendasi awal: radius 100 m, akurasi GPS maksimal 100 m. Jika GPS di dalam gedung sering meleset, radius dapat dinaikkan menjadi 120–150 m.</small>
            </form>
          </div>
        </div>
        <script>
        (function(){
          var btn=document.getElementById('eoms-set-workshop-gps'), status=document.getElementById('eoms-workshop-gps-status');
          var lat=document.getElementById('eoms-workshop-lat'), lng=document.getElementById('eoms-workshop-lng');
          if(!btn) return;
          btn.addEventListener('click',function(){
            if(!navigator.geolocation){ status.textContent='Browser tidak mendukung GPS.'; status.className='eoms-gps-status error'; return; }
            btn.disabled=true; status.textContent='Mengambil titik bengkel...'; status.className='eoms-gps-status loading';
            navigator.geolocation.getCurrentPosition(function(pos){
              lat.value=pos.coords.latitude.toFixed(7); lng.value=pos.coords.longitude.toFixed(7);
              status.textContent='Titik siap: '+lat.value+', '+lng.value+' · akurasi ±'+Math.round(pos.coords.accuracy||0)+' m';
              status.className='eoms-gps-status success'; btn.disabled=false;
            },function(){ status.textContent='GPS gagal dibaca. Pastikan izin lokasi aktif dan coba lagi.'; status.className='eoms-gps-status error'; btn.disabled=false; },{enableHighAccuracy:true,timeout:20000,maximumAge:0});
          });
        })();
        </script>
        <?php
    }

    public static function attendance_page(){
        if(!self::manager()) wp_die('Akses ditolak.');
        global $wpdb;
        $date=isset($_GET['date'])?sanitize_text_field($_GET['date']):self::today();
        if(!preg_match('/^\\d{4}-\\d{2}-\\d{2}$/',$date)) $date=self::today();
        $summary=self::attendance_summary($date);
        $rows=$wpdb->get_results($wpdb->prepare(
            'SELECT e.id AS employee_id,e.nik,e.full_name,e.position,a.id,a.user_id,a.attendance_date,a.checkin_time,a.checkout_time,a.attendance_status,a.late_minutes,a.checkin_lat,a.checkin_lng,a.checkin_accuracy,a.checkout_lat,a.checkout_lng,a.checkout_accuracy,a.checkin_photo_id,a.checkout_photo_id FROM '.self::table().' e LEFT JOIN '.self::attendance_table().' a ON a.employee_id=e.id AND a.attendance_date=%s WHERE e.active=1 ORDER BY CASE WHEN a.checkin_time IS NULL THEN 1 ELSE 0 END,a.checkin_time ASC,e.full_name ASC',$date
        ));
        $active=(int)$wpdb->get_var('SELECT COUNT(*) FROM '.self::table().' WHERE active=1');
        ?>
        <div class="wrap eoms-wrap">
          <div class="eoms-head"><div><span>MINI HRD · v1.1</span><h1>Absensi Karyawan</h1><p>GPS, selfie, jam masuk, jam pulang, dan keterlambatan otomatis setelah 07.15.</p></div><a class="eoms-btn" href="<?php echo esc_url(admin_url('admin.php?page=eoms')); ?>">← Dashboard</a></div>
          <div class="eoms-grid"><div class="eoms-stat"><small>Karyawan Aktif</small><strong><?php echo esc_html($active); ?></strong></div><div class="eoms-stat"><small>Hadir</small><strong><?php echo esc_html($summary['present']); ?></strong></div><div class="eoms-stat"><small>Terlambat</small><strong><?php echo esc_html($summary['late']); ?></strong></div></div>
          <div class="eoms-card">
            <form method="get" class="eoms-filter"><input type="hidden" name="page" value="eoms-attendance"><label>Tanggal <input type="date" name="date" value="<?php echo esc_attr($date); ?>"></label><button class="eoms-btn primary">Tampilkan</button></form>
          </div>
          <div class="eoms-card"><h2>Rekap <?php echo esc_html(wp_date('d F Y',strtotime($date),wp_timezone())); ?></h2><div class="eoms-tablewrap"><table class="eoms-table"><thead><tr><th>Karyawan</th><th>Masuk</th><th>Status</th><th>Terlambat</th><th>Pulang</th><th>GPS Masuk</th><th>Selfie</th></tr></thead><tbody>
          <?php if(!$rows){ echo '<tr><td colspan="7">Belum ada absensi pada tanggal ini.</td></tr>'; } else foreach($rows as $r){
              $gps=($r->checkin_lat!==null && $r->checkin_lng!==null)?'https://www.google.com/maps?q='.rawurlencode($r->checkin_lat.','.$r->checkin_lng):''; $gf=self::geofence_settings(); $dist=($gps && !empty($gf['lat']) && !empty($gf['lng']))?self::distance_meters($r->checkin_lat,$r->checkin_lng,$gf['lat'],$gf['lng']):null;
              $photo=$r->checkin_photo_id?wp_get_attachment_url($r->checkin_photo_id):'';
              $leave=!$r->checkin_time?self::approved_leave_for_day($r->employee_id,$date):null;
              $status_label=$leave?$leave->request_type:self::attendance_status_label($r);
              $status_class=$leave?'leave':($r->attendance_status==='Terlambat'?'late':'ok');
              echo '<tr><td><b>'.esc_html($r->full_name?:('ID '.$r->employee_id)).'</b><br><small>'.esc_html($r->nik?:'').'</small></td><td>'.esc_html(self::time_label($r->checkin_time)).'</td><td><span class="eoms-att-badge '.$status_class.'">'.esc_html($status_label).'</span></td><td>'.($leave?'-':esc_html((int)$r->late_minutes).' menit').'</td><td>'.esc_html(self::time_label($r->checkout_time)).'</td><td>'.($gps?'<a target="_blank" href="'.esc_url($gps).'">Lihat Lokasi</a>'.($dist!==null?'<br><small>'.esc_html(round($dist).' m dari bengkel').'</small>':''):'-').'</td><td>'.($photo?'<a class="eoms-photo-link" href="'.esc_url($photo).'" data-photo-url="'.esc_attr($photo).'" data-photo-name="'.esc_attr($r->full_name?:('ID '.$r->employee_id)).'" data-photo-nik="'.esc_attr($r->nik?:'').'">Lihat Foto</a>':'-').'</td></tr>';
          } ?>
          </tbody></table></div></div>
        </div>
        <?php
    }

    public static function leave_page(){
        if(!self::manager()) wp_die('Akses ditolak.');
        global $wpdb;
        $status=isset($_GET['status'])?sanitize_text_field($_GET['status']):'pending';
        if(!in_array($status,['all','pending','approved','rejected','cancelled'],true)) $status='pending';
        $where=$status==='all'?'1=1':$wpdb->prepare('l.status=%s',$status);
        $rows=$wpdb->get_results("SELECT l.*,e.nik,e.full_name,e.position FROM ".self::leave_table()." l LEFT JOIN ".self::table()." e ON e.id=l.employee_id WHERE $where ORDER BY CASE WHEN l.status='pending' THEN 0 ELSE 1 END,l.created_at DESC");
        $sum=self::leave_summary();
        ?>
        <div class="wrap eoms-wrap">
          <div class="eoms-head"><div><span>MINI HRD · v1.2</span><h1>Izin, Sakit & Cuti</h1><p>Pengajuan karyawan dengan approval Owner/Admin HR.</p></div><a class="eoms-btn" href="<?php echo esc_url(admin_url('admin.php?page=eoms')); ?>">← Dashboard</a></div>
          <?php if(!empty($_GET['reviewed'])) echo '<div class="notice notice-success"><p>Pengajuan berhasil diperbarui.</p></div>'; ?>
          <div class="eoms-grid"><div class="eoms-stat"><small>Menunggu Approval</small><strong><?php echo esc_html($sum['pending']); ?></strong></div><div class="eoms-stat"><small>Disetujui Hari Ini</small><strong><?php echo esc_html($sum['approved_today']); ?></strong></div><div class="eoms-stat"><small>Filter Saat Ini</small><strong class="eoms-stat-word"><?php echo esc_html(self::leave_status_label($status)); ?></strong></div></div>
          <div class="eoms-card"><div class="eoms-tabs">
            <?php foreach(['pending'=>'Menunggu','approved'=>'Disetujui','rejected'=>'Ditolak','cancelled'=>'Dibatalkan','all'=>'Semua'] as $key=>$label){ ?><a class="eoms-tab <?php echo $status===$key?'active':''; ?>" href="<?php echo esc_url(admin_url('admin.php?page=eoms-leave&status='.$key)); ?>"><?php echo esc_html($label); ?></a><?php } ?>
          </div></div>
          <div class="eoms-card"><h2>Daftar Pengajuan</h2><div class="eoms-tablewrap"><table class="eoms-table"><thead><tr><th>Karyawan</th><th>Jenis</th><th>Periode</th><th>Alasan</th><th>Lampiran</th><th>Status</th><th>Approval</th></tr></thead><tbody>
          <?php if(!$rows){ echo '<tr><td colspan="7">Belum ada pengajuan.</td></tr>'; } else foreach($rows as $r){
              $attachment=$r->attachment_id?wp_get_attachment_url($r->attachment_id):'';
              $period=wp_date('d/m/Y',strtotime($r->start_date),wp_timezone());
              if($r->end_date!==$r->start_date) $period.=' - '.wp_date('d/m/Y',strtotime($r->end_date),wp_timezone());
              if($r->start_time || $r->end_time) $period.='<br><small>'.esc_html(substr((string)$r->start_time,0,5)).' - '.esc_html(substr((string)$r->end_time,0,5)).'</small>';
              $reviewer=$r->reviewer_user_id?get_userdata($r->reviewer_user_id):null;
          ?>
            <tr>
              <td><b><?php echo esc_html($r->full_name?:('ID '.$r->employee_id)); ?></b><br><small><?php echo esc_html($r->nik?:''); ?></small></td>
              <td><b><?php echo esc_html($r->request_type); ?></b></td>
              <td><?php echo wp_kses_post($period); ?></td>
              <td><?php echo esc_html($r->reason); ?></td>
              <td><?php echo $attachment?'<a target="_blank" href="'.esc_url($attachment).'">Lihat</a>':'-'; ?></td>
              <td><span class="eoms-leave-badge <?php echo esc_attr($r->status); ?>"><?php echo esc_html(self::leave_status_label($r->status)); ?></span></td>
              <td>
                <?php if($r->status==='pending'){ ?>
                  <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="eoms-review-form">
                    <?php wp_nonce_field('eoms_review_leave_'.$r->id); ?>
                    <input type="hidden" name="action" value="eoms_review_leave"><input type="hidden" name="id" value="<?php echo esc_attr($r->id); ?>">
                    <input name="review_note" placeholder="Catatan approval (opsional)">
                    <div class="eoms-review-actions"><button class="eoms-btn approve" name="decision" value="approved">Setujui</button><button class="eoms-btn reject" name="decision" value="rejected">Tolak</button></div>
                  </form>
                <?php } else { ?>
                  <small><?php echo $reviewer?'Oleh '.esc_html($reviewer->display_name):'-'; ?><?php echo $r->review_note?'<br>'.esc_html($r->review_note):''; ?></small>
                <?php } ?>
              </td>
            </tr>
          <?php } ?>
          </tbody></table></div></div>
        </div>
        <?php
    }

    public static function cash_advance_page(){
        if(!self::manager()) wp_die('Akses ditolak.');
        global $wpdb;
        $status=isset($_GET['status'])?sanitize_text_field($_GET['status']):'pending';
        $allowed=['all','pending','approved','disbursed','settled','rejected','cancelled'];
        if(!in_array($status,$allowed,true)) $status='pending';
        $where=$status==='all'?'1=1':$wpdb->prepare('c.status=%s',$status);
        $rows=$wpdb->get_results(
            "SELECT c.*,e.nik,e.full_name,e.position
             FROM ".self::cash_table()." c
             LEFT JOIN ".self::table()." e ON e.id=c.employee_id
             WHERE $where
             ORDER BY CASE c.status WHEN 'pending' THEN 0 WHEN 'approved' THEN 1 WHEN 'disbursed' THEN 2 ELSE 3 END,c.created_at DESC"
        );
        $sum=self::cash_summary();
        ?>
        <div class="wrap eoms-wrap">
          <div class="eoms-head"><div><span>MINI HRD · v1.3</span><h1>Kasbon Karyawan</h1><p>Pengajuan, approval Owner, pencairan, cicilan, dan sisa kasbon.</p></div><a class="eoms-btn" href="<?php echo esc_url(admin_url('admin.php?page=eoms')); ?>">← Dashboard</a></div>
          <?php
            if(!empty($_GET['cash_reviewed'])) echo '<div class="notice notice-success"><p>Keputusan kasbon berhasil disimpan.</p></div>';
            if(!empty($_GET['cash_disbursed'])) echo '<div class="notice notice-success"><p>Kasbon berhasil ditandai sudah dicairkan.</p></div>';
            if(!empty($_GET['cash_payment'])) echo '<div class="notice notice-success"><p>Pembayaran/cicilan kasbon berhasil dicatat.</p></div>';
          ?>
          <div class="eoms-grid">
            <div class="eoms-stat"><small>Menunggu Approval</small><strong><?php echo esc_html($sum['pending']); ?></strong></div>
            <div class="eoms-stat"><small>Belum Dicairkan</small><strong><?php echo esc_html($sum['approved']); ?></strong></div>
            <div class="eoms-stat"><small>Kasbon Berjalan</small><strong><?php echo esc_html($sum['active']); ?></strong></div>
            <div class="eoms-stat"><small>Total Sisa Kasbon</small><strong class="eoms-stat-money"><?php echo esc_html(self::money($sum['outstanding'])); ?></strong></div>
          </div>
          <?php if(!self::owner()){ ?><div class="eoms-card"><div class="eoms-alert info"><b>Mode Admin HR:</b> data kasbon dapat dilihat, tetapi approval, pencairan, dan pencatatan pembayaran hanya dapat dilakukan Owner.</div></div><?php } ?>
          <div class="eoms-card"><div class="eoms-tabs">
            <?php foreach(['pending'=>'Menunggu','approved'=>'Belum Cair','disbursed'=>'Berjalan','settled'=>'Lunas','rejected'=>'Ditolak','cancelled'=>'Dibatalkan','all'=>'Semua'] as $key=>$label){ ?><a class="eoms-tab <?php echo $status===$key?'active':''; ?>" href="<?php echo esc_url(admin_url('admin.php?page=eoms-cash-advance&status='.$key)); ?>"><?php echo esc_html($label); ?></a><?php } ?>
          </div></div>
          <div class="eoms-card"><h2>Daftar Kasbon</h2><div class="eoms-tablewrap"><table class="eoms-table"><thead><tr><th>Karyawan</th><th>Pengajuan</th><th>Nominal</th><th>Rencana Cicilan</th><th>Status / Sisa</th><th>Tindakan</th></tr></thead><tbody>
          <?php if(!$rows){ echo '<tr><td colspan="6">Belum ada data kasbon.</td></tr>'; } else foreach($rows as $r){
              $remaining=self::cash_remaining($r);
              $payments=self::cash_payments($r->id);
          ?>
            <tr>
              <td><b><?php echo esc_html($r->full_name?:('ID '.$r->employee_id)); ?></b><br><small><?php echo esc_html($r->nik?:''); ?> · <?php echo esc_html($r->position?:'-'); ?></small></td>
              <td><b><?php echo esc_html(wp_date('d/m/Y',strtotime($r->created_at),wp_timezone())); ?></b><br><small><?php echo esc_html($r->reason); ?></small></td>
              <td><b><?php echo esc_html(self::money($r->requested_amount)); ?></b><?php if((float)$r->approved_amount>0 && (float)$r->approved_amount!=(float)$r->requested_amount){ ?><br><small>Disetujui: <?php echo esc_html(self::money($r->approved_amount)); ?></small><?php } ?></td>
              <td><?php echo (float)$r->requested_installment>0?esc_html(self::money($r->requested_installment)).'/bulan':'-'; ?></td>
              <td><span class="eoms-cash-badge <?php echo esc_attr($r->status); ?>"><?php echo esc_html(self::cash_status_label($r->status)); ?></span>
                <?php if(in_array($r->status,['disbursed','settled'],true)){ ?><div class="eoms-cash-balance"><small>Sisa</small><b><?php echo esc_html(self::money($remaining)); ?></b></div><?php } ?>
                <?php if($r->disbursed_at){ ?><small>Dicairkan <?php echo esc_html(wp_date('d/m/Y',strtotime($r->disbursed_at),wp_timezone())); ?> · <?php echo esc_html($r->disbursement_method?:'-'); ?></small><?php } ?>
              </td>
              <td>
                <?php if(self::owner() && $r->status==='pending'){ ?>
                  <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="eoms-cash-action">
                    <?php wp_nonce_field('eoms_review_cash_advance_'.$r->id); ?>
                    <input type="hidden" name="action" value="eoms_review_cash_advance"><input type="hidden" name="id" value="<?php echo esc_attr($r->id); ?>">
                    <label>Nominal disetujui<input type="number" name="approved_amount" min="1" max="<?php echo esc_attr((float)$r->requested_amount); ?>" value="<?php echo esc_attr((float)$r->requested_amount); ?>"></label>
                    <input name="review_note" placeholder="Catatan Owner (opsional)">
                    <div class="eoms-review-actions"><button class="eoms-btn approve" name="decision" value="approved">Setujui</button><button class="eoms-btn reject" name="decision" value="rejected">Tolak</button></div>
                  </form>
                <?php } elseif(self::owner() && $r->status==='approved'){ ?>
                  <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="eoms-cash-action">
                    <?php wp_nonce_field('eoms_disburse_cash_advance_'.$r->id); ?>
                    <input type="hidden" name="action" value="eoms_disburse_cash_advance"><input type="hidden" name="id" value="<?php echo esc_attr($r->id); ?>">
                    <select name="disbursement_method"><option>Tunai</option><option>Transfer BCA</option><option>Transfer Mandiri</option><option>Lainnya</option></select>
                    <input name="disbursement_note" placeholder="Catatan pencairan (opsional)">
                    <button class="eoms-btn primary" type="submit">Tandai Sudah Cair</button>
                    <a class="eoms-cancel-link" onclick="return confirm('Batalkan kasbon yang belum dicairkan ini?')" href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=eoms_cancel_cash_advance&id='.$r->id),'eoms_cancel_cash_advance_'.$r->id)); ?>">Batalkan</a>
                  </form>
                <?php } elseif(self::owner() && $r->status==='disbursed'){ ?>
                  <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="eoms-cash-action">
                    <?php wp_nonce_field('eoms_record_cash_payment_'.$r->id); ?>
                    <input type="hidden" name="action" value="eoms_record_cash_payment"><input type="hidden" name="id" value="<?php echo esc_attr($r->id); ?>">
                    <label>Nominal bayar<input type="number" name="amount" min="1" max="<?php echo esc_attr($remaining); ?>" required></label>
                    <input type="date" name="payment_date" value="<?php echo esc_attr(self::today()); ?>" required>
                    <select name="payment_method"><option>Potong Gaji</option><option>Tunai</option><option>Transfer</option><option>Koreksi</option></select>
                    <input name="note" placeholder="Catatan pembayaran (opsional)">
                    <button class="eoms-btn primary" type="submit">Catat Pembayaran</button>
                  </form>
                <?php } else { ?>
                  <small><?php echo $r->review_note?esc_html($r->review_note):'-'; ?></small>
                <?php } ?>
                <?php if($payments){ ?><details class="eoms-payment-history"><summary>Riwayat bayar (<?php echo count($payments); ?>)</summary><?php foreach($payments as $pay){ ?><div><b><?php echo esc_html(self::money($pay->amount)); ?></b><small><?php echo esc_html(wp_date('d/m/Y',strtotime($pay->payment_date),wp_timezone())); ?> · <?php echo esc_html($pay->payment_method); ?><?php echo $pay->note?' · '.esc_html($pay->note):''; ?></small></div><?php } ?></details><?php } ?>
              </td>
            </tr>
          <?php } ?>
          </tbody></table></div></div>
        </div>
        <?php
    }

    public static function payroll_page(){
        if(!self::manager()) wp_die('Akses ditolak.');
        global $wpdb;
        $period=sanitize_text_field($_GET['period']??self::payroll_period_default());
        if(!preg_match('/^\d{4}-\d{2}$/',$period)) $period=self::payroll_period_default();
        $t=self::payroll_table(); $e=self::table();
        $rows=$wpdb->get_results($wpdb->prepare("SELECT p.*,e.full_name,e.nik,e.position,e.bank_name,e.bank_account FROM $t p JOIN $e e ON e.id=p.employee_id WHERE p.payroll_period=%s ORDER BY e.full_name ASC",$period));
        $sum=self::payroll_summary($period);
        $live_bonus_by_employee=[]; $live_bonus_total=0;
        foreach($rows as $payrow){
            $live=self::attendance_bonus_summary((int)$payrow->employee_id,$period);
            $live_bonus_by_employee[(int)$payrow->employee_id]=$live;
            $live_bonus_total+=(float)($live['amount']??0);
        }
        $slip_id=absint($_GET['slip']??0); $slip=$slip_id?self::payroll_by_id($slip_id):null; $slip_emp=$slip?self::emp_by_id($slip->employee_id):null;
        ?>
        <div class="wrap eoms-wrap"><div class="eoms-head"><div><span>PAYROLL</span><h1>Payroll & Slip Gaji</h1><p>Periode <?php echo esc_html(self::payroll_period_label($period)); ?>.</p></div><a class="eoms-btn" href="<?php echo esc_url(admin_url('admin.php?page=eoms')); ?>">← Dashboard</a></div>
        <?php if(!empty($_GET['payroll'])){ $messages=['generated'=>'Payroll berhasil dibuat/dilengkapi dan bonus absensi Draft sudah dihitung ulang.','saved'=>'Payroll berhasil diperbarui.','approved'=>'Payroll disetujui Owner.','paid'=>'Pembayaran gaji berhasil dicatat.']; ?><div class="notice notice-success"><p><?php echo esc_html($messages[$_GET['payroll']]??'Payroll diperbarui.'); ?></p></div><?php } ?>
        <?php if($slip && $slip_emp){ ?>
          <div class="eoms-card eoms-slip-print">
            <div class="eoms-slip-head"><div><small>CV. EDMOND AUTO GARAGE</small><h2>Slip Gaji</h2><p><?php echo esc_html(self::payroll_period_label($slip->payroll_period)); ?></p></div><div><b><?php echo esc_html($slip_emp->full_name); ?></b><small><?php echo esc_html($slip_emp->nik.' · '.($slip_emp->position?:'-')); ?></small></div></div>
            <div class="eoms-slip-lines">
              <div><span>Gaji Pokok</span><b><?php echo esc_html(self::money($slip->basic_salary)); ?></b></div>
              <div><span>Tunjangan</span><b><?php echo esc_html(self::money($slip->allowance)); ?></b></div>
              <div><span>Lembur</span><b><?php echo esc_html(self::money($slip->overtime_pay)); ?></b></div>
              <div><span>Bonus Lain</span><b><?php echo esc_html(self::money($slip->bonus)); ?></b></div>
              <div class="attendance-bonus"><span>Bonus Absensi</span><b>+ <?php echo esc_html(self::money($slip->attendance_bonus)); ?></b></div>
              <div><span>Tambahan Lain</span><b><?php echo esc_html(self::money($slip->other_addition)); ?></b></div>
              <div class="total"><span>Penghasilan Kotor</span><b><?php echo esc_html(self::money($slip->gross_pay)); ?></b></div>
              <div class="deduct"><span>Potongan Kasbon</span><b>- <?php echo esc_html(self::money($slip->cash_advance_deduction)); ?></b></div>
              <div class="deduct"><span>Potongan Lain</span><b>- <?php echo esc_html(self::money($slip->other_deduction)); ?></b></div>
              <div class="net"><span>GAJI BERSIH</span><b><?php echo esc_html(self::money($slip->net_pay)); ?></b></div>
            </div>
            <div class="eoms-slip-meta"><span>Status: <b><?php echo esc_html(self::payroll_status_label($slip->status)); ?></b></span><?php if($slip->payment_date){ ?><span>Dibayar: <b><?php echo esc_html(wp_date('d/m/Y',strtotime($slip->payment_date),wp_timezone())); ?></b></span><?php } ?><?php if($slip->payment_method){ ?><span>Metode: <b><?php echo esc_html($slip->payment_method); ?></b></span><?php } ?></div>
            <?php if($slip->notes){ ?><p><b>Catatan:</b> <?php echo esc_html($slip->notes); ?></p><?php } ?>
            <div class="eoms-actions no-print"><button class="eoms-btn primary" onclick="window.print()">Cetak / Simpan PDF</button><a class="eoms-btn" href="<?php echo esc_url(admin_url('admin.php?page=eoms-payroll&period='.$period)); ?>">Tutup Slip</a></div>
          </div>
        <?php } ?>
        <div class="eoms-card no-print">
          <form method="get" class="eoms-filter"><input type="hidden" name="page" value="eoms-payroll"><label>Periode<input type="month" name="period" value="<?php echo esc_attr($period); ?>"></label><button class="eoms-btn" type="submit">Tampilkan</button></form>
          <div class="eoms-actions" style="margin-top:12px">
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>"><?php wp_nonce_field('eoms_generate_payroll'); ?><input type="hidden" name="action" value="eoms_generate_payroll"><input type="hidden" name="period" value="<?php echo esc_attr($period); ?>"><button class="eoms-btn primary" type="submit">Buat / Lengkapi Payroll</button></form>
            <a class="eoms-btn" href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=eoms_export_payroll&period='.$period),'eoms_export_payroll_'.$period)); ?>">Export Excel / CSV</a>
          </div>
          <small class="eoms-help">Bonus absensi <b>mulai berlaku 1 September 2026</b> dan dihitung otomatis 4 minggu (tanggal 1–28): Rp50.000/minggu, maksimal Rp200.000. Minggu libur. Minimal 1x terlambat setelah 07.15 atau 1 hari tidak masuk membuat bonus minggu itu hangus. Absensi sebelum 1 September 2026 tidak mengurangi bonus. Tombol <b>Buat / Lengkapi Payroll</b> juga menyegarkan bonus pada payroll yang masih Draft.</small>
          <small class="eoms-help">Export pembukuan memberi keterangan otomatis seperti <b>Gaji Faruk Setiawan</b>, <b>Gaji Faisal</b>, dst.</small>
        </div>
        <div class="eoms-grid no-print"><div class="eoms-stat"><small>Jumlah Karyawan</small><strong><?php echo (int)$sum['count']; ?></strong></div><div class="eoms-stat"><small>Draft</small><strong><?php echo (int)$sum['draft']; ?></strong></div><div class="eoms-stat"><small>Disetujui</small><strong><?php echo (int)$sum['approved']; ?></strong></div><div class="eoms-stat"><small>Bonus di Payroll</small><strong class="eoms-money-stat"><?php echo esc_html(self::money($sum['attendance_bonus'])); ?></strong></div><div class="eoms-stat eoms-live-stat"><small>Bonus Absensi Saat Ini</small><strong class="eoms-money-stat"><?php echo esc_html(self::money($live_bonus_total)); ?></strong><span>Monitoring langsung dari rekap absensi</span></div><div class="eoms-stat"><small>Total Gaji</small><strong class="eoms-money-stat"><?php echo esc_html(self::money($sum['total'])); ?></strong></div></div>
        <div class="eoms-card no-print"><div class="eoms-tablewrap"><table class="widefat striped eoms-table"><thead><tr><th>Karyawan</th><th>Gaji & Tambahan</th><th>Potongan</th><th>Gaji Bersih</th><th>Status</th><th>Aksi</th></tr></thead><tbody>
        <?php if(!$rows){ ?><tr><td colspan="6">Belum ada payroll periode ini. Tekan <b>Buat / Lengkapi Payroll</b>.</td></tr><?php } else foreach($rows as $r){ $outstanding=self::employee_cash_summary($r->employee_id)['outstanding']; $live_bonus=$live_bonus_by_employee[(int)$r->employee_id]??self::attendance_bonus_summary((int)$r->employee_id,$period); ?>
          <tr><td><b><?php echo esc_html($r->full_name); ?></b><small class="eoms-block"><?php echo esc_html($r->nik.' · '.($r->position?:'-')); ?></small></td>
          <td><?php if($r->status==='draft'){ $form_id='eoms-payroll-form-'.$r->id; ?><div class="eoms-payroll-edit"><label>Pokok<input form="<?php echo esc_attr($form_id); ?>" type="number" name="basic_salary" min="0" step="1000" value="<?php echo esc_attr((float)$r->basic_salary); ?>"></label><label>Tunjangan<input form="<?php echo esc_attr($form_id); ?>" type="number" name="allowance" min="0" step="1000" value="<?php echo esc_attr((float)$r->allowance); ?>"></label><label>Lembur<input form="<?php echo esc_attr($form_id); ?>" type="number" name="overtime_pay" min="0" step="1000" value="<?php echo esc_attr((float)$r->overtime_pay); ?>"></label><label>Bonus Lain<input form="<?php echo esc_attr($form_id); ?>" type="number" name="bonus" min="0" step="1000" value="<?php echo esc_attr((float)$r->bonus); ?>"></label><?php $abs_bonus=self::payroll_attendance_bonus_summary($r); ?><div class="eoms-att-bonus-box"><small>Bonus Absensi di Payroll (Draft)</small><b><?php echo esc_html(self::money($r->attendance_bonus)); ?></b><span><?php echo esc_html(self::attendance_bonus_status_text($abs_bonus)); ?></span></div><?php echo self::attendance_bonus_monitor_html($live_bonus,(float)$r->attendance_bonus,$r->status); ?><label>Tambahan<input form="<?php echo esc_attr($form_id); ?>" type="number" name="other_addition" min="0" step="1000" value="<?php echo esc_attr((float)$r->other_addition); ?>"></label></div></td><td><div class="eoms-payroll-edit"><label>Potong Kasbon<input form="<?php echo esc_attr($form_id); ?>" type="number" name="cash_advance_deduction" min="0" max="<?php echo esc_attr((float)$outstanding); ?>" step="1000" value="<?php echo esc_attr((float)$r->cash_advance_deduction); ?>"></label><small>Sisa kasbon: <?php echo esc_html(self::money($outstanding)); ?></small><label>Potongan Lain<input form="<?php echo esc_attr($form_id); ?>" type="number" name="other_deduction" min="0" step="1000" value="<?php echo esc_attr((float)$r->other_deduction); ?>"></label><label>Catatan<textarea form="<?php echo esc_attr($form_id); ?>" name="notes" rows="2"><?php echo esc_textarea($r->notes); ?></textarea></label></div></td><td><b><?php echo esc_html(self::money($r->net_pay)); ?></b></td><td><span class="eoms-cash-badge <?php echo esc_attr($r->status); ?>"><?php echo esc_html(self::payroll_status_label($r->status)); ?></span></td><td><form id="<?php echo esc_attr($form_id); ?>" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>"><?php wp_nonce_field('eoms_save_payroll_'.$r->id); ?><input type="hidden" name="action" value="eoms_save_payroll"><input type="hidden" name="id" value="<?php echo (int)$r->id; ?>"><input type="hidden" name="period" value="<?php echo esc_attr($period); ?>"><button class="eoms-btn primary" type="submit">Simpan</button></form><?php if(self::owner()){ ?><a class="eoms-link" href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=eoms_approve_payroll&id='.$r->id.'&period='.$period),'eoms_approve_payroll_'.$r->id)); ?>">Setujui</a><?php } ?><br><a class="eoms-link" href="<?php echo esc_url(admin_url('admin.php?page=eoms-payroll&period='.$period.'&slip='.$r->id)); ?>">Lihat Slip</a></td>
          <?php } else { ?><div><small>Pokok</small> <?php echo esc_html(self::money($r->basic_salary)); ?><br><small>Tunjangan+Lembur+Bonus Lain+Tambahan</small> <?php echo esc_html(self::money($r->allowance+$r->overtime_pay+$r->bonus+$r->other_addition)); ?><br><small>Bonus Absensi di Payroll</small> <?php echo esc_html(self::money($r->attendance_bonus)); ?><?php echo self::attendance_bonus_monitor_html($live_bonus,(float)$r->attendance_bonus,$r->status); ?></div></td><td><small>Kasbon</small> <?php echo esc_html(self::money($r->cash_advance_deduction)); ?><br><small>Lain</small> <?php echo esc_html(self::money($r->other_deduction)); ?></td><td><b><?php echo esc_html(self::money($r->net_pay)); ?></b></td><td><span class="eoms-cash-badge <?php echo esc_attr($r->status); ?>"><?php echo esc_html(self::payroll_status_label($r->status)); ?></span></td><td><a class="eoms-link" href="<?php echo esc_url(admin_url('admin.php?page=eoms-payroll&period='.$period.'&slip='.$r->id)); ?>">Lihat Slip</a><?php if(self::owner() && $r->status==='approved'){ ?><details class="eoms-pay-detail"><summary>Bayar Gaji</summary><form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>"><?php wp_nonce_field('eoms_mark_payroll_paid_'.$r->id); ?><input type="hidden" name="action" value="eoms_mark_payroll_paid"><input type="hidden" name="id" value="<?php echo (int)$r->id; ?>"><input type="hidden" name="period" value="<?php echo esc_attr($period); ?>"><label>Tanggal<input type="date" name="payment_date" value="<?php echo esc_attr(self::today()); ?>" required></label><label>Metode<select name="payment_method"><option>Transfer BCA</option><option>Transfer Mandiri</option><option>Tunai</option><option>Lainnya</option></select></label><label>Catatan<input name="payment_note"></label><button class="eoms-btn primary" type="submit">Tandai Dibayar</button></form></details><?php } ?></td><?php } ?></tr>
        <?php } ?></tbody></table></div></div></div>
        <?php
    }

    public static function handle_selfie_upload($field){
        if(empty($_FILES[$field]['name'])) return 0;
        if(!empty($_FILES[$field]['size']) && (int)$_FILES[$field]['size'] > 8*1024*1024) wp_die('Ukuran selfie maksimal 8 MB.');
        require_once ABSPATH.'wp-admin/includes/file.php';
        require_once ABSPATH.'wp-admin/includes/media.php';
        require_once ABSPATH.'wp-admin/includes/image.php';
        $id=media_handle_upload($field,0);
        if(is_wp_error($id)) wp_die('Selfie gagal diunggah: '.esc_html($id->get_error_message()));
        $mime=get_post_mime_type($id);
        if(strpos((string)$mime,'image/')!==0){ wp_delete_attachment($id,true); wp_die('File selfie harus berupa gambar.'); }
        return (int)$id;
    }

    public static function submit_attendance(){
        if(!is_user_logged_in()) wp_die('Silakan login.');
        check_admin_referer('eoms_submit_attendance');
        $access=self::access();
        if(!in_array($access,['owner','hr','employee'],true)) wp_die('Akses EOMS tidak aktif.');
        $emp=self::emp_by_user(get_current_user_id());
        if(!$emp || !$emp->active) wp_die('Akun belum terhubung ke karyawan aktif.');
        $mode=sanitize_text_field($_POST['mode']??'');
        if(!in_array($mode,['in','out'],true)) wp_die('Jenis absensi tidak valid.');
        $lat=isset($_POST['lat'])?(float)$_POST['lat']:0;
        $lng=isset($_POST['lng'])?(float)$_POST['lng']:0;
        $accuracy=isset($_POST['accuracy'])?(float)$_POST['accuracy']:0;
        if(!$lat || !$lng) wp_die('Lokasi GPS belum terbaca. Aktifkan izin lokasi dan coba lagi.');
        if($lat < -90 || $lat > 90 || $lng < -180 || $lng > 180) wp_die('Koordinat GPS tidak valid.');
        $geo=self::geofence_validate($lat,$lng,$accuracy);
        if(empty($geo['ok'])) wp_die(esc_html($geo['message']).'<br><br><a href="'.esc_url(wp_get_referer()?:home_url('/eoms-mobile/')).'">← Kembali ke EOMS</a>');
        $photo_id=self::handle_selfie_upload('selfie');
        if(!$photo_id) wp_die('Selfie wajib diunggah.');

        global $wpdb; $table=self::attendance_table(); $date=self::today(); $now=current_time('mysql');
        $row=self::attendance_today($emp->id);
        if($mode==='in'){
            if($row && $row->checkin_time) wp_die('Absen masuk hari ini sudah tercatat.');
            $now_dt=current_datetime();
            $cutoff_dt=$now_dt->setTime(7,15,0);
            $diff=$now_dt->getTimestamp()-$cutoff_dt->getTimestamp();
            $late=max(0,(int)ceil($diff/60));
            $status=$late>0?'Terlambat':'Tepat Waktu';
            $data=['employee_id'=>$emp->id,'user_id'=>get_current_user_id(),'attendance_date'=>$date,'checkin_time'=>$now,'attendance_status'=>$status,'late_minutes'=>$late,'checkin_lat'=>$lat,'checkin_lng'=>$lng,'checkin_accuracy'=>$accuracy,'checkin_photo_id'=>$photo_id,'updated_at'=>$now];
            if($row){ $wpdb->update($table,$data,['id'=>$row->id]); }
            else { $data['created_at']=$now; $wpdb->insert($table,$data); }
        } else {
            if(!$row || !$row->checkin_time) wp_die('Silakan absen masuk terlebih dahulu.');
            if($row->checkout_time) wp_die('Absen pulang hari ini sudah tercatat.');
            $wpdb->update($table,['checkout_time'=>$now,'checkout_lat'=>$lat,'checkout_lng'=>$lng,'checkout_accuracy'=>$accuracy,'checkout_photo_id'=>$photo_id,'updated_at'=>$now],['id'=>$row->id]);
        }
        $redirect=wp_get_referer()?:home_url('/eoms-mobile/');
        $redirect=add_query_arg('attendance',$mode==='in'?'in_ok':'out_ok',$redirect);
        wp_safe_redirect($redirect); exit;
    }

    public static function handle_leave_attachment($field){
        if(empty($_FILES[$field]['name'])) return 0;
        if(!empty($_FILES[$field]['size']) && (int)$_FILES[$field]['size'] > 8*1024*1024) wp_die('Lampiran maksimal 8 MB.');
        require_once ABSPATH.'wp-admin/includes/file.php';
        require_once ABSPATH.'wp-admin/includes/media.php';
        require_once ABSPATH.'wp-admin/includes/image.php';
        $id=media_handle_upload($field,0);
        if(is_wp_error($id)) wp_die('Lampiran gagal diunggah: '.esc_html($id->get_error_message()));
        $mime=(string)get_post_mime_type($id);
        if(strpos($mime,'image/')!==0 && $mime!=='application/pdf'){ wp_delete_attachment($id,true); wp_die('Lampiran harus gambar atau PDF.'); }
        return (int)$id;
    }

    public static function submit_leave(){
        if(!is_user_logged_in()) wp_die('Silakan login.');
        check_admin_referer('eoms_submit_leave');
        $access=self::access(); if(!in_array($access,['owner','hr','employee'],true)) wp_die('Akses EOMS tidak aktif.');
        $emp=self::emp_by_user(get_current_user_id()); if(!$emp || !$emp->active) wp_die('Akun belum terhubung ke karyawan aktif.');
        $type=sanitize_text_field($_POST['request_type']??'');
        if(!array_key_exists($type,self::leave_types())) wp_die('Jenis pengajuan tidak valid.');
        $start=sanitize_text_field($_POST['start_date']??''); $end=sanitize_text_field($_POST['end_date']??'');
        if(!preg_match('/^\d{4}-\d{2}-\d{2}$/',$start)) wp_die('Tanggal mulai tidak valid.');
        if(!$end) $end=$start;
        if(!preg_match('/^\d{4}-\d{2}-\d{2}$/',$end) || strtotime($end)<strtotime($start)) wp_die('Tanggal selesai tidak valid.');
        $start_time=sanitize_text_field($_POST['start_time']??''); $end_time=sanitize_text_field($_POST['end_time']??'');
        $start_time=preg_match('/^\d{2}:\d{2}$/',$start_time)?$start_time.':00':null;
        $end_time=preg_match('/^\d{2}:\d{2}$/',$end_time)?$end_time.':00':null;
        $reason=sanitize_textarea_field($_POST['reason']??''); if(!$reason) wp_die('Alasan wajib diisi.');
        $attachment=self::handle_leave_attachment('leave_attachment');
        global $wpdb; $now=current_time('mysql');
        $wpdb->insert(self::leave_table(),[
            'employee_id'=>$emp->id,'user_id'=>get_current_user_id(),'request_type'=>$type,'start_date'=>$start,'end_date'=>$end,'start_time'=>$start_time,'end_time'=>$end_time,
            'reason'=>$reason,'attachment_id'=>$attachment?:null,'status'=>'pending','created_at'=>$now,'updated_at'=>$now
        ]);
        if(!$wpdb->insert_id) wp_die('Pengajuan gagal disimpan.');
        $redirect=wp_get_referer()?:home_url('/eoms-mobile/');
        wp_safe_redirect(add_query_arg('leave','submitted',$redirect)); exit;
    }

    public static function review_leave(){
        if(!self::manager()) wp_die('Akses ditolak.');
        $id=absint($_POST['id']??0); check_admin_referer('eoms_review_leave_'.$id);
        $row=self::leave_by_id($id); if(!$row) wp_die('Pengajuan tidak ditemukan.');
        if($row->status!=='pending') wp_die('Pengajuan ini sudah diproses.');
        $decision=sanitize_text_field($_POST['decision']??''); if(!in_array($decision,['approved','rejected'],true)) wp_die('Keputusan tidak valid.');
        global $wpdb; $wpdb->update(self::leave_table(),[
            'status'=>$decision,'reviewer_user_id'=>get_current_user_id(),'review_note'=>sanitize_textarea_field($_POST['review_note']??''),'reviewed_at'=>current_time('mysql'),'updated_at'=>current_time('mysql')
        ],['id'=>$id]);
        wp_safe_redirect(admin_url('admin.php?page=eoms-leave&status=pending&reviewed=1')); exit;
    }

    public static function cancel_leave(){
        if(!is_user_logged_in()) wp_die('Silakan login.');
        $id=absint($_GET['id']??0); check_admin_referer('eoms_cancel_leave_'.$id);
        $row=self::leave_by_id($id); if(!$row) wp_die('Pengajuan tidak ditemukan.');
        $emp=self::emp_by_user(get_current_user_id());
        if(!$emp || (int)$row->employee_id!==(int)$emp->id) wp_die('Akses ditolak.');
        if($row->status!=='pending') wp_die('Hanya pengajuan menunggu yang dapat dibatalkan.');
        global $wpdb; $wpdb->update(self::leave_table(),['status'=>'cancelled','updated_at'=>current_time('mysql')],['id'=>$id]);
        $redirect=wp_get_referer()?:home_url('/eoms-mobile/'); wp_safe_redirect(add_query_arg('leave','cancelled',$redirect)); exit;
    }

    public static function submit_cash_advance(){
        if(!is_user_logged_in()) wp_die('Silakan login.');
        check_admin_referer('eoms_submit_cash_advance');
        $access=self::access(); if(!in_array($access,['owner','hr','employee'],true)) wp_die('Akses EOMS tidak aktif.');
        $emp=self::emp_by_user(get_current_user_id()); if(!$emp || !$emp->active) wp_die('Akun belum terhubung ke karyawan aktif.');
        $amount=(float)($_POST['requested_amount']??0);
        $installment=(float)($_POST['requested_installment']??0);
        $reason=sanitize_textarea_field($_POST['reason']??'');
        if($amount<=0) wp_die('Nominal kasbon harus lebih dari Rp 0.');
        if($installment<0) $installment=0;
        if(!$reason) wp_die('Alasan kasbon wajib diisi.');

        global $wpdb; $now=current_time('mysql');
        $wpdb->insert(self::cash_table(),[
            'employee_id'=>$emp->id,
            'user_id'=>get_current_user_id(),
            'requested_amount'=>$amount,
            'approved_amount'=>0,
            'requested_installment'=>$installment,
            'reason'=>$reason,
            'status'=>'pending',
            'created_at'=>$now,
            'updated_at'=>$now
        ]);
        if(!$wpdb->insert_id) wp_die('Pengajuan kasbon gagal disimpan.');
        $redirect=wp_get_referer()?:home_url('/eoms-mobile/');
        wp_safe_redirect(add_query_arg('cash_advance','submitted',$redirect)); exit;
    }

    public static function review_cash_advance(){
        if(!self::owner()) wp_die('Approval kasbon hanya dapat dilakukan Owner.');
        $id=absint($_POST['id']??0); check_admin_referer('eoms_review_cash_advance_'.$id);
        $row=self::cash_advance_by_id($id); if(!$row || $row->status!=='pending') wp_die('Kasbon tidak dapat diproses.');
        $decision=sanitize_text_field($_POST['decision']??'');
        if(!in_array($decision,['approved','rejected'],true)) wp_die('Keputusan tidak valid.');
        $approved=(float)($_POST['approved_amount']??0);
        if($decision==='approved'){
            if($approved<=0) wp_die('Nominal yang disetujui harus lebih dari Rp 0.');
            if($approved>(float)$row->requested_amount) wp_die('Nominal yang disetujui tidak boleh melebihi nominal pengajuan.');
        } else {
            $approved=0;
        }
        global $wpdb; $now=current_time('mysql');
        $wpdb->update(self::cash_table(),[
            'status'=>$decision,
            'approved_amount'=>$approved,
            'reviewer_user_id'=>get_current_user_id(),
            'review_note'=>sanitize_textarea_field($_POST['review_note']??''),
            'reviewed_at'=>$now,
            'updated_at'=>$now
        ],['id'=>$id]);
        wp_safe_redirect(admin_url('admin.php?page=eoms-cash-advance&status='.$decision.'&cash_reviewed=1')); exit;
    }

    public static function disburse_cash_advance(){
        if(!self::owner()) wp_die('Pencairan kasbon hanya dapat dilakukan Owner.');
        $id=absint($_POST['id']??0); check_admin_referer('eoms_disburse_cash_advance_'.$id);
        $row=self::cash_advance_by_id($id); if(!$row || $row->status!=='approved') wp_die('Kasbon belum siap dicairkan.');
        if((float)$row->approved_amount<=0) wp_die('Nominal persetujuan tidak valid.');
        $method=sanitize_text_field($_POST['disbursement_method']??'Tunai');
        $allowed=['Tunai','Transfer BCA','Transfer Mandiri','Lainnya'];
        if(!in_array($method,$allowed,true)) $method='Lainnya';
        global $wpdb; $now=current_time('mysql');
        $wpdb->update(self::cash_table(),[
            'status'=>'disbursed',
            'disbursed_at'=>$now,
            'disbursement_method'=>$method,
            'disbursement_note'=>sanitize_textarea_field($_POST['disbursement_note']??''),
            'updated_at'=>$now
        ],['id'=>$id]);
        if(class_exists('EOMS_Office_Cash')){
            $emp=self::emp_by_id($row->employee_id);
            EOMS_Office_Cash::record_auto('cash_advance',$id,'expense','Kasbon Karyawan','Kasbon '.($emp?$emp->full_name:'Karyawan'),(float)$row->approved_amount,$method,self::today(),$emp?$emp->full_name:'',sanitize_textarea_field($_POST['disbursement_note']??''));
        }
        wp_safe_redirect(admin_url('admin.php?page=eoms-cash-advance&status=disbursed&cash_disbursed=1')); exit;
    }

    public static function record_cash_payment(){
        if(!self::owner()) wp_die('Pembayaran kasbon hanya dapat dicatat Owner.');
        $id=absint($_POST['id']??0); check_admin_referer('eoms_record_cash_payment_'.$id);
        $row=self::cash_advance_by_id($id); if(!$row || $row->status!=='disbursed') wp_die('Kasbon ini tidak memiliki saldo berjalan.');
        $remaining=self::cash_remaining($row);
        $amount=(float)($_POST['amount']??0);
        if($amount<=0) wp_die('Nominal pembayaran harus lebih dari Rp 0.');
        if($amount>$remaining+0.001) wp_die('Nominal pembayaran tidak boleh melebihi sisa kasbon.');
        $date=sanitize_text_field($_POST['payment_date']??self::today());
        if(!preg_match('/^\d{4}-\d{2}-\d{2}$/',$date)) $date=self::today();
        $method=sanitize_text_field($_POST['payment_method']??'Potong Gaji');
        $allowed=['Potong Gaji','Tunai','Transfer','Koreksi'];
        if(!in_array($method,$allowed,true)) $method='Koreksi';

        global $wpdb; $now=current_time('mysql');
        $wpdb->insert(self::cash_payment_table(),[
            'cash_advance_id'=>$id,
            'employee_id'=>$row->employee_id,
            'amount'=>$amount,
            'payment_date'=>$date,
            'payment_method'=>$method,
            'note'=>sanitize_textarea_field($_POST['note']??''),
            'recorded_by'=>get_current_user_id(),
            'created_at'=>$now
        ]);
        if(!$wpdb->insert_id) wp_die('Pembayaran gagal dicatat.');

        $new_remaining=max(0,$remaining-$amount);
        if($new_remaining<=0.001){
            $wpdb->update(self::cash_table(),['status'=>'settled','updated_at'=>$now],['id'=>$id]);
            $status='settled';
        } else {
            $wpdb->update(self::cash_table(),['updated_at'=>$now],['id'=>$id]);
            $status='disbursed';
        }
        wp_safe_redirect(admin_url('admin.php?page=eoms-cash-advance&status='.$status.'&cash_payment=1')); exit;
    }

    public static function cancel_cash_advance(){
        if(!is_user_logged_in()) wp_die('Silakan login.');
        $id=absint($_GET['id']??0); check_admin_referer('eoms_cancel_cash_advance_'.$id);
        $row=self::cash_advance_by_id($id); if(!$row) wp_die('Kasbon tidak ditemukan.');
        $is_owner=self::owner();
        if(!$is_owner){
            $emp=self::emp_by_user(get_current_user_id());
            if(!$emp || (int)$row->employee_id!==(int)$emp->id || (int)$row->user_id!==get_current_user_id()) wp_die('Akses ditolak.');
            if($row->status!=='pending') wp_die('Hanya pengajuan yang masih menunggu yang dapat dibatalkan.');
        } else {
            if(!in_array($row->status,['pending','approved'],true)) wp_die('Kasbon yang sudah dicairkan tidak dapat dibatalkan.');
        }
        global $wpdb; $wpdb->update(self::cash_table(),['status'=>'cancelled','updated_at'=>current_time('mysql')],['id'=>$id]);
        $redirect=$is_owner?admin_url('admin.php?page=eoms-cash-advance&status=cancelled'): (wp_get_referer()?:home_url('/eoms-mobile/'));
        wp_safe_redirect(add_query_arg('cash_advance','cancelled',$redirect)); exit;
    }

    public static function generate_payroll(){
        if(!self::manager()) wp_die('Akses ditolak.'); check_admin_referer('eoms_generate_payroll');
        $period=sanitize_text_field($_POST['period']??self::payroll_period_default()); if(!preg_match('/^\d{4}-\d{2}$/',$period)) wp_die('Periode tidak valid.');
        global $wpdb; $employees=$wpdb->get_results('SELECT * FROM '.self::table().' WHERE active=1 ORDER BY full_name ASC'); $t=self::payroll_table();
        foreach($employees as $emp){
            $att=self::attendance_bonus_summary($emp->id,$period);
            $att_bonus=(float)($att['amount']??0);
            $att_weeks=(int)($att['earned_weeks']??0);
            $att_detail=wp_json_encode($att,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
            $existing=$wpdb->get_row($wpdb->prepare("SELECT * FROM $t WHERE employee_id=%d AND payroll_period=%s LIMIT 1",$emp->id,$period));
            if($existing){
                // Payroll yang sudah approved/paid dibekukan agar angka slip yang telah disetujui tidak berubah.
                if($existing->status!=='draft') continue;
                $gross=(float)$existing->basic_salary+(float)$existing->allowance+(float)$existing->overtime_pay+(float)$existing->bonus+$att_bonus+(float)$existing->other_addition;
                $net=max(0,$gross-(float)$existing->cash_advance_deduction-(float)$existing->other_deduction);
                $wpdb->update($t,[
                    'attendance_bonus'=>$att_bonus,
                    'attendance_bonus_weeks'=>$att_weeks,
                    'attendance_bonus_detail'=>$att_detail,
                    'gross_pay'=>$gross,
                    'net_pay'=>$net,
                    'updated_at'=>current_time('mysql')
                ],['id'=>$existing->id]);
                continue;
            }
            $cash_ded=self::suggested_cash_deduction($emp->id);
            $gross=(float)$emp->basic_salary+(float)$emp->allowance+$att_bonus; $net=max(0,$gross-$cash_ded);
            $wpdb->insert($t,[
                'payroll_period'=>$period,'employee_id'=>$emp->id,'user_id'=>$emp->wp_user_id?:null,
                'basic_salary'=>$emp->basic_salary,'allowance'=>$emp->allowance,'overtime_pay'=>0,'bonus'=>0,
                'attendance_bonus'=>$att_bonus,'attendance_bonus_weeks'=>$att_weeks,'attendance_bonus_detail'=>$att_detail,
                'other_addition'=>0,'cash_advance_deduction'=>$cash_ded,'other_deduction'=>0,
                'gross_pay'=>$gross,'net_pay'=>$net,'notes'=>'','status'=>'draft','cash_applied'=>0,
                'created_at'=>current_time('mysql'),'updated_at'=>current_time('mysql')
            ]);
        }
        wp_safe_redirect(admin_url('admin.php?page=eoms-payroll&period='.$period.'&payroll=generated')); exit;
    }
    public static function save_payroll(){
        if(!self::manager()) wp_die('Akses ditolak.'); $id=absint($_POST['id']??0); check_admin_referer('eoms_save_payroll_'.$id); $row=self::payroll_by_id($id); if(!$row||$row->status!=='draft') wp_die('Payroll tidak dapat diedit.');
        $period=sanitize_text_field($_POST['period']??$row->payroll_period); $emp=self::emp_by_id($row->employee_id); if(!$emp) wp_die('Karyawan tidak ditemukan.');
        $basic=max(0,(float)($_POST['basic_salary']??0)); $allow=max(0,(float)($_POST['allowance']??0)); $overtime=max(0,(float)($_POST['overtime_pay']??0)); $bonus=max(0,(float)($_POST['bonus']??0)); $other_add=max(0,(float)($_POST['other_addition']??0));
        $cash_outstanding=(float)self::employee_cash_summary($row->employee_id)['outstanding']; $cash_ded=min(max(0,(float)($_POST['cash_advance_deduction']??0)),$cash_outstanding); $other_ded=max(0,(float)($_POST['other_deduction']??0));
        $att=self::attendance_bonus_summary($row->employee_id,$period); $attendance_bonus=max(0,(float)($att['amount']??0)); $attendance_weeks=(int)($att['earned_weeks']??0); $attendance_detail=wp_json_encode($att,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
        $gross=$basic+$allow+$overtime+$bonus+$attendance_bonus+$other_add; $net=max(0,$gross-$cash_ded-$other_ded);
        global $wpdb; $wpdb->update(self::payroll_table(),['basic_salary'=>$basic,'allowance'=>$allow,'overtime_pay'=>$overtime,'bonus'=>$bonus,'attendance_bonus'=>$attendance_bonus,'attendance_bonus_weeks'=>$attendance_weeks,'attendance_bonus_detail'=>$attendance_detail,'other_addition'=>$other_add,'cash_advance_deduction'=>$cash_ded,'other_deduction'=>$other_ded,'gross_pay'=>$gross,'net_pay'=>$net,'notes'=>sanitize_textarea_field($_POST['notes']??''),'updated_at'=>current_time('mysql')],['id'=>$id]);
        wp_safe_redirect(admin_url('admin.php?page=eoms-payroll&period='.$period.'&payroll=saved')); exit;
    }
    public static function approve_payroll(){
        if(!self::owner()) wp_die('Khusus Owner.'); $id=absint($_GET['id']??0); check_admin_referer('eoms_approve_payroll_'.$id); $row=self::payroll_by_id($id); if(!$row||$row->status!=='draft') wp_die('Payroll tidak valid.');
        $period=sanitize_text_field($_GET['period']??$row->payroll_period);
        $att=self::attendance_bonus_summary($row->employee_id,$period); $attendance_bonus=max(0,(float)($att['amount']??0)); $attendance_weeks=(int)($att['earned_weeks']??0); $attendance_detail=wp_json_encode($att,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
        $gross=(float)$row->basic_salary+(float)$row->allowance+(float)$row->overtime_pay+(float)$row->bonus+$attendance_bonus+(float)$row->other_addition;
        $net=max(0,$gross-(float)$row->cash_advance_deduction-(float)$row->other_deduction);
        global $wpdb; $wpdb->update(self::payroll_table(),['attendance_bonus'=>$attendance_bonus,'attendance_bonus_weeks'=>$attendance_weeks,'attendance_bonus_detail'=>$attendance_detail,'gross_pay'=>$gross,'net_pay'=>$net,'status'=>'approved','approved_by'=>get_current_user_id(),'approved_at'=>current_time('mysql'),'updated_at'=>current_time('mysql')],['id'=>$id]);
        wp_safe_redirect(admin_url('admin.php?page=eoms-payroll&period='.$period.'&payroll=approved')); exit;
    }
    public static function mark_payroll_paid(){
        if(!self::owner()) wp_die('Khusus Owner.'); $id=absint($_POST['id']??0); check_admin_referer('eoms_mark_payroll_paid_'.$id); $row=self::payroll_by_id($id); if(!$row||$row->status!=='approved') wp_die('Payroll belum disetujui atau sudah dibayar.');
        $date=sanitize_text_field($_POST['payment_date']??self::today()); if(!preg_match('/^\d{4}-\d{2}-\d{2}$/',$date)) $date=self::today();
        global $wpdb; $wpdb->update(self::payroll_table(),['status'=>'paid','payment_date'=>$date,'payment_method'=>sanitize_text_field($_POST['payment_method']??'Transfer'),'payment_note'=>sanitize_text_field($_POST['payment_note']??''),'paid_by'=>get_current_user_id(),'updated_at'=>current_time('mysql')],['id'=>$id]);
        $fresh=self::payroll_by_id($id); self::apply_payroll_cash_deduction($fresh);
        if(class_exists('EOMS_Office_Cash')){
            $emp=self::emp_by_id($fresh->employee_id);
            EOMS_Office_Cash::record_auto('payroll',$id,'expense','Gaji Karyawan','Gaji '.($emp?$emp->full_name:'Karyawan'),(float)$fresh->net_pay,$fresh->payment_method?:'Transfer',$fresh->payment_date?:self::today(),$emp?$emp->full_name:'',$fresh->payment_note?:'');
        }
        $period=sanitize_text_field($_POST['period']??$row->payroll_period); wp_safe_redirect(admin_url('admin.php?page=eoms-payroll&period='.$period.'&payroll=paid')); exit;
    }
    public static function export_payroll(){
        if(!self::manager()) wp_die('Akses ditolak.'); $period=sanitize_text_field($_GET['period']??self::payroll_period_default()); check_admin_referer('eoms_export_payroll_'.$period); if(!preg_match('/^\d{4}-\d{2}$/',$period)) wp_die('Periode tidak valid.');
        global $wpdb; $t=self::payroll_table(); $e=self::table(); $rows=$wpdb->get_results($wpdb->prepare("SELECT p.*,e.full_name,e.nik,e.position FROM $t p JOIN $e e ON e.id=p.employee_id WHERE p.payroll_period=%s ORDER BY e.full_name ASC",$period));
        nocache_headers(); header('Content-Type: text/csv; charset=UTF-8'); header('Content-Disposition: attachment; filename="Payroll-'.$period.'-Edmond-Auto-Garage.csv"'); echo "\xEF\xBB\xBF"; $out=fopen('php://output','w');
        fputcsv($out,['No.','Tanggal','Pemasukan','Keterangan Pemasukan','Pengeluaran','Keterangan Pengeluaran','Status','NIK']); $no=1; $total=0;
        foreach($rows as $r){ $date=$r->payment_date?:($period.'-01'); $amount=(float)$r->net_pay; $total+=$amount; fputcsv($out,[$no++,$date,'','',$amount,'Gaji '.$r->full_name,self::payroll_status_label($r->status),$r->nik]); }
        fputcsv($out,['','TOTAL','','',$total,'Total Gaji '.self::payroll_period_label($period),'','']); fclose($out); exit;
    }

    public static function save_employee(){
        if(!self::manager()) wp_die('Akses ditolak.'); check_admin_referer('eoms_save_employee'); global $wpdb; $t=self::table();
        $id=absint($_POST['id']??0); $data=[
            'nik'=>sanitize_text_field($_POST['nik']??''),'full_name'=>sanitize_text_field($_POST['full_name']??''),'position'=>sanitize_text_field($_POST['position']??''),
            'join_date'=>sanitize_text_field($_POST['join_date']??'')?:null,'employment_status'=>sanitize_text_field($_POST['employment_status']??'Tetap'),'phone'=>sanitize_text_field($_POST['phone']??''),
            'address'=>sanitize_textarea_field($_POST['address']??''),'emergency_name'=>sanitize_text_field($_POST['emergency_name']??''),'emergency_phone'=>sanitize_text_field($_POST['emergency_phone']??''),
            'basic_salary'=>max(0,(float)($_POST['basic_salary']??0)),'allowance'=>max(0,(float)($_POST['allowance']??0)),'bank_name'=>sanitize_text_field($_POST['bank_name']??''),'bank_account'=>sanitize_text_field($_POST['bank_account']??''),
            'active'=>!empty($_POST['active'])?1:0,'notes'=>sanitize_textarea_field($_POST['notes']??''),'updated_at'=>current_time('mysql')];
        if(!$data['nik']||!$data['full_name']) wp_die('NIK dan Nama wajib diisi.');
        if($id) $wpdb->update($t,$data,['id'=>$id]); else { $data['created_at']=current_time('mysql'); $wpdb->insert($t,$data); }
        wp_safe_redirect(admin_url('admin.php?page=eoms-employees&saved=1')); exit;
    }
    public static function delete_employee(){
        if(!self::owner()) wp_die('Khusus Owner.'); $id=absint($_GET['id']??0); check_admin_referer('eoms_delete_employee_'.$id); global $wpdb; $e=self::emp_by_id($id); if($e&&$e->wp_user_id) delete_user_meta($e->wp_user_id,self::META_EMPLOYEE_ID); if($id) $wpdb->delete(self::table(),['id'=>$id]); wp_safe_redirect(admin_url('admin.php?page=eoms-employees')); exit;
    }
    public static function save_access(){
        if(!self::owner()) wp_die('Khusus Owner.'); $uid=absint($_POST['user_id']??0); check_admin_referer('eoms_save_access_'.$uid); $u=get_userdata($uid); if(!$u) wp_die('User tidak ditemukan.');
        $a=sanitize_text_field($_POST['access']??''); $eid=absint($_POST['employee_id']??0);
        if(user_can($u,'administrator')) delete_user_meta($uid,self::META_ACCESS); elseif(in_array($a,['hr','employee'],true)) update_user_meta($uid,self::META_ACCESS,$a); else delete_user_meta($uid,self::META_ACCESS);
        global $wpdb; $t=self::table(); $wpdb->update($t,['wp_user_id'=>null,'updated_at'=>current_time('mysql')],['wp_user_id'=>$uid]); delete_user_meta($uid,self::META_EMPLOYEE_ID);
        if($eid){ $wpdb->update($t,['wp_user_id'=>null,'updated_at'=>current_time('mysql')],['id'=>$eid]); $wpdb->update($t,['wp_user_id'=>$uid,'updated_at'=>current_time('mysql')],['id'=>$eid]); update_user_meta($uid,self::META_EMPLOYEE_ID,$eid); }
        wp_safe_redirect(admin_url('admin.php?page=eoms-access&saved=1')); exit;
    }

    public static function shortcode_mobile(){
        if(!is_user_logged_in()) return '<div class="eoms-mobile"><div class="eoms-card"><h2>EOMS Mobile</h2><p>Silakan login.</p><a class="eoms-btn primary" href="'.esc_url(wp_login_url(get_permalink())).'">Masuk</a></div></div>';
        $a=self::access(); if(!$a) return '<div class="eoms-mobile"><div class="eoms-card"><h2>Akses belum aktif</h2><p>Akun ini belum diberi akses EOMS.</p></div></div>';
        $u=wp_get_current_user();
        $c=self::counts(); $as=self::attendance_summary(); $ls=self::leave_summary(); $cs=self::cash_summary(); $ps=self::payroll_summary();
        $e=self::emp_by_user($u->ID);
        $today=$e?self::attendance_today($e->id):null;
        $today_leave=$e?self::approved_leave_for_day($e->id,self::today()):null;
        $full_day_leave=$today_leave && in_array($today_leave->request_type,['Izin Tidak Masuk','Sakit','Cuti'],true);
        $leaves=$e?self::employee_leaves($e->id,5):[];
        $employee_cash=$e?self::employee_cash_advances($e->id,6):[];
        $employee_cash_summary=$e?self::employee_cash_summary($e->id):['pending'=>0,'approved'=>0,'outstanding'=>0];
        $employee_payroll=$e?self::employee_payrolls($e->id,6):[];
        $current_attendance_bonus=$e?self::attendance_bonus_summary($e->id,self::payroll_period_default()):null;
        ob_start(); ?>
        <div class="eoms-mobile"><div class="eoms-mobilehead"><div class="eoms-logo">EO</div><div><b>EOMS</b><small><?php echo esc_html($u->display_name); ?> · v<?php echo EOMS_VERSION; ?></small></div><a class="eoms-btn" href="<?php echo esc_url(wp_logout_url(home_url('/eoms-mobile/'))); ?>">Keluar</a></div>
        <?php if(!empty($_GET['attendance'])){ ?><div class="eoms-success"><?php echo $_GET['attendance']==='in_ok'?'Absen masuk berhasil disimpan.':'Absen pulang berhasil disimpan.'; ?></div><?php } ?>
        <?php if(!empty($_GET['leave'])){ ?><div class="eoms-success"><?php echo $_GET['leave']==='submitted'?'Pengajuan berhasil dikirim dan menunggu approval.':'Pengajuan berhasil dibatalkan.'; ?></div><?php } ?>
        <?php if(!empty($_GET['cash_advance'])){ ?><div class="eoms-success"><?php echo $_GET['cash_advance']==='submitted'?'Pengajuan kasbon berhasil dikirim ke Owner.':'Pengajuan kasbon berhasil dibatalkan.'; ?></div><?php } ?>
        <?php if(in_array($a,['owner','hr'],true)){ ?>
          <div class="eoms-hero"><small>MINI HRD</small><h2>Dashboard Kantor</h2><p>Kelola SDM, kehadiran, izin, kasbon, dan payroll karyawan.</p></div>
          <div class="eoms-grid">
            <div class="eoms-stat"><small>Karyawan Aktif</small><strong><?php echo $c['active']; ?></strong></div>
            <div class="eoms-stat"><small>Hadir Hari Ini</small><strong><?php echo $as['present']; ?></strong></div>
            <div class="eoms-stat"><small>Izin Menunggu</small><strong><?php echo $ls['pending']; ?></strong></div>
            <div class="eoms-stat"><small>Kasbon Menunggu</small><strong><?php echo $cs['pending']; ?></strong></div><div class="eoms-stat"><small>Payroll Bulan Ini</small><strong><?php echo $ps['count']; ?></strong></div>
          </div>
          <div class="eoms-card">
            <div class="eoms-card-title"><div><small>KASBON</small><h3>Ringkasan</h3></div></div>
            <div class="eoms-cash-summary"><div><small>Berjalan</small><b><?php echo (int)$cs['active']; ?></b></div><div><small>Total Sisa</small><b><?php echo esc_html(self::money($cs['outstanding'])); ?></b></div></div>
          </div>
          <div class="eoms-card"><div class="eoms-actions"><a class="eoms-btn primary" href="<?php echo esc_url(admin_url('admin.php?page=eoms-employees')); ?>">Master Karyawan</a><a class="eoms-btn" href="<?php echo esc_url(admin_url('admin.php?page=eoms-attendance')); ?>">Rekap Absensi</a><a class="eoms-btn" href="<?php echo esc_url(admin_url('admin.php?page=eoms-leave')); ?>">Izin & Cuti</a><a class="eoms-btn" href="<?php echo esc_url(admin_url('admin.php?page=eoms-cash-advance')); ?>">Kasbon</a><a class="eoms-btn" href="<?php echo esc_url(admin_url('admin.php?page=eoms-payroll')); ?>">Payroll</a><a class="eoms-btn" href="<?php echo esc_url(admin_url('admin.php?page=eoms-office-cash')); ?>">Kas Kantor</a><?php if($a==='owner'){ ?><a class="eoms-btn" href="<?php echo esc_url(admin_url('admin.php?page=eoms-access')); ?>">Hak Akses</a><?php } ?></div></div>
        <?php } ?>

        <?php if($a==='employee'){ ?>
          <div class="eoms-hero"><small>KARYAWAN</small><h2>Halo, <?php echo esc_html($e->full_name??$u->display_name); ?></h2><p>Absensi, izin, cuti, kasbon, dan slip gaji dapat diakses dari HP.</p></div>
        <?php } elseif(in_array($a,['owner','hr'],true) && $e){ ?>
          <div class="eoms-card eoms-personal-panel"><div class="eoms-card-title"><div><small>PANEL PRIBADI</small><h3><?php echo esc_html($e->full_name); ?></h3></div><span class="eoms-pill green">Karyawan Aktif</span></div><p class="muted">Akun pengelola ini juga terhubung ke Master Karyawan, jadi tetap dapat melakukan absensi dan mengakses data pribadi.</p></div>
        <?php } ?>

          <?php if($e){ ?>
          <div class="eoms-card eoms-attendance-card">
            <div class="eoms-card-title"><div><small>ABSENSI HARI INI</small><h3><?php echo esc_html(current_datetime()->format('d F Y')); ?></h3></div><?php if($full_day_leave){ ?><span class="eoms-att-badge leave"><?php echo esc_html($today_leave->request_type); ?></span><?php } else { ?><span class="eoms-att-badge <?php echo ($today && $today->attendance_status==='Terlambat')?'late':'ok'; ?>"><?php echo esc_html(self::attendance_status_label($today)); ?></span><?php } ?></div>
            <div class="eoms-att-times"><div><small>Masuk</small><b><?php echo esc_html(self::time_label($today->checkin_time??'')); ?></b></div><div><small>Pulang</small><b><?php echo esc_html(self::time_label($today->checkout_time??'')); ?></b></div><?php if($today && (int)$today->late_minutes>0){ ?><div><small>Terlambat</small><b><?php echo (int)$today->late_minutes; ?> menit</b></div><?php } ?></div>
            <?php if($full_day_leave){ ?><div class="eoms-leave-day"><b><?php echo esc_html($today_leave->request_type); ?> disetujui.</b> Absensi tidak diwajibkan untuk hari ini.</div><?php } elseif(!$today || !$today->checkin_time){ self::attendance_form('in'); } elseif(!$today->checkout_time){ self::attendance_form('out'); } else { ?><div class="eoms-success compact">Absensi hari ini lengkap.</div><?php } ?>
          </div>
          <?php if($current_attendance_bonus){ ?>
          <div class="eoms-card eoms-att-bonus-card">
            <div class="eoms-card-title"><div><small>BONUS ABSENSI 4 MINGGU</small><h3><?php echo esc_html(self::money($current_attendance_bonus['amount'])); ?> / Rp 200.000</h3></div><span class="eoms-pill green"><?php echo (int)$current_attendance_bonus['earned_weeks']; ?>/4 minggu lolos</span></div>
            <div class="eoms-att-bonus-weeks">
              <?php foreach($current_attendance_bonus['weeks'] as $bw){ ?><div class="<?php echo esc_attr($bw['status']); ?>"><small>Minggu <?php echo (int)$bw['week']; ?></small><b><?php echo esc_html($bw['label']); ?></b><span><?php echo esc_html(self::money($bw['bonus'])); ?></span><?php if(!empty($bw['late_dates'])){ ?><em>Terlambat: <?php echo esc_html(implode(', ',array_map(function($d){ return wp_date('d/m',strtotime($d),wp_timezone()); },$bw['late_dates']))); ?></em><?php } ?><?php if(!empty($bw['absent_dates'])){ ?><em>Tidak masuk: <?php echo esc_html(implode(', ',array_map(function($d){ return wp_date('d/m',strtotime($d),wp_timezone()); },$bw['absent_dates']))); ?></em><?php } ?></div><?php } ?>
            </div>
            <small class="eoms-help">Mulai berlaku 1 September 2026. Aturan: Rp50.000 per minggu. Minggu libur. Terlambat setelah 07.15 atau tidak masuk minimal 1 hari membuat bonus minggu tersebut hangus. Absensi sebelum 1 September tidak dihitung.</small>
          </div>
          <?php } ?>
          <div class="eoms-card eoms-leave-card">
            <div class="eoms-card-title"><div><small>IZIN / SAKIT / CUTI</small><h3>Pengajuan Saya</h3></div></div>
            <details>
              <summary><b>➕ Buat Pengajuan Baru</b></summary>
              <form class="eoms-leave-form" method="post" enctype="multipart/form-data" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <?php wp_nonce_field('eoms_submit_leave'); ?>
                <input type="hidden" name="action" value="eoms_submit_leave">
                <label>Jenis Pengajuan<select name="request_type" required><?php foreach(self::leave_types() as $key=>$label){ ?><option value="<?php echo esc_attr($key); ?>"><?php echo esc_html($label); ?></option><?php } ?></select></label>
                <div class="eoms-leave-dates"><label>Tanggal Mulai<input type="date" name="start_date" required value="<?php echo esc_attr(self::today()); ?>"></label><label>Tanggal Selesai<input type="date" name="end_date" required value="<?php echo esc_attr(self::today()); ?>"></label></div>
                <div class="eoms-leave-dates"><label>Jam Mulai <small>(opsional)</small><input type="time" name="start_time"></label><label>Jam Selesai <small>(opsional)</small><input type="time" name="end_time"></label></div>
                <label>Alasan<textarea name="reason" rows="3" required placeholder="Jelaskan alasan pengajuan"></textarea></label>
                <label>Lampiran <small>(opsional, gambar/PDF maks. 8 MB)</small><input type="file" name="leave_attachment" accept="image/*,application/pdf"></label>
                <button class="eoms-btn primary" type="submit">Kirim Pengajuan</button>
              </form>
            </details>
            <div class="eoms-leave-history">
              <h4>Riwayat Terbaru</h4>
              <?php if(!$leaves){ ?><p class="muted">Belum ada pengajuan.</p><?php } else foreach($leaves as $lr){ ?>
                <div class="eoms-leave-item">
                  <div><b><?php echo esc_html($lr->request_type); ?></b><small><?php echo esc_html(wp_date('d/m/Y',strtotime($lr->start_date),wp_timezone())); ?><?php if($lr->end_date!==$lr->start_date) echo ' - '.esc_html(wp_date('d/m/Y',strtotime($lr->end_date),wp_timezone())); ?></small></div>
                  <div class="eoms-leave-side"><span class="eoms-leave-badge <?php echo esc_attr($lr->status); ?>"><?php echo esc_html(self::leave_status_label($lr->status)); ?></span><?php if($lr->status==='pending'){ ?><a class="eoms-cancel-link" onclick="return confirm('Batalkan pengajuan ini?')" href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=eoms_cancel_leave&id='.$lr->id),'eoms_cancel_leave_'.$lr->id)); ?>">Batalkan</a><?php } ?></div>
                </div>
              <?php } ?>
            </div>
          </div>

          <div class="eoms-card eoms-cash-card">
            <div class="eoms-card-title"><div><small>KASBON KARYAWAN</small><h3>Kasbon Saya</h3></div><span class="eoms-cash-total"><?php echo esc_html(self::money($employee_cash_summary['outstanding'])); ?></span></div>
            <div class="eoms-cash-mini-summary">
              <div><small>Sisa Kasbon</small><b><?php echo esc_html(self::money($employee_cash_summary['outstanding'])); ?></b></div>
              <div><small>Menunggu</small><b><?php echo (int)$employee_cash_summary['pending']; ?></b></div>
            </div>
            <details>
              <summary><b>➕ Ajukan Kasbon</b></summary>
              <form class="eoms-leave-form eoms-cash-form" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <?php wp_nonce_field('eoms_submit_cash_advance'); ?>
                <input type="hidden" name="action" value="eoms_submit_cash_advance">
                <label>Nominal Kasbon<input type="number" name="requested_amount" min="1" step="1000" required placeholder="Contoh: 500000"></label>
                <label>Rencana Potongan per Bulan <small>(opsional)</small><input type="number" name="requested_installment" min="0" step="1000" placeholder="Contoh: 250000"></label>
                <label>Alasan<textarea name="reason" rows="3" required placeholder="Jelaskan kebutuhan kasbon"></textarea></label>
                <button class="eoms-btn primary" type="submit">Kirim ke Owner</button>
                <small class="eoms-help">Kasbon baru menjadi utang setelah disetujui dan dicairkan oleh Owner.</small>
              </form>
            </details>
            <div class="eoms-cash-history">
              <h4>Riwayat Terbaru</h4>
              <?php if(!$employee_cash){ ?><p class="muted">Belum ada pengajuan kasbon.</p><?php } else foreach($employee_cash as $cr){ $remaining=self::cash_remaining($cr); ?>
                <div class="eoms-cash-item">
                  <div><b><?php echo esc_html(self::money($cr->requested_amount)); ?></b><small><?php echo esc_html(wp_date('d/m/Y',strtotime($cr->created_at),wp_timezone())); ?> · <?php echo esc_html($cr->reason); ?></small><?php if(in_array($cr->status,['disbursed','settled'],true)){ ?><small>Sisa: <b><?php echo esc_html(self::money($remaining)); ?></b></small><?php } ?></div>
                  <div class="eoms-leave-side"><span class="eoms-cash-badge <?php echo esc_attr($cr->status); ?>"><?php echo esc_html(self::cash_status_label($cr->status)); ?></span><?php if($cr->status==='pending'){ ?><a class="eoms-cancel-link" onclick="return confirm('Batalkan pengajuan kasbon ini?')" href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=eoms_cancel_cash_advance&id='.$cr->id),'eoms_cancel_cash_advance_'.$cr->id)); ?>">Batalkan</a><?php } ?></div>
                </div>
              <?php } ?>
            </div>
          </div>

          <div class="eoms-card eoms-payroll-mobile">
            <div class="eoms-card-title"><div><small>PAYROLL</small><h3>Slip Gaji Saya</h3></div></div>
            <?php if(!$employee_payroll){ ?><p class="muted">Belum ada slip gaji.</p><?php } else foreach($employee_payroll as $pr){ ?>
              <details class="eoms-slip-mobile"><summary><div><b><?php echo esc_html(self::payroll_period_label($pr->payroll_period)); ?></b><small><?php echo esc_html(self::payroll_status_label($pr->status)); ?></small></div><strong><?php echo esc_html(self::money($pr->net_pay)); ?></strong></summary>
                <div class="eoms-slip-lines compact">
                  <div><span>Gaji Pokok</span><b><?php echo esc_html(self::money($pr->basic_salary)); ?></b></div><div><span>Tunjangan</span><b><?php echo esc_html(self::money($pr->allowance)); ?></b></div><div><span>Bonus Absensi</span><b><?php echo esc_html(self::money($pr->attendance_bonus)); ?></b></div><div><span>Lembur + Bonus Lain + Tambahan</span><b><?php echo esc_html(self::money($pr->overtime_pay+$pr->bonus+$pr->other_addition)); ?></b></div><div class="deduct"><span>Potongan Kasbon</span><b>- <?php echo esc_html(self::money($pr->cash_advance_deduction)); ?></b></div><div class="deduct"><span>Potongan Lain</span><b>- <?php echo esc_html(self::money($pr->other_deduction)); ?></b></div><div class="net"><span>Gaji Bersih</span><b><?php echo esc_html(self::money($pr->net_pay)); ?></b></div>
                </div>
              </details>
            <?php } ?>
          </div>

          <div class="eoms-card"><h3>Profil Saya</h3><div class="eoms-profile"><div><small>NIK</small><b><?php echo esc_html($e->nik); ?></b></div><div><small>Jabatan</small><b><?php echo esc_html($e->position?:'-'); ?></b></div><div><small>Status</small><b><?php echo esc_html($e->employment_status); ?></b></div><div><small>Tanggal Masuk</small><b><?php echo esc_html($e->join_date?:'-'); ?></b></div></div></div>
          <?php } else { ?>
            <div class="eoms-card"><div class="eoms-alert"><?php echo in_array($a,['owner','hr'],true) ? 'Akun pengelola belum dihubungkan ke Master Karyawan. Agar akun ini juga bisa absen, hubungkan akun ke data karyawan melalui EOMS → Hak Akses.' : 'Akun belum dihubungkan ke data karyawan.'; ?></div></div>
          <?php } ?>
        </div>
        <?php return ob_get_clean();
    }

    public static function attendance_form($mode){
        $label=$mode==='in'?'Absen Masuk':'Absen Pulang';
        ?>
        <?php $gf=self::geofence_settings(); ?>
        <form class="eoms-att-form" method="post" enctype="multipart/form-data" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" data-eoms-attendance data-geofence-enabled="<?php echo !empty($gf['enabled'])?'1':'0'; ?>" data-workshop-lat="<?php echo esc_attr($gf['lat']); ?>" data-workshop-lng="<?php echo esc_attr($gf['lng']); ?>" data-radius="<?php echo esc_attr((int)$gf['radius']); ?>" data-max-accuracy="<?php echo esc_attr((int)$gf['max_accuracy']); ?>">
          <?php wp_nonce_field('eoms_submit_attendance'); ?>
          <input type="hidden" name="action" value="eoms_submit_attendance"><input type="hidden" name="mode" value="<?php echo esc_attr($mode); ?>">
          <input type="hidden" name="lat" value=""><input type="hidden" name="lng" value=""><input type="hidden" name="accuracy" value="">
          <div class="eoms-gps-status" data-gps-status>Lokasi GPS belum diambil.</div>
          <button type="button" class="eoms-btn eoms-gps-btn" data-gps-button>Ambil Lokasi GPS</button>
          <label class="eoms-selfie-label">Selfie wajib
            <input type="file" name="selfie" accept="image/*" capture="user" required>
          </label>
          <button type="submit" class="eoms-btn primary eoms-att-submit" disabled><?php echo esc_html($label); ?></button>
          <small class="eoms-help">Batas tepat waktu: 07.15 WIB. Jam absensi memakai waktu server. <?php if(!empty($gf['enabled'])){ ?>Absensi hanya dapat dilakukan dalam radius <?php echo (int)$gf['radius']; ?> m dari bengkel.<?php } ?></small>
        </form>
        <?php
    }

}
require_once __DIR__.'/includes/class-eoms-office-cash.php';
require_once __DIR__.'/includes/class-eoms-office-bank.php';
require_once __DIR__.'/includes/class-eoms-owner-report.php';
EOMS_Office::init();
EOMS_Office_Cash::init();
EOMS_Office_Bank::init();
EOMS_Office_Owner_Report::init();
