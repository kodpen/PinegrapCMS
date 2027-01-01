<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The one answer to "did this request reach the visitor over HTTPS" when TLS
 * ends before PHP: a CDN, reverse proxy, load balancer, ingress or tunnel
 * talks plain HTTP to this server and the only evidence is a forwarded
 * header. Two questions, kept apart because their callers differ:
 *
 *   pg_forwarded_https()    what the headers claim (the parser);
 *   pg_https_peer_trusted() whether the peer that sent them may be believed.
 *
 * Secure Mode, the file server and the System Status check ask both: a
 * forged claim from an unknown peer must not redirect the site or pass the
 * Secure Mode guard. The cookie Secure flag and the page cache key ask only
 * the parser: a false https claim affects only the request that made it (a
 * Secure cookie its browser drops, a cache copy drawn for it alone), and a
 * true claim from a peer not yet listed must still give a cookie that sticks.
 *
 * The request's address is read here too (pg_request_uri_from_server()):
 * which server headers name it is the same kind of trust question. It comes
 * back in UTF-8 (pg_request_uri_utf8()): IIS hands the path over in the
 * server's ANSI code page.
 *
 * Whether the visitor's browser keeps cookies at all is read here as well
 * (pg_request_sent_no_cookies()), and whether the server can keep a session
 * (pg_session_store_failed()), with the sentence a request without a session
 * is refused with (pg_session_refusal_message(), pg_session_refusal_page()).
 *
 * So is the check of an address a visitor is sent back to
 * (pg_safe_redirect_path()), which the router asks without functions.php.
 *
 * And whether a post comes from a page of the host it was sent to
 * (pg_request_same_origin()).
 *
 * Loaded by functions.php, and on its own by get_file.php, router.php, the
 * router's page cache module, form_values.php and prototype.php, which read
 * the request before functions.php. The peer check requires
 * waf.php for the address matching and the Cloudflare ranges, when it is
 * asked and the firewall is not loaded yet (a script that loads functions.php
 * without init.php); that file is guarded and only defines. The parser needs
 * nothing. The session's own cookie and mark (session_install.php) and the
 * sign-in cookie (sign_in_cookie.php) come along with this file: every one of
 * these entry points asks for the session or for who is signed in.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/session_install.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/sign_in_cookie.php');

/**
 * Whether a proxy in front says the visitor's connection is HTTPS. One
 * recognised header saying so is enough: an inner proxy may rewrite
 * X-Forwarded-Proto to http while CF-Visitor still carries the visitor's
 * https (Cloudflare Flexible to nginx on port 80), and that request is https.
 *
 * Headers, each with the value that means https:
 *   X-Forwarded-Proto  "https" as the FIRST value; a chain lists one value
 *                      per hop ("https, http") and the left-most is the
 *                      visitor's. Also sent by Cloudflare.
 *   Forwarded          RFC 7239, proto=https (quoted or not) in the FIRST
 *                      element; like X-Forwarded-Proto it lists one element
 *                      per hop, and an https leg between two proxies is not
 *                      the visitor's connection.
 *   X-Forwarded-Ssl    "on" (older nginx, AWS ELB).
 *   Front-End-Https    "on" (Microsoft ISA/TMG, IIS ARR).
 *   X-ARR-SSL          any value: IIS ARR sets it only on an HTTPS front
 *                      connection, with the certificate's details.
 *   CF-Visitor         {"scheme":"https"} (Cloudflare).
 *   X-Forwarded-Port   443: some proxies rewrite the port, not the scheme.
 *
 * A header a proxy sets to one value (X-Forwarded-Ssl, Front-End-Https,
 * X-Forwarded-Port) arrives as a list when a second hop sets it again, as
 * the web server joins repeated headers with a comma ("on, on", "443, 80"):
 * its first value is read, the visitor's, as in X-Forwarded-Proto.
 *
 * Pure: reads only the array it is given, so the matrix is testable.
 *
 * @param array $server $_SERVER, or an array shaped like it
 * @return bool
 */
function pg_forwarded_https($server)
{
    return (pg_forwarded_https_header($server) !== '');
}

