<?php
/**
 * Plugin Name: EGMS AI - Simulasi Lokal
 * Description: Uji lokal PKB khusus administrator, tanpa koneksi API atau penulisan data EGMS.
 * Version: 0.1.1
 * Requires PHP: 7.4
 * Requires at least: 6.2
 * Author: Edmond Auto Garage
 */
if (!defined('ABSPATH')) exit;
final class EGAI_Local_Preview {
    const DENIED = 'Maaf, PKB belum dapat diverifikasi. Pastikan nomor PKB dan nomor WhatsApp sesuai data penerimaan bengkel, atau hubungi admin.';
    public static function phone($raw) {
        if(!is_string($raw)||strlen($raw)>40||!preg_match('/^\+?[0-9 ()-]+$/D',trim($raw)))return '';
        $n=preg_replace('/\D/','',$raw);
        if(substr($n,0,1)==='0')$n='62'.substr($n,1); elseif(substr($n,0,1)==='8')$n='62'.$n;
        return preg_match('/^628[0-9]{7,12}$/D',$n)?$n:'';
    }
    public static function code($text) {
        if(!is_string($text)||strlen($text)>500)return '';
        preg_match_all('/(?<![A-Z0-9])CASE-[0-9]{4,20}(?![A-Z0-9-])/i',$text,$m);
        $codes=array_unique(array_map('strtoupper',$m[0]));return count($codes)===1?reset($codes):'';
    }
    public static function labels(){return ['data_belum_lengkap'=>'Registrasi diterima','menunggu_pemeriksaan'=>'Menunggu pemeriksaan','sedang_diagnosis'=>'Sedang diagnosis','menunggu_approval'=>'Menunggu konfirmasi','menunggu_persetujuan'=>'Menunggu persetujuan','estimasi_biaya'=>'Penyusunan estimasi','sedang_repair'=>'Dalam proses perbaikan','sedang_testing'=>'Dalam proses pengujian','qc'=>'Pemeriksaan akhir (QC)','selesai'=>'Pekerjaan selesai','tidak_dapat_direpair'=>'Tidak dapat diperbaiki','diserahkan'=>'Unit telah diserahkan'];}
    private static function read($code,$phone,$live){
        if(!$live){return ($code==='CASE-900001'&&$phone==='628000000001')?(object)['case_code'=>$code,'status'=>'sedang_testing','updated_at'=>'Contoh (data fiktif)','whatsapp'=>$phone]:null;}
        global $wpdb;
        if(!class_exists('EGMS_DB')||!is_callable(['EGMS_DB','tables']))return null;
        $t=EGMS_DB::tables();
        if(!is_array($t))return null;
        foreach(['cases','customers'] as $key)if(!isset($t[$key])||!is_string($t[$key])||!preg_match('/^[A-Za-z0-9_]+$/D',$t[$key])||strpos($t[$key],$wpdb->prefix)!==0)return null;
        $previous=$wpdb->suppress_errors(true);
        try {
            $rows=$wpdb->get_results($wpdb->prepare("SELECT c.case_code,c.status,c.updated_at,cu.whatsapp FROM `{$t['cases']}` c INNER JOIN `{$t['customers']}` cu ON cu.id=c.customer_id WHERE c.case_code=%s LIMIT 2",$code));
            if($wpdb->last_error||!is_array($rows)||count($rows)!==1)return null;
            return $rows[0];
        } finally {$wpdb->suppress_errors($previous);}
    }
    public static function answer($text,$raw,$live=false){
        $phone=self::phone($raw);if(!$phone)return 'Nomor WA tidak valid.';
        $code=self::code($text);
        if(!$code){
            if(preg_match('/\b(pkb|case|progres|progress|status|selesai|perkembangan)\b/iu',$text))return 'Mohon kirim satu nomor PKB lengkap dari nomor WhatsApp yang terdaftar.';
            if(preg_match('/^\s*(halo|hai|hi|permisi|assalamualaikum|selamat (pagi|siang|sore|malam))\s*[.!]?\s*$/iu',$text))return 'Halo, terima kasih telah menghubungi Edmond Auto Garage. Untuk cek progres, kirim nomor PKB Anda.';
            return 'Pertanyaan ini perlu ditangani admin atau teknisi. Simulasi lokal tidak menggunakan AI generatif.';
        }
        try{$r=self::read($code,$phone,$live);}catch(Throwable $e){return self::DENIED;}
        if(!$r||(string)$r->case_code!==$code||self::phone($r->whatsapp)!==$phone)return self::DENIED;
        $labels=self::labels();$label=$labels[$r->status]??'Status sedang diperbarui';
        return "Nomor PKB: {$code}\nStatus: {$label}\nUpdate terakhir (waktu EGMS): {$r->updated_at}\nInformasi berdasarkan catatan terakhir, bukan perkiraan waktu selesai.";
    }
    public static function menu(){add_menu_page('EGMS AI Simulasi Lokal','EGMS AI Simulasi','manage_options','egai-local-preview',[__CLASS__,'page'],'dashicons-format-chat',59);}
    public static function page(){
        if(!current_user_can('manage_options'))wp_die('Akses ditolak.');
        $result=null;$live=false;$phone='08000000001';$message='Cek CASE-900001';
        if(isset($_POST['egai_local_submit'])){
            check_admin_referer('egai_local_preview');
            $live=isset($_POST['source'])&&$_POST['source']==='real';
            $phone=is_string($_POST['phone']??null)?substr(sanitize_text_field(wp_unslash($_POST['phone'])),0,40):'';
            $message=is_string($_POST['message']??null)?substr(sanitize_text_field(wp_unslash($_POST['message'])),0,500):'';
            $result=($live&&empty($_POST['confirm_real']))?'Centang persetujuan pembacaan data asli terlebih dahulu.':self::answer($message,$phone,$live);
        }
        ?>
        <div class="wrap" style="max-width:800px"><div style="background:#171717;color:white;padding:20px;border-radius:14px;margin:15px 0"><h1 style="color:#d0ff00;padding:0">EGMS AI — Simulasi Lokal</h1><p>EDMOND AUTO GARAGE · BETA 1.1 PREVIEW</p></div>
        <div class="notice notice-info inline"><p>Hanya administrator. Tidak ada pengiriman WA, OpenAI, webhook, cron, atau penyimpanan chat. PKB asli hanya dibaca bila Anda memilihnya. Tidak ada perubahan data EGMS.</p></div>
        <p>EGMS: <strong><?php echo class_exists('EGMS_DB')?'Terdeteksi':'Tidak terdeteksi'; ?></strong> (bukan bukti integrasi berhasil).</p>
        <form method="post" autocomplete="off" style="background:white;padding:20px;border:1px solid #ddd;border-radius:12px"><?php wp_nonce_field('egai_local_preview'); ?>
        <h2>1. Pilih sumber data</h2><p><label><input type="radio" name="source" value="demo" <?php checked(!$live); ?>> Data fiktif (disarankan pertama)</label></p><p><label><input type="radio" name="source" value="real" <?php checked($live); ?>> Baca PKB asli (khusus administrator)</label></p><p><label><input type="checkbox" name="confirm_real" value="1"> Saya berwenang membaca PKB ini dan memahami hasil hanya untuk uji internal.</label></p>
        <h2>2. Simulasi chat</h2><p>Contoh fiktif: 08000000001 / CASE-900001. Ganti salah satu digit WA untuk menguji penolakan akses.</p>
        <p><label for="egai_phone">Nomor WA pengirim</label><br><input id="egai_phone" name="phone" type="text" maxlength="40" required style="width:100%" value="<?php echo esc_attr($phone); ?>"></p>
        <p><label for="egai_msg">Pesan simulasi</label><br><input id="egai_msg" name="message" type="text" maxlength="500" required style="width:100%" value="<?php echo esc_attr($message); ?>"></p>
        <p><button class="button button-primary" name="egai_local_submit" value="1">Simulasikan</button></p></form>
        <?php if($result!==null): ?><div style="margin:15px 0;background:white;border:1px solid #ddd;border-radius:12px;padding:20px"><h2>Hasil simulasi — <?php echo $live?'Data asli':'Data fiktif'; ?></h2><pre style="white-space:pre-wrap;overflow-wrap:anywhere"><?php echo esc_html($result); ?></pre><p>Pesan tidak dikirim kepada pelanggan.</p></div><?php endif; ?></div>
        <?php
    }
}
add_action('admin_menu',['EGAI_Local_Preview','menu']);
