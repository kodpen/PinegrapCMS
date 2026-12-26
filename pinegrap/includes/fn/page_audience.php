<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// A module of functions.php, also loaded by page_cache.php for the router
// (which runs without functions.php): audience conditions, the facts of the
// visitor an element of a page outside any system widget may be shown by.
//
// They are page conditions (page_facts.php): the node is drawn between the
// pg-pf markers and every request decides them. What they change is how the
// answer may be kept:
//   - country and device: the page cache keeps one copy per value (the key
//     grows, pg_audience_cache_key()); no shared cache keeps it;
//   - returning, utm_source, utm_campaign, experiment: the answer is drawn
//     for this visitor (pg_page_cache_personal('audience'));
//   - member and group: read for a signed-in visitor only, whose answers no
//     cache keeps; a signed-out visitor is neither, so a kept copy is right
//     for everyone it is served to (as __visit_signed_in).
//
// Tokens: __audience_returning, __audience_country (two capital letters),
// __audience_device (phone, tablet, desktop), __audience_utm_source,
// __audience_utm_campaign, __audience_member ('1' or ''),
// __audience_group_<id> ('1' when the visitor's contact is in the group),
// __audience_experiment_<id> (the variant key of the visitor's bucket).

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The first-party cookie that tells a returning visitor: three times, the
// first page drawn for the browser, the start of its current visit and its
// last page drawn, joined by dots (pg_audience_returning_next()). An
// analytics cookie: it waits for the answer to the cookie notice, and is sent
// only while published content holds the condition
// (pg_audience_returning_touch()).
define('PG_AUDIENCE_RETURNING_COOKIE', 'pg_ret');

// How long the returning cookie lives, in days.
define('PG_AUDIENCE_RETURNING_DAYS', 365);

// A visit ends after this many seconds without a page, as visitor tracking
// counts them: the browser's next page starts a returning visit.
define('PG_AUDIENCE_VISIT_GAP', 1800);

// How long the reading of whether published content holds the returning
// condition is kept, in seconds, when no write made it old before.
define('PG_AUDIENCE_IN_USE_TTL', 600);

/**
 * The audience tokens without a parameter, in the order the editor lists
 * them.
 *
 * @return array
 */
function pg_audience_tokens()
{
    return array(
        '__audience_returning', '__audience_country', '__audience_device',
        '__audience_utm_source', '__audience_utm_campaign', '__audience_member',
    );
}

/**
 * The kind an audience token reads: returning, country, device, utm_source,
 * utm_campaign, member, group, experiment; '' for any other token. A group
 * or an experiment is named by its id: __audience_group_12. Pure.
 *
 * @param string $token
 * @return string
 */
function pg_audience_token_kind($token)
{
    $token = strtolower((string) $token);

    if (in_array($token, pg_audience_tokens(), true)) {
        return substr($token, strlen('__audience_'));
    }

    if (preg_match('/^__audience_(group|experiment)_[1-9][0-9]{0,9}$/', $token, $m)) {
        return $m[1];
    }

    return '';
}

/**
 * The id of a group or experiment token, 0 for any other. Pure.
 *
 * @param string $token
 * @return int
 */
function pg_audience_token_id($token)
{
    return preg_match('/^__audience_(?:group|experiment)_([1-9][0-9]{0,9})$/', strtolower((string) $token), $m) ? (int) $m[1] : 0;
}

/**
 * How a page whose conditions read the audience kinds $kinds may be kept:
 * vary (the kinds the page cache keys its copies by, country before device)
 * and personal (the answer is drawn for this visitor alone). Pure.
 *
 * @param array $kinds pg_audience_token_kind() values
 * @return array vary => list, personal => bool
 */
function pg_audience_cache_rule(array $kinds)
{
    $vary = array();
    $personal = false;

    foreach (array('country', 'device') as $kind) {
        if (in_array($kind, $kinds, true)) {
            $vary[] = $kind;
        }
    }

    foreach (array('returning', 'utm_source', 'utm_campaign', 'experiment') as $kind) {
        if (in_array($kind, $kinds, true)) {
            $personal = true;
        }
    }

    return array('vary' => $vary, 'personal' => $personal);
}