/**
 * The name of the first header, in pg_forwarded_https()'s reading order,
 * that says the visitor's connection is HTTPS, or '' when none does. The
 * Secure Mode test page names it, so the name it shows is the parser's own
 * answer rather than a second reading of the headers.
 *
 * Pure.
 *
 * @param array $server $_SERVER, or an array shaped like it
 * @return string
 */
function pg_forwarded_https_header($server)
{
    if (!is_array($server)) {
        return '';
    }

    $header = function ($name) use ($server) {
        return (isset($server[$name]) && is_scalar($server[$name])) ? strtolower(trim((string) $server[$name])) : '';
    };

    // The left-most value of a comma-separated list: the visitor's hop.
    $first = function ($name) use ($header) {
        $values = explode(',', $header($name));

        return trim($values[0]);
    };

    if ($first('HTTP_X_FORWARDED_PROTO') === 'https') {
        return 'X-Forwarded-Proto';
    }

    if (pg_forwarded_first_hop_https($header('HTTP_FORWARDED'))) {
        return 'Forwarded';
    }

    if ($first('HTTP_X_FORWARDED_SSL') === 'on') {
        return 'X-Forwarded-Ssl';
    }

    if ($first('HTTP_FRONT_END_HTTPS') === 'on') {
        return 'Front-End-Https';
    }

    if ($header('HTTP_X_ARR_SSL') !== '') {
        return 'X-ARR-SSL';
    }

    if (strpos($header('HTTP_CF_VISITOR'), '"scheme":"https"') !== false) {
        return 'CF-Visitor';
    }

    return ($first('HTTP_X_FORWARDED_PORT') === '443') ? 'X-Forwarded-Port' : '';
}

/**
 * Whether the first element of a Forwarded header (RFC 7239), the visitor's
 * hop, carries proto=https. Elements are comma-separated; a quoted value
 * (an IPv6 address with its port) may hold any character but a quote.
 *
 * Pure.
 *
 * @param string $value the header's value, lower-cased
 * @return bool
 */
function pg_forwarded_first_hop_https($value)
{
    if (!preg_match('/^(?:[^,"]|"[^"]*")*/', (string) $value, $hop)) {
        return false;
    }

    return (bool) preg_match('/(?:^|;)\s*proto\s*=\s*(?:https|"https")\s*(?:;|$)/', $hop[0]);
}

/**
 * Whether the peer that sent the forwarded headers is one whose word on the
 * scheme counts. The headers are set by whoever connects to this server, so
 * they are believed only from:
 *
 *   - any peer, when TRUST_PROXY_SSL_HEADERS is true in data/config.php
 *     (the file-level override for an origin reachable from the proxy alone);
 *   - a peer covered by Settings > Firewall > Trusted Proxies, the same list
 *     the firewall reads the visitor's address with, whether or not the
 *     firewall is on;
 *   - a Cloudflare edge address, which the firewall recognises by itself.
 *
 * A loopback or private peer is not trusted on its own: shared hosts and
 * container networks share those addresses, so a local tunnel or proxy is
 * listed by the operator.
 *
 * @param string    $remote      REMOTE_ADDR
 * @param string    $trusted_raw the Trusted Proxies list as stored
 *                               (config.waf_trusted_proxies)
 * @param bool|null $override    null reads TRUST_PROXY_SSL_HEADERS; a bool
 *                               stands in for it (tests)
 * @return bool
 */
function pg_https_peer_trusted($remote, $trusted_raw, $override = null)
{
    if ($override === null) {
        $override = (defined('TRUST_PROXY_SSL_HEADERS') && TRUST_PROXY_SSL_HEADERS === true);
    }

    if ($override) {
        return true;
    }

    // Every request through router.php or init.php has the firewall loaded
    // before this is asked; a script without it gets the same functions.
    if (!function_exists('waf_proxy_ranges')) {
        require_once(PG_FUNCTIONS_DIR . '/waf.php');
    }

    $remote = trim((string) $remote);

    if (($remote === '') || !waf_is_ip($remote)) {
        return false;
    }

    $ranges = waf_proxy_ranges((string) $trusted_raw);

    if ($ranges && waf_ip_in_any($remote, $ranges)) {
        return true;
    }

    return waf_ip_in_any($remote, waf_cloudflare_ranges());
}

