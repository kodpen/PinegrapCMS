<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The sign-in cookie, which holds a token of auth_tokens: its name and path,
 * and the one place that reads, writes and clears it.
 *
 * An install at the root of the host uses software[auth] on "/". One in a
 * subfolder follows its session (session_install.php): the name carries the
 * folder, software[auth_<ten letters and digits>], and the path is the folder.
 *
 * In a subfolder a sign-in from before that rule arrives as software[auth].
 * When its token is in this database it is issued again under the install's
 * own name; when it is not, it is another install's and is left alone. That
 * read (pg_sign_in_cookie_former_here() and its callers) goes out together
 * with session_payment_bridge.php when the next version opens.
 *
 * Runs in get_file.php too, which does not load functions.php, so it calls
 * nothing of it. Loaded by request_scheme.php, which every entry point asks
 * for; pg_auth_token_row_is_web() is includes/authentication.php's.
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

/**
 * The key of the sign-in cookie in $_COOKIE['software'] at the root of the
 * host, and of every install before one in a subfolder had its own.
 */
const PG_SIGN_IN_COOKIE_KEY = 'auth';

/**
 * This install's key in $_COOKIE['software'].
 *
 * @return string
 */
function pg_sign_in_cookie_key()
{
    return pg_session_install_name(PG_SIGN_IN_COOKIE_KEY, pg_session_install_current_folder());
}

/**
 * The cookie's name as the browser keeps it.
 *
 * @param string|null $key one of $_COOKIE['software'], null for this install's
 * @return string
 */
function pg_sign_in_cookie_name($key = null)
{
    return 'software[' . (($key === null) ? pg_sign_in_cookie_key() : $key) . ']';
}

/**
 * The cookie's path: the install's folder, "/" at the root of the host and
 * where a rewrite hides the folder.
 *
 * @return string
 */
function pg_sign_in_cookie_path()
{
    $path = pg_session_install_path(pg_session_install_current_folder(), isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '');

    return ($path === '') ? '/' : $path;
}

/**
 * What the browser sent under a key, '' for nothing or for anything but text.
 *
 * @param string $key
 * @return string
 */
function pg_sign_in_cookie_value($key)
{
    return (isset($_COOKIE['software']) && is_array($_COOKIE['software']) && isset($_COOKIE['software'][$key]) && is_string($_COOKIE['software'][$key]))
        ? $_COOKIE['software'][$key] : '';
}

/**
 * The auth_tokens row a cookie value names, null when there is none, when the
 * value is not a token's, or while the table is not there.
 *
 * @param string $value
 * @return array|null
 */
function pg_sign_in_cookie_row($value)
{
    if (!preg_match('/^([a-f0-9]{24}):[a-f0-9]{64}$/D', $value, $match) || !class_exists('db', false) || !db::$con) {
        return null;
    }

    $result = @mysqli_query(db::$con, "SELECT * FROM auth_tokens WHERE selector = '" . $match[1] . "'");
    $row = $result ? mysqli_fetch_assoc($result) : null;

    return is_array($row) ? $row : null;
}

/**
 * Whether the browser also sent software[auth] with a token of this database,
 * in an install that has a name of its own. Whatever revokes a token asks
 * first: the answer is kept for the request, so the cookie can still be
 * cleared after its row is gone.
 *
 * @return bool
 */
function pg_sign_in_cookie_former_here()
{
    static $here = array();

    $value = pg_sign_in_cookie_value(PG_SIGN_IN_COOKIE_KEY);

    if (($value === '') || (pg_sign_in_cookie_key() === PG_SIGN_IN_COOKIE_KEY)) {
        return false;
    }

    if (!isset($here[$value])) {
        $here[$value] = (pg_sign_in_cookie_row($value) !== null);
    }

    return $here[$value];
}

/**
 * Whether a row still signs in the browser that sent the value: a website
 * session, not expired, and the value's second half is its. Pure.
 *
 * @param array|null $row   pg_sign_in_cookie_row()
 * @param string     $value
 * @param int        $now
 * @return bool
 */
function pg_sign_in_cookie_row_valid($row, $value, $now)
{
    return is_array($row)
        && pg_auth_token_row_is_web($row)
        && ((int) $row['expires_at'] >= $now)
        && hash_equals((string) $row['validator_hash'], hash('sha256', substr((string) $value, 25)));
}

/**
 * The value of this install's sign-in cookie, '' when the browser sent none.
 *
 * In a subfolder a sign-in from before the install had a name of its own is
 * issued again under that name, once: the next request brings it. It lasts
 * until the browser closes, as the row does not say whether the sign-in was
 * to be remembered; software[auth] keeps the time it was given, so a
 * remembered browser is taken over again when it is opened next.
 *
 * May send a cookie: ask it last in a condition.
 *
 * @return string
 */