/**
 * The device a user agent is: 'tablet', 'phone' or 'desktop'. A tablet is
 * named first: an Android tablet says Android without Mobile, an iPad says
 * iPad. Pure.
 *
 * @param string $user_agent
 * @return string
 */
function pg_audience_device($user_agent)
{
    $ua = (string) $user_agent;

    if ($ua === '') {
        return 'desktop';
    }

    if (preg_match('/ipad|tablet|playbook|silk|kindle|nexus (7|9|10)|sm-t[0-9]|(android(?!.*mobile))/i', $ua)) {
        return 'tablet';
    }

    if (preg_match('/mobile|iphone|ipod|android|blackberry|bb10|iemobile|windows phone|opera mini|opera mobi|webos|fennec/i', $ua)) {
        return 'phone';
    }

    return 'desktop';
}

/**
 * A country code as the audience reads it: two capital letters, or ''.
 * Pure.
 *
 * @param string $code
 * @return string
 */
function pg_audience_country_value($code)
{
    $code = strtoupper(trim((string) $code));

    return preg_match('/^[A-Z][A-Z0-9]$/', $code) ? $code : '';
}

/**
 * The returning cookie's value read: first sight, start of the current
 * visit, last page, each a time; null when it is none of them. A value of
 * one time alone (the cookie before it kept the visit) is the first sight,
 * a visit and a page all at that time. Pure.
 *
 * @param mixed $value the cookie
 * @param int   $now
 * @return array|null first, visit, last
 */
function pg_audience_returning_parse($value, $now)
{
    if (!is_string($value) || !preg_match('/^([1-9][0-9]{0,10})(?:\.([1-9][0-9]{0,10})\.([1-9][0-9]{0,10}))?$/', $value, $m)) {
        return null;
    }

    $first = (int) $m[1];
    $visit = isset($m[2]) ? (int) $m[2] : $first;
    $last = isset($m[3]) ? (int) $m[3] : $first;

    if (($first > $visit) || ($visit > $last) || ($last > (int) $now)) {
        return null;
    }

    return array('first' => $first, 'visit' => $visit, 'last' => $last);
}

/**
 * The returning cookie's value once a page is drawn for the browser at
 * $now: no value starts it at $now; a page within the visit gap of the last
 * one keeps the visit; a page after a longer pause starts a new visit. Pure.
 *
 * @param mixed $value the cookie
 * @param int   $now
 * @return string
 */
function pg_audience_returning_next($value, $now)
{
    $now = (int) $now;
    $seen = pg_audience_returning_parse($value, $now);

    if ($seen === null) {
        return $now . '.' . $now . '.' . $now;
    }

    $visit = ($now - $seen['last'] >= PG_AUDIENCE_VISIT_GAP) ? $now : $seen['visit'];

    return $seen['first'] . '.' . $visit . '.' . $now;
}

/**
 * Whether the page drawn at $now belongs to a visit after the one the
 * browser was first seen on: '1' or ''. A first visit lasts as long as its
 * pages come within the visit gap of each other. A value that is no time,
 * or one from the future, reads as a first visit. Pure.
 *
 * @param mixed $value the cookie
 * @param int   $now
 * @return string
 */
function pg_audience_returning($value, $now)
{
    $seen = pg_audience_returning_parse($value, $now);

    if ($seen === null) {
        return '';
    }

    $parts = explode('.', pg_audience_returning_next($value, $now));

    return ((int) $parts[1] > $seen['first']) ? '1' : '';
}

/**
 * What is known of the browser's visits on this request, in the returning
 * cookie's form; null when nothing is, or may be. With the cookie notice off
 * the cookie alone. With it on nothing before analytics is allowed; then the
 * cookie joined with the visit the session kept meanwhile, when the session
 * went on after the cookie's last page. Pure.
 *
 * @param bool  $notice  pg_consent_enabled()
 * @param bool  $allowed pg_consent_allows('analytics')
 * @param mixed $cookie
 * @param mixed $session the running visit (pg_audience_returning_plan())
 * @param int   $now
 * @return string|null
 */
