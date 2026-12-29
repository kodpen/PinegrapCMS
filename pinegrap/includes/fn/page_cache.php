<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Anonymous page cache: which page answers may be kept by a shared cache, the
 * standard headers that let a CDN or reverse proxy keep them, and Pinegrap's
 * own copies on disk that router.php answers from.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// A module of functions.php. PAGE_CACHE_TTL in data/config.php (Site
// Settings, Features, Page Cache) is the lifetime in seconds; 0 or missing is
// off, and then nothing here changes a response.
//
// While it is on, get_page.php asks pg_page_cache_apply() about every page it
// is about to print. A page drawn the same for every anonymous visitor goes out
// with "Cache-Control: public, max-age=0, s-maxage=<ttl>", no Set-Cookie and
// the per-session CSRF token taken out of its inline script; everything else
// keeps PHP's no-store session headers. Every rule fails closed: a session key,
// cookie or flag the gate does not know makes the answer personal.
//
// The pg_nc cookie marks a browser whose session is personal (a cart, a
// sign-in, a notice), so a cache in front can pass its requests through
// without reading the session.
if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The forwarded-scheme parser the key reads the proxy's word with. Loaded
// here too: the router loads this module without functions.php.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/request_scheme.php');

// The audience conditions' cache rule: a page shown by country or device is
// kept as one copy per value, which the router finds by them.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_audience.php');

// The language redirect's referer and switch rules, for the lookup's check
// that a change of language reaches the page hook which remembers it.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/language_redirect.php');

// Longest lifetime, in seconds, a shared cache may keep a page.
define('PG_PAGE_CACHE_TTL_MAX', 3600);

// Shortest lifetime the settings screen stores, and what it offers first.
define('PG_PAGE_CACHE_TTL_MIN', 30);
define('PG_PAGE_CACHE_TTL_DEFAULT', 120);

// The marker cookie of a personal session.
define('PG_PAGE_CACHE_MARKER', 'pg_nc');

/**
 * A lifetime as stored in data/config.php, made safe: an integer from 0 to
 * PG_PAGE_CACHE_TTL_MAX, 0 for anything that is not a whole number.
 *
 * @param mixed $raw
 * @return int
 */
function pg_page_cache_ttl_value($raw)
{
    if (is_int($raw)) {
        $ttl = $raw;
    } elseif (is_string($raw) && preg_match('/^\s*\d{1,9}\s*$/', $raw)) {
        $ttl = (int) trim($raw);
    } else {
        return 0;
    }

    return max(0, min(PG_PAGE_CACHE_TTL_MAX, $ttl));
}

/**
 * The lifetime in force on this request; 0 means the cache is off.
 *
 * @return int
 */
function pg_page_cache_ttl()
{
    return pg_page_cache_ttl_value(defined('PAGE_CACHE_TTL') ? PAGE_CACHE_TTL : 0);
}

/**
 * The lifetime the settings screen stores: 0 with the switch off; otherwise
 * the typed number of seconds, held between the minimum and the maximum, or,
 * when nothing usable was typed, the lifetime in force or the default.
 *
 * @param mixed $enabled the switch
 * @param mixed $posted  the typed lifetime
 * @param int   $current the lifetime in force
 * @return int
 */
function pg_page_cache_ttl_from_form($enabled, $posted, $current)
{
    if (!$enabled) {
        return 0;
    }

    $posted = is_string($posted) ? trim($posted) : '';

    if (($posted !== '') && ctype_digit($posted) && (strlen($posted) <= 9)) {
        return max(PG_PAGE_CACHE_TTL_MIN, min(PG_PAGE_CACHE_TTL_MAX, (int) $posted));
    }

    $current = (int) $current;

    return ($current > 0) ? max(PG_PAGE_CACHE_TTL_MIN, min(PG_PAGE_CACHE_TTL_MAX, $current)) : PG_PAGE_CACHE_TTL_DEFAULT;
}

/**
 * Marks this answer as drawn for this visitor, or, without an argument,
 * returns the first reason given ('' when none was), which the header names.
 * Called by the renderers whose output depends on who asks: the first-visit
 * language redirect and the PHP a designer wrote into a page.
 *
 * @param string|null $reason
 * @return string
 */
function pg_page_cache_personal($reason = null)
{
    $reasons = &pg_page_cache_personal_reasons();

    if ($reason !== null) {
        $reason = preg_replace('/[^a-z0-9_]/', '', strtolower((string) $reason));
        $reason = ($reason === '') ? 'personal' : $reason;

        if (!in_array($reason, $reasons, true)) {
            $reasons[] = $reason;
        }
    }

    return $reasons[0] ?? '';
}

/**
 * Takes one reason back: what it named was taken out of the page.
 *
 * @param string $reason
 */
function pg_page_cache_personal_forget($reason)
{
    $reasons = &pg_page_cache_personal_reasons();
    $reasons = array_values(array_diff($reasons, array($reason)));
}

/**
 * Every reason this answer was marked with, in the order they came: a value
 * that is taken out of the copy ends its own reason, never another one.
 *
 * @return string[] by reference
 */
function &pg_page_cache_personal_reasons()
{
    static $reasons = array();

    return $reasons;
}

/**
 * Whether a session holds nothing but what every anonymous visitor's session
 * holds: the CSRF token, the device type and what visitor tracking keeps.
 * The favourites cookie a visitor's first save started (wishlist_cookie)
 * counts too: it is the session's copy of the pg_wishlist cookie, which no
 * stored page is drawn from (the hearts are filled in by script).
 * visit_start_timestamp is the auto dialogs' old visit start: no page reads
 * it any more (the script keeps its own in sessionStorage), and a session
 * started before that change still holds it until it ends.
 * The question of a form's CAPTCHA counts while nobody sent a form
 * (pg_page_cache_session_captcha_drawn()): looking at a page with a form is
 * no act of the visitor.
 * Nor is looking at a calendar: last_calendar_view_url is the calendar page's
 * address, kept for the event page's way back (pg_sw_keep_calendar_address()).
 * A page that prints it is never kept, nor is one that has to write it; an
 * event's page at its own address goes without it (page_cache_event.php).
 * Nor is a yes to marketing in the cookie notice: lead_journey, the visit it
 * lets the site keep (pg_lead_session_store()), is a list no page prints.
 * Anything else (a sign-in, an order, a currency, an offer code, a liveform
 * notice, a guest pass, a stored URL id) makes it personal, and so does a
 * key added later that is not on this list.
 *
 * @param array $session
 * @return bool
 */
function pg_page_cache_session_anonymous(array $session)
{
    $allowed = array(
        'token', 'device_type', 'audience_visit', 'visitor_id', 'http_referer', 'tracking_code', 'affiliate_code',
        'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'cookie_id',
        'wishlist_cookie', 'visit_start_timestamp', 'last_calendar_view_url',
    );
    $allowed_lists = array('lead_journey');

    // Every session says which install it belongs to.
    unset($session[PG_SESSION_INSTALL_KEY]);

    foreach ($session as $key => $value) {
        if ($key !== 'software') {
            return false;
        }

        if (!is_array($value)) {
            return false;
        }

        // What only drawing a form's CAPTCHA wrote; with anything more in
        // them the two keys stay and are refused below.
        if (pg_page_cache_session_captcha_drawn($value)) {
            unset($value['form_captcha'], $value['liveforms']);
        }

        foreach ($value as $software_key => $software_value) {
            if (is_array($software_value) && in_array((string) $software_key, $allowed_lists, true)) {
                continue;
            }

            if (!in_array((string) $software_key, $allowed, true) || is_array($software_value) || is_object($software_value)) {
                return false;
            }
        }
    }

    return true;
}

/**
 * What the marker cookie says of a session: '' for an anonymous one; 1 for
 * one whose pages look different from the kept ones (a cart, a sign-in, a
 * currency); 2 for one that only sent a form or has a message waiting. It
 * says nothing else about the person, and 1 is what a key added later gives.
 *
 * @param array $session
 * @return string
 */
function pg_page_cache_session_mark(array $session)
{
    if (pg_page_cache_session_anonymous($session)) {
        return '';
    }

    if (isset($session['software']) && is_array($session['software'])) {
        $session['software'] = array_diff_key($session['software'], array_flip(array(
            'form_sent', 'liveforms', 'form_captcha', 'pg_form_retry', 'submitted_form_reference_codes',
            'forms_sent_once', 'form_sent_again', 'added_comments', 'stock_notify_stop', 'cart_press')));
    }

    return pg_page_cache_session_anonymous($session) ? '2' : '1';
}

/**
 * Whether the pending CAPTCHA questions and the forms of a session hold only
 * what drawing the built-in question wrote (pg_form_captcha_issue(),
 * get_captcha_fields(), get_captcha_info()): the questions, and in each form
 * the question's key, the fake answer and an empty answer box, or nothing
 * when the renderer emptied the form it had just drawn (a pending question
 * names it), and no form at all when the question was handed out by
 * form_values.php. A field the visitor filled in, a typed answer, an error, a
 * notice or any other attribute is somebody's own, and so is an emptied form
 * no question was drawn for. A form that was sent also leaves
 * software.form_sent (validate_captcha_answer()), which the caller refuses.
 *
 * @param array $software $_SESSION['software']
 * @return bool false also when there is no question at all
 */
function pg_page_cache_session_captcha_drawn(array $software)
{
    $pending = $software['form_captcha'] ?? null;
    $forms = $software['liveforms'] ?? null;

    if (!array_key_exists('liveforms', $software)) {
        $forms = array();
    } elseif (!is_array($forms) || ($forms === array())) {
        return false;
    }

    if (!is_array($pending) || ($pending === array())) {
        return false;
    }

    // The forms the pending questions were drawn for.
    $drawn = array();

    foreach ($pending as $key => $entry) {
        if (!preg_match('/^[0-9a-f]{32}$/D', (string) $key) || !is_array($entry)
            || (array_diff(array_keys($entry), array('answer', 'issued', 'form')) !== array())) {
            return false;
        }

        $drawn['f:' . explode('/', (string) ($entry['form'] ?? ''))[0]] = true;
    }

    foreach ($forms as $name => $indexes) {
        if (!is_array($indexes) || (($indexes === array()) && !isset($drawn['f:' . $name]))) {
            return false;
        }

        foreach ($indexes as $fields) {
            if (!is_array($fields) || ($fields === array())) {
                return false;
            }

            foreach ($fields as $field_name => $field) {
                if (!is_array($field) || !array_key_exists('value', $field) || !is_scalar($field['value'])) {
                    return false;
                }

                $value = (string) $field['value'];
                // The two limits a custom layout's answer box is given.
                $attributes = ($field_name === 'captcha_submitted_answer') ? array('value', 'maxlength', 'required') : array('value');

                if (array_diff(array_keys($field), $attributes) !== array()) {
                    return false;
                }

                if (!((($field_name === 'captcha_validation') && preg_match('/^[0-9a-f]{32}$/D', $value))
                    || (($field_name === 'captcha_correct_answer') && preg_match('/^\d{1,2}$/D', $value))
                    || (($field_name === 'captcha_submitted_answer') && ($value === '')))) {
                    return false;
                }
            }
        }
    }

    return true;
}

/**
 * Takes the session's CSRF token out of the page's inline script
 * (var software_token = "..."), which only the editing tools read.
 *
 * @param string $html
 * @param string $token
 * @return array [the page, how many times the token is still in it]
 */
function pg_page_cache_strip_token($html, $token)
{
    $html = (string) $html;
    $token = (string) $token;

    if ($token === '') {
        return array($html, 0);
    }

    $html = str_replace('var software_token = "' . $token . '";', 'var software_token = "";', $html);

    return array($html, substr_count($html, $token));
}

/**
 * The names of the cookies a list of response headers sets, as
 * headers_list() gives them, without the experiment bucket (pg_exp), which
 * keeps a page cacheable.
 *
 * @param array $headers
 * @return array
 */
function pg_page_cache_set_cookie_names(array $headers)
{
    $names = array();

    foreach ($headers as $header) {
        // The experiment bucket (pg_exp) is not a personal cookie: the page
        // cache keeps one copy per variant.
        // Nor is the returning visitor's (pg_ret): every page drawn for a
        // browser without one sends it, and a cacheable answer drops it.
        if (preg_match('/^set-cookie:\s*([^=;\s]+)\s*=/i', (string) $header, $match) && ($match[1] !== 'pg_exp')
            && ($match[1] !== PG_AUDIENCE_RETURNING_COOKIE)) {
            $names[] = $match[1];
        }
    }

    return array_values(array_unique($names));
}

/**
 * The query part of a request address, from its first '?' on ('' when it
 * has none): a bare '?' is a query too, since a cache keys /about? apart from
 * /about.
 *
 * @param string $uri
 * @return string
 */
function pg_page_cache_query_string($uri)
{
    $at = strpos((string) $uri, '?');

    return ($at === false) ? '' : (string) substr((string) $uri, $at);
}

/**
 * The reference code of an address that asks for a page's record and nothing
 * else (/article?r=AB12CD34EF): the query is r= and a code's letters and
 * digits, as pg_sw_record_url() writes it. '' for every other address: no
 * query, a second parameter, r[]=, an encoded or empty value. Pure.
 *
 * @param string $uri the request address
 * @return string
 */
function pg_page_cache_record_code($uri)
{
    return preg_match('/^\?r=([A-Za-z0-9]{1,40})$/D', pg_page_cache_query_string($uri), $match) ? $match[1] : '';
}

/**
 * The event an address asks for and nothing else: '5' for ?id=5, '5-2' for
 * ?id=5&recurrence_number=2, as the calendar and the sitemap write them. ''
 * for every other address: another order or spelling, a number with a zero in
 * front, a further parameter. Whether there is such an event the page says
 * when it is drawn (pg_page_cache_event_shown()). Pure.
 *
 * @param string $uri the request address
 * @return string
 */
