<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// A module of functions.php: the general job's parts (job.php): the name of
// the part running now, the guard a part runs in, and the stop point a part
// that ends the process leaves for System Status and the stopped-job alert.
//
// job.php names each part with pg_job_part() before it runs. A Throwable a
// part throws is caught at the part's end (pg_job_part_failed()): it goes to
// the site log and the next part runs. A failed query is one of them: while
// the parts run, output_error() throws (pg_error_throws()) in place of ending
// the process, except when the database connection is lost. What PHP cannot
// survive (the time limit, the memory limit, a fatal error, an exit() inside a
// part) ends the process; the shutdown handler then keeps the part's name and
// the last PHP error in data/temp/job_stop.json, where System Status reads it, and writes
// them to the site log once per distinct failure a day. A tick that reaches
// the end of the parts marks the stop point as past (pg_job_parts_done()).
// The file holds no request data: part, error type, message, file and line.
if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// How long a failure already written to the site log stays quiet there.
define('PG_JOB_STOP_RELOG', 86400);

/**
 * The part of the general job running now; '' outside the parts.
 *
 * @param string|null $name a name sets it, null reads it
 * @return string
 */
function pg_job_part_current($name = null)
{
    static $current = '';

    if ($name !== null) {
        $current = (string) $name;
    }

    return $current;
}

/**
 * Enter a part of the general job. The first call arms the shutdown handler
 * and sets aside a little memory it frees first, so the handler can still
 * write after the memory limit ended the process. From here to
 * pg_job_parts_done() a failed query throws, so it ends this part alone.
 *
 * @param string $name a short stable name, e.g. 'audiences'
 * @return void
 */
function pg_job_part($name)
{
    static $armed = false;

    if (!$armed) {
        $armed = true;
        pg_job_part_reserve(true);
        register_shutdown_function('pg_job_part_shutdown');
    }

    pg_job_part_current($name);
    pg_error_throws(true);
}

/**
 * Hold or free the memory pg_job_part_shutdown() runs in.
 *
 * @param bool $hold
 * @return void
 */
function pg_job_part_reserve($hold)
{
    static $reserve = null;

    $reserve = $hold ? str_repeat(' ', 65536) : null;
}

/**
 * The guard's catch: a part threw. The error goes to the site log (once per
 * distinct failure a day) and the job goes on with the next part. With the
 * database connection lost every later part would fail as well, so the
 * process ends here and this part is kept as the stop point.
 *
 * @param Throwable $thrown
 * @return void
 */
function pg_job_part_failed($thrown)
{
    if (function_exists('pg_db_guard_stop_if_lost')) {
        pg_db_guard_stop_if_lost();
    }

    $place = pg_job_thrown_place($thrown->getFile(), $thrown->getLine(), $thrown->getTrace());
    $message = $thrown->getMessage();

    // The number only: MySQL's own text can hold a value of a row. It is in
    // the server's error log.
    try {
        if ($place['helper'] && (db::$con instanceof mysqli)) {
            $message .= pg_job_errno_note(@mysqli_errno(db::$con));
        }
    } catch (Throwable $closed) {
        // The part closed its connection: PHP 8 throws, PHP 7 warns and
        // returns null.
    }

    pg_job_part_give_back();

    $failure = pg_job_stop_record(
        pg_job_part_current(),
        get_class($thrown),
        $message,
        $place['file'],
        $place['line'],
        time()
    );

    pg_job_stop_state(function ($state) use ($failure, $thrown) {
        return pg_job_stop_log_once($state, $failure, 'error', pg_error_trace_short($thrown->getTrace()));
    });

    echo pg_job_part_answer($failure, PHP_SAPI !== 'cli');
}

/**
 * MySQL's error number as the end of a failure's message; '' when there is
 * none (no error, or a connection that is closed). Pure.
 *
 * @param int|null|false $errno what mysqli_errno() returned
 * @return string
 */
function pg_job_errno_note($errno)
{
    return ((int) $errno > 0) ? ' (MySQL ' . (int) $errno . ')' : '';
}

/**
 * Where a failure comes from. Every failed query is thrown by output_error()
 * in core.php; the place to show is the first caller outside that file. Any
 * other Throwable keeps its own place. Pure.
 *
 * @param string  $file  the Throwable's
 * @param int     $line
 * @param array[] $trace
 * @return array{file:string,line:int,helper:bool}
 */
