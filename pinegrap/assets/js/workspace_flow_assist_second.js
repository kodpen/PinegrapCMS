/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the second assistant of the flow box "Complete with an
 * assistant" (assist_second.php keeps its keys): on the Job tab "If it does
 * not answer" (a second assistant and the minutes it waits, fallback) and
 * "Second pair of eyes" (second); on the Limits and approval tab the same
 * "Second pair of eyes" as the first field of Decisions.
 *
 * window.PGWsFlowAssistSecond.jobFields(box, node, h) draws the Job tab's
 * two fields into box for the box node; .limitsField(node, h, id) answers
 * the Limits tab's field. h.K is window.PGWsKit, h.assistants the
 * assistants offered (ws_step_assist_form()), h.edit whether the flow is
 * being edited, h.field(label, control, help) the canvas's field,
 * h.changed() saves the box and h.redraw(refocus) draws the panel again.
 * window.PGWsFlowAssistSecond.pure holds the functions that read the
 * settings without the page.
 *
 * Served in assets/js/workspace_flow.min.js after workspace_flow.js
 * (includes/asset_lists/js/workspace_flow.txt); after editing run
 * `php tools/build_js.php`.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

(function () {
    'use strict';

    // The minutes "If it does not answer" offers (WS_ASSIST_FALLBACK_MIN to _MAX).
    var AFTER = [5, 10, 15, 30, 60, 120];

    // An assistant value the box keeps, '' for any other.
    function keyOf(value) {
        value = (typeof value === 'string') ? value.trim() : '';

        return (value === 'ai' || value === 'claude' || /^(model|agent|mcp):[1-9][0-9]{0,9}$/.test(value)) ? value : '';
    }

    // "If it does not answer" as kept (ws_step_assist_fallback_normalize()).
    function fallbackOf(config) {
        var fallback = (config && config.fallback && (typeof config.fallback === 'object')) ? config.fallback : {};
        var key = keyOf(fallback.assistant);
        var after = parseInt(fallback.after, 10);

        return {
            assistant: (key === (config || {}).assistant) ? '' : key,
            after: isNaN(after) ? 15 : Math.max(AFTER[0], Math.min(AFTER[AFTER.length - 1], after))
        };
    }

    // "Second pair of eyes" as kept (ws_step_assist_second_normalize()).
    function secondOf(config) {
        var key = keyOf((config && config.second && (typeof config.second === 'object')) ? config.second.assistant : '');

        return { assistant: (key === (config || {}).assistant) ? '' : key };
    }

    // A select of the assistants other than the box's own, the first line
    // for none; one that may not be chosen stays dimmed with its reason, the
    // agents under their group's name, as on "Who should do it".
    function assistantPick(node, h, value, none) {
        var K = h.K;
        var others = (h.assistants || []).filter(function (item) { return item.key !== node.config.assistant; });
        var options = [['', none]].concat(others.map(function (item) { return [item.key, item.name]; }));

        if (value && !others.some(function (item) { return item.key === value; })) {
            options.push([value, value]);
        }

        var pick = K.select(options, value, true);
        var groups = {};

        others.forEach(function (item) {
            var option = pick.querySelector('option[value="' + item.key + '"]');

            if (!option) {
                return;
            }

            if (item.off) {
                option.disabled = true;
                option.textContent = item.name + ' · ' + item.off;
            }

            if (item.group) {
                groups[item.group] = groups[item.group] || pick.appendChild(K.el('optgroup'));
                groups[item.group].label = item.group;
                groups[item.group].appendChild(option);
            }
        });

        pick.disabled = !h.edit;

        return pick;
    }

    // The select of "Second pair of eyes", saving the box's second.
    function secondPick(node, h, id) {
        var config = node.config;
        var pick = assistantPick(node, h, secondOf(config).assistant, h.K.t('fl_assist_second_none'));

        pick.id = id;
        pick.setAttribute('data-refocus', id);
        pick.addEventListener('change', function () {
            config.second = { assistant: pick.value };
            h.changed();
        });

        return pick;
    }

    // "If it does not answer": the second assistant, and once one is chosen
    // the minutes; then "Second pair of eyes", set on the Limits tab too.
    function jobFields(box, node, h) {
        var K = h.K;
        var t = K.t;
        var config = node.config;
        var fallback = fallbackOf(config);
        var id = 'assist-fallback-' + node.id;
        var pick = assistantPick(node, h, fallback.assistant, t('fl_assist_fallback_none'));
        var fallbackField;

        config.fallback = fallback;
        pick.setAttribute('data-refocus', id);
        pick.addEventListener('change', function () {
            config.fallback = { assistant: pick.value, after: fallback.after };
            h.changed();
            h.redraw(id);
        });
        fallbackField = h.field(t('fl_assist_fallback'), pick, t('fl_assist_fallback_help'));

        // Once one is chosen, the minutes beside it, on one row.
        if (fallback.assistant) {
            var row = K.el('div', 'wsf-assist-fallback');
            var after = K.select(AFTER.map(function (minutes) { return [String(minutes), t('fl_assist_fallback_after', minutes)]; }), String(fallback.after), true);

            after.setAttribute('aria-label', t('fl_assist_fallback_minutes'));
            after.setAttribute('data-refocus', 'assist-fallback-after-' + node.id);
            after.disabled = !h.edit;
            after.addEventListener('change', function () {
                config.fallback = { assistant: fallback.assistant, after: parseInt(after.value, 10) || 15 };
                h.changed();
            });
            pick.parentNode.replaceChild(row, pick);
            row.appendChild(pick);
            row.appendChild(after);
        }

        box.appendChild(fallbackField);

        var second = h.field(t('fl_assist_second'), secondPick(node, h, 'assist-second-job-' + node.id), t('fl_assist_second_help'));
        var label = second.querySelector('.pg-field-label');

        if (label) {
            label.appendChild(K.el('span', 'pg-text-meta', ' · ' + t('fl_assist_second_where')));
        }

        box.appendChild(second);
    }

    // The Limits tab's "Second pair of eyes (an assistant looks first)", as
    // its other Decisions fields are drawn.
    function limitsField(node, h, id) {
        var K = h.K;
        var wrap = K.el('div', 'wsf-assist-limit');
        var caption = K.el('label', 'pg-field-label', K.t('fl_assist_second_limits'));

        caption.htmlFor = id;
        wrap.appendChild(caption);
        wrap.appendChild(secondPick(node, h, id));

        return wrap;
    }

    window.PGWsFlowAssistSecond = {
        jobFields: jobFields,
        limitsField: limitsField,
        pure: { keyOf: keyOf, fallbackOf: fallbackOf, secondOf: secondOf }
    };
}());
