<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// Database availability guard: a circuit breaker in front of mysqli_connect().
//
// Measured on a live site (2026-08-31): a bot flooded forgot_password.php,
// which holds its database connection across an SMTP send. max_user_connections
// filled, and from then on EVERY request died inside db_connect() -- including
// the administrator's own panel. The firewall could not intervene because it
// runs 512 lines after the connection is opened, so the site's defences became
// unreachable at exactly the moment they were needed.
//
// Two things made it worse rather than self-limiting:
//
//   1. Every new request still attempted a connection. A saturated server
//      spends work rejecting connections too, so the pool could not drain
//      while traffic continued.
//   2. mysqli throws by default since PHP 8.1 and db_connect() did not catch
//      it, so each request wrote a full uncaught-exception stack trace to the
//      error log -- tens of megabytes an hour, on hosting with a disk quota.
//
// This file is deliberately standalone: no database, no functions.php, no
// session. router.php loads it without functions.php at all, which is the same
// constraint waf.php and get_file.php work under. It opens the connection
// itself (pg_db_guard_connect()) but never depends on one being open.

if (!defined('PG_DB_GUARD_LOADED')) {

    define('PG_DB_GUARD_LOADED', true);

    /**
     * Directory holding the breaker's state files.
     *
     * data/temp already holds every other cache this software keeps and is
     * writable wherever the software works at all.
     * $GLOBALS['pg_db_guard_dir'] points it elsewhere (the unit tests use a
     * temporary directory).
     */
    function pg_db_guard_dir()
    {
        if (!empty($GLOBALS['pg_db_guard_dir']) && is_string($GLOBALS['pg_db_guard_dir'])) {
            return $GLOBALS['pg_db_guard_dir'];
        }

        return dirname(dirname(__FILE__)) . '/data/temp';
    }

    /**
     * How long a tripped breaker keeps failing fast, in seconds.
     *
     * Short by design. The window only has to outlast the burst that filled
     * the pool; anything longer keeps the site down after the database has
     * recovered. The breaker expires on its own, so a stuck state file can
     * never lock a site out permanently.
     */
    function pg_db_guard_window()
    {
        $seconds = defined('DB_UNAVAILABLE_BACKOFF') ? (int) DB_UNAVAILABLE_BACKOFF : 30;

        if ($seconds < 5) {
            $seconds = 5;
        }

        if ($seconds > 300) {
            $seconds = 300;
        }

        return $seconds;
    }

    /**
     * Age of the breaker file in seconds, or false when it is not set.
     *
     * Read once per request. The result is reused by the success path so a
     * healthy request costs exactly one stat() rather than two.
     */
    function pg_db_guard_tripped_at($recheck = false)
    {
        static $cached = null;

        if ($cached !== null && !$recheck) {
            return $cached;
        }

        $cached = false;
        $file = pg_db_guard_dir() . '/db_unavailable';

        if (@is_file($file)) {
            $mtime = @filemtime($file);

            if ($mtime) {
                $cached = (int) $mtime;
            }
        }

        return $cached;
    }

    /**
     * How often, while the breaker is open, one request is let through to
     * test the database, in seconds.
     *
     * Without it a single failed connection held every visitor on the 503
     * page for the whole window, even when the database was answering again
     * a moment later. One connection attempt every few seconds is nothing a
     * saturated server would notice, and after a transient failure it brings
     * the site back within seconds instead of at the end of the window.
     * Never longer than the window itself.
     */
    function pg_db_guard_probe_interval()
    {
        return min(3, pg_db_guard_window());
    }

    /**
     * When the current outage began and the error that opened it, as
     * array(start, errno), or false when the breaker is not set.
     *
     * The breaker file's mtime is the LAST failure: the window is measured
     * from it, and every failed probe moves it forward. The start of the
     * outage is written inside the file instead, so the reference on the 503
     * page and the duration in the recovery row cover the whole outage
     * rather than the few seconds since the last probe.
     *
     * Only read while the breaker is set, so a healthy request never opens
     * the file. A file without readable content - left by an older copy of
     * this code, or by a write that failed - falls back to its mtime.
     */
    function pg_db_guard_outage($recheck = false)
    {
        static $cached = null;

        if ($cached !== null && !$recheck) {
            return $cached;
        }

        $cached = false;
        $tripped = pg_db_guard_tripped_at();

        if ($tripped === false) {
            return $cached;
        }

        $start = $tripped;
        $errno = 0;
        $raw = @file_get_contents(pg_db_guard_dir() . '/db_unavailable');

        // The trailing newline is part of the pattern on purpose: it is the
        // last byte written, so a read that raced the write cannot match.
        if (is_string($raw) && preg_match('/^(\d+) (\d+)\n/', $raw, $match)) {

            // A start later than the last failure is not believable.
            if ((int) $match[1] > 0 && (int) $match[1] <= $tripped) {
                $start = (int) $match[1];
            }

            $errno = (int) $match[2];
        }

        $cached = array($start, $errno);

        return $cached;
    }

    /**
     * A reference an operator can quote, the same one for the whole outage.
     *
     * Anchored to the start of the outage rather than the request (see
     * pg_db_guard_outage()), so every 503 served during one outage carries
     * the same code and pg_db_guard_log_recovery() can stamp that same code
     * on the firewall row it writes when the site comes back. That is the
     * whole point: the person who saw the page and the operator reading the
     * log are looking at one string. Twelve hex digits to match the
     * firewall's own reference shape.
     *
     * Falls back to a window-sized time bucket when there is no trip file (the
     * page should never be blank of a reference), which still groups the burst
     * of requests around one moment under one code.
     */
    function pg_db_guard_reference($tripped = null)
    {
        if ($tripped === null) {
            $outage = pg_db_guard_outage();
            $tripped = $outage ? $outage[0] : false;
        }

        if (!$tripped) {
            $tripped = time() - (time() % max(1, pg_db_guard_window()));
        }

        return strtoupper(substr(md5('pg-db-guard|' . (int) $tripped), 0, 12));
    }

    /**
     * True while the breaker is open and the connection should not be tried.
     */
    function pg_db_guard_is_open()
    {
        $tripped = pg_db_guard_tripped_at();

        if ($tripped === false) {
            return false;
        }

        // A timestamp in the future means someone's clock moved; treat it as
        // expired rather than trusting it, so the site cannot be held down by
        // a bad mtime.
        if ($tripped > time()) {
            return false;
        }

        return (($tripped + pg_db_guard_window()) > time());
    }

    /**
     * Open the breaker.
     *
     * Every failure is silent: if data/temp is not writable the breaker simply
     * does not engage and the request behaves as it did before this file
     * existed. A guard that could itself throw would be worse than no guard.
     */
    function pg_db_guard_trip($errno = 0)
    {
        $dir = pg_db_guard_dir();

        if (!@is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }

        $start = time();
        $errno = (int) $errno;

        // A failed probe re-trips a breaker that is already open. That is the
        // same outage continuing, so it keeps its start and the error that
        // opened it; only a trip on a closed or expired breaker begins a new
        // one.
        if (pg_db_guard_is_open()) {
            $outage = pg_db_guard_outage();

            if ($outage) {
                $start = $outage[0];
                $errno = $outage[1] ? $outage[1] : $errno;
            }
        }

        $file = $dir . '/db_unavailable';

        // The mtime this write sets is what the window is measured from; the
        // content only feeds the reference and the recovery row. If the write
        // fails, touch() still opens the breaker, which is the part that
        // matters.
        if (@file_put_contents($file, $start . ' ' . $errno . "\n") === false) {
            @touch($file);
        }

        // The request stat()ed this file in pg_db_guard_check(); PHP keeps
        // that answer, so without this the re-read below saw the old mtime.
        clearstatcache(true, $file);

        pg_db_guard_tripped_at(true);
        pg_db_guard_outage(true);
    }

    /**
     * Close the breaker after a successful connection.
     *
     * Only called when the cached stat says a file is actually there, so a
     * healthy request never pays for an unlink() syscall.
     */
    function pg_db_guard_clear()
    {
        $tripped = pg_db_guard_tripped_at();

        if ($tripped === false) {
            return;
        }

        // Read before the file goes: the outage's start and error live in it.
        $outage = pg_db_guard_outage();
        $file = pg_db_guard_dir() . '/db_unavailable';

        @unlink($file);
        @unlink(pg_db_guard_dir() . '/db_unavailable_probe');
        clearstatcache(true, $file);
        $removed = !@is_file($file);

        pg_db_guard_tripped_at(true);
        pg_db_guard_outage(true);

        // A file this request cannot remove (written by a cron run under
        // another user, a folder made read-only) is still there on the next
        // request: marking a recovery here wrote a firewall row on every
        // healthy request for as long as it stayed. The error log says why,
        // once a minute.
        if (!$removed) {
            pg_db_guard_log('the database breaker file data/temp/db_unavailable cannot be removed; check the folder\'s owner and permissions');
            return;
        }

        $start = $outage ? (int) $outage[0] : (int) $tripped;
        $errno = $outage ? (int) $outage[1] : 0;

        // Leave a mark for the recovery notice below. The breaker itself runs
        // where nothing can be written to the database - by definition - so
        // the only moment an outage can be recorded is the first request that
        // gets a connection back.
        $GLOBALS['pg_db_guard_recovered_from'] = array($start, $errno,
            pg_db_guard_outage_seconds($start, (int) $tripped, time(), pg_db_guard_window()));
    }

    /**
     * How long an outage lasted, for the recovery row.
     *
     * While the breaker is still open the request that clears it is a probe
     * that found the database back, so the outage ran until now. Once the
     * window had run out with no request arriving, the database may have been
     * back for hours: the first visitor of the morning reported a one-second
     * blip at night as an eight-hour outage. The last failure is then the
     * last moment it is known to have been down.
     *
     * @param int $start        the outage's start
     * @param int $last_failure the breaker file's mtime
     * @param int $now          the current Unix time
     * @param int $window       pg_db_guard_window()
     * @return int seconds, at least 1
     */
    function pg_db_guard_outage_seconds($start, $last_failure, $now, $window)
    {
        $start = (int) $start;
        $last_failure = (int) $last_failure;
        $now = (int) $now;

        // A last failure in the future is a clock that moved: not believed.
        if ($last_failure > $now) {
            $end = $now;
        } elseif (($last_failure + (int) $window) > $now) {
            $end = $now;
        } else {
            $end = $last_failure;
        }

        return max(1, $end - $start);
    }

    /**
     * Record a finished outage in the firewall log.
     *
     * The incident this file exists for produced no firewall event whatsoever:
     * the operator discovered days of downtime by opening the PHP error log on
     * a hunch. An outage that leaves no trace on the screen the operator
     * actually watches will be found the same way next time.
     *
     * Called from db_connect() on the first successful connection after a trip,
     * which is the earliest point a row can be written at all.
     */
    function pg_db_guard_log_recovery()
    {
        if (empty($GLOBALS['pg_db_guard_recovered_from'])) {
            return;
        }

        $recovered = (array) $GLOBALS['pg_db_guard_recovered_from'];
        unset($GLOBALS['pg_db_guard_recovered_from']);

        if (!function_exists('waf_log_event')) {
            return;
        }

        $tripped = isset($recovered[0]) ? (int) $recovered[0] : time();
        $errno = isset($recovered[1]) ? (int) $recovered[1] : 0;

        $seconds = isset($recovered[2]) ? max(1, (int) $recovered[2]) : max(1, time() - $tripped);

        // The same reference the 503 pages showed for this outage, so the row
        // an operator finds here is the one the person on the page can quote.
        $reference = pg_db_guard_reference($tripped);

        // Logged as an observation, never as a block: no visitor did anything
        // wrong here, and scoring it would let a database outage auto-ban the
        // first person who happened to arrive as the site came back.
        waf_log_event('log', 'db-unavailable', 'system', 0, 'database',
            pg_db_guard_error_label($errno) . ', ' . $seconds . 's [ref: ' . $reference . ']');
    }

    /**
     * A short description of the error that opened the breaker, for the log.
     *
     * The row used to read "connections exhausted" whatever had happened, so
     * a server that refused a single TCP connection was reported as a
     * database out of capacity. The error number is the only thing that
     * tells a full pool (1040, 1203) from a server that was restarting or not
     * listening (2002, 2003).
     */
    function pg_db_guard_error_label($errno)
    {
        $labels = array(
            1040 => 'too many connections',
            1203 => 'max_user_connections reached',
            1226 => 'user resource limit reached',
            2002 => 'could not connect',
            2003 => 'host unreachable',
            2006 => 'server gone away',
            2013 => 'connection lost',
        );

        $errno = (int) $errno;

        if (isset($labels[$errno])) {
            return 'error ' . $errno . ' (' . $labels[$errno] . ')';
        }

        return ($errno > 0) ? ('error ' . $errno) : 'connection failed';
    }

    /**
     * Whether this connection error is worth backing off from.
     *
     * Overload and unreachable-server errors are transient: retrying in a
     * tight loop is what keeps them from clearing. Credentials and missing
     * databases are not - backing off would hide a misconfiguration behind a
     * "come back later" page the operator can do nothing about, so those keep
     * the old behaviour and report the error.
     *
     *   1040 ER_CON_COUNT_ERROR          too many connections
     *   1203 ER_TOO_MANY_USER_CONNECTIONS  max_user_connections (this incident)
     *   1226 ER_USER_LIMIT_REACHED       account resource limit
     *   2002 CR_CONNECTION_ERROR         socket refused
     *   2003 CR_CONN_HOST_ERROR          host unreachable
     *   2006 CR_SERVER_GONE_ERROR        server went away
     *   2013 CR_SERVER_LOST              lost during query
     */
    function pg_db_guard_is_overload($errno)
    {
        return in_array((int) $errno, array(1040, 1203, 1226, 2002, 2003, 2006, 2013), true);
    }

    /**
     * Open the database connection, riding out a momentary refusal.
     *
     * One failed attempt used to open the breaker, which then served the 503
     * page to every visitor for the whole window. Under a burst - a page
     * reloaded a handful of times, each load fanning out into several
     * requests - a server can turn one connection away while its pool or its
     * listen queue is full for a few milliseconds, and the very next attempt
     * succeeds. Tripping on that turned a blip nobody would have noticed into
     * half a minute of downtime for the entire site.
     *
     * So an overload error is retried twice, after short pauses, before the
     * caller treats it as an outage. Only FAST failures are retried: an
     * attempt that took a second or more to fail means the server is not
     * answering at all - mysqlnd reports a timeout as the same 2002 as a
     * refusal - and retrying would only multiply how long each request hangs.
     * Credentials and missing databases are not retried either; waiting does
     * not fix them.
     *
     * The try/catch is load-bearing: since PHP 8.1 mysqli throws by default,
     * and @ suppresses diagnostics but not exceptions.
     *
     * Returns array(connection or false, errno, error).
     */
    function pg_db_guard_connect($host, $username, $password, $database)
    {
        // Microseconds to wait before each attempt: at most ~0.55 s in all.
        $pauses = array(0, 150000, 400000);
        $errno = 0;
        $error = '';

        foreach ($pauses as $pause) {
            if ($pause > 0) {
                usleep($pause);
            }

            $errno = 0;
            $error = '';
            $started = microtime(true);

            try {
                $con = @mysqli_connect($host, $username, $password, $database);
            } catch (Exception $e) {
                $con = false;
                $errno = (int) $e->getCode();
                $error = $e->getMessage();
            }

            if ($con) {
                return array($con, 0, '');
            }

            if ($errno === 0 && function_exists('mysqli_connect_errno')) {
                $errno = (int) mysqli_connect_errno();
            }

            if ($error === '' && function_exists('mysqli_connect_error')) {
                $error = (string) mysqli_connect_error();
            }

            if (!pg_db_guard_is_overload($errno) || (microtime(true) - $started) >= 1.0) {
                break;
            }
        }

        return array(false, $errno, $error);
    }

    /**
     * Claim this request as the one that tests the database while the
     * breaker is open, or report that it is not its turn.
     *
     * At most one request per probe interval gets through, however many
     * arrive. It either finds the database back - db_connect() then closes
     * the breaker and everyone after it is served normally - or fails and
     * re-trips it, which keeps the outage going with one connection attempt
     * every few seconds instead of none.
     *
     * The claim is a timestamp inside a file held with a non-blocking lock,
     * so no request ever waits on another. It is the file's content, not its
     * mtime: a window measured from an mtime that every writer moves is the
     * fault that sank the removed siege counter.
     *
     * Every failure of the mechanism itself answers false, and the breaker
     * then stays shut until its window ends - exactly how it behaved before
     * probing existed. It must never answer true on error, or a lock that
     * cannot be taken would let the whole flood through.
     */
    function pg_db_guard_claim_probe()
    {
        $tripped = pg_db_guard_tripped_at();

        if ($tripped === false) {
            return false;
        }

        $now = time();
        $interval = pg_db_guard_probe_interval();

        // Too soon after the last failure for the answer to have changed.
        if (($now - $tripped) < $interval) {
            return false;
        }

        $handle = @fopen(pg_db_guard_dir() . '/db_unavailable_probe', 'c+');

        if (!$handle) {
            return false;
        }

        if (!@flock($handle, LOCK_EX | LOCK_NB)) {
            @fclose($handle);
            return false;
        }

        $last = (int) trim((string) @stream_get_contents($handle));

        // A timestamp in the future means the clock moved back; it must not
        // hold probing off until the clock catches up with it.
        $claimed = ($last > $now) || (($now - $last) >= $interval);

        if ($claimed) {
            @ftruncate($handle, 0);
            @rewind($handle);
            @fwrite($handle, (string) $now);
            @fflush($handle);
        }

        @flock($handle, LOCK_UN);
        @fclose($handle);

        return $claimed;
    }

    /**
     * Write one line to the error log, at most once a minute.
     *
     * The incident produced a stack trace per request. The information in the
     * hundredth copy is the same as in the first, and the volume is what buries
     * the unrelated warnings an operator actually needs to read.
     */
    function pg_db_guard_log($message)
    {
        $dir = pg_db_guard_dir();

        if (!@is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }

        // The stamp is the file's content, read and written under a
        // non-blocking lock. The old test-then-touch let every request of the
        // burst that fills the pool - all failing in the same instant - read
        // the old mtime and write its own line.
        $handle = @fopen($dir . '/db_unavailable_logged', 'c+');

        if (!$handle) {
            // No place to remember the minute: log rather than stay silent.
            @error_log('Pinegrap: ' . $message);
            return;
        }

        if (!@flock($handle, LOCK_EX | LOCK_NB)) {
            // Another request is writing this minute's line.
            @fclose($handle);
            return;
        }

        $last = (int) trim((string) @stream_get_contents($handle));
        $now = time();

        if (pg_db_guard_log_due($last, $now)) {
            @ftruncate($handle, 0);
            @rewind($handle);
            @fwrite($handle, (string) $now);
            @fflush($handle);
            @error_log('Pinegrap: ' . $message);
        }

        @flock($handle, LOCK_UN);
        @fclose($handle);
    }

    /**
     * Whether a minute has passed since the last error-log line.
     *
     * @param int $last the stamp in db_unavailable_logged, 0 for none
     * @param int $now  the current Unix time
     * @return bool
     */
    function pg_db_guard_log_due($last, $now)
    {
        $last = (int) $last;
        $now = (int) $now;

        // A stamp in the future is a clock that moved back; it must not
        // silence the log until the clock catches up with it.
        return ($last <= 0) || ($last > $now) || (($now - $last) >= 60);
    }

    /**
     * Serve "temporarily unavailable" and stop.
     *
     * 503 with Retry-After is the correct answer and it matters beyond
     * tidiness: a blank page or a 200 carrying an error string teaches search
     * engines the page is broken, while a 503 tells them - and every
     * well-behaved crawler - to come back later. Nothing here touches the
     * database, the session or the translation files, because this runs
     * precisely when the parts that need them are unavailable.
     */
    function pg_db_guard_unavailable($retry_after = 0)
    {
        $retry_after = ((int) $retry_after > 0) ? (int) $retry_after : pg_db_guard_window();
        $kind = pg_db_guard_answer_kind(PHP_SAPI, $_SERVER);

        // The reference is the string an operator can match against the
        // firewall log. Same value for the whole outage; see the recovery
        // logger, which stamps the same code on the row it writes.
        $request_id = ($kind === 'api') ? pg_db_guard_request_id() : '';
        $retry = !headers_sent() && pg_db_guard_retries_itself($kind, $_SERVER, headers_list());
        $body = pg_db_guard_unavailable_body($kind, pg_db_guard_reference(), $retry_after, $request_id, $_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? '', $retry);

        // A cron run (job.php and the *_job.php scripts) got the HTML page on
        // its standard output and a success exit code: the operator's cron
        // mail filled with markup and no job monitor saw a failed run.
        if ($kind === 'text') {
            @file_put_contents('php://stderr', $body);
            exit(1);
        }

        if (!headers_sent()) {
            header('HTTP/1.1 503 Service Unavailable');
            header('Status: 503 Service Unavailable');
            header('Retry-After: ' . $retry_after);
            header('Cache-Control: no-store, max-age=0');
            header(($kind === 'html') ? 'Content-Type: text/html; charset=utf-8' : 'Content-Type: application/json; charset=utf-8');

            // The Site API carries the request id in a header on every
            // answer (api_send()); a client logs it from there.
            if ($kind === 'api') {
                header('X-Request-Id: ' . $request_id);
            }
        }

        echo $body;

        exit();
    }

    /**
     * The status an answer takes when its database connection died while it
     * was being made, or 0 to leave the answer as it is.
     *
     * The breaker only covers a connection that cannot be opened. One lost
     * half way (a restart, a killed thread) ended in an error text under
     * whatever status stood at that moment, mostly 200: a search engine reads
     * that as the page's content and a payment or messaging service as
     * "received", and never sends the message again. A 401 or a 404 decided
     * without the table that would have said otherwise is no better. A
     * redirect stays: it carries no content and the next request tells.
     *
     *   1053 ER_SERVER_SHUTDOWN          server shutdown in progress
     *   1927 ER_CONNECTION_KILLED        connection was killed (MariaDB)
     *   2006 CR_SERVER_GONE_ERROR        server went away
     *   2013 CR_SERVER_LOST              lost during query
     *   4031 ER_CLIENT_INTERACTION_TIMEOUT  closed by the server (MySQL 8)
     *
     * @param int $errno  mysqli_errno() of the request's connection
     * @param int $status the status about to be sent
     * @return int
     */
    function pg_db_guard_lost_status($errno, $status)
    {
        if (!in_array((int) $errno, array(1053, 1927, 2006, 2013, 4031), true)) {
            return 0;
        }

        return ((int) $status >= 300 && (int) $status < 400) ? 0 : 503;
    }

    /**
     * The last error of the request's connection, 0 when there is none, or
     * no connection (one closed on purpose has nothing to report).
     *
     * @return int
     */
    function pg_db_guard_errno()
    {
        if (!class_exists('db', false) || !isset(db::$con) || !is_object(db::$con)) {
            return 0;
        }

        try {
            return (int) @mysqli_errno(db::$con);
        } catch (Throwable $e) {
            return 0;
        }
    }

    /**
     * Ends the request with the "temporarily unavailable" answer when its
     * connection was lost, and returns otherwise. For an error page about to
     * be drawn: after a restart of the database a failed query says nothing
     * about the installation, and api.php or the Site API gets its own shape.
     *
     * @return void
     */
    function pg_db_guard_stop_if_lost()
    {
        if (pg_db_guard_lost_status(pg_db_guard_errno(), 0) !== 0) {
            pg_db_guard_unavailable();
        }
    }

    /**
     * Make a command-line run that lost the database end with exit code 1,
     * as one that could not connect does (pg_db_guard_unavailable()): a
     * failed query ends the script with 0, and a job monitor read a run cut
     * half way as a good one.
     *
     * Registered twice on purpose: exit() inside a shutdown function skips
     * those after it, so the check goes behind every function registered
     * while the script ran (a job's lock is released in one).
     *
     * @param callable $errno the test's stand-in for pg_db_guard_errno()
     * @return void
     */
    function pg_db_guard_cli_watch($errno = 'pg_db_guard_errno')
    {
        register_shutdown_function(function () use ($errno) {
            register_shutdown_function(function () use ($errno) {
                if (pg_db_guard_lost_status(call_user_func($errno), 0) !== 0) {
                    exit(1);
                }
            });
        });
    }

    /**
     * Runs when PHP is about to send the headers; see
     * pg_db_guard_lost_status(). Costs one errno read on a healthy request.
     *
     * Registered on its own by pg_db_guard_check() for the requests that end
     * before functions.php is loaded; afterwards pg_header_callbacks_run()
     * (includes/fn/page_cache.php) replaces that registration and calls this
     * last.
     */
    function pg_db_guard_lost_hook()
    {
        $status = pg_db_guard_lost_status(pg_db_guard_errno(), (int) http_response_code());

        if ($status === 0) {
            return;
        }

        // An address such as /logo.png is kept by its extension on some
        // caches, so the answer says itself that it must not be.
        foreach (array('ETag', 'Last-Modified', 'Expires', 'Pragma') as $name) {
            header_remove($name);
        }

        http_response_code($status);
        header('Retry-After: ' . pg_db_guard_window());
        header('Cache-Control: no-store, max-age=0');
    }

    /**
     * Wait for a connection that died to come back, and open a new one.
     *
     * For the one moment a request cannot simply end and be asked again:
     * something outside the database has just happened and only this process
     * knows it (a card was charged, an e-mail left). Ending there loses the
     * record, and the next run charges the card or sends the mail once more.
     *
     * A connection that is alive costs one trivial query. Named locks and
     * session variables of the old connection are gone with it; the charset,
     * the sql_mode and the time zone are set again.
     *
     * @param int        $seconds how long to wait at most
     * @param array|null $io      alive, connect, sleep: stand-ins for the tests
     * @return bool false when the database did not come back in time
     */
    function pg_db_guard_wait_back($seconds, $io = null)
    {
        if ($io === null) {
            if (!class_exists('db', false) || !isset(db::$con) || !is_object(db::$con)) {
                return true;
            }

            $io = array('alive' => 'pg_db_guard_alive', 'connect' => 'pg_db_guard_reopen', 'sleep' => 'sleep');
        }

        if (call_user_func($io['alive'])) {
            return true;
        }

        $waited = 0;

        // The pauses grow from one second to three: a restart takes a few
        // seconds, and a server coming back must not be met by a rush.
        for ($pause = 1; ; $pause = min(3, $pause + 1)) {
            if (call_user_func($io['connect'])) {
                return true;
            }

            if (($waited + $pause) > (int) $seconds) {
                return false;
            }

            call_user_func($io['sleep'], $pause);
            $waited += $pause;
        }
    }

    /**
     * Whether the request's connection still answers.
     *
     * @return bool
     */
    function pg_db_guard_alive()
    {
        try {
            $result = @mysqli_query(db::$con, 'SELECT 1');
        } catch (Throwable $e) {
            return false;
        }

        if ($result instanceof mysqli_result) {
            mysqli_free_result($result);
        }

        return ($result !== false);
    }

    /**
     * Replace the request's connection with a new one set up as init.php
     * left the old one. db_connect() is not used: it ends the request when
     * the server is still away.
     *
     * @return bool
     */
    function pg_db_guard_reopen()
    {
        if (!defined('DB_HOST') || !function_exists('init_mysql_charset')) {
            return false;
        }

        $attempt = pg_db_guard_connect(DB_HOST, DB_USERNAME, DB_PASSWORD, DB_DATABASE);

        if (!$attempt[0]) {
            return false;
        }

        db::$con = $attempt[0];
        init_mysql_charset();
        @mysqli_query(db::$con, "SET SESSION sql_mode = 'NO_ENGINE_SUBSTITUTION'");

        if (function_exists('pg_site_session_zone_set')) {
            pg_site_session_zone_set();
        }

        return true;
    }

    /**
     * What kind of answer the caller can read: 'text' for the command line,
     * 'api' for the Site API (integration.php) and the MCP server, 'json' for
     * the panel's api.php and a script's fetch, 'html' for a browser.
     *
     * An API client or the panel's own fetch used to get the HTML page and
     * failed on parsing it, reporting a broken answer instead of a busy
     * server. The Site API and MCP go by the entry alone, never by Accept:
     * curl, requests, Guzzle and generated SDKs send no Accept header or a
     * wildcard one, and such a client got the HTML page. The site-root
     * /mcp.php and /mcp_compact.php run under router.php (or the web root's
     * index.php), and the guard runs before the router has read the
     * address, so the last part of the address decides there.
     *
     * @param string $sapi   PHP_SAPI
     * @param array  $server $_SERVER
     * @return string
     */
    function pg_db_guard_answer_kind($sapi, $server)
    {
        if ((string) $sapi === 'cli') {
            return 'text';
        }

        $script = isset($server['SCRIPT_NAME']) ? strtolower(basename((string) $server['SCRIPT_NAME'])) : '';

        $api_entries = array('integration.php', 'mcp.php', 'mcp_compact.php');

        if (in_array($script, $api_entries, true)) {
            return 'api';
        }

        if (in_array($script, array('router.php', 'index.php'), true) && isset($server['REQUEST_URI'])) {
            $path = (string) parse_url('http://h' . (string) $server['REQUEST_URI'], PHP_URL_PATH);
            // The last part of the path: the site may sit in a directory and
            // the address may carry a language directory (/en/mcp.php). A page
            // named so elsewhere gets the JSON answer too, which costs nothing.
            $item = strtolower(rawurldecode(basename(str_replace('\\', '/', $path))));

            if (in_array($item, $api_entries, true)) {
                return 'api';
            }
        }

        if ($script === 'api.php') {
            return 'json';
        }

        if (isset($server['HTTP_X_REQUESTED_WITH']) && strcasecmp((string) $server['HTTP_X_REQUESTED_WITH'], 'XMLHttpRequest') === 0) {
            return 'json';
        }

        $accept = isset($server['HTTP_ACCEPT']) ? strtolower((string) $server['HTTP_ACCEPT']) : '';

        if (strpos($accept, 'text/html') !== false) {
            return 'html';
        }

        if (strpos($accept, 'application/json') !== false) {
            return 'json';
        }

        // A plain fetch() sends a wildcard Accept and no X-Requested-With;
        // the browser itself names it as no page, picture or frame.
        if (isset($server['HTTP_SEC_FETCH_DEST']) && strcasecmp(trim((string) $server['HTTP_SEC_FETCH_DEST']), 'empty') === 0) {
            return 'json';
        }

        return 'html';
    }

    /**
     * A request id in the Site API's form (api_request_id(): 32 hex
     * characters). Nothing is logged while the breaker is open, so it only
     * ties the client's report to the answer it got.
     *
     * @return string
     */
    function pg_db_guard_request_id()
    {
        try {
            return bin2hex(random_bytes(16));
        } catch (Exception $e) {
            return md5(uniqid((string) mt_rand(), true));
        }
    }

    /**
     * The body of the "temporarily unavailable" answer.
     *
     * Nothing here touches the database, the session or the translation
     * files, because this runs precisely when the parts that need them are
     * unavailable.
     *
     * @param string $kind        pg_db_guard_answer_kind()
     * @param string $reference   pg_db_guard_reference()
     * @param int    $retry_after seconds
     * @param string $request_id  pg_db_guard_request_id(), for 'api'
     * @param string $accept_language the Accept-Language header, for 'json'
     * @param bool   $retry       pg_db_guard_retries_itself(), for 'html'
     * @return string
     */
    function pg_db_guard_unavailable_body($kind, $reference, $retry_after, $request_id = '', $accept_language = '', $retry = false)
    {
        $reference = (string) $reference;
        $message = 'The server is busy. Please try again in a few seconds.';

        // The Site API's error envelope (api_fail()) with the code and
        // sentence api_fail_database_unavailable() answers once the API has
        // loaded: a client branches on error.code, so the outage must read
        // the same before and after the bootstrap. The API's files cannot be
        // loaded here (they need functions.php), hence the shape is written
        // out; tests/db_guard_test.php pins it. No CORS headers: the list of
        // allowed origins is in the database.
        if ($kind === 'api') {
            return json_encode(array('error' => array(
                'code' => 'database_unavailable',
                'message' => 'No database connection.',
                'request_id' => (string) $request_id,
            )));
        }

        if ($kind === 'json') {
            // A panel toast shows this sentence as it is. The panel's own
            // language is in the database, so the browser's is taken.
            if (preg_match('/^\s*tr\b/i', (string) $accept_language)) {
                $message = "Sunucu \u{15F}u anda yo\u{11F}un. L\u{FC}tfen birka\u{E7} saniye sonra tekrar deneyin.";
            }

            return json_encode(array(
                'status' => 'error',
                'code' => 'database_unavailable',
                'error' => $message,
                'message' => $message,
                'retry_after' => (int) $retry_after,
                'reference' => $reference,
            ));
        }

        if ($kind === 'text') {
            return 'Pinegrap: the database is unavailable; the run was skipped. Reference: ' . $reference . "\n";
        }

        // Bilingual and hard-coded. lang() reads a JSON file and would work,
        // but this page has to render when the installation is at its least
        // healthy, so it depends on nothing.
        //
        // The Turkish uses numeric entities for the letters HTML has no named
        // entity for: &#351; is ş (s with a cedilla), not &scaron; which is š
        // (s with a caron) and rendered the word as "mešgul".
        return '<!DOCTYPE html><html lang="tr"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<meta name="robots" content="noindex">'
            . '<title>503</title></head>'
            . '<body style="font-family:system-ui,-apple-system,Segoe UI,Roboto,sans-serif;'
            . 'margin:0;display:flex;min-height:100vh;align-items:center;justify-content:center;'
            . 'text-align:center;color:#333;background:#fafafa">'
            . '<div style="padding:2rem;max-width:32rem">'
            . '<h1 style="font-size:1.25rem;margin:0 0 .75rem">Site ge&ccedil;ici olarak me&#351;gul</h1>'
            . '<p style="margin:0 0 1.25rem;line-height:1.5">Sunucu &#351;u anda yo&#287;un. '
            . 'L&uuml;tfen birka&ccedil; saniye sonra tekrar deneyin.</p>'
            . '<h2 style="font-size:1rem;margin:0 0 .5rem;font-weight:600">Temporarily unavailable</h2>'
            . '<p style="margin:0 0 1.25rem;line-height:1.5">' . $message . '</p>'
            // Hidden until the script shows the one that is true: a browser
            // that does not run it is promised nothing.
            . ($retry ? '<p id="pg-retry" hidden style="margin:0 0 1.25rem;line-height:1.5">'
                . 'Beklerseniz sayfa birazdan kendili&#287;inden yeniden denenir.<br>'
                . 'If you wait, the page will soon try again by itself.</p>'
                . '<p id="pg-again" hidden style="margin:0 0 1.25rem;line-height:1.5">'
                . '<a href="" style="color:#0b57d0">Tekrar dene / Try again</a></p>' : '')
            . '<p style="margin:0;font-size:.8rem;color:#888">Referans / Reference: '
            . '<code style="font-family:ui-monospace,SFMono-Regular,Menlo,Consolas,monospace">'
            . htmlspecialchars($reference, ENT_QUOTES, 'UTF-8') . '</code></p>'
            . '</div>' . ($retry ? '<script>' . pg_db_guard_retry_script($retry_after) . '</script>' : '')
            . '</body></html>';
    }

    /**
     * Whether the "temporarily unavailable" page may try again by itself:
     * only a page a browser opened with GET. A form would be sent again, and
     * a script that fetches the page cannot use a reload.
     *
     * @param string $kind    pg_db_guard_answer_kind()
     * @param array  $server  $_SERVER
     * @param array  $headers headers_list()
     * @return bool
     */
    function pg_db_guard_retries_itself($kind, $server, $headers)
    {
        if (($kind !== 'html') || !isset($server['REQUEST_METHOD']) || ($server['REQUEST_METHOD'] !== 'GET')) {
            return false;
        }

        // Older browsers do not send it.
        if (isset($server['HTTP_SEC_FETCH_MODE']) && ($server['HTTP_SEC_FETCH_MODE'] !== 'navigate')) {
            return false;
        }

        return !pg_db_guard_policy_cuts_inline($headers);
    }

    /**
     * Whether a Content-Security-Policy among the headers keeps the browser
     * from running an inline script. The firewall sends an operator's own
     * policy as it is written. One added by the web server is not seen here;
     * the page then stays without its sentence, as the script shows it.
     *
     * @param array $headers headers_list()
     * @return bool
     */
    function pg_db_guard_policy_cuts_inline($headers)
    {
        foreach ($headers as $header) {
            if (stripos($header, 'content-security-policy:') !== 0) {
                continue;
            }

            $directives = array();

            foreach (explode(';', strtolower(substr($header, 24))) as $directive) {
                $words = preg_split('/\s+/', trim($directive));
                $name = array_shift($words);

                // The browser takes the first of two with the same name.
                if (!isset($directives[$name])) {
                    $directives[$name] = $words;
                }
            }

            if (isset($directives['sandbox']) && !in_array('allow-scripts', $directives['sandbox'], true)) {
                return true;
            }

            foreach (array('script-src-elem', 'script-src', 'default-src') as $name) {
                if (isset($directives[$name])) {
                    // A nonce, a hash or strict-dynamic switches
                    // 'unsafe-inline' off.
                    if (!in_array("'unsafe-inline'", $directives[$name], true)
                        || preg_match("/'(nonce-|sha(256|384|512)-|strict-dynamic')/", implode(' ', $directives[$name]))) {
                        return true;
                    }

                    break;
                }
            }
        }

        return false;
    }

    /**
     * The script of the "temporarily unavailable" page: it loads the page
     * again twice, then stops and shows a link. Up to ten seconds are added
     * at random, so the visitors of a busy site do not all come back at once,
     * and a hidden tab waits until it is looked at.
     *
     * The tries are counted for each address in sessionStorage. Without it
     * nothing would end them, so the page then stays as it is. The count
     * lapses after ten minutes: a later outage starts afresh.
     *
     * @param int $retry_after seconds
     * @return string
     */
    function pg_db_guard_retry_script($retry_after)
    {
        return '(function () {
    var wait = ' . (int) $retry_after . ', tries = 2, lapse = 600000;
    var key = "pg_db_retry " + location.pathname + location.search;

    function plan(saved, now, random) {
        var parts = /^(\\d+) (\\d+)$/.exec(saved || "");
        var used = parts && now - parts[2] < lapse ? +parts[1] : 0;
        var left = Math.max(0, tries - used);

        return { used: used, left: left, seconds: left ? wait + Math.floor(random * 11) : 0 };
    }

    function show(id) {
        document.getElementById(id).hidden = false;
    }

    try {
        var store = window.sessionStorage;
        var saved = store.getItem(key) || "0 0";
        store.setItem(key, saved);

        if (store.getItem(key) !== saved) {
            return;
        }
    } catch (e) {
        return;
    }

    var next = plan(saved, Date.now(), Math.random());

    if (!next.left) {
        show("pg-again");
        return;
    }

    function load() {
        if (document.hidden) {
            return;
        }

        document.removeEventListener("visibilitychange", load);

        try {
            store.setItem(key, (next.used + 1) + " " + Date.now());
        } catch (e) {
            return;
        }

        location.reload();
    }

    show("pg-retry");
    setTimeout(function () {
        document.addEventListener("visibilitychange", load);
        load();
    }, next.seconds * 1000);
})();';
    }

    /* ─────────────────────────────────────────────────────────────────────
       BAN SHIELD

       A copy of the firewall's block list, kept in a file so a banned address
       can be turned away before a database connection is opened.

       The firewall proper reads banned_ip_addresses, which means it cannot
       act while the connection pool is full - the state where turning an
       attacker away matters most. This mirror closes that gap for the one
       decision cheap enough to make without a database.

       Honest limits, so nobody expects more of it than it gives:

         - It only knows addresses that were ALREADY banned. The first wave
           still has to reach the database for the firewall to notice and ban
           it. This shortens an incident; it does not prevent one.
         - Blocks only. The allow list is not mirrored: failing to recognise a
           friend costs a firewall check, failing to recognise an enemy costs
           the site.
         - No rate limiting, no counting, no signature scanning, no logging.
           Those need shared counters and settings that only the database has.

       That last line used to be shorter, because this file also carried a
       "siege mode" that counted requests per address in a file so a flood
       could be stopped before the connection was opened. It was removed on
       review, and the reasons are worth keeping so it is not rebuilt the same
       way:

         - The counter's window never closed. Appending a byte updates the
           file's mtime, so the "start a fresh window" test measured silence
           since the LAST request, not elapsed time since the first. A visitor
           making ten requests a minute crossed a sixty-request threshold in
           six minutes, and static files served through router.php counted too
           - one page with thirty images is thirty counts.
         - It ran twice per request. router.php and init.php both call the
           guard and there was no latch, so the effective threshold was half
           the configured one.
         - An attacker opted out by sending one X-Forwarded-For header. The
           header made the address unverifiable, and rather than count the
           wrong address the check returned - so the only clients actually
           counted were ordinary browsers, which never send it. A limiter that
           the attacker skips and the customer cannot is worse than none.
         - A routine MySQL restart (error 2006) armed it for ten minutes.
         - There was no allow list at this layer, so a false positive on the
           office address had no way out but FTP.

       The first three are fixable; the third is not a bug but a design that
       cannot work here, because the address cannot be trusted before the
       database says which proxies may speak for someone else. Counting
       belongs where that answer is available.
       ───────────────────────────────────────────────────────────────────── */

    /**
     * Read the mirrored block list, or false when there is not a usable one.
     *
     * A stale mirror is worse than none: it would keep enforcing bans the
     * operator has since lifted, from a file they have no screen for. Rather
     * than trust it indefinitely the file carries its own expiry, and the
     * database remains the only authority that can renew it.
     */
    function pg_ban_shield_list()
    {
        static $cached = null;

        if ($cached !== null) {
            return $cached;
        }

        $cached = array('proxies' => array(), 'blocks' => array(), 'allows' => array(), 'log' => true);

        $file = pg_db_guard_dir() . '/ban_shield.txt';
        $raw = '';
        $fresh = false;

        // The mirror is optional. A missing or unreadable file leaves both
        // lists empty and the request proceeds exactly as it did before this
        // file existed - the shield can only ever subtract from what reaches
        // the database, never add to it.
        if (@is_file($file)) {
            $contents = @file_get_contents($file);

            if ($contents !== false) {
                $raw = $contents;

                // Six hours. Long enough to cover an outage, short enough that
                // a mirror nobody refreshes stops being consulted rather than
                // hardening into a second, invisible ban list the operator has
                // no screen for.
                $fresh = (((int) @filemtime($file) + 21600) >= time());
            }
        }

        // Two prefixes: P for a trusted proxy, B for a blocked address. The
        // proxy lines are waf_client_ip()'s resolved view - embedded CDN
        // ranges plus whatever the operator declared - written out by
        // waf_ban_shield_refresh() so this file does not have to reimplement
        // that decision.
        foreach (explode("\n", $raw) as $line) {
            $line = trim($line);

            if (strlen($line) < 3) {
                continue;
            }

            $value = trim(substr($line, 2));

            if ($value === '') {
                continue;
            }

            if ($line[0] === 'P') {

                // Proxy lines do NOT expire with the rest of the mirror, and
                // the asymmetry is deliberate.
                //
                // A stale ban is dangerous - it enforces something the
                // operator may have lifted, from a file they have no screen
                // for. A stale proxy range is not: CDN address blocks change
                // over months, and the line only decides WHICH address a
                // request is attributed to.
                //
                // Expiring them together would be worse than useless behind a
                // CDN. With no proxy lines this file falls back to
                // REMOTE_ADDR, which is the edge rather than the visitor, so
                // every ban would be matched against an address no ban list
                // ever contains - the shield would quietly stop working while
                // still appearing to run. And a long outage is exactly when
                // the mirror cannot be refreshed, because refreshing it needs
                // the database.
                $cached['proxies'][] = $value;

            } elseif ($line[0] === 'B' && $fresh) {

                // A line carries its ban's end, so a ban that ran out stops
                // being enforced here at once rather than when the mirror
                // goes stale; on a quiet site nothing else rewrites the file.
                $entry = pg_ban_shield_block_entry($value, time());

                if ($entry !== null) {
                    $cached['blocks'][] = $entry;
                }

            } elseif ($line[0] === 'A') {

                // Allow lines are read whether or not the mirror is fresh, the
                // same asymmetry the proxy lines get and for the same reason:
                // a stale allow entry lets somebody in who should have been
                // checked one layer later, a stale block entry turns somebody
                // away with no screen anywhere to explain it. Only one of
                // those two mistakes can take a site off the air.
                $cached['allows'][] = $value;

            } elseif ($line[0] === 'L') {
                // Whether refusals go to the plain-text log; written by
                // waf_ban_shield_refresh() from the setting this file cannot
                // read for itself.
                $cached['log'] = ($value !== '0');
            }
        }

        return $cached;
    }

    /**
     * Read one block line's value: the pattern, then the ban's end as a Unix
     * time (0 for a ban without an end).
     *
     * A line written before the end was added carries the pattern alone and
     * reads as a ban without an end, which the mirror's six-hour staleness
     * still bounds. An end that is not a number is treated the same way: the
     * firewall itself enforces the ban a moment later in either case.
     *
     * @param string $value the line without its "B " prefix
     * @param int    $now   the current Unix time
     * @return array|null array('pattern' => string, 'expires' => int), or
     *                    null for an empty or expired line
     */
    function pg_ban_shield_block_entry($value, $now)
    {
        $parts = preg_split('/\s+/', trim((string) $value));

        if (!$parts || $parts[0] === '') {
            return null;
        }

        $expires = (isset($parts[1]) && ctype_digit($parts[1])) ? (int) $parts[1] : 0;

        if ($expires > 0 && $expires <= (int) $now) {
            return null;
        }

        return array('pattern' => $parts[0], 'expires' => $expires);
    }

    /**
     * The reference printed on the shield's page and stored with the drained
     * row, in the shape of waf_reference(), which this file cannot load.
     *
     * @return string twelve upper-case hexadecimal characters
     */
    function pg_ban_shield_reference()
    {
        $remote = isset($_SERVER['REMOTE_ADDR']) ? (string) $_SERVER['REMOTE_ADDR'] : '';

        return strtoupper(substr(sha1($remote . '|' . microtime(true) . '|' . mt_rand()), 0, 12));
    }

    /**
     * The request path without its query, one token for a tab separated or
     * space separated line.
     *
     * @return string
     */
    function pg_ban_shield_request_path()
    {
        $path = isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : '';

        $question = strpos($path, '?');

        if ($question !== false) {
            $path = substr($path, 0, $question);
        }

        return substr(str_replace(array("\t", "\n", "\r"), '', $path), 0, 200);
    }

    /**
     * What the shield tells a banned address: the wording waf_deny_texts()
     * gives a ban, in English.
     *
     * @param int $expires the ban's end as a Unix time, 0 for none
     * @return string
     */
    function pg_ban_shield_sentence($expires)
    {
        return (((int) $expires > 0)
            ? 'Your address has been blocked by the site firewall until ' . date('Y-m-d H:i T', (int) $expires) . '.'
            : 'Your address has been blocked by the site firewall.')
            . ' If you believe this is a mistake, please contact the site owner and quote the reference below.';
    }

    /**
     * The page the shield answers a banned address with: a twin of the one
     * waf_deny() draws, so a reader turned away before the database sees the
     * same firewall page as one turned away after it, with the ban's end and
     * a reference the operator can find in the firewall log.
     *
     * English only: lang() and functions.php are not loaded this early.
     *
     * @param string $reference pg_ban_shield_reference()
     * @param int    $expires   the ban's end as a Unix time, 0 for none
     * @return string
     */
    function pg_ban_shield_page($reference, $expires)
    {
        $body = pg_ban_shield_sentence($expires);

        return '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<meta name="robots" content="noindex, nofollow">'
            . '<title>Access Paused</title>'
            . '<style>body{font-family:system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;'
            . 'background:#f6f7f9;color:#212529;margin:0;display:flex;min-height:100vh;'
            . 'align-items:center;justify-content:center;padding:1.5rem}'
            . '.b{background:#fff;border:1px solid #dee2e6;border-radius:.75rem;padding:2rem;'
            . 'max-width:34rem;box-shadow:0 .5rem 1rem rgba(0,0,0,.05)}'
            . 'h1{font-size:1.25rem;margin:0 0 .75rem}p{margin:0 0 1rem;line-height:1.6;color:#495057}'
            . 'code{background:#f1f3f5;padding:.2rem .45rem;border-radius:.25rem;font-size:.875rem}'
            . '.l{color:#868e96;font-size:.8125rem;text-transform:uppercase;letter-spacing:.03em}'
            . '</style></head><body><div class="b"><h1>Access Paused</h1><p>'
            . htmlspecialchars($body, ENT_QUOTES, 'UTF-8') . '</p><p>'
            . '<span class="l">Reference</span> <code>'
            . htmlspecialchars((string) $reference, ENT_QUOTES, 'UTF-8')
            . '</code></p></div></body></html>';
    }

    /**
     * A firewall refusal for a caller that reads JSON: the Site API's error
     * envelope ('api'), or the shape the panel's and the site's own scripts
     * read ('json'). Those print either `error` or `message` to the person,
     * so both hold the sentence and `code` names the refusal.
     * Shared by waf_deny() and the ban shield. A client that got the page
     * instead failed on parsing it and could name neither the reason nor the
     * reference.
     *
     * @param string $kind       pg_db_guard_answer_kind(), 'api' or 'json'
     * @param int    $status     403 or 429
     * @param string $message    the page's sentence with the reference
     * @param string $reference
     * @param string $request_id pg_db_guard_request_id(), for 'api'
     * @return string
     */
    function pg_firewall_refusal_json($kind, $status, $message, $reference, $request_id = '')
    {
        $code = ((int) $status === 429) ? 'rate_limited' : 'firewall_refused';

        if ($kind === 'api') {
            return (string) json_encode(array('error' => array(
                'code'       => $code,
                'message'    => (string) $message,
                'request_id' => (string) $request_id,
                'reference'  => (string) $reference,
            )));
        }

        return (string) json_encode(array(
            'status'    => 'error',
            'code'      => $code,
            'error'     => (string) $message,
            'message'   => (string) $message,
            'reference' => (string) $reference,
        ));
    }

    /**
     * Note one refusal for the firewall log.
     *
     * A line per refused request: when, who, and which path. Capped at a
     * quarter of a megabyte - roughly five thousand lines - because under a
     * flood from a banned address this is written on every single request and
     * the drain only runs when somebody who is NOT banned comes along. Past
     * the cap the file simply stops growing; the rows already in it carry the
     * counter that says an attack is under way, which is the part an operator
     * needs. Tab separated: a path can contain almost anything, a tab is the
     * one thing it cannot. The fourth field is the reference the page showed,
     * which waf_shield_drain() stores on the row.
     */
    function pg_ban_shield_record($ip, $reference)
    {
        $file = pg_db_guard_dir() . '/shield_pending.log';
        $size = @filesize($file);

        if ($size !== false && $size > 262144) {
            return;
        }

        @file_put_contents(
            $file,
            time() . "\t" . $ip . "\t" . pg_ban_shield_request_path() . "\t" . $reference . "\n",
            FILE_APPEND | LOCK_EX
        );
    }

    /**
     * The shield's copy of waf_text_log(), for the same file in the same
     * shape: one DENY line per refused request, local time, ip= first.
     *
     * Duplicated rather than shared because this file must not load waf.php.
     * Same cap, too - five megabytes and one rotated copy - because a refused
     * flood is exactly when this line is written most.
     */
    function pg_ban_shield_text_log($ip, $reference)
    {
        $file = dirname(dirname(__FILE__)) . '/data/firewall.log';
        $size = @filesize($file);

        if ($size !== false && $size > 5242880) {
            @unlink($file . '.1');
            @rename($file, $file . '.1');
        }

        @file_put_contents(
            $file,
            date('Y-m-d H:i:s') . ' pinegrap-firewall DENY ip=' . $ip . ' status=403 rule=ip-list-shield ref=' . $reference
                . ' path=' . pg_ban_shield_text_log_path() . "\n",
            FILE_APPEND | LOCK_EX
        );
    }

    /**
     * The path= value of the shield's line, the twin of waf_text_log_path().
     *
     * @return string
     */
    function pg_ban_shield_text_log_path()
    {
        $path = preg_replace('/\s+/', '_', pg_ban_shield_request_path());

        return ($path === '') ? '-' : $path;
    }

    /**
     * Resolve the visitor's address well enough to match the mirror.
     *
     * A reduced stand-in for waf_client_ip(), which cannot be used here: it
     * lives in waf.php and reads its trusted-proxy list from the database,
     * neither of which is available this early. The proxy list comes from the
     * mirror instead, so the two agree on which peers may speak for someone
     * else even though only one of them can ask the database.
     *
     * Only the single-value headers the proxy line names are read, the ones
     * waf_client_ip() reads from that proxy (pg_ban_shield_proxy_headers()).
     * X-Forwarded-For is a client-appendable chain, and parsing it correctly needs the full
     * trusted-hop walk in waf.php; getting it half right here would let an
     * attacker choose which address the shield judges - the opposite of the
     * point.
     */
    function pg_ban_shield_client_ip($proxies)
    {
        $remote = isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '';

        if ($remote === '' || !$proxies) {
            return $remote;
        }

        foreach (pg_ban_shield_proxy_headers($proxies, $remote) as $header) {

            if (empty($_SERVER[$header])) {
                continue;
            }

            $candidate = trim($_SERVER[$header]);

            if (@inet_pton($candidate) !== false) {
                return $candidate;
            }
        }

        return $remote;
    }

    /**
     * The headers the peer may name the visitor with, from the mirror's proxy
     * lines ("<range> <keys>", see waf_ban_shield_proxy_line()): the first
     * line that covers the peer decides. A line written before the keys were
     * carried reads the old pair; "-" reads none. Only HTTP_ keys are taken,
     * whatever the file says.
     *
     * @param array $proxies the proxy lines without their "P "
     * @param string $remote the peer's address
     * @return array $_SERVER keys in reading order
     */
    function pg_ban_shield_proxy_headers($proxies, $remote)
    {
        foreach ($proxies as $proxy) {
            $parts = preg_split('/\s+/', trim((string) $proxy), 2);

            if (!waf_ip_matches_simple($remote, $parts[0])) {
                continue;
            }

            if (!isset($parts[1])) {
                return array('HTTP_CF_CONNECTING_IP', 'HTTP_TRUE_CLIENT_IP');
            }

            $headers = array();

            foreach (explode(',', $parts[1]) as $header) {
                $header = trim($header);

                if (preg_match('/^HTTP_[A-Z0-9_]+$/', $header)) {
                    $headers[] = $header;
                }
            }

            return $headers;
        }

        return array();
    }

    /**
     * Refuse the request when this address is on the mirrored block list.
     *
     * Answers 403 with the firewall's block page (pg_ban_shield_page()), or
     * with JSON to a caller that reads it (pg_firewall_refusal_json()): the
     * ban's end and a reference. The reference reaches the firewall log
     * through the pending line waf_shield_drain() writes to the database, so
     * the operator can look up the code a banned reader quotes. A bare
     * "Forbidden" told a reader banned by mistake nothing, not even that the
     * site's firewall had done it (#1989).
     */
    function pg_ban_shield_check()
    {
        $list = pg_ban_shield_list();

        if ($list === false) {
            return;
        }

        $ip = pg_ban_shield_client_ip($list['proxies']);

        if ($ip === '') {
            return;
        }

        // The allow list wins over everything, here as in waf_run().
        foreach ($list['allows'] as $pattern) {
            if (waf_ip_matches_simple($ip, $pattern)) {
                return;
            }
        }

        foreach ($list['blocks'] as $block) {
            if (waf_ip_matches_simple($ip, $block['pattern'])) {

                $reference = pg_ban_shield_reference();

                // Recorded for the firewall log, which this file cannot write
                // to: waf_shield_drain() picks the line up on the next request
                // that has a database. Kept separate from the fail2ban text
                // log above - that one is an operator's switch, this one is
                // the event making it onto the screen at all, and a rule that
                // is enforced unconditionally has to be visible
                // unconditionally.
                pg_ban_shield_record($ip, $reference);

                if (!empty($list['log'])) {
                    pg_ban_shield_text_log($ip, $reference);
                }

                $kind = pg_db_guard_answer_kind(PHP_SAPI, $_SERVER);
                $json = in_array($kind, array('api', 'json'), true);
                $request_id = ($kind === 'api') ? pg_db_guard_request_id() : '';

                if (!headers_sent()) {
                    header('HTTP/1.1 403 Forbidden');
                    header('Status: 403 Forbidden');
                    header('Cache-Control: no-store, max-age=0');
                    header('Content-Type: ' . ($json ? 'application/json' : 'text/html') . '; charset=utf-8');

                    if ($kind === 'api') {
                        header('X-Request-Id: ' . $request_id);
                    }

                    header('X-Content-Type-Options: nosniff');

                    if ($block['expires'] > 0) {
                        header('Retry-After: ' . max(1, $block['expires'] - time()));
                    }
                }

                echo $json
                    ? pg_firewall_refusal_json($kind, 403, pg_ban_shield_sentence($block['expires']) . ' Reference: ' . $reference, $reference, $request_id)
                    : pg_ban_shield_page($reference, $block['expires']);
                exit();
            }
        }
    }

    /**
     * Match an address against one mirrored pattern.
     *
     * A reduced copy of waf_ip_matches(), which this file cannot load: an
     * exact address, CIDR and the legacy IPv4 wildcard (1.2.3.*). The
     * wildcard has to be read here too: an allow line the shield skipped
     * left a visitor the firewall lets in (an allowed 203.0.113.* inside a
     * blocked 203.0.0.0/16) turned away before the firewall was asked.
     * tests/waf_ip_match_test.php runs both matchers on the same cases.
     */
    function waf_ip_matches_simple($ip, $pattern)
    {
        $pattern = trim($pattern);

        if ($pattern === '') {
            return false;
        }

        if (strcasecmp($ip, $pattern) === 0) {
            return true;
        }

        // Compared packed, the way waf_ip_matches() compares: one address has
        // many spellings (2001:DB8::1, 2001:0db8::1), and a dual-stack socket
        // hands an IPv4 visitor over as ::ffff:a.b.c.d, which is matched as
        // the IPv4 address. The mapped prefix is taken off here by hand: this
        // file runs before waf.php is loaded.
        $mapped = "\0\0\0\0\0\0\0\0\0\0\xff\xff";
        $ip_raw = @inet_pton(trim($ip));

        if ($ip_raw === false) {
            return false;
        }

        $ip_bin = ((strlen($ip_raw) === 16) && (substr($ip_raw, 0, 12) === $mapped)) ? substr($ip_raw, 12) : $ip_raw;

        // The legacy IPv4 wildcard, read as waf_ip_matches() reads it: part by
        // part, and an all-wildcard pattern covers IPv6 as well.
        if ((strpos($pattern, '*') !== false) && (strpos($pattern, '/') === false)) {
            if (strlen($ip_bin) !== 4) {
                return (bool) preg_match('/^\*(\.\*){0,3}$/', $pattern);
            }

            $ip_parts = explode('.', (string) inet_ntop($ip_bin));
            $pattern_parts = explode('.', $pattern);

            if (count($pattern_parts) !== 4) {
                return false;
            }

            for ($i = 0; $i < 4; $i++) {
                if (($pattern_parts[$i] !== '*') && ($pattern_parts[$i] !== $ip_parts[$i])) {
                    return false;
                }
            }

            return true;
        }

        if (strpos($pattern, '/') === false) {
            $pattern_bin = @inet_pton($pattern);

            if ($pattern_bin === false) {
                return false;
            }

            if ((strlen($pattern_bin) === 16) && (substr($pattern_bin, 0, 12) === $mapped)) {
                $pattern_bin = substr($pattern_bin, 12);
            }

            return $ip_bin === $pattern_bin;
        }

        $parts = explode('/', $pattern, 2);
        $prefix = trim($parts[1]);

        // A prefix that is not a plain number makes the pattern meaningless,
        // and it has to be REJECTED rather than interpreted. "1.2.3.4/" and
        // "1.2.3.4/abc" both reached (int) as 0, and 0 is a valid prefix
        // length meaning "compare no bits at all" - so this returned true for
        // every address on earth, from a file that has no screen, before the
        // database was even reached. The same fault was in waf_ip_in_cidr().
        if ($prefix === '' || !ctype_digit($prefix)) {
            return false;
        }

        $subnet_bin = @inet_pton(trim($parts[0]));

        if ($subnet_bin === false) {
            return false;
        }

        $bits = (int) $prefix;

        // A range written in the mapped form is the IPv4 range it covers; any
        // other IPv6 range is compared with the address as it came.
        if (strlen($subnet_bin) === 16) {
            if ((substr($subnet_bin, 0, 12) === $mapped) && ($bits >= 96)) {
                $subnet_bin = substr($subnet_bin, 12);
                $bits -= 96;
            } else {
                $ip_bin = $ip_raw;
            }
        }

        // Never compare across address families: inet_pton returns 4 bytes for
        // IPv4 and 16 for IPv6, and the prefix arithmetic would be nonsense.
        if (strlen($ip_bin) !== strlen($subnet_bin)) {
            return false;
        }

        $max_bits = strlen($ip_bin) * 8;

        if ($bits > $max_bits) {
            $bits = $max_bits;
        }

        $whole = (int) ($bits / 8);
        $rest = $bits % 8;

        if ($whole > 0 && strncmp($ip_bin, $subnet_bin, $whole) !== 0) {
            return false;
        }

        if ($rest === 0) {
            return true;
        }

        $mask = ~((1 << (8 - $rest)) - 1) & 0xFF;

        return ((ord($ip_bin[$whole]) & $mask) === (ord($subnet_bin[$whole]) & $mask));
    }

    /**
     * The note that keeps the site closed while a restore swaps it: written
     * before the backup's tables are renamed into place, removed when its
     * files are in place too (includes/fn/backup_restore.php).
     *
     * @return string
     */
    function pg_db_guard_restore_note()
    {
        return pg_db_guard_dir() . '/restore_swap';
    }

    /**
     * Fail fast when the breaker is open, then when the address is mirrored.
     *
     * Called at the top of init.php and router.php rather than next to the
     * connection itself. By the time db_connect() runs, init.php has already
     * required functions.php -- megabytes of parsing this request will throw
     * away. Checking here costs one stat() and skips all of it.
     *
     * Order matters: the breaker is one stat() and applies to everyone, so it
     * comes first. The shield reads a file and is only consulted when the site
     * is otherwise about to serve the request normally.
     *
     * Latched, because BOTH files call it for the same request: router.php is
     * the front controller and the page it dispatches to includes init.php.
     * The work is idempotent, so running twice was harmless here - but a later
     * check that counts anything would silently count double, which is exactly
     * how the removed siege counter ended up with half the threshold it
     * advertised.
     */
    function pg_db_guard_check()
    {
        // The tables of a restored backup with the files of the site before
        // it are neither site. It stays closed however long the restore
        // waits; install/index.php does not come through here and goes on
        // with it.
        if (@is_file(pg_db_guard_restore_note())) {
            pg_db_guard_unavailable(60);
        }

        static $done = false;

        if ($done) {
            return;
        }

        $done = true;

        // While the breaker is open, one request every few seconds goes on to
        // connect as a probe (pg_db_guard_claim_probe()); everyone else gets
        // the 503 without touching the database.
        if (pg_db_guard_is_open() && !pg_db_guard_claim_probe()) {
            pg_db_guard_unavailable();
        }

        pg_ban_shield_check();

        if (PHP_SAPI === 'cli') {
            pg_db_guard_cli_watch();
        } elseif (!headers_sent() && function_exists('header_register_callback')) {
            header_register_callback('pg_db_guard_lost_hook');
        }
    }
}
