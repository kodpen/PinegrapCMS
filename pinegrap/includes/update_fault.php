<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The answer of a request to api.php that failed because the software files
 * were replaced under it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// An update, Repair Software and a rollback rename the new files over the old
// ones (pg_extract_archive(), includes/fn/update.php). A request that loaded
// some files before that and the rest after it holds the code of two
// versions and can end in a fatal error: "Call to undefined function". It is
// no fault of the site, and the next try works; so it is answered with 503
// and Retry-After instead of 500. The error is logged as any other.
//
// Nothing is looked up until a request has failed. What the replacement is
// doing is read from what it keeps anyway in data/temp: the claim of the run
// (update_files_run.json, its phase and its last sign of work) and the lock
// it holds while it works (update_files.lock), which ends with its process.
//
// This file is loaded before init.php and may be the only one of its version:
// it calls no function of another file without asking for it.

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// Seconds the caller is asked to wait: placing the files takes a few.
define('PG_UPDATE_FAULT_RETRY_AFTER', 30);

// Where a file cannot be locked, how long the last sign of work counts.
define('PG_UPDATE_FAULT_UNLOCKED', 120);

/**
 * Answers this request with 503 when it fails in a file replacement. An
 * uncaught Error asks through pg_error_uncaught(); any other fatal error, and
 * an Error before the handlers are installed, is seen at shutdown.
 *
 * @return void
 */
function pg_update_fault_guard()
{
    pg_update_fault_guarded(true);

    register_shutdown_function(function () {
        // Registered again, so it runs after the functions that log the error
        // or answer it themselves.
        register_shutdown_function(function () {
            $error = error_get_last();

            if (is_array($error) && pg_update_fault_fits((int) $error['type'], (string) $error['message'])) {
                pg_update_fault_answer();
            }
        });
    });
}

/**
 * Whether pg_update_fault_guard() was called in this request.
 *
 * @param bool $set
 * @return bool
 */
function pg_update_fault_guarded($set = false)
{
    static $guarded = false;

    if ($set) {
        $guarded = true;
    }

    return $guarded;
}

/**
 * Whether the error that ended a request can come from files of two versions.
 * Memory, the time limit and an exception somebody threw cannot. Pure.
 *
 * @param int    $type    error_get_last()'s
 * @param string $message
 * @return bool
 */
function pg_update_fault_fits($type, $message)
{
    if (!((int) $type & (E_ERROR | E_PARSE | E_COMPILE_ERROR | E_RECOVERABLE_ERROR))) {
        return false;
    }

    if (preg_match('/^(Allowed memory size|Out of memory|Maximum execution time)/', (string) $message)) {
        return false;
    }

    return !preg_match('/^Uncaught (?!\S*Error\b)/', (string) $message);
}

/**
 * Whether the files were being replaced while this request ran: the run is
 * placing them now, or it ended after the request began. Pure.
 *
 * @param mixed     $claim   the decoded update_files_run.json
 * @param bool|null $locked  whether a process holds the run's lock, null when
 *                           this server cannot tell
 * @param int       $started when the request began
 * @param int       $now
 * @return bool
 */
function pg_update_fault_replacing($claim, $locked, $started, $now)
{
    // Unpacking and the checks before it change no file of the software.
    if (!is_array($claim) || !isset($claim['phase'], $claim['beat']) || ($claim['phase'] !== 'place')) {
        return false;
    }

    $beat = (int) $claim['beat'];

    if ($beat > ((int) $now + 60)) {
        return false;
    }

    if (isset($claim['finished'])) {
        return $beat >= (int) $started;
    }

    // Without the lock the process that placed the files is gone.
    if ($locked !== null) {
        return (bool) $locked;
    }

    return ((int) $now - $beat) < PG_UPDATE_FAULT_UNLOCKED;
}

/**
 * Whether another process holds the lock of the replacement.
 *
 * @param string $path
 * @return bool|null null when this server cannot tell
 */
function pg_update_fault_locked($path)
{
    $handle = @fopen($path, 'r');

    if (!$handle) {
        return null;
    }

    $held = 0;
    $taken = @flock($handle, LOCK_SH | LOCK_NB, $held);

    fclose($handle);

    return $taken ? false : ($held ? true : null);
}

/**
 * pg_update_fault_replacing() for this request, from the files of data/temp.
 *
 * @param string   $folder  data/temp
 * @param int      $started
 * @param int|null $now     time() when null
 * @return bool
 */
function pg_update_fault_now($folder, $started, $now = null)
{
    $claim = json_decode((string) @file_get_contents($folder . '/update_files_run.json'), true);

    if (!is_array($claim) || !isset($claim['phase']) || ($claim['phase'] !== 'place')) {
        return false;
    }

    return pg_update_fault_replacing(
        $claim,
        isset($claim['finished']) ? false : pg_update_fault_locked($folder . '/update_files.lock'),
        $started,
        ($now === null) ? time() : $now
    );
}

/**
 * The body, in the shape of api.php's errors. It says that the work may be
 * half done: the request ran until it failed. Pure but for the language.
 *
 * @return array
 */
function pg_update_fault_body()
{
    $message = 'The software was being updated while this request ran, so it was stopped. Try again in half a minute; if it was to save something, look first whether that was done.';

    // lang() may be what is missing or what failed.
    if (function_exists('lang')) {
        try {
            $message = (string) lang('The software was being updated while this request ran, so it was stopped. Try again in half a minute; if it was to save something, look first whether that was done.');
        } catch (Throwable $error) {
            // The English sentence stays.
        }
    }

    return array(
        'status' => 'error',
        'code' => 'updating',
        'message' => $message,
        'retry_after' => PG_UPDATE_FAULT_RETRY_AFTER,
    );
}

/**
 * Answers a guarded request that failed, when the files were being replaced
 * while it ran. Once headers are out the client holds part of an answer, and
 * nothing is added to it.
 *
 * @return bool false: not answered, the error is answered as any other
 */
function pg_update_fault_answer()
{
    static $answered = false;

    if ($answered) {
        return true;
    }

    if (!pg_update_fault_guarded() || headers_sent()) {
        return false;
    }

    $started = isset($_SERVER['REQUEST_TIME']) ? (int) $_SERVER['REQUEST_TIME'] : time();

    if (!pg_update_fault_now(PG_FUNCTIONS_DIR . '/data/temp', $started)) {
        return false;
    }

    $answered = true;

    while ((ob_get_level() > 0) && @ob_end_clean()) {
    }

    // The whole line: after a fatal error PHP has set a 500 line of its own,
    // which http_response_code() does not replace.
    header('HTTP/1.1 503 Service Unavailable', true, 503);
    header('Retry-After: ' . PG_UPDATE_FAULT_RETRY_AFTER);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');

    echo json_encode(pg_update_fault_body(), JSON_UNESCAPED_UNICODE);

    return true;
}
