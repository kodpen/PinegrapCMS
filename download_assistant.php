<?php
/**
 *
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Kodpen
 * @link        https://kodpen.com
 * @copyright   2016-2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 *
 */

// -----------------------------
// Variables
// -----------------------------
$is_installed = false;
$is_existing  = false;
$version      = '';

// The largest package accepted, counted while it arrives. A release is a
// fraction of this; the ceiling only stops an answer that never ends from
// filling the disk.
if (!defined('DA_PACKAGE_MAX_BYTES')) {
    define('DA_PACKAGE_MAX_BYTES', 300 * 1024 * 1024);
}

// The seconds one call of the download in parts fetches, short enough for a
// web server that gives a request 30 seconds, and the calls in a row that may
// stand still, or begin the package again, before the download is given up.
define('DA_PART_SECONDS', 10);
define('DA_PART_TRIES', 3);

/**
 * User agent for the requests this assistant makes to the software server.
 *
 * This file has to work on a server where Pinegrap is not installed yet, so it
 * cannot rely on pinegrap_user_agent() from waf.php — it uses that when the
 * installation is already there, and builds the same shape by hand when it is
 * not.
 *
 * Sending nothing is what breaks: a request with no User-Agent looks like an
 * anonymous client to the software server's own firewall and is rejected, so
 * install and update both fail with an error that points nowhere near
 * the real cause.
 */
function da_user_agent()
{
    if (function_exists('pinegrap_user_agent')) {
        return pinegrap_user_agent();
    }

    $version = defined('VERSION') ? VERSION : 'assistant';
    $host = isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : '';

    return 'Pinegrap/' . $version . ($host !== '' ? ' (+' . $host . ')' : '');
}

/**
 * Whether PHP has a certificate store of its own: curl.cainfo, or one of the
 * files and directories OpenSSL looks in. The offline half of the software's
 * pg_ca_bundle_php_store_present(): there is no probe here.
 */
function da_php_ca_store()
{
    $cainfo = trim((string) ini_get('curl.cainfo'));

    if ($cainfo !== '' && is_file($cainfo)) {
        return true;
    }

    if (!function_exists('openssl_get_cert_locations')) {
        return true;
    }

    $locations = openssl_get_cert_locations();

    foreach (array('ini_cafile', 'default_cert_file') as $key) {
        if (!empty($locations[$key]) && is_file($locations[$key])) {
            return true;
        }
    }

    foreach (array('ini_capath', 'default_cert_dir') as $key) {
        if (!empty($locations[$key]) && is_dir($locations[$key])) {
            return true;
        }
    }

    return false;
}

/**
 * The certificate file both downloaders verify against, or '' for the
 * library's default store.
 *
 * Chosen the way the software chooses it, without the probe: the
 * CURL_CA_BUNDLE override, else the shipped pinegrap/data/cacert.pem of an
 * earlier download when PHP has no store of its own.
 */
function da_ca_file()
{
    if (defined('CURL_CA_BUNDLE') && CURL_CA_BUNDLE !== '' && is_file(CURL_CA_BUNDLE)) {
        return CURL_CA_BUNDLE;
    }

    $shipped = dirname(__FILE__) . '/pinegrap/data/cacert.pem';

    if (!da_php_ca_store() && is_file($shipped)) {
        return $shipped;
    }

    return '';
}

/**
 * Whether the site opted out of certificate verification explicitly.
 */
function da_insecure_tls()
{
    return defined('ALLOW_INSECURE_UPDATE_TLS') && ALLOW_INSECURE_UPDATE_TLS === true;
}

/**
 * Apply TLS verification to a cURL handle.
 *
 * Standalone twin of pg_curl_tls() in functions.php, because this file has to
 * work before the software exists. Same reasoning: this is the channel that
 * carries executable code, so an unverified certificate here means anyone able
 * to intercept the connection can choose what gets written into the web root.
 *
 * Never falls back to unverified on failure — a silent downgrade only has to
 * be provoked once to be defeated. Opting out is an explicit setting.
 */
function da_curl_tls($ch)
{
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, 1);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);

    $ca_file = da_ca_file();

    if ($ca_file !== '') {
        curl_setopt($ch, CURLOPT_CAINFO, $ca_file);
    }

    if (da_insecure_tls()) {
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, 0);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);
    }
}

/**
 * Downloads the package at $url into $destination, written as it arrives so
 * the package is never held in memory whole.
 *
 * cURL is used when it is installed; the stream wrapper only on a server
 * without it. A cURL failure (a refused certificate above all) is never
 * retried through the stream wrapper, which would verify against another
 * store. Only https is spoken, redirects included, and the body is refused
 * past $max_bytes.
 *
 * What came back has to be an archive: a firewall's 403 page or a proxy error
 * is a valid HTTP body, and writing one under a .zip name turns a rejected
 * download into a baffling extraction error. The file is removed on every
 * failure.
 *
 * @return string '' on success, else 'write', 'unreachable', 'too_large' or 'not_archive'
 */
function da_download($url, $destination, $max_bytes)
{
    if (strpos($url, 'https://') !== 0) {
        return 'unreachable';
    }

    $file = @fopen($destination, 'wb');

    if (!$file) {
        return 'write';
    }

    $error = function_exists('curl_init')
        ? da_download_curl($url, $file, $max_bytes)
        : da_download_stream($url, $file, $max_bytes);

    // A failed close is a failed flush: a full disk.
    if (!fclose($file) && ($error === '')) {
        $error = 'write';
    }

    if ($error === '') {
        $head = @file_get_contents($destination, false, null, 0, 2);

        if ($head !== 'PK') {
            $error = 'not_archive';
        }
    }

    if ($error !== '') {
        da_remove_package($destination);
    }

    return $error;
}

/**
 * A cURL handle for the package: https only, a few redirects, the site's
 * proxy, and no body of an error page.
 *
 * @return resource|CurlHandle
 */
function da_download_handle($url)
{
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_USERAGENT, da_user_agent());
    da_curl_tls($ch);
    curl_setopt($ch, CURLOPT_PROTOCOLS, CURLPROTO_HTTPS);
    curl_setopt($ch, CURLOPT_REDIR_PROTOCOLS, CURLPROTO_HTTPS);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, 1);
    curl_setopt($ch, CURLOPT_MAXREDIRS, 3);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 15);
    curl_setopt($ch, CURLOPT_FAILONERROR, true);

    if (defined('PROXY_ADDRESS') && PROXY_ADDRESS != '') {
        curl_setopt($ch, CURLOPT_HTTPPROXYTUNNEL, true);
        curl_setopt($ch, CURLOPT_PROXYTYPE, CURLPROXY_HTTP);
        curl_setopt($ch, CURLOPT_PROXY, PROXY_ADDRESS);
    }

    return $ch;
}

/**
 * The cURL half of da_download(): writes the body to $file chunk by chunk.
 *
 * @param resource $file
 * @return string '' or the error code
 */
function da_download_curl($url, $file, $max_bytes)
{
    $received = 0;

    // set by the writer when it stops the transfer itself
    $stopped = '';

    $ch = da_download_handle($url);
    // A slow line may take long as long as bytes keep coming: the transfer
    // ends when it stands still for 30 seconds, or after an hour.
    curl_setopt($ch, CURLOPT_TIMEOUT, 3600);
    curl_setopt($ch, CURLOPT_LOW_SPEED_LIMIT, 1024);
    curl_setopt($ch, CURLOPT_LOW_SPEED_TIME, 30);

    // refused at once when the server announces a larger body
    curl_setopt($ch, CURLOPT_MAXFILESIZE, $max_bytes);

    curl_setopt($ch, CURLOPT_WRITEFUNCTION, function ($handle, $chunk) use ($file, $max_bytes, &$received, &$stopped) {
        $length = strlen($chunk);
        $received += $length;

        if ($received > $max_bytes) {
            $stopped = 'too_large';
            return 0;
        }

        if (fwrite($file, $chunk) !== $length) {
            $stopped = 'write';
            return 0;
        }

        return $length;
    });

    $done = curl_exec($ch);
    $errno = curl_errno($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    unset($ch);

    if ($stopped !== '') {
        return $stopped;
    }

    // 63 is CURLE_FILESIZE_EXCEEDED, raised by CURLOPT_MAXFILESIZE
    if ($errno === 63) {
        return 'too_large';
    }

    if (($done === false) || ($status !== 200)) {
        return 'unreachable';
    }

    return '';
}

/**
 * Whether a body read over the stream wrapper came whole: the wrapper ends
 * it without an error when the line drops or its timeout passes. A body whose
 * length the server did not tell counts as whole unless it timed out.
 *
 * @param array $meta     stream_get_meta_data(), after the last read
 * @param int   $received bytes read
 * @return bool
 */
function da_stream_whole(array $meta, $received)
{
    if (!empty($meta['timed_out'])) {
        return false;
    }

    foreach (isset($meta['wrapper_data']) ? (array) $meta['wrapper_data'] : array() as $header) {
        if (preg_match('/\AContent-Length:\s*([0-9]+)\s*\z/i', (string) $header, $match) && ((int) $match[1] !== (int) $received)) {
            return false;
        }
    }

    return true;
}

/**
 * The stream wrapper half of da_download(), for a server without cURL. It
 * verifies against the same certificate file cURL would use and follows no
 * redirect: only a 200 from the https address asked is taken.
 *
 * @param resource $file
 * @return string '' or the error code
 */
function da_download_stream($url, $file, $max_bytes)
{
    $ssl = array(
        'verify_peer'      => !da_insecure_tls(),
        'verify_peer_name' => !da_insecure_tls(),
    );

    $ca_file = da_ca_file();

    if ($ca_file !== '') {
        $ssl['cafile'] = $ca_file;
    }

    $context = stream_context_create(array(
        'http' => array(
            'method'          => 'GET',
            'header'          => 'User-Agent: ' . da_user_agent() . "\r\n",
            'timeout'         => 60,
            'follow_location' => 0,
            'ignore_errors'   => true,
        ),
        'ssl' => $ssl,
    ));

    $source = @fopen($url, 'rb', false, $context);

    if (!$source) {
        return 'unreachable';
    }

    $meta = stream_get_meta_data($source);
    $status_line = isset($meta['wrapper_data'][0]) ? (string) $meta['wrapper_data'][0] : '';

    if (!preg_match('#^HTTP/\S+\s+200\b#', $status_line)) {
        fclose($source);
        return 'unreachable';
    }

    $received = 0;
    $error = '';

    while (!feof($source)) {
        $chunk = fread($source, 65536);

        if ($chunk === false) {
            $error = 'unreachable';
            break;
        }

        $received += strlen($chunk);

        if ($received > $max_bytes) {
            $error = 'too_large';
            break;
        }

        if (($chunk !== '') && (fwrite($file, $chunk) !== strlen($chunk))) {
            $error = 'write';
            break;
        }

        $meta = stream_get_meta_data($source);

        if (!empty($meta['timed_out'])) {
            $error = 'unreachable';
            break;
        }
    }

    if (($error === '') && !da_stream_whole(stream_get_meta_data($source), $received)) {
        $error = 'unreachable';
    }

    fclose($source);

    return $error;
}

/**
 * What an answer's header block says of a part: where it begins, how long the
 * whole package is, and what tells it from another at the same address, its
 * strong ETag or else its Last-Modified (If-Range takes no weak ETag).
 *
 * @param string $headers
 * @return array from and total (-1 when not told), validator ('' for none)
 */
function da_part_read($headers)
{
    $part = array('from' => -1, 'total' => -1, 'validator' => '');

    if (preg_match('/^Content-Range:[ \t]*bytes[ \t]+(\d{1,15})-\d{1,15}\/(\d{1,15})[ \t]*\r?$/mi', $headers, $match)) {
        $part['from'] = (int) $match[1];
        $part['total'] = (int) $match[2];
    }

    if (preg_match('/^ETag:[ \t]*("[\x21\x23-\x7e]{1,300}")[ \t]*\r?$/mi', $headers, $match)
        || preg_match('/^Last-Modified:[ \t]*([A-Za-z0-9:, ]{1,60}?)[ \t]*\r?$/mi', $headers, $match)) {
        $part['validator'] = $match[1];
    }

    return $part;
}

/**
 * Asks the software server for a range of the package and writes the answer
 * behind what $file holds, for DA_PART_SECONDS at most. A body is written
 * only when $fits says so of the status and the headers.
 *
 * @param string $range     as in the Range header: 0-0, 1200-
 * @param string $validator for If-Range, '' for none
 * @param int    $limit     the bytes that are missing; a longer body is refused
 * @return array status (0 without an answer), headers, received, refused, write_failed
 */
function da_part_fetch($url, $range, $validator, $file, $limit, $fits)
{
    $answer = array('status' => 0, 'headers' => '', 'received' => 0, 'refused' => false, 'write_failed' => false);

    $ch = da_download_handle($url);
    curl_setopt($ch, CURLOPT_TIMEOUT, DA_PART_SECONDS);
    curl_setopt($ch, CURLOPT_HTTPHEADER, array_merge(array('Range: bytes=' . $range), ($validator !== '') ? array('If-Range: ' . $validator) : array()));

    curl_setopt($ch, CURLOPT_HEADERFUNCTION, function ($handle, $line) use (&$answer) {
        // a redirect's or a proxy's headers are not the package's
        $answer['headers'] = ((strpos($line, 'HTTP/') === 0) ? '' : $answer['headers']) . $line;

        return strlen($line);
    });

    curl_setopt($ch, CURLOPT_WRITEFUNCTION, function ($handle, $chunk) use ($file, $limit, $fits, &$answer) {
        $length = strlen($chunk);

        if ((($answer['received'] === 0) && !$fits((int) curl_getinfo($handle, CURLINFO_HTTP_CODE), $answer['headers']))
            || (($answer['received'] + $length) > $limit)) {
            $answer['refused'] = true;
            return 0;
        }

        if (fwrite($file, $chunk) !== $length) {
            $answer['write_failed'] = true;
            return 0;
        }

        $answer['received'] += $length;

        return $length;
    });

    curl_exec($ch);
    $answer['status'] = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);

    return $answer;
}