function pg_job_thrown_place($file, $line, array $trace)
{
    $helper = isset($trace[0]['function']) && ($trace[0]['function'] === 'output_error');

    if ($helper) {
        foreach ($trace as $frame) {
            if (isset($frame['file'], $frame['line']) && (basename(str_replace('\\', '/', $frame['file'])) !== 'core.php')) {
                return array('file' => (string) $frame['file'], 'line' => (int) $frame['line'], 'helper' => true);
            }
        }
    }

    return array('file' => (string) $file, 'line' => (int) $line, 'helper' => $helper);
}

/**
 * Gives back what the end of the process would have. A failed part can leave
 * an open transaction, table and named locks, session settings and user
 * variables on the connection; the next part would work inside them, and its
 * own START TRANSACTION would commit the failed part's half-done work. The
 * transaction is undone and the next part gets a new connection, which has
 * none of the rest. With no new connection to be had the run ends here.
 *
 * @return void
 */
function pg_job_part_give_back()
{
    if (!function_exists('pg_db_guard_reopen') || !is_object(db::$con)) {
        return;
    }

    $held = db::$con;

    try {
        @mysqli_query($held, 'ROLLBACK');
    } catch (Throwable $closed) {
        // A connection the part closed holds nothing.
    }

    // Opened before the old one is closed: when it cannot be, the shutdown
    // handlers still have a connection to give their locks back on.
    if (!pg_db_guard_reopen()) {
        pg_db_guard_unavailable();
    }

    try {
        @mysqli_close($held);
    } catch (Throwable $closed) {
        // Closed already.
    }
}

/**
 * The line the job itself answers for a failed part: cron mails it, and a
 * manager who runs the job by hand reads it. Pure but for lang().
 *
 * @param array $record pg_job_stop_record()
 * @param bool  $html   a web run
 * @return string
 */
function pg_job_part_answer(array $record, $html)
{
    $text = lang(array(
        'string' => 'General job: the part {var:1} failed: {var:2} The other parts go on; the Site Log has the details.',
        'vars'   => array($record['part'], $record['message']),
    ));

    return $html ? '<div>' . h($text) . '</div>' . "\n" : $text . "\n";
}

/**
 * Every part has run: the tick reached its end, so a stop point kept by an
 * earlier tick is past. Called before the dispatched job, whose own end is
 * not the general job's.
 *
 * @return void
 */
function pg_job_parts_done()
{
    pg_job_part_current('');
    pg_error_throws(false);

    if (!is_file(pg_job_stop_path())) {
        return;
    }

    $now = time();

    pg_job_stop_state(function ($state) use ($now) {
        if (pg_job_stop_shown($state)) {
            $state['cleared'] = $now;
        }

        return $state;
    });
}

/**
 * Shutdown handler: the process ended inside a part. Keeps the part and the
 * last PHP error as the stop point, and logs them once per distinct failure.
 *
 * @return void
 */
function pg_job_part_shutdown()
{
    pg_job_part_reserve(false);
    pg_error_throws(false);

    $part = pg_job_part_current();

    if ($part === '') {
        return;
    }

    $stop = pg_job_stop_from_error($part, error_get_last(), time());

    pg_job_stop_state(function ($state) use ($stop) {
        $state = pg_job_stop_log_once($state, $stop, 'fatal', array());
        $state['stop'] = $stop;
        $state['cleared'] = 0;

        return $state;
    });
}

/**
 * Writes a failure to the site log unless the same one was written within
 * PG_JOB_STOP_RELOG, and notes it in the state.
 *
 * @param array    $state  pg_job_stop_normalize()
 * @param array    $record pg_job_stop_record()
 * @param string   $level  'error' (the job went on) or 'fatal' (it stopped)
 * @param string[] $trace  pg_error_trace_short()
 * @return array the state
 */
function pg_job_stop_log_once(array $state, array $record, $level, array $trace)
{
    $key = pg_job_stop_key($record);

    if (!pg_job_stop_log_due($state['logged'], $key, $record['at'])) {
        return $state;
    }

    $entry = pg_error_entry(
        $level,
        ($record['type'] !== '') ? $record['type'] : 'exit',
        'General job, part ' . $record['part'] . ': ' . (($record['message'] !== '') ? $record['message'] : 'the process ended without a PHP error'),
        $record['file'],
        $record['line'],
        $trace
    );

    // The part and the error only: a manager's run by hand leaves no address,
    // account or IP address in the line.
    $entry['method'] = 'CLI';
    $entry['url'] = '';
    $entry['user_id'] = 0;
    $entry['ip'] = '';

    pg_error_write($entry);

    $state['logged'] = pg_job_stop_logged($state['logged'], $key, $record['at']);

    return $state;
}

