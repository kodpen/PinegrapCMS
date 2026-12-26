/**
 * Pinegrap - Enterprise Website Platform
 *
 * An amount as a person types it, read the way the server reads one
 * (pg_parse_amount()), for the panel scripts that send their figures as
 * JSON: the offer editor and the contact group rules. Load it before them.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

(function () {
    'use strict';

    // The figure as a dot-decimal text with every decimal typed ("-1234.56"),
    // '' without a digit: pg_amount_typed_figure().
    // "100", "100.5", "100,50", "1.250,00", "1,250.00", "1 250,00": with
    // both separators the last one is the decimal one; a separator seen more than once groups thousands; a
    // single one with one or two digits after it is the decimal one, and with
    // three ("1.250") the site's separators (pg_number_separators()) decide
    // when one to three digits with no leading zero stand before it ("0,025"
    // and "1234.567" are decimals).
    window.pgTypedFigure = function (text, separators) {
        var s = String(text === null || text === undefined ? '' : text).replace(/[\s\u00a0]/g, '');
        var minus = (s.charAt(0) === '-') ? '-' : '';
        s = s.replace(/[^0-9.,]/g, '');
        if (!/[0-9]/.test(s)) { return ''; }
        var lastDot = s.lastIndexOf('.'), lastComma = s.lastIndexOf(',');
        var decimal = '';
        if (lastDot !== -1 && lastComma !== -1) {
            decimal = (lastDot > lastComma) ? '.' : ',';
        } else {
            var sep = (lastDot !== -1) ? '.' : ((lastComma !== -1) ? ',' : '');
            if (sep && s.split(sep).length === 2) {
                if ((s.length - s.lastIndexOf(sep) - 1 === 3) && /^[1-9][0-9]{0,2}$/.test(s.substring(0, s.lastIndexOf(sep)))) {
                    decimal = ((separators || { decimal: '.' }).decimal === sep) ? sep : '';
                } else {
                    decimal = sep;
                }
            }
        }
        if (!decimal) { return minus + s.replace(/[.,]/g, ''); }
        var at = s.lastIndexOf(decimal);
        return (minus + (s.substring(0, at).replace(/[.,]/g, '') || '0') + '.' + s.substring(at + 1)).replace(/\.$/, '');
    };

    // pgTypedFigure() as a number, null when the text holds no digit.
    window.pgTypedAmount = function (text, separators) {
        var n = parseFloat(window.pgTypedFigure(text, separators));
        return isNaN(n) ? null : n;
    };
})();