/**
 * One call of the download in parts. The first asks for one byte, which tells
 * whether the server gives parts and how long the package is; each later one
 * asks for the rest and is ended by its time, so what is on disk is where the
 * next goes on. A part of another package empties the file: two packages are
 * never joined.
 *
 * @param array    $run       da_run_read()'s
 * @param string   $path
 * @param int      $max_bytes
 * @param callable $fetch     da_part_fetch() without its address
 * @return array the run and what came of it: 'next', 'complete', 'busy'
 *               (another page writes the file), 'whole' (the server gives no
 *               parts), 'write', 'too_large' or 'unreachable'
 */
function da_part_step(array $run, $path, $max_bytes, $fetch)
{
    $file = @fopen($path, 'c+b');

    if (!$file) {
        return array($run, 'write');
    }

    if (function_exists('chmod')) {
        @chmod($path, 0600);
    }

    // A call whose browser is gone may still write; a server that cannot lock
    // files goes on.
    $held = 0;
    $run['wait'] = 5;

    if (!flock($file, LOCK_EX | LOCK_NB, $held) && $held) {
        $run['size'] = (int) @filesize($path);
        fclose($file);
        return array($run, 'busy');
    }

    fseek($file, 0, SEEK_END);
    $size = (int) ftell($file);

    if (($run['total'] === 0) || ($size > $run['total'])) {
        ftruncate($file, 0);
        rewind($file);
        $size = 0;
    }

    $fits = function ($status, $headers) use ($run, $size) {
        $part = da_part_read($headers);

        if (($status !== 206) || ($part['from'] !== $size) || ($part['total'] < 1)) {
            return false;
        }

        if ($run['total'] === 0) {
            return ($part['validator'] !== '');
        }

        // An answer to If-Range may leave Last-Modified out, never the ETag.
        return ($part['total'] === $run['total'])
            && (($part['validator'] === $run['validator']) || (($part['validator'] === '') && ($run['validator'][0] !== '"')));
    };

    $answer = $fetch(($size === 0) ? '0-0' : $size . '-', $run['validator'], $file, ($size === 0) ? 1 : $run['total'] - $size, $fits);

    // Not the part asked for, and not a server in trouble for a moment.
    $other = $answer['refused'] || !in_array($answer['status'], array(0, 206, 429, 500, 502, 503, 504), true);

    if ($other) {
        ftruncate($file, 0);
    }

    if (!fclose($file) || $answer['write_failed']) {
        return array($run, 'write');
    }

    if ($other) {
        $first = ($run['total'] === 0);
        $run = array('total' => 0, 'validator' => '', 'size' => 0, 'again' => $run['again'] + 1, 'wait' => 0) + $run;

        return array($run, ($first || ($run['again'] > DA_PART_TRIES)) ? 'whole' : 'next');
    }

    if (($run['total'] === 0) && ($answer['received'] > 0)) {
        $part = da_part_read($answer['headers']);
        $run['total'] = $part['total'];
        $run['validator'] = $part['validator'];

        if ($run['total'] > $max_bytes) {
            return array($run, 'too_large');
        }
    }

    $run['size'] = $size + $answer['received'];

    if ($answer['received'] > 0) {
        $run['wait'] = 0;
    }

    if (($run['total'] > 0) && ($run['size'] === $run['total'])) {
        return array($run, 'complete');
    }

    // Standing still is less than 1 KB a second, as in the one request.
    if ((($size === 0) && ($answer['received'] > 0)) || ($answer['received'] >= (1024 * DA_PART_SECONDS))) {
        $run['idle'] = 0;
    } elseif (($size === 0) || (++$run['idle'] >= DA_PART_TRIES)) {
        $run['idle'] = 0;
        return array($run, 'unreachable');
    }

    return array($run, 'next');
}

/**
 * Removes the packages earlier runs left in the folder.
 *
 * @param string $root
 * @param int    $age  only those nobody wrote to for so many seconds
 */
function da_remove_packages($root, $age = 0)
{
    foreach ((array) @scandir($root) as $name) {
        if (preg_match('/^pinegrap_software_[0-9a-f]{32}\.part$/D', (string) $name)
            && (($age === 0) || ((time() - (int) @filemtime($root . '/' . $name)) > $age))) {
            da_remove_package($root . '/' . $name);
        }
    }
}

/**
 * Removes the downloaded package from the web root. Registered as a shutdown
 * function too, so the package goes on every exit, a failure included.
 */
function da_remove_package($path)
{
    if (is_file($path)) {
        @unlink($path);
    }
}

/**
 * Whether a folder takes a file: the assistant's copy of pg_dir_writable().
 *
 * is_writable() is the answer except on Windows, where PHP reads the folder's
 * read-only attribute, which Explorer and OneDrive set and which stops no
 * write; a folder that looks closed there is asked by making a file in it.
 *
 * @param string    $directory
 * @param bool|null $windows null for this server
 * @return bool
 */
function da_dir_writable($directory, $windows = null)
{
    $directory = (string) $directory;

    if (($directory === '') || !@is_dir($directory)) {
        return false;
    }

    if (@is_writable($directory)) {
        return true;
    }

    if ($windows === null) {
        $windows = (DIRECTORY_SEPARATOR === '\\');
    }

    if (!$windows) {
        return false;
    }

    $probe = rtrim($directory, '/\\') . '/.da-probe-' . bin2hex(random_bytes(4));
    $handle = @fopen($probe, 'x');

    if (!$handle) {
        return false;
    }

    fclose($handle);
    @unlink($probe);

    return true;
}

/**
 * An archive entry's name as a plain relative path, without a trailing
 * slash, or '' when it is not one ('..' or '.' segment, absolute, drive
 * letter, empty segment, NUL) and would reach outside the folder. The same
 * rule as pg_update_safe_entry() in the software.
 *
 * @param string $name
 * @return string
 */
function da_safe_entry($name)
{
    $name = str_replace('\\', '/', rtrim((string) $name, '/\\'));

    if (($name === '') || ($name[0] === '/') || (preg_match('#^[a-zA-Z]:#', $name) === 1) || (strpos($name, "\0") !== false)) {
        return '';
    }

    foreach (explode('/', $name) as $part) {
        if (($part === '') || ($part === '.') || ($part === '..')) {
            return '';
        }
    }

    return $name;
}

/**
 * The entries of an archive that could not be unpacked into $destination.
 *
 * extractTo() stops at the first entry it cannot write and leaves the site
 * half old, half new, so everything is asked before the first file is
 * written: the folder itself must take files; a file that exists must be
 * writable and not be a directory; a directory that exists must be one; a
 * file or directory that does not exist needs its nearest existing parent to
 * be a directory that takes files. The software's pg_extract_archive() asks
 * the same.
 *
 * @param string $destination the folder the archive is unpacked into
 * @param array  $files       file entry names (da_safe_entry())
 * @param array  $directories directory entry names, without the slash
 * @param int    $limit       stop after this many
 * @return array the blocking entries (a directory with its slash), or
 *               array($destination) when the folder itself takes no file;
 *               empty when everything can be written
 */
