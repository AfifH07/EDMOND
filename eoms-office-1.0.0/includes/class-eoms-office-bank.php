<?php
if (!defined('ABSPATH')) exit;

class EOMS_Office_Bank {
    const DB_VERSION='1.6.0';

    public static function batch_table(){ global $wpdb; return $wpdb->prefix.'eoms_bank_batches'; }
    public static function txn_table(){ global $wpdb; return $wpdb->prefix.'eoms_bank_transactions'; }

    public static function init(){
        add_action('plugins_loaded',[__CLASS__,'maybe_upgrade'],35);
        add_action('admin_post_eoms_import_bank',[__CLASS__,'import_bank']);
        add_action('admin_post_eoms_bank_auto_match',[__CLASS__,'auto_match_action']);
        add_action('admin_post_eoms_bank_manual_match',[__CLASS__,'manual_match']);
        add_action('admin_post_eoms_bank_unmatch',[__CLASS__,'unmatch']);
        add_action('admin_post_eoms_bank_ignore',[__CLASS__,'ignore']);
        add_action('admin_post_eoms_bank_create_cash',[__CLASS__,'create_cash']);
        add_action('admin_post_eoms_bank_delete_batch',[__CLASS__,'delete_batch']);
        add_action('admin_post_eoms_export_bank_reconcile',[__CLASS__,'export']);
    }

    public static function maybe_upgrade(){
        $v=get_option('eoms_bank_db_version','');
        if(version_compare((string)$v,self::DB_VERSION,'>=')) return;
        global $wpdb; require_once ABSPATH.'wp-admin/includes/upgrade.php';
        $b=self::batch_table(); $t=self::txn_table(); $charset=$wpdb->get_charset_collate();
        dbDelta("CREATE TABLE $b (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            bank_name VARCHAR(100) NOT NULL DEFAULT 'BCA',
            account_name VARCHAR(190) DEFAULT '',
            account_number VARCHAR(100) DEFAULT '',
            period VARCHAR(7) DEFAULT '',
            source_filename VARCHAR(255) DEFAULT '',
            source_attachment_id BIGINT UNSIGNED NULL,
            imported_count INT NOT NULL DEFAULT 0,
            opening_balance DECIMAL(16,2) NULL,
            closing_balance DECIMAL(16,2) NULL,
            notes TEXT NULL,
            created_by BIGINT UNSIGNED NOT NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY period (period), KEY bank_name (bank_name), KEY created_at (created_at)
        ) $charset;");
        dbDelta("CREATE TABLE $t (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            batch_id BIGINT UNSIGNED NOT NULL,
            row_hash VARCHAR(64) NOT NULL,
            txn_date DATE NOT NULL,
            description TEXT NOT NULL,
            reference VARCHAR(190) DEFAULT '',
            counterparty VARCHAR(190) DEFAULT '',
            flow_type VARCHAR(20) NOT NULL,
            amount DECIMAL(16,2) NOT NULL DEFAULT 0,
            balance DECIMAL(16,2) NULL,
            matched_cash_id BIGINT UNSIGNED NULL,
            match_status VARCHAR(20) NOT NULL DEFAULT 'unmatched',
            match_note TEXT NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY batch_hash (batch_id,row_hash),
            KEY batch_id (batch_id), KEY txn_date (txn_date), KEY flow_type (flow_type),
            KEY match_status (match_status), KEY matched_cash_id (matched_cash_id), KEY amount (amount)
        ) $charset;");
        update_option('eoms_bank_db_version',self::DB_VERSION,false);
    }

    public static function period_default(){ return current_time('Y-m'); }
    public static function period_valid($p){ return preg_match('/^\d{4}-\d{2}$/',(string)$p)?$p:self::period_default(); }
    public static function status_label($s){ return ['matched'=>'Cocok','unmatched'=>'Belum Cocok','ignored'=>'Diabaikan'][$s]??ucfirst($s); }
    public static function flow_label($s){ return $s==='credit'?'Masuk':'Keluar'; }
    public static function back_url($batch_id=0,$extra=[]){
        $args=['page'=>'eoms-bank-reconcile']; if($batch_id)$args['batch']=$batch_id; return add_query_arg(array_merge($args,$extra),admin_url('admin.php'));
    }

    public static function batch($id){ global $wpdb; return $wpdb->get_row($wpdb->prepare('SELECT * FROM '.self::batch_table().' WHERE id=%d LIMIT 1',$id)); }
    public static function txn($id){ global $wpdb; return $wpdb->get_row($wpdb->prepare('SELECT * FROM '.self::txn_table().' WHERE id=%d LIMIT 1',$id)); }

    public static function summary($batch_id=0){
        global $wpdb; $t=self::txn_table();
        $where=$batch_id?$wpdb->prepare('WHERE batch_id=%d',$batch_id):'';
        $rows=$wpdb->get_results("SELECT flow_type,match_status,COUNT(*) cnt,COALESCE(SUM(amount),0) total FROM $t $where GROUP BY flow_type,match_status");
        $out=['count'=>0,'credit'=>0.0,'debit'=>0.0,'matched'=>0,'unmatched'=>0,'ignored'=>0,'matched_amount'=>0.0];
        foreach($rows as $r){
            $out['count']+=(int)$r->cnt;
            if($r->flow_type==='credit')$out['credit']+=(float)$r->total; else $out['debit']+=(float)$r->total;
            if(isset($out[$r->match_status]))$out[$r->match_status]+=(int)$r->cnt;
            if($r->match_status==='matched')$out['matched_amount']+=(float)$r->total;
        }
        return $out;
    }

