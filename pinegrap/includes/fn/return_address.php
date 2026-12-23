<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The return address (send_to) of the sign-in, registration, password and
 * sign-out links a visitor meets.
 *
 * A link that names the page's own address as send_to, that address's own
 * send_to included, gives a longer address on every hop, and a crawler that
 * follows links walks them without end. Two rules keep the addresses bounded:
 *
 *   - a membership page (sign in, forgot password, set password, registration
 *     entrance, membership entrance) links to another one with the send_to it
 *     was opened with, or with none;
 *   - every other page names its own address without its own send_to.
 *
 * pg_visitor_return_url() gives the address for both. A request for a
 * membership page whose send_to is a membership page again, an address made
 * before the rules, is sent on by pg_membership_redirect() to the page with
 * the first return address behind it that is no membership page.
 *
 * Loaded by functions.php, and on its own by router.php: the functions the
 * router calls use no lang() and no db(), only request_scheme.php beside them.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/request_scheme.php');

// How many return addresses inside one another are read, and the longest one
// that is carried on. A request address holds few of them: each level encodes
// the ones inside it again.
define('PG_RETURN_ADDRESS_DEPTH', 20);
define('PG_RETURN_ADDRESS_LENGTH', 2048);

/**
 * An address without its own send_to: every parameter PHP reads as send_to
 * ("send.to", "send_to[]" and "send%5Fto" all reach $_GET['send_to']) is
 * dropped, the rest of the query and any fragment stay as they were, and a
 * query left empty drops its "?". Pure.
 *
 * @param string $url
 * @return string
 */
function pg_url_without_send_to($url)
{
    $url = (string) $url;
    $fragment = '';
    $hash = strpos($url, '#');

    if ($hash !== false) {
        $fragment = substr($url, $hash);
        $url = substr($url, 0, $hash);
    }

    $question = strpos($url, '?');

    if ($question === false) {
        return $url . $fragment;
    }

    $kept = array();

    foreach (explode('&', substr($url, $question + 1)) as $pair) {
        $equals = strpos($pair, '=');
        $name = urldecode($equals === false ? $pair : substr($pair, 0, $equals));
        $bracket = strpos($name, '[');

        if ($bracket !== false) {
            $name = substr($name, 0, $bracket);
        }

        if ($pair === '' || strtr(ltrim($name, ' '), ' .', '__') === 'send_to') {
            continue;
        }

        $kept[] = $pair;
    }

    $path = substr($url, 0, $question);

    return ($kept ? $path . '?' . implode('&', $kept) : $path) . $fragment;
}

/**
 * The send_to of an address as $_GET would hold it, '' when it has none or
 * when it is no path on this site (pg_safe_redirect_path()). Pure.
 *
 * @param string $url
 * @return string
 */
function pg_url_send_to($url)
{
    $url = (string) $url;
    $url = substr($url, 0, strcspn($url, '#'));
    $question = strpos($url, '?');

    if ($question === false) {
        return '';
    }

    parse_str(substr($url, $question + 1), $query);

    return pg_local_return_address(isset($query['send_to']) ? $query['send_to'] : '');
}

/**
 * A return address when it is a path on this site, else ''. Pure.
 *
 * @param mixed $url
 * @return string
 */
function pg_local_return_address($url)
{
    if (!is_string($url) || (trim($url) === '')) {
        return '';
    }

    $safe = pg_safe_redirect_path($url, '/__none__');

    return ($safe === '/__none__') ? '' : $safe;
}

/**
 * $url with a return address added, or as it is when $send_to is ''. An
 * address that names its own send_to keeps it. Pure.
 *
 * @param string $url
 * @param string $send_to
 * @return string
 */
function pg_url_with_send_to($url, $send_to)
{
    $url = (string) $url;
    $send_to = (string) $send_to;

    if (($url === '') || ($send_to === '') || (pg_url_without_send_to($url) !== $url)) {
        return $url;
    }

    $fragment = (string) strstr($url, '#');
    $url = substr($url, 0, strlen($url) - strlen($fragment));

    return $url . ((strpos($url, '?') === false) ? '?' : '&') . 'send_to=' . urlencode($send_to) . $fragment;
}

/**
 * The return addresses inside an address, the outermost first: its send_to,
 * that one's send_to and so on, PG_RETURN_ADDRESS_DEPTH at most. Pure.
 *
 * @param string $url
 * @return array
 */
function pg_return_address_chain($url)
{
    $chain = array();

    while (count($chain) < PG_RETURN_ADDRESS_DEPTH) {
        $url = pg_url_send_to($url);

        if ($url === '') {
            break;
        }

        $chain[] = $url;
    }

    return $chain;
}

/**
 * Where a request for a membership page is sent on to when its send_to is a
 * membership page again: the same address with the first return address
 * inside it that is no membership page, without that one's own send_to, or
 * with no send_to when there is none. '' when the request stays: it is no
 * membership page, or its send_to names another page.
 *
 * The answer never asks for a second redirect: what it carries is no
 * membership page. Pure but for $flags.
 *
 * @param string   $request the request's address
 * @param callable $flags   (list of addresses) => list of bool, whether each
 *                          one is a membership page
 * @return string
 */
