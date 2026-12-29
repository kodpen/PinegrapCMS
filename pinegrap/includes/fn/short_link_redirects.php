<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Short links that send visitors on (2026.11.0, 11.0.12): how a link answers,
 * names that are old addresses, and names with a * in them.
 *
 * short_links.redirect_code is the answer: 0 is the answer a link always
 * gave (a page, product group, product or file shown at the short address,
 * an address off the site sent on by how the link opens), 301 and 302 send
 * the visitor to the destination's own address with that status, which is
 * what the old address of a moved page should do. router.php answers an exact
 * name itself (router_short_link_answer(), with pg_short_link_location()
 * from here); the visitor's query string travels on, so campaign parameters
 * survive the move.
 *
 * A name with a * is a pattern (short_links.is_pattern): "blog/*" stands for
 * every address under blog/. router.php never takes one as an exact name.
 * It is tried only once get_page.php knows that no page answers: output_error()
 * and error() with a 404 and pg_sw_item_missing() ask
 * pg_short_link_not_found(), so a pattern can never hide a live page. The
 * most specific pattern wins (most characters outside the stars, then the
 * oldest); a target address reuses what each * matched as $1, $2.
 *
 * Names follow pg_short_link_name_problem(): letters of any language,
 * numbers and a few path characters, as an old address typed or pasted
 * (pg_short_link_name_from_address() keeps only the path of a full address).
 * A link that sends visitors on is checked before it is saved
 * (pg_short_link_redirect_problem()): not to itself, not round a loop through
 * other links, not down a chain of more than PG_SHORT_LINK_MAX_HOPS links.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/short_link_answer.php');

/**
 * Links followed through other links when one is checked for a loop; a longer
 * chain is refused too, since every hop is a round trip for the visitor.
 */
define('PG_SHORT_LINK_MAX_HOPS', 10);

/**
 * Pattern links read on one request: they are tried one by one in PHP.
 */
define('PG_SHORT_LINK_PATTERN_LIMIT', 5000);

/**
 * The query parameter that asks the router for a pattern link by its id, for
 * an address the pattern stands for (pg_short_link_pattern_address()).
 */
define('PG_SHORT_LINK_PATTERN_PARAMETER', 'pg_link');

/**
 * True when short links carry an answer and a pattern flag (2026.11.0,
 * 11.0.12).
 *
 * @return bool
 */
function pg_short_link_redirects_ready()
{
    return pg_schema_has('short_links', 'is_pattern');
}

/**
 * The longest name and destination address the columns take: 191 and 2048
 * since 11.0.12, 100 and 255 before it (a longer value would be cut short in
 * silence).
 *
 * @return int
 */
function pg_short_link_name_max()
{
    return pg_short_link_redirects_ready() ? 191 : 100;
}

function pg_short_link_url_max()
{
    return pg_short_link_redirects_ready() ? 2048 : 255;
}

/**
 * The answers a link can give.
 *
 * @return int[]
 */
function pg_short_link_answer_codes()
{
    return array(0, 301, 302);
}

/**
 * The answers as the forms offer them, label => value.
 *
 * @return array
 */
function pg_short_link_answer_options()
{
    return array(
        lang('Open as a short link') => '0',
        lang('Redirect for good to the destination\'s own address (301)') => '301',
        lang('Redirect for now to the destination\'s own address (302)') => '302',
    );
}

/**
 * A stored answer as the list shows it ('' for the answer links always gave).
 *
 * @param mixed $code
 * @return string
 */
function pg_short_link_answer_label($code)
{
    switch ((int) $code) {
        case 301:
            return lang('Redirect 301');
        case 302:
            return lang('Redirect 302');
    }

    return '';
}

/**
 * The status a link sends its visitors on with, or 0 when it shows its
 * destination. A link that closes (timed, one-time) answers 302 even when it
 * was saved with 301: a browser keeps a 301 for good and would go on to the
 * destination without asking once the link has closed.
 *
 * @param array $link A short_links row
 * @return int
 */
function pg_short_link_status($link)
{
    $code = isset($link['redirect_code']) ? (int) $link['redirect_code'] : 0;

    if (($code !== 301) && ($code !== 302)) {
        return 0;
    }

    return pg_short_link_closes($link) ? 302 : $code;
}

/**
 * Whether a link closes: a one-time link, or one with an end time. What it
 * answers is then kept by no browser, proxy or CDN.
 *
 * @param array $link A short_links row
 * @return bool
 */
function pg_short_link_closes($link)
{
    return ((isset($link['link_mode']) ? (string) $link['link_mode'] : 'permanent') !== 'permanent')
        || ((isset($link['expires_at']) ? (int) $link['expires_at'] : 0) > 0);
}

/**
 * Who opens a one-time link: 'person' (the visit that spends it), 'preview'
 * (a crawler, a messenger drawing a preview, a HEAD or other non-GET request)
 * or 'prefetch' (a browser fetching it ahead of a click that may never come:
 * speculation rules, link rel=prefetch, an address bar guess).
 *
 * @param string $method    The request method
 * @param array  $server    $_SERVER
 * @param string $bot_class waf_classify_bot()'s class of the user agent
 * @return string
 */
function pg_short_link_visit_kind($method, $server, $bot_class)
{
    $purpose = strtolower(implode(' ', array(
        (string) ($server['HTTP_SEC_PURPOSE'] ?? ''),
        (string) ($server['HTTP_PURPOSE'] ?? ''),
        (string) ($server['HTTP_X_PURPOSE'] ?? ''),
        (string) ($server['HTTP_X_MOZ'] ?? ''))));

    if ((strpos($purpose, 'prefetch') !== false) || (strpos($purpose, 'preview') !== false)) {
        return 'prefetch';
    }

    if ((strtoupper((string) $method) !== 'GET') || ((string) $bot_class !== 'human')) {
        return 'preview';
    }

    return 'person';
}

/**
 * The answer a link is saved with: a pattern always sends visitors on, since
 * there is no one address to show the destination at, so it gets 301 when it
 * was given none.
 *
 * @param mixed  $code
 * @param string $name
 * @return int
 */
function pg_short_link_answer_for($code, $name)
{
    $code = (is_scalar($code) && in_array((int) $code, pg_short_link_answer_codes(), true)) ? (int) $code : 0;

    if (($code === 0) && pg_short_link_is_pattern($name)) {
        return 301;
    }

    return $code;
}

/**
 * The answer a window posted, or null when it sent none, so the stored answer
 * stays: a window drawn before the upgrade has no such field, and a list
 * posted in its place is no answer. A value that is not one of the answers is
 * saved as 0 by pg_short_link_answer_for(), as on the classic screens.
 *
 * @param mixed $value
 * @return int|null
 */
function pg_short_link_answer_posted($value)
{
    if (!is_scalar($value) || (trim((string) $value) === '')) {
        return null;
    }

    return (int) $value;
}

/**
 * A name as an operator types or pastes it, written the way short links are
 * stored: a full address (https://old.example.com/a/b?x=1) gives its path, a
 * query string and a fragment go, the path is decoded (left as it was when
 * decoding does not give UTF-8), the site's base path comes off the front,
 * spaces become _, runs of / and of * become one, and no / is kept at either
 * end. Only http:// and https:// make a full address. A language prefix the
 * site serves (/en/old) goes too: router.php cuts it before it looks a name
 * up, so a name that kept it could never be reached
 * (pg_short_link_without_language(), as pg_short_link_url_name() reads a
 * destination).
 *
 * @param mixed      $address
 * @param string     $base_path The site's base path (PATH)
 * @param array|null $prefixes  prefix => language code; null reads the site's
 * @return string
 */
function pg_short_link_name_from_address($address, $base_path = null, $prefixes = null)
{
    if (!is_scalar($address)) {
        return '';
    }

    $address = trim((string) $address);
    $name = $address;

    if ($name === '') {
        return '';
    }

    if (preg_match('#^https?://#i', $name) === 1) {
        $parsed = @parse_url($name);
        $name = (is_array($parsed) && isset($parsed['path'])) ? (string) $parsed['path'] : '';
    } else {
        $name = substr($name, 0, strcspn($name, '?#'));
    }

    $decoded = rawurldecode($name);

    if (mb_check_encoding($decoded, 'UTF-8')) {
        $name = $decoded;
    }

    $name = pg_short_link_path_name($name);
    $name = (string) preg_replace('#\*{2,}#', '*', $name);

    if ($base_path === null) {
        $base_path = defined('PATH') ? PATH : '/';
    }

    $base = trim((string) $base_path, '/');

    if (($base !== '') && (stripos($name . '/', $base . '/') === 0) && (substr($address, 0, 1) === '/' || preg_match('#^https?://#i', (string) $address) === 1)) {
        $name = trim((string) substr($name, strlen($base)), '/');
    }

    return pg_short_link_without_language($name, $prefixes);
}

/**
 * A decoded path in the form names are stored in: spaces become _, runs of /
 * become one, and no / is kept at either end. A name is saved this way
 * (pg_short_link_name_from_address()), so the old address a visitor brings
 * (/blog/post/, /Old%20Page, //post) is looked up in this form too when it is
 * no name as it came: router.php for an exact name, pg_short_link_match_in()
 * for the checks and the patterns.
 *
 * @param string $path
 * @return string
 */
function pg_short_link_path_name($path)
{
    $path = str_replace(' ', '_', (string) $path);

    return trim((string) preg_replace('#/{2,}#', '/', $path), '/');
}

/**
 * Which part of the name rule a stored-form name breaks, as a code, or ''
 * when it can be used: empty, length (more than $max characters), characters
 * (one outside letters, numbers and . _ - / [ ] ~ ( ) + , ! = @ *), wildcards
 * (more than 9 stars), stars_only (nothing beside the stars and slashes),
 * dot_part (a . or .. part between slashes, which a browser resolves before
 * it asks, so the name could never be opened). No text and no query: the 404
 * log asks it on the visitor's request (pg_not_found_log_name()).
 *
 * @param string $name
 * @param int    $max
 * @return string
 */
function pg_short_link_name_fault($name, $max)
{
    $name = (string) $name;

    if ($name === '') {
        return 'empty';
    }

    if (mb_strlen($name, 'UTF-8') > (int) $max) {
        return 'length';
    }

    if (preg_match('/^[\p{L}\p{M}\p{N}._\-\/\[\]~()+,!=@*]+$/u', $name) !== 1) {
        return 'characters';
    }

    if (substr_count($name, '*') > 9) {
        return 'wildcards';
    }

    if (trim($name, '*/') === '') {
        return 'stars_only';
    }

    if (preg_match('#(^|/)\.{1,2}(/|$)#', $name) === 1) {
        return 'dot_part';
    }

    return '';
}

/**
 * What is wrong with a stored-form name, or '' when it can be used
 * (pg_short_link_name_fault(), said in words).
 *
 * @param string $name pg_short_link_name_from_address()
 * @return string
 */
function pg_short_link_name_problem($name)
{
    $max = pg_short_link_name_max();

    switch (pg_short_link_name_fault($name, $max)) {
        case 'empty':
            return lang('Name is required.');

        case 'length':
            return lang(array('string' => 'The name can be at most {var:1} characters long.', 'vars' => array($max)));

        case 'characters':
            return pg_short_link_name_rule_text();

        case 'wildcards':
            return lang('A name can have at most 9 wildcards (*).');

        case 'stars_only':
            return lang('A name needs at least one letter or number beside its wildcards.');

        case 'dot_part':
            return lang('A part of the name between slashes cannot be . or .. alone.');
    }

    return '';
}

/**
 * A posted name in the stored form, with what is wrong with it ('' when it
 * can be used). The classic screens and the external API ask the same two
 * functions; the file manager asks this, so its errors say what the classic
 * screens say. A list posted in its place is no name.
 *
 * @param mixed $name
 * @return array array('name' => string, 'problem' => string)
 */
function pg_short_link_name_read($name)
{
    $name = is_scalar($name) ? pg_short_link_name_from_address($name) : '';

    return array('name' => $name, 'problem' => pg_short_link_name_problem($name));
}

/**
 * A name with the [n] a copy or a renamed restore gets, the end of the name
 * cut away when the suffix would make it longer than the column takes: a
 * longer value is cut in silence on INSERT, so the copy would be written under
 * the very name it was numbered to avoid.
 *
 * @param string   $wanted A stored-form name
 * @param int      $index
 * @param int|null $max    pg_short_link_name_max() when null
 * @return string '' when no part of the name fits beside the suffix
 */
function pg_short_link_numbered_name($wanted, $index, $max = null)
{
    $max = ($max === null) ? pg_short_link_name_max() : (int) $max;
    $suffix = '[' . (int) $index . ']';
    $room = $max - strlen($suffix);
    $base = ($room > 0) ? mb_substr((string) $wanted, 0, $room, 'UTF-8') : '';

    return ($base === '') ? '' : $base . $suffix;
}

/**
 * What is wrong with the address a link sends visitors to, or '' when it can
 * be used: a web address (http or https) or a path on this site, without
 * spaces or a backslash, not protocol-relative (pg_web_address_problem(),
 * the rule the auto dialog URL shares), within the column. The external API
 * and the CSV import ask this.
 *
 * @param mixed $url
 * @return string
 */
function pg_short_link_url_problem($url)
{
    $url = trim(is_scalar($url) ? (string) $url : '');

    if ($url === '') {
        return lang('Destination URL is required.');
    }

    $problem = pg_web_address_problem($url);

    if ($problem !== '') {
        return $problem;
    }

    // The column takes 2048 characters since 11.0.12 (255 before); a longer
    // address would be cut short in silence.
    if (mb_strlen($url, 'UTF-8') > pg_short_link_url_max()) {
        return lang(array('string' => 'The address can be at most {var:1} characters long.', 'vars' => array(pg_short_link_url_max())));
    }

    return '';
}

/**
 * The name rule in one sentence, for the forms and their errors.
 *
 * @return string
 */
