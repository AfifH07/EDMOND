<?php
/**
 * Plugin Name: EGMS AI Customer Service (STAGING)
 * Description: Asisten WhatsApp uji coba dengan pembacaan PKB terbatas. Tidak mengubah EGMS Unified.
 * Version: 0.1.0-beta.1
 * Requires PHP: 7.4
 * Requires at least: 6.2
 * Author: Edmond Auto Garage
 */
if (!defined('ABSPATH')) exit;
require_once __DIR__.'/includes/core.php';
final class EGAI {
    const OPT='egai_beta_settings'; const CRON='egai_beta_worker'; const ROUTE='/egai/v1/webhook';
    public static function defaults(){return ['mode'=>'off','start'=>'16:00','end'=>'07:00','pkb'=>0,'ai'=>0,'phone_id'=>'','test_phone'=>'','graph'=>'','verify'=>'','app_secret'=>'','wa_token'=>'','openai_key'=>'','model'=>'gpt-4.1-mini','limit'=>30,'faq'=>"Apa layanan bengkel?|Edmond Auto Garage melayani pemeriksaan ECU dan elektrikal mobil, EPS, ABS, speedometer, wiring, dan servis umum.\nBagaimana cara mengajukan servis?|Silakan sampaikan tipe kendaraan, tahun, dan keluhan kepada admin untuk pemeriksaan lebih lanjut."];}
    public static function settings(){return wp_parse_args(get_option(self::OPT,[]),self::defaults());}
    // Bypass per-request option cache before sending; a request already in flight cannot be recalled.
    private static function fresh_settings(){global $wpdb;$raw=$wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name=%s LIMIT 1",self::OPT));$value=maybe_unserialize($raw);return wp_parse_args(is_array($value)?$value:[],self::defaults());}
    public static function secret($key,$s){$c='EGAI_'.strtoupper($key);return defined($c)?(string)constant($c):(string)($s[$key]??'');}
    public static function table(){global $wpdb;return $wpdb->prefix.'egai_beta_queue';}
    public static function activate(){
        global $wpdb;require_once ABSPATH.'wp-admin/includes/upgrade.php';$t=self::table();$coll=$wpdb->get_charset_collate();
        dbDelta("CREATE TABLE $t (
            id bigint unsigned NOT NULL AUTO_INCREMENT,
            message_hash char(64) NOT NULL,
            phone varchar(20) NOT NULL DEFAULT '',
            body text NOT NULL,
            phone_id varchar(32) NOT NULL DEFAULT '',
            received bigint unsigned NOT NULL,
            created bigint unsigned NOT NULL,
            state varchar(24) NOT NULL DEFAULT 'queued',
            kind varchar(24) NOT NULL DEFAULT '',
            PRIMARY KEY  (id),
            UNIQUE KEY message_hash (message_hash),
            KEY state_created (state,created)
        ) $coll;");
        if($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($t)))!==$t) wp_die('EGMS AI: tabel antrean gagal dibuat.');
        $s=self::settings();$s['mode']='off';update_option(self::OPT,$s,false);
        if(!wp_next_scheduled(self::CRON)) wp_schedule_event(time()+60,'egai_minute',self::CRON);
    }
    public static function deactivate(){global $wpdb;$s=self::settings();$s['mode']='off';update_option(self::OPT,$s,false);wp_clear_scheduled_hook(self::CRON);$wpdb->query("UPDATE ".self::table()." SET state='cancelled',phone='',body='' WHERE state IN ('queued','processing')");}
    public static function staging(){return in_array(wp_get_environment_type(),['staging','local','development'],true);}
    public static function ready($s){return self::staging() && $s['test_phone']!=='' && EGAI_Core::phone($s['test_phone'])===$s['test_phone'] && preg_match('/^\d{5,32}$/D',$s['phone_id']) && preg_match('/^v\d{1,2}\.\d+$/D',$s['graph']) && self::secret('verify',$s)!=='' && self::secret('app_secret',$s)!=='' && self::secret('wa_token',$s)!=='';}
    public static function held($phone){$key='egai_hold_'.hash('sha256',$phone);if(!wp_using_ext_object_cache()){wp_cache_delete('_transient_'.$key,'options');wp_cache_delete('_transient_timeout_'.$key,'options');wp_cache_delete('notoptions','options');}return (bool)get_transient($key);}
    public static function hold($phone){if($phone)set_transient('egai_hold_'.hash('sha256',$phone),1,12*HOUR_IN_SECONDS);}
    public static function pending_key($phone){return 'egai_pending_'.hash('sha256',$phone);}
    public static function routes(){register_rest_route('egai/v1','/webhook',[
        ['methods'=>'GET','callback'=>[__CLASS__,'verify'],'permission_callback'=>'__return_true'],
        ['methods'=>'POST','callback'=>[__CLASS__,'receive'],'permission_callback'=>'__return_true']]);}
    public static function verify($r){$q=$r->get_query_params();$s=self::settings();$token=self::secret('verify',$s);$given=$q['hub_verify_token']??$q['hub.verify_token']??null;$mode=$q['hub_mode']??$q['hub.mode']??null;$challenge=$q['hub_challenge']??$q['hub.challenge']??null;
        if($token===''||!is_string($given)||!hash_equals($token,$given)||$mode!=='subscribe'||!is_string($challenge)||!preg_match('/^\d{1,30}$/D',$challenge))return new WP_REST_Response(['error'=>'forbidden'],403);
        return new WP_REST_Response($challenge,200,['Content-Type'=>'text/plain; charset=UTF-8','X-EGAI-Challenge'=>'1']);}
    public static function raw_challenge($served,$result,$request,$server){if(!$served&&$request->get_route()===self::ROUTE&&$request->get_method()==='GET'&&$result->get_status()===200&&isset($result->get_headers()['X-EGAI-Challenge'])){echo $result->get_data();return true;}return $served;}
    public static function receive($r){global $wpdb;$s=self::settings();$body=$r->get_body();
        if(strlen($body)>1024*1024)return new WP_REST_Response(['error'=>'size'],413);
        if(!EGAI_Core::signature($body,$r->get_header('x-hub-signature-256'),self::secret('app_secret',$s)))return new WP_REST_Response(['error'=>'signature'],403);
        $data=json_decode($body,true);if(!is_array($data))return new WP_REST_Response(['error'=>'json'],400);
        if(($data['object']??'')!=='whatsapp_business_account'||!self::ready($s)||!EGAI_Core::active($s))return new WP_REST_Response(['ok'=>true],200);
        $t=self::table();$count=0;
        foreach(($data['entry']??[]) as $entry)foreach(($entry['changes']??[]) as $ch){
            if(($ch['field']??'')!=='messages')continue;$v=$ch['value']??[];
            if((string)($v['metadata']['phone_number_id']??'')!==$s['phone_id'])continue;
            foreach(($v['messages']??[]) as $m){
                $phone=EGAI_Core::phone($m['from']??'');$id=$m['id']??'';$ts=(int)($m['timestamp']??0);
                if($phone!==$s['test_phone']||self::held($phone)||!is_string($id)||strlen($id)>512||$id===''||$ts<time()-600||$ts>time()+60||($m['type']??'')!=='text')continue;
                $text=$m['text']['body']??'';if(!is_string($text)||strlen($text)>3000||trim($text)==='')continue;
                $q=$wpdb->query($wpdb->prepare("INSERT IGNORE INTO $t (message_hash,phone,body,phone_id,received,created,state) VALUES (%s,%s,%s,%s,%d,%d,'queued')",hash('sha256',$id),$phone,$text,$s['phone_id'],$ts,time()));
                if($q===false)return new WP_REST_Response(['error'=>'queue'],503);
                if(++$count>=100)return new WP_REST_Response(['ok'=>true],200);
            }
        }return new WP_REST_Response(['ok'=>true],200);
    }
    private static function finish($id,$state,$kind=''){global $wpdb;$wpdb->update(self::table(),['state'=>$state,'kind'=>$kind,'phone'=>'','body'=>''],['id'=>$id]);}
    private static function can_send($s,$row){return self::ready($s)&&EGAI_Core::active($s)&&$row->phone===$s['test_phone']&&$row->phone_id===$s['phone_id']&&!self::held($row->phone)&&$row->received>=time()-600;}
    public static function worker(){global $wpdb;$t=self::table();$lock='egai_'.substr(hash('sha256',DB_NAME.$t),0,40);
        if((string)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,0)',$lock))!=='1')return;
        try{
            $wpdb->query($wpdb->prepare("UPDATE $t SET state='expired',phone='',body='' WHERE state IN ('queued','processing') AND created < %d",time()-600));
            $wpdb->query($wpdb->prepare("DELETE FROM $t WHERE created < %d",time()-7*DAY_IN_SECONDS));
            $rows=$wpdb->get_results("SELECT * FROM $t WHERE state='queued' ORDER BY id ASC LIMIT 2");
            foreach($rows as $row){
                $s=self::fresh_settings();if(!self::can_send($s,$row)){self::finish($row->id,'cancelled');continue;}
                $used=$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $t WHERE created >= %d AND state IN ('processing','sent','failed')",time()-DAY_IN_SECONDS));if($used===null){self::finish($row->id,'failed','db_error');continue;}$used=(int)$used;
                if($used >= $s['limit']){self::finish($row->id,'limited');continue;}
                if($wpdb->update($t,['state'=>'processing'],['id'=>$row->id,'state'=>'queued'])!==1)continue;
                try{
                    $pending=(bool)get_transient(self::pending_key($row->phone));
                    $answer=EGAI_Core::answer($row->body,$row->phone,$s,$pending,true);
                    // Re-read safety settings after potentially slow AI call.
                    $fresh=self::fresh_settings();if(!self::can_send($fresh,$row)||($answer['kind']==='pkb'&&!$fresh['pkb'])||($answer['kind']==='faq'&&!$fresh['ai'])){self::finish($row->id,'cancelled');continue;}
                    $message="[Asisten virtual Edmond • UJI COBA]\n".$answer['text'];
                    $url='https://graph.facebook.com/'.$fresh['graph'].'/'.$fresh['phone_id'].'/messages';
                    $res=wp_remote_post($url,['timeout'=>12,'redirection'=>0,'headers'=>['Authorization'=>'Bearer '.self::secret('wa_token',$fresh),'Content-Type'=>'application/json'],'body'=>wp_json_encode(['messaging_product'=>'whatsapp','to'=>$row->phone,'type'=>'text','text'=>['body'=>$message,'preview_url'=>false]])]);
                    $ok=!is_wp_error($res)&&wp_remote_retrieve_response_code($res)>=200&&wp_remote_retrieve_response_code($res)<300;
                    if($ok){$j=json_decode(wp_remote_retrieve_body($res),true);$ok=!empty($j['messages'][0]['id']);}
                    if($ok){if(!empty($answer['pending']))set_transient(self::pending_key($row->phone),1,15*MINUTE_IN_SECONDS);else delete_transient(self::pending_key($row->phone));if(in_array($answer['kind'],['handoff','ai_error'],true))self::hold($row->phone);}
                    // Do not retry ambiguous send failures to avoid duplicate replies.
                    self::finish($row->id,$ok?'sent':'failed',$answer['kind']);
                }catch(Throwable $e){self::finish($row->id,'failed','internal_error');}
            }
        }finally{$wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',$lock));}
    }
    public static function boot(){add_filter('cron_schedules',function($s){$s['egai_minute']=['interval'=>60,'display'=>'EGMS AI setiap menit'];return $s;});add_action('rest_api_init',[__CLASS__,'routes']);add_filter('rest_pre_serve_request',[__CLASS__,'raw_challenge'],10,4);add_action(self::CRON,[__CLASS__,'worker']);add_action('admin_menu',[__CLASS__,'menu']);add_action('admin_post_egai_save',[__CLASS__,'save']);}
    public static function menu(){add_menu_page('EGMS AI Customer Service','EGMS AI','manage_options','egai-beta',[__CLASS__,'page'],'dashicons-format-chat',58);}
    public static function save(){
        if(!current_user_can('manage_options'))wp_die('Akses ditolak',403);check_admin_referer('egai_admin');$s=self::settings();$action=sanitize_key($_POST['do']??'');
        if($action==='save'){
            $old=$s;$p=wp_unslash($_POST);$s['mode']=in_array($p['mode']??'',['off','scheduled','always'],true)?$p['mode']:'off';
            foreach(['start','end'] as $k)if(is_string($p[$k]??null)&&preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/D',$p[$k]))$s[$k]=$p[$k];
            $s['test_phone']=EGAI_Core::phone($p['test_phone']??'');$s['phone_id']=preg_match('/^\d{5,32}$/D',$p['phone_id']??'')?$p['phone_id']:'';$s['graph']=preg_match('/^v\d{1,2}\.\d+$/D',$p['graph']??'')?$p['graph']:'';
            $s['limit']=max(1,min(100,(int)($p['limit']??30)));$s['pkb']=empty($p['pkb'])?0:1;$s['ai']=empty($p['ai'])?0:1;
            $s['model']=preg_match('/^[a-zA-Z0-9._-]{1,80}$/D',$p['model']??'')?$p['model']:'gpt-4.1-mini';$s['faq']=substr(sanitize_textarea_field($p['faq']??''),0,10000);
            foreach(['verify','app_secret','wa_token','openai_key'] as $k){if(!empty($p['clear_'.$k]))$s[$k]='';elseif(is_string($p[$k]??null)&&trim($p[$k])!=='')$s[$k]=substr(sanitize_text_field($p[$k]),0,4096);}
            if(!self::ready($s)||empty($p['test_ack'])||$s['test_phone']!==$old['test_phone']||$s['phone_id']!==$old['phone_id'])$s['mode']='off';
            update_option(self::OPT,$s,false);
            if($s['mode']==='off'||$s['test_phone']!==$old['test_phone']||$s['phone_id']!==$old['phone_id']){global $wpdb;$wpdb->query("UPDATE ".self::table()." SET state='cancelled',phone='',body='' WHERE state='queued'");}
        }elseif($action==='off'){$s['mode']='off';update_option(self::OPT,$s,false);global $wpdb;$wpdb->query("UPDATE ".self::table()." SET state='cancelled',phone='',body='' WHERE state='queued'");}
        elseif($action==='hold')self::hold($s['test_phone']);elseif($action==='resume'){delete_transient('egai_hold_'.hash('sha256',$s['test_phone']));delete_transient(self::pending_key($s['test_phone']));}elseif($action==='run')self::worker();
        wp_safe_redirect(admin_url('admin.php?page=egai-beta&saved=1'));exit;
    }
    public static function page(){require __DIR__.'/includes/admin.php';}
}
EGAI::boot();register_activation_hook(__FILE__,['EGAI','activate']);register_deactivation_hook(__FILE__,['EGAI','deactivate']);