function pg_membership_redirect_target($request, $flags)
{
    $request = (string) $request;
    $chain = pg_return_address_chain($request);

    if (!$chain || (pg_local_return_address($request) === '')) {
        return '';
    }

    $is_membership = array_values((array) call_user_func($flags, array_merge(array($request), $chain)));

    if (empty($is_membership[0]) || empty($is_membership[1])) {
        return '';
    }

    $send_to = '';

    foreach ($chain as $index => $address) {
        if (empty($is_membership[$index + 1])) {
            $send_to = pg_url_without_send_to($address);
            break;
        }
    }

    if (strlen($send_to) > PG_RETURN_ADDRESS_LENGTH) {
        $send_to = '';
    }

    $page = pg_url_without_send_to(substr($request, 0, strcspn($request, '#')));

    return pg_local_return_address(pg_url_with_send_to($page, $send_to));
}

/**
 * What an address on this site names: a screen of the software directory
 * ('script', its file name in lower case, 'index.php' for the directory) or
 * a page ('page', its name, without the language directory). Both '' for the
 * site root and for an address outside the site's path. Pure.
 *
 * @param string $url      a path on this site, with or without a query
 * @param string $base     PATH
 * @param string $software SOFTWARE_DIRECTORY
 * @param array  $prefixes language directory => language code
 * @return array
 */
function pg_return_address_parts($url, $base, $software, array $prefixes)
{
    $none = array('script' => '', 'page' => '');
    $url = (string) $url;
    $path = rawurldecode(substr($url, 0, strcspn($url, '?#')));

    if (($base === '') || (strpos($path, $base) !== 0)) {
        return $none;
    }

    $rest = (string) substr($path, strlen($base));
    $segments = explode('/', $rest, 2);

    if (strcasecmp($segments[0], $software) === 0) {
        $script = isset($segments[1]) ? strtolower($segments[1]) : '';

        return array('script' => ($script === '') ? 'index.php' : $script, 'page' => '');
    }

    if (isset($prefixes[$segments[0]])) {
        $rest = isset($segments[1]) ? $segments[1] : '';
    }

    return array('script' => '', 'page' => $rest);
}

/**
 * The screens of the software directory that are membership pages.
 *
 * @return array
 */
function pg_membership_scripts()
{
    return array('index.php', 'forgot_password.php', 'set_password.php', 'registration_entrance.php', 'membership_entrance.php');
}

/**
 * Whether a page is a membership page: by its classic type, or by the
 * widgets on it. A page that carries a sign-in form beside something the
 * visitor came for (a checkout, an account, a comment form) is no membership
 * page: a sign-in returns to it. Nor is the home page. Pure.
 *
 * @param string $page_type
 * @param bool   $home    the page is a home page
 * @param array  $widgets the types of the system widgets on the page
 * @return bool
 */
function pg_page_is_membership($page_type, $home, array $widgets)
{
    if ($home) {
        return false;
    }

    if (in_array((string) $page_type, array('login', 'forgot password', 'set password', 'registration entrance', 'membership entrance'), true)) {
        return true;
    }

    $destinations = array(
        'my_account', 'account_profile', 'account_email', 'account_security', 'account_invoices', 'address_book',
        'email_preferences', 'change_password', 'wishlist', 'order_view', 'affiliate_sign_up_form',
        'catalog_listing', 'catalog_item_view', 'order_form', 'shopping_cart', 'express_order',
        'shipping_address_and_arrival', 'shipping_method', 'billing_information', 'order_preview',
        'booking', 'comments', 'form_item_view', 'calendar_event_view', 'folder_view', 'photo_gallery',
    );

    return (array_intersect($widgets, array('login_form', 'forgot_password', 'set_password', 'registration', 'membership')) !== array())
        && (array_intersect($widgets, $destinations) === array());
}

/**
 * The rows of pages as pg_page_is_membership() reads them, one flag per page
 * id. Two queries: the pages, and the widgets their trees name. A page's own
 * tree wins over its style's, as in pg_page_tree_sql_expr(). Before the
 * upgrade that brought page trees the first query fails and no page counts.
 *
 * @param string $where SQL condition on the page table
 * @return array lower-case page name => array('id' => int, 'membership' => bool)
 */
