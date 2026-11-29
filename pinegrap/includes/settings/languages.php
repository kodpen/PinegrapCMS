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
require_once(PG_FUNCTIONS_DIR . '/includes/settings/fold.php');

pg_tr_load();

$output_translation_not_ready = '
                    <div class="col-12">
                        <div class="alert theme-secondary mb-0 py-3 small">' . lang('These settings arrive with the 2026.4.6 upgrade, which this site has not run yet.') . '</div>
                    </div>';

$translation_known = pg_tr_known_languages();
$translation_languages = $translation_settings_ready ? pg_tr_languages(false, true) : array();
$translation_engine_options = pg_tr_engine_options();
$translation_source = ($translation_source_language !== '') ? $translation_source_language : pg_tr_source_language();

// ── Site Languages ──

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
$output_translation_rows = '';

// A switch with its label and description, joined to the settings form.
$translation_switch = function ($translation_name, $field, $id, $label, $checked, $help) use ($translation_joins) {
    return '
                            <div class="col-12">
                                <div class="d-flex align-items-center gap-3">
                                    <input type="checkbox" class="pg-switch" value="1"' . ($checked ? ' checked="checked"' : '') . ' id="' . $id . '" name="' . $translation_name . '[' . $field . ']"' . $translation_joins . ' aria-describedby="' . $id . '_help"/>
                                    <label class="pg-text-2" for="' . $id . '">' . $label . '</label>
                                </div>
                                <div class="form-text" id="' . $id . '_help">' . $help . '</div>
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
    $output_translation_rows .= '
                            <div class="pg-list-row" data-pg-lang-row="' . h($translation_code) . '">
                                <span class="pg-pill pg-tone-gray font-monospace align-self-center">' . h($translation_code) . '</span>
                                <div class="pg-list-row-main">
                                    <div class="pg-list-row-head"><span class="pg-list-row-title">' . h($translation_label) . '</span></div>
                                    <div class="pg-list-row-text" data-pg-lang-line>' . h($translation_line) . '</div>
                                    <div class="pg-list-row-text fg-emphasis-danger d-none" data-pg-lang-removed>' . h(lang('Removed when the settings are saved')) . '</div>
                                </div>
                                <div class="d-flex align-items-center gap-1 align-self-center">
                                    <span class="pg-pill ' . ($translation_served ? 'pg-tone-teal' : 'pg-tone-gray') . '" data-pg-lang-line>' . h($translation_served ? lang('Served') : lang('Not served')) . '</span>
                                    <button type="button" class="pg-button pg-button-quiet pg-button-sm" data-bs-toggle="drawer" data-bs-target="#' . h($translation_drawer) . '" aria-controls="' . h($translation_drawer) . '" aria-label="' . h(lang(array('string' => '{var:1}: {var:2}', 'vars' => array(lang('Edit'), $translation_label)))) . '" data-pg-lang-line><span class="pg-btn-label">' . h(lang('Edit')) . '</span></button>
                                    <button type="button" class="pg-button pg-button-quiet pg-button-sm d-none" data-pg-lang-undo data-pg-lang-removed><span class="pg-btn-label">' . h(lang('Undo')) . '</span></button>
                                </div>
                                <input value="1" class="d-none" type="checkbox" id="tr_remove_' . h($translation_code) . '" name="' . $translation_name . '[remove]" tabindex="-1" aria-hidden="true" data-pg-lang-remove-box data-pg-confirm-ticked="' . h(lang(array('string' => 'The language {var:1} will be removed with all its translations, its update history and its own glossary terms. This cannot be undone.', 'vars' => array($translation_label . ' (' . $translation_code . ')')))) . '" data-pg-confirm-title="' . h(lang('Remove language')) . '" data-pg-confirm-ok="' . h(lang('Remove')) . '"/>
                            </div>';

    $translation_fields = '
                            <div class="row gy-5">' . $translation_switch($translation_name, 'enabled', 'tr_enabled_' . h($translation_code), lang('Served'), $translation_served, lang('A served language is reachable under its address prefix (for example /en/about).')) . ($translation_has_auto ? $translation_switch($translation_name, 'auto_update', 'tr_auto_' . h($translation_code), lang('Translate on save'), ((int) $translation_row['auto_update'] === 1), lang('When a page, form, product, product group or offer is saved, its new and changed texts are sent to this language\'s engine (Pinegrap AI, Claude or Google) on their own. The browser engine and translation by hand need the Translations screen.')) : '') . '
                                <div class="col-12"><h3 class="pg-group-label mb-0">' . lang('Name and address') . '</h3></div>
                                <div class="col-12 md:col-6">
                                    <label class="form-label" for="tr_label_' . h($translation_code) . '">' . lang('Name shown to visitors') . '</label>
                                    <input type="text" class="form-control" id="tr_label_' . h($translation_code) . '" name="' . $translation_name . '[label]"' . $translation_joins . ' value="' . h($translation_label) . '" maxlength="100"/>
                                </div>
                                <div class="col-12 md:col-6">
                                    <label class="form-label" for="tr_prefix_' . h($translation_code) . '">' . lang('Address prefix') . '</label>
                                    <div class="input-group">
                                        <span class="input-group-text">' . h(PATH) . '</span>
                                        <input type="text" class="form-control font-monospace" id="tr_prefix_' . h($translation_code) . '" name="' . $translation_name . '[prefix]"' . $translation_joins . ' value="' . h($translation_prefix) . '" maxlength="16" pattern="[a-z]{2,8}(-[a-z]{2,4})?"/>
                                        <span class="input-group-text">/</span>
                                    </div>
                                </div>
                                <div class="col-12"><h3 class="pg-group-label mb-0">' . lang('Translation') . '</h3></div>
                                <div class="col-12 md:col-6">
                                    <label class="form-label" for="tr_engine_' . h($translation_code) . '">' . lang('Translation engine') . '</label>
                                    <select class="form-control" id="tr_engine_' . h($translation_code) . '" name="' . $translation_name . '[engine]"' . $translation_joins . '>' . $output_translation_engines . '</select>
                                </div>
                                <div class="col-12 md:col-6">
                                    <label class="form-label" for="tr_fallback_' . h($translation_code) . '">' . lang('Fallback engine') . '</label>
                                    <select class="form-control" id="tr_fallback_' . h($translation_code) . '" name="' . $translation_name . '[fallback_engine]"' . $translation_joins . '>' . $output_translation_fallbacks . '</select>
                                </div>
                                <div class="col-12">
                                    <label class="form-label" for="tr_policy_' . h($translation_code) . '">' . lang('Search engines index') . '</label>
                                    <select class="form-control" id="tr_policy_' . h($translation_code) . '" name="' . $translation_name . '[index_policy]"' . $translation_joins . '>' . $output_translation_policies . '</select>
                                </div>
                                <div class="col-12">
                                    <details>
                                        <summary class="form-text">' . lang('Number and date format') . ' · ' . h(($translation_row['locale_number'] !== '') ? $translation_row['locale_number'] : $translation_number_example) . ' · ' . h(($translation_row['locale_date'] !== '') ? $translation_row['locale_date'] : $translation_date_example) . '</summary>
                                        <div class="row gy-5 mt-0">
                                            <div class="col-12 md:col-6">
                                                <label class="form-label" for="tr_number_' . h($translation_code) . '">' . lang('Number format') . '</label>
                                                <input type="text" class="form-control font-monospace" id="tr_number_' . h($translation_code) . '" name="' . $translation_name . '[locale_number]"' . $translation_joins . ' value="' . h($translation_row['locale_number']) . '" maxlength="16" placeholder="' . h($translation_number_example) . '" aria-describedby="tr_formats_hint_' . h($translation_code) . '"/>
                                            </div>
                                            <div class="col-12 md:col-6">
                                                <label class="form-label" for="tr_date_' . h($translation_code) . '">' . lang('Date format') . '</label>
                                                <input type="text" class="form-control font-monospace" id="tr_date_' . h($translation_code) . '" name="' . $translation_name . '[locale_date]"' . $translation_joins . ' value="' . h($translation_row['locale_date']) . '" maxlength="32" placeholder="' . h($translation_date_example) . '" aria-describedby="tr_formats_hint_' . h($translation_code) . '"/>
                                            </div>
                                            <div class="col-12 md:col-6">
                                                <label class="form-label" for="tr_og_' . h($translation_code) . '">og:locale</label>
                                                <input type="text" class="form-control font-monospace" id="tr_og_' . h($translation_code) . '" name="' . $translation_name . '[og_locale]"' . $translation_joins . ' pattern="[a-z]{2,3}_[A-Z]{2,4}" value="' . h($translation_row['og_locale']) . '" maxlength="16" placeholder="' . h($translation_og_example) . '" aria-describedby="tr_formats_hint_' . h($translation_code) . '"/>
                                            </div>
                                            <div class="col-12">
                                                <div class="form-text" id="tr_formats_hint_' . h($translation_code) . '">' . lang('Number: how 1234.56 is written in this language, for example 1.234,56. Date: PHP date letters (j day, n month, Y year; d and m with a leading zero). og:locale: language_COUNTRY, for example tr_TR; any other shape is cleared on save. An empty number or date box uses the language\'s own format.') . '</div>
                                            </div>
                                        </div>
                                    </details>
                                </div>
                                <div class="col-12">
                                    <div class="form-text mt-0">' . lang('Removing a language deletes its translations, its update history and its own glossary terms as well. Turn "Served" off instead to take it off the site for a while.') . '</div>
                                </div>
                            </div>';

    // The foot: "Remove language" marks the language for removal and closes
    // the drawer; nothing is removed before the pane's Save. "Done" closes it.
    $translation_foot = '<button type="button" class="pg-button pg-button-quiet fg-emphasis-danger me-auto" data-pg-lang-remove="' . h($translation_code) . '"' . $translation_close . '>' . h(lang('Remove language')) . '</button>'
        . '<button type="button" class="pg-button pg-button-quiet"' . $translation_close . '>' . h(lang('Done')) . '</button>';

    $pg_settings_modals[] = pg_settings_drawer(
        $translation_drawer,
        h($translation_label),
        $translation_fields,
        $translation_in_dialog,
        $translation_foot,
        h(PATH . $translation_prefix . '/'),
        '',
        '<span class="pg-pill pg-tone-gray font-monospace">' . h($translation_code) . '</span>');
}

