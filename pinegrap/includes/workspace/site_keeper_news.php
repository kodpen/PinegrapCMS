<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the Site keeper's ready duty that follows sources: before a run
 * of it starts, the site itself looks at the addresses a person listed and
 * starts the run only when one of them has something new, so an empty wake
 * asks no model and spends nothing. Of each address the site keeps short
 * marks of what stood there (a feed's entries, a page's lines), a row of
 * config_text a duty. A new mark counts as seen only once a run that ended
 * well was given what it stands for; the others wait for the next run.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_feed.php');

/** The row of config_text of one duty: its key follows. */
define('WS_KEEPER_NEWS_ROW', 'ws_site_keeper_news_');

/** Seconds after which a look asks no further address: it runs inside the site's general job. */
define('WS_KEEPER_NEWS_TIME', 20);

/** Marks kept of an address, how many of what stands there now are laid against them, and a mark's length. */
define('WS_KEEPER_NEWS_MARKS', 400);
define('WS_KEEPER_NEWS_LOOKED', 300);
define('WS_KEEPER_NEWS_MARK', 6);

/** Entries looked at below those a look reads: they are only counted, and with those read each has room for its mark. */
define('WS_KEEPER_NEWS_BELOW', 300);

/** Entries of one feed that wait to be read. Of more the oldest fall off, and the next run's record says how many. */
define('WS_KEEPER_NEWS_WAITING', 50);

/** The length of the mark of an address a feed names: it opens a read, so it is longer than one that only tells news. */
define('WS_KEEPER_NEWS_NAMED', 12);

/** An entry met for the first time and this much older than the look before is no news: it slid back into its feed. */
define('WS_KEEPER_NEWS_OLD', 2 * 86400);

/**
 * A mark: the first characters of a hash, short as a row holds thousands.
 * Pure.
 *
 * @param string $text
 * @return string
 */
function ws_keeper_news_mark($text)
{
    return substr(strtr(base64_encode(md5((string) $text, true)), '+/', '-_'), 0, WS_KEEPER_NEWS_MARK);
}

/**
 * The mark of a feed's entry: its address, or its id where it has none, and
 * its time. Pure.
 *
 * @param array $entry of ws_keeper_feed_entries()
 * @return string
 */
function ws_keeper_news_entry_mark($entry)
{
    return ws_keeper_news_mark((($entry['url'] !== '') ? $entry['url'] : $entry['id']) . ' ' . $entry['at']);
}

/**
 * What a feed's own entries say of their addresses: the marks of those on
 * the feed's host, which a run may open, and the host they lie on where none
 * can be opened. Pure.
 *
 * @param string   $text ws_assist_outside_fetch()
 * @param string   $feed the listed address of the feed
 * @param string[] $urls every listed address
 * @return array named (string[]), away ('' or a host)
 */
function ws_keeper_news_names($text, $feed, $urls)
{
    $named = array();
    $hosts = array();
    $opens = false;

    foreach ((array) ws_keeper_feed_entries($text) as $entry) {
        $asked = ws_assist_outside_safer($entry['url'], array($feed));

        if (ws_keeper_news_on_host($asked, $feed)) {
            $named[ws_keeper_news_address_mark($asked)] = 1;
        } elseif ($entry['url'] !== '') {
            $hosts[] = (string) parse_url($entry['url'], PHP_URL_HOST);
        }

        $opens = $opens || (ws_assist_outside_address_match(ws_assist_outside_safer($entry['url'], $urls), $urls) !== '');
    }

    return array('named' => array_map('strval', array_keys($named)), 'away' => ($named || $opens || !$hosts) ? '' : $hosts[0]);
}

/**
 * Does an address stand on a feed's host and port, read by its scheme or a
 * safer one, with a path that does not climb? Pure.
 *
 * @param string $url
 * @param string $feed
 * @return bool
 */
function ws_keeper_news_on_host($url, $feed)
{
    return ws_assist_outside_address_match($url, array(ws_keeper_news_host_root($feed))) !== '';
}

