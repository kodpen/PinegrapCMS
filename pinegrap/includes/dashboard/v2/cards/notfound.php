<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Not found (404) card: how many addresses visitors asked for in the
 * last 7 days that nothing answers, and the five asked for most, from the
 * 404 log (not_found_log) with its "Visitors" filter
 * (pg_not_found_log_who_sql()). A row's count is the address's running
 * total, as the log's Requests column shows it, never a count of the week.
 * An address nothing answers yet gets Redirect: the short link screen filled
 * in (pg_not_found_log_redirect_url()), which comes back to the log.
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
 * How many addresses the card lists.
 */
if (!defined('PG_DASHBOARD_V2_NOTFOUND_ROWS')) {
    define('PG_DASHBOARD_V2_NOTFOUND_ROWS', 5);
}

/**
 * The days back an address must have been asked for to be on the card.
 */
if (!defined('PG_DASHBOARD_V2_NOTFOUND_DAYS')) {
    define('PG_DASHBOARD_V2_NOTFOUND_DAYS', 7);
}

/**
 * The card's rows from not_found_log rows, in their order, at most
 * PG_DASHBOARD_V2_NOTFOUND_ROWS: the address as the log shows it ("/name"),
 * the running total in "times" with the search engines' share, and what the
 * row offers: Redirect while nothing answers the address, else what answers
 * it now (pg_not_found_log_answers()). Plain text. Pure.
 *
 * @param array[] $rows    not_found_log rows (path, hit_count, crawler_hits)
 * @param array   $answers pg_not_found_log_answers() of their paths
 * @param string  $base    the panel's address, ending in "/"
 * @param string  $log_url the filtered log the short link screen comes back to
 * @return array[] text, note, redirect, state
 */
function pg_dashboard_v2_notfound_rows(array $rows, array $answers, $base, $log_url)
{
    $states = array(
        'redirect' => lang('Short link'),
        'pattern'  => lang('Wildcard'),
        // A short link has the name, but its page or file was deleted: the
        // address still answers 404, and the log's Edit fixes the link.
        'gone'     => lang('Broken short link'),
        // A short link in the Recycle Bin holds the name: no new one can take
        // it until it is restored or deleted for good.
        'binned'   => lang('In the Recycle Bin'),
        'page'     => lang('A page answers now'),
        'file'     => lang('A file answers now'),
    );
    $out = array();

    foreach (array_slice($rows, 0, PG_DASHBOARD_V2_NOTFOUND_ROWS) as $row) {
        $path = (string) $row['path'];
        $hits = (int) $row['hit_count'];
        $crawlers = (int) $row['crawler_hits'];
        $answer = isset($answers[$path]) ? $answers[$path] : null;

        // An address asked for once reads "1 time".
        $suffix = array(($hits === 1) ? '' : 's');
        $note = ($crawlers > 0)
            ? lang(array('string' => '{var:1} time{suffix:1}, {var:2} from search engines', 'vars' => array(pg_format_number($hits, 0), pg_format_number($crawlers, 0)), 'suffix' => $suffix))
            : lang(array('string' => '{var:1} time{suffix:1}', 'vars' => array(pg_format_number($hits, 0)), 'suffix' => $suffix));

        $out[] = array(
            'text'     => '/' . $path,
            'note'     => $note,
            'redirect' => ($answer === null) ? $base . pg_not_found_log_redirect_url($path, $log_url) : '',
            'state'    => (($answer !== null) && isset($states[$answer['state']])) ? $states[$answer['state']] : '',
        );
    }

    return $out;
}

function pg_dashboard_v2_card_notfound($user, $period, $compare)
{
    if (!pg_dashboard_v2_gate('notfound', $user)) {
        return array('status' => 'denied');
    }

    $now = time();
    $since = max($now - (PG_DASHBOARD_V2_NOTFOUND_DAYS * 86400), pg_not_found_log_since($now));
    $base = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/';
    $log_url = PATH . SOFTWARE_DIRECTORY . '/view_not_found_log.php?who=visitors';

    // The log's own summary read, narrowed to the week: one row per address.
    $addresses = (int) db_value("SELECT COUNT(*) FROM not_found_log WHERE " . pg_not_found_log_where(array('since' => $since, 'who' => 'visitors')));
    $rows = ($addresses > 0) ? db_items(pg_not_found_log_page_sql('hits', $since, null, PG_DASHBOARD_V2_NOTFOUND_ROWS, $now, 'visitors')) : array();
    $answers = $rows ? pg_not_found_log_answers(array_column($rows, 'path')) : array();

    return array('status' => 'success', 'data' => array(
        'figure'   => pg_format_number($addresses, 0),
        'sub'      => lang('addresses asked for in the last 7 days'),
        'rows'     => pg_dashboard_v2_notfound_rows($rows, $answers, $base, $log_url),
        'redirect' => lang('Redirect'),
        'none'     => lang('No visitor asked for a missing address in the last 7 days.'),
        'note'     => lang('Visitors only'),
        'url'      => $base . 'view_not_found_log.php?who=visitors',
        'link'     => lang('404 Log'),
    ));
}
