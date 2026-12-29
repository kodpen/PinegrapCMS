<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Online engagement card: people on the site now, the visits of the
 * last 30 minutes as one bar a minute, and the pages those visits came in
 * on; with nobody on the site, when the last visitors were online. The window and the role rule are widget 4's, so both dashboards
 * count the same people.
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
 * Visit starts per minute, oldest first.
 *
 * @param array $rows   rows of minute (0 = the oldest minute) and count
 * @param int   $minutes
 * @return int[]
 */
function pg_dashboard_v2_minute_bars($rows, $minutes)
{
    $bars = array_fill(0, (int) $minutes, 0);

    foreach ((array) $rows as $row) {
        $minute = (int) $row['minute'];

        if (($minute >= 0) && ($minute < $minutes)) {
            $bars[$minute] += (int) $row['visits'];
        }
    }

    return $bars;
}

// How many pages "Pages they came in on" lists, and how many landing page
// groups it reads to fold the home page's names into one row first.
define('PG_DASHBOARD_V2_ENTRY_PAGES', 5);
define('PG_DASHBOARD_V2_ENTRY_PAGES_READ', 25);

/**
 * The name a landing page is shown under: the site root's aliases ('/',
 * 'index.php', the legacy 'example.com/', as pg_home_page_group_expression()
 * lists them) and every page marked as home are the home page, shown under
 * the first home page's name. Pure.
 *
 * @param string   $name       visitors.landing_page_name
 * @param string[] $home_names page_name of the pages marked as home, by page_id
 * @return string
 */
function pg_dashboard_v2_landing_label($name, $home_names)
{
    $name = trim((string) $name);

    if ($name === '') {
        return '';
    }

    $home = array();
    foreach ((array) $home_names as $home_name) {
        $home_name = trim((string) $home_name);
        if ($home_name !== '') {
            $home[] = $home_name;
        }
    }

    if (in_array($name, array('/', 'index.php', 'example.com/'), true) || in_array($name, $home, true)) {
        return $home ? $home[0] : '/';
    }

    return $name;
}

/**
 * "Pages they came in on": the landing page groups read, the home page's
 * names folded into one row, most visits first, ties by name. Pure.
 *
 * @param array    $rows       rows of name, visits
 * @param string[] $home_names pg_dashboard_v2_landing_label()
 * @param int      $limit
 * @return array[] rows of name, visits
 */
function pg_dashboard_v2_entry_pages($rows, $home_names, $limit)
{
    $pages = array();

    foreach ((array) $rows as $row) {
        $name = pg_dashboard_v2_landing_label($row['name'] ?? '', $home_names);

        if ($name === '') {
            continue;
        }

        $pages[$name] = ($pages[$name] ?? 0) + (int) ($row['visits'] ?? 0);
    }

    $out = array();
    foreach ($pages as $name => $visits) {
        $out[] = array('name' => (string) $name, 'visits' => $visits);
    }

    usort($out, function ($a, $b) {
        if ($a['visits'] !== $b['visits']) {
            return ($a['visits'] < $b['visits']) ? 1 : -1;
        }

        $by = strcasecmp($a['name'], $b['name']);

        return ($by !== 0) ? $by : strcmp($a['name'], $b['name']);
    });

    return array_slice($out, 0, max(0, (int) $limit));
}

/**
 * The page_name of the pages marked as home, the first by page_id first.
 *
 * @return string[]
 */
function pg_dashboard_v2_home_names()
{
    return array_column(db_items("SELECT page_name FROM page WHERE page_home = 'yes' ORDER BY page_id"), 'page_name');
}

// How many of the last visits the card lists while nobody is on the site,
// and how many of the newest visit ids it looks through to find them: the
// read walks the primary key down from MAX(id), never the whole table.
define('PG_DASHBOARD_V2_LAST_VISITS', 5);
define('PG_DASHBOARD_V2_LAST_VISITS_WINDOW', 200);

/**
 * The card's "last visits" rows, latest first: when the visitor was last
 * seen (how long ago, then the clock in the site's time) and the page the
 * visit came in on.
 *
 * A visit was last seen at its stop_timestamp, the last request it made;
 * a visit that never recorded one counts from its start.
 *
 * @param array    $visits rows of id, landing_page_name, start_timestamp, stop_timestamp
 * @param int      $limit
 * @param callable $ago    timestamp => "5 hours ago"
 * @param callable $clock  timestamp => "14:05"
 * @return array[] rows of when, ago, clock, page
 */
