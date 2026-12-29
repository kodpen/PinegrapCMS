<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Why the upgrade may be standing still. While a version is applied the
 * upgrade screen asks, beside the running request, how long the statement at
 * work has taken and whether the disk has room (install/index.php,
 * install_action=upgrade_watch). A server whose disk is full waits for space
 * without an answer, so nothing else would name the cause.
 *
 * The question may itself be asked while the server waits: it is answered
 * before the installer reads any table, reads only the server's list of
 * connections and its settings, and writes neither a file nor the session.
 * The answer is one word; no path and no size leaves the server.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// How long one statement runs before the screen speaks of it.
const PG_INSTALL_WATCH_SECONDS = 180;

// Less room than this is a full disk: a table grows by several megabytes at a time.
const PG_INSTALL_WATCH_ROOM = 10485760;

/**
 * The upgrade screen was drawn for an administrator: this session may ask,
 * for a day, about the run that holds this lock.
 *
 * @param string $lock install_lock_name()
 * @return void
 */
function pg_install_watch_allow($lock)
{
    $_SESSION['software']['install']['upgrade_watch'] = array('lock' => (string) $lock, 'until' => time() + 86400);
}

/**
 * The name of the lock this session may ask about, '' for none. Pure.
 *
 * @param array $session
 * @param mixed $token the posted token
 * @param int   $now
 * @return string
 */
function pg_install_watch_allowed(array $session, $token, $now)
{
    $kept = $session['software']['token'] ?? '';
    $watch = $session['software']['install']['upgrade_watch'] ?? null;

    if (!is_string($kept) || ($kept === '') || !is_string($token) || !hash_equals($kept, $token)
        || !is_array($watch) || !isset($watch['lock'], $watch['until']) || ($watch['until'] < $now)) {
        return '';
    }

    return (string) $watch['lock'];
}

/**
 * This install's session as it stands, without holding it or writing it.
 *
 * @return array
 */
function pg_install_watch_session()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/session_install.php');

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
 * How many seconds the statement of the run has taken, 0 between two
 * statements and when the run is gone. Pure.
 *
 * @param mixed $connection the id of the connection that holds the lock
 * @param array $processes  the rows of SHOW PROCESSLIST
 * @return int
 */
function pg_install_watch_seconds($connection, array $processes)
{
    foreach ($processes as $process) {
        if (((int) $connection > 0) && ((int) ($process['Id'] ?? 0) === (int) $connection)) {
            return (($process['Command'] ?? '') === 'Sleep') ? 0 : max(0, (int) ($process['Time'] ?? 0));
        }
    }

    return 0;
}

/**
 * What the screen says: '' nothing, 'slow' the step takes long, 'full' the
 * disk is full, 'maybe' the disk of the database cannot be read. Pure.
 *
 * @param int        $seconds  pg_install_watch_seconds()
 * @param float|null $database free bytes where the database keeps its tables
 * @param array      $others   free bytes of the other folders at work
 * @return string
 */
function pg_install_watch_state($seconds, $database, array $others)
{
    if ($seconds < PG_INSTALL_WATCH_SECONDS) {
        return '';
    }

    foreach (array_merge(array($database), $others) as $free) {
        if (($free !== null) && ($free < PG_INSTALL_WATCH_ROOM)) {
            return 'full';
        }
    }

    return ($database === null) ? 'maybe' : 'slow';
}

/**
 * Whether the database server runs on this machine, from DB_HOST. Pure.
 *
 * @param string $host a name or address, with a port or a socket, or with
 *                     mysqli's "p:" for a lasting connection
 * @return bool
 */
function pg_install_watch_local($host)
{
    $host = preg_replace('/^p:/', '', strtolower(trim((string) $host)));

    return preg_match('/^(|\.|localhost|127\.0\.0\.1|::1|\[::1\])(:(\d+|\/.*))?$/', $host) === 1;
}

/**
 * The free bytes of a folder's disk, null when they cannot be read: many
 * hosts switch disk_free_space() off, others keep the folder out of reach.
 *
 * @param string $folder
 * @return float|null
 */
function pg_install_watch_free($folder)
{
    if (((string) $folder === '') || !function_exists('disk_free_space')) {
        return null;
    }

    $free = @disk_free_space($folder);

    return ($free === false) ? null : (float) $free;
}

/**
 * The state of the run that holds the lock.
 *
 * @param string $lock
 * @return string pg_install_watch_state()
 */
function pg_install_watch_look($lock)
{
    $connection = mysqli_init();

    mysqli_options($connection, MYSQLI_OPT_CONNECT_TIMEOUT, 5);

    // PHP 7.2 and later; a server that gives no answer holds this request no longer.
    if (defined('MYSQLI_OPT_READ_TIMEOUT')) {
        mysqli_options($connection, constant('MYSQLI_OPT_READ_TIMEOUT'), 5);
    }

    if (!@mysqli_real_connect($connection, DB_HOST, DB_USERNAME, DB_PASSWORD, DB_DATABASE)) {
        return '';
    }

    $rows = function ($query) use ($connection) {
        $result = @mysqli_query($connection, $query);

        return ($result instanceof mysqli_result) ? mysqli_fetch_all($result, MYSQLI_ASSOC) : array();
    };

    $holder = $rows("SELECT IS_USED_LOCK('" . mysqli_real_escape_string($connection, $lock) . "') AS id");
    $seconds = pg_install_watch_seconds($holder[0]['id'] ?? null, $rows('SHOW PROCESSLIST'));

    if ($seconds < PG_INSTALL_WATCH_SECONDS) {
        mysqli_close($connection);
        return '';
    }

    $database = null;
    $others = array(pg_install_watch_free(PG_FUNCTIONS_DIR . '/data'));

    if (pg_install_watch_local(DB_HOST)) {
        $folders = array_column($rows("SHOW VARIABLES WHERE Variable_name IN ('datadir', 'tmpdir', 'log_bin_basename')"), 'Value', 'Variable_name');
        $database = pg_install_watch_free($folders['datadir'] ?? '');

        // The server may be given several folders for its temporary files.
        foreach (explode(PATH_SEPARATOR, (string) ($folders['tmpdir'] ?? '')) as $folder) {
            $others[] = pg_install_watch_free($folder);
        }

        $log = (string) ($folders['log_bin_basename'] ?? '');
        $others[] = pg_install_watch_free(($log === '') ? '' : dirname($log));
    }

    mysqli_close($connection);

    return pg_install_watch_state($seconds, $database, $others);
}

/**
 * Answers the screen's question. Whoever was not shown the upgrade screen
 * gets 403 and nothing else.
 *
 * @param mixed $token the posted token
 * @return void
 */
function pg_install_watch_answer($token)
{
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');

    $lock = pg_install_watch_allowed(pg_install_watch_session(), $token, time());

    if (($lock === '') || !defined('DB_HOST')) {
        header('HTTP/1.1 403 Forbidden');
        print '{"state":""}';
        return;
    }

    print json_encode(array('state' => pg_install_watch_look($lock)));
}
