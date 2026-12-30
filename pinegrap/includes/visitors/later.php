<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The parts of the Visitors overview that come after the page. Over a period
 * with many rows the page draws a waiting frame in the place of a costly
 * section, and a waiting line under the traffic chart for its "Most viewed"
 * lines; assets/js/pg_visitors.src.js then asks for them one after another
 * (visitors.php?later=<part>) and puts them in place. Each request asks the
 * page's own rights again. visitors.php?whole=1 draws everything at once,
 * which is where a browser without scripts is sent.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_VISITORS_SCREEN')) {
    exit;
}

/**
 * The parts that may come later, in the order they are asked for: name =>
 * the table and day column whose rows make it costly, and how many of them a
 * period may hold for the part to be drawn with the page. The speed rows are
 * looked up one by one (a random primary key), so far fewer of them already
 * take a second.
 *
 * @return array
 */
function pg_visitors_later_parts()
{
    $content = array('table' => 'visitor_content_hourly', 'day' => 'stat_date', 'limit' => 100000);

    return array(
        'content' => $content,
        'pages'   => $content,
        'speed'   => array('table' => 'page_vitals_hourly', 'day' => 'day', 'limit' => 10000),
        'traffic' => $content,
    );
}

/**
 * The parts of a period that come after the page, name => address. A table's
 * rows are counted in its day index up to the limit only.
 *
 * @param array         $period  pg_visitor_period()
 * @param array         $request the query of the page
 * @param callable|null $over    array(table, day, limit) => bool; the
 *                               database when null
 * @param string        $tab     the open tab, which the addresses keep
 * @param array|null    $names   the sections drawn, every part when null
 * @return array
 */
function pg_visitors_later(array $period, array $request, $over = null, $tab = 'overview', $names = null)
{
    if (isset($request['whole']) && ($request['whole'] === '1')) {
        return array();
    }

    if ($over === null) {
        $over = function (array $part) use ($period) {
            if (($part['table'] === 'page_vitals_hourly') && !pg_vitals_ready()) {
                return false;
            }

            return (bool) db_value("SELECT 1 FROM " . $part['table']
                . " WHERE " . $part['day'] . " BETWEEN '" . e($period['from']) . "' AND '" . e($period['to']) . "'"
                . " LIMIT 1 OFFSET " . (int) $part['limit']);
        };
    }

    $known = array();
    $later = array();

    foreach (pg_visitors_later_parts() as $name => $part) {
        if (($names !== null) && !in_array($name, $names, true)) {
            continue;
        }

        if (!isset($known[$part['table']])) {
            $known[$part['table']] = (bool) $over($part);
        }

        if ($known[$part['table']]) {
            $later[$name] = pg_visitors_tab_url($tab, pg_visitors_later_query($period, $request)) . '&later=' . $name;
        }
    }

    return $later;
}

/**
 * The query that draws the page as it is asked for: its period and the
 * sections' own choices. Pure.
 *
 * @param array $period
 * @param array $request
 * @return string
 */
function pg_visitors_later_query(array $period, array $request)
{
    $query = pg_visitor_period_query($period);

    foreach (array('speed_device', 'speed_order', 'pages_sort', 'content_kind', 'content_collection', 'content_search', 'content_sort', 'content_page') as $name) {
        if (isset($request[$name]) && is_string($request[$name]) && ($request[$name] !== '')) {
            $query .= '&' . $name . '=' . rawurlencode($request[$name]);
        }
    }

    return $query;
}

/**
 * The frame of a section that comes later.
 *
 * @param string $name  a key of pg_visitors_sections()
 * @param string $title
 * @param string $url   pg_visitors_later()
 * @return string HTML
 */
function pg_visitors_later_frame($name, $title, $url)
{
    return pg_visitors_section($name, $title, pg_visitors_later_wait($name, $url, 'is-section'));
}