/**
 * What a read of an article a feed names may ask, its redirects too: its own
 * host and port alone, and no http once an https was asked.
 *
 * @param string $url the article
 * @return callable given an address, whether it may be asked
 */
function ws_keeper_news_may($url)
{
    $safe = false;
    $url = ws_assist_outside_address($url);

    return function ($address) use ($url, &$safe) {
        $https = strpos((string) $address, 'https://') === 0;

        if (($safe && !$https) || !ws_keeper_news_on_host($address, $url)) {
            return false;
        }

        $safe = $safe || $https;

        return true;
    };
}

/**
 * An address's scheme, host and port, with nothing after them. Pure.
 *
 * @param string $url ws_assist_outside_address()
 * @return string
 */
function ws_keeper_news_host_root($url)
{
    return preg_match('#^https?://[^/?]+#', (string) $url, $root) ? $root[0] . '/' : '';
}

/**
 * The mark of an address a feed names. Pure.
 *
 * @param string $url
 * @return string
 */
function ws_keeper_news_address_mark($url)
{
    return substr(strtr(base64_encode(md5(ws_assist_outside_address($url), true)), '+/', '-_'), 0, WS_KEEPER_NEWS_NAMED);
}

/**
 * Was this address named by a listed feed? By the site's own last reading of the feed, never by a model's word.
 *
 * @param array|null $duty ws_keeper_duty()
 * @param string     $url
 * @return string the feed as it is listed, '' for none
 */
function ws_keeper_news_named_by($duty, $url)
{
    $url = ws_assist_outside_address($url);

    if (!is_array($duty) || (($duty['ready'] ?? '') !== WS_KEEPER_NEWS) || ($url === '')) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_allowance.php');
    $sources = ws_keeper_news_kept(ws_keeper_text_now(WS_KEEPER_NEWS_ROW . $duty['key']))['sources'];

    foreach ($duty['web'] as $feed) {
        // One an http feed names as http may be read over https; one of an https feed is never read over http.
        $asked = ws_assist_outside_safer($url, array($feed));
        $marks = array(ws_keeper_news_address_mark($asked));

        if (strpos($asked, 'https://') === 0) {
            $marks[] = ws_keeper_news_address_mark('http://' . substr($asked, 8));
        }

        if (array_intersect($marks, $sources[$feed]['named'] ?? array()) && ws_keeper_news_on_host($asked, $feed)) {
            return $feed;
        }
    }

    return '';
}

/**
 * Keeps what a feed names after a run read it.
 *
 * @param array  $duty ws_keeper_duty()
 * @param string $feed the listed address
 * @param string $text
 */
function ws_keeper_news_names_keep($duty, $feed, $text)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_allowance.php');
    $name = WS_KEEPER_NEWS_ROW . $duty['key'];
    $stored = ws_keeper_text_now($name);
    $kept = ws_keeper_news_kept($stored);
    $names = ws_keeper_news_names($text, $feed, $duty['web']);

    if (isset($kept['sources'][$feed]) && ($names['named'] !== $kept['sources'][$feed]['named'])) {
        $kept['sources'][$feed] = array_merge($kept['sources'][$feed], $names);
        pg_config_text_claim($name, $stored, ws_keeper_news_pack($kept));
        ws_keeper_text_now($name);
    }
}

/**
 * A page's line as it is compared, '' for one that says nothing: a clock is
 * left out, a short line's figures too ("5 minutes ago", "31 readers"), and
 * what then has hardly a letter is a menu or a counter. One that was not read
 * to its end is compared as it stands. Pure.
 *
 * @param string $line
 * @return string
 */
