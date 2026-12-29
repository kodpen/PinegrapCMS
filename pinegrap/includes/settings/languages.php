<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Site Settings - the Languages and Translation cards: the source language
 * and the target languages with their settings, and the translation engines.
 *
 * Each part is one folded row (includes/settings/fold.php) holding its card;
 * the rows' order, names and lines are includes/fn/languages_settings_fold.php.
 *
 * Fills $pg_settings_cards, one grid column per card, in reading order. Which
 * cards belong here is said once, in includes/settings/registry.php; this file
 * holds them, and <key>.save.php writes what they edit. The variables they read
 * are prepared by includes/settings/prep.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_SETTINGS_ENTRY')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/connections_screen.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/languages_settings_fold.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/sub_fold.php');
require_once(PG_FUNCTIONS_DIR . '/includes/settings/fold.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistants_fold.php');

pg_tr_load();

$output_translation_not_ready = '
                    <div class="col-12">
                        <div class="alert theme-secondary mb-0 py-3 small">' . lang('These settings arrive with the 2026.4.6 upgrade, which this site has not run yet.') . '</div>
                    </div>';

$translation_known = pg_tr_known_languages();
$translation_languages = $translation_settings_ready ? pg_tr_languages(false, true) : array();
$translation_engine_options = pg_tr_engine_options();
$translation_source = ($translation_source_language !== '') ? $translation_source_language : pg_tr_source_language();

// ── Site languages ──

// The source language: every language the list knows, the panel language
// first when nothing is set.
$output_translation_source_options = '';

foreach ($translation_known as $translation_code => $translation_info) {
    $output_translation_source_options .=
        '<option value="' . h($translation_code) . '"' . (($translation_code === $translation_source) ? ' selected="selected"' : '') . '>'
        . h($translation_info[1]) . ' (' . h($translation_code) . ')</option>';
}

// One list row per target language, its fields in the language's drawer.
// A drawer sits outside the settings form (the dialog's drawer host, or the
// page's Bootstrap drawer after the form), so its boxes join the form by its
// id and post with the pane's one Save. Every box carries the language's code
// in its name, so the save knows which language it belongs to.
$translation_in_dialog = !empty($pg_settings_in_dialog);
$translation_joins = ' form="' . ($translation_in_dialog ? 'pg_settings_modal_form' : 'pg_settings_page_form') . '"';
$translation_close = $translation_in_dialog ? ' data-pgdrawer-close' : ' data-bs-dismiss="drawer"';
$translation_rows = array();
$translation_row_copies = array();

// A switch row (the Design examples screen's "Switch rows"): the label in
// the row's name, its help quiet under it, the switch at the row's end;
// joined to the settings form.
$translation_switch = function ($translation_name, $field, $id, $label, $checked, $help) use ($translation_joins) {
    return '
                                    <div class="pg-set-switch-row">
                                        <span class="pg-set-fold-text"><label class="pg-set-fold-name" for="' . $id . '">' . $label . '</label><span class="pg-set-fold-line" id="' . $id . '_help">' . $help . '</span></span>
                                        <input type="checkbox" class="pg-switch" value="1"' . ($checked ? ' checked="checked"' : '') . ' id="' . $id . '" name="' . $translation_name . '[' . $field . ']"' . $translation_joins . ' aria-describedby="' . $id . '_help"/>
                                    </div>';
};

// The target languages as the closed row names them: in the panel's
// language, with whether each is served.
$translation_fold_targets = array();

