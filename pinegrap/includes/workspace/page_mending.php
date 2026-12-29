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
        . " WHERE kind = 'view' AND " . $period . pg_page_clicks_own_sql() . " GROUP BY page_id, device, week") as $row) {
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
        . " FROM page_click_daily WHERE kind IN ('rage', 'dead', 'left') AND " . $period . pg_page_clicks_own_sql() . " AND page_id IN (" . implode(',', $over) . ")"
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
        . " WHERE page_id = " . (int) $row['page_id'] . " AND " . $where . pg_page_clicks_own_sql() . " AND (kind = 'view' OR (kind = ? AND area = ? AND role = ? AND url = ? AND label = ?))",
        array($row['kind'], $row['area'], $row['role'], $row['url'], $row['label']));
    $sums = $result ? mysqli_fetch_assoc($result) : null;

    return array('hits' => (int) ($sums['hits'] ?? 0), 'views' => (int) ($sums['views'] ?? 0));
}

// ---- What the assistant is told --------------------------------------------

/**
 * The texts of a page's design as one text to look a label up in: without
 * markup and as written, for the addresses in it, white space folded. Pure.
 *
 * @param string[] $strings
 * @return string
 */
function ws_mend_texts(array $strings)
{
    $fold = function ($text) {
        return trim((string) preg_replace('/\s+/u', ' ', $text));
    };
    $raw = implode(' ', array_map('strval', $strings));

    return $fold(html_entity_decode(strip_tags($raw), ENT_QUOTES, 'UTF-8')) . "\n" . $fold($raw);
}

/**
 * An element by the page's own words, or null. Its label and address came
 * from a visitor's browser: only what stands in the page's saved design is
 * told, so nobody outside writes a word the assistant reads, and the run
 * stays free of words from outside (outside_words.php). Of an address no more
 * than the page holds of it. Pure.
 *
 * @param array  $row
 * @param string $texts ws_mend_texts()
 * @return array|null
 */
function ws_mend_own(array $row, $texts)
{
    $url = (string) $row['url'];

    if (($url !== '') && (strpos($texts, $url) === false)) {
        $file = basename($url);
        $url = ((strlen($file) > 3) && (strpos($texts, $file) !== false)) ? $file : '';
    }

    $row['url'] = $url;

    if ((string) $row['label'] !== '') {
        return (strpos($texts, (string) $row['label']) !== false) ? $row : null;
    }

    return ($url !== '') ? $row : null;
}

/**
 * The answer of read_stuck_pages. Pure.
 *
 * @param array $pages    page id => rows of ws_mend_own()
 * @param array $names    page id => page name
 * @param int   $left_out elements whose words are not the page's own
 * @param int[] $others   pages known to be of another hand: by number and figures
 * @return array
 */
function ws_mend_told(array $pages, array $names, $left_out, array $others = array())
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_whose_words.php');
    $out = array();
    $percent = function ($share) {
        return round((float) $share * 100, 1) . ' %';
    };

    foreach ($pages as $page_id => $rows) {
        $elements = array();
        $bare = in_array((int) $page_id, $others, true);

        foreach ($rows as $row) {
            $elements[] = array_filter(array(
                'element' => (string) ($row['element'] ?? ws_mend_key($row)),
                'what'    => $row['kind'],
                'device'  => $row['device'],
                'part'    => $row['area'],
                'is'      => ($row['role'] === 'title') ? 'heading' : $row['role'],
                'address' => $bare ? '' : $row['url'],
                'label'   => $bare ? '' : $row['label'],
                'page_views'    => (int) $row['views'],
                'share'         => $percent($row['share']),
                'earlier_weeks' => ($row['why'] === 'always') ? 'always so' : $percent($row['before']),
            ), function ($value) {
                return $value !== '';
            });
        }

        $out[] = array('page_id' => (int) $page_id) + ($bare ? array() : array('page_name' => (string) ($names[$page_id] ?? ''))) + array('elements' => $elements);
    }

    return (array_intersect($others, array_keys($pages)) ? array('words_left_out' => WS_KEEPER_WORDS_LEFT_OUT) : array()) + array(
        'pages'    => $out,
        'left_out' => (int) $left_out,
        'causes'   => array_map(function ($cause) {
            return $cause['about'];
        }, ws_mend_causes()),
        'note'     => $out
            ? 'What stood out in the last whole week. what: rage is three clicks on one element within a second, dead a click on something that is no link and changed nothing, left a form left at this field. Read the page with read_page and look at it at the width of the device named. Name a cause of the list only with what you saw for it; where you see none, call it not_verified and change nothing for that element ("Not verified"). Name one for each element with name_stuck_cause, before anything is changed.'
            : 'Nothing stood out on a page that may be mended. Change nothing.',
    );
}