function ws_keeper_news_line($line)
{
    $whole = mb_strtolower((string) $line, 'UTF-8');
    $line = ws_keeper_reading('replace', '/\b\d{1,2}:\d{2}(?::\d{2})?\b/', $whole, $read, '');
    $line = (mb_strlen($line) < 40) ? ws_keeper_reading('replace', '/\d+/', $line, $read, '') : $line;
    $line = trim(ws_keeper_reading('replace', '/\s+/u', $line, $read, ' '));
    $says = ws_keeper_reading('match', '/^\PL*+(?:\pL\PL*+){8}/u', $line, $read);

    return $read ? ($says ? $line : '') : trim($whole);
}

/**
 * The marks of what stands at an address now: a feed's entries by address and
 * time, so a corrected title is no news, else the page's lines. Pure.
 *
 * @param string $text
 * @param int    $since when the address was read before, 0 for never
 * @return string[]
 */
function ws_keeper_news_marks($text, $since)
{
    $entries = ws_keeper_feed_entries($text);
    $marks = array();

    if ($entries !== null) {
        return ws_keeper_news_entry_marks($entries, $since);
    }

    foreach (explode("\n", (string) $text) as $line) {
        $line = ws_keeper_news_line($line);

        if ($line !== '') {
            $marks[ws_keeper_news_mark($line)] = 1;
        }

        if (count($marks) >= WS_KEEPER_NEWS_MARKS) {
            break;
        }
    }

    return array_map('strval', array_keys($marks));
}

/**
 * The marks of a feed's entries, without those too old to be news. Pure.
 *
 * @param array[] $entries ws_keeper_feed_entries()
 * @param int     $since   when the address was read before, 0 for never
 * @return string[]
 */
function ws_keeper_news_entry_marks($entries, $since)
{
    $marks = array();

    foreach ($entries as $entry) {
        if (($since <= 0) || ($entry['at'] <= 0) || ($entry['at'] >= $since - WS_KEEPER_NEWS_OLD)) {
            $marks[ws_keeper_news_entry_mark($entry)] = 1;
        }
    }

    // As the keys of an array a mark of digits would be a number.
    return array_map('strval', array_keys($marks));
}

/**
 * The entries of a feed below those a look reads. No run is given them, so
 * they are counted and never wait. Pure.
 *
 * @param string $text
 * @param int    $since when the address was read before, 0 for never
 * @return array marks and next (string[] both, without those too old to be news): of the entries looked at,
 *               and of the one after them
 */
function ws_keeper_news_below($text, $since)
{
    $entries = (array) ws_keeper_feed_entries($text, WS_KEEPER_FEED_ENTRIES, WS_KEEPER_NEWS_BELOW + 1);

    return array('marks' => ws_keeper_news_entry_marks(array_slice($entries, 0, WS_KEEPER_NEWS_BELOW), $since), 'next' => ws_keeper_news_entry_marks(array_slice($entries, WS_KEEPER_NEWS_BELOW), $since));
}

/**
 * What is kept of a duty, read from its row. Pure.
 *
 * @param string $stored
 * @return array first, looked, found, began (unix; the look that started a run, 0 for none), sources (address =>
 *               at, known (it was read once), bad (why it could not be read), marks, wait: marks
 *               no run was given yet, a feed's longest waiting first; feed (it was one), fell: entries
 *               that waited and fell off or stood below those a look reads, not told yet; more: still more of
 *               them may stand further down than was counted; good: when it was read well last; turn: when a run read it
 *               last, or since when something waits there, 0 where nothing does; held: a run
 *               read it and was not given all that waited; named and away: ws_keeper_news_names())
 */
