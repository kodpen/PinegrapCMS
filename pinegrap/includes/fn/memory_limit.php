<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * PHP's memory_limit for one request: the room a heavy request asks for, the
 * advice to a host whose settings are too small, and what a panel request
 * says when the memory ran out.
 *
 * Loaded by path where it is asked, not by functions.php: api.php needs it
 * before the request's body is read.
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

/** The room a request that loads the Workspace, the API or the job needs. */
define('PG_MEMORY_LIMIT_HEAVY', 268435456);

/**
 * A memory_limit value in bytes, 0 for no limit (-1, empty). Pure.
 *
 * @param mixed $value as ini_get() gives it: 128M, 1G, 134217728
 * @return int
 */
function pg_memory_limit_bytes($value)
{
    $value = trim((string) $value);
    $units = array('k' => 1024, 'm' => 1048576, 'g' => 1073741824);
    $unit = strtolower(substr($value, -1));

    return max(0, (int) ((float) $value * (isset($units[$unit]) ? $units[$unit] : 1)));
}

/**
 * The limit in force now, in bytes; 0 for none, or where PHP does not say.
 *
 * @return int
 */
function pg_memory_limit_now()
{
    return function_exists('ini_get') ? pg_memory_limit_bytes(@ini_get('memory_limit')) : 0;
}

/**
 * The limit the host gave this request, before pg_memory_limit_raise()
 * changed it.
 *
 * @return int bytes, 0 for none
 */
function pg_memory_limit_given()
{
    static $given = null;

    if ($given === null) {
        $given = pg_memory_limit_now();
    }

    return $given;
}

/**
 * Raises memory_limit for this request when it is lower. A limit is a
 * ceiling, not a reservation: the request takes no more than it uses. Never
 * lowers it and leaves "no limit" alone. A host may forbid the change.
 *
 * @param int $bytes
 * @return bool whether the request has that much room now
 */
function pg_memory_limit_raise($bytes = PG_MEMORY_LIMIT_HEAVY)
{
    $given = pg_memory_limit_given();
    $now = pg_memory_limit_now();

    if (($given === 0) || ($now === 0) || ($now >= $bytes)) {
        return true;
    }

    if (function_exists('ini_set')) {
        @pg_ini_set('memory_limit', (string) (int) $bytes);
    }

    $now = pg_memory_limit_now();

    return ($now === 0) || ($now >= $bytes);
}

/**
 * What the installer and System Status advise about OPcache and
 * memory_limit, '' when there is nothing to advise. Pure but for lang().
 *
 * @param bool $opcache whether OPcache runs for the site's requests
 * @param int  $limit   the host's memory_limit in bytes, 0 for none
 * @param bool $raised  whether Pinegrap can raise the limit itself
 * @return string
 */
function pg_memory_limit_advice($opcache, $limit, $raised = true)
{
    if ($opcache) {
        return '';
    }

    if (($limit === 0) || ($limit >= PG_MEMORY_LIMIT_HEAVY)) {
        return lang('OPcache is off. Turn it on: pages are then answered faster and take less memory.');
    }

    $advice = lang('OPcache is off and memory_limit is below 256M. Turn OPcache on (recommended), or raise memory_limit to 256M.')
        . ' ' . lang('Another application in the same PHP pool can leave a page less room than the limit says.');

    if (!$raised) {
        $advice .= ' ' . lang('This server does not let Pinegrap raise the limit itself, so large screens can stop without an answer.');
    }

    return $advice;
}

/**
 * Whether a fatal error's message says the memory ran out. Pure.
 *
 * @param string $message error_get_last()'s
 * @return bool
 */
function pg_memory_limit_ran_out($message)
{
    return (strpos((string) $message, 'Allowed memory size of ') === 0) || (strpos((string) $message, 'Out of memory') === 0);
}

/**
 * Answers a panel request that ran out of memory with one sentence instead
 * of a blank page: JSON where the panel's scripts asked, text otherwise.
 * Nothing once the answer has begun.
 *
 * @return void
 */