/**
 * The duty of a job when it is this one, by the stored permission and never
 * by the request; null for any other job.
 *
 * @param array $job ws_assist_jobs
 * @return array|null
 */
function ws_mend_job_duty($job)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_gate.php');
    $duty = ws_keeper_job_is($job) ? ws_keeper_job_duty($job) : null;

    return (is_array($duty) && ($duty['ready'] === 'mend_pages')) ? $duty : null;
}

/**
 * The duty's own reading tool: for its job alone. Pure.
 *
 * @param callable   $tool
 * @param array|null $duty ws_mend_job_duty()
 * @return array[]
 */
function ws_mend_tools($tool, $duty)
{
    if (!is_array($duty) || (($duty['ready'] ?? '') !== 'mend_pages')) {
        return array();
    }

    return array($tool('read_stuck_pages', 'Read which elements visitors got stuck at in the last whole week, worked out by the site: the page to mend in this run, its elements with the page views and shares, and the causes there are. Takes nothing. Call it once, first.', array(), array()));
}

/**
 * The words of a page's own design: its tree, the components it places and
 * the labels of its form's fields. '' for a page without a design, which the
 * page tools cannot mend.
 *
 * @param int  $page_id
 * @param bool $own     without the components: their words are not asked about
 * @return string ws_mend_texts()
 */
function ws_mend_page_texts($page_id, $own = false)
{
    $trees = array((string) pg_page_tree_json((int) $page_id));

    if ($trees[0] === '') {
        return '';
    }

    $ask = $own ? array() : pg_sw_tree_shared_ids($trees[0]);
    $seen = array();

    // Components are drawn eight deep at most (_expand_shared_refs()).
    for ($depth = 0; $ask && ($depth < 8); $depth++) {
        $seen = array_merge($seen, $ask);
        $inside = array();

        foreach ((array) db_items("SELECT tree_json FROM shared_components WHERE id IN (" . implode(', ', array_map('intval', $ask)) . ")") as $row) {
            $trees[] = (string) $row['tree_json'];
            $inside = array_merge($inside, pg_sw_tree_shared_ids((string) $row['tree_json']));
        }

        $ask = array_values(array_diff(array_unique($inside), $seen));
    }

    $strings = array_column((array) db_items("SELECT label FROM form_fields WHERE page_id = " . (int) $page_id), 'label');

    foreach ($trees as $tree) {
        $nodes = json_decode($tree, true);

        if (is_array($nodes)) {
            array_walk_recursive($nodes, function ($value) use (&$strings) {
                if (is_string($value) && ($value !== '')) {
                    $strings[] = $value;
                }
            });
        }
    }

    return ws_mend_texts($strings);
}

/**
 * What read_stuck_pages answers: the elements that stand out, less the pages
 * that are never touched and what is not the page's own, on as many pages as
 * a run mends.
 *
 * An element that ended as "Not verified" is left alone by its line in the
 * notebook. What is given is kept with the job, for naming the causes.
 *
 * @param array  $job
 * @param string $today Y-m-d
 * @return array ws_mend_told()
 */
