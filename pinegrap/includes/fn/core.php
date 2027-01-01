<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// A module of functions.php: Database access, escaping, JSON, dates, strings, HTTP answers and the other helpers every screen relies on. Loaded first.
//
// Loaded by functions.php through require_once, never on its own. The
// functions were moved here from functions.php as they were; PG_FUNCTIONS_DIR
// is the software directory (what dirname(__FILE__) was in functions.php),
// see the note at the top of functions.php.
if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}


// Fixes an issue that broke access to the settings page that occurred in some php versions.(php version < 7.3)
if (!function_exists("array_key_last")) {
    function array_key_last($array)
    {
        if (!is_array($array) || empty($array)) {
            return NULL;
        }
        return array_keys($array)[count($array) - 1];
    }
}

function array_map_recursive($callback, $array)
{
    // If not an array, apply callback directly (handles scalars and objects gracefully).
    if (!is_array($array)) {
        return is_scalar($array) || is_null($array) ? $callback($array) : $array;
    }
    $r = array();
    foreach ($array as $key => $value) {
        if (is_array($value)) {
            $r[$key] = array_map_recursive($callback, $value);
        } else {
            // apply callback for scalar values; leave objects/other types untouched
            if (is_scalar($value) || is_null($value)) {
                $r[$key] = $callback($value);
            } else {
                $r[$key] = $value;
            }
        }
    }
    return $r;
}
function array_stripslashes($array)
{
    if (is_array($array)) {
        return array_map_recursive('stripslashes', $array);
    }
    if (is_scalar($array) || is_null($array)) {
        return stripslashes($array);
    }
    return $array;
}
function db_connect()
{
    // Create a class to hold the MySQL connection object so that we can access it anywhere.
    // We check if class already exists, because something might run this function multiple times.
    if (!class_exists('db')) {
        class db
        {
            public static $con;
        }
    }

    // If there's already a working connection, return early. A trivial query
    // tells whether it is alive: mysqli_ping() is deprecated since PHP 8.4,
    // and on a closed connection PHP 8 throws instead of returning false.
    if (isset(db::$con) && db::$con) {
        try {
            $ping = @mysqli_query(db::$con, 'SELECT 1');
        } catch (Throwable $e) {
            $ping = false;
        }
        if ($ping) {
            if ($ping instanceof mysqli_result) {
                mysqli_free_result($ping);
            }
            return;
        }
    }

    // Attempt connection.
    //
    // The try/catch is load-bearing, not defensive decoration. Since PHP 8.1
    // mysqli reports errors as exceptions by default, and @ suppresses
    // diagnostics but not exceptions -- so on any modern PHP the else branch
    // below had become unreachable and a failed connection ended the request
    // as an uncaught fatal with a full stack trace. During a connection
    // exhaustion incident that is one stack trace per request, which fills the
    // error log faster than anyone can read it.
    $connect_errno = 0;
    $connect_error = '';

    // Through the guard when it is loaded: it retries a momentary refusal
    // before anything is treated as an outage (see pg_db_guard_connect()).
    // Scripts that include functions.php without init.php connect directly,
    // as they always have.
    if (function_exists('pg_db_guard_connect')) {
        $connect_attempt = pg_db_guard_connect(DB_HOST, DB_USERNAME, DB_PASSWORD, DB_DATABASE);
        db::$con = $connect_attempt[0];
        $connect_errno = (int) $connect_attempt[1];
        $connect_error = (string) $connect_attempt[2];
    } else {
        try {
            db::$con = @mysqli_connect(DB_HOST, DB_USERNAME, DB_PASSWORD, DB_DATABASE);
        } catch (Exception $e) {
            db::$con = false;
            $connect_errno = (int) $e->getCode();
            $connect_error = $e->getMessage();
        }
    }

    if (db::$con) {
        // initialize charset and session settings
        init_mysql_charset();
        if (!defined('DB_CONNECTED')) {
            define('DB_CONNECTED', true);
        }

        // Healthy again: let the next request through without the stat-plus-503
        // detour. No-op unless a breaker file is actually there.
        if (function_exists('pg_db_guard_clear')) {
            pg_db_guard_clear();
        }
    } else {
        if (!defined('DB_CONNECTED')) {
            define('DB_CONNECTED', false);
        }

        // Prefer to report mysqli error when available
        if ($connect_errno === 0 && function_exists('mysqli_connect_errno')) {
            $connect_errno = (int) mysqli_connect_errno();
        }

        if ($connect_error === '' && function_exists('mysqli_connect_error')) {
            $connect_error = (string) mysqli_connect_error();
        }

        // Overload and unreachable-server failures are transient, and every
        // further attempt is work the saturated server spends rejecting
        // instead of recovering. Back off so the pool can drain, and answer
        // 503 + Retry-After: a crawler told to come back later keeps the
        // ranking a blank page would cost.
        //
        // Credentials and missing databases deliberately fall through to the
        // message below. Waiting does not fix those, and hiding them behind
        // "try again later" hides them from the one person who can.
        if (function_exists('pg_db_guard_is_overload') && pg_db_guard_is_overload($connect_errno)) {
            pg_db_guard_trip($connect_errno);
            pg_db_guard_log('database unavailable (' . $connect_errno . '): ' . $connect_error);
            pg_db_guard_unavailable();
        }

        // The mysqli text names the database user and host ("Access denied
        // for user 'x'@'db.internal'"), and the page is shown to every
        // visitor: it goes to the error log instead, once a minute.
        if (function_exists('pg_db_guard_log')) {
            pg_db_guard_log('database connection failed (' . $connect_errno . '): ' . $connect_error);
        } else {
            @error_log('Pinegrap: database connection failed (' . $connect_errno . '): ' . $connect_error);
        }

        // A 500, so an uptime monitor that reads the status code (health.php
        // included) sees the outage.
        output_error(lang('Sorry, this website could not connect to the database. The server administrator should check the status of the database.  If there is not a problem with the database, then the server administrator should verify that the database information in the config.php file in the software directory is correct.'), 500);
    }

    // Pin the session sql_mode instead of inheriting the server default, which differs
    // between MySQL 5.7, MySQL 8.0 and MariaDB. Pinegrap relies on non-strict writes,
    // so only NO_ENGINE_SUBSTITUTION is kept.
    if (db::$con) {
        @mysqli_query(db::$con, "SET SESSION sql_mode = 'NO_ENGINE_SUBSTITUTION'");
    }
}

function init_mysql_charset()
{
    if (!isset(db::$con) || !db::$con) {
        return;
    }
    $mysql_version = @preg_replace('#[^0-9\.]#', '', @mysqli_get_server_info(db::$con));
    if ($mysql_version === null || $mysql_version === '') {
        $mysql_character_set = 'utf8';
    } else {
        if (version_compare($mysql_version, '5.5.3', '>=') === true) {
            $mysql_character_set = 'utf8mb4';
        } else {
            $mysql_character_set = 'utf8';
        }
    }

    // Use mysqli_set_charset if available
    if (function_exists('mysqli_set_charset')) {
        @mysqli_set_charset(db::$con, $mysql_character_set);
    }

    // Ensure connection variables are set consistently (collation as unicode_ci)
    @mysqli_query(db::$con, "SET NAMES '" . $mysql_character_set . "' COLLATE '" . $mysql_character_set . "_unicode_ci'");
}

// The counters behind pg_db_stats(), held in one place so pg_db_run() can add
// to them and pg_db_stats() can read them.
function &pg_db_counters()
{
    static $counters = array('count' => 0, 'ms' => 0.0);

    return $counters;
}

/**
 * How many queries this request has sent through db(), db_value(),
 * db_values(), db_item() and db_items(), and how long they took together.
 *
 * Only those five go through pg_db_run(). The code base still has a couple of
 * thousand plain mysqli_query() calls, and none of them is counted here; the
 * performance monitor asks the connection itself (Questions) for the full
 * figure and falls back to this one.
 *
 * @return array('count' => int, 'ms' => float)
 */
function pg_db_stats()
{
    $counters = &pg_db_counters();

    return array('count' => (int) $counters['count'], 'ms' => (float) $counters['ms']);
}

/**
 * Runs one query for the five db helpers below; the one place where their
 * shared contract lives.
 *
 * Returns the mysqli result (a result set, or true for a statement), or null
 * when the query failed and the upgrade runner took it over. Any other
 * failure ends the request through output_error(), as it always has.
 *
 * @param string $query
 * @return mysqli_result|bool|null
 */
function pg_db_run($query)
{
    if (!isset(db::$con) || !db::$con) {
        output_error(lang('No database connection.'));
    }

    if (function_exists('pg_folder_rights_drop')) {
        pg_folder_rights_drop($query);
    }

    $counters = &pg_db_counters();

    $started = microtime(true);

    $result = @mysqli_query(db::$con, $query);

    $counters['count']++;
    $counters['ms'] += (microtime(true) - $started) * 1000;

    pg_db_kept_drop($query);

    if ($result === false) {
        // The database's own message names tables, columns and a piece of the
        // statement. It goes to the server log; on the page output_error()
        // shows it only when verbose database errors are on (DEBUG) or during
        // an install or update, reading it from the connection itself.
        $err = mysqli_error(db::$con);
        // While the upgrade runner is active (install/index.php, includes/migrations/runner.php)
        // a failed schema statement can be waved through as "already applied", and anything
        // else becomes an exception the runner reports with the statement.  Outside a run the
        // hook is inactive and the failure is fatal, as it always was. When the runner waves
        // a failure through, each helper answers with what it has always answered then.
        if ((function_exists('install_query_failed')) && (install_query_failed($query, mysqli_errno(db::$con), $err))) {
            return null;
        }
        pg_db_failed($err);
    }

    return $result;
}

/**
 * Ends the request on a failed query: the database's reason goes to the
 * server log, the answer is output_error()'s. For a query run through db_q()
 * or mysqli_query() by a scheduled job, whose run nobody watches:
 * db_q(...) or pg_db_failed().
 *
 * @param string|null $reason mysqli_error() where the caller has read it
 * @return void does not return, except as output_error() throws
 */
function pg_db_failed($reason = null)
{
    if ($reason === null) {
        $reason = (isset(db::$con) && db::$con) ? mysqli_error(db::$con) : '';
    }

    error_log('Pinegrap: query failed: ' . $reason);

    output_error(lang('Query failed.'));
}

/**
 * Fills each ? of $sql with the next value of $params, in order (keys are
 * ignored): a string is quoted and passed through $escape, an int or a
 * finite float is written bare, a bool as 1 or 0, null as NULL. Every ? in
 * the template is a placeholder, also one inside a quoted literal; a ? inside
 * a bound value is never expanded again. This is text building, not a
 * prepared statement.
 *
 * Returns null when the number of placeholders and values differ, or when a
 * value is an array, an object, INF or NAN.
 *
 * @param string $sql
 * @param array $params
 * @param callable $escape escapes a string for a single-quoted SQL literal
 * @return string|null
 */
function pg_db_bind($sql, array $params, $escape)
{
    $pieces = explode('?', $sql);
    $params = array_values($params);

    if (count($pieces) - 1 !== count($params)) {
        return null;
    }

    $bound = $pieces[0];

    foreach ($params as $index => $value) {
        if ($value === null) {
            $literal = 'NULL';
        } elseif (is_bool($value)) {
            $literal = $value ? '1' : '0';
        } elseif (is_int($value)) {
            $literal = (string) $value;
        } elseif (is_float($value)) {
            if (!is_finite($value)) {
                return null;
            }
            // var_export() ignores the locale, which a string cast follows
            // before PHP 8 (a comma as the decimal point).
            $literal = var_export($value, true);
        } elseif (is_string($value)) {
            $literal = "'" . call_user_func($escape, $value) . "'";
        } else {
            return null;
        }

        $bound .= $literal . $pieces[$index + 1];
    }

    return $bound;
}

/**
 * Runs a query whose values are given as ? placeholders:
 * db_q("SELECT id FROM page WHERE name = ? AND folder = ?", array($name, $folder_id)).
 * See pg_db_bind() for how each value is written.
 *
 * A drop-in for a raw mysqli_query(): it returns the mysqli result (a result
 * set, or true for a statement) and false when the query fails, when there is
 * no connection, or when the values do not fit the template (logged). It does
 * not end the request, so the caller keeps its own check
 * (`or output_error(...)`, `if (!$result)`). It is counted with the helpers in
 * pg_db_stats().
 *
 * @param string $sql
 * @param array $params
 * @return mysqli_result|bool
 */
function db_q($sql, array $params = array())
{
    $query = pg_db_bind($sql, $params, 'escape');

    if ($query === null) {
        error_log('Pinegrap: db_q() values do not fit the placeholders of: ' . $sql);
        return false;
    }

    if (!isset(db::$con) || !db::$con) {
        return false;
    }

    if (function_exists('pg_folder_rights_drop')) {
        pg_folder_rights_drop($query);
    }

    $counters = &pg_db_counters();

    $started = microtime(true);

    $result = @mysqli_query(db::$con, $query);

    $counters['count']++;
    $counters['ms'] += (microtime(true) - $started) * 1000;

    pg_db_kept_drop($query);

    if ($result === false) {
        pg_db_refused(1);
    }

    return $result;
}

/**
 * How many statements of db_q() the database has refused in this request:
 * for a caller that has to know whether everything it called went through
 * (pg_privacy_erase_guard()), also where a function goes on after a false.
 *
 * @param int $more
 * @return int
 */
function pg_db_refused($more = 0)
{
    static $refused = 0;

    $refused += (int) $more;

    return $refused;
}

// ─── Reads kept while a page is drawn ────────────────────────────────────────
//
// The order pages (cart, express order) ask the same questions from many
// places: the order's code, its lines, the zones of an address. Inside
// pg_db_keeping() an answer of db_value(), db_values(), db_item(), db_items()
// and db_q_rows() is kept and given again to the same question. A statement
// that writes a table drops every kept answer that names it, so a page that
// saves and then draws reads its own write; a statement whose tables are not
// plain, and a lock (another visitor may have written while it was waited for),
// drops them all. Outside pg_db_keeping() nothing is kept: a long job sees what
// other requests write. A write through mysqli_query() itself is not seen here:
// what a page draws writes with these helpers or db_q().
//
// A page's drawing keeps answers. Work that writes what stock or money rests on
// keeps none: it runs inside pg_db_not_keeping(), whoever calls it.
// Where each may stand: docs/memory/core/pg-db-keeping.md.

// The most questions whose answers are kept. A page of 40 lines keeps up to
// 93 (0.2 MB), one of 100 lines 147; past it a read asks the database.
define('PG_DB_KEPT_MAX', 500);

function &pg_db_kept()
{
    static $kept = array('open' => 0, 'answers' => array(), 'page' => null, 'writes' => 0);

    return $kept;
}

/** Whether answers are being kept: reading ahead helps only then. */
function pg_db_is_keeping()
{
    $kept = pg_db_kept();

    return $kept['open'] > 0;
}

/**
 * Calls $draw with the answers of its reads kept until it returns.
 *
 * @param callable $draw
 * @return mixed what $draw returns
 */
function pg_db_keeping($draw)
{
    $kept = &pg_db_kept();
    $kept['open']++;

    try {
        return call_user_func($draw);
    } finally {
        $kept['open']--;

        if ($kept['open'] === 0) {
            $kept['answers'] = array();
        }
    }
}

/**
 * Runs $work with no answer kept, wherever it is called from: what was kept
 * is dropped, and keeping goes on empty when the work ends. The work reads
 * what other requests write meanwhile.
 *
 * @param callable $work
 * @return mixed what $work returns
 */
function pg_db_not_keeping($work)
{
    $kept = &pg_db_kept();
    $open = $kept['open'];
    $kept['open'] = 0;
    $kept['answers'] = array();

    try {
        return call_user_func($work);
    } finally {
        $kept['open'] = $open;
        $kept['answers'] = array();
    }
}

/**
 * Whether the same text gets the same answer until a table it names is
 * written: a plain read, with no lock, clock, chance or session value. Pure.
 *
 * @param string $query
 * @return bool
 */
function pg_db_keepable($query)
{
    return (preg_match('/^\s*SELECT\s/i', $query) === 1)
        && (preg_match('/@|\b(RAND|UUID|UUID_SHORT|LAST_INSERT_ID|FOUND_ROWS|SQL_CALC_FOUND_ROWS|ROW_COUNT|SLEEP|GET_LOCK|RELEASE_LOCK|IS_FREE_LOCK|IS_USED_LOCK|NOW|SYSDATE|CURTIME|CURRENT_TIME|CURRENT_TIMESTAMP|UNIX_TIMESTAMP)\b|\bFOR\s+(UPDATE|SHARE)\b|\bLOCK\s+IN\b/i', $query) !== 1);
}

/**
 * The words that name a statement's written tables (with the words of its
 * joins, which only drops more): array() for a read, null when they are not
 * plain and everything kept has to go. Pure.
 *
 * @param string $query
 * @return array|null
 */
function pg_db_written_words($query)
{
    if (preg_match('/^\s*(SELECT|SHOW)\s/i', $query) === 1) {
        return (preg_match('/\b(GET_LOCK|RELEASE_LOCK)\b|\bFOR\s+(UPDATE|SHARE)\b|\bLOCK\s+IN\b/i', $query) === 1) ? null : array();
    }

    if ((preg_match('/^\s*UPDATE\s+(.+?)\sSET\s/is', $query, $found) !== 1)
        && (preg_match('/^\s*(?:INSERT|REPLACE)\s+(?:IGNORE\s+)?INTO\s+([`\w]+)/i', $query, $found) !== 1)
        && (preg_match('/^\s*DELETE\s+(?:FROM\s+)?(.+?)(?:\sWHERE\s|$)/is', $query, $found) !== 1)) {
        return null;
    }

    preg_match_all('/\w{3,}/', $found[1], $words);

    return $words[0] ? array_values(array_unique($words[0])) : null;
}

/** Drops the kept answers a statement may have changed. */
function pg_db_kept_drop($query)
{
    $kept = &pg_db_kept();

    if (!$kept['answers'] && ($kept['page'] === null)) {
        return;
    }

    $words = pg_db_written_words($query);

    if ($kept['page'] !== null) {
        if ($words !== array()) {
            $kept['writes']++;
        }

        if ($words === null) {
            $kept['page'] = array();
        }

        foreach ((array) $words as $word) {
            foreach (array_keys($kept['page']) as $text) {
                if (stripos((string) $text, $word) !== false) {
                    unset($kept['page'][$text]);
                }
            }
        }
    }

    if ($words === null) {
        // The request a lock waited for may have changed an order or a stock,
        // not the list of places, so a lock leaves that.
        $lock = (preg_match('/^\s*SELECT\s/i', $query) === 1);

        foreach (array_keys($kept['answers']) as $text) {
            if (!$lock || (preg_match('/^\s*SELECT [\w\s,]+ FROM (countries|states) WHERE /i', $text) !== 1)) {
                unset($kept['answers'][$text]);
            }
        }

        return;
    }

    foreach ($words as $word) {
        foreach ($kept['answers'] as $text => $answers) {
            if (stripos($text, $word) !== false) {
                unset($kept['answers'][$text]);
            }
        }
    }
}

/**
 * Keeps the answer of a read ahead of its question: a page that reads the
 * rows of all its lines at once hands each line its own. Past PG_DB_KEPT_MAX
 * questions no new one is kept.
 *
 * @param string $kind   the helper that will ask, 'db_items' for db_q_rows()
 * @param string $query  the text it will ask with
 * @param mixed  $answer
 */
function pg_db_keep($kind, $query, $answer)
{
    $kept = &pg_db_kept();

    if (($kept['open'] > 0) && (isset($kept['answers'][$query]) || (count($kept['answers']) < PG_DB_KEPT_MAX)) && pg_db_keepable($query)) {
        $kept['answers'][$query][$kind] = $answer;
    }
}

/**
 * A kept answer in an array, null when there is none (an answer may be null).
 *
 * @param string $kind
 * @param string $query
 * @return array|null
 */
function pg_db_kept_answer($kind, $query)
{
    $kept = &pg_db_kept();

    if (($kept['open'] > 0) && isset($kept['answers'][$query]) && array_key_exists($kind, $kept['answers'][$query])) {
        return array($kept['answers'][$query][$kind]);
    }

    return null;
}

/**
 * Calls $draw, the drawing of the one page a visitor asked for, with the
 * answers of the reads that name themselves kept until it returns
 * (pg_page_read()). Every other read runs as often as it is asked, and a page
 * a job, an e-mail or a score draws is not drawn inside it, so it keeps
 * nothing.
 *
 * @param callable $draw
 * @return mixed what $draw returns
 */
function pg_page_drawing($draw)
{
    $kept = &pg_db_kept();
    $before = $kept['page'];
    $kept['page'] = array();

    try {
        return call_user_func($draw);
    } finally {
        $kept['page'] = $before;
    }
}

/**
 * The answer of a read several parts of a page ask for, worked out once while
 * the page is drawn (pg_page_drawing()), each time outside it. $text is the
 * question: it holds the name of every table the answer comes from, since a
 * write to a table drops each kept answer whose text names it, and whatever
 * else the answer depends on (the visitor, the order).
 *
 * @param string   $text
 * @param callable $read
 * @return mixed
 */
function pg_page_read($text, $read)
{
    $kept = &pg_db_kept();

    if ($kept['page'] === null) {
        return call_user_func($read);
    }

    if (array_key_exists($text, $kept['page'])) {
        return $kept['page'][$text];
    }

    $writes = $kept['writes'];
    $answer = call_user_func($read);

    // An answer worked out around a write may hold what was there before it.
    if (($writes === $kept['writes']) && ($kept['page'] !== null)) {
        $kept['page'][$text] = $answer;
    }

    return $answer;
}

/** db_value() through pg_page_read(). */
function db_page_value($query)
{
    return pg_page_read('db_value ' . $query, function () use ($query) { return db_value($query); });
}

/** db_item() through pg_page_read(). */
function db_page_item($query)
{
    return pg_page_read('db_item ' . $query, function () use ($query) { return db_item($query); });
}

/** db_items() through pg_page_read(). */
function db_page_items($query)
{
    return pg_page_read('db_items ' . $query, function () use ($query) { return db_items($query); });
}

/**
 * The rows of a read whose values are given as ? placeholders (db_q()), as
 * db_items() gives them. A failed read ends the request.
 *
 * @param string $sql
 * @param array  $params
 * @return array
 */
function db_q_rows($sql, array $params = array())
{
    $query = pg_db_bind($sql, $params, 'escape');

    if ($query === null) {
        pg_db_failed('db_q_rows() values do not fit the placeholders of: ' . $sql);
    }

    return db_items($query);
}

// Use this to run any type of general db query (e.g. select, insert, update, etc.).
function db($query)
{
    $result = pg_db_run($query);

    if ($result === null) {
        return true;
    }

    // If this was a query like an insert or update and it was successful (true), return the result (true).
    if ($result === true) {
        return true;
    }

    // Otherwise a result set should have been returned.
    $number_of_rows = mysqli_num_rows($result);

    if (!$number_of_rows) {
        return '';
    }

    if ($number_of_rows == 1) {
        if (mysqli_num_fields($result) == 1) {
            $row = mysqli_fetch_row($result);
            return $row[0];
        } else {
            return mysqli_fetch_assoc($result);
        }
    } else {
        if (mysqli_num_fields($result) == 1) {
            $values = array();
            while ($row = mysqli_fetch_row($result)) {
                $values[] = $row[0];
            }
            return $values;
        } else {
            $items = array();
            while ($item = mysqli_fetch_assoc($result)) {
                $items[] = $item;
            }
            return $items;
        }
    }
}

function db_value($query)
{
    if (($kept = pg_db_kept_answer('db_value', $query)) !== null) {
        return $kept[0];
    }

    $result = pg_db_run($query);

    if ($result === null) {
        return null;
    }

    $row = mysqli_fetch_row($result);
    $value = isset($row[0]) ? $row[0] : null;

    pg_db_keep('db_value', $query, $value);
    return $value;
}

function db_values($query)
{
    if (($kept = pg_db_kept_answer('db_values', $query)) !== null) {
        return $kept[0];
    }

    $result = pg_db_run($query);

    if ($result === null) {
        return array();
    }

    $values = array();
    while ($row = mysqli_fetch_row($result)) {
        $values[] = $row[0];
    }

    pg_db_keep('db_values', $query, $values);
    return $values;
}

function db_item($query)
{
    if (($kept = pg_db_kept_answer('db_item', $query)) !== null) {
        return $kept[0];
    }

    $result = pg_db_run($query);

    if ($result === null) {
        return null;
    }

    $item = mysqli_fetch_assoc($result);

    pg_db_keep('db_item', $query, $item);
    return $item;
}

function db_items($query, $key_column = '')
{
    $kind = ($key_column != '') ? ('db_items ' . $key_column) : 'db_items';

    if (($kept = pg_db_kept_answer($kind, $query)) !== null) {
        return $kept[0];
    }

    $result = pg_db_run($query);

    if ($result === null) {
        return array();
    }

    $items = array();
    if ($key_column != '') {
        while ($item = mysqli_fetch_assoc($result)) {
            if (isset($item[$key_column])) {
                $items[$item[$key_column]] = $item;
            } else {
                $items[] = $item;
            }
        }
    } else {
        while ($item = mysqli_fetch_assoc($result)) {
            $items[] = $item;
        }
    }

    pg_db_keep($kind, $query, $items);
    return $items;
}

// ─── Schema probes ───────────────────────────────────────────────────────────
//
// Code that reads a table or a column a migration adds asks first: files land
// before the schema does, and a site whose upgrade has not run yet must keep
// working on the old shape. pg_schema_has() is the one way to ask. It compares
// names exactly - SHOW TABLES LIKE / SHOW COLUMNS LIKE treat the underscore as
// a wildcard, so LIKE 'entity_%' also matched a column called entityXtype - and
// it remembers the answer, in this request and in a file under data/temp, so a
// check that runs on every request costs a file read instead of a round trip
// to information_schema.
//
// The file is named after both versions: config.version (what the database
// says it is) and pg_code_version() (what the files on disk are). Either one
// moving starts a new file. Both are needed because they can disagree: on a
// site whose includes/migrations folder is 0555 the upgrade runs the old list,
// config.version moves on and the schema stays behind, and a file keyed on
// config.version alone would go on answering for a schema that never arrived.
// A "not there" answer is remembered as well; pg_schema_cache_clear() drops
// every file, and runs when an upgrade finishes and from pg_purge_caches().
// pg_schema_forget() drops the answer for one table, for code that changes
// the schema and asks about it again in the same request.

/**
 * The cache file name for a database version and a code version. Anything
 * other than a letter or a digit becomes an underscore.
 *
 * No database access.
 *
 * @param string $db_version
 * @param string $code_version
 * @return string
 */
function pg_schema_cache_name($db_version, $code_version)
{
    $safe = function ($value) {
        return preg_replace('/[^A-Za-z0-9]+/', '_', (string) $value);
    };

    return 'schema_' . $safe($db_version) . '_' . $safe($code_version) . '.json';
}

/**
 * What a schema cache says about a table, or about one of its columns.
 *
 * No database access.
 *
 * @param array       $cache  array('tables' => array(table => array of columns), 'missing' => array of tables)
 * @param string      $table
 * @param string|null $column
 * @return bool|null true / false, or null when the cache does not know the table
 */
function pg_schema_cache_lookup($cache, $table, $column = null)
{
    if (isset($cache['missing']) && is_array($cache['missing']) && in_array($table, $cache['missing'], true)) {
        return false;
    }

    if (!isset($cache['tables'][$table]) || !is_array($cache['tables'][$table])) {
        return null;
    }

    if ($column === null) {
        return true;
    }

    return in_array(strtolower((string) $column), $cache['tables'][$table], true);
}

/**
 * The cache with what is now known about one table: its columns, or false
 * when the table does not exist.
 *
 * No database access.
 *
 * @param array       $cache
 * @param string      $table
 * @param array|false $columns
 * @return array
 */
function pg_schema_cache_store($cache, $table, $columns)
{
    if (!is_array($cache)) {
        $cache = array();
    }

    if (!isset($cache['tables']) || !is_array($cache['tables'])) {
        $cache['tables'] = array();
    }

    if (!isset($cache['missing']) || !is_array($cache['missing'])) {
        $cache['missing'] = array();
    }

    $cache['missing'] = array_values(array_diff($cache['missing'], array($table)));

    // Types read of the table belong to the answer being replaced.
    unset($cache['types'][$table]);

    if ($columns === false) {
        unset($cache['tables'][$table]);
        $cache['missing'][] = $table;
    } else {
        $names = array();
        foreach ((array) $columns as $name) {
            $names[] = strtolower((string) $name);
        }
        $cache['tables'][$table] = array_values(array_unique($names));
    }

    return $cache;
}

/**
 * The cache without anything it knows about one table, so that the next
 * question about the table is asked of the database again.
 *
 * No database access.
 *
 * @param array  $cache
 * @param string $table
 * @return array
 */
function pg_schema_cache_forget($cache, $table)
{
    if (!is_array($cache)) {
        $cache = array();
    }

    if (!isset($cache['tables']) || !is_array($cache['tables'])) {
        $cache['tables'] = array();
    }

    if (!isset($cache['missing']) || !is_array($cache['missing'])) {
        $cache['missing'] = array();
    }

    unset($cache['tables'][$table], $cache['types'][$table]);

    $cache['missing'] = array_values(array_diff($cache['missing'], array($table)));

    return $cache;
}

/**
 * What a schema cache says about a column's type (information_schema's
 * COLUMN_TYPE, in lower case: "enum('team','guest')", "varchar(32)").
 *
 * No database access.
 *
 * @param array  $cache
 * @param string $table
 * @param string $column
 * @return string|false|null the type; false when the table or the column is not there; null when not known
 */
function pg_schema_cache_type_lookup($cache, $table, $column)
{
    $has = pg_schema_cache_lookup($cache, $table, $column);

    if ($has !== true) {
        return $has;
    }

    $column = strtolower((string) $column);

    if (isset($cache['types'][$table][$column]) && is_string($cache['types'][$table][$column])) {
        return $cache['types'][$table][$column];
    }

    return null;
}

/**
 * The cache with a column's type, as read from information_schema.
 *
 * No database access.
 *
 * @param array  $cache
 * @param string $table
 * @param string $column
 * @param string $type
 * @return array
 */
function pg_schema_cache_type_store($cache, $table, $column, $type)
{
    if (!is_array($cache)) {
        $cache = array();
    }

    if (!isset($cache['types']) || !is_array($cache['types'])) {
        $cache['types'] = array();
    }

    if (!isset($cache['types'][$table]) || !is_array($cache['types'][$table])) {
        $cache['types'][$table] = array();
    }

    $cache['types'][$table][strtolower((string) $column)] = strtolower((string) $type);

    return $cache;
}

/**
 * This request's cache with what a stored cache file adds: the tables, and
 * the missing tables, this request has no answer about. This request's answer
 * wins for a table both know, and a table in $forgotten is not taken from the
 * file (pg_schema_forget() asked to read it again). Concurrent requests write
 * the same file, so without this one request's answers would wipe another's.
 *
 * No database access.
 *
 * @param array $ours
 * @param mixed $stored     the decoded file
 * @param array $forgotten  table names
 * @return array
 */
