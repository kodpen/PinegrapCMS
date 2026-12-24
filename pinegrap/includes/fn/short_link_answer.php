<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * How a short link answers for its destination: a short link answers for a
 * destination the visitor may not open as that destination's own address does.
 *
 * router.php asks what is left to ask (pg_short_link_destination_check()):
 * nothing for a page or file every visitor may open, whose link redirects at
 * once. Otherwise it keeps the link's answer (pg_short_link_answer()) and
 * hands the request to the script behind the destination's own address.
 * get_page.php and get_file.php run their own checks, which refuse, ask for a
 * sign-in or answer 404 as they always do, and call
 * pg_short_link_answer_open() where the checks are behind: there the visit is
 * counted, a one-time link is spent and the visitor is sent on.
 *
 * Loaded with short_link_redirects.php, by the router and get_file.php too,
 * which have no functions.php: the queries here are written without its
 * helpers, their values cast or escaped on the connection.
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
 * The page types get_page.php asks something of the visitor for before it
 * draws them, whatever their folder allows: a sign-in, or a move elsewhere.
 *
 * @return string[]
 */
function pg_short_link_asking_page_types()
{
    return array('login', 'logout', 'registration entrance', 'membership entrance', 'my account',
        'my account profile', 'view order', 'affiliate sign up form', 'custom form', 'form item view');
}

/**
 * The access type of a folder, by the rule every page and file is held to
 * (pg_folder_access_resolve()), for the router too, which has none of the
 * database helpers get_access_control_type() reads with.
 *
 * @param int $folder_id
 * @return string '' when the folders could not be read
 */
function pg_short_link_folder_access($folder_id)
{
    static $tree = null;

    if ($tree === null) {
        require_once(PG_FUNCTIONS_DIR . '/includes/authentication.php');

        $tree = array('rows' => array(), 'bin' => 0);
        $result = mysqli_query(db::$con, "SELECT folder_id, folder_parent, folder_access_control_type FROM folder");

        while ($result && ($row = mysqli_fetch_assoc($result))) {
            $tree['rows'][$row['folder_id']] = $row;
        }

        $config = function_exists('waf_config_row') ? waf_config_row() : null;
        $bin = is_array($config) ? (int) ($config['recycle_folder_id'] ?? 0) : 0;
        $tree['bin'] = isset($tree['rows'][$bin]) ? $bin : 0;
    }

    return $tree['rows'] ? (string) pg_folder_access_resolve($tree['rows'], $folder_id, $tree['bin']) : '';
}

/**
 * Whether every visitor may open a page: nothing is left to ask at its own
 * address, so a link to it sends the visitor on at once. Anything else is
 * left to get_page.php. Pure.
 *
 * @param array  $page   page_type and folder_archived
 * @param string $access the access type of its folder
 * @return bool
 */
function pg_short_link_page_is_open($page, $access)
{
    return ($access === 'public')
        && ((string) ($page['folder_archived'] ?? '') !== '1')
        && !in_array((string) ($page['page_type'] ?? ''), pg_short_link_asking_page_types(), true);
}

/**
 * Whether every visitor may open a file, as pg_short_link_page_is_open()
 * tells it of a page: a plain file of a public folder. Documents, attachments
 * and what a conversation carries have rules of their own in get_file.php.
 * Pure.
 *
 * @param array  $file   name, folder and attachment
 * @param string $access the access type of its folder
 * @return bool
 */
function pg_short_link_file_is_open($file, $access)
{
    return ($access === 'public')
        && ((int) ($file['folder'] ?? 0) > 0)
        && ((int) ($file['attachment'] ?? 0) === 0)
        && (preg_match('/^(?:erp-|ws-|dkim\.key$)/i', (string) ($file['name'] ?? '')) !== 1);
}

/**
 * What an address on this site opens, looked up as router.php does: a file,
 * else a page by the whole name or by its first segment.
 *
 * @param string $name  the path below the site, decoded, without a language
 * @param string $kind  '' for both, 'file' or 'page' for one of them
 * @return array|null script (file or page), open (every visitor may), item
 *                    (a segment follows the page's name), access (its
 *                    folder's access type); null for none
 */
