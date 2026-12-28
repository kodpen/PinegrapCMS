<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The 404 log (2026.11.0, 11.0.30): the addresses visitors asked for that no
 * page, file or short link answers, so the ones worth keeping can become
 * redirects (a 301 short link, view_not_found_log.php).
 *
 * Only the router's hand-over to get_page.php is logged (PG_SHORT_LINK_PATH:
 * no file, no exact short link, no home page), at the three places a page
 * answers 404 once the * patterns had their chance: output_error() and
 * error() with 404, and pg_sw_item_missing(). A panel screen that says
 * "not found", get_file.php, a feed and the command line renders never reach
 * it. The address is kept in the form a short link name takes
 * (pg_short_link_path_name()): no language prefix, which the router took off
 * and a redirect puts back, no query string, at most 191 characters, and only
 * a name the short link rule accepts, so every row can become a redirect as
 * it is and a scanner's odd requests are not stored.
 *
 * Bots are not counted, as for the visitor rows (pg_request_is_automated()),
 * except search engine crawlers the firewall verified (waf_bot_verified()):
 * their 404s are what the search results will drop, so they are counted in
 * crawler_hits beside the visitors. A request the firewall already logged
 * (waf_last_rule()) is left out too.
 *
 * The write waits for the end of the request (register_shutdown_function()),
 * when the answer is known to be a 404, and uses no db() helper: a failure
 * there would end in output_error() inside an error screen. One indexed
 * UPDATE for an address seen before, an INSERT for a new one; ids therefore
 * count rows, not requests, which the row cap relies on.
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
 * Days an address stays in the log after it was last asked for.
 */
define('PG_NOT_FOUND_LOG_DAYS', 90);

/**
 * Rows the log keeps at most: past it, the addresses not asked for the
 * longest go first.
 */
define('PG_NOT_FOUND_LOG_MAX_ROWS', 10000);

/**
 * One new address in this many checks the row cap.
 */
define('PG_NOT_FOUND_LOG_CAP_SAMPLE', 20);

/**
 * The longest address kept, short_links.name's width.
 */
define('PG_NOT_FOUND_LOG_PATH_MAX', 191);

/**
 * The longest search the 404 log reads as typed or pasted: a full address,
 * percent-encoded as a browser copies it, is several times its name.
 */
define('PG_NOT_FOUND_LOG_SEARCH_INPUT_MAX', 2048);

/**
 * The state file of the daily sweep, under data/temp.
 */
define('PG_NOT_FOUND_LOG_SWEEP_STATE', 'not_found_log_sweep.json');

/**
 * True when the 2026.11.0 step (11.0.30) has created not_found_log.
 *
 * @return bool
 */
function pg_not_found_log_ready()
{
    return pg_schema_has('not_found_log', 'crawler_hits');
}

/**
 * The name a missing address is logged under, or '' when it is not logged:
 * the path in the stored form of a short link name (no / at either end, one
 * / between parts, _ for a space), and only when a short link could have it
 * (pg_short_link_name_fault()) without being a pattern, and when it is not
 * under the software directory (the panel and its files, never a page) or
 * a language directory (pg_not_found_log_reserved()).
 *
 * @param mixed         $path               The path the router looked up (PG_SHORT_LINK_PATH)
 * @param string        $software_directory SOFTWARE_DIRECTORY
 * @param string[]|null $reserved           pg_tr_reserved_names(); null asks it
 * @return string
 */
function pg_not_found_log_name($path, $software_directory = '', $reserved = null)
{
    if (!is_string($path) || !mb_check_encoding($path, 'UTF-8')) {
        return '';
    }

    $name = pg_short_link_path_name($path);

    if (pg_short_link_is_pattern($name) || (pg_short_link_name_fault($name, PG_NOT_FOUND_LOG_PATH_MAX) !== '')) {
        return '';
    }

    $software_directory = trim((string) $software_directory, '/');

    if (($software_directory !== '') && (strcasecmp(explode('/', $name, 2)[0], $software_directory) === 0)) {
        return '';
    }

    if (pg_not_found_log_reserved($name, $reserved)) {
        return '';
    }

    return $name;
}

/**
 * Whether a name's first part is a language directory, in any case. A short
 * link cannot take such a name (check_name_availability() lower-cases it and
 * asks pg_tr_is_reserved_name()), while the router knows a prefix only in
 * lower case: /EN/menu answers 404 and no redirect can be saved for it.
 *
 * @param string        $name
 * @param string[]|null $reserved pg_tr_reserved_names(); null asks it
 * @return bool
 */
function pg_not_found_log_reserved($name, $reserved = null)
{
    if ($reserved === null) {
        $reserved = function_exists('pg_tr_reserved_names') ? pg_tr_reserved_names() : array();
    }

    if (!$reserved) {
        return false;
    }

    $first = mb_strtolower(explode('/', (string) $name, 2)[0], 'UTF-8');

    return ($first !== '') && in_array($first, array_map('strval', (array) $reserved), true);
}

/**
 * The referring address as the log keeps it: scheme, host and path of an
 * http or https address, without its query string and fragment (they may
 * carry a search or a token), at most 512 characters; '' for anything else.
 *
 * @param mixed $referrer HTTP_REFERER
 * @return string
 */