function pg_audience_returning_known($notice, $allowed, $cookie, $session, $now)
{
    $seen = pg_audience_returning_parse($cookie, $now);

    if (!$notice) {
        return ($seen === null) ? null : (string) $cookie;
    }

    if (!$allowed) {
        return null;
    }

    $visit = pg_audience_returning_parse($session, $now);

    if ($visit === null) {
        return ($seen === null) ? null : (string) $cookie;
    }

    if ($seen === null) {
        return (string) $session;
    }

    if ($visit['last'] <= $seen['last']) {
        return (string) $cookie;
    }

    $start = ($visit['visit'] - $seen['last'] >= PG_AUDIENCE_VISIT_GAP) ? $visit['visit'] : $seen['visit'];

    return $seen['first'] . '.' . $start . '.' . $visit['last'];
}

/**
 * What a page drawn for a visit does with the returning cookie: the value to
 * send (null for none), the running visit to keep in the session (null to
 * leave the session alone), and whether to delete the cookie.
 *
 * Nothing is sent or kept while no published content holds the condition.
 * With the notice on the session keeps the running visit alone, its start
 * and its last page, so a yes given in the middle of a visit counts it from
 * its first page; an earlier visit is not remembered without consent. A
 * refusal deletes a cookie the browser still sends: one from before the
 * cookie waited for the answer is HttpOnly, which the notice's script cannot
 * delete. Pure.
 *
 * @param array $r in_use (bool|null), notice, allowed, refused (bool),
 *                 cookie, session (mixed), now (int)
 * @return array send => string|null, session => string|null, delete => bool
 */
function pg_audience_returning_plan(array $r)
{
    $plan = array('send' => null, 'session' => null, 'delete' => false);

    if ($r['refused'] && ($r['cookie'] !== null)) {
        $plan['delete'] = true;
    }

    if ($r['in_use'] !== true) {
        return $plan;
    }

    $next = pg_audience_returning_next(pg_audience_returning_known($r['notice'], $r['allowed'], $r['cookie'], $r['session'], $r['now']), $r['now']);

    if ($r['allowed']) {
        $plan['send'] = $next;
    }

    if ($r['notice']) {
        $parts = explode('.', $r['allowed'] ? $next : pg_audience_returning_next($r['session'], $r['now']));
        $plan['session'] = $parts[1] . '.' . $parts[1] . '.' . $parts[2];
    }

    return $plan;
}

/**
 * This request's facts for the two functions above, all but in_use.
 *
 * @return array notice, allowed, refused, cookie, session, now
 */
function pg_audience_returning_request()
{
    $notice = function_exists('pg_consent_enabled') && pg_consent_enabled();

    return array(
        'notice' => $notice,
        'allowed' => !$notice || pg_consent_allows('analytics'),
        'refused' => $notice && !pg_consent_statistics_not_refused(),
        'cookie' => isset($_COOKIE[PG_AUDIENCE_RETURNING_COOKIE]) ? $_COOKIE[PG_AUDIENCE_RETURNING_COOKIE] : null,
        'session' => isset($_SESSION['software']['audience_visit']) ? $_SESSION['software']['audience_visit'] : null,
        'now' => time(),
    );
}

/**
 * Whether this request's visitor is a returning one: '1' or ''. A visitor
 * who has not allowed analytics reads as new, whatever cookie the browser
 * still carries.
 *
 * @return string
 */
function pg_audience_returning_visitor()
{
    $r = pg_audience_returning_request();

    return pg_audience_returning(pg_audience_returning_known($r['notice'], $r['allowed'], $r['cookie'], $r['session'], $r['now']), $r['now']);
}

