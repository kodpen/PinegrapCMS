<?php
/**
 * PineGrap - Enterprise Website Platform
 *
 * Originally developed as LiveSite by Camelback Web Architects.
 * Since 2017, maintained and evolved by Erdal Güral (Kodpen) under the name PineGrap.
 * The final LiveSite update (2019) has been integrated into PineGrap.
 * LiveSite remains available as a separate downloadable legacy version.
 *
 * @author      Camelback Web Architects
 *              Erdal Güral (Kodpen)
 * @link        https://livesite.com
 *              https://kodpen.com
 * @copyright   2001–2019 Camelback Consulting, Inc.
 *              2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

//if there is no config file, create one.
if (!file_exists(dirname(__FILE__) . '/data/config.php')) {   
    $file_config = fopen(dirname(__FILE__) . '/data/config.php','w');
    fwrite($file_config, '<?php ?>');
    fclose($file_config);
}
require(dirname(__FILE__) . '/data/config.php');

if (!defined('PG_FUNCTIONS_DIR')) {
    define('PG_FUNCTIONS_DIR', dirname(__FILE__));
}

// The site opens a page of its own to see what a visitor meets: signed first,
// so that whatever answers after this line carries it.
if (isset($_SERVER['HTTP_X_PINEGRAP_LOOK'])) {
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/own_look.php');
    pg_own_look_answer();
}

// A host may have disabled ini_set().
require_once(PG_FUNCTIONS_DIR . '/includes/fn/ini_set.php');

// Pinegrap error reporting: suppress notices and deprecated warnings.
// Set SET_ERROR_REPORTING to false in config.php to let php.ini take over.
if (!defined('SET_ERROR_REPORTING') or SET_ERROR_REPORTING) {
    pg_ini_set('error_reporting', E_ALL & ~E_NOTICE & ~E_DEPRECATED);
}

pg_ini_set('default_charset', 'utf-8');

// Drop the "X-Powered-By: PHP/8.x" banner, which announces the exact
// interpreter build to anyone scanning for a version with a known hole.
// It has to be done here rather than in the web server rules: PHP adds this
// header itself, and IIS's <customHeaders><remove> only reaches headers IIS
// added. Apache's "Header always unset" does reach it, so on Apache this is
// belt and braces. expose_php is the php.ini way and is not always ours to set.
header_remove('X-Powered-By');

// Remember that the PHP settings have been set, so that we don't have to do it again
// in the init.php script.
define('PHP_SETTINGS_UPDATED', true);

// If DB_HOST is not defined, then config.php is not setup properly, so
// installation has probably not been completed: a page visit is sent to the
// installer, anything else gets an error status.
if (defined('DB_HOST') == false) {
    if (!defined('PG_FUNCTIONS_DIR')) {
        define('PG_FUNCTIONS_DIR', dirname(__FILE__));
    }

    require_once(dirname(__FILE__) . '/includes/fn/not_installed.php');
    pg_not_installed_stop();
}

// After the way to the installer, which names a missing mbstring.
mb_internal_encoding('UTF-8');
mb_http_output('UTF-8');

// Create a class to hold the MySQL connection object so that we can access it anywhere.
class db {
    public static $con;
}

// Database availability guard. This path never loads functions.php, so the
// guard is standalone by design - see the header of includes/db_guard.php.
require_once(dirname(__FILE__) . '/includes/db_guard.php');
pg_db_guard_check();

// Query errors are handled where the query is written: "or exit(...)", a
// false return, an @ in front of the call. Since PHP 8.1 mysqli reports them
// as exceptions instead, which none of those checks ever see - the request
// ends as an uncaught fatal, a blank 500 with the reason in the error log
// only. install/index.php has turned reporting off since it was written; the
// rest of the software is written against the same contract and needs it too.
mysqli_report(MYSQLI_REPORT_OFF);

$router_connect_errno = 0;
$router_connect_error = '';

// The guard retries a momentary refusal before anything is treated as an
// outage, and hands the error back instead of reporting it from inside a
// catch - that skipped the overload check below, which is what once turned a
// transient "too many connections" into a hard error page on every request.
// See pg_db_guard_connect().
$router_connect = pg_db_guard_connect(DB_HOST, DB_USERNAME, DB_PASSWORD, DB_DATABASE);
db::$con = $router_connect[0];
$router_connect_errno = (int) $router_connect[1];
$router_connect_error = (string) $router_connect[2];

// if the connection or selection of the database failed, then output error

if (!db::$con) {

    if ($router_connect_errno === 0 && function_exists('mysqli_connect_errno')) {
        $router_connect_errno = (int) mysqli_connect_errno();
    }

    if ($router_connect_error === '' && function_exists('mysqli_connect_error')) {
        $router_connect_error = (string) mysqli_connect_error();
    }

    // Transient overload: back off so the connection pool can drain, and
    // answer 503 + Retry-After rather than an error page a crawler would read
    // as a broken site. Credentials and missing databases fall through to the
    // message below, because waiting does not fix those.
    if (pg_db_guard_is_overload($router_connect_errno)) {
        pg_db_guard_trip($router_connect_errno);
        pg_db_guard_log('database unavailable (' . $router_connect_errno . '): ' . $router_connect_error);
        pg_db_guard_unavailable();
    }

    // The page says nothing about the cause, so the operator learns it from
    // the error log: one line a minute with the error number and text.
    pg_db_guard_log('database connection failed (' . $router_connect_errno . '): ' . $router_connect_error);

    router_output_error('Sorry, this website could not connect to the database.  The server administrator should check the status of the database.  If there is not a problem with the database, then the server administrator should verify that the database information in the config.php file in the software directory is correct.');
}else{

    // Healthy again - close the breaker if a previous request opened it.
    pg_db_guard_clear();
}

$mysql_version = preg_replace('#[^0-9\.]#', '', mysqli_get_server_info(db::$con));

if (version_compare($mysql_version, '5.5.3', '>=') == true) {
    $mysql_character_set = 'utf8mb4';
} else {
    $mysql_character_set = 'utf8';
}

// If the mysqli_set_charset function is available (PHP 5.2.3+)
// then use it to set the character set.  This is necessary
// so that mysqli_real_escape_string will be secure.
if (function_exists('mysqli_set_charset')) {
    mysqli_set_charset(db::$con, $mysql_character_set);
}

// Even though we most likely ran mysqli_set_charset above,
// we have to run the command below also so that all charset
// and collation settings get set properly.  For example,
// mysqli_set_charset does not set collation_connection
// to the collation that we want.
mysqli_query(db::$con, "SET NAMES '" . $mysql_character_set . "' COLLATE '" . $mysql_character_set . "_unicode_ci'");

// Pin the session sql_mode instead of inheriting the server default, which differs
// between MySQL 5.7, MySQL 8.0 and MariaDB. Pinegrap relies on non-strict writes,
// so only NO_ENGINE_SUBSTITUTION is kept.
mysqli_query(db::$con, "SET SESSION sql_mode = 'NO_ENGINE_SUBSTITUTION'");

// The config row, read here once and handed to the firewall below so that
// waf_config() does not read it again. It is read after the character set and
// sql_mode are set, as the firewall's own read was.
//
// A database that is empty or has no config table gets the error page. The
// table is looked for only when the read fails, so a healthy site pays no
// extra query; a read that fails for another reason (a damaged table) still
// finds the table and goes on, as it did when the check was a SHOW TABLES of
// its own. The probe runs last, so router_output_error() logs its error, not
// the read's. This stays above DB_CONNECTED: the error page reads config
// itself when that constant is defined.
$router_config_result = @mysqli_query(db::$con, "SELECT * FROM config LIMIT 1");

if ($router_config_result === false) {
    $config_table_result = mysqli_query(db::$con, "SHOW TABLES LIKE 'config'");
    if (($config_table_result === false) || !mysqli_num_rows($config_table_result)) {
        router_output_error('Sorry, this website could not found the required config table in a database. The server administrator should check the status of the database.');
        exit();
    }
}

$router_config_row = ($router_config_result !== false) ? mysqli_fetch_assoc($router_config_result) : null;

// Remember that we connected to the database, so that later if the init.php
// script is run then it will know it does not need to connect to the database.
define('DB_CONNECTED', true);

// Get software directory in order to get path.

// if this server is on Windows, then path delimiter is a backslash
if (mb_strtoupper(mb_substr(PHP_OS, 0, 3)) == 'WIN') {
    $delimiter = '\\';
    
// else this server is not on Windows, so path delimiter is a forward slash
} else {
    $delimiter = '/';
}

$path_parts = explode($delimiter, dirname(__FILE__));
define('SOFTWARE_DIRECTORY', $path_parts[count($path_parts) - 1]);

// Get path to home page in order to understand requested address (e.g. / or /sub-directory/).

// Get the url path parts in order to get the file name.
$url_path_parts = explode('/', $_SERVER['SCRIPT_NAME']);
$file_name = $url_path_parts[count($url_path_parts) - 1];

// If the index.php in the software root was requested, then get the path in a certain way.
if ($file_name == 'index.php') {
    // get the path without the file name on the end
    $url_path = dirname($_SERVER['SCRIPT_NAME']);
    
    // convert backslashes to forward slashes
    // backslashes seem to only appear on Windows when only the root is left (e.g. \).
    $url_path = str_replace('\\', '/', $url_path);

// else the software root index.php file was not requested, so get the path in a different way
} else {
    // if this is at least PHP 5.0.0, then use strrpos to get the position of the last occurrence of the software directory in the path
    // PHP 4 does not support multicharacter needle for strrpos
    if (version_compare(PHP_VERSION, '5.0.0', '>=') == TRUE) {
        $position = mb_strrpos($_SERVER['SCRIPT_NAME'], '/' . SOFTWARE_DIRECTORY);
        
    // else this is PHP 4, so use mb_strrpos, which supports a multicharacter needle
    } else {
        $position = mb_strrpos($_SERVER['SCRIPT_NAME'], '/' . SOFTWARE_DIRECTORY);
    }
    
    // if the software directory could not be found in the path (should never happen), then set the path to /
    if ($position === FALSE) {
        $url_path = '/';
        
    // else the software directory was found, so set the path to everything up to the software directory
    } else {
        $url_path = mb_substr($_SERVER['SCRIPT_NAME'], 0, $position);
    }
}

// if the path is not the root, then add a slash on the end
if ($url_path != '/') {
    $url_path .= '/';
}

define('PATH', $url_path);

define('REQUEST_URL', router_get_request_url());

// A query the server's rewrite dropped is read back from the address, before
// the firewall looks at it and before anything asks for a parameter
// (pg_request_query_dropped()). A posted field keeps its place in $_REQUEST.
$router_dropped_query = pg_request_query_dropped($_SERVER, $_GET);

if ($router_dropped_query !== '') {
    $_SERVER['QUERY_STRING'] = $router_dropped_query;
    parse_str($router_dropped_query, $_GET);
    $_REQUEST += $_GET;
}

// The widgets that take a back address or a send_to straight from
// REQUEST_URI read it in UTF-8 too: on IIS it holds the path in the server's
// ANSI code page (pg_request_uri_utf8()), and a link built from those bytes
// leads to another address.
if (isset($_SERVER['REQUEST_URI'])) {
    $_SERVER['REQUEST_URI'] = pg_request_uri_utf8((string) $_SERVER['REQUEST_URI']);
}

// ── Web Application Firewall (first pass) ────────────────────────────────
// The router dispatches get_file.php without ever reaching init.php, and
// answers a page-cache hit and a short link's redirect itself, so those
// requests would otherwise be unprotected.
//
// Only the identity-independent checks run here — IP lists, attack tooling,
// the global rate limit. Content inspection is deliberately left to the
// init.php pass: it spares staff (waf_user_is_staff()), whom only the session
// tells, and the session has not started yet here, so a routed request would
// be scanned blind, whoever sent it. The global limit, counted here, spares
// staff only on directly requested scripts (see waf_run()).
require_once(dirname(__FILE__) . '/waf.php');
waf_prime_config($router_config_row);
waf_send_security_headers();
waf_run('router');

// IIS hands PHP a path it decoded and re-encoded in the server's ANSI code
// page (docs/memory/ui/ascii-names-in-urls-iis.md); REQUEST_URL holds it
// read back as UTF-8 (pg_request_uri_from_server()), so the cuts below and
// every link built from it see the name the page has. The cuts use byte
// functions, as PATH and the language prefix are byte lengths.
$request_url_without_path = (string) substr(REQUEST_URL, strlen(PATH));

// ── Language directory ───────────────────────────────────────────────────
// /en/about is the page "about" drawn in English (includes/translate/). The
// first segment is compared with the prefixes the languages settings wrote to
// config.translation_prefixes; a match is cut off here and the rest of the
// request is routed as before, with FRONTEND_LANGUAGE saying which language
// the page is drawn in. PATH is left alone on purpose: the software's assets
// and its AJAX addresses are built from it and have to stay where they are;
// LANGUAGE_PATH is the base for links to pages. REQUEST_URL keeps the prefix,
// so a redirect back to the page lands in the same language.
if (preg_match('#^([a-z]{2,8}(?:-[a-z]{2,4})?)(/|\?|$)#', $request_url_without_path, $router_language_match)) {

    $router_prefixes = router_translation_prefixes();
    $router_prefix = $router_language_match[1];

    if (isset($router_prefixes[$router_prefix])) {

        define('FRONTEND_LANGUAGE', $router_prefixes[$router_prefix]);
        define('LANGUAGE_PREFIX', $router_prefix);
        define('LANGUAGE_PATH', PATH . $router_prefix . '/');

        $request_url_without_path = (string) substr($request_url_without_path, strlen($router_prefix));

        if (substr($request_url_without_path, 0, 1) === '/') {
            $request_url_without_path = (string) substr($request_url_without_path, 1);
        }

        // A file has one address. A relative src="logo.png" on a translated
        // page asks for /en/logo.png; it is sent to /logo.png for good, so
        // the file is served and cached from one place.
        router_language_file_redirect($request_url_without_path);
    }
}

// Get first 6 characters so that we can test if visitor used old address format.
$first_6_characters = strtolower(substr($request_url_without_path, 0, 6));

// If the visitor requested the old address format for an item (e.g. /pages/example),
// then send 301 redirect to new address format (e.g. /example).
if ( 
    ($first_6_characters == 'pages/')
    || ($first_6_characters == 'files/')
) {

    $query =
        "SELECT
            url_scheme,
            hostname
        FROM config";
    $result = mysqli_query(db::$con, $query) or router_output_error('Query failed.');
    $config = mysqli_fetch_assoc($result);

    // Create a new request uri without "pages/" or "files/".
    $new_request_url_without_path = (string) substr($request_url_without_path, 6);

    // The request address is UTF-8; a Location header carries it encoded.
    // An address under a language directory (/en/pages/about) stays in it.
    header('Location: ' . $config['url_scheme'] . $config['hostname'] . (defined('LANGUAGE_PATH') ? LANGUAGE_PATH : PATH) . pg_uri_ascii($new_request_url_without_path), true, 301);
    exit();
}

$query_string_position = strpos($request_url_without_path, '?');

// If a query string was found, then remove the query string in order to set the item name.
if ($query_string_position !== false) {
    $item_name = (string) substr($request_url_without_path, 0, $query_string_position);

// Otherwise there is no query string, so just set the item name to the request uri with path.
} else {
    $item_name = $request_url_without_path;
}

// REQUEST_URL is UTF-8 (see above); a name sent percent-encoded in the ANSI
// code page (%F0 for ğ) is looked up in UTF-8 like every name.
$item_name = router_utf8_name(rawurldecode($item_name));

// A sign-in, registration or password page asked for with such a page as its
// send_to again is sent on to its plain address (includes/fn/return_address.php),
// before the page cache, the lookups below and the session.
if (strpos(REQUEST_URL, '?') !== false) {
    if (!defined('PG_FUNCTIONS_DIR')) {
        define('PG_FUNCTIONS_DIR', dirname(__FILE__));
    }

    require_once(dirname(__FILE__) . '/includes/fn/return_address.php');
    pg_membership_redirect(REQUEST_URL, 'router_translation_prefixes');
}

// The page cache (includes/fn/page_cache.php): an anonymous visit to a page
// kept on disk is answered here and the request ends, before any lookup. A
// miss goes on as before; only the two requires of get_page.php below that
// draw the page named by the address may store it.
router_page_cache_serve();

// If the item name is blank or is "index.php", then that means the home page was requested,
// so forward to get page script.
if (
    ($item_name == '')
    || ($item_name == 'index.php')
) {

    router_page_cache_store_here();
    require(dirname(__FILE__) . '/get_page.php');
    exit();
}

// Check is request is for robots.txt or sitemap.xml.
// It is important that this check be done before the file check below,
// so that proper dynamic content is outputted instead of file,
// if a file exists for these item names.
// We should eventually not allow files to be created with these names.

$item_name_lowercase = mb_strtolower($item_name);

// The OAuth discovery documents (oauth.php, includes/oauth/). Clients look
// for them at fixed well-known names, which only the router can answer: the
// authorization server's metadata, its openid-configuration twin, and each
// protected resource's metadata with the resource's path after the name.
if (preg_match('#^\.well-known/(oauth-authorization-server|openid-configuration|oauth-protected-resource(?:/.*)?)$#', $item_name_lowercase, $router_well_known)) {
    define('PG_OAUTH_WELL_KNOWN', $router_well_known[1]);
    require(dirname(__FILE__) . '/oauth.php');
    exit();
}

// The discovery document a team device client reads from the typed address
// (includes/api/resources/discovery.php). Built with the API's helpers but
// never through api_run(): it answers also with the API off and over http.
// Like integration.php it runs with no session.
if ($item_name_lowercase == '.well-known/pinegrap.json') {
    define('PG_API_ENTRY', true);
    define('PG_NO_SESSION', true);
    $_SESSION = array();
    ob_start();
    include(dirname(__FILE__) . '/init.php');
    require_once(dirname(__FILE__) . '/includes/api/bootstrap.php');
    api_discovery_well_known();
}

// The site as a Fediverse actor (activitypub.php, includes/fn/activitypub.php):
// WebFinger and NodeInfo at their well-known names, the actor and its
// collections at /@<handle>, a published page or record at /@<handle>/p/<id>
// or /r/<id> ("/2" and on once put back). Only while the feature is on with
// that handle; otherwise the names go on as they always have.
if (preg_match('#^(?:\.well-known/(webfinger|nodeinfo|nodeinfo/2\.1)|@([a-z0-9_]{1,64})(?:/(followers|outbox)|/([pr]/[1-9][0-9]{0,9}(?:/(?:[2-9]|[1-9][0-9]{1,8}))?))?)$#', $item_name_lowercase, $router_ap)) {
    $router_ap_handle = router_activitypub_handle();

    if (($router_ap_handle !== '')
        && (($router_ap[1] !== '') || ($router_ap[2] === strtolower($router_ap_handle)))
    ) {
        if (isset($router_ap[4])) {
            define('PG_AP_OBJECT', $router_ap[4]);
            $router_ap[3] = 'object';
        }

        define('PG_AP_ROUTE', ($router_ap[1] !== '') ? str_replace('/', '-', $router_ap[1]) : (isset($router_ap[3]) && ($router_ap[3] !== '') ? $router_ap[3] : 'actor'));
        require(dirname(__FILE__) . '/activitypub.php');
        exit();
    }
}

// The MCP server at the site's own address (mcp.php in the software
// directory). It is the address the site gives out, because it is the one a
// person types into an AI application.
if ($item_name_lowercase == 'mcp.php') {
    require(dirname(__FILE__) . '/mcp.php');
    exit();
}

// The same server with its compact tool list (mcp_compact.php).
if ($item_name_lowercase == 'mcp_compact.php') {
    require(dirname(__FILE__) . '/mcp_compact.php');
    exit();
}

// If item is "robots.txt", then run that script.
if ($item_name_lowercase == 'robots.txt') {
    require(dirname(__FILE__) . '/get_robots.txt.php');
    exit();
}

// If item is "sitemap.xml", then run that script.
if ($item_name_lowercase == 'sitemap.xml') {
    require(dirname(__FILE__) . '/get_sitemap.xml.php');
    exit();
}

// llms.txt, when the site publishes one (Site Settings, SEO, AI Crawlers).
// Switched off, the name goes on as it always has: to a file of that name in
// the file manager, or to a page.
if (($item_name_lowercase == 'llms.txt') && router_llms_txt_enabled()) {
    require(dirname(__FILE__) . '/get_llms.txt.php');
    exit();
}

// llms.txt in the software folder: the guide's topic list for an AI agent
// in a signed-in panel session (agent_guide.php). No file of that name
// exists there, so the web server sends the request here.
if ($item_name_lowercase == mb_strtolower(SOFTWARE_DIRECTORY) . '/llms.txt') {
    define('PG_AGENT_GUIDE_LIST', true);
    require(dirname(__FILE__) . '/agent_guide.php');
    exit();
}

// The site icon's sizes and web manifest (Site Settings, SEO, Site Icon;
// includes/fn/site_icon.php), while a site icon is set. Without one the
// names go on as they always have: to a file of that name, or to a page.
if ((($item_name_lowercase == 'site.webmanifest') || ($item_name_lowercase == 'apple-touch-icon.png')
        || preg_match('/^site-icon-\d{2,3}\.png$/', $item_name_lowercase))
    && router_site_icon_set()
) {
    define('PG_SITE_ICON_ITEM', $item_name_lowercase);
    require(dirname(__FILE__) . '/get_site_icon.php');
    exit();
}

// Check if item is a file.
$query = "SELECT id FROM files WHERE name = '" . router_escape($item_name) . "'";
$result = mysqli_query(db::$con, $query) or router_output_error('Query failed.');

// If file was found, then run get file script.
if (mysqli_num_rows($result) > 0) {
    $_GET['name'] = $item_name;
    require(dirname(__FILE__) . '/get_file.php');
    exit();
}

// Check if item is a short link: by its name, or - a link that has a token
// for its address (2026.4.5, 5.112) - by the SHA-256 of the token. The whole
// row is read, so what that step added comes along where it exists and the
// query is the same before it.
$short_link_select =
    "SELECT
        short_links.*,
        page.page_name,
        product_groups.address_name AS product_group_address_name,
        products.address_name AS product_address_name
    FROM short_links
    LEFT JOIN page ON short_links.page_id = page.page_id
    LEFT JOIN product_groups ON short_links.product_group_id = product_groups.id
    LEFT JOIN products ON short_links.product_id = products.id";

// Short link names may be old addresses with Turkish letters; the name is
// already UTF-8 (router_utf8_name() above).
$short_link_name = $item_name;

$query = $short_link_select . "
    WHERE short_links.name = '" . router_escape($short_link_name) . "'";
$result = mysqli_query(db::$con, $query) or router_output_error('Query failed.');

// A name is stored the way a pasted old address is written into one
// (pg_short_link_path_name(): no / at either end, one / between parts, _ for
// a space), so the old address itself (/blog/post/, /Old%20Page, //post) is
// looked up in that form too when it is no name as it came.
if (mysqli_num_rows($result) == 0) {
    router_short_link_module();
    $short_link_stored_name = pg_short_link_path_name($short_link_name);

    if (($short_link_stored_name !== '') && ($short_link_stored_name !== $short_link_name)) {
        $result = mysqli_query(db::$con, $short_link_select . "
            WHERE short_links.name = '" . router_escape($short_link_stored_name) . "'") or router_output_error('Query failed.');
    }
}

// Before that step there is no token_hash to look in and the query fails:
// the name was all there was.
if ((mysqli_num_rows($result) == 0) && (preg_match('/^[A-Za-z0-9_-]{43}$/', $item_name) == 1)) {
    $token_result = mysqli_query(db::$con, $short_link_select . "
        WHERE short_links.token_hash = '" . hash('sha256', $item_name) . "' AND short_links.name = ''");

    if ($token_result) {
        $result = $token_result;
    }
}

$short_link = (mysqli_num_rows($result) > 0) ? mysqli_fetch_assoc($result) : null;

// A link in the Recycle Bin no longer answers: its address goes on to the page
// lookup below like any other free name.
if ($short_link && !empty($short_link['recycled'])) {
    $short_link = null;
}

// A name with a * in it (2026.11.0, 11.0.12) stands for many addresses and is
// never one of them: it is tried only once no page answers (get_page.php,
// pg_short_link_not_found()).
if ($short_link && !empty($short_link['is_pattern'])) {
    $short_link = null;
}

// The address of a pattern link asked for again with the link's id
// (pg_short_link_not_found()): its destination is not open to everybody, so
// the destination answers, not the 404 the address would get.
$short_link_captures = array();

if (!$short_link && isset($_GET['pg_link']) && is_string($_GET['pg_link']) && ctype_digit($_GET['pg_link'])) {
    router_short_link_module();
    $pattern_result = mysqli_query(db::$con, $short_link_select . "
        WHERE short_links.id = '" . (int) $_GET['pg_link'] . "'");
    $pattern = $pattern_result ? mysqli_fetch_assoc($pattern_result) : null;

    if (is_array($pattern) && !empty($pattern['is_pattern']) && empty($pattern['recycled']) && ((string) $pattern['destination_type'] !== 'workspace_guest')) {
        foreach (array_unique(array($short_link_name, pg_short_link_path_name($short_link_name))) as $pattern_name) {
            $captures = pg_short_link_pattern_captures($pattern['name'], trim($pattern_name, '/'));

            if ($captures !== null) {
                $short_link = $pattern;
                $short_link_captures = $captures;
                break;
            }
        }
    }
}

// A link whose page or file was deleted has nothing to show: the address is
// answered as if no link had it (a 404, or a pattern), not with the home page
// an empty page name would draw.
if ($short_link) {
    router_short_link_module();

    if ((string) $short_link['destination_type'] === 'file') {
        $router_link_file = mysqli_query(db::$con, "SELECT name FROM files WHERE id = '" . (int) $short_link['file_id'] . "'");
        $router_link_file_row = $router_link_file ? mysqli_fetch_assoc($router_link_file) : null;
        $short_link['file_name'] = is_array($router_link_file_row) ? (string) $router_link_file_row['name'] : '';
    }

    if (pg_short_link_destination_gone($short_link)) {
        $short_link = null;
    }
}

// If short link was found, then process it.
if ($short_link) {

    // Opened once, until a time, or a guest's way into the workspace: here it
    // is decided whether this visit goes on to where the link leads.
    $router_link_counts = router_short_link_gate($short_link, $item_name);

    // A link that sends visitors on (2026.11.0, 11.0.12), or one to an
    // address, answers with the destination's own address instead of showing
    // it here, once the destination lets this visitor in.
    router_short_link_answer($short_link, $router_link_counts, $short_link_captures);
    $router_link_check = $GLOBALS['router_short_link_check'];

    if ($router_link_check !== null) {
        // What the destination's own address would be asked with.
        parse_str((string) parse_url(pg_short_link_answer()['location'], PHP_URL_QUERY), $_GET);

        if (($router_link_check['language'] !== '') && !defined('FRONTEND_LANGUAGE')) {
            define('FRONTEND_LANGUAGE', router_translation_prefixes()[$router_link_check['language']]);
            define('LANGUAGE_PREFIX', $router_link_check['language']);
            define('LANGUAGE_PATH', PATH . $router_link_check['language'] . '/');
        }

        if ($router_link_check['script'] === 'file') {
            $_GET['name'] = $router_link_check['name'];
            require(dirname(__FILE__) . '/get_file.php');
            exit();
        }

        if ((string) $short_link['destination_type'] !== 'url') {
            router_short_link_address($short_link, $item_name);
        } elseif (empty($short_link['is_pattern'])) {
            // A pattern may still stand for the address the link leads to.
            define('PG_SHORT_LINK_PATH', $router_link_check['name']);
        }

        $_GET['page'] = $router_link_check['name'];
        require(dirname(__FILE__) . '/get_page.php');
        exit();
    }

    // Prepare destination differently based on the destination type.
    switch ($short_link['destination_type']) {
        
        // Prepare destination for page, product_group, and product types.
        default:
            // If this short link has a tracking code and there is not already
            // a tracking code in the query string, then set it.
            if (($short_link['tracking_code'] != '') && (($_GET['t'] ?? '') == '')) {
                $_GET['t'] = $short_link['tracking_code'];
            }

            // Start the page path with just the page name.
            $page_path = $short_link['page_name'];

            // Add additional info to the page path if destination type is product group or product.
            switch ($short_link['destination_type']) {
                case 'product_group':
                    $page_path .= '/' . $short_link['product_group_address_name'];
                    break;

                case 'product':
                    $page_path .= '/' . $short_link['product_address_name'];
                    break;

                case 'file':
                   
                    $query = "SELECT name FROM files WHERE id = '" . $short_link['file_id'] . "'";
                    $result = mysqli_query(db::$con, $query) or router_output_error('Query failed.');
                    // If file was found, then run get file script.
                    if (mysqli_num_rows($result) > 0) {
                        $result = mysqli_fetch_assoc($result);

                        $_GET['name'] = $result['name'];
                      
                        require(dirname(__FILE__) . '/get_file.php');
                        exit();
                    }

                    break;
            }


            router_short_link_address($short_link, $item_name);

            $_GET['page'] = $page_path;
            require(dirname(__FILE__) . '/get_page.php');
            exit();

            break;
    }
}

// A saved cart's link outlives the language it was made in: the cart is
// opened in the site's own language.
router_closed_language_cart_link($request_url_without_path, $item_name);

// If we have gotten here, then that means the item is not a file, short link, or other item,
// so just assume it is page so run get page script.  If a page does not exist
// for the item name, then the get page script will deal with that.
// A short link with a * in its name may still stand for this address: it is
// asked where get_page.php is about to answer 404, with the name looked up
// here (includes/fn/short_link_redirects.php), so a page always wins over it.
define('PG_SHORT_LINK_PATH', $short_link_name);
$_GET['page'] = $item_name;
router_page_cache_store_here();
require(dirname(__FILE__) . '/get_page.php');
exit();

function router_escape($string) {
    return mysqli_real_escape_string(db::$con, $string);
}

/**
 * A path segment in UTF-8: as it came when it is UTF-8, else read from the
 * Turkish Windows code page that IIS re-encodes it in (ISO-8859-9 where
 * mbstring does not know Windows-1254; the two differ only in 0x80-0x9F).
 *
 * @param string $name
 * @return string
 */