function pg_page_cache_event_code($uri)
{
    if (!preg_match('/^\?id=([1-9][0-9]{0,9})(?:&recurrence_number=([1-9][0-9]{0,9}))?$/D', pg_page_cache_query_string($uri), $match)) {
        return '';
    }

    return $match[1] . (isset($match[2]) ? '-' . $match[2] : '');
}

/**
 * The feed an address asks for: 'rss' for ?rss=true alone, 'list=12' for
 * ?list=12&rss=true, the address of a further list of the page
 * (pg_sw_list_feed_links()). '' for every other address: another order or
 * spelling, a further parameter, a list's own filter (?tag=x&rss=true). Pure.
 *
 * @param string $uri the request address
 * @return string
 */
function pg_page_cache_feed($uri)
{
    if (!preg_match('/^\?(?:(list=[1-9][0-9]{0,9})&)?rss=true$/D', pg_page_cache_query_string($uri), $match)) {
        return '';
    }

    return $match[1] ?? 'rss';
}

/**
 * Whether a request address is a record's own, letter for letter: its
 * canonical address, read under the base the request came in by (PATH, or a
 * language path). Another case of the name or the code, an encoded letter, a
 * part after the page's name and a ?r= address of a record that has a name
 * are other spellings, so a record has one copy a language. Pure.
 *
 * @param string     $uri    the request address (REQUEST_URL)
 * @param string     $base   LANGUAGE_PATH, else PATH
 * @param array|null $record pg_visitor_record_landing(): path (under $root, encoded), query
 * @param string     $root   PATH
 * @return bool
 */
function pg_page_cache_record_own_address($uri, $base, $record, $root)
{
    $root = (string) $root;

    if (!is_array($record) || ($root === '') || ((string) $base === '') || (strpos((string) ($record['path'] ?? ''), $root) !== 0)) {
        return false;
    }

    return (string) $uri === $base . substr((string) $record['path'], strlen($root)) . (string) ($record['query'] ?? '');
}

/**
 * Whether this request is for the own address of a record its page shows to
 * everybody. The record and its address are the canonical link's
 * (pg_visitor_record_landing()): the page's folder is public and the page is
 * not noindex, the record view is public and compares nothing with the
 * viewer, and the record is complete and let through by the view's filters.
 *
 * @param array $context page_id, page_name (as stored), page_type, access_control_type
 * @return bool
 */
function pg_page_cache_record_shown(array $context)
{
    // A classic form item view behind a list's address has no stored name
    // of its own to compare with.
    if (!isset($_GET['r']) || !is_string($_GET['r']) || ($_GET['r'] === '') || defined('PRETTY_URL_PATH')
        || !defined('PATH') || !defined('REQUEST_URL') || ((string) ($context['page_name'] ?? '') === '')) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/visitor_record_landing.php');

    return pg_page_cache_record_own_address((string) REQUEST_URL, defined('LANGUAGE_PATH') ? LANGUAGE_PATH : PATH,
        pg_visitor_record_landing((int) ($context['page_id'] ?? 0), (string) $context['page_name'],
            (string) ($context['page_type'] ?? ''), ((string) ($context['access_control_type'] ?? '') === 'public')),
        PATH);
}

/**
 * Whether a page answer may be kept by a shared cache. The checks run in a
 * fixed order and the first that fails gives the reason.
 *
 * Keys of $r: ttl, method, status, query_string (the request address from
 * its first '?' on), get (the query parameters), rendered_html_page, toolbar,
 * access_control_type, mobile, maintenance (the mode holds), cookies (as
 * $_COOKIE holds them), session, set_cookies (names), session_name,
 * token_left, personal, record (the address is the own one of a record the
 * page shows to everybody, pg_page_cache_record_shown()), event (the address is
 * the own one of an event the page shows, pg_page_cache_event_kept()), feed (the answer is
 * the page's feed, which pg_page_cache_feed_read() and
 * pg_page_cache_feed_store() ask about; never a page's).
 *
 * @param array $r
 * @return array ['cacheable' => bool, 'reason' => string]
 */
function pg_page_cache_decide(array $r)
{
    $cookies = (isset($r['cookies']) && is_array($r['cookies'])) ? $r['cookies'] : array();
    $get = (isset($r['get']) && is_array($r['get'])) ? $r['get'] : array();
    $method = strtoupper((string) ($r['method'] ?? ''));
    $query = (string) ($r['query_string'] ?? '');
    $parameters = array('page');

    // The record's own address: ?r= alone, or the name under the page, from
    // which the router's page lookup filled $_GET['r'].
    if (!empty($r['record'])) {
        $parameters[] = 'r';
        $query = (pg_page_cache_record_code($query) !== '') ? '' : $query;
    }

    // An event's own address.
    if (!empty($r['event']) && (pg_page_cache_event_code($query) !== '')) {
        $parameters = array('page', 'id', 'recurrence_number');
        $query = '';
    }

    // A feed at an address that asks for nothing but the feed.
    if (!empty($r['feed']) && (pg_page_cache_feed($query) !== '')) {
        $parameters = array('page', 'rss', 'list');
        $query = '';
        $r['rendered_html_page'] = true;
    }

    if ((int) ($r['ttl'] ?? 0) <= 0) {
        $reason = 'off';
    } elseif (($method !== 'GET') && ($method !== 'HEAD')) {
        $reason = 'method';
    } elseif ((int) ($r['status'] ?? 0) !== 200) {
        $reason = 'status';
    } elseif (($query !== '') || (array_diff(array_map('strval', array_keys($get)), $parameters) !== array())) {
        // The router writes $_GET['page'] itself, so only the request address
        // tells /about from /about?page=x, which would be one more cache entry.
        $reason = 'query';
    } elseif (empty($r['rendered_html_page'])) {
        $reason = 'not_html';
    } elseif (!empty($r['toolbar'])) {
        $reason = 'toolbar';
    } elseif ((string) ($r['access_control_type'] ?? '') !== 'public') {
        $reason = 'access';
    } elseif (!empty($r['mobile'])) {
        $reason = 'mobile';
    } elseif (!empty($r['maintenance'])) {
        // Only an address on the maintenance list sees a page now: a shared
        // cache that kept it would show the site to every visitor.
        $reason = 'maintenance';
    } elseif (isset($cookies[PG_PAGE_CACHE_MARKER])) {
        $reason = 'marker';
    } elseif (pg_sign_in_cookie_sent($cookies)) {
        $reason = 'signed_in';
    } elseif (!pg_page_cache_session_anonymous((isset($r['session']) && is_array($r['session'])) ? $r['session'] : array())) {
        $reason = 'session';
    } elseif (array_diff((isset($r['set_cookies']) && is_array($r['set_cookies'])) ? $r['set_cookies'] : array(), array((string) ($r['session_name'] ?? ''))) !== array()) {
        $reason = 'set_cookie';
    } elseif ((int) ($r['token_left'] ?? 0) > 0) {
        $reason = 'token';
    } elseif ((string) ($r['personal'] ?? '') !== '') {
        $reason = 'personal_' . $r['personal'];
    } else {
        return array('cacheable' => true, 'reason' => '');
    }

    return array('cacheable' => false, 'reason' => $reason);
}

/**
 * The X-Pinegrap-Cache line of an answer that is not cacheable. The reason
 * tells what the page runs and what the visitor's session holds, so only
 * staff see it; everyone else gets the bare word.
 *
 * @param string $reason
 * @param bool   $staff
 * @return string
 */
function pg_page_cache_bypass_header($reason, $staff)
{
    $reason = preg_replace('/[^a-z0-9_]/', '', strtolower((string) $reason));

    return 'X-Pinegrap-Cache: bypass' . (($staff && ($reason !== '')) ? '; reason=' . $reason : '');
}

/**
 * The header lines of a cacheable answer: browsers ask again every time, a
 * shared cache keeps the page for the lifetime. Pragma and Expires, which the
 * session sent, are removed by the caller. A page under a running experiment
 * is kept by no shared cache: one address answers with another variant per
 * visitor, and only the file cache keeps a copy per variant. Nor is a
 * record's or an event's own address: a proxy that keys on the path alone, as this page
 * cache allowed while no query was ever kept, would answer one article with
 * another.
 *
 * @param int  $ttl
 * @param bool $private only the file cache keeps the page
 * @return array
 */
function pg_page_cache_headers($ttl, $private = false)
{
    return array(
        $private
            ? 'Cache-Control: private, max-age=0'
            : 'Cache-Control: public, max-age=0, s-maxage=' . pg_page_cache_ttl_value((int) $ttl),
        'Vary: Accept-Encoding',
    );
}

/**
 * Whether a cacheable answer is kept from every shared cache (a CDN or proxy)
 * and only the file cache, which keys its copies, keeps it: a page under a
 * running experiment, whether this request was served a variant or joined
 * none (a crawler, whose draw is the live page alone), and a page shown by
 * country or device. A shared cache would keep one copy for everyone. Pure.
 *
 * @param array|null $served           pg_experiment_served()
 * @param bool       $running_unserved the page runs an experiment this request was served none of
 * @param array      $vary             pg_audience_cache_vary()
 * @return bool
 */
function pg_page_cache_shared_private($served, $running_unserved, array $vary)
{
    return is_array($served) || (bool) $running_unserved || ($vary !== array());
}

/**
 * What to do with the marker cookie: 'set' for a personal session that does
 * not carry it yet or carries another value, 'clear' for an anonymous one that still does, '' when it
 * is right already or the answer is going to a shared cache.
 *
 * @param bool $anonymous  the session is anonymous
 * @param bool $has_cookie the request carried the marker
 * @param bool $cacheable  this answer may be kept by a shared cache
 * @param bool $changed    the marker's value is not the session's
 * @return string
 */
function pg_page_cache_marker_action($anonymous, $has_cookie, $cacheable, $changed = false)
{
    if ($cacheable) {
        return '';
    }

    if (!$anonymous && (!$has_cookie || $changed)) {
        return 'set';
    }

    if ($anonymous && $has_cookie) {
        return 'clear';
    }

    return '';
}

/**
 * Whether this request's answer was found cacheable; set once by
 * pg_page_cache_apply().
 *
 * @param bool|null $value
 * @return bool
 */
function pg_page_cache_cacheable($value = null)
{
    static $cacheable = false;

    if ($value !== null) {
        $cacheable = (bool) $value;
    }

    return $cacheable;
}

/**
 * Whether the page pg_page_cache_apply() found cacheable is a record or an
 * event at its own address, which its copy must remember (pg_page_cache_send()).
 *
 * @param bool|null $value
 * @return bool
 */
function pg_page_cache_record_kept($value = null)
{
    static $kept = false;

    if ($value !== null) {
        $kept = (bool) $value;
    }

    return $kept;
}

/**
 * The functions to run when PHP is about to send the headers; with an
 * argument, adds one first.
 *
 * @param string|null $callback a function name
 * @return array
 */
function pg_header_callbacks($callback = null)
{
    static $callbacks = array();

    if (($callback !== null) && !in_array($callback, $callbacks, true)) {
        $callbacks[] = $callback;
    }

    return $callbacks;
}

/**
 * Runs a function when PHP is about to send the headers.
 * header_register_callback() keeps one callback per request and a second
 * registration silently replaces the first, so every caller goes through this
 * list instead.
 *
 * @param string $callback a function name
 * @return bool false when the headers are gone already
 */
function pg_header_callback_add($callback)
{
    static $registered = false;

    if (headers_sent() || !function_exists('header_register_callback')) {
        return false;
    }

    pg_header_callbacks($callback);

    if (!$registered) {
        $registered = header_register_callback('pg_header_callbacks_run');
    }

    return $registered;
}

/**
 * The single header callback: runs the list pg_header_callback_add() keeps.
 */
function pg_header_callbacks_run()
{
    foreach (pg_header_callbacks() as $callback) {
        if (is_callable($callback)) {
            call_user_func($callback);
        }
    }

    // Last, over whatever status the others left: this registration replaced
    // the one the guard had made for itself (includes/db_guard.php).
    if (function_exists('pg_db_guard_lost_hook')) {
        pg_db_guard_lost_hook();
    }
}

/**
 * init.php, right after the session has started: while the cache is on, the
 * marker cookie follows the session on every answer, the POST and redirect
 * that fill a cart or sign in included.
 */
function pg_page_cache_watch_session()
{
    if (pg_page_cache_ttl() > 0) {
        pg_header_callback_add('pg_page_cache_marker_hook');
    }
}

/**
 * The header callback pg_page_cache_watch_session() registers.
 */
function pg_page_cache_marker_hook()
{
    $session = (isset($_SESSION) && is_array($_SESSION)) ? $_SESSION : array();

    $mark = pg_page_cache_session_mark($session);
    $action = pg_page_cache_marker_action(
        $mark === '',
        isset($_COOKIE[PG_PAGE_CACHE_MARKER]),
        pg_page_cache_cacheable(),
        ($_COOKIE[PG_PAGE_CACHE_MARKER] ?? '') !== $mark);

    if ($action === 'set') {
        pg_page_cache_marker_cookie($mark, null);
    } elseif ($action === 'clear') {
        pg_page_cache_marker_cookie('', time() - 86400);
    }
}

/**
 * The lifetime and path of the marker cookie, taken from the session cookie's
 * so the marker lives exactly as long as the session it stands for: a session
 * cookie that outlives the browser (session.cookie_lifetime > 0) keeps the
 * marker too, and both cover the same paths.
 *
 * @param array $params session_get_cookie_params()
 * @param int   $now
 * @return array [expires, path]
 */
function pg_page_cache_marker_cookie_params(array $params, $now)
{
    $lifetime = (int) ($params['lifetime'] ?? 0);
    $path = (string) ($params['path'] ?? '');

    if (($path === '') || ($path[0] !== '/') || preg_match('/[;,\s]/', $path)) {
        $path = '/';
    }

    return array(($lifetime > 0) ? ((int) $now + $lifetime) : 0, $path);
}

/**
 * Writes the marker cookie: as long and as wide as the session cookie,
 * SameSite Lax, Secure over https; not HttpOnly, as a kept page's script reads
 * it (pg_page_cache_back_inject()). $expires null sets it, a past
 * time clears it.
 *
 * @param string   $value
 * @param int|null $expires
 */