/**
 * What the Firewall screen offers to list under Trusted Proxies for the peer
 * that sent an https claim this server does not trust yet, so Secure Mode can
 * be turned on in one step. The peer's own address, never its network:
 *
 *   loopback  both 127.0.0.1 and ::1, since a local tunnel or TLS proxy on
 *             this host may connect over either family, and the peer's own
 *             address when it is another loopback one (127.0.0.53);
 *   private   that one address (10/8, 172.16/12, 192.168/16, a ULA); a proxy
 *             that moves within its network is listed by hand;
 *   public    nothing: a CDN or load balancer is listed with all of its
 *             published ranges first (Cloudflare is recognised on its own);
 *   other     nothing: link-local and reserved addresses are listed by hand.
 *
 * An IPv4 peer handed over as ::ffff:a.b.c.d is offered as a.b.c.d, the form
 * the firewall matches it in. Pure: no list is read.
 *
 * @param string $remote REMOTE_ADDR
 * @return array kind ('loopback', 'private', 'public', 'other', '' for no
 *               address) and entries (the addresses to add, possibly none)
 */
function pg_https_peer_offer($remote)
{
    $remote = trim((string) $remote);

    if (preg_match('/^::ffff:(\d{1,3}(?:\.\d{1,3}){3})$/i', $remote, $mapped)) {
        $remote = $mapped[1];
    }

    if (($remote === '') || (filter_var($remote, FILTER_VALIDATE_IP) === false)) {
        return array('kind' => '', 'entries' => array());
    }

    $packed = @inet_pton($remote);

    $loopback = (strpos($remote, ':') === false)
        ? (strpos($remote, '127.') === 0)
        : ($packed === str_repeat("\0", 15) . "\x01");

    if ($loopback) {
        $entries = array('127.0.0.1', '::1');

        // Another loopback address (127.0.0.53, 127.0.1.1) is covered by
        // neither, and the save checks the peer against the list it offers.
        if (!in_array(@inet_ntop($packed), $entries, true)) {
            $entries[] = $remote;
        }

        return array('kind' => 'loopback', 'entries' => $entries);
    }

    if (filter_var($remote, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE) === false) {
        return array('kind' => 'private', 'entries' => array($remote));
    }

    if (filter_var($remote, FILTER_VALIDATE_IP, FILTER_FLAG_NO_RES_RANGE) === false) {
        return array('kind' => 'other', 'entries' => array());
    }

    return array('kind' => 'public', 'entries' => array());
}

/**
 * The request's address (path and query string) as the visitor asked for
 * it. X-Rewrite-URL is read only for the shape ISAPI_Rewrite leaves: IIS,
 * a header that is not empty, and a REQUEST_URI whose path is the running
 * script itself (SCRIPT_NAME, compared without case), the rewritten target,
 * while the header holds the pretty address. The IIS URL Rewrite module,
 * which the product's web.config uses, leaves the pretty address in
 * REQUEST_URI, and on any other server nothing sets the header but the
 * client: there it would replace the address the router serves and the
 * firewall checks. Without REQUEST_URI (IIS with no rewriting) the address
 * is PHP_SELF with the query string.
 *
 * Pure: reads only the array it is given. Loaded on its own by router.php,
 * get_file.php and prototype.php, which read the address before
 * functions.php.
 *
 * @param array $server $_SERVER, or an array shaped like it
 * @return string
 */
function pg_request_uri_from_server($server)
{
    if (pg_request_uri_rewrite_header_counts($server)) {
        return pg_request_uri_utf8((string) $server['HTTP_X_REWRITE_URL']);
    }

    if (isset($server['REQUEST_URI'])) {
        return pg_request_uri_utf8((string) $server['REQUEST_URI']);
    }

    $self = isset($server['PHP_SELF']) ? (string) $server['PHP_SELF'] : '';

    return pg_request_uri_utf8((isset($server['QUERY_STRING']) && ((string) $server['QUERY_STRING'] !== '')) ? $self . '?' . $server['QUERY_STRING'] : $self);
}

/**
 * The query string a rewrite dropped on its way to the router, or '' when
 * none was. nginx's try_files hands the request to its last address without
 * the query unless the rule names $args, and the rules this software gave
 * out before 2026.11.0 did not: PHP then sees an empty QUERY_STRING and an
 * empty $_GET while REQUEST_URI still carries what the visitor asked for.
 *
 * Pure.
 *
 * @param array $server $_SERVER, or an array shaped like it
 * @param array $get    $_GET as PHP filled it
 * @return string without the question mark
 */