function router_utf8_name($name)
{
    $name = (string) $name;

    if (($name === '') || mb_check_encoding($name, 'UTF-8')) {
        return $name;
    }

    $from = in_array('windows-1254', array_map('strtolower', mb_list_encodings()), true) ? 'Windows-1254' : 'ISO-8859-9';

    return (string) mb_convert_encoding($name, 'UTF-8', $from);
}

/**
 * Settles how a short link answers, and answers at once when nothing is left
 * to ask: a link with a 301 or 302 (pg_short_link_status(): 302 for a link
 * that closes) goes to the destination's own address with the visitor's query
 * string, a link to an address goes there without it. The address is written
 * by pg_short_link_location() (includes/fn/short_link_redirects.php), loaded
 * here on its own.
 *
 * Returns when the destination is shown at the link's address, or, with what
 * has to be asked in $GLOBALS['router_short_link_check'], when it is not open
 * to everybody: its own script then sends the visitor on, or answers them as
 * it does at the destination's address (pg_short_link_answer_open()).
 *
 * @param array  $short_link The row with page_name, file_name and the catalog address names
 * @param string $counts     What router_short_link_gate() left to do
 * @param array  $captures   What the stars of a pattern matched
 * @return void
 */
function router_short_link_answer($short_link, $counts, $captures)
{
    $GLOBALS['router_short_link_check'] = null;

    $answer = array(
        'id' => (int) $short_link['id'],
        'counts' => $counts,
        'item' => in_array((string) $short_link['destination_type'], array('product_group', 'product'), true),
    );

    $code = pg_short_link_status($short_link);

    // A pattern always redirects.
    if (($code === 0) && !empty($short_link['is_pattern'])) {
        $code = 301;
    }

    $to_address = ($code === 0) && ((string) $short_link['destination_type'] === 'url');

    if (($code === 0) && !$to_address) {
        pg_short_link_answer($answer);
        return;
    }

    $result = mysqli_query(db::$con, "SELECT url_scheme, hostname FROM config") or router_output_error('Query failed.');
    $config = mysqli_fetch_assoc($result);
    $query = pg_short_link_query_without_pattern(pg_short_link_request_query(REQUEST_URL));
    $language = defined('LANGUAGE_PATH') ? LANGUAGE_PATH : PATH;

    // An address is completed as a 301 link's is (a full address as it is,
    // /x from the host's root, x below the site), without the visitor's query
    // string but for the tracking code on an address of this site.
    if ($to_address) {
        $carried = pg_short_link_carried_query((string) $short_link['url'], $_GET['t'] ?? '', $config['hostname']);

        // The tag a campaign e-mail writes beside its code goes along with it.
        if (($carried !== '') && (($_GET['utm_medium'] ?? '') === 'email') && (strpos((string) $short_link['url'], 'utm_medium=') === false)) {
            $carried .= '&utm_medium=email';
        }

        $query = $carried;

        // A link that closes is not remembered by the browser as a
        // permanent move: the next visit has to ask again.
        $code = pg_short_link_closes($short_link) ? 302 : 301;
    }

    $location = pg_short_link_location($short_link, $captures, $query, $config['url_scheme'] . $config['hostname'], PATH, $language);

    // In the Recycle Bin: the page or file answers at the link's address.
    if ($location === '') {
        pg_short_link_answer($answer);
        return;
    }

    $check = pg_short_link_destination_check($short_link, $location, $config['hostname'], PATH, router_translation_prefixes());

    if ($check !== null) {
        $GLOBALS['router_short_link_check'] = $check;
        pg_short_link_answer(array('location' => $location, 'code' => $code, 'item' => $check['item'], 'open' => $check['open']) + $answer);
        return;
    }

    // Counted, or the one-time link spent; the redirect itself is written
    // here, as it is kept like any other one.
    pg_short_link_answer($answer);
    pg_short_link_answer_open();

    // Nobody chose a permanent move here, and a browser keeps a 301 for good:
    // after the link's address was corrected it went on to the earlier one
    // for everybody who had opened it before.
    if ($to_address && ($code === 301)) {
        header('Cache-Control: private, no-cache');
    }

    header('Location: ' . $location, true, $code);
    exit();
}