function pg_sign_in_cookie()
{
    $key = pg_sign_in_cookie_key();
    $own = pg_sign_in_cookie_value($key);

    if (($own !== '') || !pg_sign_in_cookie_former_here()) {
        return $own;
    }

    $former = pg_sign_in_cookie_value(PG_SIGN_IN_COOKIE_KEY);

    // Read again, not from what was kept: the token may have been revoked
    // earlier in this request.
    if (!pg_sign_in_cookie_row_valid(pg_sign_in_cookie_row($former), $former, time())) {
        return '';
    }

    pg_sign_in_cookie_send($key, $former, 0, pg_sign_in_cookie_path());
    $_COOKIE['software'][$key] = $former;

    return $former;
}

/**
 * The first half of the sign-in cookie, which names the token's row and is no
 * secret. '' when the browser sent none.
 *
 * @return string
 */
function pg_sign_in_cookie_selector()
{
    $parts = explode(':', pg_sign_in_cookie(), 2);

    return $parts[0];
}

/**
 * Whether a request carries a sign-in cookie of any install of the host. For
 * the page cache, which runs before the database and serves no copy to such a
 * request. Pure.
 *
 * @param array $cookies $_COOKIE
 * @return bool
 */
function pg_sign_in_cookie_sent(array $cookies)
{
    if (!isset($cookies['software']) || !is_array($cookies['software'])) {
        return false;
    }

    foreach (array_keys($cookies['software']) as $key) {
        if (((string) $key === PG_SIGN_IN_COOKIE_KEY) || (strpos((string) $key, PG_SIGN_IN_COOKIE_KEY . '_') === 0)) {
            return true;
        }
    }

    return false;
}

/**
 * Sends one cookie, HttpOnly, and Secure when the visitor's own connection is
 * https (pg_request_is_https() says why the proxy is taken at its word; it is
 * not there in get_file.php). An empty value clears the cookie. Nothing once
 * the page has started to go out.
 *
 * @param string $key     of $_COOKIE['software']
 * @param string $value
 * @param int    $expires 0 for until the browser closes
 * @param string $path
 * @return void
 */
function pg_sign_in_cookie_send($key, $value, $expires, $path)
{
    if (headers_sent()) {
        return;
    }

    if ($value === '') {
        setcookie(pg_sign_in_cookie_name($key), '', time() - 1000, $path);
        return;
    }

    $secure = (!empty($_SERVER['HTTPS']) && (strtolower((string) $_SERVER['HTTPS']) !== 'off'))
        || (isset($_SERVER['SERVER_PORT']) && ((int) $_SERVER['SERVER_PORT'] === 443))
        || pg_forwarded_https($_SERVER);

    setcookie(pg_sign_in_cookie_name($key), $value, $expires, $path, '', $secure, true);
}

/**
 * Writes this install's sign-in cookie. A software[auth] with a token of this
 * database is cleared with it: it would bring the earlier sign-in back after
 * a sign-out of this one.
 *
 * @param string $value   selector:validator
 * @param int    $expires 0 for until the browser closes
 * @return void
 */
function pg_sign_in_cookie_set($value, $expires)
{
    pg_sign_in_cookie_clear_former();
    pg_sign_in_cookie_send(pg_sign_in_cookie_key(), $value, $expires, pg_sign_in_cookie_path());
}

/**
 * Clears this install's sign-in cookie, and software[auth] when its token is
 * of this database. Another install's is left alone.
 *
 * @return void
 */
function pg_sign_in_cookie_clear()
{
    $key = pg_sign_in_cookie_key();

    pg_sign_in_cookie_clear_former();

    // "/" as well: an address where a rewrite hides the folder wrote it there.
    foreach (array_unique(array(pg_sign_in_cookie_path(), '/')) as $path) {
        pg_sign_in_cookie_send($key, '', 0, $path);
    }

    unset($_COOKIE['software'][$key]);
}

/**
 * Clears a software[auth] whose token is of this database, in an install that
 * has a name of its own.
 *
 * @return void
 */
function pg_sign_in_cookie_clear_former()
{
    if (pg_sign_in_cookie_former_here()) {
        pg_sign_in_cookie_send(PG_SIGN_IN_COOKIE_KEY, '', 0, '/');
        unset($_COOKIE['software'][PG_SIGN_IN_COOKIE_KEY]);
    }
}