function pg_not_found_log_referrer($referrer)
{
    if (!is_string($referrer) || ($referrer === '') || !mb_check_encoding($referrer, 'UTF-8')
        || (preg_match('/[\x00-\x20\x7f]/', $referrer) === 1)) {
        return '';
    }

    $parts = @parse_url($referrer);

    if (!is_array($parts) || empty($parts['host']) || !isset($parts['scheme'])
        || !in_array(strtolower((string) $parts['scheme']), array('http', 'https'), true)) {
        return '';
    }

    $kept = strtolower((string) $parts['scheme']) . '://' . strtolower((string) $parts['host'])
        . (isset($parts['port']) ? ':' . (int) $parts['port'] : '')
        . (isset($parts['path']) ? (string) $parts['path'] : '/');

    return mb_substr($kept, 0, 512, 'UTF-8');
}

/**
 * Whether a request that answers 404 is logged, and as whom: 'visitor',
 * 'crawler' (a search engine crawler the firewall verified) or '' (not
 * logged). Checked in this order:
 *
 *   method     GET and HEAD only, as for the * patterns
 *   rendering  the SEO pass, the search index or an e-mail body renders a
 *              page inside another request: the status is not its own
 *   name       pg_not_found_log_name(); '' is not logged
 *   live_page  the request opened a page (pg_rendered_page()) and the name
 *              has no / or is a page's own name (page_answers: a form item
 *              view or calendar event view page may have a / in its name):
 *              the 404 is about a record named in the query string (?r=,
 *              ?id=) of a page that is there, which no redirect fixes
 *   reshaped   the name is not the address as asked (a / at the end or
 *              doubled, which the stored form drops) and a page or file has
 *              the name (page_answers), or a page took part of the address
 *              (live_page) and its item lookup did not say that no item has
 *              the name (item_named false; true or null, a page type with no
 *              lookup, keeps it out): the slash variant of a live address
 *              failed, and a short link under the name would take the live
 *              address over
 *   token      the name is the token of a one-time short link (a link whose
 *              page or file was deleted, or which sits in the Recycle Bin,
 *              answers 404): the address is the link's secret
 *   prefetch   pg_request_is_prefetch() (includes/fn/speculation.php)
 *   waf_rule   the firewall logged this request (a signature, a rate, a bot)
 *   automated  pg_request_is_automated(); logged only as a verified crawler
 *
 * @param array $request method, rendering, name, live_page, reshaped, page_answers, item_named, token, prefetch, waf_rule, automated, verified_crawler
 * @return string
 */
function pg_not_found_log_decide($request)
{
    $request = (array) $request;
    $method = strtoupper((string) ($request['method'] ?? 'GET'));
    $name = (string) ($request['name'] ?? '');

    if ((($method !== 'GET') && ($method !== 'HEAD')) || !empty($request['rendering']) || ($name === '')) {
        return '';
    }

    if (!empty($request['live_page']) && ((strpos($name, '/') === false) || !empty($request['page_answers']))) {
        return '';
    }

    if (!empty($request['reshaped']) && (!empty($request['page_answers'])
        || (!empty($request['live_page']) && (($request['item_named'] ?? null) !== false)))) {
        return '';
    }

    if (!empty($request['token']) || !empty($request['prefetch']) || ((string) ($request['waf_rule'] ?? '') !== '')) {
        return '';
    }

    if (!empty($request['automated'])) {
        return !empty($request['verified_crawler']) ? 'crawler' : '';
    }

    return 'visitor';
}

/**
 * Whether a name has the shape of a short link token
 * (pg_short_link_new_token(): 32 bytes in URL-safe base64, 43 characters),
 * the address of a one-time link, which router.php looks up by its hash.
 * Only such a name is asked about (pg_not_found_log_token_named()). Pure.
 *
 * @param string $name
 * @return bool
 */
function pg_not_found_log_token_shaped($name)
{
    return preg_match('/^[A-Za-z0-9_-]{43}$/D', (string) $name) === 1;
}

/**
 * True when a short link has this name as its token, as router.php reads one
 * (token_hash, no name), whether the link is live, in the Recycle Bin or
 * points at a deleted page: the address is the link's secret, and the log is
 * read by every manager, the dashboard and GET /seo/not-found. db_q() only,
 * since this runs inside output_error().
 *
 * @param string $name
 * @return bool
 */
function pg_not_found_log_token_named($name)
{
    if (!pg_not_found_log_token_shaped($name) || !function_exists('pg_short_link_modes_ready') || !pg_short_link_modes_ready()) {
        return false;
    }

    $result = db_q("SELECT 1 FROM short_links WHERE (token_hash = ?) AND (name = '') LIMIT 1", array(hash('sha256', (string) $name)));

    return ($result !== false) && (mysqli_num_rows($result) > 0);
}

/**
 * The DELETE of the log rows whose address is a short link's token, recorded
 * before the log left them out (pg_not_found_log_token_named()); run by the
 * daily sweep. Pure.
 *
 * @return string
 */
function pg_not_found_log_token_rows_sql()
{
    return "DELETE not_found_log
        FROM not_found_log
        INNER JOIN short_links ON (short_links.token_hash = SHA2(not_found_log.path, 256)) AND (short_links.name = '')
        WHERE CHAR_LENGTH(not_found_log.path) = 43";
}

/**
 * Whether pg_not_found_log_decide() needs to know if a page has the name
 * (page_answers), so the query runs only then: for an address the stored form
 * changed while no page took part of it (reshaped), and for a name with a /
 * at a page that is there, as asked (live_page: a page may have a / in its
 * own name). Pure.
 *
 * @param string $name      pg_not_found_log_name()
 * @param bool   $reshaped  the name is not the address as asked
 * @param bool   $live_page the request opened a page
 * @return bool
 */