foreach ($translation_languages as $translation_code => $translation_row) {

    if ($translation_code === $translation_source) {
        continue;
    }

    $translation_name = 'languages[' . h($translation_code) . ']';
    $translation_drawer = 'pgset-lang-' . $translation_code;
    $translation_has_auto = array_key_exists('auto_update', $translation_row);
    $translation_served = ((int) $translation_row['enabled'] === 1);
    // An empty format box falls back to the language's own default, so that
    // default is the example shown in it.
    $translation_is_known = isset($translation_known[$translation_code]);
    $translation_number_example = $translation_is_known ? $translation_known[$translation_code][3] : '1,234.56';
    $translation_date_example = $translation_is_known ? $translation_known[$translation_code][4] : 'n/j/Y';
    $translation_og_example = $translation_is_known ? $translation_known[$translation_code][2] : 'en_US';
    $translation_label = ($translation_row['label'] !== '') ? $translation_row['label'] : ($translation_is_known ? $translation_known[$translation_code][1] : $translation_code);
    $translation_prefix = mb_strtolower(($translation_row['prefix'] !== '') ? $translation_row['prefix'] : $translation_code);

    $translation_fold_targets[] = array(
        'name'   => $translation_is_known ? lang($translation_known[$translation_code][0]) : $translation_label,
        'served' => $translation_served,
    );

    $translation_row_engines = pg_tr_engine_options(array((string) $translation_row['engine'], (string) $translation_row['fallback_engine']));
    $output_translation_engines = '';
    $output_translation_fallbacks = '<option value="">' . lang('-None-') . '</option>';

    foreach ($translation_row_engines as $translation_engine_key => $translation_engine_label) {
        $output_translation_engines .= '<option value="' . h($translation_engine_key) . '"' . (($translation_engine_key === $translation_row['engine']) ? ' selected="selected"' : '') . '>' . h($translation_engine_label) . '</option>';

        if ($translation_engine_key !== 'manual') {
            $output_translation_fallbacks .= '<option value="' . h($translation_engine_key) . '"' . (($translation_engine_key === $translation_row['fallback_engine']) ? ' selected="selected"' : '') . '>' . h($translation_engine_label) . '</option>';
        }
    }

    $output_translation_policies = '';

    foreach (array('reviewed' => lang('Reviewed texts only'), 'all' => lang('Machine translations too'), 'none' => lang('Not indexed (visitors only)')) as $translation_policy_key => $translation_policy_label) {
        $output_translation_policies .= '<option value="' . $translation_policy_key . '"' . (($translation_policy_key === $translation_row['index_policy']) ? ' selected="selected"' : '') . '>' . h($translation_policy_label) . '</option>';
    }

    $translation_line = pg_languages_target_line(
        $translation_prefix,
        isset($translation_row_engines[$translation_row['engine']]) ? $translation_row_engines[$translation_row['engine']] : (string) $translation_row['engine'],
        isset($translation_row_engines[$translation_row['fallback_engine']]) ? $translation_row_engines[$translation_row['fallback_engine']] : (string) $translation_row['fallback_engine'],
        $translation_has_auto ? ((int) $translation_row['auto_update'] === 1) : null,
        (string) $translation_row['index_policy']);

    // The row stays inside the form, so its Remove box is seen by the
    // question a ticked box asks before the save (pgConfirmTicked()). The
    // drawer's "Remove language" ticks it; the row then says so, with Undo.
    // The copy in the "Show all N" drawer has no box: it shows the same mark.
    $translation_row_head = '
                                <span class="pg-code-chip">' . h($translation_code) . '</span>
                                <div class="pg-list-row-main">
                                    <div class="pg-list-row-head"><span class="pg-list-row-title">' . h($translation_label) . '</span></div>
                                    <div class="pg-list-row-text" data-pg-lang-line>' . h($translation_line) . '</div>
                                    <div class="pg-list-row-text fg-emphasis-danger d-none" data-pg-lang-removed>' . h(lang('Removed when the settings are saved')) . '</div>
                                </div>
                                <div class="d-flex align-items-center gap-1">
                                    <span class="pg-pill ' . ($translation_served ? 'pg-tone-teal' : 'pg-tone-gray') . '" data-pg-lang-line>' . h($translation_served ? lang('Served') : lang('Not served')) . '</span>
                                    <button type="button" class="pg-button pg-button-quiet pg-button-sm" data-bs-toggle="drawer" data-bs-target="#' . h($translation_drawer) . '" aria-controls="' . h($translation_drawer) . '" title="' . h(lang('Edit')) . '" aria-label="' . h(lang(array('string' => '{var:1}: {var:2}', 'vars' => array(lang('Edit'), $translation_label)))) . '" data-pg-lang-line><i class="bi bi-pencil" aria-hidden="true"></i><span class="pg-btn-label">' . h(lang('Edit')) . '</span></button>
                                    <button type="button" class="pg-button pg-button-quiet pg-button-sm d-none" data-pg-lang-undo data-pg-lang-removed>' . h(lang('Undo')) . '</button>
                                </div>';

    $translation_rows[$translation_code] = '
                            <div class="pg-card-inner-row pg-set-lang-row" data-pg-lang-row="' . h($translation_code) . '">' . $translation_row_head . '
                                <input value="1" class="d-none" type="checkbox" id="tr_remove_' . h($translation_code) . '" name="' . $translation_name . '[remove]" tabindex="-1" aria-hidden="true" data-pg-lang-remove-box data-pg-confirm-ticked="' . h(lang(array('string' => 'The language {var:1} will be removed with all its translations, its update history and its own glossary terms. This cannot be undone.', 'vars' => array($translation_label . ' (' . $translation_code . ')')))) . '" data-pg-confirm-title="' . h(lang('Remove language')) . '" data-pg-confirm-ok="' . h(lang('Remove')) . '"/>
                            </div>';
    $translation_row_copies[$translation_code] = '
                            <div class="pg-card-inner-row pg-set-lang-row" data-pg-lang-row="' . h($translation_code) . '">' . $translation_row_head . '
                            </div>';

    $translation_fields = '
                            <div class="row gy-5">
                                <div class="col-12">
                                    <div class="pg-set-fold">' . $translation_switch($translation_name, 'enabled', 'tr_enabled_' . h($translation_code), lang('Served'), $translation_served, lang('A served language is reachable under its address prefix (for example /en/about).')) . ($translation_has_auto ? $translation_switch($translation_name, 'auto_update', 'tr_auto_' . h($translation_code), lang('Translate on save'), ((int) $translation_row['auto_update'] === 1), lang('When a page, form, product, product group or offer is saved, its new and changed texts are sent to this language\'s engine (Pinegrap AI, Claude or Google) on their own. The browser engine and translation by hand need the Translations screen.')) : '') . '
                                    </div>
                                </div>
                                <div class="col-12"><h3 class="pg-group-label mb-0">' . lang('Name and address') . '</h3></div>
                                <div class="col-12 md:col-6">
                                    <label class="pg-field-label" for="tr_label_' . h($translation_code) . '">' . lang('Name shown to visitors') . '</label>
                                    <input type="text" class="form-control" id="tr_label_' . h($translation_code) . '" name="' . $translation_name . '[label]"' . $translation_joins . ' value="' . h($translation_label) . '" maxlength="100"/>
                                </div>
                                <div class="col-12 md:col-6">
                                    <label class="pg-field-label" for="tr_prefix_' . h($translation_code) . '">' . lang('Address prefix') . '</label>
                                    <div class="input-group">
                                        <span class="input-group-text">' . h(PATH) . '</span>
                                        <input type="text" class="form-control font-monospace" id="tr_prefix_' . h($translation_code) . '" name="' . $translation_name . '[prefix]"' . $translation_joins . ' value="' . h($translation_prefix) . '" maxlength="16" pattern="[a-z]{2,8}(-[a-z]{2,4})?"/>
                                        <span class="input-group-text">/</span>
                                    </div>
                                </div>
                                <div class="col-12"><h3 class="pg-group-label mb-0">' . lang('Translation') . '</h3></div>
                                <div class="col-12 md:col-6">
                                    <label class="pg-field-label" for="tr_engine_' . h($translation_code) . '">' . lang('Translation engine') . '</label>
                                    <select class="form-control" id="tr_engine_' . h($translation_code) . '" name="' . $translation_name . '[engine]"' . $translation_joins . '>' . $output_translation_engines . '</select>
                                </div>
                                <div class="col-12 md:col-6">
                                    <label class="pg-field-label" for="tr_fallback_' . h($translation_code) . '">' . lang('Fallback engine') . '</label>
                                    <select class="form-control" id="tr_fallback_' . h($translation_code) . '" name="' . $translation_name . '[fallback_engine]"' . $translation_joins . '>' . $output_translation_fallbacks . '</select>
                                </div>
                                <div class="col-12">
                                    <label class="pg-field-label" for="tr_policy_' . h($translation_code) . '">' . lang('Search engines index') . '</label>
                                    <select class="form-control" id="tr_policy_' . h($translation_code) . '" name="' . $translation_name . '[index_policy]"' . $translation_joins . '>' . $output_translation_policies . '</select>
                                </div>
                                <div class="col-12">' . pg_sub_fold(
                                    lang('Number and date format'),
                                    (($translation_row['locale_number'] !== '') ? $translation_row['locale_number'] : $translation_number_example) . ' · ' . (($translation_row['locale_date'] !== '') ? $translation_row['locale_date'] : $translation_date_example),
                                    '
                                <div class="row gy-5 mt-0">
                                    <div class="col-12 md:col-6">
                                        <label class="pg-field-label" for="tr_number_' . h($translation_code) . '">' . lang('Number format') . '</label>
                                        <input type="text" class="form-control font-monospace" id="tr_number_' . h($translation_code) . '" name="' . $translation_name . '[locale_number]"' . $translation_joins . ' value="' . h($translation_row['locale_number']) . '" maxlength="16" placeholder="' . h($translation_number_example) . '" aria-describedby="tr_formats_hint_' . h($translation_code) . '"/>
                                    </div>
                                    <div class="col-12 md:col-6">
                                        <label class="pg-field-label" for="tr_date_' . h($translation_code) . '">' . lang('Date format') . '</label>
                                        <input type="text" class="form-control font-monospace" id="tr_date_' . h($translation_code) . '" name="' . $translation_name . '[locale_date]"' . $translation_joins . ' value="' . h($translation_row['locale_date']) . '" maxlength="32" placeholder="' . h($translation_date_example) . '" aria-describedby="tr_formats_hint_' . h($translation_code) . '"/>
                                    </div>
                                    <div class="col-12 md:col-6">
                                        <label class="pg-field-label" for="tr_og_' . h($translation_code) . '">og:locale</label>
                                        <input type="text" class="form-control font-monospace" id="tr_og_' . h($translation_code) . '" name="' . $translation_name . '[og_locale]"' . $translation_joins . ' pattern="[a-z]{2,3}_[A-Z]{2,4}" value="' . h($translation_row['og_locale']) . '" maxlength="16" placeholder="' . h($translation_og_example) . '" aria-describedby="tr_formats_hint_' . h($translation_code) . '"/>
                                    </div>
                                    <div class="col-12">
                                        <div class="form-text" id="tr_formats_hint_' . h($translation_code) . '">' . lang('Number: how 1234.56 is written in this language, for example 1.234,56. Date: PHP date letters (j day, n month, Y year; d and m with a leading zero). og:locale: language_COUNTRY, for example tr_TR; the save refuses any other shape. An empty number or date box uses the language\'s own format.') . '</div>
                                    </div>
                                </div>
                                    ') . '
                                </div>
                                <div class="col-12">
                                    <div class="form-text mt-0">' . lang('Removing a language deletes its translations, its update history and its own glossary terms as well. Turn "Served" off instead to take it off the site for a while.') . '</div>
                                </div>
                            </div>';

    // The foot: "Remove language" marks the language for removal and closes
    // the drawer; nothing is removed before the pane's Save. "Done" closes it.
    $translation_foot = '<button type="button" class="pg-button pg-button-danger me-auto" data-pg-lang-remove="' . h($translation_code) . '"' . $translation_close . '>' . h(lang('Remove language')) . '</button>'
        . '<button type="button" class="pg-button pg-button-quiet"' . $translation_close . '>' . h(lang('Done')) . '</button>';

    $pg_settings_modals[] = pg_settings_drawer(
        $translation_drawer,
        h($translation_label),
        $translation_fields,
        $translation_in_dialog,
        $translation_foot,
        h($translation_served
            ? lang(array('string' => 'Served at {var:1}', 'vars' => array(HOSTNAME_SETTING . PATH . $translation_prefix . '/')))
            : lang(array('string' => 'Not served yet; its address is {var:1}', 'vars' => array(HOSTNAME_SETTING . PATH . $translation_prefix . '/')))),
        '',
        '<span class="pg-code-chip">' . h($translation_code) . '</span>');
}