/**
 * The address a link answers at, for the page's language links and the
 * automatic language redirect (/en/<name> answers too,
 * pg_lang_short_link_path()). Not for a link opened once, which a second
 * request finds spent, nor for a token address, which is kept out of every
 * later address.
 *
 * @param array  $short_link the row
 * @param string $item_name  what was asked for
 * @return void
 */
function router_short_link_address($short_link, $item_name)
{
    if (((string) ($short_link['link_mode'] ?? 'permanent') !== 'once') && ((string) $short_link['name'] !== '')) {
        define('PG_SHORT_LINK_ADDRESS', $item_name);
    }
}

/**
 * Loads includes/fn/short_link_redirects.php on its own: its functions run no
 * query and need nothing of functions.php, which loads the same file again
 * later without effect (require_once).
 *
 * @return void
 */
function router_short_link_module()
{
    if (!defined('PG_FUNCTIONS_DIR')) {
        define('PG_FUNCTIONS_DIR', dirname(__FILE__));
    }

    require_once(dirname(__FILE__) . '/includes/fn/short_link_redirects.php');
}

/**
 * Loads includes/fn/page_cache.php on its own, as router_short_link_module()
 * does its module: what the router calls there runs no lang() and no db().
 *
 * @return void
 */
function router_page_cache_module()
{
    if (!defined('PG_FUNCTIONS_DIR')) {
        define('PG_FUNCTIONS_DIR', dirname(__FILE__));
    }

    require_once(dirname(__FILE__) . '/includes/fn/page_cache.php');
    // The bucket of a page experiment is read and drawn from a stored copy's
    // weights; nothing there runs a query.
    require_once(dirname(__FILE__) . '/includes/fn/experiments.php');
}