function ws_keeper_news_kept($stored)
{
    $set = json_decode((string) $stored, true);
    $set = is_array($set) ? $set : array();
    $out = array('first' => (int) ($set['first'] ?? 0), 'looked' => (int) ($set['looked'] ?? 0), 'found' => (int) ($set['found'] ?? 0), 'began' => (int) ($set['began'] ?? 0), 'sources' => array());
    $split = function ($marks) {
        return (is_string($marks) && ($marks !== '')) ? str_split($marks, WS_KEEPER_NEWS_MARK) : array();
    };

    foreach (is_array($set['sources'] ?? null) ? $set['sources'] : array() as $url => $one) {
        $out['sources'][(string) $url] = array('at' => (int) ($one['at'] ?? 0), 'known' => !empty($one['known']), 'bad' => (string) ($one['bad'] ?? ''), 'marks' => $split($one['marks'] ?? ''), 'wait' => $split($one['wait'] ?? ''),
            'named' => (is_string($one['named'] ?? null) && ($one['named'] !== '')) ? str_split($one['named'], WS_KEEPER_NEWS_NAMED) : array(), 'away' => (string) ($one['away'] ?? ''), 'feed' => !empty($one['feed']), 'fell' => (int) ($one['fell'] ?? 0), 'more' => !empty($one['more']), 'good' => (int) ($one['good'] ?? 0), 'turn' => (int) ($one['turn'] ?? 0), 'held' => !empty($one['held']));
    }

    return $out;
}

/**
 * What is kept of a duty, as its row holds it. Pure.
 *
 * @param array $kept ws_keeper_news_kept()
 * @return string
 */
function ws_keeper_news_pack($kept)
{
    foreach ($kept['sources'] as $url => $one) {
        $kept['sources'][$url]['marks'] = implode('', $one['marks']);
        $kept['sources'][$url]['wait'] = implode('', $one['wait']);
        $kept['sources'][$url]['named'] = implode('', $one['named']);
    }

    return (string) json_encode($kept, JSON_UNESCAPED_SLASHES);
}

/**
 * One look at the listed addresses. The first look at an address only keeps
 * what stands there; later ones count what is new. Those looked at longest
 * ago come first, and the look ends when its time is over. Pure but for
 * $read and $spent.
 *
 * @param array    $kept   ws_keeper_news_kept()
 * @param string[] $urls   the addresses a person listed
 * @param string   $before how the run of the look before ended: open | well | badly | none (it wrote none)
 * @param int      $now
 * @param callable $read   ws_assist_outside_fetch() of an address
 * @param callable $spent  the seconds this look took so far
 * @param array    $given  address => marks of what that run was given to read, none where it read the address in vain; the others wait on
 * @param string[] $told   addresses of entries that run wrote of before it failed
 * @param array    $said   address => how many fallen entries that run's record names
 * @return array kept, new (address => how many new things)
 */
