<?php
if (!defined('ABSPATH')) exit;

/**
 * EGMS Tahap 3: WhatsApp SEMI-OTOMATIS.
 *
 * Pembuatan draf setelah status PKB berubah; admin meninjau, mengedit,
 * lalu menekan sendiri tombol Kirim di WhatsApp. EGMS TIDAK mempunyai
 * jalur pengiriman ke WhatsApp API di versi ini.
 *
 * NOTE: Record "dicatat dikirim" adalah pengakuan admin, BUKAN bukti
 * pesan diterima/dibaca di WhatsApp.
 */
class EGMS_WhatsApp_Notifications {
    const SCHEMA_OPTION = 'egms_wa_notifications_schema';
    const SCHEMA_VERSION = '3';
    const SETTINGS_OPTION = 'egms_wa_notifications_options';

    private static function consent_table() {
        global $wpdb;
        return $wpdb->prefix . 'egms_wa_case_consent';
    }
    private static function queue_table() {
        global $wpdb;
        return $wpdb->prefix . 'egms_wa_outbox';
    }
    private static function allowed() {
        return is_user_logged_in() && current_user_can('egms_admin_access');
    }
    private static function owner() {
        return is_user_logged_in() && current_user_can('egms_owner_access');
    }
    public static function init() {
        self::disable_automatic_live();
        add_action('egms_case_status_changed', [__CLASS__, 'on_case_status_changed'], 10, 3);
        add_action('egms_case_created', [__CLASS__, 'on_case_created'], 10, 1);
        // Preserve legacy scheduled callback ONLY to cancel pending messages safely.
        add_action('egms_wa_dispatch_one', [__CLASS__, 'dispatch_one'], 10, 1);
        add_action('admin_post_egms_wa_case_consent', [__CLASS__, 'save_case_consent']);
        add_action('admin_post_egms_wa_global_settings', [__CLASS__, 'save_settings']);
        add_action('admin_post_egms_wa_manual_action', [__CLASS__, 'manual_action']);
        add_action('admin_menu', [__CLASS__, 'menu'], 100);
        add_action('admin_notices', [__CLASS__, 'schema_notice']);
    }
    /** Hard stop: never allow an old v5.8 LIVE setting to survive upgrade. */
    private static function disable_automatic_live() {
        $option = (array)get_option(self::SETTINGS_OPTION, []);
        if (!array_key_exists('enabled', $option) || (int)$option['enabled'] !== 0 || ($option['mode'] ?? '') !== 'manual') {
            $option['enabled'] = 0;
            $option['mode'] = 'manual';
            update_option(self::SETTINGS_OPTION, $option, false);
        }
    }
    public static function activate() {
        self::disable_automatic_live();
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $charset = $wpdb->get_charset_collate();
        $consent = self::consent_table();
        $outbox = self::queue_table();
        // Idempotent migration. Existing consent and outbox rows are preserved.
        dbDelta("CREATE TABLE {$consent} (
            case_id BIGINT UNSIGNED NOT NULL,
            enabled TINYINT(1) NOT NULL DEFAULT 0,
            recipient VARCHAR(20) NOT NULL DEFAULT '',
            consent_note TEXT NULL,
            consent_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
            consent_at DATETIME NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY  (case_id),
            KEY enabled (enabled)
        ) {$charset};");
        dbDelta("CREATE TABLE {$outbox} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            case_id BIGINT UNSIGNED NOT NULL,
            recipient VARCHAR(20) NOT NULL,
            old_status VARCHAR(50) NOT NULL,
            new_status VARCHAR(50) NOT NULL,
            message_kind VARCHAR(24) NOT NULL DEFAULT 'status',
            event_key VARCHAR(64) NOT NULL,
            state VARCHAR(22) NOT NULL DEFAULT 'prepared',
            attempts INT NOT NULL DEFAULT 0,
            provider_message_id VARCHAR(180) NULL,
            last_error TEXT NULL,
            manual_text TEXT NULL,
            manual_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
            manual_at DATETIME NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            accepted_at DATETIME NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY event_key (event_key),
            KEY case_id (case_id),
            KEY state (state),
            KEY created_at (created_at)
        ) {$charset};");
        $consent_ok = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $consent)) === $consent;
        $outbox_ok = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $outbox)) === $outbox;
        $column_ok = $outbox_ok
            && $wpdb->get_var($wpdb->prepare("SHOW COLUMNS FROM {$outbox} LIKE %s", 'manual_text')) === 'manual_text'
            && $wpdb->get_var($wpdb->prepare("SHOW COLUMNS FROM {$outbox} LIKE %s", 'message_kind')) === 'message_kind';
        // Some MySQL drivers return a column object or the 'Field' text via get_var.
        if ($consent_ok && $column_ok) {
            // Old automatic jobs and old unreviewed templates must never be sent as new drafts.
            $wpdb->query("UPDATE {$outbox} SET state='skipped', last_error='Dibatalkan saat beralih ke WhatsApp manual.', updated_at=UTC_TIMESTAMP() WHERE state IN ('pending','processing')");
            if (get_option(self::SCHEMA_OPTION) !== self::SCHEMA_VERSION) {
                $wpdb->query("UPDATE {$outbox} SET state='skipped', last_error='Draf lama diganti format pesan berdasarkan tahap pekerjaan.', updated_at=UTC_TIMESTAMP() WHERE state='prepared'");
            }
            update_option(self::SCHEMA_OPTION, self::SCHEMA_VERSION, false);
            delete_option('egms_wa_schema_error');
            return true;
        }
        update_option('egms_wa_schema_error', 'Upgrade tabel catatan WhatsApp manual belum lengkap. Draf belum dapat dicatat; pengiriman otomatis tetap nonaktif.');
        return false;
    }
    public static function maybe_install() {
        if (get_option(self::SCHEMA_OPTION) === self::SCHEMA_VERSION) return;
        if (get_transient('egms_wa_install_lock')) return;
        set_transient('egms_wa_install_lock', '1', 300);
        self::activate();
    }
    public static function schema_notice() {
        if (!self::owner()) return;
        $err = get_option('egms_wa_schema_error');
        if ($err) echo '<div class="notice notice-error"><p><strong>EGMS WA:</strong> '.esc_html($err).'</p></div>';
    }
    private static function case_data($case_id) {
        global $wpdb;
        $cases = $wpdb->prefix.'egms_cases';
        $customers = $wpdb->prefix.'egms_customers';
        return $wpdb->get_row($wpdb->prepare(
            "SELECT c.id,c.case_code,c.status,cu.whatsapp,cu.name customer_name,cu.workshop_name FROM {$cases} c JOIN {$customers} cu ON c.customer_id=cu.id WHERE c.id=%d",
            absint($case_id)
        ));
    }
    public static function normalize_phone($phone) {
        $digits = preg_replace('/\D+/', '', (string)$phone);
        if (strpos($digits, '0') === 0) $digits = '62'.substr($digits,1);
        elseif (strpos($digits, '8') === 0) $digits = '62'.$digits;
        return preg_match('/^628[0-9]{7,12}$/D', $digits) ? $digits : '';
    }
    public static function status_label($code) {
        $labels = [
            'data_belum_lengkap'=>'Registrasi diterima',
            'menunggu_pemeriksaan'=>'Menunggu pemeriksaan',
            'sedang_diagnosis'=>'Sedang diagnosis',
            'menunggu_persetujuan'=>'Menunggu persetujuan',
            'menunggu_approval'=>'Menunggu persetujuan',
            'estimasi_biaya'=>'Penyusunan estimasi',
            'sedang_repair'=>'Proses perbaikan',
            'sedang_testing'=>'Sedang pengujian',
            'qc'=>'Pemeriksaan akhir',
            'selesai'=>'Pekerjaan selesai',
            'tidak_dapat_direpair'=>'Tidak dapat diperbaiki',
            'diserahkan'=>'Sudah diserahkan',
        ];
        return $labels[(string)$code] ?? '';
    }
    private static function consent($case_id) {
        global $wpdb;
        $table = self::consent_table();
        return $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE case_id=%d", absint($case_id)));
    }
    private static function has_consent($case_id, $phone) {
        $row = self::consent($case_id);
        return $row && (int)$row->enabled===1 && $phone!=='' && hash_equals((string)$row->recipient, $phone);
    }
    private static function masked($digits) {
        return $digits ? substr($digits,0,4).'••••'.substr($digits,-3) : '-';
    }
    private static function state_label($state) {
        $labels = [
            'prepared'=>'Siap diperiksa admin',
            'manual_recorded'=>'Dicatat admin: sudah dikirim (belum diverifikasi WA)',
            'skipped'=>'Dibatalkan / kedaluwarsa',
            'pending'=>'Antrean lama (tidak akan dikirim)',
            'processing'=>'Antrean lama (tidak akan dikirim)',
            'accepted'=>'Riwayat API Meta (pengiriman belum tentu diterima)',
            'failed'=>'Gagal sebelumnya',
            'unknown'=>'Status API lama belum pasti',
            'simulated'=>'Simulasi lama (tidak dikirim)',
        ];
        return $labels[(string)$state] ?? (string)$state;
    }
    private static function mobile_url($case_id, $message) {
        return add_query_arg(['case_id'=>absint($case_id), 'egms_msg'=>$message], home_url('/egms-mobile/')).'#egms-wa-notification';
    }
    private static function recent_rows($case_id) {
        global $wpdb;
        $t = self::queue_table();
        return (array)$wpdb->get_results($wpdb->prepare("SELECT * FROM {$t} WHERE case_id=%d ORDER BY id DESC LIMIT 8",absint($case_id)));
    }
    /** A message template is chosen by business milestone, not by every event indiscriminately. */
    private static function message_kind($status) {
        if ((string)$status === 'data_belum_lengkap') return 'registration';
        if (in_array((string)$status, ['selesai','diserahkan'], true)) return 'completion';
        return 'status';
    }
    private static function draft_text($case, $kind) {
        $kind = in_array((string)$kind, ['registration','status','completion'], true) ? $kind : 'status';
        $code = (string)$case->case_code;
        $label = self::status_label($case->status) ?: 'Status diperbarui';
        $text = "Halo, kami dari Edmond Auto Garage.\n\n";
        if ($kind === 'registration') {
            $text .= "Registrasi pekerjaan {$code} telah kami terima.\n";
            $text .= "Status awal: {$label}.\n";
            $url = class_exists('EGMS_Customer_Tracking') && method_exists('EGMS_Customer_Tracking','shareable_link')
                ? EGMS_Customer_Tracking::shareable_link((int)$case->id) : '';
            if ($url) $text .= "\nPantau perkembangan pekerjaan melalui link khusus berikut (jangan dibagikan ke pihak lain):\n{$url}\n";
            $text .= "\nKami akan mengabari jika ada perkembangan penting. ";
        } elseif ($kind === 'completion') {
            $text .= ((string)$case->status === 'diserahkan')
                ? "Pekerjaan {$code} telah selesai dan unit tercatat diserahkan.\n"
                : "Pekerjaan {$code} telah selesai. Untuk pengambilan/pengiriman, mohon tunggu konfirmasi akhir dari admin.\n";
            $url = class_exists('EGMS_QR') && method_exists('EGMS_QR','shareable_link')
                ? EGMS_QR::shareable_link((int)$case->id) : '';
            if ($url) $text .= "\nDokumentasi pekerjaan dan informasi garansi dapat dilihat melalui link QR PKB berikut:\n{$url}\n";
        } else {
            $text .= "Pembaruan pekerjaan {$code}: {$label}.\n";
            // Status changes intentionally omit links to avoid repeatedly sending them.
            if (in_array((string)$case->status, ['sedang_testing','qc'], true)) {
                $text .= "Unit masih dalam pemeriksaan, belum dinyatakan siap diambil.\n";
            }
        }
        return trim($text . "\nJika membutuhkan informasi lebih lanjut, silakan balas pesan ini. Terima kasih.");
    }
    private static function latest_prepared($case_id, $status, $phone, $kind) {
        global $wpdb;
        $t = self::queue_table();
        return $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$t} WHERE case_id=%d AND new_status=%s AND recipient=%s AND message_kind=%s AND state='prepared' ORDER BY id DESC LIMIT 1",
            absint($case_id), sanitize_key((string)$status), (string)$phone, sanitize_key((string)$kind)
        ));
    }
    private static function create_draft($case_id, $old_status, $new_status, $kind = '') {
        if (get_option(self::SCHEMA_OPTION) !== self::SCHEMA_VERSION) return false;
        $case = self::case_data($case_id);
        $phone = $case ? self::normalize_phone($case->whatsapp) : '';
        if (!$case || !$phone || (string)$case->status !== (string)$new_status || !self::status_label($new_status)) return false;
        $kind = in_array((string)$kind, ['registration','status','completion'], true) ? $kind : self::message_kind($new_status);
        global $wpdb;
        $t = self::queue_table();
        $now = current_time('mysql',true);
        // Invalidate outdated drafts (including legacy drafts for other kinds).
        $wpdb->query($wpdb->prepare("UPDATE {$t} SET state='skipped', last_error='Status PKB atau jenis pesan berubah.', updated_at=%s WHERE case_id=%d AND state='prepared' AND (new_status<>%s OR recipient<>%s OR message_kind<>%s)", $now, $case_id, $new_status, $phone, $kind));
        if (self::latest_prepared($case_id, $new_status, $phone, $kind)) return true;
        return $wpdb->insert($t, [
            'case_id'=>$case_id,
            'recipient'=>$phone,
            'old_status'=>sanitize_key((string)$old_status),
            'new_status'=>sanitize_key((string)$new_status),
            'message_kind'=>$kind,
            'event_key'=>hash('sha256',wp_generate_uuid4().':'.$case_id.':'.$new_status.':'.$kind),
            'state'=>'prepared', 'created_at'=>$now, 'updated_at'=>$now,
        ]) !== false;
    }
    /** A new PKB creates an internal draft only; no outbound WhatsApp request. */
    public static function on_case_created($case_id) {
        self::create_draft(absint($case_id), 'registrasi_baru', 'data_belum_lengkap', 'registration');
    }
    /** A status update never sends directly. It only prepares text for admin review. */
    public static function on_case_status_changed($case_id,$old_status,$new_status) {
        $case_id = absint($case_id);
        $old_status = sanitize_key((string)$old_status);
        $new_status = sanitize_key((string)$new_status);
        if (!$case_id || !$new_status || $old_status===$new_status) return;
        self::create_draft($case_id,$old_status,$new_status);
    }
    /** Legacy v5.8 cron handler: hard cancellation, no outgoing requests. */
    public static function dispatch_one($id) {
        if (get_option(self::SCHEMA_OPTION) !== self::SCHEMA_VERSION) return;
        global $wpdb;
        $t = self::queue_table();
        $wpdb->update($t, [
            'state'=>'skipped','updated_at'=>current_time('mysql',true),
            'last_error'=>'Pengiriman otomatis telah dimatikan; gunakan WA manual.'
        ], ['id'=>absint($id),'state'=>'pending']);
    }
    public static function mobile_case_panel($case_id) {
        if (!self::allowed()) return;
        $case = self::case_data($case_id);
        if (!$case) return;
        $schema_ok = get_option(self::SCHEMA_OPTION)===self::SCHEMA_VERSION;
        $phone = self::normalize_phone($case->whatsapp);
        $row = $schema_ok ? self::consent($case_id) : null;
        $consent_ok = $schema_ok && self::has_consent($case_id,$phone);
        $kind = self::message_kind($case->status);
        $draft = $schema_ok ? self::latest_prepared($case_id,$case->status,$phone,$kind) : null;
        $history = $schema_ok ? self::recent_rows($case_id) : [];
        $text = self::draft_text($case, $kind);
        $wa_url = $phone ? 'https://wa.me/'.$phone.'?text='.rawurlencode($text) : '';
        $can_send = $schema_ok && $phone && $consent_ok && $draft && hash_equals((string)$draft->recipient,$phone);
        if ($kind==='registration' && !class_exists('EGMS_Customer_Tracking')) $can_send=false;
        $tracking_link = $kind === 'registration' && class_exists('EGMS_Customer_Tracking') ? EGMS_Customer_Tracking::shareable_link((int)$case_id) : '';
        $qr_link = $kind === 'completion' && class_exists('EGMS_QR') ? EGMS_QR::shareable_link((int)$case_id) : '';
        if ($kind === 'registration' && !$tracking_link) $can_send = false;
        if ($kind === 'completion' && !$qr_link) $can_send = false;
        ?>
        <details class="egmsm-card" id="egms-wa-notification" style="padding:16px" <?php echo isset($_GET['egms_msg']) ? 'open' : ''; ?>>
          <summary style="font-size:18px;font-weight:750;cursor:pointer;min-height:44px;padding:7px 0">💬 WhatsApp Semi-Otomatis <span style="font-size:12px;font-weight:500">— draf & pemeriksaan admin</span></summary>
          <div style="padding-top:10px;font-size:14px;line-height:1.5">
            <?php if (isset($_GET['egms_msg'])): ?><p role="status" style="padding:8px;border-radius:8px;background:#e8f5ee;color:#15513b"><?php echo esc_html(sanitize_text_field(wp_unslash($_GET['egms_msg']))); ?></p><?php endif; ?>
            <p><strong>Mode aman:</strong> tidak ada pengiriman otomatis melalui server/API. Admin harus membuka WhatsApp, memeriksa penerima, dan menekan Kirim sendiri.</p>
            <p><strong>Jenis pesan:</strong> <?php echo esc_html(['registration'=>'Konfirmasi penerimaan + link tracking','status'=>'Update status tanpa link berulang','completion'=>'Selesai + dokumentasi & garansi'][$kind]); ?></p>
            <p><strong>Nomor customer:</strong> <?php echo esc_html(self::masked($phone)); ?> &nbsp; <strong>Izin:</strong> <?php echo $consent_ok ? '✅ Tercatat' : '⚠️ Belum valid / nomor berubah'; ?></p>
            <?php if (!$schema_ok): ?><p role="alert">Tabel log belum siap. Periksa menu Pengaturan WhatsApp Owner atau minta pemeriksaan database.</p><?php endif; ?>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="margin:12px 0">
                <input type="hidden" name="action" value="egms_wa_case_consent">
                <input type="hidden" name="case_id" value="<?php echo (int)$case_id; ?>">
                <?php wp_nonce_field('egms_wa_case_consent_'.(int)$case_id); ?>
                <label style="display:block;margin-bottom:8px"><input type="checkbox" name="enabled" value="1" <?php checked($consent_ok); ?>> Pelanggan setuju menerima update pekerjaan lewat WhatsApp</label>
                <label style="display:block">Catatan bukti izin (minimal 10 karakter)
                    <textarea name="consent_note" rows="2" style="width:100%" placeholder="Contoh: Setuju via WA pada tanggal ..."><?php echo esc_textarea($row ? $row->consent_note : ''); ?></textarea>
                </label>
                <button type="submit" class="egmsm-secondary" <?php disabled(!$schema_ok); ?>>Simpan Izin</button>
            </form>
            <div style="border:1px solid #dae4ee;border-radius:12px;padding:12px;margin-top:14px">
                <p style="margin:0 0 8px"><strong>📝 Draf <?php echo esc_html(['registration'=>'konfirmasi penerimaan','status'=>'pembaruan status','completion'=>'pekerjaan selesai'][$kind]); ?>:</strong> <?php echo esc_html(self::status_label($case->status) ?: '-'); ?></p>
                <?php if (!$draft && $schema_ok && $phone): ?>
                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="margin-bottom:12px">
                      <input type="hidden" name="action" value="egms_wa_manual_action"><input type="hidden" name="operation" value="prepare">
                      <input type="hidden" name="case_id" value="<?php echo (int)$case_id; ?>">
                      <?php wp_nonce_field('egms_wa_manual_action_'.(int)$case_id); ?>
                      <button type="submit" class="egmsm-secondary">＋ <?php echo esc_html(['registration'=>'Siapkan Pesan Penerimaan','status'=>'Siapkan Update Status','completion'=>'Siapkan Pesan Selesai'][$kind]); ?></button>
                    </form>
                <?php endif; ?>
                <?php if ($draft): ?><p style="font-size:12px">Draf tercatat: <?php echo esc_html(wp_date('d/m/Y H:i', strtotime($draft->created_at.' UTC'))); ?>. Belum dikirim.</p><?php endif; ?>
                <label for="egms-wa-draft-<?php echo (int)$case_id; ?>">Pesan untuk customer (boleh diedit)</label>
                <textarea id="egms-wa-draft-<?php echo (int)$case_id; ?>" data-egms-wa-text rows="7" maxlength="1000" style="width:100%;min-height:150px;font-size:15px;line-height:1.5"><?php echo esc_textarea($text); ?></textarea>
                <?php if ($kind === 'registration' && !$tracking_link): ?>
                <p role="status" style="padding:9px;background:#fff7ed;color:#7c4510;border-radius:8px">Link tracking belum aktif. Buka <a href="#egms-customer-tracking">Tracking PKB Pelanggan</a> → <strong>Aktifkan Tracking</strong>, kemudian muat ulang WA Manual sebelum mengirim konfirmasi penerimaan.</p>
                <?php endif; ?>
                <?php if ($kind === 'completion' && !$qr_link): ?><p role="alert">Link QR dokumentasi belum siap. Cek menu QR PKB &amp; Garansi dahulu.</p><?php endif; ?>
                <?php if ($kind === 'completion' && $qr_link): ?>
                  <label style="display:block;margin:8px 0;padding:10px;background:#fff7ed;color:#683c0b;border-radius:8px"><input type="checkbox" data-egms-wa-photos-reviewed> Saya sudah memeriksa foto dokumentasi dan informasi garansi yang akan terlihat oleh pelanggan.</label>
                <?php endif; ?>
                <p style="font-size:12px">Admin wajib meninjau nomor dan isi pesan sebelum mengirim. Jangan cantumkan diagnosis internal atau biaya tanpa persetujuan.</p>
                <?php if ($can_send): ?>
                    <a href="<?php echo esc_url($wa_url); ?>" data-egms-wa-open target="_blank" rel="noopener noreferrer" class="egmsm-primary egmsm-link-button" style="display:inline-block;margin:6px 0">💬 Buka WhatsApp — Cek & Kirim</a>
                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" data-egms-wa-record style="margin-top:10px">
                        <input type="hidden" name="action" value="egms_wa_manual_action"><input type="hidden" name="operation" value="record_sent">
                        <input type="hidden" name="case_id" value="<?php echo (int)$case_id; ?>">
                        <input type="hidden" name="outbox_id" value="<?php echo (int)$draft->id; ?>">
                        <?php wp_nonce_field('egms_wa_manual_action_'.(int)$case_id); ?>
                        <input type="hidden" name="manual_text" value="" data-egms-wa-record-text>
                        <input type="hidden" name="photos_reviewed" value="0" data-egms-wa-photos-hidden>
                        <button type="submit" class="egmsm-secondary">✅ Catat: Saya Sudah Mengirim</button>
                    </form>
                    <small>Pencatatan ini dilakukan admin setelah mengirim; EGMS tidak dapat memeriksa apakah pesan benar-benar terkirim/terbaca di WhatsApp.</small>
                <?php else: ?>
                    <p style="padding:8px;background:#fff7ed;border-radius:8px;color:#804612">Tombol kirim belum aktif. <?php echo esc_html(!$phone ? 'Lengkapi nomor WhatsApp customer yang valid.' : (!$consent_ok ? 'Simpan izin customer terlebih dahulu.' : 'Siapkan draf status ini dan pastikan link Tracking/QR tersedia.')); ?></p>
                <?php endif; ?>
            </div>
            <?php if ($history): ?>
                <details style="margin-top:15px"><summary style="cursor:pointer;font-weight:650">Riwayat pesan & draf (<?php echo count($history); ?> terbaru)</summary>
                    <?php foreach ($history as $h): ?>
                    <div style="border-bottom:1px solid #dce4ec;padding:9px 0">
                        <strong><?php echo esc_html(self::status_label($h->new_status) ?: $h->new_status); ?></strong><br>
                        <small><?php echo esc_html(wp_date('d/m/Y H:i', strtotime($h->created_at.' UTC')).' — '.self::state_label($h->state)); ?></small>
                        <?php if ($h->manual_at): ?><br><small>Dicatat pada <?php echo esc_html(wp_date('d/m/Y H:i', strtotime($h->manual_at.' UTC'))); ?> (waktu situs)<?php $actor = $h->manual_by ? get_userdata((int)$h->manual_by) : false; if ($actor) echo ' oleh '.esc_html($actor->display_name); ?></small><?php endif; ?>
                        <?php if ($h->last_error): ?><br><small><?php echo esc_html($h->last_error); ?></small><?php endif; ?>
                    </div>
                    <?php endforeach; ?>
                </details>
            <?php endif; ?>
            <?php if (self::owner()): ?><p><a href="<?php echo esc_url(admin_url('admin.php?page=egms-wa-settings')); ?>">⚙️ Riwayat & mode WhatsApp Owner</a></p><?php endif; ?>
          </div>
        </details>
        <script>
        (function(){
          var root=document.getElementById('egms-wa-notification');
          if(!root || root.dataset.egmsInit==='1') return;
          root.dataset.egmsInit='1';
          document.querySelectorAll('a[href="#egms-wa-notification"]').forEach(function(shortcut){
            shortcut.addEventListener('click',function(event){
              event.preventDefault();root.open=true;
              root.scrollIntoView({behavior:'smooth',block:'start'});
            });
          });
          var text=root.querySelector('[data-egms-wa-text]');
          var link=root.querySelector('[data-egms-wa-open]');
          var form=root.querySelector('[data-egms-wa-record]');
          var photosReviewed=root.querySelector('[data-egms-wa-photos-reviewed]');
          if(!text) return;
          if(link){
            var base=link.getAttribute('href').split('?')[0];
            link.addEventListener('click',function(ev){if(photosReviewed && !photosReviewed.checked){ev.preventDefault();alert('Periksa dokumentasi dan konfirmasi centang sebelum membuka WhatsApp.');}});
            var sync=function(){link.setAttribute('href',base+'?text='+encodeURIComponent(text.value.slice(0,1000)));};
            text.addEventListener('input',sync);sync();
          }
          if(form){
            form.addEventListener('submit',function(ev){
              var val=text.value.trim();
              if(!val){ev.preventDefault();alert('Isi pesan terlebih dahulu.');return;}
              if(photosReviewed && !photosReviewed.checked){ev.preventDefault();alert('Periksa foto dokumentasi dan garansi sebelum mencatat pengiriman.');return;}
              var checkedField=form.querySelector('[data-egms-wa-photos-hidden]');if(checkedField)checkedField.value=photosReviewed && photosReviewed.checked?'1':'0';
              if(!window.confirm('Yakin pesan SUDAH dikirim melalui WhatsApp? EGMS hanya mencatat pengakuan admin, bukan bukti pengiriman.')){ev.preventDefault();return;}
              var hidden=form.querySelector('[data-egms-wa-record-text]');if(hidden)hidden.value=val.slice(0,1000);
            });
          }
        })();
        </script>
        <?php
    }
    public static function save_case_consent() {
        if (!self::allowed()) wp_die('Akses ditolak.','',['response'=>403]);
        if (get_option(self::SCHEMA_OPTION)!==self::SCHEMA_VERSION) wp_die('Database log WA belum siap.');
        $case_id = absint($_POST['case_id'] ?? 0);
        check_admin_referer('egms_wa_case_consent_'.$case_id);
        $case = self::case_data($case_id);
        if (!$case) wp_die('PKB tidak ditemukan.','',['response'=>404]);
        $enabled = !empty($_POST['enabled']) ? 1 : 0;
        $phone = self::normalize_phone($case->whatsapp);
        $note = sanitize_textarea_field(wp_unslash($_POST['consent_note'] ?? ''));
        if ($enabled && (!$phone || strlen(trim($note)) < 10)) wp_die('Nomor WA belum valid atau bukti izin kurang dari 10 karakter.','',['response'=>400]);
        global $wpdb;
        $t = self::consent_table();
        $now = current_time('mysql',true);
        $data = [
            'enabled'=>$enabled, 'recipient'=>$enabled?$phone:'',
            'consent_note'=>$enabled?$note:'',
            'consent_at'=>$enabled?$now:null,
            'consent_by'=>get_current_user_id(), 'updated_at'=>$now,
        ];
        $row = self::consent($case_id);
        $ok = $row ? $wpdb->update($t,$data,['case_id'=>$case_id]) : $wpdb->insert($t,array_merge(['case_id'=>$case_id],$data));
        if ($ok===false) wp_die('Gagal menyimpan izin.','',['response'=>500]);
        wp_safe_redirect(self::mobile_url($case_id, $enabled ? 'Izin pelanggan disimpan.' : 'Izin pelanggan dinonaktifkan.'));
        exit;
    }
    public static function manual_action() {
        if (!self::allowed()) wp_die('Akses ditolak.','',['response'=>403]);
        if (get_option(self::SCHEMA_OPTION)!==self::SCHEMA_VERSION) wp_die('Database log WA belum siap.');
        $id=absint($_POST['case_id']??0);
        check_admin_referer('egms_wa_manual_action_'.$id);
        $case=self::case_data($id);
        if (!$case) wp_die('PKB tidak ditemukan.','',['response'=>404]);
        $phone=self::normalize_phone($case->whatsapp);
        $op=sanitize_key(wp_unslash($_POST['operation']??''));
        if ($op==='prepare') {
            if (!$phone || !self::status_label($case->status)) wp_die('Nomor customer/status PKB belum valid.','',['response'=>400]);
            if (!self::create_draft($id,$case->status,$case->status)) wp_die('Gagal menyiapkan draf.','',['response'=>500]);
            wp_safe_redirect(self::mobile_url($id,'Draf pesan siap ditinjau oleh Admin.'));
            exit;
        }
        if ($op==='record_sent') {
            if (self::message_kind($case->status)==='registration' && (!class_exists('EGMS_Customer_Tracking') || !EGMS_Customer_Tracking::shareable_link($id))) wp_die('Aktifkan link tracking sebelum mengirim konfirmasi penerimaan.','',['response'=>400]);
            if (self::message_kind($case->status)==='completion' && (!class_exists('EGMS_QR') || !EGMS_QR::shareable_link($id))) wp_die('Link QR dokumentasi belum tersedia.','',['response'=>400]);
            if (self::message_kind($case->status)==='completion' && empty($_POST['photos_reviewed'])) wp_die('Periksa foto dan informasi garansi sebelum mencatat pengiriman.','',['response'=>400]);
            if (!$phone || !self::has_consent($id,$phone)) wp_die('Izin customer belum valid.','',['response'=>403]);
            $outbox_id=absint($_POST['outbox_id']??0);
            $message=sanitize_textarea_field(wp_unslash($_POST['manual_text']??''));
            if (!$outbox_id || trim($message)==='' || strlen($message)>1000) wp_die('Teks pesan tidak valid (maks. 1000 karakter).','',['response'=>400]);
            global $wpdb;
            $t=self::queue_table();
            $row=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$t} WHERE id=%d AND case_id=%d",$outbox_id,$id));
            if (!$row || $row->state!=='prepared' || !hash_equals((string)$row->recipient,$phone) || (string)$row->new_status!==(string)$case->status || (string)$row->message_kind!==self::message_kind($case->status)) {
                wp_die('Draf sudah berubah/terpakai atau nomor/status PKB tidak sesuai. Muat ulang halaman.','',['response'=>409]);
            }
            $now=current_time('mysql',true);
            $changed=$wpdb->query($wpdb->prepare(
                "UPDATE {$t} SET state='manual_recorded',manual_text=%s,manual_by=%d,manual_at=%s,updated_at=%s WHERE id=%d AND case_id=%d AND state='prepared'",
                $message,get_current_user_id(),$now,$now,$outbox_id,$id
            ));
            if ($changed!==1) wp_die('Gagal mencatat pengiriman manual. Muat ulang PKB.','',['response'=>409]);
            wp_safe_redirect(self::mobile_url($id,'Pengiriman manual dicatat oleh Admin (tidak diverifikasi WhatsApp).'));
            exit;
        }
        wp_die('Perintah tidak dikenal.','',['response'=>400]);
    }
    public static function menu() {
        if (!self::owner()) return;
        add_submenu_page('egms-dashboard','WhatsApp Semi-Otomatis','WhatsApp Manual','egms_owner_access','egms-wa-settings',[__CLASS__,'settings_page']);
    }
    public static function settings_page() {
        if (!self::owner()) wp_die('Akses khusus Owner.');
        global $wpdb;
        $stats=[];
        if (get_option(self::SCHEMA_OPTION)===self::SCHEMA_VERSION) {
            $t=self::queue_table();
            $stats=(array)$wpdb->get_results("SELECT state,COUNT(*) total FROM {$t} GROUP BY state",ARRAY_A);
        }
        ?>
        <div class="wrap"><h1>EGMS — WhatsApp Semi-Otomatis</h1>
            <div class="notice notice-info inline"><p><strong>Pengiriman otomatis LIVE dinonaktifkan secara permanen pada rilis ini.</strong> Perubahan status PKB hanya menyiapkan draf. Owner/Admin membuka WA, memeriksa penerima, dan mengirim sendiri.</p></div>
            <p>Tidak memerlukan WhatsApp Cloud API, token Meta, template API, maupun WP-Cron untuk pengiriman. Nomor WA dan izin customer tetap harus benar.</p>
            <p>Buka <a href="<?php echo esc_url(home_url('/egms-mobile/')); ?>">EGMS Mobile</a> → detail PKB → <strong>WhatsApp Semi-Otomatis</strong> untuk meninjau draf.</p>
            <h2>Ringkasan Catatan</h2>
            <?php if (!$stats): ?><p>Belum ada catatan, atau tabel log belum siap.</p><?php else: ?>
            <ul><?php foreach ($stats as $s): ?><li><?php echo esc_html(self::state_label($s['state'])); ?>: <strong><?php echo (int)$s['total']; ?></strong></li><?php endforeach; ?></ul>
            <?php endif; ?>
            <p><small>"Dicatat admin" bukan bukti delivered/read. Riwayat lama versi otomatis tetap disimpan agar audit tidak hilang.</small></p>
        </div>
        <?php
    }
    /** Defensive legacy endpoint: an old cached settings form cannot re-enable LIVE. */
    public static function save_settings() {
        if (!self::owner()) wp_die('Akses khusus Owner.','',['response'=>403]);
        check_admin_referer('egms_wa_global_settings');
        self::disable_automatic_live();
        wp_safe_redirect(admin_url('admin.php?page=egms-wa-settings'));
        exit;
    }
}