/**
 * Answers the request from the page cache when a fresh (or, while another
 * request draws it again, a stale) copy of the page is on disk, and ends it.
 * Otherwise the lookup is kept for router_page_cache_store_here(). Nothing at
 * all while PAGE_CACHE_TTL is off.
 *
 * @return void
 */
function router_page_cache_serve()
{
    global $router_config_row, $router_page_cache_lookup;

    if (!defined('PAGE_CACHE_TTL') || !PAGE_CACHE_TTL || !is_array($router_config_row)) {
        return;
    }

    router_page_cache_module();

    $lookup = pg_page_cache_lookup($router_config_row, $_SERVER, $_COOKIE, REQUEST_URL, time());

    if (($lookup['state'] === 'hit') || ($lookup['state'] === 'stale')) {
        pg_page_cache_send($lookup, isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : '');
        exit();
    }

    $router_page_cache_lookup = $lookup;
}

/**
 * Tells get_page.php the name and generation to store the page under: only
 * where the page drawn is the one the address names (the home page and a
 * page by its own name), never for a short link, whose address draws another.
 *
 * @return void
 */
function router_page_cache_store_here()
{
    global $router_page_cache_lookup;

    if (is_array($router_page_cache_lookup) && ($router_page_cache_lookup['state'] === 'miss') && !defined('PG_PAGE_CACHE_KEY')) {
        define('PG_PAGE_CACHE_KEY', $router_page_cache_lookup['key']);
        define('PG_PAGE_CACHE_GENERATION', $router_page_cache_lookup['generation']);
    }
}

