<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Letting go of the session lock during a long read, and writing back what
 * the read changed after all.
 *
 * PHP's file session lets one request of a browser run at a time: every other
 * request of that browser waits in session_start() until the holder ends. A
 * request that reads the session at its start and then builds for seconds
 * (settings_pane.php) closes it with pg_session_release() before the build.
 * A build that still takes a one-shot value out of the session (a message a
 * connection left, a secret shown once, a test e-mail asked for) changes only
 * the copy in memory once the session is closed; pg_session_settle() opens
 * the session again for a moment and writes back exactly the parts that
 * changed, leaving whatever another request wrote meanwhile in place.
 * pg_session_reopen() opens it for the rest of the request instead. Both work
 * after the first output too, and neither writes to a session whose person
 * signed out meanwhile.
 *
 * Loaded by the requests that use it, not by functions.php.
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
 * How deep pg_session_changed_paths() looks before comparing a value whole:
 * deep enough to tell $_SESSION['software']['liveforms']['settings'] from the
 * other forms, so a write-back never carries more than the part that changed.
 */
const PG_SESSION_PATH_DEPTH = 3;

/**
 * The parts of a session that differ between two copies of it, each as the
 * list of keys that leads to it. Arrays are compared key by key down to
 * PG_SESSION_PATH_DEPTH levels; below that, and for any other value, the
 * value is compared whole. A key gone from $after is a change too. A path in
 * $skip (keys joined by "/") and everything under it is left out. Pure.
 *
 * @param array    $before
 * @param array    $after
 * @param string[] $skip
 * @param array    $prefix the keys above this level (recursion)
 * @return array[] paths, in the order met
 */
function pg_session_changed_paths($before, $after, $skip = array(), $prefix = array())
{
    $before = is_array($before) ? $before : array();
    $after  = is_array($after) ? $after : array();
    $paths  = array();

    foreach (array_keys($before + $after) as $key) {

        $path = array_merge($prefix, array($key));

        if (in_array(implode('/', $path), $skip, true)) {
            continue;
        }

        $in_before = array_key_exists($key, $before);
        $in_after  = array_key_exists($key, $after);

        // A part only one side has is one change, unless a skipped part lies
        // under it: then it is looked into against nothing, so that one stays
        // out.
        $before_list = !$in_before || is_array($before[$key]);
        $after_list  = !$in_after || is_array($after[$key]);
        $look_into   = ($in_before && $in_after) || pg_session_skip_under($path, $skip);

        if ($look_into && $before_list && $after_list && (count($path) < PG_SESSION_PATH_DEPTH)) {
            $paths = array_merge($paths, pg_session_changed_paths(
                $in_before ? $before[$key] : array(), $in_after ? $after[$key] : array(), $skip, $path));
            continue;
        }

        if (($in_before !== $in_after) || ($before[$key] !== $after[$key])) {
            $paths[] = $path;
        }
    }

    return $paths;
}

/**
 * Whether a skipped part lies below a path. Pure.
 *
 * @param array    $path
 * @param string[] $skip
 * @return bool
 */
function pg_session_skip_under($path, $skip)
{
    $under = implode('/', $path) . '/';

    foreach ($skip as $skipped) {
        if (strpos((string) $skipped, $under) === 0) {
            return true;
        }
    }

    return false;
}

/**
 * Copy the parts named by $paths from $source into $target: a part $source
 * holds is set, one it lacks is removed. Pure.
 *
 * @param array   $target
 * @param array   $source
 * @param array[] $paths  as pg_session_changed_paths() gives them
 * @return array $target with the parts copied
 */