function pg_dashboard_v2_last_visit_rows($visits, $limit, $ago, $clock)
{
    $rows = array();

    foreach ((array) $visits as $visit) {
        $seen = (int) ($visit['stop_timestamp'] ?? 0);

        if ($seen <= 0) {
            $seen = (int) ($visit['start_timestamp'] ?? 0);
        }

        if ($seen <= 0) {
            continue;
        }

        $rows[] = array(
            'when'  => $seen,
            'id'    => (int) ($visit['id'] ?? 0),
            'page'  => trim((string) ($visit['landing_page_name'] ?? '')),
        );
    }

    usort($rows, function ($a, $b) {
        if ($a['when'] !== $b['when']) {
            return ($a['when'] < $b['when']) ? 1 : -1;
        }

        return ($a['id'] < $b['id']) ? 1 : (($a['id'] > $b['id']) ? -1 : 0);
    });

    $out = array();

    foreach (array_slice($rows, 0, max(0, (int) $limit)) as $row) {
        $out[] = array(
            'when'  => $row['when'],
            'ago'   => (string) $ago($row['when']),
            'clock' => (string) $clock($row['when']),
            'page'  => $row['page'],
        );
    }

    return $out;
}

/**
 * The last visits from the newest visit ids: MAX(id) on the primary key,
 * then a range of PG_DASHBOARD_V2_LAST_VISITS_WINDOW ids below it, sorted
 * in PHP. The raw visitors table is never scanned or counted.
 *
 * @return array[] pg_dashboard_v2_last_visit_rows()
 */