function ws_keeper_news_look($kept, $urls, $before, $now, $read, $spent, $given = array(), $told = array(), $said = array())
{
    $kept += ws_keeper_news_kept('');

    if ($before === 'open') {
        return array('kept' => $kept, 'new' => array());
    }

    $sources = array();

    foreach ($urls as $url) {
        $one = $kept['sources'][$url] ?? array('at' => 0, 'known' => false, 'bad' => '', 'marks' => array(), 'wait' => array(), 'named' => array(), 'away' => '', 'feed' => false, 'fell' => 0, 'more' => false, 'good' => 0, 'turn' => 0, 'held' => false);
        $seen = ($before === 'well') ? array_values(array_intersect($one['wait'], (array) ($given[$url] ?? array()))) : array();
        $one['marks'] = ws_keeper_news_joined($seen, $one['marks']);
        $one['wait'] = array_values(array_diff($one['wait'], $seen));
        $one['fell'] = max(0, $one['fell'] - (int) ($said[$url] ?? 0));
        $one['more'] = $one['more'] && !isset($said[$url]);
        $one['turn'] = isset($given[$url]) ? (int) $now : $one['turn'];
        $one['held'] = $one['wait'] && ($seen || $one['held']);
        $sources[$url] = $one;
    }

    // Of two addresses looked at together the one listed first goes first.
    $order = array_keys($sources);
    $place = array_flip($order);
    usort($order, function ($a, $b) use ($sources, $place) {
        return ($sources[$a]['at'] - $sources[$b]['at']) ?: ($place[$a] - $place[$b]);
    });
    $new = array();
    $whole = array();

    foreach ($order as $url) {
        if ($spent() >= WS_KEEPER_NEWS_TIME) {
            break;
        }

        $answer = $read($url);
        $entries = $answer['ok'] ? ws_keeper_feed_entries($answer['text'], 0, WS_KEEPER_FEED_ENTRIES, $whole[$url]) : null;
        // A feed that was not read to its end is not one without news.
        $answer = (($whole[$url] ?? true) === false) ? array('ok' => false, 'refused' => 'failed') : $answer;
        $fresh = false;
        $one = $sources[$url];
        // What came while it could not be read is no old entry.
        $since = ($one['good'] > 0) ? $one['good'] : $one['at'];
        $marks = $answer['ok'] ? ws_keeper_news_marks($answer['text'], $one['known'] ? $since : 0) : array();
        $below = $entries ? ws_keeper_news_below($answer['text'], $one['known'] ? $since : 0) : array('marks' => array(), 'next' => array());
        // A feed that answers once with a page or without an entry drops nothing yet: the site may be at work there.
        $pause = $answer['ok'] && $one['feed'] && $one['wait'] && !$entries && ($one['bad'] === '');
        $one['marks'] = $told ? ws_keeper_news_joined(ws_keeper_news_told_marks($answer['ok'] ? $answer['text'] : '', $told), $one['marks']) : $one['marks'];
        $one['at'] = (int) $now;
        $one['bad'] = $answer['ok'] ? (($pause || (empty($marks) && ($entries === null))) ? 'empty' : '') : (string) $answer['refused'];
        $one['good'] = ($one['bad'] === '') ? (int) $now : $since;

        if ($answer['ok'] && !$pause) {
            $one = array_merge($one, ws_keeper_news_names($answer['text'], $url, $urls));
        }

        if ($answer['ok'] && !$one['known']) {
            $one['marks'] = ws_keeper_news_joined($marks, $below['marks']);
            $one['known'] = ($one['bad'] === '');
        } elseif ($answer['ok'] && ($one['bad'] === '')) {
            $one = ws_keeper_news_queued($one, $marks, $entries, $below);
            // What stands there now goes first, so that it is not met anew once the marks are full.
            $one['marks'] = ws_keeper_news_joined(array_merge(array_values(array_intersect($marks, $one['marks'])), $below['marks']), $one['marks']);
            $fresh = !empty($one['wait']);
        }

        $one['turn'] = $one['wait'] ? ($one['turn'] ?: (int) $now) : 0;

        $sources[$url] = $one;

        // What waits at an address that cannot be read now starts no run.
        if ($fresh) {
            $new[$url] = count($one['wait']);
        }
    }

    return array('kept' => array('first' => $kept['first'] ?: (int) $now, 'looked' => (int) $now, 'found' => $new ? (int) $now : $kept['found'], 'began' => $new ? (int) $now : 0, 'sources' => $sources), 'new' => $new);
}

/**
 * A source with what waits there now: what waited before and still stands
 * there, whatever its age, then what is new, of a feed the oldest first. An
 * entry that left the feed meanwhile, falls off a full list or stands below
 * those a look reads is counted. Pure.
 *
 * @param array        $one     a source of ws_keeper_news_kept()
 * @param string[]     $marks   ws_keeper_news_marks() of what stands there now
 * @param array[]|null $entries ws_keeper_feed_entries()
 * @param array        $below   ws_keeper_news_below()
 * @return array the source
 */
