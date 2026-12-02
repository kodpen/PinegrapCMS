<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Site search card: the searches made on the site in the period and
 * those that found nothing, then a few terms: the most searched first, then
 * the ones that found nothing most often, marked. The figures are the
 * Visitors overview's Site Search section's (pg_site_search_figures(),
 * site_search_daily), read for the card's period with five terms of each
 * list; the foot opens that section for the same period.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_DASHBOARD_V2')) {
    exit;
}

/**
 * How many terms the card lists.
 */
if (!defined('PG_DASHBOARD_V2_SITESEARCH_ROWS')) {
    define('PG_DASHBOARD_V2_SITESEARCH_ROWS', 5);
}

/**
 * How many of them are the most searched before the ones that found nothing
 * take their turn.
 */
if (!defined('PG_DASHBOARD_V2_SITESEARCH_TOP')) {
    define('PG_DASHBOARD_V2_SITESEARCH_TOP', 3);
}

/**
 * The card's terms, at most PG_DASHBOARD_V2_SITESEARCH_ROWS: the most
 * searched first (PG_DASHBOARD_V2_SITESEARCH_TOP of them), then the terms
 * that found nothing most often and are not listed yet, then the next most
 * searched while there is room. A term is marked "nothing" when it comes
 * from the second list, or when every search of it found nothing. Pure.
 *
 * @param array[] $top  pg_site_search_figures()['top']
 * @param array[] $zero pg_site_search_figures()['zero']
 * @return array[] term, searches, nothing
 */
function pg_dashboard_v2_sitesearch_rows(array $top, array $zero)
{
    $out = array();
    $add = function ($row, $nothing) use (&$out) {
        $term = (string) $row['term'];

        if (($term === '') || isset($out[$term]) || (count($out) >= PG_DASHBOARD_V2_SITESEARCH_ROWS)) {
            return;
        }

        $searches = (int) $row['searches'];
        $out[$term] = array(
            'term'     => $term,
            'searches' => $searches,
            'nothing'  => $nothing || (($searches > 0) && ((int) $row['zero_results'] >= $searches)),
        );
    };

    foreach (array_slice($top, 0, PG_DASHBOARD_V2_SITESEARCH_TOP) as $row) {
        $add($row, false);
    }

    foreach ($zero as $row) {
        $add($row, true);
    }

    foreach (array_slice($top, PG_DASHBOARD_V2_SITESEARCH_TOP) as $row) {
        $add($row, false);
    }

    return array_values($out);
}

/**
 * The first and last day (Y-m-d) of the card's period, and the Visitors
 * overview's preset that shows the same days. Pure.
 *
 * @param int $period index of pg_dashboard_v2_periods()
 * @param int $now
 * @return array from, to, preset
 */
function pg_dashboard_v2_sitesearch_window($period, $now)
{
    $days = array(0 => 1, 1 => 7, 2 => 30);
    $presets = array(0 => 'today', 1 => '7d', 2 => '30d');
    $period = isset($days[$period]) ? (int) $period : 1;

    return array(
        'from'   => pg_site_search_period_start($days[$period], $now),
        'to'     => date('Y-m-d', $now),
        'preset' => $presets[$period],
    );
}

function pg_dashboard_v2_card_sitesearch($user, $period, $compare)
{
    if (!pg_dashboard_v2_gate('sitesearch', $user)) {
        return array('status' => 'denied');
    }

    $window = pg_dashboard_v2_sitesearch_window($period, time());
    $figures = pg_site_search_figures($window['from'], $window['to'], PG_DASHBOARD_V2_SITESEARCH_ROWS);
    $rows = array();

    foreach (pg_dashboard_v2_sitesearch_rows($figures['top'], $figures['zero']) as $row) {
        $rows[] = array(
            'text'    => $row['term'],
            'value'   => pg_format_number($row['searches'], 0),
            'nothing' => $row['nothing'],
            'label'   => lang(array('string' => '{var:1} searches', 'vars' => array(pg_format_number($row['searches'], 0)))),
        );
    }

    return array('status' => 'success', 'data' => array(
        'tiles' => array(
            array('label' => lang('Searches'), 'text' => pg_format_number((int) $figures['summary']['searches'], 0)),
            array('label' => lang('Found nothing'), 'text' => pg_format_number((int) $figures['summary']['zero_results'], 0)),
        ),
        'rows_title' => lang('Most searched terms'),
        'rows'       => $rows,
        'nothing'    => lang('Found nothing'),
        'none'       => lang('Nobody searched the site in this period.'),
        'url'        => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/visitors.php?p=' . $window['preset'] . '#site_search',
        'link'       => lang('Site search'),
    ));
}