function pg_page_cache_marker_cookie($value, $expires)
{
    $secure = function_exists('pg_request_is_https') && pg_request_is_https();

    list($session_expires, $path) = pg_page_cache_marker_cookie_params(session_get_cookie_params(), time());

    if ($expires === null) {
        $expires = $session_expires;
    }

    if (PHP_VERSION_ID >= 70300) {
        setcookie(PG_PAGE_CACHE_MARKER, $value, array(
            'expires' => $expires,
            'path' => $path,
            'secure' => $secure,
            'httponly' => false,
            'samesite' => 'Lax',
        ));
    } else {
        // Before 7.3 setcookie() has no SameSite parameter; the attribute
        // rides on the path, which is printed as it is.
        setcookie(PG_PAGE_CACHE_MARKER, $value, $expires, $path . '; samesite=Lax', '', $secure, false);
    }
}

/**
 * get_page.php, just before the page is printed: decides whether the answer
 * may be kept by a shared cache and, when it may, sends the headers that say
 * so and returns the page without the session's token, its marked forms
 * included (includes/fn/page_cache_forms.php). With the cache off the
 * page comes back untouched and no header changes.
 *
 * @param string $content
 * @param array  $context rendered_html_page, toolbar, access_control_type, page_id,
 *                        page_name (as stored), page_type
 * @return string
 */
function pg_page_cache_apply($content, array $context)
{
    $ttl = pg_page_cache_ttl();

    if (($ttl <= 0) || headers_sent()) {
        return $content;
    }

    $token = (isset($_SESSION['software']['token']) && is_string($_SESSION['software']['token'])) ? $_SESSION['software']['token'] : '';

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_cache_forms.php');

    list($stripped, $token_left) = pg_page_cache_strip_token($content, $token);

    // The token of the forms whose values the page can fetch goes too. One
    // left anywhere keeps the page out, and a page kept out is sent as drawn.
    if ($token_left > 0) {
        $stripped = pg_page_cache_forms_taken($stripped, $token);
        $token_left = substr_count($stripped, $token);
    }

    // An event's page goes without the visitor's own way back to the calendar.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_cache_event.php');

    $event = pg_page_cache_event_kept();

    if ($event) {
        $without_back = pg_event_back_taken($stripped);

        if ($without_back === null) {
            pg_page_cache_personal('calendar_back');
        } else {
            $stripped = $without_back;
        }
    }

    $session_name = (string) session_name();
    $record = pg_page_cache_record_shown($context);

    $decision = pg_page_cache_decide(array(
        'ttl' => $ttl,
        'method' => isset($_SERVER['REQUEST_METHOD']) ? (string) $_SERVER['REQUEST_METHOD'] : '',
        'status' => http_response_code(),
        'query_string' => pg_page_cache_query_string(isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : ''),
        'get' => $_GET,
        'rendered_html_page' => !empty($context['rendered_html_page']),
        'toolbar' => !empty($context['toolbar']),
        'access_control_type' => isset($context['access_control_type']) ? (string) $context['access_control_type'] : '',
        'mobile' => defined('MOBILE') && MOBILE,
        'maintenance' => function_exists('pg_maintenance_active') && pg_maintenance_active(),
        'cookies' => $_COOKIE,
        'session' => (isset($_SESSION) && is_array($_SESSION)) ? $_SESSION : array(),
        'set_cookies' => pg_page_cache_set_cookie_names(headers_list()),
        'session_name' => $session_name,
        'token_left' => $token_left,
        'personal' => pg_page_cache_personal(),
        'record' => $record,
        'event' => $event,
    ));

    if (!$decision['cacheable']) {
        header(pg_page_cache_bypass_header($decision['reason'],
            !empty($context['toolbar'])
            || (defined('USER_LOGGED_IN') && USER_LOGGED_IN && defined('USER_ROLE') && ((int) USER_ROLE < 3))));

        return $content;
    }

    pg_page_cache_cacheable(true);
    pg_page_cache_record_kept($record || $event);

    // The gate let through no cookie but the session's own, which only a
    // session started by this request sends.
    header_remove('Set-Cookie');
    header_remove('Pragma');
    header_remove('Expires');

    // The experiment bucket is no personal cookie (the gate let it through):
    // a bucket drawn in this request goes out again.
    if (function_exists('pg_experiment_bucket_resend')) {
        pg_experiment_bucket_resend();
    }

    $served = function_exists('pg_experiment_served') ? pg_experiment_served() : null;
    $running_unserved = ($served === null) && !empty($context['page_id']) && function_exists('pg_experiment_for_page')
        && (pg_experiment_for_page((int) $context['page_id']) !== null);

    foreach (pg_page_cache_headers(pg_page_cache_life_left($ttl, time(), pg_page_cache_ends(pg_page_cache_drawn_at())),
        $record || $event || pg_page_cache_shared_private($served, $running_unserved, pg_audience_cache_vary())) as $line) {
        header($line);
    }

    header('X-Pinegrap-Cache: cacheable');

    // A session this request started has had its cookie taken away, so
    // nobody can come back to it: drop it instead of leaving a file behind.
    $sent_id = (isset($_COOKIE[$session_name]) && is_string($_COOKIE[$session_name])) ? $_COOKIE[$session_name] : '';

    if (($sent_id === '') || ($sent_id !== session_id())) {
        register_shutdown_function('pg_page_cache_drop_new_session');
    }

    return pg_page_cache_back_inject($stripped);
}

/**
 * Adds the script by which a kept page that Back brings from the browser's
 * own cache loads anew when the visit's pages look different now: without it
 * the page stood there with an empty cart after Add to Cart, or with "Log In"
 * after a sign-in. A page drawn for a visitor of its own is no-store and has
 * no need of it. The mark alone is read (pg_page_cache_session_mark()), so
 * nothing is asked of the server; with none, or with 2, the page stays as it
 * was left, what was typed included. Only for Back and Forward: a page opened
 * or loaded again with the mark came from a cache in front that ignores it,
 * and would be loaded for ever.
 *
 * @param string $html
 * @return string
 */
function pg_page_cache_back_inject($html)
{
    $at = strripos($html, '</body>');

    if ($at === false) {
        return $html;
    }

    return substr($html, 0, $at) . '<script>(function(){addEventListener("pageshow",function(e){try{'
        . 'var n=performance.getEntriesByType("navigation")[0];'
        . '}catch(x){}'
        . 'if((e.persisted||(n&&n.type==="back_forward"))&&/(?:^|;\s*)' . PG_PAGE_CACHE_MARKER . '=1(?:;|$)/.test(document.cookie)){location.reload();}'
        . '});})();</script>' . substr($html, $at);
}

/**
 * Shutdown function: empties and destroys a session the visitor never got
 * the cookie of.
 */
function pg_page_cache_drop_new_session()
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        $_SESSION = array();
        @session_destroy();
    }
}

// ── The file cache ─────────────────────────────────────────────────────────
//
// While the lifetime is on, the pages the gate above finds cacheable are also
// kept as files under data/cache/page, and router.php answers the next
// anonymous visit to the same address from them: no session, no init.php, no
// page query, the firewall's router pass kept. PAGE_CACHE_FILE false in
// data/config.php leaves only the headers, for a site with a CDN or reverse
// proxy in front that wants no copies on its own disk.
//
// Every copy sits in the folder of one generation, config.page_cache_generation
// (2026.11.0, 11.0.29). A write that may change what pages show raises the
// number once its request ends, so no copy made before it is read again; the
// general job deletes the old folders. A visit answered from a copy is counted
// through a small signed request back to page_view.php.
//
// Everything the router calls here runs without functions.php: no lang(), no
// db(), no other module.

// Largest page, in bytes, the cache keeps.
define('PG_PAGE_CACHE_MAX_BYTES', 2097152);

// Largest feed, in bytes, the cache keeps: a shop's product feed holds every
// product, and the longest one costs the most to build.
define('PG_PAGE_CACHE_FEED_MAX_BYTES', 16777216);

// Seconds a re-render may hold a stale copy's lock before another request
// takes it over.
define('PG_PAGE_CACHE_LOCK_SECONDS', 30);

// The layout of a stored file; a file of another layout is a miss.
define('PG_PAGE_CACHE_FORMAT', 1);

// Free space, in bytes, a stored copy never takes the disk below: every
// address that draws a page is a copy of its own (/About beside /about, any
// segment after a designed page's name), and only age removes them.
define('PG_PAGE_CACHE_MIN_FREE_BYTES', 268435456);

/**
 * The folder the stored pages live in.
 *
 * @return string
 */
function pg_page_cache_directory()
{
    return PG_FUNCTIONS_DIR . '/data/cache/page';
}

/**
 * Whether stored copies are made and served: the lifetime is on and
 * data/config.php does not say PAGE_CACHE_FILE false.
 *
 * @return bool
 */
function pg_page_cache_file_enabled()
{
    return (pg_page_cache_ttl() > 0) && (!defined('PAGE_CACHE_FILE') || PAGE_CACHE_FILE);
}

/**
 * The scheme the request came in on, as this server sees it, and whether a
 * proxy in front says https ('https', else ''). Both go into the key: Secure
 * Mode may trust the proxy's word and redirect, so a copy drawn for one must
 * never answer the other. The proxy's word is pg_forwarded_https()'s, the
 * same parser Secure Mode reads, without its peer check and reduced to one of
 * two values, so a made-up header value draws no copy of its own.
 *
 * @param array $server $_SERVER
 * @return array [scheme, forwarded]
 */
function pg_page_cache_request_scheme(array $server)
{
    $https = (!empty($server['HTTPS']) && (strtolower((string) $server['HTTPS']) !== 'off'))
        || (isset($server['SERVER_PORT']) && ((int) $server['SERVER_PORT'] === 443));

    return array($https ? 'https' : 'http', pg_forwarded_https($server) ? 'https' : '');
}

/**
 * The name of a stored page: the scheme, the proxy's word on it, the host,
 * the address without its query, the record's reference code when the query
 * asks for one (pg_page_cache_record_code()), the event when it asks for one
 * (pg_page_cache_event_code()), the feed when it asks for that
 * (pg_page_cache_feed()) and the software version, so an upgrade starts from
 * empty.
 *
 * @param array $parts scheme, forwarded, host, path, record, event, feed, version
 * @return string 40 hex characters
 */
function pg_page_cache_key(array $parts)
{
    $path = (string) ($parts['path'] ?? '');
    $at = strpos($path, '?');

    if ($at !== false) {
        $path = (string) substr($path, 0, $at);
    }

    $record = (string) ($parts['record'] ?? '');
    $event = (string) ($parts['event'] ?? '');
    $feed = (string) ($parts['feed'] ?? '');

    return sha1(implode("\n", array(
        'v' . PG_PAGE_CACHE_FORMAT,
        (string) ($parts['scheme'] ?? ''),
        (string) ($parts['forwarded'] ?? ''),
        strtolower((string) ($parts['host'] ?? '')),
        $path,
        (string) ($parts['version'] ?? ''),
    )) . (($record !== '') ? "\nr=" . $record : '') . (($event !== '') ? "\nevent=" . $event : '') . (($feed !== '') ? "\nfeed=" . $feed : ''));
}

/**
 * The address a drawn page is kept under: the request's base (PATH or the
 * language path), the page's name in its stored spelling and, only when the
 * page's item lookup used it, the part after the name. A case variant of the
 * name (/About for /about, matched by the case-blind collation) and a part
 * the page ignores (/about/ with its trailing slash, /about/x) give the
 * page's own address; an item a page opens by its name (/products/red-shirt)
 * keeps its own. The address as asked comes back when it is the page's own,
 * or when the name or base is unknown (the home page, a classic form list
 * view drawing its item view page). The query is carried along. Pure.
 *
 * @param string $uri       the request address the router keyed (REQUEST_URL)
 * @param string $base      the part before the name (LANGUAGE_PATH, else PATH)
 * @param string $asked     the name the router handed get_page.php, decoded
 * @param string $stored    the page's name as stored; '' when unknown
 * @param bool   $item_used whether the page's item lookup used the part after the name
 * @return string
 */
function pg_page_cache_page_address($uri, $base, $asked, $stored, $item_used)
{
    $uri = (string) $uri;
    $base = (string) $base;
    $asked = (string) $asked;
    $stored = (string) $stored;

    if (($asked === '') || ($stored === '') || ($base === '') || (strpos($uri, $base) !== 0)) {
        return $uri;
    }

    $slash = strpos($asked, '/');
    $own = $stored . (($item_used && ($slash !== false)) ? (string) substr($asked, $slash) : '');

    if ($asked === $own) {
        return $uri;
    }

    $at = strpos($uri, '?');
    $query = ($at === false) ? '' : (string) substr($uri, $at);

    return $base . implode('/', array_map('rawurlencode', explode('/', $own))) . $query;
}

/**
 * Where a stored page lives: <directory>/g<generation>/<first two of the
 * key>/<key>.html; '' for anything that is not a key.
 *
 * @param string $directory
 * @param int    $generation
 * @param string $key
 * @return string
 */
function pg_page_cache_file_path($directory, $generation, $key)
{
    if (!is_string($key) || !preg_match('/^[0-9a-f]{40}$/', $key)) {
        return '';
    }

    return rtrim((string) $directory, '/\\') . '/g' . max(0, (int) $generation) . '/' . substr($key, 0, 2) . '/' . $key . '.html';
}

/**
 * Whether the router may answer this request from a stored copy: '' when it
 * may, else the reason it may not. Only what is known before the session and
 * the page is asked; the gate decides the rest when the copy is made.
 *
 * Keys of $r: ttl, file (the file cache is on), generation_known (the
 * config column exists), method, uri (the request address), host (the Host
 * header), hostname (the site's own, config.hostname), authorization (the
 * request carries credentials), cookies, mobile (the mobile view is on),
 * maintenance (maintenance mode is on).
 *
 * @param array $r
 * @return string
 */
