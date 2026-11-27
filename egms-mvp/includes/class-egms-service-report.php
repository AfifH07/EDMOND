<?php
if (!defined('ABSPATH')) exit;

/**
 * EGMS v5.9 - Bukti Servis Digital.
 * Dokumen opsional berdasarkan data PKB, dengan izin publikasi eksplisit.
 * Link dan pemeriksaan token tetap milik EGMS_QR; kelas ini tidak membuat endpoint publik sendiri.
 */
class EGMS_Service_Report {
    const SCHEMA_VERSION = '1';

    public static function init() {
        add_action('admin_post_egms_service_report_notes', [__CLASS__, 'save_notes']);
        add_action('admin_post_egms_service_report_publish', [__CLASS__, 'change_publication']);
    }

    private static function table() {
        global $wpdb;
        return $wpdb->prefix . 'egms_service_reports';
    }

    public static function maybe_install() {
        if (get_option('egms_service_report_schema') === self::SCHEMA_VERSION) return;
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $table = self::table();
        $charset = $wpdb->get_charset_collate();
        dbDelta("CREATE TABLE {$table} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            case_id BIGINT UNSIGNED NOT NULL,
            revision CHAR(64) NOT NULL,
            published TINYINT(1) NOT NULL DEFAULT 0,
            published_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
            published_at DATETIME NULL,
            PRIMARY KEY (id),
            UNIQUE KEY case_id (case_id)
        ) {$charset};");
        $found = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table));
        if ($found === $table) {
            update_option('egms_service_report_schema', self::SCHEMA_VERSION, false);
            delete_option('egms_service_report_schema_error');
        } else {
            update_option('egms_service_report_schema_error', 'Tabel Bukti Servis belum berhasil dibuat. Periksa izin database.', false);
        }
    }

    private static function tables() { return EGMS_DB::tables(); }
    private static function authorized() { return is_user_logged_in() && current_user_can('egms_admin_access'); }

    public static function get_data($case_id) {
        global $wpdb;
        $t = self::tables();
        $case_id = absint($case_id);
        if (!$case_id) return null;
        $case = $wpdb->get_row($wpdb->prepare(
            "SELECT c.*,v.plate_number,v.brand,v.model,v.year FROM {$t['cases']} c LEFT JOIN {$t['vehicles']} v ON v.id=c.vehicle_id WHERE c.id=%d", $case_id
        ));
        if (!$case) return null;
        $media = $wpdb->get_results($wpdb->prepare(
            "SELECT id,category,caption,file_url FROM {$t['media']} WHERE case_id=%d ORDER BY id DESC LIMIT 200", $case_id
        )) ?: [];
        $stock = $wpdb->get_results($wpdb->prepare(
            "SELECT p.part_code,p.name part_name,p.unit,SUM(m.qty) qty,'Stok inventory' source_label FROM {$t['stock_movements']} m LEFT JOIN {$t['parts']} p ON p.id=m.part_id WHERE m.case_id=%d AND m.movement_type='out' GROUP BY m.part_id,p.part_code,p.name,p.unit ORDER BY MIN(m.id)", $case_id
        )) ?: [];
        $outside = $wpdb->get_results($wpdb->prepare(
            "SELECT '' part_code,description part_name,unit,qty,'Di luar stok' source_label FROM {$t['items']} WHERE case_id=%d AND item_type='external_part' ORDER BY id ASC", $case_id
        )) ?: [];
        return [$case, array_merge($stock, $outside), $media];
    }

    public static function missing_fields($case, $media = []) {
        if (!$case) return ['PKB tidak tersedia'];
        $missing = [];
        if (!in_array((string)($case->status ?? ''), ['selesai', 'diserahkan'], true)) $missing[] = 'Status PKB harus Selesai atau Diserahkan';
        if (empty($case->completion_date)) $missing[] = 'Tanggal selesai';
        $fields = ['diagnosis' => 'Diagnosis akhir', 'repair_actions' => 'Tindakan perbaikan', 'testing_notes' => 'Hasil pengujian', 'qc_notes' => 'Catatan QC'];
        foreach ($fields as $key => $label) if (trim((string)($case->$key ?? '')) === '') $missing[] = $label;
        if (!$media) $missing[] = 'Minimal satu foto dokumentasi';
        return $missing;
    }

    private static function signature($case, $parts, $media) {
        // Dokumen yang sudah dipublikasi otomatis tidak berlaku jika data sumber berubah.
        $fields = [
            'case_code','status','technician','intake_date','completion_date','handover_at','plate_number','brand','model','year',
            'system_type','module_vendor','module_code','complaint','diagnosis','repair_actions','testing_notes',
            'qc_notes','result_status','result_notes','warranty_days','warranty_until'
        ];
        $values = [];
        foreach ($fields as $field) $values[$field] = (string)($case->$field ?? '');
        $used_parts = [];
        foreach ($parts as $p) $used_parts[] = [(string)($p->part_code ?? ''),(string)($p->part_name ?? ''),(string)($p->unit ?? ''),(string)($p->qty ?? ''),(string)($p->source_label ?? '')];
        $photos = [];
        foreach ($media as $m) $photos[] = [(string)($m->id ?? ''),(string)($m->category ?? ''),(string)($m->caption ?? ''),(string)($m->file_url ?? '')];
        return hash('sha256', wp_json_encode([$values, $used_parts, $photos]));
    }

    public static function publication_state($case, $parts, $media) {
        global $wpdb;
        $missing = self::missing_fields($case, $media);
        if (!$case) return ['public' => false, 'missing' => $missing, 'stale' => false];
        // If installation has not completed, do not make the report publicly available.
        if (get_option('egms_service_report_schema') !== self::SCHEMA_VERSION) {
            return ['public' => false, 'missing' => array_merge($missing, ['Instalasi tabel Bukti Servis belum selesai']), 'stale' => false];
        }
        $row = $wpdb->get_row($wpdb->prepare('SELECT revision,published,published_at FROM ' . self::table() . ' WHERE case_id=%d', absint($case->id)));
        $stale = $row && (int)$row->published === 1 && !hash_equals((string)$row->revision, self::signature($case, $parts, $media));
        return ['public' => !$missing && $row && (int)$row->published === 1 && !$stale, 'missing' => $missing, 'stale' => (bool)$stale, 'published_at' => $row->published_at ?? null];
    }

    private static function redirect_case($case_id, $message) {
        wp_safe_redirect(add_query_arg(['case_id' => absint($case_id), 'egms_msg' => $message], home_url('/egms-mobile/')) . '#egms-service-report');
        exit;
    }

    public static function save_notes() {
        $case_id = absint($_POST['case_id'] ?? 0);
        if (!self::authorized()) wp_die('Hanya Owner/Admin yang bisa mengubah catatan teknis.', '', ['response' => 403]);
        check_admin_referer('egms_service_report_notes_' . $case_id);
        global $wpdb; $t = self::tables();
        $exists = (int)$wpdb->get_var($wpdb->prepare("SELECT id FROM {$t['cases']} WHERE id=%d", $case_id));
        if (!$exists) wp_die('PKB tidak ditemukan.', '', ['response' => 404]);
        $payload = [];
        foreach (['diagnosis','repair_actions','testing_notes','qc_notes'] as $field) {
            $payload[$field] = sanitize_textarea_field(wp_unslash($_POST[$field] ?? ''));
        }
        $payload['updated_at'] = current_time('mysql');
        $saved = $wpdb->update($t['cases'], $payload, ['id' => $case_id]);
        if ($saved === false) wp_die('Catatan teknis gagal disimpan. Periksa log server.', '', ['response' => 500]);
        if ($saved > 0) {
            $wpdb->insert($t['logs'], ['case_id' => $case_id, 'status' => 'hasil_akhir',
                'note' => 'Catatan teknis untuk Bukti Servis diperbarui. Publikasi perlu ditinjau ulang.',
                'actor' => wp_get_current_user()->display_name]);
        }
        self::redirect_case($case_id, 'Catatan teknis tersimpan. Tinjau ulang sebelum publikasi.');
    }

    public static function change_publication() {
        $case_id = absint($_POST['case_id'] ?? 0);
        if (!self::authorized()) wp_die('Hanya Owner/Admin yang bisa mengatur publikasi.', '', ['response' => 403]);
        check_admin_referer('egms_service_report_publish_' . $case_id);
        $command = sanitize_key(wp_unslash($_POST['report_action'] ?? ''));
        if (!in_array($command, ['publish','unpublish'], true)) wp_die('Aksi tidak valid.', '', ['response' => 400]);
        $data = self::get_data($case_id);
        if (!$data) wp_die('PKB tidak ditemukan.', '', ['response' => 404]);
        list($case,$parts,$media) = $data;
        if (get_option('egms_service_report_schema') !== self::SCHEMA_VERSION) wp_die('Tabel Bukti Servis belum tersedia.', '', ['response' => 503]);
        if ($command === 'publish') {
            if (self::missing_fields($case, $media)) wp_die('Lengkapi diagnosis, repair, testing, QC, tanggal selesai dan foto sebelum publikasi.', '', ['response' => 400]);
            if (empty($_POST['review_confirm'])) wp_die('Admin harus memastikan isi catatan dan foto aman dibagikan kepada customer.', '', ['response' => 400]);
        }
        global $wpdb;
        $ok = $wpdb->replace(self::table(), [
            'case_id' => $case_id, 'revision' => self::signature($case, $parts, $media),
            'published' => $command === 'publish' ? 1 : 0,
            'published_by' => get_current_user_id(), 'published_at' => $command === 'publish' ? current_time('mysql') : null
        ]);
        if ($ok === false) wp_die('Gagal menyimpan pengaturan publikasi Bukti Servis.', '', ['response' => 500]);
        // Confirm that the database actually contains the expected publication state.
        $saved = $wpdb->get_var($wpdb->prepare('SELECT published FROM ' . self::table() . ' WHERE case_id=%d', $case_id));
        if ($saved === null || (int)$saved !== (int)($command === 'publish')) wp_die('Status publikasi belum terverifikasi.', '', ['response' => 500]);
        $wpdb->insert(self::tables()['logs'], ['case_id' => $case_id, 'status' => 'hasil_akhir',
            'note' => $command === 'publish' ? 'Bukti Servis Digital disetujui untuk dibagikan.' : 'Publikasi Bukti Servis Digital dinonaktifkan.',
            'actor' => wp_get_current_user()->display_name]);
        self::redirect_case($case_id, $command === 'publish' ? 'Bukti Servis dipublikasikan.' : 'Bukti Servis ditarik dari publik.');
    }

    public static function is_public($case_id) {
        $data = self::get_data($case_id);
        return $data && self::publication_state($data[0], $data[1], $data[2])['public'];
    }

    public static function mobile_case_panel($case_id, $case = null, $qr_url = '') {
        if (!self::authorized()) return;
        $data = self::get_data($case_id);
        if (!$data) return;
        list($case,$parts,$media) = $data;
        $state = self::publication_state($case,$parts,$media);
        if (!$qr_url && class_exists('EGMS_QR')) $qr_url = EGMS_QR::shareable_link($case_id);
        $url = $qr_url ? add_query_arg('egms_bukti_servis','1',$qr_url) : '';
        ?>
        <section class="egmsm-card" id="egms-service-report">
            <div class="egmsm-info-head"><div><h2>📋 Bukti Servis Digital</h2><p>Laporan akhir pekerjaan dari data PKB; tidak perlu mengetik ulang.</p></div></div>
            <?php if ($state['public']): ?>
                <p style="color:#166534;font-weight:800">✅ Sudah dipublikasikan — perubahan data PKB akan meminta review ulang.</p>
                <?php if ($url): ?><p><a class="egmsm-primary egmsm-link-button" href="<?php echo esc_url($url); ?>" target="_blank" rel="noopener">📄 Lihat / Cetak Bukti Servis</a></p><?php endif; ?>
            <?php elseif ($state['stale']): ?>
                <p style="color:#9a3412;font-weight:800">⚠️ Bukti Servis perlu disetujui ulang karena data PKB telah berubah.</p>
            <?php else: ?>
                <p style="font-weight:750">Belum dipublikasikan kepada pelanggan.</p>
            <?php endif; ?>
            <?php if ($state['missing']): ?>
                <p><strong>Yang perlu dilengkapi:</strong></p><ul><?php foreach ($state['missing'] as $m): ?><li><?php echo esc_html($m); ?></li><?php endforeach; ?></ul>
            <?php else: ?><p>✅ Data utama dan minimal satu foto tersedia. Periksa isi laporan sebelum dipublikasikan.</p><?php endif; ?>
            <details class="egmsm-warranty-form-wrap"><summary>✏️ Isi / koreksi hasil diagnosis, repair, testing dan QC</summary>
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="egmsm-form">
                    <?php wp_nonce_field('egms_service_report_notes_' . $case_id); ?>
                    <input type="hidden" name="action" value="egms_service_report_notes"><input type="hidden" name="case_id" value="<?php echo esc_attr($case_id); ?>">
                    <?php foreach (['diagnosis'=>'Diagnosis akhir','repair_actions'=>'Tindakan perbaikan','testing_notes'=>'Hasil pengujian','qc_notes'=>'Catatan pemeriksaan akhir / QC'] as $field=>$label): ?>
                        <label><?php echo esc_html($label); ?><textarea name="<?php echo esc_attr($field); ?>" rows="3"><?php echo esc_textarea($case->$field ?? ''); ?></textarea></label>
                    <?php endforeach; ?>
                    <button class="egmsm-primary" type="submit">Simpan Catatan Teknis</button>
                </form>
            </details>
            <p style="font-size:13px;color:#64748b">Tanggal selesai dan garansi diatur di panel QR PKB &amp; Garansi. Foto diambil dari galeri PKB. Nama dan nomor telepon customer tidak ditampilkan pada laporan publik. <strong>Perhatian:</strong> halaman QR lama tetap dapat menampilkan seluruh foto PKB; fitur ini tidak menyembunyikan foto pada halaman QR.</p>
            <?php if (!$state['missing'] || $state['public']): ?>
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="egmsm-form">
                    <?php wp_nonce_field('egms_service_report_publish_' . $case_id); ?>
                    <input type="hidden" name="action" value="egms_service_report_publish"><input type="hidden" name="case_id" value="<?php echo esc_attr($case_id); ?>">
                    <?php if (!$state['public'] && !$state['missing']): ?>
                        <input type="hidden" name="report_action" value="publish">
                        <label class="egmsm-check-label"><input type="checkbox" name="review_confirm" value="1" required> Saya sudah memeriksa catatan teknis dan foto; isinya boleh dilihat pelanggan.</label>
                        <button type="submit" class="egmsm-primary">✅ Publikasikan Bukti Servis</button>
                    <?php elseif ($state['public']): ?>
                        <input type="hidden" name="report_action" value="unpublish">
                        <button type="submit" class="egmsm-secondary" onclick="return confirm('Tarik akses Bukti Servis untuk pelanggan?')">Nonaktifkan Publikasi</button>
                    <?php endif; ?>
                </form>
            <?php endif; ?>
        </section>
        <?php
    }

    public static function render_public($case, $parts, $media, $original_qr_url) {
        $state = self::publication_state($case, $parts, $media);
        if (!$state['public']) {
            status_header(404);
            nocache_headers();
            header('X-Robots-Tag: noindex, nofollow, noarchive', true);
            echo '<!doctype html><html lang="id"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Bukti Servis belum tersedia</title><body style="font-family:system-ui;padding:32px;max-width:600px;margin:auto"><h1>Bukti Servis belum tersedia</h1><p>Laporan ini belum dipublikasikan atau perlu ditinjau ulang oleh bengkel.</p><p>Silakan hubungi Edmond Auto Garage.</p></body></html>';
            return;
        }
        nocache_headers(); header('X-Robots-Tag: noindex, nofollow, noarchive', true);
        header('Content-Type: text/html; charset=' . get_bloginfo('charset'));
        $vehicle = trim(implode(' ',array_filter([(string)($case->brand??''),(string)($case->model??''),(string)($case->year??'')])));
        $module = trim(implode(' ',array_filter([(string)($case->system_type??''),(string)($case->module_vendor??''),(string)($case->module_code??'')])));
        $format = static function($date) { return $date ? wp_date('d/m/Y', strtotime((string)$date)) : '—'; };
        $labels = ['pcb_sebelum'=>'PCB sebelum repair','pcb_sesudah'=>'PCB sesudah repair','testing'=>'Pengujian','qc'=>'QC','modul'=>'Modul','kendaraan'=>'Kendaraan','lainnya'=>'Lainnya'];
        $selected = [];
        foreach (['pcb_sebelum', 'pcb_sesudah', 'testing', 'qc', 'modul', 'kendaraan', 'lainnya'] as $category) {
            foreach ($media as $photo) {
                if ((string)$photo->category === $category && count($selected) < 6) $selected[] = $photo;
            }
        }
        ?>
        <!doctype html><html lang="id"><head><meta charset="<?php echo esc_attr(get_bloginfo('charset')); ?>"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow,noarchive"><title><?php echo esc_html('Bukti Servis '.$case->case_code.' - Edmond Auto Garage'); ?></title>
        <style>
            *{box-sizing:border-box}body{margin:0;background:#eff3f9;font:15px/1.5 system-ui,-apple-system,Segoe UI,Roboto,sans-serif;color:#14233c}
            .sheet{max-width:800px;margin:22px auto;background:#fff;padding:32px;border:1px solid #dce3ee;border-radius:16px;box-shadow:0 10px 32px #172b4e12}
            .brand{display:flex;align-items:center;gap:12px;padding-bottom:20px;border-bottom:3px solid #1d4ed8}.logo{background:#050505;border-radius:12px;width:46px;height:46px;display:grid;place-items:center;overflow:hidden;flex:none}.logo img{display:block;width:100%;height:100%;object-fit:cover}.brand h1{font-size:20px;margin:0}.brand p{font-size:12px;color:#65758e;margin:0}
            .eyebrow{text-transform:uppercase;letter-spacing:.15em;font-size:11px;font-weight:900;color:#1d4ed8;margin-top:28px}.title{font-size:30px;line-height:1.12;margin:8px 0 6px}.muted{color:#64748b;font-size:13px}.status{display:inline-block;padding:4px 11px;background:#dcfce7;color:#166534;border-radius:999px;font-weight:800;font-size:12px}
            .facts{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px;border-top:1px solid #e2e8f0;border-bottom:1px solid #e2e8f0;padding:18px 0;margin:20px 0}.fact span{font-size:11px;color:#64748b;display:block}.fact strong{overflow-wrap:anywhere}
            h2{font-size:16px;margin:23px 0 8px;padding-bottom:7px;border-bottom:1px solid #e2e8f0}p.detail{margin:0;white-space:pre-line;overflow-wrap:anywhere}.empty{color:#64748b}
            .parts{width:100%;border-collapse:collapse}.parts td{padding:8px 2px;border-bottom:1px solid #e2e8f0}.parts td:last-child{text-align:right;white-space:nowrap}
            .photos{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px}.photos figure{margin:0;break-inside:avoid}.photos img{display:block;width:100%;aspect-ratio:4/3;object-fit:cover;border-radius:9px;border:1px solid #e2e8f0}.photos figcaption{font-size:11px;color:#475569;margin-top:5px;overflow-wrap:anywhere}
            .warranty{border:1px solid #bfdbfe;background:#eff6ff;border-radius:12px;padding:15px}.warranty strong{color:#1e40af}.foot{padding-top:15px;border-top:1px solid #e2e8f0;margin-top:24px;font-size:12px;color:#64748b}.toolbar{max-width:800px;margin:15px auto 0;display:flex;gap:10px;flex-wrap:wrap}.toolbar button,.toolbar a{border:0;background:#1d4ed8;color:white;padding:12px 16px;border-radius:10px;font-weight:800;font-size:14px;text-decoration:none;cursor:pointer}.toolbar a{background:#334155}
            @media(max-width:600px){.sheet{margin:0;padding:18px 16px;border:0;border-radius:0}.facts{grid-template-columns:1fr 1fr}.photos{grid-template-columns:repeat(2,1fr)}.title{font-size:25px}.toolbar{margin:0;padding:12px;background:#fff}}
            @media print{@page{size:A4;margin:13mm}html,body{background:#fff!important}.sheet{max-width:none;border:0;box-shadow:none;margin:0;padding:0}.toolbar{display:none!important}h2,.warranty,.photos figure{break-inside:avoid}.photos{grid-template-columns:repeat(3,minmax(0,1fr))}.brand{padding-top:0}}
        </style></head><body>
            <div class="toolbar"><button type="button" onclick="window.print()">🖨️ Cetak / Simpan PDF</button><a href="<?php echo esc_url($original_qr_url); ?>">← Kembali ke QR &amp; Garansi</a></div>
            <main class="sheet"><div class="brand"><span class="logo"><img src="<?php echo esc_url(EGMS_URL . "assets/edmond-logo.png"); ?>" alt="Logo Edmond Auto Garage" width="46" height="46"></span><div><h1>Edmond Auto Garage</h1><p>Spesialis ECU &amp; Elektrikal Mobil · Bukti hasil pekerjaan digital</p></div></div>
            <div class="eyebrow">Laporan akhir pekerjaan</div><h1 class="title">Bukti Servis Digital</h1><div><strong><?php echo esc_html($case->case_code); ?></strong> · <span class="status"><?php echo esc_html($case->status==='diserahkan'?'Sudah Diserahkan':'Selesai'); ?></span></div>
            <div class="facts">
                <?php foreach (['Nomor Polisi'=>$case->plate_number??'','Kendaraan'=>$vehicle,'Sistem / Modul'=>$module,'Tanggal Masuk'=>$format($case->intake_date??''),'Tanggal Selesai'=>$format($case->completion_date??''),'Teknisi'=>$case->technician??''] as $label=>$value): ?>
                    <div class="fact"><span><?php echo esc_html($label); ?></span><strong><?php echo esc_html($value?:'—'); ?></strong></div>
                <?php endforeach; ?>
            </div>
            <?php foreach (['Keluhan awal'=>'complaint','Hasil diagnosis'=>'diagnosis','Tindakan perbaikan'=>'repair_actions','Hasil pengujian'=>'testing_notes','Pemeriksaan akhir / QC'=>'qc_notes'] as $label=>$field): ?>
                <section><h2><?php echo esc_html($label); ?></h2><p class="detail"><?php echo esc_html($case->$field ?? '—'); ?></p></section>
            <?php endforeach; ?>
            <section><h2>Sparepart yang Digunakan</h2><?php if (!$parts): ?><p class="empty">Tidak ada sparepart yang dicatat pada pekerjaan ini.</p><?php else: ?><table class="parts"><tbody><?php foreach ($parts as $part): ?><tr><td><?php echo esc_html(trim(($part->part_code??'').' '.($part->part_name??'Sparepart'))); ?></td><td><?php echo esc_html(number_format_i18n((float)$part->qty,2).' '.($part->unit?:'pcs')); ?></td></tr><?php endforeach; ?></tbody></table><?php endif; ?></section>
            <section><h2>Dokumentasi Foto</h2><div class="photos"><?php foreach ($selected as $photo): ?><figure><img src="<?php echo esc_url($photo->file_url); ?>" alt="<?php echo esc_attr($labels[$photo->category]??'Foto pekerjaan'); ?>" loading="lazy"><figcaption><?php echo esc_html(($labels[$photo->category]??'Dokumentasi').(!empty($photo->caption)?' — '.$photo->caption:'')); ?></figcaption></figure><?php endforeach; ?></div><p class="muted">Dokumentasi lain dapat dilihat pada halaman QR PKB.</p></section>
            <section><h2>Informasi Garansi</h2><div class="warranty"><strong><?php echo esc_html(!empty($case->warranty_until)?'Garansi hingga '.$format($case->warranty_until):'Garansi belum ditetapkan'); ?></strong><?php if (!empty($case->warranty_days)): ?><p class="detail"><?php echo esc_html((int)$case->warranty_days.' hari sesuai data PKB.'); ?></p><?php endif; ?><?php if (!empty($case->result_notes)): ?><p class="detail"><?php echo esc_html($case->result_notes); ?></p><?php endif; ?></div></section>
            <footer class="foot">Dokumen ini berasal dari PKB EGMS <?php echo esc_html($case->case_code); ?>. Dapat diverifikasi melalui QR PKB. Tidak menggantikan nota pembayaran. Informasi dapat diperbarui jika bengkel melakukan koreksi dan menyetujui publikasi ulang.</footer>
            </main>
        </body></html>
        <?php
    }
}