function pg_membership_page_rows($where)
{
    $result = @mysqli_query(db::$con, "SELECT page.page_id, page.page_name, page.page_type, page.page_home,
            COALESCE(NULLIF(page.page_tree_json, ''), style.style_tree_json) AS tree
        FROM page
        LEFT JOIN style ON style.style_id = page.page_style
        WHERE " . $where);

    if (!$result) {
        return array();
    }

    $pages = array();
    $ids = array();

    while ($row = mysqli_fetch_assoc($result)) {
        preg_match_all('/"sharedId"\s*:\s*"?(\d+)/', (string) $row['tree'], $found);
        $row['shared'] = array_unique(array_map('intval', $found[1]));
        unset($row['tree']);
        $ids = array_merge($ids, $row['shared']);
        $pages[] = $row;
    }

    $types = array();

    if ($ids) {
        $result = @mysqli_query(db::$con, "SELECT id, system_region_config FROM shared_components
            WHERE id IN (" . implode(',', array_unique($ids)) . ") AND system_region_config LIKE '%regionType%'");

        while ($result && ($row = mysqli_fetch_assoc($result))) {
            $config = json_decode((string) $row['system_region_config'], true);

            if (is_array($config) && isset($config['regionType']) && is_string($config['regionType'])) {
                $types[(int) $row['id']] = $config['regionType'];
            }
        }
    }

    $rows = array();

    foreach ($pages as $page) {
        $rows[mb_strtolower((string) $page['page_name'], 'UTF-8')] = array(
            'id'         => (int) $page['page_id'],
            'membership' => pg_page_is_membership($page['page_type'], $page['page_home'] === 'yes',
                array_values(array_intersect_key($types, array_flip($page['shared'])))),
        );
    }

    return $rows;
}

/**
 * Whether each of a list of addresses on this site is a membership page.
 *
 * @param array $urls
 * @param array $prefixes language directory => language code
 * @return array of bool, in the order of $urls
 */
function pg_membership_page_flags(array $urls, array $prefixes)
{
    $parts = array();
    $names = array();

    foreach ($urls as $url) {
        $part = pg_return_address_parts($url, PATH, SOFTWARE_DIRECTORY, $prefixes);
        $parts[] = $part;

        // A name that is no UTF-8 names no page.
        if (($part['page'] !== '') && mb_check_encoding($part['page'], 'UTF-8')) {
            $names[mb_strtolower($part['page'], 'UTF-8')] = "'" . mysqli_real_escape_string(db::$con, $part['page']) . "'";
        }
    }

    $rows = $names ? pg_membership_page_rows('page.page_name IN (' . implode(',', $names) . ')') : array();
    $flags = array();

    foreach ($parts as $part) {
        $flags[] = ($part['script'] !== '')
            ? in_array($part['script'], pg_membership_scripts(), true)
            : !empty($rows[mb_strtolower($part['page'], 'UTF-8')]['membership']);
    }

    return $flags;
}

/**
 * Sends a GET for a membership page whose send_to is a membership page again
 * on to its plain address (pg_membership_redirect_target()) with a 301, and
 * ends the request; returns without a word for every other request. A request
 * without a send_to on this site asks the database nothing. The Location is a
 * path, so it stays on the host that was asked.
 *
 * router.php calls it for the pages and init.php for the screens of the
 * software directory, which the web server runs without the router.
 *
 * @param string   $request  the request's address
 * @param callable $prefixes () => language directory => language code
 * @param bool     $screens  only a screen of the software directory is asked about
 * @return void
 */
function pg_membership_redirect($request, $prefixes, $screens = false)
{
    $method = isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : '';

    if ((($method !== 'GET') && ($method !== 'HEAD')) || headers_sent() || (pg_url_send_to($request) === '')) {
        return;
    }

    $screen = in_array(pg_return_address_parts($request, PATH, SOFTWARE_DIRECTORY, array())['script'], pg_membership_scripts(), true);

    if ($screens && !$screen) {
        return;
    }

    $target = pg_membership_redirect_target($request, function ($urls) use ($prefixes) {
        return pg_membership_page_flags($urls, call_user_func($prefixes));
    });

    if ($target === '') {
        return;
    }

    header('Location: ' . $target, true, 301);
    exit();
}

/**
 * Whether the page this request draws is a membership page. Asked once per
 * request.
 *
 * @return bool
 */
function pg_request_is_membership_page()
{
    static $answers = array();

    $page_id = (int) pg_rendered_page();

    if (!isset($answers[$page_id])) {
        if ($page_id > 0) {
            $row = current(pg_membership_page_rows('page.page_id = ' . $page_id));
            $answers[$page_id] = !empty($row['membership']);
        } else {
            $parts = pg_return_address_parts(get_request_uri(), PATH, SOFTWARE_DIRECTORY, array());
            $answers[$page_id] = in_array($parts['script'], pg_membership_scripts(), true);
        }
    }

    return $answers[$page_id];
}

/**
 * The return address a sign-in, registration or password link of the page
 * being drawn carries, '' for none: on a membership page the send_to it was
 * opened with, on every other page its own address without its own send_to.
 *
 * @param string $fragment added to a page's own address ("#comments")
 * @return string
 */
function pg_visitor_return_url($fragment = '')
{
    if (pg_request_is_membership_page()) {
        return pg_url_send_to(get_request_uri());
    }

    return pg_url_without_send_to(get_request_uri()) . $fragment;
}
