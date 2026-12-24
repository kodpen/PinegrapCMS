/**
 * Pinegrap - Enterprise Website Platform
 *
 * The "Duration" kind of a text box in the visual designer
 * (window.PGDurationKind): its unit, the hint under the box on the canvas,
 * the unit's row in the Form Field panel and a list filter's words. The
 * rules are those of includes/fn/duration_field.php; unit(), readable() and
 * hintText() are the twins of pg_duration_unit(), pg_duration_read() and
 * pg_duration_hint(), and tests/duration_field_test.php runs them in Node.
 *
 * Called with the editor's own helpers (K). A source of the designer's
 * bundle, before the core (pg_js_bundles()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

window.PGDurationKind = function (K) {
    'use strict';

    var esc = K.esc;
    var _sdT = K._sdT;

    // The unit of a duration kind ('duration:minutes', …), '' for any other.
    function unit(kind) {
        var m = /^duration(?::([a-z]*))?$/.exec(typeof kind === 'string' ? kind : '');
        return !m ? '' : (m[1] === 'minutes' || m[1] === 'milliseconds') ? m[1] : 'seconds';
    }

    // How a length is written, as the hint under the site's box says it.
    function hintText(u) {
        if (u === 'minutes') return _sdT('Hours and minutes with a colon between them: 1:30 is an hour and a half, 0:45 is 45 minutes.');
        var mark = (typeof software_money_format !== 'undefined' && software_money_format && software_money_format.decimal) || '.';
        var part = (u === 'milliseconds') ? mark + '25' : '';
        return _sdT('Minutes and seconds with a colon between them, hours before them if there are any: {var:1} or {var:2}.', ['4:05' + part, '1:04:05' + part]);
    }

    // Whether a field of this unit takes a text, for the digits and marks of
    // a Latin keyboard.
    function readable(text, u) {
        var t = String(text || '').trim().replace(/,/g, '.');
        if (t === '') return true;
        if (u === 'minutes') return /^\d{1,6}:[0-5]?\d(:0?0(\.0{1,3})?)?$/.test(t);
        var part = (u === 'milliseconds') ? '(\\.\\d{1,3})?' : '(\\.0{1,3})?';
        return new RegExp('^(\\d{1,6}|\\d{1,6}:[0-5]?\\d):[0-5]?\\d' + part + '$').test(t) ||
            (u === 'milliseconds' && /^[0-5]?\d\.\d{1,3}$/.test(t));
    }

    function warning(text) {
        return '<div style="font-size:.66rem;color:#b45309;margin-top:2px;line-height:1.4"><span class="bi bi-exclamation-triangle me-1"></span>' + esc(text) + '</div>';
    }

    // The hint the site draws under a duration box (pg_duration_draw_hints()),
    // on the canvas; a box the designer described keeps their words.
    /* @pg-site-output */
    function sample(doc, node, wrapper, innerEl) {
        var p = node && node.props;
        if (!p || node.type !== 'semantic' || String(p.tag || '').toLowerCase() !== 'input' || innerEl === wrapper) return;
        var u = unit(p._cf && p._cf.kind);
        if (!u || String(K.attr(node, 'aria-describedby') || '').trim() !== '') return;
        var hint = doc.createElement('span');
        hint.className = 'form-text d-block';
        hint.setAttribute('data-sd-duration-hint', '');
        hint.textContent = hintText(u);
        wrapper.appendChild(hint);
    }

    // The unit under "Kind": 1:30 is a minute and a half at a race and an
    // hour and a half in a recipe, so the field says which. `stored`: the
    // field may have answers from before; `value`: its default value.
    function unitHtml(u, stored, value) {
        var units = [['minutes', _sdT('Hours and minutes')], ['seconds', _sdT('Hours, minutes and seconds')], ['milliseconds', _sdT('With parts of a second')]];
        return '<select class="form-control form-control-sm mt-1 sd-cf-unit" aria-label="' + esc(_sdT('How it is written')) + '">' +
                units.map(function (o) {
                    return '<option value="' + o[0] + '"' + (o[0] === u ? ' selected' : '') + '>' + esc(o[1]) + '</option>';
                }).join('') +
            '</select>' +
            K.hint(esc(_sdT('A length of time, not a time of day: a finish time, a call, a cooking time. Lists sort and filter it by its length. The form shows under the box how to write it.'))) +
            (stored ? K.hint(esc(_sdT('Answers already given keep their text. One that is not written as a length stands last in a sorted list, and has to be corrected when its record is saved.'))) : '') +
            (readable(value, u) ? '' : warning(_sdT('The default value (Input → Value) is not a length of time, so the box starts empty.') + ' ' + hintText(u)));
    }

    // A filter's size operators: a length is shorter or longer, never less
    // or greater.
    function operators() {
        return {
            'is less than': _sdT('is shorter than'), 'is less than or equal to': _sdT('is at most'),
            'is greater than': _sdT('is longer than'), 'is greater than or equal to': _sdT('is at least')
        };
    }

    // The line under a filter's value: how to write it, or that it cannot be
    // read.
    function valueHtml(value, u) {
        return readable(value, u)
            ? '<div style="font-size:.66rem;color:#888;line-height:1.4">' + esc(hintText(u)) + '</div>'
            : warning(_sdT('This is not a length of time, so no record is shown.') + ' ' + hintText(u));
    }

    return { unit: unit, hintText: hintText, readable: readable, sample: sample, unitHtml: unitHtml, operators: operators, valueHtml: valueHtml };
};