/**
 * Does what pg_audience_returning_plan() says with this page drawn: sends
 * the returning cookie for a year (pg_consent_setcookie()), keeps the running
 * visit in the session, deletes a refused cookie. Once a request. The page
 * cache leaves the cookie out of those that make an answer personal; a
 * cacheable answer drops it, so a browser that only ever gets kept copies is
 * told on the first page drawn for it, and the pages it got from kept copies
 * do not move its last page on.
 *
 * @return void
 */
function pg_audience_returning_touch()
{
    static $done = false;

    if ($done || headers_sent()) {
        return;
    }

    $done = true;

    $r = pg_audience_returning_request();
    $plan = pg_audience_returning_plan($r + array('in_use' => pg_audience_returning_in_use()));

    if ($plan['delete']) {
        setcookie(PG_AUDIENCE_RETURNING_COOKIE, '', $r['now'] - 86400, '/');
    }

    if ($plan['session'] !== null) {
        $_SESSION['software']['audience_visit'] = $plan['session'];
    }

    if ($plan['send'] !== null) {
        pg_consent_setcookie('analytics', PG_AUDIENCE_RETURNING_COOKIE, $plan['send'], $r['now'] + PG_AUDIENCE_RETURNING_DAYS * 86400);
    }
}

/**
 * Whether a kept reading of pg_audience_returning_in_use() still answers: of
 * this content generation and version, whole and not too old. Pure.
 *
 * @param mixed  $entry      created, generation, version, in_use
 * @param int    $generation pg_page_cache_generation()
 * @param string $version
 * @param int    $now
 * @return bool
 */
function pg_audience_in_use_fresh($entry, $generation, $version, $now)
{
    if (!is_array($entry) || !isset($entry['created'], $entry['generation'], $entry['version'], $entry['in_use']) || !is_bool($entry['in_use'])) {
        return false;
    }

    $age = (int) $now - (int) $entry['created'];

    return ((int) $entry['generation'] === (int) $generation) && ((string) $entry['version'] === (string) $version)
        && ($age > -60) && ($age < PG_AUDIENCE_IN_USE_TTL);
}

/**
 * Whether something published holds the returning condition; null when it
 * could not be told, which sends no cookie.
 *
 * Read once and kept in data/cache/ under the page cache's generation: every
 * write that changes what pages show raises that number (a save, a publish,
 * the Recycle Bin, a restore, an import, the API, with the page cache off
 * too), so the reading follows each of them. One request reads again while
 * the others keep the old answer.
 *
 * @param bool|null $set answers this for the rest of the request
 * @return bool|null
 */
function pg_audience_returning_in_use($set = null)
{
    static $known = false;
    static $in_use = null;

    if ($set !== null) {
        $known = true;
        $in_use = (bool) $set;
    }

    if ($known) {
        return $in_use;
    }

    if (!class_exists('db') || empty(db::$con)) {
        return null;
    }

    $known = true;

    // Read before the content: a write meanwhile raises the number past the
    // one the answer is kept under.
    $generation = pg_page_cache_generation();
    $now = time();
    $file = PG_FUNCTIONS_DIR . '/data/cache/audience-returning.json';
    $raw = is_file($file) ? @file_get_contents($file) : false;
    $entry = is_string($raw) ? json_decode($raw, true) : null;
    $in_use = (is_array($entry) && isset($entry['in_use']) && is_bool($entry['in_use'])) ? $entry['in_use'] : null;

    if (pg_audience_in_use_fresh($entry, $generation, VERSION, $now)) {
        return $in_use;
    }

    // The request may hold the lock of the stored page it draws again.
    $held = pg_page_cache_held_lock();

    if (!is_dir(dirname($file))) {
        @mkdir(dirname($file), 0775, true);
    }

    if (!pg_page_cache_lock($file)) {
        return $in_use;
    }

    // db_items() ends the request on a failed query; the page must be drawn
    // all the same.
    $read = pg_audience_returning_in_use_read(function ($sql) {
        $result = db_q($sql);

        return ($result instanceof mysqli_result) ? mysqli_fetch_all($result, MYSQLI_ASSOC) : false;
    }, pg_audience_returning_in_use_scope());

    if ($read !== null) {
        $in_use = $read;
        pg_page_cache_write($file, json_encode(array('created' => $now, 'generation' => $generation, 'version' => VERSION, 'in_use' => $read)));
    }

    pg_page_cache_unlock();
    pg_page_cache_held_lock($held);

    return $in_use;
}

