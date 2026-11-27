<?php
/**
 * Plugin Name: EGMS Kantor Contrast Fix
 * Description: Memperjelas warna tulisan pada kartu statistik halaman Kantor EGMS tanpa mengubah fitur EGMS lainnya.
 * Version: 1.0.0
 * Author: Edmond Auto Garage
 */

if (!defined('ABSPATH')) {
    exit;
}

add_action('wp_enqueue_scripts', function () {
    if (is_admin()) {
        return;
    }

    $css = <<<'CSS'
/* EGMS Kantor Contrast Fix */
.egms-kantor-stat-card-fix,
.egms-kantor-stat-card-fix * {
    color: #111111 !important;
    opacity: 1 !important;
    -webkit-text-fill-color: #111111 !important;
}

.egms-kantor-stat-card-fix {
    text-shadow: none !important;
}

.egms-kantor-stat-card-fix strong,
.egms-kantor-stat-card-fix b,
.egms-kantor-stat-card-fix [class*="number"],
.egms-kantor-stat-card-fix [class*="count"],
.egms-kantor-stat-card-fix [class*="value"] {
    color: #000000 !important;
    -webkit-text-fill-color: #000000 !important;
    opacity: 1 !important;
}
CSS;

    wp_register_style('egms-kantor-contrast-fix', false, array(), '1.0.0');
    wp_enqueue_style('egms-kantor-contrast-fix');
    wp_add_inline_style('egms-kantor-contrast-fix', $css);

    $js = <<<'JS'
(function () {
    'use strict';

    var LABELS = [
        'karyawan aktif',
        'hadir hari ini',
        'izin menunggu',
        'kasbon menunggu',
        'payroll bulan ini'
    ];

    function norm(s) {
        return (s || '')
            .replace(/\s+/g, ' ')
            .trim()
            .toLowerCase();
    }

    function isLightBackground(el) {
        if (!el || !window.getComputedStyle) return false;
        var bg = getComputedStyle(el).backgroundColor;
        var m = bg && bg.match(/rgba?\((\d+),\s*(\d+),\s*(\d+)/i);
        if (!m) return false;
        var r = parseInt(m[1], 10);
        var g = parseInt(m[2], 10);
        var b = parseInt(m[3], 10);
        return r >= 220 && g >= 220 && b >= 220;
    }

    function findCard(el) {
        var cur = el;
        var fallback = null;

        for (var i = 0; i < 7 && cur && cur !== document.body; i++, cur = cur.parentElement) {
            var rect = cur.getBoundingClientRect();
            if (rect.width >= 120 && rect.height >= 90 && rect.width <= 520 && rect.height <= 520) {
                fallback = cur;
                if (isLightBackground(cur)) return cur;
            }
        }
        return fallback;
    }

    function pageLooksLikeKantor() {
        var bodyText = norm(document.body ? document.body.innerText : '');
        return bodyText.indexOf('kantor') !== -1 &&
               bodyText.indexOf('karyawan aktif') !== -1 &&
               bodyText.indexOf('hadir hari ini') !== -1;
    }

    function applyFix() {
        if (!document.body || !pageLooksLikeKantor()) return;

        var nodes = document.querySelectorAll('div, section, article, p, span, h1, h2, h3, h4, h5, h6, strong, b');
        var hitCards = [];

        for (var i = 0; i < nodes.length; i++) {
            var el = nodes[i];
            var text = norm(el.innerText || el.textContent || '');

            if (!text || text.length > 120) continue;

            for (var j = 0; j < LABELS.length; j++) {
                if (text === LABELS[j] || text.indexOf(LABELS[j]) !== -1) {
                    var card = findCard(el);
                    if (card && hitCards.indexOf(card) === -1) {
                        hitCards.push(card);
                        card.classList.add('egms-kantor-stat-card-fix');
                    }
                    break;
                }
            }
        }
    }

    var queued = false;
    function queueApply() {
        if (queued) return;
        queued = true;
        requestAnimationFrame(function () {
            queued = false;
            applyFix();
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', applyFix);
    } else {
        applyFix();
    }

    window.addEventListener('load', applyFix);
    window.addEventListener('popstate', function () {
        setTimeout(applyFix, 100);
    });

    var observer = new MutationObserver(queueApply);
    observer.observe(document.documentElement, {
        childList: true,
        subtree: true,
        characterData: true
    });

    setTimeout(applyFix, 500);
    setTimeout(applyFix, 1500);
})();
JS;

    wp_register_script('egms-kantor-contrast-fix', '', array(), '1.0.0', true);
    wp_enqueue_script('egms-kantor-contrast-fix');
    wp_add_inline_script('egms-kantor-contrast-fix', $js);
}, 999);