function pg_short_link_name_rule_text()
{
    return lang('The name may contain letters, numbers and . _ - / [ ] ~ ( ) + , ! = @; a * stands for any part of an address.');
}

/**
 * True when a name holds a wildcard.
 *
 * @param string $name
 * @return bool
 */
function pg_short_link_is_pattern($name)
{
    return (strpos((string) $name, '*') !== false);
}

/**
 * The form two names are compared in. Two names are the same name when
 * router.php's WHERE short_links.name = '…' finds one for the other, so the
 * database answers: the key is the weight string of the name under the name
 * column's collation (utf8mb4_unicode_ci finds "swieta" for "święta" and
 * "urun" for "ürün", but keeps "ı" and "i" apart). PHP does not imitate the
 * collation; pg_short_link_fold() is only for a run without a connection
 * (the test runner), and its keys never meet the database's.
 *
 * @param string $name
 * @return string
 */
function pg_short_link_key($name)
{
    $name = (string) $name;
    $keys = pg_short_link_keys(array($name));

    return $keys[$name];
}

/**
 * The keys of many names (pg_short_link_key()), asked of the database a
 * hundred at a time and kept for the request. A name the database could not
 * be asked about gets a key of its own, so it equals no other name.
 *
 * @param string[] $names
 * @return array name => key
 */
function pg_short_link_keys($names)
{
    static $keys = array();

    $names = array_map('strval', (array) $names);
    $missing = array();

    foreach ($names as $name) {
        if (!isset($keys[$name])) {
            $missing[$name] = $name;
        }
    }

    if ($missing) {
        $collation = pg_short_link_name_collation();

        if ($collation === '') {
            foreach ($missing as $name) {
                $keys[$name] = 'php:' . pg_short_link_fold($name);
            }
        } else {
            // The charset is the collation's first part (utf8mb4_unicode_ci,
            // utf8_general_ci): the literal is converted the way the router's
            // comparison converts it.
            $charset = substr($collation, 0, strpos($collation . '_', '_'));

            foreach (array_chunk(array_values($missing), 100) as $chunk) {
                $columns = array();

                foreach ($chunk as $name) {
                    $columns[] = "HEX(WEIGHT_STRING(CONVERT(_utf8mb4? USING " . $charset . ") COLLATE " . $collation . "))";
                }

                $result = db_q("SELECT " . implode(', ', $columns), $chunk);
                $row = $result ? mysqli_fetch_row($result) : null;

                if (!is_array($row)) {
                    pg_short_link_log_failure('comparing names');
                }

                foreach ($chunk as $position => $name) {
                    $keys[$name] = (is_array($row) && isset($row[$position])) ? 'db:' . $row[$position] : 'name:' . $name;
                }
            }
        }
    }

    $found = array();

    foreach ($names as $name) {
        $found[$name] = $keys[$name];
    }

    return $found;
}

/**
 * The collation of short_links.name, read once per request, or '' when there
 * is no connection to ask (the test runner) or the answer is not a collation
 * name.
 *
 * @return string
 */
function pg_short_link_name_collation()
{
    static $collation = null;

    if ($collation !== null) {
        return $collation;
    }

    $collation = '';

    if (!class_exists('db', false) || !isset(db::$con) || !db::$con) {
        return $collation;
    }

    $result = @mysqli_query(db::$con, "SHOW FULL COLUMNS FROM short_links WHERE Field = 'name'");
    $row = $result ? mysqli_fetch_assoc($result) : null;
    $name = is_array($row) && isset($row['Collation']) ? (string) $row['Collation'] : '';

    if (preg_match('/^[a-z0-9]+_[a-z0-9_]+$/', $name) === 1) {
        $collation = $name;
    }

    return $collation;
}

/**
 * Two names as a run without a database compares them: without case, without
 * the marks a letter decomposes into (é, ę, ș; not ı, ø, ł, which have none),
 * compatibility forms as their letters. An approximation of
 * utf8mb4_unicode_ci for tests; without the intl extension only case goes.
 *
 * @param string $name
 * @return string
 */
function pg_short_link_fold($name)
{
    $name = (string) $name;

    if (class_exists('Normalizer')) {
        $decomposed = Normalizer::normalize($name, Normalizer::FORM_KD);

        if (is_string($decomposed)) {
            $name = (string) preg_replace('/\p{Mn}+/u', '', $decomposed);
        }
    }

    return mb_strtolower($name, 'UTF-8');
}

/**
 * The regular expression a pattern name matches with: anchored, each *
 * capturing as little as it can (the anchors still make it reach as far as
 * it must), case-insensitive.
 *
 * @param string $pattern
 * @return string
 */
function pg_short_link_pattern_regex($pattern)
{
    $quoted = array();

    foreach (explode('*', (string) $pattern) as $part) {
        $quoted[] = preg_quote($part, '#');
    }

    return '#^' . implode('(.*?)', $quoted) . '$#iu';
}

/**
 * What each * of a pattern matched in a name, or null when it does not
 * match.
 *
 * @param string $pattern
 * @param string $name
 * @return string[]|null
 */
function pg_short_link_pattern_captures($pattern, $name)
{
    if (@preg_match(pg_short_link_pattern_regex($pattern), (string) $name, $matches) !== 1) {
        return null;
    }

    array_shift($matches);

    return array_map('strval', $matches);
}

/**
 * Pattern links in the order they are tried: the most characters outside the
 * stars first, then the oldest.
 *
 * @param array[] $links Rows with name and id
 * @return array[]
 */
function pg_short_link_sort_patterns($links)
{
    $links = array_values((array) $links);

    usort($links, function ($a, $b) {
        $weight = mb_strlen(str_replace('*', '', (string) $b['name']), 'UTF-8') - mb_strlen(str_replace('*', '', (string) $a['name']), 'UTF-8');

        if ($weight !== 0) {
            return $weight;
        }

        return ((int) $a['id']) - ((int) $b['id']);
    });

    return $links;
}

/**
 * A destination address with what the wildcards matched written into $1 to
 * $9. Encoded, each matched piece goes in one segment at a time, so a decoded
 * ? or # cannot start a query string or a fragment; unencoded is for
 * comparing the address with names.
 *
 * @param string   $target
 * @param string[] $captures
 * @param bool     $encode
 * @return string
 */
function pg_short_link_fill_target($target, $captures, $encode = true)
{
    $captures = array_values((array) $captures);

    return (string) preg_replace_callback('/\$([1-9])/', function ($match) use ($captures, $encode) {
        $index = ((int) $match[1]) - 1;

        if (!isset($captures[$index])) {
            return '';
        }

        if (!$encode) {
            return $captures[$index];
        }

        return implode('/', array_map('rawurlencode', explode('/', $captures[$index])));
    }, (string) $target);
}

/**
 * The highest $n an address refers to (0 for none).
 *
 * @param string $target
 * @return int
 */
function pg_short_link_target_references($target)
{
    $highest = 0;

    if (preg_match_all('/\$([1-9])/', (string) $target, $matches)) {
        foreach ($matches[1] as $number) {
            $highest = max($highest, (int) $number);
        }
    }

    return $highest;
}

/**
 * The name on this site a destination address leads to, the way router.php
 * completes an address: a full address on this site's host, a path from the
 * host's root (/x) or a path below the site (x). '' is the home page; null is
 * an address elsewhere, or not one a link can follow. A language prefix the
 * site serves (/en/x) is dropped, as the router cuts it before it looks a
 * name up.
 *
 * @param string     $url
 * @param string     $site_host The site's host name (HOSTNAME_SETTING)
 * @param string     $base_path The site's base path (PATH)
 * @param array|null $prefixes  prefix => language code; null reads the site's
 * @return string|null
 */
function pg_short_link_url_name($url, $site_host = '', $base_path = '/', $prefixes = null)
{
    $url = trim((string) $url);
    $parts = @parse_url($url);

    if (!is_array($parts)) {
        return null;
    }

    if (isset($parts['scheme']) && !in_array(strtolower($parts['scheme']), array('http', 'https'), true)) {
        return null;
    }

    if (isset($parts['host'])) {
        $host = preg_replace('/^www\./', '', strtolower((string) $parts['host']));
        $site = preg_replace('/^www\./', '', strtolower((string) preg_replace('/:\d+$/', '', (string) $site_host)));

        if (($site === '') || ($host !== $site)) {
            return null;
        }
    }

    $path = isset($parts['path']) ? (string) $parts['path'] : '';
    $decoded = rawurldecode($path);

    if (mb_check_encoding($decoded, 'UTF-8')) {
        $path = $decoded;
    }

    $path = (string) preg_replace('#/{2,}#', '/', $path);

    // A path from the host's root has to pass under the site's base path.
    if (isset($parts['host']) || (substr($path, 0, 1) === '/')) {
        $base = trim((string) $base_path, '/');
        $path = trim($path, '/');

        if ($base !== '') {
            if (($path !== $base) && (stripos($path . '/', $base . '/') !== 0)) {
                return null;
            }

            $path = trim((string) substr($path, strlen($base)), '/');
        }

        return pg_short_link_without_language($path, $prefixes);
    }

    return pg_short_link_without_language(trim($path, '/'), $prefixes);
}

/**
 * A path below the site without the language prefix router.php cuts from its
 * first segment: a lower-case prefix of a language the site serves.
 *
 * @param string     $path     Without slashes at its ends
 * @param array|null $prefixes prefix => language code; null reads the site's
 * @return string
 */
function pg_short_link_without_language($path, $prefixes = null)
{
    if ($prefixes === null) {
        $prefixes = pg_short_link_language_prefixes();
    }

    $parts = explode('/', (string) $path, 2);

    if (!isset($prefixes[$parts[0]]) || (preg_match('#^[a-z]{2,8}(?:-[a-z]{2,4})?$#', $parts[0]) !== 1)) {
        return (string) $path;
    }

    return isset($parts[1]) ? trim($parts[1], '/') : '';
}

/**
 * The language prefixes the site serves, prefix => language code, from
 * TRANSLATION_PREFIXES (init.php) in lower case as the router reads them;
 * empty before init.php or the 2026.4.6 upgrade.
 *
 * @return array
 */
function pg_short_link_language_prefixes()
{
    $map = array();

    if (!defined('TRANSLATION_PREFIXES')) {
        return $map;
    }

    foreach (explode(',', (string) TRANSLATION_PREFIXES) as $pair) {
        $parts = explode('=', trim($pair), 2);
        $prefix = strtolower(trim($parts[0]));

        if ($prefix !== '') {
            $map[$prefix] = isset($parts[1]) ? trim($parts[1]) : $prefix;
        }
    }

    return $map;
}

/**
 * Links arranged for lookups: exact names by pg_short_link_key(), patterns
 * in the order they are tried.
 *
 * @param array[] $links Rows with id, name, destination_type, url, redirect_code
 * @return array array('exact' => array(name => row), 'patterns' => array of rows)
 */
function pg_short_link_index($links)
{
    $index = array('exact' => array(), 'patterns' => array());

    // Every key in a few queries instead of one per link.
    pg_short_link_keys(array_map(function ($link) {
        return (string) $link['name'];
    }, array_values((array) $links)));

    foreach ((array) $links as $link) {
        if ((string) $link['name'] === '') {
            continue;
        }

        if (pg_short_link_is_pattern($link['name'])) {
            $index['patterns'][] = $link;
        } else {
            $index['exact'][pg_short_link_key($link['name'])] = $link;
        }
    }

    $index['patterns'] = pg_short_link_sort_patterns($index['patterns']);

    return $index;
}

/**
 * The link that answers a name, from pg_short_link_index(), with what its
 * stars matched (none for an exact name). As router.php asks: exact names
 * first, the name as it came and then in its stored form
 * (pg_short_link_path_name()), then each pattern in its turn, in the same two
 * forms.
 *
 * @param string $name
 * @param array  $index
 * @param bool   $exact_too Whether exact names are tried (the router has, by the time a 404 asks)
 * @return array|null array('link' => row, 'captures' => array)
 */
function pg_short_link_match_in($name, $index, $exact_too = true)
{
    $name = (string) $name;
    $forms = array_unique(array($name, pg_short_link_path_name($name)));

    if ($exact_too) {
        foreach ($forms as $form) {
            $key = pg_short_link_key($form);

            if (isset($index['exact'][$key])) {
                return array('link' => $index['exact'][$key], 'captures' => array());
            }
        }
    }

    foreach ($index['patterns'] as $link) {
        foreach ($forms as $form) {
            $captures = pg_short_link_pattern_captures($link['name'], $form);

            if ($captures !== null) {
                return array('link' => $link, 'captures' => $captures);
            }
        }
    }

    return null;
}

/**
 * What is wrong with where a link sends visitors, or null when it can be
 * saved.
 *
 * $n is for a pattern whose destination is an address, and only up to the
 * number of its stars. An address that leads back to the link's own name (or,
 * for a pattern, to a name it matches itself) is refused, and so is one that
 * comes back to it through other links or goes on through more than
 * PG_SHORT_LINK_MAX_HOPS of them. A pattern is followed from a sample
 * request, and also from every stored link's name (a pattern's with its stars
 * as a sample): there a loop is a path that comes back after the pattern took
 * part. A page,
 * product group, product or file always answers at its own address, and the
 * home page always answers, so a chain ends there.
 *
 * @param array   $link      id, name (stored form), destination_type, url
 * @param array[] $links     The stored links, or pg_short_link_prepare() of them
 * @param string  $site_host The site's host name
 * @param string  $base_path The site's base path
 * @param array|null $prefixes Language prefixes (pg_short_link_url_name()); null reads the site's
 * @return array|null array('field' => name|url, 'code' => string, 'message' => string)
 */
