<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Google Search card: clicks, impressions, click rate and average
 * position over the period with their change against the period before,
 * and the queries that brought the most clicks. Read from the figures the
 * Search Console job downloads (includes/fn/search_console.php), the ones
 * widget 31 reads; Google publishes them two or three days late, so the
 * period ends on the last day with figures, not today.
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
 * The days a period index covers: the last day with figures, 7 or 28 days
 * (Search Console's own spans).
 *
 * @param int $period
 * @return int
 */
function pg_dashboard_v2_gsearch_days($period)
{
    $days = array(0 => 1, 1 => 7, 2 => 28);

    return $days[(int) $period] ?? 7;
}

/**
 * The card's link to the Search Console screen on the card's span: the
 * screen offers 7, 28 and 90 days, so the latest day alone opens the 7 days
 * that end on it.
 *
 * @param int $period
 * @return string
 */
function pg_dashboard_v2_gsearch_url($period)
{
    return 'search_console.php?days=' . ((pg_dashboard_v2_gsearch_days($period) === 28) ? 28 : 7);
}

/**
 * The change of an average position, in places as every screen words it
 * (pg_gsc_position_change()): a smaller position is better, so the tone is
 * the other way round from a count; null without one to compare.
 *
 * @param float $now
 * @param float $before
 * @return array|null text, tone
 */
function pg_dashboard_v2_position_change($now, $before)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/search_console.php');

    $change = pg_gsc_position_change($now, $before);

    if ($change === null) {
        return null;
    }

    return array(
        'tone' => ($change['good'] === null) ? '' : ($change['good'] ? 'good' : 'bad'),
        'text' => $change['text'],
    );
}

/**
 * The span under the tiles: one date for the latest day alone, else the
 * first and the last day.
 *
 * @param array $range from, to (Y-m-d), as pg_gsc_period() gives them
 * @return string
 */
function pg_dashboard_v2_gsearch_range($range)
{
    $to = prepare_form_data_for_output($range['to'], 'date', false);

    if ($range['from'] === $range['to']) {
        return $to;
    }

    return prepare_form_data_for_output($range['from'], 'date', false) . ' – ' . $to;
}

/**
 * The change notes of the four tiles, the click rate's in percent as on the
 * Search Console screen. $before is
 * null when the download does not reach back to the period before: its
 * missing days would count as zero and read as a large growth, so no tile
 * shows a change then.
 *
 * @param array      $now    clicks, impressions, ctr, position
 * @param array|null $before the same, or null when not comparable
 * @return array clicks, impressions, ctr, position: each array|null
 */
function pg_dashboard_v2_gsearch_changes($now, $before)
{
    if (!is_array($before)) {
        return array('clicks' => null, 'impressions' => null, 'ctr' => null, 'position' => null);
    }

    return array(
        'clicks'      => pg_dashboard_v2_change($now['clicks'], $before['clicks']),
        'impressions' => pg_dashboard_v2_change($now['impressions'], $before['impressions']),
        'ctr'         => pg_dashboard_v2_change($now['ctr'], $before['ctr']),
        'position'    => pg_dashboard_v2_position_change($now['position'], $before['position']),
    );
}

function pg_dashboard_v2_card_gsearch($user, $period, $compare)
{
    if (((int) $user['role'] >= 3) && empty($user['manage_visitors'])) {
        return array('status' => 'denied');
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/search_console.php');

    if (!pg_gsc_linked()) {
        return array('status' => 'denied');
    }

    $latest = pg_gsc_latest_day();

    if ($latest === '') {
        return array('status' => 'success', 'data' => array(
            'empty' => lang('No figures yet. Google publishes them two or three days late; the daily job downloads them as they come.'),
        ));
    }

    $range = pg_gsc_period($latest, pg_dashboard_v2_gsearch_days($period));
    $now = pg_gsc_totals($range['from'], $range['to']);
    // Days never downloaded would count as zero, so the period before is
    // compared with only when the download reaches back to its start.
    $before = pg_gsc_comparable(pg_gsc_oldest_day(), $range['previous_from'])
        ? pg_gsc_totals($range['previous_from'], $range['previous_to'])
        : null;
    $changes = pg_dashboard_v2_gsearch_changes($now, $before);

    $tile = function ($label, $text, $change) {
        return array(
            'label' => $label,
            'text'  => $text,
            'note'  => $change ? $change['text'] : '',
            'tone'  => $change ? $change['tone'] : '',
        );
    };

    $tiles = array(
        $tile(lang('Clicks'), pg_format_number($now['clicks'], 0), $changes['clicks']),
        $tile(lang('Impressions'), pg_format_number($now['impressions'], 0), $changes['impressions']),
        $tile(lang('Click rate'), lang(array('string' => '{var:1}%', 'vars' => pg_format_number($now['ctr'] * 100, 1))), $changes['ctr']),
        $tile(lang('Average position'), ($now['impressions'] > 0) ? pg_format_number($now['position'], 1) : '–', $changes['position']),
    );

    $rows = array();

    foreach (pg_gsc_top('query', $range['from'], $range['to'], 3) as $query) {
        $rows[] = array(
            'text'  => (string) $query['name'],
            'note'  => lang(array('string' => 'Average position {var:1}', 'vars' => pg_format_number($query['position'], 1))),
            'value' => lang(array('string' => '{var:1} clicks', 'vars' => pg_format_number($query['clicks'], 0))),
        );
    }

    return array('status' => 'success', 'data' => array(
        'tiles'      => $tiles,
        'range'      => pg_dashboard_v2_gsearch_range($range),
        'rows_title' => lang('Top searches'),
        'rows'       => $rows,
        'none'       => lang('No search brought a click in this period.'),
        'url'        => pg_dashboard_v2_gsearch_url($period),
        'link'       => lang('Google Search Console'),
    ));
}