// The target languages stand in one edged list, a divider between rows: five
// in view, then "Show all N" opens a drawer with every one, where a row's
// Edit opens the language's drawer over it. The rows past the fifth stay in
// the form, hidden, so their Remove boxes post and are asked about; one
// marked for removal comes into view with its Undo.
if ($translation_rows) {
    $translation_shown = array_flip(ws_assistants_list_cut(array_fill_keys(array_keys($translation_rows), false)));
    $output_translation_rows = '';

    foreach ($translation_rows as $translation_code => $translation_row_html) {
        $output_translation_rows .= isset($translation_shown[$translation_code])
            ? $translation_row_html
            : str_replace('class="pg-card-inner-row pg-set-lang-row"', 'class="pg-card-inner-row pg-set-lang-row d-none" data-pg-lang-past', $translation_row_html);
    }

    $output_translation_rows = '
                            <div class="pg-card-inner">' . $output_translation_rows . '
                            </div>' . ws_assistants_show_all_html('languages', count($translation_rows));

    if (count($translation_rows) > count($translation_shown)) {
        $translation_all = '
                            <div class="pg-card-inner">' . implode('', $translation_row_copies) . '
                            </div>';

        if ($translation_in_dialog) {
            $translation_all = str_replace('data-bs-toggle="drawer"', 'data-pgdrawer="open"', $translation_all);
        }

        $pg_settings_modals[] = pg_settings_drawer('pgset-languages-all', h(lang('Target languages')), $translation_all, $translation_in_dialog);
    }
} else {
    $output_translation_rows = '
                            <div class="pg-text-meta">' . lang('No target language yet. Add one below: the pages of the designs are then served under its address prefix as well.') . '</div>';
}