/**
 * Where the stop point and the log times are kept.
 *
 * @return string
 */
function pg_job_stop_path()
{
    return PG_FUNCTIONS_DIR . '/data/temp/job_stop.json';
}

/**
 * Read the state file, or change it under an exclusive lock.
 *
 * @param callable|null $change receives the normalized state, returns the new one
 * @return array the state (after the change); an empty one when the file
 *               cannot be read
 */
function pg_job_stop_state($change = null)
{
    $path = pg_job_stop_path();

    if ($change === null) {
        $text = is_file($path) ? @file_get_contents($path) : false;

        return pg_job_stop_normalize(is_string($text) ? json_decode($text, true) : null);
    }

    $directory = dirname($path);

    if (!is_dir($directory)) {
        @mkdir($directory, 0755, true);
    }

    $handle = @fopen($path, 'c+');

    if (!$handle) {
        return pg_job_stop_normalize(null);
    }

    if (!@flock($handle, LOCK_EX)) {
        fclose($handle);

        return pg_job_stop_normalize(null);
    }

    $text = stream_get_contents($handle);
    $state = pg_job_stop_normalize(call_user_func($change, pg_job_stop_normalize(is_string($text) ? json_decode($text, true) : null)));

    ftruncate($handle, 0);
    rewind($handle);
    fwrite($handle, (string) json_encode($state, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR));
    fflush($handle);
    flock($handle, LOCK_UN);
    fclose($handle);

    return $state;
}

/**
 * The stop point System Status shows, null for none.
 *
 * @return array|null pg_job_stop_record()
 */
function pg_job_stop_now()
{
    if (!is_file(pg_job_stop_path())) {
        return null;
    }

    $state = pg_job_stop_state();

    return pg_job_stop_shown($state) ? $state['stop'] : null;
}

/**
 * A state as read from the file, every key present and typed. Pure.
 *
 * - stop     the last stop point (pg_job_stop_record()), null for none
 * - cleared  when a later tick reached the end of the parts, 0 while not
 * - logged   failure key => when it was last written to the site log
 *
 * @param mixed $state
 * @return array
 */
function pg_job_stop_normalize($state)
{
    $state = is_array($state) ? $state : array();
    $stop = null;

    if (isset($state['stop']) && is_array($state['stop']) && isset($state['stop']['part'])) {
        $stop = pg_job_stop_record(
            $state['stop']['part'],
            isset($state['stop']['type']) ? $state['stop']['type'] : '',
            isset($state['stop']['message']) ? $state['stop']['message'] : '',
            isset($state['stop']['file']) ? $state['stop']['file'] : '',
            isset($state['stop']['line']) ? $state['stop']['line'] : 0,
            isset($state['stop']['at']) ? $state['stop']['at'] : 0
        );
    }

    $logged = array();

    if (isset($state['logged']) && is_array($state['logged'])) {
        foreach ($state['logged'] as $key => $at) {
            if (is_string($key) && (preg_match('/^[a-f0-9]{16}$/', $key) === 1)) {
                $logged[$key] = (int) $at;
            }
        }
    }

    return array(
        'stop'    => $stop,
        'cleared' => isset($state['cleared']) ? (int) $state['cleared'] : 0,
        'logged'  => $logged,
    );
}

/**
 * One failure of a part, as it is kept: no request data. Pure.
 *
 * @param string     $part
 * @param string     $type    the PHP error type or the Throwable's class; '' for none
 * @param string     $message cut to 500 characters, PHP's stack trace left out
 * @param string     $file
 * @param int|string $line
 * @param int        $at
 * @return array{part:string,type:string,message:string,file:string,line:int,at:int}
 */
function pg_job_stop_record($part, $type, $message, $file, $line, $at)
{
    $message = trim((string) preg_replace('/\s*Stack trace:.*$/s', '', (string) $message));

    if (function_exists('mb_substr')) {
        $message = mb_substr($message, 0, 500, 'UTF-8');
    } else {
        $message = substr($message, 0, 500);
    }

    return array(
        'part'    => substr((string) $part, 0, 64),
        'type'    => substr((string) $type, 0, 64),
        'message' => $message,
        'file'    => substr((string) $file, 0, 255),
        'line'    => (int) $line,
        'at'      => (int) $at,
    );
}