$output_translation_rows_have_language = ($output_translation_rows !== '');

if ($output_translation_rows === '') {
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

$output_translation_languages = '
                    <div class="col-12">
                        <div class="pg-f-md">
                            <label for="translation_source_language" class="form-label">' . lang('Source language') . '</label>
                            <select name="translation_source_language" id="translation_source_language" class="form-control">' . $output_translation_source_options . '</select>
                            <div class="form-text">' . lang('The language the pages are written in. It is separate from the panel language and starts out equal to it.') . '</div>
                        </div>
                    </div>
                    <div class="col-12" role="group" aria-labelledby="translation_targets_title">
                        <h3 class="pg-group-label" id="translation_targets_title">' . lang('Target languages') . '</h3>
                        <div>' . $output_translation_rows . '
                        </div>
                    </div>
                    <div class="col-12">
                        <div class="pg-f-md">
                            <label for="translation_add_language" class="form-label">' . lang('Add a language') . '</label>
                            <div class="d-flex flex-wrap align-items-center gap-3">
                                <select name="translation_add_language" id="translation_add_language" class="form-control flex-grow-1 w-auto">' . $output_translation_add_options . '</select>
                                <button type="submit" class="pg-button pg-button-quiet"><i class="bi bi-plus-lg" aria-hidden="true"></i><span class="pg-btn-label">' . h(lang('Add a language')) . '</span></button>
                            </div>
                            <div class="form-text">' . lang('The language is added when the settings are saved. A page, file or short link named like its code or prefix would be shadowed by the language directory, so the save stops and lists them when there are any.') . ' ' . lang('It starts with the browser engine, which needs no key; Claude or another engine can be chosen on its row afterwards.') . '</div>
                        </div>
                    </div>
                    <div class="col-12">
                        <div class="form-text">
                            <i class="bi bi-translate me-1"></i>' . lang(array(
                                'string' => 'The texts themselves are translated and reviewed on the {var:1} screen.',
                                'vars'   => array('<a href="translations.php">' . lang('Translations') . '</a>'))) . '
                        </div>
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

            function mark(row, removed) {
                var box = row.querySelector("[data-pg-lang-remove-box]");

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
            }

            function rowOf(code) {
                var rows = document.querySelectorAll("[data-pg-lang-row]");

                for (var i = 0; i < rows.length; i++) {
                    if (rows[i].getAttribute("data-pg-lang-row") === code) {
                        return rows[i];
                    }
                }

                return null;
            }

            document.addEventListener("click", function (event) {
                var remove = event.target.closest("[data-pg-lang-remove]");
                var undo = event.target.closest("[data-pg-lang-undo]");
                var row = remove ? rowOf(remove.getAttribute("data-pg-lang-remove")) : (undo ? undo.closest("[data-pg-lang-row]") : null);

                if (row) {
                    mark(row, !!remove);
                }
            });

            // A box put back after a refused save shows its row as marked.
            document.addEventListener("change", function (event) {
                var box = event.target.closest ? event.target.closest("[data-pg-lang-remove-box]") : null;

                if (box) {
                    mark(box.closest("[data-pg-lang-row]"), box.checked);
                }
            });
        })();
    </script>';