function ws_keeper_news_queued($one, $marks, $entries, $below)
{
    $waited = array_values(array_diff($one['wait'], $one['marks']));
    $stands = ($entries === null) ? $marks : array_map('ws_keeper_news_entry_mark', ws_keeper_news_oldest_first($entries));
    $stay = array_values(array_intersect($waited, $stands));
    $new = array_values(array_unique(array_diff(array_intersect(($entries === null) ? array_slice($marks, 0, WS_KEEPER_NEWS_LOOKED) : $stands, $marks), $one['marks'], $stay)));
    // One that waited and slid down there is among those that left.
    $unread = array_values(array_diff($below['marks'], $one['marks'], $one['wait'], $marks));
    $one['wait'] = array_merge($stay, $new);
    // Lines of a page change all the time: they are missed only where a run was told of some and not of these.
    $one['fell'] += ($one['feed'] || $one['held']) ? count($waited) - count($stay) : 0;
    $one['held'] = $one['held'] && $stay;
    $one['feed'] = ($entries !== null);
    $over = $one['feed'] ? array_slice($one['wait'], 0, max(0, count($one['wait']) - WS_KEEPER_NEWS_WAITING)) : array();

    if ($over) {
        $one['wait'] = array_slice($one['wait'], count($over));
        $one['marks'] = ws_keeper_news_joined($over, $one['marks']);
        $one['fell'] += count($over);
    }

    if ($unread) {
        $one['fell'] += count($unread);
        $one['more'] = $one['more'] || array_diff($below['next'], $one['marks'], $below['marks'], $marks);
    }

    return $one;
}

/**
 * A feed's entries, the oldest first: by their times, or from its end where
 * one has none, as a feed begins with its newest. Pure.
 *
 * @param array[] $entries ws_keeper_feed_entries()
 * @return array[]
 */
function ws_keeper_news_oldest_first($entries)
{
    $entries = array_reverse($entries);

    if (!in_array(0, array_column($entries, 'at'), true)) {
        $place = array_keys($entries);
        array_multisort(array_column($entries, 'at'), SORT_ASC, SORT_NUMERIC, $place, SORT_ASC, SORT_NUMERIC, $entries);
    }

    return $entries;
}

/**
 * Marks with the newer ones first, as many as are kept: one that left the
 * page stays for a while, so what a page shows in turn is new once. Pure.
 *
 * @param string[] $newer
 * @param string[] $older
 * @return string[]
 */
function ws_keeper_news_joined($newer, $older)
{
    return array_slice(array_values(array_unique(array_merge($newer, $older))), 0, WS_KEEPER_NEWS_MARKS);
}

// ----------------------------------------------------------------------------
// The duty
// ----------------------------------------------------------------------------

/**
 * Why a start of the duty that follows sources writes no run now, '' for
 * one that begins and for every other duty. Only a start at a time looks: a
 * single wake, an event and a person's press begin at once.
 *
 * @param int   $flow_id
 * @param array $graph
 * @param array $fill    of ws_flow_anchor_start()
 * @param int   $now
 * @return string
 */
function ws_keeper_news_waits($flow_id, $graph, $fill, $now)
{
    if (!empty($fill['by_hand']) || ((string) ($fill['event'] ?? '') !== '') || ((string) ($fill['start_key'] ?? '') !== '')) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_wakes.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_plan.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_permission.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_allowance.php');
    $key = ws_site_keeper_duty_of($graph);
    $duty = ($key !== '') ? ws_keeper_plan_duty(ws_keeper_permission(ws_site_keeper())['allowed'], $key) : null;

    if (!$duty || ($duty['ready'] !== WS_KEEPER_NEWS)) {
        return '';
    }

    if (empty($duty['web'])) {
        return lang('It has no address to follow.');
    }

    $name = WS_KEEPER_NEWS_ROW . $key;
    // The look and the run it starts may share one request: neither reads the row as it was before.
    $stored = ws_keeper_text_now($name);
    $kept = ws_keeper_news_kept($stored);
    list($before, $given, $told, $said) = ws_keeper_news_run($flow_id, $kept['began'], $now);

    if ($before === 'open') {
        return lang('The run before is still at work.');
    }

    $began = microtime(true);
    $look = ws_keeper_news_look($kept, $duty['web'], $before, $now, function ($url) use ($duty) {
        return ws_assist_outside_fetch($url, $duty['web']);
    }, function () use ($began) {
        return microtime(true) - $began;
    }, $given, $told, $said);

    // Of two looks at the same moment one goes on.
    if (!pg_config_text_claim($name, $stored, ws_keeper_news_pack($look['kept']))) {
        return lang('Its sources were just looked at.');
    }

    return $look['new'] ? '' : lang('Nothing new at the addresses it follows.');
}