function pg_schema_cache_merge($ours, $stored, $forgotten = array())
{
    if (!is_array($ours)) {
        $ours = array();
    }

    $tables = (isset($ours['tables']) && is_array($ours['tables'])) ? $ours['tables'] : array();
    $missing = (isset($ours['missing']) && is_array($ours['missing'])) ? array_values($ours['missing']) : array();
    $merged = array('tables' => $tables, 'missing' => $missing);

    if (isset($ours['types']) && is_array($ours['types'])) {
        $merged['types'] = $ours['types'];
    }

    if (!is_array($stored)) {
        return $merged;
    }

    $known = function ($table) use ($tables, $missing, $forgotten) {
        return isset($tables[$table]) || in_array($table, $missing, true) || in_array($table, (array) $forgotten, true);
    };

    if (isset($stored['tables']) && is_array($stored['tables'])) {
        foreach ($stored['tables'] as $table => $columns) {
            if (is_string($table) && is_array($columns) && !$known($table)) {
                $merged['tables'][$table] = array_values(array_filter($columns, 'is_string'));
            }
        }
    }

    if (isset($stored['missing']) && is_array($stored['missing'])) {
        foreach ($stored['missing'] as $table) {
            if (is_string($table) && !$known($table) && !isset($merged['tables'][$table])
                && !in_array($table, $merged['missing'], true)) {
                $merged['missing'][] = $table;
            }
        }
    }

    // A stored type is kept for a table this request did not forget, whose
    // columns the merged cache still lists, and whose type this request
    // has not read itself.
    if (isset($stored['types']) && is_array($stored['types'])) {
        foreach ($stored['types'] as $table => $types) {
            if (!is_string($table) || !is_array($types) || in_array($table, (array) $forgotten, true)
                || !isset($merged['tables'][$table])) {
                continue;
            }

            foreach ($types as $column => $type) {
                if (is_string($column) && is_string($type) && !isset($merged['types'][$table][$column])
                    && in_array($column, $merged['tables'][$table], true)) {
                    $merged['types'][$table][$column] = $type;
                }
            }
        }
    }

    return $merged;
}

/**
 * Writes $cache to cache file $file, merged with what the file holds now
 * (pg_schema_cache_merge()), through a temporary file and rename(). Windows
 * does not rename over a file that exists (above all one another request is
 * reading), so the old file is then deleted and the rename tried again.
 *
 * @param string $file
 * @param array  $cache
 * @param array  $forgotten  table names not to take from the file
 * @return array|null the merged cache, null when it could not be written
 */
function pg_schema_cache_file_write($file, $cache, $forgotten = array())
{
    $directory = dirname($file);

    if (!is_dir($directory)) {
        @mkdir($directory, 0755, true);
    }

    $cache = pg_schema_cache_merge($cache, @json_decode((string) @file_get_contents($file), true), $forgotten);

    $temporary = $file . '.' . (function_exists('getmypid') ? getmypid() : mt_rand()) . '.tmp';
    $encoded = json_encode(array(
        'tables' => (object) $cache['tables'],
        'missing' => array_values($cache['missing']),
        'types' => (object) (isset($cache['types']) ? $cache['types'] : array()),
    ));

    if (!is_string($encoded) || (@file_put_contents($temporary, $encoded, LOCK_EX) === false)) {
        @unlink($temporary);
        return null;
    }

    if (@rename($temporary, $file)) {
        return $cache;
    }

    if (is_file($file) && @unlink($file) && @rename($temporary, $file)) {
        return $cache;
    }

    @unlink($temporary);

    return null;
}

// What pg_schema_has() knows in this request: the cache, the file it came
// from ('' when there is no file to keep, see pg_schema_has()) and the tables
// pg_schema_forget() dropped, which a merge with the file must not restore.
function &pg_schema_cache_state()
{
    static $state = array('loaded' => false, 'file' => '', 'cache' => array('tables' => array(), 'missing' => array()), 'forgotten' => array());

    return $state;
}

// Reads the cache file into this request's state, once per request. The file
// is only used when config.version is known (init.php defines VERSION from
// it); the installer defines VERSION as true, so an install or an upgrade
// keeps its answers for the request only.
function pg_schema_cache_load()
{
    $state = &pg_schema_cache_state();

    if ($state['loaded']) {
        return;
    }

    $version = pg_schema_cache_file_version(defined('VERSION'), defined('VERSION') ? VERSION : null);

    // Asked before init.php has read config.version: the answers stay in this
    // request, and the file is read at the first question after VERSION is
    // known. Settling here would keep the whole request off the file.
    if ($version === null) {
        return;
    }

    $state['loaded'] = true;

    if ($version === '') {
        return;
    }

    $state['file'] = PG_FUNCTIONS_DIR . '/data/temp/' . pg_schema_cache_name($version, pg_code_version());

    $stored = @json_decode((string) @file_get_contents($state['file']), true);

    if (is_array($stored)) {
        $state['cache'] = pg_schema_cache_merge($state['cache'], $stored, isset($state['forgotten']) ? $state['forgotten'] : array());
    }
}

/**
 * The database version the schema cache file is named after: null while
 * VERSION is not defined yet (decide later), '' when there is to be no file
 * (the installer defines VERSION as true; an odd value), else the version.
 *
 * No database access.
 *
 * @param bool  $defined whether VERSION is defined
 * @param mixed $version its value
 * @return string|null
 */
function pg_schema_cache_file_version($defined, $version)
{
    if (!$defined) {
        return null;
    }

    if (!is_string($version) || (preg_match('/^\d{4}(\.\d+)*$/', $version) !== 1)) {
        return '';
    }

    return $version;
}

/**
 * Forgets what pg_schema_has() knows about one table, for code that has to
 * see a schema change in the request that made it: the installer creating a
 * table and then asking whether it is there. The next question about the
 * table reads it from the database and writes the answer to the cache file.
 *
 * @param string $table
 * @return void
 */
function pg_schema_forget($table)
{
    pg_schema_cache_load();

    $state = &pg_schema_cache_state();

    $state['cache'] = pg_schema_cache_forget($state['cache'], (string) $table);
    $state['forgotten'][] = (string) $table;
}

/**
 * Forgets every remembered schema answer: the files under data/temp and what
 * this request holds.
 *
 * @return void
 */
function pg_schema_cache_clear()
{
    foreach ((array) glob(PG_FUNCTIONS_DIR . '/data/temp/schema_*.json') as $file) {
        @unlink($file);
    }

    $state = &pg_schema_cache_state();
    $state = array('loaded' => false, 'file' => '', 'cache' => array('tables' => array(), 'missing' => array()), 'forgotten' => array());
}

/**
 * Whether a table - or a column of it - exists in this database.
 *
 * A table is read whole the first time it is asked about: every column in one
 * query, so the next question about it costs nothing. The answer is kept in
 * data/temp/schema_<config.version>_<code version>.json when config.version
 * is known (init.php defines VERSION from it); during an install or an
 * upgrade, where the schema is changing under the request, it is kept for the
 * request only.
 *
 * @param string      $table
 * @param string|null $column
 * @return bool false as well when the name is not a plain name or there is no connection
 */
