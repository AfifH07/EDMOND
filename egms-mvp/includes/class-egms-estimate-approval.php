<?php
if (!defined('ABSPATH')) exit;

/**
 * EGMS Tahap 2: persetujuan estimasi digital dengan tautan unik per pengajuan.
 * Satu pengajuan menyimpan salinan harga customer (tanpa modal), keputusan,
 * dan jejak waktu. Tidak mengubah nota, stok, maupun status pengerjaan otomatis.
 */
class EGMS_Estimate_Approval {
    const DB_OPTION = 'egms_estimate_approval_schema';
    const DB_VERSION = '1';
    const MAX_ITEMS = 120;

    private static function table() {
        global $wpdb;
        return $wpdb->prefix . 'egms_estimate_approvals';
    }

    public static function init() {
        add_action('admin_post_egms_estimate_send', [__CLASS__, 'send_request']);
        add_action('admin_post_egms_estimate_cancel', [__CLASS__, 'cancel_request']);
        add_action('template_redirect', [__CLASS__, 'public_page'], -9);
        // Dedicated non-cacheable form endpoint; customer does not need a WP login.
        add_action('admin_post_nopriv_egms_estimate_respond', [__CLASS__, 'receive_decision']);
        add_action('admin_post_egms_estimate_respond', [__CLASS__, 'receive_decision']);
        add_action('wp_ajax_egms_estimate_live', [__CLASS__, 'ajax_live']);
    }