function pg_request_query_dropped($server, $get)
{
    if ($get || (isset($server['QUERY_STRING']) && ((string) $server['QUERY_STRING'] !== ''))) {
        return '';
    }

    $uri = isset($server['REQUEST_URI']) ? (string) $server['REQUEST_URI'] : '';
    $position = strpos($uri, '?');

    return ($position === false) ? '' : (string) substr($uri, $position + 1);
}

/**
 * Whether X-Rewrite-URL names the request's address: SERVER_SOFTWARE
 * contains IIS, the header is not empty, and the request carries no address
 * of its own, that is the path of REQUEST_URI (query cut off) equals
 * SCRIPT_NAME without regard to case. waf.php repeats this test in place
 * (waf_collect_targets()), as it loads no functions.php code.
 *
 * Pure.
 *
 * @param array $server $_SERVER, or an array shaped like it
 * @return bool
 */
function pg_request_uri_rewrite_header_counts($server)
{
    if (!isset($server['HTTP_X_REWRITE_URL']) || ((string) $server['HTTP_X_REWRITE_URL'] === '')
        || (stripos(isset($server['SERVER_SOFTWARE']) ? (string) $server['SERVER_SOFTWARE'] : '', 'IIS') === false)
        || !isset($server['REQUEST_URI'], $server['SCRIPT_NAME']) || ((string) $server['SCRIPT_NAME'] === '')) {
        return false;
    }

    $path = (string) $server['REQUEST_URI'];
    $query = strpos($path, '?');

    if ($query !== false) {
        $path = substr($path, 0, $query);
    }

    return strcasecmp($path, (string) $server['SCRIPT_NAME']) === 0;
}

/**
 * An address as a Location header may carry it: every byte outside printable
 * ASCII (0x21-0x7E) percent-encoded, the rest left as it is, so an address
 * encoded once already ("%C4%9F", a query string, a fragment) comes back
 * unchanged. A Location value is a URI reference, ASCII only (RFC 9110
 * 10.2.2, RFC 3986): the browser reads raw bytes there as Latin-1, so the
 * UTF-8 of /pg-ğ led to /pg-%C3%84%C2%9F, which IIS answers with its own 400.
 *
 * Pure.
 *
 * @param string $uri
 * @return string
 */
function pg_uri_ascii($uri)
{
    return (string) preg_replace_callback('/[^\x21-\x7E]/', function ($byte) {
        return rawurlencode($byte[0]);
    }, (string) $uri);
}

/**
 * A request address in UTF-8. IIS decodes the percent-encoded UTF-8 path and
 * hands it to PHP re-encoded in the server's ANSI code page
 * (docs/memory/ui/ascii-names-in-urls-iis.md), so /pg-ğ arrives with the byte
 * F0 where the browser sent %C4%9F. A link built from that address
 * (urlencode() of a send_to, a redirect, a hidden field) wrote the byte as
 * %F0, which the browser reads as Latin-1 "ð" on the way back: another
 * address, a 404. The path and the query string are read apart, as each may
 * come in its own encoding; a part that is UTF-8 already comes back as it is.
 *
 * Pure.
 *
 * @param string $uri
 * @return string
 */
function pg_request_uri_utf8($uri)
{
    $uri = (string) $uri;
    $mark = strpos($uri, '?');

    if ($mark === false) {
        return pg_request_text_utf8($uri);
    }

    return pg_request_text_utf8((string) substr($uri, 0, $mark)) . '?' . pg_request_text_utf8((string) substr($uri, $mark + 1));
}

/**
 * A piece of the request in UTF-8: as it came when it is UTF-8, else read
 * from the Turkish Windows code page IIS re-encodes a path in (ISO-8859-9
 * where mbstring does not know Windows-1254; the two differ only in
 * 0x80-0x9F). Without mbstring the text comes back as it is.
 *
 * Pure.
 *
 * @param string $text
 * @return string
 */
