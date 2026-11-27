<?php
if (!defined('ABSPATH')) exit;

/** Shared customer identity for mobile PKB, quick PKB and master customer. */
class EGMS_Customers {
    public static function init(){
        add_action('wp_ajax_egms_customer_lookup',[__CLASS__,'ajax_lookup']);
        add_action('admin_post_egms_customer_merge',[__CLASS__,'merge']);
        add_action('admin_post_egms_customer_update',[__CLASS__,'update']);
        add_action('admin_enqueue_scripts',[__CLASS__,'admin_assets']);
    }
    public static function admin_assets($hook){
        if(strpos((string)$hook,'egms')===false)return;
        self::enqueue();
    }
    public static function enqueue(){
        wp_enqueue_script('egms-customer-select',EGMS_URL.'assets/customer-select.js',[],EGMS_VERSION,true);
        wp_add_inline_script('egms-customer-select','window.egmsCustomerLookup='.wp_json_encode(['url'=>admin_url('admin-ajax.php'),'nonce'=>wp_create_nonce('egms_customer_lookup')]).';','before');
        wp_enqueue_style('egms-customer-select',EGMS_URL.'assets/customer-select.css',[],EGMS_VERSION);
    }
    public static function normalize($text,$workshop=false){
        $text=strtolower(remove_accents(trim((string)$text)));
        $text=preg_replace('/[^a-z0-9]+/u',' ',(string)$text);
        $text=trim(preg_replace('/\s+/',' ',$text));
        if($workshop)$text=preg_replace('/^(bengkel|bkl|workshop|garage|cv|pt)\s+/','',$text);
        return trim($text);
    }
    private static function phone_key($phone){
        $digits=preg_replace('/\D/','',(string)$phone);
        if(strpos($digits,'0')===0)return '62'.substr($digits,1);
        if(strpos($digits,'8')===0)return '62'.$digits;
        return $digits;
    }
    public static function is_workshop($type,$workshop,$name=''){
        return in_array($type,['bengkel','bengkel_rekanan'],true)||trim((string)$workshop)!=='' || preg_match('/^(bengkel|bkl|workshop)\s+/i',trim((string)$name));
    }
    public static function find($id){
        global $wpdb;$t=EGMS_DB::tables();
        return $wpdb->get_row($wpdb->prepare("SELECT * FROM {$t['customers']} WHERE id=%d",absint($id)));
    }
    private static function candidate_rows($search=''){
        global $wpdb;$t=EGMS_DB::tables();
        $term=trim((string)$search);if($term==='')return [];
        // Broad small search so "Malika" also finds "Bengkel Malika".
        $short=self::normalize($term,true);
        $like='%'.$wpdb->esc_like($short!==''?$short:$term).'%';
        $wa=preg_replace('/\D/','',$term);
        return $wpdb->get_results($wpdb->prepare("SELECT id,customer_code,name,customer_type,workshop_name,whatsapp,address FROM {$t['customers']} WHERE name LIKE %s OR workshop_name LIKE %s OR whatsapp LIKE %s ORDER BY id DESC LIMIT 60",$like,$like,'%'.$wpdb->esc_like($wa && strlen($wa)>4?$wa:$term).'%'));
    }
    /** Find exact equivalent customer, prevent silent merging of ambiguous same-name records. */
    public static function resolve($name,$wa,$workshop,$type,$selected_id=0,$address='',$notes=''){
        global $wpdb;$t=EGMS_DB::tables();
        $name=trim(sanitize_text_field((string)$name));
        $wa=trim(sanitize_text_field((string)$wa));
        $workshop=trim(sanitize_text_field((string)$workshop));
        $address=sanitize_textarea_field((string)$address);
        $type=sanitize_key($type);
        if($type==='bengkel')$type='bengkel_rekanan';
        if(!in_array($type,['bengkel_rekanan','perorangan','belum_ditentukan'],true))$type='perorangan';
        if($name==='')throw new Exception('Nama customer wajib diisi.');
        if($selected_id){
            $selected=self::find($selected_id);
            if(!$selected)throw new Exception('Customer yang dipilih tidak ditemukan. Silakan cari ulang.');
            $typed=self::normalize($name,self::is_workshop($type,$workshop,$name));
            $existing=self::normalize($selected->name,self::is_workshop($selected->customer_type,$selected->workshop_name,$selected->name));
            $by_workshop=self::normalize($selected->workshop_name,true);
            if($typed!==$existing && $typed!==$by_workshop)throw new Exception('Nama customer berubah setelah dipilih. Cari dan pilih customer kembali.');
            return (int)$selected->id;
        }
        $wanted_ws=self::is_workshop($type,$workshop,$name);
        if($wanted_ws && $type==='perorangan')$type='bengkel_rekanan';
        $wanted_name=self::normalize($name,$wanted_ws);
        $wanted_shop=self::normalize($workshop,true);
        // Narrow candidates; same WA alone is not enough because it may be shared.
        $candidates=self::candidate_rows($workshop?:$name);
        if($wa && count($candidates)<60){
            $seen=[];foreach($candidates as $c)$seen[(int)$c->id]=$c;
            foreach(self::candidate_rows($wa) as $c)$seen[(int)$c->id]=$c;
            $candidates=array_values($seen);
        }
        $exact=[];
        foreach($candidates as $c){
            $stored_ws=self::is_workshop($c->customer_type,$c->workshop_name,$c->name);
            if($stored_ws!==$wanted_ws)continue;
            $key=self::normalize($c->name,$stored_ws);
            $shop=self::normalize($c->workshop_name,true);
            $match=($wanted_name!=='' && ($key===$wanted_name || ($wanted_ws && $shop!=='' && $shop===$wanted_name)))
                || ($wanted_ws && $wanted_shop!=='' && ($key===$wanted_shop||$shop===$wanted_shop));
            if($match)$exact[(int)$c->id]=$c;
        }
        // Prevent a second profile when 'Malika' was typed but 'Bengkel Malika'
        // already exists. The operator must verify type rather than silently merge
        // an unrelated individual with a B2B workshop.
        if(!$wanted_ws && !$exact){
            foreach($candidates as $c){
                if(!self::is_workshop($c->customer_type,$c->workshop_name,$c->name))continue;
                $existing_name=self::normalize($c->name,true);
                $existing_shop=self::normalize($c->workshop_name,true);
                if($wanted_name!=='' && ($wanted_name===$existing_name || ($existing_shop!==''&&$wanted_name===$existing_shop))){
                    throw new Exception('Nama customer cocok dengan bengkel yang sudah tersimpan. Silakan pilih profil bengkel dari hasil pencarian atau pastikan jenis customer benar.');
                }
            }
        }
        if(count($exact)>1)throw new Exception('Ada beberapa customer dengan nama yang sama. Pilih customer yang benar dari daftar saran untuk menghindari duplikasi.');
        if(count($exact)===1){
            $matched=reset($exact);
            // An existing customer's WhatsApp must not silently be replaced.
            if($wa!=='' && $matched->whatsapp!=='' && self::phone_key($wa)!==self::phone_key($matched->whatsapp)){
                throw new Exception('Customer sudah terdaftar tetapi nomor WhatsApp berbeda. Pilih customer yang benar atau perbarui master pelanggan dahulu.');
            }
            return (int)$matched->id;
        }
        $data=['customer_code'=>EGMS_DB::next_code('customers','CUS'),'name'=>$name,
            'customer_type'=>$type,'workshop_name'=>$workshop,'whatsapp'=>$wa,
            'address'=>$address,'notes'=>sanitize_textarea_field((string)$notes)];
        if(!$wpdb->insert($t['customers'],$data))throw new Exception('Gagal menyimpan customer: '.($wpdb->last_error?:'Kode sudah dipakai. Coba ulang.'));
        return (int)$wpdb->insert_id;
    }
    public static function ajax_lookup(){
        if(!current_user_can('egms_admin_access')&&!current_user_can('egms_owner_access'))wp_send_json_error(['message'=>'Akses ditolak'],403);
        check_ajax_referer('egms_customer_lookup','nonce');
        $term=sanitize_text_field(wp_unslash($_GET['term']??''));
        if(strlen($term)<2)wp_send_json_success([]);
        global $wpdb;$t=EGMS_DB::tables();
        $rows=self::candidate_rows(substr($term,0,90));
        $out=[];
        foreach(array_slice($rows,0,15) as $c){
            $count=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$t['cases']} WHERE customer_id=%d",$c->id));
            $out[]=['id'=>(int)$c->id,'name'=>$c->name,'workshop_name'=>$c->workshop_name,
                'customer_type'=>$c->customer_type,'whatsapp'=>$c->whatsapp,'address'=>$c->address,
                'code'=>$c->customer_code,'pkb_count'=>$count];
        }
        wp_send_json_success($out);
    }
    public static function update(){
        if(!current_user_can('egms_admin_access'))wp_die('Akses admin/owner diperlukan.');
        $id=absint($_POST['customer_id']??0);check_admin_referer('egms_customer_update_'.$id);
        $old=self::find($id);if(!$old)wp_die('Customer tidak ditemukan.');
        $name=sanitize_text_field(wp_unslash($_POST['name']??''));if(!$name)wp_die('Nama wajib diisi.');
        global $wpdb;$t=EGMS_DB::tables();
        $type=sanitize_key($_POST['customer_type']??'perorangan');
        $ws=sanitize_text_field(wp_unslash($_POST['workshop_name']??''));
        $name_key=self::normalize($name,self::is_workshop($type,$ws,$name));
        foreach(self::candidate_rows($ws?:$name) as $c){
            if((int)$c->id===$id)continue;
            $compare=self::normalize($c->name,self::is_workshop($c->customer_type,$c->workshop_name,$c->name));
            if($name_key!=='' && $name_key===$compare && self::is_workshop($type,$ws,$name)===self::is_workshop($c->customer_type,$c->workshop_name,$c->name)){
                wp_die('Nama customer sudah dipakai profil lain. Gunakan fitur Gabungkan Duplikat setelah verifikasi.');
            }
        }
        $data=['name'=>$name,'customer_type'=>in_array($type,['bengkel_rekanan','perorangan','belum_ditentukan'],true)?$type:'perorangan',
            'workshop_name'=>sanitize_text_field(wp_unslash($_POST['workshop_name']??'')),
            'whatsapp'=>sanitize_text_field(wp_unslash($_POST['whatsapp']??'')),
            'address'=>sanitize_textarea_field(wp_unslash($_POST['address']??'')),
            'notes'=>sanitize_textarea_field(wp_unslash($_POST['notes']??''))];
        if($wpdb->update($t['customers'],$data,['id'=>$id])===false)wp_die('Gagal memperbarui customer.');
        if(class_exists('EGMS_Owner'))EGMS_Owner::clear_cache();
        wp_safe_redirect(admin_url('admin.php?page=egms-customers&egms_msg='.rawurlencode('Customer diperbarui.')));exit;
    }
    private static function merge_log_ready(){
        global $wpdb;$table=$wpdb->prefix.'egms_customer_merge_audit';
        if($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($table)))===$table)return true;
        require_once ABSPATH.'wp-admin/includes/upgrade.php';$charset=$wpdb->get_charset_collate();
        dbDelta("CREATE TABLE {$table} (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,source_id BIGINT UNSIGNED NOT NULL,target_id BIGINT UNSIGNED NOT NULL,source_snapshot TEXT NULL,actor_id BIGINT UNSIGNED NOT NULL,created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,PRIMARY KEY  (id),KEY target_id (target_id)) $charset;");
        return $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($table)))===$table;
    }
    /** Explicit merge only. Never automatically consolidate historical IDs. */
    public static function merge(){
        if(!current_user_can('egms_admin_access'))wp_die('Akses admin/owner diperlukan.');
        $source_id=absint($_POST['source_id']??0);$target_id=absint($_POST['target_id']??0);
        check_admin_referer('egms_customer_merge_'.$source_id);
        if(!$source_id || !$target_id || $source_id===$target_id)wp_die('Pilih dua customer yang berbeda.');
        if(($_POST['merge_confirm']??'')!=='1')wp_die('Konfirmasi penggabungan diperlukan.');
        if(!self::merge_log_ready())wp_die('Tabel audit belum tersedia; customer tidak diubah.');
        global $wpdb;$t=EGMS_DB::tables();
        $wpdb->query('START TRANSACTION');
        try{
            $ids=[$source_id,$target_id];sort($ids,SORT_NUMERIC);
            $locked=[];foreach($ids as $id)$locked[$id]=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$t['customers']} WHERE id=%d FOR UPDATE",$id));
            if(!$locked[$source_id]||!$locked[$target_id])throw new Exception('Salah satu customer tidak ditemukan.');
            $source=$locked[$source_id];$target=$locked[$target_id];
            $similar=self::normalize($source->name,true)===self::normalize($target->name,true)
                || ($source->workshop_name && self::normalize($source->workshop_name,true)===self::normalize($target->workshop_name,true))
                || ($source->whatsapp && $target->whatsapp && self::phone_key($source->whatsapp)===self::phone_key($target->whatsapp));
            if(!$similar)throw new Exception('Data customer tidak cukup mirip untuk digabung otomatis. Periksa nama, bengkel, atau nomor WhatsApp.');
            foreach(['cases','vehicles'] as $key){
                if($wpdb->query($wpdb->prepare("UPDATE {$t[$key]} SET customer_id=%d WHERE customer_id=%d",$target_id,$source_id))===false)throw new Exception('Gagal memperbarui relasi '.$key);
            }
            $remaining=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$t['cases']} WHERE customer_id=%d",$source_id))+(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$t['vehicles']} WHERE customer_id=%d",$source_id));
            if($remaining)throw new Exception('Masih ada relasi customer lama.');
            if(!$wpdb->insert($wpdb->prefix.'egms_customer_merge_audit',[
                'source_id'=>$source_id,'target_id'=>$target_id,'source_snapshot'=>wp_json_encode($locked[$source_id]),
                'actor_id'=>get_current_user_id(),'created_at'=>current_time('mysql')]))throw new Exception('Gagal menulis audit.');
            if(!$wpdb->delete($t['customers'],['id'=>$source_id]))throw new Exception('Gagal menghapus profil duplikat.');
            if($wpdb->query('COMMIT')===false)throw new Exception('Gagal menyelesaikan penggabungan.');
        }catch(Throwable $e){$wpdb->query('ROLLBACK');wp_die('Penggabungan dibatalkan: '.esc_html($e->getMessage()));}
        if(class_exists('EGMS_Owner'))EGMS_Owner::clear_cache();
        wp_safe_redirect(admin_url('admin.php?page=egms-customers&egms_msg='.rawurlencode('Customer digabung; PKB dan kendaraan tetap terhubung.')));exit;
    }
}
