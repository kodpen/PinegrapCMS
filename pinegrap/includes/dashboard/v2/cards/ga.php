<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Google Analytics card: active users, sessions, engagement rate and
 * views with their change against the 28 days before, and the traffic
 * sources as one stacked bar, and the Top pages part (off at first) under
 * it. Read from the report the hourly reading keeps
 * (pg_ga_state()), the one widget 32 shows; that report always covers 28
 * days, so the card has no period of its own.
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
 * Traffic sources as shares of one bar: the first $keep sources by
 * sessions and the rest folded into one "other" part. Shares are whole
 * percentages that add up to 100 (the largest remainder takes the
 * rounding). The kept report lists only the first sources, so the
 * period's sessions they leave out go into "other" too: a share is of every
 * session, not of the listed ones.
 *
 * @param array  $sources rows of name and value
 * @param int    $keep
 * @param string $other   the folded part's name
 * @param int    $all     every session of the period, or 0 when unknown
 * @return array rows of name, value, share
 */
function pg_dashboard_v2_source_shares($sources, $keep, $other, $all = 0)
{
    $rows = array();
    $rest = 0;
    $total = 0;

    foreach ((array) $sources as $i => $source) {
        $value = max(0, (int) ($source['value'] ?? 0));
        $total += $value;

        if (count($rows) < $keep) {
            $rows[] = array('name' => (string) ($source['name'] ?? ''), 'value' => $value);
        } else {
            $rest += $value;
        }
    }

    if ((int) $all > $total) {
        $rest += (int) $all - $total;
        $total = (int) $all;
    }

    if ($rest > 0) {
        $rows[] = array('name' => $other, 'value' => $rest);
    }

    if ($total <= 0) {
        return array();
    }

    $given = 0;
    $remainders = array();

    foreach ($rows as $i => $row) {
        $exact = ($row['value'] * 100) / $total;
        $rows[$i]['share'] = (int) floor($exact);
        $given += $rows[$i]['share'];
        $remainders[$i] = $exact - floor($exact);
    }

    arsort($remainders);

    foreach (array_keys($remainders) as $i) {
        if ($given >= 100) {
            break;
        }
        $rows[$i]['share']++;
        $given++;
    }

    return $rows;
}

/**
 * The engagement rate's change in points, rounded to one decimal, with its
 * tone. Each wording is its own lang() key.
 *
 * @param float $change points, the reading minus the one before
 * @return array tone (good, bad or ''), text
 */
function pg_dashboard_v2_ga_rate_note($change)
{
    $moved = round((float) $change, 1);

    if ($moved > 0) {
        return array('tone' => 'good', 'text' => lang(array('string' => 'up {var:1} points', 'vars' => pg_format_number($moved, 1))));
    }

    if ($moved < 0) {
        return array('tone' => 'bad', 'text' => lang(array('string' => 'down {var:1} points', 'vars' => pg_format_number(abs($moved), 1))));
    }

    return array('tone' => '', 'text' => lang('no change'));
}

/**
 * The Top pages part: the first five pages of the kept report, as Google
 * ranked them by views, each with its views. With none, the line widget 32
 * draws. Pure.
 *
 * @param array $pages the report's pages, rows of name and value
 * @return array title, aside, rows (text, value), none
 */
function pg_dashboard_v2_ga_pages($pages)
{
    $rows = array();

    foreach (array_slice(array_values((array) $pages), 0, 5) as $page) {
        $rows[] = array(
            'text'  => (string) ($page['name'] ?? ''),
            'value' => pg_format_number(max(0, (int) ($page['value'] ?? 0)), 0),
        );
    }

    return array(
        'title' => lang('Top pages'),
        'aside' => lang('Views'),
        'rows'  => $rows,
        'none'  => $rows ? '' : lang('Nothing counted in these 28 days.'),
    );
}

function pg_dashboard_v2_card_ga($user, $period, $compare, $parts = array())
{
    if (((int) $user['role'] >= 3) && empty($user['manage_visitors'])) {
        return array('status' => 'denied');
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/google_analytics.php');

    $state = pg_ga_state();

    if (!pg_ga_linked($state)) {
        return array('status' => 'denied');
    }

    $report = $state['report'];

    // Said at once when the Google account was disconnected since the last
    // reading: its figures are no longer current.
    $failure = pg_ga_failure_text($state, is_array(pg_ga_connection($state)));

    if (!$report) {
        return array('status' => 'success', 'data' => array(
            'empty' => ($failure !== '')
                ? $failure
                : lang('No figures yet. They are read from Google Analytics within the hour.'),
        ));
    }

    $labels = array(
        'activeUsers'     => lang('Active Users'),
        'sessions'        => lang('Sessions'),
        'engagementRate'  => lang('Engagement rate'),
        'screenPageViews' => lang('Views'),
    );

    $figures = pg_ga_card_figures($report);
    $tiles = array();

    foreach ($labels as $metric => $label) {
        if (!isset($figures[$metric])) {
            continue;
        }

        $figure = $figures[$metric];
        $note = '';
        $tone = '';

        if ($figure['kind'] === 'rate') {
            $text = lang(array('string' => '{var:1}%', 'vars' => pg_format_number($figure['value'], 1)));

            if ($figure['change'] !== null) {
                $rate = pg_dashboard_v2_ga_rate_note($figure['change']);
                $note = $rate['text'];
                $tone = $rate['tone'];
            }
        } else {
            $text = pg_format_number($figure['value'], 0);

            if ($figure['change'] !== null) {
                $pct = (int) round((float) $figure['change'] * 100);
                $tone = ($pct > 0) ? 'good' : (($pct < 0) ? 'bad' : '');
                $shown = pg_format_number(abs($pct), 0);
                $note = ($pct === 0) ? lang('no change') : (($pct > 0)
                    ? lang(array('string' => 'up {var:1}%', 'vars' => $shown))
                    : lang(array('string' => 'down {var:1}%', 'vars' => $shown)));
            }
        }

        $tiles[] = array('label' => $label, 'text' => $text, 'note' => $note, 'tone' => $tone);
    }

    $shares = array();

    foreach (pg_dashboard_v2_source_shares($report['sources'], 3, lang('Other'), (int) ($report['now']['sessions'] ?? 0)) as $row) {
        $shares[] = array(
            'text'  => $row['name'],
            'share' => $row['share'],
            'note'  => lang(array('string' => '{var:1}%', 'vars' => pg_format_number($row['share'], 0))),
        );
    }

    $data = array(
        'tiles'         => $tiles,
        'range'         => prepare_form_data_for_output($report['from'], 'date', false) . ' – ' . prepare_form_data_for_output($report['to'], 'date', false),
        'sources_title' => lang('Traffic sources'),
        'sources'       => $shares,
        'url'           => ((int) $user['role'] < 3) ? 'connections.php?service=google_analytics' : '',
        'link'          => (string) $state['property_name'],
        // The last reading failed: the figures above are from the one before.
        'failed'        => $failure,
    );

    // The Top pages part reads the same kept report: no request to Google.
    if (!empty($parts['pages'])) {
        $data['pages'] = pg_dashboard_v2_ga_pages($report['pages'] ?? array());
    }

    return array('status' => 'success', 'data' => $data);
}