$languages_parts = array();

$languages_parts['languages'] = array('html' => '
    <div id="pgset-languages" class="pg-set-card">
        <div class="card">
            <div class="card-header bg-reset border-0 d-flex flex-wrap justify-content-between align-items-center gap-3">
                <span class="pg-title-section">' . lang('Site Languages') . '</span>' . ($translation_settings_ready ? '
                <a class="pg-button pg-button-quiet pg-button-sm" href="translations.php"><i class="bi bi-translate" aria-hidden="true"></i>' . lang('Open the Translations screen') . '</a>' : '') . '
            </div>
            <div class="card-body">
                <div class="row gy-5">' . ($translation_settings_ready ? $output_translation_languages : $output_translation_not_ready) . '
                </div>
            </div>
        </div>
    </div>') + ($translation_settings_ready
    ? pg_languages_fold_languages(isset($translation_known[$translation_source]) ? lang($translation_known[$translation_source][0]) : pg_tr_language_label($translation_source), $translation_fold_targets)
    : pg_languages_fold_not_ready());

// ── Automatic Language Redirect ──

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

    $output_language_redirect_modes = '';

    foreach (array(
        'both'     => array(lang('Browser language, then location'), lang('The languages the visitor\'s browser asks for, in their order of preference; when the site is served in none of them, the languages of the country the visitor is in.')),
        'language' => array(lang('Browser language only'), lang('The languages the visitor\'s browser asks for. Where the visitor is plays no part.')),
        'country'  => array(lang('Location only'), lang('The languages of the country the visitor is in, whatever their browser asks for.')),
    ) as $language_redirect_mode_key => $language_redirect_mode_text) {
        $output_language_redirect_modes .= '
                                    <div class="form-field">
                                        <input class="radio" type="radio" name="language_redirect_mode" id="language_redirect_mode_' . $language_redirect_mode_key . '" value="' . $language_redirect_mode_key . '"' . (($language_redirect_mode === $language_redirect_mode_key) ? ' checked="checked"' : '') . '/>
                                        <label class="" for="language_redirect_mode_' . $language_redirect_mode_key . '"><strong>' . h($language_redirect_mode_text[0]) . '</strong></label>
                                        <div class="form-text">' . h($language_redirect_mode_text[1]) . '</div>
                                    </div>';
    }

    $output_language_redirect_scopes = '';

    foreach (array(
        'home' => array(lang('The home page only'), lang('A visitor who opens the site\'s address is sent to the home page in their language. Recommended: a link to any other page opens that page as it was shared.')),
        'all'  => array(lang('Every page of a design'), lang('A visitor who arrives on any page of a design, from a search result or a shared link, is sent to that page in their language.')),
    ) as $language_redirect_scope_key => $language_redirect_scope_text) {
        $output_language_redirect_scopes .= '
                                    <div class="form-field">
                                        <input class="radio" type="radio" name="language_redirect_scope" id="language_redirect_scope_' . $language_redirect_scope_key . '" value="' . $language_redirect_scope_key . '"' . (($language_redirect_scope === $language_redirect_scope_key) ? ' checked="checked"' : '') . '/>
                                        <label class="" for="language_redirect_scope_' . $language_redirect_scope_key . '"><strong>' . h($language_redirect_scope_text[0]) . '</strong></label>
                                        <div class="form-text">' . h($language_redirect_scope_text[1]) . '</div>
                                    </div>';
    }

    // What the operator's own browser would get with the saved settings: the
    // quickest way to see that the redirect reads a visitor right.
    $output_language_redirect_check = '';

    if ($translation_settings_ready && ($language_redirect_targets > 0)) {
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
                        <div class="alert theme-secondary mt-3 mb-0 py-3 small"><i class="bi bi-person-check me-1" aria-hidden="true"></i>' . h($language_redirect_sentence) . '</div>';
    }

    $output_language_redirect = '
                    <div class="col-12">
                        <div class="form-field">' . pg_settings_tile('translate', 'content') . '
                            <div class="switch"><input value="1"' . ($language_redirect ? ' checked="checked"' : '') . ' class="collapse-switcher" type="checkbox" id="language_redirect" name="language_redirect" data-bs-target="#language_redirect_row"/></div>
                            <label class="" for="language_redirect">' . lang('Send visitors to their language') . '</label>
                            <div class="form-text">' . lang('A visitor who arrives on a page in the source language is sent to the same page in their own language, when the site is served in it. Only the first page of a visit is redirected, and only a person\'s browser: search engines, signed-in staff and visitors already moving around the site see the page they asked for. A visitor who changes the language is remembered and not redirected again.') . '</div>
                        </div>' . (($language_redirect_targets === 0) ? '
                        <div class="form-text fg-emphasis-warning"><i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i>' . lang('The redirect needs a served target language. Add one under Site Languages.') . '</div>' : '') . '
                        <div class="collapse popover fade bs-popover-bottom p-0 w-100" id="language_redirect_row">
                            <div class="popover-arrow" style="position: absolute; left: 0px; transform: translate(52px, 0px);"></div>
                            <div class="popover-body">
                                <div class="row gy-5">
                                    <div class="col-12">
                                        <fieldset><legend class="form-label pg-field-label">' . lang('What decides the language') . '</legend>' . $output_language_redirect_modes . '
                                        </fieldset>
                                    </div>
                                    <div class="col-12">
                                        <fieldset><legend class="form-label pg-field-label">' . lang('Pages that are redirected') . '</legend>' . $output_language_redirect_scopes . '
                                        </fieldset>
                                    </div>
                                    <div class="col-12">
                                        <div class="pg-f-md">
                                            <label for="language_redirect_fallback" class="form-label">' . lang('Fallback language') . '</label>
                                            <select name="language_redirect_fallback" id="language_redirect_fallback" class="form-control">' . $output_language_redirect_fallbacks . '</select>
                                            <div class="form-text">' . lang('For a visitor whose languages the site is not served in, for example English for every visitor who does not read the source language. A visitor whose browser and location say nothing stays on the page.') . '</div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>' . $output_language_redirect_check . '
                        <div class="mt-3">' . pg_geo_settings_note() . '
                        </div>
                    </div>';
}