function pg_request_text_utf8($text)
{
    $text = (string) $text;

    if (($text === '') || !function_exists('mb_check_encoding') || mb_check_encoding($text, 'UTF-8')) {
        return $text;
    }

    $from = in_array('windows-1254', array_map('strtolower', mb_list_encodings()), true) ? 'Windows-1254' : 'ISO-8859-9';

    return (string) mb_convert_encoding($text, 'UTF-8', $from);
}

/**
 * The fields and the uploaded files' names of a visitor's request as UTF-8.
 * An old form program, a scanner or a typed address (%FC) sends letters in
 * its country's code page; the database would store them as question marks or
 * cut the text there, and a form shown again would show an empty box. The
 * reader (includes/fn/outside_text.php) is loaded only for such a request.
 *
 * @return void
 */
function pg_request_fields_utf8()
{
    $broken = function ($fields) {
        $found = false;

        array_walk_recursive($fields, function ($value) use (&$found) {
            $found = $found || (is_string($value) && !mb_check_encoding($value, 'UTF-8'));
        });

        return $found;
    };

    if ($broken(array($_GET, $_POST, $_REQUEST, $_COOKIE))) {
        require_once PG_FUNCTIONS_DIR . '/includes/fn/outside_text.php';
        $_GET = pg_outside_fields($_GET);
        $_POST = pg_outside_fields($_POST);
        $_REQUEST = pg_outside_fields($_REQUEST);
        $_COOKIE = pg_outside_fields($_COOKIE);
    }

    foreach ($_FILES as $field => $file) {
        if (isset($file['name']) && $broken(array($file['name']))) {
            require_once PG_FUNCTIONS_DIR . '/includes/fn/outside_text.php';
            $names = pg_outside_fields(array($file['name']));
            $_FILES[$field]['name'] = $names[0];
        }
    }
}

/**
 * The text of the Secure Mode loop guard's 500 answer (init.php and
 * get_file.php): a proxy says https from a peer whose word does not count,
 * so redirecting would loop. Every panel page answers it, so the way out
 * starts at the test page, which reads no database and says which proxy to
 * list and how to get back in; listing the proxy or turning Secure Mode off
 * is what to do once the panel answers again. No constant or file is named.
 *
 * Pure: $translate maps an English sentence to the page's language.
 *
 * @param string   $test_page_url address of test_secure_mode.php
 * @param callable $translate     function (string $english): string
 * @return string HTML
 */
function pg_secure_mode_loop_guard_text($test_page_url, $translate)
{
    $link = '<a href="' . htmlspecialchars((string) $test_page_url, ENT_QUOTES, 'UTF-8') . '">'
        . htmlspecialchars((string) $translate('Secure Mode test page'), ENT_QUOTES, 'UTF-8') . '</a>';

    return $translate('Secure Mode is enabled and your connection appears to be secure, but this server cannot verify it, because SSL is terminated by a proxy or CDN (for example Cloudflare Flexible SSL) that is not listed under Trusted Proxies in Site Settings › Firewall and HTTPS.')
        . ' ' . str_replace('{var:1}', $link, $translate('Open the {var:1} to see which proxy to add and how to get back into the control panel.'))
        . ' ' . $translate('Once the control panel can be reached again, list the proxy there, or turn off Secure Mode.');
}

/**
 * The whole 500 page of the loop guard in one language: the lang attribute,
 * the title, the "Error:" label and the text. A $language that is not a
 * language tag is written as "en".
 *
 * Pure: $translate maps an English sentence to $language.
 *
 * @param string   $test_page_url address of test_secure_mode.php
 * @param string   $language      the page's language code
 * @param callable $translate     function (string $english): string
 * @return string HTML
 */
function pg_secure_mode_loop_guard_page($test_page_url, $language, $translate)
{
    $language = (string) $language;

    if (!preg_match('/^[A-Za-z]{2,3}(?:[-_][A-Za-z0-9]{2,8})*$/', $language)) {
        $language = 'en';
    }

    $error = htmlspecialchars((string) $translate('Error'), ENT_QUOTES, 'UTF-8');

    return '<!DOCTYPE html>
<html lang="' . str_replace('_', '-', $language) . '">
    <head>
        <meta charset="utf-8">
        <title>' . $error . '</title>
    </head>
    <body>
        <div style="color: red">' . $error . ': ' . pg_secure_mode_loop_guard_text($test_page_url, $translate) . '</div>
    </body>
</html>';
}