/**
 * How the run ended that the look before started.
 *
 * @param int $flow_id
 * @param int $began   when that look was, 0 when it started none
 * @param int $now
 * @return array open | well | badly | none, the marks it was given (address => string[]), the addresses a run that
 *               ended badly wrote of already, and the fallen entries its record names (address => int)
 */
function ws_keeper_news_run($flow_id, $began, $now)
{
    if (ws_site_keeper_works($flow_id, $now)) {
        return array('open', array(), array(), array());
    }

    $job = ($began > 0) ? db_item("SELECT id, status, outcome, log, config FROM ws_assist_jobs WHERE flow_id = '" . (int) $flow_id . "' AND actor_id = '" . PG_SITE_KEEPER_ID . "' AND created_at >= '" . (int) $began . "' ORDER BY id LIMIT 1") : null;

    if (!is_array($job)) {
        return array('none', array(), array(), array());
    }

    // One that waits has told its news: what is left is a person's decision.
    $ended = in_array((string) $job['status'], array('done', 'waiting'), true) && ((string) $job['outcome'] !== 'failed');

    $well = $ended && (strpos((string) $job['log'], '"kind":"stopped"') === false);

    $config = (array) json_decode((string) $job['config'], true);

    return array($well ? 'well' : 'badly', (array) ($config['news_given'] ?? array()), $well ? array() : ws_keeper_news_told(ws_keeper_news_texts("assist_job_id = '" . (int) $job['id'] . "'")), (array) ($config['news_fell'] ?? array()));
}

/**
 * The texts of what a duty's runs made or proposed, as one text each; what
 * was dismissed, undone or not written is left out.
 *
 * @param string $where of ws_ai_changes
 * @return array[] each the values of one new record
 */
function ws_keeper_news_texts($where)
{
    $out = array();

    foreach ((array) db_items("SELECT fields FROM ws_ai_changes WHERE " . $where . " AND requested_by = '" . PG_SITE_KEEPER_ID . "' AND action = 'create' AND status IN ('pending', 'applying', 'applied') ORDER BY id DESC LIMIT 20") as $row) {
        $texts = array();

        // A change keeps each field as name, from, to; a collection's answers are one of them.
        foreach ((array) json_decode((string) $row['fields'], true) as $field) {
            $value = is_array($field) ? ($field['to'] ?? null) : null;

            foreach (is_array($value) ? $value : array((string) ($field['name'] ?? '') => $value) as $name => $text) {
                if (is_string($text) && (trim($text) !== '')) {
                    $texts[(string) $name] = $text;
                }
            }
        }

        $out[] = $texts;
    }

    return $out;
}

/**
 * The web addresses in those texts, as sources are written. Pure.
 *
 * @param array[] $texts ws_keeper_news_texts()
 * @return string[]
 */
function ws_keeper_news_told($texts)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_proof.php');
    $out = array();

    foreach ($texts as $one) {
        $out = array_merge($out, array_map('ws_assist_outside_address', ws_keeper_links_in(implode("\n", $one))));
    }

    return array_values(array_unique(array_filter($out, 'strlen')));
}

/**
 * The marks of a feed's entries that stand at one of the addresses. Pure.
 *
 * @param string   $text
 * @param string[] $told
 * @return string[]
 */
function ws_keeper_news_told_marks($text, $told)
{
    return array_map('ws_keeper_news_entry_mark', array_filter((array) ws_keeper_feed_entries($text), function ($entry) use ($told) {
        // A run was told the address it may ask (ws_assist_outside_safer()).
        return ($entry['url'] !== '') && array_intersect(array($entry['url'], (strncmp($entry['url'], 'http:', 5) === 0) ? 'https:' . substr($entry['url'], 5) : $entry['url']), $told);
    }));
}

