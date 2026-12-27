<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Cookie consent: the notice in the bottom-left corner of a visitor page, the
 * visitor's choice, and the gate the optional cookies go through.
 *
 * The choice lives in one first-party cookie, pg_consent, written by the
 * notice's script (assets/js/pg_consent.js) and read here. Its value is a
 * version followed by one flag per category the visitor has answered:
 * "1.a1.m0" is statistics yes, marketing no. A category the value does not
 * mention is unanswered, so a category that appears on the site later is
 * asked about again without losing the answers already given.
 *
 * Necessary cookies are never gated. The statistics and marketing cookies the
 * software sets itself go through pg_consent_setcookie(); third-party scripts
 * are written as inert <script type="text/plain" data-pg-consent="..."> and
 * the notice's script starts them in place once the visitor agrees, so no
 * reload is needed. With the setting off nothing is held back and every
 * cookie is set as it always was.
 *
 * Refusing is offered exactly like accepting: the first view of the notice
 * draws Settings, Reject all and Accept all alike, and no optional category
 * is switched on for the visitor. Google tags a site adds without holding
 * them hear the answer through Google Consent Mode v2: the page's <head>
 * opens with a "default" from the stored answer (everything denied until the
 * visitor allows it) and the notice's script sends each answer as an
 * "update" before any held script starts.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/consent_players.php');

/**
 * How many answers one address may record in the window, counted with the
 * firewall's counters, which work with the firewall off. A visitor answers a
 * few times an hour at most; a script posting in a loop is stopped here.
 */
define('PG_CONSENT_ANSWER_WRITE_LIMIT', 20);
define('PG_CONSENT_ANSWER_WRITE_WINDOW', 3600);

/**
 * The longest pg_consent value an answer post may carry. A value the script
 * writes is a few bytes per category; a longer one is refused before it is
 * split.
 */
define('PG_CONSENT_ANSWER_MAX_LENGTH', 32);

// The one cookie auto dialogs (pop-ups) keep their memory in: each dialog's
// id, the time it was last shown and its state, written by frontend.src.js.
define('PG_POPUP_COOKIE', 'pg_popup');

/**
 * Whether the site asks for consent. False before the schema step has run.
 */
function pg_consent_enabled()
{
    return defined('COOKIE_CONSENT') && COOKIE_CONSENT;
}

/**
 * The Google tag ID of the site's gtag script (G-, GT-, AW-, DC- or the old
 * UA- form), trimmed; '' when the value is anything else. The ID is printed
 * into a script address and an inline script, so nothing but letters, digits
 * and dashes passes.
 *
 * @param  mixed $value
 * @return string
 */
function pg_ga_tag_id($value)
{
    $value = trim((string) $value);

    return preg_match('/^(G|GT|AW|DC|UA)-[A-Z0-9-]{4,30}$/iD', $value) ? $value : '';
}

/**
 * Whether the site's pages print the software's Google tag: Google Analytics
 * is on and the stored Web Property ID passes pg_ga_tag_id(). The cookie
 * notice lists the _ga cookies only then, as get_page_content.php prints the
 * tag only then. Pure.
 *
 * @param  mixed $ga_on     the Enable Google Analytics switch
 * @param  mixed $stored_id the stored Web Property ID
 * @return bool
 */
function pg_ga_tag_prints($ga_on, $stored_id)
{
    return (bool) $ga_on && (pg_ga_tag_id($stored_id) !== '');
}

/**
 * The optional categories and the letter each one has in the cookie value.
 * The notice's script carries the same map.
 *
 * @return array category => letter
 */
function pg_consent_category_letters()
{
    return array('analytics' => 'a', 'marketing' => 'm');
}

/**
 * The answers a pg_consent cookie value holds. An unknown version or a
 * malformed value counts as no answer at all; an unknown part is skipped.
 *
 * @param mixed $raw the cookie value
 * @return array category => bool, only for the categories answered
 */
function pg_consent_parse($raw)
{
    $choices = array();

    if (!is_string($raw) || ($raw === '')) {
        return $choices;
    }

    $parts = explode('.', $raw);

    if (array_shift($parts) !== '1') {
        return $choices;
    }

    $categories = array_flip(pg_consent_category_letters());

    foreach ($parts as $part) {
        if (preg_match('/^([a-z])([01])$/', $part, $match) && isset($categories[$match[1]])) {
            $choices[$categories[$match[1]]] = ($match[2] === '1');
        }
    }

    return $choices;
}

/**
 * Whether a value is one the notice's script writes: version 1, then each
 * known category letter at most once with 0 or 1. Stricter than
 * pg_consent_parse(), which reads what it can: an answer posted to
 * consent_answer.php that the script could not have written records nothing.
 *
 * @param mixed $raw
 * @return bool
 */
function pg_consent_answer_valid($raw)
{
    if (!is_string($raw) || (strlen($raw) > PG_CONSENT_ANSWER_MAX_LENGTH)
        || (preg_match('/^1((?:\.[a-z][01])*)$/D', $raw, $match) !== 1)) {
        return false;
    }

    $known = array_flip(pg_consent_category_letters());
    $seen = array();

    foreach (($match[1] === '') ? array() : explode('.', substr($match[1], 1)) as $part) {
        $letter = $part[0];

        if (!isset($known[$letter]) || isset($seen[$letter])) {
            return false;
        }

        $seen[$letter] = true;
    }

    return true;
}

/**
 * The consent_log rows an answer from the notice needs: one per category
 * whose answer differs from the cookie value before it. A category the answer
 * leaves out is no change; a value before it that cannot be read counts as no
 * answer at all. The baseline is the visitor's own cookie, not the log: an
 * anonymous visitor has no rows to compare with, and every browser answers
 * for itself.
 *
 * @param mixed $before the pg_consent value before the answer
 * @param mixed $answer the value the notice wrote
 * @return array[]|null  list of array('channel' => 'cookie', 'purpose' => ..,
 *                       'status' => granted | refused), or null when the
 *                       answer is malformed (pg_consent_answer_valid()) or
 *                       the value before it is longer than any the script
 *                       writes
 */
function pg_consent_answer_changes($before, $answer)
{
    if (!pg_consent_answer_valid($answer) || (is_string($before) && (strlen($before) > PG_CONSENT_ANSWER_MAX_LENGTH))) {
        return null;
    }

    $old = pg_consent_parse($before);
    $new = pg_consent_parse($answer);
    $changes = array();

    // In the order of the categories, whatever the order in the value.
    foreach (array_keys(pg_consent_category_letters()) as $category) {
        if (!isset($new[$category]) || (isset($old[$category]) && ($old[$category] === $new[$category]))) {
            continue;
        }

        $changes[] = array('channel' => 'cookie', 'purpose' => $category, 'status' => $new[$category] ? 'granted' : 'refused');
    }

    return $changes;
}