/**
 * The language of a page that cannot count on its settings
 * (pg_software_language_without_database(), as the test page the loop guard
 * links to speaks): the config file's language, else the browser's. Reads
 * no database.
 *
 * @return string language code
 */
function pg_secure_mode_loop_guard_language()
{
    require_once(dirname(__FILE__) . '/software_languages.php');

    return pg_software_language_without_database(
        defined('ENFORCEMENT_SOFTWARE_LANGUAGE') ? ENFORCEMENT_SOFTWARE_LANGUAGE : '',
        defined('DEFAULT_SOFTWARE_LANGUAGE') ? DEFAULT_SOFTWARE_LANGUAGE : '',
        isset($_SERVER['HTTP_ACCEPT_LANGUAGE']) ? (string) $_SERVER['HTTP_ACCEPT_LANGUAGE'] : ''
    );
}

/**
 * A translator into $language from its language files alone, English where
 * a sentence has no wording there.
 *
 * @param string $language language code
 * @return callable function (string $english): string
 */
function pg_secure_mode_loop_guard_translator($language)
{
    $map = function_exists('pg_lang_map') ? pg_lang_map($language) : array();

    return function ($english) use ($map) {
        return (isset($map[$english]) && is_string($map[$english]) && ($map[$english] !== '')) ? $map[$english] : $english;
    };
}

/**
 * The loop guard's answer in the language of pg_secure_mode_loop_guard_language().
 *
 * @param string $test_page_url address of test_secure_mode.php
 * @return string HTML
 */
function pg_secure_mode_loop_guard_message($test_page_url)
{
    return pg_secure_mode_loop_guard_text($test_page_url, pg_secure_mode_loop_guard_translator(pg_secure_mode_loop_guard_language()));
}

/**
 * Whether a request that follows a page of the site came without a single
 * cookie: the browser refuses them, or shows the page inside another site
 * and sends none there. The site sets several, so one that did arrive
 * proves the browser keeps cookies and only the session was lost. A first
 * request answers true as well, so ask only where a page came before. Pure.
 *
 * @param array $cookies $_COOKIE
 * @return bool
 */
function pg_request_sent_no_cookies(array $cookies)
{
    return ($cookies === array());
}

/**
 * Whether what is written to the session comes back: a mark is stored, the
 * session is closed, opened again and read. session_write_close() cannot be
 * asked, it answers true on a full disk too; a folder that takes no file at
 * all already fails session_start(). $_SESSION and the state of the session
 * (open or closed) are the same afterwards.
 *
 * @return bool
 */
function pg_session_store_keeps()
{
    $memory = isset($_SESSION) ? $_SESSION : array();
    $open = (session_status() === PHP_SESSION_ACTIVE);

    if (!$open && !@pg_session_install_open()) {
        $_SESSION = $memory;
        return false;
    }

    $stored = $_SESSION;
    $mark = uniqid('', true);

    $_SESSION['pg_store_mark'] = $mark;
    @session_write_close();
    $_SESSION = array();

    $started = @pg_session_install_open();
    $kept = $started && isset($_SESSION['pg_store_mark']) && ($_SESSION['pg_store_mark'] === $mark);

    // The mark leaves the stored session again.
    $_SESSION = $stored;

    if (!$open && $started) {
        @session_write_close();
    }

    $_SESSION = $memory;

    return $kept;
}

/**
 * Whether this request has no session because the server cannot keep one (its
 * folder is full or not writable). Asked only once a request is refused: it
 * writes the session. false where it cannot be told: an entry point without a
 * session, the command line, an answer whose headers have left. A failure is
 * told to the administrator (pg_session_store_report()).
 *
 * @return bool
 */
function pg_session_store_failed()
{
    if (defined('PG_NO_SESSION') || (PHP_SAPI === 'cli') || headers_sent() || pg_session_store_keeps()) {
        return false;
    }

    if (function_exists('pg_session_store_report')) {
        pg_session_store_report();
    }

    return true;
}