/**
 * The SQL pieces pg_audience_returning_in_use_read() reads this site by:
 * live (a page a visitor can open: its folder is there, not archived, not in
 * the Recycle Bin, not the Drafts folder, unless a running experiment shows
 * the draft), tree (a page's own layout tree) and dialogs (whether designed
 * pop-ups are shown).
 *
 * @return array live, tree, dialogs
 */
function pg_audience_returning_in_use_scope()
{
    $hidden = array_map('intval', pg_recycle_bin_folder_ids());
    $drafts = (int) pg_page_draft_folder_id(false);

    if ($drafts > 0) {
        $hidden[] = $drafts;
    }

    $live = "folder.folder_archived = '0'" . ($hidden ? ' AND page.page_folder NOT IN (' . implode(',', $hidden) . ')' : '');

    if (pg_schema_has('experiments') && pg_schema_has('experiment_variants')) {
        $live = '((' . $live . ") OR page.page_id IN (SELECT experiment_variants.draft_page_id FROM experiment_variants
            INNER JOIN experiments ON experiments.id = experiment_variants.experiment_id
            WHERE experiments.status = 'running'))";
    }

    return array(
        'live' => $live,
        'tree' => pg_multi_page_design_ready() ? 'page.page_tree_json' : "''",
        'dialogs' => defined('AUTO_DIALOGS') && AUTO_DIALOGS && pg_schema_has('auto_dialogs', 'component_id'),
    );
}

/**
 * pg_audience_returning_in_use() read from the content: a live page's own
 * tree; a visual design's tree drawn by a live page without one (chosen on
 * the page or on its folder); a shared component, on a live page directly or
 * through other components, drawing a common region, or shown by an enabled
 * pop-up. The database answers each question itself: no tree is loaded. A
 * component placed nowhere does not count. Null when a query failed.
 *
 * @param callable $fetch runs a SELECT and returns its rows, false when it failed
 * @param array    $scope pg_audience_returning_in_use_scope()
 * @return bool|null
 */
function pg_audience_returning_in_use_read($fetch, array $scope)
{
    $holds = " LIKE '%\\_\\_audience\\_returning%'";
    $pages = 'FROM page INNER JOIN folder ON folder.folder_id = page.page_folder';
    $failed = false;

    $rows = function ($sql) use ($fetch, &$failed) {
        $rows = call_user_func($fetch, $sql);

        if (!is_array($rows)) {
            $failed = true;
            return array();
        }

        return $rows;
    };

    if ($rows("SELECT page.page_id $pages WHERE " . $scope['live'] . ' AND ' . $scope['tree'] . $holds . ' LIMIT 1')) {
        return true;
    }

    // A page that names no design takes one from a folder above it.
    $design = "(style.style_id IN (page.page_style, page.mobile_style_id)
        OR ((page.page_style = 0 OR page.page_style IS NULL OR page.mobile_style_id = 0)
            AND EXISTS (SELECT 1 FROM folder AS above WHERE style.style_id IN (above.folder_style, above.mobile_style_id))))";
    $no_tree = '(' . $scope['tree'] . ' IS NULL OR ' . $scope['tree'] . " = '')";

    if ($rows("SELECT /* style */ style.style_id FROM style WHERE style.style_layout = 'visual_designer' AND style.style_tree_json" . $holds
        . " AND EXISTS (SELECT 1 $pages WHERE $design AND $no_tree AND " . $scope['live'] . ') LIMIT 1')) {
        return true;
    }

    // A system widget reads the condition as no value of its record; it
    // counts only as the place of a component that holds one.
    $level = array_map('intval', array_column($rows("SELECT /* holders */ id FROM shared_components WHERE tree_json" . $holds
        . " AND (system_region_config IS NULL OR system_region_config = '')"), 'id'));
    $ids = $level;

    while ($level) {
        $found = array_column($rows('SELECT /* parents */ id FROM shared_components WHERE ' . pg_tree_search_shared_ref_sql('tree_json', $level)), 'id');
        $level = array_values(array_diff(array_unique(array_map('intval', $found)), $ids));
        $ids = array_merge($ids, $level);
    }

    if ($ids) {
        $list = implode(',', $ids);

        if ($rows("SELECT /* region */ id FROM shared_components WHERE id IN ($list) AND category LIKE 'common\\_region:%' LIMIT 1")
            || $rows("SELECT /* placed */ page.page_id $pages WHERE " . $scope['live'] . ' AND ' . pg_tree_search_shared_ref_sql($scope['tree'], $ids) . ' LIMIT 1')
            || $rows("SELECT /* placed */ style.style_id FROM style WHERE " . pg_tree_search_shared_ref_sql('style.style_tree_json', $ids)
                . " AND EXISTS (SELECT 1 $pages WHERE $design AND $no_tree AND " . $scope['live'] . ') LIMIT 1')
            || ($scope['dialogs'] && $rows("SELECT /* dialog */ id FROM auto_dialogs WHERE enabled = '1' AND content = 'component' AND component_id IN ($list) LIMIT 1"))) {
            return true;
        }
    }

    return $failed ? null : false;
}