/**
 * The stop point for a process that ended inside a part, from
 * error_get_last(): a fatal error is kept with its type, message, file and
 * line; anything else (no error, a warning left from earlier) means the part
 * ended the process without one, as exit() does. Pure.
 *
 * @param string     $part
 * @param array|null $error error_get_last()
 * @param int        $at
 * @return array pg_job_stop_record()
 */
function pg_job_stop_from_error($part, $error, $at)
{
    $fatal = E_ERROR | E_PARSE | E_CORE_ERROR | E_COMPILE_ERROR | E_USER_ERROR | E_RECOVERABLE_ERROR;

    if (!is_array($error) || !(((int) (isset($error['type']) ? $error['type'] : 0)) & $fatal)) {
        return pg_job_stop_record($part, '', '', '', 0, $at);
    }

    return pg_job_stop_record(
        $part,
        pg_error_type_name((int) $error['type']),
        isset($error['message']) ? $error['message'] : '',
        isset($error['file']) ? $error['file'] : '',
        isset($error['line']) ? $error['line'] : 0,
        $at
    );
}

/**
 * The key a failure is logged once under: the part and the error, not the
 * time. Pure.
 *
 * @param array $record pg_job_stop_record()
 * @return string 16 hex characters
 */
function pg_job_stop_key(array $record)
{
    return substr(sha1($record['part'] . '|' . $record['type'] . '|' . $record['file'] . ':' . (int) $record['line'] . '|' . $record['message']), 0, 16);
}

/**
 * Whether a failure goes to the site log now: the first time, and again
 * once PG_JOB_STOP_RELOG has passed since it was last written. Pure.
 *
 * @param array<string,int> $logged key => when last written
 * @param string            $key    pg_job_stop_key()
 * @param int               $now
 * @return bool
 */
function pg_job_stop_log_due(array $logged, $key, $now)
{
    return !isset($logged[$key]) || (((int) $now - (int) $logged[$key]) >= PG_JOB_STOP_RELOG);
}

/**
 * The log times after a failure was written: its own time set, times past
 * PG_JOB_STOP_RELOG dropped, at most the 20 newest kept. Pure.
 *
 * @param array<string,int> $logged
 * @param string            $key
 * @param int               $now
 * @return array<string,int>
 */
function pg_job_stop_logged(array $logged, $key, $now)
{
    $logged[(string) $key] = (int) $now;

    foreach ($logged as $logged_key => $at) {
        if (((int) $now - (int) $at) >= PG_JOB_STOP_RELOG) {
            unset($logged[$logged_key]);
        }
    }

    arsort($logged);

    return array_slice($logged, 0, 20, true);
}

/**
 * Whether the kept stop point is still the news: there is one, and no tick
 * has reached the end of the parts since. Pure.
 *
 * @param array $state pg_job_stop_normalize()
 * @return bool
 */
function pg_job_stop_shown(array $state)
{
    return is_array($state['stop']) && ((int) $state['cleared'] < (int) $state['stop']['at']);
}

/**
 * The stop point as one line: "Stopped in: <part> — <error>", the file
 * relative to the software directory. Pure but for lang().
 *
 * @param array  $stop pg_job_stop_record()
 * @param string $root the software directory, cut from the file's path
 * @return string
 */
function pg_job_stop_text(array $stop, $root = PG_FUNCTIONS_DIR)
{
    if ($stop['message'] === '') {
        return lang(array(
            'string' => 'Stopped in: {var:1} — the process ended without a PHP error',
            'vars'   => array($stop['part']),
        ));
    }

    $file = str_replace('\\', '/', $stop['file']);
    $root = rtrim(str_replace('\\', '/', (string) $root), '/') . '/';

    if (($root !== '/') && (strpos($file, $root) === 0)) {
        $file = substr($file, strlen($root));
    }

    $error = (($stop['type'] !== '') ? $stop['type'] . ': ' : '') . $stop['message'];

    if ($file !== '') {
        $error .= ' (' . $file . ':' . (int) $stop['line'] . ')';
    }

    return lang(array(
        'string' => 'Stopped in: {var:1} — {var:2}',
        'vars'   => array($stop['part'], $error),
    ));
}