function pg_page_cache_serve_check(array $r)
{
    $cookies = (isset($r['cookies']) && is_array($r['cookies'])) ? $r['cookies'] : array();
    $method = strtoupper((string) ($r['method'] ?? ''));
    $host = (string) ($r['host'] ?? '');

    if ((int) ($r['ttl'] ?? 0) <= 0) {
        return 'off';
    }

    if (empty($r['file'])) {
        return 'file_off';
    }

    // Before the upgrade step there is no number to raise, so a change could
    // not reach a stored copy.
    if (empty($r['generation_known'])) {
        return 'generation';
    }

    if (($method !== 'GET') && ($method !== 'HEAD')) {
        return 'method';
    }

    // A record's reference code alone passes: a copy is there only when the
    // page showed that record to everybody. So does an event's address, and a
    // feed's own, which the lookup only names (pg_page_cache_lookup()).
    if ((strpos((string) ($r['uri'] ?? ''), '?') !== false) && (pg_page_cache_record_code($r['uri']) === '')
        && (pg_page_cache_event_code($r['uri']) === '')
        && (pg_page_cache_feed($r['uri']) === '')) {
        return 'query';
    }

    // Only the site's own host: any other name would be one more copy per
    // made-up Host header, and pages print the host they were asked on.
    if (($host === '') || (strcasecmp($host, (string) ($r['hostname'] ?? '')) !== 0)) {
        return 'host';
    }

    if (!empty($r['authorization'])) {
        return 'authorization';
    }

    if (isset($cookies[PG_PAGE_CACHE_MARKER])) {
        return 'marker';
    }

    if (pg_sign_in_cookie_sent($cookies)) {
        return 'signed_in';
    }

    if (!empty($r['mobile'])) {
        return 'mobile';
    }

    if (!empty($r['maintenance'])) {
        return 'maintenance';
    }

    return '';
}

/**
 * When the day of $drawn is over: the next midnight of the request's zone,
 * which init.php sets to the site's. An offer, a pre-order or a list of
 * coming events changes at that moment without anybody saving anything, so a
 * page drawn before it is not shown after it. Read once the page is drawn.
 *
 * @param int $drawn
 * @return int
 */
function pg_page_cache_day_end($drawn)
{
    return (int) strtotime('tomorrow', (int) $drawn);
}

/**
 * Names a moment inside the day at which the page being drawn changes by the
 * clock alone (a form's period opens or closes): no stored copy of it is
 * shown from then on. The earliest one named counts.
 *
 * @param int|null $moment 0 names none; null only reads
 * @return int the earliest moment named in this request, 0 for none
 */
function pg_page_cache_ends_by($moment = null)
{
    static $earliest = 0;

    if (((int) $moment > 0) && (($earliest === 0) || ((int) $moment < $earliest))) {
        $earliest = (int) $moment;
    }

    return $earliest;
}

/**
 * When a stored copy of the page drawn at $drawn ends: with its day, or at
 * the earlier moment the page named (pg_page_cache_ends_by()).
 *
 * @param int $drawn
 * @return int
 */
function pg_page_cache_ends($drawn)
{
    $day = pg_page_cache_day_end($drawn);
    $named = pg_page_cache_ends_by();

    return ($named > 0) ? min($day, $named) : $day;
}

/**
 * When this request began to draw its page: its start, not the moment the
 * page is stored, which may be the next day.
 *
 * @return int
 */
function pg_page_cache_drawn_at()
{
    return isset($_SERVER['REQUEST_TIME']) ? (int) $_SERVER['REQUEST_TIME'] : time();
}

/**
 * The seconds a shared cache may keep a page: what is left of its lifetime,
 * and no longer than its day.
 *
 * @param int $left what is left of the lifetime
 * @param int $now
 * @param int $ends pg_page_cache_day_end(); 0 when not known
 * @return int
 */
function pg_page_cache_life_left($left, $now, $ends)
{
    if ((int) $ends > 0) {
        $left = min((int) $left, (int) $ends - (int) $now);
    }

    return max(0, (int) $left);
}

/**
 * How a copy made at $created stands at $now: 'fresh' within the lifetime,
 * 'stale' within twice the lifetime (served while one request draws it
 * again), 'expired' after that, with the cache off, made in the future, or
 * once the day it was drawn on is over (pg_page_cache_day_end()).
 *
 * @param int $created
 * @param int $now
 * @param int $ttl
 * @param int $ends when the day it was drawn on ends; 0 when not known
 * @return string
 */
function pg_page_cache_freshness($created, $now, $ttl, $ends = 0)
{
    $ttl = (int) $ttl;
    $age = (int) $now - (int) $created;

    if (($ttl <= 0) || ($age < 0) || (((int) $ends > 0) && ((int) $now >= (int) $ends))) {
        return 'expired';
    }

    if ($age < $ttl) {
        return 'fresh';
    }

    return ($age < (2 * $ttl)) ? 'stale' : 'expired';
}

/**
 * Whether a drawn page is kept: '' when it is, else the reason it is not.
 *
 * Keys of $r: key (what the router named it; only the home page and a page
 * asked for by its own address get one), cacheable (the gate's verdict), bot
 * (IS_BOT), automated (pg_request_is_automated()), bytes, max_bytes (the
 * largest kept, PG_PAGE_CACHE_MAX_BYTES when missing), free (the disk's free
 * bytes, disk_free_space(); false or missing when unknown).
 *
 * @param array $r
 * @return string
 */
function pg_page_cache_store_check(array $r)
{
    $bytes = (int) ($r['bytes'] ?? 0);

    if (!is_string($r['key'] ?? null) || !preg_match('/^[0-9a-f]{40}$/', $r['key'])) {
        return 'no_key';
    }

    // Asked by another spelling of the page's address (a case variant, a part
    // the page ignores): drawn and answered, kept only under its own address.
    if (array_key_exists('own_address', $r) && !$r['own_address']) {
        return 'variant';
    }

    if (empty($r['cacheable'])) {
        return 'not_cacheable';
    }

    // A crawler's page may lack what a person's has (the consent notice).
    if (!empty($r['bot'])) {
        return 'bot';
    }

    if (!empty($r['automated'])) {
        return 'automated';
    }

    if ($bytes <= 0) {
        return 'empty';
    }

    if ($bytes > (int) ($r['max_bytes'] ?? PG_PAGE_CACHE_MAX_BYTES)) {
        return 'size';
    }

    $free = $r['free'] ?? false;

    if ((is_int($free) || is_float($free)) && (($free - $bytes) < PG_PAGE_CACHE_MIN_FREE_BYTES)) {
        return 'disk';
    }

    return '';
}

/**
 * The response headers a stored page answers with again: its type and
 * language, Link, X-Robots-Tag and the document policy headers init.php
 * sends (the router does not). Never a cookie, a cache header or a line
 * with a line break in it.
 *
 * @param array $headers as headers_list() gives them
 * @return array
 */
function pg_page_cache_kept_headers(array $headers)
{
    $names = array(
        'content-type', 'content-language', 'link', 'x-robots-tag',
        'content-security-policy', 'content-security-policy-report-only', 'strict-transport-security',
    );

    $kept = array();

    foreach ($headers as $header) {
        if (!is_string($header) || preg_match('/[\r\n\0]/', $header)) {
            continue;
        }

        $colon = strpos($header, ':');

        if (($colon !== false) && in_array(strtolower(trim(substr($header, 0, $colon))), $names, true)) {
            $kept[] = $header;
        }
    }

    return $kept;
}

/**
 * A stored file: one line of JSON (layout, time made, headers, the page),
 * then the page as it is sent. A file stored before the page was kept reads
 * back as page 0.
 *
 * @param array  $meta created, headers, page_id, exp (the running experiment
 *                     the copy was drawn under, pg_page_cache_experiment_meta()),
 *                     aud (the audience kinds the page is kept by,
 *                     pg_audience_vary_clean()), ends (when the day it was
 *                     drawn on is over, pg_page_cache_day_end()), record (a
 *                     record's own address, sent on to no shared cache),
 *                     newest (a feed's newest item date, 0 without one; -1
 *                     for a feed sent without validators and for a page)
 * @param string $body
 * @return string '' when the headers cannot be written as JSON
 */
function pg_page_cache_pack(array $meta, $body)
{
    $line = json_encode(array(
        'v' => PG_PAGE_CACHE_FORMAT,
        'created' => (int) ($meta['created'] ?? 0),
        'headers' => array_values(pg_page_cache_kept_headers((array) ($meta['headers'] ?? array()))),
        'page_id' => max(0, (int) ($meta['page_id'] ?? 0)),
        'exp' => pg_page_cache_experiment_meta($meta['exp'] ?? null),
        'aud' => pg_audience_vary_clean($meta['aud'] ?? null),
        'ends' => max(0, (int) ($meta['ends'] ?? 0)),
        'record' => empty($meta['record']) ? 0 : 1,
        'newest' => max(-1, (int) ($meta['newest'] ?? -1)),
    ), JSON_UNESCAPED_SLASHES);

    return is_string($line) ? $line . "\n" . (string) $body : '';
}

/**
 * Reads a stored file back; null for anything that is not one whole (an
 * empty or cut file, another layout).
 *
 * @param string $raw
 * @return array|null ['meta' => [created, headers, page_id, exp, aud, ends, record, newest], 'body' => string]
 */
function pg_page_cache_unpack($raw)
{
    $raw = (string) $raw;
    $eol = strpos($raw, "\n");

    if ($eol === false) {
        return null;
    }

    $meta = json_decode(substr($raw, 0, $eol), true);

    if (!is_array($meta) || ((int) ($meta['v'] ?? 0) !== PG_PAGE_CACHE_FORMAT)
        || !isset($meta['created']) || !isset($meta['headers']) || !is_array($meta['headers'])) {
        return null;
    }

    return array(
        'meta' => array(
            'created' => (int) $meta['created'],
            'headers' => pg_page_cache_kept_headers($meta['headers']),
            'page_id' => max(0, (int) ($meta['page_id'] ?? 0)),
            'exp' => pg_page_cache_experiment_meta($meta['exp'] ?? null),
            'aud' => pg_audience_vary_clean($meta['aud'] ?? null),
            'ends' => max(0, (int) ($meta['ends'] ?? 0)),
            'record' => !empty($meta['record']),
            'newest' => max(-1, (int) ($meta['newest'] ?? -1)),
        ),
        'body' => (string) substr($raw, $eol + 1),
    );
}

/**
 * Writes a stored file whole or not at all: into a file of its own in the
 * same folder first, then renamed over the old copy. Never throws; false when
 * the folder cannot be made or written.
 *
 * @param string $file
 * @param string $raw
 * @return bool
 */
function pg_page_cache_write($file, $raw)
{
    $file = (string) $file;
    $raw = (string) $raw;

    if (($file === '') || ($raw === '')) {
        return false;
    }

    $directory = dirname($file);

    if (!is_dir($directory) && !@mkdir($directory, 0775, true) && !is_dir($directory)) {
        return false;
    }

    $temporary = $file . '.' . str_replace('.', '', uniqid('', true)) . '.tmp';

    if (@file_put_contents($temporary, $raw) !== strlen($raw)) {
        @unlink($temporary);
        return false;
    }

    if (!@rename($temporary, $file)) {
        @unlink($temporary);
        return false;
    }

    return true;
}

/**
 * The lock this request holds while it draws a stale copy again; with an
 * argument, sets it ('' when none).
 *
 * @param string|null $path
 * @return string
 */
function pg_page_cache_held_lock($path = null)
{
    static $held = '';

    if ($path !== null) {
        $held = (string) $path;
    }

    return $held;
}

/**
 * Takes the lock of a stale copy, so one request draws it again while the
 * others are answered from it. A lock older than PG_PAGE_CACHE_LOCK_SECONDS
 * belongs to a request that died and is taken over.
 *
 * @param string $file
 * @return bool
 */
function pg_page_cache_lock($file)
{
    $lock = (string) $file . '.lock';
    $handle = @fopen($lock, 'x');

    if ($handle === false) {
        // PHP keeps a file's time in its stat cache, and touch() does not clear
        // it on every build: a lock this process looked at before would keep
        // its old time and never be taken over.
        clearstatcache(true, $lock);
        $made = @filemtime($lock);

        if (($made === false) || ($made > (time() - PG_PAGE_CACHE_LOCK_SECONDS))) {
            return false;
        }

        @unlink($lock);
        $handle = @fopen($lock, 'x');

        if ($handle === false) {
            return false;
        }
    }

    fclose($handle);

    pg_page_cache_held_lock($lock);
    register_shutdown_function('pg_page_cache_unlock');

    return true;
}

/**
 * Gives the lock back, whether or not the page was stored.
 */
function pg_page_cache_unlock()
{
    $lock = pg_page_cache_held_lock();

    if ($lock !== '') {
        @unlink($lock);
        pg_page_cache_held_lock('');
    }
}

/**
 * The router's question: may this request be answered from a stored copy?
 * 'hit' (fresh) and 'stale' come with the copy; 'miss' with the key and
 * generation the page is to be stored under; 'bypass' with the reason. A
 * feed is always a 'miss': get_page.php reads its copy itself
 * (pg_page_cache_feed_read()), once the visit is counted.
 *
 * @param array  $config the config row
 * @param array  $server $_SERVER
 * @param array  $cookies $_COOKIE
 * @param string $uri the request address
 * @param int    $now
 * @return array state, reason, key, generation, file, entry, age
 */
