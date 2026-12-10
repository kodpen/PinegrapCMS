<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The saved visitor reports list (view_visitor_reports.php): its toolbar's
 * Website Analytics button.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * The toolbar button that opens the external analytics address of the
 * Website Analytics URL setting, or '' when it is not an http(s) address:
 * a value kept from before the setting was checked (no scheme, a
 * javascript: address) would be a broken or unsafe link, and the Visitors
 * menu leaves it out the same way.
 *
 * @param mixed $url the setting (STATS_URL)
 * @return string
 */
function pg_visitor_reports_stats_link($url)
{
    if (!is_string($url) || !preg_match('#^https?://#i', trim($url))) {
        return '';
    }

    return '<a class="pg-button pg-button-ghost" href="' . h(trim($url)) . '" target="_blank" rel="noopener noreferrer">'
        . '<i class="bi bi-box-arrow-up-right" aria-hidden="true"></i>' . h(lang('Website Analytics')) . '</a>';
}