function ws_mend_tool_read($job, $today)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_notebook.php');
    $duty = ws_mend_job_duty($job);
    $kept = ws_mend_lines_kept(ws_keeper_lines(ws_site_keeper(), (string) ($duty['key'] ?? '')));
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_mend.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_whose_words.php');
    $asked = ws_keeper_words_asked($job);
    $mends = ws_keeper_mends();
    $given = array();
    $settings = ws_mend_settings(json_decode(pg_config_text(WS_MEND_SETTINGS), true));
    $names = array();
    $pages = array();
    $left_out = 0;

    foreach (ws_mend_pages(ws_mend_not_seen_yet(ws_mend_read($today, $settings), $kept), PHP_INT_MAX) as $page_id => $rows) {
        if (count($pages) >= $settings['pages']) {
            break;
        }

        $page = ws_mend_page($page_id);

        if ((ws_mend_never($page, $settings) !== '') || (ws_keeper_mend_page_closed($mends, $page_id) !== '')) {
            continue;
        }

        $texts = ws_mend_page_texts($page_id, $asked);
        $own = array();

        foreach ($rows as $row) {
            $told = ws_mend_own($row, $texts);

            // The name in the notebook stays that of the counted element.
            if ($told !== null) {
                $own[] = array('element' => ws_mend_key($row), 'counted' => array_intersect_key($row, array_flip(array('page_id', 'device', 'kind', 'area', 'role', 'url', 'label', 'hits', 'views')))) + $told;
            }
        }

        $left_out += count($rows) - count($own);

        if ($own) {
            $pages[$page_id] = $own;
            $names[$page_id] = (string) $page['page_name'];

            foreach ($own as $row) {
                $given[$row['element']] = array('page_id' => $page_id, 'page_name' => $names[$page_id]) + array_intersect_key($row, array_flip(array('kind', 'role', 'label', 'url', 'share', 'counted')));
            }
        }
    }

    ws_assist_config_change((int) $job['id'], function ($config) use ($given) {
        $config['mend'] = $given;

        return $config;
    });

    return ws_mend_told($pages, $names, $left_out, $asked ? ws_keeper_words_foreign('page', array_keys($pages)) : array());
}

// ---- Naming a cause --------------------------------------------------------

/**
 * The causes as a person reads them. Pure but for lang().
 *
 * @return string[] code => label
 */
function ws_mend_cause_labels()
{
    return array(
        'looks_like_link' => lang('Looks like a link and is none'),
        'covered'         => lang('Another layer takes the click'),
        'too_small'       => lang('Too small for a finger'),
        'broken_link'     => lang('The link leads nowhere'),
        'field_refuses'   => lang('The field refuses without saying why'),
    );
}

/**
 * The tool a cause is named with, for the duty's job alone. Pure.
 *
 * @param array|null $duty ws_mend_job_duty()
 * @return array[]
 */
function ws_mend_cause_tools($duty)
{
    if (!is_array($duty)) {
        return array();
    }

    return array(array('type' => 'function', 'function' => array(
        'name'        => 'name_stuck_cause',
        'description' => 'Name what you saw at one element read_stuck_pages gave, after you read its page. One call an element. It changes nothing on the page.',
        'parameters'  => array('type' => 'object', 'properties' => (object) array(
            'element' => array('type' => 'string', 'description' => 'The element, as read_stuck_pages gave it.'),
            'cause'   => array('type' => 'string', 'enum' => array_merge(array_keys(ws_mend_causes()), array('not_verified'))),
            'seen'    => array('type' => 'string', 'description' => 'What on the page shows it, in one sentence. Without it the cause counts as not_verified.'),
        ), 'required' => array('element', 'cause')),
    )));
}

/**
 * What a call of name_stuck_cause comes to: the values of its line in the
 * run's record, or why it is refused. Pure.
 *
 * @param array    $given  element => page_id, page_name, kind, role, label, url, share
 * @param string[] $opened the records the run opened, "page:7"
 * @param string[] $named  the elements named in this run
 * @param array    $args   element, cause, seen
 * @return array element, page_id, page, label, what, cause, seen; or error
 */
function ws_mend_named(array $given, array $opened, array $named, array $args)
{
    $element = is_string($args['element'] ?? null) ? $args['element'] : '';
    $row = $given[$element] ?? null;

    if ($row === null) {
        return array('error' => 'There is no such element. Take it as read_stuck_pages gave it in this run.');
    }

    if (in_array($element, $named, true)) {
        return array('error' => 'Its cause is named already. Go on.');
    }

    if (!in_array('page:' . (int) $row['page_id'], $opened, true)) {
        return array('error' => 'Read the page first with read_page: a cause is what you saw on it.');
    }

    $cause = ws_mend_cause($row, $args);

    return array('element' => $element, 'page_id' => (int) $row['page_id'], 'page' => (string) $row['page_name'],
        'label' => ((string) $row['label'] !== '') ? (string) $row['label'] : (string) $row['url'], 'what' => (string) $row['kind'], 'cause' => $cause['cause'], 'seen' => $cause['seen']);
}