function pg_short_link_redirect_problem($link, $links = array(), $site_host = '', $base_path = '/', $prefixes = null)
{
    $id = isset($link['id']) ? (int) $link['id'] : 0;
    $name = isset($link['name']) ? (string) $link['name'] : '';
    $type = isset($link['destination_type']) ? (string) $link['destination_type'] : '';
    $url = isset($link['url']) ? (string) $link['url'] : '';
    $is_pattern = pg_short_link_is_pattern($name);
    $stars = $is_pattern ? substr_count($name, '*') : 0;

    $problem = function ($field, $code, $message) {
        return array('field' => $field, 'code' => $code, 'message' => $message);
    };

    // $1 to $9 mean something only to a pattern: in the address of an exact
    // name they are plain text, as they always were.
    $references = (($type === 'url') && $is_pattern) ? pg_short_link_target_references($url) : 0;

    if ($references > $stars) {
        return $problem('url', 'to_references', lang(array('string' => 'The address uses ${var:1}, but the name has {var:2} wildcard(s) (*).', 'vars' => array($references, $stars))));
    }

    // What a star matched comes from the visitor's request, so it may not
    // decide which site the visitor is sent to: in the host of a full
    // address, "https://$1/" would send anyone anywhere.
    if (($references > 0) && (preg_match('#^[a-z][a-z0-9+.-]*:/*([^/?\#]*)#i', $url, $authority) === 1) && (preg_match('/\$[1-9]/', $authority[1]) === 1)) {
        return $problem('url', 'to_host', lang('A wildcard can be reused ($1 to $9) only after the host name of the address; in the host it could send visitors to any site.'));
    }

    if (($type !== 'url') || ($name === '')) {
        return null;
    }

    $start = $is_pattern ? pg_short_link_fill_target($url, array_fill(0, max(1, $stars), 'pg-sample'), false) : $url;
    $path = pg_short_link_url_name($start, $site_host, $base_path, $prefixes);

    // Another site or the home page ends it; what the stars match cannot
    // change that (a star in the host is refused above).
    if (($path === null) || ($path === '')) {
        return null;
    }

    // An address reaches the link the way the router finds it: as it is or in
    // its stored form (pg_short_link_match_in()).
    $own = function ($candidate) use ($is_pattern, $name) {
        foreach (array_unique(array($candidate, pg_short_link_path_name($candidate))) as $form) {
            if ($is_pattern ? (pg_short_link_pattern_captures($name, $form) !== null) : (pg_short_link_key($form) === pg_short_link_key($name))) {
                return true;
            }
        }

        return false;
    };

    if ($own($path)) {
        return $problem('url', 'to_self', $is_pattern
            ? lang('The address matches the name itself, so this link would send its visitors around in a loop.')
            : lang('This link would send visitors to its own address.'));
    }

    $prepared = (is_array($links) && !empty($links['prepared'])) ? $links : pg_short_link_prepare($links);
    $index = $prepared['index'];

    if (($id > 0) && isset($prepared['by_id'][$id])) {
        pg_short_link_index_remove($index, $prepared['by_id'][$id]);
    }

    pg_short_link_index_add($index, array('id' => $id, 'name' => $name, 'destination_type' => $type, 'url' => $url));

    // Whether a path is answered by this link. A pattern answers only what no
    // exact name and no pattern tried before it takes.
    $answers = function ($candidate) use ($is_pattern, $own, $index, $id, $name) {
        if (!$is_pattern) {
            return $own($candidate);
        }

        if (!$own($candidate)) {
            return false;
        }

        $match = pg_short_link_match_in($candidate, $index);

        return ($match !== null) && ((int) $match['link']['id'] === $id) && ((string) $match['link']['name'] === $name);
    };

    // From this link's own address (for a pattern, a sample request): any
    // path this link answers again closes a loop, and the chain may not go on
    // through more than the limit.
    $chain_ends = false;

    for ($hop = 1; $hop <= PG_SHORT_LINK_MAX_HOPS; $hop++) {
        $next = pg_short_link_match_in($path, $index);

        if (($next === null) || ((string) $next['link']['destination_type'] !== 'url')) {
            $chain_ends = true;
            break;
        }

        $next_url = pg_short_link_is_pattern($next['link']['name'])
            ? pg_short_link_fill_target($next['link']['url'], $next['captures'], false)
            : (string) $next['link']['url'];

        $path = pg_short_link_url_name($next_url, $site_host, $base_path, $prefixes);

        if (($path === null) || ($path === '')) {
            $chain_ends = true;
            break;
        }

        if ($answers($path)) {
            return $problem('url', 'to_loop', lang(array('string' => 'This link would close a loop: its address leads back to it through the short link {var:1}.', 'vars' => array($next['link']['name']))));
        }
    }

    if (!$chain_ends) {
        return $problem('url', 'to_chain', lang(array('string' => 'The address goes on through more than {var:1} short links; point it at the final address instead.', 'vars' => array(PG_SHORT_LINK_MAX_HOPS))));
    }

    if (!$is_pattern) {
        return null;
    }

    // The sample above stands for any request; a loop may need a particular
    // one, and the way into the pattern may pass through other patterns. So
    // the router is replayed from every stored link's name (a pattern's with
    // its stars as a sample), through the stored links and this one. There a
    // loop is an exact path that comes back while this pattern answered a hop
    // in between: a walk that passes the pattern twice with other captures
    // and then ends is no loop, and a loop among stored links alone is not
    // this link's doing.
    $starts = array();

    foreach ($prepared['by_id'] as $other_id => $other) {
        if (((int) $other_id === $id) || ((string) $other['destination_type'] !== 'url') || ((string) $other['name'] === '')) {
            continue;
        }

        $starts[] = str_replace('*', 'pg-sample', (string) $other['name']);
    }

    // Every start name is compared in a few queries instead of one per name.
    $forms = array();

    foreach ($starts as $start_name) {
        $forms[] = $start_name;
        $forms[] = pg_short_link_path_name($start_name);
    }

    pg_short_link_keys(array_values(array_unique($forms)));

    foreach ($starts as $start_name) {
        $at = $start_name;
        // path => the hop at which it was reached
        $seen = array();
        // The last hop this link answered, -1 for none yet.
        $last_own = -1;
        // The link that answered the last hop.
        $via = '';

        for ($hop = 0; $hop <= 2 * PG_SHORT_LINK_MAX_HOPS; $hop++) {
            if (isset($seen[$at])) {
                if ($last_own >= $seen[$at]) {
                    return $problem('url', 'to_loop', lang(array('string' => 'This link would close a loop: its address leads back to it through the short link {var:1}.', 'vars' => array($via))));
                }

                break;
            }

            $seen[$at] = $hop;
            $next = pg_short_link_match_in($at, $index);

            if (($next === null) || ((string) $next['link']['destination_type'] !== 'url')) {
                break;
            }

            if (((int) $next['link']['id'] === $id) && ((string) $next['link']['name'] === $name)) {
                $last_own = $hop;
            }

            $via = (string) $next['link']['name'];

            $next_url = pg_short_link_is_pattern($next['link']['name'])
                ? pg_short_link_fill_target($next['link']['url'], $next['captures'], false)
                : (string) $next['link']['url'];

            $at = pg_short_link_url_name($next_url, $site_host, $base_path, $prefixes);

            if (($at === null) || ($at === '')) {
                break;
            }
        }
    }

    return null;
}

/**
 * Links prepared for checking new ones against them, built once: an import
 * checks every line against the same links and keeps the set current with
 * pg_short_link_prepared_put().
 *
 * @param array[] $links
 * @return array
 */
function pg_short_link_prepare($links)
{
    $prepared = array('prepared' => true, 'by_id' => array(), 'index' => array('exact' => array(), 'patterns' => array()));

    foreach ((array) $links as $link) {
        $prepared['by_id'][(int) $link['id']] = $link;
    }

    $prepared['index'] = pg_short_link_index($prepared['by_id']);

    return $prepared;
}

/**
 * Adds a stored link to a prepared set, or puts it in place of its old self.
 *
 * @param array $prepared
 * @param array $link
 * @return void
 */
function pg_short_link_prepared_put(&$prepared, $link)
{
    $id = (int) $link['id'];

    if (isset($prepared['by_id'][$id])) {
        pg_short_link_index_remove($prepared['index'], $prepared['by_id'][$id]);
    }

    $prepared['by_id'][$id] = $link;
    pg_short_link_index_add($prepared['index'], $link);
}

/**
 * Takes a link out of a lookup index.
 *
 * @param array $index
 * @param array $link
 * @return void
 */
function pg_short_link_index_remove(&$index, $link)
{
    if (!pg_short_link_is_pattern($link['name'])) {
        $key = pg_short_link_key($link['name']);

        if (isset($index['exact'][$key]) && ((int) $index['exact'][$key]['id'] === (int) $link['id'])) {
            unset($index['exact'][$key]);
        }

        return;
    }

    foreach ($index['patterns'] as $position => $pattern) {
        if ((int) $pattern['id'] === (int) $link['id']) {
            array_splice($index['patterns'], $position, 1);
            return;
        }
    }
}

/**
 * Puts a link into a lookup index.
 *
 * @param array $index
 * @param array $link
 * @return void
 */
function pg_short_link_index_add(&$index, $link)
{
    if ((string) $link['name'] === '') {
        return;
    }

    if (!pg_short_link_is_pattern($link['name'])) {
        $index['exact'][pg_short_link_key($link['name'])] = $link;
        return;
    }

    $index['patterns'][] = $link;
    $index['patterns'] = pg_short_link_sort_patterns($index['patterns']);
}

/**
 * The links a new one is checked against: every named, live link.
 *
 * @return array[]
 */
