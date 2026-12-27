<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the Site keeper's duty "Mend the pages": what it reads and how
 * it judges. The counts of where visitors get stuck (includes/fn/
 * page_trouble.php) of the last whole week are laid against the page's own
 * earlier weeks; an element that stands out is looked at as a visitor meets
 * it, and a cause that can be seen is named, or none. On the fifth day after
 * a mend the same count is read again.
 *
 * The site judges here, not the assistant: which element stands out, which
 * page is never touched, which causes there are and whether a mend helped.
 * The counts come from visitors' browsers and can be forged, so a page needs
 * a floor of views, an element a least number on at least three days, and a
 * page a history of its own.
 *
 * Loaded by the function that calls it.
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
 * The settings text of the duty's figures, JSON; missing is the defaults.
 */
define('WS_MEND_SETTINGS', 'page_mending');

/**
 * Earlier weeks a page is laid against, how many of them are a history, the
 * days of the week an element must be counted on, and the day after a mend
 * on which its count is read again (Undo closes after seven).
 */
define('WS_MEND_WEEKS', 4);
define('WS_MEND_HISTORY', 2);
define('WS_MEND_DAYS', 3);
define('WS_MEND_LOOK_BACK', 5);

/**
 * The duty's figures: floor, the views a page needs in a week; least, how
 * often an element was counted; times, how many times its share of the
 * earlier weeks; always, the percent of the views that is much when it is so
 * in every week; pages, how many a run mends (three at the most); not, pages
 * a person named that are never touched. Pure.
 *
 * @param mixed $stored
 * @return array
 */
function ws_mend_settings($stored)
{
    $stored = is_array($stored) ? $stored : array();
    $settings = array();

    foreach (array('floor' => array(100, 20, 100000), 'least' => array(5, 3, 1000), 'times' => array(3, 2, 20), 'always' => array(10, 2, 90), 'pages' => array(1, 1, 3)) as $key => $bounds) {
        $value = $stored[$key] ?? null;
        $settings[$key] = (is_numeric($value) && ((int) $value > 0)) ? max($bounds[1], min($bounds[2], (int) $value)) : $bounds[0];
    }

    $settings['not'] = array();

    foreach (is_array($stored['not'] ?? null) ? $stored['not'] : array() as $page_id) {
        if (is_numeric($page_id) && ((int) $page_id > 0) && !in_array((int) $page_id, $settings['not'], true)) {
            $settings['not'][] = (int) $page_id;
        }
    }

    return $settings;
}

/**
 * The first and last day of a whole week, counted back from the day before
 * $today: week 1 is the last one. Pure.
 *
 * @param string $today Y-m-d
 * @param int    $week
 * @return string[]
 */
function ws_mend_week($today, $week)
{
    $last = strtotime($today . ' 12:00:00 -' . (7 * ((int) $week - 1) + 1) . ' days');

    return array(date('Y-m-d', strtotime('-6 days', $last)), date('Y-m-d', $last));
}

/**
 * The elements whose share of the page's views this week is far over the
 * middle of the page's own earlier weeks, on one width class of device, the
 * strongest first. A week under the floor of views is no week; fewer than
 * WS_MEND_HISTORY of them is no history, and nothing stands out.
 *
 * A fault as old as its page has the same share every week and never stands
 * out. So in a week in which nothing does, the elements come whose share was
 * high in each of the weeks. Pure.
 *
 * @param array $views    page id => device => week => views
 * @param array $rows     each page_id, device, week, kind, area, role, url,
 *                        label, hits, days
 * @param array $settings ws_mend_settings()
 * @return array rows of week 1 with views, share, before (0-1) and why: more
 *               or always
 */