// Languages that can still be added: the known list minus the source and
// the ones already there, each named in the panel language and in its own.
$output_translation_add_options = '<option value="">' . lang('-Select-') . '</option>';

foreach ($translation_known as $translation_code => $translation_info) {
    if (($translation_code === $translation_source) || isset($translation_languages[$translation_code])) {
        continue;
    }

    $output_translation_add_options .= '<option value="' . h($translation_code) . '">' . h(lang($translation_info[0])) . ' - ' . h($translation_info[1]) . ' (' . h($translation_code) . ')</option>';
}

// Where the currency sign stands beside a figure (pg_money_sign_pattern()).
$output_currency_sign = '';

if (pg_schema_has('config_text')) {
    $currency_sign_choice = pg_money_sign_choice();
    $output_currency_sign_options = '';

    foreach (array('' => lang('By language'), 'before' => lang('Always before the amount'), 'after' => lang('Always after the amount')) as $currency_sign_key => $currency_sign_label) {
        $output_currency_sign_options .= '<option value="' . $currency_sign_key . '"' . (((string) $currency_sign_key === $currency_sign_choice) ? ' selected="selected"' : '') . '>' . h($currency_sign_label) . '</option>';
    }

    $output_currency_sign = '
                    <div class="col-12">
                        <div class="pg-f-md">
                            <label for="currency_sign" class="form-label">' . lang('Currency sign') . '</label>
                            <select name="currency_sign" id="currency_sign" class="form-control" aria-describedby="currency_sign_help">' . $output_currency_sign_options . '</select>
                            <div class="form-text" id="currency_sign_help">' . lang('By language, an amount reads 1.234,56 € on a German page, € 1.234,56 on a Dutch one and €1,234.56 on an English one. It applies to the pages, e-mails and documents, and to the panel in its own language.') . '</div>
                        </div>
                    </div>';
}