function pg_dashboard_v2_last_visits()
{
    $top = (int) db_value("SELECT MAX(id) FROM visitors");

    if ($top < 1) {
        return array();
    }

    $visits = db_items(
        "SELECT id, landing_page_name, start_timestamp, stop_timestamp FROM visitors
         WHERE id > " . max(0, $top - PG_DASHBOARD_V2_LAST_VISITS_WINDOW) . " AND id <= " . $top);

    if ($visits) {
        $home_names = pg_dashboard_v2_home_names();

        foreach ($visits as $i => $visit) {
            $visits[$i]['landing_page_name'] = pg_dashboard_v2_landing_label($visit['landing_page_name'] ?? '', $home_names);
        }
    }

    return pg_dashboard_v2_last_visit_rows($visits, PG_DASHBOARD_V2_LAST_VISITS, function ($timestamp) {
        return function_exists('get_relative_time')
            ? get_relative_time(array('timestamp' => (int) $timestamp, 'format' => 'plain_text'))
            : '';
    }, function ($timestamp) {
        return function_exists('get_absolute_time')
            ? get_absolute_time(array('timestamp' => (int) $timestamp, 'type' => 'time', 'timezone_type' => 'site', 'format' => 'plain_text'))
            : '';
    });
}

// How many users the Users part reads, newest sign-in first, and how many
// rows it shows: the old widget's read of thirty.
define('PG_DASHBOARD_V2_PEOPLE_READ', 30);
define('PG_DASHBOARD_V2_PEOPLE_ROWS', 6);

/**
 * The Users part's rows and count from the users read, newest sign-in
 * first: at most $most rows, a user who never signed in left out. The count
 * is of those seen in the last twenty minutes (online or away, as
 * pg_chat_presence() puts them), "30+" when every user read was. Pure.
 *
 * @param array    $rows rows of id, seen, person (pg_dashboard_v2_person()),
 *                       title (the full date), chat_ok (may the two talk)
 * @param int      $most
 * @param callable $ago  timestamp => "2 hours ago"
 * @return array rows (person, note, title, chat), online, count
 */
function pg_dashboard_v2_people_pick($rows, $most, $ago)
{
    $seen = array();

    foreach ((array) $rows as $row) {
        if ((int) ($row['seen'] ?? 0) > 0) {
            $seen[] = $row;
        }
    }

    usort($seen, function ($a, $b) {
        if ((int) $a['seen'] !== (int) $b['seen']) {
            return ((int) $a['seen'] < (int) $b['seen']) ? 1 : -1;
        }

        return ((int) $a['id'] < (int) $b['id']) ? -1 : (((int) $a['id'] > (int) $b['id']) ? 1 : 0);
    });

    $online = 0;
    foreach ($seen as $row) {
        if (in_array($row['person']['presence'] ?? '', array('online', 'away'), true)) {
            $online++;
        }
    }

    $out = array();

    foreach (array_slice($seen, 0, max(0, (int) $most)) as $row) {
        $presence = $row['person']['presence'] ?? 'offline';

        if ($presence === 'online') {
            $note = lang('Online');
        } elseif ($presence === 'away') {
            $note = lang('Away') . ' · ' . (string) $ago((int) $row['seen']);
        } else {
            $note = (string) $ago((int) $row['seen']);
        }

        $out[] = array(
            'person' => $row['person'],
            'note'   => $note,
            'title'  => (string) ($row['title'] ?? ''),
            'chat'   => empty($row['chat_ok']) ? 0 : (int) $row['id'],
        );
    }

    $count = '';
    if ($online > 0) {
        $count = lang(array('string' => '{var:1} online', 'vars' => ($online >= PG_DASHBOARD_V2_PEOPLE_READ) ? PG_DASHBOARD_V2_PEOPLE_READ . '+' : pg_format_number($online, 0)));
    }

    return array('rows' => $out, 'online' => $online, 'count' => $count);
}

/**
 * The Users part: the users who signed in at least once, the old widget's
 * rule (the reader's role and the ranks below, site members too), the
 * reader left out. One read of thirty rows; user_online_timestamp has no
 * index, so the read sorts the table and the part asks for it at most once
 * a minute (pg_dashboard_v2_card_parts()). No e-mail address is read.
 *
 * @param array $user
 * @return array title, count, rows, none, presence, chat
 */
function pg_dashboard_v2_people($user)
{
    require_once(PG_FUNCTIONS_DIR . '/chat.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/team.php');

    $read = db_items(
        "SELECT
            user.user_id AS id,
            user.user_role AS user_role,
            user.user_username AS username,
            user.user_online_timestamp AS user_online_timestamp,
            contacts.image AS image,
            contacts.file_id AS image_file_id,
            contacts.first_name AS first_name,
            contacts.last_name AS last_name,
            contacts.business_country AS business_country,
            files.name AS image_file_name,
            files.timestamp AS image_file_timestamp
         FROM user
         LEFT JOIN contacts ON contacts.id = user.user_contact
         LEFT JOIN files ON files.id = contacts.file_id
         WHERE user.user_role >= '" . e((int) $user['role']) . "'
            AND user.user_online_timestamp > 0
            AND user.user_id != '" . e((int) $user['id']) . "'
         ORDER BY user.user_online_timestamp DESC LIMIT " . PG_DASHBOARD_V2_PEOPLE_READ);

    $chat = pg_chat_enabled();
    $rows = array();

    foreach ((array) $read as $person) {
        $first = (string) ($person['first_name'] ?? '');
        $last = (string) ($person['last_name'] ?? '');
        $image = (string) ($person['image'] ?? '');
        $file_id = (int) ($person['image_file_id'] ?? 0);
        $file_name = (string) ($person['image_file_name'] ?? '');
        $seen = (int) $person['user_online_timestamp'];
        $letters = pg_avatar_letters(pg_initials($first, $last, (string) $person['username']), $person['id']);

        $rows[] = array(
            'id'      => (int) $person['id'],
            'seen'    => $seen,
            'person'  => pg_dashboard_v2_person(array(
                'name'        => pg_chat_display_name($first, $last, (string) $person['username'], $person['business_country'] ?? ''),
                'initials'    => $letters['initials'] ?? '',
                'tone'        => $letters['tone'] ?? null,
                'avatar'      => pg_chat_avatar_src($image, $file_id, $file_name, $first, $last, (string) $person['username'], $person['id'], $person['image_file_timestamp'] ?? 0),
                'avatar_kind' => pg_chat_avatar_kind($image, $file_id, $file_name, $first, $last),
                'presence'    => pg_chat_presence($seen),
            )),
            'title'   => function_exists('get_absolute_time')
                ? get_absolute_time(array('timestamp' => $seen, 'timezone_type' => 'site', 'format' => 'plain_text'))
                : '',
            // Two people of the team open their direct message instead.
            'chat_ok' => $chat && (pg_chat_can_pair($user['role'], $person['user_role'], (int) $user['id'], (int) $person['id'])
                || pg_chat_pair_is_direct((int) $user['id'], (int) $person['id'])),
        );
    }

    $picked = pg_dashboard_v2_people_pick($rows, PG_DASHBOARD_V2_PEOPLE_ROWS, function ($timestamp) {
        return function_exists('get_relative_time')
            ? get_relative_time(array('timestamp' => (int) $timestamp, 'format' => 'plain_text'))
            : '';
    });

    return array(
        'title'    => lang('Users'),
        'count'    => $picked['count'],
        'rows'     => $picked['rows'],
        'none'     => lang('No other user has signed in yet.'),
        'presence' => array('online' => lang('Online'), 'away' => lang('Away'), 'offline' => lang('Offline')),
        'chat'     => lang('Start Chat'),
    );
}

function pg_dashboard_v2_card_engagement($user, $period, $compare, $parts = array())
{
    if ((int) $user['role'] >= 3) {
        return array('status' => 'denied');
    }

    $now = time();
    $minutes = 30;
    // The bars hold the starts of the last 1,800 seconds up to this one:
    // minute 0 is from + 0 … 59, minute 29 ends on $now itself, so a visit
    // that started this second is drawn, not left past the last bar.
    $from = $now - ($minutes * 60) + 1;

    // Twenty minutes, the span widget 4 calls "active".
    $active = (int) db_value("SELECT COUNT(*) FROM visitors WHERE stop_timestamp >= " . ($now - 1200));

    $bars = pg_dashboard_v2_minute_bars(db_items(
        "SELECT FLOOR((start_timestamp - " . $from . ") / 60) AS minute, COUNT(*) AS visits
         FROM visitors WHERE start_timestamp >= " . $from . " AND start_timestamp <= " . $now . "
         GROUP BY minute"), $minutes);

    $rows = array();

    // The home page is recorded under the root's aliases beside its own
    // name; the groups are read first and folded into one row in PHP.
    $entry = db_items(
        "SELECT landing_page_name AS name, COUNT(*) AS visits FROM visitors
         WHERE stop_timestamp >= " . ($now - 1200) . " AND landing_page_name != ''
         GROUP BY landing_page_name ORDER BY visits DESC, landing_page_name ASC LIMIT " . PG_DASHBOARD_V2_ENTRY_PAGES_READ);

    foreach (pg_dashboard_v2_entry_pages($entry, $entry ? pg_dashboard_v2_home_names() : array(), PG_DASHBOARD_V2_ENTRY_PAGES) as $row) {
        $rows[] = array('text' => $row['name'], 'value' => $row['visits'], 'note' => pg_format_number($row['visits'], 0));
    }

    $recent = array_sum($bars);

    // Nobody on the site: the card says so and lists when visitors were
    // last online, so it is not one bare line.
    $last = ($active === 0) ? pg_dashboard_v2_last_visits() : array();

    // The Users part, read only while it is on.
    $people = null;
    if (!empty($parts['people'])) {
        $people = pg_dashboard_v2_people($user);
    }

    // Bar 0 is the oldest minute.
    require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/tips.php');
    $ago = array();
    for ($i = 0; $i < $minutes; $i++) {
        $ago[] = lang(array('string' => '{var:1} minute{suffix:1} ago', 'vars' => pg_format_number($minutes - $i, 0), 'suffix' => pg_dashboard_v2_plural_suffix($minutes - $i)));
    }
    $tips = pg_dashboard_v2_tips($ago, $bars, function ($n) {
        return lang(array('string' => '{var:1} visit{suffix:1}', 'vars' => pg_format_number($n, 0), 'suffix' => pg_dashboard_v2_plural_suffix($n)));
    });

    $data = array(
        'figure'     => pg_format_number($active, 0),
        'label'      => lang('On the site now'),
        'headline'   => ($active === 1)
            ? lang('One person on the site now')
            : lang(array('string' => '{var:1} people on the site now', 'vars' => pg_format_number($active, 0))),
        'note'       => lang(array('string' => '{var:1} visit{suffix:1} in the last 30 minutes', 'vars' => pg_format_number($recent, 0), 'suffix' => pg_dashboard_v2_plural_suffix($recent))),
        'bars'       => $bars,
        'bars_label' => lang('Visits per minute, last 30 minutes'),
        'tips'       => $tips,
        'rows_title' => lang('Pages they came in on'),
        'rows'       => $rows,
        // Only when there is nothing at all to draw: with last visits or
        // the Users part the line is the renderer's heading (nobody).
        'empty'      => (($active === 0) && ($recent === 0) && !$last && ($people === null)) ? lang('Nobody is on the site right now.') : '',
        'nobody'     => ($active === 0) ? lang('Nobody is on the site right now.') : '',
        'last_title' => lang('Last visits'),
        'last'       => $last,
        // The pages people came in on, today's (the visitor report's
        // ready report by landing page).
        'url'        => pg_ready_report_url('visitors_by_page', 1),
    );

    if ($people !== null) {
        $data['people'] = $people;
    }

    return array('status' => 'success', 'data' => $data);
}
