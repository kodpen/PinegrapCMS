<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Panel JavaScript errors: the record the panel's listeners send to
 * js_error_report.php, folded and counted per signature in a file.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// A panel screen's script error reaches nobody: the browser prints it in a
// console the operator never opens. The panel (assets/js/backend.src.js)
// posts each one, at most ten a browser session, to js_error_report.php,
// which folds it here into a signature and counts it in
// data/temp/js_errors.json. Site Log shows the counts to administrators.
//
// What is kept is a signature, never the error as it came: the message with
// numbers, quoted values, addresses, e-mail addresses and server paths
// folded away, the script as a path under the software directory (or the
// host of a script from elsewhere), the function the first stack frame
// names, and the screen's script name. No query string, no user, no IP
// address. No table: a counter file, capped like the CSP reports
// (waf_csp_report_store()), so telemetry can never fill a disk.

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * How many reports one panel session may send. The browser holds the same
 * number (backend.src.js); the session counter is what a script that skips
 * the browser's count still meets.
 *
 * @return int
 */
function pg_js_error_session_limit()
{
    return 10;
}

/**
 * Whether a session that has sent $sent reports may send one more.
 *
 * @param mixed $sent
 * @param int   $limit
 * @return bool
 */
function pg_js_error_cap_allows($sent, $limit = 10)
{
    return ((int) $sent >= 0) && ((int) $sent < (int) $limit);
}

/**
 * Whether a session may send one more report of the same signature: three of
 * its ten places at most, so a fault that comes back on every page does not
 * hide the next one. The browser holds the same number (backend.src.js).
 *
 * @param mixed  $sent       signature => reports taken in this session
 * @param string $signature  from pg_js_error_signature()
 * @return bool
 */
function pg_js_error_same_allows($sent, $signature)
{
    return pg_js_error_cap_allows((is_array($sent) && isset($sent[$signature])) ? $sent[$signature] : 0, 3);
}

/**
 * Whether a message is the browser's own notice that it put a resize off to
 * the next frame, which it raises as an "error" event though nothing failed.
 * The two sentences alone, whole: an error thrown inside an observer's
 * function names ResizeObserver too and is a fault.
 *
 * @param mixed $message
 * @return bool
 */
function pg_js_error_is_browser_notice($message)
{
    return preg_match('/^ResizeObserver loop (?:completed with undelivered notifications|limit exceeded)\.?$/D', pg_js_error_clean_text($message)) === 1;
}

/**
 * The largest request body the collector reads. A real report is well under
 * two kilobytes: a message, a script address and a few stack lines.
 *
 * @return int
 */
function pg_js_error_max_body()
{
    return 4096;
}

/**
 * Text as valid UTF-8 on one line: invalid bytes become U+FFFD, control
 * characters and runs of white space one space.
 *
 * @param mixed $text
 * @return string
 */
function pg_js_error_clean_text($text)
{
    if (!is_string($text)) {
        return '';
    }

    $text = htmlspecialchars_decode(htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), ENT_QUOTES);

    return trim((string) preg_replace('/[\s\x00-\x1F\x7F]+/u', ' ', $text));
}

/**
 * The message of an error as a signature part: what stays the same each time
 * the same fault happens, and nothing that names a person, a server or a
 * record. Addresses, query strings, e-mail addresses, IP addresses, quoted
 * values, server paths, licence keys and tokens are folded to a placeholder,
 * numbers to N. Chrome's "Uncaught " is
 * dropped so the same fault from two browsers counts once.
 *
 * "Uncaught TypeError: Cannot read properties of undefined (reading 'a@b.c')"
 * becomes "TypeError: Cannot read properties of undefined (reading '?')".
 *
 * @param mixed $message
 * @return string at most 300 characters
 */