$output_translation_languages = '
                    <div class="col-12">
                        <div class="pg-f-md">
                            <label for="translation_source_language" class="form-label">' . lang('Source language') . '</label>
                            <select name="translation_source_language" id="translation_source_language" class="form-control">' . $output_translation_source_options . '</select>
                            <div class="form-text">' . lang('The language the pages are written in. It is separate from the panel language and starts out equal to it.') . '</div>
                        </div>
                    </div>' . $output_currency_sign . '
                    <div class="col-12" role="group" aria-labelledby="translation_targets_title">
                        <h3 class="pg-group-label" id="translation_targets_title">' . lang('Target languages') . '</h3>
                        <div>' . $output_translation_rows . '
                        </div>
                    </div>
                    <div class="col-12">
                        <label for="translation_add_language" class="visually-hidden">' . lang('Add a language') . '</label>
                        <div class="d-flex align-items-center gap-3">
                            <select name="translation_add_language" id="translation_add_language" class="form-control pg-set-lang-add" aria-describedby="translation_add_language_help">' . $output_translation_add_options . '</select>
                            <button type="submit" class="pg-button pg-button-quiet"><i class="bi bi-plus-lg" aria-hidden="true"></i><span class="pg-btn-label">' . h(lang('Add a language')) . '</span></button>
                        </div>
                        <div class="form-text" id="translation_add_language_help">' . lang('Added when the settings are saved; it starts with the browser engine, which needs no key.') . '</div>
                    </div>
                    <div class="col-12">
                        <a class="d-inline-flex align-items-center gap-2 pg-text-2 fw-medium fg-primary text-decoration-none" href="translations.php">' . lang('Open the Translations screen') . '<i class="bi bi-arrow-right" aria-hidden="true"></i></a>
                    </div>';

// Remove language and Undo: the row's hidden Remove box is ticked or cleared
// and the row says so. Bound once on the document: the pane's markup is
// replaced on every visit.
$pg_settings_scripts[] = '
    <script>
        (function () {
            if (window.pgLanguagesSettingsBound) {
                return;
            }

            window.pgLanguagesSettingsBound = true;

            // A language may stand twice: its row in the pane, which holds
            // the Remove box, and its copy in the "Show all N" drawer.
            function rowsOf(code) {
                return Array.prototype.filter.call(document.querySelectorAll("[data-pg-lang-row]"), function (row) {
                    return row.getAttribute("data-pg-lang-row") === code;
                });
            }

            function mark(code, removed) {
                rowsOf(code).forEach(function (row) {
                    var box = row.querySelector("[data-pg-lang-remove-box]");

                    if (row.hasAttribute("data-pg-lang-past")) {
                        row.classList.toggle("d-none", !removed);
                    }

                    row.querySelectorAll("[data-pg-lang-line]").forEach(function (el) {
                        el.classList.toggle("d-none", removed);
                    });
                    row.querySelectorAll("[data-pg-lang-removed]").forEach(function (el) {
                        el.classList.toggle("d-none", !removed);
                    });

                    if (box && (box.checked !== removed)) {
                        box.checked = removed;
                        box.dispatchEvent(new Event("change", {bubbles: true}));
                    }
                });
            }

            document.addEventListener("click", function (event) {
                var remove = event.target.closest("[data-pg-lang-remove]");
                var undo = event.target.closest("[data-pg-lang-undo]");
                var row = undo ? undo.closest("[data-pg-lang-row]") : null;

                if (remove) {
                    mark(remove.getAttribute("data-pg-lang-remove"), true);
                } else if (row) {
                    mark(row.getAttribute("data-pg-lang-row"), false);
                }
            });

            // A box put back after a refused save shows its row as marked.
            document.addEventListener("change", function (event) {
                var box = event.target.closest ? event.target.closest("[data-pg-lang-remove-box]") : null;
                var row = box ? box.closest("[data-pg-lang-row]") : null;

                if (row) {
                    mark(row.getAttribute("data-pg-lang-row"), box.checked);
                }
            });
        })();
    </script>';

$languages_parts = array();

$languages_parts['languages'] = array('html' => '
    <div id="pgset-languages" class="pg-set-card">
        <div class="card">
            <div class="card-header bg-reset border-0 pg-title-section">
                ' . lang('Site languages') . '
            </div>
            <div class="card-body">
                <div class="row gy-5">' . ($translation_settings_ready ? $output_translation_languages : $output_translation_not_ready) . '
                </div>
            </div>
        </div>
    </div>') + ($translation_settings_ready
    ? pg_languages_fold_languages(isset($translation_known[$translation_source]) ? lang($translation_known[$translation_source][0]) : pg_tr_language_label($translation_source), $translation_fold_targets)
    : pg_languages_fold_not_ready());