/**
 * Whether consent_answer.php acts on an answer's changes (the ad services'
 * rows lose the buyer's ids, the session its ad click ids, the journey its
 * browser row): for every answer that passed the checks, also one over the
 * address's log limit (429). The limit guards consent_log, and many visitors
 * share one carrier or office address; a refusal it swallowed let an order's
 * ad rows go out after marketing was refused. Pure.
 *
 * @param array[]|null $changes pg_consent_answer_changes()
 * @param int $status the answer's HTTP status
 * @return bool
 */
function pg_consent_answer_acts($changes, $status)
{
    return !empty($changes) && in_array((int) $status, array(200, 429), true);
}

/**
 * Whether this request's address has recorded too many answers in the
 * window (PG_CONSENT_ANSWER_WRITE_LIMIT). The same-origin check stops other
 * sites' pages, not scripts, and the firewall's own limits refuse nothing
 * while it is off or in monitor mode, so the endpoint counts for itself.
 *
 * @return bool
 */
function pg_consent_answer_throttled()
{
    if (!function_exists('waf_rate_exceeded') || !function_exists('waf_client_ip') || !function_exists('waf_ip_subject')) {
        return false;
    }

    $ip = (string) waf_client_ip();

    if ($ip === '') {
        return false;
    }

    $exceeded = waf_rate_exceeded(waf_ip_subject($ip), 'consent_answer', PG_CONSENT_ANSWER_WRITE_LIMIT, PG_CONSENT_ANSWER_WRITE_WINDOW);

    if (function_exists('waf_rate_sweep') && (mt_rand(1, 50) === 1)) {
        waf_rate_sweep();
    }

    if (!$exceeded) {
        return false;
    }

    if (function_exists('waf_log_event') && isset(db::$con) && db::$con) {
        waf_log_event('rate', 'rate-consent-answer', 'rate', 5, 'consent_answer.php', PG_CONSENT_ANSWER_WRITE_LIMIT . '/' . (int) round(PG_CONSENT_ANSWER_WRITE_WINDOW / 60) . 'min');
    }

    if (function_exists('waf_text_log')) {
        waf_text_log('DENY', $ip, array('status' => 429, 'rule' => 'rate-consent-answer'));
    }

    return true;
}

/**
 * Whether a post comes from a page of this site. The answer endpoint is
 * anonymous and a cached page carries no form token, so this stands in for
 * the CSRF check: Sec-Fetch-Site when the browser sends it, otherwise the
 * Origin's host (pg_request_same_origin()). A post with neither is refused;
 * every browser that runs the notice sends Origin on a POST.
 *
 * @param array $server $_SERVER
 * @return bool
 */
function pg_consent_answer_same_origin(array $server)
{
    return pg_request_same_origin($server);
}

/**
 * The answers this request's visitor has given, from the pg_consent cookie.
 *
 * @return array category => bool, only for the categories answered
 */
function pg_consent_choices()
{
    $raw = (isset($_COOKIE['pg_consent']) && is_string($_COOKIE['pg_consent'])) ? $_COOKIE['pg_consent'] : '';

    return pg_consent_parse($raw);
}

/**
 * Whether a cookie of an optional category may be set on this request: always
 * when the site does not ask for consent, otherwise only after the visitor
 * said yes to that category.
 *
 * @param string $category analytics | marketing
 * @return bool
 */
function pg_consent_allows($category)
{
    if (!pg_consent_enabled()) {
        return true;
    }

    $choices = pg_consent_choices();

    return !empty($choices[$category]);
}

/**
 * Whether pages are drawn the same for every answer to the notice: while the
 * page cache is on. One copy then serves them all; the line in the page's
 * <head> (pg_consent_mode_script()) and pg_consent.js read the answer.
 *
 * @return bool
 */
function pg_consent_drawn_for_all()
{
    return function_exists('pg_page_cache_ttl') && (pg_page_cache_ttl() > 0);
}

/**
 * The answers a page is drawn by: none while the page is drawn for all, else
 * the visitor's. Only for what is printed into the page. What the server
 * itself decides (a cookie, a count, the visit) asks pg_consent_choices().
 *
 * @param bool|null $for_all pg_consent_drawn_for_all() when null
 * @return array category => bool
 */
function pg_consent_drawn_choices($for_all = null)
{
    return (($for_all === null) ? pg_consent_drawn_for_all() : $for_all) ? array() : pg_consent_choices();
}

/**
 * pg_consent_allows() for what is printed into the page: a tag that waits for
 * a category is held while the page is drawn for all, and pg_consent.js
 * starts it.
 *
 * @param string $category analytics | marketing
 * @return bool
 */
function pg_consent_drawn_allows($category)
{
    return !pg_consent_enabled() || !empty(pg_consent_drawn_choices()[$category]);
}

/**
 * Whether a set of answers leaves an anonymous count of statistics standing:
 * with the notice off always; with it on unless statistics were refused
 * (a0, which closing the notice writes too). A visitor who has not answered
 * yet, or whose cookie cannot be read, has refused nothing. This is no
 * permission: a cookie or a held script asks pg_consent_allows(). Pure.
 *
 * @param bool  $enabled pg_consent_enabled()
 * @param array $choices category => bool (pg_consent_parse())
 * @return bool
 */
function pg_consent_statistics_not_refused_by($enabled, array $choices)
{
    if (!$enabled) {
        return true;
    }

    return !(array_key_exists('analytics', $choices) && ($choices['analytics'] === false));
}

/**
 * The one check of the anonymous counts (clicks and scroll depth, a pop-up's
 * events): true unless this visitor refused statistics in the cookie notice.
 *
 * @return bool
 */
function pg_consent_statistics_not_refused()
{
    return pg_consent_statistics_not_refused_by(pg_consent_enabled(), pg_consent_choices());
}

/**
 * The Google Consent Mode v2 states for a set of answers: statistics decides
 * analytics_storage, marketing the three advertising types. A category not
 * answered yet, or refused, is denied. pg_consent.js maps an answer the same
 * way when it sends the update.
 *
 * @param array $choices category => bool (pg_consent_parse())
 * @return array state name => granted | denied
 */
function pg_consent_mode_states($choices)
{
    $marketing = !empty($choices['marketing']) ? 'granted' : 'denied';

    return array(
        'ad_storage' => $marketing,
        'ad_user_data' => $marketing,
        'ad_personalization' => $marketing,
        'analytics_storage' => !empty($choices['analytics']) ? 'granted' : 'denied',
    );
}

/**
 * The inline script that sets the Consent Mode default. It only queues the
 * command on window.dataLayer, the way Google's own snippet does, and leaves
 * window.gtag alone: a page without Google tags gets nothing else from it,
 * and gtag.js or Tag Manager reads the queue in order when it loads.
 *
 * In a page drawn for all the line reads the visitor's answer from the
 * pg_consent cookie, by the rules of pg_consent_parse(): the update of
 * pg_consent.js comes too late for a tag of the page that runs at once, which
 * would hear a refusal from a visitor who said yes.
 *
 * @param array $choices     category => bool (pg_consent_parse())
 * @param bool  $from_cookie the browser reads the answer, $choices is not used
 * @return string
 */