function da_extract_blocked($destination, array $files, array $directories, $limit = 10)
{
    $destination = rtrim((string) $destination, '/\\');

    clearstatcache();

    if (!da_dir_writable($destination)) {
        return array($destination);
    }

    // directory => whether a file can be created in it, asked once each
    $answers = array();

    $can_create_in = function ($directory) use ($destination, &$answers) {
        if (isset($answers[$directory])) {
            return $answers[$directory];
        }

        $probe = $directory;

        while ((strlen($probe) > strlen($destination)) && !file_exists($probe)) {
            $probe = dirname($probe);
        }

        $answers[$directory] = (is_dir($probe) && da_dir_writable($probe));

        return $answers[$directory];
    };

    $blocked = array();

    foreach ($directories as $entry) {
        $target = $destination . '/' . $entry;

        $refused = file_exists($target) ? !is_dir($target) : !$can_create_in(dirname($target));

        if ($refused) {
            $blocked[] = $entry . '/';

            if (count($blocked) >= $limit) {
                return $blocked;
            }
        }
    }

    foreach ($files as $entry) {
        $target = $destination . '/' . $entry;

        if (is_dir($target)) {
            $refused = true;
        } elseif (file_exists($target)) {
            $refused = !is_writable($target);
        } else {
            $refused = !$can_create_in(dirname($target));
        }

        if ($refused) {
            $blocked[] = $entry;

            if (count($blocked) >= $limit) {
                return $blocked;
            }
        }
    }

    return $blocked;
}

/**
 * The text in the site's language on an installed site, English before an
 * install. {var:n} is replaced as lang() does.
 *
 * @param string $text
 * @param array  $vars
 * @return string
 */
function da_t($text, array $vars = array())
{
    if (function_exists('lang') && defined('DB_DATABASE')) {
        return $vars ? lang(array('string' => $text, 'vars' => $vars)) : lang($text);
    }

    foreach (array_values($vars) as $index => $value) {
        $text = str_replace('{var:' . ($index + 1) . '}', (string) $value, $text);
    }

    return $text;
}

/**
 * The assistant's own address, for the redirect after a POST: the script's
 * path, never the raw request line.
 */
function da_self_path()
{
    $path = isset($_SERVER['SCRIPT_NAME']) ? (string) $_SERVER['SCRIPT_NAME'] : '';

    if (($path === '') || ($path[0] !== '/') || (substr($path, 0, 2) === '//')
        || preg_match('#[\x00-\x20\x7f\\\\]#', $path) || (substr($path, -4) !== '.php')) {
        return basename(__FILE__);
    }

    return $path;
}

/**
 * Headers for the page when init.php did not send the site's own: before an
 * install nothing else does. The page asks no other host for anything, takes
 * no script and cannot be framed.
 */
function da_security_headers()
{
    if (headers_sent()) {
        return;
    }

    header('X-Frame-Options: DENY');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: no-referrer');
    header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; img-src data:; base-uri 'none'; form-action 'self'; frame-ancestors 'none'");
}

/**
 * Starts the assistant's session unless one is already running.
 *
 * On an installed site pinegrap/init.php starts it first, with the panel's
 * cookie settings (HttpOnly, SameSite, strict mode). A session started
 * before init.php left it unable to apply them: PHP refuses session ini
 * settings while a session is active and logged a warning for each.
 */
function da_session_start()
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }
}

/**
 * The public keys a release manifest is signed with: key id => the pair,
 * ecdsa (ECDSA P-384) and slh_dsa (SLH-DSA-SHA2-192s), PEM. A copy of the
 * software's pg_vendor_release_keys(), byte for byte, because this file has
 * to work before the software exists; a test compares the two.
 *
 * @return array
 */
function da_release_keys()
{
    return array(
        'kp-2027a' => array(
            'ecdsa'   => "-----BEGIN PUBLIC KEY-----\n"
                . "MHYwEAYHKoZIzj0CAQYFK4EEACIDYgAEyAol1H1MYvJoT9F0vVmPQgig+h1DWsoa\n"
                . "lUD09SHvyDq71E/Kt7TRZ4DzhdUCcOUBp7pYyc167qTZbC3LuAtFwOd2ae5MgEvZ\n"
                . "VMzxs5RgvFgRZjX0jXaE9bp/8xJMxMAB\n"
                . "-----END PUBLIC KEY-----\n",
            'slh_dsa' => "-----BEGIN PUBLIC KEY-----\n"
                . "MEAwCwYJYIZIAWUDBAMWAzEAKFYj2xHMzB03R9ZyF8wi6bGRSm9AdZAN0uUQLLwh\n"
                . "ruo4m6Dw3tIm1zm1IhE42dPq\n"
                . "-----END PUBLIC KEY-----\n",
        ),
        'kp-2027b' => array(
            'ecdsa'   => "-----BEGIN PUBLIC KEY-----\n"
                . "MHYwEAYHKoZIzj0CAQYFK4EEACIDYgAEOCLnKlb+ZKS+9dd+XK38tbK1dGvRK25M\n"
                . "Xj5zp6vHrYUJTaWpfydozEog3W+kab+QwzZ17JL+0h2jcpKLIz0JWHo/9XnkSU1A\n"
                . "9cFOngMbIaf1nEUB69xkJV5ZR3K46icq\n"
                . "-----END PUBLIC KEY-----\n",
            'slh_dsa' => "-----BEGIN PUBLIC KEY-----\n"
                . "MEAwCwYJYIZIAWUDBAMWAzEAfA6YlNyVv5RkzvRfTkWXYPAORNo3e7G8fzk+oGTy\n"
                . "uccnba8ePX/8gx8OiHIXdRzD\n"
                . "-----END PUBLIC KEY-----\n",
        ),
    );
}

/**
 * A release manifest read as the software's pg_vendor_manifest_read() reads
 * it (schema 1, a version, a channel, build and git_ref when given, exactly
 * one artifact of kind update), plus the one entry of $kind: update for an
 * update, full for a new install. Entries of another kind, the language
 * packs among them, are passed over unread.
 *
 * @param string $bytes the manifest as fetched
 * @param string $kind  'update' or 'full'
 * @return array|null version and entry (size, sha256 lower-cased); null when
 *                    the software would not read it or the entry is missing
 *                    or twice there
 */
function da_manifest_read($bytes, $kind)
{
    if (!in_array($kind, array('update', 'full'), true)) {
        return null;
    }

    $data = json_decode((string) $bytes, true);

    if (!is_array($data) || !isset($data['schema']) || ($data['schema'] !== 1) || !isset($data['artifacts']) || !is_array($data['artifacts'])) {
        return null;
    }

    $version = isset($data['version']) ? $data['version'] : null;
    $channel = isset($data['channel']) ? $data['channel'] : null;
    $build = isset($data['build']) ? $data['build'] : '';
    $git_ref = isset($data['git_ref']) ? $data['git_ref'] : '';

    if (!is_string($version) || (preg_match('/\A[0-9]{4}\.[0-9]{1,2}\.[0-9]{1,3}\z/', $version) !== 1)
        || !in_array($channel, array('stable', 'beta'), true)
        || !is_string($build) || (preg_match('/\A[0-9A-Za-z._-]{0,64}\z/', $build) !== 1)
        || (($git_ref !== '') && (!is_string($git_ref) || (preg_match('/\A[0-9A-Za-z][0-9A-Za-z._-]{0,127}\z/', $git_ref) !== 1) || (strpos($git_ref, '..') !== false)))) {
        return null;
    }

    $entries = array('update' => array(), 'full' => array());

    foreach ($data['artifacts'] as $artifact) {
        if (is_array($artifact) && isset($artifact['kind']) && isset($entries[$artifact['kind']])) {
            $entries[$artifact['kind']][] = $artifact;
        }
    }

    if ((count($entries['update']) !== 1) || (count($entries[$kind]) !== 1)) {
        return null;
    }

    foreach (array('update', $kind) as $name) {
        $entry = $entries[$name][0];

        if (!isset($entry['size'], $entry['sha256']) || !is_int($entry['size']) || ($entry['size'] <= 0)
            || !is_string($entry['sha256']) || (preg_match('/\A[0-9a-fA-F]{64}\z/', $entry['sha256']) !== 1)) {
            return null;
        }
    }

    $entry = $entries[$kind][0];

    return array(
        'version' => $version,
        'entry'   => array('size' => $entry['size'], 'sha256' => strtolower($entry['sha256'])),
    );
}

/**
 * openssl_verify() of the manifest bytes against one ECDSA signature: its
 * blanks and line breaks stripped, then strict base64; SHA-256 for a P-256
 * key, SHA-384 for a P-384 key. The software's pg_vendor_update_verify().
 *
 * @param array|null $curves the curves this OpenSSL knows; null asks it
 * @return int|false|string|null openssl_verify()'s answer; false for a key
 *                        neither P-256 nor P-384; 'unverifiable' when this
 *                        OpenSSL lacks the key's curve; null when it is not
 *                        called (no OpenSSL, no signature, not base64)
 */
function da_signature_verify($manifest, $signature, $key, $curves = null)
{
    if (!function_exists('openssl_verify')) {
        return null;
    }

    $text = preg_replace('/\s+/', '', (string) $signature);
    $raw = ($text === '') ? false : base64_decode($text, true);

    if (($raw === false) || ($raw === '')) {
        return null;
    }

    // The digest follows the key's curve, read from the PEM's own bytes:
    // P-256 with SHA-256, P-384 with SHA-384. Any other key is refused; a
    // curve this server's OpenSSL lacks cannot be checked here at all.
    $kinds = array(
        '3059301306072a8648ce3d020106082a8648ce3d030107034200' => array('prime256v1', 91, OPENSSL_ALGO_SHA256),
        '3076301006072a8648ce3d020106052b81040022036200' => array('secp384r1', 120, OPENSSL_ALGO_SHA384),
    );
    $der = preg_match('/\A\s*-----BEGIN PUBLIC KEY-----([A-Za-z0-9+\/=\s]+)-----END PUBLIC KEY-----\s*\z/', (string) $key, $match)
        ? base64_decode(preg_replace('/\s+/', '', $match[1]), true) : false;
    $kind = null;

    foreach ($kinds as $head => $candidate) {
        if (is_string($der) && (strlen($der) === $candidate[1]) && (strpos(bin2hex($der), $head) === 0)) {
            $kind = $candidate;
        }
    }

    if ($kind === null) {
        return false;
    }

    if ($curves === null) {
        $curves = function_exists('openssl_get_curve_names') ? openssl_get_curve_names() : array($kind[0]);
    }

    if (!is_array($curves) || !in_array($kind[0], $curves, true)) {
        return 'unverifiable';
    }

    return @openssl_verify((string) $manifest, $raw, (string) $key, $kind[2]);
}