// ── Automatic language redirect ──

if (!empty($language_redirect_ready)) {

    // The languages a visitor can be sent to as a fallback: the served
    // targets. The source language is where a visitor stays anyway.
    $output_language_redirect_fallbacks = '<option value="">' . lang('-None- (the page stays as it is)') . '</option>';
    $language_redirect_targets = 0;

    foreach (($translation_settings_ready ? pg_tr_languages() : array()) as $language_redirect_code => $language_redirect_row) {
        if ($language_redirect_code === $translation_source) {
            continue;
        }

        $language_redirect_targets++;
        $output_language_redirect_fallbacks .= '<option value="' . h($language_redirect_code) . '"' . (($language_redirect_code === $language_redirect_fallback) ? ' selected="selected"' : '') . '>'
            . h(pg_tr_language_label($language_redirect_code)) . ' (' . h($language_redirect_code) . ')</option>';
    }

    // The two choices as segmented controls; one line of help under each.
    $language_redirect_seg = function ($name, $choices, $chosen) {
        $items = '';

        foreach ($choices as $key => $label) {
            $items .= '
                                        <label class="pg-seg-item" for="' . $name . '_' . $key . '"><input value="' . $key . '" class="visually-hidden" type="radio" name="' . $name . '" id="' . $name . '_' . $key . '"' . (($chosen === $key) ? ' checked="checked"' : '') . '/>' . h($label) . '</label>';
        }

        return '
                                        <div class="pg-seg flex-wrap">' . $items . '
                                        </div>';
    };

    $output_language_redirect_modes = $language_redirect_seg('language_redirect_mode', array(
        'both'     => lang('Browser language, then location'),
        'language' => lang('Browser language only'),
        'country'  => lang('Location only'),
    ), $language_redirect_mode);

    $output_language_redirect_scopes = $language_redirect_seg('language_redirect_scope', array(
        'home' => lang('The home page only'),
        'all'  => lang('Every page of a design'),
    ), $language_redirect_scope);

    // What the operator's own browser would get with the saved settings: the
    // quickest way to see that the redirect reads a visitor right.
    $output_language_redirect_check = '';

    // Only a page drawn from a design exists in the other languages: with
    // "The home page only" and a home page that is not one, nobody is
    // redirected (pg_lang_redirect_page()), so the pane says so instead of
    // where the operator would be sent.
    $language_redirect_home_designed = ($language_redirect_targets > 0) ? pg_lang_redirect_home_designed() : true;
    $language_redirect_home_idle = ($language_redirect_scope !== 'all') && !$language_redirect_home_designed;

    if ($translation_settings_ready && ($language_redirect_targets > 0) && !$language_redirect_home_idle) {
        $language_redirect_decision = pg_lang_redirect_decide($language_redirect_mode, $language_redirect_fallback);
        $language_redirect_tags = $language_redirect_decision['tags'] ? implode(', ', $language_redirect_decision['tags']) : lang('none');
        $language_redirect_label = ($language_redirect_decision['code'] !== '') ? pg_tr_language_label($language_redirect_decision['code']) : '';

        if (($language_redirect_decision['code'] === '') || ($language_redirect_decision['code'] === $translation_source)) {
            $language_redirect_sentence = lang(array(
                'string' => 'Your browser asks for {var:1}: you would stay on the page in {var:2}.',
                'vars'   => array($language_redirect_tags, pg_tr_language_label($translation_source))));
        } elseif ($language_redirect_decision['reason'] === 'choice') {
            $language_redirect_sentence = lang(array(
                'string' => 'You chose {var:1} on this site before, so you would be sent to it.',
                'vars'   => array($language_redirect_label)));
        } elseif ($language_redirect_decision['reason'] === 'country') {
            $language_redirect_sentence = lang(array(
                'string' => 'From your location you would be sent to {var:1}.',
                'vars'   => array($language_redirect_label)));
        } elseif ($language_redirect_decision['reason'] === 'fallback') {
            $language_redirect_sentence = lang(array(
                'string' => 'Your browser asks for {var:1}, none of which the site is served in: you would be sent to the fallback, {var:2}.',
                'vars'   => array($language_redirect_tags, $language_redirect_label)));
        } else {
            $language_redirect_sentence = lang(array(
                'string' => 'Your browser asks for {var:1}: you would be sent to {var:2}.',
                'vars'   => array($language_redirect_tags, $language_redirect_label)));
        }

        $output_language_redirect_check = '
                    <div class="col-12">
                        <div class="pg-text-meta"><i class="bi bi-person-check me-1" aria-hidden="true"></i>' . h($language_redirect_sentence) . '</div>
                    </div>';
    }

    // The switch, then what it does while on: shown while the switch is on
    // (collapse-switcher), posted either way.
    $output_language_redirect = '
                    <div class="col-12">
                        <div class="d-flex align-items-center gap-3">
                            <input value="1"' . ($language_redirect ? ' checked="checked"' : '') . ' class="pg-switch collapse-switcher" type="checkbox" id="language_redirect" name="language_redirect" data-bs-target="#language_redirect_row" aria-describedby="language_redirect_help"/>
                            <label class="pg-text-2" for="language_redirect">' . lang('Send visitors to their language') . '</label>
                        </div>
                        <div class="form-text" id="language_redirect_help">' . lang('The first page of a visit opens in the visitor\'s language when the site is served in it. Search engines and signed-in staff are never redirected.') . '</div>' . (($language_redirect_targets === 0) ? '
                        <div class="form-text fg-emphasis-warning"><i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i>' . lang('The redirect needs a served target language. Add one under Site Languages.') . '</div>' : '') . '
                    </div>
                    <div class="col-12" id="language_redirect_row"' . ($language_redirect ? '' : ' style="display:none"') . '>
                        <div class="row gy-5">
                            <div class="col-12">
                                <fieldset aria-describedby="language_redirect_mode_help"><legend class="form-label pg-field-label">' . lang('What decides the language') . '</legend>' . $output_language_redirect_modes . '
                                    <div class="form-text" id="language_redirect_mode_help">' . lang('The browser\'s languages in their order of preference; the location is the country the visitor is in.') . '</div>
                                </fieldset>
                            </div>
                            <div class="col-12">
                                <fieldset aria-describedby="language_redirect_scope_help"><legend class="form-label pg-field-label">' . lang('Pages that are redirected') . '</legend>' . $output_language_redirect_scopes . '
                                    <div class="form-text" id="language_redirect_scope_help">' . lang('The home page only is recommended: a link to any other page opens that page as it was shared.') . '</div>' . ($language_redirect_home_idle ? '
                                    <div class="form-text fg-emphasis-warning"><i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i>' . lang('The home page is not drawn from a design, so it has no other language and nobody is redirected from it. Choose Every page of a design, or draw the home page in the Page Design Studio.') . '</div>' : '') . '
                                </fieldset>
                            </div>
                            <div class="col-12">
                                <div class="pg-f-md">
                                    <label for="language_redirect_fallback" class="form-label">' . lang('Fallback language') . '</label>
                                    <select name="language_redirect_fallback" id="language_redirect_fallback" class="form-control" aria-describedby="language_redirect_fallback_help">' . $output_language_redirect_fallbacks . '</select>
                                    <div class="form-text" id="language_redirect_fallback_help">' . lang('For a visitor whose languages the site is not served in.') . '</div>
                                </div>
                            </div>
                        </div>
                    </div>' . $output_language_redirect_check . '
                    <div class="col-12">' . pg_geo_settings_lead(lang('When the location decides, the redirect finds it through Cloudflare or the location database.')) . '
                    </div>';
}