function pg_js_error_fold_message($message)
{
    $text = pg_js_error_clean_text($message);
    $text = (string) preg_replace('/^Uncaught (?:\(in promise\) )?/i', '', $text);

    $text = (string) preg_replace('#\b[a-z][a-z0-9+.\-]*://\S+#i', '<url>', $text);
    $text = (string) preg_replace('#\?[^\s\'"`<>()]*=[^\s\'"`<>()]*#', '?<query>', $text);
    // A name=value pair outside a query string ("token=…&x=1") keeps its name.
    $text = (string) preg_replace('/\b([A-Za-z_][\w\-]*)=(?!=)[^\s&\'"`<>(),;=]+/', '$1=?', $text);
    $text = (string) preg_replace('/[^\s@\'"`<>()]+@[^\s@\'"`<>()]+\.[a-z]{2,}/i', '<email>', $text);
    // An IPv6 address holds a digit, so a name pair such as Feed::add stays.
    $text = (string) preg_replace('/(?<![\w:])(?=[0-9a-f:]*\d)[0-9a-f]{0,4}(?::[0-9a-f]{0,4}){2,7}(?![\w:])/i', '<ip>', $text);
    $text = (string) preg_replace('/\b\d{1,3}(?:\.\d{1,3}){3}\b/', '<ip>', $text);
    $text = (string) preg_replace(array('/\'[^\']*\'/', '/"[^"]*"/', '/`[^`]*`/'), array('\'?\'', '"?"', '`?`'), $text);
    $text = (string) preg_replace('#(?:\b[A-Za-z]:[\\\\/]|(?<![\w.<])/)(?:[^\s/\\\\:\'"`]+[/\\\\])+[^\s\'"`:,;)]*#', '<path>', $text);
    // A licence key (with or without its dashes), then tokens: hexadecimal
    // runs of 12 or more and runs of 16 or more letters and digits.
    $text = (string) preg_replace('/\b[0-9A-HJKMNP-TV-Z]{4}(?:-[0-9A-HJKMNP-TV-Z]{4}){3}\b/i', '<key>', $text);
    $text = (string) preg_replace('/\b[0-9A-HJKMNP-TV-Z]{16}\b/', '<key>', $text);
    $text = (string) preg_replace('/\b(?=[0-9a-f]*\d)[0-9a-f]{12,}\b/i', 'X', $text);
    $text = (string) preg_replace('/\b(?=[A-Za-z0-9]*\d)(?=[A-Za-z0-9]*[A-Za-z])[A-Za-z0-9]{16,}\b/', 'X', $text);
    // Keys and ids whose parts are joined by underscores or dashes (an API
    // key, a JWT's parts, a UUID, a session id): 20 or more characters with
    // four digits or more, so a script's name such as render_widget_v2 stays.
    $text = (string) preg_replace('/(?<![A-Za-z0-9_\-])(?=(?:[A-Za-z_\-]*\d){4})(?=[0-9_\-]*[A-Za-z])[A-Za-z0-9_\-]{20,}(?![A-Za-z0-9_\-])/', 'X', $text);
    $text = (string) preg_replace('/\b\d+(?:\.\d+)?\b/', 'N', $text);
    $text = trim((string) preg_replace('/\s+/', ' ', $text));

    if ($text === '') {
        return '';
    }

    return (string) preg_replace('/^(.{0,300}).*$/us', '$1', $text);
}

/**
 * The script an error came from, as a signature part: a path under the
 * software directory ("assets/js/backend.min.js", "view_log.php" for a
 * screen's inline script), the host alone for a script from elsewhere, never
 * a query string or a fragment. A browser extension's script is not the
 * panel's fault: false, and nothing is stored.
 *
 * @param mixed  $url            the address the browser named
 * @param string $software_path  PATH . SOFTWARE_DIRECTORY, e.g. "/pinegrap"
 * @param string $host           this site's host name
 * @return string|false
 */
