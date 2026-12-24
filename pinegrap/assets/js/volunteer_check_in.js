/**
 * Pinegrap - Enterprise Website Platform
 *
 * The scan button and camera box of a volunteer's check-in page
 * (volunteer_check_in.php): reads a place's QR poster with the scanner
 * (PgQrScan, pg_qr_scan.js), as the ticket check-in does, and opens the
 * poster's address when it is this site's check-in page. Texts come from
 * the page (data-texts) and are written with textContent only.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */
(function () {
    'use strict';

    var root = document.getElementById('vc_scan');

    if (!root) {
        return;
    }

    var texts = {};

    try {
        texts = JSON.parse(root.getAttribute('data-texts') || '{}');
    } catch (e) {
        texts = {};
    }

    var page = root.getAttribute('data-page') || '';
    var video = document.getElementById('vc_video');
    var button = document.getElementById('vc_camera');
    var hint = document.getElementById('vc_hint');

    function showHint(text) {
        hint.textContent = text || '';
    }

    // Only a poster of this site's own check-in page is opened.
    function posterUrl(raw) {
        var url;

        try {
            url = new URL(String(raw || ''), window.location.href);
        } catch (e) {
            return '';
        }

        return (url.origin === window.location.origin && url.pathname === page && url.searchParams.get('c')) ? url.href : '';
    }

    var scanner = window.PgQrScan.on(video, {
        found: function (raw) {
            var url = posterUrl(raw);

            if (!url) {
                showHint(texts.other);

                return;
            }

            scanner.stop();
            window.location.href = url;
        },
        state: function (state, reason) {
            button.querySelector('.pg-btn-label').textContent = (state === 'off') ? texts.scan : texts.stop;
            showHint((state === 'on') ? texts.aim : ((state === 'opening') ? texts.loading : (texts.camera || {})[reason]));
        }
    });

    button.addEventListener('click', function () {
        if (scanner.wanted()) {
            scanner.stop();
        } else {
            scanner.start();
        }
    });
})();