$languages_parts['language-redirect'] = array('html' => '
    <div id="pgset-language-redirect" class="pg-set-card">
        <div class="card">
            <div class="card-header bg-reset border-0 pg-title-section">
                ' . lang('Automatic language redirect') . '
            </div>
            <div class="card-body">
                <div class="row gy-5">' . (!empty($language_redirect_ready) ? $output_language_redirect : '
                    <div class="col-12">
                        <div class="alert theme-secondary mb-0 py-3 small">' . lang('These settings arrive with the 2026.4.10 upgrade, which this site has not run yet.') . '</div>
                    </div>') . '
                </div>
            </div>
        </div>
    </div>') + (!empty($language_redirect_ready)
    ? pg_languages_fold_redirect(!empty($language_redirect), $language_redirect_mode, $language_redirect_scope, $language_redirect_targets, $language_redirect_home_designed)
    : pg_languages_fold_not_ready());

// ── Translation engines ──

// The Google Cloud Translation key is typed on its page of Connections; this
// card shows the connection and leads there.
$translation_google_url = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/' . pg_connections_lead_url('google_translate', 'languages', 'pgset-translation-engines');

// The other engines as value rows: each says how it runs, or what it waits
// for, with Ready or Not ready.
$output_translation_engine_rows = '';

foreach (($translation_settings_ready ? pg_languages_engine_rows(pg_tr_engines()) : array()) as $translation_engine_row) {
    $output_translation_engine_rows .= '
                            <div class="pg-value-row">
                                <span class="pg-icon-tile pg-tone-' . $translation_engine_row['tone'] . '" aria-hidden="true"><i class="bi ' . $translation_engine_row['icon'] . '"></i></span>
                                <span class="pg-value-row-text"><span class="pg-value-row-name">' . h($translation_engine_row['name']) . '</span><span class="pg-value-row-line">' . h($translation_engine_row['line']) . '</span></span>
                                <span class="pg-pill ' . ($translation_engine_row['ready'] ? 'pg-tone-teal' : 'pg-tone-gray') . '">' . h($translation_engine_row['ready'] ? lang('Ready') : lang('Not ready')) . '</span>
                            </div>';
}