function pg_js_error_source($url, $software_path, $host)
{
    $url = pg_js_error_clean_text($url);

    if ($url === '') {
        return '';
    }

    if (preg_match('#^(?:chrome|moz|safari|safari-web|ms-browser)-extension:#i', $url)) {
        return false;
    }

    $parts = @parse_url($url);

    if (!is_array($parts)) {
        return '';
    }

    // HTTP_HOST carries the port of a site served on one ("localhost:8080");
    // parse_url() gives the script's host without it.
    $site_host = @parse_url('//' . (string) $host, PHP_URL_HOST);
    $site_host = is_string($site_host) ? $site_host : (string) $host;

    if (!empty($parts['host']) && (strtolower($parts['host']) !== strtolower($site_host))) {
        return substr(strtolower((string) preg_replace('/[^a-z0-9.\-]/i', '', $parts['host'])), 0, 120);
    }

    if (isset($parts['scheme']) && !in_array(strtolower($parts['scheme']), array('http', 'https'), true)) {
        return substr(strtolower((string) preg_replace('/[^a-z0-9.\-]/i', '', $parts['scheme'])), 0, 32);
    }

    $path = isset($parts['path']) ? (string) $parts['path'] : '';
    $base = rtrim((string) $software_path, '/') . '/';

    if (($path === '') || (strpos($path, $base) !== 0)) {
        return '(site)';
    }

    $relative = (string) preg_replace('#[^A-Za-z0-9_.\-/]#', '', substr($path, strlen($base)));

    if (($relative === '') || (strpos($relative, '..') !== false)) {
        return '(site)';
    }

    return substr($relative, 0, 160);
}

/**
 * The first frame of a stack, as Chrome ("    at name (url:1:2)") or Firefox
 * and Safari ("name@url:1:2") write it: the function's name and the frame's
 * address. An anonymous frame gives an empty name.
 *
 * @param mixed $stack
 * @return array array('function' => string, 'url' => string, 'line' => int, 'column' => int)
 */
function pg_js_error_first_frame($stack)
{
    $frame = array('function' => '', 'url' => '', 'line' => 0, 'column' => 0);

    if (!is_string($stack) || $stack === '') {
        return $frame;
    }

    foreach (preg_split('/\r\n|\r|\n/', $stack) as $line) {
        $line = trim($line);
        $name = '';
        $where = '';

        if (preg_match('/^at (?:async )?(.+?) \((.*)\)$/', $line, $m)) {
            $name = $m[1];
            $where = $m[2];
        } elseif (preg_match('/^at (?:async )?(\S+)$/', $line, $m)) {
            $where = $m[1];
        } elseif (preg_match('/^([^@\s]*)@(.+)$/', $line, $m)) {
            $name = $m[1];
            $where = $m[2];
        } else {
            continue;
        }

        if (preg_match('/^(.*?):(\d+)(?::(\d+))?$/', $where, $w)) {
            $frame['url'] = $w[1];
            $frame['line'] = (int) $w[2];
            $frame['column'] = isset($w[3]) ? (int) $w[3] : 0;
        } else {
            $frame['url'] = $where;
        }

        $frame['function'] = substr((string) preg_replace('/[^A-Za-z0-9_$.<>\/\[\]]/', '', $name), 0, 80);

        return $frame;
    }

    return $frame;
}

/**
 * The screen an error happened on, as its script name ("view_log.php"); the
 * rest of the address (folders above it, the query string) is left out.
 *
 * @param mixed $pathname
 * @return string
 */
function pg_js_error_screen($pathname)
{
    $path = @parse_url(pg_js_error_clean_text($pathname), PHP_URL_PATH);
    $name = is_string($path) ? basename($path) : '';

    return preg_match('/^[A-Za-z0-9_\-]{1,80}\.php$/', $name) ? $name : '';
}

/**
 * One report as the panel sent it, turned into the record that is counted.
 *
 * @param mixed  $data           the decoded body
 * @param string $software_path  PATH . SOFTWARE_DIRECTORY
 * @param string $host           this site's host name
 * @return array|false array('k', 'm', 's', 'fn', 'ln', 'sc'), false when nothing is worth keeping
 */