/**
 * The language prefixes the site serves, prefix => language code, from
 * config.translation_prefixes ("en=en,de=de"). Empty before the 2026.4.6
 * upgrade, when the column does not exist and the query fails: nothing is
 * routed differently then.
 *
 * @return array
 */
function router_translation_prefixes()
{
    $result = @mysqli_query(db::$con, "SELECT translation_prefixes FROM config");

    if (!$result) {
        return array();
    }

    $row = mysqli_fetch_assoc($result);
    $map = array();

    if (!is_array($row) || (($row['translation_prefixes'] ?? '') === '')) {
        return $map;
    }

    foreach (explode(',', (string) $row['translation_prefixes']) as $pair) {
        $pair = trim($pair);

        if ($pair === '') {
            continue;
        }

        $parts = explode('=', $pair, 2);
        $prefix = trim($parts[0]);

        // The address is matched in lower case; a prefix an earlier save
        // wrote with capitals (pt-BR) is served under its lower-case form.
        if ($prefix !== '') {
            $map[strtolower($prefix)] = isset($parts[1]) ? trim($parts[1]) : $prefix;
        }
    }

    return $map;
}

/**
 * Sends a saved cart's link in the directory of a language that is not
 * served (any more) on to the same page at the site's own address. Only when
 * that page exists and no page answers at the address as it came, nor at its
 * first part (a list or catalog page named like the directory). A 302: the
 * language may be switched on again.
 *
 * @param string $request   the request address below PATH, with its query
 * @param string $item_name the name the router looks up
 * @return void
 */