function pg_page_cache_lookup(array $config, array $server, array $cookies, $uri, $now)
{
    $ttl = pg_page_cache_ttl();

    $reason = pg_page_cache_serve_check(array(
        'ttl' => $ttl,
        'file' => pg_page_cache_file_enabled(),
        'generation_known' => array_key_exists('page_cache_generation', $config),
        'method' => isset($server['REQUEST_METHOD']) ? (string) $server['REQUEST_METHOD'] : '',
        'uri' => (string) $uri,
        'host' => isset($server['HTTP_HOST']) ? (string) $server['HTTP_HOST'] : '',
        'hostname' => isset($config['hostname']) ? (string) $config['hostname'] : '',
        'authorization' => !empty($server['HTTP_AUTHORIZATION']) || !empty($server['REDIRECT_HTTP_AUTHORIZATION']) || !empty($server['PHP_AUTH_USER']),
        'cookies' => $cookies,
        'mobile' => !empty($config['mobile']),
        'maintenance' => pg_page_cache_maintenance_holds($config, $now),
    ));

    // A visitor moving from a page in one language to a page in another is
    // remembered by the language redirect's page hook (pg_lang_redirect_page());
    // a stored copy would answer without it, and the next visit would be sent
    // back to the language they left.
    if (($reason === '') && pg_page_cache_language_switch($config, $server, $cookies,
        defined('FRONTEND_LANGUAGE') ? (string) FRONTEND_LANGUAGE : '', defined('PATH') ? (string) PATH : '/')) {
        $reason = 'language_switch';
    }

    $out = array('state' => 'bypass', 'reason' => $reason, 'key' => '', 'generation' => 0, 'file' => '', 'entry' => null, 'age' => 0);

    if ($reason !== '') {
        return $out;
    }

    list($scheme, $forwarded) = pg_page_cache_request_scheme($server);

    $out['state'] = 'miss';
    $out['generation'] = (int) $config['page_cache_generation'];
    $out['key'] = pg_page_cache_key(array(
        'scheme' => $scheme,
        'forwarded' => $forwarded,
        'host' => (string) $server['HTTP_HOST'],
        'path' => (string) $uri,
        'record' => pg_page_cache_record_code($uri),
        'event' => pg_page_cache_event_code($uri),
        'feed' => pg_page_cache_feed($uri),
        'version' => isset($config['version']) ? (string) $config['version'] : '',
    ));
    $out['file'] = pg_page_cache_file_path(pg_page_cache_directory(), $out['generation'], $out['key']);

    if (pg_page_cache_feed($uri) !== '') {
        return $out;
    }

    // The address's key keeps the name the page is stored under on a miss;
    // the file is the copy that answers (or is locked while it is drawn).
    $follow = pg_page_cache_follow($out['key'], $out['generation'], 'pg_page_cache_read', $server, $cookies,
        pg_page_cache_request_automated($server));
    $out['file'] = $follow['file'];
    $entry = $follow['entry'];

    if (($follow['route'] !== null) && $follow['route']['drawn'] && function_exists('pg_experiment_bucket_write')) {
        $buckets = pg_experiment_bucket_read();
        $buckets[$follow['exp_id']] = $follow['route']['key'];
        pg_experiment_bucket_write($buckets, ($scheme === 'https') || ($forwarded === 'https'));
    }

    if ($entry === null) {
        return $out;
    }

    $freshness = pg_page_cache_freshness($entry['meta']['created'], $now, $ttl, (int) ($entry['meta']['ends'] ?? 0));

    if (($freshness === 'fresh') || (($freshness === 'stale') && !pg_page_cache_lock($out['file']))) {
        $out['state'] = ($freshness === 'fresh') ? 'hit' : 'stale';
        $out['entry'] = $entry;
        $out['age'] = max(0, (int) $now - $entry['meta']['created']);
    }

    return $out;
}

/**
 * Whether the request changes the visitor's language in a way the automatic
 * language redirect has yet to remember (pg_lang_switch_unremembered()): the
 * redirect is on, the referring page is a page of this site in another
 * language, and the pg_language cookie does not name the one asked for.
 *
 * @param array  $config  the config row
 * @param array  $server  $_SERVER
 * @param array  $cookies $_COOKIE
 * @param string $current the language the address is in (FRONTEND_LANGUAGE), '' for the source
 * @param string $path    the site's path (PATH)
 * @return bool
 */
function pg_page_cache_language_switch(array $config, array $server, array $cookies, $current, $path)
{
    if (empty($config['language_redirect'])) {
        return false;
    }

    $prefixes = pg_lang_prefix_pairs(isset($config['translation_prefixes']) ? (string) $config['translation_prefixes'] : '');

    if (!$prefixes) {
        return false;
    }

    $referer_language = pg_lang_referer_language(
        isset($server['HTTP_REFERER']) ? (string) $server['HTTP_REFERER'] : '',
        array(isset($server['HTTP_HOST']) ? (string) $server['HTTP_HOST'] : '', isset($config['hostname']) ? (string) $config['hostname'] : ''),
        (string) $path,
        $prefixes,
        '');

    $cookie = (isset($cookies[PG_LANGUAGE_COOKIE]) && is_string($cookies[PG_LANGUAGE_COOKIE])) ? $cookies[PG_LANGUAGE_COOKIE] : '';

    return pg_lang_switch_unremembered($referer_language, (string) $current, $cookie, $prefixes);
}

/**
 * Whether maintenance mode holds for the router, read from the config row: on,
 * and before its end time when it has one (pg_maintenance_holds(), which the
 * router cannot load). A mode whose end has passed is over though its switch
 * is still on, and the cache serves again.
 *
 * @param array $config the config row
 * @param int   $now
 * @return bool
 */
function pg_page_cache_maintenance_holds(array $config, $now)
{
    if (empty($config['maintenance_mode'])) {
        return false;
    }

    $until = isset($config['maintenance_until']) ? (int) $config['maintenance_until'] : 0;

    return ($until < 1) || ((int) $now < $until);
}

/**
 * A stored copy read from disk; null when there is none or it is not whole.
 *
 * @param string $file
 * @return array|null pg_page_cache_unpack()
 */
function pg_page_cache_read($file)
{
    $raw = (($file !== '') && is_file($file)) ? @file_get_contents($file) : false;

    return ($raw === false) ? null : pg_page_cache_unpack($raw);
}

/**
 * The copy that answers a request, followed from the address's key: first
 * the audience (a stub under the address names the kinds the page is kept
 * by, the copy sits under the key of the request's values), then the
 * experiment (the copy found names it; another variant's copy sits under
 * pg_page_cache_variant_key() of that copy's key). Pure but for $read and the
 * draw's random, which may be given.
 *
 * @param string     $key        pg_page_cache_key()
 * @param int        $generation
 * @param callable   $read       file path => pg_page_cache_unpack() or null
 * @param array      $server     $_SERVER
 * @param array      $cookies    $_COOKIE
 * @param bool       $automated  pg_page_cache_request_automated()
 * @param float|null $random
 * @return array file, entry (null for none), route (pg_page_cache_experiment_route()
 *               or null), exp_id
 */
function pg_page_cache_follow($key, $generation, callable $read, array $server, array $cookies, $automated, $random = null)
{
    $directory = pg_page_cache_directory();
    $out = array('file' => pg_page_cache_file_path($directory, $generation, $key), 'entry' => null, 'route' => null, 'exp_id' => 0);
    $out['entry'] = $read($out['file']);

    // A page shown by country or device keeps, under the address's key, only
    // the kinds; the copy is the one of the request's values.
    if (($out['entry'] !== null) && $out['entry']['meta']['aud']) {
        $aud = $out['entry']['meta']['aud'];
        $key = pg_audience_cache_key($key, $aud, pg_audience_request_values($aud, $server));
        $out['file'] = pg_page_cache_file_path($directory, $generation, $key);
        $out['entry'] = $read($out['file']);
    }

    // The live page's copy names the experiment it runs, at any age: every
    // start, pause, end or weight change raises the generation. A visitor
    // who joins is answered from the copy of their variant, drawn here when
    // the bucket holds none; a crawler gets the live page's copy.
    if (($out['entry'] !== null) && ($out['entry']['meta']['exp'] !== null)) {
        $exp = $out['entry']['meta']['exp'];
        $out['exp_id'] = $exp['id'];
        $out['route'] = pg_page_cache_experiment_route($exp, $cookies, $automated, $random);

        if ($out['route']['variant']) {
            $out['file'] = pg_page_cache_file_path($directory, $generation,
                pg_page_cache_variant_key($key, $exp['id'], $out['route']['key']));
            $out['entry'] = $read($out['file']);
        }
    }

    return $out;
}

/**
 * Whether the router's request comes from a crawler or a script, by the
 * firewall's verdict as pg_request_is_automated() reads it before init.php.
 *
 * @param array $server $_SERVER
 * @return bool
 */
function pg_page_cache_request_automated(array $server)
{
    if (function_exists('waf_classify_bot')) {
        $class = waf_classify_bot(isset($server['HTTP_USER_AGENT']) ? (string) $server['HTTP_USER_AGENT'] : '');

        if (($class['class'] ?? 'human') !== 'human') {
            return true;
        }
    }

    return function_exists('waf_is_pinegrap_client') && waf_is_pinegrap_client();
}

// ── Experiments ────────────────────────────────────────────────────────────
//
// A page under a running experiment (includes/fn/experiments.php) is kept as
// one copy per variant: the live page's (control) copy under the address's
// key, every other variant under pg_page_cache_variant_key(). Each copy
// carries the experiment's id, control key and weights, so the router can
// read or draw the visitor's bucket without the database.

/**
 * The experiment part of a stored copy's meta line, cleaned: the id, the
 * control key and the weights; null for a copy drawn under no experiment.
 * Pure.
 *
 * @param mixed $exp [id, control, weights]
 * @return array|null
 */
function pg_page_cache_experiment_meta($exp)
{
    if (!is_array($exp) || ((int) ($exp['id'] ?? 0) <= 0) || !is_array($exp['weights'] ?? null)) {
        return null;
    }

    $weights = array();

    foreach ($exp['weights'] as $key => $weight) {
        if (is_string($key) && (preg_match('/^[a-z0-9]{1,8}$/', $key) === 1)) {
            $weights[$key] = max(0, (int) $weight);
        }
    }

    $control = (string) ($exp['control'] ?? '');

    if ((count($weights) < 2) || !isset($weights[$control])) {
        return null;
    }

    return array('id' => (int) $exp['id'], 'control' => $control, 'weights' => $weights);
}

/**
 * The name of a variant's copy: the address's key joined with the
 * experiment and the variant key. Pure.
 *
 * @param string $key pg_page_cache_key()
 * @param int    $experiment_id
 * @param string $variant_key
 * @return string 40 hex characters
 */
function pg_page_cache_variant_key($key, $experiment_id, $variant_key)
{
    return sha1((string) $key . "\nexp" . (int) $experiment_id . ':' . (string) $variant_key);
}

/**
 * Which copy answers a request for a page whose stored copy names an
 * experiment: the variant the visitor's pg_exp cookie holds while it has a
 * weight, else a new draw; a crawler or script always the live page's. Pure
 * but for the draw's random, which may be given.
 *
 * @param array      $exp       pg_page_cache_experiment_meta()
 * @param array      $cookies   $_COOKIE
 * @param bool       $automated pg_page_cache_request_automated()
 * @param float|null $random
 * @return array key (the variant, '' for none), drawn (a new bucket to send),
 *               variant (a copy other than the live page's answers)
 */
function pg_page_cache_experiment_route(array $exp, array $cookies, $automated, $random = null)
{
    $none = array('key' => '', 'drawn' => false, 'variant' => false);

    if ($automated || !function_exists('pg_experiment_pick')) {
        return $none;
    }

    $buckets = pg_experiment_bucket_parse(isset($cookies[PG_EXPERIMENT_COOKIE]) ? $cookies[PG_EXPERIMENT_COOKIE] : '');
    $pick = pg_experiment_pick($exp['weights'], isset($buckets[$exp['id']]) ? $buckets[$exp['id']] : '',
        ($random === null) ? pg_experiment_random() : $random);

    if ($pick['key'] === '') {
        return $none;
    }

    return array('key' => $pick['key'], 'drawn' => $pick['drawn'], 'variant' => ($pick['key'] !== $exp['control']));
}

/**
 * Sends a stored copy: its own headers, the shared-cache headers for what is
 * left of its lifetime (none for a stale one), and the page, except to HEAD.
 *
 * @param array  $lookup pg_page_cache_lookup() with state hit or stale
 * @param string $method
 */
function pg_page_cache_send(array $lookup, $method)
{
    // The page an AI fetcher's request drew, for its counter (waf.php).
    if (function_exists('waf_ai_fetch_page')) {
        waf_ai_fetch_page((int) ($lookup['entry']['meta']['page_id'] ?? 0));
    }

    foreach ($lookup['entry']['meta']['headers'] as $line) {
        header($line);
    }

    foreach (pg_page_cache_headers(pg_page_cache_life_left(pg_page_cache_ttl() - (int) $lookup['age'], time(), (int) ($lookup['entry']['meta']['ends'] ?? 0)),
        !empty($lookup['entry']['meta']['exp']) || !empty($lookup['entry']['meta']['aud']) || !empty($lookup['entry']['meta']['record'])) as $line) {
        header($line);
    }

    header('X-Pinegrap-Cache: ' . (($lookup['state'] === 'hit') ? 'hit' : 'stale'));

    if (strtoupper((string) $method) !== 'HEAD') {
        echo $lookup['entry']['body'];
    }
}

/**
 * get_page.php, after the gate and before the page is printed: stores the
 * page when the router named it and the gate found it cacheable, with the
 * visitor beacon in it when this view would have been counted. Gives the
 * stale copy's lock back either way.
 *
 * Only a request at the page's own address stores it
 * (pg_page_cache_page_address()): a case variant of its name or a part after
 * it the page ignored is answered as drawn and kept nowhere, so the page has
 * one copy, drawn for its own address.
 *
 * @param string $content     the page as it is sent
 * @param int    $page_id
 * @param string $page_name   the name the view is counted on
 * @param string $stored_name the page's name as stored; '' when unknown
 * @param bool   $item_used   whether the page's item lookup used the part after the name
 */