function pg_consent_mode_script($choices, $from_cookie = false)
{
    if ($from_cookie) {
        // Which letter grants each state, asked of the one map.
        $states = pg_consent_mode_states(array());

        foreach (pg_consent_category_letters() as $category => $letter) {
            foreach (array_keys(pg_consent_mode_states(array($category => true)), 'granted', true) as $state) {
                $states[$state] = $letter;
            }
        }

        return '<script data-pg-consent-mode>window.dataLayer=window.dataLayer||[];'
            . '(function(){function gtag(){dataLayer.push(arguments);}'
            . 'var s=' . json_encode($states) . ',c={},p=[],k;'
            . 'try{p=((document.cookie.match(/(?:^|;\\s*)pg_consent=([^;]*)/)||[])[1]||"").split(".");}catch(e){}'
            . 'if(p.shift()==="1"){p.forEach(function(a){if(/^[a-z][01]$/.test(a)){c[a.charAt(0)]=a.charAt(1);}});}'
            . 'for(k in s){s[k]=c[s[k]]==="1"?"granted":"denied";}'
            . 'gtag("consent","default",s);})();</script>';
    }

    return '<script data-pg-consent-mode>window.dataLayer=window.dataLayer||[];'
        . '(function(){function gtag(){dataLayer.push(arguments);}'
        . 'gtag("consent","default",' . json_encode(pg_consent_mode_states($choices)) . ');})();</script>';
}

/**
 * Where the Consent Mode default goes: straight after the page's <head> tag,
 * ahead of every script of the page, the software's own included, since a
 * Google tag that runs before the default is not bound by it. A <meta> with
 * the character set that opens the head stays first.
 *
 * @param string $content the page
 * @return int|false byte offset, false when the page has no <head> tag
 */
function pg_consent_mode_position($content)
{
    if (!preg_match('/<head\b[^>]*>(?:\s*<meta\b[^>]*\bcharset\s*=[^>]*>)?/i', (string) $content, $match, PREG_OFFSET_CAPTURE)) {
        return false;
    }

    return $match[0][1] + strlen($match[0][0]);
}

/**
 * Whether pg_consent_insert() puts the Consent Mode default into a page: it
 * has a <head> tag before its last </body>. Pure.
 *
 * @param string $content the page
 * @return bool
 */
function pg_consent_mode_default_lands($content)
{
    $content = (string) $content;
    $body = strripos($content, '</body>');

    if ($body === false) {
        return false;
    }

    $head = pg_consent_mode_position($content);

    return ($head !== false) && ($head <= $body);
}

/**
 * Whether this visitor page will get the Consent Mode default: the notice is
 * on, the request is no crawler's or background render's (pg_consent_inject()
 * and its caller in get_page_content.php), and the page has a place for it.
 *
 * @param string $content the page
 * @param bool $drawn_for_visitor false while editing
 * @return bool
 */
function pg_consent_default_reaches($content, $drawn_for_visitor)
{
    if (!$drawn_for_visitor || !pg_consent_enabled() || (defined('IS_BOT') && IS_BOT)) {
        return false;
    }

    if ((function_exists('pg_seo_rendering') && pg_seo_rendering())
        || (defined('UPDATE_SEARCH_INDEX') && UPDATE_SEARCH_INDEX === true)) {
        return false;
    }

    return pg_consent_mode_default_lands($content);
}

/**
 * setcookie() for a cookie of an optional category: set only when the visitor
 * allowed the category. The value the caller also keeps in the session still
 * serves the visit; only remembering it beyond the visit waits for consent.
 *
 * @return bool whether the cookie was sent
 */
function pg_consent_setcookie($category, $name, $value, $expires)
{
    if (!pg_consent_allows($category)) {
        return false;
    }

    return setcookie($name, $value, $expires, '/');
}

/**
 * Turns every <script> tag of a piece of markup into an inert one held for a
 * category: the browser neither runs it nor fetches its src (kept as
 * data-pg-src) until the notice's script starts it. Meant for the software's
 * own tags, which the notice lists itself: data-pg-consent-builtin keeps them
 * out of pg_consent_page_services().
 *
 * @param string $html
 * @param string $category analytics | marketing
 * @return string
 */
