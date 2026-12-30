<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The session of an install that shares its host with others: the name and
 * path of the session cookie, and the mark that says which install a session
 * belongs to.
 *
 * An install at the root of the host keeps the cookie the server is set up
 * with. One in a subfolder names the cookie after its folder and gives it the
 * folder as its path. Every place that opens the session does it through
 * pg_session_install_open().
 *
 * Runs before the database, and in get_file.php and the installer too, so it
 * reads no setting and calls no other module but ini_set.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/ini_set.php');

/**
 * The key of $_SESSION that holds the mark of the install.
 */
const PG_SESSION_INSTALL_KEY = 'pg_install';

/**
 * The install's folder in the address, as PATH holds it: "/" or "/shop/".
 * For a script of the software folder that needs it before PATH is defined.
 * Pure.
 *
 * @param string $script_name        SCRIPT_NAME
 * @param string $software_directory the software folder's name
 * @return string
 */
function pg_session_install_folder($script_name, $software_directory)
{
    $position = mb_strripos((string) $script_name, '/' . $software_directory);

    return ($position === false) ? '/' : mb_substr((string) $script_name, 0, $position) . '/';
}

/**
 * The folder of the install that answers this request.
 *
 * @return string
 */
function pg_session_install_current_folder()
{
    return defined('PATH') ? PATH : pg_session_install_folder(
        isset($_SERVER['SCRIPT_NAME']) ? $_SERVER['SCRIPT_NAME'] : '', basename(PG_FUNCTIONS_DIR));
}

/**
 * The name of the session cookie. The address keeps the letter case it was
 * typed in, so the folder is read without regard to it. Pure.
 *
 * @param string $server_name the name the server is set up with
 * @param string $folder      PATH
 * @return string
 */
function pg_session_install_name($server_name, $folder)
{
    if (trim((string) $folder, '/') === '') {
        return (string) $server_name;
    }

    return $server_name . '_' . substr(sha1(mb_strtolower(trim((string) $folder, '/'), 'UTF-8')), 0, 10);
}

/**
 * The path of the session cookie, spelled as the browser asked for it, since
 * the browser compares it letter for letter. An empty string leaves the
 * server's own: at the root, and where the visited address does not start
 * with the folder (a rewrite hides it, or it is written with percent codes),
 * as the browser would not send the cookie back. Pure.
 *
 * @param string $folder      PATH
 * @param string $request_uri the address as the browser sent it
 * @return string
 */
function pg_session_install_path($folder, $request_uri)
{
    $folder = (string) $folder;

    if (trim($folder, '/') === '') {
        return '';
    }

    $asked = substr((string) preg_replace('~^https?://[^/]*~i', '', (string) $request_uri), 0, strlen($folder));

    if ((strcasecmp($asked, $folder) !== 0) || preg_match('/[;,\s\x00-\x1f\x7f-\xff]/', $asked)) {
        return '';
    }

    return $asked;
}

/**
 * The mark of this install: its software folder on the disk, hashed.
 *
 * @return string
 */
function pg_session_install_mark()
{
    return substr(sha1(PG_FUNCTIONS_DIR), 0, 16);
}

/**
 * Whether a session belongs to another install. One without a mark is this
 * install's own. Pure.
 *
 * @param array  $session
 * @param string $mark    pg_session_install_mark()
 * @return bool
 */
function pg_session_install_foreign(array $session, $mark)
{
    return isset($session[PG_SESSION_INSTALL_KEY]) && ($session[PG_SESSION_INSTALL_KEY] !== $mark);
}

/**
 * The name the server is set up with, which was every install's before one in
 * a subfolder had its own.
 *
 * @param string|null $name pg_session_install_cookie() keeps it here
 * @return string
 */
function pg_session_install_server_name($name = null)
{
    static $kept = null;

    if ($name !== null) {
        $kept = $name;
    }

    return ($kept === null) ? (string) session_name() : $kept;
}

/**
 * Sets the name and path of the session cookie for the rest of the request.
 * For a place that needs the name without opening the session;
 * pg_session_install_open() calls it itself. Only the first call acts, and
 * nothing is changed in a session that is already open.
 *
 * @return void
 */
function pg_session_install_cookie()
{
    static $done = false;

    if ($done || (session_status() === PHP_SESSION_ACTIVE)) {
        return;
    }

    $done = true;
    $folder = pg_session_install_current_folder();
    $name = pg_session_install_name(session_name(), $folder);

    if ($name === session_name()) {
        return;
    }

    pg_session_install_server_name(session_name());
    session_name($name);

    $path = pg_session_install_path($folder, isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '');

    if ($path !== '') {
        pg_ini_set('session.cookie_path', $path);
    }
}

/**
 * This install's session as it stands, without holding it, writing it or
 * sending a cookie: for a request that asks beside a long one, which keeps
 * the session open.
 *
 * @return array empty without a session of this install
 */
function pg_session_install_read()
{
    pg_session_install_cookie();

    $id = $_COOKIE[session_name()] ?? '';

    if (!is_string($id) || (preg_match('/^[A-Za-z0-9,-]{16,256}$/', $id) !== 1)) {
        return array();
    }

    // The id is given by hand, so no cookie is sent back.
    session_id($id);

    if (!@session_start(array('read_and_close' => true, 'use_cookies' => 0) + pg_ini_session_options())) {
        return array();
    }

    return pg_session_install_foreign($_SESSION, pg_session_install_mark()) ? array() : $_SESSION;
}

/**
 * Opens the session, in place of session_start(): with this install's cookie,
 * and only a session of this install. Another install's session is closed as
 * it was found, nothing written, and an empty one is started under a new id.
 *
 * @return bool whether a session is open
 */
function pg_session_install_open()
{
    pg_session_install_cookie();

    if (!session_start(pg_ini_session_options())) {
        return false;
    }

    $mark = pg_session_install_mark();

    if (pg_session_install_foreign($_SESSION, $mark)) {
        session_abort();
        $_SESSION = array();
        session_id(session_create_id());

        if (!session_start(pg_ini_session_options())) {
            return false;
        }
    }

    $_SESSION[PG_SESSION_INSTALL_KEY] = $mark;

    return true;
}

/**
 * Goes on in a fresh, empty session under an id of its own and leaves the
 * open one as it is, for a request that already waits for its lock.
 *
 * @return bool
 */
function pg_session_install_open_fresh()
{
    session_write_close();
    $_SESSION = array();
    session_id(session_create_id());

    return pg_session_install_open();
}

/**
 * Whether install/index.php?automated_upgrade=true shows the plain upgrade
 * screen, where an administrator signs in, in place of refusing. An older
 * release's updater sends the administrator to that address, and in a
 * subfolder the session they were signed in with is not this install's. Every
 * other request without a key or an administrator is refused. Pure.
 *
 * @param string $method      REQUEST_METHOD
 * @param array  $request     $_REQUEST
 * @param array  $cookies     $_COOKIE
 * @param string $own_name    the install's cookie name
 * @param string $server_name the name the server is set up with
 * @param bool   $behind      whether the database is behind the code
 * @return bool
 */
function pg_session_install_upgrade_plain($method, array $request, array $cookies, $own_name, $server_name, $behind)
{
    return ($method === 'GET')
        && !array_key_exists('secret', $request)
        && ($own_name !== $server_name)
        && !isset($cookies[$own_name])
        && $behind;
}