/**
 * A UTM value of this visit: the request's own parameter, else the one the
 * visit arrived with (the session, as visitor tracking keeps it). Plain
 * text, at most 100 characters.
 *
 * @param string $name utm_source or utm_campaign
 * @param array  $get     $_GET
 * @param array  $session $_SESSION['software']
 * @return string
 */
function pg_audience_utm($name, array $get, array $session)
{
    $value = '';

    if (isset($get[$name]) && is_string($get[$name]) && (trim($get[$name]) !== '')) {
        $value = $get[$name];
    } elseif (isset($session[$name]) && is_scalar($session[$name])) {
        $value = (string) $session[$name];
    }

    $value = trim(preg_replace('/[\x00-\x1F\x7F]/', '', $value));

    return function_exists('mb_substr') ? mb_substr($value, 0, 100) : substr($value, 0, 100);
}

/**
 * The values the page cache keys a copy by, for the kinds in $vary, from
 * the request: the country by includes/geo.php (as the language redirect
 * reads it), the device by the user agent. Runs in the router too.
 *
 * @param array $vary   pg_audience_cache_rule()'s vary
 * @param array $server $_SERVER
 * @return array kind => value
 */
function pg_audience_request_values(array $vary, array $server)
{
    $out = array();

    foreach ($vary as $kind) {
        if ($kind === 'country') {
            $out['country'] = pg_audience_country_value(function_exists('pg_geo_country_code') ? pg_geo_country_code() : '');
        } elseif ($kind === 'device') {
            $out['device'] = pg_audience_device(isset($server['HTTP_USER_AGENT']) ? (string) $server['HTTP_USER_AGENT'] : '');
        }
    }

    return $out;
}

/**
 * The kinds a stored copy is keyed by, cleaned: country and device only,
 * in that order. Pure.
 *
 * @param mixed $vary
 * @return array
 */
function pg_audience_vary_clean($vary)
{
    if (!is_array($vary)) {
        return array();
    }

    return array_values(array_intersect(array('country', 'device'), $vary));
}

/**
 * The name of an audience copy: the address's key joined with each kind and
 * its value. Pure.
 *
 * @param string $key    pg_page_cache_key()
 * @param array  $vary   the kinds
 * @param array  $values kind => value
 * @return string 40 hex characters
 */