/**
 * The name a visitor's page is kept under by its scripts: a keyed digest of
 * the signed-in account, never its number; '' signed out or on a site without
 * a key of its own. The page gets it with a script's first answer and never in
 * its HTML, so a page from the page cache carries none.
 *
 * @param int         $user_id
 * @param string|null $key     pg_encryption_key_own() when null
 * @return string 64 hex or ''
 */
function pg_page_person($user_id, $key = null)
{
    $key = ($key === null) ? pg_encryption_key_own() : (string) $key;

    return (((int) $user_id > 0) && ($key !== '')) ? hash_hmac('sha256', 'page-person:' . (int) $user_id, $key) : '';
}

/**
 * Whether a script asks for a form token from a page of another account than
 * the one signed in now. The name is only compared, never read as who acts;
 * a page that names nobody, and a visitor signed out meanwhile, pass.
 *
 * @param mixed       $given   the name as sent
 * @param int         $user_id the signed-in account, 0 for none
 * @param string|null $key     pg_encryption_key_own() when null
 * @return bool
 */
function pg_page_person_other($given, $user_id, $key = null)
{
    $person = pg_page_person($user_id, $key);

    return is_string($given) && ($given !== '') && ($person !== '') && !hash_equals($person, $given);
}

/**
 * The sentence for a request of a page another account opened. Plain text.
 *
 * @return string
 */
function pg_page_person_message()
{
    return lang('This page was opened by another account than the one signed in now, so this was not done. What you typed stays on this page: sign in with the account that opened it in a new tab, come back here and try again.');
}

/**
 * The sentence for a request refused because its token does not match the
 * session: that the server could not keep the session, where that is so; that
 * cookies are needed where the browser sent none, since a reload changes
 * nothing there; else that the session has expired. The server comes first: a
 * session that never started may leave the browser without a cookie to send.
 * Plain text, and nothing of the server in it.
 *
 * @param array     $cookies      $_COOKIE
 * @param bool      $sign_in      the page asks for a sign-in after the reload
 * @param bool|null $store_failed pg_session_store_failed() when null
 * @return string
 */
function pg_session_refusal_message(array $cookies, $sign_in = false, $store_failed = null)
{
    if (($store_failed === null) ? pg_session_store_failed() : $store_failed) {
        return lang('The server could not keep your session, so your request was not accepted. The administrator of this site has to look at it; please let them know.');
    }

    if (pg_request_sent_no_cookies($cookies)) {
        return lang('This needs cookies, and your browser did not send any. Allow cookies for this site and try again. If this page is shown inside another site, open it in its own window.');
    }

    return $sign_in
        ? lang('Your session has expired. Reload the page and sign in again.')
        : lang('Your session has expired. Reload the page and try again.');
}

/**
 * The same refusal as the text of a whole page (output_error()), HTML. Every
 * case has the way back to the form: the browser still holds what was typed
 * there, so the page never advises a reload first.
 *
 * @param array     $cookies      $_COOKIE
 * @param bool|null $store_failed pg_session_store_failed() when null
 * @return string
 */
function pg_session_refusal_page(array $cookies, $store_failed = null)
{
    if ($store_failed === null) {
        $store_failed = pg_session_store_failed();
    }

    if ($store_failed || pg_request_sent_no_cookies($cookies)) {
        return h(pg_session_refusal_message($cookies, false, $store_failed)) . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.';
    }

    return lang(array('string' => 'Sorry, we could not accept your request because it appears that your session expired or you logged out. We recommend that you {var:1} and try again. If the problem persists then you might need to refresh the page, after you go back. This issue might happen if you logged out in a different browser tab or window, or cleared your browser cookies.', 'vars' => '<a href="javascript:history.go(-1)">' . lang('go back') . '</a>'));
}