/**
 * Removes what is kept of duties that are gone.
 *
 * @param string[] $keys the duties there are
 */
function ws_keeper_news_tidy($keys)
{
    if (!pg_schema_has('config_text')) {
        return;
    }

    $names = array_map(function ($key) {
        return WS_KEEPER_NEWS_ROW . $key;
    }, array_values($keys));

    db_q("DELETE FROM config_text WHERE SUBSTR(name, 1, " . strlen(WS_KEEPER_NEWS_ROW) . ") = ?" . ($names ? ' AND name NOT IN (' . implode(', ', array_fill(0, count($names), '?')) . ')' : ''),
        array_merge(array(WS_KEEPER_NEWS_ROW), $names));
}

/**
 * The duty's lines on the keeper's screen: when the site looked last, when
 * it last found something, and the addresses it could not read. Pure but
 * for lang().
 *
 * @param array    $kept ws_keeper_news_kept()
 * @param string[] $urls the addresses it follows
 * @param int      $now
 * @return string[]
 */
function ws_keeper_news_said($kept, $urls, $now)
{
    if ($kept['looked'] <= 0) {
        return array(lang('At its next wake it looks at its sources for the first time, and from then on it tells what is new.'));
    }

    $looked = lang(array('string' => 'Looked at its sources: {var:1}', 'vars' => ws_seen_ago_words($kept['looked'], $now)));
    $lines = array($looked . (($kept['found'] > 0) ? ' · ' . lang(array('string' => 'last found something new: {var:1}', 'vars' => ws_seen_ago_words($kept['found'], $now))) : ''));

    if ($kept['found'] <= 0) {
        $lines[] = lang(array('string' => 'First look on {var:1}. It tells what is new from then on; nothing new so far.', 'vars' => pg_short_time_text($kept['first'])));
    }

    $why = array('failed' => lang('not reached'), 'status' => lang('answers with an error'), 'type' => lang('is no text'), 'empty' => lang('shows no text without a browser'),
        'redirect_out' => lang('moved to another address'), 'redirect_bad' => lang('moved to another address'));

    foreach ($urls as $url) {
        $bad = (string) ($kept['sources'][$url]['bad'] ?? '');

        if ($bad !== '') {
            $lines[] = lang(array('string' => 'Could not be read: {var:1} ({var:2})', 'vars' => array(ws_assist_outside_address_label($url), $why[$bad] ?? lang('may not be read'))));
        } elseif ((string) ($kept['sources'][$url]['away'] ?? '') !== '') {
            $lines[] = lang(array('string' => '{var:1}: its articles lie on {var:2}. List that address too, and they are read.', 'vars' => array(ws_assist_outside_address_label($url), $kept['sources'][$url]['away'])));
        }

        // Until a run's record names them.
        if ((int) ($kept['sources'][$url]['fell'] ?? 0) > 0) {
            $lines[] = ws_assist_outside_address_label($url) . ': ' . ws_assist_record_unread_words($kept['sources'][$url]['fell'], !empty($kept['sources'][$url]['more']));
        }
    }

    return $lines;
}

/**
 * May a picture of this address be used: does it lie on the host and port of
 * an address whose pictures a person ticked, whatever its path? One kept on
 * another host, as many papers do, is no picture of the address. Whether the
 * page that shows it was read from there is asked apart
 * (ws_source_picture_page_may()). Pure.
 *
 * @param array|null $duty ws_keeper_duty()
 * @param string     $url
 * @return bool
 */
function ws_keeper_news_pictures_may($duty, $url)
{
    $ticked = array();

    foreach (is_array($duty) ? (array) ($duty['pictures'] ?? array()) : array() as $address) {
        // Without its path and query: the site's own first page.
        if (preg_match('#^https?://[^/?\#]+#i', (string) $address, $host)) {
            $ticked[] = $host[0] . '/';
        }
    }

    return $ticked && (ws_assist_outside_address_match($url, $ticked) !== '');
}