function pg_audience_cache_key($key, array $vary, array $values)
{
    $parts = array((string) $key);

    foreach (pg_audience_vary_clean($vary) as $kind) {
        $parts[] = $kind . '=' . (isset($values[$kind]) ? (string) $values[$kind] : '');
    }

    return sha1(implode("\naud:", $parts));
}

/**
 * The kinds the drawn page varies by, recorded while its conditions are
 * decided (pg_audience_note()); without an argument, the list so far.
 *
 * @param array|null $kinds
 * @return array
 */
function pg_audience_cache_vary($kinds = null)
{
    static $vary = array();

    if (is_array($kinds)) {
        $vary = pg_audience_vary_clean(array_merge($vary, $kinds));
    }

    return $vary;
}

/**
 * The audience tokens the page conditions in $html read, every span counted,
 * also one a condition around it cuts: the copy a page is kept as must not
 * depend on which spans this visit reached. Pure.
 *
 * @param string $html
 * @return array
 */
function pg_audience_html_tokens($html)
{
    $html = (string) $html;

    if ((strpos($html, '<!--pg-pf:') === false)
        || !preg_match_all('/<!--pg-pf:[0-9a-f]{12}:([A-Za-z0-9_-]+)-->/', $html, $m)) {
        return array();
    }

    $tokens = array();

    foreach (array_unique($m[1]) as $spec) {
        $b64 = strtr($spec, '-_', '+/');
        $pad = strlen($b64) % 4;

        if ($pad) {
            $b64 .= str_repeat('=', 4 - $pad);
        }

        $json = base64_decode($b64, true);
        $data = ($json === false) ? null : json_decode($json, true);

        if (!is_array($data) || !isset($data['c']) || !is_array($data['c'])) {
            continue;
        }

        foreach ($data['c'] as $test) {
            $token = (is_array($test) && isset($test[0]) && is_string($test[0])) ? strtolower($test[0]) : '';

            if ((pg_audience_token_kind($token) !== '') && !in_array($token, $tokens, true)) {
                $tokens[] = $token;
            }
        }
    }

    return $tokens;
}

/**
 * The kinds a list of audience tokens reads. Pure.
 *
 * @param array $tokens
 * @return array
 */
function pg_audience_token_kinds(array $tokens)
{
    $kinds = array();

    foreach ($tokens as $token) {
        $kind = pg_audience_token_kind($token);

        if (($kind !== '') && !in_array($kind, $kinds, true)) {
            $kinds[] = $kind;
        }
    }

    return $kinds;
}

/**
 * The audience values the page conditions in $html read, token => value,
 * and, for a page drawn for a visit, how the answer may be kept
 * (pg_audience_note()).
 *
 * @param string $html
 * @param bool   $background the page is drawn for no visit
 * @return array
 */
function pg_audience_values_for($html, $background)
{
    $tokens = pg_audience_html_tokens($html);
    $values = array();

    foreach ($tokens as $token) {
        $values[$token] = pg_audience_value($token, $background);
    }

    if ($tokens && !$background) {
        pg_audience_note(pg_audience_token_kinds($tokens));
    }

    return $values;
}

/**
 * Records how the page drawn now may be kept, from the audience kinds its
 * conditions read: the kinds it varies by for the page cache, and a
 * personal answer.
 *
 * @param array $kinds
 * @return void
 */
function pg_audience_note(array $kinds)
{
    if (!$kinds) {
        return;
    }

    $rule = pg_audience_cache_rule($kinds);

    if ($rule['vary']) {
        pg_audience_cache_vary($rule['vary']);
    }

    if ($rule['personal'] && function_exists('pg_page_cache_personal')) {
        pg_page_cache_personal('audience');
    }
}

/**
 * The value of an audience token for this visit; '' for a page drawn for
 * no visit (an e-mail, the search index, the SEO score) and for any other
 * token. Read once per token and request.
 *
 * @param string $token
 * @param bool   $background the page is drawn for no visit
 * @return string
 */