/**
 * Make a redirect target safe to place after URL_SCHEME . HOSTNAME.
 *
 * Around seventy places in this software finish a form by sending the visitor
 * back where they came from, written as:
 *
 *     header('Location: ' . URL_SCHEME . HOSTNAME . $send_to);
 *
 * With no check on $send_to that concatenation is an open redirect, because
 * the attacker controls what follows the host name rather than what follows a
 * slash:
 *
 *     send_to = /account        https://example.com/account          intended
 *     send_to = @evil.com/x     https://example.com@evil.com/x       everything
 *                                                                    before @ is
 *                                                                    userinfo -
 *                                                                    the browser
 *                                                                    goes to
 *                                                                    evil.com
 *     send_to = .evil.com/x     https://example.com.evil.com/x       attacker's
 *                                                                    own domain
 *
 * The link starts with the real site in both attacks, which is the whole point:
 * a phishing page reached through a URL that begins with the shop the customer
 * trusts, from a sign-in form they were about to type a password into.
 *
 * The rule is a prefix test, and only a prefix test. Once a value starts with a
 * single slash the authority is settled and nothing later in the string can
 * move it, so everything after the first character is passed through untouched:
 *
 *   - [ and ] survive. They are legal in a path, they appear in array-style
 *     query parameters (fifty-four places in this software use name="x[]"), and
 *     pg_ascii_file_name() deliberately keeps them in file names for version
 *     suffixes. Stripping them is the classic way this fix gets broken.
 *   - ? # & = % survive. send_to routinely carries a query string and a
 *     fragment: /product/x?previous_url_id=2#software_add_comment
 *   - UTF-8 and spaces survive percent-encoded (pg_uri_ascii()), the fallback
 *     too: a Location value is ASCII only, and the browser read the raw bytes
 *     of /pg-ğ as Latin-1, a 400 on IIS. A value encoded once comes back as
 *     it is.
 *
 * What is rejected:
 *
 *   - anything not starting with /            (the @evil.com and .evil.com cases)
 *   - // and /\                               (protocol-relative; a browser reads
 *                                              the rest as a host name, and \ is
 *                                              normalised to / on the way)
 *   - control characters                      (CR/LF would split the header;
 *                                              PHP blocks that since 5.1.2, but
 *                                              a guard that depends on another
 *                                              guard is not one)
 *
 * escape_url() (core.php) is NOT the same thing and is deliberately left alone: it
 * validates URLs for display in href attributes, where an external address is
 * often correct - a referring page, a calendar event link. Absolute URLs are
 * legitimate there and forbidden here.
 *
 * @param  mixed  $url      Untrusted redirect target
 * @param  string $fallback Where to send instead; site root when empty
 * @return string           A path beginning with a single slash
 */
function pg_safe_redirect_path($url, $fallback = '')
{
    if ($fallback === '') {
        $fallback = defined('PATH') ? PATH : '/';
    }

    $fallback = pg_uri_ascii($fallback);

    if (!is_scalar($url)) {
        return $fallback;
    }

    $url = trim((string) $url);

    if ($url === '') {
        return $fallback;
    }

    // Header splitting, and anything else that has no business in a URL.
    if (preg_match('/[\x00-\x1F\x7F]/', $url) === 1) {
        return $fallback;
    }

    if (mb_substr($url, 0, 1) !== '/') {
        return $fallback;
    }

    $second = mb_substr($url, 1, 1);

    if (($second === '/') || ($second === '\\')) {
        return $fallback;
    }

    return pg_uri_ascii($url);
}

/**
 * Whether a post comes from a page of the host it was sent to, for the
 * addresses that carry no form token: Sec-Fetch-Site when the browser sends
 * it, otherwise the Origin's host and port against the Host header. No other
 * name of the installation counts, neither the configured host nor a name
 * without www: a page asks the host it was opened on. A post with neither
 * header is refused. Pure.
 *
 * @param array $server $_SERVER
 * @return bool
 */
function pg_request_same_origin(array $server)
{
    if (isset($server['HTTP_SEC_FETCH_SITE']) && is_string($server['HTTP_SEC_FETCH_SITE'])) {
        return ($server['HTTP_SEC_FETCH_SITE'] === 'same-origin');
    }

    $origin = isset($server['HTTP_ORIGIN']) && is_string($server['HTTP_ORIGIN']) ? $server['HTTP_ORIGIN'] : '';
    $host = isset($server['HTTP_HOST']) && is_string($server['HTTP_HOST']) ? strtolower(trim($server['HTTP_HOST'])) : '';

    if (($origin === '') || ($host === '')) {
        return false;
    }

    $parts = parse_url($origin);

    if (!is_array($parts) || empty($parts['host'])) {
        return false;
    }

    $from = strtolower($parts['host']) . (isset($parts['port']) ? ':' . $parts['port'] : '');

    return hash_equals($host, $from);
}