function pg_short_link_address_target($name, $kind = '')
{
    $name = (string) $name;
    $escaped = mysqli_real_escape_string(db::$con, $name);

    if ($kind !== 'page') {
        $result = mysqli_query(db::$con, "SELECT id, name, folder, attachment FROM files WHERE name = '" . $escaped . "'");
        $file = $result ? mysqli_fetch_assoc($result) : null;

        if (is_array($file)) {
            $access = pg_short_link_folder_access((int) $file['folder']);
            $open = pg_short_link_file_is_open($file, $access);

            // Before the chat's tables exist the query fails and nothing is one.
            if ($open) {
                $chat = @mysqli_query(db::$con, "SELECT 1 FROM chat_messages WHERE attachment_file_id = '" . (int) $file['id'] . "' LIMIT 1");
                $open = !$chat || (mysqli_num_rows($chat) === 0);
            }

            return array('script' => 'file', 'open' => $open, 'item' => false, 'access' => $access);
        }

        if ($kind === 'file') {
            return null;
        }

        // Another short link answers for its own destination.
        $result = mysqli_query(db::$con, "SELECT id FROM short_links WHERE name = '" . $escaped . "' LIMIT 1");

        if ($result && (mysqli_num_rows($result) > 0)) {
            return null;
        }
    }

    foreach (array_unique(array($name, (string) strtok($name, '/'))) as $page_name) {
        if ($page_name === '') {
            continue;
        }

        $result = mysqli_query(db::$con, "SELECT page.page_type, page.page_folder, folder.folder_archived
            FROM page
            LEFT JOIN folder ON page.page_folder = folder.folder_id
            WHERE page.page_name = '" . mysqli_real_escape_string(db::$con, $page_name) . "'");
        $page = $result ? mysqli_fetch_assoc($result) : null;

        if (is_array($page)) {
            $access = pg_short_link_folder_access((int) $page['page_folder']);

            return array(
                'script' => 'page',
                'open' => pg_short_link_page_is_open($page, $access),
                'item' => ($page_name !== $name),
                'access' => $access,
            );
        }
    }

    return null;
}

/**
 * Whether an address's query names something on the page besides the campaign
 * it came with: a record by its code, an order, a page of a list. Pure.
 *
 * @param string $url
 * @return bool
 */
function pg_short_link_query_names_item($url)
{
    parse_str((string) parse_url((string) $url, PHP_URL_QUERY), $query);

    foreach (array_keys($query) as $key) {
        if ((preg_match('/^utm_/', (string) $key) !== 1) && !in_array((string) $key, array('t', 'a', 'o', 'fbclid', 'gclid', 'ttclid'), true)) {
            return true;
        }
    }

    return false;
}

/**
 * What has to let the visitor in before a link sends them on: a short link
 * answers for a destination the visitor may not open as that destination's
 * own address does. The router hands the request to the script that answers
 * the destination's own address (get_page.php, get_file.php), and that script
 * sends the visitor on once its checks are behind (pg_short_link_answer_open()).
 *
 * @param array  $link     A short_links row, as pg_short_link_location() takes it
 * @param string $location pg_short_link_location()'s address
 * @param string $hostname this site's host name
 * @param string $base     the site's base path (PATH)
 * @param array  $prefixes language prefix => code the site serves
 * @return array|null script, name (what the script is asked for), open, item
 *                    (known only once the page is drawn), language (the
 *                    address's prefix); null when nothing is left to ask
 */
function pg_short_link_destination_check($link, $location, $hostname, $base, $prefixes)
{
    $type = (string) ($link['destination_type'] ?? '');
    $language = '';

    if ($type === 'file') {
        $name = (string) ($link['file_name'] ?? '');
        $target = pg_short_link_address_target($name, 'file');
    } elseif ($type === 'url') {
        $parts = parse_url((string) $location);
        $port = (int) ($parts['port'] ?? 0);

        // Another port of this host is another site.
        if (($port > 0) && ($port !== (int) parse_url('http://' . $hostname, PHP_URL_PORT)) && !in_array($port, array(80, 443), true)) {
            return null;
        }

        $name = pg_short_link_url_name($location, $hostname, $base, $prefixes);

        if (($name === null) || ($name === '')) {
            return null;
        }

        $full = (string) pg_short_link_url_name($location, $hostname, $base, array());
        $language = ($full !== $name) ? (string) strtok($full, '/') : '';
        $target = pg_short_link_address_target($name);

        if (($target !== null) && ($target['script'] === 'page')) {
            $target['item'] = $target['item'] || pg_short_link_query_names_item($link['url'] ?? '');
        }
    } else {
        $name = (string) ($link['page_name'] ?? '');
        $target = pg_short_link_address_target($name, 'page');
        $item = ($type === 'product_group') ? (string) ($link['product_group_address_name'] ?? '')
            : (($type === 'product') ? (string) ($link['product_address_name'] ?? '') : '');

        if (($target !== null) && in_array($type, array('product_group', 'product'), true)) {
            $target['item'] = true;
            $name .= '/' . $item;
        }
    }

    if (($target === null) || ($target['open'] && !$target['item'])) {
        return null;
    }

    return $target + array('name' => $name, 'language' => $language);
}

/**
 * Whether an address a link leads to is a page or a file of this site whose
 * folder is not open to everyone, for the note on the link's screens.
 *
 * @param string $url as stored
 * @return bool
 */
function pg_short_link_url_asks($url)
{
    if (trim((string) $url) === '') {
        return false;
    }

    $name = pg_short_link_url_name($url, HOSTNAME_SETTING, PATH);
    $target = in_array($name, array(null, ''), true) ? null : pg_short_link_address_target($name);

    return ($target !== null) && !in_array($target['access'], array('', 'public'), true);
}

/**
 * The answer of the short link this request came through, while the
 * destination's own checks run.
 *
 * @param array|null|false $set the answer to keep: id, counts ('once' spends
 *                              the link, 'visit' counts the visit, ''), and
 *                              for a link that sends the visitor on location
 *                              and code; item and open as
 *                              pg_short_link_destination_check() tells them.
 *                              null to forget it, false to read it
 * @return array|null
 */
function pg_short_link_answer($set = false)
{
    static $answer = null;

    if ($set !== false) {
        $answer = is_array($set) ? ($set + array('id' => 0, 'counts' => '', 'location' => '', 'code' => 302, 'item' => false, 'open' => false)) : null;
    }

    return $answer;
}

/**
 * Whether the visitor is sent on once the destination has let them in: what
 * is drawn meanwhile is seen by nobody.
 *
 * @return bool
 */
function pg_short_link_answer_waits()
{
    $answer = pg_short_link_answer();

    return ($answer !== null) && ($answer['location'] !== '');
}

/**
 * Whether such a visitor comes by a page every visitor may open: the visit
 * and the language are then the business of the address they are sent to.
 *
 * @return bool
 */
function pg_short_link_answer_passes()
{
    return pg_short_link_answer_waits() && pg_short_link_answer()['open'];
}

/**
 * Whether only the drawn page says that the destination is there: a product,
 * a product group or a record on the page.
 *
 * @return bool
 */
function pg_short_link_answer_item()
{
    $answer = pg_short_link_answer();

    return ($answer !== null) && $answer['item'];
}

/**
 * The destination has let the visitor in: the visit is counted, a one-time
 * link is spent, and a link that sends visitors on does. Asked where a
 * script's checks are behind; does nothing without a link, and once. A
 * visitor who got the sign-in or an error never gets here, so the link is
 * still theirs to open.
 *
 * @return void
 */
function pg_short_link_answer_open()
{
    $answer = pg_short_link_answer();

    if ($answer === null) {
        return;
    }

    pg_short_link_answer(null);

    $id = (int) $answer['id'];
    $now = time();

    if ($answer['counts'] === 'once') {
        // Spent by the first request that gets here: one UPDATE on the row
        // that still has no used_at, so of two at once only one changes it.
        mysqli_query(db::$con, "UPDATE short_links SET used_at = '" . $now . "', use_count = use_count + 1, last_used_at = '" . $now . "'
            WHERE id = '" . $id . "' AND used_at = 0");

        if (mysqli_affected_rows(db::$con) !== 1) {
            pg_short_link_gone('used');
        }
    } elseif ($answer['counts'] === 'visit') {
        mysqli_query(db::$con, "UPDATE short_links SET use_count = use_count + 1, last_used_at = '" . $now . "' WHERE id = '" . $id . "'");
    }

    if ($answer['location'] === '') {
        return;
    }

    // The next visitor may be one the destination does not let in.
    header('Cache-Control: private, no-store');
    header('Location: ' . $answer['location'], true, (int) $answer['code']);
    exit();
}

/**
 * A short link that no longer opens: to the page that says so.
 *
 * @param string $why used | expired
 * @return void
 */
function pg_short_link_gone($why)
{
    header('Location: ' . PATH . SOFTWARE_DIRECTORY . '/short_link_gone.php?r=' . (($why === 'used') ? 'used' : 'expired'), true, 302);
    exit();
}