function pg_not_found_log_asks_named($name, $reshaped, $live_page)
{
    if ((string) $name === '') {
        return false;
    }

    if ($live_page) {
        return !$reshaped && (strpos((string) $name, '/') !== false);
    }

    return (bool) $reshaped;
}

/**
 * Whether pg_not_found_log_mark() asks the item lookup of the page that took
 * part of the address (pg_not_found_log_item_named()): only for a name the
 * stored form changed (reshaped: /blog/post/ kept as blog/post) at a live page
 * (live_page), with an item part after the page's name. Pure.
 *
 * @param string $name      pg_not_found_log_name()
 * @param bool   $reshaped  the name is not the address as asked
 * @param bool   $live_page the request opened a page
 * @return bool
 */
function pg_not_found_log_asks_item($name, $reshaped, $live_page)
{
    $name = (string) $name;

    return $reshaped && $live_page && ($name !== '') && (strpos($name, '/') !== false);
}

/**
 * The item lookup a page type has for the part of an address after its name:
 * 'form_record' for a classic form list view (get_page.php sends
 * /<list>/<address name> to its record), '' for every other type. A page built
 * in the visual editor reads the part in its widgets while it is drawn, and a
 * catalog page answers an unknown item itself: neither has a lookup to ask
 * at the end of a request, so their slash variants stay out of the log. Pure.
 *
 * @param string $page_type page.page_type
 * @return string
 */
function pg_not_found_log_item_lookup($page_type)
{
    return ((string) $page_type === 'form list view') ? 'form_record' : '';
}

/**
 * Whether the address without the slash names an item of the page it starts
 * with: true (an item has the name), false (none has: the address without the
 * slash answers 404 too), null (the page type has no lookup,
 * pg_not_found_log_item_lookup()). Reads what get_page.php's form list view
 * case reads: the list's form (collection a), whether its pretty URLs are on
 * (a title field), then a record of that address name or one that had it
 * before (form_old_address, sent on with a 301). With pretty URLs off the
 * address is a page name of its own (pg_not_found_log_page_named()). Asked only
 * when pg_not_found_log_asks_item() says so; db_q() only, since this runs
 * inside output_error().
 *
 * @param string $name pg_not_found_log_name()
 * @return bool|null
 */
function pg_not_found_log_item_named($name)
{
    $name = (string) $name;
    $slash = strpos($name, '/');

    if ($slash === false) {
        return null;
    }

    $result = db_q("SELECT page_id, page_type FROM page WHERE page_name = ? LIMIT 1", array((string) substr($name, 0, $slash)));
    $page = $result ? mysqli_fetch_assoc($result) : null;

    if (!is_array($page) || (pg_not_found_log_item_lookup($page['page_type']) !== 'form_record')) {
        return null;
    }

    $result = db_q(
        "SELECT form_list_view_pages.custom_form_page_id
        FROM form_list_view_pages
        WHERE
            (form_list_view_pages.page_id = ?)
            AND (form_list_view_pages.collection = 'a')
        LIMIT 1",
        array((string) (int) $page['page_id']));
    $row = $result ? mysqli_fetch_row($result) : null;
    $form_page_id = is_array($row) ? (int) $row[0] : 0;

    if ($form_page_id <= 0) {
        return null;
    }

    $result = db_q(
        "SELECT
            (SELECT pretty_urls FROM custom_form_pages WHERE page_id = ?),
            (SELECT COUNT(*) FROM form_fields WHERE (page_id = ?) AND (rss_field = 'title'))",
        array((string) $form_page_id, (string) $form_page_id));
    $row = $result ? mysqli_fetch_row($result) : null;

    if (!is_array($row)) {
        return null;
    }

    if (((int) $row[0] !== 1) || ((int) $row[1] === 0)) {
        return pg_not_found_log_page_named($name);
    }

    $address_name = trim((string) substr($name, $slash + 1));
    $result = db_q("SELECT 1 FROM forms WHERE (page_id = ?) AND (address_name = ?) LIMIT 1", array((string) $form_page_id, $address_name));

    if ($result === false) {
        return null;
    }

    if (mysqli_num_rows($result) > 0) {
        return true;
    }

    if (function_exists('pg_record_old_address_ready') && pg_record_old_address_ready()) {
        $result = db_q(
            "SELECT 1 FROM form_old_address
            WHERE (page_id = ?) AND (address_name = ?)
            LIMIT 1",
            array((string) $form_page_id, $address_name));

        if ($result === false) {
            return null;
        }

        if (mysqli_num_rows($result) > 0) {
            return true;
        }
    }

    return false;
}

/**
 * True when a page or a file has this name: /handbook.pdf/ is the slash
 * variant of a live file as /blog/post/ is of a live page, and no short link
 * can take a file's name either (check_name_availability()). Asked only when
 * pg_not_found_log_asks_named() says so; db_q(), not a db() helper, since
 * this runs inside output_error().
 *
 * @param string $name
 * @return bool
 */
function pg_not_found_log_page_named($name)
{
    $result = db_q("SELECT 1 FROM page WHERE page_name = ? LIMIT 1", array((string) $name));

    if (($result !== false) && (mysqli_num_rows($result) > 0)) {
        return true;
    }

    $result = db_q("SELECT 1 FROM files WHERE name = ? LIMIT 1", array((string) $name));

    return ($result !== false) && (mysqli_num_rows($result) > 0);
}