function pg_session_apply_paths($target, $source, $paths)
{
    $target = is_array($target) ? $target : array();

    foreach ($paths as $path) {

        $from  = $source;
        $found = true;

        foreach ($path as $key) {
            if (!is_array($from) || !array_key_exists($key, $from)) {
                $found = false;
                break;
            }
            $from = $from[$key];
        }

        $last = array_pop($path);
        $node = &$target;

        foreach ($path as $key) {
            if (!isset($node[$key]) || !is_array($node[$key])) {
                if (!$found) {
                    // Nothing to remove under a part that is not there.
                    unset($node);
                    continue 2;
                }
                $node[$key] = array();
            }
            $node = &$node[$key];
        }

        if ($found) {
            $node[$last] = $from;
        } else {
            unset($node[$last]);
        }

        unset($node);
    }

    return $target;
}

/**
 * Write the session and let go of its lock, keeping $_SESSION readable in
 * memory. What is written to $_SESSION after this stays in this request
 * unless pg_session_settle() writes it back.
 *
 * The browser has the session's cookie already, so the request sends none
 * from here on: PHP then opens the session again after the first output too,
 * and a late answer never replaces the cookie of a newer sign-in.
 *
 * @param array[] $leave parts (key paths) the stored session drops now while
 *                       this request still reads them: a hand-over read once
 * @return array|null the session as written, for pg_session_settle(); null
 *                    when no session was open
 */
function pg_session_release($leave = array())
{
    if (!function_exists('session_status') || (session_status() !== PHP_SESSION_ACTIVE)) {
        return null;
    }

    $memory   = $_SESSION;
    $_SESSION = pg_session_apply_paths($_SESSION, array(), $leave);
    $written  = $_SESSION;

    session_write_close();

    if (!headers_sent()) {
        pg_ini_set('session.use_cookies', '0');
        pg_ini_set('session.cache_limiter', '');
    }

    $_SESSION = $memory;

    return $written;
}

/**
 * Open the session again after pg_session_release() and keep it open, with
 * $_SESSION holding what is stored now: pg_session_settle() first when this
 * request changed anything meanwhile. A session that ended meanwhile, or
 * holds another person now, is left alone: $_SESSION keeps the copy in
 * memory, which is stored nowhere.
 *
 * @param array|null $written what pg_session_release() returned
 * @return bool whether the session is open
 */
function pg_session_reopen($written)
{
    if (!is_array($written) || (session_status() !== PHP_SESSION_NONE)) {
        return session_status() === PHP_SESSION_ACTIVE;
    }

    // Still sending a cookie (output began before the release, or the host
    // keeps ini_set() from working): PHP refuses to start a session now.
    if (headers_sent() && ini_get('session.use_cookies')) {
        return false;
    }

    $memory = $_SESSION;

    if (!@pg_session_install_open()) {
        $_SESSION = $memory;

        return false;
    }

    $person = $written['sessionuserid'] ?? null;

    if (!empty($person) && ((string) ($_SESSION['sessionuserid'] ?? '') !== (string) $person)) {
        // Signed out, the id is gone and PHP has just made an empty session
        // no browser knows; another person's is closed as it was.
        empty($_SESSION['sessionuserid']) ? session_destroy() : session_abort();
        $_SESSION = $memory;

        return false;
    }

    return true;
}

/**
 * Write back what changed in $_SESSION since pg_session_release(): the
 * session is opened again for a moment, only the changed parts are copied
 * into it and it is closed. Nothing changed (the usual case) costs no lock.
 * $_SESSION then holds the stored session with those parts.
 *
 * @param array|null $written what pg_session_release() returned
 * @param string[]   $skip    parts never written back (keys joined by "/")
 * @return int the number of parts written back
 */
function pg_session_settle($written, $skip = array())
{
    if (!is_array($written) || (session_status() !== PHP_SESSION_NONE)) {
        return 0;
    }

    $memory = $_SESSION;
    $paths  = pg_session_changed_paths($written, $memory, $skip);

    if (!$paths || !pg_session_reopen($written)) {
        return 0;
    }

    $_SESSION = pg_session_apply_paths($_SESSION, $memory, $paths);

    session_write_close();

    return count($paths);
}