/**
 * What stands in a part's place until it is there: the waiting mark of the
 * Design examples screen with its word, and for a browser without scripts a
 * link to the page with everything in it.
 *
 * @param string $name
 * @param string $url   pg_visitors_later()
 * @param string $class
 * @param string $text  the words beside the mark, "Loading…" when ''
 * @return string HTML
 */
function pg_visitors_later_wait($name, $url, $class = '', $text = '')
{
    $whole = str_replace('&later=' . $name, '&whole=1', $url) . '#' . pg_visitors_anchor($name);

    return '<div class="pg-visitors-later' . (($class !== '') ? ' ' . h($class) : '') . '" data-pg-visitors-later="' . h($url) . '" data-part="' . h($name) . '"'
        . ' data-failed="' . h(lang('This part could not be loaded.')) . '" data-again="' . h(lang('Try again')) . '" aria-busy="true">'
        . '<p class="pg-visitors-later-line" data-pg-visitors-wait hidden><span class="spinner-border" aria-hidden="true"></span> ' . h(($text !== '') ? $text : lang('Loading…')) . '</p>'
        . '<noscript><p class="pg-visitors-later-line"><a href="' . h($whole) . '">' . h(lang('Show this section')) . '</a></p></noscript>'
        . '</div>';
}

/**
 * Whether a reader may see the Visitors overview: the rule of
 * validate_visitors_access(), asked without its error page. Pure.
 *
 * @param array $user validate_user()
 * @return bool
 */
function pg_visitors_later_may(array $user)
{
    return ((int) $user['role'] < 3) || ($user['manage_visitors'] == true);
}

/**
 * Refuses a request for a part and ends it.
 *
 * @param string $message
 * @param int    $status
 */
function pg_visitors_later_refuse($message, $status)
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo encode_json(array('status' => 'error', 'message' => $message));
    exit;
}

/**
 * The points of the traffic chart as its series names them (a month is
 * '2026-12' there, not its first day), without reading the figures. Pure.
 *
 * @param array $period pg_visitor_period()
 * @return array
 */
function pg_visitors_later_points(array $period)
{
    return array_keys(pg_visitor_series(array(), $period['from'], $period['to'], $period['grain']));
}

/**
 * Answers one part in JSON and ends the request: 'html' for a section, 'notes'
 * for the lines of the traffic chart. The caller has checked who asks.
 *
 * The session is closed before the reading, or the person's next click would
 * wait for it. A lock of the person's own keeps two such readings from
 * running at once: a page that was left goes on reading for a while.
 *
 * @param mixed $part
 * @param array $period pg_visitor_period()
 * @param array $user   validate_user()
 */
function pg_visitors_later_reply($part, array $period, array $user)
{
    $parts = pg_visitors_later_parts();

    if (!is_string($part) || !isset($parts[$part])) {
        pg_visitors_later_refuse(lang('This part could not be loaded.'), 404);
    }

    session_write_close();

    // GET_LOCK names belong to the whole database server.
    $lock = "CONCAT('pg_visitors_', MD5(CONCAT(DATABASE(), ':', " . (int) $user['id'] . ")))";

    if ((int) db_value("SELECT GET_LOCK(" . $lock . ", 25)") !== 1) {
        pg_visitors_later_refuse(lang('The figures of the page you opened before are still being read. Try again in a moment.'), 503);
    }

    $answer = pg_error_json_action(function () use ($part, $period, $user) {
        if ($part === 'traffic') {
            require_once(PG_FUNCTIONS_DIR . '/includes/visitors/traffic.php');

            return array(
                'status'  => 'success',
                'heading' => lang('Notes'),
                'notes'   => pg_visitors_traffic_notes($period, pg_visitors_later_points($period), $user),
            );
        }

        pg_visitors_table_id($part);

        return array('status' => 'success', 'html' => pg_visitors_render_section($part, $period, $user));
    }, array('status' => 'error', 'message' => pg_error_json_action_sentence()));

    db_value("SELECT RELEASE_LOCK(" . $lock . ")");

    if ($answer['status'] !== 'success') {
        pg_visitors_later_refuse($answer['message'], 500);
    }

    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo encode_json($answer);
    exit;
}