    public static function activate() {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $table = self::table();
        $charset = $wpdb->get_charset_collate();
        dbDelta("CREATE TABLE {$table} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            case_id BIGINT UNSIGNED NOT NULL,
            secret VARCHAR(64) NOT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'pending',
            snapshot_hash CHAR(64) NOT NULL,
            snapshot_json LONGTEXT NOT NULL,
            total DECIMAL(18,2) NOT NULL DEFAULT 0,
            expires_at DATETIME NOT NULL,
            created_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL,
            responded_at DATETIME NULL,
            respondent VARCHAR(120) NULL,
            response_note TEXT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY  (id),
            KEY case_id (case_id),
            KEY status (status),
            KEY expires_at (expires_at)
        ) {$charset};");
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) !== $table) {
            update_option('egms_estimate_approval_schema_error', 'Tabel persetujuan estimasi belum dapat dibuat.');
            return false;
        }
        update_option(self::DB_OPTION, self::DB_VERSION, false);
        delete_option('egms_estimate_approval_schema_error');
        return true;
    }

    public static function maybe_install() {
        if (get_option(self::DB_OPTION) === self::DB_VERSION) return;
        if (get_transient('egms_estimate_approval_install_lock')) return;
        set_transient('egms_estimate_approval_install_lock', 1, 10 * MINUTE_IN_SECONDS);
        self::activate();
    }

    private static function allowed() {
        return is_user_logged_in() && current_user_can('egms_admin_access');
    }

    private static function latest($case_id) {
        global $wpdb;
        return $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . self::table() . ' WHERE case_id=%d ORDER BY id DESC LIMIT 1', absint($case_id)));
    }

    /** Riwayat per PKB: tampilkan juga pengajuan lama yang sudah dibatalkan/diganti. */
    private static function history($case_id, $limit = 5) {
        global $wpdb;
        $limit = max(1, min(10, (int) $limit));
        $rows = $wpdb->get_results($wpdb->prepare(
            'SELECT id, status, created_at, responded_at, respondent FROM ' . self::table()
            . ' WHERE case_id=%d ORDER BY id DESC LIMIT %d', absint($case_id), $limit
        ));
        $labels = [
            'pending' => 'Menunggu jawaban', 'approved' => 'Disetujui',
            'rejected' => 'Ditolak', 'cancelled' => 'Dibatalkan/diganti',
        ];
        $out = [];
        foreach ((array)$rows as $row) {
            $out[] = [
                'id' => (int)$row->id,
                'status' => (string)$row->status,
                'label' => $labels[$row->status] ?? 'Tidak diketahui',
                'date' => self::date_label($row->responded_at ?: $row->created_at),
                'respondent' => (string)($row->respondent ?: ''),
            ];
        }
        return $out;
    }

    /** Only staff can inspect received decisions. Keeps customer links out of in-app alerts. */
    private static function recent_decisions() {
        if (!self::allowed() || get_option(self::DB_OPTION) !== self::DB_VERSION) return [];
        global $wpdb;
        $table = self::table();
        $cases = $wpdb->prefix . 'egms_cases';
        $since = gmdate('Y-m-d H:i:s', time() - 14 * DAY_IN_SECONDS);
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT a.id, a.case_id, a.status, a.respondent, a.responded_at, c.case_code
               FROM {$table} a INNER JOIN {$cases} c ON c.id=a.case_id
              WHERE a.responded_at >= %s AND
                ((a.status='approved' AND c.approval_status='disetujui') OR
                 (a.status='rejected' AND c.approval_status='ditolak'))
              ORDER BY a.responded_at DESC, a.id DESC LIMIT 6", $since
        ));
        $out = [];
        foreach ((array) $rows as $row) {
            $out[] = [
                'id' => (int) $row->id,
                'case_id' => (int) $row->case_id,
                'case_code' => (string) $row->case_code,
                'status' => (string) $row->status,
                'status_label' => $row->status === 'approved' ? 'Disetujui' : 'Ditolak',
                'respondent' => (string) $row->respondent,
                'date' => self::date_label($row->responded_at),
                'url' => self::case_url($row->case_id),
            ];
        }
        return $out;
    }

    public static function staff_notifications($case_id = 0) {
        if (!self::allowed()) return;
        $items = self::recent_decisions();
        $count = count($items);
        ?>
        <section class="egms-approval-alert" data-egms-approval-alert
            data-egms-approval-case="<?php echo (int) $case_id; ?>"
            data-egms-approval-ajax="<?php echo esc_url(admin_url('admin-ajax.php')); ?>"
            data-egms-approval-nonce="<?php echo esc_attr(wp_create_nonce('egms_estimate_live')); ?>"
            <?php if (!$count) echo 'hidden'; ?> >
            <details><summary>🔔 <strong data-egms-alert-heading><?php echo (int)$count; ?> keputusan estimasi terbaru</strong>
                <span> · Lihat PKB</span></summary>
            <div data-egms-approval-items class="egms-approval-alert-list">
                <?php foreach ($items as $row): ?>
                <a href="<?php echo esc_url($row['url']); ?>" data-egms-approval-id="<?php echo (int)$row['id']; ?>">
                    <b><?php echo esc_html($row['case_code']); ?> — <?php echo esc_html($row['status_label']); ?></b>
                    <small><?php echo esc_html($row['respondent'] . ' · ' . $row['date']); ?></small>
                </a>
                <?php endforeach; ?>
            </div></details>
        </section>
        <?php
    }

    /** Used on an already-open EGMS tab so staff do not need to reload to see approval changes. */
    public static function ajax_live() {
        if (!self::allowed()) wp_send_json_error(['message' => 'Akses ditolak.'], 403);
        check_ajax_referer('egms_estimate_live', 'nonce');
        $case_id = absint($_POST['case_id'] ?? 0);
        $case_state = null;
        if ($case_id) {
            global $wpdb;
            $table = $wpdb->prefix . 'egms_cases';
            $case = $wpdb->get_row($wpdb->prepare(
                "SELECT id, approval_status, approval_note, approval_at FROM {$table} WHERE id=%d", $case_id
            ));
            if ($case) {
                $latest = self::latest($case_id);
                $request_labels = ['pending' => 'Menunggu jawaban', 'approved' => 'Disetujui',
                    'rejected' => 'Ditolak', 'cancelled' => 'Dibatalkan/diganti'];
                $case_state = [
                    'id' => (int)$case->id,
                    'status' => (string)$case->approval_status,
                    'label' => self::approval_label($case->approval_status),
                    'date' => $case->approval_at ? (string)$case->approval_at : '',
                    'request_id' => $latest ? (int)$latest->id : 0,
                    'request_status' => $latest ? (string)$latest->status : '',
                    'request_label' => $latest ? ($request_labels[$latest->status] ?? 'Tidak diketahui') : 'Belum ada pengajuan',
                    'respondent' => $latest ? (string)($latest->respondent ?: '') : '',
                    'responded_at' => $latest && $latest->responded_at ? self::date_label($latest->responded_at) : '',
                    'history' => self::history($case_id),
                ];
            }
        }
        wp_send_json_success(['recent' => self::recent_decisions(), 'case' => $case_state]);
    }

    public static function approval_label($status) {
        $labels = ['belum_diajukan' => 'Belum diajukan', 'menunggu' => 'Menunggu jawaban',
            'disetujui' => 'Disetujui customer', 'ditolak' => 'Ditolak customer'];
        return $labels[(string) $status] ?? 'Belum diajukan';
    }

    private static function public_token($row) {
        return hash_hmac('sha256', (int) $row->id . ':' . (string) $row->secret, wp_salt('auth'));
    }

    private static function public_url($row) {
        // Satu parameter agar tautan tidak terpotong pada beberapa alur share WhatsApp.
        // Tautan lama (?egms_estimate=ID&token=TOKEN) tetap diterima public_page().
        return add_query_arg('egms_approval', (int) $row->id . '.' . self::public_token($row), home_url('/'));
    }

    private static function expired($row) {
        $timestamp = strtotime((string) $row->expires_at . ' UTC');
        return !$timestamp || $timestamp <= time();
    }

    private static function money($number) {
        return 'Rp' . number_format((float) $number, 0, ',', '.');
    }

    private static function date_label($utc) {
        $timestamp = strtotime((string) $utc . ' UTC');
        return $timestamp ? wp_date('d M Y H:i', $timestamp) : '-';
    }

    /** Collect only the estimate lines the customer is allowed to see. */
    private static function snapshot($case_id) {
        global $wpdb;
        // Satu sumber penawaran: item jasa/lainnya, sparepart luar stok,
        // dan pergerakan stok yang benar-benar dipakai. Jangan mengambil
        // egms_case_items.item_type='sparepart' karena itu cerminan movement.
        $items = $wpdb->prefix . 'egms_case_items';
        $movements = $wpdb->prefix . 'egms_stock_movements';
        $parts = $wpdb->prefix . 'egms_parts';
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT CONCAT('i-',id) AS source_key,id,item_type,description,qty,unit_price
             FROM {$items}
             WHERE case_id=%d AND item_type IN ('estimate_service','estimate_part','estimate_other','external_part')
             UNION ALL
             SELECT CONCAT('m-',m.id) AS source_key,m.id,'stock_part' AS item_type,
                    CONCAT(COALESCE(p.part_code,''), ' - ',COALESCE(p.name,'Sparepart')) AS description,
                    m.qty,m.unit_price
             FROM {$movements} m LEFT JOIN {$parts} p ON p.id=m.part_id
             WHERE m.case_id=%d AND m.movement_type='out'
             ORDER BY source_key ASC LIMIT %d",
            absint($case_id), absint($case_id), self::MAX_ITEMS + 1
        ));
        if (!$rows || count($rows) > self::MAX_ITEMS) return null;
        $lines = [];
        $total = 0;
        foreach ($rows as $item) {
            $qty = (float) $item->qty;
            $price = (float) $item->unit_price;
            if (!is_finite($qty) || !is_finite($price) || $qty <= 0 || $price < 0 || $price > 999999999999) return null;
            $subtotal = round($qty * $price, 2);
            $lines[] = [
                'id' => (string) $item->source_key,
                'type' => (string) $item->item_type,
                'description' => (string) $item->description,
                'qty' => number_format($qty, 2, '.', ''),
                'price' => number_format($price, 2, '.', ''),
                'subtotal' => number_format($subtotal, 2, '.', ''),
            ];
            $total += $subtotal;
        }
        return ['items' => $lines, 'total' => round($total, 2), 'hash' => hash('sha256', wp_json_encode($lines))];
    }

    private static function log_case($case_id, $description, $actor) {
        global $wpdb;
        $wpdb->insert($wpdb->prefix . 'egms_case_logs', [
            'case_id' => absint($case_id), 'status' => 'approval',
            'note' => sanitize_text_field($description), 'actor' => sanitize_text_field($actor),
            'created_at' => current_time('mysql'),
        ]);
    }

    private static function case_url($case_id) {
        return add_query_arg('case_id', absint($case_id), home_url('/egms-mobile/')) . '#egms-estimate-approval';
    }

    private static function return_to_case($case_id, $message) {
        wp_safe_redirect(add_query_arg('egms_msg', $message, self::case_url($case_id)));
        exit;
    }

    public static function mobile_case_panel($case_id) {
        if (!self::allowed()) return;
        $case_id = absint($case_id);
        $current = self::snapshot($case_id);
        $row = self::latest($case_id);
        $is_current = $row && $current && hash_equals((string) $row->snapshot_hash, $current['hash']);
        $url = $row && $row->status === 'pending' && !self::expired($row) && $is_current ? self::public_url($row) : '';
        $status_labels = ['pending' => 'Menunggu jawaban', 'approved' => 'Disetujui', 'rejected' => 'Ditolak', 'cancelled' => 'Dibatalkan / diganti'];
        global $wpdb;
        $customer_phone = (string) $wpdb->get_var($wpdb->prepare(
            'SELECT cu.whatsapp FROM ' . $wpdb->prefix . 'egms_cases c JOIN ' . $wpdb->prefix . 'egms_customers cu ON c.customer_id=cu.id WHERE c.id=%d',
            $case_id
        ));
        $digits = preg_replace('/\D+/', '', $customer_phone);
        if (strpos($digits, '0') === 0) $digits = '62' . substr($digits, 1);
        elseif (strpos($digits, '8') === 0) $digits = '62' . $digits;
        if (!preg_match('/^628\d{7,12}$/', $digits)) $digits = '';
        // Satu sumber URL: tautan di tombol Lihat Customer, Salin Link, dan
        // pesan WhatsApp harus berasal dari $url yang sama, tanpa serialisasi ulang di PHP.
        // Pesan WA dirakit pada saat tombol ditekan menggunakan URL tersebut.
        ?>
        <section class="egmsm-card egms-estimate-approval" id="egms-estimate-approval" data-egms-approval-panel
            data-egms-approval-request-id="<?php echo $row ? (int)$row->id : 0; ?>">
          <div class="egmsm-info-head"><div><h2>✅ Persetujuan Estimasi Digital</h2><p>Permintaan persetujuan biaya melalui tautan khusus. Pengiriman WhatsApp masih manual.</p></div></div>
          <?php if ($current): ?>
            <p><strong>Total estimasi saat ini:</strong> <?php echo esc_html(self::money($current['total'])); ?> · <?php echo count($current['items']); ?> item.</p>
          <?php else: ?>
            <p>Isi dahulu <strong>Biaya Pekerjaan</strong> (jasa atau sparepart) sebelum mengirim permintaan.</p>
          <?php endif; ?>
          <?php if ($row): ?>
            <p><strong>Pengajuan terakhir #<?php echo (int)$row->id; ?>:</strong>
              <strong data-egms-request-status><?php echo esc_html($status_labels[$row->status] ?? $row->status); ?><?php echo self::expired($row) && $row->status === 'pending' ? ' (kedaluwarsa)' : ''; ?></strong>.
              Dikirim <?php echo esc_html(self::date_label($row->created_at)); ?>,
              berlaku sampai <?php echo esc_html(self::date_label($row->expires_at)); ?>.</p>
            <p data-egms-request-answer <?php if (!$row->responded_at) echo 'hidden'; ?>>
              <strong>Jawaban:</strong> <span data-egms-request-answer-text><?php
                echo esc_html($row->responded_at ? ($row->respondent ?: '-') . ' · ' . self::date_label($row->responded_at) : '');
              ?></span></p>
            <?php if ($row->response_note): ?><p><strong>Catatan:</strong> <?php echo esc_html($row->response_note); ?></p><?php endif; ?>
            <?php if (!$is_current): ?><p style="color:#b45309"><strong>Estimasi sudah berubah.</strong> Ajukan ulang untuk mendapatkan persetujuan atas biaya yang baru.</p><?php endif; ?>
          <?php endif; ?>
          <div class="egms-estimate-refresh-row">
            <button type="button" class="egmsm-secondary" data-egms-approval-refresh>🔄 Periksa Status Sekarang</button>
            <small data-egms-approval-refresh-feedback role="status" aria-live="polite"></small>
          </div>
          <details class="egms-estimate-history"><summary>Riwayat pengajuan untuk PKB ini</summary>
            <ul data-egms-approval-history>
            <?php foreach (self::history($case_id) as $request): ?>
              <li><b>#<?php echo (int)$request['id']; ?> — <?php echo esc_html($request['label']); ?></b>
                <small><?php echo esc_html($request['date'] . ($request['respondent'] ? ' · ' . $request['respondent'] : '')); ?></small></li>
            <?php endforeach; ?>
            </ul>
            <p class="egms-estimate-caution">Jika #1 sudah disetujui tetapi #2 menunggu jawaban, berarti telah dibuat permintaan baru. Link #1 tidak menyetujui #2.</p>
          </details>
          <?php if ($url): ?>
            <label>Link persetujuan<input type="url" id="egms-estimate-url" readonly value="<?php echo esc_attr($url); ?>" style="width:100%;font-size:14px"></label>
            <div class="egms-tracking-actions">
              <button type="button" class="egmsm-primary" data-egms-approval-wa data-egms-approval-phone="<?php echo esc_attr($digits); ?>" data-egms-approval-url="<?php echo esc_attr($url); ?>">💬 Buka WhatsApp — Cek & Kirim</button>
              <a class="egmsm-secondary" href="<?php echo esc_url($url); ?>" target="_blank" rel="noopener noreferrer">👁 Lihat Halaman Customer</a>
              <button class="egmsm-secondary" type="button" data-egms-copy-tracking="egms-estimate-url">📋 Salin Link</button>
              <button class="egmsm-secondary" type="button" data-egms-copy-approval-message data-egms-approval-url="<?php echo esc_attr($url); ?>">📋 Salin Pesan WA</button>
              <button class="egmsm-secondary" type="button" data-egms-check-approval-link data-egms-approval-url="<?php echo esc_attr($url); ?>">🔎 Uji Link yang Akan Dikirim</button>
            </div>
            <p class="egms-estimate-caution"><?php echo $digits
                ? 'Nomor tujuan: ' . esc_html($digits) . '. Pastikan penerima benar sebelum mengirim.'
                : 'Nomor WhatsApp customer belum valid. Pilih penerima secara manual setelah WhatsApp terbuka.'; ?> Jika WhatsApp tidak terbuka, gunakan Salin Pesan WA dan tempel pada chat WhatsApp Business.</p>
          <?php endif; ?>
          <?php if ($current): ?>
            <?php if ($row && $row->status === 'pending' && !self::expired($row) && $is_current): ?>
              <p class="egms-estimate-caution" data-egms-pending-warning>Pengajuan #<?php echo (int)$row->id; ?> masih aktif. <strong>Jangan membuat pengajuan baru</strong> hanya untuk memeriksa hasil ACC: tindakan itu membatalkan link lama.</p>
            <?php endif; ?>
            <details class="egms-estimate-new-request"><summary><?php echo $row ? '⚙️ Perlu buat pengajuan baru?' : '✉ Buat Link Persetujuan'; ?></summary>
              <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>"
                onsubmit="return confirm('Pastikan pengajuan baru memang diperlukan. Link pengajuan sebelumnya yang masih aktif akan dibatalkan. Lanjutkan?');">
                <input type="hidden" name="action" value="egms_estimate_send"><input type="hidden" name="case_id" value="<?php echo esc_attr($case_id); ?>">
                <?php wp_nonce_field('egms_estimate_send_' . $case_id); ?>
                <label>Masa berlaku persetujuan
                  <select name="valid_days"><option value="3">3 hari</option><option value="7" selected>7 hari</option><option value="14">14 hari</option></select></label>
                <?php if ($row && $row->status === 'pending' && !self::expired($row) && $is_current): ?>
                  <label class="egms-estimate-reissue-check"><input type="checkbox" name="replace_pending" value="1" required>
                    Saya memahami bahwa pengajuan #<?php echo (int)$row->id; ?> akan dibatalkan dan link sebelumnya tidak bisa digunakan lagi.</label>
                <?php endif; ?>
                <button type="submit" class="egmsm-primary">✉ <?php echo $row ? 'Buat Pengajuan Baru' : 'Buat Link Persetujuan'; ?></button>
              </form>
            </details>
          <?php endif; ?>
          <?php if ($row && $row->status === 'pending'): ?>
            <form data-egms-cancel-pending method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" onsubmit="return confirm('Batalkan permintaan persetujuan yang masih aktif?');">
              <input type="hidden" name="action" value="egms_estimate_cancel"><input type="hidden" name="case_id" value="<?php echo esc_attr($case_id); ?>">
              <?php wp_nonce_field('egms_estimate_cancel_' . $case_id); ?>
              <button class="egmsm-secondary" type="submit">🚫 Batalkan Permintaan</button>
            </form>
          <?php endif; ?>
          <small>Persetujuan digital merupakan bukti keputusan melalui tautan, bukan verifikasi identitas formal. Pastikan admin mengirimkannya kepada pihak yang berwenang. Tidak ada perubahan stok, nota, atau status repair otomatis.</small>
        </section>
        <?php
    }

    public static function send_request() {
        if (!self::allowed()) wp_die('Akses Owner/Admin diperlukan.', '', ['response' => 403]);
        $case_id = absint($_POST['case_id'] ?? 0);
        check_admin_referer('egms_estimate_send_' . $case_id);
        $valid_days = absint($_POST['valid_days'] ?? 7);
        if (!in_array($valid_days, [3, 7, 14], true)) wp_die('Masa berlaku tidak valid.', '', ['response' => 400]);
        if (get_option(self::DB_OPTION) !== self::DB_VERSION && !self::activate()) wp_die('Database persetujuan belum siap.');
        global $wpdb;
        $cases = $wpdb->prefix . 'egms_cases';
        $wpdb->query('START TRANSACTION');
        $case = $wpdb->get_row($wpdb->prepare("SELECT id,case_code,status FROM {$cases} WHERE id=%d FOR UPDATE", $case_id));
        if (!$case || in_array($case->status, ['selesai', 'diserahkan', 'tidak_dapat_direpair'], true)) {
            $wpdb->query('ROLLBACK'); wp_die('PKB tidak ditemukan atau sudah ditutup.', '', ['response' => 400]);
        }
        $snapshot = self::snapshot($case_id);
        if (!$snapshot) { $wpdb->query('ROLLBACK'); wp_die('Estimasi belum terisi, tidak valid, atau terlalu banyak item.', '', ['response' => 400]); }
        $existing = self::latest($case_id);
        if ($existing && $existing->status === 'pending' && !self::expired($existing)
            && hash_equals((string)$existing->snapshot_hash, (string)$snapshot['hash'])
            && empty($_POST['replace_pending'])) {
            $wpdb->query('ROLLBACK');
            wp_die('Pengajuan #' . (int)$existing->id . ' masih aktif. Buka detail PKB dan gunakan link yang sudah ada. Untuk menggantinya, beri persetujuan pembatalan pada formulir pengajuan baru.', '', ['response' => 409]);
        }
        try { $secret = bin2hex(random_bytes(32)); }
        catch (Throwable $error) { $wpdb->query('ROLLBACK'); wp_die('Tidak bisa membuat token yang aman.'); }
        $now = current_time('mysql', true);
        $table = self::table();
        $cancelled = $wpdb->query($wpdb->prepare("UPDATE {$table} SET status='cancelled',updated_at=%s WHERE case_id=%d AND status='pending'", $now, $case_id));
        $insert = $cancelled !== false && $wpdb->insert($table, [
            'case_id' => $case_id, 'secret' => $secret, 'status' => 'pending',
            'snapshot_hash' => $snapshot['hash'], 'snapshot_json' => wp_json_encode($snapshot['items']),
            'total' => $snapshot['total'], 'expires_at' => gmdate('Y-m-d H:i:s', time() + $valid_days * DAY_IN_SECONDS),
            'created_at' => $now, 'created_by' => get_current_user_id(), 'updated_at' => $now,
        ]);
        if (!$insert) { $wpdb->query('ROLLBACK'); wp_die('Tidak dapat menyimpan permintaan estimasi.'); }
        $request_id = (int) $wpdb->insert_id;
        $updated = $wpdb->update($cases, [
            'approval_status' => 'menunggu', 'approval_note' => 'Menunggu keputusan estimasi digital #' . $request_id,
            'approval_at' => null, 'updated_at' => current_time('mysql'),
        ], ['id' => $case_id]);
        if ($updated === false) { $wpdb->query('ROLLBACK'); wp_die('Gagal memperbarui status PKB.'); }
        $wpdb->query('COMMIT');
        self::log_case($case_id, 'Estimasi digital #' . $request_id . ' dikirim: ' . self::money($snapshot['total']) . '.', wp_get_current_user()->display_name);
        self::return_to_case($case_id, 'Link estimasi dibuat. Periksa penerima sebelum kirim WhatsApp.');
    }

    public static function cancel_request() {
        if (!self::allowed()) wp_die('Akses Owner/Admin diperlukan.', '', ['response' => 403]);
        $case_id = absint($_POST['case_id'] ?? 0);
        check_admin_referer('egms_estimate_cancel_' . $case_id);
        global $wpdb;
        $cases = $wpdb->prefix . 'egms_cases';
        $table = self::table();
        $wpdb->query('START TRANSACTION');
        $case = $wpdb->get_row($wpdb->prepare("SELECT id FROM {$cases} WHERE id=%d FOR UPDATE", $case_id));
        if (!$case) { $wpdb->query('ROLLBACK'); wp_die('PKB tidak ditemukan.', '', ['response' => 404]); }
        $row = self::latest($case_id);
        if (!$row || $row->status !== 'pending') { $wpdb->query('ROLLBACK'); self::return_to_case($case_id, 'Tidak ada permintaan aktif.'); }
        $ok = $wpdb->update($table, ['status' => 'cancelled', 'updated_at' => current_time('mysql', true)], ['id' => (int) $row->id, 'status' => 'pending']);
        $updated = $wpdb->update($cases, ['approval_status' => 'belum_diajukan', 'approval_note' => 'Permintaan estimasi digital dibatalkan.', 'approval_at' => null], ['id' => $case_id]);
        if (!$ok || $updated === false) { $wpdb->query('ROLLBACK'); wp_die('Gagal membatalkan permintaan.'); }
        $wpdb->query('COMMIT');
        self::log_case($case_id, 'Permintaan persetujuan estimasi #' . $row->id . ' dibatalkan.', wp_get_current_user()->display_name);
        self::return_to_case($case_id, 'Permintaan berhasil dibatalkan.');
    }

    /** An explicit manual decision supersedes any pending public link. */
    public static function manual_override($case_id) {
        $case_id = absint($case_id);
        if (!$case_id || get_option(self::DB_OPTION) !== self::DB_VERSION) return;
        $row = self::latest($case_id);
        if (!$row || $row->status !== 'pending') return;
        global $wpdb;
        $ok = $wpdb->update(self::table(), ['status' => 'cancelled',
            'updated_at' => current_time('mysql', true)], ['id' => (int) $row->id, 'status' => 'pending']);
        if ($ok) self::log_case($case_id, 'Permintaan digital #' . $row->id . ' dibatalkan karena status approval diubah secara manual.', 'Sistem EGMS');
    }

    /** Called after estimate line items were edited through the EGMS forms. */
    public static function estimate_changed($case_id) {
        $case_id = absint($case_id);
        if (!$case_id || get_option(self::DB_OPTION) !== self::DB_VERSION) return;
        global $wpdb;
        $row = self::latest($case_id);
        if (!$row || $row->status === 'cancelled') return;
        $fresh = self::snapshot($case_id);
        if ($fresh && hash_equals((string) $row->snapshot_hash, (string) $fresh['hash'])) return;
        $cases = $wpdb->prefix . 'egms_cases';
        $table = self::table();
        $wpdb->query($wpdb->prepare("UPDATE {$table} SET status='cancelled',updated_at=%s WHERE case_id=%d AND status='pending'", current_time('mysql', true), $case_id));
        $wpdb->update($cases, [
            'approval_status' => 'belum_diajukan', 'approval_at' => null,
            'approval_note' => 'Estimasi diubah. Persetujuan ulang diperlukan.', 'updated_at' => current_time('mysql'),
        ], ['id' => $case_id]);
        self::log_case($case_id, 'Item estimasi diubah: persetujuan digital sebelumnya tidak berlaku untuk harga baru.', 'Sistem EGMS');
    }

    private static function secure_headers() {
        nocache_headers();
        header('Content-Type: text/html; charset=' . get_bloginfo('charset'), true);
        header('X-Robots-Tag: noindex, nofollow, noarchive', true);
        header('Referrer-Policy: no-referrer', true);
        header('Cache-Control: private, no-store, max-age=0', true);
        // The public home URL and admin-post URL can have different hosts in
        // WordPress installs (e.g. www vs non-www). Permit only that admin origin.
        $admin_parts = wp_parse_url(admin_url('admin-post.php'));
        $admin_origin = '';
        if (is_array($admin_parts) && !empty($admin_parts['scheme']) && !empty($admin_parts['host'])
            && in_array(strtolower((string)$admin_parts['scheme']), ['http', 'https'], true)) {
            $admin_origin = ' ' . strtolower($admin_parts['scheme']) . '://' . strtolower($admin_parts['host']);
            if (!empty($admin_parts['port'])) $admin_origin .= ':' . (int)$admin_parts['port'];
        }
        header("Content-Security-Policy: default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; base-uri 'none'; form-action 'self'" . $admin_origin . "; frame-ancestors 'none'", true);
        header('X-Content-Type-Options: nosniff', true);
    }

    private static function not_available($message = 'Permintaan tidak tersedia, sudah dibatalkan, atau tautan tidak berlaku.') {
        status_header(404);
        self::render_begin('Estimasi tidak tersedia');
        echo '<section class="card"><h1>Estimasi tidak tersedia</h1><p>' . esc_html($message) . '</p><p>Hubungi admin Edmond Auto Garage untuk meminta link baru.</p></section>';
        self::render_end();
    }

    private static function render_begin($title) {
        echo '<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="theme-color" content="#0c1b36"><title>' . esc_html($title) . ' · Edmond Auto Garage</title><style>
            *{box-sizing:border-box}body{margin:0;font-family:system-ui,-apple-system,Segoe UI,Arial,sans-serif;background:#eff3f9;color:#17253d}header{padding:22px 16px;color:#fff;background:linear-gradient(125deg,#0d234a,#1763d0)}.wrap,main{max-width:600px;margin:auto}header h1{font-size:25px;margin:10px 0 3px}header small{color:#c3ddff}main{padding:18px 13px 36px}.card{padding:18px;border-radius:18px;background:#fff;box-shadow:0 7px 26px #17253d10;margin:0 0 14px}.card h1,.card h2{margin:0 0 10px}.kicker{color:#60738a;font-size:13px;font-weight:700}.total{font-size:26px;font-weight:850;color:#0a56b5}.line{display:flex;justify-content:space-between;gap:14px;padding:12px 0;border-bottom:1px solid #e4e9f0}.line>div{min-width:0}.line p{margin:5px 0;color:#64748b;font-size:13px}.line strong{text-align:right;white-space:nowrap}.badge{background:#dbeafe;color:#1746a2;display:inline-block;padding:7px 11px;border-radius:99px;font-weight:750}.muted{color:#64748b;font-size:13px;line-height:1.6}label{display:block;font-size:14px;font-weight:700;margin:13px 0}input[type=text],textarea{display:block;width:100%;padding:12px;font:inherit;font-size:16px;border:1px solid #a8b8cc;border-radius:10px;margin-top:6px}button{border:0;min-height:48px;cursor:pointer;border-radius:12px;padding:12px 16px;font-weight:800;font-size:16px}button.yes{background:#1665cf;color:white}button.no{background:#fff;color:#aa2525;border:2px solid #f2b7b7}.buttons{display:grid;gap:12px;grid-template-columns:1fr 1fr;margin-top:14px}.agree{display:flex;gap:9px;align-items:start;font-weight:500;line-height:1.5}.agree input{margin-top:5px}.alert{padding:12px;border-radius:10px;background:#fff7dd;line-height:1.5}.success{background:#dcfce7;padding:14px;border-radius:10px;color:#135c32}footer{text-align:center;font-size:12px;color:#7a889c;padding:0 15px 25px}@media(max-width:380px){.buttons{grid-template-columns:1fr}}a{color:#1557b7}.edmond-public-brand{display:flex;align-items:center;gap:12px}.edmond-public-brand img{width:44px;height:44px;object-fit:contain;flex:none;border-radius:10px}
        </style></head><body><header><div class="wrap"><div class="edmond-public-brand"><img src="' . esc_url(EGMS_URL . 'assets/edmond-logo.png') . '" alt="Logo Edmond Auto Garage" width="44" height="44"><span><b>Edmond Auto Garage</b><br><small>Spesialis ECU &amp; Elektrikal</small></span></div><h1>' . esc_html($title) . '</h1><small>Persetujuan estimasi servis</small></div></header><main class="wrap">';
    }

    private static function render_end() {
        echo '</main><footer>EGMS · Edmond Auto Garage</footer></body></html>';
    }

    private static function expired_receipt($row, $case) {
        self::render_begin('Keputusan sudah tercatat');
        echo '<section class="card"><h1>Keputusan estimasi telah tercatat</h1>';
        echo '<p><strong>PKB:</strong> ' . esc_html($case->case_code) . '</p>';
        echo '<p><strong>Keputusan:</strong> ' . esc_html($row->status === 'approved' ? 'Disetujui' : 'Ditolak') . '</p>';
        echo '<p><strong>Tanggal:</strong> ' . esc_html(self::date_label($row->responded_at)) . '</p>';
        echo '<p class="muted">Masa aktif tautan sudah berakhir. Rincian biaya tidak lagi dapat dibuka melalui tautan ini. Hubungi admin jika perlu salinan estimasi.</p></section>';
        self::render_end();
    }

    private static function page_view($row, $case, $message = '') {
        $lines = json_decode((string) $row->snapshot_json, true);
        if (!is_array($lines) || !$lines) { self::not_available(); return; }
        $status = (string) $row->status;
        self::render_begin('Persetujuan Biaya');
        echo '<section class="card"><div class="kicker">Nomor PKB</div><h2>' . esc_html($case->case_code) . '</h2><span class="badge">'
            . esc_html($status === 'approved' ? 'Disetujui' : ($status === 'rejected' ? 'Ditolak' : 'Menunggu jawaban'))
            . '</span><p class="muted">Masa berlaku sampai ' . esc_html(self::date_label($row->expires_at)) . ' (waktu situs).</p></section>';
        echo '<section class="card"><h2>Rincian estimasi</h2>';
        foreach ($lines as $line) {
            echo '<div class="line"><div><b>' . esc_html($line['description'] ?? '-') . '</b><p>' . esc_html($line['qty'] ?? '1')
                . ' × ' . esc_html(self::money($line['price'] ?? 0)) . '</p></div><strong>'
                . esc_html(self::money($line['subtotal'] ?? 0)) . '</strong></div>';
        }
        echo '<p class="kicker">Total estimasi yang diajukan</p><div class="total">' . esc_html(self::money($row->total)) . '</div></section>';
        if ($message) echo '<section class="card"><p class="success">' . esc_html($message) . '</p></section>';
        if ($status === 'pending') {
            // POST to admin-post.php instead of the public GET URL: caching/security rules
            // on a WordPress homepage can swallow POST or show the old pending page.
            // Use a path-only URL so the browser POSTs back to the host from
            // which this customer page was actually opened. A WordPress site
            // can be configured with an admin host differing from home_url()
            // (including www aliases and reverse-proxy aliases); an absolute
            // admin_url() produced a cross-origin form submission.
            $action_path = wp_parse_url(admin_url('admin-post.php'), PHP_URL_PATH);
            $action = is_string($action_path) && preg_match('~^/[a-zA-Z0-9_./-]+$~D', $action_path)
                && substr($action_path, -15) === '/admin-post.php'
                ? $action_path : '/wp-admin/admin-post.php';
            echo '<section class="card"><h2>Keputusan Customer</h2><p class="muted">Jika biaya berubah, admin akan membuat pengajuan baru. Persetujuan ini tidak otomatis berarti pekerjaan sudah dimulai.</p>';
            echo '<form method="post" action="' . esc_url($action) . '" data-egms-estimate-decision-form>';
            echo '<input type="hidden" name="action" value="egms_estimate_respond">';
            echo '<input type="hidden" name="request_id" value="' . (int)$row->id . '">';
            echo '<input type="hidden" name="token" value="' . esc_attr(self::public_token($row)) . '">';
            echo '<label>Nama pihak yang memberikan keputusan<input name="respondent" type="text" required minlength="2" maxlength="120" autocomplete="name" placeholder="Nama penanggung jawab"></label>';
            echo '<label>Catatan (opsional)<textarea name="response_note" maxlength="500" rows="2" placeholder="Alasan jika menolak atau catatan lain"></textarea></label>';
            echo '<label class="agree"><input type="checkbox" name="acknowledge" value="1" required> Saya berwenang mewakili pelanggan/bengkel dan sudah memeriksa rincian estimasi ini.</label>';
            echo '<div class="buttons"><button type="submit" name="decision" value="approved" class="yes">✓ Setujui</button><button type="submit" name="decision" value="rejected" class="no">✕ Tolak</button></div>';
            echo '</form><p class="muted">Link ini bersifat rahasia. Jangan bagikan kepada pihak yang tidak berwenang.</p></section>';
        } else {
            echo '<section class="card"><p class="success"><strong>Keputusan sudah tercatat: ' . esc_html($status === 'approved' ? 'Disetujui' : 'Ditolak')
                . '.</strong><br>Oleh: ' . esc_html($row->respondent ?: '-') . '<br>Waktu: ' . esc_html(self::date_label($row->responded_at)) . '</p>';
            if ($row->response_note) echo '<p>Catatan: ' . esc_html($row->response_note) . '</p>';
            echo '<p class="muted">Permintaan ini sudah tidak dapat diubah melalui tautan.</p></section>';
        }
        self::render_end();
    }

    /**
     * The URL contains a signed, 64-character per-request authorization token.
     * Host comparison against configured WordPress URLs is not a reliable
     * authentication factor: proxy/CDN/domain aliases may make the Origin
     * differ from home_url(), site_url() and admin_url() even if the form was
     * opened from an authentic customer link. Do NOT reject valid authorized
     * submissions based on that comparison. The form is same-origin (relative
     * action URL); Fetch Metadata blocks a browser request originating from a
     * different site. A request must still pass the signed-token check,
     * snapshot check, expiry check, and transaction-safe one-time update.
     */
    /** Customer decision: same durable handler for old forms and new admin-post. */
    public static function receive_decision($legacy_id = 0) {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            status_header(405);
            self::decision_error('Gunakan tombol Setujui atau Tolak pada halaman estimasi.');
        }
        self::secure_headers();
        // Never trust a URL or case number sent by the customer as authorization.
        $id = absint($legacy_id ?: ($_POST['request_id'] ?? 0));
        $token = sanitize_text_field(wp_unslash($_POST['token'] ?? ''));
        if (!$id || !preg_match('/^[a-f0-9]{64}$/D', $token)) {
            status_header(400);
            self::decision_error('Link persetujuan tidak valid. Minta link terbaru dari admin.');
        }
        if (($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '') === 'cross-site') {
            status_header(403);
            self::decision_error('Permintaan tidak dapat diproses. Buka link dari awal dan coba lagi.');
        }
        // Deliberately do not use HTTP_ORIGIN to authorize the decision. Some
        // WordPress installations rewrite site/admin hosts behind proxies or
        // a CDN; this incorrectly blocked real customers despite valid signed
        // tokens. The origin is not a substitute for the HMAC token below.
        $decision = sanitize_key(wp_unslash($_POST['decision'] ?? ''));
        $respondent = trim(sanitize_text_field(wp_unslash($_POST['respondent'] ?? '')));
        $note = substr(sanitize_textarea_field(wp_unslash($_POST['response_note'] ?? '')), 0, 500);
        if (!in_array($decision, ['approved', 'rejected'], true) || empty($_POST['acknowledge'])
            || strlen($respondent) < 2 || strlen($respondent) > 120) {
            status_header(400);
            self::decision_error('Nama dan persetujuan kewenangan wajib diisi. Kembali ke halaman estimasi dan coba lagi.');
        }
        global $wpdb;
        $table = self::table();
        $cases = $wpdb->prefix . 'egms_cases';
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id=%d", $id));
        if (!$row || !hash_equals(self::public_token($row), $token)) {
            status_header(404);
            self::decision_error('Pengajuan tidak ditemukan atau link salah. Hubungi admin.');
        }
        if ($row->status !== 'pending') {
            // Double taps are safe; no second write. Receipts are read-only.
            if (in_array((string)$row->status, ['approved', 'rejected'], true)) {
                self::redirect_receipt($row);
            }
            status_header(409);
            self::decision_error('Pengajuan sudah dibatalkan atau diganti. Minta link terbaru.');
        }
        if (self::expired($row) || !self::snapshot_matches($row)) {
            status_header(409);
            self::decision_error('Pengajuan kedaluwarsa atau estimasi berubah. Admin perlu membuat pengajuan baru.');
        }
        // Explicit errors avoid returning a misleading success page when DB writes
        // fail because of missing columns, non-transactional tables, or DB outages.
        if ($wpdb->query('START TRANSACTION') === false) {
            self::write_failure($id, 'start_transaction');
            status_header(503); self::decision_error('Server belum dapat menyimpan jawaban. Hubungi admin.');
        }
        $case_locked = $wpdb->get_row($wpdb->prepare("SELECT id FROM {$cases} WHERE id=%d FOR UPDATE", (int)$row->case_id));
        $locked = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id=%d FOR UPDATE", $id));
        if (!$case_locked || !$locked || $locked->status !== 'pending' || self::expired($locked) || !self::snapshot_matches($locked)) {
            $wpdb->query('ROLLBACK');
            status_header(409); self::decision_error('Link sudah diproses atau estimasi berubah. Hubungi admin.');
        }
        $utc = current_time('mysql', true);
        $updated_request = $wpdb->update($table, [
            'status' => $decision, 'responded_at' => $utc, 'respondent' => $respondent,
            'response_note' => $note, 'updated_at' => $utc,
        ], ['id' => $id, 'status' => 'pending']);
        if ($updated_request !== 1) {
            self::write_failure($id, 'request_update');
            $wpdb->query('ROLLBACK');
            status_header(503); self::decision_error('Jawaban gagal disimpan. Hubungi admin dan jangan membuat pengajuan baru dulu.');
        }
        $label = $decision === 'approved' ? 'Disetujui' : 'Ditolak';
        $case_status = $decision === 'approved' ? 'disetujui' : 'ditolak';
        $updated_case = $wpdb->update($cases, [
            'approval_status' => $case_status,
            'approval_note' => 'Estimasi digital #' . $id . ' ' . $label . ' oleh ' . $respondent . ($note ? '. Catatan: ' . $note : ''),
            'approval_at' => current_time('mysql'), 'updated_at' => current_time('mysql'),
        ], ['id' => (int)$row->case_id]);
        if ($updated_case === false) {
            self::write_failure($id, 'case_update');
            $wpdb->query('ROLLBACK');
            status_header(503); self::decision_error('Status PKB belum dapat disimpan. Hubungi admin.');
        }
        if ($wpdb->query('COMMIT') === false) {
            self::write_failure($id, 'commit');
            status_header(503); self::decision_error('Penyimpanan belum dapat dikonfirmasi. Hubungi admin.');
        }
        // Read independently after commit: never show success only because the
        // PHP update returned success. The customer must get a durable receipt.
        $verified_request = $wpdb->get_var($wpdb->prepare("SELECT status FROM {$table} WHERE id=%d", $id));
        $verified_case = $wpdb->get_var($wpdb->prepare("SELECT approval_status FROM {$cases} WHERE id=%d", (int)$row->case_id));
        if ($verified_request !== $decision || $verified_case !== $case_status) {
            self::write_failure($id, 'postcommit_verify');
            status_header(503); self::decision_error('Status belum terkonfirmasi. Hubungi admin dan jangan ACC ulang.');
        }
        self::log_case((int)$row->case_id, 'Estimasi digital #' . $id . ' ' . strtolower($label) . ' oleh ' . $respondent . ', total ' . self::money($row->total), 'Customer via link');
        self::redirect_receipt($row);
    }

    private static function redirect_receipt($row) {
        // 303/GET prevents duplicate submission when customer refreshes/backtracks.
        $url = add_query_arg('egms_result', 'saved', self::public_url($row));
        nocache_headers();
        wp_safe_redirect($url, 303, 'EGMS Estimate Approval');
        exit;
    }

    private static function decision_error($message) {
        self::render_begin('Persetujuan belum tersimpan');
        echo '<section class="card"><h2>Persetujuan belum tersimpan</h2><p>' . esc_html($message) . '</p>';
        echo '<p class="muted">Jika admin perlu bantuan teknis, catat nomor PKB dan waktu kejadian. Jangan langsung membuat pengajuan baru.</p></section>';
        self::render_end();
        exit;
    }

    private static function write_failure($request_id, $step) {
        global $wpdb;
        // No token, customer name or note in logs.
        error_log('[EGMS estimate approval] request=' . (int)$request_id . ' step=' . sanitize_key($step)
            . ' wpdb_error=' . substr((string)$wpdb->last_error, 0, 280));
    }

    public static function public_page() {
        if (!isset($_GET['egms_approval']) && !isset($_GET['egms_estimate'])) return;
        self::secure_headers();
        // Format baru: ?egms_approval=123.<token-hmac>. Format lama tetap berlaku.
        // Jangan mengizinkan parameter ID/token campuran agar tidak ambigu.
        if (isset($_GET['egms_approval'])) {
            $packed = sanitize_text_field(wp_unslash((string) $_GET['egms_approval']));
            if (!preg_match('/^([1-9][0-9]*)\.([a-f0-9]{64})$/D', $packed, $match)) {
                self::not_available(); exit;
            }
            $id = absint($match[1]);
            $token = $match[2];
        } else {
            $id = absint($_GET['egms_estimate']);
            $token = sanitize_text_field(wp_unslash($_SERVER['REQUEST_METHOD'] === 'POST' ? ($_POST['token'] ?? '') : ($_GET['token'] ?? '')));
        }
        if (!$id || !preg_match('/^[a-f0-9]{64}$/D', $token)) { self::not_available(); exit; }
        global $wpdb;
        $table = self::table();
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id=%d LIMIT 1", $id));
        if (!$row || !hash_equals(self::public_token($row), $token)) { self::not_available(); exit; }
        if ($row->status === 'cancelled') {
            self::not_available('Pengajuan ini sudah dibatalkan atau diganti estimasi yang lebih baru. Silakan minta link terbaru.'); exit;
        }
        $cases = $wpdb->prefix . 'egms_cases';
        $case = $wpdb->get_row($wpdb->prepare("SELECT id,case_code,approval_status FROM {$cases} WHERE id=%d", (int) $row->case_id));
        if (!$case) { self::not_available(); exit; }
        // A completed decision is a historical record, not an outstanding request.
        // Keep a minimal receipt available even if its approval link has expired.
        if ($row->status === 'pending' && (self::expired($row) || !self::snapshot_matches($row))) {
            self::not_available('Pengajuan kedaluwarsa atau isi estimasi berubah. Silakan minta tautan terbaru.'); exit;
        }
        if ($row->status !== 'pending' && self::expired($row)) {
            self::expired_receipt($row, $case); exit;
        }
        // Backwards compatibility for a customer's browser with an old cached
        // (v5.7.2) form that still POSTs to the public homepage.
        if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
            self::receive_decision((int)$row->id);
        }
        // The page is always re-read from DB; approved/rejected links are receipts,
        // never forms to submit a second time.
        $receipt = isset($_GET['egms_result']) && $_GET['egms_result'] === 'saved'
            && in_array((string)$row->status, ['approved', 'rejected'], true);
        self::page_view($row, $case, $receipt ? 'Keputusan berhasil disimpan pada EGMS.' : ''); exit;

    }

    private static function snapshot_matches($row) {
        $now = self::snapshot((int) $row->case_id);
        return $now && hash_equals((string) $row->snapshot_hash, (string) $now['hash']);
    }
}
