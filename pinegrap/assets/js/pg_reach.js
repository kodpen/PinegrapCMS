/**
 * Pinegrap - Enterprise Website Platform
 *
 * The reach scale (pg_reach_scale() in includes/fn/data_site_tab.php): a
 * radio group drawn as a rail. pgReach.draw(scale) gives it the look of its
 * checked radio; a script that checks a radio without a change event calls
 * it. No radio checked is the mixed state: what the scale stands for holds
 * several values. Loaded by pg_reach_script_tag(), which prints it once.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

(function (root) {
    'use strict';

    // A pane of the settings dialog brings the tag again each time it is
    // read; two sets of listeners would move a stop twice at one key.
    if (root.pgReach) { return; }

    // The scale's look from its checked radio: the stop index (an empty
    // column counts), the passed stops, the closed end and the mixed state.
    function draw(scale) {
        var stops = scale.querySelectorAll('.pg-reach-stop, .pg-reach-gap');
        var at = -1;
        Array.prototype.forEach.call(stops, function (stop, index) {
            var radio = stop.querySelector('input');
            if (radio && radio.checked) { at = index; }
        });
        Array.prototype.forEach.call(stops, function (stop, index) {
            stop.classList.toggle('is-passed', index < at);
        });
        scale.style.setProperty('--pg-reach-at', String(Math.max(0, at)));
        scale.classList.toggle('is-closed', at === 0);
        scale.classList.toggle('is-mixed', at === -1);
    }

    root.pgReach = { draw: draw };

    if (typeof document === 'undefined') { return; }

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
        // On a mixed scale the focused stop is not chosen yet.
        if (radios[next].checked) { return; }
        radios[next].checked = true;
        radios[next].focus();
        radios[next].dispatchEvent(new Event('change', { bubbles: true }));
    });

    // Any scale on the page wears its look after a change.
    document.addEventListener('change', function (e) {
        var scale = (e.target.closest && e.target.matches('input[type=radio]')) ? e.target.closest('[data-pg-reach]') : null;
        if (scale) { draw(scale); }
    });
}(typeof window !== 'undefined' ? window : globalThis));