/**
 * The two signatures of a signature file: line 1 the base64 of the DER
 * ECDSA P-384 signature, line 2 the base64 of the raw SLH-DSA signature;
 * blanks inside a line and empty lines ignored. The software's
 * pg_vendor_update_signature_lines().
 *
 * @param string $file
 * @return array|null the two lines; null for any other count of lines
 */
function da_signature_lines($file)
{
    $lines = array();

    foreach (preg_split('/\r\n|\r|\n/', (string) $file) as $line) {
        $line = preg_replace('/[ \t\x0B\x0C]+/', '', $line);

        if ($line !== '') {
            $lines[] = $line;
        }
    }

    return (count($lines) === 2) ? $lines : null;
}

/**
 * Both signatures of a signature file against a key pair, over the same
 * manifest bytes: line 1 with da_signature_verify() where OpenSSL can be
 * called, line 2 always with da_slh_dsa_verify(). The software's
 * pg_vendor_update_verify_pair().
 *
 * @param string     $manifest
 * @param string     $file
 * @param array      $pair    ecdsa and slh_dsa public keys, PEM
 * @param bool|null  $openssl whether this server has openssl_verify(); null
 *                            asks it
 * @param array|null $curves  the curves this OpenSSL knows; null asks it
 * @return array openssl_verify_result (null without OpenSSL or without two
 *               lines) and slh_dsa_verify_result (true only when line 2
 *               verifies)
 */
function da_signature_verify_pair($manifest, $file, $pair, $openssl = null, $curves = null)
{
    $result = array('openssl_verify_result' => null, 'slh_dsa_verify_result' => false);
    $lines = da_signature_lines($file);

    if (($lines === null) || !is_array($pair) || !isset($pair['ecdsa'], $pair['slh_dsa'])) {
        return $result;
    }

    if ($openssl === null) {
        $openssl = function_exists('openssl_verify');
    }

    if ($openssl) {
        $result['openssl_verify_result'] = da_signature_verify($manifest, $lines[0], $pair['ecdsa'], $curves);
    }

    $raw = base64_decode($lines[1], true);
    $result['slh_dsa_verify_result'] = is_string($raw) && da_slh_dsa_verify((string) $manifest, $raw, (string) $pair['slh_dsa']);

    return $result;
}

/**
 * What the published manifest and signature say about the package.
 *
 * Neither published (404 on both) is the only "unsigned". Half an answer,
 * another status, no answer or a body past its cap fail, so an attacker who
 * can drop one file cannot turn the check off. Where PHP has
 * openssl_verify() both signatures must verify under one key pair; without
 * it the SLH-DSA signature alone, never taken as unsigned.
 *
 * @param array     $manifest  da_fetch_small() of manifest.json
 * @param array     $signature da_fetch_small() of manifest.json.sig
 * @param string    $kind      'update' or 'full'
 * @param string    $installed the installed version on an update, else ''
 * @param array     $keys      key id => key pair (da_release_keys())
 * @param bool|null  $openssl   null for this server
 * @param array|null $curves    the curves OpenSSL knows; null for this server
 * @return array verdict 'unsigned', 'verified' or 'failed'; reason on a
 *               failure; entry and version when verified
 */
function da_signature_verdict(array $manifest, array $signature, $kind, $installed, array $keys, $openssl = null, $curves = null)
{
    $failed = function ($reason) {
        return array('verdict' => 'failed', 'reason' => $reason, 'version' => '');
    };

    $statuses = array();

    foreach (array($manifest, $signature) as $fetched) {
        $status = isset($fetched['status']) ? (int) $fetched['status'] : 0;

        if (!empty($fetched['error']) || !in_array($status, array(200, 404), true)) {
            return $failed('answer');
        }

        $statuses[] = $status;
    }

    if ($statuses === array(404, 404)) {
        return array('verdict' => 'unsigned');
    }

    if ($statuses !== array(200, 200)) {
        return $failed('half');
    }

    if ($openssl === null) {
        $openssl = function_exists('openssl_verify');
    }

    $verified = false;
    $unverifiable = false;

    foreach ($keys as $pair) {
        $result = da_signature_verify_pair($manifest['body'], $signature['body'], $pair, $openssl, $curves);

        // A server that has OpenSSL never skips the first line.
        if ((!$openssl || ($result['openssl_verify_result'] === 1)) && ($result['slh_dsa_verify_result'] === true)) {
            $verified = true;
            break;
        }

        $unverifiable = $unverifiable || ($openssl && ($result['openssl_verify_result'] === 'unverifiable'));
    }

    // No pair verified, and one of them this server could not check: that
    // is a server that cannot verify, never a forged signature.
    if (!$verified) {
        return $failed($unverifiable ? 'openssl' : 'signature');
    }

    return da_signed_manifest_verdict($manifest['body'], $kind, $installed);
}

/**
 * What a manifest whose signatures verified says about the package.
 *
 * @param string $bytes     the manifest as fetched
 * @param string $kind      'update' or 'full'
 * @param string $installed the installed version on an update, else ''
 * @return array verdict 'verified' with entry and version, or 'failed'
 *               with reason 'manifest' or 'older'
 */
function da_signed_manifest_verdict($bytes, $kind, $installed)
{
    $read = da_manifest_read($bytes, $kind);

    if ($read === null) {
        return array('verdict' => 'failed', 'reason' => 'manifest', 'version' => '');
    }

    if (($kind === 'update') && ((string) $installed !== '') && version_compare($read['version'], (string) $installed, '<')) {
        return array('verdict' => 'failed', 'reason' => 'older', 'version' => $read['version']);
    }

    return array('verdict' => 'verified', 'entry' => $read['entry'], 'version' => $read['version']);
}

/**
 * The downloaded package against the signed entry.
 *
 * @param string $path
 * @param array  $entry size and sha256
 * @return string '' when both match, else 'size' or 'sha256'
 */
function da_package_verdict($path, array $entry)
{
    clearstatcache();

    if (!is_file($path) || (filesize($path) !== $entry['size'])) {
        return 'size';
    }

    $hash = @hash_file('sha256', $path);

    return (is_string($hash) && hash_equals($entry['sha256'], $hash)) ? '' : 'sha256';
}

/**
 * The message of a failed signature check.
 *
 * @param string $reason    da_signature_verdict() or da_package_verdict()
 * @param string $version   the manifest's version
 * @param string $installed the installed version
 * @return string
 */
function da_signature_message($reason, $version, $installed)
{
    switch ($reason) {
        case 'half':
            return da_t('Signature check failed: kodpen.com published only one of the manifest and its signature. Nothing was unpacked.');
        case 'openssl':
            return da_t('This package is signed with a P-384 key, which the OpenSSL of this server cannot verify. Update OpenSSL and run it again.');
        case 'signature':
            return da_t('Signature check failed: the manifest\'s signature does not verify against the release keys. Nothing was unpacked.');
        case 'manifest':
            return da_t('Signature check failed: the signed manifest could not be read, or it names no package of this kind. Nothing was unpacked.');
        case 'older':
            return da_t('Signature check failed: the signed manifest names version {var:1}, older than the installed {var:2}. Nothing was unpacked.', array($version, $installed));
        case 'size':
            return da_t('Signature check failed: the downloaded package\'s size is not the one the signed manifest names. The package was deleted and nothing was unpacked.');
        case 'sha256':
            return da_t('Signature check failed: the downloaded package\'s SHA-256 is not the one the signed manifest names. The package was deleted and nothing was unpacked.');
    }

    return da_t('Signature check failed: kodpen.com did not answer for the manifest and its signature with a file or a 404. Nothing was unpacked.');
}

/**
 * Drops what the opcode cache holds of files that were just replaced: the
 * upgrade screen opened next would otherwise run the previous version's code
 * until the cache looks at the files again, or for good where
 * opcache.validate_timestamps is off. The twin of pg_update_clear_opcache()
 * (includes/fn/update.php).
 *
 * @param array $files absolute paths that were written
 * @return array array('running' => bool|null (null: unknown), 'cleared' => bool)
 */
function da_clear_opcache(array $files)
{
    $status = function_exists('opcache_get_status') ? @opcache_get_status(false) : null;
    $running = is_array($status) ? !empty($status['opcache_enabled']) : null;

    if ($running === false) {
        return array('running' => false, 'cleared' => false);
    }

    $cleared = false;

    if (function_exists('opcache_reset')) {
        $cleared = (bool) @opcache_reset();
    }

    if (!$cleared && function_exists('opcache_invalidate')) {
        foreach ($files as $file) {
            if ((substr((string) $file, -4) === '.php') && @opcache_invalidate($file, true)) {
                $cleared = true;
            }
        }
    }

    return array('running' => $running, 'cleared' => $cleared);
}

/**
 * A small file from the software server, held in memory up to $max_bytes:
 * https only, redirects included, the same certificate rules as the package.
 * Only a 200 body is read and capped: the server's 404 is a whole HTML page,
 * larger than the signature's cap, and only its status counts.
 *
 * @param string $url
 * @param int    $max_bytes
 * @return array status (0 when nothing answered), body, and error: '',
 *               'unreachable' or 'too_large'
 */