function pg_js_error_record($data, $software_path, $host)
{
    if (!is_array($data)) {
        return false;
    }

    $kind = (isset($data['kind']) && ($data['kind'] === 'rejection')) ? 'rejection' : 'error';
    $message = pg_js_error_fold_message(isset($data['message']) ? $data['message'] : '');

    if (($message === '') || pg_js_error_is_browser_notice($data['message'])) {
        return false;
    }

    $frame = pg_js_error_first_frame(isset($data['stack']) ? $data['stack'] : '');
    $file = (isset($data['file']) && is_string($data['file']) && ($data['file'] !== '')) ? $data['file'] : $frame['url'];
    $source = pg_js_error_source($file, $software_path, $host);

    // A script of another origin reports only "Script error." and no file:
    // there is nothing in it to find.
    if (($source === false) || (($source === '') && preg_match('/^Script error\.?$/i', $message))) {
        return false;
    }

    $line = (isset($data['line']) && is_numeric($data['line'])) ? (int) $data['line'] : $frame['line'];
    $column = (isset($data['column']) && is_numeric($data['column'])) ? (int) $data['column'] : $frame['column'];

    if (($line <= 0) && ($frame['line'] > 0)) {
        $line = $frame['line'];
        $column = $frame['column'];
    }

    $line = max(0, min($line, 9999999));
    $column = max(0, min($column, 9999999));

    return array(
        'k'  => $kind,
        'm'  => $message,
        's'  => $source,
        'fn' => $frame['function'],
        'ln' => $line . ($column > 0 ? ':' . $column : ''),
        'sc' => pg_js_error_screen(isset($data['screen']) ? $data['screen'] : ''),
    );
}

/**
 * The signature a record is counted under: kind, folded message, script and
 * function. The line is kept beside it, not in it, so a rebuilt bundle whose
 * lines moved still counts the same fault once.
 *
 * @param array $record
 * @return string
 */
function pg_js_error_signature(array $record)
{
    return sha1((isset($record['k']) ? $record['k'] : '') . '|' . (isset($record['m']) ? $record['m'] : '') . '|'
        . (isset($record['s']) ? $record['s'] : '') . '|' . (isset($record['fn']) ? $record['fn'] : ''));
}

/**
 * Most seen first; at an equal count the most recently seen first, so the
 * cap and the screen's list cut the oldest signatures, not the newest.
 */
function pg_js_error_compare($a, $b)
{
    $order = (int) $b['n'] - (int) $a['n'];

    return ($order !== 0) ? $order : (int) (isset($b['l']) ? $b['l'] : 0) - (int) (isset($a['l']) ? $a['l'] : 0);
}

/**
 * The signatures shown or kept when there are more than $limit: a fifth of
 * the places (at least one) go to the newest faults by first seen, the rest
 * to the most counted (pg_js_error_compare()). The result is in
 * pg_js_error_compare() order and keeps the keys. Without the newest share,
 * a fault seen for the first time could never pass 50 older ones seen twice.
 * Pure.
 *
 * @param array[] $entries
 * @param int     $limit
 * @return array[]
 */
function pg_js_error_pick(array $entries, $limit)
{
    $limit = max(0, (int) $limit);

    if (count($entries) > $limit) {
        $newest = $entries;

        uasort($newest, function ($a, $b) {
            $first_a = (int) (isset($a['f']) ? $a['f'] : (isset($a['l']) ? $a['l'] : 0));
            $first_b = (int) (isset($b['f']) ? $b['f'] : (isset($b['l']) ? $b['l'] : 0));

            return ($first_a !== $first_b) ? $first_b - $first_a : pg_js_error_compare($a, $b);
        });

        $kept = array_slice($newest, 0, ($limit > 0) ? max(1, intdiv($limit, 5)) : 0, true);
        $rest = array_diff_key($entries, $kept);

        uasort($rest, 'pg_js_error_compare');

        $entries = $kept + array_slice($rest, 0, $limit - count($kept), true);
    }

    uasort($entries, 'pg_js_error_compare');

    return $entries;
}

/**
 * Count one record into a store: a known signature adds one and takes the
 * record's line and screen as the latest; signatures not seen for thirty
 * days go, and past 200 the least seen.
 *
 * @param mixed $store  the decoded file, or anything else for an empty one
 * @param array $record from pg_js_error_record()
 * @param int   $now
 * @return array
 */