/**
 * True for an AI assistant fetching a page a person asked it about
 * (ChatGPT-User, Claude-User, Perplexity-User): the firewall verifies it like
 * a crawler, but it is not one, so its 404 is not counted as a search
 * engine's. The intent is read from the user agent's token, as the firewall
 * reads it (waf_ai_bots()); the verification proved who sent it.
 *
 * @param string $user_agent
 * @return bool
 */
function pg_not_found_log_ai_fetcher($user_agent)
{
    if (!function_exists('waf_ai_bots')) {
        return false;
    }

    foreach (waf_ai_bots() as $token => $bot) {
        if (($bot['setting'] === 'waf_allow_ai_fetchers') && (stripos((string) $user_agent, $token) !== false)) {
            return true;
        }
    }

    return false;
}

/**
 * The address this request is logged under, held until the end of the
 * request: array('name', 'referrer', 'class'), or null.
 *
 * @param array|null $set
 * @return array|null
 */
function pg_not_found_log_pending($set = null)
{
    static $pending = null;

    if ($set !== null) {
        $pending = $set;
    }

    return $pending;
}

/**
 * Called where a page answers 404, right after pg_short_link_not_found() had
 * its chance (output_error(), error(), pg_sw_item_missing()): decides whether
 * the request is logged and leaves the write for the end of the request,
 * when the answer is known to be a 404 (pg_not_found_log_write()). Once per
 * request: the error page drawn for the 404 may report a missing record of
 * its own. Runs no query but the schema probe, which the short link check
 * before it has usually cached, and the page and item lookups a reshaped
 * name asks for (pg_not_found_log_asks_named(), pg_not_found_log_asks_item()).
 *
 * @return void
 */
