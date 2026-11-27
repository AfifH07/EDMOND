<?php
if (!defined('ABSPATH')) exit;

/**
 * QR PKB, read-only vehicle history, and warranty status.
 */
class EGMS_QR {
    private static $statuses = [
        'data_belum_lengkap'=>'Registrasi','menunggu_pemeriksaan'=>'Pemeriksaan','sedang_diagnosis'=>'Diagnosis',
        'menunggu_approval'=>'Menunggu Approval','estimasi_biaya'=>'Estimasi Biaya','sedang_repair'=>'Repair','sedang_testing'=>'Testing',
        'qc'=>'QC','selesai'=>'Selesai','tidak_dapat_direpair'=>'Tidak Dapat Direpair','diserahkan'=>'Diserahkan',
        'dokumentasi'=>'Dokumentasi','hasil_akhir'=>'Hasil Akhir'
    ];

    public static function init(){
        add_action('wp_enqueue_scripts',[__CLASS__,'assets']);
        add_action('admin_post_egms_mobile_save_warranty',[__CLASS__,'save_warranty']);
        add_action('template_redirect',[__CLASS__,'serve_scan'],0);
    }

    public static function activate(){
        global $wpdb;
        $t=self::tables();
        $charset=$wpdb->get_charset_collate();
        require_once ABSPATH.'wp-admin/includes/upgrade.php';
        dbDelta("CREATE TABLE {$t['qr_tokens']} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            case_id BIGINT UNSIGNED NOT NULL,
            token VARCHAR(64) NOT NULL,
            scan_count BIGINT UNSIGNED NOT NULL DEFAULT 0,
            last_scanned_at DATETIME NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY(id),
            UNIQUE KEY case_id(case_id),
            UNIQUE KEY token(token),
            KEY last_scanned_at(last_scanned_at)
        ) $charset;");
    }