$output_translation_engines_card = '
                    <div class="col-12">
                        <div class="pg-card-inner connections-list">
                        <div class="pg-card-inner-row connections-row" id="pgsub-google-translate">
                            <span class="pg-icon-tile pg-icon-tile-lg pg-tone-blue" aria-hidden="true"><i class="bi bi-google"></i></span>
                            <span class="connections-row-main">
                                <span class="connections-row-name" lang="en">Google Cloud Translation</span>
                                <span class="pg-text-meta d-block">' . h($translation_google_key_stored
                                    ? lang('The languages set to Google Cloud Translation are translated with your own key. It is kept on Google Cloud Translation\'s page of Connections.')
                                    : lang('Google Cloud Translation needs your own key from the Google Cloud console. The key is set on Google Cloud Translation\'s page of Connections.')) . '</span>
                            </span>
                            <span class="connections-row-side flex-wrap">' . ($translation_google_key_stored
                                ? '<span class="pg-pill pg-tone-teal">' . h(lang('Connected')) . '</span>'
                                : '<span class="pg-pill pg-tone-gray">' . h(lang('Not connected')) . '</span>') . '
                                <a class="pg-button pg-button-quiet pg-button-sm" href="' . h($translation_google_url) . '">' . h($translation_google_key_stored ? lang('Manage in Connections') : lang('Connect in Connections')) . '</a>
                            </span>
                        </div>
                        </div>
                    </div>' . (($output_translation_engine_rows !== '') ? '
                    <div class="col-12">
                        <div class="pg-card-inner">' . $output_translation_engine_rows . '
                        </div>
                        <details class="mt-3">
                            <summary class="pg-text-2">' . h(lang('Where the browser shows its translation packs')) . '</summary>' . pg_tr_browser_pages_html() . '
                        </details>
                    </div>' : '') . '
                    <div class="col-12">
                        <div class="d-flex align-items-center gap-3">
                            <input value="1"' . (($translation_attribution === 1) ? ' checked="checked"' : '') . ' class="pg-switch" type="checkbox" id="translation_attribution" name="translation_attribution" aria-describedby="translation_attribution_help"/>
                            <label class="pg-text-2" for="translation_attribution">' . lang('Show the "powered by Google Translate" attribution on pages with unreviewed Google output') . '</label>
                        </div>
                        <div class="form-text" id="translation_attribution_help">' . lang('The Google Cloud terms ask for it wherever unmodified Google output is published; a reviewed text no longer counts.') . ' ' . lang('Google also asks for its warranty disclaimer on your site: put it on your own terms page, the software does not print it.') . '
                            <a href="https://docs.cloud.google.com/translate/attribution" target="_blank" rel="noopener noreferrer">' . h(lang('Open Google\'s page with the wording')) . ' <i class="bi bi-box-arrow-up-right" aria-hidden="true"></i></a></div>
                    </div>
                    <div class="col-12">
                        <label for="translation_style_note" class="form-label">' . lang('Style note for the AI engines') . '</label>
                        <textarea name="translation_style_note" id="translation_style_note" class="form-control" rows="3" maxlength="2000" aria-describedby="translation_style_note_help">' . h($translation_style_note) . '</textarea>
                        <div class="form-text" id="translation_style_note_help">' . lang('Given to the AI engines with every text, and to Write with AI: the tone, the form of address, the terms to keep.') . '</div>
                    </div>';

// The engines a language can be set to that can run now, by name; By hand
// is no engine to wait for.
$translation_fold_ready = array();

if ($translation_settings_ready) {
    foreach (pg_tr_engine_options() as $translation_engine_key => $translation_engine_label) {
        $translation_engine_spec = pg_tr_engine($translation_engine_key);

        if (($translation_engine_key !== 'manual') && $translation_engine_spec && !empty($translation_engine_spec['ready'])) {
            $translation_fold_ready[] = $translation_engine_label;
        }
    }
}

$languages_parts['translation-engines'] = array('html' => '
    <div id="pgset-translation-engines" class="pg-set-card">
        <div class="card">
            <div class="card-header bg-reset border-0 pg-title-section">
                ' . lang('Translation engines') . '
            </div>
            <div class="card-body">
                <div class="row gy-5">' . ($translation_settings_ready ? $output_translation_engines_card : $output_translation_not_ready) . '
                </div>
            </div>
        </div>
    </div>') + ($translation_settings_ready
    ? pg_languages_fold_engines($translation_fold_ready, !empty($translation_google_key_stored))
    : pg_languages_fold_not_ready());

// ── The rows ──
$languages_rows = array();

foreach (pg_languages_fold_order() as $languages_key) {
    if (isset($languages_parts[$languages_key])) {
        $languages_rows[] = array('key' => $languages_key) + pg_languages_fold_face($languages_key) + $languages_parts[$languages_key];
    }
}

$pg_settings_cards[] = pg_settings_fold($languages_rows);
