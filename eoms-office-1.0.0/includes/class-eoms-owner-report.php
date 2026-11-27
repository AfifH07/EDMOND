<?php
if (!defined('ABSPATH')) exit;

class EOMS_Office_Owner_Report {
    public static function init(){
        add_action('admin_post_eoms_export_owner_report',[__CLASS__,'export']);
    }

    public static function period_default(){ return current_time('Y-m'); }
    public static function period_valid($p){ return preg_match('/^\d{4}-\d{2}$/',(string)$p)?$p:self::period_default(); }
    public static function bounds($period){
        $period=self::period_valid($period);
        return [$period.'-01',wp_date('Y-m-t',strtotime($period.'-01'),wp_timezone())];
    }
    public static function period_label($period){
        $period=self::period_valid($period);
        return wp_date('F Y',strtotime($period.'-01'),wp_timezone());
    }

    public static function bank_summary($period){
        global $wpdb;
        $b=EOMS_Office_Bank::batch_table(); $t=EOMS_Office_Bank::txn_table();
        $rows=$wpdb->get_results($wpdb->prepare("SELECT t.flow_type,t.match_status,COUNT(*) cnt,COALESCE(SUM(t.amount),0) total FROM $t t INNER JOIN $b b ON b.id=t.batch_id WHERE b.period=%s GROUP BY t.flow_type,t.match_status",$period));
        $out=['count'=>0,'credit'=>0.0,'debit'=>0.0,'matched'=>0,'unmatched'=>0,'ignored'=>0];
        foreach($rows as $r){
            $out['count']+=(int)$r->cnt;
            if($r->flow_type==='credit') $out['credit']+=(float)$r->total; else $out['debit']+=(float)$r->total;
            if(isset($out[$r->match_status])) $out[$r->match_status]+=(int)$r->cnt;
        }
        return $out;
    }

    public static function summary($period=''){
        global $wpdb;
        $period=self::period_valid($period?:self::period_default()); [$from,$to]=self::bounds($period);
        $emp=EOMS_Office::table(); $att=EOMS_Office::attendance_table(); $leave=EOMS_Office::leave_table();
        $employees=(int)$wpdb->get_var("SELECT COUNT(*) FROM $emp WHERE active=1");
        $attendance_days=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $att WHERE attendance_date BETWEEN %s AND %s AND checkin_time IS NOT NULL",$from,$to));
        $late=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $att WHERE attendance_date BETWEEN %s AND %s AND attendance_status='Terlambat'",$from,$to));
        $late_minutes=(int)$wpdb->get_var($wpdb->prepare("SELECT COALESCE(SUM(late_minutes),0) FROM $att WHERE attendance_date BETWEEN %s AND %s",$from,$to));
        $leave_approved=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $leave WHERE status='approved' AND start_date<=%s AND end_date>=%s",$to,$from));
        $leave_pending=(int)$wpdb->get_var("SELECT COUNT(*) FROM $leave WHERE status='pending'");
        $cash=EOMS_Office::cash_summary();
        $payroll=EOMS_Office::payroll_summary($period);
        $office=EOMS_Office_Cash::summary($period);
        $bank=self::bank_summary($period);
        return compact('period','employees','attendance_days','late','late_minutes','leave_approved','leave_pending','cash','payroll','office','bank');
    }

