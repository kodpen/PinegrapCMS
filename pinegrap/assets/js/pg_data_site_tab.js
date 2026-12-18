/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Site access tab of a Data table's Share window (workspace_wtables.php,
 * drawn by includes/fn/data_site_tab.php). A stop chosen on a permission's
 * reach scale turns its row at once: the knob and the fill move, the
 * sentence of the level shows (or the warning while "Named people" names
 * nobody), the people picker shows at "Named people", the captcha switch at
 * Everyone on Add, and the tab's first line says open or closed. Left and
 * Right move a scale's stop, Home and End go to its ends. A fixed value is
 * typed only when "This value" is chosen.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

(function () {
    'use strict';

    // The scale's look from its checked radio: the stop index, the passed
    // stops and the closed end.
    function drawScale(scale) {
        var stops = scale.querySelectorAll('.pg-reach-stop');
        var at = 0;
        Array.prototype.forEach.call(stops, function (stop, index) {
            if (stop.querySelector('input').checked) { at = index; }
        });
        Array.prototype.forEach.call(stops, function (stop, index) {
            stop.classList.toggle('is-passed', index < at);
        });
        scale.style.setProperty('--pg-reach-at', String(at));
        scale.classList.toggle('is-closed', at === 0);
    }

    function chosen(row) {
        return row.querySelector('[data-ws-site-level]:checked');
    }

    // The line under a row: the level's sentence, or the warning while
    // "Named people" is chosen and nobody is named; none under a closed row.
    function drawLine(row) {
        var level = chosen(row);
        var line = row.querySelector('[data-ws-site-price-line]');
        var picker = row.querySelector('[data-ws-site-people] select');
        var grid = row.closest('[data-ws-site-grid]');
        if (!level || !line) { return; }
        var missing = (level.value === '1') && picker && (picker.selectedOptions.length === 0);
        line.hidden = (level.value === '0');
        line.classList.toggle('is-missing', !!missing);
        line.textContent = missing ? '' : level.dataset.wsSitePrice;
        if (missing) {
            var icon = document.createElement('i');
            icon.className = 'bi bi-exclamation-triangle me-1';
            icon.setAttribute('aria-hidden', 'true');
            line.appendChild(icon);
            line.appendChild(document.createTextNode(grid ? grid.dataset.wsSiteMissing : ''));
        }
    }

    function drawRow(row) {
        var level = chosen(row);
        if (!level) { return; }
        drawScale(level.closest('[data-pg-reach]'));
        drawLine(row);
        // The picker hides at another stop and keeps who was chosen.
        row.querySelector('[data-ws-site-people]').hidden = (level.value !== '1');
        var captcha = row.querySelector('[data-ws-site-captcha]');
        if (captcha) { captcha.hidden = (level.value !== '3'); }
        var form = row.closest('form');
        var state = form ? form.querySelector('[data-ws-site-state]') : null;
        if (state) {
            var open = Array.prototype.some.call(form.querySelectorAll('[data-ws-site-level]:checked'), function (each) { return each.value !== '0'; });
            state.querySelector('[data-ws-site-state-closed]').hidden = open;
            state.querySelector('[data-ws-site-state-open]').hidden = !open;
        }
    }

    document.addEventListener('change', function (e) {
        var target = e.target;
        if (!target.closest) { return; }
        var row = target.closest('[data-ws-site-action]');
        if (row && (target.matches('[data-ws-site-level]') || target.closest('[data-ws-site-people]'))) {
            drawRow(row);
        }
        var mode = target.closest('[data-ws-site-fixed] select');
        if (mode) {
            var value = mode.closest('[data-ws-site-fixed]').querySelector('input');
            value.hidden = (mode.value !== 'value');
            if (!value.hidden) { value.focus(); }
        }
    });

    // Left and Right move one stop and stop at the ends; Home and End go
    // to them. Up and Down keep the browser's own radio keys.
    document.addEventListener('keydown', function (e) {
        var radio = (e.target.matches && e.target.matches('[data-pg-reach] input[type=radio]')) ? e.target : null;
        if (!radio || e.altKey || e.ctrlKey || e.metaKey) { return; }
        var radios = Array.prototype.slice.call(radio.closest('[data-pg-reach]').querySelectorAll('input[type=radio]'));
        var index = radios.indexOf(radio);
        var rtl = (window.getComputedStyle(radio).direction === 'rtl');
        var next = {
            ArrowLeft: index + (rtl ? 1 : -1),
            ArrowRight: index + (rtl ? -1 : 1),
            Home: 0,
            End: radios.length - 1
        }[e.key];
        if (next === undefined) { return; }
        e.preventDefault();
        next = Math.max(0, Math.min(radios.length - 1, next));
        if (next === index) { return; }
        radios[next].checked = true;
        radios[next].focus();
        radios[next].dispatchEvent(new Event('change', { bubbles: true }));
    });

    // Any scale drawn on the page (the Design examples screen too) wears
    // its look after a change, also outside the tab.
    document.addEventListener('change', function (e) {
        var scale = (e.target.closest && e.target.matches('input[type=radio]')) ? e.target.closest('[data-pg-reach]') : null;
        if (scale && !scale.closest('[data-ws-site-action]')) { drawScale(scale); }
    });
}());