function pg_page_cache_store_page($content, $page_id, $page_name, $stored_name = '', $item_used = false)
{
    $key = defined('PG_PAGE_CACHE_KEY') ? PG_PAGE_CACHE_KEY : '';
    $uri = defined('REQUEST_URL') ? (string) REQUEST_URL : '';

    $reason = pg_page_cache_store_check(array(
        'key' => $key,
        'own_address' => pg_page_cache_page_address($uri, defined('LANGUAGE_PATH') ? LANGUAGE_PATH : (defined('PATH') ? PATH : '/'),
            isset($_GET['page']) && is_string($_GET['page']) ? $_GET['page'] : '', $stored_name, $item_used) === $uri,
        'cacheable' => pg_page_cache_cacheable(),
        'bot' => defined('IS_BOT') && IS_BOT,
        'automated' => function_exists('pg_request_is_automated') && pg_request_is_automated(),
        'bytes' => strlen((string) $content),
        'free' => function_exists('disk_free_space') ? @disk_free_space(PG_FUNCTIONS_DIR . '/data') : false,
    ));

    // A page under a running experiment is kept only as a variant's copy:
    // one drawn for a request that joined no experiment would answer for all.
    // A page shown by country or device is kept per value first.
    $served = function_exists('pg_experiment_served') ? pg_experiment_served() : null;
    $vary = pg_audience_cache_vary();
    $store = pg_page_cache_store_targets($key, $vary, $vary ? pg_audience_request_values($vary, $_SERVER) : array(), $served,
        ($served === null) && function_exists('pg_experiment_for_page') && (pg_experiment_for_page($page_id) !== null));

    if (($reason !== '') || ($store === null) || !pg_page_cache_file_enabled()) {
        pg_page_cache_unlock();
        return;
    }

    $body = (string) $content;

    $item = function_exists('pg_track_content') ? pg_track_content() : array('type' => '', 'id' => 0);
    $record = function_exists('pg_sw_record_view_seen') ? pg_sw_record_view_seen() : array();

    if ((defined('VISITOR_TRACKING') && VISITOR_TRACKING) || !empty($record['form_id']) || ($store['exp'] !== null)) {
        $payload = pg_page_cache_beacon_payload(array(
            'page_id' => $page_id,
            'page_name' => $page_name,
            'pretty' => defined('PRETTY_URL_PATH') ? PRETTY_URL_PATH : '',
            'item_type' => $item['type'] ?? '',
            'item_id' => $item['id'] ?? 0,
            'form_id' => $record['form_id'] ?? 0,
            'record_page_id' => $record['page_id'] ?? 0,
            'exp_id' => is_array($served) ? $served['experiment_id'] : 0,
            'variant_id' => is_array($served) ? $served['variant_id'] : 0,
        ));

        $body = pg_page_cache_beacon_inject($body, $payload,
            pg_page_cache_beacon_sign($payload, defined('ENCRYPTION_KEY') ? (string) ENCRYPTION_KEY : ''),
            (defined('PATH') ? PATH : '/') . (defined('SOFTWARE_DIRECTORY') ? SOFTWARE_DIRECTORY : 'pinegrap') . '/page_view.php');
    }

    $generation = defined('PG_PAGE_CACHE_GENERATION') ? PG_PAGE_CACHE_GENERATION : 0;

    // The address's key holds only the kinds (no page) for a page kept by
    // country or device.
    if ($store['stub'] !== '') {
        pg_page_cache_write(pg_page_cache_file_path(pg_page_cache_directory(), $generation, $store['stub']),
            pg_page_cache_pack(array('created' => time(), 'headers' => array(), 'page_id' => (int) $page_id, 'aud' => $store['aud']), ''));
    }

    pg_page_cache_write(
        pg_page_cache_file_path(pg_page_cache_directory(), $generation, $store['key']),
        pg_page_cache_pack(array('created' => time(), 'headers' => headers_list(), 'page_id' => (int) $page_id,
            'exp' => $store['exp'], 'aud' => $store['aud'], 'ends' => pg_page_cache_ends(pg_page_cache_drawn_at()),
            'record' => pg_page_cache_record_kept()), $body));

    pg_page_cache_unlock();
}

// ── Feeds ──────────────────────────────────────────────────────────────────
//
// A page's public feed (?rss=true) is kept in the same folders, for the same
// lifetime and under the same generation as the pages, and read by
// get_page.php in place of building it. Not by the router: a feed carries no
// script that could count the visit afterwards, so the visit is counted, and
// every access rule asked, before the copy is looked at. Readers' ETag and
// 304 come from the copy's bytes (pg_feed_conditional_answer()).

/**
 * Whether this request's feed may come from a copy or become one: the
 * page's own rules (pg_page_cache_decide()) with the feed's address allowed.
 *
 * @param string $access_control_type the page's folder access
 * @return bool
 */
function pg_page_cache_feed_shared($access_control_type)
{
    if (!defined('PG_PAGE_CACHE_KEY') || !pg_page_cache_file_enabled() || defined('PRETTY_URL_PATH')
        || (defined('USER_LOGGED_IN') && USER_LOGGED_IN)) {
        return false;
    }

    return pg_page_cache_decide(array(
        'ttl' => pg_page_cache_ttl(),
        'method' => isset($_SERVER['REQUEST_METHOD']) ? (string) $_SERVER['REQUEST_METHOD'] : '',
        'status' => http_response_code(),
        'query_string' => pg_page_cache_query_string(isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : ''),
        'get' => $_GET,
        'access_control_type' => (string) $access_control_type,
        'mobile' => defined('MOBILE') && MOBILE,
        'maintenance' => function_exists('pg_maintenance_active') && pg_maintenance_active(),
        'cookies' => $_COOKIE,
        'session' => (isset($_SESSION) && is_array($_SESSION)) ? $_SESSION : array(),
        'set_cookies' => pg_page_cache_set_cookie_names(headers_list()),
        'session_name' => (string) session_name(),
        'personal' => pg_page_cache_personal(),
        'feed' => true,
    ))['cacheable'];
}

/**
 * The kept feed that answers this request, null when there is none: only a
 * fresh one, so no reader is given a feed older than the lifetime.
 *
 * @param string $access_control_type the page's folder access
 * @return array|null body, newest (null when the feed is sent without validators)
 */
function pg_page_cache_feed_read($access_control_type)
{
    if (!pg_page_cache_feed_shared($access_control_type)) {
        return null;
    }

    $entry = pg_page_cache_read(pg_page_cache_file_path(pg_page_cache_directory(), PG_PAGE_CACHE_GENERATION, PG_PAGE_CACHE_KEY));

    if (($entry === null) || ($entry['body'] === '')
        || (pg_page_cache_freshness($entry['meta']['created'], time(), pg_page_cache_ttl(), $entry['meta']['ends']) !== 'fresh')) {
        return null;
    }

    return array('body' => $entry['body'], 'newest' => ($entry['meta']['newest'] < 0) ? null : $entry['meta']['newest']);
}

/**
 * Whether the part after the page's name in a feed's address is a product
 * group's address, letter for letter. A feed answers a made-up part with the
 * page's whole feed, and each would be one more copy.
 *
 * @param string $segment
 * @return bool
 */
function pg_page_cache_feed_group($segment)
{
    return ($segment !== '') && in_array($segment, array_map('strval',
        (array) db_values("SELECT address_name FROM product_groups WHERE address_name = '" . e($segment) . "' AND enabled = '1'")), true);
}

/**
 * Keeps the feed get_page.php built, as it is sent, when every signed-out
 * reader gets the same one: the gate again, now that the feed is built (its
 * status, a reason a builder named with pg_page_cache_personal()), an
 * address of its own, at least one item and no part shown by country or
 * device. An experiment changes nothing here: the feed is the live page's. A
 * crawler's request stores too, as a feed holds nothing that depends on it.
 * Its age counts from the request's start, before the first record was read.
 *
 * @param string   $content     the feed
 * @param int|null $newest      its newest item date; null when it is sent without validators
 * @param int      $page_id
 * @param string   $stored_name the page's name as stored
 * @param string   $access_control_type the page's folder access
 * @param bool     $listed      the list that ?list= names is on the page
 */
function pg_page_cache_feed_store($content, $newest, $page_id, $stored_name, $access_control_type, $listed)
{
    if (!pg_page_cache_feed_shared($access_control_type) || (isset($_GET['list']) && !$listed)
        || (strpos((string) $content, '<item>') === false) || (pg_audience_cache_vary() !== array())) {
        return;
    }

    $uri = defined('REQUEST_URL') ? (string) REQUEST_URL : '';
    $asked = (isset($_GET['page']) && is_string($_GET['page'])) ? $_GET['page'] : '';
    $slash = strpos($asked, '/');

    if (pg_page_cache_store_check(array(
        'key' => PG_PAGE_CACHE_KEY,
        'own_address' => pg_page_cache_page_address($uri, defined('LANGUAGE_PATH') ? LANGUAGE_PATH : (defined('PATH') ? PATH : '/'),
            $asked, $stored_name, ($slash !== false) && pg_page_cache_feed_group((string) substr($asked, $slash + 1))) === $uri,
        'cacheable' => true,
        'bytes' => strlen((string) $content),
        'max_bytes' => PG_PAGE_CACHE_FEED_MAX_BYTES,
        'free' => function_exists('disk_free_space') ? @disk_free_space(PG_FUNCTIONS_DIR . '/data') : false,
    )) !== '') {
        return;
    }

    $drawn = pg_page_cache_drawn_at();

    pg_page_cache_write(
        pg_page_cache_file_path(pg_page_cache_directory(), PG_PAGE_CACHE_GENERATION, PG_PAGE_CACHE_KEY),
        pg_page_cache_pack(array('created' => $drawn, 'page_id' => (int) $page_id, 'ends' => pg_page_cache_ends($drawn),
            'newest' => ($newest === null) ? -1 : max(0, (int) $newest)), $content));
}

/**
 * Where a drawn page is kept when an experiment may be involved: the live
 * page's copy under the address's key, another variant's under its own key,
 * both naming the experiment; null when it is not kept because the page runs
 * an experiment this request did not join. Pure.
 *
 * @param string     $key    the address's key
 * @param array|null $served pg_experiment_served()
 * @param bool       $running_unserved the page runs an experiment, but this
 *                           request was served none of it
 * @return array|null key, exp (pg_page_cache_experiment_meta() or null)
 */
function pg_page_cache_experiment_store($key, $served, $running_unserved)
{
    if (!is_array($served)) {
        return $running_unserved ? null : array('key' => (string) $key, 'exp' => null);
    }

    $exp = pg_page_cache_experiment_meta(array(
        'id' => $served['experiment_id'] ?? 0,
        'control' => $served['control_key'] ?? '',
        'weights' => $served['weights'] ?? null,
    ));

    if (($exp === null) || !isset($exp['weights'][(string) ($served['key'] ?? '')])) {
        return null;
    }

    return array(
        'key' => ((string) $served['key'] === $exp['control']) ? (string) $key : pg_page_cache_variant_key($key, $exp['id'], $served['key']),
        'exp' => $exp,
    );
}

/**
 * Where a drawn page and its audience stub are kept: audience first (the
 * copy's key is that of the request's values, and the address's key gets a
 * stub naming the kinds), then the experiment from that key
 * (pg_page_cache_experiment_store()). Null when nothing is kept, the stub
 * included. Pure.
 *
 * @param string     $key    the address's key
 * @param array      $vary   pg_audience_cache_vary()
 * @param array      $values pg_audience_request_values()
 * @param array|null $served pg_experiment_served()
 * @param bool       $running_unserved
 * @return array|null stub (the address's key, '' for none), key, exp, aud
 */
function pg_page_cache_store_targets($key, array $vary, array $values, $served, $running_unserved)
{
    $vary = pg_audience_vary_clean($vary);
    $base = $vary ? pg_audience_cache_key($key, $vary, $values) : (string) $key;
    $store = pg_page_cache_experiment_store($base, $served, $running_unserved);

    if ($store === null) {
        return null;
    }

    return array('stub' => $vary ? (string) $key : '', 'key' => $store['key'], 'exp' => $store['exp'], 'aud' => $vary);
}

// ── The visitor beacon ─────────────────────────────────────────────────────

/**
 * What a stored page tells page_view.php about the view it stands for, as
 * JSON: the page, the address the visitor used (PRETTY_URL_PATH), the
 * catalogue item (pg_track_content()), the record a record page showed and
 * the experiment variant the copy is. exp_only marks the beacon of a drawn
 * page that was only prefetched (pg_experiment_prefetch_beacon_view()):
 * page_view.php counts its experiment view and page goal and nothing else.
 *
 * @param array $view page_id, page_name, pretty, item_type, item_id, form_id, record_page_id,
 *                    exp_id, variant_id, exp_only
 * @return string '' when it cannot be written
 */