function ws_mend_stands_out(array $views, array $rows, array $settings)
{
    $elements = array();

    foreach ($rows as $row) {
        $elements[ws_mend_key($row)][(int) $row['week']] = $row;
    }

    $found = array('more' => array(), 'always' => array());

    foreach ($elements as $weeks) {
        if (!isset($weeks[1]) || ((int) $weeks[1]['hits'] < $settings['least']) || ((int) $weeks[1]['days'] < WS_MEND_DAYS)) {
            continue;
        }

        $row = $weeks[1];
        $page_views = $views[$row['page_id']][$row['device']] ?? array();

        if ((int) ($page_views[1] ?? 0) < $settings['floor']) {
            continue;
        }

        $earlier = array();

        for ($week = 2; $week <= WS_MEND_WEEKS + 1; $week++) {
            if ((int) ($page_views[$week] ?? 0) >= $settings['floor']) {
                $earlier[] = pg_page_clicks_share((int) ($weeks[$week]['hits'] ?? 0), $page_views[$week]);
            }
        }

        if (count($earlier) < WS_MEND_HISTORY) {
            continue;
        }

        sort($earlier);
        $middle = intdiv(count($earlier), 2);
        $before = (count($earlier) % 2) ? $earlier[$middle] : ($earlier[$middle - 1] + $earlier[$middle]) / 2;
        $share = pg_page_clicks_share((int) $row['hits'], $page_views[1]);

        if ($share >= $settings['times'] * $before) {
            $why = 'more';
        } elseif (min($share, $earlier[0]) * 100 >= $settings['always']) {
            $why = 'always';
        } else {
            continue;
        }

        $found[$why][] = array('why' => $why, 'hits' => (int) $row['hits'], 'views' => (int) $page_views[1], 'share' => $share, 'before' => round($before, 4)) + $row;
    }

    $found = $found['more'] ? $found['more'] : $found['always'];

    usort($found, function ($a, $b) {
        return array($b['share'], $b['hits'], $a['page_id'], $a['label']) <=> array($a['share'], $a['hits'], $b['page_id'], $b['label']);
    });

    return $found;
}

/**
 * An element's name in the notebook. Pure.
 *
 * @param array $row
 * @return string
 */
function ws_mend_key(array $row)
{
    return sha1(implode("\n", array($row['page_id'], $row['device'], $row['kind'], $row['area'], $row['role'], $row['url'], $row['label'])));
}

/**
 * Without the elements that ended as "Not verified", as long as their share
 * is no more than a third over what it was then: a wake would open the same
 * pages for nothing. Pure.
 *
 * @param array $found ws_mend_stands_out()
 * @param array $kept  ws_mend_key() => share
 * @return array
 */
function ws_mend_not_seen_yet(array $found, array $kept)
{
    return array_values(array_filter($found, function ($row) use ($kept) {
        $was = $kept[ws_mend_key($row)] ?? null;

        return ($was === null) || ($row['share'] * 3 > $was * 4);
    }));
}

/**
 * The pages a run takes, each with all that stands out on it. Pure.
 *
 * @param array $found ws_mend_stands_out()
 * @param int   $most
 * @return array page id => rows
 */
function ws_mend_pages(array $found, $most)
{
    $pages = array();

    foreach ($found as $row) {
        if (isset($pages[$row['page_id']]) || (count($pages) < (int) $most)) {
            $pages[$row['page_id']][] = $row;
        }
    }

    return $pages;
}

/**
 * Why a page is never touched: gone, named by a person, checkout, legal or
 * home; '' when it may be mended. A legal page is one a setting points at or
 * whose name says so, also where the name only may (pg_site_legal_items()):
 * a page left out by mistake costs less than a legal text changed. Pure.
 *
 * @param array|null $page     ws_mend_page()
 * @param array      $settings ws_mend_settings()
 * @return string
 */
