<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The installer's first step: the languages as choice tiles (the one the
 * screen starts with first and chosen), the country a new site starts in
 * with one line that says what it brings, the server's checks as one green
 * line or the failing checks open, and the quiet way to restore a backup
 * instead, which asks no country. The tiles set the posted
 * default_software_language.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The languages in tile order: the chosen one first, the others as listed.
function pg_install_ui_language_order($languages, $chosen)
{
    $chosen = (string) $chosen;

    if (!isset($languages[$chosen])) {
        return $languages;
    }

    return array($chosen => $languages[$chosen]) + $languages;
}

// The server checks that need the person: a warning or an error, in order.
function pg_install_ui_failing_checks($checks)
{
    $failing = array();

    foreach ($checks as $check) {
        if (isset($check['state']) && ($check['state'] !== 'ok')) {
            $failing[] = $check;
        }
    }

    return $failing;
}

function pg_install_ui_check_rows($checks)
{
    $rows = '';

    foreach ($checks as $check) {
        $state = isset($check['state']) ? (string) $check['state'] : 'ok';
        $icon = 'bi-check-circle-fill';

        if ($state === 'warning') {
            $icon = 'bi-exclamation-triangle-fill';
        } elseif ($state === 'error') {
            $icon = 'bi-x-circle-fill';
        }

        $detail = (isset($check['detail']) && ((string) $check['detail'] !== '')) ? '<div class="pg-field-help">' . h($check['detail']) . '</div>' : '';

        $rows .= '<li class="pg-install-check pg-install-check-' . h($state) . '">'
            . '<i class="bi ' . $icon . '" aria-hidden="true"></i>'
            . '<div class="pg-install-check-text"><span>' . h($check['label']) . '</span>' . $detail . '</div>'
            . '<span class="pg-text-meta">' . h($check['value']) . '</span>'
            . '</li>';
    }

    return '<ul class="pg-install-check-list">' . $rows . '</ul>';
}

// All passing: one green line that opens the list. Some failing: those open,
// each with what to do, and the whole list folded under them.
function pg_install_ui_checks($checks)
{
    $failing = pg_install_ui_failing_checks($checks);

    if (count($failing) === 0) {
        return '<details class="pg-install-checks pg-install-checks-ready">'
            . '<summary><i class="bi bi-check-circle-fill" aria-hidden="true"></i>' . h(lang('This server is ready')) . '</summary>'
            . pg_install_ui_check_rows($checks)
            . '</details>';
    }

    return '<div class="pg-install-checks pg-install-checks-failing" role="group" aria-labelledby="pg_install_checks_heading">'
        . '<div class="pg-group-label" id="pg_install_checks_heading">' . h(lang(array('string' => 'The server needs attention: {var:1}', 'vars' => count($failing)))) . '</div>'
        . pg_install_ui_check_rows($failing)
        . '<details><summary>' . h(lang('All server checks')) . '</summary>' . pg_install_ui_check_rows($checks) . '</details>'
        . '</div>';
}

// The country of a new site: a select named and ordered in the chosen
// language, the quiet line under it, its fault line, the browser's time zone
// (filled by the script) and what the script needs to follow the select.
// $page is pg_install_country_page(); $shown is false for a backup, $error a
// fault the server found. Without a script the line cannot follow the select,
// so it says which country it is about.
function pg_install_ui_country_field($page, $shown, $error = '')
{
    $options = '';

    foreach ($page['names'][$page['language']] as $pair) {
        list($code, $name) = $pair;
        $selected = ($code === $page['country']);

        if ($selected) {
            $about = $name;
        }

        $options .= '<option value="' . h($code) . '"' . ($selected ? ' selected' : '') . '>' . h($name) . '</option>';
    }

    $error = (string) $error;

    return '<div class="pg-install-field' . ($shown ? '' : ' d-none') . '" id="pg_country_row">'
        . '<label class="pg-field-label" for="install_country">' . h(lang('Country')) . '</label>'
        . '<select class="pg-input" name="install_country" id="install_country" autocomplete="off" aria-describedby="install_country_help install_country_error"' . (($error !== '') ? ' aria-invalid="true"' : '') . '>' . $options . '</select>'
        . '<div class="pg-field-help" id="install_country_help" role="status"><noscript>' . h($about) . ': </noscript><span id="pg_country_line">' . h(pg_install_country_line($page, $page['places'], $page['country'])) . '</span></div>'
        . '<div class="pg-field-help pg-field-error" id="install_country_error"' . (($error !== '') ? '' : ' hidden') . '>' . h($error) . '</div>'
        . '<input type="hidden" name="install_timezone" id="install_timezone" value="">'
        . '<script type="application/json" id="pg_country_data">' . json_encode($page, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . '</script>'
        . '</div>';
}

// $country is pg_install_ui_country_field(). $sources is the restore way as the page builds it (the unfinished restore
// notice, the backup rows, the upload area); $restore_open shows it at once
// (a backup chosen, an unfinished restore, or no new site to install).
function pg_install_ui_language_step($args)
{
    $languages = pg_install_ui_language_order($args['languages'], $args['chosen']);
    $tiles = '';

    foreach ($languages as $code => $name) {
        $id = 'pg_language_' . preg_replace('/[^a-z0-9_]/i', '_', (string) $code);
        $checked = ((string) $code === (string) $args['chosen']);

        $tiles .= '<div class="form-field form-field-card">'
            . '<input class="radio" type="radio" name="pg_language_choice" value="' . h($code) . '" id="' . h($id) . '"' . ($checked ? ' checked' : '') . '>'
            . '<label class="pg-start-head" for="' . h($id) . '">'
            . '<span class="pg-icon-tile pg-tone-blue" aria-hidden="true">' . h(strtoupper((string) $code)) . '</span>'
            . '<strong>' . h($name) . '</strong><span class="pg-start-mark" aria-hidden="true"><i class="bi bi-check"></i></span></label>'
            . '</div>';
    }

    $output_restore_toggle = '';

    if ($args['has_new_site']) {
        $output_restore_toggle = '<button type="button" class="pg-button pg-button-ghost pg-button-sm pg-install-restore-toggle" id="pg_restore_toggle" aria-controls="pg_restore_way" aria-expanded="' . ($args['restore_open'] ? 'true' : 'false') . '"'
            . ' data-pg-closed="' . h(lang('Restore a backup instead')) . '" data-pg-open="' . h(lang('Install a new site instead')) . '">'
            . '<i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i><span>' . h($args['restore_open'] ? lang('Install a new site instead') : lang('Restore a backup instead')) . '</span></button>';
    }

    $body = '<fieldset class="pg-install-languages">'
        . '<legend class="visually-hidden">' . h(lang('Language')) . '</legend>'
        . '<div class="pg-start pg-start-choice">' . $tiles . '</div>'
        . '</fieldset>'
        . $args['hidden']
        . '<div class="pg-install-field-error-line pg-field-help pg-field-error" id="default_software_language_error" hidden></div>'
        . $args['country']
        . pg_install_ui_checks($args['checks'])
        . $output_restore_toggle
        . '<div class="pg-install-restore' . ($args['restore_open'] ? '' : ' d-none') . '" id="pg_restore_way">'
        . $args['sources']
        . '</div>';

    return pg_install_ui_panel(1, lang('Language and country'), lang('The control panel is in this language, and so are the texts of a new site. The country sets its currency and time zone.'), $body, pg_install_ui_foot(false, true));
}