function da_fetch_small($url, $max_bytes)
{
    $result = array('status' => 0, 'body' => '', 'error' => 'unreachable');

    if (strpos($url, 'https://') !== 0) {
        return $result;
    }

    $body = '';
    $too_large = false;
    $not_found_body = false;

    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_USERAGENT, da_user_agent());
        da_curl_tls($ch);
        curl_setopt($ch, CURLOPT_PROTOCOLS, CURLPROTO_HTTPS);
        curl_setopt($ch, CURLOPT_REDIR_PROTOCOLS, CURLPROTO_HTTPS);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, 1);
        curl_setopt($ch, CURLOPT_MAXREDIRS, 3);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
        curl_setopt($ch, CURLOPT_TIMEOUT, 20);

        curl_setopt($ch, CURLOPT_WRITEFUNCTION, function ($handle, $chunk) use ($max_bytes, &$body, &$too_large, &$not_found_body) {
            // another status than 200: the status is all that is needed
            if ((int) curl_getinfo($handle, CURLINFO_HTTP_CODE) !== 200) {
                $not_found_body = true;
                return 0;
            }

            if (strlen($body) + strlen($chunk) > $max_bytes) {
                $too_large = true;
                return 0;
            }

            $body .= $chunk;

            return strlen($chunk);
        });

        if (defined('PROXY_ADDRESS') && PROXY_ADDRESS != '') {
            curl_setopt($ch, CURLOPT_HTTPPROXYTUNNEL, true);
            curl_setopt($ch, CURLOPT_PROXYTYPE, CURLPROXY_HTTP);
            curl_setopt($ch, CURLOPT_PROXY, PROXY_ADDRESS);
        }

        $done = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        unset($ch);

        if ($too_large) {
            return array('status' => $status, 'body' => '', 'error' => 'too_large');
        }

        if ($not_found_body) {
            return array('status' => $status, 'body' => '', 'error' => '');
        }

        if ($done === false) {
            return $result;
        }

        return array('status' => $status, 'body' => $body, 'error' => '');
    }

    $ssl = array(
        'verify_peer'      => !da_insecure_tls(),
        'verify_peer_name' => !da_insecure_tls(),
    );

    $ca_file = da_ca_file();

    if ($ca_file !== '') {
        $ssl['cafile'] = $ca_file;
    }

    $context = stream_context_create(array(
        'http' => array(
            'method'          => 'GET',
            'header'          => 'User-Agent: ' . da_user_agent() . "\r\n",
            'timeout'         => 20,
            'follow_location' => 0,
            'ignore_errors'   => true,
        ),
        'ssl' => $ssl,
    ));

    $source = @fopen($url, 'rb', false, $context);

    if (!$source) {
        return $result;
    }

    $meta = stream_get_meta_data($source);
    $status_line = isset($meta['wrapper_data'][0]) ? (string) $meta['wrapper_data'][0] : '';
    $status = preg_match('#^HTTP/\S+\s+([0-9]{3})\b#', $status_line, $match) ? (int) $match[1] : 0;

    if ($status !== 200) {
        fclose($source);

        return array('status' => $status, 'body' => '', 'error' => ($status === 0) ? 'unreachable' : '');
    }

    $body = stream_get_contents($source, $max_bytes + 1);
    $meta = stream_get_meta_data($source);
    fclose($source);

    if (!is_string($body)) {
        return $result;
    }

    if (strlen($body) > $max_bytes) {
        return array('status' => $status, 'body' => '', 'error' => 'too_large');
    }

    if (!da_stream_whole($meta, strlen($body))) {
        return $result;
    }

    return array('status' => $status, 'body' => $body, 'error' => '');
}

/**
 * Fetches manifest.json and its signature from kodpen.com and gives
 * da_signature_verdict() for a package of $kind.
 *
 * @param string $kind      'update' or 'full'
 * @param string $installed the installed version on an update, else ''
 * @return array
 */
function da_signature_state($kind, $installed)
{
    $manifest = da_fetch_small('https://kodpen.com/manifest.json', 65536);
    // Two signatures: the SLH-DSA one alone is 21,632 base64 characters.
    $signature = da_fetch_small('https://kodpen.com/manifest.json.sig', 32768);

    return da_signature_verdict($manifest, $signature, $kind, $installed, da_release_keys());
}

// -----------------------------
// Release signature, second key: SLH-DSA-SHA2-192s (FIPS 205)
// -----------------------------
// A copy of includes/fn/slh_dsa.php under the da_ prefix: this file has to
// run where Pinegrap is not installed. The two are kept identical in
// behaviour; tests/slh_dsa_test.php runs both against the same vectors.

// Security parameter n in bytes, and the sizes derived from the set.
define('DA_SLH_DSA_N', 24);
define('DA_SLH_DSA_PUBLIC_KEY_BYTES', 48);
define('DA_SLH_DSA_SIGNATURE_BYTES', 16224);

/**
 * Verifies an SLH-DSA-SHA2-192s signature of $message (pure form).
 *
 * @param string $message    the signed bytes
 * @param string $signature  the 16,224 raw signature bytes
 * @param string $public_key the 48 raw bytes PK.seed || PK.root, or the
 *                           SubjectPublicKeyInfo PEM OpenSSL writes for it
 * @param string $context    the context string, at most 255 bytes; empty
 *                           for a release signature
 * @return bool true only when the signature verifies
 */
function da_slh_dsa_verify($message, $signature, $public_key, $context = '')
{
    if (!is_string($message) || !is_string($signature) || !is_string($public_key) || !is_string($context)) {
        return false;
    }

    $key = da_slh_dsa_public_key($public_key);

    if ($key === null || strlen($context) > 255 || strlen($signature) !== DA_SLH_DSA_SIGNATURE_BYTES) {
        return false;
    }

    // M' = toByte(0, 1) || toByte(|ctx|, 1) || ctx || M (FIPS 205, Algorithm 24).
    return da_slh_dsa_verify_internal("\x00" . chr(strlen($context)) . $context . $message, $signature, $key);
}

/**
 * The 48 raw public key bytes from raw bytes or from a PEM public key.
 *
 * The PEM is the SubjectPublicKeyInfo of id-slh-dsa-sha2-192s
 * (2.16.840.1.101.3.4.3.22, RFC 9909): a fixed 18-byte DER prefix and the
 * key. Anything else, another parameter set included, is refused.
 *
 * @param string $public_key
 * @return string|null
 */
function da_slh_dsa_public_key($public_key)
{
    if (strlen($public_key) === DA_SLH_DSA_PUBLIC_KEY_BYTES) {
        return $public_key;
    }

    if (!preg_match('/^\s*-----BEGIN PUBLIC KEY-----([A-Za-z0-9+\/=\s]+)-----END PUBLIC KEY-----\s*$/', $public_key, $match)) {
        return null;
    }

    $der = base64_decode(preg_replace('/\s+/', '', $match[1]), true);
    $prefix = "\x30\x40\x30\x0b\x06\x09\x60\x86\x48\x01\x65\x03\x04\x03\x16\x03\x31\x00";

    if (!is_string($der) || strlen($der) !== strlen($prefix) + DA_SLH_DSA_PUBLIC_KEY_BYTES || strncmp($der, $prefix, strlen($prefix)) !== 0) {
        return null;
    }

    return substr($der, strlen($prefix));
}

/**
 * slh_verify_internal (FIPS 205, Algorithm 20).
 *
 * @param string $message   M'
 * @param string $signature 16,224 bytes
 * @param string $key       48 bytes
 * @return bool
 */
function da_slh_dsa_verify_internal($message, $signature, $key)
{
    $n = DA_SLH_DSA_N;
    $seed = substr($key, 0, $n);
    $root = substr($key, $n, $n);

    $r = substr($signature, 0, $n);
    $fors = substr($signature, $n, 17 * 15 * $n);
    $hypertree = substr($signature, $n + 17 * 15 * $n);

    // H_msg: MGF1-SHA-512(R || PK.seed || SHA-512(R || PK.seed || PK.root || M), m).
    $inner = $r . $seed . hash('sha512', $r . $seed . $root . $message, true);
    $digest = substr(hash('sha512', $inner . "\x00\x00\x00\x00", true), 0, 39);

    $md = substr($digest, 0, 30);

    // idx_tree: 7 bytes mod 2^54, as an 8-byte big-endian string.
    $tree = "\x00" . substr($digest, 30, 7);
    $tree[1] = chr(ord($tree[1]) & 0x3f);

    // idx_leaf: 2 bytes mod 2^9.
    $leaf = ((ord($digest[37]) << 8) | ord($digest[38])) & 0x1ff;

    $hash = da_slh_dsa_hashers($seed);

    $address = array(0, $tree, 3, $leaf, 0, 0);
    $fors_key = da_slh_dsa_fors_pk_from_sig($fors, $md, $hash, $address);

    return da_slh_dsa_ht_verify($fors_key, $hypertree, $hash, $tree, $leaf, $root);
}

/**
 * The SHA-256 and SHA-512 states after PK.seed and its zero padding, the
 * prefix every F, H and T call shares (FIPS 205, section 11.2.2).
 *
 * @param string $seed PK.seed
 * @return array
 */
function da_slh_dsa_hashers($seed)
{
    $f = hash_init('sha256');
    hash_update($f, $seed . str_repeat("\x00", 64 - DA_SLH_DSA_N));

    $h = hash_init('sha512');
    hash_update($h, $seed . str_repeat("\x00", 128 - DA_SLH_DSA_N));

    return array('f' => $f, 'h' => $h);
}

/**
 * F, H or T over the compressed address and $input, truncated to n bytes.
 *
 * @param array  $hash    da_slh_dsa_hashers()
 * @param string $which   'f' for F, 'h' for H and T_l
 * @param array  $address array(layer, tree as 8 bytes, type, word 1, word 2, word 3)
 * @param string $input
 * @return string
 */
function da_slh_dsa_hash(array $hash, $which, array $address, $input)
{
    $context = hash_copy($hash[$which]);
    hash_update($context, chr($address[0]) . $address[1] . chr($address[2]) . pack('NNN', $address[3], $address[4], $address[5]) . $input);

    return substr(hash_final($context, true), 0, DA_SLH_DSA_N);
}

/**
 * base_2b (FIPS 205, Algorithm 4): $count integers of $bits bits from $bytes.
 *
 * @param string $bytes
 * @param int    $bits
 * @param int    $count
 * @return int[]
 */
function da_slh_dsa_base_2b($bytes, $bits, $count)
{
    $out = array();
    $in = 0;
    $held = 0;
    $total = 0;

    for ($i = 0; $i < $count; $i++) {
        while ($held < $bits) {
            $total = (($total << 8) | ord($bytes[$in])) & 0xffffff;
            $in++;
            $held += 8;
        }

        $held -= $bits;
        $out[] = ($total >> $held) & ((1 << $bits) - 1);
    }

    return $out;
}

/**
 * fors_pkFromSig (FIPS 205, Algorithm 17).
 *
 * @param string $signature SIG_FORS
 * @param string $md
 * @param array  $hash
 * @param array  $address   a FORS_TREE address with its key pair set
 * @return string
 */