function router_closed_language_cart_link($request, $item_name)
{
    if (defined('LANGUAGE_PATH') || !in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', array('GET', 'HEAD'), true)) {
        return;
    }

    if (!defined('PG_FUNCTIONS_DIR')) {
        define('PG_FUNCTIONS_DIR', dirname(__FILE__));
    }

    require_once(dirname(__FILE__) . '/includes/fn/language_redirect.php');

    $link = pg_lang_closed_cart_link($request);

    if ($link === null) {
        return;
    }

    $taken = mysqli_query(db::$con, "SELECT page_id FROM page WHERE page_name IN ('" . router_escape($item_name) . "', '" . router_escape($link['prefix']) . "') LIMIT 1");

    if (!$taken || (mysqli_num_rows($taken) > 0)) {
        return;
    }

    if ($link['page'] !== '') {
        $page = mysqli_query(db::$con, "SELECT page_id FROM page WHERE page_name = '" . router_escape(router_utf8_name($link['page'])) . "' LIMIT 1");

        if (!$page || (mysqli_num_rows($page) === 0)) {
            return;
        }
    }

    header('Location: ' . PATH . pg_uri_ascii($link['address']), true, 302);
    exit();
}

/**
 * A file asked for under a language prefix is redirected to its one address
 * at the root: a row of the files table, a physical file or directory under
 * the web root (the software directory included), robots.txt, sitemap.xml or
 * llms.txt.
 * Anything else is a page and is routed in the language.
 *
 * @param string $rest the request without PATH and without the prefix
 */