$languages_parts['language-redirect'] = array('html' => '
    <div id="pgset-language-redirect" class="pg-set-card">
        <div class="card">
            <div class="card-header bg-reset border-0 pg-title-section">
                ' . lang('Automatic Language Redirect') . '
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
    ? pg_languages_fold_redirect(!empty($language_redirect), $language_redirect_mode, $language_redirect_scope, $language_redirect_targets)
    : pg_languages_fold_not_ready());

// ── Translation Engines ──

// The Google Cloud Translation key is typed on its page of Connections; this
// card shows the connection and leads there.
$translation_google_url = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/' . pg_connections_lead_url('google_translate', 'languages', 'pgset-translation-engines');

// Whether the two AI engines can run here, in one line each.
$translation_ai_state = '';

if ($translation_settings_ready) {
    foreach (array('ai', 'claude') as $translation_ai_key) {
        $translation_ai_engine = pg_tr_engine($translation_ai_key);

        if ($translation_ai_engine) {
            $translation_ai_state .= '<br/>' . ($translation_ai_engine['ready']
                ? h($translation_ai_engine['label']) . ': <span class="pg-pill pg-tone-teal">' . lang('Ready') . '</span>'
                : h($translation_ai_engine['label']) . ': ' . h($translation_ai_engine['reason']));
        }
    }
}