function da_slh_dsa_fors_pk_from_sig($signature, $md, array $hash, array $address)
{
    $n = DA_SLH_DSA_N;
    $indices = da_slh_dsa_base_2b($md, 14, 17);
    $roots = '';

    for ($i = 0; $i < 17; $i++) {
        $offset = $i * 15 * $n;
        $address[4] = 0;
        $address[5] = ($i << 14) + $indices[$i];
        $node = da_slh_dsa_hash($hash, 'f', $address, substr($signature, $offset, $n));

        for ($j = 0; $j < 14; $j++) {
            $sibling = substr($signature, $offset + ($j + 1) * $n, $n);
            $address[4] = $j + 1;

            if ((($indices[$i] >> $j) & 1) === 0) {
                $address[5] = $address[5] >> 1;
                $node = da_slh_dsa_hash($hash, 'h', $address, $node . $sibling);
            } else {
                $address[5] = ($address[5] - 1) >> 1;
                $node = da_slh_dsa_hash($hash, 'h', $address, $sibling . $node);
            }
        }

        $roots .= $node;
    }

    // FORS_ROOTS keeps the layer, tree and key pair and clears the rest.
    return da_slh_dsa_hash($hash, 'h', array($address[0], $address[1], 4, $address[3], 0, 0), $roots);
}

/**
 * ht_verify (FIPS 205, Algorithm 13).
 *
 * @param string $message   the FORS public key
 * @param string $signature SIG_HT
 * @param array  $hash
 * @param string $tree      idx_tree as 8 bytes
 * @param int    $leaf      idx_leaf
 * @param string $root      PK.root
 * @return bool
 */
function da_slh_dsa_ht_verify($message, $signature, array $hash, $tree, $leaf, $root)
{
    $size = (9 + 51) * DA_SLH_DSA_N;
    $node = $message;

    for ($layer = 0; $layer < 7; $layer++) {
        if ($layer > 0) {
            // idx_leaf = idx_tree mod 2^h', idx_tree = idx_tree >> h'.
            $leaf = ((ord($tree[6]) << 8) | ord($tree[7])) & 0x1ff;
            $tree = da_slh_dsa_shift_tree($tree);
        }

        $node = da_slh_dsa_xmss_pk_from_sig($leaf, substr($signature, $layer * $size, $size), $node, $hash, $layer, $tree);
    }

    return hash_equals($root, $node);
}

/**
 * An 8-byte big-endian value shifted right by h' = 9 bits.
 *
 * @param string $tree
 * @return string
 */
function da_slh_dsa_shift_tree($tree)
{
    // A shift by one whole byte, then by the one bit left.
    $tree = "\x00" . substr($tree, 0, 7);
    $out = '';
    $carry = 0;

    for ($i = 0; $i < 8; $i++) {
        $byte = ord($tree[$i]);
        $out .= chr(($byte >> 1) | $carry);
        $carry = ($byte & 1) << 7;
    }

    return $out;
}

/**
 * xmss_pkFromSig (FIPS 205, Algorithm 11).
 *
 * @param int    $leaf
 * @param string $signature SIG_XMSS
 * @param string $message
 * @param array  $hash
 * @param int    $layer
 * @param string $tree
 * @return string
 */
function da_slh_dsa_xmss_pk_from_sig($leaf, $signature, $message, array $hash, $layer, $tree)
{
    $n = DA_SLH_DSA_N;
    $node = da_slh_dsa_wots_pk_from_sig(substr($signature, 0, 51 * $n), $message, $hash, array($layer, $tree, 0, $leaf, 0, 0));

    // A TREE address has no key pair word.
    $address = array($layer, $tree, 2, 0, 0, $leaf);

    for ($k = 0; $k < 9; $k++) {
        $sibling = substr($signature, (51 + $k) * $n, $n);
        $address[4] = $k + 1;

        if ((($leaf >> $k) & 1) === 0) {
            $address[5] = $address[5] >> 1;
            $node = da_slh_dsa_hash($hash, 'h', $address, $node . $sibling);
        } else {
            $address[5] = ($address[5] - 1) >> 1;
            $node = da_slh_dsa_hash($hash, 'h', $address, $sibling . $node);
        }
    }

    return $node;
}

/**
 * wots_pkFromSig (FIPS 205, Algorithm 8), with chain (Algorithm 5) inline.
 *
 * @param string $signature the 51 chain values
 * @param string $message   n bytes
 * @param array  $hash
 * @param array  $address   a WOTS_HASH address with its key pair set
 * @return string
 */
function da_slh_dsa_wots_pk_from_sig($signature, $message, array $hash, array $address)
{
    $n = DA_SLH_DSA_N;
    $digits = da_slh_dsa_base_2b($message, 4, 48);
    $checksum = 0;

    foreach ($digits as $digit) {
        $checksum += 15 - $digit;
    }

    // len2 * lg_w = 12 bits, shifted left by 4 to fill two bytes.
    $checksum <<= 4;
    $digits = array_merge($digits, da_slh_dsa_base_2b(chr(($checksum >> 8) & 0xff) . chr($checksum & 0xff), 4, 3));

    $ends = '';

    for ($i = 0; $i < 51; $i++) {
        $value = substr($signature, $i * $n, $n);
        $address[4] = $i;

        for ($j = $digits[$i]; $j < 15; $j++) {
            $address[5] = $j;
            $value = da_slh_dsa_hash($hash, 'f', $address, $value);
        }

        $ends .= $value;
    }

    return da_slh_dsa_hash($hash, 'h', array($address[0], $address[1], 1, $address[3], 0, 0), $ends);
}

// The unit tests load the functions above without running the assistant.
if (defined('DA_FUNCTIONS_ONLY')) {
    return;
}

// -----------------------------
// Check if Pinegrap exists
// -----------------------------
if (is_dir('pinegrap')) {
    $is_existing = true;

    if (is_file('pinegrap/data/config.php')) {
        include('pinegrap/data/config.php');
    }

    if (is_file('pinegrap/init.php') && defined('DB_DATABASE')) {

        include('pinegrap/init.php');
        da_session_start();
        $user = validate_user();
        validate_area_access($user, 'administrator');
        $version = VERSION;
        $is_installed = true;

    } else {
        da_session_start();
    }

} else {
    da_session_start();

    unset($_SESSION['software']['download_assistant']['update']['avaliable']);
    unset($_SESSION['software']['download_assistant']['update']['version']);
}

if (!$is_installed) {
    da_security_headers();
}

if (!headers_sent()) {
    header('Cache-Control: no-store');
}

// -----------------------------
// Main Logic
// -----------------------------
$root = dirname(__FILE__);

// Left by a run nobody went on with.
da_remove_packages($root, 3600);

// A download in parts this session's checked post began: opening the page
// goes on with it. Any other GET shows the page and downloads nothing.
$run = da_run_read($root);
$goes_on = ($_SERVER['REQUEST_METHOD'] === 'GET') && $run && !$run['paused']
    && (($run['action'] === 'install') ? !$is_existing : $is_installed);

if (($_SERVER['REQUEST_METHOD'] !== 'POST') && !$goes_on) {

    if (!$is_existing) {
        $state = 'fresh';
    } elseif (!$is_installed) {
        $state = 'partial';
    } elseif (isset($_SESSION['software']['download_assistant']['update']['avaliable'])
        && $_SESSION['software']['download_assistant']['update']['avaliable'] === 'yes') {
        $state = 'update';
    } else {
        $state = 'installed';
    }

    $new_version = isset($_SESSION['software']['download_assistant']['update']['version'])
        ? (string) $_SESSION['software']['download_assistant']['update']['version'] : '';

    $notice = '';

    if (isset($_SESSION['software']['download_assistant']['message'])) {
        $notice = (string) $_SESSION['software']['download_assistant']['message'];
        unset($_SESSION['software']['download_assistant']['message']);
    }

    // Whether the package the button fetches is signed, for the line before
    // the button; the POST asks again and decides there.
    $signature_verdict = '';

    if (($state === 'fresh') || ($state === 'update')) {
        $signature_state = da_signature_state(($state === 'fresh') ? 'full' : 'update', $version);
        $signature_verdict = $signature_state['verdict'];
    }

    echo da_page($state, $version, $new_version, $notice, $signature_verdict);
    exit;
}

$action = $goes_on ? $run['action'] : (isset($_POST['action']) ? (string) $_POST['action'] : '');

// Update and the update check work on an existing installation, so they are
// only accepted from the signed-in administrator validated above, and only
// when the form carries that session's token. A half-installed copy (the
// directory exists but the database does not) has neither a user nor a
// token, so those actions are refused there; all it can do is finish the
// install wizard. A fresh install is only accepted while there is no
// software directory at all.
if ($goes_on) {
    // Its post was checked below, and the visitor above.
} elseif (in_array($action, array('update', 'check'), true)) {
    if (!$is_installed) {
        da_message(da_t('Complete the installation before you run an update or an update check.'));
    }

    validate_token_field();
} elseif ($action === 'install') {
    if ($is_existing) {
        da_message(da_t('The software directory already exists, so a new install is not offered.'));
    }
} else {
    da_redirect();
}

