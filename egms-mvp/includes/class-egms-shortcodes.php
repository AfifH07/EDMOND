<?php
if (!defined('ABSPATH')) exit;

class EGMS_Shortcodes {
    public static function init() {
        add_shortcode('egms_case_status', [__CLASS__, 'case_status']);
    }

    public static function case_status($atts) {
        global $wpdb; $t=EGMS_DB::tables();
        $atts=shortcode_atts(['case'=>''], $atts);
        $code=sanitize_text_field($atts['case']);
        if (!$code) return '<p>Masukkan kode case.</p>';
        $row=$wpdb->get_row($wpdb->prepare("SELECT c.*, v.plate_number, v.brand, v.model FROM {$t['cases']} c JOIN {$t['vehicles']} v ON c.vehicle_id=v.id WHERE c.case_code=%s",$code));
        if (!$row) return '<p>Case tidak ditemukan.</p>';
        return '<div class="egms-public-status"><strong>'.esc_html($row->case_code).'</strong><br>'.esc_html($row->plate_number.' - '.$row->brand.' '.$row->model).'<br>Status: <b>'.esc_html(str_replace('_',' ',$row->status)).'</b></div>';
    }
}