function pg_not_found_log_mark()
{
    static $marked = false;

    if ($marked) {
        return;
    }

    $marked = true;

    if (!defined('PG_SHORT_LINK_PATH') || (PHP_SAPI === 'cli')) {
        return;
    }

    if (!isset(db::$con) || !db::$con) {
        return;
    }

    $context = function_exists('pg_sw_render_context') ? pg_sw_render_context() : array();
    $automated = function_exists('pg_request_is_automated') && pg_request_is_automated();
    $name = pg_not_found_log_name(PG_SHORT_LINK_PATH, defined('SOFTWARE_DIRECTORY') ? SOFTWARE_DIRECTORY : '');
    $live_page = function_exists('pg_rendered_page') && (pg_rendered_page() > 0);
    $reshaped = ($name !== '') && ($name !== str_replace(' ', '_', (string) PG_SHORT_LINK_PATH));
    $user_agent = isset($_SERVER['HTTP_USER_AGENT']) ? (string) $_SERVER['HTTP_USER_AGENT'] : '';

    $request = array(
        'method'           => isset($_SERVER['REQUEST_METHOD']) ? (string) $_SERVER['REQUEST_METHOD'] : 'GET',
        'rendering'        => (function_exists('pg_seo_rendering') && pg_seo_rendering()) || defined('UPDATE_SEARCH_INDEX') || !empty($context['email']),
        'name'             => $name,
        'live_page'        => $live_page,
        'reshaped'         => $reshaped,
        'page_answers'     => pg_not_found_log_asks_named($name, $reshaped, $live_page) && pg_not_found_log_page_named($name),
        'prefetch'         => pg_request_is_prefetch($_SERVER),
        'waf_rule'         => function_exists('waf_last_rule') ? waf_last_rule() : '',
        'automated'        => $automated,
        'verified_crawler' => $automated && function_exists('waf_bot_verified') && waf_bot_verified() && (waf_signed_agent() === '') && !pg_not_found_log_ai_fetcher($user_agent),
        'item_named'       => false,
        'token'            => false,
    );

    // The slash variant of an address under a live page (/blog/post/) is
    // recorded only when no item has the name. The decision is first taken as
    // if none had, so the lookup runs only for a request it would record.
    $class = pg_not_found_log_decide($request);

    if (($class !== '') && pg_not_found_log_asks_item($name, $reshaped, $live_page)) {
        $request['item_named'] = pg_not_found_log_item_named($name);
        $class = pg_not_found_log_decide($request);
    }

    // A one-time link's token is looked up only for a name of its shape that
    // would be recorded.
    if (($class !== '') && pg_not_found_log_token_shaped($name)) {
        $request['token'] = pg_not_found_log_token_named($name);
        $class = pg_not_found_log_decide($request);
    }

    if (($class === '') || !pg_not_found_log_ready()) {
        return;
    }

    pg_not_found_log_pending(array(
        'name'     => $name,
        'referrer' => pg_not_found_log_referrer(isset($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : ''),
        'class'    => $class,
    ));

    register_shutdown_function('pg_not_found_log_write');
}

/**
 * The end-of-request write of the address pg_not_found_log_mark() held: only
 * when the answer went out as a 404 (a header already sent, or a redirect
 * after all, is not one). An address seen before is one UPDATE; a new one is
 * an INSERT, whose ON DUPLICATE KEY covers two first requests at once.
 * db_q() only: a db() helper ends in output_error() on a failure, and an
 * exit() here would stop every shutdown function after this one.
 *
 * @return void
 */
function pg_not_found_log_write()
{
    $pending = pg_not_found_log_pending();

    if (!is_array($pending) || ((int) http_response_code() !== 404) || !isset(db::$con) || !db::$con) {
        return;
    }

    $name = (string) $pending['name'];
    $key = sha1($name);
    $crawler = ($pending['class'] === 'crawler') ? 1 : 0;
    $now = time();
    $referrer = (string) $pending['referrer'];

    // A row past the retention period (no cron, or the sweep not there yet)
    // starts over, as if the sweep had removed it. last_seen is assigned last:
    // the conditions before it read the stored value.
    $since = (string) pg_not_found_log_since($now);
    $stale = "last_seen < ?";

    $updated = db_q(
        "UPDATE not_found_log
        SET
            hit_count = IF(" . $stale . ", 1, hit_count + 1),
            crawler_hits = IF(" . $stale . ", ?, crawler_hits + ?),
            first_seen = IF(" . $stale . ", ?, first_seen),
            referrer = IF(" . $stale . " OR referrer = '', ?, referrer),
            last_seen = ?
        WHERE path_key = ?",
        array($since, $since, (int) $crawler, (int) $crawler, $since, (string) $now, $since, $referrer, (string) $now, (string) $key));

    if ($updated === false) {
        pg_not_found_log_failure('counting an address');
        return;
    }

    // hit_count always changes, so no row changed means no row.
    if (mysqli_affected_rows(db::$con) > 0) {
        return;
    }

    $inserted = db_q(
        "INSERT INTO not_found_log (path_key, path, referrer, hit_count, crawler_hits, first_seen, last_seen)
        VALUES (?, ?, ?, 1, ?, ?, ?)
        ON DUPLICATE KEY UPDATE
            hit_count = hit_count + 1,
            crawler_hits = crawler_hits + ?,
            last_seen = ?",
        array((string) $key, $name, $referrer, (int) $crawler, (string) $now, (string) $now, (int) $crawler, (string) $now));

    if ($inserted === false) {
        pg_not_found_log_failure('adding an address');
        return;
    }

    if ((mysqli_affected_rows(db::$con) === 1) && (mt_rand(1, PG_NOT_FOUND_LOG_CAP_SAMPLE) === 1)) {
        pg_not_found_log_cap((int) mysqli_insert_id(db::$con));
    }
}

/**
 * Keeps the log under PG_NOT_FOUND_LOG_MAX_ROWS: the addresses not asked for
 * the longest go, a thousand at a time. Repeats update their row in place, so
 * ids count rows ever added, and a table whose newest id is under the cap
 * cannot be over it; only past that is the row at the cap read, along the
 * last_seen index. The cut is by last_seen, not by id as the firewall log's
 * is: the oldest rows here are the broken links asked for the longest, the
 * ones most worth a redirect.
 *
 * @param int $newest_id The id just added (0: read the largest)
 * @return int rows removed
 */
function pg_not_found_log_cap($newest_id = 0)
{
    if (!isset(db::$con) || !db::$con) {
        return 0;
    }

    if ((int) $newest_id <= 0) {
        $result = @mysqli_query(db::$con, "SELECT MAX(id) FROM not_found_log");
        $row = $result ? mysqli_fetch_row($result) : null;
        $newest_id = is_array($row) ? (int) $row[0] : 0;
    }

    if ((int) $newest_id <= PG_NOT_FOUND_LOG_MAX_ROWS) {
        return 0;
    }

    // The last row the cap keeps; rows asked for in the same second as it
    // stay with it.
    $result = @mysqli_query(db::$con,
        "SELECT last_seen FROM not_found_log
        ORDER BY last_seen DESC
        LIMIT 1 OFFSET " . ((int) PG_NOT_FOUND_LOG_MAX_ROWS - 1));

    if ($result === false) {
        pg_not_found_log_failure('reading the row cap');
        return 0;
    }

    $row = mysqli_fetch_row($result);

    if (!is_array($row)) {
        return 0;
    }

    if (db_q("DELETE FROM not_found_log WHERE last_seen < ? ORDER BY last_seen LIMIT 1000", array((string) (int) $row[0])) === false) {
        pg_not_found_log_failure('keeping the row cap');
        return 0;
    }

    return max(0, (int) mysqli_affected_rows(db::$con));
}

/**
 * A failed query of the log goes to the PHP error log; the request goes on.
 *
 * @param string $step
 * @return void
 */
function pg_not_found_log_failure($step)
{
    if (!function_exists('pg_error_write') || !function_exists('pg_error_entry')) {
        return;
    }

    pg_error_write(pg_error_entry(
        'warning',
        'E_USER_WARNING',
        '404 log: ' . $step . ' failed: ' . mysqli_error(db::$con),
        __FILE__,
        __LINE__,
        array()));
}

/**
 * The oldest last_seen the log shows: what is older is past the retention
 * period, whether or not the general job has removed it yet.
 *
 * @param int $now
 * @return int
 */
function pg_not_found_log_since($now = 0)
{
    return (((int) $now > 0) ? (int) $now : time()) - (PG_NOT_FOUND_LOG_DAYS * 86400);
}

/**
 * Where the daily sweep keeps when it last finished.
 *
 * @return string
 */
function pg_not_found_log_sweep_file()
{
    return PG_FUNCTIONS_DIR . '/data/temp/' . PG_NOT_FOUND_LOG_SWEEP_STATE;
}

/**
 * Whether the daily sweep is owed: it has not run in the last day.
 *
 * @return bool
 */
function pg_not_found_log_sweep_due()
{
    if (!pg_not_found_log_ready()) {
        return false;
    }

    $state = @json_decode((string) @file_get_contents(pg_not_found_log_sweep_file()), true);
    $done = (is_array($state) && isset($state['done_at'])) ? (int) $state['done_at'] : 0;

    return $done < (time() - 86400);
}

/**
 * The daily pass (job.php): the addresses not asked for in
 * PG_NOT_FOUND_LOG_DAYS days go, five thousand at a time within the time
 * budget, then the row cap and the addresses that are a short link's token. Writes the state file when through.
 *
 * @param int $seconds
 * @return int rows removed
 */
function pg_not_found_log_sweep($seconds = 5)
{
    if (!pg_not_found_log_ready()) {
        return 0;
    }

    $removed = 0;
    $deadline = microtime(true) + max(1, (int) $seconds);
    $through = false;

    while (microtime(true) < $deadline) {
        if (db_q("DELETE FROM not_found_log WHERE last_seen < ? LIMIT 5000", array((string) pg_not_found_log_since())) === false) {
            pg_not_found_log_failure('removing old addresses');
            return $removed;
        }

        $affected = (int) mysqli_affected_rows(db::$con);
        $removed += max(0, $affected);

        if ($affected < 5000) {
            $through = true;
            break;
        }
    }

    if (!$through) {
        return $removed;
    }

    $removed += pg_not_found_log_cap();

    // A one-time link's token recorded before the log left such addresses out.
    if (pg_short_link_modes_ready()) {
        if (db_q(pg_not_found_log_token_rows_sql()) === false) {
            pg_not_found_log_failure('removing short link tokens');
        } else {
            $removed += max(0, (int) mysqli_affected_rows(db::$con));
        }
    }

    $file = pg_not_found_log_sweep_file();

    if (!is_dir(dirname($file))) {
        @mkdir(dirname($file), 0755, true);
    }

    @file_put_contents($file, json_encode(array('done_at' => time())), LOCK_EX);

    return $removed;
}

/**
 * The column GET /seo/not-found sorts by: hits (most first), last_seen or
 * first_seen (newest first); hits for anything else.
 *
 * @param string $sort
 * @return string
 */
function pg_not_found_log_sort_column($sort)
{
    $columns = array('hits' => 'hit_count', 'last_seen' => 'last_seen', 'first_seen' => 'first_seen');

    return isset($columns[$sort]) ? $columns[$sort] : 'hit_count';
}

/**
 * The condition of who asked, as the 404 log's "Who asked" filter applies
 * it: 'visitors' keeps an address with at least one request that was not a
 * verified crawler, 'crawlers' one with at least one that was; '' for
 * anything else (everyone). Pure.
 *
 * @param mixed $who
 * @return string
 */
function pg_not_found_log_who_sql($who)
{
    $conditions = array('visitors' => 'hit_count > crawler_hits', 'crawlers' => 'crawler_hits > 0');

    return (is_string($who) && isset($conditions[$who])) ? $conditions[$who] : '';
}

/**
 * One page of GET /seo/not-found, keyset paged on the sort column with the id
 * as the tie, both descending: the rows inside the retention period and asked
 * for at or after $since, of who asked as the log's filter reads $who
 * (pg_not_found_log_who_sql()), with $search in the address as the log's
 * screen searches it (pg_not_found_log_condition()). $rows is the page plus
 * one, so the caller knows whether there is more.
 *
 * @param string     $sort   pg_not_found_log_sort_column()
 * @param int        $since  a unix time, 0 for the whole period
 * @param array|null $cursor api_cursor_decode(): array('v' => the sort value, 'i' => the id)
 * @param int        $rows
 * @param int        $now
 * @param string     $who    '', 'visitors' or 'crawlers'
 * @param string     $search a part of the address, or a full one
 * @return string
 */
function pg_not_found_log_page_sql($sort, $since = 0, $cursor = null, $rows = 51, $now = 0, $who = '', $search = '')
{
    $column = pg_not_found_log_sort_column($sort);
    $where = array(pg_not_found_log_where(array(
        'since' => max((int) $since, pg_not_found_log_since($now)),
        'who' => $who,
        'search' => (string) $search,
        'turkish' => (trim((string) $search) !== '') ? pg_list_search_turkish_charset() : '',
    )));

    if (is_array($cursor) && isset($cursor['v'], $cursor['i'])) {
        $value = (int) $cursor['v'];
        $id = (int) $cursor['i'];
        $where[] = "(" . $column . " < '" . $value . "' OR (" . $column . " = '" . $value . "' AND id < '" . $id . "'))";
    }

    return "SELECT id, path, referrer, hit_count, crawler_hits, first_seen, last_seen
        FROM not_found_log
        WHERE " . implode(' AND ', $where) . "
        ORDER BY " . $column . " DESC, id DESC
        LIMIT " . max(1, (int) $rows);
}

/**
 * The search of the 404 log as typed or pasted, trimmed and bounded by
 * PG_NOT_FOUND_LOG_SEARCH_INPUT_MAX; '' when it is not one string. Cut to a
 * name's width only once read in the stored form (pg_not_found_log_where()):
 * cut before, a pasted full address lost the end of its path, and a cut
 * inside a %XX sequence left it encoded, so it matched no row. Pure.
 *
 * @param mixed $value $_GET['q']
 * @return string
 */
function pg_not_found_log_search_input($value)
{
    return is_string($value) ? mb_substr(trim($value), 0, PG_NOT_FOUND_LOG_SEARCH_INPUT_MAX, 'UTF-8') : '';
}

/**
 * The WHERE of a list of the log: the retention period always, then who
 * asked ('visitors': at least one request that was not a verified crawler,
 * 'crawlers': at least one that was) and the part of the address searched
 * for. The search is read in the stored form (pg_short_link_name_from_address():
 * the list shows "/name" and a pasted full address keeps only its path), at
 * most 191 characters, the column's width, and matched by the panel's list
 * rule (pg_list_search_where(): I and ı under Turkish case rules when
 * 'turkish' names the connection charset).
 *
 * @param array $filters since (int), who, search, turkish
 *                       (pg_list_search_turkish_charset(), '' by default)
 * @return string
 */
function pg_not_found_log_where($filters)
{
    $condition = pg_not_found_log_condition($filters);
    $pieces = explode('?', $condition['sql']);
    $sql = array_shift($pieces);

    foreach ($pieces as $i => $piece) {
        $sql .= "'" . e((string) $condition['params'][$i]) . "'" . $piece;
    }

    return $sql;
}

/**
 * The condition of pg_not_found_log_where() with its searched values as ?
 * placeholders, as db_q() and the list table driver bind them.
 *
 * @param array $filters as pg_not_found_log_where()
 * @return array array('sql', 'params')
 */
function pg_not_found_log_condition($filters)
{
    $filters = (array) $filters;
    $where = array("last_seen >= '" . (int) ($filters['since'] ?? 0) . "'");
    $params = array();

    $asked = pg_not_found_log_who_sql($filters['who'] ?? '');

    if ($asked !== '') {
        $where[] = $asked;
    }

    $search = is_string($filters['search'] ?? null) ? pg_short_link_name_from_address($filters['search']) : '';
    $search = mb_substr($search, 0, PG_NOT_FOUND_LOG_PATH_MAX, 'UTF-8');

    if ($search !== '') {
        $condition = pg_list_search_where(array($search), array('path'), array(), (string) ($filters['turkish'] ?? ''));
        $where[] = $condition['sql'];
        $params = $condition['params'];
    }

    return array('sql' => implode(' AND ', $where), 'params' => $params);
}

/**
 * What answers each logged name now, by the router's comparison
 * (pg_short_link_keys()): name => array('state' => 'redirect' (a short link
 * has it, so the router answers before any 404), 'binned' (a short link in
 * the Recycle Bin holds the name, so no new one can take it, and the address
 * still answers 404 when no page, file or pattern does), 'gone' (a live
 * short link has it but its page or file was deleted, so the router drops it
 * and the address answers 404 when no page, file or pattern does; the link
 * is the one to edit), 'page' or 'file'
 * (one has the name now), 'pattern' (a live short link with a * matches it,
 * pg_short_link_match_in()), 'id' => the short link's id or 0; 'reserved': the first part is a language
 * directory, so no short link can take the name). A name nothing answers is
 * left out. A pattern is
 * asked last, as the router asks it: an exact link made for a name a pattern
 * already answers would take the address from the pattern.
 *
 * @param string[] $names
 * @return array
 */
function pg_not_found_log_answers($names)
{
    $names = array_values(array_unique(array_filter(array_map('strval', (array) $names), 'strlen')));
    $out = array();

    if (!$names) {
        return $out;
    }

    // Names the router finds for one another share a key, and all of them
    // take the state.
    $by_key = array();

    foreach (pg_short_link_keys($names) as $name => $key) {
        $by_key[$key][] = (string) $name;
    }
    $recycled = pg_schema_has('short_links', 'recycled');

    // A name under a language directory cannot become a short link, so the
    // screen says so instead of offering a form that refuses it. Rows logged
    // before the log skipped such names show it until they age out.
    foreach ($names as $name) {
        if (pg_not_found_log_reserved($name)) {
            $out[$name] = array('state' => 'reserved', 'id' => 0);
        }
    }

    foreach (array_chunk($names, 200) as $chunk) {
        $in = "'" . implode("', '", array_map('e', $chunk)) . "'";
        $found = array(
            // The destination's page and file names, joined as router.php
            // reads them, tell a link whose page or file was deleted.
            'short_link' => db_items("SELECT short_links.id, short_links.name" . ($recycled ? ", short_links.recycled" : "") . ",
                    short_links.destination_type, page.page_name, files.name AS file_name
                FROM short_links
                LEFT JOIN page ON short_links.page_id = page.page_id
                LEFT JOIN files ON short_links.file_id = files.id
                WHERE short_links.name IN ($in) AND short_links.destination_type <> 'workspace_guest'"),
            'page'       => db_items("SELECT page_name AS name FROM page WHERE page_name IN ($in)"),
            'file'       => db_items("SELECT name FROM files WHERE name IN ($in)"),
        );

        foreach ($found as $type => $rows) {
            pg_short_link_keys(array_column($rows, 'name'));

            foreach ($rows as $row) {
                $key = pg_short_link_key((string) $row['name']);

                if (!isset($by_key[$key])) {
                    continue;
                }

                foreach ($by_key[$key] as $logged) {
                    $out[$logged] = pg_not_found_log_answer_take(isset($out[$logged]) ? $out[$logged] : null, $type, $row);
                }
            }
        }
    }

    $open = pg_not_found_log_pattern_open($names, $out);

    if (!$open) {
        return $out;
    }

    // The live patterns, as pg_short_link_not_found() reads them: not in the
    // Recycle Bin, not expired, at most PG_SHORT_LINK_PATTERN_LIMIT.
    // The destination's page and file names, joined as the router's pattern
    // pass reads them, tell a pattern that has no address to send to.
    $live = $recycled ? " AND short_links.recycled = '0'" : "";
    $unexpired = pg_short_link_modes_ready() ? " AND (short_links.expires_at = '0' OR short_links.expires_at > '" . time() . "')" : "";
    $patterns = pg_short_link_redirects_ready()
        ? db_items("SELECT short_links.id, short_links.name, short_links.destination_type,
                short_links.page_id, short_links.file_id, page.page_name, files.name AS file_name
            FROM short_links
            LEFT JOIN page ON short_links.page_id = page.page_id
            LEFT JOIN files ON short_links.file_id = files.id
            WHERE short_links.is_pattern = '1' AND short_links.destination_type <> 'workspace_guest'" . $live . $unexpired . "
            ORDER BY short_links.id
            LIMIT " . PG_SHORT_LINK_PATTERN_LIMIT)
        : array();

    if (!$patterns) {
        return $out;
    }

    $index = array('exact' => array(), 'patterns' => pg_short_link_sort_patterns($patterns));

    foreach ($open as $name) {
        $match = pg_short_link_match_in($name, $index, false);

        if ($match !== null) {
            $out[$name] = pg_not_found_log_pattern_take($match['link']);
        }
    }

    return $out;
}

/**
 * The state of a logged name the first matching * pattern takes
 * (pg_not_found_log_answers()): 'pattern' when it sends the visitor on, or
 * 'gone' with 'pattern' => true when its page or file was deleted or sits in
 * the Recycle Bin. pg_short_link_location() has no address for such a link,
 * so pg_short_link_not_found() gives up at that first match and the address
 * keeps answering 404; the link is the one to edit. Pure.
 *
 * @param array $link id, destination_type, page_id, page_name, file_id, file_name
 * @return array
 */
function pg_not_found_log_pattern_take($link)
{
    if (pg_short_link_destination_gone($link) || (pg_short_link_binned_original($link) !== '')) {
        return array('state' => 'gone', 'id' => (int) $link['id'], 'pattern' => true);
    }

    return array('state' => 'pattern', 'id' => (int) $link['id']);
}

/**
 * The state a logged name takes when a short link, page or file row of the
 * same key is found (pg_not_found_log_answers()), the short links read
 * first. A live link wins over one in the Recycle Bin of the same name and
 * answers before a page. A binned link does not answer: router.php goes on
 * to the page lookup, so a page or file with the name replaces it. Nor does
 * a live link whose page or file was deleted (gone): the router drops it
 * (pg_short_link_destination_gone()) and goes on the same way; it is still
 * the link to edit, so it wins over a binned one. Pure.
 *
 * @param array|null $held what the name has so far
 * @param string     $type short_link, page or file
 * @param array      $row  the row found (id, recycled, destination_type,
 *                         page_name and file_name for a short link)
 * @return array
 */
function pg_not_found_log_answer_take($held, $type, $row)
{
    if ($type === 'short_link') {
        if (is_array($held) && ($held['state'] === 'redirect')) {
            return $held;
        }

        if (!empty($row['recycled'])) {
            return (is_array($held) && ($held['state'] === 'gone')) ? $held : array('state' => 'binned', 'id' => (int) $row['id']);
        }

        return array('state' => pg_short_link_destination_gone($row) ? 'gone' : 'redirect', 'id' => (int) $row['id']);
    }

    if (!is_array($held) || ($held['state'] === 'binned') || ($held['state'] === 'gone')) {
        return array('state' => (string) $type, 'id' => 0);
    }

    return $held;
}

/**
 * The names a live * pattern may still answer: those nothing answers yet and
 * those only a short link in the Recycle Bin or one whose page or file was
 * deleted holds, which the router passes over to the patterns. Pure.
 *
 * @param string[] $names
 * @param array    $out   name => state so far
 * @return string[]
 */
function pg_not_found_log_pattern_open($names, $out)
{
    $open = array();

    foreach ((array) $names as $name) {
        if (!isset($out[$name]) || in_array($out[$name]['state'], array('binned', 'gone'), true)) {
            $open[] = (string) $name;
        }
    }

    return $open;
}

/**
 * The short link screen opened to make a logged address a redirect: the name
 * filled in and the answer set to 301; the operator picks where it leads and
 * the screen's own checks apply on save.
 *
 * @param string $name
 * @param string $send_to the filtered log the screen comes back to; '' for
 *                        the short link list
 * @return string a relative address, not escaped for HTML
 */
function pg_not_found_log_redirect_url($name, $send_to = '')
{
    $query = array('name' => (string) $name, 'redirect_code' => 301);

    if ((string) $send_to !== '') {
        $query['send_to'] = (string) $send_to;
    }

    return 'add_short_link.php?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
}

/**
 * The liveform whose notices the screen a short link save or delete lands on
 * prints: the 404 log's when send_to is the log, else the short link list's.
 *
 * @param string $send_to pg_send_to_url('') of the short link screen
 * @return string
 */
function pg_short_link_return_form($send_to)
{
    $path = parse_url((string) $send_to, PHP_URL_PATH);

    return (is_string($path) && (basename($path) === 'view_not_found_log.php')) ? 'view_not_found_log' : 'view_short_links';
}