function pg_schema_has($table, $column = null)
{
    $table = (string) $table;

    if (preg_match('/^[a-z0-9_]+$/', $table) !== 1) {
        return false;
    }

    if (($column !== null) && (preg_match('/^[a-z0-9_]+$/', (string) $column) !== 1)) {
        return false;
    }

    if (!class_exists('db') || empty(db::$con)) {
        return false;
    }

    pg_schema_cache_load();

    $state = &pg_schema_cache_state();

    $answer = pg_schema_cache_lookup($state['cache'], $table, $column);

    if ($answer !== null) {
        return $answer;
    }

    $columns = db_values(
        "SELECT COLUMN_NAME
        FROM information_schema.COLUMNS
        WHERE
            (TABLE_SCHEMA = DATABASE())
            AND (TABLE_NAME = '" . e($table) . "')");

    if (count($columns) > 0) {
        $state['cache'] = pg_schema_cache_store($state['cache'], $table, $columns);
    } else {
        // No columns: either there is no such table, or its columns could not
        // be read. Only the first is an answer worth keeping.
        $exists = ((int) db_value(
            "SELECT COUNT(*)
            FROM information_schema.TABLES
            WHERE
                (TABLE_SCHEMA = DATABASE())
                AND (TABLE_NAME = '" . e($table) . "')") > 0);

        if ($exists) {
            return ($column === null);
        }

        $state['cache'] = pg_schema_cache_store($state['cache'], $table, false);
    }

    if ($state['file'] !== '') {
        $written = pg_schema_cache_file_write($state['file'], $state['cache'], isset($state['forgotten']) ? $state['forgotten'] : array());

        if ($written !== null) {
            $state['cache'] = $written;
        }
    }

    return pg_schema_cache_lookup($state['cache'], $table, $column) === true;
}

/**
 * The columns of a table, in lower case, as pg_schema_has() keeps them: read
 * from the cache, so a caller that needs the list on every request (the API
 * owner's permission columns) asks no query once the cache knows the table.
 *
 * @param string $table
 * @return string[]|null null when the table is not there or cannot be read
 */
function pg_schema_columns($table)
{
    if (!pg_schema_has($table)) {
        return null;
    }

    $state = &pg_schema_cache_state();

    $table = (string) $table;

    return (isset($state['cache']['tables'][$table]) && is_array($state['cache']['tables'][$table]))
        ? array_values($state['cache']['tables'][$table])
        : null;
}

/**
 * A column's type as information_schema gives it (COLUMN_TYPE, in lower
 * case: "enum('team','guest')", "varchar(32)"), for code that must know
 * whether a migration has widened an ENUM or changed a type. Kept like the
 * answers of pg_schema_has(), and forgotten with its table by
 * pg_schema_forget().
 *
 * @param string $table
 * @param string $column
 * @return string '' when the column is not there or the type cannot be read
 */
function pg_schema_column_type($table, $column)
{
    $table = (string) $table;
    $column = strtolower((string) $column);

    if (!pg_schema_has($table, $column)) {
        return '';
    }

    $state = &pg_schema_cache_state();

    $type = pg_schema_cache_type_lookup($state['cache'], $table, $column);

    if (is_string($type)) {
        return $type;
    }

    $read = db_value(
        "SELECT COLUMN_TYPE
        FROM information_schema.COLUMNS
        WHERE
            (TABLE_SCHEMA = DATABASE())
            AND (TABLE_NAME = '" . e($table) . "')
            AND (COLUMN_NAME = '" . e($column) . "')");

    if (!is_string($read) || ($read === '')) {
        return '';
    }

    $state['cache'] = pg_schema_cache_type_store($state['cache'], $table, $column, $read);

    if ($state['file'] !== '') {
        $written = pg_schema_cache_file_write($state['file'], $state['cache'], isset($state['forgotten']) ? $state['forgotten'] : array());

        if ($written !== null) {
            $state['cache'] = $written;
        }
    }

    return strtolower($read);
}

/**
 * How many characters a form takes for a text column a step of the open
 * version widens: the new width once the column has it, else the one before.
 * The files of a version land before its upgrade runs, and the session is not
 * strict, so a longer text would lose its end in a column still short.
 *
 * @param string $table
 * @param string $column
 * @param int    $before the width of the last release
 * @param int    $wide   the width after the step
 * @return int
 */
function pg_schema_text_length($table, $column, $before, $wide)
{
    $type = pg_schema_column_type($table, $column);

    if (preg_match('/^varchar\((\d+)\)/', $type, $match)) {
        return ((int) $match[1] >= $wide) ? (int) $wide : (int) $before;
    }

    return preg_match('/^(?:medium|long)?text\b/', $type) ? (int) $wide : (int) $before;
}

/**
 * Whether a value a program sent is a whole number as it stands: 500, 500.0
 * and " 500 ", not "500-BLK", "0500", 501.9, "1e3", true or a list, which
 * (int) reads as the records 500, 501, 1000 and 1. Pure.
 *
 * @param mixed $value
 * @return bool
 */
function pg_is_whole_number($value)
{
    return is_scalar($value) && !is_bool($value) && ((string) (int) $value === trim((string) $value));
}

/**
 * The digits of a whole number as typed in a panel field, its separators
 * dropped. A separator (point, comma, space, no-break space) is read only
 * between groups of three digits, so "1000.5" or "50,00" is no whole number
 * rather than 10005 or 5000. Pure.
 *
 * @param mixed $value
 * @return string|null digits ('' when blank), null when not a whole number
 */
function pg_whole_number_digits($value)
{
    if (!is_scalar($value) || is_bool($value)) {
        return null;
    }

    $value = trim((string) $value);

    if (($value === '') || (preg_match('/^[0-9]+$/', $value) === 1)) {
        return $value;
    }

    // The no-break spaces are those a copied, formatted number carries.
    if (preg_match('/^[0-9]{1,3}(?:[,._ \x{00A0}\x{202F}][0-9]{3})+$/u', $value) === 1) {
        return preg_replace('/[^0-9]/', '', $value);
    }

    return null;
}

function h($content)
{
    // A NULL column, an unset field value or a missing optional parameter
    // prints as nothing. htmlspecialchars() returns '' for null as well, but
    // PHP 8.1 deprecates passing it, so every such call logged a line.
    if ($content === null) {
        return '';
    }

    return htmlspecialchars($content, ENT_QUOTES | ENT_HTML401, 'UTF-8');
}

// CSS printed inside a <style> element. Its content is raw text: entities
// are not decoded there, so h() would turn quoted font names and child
// selectors into broken CSS. Only a closing </style is defused, the one
// sequence that would end the element early.
function pg_style_tag_css($css)
{
    if ($css === null) {
        return '';
    }

    return str_ireplace('</style', '<\\/style', (string) $css);
}

// Defuse PHP open tags in markup that is printed raw into a page.
//
// get_page_content.php evaluates the assembled page as a PHP template when
// PHP_REGIONS is on, and a content-level operator's text, a product's rich
// description and an imported page all land in that page before the eval.
// Rewriting `<?` to `&lt;?` keeps the characters on screen while the PHP
// parser no longer sees an open tag; the rest of the markup is untouched.
// Designer code (style code, designer regions, custom_php nodes) never goes
// through here, so PHP written by a designer still runs.
function pg_defuse_php_tags($html)
{
    if ($html === null || $html === '') {
        return '';
    }

    $html = (string) $html;

    if (strpos($html, '<?') === false) {
        return $html;
    }

    return str_replace('<?', '&lt;?', $html);
}

// Defuse a liveform message (error, notice, warning) for the page.
//
// A message is HTML (some carry a link) and the visual designer's messages
// node and the messages placeholder of get_page_content.php print it into the
// page before the page is run through PHP and before its <!--pg-...-->
// markers and region tags are expanded. A message can hold a visitor's text,
// such as a refused file name, so none of the three may stay live in it: the
// PHP open tag becomes `&lt;?`, a marker becomes an inert `<!-- pg-` comment
// and the bracket of a region tag becomes `&lt;`. The tag list is the one
// pg_tr_sanitize_incoming() strips from a translation; here the words stay on
// screen. Ordinary markup is left alone.
function pg_defuse_page_message($html)
{
    if ($html === null || $html === '') {
        return '';
    }

    $html = pg_defuse_php_tags((string) $html);

    if (stripos($html, '<!--pg-') !== false) {
        $html = str_ireplace('<!--pg-', '<!-- pg-', $html);
    }

    return preg_replace('/<(\/?(?:cregion|pregion|dregion|menu|menu_sequence|system|login|ad|cart|tcloud|pdf|mobile_switch|if|else|php)\b)/i', '&lt;$1', $html);
}

// A liveform message as plain text, for a place that shows it in a text-only
// context (a field's inline feedback) rather than as the alert HTML.
//
// A message is HTML: the alerts print it as it is, some carry a link, and a
// value it names (a refused file name) is escaped before it goes in. Shown in
// a text node it must read as the alert reads: what a browser hides is
// dropped (tags, comments, <!...> and <?...>), a line break or a block
// boundary becomes a space, and the entities are resolved once; the caller
// escapes the result for its own context. A "<" that does not start a tag
// ("must be <5", "a <= b") is text in HTML and stays; strip_tags() dropped
// everything after it. Reading the HTML as text here also means a byte the
// HTML escape replaced survives instead of emptying the whole sentence.
function pg_liveform_message_text($message)
{
    if ($message === null || $message === '') {
        return '';
    }

    // The rest of a tag: attribute text, where a quoted ">" does not end it.
    // A quote or a comment that is never closed runs to the end, as in a
    // browser, so every match that starts succeeds and the scan stays linear;
    // the possessive quantifiers keep PCRE from backtracking.
    $tag_rest = '(?:[^>"\']++|"[^"]*+(?:"|\z)|\'[^\']*+(?:\'|\z))*+(?:>|\z)';

    // One pass, so a tag inside a comment or inside another tag's quoted
    // attribute is read as part of it, as a browser reads it. A comment ends
    // at "-->", or at once as "<!-->" and "<!--->".
    $text = preg_replace_callback(
        '/<!--(?:-?>|(?:[^-]++|-(?!->))*+(?:-->|\z))|<[!?][^>]*+(?:>|\z)|<\/?([a-z][^\s\/>"\']*+)' . $tag_rest . '/i',
        function ($match) {
            // A line break or a block boundary reads as a space between words.
            return (isset($match[1]) && preg_match('/^(?:br|p|div|li|ul|ol|h[1-6]|hr|tr|td|th|table)$/i', $match[1])) ? ' ' : '';
        },
        (string) $message
    );

    if ($text !== null) {
        $text = preg_replace('/[ \t\n\r\f\x0B]+/', ' ', $text);
    }

    // A PCRE limit reached on an outsized message: strip_tags() still gives
    // its words.
    if ($text === null) {
        $text = strip_tags((string) $message);
    }

    return trim(html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
}

// The HTML of one DOM node as it stands in the tree, the same on every PHP
// version: use it instead of $document->saveHTML($node).
//
// saveHTML($node) pretty-prints before PHP 7.3 whatever formatOutput says
// (it calls libxml's htmlNodeDump()), and on later versions when formatOutput
// is on: libxml then writes a line break after a block element whose next
// sibling is not text, and after the start tag or before the end tag of a
// block whose first or last child is not text ("<p>A</p>\n<p>B</p>",
// "<ul>\n<li>a</li>\n</ul>"). It never writes one next to a text node, so in
// those cases the node is copied (a copy has no next sibling), the copy gets
// an empty text node (which writes nothing) in each such place inside it, and
// the copy is saved; the caller's tree is left as it is.
function pg_dom_html($node)
{
    $document = $node->ownerDocument;

    if (($node->nodeType !== XML_ELEMENT_NODE) || ((PHP_VERSION_ID >= 70300) && !$document->formatOutput)) {
        return $document->saveHTML($node);
    }

    $copy = $node->cloneNode(true);
    $elements = array($copy);

    while ($elements) {
        $element = array_pop($elements);

        if (!$element->firstChild) {
            continue;
        }

        if ($element->firstChild->nodeType !== XML_TEXT_NODE) {
            $element->insertBefore($document->createTextNode(''), $element->firstChild);
        }

        if ($element->lastChild->nodeType !== XML_TEXT_NODE) {
            $element->appendChild($document->createTextNode(''));
        }

        // The live child list grows while text goes in, so a copy is walked.
        // The last child is text now, so every element child has a next
        // sibling.
        $children = array();

        foreach ($element->childNodes as $child) {
            $children[] = $child;
        }

        foreach ($children as $child) {
            if ($child->nodeType !== XML_ELEMENT_NODE) {
                continue;
            }

            if ($child->nextSibling->nodeType !== XML_TEXT_NODE) {
                $element->insertBefore($document->createTextNode(''), $child->nextSibling);
            }

            $elements[] = $child;
        }
    }

    return $document->saveHTML($copy);
}

function escape($string)
{
    // Same as h(): null escapes to '' without the PHP 8.1 deprecation.
    if ($string === null) {
        return '';
    }

    if (isset(db::$con) && db::$con) {
        return mysqli_real_escape_string(db::$con, $string);
    }
    // Fallback for when DB is not connected: best-effort escaping
    return addslashes($string);
}

function e($string)
{
    return escape($string);
}

// Whitelists an ORDER BY direction that came from user input (?order= or a
// session value filled from it). escape() cannot protect a bare keyword
// position, so only the literals 'asc' and 'desc' are ever returned; anything
// else becomes $default. Pass '' as $default when the caller keeps its own
// "direction not set" fallback logic.
function sql_order_direction($direction, $default = 'asc')
{
    $direction = strtolower(trim((string) $direction));
    if (($direction === 'asc') || ($direction === 'desc')) {
        return $direction;
    }
    return $default;
}

// Whitelists a device type that names a column (activated_<type>_theme).
// The session value is written only by validated code, but a bare column
// position cannot be escaped, so the sink only ever sees one of the two
// literals; anything else reads as desktop.
function sql_device_type($device_type)
{
    return ((string) $device_type === 'mobile') ? 'mobile' : 'desktop';
}

// A value as plain text in a LIKE pattern (before e()): MySQL's escape
// character, the backslash, is doubled first, then % and _ get one.
function escape_like($string)
{
    return str_replace(array('\\', '%', '_'), array('\\\\', '\\%', '\\_'), (string) $string);
}

function escape_javascript($string)
{
    // Same as h(): null escapes to '' without the PHP 8.1 deprecation.
    if ($string === null) {
        return '';
    }

    if (!is_scalar($string)) {
        return $string;
    }
    // escape backslashes
    $string = str_replace('\\', '\\\\', $string);
    // escape single quotes
    $string = str_replace("'", "\\'", $string);
    // escape double quotes
    $string = str_replace('"', '\\"', $string);
    // escape new line
    $string = str_replace(array("\r\n", "\n", "\r"), '\n', $string);
    // Prevent breaking out of the script block: the HTML parser ends it at
    // "</script" followed by a space, a slash or ">", and "<!--" switches it
    // into a state where a later "<script" changes where it ends. "<\/" and
    // "<\!" read the same inside a JavaScript string.
    $string = str_replace(array('</', '<!'), array('<\/', '<\!'), $string);
    return $string;
}

function escape_csv($string)
{
    // Same as h(): null escapes to '' without the PHP 8.1 deprecation.
    if ($string === null) {
        return '';
    }

    return str_replace('"', '""', $string);
}

// The signs a spreadsheet program may start a formula with: = + - @, their
// full-width forms (Japanese, Chinese and Korean keyboards type them, and a
// spreadsheet set to one of those languages reads them as the plain ones), and
// a leading tab or line break, which it skips. LF stands beside CR, as an
// editor that saves the file turns the one into the other: the guard would be
// left in the text on the way back.
function pg_csv_formula_signs()
{
    return array('=', '+', '-', '@', "\t", "\r", "\n", "\u{FF1D}", "\u{FF0B}", "\u{FF0D}", "\u{FF20}");
}

// Whether a cell starts with such a sign, or with apostrophes and then one.
function pg_csv_formula_starts($value)
{
    $rest = ltrim($value, "'");

    foreach (pg_csv_formula_signs() as $sign) {
        if (strncmp($rest, $sign, strlen($sign)) === 0) {
            return true;
        }
    }

    return false;
}

// Puts an apostrophe before a text cell that a spreadsheet program could
// read as a formula, so it shows the text. Only for text cells: a negative
// amount would gain the apostrophe too and stop being a number. A text that
// itself starts with an apostrophe and then a sign gets one more, so that
// the import gives it back as it was.
function pg_csv_formula_guard($value)
{
    $value = (string) $value;

    return pg_csv_formula_starts($value) ? "'" . $value : $value;
}

// The inverse of pg_csv_formula_guard() for a cell read back from a CSV:
// drops one apostrophe only when a sign follows it, so importing an
// unchanged export keeps '+90 532…' or '@name' as they were entered.
function pg_csv_formula_unguard($value)
{
    $value = (string) $value;

    return (($value !== '') && ($value[0] === "'") && pg_csv_formula_starts($value)) ? substr($value, 1) : $value;
}

// The escape character of fputcsv() and fgetcsv() for a panel export and its
// read back by Export to Excel: none from PHP 7.4 (exact RFC 4180, a quote
// is always doubled), a backslash before, where none is not taken. With a
// backslash, a quote right after one (JSON's \") was left undoubled and the
// cell broke in a spreadsheet.
function pg_csv_escape_char()
{
    return (PHP_VERSION_ID >= 70400) ? '' : '\\';
}

// Prepares an untrusted value for a double-quoted CSV cell: the formula guard
// plus doubled embedded quotes. Returns the cell body only; the caller adds
// the surrounding quotes.
function csv_cell($value)
{
    return str_replace('"', '""', pg_csv_formula_guard($value));
}

// One line of an export that a spreadsheet opens and an importer reads back
// (pg_csv_row_read()): the cells at $text_indexes take the formula guard,
// every cell is quoted and its quotes doubled; a backslash is a character as
// any other.
function pg_csv_export_line($cells, $text_indexes, $separator = ',')
{
    $cells = array_values($cells);

    foreach ($text_indexes as $index) {
        if (array_key_exists($index, $cells)) {
            $cells[$index] = pg_csv_formula_guard($cells[$index]);
        }
    }

    return '"' . implode('"' . $separator . '"', str_replace('"', '""', array_map('strval', $cells))) . "\"\n";
}

// The headers of a panel CSV download: UTF-8 named in the content type and
// the file offered as an attachment called $filename.
function pg_csv_download_headers($filename)
{
    return array(
        'Content-Type: text/csv; charset=utf-8',
        'Content-Disposition: attachment; filename=' . $filename,
    );
}

// Starts a panel CSV download: sends pg_csv_download_headers() and writes a
// UTF-8 byte order mark. Excel opens a CSV file without the mark in the
// system's ANSI code page, which turns Turkish letters into 'Ã¼' and 'ÅŸ'.
// The importers step over the mark (pg_csv_open()).
function pg_csv_download_start($filename)
{
    foreach (pg_csv_download_headers($filename) as $header) {
        header($header);
    }

    echo "\xEF\xBB\xBF";
}

// A date and time cell of a panel CSV export: the site's day/month order and
// clock with seconds and the time zone ('4/3/2026 17:05:09 +03' on a 24-hour
// site, '4/3/2026 5:05:09 PM +03' otherwise). The settings are read from
// DATE_FORMAT and TIME_FORMAT unless values are passed (tests).
function pg_csv_export_time($timestamp, $date_format = null, $time_format = null)
{
    if ($date_format === null) {
        $date_format = defined('DATE_FORMAT') ? DATE_FORMAT : 'month_day';
    }

    $day_code = ($date_format === 'month_day') ? 'n/j' : 'j/n';
    $time_code = (pg_time_format_code($time_format) === 'H:i') ? 'H:i:s' : 'g:i:s A';

    return date($day_code . '/Y ' . $time_code . ' T', (int) $timestamp);
}

// Opens an uploaded CSV file for fgetcsv(), which splits lines only on LF.
// LF and CRLF files are returned as they are; a classic Mac file, whose first
// line break is a lone CR, is copied into a temporary stream with each lone CR
// turned into LF. This replaces the auto_detect_line_endings setting,
// deprecated since PHP 8.1, and reads the same rows on every version.
// A leading UTF-8 byte order mark (Excel's "CSV UTF-8", the panel exports)
// is stepped over, so the first heading reads without it.
// A UTF-16 file with a byte order mark (Excel's "Unicode Text") is converted
// to UTF-8 first (pg_csv_utf16_handle()).
// A file that is not UTF-8 is read in the code page of the site's own
// language, or of Japan, China, Korea or Thailand (pg_csv_utf8_handle()).
// $encoding is the character set a person picked, '' for none; a byte order
// mark wins over it, and it wins over valid UTF-8 and the guess.
// Returns the handle, or false with $error 'open' when the file cannot be
// opened, 'write' when its copy does not fit the temporary folder, 'rows' when
// a spreadsheet kept each row in one cell and one of them cannot be taken out
// again (includes/fn/csv_rows_in_cells.php), 'set' when
// the picked name is not one of the list and 'letters' when the file cannot
// be in the picked set (pg_csv_open_message() has the sentence for each).
// $read says what was read: pg_csv_read_state().
function pg_csv_open($path, &$error = '', $encoding = '', &$read = null)
{
    $error = '';
    $read = pg_csv_read_state();
    $handle = @fopen($path, 'r');

    if (!$handle) {
        $error = $read['error'] = 'open';
        return false;
    }

    $utf16 = pg_csv_utf16_mark_encoding((string) fread($handle, 4));
    rewind($handle);

    // An unknown name is refused below, before a UTF-16 file is copied.
    if (($utf16 !== '') && (pg_csv_picked_set($encoding) !== null)) {
        $handle = pg_csv_utf16_handle($handle);
        $encoding = '';
    }

    if ($handle) {
        $handle = pg_csv_utf8_handle($handle, $encoding, $read);
    }

    if (!$handle) {
        $error = $read['error'] = ($read['error'] !== '') ? $read['error'] : 'write';
        return false;
    }

    if ($utf16 !== '') {
        $read = pg_csv_read_state(strtolower($utf16), 'mark');
    }

    $head = (string) fread($handle, 8192);

    // A CR at the end of the sample may be the first half of a CRLF.
    if (substr($head, -1) === "\r") {
        $head .= (string) fread($handle, 1);
    }

    $cr = strpos($head, "\r");
    $lf = strpos($head, "\n");

    $start = (substr($head, 0, 3) === "\xEF\xBB\xBF") ? 3 : 0;

    fseek($handle, $start);

    if (($cr === false) || (($lf !== false) && ($lf <= $cr + 1))) {
        return pg_csv_rows_apart($handle, $error, $read);
    }

    $copy = fopen('php://temp', 'w+');
    $pending = '';
    $written = true;

    while ($written && !feof($handle)) {
        $chunk = $pending . (string) fread($handle, 65536);
        $pending = '';

        // Hold back a trailing CR until the next byte shows whether an LF
        // follows it.
        if ((substr($chunk, -1) === "\r") && !feof($handle)) {
            $pending = "\r";
            $chunk = substr($chunk, 0, -1);
        }

        $written = pg_stream_write_all($copy, preg_replace('/\r(?!\n)/', "\n", $chunk));
    }

    if ($written && ($pending !== '')) {
        $written = pg_stream_write_all($copy, "\n");
    }

    $copy = pg_csv_copy_finish($handle, $copy, $written);

    if (!$copy) {
        $error = $read['error'] = 'write';
        return false;
    }

    return pg_csv_rows_apart($copy, $error, $read);
}

// The handle of pg_csv_open() with each row in cells of its own, for a comma
// separated file a spreadsheet opened with every row in one cell and saved so
// (pg_csv_rows_in_cells_handle()). Any other file keeps its handle. False with
// $error 'rows' and the line in $read when a row cannot be taken apart.
function pg_csv_rows_apart($handle, &$error, &$read)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/csv_rows_in_cells.php');

    $handle = pg_csv_rows_in_cells_handle($handle, $line);

    if (!$handle) {
        $error = $read['error'] = ($line > 0) ? 'rows' : 'write';
        $read['line'] = $line;
    }

    return $handle;
}

// What a CSV file was read as: encoding ('windows-1252', as
// pg_office_csv_sets() names it), source ('mark' a byte order mark, 'pick' a
// person's, 'utf-8' its bytes, 'answer' the server it was fetched from, 'guess'
// the site's language), error (as
// pg_csv_open()'s, '' when it was read) and line, the first line of the file
// that is not in the picked set, or whose row cannot be taken out of its cell.
function pg_csv_read_state($encoding = '', $source = '', $error = '', $line = 0)
{
    return array('encoding' => $encoding, 'source' => $source, 'error' => $error, 'line' => $line);
}

// The sentence that says which character set a file was read as ("Read as
// Windows-1252"), '' for a file read as UTF-8 or by its byte order mark, and
// for one that was refused. Not escaped.
function pg_csv_read_text($read)
{
    $encoding = isset($read['encoding']) ? (string) $read['encoding'] : '';

    if (($encoding === '') || ($encoding === 'utf-8') || !empty($read['error']) || !in_array($read['source'], array('pick', 'answer', 'guess'), true)) {
        return '';
    }

    return lang(array('string' => 'Read as {var:1}', 'vars' => pg_text_encoding_label($encoding)));
}

// The sentence for a file pg_csv_open() refused; $read, as it set it, names
// the set and the line of a pick the file cannot be in. $advice is what to do
// about a file whose rows stand in one cell each ('rows'), where the importer
// knows better than the general sentence. Not escaped.
function pg_csv_open_message($error, $read = null, $advice = '')
{
    if ($error === 'set') {
        return lang('That character set is not one a file can be read in here. Choose one from the list.');
    }

    if ($error === 'letters') {
        return lang(array('string' => 'The file cannot be read as {var:1}: line {var:2} has a character that is not in it. Nothing was imported; choose another character set.', 'vars' => array(
            pg_text_encoding_label(isset($read['encoding']) ? $read['encoding'] : ''),
            isset($read['line']) ? (int) $read['line'] : 0,
        )));
    }

    if ($error === 'rows') {
        return lang(array('string' => 'The spreadsheet that saved this file kept each row in one cell, and line {var:1} cannot be taken apart again without a change to its text, so the file cannot be imported.', 'vars' => array(
            isset($read['line']) ? (int) $read['line'] : 0,
        ))) . ' ' . (($advice !== '') ? $advice : lang('Export the list again as an Excel workbook (.xlsx) and make your change in that file. If there is no such export, open the CSV file in Excel with Data > From Text/CSV and choose the comma as the delimiter.'));
    }

    return ($error === 'open')
        ? lang('The file could not be read.')
        : lang('The server could not write a temporary file.');
}

// What a form says about the character set of the file chosen on it: the set
// it was read as, or why it cannot be read; '' for a workbook ($read null) and
// a file that leaves nothing to tell. Not escaped.
function pg_csv_set_told($read)
{
    if (!is_array($read)) {
        return '';
    }

    return ($read['error'] !== '') ? pg_csv_open_message($read['error'], $read) : pg_csv_read_text($read);
}

// The "Character set" choice of an import form, posted as "encoding": the one
// select every importer of a CSV file draws under its file box. The first
// option is no pick, so the set is found from the file (pg_csv_open()).
// $picked is the option chosen, as a refused form comes back with it; $told
// adds the line a screen's script fills with the answer about the chosen file
// (pg_csv_set_told()); $small is the field of a drawer. $help is the line
// under it, for a form that takes no CSV file.
function pg_csv_set_field($picked = '', $told = false, $small = false, $help = '')
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/office.php');

    $help = ($help === '') ? lang('For a CSV file whose letters come out wrong: choose the set it was saved in. A workbook needs no choice.') : $help;
    $picked = is_string($picked) ? strtolower($picked) : '';
    $sets = array_merge(array(array('encoding' => 'utf-8', 'label' => 'UTF-8')), pg_office_csv_sets());
    $options = '<option value="">' . h(lang('Find it from the file')) . '</option>';

    foreach ($sets as $set) {
        $options .= '<option value="' . h($set['encoding']) . '"' . (($set['encoding'] === $picked) ? ' selected' : '') . '>' . h($set['label']) . '</option>';
    }

    return '<div class="my-3">
        <label class="pg-field-label" for="csv_set">' . h(lang('Character set')) . '</label>
        <select class="pg-input' . ($small ? ' pg-input-sm' : '') . '" id="csv_set" name="encoding" aria-describedby="csv_set_help">' . $options . '</select>
        <div class="pg-field-help" id="csv_set_help">' . h($help) . '</div>'
        . ($told ? '
        <div class="pg-field-help" id="csv_set_told" role="status"></div>' : '') . '
    </div>';
}

// The pick of pg_csv_set_field() in this request, for pg_csv_open(), which
// refuses a name it does not know: '' for no pick, and for a workbook, whose
// rows pg_sheet_import_upload() wrote to the file as UTF-8.
function pg_csv_set_posted($field = 'file')
{
    $picked = $_POST['encoding'] ?? '';

    return (is_string($picked) && empty($_FILES[$field]['from_workbook'])) ? $picked : '';
}

// Ends the copy of a CSV file into a temporary stream: the copy at its start,
// or false when a part of it is missing, so a cut-off file is never read as a
// whole one. Past 2 MB php://temp moves what it held in memory to a file in
// the system's temporary folder and does not say when that did not fit, so
// the bytes kept are compared with the bytes written as well.
function pg_csv_copy_finish($handle, $copy, $written)
{
    fclose($handle);

    $stat = $written ? fstat($copy) : false;

    if (!isset($stat['size']) || ((int) $stat['size'] !== (int) ftell($copy))) {
        fclose($copy);
        return false;
    }

    rewind($copy);

    return $copy;
}

// The UTF-16 encoding a file's byte order mark names: 'UTF-16LE' for FF FE,
// 'UTF-16BE' for FE FF, '' for anything else. FF FE 00 00 is UTF-32 LE's
// mark, not UTF-16's, so it gives ''.
function pg_csv_utf16_mark_encoding($head)
{
    $head = (string) $head;

    if (substr($head, 0, 2) === "\xFE\xFF") {
        return 'UTF-16BE';
    }

    if ((substr($head, 0, 2) === "\xFF\xFE") && (substr($head, 2, 2) !== "\x00\x00")) {
        return 'UTF-16LE';
    }

    return '';
}

// A handle whose bytes are UTF-8 for a file that starts with a UTF-16 byte
// order mark: Excel saves "Unicode Text" as tab separated UTF-16 LE, which
// read byte by byte gave headings full of NUL bytes and a row of one NUL cell
// after each line. The file is copied into a temporary stream in chunks, the
// mark left out; a chunk never ends inside a code unit or between the two
// halves of a surrogate pair. Any other handle is returned at its start.
// Returns false, the handle closed, when the copy does not fit the temporary
// folder.
function pg_csv_utf16_handle($handle)
{
    $encoding = pg_csv_utf16_mark_encoding((string) fread($handle, 4));

    if ($encoding === '') {
        rewind($handle);
        return $handle;
    }

    fseek($handle, 2);
    $copy = fopen('php://temp', 'w+');
    $pending = '';
    $written = true;
    // The byte of a code unit that holds its high bits.
    $high = ($encoding === 'UTF-16LE') ? 1 : 0;

    while ($written && !feof($handle)) {
        $chunk = $pending . (string) fread($handle, 65536);
        $keep = strlen($chunk) % 2;

        // A high surrogate (D800-DBFF) at the end waits for its low half.
        $last = strlen($chunk) - $keep - 2;
        if (($last >= 0) && ((ord($chunk[$last + $high]) & 0xFC) === 0xD8)) {
            $keep += 2;
        }

        $pending = ($keep > 0) ? substr($chunk, -$keep) : '';
        $chunk = ($keep > 0) ? substr($chunk, 0, -$keep) : $chunk;

        if ($chunk !== '') {
            $written = pg_stream_write_all($copy, (string) mb_convert_encoding($chunk, 'UTF-8', $encoding));
        }
    }

    if ($written && ($pending !== '')) {
        $written = pg_stream_write_all($copy, (string) mb_convert_encoding($pending, 'UTF-8', $encoding));
    }

    return pg_csv_copy_finish($handle, $copy, $written);
}

// A handle whose lines are all UTF-8. A spreadsheet program saves "CSV (Comma
// delimited)" in the code page of its computer's country, whose letters are
// not UTF-8: a utf8mb4 column cut 'Güral' to 'G' and the headings did not
// match. The handle is returned as it is, at its start, when every line is
// UTF-8; otherwise the file is copied into a temporary stream, read in the
// code page its bytes and the site's own language say
// (pg_text_handle_encoding()); a UTF-8 line beside one in a one-byte page
// keeps its letters.
// $encoding is the set a person picked, '' for none: unless the file starts
// with a UTF-8 byte order mark, all of it is read in that set.
// $read is set to what was read (pg_csv_read_state()). Returns false, the
// handle closed, when the copy does not fit the temporary folder ('write'),
// the name is unknown ('set') or the file is not in the set ('letters').
function pg_csv_utf8_handle($handle, $encoding = '', &$read = null)
{
    $picked = pg_csv_picked_set($encoding);

    if ($picked === null) {
        fclose($handle);
        $read = pg_csv_read_state('', 'pick', 'set');
        return false;
    }

    $marked = ((string) fread($handle, 3) === "\xEF\xBB\xBF");
    rewind($handle);

    if (($picked !== '') && !$marked) {
        return pg_csv_picked_handle($handle, $picked, $read);
    }

    $encoding = pg_text_handle_encoding($handle);

    if ($encoding === 'UTF-8') {
        $read = pg_csv_read_state('utf-8', $marked ? 'mark' : 'utf-8');
        return $handle;
    }

    $copy = fopen('php://temp', 'w+');
    $written = true;

    while ($written && (($line = fgets($handle)) !== false)) {
        $written = pg_stream_write_all($copy, pg_text_file_utf8($line, $encoding));
    }

    $copy = pg_csv_copy_finish($handle, $copy, $written);
    $read = pg_csv_read_state(strtolower($encoding), 'guess', $copy ? '' : 'write');

    return $copy;
}

// A picked character set by its name in the one list, pg_office_csv_sets(),
// or 'utf-8': '' when nothing was picked, null for a name that is neither.
function pg_csv_picked_set($encoding)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/office.php');

    $encoding = strtolower((string) $encoding);

    if (($encoding === '') || ($encoding === 'utf-8')) {
        return $encoding;
    }

    return in_array($encoding, array_column(pg_office_csv_sets(), 'encoding'), true) ? $encoding : null;
}

// The UTF-8 copy of a file read in the one set $encoding
// (pg_csv_picked_set()), from its start. The whole file is read before the
// copy is handed over, so a set the file cannot be in is found before any
// row: false then, with the line in $read. Read a block at a time, each
// ending at a line break, which is never a part of a letter in these sets.
function pg_csv_picked_handle($handle, $encoding, &$read = null)
{
    $read = pg_csv_read_state($encoding, 'pick');
    $copy = fopen('php://temp', 'w+');
    $written = true;
    $pending = '';
    $line = 1;

    while ($written && (($pending !== '') || !feof($handle))) {
        $looked = max(0, strlen($pending) - 1);
        $pending .= (string) fread($handle, 65536);
        $end = strlen($pending);

        if (!feof($handle)) {
            // A CR at the end may be the first half of a CRLF.
            $end = 0;

            foreach (array("\n", "\r") as $break) {
                $at = strrpos($pending, $break, $looked);
                $end = (($at !== false) && (($break === "\n") || ($at < strlen($pending) - 1))) ? max($end, $at + 1) : $end;
            }

            if ($end === 0) {
                continue;
            }
        }

        $block = (string) substr($pending, 0, $end);
        $pending = (string) substr($pending, $end);
        $text = pg_text_set_strict($block, $encoding);

        if ($text === null) {
            fclose($handle);
            fclose($copy);
            $read = pg_csv_read_state($encoding, 'pick', 'letters', $line + pg_csv_line_not_in_set($block, $encoding));
            return false;
        }

        $line += preg_match_all('/\r\n?|\n/', $block);
        $written = pg_stream_write_all($copy, $text);
    }

    $copy = pg_csv_copy_finish($handle, $copy, $written);
    $read['error'] = $copy ? '' : 'write';

    return $copy;
}

// How many lines stand before the first line of $text that is not in the set.
function pg_csv_line_not_in_set($text, $encoding)
{
    foreach (preg_split('/\r\n?|\n/', $text) as $index => $part) {
        if (pg_text_set_strict($part, $encoding) === null) {
            return $index;
        }
    }

    return 0;
}

// The bytes of a chosen text file as UTF-8 without a byte order mark, for an
// importer that holds them: read in the order of pg_csv_open(), a byte order
// mark, $encoding (the set a person picked, '' for none), valid UTF-8, the
// guess. Returns null when the pick is refused; $read says what was read
// (pg_csv_read_state()), and pg_csv_open_message() has the sentence.
function pg_csv_bytes_utf8($bytes, $encoding = '', &$read = null)
{
    $bytes = (string) $bytes;
    $picked = pg_csv_picked_set($encoding);

    if ($picked === null) {
        $read = pg_csv_read_state('', 'pick', 'set');
        return null;
    }

    $utf16 = pg_csv_utf16_mark_encoding($bytes);

    if ($utf16 !== '') {
        $read = pg_csv_read_state(strtolower($utf16), 'mark');
        return (string) mb_convert_encoding(substr($bytes, 2), 'UTF-8', $utf16);
    }

    $marked = (strncmp($bytes, "\xEF\xBB\xBF", 3) === 0);

    if ($marked) {
        $bytes = (string) substr($bytes, 3);
    } elseif ($picked !== '') {
        $text = pg_text_set_strict($bytes, $picked);
        $read = ($text === null)
            ? pg_csv_read_state($picked, 'pick', 'letters', 1 + pg_csv_line_not_in_set($bytes, $picked))
            : pg_csv_read_state($picked, 'pick');
        return $text;
    }

    $found = pg_text_file_encoding($bytes);
    $read = ($found === 'UTF-8') ? pg_csv_read_state('utf-8', $marked ? 'mark' : 'utf-8') : pg_csv_read_state(strtolower($found), 'guess');

    return pg_text_file_utf8($bytes, $found);
}

// The separator of an imported CSV file, read from its header line: of the
// comma, the semicolon and the tab, the one the line holds most; the comma
// when it holds none (a file of one column). Excel saves a CSV file with the
// list separator of the computer's region, a semicolon in Turkish.
// Quoted headings are left out of the count: "Last, First";email is a
// semicolon file. A doubled quote inside a heading closes and reopens the
// quoted span, so it is left out as well; an unclosed quote stays counted.
function pg_csv_separator($header_line)
{
    $header_line = (string) $header_line;
    $unquoted = preg_replace('/"[^"]*"/', '', $header_line);

    if (is_string($unquoted)) {
        $header_line = $unquoted;
    }

    $best = ',';
    $most = substr_count($header_line, ',');

    foreach (array(';', "\t") as $separator) {
        $count = substr_count($header_line, $separator);

        if ($count > $most) {
            $best = $separator;
            $most = $count;
        }
    }

    return $best;
}

// Reads the header line of a handle from pg_csv_open() for its separator and
// moves back to where that line started, so fgetcsv() reads the headings
// next. Never back to 0: that would land on a byte order mark the open
// stepped over, which left in front of a quoted heading keeps the quotes in
// the name.
// A handle pg_csv_open() refused ends the request with the reason: read on,
// it is a server error on PHP 8 and an endless row of empty ones before that.
function pg_csv_read_separator($handle)
{
    if (!$handle) {
        output_error(h(pg_csv_open_message('write')) . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
    }

    $start = (int) ftell($handle);
    $header_line = (string) fgets($handle);
    fseek($handle, $start);

    return pg_csv_separator($header_line);
}

// The number of file lines a row read by fgetcsv() took: a quoted cell can
// hold line breaks. Used to name a row by the line it starts on.
function pg_csv_row_lines($row)
{
    return 1 + preg_match_all('/\r\n?|\n/', implode('', (array) $row));
}

// Whether a row read by fgetcsv() holds no value: a blank line, or one of
// separators and spaces only, which Excel writes for an emptied row.
function pg_csv_row_blank($row)
{
    foreach ((array) $row as $value) {
        if (trim((string) $value) !== '') {
            return false;
        }
    }

    return true;
}

// The headings of an imported file as one line of text for a message:
// trimmed, blank ones left out, joined with commas. Not escaped.
function pg_csv_headings_text($headings)
{
    $names = array();

    foreach ((array) $headings as $heading) {
        $heading = trim((string) $heading);

        if ($heading !== '') {
            $names[] = $heading;
        }
    }

    return implode(', ', $names);
}

// The lines of an imported file that were skipped or changed, as
// 'Line n: reason' texts: the first $limit of them, then one line counting
// the rest. $problems is a list of array(line number, reason). Not escaped.
function pg_csv_problem_list($problems, $limit = 20)
{
    $list = array();

    foreach (array_slice((array) $problems, 0, $limit) as $problem) {
        $list[] = lang(array('string' => 'Line {var:1}: {var:2}', 'vars' => array($problem[0], $problem[1])));
    }

    if (count($problems) > $limit) {
        $list[] = lang(array('string' => 'and {var:1} more line(s) that could not be used.', 'vars' => array(count($problems) - $limit)));
    }

    return $list;
}

// glob() with brace alternatives ("{csv,xlsx}", "{,.}") on every PHP build.
// GLOB_BRACE is a GNU extension: PHP built against musl (Alpine images) or
// another non-GNU libc does not define the constant, and naming it there is a
// fatal error, so a pattern that works on the developer's host could take a
// whole screen down on a customer's. Where the constant exists the call is
// passed straight to glob(); elsewhere the braces are expanded here, one group
// at a time, and the matches of the resulting plain patterns are merged in
// order without duplicates. Returns an array in every case, also when glob()
// reports a failure with false.
function pg_glob_brace($pattern, $flags = 0)
{
    if (defined('GLOB_BRACE')) {
        return (array) glob($pattern, $flags | GLOB_BRACE);
    }
    if (!preg_match('/\{([^{}]*)\}/', $pattern, $match, PREG_OFFSET_CAPTURE)) {
        return (array) glob($pattern, $flags);
    }
    $before = substr($pattern, 0, $match[0][1]);
    $after = substr($pattern, $match[0][1] + strlen($match[0][0]));
    $files = array();
    foreach (explode(',', $match[1][0]) as $alternative) {
        $files = array_merge($files, pg_glob_brace($before . $alternative . $after, $flags));
    }
    return array_values(array_unique($files));
}

/**
 * Request parameters that only ever carry one value, removed when they arrive
 * as an array (?send_to[]=x), so that they count as not given.
 *
 * init.php calls it for send_to and from. The screens print them into hidden
 * fields and links with h() and urlencode(), which stop the request on an
 * array: twenty panel screens and the login pages answered ?send_to[]=x with
 * an error page. The value is checked in $_GET, $_POST and $_REQUEST
 * separately; a string is left exactly as it came.
 *
 * @param  array $names Parameter names
 * @return void
 */
function pg_request_single_values($names)
{
    foreach ($names as $name) {
        if (isset($_GET[$name]) && !is_string($_GET[$name])) {
            unset($_GET[$name]);
        }

        if (isset($_POST[$name]) && !is_string($_POST[$name])) {
            unset($_POST[$name]);
        }

        if (isset($_REQUEST[$name]) && !is_string($_REQUEST[$name])) {
            unset($_REQUEST[$name]);
        }
    }
}

/**
 * One row of a list a form posts (lines[n][field], categories[id][field]),
 * with only the fields that hold one value.
 *
 * pg_request_single_values() cannot reach inside a list. A field of a row
 * posted as an array (lines[0][description][]=x) is left out, so it counts
 * as not given, the same as a form's own field: (string) wrote it as "Array"
 * and logged "Array to string conversion". A row that is not a set of fields
 * is an empty row. Numbers and booleans stay, so a stored row or a decoded
 * JSON body reads the same as before.
 *
 * @param  mixed $row
 * @return array
 */
function pg_request_row_values($row)
{
    return is_array($row) ? array_filter($row, 'is_scalar') : array();
}

/**
 * The posted fields that carry a list where their form draws none, or a
 * deeper list than it draws.
 *
 * For a screen that has to refuse such a request rather than read the field
 * as not given: a settings save writes every field it reads, so "not given"
 * would store an empty value over the setting. Only a hand-made request
 * sends hostname[]=x or languages[en][label][]=x; escape() and trim() stopped
 * it with a TypeError and (string) stored "Array".
 *
 * $lists names the fields the form draws as lists, with how many levels of
 * keys they carry: job_dispatch_job[name] is one, languages[code][label] is
 * two. A value that is not a list fits every field; the screens take it as
 * one value.
 *
 * @param  mixed $values the request, usually $_POST
 * @param  array $lists  name => levels of keys
 * @return array the names that do not fit, in request order
 */
function pg_request_unexpected_lists($values, $lists = array())
{
    $names = array();

    foreach ((is_array($values) ? $values : array()) as $name => $value) {
        if (!pg_request_list_fits($value, isset($lists[$name]) ? (int) $lists[$name] : 0)) {
            $names[] = (string) $name;
        }
    }

    return $names;
}

/**
 * Whether a value is a list no deeper than the levels given, with one value
 * at the end of every branch (see pg_request_unexpected_lists()).
 *
 * @param  mixed $value
 * @param  int   $levels
 * @return bool
 */
function pg_request_list_fits($value, $levels)
{
    if (!is_array($value)) {
        return true;
    }

    if ($levels < 1) {
        return false;
    }

    foreach ($value as $item) {
        if (!pg_request_list_fits($item, $levels - 1)) {
            return false;
        }
    }

    return true;
}

/**
 * Refuses a record screen's save when a posted field carries a list its form
 * does not draw (pg_request_unexpected_lists()): the form error "Sorry, the
 * value you entered for {names} is not valid." and a redirect back to the
 * screen, before the fields reach the session or anything is written.
 * Returns when every field fits.
 *
 * The record saves write the fields they read, so a field read as not given
 * would be saved blank; (string) of a list logged "Array to string
 * conversion" and saved "Array".
 *
 * @param  liveform $liveform the screen's form
 * @param  string   $screen   the screen to go back to, below the software
 *                            directory, with its query string
 * @param  array    $lists    name => levels of keys of the fields the form
 *                            draws as lists
 * @return void
 */
function pg_request_refuse_lists($liveform, $screen, $lists = array())
{
    $names = pg_request_unexpected_lists($_POST, $lists);

    if (!$names) {
        return;
    }

    $liveform->add_error(lang(array('string' => 'Sorry, the value you entered for {var:1} is not valid.', 'vars' => h(implode(', ', $names)))));
    go(PATH . SOFTWARE_DIRECTORY . '/' . $screen);
}

function escape_url($url)
{
    if (!is_scalar($url) || $url === '') {
        return false;
    }
    // Allow common safe URL forms
    if ((mb_substr($url, 0, 1) === '/') || (mb_substr($url, 0, 3) === '../') || (mb_substr($url, 0, 2) === '//') || (mb_substr($url, 0, 7) === 'http://') || (mb_substr($url, 0, 8) === 'https://')) {
        return $url;
    }
    return false;
}

/**
 * Why an address typed for a visitor's browser is not a web address or a
 * path on this site: '' when it is one, else the message to show. The save
 * rule of the address fields a site page opens (a short link's destination,
 * an auto dialog's URL): no space or control character (a browser drops a
 * tab or a line break, so "java\tscript:" is "javascript:"), no scheme but
 * http and https, no protocol-relative "//host" and no backslash (a browser
 * reads "\" as "/" in a web address). Trimmed first; the caller checks that
 * an address was given.
 *
 * @param  mixed  $url
 * @return string
 */
function pg_web_address_problem($url)
{
    $url = trim(is_scalar($url) ? (string) $url : '');

    if (preg_match('/[\x00-\x20\x7f]/', $url) === 1) {
        return lang('Sorry, you may not enter a space in the URL.');
    }

    if (((preg_match('/^([A-Za-z][A-Za-z0-9+.-]*):/', $url, $found) === 1) && !in_array(strtolower($found[1]), array('http', 'https'), true))
        || (strpos($url, '//') === 0) || (strpos($url, '\\') !== false)) {
        return lang('The address must be a web address or a path on this site.');
    }

    return '';
}

/**
 * Whether a browser opens a stored address with no scheme or with http or
 * https: the check where such an address is printed for a page, so that a
 * row saved before its field had pg_web_address_problem() cannot run as
 * script (javascript:, data:, vbscript:) in the site's origin. The address
 * is read as a browser's URL parser reads it: control characters and spaces
 * around it dropped, tabs and line breaks dropped anywhere. A "//host" or a
 * backslash is let through here: it keeps the page's own http or https.
 *
 * @param  mixed $url
 * @return bool
 */
function pg_address_opens_as_web($url)
{
    $url = str_replace(array("\t", "\n", "\r"), '', trim(is_scalar($url) ? (string) $url : '', "\x00..\x20"));

    if (preg_match('/^([A-Za-z][A-Za-z0-9+.-]*):/', $url, $found) !== 1) {
        return true;
    }

    return in_array(strtolower($found[1]), array('http', 'https'), true);
}

function unhtmlspecialchars($string)
{
    if (function_exists('htmlspecialchars_decode')) {
        return htmlspecialchars_decode($string, ENT_QUOTES);
    } else {
        $string = str_replace('&amp;', '&', $string);
        $string = str_replace('&quot;', '"', $string);
        $string = str_replace('&#39;', '\'', $string);
        $string = str_replace('&#039;', '\'', $string);
        $string = str_replace('&lt;', '<', $string);
        $string = str_replace('&gt;', '>', $string);
        return $string;
    }
}

function mysqli_fetch_items($result)
{
    $items = array();
    if (!($result instanceof mysqli_result)) {
        return $items;
    }
    while ($row = mysqli_fetch_assoc($result)) {
        $items[] = $row;
    }
    return $items;
}
// Used for critical errors which aborts any page rendering
// that we might have done so far and shows an error.
/**
 * Whether a page is being rendered by the SEO structure pass right now.
 *
 * Set around the render in pg_seo_analyze_page() and read by output_error():
 * inside the pass, a render that cannot complete has to surface as an
 * exception the pass can catch, not as an error screen followed by exit().
 * The pass walks hundreds of pages in one process, and one page that cannot
 * render standalone must cost that page its score, not the run.
 *
 * @param bool|null $set
 * @return bool
 */
function pg_seo_rendering($set = null)
{
    static $value = false;

    if ($set !== null) {
        $value = (bool) $set;
    }

    return $value;
}

/**
 * While this is on, output_error() throws instead of printing its screen.
 *
 * For a caller that is not a browser asking for a page: a JSON endpoint has to
 * answer in JSON, and an HTML error screen reaches it as "unexpected token <"
 * -- the operator is then told nothing at all. The endpoint turns this on,
 * catches, and reports the message its own way. Off by default, so an ordinary
 * request still gets the error screen.
 *
 * @param bool|null $set
 * @return bool
 */
function pg_error_throws($set = null)
{
    static $value = false;

    if ($set !== null) {
        $value = (bool) $set;
    }

    return $value;
}


/**
 * The line an error page shows beside its "Go back" link to a browser that
 * runs no scripts. Pure.
 *
 * @param string $text plain text
 * @return string a <noscript> element
 */
function pg_error_no_script_back_html($text)
{
    return ' <noscript>' . htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8') . '</noscript>';
}

function output_error($error_message, $response_code = 0)
{
    // Not an error screen when the SEO pass is rendering: that pass runs
    // hundreds of renders in one process and would otherwise end - with this
    // page's error screen as its output - on the first page that cannot be
    // built standalone. Thrown instead, caught by the pass, recorded against
    // the page. Same for a caller that asked for JSON.
    if (pg_seo_rendering() || pg_error_throws()) {
        throw new RuntimeException(trim(strip_tags((string) $error_message)));
    }

    // A connection lost half way is a busy site: the guard answers 503, in
    // JSON for api.php, the Site API and MCP. The installer and the update do
    // not load the guard and show their own error.
    if (function_exists('pg_db_guard_stop_if_lost')) {
        pg_db_guard_stop_if_lost();
    }

    // A Site API or MCP client reads JSON: the page below would reach it as
    // "200" and a piece of HTML, and its Idempotency-Key would stay "in
    // progress". Thrown, it is the fault's answer: 500 server_error
    // (includes/api/fault.php).
    if (defined('PG_API_ENTRY') && function_exists('api_fault_guard')) {
        throw new RuntimeException(trim(strip_tags((string) $error_message)));
    }

    // A missing address may be one that a short link with a * in its name
    // stands for (includes/fn/short_link_redirects.php); then this does not
    // return. Otherwise it goes into the 404 log (includes/fn/not_found_log.php).
    if (((int) $response_code === 404) && function_exists('pg_short_link_not_found')) {
        pg_short_link_not_found();
        pg_not_found_log_mark();
    }

    // The way back is a script: without one the link does nothing, and what was
    // typed is lost only when the visitor opens the form again instead.
    if (stripos((string) $error_message, 'javascript:history') !== false) {
        $error_message .= pg_error_no_script_back_html(lang('JavaScript is switched off in your browser. Go back with the browser\'s own Back button: what you typed is still there.'));
    }

    set_response_code($response_code);
    $mysql_error = '';
    if (db::$con) {
        $mysql_error = mysqli_error(db::$con);
    }
    // If debug is enabled or if the error was generated by the install/update script
    // and there is a MySQL error, then output the error.
    if (((defined('DEBUG') and DEBUG) || (defined('INSTALL_OR_UPDATE') and INSTALL_OR_UPDATE)) && ($mysql_error)) {
        $debug_message = h($mysql_error) . '<br />';
    } elseif ($mysql_error) {
        $debug_message = lang('The administrator can turn on Verbose Database Errors in the settings in order to see more information about this error the next time it occurs.');
    } else {
        $debug_message = '';
    }

    // A 503 is maintenance mode or a new site being set up
    // (pg_maintenance_gate()): a notice to the visitor, not an error.
    $content = ((int) $response_code === 503)
        ? '<div>' . $error_message . '<br />' . $debug_message . '</div>'
        : '<div style="color: red">' . lang('Error') . ': ' . $error_message . '<br />' . $debug_message . '</div>';

    // A panel user's error on a panel screen is the panel's, not the site's:
    // it is drawn in the panel's own frame below, with a way back to the
    // panel. The bare message printed when the database fails carries that
    // way back too.
    $panel_link = pg_error_panel_link(
        (string) ($_SERVER['SCRIPT_NAME'] ?? ''),
        defined('SOFTWARE_DIRECTORY') ? SOFTWARE_DIRECTORY : '',
        defined('USER_ROLE') ? USER_ROLE : null
    );

    if ($panel_link !== '') {
        $content .= '<p><a href="' . h($panel_link) . '">' . h(lang('Back to the control panel')) . '</a></p>';
    }

    // If the db connection failed or there was an error, then just output error message content
    // without error page, in order to avoid infinite errors.
    if (!db::$con or $mysql_error != '') {
        echo $content;
        exit();
        // else there is not a MySQL error, so output error message content on error page
    } else {
        // If we don't know if the user is logged in (maybe because the error happened
        // early), then set that the user is not logged,
        // We need to set this constant, because other logic might run
        // during the output of the error screen, that assumes the constant is set.
        // For example, we had issue where setTimezone would try to use USER_TIMEZONE
        // and a PHP error would occur, because the constant was not set.
        if (!defined('USER_LOGGED_IN')) {
            define('USER_LOGGED_IN', false);
        }
        // The error screen renders the full front-end page pipeline, and that
        // pipeline reads $_SESSION in a lot of places. output_error() can fire
        // before init.php gets as far as session_start() (a settings or database
        // failure, a redirect check that aborts), and then $_SESSION does not
        // exist at all. Define it as an empty array so those reads see the same
        // "nothing in the session yet" state a brand new visitor produces,
        // instead of "Undefined global variable $_SESSION". We exit() right
        // after this, so this never races a later session_start().
        if (!isset($_SESSION)) {
            $_SESSION = array();
        }
        // A panel screen's error ("Record not found." on Edit Page, Edit
        // Short Link ...) is drawn in the panel's own frame, never in the
        // site's design. A designed error page prints only its own blocks:
        // its 404 block said "the page you are looking for may have been
        // moved" with the shop's header and footer, and the panel's message
        // and its way back were lost (#9024).
        if ($panel_link !== '') {
            echo pg_error_panel_screen($error_message, $panel_link);
            exit();
        }
        // A designed error page (error_page widget) prints the message and
        // the code in its own layout rather than the block above.
        pg_sw_error_context($error_message, $response_code);
        // While the site's pages are held there is no error page to draw it
        // in (get_error_screen()): the notice stands under the site's name.
        if (((int) $response_code === 503) && pg_page_type_screen_kept_to_panel()) {
            $content = pg_maintenance_card($error_message, _pg_member_site_name());
        }
        $screen = get_error_screen($content);
        // The screen leaves the way a page does (get_page.php): the language
        // of the site, or of the language the address was asked in with the
        // prefix on its links, and the language switchers drawn. The design
        // tree's output says lang="en" whatever the site's language, and the
        // browser changes case by it: "MÜŞTERİ" in Turkish, "MÜŞTERI" in
        // English.
        if (function_exists('pg_tr_finalize')) {
            $screen = pg_tr_finalize($screen);
        }
        echo $screen;
        exit();
    }
}
// The control panel address an error screen links back to: for a user of
// role 0-2 (role 3 includes site members) on a script of the software
// directory other than the page renderer, whose errors are the site's own.
// '' otherwise.
function pg_error_panel_link($script_name, $software_directory, $role)
{
    $parts = explode('/', trim(str_replace('\\', '/', (string) $script_name), '/'));
    $script = (string) array_pop($parts);
    $directory = (string) array_pop($parts);

    if (($role === null) || ($role === '') || ((int) $role > 2) || ((string) $software_directory === '') || ($directory !== (string) $software_directory) || in_array($script, array('', 'get_page.php', 'router.php', 'index.php'), true)) {
        return '';
    }

    return (defined('PATH') ? PATH : '/') . $software_directory . '/welcome.php';
}
// The whole page output_error() prints for a panel screen's error: the
// panel's own frame (output_header_secure(), Bootstrap 6 and the panel's
// stylesheet, the panel's language) around pg_error_panel_card().
function pg_error_panel_screen($error_message, $panel_link)
{
    return output_header_secure(array('title' => lang('Error'), 'icon' => 'welcome'))
        . pg_error_panel_card($error_message, $panel_link)
        . output_footer_secure();
}
// The card of a panel screen's error: the message as the screen wrote it
// (HTML, often with its own "Go back" link) and a button back to the
// control panel at $panel_link (pg_error_panel_link()). Drawn on the card
// the sign-in screens without a site page use (pg_secure_card()).
function pg_error_panel_card($error_message, $panel_link)
{
    $body = '<div class="mb-7">' . $error_message . '</div>'
        . '<a class="btn btn-solid theme-primary w-100" href="' . h($panel_link) . '"><i class="bi bi-house me-3" aria-hidden="true"></i>' . h(lang('Back to the control panel')) . '</a>';

    return pg_secure_card('bi-exclamation-triangle', lang('Error'), $body);
}
// The following function is used to return our standard error styling around
// an error message.  This is used when we want to show an error on the page
// that generated the error, so an editor can continue to interact with the page
// via the toolbar and etc., instead of using output_error() which is generally
// used for critical errors which aborts the current page rendering
// and shows the error page, which does not have a toolbar and etc.
function error($content, $response_code = 0)
{
    // The classic catalog reports an item it cannot find this way: the
    // address may be one a short link with a * stands for, else it goes into
    // the 404 log.
    if (((int) $response_code === 404) && function_exists('pg_short_link_not_found')) {
        pg_short_link_not_found();
        pg_not_found_log_mark();
    }

    set_response_code($response_code);
    return '<div class="software_error">
            <img src="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/images/icon_error.png" alt="Error" title="" class="icon" style="float: none; display: inline-block; height: 1em; width: 1em; min-height: 16px; min-width: 16px">
            <div style="display: inline; vertical-align: top">
                <span class="description">' . lang('An error occurred') . ':</span> <span class="error">' . $content . '</span>
            </div>
        </div>';
}
// Text made safe to place in a /-delimited regular expression, so it matches
// itself. preg_quote() covers every metacharacter, the backslash and the dollar
// sign included: a tag holding "$50" never matched, and one holding "C:\pics"
// made the pattern fail to compile, which turned the caller's preg_replace()
// result into null.
function escape_regex($string)
{
    return preg_quote((string) $string, '/');
}

/**
 * Text made safe to use as (part of) a preg_replace() replacement, so it
 * arrives as written.
 *
 * PCRE reads $n, ${n} and \n in a replacement as back references, and a
 * reference to a group the pattern does not have prints nothing: "$400'dan"
 * in a meta description came out as "0'dan" ($40 dropped), "$50/yıl" as
 * "/yıl". Escaping the backslash and the dollar sign keeps every one of
 * them literal. A reference the caller writes next to the result ('$1')
 * keeps working.
 *
 * @param mixed $text
 * @return string
 */
function pg_regex_replacement($text)
{
    return addcslashes((string) $text, '\\$');
}

/**
 * Whether this request ends the remembered open state of the editor toolbar
 * over a site page ($_SESSION['software']['toolbar_enabled'], which
 * get_page.php reads to open the bar on the next site page).
 *
 * Only a panel screen opened as a top-level page ends it. The open bar covers
 * the whole site page, and its menu, page name, search and notifications all
 * lead into the panel: the flag stayed on after every such trip, and the next
 * visit to the site came up with the bar open over the page. The site page
 * itself (router.php, get_page.php) keeps it, as do the bar's own frame, a
 * panel screen in a dialog's frame and Ajax calls, whose Sec-Fetch-Dest is
 * not "document". A browser that sends no Sec-Fetch-Dest keeps it too.
 *
 * @param string $script_name $_SERVER['SCRIPT_NAME'].
 * @param string $fetch_dest  The request's Sec-Fetch-Dest header.
 * @return bool
 */
function pg_site_toolbar_state_ends($script_name, $fetch_dest)
{
    if (strtolower(trim((string) $fetch_dest)) !== 'document') {
        return false;
    }

    $script = basename((string) $script_name);

    return !in_array($script, array('router.php', 'get_page.php', 'toolbar.php'), true);
}

/**
 * Puts markup once after a page's opening body tag, else after its html tag,
 * else at the start: the editor toolbar a member of staff sees over a site
 * page (get_page.php).
 *
 * A "<body" or "<html" inside a script or a comment is not a tag and is
 * skipped. The tag used to be matched everywhere, so a page whose script held
 * that text got the toolbar twice, one copy written into the script's string.
 *
 * @param string $content The page.
 * @param string $markup  What goes in.
 * @return string
 */
function pg_insert_after_open_tag($content, $markup)
{
    $content = (string) $content;
    $skip = '<script\\b[^>]*>.*?<\\/script>(*SKIP)(*F)|<!--.*?-->(*SKIP)(*F)|';

    foreach (array('body', 'html') as $tag) {
        $count = 0;
        $result = preg_replace('/' . $skip . '(<' . $tag . '\\b[^>]*>)/is', '$1' . pg_regex_replacement($markup), $content, 1, $count);

        // null when PCRE gave up (backtrack limit): the next way in is tried.
        if (is_string($result) && ($count > 0)) {
            return $result;
        }
    }

    return $markup . $content;
}

/**
 * Where an edit screen sends the operator back to.
 *
 * The screens that open from the File Manager, the store and the user list all
 * carry "send_to" so that Cancel and the save both land back where the operator
 * actually came from, instead of the default list. This is the one place that
 * reads it, so every screen agrees on what a valid one is.
 *
 * It is a request value, so it may only ever be a path on this site: one leading
 * slash and no more. An absolute URL, a "//host" that borrows our scheme, or a
 * "javascript:" that would run the moment Cancel is clicked are all refused and
 * the screen's own default is used instead; so is "/\host", which browsers
 * follow as "//host". Control characters are refused too, as in
 * pg_safe_redirect_path().
 *
 * @param  string $fallback where to go when there is no usable send_to
 * @return string
 */
function pg_send_to_url($fallback = '')
{
    // A non-string value (?send_to[]=x) is no send_to: a cast would warn.
    $send_to = is_scalar($_REQUEST['send_to'] ?? null) ? trim((string) $_REQUEST['send_to']) : '';

    if ($send_to === '') {
        return $fallback;
    }

    // Any control character: CR/LF split a header, and browsers drop a tab or
    // newline inside a URL, which can turn "/<TAB>/host" into "//host".
    if (preg_match('/[\x00-\x1F\x7F]/', $send_to) === 1) {
        return $fallback;
    }

    if (mb_substr($send_to, 0, 1) !== '/') {
        return $fallback;
    }

    // Browsers read "/\host" as "//host", so a backslash is refused like a slash.
    $second = mb_substr($send_to, 1, 1);

    if (($second === '/') || ($second === '\\')) {
        return $fallback;
    }

    return $send_to;
}

/**
 * The liveform that carries a notice to the screen a redirect opens.
 *
 * A panel screen prints the form named after its own script
 * (view_folders.php prints 'view_folders', welcome.php 'welcome'). A screen
 * that follows send_to leaves its notice on the form of the screen it goes
 * to, so the notice shows there and is not kept for a screen the user opens
 * hours later. A target that is not a script (a site page) gets '': no panel
 * notice is left.
 *
 * Pure: no query.
 *
 * @param  string $location redirect path or URL
 * @return string form name, or '' when the target prints no panel form
 */
function pg_redirect_notice_form($location)
{
    $path = (string) parse_url((string) $location, PHP_URL_PATH);

    if (preg_match('~/([a-z0-9_]+)\.php$~', $path, $match) !== 1) {
        return '';
    }

    // A path that climbs out of its folder is no screen of the panel.
    if (strpos($path, '/../') !== false) {
        return '';
    }

    return $match[1];
}
/**
 * The list breadcrumb of a screen opened from that list: send_to when its
 * path is the same list (so the filter in its address stays), else the bare
 * list, since send_to may also be another screen such as Edit User.
 *
 * @param string $list_url the list's own address, without a query string
 * @return string
 */
function pg_send_to_list_url($list_url)
{
    $send_to = pg_send_to_url('');

    if ($send_to === '') {
        return $list_url;
    }

    $path = (string) parse_url($send_to, PHP_URL_PATH);

    return (basename($path) === basename($list_url)) ? $send_to : $list_url;
}
/**
 * Whether get_relative_time() and get_absolute_time() show a time in the
 * signed-in person's own time zone rather than the site's: the caller did not
 * ask for the site's ("timezone_type" => "site"), somebody is signed in, and
 * that person has a zone of their own. Leaving timezone_type out means "user",
 * which is how every caller of both functions leaves it.
 *
 * @param array  $properties    the properties the time function was given
 * @param bool   $signed_in     whether somebody is signed in (USER_LOGGED_IN)
 * @param string $user_timezone the person's zone, '' when none (USER_TIMEZONE)
 * @return bool
 */
function pg_time_in_user_zone($properties, $signed_in, $user_timezone)
{
    $asked = (is_array($properties) && isset($properties['timezone_type'])) ? (string) $properties['timezone_type'] : '';

    return ($asked !== 'site') && $signed_in && ((string) $user_timezone !== '');
}

// pg_time_in_user_zone() for this request. The constants are read through
// defined() because an error screen or a command line job can draw a time
// before init.php has decided who is signed in.
function pg_time_uses_user_zone($properties)
{
    $signed_in = defined('USER_LOGGED_IN') && USER_LOGGED_IN;
    $zone = ($signed_in && defined('USER_TIMEZONE')) ? (string) USER_TIMEZONE : '';

    return pg_time_in_user_zone($properties, $signed_in, $zone);
}

/**
 * Old time zone names (IANA "backward" links) and the current names that
 * replaced them. Debian and Ubuntu moved these links to the tzdata-legacy
 * package, so a PHP that reads the system's time zone database may not know
 * the old names, and new DateTimeZone() throws for them.
 *
 * @return array old name => current name
 */
function pg_timezone_legacy_names()
{
    return array(
        'US/Alaska'           => 'America/Anchorage',
        'US/Arizona'          => 'America/Phoenix',
        'US/Mountain'         => 'America/Denver',
        'US/Central'          => 'America/Chicago',
        'Canada/Saskatchewan' => 'America/Regina',
        'US/Eastern'          => 'America/New_York',
        'US/East-Indiana'     => 'America/Indiana/Indianapolis',
        'Canada/Atlantic'     => 'America/Halifax',
        'Canada/Newfoundland' => 'America/St_Johns',
        'America/Godthab'     => 'America/Nuuk',
        'Asia/Katmandu'       => 'Asia/Kathmandu',
        'Asia/Rangoon'        => 'Asia/Yangon',
        'Asia/Ulan_Bator'     => 'Asia/Ulaanbaatar',
        'Pacific/Samoa'       => 'Pacific/Pago_Pago',
        'Asia/Chongqing'      => 'Asia/Shanghai',
        'Australia/Canberra'  => 'Australia/Sydney',
        'Europe/Kiev'         => 'Europe/Kyiv',
        // Chrome still reports these by the old name.
        'Asia/Calcutta'        => 'Asia/Kolkata',
        'America/Buenos_Aires' => 'America/Argentina/Buenos_Aires',
        'America/Indianapolis' => 'America/Indiana/Indianapolis',
    );
}

/**
 * Whether this PHP knows a time zone name. Remembered per request: the
 * relative and absolute time helpers ask for every time they draw.
 *
 * @param string $name
 * @return bool
 */
function pg_timezone_known($name)
{
    static $known = array();

    $name = (string) $name;

    if (!isset($known[$name])) {
        try {
            new DateTimeZone($name);
            $known[$name] = ($name !== '');
        } catch (Throwable $exception) {
            // An Exception for an unknown name; a ValueError (PHP 8) for one
            // with a NUL byte.
            $known[$name] = false;
        }
    }

    return $known[$name];
}

/**
 * A stored time zone name (user.timezone, config.timezone) as this PHP knows
 * it: an old name is read as its current one; a current name falls back to
 * its old one where an older time zone database lacks it (America/Nuuk came
 * with tzdata 2020a, after the database PHP 7.1 embeds). '' for an empty
 * name or one this PHP does not know in either form, which means the site's
 * zone (or the server's) is used instead.
 *
 * @param string        $name
 * @param callable|null $known whether this PHP knows a name; pg_timezone_known()
 * @return string
 */
function pg_timezone_canonical($name, $known = null)
{
    $name = trim((string) $name);

    if ($name === '') {
        return '';
    }

    if ($known === null) {
        $known = 'pg_timezone_known';
    }

    $legacy = pg_timezone_legacy_names();
    $old = array_search($name, $legacy, true);

    if (isset($legacy[$name])) {
        $candidates = array($legacy[$name], $name);
    } elseif ($old !== false) {
        $candidates = array($name, $old);
    } else {
        $candidates = array($name);
    }

    foreach ($candidates as $candidate) {
        if (call_user_func($known, $candidate)) {
            return $candidate;
        }
    }

    return '';
}

/**
 * A person's time zone by its stored name (user.timezone): any name this PHP
 * knows, an old one read as its current one (pg_timezone_canonical()), else
 * the site's zone, else UTC. Not DateTimeZone::listIdentifiers(), which
 * leaves out names PHP accepts, such as Etc/Greenwich (the pick list's
 * Dublin) and the Etc/GMT offsets. Pure but for what PHP knows.
 *
 * @param string $name
 * @param string $site the site's zone, date_default_timezone_get()
 * @return string
 */
function pg_timezone_person($name, $site)
{
    $name = pg_timezone_canonical((string) $name);

    if ($name !== '') {
        return $name;
    }

    $site = pg_timezone_canonical((string) $site);

    return ($site !== '') ? $site : 'UTC';
}

/**
 * A stored time zone name as the pick lists (get_timezones()) offer it, so
 * that it stays selected: the name this PHP knows (pg_timezone_canonical()).
 * An old name is its current option, or itself where this PHP's database
 * lacks the current one: selecting the current name there would store a name
 * this PHP cannot use on the next save. A name this PHP does not know in
 * either form stays as it is (the site settings show it as a custom option).
 *
 * @param string        $name
 * @param callable|null $known whether this PHP knows a name; pg_timezone_known()
 * @return string
 */
function pg_timezone_list_value($name, $known = null)
{
    $zone = pg_timezone_canonical($name, $known);

    return ($zone !== '') ? $zone : trim((string) $name);
}

/**
 * The DateTimeZone for a stored name, never an exception: a name this PHP
 * does not know is the default zone of the request (the site's, set by
 * init.php), and UTC if even that cannot be built.
 *
 * @param string $name
 * @return DateTimeZone
 */
function pg_timezone_object($name)
{
    $zone = pg_timezone_canonical($name);

    if ($zone === '') {
        $zone = date_default_timezone_get();
    }

    try {
        return new DateTimeZone($zone);
    } catch (Throwable $exception) {
        return new DateTimeZone('UTC');
    }
}

/**
 * The '(UTC+03:00)' prefix of a zone's pick list label, from this PHP's time
 * zone database rather than a fixed text: offsets change (Moscow has been
 * +03:00 since 2014, Caracas -04:00 since 2016). The offset is the zone's
 * standard one, the smaller of its offsets on 1 January and 1 July, so
 * summer time on either hemisphere is left out. Minutes are kept (+05:30,
 * +05:45, -03:30). '' when this PHP cannot build the zone.
 *
 * @param string   $zone
 * @param int|null $year the year whose offsets are read; the current UTC year
 * @return string
 */
function pg_timezone_offset_label($zone, $year = null)
{
    if ($year === null) {
        $year = (int) gmdate('Y');
    }

    try {
        $object = new DateTimeZone((string) $zone);
        $january = $object->getOffset(new DateTime(sprintf('%04d-01-01 00:00:00', $year), new DateTimeZone('UTC')));
        $july = $object->getOffset(new DateTime(sprintf('%04d-07-01 00:00:00', $year), new DateTimeZone('UTC')));
    } catch (Throwable $exception) {
        // An Exception for an unknown name; a ValueError (PHP 8) for one
        // with a NUL byte.
        return '';
    }

    $offset = min($january, $july);
    $minutes = intdiv(abs($offset), 60);

    return sprintf('(UTC%s%02d:%02d)', ($offset < 0) ? '-' : '+', intdiv($minutes, 60), $minutes % 60);
}

/**
 * $now moved by $days whole calendar days in the default time zone, at the
 * same local time of day. Adding 86400 seconds per day is wrong across a
 * daylight saving change, where a day lasts 23 or 25 hours: near midnight
 * the result falls on the wrong date ("yesterday" two days back, a start
 * date one day short). A local time the target day skips (spring) moves
 * forward as mktime() does.
 *
 * @param int|string $days     negative for days back
 * @param int|null   $now      Unix timestamp; the current time when null
 * @return int
 */
function pg_calendar_days_later($days, $now = null)
{
    $now = ($now === null) ? time() : (int) $now;

    return mktime(
        (int) date('G', $now),
        (int) date('i', $now),
        (int) date('s', $now),
        (int) date('n', $now),
        (int) date('j', $now) + (int) $days,
        (int) date('Y', $now)
    );
}

/**
 * The short month names in the panel language, keyed by date()'s 'M' names
 * ('Jan' ... 'Dec'). English writes May the same long and short, so the key
 * 'May' is the long month ("Mayıs"); the short form is read from its own key
 * 'May (short month name)' when the language has it, else from 'May' as
 * before, so English and a pack without the key are unchanged.
 *
 * @return array
 */
function pg_short_month_names()
{
    static $kept = array();

    $language = lang(array('info' => true));

    if (isset($kept[$language])) {
        return $kept[$language];
    }

    $short_may = lang(array('string' => 'May (short month name)', 'if_known' => true));

    return $kept[$language] = array(
        'Jan' => lang('Jan'),
        'Feb' => lang('Feb'),
        'Mar' => lang('Mar'),
        'Apr' => lang('Apr'),
        'May' => ($short_may !== null) ? $short_may : lang('May'),
        'Jun' => lang('Jun'),
        'Jul' => lang('Jul'),
        'Aug' => lang('Aug'),
        'Sep' => lang('Sep'),
        'Oct' => lang('Oct'),
        'Nov' => lang('Nov'),
        'Dec' => lang('Dec'),
    );
}

/**
 * Whether a date in $language with the $date_format order writes the day as
 * an ordinal with a full stop and no comma before the year, as German does
 * ("Dienstag, 1. Dezember 2026"): the software language catalogue's
 * 'day_dot', in the day-before-month order only; the month-first order the
 * site chose is kept as it is.
 *
 * @param string|null $language    a software language code; the active one when null
 * @param string|null $date_format 'day_month' or 'month_day'; DATE_FORMAT when null
 * @return bool
 */
function pg_date_day_dot($language = null, $date_format = null)
{
    if ($language === null) {
        $language = lang(array('info' => true));
    }
    if ($date_format === null) {
        $date_format = defined('DATE_FORMAT') ? DATE_FORMAT : 'month_day';
    }
    if ($date_format === 'month_day' || !function_exists('pg_software_language_catalog')) {
        return false;
    }
    $catalog = pg_software_language_catalog();

    return !empty($catalog[(string) $language]['day_dot']);
}

/**
 * The word a date in $language with the $date_format order puts between the
 * day, the month's full name and the year, as Spanish does ("1 de diciembre
 * de 2026"): the software language catalogue's 'date_of', in the
 * day-before-month order only. A short month name takes no word
 * ("1 dic 2026").
 *
 * @param string|null $language    a software language code; the active one when null
 * @param string|null $date_format 'day_month' or 'month_day'; DATE_FORMAT when null
 * @return string the word, '' for a language that writes none
 */
function pg_date_of_word($language = null, $date_format = null)
{
    if ($language === null) {
        $language = lang(array('info' => true));
    }
    if ($date_format === null) {
        $date_format = defined('DATE_FORMAT') ? DATE_FORMAT : 'month_day';
    }
    if ($date_format === 'month_day' || !function_exists('pg_software_language_catalog')) {
        return '';
    }
    $catalog = pg_software_language_catalog();

    return isset($catalog[(string) $language]['date_of']) ? $catalog[(string) $language]['date_of'] : '';
}

/**
 * Whether a long date in $language with the $date_format order is written
 * without a comma, as French does ("mardi 1 décembre 2026"): the software
 * language catalogue's 'date_bare', in the day-before-month order only.
 *
 * @param string|null $language    a software language code; the active one when null
 * @param string|null $date_format 'day_month' or 'month_day'; DATE_FORMAT when null
 * @return bool
 */
function pg_date_bare($language = null, $date_format = null)
{
    if ($language === null) {
        $language = lang(array('info' => true));
    }
    if ($date_format === null) {
        $date_format = defined('DATE_FORMAT') ? DATE_FORMAT : 'month_day';
    }
    if ($date_format === 'month_day' || !function_exists('pg_software_language_catalog')) {
        return false;
    }
    $catalog = pg_software_language_catalog();

    return !empty($catalog[(string) $language]['date_bare']);
}

/**
 * A day and its month's full name, the day first whatever order the site's
 * dates have, as the language writes them: "21 December", German
 * "21. Dezember", Spanish "21 de diciembre".
 *
 * @param int         $timestamp
 * @param bool        $year      with the year ("21 de diciembre de 2026")
 * @param string|null $language  the language whose full stop and word are
 *                               written; the active one when null
 * @return string plain text
 */
function pg_date_day_month($timestamp, $year = false, $language = null)
{
    $of = pg_date_of_word($language, 'day_month');
    $of = ($of !== '') ? $of . ' ' : '';

    return date('j', $timestamp) . (pg_date_day_dot($language, 'day_month') ? '. ' : ' ') . $of
        . get_month_name_from_number(date('m', $timestamp))
        . ($year ? ' ' . $of . date('Y', $timestamp) : '');
}

/**
 * The date() pattern of a date in the site's order and the language's
 * punctuation. The names it writes are English; the callers put in the
 * panel language's names after.
 *
 *   'long'  'l, j F Y'   'l, F j, Y'  German 'l, j. F Y', Spanish 'l, j \d\e F \d\e Y',
 *                                     French 'l j F Y'
 *   'short' 'D j M Y'    'D M j Y'    German 'D., j. M Y'
 *   'plain' 'j M Y'      'M j Y'      German 'j. M Y'
 *
 * @param string      $size        'long', 'short' or 'plain'
 * @param string|null $date_format 'day_month' or 'month_day'; DATE_FORMAT when null
 * @param bool        $year        with the year
 * @param string|null $language    a software language code; the active one when null
 * @return string
 */
function pg_date_pattern($size, $date_format = null, $year = true, $language = null)
{
    if ($date_format === null) {
        $date_format = defined('DATE_FORMAT') ? DATE_FORMAT : 'month_day';
    }
    $dot = pg_date_day_dot($language, $date_format);
    $bare = pg_date_bare($language, $date_format);
    // The language's word, each letter escaped for date().
    $of = ($size === 'long') ? preg_replace('/./', '\\\\$0', pg_date_of_word($language, $date_format)) : '';
    $month = ($size === 'long') ? 'F' : 'M';
    if ($date_format === 'month_day') {
        $day_and_month = $month . ' j';
    } else {
        $day_and_month = ($dot ? 'j. ' : 'j ') . (($of !== '') ? $of . ' ' : '') . $month;
    }
    $year_format = '';
    if ($year && ($of !== '')) {
        $year_format = ' ' . $of . ' Y';
    } elseif ($year) {
        // The comma before the year belongs to the month-first order alone:
        // "December 25, 2026", but "25 December 2026".
        $year_format = (($size === 'long') && ($date_format === 'month_day')) ? ', Y' : ' Y';
    }
    if ($size === 'long') {
        return ($bare ? 'l ' : 'l, ') . $day_and_month . $year_format;
    }
    if ($size === 'short') {
        return ($dot ? 'D., ' : 'D ') . $day_and_month . $year_format;
    }

    return $day_and_month . $year_format;
}

/**
 * The order a written date has for the one who reads it: on a translated page
 * and in a customer's e-mail or paper the order of that language's own date
 * format, elsewhere the site's. A German sentence of a month-first shop says
 * "Montag, 28. Dezember 2026", not "Montag, Dezember 28, 2026".
 *
 * @param string      $site   DATE_FORMAT
 * @param string|null $locale the language's date format; pg_tr_locale()'s when
 *                            null, '' on the site's own language
 * @return string 'day_month' or 'month_day'
 */
function pg_date_reader_order($site, $locale = null)
{
    if ($locale === null) {
        $locale = function_exists('pg_tr_locale') ? pg_tr_locale('date') : '';
    }

    $order = (($locale !== '') && function_exists('_pg_sw_date_order')) ? _pg_sw_date_order($locale) : '';

    return ($order !== '') ? $order : (string) $site;
}

/**
 * Whether a timestamp names no moment: NULL, '' or 0, as the rows written
 * before a date column was filled hold it, false, or what strtotime() makes of
 * '0000-00-00' (before the year 1). Such a date printed 1 January 1970. Pure.
 *
 * @param mixed $timestamp
 * @return bool
 */
function pg_time_not_known($timestamp)
{
    return ((int) $timestamp === 0) || ((int) $timestamp < -62135596800);
}

// Create function that will allow us to get a time, like "5 days ago", from a timestamp.
// Properties:
// timestamp: The Unix timestamp for the time that you want to compare to now.
// format: "html" (default) or "plain_text"
// type: "date_and_time" (default) or "date".  This property is used in order to indicate
// if the timestamp that was passed was for a general date or for a specific date & time.
// This information is used in order to determine whether a date & time or just a date is
// outputted for the absolute time tooltip.
// timezone_type: "user" (default) or "site".  This property allows you output a time
// for the user's timezone (if user has one set) or the site's timezone.
// mid_sentence: true when the result is printed inside a sentence ("Last modified
// a moment ago by admin"), so "a moment ago" starts with a small letter.
function get_relative_time($properties)
{
    $timestamp = '';
    if (isset($properties['timestamp'])) {
        $timestamp = $properties['timestamp'];
    }
    $format = '';
    if (isset($properties['format'])) {
        $format = $properties['format'];
    }
    $type = '';
    if (isset($properties['type'])) {
        $type = $properties['type'];
    }

    if (pg_time_not_known($timestamp)) {
        return '—';
    }
    // If the type is "date_and_time" and if the timezone type is not "site",
    // and the visitor is logged in, and the user has a specific timezone set,
    // then get time in user's timezone.
    if (($type != 'date') && pg_time_uses_user_zone($properties)) {
        $timezone_type = 'user';
        // Otherwise get the time for the site's timezone.
    } else {
        $timezone_type = 'site';
    }
    $current_timestamp = time();
    // if the timestamp is in the past or right now, then prepare values for the past
    if ($current_timestamp >= $timestamp) {
        $difference_in_seconds = $current_timestamp - $timestamp;
        $past_or_future_message = lang('ago');
        // else the timestamp is in the future, so prepare values for the future
    } else {
        $difference_in_seconds = $timestamp - $current_timestamp;
        $past_or_future_message = lang('from now');
    }
    // if the difference is less than 1 minute, then return "a moment ago/from now"
    if ($difference_in_seconds < 60) {
        $relative_time = empty($properties['mid_sentence'])
            ? lang(array('string' => 'A moment {var:1}', 'vars' => array($past_or_future_message)))
            : lang(array('string' => 'a moment {var:1}', 'vars' => array($past_or_future_message)));
        // else if the difference is less than 1 hour, then return minutes
    } else if ($difference_in_seconds < 3600) {
        $difference_in_minutes = round($difference_in_seconds / 60);
        $plural_suffix = '';
        // if the difference is more than 1 minute, then prepare plural suffix
        if ($difference_in_minutes > 1) {
            $plural_suffix = 's';
        }
        $relative_time = lang(array('string' => '{var:1} minute{suffix:1} {var:2}', 'vars' => array($difference_in_minutes, $past_or_future_message), 'suffix' => array($plural_suffix)));
        // else if the difference is less than 1 day, then return hours
    } else if ($difference_in_seconds < 86400) {
        $difference_in_hours = round($difference_in_seconds / 60 / 60);
        $plural_suffix = '';
        // if the difference is more than 1 hour, then prepare plural suffix
        if ($difference_in_hours > 1) {
            $plural_suffix = 's';
        }
        $relative_time = lang(array('string' => '{var:1} hour{suffix:1} {var:2}', 'vars' => array($difference_in_hours, $past_or_future_message), 'suffix' => array($plural_suffix)));
        // else if the difference is less than 1 month, then return days.
    } else if ($difference_in_seconds < 2592000) {
        // Please note that we calculate the difference in calendar days below,
        // based on the current date for the appropriate time zone.
        // We no longer calculate the difference in days by considering a day to be 24 hours.
        // For example, if the logged time is Mon @ 11:59 PM and the current time is Wed @ 12:00 AM,
        // that is considered 2 days, even though it technically about 1 day of time.
        // If we should use site's timezone, then do that.
        if ($timezone_type == 'site') {
            $current_date = date('Y-m-d', $current_timestamp);
            $date = date('Y-m-d', $timestamp);
            $current_date_timestamp = strtotime($current_date);
            $date_timestamp = strtotime($date);
            // Otherwise we should use user's timezone, so do that.
        } else {
            $current_date = new DateTime('@' . $current_timestamp);
            $current_date->setTimezone(pg_timezone_object(USER_TIMEZONE));
            $date = new DateTime('@' . $timestamp);
            $date->setTimezone(pg_timezone_object(USER_TIMEZONE));
            $current_date_timestamp = strtotime($current_date->format('Y-m-d'));
            $date_timestamp = strtotime($date->format('Y-m-d'));
        }
        $difference_in_days = round(abs($current_date_timestamp - $date_timestamp) / 86400);
        $plural_suffix = '';
        // if the difference is more than 1 day, then prepare plural suffix
        if ($difference_in_days > 1) {
            $plural_suffix = 's';
        }
        $relative_time = lang(array('string' => '{var:1} day{suffix:1} {var:2}', 'vars' => array($difference_in_days, $past_or_future_message), 'suffix' => array($plural_suffix)));
        // else the difference is at least 1 month, so return the actual date.
    } else {
        // The date in the reader's order and their language's punctuation.
        $date_pattern = pg_date_pattern('plain', pg_date_reader_order(DATE_FORMAT));
        // If we should output date for site's timezone, then do that.
        if ($timezone_type == 'site') {
            $relative_time = date($date_pattern, $timestamp);
            // Otherwise we should output date for user's timezone, so do that.
        } else {
            $date = new DateTime('@' . $timestamp);
            $date->setTimezone(pg_timezone_object(USER_TIMEZONE));
            $relative_time = $date->format($date_pattern);
        }
    }

    $month_names = pg_short_month_names();
    // strtr(), not str_replace().
    //
    // str_replace() with two arrays walks the pairs one after another over the
    // result of the last one, so a short name eats a long one and a finished
    // translation gets translated again. Both happened here: 'Mo' ran before
    // 'Mon', turning "Mon" into "Pt" plus a stray "n" -> "Ptn"; 'Sa' then found
    // the "Sa" inside "Salı" and made it "Ctlı"; and 'May' matched the "May" it
    // had just written into "Mayıs", giving "Mayısıs".
    //
    // strtr() with one map takes the longest key that fits at each position and
    // never looks at what it has written, which is exactly the rule a name
    // table needs.
    $relative_time = strtr($relative_time, $month_names);
    // If the format is plain text, then just return the relative time without a time tag around it.
    if ($format == 'plain_text') {
        return $relative_time;
        // Otherwise the format is html, so add time tag with tooltip for absolute time around relative time.
    } else {
        // The tooltip is the absolute time for the same moment, drawn by
        // get_absolute_time() so its day and month names follow the panel
        // language and its zone follows the same pg_time_uses_user_zone() rule.
        $title = get_absolute_time(array_merge($properties, array('timestamp' => $timestamp, 'format' => 'plain_text', 'type' => (($type == 'date') ? 'date' : 'date_and_time'), 'size' => 'short', 'year' => true)));
        // If the type is just date, then the datetime attribute holds just the date.
        if ($type == 'date') {
            $datetime = date('Y-m-d', $timestamp);
            // Otherwise the type is date & time, so the datetime attribute holds both.
        } else {
            $datetime = gmdate('Y-m-d\TH:i:s\Z', $timestamp);
        }
        return '<time datetime="' . $datetime . '" title="' . h($title) . '">' . $relative_time . '</time>';
    }
}
// The English month and day names of a date and what the panel's language
// writes for each, for strtr(). Kept for the request, by language: a list
// writes the time of every row, and asking for 45 words each time was most of
// what it took.
function pg_date_names($long)
{
    static $kept = array();

    $key = lang(array('info' => true)) . ($long ? '|long' : '|short');

    if (isset($kept[$key])) {
        return $kept[$key];
    }

    $names = array(
        'January' => lang('January'),
        'February' => lang('February'),
        'March' => lang('March'),
        'April' => lang('April'),
        'May' => lang('May'),
        'June' => lang('June'),
        'July' => lang('July'),
        'August' => lang('August'),
        'September' => lang('September'),
        'October' => lang('October'),
        'November' => lang('November'),
        'December' => lang('December'),
        'Sunday' => lang('Sunday'),
        'Monday' => lang('Monday'),
        'Tuesday' => lang('Tuesday'),
        'Wednesday' => lang('Wednesday'),
        'Thursday' => lang('Thursday'),
        'Friday' => lang('Friday'),
        'Saturday' => lang('Saturday'),
        'Jan' => lang('Jan'),
        'Feb' => lang('Feb'),
        'Mar' => lang('Mar'),
        'Apr' => lang('Apr'),
        'Jun' => lang('Jun'),
        'Jul' => lang('Jul'),
        'Aug' => lang('Aug'),
        'Sep' => lang('Sep'),
        'Oct' => lang('Oct'),
        'Nov' => lang('Nov'),
        'Dec' => lang('Dec'),
        'Sat' => lang('Sat'),
        'Su' => lang('Su'),
        'Mo' => lang('Mo'),
        'Tu' => lang('Tu'),
        'We' => lang('We'),
        'Th' => lang('Th'),
        'Fr' => lang('Fr'),
        'Sa' => lang('Sa'),
        'Sun' => lang('Sun'),
        'Mon' => lang('Mon'),
        'Tue' => lang('Tue'),
        'Wed' => lang('Wed'),
        'Thu' => lang('Thu'),
        'Fri' => lang('Fri'),
    );

    // 'May' is in both halves of the table; a short date ('M') takes the
    // short name, a long one ('F') the long name.
    if (!$long) {
        $names = array_merge($names, pg_short_month_names());
    }

    return $kept[$key] = $names;
}

// Create function that will allow us to get an absolute time (e.g. Mon Feb 3 2020 12:00 PM CST).
// Properties:
// timestamp: The Unix timestamp for the absolute time.
// format: "html" (default) or "plain_text".
// type: "date_and_time" (default) or "time" or "date".  This property is used in order to indicate
// if the timestamp that was passed was for a general date or for a specific date & time.
// This information is used in order to determine whether a date & time or time or just a date is outputted.
// size: "short" (default) or "long".
// timezone_type: "user" (default) or "site".  This property allows you output a time
// for the user's timezone (if user has one set) or the site's timezone.
// year: true (default) or false. Include year or not.  There are some types of dates, like
// estimated shipping delivery date, where the year is obvious and unnecessary.
function get_absolute_time($properties)
{
    $timestamp = '';
    if (isset($properties['timestamp'])) {
        $timestamp = $properties['timestamp'];
    }
    $format = '';
    if (isset($properties['format'])) {
        $format = $properties['format'];
    }
    $type = '';
    if (isset($properties['type'])) {
        $type = $properties['type'];
    }
    $size = '';
    if (isset($properties['size'])) {
        $size = $properties['size'];
    }
    if (isset($properties['year'])) {
        $year = $properties['year'];
    } else {
        $year = true;
    }
    if (pg_time_not_known($timestamp)) {
        return '—';
    }
    // The time of a long date and time, joined to the date at the end.
    $long_time = null;
    // If the time format is twelve hour system, then use that format.
    if (TIME_FORMAT == 'twelve_hours') {
        $hour_system_format = 'g:i A';
        // Otherwise the time format is twenty hour system, so use that format.
    } else {
        $hour_system_format = 'H:i';
    }
    // If the type is just date, then just get a date.
    if ($type == 'date') {
        if ($size == 'long') {
            // The date in the reader's order and their language's punctuation.
            $date_pattern = pg_date_pattern('long', pg_date_reader_order(DATE_FORMAT), $year);
            $absolute_time = date($date_pattern, $timestamp);
        } else {
            // The date in the reader's order and their language's punctuation.
            $date_pattern = pg_date_pattern('short', pg_date_reader_order(DATE_FORMAT), $year);
            $absolute_time = date($date_pattern, $timestamp);
        }
        // else If the type is just time, then just get a time.
    } elseif ($type == 'time') {
        // If the timezone type is not "site", and the visitor is logged in,
        // and the user has a specific timezone set,
        // then get time in user's timezone.
        if (pg_time_uses_user_zone($properties)) {
            $timezone_type = 'user';
            // Otherwise get the time for the site's timezone.
        } else {
            $timezone_type = 'site';
        }
        // If we should output time for site's timezone, then do that.
        if ($timezone_type == 'site') {
            $absolute_time = date($hour_system_format, $timestamp);
            // Otherwise we should output time for user's timezone, so do that.
        } else {
            $date = new DateTime('@' . $timestamp);
            $date->setTimezone(pg_timezone_object(USER_TIMEZONE));
            $absolute_time = $date->format($hour_system_format);
        }
        // Otherwise the type is date & time, so get both of those.
    } else {
        // If the timezone type is not "site", and the visitor is logged in,
        // and the user has a specific timezone set,
        // then get time in user's timezone.
        if (pg_time_uses_user_zone($properties)) {
            $timezone_type = 'user';
            // Otherwise get the time for the site's timezone.
        } else {
            $timezone_type = 'site';
        }
        if ($size == 'long') {
            // The date in the reader's order and their language's punctuation.
            $date_pattern = pg_date_pattern('long', pg_date_reader_order(DATE_FORMAT), $year);
            // The date and the time are joined below, after the names are
            // translated, with the language's word for "at".
            // If we should output time for site's timezone, then do that.
            if ($timezone_type == 'site') {
                $absolute_time = date($date_pattern, $timestamp);
                $long_time = date($hour_system_format . ' T', $timestamp);
                // Otherwise we should output time for user's timezone, so do that.
            } else {

                $date = new DateTime('@' . $timestamp);
                $date->setTimezone(pg_timezone_object(USER_TIMEZONE));

                $absolute_time = $date->format($date_pattern);
                $long_time = $date->format($hour_system_format . ' T');
            }
        } else {
            // The date in the reader's order and their language's punctuation.
            $date_pattern = pg_date_pattern('short', pg_date_reader_order(DATE_FORMAT), $year);
            // If we should output time for site's timezone, then do that.
            if ($timezone_type == 'site') {
                $absolute_time = date($date_pattern . ' ' . $hour_system_format . ' T', $timestamp);
                // Otherwise we should output time for user's timezone, so do that.
            } else {
                $date = new DateTime('@' . $timestamp);
                $date->setTimezone(pg_timezone_object(USER_TIMEZONE));
                $absolute_time = $date->format($date_pattern . ' ' . $hour_system_format . ' T');
            }
        }
    }

    // strtr(), not str_replace().
    //
    // str_replace() with two arrays walks the pairs one after another over the
    // result of the last one, so a short name eats a long one and a finished
    // translation gets translated again. Both happened here: 'Mo' ran before
    // 'Mon', turning "Mon" into "Pt" plus a stray "n" -> "Ptn"; 'Sa' then found
    // the "Sa" inside "Salı" and made it "Ctlı"; and 'May' matched the "May" it
    // had just written into "Mayıs", giving "Mayısıs".
    //
    // strtr() with one map takes the longest key that fits at each position and
    // never looks at what it has written, which is exactly the rule a name
    // table needs.
    $names = pg_date_names($size == 'long');
    $absolute_time = strtr($absolute_time, $names);

    // The long date and time: the translated date, then the time, joined in
    // the language's words ("Saturday, 31 October 2026 at 16:12 +03"). The
    // time is kept out of the name table, so a zone abbreviation is never
    // read as a day name.
    if ($long_time !== null) {
        $absolute_time = lang(array('string' => '{var:1} at {var:2}', 'vars' => array($absolute_time, $long_time)));
    }

    // If the format is plain text, then just return the absolute time without a time tag around it.
    if ($format == 'plain_text') {
        return $absolute_time;
        // Otherwise the format is html, so add time tag around absolute time.
    } else {
        // If the type is just date, then prepare datetime attribute with just the date.
        if ($type == 'date') {
            $datetime = date('Y-m-d', $timestamp);
            // A time or a date and time is one moment: the attribute names it
            // in UTC with its date. A bare time with a Z suffix is not a valid
            // datetime value, and the site's clock marked Z was off by the
            // site's offset.
        } else {
            $datetime = gmdate('Y-m-d\TH:i:s\Z', $timestamp);
        }
        return '<time datetime="' . $datetime . '">' . $absolute_time . '</time>';
    }
}
// Determine whether the current request reached the visitor over TLS.
//
// Direct TLS termination on the origin is detected via $_SERVER['HTTPS'] / SERVER_PORT.
//
// When the site sits behind a reverse proxy or CDN that terminates TLS itself
// (Cloudflare "Flexible" SSL, nginx/HAProxy offloading, load balancers, a
// tunnel), the origin leg is plain HTTP on port 80 and neither of those
// variables is set, even though the visitor's connection is encrypted. In that
// topology the only evidence is a forwarded header (pg_forwarded_https()).
// Those headers are trivially spoofable by any client that can reach the
// origin directly, so they are honoured only from a peer whose word counts
// (pg_https_peer_trusted()): one listed in Settings > Firewall > Trusted
// Proxies, a Cloudflare edge address, or any peer when the administrator opts
// in with TRUST_PROXY_SSL_HEADERS in the config file. The list counts whether
// or not the firewall is on; every web entry point loads waf.php before this
// is asked, and a script without it trusts only Cloudflare and the constant.
//
// get_file.php keeps a copy of this function (it never loads functions.php):
// keep the two the same, or downloads and pages disagree about the scheme.
function check_if_request_is_secure()
{
    // Direct TLS on the origin. Always trusted - set by the web server, not the client.
    if (
        (!empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off')
        || (isset($_SERVER['SERVER_PORT']) && $_SERVER['SERVER_PORT'] == '443')
    ) {
        return true;
    }

    if (!pg_forwarded_https($_SERVER)) {
        return false;
    }

    $remote = isset($_SERVER['REMOTE_ADDR']) ? (string) $_SERVER['REMOTE_ADDR'] : '';

    $trusted = function_exists('waf_setting') ? (string) waf_setting('waf_trusted_proxies', '') : '';

    return pg_https_peer_trusted($remote, $trusted);
}

// What the forwarded-protocol headers of this request claim, whoever sent
// them: the diagnostics of the Secure Mode guard tell "a proxy says https but
// is not trusted" from "nothing says https" with it. The parsing rules are
// pg_forwarded_https()'s (includes/fn/request_scheme.php).
function check_proxy_ssl_headers()
{
    return pg_forwarded_https($_SERVER);
}



// Create function that can be used to build a URL.  You can pass in properties for each part of the URL
// and/or pass in a URL that you want this function to pull default parts from.
// Properties:
// url: an optional URL string that you want to use as a default.  If specific properties are not passed
// then the parts of this URL will be used.  You can pass all types of URL's for this property.
// (e.g. http://www.example.com, /example, example.html).
// scheme: http:// or https://
// hostname: example.com
// path: /example
// parameters: an array of name/value pairs.  If you include a url property that contains query string parameters
// then these parameters will be added to the passed url parameters.  If the same parameter appears in both then
// the parameter for this property will be used.  Don't urlencode the names or values (that is done for you).
// fragment: a string for the bookmark that will appear as "#example" (don't include "#").
function build_url($properties)
{
    // Safely extract values from $properties array
    $url = isset($properties['url']) ? $properties['url'] : '';
    $scheme = isset($properties['scheme']) ? $properties['scheme'] : '';
    $hostname = isset($properties['hostname']) ? $properties['hostname'] : '';
    $path = isset($properties['path']) ? $properties['path'] : '';
    $parameters = isset($properties['parameters']) ? $properties['parameters'] : array();
    $fragment = isset($properties['fragment']) ? $properties['fragment'] : '';

    // Get url parts in order to prepare URL
    $url_parts = parse_url($url);
    $url_scheme = '';

    // Use provided scheme or fallback to parsed scheme
    if ($scheme != '') {
        $url_scheme = $scheme;
    } else if (isset($url_parts['scheme'])) {
        $url_scheme = $url_parts['scheme'] . '://';
    }

    $url_hostname = '';
    if ($hostname != '') {
        $url_hostname = $hostname;
    } else if (isset($url_parts['host'])) {
        // The port and user information belong to the given host: without
        // them an address on port 8443 was sent to the default port. A
        // hostname property replaces all three (HOSTNAME carries its port).
        $url_hostname = $url_parts['host'];

        if (isset($url_parts['port'])) {
            $url_hostname .= ':' . $url_parts['port'];
        }

        if (isset($url_parts['user'])) {
            $url_hostname = $url_parts['user'] . (isset($url_parts['pass']) ? ':' . $url_parts['pass'] : '') . '@' . $url_hostname;
        }
    }

    $url_path = '';
    if ($path != '') {
        $url_path = $path;
    } else if (isset($url_parts['path'])) {
        $url_path = $url_parts['path'];
    }

    $url_query_string = '';
    if (isset($url_parts['query'])) {
        parse_str($url_parts['query'], $query_string_parameters);
        foreach ($query_string_parameters as $name => $value) {
            if (!is_array($parameters) || !array_key_exists($name, $parameters)) {
                // A parameter that arrived as an array (?name[]=x) is carried over in the
                // same bracket form: urlencode() refused the array with an error page.
                if (is_array($value)) {
                    $pair = http_build_query(array($name => $value));

                    if ($pair != '') {
                        $url_query_string .= ($url_query_string == '' ? '?' : '&') . $pair;
                    }

                } else {
                    $url_query_string .= ($url_query_string == '' ? '?' : '&') . urlencode($name) . '=' . urlencode($value);
                }
            }
        }
    }

    if (is_array($parameters)) {
        foreach ($parameters as $name => $value) {
            $url_query_string .= ($url_query_string == '' ? '?' : '&') . urlencode($name) . '=' . urlencode($value);
        }
    }

    $url_fragment = '';
    if ($fragment != '') {
        $url_fragment = '#' . urlencode($fragment);
    } else if (isset($url_parts['fragment'])) {
        $url_fragment = '#' . $url_parts['fragment'];
    }

    if ($url_path == '' && ($url_query_string != '' || $url_fragment != '')) {
        $url_path = '/';
    }

    // Behind a host the path must start with a slash: "@evil.example/x" or
    // ".evil.example/x" glued to the host changes where the address goes.
    if (($url_hostname != '') && ($url_path != '') && ($url_path[0] !== '/')) {
        $url_path = '/' . $url_path;
    }

    return $url_scheme . $url_hostname . $url_path . $url_query_string . $url_fragment;
}

// Create function to take a PHP array and create JSON content.
// json_encode() is part of core PHP and is always available on the supported versions
// (PHP 7.0+), so there is no library fallback any more.
function encode_json($value)
{
    // Force UTF-8 characters to remain unescaped
    return json_encode($value, JSON_UNESCAPED_UNICODE);
}


// Create function to take JSON content and convert it to a PHP array.
// json_decode() is part of core PHP and is always available on the supported versions
// (PHP 7.0+), so there is no library fallback any more.
function decode_json($content)
{
    return json_decode($content, true);
}

// Finds the keys written more than once in one object of a JSON text.
// json_decode() keeps the last copy without a word, so a second copy of a
// tr.json key with another value hides a translation from every check that
// reads the decoded file (tools/check_lang.php reports what this returns).
//
// Each duplicate comes back once, in the order its first copy appears:
// array('key' => decoded key, 'lines' => line of every copy,
// 'values_differ' => whether any copy's value differs from the first once
// decoded). Keys of different objects never clash; "\u00e7" and "ç" are one
// key, as json_decode() reads them. The text is expected to be valid JSON
// (check json_decode() first); a string or bracket that does not close returns
// null, so a scan that stopped early is never taken for a clean file.
function pg_json_duplicate_keys($json)
{
    $json = (string) $json;
    $length = strlen($json);
    $position = 0;
    $line = 1;
    $sequence = 0;

    // One frame per open object or array. An object frame keeps every copy of
    // each key read in it as array(sequence, line, value start, value end),
    // the key whose value comes next, and whether the next string is a key.
    $frames = array();
    $found = array();
    $complete = true;

    while ($position < $length) {

        $blank = strspn($json, " \t\r\n", $position);

        // Valid JSON has its line breaks only between tokens. substr_count()
        // refuses a zero length before PHP 8.0, hence the guard.
        if ($blank > 0) {
            $line += substr_count($json, "\n", $position, $blank);
            $position += $blank;
            continue;
        }

        $start = $position;
        $character = $json[$position];
        $top = count($frames) - 1;

        if ($character === '"') {

            // The string ends at the first quote that is not escaped. A plain
            // loop rather than a regular expression: PCRE gives up on a string
            // holding a million escapes and would end the scan early.
            $end = $position + 1;

            while (true) {
                $end += strcspn($json, '"\\', $end);

                if (($end >= $length) || ($json[$end] === '"')) {
                    break;
                }

                // A backslash and the character it escapes.
                $end += 2;
            }

            if ($end >= $length) {
                $complete = false;
                break;
            }

            $position = $end + 1;
            $string = substr($json, $start, $position - $start);

            if (($top >= 0) && $frames[$top]['object'] && $frames[$top]['expect_key']) {

                $key = (strpos($string, '\\') === false) ? (string) substr($string, 1, -1) : json_decode($string);

                if (!is_string($key)) {
                    $complete = false;
                    break;
                }

                $frames[$top]['keys'][$key][] = array($sequence++, $line, null, null);
                $frames[$top]['pending'] = $key;
                $frames[$top]['expect_key'] = false;

                continue;
            }

        } elseif (($character === '{') || ($character === '[')) {

            $frames[] = array(
                'object' => ($character === '{'),
                'start' => $position,
                'keys' => array(),
                'pending' => null,
                'expect_key' => true,
            );

            $position++;

            continue;

        } elseif (($character === '}') || ($character === ']')) {

            if (($top < 0) || ($frames[$top]['object'] !== ($character === '}'))) {
                $complete = false;
                break;
            }

            $frame = array_pop($frames);
            $start = $frame['start'];
            $position++;

            foreach ($frame['keys'] as $key => $copies) {

                if (count($copies) < 2) {
                    continue;
                }

                $lines = array();
                $values = array();

                foreach ($copies as $copy) {
                    $lines[] = $copy[1];
                    $values[] = ($copy[2] === null) ? null : json_decode(substr($json, $copy[2], $copy[3] - $copy[2]), true);
                }

                $values_differ = false;

                foreach ($values as $value) {
                    if ($value !== $values[0]) {
                        $values_differ = true;
                        break;
                    }
                }

                $found[$copies[0][0]] = array('key' => (string) $key, 'lines' => $lines, 'values_differ' => $values_differ);
            }

        } elseif ($character === ',') {

            if (($top >= 0) && $frames[$top]['object']) {
                $frames[$top]['expect_key'] = true;
            }

            $position++;

            continue;

        } elseif ($character === ':') {

            $position++;

            continue;

        } else {

            // A number, true, false or null.
            $position += max(1, strcspn($json, " \t\r\n{}[]:,\"", $position));

        }

        // A value ended between $start and $position: it belongs to the key
        // waiting in the enclosing object, if there is one.
        $top = count($frames) - 1;

        if (($top >= 0) && $frames[$top]['object'] && ($frames[$top]['pending'] !== null)) {
            $key = $frames[$top]['pending'];
            $last = count($frames[$top]['keys'][$key]) - 1;
            $frames[$top]['keys'][$key][$last][2] = $start;
            $frames[$top]['keys'][$key][$last][3] = $position;
            $frames[$top]['pending'] = null;
        }
    }

    if (!$complete || (count($frames) > 0)) {
        return null;
    }

    ksort($found);

    return array_values($found);
}

// A value as the JSON text of an answer (the external API's api_json_encode(),
// the MCP server's pg_mcp_json_encode()), or null when it cannot be JSON at
// all (INF, NAN, nesting past 512), for the caller to answer an error: a bare
// json_encode() returns false there, which casts to an empty body.
//
// Unicode and slashes are written as they are. A byte that is not UTF-8, in a
// key or a value, becomes U+FFFD and the rest of the value stays: PHP 7.2+
// does it with JSON_INVALID_UTF8_SUBSTITUTE. PHP 7.1 lacks that flag, so on a
// UTF-8 failure its strings are replaced first (pg_json_utf8_substitute()) and
// encoded again. JSON_PARTIAL_OUTPUT_ON_ERROR is not used for that: on 7.1 it
// writes a broken key as a bare null, which is not JSON, and it hides every
// other error of the same value (INF and NAN written as 0, any depth).
function pg_json_encode_answer($value)
{
    $flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;

    if (defined('JSON_INVALID_UTF8_SUBSTITUTE')) {

        $json = json_encode($value, $flags | JSON_INVALID_UTF8_SUBSTITUTE); // phpcs:ignore PHPCompatibility.Constants.NewConstants.json_invalid_utf8_substituteFound -- guarded by defined() above

    } else {

        $json = json_encode($value, $flags);

        if (($json === false) && (json_last_error() === JSON_ERROR_UTF8)) {
            $json = json_encode(pg_json_utf8_substitute($value), $flags);
        }
    }

    return is_string($json) ? $json : null;
}

// The JSON text of a panel answer (api.php's respond()): what encode_json()
// writes when it can. Where json_encode() returns false, echo would send an
// empty 200 body a screen cannot read, so it shows nothing at all. A byte
// that is not UTF-8 (a file's text in Windows-1254, a damaged row) becomes
// U+FFFD through pg_json_encode_answer(), as in the external API, and an
// answer JSON cannot hold at all (INF, NAN, too deep) becomes an error the
// screen shows.
function pg_panel_answer_json($response)
{
    $json = encode_json($response);

    if (is_string($json)) {
        return $json;
    }

    $json = pg_json_encode_answer($response);

    if ($json !== null) {
        return $json;
    }

    return (string) encode_json(array(
        'status' => 'error',
        'message' => lang('The request failed. Please try again.')));
}

// The value with U+FFFD in place of every byte that is not UTF-8, in array
// keys and object property names as well as strings, as
// JSON_INVALID_UTF8_SUBSTITUTE writes them (ENT_SUBSTITUTE replaces the same
// sequences); valid strings and other scalars are returned untouched. Two
// keys that differ only in their broken bytes become one key holding the
// last value (PHP 7.2+ writes the key twice). An object comes back as a
// stdClass of what json_encode() writes for it (its jsonSerialize() answer,
// or its public properties), so it is still written as an object. The walk
// goes no deeper than 512 levels, json_encode()'s own limit: what lies deeper
// fails to encode whatever its bytes, and a structure that contains itself
// ends there too.
function pg_json_utf8_substitute($value, $depth = 0)
{
    if (is_string($value)) {

        if (preg_match('//u', $value)) {
            return $value;
        }

        return htmlspecialchars_decode(htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), ENT_QUOTES);
    }

    if ($depth > 512) {
        return $value;
    }

    if (is_object($value)) {

        if ($value instanceof JsonSerializable) {

            $serialized = $value->jsonSerialize();

            // json_encode() writes the properties of an object whose
            // jsonSerialize() returns the object itself.
            if ($serialized !== $value) {
                return pg_json_utf8_substitute($serialized, $depth + 1);
            }
        }

        return (object) pg_json_utf8_substitute(get_object_vars($value), $depth);
    }

    if (!is_array($value)) {
        return $value;
    }

    $substituted = array();

    foreach ($value as $key => $item) {
        $substituted[is_string($key) ? pg_json_utf8_substitute($key) : $key] = pg_json_utf8_substitute($item, $depth + 1);
    }

    return $substituted;
}

// Create function that is used to encode the path part of a URL (e.g. /example/example)
// This is used in order to prepare valid URLs for page names or file names
// that might contain special characters.  We do not encode forward slashes
// because Apache will return a 404 error.
function encode_url_path($path)
{
    // A missing page or file name encodes to '' without the PHP 8.1
    // deprecation that rawurlencode(null) logs.
    if ($path === null) {
        return '';
    }

    return str_replace('%2F', '/', rawurlencode($path));
}
// Create a function that will strip out the beginning <?php tag before PHP code
// is executed via eval.  This is used for hook code and dynamic regions
// so that an error won't occur if someone accidentally leaves the starting PHP tag in their code.
// It is helpful to leave the starting PHP tag in case someone is developing the code in a local
// text editor and copying back and forth into the system.  It appears that PHP
// does not require that the ending/closing PHP tag be removed, so we don't bother to remove it.
function prepare_for_eval($content)
{
    if (mb_strtolower(mb_substr($content, 0, 5)) == '<?php') {
        return mb_substr($content, 5);
    } else {
        return $content;
    }
}
function get_date_format_help()
{
    if (DATE_FORMAT == 'month_day') {
        return 'm/d/yyyy';
    } else {
        return 'd/m/yyyy';
    }
}
// This function is used in order to get the correct order of the month
// and day, based on the date format, which can be used in a date() call.
function get_date_format_code()
{
    // If the date format is month and then day, then return code for that.
    if (DATE_FORMAT == 'month_day') {
        return 'n/j';
        // Otherwise the date format is day and then month, so return code for that.
    } else {
        return 'j/n';
    }
}
// The date() code of a time of day on the site's clock (Site Settings >
// General > Date and Time): 'H:i' (23:30) with the 24-hour clock, 'g:i A'
// (11:30 PM) otherwise. The setting is read from TIME_FORMAT unless a value
// is passed.
function pg_time_format_code($time_format = null)
{
    if ($time_format === null) {
        $time_format = defined('TIME_FORMAT') ? TIME_FORMAT : 'twelve_hours';
    }

    return ($time_format === 'twenty_four_hours') ? 'H:i' : 'g:i A';
}

/**
 * A stored time in digits, short enough for a row or a line of small print,
 * in the site's date order and clock (Site Settings > General > Date and
 * Time) and the site's time zone: '24.12.2026 16:00' with the day first and
 * the 24-hour clock, '12/24/2026 4:00 PM' with the month first and the
 * 12-hour clock. Plain text; get_absolute_time() writes the long form with
 * the names of the day and the month.
 *
 * @param int         $timestamp
 * @param string      $parts       'date_and_time', 'date_and_seconds', 'date',
 *                                 'day' (no year), 'day_and_time' or 'time'
 * @param string|null $date_format 'day_month' or 'month_day'; DATE_FORMAT when null
 * @param string|null $time_format 'twenty_four_hours' or 'twelve_hours'; TIME_FORMAT when null
 * @return string
 */
function pg_short_time_text($timestamp, $parts = 'date_and_time', $date_format = null, $time_format = null)
{
    return date(pg_short_time_pattern($parts, $date_format, $time_format), (int) $timestamp);
}
/**
 * The date() pattern pg_short_time_text() writes with: 'd.m.Y H:i' with the
 * day first and the 24-hour clock, 'm/d/Y g:i A' with the month first and
 * the 12-hour clock.
 *
 * @param string      $parts       as pg_short_time_text()
 * @param string|null $date_format 'day_month' or 'month_day'; DATE_FORMAT when null
 * @param string|null $time_format 'twenty_four_hours' or 'twelve_hours'; TIME_FORMAT when null
 * @return string
 */
function pg_short_time_pattern($parts = 'date_and_time', $date_format = null, $time_format = null)
{
    if ($date_format === null) {
        $date_format = defined('DATE_FORMAT') ? DATE_FORMAT : 'month_day';
    }

    $day = ($date_format === 'month_day') ? 'm/d' : 'd.m';
    $date = ($date_format === 'month_day') ? 'm/d/Y' : 'd.m.Y';
    $clock = pg_time_format_code($time_format);

    $patterns = array(
        'date_and_time'    => $date . ' ' . $clock,
        'date_and_seconds' => $date . ' ' . (($clock === 'H:i') ? 'H:i:s' : 'g:i:s A'),
        'date'             => $date,
        'day'              => $day,
        'day_and_time'     => $day . ' ' . $clock,
        'time'             => $clock,
    );

    return $patterns[$parts] ?? $patterns['date_and_time'];
}
/**
 * What a script needs to write a date as the server's texts beside it do
 * (window.pgSiteDates, read by assets/js/workspace_dates.js): the site's date
 * order and clock in the shapes of get_date_picker_format(), and the zone of
 * get_absolute_time(), the person's own when they have one, else the site's.
 *
 * @return array 'dateFormat', 'timeFormat', 'zone'
 */
function pg_site_dates()
{
    $zone = (pg_time_uses_user_zone(array())) ? pg_timezone_canonical(USER_TIMEZONE) : '';

    return array(
        'dateFormat' => (defined('DATE_FORMAT') && (DATE_FORMAT !== 'month_day')) ? 'd/m/yy' : 'm/d/yy',
        'timeFormat' => pg_picker_time_format(),
        'zone'       => ($zone !== '') ? $zone : date_default_timezone_get(),
    );
}
/**
 * pg_site_dates() as a statement of an inline script. The panel's head
 * prints it on every screen; a page without that head prints it beside the
 * script that writes dates.
 *
 * @return string JavaScript
 */
function pg_site_dates_js()
{
    return 'window.pgSiteDates = ' . json_encode(pg_site_dates(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';';
}
/**
 * The date order and clock the installer writes: the site's own two settings
 * where it has them, else those a new site in this language starts with. Pure.
 *
 * @param array|null $config   date_format, time_format of the config row; null for no site
 * @param string     $language the installer's language
 * @return array date format, time format
 */
function pg_install_time_formats($config, $language)
{
    $catalog = pg_software_language_catalog();
    $own = $catalog[$language] ?? $catalog['en'];
    $date_format = (string) ($config['date_format'] ?? '');
    $time_format = (string) ($config['time_format'] ?? '');

    return array(
        in_array($date_format, array('day_month', 'month_day'), true) ? $date_format : $own['date_format'],
        in_array($time_format, array('twenty_four_hours', 'twelve_hours'), true) ? $time_format : $own['time_format'],
    );
}
/**
 * pg_short_time_text() for the installer and the upgrade screen, which run
 * without init.php: DATE_FORMAT and TIME_FORMAT are not defined there, and a
 * new server has no config table or no database connection yet. The zone is
 * the person's own, else the site's, else the server's (pg_install_zone()).
 *
 * @param int    $timestamp
 * @param string $parts     as pg_short_time_text()
 * @return string
 */
function pg_install_short_time_text($timestamp, $parts = 'date_and_time')
{
    static $config = null;

    if (defined('DATE_FORMAT') && defined('TIME_FORMAT')) {
        return pg_short_time_text($timestamp, $parts);
    }

    // db() ends the request on a failed query, and a missing table is normal here.
    if (($config === null) && class_exists('db', false) && (db::$con instanceof mysqli)) {
        try {
            $result = @mysqli_query(db::$con, "SELECT date_format, time_format FROM config LIMIT 1");
            $config = ($result instanceof mysqli_result) ? mysqli_fetch_assoc($result) : null;
        } catch (Throwable $e) {
            $config = null;
        }
    }

    list($date_format, $time_format) = pg_install_time_formats($config, defined('SOFTWARE_LANGUAGE') ? SOFTWARE_LANGUAGE : 'en');

    $zone = function_exists('pg_install_zone') ? pg_install_zone() : '';

    if ($zone === '') {
        return pg_short_time_text($timestamp, $parts, $date_format, $time_format);
    }

    $moment = new DateTime('@' . (int) $timestamp);
    $moment->setTimezone(pg_timezone_object($zone));

    return $moment->format(pg_short_time_pattern($parts, $date_format, $time_format));
}
// The help text that shows how a time is typed on the site's clock:
// 'HH:mm' with the 24-hour clock, 'h:mm AM/PM' otherwise.
function pg_time_format_help($time_format = null)
{
    return (pg_time_format_code($time_format) === 'H:i') ? lang('HH:mm') : lang('h:mm AM/PM');
}
// The jQuery UI timepicker's timeFormat for the same clock: 'HH:mm' or
// 'h:mm TT'. The picker scripts below and the site's checkout pages print
// it, so every picker shows the hours the way the site's settings say.
function pg_picker_time_format($time_format = null)
{
    return (pg_time_format_code($time_format) === 'H:i') ? 'HH:mm' : 'h:mm TT';
}
// Create a function that is used to return JavaScript
// that sets the date picker format variable.
function get_date_picker_format()
{
    if (DATE_FORMAT == 'month_day') {
        $output_date_picker_format = 'm/d/yy';
    } else {
        $output_date_picker_format = 'd/m/yy';
    }
    // Sunday (0) is the picker's own; Monday or Saturday is written.
    $first_day = pg_software_language_first_day(lang(array('info' => '')));
    $output_first_day = $first_day ? 'firstDay: ' . (int) $first_day . ',' : '';

    return '<script>var datetimepicker_options = {
        dateFormat: "' . $output_date_picker_format . '",
        prevText: "' . lang('previous') . '",
        nextText: "' . lang('next') . '",
        timeFormat: "' . pg_picker_time_format() . '",
        monthNames: [ "' . lang('January') . '","' . lang('February') . '","' . lang('March') . '","' . lang('April') . '","' . lang('May') . '","' . lang('June') . '","' . lang('July') . '","' . lang('August') . '","' . lang('September') . '","' . lang('October') . '","' . lang('November') . '","' . lang('December') . '"],
        monthNamesShort: ["' . implode('","', pg_short_month_names()) . '"],
        dayNames: [ "' . lang('Sunday') . '","' . lang('Monday') . '","' . lang('Tuesday') . '","' . lang('Wednesday') . '","' . lang('Thursday') . '","' . lang('Friday') . '","' . lang('Saturday') . '"],
        dayNamesShort: ["' . lang('Sun') . '","' . lang('Mon') . '","' . lang('Tue') . '","' . lang('Wed') . '","' . lang('Thu') . '","' . lang('Fri') . '","' . lang('Sat') . '"],
        dayNamesMin: ["' . lang('Su') . '","' . lang('Mo') . '","' . lang('Tu') . '","' . lang('We') . '","' . lang('Th') . '","' . lang('Fr') . '","' . lang('Sa') . '"],
        currentText: "' . lang('Now') . '",
        closeText: "' . lang('Ok') . '",
        ' . $output_first_day . '
        weekHeader: "' . lang('Wk') . '"};
        var date_picker_format = "' . $output_date_picker_format . '";
        </script>';
}
// Create a function that is used to return JavaScript
// that sets the date and time picker format variable.
function get_date_time_picker_format()
{
    if (DATE_FORMAT == 'month_day') {
        $output_date_picker_format = 'm/d/yy';
    } else {
        $output_date_picker_format = 'd/m/yy';
    }
    // Sunday (0) is the picker's own; Monday or Saturday is written.
    $first_day = pg_software_language_first_day(lang(array('info' => '')));
    $output_first_day = $first_day ? 'firstDay: ' . (int) $first_day . ',' : '';

    return '<script>var datetimepicker_options = {
        dateFormat: "' . $output_date_picker_format . '",
        timeFormat: "' . pg_picker_time_format() . '",
        prevText: "' . lang('previous') . '",
        nextText: "' . lang('next') . '",
        monthNames: [ "' . lang('January') . '","' . lang('February') . '","' . lang('March') . '","' . lang('April') . '","' . lang('May') . '","' . lang('June') . '","' . lang('July') . '","' . lang('August') . '","' . lang('September') . '","' . lang('October') . '","' . lang('November') . '","' . lang('December') . '"],
        monthNamesShort: ["' . implode('","', pg_short_month_names()) . '"],
        dayNames: [ "' . lang('Sunday') . '","' . lang('Monday') . '","' . lang('Tuesday') . '","' . lang('Wednesday') . '","' . lang('Thursday') . '","' . lang('Friday') . '","' . lang('Saturday') . '"],
        dayNamesMin: ["' . lang('Su') . '","' . lang('Mo') . '","' . lang('Tu') . '","' . lang('We') . '","' . lang('Th') . '","' . lang('Fr') . '","' . lang('Sa') . '"],
        timeText: "' . lang('Time') . '",
        hourText: "' . lang('Hour') . '",
        minuteText: "' . lang('Minute') . '",
        currentText: "' . lang('Now') . '",
        closeText: "' . lang('Ok') . '",
        ' . $output_first_day . '
        weekHeader: "' . lang('Wk') . '"};
        var date_picker_format = "' . $output_date_picker_format . '";</script>';
}

// Create a function that is used to return JavaScript
// that sets the time picker format variable.
function get_time_picker_format()
{
    return '<script>var timepicker_options = {
    timeOnlyTitle: "' . lang('Select Time') . '",
    timeText: "' . lang('Time') . '",
    hourText: "' . lang('Hour') . '",
    minuteText: "' . lang('Minute') . '",
    secondText: "' . lang('Second') . '",
    timezoneText: "' . lang('Timezone') . '",
    currentText: "' . lang('Now') . '",
    closeText: "' . lang('Ok') . '",
    isRTL: false,
    timeFormat: "' . pg_picker_time_format() . '"};</script>';
}

// The <script> tag of assets/js/pg_fields.js, which draws the panel's
// data-pg-chips, data-pg-combobox, data-pg-date, data-pg-datetime and
// data-pg-time fields; empty after the first call of a request, so every
// part of a screen can ask for it. The tag carries the translated words the
// widgets show: a chip's remove button, a combobox's search box and server
// search status, and the
// panel language a calendar names its months and days in.
// assets/js/pg_datetime.js comes first: pg_fields.js draws dates and times
// with it, and it loads the vendored vanilla-calendar-pro once, from its
// data-pg-calendar-src (a settings card that prints these tags again does
// not run the library a second time). Its data-pg-calendar carries the
// calendar's clock and words (pg_calendar_settings()), and the stylesheet of
// its time row comes with it.
function pg_fields_script()
{
    static $printed = false;

    if ($printed) {
        return '';
    }

    $printed = true;

    return pg_fields_script_tags();
}

// The tags pg_fields_script() prints, on every call: the Workspace's lazy
// record loader keeps them in a template without using up that one print.
function pg_fields_script_tags()
{
    $path = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY;

    return '<link rel="stylesheet" href="' . $path . '/assets/css/pg_datetime.css?v=' . @filemtime(PG_FUNCTIONS_DIR . '/assets/css/pg_datetime.css') . '">'
        . '<script src="' . $path . '/assets/js/pg_datetime.js?v=' . @filemtime(PG_FUNCTIONS_DIR . '/assets/js/pg_datetime.js') . '" data-pg-calendar-src="' . $path . '/assets/lib/vanilla-calendar-pro/index.js?v=' . @filemtime(PG_FUNCTIONS_DIR . '/assets/lib/vanilla-calendar-pro/index.js') . '" data-pg-calendar="' . h(json_encode(pg_calendar_settings())) . '"></script>'
        . '<script src="' . $path . '/assets/js/pg_fields.js?v=' . @filemtime(PG_FUNCTIONS_DIR . '/assets/js/pg_fields.js') . '" data-pg-remove-label="' . h(lang('Remove')) . '" data-pg-search-label="' . h(lang('Search')) . '" data-pg-no-results-label="' . h(lang('No results found')) . '" data-pg-searching-label="' . h(lang('Searching…')) . '" data-pg-type-label="' . h(lang('Type to search...')) . '" data-pg-unreadable-label="' . h(lang(array('string' => 'This could not be read. Write it like this: {var:1}', 'vars' => '{example}'))) . '" data-pg-locale-label="' . h(lang(array('info' => ''))) . '"></script>';
}


// What the date-and-time control (assets/js/pg_datetime.js) needs from the
// site: the order its dates are read and written in, the one the server reads
// them back with (prepare_form_data_for_input()), so a screen that prints no
// get_date_picker_format() has it too; the day the week starts on in the
// person's language; the clock its time row shows (24 with the 24-hour
// setting, else 12, as pg_time_format_code() reads it), the word on its Done
// button, and the screen-reader names of the calendar's parts, which
// vanilla-calendar-pro has in English only.
function pg_calendar_settings($time_format = null, $date_format = null)
{
    if ($date_format === null) {
        $date_format = defined('DATE_FORMAT') ? DATE_FORMAT : 'month_day';
    }

    return array(
        'dateOrder' => ($date_format == 'month_day') ? 'month_day' : 'day_month',
        'firstDay' => (int) pg_software_language_first_day(lang(array('info' => ''))),
        'timeMode' => (pg_time_format_code($time_format) === 'H:i') ? 24 : 12,
        'done' => lang('Done'),
        'labels' => array(
            'application' => lang('Calendar'),
            'navigation' => lang('Calendar navigation'),
            'arrowNext' => array('month' => lang('Next month'), 'year' => lang('Next years')),
            'arrowPrev' => array('month' => lang('Previous month'), 'year' => lang('Previous years')),
            'month' => lang('Choose month'),
            'months' => lang('Months'),
            'year' => lang('Choose year'),
            'years' => lang('Years'),
            'week' => lang('Days of the week'),
            'weekNumber' => lang('Week numbers'),
            'dates' => lang('Dates in the month'),
            'selectingTime' => lang('Time'),
            'inputHour' => lang('Hour'),
            'inputMinute' => lang('Minute'),
            'rangeHour' => lang('Hour slider'),
            'rangeMinute' => lang('Minute slider'),
            'btnKeeping' => lang('Switch AM/PM'),
        ),
    );
}


// Used to find all custom formats in a theme.
// This deals with <custom_formats>, <add_custom_formats>, and <remove_custom_formats>.
// This function calls get_custom_formats_for_type() in order to get each of those 3 types listed above.
function get_custom_formats($theme_name)
{
    $custom_formats = array();
    $css = @file_get_contents(FILE_DIRECTORY_PATH . '/' . $theme_name);
    if ($css) {
        // Get the custom formats from the standard <custom_formats> area.
        $custom_formats = get_custom_formats_for_type(array(
            'css' => $css,
            'type' => 'custom_formats'
        ));
        // Get the custom formats from the <add_custom_formats> area.
        $add_custom_formats = get_custom_formats_for_type(array(
            'css' => $css,
            'type' => 'add_custom_formats'
        ));
        // Loop through the add custom formats in order to add them.
        foreach ($add_custom_formats as $custom_format) {
            // If this custom format has not already been added, then add it.
            if (isset($custom_formats[$custom_format['name']]) == false) {
                $custom_formats[$custom_format['name']] = $custom_format;
            }
        }
        // Get the custom formats from the <remove_custom_formats> area.
        $remove_custom_formats = get_custom_formats_for_type(array(
            'css' => $css,
            'type' => 'remove_custom_formats'
        ));
        // Loop through the remove custom formats in order to remove them.
        foreach ($remove_custom_formats as $custom_format) {
            unset($custom_formats[$custom_format['name']]);
        }
        sort($custom_formats);
    }
    return $custom_formats;
}
// Called by get_custom_formats() in order to get 3 different types of custom formats.
// Properties:
// css: the css content from the theme
// type: "custom_formats", "add_custom_formats", or "remove_custom_formats"
function get_custom_formats_for_type($properties)
{
    $css = $properties['css'];
    $type = $properties['type'];
    $custom_formats = array();
    // Find where the custom formats are located at.
    $chunkStart = mb_strpos($css, "/* <" . $type . "> */");
    $chunkEnd = mb_strpos($css, "/* </" . $type . "> */");
    // If we found our comments
    if ($chunkStart !== false) {
        // Capture the text before the comment
        $chunkBefore = mb_substr($css, 0, $chunkStart + mb_strlen("/* <" . $type . "> */"));
        // Capture the text inside the comment
        $chunkMain = mb_substr($css, $chunkStart + mb_strlen("/* <" . $type . "> */"), $chunkEnd - ($chunkStart + mb_strlen("/* <" . $type . "> */")));
        // Capture the text after the comments.
        $chunkAfter = mb_substr($css, $chunkEnd);
        // Split each entry found inside our comments
        $css_split = explode("}", $chunkMain);
        // Loop through each result
        foreach ($css_split as $currentRow) {
            // Check to see if it contains a valid class
            // We are using stristr instead of mb_stristr because mb_stristr requires PHP 5.2,
            // and we still have some sites on PHP 5.1 (probably won't cause any utf-8 issue).
            if (stristr(mb_substr(trim($currentRow), 0, mb_strpos(trim($currentRow), "{")), ".")) {
                $full_css_class_name = trim(mb_substr(trim($currentRow), 0, mb_strpos(trim($currentRow), "{")));
                // If the class name contains a comma, then it's more than one class so split them up!
                if (stristr($full_css_class_name, ',')) {
                    // Do the actual splitting
                    $temp_css_class = explode(",", $full_css_class_name);
                    // Loop through each returned result of the split
                    foreach ($temp_css_class as $temporary_class_name) {
                        // Remove beginning and ending spaces
                        $temporary_class_name = trim($temporary_class_name);
                        if (stristr($temporary_class_name, ".")) {
                            $name = mb_substr($temporary_class_name, mb_strpos($temporary_class_name, '.') + 1);
                            // If it is not in the array, then add it!
                            if (isset($custom_formats[$name]) == false) {
                                $parts = explode('.', $temporary_class_name);
                                $element = mb_strtolower($parts[0]);
                                if ($element != '') {
                                    $space_position = mb_strpos($element, ' ');
                                    if ($space_position !== false) {
                                        $element = trim(mb_substr($element, $space_position + 1));
                                    }
                                }
                                // If the class begins with a period, remove it to make hte frontend look better
                                $custom_formats[$name] = array(
                                    'name' => $name,
                                    'element' => $element
                                );
                            }
                        }
                    }
                    // Else, there is only a single class this time.
                } else {
                    $name = mb_substr($full_css_class_name, mb_strpos($full_css_class_name, '.') + 1);
                    // If it is not in the array, then add it!
                    if (isset($custom_formats[$name]) == false) {
                        $parts = explode('.', $full_css_class_name);
                        $element = mb_strtolower($parts[0]);
                        if ($element != '') {
                            $space_position = mb_strpos($element, ' ');
                            if ($space_position !== false) {
                                $element = trim(mb_substr($element, $space_position + 1));
                            }
                        }
                        // If the class begins with a period, remove it to make hte frontend look better
                        $custom_formats[$name] = array(
                            'name' => $name,
                            'element' => $element
                        );
                    }
                }
            }
        }
    }
    return $custom_formats;
}
// Create a function that will update the address names for all submitted forms
// for one particular custom form.  This function is run when pretty URLs are enabled
// from the edit page screen or when RSS title is set on edit field screen.
function update_multiple_submitted_form_address_names($custom_form_page_id)
{
    $submitted_forms = db_items("SELECT id

        FROM forms

        WHERE page_id = '" . escape($custom_form_page_id) . "'

        ORDER BY submitted_timestamp ASC");
    foreach ($submitted_forms as $submitted_form) {
        update_submitted_form_address_name($submitted_form['id']);
    }
}
// Create a function that will update the address name for a submitted form
// for pretty URL feature.
//
// $own_save is false where a form's records are gone through without a save of
// their own: a record left without a name because its title is in another
// alphabet then stays as it is, and gets one when it is saved itself.
function update_submitted_form_address_name($submitted_form_id, $own_save = true)
{
    // The address name comes from a slug field of a collection form when it
    // has a value, else from the Title field (the one with the RSS title
    // setting) that visitors may read. For pretty URLs we do not support
    // multiple title fields.
    $slug = pg_coll_ready() ? "(form_fields.collection_kind = 'slug') OR " : '';
    $rows = db_items("SELECT
            form_data.data,
            " . ($slug !== '' ? 'form_fields.collection_kind' : "''") . " AS kind,
            form_fields.id,
            form_fields.rss_field AS rss,
            form_fields.office_use_only

        FROM form_data

        LEFT JOIN form_fields ON form_data.form_field_id = form_fields.id

        WHERE

            (form_data.form_id = '" . escape($submitted_form_id) . "')

            AND (" . $slug . "(form_fields.rss_field = 'title'))

            AND (form_data.data != '')

        ORDER BY form_fields.sort_order ASC");
    $title = pg_coll_address_source($rows);
    $address_name = create_address_name($title);
    // If the address name is not blank, then get a unique name.
    // We do this in case pretty URLs were just enabled and there happen
    // to be multiple submitted forms with the same title (so the submitted forms
    // are still accessible).
    // The record as it was: its form page, and the name it had and whether
    // it was on the site, which pg_record_old_address_saved() keeps.
    $record = db_item("SELECT page_id, address_name, complete FROM forms WHERE id = '" . escape($submitted_form_id) . "'");
    $custom_form_page_id = is_array($record) ? $record['page_id'] : '';
    $stored_name = is_array($record) ? (string) $record['address_name'] : '';
    if (!$own_save && ($stored_name === '') && (pg_address_name_of_ascii(pg_transliterate_to_ascii($title)) === '')) {
        return '';
    }
    // A name made of this title before the table knew its letters stays, and
    // one of a record whose title is for office use only.
    if (pg_address_name_kept($stored_name, $title) || pg_coll_address_stays($stored_name, $rows)) {
        return $stored_name;
    }
    if ($address_name != '') {
        $address_name = get_unique_submitted_form_address_name(array(
            'address_name' => $address_name,
            'custom_form_page_id' => $custom_form_page_id,
            'submitted_form_id' => $submitted_form_id
        ));
    }
    db("UPDATE forms SET address_name = '" . escape($address_name) . "' WHERE id = '" . escape($submitted_form_id) . "'");
    // An earlier name keeps answering at its address (form_old_address).
    if (is_array($record) && function_exists('pg_record_old_address_saved')) {
        pg_record_old_address_saved($submitted_form_id, $custom_form_page_id, (string)$record['address_name'], $address_name, (int)$record['complete'] === 1);
    }
    return $address_name;
}
// Create a function that will take content and prepare a name that will appear in a URL.
// For example, this is used in order to convert a submitted form title into a string of
// content that is friendly for URLs.  This function is not currently used to create the
// address name for catalog items, however we should do that in the future.
function create_address_name($content)
{
    // Transliterate before lowercasing, not after. mb_strtolower('İ') does not
    // give a plain 'i'; it gives 'i' followed by a combining dot, and that mark
    // then falls outside the allowed set below and becomes a separator - the
    // letter would survive the table only to be split in two by it. "İçin" came
    // out as "i-cin" that way.
    //
    // The table this replaced was dead. Its keys had been mangled into U+FFFD
    // by an encoding conversion somewhere in this file's history, so all
    // sixty-six of them were the same string and strtr() matched none of them.
    // Turkish letters were never in it to begin with. Everything outside
    // a-z0-9 then hit the rule further down and became a dash, which is how a
    // Turkish title lost its keywords entirely: "Bulut Bilişimin Avantajları"
    // produced "bulut-bili-imin-avantajlar".
    //
    // pg_address_to_ascii() is the table catalog addresses already use,
    // so a product and a post now spell the same word the same way.
    $address_name = pg_address_name_of_ascii(pg_address_to_ascii($content));
    // Cut before the name is looked up, with room for its number: cut later by
    // the column, two long titles would end up under one name.
    return (strlen($address_name) > PG_ADDRESS_NAME_MAX) ? rtrim(substr($address_name, 0, PG_ADDRESS_NAME_MAX), '-') : $address_name;
}
// The address name of a text whose letters are already spelled in ASCII; what
// is left of another script becomes a dash. Not cut to the column.
function pg_address_name_of_ascii($content)
{
    $address_name = mb_strtolower($content);
    // Convert a few symbols to their english equivalent.
    $address_name = str_replace('@', ' at ', $address_name);
    $address_name = str_replace('%', ' percent ', $address_name);
    $address_name = str_replace('&', ' and ', $address_name);
    // Remove single and double quotes.
    // We don't want to replace these with dashes because we gets things like: it-s-a-boy.
    $address_name = str_replace('"', '', $address_name);
    $address_name = str_replace("'", '', $address_name);
    // Replace all non-alphanumeric characters with a dash.
    $address_name = preg_replace('/[^a-z0-9]/', '-', $address_name);
    // Replace multiple dashes in a row with one dash.
    $address_name = preg_replace('/-{2,}/', '-', $address_name);
    // Remove dashes from the beginning and end.
    $address_name = trim($address_name, '-');
    return $address_name;
}
// Create a function that is used to get a unique version of a
// submitted form address name in case there are other submitted forms
// with that same address name.  This is used when pretty URLs are enabled
// or when a title field is address.  If necessary, a unique number is added
// on the end of the name.
// Properties:
// address_name: the address name that you want to use.
// custom_form_page_id: for the submitted form you are dealing with.
// submitted_form_id: for the submitted form that you are dealing with.
function get_unique_submitted_form_address_name($properties)
{
    $address_name = $properties['address_name'];
    $custom_form_page_id = $properties['custom_form_page_id'];
    $submitted_form_id = $properties['submitted_form_id'];
    // If this name is already in use, then prepare a unique name.
    if (
        db_value("SELECT COUNT(*)

            FROM forms

            WHERE

                (page_id = '" . escape($custom_form_page_id) . "')

                AND (id != '" . escape($submitted_form_id) . "')

                AND (address_name = '" . escape($address_name) . "')") > 0
    ) {
        // If there is already a number on the end of the name,
        // then just increase number.
        if (preg_match('/(.*?)-(\d+)$/', $address_name, $matches) == 1) {
            $new_address_name = $matches[1] . '-' . ($matches[2] + 1);
            // Otherwise there is not already a number area on the end of the name,
            // so add 1.
        } else {
            $new_address_name = $address_name . '-1';
        }
        // Use recursion to check if this new address name is unique
        // and get a different name if necessary.
        return get_unique_submitted_form_address_name(array(
            'address_name' => $new_address_name,
            'custom_form_page_id' => $custom_form_page_id,
            'submitted_form_id' => $submitted_form_id
        ));
        // Otherwise the name is not already in use, so it can be used,
        // so just return it.
    } else {
        return $address_name;
    }
}
function check_if_pretty_urls_are_enabled($custom_form_page_id)
{
    $pretty_urls = db_value("SELECT pretty_urls FROM custom_form_pages WHERE page_id = '" . escape($custom_form_page_id) . "'");
    // If pretty URLs are enabled for the custom form then check if there is a title field.
    if ($pretty_urls == 1) {
        // If there is at least one title field, then return true.
        if (db_value("SELECT COUNT(*) FROM form_fields WHERE (page_id = '" . escape($custom_form_page_id) . "') AND (rss_field = 'title')") > 0) {
            return true;
            // Otherwise there is not a title field, so return false.
        } else {
            return false;
        }
        // Otherwise pretty URLs are not enabled, so return false.
    } else {
        return false;
    }
}
/**
 * Whether router.php answers an address itself before it looks for a file,
 * short link or page of that name: sitemap.xml, robots.txt, the MCP server
 * (mcp.php, mcp_compact.php), the old address forms under pages/ and files/
 * (sent on to the name after them) and the OAuth and device discovery
 * documents under .well-known/. A page or file given such a name saves and
 * never opens. Compared without case, as the router does. Pure.
 *
 * @param string $name
 * @return bool
 */
function pg_page_name_router_reserved($name)
{
    $name = mb_strtolower((string) $name, 'UTF-8');

    if (in_array($name, array('sitemap.xml', 'robots.txt', 'mcp.php', 'mcp_compact.php', '.well-known/pinegrap.json'), true)) {
        return true;
    }

    if ((substr($name, 0, 6) === 'pages/') || (substr($name, 0, 6) === 'files/')) {
        return true;
    }

    return preg_match('#^\.well-known/(oauth-authorization-server|openid-configuration|oauth-protected-resource(?:/.*)?)$#', $name) === 1;
}

// Create a function that is used in order to check if a page, file, short link,
// or physical file or directory is already using a name, so that multiple items
// won't have the same name and conflict with each other.  This function returns true
// if name is available or false if name is in use.
// Properties:
// name: The name of the item you want to use.
// ignore_item_id: The optional id of the item that you want to ignore for this check.
//     This is used when editing an item because we don't care if the item
//     that we are editing already has this name.
// ignore_item_type: The type of the item that was passed for ignore_item_id.
// ignore_redirects_to_page: The optional id of a page being renamed. A short
//     link that redirects to that page stood for one of its old addresses and
//     does not hold the name; the rename deletes it
//     (pg_short_link_page_renamed()).
function check_name_availability($properties)
{
    $name = '';
    $ignore_item_id = '';
    $ignore_item_type = '';


    if (isset($properties['name'])) {
        $name = $properties['name'];
    }
    if (isset($properties['ignore_item_id'])) {
        $ignore_item_id = $properties['ignore_item_id'];
    }
    if (isset($properties['ignore_item_type'])) {
        $ignore_item_type = $properties['ignore_item_type'];
    }

    $name = mb_strtolower($name);

    // An address the router answers itself (sitemap.xml, robots.txt, the
    // MCP server, the old /pages/ and /files/ addresses, OAuth discovery)
    // would never reach the item.
    if (pg_page_name_router_reserved($name)) {
        return false;
    }
    // A language directory (/en/...) would shadow an item of the same name.
    if (function_exists('pg_tr_is_reserved_name') && pg_tr_is_reserved_name($name)) {
        return false;
    }
    // A caller that asked the tables for many names at once
    // (pg_import_redirect_check_ahead()) needs only the rest.
    $in_tables = empty($properties['not_in_tables']);
    $sql_ignore = "";
    // If an ignore item was passed, and that ignore item is a page,
    // then prepare SQL to ignore that item.
    if (($ignore_item_id) && ($ignore_item_type == 'page')) {
        $sql_ignore = " AND (page_id != '" . escape($ignore_item_id) . "')";
    }
    // If a page exists for that name, then return false.
    if ($in_tables && db_value("SELECT COUNT(*) FROM page WHERE (page_name = '" . escape($name) . "')$sql_ignore") > 0) {
        return false;
    }
    $sql_ignore = "";
    // If an ignore item was passed, and that ignore item is a file,
    // then prepare SQL to ignore that item.
    if (($ignore_item_id) && ($ignore_item_type == 'file')) {
        $sql_ignore = " AND (id != '" . escape($ignore_item_id) . "')";
    }
    // If a file exists for that name, then return false.
    if ($in_tables && db_value("SELECT COUNT(*) FROM files WHERE (name = '" . escape($name) . "')$sql_ignore") > 0) {
        return false;
    }
    $sql_ignore = "";
    // If an ignore item was passed, and that ignore item is a short link,
    // then prepare SQL to ignore that item.
    if (($ignore_item_id) && ($ignore_item_type == 'short_link')) {
        $sql_ignore = " AND (id != '" . escape($ignore_item_id) . "')";
    }
    if (!empty($properties['ignore_redirects_to_page'])) {
        $sql_ignore .= pg_short_link_not_redirect_to_page_sql($properties['ignore_redirects_to_page']);
    }
    // If a short link exists for that name, then return false.
    if ($in_tables && db_value("SELECT COUNT(*) FROM short_links WHERE (name = '" . escape($name) . "')$sql_ignore") > 0) {
        return false;
    }
    // If a file or directory exists according to PHP, then return false.
    // It appears that file_exists() is case sensitive on Unix and case-insensitive on Windows.
    if (file_exists('../' . $name) == true) {
        return false;
    }
    // We also need to manually loop through all of the files in the root directory
    // in order to do a case-insensitive check.
    // opendir() answers false where open_basedir or the permissions keep the
    // directory closed, and readdir(false) is a TypeError on PHP 8.
    $handle = @opendir('../');
    if ($handle === false) {
        return true;
    }
    // Loop through root directory in order to check files and directories in it.
    while (false !== ($file_name = readdir($handle))) {
        // If this is a valid file or directory and the lowercase version of the name
        // matches the lowercase version of the name that we are testing,
        // then return false.
        if (($file_name != '.') && ($file_name != '..') && (mb_strtolower($file_name) == $name)) {
            closedir($handle);
            return false;
        }
    }
    closedir($handle);
    // If we have gotten here then that means there are no name conflicts, so return true.
    return true;
}

/**
 * Can a short link be opened once or until a time, and have a token for its
 * address instead of a name (2026.4.5, 5.112)?
 *
 * @return bool
 */
function pg_short_link_modes_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = pg_schema_has('short_links', 'token_hash');
    }

    return $ready;
}

/**
 * A new token for the address of a short link: 32 random bytes, written
 * URL-safe, 43 characters. Only its SHA-256 is kept.
 *
 * @return string
 */
function pg_short_link_new_token()
{
    return rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
}

/**
 * How long a timed short link can be made for: the choices of the forms.
 *
 * @return array seconds => label
 */
function pg_short_link_durations()
{
    return array(
        3600    => lang('1 hour'),
        86400   => lang('1 day'),
        259200  => lang('3 days'),
        604800  => lang('1 week'),
        2592000 => lang('30 days'),
        7776000 => lang('90 days'),
    );
}

/**
 * Where a short link stands: open, used (a one-time link that was opened) or
 * expired, with a line that says so.
 *
 * @param array $row a short_links row
 * @return array status, label
 */
function pg_short_link_state($row)
{
    $mode = (string) ($row['link_mode'] ?? 'permanent');
    $expires = (int) ($row['expires_at'] ?? 0);
    $used = (int) ($row['used_at'] ?? 0);

    if (($expires > 0) && ($expires <= time())) {
        return array('status' => 'expired', 'label' => lang(array('string' => 'Expired on {var:1}', 'vars' => get_absolute_time(array('timestamp' => $expires, 'format' => 'plain_text')))));
    }

    if (($mode === 'once') && ($used > 0)) {
        return array('status' => 'used', 'label' => lang(array('string' => 'Opened on {var:1}; no longer works', 'vars' => get_absolute_time(array('timestamp' => $used, 'format' => 'plain_text')))));
    }

    if ($mode === 'once') {
        return array('status' => 'open', 'label' => lang('One-time: works for the first visit'));
    }

    if ($expires > 0) {
        return array('status' => 'open', 'label' => lang(array('string' => 'Valid until {var:1}', 'vars' => get_absolute_time(array('timestamp' => $expires, 'format' => 'plain_text')))));
    }

    return array('status' => 'open', 'label' => '');
}
// Create a function that is just a shorthand version of a header location call.
// You can pass in a full URL with the scheme and hostname or one with just the path,
// but the path should start with "/".  This function will automatically convert
// URL to be a full URL in order to comply with HTTP requirements.
// If an empty url is supplied, then the visitor will be forwarded to the home page.
function go($url)
{
    $url = is_scalar($url) ? trim((string) $url) : '';

    // If the URL is empty, then set it to the home page.
    if ($url === '') {
        $url = PATH;
    }

    // A URL that carries a scheme is honoured only when it points back at this
    // site. Every caller inside the software builds those from
    // URL_SCHEME . HOSTNAME, so a foreign host at this point means the value
    // arrived in a request parameter. The prefix is compared as a string
    // rather than taken apart with parse_url(), so nothing in the path or the
    // query string is rewritten on the way through.
    if (preg_match('~^[A-Za-z][A-Za-z0-9+.\-]*:~', $url) === 1) {
        $own = array(URL_SCHEME . HOSTNAME);
        if (!empty($_SERVER['HTTP_HOST'])) {
            $own[] = URL_SCHEME . $_SERVER['HTTP_HOST'];
        }

        $url_is_ours = false;
        foreach ($own as $prefix) {
            if (strncasecmp($url, $prefix, strlen($prefix)) !== 0) {
                continue;
            }
            $rest = substr($url, strlen($prefix));
            // Reject "https://example.com.evil.com/x", which shares the prefix
            // but not the host. Only a path, a query or a fragment may follow.
            if (($rest === '') || (strpos('/?#', $rest[0]) !== false)) {
                $url = ($rest === '') ? PATH : $rest;
                $url_is_ours = true;
                break;
            }
        }

        if (!$url_is_ours) {
            $url = PATH;
        }

    // A path with no leading slash is relative to the directory of the running
    // script, which is how a browser resolves it in an href. Resolving it the
    // same way here keeps pg_safe_back_url()'s "view_folders.php" form working.
    // Pasting it straight onto the host name instead would turn the equally
    // well-formed "x.evil.com/a.php" into https://example.comx.evil.com/a.php,
    // a host name the attacker can register.
    } elseif (mb_substr($url, 0, 1) !== '/') {
        $script = isset($_SERVER['PHP_SELF']) ? (string) $_SERVER['PHP_SELF'] : '';
        $directory = rtrim(str_replace('\\', '/', dirname($script)), '/');
        $url = $directory . '/' . $url;
    }

    // Everything reaching this point is a path. pg_safe_redirect_path() is what
    // makes the concatenation below safe; it only inspects the first two
    // characters, so brackets and query strings pass through unaltered, and
    // percent-encodes UTF-8 and spaces, which a Location header cannot carry.
    header('Location: ' . URL_SCHEME . HOSTNAME . pg_safe_redirect_path($url));
    exit();
}
function generate_gift_card_code()
{
    $code = '';
    for ($i = 1; $i <= 16; $i++) {
        $code .= random_int(0, 9);
    }
    // If code is already in use, use recursion to generate a new code.
    if (db_value("SELECT COUNT(*) FROM gift_cards WHERE code = '" . $code . "'") > 0) {
        return generate_gift_card_code();
        // Otherwise code is not already in use, so return code.
    } else {
        return $code;
    }
}
// Add dashes to gift card code so it is easier to read.
function output_gift_card_code($code)
{
    return mb_substr($code, 0, 4) . '-' . mb_substr($code, 4, 4) . '-' . mb_substr($code, 8, 4) . '-' . mb_substr($code, 12, 4);
}
/**
 * A gift card's code as a Site Log line names it: '****-****-****-WXYZ'.
 *
 * The code is the card's money; the log is read by the site_log:read API
 * scope, the dashboard feed and the user screen, which open no gift card.
 * The last four characters tell cards apart; the full code stays on the
 * gift card's own screen. Pure.
 *
 * @param string $code
 * @return string
 */
function pg_gift_card_log_code($code)
{
    $code = (string) $code;

    if (mb_strlen($code) <= 4) {
        return '****';
    }

    return '****-****-****-' . mb_substr($code, -4);
}
/**
 * The time zones of the pick lists (site settings, my account profile) and
 * the names a submitted profile may store, label => zone. Each zone is offered
 * by the name this PHP knows (pg_timezone_canonical()): its current IANA name,
 * or its old one where this PHP's time zone database predates the rename
 * (America/Nuuk is tzdata 2020a; every PHP 7.1 and 7.2 release, 7.3 before
 * 7.3.18 and 7.4 before 7.4.6 embed older databases). A zone this PHP knows
 * by neither name is left out, so no list offers a zone that cannot be used.
 *
 * Each label's '(UTC±hh:mm)' prefix is the zone's standard offset in this
 * PHP's database (pg_timezone_offset_label()), the fixed one only where the
 * zone cannot be built, and the list is ordered by that offset. The zone
 * values never change: stored names are checked against them.
 *
 * @param callable|null $known whether this PHP knows a name; pg_timezone_known()
 * @return array
 */
function get_timezones($known = null)
{
    static $cache = null;

    if (($known === null) && ($cache !== null)) {
        return $cache;
    }

    $zones = array(
        '(UTC-11:00) Midway Island' => 'Pacific/Midway',
        '(UTC-11:00) American Samoa' => 'Pacific/Pago_Pago',
        '(UTC-10:00) Hawaii' => 'Pacific/Honolulu',
        '(UTC-09:00) Alaska' => 'America/Anchorage',
        '(UTC-08:00) Pacific Time (US & Canada)' => 'America/Los_Angeles',
        '(UTC-08:00) Tijuana' => 'America/Tijuana',
        '(UTC-07:00) Arizona' => 'America/Phoenix',
        '(UTC-07:00) Chihuahua' => 'America/Chihuahua',
        '(UTC-07:00) Mazatlan' => 'America/Mazatlan',
        '(UTC-07:00) Mountain Time (US & Canada)' => 'America/Denver',
        '(UTC-06:00) Central America' => 'America/Managua',
        '(UTC-06:00) Central Time (US & Canada)' => 'America/Chicago',
        '(UTC-06:00) Mexico City' => 'America/Mexico_City',
        '(UTC-06:00) Monterrey' => 'America/Monterrey',
        '(UTC-06:00) Saskatchewan' => 'America/Regina',
        '(UTC-05:00) Bogota' => 'America/Bogota',
        '(UTC-05:00) Eastern Time (US & Canada)' => 'America/New_York',
        '(UTC-05:00) Indiana (East)' => 'America/Indiana/Indianapolis',
        '(UTC-05:00) Lima' => 'America/Lima',
        '(UTC-05:00) Quito' => 'America/Guayaquil',
        '(UTC-04:00) Atlantic Time (Canada)' => 'America/Halifax',
        '(UTC-04:30) Caracas' => 'America/Caracas',
        '(UTC-04:00) La Paz' => 'America/La_Paz',
        '(UTC-04:00) Santiago' => 'America/Santiago',
        '(UTC-03:30) Newfoundland' => 'America/St_Johns',
        '(UTC-03:00) Brasilia' => 'America/Sao_Paulo',
        '(UTC-03:00) Buenos Aires' => 'America/Argentina/Buenos_Aires',
        '(UTC-03:00) Greenland' => 'America/Nuuk',
        '(UTC-02:00) Fernando de Noronha' => 'America/Noronha',
        '(UTC-01:00) Azores' => 'Atlantic/Azores',
        '(UTC-01:00) Cape Verde Is.' => 'Atlantic/Cape_Verde',
        '(UTC+00:00) Casablanca' => 'Africa/Casablanca',
        '(UTC+00:00) Greenwich Mean Time : Dublin' => 'Etc/Greenwich',
        '(UTC+00:00) Lisbon' => 'Europe/Lisbon',
        '(UTC+00:00) London' => 'Europe/London',
        '(UTC+00:00) Monrovia' => 'Africa/Monrovia',
        '(UTC+00:00) UTC' => 'UTC',
        '(UTC+01:00) Amsterdam' => 'Europe/Amsterdam',
        '(UTC+01:00) Belgrade' => 'Europe/Belgrade',
        '(UTC+01:00) Berlin' => 'Europe/Berlin',
        '(UTC+01:00) Bratislava' => 'Europe/Bratislava',
        '(UTC+01:00) Brussels' => 'Europe/Brussels',
        '(UTC+01:00) Budapest' => 'Europe/Budapest',
        '(UTC+01:00) Copenhagen' => 'Europe/Copenhagen',
        '(UTC+01:00) Ljubljana' => 'Europe/Ljubljana',
        '(UTC+01:00) Madrid' => 'Europe/Madrid',
        '(UTC+01:00) Paris' => 'Europe/Paris',
        '(UTC+01:00) Prague' => 'Europe/Prague',
        '(UTC+01:00) Rome' => 'Europe/Rome',
        '(UTC+01:00) Sarajevo' => 'Europe/Sarajevo',
        '(UTC+01:00) Skopje' => 'Europe/Skopje',
        '(UTC+01:00) Stockholm' => 'Europe/Stockholm',
        '(UTC+01:00) Vienna' => 'Europe/Vienna',
        '(UTC+01:00) Warsaw' => 'Europe/Warsaw',
        '(UTC+01:00) West Central Africa' => 'Africa/Lagos',
        '(UTC+01:00) Zagreb' => 'Europe/Zagreb',
        '(UTC+02:00) Athens' => 'Europe/Athens',
        '(UTC+02:00) Bucharest' => 'Europe/Bucharest',
        '(UTC+02:00) Cairo' => 'Africa/Cairo',
        '(UTC+02:00) Harare' => 'Africa/Harare',
        '(UTC+02:00) Helsinki' => 'Europe/Helsinki',
        '(UTC+02:00) Jerusalem' => 'Asia/Jerusalem',
        '(UTC+02:00) Kyiv' => 'Europe/Kyiv',
        '(UTC+02:00) Pretoria' => 'Africa/Johannesburg',
        '(UTC+02:00) Riga' => 'Europe/Riga',
        '(UTC+02:00) Sofia' => 'Europe/Sofia',
        '(UTC+02:00) Tallinn' => 'Europe/Tallinn',
        '(UTC+02:00) Vilnius' => 'Europe/Vilnius',
        '(UTC+03:00) Istanbul' => 'Europe/Istanbul',
        '(UTC+03:00) Baghdad' => 'Asia/Baghdad',
        '(UTC+03:00) Kuwait' => 'Asia/Kuwait',
        '(UTC+03:00) Minsk' => 'Europe/Minsk',
        '(UTC+03:00) Nairobi' => 'Africa/Nairobi',
        '(UTC+03:00) Riyadh' => 'Asia/Riyadh',
        '(UTC+03:00) Volgograd' => 'Europe/Volgograd',
        '(UTC+03:30) Tehran' => 'Asia/Tehran',
        '(UTC+04:00) Baku' => 'Asia/Baku',
        '(UTC+04:00) Moscow' => 'Europe/Moscow',
        '(UTC+04:00) Muscat' => 'Asia/Muscat',
        '(UTC+04:00) Tbilisi' => 'Asia/Tbilisi',
        '(UTC+04:00) Yerevan' => 'Asia/Yerevan',
        '(UTC+04:30) Kabul' => 'Asia/Kabul',
        '(UTC+05:00) Karachi' => 'Asia/Karachi',
        '(UTC+05:00) Tashkent' => 'Asia/Tashkent',
        '(UTC+05:30) Kolkata' => 'Asia/Kolkata',
        '(UTC+05:45) Kathmandu' => 'Asia/Kathmandu',
        '(UTC+06:00) Almaty' => 'Asia/Almaty',
        '(UTC+06:00) Dhaka' => 'Asia/Dhaka',
        '(UTC+06:00) Ekaterinburg' => 'Asia/Yekaterinburg',
        '(UTC+06:30) Rangoon' => 'Asia/Yangon',
        '(UTC+07:00) Bangkok' => 'Asia/Bangkok',
        '(UTC+07:00) Jakarta' => 'Asia/Jakarta',
        '(UTC+07:00) Novosibirsk' => 'Asia/Novosibirsk',
        '(UTC+08:00) Chongqing' => 'Asia/Shanghai',
        '(UTC+08:00) Hong Kong' => 'Asia/Hong_Kong',
        '(UTC+08:00) Krasnoyarsk' => 'Asia/Krasnoyarsk',
        '(UTC+08:00) Kuala Lumpur' => 'Asia/Kuala_Lumpur',
        '(UTC+08:00) Perth' => 'Australia/Perth',
        '(UTC+08:00) Singapore' => 'Asia/Singapore',
        '(UTC+08:00) Taipei' => 'Asia/Taipei',
        '(UTC+08:00) Ulaan Bataar' => 'Asia/Ulaanbaatar',
        '(UTC+08:00) Urumqi' => 'Asia/Urumqi',
        '(UTC+09:00) Irkutsk' => 'Asia/Irkutsk',
        '(UTC+09:00) Seoul' => 'Asia/Seoul',
        '(UTC+09:00) Tokyo' => 'Asia/Tokyo',
        '(UTC+09:30) Adelaide' => 'Australia/Adelaide',
        '(UTC+09:30) Darwin' => 'Australia/Darwin',
        '(UTC+10:00) Brisbane' => 'Australia/Brisbane',
        '(UTC+10:00) Guam' => 'Pacific/Guam',
        '(UTC+10:00) Hobart' => 'Australia/Hobart',
        '(UTC+10:00) Melbourne' => 'Australia/Melbourne',
        '(UTC+10:00) Port Moresby' => 'Pacific/Port_Moresby',
        '(UTC+10:00) Canberra, Sydney' => 'Australia/Sydney',
        '(UTC+10:00) Yakutsk' => 'Asia/Yakutsk',
        '(UTC+11:00) Vladivostok' => 'Asia/Vladivostok',
        '(UTC+11:00) New Caledonia' => 'Pacific/Noumea',
        '(UTC+12:00) Auckland' => 'Pacific/Auckland',
        '(UTC+12:00) Fiji' => 'Pacific/Fiji',
        '(UTC+12:00) Marshall Islands' => 'Pacific/Kwajalein',
        '(UTC+12:00) Kamchatka' => 'Asia/Kamchatka',
        '(UTC+12:00) Magadan' => 'Asia/Magadan',
        '(UTC+13:00) Nuku\'alofa' => 'Pacific/Tongatapu'
    );

    $offered = array();

    foreach ($zones as $label => $zone) {
        $zone = pg_timezone_canonical($zone, $known);

        if ($zone === '') {
            continue;
        }

        $prefix = pg_timezone_offset_label($zone);

        if ($prefix !== '') {
            $label = preg_replace('/^\(UTC[^)]*\)/', $prefix, $label);
        }

        $offered[] = array(
            'label' => $label,
            'zone' => $zone,
            'minutes' => pg_timezone_label_minutes($label),
            'index' => count($offered),
        );
    }

    // The index breaks ties: usort() is not stable before PHP 8.
    usort($offered, function ($a, $b) {
        if ($a['minutes'] !== $b['minutes']) {
            return ($a['minutes'] < $b['minutes']) ? -1 : 1;
        }

        return $a['index'] - $b['index'];
    });

    $list = array();

    foreach ($offered as $entry) {
        $list[$entry['label']] = $entry['zone'];
    }

    if ($known === null) {
        $cache = $list;
    }

    return $list;
}

/**
 * The offset of a '(UTC-03:30) …' label in minutes, 0 without a prefix.
 *
 * @param string $label
 * @return int
 */
function pg_timezone_label_minutes($label)
{
    if (!preg_match('/^\(UTC([+-])(\d{2}):(\d{2})\)/', (string) $label, $match)) {
        return 0;
    }

    $minutes = ((int) $match[2]) * 60 + (int) $match[3];

    return ($match[1] === '-') ? -$minutes : $minutes;
}


// Used by the auto-registration feature for custom forms and orders
// to create a unique username.
function get_unique_username($username, $number = 0)
{
    // If this is the first time this function has run, then just use the username
    // as the test username.
    if ($number == 0) {
        $test_username = $username;
        // Otherwise this is not the first time this function has run so add the number
        // to the end of the username.
    } else {
        $test_username = $username . $number;
    }
    // If the username is not already in use, then return it.
    if (db_value("SELECT COUNT(*) FROM user WHERE user_username = '" . escape($test_username) . "'") == 0) {
        return $test_username;
        // Otherwise the username is already in use, so test again with an increased number.
    } else {
        return get_unique_username($username, $number + 1);
    }
}
// $edits: whether it is for somebody who may edit the form's records; anybody
// else reads the title fields that are not for office use only.
function get_submitted_form_title($id, $edits = false)
{
    // Get title values for this submitted form.  The title field is the one where the RSS title
    // setting is enabled for the field.  There can be multiple title fields (e.g. first name, last name).
    $titles = db_items("SELECT

            form_data.data,

            form_data.type,

            form_fields.office_use_only

        FROM form_data

        LEFT JOIN form_fields ON form_data.form_field_id = form_fields.id

        WHERE

            (form_data.form_id = '" . e($id) . "')

            AND (form_fields.rss_field = 'title')

        ORDER BY form_fields.sort_order ASC");
    $combined_title = '';
    // Loop through the title values, in order to prepare the combined title.
    foreach (pg_form_list_view_search_fields((array) $titles, $edits) as $title) {
        // If the title contains HTML, from a rich-text editor field,
        // and the title is not blank, then convert HTML to plain-text,
        // because HTML is not supported in the title tag.  It was necessary
        // to do this because some systems, like Facebook, will show the HTML tags
        // as plain text (e.g. <bold>example</bold>).
        if (($title['type'] == 'html') && ($title['data'] != '')) {
            $title['data'] = trim(convert_html_to_text($title['data']));
        }
        // If the title is not blank, then add it to combined title.
        if ($title['data'] != '') {
            // If this is not the first title then add a space for separation.
            if ($combined_title != '') {
                $combined_title .= ' ';
            }
            $combined_title .= $title['data'];
        }
    }
    return $combined_title;
}
function autoload_liveform($class)
{
    if ($class == 'liveform') {
        require(PG_FUNCTIONS_DIR . '/liveform.class.php');
    }
}
/**
 * A comment label written inside a sentence ("Your review is published"): in
 * small letters, but for German, whose nouns keep their capital. Turkish has
 * its own pair for I. Pure but for the page's language.
 *
 * @param string      $label    get_comment_label()
 * @param string|null $language null for the language lang() speaks
 * @return string
 */
function pg_comment_label_in_sentence($label, $language = null)
{
    if ($language === null) {
        $language = lang(array('info' => true));
    }

    $language = strtolower(substr((string) $language, 0, 2));

    if ($language === 'de') {
        return (string) $label;
    }

    if ($language === 'tr') {
        $label = strtr((string) $label, array('İ' => 'i', 'I' => 'ı'));
    }

    return mb_strtolower((string) $label, 'UTF-8');
}
// Takes a comment label, sets it to the default ("Comment") if blank,
// and pluralizes it if necessary.
function get_comment_label($properties)
{
    $label = pg_comment_label_stored($properties['label']);
    if (isset($properties['number'])) {
        $number = $properties['number'];
    }
    if ($label == '') {
        $label = lang('Comment');
    } elseif (function_exists('pg_tr_label')) {
        // The page's own label, in the language the page is served in.
        $label = pg_tr_label($label);
    }
    if (isset($number)) {
        $label = pluralize(array(
            'word' => $label,
            'number' => $number
        ));
    }
    return $label;
}
// Takes a word, in singular form, and the number of items
// and it will convert it to plural if necessary.
// Only supports English. Does not support all plural cases.
function pluralize($properties)
{
    $word = $properties['word'];
    $number = $properties['number'];
    if (lang(array('info' => '')) == 'en') {
        if ($number == 1) {
            return $word;
        }
        $last_character = mb_substr($word, -1);
        $last_two_characters = mb_substr($word, -2);
        if (($last_character == 'x') || ($last_character == 's') || ($last_character == 'z') || ($last_two_characters == 'sh') || ($last_two_characters == 'ch')) {
            return $word . 'es';
        }
        if ($last_character == 'y') {
            $second_to_last_character = mb_substr($word, -2, 1);
            if (($second_to_last_character != 'a') && ($second_to_last_character != 'e') && ($second_to_last_character != 'i') && ($second_to_last_character != 'o') && ($second_to_last_character != 'u')) {
                return mb_substr($word, 0, -1) . 'ies';
            }
        }
        return $word . 's';
    } else {
        /*
        turkish language requre no pluralize
        example: 
        1 command = 1 yorum
        5 commands = 5 yorum
        Commands = Yorumlar
        check this area for other languages
        */

        return $word;
    }
}
// Looks through a multi-dimensional array and returns the first item with a matching property and
// value.
function array_finder($items, $property, $value)
{
    foreach ($items as $item) {
        if ($item[$property] == $value) {
            return $item;
        }
    }
    return false;
}
function error_response($message = '')
{
    return array(
        'status' => 'error',
        'message' => $message
    );
}
function success_response($message = '')
{
    return array(
        'status' => 'success',
        'message' => $message
    );
}
function set_response_code($response_code)
{
    if (!$response_code) {
        return false;
    }
    // If this is PHP 5.4+ which has a function to do response codes, then use that.
    if (function_exists('http_response_code')) {
        http_response_code($response_code);
        // Otherwise create our own code.
    } else {
        switch ($response_code) {
            case 403:
                header('HTTP/1.1 403 Forbidden');
                break;
            case 404:
                header('HTTP/1.1 404 Not Found');
                break;
            case 410:
                header('HTTP/1.1 410 Gone');
                break;
        }
    }
    return true;
}

// Used to bust cache for uploaded files.  Pass the file name and it will return the file name
// with a unique query string containing the last modified timestamp (e.g. example.css?v=123).
// This will force browsers to ignore cache and download a new file.  Only works for files
// that users have uploaded.  Does not work with Pinegrap system files. Example below, but remove
// last backslash, which is just required in these comments.
// <link rel="stylesheet" href="/<?=smart_cache('example.css')?\>">
function smart_cache($file_name)
{
    $last_modified_timestamp = @filemtime(FILE_DIRECTORY_PATH . '/' . $file_name);
    // If a timestamp was found, then return file name along with query string with timestamp.
    if ($last_modified_timestamp) {
        return $file_name . '?v=' . $last_modified_timestamp;
        // Otherwise a timestamp was not found (file might have been deleted), so just return the file
        // name so we don't break any code.
    } else {
        return $file_name;
    }
}

// This function checks who is online in this site with last-seen status.
// If you don't store user_id in the session it will fall back to sessionusername.
function who_is_online($check_time = 50)
{
    // Staff in a customer's account ("Log in as User"): the customer is not here.
    if (!empty($_SESSION['software']['logged_in_as_different_user'])) {
        return;
    }

    // normalize check time (default 50 seconds)
    $ct = (int) $check_time;
    if ($ct <= 0) {
        $ct = 50;
    }

    if ((USER_LOGGED_IN) && (defined('DB_CONNECTED'))) {
        // Prefer session user id if available
        if (isset($_SESSION['sessionuserid']) && $_SESSION['sessionuserid'] !== '') {
            $user_id = (int) $_SESSION['sessionuserid'];
            // A time ahead of the database's clock is written over too; the
            // difference of the two would fail the query below zero, as the
            // column is unsigned.
            $query = "UPDATE user
                      SET user_online_timestamp = UNIX_TIMESTAMP()
                      WHERE user_id = ?
                        AND user_online_timestamp NOT BETWEEN UNIX_TIMESTAMP() - ? AND UNIX_TIMESTAMP()";
            db_q($query, array((string) $user_id, (int) $ct));
            return;
        }

        // Fallback to username if user_id not stored in session
        if (isset($_SESSION['sessionusername']) && $_SESSION['sessionusername'] !== '') {
            $username = (string) $_SESSION['sessionusername'];
            $query = "SELECT user_id, user_online_timestamp
                      FROM user
                      WHERE " . pg_email_address_sql('user_username', $username) . "
                      LIMIT 1";
            $result = db_q($query, array());
            if ($result && mysqli_num_rows($result) > 0) {
                $row = mysqli_fetch_assoc($result);
                $user_id = (int) $row['user_id'];
                $user_online_timestamp = (int) $row['user_online_timestamp'];
                if ((time() - $user_online_timestamp) > $ct) {
                    $update = "UPDATE user
                               SET user_online_timestamp = UNIX_TIMESTAMP()
                               WHERE user_id = ?";
                    db_q($update, array((string) $user_id));
                }
            }
        }
    }
}


/**
 * Create and store a notification record.
 *
 * This helper inserts a notification row into the "notifications" table using the
 * provided properties. The function expects a single associative array argument
 * ($properties) that declares the notification attributes. At minimum, the
 * 'action' and 'title' keys are required; other keys are optional.
 *
 * Behavior and side-effects:
 * - If 'user' is not provided and $_SESSION['sessionusername'] exists, that value
 *   will be used as the user.
 * - Numeric identifier values (product_id, order_id, form_id, comment_id) are
 *   normalized to integers when provided; empty strings are left as empty.
 * - The function binds the values through db_q() placeholders and inserts
 *   against db::$con. The notification row sets 'readed' = 0 and
 *   'timestamp' = UNIX_TIMESTAMP().
 * - Returns the inserted row ID on success or boolean false on failure.
 *
 * Expected keys in $properties (all keys optional except action and title):
 * - action (string)    : REQUIRED. Short action identifier (e.g. "new_order",
 *                        "software_update", "custom", etc.).
 * - title (string)     : REQUIRED. The notification title/content (may contain
 *                        HTML if appropriate).
 * - type (string)      : Optional. Notification type/level (default: "info").
 *                        Typical values: "info", "success", "warning", "error".
 * - product_id (int|string) : Optional. Product identifier (will be cast to int).
 * - form_id (int|string)    : Optional. Form identifier (will be cast to int).
 * - order_id (int|string)   : Optional. Order identifier (will be cast to int).
 * - order_total (string)    : Optional. Order total or amount (kept as string).
 * - comment_id (int|string) : Optional. Comment identifier (will be cast to int).
 * - user (string)           : Optional. Username or label for who triggered the notification.
 * - send_to (string)        : Optional. Optional recipient identifier or routing info.
 *
 * Return values:
 * - int  : The mysqli_insert_id for the newly created notification on success.
 * - false: If input validation fails (not an array, missing action/title) or
 *          if the database insert fails.
 *
 * Notes / Preconditions:
 * - The function relies on an available mysqli connection in db::$con and a
 *   global escape() helper for value escaping/quoting. Ensure these are loaded.
 * - The function does not throw exceptions; it returns false on error.
 *
 * Examples:
 *
 * create_notification(array(
 *     'action' => 'software_update',
 *     'type'   => 'success',
 *     'title'  => 'Update available',
 *     'user'   => 'Software'
 * ));
 *
 * create_notification(array(
 *     'action'      => 'new_order',
 *     'order_id'    => 1234,
 *     'order_total' => '$12.33',
 *     'type'        => 'success',
 *     'title'       => '#1123'
 * ));
 *
 * create_notification(array(
 *     'action'     => 'out_stock',
 *     'type'       => 'warning',
 *     'product_id' => 1234,
 *     'title'      => 'C1123 - Short Description'
 * ));
 *
 * create_notification(array(
 *     'action' => 'custom',
 *     'type'   => 'error',
 *     'title'  => 'Something went wrong'
 * ));
 *
 * @param array $properties Associative array of notification properties (see above).
 * @return int|false Inserted notification ID on success, or false on failure.
 */
function create_notification($properties)
{
    // Expected properties (all optional except action and title):
    // action, type, title, product_id, form_id, order_id, order_total, comment_id, user, send_to
    if (!is_array($properties)) {
        return false;
    }

    $action = isset($properties['action']) ? trim($properties['action']) : '';
    $type = isset($properties['type']) ? trim($properties['type']) : 'info';
    $title = isset($properties['title']) ? $properties['title'] : '';
    $product_id = isset($properties['product_id']) ? $properties['product_id'] : '';
    $order_id = isset($properties['order_id']) ? $properties['order_id'] : '';
    $form_id = isset($properties['form_id']) ? $properties['form_id'] : '';
    $order_total = isset($properties['order_total']) ? $properties['order_total'] : '';
    $comment_id = isset($properties['comment_id']) ? $properties['comment_id'] : '';
    $user = isset($properties['user']) ? $properties['user'] : '';
    $send_to = isset($properties['send_to']) ? $properties['send_to'] : '';

    // Use session username when user not provided
    if (empty($user) && isset($_SESSION['sessionusername'])) {
        $user = $_SESSION['sessionusername'];
    }

    // Require at least action and title
    if ($action === '' || $title === '') {
        return false;
    }

    // Normalize numeric IDs to integers when provided
    $product_id = ($product_id === '' ? '' : (int) $product_id);
    $order_id = ($order_id === '' ? '' : (int) $order_id);
    $form_id = ($form_id === '' ? '' : (int) $form_id);
    $comment_id = ($comment_id === '' ? '' : (int) $comment_id);

    // Prepare query (values bound through db_q())
    $query = "INSERT INTO notifications (
                action,
                type,
                title,
                product_id,
                form_id,
                order_id,
                comment_id,
                order_total,
                user,
                send_to,
                readed,
                timestamp
            ) VALUES (
                ?,
                ?,
                ?,
                ?,
                ?,
                ?,
                ?,
                ?,
                ?,
                ?,
                '0',
                UNIX_TIMESTAMP()
            )";

    $result = db_q($query, array((string) $action, (string) $type, (string) $title, (string) $product_id, (string) $form_id, (string) $order_id, (string) $comment_id, (string) $order_total, (string) $user, (string) $send_to));

    if ($result === false) {
        return false;
    }

    $notification_id = mysqli_insert_id(db::$con);

    // Queue a device notification for everybody allowed to see this one.
    //
    // An out-of-stock line and an available update are things to find when
    // the panel is next opened; a new order, a submitted form, a comment and a
    // customer's return are the ones somebody is waiting on. Nothing is sent
    // from here - this only writes the queue rows, because the request that
    // caused the notification may be a customer's checkout and must not wait
    // on a push service.
    if (($action == 'new_order') || ($action == 'form_submited') || ($action == 'new_comment') || ($action == 'order_return')) {

        include_once(PG_FUNCTIONS_DIR . '/includes/push.php');

        pg_push_enqueue_notification(array(
            'id'         => $notification_id,
            'action'     => $action,
            'comment_id' => $comment_id,
            'form_id'    => $form_id
        ));
    }

    return $notification_id;
}

/**
 * A text without the given letters at its ends, as trim() with a list, where
 * the list holds a letter of more than one byte ("·", "–", "’"). trim()
 * reads its list byte by byte and takes the last byte of another letter that
 * ends in one of them ("з", "р"), or the first of one that begins with it
 * ("£", "€"). A text that is not valid UTF-8 comes back as it is. Pure.
 *
 * @param string $text
 * @param string $letters each letter stands for itself, no ranges
 * @param string $ends    'both', 'start' or 'end'
 * @return string
 */
function pg_trim_letters($text, $letters, $ends = 'both')
{
    $text = (string) $text;
    $run = '[' . preg_quote((string) $letters, '/') . ']+';
    $patterns = array('start' => '/\A' . $run . '/u', 'end' => '/' . $run . '\z/u');
    $trimmed = preg_replace(isset($patterns[$ends]) ? $patterns[$ends] : array_values($patterns), '', $text);

    return is_string($trimmed) ? $trimmed : $text;
}

/**
 * Truncate a string to a specified length and optionally append a suffix (default "...").
 *
 * Safety and multibyte support:
 * - Casts inputs to expected types for safety.
 * - Uses mbstring functions when available (UTF-8).
 * - Falls back to single-byte functions when mbstring is not available (compatible with PHP 7.0+ and PHP 8+).
 *
 * Behavior:
 * - If $length <= 0 returns an empty string.
 * - If the original string length is <= $length returns the original string.
 * - If $dots length does not fit into $length, returns the first $length characters of $dots.
 *
 * Examples:
 *   truncate('A long text', 8) => 'A lo...'
 *   truncate('Short', 10)      => 'Short'
 *
 * @param string $string Text to truncate
 * @param int    $length Maximum length (including the dots)
 * @param string $dots   Suffix to append when truncated (default "...")
 * @return string Truncated or original text
 */
function truncate($string, $length, $dots = "...")
{
    // Type coercion for safety
    $string = (string) $string;
    $length = (int) $length;
    $dots = (string) $dots;

    if ($length <= 0) {
        return '';
    }

    // Use mbstring when available for multibyte-safe operations
    if (function_exists('mb_strlen') && function_exists('mb_substr')) {
        $encoding = 'UTF-8';
        $strLen = mb_strlen($string, $encoding);
        $dotsLen = mb_strlen($dots, $encoding);

        if ($strLen <= $length) {
            return $string;
        }

        $keep = $length - $dotsLen;

        if ($keep <= 0) {
            // If the dots themselves exceed the target length, return the first $length chars of dots
            return mb_substr($dots, 0, $length, $encoding);
        }

        return mb_substr($string, 0, $keep, $encoding) . $dots;
    }

    // Fallback when mbstring is not available (assumes single-byte encoding)
    $strLen = strlen($string);
    $dotsLen = strlen($dots);

    if ($strLen <= $length) {
        return $string;
    }

    $keep = $length - $dotsLen;

    if ($keep <= 0) {
        return substr($dots, 0, $length);
    }

    return substr($string, 0, $keep) . $dots;
}

/**
 * Get size of a directory (bytes). Uses SPL iterators, skips unreadable files.
 * Compatible with PHP 7.0+ and PHP 8.x (no type hints / return types).
 *
 * @param string $dir
 * @param bool   $follow_symlinks
 * @return int Bytes (cast to int; on 32-bit platforms very large dirs may overflow)
 */
function folderSize($dir, $follow_symlinks = false)
{
    $dir = rtrim((string) $dir, "/\\");
    if ($dir === '' || !is_dir($dir)) {
        return 0;
    }

    $size = 0.0; // use float to reduce risk of intermediate overflow on 32-bit

    // Base flags: skip dot entries
    $flags = FilesystemIterator::SKIP_DOTS;

    // Try to add FOLLOW_SYMLINKS if requested and the constant exists.
    // Use constant() with error suppression to remain compatible across PHP versions.
    if ($follow_symlinks) {
        $followConst = @constant('FilesystemIterator::FOLLOW_SYMLINKS');
        if ($followConst !== null && $followConst !== false) {
            $flags |= $followConst;
        }
    }

    try {
        $rdi = new RecursiveDirectoryIterator($dir, $flags);
        $it = new RecursiveIteratorIterator($rdi, RecursiveIteratorIterator::SELF_FIRST);

        foreach ($it as $file) {
            // Ensure we have an SplFileInfo-like object
            if (!($file instanceof SplFileInfo)) {
                continue;
            }

            // Only count regular files (skip directories, links themselves, etc.)
            if ($file->isFile()) {
                // Determine readability in a safe way (method may not exist on some custom objects)
                $readable = false;
                if (is_callable(array($file, 'isReadable'))) {
                    $readable = $file->isReadable();
                } else {
                    $pathname = $file->getPathname();
                    $readable = is_readable($pathname);
                }

                // Use getSize() when possible; suppress warnings and ensure integer cast
                $fileSize = 0;
                if ($readable) {
                    $tmp = @$file->getSize();
                    $fileSize = ($tmp === false || $tmp === null) ? 0 : (int) $tmp;
                }

                $size += (float) $fileSize;
            }
        }
    } catch (UnexpectedValueException $e) {
        // Directory not accessible (permissions, broken symlink, etc.)
        return 0;
    } catch (\Exception $e) {
        return 0;
    }

    // Return as int. On 32-bit this may overflow for very large totals.
    return (int) $size;
}

/**
 * Determine that URL exists or not.
 *
 * Compatible with PHP 7.1 - 8.6 Uses cURL when available, falls back to get_headers().
 *
 * @param string $url Absolute URL to check.
 * @return bool True if the resource exists (HTTP status 2xx or 3xx), false otherwise.
 */
function url_exists($url)
{
    if (empty($url)) {
        return false;
    }

    // Validate URL
    $url = filter_var($url, FILTER_VALIDATE_URL);
    if ($url === false) {
        return false;
    }

    // Prefer cURL if available
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        // Identify this installation on outgoing requests. Sent with no
        // User-Agent, a request looks like an anonymous client to the receiving
        // server's firewall and gets rejected — which is how Pinegrap ended up
        // blocking its own licence and update checks.
        curl_setopt($ch, CURLOPT_USERAGENT, function_exists('pinegrap_user_agent') ? pinegrap_user_agent() : 'Pinegrap');

        // Basic options: don't fetch body, return transfer, small timeouts
        $options = array(
            CURLOPT_NOBODY => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER => false,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 10,
            // Keep verification off to preserve prior behavior across environments.
            // If you want stricter TLS checks, set these to true/2.
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => 0,
        );

        // CURLOPT_FOLLOWLOCATION cannot be used when open_basedir is set.
        // Only set it when safe to do so.
        $openBaseDir = ini_get('open_basedir');
        if (empty($openBaseDir)) {
            $options[CURLOPT_FOLLOWLOCATION] = true;
            // Limit number of redirects to avoid infinite loops
            $options[CURLOPT_MAXREDIRS] = 5;
        }

        curl_setopt_array($ch, $options);

        // Execute
        $exec = @curl_exec($ch);

        // Get HTTP status code
        $httpCode = 0;
        if ($ch) {
            $httpCode = (int) @curl_getinfo($ch, CURLINFO_HTTP_CODE);
            unset($ch);
        }

        // Consider resource existing if status is 2xx or 3xx
        return ($httpCode >= 200 && $httpCode < 400);
    }

    // Fallback: get_headers (works without cURL)
    $headers = @get_headers($url);
    if ($headers === false || count($headers) === 0) {
        return false;
    }

    // First header contains the HTTP status line, e.g. "HTTP/1.1 200 OK"
    $statusLine = $headers[0];
    if (preg_match('#HTTP/\d+\.\d+\s+(\d+)#i', $statusLine, $m)) {
        $code = (int) $m[1];
        return ($code >= 200 && $code < 400);
    }

    return false;
}

// This function get mime type name from file extention
// example: get_mime_type('gif') returns that : image/gif
function get_mime_type($file_extention)
{
    // Generic binary type for extensions not listed below.
    $output = 'application/octet-stream';
    // files.type keeps the extension as it was uploaded ("JPG"), and a
    // caller may pass it with its dot.
    $file_extention = strtolower(ltrim(trim((string) $file_extention), '.'));

    require_once(__DIR__ . '/media_types.php');
    $media_types = pg_media_types();

    if (isset($media_types[$file_extention])) {
        return $media_types[$file_extention];
    }

    switch ($file_extention) {
        case 'jpeg':
        case 'jpg':
        case 'jpe':
            $output = 'image/jpeg';
            break;
        case 'gif':
            $output = 'image/gif';
            break;
        case 'tif':
        case 'tiff':
            $output = 'image/tiff';
            break;
        case 'psd':
            $output = 'image/vnd.adobe.photoshop';
            break;
        case 'webp':
            $output = 'image/webp';
            break;
        case 'svg':
        case 'svgz':
            $output = 'image/svg+xml';
            break;
        case 'bmp':
            $output = 'image/bmp';
            break;
        case 'ico':
            $output = 'image/x-icon';
            break;
        case 'png':
            $output = 'image/png';
            break;
        case 'pdf':
            $output = 'application/pdf';
            break;
    }
    return $output;
}

// Detect mime type from file path using mime_content_type, finfo, or fallback
function detect_mime_type($file_path)
{
    // mime_content_type() answers false for a file it cannot read or name;
    // the extension below is still a better answer than false.
    if (function_exists('mime_content_type')) {
        $mime = @mime_content_type($file_path);
        if (is_string($mime) && ($mime !== '')) {
            return $mime;
        }
    }

    if (function_exists('finfo_open')) {
        $const = defined('FILEINFO_MIME_TYPE') ? FILEINFO_MIME_TYPE : FILEINFO_NONE;
        $finfo = @finfo_open($const);
        if ($finfo) {
            $mime = finfo_file($finfo, $file_path);
            unset($finfo);
            if ($mime !== false) {
                return $mime;
            }
        }
    }

    // Fallback: guess by extension
    $ext = strtolower(pathinfo($file_path, PATHINFO_EXTENSION));
    $map = [
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'gif' => 'image/gif',
        'webp' => 'image/webp'
    ];
    return $map[$ext] ?? 'application/octet-stream';
}

/**
 * Get a short version string derived from VERSION constant.
 *
 * Improvements for PHP 7.1 - 8.6 compatibility:
 * - Accepts VERSION values like "1.2.3", "v1.2", "12", "SETUP" and preserves fallback behavior.
 * - Safely handles non-numeric versions (falls back to last 2 chars of the major segment).
 * - Uses mb_substr when available to be multibyte-safe.
 * - Defensive casts and sanitization to avoid warnings on older PHP builds.
 *
 * Returns either "XX.Y" (major last 2 digits + dot + minor) or "XX" (major last 2 digits or full major).
 */
function get_short_version()
{
    if (!defined('VERSION')) {
        define('VERSION', 'SETUP');
    }

    return pg_short_version(VERSION);
}

/**
 * The short form of a version, as get_short_version() describes it, for a
 * value given rather than read: "26.11" for "2026.11.0". The installer
 * defines VERSION as true, which names no version: anything but a string or
 * a number answers '', so a title goes without a version instead of printing
 * true as "1".
 *
 * @param mixed $version
 * @return string
 */
function pg_short_version($version)
{
    if (!is_string($version) && !is_int($version) && !is_float($version)) {
        return '';
    }

    // Ensure we are working with a string
    $version = (string) $version;

    // Helper: multibyte-safe substr wrapper
    $sub = function ($str, $start, $length = null) {
        if (function_exists('mb_substr')) {
            if ($length === null) {
                return mb_substr($str, $start);
            }
            return mb_substr($str, $start, $length);
        }
        if ($length === null) {
            return substr($str, $start);
        }
        return substr($str, $start, $length);
    };

    // Trim and remove any leading non-digit characters (e.g. leading "v")
    $version_trimmed = trim($version);
    $version_trimmed = preg_replace('/^[^\d]*/', '', $version_trimmed);

    // If trimming removed everything (e.g. "SETUP"), fall back to original
    if ($version_trimmed === '') {
        $version_trimmed = $version;
    }

    $parts = explode('.', $version_trimmed);
    $major_raw = isset($parts[0]) ? (string) $parts[0] : '';
    $minor_raw = isset($parts[1]) ? (string) $parts[1] : null;

    // Try to extract digits from major; if none, we'll use the raw major string later
    $major_digits = preg_replace('/\D+/', '', $major_raw);

    if ($major_digits === '') {
        // no numeric digits found, use last 2 chars of raw major (mimics original behavior)
        $major_short = $sub($major_raw, max(0, strlen($major_raw) - 2));
    } else {
        // use last two digits if available
        $major_short = (strlen($major_digits) > 2) ? $sub($major_digits, -2) : $major_digits;
    }

    if ($minor_raw !== null && $minor_raw !== '') {
        // sanitize minor to remove non-digits but keep a fallback to raw minor
        $minor_digits = preg_replace('/\D+/', '', $minor_raw);
        $minor_output = ($minor_digits === '') ? $minor_raw : $minor_digits;
        return $major_short . '.' . $minor_output;
    }

    return $major_short;
}

// Writing data/config.php. The installation builds the whole file
// (pg_config_install_content()); the settings screens that rewrite it in
// place (smtp_settings.php, private_label.php) edit define() lines.
//
// The patterns avoid the /s modifier and a lazy '(.*?)'. A hand-edited config
// file mixes LF and CRLF line endings; a lazy value match followed by a
// mandatory "\r\n" runs past an LF-terminated line and swallows every define
// up to the next CRLF one. Here the value class stops at the first unescaped
// quote and never crosses a line break, and the trailing line ending is
// optional, so a match is always confined to the key's own line.
function pg_config_define_value_pattern() {
    // A single-quoted PHP string literal: no bare quote, no line break,
    // backslash escapes allowed (update_config_define() writes \' for quotes).
    return "'(?:[^'\\\\\r\n]|\\\\.)*'";
}

// $value as a single-quoted PHP string that reads back byte for byte. Between
// single quotes only the backslash and the quote are special; everything else
// - a closing tag, "$", a line break - is literal there. Written as it is, a
// quote ended the string early and a trailing backslash escaped the closing
// quote: either way config.php stopped parsing and the whole site went down.
function pg_config_php_string($value) {
    return "'" . addcslashes((string) $value, "\\'") . "'";
}

// One define() line of data/config.php with a string value. $key is a
// constant name from the code, never user input.
function pg_config_define_line($key, $value) {
    return "define('" . $key . "', " . pg_config_php_string($value) . ");";
}

// Adds $line to the text of data/config.php: before the closing tag at the
// end of the file, or after its last line when it has none.
//
// Only the tag at the very end is used. A value may itself hold the two
// characters of a closing tag (a password can), and a str_replace() over every
// occurrence cut the new line into that string. A closing tag followed by
// nothing but white space is always the real one: a string still open there
// would leave the file unparseable anyway.
//
// Text that does not start as PHP (empty after a failed read, or not a config
// file at all) is returned unchanged, so a caller never turns it into a file
// that prints its defines.
function pg_config_insert_line($content, $line) {
    $content = (string) $content;

    if (preg_match('/\?>\s*\z/', $content, $match, PREG_OFFSET_CAPTURE)) {
        $offset = $match[0][1];

        return substr($content, 0, $offset) . $line . "\r\n" . substr($content, $offset);
    }

    if (strpos(ltrim($content), '<?php') !== 0) {
        return $content;
    }

    if (substr($content, -1) !== "\n") {
        $content .= "\r\n";
    }

    return $content . $line . "\r\n";
}

// The text of the data/config.php a new installation writes, and a
// reinstallation writes over the old one.
//
// $field_value is called with a field name of the installation form and
// returns its value: install/index.php reads the screen's form, and
// includes/install_cli.php fills in the same fields from the command line.
// Every value goes into the file through pg_config_php_string(), exactly as
// the installer used it to connect, so a database or SMTP password with a
// quote, a backslash or a closing tag in it is read back as it was typed. The
// optional settings are written only when the form has a value for them; the
// switches are real booleans, since the string 'false' would count as true.
//
// $encryption_key is the new ENCRYPTION_KEY (generate_encryption_key()).
function pg_config_install_content($field_value, $encryption_key) {
    $value = function ($name) use ($field_value) {
        $found = call_user_func($field_value, $name);

        return is_scalar($found) ? (string) $found : '';
    };

    $lines = array(
        '<?php',
        '// Prevent direct access',
        'if (php_sapi_name() !== "cli" && basename(__FILE__) === basename($_SERVER["SCRIPT_FILENAME"])) {',
        '    http_response_code(403);',
        '    exit("Forbidden");',
        '}',
        pg_config_define_line('DB_HOST', $value('db_host')),
        pg_config_define_line('DB_USERNAME', $value('db_username')),
        pg_config_define_line('DB_PASSWORD', $value('db_password')),
        pg_config_define_line('DB_DATABASE', $value('db_database')),
        pg_config_define_line('ENCRYPTION_KEY', $encryption_key) . ' // DO NOT MODIFY OR SHARE',
        '// Automated upgrade from a cron job over the web: install/index.php?automated_upgrade=true&secret=<this value>',
        '// Optional. Undefined or shorter than 16 characters means the key path is closed; php from the command line never needs it.',
        "// define('AUTOMATED_UPGRADE_SECRET', 'change-this-to-a-long-random-string');",
        "define('DYNAMIC_REGIONS', true);",
        "define('PHP_REGIONS', true);",
    );

    $optional = array(
        'default_software_language' => 'DEFAULT_SOFTWARE_LANGUAGE',
        'system_smtp_hostname' => 'SYSTEM_SMTP_HOSTNAME',
        'system_smtp_port' => 'SYSTEM_SMTP_PORT',
        'system_smtp_username' => 'SYSTEM_SMTP_USERNAME',
        'system_smtp_password' => 'SYSTEM_SMTP_PASSWORD',
        'logo_url' => 'LOGO_URL',
    );

    foreach ($optional as $field => $constant) {
        if ($value($field) !== '') {
            $lines[] = pg_config_define_line($constant, $value($field));
        }
    }

    if ($value('software_update_check') !== '') {
        $lines[] = "define('SOFTWARE_UPDATE_CHECK', " . (($value('software_update_check') === 'true') ? 'true' : 'false') . ");";
    }

    if ($value('email_campaign_job') === 'true') {
        $lines[] = "define('EMAIL_CAMPAIGN_JOB', true);";
    }

    $campaign = array(
        'campaign_smtp_hostname' => 'CAMPAIGN_SMTP_HOSTNAME',
        'campaign_smtp_number_of_emails' => 'EMAIL_CAMPAIGN_JOB_NUMBER_OF_EMAILS',
        'campaign_smtp_port' => 'CAMPAIGN_SMTP_PORT',
        'campaign_smtp_username' => 'CAMPAIGN_SMTP_USERNAME',
        'campaign_smtp_password' => 'CAMPAIGN_SMTP_PASSWORD',
    );

    foreach ($campaign as $field => $constant) {
        if ($value($field) !== '') {
            $lines[] = pg_config_define_line($constant, $value($field));
        }
    }

    // The settings screens and the CA bundle repair add their lines before
    // this tag (pg_config_insert_line()).
    $lines[] = '?>';

    return implode("\n", $lines);
}

// Update or insert a define() line
function update_config_define($content, $key, $value, $type = 'string') {
    $safe_key = preg_quote($key, '/');

    if ($type === 'boolean') {
        $bool_val = ($value === 'true' || $value === true || $value === '1') ? 'true' : 'false';
        // Always remove any malformed string-quoted boolean defines first (e.g. define('KEY', 'false'))
        $content = preg_replace(
            "/[ \t]*define\s*\(\s*'" . $safe_key . "'\s*,\s*'(?:true|false)'\s*\);\r?\n?/i",
            '',
            $content
        );
        // Now update existing proper boolean define, or append a new one
        if (preg_match("/define\s*\(\s*'" . $safe_key . "'\s*,\s*(?:true|false)\s*\);/i", $content)) {
            return preg_replace(
                "/define\s*\(\s*'" . $safe_key . "'\s*,\s*(?:true|false)\s*\);/i",
                "define('" . $key . "', " . $bool_val . ");",
                $content
            );
        }
        return pg_config_insert_line($content, "define('" . $key . "', " . $bool_val . ");");
    }

    $define = pg_config_define_line($key, $value);
    $line = "/define\s*\(\s*'" . $safe_key . "'\s*,\s*" . pg_config_define_value_pattern() . "\s*\);/i";
    if (preg_match($line, $content)) {
        // The replacement is user data, so "$1" and "\\" in it must stay
        // literal rather than being read as back-references.
        return preg_replace($line, addcslashes($define, '\\$'), $content);
    }
    return pg_config_insert_line($content, $define);
}

// Replace data/config.php with $content.
//
// The text goes to a sibling temp file first and is renamed over the original,
// so a request that includes config.php while a save is in progress never sees
// a truncated or empty file. Empty content is refused: every caller builds the
// new text from a read of the current file, and a failed read must not become
// an empty config. When the data directory itself is not writable but the file
// is (the documented 777-on-the-file setup), the write falls back to in place
// (pg_file_write_in_place(), which keeps the old text on a full disk).
// Returns true when config.php holds the new content.
//
// A successful write asks OPcache to forget the file (pg_opcache_forget()):
// without it the next request includes the cached config.php of before the
// write for up to opcache.revalidate_freq seconds (never, with
// validate_timestamps off), draws the old values, and a save made from that
// screen writes them back over the new ones. $path is for the tests.
function pg_write_config_file($content, $path = null) {
    if (!is_string($content) || (trim($content) === '')) {
        return false;
    }

    $path = ($path === null) ? CONFIG_FILE_PATH : (string) $path;
    $length = strlen($content);
    $temp = dirname($path) . '/config.' . uniqid('tmp') . '.php';

    if (@file_put_contents($temp, $content, LOCK_EX) === $length) {
        // Keep the mode the operator gave config.php; the temp file was
        // created with the default umask.
        $mode = @fileperms($path);
        if ($mode !== false) {
            function_exists('chmod') && @chmod($temp, $mode & 0777);
        }
        if (@rename($temp, $path)) {
            pg_opcache_forget($path);
            return true;
        }
    }
    @unlink($temp);

    if (!pg_file_write_in_place($path, $content)) {
        return false;
    }

    pg_opcache_forget($path);

    return true;
}

// Writes the whole text to an open file. False when only a part of it fitted:
// fwrite() answers the number of bytes it wrote then, not false, so comparing
// with false alone takes a cut-off file for a whole one.
function pg_stream_write_all($handle, $text) {
    $text = (string) $text;

    return ($text === '') || (@fwrite($handle, $text) === strlen($text));
}

// Puts $content into the file at $path without replacing the file itself, for
// one PHP may write in a folder it may not (config.php, the server rules):
// owner, permissions and links stay. Returns false with the stored text as it
// was when the new one does not fit: the room a longer text needs is taken at
// the end of the file first, and only then is the old text written over, where
// file_put_contents() empties the file before it knows. A new file that does
// not fit is removed.
function pg_file_write_in_place($path, $content) {
    $path = (string) $path;
    $content = (string) $content;
    $existed = file_exists($path);
    $old = $existed ? @file_get_contents($path) : '';

    if ($old === false) {
        return false;
    }

    $handle = @fopen($path, 'c+b');

    if ($handle === false) {
        return false;
    }

    @flock($handle, LOCK_EX);
    $length = strlen($content);
    $old_length = strlen($old);

    fseek($handle, $old_length);
    $written = pg_stream_write_all($handle, str_repeat(' ', max(0, $length - $old_length)));

    if ($written) {
        rewind($handle);
        $written = pg_stream_write_all($handle, $content);

        if (!$written) {
            rewind($handle);
            pg_stream_write_all($handle, $old);
        }
    }

    $written = ftruncate($handle, $written ? $length : $old_length) && $written;
    $written = @fclose($handle) && $written;
    clearstatcache(true, $path);

    if (!$written && !$existed) {
        @unlink($path);
    }

    return $written;
}

// Copies a file to a name nothing has yet. A copy that did not fit is removed:
// left behind it would hold the name, with no record that owns it.
function pg_file_copy_new($source, $destination) {
    $existed = file_exists($destination);

    if (@copy($source, $destination)) {
        return true;
    }

    if (!$existed) {
        @unlink($destination);
    }

    return false;
}

// Tell OPcache a PHP file the software rewrote has changed, so the next
// request compiles it again instead of serving the cached copy until
// opcache.revalidate_freq passes. Optional: a host may disable the function
// or limit it with opcache.restrict_api (a warning, silenced here).
//
// Called with a second argument, it sets what is called instead (a callable)
// or puts the real call back (false); the tests use it.
// Returns true when OPcache dropped the file.
function pg_opcache_forget($path, $replace = null) {
    static $instead = null;

    if ($replace !== null) {
        $instead = is_callable($replace) ? $replace : null;
        return false;
    }

    if ($instead !== null) {
        return (bool) call_user_func($instead, (string) $path);
    }

    if (!function_exists('opcache_invalidate')) {
        return false;
    }

    return (bool) @opcache_invalidate((string) $path, true);
}

// Remove a define() line entirely (called when value is empty)
function remove_config_define($content, $key, $type = 'string') {
    $safe_key = preg_quote($key, '/');
    if ($type === 'boolean') {
        // Remove proper boolean define
        $content = preg_replace(
            "/[ \t]*define\s*\(\s*'" . $safe_key . "'\s*,\s*(?:true|false)\s*\);\r?\n?/i",
            '',
            $content
        );
        // Also remove malformed string-quoted boolean define
        $content = preg_replace(
            "/[ \t]*define\s*\(\s*'" . $safe_key . "'\s*,\s*'(?:true|false)'\s*\);\r?\n?/i",
            '',
            $content
        );
        return $content;
    }
    return preg_replace(
        "/[ \t]*define\s*\(\s*'" . $safe_key . "'\s*,\s*" . pg_config_define_value_pattern() . "\s*\);\r?\n?/i",
        '',
        $content
    );
}

// A text field of a settings form as it goes into data/config.php: as typed,
// minus control characters and the white space around it. A text box never
// sends a control character; one in a forged request would put a line break
// inside the define, where pg_config_define_value_pattern() no longer finds
// it and the next save adds a second line. A list or a missing field is ''.
function pg_config_form_value($value) {
    if (!is_string($value)) {
        return '';
    }

    return trim(preg_replace('/[\x00-\x1F\x7F]/', '', $value));
}

// The settings of the private label screen (private_label.php): form field
// => the data/config.php constant it is saved as.
function pg_private_label_config_keys() {
    $keys = array(
        'logo_url' => 'LOGO_URL',
        'control_panel_stylesheet_url' => 'CONTROL_PANEL_STYLESHEET_URL',
    );

    for ($i = 1; $i <= 5; $i++) {
        $keys['footer_link_' . $i . '_label'] = 'FOOTER_LINK_' . $i . '_LABEL';
        $keys['footer_link_' . $i . '_url'] = 'FOOTER_LINK_' . $i . '_URL';
    }

    return $keys;
}

// What a save of the private label fields wrote to data/config.php, field =>
// value, for the pane drawn after it in the same request: the constants
// still hold what config.php said when the request began, and a pane drawn
// from them shows the old values, which its next save writes back. A call
// with $values keeps them; one without reads them, null before any save.
function pg_private_label_saved_values($values = null) {
    static $saved = null;

    if ($values !== null) {
        $saved = $values;
    }

    return $saved;
}

// The five footer links of private label branding in the order they are
// saved. $values holds footer_link_<n>_label / _url (n 1 to 5) in row order,
// as Site Settings › Appearance posts them; $action is a row's menu button,
// "up:<n>", "down:<n>" or "remove:<n>", naming the row as posted. A link that
// holds neither a label nor an address is no link: the ones under it move up,
// so a link removed or emptied in its drawer leaves no gap. Returns all ten
// fields, the links first and '' after them. Pure.
function pg_private_label_links_order($values, $action = '') {
    $links = array();

    for ($n = 1; $n <= 5; $n++) {
        $label = isset($values['footer_link_' . $n . '_label']) && is_string($values['footer_link_' . $n . '_label']) ? $values['footer_link_' . $n . '_label'] : '';
        $url = isset($values['footer_link_' . $n . '_url']) && is_string($values['footer_link_' . $n . '_url']) ? $values['footer_link_' . $n . '_url'] : '';

        if ((trim($label) !== '') || (trim($url) !== '')) {
            $links[$n] = array($label, $url);
        }
    }

    $rows = array_keys($links);
    $links = array_values($links);

    if (is_string($action) && preg_match('/^(up|down|remove):([1-5])$/', $action, $match)) {
        $at = array_search((int) $match[2], $rows, true);

        if ($at !== false) {
            if ($match[1] === 'remove') {
                array_splice($links, $at, 1);
            } else {
                $to = ($match[1] === 'up') ? $at - 1 : $at + 1;

                if (isset($links[$to])) {
                    $moved = $links[$to];
                    $links[$to] = $links[$at];
                    $links[$at] = $moved;
                }
            }
        }
    }

    $order = array();

    for ($n = 1; $n <= 5; $n++) {
        $order['footer_link_' . $n . '_label'] = isset($links[$n - 1]) ? $links[$n - 1][0] : '';
        $order['footer_link_' . $n . '_url'] = isset($links[$n - 1]) ? $links[$n - 1][1] : '';
    }

    return $order;
}

// The text of data/config.php after the private label screen is saved.
//
// $posted holds the form (field => value), $current what each constant holds
// now (constant => value, null when it is not defined; for LOGO_URL and
// CONTROL_PANEL_STYLESHEET_URL init.php's default when config.php names
// none). With $enabled false every private label define is removed.
//
// A value is stored as typed: update_config_define() escapes quotes and
// backslashes, so an address or a label with an apostrophe reads back as it
// was. An empty value removes the define, so the default logo and stylesheet
// or no link apply. A value the constant already holds leaves the file
// alone: a line written by hand in another form (double quotes) is not
// matched by the writer, which would add a second define for it.
function pg_private_label_config_content($content, $enabled, $posted, $current) {
    $content = (string) $content;

    foreach (pg_private_label_config_keys() as $field => $constant) {
        if (!$enabled) {
            $content = remove_config_define($content, $constant);
            continue;
        }

        $value = pg_config_form_value(isset($posted[$field]) ? $posted[$field] : '');
        $now = isset($current[$constant]) ? (string) $current[$constant] : null;

        if ($now === $value) {
            continue;
        }

        $content = ($value === '')
            ? remove_config_define($content, $constant)
            : update_config_define($content, $constant, $value);
    }

    return $content;
}


// Hosted mode: the site runs on a shared hosting account next to other
// sites that belong to other people. Everything that would run PHP written
// in the control panel stays closed, as do the tools that change the
// software itself, whatever the site's own settings say. PG_HOSTED is
// written to data/config.php by the provisioning tool; no screen of the
// control panel writes it.
function pg_hosted() {
    return (defined('PG_HOSTED') && (PG_HOSTED === true)) || pg_demo();
}

// Demo mode: a public demonstration site whose data is restored on a
// schedule. It is a hosted site as well, and it sends no e-mail.
function pg_demo() {
    return defined('PG_DEMO') && (PG_DEMO === true);
}

// Makes a key with openssl_pkey_new(). OpenSSL reads a configuration file
// before it makes a key, and on a server where none is installed (Windows
// unless someone put one there, or a host whose OPENSSL_CONF points at a path
// that has since gone) the call fails with "configuration file routines: no
// such file" whatever the arguments. The file shipped in includes/ is the
// fallback, so the second attempt is worth making before giving up. Returns
// the key and the arguments that made it, to be passed on to
// openssl_pkey_export(), which reads the same file; false when no key could
// be made.
function pg_openssl_key_new($arguments)
{
    if (!function_exists('openssl_pkey_new')) {
        return false;
    }

    $key = @openssl_pkey_new($arguments);

    if (!$key) {
        $configuration = PG_FUNCTIONS_DIR . '/includes/openssl.cnf';

        if (file_exists($configuration)) {
            $arguments['config'] = $configuration;
            $key = @openssl_pkey_new($arguments);
        }
    }

    if (!$key) {
        return false;
    }

    return array('key' => $key, 'arguments' => $arguments);
}