if (($action === 'install') || ($action === 'update')) {

    if (!$goes_on && empty($_POST['confirm'])) {
        da_message(da_t('Tick the box to confirm, then run it again.'));
    }

    // Asked before anything is downloaded: a web root that takes no file
    // would only fail after the whole package had arrived.
    if (!da_dir_writable($root)) {
        da_message(da_t('The web server cannot write to this folder: {var:1}. Give the web server\'s user write permission on it and run it again.', array($root)));
    }

    // Asked here too, not once the package has arrived.
    if (!class_exists('ZipArchive')) {
        da_message(da_t('The ZipArchive extension is not available on this server.'));
    }

    $software_file = ($action === 'install') ? 'pinegrap_software.zip' : 'pinegrap_software_update.zip';

    // Pressed again after a pause: it goes on where it stopped.
    $run = ($run && ($run['action'] === $action)) ? $run : null;
    $is_complete = $run && $run['done'];

    // The published manifest and its signature, asked before the package: a
    // failed check downloads nothing. With none published the package is
    // trusted by the server's certificate alone, as before. In parts they are
    // asked again once the package is whole, and that answer decides.
    if (!$run || $is_complete) {
        $signature = da_signature_state(($action === 'install') ? 'full' : 'update', $version);

        if ($signature['verdict'] === 'failed') {
            // No answer says nothing about a package that is here already.
            if ($run && ($signature['reason'] === 'answer')) {
                $_SESSION['software']['download_assistant']['run'] = array('paused' => true) + $run;
            } elseif ($run) {
                da_remove_package($root . '/' . $run['file']);
            }

            da_message(da_signature_message($signature['reason'], $signature['version'], $version));
        }
    }

    if (!$run) {
        da_remove_packages($root);
        // A name nobody can guess: the web root is served.
        $run = array('file' => 'pinegrap_software_' . bin2hex(random_bytes(16)) . '.part', 'action' => $action, 'total' => 0, 'validator' => '', 'size' => 0, 'again' => 0, 'idle' => 0);
    }

    $run = array('paused' => false, 'done' => $is_complete, 'wait' => 0) + $run;
    $package = $root . '/' . $run['file'];
    $download_error = '';

    if (!$is_complete) {
        $download_error = 'whole';

        if (function_exists('curl_init')) {
            // Released once the run is kept, so that another page of this
            // browser opens meanwhile.
            if ($run['size'] > 0) {
                session_write_close();
            }

            list($run, $download_error) = da_part_step($run, $package, DA_PACKAGE_MAX_BYTES, function ($range, $validator, $file, $limit, $fits) use ($software_file) {
                return da_part_fetch('https://kodpen.com/' . $software_file, $range, $validator, $file, $limit, $fits);
            });

            da_session_start();
        }

        if (in_array($download_error, array('next', 'busy', 'complete'), true)) {
            // While another page downloads, that one keeps the run.
            if ($download_error !== 'busy') {
                $_SESSION['software']['download_assistant']['run'] = array('done' => ($download_error === 'complete')) + $run;
            }

            header('Refresh: ' . $run['wait'] . ';url=' . da_self_path());
            echo da_page('running', $version, '', '', '', $run);
            exit;
        }

        if ($download_error === 'unreachable') {
            $_SESSION['software']['download_assistant']['run'] = array('paused' => true) + $run;
        }
    }

    // The package goes on every exit, except a download that can go on.
    if (($download_error !== 'unreachable') || ($run['size'] === 0)) {
        register_shutdown_function('da_remove_package', $package);
        unset($_SESSION['software']['download_assistant']['run']);
    }

    if (function_exists('set_time_limit')) {
        @set_time_limit(0);
    }

    // The server gives no parts, or this one lacks cURL: all in one request.
    if ($download_error === 'whole') {
        $download_error = da_download('https://kodpen.com/' . $software_file, $package, DA_PACKAGE_MAX_BYTES);
    }

    if ($download_error === 'write') {
        da_message(da_t('The package could not be written to this folder. Check that the disk is not full and that the web server can write to {var:1}.', array($root)));
    } elseif ($download_error === 'too_large') {
        da_message(da_t('The software server sent more than {var:1} MB, so the download was stopped.', array((int) (DA_PACKAGE_MAX_BYTES / 1048576))));
    } elseif ($download_error === 'not_archive') {
        da_message(da_t('The answer to the download was not a software package. A firewall or proxy in front of this server may have answered instead.'));
    } elseif ($download_error !== '') {
        da_message(da_t('Could not download {var:1} from the software server. Check that this server can reach kodpen.com, that a firewall in front of it is not rejecting the request, and that the certificate verifies: a server without an up-to-date certificate store needs one before the software can be downloaded.', array($software_file))
            . (($run['size'] > 0) ? ' ' . da_t('What was downloaded is kept: press the button again and it goes on where it stopped.') : ''));
    }

    if ($signature['verdict'] === 'verified') {
        $package_error = da_package_verdict($package, $signature['entry']);

        if ($package_error !== '') {
            da_remove_package($package);
            da_message(da_signature_message($package_error, $signature['version'], $version));
        }
    }

    $zip = new ZipArchive();

    // CHECKCONS rejects a damaged archive before a single file is touched,
    // rather than half-applying it. Falls back to a plain open so an archive
    // that only fails the strict check still gets a real error.
    $opened = $zip->open($package, ZipArchive::CHECKCONS);

    if ($opened !== true) {
        $opened = $zip->open($package);
    }

    if ($opened !== true) {
        da_message(da_t('The downloaded package could not be opened. It is most likely incomplete: run it again.'));
    }

    // What the archive claims to hold, so it can be checked against the
    // folder before and confirmed after extraction.
    $expected_files = array();
    $expected_directories = array();

    // An entry that is not a plain relative path would reach outside this
    // folder: the archive is refused whole, as pg_extract_archive() does.
    $unsafe_entries = array();

    for ($i = 0; $i < $zip->numFiles; $i++) {
        $stat = $zip->statIndex($i);

        if (!$stat || !isset($stat['name'])) {
            continue;
        }

        $entry_name = da_safe_entry($stat['name']);

        if ($entry_name === '') {
            $unsafe_entries[] = $stat['name'];
        } elseif (substr($stat['name'], -1) === '/') {
            $expected_directories[] = $entry_name;
        } else {
            $expected_files[] = $entry_name;
        }
    }

    if ($unsafe_entries) {
        $zip->close();

        da_message(da_t('The archive names files outside this folder, so nothing was unpacked (for example: {var:1}).', array(implode(', ', array_slice($unsafe_entries, 0, 3)))));
    }

    $blocked = da_extract_blocked($root, $expected_files, $expected_directories);

    if ($blocked) {
        $zip->close();

        da_message(da_t('Nothing was unpacked: the web server cannot write these paths in {var:1}: {var:2}. Give the web server\'s user write permission on them, or delete them over FTP, and run it again.', array($root, implode(', ', array_slice($blocked, 0, 5)))));
    }

    $extracted = $zip->extractTo($root);
    $zip->close();

    // Also after a part of the files: what was written is what has to run.
    da_clear_opcache(array_map(function ($entry) use ($root) {
        return $root . '/' . $entry;
    }, $expected_files));

    $missing = array();

    if ($extracted) {
        clearstatcache();

        foreach ($expected_files as $entry) {
            if (!file_exists($root . '/' . $entry)) {
                $missing[] = $entry;

                if (count($missing) >= 25) {
                    break;
                }
            }
        }
    }

    if (!$extracted) {
        da_message(da_t('Extraction failed. Check that the web server can write to this directory and that the disk is not full.'));
    }

    if ($missing) {
        da_message(da_t('{var:1}+ file(s) were not written (for example: {var:2}). The installation is partially updated: run the update again, or Settings › Jobs › Repair Software in the control panel.', array(count($missing), implode(', ', array_slice($missing, 0, 3)))));
    }

    da_remove_package($package);

    if ($action === 'install') {
        header('Location: pinegrap/install/index.php');
        exit;
    }

    clear_update_session();

    include_once('pinegrap/liveform.class.php');
    $liveform_welcome = new liveform('welcome');

    log_activity(lang('Software Updated Successfully'), $_SESSION['sessionusername']);
    $liveform_welcome->add_notice(lang('Software Updated Successfully'));

    // As after an update from the panel: over a recorded beta build its
    // version's upgrade steps run again, and the site no longer names it.
    if (($signature['verdict'] === 'verified') && function_exists('pg_vendor_update_rerun_version')) {
        $build_error = pg_vendor_update_record_build(
            array('version' => $signature['version'], 'channel' => 'stable', 'build' => ''), pg_update_build_read()['build']);

        if ($build_error !== '') {
            da_message($build_error);
        }
    }

    db("UPDATE config SET software_update_available = 0");

    header('Location: ' . PATH . SOFTWARE_DIRECTORY . '/install/index.php?automated_upgrade=true');
    exit;
}

// $action === 'check'
if (!function_exists('curl_init')) {
    da_message(da_t('cURL is not available on this server.'));
}

// Request data
$request = [
    'hostname'      => defined('HOSTNAME_SETTING') ? HOSTNAME_SETTING : $_SERVER['HTTP_HOST'],
    'url'           => (defined('URL_SCHEME') ? URL_SCHEME : 'http://') . $_SERVER['HTTP_HOST'] . ($_SERVER['REQUEST_URI'] ?? ''),
    'version'       => defined('VERSION') ? VERSION : '0.0.0',
    'edition'       => defined('EDITION') ? EDITION : '',
    'uname'         => php_uname(),
    'os'            => PHP_OS,
    'web_server'    => $_SERVER['SERVER_SOFTWARE'] ?? '',
    'php_version'   => phpversion(),
    'mysql_version' => function_exists('db') ? db("SELECT VERSION()") : '',
    'installer'     => defined('INSTALLER') ? INSTALLER : '',
    'private_label' => defined('PRIVATE_LABEL') ? PRIVATE_LABEL : ''
];

$API     = '59593DS72233483322T669223344';
$REQUEST = 'latest_version';

$ch = curl_init();
curl_setopt($ch, CURLOPT_URL, 'https://www.kodpen.com/api2?API=' . $API . '&REQUEST=' . $REQUEST);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
curl_setopt($ch, CURLOPT_USERAGENT, da_user_agent());
curl_setopt($ch, CURLOPT_TIMEOUT, 10);
curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
curl_setopt($ch, CURLOPT_FOLLOWLOCATION, 0);
da_curl_tls($ch);
curl_setopt($ch, CURLOPT_FORBID_REUSE, true);
curl_setopt($ch, CURLOPT_POST, 1);
curl_setopt($ch, CURLOPT_POSTFIELDS, (function_exists('encode_json') ? encode_json($request) : json_encode($request)));
curl_setopt($ch, CURLOPT_HTTPHEADER, [
    'Content-Type: application/json',
    'Content-Length: ' . strlen((function_exists('encode_json') ? encode_json($request) : json_encode($request)))
]);

if (defined('PROXY_ADDRESS') && PROXY_ADDRESS != '') {
    curl_setopt($ch, CURLOPT_HTTPPROXYTUNNEL, true);
    curl_setopt($ch, CURLOPT_PROXYTYPE, CURLPROXY_HTTP);
    curl_setopt($ch, CURLOPT_PROXY, PROXY_ADDRESS);
}

$response = curl_exec($ch);
$curl_errno = curl_errno($ch);
$curl_error = curl_error($ch);
unset($ch);

if ($response === false) {
    da_message(da_t('Could not contact the update server. Error {var:1}: {var:2}', array($curl_errno, $curl_error)));
}

$response = decode_json($response);

if (!isset($response['version'])) {
    da_message(da_t('Invalid response from the update server.'));
}

$new_version = trim($response['version']);
$old_version = defined('VERSION') ? VERSION : '0.0.0';

if (is_newer_version($old_version, $new_version)) {
    $_SESSION['software']['download_assistant']['update']['avaliable'] = 'yes';
    $_SESSION['software']['download_assistant']['update']['version']   = $new_version;
    da_message(da_t('New update available: {var:1}', array($new_version)));
}

clear_update_session();
da_message(da_t('You are already on the latest version.'));

// -----------------------------
// Helper Functions
// -----------------------------

/**
 * Sends the browser back to the assistant's own address and ends the request.
 */
function da_redirect()
{
    header('Location: ' . da_self_path());
    exit;
}

/**
 * Keeps $text for the next page view and redirects there.
 *
 * @param string $text
 */
function da_message($text)
{
    $_SESSION['software']['download_assistant']['message'] = $text;
    da_redirect();
}