function pg_memory_limit_answer()
{
    if (headers_sent()) {
        return;
    }

    while ((ob_get_level() > 0) && @ob_end_clean()) {
        continue;
    }

    $sentence = lang('This server ran out of memory before the page was ready. Ask your host to turn OPcache on, or to raise memory_limit to 256M.');
    $json = (basename((string) ($_SERVER['SCRIPT_NAME'] ?? '')) === 'api.php');

    http_response_code(500);
    header('Content-Type: ' . ($json ? 'application/json' : 'text/plain; charset=utf-8'));

    echo $json ? json_encode(array('status' => 'error', 'message' => $sentence)) : $sentence;
}

/**
 * Whether a load of $need bytes fits under the limit. Pure.
 *
 * The limit is held against what PHP took from the system. A worker of PHP 7
 * that served a request before reuses the memory it kept without counting it,
 * so there the taken figure is the smaller one and the true one.
 *
 * @param int $limit in bytes, 0 for none
 * @param int $used  memory_get_usage()
 * @param int $taken memory_get_usage(true)
 * @param int $need
 * @return bool
 */
function pg_memory_limit_fits($limit, $used, $taken, $need)
{
    return ($limit === 0) || (($limit - min($used, $taken)) >= $need);
}

/**
 * The size of the source files a loader's require_once lines name and this
 * request has not read yet. Pure but for the files.
 *
 * @param string $loader the loader's path
 * @param string $root   the folder PG_FUNCTIONS_DIR stands for
 * @param array  $read   get_included_files()
 * @return int bytes
 */
function pg_memory_limit_unread($loader, $root, array $read)
{
    $bytes = 0;
    $read = array_flip($read);

    if (!preg_match_all('~^require_once\(PG_FUNCTIONS_DIR \. \'(/[^\']+)\'\);~m', (string) @file_get_contents($loader), $found)) {
        return 0;
    }

    foreach ($found[1] as $file) {
        $path = realpath($root . $file);

        if (($path !== false) && !isset($read[$path])) {
            $bytes += (int) @filesize($path);
        }
    }

    return $bytes;
}

/**
 * Answers staff with what to ask the host for, and ends the request, when a
 * loader's files cannot fit: builds of PHP 7.1, 7.4 and 8.1 run no shutdown
 * function after a memory error, so nothing can be said once it happened.
 * Returns when they fit, when the answer has begun, for a visitor and a job.
 *
 * @param string      $loader  the path of the file with the require_once lines
 * @param bool|null   $opcache whether OPcache holds the code, null to look
 * @param string      $sapi
 * @return void
 */
function pg_memory_limit_load($loader, $opcache = null, $sapi = PHP_SAPI)
{
    $limit = pg_memory_limit_now();

    if (($limit === 0) || ($limit >= PG_MEMORY_LIMIT_HEAVY) || ($sapi === 'cli') || !defined('USER_ROLE') || ((int) USER_ROLE >= 3) || headers_sent()) {
        return;
    }

    if (($opcache === null) ? pg_lang_cache_useful() : $opcache) {
        return;
    }

    // Compiled code takes at least 4.3 times its source, and the lightest
    // screen some 3.5 MB of its own: the lowest figures measured on PHP 7.4
    // to 8.6, so a request that would have been served is not stopped.
    $need = (int) (pg_memory_limit_unread($loader, PG_FUNCTIONS_DIR, get_included_files()) * 4.3) + 3670016;

    if (pg_memory_limit_fits($limit, memory_get_usage(), memory_get_usage(true), $need)) {
        return;
    }

    pg_error_write(pg_error_entry(
        'fatal',
        'E_ERROR',
        'The memory limit of ' . (int) ($limit / 1048576) . ' MB leaves no room to load ' . basename(dirname($loader)) . '/' . basename($loader) . '.',
        $loader,
        0,
        array()));

    pg_memory_limit_answer();

    exit;
}