    public static function employee_rows($period){
        global $wpdb; $period=self::period_valid($period); [$from,$to]=self::bounds($period);
        $emp=EOMS_Office::table(); $att=EOMS_Office::attendance_table(); $leave=EOMS_Office::leave_table(); $pay=EOMS_Office::payroll_table();
        $rows=$wpdb->get_results($wpdb->prepare("SELECT e.id,e.nik,e.full_name,e.position,e.basic_salary,e.allowance,
            COUNT(DISTINCT CASE WHEN a.checkin_time IS NOT NULL THEN a.attendance_date END) hadir,
            SUM(CASE WHEN a.attendance_status='Terlambat' THEN 1 ELSE 0 END) terlambat,
            COALESCE(SUM(a.late_minutes),0) menit_terlambat,
            p.status payroll_status,p.net_pay,p.payment_date
            FROM $emp e
            LEFT JOIN $att a ON a.employee_id=e.id AND a.attendance_date BETWEEN %s AND %s
            LEFT JOIN $pay p ON p.employee_id=e.id AND p.payroll_period=%s
            WHERE e.active=1
            GROUP BY e.id,e.nik,e.full_name,e.position,e.basic_salary,e.allowance,p.status,p.net_pay,p.payment_date
            ORDER BY e.full_name ASC",$from,$to,$period));
        foreach($rows as $r){
            $r->leave_approved=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $leave WHERE employee_id=%d AND status='approved' AND start_date<=%s AND end_date>=%s",$r->id,$to,$from));
            $cs=EOMS_Office::employee_cash_summary($r->id);
            $r->cash_outstanding=(float)$cs['outstanding'];
            $r->hadir=(int)$r->hadir; $r->terlambat=(int)$r->terlambat; $r->menit_terlambat=(int)$r->menit_terlambat;
            $r->net_pay=(float)($r->net_pay??0);
        }
        return $rows;
    }

    public static function expense_categories($period){
        global $wpdb; [$from,$to]=self::bounds($period); $t=EOMS_Office_Cash::table();
        return $wpdb->get_results($wpdb->prepare("SELECT category,COUNT(*) transaksi,COALESCE(SUM(amount),0) total FROM $t WHERE status='approved' AND flow_type='expense' AND transaction_date BETWEEN %s AND %s GROUP BY category ORDER BY total DESC,category ASC",$from,$to));
    }

    public static function alerts($s){
        $a=[];
        if($s['leave_pending']>0) $a[]=['Izin menunggu approval',$s['leave_pending'],admin_url('admin.php?page=eoms-leave')];
        if($s['cash']['pending']>0) $a[]=['Kasbon menunggu approval',$s['cash']['pending'],admin_url('admin.php?page=eoms-cash-advance')];
        if($s['office']['pending']>0) $a[]=['Kas Kantor menunggu approval',$s['office']['pending'],admin_url('admin.php?page=eoms-office-cash')];
        $pay_pending=(int)$s['payroll']['draft']+(int)$s['payroll']['approved'];
        if($pay_pending>0) $a[]=['Payroll belum selesai dibayar',$pay_pending,admin_url('admin.php?page=eoms-payroll&period='.$s['period'])];
        if($s['bank']['unmatched']>0) $a[]=['Mutasi bank belum cocok',$s['bank']['unmatched'],admin_url('admin.php?page=eoms-bank-reconcile')];
        return $a;
    }

    public static function dashboard_widget($period=''){
        if(!EOMS_Office::owner()) return;
        $s=self::summary($period?:self::period_default()); $alerts=self::alerts($s);
        echo '<div class="eoms-card eoms-owner-focus"><div class="eoms-card-head"><div><small class="eoms-owner-kicker">OWNER SUMMARY · '.esc_html(self::period_label($s['period'])).'</small><h2>Ringkasan Kantor Terpadu</h2></div><a class="eoms-btn primary" href="'.esc_url(admin_url('admin.php?page=eoms-owner-report&period='.$s['period'])).'">Buka Laporan Owner</a></div>';
        echo '<div class="eoms-owner-mini"><div><small>Kas Bersih</small><b class="'.($s['office']['net']<0?'minus':'plus').'">'.esc_html(EOMS_Office::money($s['office']['net'])).'</b></div><div><small>Payroll</small><b>'.esc_html(EOMS_Office::money($s['payroll']['total'])).'</b></div><div><small>Sisa Kasbon</small><b>'.esc_html(EOMS_Office::money($s['cash']['outstanding'])).'</b></div><div><small>Mutasi Belum Cocok</small><b>'.(int)$s['bank']['unmatched'].'</b></div></div>';
        if($alerts){ echo '<div class="eoms-owner-alertline"><b>Perlu perhatian:</b> '; $parts=[]; foreach($alerts as $x)$parts[]='<a href="'.esc_url($x[2]).'">'.esc_html($x[0]).' ('.(int)$x[1].')</a>'; echo implode(' · ',$parts).'</div>'; }
        else echo '<div class="eoms-owner-ok">Tidak ada item tertunda yang perlu perhatian Owner.</div>';
        echo '</div>';
    }

    public static function page(){
        if(!EOMS_Office::owner()) wp_die('Khusus Owner.');
        $period=self::period_valid($_GET['period']??self::period_default()); $s=self::summary($period); $employees=self::employee_rows($period); $cats=self::expense_categories($period); $alerts=self::alerts($s);
        ?>
        <div class="wrap eoms-wrap eoms-owner-report">
          <div class="eoms-head"><div><span>OWNER ONLY · EOMS v<?php echo esc_html(EOMS_VERSION); ?></span><h1>Dashboard Owner & Laporan Kantor</h1><p>Ringkasan HR, payroll, kas kantor, kasbon, dan rekonsiliasi bank dalam satu layar.</p></div><a class="eoms-btn" href="<?php echo esc_url(admin_url('admin.php?page=eoms')); ?>">← Dashboard</a></div>

          <div class="eoms-card eoms-owner-toolbar no-print">
            <form method="get"><input type="hidden" name="page" value="eoms-owner-report"><label>Periode<input type="month" name="period" value="<?php echo esc_attr($period); ?>"></label><button class="eoms-btn primary">Tampilkan</button></form>
            <div class="eoms-actions"><a class="eoms-btn" href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=eoms_export_owner_report&period='.$period),'eoms_export_owner_report')); ?>">↓ Export Excel/CSV</a><button type="button" class="eoms-btn" onclick="window.print()">🖨 Cetak / PDF</button></div>
          </div>

          <div class="eoms-owner-title"><small>PERIODE LAPORAN</small><h2><?php echo esc_html(self::period_label($period)); ?></h2></div>

          <div class="eoms-grid eoms-owner-topgrid">
            <div class="eoms-stat"><small>Karyawan Aktif</small><strong><?php echo (int)$s['employees']; ?></strong><span><?php echo (int)$s['attendance_days']; ?> catatan hadir</span></div>
            <div class="eoms-stat"><small>Terlambat</small><strong><?php echo (int)$s['late']; ?></strong><span><?php echo (int)$s['late_minutes']; ?> menit total</span></div>
            <div class="eoms-stat"><small>Izin Disetujui</small><strong><?php echo (int)$s['leave_approved']; ?></strong><span><?php echo (int)$s['leave_pending']; ?> menunggu approval</span></div>
            <div class="eoms-stat"><small>Sisa Kasbon</small><strong class="eoms-owner-money"><?php echo esc_html(EOMS_Office::money($s['cash']['outstanding'])); ?></strong><span><?php echo (int)$s['cash']['active']; ?> kasbon berjalan</span></div>
          </div>

          <div class="eoms-grid eoms-owner-moneygrid">
            <div class="eoms-stat owner-income"><small>Kas Masuk</small><strong><?php echo esc_html(EOMS_Office::money($s['office']['income'])); ?></strong><span>Transaksi approved</span></div>
            <div class="eoms-stat owner-expense"><small>Kas Keluar</small><strong><?php echo esc_html(EOMS_Office::money($s['office']['expense'])); ?></strong><span><?php echo (int)$s['office']['pending']; ?> transaksi pending</span></div>
            <div class="eoms-stat <?php echo $s['office']['net']<0?'owner-expense':'owner-income'; ?>"><small>Arus Kas Bersih</small><strong><?php echo esc_html(EOMS_Office::money($s['office']['net'])); ?></strong><span>Masuk - keluar</span></div>
            <div class="eoms-stat"><small>Total Payroll</small><strong><?php echo esc_html(EOMS_Office::money($s['payroll']['total'])); ?></strong><span><?php echo (int)$s['payroll']['paid']; ?>/<?php echo (int)$s['payroll']['count']; ?> sudah dibayar</span></div>
          </div>

          <div class="eoms-grid eoms-owner-bankgrid">
            <div class="eoms-stat"><small>Mutasi Bank</small><strong><?php echo (int)$s['bank']['count']; ?></strong><span>Transaksi diimpor</span></div>
            <div class="eoms-stat"><small>Sudah Cocok</small><strong><?php echo (int)$s['bank']['matched']; ?></strong><span>Rekonsiliasi berhasil</span></div>
            <div class="eoms-stat"><small>Belum Cocok</small><strong><?php echo (int)$s['bank']['unmatched']; ?></strong><span>Perlu diperiksa</span></div>
          </div>

          <div class="eoms-card">
            <div class="eoms-card-head"><h2>Perlu Perhatian Owner</h2><span><?php echo count($alerts); ?> jenis</span></div>
            <?php if(!$alerts){ ?><div class="eoms-owner-ok">Semua approval dan rekonsiliasi utama sudah beres.</div><?php } else { ?><div class="eoms-owner-alerts"><?php foreach($alerts as $x){ ?><a href="<?php echo esc_url($x[2]); ?>"><span><?php echo esc_html($x[0]); ?></span><b><?php echo (int)$x[1]; ?></b></a><?php } ?></div><?php } ?>
          </div>

          <div class="eoms-card">
            <div class="eoms-card-head"><h2>Ringkasan per Karyawan</h2><span><?php echo count($employees); ?> karyawan</span></div>
            <div class="eoms-table-wrap"><table class="eoms-table eoms-owner-table"><thead><tr><th>Karyawan</th><th>Hadir</th><th>Terlambat</th><th>Izin</th><th>Payroll</th><th>Gaji Bersih</th><th>Sisa Kasbon</th></tr></thead><tbody>
              <?php if(!$employees){ ?><tr><td colspan="7">Belum ada karyawan aktif.</td></tr><?php } else foreach($employees as $e){ ?>
              <tr><td><b><?php echo esc_html($e->full_name); ?></b><small><?php echo esc_html($e->nik.' · '.($e->position?:'-')); ?></small></td><td><?php echo (int)$e->hadir; ?> hari</td><td><?php echo (int)$e->terlambat; ?>x<small><?php echo (int)$e->menit_terlambat; ?> menit</small></td><td><?php echo (int)$e->leave_approved; ?> pengajuan</td><td><?php echo esc_html($e->payroll_status?EOMS_Office::payroll_status_label($e->payroll_status):'Belum dibuat'); ?></td><td><b><?php echo esc_html(EOMS_Office::money($e->net_pay)); ?></b></td><td><b><?php echo esc_html(EOMS_Office::money($e->cash_outstanding)); ?></b></td></tr>
              <?php } ?></tbody></table></div>
          </div>

          <div class="eoms-card">
            <div class="eoms-card-head"><h2>Pengeluaran per Kategori</h2><span><?php echo count($cats); ?> kategori</span></div>
            <?php if(!$cats){ ?><p class="eoms-muted">Belum ada pengeluaran approved pada periode ini.</p><?php } else { ?><div class="eoms-owner-cats"><?php foreach($cats as $c){ $pct=$s['office']['expense']>0?min(100,((float)$c->total/$s['office']['expense']*100)):0; ?><div><div class="eoms-owner-catline"><span><b><?php echo esc_html($c->category); ?></b><small><?php echo (int)$c->transaksi; ?> transaksi</small></span><strong><?php echo esc_html(EOMS_Office::money($c->total)); ?></strong></div><div class="eoms-owner-bar"><i style="width:<?php echo esc_attr(number_format($pct,2,'.','')); ?>%"></i></div></div><?php } ?></div><?php } ?>
          </div>
        </div>
        <?php
    }

    public static function export(){
        if(!EOMS_Office::owner()) wp_die('Khusus Owner.'); check_admin_referer('eoms_export_owner_report');
        $period=self::period_valid($_GET['period']??self::period_default()); $s=self::summary($period); $employees=self::employee_rows($period); $cats=self::expense_categories($period);
        nocache_headers(); header('Content-Type: text/csv; charset=UTF-8'); header('Content-Disposition: attachment; filename="EOMS-Laporan-Owner-'.$period.'.csv"');
        echo "\xEF\xBB\xBF"; $out=fopen('php://output','w'); $d=';';
        fputcsv($out,['EOMS - LAPORAN OWNER',self::period_label($period)],$d);
        fputcsv($out,[],$d); fputcsv($out,['RINGKASAN','NILAI'],$d);
        $summaryRows=[
          ['Karyawan Aktif',$s['employees']],['Catatan Hadir',$s['attendance_days']],['Terlambat',$s['late']],['Menit Terlambat',$s['late_minutes']],['Izin Disetujui',$s['leave_approved']],['Izin Menunggu',$s['leave_pending']],
          ['Kas Masuk',$s['office']['income']],['Kas Keluar',$s['office']['expense']],['Arus Kas Bersih',$s['office']['net']],['Total Payroll',$s['payroll']['total']],['Payroll Sudah Dibayar',$s['payroll']['paid_total']],['Sisa Kasbon',$s['cash']['outstanding']],
          ['Mutasi Bank',$s['bank']['count']],['Mutasi Cocok',$s['bank']['matched']],['Mutasi Belum Cocok',$s['bank']['unmatched']]
        ]; foreach($summaryRows as $r) fputcsv($out,$r,$d);
        fputcsv($out,[],$d); fputcsv($out,['RINGKASAN PER KARYAWAN'],$d); fputcsv($out,['NIK','Nama','Jabatan','Hadir (hari)','Terlambat (x)','Menit Terlambat','Izin Disetujui','Status Payroll','Gaji Bersih','Sisa Kasbon'],$d);
        foreach($employees as $e) fputcsv($out,[$e->nik,$e->full_name,$e->position,$e->hadir,$e->terlambat,$e->menit_terlambat,$e->leave_approved,$e->payroll_status?EOMS_Office::payroll_status_label($e->payroll_status):'Belum dibuat',$e->net_pay,$e->cash_outstanding],$d);
        fputcsv($out,[],$d); fputcsv($out,['PENGELUARAN PER KATEGORI'],$d); fputcsv($out,['Kategori','Jumlah Transaksi','Total'],$d); foreach($cats as $c) fputcsv($out,[$c->category,$c->transaksi,$c->total],$d);
        fclose($out); exit;
    }
}