function pg_audience_value($token, $background = false)
{
    static $cache = array();

    $token = strtolower((string) $token);
    $kind = pg_audience_token_kind($token);

    if ($kind === '') {
        return '';
    }

    // A widget of the designer's Preview is drawn for the visitor chosen
    // there ("Preview as"): its answer, not the operator's request, and
    // not kept, as the next widget may be drawn for another visitor.
    if (function_exists('pg_preview_as_current') && pg_preview_as_current()) {
        return pg_preview_as_audience_value($kind, pg_preview_as_viewer());
    }

    if ($background) {
        return '';
    }

    if (array_key_exists($token, $cache)) {
        return $cache[$token];
    }

    $signed_in = defined('USER_LOGGED_IN') && (USER_LOGGED_IN === true);
    $session = (isset($_SESSION['software']) && is_array($_SESSION['software'])) ? $_SESSION['software'] : array();
    $value = '';

    switch ($kind) {
        case 'returning':
            $value = pg_audience_returning_visitor();
            break;
        case 'country':
        case 'device':
            $values = pg_audience_request_values(array($kind), $_SERVER);
            $value = $values[$kind];
            break;
        case 'utm_source':
        case 'utm_campaign':
            $value = pg_audience_utm($kind, $_GET, $session);
            break;
        case 'member':
            $value = ($signed_in && defined('USER_MEMBER') && USER_MEMBER) ? '1' : '';
            break;
        case 'group':
            $contact_id = ($signed_in && defined('USER_CONTACT_ID')) ? (int) USER_CONTACT_ID : 0;
            if (($contact_id > 0) && function_exists('db_value')) {
                $value = db_value("SELECT 1 FROM contacts_contact_groups_xref WHERE contact_id = '" . $contact_id
                    . "' AND contact_group_id = '" . pg_audience_token_id($token) . "' LIMIT 1") ? '1' : '';
            }
            break;
        case 'experiment':
            if (function_exists('pg_experiment_bucket_read')) {
                $buckets = pg_experiment_bucket_read();
                $id = pg_audience_token_id($token);
                $value = isset($buckets[$id]) ? (string) $buckets[$id] : '';
            }
            break;
    }

    $cache[$token] = $value;

    return $value;
}

/**
 * The contact groups the editor lists (formMeta.contactGroups): id, name and
 * kind, 'dynamic' for a group filled by rules, else 'static' (also before
 * the upgrade added the column). The group token reads either kind the same
 * way: a rule-made membership is an xref row like a hand-made one. Pure.
 *
 * @param array $rows  contact_groups rows: id, name, kind (optional)
 * @return array list of id, name, kind
 */
function pg_audience_group_options($rows)
{
    $out = array();

    foreach ((array) $rows as $row) {
        if (!is_array($row) || ((int) ($row['id'] ?? 0) <= 0)) {
            continue;
        }

        $out[] = array(
            'id' => (int) $row['id'],
            'name' => (string) ($row['name'] ?? ''),
            'kind' => ((string) ($row['kind'] ?? '') === 'dynamic') ? 'dynamic' : 'static',
        );
    }

    return $out;
}

/**
 * The experiments the editor offers a condition on: every one not ended,
 * with its variant keys; empty before the upgrade made the tables.
 *
 * @return array list of id, name, variants (keys)
 */
function pg_audience_experiment_options()
{
    if (!function_exists('pg_schema_has') || !pg_schema_has('experiments') || !pg_schema_has('experiment_variants')) {
        return array();
    }

    $out = array();

    foreach ((array) db_items(
        "SELECT experiments.id, experiments.name, experiment_variants.variant_key
        FROM experiments
        INNER JOIN experiment_variants ON experiment_variants.experiment_id = experiments.id
        WHERE experiments.status <> 'ended'
        ORDER BY experiments.id, experiment_variants.variant_key") as $row) {
        $id = (int) $row['id'];

        if (!isset($out[$id])) {
            $out[$id] = array('id' => $id, 'name' => (string) $row['name'], 'variants' => array());
        }

        $out[$id]['variants'][] = (string) $row['variant_key'];
    }

    return array_values($out);
}
