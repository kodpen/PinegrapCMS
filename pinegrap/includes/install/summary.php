<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The installer's Summary step: the choices as rows, each with Change that
 * returns to its step (a restored backup in place of the design and without
 * a country), the currency and the time zone the country brings, the
 * notice that the tables are reset, the problem report's question, the one
 * about an existing site, and the foot that takes the primary Install. The run's progress and
 * result are put under it by the page (#pg_run_area).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// One choice: an icon tile, its name, the value the script fills in, and
// Change, which opens step $step; step 0 is a value nothing on the screen
// changes by itself, without the button.
function pg_install_ui_summary_row($id, $step, $tone, $icon, $name, $hidden = false)
{
    return '<div class="pg-value-row' . ($hidden ? ' d-none' : '') . '" id="' . h($id) . '_row">'
        . '<span class="pg-icon-tile pg-tone-' . h($tone) . '" aria-hidden="true"><i class="bi ' . h($icon) . '"></i></span>'
        . '<span class="pg-value-row-text"><span class="pg-value-row-name">' . h($name) . '</span><span class="pg-value-row-line" id="' . h($id) . '">-</span></span>'
        . (($step > 0) ? '<button type="button" class="pg-button pg-button-quiet pg-button-sm pg-install-change" data-step="' . (int) $step . '" aria-label="' . h(lang('Change') . ': ' . $name) . '">' . h(lang('Change')) . '</button>' : '')
        . '</div>';
}

// $reinstall is the existing site's question, $run the progress area, $report
// the problem report's question (pg_install_problem_report_html()).
function pg_install_ui_summary_step($reinstall, $run, $report = '')
{
    $body = '<div class="pg-card-inner pg-install-review">'
        . pg_install_ui_summary_row('pg_review_language', 1, 'blue', 'bi-translate', lang('Language'))
        . pg_install_ui_summary_row('pg_review_country', 1, 'blue', 'bi-geo-alt', lang('Country'), true)
        . pg_install_ui_summary_row('pg_review_currency', 0, 'blue', 'bi-cash-coin', lang('Currency'), true)
        . pg_install_ui_summary_row('pg_review_timezone', 0, 'blue', 'bi-clock', lang('Time zone'), true)
        . pg_install_ui_summary_row('pg_review_database', 2, 'violet', 'bi-database', lang('Database'))
        . pg_install_ui_summary_row('pg_review_admin', 3, 'teal', 'bi-person', lang('Administrator'))
        . pg_install_ui_summary_row('pg_review_design', 4, 'amber', 'bi-palette', lang('Design'))
        . pg_install_ui_summary_row('pg_review_backup', 1, 'gray', 'bi-folder2-open', lang('Restored backup'), true)
        . '</div>'
        . '<p class="pg-field-help d-none" id="pg_review_currency_note" data-codes="' . h(implode(' ', pg_currency_thousandths_codes())) . '">' . h(pg_currency_thousandths_note()) . '</p>'
        . '<p class="pg-field-help pg-install-reset-note"><i class="bi bi-exclamation-triangle" aria-hidden="true"></i> ' . h(lang('The installation resets the Pinegrap tables in the database that you entered. If you are restoring an existing site, it is recommended that you make a backup first.')) . '</p>'
        . $report
        . $reinstall
        . '<div class="d-none" id="pg_design_prepare"></div>';

    return pg_install_ui_panel(5, lang('Summary'), lang('Everything is ready. Please do not close this window while the installation runs.'), $body, pg_install_ui_foot(true, false, 'pg_install_actions') . $run);
}