function pg_page_cache_beacon_payload(array $view)
{
    $json = json_encode(array(
        'page_id' => (int) ($view['page_id'] ?? 0),
        'page_name' => (string) ($view['page_name'] ?? ''),
        'pretty' => (string) ($view['pretty'] ?? ''),
        'item_type' => (string) preg_replace('/[^a-z_]/', '', (string) ($view['item_type'] ?? '')),
        'item_id' => (int) ($view['item_id'] ?? 0),
        'form_id' => (int) ($view['form_id'] ?? 0),
        'record_page_id' => (int) ($view['record_page_id'] ?? 0),
        'exp_id' => (int) ($view['exp_id'] ?? 0),
        'variant_id' => (int) ($view['variant_id'] ?? 0),
        'exp_only' => empty($view['exp_only']) ? 0 : 1,
    ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

    return is_string($json) ? $json : '';
}

/**
 * The signature of a beacon payload with the site's key; '' without a key,
 * and then no beacon is written.
 *
 * @param string $payload
 * @param string $key ENCRYPTION_KEY
 * @return string
 */
function pg_page_cache_beacon_sign($payload, $key)
{
    $payload = (string) $payload;
    $key = (string) $key;

    if (($payload === '') || ($key === '')) {
        return '';
    }

    return hash_hmac('sha256', 'page-view:' . $payload, $key);
}

/**
 * Whether a beacon payload carries the signature this site gave it.
 *
 * @param mixed  $payload
 * @param mixed  $signature
 * @param string $key
 * @return bool
 */
function pg_page_cache_beacon_verify($payload, $signature, $key)
{
    if (!is_string($payload) || !is_string($signature) || ($signature === '')) {
        return false;
    }

    $expected = pg_page_cache_beacon_sign($payload, $key);

    return ($expected !== '') && hash_equals($expected, $signature);
}

/**
 * A verified beacon payload read back; null when it names no page.
 *
 * @param string $payload
 * @return array|null
 */
function pg_page_cache_beacon_read($payload)
{
    $data = json_decode((string) $payload, true);

    if (!is_array($data) || !isset($data['page_id']) || ((int) $data['page_id'] <= 0)) {
        return null;
    }

    return array(
        'page_id' => (int) $data['page_id'],
        'page_name' => is_string($data['page_name'] ?? null) ? $data['page_name'] : '',
        'pretty' => is_string($data['pretty'] ?? null) ? $data['pretty'] : '',
        'item_type' => is_string($data['item_type'] ?? null) ? $data['item_type'] : '',
        'item_id' => (int) ($data['item_id'] ?? 0),
        'form_id' => (int) ($data['form_id'] ?? 0),
        'record_page_id' => (int) ($data['record_page_id'] ?? 0),
        'exp_id' => (int) ($data['exp_id'] ?? 0),
        'variant_id' => (int) ($data['variant_id'] ?? 0),
        'exp_only' => !empty($data['exp_only']),
    );
}

/**
 * Puts the beacon into a page, just before its last </body>: one inline
 * script that posts the payload, its signature and document.referrer to
 * page_view.php with navigator.sendBeacon, or fetch with keepalive where
 * that is missing and on a page with a kept form. A page the browser prerenders posts once it is shown
 * (document.prerendering, prerenderingchange). Nothing without a signature
 * or a </body>.
 *
 * @param string $html
 * @param string $payload
 * @param string $signature
 * @param string $url page_view.php
 * @return string
 */
function pg_page_cache_beacon_inject($html, $payload, $signature, $url)
{
    $html = (string) $html;
    $at = strripos($html, '</body>');

    if (((string) $payload === '') || ((string) $signature === '') || ($at === false)) {
        return $html;
    }

    // Every < > & ' " is written as \uXXXX, so nothing in the strings can end
    // the script or the page.
    $flags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES;
    $url_js = json_encode((string) $url, $flags);
    $payload_js = json_encode((string) $payload, $flags);
    $signature_js = json_encode((string) $signature, $flags);

    if (!is_string($url_js) || !is_string($payload_js) || !is_string($signature_js)) {
        return $html;
    }

    // On a first visit this call starts the session, and so does the call for
    // the values of a kept form: that one waits for this one's answer, which
    // sendBeacon() does not tell (assets/js/pg_form_values.js).
    $answered = (strpos($html, 'name="pg_kept"') === false) ? '' : 'if(window.fetch&&window.Request&&"keepalive" in Request.prototype){'
        . 'window.pgPageView=fetch(u,{method:"POST",body:d,keepalive:true,credentials:"same-origin"})["catch"](function(){});return;}';

    $script = '<script>(function(){function g(){try{var u=' . $url_js . ',d=new FormData();'
        . 'd.append("p",' . $payload_js . ');d.append("s",' . $signature_js . ');d.append("r",document.referrer||"");'
        . $answered
        . 'if(navigator.sendBeacon&&navigator.sendBeacon(u,d)){return;}'
        . 'if(window.fetch){fetch(u,{method:"POST",body:d,keepalive:true,credentials:"same-origin"});}'
        . '}catch(e){}}'
        . 'if(document.prerendering){document.addEventListener("prerenderingchange",g,{once:true});}else{g();}'
        . '})();</script>';

    return substr($html, 0, $at) . $script . substr($html, $at);
}

/**
 * The referrer a beacon reports, as init_tracking() reads HTTP_REFERER: an
 * absolute http(s) address of at most 2048 characters, else ''.
 *
 * @param mixed $raw
 * @return string
 */
function pg_page_cache_referer($raw)
{
    if (!is_string($raw)) {
        return '';
    }

    $raw = trim($raw);

    if (!preg_match('#^https?://[^/\s]#i', $raw) || preg_match('/[\x00-\x1f\x7f]/', $raw)) {
        return '';
    }

    return (string) substr($raw, 0, 2048);
}

// ── Making stored pages old ────────────────────────────────────────────────

/**
 * Whether a request may change what pages show, so that every stored page is
 * made old once it ends: a write (not GET, HEAD or OPTIONS) by a signed-in
 * user or an API client. Left out: the beacon, api.php (decided per action,
 * pg_page_cache_panel_dirties()), the chat and the update check, which poll,
 * the favourites, whose hearts a page's script fills in for each visitor,
 * a back-in-stock request, which no page shows, a like of a comment or
 * a record, whose count a stored page shows again after the TTL, and the workspace, whose
 * page and product changes are announced (pg_page_cache_announce_dirties()).
 * An API client's POST /batch only reads (pg_page_cache_api_path_reads()),
 * and its rehearsal writes nothing (pg_page_cache_api_rehearsal()).
 * Nor do the cart and the checkout of a customer count
 * (pg_page_cache_customer_scripts()).
 *
 * @param string $method
 * @param string $script SCRIPT_NAME
 * @param bool   $signed_in
 * @param bool   $api_client    integration.php
 * @param string $api_path      the API path as the server gave it (PATH_INFO)
 * @param bool   $api_rehearsal the API request asked for a dry run
 * @param bool   $staff         the signed-in user has work in the control
 *                              panel (pg_user_has_panel_access())
 * @return bool
 */
function pg_page_cache_request_dirties($method, $script, $signed_in, $api_client, $api_path = '', $api_rehearsal = false, $staff = true)
{
    $method = strtoupper((string) $method);

    if (in_array($method, array('', 'GET', 'HEAD', 'OPTIONS'), true)) {
        return false;
    }

    $script = strtolower(basename(str_replace('\\', '/', (string) $script)));

    // A person signed in may still have a kept page open.
    if ($script === 'form_values.php') {
        return false;
    }

    if (in_array($script, array('page_view.php', 'api.php', 'chat.php', 'software_update_check.php', 'wishlist.php', 'stock_notify.php', 'address_suggest.php', 'sms_code.php', 'consent_answer.php', 'track_shipment.php', 'withdraw.php', 'proof.php', 'course_action.php', 'privacy_request.php', 'comment_like.php', 'record_like.php'), true)
        || (strpos($script, 'workspace') === 0)) {
        return false;
    }

    if ($api_client && !$signed_in && pg_page_cache_api_path_reads($api_path)) {
        return false;
    }

    if ($api_client && $api_rehearsal) {
        return false;
    }

    if ($signed_in && !$staff && in_array($script, pg_page_cache_customer_scripts(), true)) {
        return false;
    }

    return (bool) $signed_in || (bool) $api_client;
}

/**
 * The scripts a signed-in customer shops with: a POST to one of them by
 * somebody without work in the control panel leaves the stored pages alone.
 * They write the customer's own cart, order and addresses. What an order
 * changes on a public page (sold out, back on sale, a date that is full, an
 * offer used up) marks the pages where it is written, so it does for a guest
 * and for a payment service's message too. A script that is not here makes
 * the pages old, whoever posts to it; tests/page_cache_customer_posts_test.php
 * says for every script a customer reaches what it changes.
 *
 * @return string[]
 */
function pg_page_cache_customer_scripts()
{
    return array(
        // The cart.
        'catalog_detail.php', 'order_form.php', 'shopping_cart.php', 'cart_action.php', 'cart_quote.php', 'reorder.php',
        'reserve_calendar_event.php', 'remove_item_from_cart.php', 'remove_gift_card_from_order.php',
        'order_history_reorder.php', 'order_history_retrieve_order.php', 'order_history_delete_order.php',
        // The checkout.
        'express_order.php', 'shipping_address_and_arrival.php', 'shipping_method.php', 'billing_information.php', 'order_preview.php',
        // The order, and what only its buyer sees.
        'cancel_order.php', 'update_address_book.php', 'remove_recipient.php', 'update_currency.php', 'update_market.php',
    );
}

/**
 * Whether an API request asked for a dry run (X-Dry-Run, or dry_run in the
 * query string), read by the rule of api_dry_run_value() in
 * includes/api/dry_run.php, which init.php runs before. A rehearsal answers
 * 200 and writes nothing, so it must not make every stored page old; a value
 * that is neither true nor false is refused with 400, which marks nothing
 * either.
 *
 * @param mixed $header the X-Dry-Run header
 * @param mixed $query  dry_run of the query string
 * @return bool
 */
function pg_page_cache_api_rehearsal($header, $query)
{
    foreach (array($header, $query) as $raw) {
        if (is_scalar($raw) && in_array(strtolower(trim((string) $raw)), array('1', 'true', 'yes', 'on'), true)) {
            return true;
        }
    }

    return false;
}

/**
 * The API path of this request as the server gave it, for
 * pg_page_cache_request_dirties(): PATH_INFO, or IIS's ORIG_PATH_INFO, or the
 * ?path= fallback, chosen as api_request_path() chooses: an ORIG_PATH_INFO
 * that holds only the entry script carries no route, so ?path= is read then.
 *
 * @param array|null $server $_SERVER when null
 * @param array|null $get    $_GET when null
 * @return string
 */
function pg_page_cache_request_api_path($server = null, $get = null)
{
    $server = is_array($server) ? $server : $_SERVER;
    $get = is_array($get) ? $get : $_GET;

    foreach (array('PATH_INFO', 'ORIG_PATH_INFO') as $key) {
        if (!isset($server[$key]) || !is_string($server[$key]) || ($server[$key] === '')) {
            continue;
        }

        $after = str_replace('\\', '/', $server[$key]);
        $script = stripos($after, 'integration.php');

        if ($script !== false) {
            $after = substr($after, $script + strlen('integration.php'));
        }

        if (trim((string) $after, '/') !== '') {
            return $server[$key];
        }
    }

    return (isset($get['path']) && is_string($get['path'])) ? $get['path'] : '';
}

/**
 * Whether an API path is a route that answers reads with POST: /batch, which
 * runs several GETs in one request (includes/api/resources/batch.php) and is
 * what a team device polls. The path may still carry the entry script, as
 * IIS's ORIG_PATH_INFO does.
 *
 * @param string $path
 * @return bool
 */
function pg_page_cache_api_path_reads($path)
{
    $path = str_replace('\\', '/', (string) $path);

    $script = stripos($path, 'integration.php');

    if ($script !== false) {
        $path = substr($path, $script + strlen('integration.php'));
    }

    $path = '/' . trim((string) preg_replace('#/+#', '/', $path), '/');

    return strtolower($path) === '/batch';
}

/**
 * Whether an api.php action may change what pages show: a write of the
 * content, designer, commerce, shared component, file explorer or record
 * edit in place handlers, except the visitor actions (a 'public' row). Dashboard, notification and system
 * polls are writes of their own and leave stored pages alone. The actions
 * that carry many sub-actions on one write row (pg_page_cache_panel_sub_actions())
 * count only for a sub-action that changes what a visitor may see: the
 * editor's presence heartbeat alone runs every twenty seconds.
 *
 * @param string     $action
 * @param array|null $entry   its pg_panel_actions() row
 * @param array      $request the request api.php decoded
 * @return bool
 */
function pg_page_cache_panel_dirties($action, $entry, array $request = array())
{
    if (!is_array($entry) || empty($entry['write'])) {
        return false;
    }

    // A row a visitor reaches without signing in (the cart, the shipping
    // lookups, the express order's tax totals) answers that visitor: none
    // changes what a stored page shows, and each call would empty them all.
    if (!empty($entry['public'])) {
        return false;
    }

    $action = (string) $action;

    if (in_array($action, array('add_to_cart', 'get_delivery_date', 'get_shipping_methods'), true)) {
        return false;
    }

    $sub_actions = pg_page_cache_panel_sub_actions();

    if (isset($sub_actions[$action])) {
        $key = $sub_actions[$action]['key'];
        $sub = (isset($request[$key]) && is_string($request[$key])) ? $request[$key] : '';

        // Bulk Rename asks how its names would be stored while the operator
        // types; that answer writes nothing.
        if (($action === 'file_explorer') && ($sub === 'explorer_rename') && !empty($request['preview'])) {
            return false;
        }

        return in_array($sub, $sub_actions[$action]['dirty'], true);
    }

    return in_array((string) ($entry['file'] ?? ''), array('content.php', 'designer.php', 'commerce.php', 'shared_component.php', 'explorer.php', 'record_edit.php'), true);
}

/**
 * The api.php actions that carry many sub-actions on one write row, the
 * request key that names the sub-action, the ones that may change what a
 * visitor sees ('dirty') and the ones that do not ('clean': reads, polls,
 * the editor's own state, templates and assistant proposals that reach no
 * page until it is saved). A sub-action in neither list leaves stored pages
 * alone; tests/page_cache_test.php checks that every one the handlers answer
 * is in a list.
 *
 * @return array
 */
function pg_page_cache_panel_sub_actions()
{
    return array(
        'designer' => array(
            'key' => 'sub_action',
            'dirty' => array('form_adopt', 'page_detach', 'page_delete', 'import_paste', 'design_publish',
                'design_rename', 'design_delete', 'template_setup', 'site_legal_setup', 'theme_save', 'theme_look_save', 'theme_palette_save',
                'collection_pages', 'cleanup_remove', 'record_new_create', 'ai_set_apply', 'ai_set_revert', 'ai_apply_page'),
            'clean' => array('presence', 'leave', 'lock_release', 'note_save', 'notes_fetch', 'form_fields',
                'design_targets', 'selectable_pages', 'page_load', 'import_fragment', 'seo_check',
                'widget_ghosts', 'data_view_tables', 'preview_widgets', 'preview_widgets_batch', 'preview_records', 'preview_record_open', 'content_records', 'record_new_read', 'record_new_address', 'legacy_region_preview', 'page_regions_import', 'template_prepare', 'site_kit', 'ai_site_add', 'template_theme', 'template_from_design',
                'template_delete', 'template_discard', 'tab_layout', 'revisions_list', 'revision_get', 'compare_render', 'activity_list',
                'theme_look_css', 'theme_palette_css', 'variables_state', 'style_guide', 'cleanup_list', 'library_export', 'library_import',
                'prototype_links', 'prototype_link_create', 'prototype_link_address', 'prototype_link_revoke', 'prototype_map', 'prototype_status', 'prototype_visitors',
                'prototype_phone', 'prototype_phone_end',
                'proto_comments', 'proto_comments_seen', 'proto_comment_answer', 'proto_comment_resolve', 'proto_comment_delete', 'proto_comment_task',
                'page_clicks', 'page_clicks_records', 'sketch_details', 'sketch_ai', 'site_plan', 'site_photos', 'site_banner', 'figma_file', 'figma_pictures', 'figma_import', 'canva_page', 'canva_colors', 'canva_drop',
                'ai_tab_open', 'ai_state', 'ai_give', 'ai_ask', 'ai_attach_folder', 'ai_attach_check', 'ai_picture_take', 'ai_photo_keep', 'ai_screen', 'ai_status', 'ai_short', 'ai_cancel', 'ai_console_result', 'ai_look_check', 'ai_compress', 'ai_earlier', 'ai_new_conversation', 'ai_apply', 'ai_preview', 'ai_preview_page', 'ai_dismiss', 'ai_set', 'ai_check_tree', 'ai_check_save'),
        ),
        'designer_file' => array(
            'key' => 'sub_action',
            'dirty' => array('create', 'delete', 'save'),
            'clean' => array('list_folders', 'read'),
        ),
        'dynamic_region_code' => array(
            'key' => 'sub_action',
            'dirty' => array('save'),
            'clean' => array('read'),
        ),
        'layout_code' => array(
            'key' => 'sub_action',
            'dirty' => array('save'),
            'clean' => array('read', 'regenerate', 'convert', 'convert_type'),
        ),
        'shared_component' => array(
            'key' => 'sub_action',
            'dirty' => array('create', 'from_designer_region', 'from_common_region', 'update', 'content_update', 'set_content_editable', 'update_config',
                'rename', 'delete', 'delete_many'),
            'clean' => array('list', 'usage_all', 'prefetch', 'get', 'home_rows', 'list_custom_forms',
                'list_form_item_view_pages', 'list_calendars', 'list_calendar_event_pages', 'list_regions',
                'list_product_groups', 'fee_product_field', 'list_folders', 'list_catalog_pages', 'list_catalog_listing_pages',
                'list_catalog_detail_pages', 'list_shopping_cart_pages', 'list_all_pages', 'list_form_fields', 'template_layouts', 'starter_layouts'),
        ),
        'file_explorer' => array(
            'key' => 'type',
            'dirty' => array('explorer_create_folder', 'explorer_create_file', 'explorer_create_office', 'explorer_rename', 'explorer_move',
                'explorer_paste', 'explorer_delete_files', 'explorer_upload', 'explorer_folder_access_set',
                'explorer_recycle_delete', 'explorer_recycle_restore', 'explorer_make_home', 'explorer_hard_delete',
                'explorer_optimize', 'explorer_webp', 'explorer_folder_settings_set',
                'explorer_pages_bulk_edit', 'explorer_files_bulk_edit', 'explorer_file_save', 'explorer_office_copy',
                'explorer_rotate', 'explorer_backup_extract', 'explorer_zip_create', 'explorer_zip_extract',
                'explorer_short_link_create', 'explorer_short_link_rename', 'explorer_short_link_update',
                'explorer_short_link_duplicate', 'explorer_short_link_delete', 'explorer_catalog_recycle',
                'explorer_catalog_restore', 'explorer_catalog_purge', 'explorer_catalog_enable',
                'explorer_products_bulk_edit', 'explorer_catalog_quick_edit', 'explorer_catalog_access_set',
                'explorer_catalog_membership_remove', 'explorer_catalog_create_group',
                'explorer_catalog_rename', 'explorer_catalog_paste', 'delete_file'),
            'clean' => array('explorer_list', 'explorer_tree', 'explorer_new_name', 'explorer_folder_options',
                'explorer_folder_access_get', 'explorer_access_user_search', 'explorer_delete_check', 'explorer_folder_settings_get',
                'explorer_bulk_page_options', 'explorer_bulk_file_options', 'explorer_shared_list',
                'explorer_files_design', 'explorer_file_get', 'explorer_office_preview',
                'explorer_file_usage', 'explorer_page_usage', 'explorer_backups_list', 'explorer_backup_zip',
                'explorer_backup_rename', 'explorer_backup_copy', 'explorer_backup_delete',
                'explorer_backup_upload', 'explorer_backup_chmod',
                'explorer_erp_tree', 'explorer_erp_list', 'explorer_short_links_list',
                'explorer_short_link_options', 'explorer_catalog_list', 'explorer_catalog_tree',
                'explorer_catalog_pages', 'explorer_bulk_product_options', 'explorer_catalog_access_get',
                'get_folder_id', 'get_breadcrumb', 'get_tables'),
        ),
    );
}

/**
 * Whether a tool call of the MCP server changed what pages may show: its API
 * route writes (not GET or HEAD), it was no rehearsal (X-Dry-Run; null is an
 * invalid flag, refused) and the route answered with success. The server
 * answers reads with POST too, so the request method says nothing.
 *
 * @param string    $method      the route's method
 * @param bool|null $dry_run
 * @param int       $status_code what the route answered with
 * @return bool
 */
function pg_page_cache_mcp_dirties($method, $dry_run, $status_code)
{
    if (in_array(strtoupper((string) $method), array('', 'GET', 'HEAD', 'OPTIONS'), true)) {
        return false;
    }

    if ($dry_run !== false) {
        return false;
    }

    return ((int) $status_code >= 200) && ((int) $status_code < 300);
}

/**
 * Whether an announced event (pg_announce()) changes what pages show: a page,
 * a product, a product group or a file. Stock moves with every sale and is
 * left to the lifetime; a product that sells out is caught where it happens
 * (submit_order.php).
 *
 * @param string $event
 * @return bool
 */
function pg_page_cache_announce_dirties($event)
{
    return (bool) preg_match('/^(page|product|product_group|file)\./', (string) $event);
}

/**
 * Whether a Workspace proposal the Workspace applied (ws_change_write())
 * changed what pages show: a page, a file, a product, a product group or a
 * variant set, a product attribute, an offer (prices), a form record, a
 * calendar, its event or an event location, and the assistants' writes: a comment published, hidden or answered, a form's
 * page (taken back to the bin), a draft published, a page's text, a
 * translation, a menu item, a short link (a stored 404 under its name), an
 * earlier version of a page, its times, a release bundle, an ad, an auto
 * dialog, a region. A
 * new page or record (a draft), a new product (not on sale), a folder,
 * a review date and a redirect over an address that answered 404 are on
 * no stored page. The
 * workspace scripts are left out of pg_page_cache_request_dirties(), and
 * several of these writes announce nothing the cache hears (a page or file
 * put in the bin, a file edit, an offer, a record, an event). Stock waits
 * for the lifetime, as everywhere; orders, contacts, the ERP, users and the
 * Workspace's own items are on no page. A refused write changed nothing.
 *
 * @param string     $type a kind of ws_change_types()
 * @param array|null $done the writer's answer
 * @return bool
 */
function pg_page_cache_ws_change_dirties($type, $done)
{
    if (!is_array($done) || empty($done['ok'])) {
        return false;
    }

    return in_array((string) $type, array('page', 'file', 'product', 'product_group', 'variant_set', 'product_attribute', 'offer', 'form', 'calendar_event', 'calendar', 'calendar_day', 'event_location',
        'comment', 'form_new', 'page_publish', 'page_text', 'translation', 'record_translation', 'setting', 'menu_item', 'short_link',
        'page_restore', 'page_times', 'bundle_publish', 'ad', 'ad_region', 'auto_dialog', 'common_region'), true);
}

/**
 * Marks this request as one that changed what pages show: once it ends
 * without an error status, every stored page is made old. The number is
 * raised while the page cache is off too: the kept sitemap.xml follows it
 * (pg_sitemap_info_cached()).
 */
function pg_page_cache_mark_dirty()
{
    static $registered = false;

    if ($registered) {
        return;
    }

    $registered = true;

    register_shutdown_function('pg_page_cache_dirty_shutdown');
}

/**
 * Shutdown function of pg_page_cache_mark_dirty(): a request that ended in an
 * error changed nothing.
 */
function pg_page_cache_dirty_shutdown()
{
    $code = http_response_code();

    if (($code !== false) && ((int) $code >= 400)) {
        return;
    }

    pg_page_cache_bump();
}

/**
 * Makes every stored page old: raises config.page_cache_generation. One
 * UPDATE, the number is read by the router from the config row it reads
 * anyway; nothing before the upgrade step.
 *
 * @return bool
 */
function pg_page_cache_bump()
{
    if (!class_exists('db') || empty(db::$con) || !function_exists('pg_schema_has') || !pg_schema_has('config', 'page_cache_generation')) {
        return false;
    }

    return (bool) @mysqli_query(db::$con, "UPDATE config SET page_cache_generation = page_cache_generation + 1");
}

/**
 * The generation in force, read from the database; 0 before the upgrade
 * step.
 *
 * @return int
 */
function pg_page_cache_generation()
{
    if (!class_exists('db') || empty(db::$con) || !function_exists('pg_schema_has') || !pg_schema_has('config', 'page_cache_generation')) {
        return 0;
    }

    $result = @mysqli_query(db::$con, "SELECT page_cache_generation FROM config LIMIT 1");
    $row = $result ? mysqli_fetch_row($result) : null;

    return is_array($row) ? (int) $row[0] : 0;
}

// ── Purge and sweep ────────────────────────────────────────────────────────

/**
 * The purge (pg_purge_caches()): every stored page is made old and the
 * folder is set aside, for the general job to delete.
 *
 * @return bool whether there was anything to drop
 */
function pg_page_cache_purge()
{
    $directory = pg_page_cache_directory();
    $bumped = pg_page_cache_bump();

    if (!is_dir($directory)) {
        return $bumped;
    }

    return @rename($directory, $directory . '.old-' . time() . '-' . mt_rand(1000, 9999)) || $bumped;
}

/**
 * Deletes a folder tree for as long as the deadline allows.
 *
 * @param string $path
 * @param float  $deadline microtime(true)
 * @param int    $older_than delete only files changed before this time; 0 for all
 * @return array finished (bool), files (int)
 */
function pg_page_cache_remove_tree($path, $deadline, $older_than = 0)
{
    $result = array('finished' => true, 'files' => 0);
    $entries = @scandir($path);

    if (!is_array($entries)) {
        return $result;
    }

    foreach ($entries as $entry) {
        if (($entry === '.') || ($entry === '..')) {
            continue;
        }

        if (microtime(true) > $deadline) {
            $result['finished'] = false;
            return $result;
        }

        $item = $path . '/' . $entry;

        if (is_dir($item) && !is_link($item)) {
            $inner = pg_page_cache_remove_tree($item, $deadline, $older_than);
            $result['files'] += $inner['files'];

            if (!$inner['finished']) {
                $result['finished'] = false;
                return $result;
            }

            @rmdir($item);
            continue;
        }

        $changed = @filemtime($item);

        if (($older_than > 0) && ($changed !== false) && ($changed >= $older_than)) {
            continue;
        }

        if (@unlink($item)) {
            $result['files']++;
        }
    }

    return $result;
}

/**
 * The general job's pass, at most once every ten minutes and for as many
 * seconds as it is given: folders a purge set aside, generations other than
 * the one in force, and in that one the copies older than twice the lifetime
 * and the locks and half-written files a dead request left. With the cache
 * off, everything goes.
 *
 * @param int      $seconds
 * @param int|null $generation the one in force; read from the database when
 *                             there is work to do
 * @return array state (done, more, skipped), files
 */
function pg_page_cache_sweep_run($seconds = 10, $generation = null)
{
    $directory = pg_page_cache_directory();
    $parent = dirname($directory);
    $result = array('state' => 'skipped', 'files' => 0);
    $now = time();
    $deadline = microtime(true) + max(1, (int) $seconds);

    $aside = glob($directory . '.old-*', GLOB_ONLYDIR);
    $aside = is_array($aside) ? $aside : array();

    $stamp = $parent . '/page-sweep.txt';
    $last = is_file($stamp) ? (int) @file_get_contents($stamp) : 0;

    if (!$aside && (!is_dir($directory) || ($last > ($now - 600)))) {
        return $result;
    }

    $result['state'] = 'done';
    $ttl = pg_page_cache_file_enabled() ? pg_page_cache_ttl() : 0;

    if ($generation === null) {
        $generation = pg_page_cache_generation();
    }

    foreach ($aside as $folder) {
        $removed = pg_page_cache_remove_tree($folder, $deadline);
        $result['files'] += $removed['files'];

        if (!$removed['finished']) {
            $result['state'] = 'more';
            return $result;
        }

        @rmdir($folder);
    }

    $entries = is_dir($directory) ? @scandir($directory) : array();

    foreach ((is_array($entries) ? $entries : array()) as $entry) {
        if (!preg_match('/^g(\d+)$/', $entry, $match)) {
            continue;
        }

        $current = ($ttl > 0) && ((int) $match[1] === (int) $generation);
        $removed = pg_page_cache_remove_tree($directory . '/' . $entry, $deadline, $current ? ($now - (2 * $ttl)) : 0);
        $result['files'] += $removed['files'];

        if (!$removed['finished']) {
            $result['state'] = 'more';
            return $result;
        }

        if (!$current) {
            @rmdir($directory . '/' . $entry);
        }
    }

    @file_put_contents($stamp, (string) $now);

    return $result;
}