function ws_mend_never($page, array $settings)
{
    if (!is_array($page)) {
        return 'gone';
    }

    if (in_array((int) $page['page_id'], $settings['not'], true)) {
        return 'named';
    }

    if (!empty($page['checkout']) || in_array($page['page_type'], array('shopping cart', 'express order', 'order form', 'shipping address and arrival',
        'shipping method', 'billing information', 'order preview', 'order receipt'), true)) {
        return 'checkout';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_plan.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_legal.php');

    $name = pg_site_plan_address((string) $page['page_name']);

    foreach (pg_site_legal_items() as $item) {
        if (!empty($page['legal']) || (($item['is'] !== '') && preg_match($item['is'], $name)) || (($item['maybe'] !== '') && preg_match($item['maybe'], $name))) {
            return 'legal';
        }
    }

    return ($page['page_home'] === 'yes') ? 'home' : '';
}

/**
 * The causes a look at the page can show, each with the counts it explains.
 * Pure.
 *
 * @return array code => kinds, about (told to the model)
 */
function ws_mend_causes()
{
    return array(
        'looks_like_link' => array('kinds' => array('dead', 'rage'), 'about' => 'a picture, a heading or a text looks like a link and is none'),
        'covered'         => array('kinds' => array('dead', 'rage'), 'about' => 'another layer lies over the link or button and takes the click'),
        'too_small'       => array('kinds' => array('dead', 'rage'), 'about' => 'the target is too small for a finger or stands too close to another'),
        'broken_link'     => array('kinds' => array('rage'), 'about' => 'the link leads to an address that is not there'),
        'field_refuses'   => array('kinds' => array('left'), 'about' => 'the field refuses what was typed and does not say why'),
    );
}

/**
 * The cause an assistant named for an element, held to the list: one that
 * explains this count and with what was seen for it. Anything else is
 * not_verified: a line in the report and no change. Pure.
 *
 * @param array $row    ws_mend_stands_out()
 * @param mixed $answer cause, seen
 * @return array cause, seen
 */
function ws_mend_cause(array $row, $answer)
{
    $cause = (is_array($answer) && is_string($answer['cause'] ?? null)) ? $answer['cause'] : '';
    $seen = (is_array($answer) && is_string($answer['seen'] ?? null)) ? trim((string) preg_replace('/\s+/u', ' ', $answer['seen'])) : '';
    $causes = ws_mend_causes();

    if (($seen === '') || !isset($causes[$cause]) || !in_array($row['kind'], $causes[$cause]['kinds'], true)) {
        return array('cause' => 'not_verified', 'seen' => '');
    }

    return array('cause' => $cause, 'seen' => pg_page_clicks_cut($seen, 300));
}

/**
 * Whether a mend helped: the element's share of the views since then against
 * the week before it. Less by at least a third, as a little less can be
 * chance. Under the floor, as five days' part of a week, nothing can be said.
 * Pure.
 *
 * @param array $before   hits, views
 * @param array $since    hits, views
 * @param array $settings ws_mend_settings()
 * @return string helped, not_helped or too_few
 */
function ws_mend_looked_back(array $before, array $since, array $settings)
{
    if (((int) $before['views'] <= 0) || ((int) $since['views'] < $settings['floor'] * WS_MEND_LOOK_BACK / 7)) {
        return 'too_few';
    }

    // Whole numbers: since / views <= before / views * 2 / 3.
    return ((int) $since['hits'] * (int) $before['views'] * 3 <= (int) $before['hits'] * (int) $since['views'] * 2) ? 'helped' : 'not_helped';
}

/**
 * Whether a page may be mended once more: not after two mends without result
 * with none that helped between them. Pure.
 *
 * @param string[] $results ws_mend_looked_back(), the oldest first
 * @return bool
 */
function ws_mend_may_try(array $results)
{
    $without = 0;

    foreach ($results as $result) {
        $without = ($result === 'helped') ? 0 : $without + (($result === 'not_helped') ? 1 : 0);
    }

    return $without < 2;
}

// ---- What is read ----------------------------------------------------------

/**
 * What ws_mend_never() asks of a page, null for one that is not on the site.
 *
 * @param int $page_id
 * @return array|null page_id, page_name, page_type, page_home, legal, checkout
 */
function ws_mend_page($page_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/checkout_next_page.php');

    $page_id = (int) $page_id;
    $page = db_item("SELECT page_id, page_name, page_type, page_home FROM page WHERE page_id = " . $page_id);

    if (!is_array($page) || !$page || pg_checkout_page_off_site($page_id)) {
        return null;
    }

    $policy = defined('COOKIE_CONSENT_POLICY_URL') ? trim((string) parse_url(trim((string) COOKIE_CONSENT_POLICY_URL), PHP_URL_PATH), '/') : '';
    $terms = (int) db_value("SELECT (SELECT COUNT(*) FROM express_order_pages WHERE terms_page_id = " . $page_id . ")"
        . " + (SELECT COUNT(*) FROM order_preview_pages WHERE terms_page_id = " . $page_id . ")"
        . " + (SELECT COUNT(*) FROM affiliate_sign_up_form_pages WHERE terms_page_id = " . $page_id . ")");

    $kvkk = pg_schema_has('config', 'ecommerce_kvkk_page_id') ? (int) db_value('SELECT ecommerce_kvkk_page_id FROM config') : 0;

    $page['page_id'] = $page_id;
    $page['legal'] = ($terms > 0) || ($kvkk === $page_id) || (($policy !== '') && (basename($policy) === (string) $page['page_name']));
    $page['checkout'] = (bool) array_intersect(array('shopping_cart', 'express_order', 'shipping_address_and_arrival', 'shipping_method',
        'billing_information', 'order_preview', 'order_view'), array_keys(pg_checkout_page_widgets_drawn($page_id)));

    return $page;
}

/**
 * The elements that stand out in the last whole week before $today, on every
 * page over the floor. Two reads, whatever the number of pages.
 *
 * @param string $today    Y-m-d
 * @param array  $settings ws_mend_settings()
 * @return array ws_mend_stands_out()
 */
function ws_mend_read($today, array $settings)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_trouble.php');

    if (!pg_page_trouble_ready() || !pg_page_clicks_switch_on()) {
        return array();
    }

    $last = ws_mend_week($today, 1)[1];
    $week = "FLOOR(DATEDIFF('" . $last . "', day) / 7) + 1";
    $period = "day BETWEEN '" . ws_mend_week($today, WS_MEND_WEEKS + 1)[0] . "' AND '" . $last . "'";
    $views = array();

    foreach ((array) db_items("SELECT page_id, device, " . $week . " AS week, SUM(hits) AS views FROM page_click_daily"
        . " WHERE kind = 'view' AND " . $period . " GROUP BY page_id, device, week") as $row) {
        $views[(int) $row['page_id']][$row['device']][(int) $row['week']] = (int) $row['views'];
    }

    $over = array();

    foreach ($views as $page_id => $devices) {
        foreach ($devices as $weeks) {
            if (($weeks[1] ?? 0) >= $settings['floor']) {
                $over[$page_id] = $page_id;
            }
        }
    }

    if (!$over) {
        return array();
    }

    $rows = array();

    foreach ((array) db_items("SELECT page_id, device, " . $week . " AS week, kind, area, role, url, label, SUM(hits) AS hits, COUNT(DISTINCT day) AS days"
        . " FROM page_click_daily WHERE kind IN ('rage', 'dead', 'left') AND " . $period . " AND page_id IN (" . implode(',', $over) . ")"
        . " GROUP BY page_id, device, week, kind, area, role, url, label") as $row) {
        foreach (array('page_id', 'week', 'hits', 'days') as $number) {
            $row[$number] = (int) $row[$number];
        }

        $rows[] = $row;
    }

    return ws_mend_stands_out($views, $rows, $settings);
}

/**
 * An element's count and its page's views from a day on, for the look back.
 *
 * @param array  $row  the element, as ws_mend_read() gave it
 * @param string $from Y-m-d, the day after the mend
 * @param string $to   Y-m-d, the day before today
 * @return array hits, views
 */
function ws_mend_since(array $row, $from, $to)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_trouble.php');

    $where = pg_page_clicks_where_sql($from, $to, (string) $row['device']);

    if (($where === '') || !pg_page_trouble_ready()) {
        return array('hits' => 0, 'views' => 0);
    }

    $result = db_q("SELECT COALESCE(SUM(IF(kind = 'view', hits, 0)), 0) AS views, COALESCE(SUM(IF(kind = 'view', 0, hits)), 0) AS hits FROM page_click_daily"
        . " WHERE page_id = " . (int) $row['page_id'] . " AND " . $where . " AND (kind = 'view' OR (kind = ? AND area = ? AND role = ? AND url = ? AND label = ?))",
        array($row['kind'], $row['area'], $row['role'], $row['url'], $row['label']));
    $sums = $result ? mysqli_fetch_assoc($result) : null;

    return array('hits' => (int) ($sums['hits'] ?? 0), 'views' => (int) ($sums['views'] ?? 0));
}