/**
 * The notebook's line of an element that had no cause to be seen. Its matter
 * holds the element and its share in tenths of a percent, which
 * ws_mend_lines_kept() reads back. Pure.
 *
 * @param string $element
 * @param array  $row     of the job's given elements
 * @param string $page    the duty's page of the notebook
 * @param int    $job_id
 * @param bool   $outside the run knows words from outside
 * @return array
 */
function ws_mend_line($element, array $row, $page, $job_id, $outside)
{
    $label = ((string) $row['label'] !== '') ? (string) $row['label'] : (string) $row['url'];

    return array(
        'page' => (string) $page, 'kind' => 'seen', 'record' => 'page:' . (int) $row['page_id'], 'job' => (int) $job_id, 'outside' => (bool) $outside,
        'about' => 'stuck ' . $element . ' ' . (int) round((float) $row['share'] * 1000),
        'text'  => 'No cause could be seen at "' . $label . '" on ' . $row['page_name'] . ' (' . round((float) $row['share'] * 100, 1) . ' % of the page views). The site opens it again when its share grows.',
    );
}

/**
 * The elements the notebook says had no cause, each with its share then. Pure.
 *
 * @param array[] $lines ws_keeper_lines()
 * @return array element => share
 */
function ws_mend_lines_kept(array $lines)
{
    $kept = array();

    foreach ($lines as $line) {
        if (preg_match('/\Astuck ([a-z0-9]+) (\d{1,4})\z/', (string) $line['about'], $found)) {
            $kept[$found[1]] = (int) $found[2] / 1000;
        }
    }

    return $kept;
}

/**
 * The numbers of an element's older lines. Pure.
 *
 * @param array[] $lines
 * @param string  $element
 * @return int[]
 */
function ws_mend_lines_of(array $lines, $element)
{
    return array_values(array_column(array_filter($lines, function ($line) use ($element) {
        return strpos((string) $line['about'], 'stuck ' . $element . ' ') === 0;
    }), 'id'));
}

/**
 * The tool name_stuck_cause of a run. The line in the record and the one in
 * the notebook are the site's own, by what it gave the run.
 *
 * @param array $job
 * @param array $args
 * @param int   $now
 * @return array what the model is told
 */
function ws_mend_cause_run($job, $args, $now)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_context.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_notebook.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/outside_words.php');
    $duty = ws_mend_job_duty($job);

    if ($duty === null) {
        return array('error' => 'There is no tool named name_stuck_cause in this job.');
    }

    // The row in hand is older than this call.
    $row = db_item("SELECT config, log FROM ws_assist_jobs WHERE id = '" . (int) $job['id'] . "'");
    $given = (array) (json_decode((string) ($row['config'] ?? ''), true)['mend'] ?? array());
    $named = array();

    foreach (ws_assist_log_lines((string) ($row['log'] ?? '')) as $line) {
        if ($line['kind'] === 'cause') {
            $named[] = (string) ($line['values']['element'] ?? '');
        }
    }

    $told = ws_mend_named($given, ws_keeper_run_kept((int) $job['id'])['opened'], $named, (array) $args);

    if (isset($told['error'])) {
        return $told;
    }

    ws_assist_log((int) $job['id'], 'cause', $told);

    if ($told['cause'] !== 'not_verified') {
        return array('ok' => true, 'note' => 'Noted.');
    }

    $lines = ws_keeper_lines(ws_site_keeper(), $duty['key']);
    $line = ws_mend_line($told['element'], $given[$told['element']], $duty['key'], (int) $job['id'], ws_outside_words_read($job));

    // A full page keeps nothing new; the element is then only opened again.
    if ((ws_keeper_page_percent(array_merge($lines, array(array('id' => 0, 'at' => (int) $now) + $line)), ws_keeper_page_max()) <= 100)
        && (ws_keeper_line_write($line, (string) $job['assistant'], $now) > 0)) {
        ws_keeper_lines_remove(ws_mend_lines_of($lines, $told['element']), 'replaced', $now);
    }

    return array('ok' => true, 'note' => 'Not verified: change nothing for this element. It is not given again while its share stays where it is.');
}