$output_translation_engines_card = '
                    <div id="pgsub-google-translate" class="col-12">
                        <div class="d-flex flex-column align-items-start gap-2">
                            <div class="d-flex flex-wrap align-items-center gap-3"><span class="fw-semibold">' . h(lang(array('string' => '{var:1} connection', 'vars' => 'Google Cloud Translation'))) . '</span>' . ($translation_google_key_stored
                                ? '<span class="pg-pill pg-tone-teal">' . h(lang('Connected')) . '</span>'
                                : '<span class="pg-pill pg-tone-gray">' . h(lang('Not connected')) . '</span>') . '</div>
                            <div class="form-text mt-0">' . h($translation_google_key_stored
                                ? lang('The languages set to Google Cloud Translation are translated with your own key. It is kept on Google Cloud Translation\'s page of Connections.')
                                : lang('Google Cloud Translation needs your own key from the Google Cloud console. The key is set on Google Cloud Translation\'s page of Connections.')) . '</div>
                            <a class="pg-button pg-button-quiet pg-button-sm" href="' . h($translation_google_url) . '">' . h($translation_google_key_stored ? lang('Manage in Connections') : lang('Connect in Connections')) . '</a>
                        </div>
                    </div>
                    <div class="col-12">
                        <div class="form-field">
                            <div class="switch"><input value="1"' . (($translation_attribution === 1) ? ' checked="checked"' : '') . ' class="" type="checkbox" id="translation_attribution" name="translation_attribution"/></div>
                            <label class="" for="translation_attribution">' . lang('Show the "powered by Google Translate" attribution on pages with unreviewed Google output') . '</label>
                            <div class="form-text">' . lang('The Google Cloud terms ask for the attribution, a machine-translation mark on the page and a disclaimer wherever unmodified Google output is published. A text that has been reviewed and corrected no longer counts as unmodified.') . '</div>
                        </div>
                    </div>
                    <div class="col-12">
                        <label for="translation_style_note" class="form-label">' . lang('Style note for the AI engines') . '</label>
                        <textarea name="translation_style_note" id="translation_style_note" class="form-control" rows="3" maxlength="2000">' . h($translation_style_note) . '</textarea>
                        <div class="form-text">' . lang('Given to the AI engines with every text, and to the AI that drafts a field for Write with AI: the tone, the form of address, the terms to keep. Google and the browser engine do not read it.') . '</div>
                    </div>
                    <div class="col-12">
                        <div class="form-text">
                            <i class="bi bi-browser-chrome me-1"></i>' . lang('The browser engine translates on your own computer with the Chrome Translator API (desktop Chrome 138 or Edge 148 and newer); it runs from the Translations screen and needs no key.') . '
                            ' . pg_tr_browser_pages_html() . '
                        </div>
                    </div>
                    <div class="col-12">
                        <div class="form-text">
                            <i class="bi bi-stars me-1"></i>' . lang('Pinegrap AI and Claude use the connections of the Workspace module: Pinegrap AI the site\'s model connection, Claude the routine set up under Site Settings › Assistants and agents. Both read the style note and the glossary of the Translations screen.') . $translation_ai_state . '
                        </div>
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
                ' . lang('Translation Engines') . '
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