    private static function tables(){
        if(class_exists('EGMS_DB')) return EGMS_DB::tables();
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

    private static function is_admin(){
        return current_user_can('egms_admin_access');
    }

    public static function assets(){
        if(!is_page('egms-mobile')) return;
        wp_enqueue_script('egms-qrcode-lib',EGMS_URL.'assets/qrcode.min.js',[],EGMS_VERSION,true);
        wp_enqueue_script('egms-qrcode',EGMS_URL.'assets/qr.js',['egms-qrcode-lib'],EGMS_VERSION,true);
    }

    private static function new_token(){
        try{
            return bin2hex(random_bytes(24));
        }catch(Exception $e){
            return wp_generate_password(48,false,false);
        }
    }

    private static function ensure_token($case_id){
        global $wpdb;$t=self::tables();$case_id=absint($case_id);
        $token=(string)$wpdb->get_var($wpdb->prepare("SELECT token FROM {$t['qr_tokens']} WHERE case_id=%d",$case_id));
        if($token!=='') return $token;
        for($i=0;$i<4;$i++){
            $candidate=self::new_token();
            $ok=$wpdb->insert($t['qr_tokens'],['case_id'=>$case_id,'token'=>$candidate]);
            if($ok) return $candidate;
            $token=(string)$wpdb->get_var($wpdb->prepare("SELECT token FROM {$t['qr_tokens']} WHERE case_id=%d",$case_id));
            if($token!=='') return $token;
        }
        return '';
    }

    /** Same destination as printed QR, for a reviewed final WhatsApp message. */
    public static function shareable_link($case_id) {
        if (!is_user_logged_in() || !current_user_can('egms_admin_access')) return '';
        $case_id=absint($case_id);
        return $case_id ? self::scan_url($case_id) : '';
    }

    private static function scan_url($case_id){
        $token=self::ensure_token($case_id);
        if($token==='') return '';
        return add_query_arg(['egms_pkb_qr'=>absint($case_id),'token'=>$token],home_url('/'));
    }

    private static function date_obj($date){
        $date=trim((string)$date);
        if($date==='') return null;
        try{return new DateTimeImmutable(substr($date,0,10),wp_timezone());}
        catch(Exception $e){return null;}
    }

    private static function days_between($from,$to){
        $a=self::date_obj($from);$b=self::date_obj($to);
        if(!$a||!$b) return null;
        return (int)$a->diff($b)->format('%r%a');
    }

    private static function warranty_state($case){
        $today=wp_date('Y-m-d');
        $until=self::date_obj($case->warranty_until??'');
        if(!$until){
            if((int)($case->warranty_days??0)>0){
                return ['key'=>'pending','label'=>'Garansi menunggu tanggal selesai','detail'=>(int)$case->warranty_days.' hari','days'=>null];
            }
            return ['key'=>'unset','label'=>'Garansi belum ditetapkan','detail'=>'Isi masa garansi setelah pekerjaan selesai.','days'=>null];
        }
        $remaining=self::days_between($today,$until->format('Y-m-d'));
        if($remaining===null) return ['key'=>'unset','label'=>'Garansi belum ditetapkan','detail'=>'-','days'=>null];
        if($remaining>=0){
            return ['key'=>'active','label'=>'Garansi aktif','detail'=>$remaining===0?'Berakhir hari ini':'Tersisa '.$remaining.' hari','days'=>$remaining];
        }
        return ['key'=>'expired','label'=>'Garansi berakhir','detail'=>'Lewat '.abs($remaining).' hari','days'=>$remaining];
    }

    private static function format_date($date,$with_time=false){
        if(!$date) return '-';
        $ts=strtotime((string)$date);
        if(!$ts) return '-';
        return wp_date($with_time?'d/m/Y H:i':'d/m/Y',$ts);
    }

    private static function status_label($status){
        return self::$statuses[$status]??ucwords(str_replace('_',' ',(string)$status));
    }

    private static function return_label($type){
        $labels=['warranty_claim'=>'Klaim Garansi','vehicle_return'=>'Kendaraan Kembali'];
        return $labels[$type]??ucwords(str_replace('_',' ',(string)$type));
    }

    private static function return_decision_label($decision){
        $labels=['pending'=>'Menunggu Keputusan','covered'=>'Ditanggung Garansi','partial'=>'Garansi Sebagian','rejected'=>'Tidak Ditanggung','paid'=>'Pekerjaan Berbayar'];
        return $labels[$decision]??ucwords(str_replace('_',' ',(string)$decision));
    }

    public static function mobile_case_panel($case_id,$case=null){
        if(!is_user_logged_in()) return;
        global $wpdb;$t=self::tables();$case_id=absint($case_id);
        if(!$case){
            $case=$wpdb->get_row($wpdb->prepare("SELECT c.*,v.plate_number,v.brand,v.model,v.year FROM {$t['cases']} c LEFT JOIN {$t['vehicles']} v ON v.id=c.vehicle_id WHERE c.id=%d",$case_id));
        }
        if(!$case) return;
        $url=self::scan_url($case_id);
        if($url==='') return;
        $warranty=self::warranty_state($case);
        $today=wp_date('Y-m-d');
        $elapsed=self::days_between($case->intake_date,$case->handover_at?substr($case->handover_at,0,10):$today);
        $since_handover=$case->handover_at?self::days_between(substr($case->handover_at,0,10),$today):null;
        $can_edit=self::is_admin();
        ?>
        <section class="egmsm-card egmsm-qr-card" id="egms-qr-pkb">
            <div class="egmsm-info-head"><div><h2>QR PKB &amp; Garansi</h2><p>Scan untuk membuka riwayat pekerjaan dalam mode baca saja.</p></div><span class="egmsm-qr-view-badge">VIEW ONLY</span></div>
            <div class="egmsm-qr-layout">
                <div class="egmsm-qr-box" data-egms-qr data-url="<?php echo esc_url($url);?>" data-filename="<?php echo esc_attr('QR-'.$case->case_code.'.png');?>"><div class="egmsm-qr-loading">Membuat QR...</div></div>
                <div class="egmsm-qr-meta">
                    <div class="egmsm-warranty-badge is-<?php echo esc_attr($warranty['key']);?>"><strong><?php echo esc_html($warranty['label']);?></strong><small><?php echo esc_html($warranty['detail']);?></small></div>
                    <dl>
                        <div><dt>Tanggal masuk</dt><dd><?php echo esc_html(self::format_date($case->intake_date));?></dd></div>
                        <div><dt>Lama penanganan</dt><dd><?php echo $elapsed===null?'-':esc_html(max(0,$elapsed).' hari');?></dd></div>
                        <div><dt>Tanggal selesai</dt><dd><?php echo esc_html(self::format_date($case->completion_date));?></dd></div>
                        <div><dt>Diserahkan</dt><dd><?php echo esc_html(self::format_date($case->handover_at,true));?><?php echo $since_handover!==null?' · '.esc_html(max(0,$since_handover).' hari lalu'):'';?></dd></div>
                        <div><dt>Garansi sampai</dt><dd><?php echo esc_html(self::format_date($case->warranty_until));?></dd></div>
                        <div><dt>Total scan</dt><dd><?php $scan=(int)$wpdb->get_var($wpdb->prepare("SELECT scan_count FROM {$t['qr_tokens']} WHERE case_id=%d",$case_id));echo esc_html($scan.' kali');?></dd></div>
                    </dl>
                </div>
            </div>
            <?php $vehicle_label=trim(implode(' ',array_filter([(string)($case->brand??''),(string)($case->model??''),(string)($case->year??'')])));?>
            <div class="egmsm-qr-actions egmsm-qr-actions-with-print">
                <button type="button" class="egmsm-primary egmsm-clabel-print" data-egms-clabel-print data-url="<?php echo esc_url($url);?>" data-case-code="<?php echo esc_attr((string)$case->case_code);?>" data-plate="<?php echo esc_attr((string)($case->plate_number??''));?>" data-customer="<?php echo esc_attr((string)($case->customer_name??''));?>" data-vehicle="<?php echo esc_attr($vehicle_label);?>">🖨️ Print Label CLabel</button>
                <a class="egmsm-primary egmsm-link-button" href="<?php echo esc_url($url);?>" target="_blank" rel="noopener">🔍 Buka Mode View</a>
                <button type="button" class="egmsm-secondary" data-egms-qr-download>⬇️ Unduh QR</button>
                <button type="button" class="egmsm-secondary" data-egms-qr-share data-url="<?php echo esc_url($url);?>" data-title="<?php echo esc_attr('Riwayat '.$case->case_code);?>">📤 Bagikan</button>
            </div>
            <div class="egmsm-clabel-tools" data-egms-clabel-tools>
                <label><span>Ukuran label</span><select data-egms-clabel-size aria-label="Ukuran label CLabel"><option value="40x30">40 × 30 mm</option><option value="50x30" selected>50 × 30 mm</option><option value="50x40">50 × 40 mm</option></select></label>
                <span class="egmsm-clabel-status" data-egms-clabel-status data-state="idle">CLabel CT221B · cek koneksi...</span>
            </div>
            <small class="egmsm-qr-security">QR membuka PKB mode baca saja. Print CLabel memakai Bluetooth langsung dari Chrome Android; saat pertama kali pilih/izinkan CT221B satu kali, berikutnya tombol Print akan memakai izin printer yang tersimpan.</small>

            <?php if($can_edit):?>
            <details class="egmsm-warranty-form-wrap">
                <summary>⚙️ Atur tanggal masuk, selesai &amp; garansi</summary>
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php'));?>" class="egmsm-form egmsm-warranty-form">
                    <input type="hidden" name="action" value="egms_mobile_save_warranty"><input type="hidden" name="case_id" value="<?php echo esc_attr($case_id);?>"><?php wp_nonce_field('egms_mobile_save_warranty_'.$case_id);?>
                    <div class="egmsm-form-grid">
                        <label>Tanggal masuk<input type="date" name="intake_date" required value="<?php echo esc_attr($case->intake_date);?>"></label>
                        <label>Tanggal selesai<input type="date" name="completion_date" value="<?php echo esc_attr($case->completion_date);?>" data-egms-completion-date></label>
                        <label>Masa garansi (hari)<input type="number" min="0" max="3650" name="warranty_days" value="<?php echo esc_attr((int)$case->warranty_days);?>" data-egms-warranty-days></label>
                        <label>Garansi sampai<input type="date" name="warranty_until" value="<?php echo esc_attr($case->warranty_until);?>" data-egms-warranty-until></label>
                        <label class="egmsm-check-label"><input type="checkbox" name="handover" value="1" <?php checked(!empty($case->handover_at));?>> Unit sudah diserahkan ke customer</label>
                    </div>
                    <label>Catatan / syarat garansi<textarea name="result_notes" rows="3" placeholder="Contoh: Garansi berlaku jika segel utuh dan tidak ada kerusakan akibat air."><?php echo esc_textarea($case->result_notes);?></textarea></label>
                    <button class="egmsm-primary" type="submit">Simpan Garansi</button>
                </form>
            </details>
            <?php endif;?>
        </section>
        <?php
    }

    public static function save_warranty(){
        $case_id=absint($_POST['case_id']??0);
        if(!is_user_logged_in() || !self::is_admin()) wp_die('Akses admin diperlukan.');
        check_admin_referer('egms_mobile_save_warranty_'.$case_id);
        global $wpdb;$t=self::tables();
        $case=$wpdb->get_row($wpdb->prepare("SELECT id,case_code,intake_date,handover_at,status FROM {$t['cases']} WHERE id=%d",$case_id));
        if(!$case) wp_die('PKB tidak ditemukan.');
        $intake=self::valid_date($_POST['intake_date']??'');
        if(!$intake) wp_die('Tanggal masuk wajib diisi dengan tanggal yang valid.');
        $completion=self::valid_date($_POST['completion_date']??'');
        if($completion && $completion<$intake) wp_die('Tanggal selesai tidak boleh lebih awal dari tanggal masuk.');
        $days=min(3650,max(0,absint($_POST['warranty_days']??0)));
        $until=self::valid_date($_POST['warranty_until']??'');
        $handover=!empty($_POST['handover']);
        if(!$completion && $handover) $completion=wp_date('Y-m-d');
        if(!$until && $days>0 && $completion){
            $base=self::date_obj($completion);
            if($base) $until=$base->modify('+'.$days.' days')->format('Y-m-d');
        }
        $data=[
            'intake_date'=>$intake,
            'completion_date'=>$completion?:null,
            'warranty_days'=>$days,
            'warranty_until'=>$until?:null,
            'result_notes'=>sanitize_textarea_field(wp_unslash($_POST['result_notes']??'')),
            'updated_at'=>current_time('mysql')
        ];
        if($handover){
            $data['handover_at']=$case->handover_at?:current_time('mysql');
            $data['status']='diserahkan';
        }
        $ok=$wpdb->update($t['cases'],$data,['id'=>$case_id]);
        if($ok===false) wp_die('Gagal menyimpan garansi: '.esc_html($wpdb->last_error));
        $wpdb->insert($t['logs'],[
            'case_id'=>$case_id,'status'=>$handover?'diserahkan':'hasil_akhir',
            'note'=>'Tanggal masuk, tanggal selesai, dan informasi garansi diperbarui dari EGMS Mobile.',
            'actor'=>wp_get_current_user()->display_name
        ]);
        wp_safe_redirect(add_query_arg(['case_id'=>$case_id,'egms_msg'=>'Tanggal masuk, tanggal selesai, dan data garansi berhasil disimpan.'],home_url('/egms-mobile/')).'#egms-qr-pkb');
        exit;
    }

    private static function valid_date($value){
        $value=sanitize_text_field(wp_unslash($value));
        if($value==='') return '';
        $date=DateTimeImmutable::createFromFormat('Y-m-d',$value,wp_timezone());
        return ($date && $date->format('Y-m-d')===$value)?$value:'';
    }

    public static function serve_scan(){
        if(empty($_GET['egms_pkb_qr'])) return;
        $case_id=absint($_GET['egms_pkb_qr']);
        $token=sanitize_text_field(wp_unslash($_GET['token']??''));
        global $wpdb;$t=self::tables();
        $valid=(int)$wpdb->get_var($wpdb->prepare("SELECT id FROM {$t['qr_tokens']} WHERE case_id=%d AND token=%s",$case_id,$token));
        if(!$case_id || $token==='' || !$valid){
            status_header(403);nocache_headers();header('X-Robots-Tag: noindex, nofollow, noarchive',true);
            self::render_error('QR PKB tidak valid atau sudah tidak tersedia.');exit;
        }
        $case=$wpdb->get_row($wpdb->prepare("SELECT c.*,v.plate_number,v.brand,v.model,v.year,v.transmission,r.return_type,r.returned_at,r.warranty_state_at_return,r.decision,r.decision_note,oc.case_code original_case_code FROM {$t['cases']} c LEFT JOIN {$t['vehicles']} v ON v.id=c.vehicle_id LEFT JOIN {$t['returns']} r ON r.return_case_id=c.id LEFT JOIN {$t['cases']} oc ON oc.id=r.original_case_id WHERE c.id=%d",$case_id));
        if(!$case){
            status_header(404);nocache_headers();header('X-Robots-Tag: noindex, nofollow, noarchive',true);
            self::render_error('Data PKB sudah tidak tersedia.');exit;
        }
        $wpdb->query($wpdb->prepare("UPDATE {$t['qr_tokens']} SET scan_count=scan_count+1,last_scanned_at=%s WHERE id=%d",current_time('mysql'),$valid));
        $history=$wpdb->get_results($wpdb->prepare("SELECT c.id,c.case_code,c.intake_date,c.completion_date,c.handover_at,c.status,c.system_type,c.module_vendor,c.module_code,c.complaint,c.result_status,c.result_notes,c.warranty_days,c.warranty_until,r.return_type,r.returned_at,r.warranty_state_at_return,r.decision,oc.case_code original_case_code FROM {$t['cases']} c LEFT JOIN {$t['returns']} r ON r.return_case_id=c.id LEFT JOIN {$t['cases']} oc ON oc.id=r.original_case_id WHERE c.vehicle_id=%d ORDER BY c.intake_date DESC,c.id DESC",$case->vehicle_id));
        $logs=$wpdb->get_results($wpdb->prepare("SELECT status,note,created_at FROM {$t['logs']} WHERE case_id=%d AND status<>'dokumentasi' ORDER BY id DESC LIMIT 25",$case_id));
        $media=$wpdb->get_results($wpdb->prepare("SELECT file_url,category,caption FROM {$t['media']} WHERE case_id=%d ORDER BY id DESC LIMIT 30",$case_id));
        $stock_parts=$wpdb->get_results($wpdb->prepare("SELECT p.part_code,p.name part_name,p.unit,SUM(m.qty) qty,'Stok inventory' source_label,MIN(m.id) sort_id FROM {$t['stock_movements']} m LEFT JOIN {$t['parts']} p ON p.id=m.part_id WHERE m.case_id=%d AND m.movement_type='out' GROUP BY m.part_id,p.part_code,p.name,p.unit ORDER BY MIN(m.id)",$case_id));
        $external_parts=$wpdb->get_results($wpdb->prepare("SELECT '' part_code,description part_name,unit,qty,'Di luar stok' source_label,id sort_id FROM {$t['items']} WHERE case_id=%d AND item_type='external_part' ORDER BY id ASC",$case_id));
        $parts=array_merge($stock_parts?:[],$external_parts?:[]);
        usort($parts,function($a,$b){return ((int)$a->sort_id)<=>((int)$b->sort_id);});
        $estimates=$wpdb->get_results($wpdb->prepare("SELECT item_type,description,qty,note FROM {$t['items']} WHERE case_id=%d AND item_type LIKE 'estimate_%%' ORDER BY id ASC",$case_id));
        if (!empty($_GET['egms_bukti_servis']) && class_exists('EGMS_Service_Report')) {
            $report_data = EGMS_Service_Report::get_data($case_id);
            if (!$report_data) { status_header(404); self::render_error('Data Bukti Servis tidak tersedia.'); exit; }
            EGMS_Service_Report::render_public($report_data[0],$report_data[1],$report_data[2],self::scan_url($case_id));
            exit;
        }
        self::render_scan_page($case,$history,$logs,$media,$parts,$estimates);
        exit;
    }

    private static function render_scan_page($case,$history,$logs,$media,$parts,$estimates){
        $warranty=self::warranty_state($case);
        $today=wp_date('Y-m-d');
        $elapsed=self::days_between($case->intake_date,$case->handover_at?substr($case->handover_at,0,10):$today);
        $since_intake=self::days_between($case->intake_date,$today);
        $vehicle=trim($case->brand.' '.$case->model.' '.$case->year);
        $module=trim($case->system_type.' '.$case->module_vendor.' '.$case->module_code);
        $photo_labels=['modul'=>'Modul','pcb_sebelum'=>'PCB sebelum repair','pcb_sesudah'=>'PCB sesudah repair','testing'=>'Testing','qc'=>'QC','kendaraan'=>'Kendaraan','lainnya'=>'Lainnya'];
        nocache_headers();header('X-Robots-Tag: noindex, nofollow, noarchive',true);header('Content-Type: text/html; charset='.get_bloginfo('charset'));
        ?><!doctype html><html lang="id"><head><meta charset="<?php echo esc_attr(get_bloginfo('charset'));?>"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover"><meta name="robots" content="noindex,nofollow,noarchive"><meta name="theme-color" content="#0f172a"><title><?php echo esc_html('Riwayat '.$case->case_code.' - EGMS');?></title>
        <style>
        :root{--navy:#0f172a;--blue:#1d4ed8;--bg:#eef2f7;--card:#fff;--line:#e2e8f0;--muted:#64748b;--green:#166534;--red:#b91c1c;--orange:#9a3412}*{box-sizing:border-box}body{margin:0;background:var(--bg);font-family:system-ui,-apple-system,Segoe UI,Roboto,sans-serif;color:var(--navy)}.head{background:linear-gradient(135deg,#0f172a,#1e3a8a);color:#fff;padding:22px 16px}.wrap{width:min(820px,100%);margin:auto}.brand{display:flex;align-items:center;justify-content:space-between;gap:12px}.brand>div{display:flex;align-items:center;gap:10px}.logo{display:grid;place-items:center;width:44px;height:44px;border-radius:13px;background:#050505;overflow:hidden;flex:none}.logo img{display:block;width:100%;height:100%;object-fit:cover}.brand small{display:block;color:#cbd5e1}.view{padding:7px 10px;border:1px solid #ffffff55;border-radius:999px;color:#dbeafe;font-size:11px;font-weight:900;letter-spacing:.08em}.head h1{margin:22px 0 4px;font-size:30px}.head p{margin:0;color:#cbd5e1}.main{width:min(820px,100%);margin:auto;padding:14px 13px 44px}.card{background:#fff;border:1px solid var(--line);border-radius:17px;padding:16px;margin-bottom:13px;box-shadow:0 7px 24px #0f172a0a}.card h2{margin:0 0 13px;font-size:19px}.status-row{display:flex;justify-content:space-between;align-items:flex-start;gap:12px}.pill,.warranty{display:inline-flex;border-radius:999px;padding:8px 11px;font-weight:850}.pill{background:#dbeafe;color:#1e40af}.warranty{flex-direction:column;border-radius:12px}.warranty small{font-weight:650;margin-top:2px}.warranty.active{background:#dcfce7;color:var(--green)}.warranty.expired{background:#fee2e2;color:var(--red)}.warranty.pending,.warranty.unset{background:#fff7ed;color:var(--orange)}.grid{display:grid;grid-template-columns:repeat(3,1fr);gap:10px}.info{border-top:1px solid var(--line);padding-top:9px}.info span{display:block;color:var(--muted);font-size:11px}.info strong{display:block;margin-top:3px;overflow-wrap:anywhere}.note{white-space:pre-line;line-height:1.5}.history{display:grid;gap:10px}.visit{border:1px solid var(--line);border-radius:13px;padding:12px;background:#f8fafc}.visit.current{border-color:#93c5fd;background:#eff6ff}.visit-top{display:flex;justify-content:space-between;gap:8px}.visit h3{margin:8px 0 3px;font-size:17px}.visit p{margin:0;color:#475569}.visit dl{display:grid;grid-template-columns:repeat(3,1fr);gap:7px;margin:10px 0 0}.visit dt{font-size:10px;color:var(--muted)}.visit dd{margin:2px 0 0;font-weight:750}.timeline article{border-left:3px solid #93c5fd;padding:0 0 16px 13px;margin-left:4px}.timeline article:last-child{padding-bottom:0}.timeline p{margin:5px 0;white-space:pre-line;line-height:1.45}.timeline time{font-size:11px;color:var(--muted)}.parts{display:grid;gap:8px}.parts article{display:flex;justify-content:space-between;gap:10px;border-bottom:1px solid var(--line);padding-bottom:8px}.parts article:last-child{border-bottom:0}.parts small{color:var(--muted)}.gallery{display:grid;grid-template-columns:repeat(3,1fr);gap:8px}.photo{position:relative;aspect-ratio:1;border:0;padding:0;border-radius:12px;overflow:hidden;background:#e2e8f0}.photo img{width:100%;height:100%;object-fit:cover}.photo span{position:absolute;left:5px;right:5px;bottom:5px;background:#000b;color:#fff;padding:5px;border-radius:7px;font-size:10px;text-align:left}.empty{color:var(--muted)}.read-only{background:#ecfeff;border-color:#a5f3fc;color:#155e75;line-height:1.5}.return-pill{display:inline-flex;margin:7px 6px 0 0;padding:5px 9px;border-radius:999px;background:#ede9fe;color:#5b21b6;font-size:10px;font-weight:900}.visit-return{display:flex;align-items:center;gap:8px;flex-wrap:wrap;margin:8px 0}.visit-return .return-pill{margin:0}.visit-return small{color:var(--muted);font-weight:700}.foot{text-align:center;color:var(--muted);font-size:12px;padding:0 16px 24px}.viewer[hidden]{display:none}.viewer{position:fixed;inset:0;z-index:99;background:#050505;color:#fff;display:flex;flex-direction:column}.viewer-bar{display:flex;align-items:center;gap:10px;padding:calc(env(safe-area-inset-top,0px) + 10px) 12px 10px;background:#111827}.viewer-bar button{border:1px solid #ffffff55;background:#ffffff12;color:#fff;border-radius:10px;padding:9px 12px;font-weight:800}.viewer-stage{flex:1;display:flex;align-items:center;justify-content:center;min-height:0;padding:8px}.viewer-stage img{max-width:100%;max-height:100%;object-fit:contain}.viewer-caption{padding:10px 14px calc(env(safe-area-inset-bottom,0px) + 10px);background:#111827}@media(max-width:620px){.grid{grid-template-columns:1fr 1fr}.gallery{grid-template-columns:repeat(2,1fr)}.visit dl{grid-template-columns:1fr 1fr}.head h1{font-size:26px}}
        /* EGMS v5.2 - QR customer view friendly */
        html{scroll-behavior:smooth}.scan-jump{position:sticky;top:0;z-index:30;border-bottom:1px solid #dbe3ec;background:#eef2f7e8;backdrop-filter:blur(10px)}.scan-jump .wrap{display:flex;gap:7px;overflow-x:auto;padding:9px 13px;scrollbar-width:none}.scan-jump .wrap::-webkit-scrollbar{display:none}.scan-jump a{flex:0 0 auto;padding:8px 12px;border:1px solid #d8e0ea;border-radius:999px;background:#fff;color:#334155;text-decoration:none;font-size:11px;font-weight:850;box-shadow:0 4px 12px #0f172a0c}.card[id]{scroll-margin-top:67px}.card{border-radius:19px;box-shadow:0 8px 26px #0f172a0d}.card h2{display:flex;align-items:center;gap:9px}.card h2:before{display:grid;place-items:center;flex:0 0 32px;width:32px;height:32px;border-radius:10px;background:#eff6ff;color:#1d4ed8;font-size:15px}.card#scan-waktu h2:before{content:"⏱"}.card#scan-info h2:before{content:"🔧"}.card#scan-riwayat h2:before{content:"↩"}.card#scan-progres h2:before{content:"✓"}.card#scan-foto h2:before{content:"📷"}.card#scan-status{border-top:5px solid #2563eb}.visit{box-shadow:0 4px 13px #0f172a08}.visit.current{border-left:5px solid #2563eb}.timeline article{position:relative}.timeline article:before{content:"";position:absolute;left:-8px;top:1px;width:10px;height:10px;border-radius:50%;background:#2563eb;border:3px solid #dbeafe}.read-only{border-left:5px solid #0891b2}.head{background:linear-gradient(140deg,#0f172a,#1d4ed8 70%,#0ea5e9)}
        @media(max-width:620px){.scan-jump .wrap{padding-left:13px;padding-right:13px}.status-row{flex-direction:column}.warranty{width:100%}.card{padding:15px}.card h2{font-size:18px}}

        
        /* EGMS v5.9.1 — pelanggan compact dashboard, no new database/endpoint. */
        .head{padding:15px 15px 17px}.head h1{margin:14px 0 3px;font-size:25px;line-height:1.2}.head p{font-size:14px}.brand b{font-size:15px}.brand small{font-size:12px}.view{white-space:nowrap;font-size:10px;padding:7px 9px}
        .main{padding:13px 13px 32px}.card{padding:15px;margin-bottom:11px}.scan-overview{border-top:4px solid #2563eb;padding:14px}.scan-overview h2{font-size:18px;margin:0 0 12px}
        .scan-overview .status-row{display:grid;grid-template-columns:1fr 1fr;gap:9px;align-items:stretch}.scan-status-box,.scan-overview .warranty{min-width:0;border-radius:13px;padding:10px 11px;background:#f1f5f9;display:flex;flex-direction:column;align-items:flex-start;justify-content:center;gap:5px}.scan-overview .warranty.active{background:#dcfce7}.scan-overview .warranty.expired{background:#fee2e2}.scan-overview .warranty.pending,.scan-overview .warranty.unset{background:#fff7ed}
        .scan-eyebrow{font-size:11px;color:#64748b;font-weight:700}.scan-overview .pill{font-size:13px;padding:6px 9px;max-width:100%;overflow-wrap:anywhere}.scan-overview .warranty strong{font-size:13px;line-height:1.3}.scan-overview .warranty small{font-size:11px;line-height:1.35;margin:0}.scan-overview .return-pill{font-size:10px}
        .scan-glance{display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-top:12px;padding-top:10px;border-top:1px solid #e2e8f0}.scan-glance div{min-width:0}.scan-glance span{display:block;font-size:11px;color:#64748b}.scan-glance strong{display:block;font-size:13px;margin-top:2px}
        .scan-shortcuts{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:9px;margin:12px 0 13px}.scan-shortcuts a{display:flex;flex-direction:column;gap:6px;align-items:center;justify-content:center;min-height:74px;border:1px solid #dce6f6;border-radius:15px;background:#fff;text-decoration:none;color:#1e293b;box-shadow:0 4px 15px #0f172a08;padding:9px 5px}.scan-shortcuts a span{display:grid;place-items:center;width:32px;height:32px;background:#eff6ff;border-radius:10px;font-size:19px}.scan-shortcuts b{font-size:11px;font-weight:800;text-align:center}.scan-shortcuts a:focus-visible,.scan-report-link:focus-visible,.scan-detail summary:focus-visible{outline:3px solid #60a5fa;outline-offset:2px}
        .scan-report-link{display:flex;gap:11px;align-items:center;text-decoration:none;color:#0f172a;border:1px solid #bfdbfe;border-radius:16px;padding:13px 14px;margin:0 0 12px;background:#eff6ff}.scan-report-icon{display:grid;place-items:center;flex:none;width:40px;height:40px;border-radius:12px;background:#dbeafe;font-size:22px}.scan-report-link strong{display:block;font-size:14px}.scan-report-link small{display:block;font-size:11px;color:#475569;margin-top:3px}.scan-report-link .scan-arrow{margin-left:auto;font-size:25px;color:#2563eb}
        .scan-detail{padding:0;overflow:hidden;scroll-margin-top:12px}.scan-detail summary{cursor:pointer;list-style:none;display:flex;align-items:center;gap:10px;padding:14px;min-height:67px}.scan-detail summary::-webkit-details-marker{display:none}.scan-detail-icon{display:grid;place-items:center;flex:none;width:39px;height:39px;background:#eff6ff;border-radius:11px;font-size:19px}.scan-detail-title{display:block;flex:1;min-width:0}.scan-detail-title strong{display:block;font-size:15px}.scan-detail-title small{display:block;font-size:11px;color:#64748b;margin-top:2px;line-height:1.3}.scan-chevron{font-size:23px;font-weight:800;color:#2563eb;transition:transform .15s}.scan-detail[open] .scan-chevron{transform:rotate(180deg)}.scan-detail[open] summary{border-bottom:1px solid #e2e8f0}.scan-detail-content{padding:15px}.scan-detail-content .info:first-child{border-top:0}.scan-detail-content .grid{gap:10px}.scan-privacy{font-size:11px;color:#64748b;text-align:center;margin:18px 0 4px;line-height:1.55}
        @media(max-width:620px){.head h1{font-size:22px}.scan-overview .status-row{display:grid;grid-template-columns:1fr 1fr}.scan-overview .warranty{width:auto}.scan-overview .pill{font-size:12px}.scan-detail-title strong{font-size:14px}}
        @media(max-width:350px){.scan-shortcuts{gap:6px}.scan-shortcuts a{padding:7px 3px}.scan-overview .status-row{gap:7px}.scan-overview .status-row>*{padding:8px}}
        @media(prefers-reduced-motion:reduce){.scan-chevron{transition:none}}
</style></head><body>
        <header class="head"><div class="wrap"><div class="brand"><div><span class="logo"><img src="<?php echo esc_url(EGMS_URL . "assets/edmond-logo.png"); ?>" alt="Logo Edmond Auto Garage" width="44" height="44"></span><span><b>Edmond Auto Garage</b><small>Riwayat servis &amp; garansi EGMS</small></span></div><span class="view">MODE VIEW</span></div><h1><?php echo esc_html($case->plate_number);?></h1><p><?php echo esc_html(trim($vehicle.' · '.$case->case_code,' ·'));?></p></div></header>
        
        <main class="main">
            <section class="card scan-overview" id="scan-status">
                <h2>Ringkasan Pekerjaan</h2>
                <div class="status-row">
                    <div class="scan-status-box"><span class="scan-eyebrow">Status PKB</span><span class="pill"><?php echo esc_html(self::status_label($case->status));?></span><?php if(!empty($case->return_type)):?><span class="return-pill"><?php echo esc_html(self::return_label($case->return_type));?></span><?php endif;?></div>
                    <div class="warranty <?php echo esc_attr($warranty['key']);?>"><strong><?php echo esc_html($warranty['label']);?></strong><small><?php echo esc_html($warranty['detail']);?></small></div>
                </div>
                <div class="scan-glance"><div><span>Masuk</span><strong><?php echo esc_html(self::format_date($case->intake_date));?></strong></div><div><span>Selesai</span><strong><?php echo esc_html(self::format_date($case->completion_date));?></strong></div></div>
            </section>
            <nav class="scan-shortcuts" aria-label="Menu informasi pelanggan">
                <a href="#scan-info" data-scan-open="scan-info"><span aria-hidden="true">🔧</span><b>Pekerjaan</b></a>
                <a href="#scan-progres" data-scan-open="scan-progres"><span aria-hidden="true">📋</span><b>Progres</b></a>
                <a href="#scan-foto" data-scan-open="scan-foto"><span aria-hidden="true">📷</span><b>Foto</b></a>
                <a href="#scan-riwayat" data-scan-open="scan-riwayat"><span aria-hidden="true">🕘</span><b>Riwayat</b></a>
                <a href="#scan-parts" data-scan-open="scan-parts"><span aria-hidden="true">⚙️</span><b>Sparepart</b></a>
                <a href="#scan-waktu" data-scan-open="scan-waktu"><span aria-hidden="true">📅</span><b>Waktu</b></a>
            </nav>
            <?php if(class_exists('EGMS_Service_Report') && EGMS_Service_Report::is_public($case->id)): ?>
            <a class="scan-report-link" id="scan-bukti" href="<?php echo esc_url(add_query_arg('egms_bukti_servis','1',self::scan_url($case->id))); ?>"><span class="scan-report-icon" aria-hidden="true">📋</span><span><strong>Bukti Servis Digital</strong><small>Lihat hasil perbaikan &amp; garansi</small></span><span class="scan-arrow" aria-hidden="true">›</span></a>
            <?php endif; ?>
            <details class="card scan-detail" id="scan-waktu"><summary><span class="scan-detail-icon" aria-hidden="true">📅</span><span class="scan-detail-title"><strong>Ringkasan Waktu</strong><small>Tanggal penerimaan, selesai & garansi</small></span><span class="scan-chevron" aria-hidden="true">⌄</span></summary><div class="scan-detail-content"><div class="grid"><div class="info"><span>Tanggal masuk</span><strong><?php echo esc_html(self::format_date($case->intake_date));?></strong></div><div class="info"><span>Usia sejak masuk</span><strong><?php echo $since_intake===null?'-':esc_html(max(0,$since_intake).' hari');?></strong></div><div class="info"><span>Durasi penanganan</span><strong><?php echo $elapsed===null?'-':esc_html(max(0,$elapsed).' hari');?></strong></div><div class="info"><span>Tanggal selesai</span><strong><?php echo esc_html(self::format_date($case->completion_date));?></strong></div><div class="info"><span>Serah terima</span><strong><?php echo esc_html(self::format_date($case->handover_at,true));?></strong></div><div class="info"><span>Garansi sampai</span><strong><?php echo esc_html(self::format_date($case->warranty_until));?></strong></div></div></div></details>
            <details class="card scan-detail" id="scan-info"><summary><span class="scan-detail-icon" aria-hidden="true">🔧</span><span class="scan-detail-title"><strong>Informasi Pekerjaan</strong><small>Detail modul, keluhan & hasil pekerjaan</small></span><span class="scan-chevron" aria-hidden="true">⌄</span></summary><div class="scan-detail-content"><div class="grid"><div class="info"><span>Sistem / Modul</span><strong><?php echo esc_html($module?:'-');?></strong></div><div class="info"><span>Odometer</span><strong><?php echo esc_html($case->odometer?:'-');?></strong></div><div class="info"><span>Estimasi waktu</span><strong><?php echo esc_html($case->estimated_days?:'-');?></strong></div><?php if(!empty($case->return_type)):?><div class="info"><span>Jenis kunjungan</span><strong><?php echo esc_html(self::return_label($case->return_type));?></strong></div><div class="info"><span>PKB asal</span><strong><?php echo esc_html($case->original_case_code?:'-');?></strong></div><div class="info"><span>Keputusan</span><strong><?php echo esc_html(self::return_decision_label($case->decision));?></strong></div><?php endif;?></div><div class="info" style="margin-top:11px"><span>Keluhan awal</span><strong class="note"><?php echo esc_html($case->complaint?:'-');?></strong></div><?php if(!empty($case->decision_note)):?><div class="info" style="margin-top:11px"><span>Catatan keputusan garansi</span><strong class="note"><?php echo esc_html($case->decision_note);?></strong></div><?php endif;?><?php if($case->result_notes):?><div class="info" style="margin-top:11px"><span>Catatan / syarat garansi</span><strong class="note"><?php echo esc_html($case->result_notes);?></strong></div><?php endif;?></div></details>
            <details class="card scan-detail" id="scan-riwayat"><summary><span class="scan-detail-icon" aria-hidden="true">🕘</span><span class="scan-detail-title"><strong>Riwayat Kunjungan</strong><small>Riwayat servis kendaraan</small></span><span class="scan-chevron" aria-hidden="true">⌄</span></summary><div class="scan-detail-content"><div class="history"><?php foreach($history as $visit):$vw=self::warranty_state($visit);$vmodule=trim($visit->system_type.' '.$visit->module_vendor.' '.$visit->module_code);?><article class="visit <?php echo (int)$visit->id===(int)$case->id?'current':'';?>"><div class="visit-top"><strong><?php echo esc_html($visit->case_code);?></strong><span class="pill"><?php echo esc_html(self::status_label($visit->status));?></span></div><?php if(!empty($visit->return_type)):?><div class="visit-return"><span class="return-pill"><?php echo esc_html(self::return_label($visit->return_type));?></span><small><?php echo esc_html(($visit->original_case_code?'Dari '.$visit->original_case_code.' · ':'').self::return_decision_label($visit->decision));?></small></div><?php endif;?><h3><?php echo esc_html($vmodule?:'Pekerjaan bengkel');?></h3><p><?php echo esc_html(wp_trim_words($visit->complaint?:'-',18));?></p><dl><div><dt>Masuk</dt><dd><?php echo esc_html(self::format_date($visit->intake_date));?></dd></div><div><dt>Selesai</dt><dd><?php echo esc_html(self::format_date($visit->completion_date));?></dd></div><div><dt>Garansi</dt><dd><?php echo esc_html($vw['label']);?><br><small><?php echo esc_html($vw['detail']);?></small></dd></div></dl></article><?php endforeach;?></div></div></details>
            <details class="card scan-detail" id="scan-estimasi"><summary><span class="scan-detail-icon" aria-hidden="true">📝</span><span class="scan-detail-title"><strong>Rencana / Estimasi</strong><small>Rincian rencana pekerjaan</small></span><span class="scan-chevron" aria-hidden="true">⌄</span></summary><div class="scan-detail-content"><?php if(!$estimates):?><p class="empty">Belum ada estimasi pekerjaan yang dicatat.</p><?php else:?><div class="parts"><?php foreach($estimates as $e):?><article><span><strong><?php echo esc_html($e->description);?></strong><small><?php echo esc_html($e->note?:ucwords(str_replace('estimate_','',$e->item_type)));?></small></span><b><?php echo esc_html(number_format_i18n((float)$e->qty,2));?></b></article><?php endforeach;?></div><?php endif;?></div></details>
            <details class="card scan-detail" id="scan-parts"><summary><span class="scan-detail-icon" aria-hidden="true">⚙️</span><span class="scan-detail-title"><strong>Sparepart Digunakan</strong><small>Daftar sparepart dalam pekerjaan</small></span><span class="scan-chevron" aria-hidden="true">⌄</span></summary><div class="scan-detail-content"><?php if(!$parts):?><p class="empty">Belum ada penggunaan sparepart yang dicatat.</p><?php else:?><div class="parts"><?php foreach($parts as $p):?><article><span><strong><?php echo esc_html(trim(($p->part_code?:'').' · '.($p->part_name?:'Sparepart'),' ·'));?></strong><small><?php echo esc_html($p->source_label??'Sparepart');?></small></span><b><?php echo esc_html(number_format_i18n((float)$p->qty,2).' '.($p->unit?:'pcs'));?></b></article><?php endforeach;?></div><?php endif;?></div></details>
            <details class="card scan-detail" id="scan-progres"><summary><span class="scan-detail-icon" aria-hidden="true">📋</span><span class="scan-detail-title"><strong>Update Progres</strong><small>Riwayat status & catatan perkembangan</small></span><span class="scan-chevron" aria-hidden="true">⌄</span></summary><div class="scan-detail-content"><div class="timeline"><?php if(!$logs):?><p class="empty">Belum ada laporan progres.</p><?php endif;foreach($logs as $log):?><article><b><?php echo esc_html(self::status_label($log->status));?></b><p><?php echo esc_html($log->note?:'Status pekerjaan diperbarui.');?></p><time><?php echo esc_html(self::format_date($log->created_at,true));?></time></article><?php endforeach;?></div></div></details>
            <details class="card scan-detail" id="scan-foto"><summary><span class="scan-detail-icon" aria-hidden="true">📷</span><span class="scan-detail-title"><strong>Foto Dokumentasi</strong><small><?php echo esc_html(count($media)); ?> foto pekerjaan</small></span><span class="scan-chevron" aria-hidden="true">⌄</span></summary><div class="scan-detail-content"><?php if(!$media):?><p class="empty">Belum ada foto dokumentasi.</p><?php else:?><div class="gallery"><?php foreach($media as $m):$title=$photo_labels[$m->category]??ucwords(str_replace('_',' ',(string)$m->category));?><button type="button" class="photo" data-url="<?php echo esc_url($m->file_url);?>" data-title="<?php echo esc_attr($title);?>" data-caption="<?php echo esc_attr($m->caption);?>"><img src="<?php echo esc_url($m->file_url);?>" alt="<?php echo esc_attr($title);?>" loading="lazy"><span><?php echo esc_html($title);?></span></button><?php endforeach;?></div><?php endif;?></div></details>
            <p class="scan-privacy">🔒 Halaman ini hanya untuk melihat informasi. Tidak tersedia fitur edit atau hapus.</p>
        </main><footer class="foot">Edmond Auto Garage<br>Spesialis ECU &amp; elektrikal mobil</footer>
        <div class="viewer" id="qrViewer" hidden><div class="viewer-bar"><button type="button" id="qrBack">← Kembali</button><strong id="qrTitle">Foto Dokumentasi</strong></div><div class="viewer-stage"><img id="qrImage" alt=""></div><div class="viewer-caption" id="qrCaption" hidden></div></div>
        <script>(function(){var viewer=document.getElementById('qrViewer'),image=document.getElementById('qrImage'),title=document.getElementById('qrTitle'),caption=document.getElementById('qrCaption'),back=document.getElementById('qrBack'),open=false;function hide(){open=false;viewer.hidden=true;image.removeAttribute('src');caption.hidden=true;document.body.style.overflow='';}function close(){if(history.state&&history.state.egmsQrPhoto)history.back();else hide();}document.addEventListener('click',function(e){var b=e.target.closest('.photo');if(!b)return;image.src=b.dataset.url||'';title.textContent=b.dataset.title||'Foto';caption.textContent=b.dataset.caption||'';caption.hidden=!b.dataset.caption;viewer.hidden=false;document.body.style.overflow='hidden';open=true;history.pushState({egmsQrPhoto:true},document.title,location.href);});back.addEventListener('click',close);addEventListener('popstate',function(){if(open)hide();});})();</script>
        <script>(function(){
            // Each shortcut opens an existing disclosure and takes the user to its details.
            document.querySelectorAll('[data-scan-open]').forEach(function(link){
                link.addEventListener('click',function(ev){
                    var target=document.getElementById(link.getAttribute('data-scan-open'));
                    if(!target)return;
                    ev.preventDefault();target.open=true;
                    if(history.replaceState)history.replaceState(history.state,'','#'+target.id);
                    target.scrollIntoView({block:'start',behavior:'smooth'});
                });
            });
            function openFromHash(){var id=decodeURIComponent(location.hash.slice(1));if(!id)return;var target=document.getElementById(id);if(target && target.tagName==='DETAILS')target.open=true;}
            openFromHash();window.addEventListener('hashchange',openFromHash);
        })();</script>
        </body></html><?php
    }

    private static function render_error($message){
        header('Content-Type: text/html; charset='.get_bloginfo('charset'));
        ?><!doctype html><html lang="id"><head><meta charset="<?php echo esc_attr(get_bloginfo('charset'));?>"><meta name="viewport" content="width=device-width,initial-scale=1"><title>QR PKB tidak tersedia</title><style>body{margin:0;background:#eef2f7;font-family:system-ui,-apple-system,Segoe UI,Roboto,sans-serif;color:#0f172a;display:grid;place-items:center;min-height:100vh;padding:20px}.card{width:min(430px,100%);background:#fff;border:1px solid #e2e8f0;border-radius:18px;padding:24px;text-align:center}.logo{display:grid;place-items:center;width:48px;height:48px;margin:auto;border-radius:14px;background:#050505;overflow:hidden}.logo img{display:block;width:100%;height:100%;object-fit:cover}p{color:#64748b;line-height:1.5}</style></head><body><div class="card"><div class="logo"><img src="<?php echo esc_url(EGMS_URL . "assets/edmond-logo.png"); ?>" alt="Logo Edmond Auto Garage" width="48" height="48"></div><h1>QR PKB tidak tersedia</h1><p><?php echo esc_html($message);?></p><p>Silakan hubungi Edmond Auto Garage.</p></div></body></html><?php
    }
}