function router_language_file_redirect($rest)
{
    $name = $rest;
    $query_position = strpos($name, '?');

    if ($query_position !== false) {
        $name = (string) substr($name, 0, $query_position);
    }

    $name = router_utf8_name(rawurldecode($name));

    if ($name === '') {
        return;
    }

    $lower = mb_strtolower($name);
    $software = mb_strtolower(SOFTWARE_DIRECTORY);
    $is_file = false;

    if (($lower == 'robots.txt') || ($lower == 'sitemap.xml') || ($lower == 'llms.txt') || ($lower === $software) || (mb_strpos($lower, $software . '/') === 0)) {
        $is_file = true;
    } elseif ((mb_strpos($name, '..') === false) && (strpos($name, "\0") === false) && file_exists(dirname(dirname(__FILE__)) . '/' . $name)) {
        $is_file = true;
    } else {
        $result = mysqli_query(db::$con, "SELECT id FROM files WHERE name = '" . router_escape($name) . "'");

        if ($result && (mysqli_num_rows($result) > 0)) {
            $is_file = true;
        }
    }

    if (!$is_file) {
        return;
    }

    $result = mysqli_query(db::$con, "SELECT url_scheme, hostname FROM config") or router_output_error('Query failed.');
    $config = mysqli_fetch_assoc($result);

    header('Location: ' . $config['url_scheme'] . $config['hostname'] . PATH . pg_uri_ascii($rest), true, 301);
    exit();
}

/**
 * A short link that is not simply there for good: opened once, until a time,
 * or a guest's way into the workspace. Returns when the visit may go on to
 * where the link leads; otherwise answers and ends the request.
 *
 * @param array  $short_link the row
 * @param string $token      what was asked for: the token, for a link that has one
 * @return string what is left to do once the destination lets the visitor in
 *                (pg_short_link_answer_open()): 'once' to spend the link,
 *                'visit' to count the visit, '' for neither
 */