function pg_js_error_merge($store, array $record, $now)
{
    if (!is_array($store) || !isset($store['entries']) || !is_array($store['entries'])) {
        $store = array('entries' => array());
    }

    $key = pg_js_error_signature($record);

    if (isset($store['entries'][$key]) && is_array($store['entries'][$key])) {
        $store['entries'][$key]['n'] = (int) $store['entries'][$key]['n'] + 1;
        $store['entries'][$key]['ln'] = $record['ln'];
        $store['entries'][$key]['sc'] = $record['sc'];
        $store['entries'][$key]['l'] = $now;
    } else {
        $store['entries'][$key] = $record + array('n' => 1, 'f' => $now, 'l' => $now);
    }

    $cutoff = $now - (30 * 86400);

    foreach ($store['entries'] as $entry_key => $entry) {
        if (!is_array($entry) || !isset($entry['l']) || ((int) $entry['l'] < $cutoff)) {
            unset($store['entries'][$entry_key]);
        }
    }

    // Past 200 the store keeps what pg_js_error_pick() keeps: the newest
    // faults hold a fifth of the places, so in a store full of faults seen
    // twice a new one, and the new one before it, are not dropped at once.
    if (count($store['entries']) > 200) {
        $store['entries'] = pg_js_error_pick($store['entries'], 200);
    }

    return $store;
}

/**
 * @return string
 */
function pg_js_error_file()
{
    return PG_FUNCTIONS_DIR . '/data/temp/js_errors.json';
}

/**
 * Count one record into data/temp/js_errors.json under a lock.
 *
 * @param array       $record
 * @param string|null $file  for tests; the site's file by default
 * @return bool
 */
function pg_js_error_store(array $record, $file = null)
{
    $file = ($file === null) ? pg_js_error_file() : $file;
    $dir = dirname($file);

    if (!@is_dir($dir) && !@mkdir($dir, 0755, true)) {
        return false;
    }

    $handle = @fopen($file, 'c+');

    if (!$handle) {
        return false;
    }

    if (!@flock($handle, LOCK_EX)) {
        @fclose($handle);
        return false;
    }

    $store = pg_js_error_merge(json_decode((string) @stream_get_contents($handle), true), $record, time());

    @ftruncate($handle, 0);
    @rewind($handle);
    @fwrite($handle, (string) json_encode($store));
    @fflush($handle);
    @flock($handle, LOCK_UN);
    @fclose($handle);

    return true;
}

/**
 * The counted signatures, most seen first, the newest first among equals. A
 * browser's notice counted before the collector left them out is passed over;
 * it leaves the file with its thirty days.
 *
 * @param string|null $file
 * @return array
 */
function pg_js_error_read($file = null)
{
    $file = ($file === null) ? pg_js_error_file() : $file;

    if (!@is_file($file)) {
        return array();
    }

    // A shared lock: a report being written (truncated, then rewritten under
    // pg_js_error_store()'s lock) is never read half way as no reports.
    $handle = @fopen($file, 'r');

    if (!$handle) {
        return array();
    }

    $locked = @flock($handle, LOCK_SH);
    $store = json_decode((string) @stream_get_contents($handle), true);

    if ($locked) {
        @flock($handle, LOCK_UN);
    }

    @fclose($handle);

    if (!is_array($store) || empty($store['entries']) || !is_array($store['entries'])) {
        return array();
    }

    $entries = array();

    foreach ($store['entries'] as $entry) {
        if (is_array($entry) && isset($entry['m'], $entry['n'], $entry['l']) && !pg_js_error_is_browser_notice($entry['m'])) {
            $entries[] = $entry;
        }
    }

    usort($entries, 'pg_js_error_compare');

    return $entries;
}

/**
 * Delete the counts. True when there was a file and it is gone.
 *
 * @return bool
 */
function pg_js_error_clear()
{
    $file = pg_js_error_file();

    return @is_file($file) && @unlink($file);
}