    public static function page(){
        if(!EOMS_Office::manager()) wp_die('Akses ditolak.');
        global $wpdb; $b=self::batch_table(); $t=self::txn_table();
        $batch_id=absint($_GET['batch']??0); $status=sanitize_text_field($_GET['status']??'all');
        if(!in_array($status,['all','matched','unmatched','ignored'],true))$status='all';
        $batches=$wpdb->get_results("SELECT * FROM $b ORDER BY created_at DESC,id DESC LIMIT 30");
        $batch=$batch_id?self::batch($batch_id):null;
        if(!$batch && $batches){ $batch=$batches[0]; $batch_id=(int)$batch->id; }
        $sum=$batch_id?self::summary($batch_id):['count'=>0,'credit'=>0,'debit'=>0,'matched'=>0,'unmatched'=>0,'ignored'=>0,'matched_amount'=>0];
        $rows=[];
        if($batch_id){
            $where='batch_id=%d'; $args=[$batch_id]; if($status!=='all'){ $where.=' AND match_status=%s'; $args[]=$status; }
            $rows=$wpdb->get_results($wpdb->prepare("SELECT * FROM $t WHERE $where ORDER BY txn_date DESC,id DESC",...$args));
        }
        ?>
        <div class="wrap eoms-wrap eoms-bank-wrap">
          <div class="eoms-head"><div><span>KEUANGAN · v1.6</span><h1>Rekonsiliasi Mutasi Bank</h1><p>Cocokkan transaksi rekening dengan Kas Kantor, payroll, kasbon, dan pengeluaran operasional.</p></div><a class="eoms-btn" href="<?php echo esc_url(admin_url('admin.php?page=eoms')); ?>">← Dashboard</a></div>
          <?php
          if(!empty($_GET['imported'])) echo '<div class="notice notice-success"><p>Mutasi bank berhasil diimpor: '.(int)$_GET['imported'].' transaksi.</p></div>';
          if(!empty($_GET['pdf_only'])) echo '<div class="notice notice-warning"><p>PDF berhasil disimpan sebagai dokumen sumber. Pembacaan transaksi otomatis saat ini menggunakan CSV/XLSX agar angka tidak salah terbaca.</p></div>';
          if(!empty($_GET['matched'])) echo '<div class="notice notice-success"><p>Rekonsiliasi diperbarui.</p></div>';
          ?>
          <div class="eoms-card">
            <details <?php echo !$batch?'open':''; ?>><summary><b>➕ Import Mutasi Bank</b></summary>
              <form class="eoms-form eoms-bank-import" method="post" enctype="multipart/form-data" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <?php wp_nonce_field('eoms_import_bank'); ?><input type="hidden" name="action" value="eoms_import_bank">
                <div class="eoms-formgrid">
                  <label>Bank<select name="bank_name"><option>BCA</option><option>Mandiri</option><option>BRI</option><option>BNI</option><option>Lainnya</option></select></label>
                  <label>Periode<input type="month" name="period" value="<?php echo esc_attr(self::period_default()); ?>"></label>
                  <label>Nama Rekening<input name="account_name" placeholder="CV. Edmond Auto Garage / Aris"></label>
                  <label>Nomor Rekening<input name="account_number" placeholder="Boleh disamarkan"></label>
                  <label class="wide">File Mutasi<input type="file" name="bank_file" required accept=".csv,.xlsx,.pdf,text/csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,application/pdf"><small>CSV/XLSX dibaca otomatis. PDF disimpan sebagai dokumen sumber.</small></label>
                  <label class="wide">Catatan<textarea name="notes" rows="2" placeholder="Contoh: Rekening operasional BCA Agustus 2026"></textarea></label>
                </div>
                <button class="eoms-btn primary" type="submit">Import Mutasi</button>
              </form>
            </details>
          </div>

          <?php if($batches){ ?>
          <div class="eoms-card"><div class="eoms-office-toolbar"><form method="get"><input type="hidden" name="page" value="eoms-bank-reconcile"><label>Data Import<select name="batch" onchange="this.form.submit()"><?php foreach($batches as $bb){ ?><option value="<?php echo (int)$bb->id; ?>" <?php selected($batch_id,$bb->id); ?>><?php echo esc_html(($bb->period?:'-').' · '.$bb->bank_name.' · '.$bb->source_filename.' ('.$bb->imported_count.')'); ?></option><?php } ?></select></label></form><?php if($batch){ ?><div class="eoms-actions"><a class="eoms-btn primary" href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=eoms_bank_auto_match&batch='.$batch_id),'eoms_bank_auto_match_'.$batch_id)); ?>">⚡ Cocokkan Otomatis</a><a class="eoms-btn" href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=eoms_export_bank_reconcile&batch='.$batch_id),'eoms_export_bank_reconcile_'.$batch_id)); ?>">⬇ Export Rekonsiliasi</a><?php if(EOMS_Office::owner()){ ?><a class="eoms-btn danger-bg" onclick="return confirm('Hapus import mutasi ini beserta hasil rekonsiliasinya?')" href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=eoms_bank_delete_batch&batch='.$batch_id),'eoms_bank_delete_batch_'.$batch_id)); ?>">Hapus Import</a><?php } ?></div><?php } ?></div></div>
          <?php } ?>

          <?php if($batch){ ?>
          <div class="eoms-grid eoms-bank-summary">
            <div class="eoms-stat"><small>Uang Masuk Bank</small><strong><?php echo esc_html(EOMS_Office::money($sum['credit'])); ?></strong></div>
            <div class="eoms-stat"><small>Uang Keluar Bank</small><strong><?php echo esc_html(EOMS_Office::money($sum['debit'])); ?></strong></div>
            <div class="eoms-stat"><small>Sudah Cocok</small><strong><?php echo (int)$sum['matched']; ?> / <?php echo (int)$sum['count']; ?></strong></div>
            <div class="eoms-stat"><small>Belum Cocok</small><strong><?php echo (int)$sum['unmatched']; ?></strong></div>
            <div class="eoms-stat"><small>Diabaikan</small><strong><?php echo (int)$sum['ignored']; ?></strong></div>
          </div>

          <div class="eoms-card eoms-bank-source">
            <div><b><?php echo esc_html($batch->bank_name); ?> · <?php echo esc_html($batch->period?:'-'); ?></b><small><?php echo esc_html($batch->account_name); ?><?php echo $batch->account_number?' · '.esc_html($batch->account_number):''; ?></small></div>
            <div><small>Sumber</small><b><?php echo esc_html($batch->source_filename); ?></b><?php if($batch->source_attachment_id){ $url=wp_get_attachment_url($batch->source_attachment_id); if($url) echo ' · <a target="_blank" href="'.esc_url($url).'">Lihat File</a>'; } ?></div>
          </div>

          <div class="eoms-card"><div class="eoms-tabs"><?php foreach(['all'=>'Semua','unmatched'=>'Belum Cocok','matched'=>'Sudah Cocok','ignored'=>'Diabaikan'] as $k=>$v){ ?><a class="eoms-tab <?php echo $status===$k?'active':''; ?>" href="<?php echo esc_url(self::back_url($batch_id,['status'=>$k])); ?>"><?php echo esc_html($v); ?></a><?php } ?></div></div>

          <div class="eoms-card"><h2>Transaksi Bank</h2><div class="eoms-tablewrap"><table class="eoms-table eoms-bank-table"><thead><tr><th>Tanggal</th><th>Mutasi Bank</th><th>Nominal</th><th>Status</th><th>Pasangan Kas Kantor</th><th>Aksi</th></tr></thead><tbody>
          <?php if(!$rows){ echo '<tr><td colspan="6">Tidak ada transaksi pada filter ini.</td></tr>'; } else foreach($rows as $r){ self::row_html($r,$batch_id); } ?>
          </tbody></table></div></div>
          <?php } else { ?><div class="eoms-card"><p>Belum ada mutasi bank. Import CSV/XLSX untuk memulai rekonsiliasi.</p></div><?php } ?>
        </div>
        <?php
    }

    public static function row_html($r,$batch_id){
        global $wpdb; $cash=null;
        if($r->matched_cash_id) $cash=$wpdb->get_row($wpdb->prepare('SELECT * FROM '.EOMS_Office_Cash::table().' WHERE id=%d',$r->matched_cash_id));
        $candidates=$r->match_status==='unmatched'?self::cash_candidates($r,8):[];
        ?>
        <tr>
          <td><?php echo esc_html(wp_date('d/m/Y',strtotime($r->txn_date),wp_timezone())); ?></td>
          <td><span class="eoms-flow <?php echo $r->flow_type==='credit'?'income':'expense'; ?>"><?php echo esc_html(self::flow_label($r->flow_type)); ?></span><br><b><?php echo esc_html(self::short_text($r->description,110)); ?></b><?php if($r->counterparty){ ?><small class="eoms-block"><?php echo esc_html($r->counterparty); ?></small><?php } if($r->reference){ ?><small class="eoms-block">Ref: <?php echo esc_html($r->reference); ?></small><?php } ?></td>
          <td><b><?php echo esc_html(EOMS_Office::money($r->amount)); ?></b><?php if($r->balance!==null){ ?><small class="eoms-block">Saldo: <?php echo esc_html(EOMS_Office::money($r->balance)); ?></small><?php } ?></td>
          <td><span class="eoms-bank-status <?php echo esc_attr($r->match_status); ?>"><?php echo esc_html(self::status_label($r->match_status)); ?></span><?php if($r->match_note){ ?><small class="eoms-block"><?php echo esc_html($r->match_note); ?></small><?php } ?></td>
          <td><?php if($cash){ ?><b><?php echo esc_html($cash->description); ?></b><small class="eoms-block"><?php echo esc_html(wp_date('d/m/Y',strtotime($cash->transaction_date),wp_timezone()).' · '.EOMS_Office::money($cash->amount)); ?></small><small class="eoms-block"><?php echo esc_html($cash->category.' · '.$cash->source_type); ?></small><?php } elseif($candidates){ ?><form class="eoms-bank-match-form" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>"><?php wp_nonce_field('eoms_bank_manual_match_'.$r->id); ?><input type="hidden" name="action" value="eoms_bank_manual_match"><input type="hidden" name="txn_id" value="<?php echo (int)$r->id; ?>"><input type="hidden" name="batch" value="<?php echo (int)$batch_id; ?>"><select name="cash_id" required><option value="">Pilih transaksi kas...</option><?php foreach($candidates as $c){ ?><option value="<?php echo (int)$c->id; ?>"><?php echo esc_html(wp_date('d/m',strtotime($c->transaction_date),wp_timezone()).' · '.EOMS_Office::money($c->amount).' · '.$c->description); ?></option><?php } ?></select><button class="eoms-btn small" type="submit">Cocokkan</button></form><?php } else { ?><span class="muted">Tidak ada kandidat nominal yang sama ±7 hari.</span><?php } ?></td>
          <td class="eoms-bank-actions">
            <?php if($r->match_status==='matched'){ ?><a class="eoms-link" href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=eoms_bank_unmatch&txn_id='.$r->id.'&batch='.$batch_id),'eoms_bank_unmatch_'.$r->id)); ?>">Lepas</a><?php } elseif($r->match_status==='unmatched'){ ?>
              <details><summary>Masukkan ke Kas</summary><form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="eoms-bank-create-cash"><?php wp_nonce_field('eoms_bank_create_cash_'.$r->id); ?><input type="hidden" name="action" value="eoms_bank_create_cash"><input type="hidden" name="txn_id" value="<?php echo (int)$r->id; ?>"><input type="hidden" name="batch" value="<?php echo (int)$batch_id; ?>"><label>Kategori<select name="category"><?php foreach(EOMS_Office_Cash::categories() as $cat){ ?><option><?php echo esc_html($cat); ?></option><?php } ?></select></label><label>Keterangan<input name="description" value="<?php echo esc_attr(self::short_text($r->description,150)); ?>" required></label><button class="eoms-btn primary small" type="submit">Buat & Cocokkan</button></form></details>
              <details><summary>Abaikan</summary><form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="eoms-bank-ignore-form"><?php wp_nonce_field('eoms_bank_ignore_'.$r->id); ?><input type="hidden" name="action" value="eoms_bank_ignore"><input type="hidden" name="txn_id" value="<?php echo (int)$r->id; ?>"><input type="hidden" name="batch" value="<?php echo (int)$batch_id; ?>"><select name="reason"><option>Transfer Internal</option><option>Bukan Transaksi Usaha</option><option>Duplikat</option><option>Lainnya</option></select><button class="eoms-btn small">Simpan</button></form></details>
            <?php } elseif($r->match_status==='ignored'){ ?><a class="eoms-link" href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=eoms_bank_unmatch&txn_id='.$r->id.'&batch='.$batch_id),'eoms_bank_unmatch_'.$r->id)); ?>">Aktifkan Lagi</a><?php } ?>
          </td>
        </tr>
        <?php
    }

    public static function short_text($s,$n=100){ $s=preg_replace('/\s+/u',' ',trim((string)$s)); return function_exists('mb_substr')?mb_substr($s,0,$n):substr($s,0,$n); }

    public static function cash_candidates($txn,$days=7){
        global $wpdb; $cash=EOMS_Office_Cash::table(); $bank=self::txn_table();
        $flow=$txn->flow_type==='credit'?'income':'expense';
        $from=date('Y-m-d',strtotime($txn->txn_date.' -'.(int)$days.' days')); $to=date('Y-m-d',strtotime($txn->txn_date.' +'.(int)$days.' days'));
        return $wpdb->get_results($wpdb->prepare(
            "SELECT c.* FROM $cash c WHERE c.status='approved' AND c.flow_type=%s AND c.amount=%f AND c.transaction_date BETWEEN %s AND %s AND NOT EXISTS (SELECT 1 FROM $bank bt WHERE bt.matched_cash_id=c.id AND bt.match_status='matched' AND bt.id<>%d) ORDER BY ABS(DATEDIFF(c.transaction_date,%s)),c.id DESC LIMIT 12",
            $flow,(float)$txn->amount,$from,$to,(int)$txn->id,$txn->txn_date
        ));
    }

    public static function auto_match_action(){
        if(!EOMS_Office::manager()) wp_die('Akses ditolak.'); $batch=absint($_GET['batch']??0); check_admin_referer('eoms_bank_auto_match_'.$batch);
        $count=self::auto_match($batch); wp_safe_redirect(self::back_url($batch,['matched'=>1,'auto'=>$count])); exit;
    }

    public static function auto_match($batch_id){
        global $wpdb; $t=self::txn_table(); $rows=$wpdb->get_results($wpdb->prepare("SELECT * FROM $t WHERE batch_id=%d AND match_status='unmatched' ORDER BY txn_date,id",$batch_id)); $n=0;
        foreach($rows as $r){
            $cand=self::cash_candidates($r,2); if(!$cand) continue; $pick=null;
            if(count($cand)===1){ $pick=$cand[0]; }
            else {
                $same=[]; foreach($cand as $c) if($c->transaction_date===$r->txn_date)$same[]=$c;
                if(count($same)===1) $pick=$same[0];
                elseif(count($same)>1){
                    $best=null; $bestScore=0; $second=0;
                    foreach($same as $c){ similar_text(strtolower(self::short_text($r->description,180)),strtolower(self::short_text($c->description.' '.$c->counterparty,180)),$pct); if($pct>$bestScore){$second=$bestScore;$bestScore=$pct;$best=$c;} elseif($pct>$second)$second=$pct; }
                    if($best && $bestScore>=45 && ($bestScore-$second)>=12) $pick=$best;
                }
            }
            if($pick){ $wpdb->update($t,['matched_cash_id'=>$pick->id,'match_status'=>'matched','match_note'=>'Cocok otomatis: nominal & tanggal','updated_at'=>current_time('mysql')],['id'=>$r->id]); $n++; }
        }
        return $n;
    }

    public static function manual_match(){
        if(!EOMS_Office::manager()) wp_die('Akses ditolak.'); $id=absint($_POST['txn_id']??0); $batch=absint($_POST['batch']??0); check_admin_referer('eoms_bank_manual_match_'.$id);
        $txn=self::txn($id); $cash_id=absint($_POST['cash_id']??0); if(!$txn || !$cash_id) wp_die('Data tidak lengkap.');
        global $wpdb; $cash=$wpdb->get_row($wpdb->prepare('SELECT * FROM '.EOMS_Office_Cash::table().' WHERE id=%d AND status=%s',$cash_id,'approved')); if(!$cash) wp_die('Transaksi Kas Kantor tidak ditemukan.');
        $expected=$txn->flow_type==='credit'?'income':'expense'; if($cash->flow_type!==$expected || abs((float)$cash->amount-(float)$txn->amount)>0.01) wp_die('Jenis/nominal transaksi tidak sama.');
        $used=(int)$wpdb->get_var($wpdb->prepare("SELECT id FROM ".self::txn_table()." WHERE matched_cash_id=%d AND match_status='matched' AND id<>%d LIMIT 1",$cash_id,$id)); if($used) wp_die('Transaksi Kas Kantor ini sudah dipakai untuk mutasi lain.');
        $wpdb->update(self::txn_table(),['matched_cash_id'=>$cash_id,'match_status'=>'matched','match_note'=>'Dicocokkan manual','updated_at'=>current_time('mysql')],['id'=>$id]);
        wp_safe_redirect(self::back_url($batch,['matched'=>1])); exit;
    }

    public static function unmatch(){
        if(!EOMS_Office::manager()) wp_die('Akses ditolak.'); $id=absint($_GET['txn_id']??0); $batch=absint($_GET['batch']??0); check_admin_referer('eoms_bank_unmatch_'.$id);
        global $wpdb; $wpdb->update(self::txn_table(),['matched_cash_id'=>null,'match_status'=>'unmatched','match_note'=>'','updated_at'=>current_time('mysql')],['id'=>$id]); wp_safe_redirect(self::back_url($batch,['matched'=>1])); exit;
    }

    public static function ignore(){
        if(!EOMS_Office::manager()) wp_die('Akses ditolak.'); $id=absint($_POST['txn_id']??0); $batch=absint($_POST['batch']??0); check_admin_referer('eoms_bank_ignore_'.$id); $reason=sanitize_text_field($_POST['reason']??'Lainnya');
        global $wpdb; $wpdb->update(self::txn_table(),['matched_cash_id'=>null,'match_status'=>'ignored','match_note'=>$reason,'updated_at'=>current_time('mysql')],['id'=>$id]); wp_safe_redirect(self::back_url($batch,['matched'=>1])); exit;
    }

    public static function create_cash(){
        if(!EOMS_Office::owner()) wp_die('Khusus Owner untuk membuat transaksi keuangan dari mutasi bank.'); $id=absint($_POST['txn_id']??0); $batch=absint($_POST['batch']??0); check_admin_referer('eoms_bank_create_cash_'.$id);
        $txn=self::txn($id); if(!$txn || $txn->match_status!=='unmatched') wp_die('Mutasi tidak dapat diproses.');
        $cat=sanitize_text_field($_POST['category']??'Lainnya'); if(!in_array($cat,EOMS_Office_Cash::categories(),true))$cat='Lainnya'; $desc=sanitize_text_field($_POST['description']??self::short_text($txn->description,150)); if(!$desc)$desc='Mutasi Bank';
        global $wpdb; $cash=EOMS_Office_Cash::table(); $now=current_time('mysql'); $flow=$txn->flow_type==='credit'?'income':'expense';
        $wpdb->insert($cash,['transaction_date'=>$txn->txn_date,'flow_type'=>$flow,'category'=>$cat,'description'=>$desc,'counterparty'=>$txn->counterparty,'amount'=>$txn->amount,'payment_method'=>'Transfer Bank','status'=>'approved','source_type'=>'bank_import','source_id'=>$txn->id,'notes'=>'Dibuat dari Rekonsiliasi Bank. '.self::short_text($txn->description,250),'created_by'=>get_current_user_id(),'approved_by'=>get_current_user_id(),'approved_at'=>$now,'created_at'=>$now,'updated_at'=>$now]);
        $cash_id=(int)$wpdb->insert_id; if(!$cash_id) wp_die('Gagal membuat transaksi Kas Kantor.');
        $wpdb->update(self::txn_table(),['matched_cash_id'=>$cash_id,'match_status'=>'matched','match_note'=>'Dibuat dari mutasi bank','updated_at'=>$now],['id'=>$id]); wp_safe_redirect(self::back_url($batch,['matched'=>1])); exit;
    }

    public static function delete_batch(){
        if(!EOMS_Office::owner()) wp_die('Khusus Owner.'); $batch=absint($_GET['batch']??0); check_admin_referer('eoms_bank_delete_batch_'.$batch); global $wpdb;
        $wpdb->delete(self::txn_table(),['batch_id'=>$batch]); $wpdb->delete(self::batch_table(),['id'=>$batch]); wp_safe_redirect(self::back_url(0)); exit;
    }

    public static function upload_source($field){
        if(empty($_FILES[$field]['name'])) wp_die('File mutasi wajib dipilih.'); if((int)$_FILES[$field]['size']>15*1024*1024) wp_die('File mutasi maksimal 15 MB.');
        require_once ABSPATH.'wp-admin/includes/file.php'; require_once ABSPATH.'wp-admin/includes/media.php'; require_once ABSPATH.'wp-admin/includes/image.php';
        $id=media_handle_upload($field,0,[],['test_form'=>false,'mimes'=>['csv'=>'text/csv','xlsx'=>'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet','pdf'=>'application/pdf']]);
        if(is_wp_error($id)) wp_die('File gagal diunggah: '.esc_html($id->get_error_message())); return (int)$id;
    }

    public static function import_bank(){
        if(!EOMS_Office::manager()) wp_die('Akses ditolak.'); check_admin_referer('eoms_import_bank');
        $att=self::upload_source('bank_file'); $path=get_attached_file($att); if(!$path || !file_exists($path)) wp_die('File sumber tidak ditemukan setelah upload.');
        $name=sanitize_file_name($_FILES['bank_file']['name']??basename($path)); $ext=strtolower(pathinfo($name,PATHINFO_EXTENSION)); $period=self::period_valid(sanitize_text_field($_POST['period']??self::period_default()));
        global $wpdb; $now=current_time('mysql'); $wpdb->insert(self::batch_table(),['bank_name'=>sanitize_text_field($_POST['bank_name']??'BCA'),'account_name'=>sanitize_text_field($_POST['account_name']??''),'account_number'=>sanitize_text_field($_POST['account_number']??''),'period'=>$period,'source_filename'=>$name,'source_attachment_id'=>$att,'notes'=>sanitize_textarea_field($_POST['notes']??''),'created_by'=>get_current_user_id(),'created_at'=>$now]); $batch=(int)$wpdb->insert_id; if(!$batch) wp_die('Gagal membuat sesi import bank.');
        if($ext==='pdf'){ wp_safe_redirect(self::back_url($batch,['pdf_only'=>1])); exit; }
        try { $matrix=$ext==='xlsx'?self::xlsx_rows($path):self::csv_rows($path); } catch(Exception $e){ wp_die('File tidak dapat dibaca: '.esc_html($e->getMessage())); }
        $parsed=self::parse_matrix($matrix,$period); $count=0;
        foreach($parsed as $r){
            $hash=hash('sha256',$r['txn_date'].'|'.$r['flow_type'].'|'.number_format($r['amount'],2,'.','').'|'.$r['reference'].'|'.self::short_text($r['description'],180));
            $ok=$wpdb->insert(self::txn_table(),['batch_id'=>$batch,'row_hash'=>$hash,'txn_date'=>$r['txn_date'],'description'=>$r['description'],'reference'=>$r['reference'],'counterparty'=>$r['counterparty'],'flow_type'=>$r['flow_type'],'amount'=>$r['amount'],'balance'=>$r['balance'],'match_status'=>'unmatched','created_at'=>$now,'updated_at'=>$now]); if($ok)$count++;
        }
        $wpdb->update(self::batch_table(),['imported_count'=>$count],['id'=>$batch]); if(!$count) wp_die('File terbaca, tetapi tidak ditemukan baris transaksi. Pastikan ada kolom Tanggal dan nominal Masuk/Keluar (atau Credit/Debit).');
        self::auto_match($batch); wp_safe_redirect(self::back_url($batch,['imported'=>$count])); exit;
    }

    public static function csv_rows($path){
        $raw=file_get_contents($path); if($raw===false) throw new Exception('CSV tidak dapat dibuka.'); $raw=preg_replace('/^\xEF\xBB\xBF/','',$raw); $first=strtok($raw,"\r\n");
        $counts=[','=>substr_count((string)$first,','),';'=>substr_count((string)$first,';'),"\t"=>substr_count((string)$first,"\t")]; arsort($counts); $delimiter=(string)key($counts);
        $fh=fopen($path,'r'); if(!$fh) throw new Exception('CSV tidak dapat dibuka.'); $rows=[]; while(($r=fgetcsv($fh,0,$delimiter))!==false){ if(isset($r[0]))$r[0]=preg_replace('/^\xEF\xBB\xBF/','',$r[0]); $rows[]=$r; } fclose($fh); return $rows;
    }

    public static function xlsx_rows($path){
        if(!function_exists('simplexml_load_string')) throw new Exception('Server belum mengaktifkan SimpleXML untuk membaca XLSX. Gunakan CSV.');
        $shared=[]; $sheets=[];
        if(class_exists('ZipArchive')){
            $zip=new ZipArchive(); if($zip->open($path)!==true) throw new Exception('XLSX tidak dapat dibuka.');
            $ss=$zip->getFromName('xl/sharedStrings.xml'); if($ss!==false)$shared=self::xlsx_shared_strings($ss);
            for($i=0;$i<$zip->numFiles;$i++){ $name=$zip->getNameIndex($i); if(preg_match('#^xl/worksheets/sheet\d+\.xml$#',$name))$sheets[]=$zip->getFromName($name); }
            $zip->close();
        } else {
            $pcl=ABSPATH.'wp-admin/includes/class-pclzip.php'; if(!file_exists($pcl)) throw new Exception('Server belum mendukung pembacaan XLSX. Gunakan CSV.'); require_once $pcl;
            $tmp=trailingslashit(get_temp_dir()).'eoms-xlsx-'.wp_generate_uuid4(); if(!wp_mkdir_p($tmp)) throw new Exception('Folder sementara XLSX tidak dapat dibuat.');
            $archive=new PclZip($path); $ok=$archive->extract(PCLZIP_OPT_PATH,$tmp); if(!$ok){ self::rm_dir($tmp); throw new Exception('XLSX tidak dapat diekstrak.'); }
            $ssfile=$tmp.'/xl/sharedStrings.xml'; if(file_exists($ssfile))$shared=self::xlsx_shared_strings(file_get_contents($ssfile));
            $files=glob($tmp.'/xl/worksheets/sheet*.xml'); if($files){ natsort($files); foreach($files as $f)$sheets[]=file_get_contents($f); }
            self::rm_dir($tmp);
        }
        if(!$sheets) throw new Exception('Sheet XLSX tidak ditemukan.');
        $best=[]; $bestScore=-1; foreach($sheets as $content){ if($content===false || $content==='')continue; $rows=self::xlsx_sheet_rows($content,$shared); $score=self::header_score($rows); if($score>$bestScore){$bestScore=$score;$best=$rows;} if($score>=5)break; }
        return $best;
    }

    public static function xlsx_shared_strings($content){
        $out=[]; $xml=@simplexml_load_string($content); if(!$xml)return$out; $xml->registerXPathNamespace('m','http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        foreach($xml->xpath('//m:si') as $si){ $txt=''; foreach($si->xpath('.//m:t') as $tt)$txt.=(string)$tt; $out[]=$txt; } return $out;
    }

    public static function rm_dir($dir){
        if(!$dir || !is_dir($dir))return; $items=scandir($dir); if(!$items)return; foreach($items as $item){ if($item==='.'||$item==='..')continue; $p=$dir.'/'.$item; if(is_dir($p))self::rm_dir($p); else @unlink($p); } @rmdir($dir);
    }

    public static function xlsx_sheet_rows($content,$shared){
        $xml=@simplexml_load_string($content); if(!$xml)return[]; $xml->registerXPathNamespace('m','http://schemas.openxmlformats.org/spreadsheetml/2006/main'); $rows=[];
        foreach($xml->xpath('//m:sheetData/m:row') as $row){ $vals=[]; foreach($row->xpath('./m:c') as $c){ $ref=(string)$c['r']; preg_match('/^[A-Z]+/',$ref,$m); $idx=self::col_index($m[0]??'A'); $type=(string)$c['t']; $v=$c->v; $val=$v!==null?(string)$v:''; if($type==='s' && $val!=='' && isset($shared[(int)$val]))$val=$shared[(int)$val]; elseif($type==='inlineStr'){ $txt=''; foreach($c->xpath('.//m:t') as $tt)$txt.=(string)$tt; $val=$txt; } $vals[$idx]=$val; }
            if($vals){ $max=max(array_keys($vals)); $line=[]; for($i=0;$i<=$max;$i++)$line[]=$vals[$i]??''; $rows[]=$line; }
        } return $rows;
    }

    public static function col_index($letters){ $n=0; for($i=0;$i<strlen($letters);$i++)$n=$n*26+(ord($letters[$i])-64); return max(0,$n-1); }

    public static function norm($s){ $s=strtolower(trim(preg_replace('/\s+/u',' ',(string)$s))); $s=str_replace(['_','-','/'], ' ', $s); return trim($s); }
    public static function header_score($rows){ $best=0; foreach(array_slice($rows,0,35) as $row){ $score=0; foreach($row as $v){ $n=self::norm($v); if(in_array($n,['tanggal','date','transaction date'],true))$score+=2; if(in_array($n,['uang masuk','pemasukan','credit','kredit','cr'],true))$score++; if(in_array($n,['uang keluar','pengeluaran','debit','db'],true))$score++; if(strpos($n,'keterangan')!==false || strpos($n,'description')!==false)$score++; } $best=max($best,$score); } return $best; }

    public static function parse_matrix($rows,$period){
        if(!$rows)return[]; $headerIndex=-1; $map=[]; $best=-1;
        foreach(array_slice($rows,0,40,true) as $i=>$row){ $m=self::header_map($row); $score=(isset($m['date'])?3:0)+(isset($m['credit'])?2:0)+(isset($m['debit'])?2:0)+(isset($m['amount'])?1:0)+(isset($m['description'])?1:0); if($score>$best){$best=$score;$headerIndex=$i;$map=$m;} }
        if($headerIndex<0 || !isset($map['date'])) return[];
        $out=[]; foreach(array_slice($rows,$headerIndex+1) as $row){ $date=self::parse_date(self::cell($row,$map,'date'),$period); if(!$date)continue;
            $credit=isset($map['credit'])?self::parse_amount(self::cell($row,$map,'credit')):0; $debit=isset($map['debit'])?self::parse_amount(self::cell($row,$map,'debit')):0; $flow=''; $amount=0;
            if($credit>0){$flow='credit';$amount=$credit;} elseif($debit>0){$flow='debit';$amount=$debit;} elseif(isset($map['amount'])){ $raw=self::cell($row,$map,'amount'); $amount=self::parse_amount($raw); $type=isset($map['type'])?strtoupper(self::cell($row,$map,'type')):strtoupper((string)$raw); if(strpos($type,'CR')!==false || strpos($type,'CREDIT')!==false || strpos($type,'MASUK')!==false)$flow='credit'; elseif(strpos($type,'DB')!==false || strpos($type,'DEBIT')!==false || strpos($type,'KELUAR')!==false)$flow='debit'; elseif(is_numeric(str_replace([',','.'],'',$raw)) && (float)$raw<0){$flow='debit';$amount=abs($amount);} }
            if(!$flow || $amount<=0)continue;
            $desc=self::cell($row,$map,'description'); if(!$desc && isset($map['type']))$desc=self::cell($row,$map,'type'); if(!$desc)$desc='Mutasi Bank';
            $out[]=['txn_date'=>$date,'flow_type'=>$flow,'amount'=>$amount,'description'=>sanitize_textarea_field($desc),'reference'=>sanitize_text_field(self::cell($row,$map,'reference')),'counterparty'=>sanitize_text_field(self::cell($row,$map,'counterparty')),'balance'=>isset($map['balance'])?self::nullable_amount(self::cell($row,$map,'balance')):null];
        } return $out;
    }

    public static function header_map($row){
        $m=[]; foreach($row as $i=>$v){ $n=self::norm($v); if($n==='')continue;
            if(!isset($m['date']) && in_array($n,['tanggal','date','transaction date','tgl'],true))$m['date']=$i;
            if(!isset($m['credit']) && (in_array($n,['uang masuk','pemasukan','credit','kredit','cr','mutasi cr'],true) || strpos($n,'uang masuk')!==false))$m['credit']=$i;
            if(!isset($m['debit']) && (in_array($n,['uang keluar','pengeluaran','debit','db','mutasi db'],true) || strpos($n,'uang keluar')!==false))$m['debit']=$i;
            if(!isset($m['amount']) && in_array($n,['amount','jumlah','nominal','mutasi'],true))$m['amount']=$i;
            if(!isset($m['description']) && (strpos($n,'keterangan lengkap')!==false || in_array($n,['keterangan','description','deskripsi','uraian','remark','remarks'],true)))$m['description']=$i;
            if(!isset($m['reference']) && (strpos($n,'referensi')!==false || in_array($n,['reference','ref'],true)))$m['reference']=$i;
            if(!isset($m['counterparty']) && (strpos($n,'counterparty')!==false || in_array($n,['pihak','penerima','pengirim'],true)))$m['counterparty']=$i;
            if(!isset($m['balance']) && (in_array($n,['saldo','balance','saldo hitung','saldo cetak'],true) || strpos($n,'saldo')===0))$m['balance']=$i;
            if(!isset($m['type']) && in_array($n,['jenis','jenis transaksi','type','transaction type','db cr','debit credit'],true))$m['type']=$i;
        } return $m;
    }

    public static function cell($row,$map,$key){ return (isset($map[$key]) && array_key_exists($map[$key],$row))?trim((string)$row[$map[$key]]):''; }
    public static function nullable_amount($s){ if(trim((string)$s)==='')return null; return self::parse_amount($s); }
    public static function parse_amount($s){
        $s=trim((string)$s); if($s==='')return 0.0; $s=preg_replace('/(?i)\b(CR|DB|CREDIT|DEBIT|IDR|RP)\b/','',$s); $s=preg_replace('/[^0-9,\.\-]/','',$s); if($s==='')return 0.0;
        $comma=strrpos($s,','); $dot=strrpos($s,'.'); if($comma!==false && $dot!==false){ if($comma>$dot){$s=str_replace('.','',$s);$s=str_replace(',','.',$s);} else {$s=str_replace(',','',$s);} } elseif($comma!==false){ $dec=strlen($s)-$comma-1; if($dec===2)$s=str_replace(',','.',$s); else $s=str_replace(',','',$s); } elseif($dot!==false){ $dec=strlen($s)-$dot-1; if($dec!==2)$s=str_replace('.','',$s); }
        return abs((float)$s);
    }

    public static function parse_date($v,$period){
        $v=trim((string)$v); if($v==='')return'';
        if(is_numeric($v)){ $n=(float)$v; if($n>20000 && $n<80000){ $ts=(int)round(($n-25569)*86400); return gmdate('Y-m-d',$ts); } }
        $v=preg_replace('/\s+.*/','',$v); foreach(['d/m/Y','d-m-Y','Y-m-d','d/m/y','d-m-y','m/d/Y'] as $fmt){ $d=DateTime::createFromFormat('!'.$fmt,$v); if($d && $d->format($fmt)===$v)return $d->format('Y-m-d'); }
        if(preg_match('/^(\d{1,2})[\/\-](\d{1,2})$/',$v,$m)){ return substr($period,0,4).'-'.str_pad($m[2],2,'0',STR_PAD_LEFT).'-'.str_pad($m[1],2,'0',STR_PAD_LEFT); }
        $ts=strtotime($v); return $ts?date('Y-m-d',$ts):'';
    }

    public static function export(){
        if(!EOMS_Office::manager()) wp_die('Akses ditolak.'); $batch=absint($_GET['batch']??0); check_admin_referer('eoms_export_bank_reconcile_'.$batch); $b=self::batch($batch); if(!$b)wp_die('Import tidak ditemukan.');
        global $wpdb; $rows=$wpdb->get_results($wpdb->prepare('SELECT bt.*,c.transaction_date cash_date,c.description cash_description,c.category cash_category,c.amount cash_amount,c.source_type cash_source FROM '.self::txn_table().' bt LEFT JOIN '.EOMS_Office_Cash::table().' c ON c.id=bt.matched_cash_id WHERE bt.batch_id=%d ORDER BY bt.txn_date,bt.id',$batch));
        nocache_headers(); header('Content-Type: text/csv; charset=UTF-8'); header('Content-Disposition: attachment; filename="Rekonsiliasi-'.$b->bank_name.'-'.$b->period.'-Edmond.csv"'); echo "\xEF\xBB\xBF"; $out=fopen('php://output','w');
        fputcsv($out,['No','Tanggal Bank','Jenis','Nominal','Keterangan Bank','Referensi','Pihak','Saldo','Status Rekonsiliasi','Catatan','Tanggal Kas','Keterangan Kas','Kategori Kas','Nominal Kas','Sumber Kas']); $no=1;
        foreach($rows as $r)fputcsv($out,[$no++,$r->txn_date,self::flow_label($r->flow_type),$r->amount,$r->description,$r->reference,$r->counterparty,$r->balance,self::status_label($r->match_status),$r->match_note,$r->cash_date,$r->cash_description,$r->cash_category,$r->cash_amount,$r->cash_source]); fclose($out); exit;
    }
}