function router_short_link_gate($short_link, $token)
{
    $mode = (string) ($short_link['link_mode'] ?? 'permanent');
    $expires = (int) ($short_link['expires_at'] ?? 0);

    if (($mode === 'permanent') && ($expires === 0) && ((string) $short_link['destination_type'] !== 'workspace_guest')) {
        return '';
    }

    $now = time();

    // Nothing of such a link is kept by a browser or a proxy, indexed, or
    // passed on to the next site as the referrer.
    header('Cache-Control: no-store, private');
    header('X-Robots-Tag: noindex, nofollow');
    header('Referrer-Policy: no-referrer');

    // A guest's way in: the page takes the token from behind the "#" and
    // claims it with a request of its own, so a preview that fetches this
    // address spends nothing and the token is in no later address or log.
    if ((string) $short_link['destination_type'] === 'workspace_guest') {
        header('Location: ' . PATH . SOFTWARE_DIRECTORY . '/workspace_guest.php#t=' . $token, true, 302);
        exit();
    }

    if (($expires > 0) && ($expires <= $now)) {
        pg_short_link_gone('expired');
    }

    // get_file.php would mark a public file it shows at this address as kept
    // for a week by browsers and CDNs, past the time the link closes.
    if (!defined('PG_SHORT_LINK_CLOSES')) {
        define('PG_SHORT_LINK_CLOSES', true);
    }

    if ($mode === 'once') {

        if ((int) ($short_link['used_at'] ?? 0) > 0) {
            pg_short_link_gone('used');
        }

        // A messenger drawing a preview of the link, a crawler or a HEAD
        // request is answered without spending it: the first person to open
        // the link is the one it is for.
        $client = function_exists('waf_classify_bot') ? waf_classify_bot((string) ($_SERVER['HTTP_USER_AGENT'] ?? '')) : array('class' => 'human');
        $visit = pg_short_link_visit_kind((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'), $_SERVER, (string) $client['class']);

        // A browser fetching the link ahead of a click (a hover over it, an
        // address bar guess) spends nothing either. It gets a status that is
        // not 2xx, so the browser drops the fetch and the click itself asks
        // again, instead of being handed an empty page.
        if ($visit === 'prefetch') {
            header('Retry-After: 0');
            http_response_code(503);
            exit();
        }

        if ($visit === 'preview') {
            header('Content-Type: text/html; charset=utf-8');
            echo '<!DOCTYPE html><html><head><meta charset="utf-8"><meta name="robots" content="noindex, nofollow"><title></title></head><body></body></html>';
            exit();
        }

        return 'once';
    }

    // A timed link's visits counted as the screens show them ("opened"): a
    // crawler, a messenger's preview, a HEAD or a prefetch is served but not
    // counted.
    $client = function_exists('waf_classify_bot') ? waf_classify_bot((string) ($_SERVER['HTTP_USER_AGENT'] ?? '')) : array('class' => 'human');

    if (pg_short_link_visit_kind((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'), $_SERVER, (string) $client['class']) === 'person') {
        return 'visit';
    }

    return '';
}

/**
 * Whether the site publishes llms.txt (config.llms_txt, 2026.11.0, 11.0.21).
 * The column is asked for by name: before its step the query fails, and that
 * reads as off.
 *
 * @return bool
 */
function router_llms_txt_enabled()
{
    $result = @mysqli_query(db::$con, "SELECT llms_txt FROM config");

    if (!$result) {
        return false;
    }

    $row = mysqli_fetch_assoc($result);

    return is_array($row) && !empty($row['llms_txt']);
}

/**
 * The Fediverse actor's handle while the feature is on (the config_text row
 * ap_settings, includes/fn/activitypub.php), '' otherwise. A missing table
 * or row reads as off.
 *
 * @return string
 */
function router_activitypub_handle()
{
    $result = @mysqli_query(db::$con, "SELECT value FROM config_text WHERE name = 'ap_settings'");

    if (!$result) {
        return '';
    }

    $row = mysqli_fetch_assoc($result);
    $settings = is_array($row) ? json_decode((string) $row['value'], true) : null;

    if (!is_array($settings) || empty($settings['enabled']) || !isset($settings['handle'])
        || !preg_match('/^[A-Za-z0-9_]{1,64}$/', (string) $settings['handle'])
    ) {
        return '';
    }

    return (string) $settings['handle'];
}

/**
 * Whether a site icon is set (the settings text 'site_icon', 2026.11.0). A
 * missing config_text table reads as none.
 *
 * @return bool
 */
function router_site_icon_set()
{
    $result = @mysqli_query(db::$con, "SELECT value FROM config_text WHERE name = 'site_icon'");

    if (!$result) {
        return false;
    }

    $row = mysqli_fetch_assoc($result);

    return is_array($row) && (trim((string) $row['value']) !== '');
}

function router_get_request_url()
{
    // The same choice as get_request_uri(): X-Rewrite-URL counts on IIS only,
    // anywhere else it is a header the client made up.
    if (!defined('PG_FUNCTIONS_DIR')) {
        define('PG_FUNCTIONS_DIR', dirname(__FILE__));
    }

    require_once(dirname(__FILE__) . '/includes/fn/request_scheme.php');

    return pg_request_uri_from_server($_SERVER);
}

function router_output_error($error_message) {

    // A connection lost half way is a busy site: the guard answers 503.
    if (function_exists('pg_db_guard_stop_if_lost')) {
        pg_db_guard_stop_if_lost();
    }

    // Every other page printed here is a site that cannot serve the request
    // (no configuration, no config table, a failed query): a 500 lets a
    // monitor see the outage and keeps a crawler from indexing the message.
    if (!headers_sent()) {
        http_response_code(500);
    }

    $output_error_message = $error_message;

    $mysql_error = '';

    if (db::$con) {
        $mysql_error = mysqli_error(db::$con);
    }

    // A database error goes to the server log in full. It is shown on the
    // page only when verbose database errors are on - the same DEBUG gate
    // output_error() uses - because the table and column names in it tell an
    // anonymous visitor more about the schema than an error page should.
    if ($mysql_error !== '') {
        error_log('Pinegrap router: ' . $error_message . ' ' . $mysql_error);

        if (defined('DEBUG') && DEBUG) {
            $output_error_message .= ' ' . router_h($mysql_error);
        }
    }
    if(defined('EDITION')){
        define('EDITION', EDITION);
    }else{
        define('EDITION', 'CE');
    }

    // Before the code is read, as init.php does.
    if (!defined('PG_FUNCTIONS_DIR')) {
        define('PG_FUNCTIONS_DIR', dirname(__FILE__));
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/memory_limit.php');
    pg_memory_limit_raise();

    require (dirname(__FILE__) . '/functions.php');
    require_once(dirname(__FILE__) . '/includes/fn/not_installed.php');
    if(
        (isset($_GET['local']))
        && pg_software_language_offered($_GET['local'])
    ){
        define('SOFTWARE_LANGUAGE', $_GET['local']);
    }else{
        
        //else user is not request we check config defines. if ENFORCEMENT_SOFTWARE_LANGUAGE exits use it
        if( defined('ENFORCEMENT_SOFTWARE_LANGUAGE') && (ENFORCEMENT_SOFTWARE_LANGUAGE !== '') ){
            define('SOFTWARE_LANGUAGE', ENFORCEMENT_SOFTWARE_LANGUAGE);
            $output_enforcement = '(' . ENFORCEMENT_SOFTWARE_LANGUAGE . ')';
        }else{
            // else check if there is DEFAULT_SOFTWARE_LANGUAGE setup in config.
            if( defined('DEFAULT_SOFTWARE_LANGUAGE') ){
                define('SOFTWARE_LANGUAGE', DEFAULT_SOFTWARE_LANGUAGE);
            }else{
                define('SOFTWARE_LANGUAGE', dedect_user_language());
            }
        }
    
    }
    
    // get software directory

    // if this server is on Windows, then path delimiter is a backslash
    if (mb_strtoupper(mb_substr(PHP_OS, 0, 3)) == 'WIN') {
        $delimiter = '\\';

    // else this server is not on Windows, so path delimiter is a forward slash
    } else {
        $delimiter = '/';
    }
    $path_parts = explode($delimiter, dirname(__FILE__));
    define('SOFTWARE_DIRECTORY', $path_parts[count($path_parts) - 1]);

    // prepare escaped version of software directory because we will use this a lot
    define('OUTPUT_SOFTWARE_DIRECTORY', h(SOFTWARE_DIRECTORY));

    // if this request was made over the web (i.e. not a cron job),
    // then get the path (e.g. /~example) to the software root (i.e. the level above the software directory)
    // For cron jobs, we will set the path later from the value that we get from the database
    if ($_SERVER['HTTP_HOST'] != '') {
        // get the url path parts in order to get the file name
        $url_path_parts = explode('/', $_SERVER['SCRIPT_NAME']);
        $file_name = $url_path_parts[count($url_path_parts) - 1];
    
        // if the index.php in the software root was requested, then get the path in a certain way
        if (
    ($file_name == 'index.php')
    && (defined('NON_ROOT_INDEX') == FALSE)
        ) {
    // get the path without the file name on the end
    $url_path = dirname($_SERVER['SCRIPT_NAME']);
    
    // convert backslashes to forward slashes
    // backslashes seem to only appear on Windows when only the root is left (e.g. \).
    $url_path = str_replace('\\', '/', $url_path);

        // else the software root index.php file was not requested, so get the path in a different way
        } else {
    // if this is at least PHP 5.0.0, then use strrpos to get the position of the last occurrence of the software directory in the path
    // PHP 4 does not support multicharacter needle for strrpos
    if (version_compare(PHP_VERSION, '5.0.0', '>=') == TRUE) {
        $position = mb_strrpos($_SERVER['SCRIPT_NAME'], '/' . SOFTWARE_DIRECTORY);
        
    // else this is PHP 4, so use mb_strrpos, which supports a multicharacter needle
    } else {
        $position = mb_strrpos($_SERVER['SCRIPT_NAME'], '/' . SOFTWARE_DIRECTORY);
    }
    
    // if the software directory could not be found in the path (should never happen), then set the path to /
    if ($position === FALSE) {
        $url_path = '/';
        
    // else the software directory was found, so set the path to everything up to the software directory
    } else {
        $url_path = mb_substr($_SERVER['SCRIPT_NAME'], 0, $position);
    }
        }
    
        // if the path is not the root, then add a slash on the end
        if ($url_path != '/') {
            $url_path .= '/';
        }
    
        define('PATH', $url_path);
    
        // prepare escaped version of path because we will use this a lot
        define('OUTPUT_PATH', h(PATH));
    
        // If the REQUEST_URL has not been defined by the router already,
        // then set it (e.g. for control panel screens).
        if (!defined('REQUEST_URL')) {
    define('REQUEST_URL', get_request_uri());
        }
    }
   
    // Source files in development mode, minified ones otherwise. The reader
    // is quiet when the database is the reason for this page.
    if (!defined('ENVIRONMENT_SUFFIX')) {
        define('ENVIRONMENT_SUFFIX', pg_development_mode() ? 'src' : 'min');
    }

    // The config table is looked for only on a connection that still
    // answers: a connection lost mid-request (a server restart, wait_timeout)
    // makes the query fail, and mysqli_num_rows(false) is a TypeError on
    // PHP 8 that would turn this page into a blank 500.
    $config_tables = db::$con ? @mysqli_query(db::$con, "SHOW TABLES LIKE 'config'") : false;

    // No connection or no tables: the installer is the way on.
    $offer_installer = !db::$con || (($config_tables !== false) && !mysqli_num_rows($config_tables));

    // The checks are pass or fail of what the site needs, in place of the PHP
    // information page this screen once linked: a visitor sees no version and
    // no path.
    echo pg_error_page_html(
        $offer_installer ? lang('Software Configuration Error') : lang('Error'),
        lang($output_error_message),
        $offer_installer ? PATH . SOFTWARE_DIRECTORY . '/install/' : '',
        $offer_installer,
        array(
            'php_version' => PHP_VERSION,
            'mysqli' => function_exists('mysqli_connect'),
            'config_read' => defined('DB_HOST'),
            'connected' => (bool) db::$con,
            'config_table' => ($config_tables !== false) ? (bool) mysqli_num_rows($config_tables) : null,
        )
    );

    exit();
}

function router_h($content)
{
    return htmlspecialchars($content, ENT_COMPAT | ENT_HTML401, 'UTF-8');
}

// The browser's first offered language (pg_software_languages()), else English.
function dedect_user_language(){
	return pg_software_language_from_header($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? '');
}