/**
 * The session's download in parts, while its file is there: a run begun later
 * in this folder removes it.
 *
 * @param string $root
 * @return array|null file, action, total, validator, size, again, idle, wait,
 *                    paused (waits for the button) and done (the whole package
 *                    is on disk)
 */
function da_run_read($root)
{
    $run = isset($_SESSION['software']['download_assistant']['run']) ? $_SESSION['software']['download_assistant']['run'] : null;

    return (is_array($run) && is_file($root . '/' . $run['file'])) ? $run : null;
}

function clear_update_session()
{
    unset($_SESSION['software']['download_assistant']['update']['avaliable']);
    unset($_SESSION['software']['download_assistant']['update']['version']);
}

/**
 * The assistant's page: one card in the panel's look, with every style
 * inline, so it asks no other host for anything and needs no script.
 *
 * @param string $state       'fresh', 'partial', 'installed', 'update' or 'running'
 * @param string $version     the installed version, '' before an install
 * @param string $new_version the version an update brings
 * @param string $notice      the message of the last action, or ''
 * @param string $signature   da_signature_verdict()'s verdict for the
 *                            package the button fetches, or '' when not asked
 * @param array  $run         the download in parts of 'running'
 * @return string
 */
function da_page($state, $version, $new_version, $notice, $signature = '', array $run = array())
{
    $e = function ($text) {
        return htmlspecialchars((string) $text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    };

    $body = '';

    if ($notice !== '') {
        $body .= '<div class="da-notice" role="status">' . $e($notice) . '</div>';
    }

    $unsigned = ($signature === 'unsigned')
        ? '<p class="da-quiet">' . $e(da_t('This package carries no signature: it is trusted by the certificate of kodpen.com alone.')) . '</p>'
        : '';

    if ($state === 'running') {
        $percent = $run['total'] ? (int) (100 * $run['size'] / $run['total']) : 0;

        $body .= '<p role="status">' . $e(($run['total'] === 0) ? da_t('Downloading...') : (($run['size'] === $run['total'])
                ? da_t('Unpacking the software...')
                : da_t('Downloaded {var:1} of {var:2} MB ({var:3}%).', array((int) ($run['size'] / 1048576), (int) ceil($run['total'] / 1048576), $percent)))) . '</p>'
            . '<progress max="100" value="' . $percent . '" aria-label="' . $e(da_t('Downloading...')) . '"></progress>'
            . '<p class="da-quiet">' . $e(da_t('This page goes on by itself. If it stands still, press Continue: nothing is downloaded twice.')) . '</p>'
            . '<a href="' . $e(da_self_path()) . '" class="da-button">' . $e(da_t('Continue')) . '</a>';
    } elseif ($state === 'fresh') {
        $body .= '<p>' . $e(da_t('Pinegrap is not installed in this folder yet. The assistant downloads the software from kodpen.com, unpacks it here and opens the install wizard.')) . '</p>'
            . $unsigned
            . '<form method="post">'
            . '<label class="da-check"><input type="checkbox" name="confirm" value="1" required> <span>' . $e(da_t('Download the software from kodpen.com and unpack it into this folder.')) . '</span></label>'
            . '<button type="submit" name="action" value="install" class="da-button">' . $e(da_t('Install')) . '</button>'
            . '</form>';
    } elseif ($state === 'partial') {
        $body .= '<p>' . $e(da_t('The software folder is here, but the software is not installed yet.')) . '</p>'
            . '<a href="pinegrap/install/index.php" class="da-button">' . $e(da_t('Complete Install')) . '</a>';
    } else {
        $token = function_exists('get_token_field') ? get_token_field() : '';

        $body .= '<p class="da-version">' . $e(da_t('Installed version: {var:1}', array($version))) . '</p>';

        if ($state === 'update') {
            $body .= '<p class="da-quiet">' . $e(da_t('The update replaces the software\'s files without a backup. The panel\'s own update (Settings › Software) takes one first.')) . '</p>'
                . $unsigned
                . '<form method="post">' . $token
                . '<label class="da-check"><input type="checkbox" name="confirm" value="1" required> <span>' . $e(da_t('Replace the software\'s files without a backup.')) . '</span></label>'
                . '<button type="submit" name="action" value="update" class="da-button">' . $e(da_t('Update to {var:1}', array($new_version))) . '</button>'
                . '</form>';
        } else {
            $body .= '<form method="post">' . $token
                . '<button type="submit" name="action" value="check" class="da-button">' . $e(da_t('Check for updates')) . '</button>'
                . '</form>';
        }

        $body .= '<p class="da-quiet da-after">' . $e(da_t('Repairing an installed copy is done from the control panel: Settings › Jobs › Repair Software.')) . '</p>';
    }

    return '<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="color-scheme" content="light dark">
<meta name="robots" content="noindex, nofollow">
<title>Pinegrap Download Assistant</title>
<style>
:root {
  --da-page: #f4f5f7;
  --da-card: #ffffff;
  --da-line: #e2e5e9;
  --da-text: #1d2127;
  --da-muted: #5f6670;
  --da-primary: #1565c0;
  --da-primary-hover: #0d47a1;
  --da-on-primary: #ffffff;
  --da-notice: #e3f2fd;
  --da-notice-line: #bbdefb;
  --da-notice-text: #0d47a1;
}
@media (prefers-color-scheme: dark) {
  :root {
    --da-page: #101114;
    --da-card: #1a1c20;
    --da-line: #2f333a;
    --da-text: #eceef1;
    --da-muted: #a0a7b1;
    --da-primary: #64b5f6;
    --da-primary-hover: #90caf9;
    --da-on-primary: #0b1a2b;
    --da-notice: #10243a;
    --da-notice-line: #1e4976;
    --da-notice-text: #bbdefb;
  }
}
* { box-sizing: border-box; }
body { margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 24px 16px; background: var(--da-page); color: var(--da-text); font: 15px/1.5 system-ui, -apple-system, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif; }
.da-card { width: 100%; max-width: 440px; background: var(--da-card); border: 1px solid var(--da-line); border-radius: 12px; padding: 24px; }
.da-head { display: flex; align-items: center; gap: 12px; margin-bottom: 20px; }
.da-head svg { width: 36px; height: 36px; flex: none; fill: var(--da-primary); }
h1 { margin: 0; font-size: 18px; font-weight: 600; line-height: 1.3; }
p { margin: 0 0 16px; }
.da-quiet, .da-sub { color: var(--da-muted); font-size: 13px; }
.da-sub { margin: 0; }
.da-after { margin: 16px 0 0; }
.da-version { font-weight: 600; }
.da-notice { margin-bottom: 16px; padding: 10px 12px; border: 1px solid var(--da-notice-line); border-radius: 8px; background: var(--da-notice); color: var(--da-notice-text); font-size: 14px; overflow-wrap: anywhere; }
.da-check { display: flex; gap: 10px; align-items: flex-start; margin-bottom: 16px; font-size: 14px; cursor: pointer; }
.da-check input { width: 16px; height: 16px; margin: 3px 0 0; flex: none; accent-color: var(--da-primary); }
.da-button { display: block; width: 100%; padding: 10px 16px; border: 0; border-radius: 8px; background: var(--da-primary); color: var(--da-on-primary); font: inherit; font-weight: 600; text-align: center; text-decoration: none; cursor: pointer; }
.da-button:hover { background: var(--da-primary-hover); }
.da-button:focus-visible, .da-check input:focus-visible { outline: 2px solid var(--da-primary); outline-offset: 2px; }
progress { display: block; width: 100%; height: 8px; margin-bottom: 16px; accent-color: var(--da-primary); }
.da-foot { display: flex; justify-content: space-between; gap: 12px; margin-top: 20px; padding-top: 12px; border-top: 1px solid var(--da-line); color: var(--da-muted); font-size: 12px; }
</style>
</head>
<body>
<main class="da-card">
  <header class="da-head">
    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 171 172" aria-hidden="true" focusable="false">
      <path d="m84.22,5.25h-.05s-.06,0-.08,0c-4.3.03-7.76,3.56-7.76,7.86v146.21c0,2.31.94,4.41,2.45,5.92,1.52,1.52,3.61,2.45,5.93,2.45.15,0,.3,0,.44,0,4.32-.03,7.8-3.54,7.8-7.86V13.98c0-4.82-3.91-8.73-8.73-8.73Z"/>
      <path d="m60.23,63.12l-39.51-20.8c8.82-12.45,21.97-21.62,37.26-25.29,3.9-.94,6.68-4.38,6.68-8.4v-.03c0-5.59-5.23-9.67-10.66-8.37C33.8,5.08,16.53,17.46,5.34,34.24h0c-.74,1.11-1.48,2.29-2.23,3.56-.74,1.26-1.49,2.6-2.23,4.01-2,3.85-.51,8.59,3.33,10.61l48.27,25.41c5.53,2.91,12.18-1.1,12.18-7.35h0c0-3.08-1.71-5.92-4.44-7.35Z"/>
      <path d="m109.77,105.93l39.51,20.8c-8.82,12.45-21.97,21.62-37.26,25.29-3.9.94-6.68,4.38-6.68,8.4v.03c0,5.59,5.23,9.67,10.66,8.37,20.2-4.83,37.47-17.22,48.66-34h0c.74-1.11,1.48-2.29,2.23-3.56.74-1.26,1.49-2.6,2.23-4.01,2-3.85.51-8.59-3.33-10.61l-48.27-25.41c-5.53-2.91-12.18,1.1-12.18,7.35h0c0,3.08,1.71,5.92,4.44,7.35Z"/>
    </svg>
    <div>
      <h1>Pinegrap</h1>
      <p class="da-sub">' . $e(da_t('Download assistant')) . '</p>
    </div>
  </header>
  ' . $body . '
  <footer class="da-foot"><span>' . $e(da_t('Assistant {var:1}', array('2.3'))) . '</span><span>© ' . date('Y') . ' Kodpen</span></footer>
</main>
</body>
</html>';
}

/**
 * Compare two version strings (e.g. 8.2.1 vs 8.1.9)
 */
function is_newer_version(string $old, string $new): bool
{
    $old_parts = explode('.', $old);
    $new_parts = explode('.', $new);

    for ($i = 0; $i < max(count($old_parts), count($new_parts)); $i++) {
        $old_val = (int)($old_parts[$i] ?? 0);
        $new_val = (int)($new_parts[$i] ?? 0);

        if ($new_val > $old_val) {
            return true;
        } elseif ($new_val < $old_val) {
            return false;
        }
    }
    return false;
}