function pg_consent_hold_scripts($html, $category)
{
    return preg_replace_callback('/<script\b([^>]*)>/i', function ($match) use ($category) {
        $attributes = preg_replace('/\s(?:type|data-pg-consent|data-pg-consent-builtin)\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $match[1]);
        $attributes = preg_replace('/\ssrc\s*=/i', ' data-pg-src=', $attributes);

        return '<script type="text/plain" data-pg-consent="' . h($category) . '" data-pg-consent-builtin="1"' . $attributes . '>';
    }, (string) $html);
}

/**
 * Holds every script a page marks for a category but wrote to run: a
 * <script data-pg-consent="marketing" src="..."> without type="text/plain"
 * would load before any answer while the notice lists it as waiting for one.
 * Such a tag gets type="text/plain" and its src as data-pg-src, as if its
 * author had held it; its other attributes stay, so pg_consent_page_services()
 * still lists it and pg_consent.js starts it once the category is allowed.
 * A module keeps its type as data-pg-type, which pg_consent.js gives the
 * started script back: run as a classic script, its imports fail.
 * A tag already held, a tag of no known category and a plain script are left
 * as they are. A marked player (<iframe>) waits by the same rules
 * (pg_consent_hold_player()).
 *
 * @param string $content the page
 * @return string
 */
function pg_consent_hold_marked($content)
{
    return pg_consent_walk($content, function ($kind, $tag, $attributes) {
        if ($kind === 'iframe') {
            $mark = pg_consent_player_mark(pg_consent_player_attributes($attributes));

            return (($mark['category'] !== '') && !preg_match('/\sdata-pg-player=/', $tag)) ? pg_consent_hold_player($tag, $mark['category']) : $tag;
        }

        if (!preg_match('/\sdata-pg-consent\s*=\s*(?:"(?:analytics|marketing)"|\'(?:analytics|marketing)\'|(?:analytics|marketing)(?=[\s\/]|$))/i', $attributes)
            || preg_match('/\stype\s*=\s*(?:"\s*text\/plain\s*"|\'\s*text\/plain\s*\'|text\/plain(?=[\s\/]|$))/i', $attributes)) {
            return $tag;
        }

        $kept = preg_match('/\stype\s*=\s*(?:"\s*module\s*"|\'\s*module\s*\'|module(?=[\s\/]|$))/i', $attributes) ? ' data-pg-type="module"' : '';
        $attributes = preg_replace('/\stype\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $attributes);
        $attributes = preg_replace('/\ssrc\s*=/i', ' data-pg-src=', $attributes);

        return '<script type="text/plain"' . $kept . $attributes . '>';
    });
}

/**
 * One <iframe> start tag, read as a browser reads it: an attribute's quoted
 * value is taken whole, as a srcdoc holds ">" and a title may hold text that
 * reads like an attribute. Group 1 is the attributes.
 *
 * @return string
 */
function pg_consent_player_pattern()
{
    return '/<iframe(?=[\s\/>])((?:[\s\/]++|[^\s\/>][^\s\/>=]*+(?:\s*+=\s*+(?:"[^"]*+"|\'[^\']*+\'|[^\s>"\'][^\s>]*+))?+)*+)>/i';
}

/**
 * The attributes of an <iframe> start tag, in the order they are written.
 *
 * @param string $attributes group 1 of pg_consent_player_pattern()
 * @return array rows of 'name' (lowercase), 'value' (entities decoded),
 *               'written' (the attribute as written, with the space or slash
 *               before it), 'lead' (that space or slash) and 'rest' (what
 *               follows the name as written)
 */
function pg_consent_player_attributes($attributes)
{
    $rows = array();

    preg_match_all('/([\s\/]*+)([^\s\/>][^\s\/>=]*+)(\s*+=\s*+("[^"]*+"|\'[^\']*+\'|[^\s>"\'][^\s>]*+))?+/', $attributes, $matches, PREG_SET_ORDER);

    foreach ($matches as $match) {
        $value = isset($match[4]) ? $match[4] : '';

        if (($value !== '') && (($value[0] === '"') || ($value[0] === "'"))) {
            $value = substr($value, 1, -1);
        }

        $rows[] = array(
            'name' => strtolower($match[2]),
            'value' => html_entity_decode($value, ENT_QUOTES, 'UTF-8'),
            'written' => $match[0],
            'lead' => $match[1],
            'rest' => isset($match[3]) ? $match[3] : '',
        );
    }

    return $rows;
}

/**
 * The category an <iframe> is marked for and the name the notice lists it
 * under. An unquoted category written against the closing slash
 * (data-pg-consent=marketing/>) counts without it.
 *
 * @param array $rows pg_consent_player_attributes()
 * @return array 'category' ('' when it has no known one), 'name'
 */
function pg_consent_player_mark(array $rows)
{
    $found = array();

    // Of an attribute written twice the browser reads the first.
    foreach ($rows as $row) {
        if (!isset($found[$row['name']])) {
            $found[$row['name']] = $row['value'];
        }
    }

    $category = isset($found['data-pg-consent']) ? strtolower(rtrim($found['data-pg-consent'], '/')) : '';

    return array(
        'category' => array_key_exists($category, pg_consent_category_letters()) ? $category : '',
        'name' => isset($found['data-pg-consent-name']) ? trim($found['data-pg-consent-name']) : '',
    );
}

/**
 * Holds one player, marked or not, for a category: its src and srcdoc are
 * kept as data-pg-src and data-pg-srcdoc, so the browser has nothing to
 * load, and the empty frame keeps the player's box and its other attributes.
 * pg_consent.js gives them back in place once the category is allowed. A src
 * beside a data-pg-src the author wrote is dropped, as it would load. A
 * player with nothing to load is left as it is. Which players wait is the
 * caller's to decide.
 *
 * @param string $tag an <iframe> start tag, as pg_consent_player_pattern()
 *                    matches it
 * @param string $category analytics | marketing, written on the tag in place
 *                         of any the tag has
 * @return string
 */
function pg_consent_hold_player($tag, $category)
{
    // "<iframe" and ">" around the attributes.
    $attributes = substr($tag, 7, -1);
    $rows = pg_consent_player_attributes($attributes);
    $names = array_column($rows, 'name');

    if (!array_intersect(array('src', 'srcdoc'), $names)) {
        return $tag;
    }

    $mark = 'data-pg-consent="' . $category . '"';
    $output = in_array('data-pg-consent', $names, true) ? '' : ' ' . $mark;

    foreach ($rows as $row) {
        if (($row['name'] === 'src') || ($row['name'] === 'srcdoc')) {
            if (!in_array('data-pg-' . $row['name'], $names, true)) {
                $output .= $row['lead'] . 'data-pg-' . $row['name'] . $row['rest'];
            }
        } elseif ($row['name'] === 'data-pg-consent') {
            // As pg_consent.js reads it, whatever the author's spelling.
            $output .= $row['lead'] . $mark;
        } else {
            $output .= $row['written'];
        }
    }

    // What follows the last attribute: the line break before the ">".
    preg_match('/\s*+$/D', $attributes, $tail);

    return substr($tag, 0, 7) . $output . $tail[0] . '>';
}

/**
 * The scripts and players (<iframe>, pg_consent_player_mark()) a page holds
 * back on its own: a designer writes a third-party script as
 * <script type="text/plain" data-pg-consent="marketing"
 * data-pg-consent-name="Meta Pixel"> and the notice lists it under its
 * category. One without a name is listed as an unnamed service; one inside
 * an HTML comment is not listed.
 *
 * @param string $content the page
 * @return array category => list of names ('' for an unnamed one), each name once
 */
function pg_consent_page_services($content)
{
    $services = array_fill_keys(array_keys(pg_consent_category_letters()), array());

    // Only tags a browser acts on (pg_consent_walk()): one in a comment (a
    // pixel commented out) or in a script's text never starts, so the notice
    // does not ask about it.
    $scripts = array();
    $players = array();

    pg_consent_walk($content, function ($kind, $tag, $attributes) use (&$scripts, &$players) {
        // The category quoted or not (data-pg-consent=marketing is valid
        // HTML, and pg_consent.js reads it either way).
        if ($kind === 'iframe') {
            $players[] = $attributes;
        } elseif (preg_match('/<script\b[^>]*\bdata-pg-consent\s*=\s*(?:("|\')(analytics|marketing)\1|(analytics|marketing)(?=[\s\/>]))[^>]*>/i', $tag, $match)) {
            $scripts[] = $match;
        }

        return $tag;
    });

    foreach ($scripts as $tag) {
        if (preg_match('/\bdata-pg-consent-builtin\s*=/i', $tag[0])) {
            continue;
        }

        $category = strtolower(($tag[2] !== '') ? $tag[2] : $tag[3]);
        $name = '';

        if (preg_match('/\bdata-pg-consent-name\s*=\s*(?:("|\')(.*?)\1|([^\s"\'>]+))/is', $tag[0], $named)) {
            $name = trim(html_entity_decode(isset($named[3]) ? $named[3] : $named[2], ENT_QUOTES, 'UTF-8'));
        }

        if (!in_array($name, $services[$category], true)) {
            $services[$category][] = $name;
        }
    }

    // The marked players (<iframe>), after the scripts. One the software
    // holds by itself has a row of its own in the catalogue.
    foreach ($players as $attributes) {
        $rows = pg_consent_player_attributes($attributes);
        $mark = pg_consent_player_mark($rows);

        if (($mark['category'] !== '') && !in_array('data-pg-player', array_column($rows, 'name'), true) && !in_array($mark['name'], $services[$mark['category']], true)) {
            $services[$mark['category']][] = $mark['name'];
        }
    }

    return $services;
}

/**
 * What the notice lists: the necessary cookies, and for each optional
 * category what this site and this page actually use. An empty optional
 * category is not shown at all.
 *
 * @param string $content the page, for the scripts it holds back itself
 * @return array category => list of array(label, is cookie name, purpose)
 */
function pg_consent_catalogue($content)
{
    $session_name = session_name();

    $catalogue = array(
        'necessary' => array(
            array(($session_name !== '' && $session_name !== false) ? $session_name : 'PHPSESSID', true, lang('Keeps your visit together: the cart, signing in and the steps of a form.')),
            array(pg_sign_in_cookie_name(), true, lang('Keeps you signed in.')),
            array('software[remember_me]', true, lang('Remembers whether you chose to stay signed in.')),
            array('software[device_type]', true, lang('Remembers the desktop or mobile view you picked.')),
            array('pg_consent', true, lang('Remembers your cookie choices.')),
            // Written on every page for a signed-in user (get_page.php,
            // update_view_page_mode.php).
            array('software[view_page_mode]', true, lang('For a signed-in user, remembers whether pages show their editing tools.')),
        ),
        'analytics' => array(),
        'marketing' => array(),
    );

    // The cart the browser keeps for 30 days (pg_cart_saved_cookie_send()),
    // set only when something is put into it.
    if (defined('ECOMMERCE') && (ECOMMERCE == true)) {
        $catalogue['necessary'][] = array(PG_CART_SAVED_COOKIE, true, lang('Keeps your cart for 30 days, so it is still there when you come back.'));
    }

    // The language redirect remembers the language a visitor moved to
    // (pg_lang_redirect_remember()); it writes the cookie only when it is on.
    if (function_exists('pg_lang_redirect_enabled') && pg_lang_redirect_enabled()) {
        $catalogue['necessary'][] = array(PG_LANGUAGE_COOKIE, true, lang('Remembers the language you chose for the site.'));
    }

    // The page cache marks a session with a cart, a sign-in or a message
    // (pg_page_cache_marker_hook()); it writes the cookie only when it is on.
    if (function_exists('pg_page_cache_ttl') && (pg_page_cache_ttl() > 0)) {
        $catalogue['necessary'][] = array(PG_PAGE_CACHE_MARKER, true, lang('Tells a cache in front of the site to pass your requests through while your visit holds a cart, a sign-in or a message.'));
    }

    // A visitor who is not signed in keeps their favourites under this
    // cookie, set only when they save a product (pg_wishlist_owner()).
    if (function_exists('pg_wishlist_ready') && pg_wishlist_ready()) {
        $catalogue['necessary'][] = array(PG_WISHLIST_COOKIE, true, lang('Remembers the products you saved to your favourites before signing in.'));
    }

    // A site page that reads or writes a Data table binds its token to the
    // browser of a visitor not signed in (pg_data_rows_cookie()), set only
    // when such a page starts.
    if (function_exists('pg_data_site_ready') && pg_data_site_ready()) {
        $catalogue['necessary'][] = array(PG_DATA_ROWS_COOKIE, true, lang('Ties the requests of a page that shows or saves table rows to your browser.'));
    }

    // "Was this helpful?" remembers the records a visitor answered, set
    // only when they answer one (pg_kb_vote_remember()).
    if (function_exists('pg_kb_votes_ready') && pg_kb_votes_ready()) {
        $catalogue['necessary'][] = array(PG_KB_VOTE_COOKIE, true, lang('Remembers the articles you rated as helpful or not, so each answer counts once.'));
    }

    // A page experiment keeps the variant a visitor was shown
    // (pg_experiment_bucket_write()); written only while one runs.
    $catalogue['necessary'][] = array('pg_exp', true, lang('Keeps showing you the same version of a page while the site compares two versions of it.'));

    $tracking = defined('VISITOR_TRACKING') && VISITOR_TRACKING;

    if ($tracking) {
        $catalogue['analytics'][] = array('software[number_of_visits]', true, lang('Counts your visits, to tell new visitors from returning ones.'));
        $catalogue['analytics'][] = array('software[tracking_code]', true, lang('Remembers the tracking code of the link you arrived with.'));
        $catalogue['analytics'][] = array('lsid', true, lang('Remembers the campaign (UTM) that brought you to the site.'));
    }

    // Tells a returning visitor from a new one (pg_audience_returning_touch());
    // written only while published content is shown by that.
    if (function_exists('pg_audience_returning_in_use') && pg_audience_returning_in_use()) {
        $catalogue['analytics'][] = array(PG_AUDIENCE_RETURNING_COOKIE, true, lang('Remembers that you have visited the site before, so a page can show returning visitors something of their own.'));
    }

    // Only while the page prints the tag: a stored ID pg_ga_tag_id() refuses
    // (a Tag Manager GTM- ID) prints none, and no _ga cookie is set.
    if (pg_ga_tag_prints(defined('GOOGLE_ANALYTICS') && GOOGLE_ANALYTICS, defined('GOOGLE_ANALYTICS_WEB_PROPERTY_ID') ? GOOGLE_ANALYTICS_WEB_PROPERTY_ID : '')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/google_analytics.php');

        $catalogue['analytics'][] = array('_ga, _ga_*', true, pg_consent_ga_purpose(pg_ga_cookieless_active()));
    }

    if ($tracking && defined('AFFILIATE_PROGRAM') && AFFILIATE_PROGRAM) {
        $catalogue['marketing'][] = array('software[affiliate_code]', true, lang('Remembers the partner who referred you, so the partner can be credited.'));
    }

    // The visitor journey's browser key (includes/fn/lead_journey_store.php),
    // written only with the marketing yes, while visitor tracking is on and
    // its tables are there; 13 months.
    if ($tracking && function_exists('pg_lead_ready') && pg_lead_ready()) {
        $catalogue['marketing'][] = array(PG_LEAD_COOKIE, true, lang('Remembers this browser for 13 months, so the visits you make are kept with your contact record once you send a form, subscribe or sign in.'));
    }

    // Auto dialogs (pop-ups) remember which one a visitor saw and closed in
    // one cookie, written by frontend.src.js only with marketing allowed or
    // the notice off; the old per-row cookies are still read for the time a
    // dialog was last shown.
    if (defined('AUTO_DIALOGS') && AUTO_DIALOGS) {
        $catalogue['marketing'][] = pg_consent_popup_row();
    }

    // The CAPTCHA provider of the Security settings guards the site's forms
    // and a form cannot be sent without it, so it is not held for consent.
    $captcha_provider = (defined('CAPTCHA') && CAPTCHA && function_exists('pg_captcha_provider')) ? pg_captcha_provider() : '';

    if ($captcha_provider !== '') {
        $catalogue['necessary'][] = array(pg_captcha_provider_definition($captcha_provider)['label'], false, lang('Checks that a form is sent by a person; loaded only on pages with a form.'));
    }

    // The map of the "Map of places" block (includes/fn/place_tiles.php):
    // the tile host receives the visitor's address and the page, so the map
    // is a marketing service, and pg_map.js loads no tile before it is
    // allowed. Listed only on a page with the block while "Maps" is on.
    if (stripos((string) $content, 'data-pg-map') !== false) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/place_list.php');
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/place_tiles.php');

        $map_name = pg_place_tiles_consent_name(pg_place_list_on_page($content), pg_place_tiles_switch_on(), pg_place_tiles_settings()['url']);

        if ($map_name !== '') {
            $catalogue['marketing'][] = array($map_name, false, lang('Shows the map; the map service receives your address on the internet and the page you are on.'));
        }
    }

    // The players of a known service on the page, while they wait
    // (includes/fn/consent_players.php).
    if (pg_consent_players_on()) {
        foreach (pg_consent_page_players($content) as $service) {
            $row = pg_consent_player_services()[$service];
            $catalogue[$row['category']][] = array($row['name'], false, ($service === 'vimeo')
                ? lang('Plays the videos of this page. Vimeo then receives your address on the internet and sets cookies that measure views.')
                : lang('Plays the videos of this page. YouTube then receives your address on the internet and sets cookies, also for advertising.'));
        }
    }

    foreach (pg_consent_page_services($content) as $category => $names) {
        foreach ($names as $name) {
            $catalogue[$category][] = array(($name !== '') ? $name : lang('Other services'), false, lang('A service added by this site. It starts only if you allow it.'));
        }
    }

    return $catalogue;
}

/**
 * The purpose on the notice's Google Analytics row. While the site measures
 * refusing visitors without cookies (pg_ga_cookieless_active()) the visitor
 * is told what still reaches Google.
 *
 * @param bool $cookieless
 * @return string
 */
function pg_consent_ga_purpose($cookieless)
{
    $purpose = lang('Google Analytics: tells visits apart to measure how the site is used.');

    if ($cookieless) {
        $purpose .= ' ' . lang('If you refuse, Google Analytics still gets a measurement without cookies: your IP address and browser details reach Google, no cookie is set.');
    }

    return $purpose;
}

/**
 * The notice's row for the pop-ups' cookie (PG_POPUP_COOKIE, a year) and
 * the per-row cookies auto dialogs wrote before it (software[auto_dialog_<id>],
 * still read for the time a dialog was last shown).
 *
 * @return array array(label, is cookie name, purpose)
 */
function pg_consent_popup_row()
{
    return array(PG_POPUP_COOKIE . ', software[auto_dialog_*]', true, lang('Remembers which pop-ups you have seen or closed, so they do not open again too soon.'));
}

/**
 * The cookies the notice's script deletes when a category is turned off
 * again. A trailing * matches by prefix (Google Analytics names one cookie
 * per property).
 *
 * @return array category => list of cookie names
 */
function pg_consent_revoke_names()
{
    return array(
        'analytics' => array('software[number_of_visits]', 'software[tracking_code]', 'lsid', 'pg_ret', '_ga', '_ga_*', '_gid', '_gat*'),
        // The pop-ups' cookie and the per-row ones before it; 'software[auto_dialog_*'
        // matches software[auto_dialog_<id>] by prefix.
        // The visitor journey's key: the server also deletes its browser row
        // on the same answer (pg_lead_consent_changed()).
        // An older front end wrote the per-row name encoded
        // (software%5Bauto_dialog_<id>%5D); popup_memory() still reads it.
        'marketing' => array('software[affiliate_code]', PG_POPUP_COOKIE, 'software[auto_dialog_*', 'software%5Bauto_dialog_*', 'pg_lead'),
    );
}

/**
 * The cookie icon (inline, so a page needs no icon font for it).
 */
function pg_consent_icon()
{
    return '<svg class="pg-cc-cookie" viewBox="0 0 24 24" width="22" height="22" aria-hidden="true" focusable="false">'
        . '<path d="M20.96 11.2A9 9 0 1 1 12.8 3.04a3 3 0 0 0 4.08 4.08a3 3 0 0 0 4.08 4.08z" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"/>'
        . '<circle cx="8.2" cy="9.2" r="1.15" fill="currentColor"/>'
        . '<circle cx="12.6" cy="12.8" r="1.05" fill="currentColor"/>'
        . '<circle cx="8.6" cy="15.6" r="1.15" fill="currentColor"/>'
        . '<circle cx="15.9" cy="16.4" r="1.05" fill="currentColor"/>'
        . '<circle cx="17.3" cy="12.9" r=".8" fill="currentColor"/>'
        . '</svg>';
}

/**
 * The notice: its stylesheet, its markup and its script. Built with lang(),
 * so on a page under a language directory (/en/, /ko/) it is drawn in that
 * language like the rest of the software's wording.
 *
 * @param string $content the page, for the scripts it holds back itself
 * @return string
 */
function pg_consent_markup($content)
{
    $catalogue = pg_consent_catalogue($content);
    $revoke = pg_consent_revoke_names();

    $labels = array(
        'necessary' => array(lang('Necessary'), lang('Needed for the site to work, so they cannot be turned off.')),
        'analytics' => array(lang('Statistics'), lang('Show us how visitors use the site, so we can improve it.')),
        'marketing' => array(lang('Marketing'), lang('Credit the partner or campaign that brought you here and measure advertising.')),
    );

    $optional = array();
    $output_categories = '';

    foreach ($labels as $category => $label) {
        if (empty($catalogue[$category])) {
            continue;
        }

        $locked = ($category === 'necessary');

        if (!$locked) {
            $optional[] = $category;
        }

        $output_items = '';

        foreach ($catalogue[$category] as $item) {
            $output_items .= '<li>' . ($item[1] ? '<code>' . h($item[0]) . '</code>' : '<strong>' . h($item[0]) . '</strong>')
                . '<span>' . h($item[2]) . '</span></li>';
        }

        $id = 'pg-cc-' . $category;

        // Optional categories start switched off: consent is what the visitor
        // turns on, never a box ticked for them. pg_consent.js switches on
        // what the stored answer allows when the notice opens.
        $output_switch = $locked
            ? '<span class="pg-cc-always">' . h(lang('Always on')) . '</span>'
            : '<input type="checkbox" class="pg-cc-switch" role="switch" id="' . $id . '" data-pg-cc-category="' . $category . '"'
                . ' data-pg-cc-revoke="' . h(implode(' ', isset($revoke[$category]) ? $revoke[$category] : array())) . '" aria-describedby="' . $id . '-text">';

        $output_categories .=
            '<div class="pg-cc-cat">
                <div class="pg-cc-cat-row">
                    <label class="pg-cc-cat-name"' . ($locked ? '' : ' for="' . $id . '"') . '>' . h($label[0]) . '</label>
                    ' . $output_switch . '
                </div>
                <p class="pg-cc-cat-text" id="' . $id . '-text">' . h($label[1]) . '</p>
                <details class="pg-cc-list">
                    <summary>' . h(lang('Show cookies')) . '</summary>
                    <ul>' . $output_items . '</ul>
                </details>
            </div>';
    }

    $output_policy = '';
    $policy_url = defined('COOKIE_CONSENT_POLICY_URL') ? escape_url(pg_site_path_in_folder(trim((string) COOKIE_CONSENT_POLICY_URL), defined('PATH') ? PATH : '/')) : false;

    if ($policy_url !== false) {
        $output_policy = ' <a class="pg-cc-link" href="' . h($policy_url) . '">' . h(lang('Cookie policy')) . '</a>';
    }

    $output_settings_button = '<button type="button" class="pg-cc-btn" data-pg-cc="settings">' . h(lang('Settings')) . '</button>';

    if ($optional) {
        $intro = lang('This site uses the cookies it needs to work. Other cookies are used only if you allow them; you can choose them in Settings.');

        // Refusing must be as easy as accepting: both answers sit side by
        // side in the first view, drawn the same and as wide as each other
        // (.pg-cc-choices), neither of them marked as the one to press.
        $output_intro_actions =
            '<div class="pg-cc-actions pg-cc-choices">
                ' . $output_settings_button . '
                <button type="button" class="pg-cc-btn" data-pg-cc="reject">' . h(lang('Reject all')) . '</button>
                <button type="button" class="pg-cc-btn" data-pg-cc="accept">' . h(lang('Accept all')) . '</button>
            </div>';

        $output_prefs_actions =
            '<button type="button" class="pg-cc-btn" data-pg-cc="reject">' . h(lang('Only necessary')) . '</button>
            <button type="button" class="pg-cc-btn pg-cc-primary" data-pg-cc="save">' . h(lang('Save choices')) . '</button>';
    } else {
        $intro = lang('This site only uses the cookies it needs to work.');

        $output_intro_actions =
            '<div class="pg-cc-actions">
                ' . $output_settings_button . '
                <button type="button" class="pg-cc-btn pg-cc-primary" data-pg-cc="accept">' . h(lang('OK')) . '</button>
            </div>';

        $output_prefs_actions =
            '<button type="button" class="pg-cc-btn pg-cc-primary" data-pg-cc="save">' . h(lang('OK')) . '</button>';
    }

    // Closing refuses only while the page's question is unanswered;
    // pg_consent.js switches to the answered label once it is answered.
    $close_label = $optional ? lang('Close and keep only the necessary cookies') : lang('Close');
    $path = defined('PATH') ? PATH : '/';

    // Always defined on a request; guarded so the notice can be drawn where
    // init.php has not run (tests/consent_test.php).
    $assets = (defined('OUTPUT_PATH') ? OUTPUT_PATH : '/') . (defined('OUTPUT_SOFTWARE_DIRECTORY') ? OUTPUT_SOFTWARE_DIRECTORY : '') . '/assets';

    // Where the script records an answer in consent_log (consent_answer.php);
    // with nothing optional to ask there is no answer to record.
    $output_log = $optional
        ? ' data-log="' . h((defined('OUTPUT_PATH') ? OUTPUT_PATH : '/') . (defined('OUTPUT_SOFTWARE_DIRECTORY') ? OUTPUT_SOFTWARE_DIRECTORY : '') . '/consent_answer.php') . '"'
        : '';

    // pg_consent.js tells the page's Google tags "denied" while staff act as
    // the customer; the browser's stored answer stays as it is.
    $output_staff = pg_consent_staff_session($_SESSION['software'] ?? null) ? ' data-staff="1"' : '';

    return '
<link rel="stylesheet" href="' . $assets . '/css/pg_consent.css?v=' . @filemtime(PG_FUNCTIONS_DIR . '/assets/css/pg_consent.css') . '">
<div id="pg-cc" class="pg-cc" data-path="' . h($path) . '" data-categories="' . h(implode(',', $optional)) . '"' . $output_log . $output_staff . '>
    <button type="button" class="pg-cc-fab" hidden aria-label="' . h(lang('Cookie settings')) . '" title="' . h(lang('Cookie settings')) . '" aria-controls="pg-cc-card" aria-expanded="false">' . pg_consent_icon() . '</button>
    <div class="pg-cc-card" id="pg-cc-card" role="dialog" aria-modal="false" aria-labelledby="pg-cc-title" hidden>
        <div class="pg-cc-head">
            <span class="pg-cc-badge">' . pg_consent_icon() . '</span>
            <strong class="pg-cc-title" id="pg-cc-title">' . h(lang('Cookies')) . '</strong>
            <button type="button" class="pg-cc-x" data-pg-cc="close" aria-label="' . h($close_label) . '" title="' . h($close_label) . '" data-pg-cc-label-ask="' . h($close_label) . '" data-pg-cc-label-answered="' . h(lang('Close')) . '"><svg viewBox="0 0 16 16" width="14" height="14" aria-hidden="true" focusable="false"><path d="M3.5 3.5l9 9m0-9l-9 9" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg></button>
        </div>
        <div class="pg-cc-view" data-pg-cc-view="intro">
            <p class="pg-cc-text">' . h($intro) . $output_policy . '</p>
            ' . $output_intro_actions . '
        </div>
        <div class="pg-cc-view" data-pg-cc-view="prefs" hidden>
            <div class="pg-cc-cats">' . $output_categories . '</div>
            <div class="pg-cc-actions">' . $output_prefs_actions . '</div>
        </div>
    </div>
</div>
<script src="' . $assets . '/js/pg_consent.js?v=' . @filemtime(PG_FUNCTIONS_DIR . '/assets/js/pg_consent.js') . '" defer></script>
';
}

/**
 * Every lang() key the notice can print, in the order it appears in this
 * file. In a language with no language file these, and only these, of the
 * software's wording are translated through the site's translations: the
 * "Cookie window" group of the Translations screen (pg_tr_ui_text()). The
 * rest of the software's wording comes from the language files alone.
 * tests/consent_test.php keeps the list in step with the lang() calls above
 * and in consent_players.php.
 *
 * @return array
 */
function pg_consent_ui_keys()
{
    return array(
        'Keeps your visit together: the cart, signing in and the steps of a form.',
        'Remembers which pop-ups you have seen or closed, so they do not open again too soon.',
        'Keeps you signed in.',
        'Keeps your cart for 30 days, so it is still there when you come back.',
        'Keeps showing you the same version of a page while the site compares two versions of it.',
        'Remembers that you have visited the site before, so a page can show returning visitors something of their own.',
        'Remembers whether you chose to stay signed in.',
        'Remembers the desktop or mobile view you picked.',
        'Remembers your cookie choices.',
        'For a signed-in user, remembers whether pages show their editing tools.',
        'Remembers the language you chose for the site.',
        'Tells a cache in front of the site to pass your requests through while your visit holds a cart, a sign-in or a message.',
        'Remembers the products you saved to your favourites before signing in.',
        'Remembers the articles you rated as helpful or not, so each answer counts once.',
        'Ties the requests of a page that shows or saves table rows to your browser.',
        'Counts your visits, to tell new visitors from returning ones.',
        'Remembers the tracking code of the link you arrived with.',
        'Remembers the campaign (UTM) that brought you to the site.',
        'Google Analytics: tells visits apart to measure how the site is used.',
        'If you refuse, Google Analytics still gets a measurement without cookies: your IP address and browser details reach Google, no cookie is set.',
        'Remembers the partner who referred you, so the partner can be credited.',
        'Remembers this browser for 13 months, so the visits you make are kept with your contact record once you send a form, subscribe or sign in.',
        'Checks that a form is sent by a person; loaded only on pages with a form.',
        'Shows the map; the map service receives your address on the internet and the page you are on.',
        'Plays the videos of this page. Vimeo then receives your address on the internet and sets cookies that measure views.',
        'Plays the videos of this page. YouTube then receives your address on the internet and sets cookies, also for advertising.',
        'This video is loaded from Vimeo.',
        'This video is loaded from YouTube.',
        'Play the video',
        'Watch on Vimeo',
        'Watch on YouTube',
        'Other services',
        'A service added by this site. It starts only if you allow it.',
        'Necessary',
        'Needed for the site to work, so they cannot be turned off.',
        'Statistics',
        'Show us how visitors use the site, so we can improve it.',
        'Marketing',
        'Credit the partner or campaign that brought you here and measure advertising.',
        'Always on',
        'Show cookies',
        'Cookie policy',
        'Settings',
        'This site uses the cookies it needs to work. Other cookies are used only if you allow them; you can choose them in Settings.',
        'Reject all',
        'Accept all',
        'Only necessary',
        'Save choices',
        'This site only uses the cookies it needs to work.',
        'OK',
        'Close and keep only the necessary cookies',
        'Close',
        'Cookie settings',
        'Cookies',
    );
}

/**
 * Runs a builder whose page goes into an e-mail: pg_consent_inject() adds
 * nothing meanwhile. In a mail the notice lies over the message, its buttons
 * do nothing, and its cookie list fills the plain-text part.
 *
 * @param callable|null $build null only asks whether a builder runs now
 * @return mixed what the builder returns; bool for null
 */
function pg_consent_without_notice($build = null)
{
    static $held = 0;

    if ($build === null) {
        return $held > 0;
    }

    $held++;

    try {
        return $build();
    } finally {
        $held--;
    }
}

/**
 * The notice's place and the Consent Mode default added to a visitor page
 * (pg_consent_place()); pg_consent_finish() draws the notice there. Nothing
 * for a crawler, nor for a page built for an e-mail
 * (pg_consent_without_notice()).
 *
 * @param string $content
 * @return string
 */
function pg_consent_inject($content)
{
    if (pg_consent_without_notice()) {
        return $content;
    }

    $staff = pg_consent_staff_session($_SESSION['software'] ?? null);

    // No notice to place; the mark alone has pg_consent_finish() stop the
    // marked scripts.
    if (!pg_consent_enabled()) {
        return $staff ? $content . pg_consent_marker() : $content;
    }

    if (defined('IS_BOT') && IS_BOT) {
        // A page without the notice must never be shared with people.
        if (function_exists('pg_page_cache_personal')) {
            pg_page_cache_personal('crawler');
        }

        return $content;
    }

    // The answer in a staff member's browser is not the customer's: Google
    // tags of the page start as denied.
    return pg_consent_place($content, $staff ? array() : pg_consent_drawn_choices(), !$staff && pg_consent_drawn_for_all());
}

/**
 * The mark that keeps the notice's place in a page still being built. Random
 * on each request, so no text of a page or a visitor can stand for it.
 *
 * @return string
 */
function pg_consent_marker()
{
    static $marker = null;

    if ($marker === null) {
        $marker = '<!--pg-consent-' . bin2hex(random_bytes(16)) . '-->';
    }

    return $marker;
}

/**
 * The notice put in its place, and what waits for an answer held, on the
 * finished page: page regions, common regions, ads and System regions are
 * filled in after pg_consent_inject(), so what stands in them is seen only
 * here. A page without the marker (no notice) comes out as it is. While staff
 * act as the customer the scripts marked for a category are listed as ever
 * and never start.
 *
 * @param string     $content
 * @param array|null $choices the stored answers; null for those the page is
 *                            drawn by (pg_consent_drawn_choices())
 * @return string
 */
function pg_consent_finish($content, $choices = null)
{
    $content = (string) $content;

    if (strpos($content, pg_consent_marker()) === false) {
        return $content;
    }

    $staff = pg_consent_staff_session($_SESSION['software'] ?? null);
    $notice = '';

    // With the notice off only a staff session has the mark.
    if (!$staff || pg_consent_enabled()) {
        // A tag marked for a category but written to run waits like the others.
        $content = pg_consent_hold_marked($content);

        if (pg_consent_players_on()) {
            $content = pg_consent_hold_players($content, ($choices === null) ? pg_consent_drawn_choices() : $choices);
        }

        $notice = pg_consent_markup($content);
    }

    if ($staff) {
        $content = pg_consent_stop_marked($content);
    }

    return str_replace(pg_consent_marker(), $notice, $content);
}

/**
 * Makes every script marked for a category inert for good: without its mark
 * and its address pg_consent.js does not start it, whatever the stored
 * answer. A script nobody marked and a marked player stay as written.
 *
 * @param string $content the page
 * @return string
 */
function pg_consent_stop_marked($content)
{
    return pg_consent_walk($content, function ($kind, $tag, $attributes) {
        return (($kind === 'script') && preg_match('/\sdata-pg-consent\s*=/i', $attributes)) ? '<script type="text/plain">' : $tag;
    });
}

/**
 * The notice's place just before the page's last </body>, and the Consent
 * Mode default for the visitor's answers at the top of its <head>
 * (pg_consent_mode_position()). Nothing for a document that is not a whole
 * HTML page (no </body>); a page without a <head> tag gets the notice only,
 * whose script still sends each answer as an update.
 *
 * @param string $content the page
 * @param array $choices category => bool, the stored answers (pg_consent_choices())
 * @param bool  $from_cookie the browser reads the answer (pg_consent_mode_script())
 * @return string
 */
function pg_consent_place($content, $choices, $from_cookie = false)
{
    $content = (string) $content;
    $body = strripos($content, '</body>');

    if ($body === false) {
        return $content;
    }

    $head = pg_consent_mode_position($content);

    // The notice first: it goes further in, so the head offset still holds.
    $content = substr_replace($content, pg_consent_marker(), $body, 0);

    if (($head !== false) && ($head <= $body)) {
        $content = substr_replace($content, pg_consent_mode_script($choices, $from_cookie), $head, 0);
    }

    return $content;
}

/**
 * pg_consent_place() and pg_consent_finish() at once, for a page that is
 * already whole.
 *
 * @param string $content
 * @param array  $choices
 * @return string
 */
function pg_consent_insert($content, $choices)
{
    return pg_consent_finish(pg_consent_place($content, $choices), $choices);
}