function pg_short_link_redirect_links()
{
    $live = pg_schema_has('short_links', 'recycled') ? " AND recycled = '0'" : '';

    return db_items("SELECT id, name, destination_type, url" . (pg_short_link_redirects_ready() ? ", redirect_code" : "") . " FROM short_links
        WHERE name <> '' AND destination_type <> 'workspace_guest'" . $live);
}

/**
 * Percent-encodes what a URL cannot carry as it is (spaces, letters outside
 * ASCII, quotes, angle brackets); what is already encoded stays as it is.
 *
 * @param string $url
 * @return string
 */
function pg_short_link_encode_url($url)
{
    return (string) preg_replace_callback('/[^\x21-\x7E]|["<>\\\\^`{|}]/', function ($match) {
        return rawurlencode($match[0]);
    }, (string) $url);
}

/**
 * The name a link's destination page or file had before it went to the
 * Recycle Bin. A binned page or file is renamed pgbin_<id>_<name> so its
 * address is free (includes/explorer/recycle_names.php); the prefix counts
 * only with the row's own id and a name after it. '' when the destination is
 * not parked (a url link, a missing row, any other name). Pure.
 *
 * @param array $link A short_links row with destination_type, page_id, page_name, file_id, file_name
 * @return string
 */
function pg_short_link_binned_original($link)
{
    $type = (string) ($link['destination_type'] ?? '');

    if ($type === 'url') {
        return '';
    }

    if ($type === 'file') {
        $name = (string) ($link['file_name'] ?? '');
        $id = (int) ($link['file_id'] ?? 0);
    } else {
        $name = (string) ($link['page_name'] ?? '');
        $id = (int) ($link['page_id'] ?? 0);
    }

    if ($id <= 0) {
        return '';
    }

    $prefix = (defined('PG_RECYCLE_PARK_PREFIX') ? PG_RECYCLE_PARK_PREFIX : 'pgbin_') . $id . '_';

    if ((strlen($name) > strlen($prefix)) && (strpos($name, $prefix) === 0)) {
        return (string) substr($name, strlen($prefix));
    }

    return '';
}

/**
 * Whether the page or file a link shows is gone: its row was deleted and the
 * link left behind (a deleted file keeps its links; a page, product group or
 * product delete removes them, other doors may not). Such a link has nothing
 * to show: router.php then answers the address as no link had it, a 404,
 * where before the empty page name drew the home page at the short address.
 * A destination in the Recycle Bin is not gone (it keeps its parked name),
 * and an address, a guest's way in or an unknown type never is. Pure.
 *
 * @param array $link A short_links row with page_name (the joined page) and file_name (the joined file)
 * @return bool
 */
function pg_short_link_destination_gone($link)
{
    switch ((string) ($link['destination_type'] ?? '')) {
        case 'page':
        case 'product_group':
        case 'product':
            return (string) ($link['page_name'] ?? '') === '';

        case 'file':
            return (string) ($link['file_name'] ?? '') === '';
    }

    return false;
}

/**
 * The tracking code a link keeps: it rides in the address as ?t=, which only
 * a page, a product group or a product reads, so a link to an address or a
 * file keeps none. The forms hide the field for those types but still post
 * what it held. Pure.
 *
 * @param string $type  The destination type
 * @param mixed  $code  The posted tracking code
 * @return string
 */
function pg_short_link_tracking_code_kept($type, $code)
{
    if (!is_scalar($code) || !in_array((string) $type, array('page', 'product_group', 'product'), true)) {
        return '';
    }

    return (string) $code;
}

/**
 * Where a link that sends visitors on sends them.
 *
 * A page is reached at the page's own address (under the language prefix the
 * visitor came in with), a product group or product at its catalog page's,
 * a file at the file's, each with the link's tracking code as ?t= unless the
 * visitor brings one. An address is completed the way the router always
 * completed it: a full address as it is, /x from the host's root, x below the
 * site. The visitor's query string goes on after the destination's own,
 * before its fragment.
 *
 * @param array    $link     A short_links row with page_name, product_group_address_name, product_address_name, file_name
 * @param string[] $captures What the stars of a pattern matched
 * @param string   $query    The visitor's query string, without '?'
 * @param string   $origin   Scheme and host ("https://example.com")
 * @param string   $base     The site's base path (PATH)
 * @param string   $language The base for pages (LANGUAGE_PATH, else PATH)
 * @return string '' when the destination is gone or in the Recycle Bin
 */
function pg_short_link_location($link, $captures, $query, $origin, $base = '/', $language = null)
{
    // A destination in the Recycle Bin carries its parked name: a 301 to that
    // address would be kept by browsers and search engines even after the
    // page is restored. No address; the link answers as its page does.
    if (pg_short_link_binned_original($link) !== '') {
        return '';
    }

    $origin = rtrim((string) $origin, '/');
    $base = '/' . ltrim((string) $base, '/');
    $language = ($language === null) ? $base : '/' . ltrim((string) $language, '/');

    $encode_path = function ($path) {
        return str_replace('%2F', '/', rawurlencode((string) $path));
    };

    $type = (string) $link['destination_type'];
    $tracking = '';

    switch ($type) {
        case 'url':
            // Only a pattern fills in $1 to $9; the address of an exact name
            // is used as it was written.
            $target = pg_short_link_is_pattern(isset($link['name']) ? $link['name'] : '')
                ? pg_short_link_fill_target((string) $link['url'], $captures, true)
                : (string) $link['url'];

            // A path is put after the site's own scheme and host, always
            // behind a /, so nothing in it can move the host (//x, @x, \x
            // stay a path on this site); what the stars matched is
            // percent-encoded segment by segment besides.
            if (preg_match('#^https?://#i', $target) !== 1) {
                $target = $origin . ((substr($target, 0, 1) === '/') ? '' : $base) . $target;
            }

            break;

        case 'file':
            if ((string) ($link['file_name'] ?? '') === '') {
                return '';
            }

            $target = $origin . $base . $encode_path($link['file_name']);

            break;

        default:
            if ((string) ($link['page_name'] ?? '') === '') {
                return '';
            }

            $target = $origin . $language . $encode_path($link['page_name']);

            if (($type === 'product_group') && ((string) ($link['product_group_address_name'] ?? '') !== '')) {
                $target .= '/' . $encode_path($link['product_group_address_name']);
            }

            if (($type === 'product') && ((string) ($link['product_address_name'] ?? '') !== '')) {
                $target .= '/' . $encode_path($link['product_address_name']);
            }

            $tracking = (string) ($link['tracking_code'] ?? '');

            break;
    }

    $fragment = '';
    $hash = strpos($target, '#');

    if ($hash !== false) {
        $fragment = substr($target, $hash);
        $target = substr($target, 0, $hash);
    }

    $query = (string) $query;

    if (($tracking !== '') && (preg_match('/(^|&)t=/', $query) !== 1)) {
        $query = 't=' . rawurlencode($tracking) . (($query !== '') ? '&' . $query : '');
    }

    if ($query !== '') {
        $target .= ((strpos($target, '?') === false) ? '?' : '&') . $query;
    }

    return pg_short_link_encode_url($target . $fragment);
}

/**
 * The query a link to an address takes along when it sends the visitor on
 * without their query string: the tracking code (t=) the visitor came with,
 * when the address is on this site. A campaign e-mail writes its code on
 * every link to the site, a short link's too; without it the visit counted as
 * nobody's. Nothing is told to another site. Pure.
 *
 * @param string $url      the link's address
 * @param mixed  $code     the visitor's t, decoded
 * @param string $hostname this site's host name
 * @return string '' or 't=…'
 */
function pg_short_link_carried_query($url, $code, $hostname)
{
    if (!is_string($code) || (trim($code) === '')) {
        return '';
    }

    $name = function ($host) {
        return preg_replace(array('/:\d+$/', '/^www\./'), '', strtolower((string) $host));
    };

    if ((preg_match('#^https?://#i', (string) $url) === 1) && ($name(parse_url((string) $url, PHP_URL_HOST)) !== $name($hostname))) {
        return '';
    }

    return 't=' . rawurlencode(trim($code));
}

/**
 * The query string of a request target, without its question mark.
 *
 * @param string $request_url
 * @return string
 */
function pg_short_link_request_query($request_url)
{
    $url = (string) $request_url;
    $url = substr($url, 0, strcspn($url, '#'));
    $mark = strpos($url, '?');

    return ($mark === false) ? '' : (string) substr($url, $mark + 1);
}

/**
 * The address asked for again, with the pattern that stands for it: a page
 * that is about to answer 404 cannot answer for another one, the router can
 * (PG_SHORT_LINK_PATTERN_PARAMETER). Pure.
 *
 * @param string $request_url
 * @param int    $id the pattern link
 * @return string
 */
function pg_short_link_pattern_address($request_url, $id)
{
    $url = (string) $request_url;
    $url = substr($url, 0, strcspn($url, '#'));

    return $url . ((strpos($url, '?') === false) ? '?' : '&') . PG_SHORT_LINK_PATTERN_PARAMETER . '=' . (int) $id;
}

/**
 * A query string without the parameter pg_short_link_pattern_address() adds.
 * Pure.
 *
 * @param string $query without '?'
 * @return string
 */
function pg_short_link_query_without_pattern($query)
{
    $kept = array();

    foreach (explode('&', (string) $query) as $part) {
        if (strpos($part, PG_SHORT_LINK_PATTERN_PARAMETER . '=') !== 0) {
            $kept[] = $part;
        }
    }

    return implode('&', $kept);
}

/**
 * Sends the visitor of a missing address on, when a pattern link stands for
 * it.
 *
 * Asked where a request is about to answer 404 (see the file header). It
 * does something only once per request, only for a page request that
 * router.php handed to get_page.php after finding no exact link
 * (PG_SHORT_LINK_PATH, the name the router looked up), only for GET and HEAD
 * (a form posted to an old address is not sent somewhere else), never while
 * the SEO pass renders and never after output has started. A pattern that
 * would send the address to itself is passed over. Nothing here may stop the
 * 404: a failed query is logged and the request goes on.
 *
 * @return bool false when nothing was sent on (it does not return otherwise)
 */
function pg_short_link_not_found()
{
    static $asked = false;

    if ($asked) {
        return false;
    }

    $asked = true;

    if (!defined('PG_SHORT_LINK_PATH') || headers_sent()) {
        return false;
    }

    $method = isset($_SERVER['REQUEST_METHOD']) ? strtoupper((string) $_SERVER['REQUEST_METHOD']) : 'GET';

    if (($method !== 'GET') && ($method !== 'HEAD')) {
        return false;
    }

    if (function_exists('pg_seo_rendering') && pg_seo_rendering()) {
        return false;
    }

    if (!isset(db::$con) || !db::$con || !pg_short_link_redirects_ready()) {
        return false;
    }

    $name = trim((string) PG_SHORT_LINK_PATH, '/');

    if (($name === '') || (mb_strlen($name, 'UTF-8') > 2048)) {
        return false;
    }

    // The exact old address of a record's file before a pattern.
    pg_record_old_file_send($name);

    $live = pg_schema_has('short_links', 'recycled') ? " AND short_links.recycled = '0'" : '';
    $open = pg_short_link_modes_ready() ? " AND (short_links.expires_at = '0' OR short_links.expires_at > ?)" : '';

    $result = db_q(
        "SELECT
            short_links.*,
            page.page_name,
            product_groups.address_name AS product_group_address_name,
            products.address_name AS product_address_name,
            files.name AS file_name
        FROM short_links
        LEFT JOIN page ON short_links.page_id = page.page_id
        LEFT JOIN product_groups ON short_links.product_group_id = product_groups.id
        LEFT JOIN products ON short_links.product_id = products.id
        LEFT JOIN files ON short_links.file_id = files.id
        WHERE short_links.is_pattern = '1' AND short_links.destination_type <> 'workspace_guest'" . $live . $open . "
        ORDER BY short_links.id
        LIMIT " . PG_SHORT_LINK_PATTERN_LIMIT,
        ($open !== '') ? array((string) time()) : array());

    if ($result === false) {
        pg_short_link_log_failure('reading the pattern links');
        return false;
    }

    $patterns = array();

    while ($row = mysqli_fetch_assoc($result)) {
        $patterns[] = $row;
    }

    if (!$patterns) {
        return false;
    }

    $match = pg_short_link_match_in($name, array('exact' => array(), 'patterns' => pg_short_link_sort_patterns($patterns)), false);

    if ($match === null) {
        return false;
    }

    $link = $match['link'];
    $site_host = defined('HOSTNAME_SETTING') ? HOSTNAME_SETTING : '';
    $base = defined('PATH') ? PATH : '/';

    // A pattern whose address leads back to the address asked for (written
    // before the checks, or matched by an odd request) is not followed: the
    // 404 is the better answer.
    if ((string) $link['destination_type'] === 'url') {
        $back = pg_short_link_url_name(pg_short_link_fill_target($link['url'], $match['captures'], false), $site_host, $base);

        if (($back !== null) && (pg_short_link_key(pg_short_link_path_name($back)) === pg_short_link_key(pg_short_link_path_name($name)))) {
            return false;
        }
    }

    // A link to an address that is itself missing: the pattern answers the
    // address the link leads to.
    $origin = (defined('URL_SCHEME') ? URL_SCHEME : 'https://') . $site_host;
    $asked_for = pg_short_link_answer_waits() ? pg_short_link_answer()['location'] : $origin . (defined('REQUEST_URL') ? REQUEST_URL : $base);

    $location = pg_short_link_location(
        $link,
        $match['captures'],
        pg_short_link_query_without_pattern(pg_short_link_request_query($asked_for)),
        $origin,
        $base,
        defined('LANGUAGE_PATH') ? LANGUAGE_PATH : $base);

    if ($location === '') {
        return false;
    }

    $code = pg_short_link_status($link);

    if ($code === 0) {
        $code = 301;
    }

    // A destination that is not open to everybody answers for itself. What
    // follows an open page's name in a typed address is what the visitor
    // asked for already.
    $check = pg_short_link_destination_check($link, $location, $site_host, $base, pg_short_link_language_prefixes());

    if (($check !== null) && !(((string) $link['destination_type'] === 'url') && $check['open'])) {
        if (isset($_GET[PG_SHORT_LINK_PATTERN_PARAMETER])) {
            return false;
        }

        header('Cache-Control: private, no-store');
        header('Location: ' . pg_short_link_encode_url(pg_short_link_pattern_address($asked_for, (int) $link['id'])), true, 302);
        exit();
    }

    $client = function_exists('waf_classify_bot') ? waf_classify_bot((string) ($_SERVER['HTTP_USER_AGENT'] ?? '')) : array('class' => 'human');

    // Counted as the router counts an exact link's visits: people only.
    if (pg_short_link_modes_ready() && (pg_short_link_visit_kind($method, $_SERVER, (string) $client['class']) === 'person')) {
        db_q("UPDATE short_links SET use_count = use_count + 1, last_used_at = ? WHERE id = ?", array((string) time(), (string) (int) $link['id']));
    }

    header('Location: ' . $location, true, $code);
    exit();
}

/**
 * Puts a failed statement in the error log without ending the request.
 *
 * @param string $step
 * @return void
 */
function pg_short_link_log_failure($step)
{
    if (!function_exists('pg_error_write') || !function_exists('pg_error_entry')) {
        return;
    }

    pg_error_write(pg_error_entry(
        'warning',
        'E_USER_WARNING',
        'Short links: ' . $step . ' failed: ' . mysqli_error(db::$con),
        __FILE__,
        __LINE__,
        array()));
}

/**
 * The answer and pattern columns of a link about to be saved, or the problem
 * that stops it.
 *
 * Every save path calls this once it knows the name and the destination: the
 * classic screens, the file manager and the external API. $code null keeps
 * the stored answer (a form that does not offer the choice). Before 11.0.12
 * the columns are not written at all.
 *
 * @param array    $link   id (0 for a new link), name (stored form), destination_type, url
 * @param int|null $code   The answer asked for
 * @param int      $stored The stored answer, for $code null
 * @param array    $links  The links to check against (pg_short_link_redirect_links() when null)
 * @return array array('columns' => array, 'problem' => array|null)
 */
function pg_short_link_redirect_columns($link, $code = null, $stored = 0, $links = null)
{
    if (!pg_short_link_redirects_ready()) {
        return array('columns' => array(), 'problem' => null);
    }

    $name = isset($link['name']) ? (string) $link['name'] : '';

    $problem = pg_short_link_redirect_problem(
        $link,
        ($links === null) ? pg_short_link_redirect_links() : $links,
        defined('HOSTNAME_SETTING') ? HOSTNAME_SETTING : '',
        defined('PATH') ? PATH : '/');

    return array(
        'columns' => array(
            'redirect_code' => pg_short_link_answer_for(($code === null) ? $stored : $code, $name),
            'is_pattern' => pg_short_link_is_pattern($name) ? 1 : 0,
        ),
        'problem' => $problem,
    );
}

/**
 * Why a renamed page's old name cannot become a short link to it, or '' when
 * it can. 'unchanged': the router would find the new name for the old one
 * (the same name to the database, as "About" and "about" are, or the same
 * stored form, as "a b" and "a_b"), so the link would answer at the page's
 * own address and send its visitors round in a loop. 'name': no short link
 * can have the name (pg_short_link_name_problem()), or a * would make it a
 * pattern.
 *
 * @param string $old_name The name the page had
 * @param string $new_name The name it has now
 * @return string
 */
function pg_short_link_rename_problem($old_name, $new_name)
{
    $old = pg_short_link_path_name(trim((string) $old_name));
    $new = trim((string) $new_name);

    if (($old === '') || ($new === '')) {
        return 'unchanged';
    }

    $old_key = pg_short_link_key($old);

    foreach (array_unique(array($new, pg_short_link_path_name($new))) as $form) {
        if ($old_key === pg_short_link_key($form)) {
            return 'unchanged';
        }
    }

    if (pg_short_link_is_pattern($old) || (pg_short_link_name_problem($old) !== '')) {
        return 'name';
    }

    return '';
}

/**
 * SQL that leaves out the short links standing for a page's old addresses:
 * links that send visitors on (301, 302) to that page. Such a link does not
 * hold its name against the page. The page may take the name back, and the
 * rename deletes the link (pg_short_link_page_renamed()): left in place it
 * would answer before the page (router.php reads short links first) and send
 * every visitor round in a loop. '' before 11.0.12, when no link redirects.
 *
 * @param int $page_id
 * @return string " AND NOT (…)" or ''
 */
function pg_short_link_not_redirect_to_page_sql($page_id)
{
    if (((int) $page_id <= 0) || !pg_short_link_redirects_ready()) {
        return '';
    }

    return " AND NOT ((destination_type = 'page') AND (page_id = '" . (int) $page_id . "') AND (redirect_code IN (301, 302)))";
}

/**
 * What a page's new name does to its short links, once the name is written.
 * The settings that hold the name take the new one (pg_page_rename_follow()).
 *
 * A link that sent visitors on to the page under the name it has now goes
 * (pg_short_link_not_redirect_to_page_sql()). With $redirect, the old name
 * becomes a short link that answers 301 and sends visitors to the page at its
 * own address. One link covers the old address in every language: the router
 * takes the language prefix off before it looks for a link, and
 * pg_short_link_location() puts it back. It leads to the page, not to an
 * address, so it still leads there after the next rename. Nothing is added
 * for a draft that never was on the site under the old name, for a name the router
 * finds the page by anyway or no link can have
 * (pg_short_link_rename_problem()), or for a name somebody else holds by now.
 *
 * @param int    $page_id
 * @param string $old_name   The name the page had
 * @param string $new_name   The name it has now
 * @param bool   $redirect   Whether the old name is to send visitors here
 * @param int    $user_id
 * @param int    $old_folder The folder the page was in
 * @return array 'from' (the old name as a link has it), 'to' (the new name),
 *               'added' (bool), 'removed' (links deleted), 'skipped' ('' or
 *               why no link was added: off, schema, unchanged, name, draft,
 *               taken, loop)
 */
function pg_short_link_page_renamed($page_id, $old_name, $new_name, $redirect, $user_id = 0, $old_folder = 0)
{
    $page_id = (int) $page_id;
    $new = trim((string) $new_name);
    $from = pg_short_link_path_name(trim((string) $old_name));
    $out = array('from' => $from, 'to' => $new, 'added' => false, 'removed' => 0, 'skipped' => '');

    // The settings that hold the page's name take the new one, with or
    // without a redirect.
    if ($page_id > 0) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/rename_follow.php');
        pg_page_rename_follow($old_name, $new_name);
    }

    if (($page_id <= 0) || ($new === '') || !pg_short_link_redirects_ready()) {
        $out['skipped'] = 'schema';
        return $out;
    }

    // The new name as the router looks it up: as it came, then in the stored
    // form. A one-time link has no name, so an empty one is never asked for.
    $new_forms = array_values(array_unique(array($new, pg_short_link_path_name($new))));

    db("DELETE FROM short_links
        WHERE (name IN ('" . implode("', '", array_map('e', $new_forms)) . "'))
        AND (destination_type = 'page') AND (page_id = '$page_id') AND (redirect_code IN (301, 302))");

    $out['removed'] = max(0, (int) mysqli_affected_rows(db::$con));

    if (!$redirect) {
        $out['skipped'] = 'off';
        return $out;
    }

    $problem = pg_short_link_rename_problem($old_name, $new);

    if ($problem !== '') {
        $out['skipped'] = $problem;
        return $out;
    }

    // A draft that was on the site before, taken off since, keeps the
    // visitors of its address; the link leads to the page wherever it is.
    if (function_exists('pg_page_is_draft') && pg_page_is_draft((int) $old_folder)
        && !pg_page_was_on_site_as(pg_page_revision_settings_kept($page_id), $old_name, (int) $old_folder)) {
        $out['skipped'] = 'draft';
        return $out;
    }

    // The page held the name until now, so nothing else should; a page,
    // file or link that has it anyway keeps it.
    if (pg_short_link_old_name_taken($old_name, $from)) {
        $out['skipped'] = 'taken';
        return $out;
    }

    $answer = pg_short_link_redirect_columns(array('id' => 0, 'name' => $from, 'destination_type' => 'page', 'url' => ''), 301, 0, array());

    if ($answer['problem'] !== null) {
        $out['skipped'] = 'loop';
        return $out;
    }

    $out['added'] = pg_short_link_old_name_insert($from, 'page', $page_id, (int) $answer['columns']['redirect_code'], $user_id);

    return $out;
}

/**
 * What a save says about pg_short_link_page_renamed()'s answer: the link
 * added or removed as notes, a redirect that was asked for and could not be
 * added as a warning. A redirect left off, a draft and a name the page is
 * found by anyway say nothing.
 *
 * @param array  $result pg_short_link_page_renamed()
 * @param string $base   The site's base path (PATH)
 * @return array array('notes' => string[], 'warnings' => string[])
 */
function pg_short_link_page_renamed_messages($result, $base = '/')
{
    $out = array('notes' => array(), 'warnings' => array());

    if (!is_array($result)) {
        return $out;
    }

    $base = '/' . ltrim((string) $base, '/');
    $from = $base . (isset($result['from']) ? (string) $result['from'] : '');
    $to = $base . (isset($result['to']) ? (string) $result['to'] : '');

    if (!empty($result['removed'])) {
        $out['notes'][] = lang(array('string' => 'The redirect from {var:1} was removed: the page answers at that address itself now.', 'vars' => array($to)));
    }

    if (!empty($result['added'])) {
        $out['notes'][] = lang(array('string' => 'The old address {var:1} now sends visitors to {var:2} (301).', 'vars' => array($from, $to)));
    }

    switch (isset($result['skipped']) ? (string) $result['skipped'] : '') {
        case 'name':
            $out['warnings'][] = lang(array('string' => 'The old address {var:1} does not send visitors on: a short link cannot have that name.', 'vars' => array($from)));
            break;

        case 'taken':
        case 'loop':
            $out['warnings'][] = lang(array('string' => 'The old address {var:1} does not send visitors on: another page, a file or a short link uses it now.', 'vars' => array($from)));
            break;
    }

    return $out;
}

/**
 * What the tracking code of a short link holds when the link was made by the
 * rename of a file (pg_short_link_file_renamed()). A link to a file keeps no
 * tracking code of its own, and saving the link on its screens takes the mark
 * off: from then on it is somebody's own link.
 */
if (!defined('PG_SHORT_LINK_RENAMED_FILE')) {
    define('PG_SHORT_LINK_RENAMED_FILE', 'renamed-file');
}

/**
 * Whether a short link stands for a file's old address only because the file
 * was renamed. Pure.
 *
 * @param array $link A short_links row
 * @return bool
 */
function pg_short_link_is_file_rename($link)
{
    return ((string) ($link['destination_type'] ?? '') === 'file')
        && ((string) ($link['tracking_code'] ?? '') === PG_SHORT_LINK_RENAMED_FILE);
}

/**
 * Whether a short link leaves its name to a file: any file may take a name a
 * rename left behind, and a file takes back a name that redirects to itself,
 * as a page does (pg_short_link_not_redirect_to_page_sql()). The router looks
 * for a file before it looks for a link, so such a link never stands before
 * the file. Pure.
 *
 * @param array $link    A short_links row
 * @param int   $file_id The file that wants the name, 0 for a new one
 * @return bool
 */
function pg_short_link_yields_to_file($link, $file_id)
{
    if (pg_short_link_is_file_rename($link)) {
        return true;
    }

    return ((int) $file_id > 0)
        && ((string) ($link['destination_type'] ?? '') === 'file')
        && ((int) ($link['file_id'] ?? 0) === (int) $file_id)
        && in_array((int) ($link['redirect_code'] ?? 0), array(301, 302), true);
}

/**
 * The short links that have a name.
 *
 * @param string[] $names
 * @return array short_links rows
 */
function pg_short_link_rows_named($names)
{
    $names = array_values(array_unique(array_filter(array_map('strval', $names), 'strlen')));

    if (!$names) {
        return array();
    }

    $rows = db_items(
        "SELECT id, name, destination_type, file_id, redirect_code, tracking_code
        FROM short_links
        WHERE name IN ('" . implode("', '", array_map('e', $names)) . "')");

    return is_array($rows) ? $rows : array();
}

/**
 * Whether a file may have a name: check_name_availability(), but a short link
 * that leaves its name to the file (pg_short_link_yields_to_file()) does not
 * hold it. Nothing is deleted here; the rename does that.
 *
 * @param string $name
 * @param int    $file_id The file being renamed, 0 for a new one
 * @return bool
 */
function pg_file_name_available($name, $file_id = 0)
{
    $own = ((int) $file_id > 0) ? array('ignore_item_id' => (int) $file_id, 'ignore_item_type' => 'file') : array();

    if (check_name_availability(array('name' => $name) + $own) != false) {
        return true;
    }

    if (!pg_short_link_redirects_ready()) {
        return false;
    }

    $links = pg_short_link_rows_named(array($name));

    // Everything but that one link is asked again: a page, a file or a
    // folder of the web root keeps the name.
    return (count($links) === 1)
        && pg_short_link_yields_to_file($links[0], $file_id)
        && (check_name_availability(array('name' => $name, 'ignore_item_id' => (int) $links[0]['id'], 'ignore_item_type' => 'short_link')) != false);
}

/**
 * What a file's new name does to its short links, once the name is written.
 *
 * A link that held the new name and leaves it to the file goes. A link an
 * earlier rename left at the old name goes too: this file answered there
 * last. With $redirect, the old name becomes a short link to the file. It
 * leads to the file, not to an address, so after the next rename it still
 * leads there and nothing chains.
 *
 * A file everybody may open gets a 301 to its own address. A 301 for any other
 * would tell a stranger the file's new name, so its link shows the file at the
 * old address instead (answer 0): get_file.php asks there as it asks at the
 * file's own address. The links earlier renames left change with it.
 *
 * @param int    $file_id
 * @param string $old_name The name the file had
 * @param string $new_name The name it has now
 * @param bool   $redirect Whether the old name is to lead here
 * @param int    $user_id
 * @param bool   $public   Whether everybody may open the file
 * @return array as pg_short_link_page_renamed(), and 'code' (301 or 0)
 */
function pg_short_link_file_renamed($file_id, $old_name, $new_name, $redirect, $user_id = 0, $public = false)
{
    $file_id = (int) $file_id;
    $old = trim((string) $old_name);
    $new = trim((string) $new_name);
    $from = pg_short_link_path_name($old);
    $code = $public ? 301 : 0;
    $out = array('from' => $from, 'to' => $new, 'added' => false, 'removed' => 0, 'skipped' => '', 'code' => $code);

    if (($file_id <= 0) || ($old === '') || ($new === '') || ($old === $new)) {
        $out['skipped'] = 'unchanged';
        return $out;
    }

    if (!pg_short_link_redirects_ready()) {
        $out['skipped'] = 'schema';
        return $out;
    }

    $new_key = pg_short_link_key($new);
    $gone = array();

    foreach (pg_short_link_rows_named(array($new, $old, $from)) as $link) {
        if (pg_short_link_key($link['name']) === $new_key) {
            if (pg_short_link_yields_to_file($link, $file_id)) {
                $gone[] = (int) $link['id'];
                $out['removed']++;
            }
        } elseif (pg_short_link_is_file_rename($link)) {
            $gone[] = (int) $link['id'];
        }
    }

    if ($gone) {
        db("DELETE FROM short_links WHERE id IN (" . implode(', ', $gone) . ")");
    }

    if (!$public) {
        db("UPDATE short_links SET redirect_code = '0'
            WHERE (destination_type = 'file') AND (file_id = '$file_id') AND (tracking_code = '" . e(PG_SHORT_LINK_RENAMED_FILE) . "')");
    }

    if (!$redirect) {
        $out['skipped'] = 'off';
        return $out;
    }

    $problem = pg_short_link_rename_problem($old, $new);

    if ($problem !== '') {
        $out['skipped'] = $problem;
        return $out;
    }

    if (pg_short_link_old_name_taken($old, $from)) {
        $out['skipped'] = 'taken';
        return $out;
    }

    $out['added'] = pg_short_link_old_name_insert($from, 'file', $file_id, $code, $user_id, PG_SHORT_LINK_RENAMED_FILE);

    return $out;
}

/**
 * What a rename says about pg_short_link_file_renamed()'s answer.
 *
 * @param array  $result pg_short_link_file_renamed()
 * @param string $base   The site's base path (PATH)
 * @return array array('notes' => string[], 'warnings' => string[])
 */
function pg_short_link_file_renamed_messages($result, $base = '/')
{
    // The refusals read as a page's do.
    $out = pg_short_link_page_renamed_messages(array('removed' => 0, 'added' => false) + (array) $result, $base);
    $base = '/' . ltrim((string) $base, '/');
    $from = $base . (string) ($result['from'] ?? '');
    $to = $base . (string) ($result['to'] ?? '');

    if (!empty($result['removed'])) {
        $out['notes'][] = lang(array('string' => 'The redirect from {var:1} was removed: the file answers at that address itself now.', 'vars' => array($to)));
    }

    if (!empty($result['added'])) {
        $out['notes'][] = ((int) ($result['code'] ?? 0) === 301)
            ? lang(array('string' => 'The old address {var:1} now sends visitors to {var:2} (301).', 'vars' => array($from, $to)))
            : lang(array('string' => 'The old address {var:1} still opens the file, for those who may open it.', 'vars' => array($from)));
    }

    return $out;
}

/**
 * Whether a page, a file or a short link has the name a rename left.
 *
 * @param string $old  The name as it was stored
 * @param string $from The name as a link has it (pg_short_link_path_name())
 * @return bool
 */
function pg_short_link_old_name_taken($old, $from)
{
    $from_sql = "'" . implode("', '", array_map('e', array_values(array_unique(array(trim((string) $old), (string) $from))))) . "'";

    return ((int) db_value("SELECT COUNT(*) FROM page WHERE page_name IN ($from_sql)") > 0)
        || ((int) db_value("SELECT COUNT(*) FROM files WHERE name IN ($from_sql)") > 0)
        || ((int) db_value("SELECT COUNT(*) FROM short_links WHERE name IN ($from_sql)") > 0);
}

/**
 * Writes the permanent short link that keeps the old address of a renamed
 * page or file.
 *
 * @param string $from     The name as a link has it
 * @param string $type     'page' or 'file'
 * @param int    $id       The page's or the file's id
 * @param int    $code     The answer: 301, or 0 to show it at the old address
 * @param int    $user_id
 * @param string $tracking What the tracking code column holds
 * @return bool Whether the link was written
 */
function pg_short_link_old_name_insert($from, $type, $id, $code, $user_id, $tracking = '')
{
    $columns = array(
        "name = '" . e($from) . "'",
        "destination_type = '" . (($type === 'file') ? 'file' : 'page') . "'",
        (($type === 'file') ? 'file_id' : 'page_id') . " = '" . (int) $id . "'",
        "created_user_id = '" . (int) $user_id . "'",
        "created_timestamp = UNIX_TIMESTAMP()",
        "last_modified_user_id = '" . (int) $user_id . "'",
        "last_modified_timestamp = UNIX_TIMESTAMP()",
        "redirect_code = '" . (int) $code . "'",
        "is_pattern = '0'",
    );

    if ($tracking !== '') {
        $columns[] = "tracking_code = '" . e($tracking) . "'";
    }

    if (pg_short_link_modes_ready()) {
        $columns[] = "link_mode = 'permanent'";
    }

    db("INSERT INTO short_links SET " . implode(', ', $columns));

    if ((int) mysqli_insert_id(db::$con) <= 0) {
        return false;
    }

    log_activity(lang(array('string' => 'short link ({var:1}) was created', 'vars' => $from)), isset($_SESSION['sessionusername']) ? $_SESSION['sessionusername'] : '');

    return true;
}

/**
 * A short link a save of the languages wrote for an address prefix that is
 * served no more (pg_short_link_languages_apply()), or null for any other
 * link. No column marks such a link; it is told by its name and the form of
 * its target:
 *
 *   en   -> /       en/* -> /$1        302, the language is not served
 *   en   -> /eng/   en/* -> /eng/$1    301, the language has another prefix
 *
 * A link with another answer, target or name, or one that closes, is
 * somebody's own: a link changed by hand is left alone from then on.
 *
 * @param array  $link     name, destination_type, url, redirect_code, link_mode, expires_at
 * @param array  $prefixes The prefixes a target may lead to
 * @param string $base     The site's base path (PATH)
 * @return array|null array('name' => prefix, 'pattern' => bool, 'to' => prefix or '' for the site itself)
 */
function pg_short_link_language_own($link, $prefixes, $base = '/')
{
    if ((string) ($link['destination_type'] ?? '') !== 'url') {
        return null;
    }

    if (!in_array((string) ($link['link_mode'] ?? ''), array('', 'permanent'), true) || ((int) ($link['expires_at'] ?? 0) > 0)) {
        return null;
    }

    if (preg_match('#^([a-z]{2,8}(?:-[a-z]{2,4})?)(/\*)?$#D', (string) ($link['name'] ?? ''), $parts) !== 1) {
        return null;
    }

    $pattern = isset($parts[2]);
    $targets = array('');

    foreach ((array) $prefixes as $prefix) {
        $targets[] = (string) $prefix;
    }

    foreach (array_unique($targets) as $to) {
        $target = pg_short_link_language_target($to, $pattern, $base);

        if (((string) ($link['url'] ?? '') === $target['url']) && ((int) ($link['redirect_code'] ?? 0) === $target['redirect_code'])) {
            return array('name' => $parts[1], 'pattern' => $pattern, 'to' => $to);
        }
    }

    return null;
}

/**
 * Where the link of an old language address leads. A short link's /x is read
 * from the host's root, so the site's base path is part of it.
 *
 * @param string $to      The prefix the language has now, '' when it is not served
 * @param bool   $pattern Whether the link is the one for the addresses under the prefix
 * @param string $base    The site's base path (PATH)
 * @return array array('url' => string, 'redirect_code' => 301|302)
 */
function pg_short_link_language_target($to, $pattern, $base = '/')
{
    $base = rtrim('/' . ltrim((string) $base, '/'), '/') . '/';

    return array(
        'url' => $base . (($to !== '') ? $to . '/' : '') . ($pattern ? '$1' : ''),
        'redirect_code' => ($to !== '') ? 301 : 302,
    );
}

/**
 * What a save of the languages does to the short links of old language
 * addresses. Pure.
 *
 * A prefix served before and not after gets two links, one for the language's
 * home page and one for every address under it. The links written earlier
 * follow their language, so an old address never goes through a second one;
 * those whose own name is served again are deleted, since the router cuts a
 * served prefix before it looks a link up.
 *
 * @param array   $before prefix => language code, as served before the save
 * @param array   $after  prefix => language code, as served after it
 * @param array   $stored language code => the prefix it was saved with before
 * @param array[] $links  Short link rows
 * @param string  $base   The site's base path (PATH)
 * @return array 'delete' (rows), 'turn' (rows with their new url and
 *               redirect_code), 'add' (name, url, redirect_code)
 */
function pg_short_link_languages_plan($before, $after, $stored, $links, $base = '/')
{
    $plan = array('delete' => array(), 'turn' => array(), 'add' => array());

    if ($before === $after) {
        return $plan;
    }

    $prefix_of = array_flip($after);
    $prefixes = array_map('strval', array_merge(array_keys($before), array_keys($after)));

    // The addresses a language that is served again had before.
    $returned = array();

    foreach ($after as $prefix => $code) {
        if (!in_array($code, $before, true)) {
            $returned[strtolower((string) $code)] = (string) $prefix;

            if ((string) ($stored[$code] ?? '') !== '') {
                $returned[strtolower((string) $stored[$code])] = (string) $prefix;
            }
        }
    }

    // The names the software's links hold after the save.
    $held = array();

    foreach ((array) $links as $link) {
        $own = pg_short_link_language_own($link, $prefixes, $base);

        if ($own === null) {
            continue;
        }

        if (isset($after[$own['name']])) {
            $plan['delete'][] = $link;
            continue;
        }

        // A link in the recycle bin answers nobody.
        if (!empty($link['recycled'])) {
            continue;
        }

        $held[(string) $link['name']] = true;
        $to = $own['to'];

        if (isset($before[$own['name']])) {
            $to = (string) ($prefix_of[$before[$own['name']]] ?? '');
        } elseif (($to !== '') && isset($before[$to])) {
            $to = (string) ($prefix_of[$before[$to]] ?? '');
        } elseif (($to === '') && isset($returned[$own['name']])) {
            $to = $returned[$own['name']];
        }

        if ($to !== $own['to']) {
            $plan['turn'][] = pg_short_link_language_target($to, $own['pattern'], $base) + $link;
        }
    }

    foreach ($before as $prefix => $code) {
        if (isset($after[$prefix])) {
            continue;
        }

        foreach (array(false, true) as $pattern) {
            $name = $prefix . ($pattern ? '/*' : '');

            if (!isset($held[$name])) {
                $plan['add'][] = array('name' => $name) + pg_short_link_language_target((string) ($prefix_of[$code] ?? ''), $pattern, $base);
            }
        }
    }

    return $plan;
}

/**
 * Writes pg_short_link_languages_plan() once the languages are saved: the old
 * addresses of a language switched off, removed or given another prefix lead
 * on instead of answering 404. A name a page, a file or another short link
 * holds is left to it, and each link passes the checks of
 * pg_short_link_redirect_problem() with the prefixes served from now on.
 *
 * @param array $before  prefix => language code, as served before the save
 * @param array $after   prefix => language code, as served after it
 * @param array $stored  language code => the prefix it was saved with before
 * @param int   $user_id
 * @return array 'written' (links added or turned), 'removed' (links deleted),
 *               'skipped' (name, why: taken|problem, message)
 */
function pg_short_link_languages_apply($before, $after, $stored, $user_id = 0)
{
    $out = array('written' => array(), 'removed' => array(), 'skipped' => array());

    if (($before === $after) || !pg_short_link_redirects_ready()) {
        return $out;
    }

    $base = defined('PATH') ? PATH : '/';
    $host = defined('HOSTNAME_SETTING') ? HOSTNAME_SETTING : '';
    $modes = pg_short_link_modes_ready();
    $username = isset($_SESSION['sessionusername']) ? $_SESSION['sessionusername'] : '';

    $plan = pg_short_link_languages_plan($before, $after, $stored, pg_short_link_language_rows(), $base);

    foreach ($plan['delete'] as $link) {
        db("DELETE FROM short_links WHERE id = '" . (int) $link['id'] . "'");

        if (!empty($link['recycled'])) {
            db("DELETE FROM recycle_bin WHERE (item_type = 'short_link') AND (item_id = '" . (int) $link['id'] . "')");
            continue;
        }

        $out['removed'][] = $link;
        log_activity(lang(array('string' => 'short link ({var:1}) was deleted', 'vars' => $link['name'])), $username);
    }

    if (!$plan['turn'] && !$plan['add']) {
        return $out;
    }

    $prepared = pg_short_link_prepare(pg_short_link_redirect_links());

    // The links turned are checked against each other's new targets.
    foreach ($plan['turn'] as $link) {
        pg_short_link_prepared_put($prepared, $link);
    }

    foreach (array_merge($plan['turn'], $plan['add']) as $link) {
        $id = isset($link['id']) ? (int) $link['id'] : 0;
        $name = (string) $link['name'];
        $link = array('id' => $id, 'destination_type' => 'url') + $link;

        if (($id === 0) && pg_short_link_language_name_taken($name)) {
            $out['skipped'][] = array('name' => $name, 'why' => 'taken', 'message' => '');
            continue;
        }

        $problem = pg_short_link_redirect_problem($link, $prepared, $host, $base, $after);

        if ($problem !== null) {
            $out['skipped'][] = array('name' => $name, 'why' => 'problem', 'message' => $problem['message']);
            continue;
        }

        $columns = "url = '" . e($link['url']) . "',
            redirect_code = '" . (int) $link['redirect_code'] . "',
            last_modified_user_id = '" . (int) $user_id . "',
            last_modified_timestamp = UNIX_TIMESTAMP()";

        if ($id > 0) {
            db("UPDATE short_links SET " . $columns . " WHERE id = '" . $id . "'");
        } else {
            db("INSERT INTO short_links SET
                name = '" . e($name) . "',
                destination_type = 'url',
                is_pattern = '" . (pg_short_link_is_pattern($name) ? 1 : 0) . "',
                created_user_id = '" . (int) $user_id . "',
                created_timestamp = UNIX_TIMESTAMP(),
                " . ($modes ? "link_mode = 'permanent'," : '') . "
                " . $columns);

            $link['id'] = (int) mysqli_insert_id(db::$con);

            if ($link['id'] <= 0) {
                continue;
            }

            pg_short_link_prepared_put($prepared, $link);
            log_activity(lang(array('string' => 'short link ({var:1}) was created', 'vars' => $name)), $username);
        }

        $out['written'][] = $link;
    }

    return $out;
}

/**
 * The stored links pg_short_link_language_own() can tell, those in the
 * recycle bin included: only a link to an address that answers 301 or 302.
 *
 * @param array|null $names Only links with one of these names; null for all
 * @return array[]
 */
function pg_short_link_language_rows($names = null)
{
    if (!pg_short_link_redirects_ready() || (($names !== null) && !$names)) {
        return array();
    }

    $rows = db_items("SELECT id, name, destination_type, url, redirect_code"
        . (pg_short_link_modes_ready() ? ", link_mode, expires_at" : '')
        . (pg_schema_has('short_links', 'recycled') ? ", recycled" : '') . "
        FROM short_links
        WHERE (destination_type = 'url') AND (redirect_code IN (301, 302))"
        . (($names !== null) ? " AND (name IN ('" . implode("', '", array_map('e', $names)) . "'))" : '') . "
        ORDER BY id");

    return is_array($rows) ? $rows : array();
}

/**
 * Whether a page, a file or a short link holds the name of a link to add. A
 * pattern is tried only where nothing else answers, so only another short
 * link stands in its way.
 *
 * @param string $name
 * @return bool
 */
function pg_short_link_language_name_taken($name)
{
    if ((int) db_value("SELECT COUNT(*) FROM short_links WHERE name = '" . e($name) . "'") > 0) {
        return true;
    }

    if (pg_short_link_is_pattern($name)) {
        return false;
    }

    return ((int) db_value("SELECT COUNT(*) FROM page WHERE page_name = '" . e($name) . "'") > 0)
        || ((int) db_value("SELECT COUNT(*) FROM files WHERE name = '" . e($name) . "'") > 0);
}

/**
 * What a save says about pg_short_link_languages_apply()'s answer: the links
 * written, a line for each prefix, and those removed as notes, a link that
 * could not be written as a warning.
 *
 * @param array  $result pg_short_link_languages_apply()
 * @param string $base   The site's base path (PATH)
 * @return array array('notes' => string[], 'warnings' => string[])
 */
function pg_short_link_languages_messages($result, $base = '/')
{
    $out = array('notes' => array(), 'warnings' => array());
    $base = rtrim('/' . ltrim((string) $base, '/'), '/') . '/';
    $written = array();

    foreach ((array) ($result['written'] ?? array()) as $link) {
        $prefix = (string) preg_replace('#/\*$#', '', (string) $link['name']);
        $to = (string) preg_replace('#\$1$#', '', (string) $link['url']);
        $written[$prefix . ' ' . $to]['prefix'] = $prefix;
        $written[$prefix . ' ' . $to]['to'] = $to;
        $written[$prefix . ' ' . $to]['code'] = (int) $link['redirect_code'];
        $written[$prefix . ' ' . $to]['names'][] = (string) $link['name'];
    }

    foreach ($written as $line) {
        $out['notes'][] = lang(array('string' => 'The old addresses under {var:1} now send visitors to {var:2} ({var:3}). Short links: {var:4}', 'vars' => array($base . $line['prefix'] . '/', $line['to'], $line['code'], implode(', ', $line['names']))));
    }

    if (!empty($result['removed'])) {
        $out['notes'][] = lang(array('string' => 'These short links were removed, because a language answers at their addresses now: {var:1}', 'vars' => array(implode(', ', array_column($result['removed'], 'name')))));
    }

    foreach ((array) ($result['skipped'] ?? array()) as $skipped) {
        if ($skipped['why'] === 'taken') {
            $out['warnings'][] = lang(array('string' => 'The old address {var:1} does not send visitors on: another page, a file or a short link uses it now.', 'vars' => array($base . $skipped['name'])));
        } else {
            $out['warnings'][] = lang(array('string' => 'The old address {var:1} does not send visitors on: {var:2}', 'vars' => array($base . $skipped['name'], $skipped['message'])));
        }
    }

    return $out;
}

/**
 * The lines of a short link CSV file.
 *
 * Columns: the address (a name, a path or a full old address), where it sends
 * visitors and, optionally, the code (301 when empty). The separator is the
 * comma, semicolon or tab that splits the most lines into two or three cells
 * (pg_short_link_csv_separator()). The text is read as UTF-8
 * (pg_short_link_csv_text(): UTF-16 as Excel's "Unicode Text" writes it,
 * the set picked, or the site's own code page for bytes that are not UTF-8).
 * A first line
 * whose second cell holds no / is a heading (from,to, Eski adres;Yeni adres)
 * and is skipped, as are empty lines. The apostrophe pg_short_link_csv() puts
 * before a formula character is taken off again.
 *
 * Each line of the file is read on its own: no name or address may hold a
 * line break, so a quote left open (or closed after a backslash) spoils only
 * its own line instead of taking the lines after it into its cell, and a
 * line's number is its line in the file.
 *
 * The columns are from, to, code, a note (not read), mode and expiry
 * (pg_short_link_csv()); a file without the last two reads as permanent links.
 *
 * @param string      $bytes
 * @param string|null $heading Set to 'own' when the first line skipped as a heading carries the
 *                             list's own column names (pg_short_link_csv_heading_is_own()),
 *                             'other' when another first line was skipped, '' when none was
 * @param string      $encoding the character set a person picked, '' for none
 * @param array|null  $read     set to what was read (pg_csv_read_state()); no line comes back
 *                              when its error says the pick is refused
 * @return array[] array('line' => int, 'from' => string, 'to' => string, 'code' => string, 'mode' => string, 'expiry' => string)
 */
function pg_short_link_csv_rows($bytes, &$heading = null, $encoding = '', &$read = null)
{
    $heading = '';
    $bytes = str_replace(array("\r\n", "\r"), "\n", (string) pg_short_link_csv_text($bytes, $encoding, $read));
    $delimiter = pg_short_link_csv_separator($bytes);

    $cell = function ($cells, $index) {
        $text = isset($cells[$index]) ? trim((string) $cells[$index]) : '';

        return pg_csv_formula_unguard($text);
    };

    // A quote after a backslash is written in two ways, by the list's own
    // download and by pg_sheet_import_csv_line() for a workbook's sheet.
    $read_line = function ($text) use ($delimiter) {
        if (strpos($text, '\\"') === false) {
            return str_getcsv($text, $delimiter, '"', '\\');
        }

        require_once(PG_FUNCTIONS_DIR . '/includes/fn/csv_row_read.php');

        $handle = fopen('php://memory', 'w+');
        fwrite($handle, $text);
        rewind($handle);
        $cells = pg_csv_row_read($handle, $delimiter);
        fclose($handle);

        return is_array($cells) ? $cells : str_getcsv($text, $delimiter, '"', '\\');
    };

    $rows = array();
    $line = 0;
    $first = true;

    foreach (explode("\n", $bytes) as $text) {
        $line++;

        if (trim($text) === '') {
            continue;
        }

        $cells = $read_line($text);

        // Separators only: the row Excel writes for one whose cells were emptied.
        if (pg_csv_row_blank($cells)) {
            continue;
        }

        $row = array('line' => $line, 'from' => $cell($cells, 0), 'to' => $cell($cells, 1), 'code' => $cell($cells, 2),
            'mode' => $cell($cells, 4), 'expiry' => $cell($cells, 5));

        if ($first) {
            $first = false;

            if (strpos($row['to'], '/') === false) {
                $heading = pg_short_link_csv_heading_is_own($row) ? 'own' : 'other';
                continue;
            }
        }

        $rows[] = $row;
    }

    return $rows;
}

/**
 * Whether a first line skipped as a heading carries the list's own column
 * names (from, to and, when there, code, note, mode, expiry in any case), as
 * pg_short_link_csv() writes them: such a line is no data, so its skip is not
 * reported.
 *
 * @param array $row A pg_short_link_csv_rows() row
 * @return bool
 */
function pg_short_link_csv_heading_is_own($row)
{
    $names = array('from' => 'from', 'to' => 'to', 'code' => 'code', 'mode' => 'mode', 'expiry' => 'expiry');

    foreach ($names as $key => $name) {
        $value = strtolower((string) ($row[$key] ?? ''));

        if (($value !== $name) && (($value !== '') || in_array($key, array('from', 'to'), true))) {
            return false;
        }
    }

    return true;
}

/**
 * The expiry cell of a timed link in the CSV file: the site clock with
 * seconds and its UTC offset ('2026-12-31 18:00:00 +03:00'), which
 * pg_short_link_csv_expiry_read() reads back to the same second on any site.
 * Not pg_csv_export_time(): its day/month order and zone abbreviation follow
 * the exporting site's settings, which the importing site cannot know.
 *
 * @param int $timestamp
 * @return string
 */
function pg_short_link_csv_expiry_cell($timestamp)
{
    return date('Y-m-d H:i:s P', (int) $timestamp);
}

/**
 * The time an expiry cell names: a year-month-day date and a time with or
 * without seconds, then optionally a UTC offset (+03:00, +0300, +03, Z);
 * without one the time is read on the site clock. False when the cell cannot
 * be read as such a time.
 *
 * @param string $text
 * @return int|false
 */
function pg_short_link_csv_expiry_read($text)
{
    $pattern = '/^(\d{4})-(\d{1,2})-(\d{1,2})[ T](\d{1,2}):(\d{2})(?::(\d{2}))?\s*(Z|[+-]\d{2}(?::?\d{2})?)?$/i';

    if (preg_match($pattern, trim((string) $text), $match) !== 1) {
        return false;
    }

    $hour = (int) $match[4];
    $minute = (int) $match[5];
    $second = (int) ($match[6] ?? 0);

    if (!checkdate((int) $match[2], (int) $match[3], (int) $match[1]) || ($hour > 23) || ($minute > 59) || ($second > 59)) {
        return false;
    }

    $zone = (string) ($match[7] ?? '');

    if ($zone === '') {
        $time = mktime($hour, $minute, $second, (int) $match[2], (int) $match[3], (int) $match[1]);

        return ($time === false) ? false : (int) $time;
    }

    $offset = 0;

    if (strtoupper($zone) !== 'Z') {
        $digits = str_replace(':', '', substr($zone, 1));
        $offset_hours = (int) substr($digits, 0, 2);
        $offset_minutes = (strlen($digits) > 2) ? (int) substr($digits, 2, 2) : 0;

        if (($offset_hours > 14) || ($offset_minutes > 59)) {
            return false;
        }

        $offset = (($offset_hours * 3600) + ($offset_minutes * 60)) * (($zone[0] === '-') ? -1 : 1);
    }

    return (int) gmmktime($hour, $minute, $second, (int) $match[2], (int) $match[3], (int) $match[1]) - $offset;
}

/**
 * A CSV file's bytes as UTF-8 text without a byte order mark
 * (pg_csv_bytes_utf8()). UTF-16 is what Excel's "Unicode Text" writes (FF FE,
 * little-endian, tab-separated); without a mark it is told by its NUL bytes,
 * which text in any set that can be picked does not have, so it is read as
 * one with its mark. Without a pick, the UTF-8 lines of a file saved in both
 * (an export with lines added in an editor that writes the code page) keep
 * their letters.
 *
 * @param string     $bytes
 * @param string     $encoding the character set a person picked, '' for none
 * @param array|null $read     set to what was read (pg_csv_read_state())
 * @return string|null null when the pick is refused
 */
function pg_short_link_csv_text($bytes, $encoding = '', &$read = null)
{
    $bytes = (string) $bytes;

    if ((pg_csv_utf16_mark_encoding($bytes) === '') && (strpos($bytes, "\0") !== false)) {
        // ASCII in UTF-16LE puts the NUL after each letter, in UTF-16BE before.
        $sample = substr($bytes, 0, 4096);
        $odd = 0;
        $even = 0;

        for ($at = 0, $length = strlen($sample); $at < $length; $at++) {
            if ($sample[$at] === "\0") {
                if ($at % 2) {
                    $odd++;
                } else {
                    $even++;
                }
            }
        }

        $bytes = (($odd >= $even) ? "\xFF\xFE" : "\xFE\xFF") . $bytes;
    }

    return pg_csv_bytes_utf8($bytes, $encoding, $read);
}

/**
 * The separator of a short link CSV file: of the comma, the semicolon and the
 * tab, the one that splits the most of its first lines into two cells or more
 * (from, to, code and any columns of notes after them), the comma first when
 * they split as many. A comma inside one address of a semicolon file (a name
 * may hold one) no longer makes the whole file read as comma-separated, nor
 * does one in a column of notes.
 *
 * @param string $text UTF-8, lines ending in \n
 * @return string
 */
function pg_short_link_csv_separator($text)
{
    $lines = array();

    foreach (explode("\n", (string) $text) as $line) {
        if (trim($line) !== '') {
            $lines[] = $line;
        }

        if (count($lines) >= 20) {
            break;
        }
    }

    $best = ',';
    $best_score = -1;

    foreach (array(',', ';', "\t") as $candidate) {
        $score = 0;

        foreach ($lines as $line) {
            $cells = count(str_getcsv($line, $candidate, '"', '\\'));

            if ($cells >= 2) {
                $score++;
            }
        }

        if ($score > $best_score) {
            $best = $candidate;
            $best_score = $score;
        }
    }

    return $best;
}

/**
 * Where a link leads, as the CSV file writes it: the address of a URL link as
 * it was entered, a page, product group, product or file as its path from the
 * site's root (a page with the link's tracking code). '' when the
 * destination is gone.
 *
 * @param array  $link A short_links row with page_name, the catalog address names and file_name
 * @param string $base The site's base path (PATH)
 * @return string
 */
function pg_short_link_csv_target($link, $base = '/')
{
    $base = '/' . ltrim((string) $base, '/');
    $type = (string) $link['destination_type'];

    if ($type === 'url') {
        return (string) $link['url'];
    }

    // A destination in the Recycle Bin is written under its own name, the
    // one it takes back on restore, never the parked pgbin_ address.
    $original = pg_short_link_binned_original($link);

    if ($type === 'file') {
        if ($original !== '') {
            return $base . $original;
        }

        return ((string) ($link['file_name'] ?? '') === '') ? '' : $base . $link['file_name'];
    }

    if ((string) ($link['page_name'] ?? '') === '') {
        return '';
    }

    $target = $base . (($original !== '') ? $original : $link['page_name']);

    if (($type === 'product_group') && ((string) ($link['product_group_address_name'] ?? '') !== '')) {
        $target .= '/' . $link['product_group_address_name'];
    }

    if (($type === 'product') && ((string) ($link['product_address_name'] ?? '') !== '')) {
        $target .= '/' . $link['product_address_name'];
    }

    if ((string) ($link['tracking_code'] ?? '') !== '') {
        $target .= '?t=' . rawurlencode((string) $link['tracking_code']);
    }

    return $target;
}

/**
 * The named links the CSV file writes, as rows for pg_short_link_csv(): the
 * destination's page, catalog and file names joined, and the mode columns
 * once they exist. view_short_links.php?export=csv reads the live ones,
 * pg_short_link_import() the ones a line of the file names.
 *
 * @param string $condition SQL the rows also meet ('' for every named link)
 * @return array[]
 */
function pg_short_link_csv_links($condition = '')
{
    return db_items(
        "SELECT
            short_links.id,
            short_links.name,
            short_links.destination_type,
            short_links.url,
            short_links.tracking_code,
            short_links.page_id,
            short_links.file_id,
            " . (pg_short_link_redirects_ready() ? "short_links.redirect_code," : "") . "
            " . (pg_short_link_modes_ready() ? "short_links.link_mode, short_links.expires_at, short_links.used_at," : "") . "
            page.page_name,
            product_groups.address_name AS product_group_address_name,
            products.address_name AS product_address_name,
            files.name AS file_name
        FROM short_links
        LEFT JOIN page ON short_links.page_id = page.page_id
        LEFT JOIN product_groups ON short_links.product_group_id = product_groups.id
        LEFT JOIN products ON short_links.product_id = products.id
        LEFT JOIN files ON short_links.file_id = files.id
        WHERE short_links.name <> '' AND short_links.destination_type <> 'workspace_guest'"
        . (((string) $condition !== '') ? " AND " . $condition : "") . "
        ORDER BY short_links.name");
}

/**
 * Links as a CSV file: a heading line (from,to,code,note,mode,expiry), then
 * one line per open link (an expired or used one is left out), the address as
 * a path from the site's root, an empty note, the mode (permanent or timed)
 * and a timed link's expiry (pg_short_link_csv_expiry_cell()). A one-time link
 * has no name (its address is a token kept only as a hash), so it is never
 * among the rows. Every cell but the code is quoted, a cell that starts with
 * a formula character gets an apostrophe in front (csv_cell()), and the byte
 * order mark lets a spreadsheet read the file as UTF-8.
 *
 * @param array[] $links Rows for pg_short_link_csv_target(), with name, redirect_code and, when the columns exist, link_mode, expires_at and used_at
 * @param string  $base  The site's base path (PATH)
 * @return string
 */
function pg_short_link_csv($links, $base = '/')
{
    $base = '/' . ltrim((string) $base, '/');
    $lines = array('from,to,code,note,mode,expiry');
    $now = time();

    foreach ((array) $links as $link) {
        // A closed link (an expired timed one, a used one-time one) is left
        // out: it no longer leads anywhere, and an import skips a past expiry.
        if (((int) ($link['expires_at'] ?? 0) > 0) && ((int) $link['expires_at'] <= $now)) {
            continue;
        }

        if ((($link['link_mode'] ?? '') === 'once') && ((int) ($link['used_at'] ?? 0) > 0)) {
            continue;
        }

        $expires = (int) ($link['expires_at'] ?? 0);
        $mode = ($expires > 0) ? 'timed' : 'permanent';

        $lines[] = '"' . csv_cell($base . $link['name']) . '","' . csv_cell(pg_short_link_csv_target($link, $base)) . '",' . (isset($link['redirect_code']) ? (int) $link['redirect_code'] : 0)
            . ',"","' . csv_cell($mode) . '","' . csv_cell(($expires > 0) ? pg_short_link_csv_expiry_cell($expires) : '') . '"';
    }

    return "\xEF\xBB\xBF" . implode("\r\n", $lines) . "\r\n";
}

/**
 * The mode and expiry cells of an import line, read: the time the link
 * closes (0 for a permanent link) or the line rule they break. An empty mode
 * is permanent, or timed when the line has an expiry. A one-time link is
 * refused: its address is a token made when it is saved, which no file can
 * name.
 *
 * @param string $mode
 * @param string $expiry
 * @return array array('expires' => int, 'problem' => string)
 */
function pg_short_link_import_mode($mode, $expiry)
{
    $mode = strtolower(trim((string) $mode));
    $expiry = trim((string) $expiry);
    $read = array('expires' => 0, 'problem' => '');

    if ($mode === '') {
        $mode = ($expiry === '') ? 'permanent' : 'timed';
    }

    if ($mode === 'once') {
        $read['problem'] = lang('A one-time link gets a generated address that a file cannot carry, so it cannot be imported.');
    } elseif (!in_array($mode, array('permanent', 'timed'), true)) {
        $read['problem'] = lang('The mode must be permanent or timed; an empty mode is permanent.');
    } elseif (($mode === 'permanent') && ($expiry !== '')) {
        $read['problem'] = lang('A permanent link has no expiry; leave the expiry empty or write timed as the mode.');
    } elseif (($mode === 'timed') && ($expiry === '')) {
        $read['problem'] = lang('A timed link needs an expiry.');
    } elseif ($mode === 'timed') {
        $expires = pg_short_link_csv_expiry_read($expiry);

        if (($expires === false) || ($expires <= 0)) {
            $read['problem'] = lang('The expiry cannot be read; write it as 2026-12-31 18:00 (the site clock) or 2026-12-31 18:00:00 +03:00.');
        } else {
            $read['expires'] = $expires;
        }
    }

    return $read;
}

/**
 * What one line of an import does, by the checks that need no database: the
 * name rule, the address a link can send visitors to, the code, the mode and
 * expiry, a name an earlier line of the file used, and the stored link that
 * has the name. A line whose expiry has passed is 'expired': skipped, and
 * counted apart. 'add' still has the name availability and the loop checks
 * before it is saved, 'update' the loop checks.
 *
 * @param array      $row          pg_short_link_csv_rows()
 * @param array|null $existing     The live link with the line's name (pg_short_link_key()), with url, redirect_code
 *                                 and, when known, expires_at; a link to a page, product or file with csv_target,
 *                                 its pg_short_link_csv_target()
 * @param int        $earlier_line The line of the file that already used the name, 0 when none did
 * @param bool       $replace
 * @param int|null   $now          The time a past expiry is told by (tests); null for now
 * @return array array('action' => 'add'|'update'|'skip'|'expired'|'error', 'name' => string, 'url' => string, 'code' => int,
 *               'expires' => int (0 for a permanent link), 'mode_given' => bool, 'message' => string)
 */
function pg_short_link_import_line($row, $existing, $earlier_line, $replace, $now = null)
{
    $name = pg_short_link_name_from_address($row['from']);
    $url = trim((string) $row['to']);
    $code = ((string) $row['code'] === '') ? '301' : (string) $row['code'];
    $mode = pg_short_link_import_mode((string) ($row['mode'] ?? ''), (string) ($row['expiry'] ?? ''));
    // A line with neither cell (a file written before the columns) adds a
    // permanent link and leaves the mode of a link it changes as it is.
    $mode_given = ((trim((string) ($row['mode'] ?? '')) !== '') || (trim((string) ($row['expiry'] ?? '')) !== ''));
    $plan = array('action' => 'error', 'name' => $name, 'url' => $url, 'code' => (int) $code, 'expires' => $mode['expires'], 'mode_given' => $mode_given, 'message' => '');

    $problem = pg_short_link_name_problem($name);

    if ($problem === '') {
        $problem = pg_short_link_url_problem($url);
    }

    if (($problem === '') && ((preg_match('/^\d+$/', $code) !== 1) || !in_array((int) $code, pg_short_link_answer_codes(), true))) {
        $problem = lang('The code must be 301, 302 or 0; an empty code is 301.');
    }

    if ($problem === '') {
        $problem = $mode['problem'];
    }

    // A link that would be closed already is not brought back; it takes no
    // name, so a later line of the file may use it.
    if (($problem === '') && ($mode['expires'] > 0) && ($mode['expires'] <= (($now === null) ? time() : (int) $now))) {
        $plan['action'] = 'expired';

        return $plan;
    }

    // Two lines with one name (an old address with two query strings is
    // one name) would save the second over the first.
    if (($problem === '') && ((int) $earlier_line > 0)) {
        $problem = lang(array('string' => 'Line {var:1} of the file has the same name; a name can be used once in a file.', 'vars' => array((int) $earlier_line)));
    }

    if ($problem !== '') {
        $plan['message'] = $problem;

        return $plan;
    }

    if ($existing === null) {
        $plan['action'] = 'add';

        return $plan;
    }

    if (!$replace) {
        $plan['action'] = 'skip';

        return $plan;
    }

    // The expiry the link has; one not read from the database, or a line
    // without the mode columns, changes nothing by its mode.
    $same_expiry = !$mode_given || ($mode['expires'] === (int) ($existing['expires_at'] ?? $mode['expires']));

    if ((string) $existing['destination_type'] !== 'url') {
        // The line the list's export wrote for the link (csv_target, filled
        // by pg_short_link_import()) changes nothing, so it is no error.
        if (isset($existing['csv_target']) && ($url === (string) $existing['csv_target']) && $same_expiry
            && (pg_short_link_answer_for((int) $code, $name) === (int) ($existing['redirect_code'] ?? -1))) {
            $plan['action'] = 'skip';

            return $plan;
        }

        $plan['message'] = lang('A short link to a page, product or file has this name; it is changed on its own screen.');

        return $plan;
    }

    // The address, answer and expiry the link has: nothing to write, and no
    // "changed" for a file imported again.
    if (($url === (string) $existing['url']) && $same_expiry
        && (pg_short_link_answer_for((int) $code, $name) === (int) ($existing['redirect_code'] ?? -1))) {
        $plan['action'] = 'skip';

        return $plan;
    }

    $plan['action'] = 'update';

    return $plan;
}

/**
 * Adds the lines of a CSV file as short links to addresses.
 *
 * Each line is checked the way a link saved on its own screen is: the name
 * rule, a name no page, file, folder or other link holds, an address a link
 * can send visitors to, and the loop checks, against the links already there
 * and the ones added by the lines before it, so a file may chain its own
 * addresses but cannot close a loop. A line whose name a short link already
 * has is skipped, or, with $replace, gives that link its new address and code
 * (and its mode and expiry when the line has them) when it is a link to an
 * address (one that has them already is skipped); a link that shows a page,
 * product or file is never turned into one. A name an earlier line of the
 * file used is a line error, so no line is saved over another
 * (pg_short_link_import_line()). A line whose expiry has passed is skipped
 * and counted as expired.
 *
 * @param array[] $rows    pg_short_link_csv_rows()
 * @param bool    $replace
 * @param int     $user_id
 * @return array array('added' => int, 'updated' => int, 'skipped' => int, 'expired' => int (lines whose expiry has passed),
 *               'errors' => array of array('line' => int, 'message' => string))
 */
function pg_short_link_import($rows, $replace, $user_id = 0)
{
    $summary = array('added' => 0, 'updated' => 0, 'skipped' => 0, 'expired' => 0, 'errors' => array());

    // The answer and the pattern flag have no column before 11.0.12; the
    // import screen does not open then.
    if (!pg_short_link_redirects_ready()) {
        return $summary;
    }

    $prepared = pg_short_link_prepare(pg_short_link_redirect_links());
    $by_key = array();

    // "A short link has this name" is the database's answer (pg_short_link_key()),
    // the one check_name_availability() and the router give: under
    // utf8mb4_unicode_ci "kilif" is not "kılıf", "swieta" is "święta".
    foreach ($prepared['by_id'] as $link) {
        $by_key[pg_short_link_key($link['name'])] = $link;
    }

    pg_short_link_keys(array_map(function ($row) {
        return pg_short_link_name_from_address($row['from']);
    }, array_values((array) $rows)));

    $modes = pg_short_link_modes_ready();

    // With Replace, a line the list's export wrote for a link to a page,
    // product or file is told from one that would change it by the address
    // the export writes for that link, and any line by the expiry the link
    // has.
    if ($replace) {
        $row_keys = array();

        foreach ((array) $rows as $row) {
            $row_keys[pg_short_link_key(pg_short_link_name_from_address($row['from']))] = true;
        }

        $target_ids = array();

        foreach ($by_key as $key => $link) {
            if (isset($row_keys[$key]) && ($modes || ((string) $link['destination_type'] !== 'url'))) {
                $target_ids[(int) $link['id']] = $key;
            }
        }

        if ($target_ids) {
            foreach (pg_short_link_csv_links("short_links.id IN ('" . implode("','", array_keys($target_ids)) . "')") as $link) {
                if (isset($target_ids[(int) $link['id']])) {
                    $key = $target_ids[(int) $link['id']];

                    if ((string) $link['destination_type'] !== 'url') {
                        $by_key[$key]['csv_target'] = pg_short_link_csv_target($link, defined('PATH') ? PATH : '/');
                    }

                    if ($modes) {
                        $by_key[$key]['expires_at'] = (int) $link['expires_at'];
                    }
                }
            }
        }
    }

    // The line that saved or kept each name, by its key.
    $used_by = array();

    foreach ((array) $rows as $row) {
        $line = (int) $row['line'];
        $key = pg_short_link_key(pg_short_link_name_from_address($row['from']));
        $plan = pg_short_link_import_line($row, isset($by_key[$key]) ? $by_key[$key] : null, isset($used_by[$key]) ? $used_by[$key] : 0, $replace);
        $name = $plan['name'];
        $url = $plan['url'];
        $existing = ($plan['action'] === 'update') ? $by_key[$key] : null;
        $problem = $plan['message'];

        if ($plan['action'] === 'skip') {
            $summary['skipped']++;
            continue;
        }

        if ($plan['action'] === 'expired') {
            $summary['expired']++;
            continue;
        }

        if (($plan['action'] === 'add') && (check_name_availability(array('name' => $name)) == false)) {
            $problem = lang('The name that you entered is already in use, so please enter a different name.');
        }

        $link = array('id' => ($existing !== null) ? (int) $existing['id'] : 0, 'name' => $name, 'destination_type' => 'url', 'url' => $url);

        if ($problem === '') {
            $answer = pg_short_link_redirect_columns($link, $plan['code'], 0, $prepared);

            if ($answer['problem'] !== null) {
                $problem = $answer['problem']['message'];
            }
        }

        if ($problem !== '') {
            $summary['errors'][] = array('line' => $line, 'message' => $problem);
            continue;
        }

        $columns = "url = '" . escape($url) . "',
            redirect_code = '" . (int) $answer['columns']['redirect_code'] . "',
            is_pattern = '" . (int) $answer['columns']['is_pattern'] . "',
            last_modified_user_id = '" . (int) $user_id . "',
            last_modified_timestamp = UNIX_TIMESTAMP()";

        // The mode columns come with 2026.4.5, before the answer columns
        // this import needs (11.0.12), so a site that imports has them.
        if ($modes && (($existing === null) || $plan['mode_given'])) {
            $columns .= ",
            link_mode = '" . (($plan['expires'] > 0) ? 'timed' : 'permanent') . "',
            expires_at = '" . (int) $plan['expires'] . "'";
        }

        if ($existing !== null) {
            db("UPDATE short_links SET " . $columns . " WHERE id = '" . (int) $existing['id'] . "'");
            $was = pg_audit_as_brought(true);
            pg_audit('update', 'short_link', (int) $existing['id'], array('url' => (string) $existing['url']), array('url' => (string) $url), $name);
            pg_audit_as_brought($was);
            $summary['updated']++;
        } else {
            db("INSERT INTO short_links SET
                name = '" . escape($name) . "',
                destination_type = 'url',
                created_user_id = '" . (int) $user_id . "',
                created_timestamp = UNIX_TIMESTAMP(),
                " . $columns);

            $link['id'] = (int) mysqli_insert_id(db::$con);
            pg_audit_brought('short_links', array($link['id']));
            $summary['added']++;
        }

        $link['redirect_code'] = (int) $answer['columns']['redirect_code'];
        $link['expires_at'] = ($plan['mode_given'] || ($existing === null)) ? (int) $plan['expires'] : (int) ($existing['expires_at'] ?? 0);
        pg_short_link_prepared_put($prepared, $link);
        $by_key[$key] = $link;
        $used_by[$key] = $line;
    }

    return $summary;
}
