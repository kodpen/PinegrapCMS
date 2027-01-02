<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// A module of functions.php: The software update channel, TLS for cURL, archive checks and extraction.
//
// Loaded by functions.php through require_once, never on its own. The
// functions were moved here from functions.php as they were; PG_FUNCTIONS_DIR
// is the software directory (what dirname(__FILE__) was in functions.php),
// see the note at the top of functions.php.
if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// How long a mark of pg_update_replacing_mark() holds the integrity check back
// at most, in seconds: longer than an extraction takes, short enough that a
// replacement that died half way is checked again within the hour.
define('PG_UPDATE_REPLACING_MAX', 900);

// What pg_extract_archive_bring() adds to a target's name for the new file
// waiting next to it. Not random, so a later run finds what a killed one left.
define('PG_UPDATE_BESIDE_SUFFIX', '.pg-new');

// How long a run of pg_extract_archive() keeps others out after its last
// call, in seconds. The screen calls again at once, so a run silent for this
// long was given up.
define('PG_UPDATE_RUN_IDLE', 120);

// The state of a run, in its staging folder, and the claim of the run that is
// on, in data/temp.
define('PG_UPDATE_STATE_FILE', '.pg-update-state');
define('PG_UPDATE_CLAIM_FILE', 'update_files_run.json');

// ----------------------------------------------------------------------------
// Performance monitor
// ----------------------------------------------------------------------------
// Records per-request metrics (duration, peak memory, CPU) into perf_log,
// after the response has been flushed to the client. Intended cost on the
// request path: a getrusage() call at start + one INSERT during shutdown.
//
// Behavior is governed by optional config.php constants — if undefined, sane
// defaults apply, so the system works out of the box once the migration runs.
//
//   PERF_MONITOR                 — enable/disable (default: true)
//   PERF_MONITOR_SAMPLE_RATE     — 1..100 percent of requests recorded (default: 100)
//   PERF_MONITOR_RETENTION_DAYS  — rows older than this are pruned (default: 30)
//   PERF_MONITOR_MIN_DURATION_MS — only log requests slower than this (default: 0)

/**
 * Verify a downloaded payload really is a ZIP archive.
 *
 * A download can "succeed" and still not be an archive: the far end may have
 * returned a 403 from its own firewall, a 404 page, or a proxy error, and all
 * of those arrive as a perfectly valid HTTP body. Writing that to disk under a
 * .zip name and handing it to ZipArchive produces a confusing failure several
 * steps later, pointing at the wrong subsystem.
 *
 * Checks the local file header signature. Empty archives use PK\x05\x06 and
 * spanned ones PK\x07\x08; all three are accepted.
 */
/**
 * Apply TLS verification to a cURL handle used for code or licence traffic.
 *
 * These paths were pinned to CURLOPT_SSL_VERIFYPEER = 0, which disables
 * certificate validation entirely. CURLOPT_SSL_VERIFYHOST = 2 sat next to it
 * and did nothing useful: with no chain validation there is no verified
 * certificate whose hostname could be checked.
 *
 * On an update channel that matters more than anywhere else. Anyone able to
 * sit between this server and the update server — poisoned DNS, a hostile
 * network, a compromised upstream — could serve their own archive, and it
 * would be unpacked straight into the web root and executed. The update
 * mechanism becomes the delivery mechanism.
 *
 * Deliberately does NOT retry without verification when it fails. A silent
 * downgrade is worse than no verification at all, because an attacker only has
 * to break the first attempt to get the insecure second one. Turning it off is
 * an explicit, documented decision the operator makes in config.php.
 */
function pg_curl_tls($ch)
{
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, 1);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);

    // The store the site chose (pg_ca_bundle_effective()): the CURL_CA_BUNDLE
    // override, the shipped data/cacert.pem on a host whose own store is
    // missing or failing, or '' for the host's own store.
    $ca_file = pg_ca_bundle_effective();
    if ($ca_file !== '') {
        curl_setopt($ch, CURLOPT_CAINFO, $ca_file);
    }

    // Last resort for a host with no usable CA store at all.
    if (defined('ALLOW_INSECURE_UPDATE_TLS') && ALLOW_INSECURE_UPDATE_TLS === true) {
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, 0);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);
    }
}

/**
 * The cURL options pg_curl_run() sets, by constant name so that no cURL
 * extension is needed to build them. Never a TLS option: pg_curl_tls() is
 * applied after these, so CURL_CA_BUNDLE and ALLOW_INSECURE_UPDATE_TLS reach
 * every call and nothing here can override them.
 *
 * $options (all optional):
 *   body             string; sent for any method but GET and HEAD
 *   headers          list of "Name: value" strings
 *   timeout          seconds for the whole request (default 10)
 *   connect_timeout  seconds to connect (default: timeout, at most 10)
 *   stall            seconds a transfer may stand still: it ends once fewer
 *                    than stall_bytes (default 1024) bytes a second came
 *                    for that long, so timeout can be a high ceiling
 *   follow           how many redirects to follow, https only (default 0)
 *   max_size         bytes after which the transfer stops
 *   encoding         true to accept any compression cURL can undo
 *   forbid_reuse     true to close the connection afterwards
 *   user_agent       replaces $env['user_agent']
 *   userpwd          "user:password" for HTTP basic authentication
 *   http_version     '1.0' or '1.1' to hold the request to that HTTP
 *                    version (default: libcurl's choice)
 *   response_headers true to keep the answer's header block: pg_curl_run()
 *                    then answers it as 'headers', apart from 'body' (not
 *                    with cap or sink, whose write callback takes the body
 *                    alone)
 *   allow_http       true to accept http as well as https for this request
 *                    (never for a redirect). Without check_address, only for
 *                    an address the operator types and the site reaches
 *                    itself, such as a migration source on the same host or
 *                    LAN; with it, for a public service that answers on
 *                    plain http (a time stamp authority), whose address is
 *                    still checked and pinned
 *   cap              bytes the body may have, counted by pg_curl_run()'s
 *                    write callback whatever Content-Length or libcurl says:
 *                    the piece that goes over ends the transfer
 *   sink             an open file the body is written to instead of the
 *                    answer's 'body' (a package download); the caller opens,
 *                    closes and deletes it
 *   accept           with cap or sink: asked once with the answer's status
 *                    and header block, before the first piece of the body is
 *                    taken; false ends the transfer with nothing taken
 *   upload           array('handle' => open file, 'size' => bytes): the
 *                    request body streamed from the file (PUT of an object
 *                    to a storage service) instead of 'body'; the caller
 *                    opens and closes it
 *
 * $env: 'user_agent', 'proxy' (PROXY_ADDRESS or ''), 'resolve' (the
 * "host:port:ip" pin of a checked address, or '').
 *
 * @return array option name => value; a value naming cURL constants
 *               ('CURLPROTO_HTTPS', 'CURLPROTO_HTTP|CURLPROTO_HTTPS',
 *               'CURLPROXY_HTTP', 'CURL_HTTP_VERSION_1_0') is those
 *               constants or-ed together
 */
function pg_curl_run_options($method, $url, $options, $env)
{
    $method = strtoupper((string) $method);
    $timeout = isset($options['timeout']) ? (int) $options['timeout'] : 10;
    $connect = isset($options['connect_timeout']) ? (int) $options['connect_timeout'] : min($timeout, 10);
    $follow = isset($options['follow']) ? (int) $options['follow'] : 0;

    $out = array(
        'CURLOPT_URL'            => (string) $url,
        'CURLOPT_RETURNTRANSFER' => true,
        'CURLOPT_USERAGENT'      => isset($options['user_agent']) ? (string) $options['user_agent'] : (string) $env['user_agent'],
        'CURLOPT_TIMEOUT'        => $timeout,
        'CURLOPT_CONNECTTIMEOUT' => $connect,
        'CURLOPT_FOLLOWLOCATION' => ($follow > 0),
        'CURLOPT_PROTOCOLS'      => empty($options['allow_http']) ? 'CURLPROTO_HTTPS' : 'CURLPROTO_HTTP|CURLPROTO_HTTPS',
    );

    if (!empty($options['stall'])) {
        $out['CURLOPT_LOW_SPEED_TIME'] = (int) $options['stall'];
        $out['CURLOPT_LOW_SPEED_LIMIT'] = !empty($options['stall_bytes']) ? (int) $options['stall_bytes'] : 1024;
    }

    if ($follow > 0) {
        $out['CURLOPT_MAXREDIRS'] = $follow;
        $out['CURLOPT_REDIR_PROTOCOLS'] = 'CURLPROTO_HTTPS';
    }

    // A POST without a body is sent bare, as CURLOPT_CUSTOMREQUEST: with
    // CURLOPT_POST and no fields libcurl sends an empty chunked body after
    // Expect: 100-continue, which some APIs refuse.
    if (($method === 'POST') && isset($options['body'])) {
        $out['CURLOPT_POST'] = true;
    } elseif ($method === 'HEAD') {
        $out['CURLOPT_NOBODY'] = true;
    } elseif ($method !== 'GET') {
        $out['CURLOPT_CUSTOMREQUEST'] = $method;
    }

    if (isset($options['body']) && $method !== 'GET' && $method !== 'HEAD') {
        $out['CURLOPT_POSTFIELDS'] = $options['body'];
    }

    // A file read by libcurl as it sends, so a large body is never held in
    // memory. CURLOPT_UPLOAD alone would make the request a PUT; a method
    // set above as CURLOPT_CUSTOMREQUEST still names it.
    if (isset($options['upload']['handle'], $options['upload']['size']) && !isset($options['body'])) {
        $out['CURLOPT_UPLOAD'] = true;
        $out['CURLOPT_INFILE'] = $options['upload']['handle'];
        $out['CURLOPT_INFILESIZE'] = (int) $options['upload']['size'];
    }

    if (!empty($options['headers'])) {
        $out['CURLOPT_HTTPHEADER'] = array_values($options['headers']);
    }

    if (!empty($options['max_size'])) {
        $out['CURLOPT_MAXFILESIZE'] = (int) $options['max_size'];
    }

    if (!empty($options['encoding'])) {
        $out['CURLOPT_ENCODING'] = '';
    }

    if (!empty($options['forbid_reuse'])) {
        $out['CURLOPT_FORBID_REUSE'] = true;
    }

    // The write callback of a cap or a sink would take the header block
    // together with the body.
    if (!empty($options['response_headers']) && empty($options['cap']) && !isset($options['sink'])) {
        $out['CURLOPT_HEADER'] = true;
    }

    if (isset($options['userpwd']) && (string) $options['userpwd'] !== '') {
        $out['CURLOPT_USERPWD'] = (string) $options['userpwd'];
    }

    $versions = array('1.0' => 'CURL_HTTP_VERSION_1_0', '1.1' => 'CURL_HTTP_VERSION_1_1');

    if (isset($options['http_version']) && isset($versions[(string) $options['http_version']])) {
        $out['CURLOPT_HTTP_VERSION'] = $versions[(string) $options['http_version']];
    }

    if (isset($env['proxy']) && (string) $env['proxy'] !== '') {
        $out['CURLOPT_HTTPPROXYTUNNEL'] = true;
        $out['CURLOPT_PROXYTYPE'] = 'CURLPROXY_HTTP';
        $out['CURLOPT_PROXY'] = (string) $env['proxy'];
    }

    if (isset($env['resolve']) && (string) $env['resolve'] !== '') {
        $out['CURLOPT_RESOLVE'] = array((string) $env['resolve']);
    }

    return $out;
}

/**
 * The CURLOPT_RESOLVE line that pins $url's host and port to $ip, or '' when
 * $url has no host.
 */
function pg_curl_run_pin($url, $ip)
{
    $parts = @parse_url((string) $url);

    if (!is_array($parts) || !isset($parts['host']) || !isset($parts['scheme'])) {
        return '';
    }

    $port = isset($parts['port']) ? (int) $parts['port'] : ((strtolower($parts['scheme']) === 'https') ? 443 : 80);

    return $parts['host'] . ':' . $port . ':' . $ip;
}

/**
 * A raw answer read with CURLOPT_HEADER cut into its header block and its
 * body, at CURLINFO_HEADER_SIZE (which counts every header block, those of a
 * followed redirect included).
 *
 * @return array array(headers, body)
 */
function pg_curl_run_split($raw, $header_size)
{
    $raw = (string) $raw;
    $header_size = max(0, min((int) $header_size, strlen($raw)));

    return array((string) substr($raw, 0, $header_size), (string) substr($raw, $header_size));
}

/**
 * One piece of the body as cURL hands it to the write callback of a call
 * with a cap or a sink: refused when it would take the body past the cap,
 * else written to the sink, or kept without one. Answers the bytes taken;
 * anything less than the piece (0 here) makes cURL end the transfer with
 * error 23.
 *
 * @param array  $taken cap (0: none), sink (an open file or null), body,
 *                      received, capped, write_failed; updated
 * @param string $chunk
 * @return int
 */
function pg_curl_run_take(&$taken, $chunk)
{
    $chunk = (string) $chunk;
    $length = strlen($chunk);

    if (($taken['cap'] > 0) && (($taken['received'] + $length) > $taken['cap'])) {
        $taken['capped'] = true;
        return 0;
    }

    if ($taken['sink'] === null) {
        $taken['body'] .= $chunk;
    } elseif (($length > 0) && (@fwrite($taken['sink'], $chunk) !== $length)) {
        $taken['write_failed'] = true;
        return 0;
    }

    $taken['received'] += $length;

    return $length;
}

/**
 * What a call of pg_curl_run() takes from this installation.
 *
 * @return array pg_curl_run_options()'s $env, no address pinned
 */
function pg_curl_run_env()
{
    return array(
        'user_agent' => function_exists('pinegrap_user_agent') ? pinegrap_user_agent() : 'Pinegrap',
        'proxy'      => (defined('PROXY_ADDRESS') && PROXY_ADDRESS != '') ? (string) PROXY_ADDRESS : '',
        'resolve'    => '',
    );
}

/**
 * A cURL handle with a call's options and this installation's trust store.
 *
 * @return resource|CurlHandle
 */
function pg_curl_run_handle($method, $url, $options, $env)
{
    $ch = curl_init();

    foreach (pg_curl_run_options($method, $url, $options, $env) as $name => $value) {
        if (in_array($name, array('CURLOPT_PROTOCOLS', 'CURLOPT_REDIR_PROTOCOLS', 'CURLOPT_PROXYTYPE', 'CURLOPT_HTTP_VERSION'), true)) {
            $bits = 0;

            foreach (explode('|', $value) as $constant) {
                $bits |= constant($constant);
            }

            $value = $bits;
        }

        curl_setopt($ch, constant($name), $value);
    }

    pg_curl_tls($ch);

    return $ch;
}

/**
 * One request to a fixed vendor host (update server, CA bundle source,
 * Cloudflare, GitHub): this installation's User-Agent, pg_curl_tls(), the
 * proxy when PROXY_ADDRESS is set, no redirect unless 'follow' asks for one.
 * Options: pg_curl_run_options(), and 'check_address' => true to run
 * api_http_check_url() and pin cURL to the address it checked. That rule is
 * opt-in: a site behind PROXY_ADDRESS may not resolve the host itself, and
 * a fixed host gains nothing from it.
 *
 * Answers like api_http_request(): array('ok' => bool (2xx), 'status' => int,
 * 'body' => string, 'errno' => int, 'error' => string, 'connect' => int,
 * 'request_size' => int, 'content_length' => int, 'content_type' => string).
 * errno is cURL's error number when the request failed in cURL, 0
 * otherwise - also for an address refused before cURL ran, whose reason is
 * in error alone. error is cURL's own text;
 * pg_curl_tls_hint($errno) is for the caller to append. connect is the status
 * a proxy answered the tunnel request with (0 without a proxy) and
 * request_size the bytes of request headers written (0 when nothing went
 * out); together they tell whether a failed request can have reached the
 * other side. content_length is the Content-Length the server announced (-1
 * when it sent none), against which a caller can tell a body cut short.
 * content_type is the answer's Content-Type as sent ('' when it had none).
 * redirect is the full address a 3xx answer sends to when it was not followed
 * ('' for none).
 * With 'response_headers' the answer also has 'headers', the raw header block
 * ('' when no answer came), and 'body' holds only the body. With 'cap' or
 * 'sink' the body is read through a write callback (pg_curl_run_take()) and
 * the answer also has 'received' (body bytes taken), 'capped' (the cap ended
 * the transfer) and 'write_failed' (the sink took less than it was given);
 * either stop is cURL error 23. A transfer the cap ended also has
 * 'capped_status', the HTTP status of the answer that was cut off. With
 * 'accept' it also has 'headers', 'declined' (accept said no: error 23 too)
 * and 'answer_status', the HTTP status also when the transfer was ended.
 */
function pg_curl_run($method, $url, $options = array())
{
    $result = array('ok' => false, 'status' => 0, 'body' => '', 'errno' => 0, 'error' => '', 'connect' => 0, 'request_size' => 0, 'content_length' => -1, 'content_type' => '', 'redirect' => '');

    if (!empty($options['response_headers'])) {
        $result['headers'] = '';
    }

    $take = (!empty($options['cap']) || isset($options['sink']));

    if ($take) {
        $result['received'] = 0;
        $result['capped'] = false;
        $result['write_failed'] = false;
    }

    if (!function_exists('curl_init')) {
        $result['error'] = 'cURL is not available on this server.';
        return $result;
    }

    if (isset($options['sink']) && !is_resource($options['sink'])) {
        $result['error'] = 'The file to write the answer to is not open.';
        return $result;
    }

    if (isset($options['upload']) && (!isset($options['upload']['handle']) || !is_resource($options['upload']['handle']))) {
        $result['error'] = 'The file to send is not open.';
        return $result;
    }

    $env = pg_curl_run_env();

    if (!empty($options['check_address'])) {
        if (!function_exists('api_http_check_url')) {
            $result['error'] = 'The address cannot be checked here.';
            return $result;
        }

        $check = api_http_check_url($url, !empty($options['allow_http']));

        if (!$check['ok']) {
            $result['error'] = $check['error'];
            return $result;
        }

        // Called as it was checked.
        $url = $check['url'];
        $env['resolve'] = pg_curl_run_pin($url, $check['ip']);
    }

    $ch = pg_curl_run_handle($method, $url, $options, $env);

    $taken = array(
        'cap'          => !empty($options['cap']) ? (int) $options['cap'] : 0,
        'sink'         => isset($options['sink']) ? $options['sink'] : null,
        'body'         => '',
        'received'     => 0,
        'capped'       => false,
        'write_failed' => false,
    );
    $accept = isset($options['accept']) ? $options['accept'] : null;
    $declined = null;
    $head = '';

    if ($accept !== null) {
        curl_setopt($ch, CURLOPT_HEADERFUNCTION, function ($handle, $line) use (&$head) {
            // A proxy's answer or a 1xx comes first: the last block counts.
            $head = (strncmp($line, 'HTTP/', 5) === 0) ? $line : $head . $line;
            return strlen($line);
        });
    }

    // Set after CURLOPT_RETURNTRANSFER, the write callback takes the body
    // over: curl_exec() then answers true instead of the body.
    if ($take) {
        curl_setopt($ch, CURLOPT_WRITEFUNCTION, function ($handle, $chunk) use (&$taken, &$declined, &$head, $accept) {
            if (($accept !== null) && ($declined === null)) {
                $declined = !$accept((int) curl_getinfo($handle, CURLINFO_HTTP_CODE), $head);
            }

            return $declined ? 0 : pg_curl_run_take($taken, $chunk);
        });
    }

    $body = curl_exec($ch);
    $result['connect'] = (int) curl_getinfo($ch, CURLINFO_HTTP_CONNECTCODE);
    $result['request_size'] = (int) curl_getinfo($ch, CURLINFO_REQUEST_SIZE);

    if ($take) {
        $result['received'] = $taken['received'];
        $result['capped'] = $taken['capped'];
        $result['write_failed'] = $taken['write_failed'];

        if ($accept !== null) {
            $result['headers'] = $head;
            $result['declined'] = (bool) $declined;
            $result['answer_status'] = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        }

        if ($body !== false) {
            $body = $taken['body'];
        }
    }

    if ($body === false) {
        $result['errno'] = (int) curl_errno($ch);
        $result['error'] = (string) curl_error($ch);

        if ($take && $taken['capped']) {
            $result['capped_status'] = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        }
    } else {
        $result['status'] = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $result['body'] = (string) $body;
        $result['redirect'] = (string) curl_getinfo($ch, CURLINFO_REDIRECT_URL);

        if (!empty($options['response_headers']) && !$take) {
            list($result['headers'], $result['body']) = pg_curl_run_split($body, curl_getinfo($ch, CURLINFO_HEADER_SIZE));
        }

        $result['content_length'] = (int) curl_getinfo($ch, CURLINFO_CONTENT_LENGTH_DOWNLOAD);
        $result['content_type'] = (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
        $result['ok'] = ($result['status'] >= 200 && $result['status'] < 300);
    }

    // PHP 8.5 deprecates curl_close(); the handle is freed with its last
    // reference.
    unset($ch);

    return $result;
}

/**
 * Several small calls on the wire at once, each as pg_curl_run() makes one
 * alone. cap, sink, upload and check_address belong to one call at a time
 * and are not taken here. Where curl_multi is missing the calls go one after
 * another.
 *
 * @param array $calls any key => array(method, url, options)
 * @return array the same keys => pg_curl_run()'s ok, status, body, errno,
 *               error, request_size, content_type and, asked for, headers
 */
function pg_curl_run_many(array $calls)
{
    if (!function_exists('curl_multi_init')) {
        return array_map(function ($call) {
            return pg_curl_run($call[0], $call[1], $call[2]);
        }, $calls);
    }

    $multi = curl_multi_init();
    $handles = array();
    $errors = array();
    $results = array();

    foreach ($calls as $key => $call) {
        $handles[$key] = pg_curl_run_handle($call[0], $call[1], $call[2], pg_curl_run_env());
        curl_multi_add_handle($multi, $handles[$key]);
    }

    // Every handle has its own timeout, so the loop ends within the longest.
    do {
        $state = curl_multi_exec($multi, $running);

        if (($running > 0) && (curl_multi_select($multi, 1.0) === -1)) {
            usleep(10000);
        }
    } while (($running > 0) && (($state === CURLM_OK) || ($state === CURLM_CALL_MULTI_PERFORM)));

    // A transfer's own error is told by the multi handle alone.
    while ($info = curl_multi_info_read($multi)) {
        $errors[array_search($info['handle'], $handles, true)] = (int) $info['result'];
    }

    foreach ($handles as $key => $ch) {
        $errno = $errors[$key] ?? 0;
        $raw = ($errno === 0) ? (string) curl_multi_getcontent($ch) : '';
        $status = ($errno === 0) ? (int) curl_getinfo($ch, CURLINFO_HTTP_CODE) : 0;
        $results[$key] = array('ok' => ($status >= 200) && ($status < 300), 'status' => $status, 'body' => $raw, 'errno' => $errno, 'error' => ($errno === 0) ? '' : (string) curl_strerror($errno),
            'request_size' => (int) curl_getinfo($ch, CURLINFO_REQUEST_SIZE), 'content_type' => ($errno === 0) ? (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE) : '');

        if (!empty($calls[$key][2]['response_headers'])) {
            list($results[$key]['headers'], $results[$key]['body']) = pg_curl_run_split($raw, curl_getinfo($ch, CURLINFO_HEADER_SIZE));
        }

        curl_multi_remove_handle($multi, $ch);
    }

    // PHP 8.5 deprecates closing them; they are freed with their last
    // references.
    unset($handles, $multi);

    return $results;
}

/**
 * The pg_curl_run() options of migration.php's request to the source site's
 * API ($data is the JSON body): the explicit Content-Length it always sent,
 * 60 s, a fresh connection, no redirect. The operator types the source
 * address, and a source on the same host or LAN may answer on plain http, so
 * http is allowed; the address is not checked, because api_http_check_url()
 * refuses exactly those private addresses.
 */
function pg_migration_request_options($data)
{
    return array(
        'body'         => $data,
        'headers'      => array('Content-Type: application/json', 'Content-Length: ' . strlen($data)),
        'timeout'      => 60,
        'forbid_reuse' => true,
        'allow_http'   => true,
    );
}

/**
 * migration.php's reading of a pg_curl_run() answer from the source site's
 * API. A JSON object with a non-empty string 'status' comes back as decoded,
 * its 'message' made a string ('' when missing). Anything else (no answer,
 * an HTTP error page, a body that is not JSON) comes back as
 * array('status' => '', 'message' => '') - a communication error - with
 * 'reason' saying what went wrong ('cURL error N: text', 'HTTP N', or ''
 * when the answer simply was not JSON). Every answer carries 'errno' for
 * pg_curl_tls_hint(). Pure.
 *
 * @param array $result pg_curl_run()'s answer
 * @return array
 */
function pg_migration_response($result)
{
    $errno = isset($result['errno']) ? (int) $result['errno'] : 0;
    $body = isset($result['body']) ? (string) $result['body'] : '';
    $data = ($body !== '') ? json_decode($body, true) : null;

    if (is_array($data) && isset($data['status']) && is_string($data['status']) && $data['status'] !== '') {
        $data['message'] = (isset($data['message']) && is_scalar($data['message'])) ? (string) $data['message'] : '';
        $data['errno'] = $errno;

        return $data;
    }

    $error = isset($result['error']) ? trim((string) $result['error']) : '';
    $status = isset($result['status']) ? (int) $result['status'] : 0;
    $reason = '';

    if ($errno !== 0) {
        $reason = 'cURL error ' . $errno . ($error !== '' ? ': ' . $error : '');
    } elseif ($error !== '') {
        $reason = $error;
    } elseif ($status !== 0 && ($status < 200 || $status > 299)) {
        $reason = 'HTTP ' . $status;
    }

    return array('status' => '', 'message' => '', 'reason' => $reason, 'errno' => $errno);
}

/**
 * The detail of a failed migration request as plain text: the source site's
 * message, else the communication failure's reason, else ''. Pure.
 *
 * @param array $response pg_migration_response()'s answer
 * @return string
 */
function pg_migration_failure_detail($response)
{
    if (isset($response['message']) && (string) $response['message'] !== '') {
        return (string) $response['message'];
    }

    return isset($response['reason']) ? (string) $response['reason'] : '';
}

/**
 * The " Error: <detail>" suffix (HTML) migration.php appends to a failed
 * request's error, with the certificate hint when the failure was a TLS one.
 *
 * @param array $response pg_migration_response()'s answer
 * @return string '' or HTML with a leading space
 */
function pg_migration_error_suffix($response)
{
    $detail = pg_migration_failure_detail($response);
    $suffix = ($detail !== '') ? ' ' . lang('Error') . ': ' . h($detail) : '';

    return $suffix . h(pg_curl_tls_hint(isset($response['errno']) ? $response['errno'] : 0, true));
}

/**
 * Whether $url can be the source site's API address: an http or https
 * scheme and a host name. Pure.
 *
 * @param string $url
 * @return bool
 */
function pg_migration_url_valid($url)
{
    $url = trim((string) $url);

    if ($url === '' || preg_match('/\s/', $url)) {
        return false;
    }

    $parts = parse_url($url);

    if (!is_array($parts) || !isset($parts['scheme'], $parts['host'])) {
        return false;
    }

    return in_array(strtolower($parts['scheme']), array('http', 'https'), true) && $parts['host'] !== '';
}

/**
 * Turn a certificate-related cURL error number into a sentence in the panel
 * language.
 *
 * Without this the operator sees "cURL error 60" and has no idea that the
 * cause is a stale CA bundle on their own server rather than a fault at the
 * other end. The data/config.php advice is added only when the caller shows
 * the text to the person who made the request ($advice) and that person is
 * an administrator: other callers' texts reach channel readers, customers'
 * screens or logs, where a server setting means nothing, and many clients
 * (api_http_request()) never read ALLOW_INSECURE_UPDATE_TLS.
 *
 * @param int  $errno
 * @param bool $advice the caller's request goes through pg_curl_tls() and
 *                     its text is shown to the person who made it
 * @return string '' or a sentence with a leading space
 */
function pg_curl_tls_hint($errno, $advice = false)
{
    return pg_curl_tls_hint_text($errno, $advice && defined('USER_ROLE') && ((int) USER_ROLE === 0));
}

/**
 * pg_curl_tls_hint() with the reader decided: $admin adds the data/config.php
 * advice. Pure.
 *
 * @param int  $errno
 * @param bool $admin
 * @return string
 */
function pg_curl_tls_hint_text($errno, $admin)
{
    $errno = (int) $errno;

    // 60 CURLE_PEER_FAILED_VERIFICATION, 77 CURLE_SSL_CACERT_BADFILE,
    // 35 CURLE_SSL_CONNECT_ERROR.
    if ($errno !== 60 && $errno !== 77 && $errno !== 35) {
        return '';
    }

    $text = ' ' . lang('The certificate could not be verified: this server is most likely missing an up-to-date CA bundle.');

    if ($admin) {
        $text .= ' ' . lang('Open System Status on the dashboard: its CA store row probes the server\'s own certificate store and switches outbound connections to the bundled data/cacert.pem when that store fails.');
    }

    return $text;
}

// ----------------------------------------------------------------------------
// CA certificate bundle
// ----------------------------------------------------------------------------
// data/cacert.pem is the Mozilla root list outbound TLS is verified against
// on a host whose own certificate store is missing or failing. The site
// chooses it on its own (pg_ca_bundle_effective()): there is no setting to
// make, only the CURL_CA_BUNDLE override in data/config.php for an operator
// who wants another file. Mozilla revises the list several times a year, so
// the copy has to be refreshable from the panel; the functions below read it,
// fetch a fresh one from curl.se and swap it into place. The payment library
// under includes/iyzipay-php/ carries a copy of its own that is deliberately
// left alone: includes/ is in the file integrity scope and is only changed by
// a software release.

/**
 * Where the shipped CA bundle lives. Always the one under data/, whatever
 * CURL_CA_BUNDLE points at.
 */
function pg_ca_bundle_path()
{
    return PG_FUNCTIONS_DIR . '/data/cacert.pem';
}

/**
 * Where the last probe of the server's own certificate store is kept.
 */
function pg_ca_bundle_probe_file()
{
    return PG_FUNCTIONS_DIR . '/data/temp/ca_store.json';
}

/**
 * Whether PHP has a certificate store of its own to verify against. Pure.
 *
 * $cainfo is the curl.cainfo ini value and $locations what
 * openssl_get_cert_locations() answers: a file or directory among them that
 * exists is a store, whatever it holds; the probe finds out whether it works.
 * Without the OpenSSL extension ($locations false) a store is assumed, so
 * that the probe alone decides.
 *
 * @param string      $cainfo
 * @param array|false $locations
 * @return bool
 */
function pg_ca_bundle_php_store_present($cainfo, $locations)
{
    // Silent: open_basedir on shared hosting leaves these paths outside.
    $cainfo = trim((string) $cainfo);

    if (($cainfo !== '') && @is_file($cainfo)) {
        return true;
    }

    if (!is_array($locations)) {
        return true;
    }

    foreach (array('ini_cafile', 'default_cert_file') as $key) {
        if (!empty($locations[$key]) && is_string($locations[$key]) && @is_file($locations[$key])) {
            return true;
        }
    }

    foreach (array('ini_capath', 'default_cert_dir') as $key) {
        if (!empty($locations[$key]) && is_string($locations[$key]) && @is_dir($locations[$key])) {
            return true;
        }
    }

    return false;
}

/**
 * pg_ca_bundle_php_store_present() for this PHP, asked once per request.
 *
 * @return bool
 */
function pg_ca_bundle_php_store()
{
    static $present = null;

    if ($present === null) {
        $present = pg_ca_bundle_php_store_present(
            (string) ini_get('curl.cainfo'),
            function_exists('openssl_get_cert_locations') ? openssl_get_cert_locations() : false
        );
    }

    return $present;
}

/**
 * What a probe of the server's own store says, from its cURL error. Pure.
 *
 * 60 peer certificate cannot be verified, 77 no CA file to read, 35 and 51 a
 * handshake the store could not complete: 'needed', the store fails. 0: 'ok'.
 * Anything else - no DNS, no route, a timeout - says nothing about the
 * store: 'unknown'.
 *
 * @param int $errno
 * @return string ok|needed|unknown
 */
function pg_ca_bundle_probe_state_of($errno)
{
    $errno = (int) $errno;

    if ($errno === 0) {
        return 'ok';
    }

    if (in_array($errno, array(35, 51, 60, 77), true)) {
        return 'needed';
    }

    return 'unknown';
}

/**
 * The stored probe record from the text of data/temp/ca_store.json. Pure.
 *
 * 'state' is '' when there is no usable record: no file yet, or one that
 * does not decode or names a state the probe never writes.
 *
 * @param string|false $text
 * @return array state, checked_at, error
 */
function pg_ca_bundle_probe_decode($text)
{
    $record = array('state' => '', 'checked_at' => 0, 'error' => '');

    if (!is_string($text) || ($text === '')) {
        return $record;
    }

    $data = @json_decode($text, true);

    if (!is_array($data) || !isset($data['state']) || !in_array($data['state'], array('ok', 'needed', 'unknown'), true)) {
        return $record;
    }

    $record['state'] = $data['state'];
    $record['checked_at'] = isset($data['checked_at']) ? (int) $data['checked_at'] : 0;
    $record['error'] = isset($data['error']) ? (string) $data['error'] : '';

    return $record;
}

/**
 * The last probe's record, read once per request.
 *
 * @param bool $fresh true to read the file again (after a probe)
 * @return array state, checked_at, error
 */
function pg_ca_bundle_probe_read($fresh = false)
{
    static $record = null;

    if (($record === null) || $fresh) {
        $record = pg_ca_bundle_probe_decode(@file_get_contents(pg_ca_bundle_probe_file()));
    }

    return $record;
}

/**
 * Whether the probe should run again. Pure.
 *
 * Once a day, so that a store that breaks (a package update that empties
 * it) or heals is noticed without anyone opening the dashboard; a probe
 * that reached nothing is tried again after an hour.
 *
 * @param array $record pg_ca_bundle_probe_read()
 * @param int   $now
 * @return bool
 */
function pg_ca_bundle_probe_due($record, $now)
{
    $age = (int) $now - (int) $record['checked_at'];

    if ($record['state'] === 'unknown') {
        return $age > 3600;
    }

    return ($record['state'] === '') || ($age > 86400);
}

/**
 * Probe the server's own certificate store and record the answer.
 *
 * One HEAD request with a five-second limit to the bundle's source, verified
 * against the store cURL finds on its own: no CURLOPT_CAINFO, so the shipped
 * file never hides a failing store, and never ALLOW_INSECURE_UPDATE_TLS,
 * which would hide it the same way. PROXY_ADDRESS is honoured, as every
 * other outbound call does. The record goes to data/temp/ca_store.json
 * through a temporary file, so a reader never sees it half written; a
 * data/temp that cannot be written leaves the choice at its default and the
 * System Status row says what was found.
 *
 * Runs from System Status and once a day from the general job
 * (pg_ca_bundle_probe_daily()), never from an outbound call itself.
 *
 * @return array state, checked_at, error
 */
function pg_ca_bundle_probe_run()
{
    $record = array('state' => 'unknown', 'checked_at' => time(), 'error' => '');

    if (function_exists('curl_init')) {
        $source = pg_ca_bundle_source_url();
        $probe = curl_init(($source !== '') ? $source : 'https://curl.se/ca/cacert.pem');

        $options = array(
            CURLOPT_NOBODY         => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT        => 5,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_PROTOCOLS      => CURLPROTO_HTTPS,
            CURLOPT_USERAGENT      => 'Pinegrap/' . (defined('VERSION') ? VERSION : '') . ' (ca-probe)',
        );

        if (defined('PROXY_ADDRESS') && (PROXY_ADDRESS != '')) {
            $options[CURLOPT_PROXY] = (string) PROXY_ADDRESS;
        }

        curl_setopt_array($probe, $options);
        curl_exec($probe);
        $errno = (int) curl_errno($probe);
        $error = (string) curl_error($probe);
        unset($probe);

        $record['state'] = pg_ca_bundle_probe_state_of($errno);
        $record['error'] = ($errno !== 0) ? $errno . ': ' . $error : '';
    } else {
        $record['error'] = 'cURL is not available';
    }

    $file = pg_ca_bundle_probe_file();
    $folder = dirname($file);

    if (is_dir($folder) && is_writable($folder)) {
        $temporary = $folder . '/ca_store.' . bin2hex(random_bytes(4)) . '.tmp';
        $text = json_encode($record);

        if ((@file_put_contents($temporary, $text, LOCK_EX) === strlen($text)) && !@rename($temporary, $file)) {
            // rename() over an existing file fails on Windows with some PHP
            // builds; the record is then written in place.
            @file_put_contents($file, $text, LOCK_EX);
            @unlink($temporary);
        }
    }

    pg_ca_bundle_probe_read(true);

    return $record;
}

/**
 * The general job's daily probe: runs when due and while no override makes
 * the choice (with CURL_CA_BUNDLE set the server's store is never used, so
 * there is nothing to find out).
 *
 * @return array|false the record, or false when nothing ran
 */
function pg_ca_bundle_probe_daily()
{
    if (defined('CURL_CA_BUNDLE') && is_string(CURL_CA_BUNDLE) && (trim(CURL_CA_BUNDLE) !== '') && is_file(trim(CURL_CA_BUNDLE))) {
        return false;
    }

    if (!pg_ca_bundle_probe_due(pg_ca_bundle_probe_read(), time())) {
        return false;
    }

    return pg_ca_bundle_probe_run();
}

/**
 * Which store an outbound TLS connection is verified against. Pure.
 *
 * In this order:
 *   1. the CURL_CA_BUNDLE override, when it names a file that exists;
 *   2. the shipped data/cacert.pem, when PHP has no store of its own or the
 *      last probe found the server's store failing;
 *   3. '' - the server's own store, which is also all there is when the
 *      shipped file is missing.
 *
 * @param string $override    CURL_CA_BUNDLE, '' when unset or missing
 * @param string $shipped     path of data/cacert.pem, '' when missing
 * @param bool   $php_store   pg_ca_bundle_php_store()
 * @param string $probe_state the record's state ('' for none yet)
 * @return array file ('' for the server's store), reason
 *               (override|no_store|probe|server)
 */
function pg_ca_bundle_choose($override, $shipped, $php_store, $probe_state)
{
    $override = (string) $override;
    $shipped = (string) $shipped;

    if ($override !== '') {
        return array('file' => $override, 'reason' => 'override');
    }

    if ($shipped !== '') {
        if (!$php_store) {
            return array('file' => $shipped, 'reason' => 'no_store');
        }

        if ($probe_state === 'needed') {
            return array('file' => $shipped, 'reason' => 'probe');
        }
    }

    return array('file' => '', 'reason' => 'server');
}

/**
 * pg_ca_bundle_choose() for this site, with what it was decided from.
 *
 * 'override_missing' is CURL_CA_BUNDLE when it names a file that is not
 * there (the choice then goes on without it, and the System Status row
 * says so); 'probe' is the last probe's record; 'shipped' says whether
 * data/cacert.pem exists.
 *
 * @return array file, reason, override_missing, probe, shipped
 */
function pg_ca_bundle_choice()
{
    $override = (defined('CURL_CA_BUNDLE') && is_string(CURL_CA_BUNDLE)) ? trim(CURL_CA_BUNDLE) : '';
    $override_missing = (($override !== '') && !is_file($override));
    $shipped = pg_ca_bundle_path();
    $shipped_exists = is_file($shipped);
    $probe = pg_ca_bundle_probe_read();

    $choice = pg_ca_bundle_choose(
        $override_missing ? '' : $override,
        $shipped_exists ? $shipped : '',
        pg_ca_bundle_php_store(),
        $probe['state']
    );

    $choice['override_missing'] = $override_missing ? $override : '';
    $choice['probe'] = $probe;
    $choice['shipped'] = $shipped_exists;

    return $choice;
}

/**
 * The CA file every outbound TLS connection verifies against, or '' for the
 * server's own store. Every reader of CURL_CA_BUNDLE goes through here:
 * pg_curl_tls(), api_http_request() and the stream contexts of the design
 * import, the IMAP client and the licence check.
 *
 * Reads two files at most (the override and the probe record, the latter
 * once per request) and never runs the probe itself.
 *
 * @return string
 */
function pg_ca_bundle_effective()
{
    $choice = pg_ca_bundle_choice();

    return $choice['file'];
}

/**
 * The URL a fresh bundle is fetched from.
 *
 * curl.se publishes Mozilla's list as a single PEM file. A host that cannot
 * reach it (a mirror, an internal proxy) sets CA_BUNDLE_SOURCE_URL in
 * config.php. Only https is accepted: the file decides which certificates the
 * software will trust, and fetching it over plain http would let anyone on
 * the path hand the server their own list. Returns '' when the override is
 * not an https URL, so the caller refuses rather than falling back silently.
 */
function pg_ca_bundle_source_url()
{
    $url = 'https://curl.se/ca/cacert.pem';

    if (defined('CA_BUNDLE_SOURCE_URL') && is_string(CA_BUNDLE_SOURCE_URL) && (trim(CA_BUNDLE_SOURCE_URL) !== '')) {
        $url = trim(CA_BUNDLE_SOURCE_URL);
    }

    if (!preg_match('#^https://[^\s/?\#]+(?:[/?\#]\S*)?$#i', $url)) {
        return '';
    }

    return $url;
}

/**
 * Read what a bundle says about itself.
 *
 * The header curl.se writes reads
 *   ## Certificate data from Mozilla as of: Tue Jan 10 04:12:06 2023 GMT
 * and is the only date the file carries. 'stamp' is that line as a Unix
 * time, 0 when the header is missing or unreadable. 'count' is the number of
 * "-----BEGIN CERTIFICATE-----" markers, which is the number of roots.
 */
function pg_ca_bundle_inspect($text)
{
    $text = (string) $text;

    $stamp = 0;
    $date = '';

    // The header sits within the first few lines of the file.
    if (preg_match('/^##\s*Certificate data from Mozilla as of:\s*(.+?)\s*$/m', substr($text, 0, 4096), $match)) {
        $date = $match[1];
        $parsed = strtotime($date);
        if ($parsed !== false && $parsed > 0) {
            $stamp = (int) $parsed;
        }
    }

    return array(
        'stamp' => $stamp,
        'date'  => $date,
        'count' => substr_count($text, '-----BEGIN CERTIFICATE-----'),
        'size'  => strlen($text),
    );
}

/**
 * The shipped bundle as the maintenance row reports it.
 *
 * 'mode' says what outbound TLS actually verifies against:
 *   this     the CURL_CA_BUNDLE override points at data/cacert.pem
 *   other    the override points at some other file (named in 'configured')
 *   shipped  the site chose data/cacert.pem itself ('reason': no_store when
 *            PHP has no store of its own, probe when the server's store
 *            failed the last probe)
 *   system   the server's own store
 * The tool always writes data/cacert.pem; the mode only tells the operator
 * whether that file is the one in use.
 */
function pg_ca_bundle_status()
{
    $path = pg_ca_bundle_path();

    $status = array(
        'path'       => $path,
        'exists'     => is_file($path),
        'stamp'      => 0,
        'date'       => '',
        'count'      => 0,
        'size'       => 0,
        'mode'       => 'system',
        'reason'     => 'server',
        'configured' => '',
        'source'     => pg_ca_bundle_source_url(),
    );

    if ($status['exists'] && is_readable($path)) {
        $text = @file_get_contents($path);
        if ($text !== false) {
            $status = array_merge($status, pg_ca_bundle_inspect($text));
        }
    }

    $choice = pg_ca_bundle_choice();
    $status['reason'] = $choice['reason'];

    if ($choice['reason'] === 'override') {
        $status['configured'] = $choice['file'];

        // realpath() so that a relative path, a symlink or a differently
        // spelled separator still counts as the same file.
        $configured_real = @realpath($choice['file']);
        $shipped_real = @realpath($path);

        if (($configured_real !== false) && ($shipped_real !== false) && ($configured_real === $shipped_real)) {
            $status['mode'] = 'this';
        } else {
            $status['mode'] = 'other';
        }
    } elseif ($choice['file'] !== '') {
        $status['mode'] = 'shipped';
    }

    return $status;
}

/**
 * Whether the System Status row probes the server's store before it
 * answers: never while the override makes the choice, otherwise only when
 * the last probe is due again (pg_ca_bundle_probe_due()). Pure.
 *
 * @param string $reason pg_ca_bundle_choice()'s 'reason'
 * @param array  $record pg_ca_bundle_probe_read()
 * @param int    $now
 * @return bool
 */
function pg_ca_bundle_config_probe_now($reason, $record, $now)
{
    if ((string) $reason === 'override') {
        return false;
    }

    return pg_ca_bundle_probe_due($record, $now);
}

/**
 * The CA store as the System Status row reports it.
 *
 * Runs the probe of the server's own store first when it is due
 * (pg_ca_bundle_probe_due(): a day after the last answer, an hour after one
 * that reached nothing), unless the CURL_CA_BUNDLE override makes the choice
 * (that store is then never used). Otherwise the record of the last probe,
 * the general job's daily one or an earlier status build's, is read. The
 * status checks are built inside the dashboard's request every ten minutes,
 * and a probe in each build put a request to another server, up to five
 * seconds, into that page.
 *
 * 'state':
 *   ok        the chosen store verifies: the override, the shipped file
 *             (PHP has no store, or the server's store failed the probe),
 *             or the server's own store, which the probe passed
 *   unknown   the server's own store is in use and the probe reached
 *             nothing, so nothing can be said about it
 *   broken    CURL_CA_BUNDLE names a file that does not exist; the site
 *             chose without it
 *   needed    the server's store is missing or failing and data/cacert.pem
 *             is missing too, so outbound HTTPS fails: update the bundle
 * 'choice' is pg_ca_bundle_choice() after the probe.
 *
 * @return array state, choice
 */
function pg_ca_bundle_config_state()
{
    $choice = pg_ca_bundle_choice();

    if (pg_ca_bundle_config_probe_now($choice['reason'], pg_ca_bundle_probe_read(), time())) {
        pg_ca_bundle_probe_run();
        $choice = pg_ca_bundle_choice();
    }

    $state = 'ok';

    if ($choice['override_missing'] !== '') {
        $state = 'broken';
    } elseif (($choice['reason'] === 'server') && !$choice['shipped'] && (!pg_ca_bundle_php_store() || ($choice['probe']['state'] === 'needed'))) {
        $state = 'needed';
    } elseif (($choice['reason'] === 'server') && ($choice['probe']['state'] !== 'ok')) {
        $state = 'unknown';
    }

    return array('state' => $state, 'choice' => $choice);
}

/**
 * Download the current Mozilla root list and replace data/cacert.pem with it.
 *
 * The download is verified with pg_curl_tls() -- the same rule as the update
 * channel, and for the same reason: this file decides what the software will
 * trust from now on. A file that arrives is then checked before it is
 * believed: a plausible size, the curl.se header with a date newer than the
 * installed one (a downgrade is refused, a same-day file is reported as
 * already current), at least a hundred roots, and every PEM block parsed by
 * OpenSSL. Only then is it written -- to a temporary file in data/temp/ that
 * is renamed over the target, so the bundle in use is never half written.
 *
 * Returns array('status' => 'success'|'unchanged'|'error', 'message' => ...)
 * with 'stamp' and 'count' of the new file on success. Every message is
 * already translated.
 */
function pg_ca_bundle_update()
{
    $target = pg_ca_bundle_path();
    $current = pg_ca_bundle_status();
    $source = pg_ca_bundle_source_url();

    if ($source === '') {
        return array(
            'status'  => 'error',
            'message' => lang('CA_BUNDLE_SOURCE_URL in config.php must be an https address. Nothing was downloaded.'),
        );
    }

    if (!function_exists('curl_init')) {
        return array(
            'status'  => 'error',
            'message' => lang('The cURL extension is not available, so the bundle cannot be downloaded.'),
        );
    }

    if (!function_exists('openssl_x509_read')) {
        return array(
            'status'  => 'error',
            'message' => lang('The OpenSSL extension is not available, so the downloaded certificates cannot be checked.'),
        );
    }

    // ── Download ─────────────────────────────────────────────────────────
    // A redirect is followed, but only to another https address: the scheme
    // check on the configured URL would mean nothing if the server could
    // answer with a Location header pointing at http. Anything past
    // max_size is not a CA bundle; stop reading rather than buffer it. Twice
    // the upper size bound to leave room for the check below to report the
    // real size.
    $answer = pg_curl_run('GET', $source, array(
        'timeout'         => 90,
        'connect_timeout' => 15,
        'follow'          => 3,
        'forbid_reuse'    => true,
        'max_size'        => 4 * 1024 * 1024,
    ));
    $curl_errno = $answer['errno'];
    $curl_error = $answer['error'];
    $http_code = $answer['status'];
    $body = $answer['body'];

    if ($curl_errno !== 0) {
        return array(
            'status'  => 'error',
            'message' => lang(array(
                'string' => 'The bundle could not be downloaded from {var:1}: cURL error {var:2}, {var:3}.',
                'vars'   => array($source, $curl_errno, $curl_error),
            )) . pg_curl_tls_hint($curl_errno, true),
        );
    }

    if ($http_code !== 200) {
        return array(
            'status'  => 'error',
            'message' => lang(array(
                'string' => 'The bundle could not be downloaded from {var:1}: the server answered HTTP {var:2}.',
                'vars'   => array($source, $http_code),
            )),
        );
    }

    // ── Validate ─────────────────────────────────────────────────────────
    $incoming = pg_ca_bundle_inspect($body);

    // Mozilla's list has been between 200 and 260 KB for years; a 404 page,
    // a proxy notice or a truncated transfer is well outside that.
    if (($incoming['size'] < 50 * 1024) || ($incoming['size'] > 2 * 1024 * 1024)) {
        return array(
            'status'  => 'error',
            'message' => lang(array(
                'string' => 'The downloaded file is {var:1}, which is not the size of a CA bundle (50 KB to 2 MB). Nothing was changed.',
                'vars'   => array(convert_bytes_to_string($incoming['size'], 1)),
            )),
        );
    }

    if ($incoming['stamp'] <= 0) {
        return array(
            'status'  => 'error',
            'message' => lang('The downloaded file has no readable "Certificate data from Mozilla as of" header, so it is not a CA bundle. Nothing was changed.'),
        );
    }

    if ($incoming['count'] < 100) {
        return array(
            'status'  => 'error',
            'message' => lang(array(
                'string' => 'The downloaded file holds {var:1} certificate(s); a CA bundle has at least 100. Nothing was changed.',
                'vars'   => array(pg_format_number($incoming['count'], 0)),
            )),
        );
    }

    // Every block has to be a certificate OpenSSL can read. One that is not
    // means a corrupt transfer or a file that only looks like a bundle, and
    // cURL would refuse the whole file at the first bad block anyway -- with
    // every outbound connection failing until somebody worked out why.
    $blocks = array();
    preg_match_all('/-----BEGIN CERTIFICATE-----\R.+?\R-----END CERTIFICATE-----/s', $body, $blocks);

    if (count($blocks[0]) !== $incoming['count']) {
        return array(
            'status'  => 'error',
            'message' => lang('The downloaded file has a certificate block without an end marker, so it is not a complete bundle. Nothing was changed.'),
        );
    }

    foreach ($blocks[0] as $index => $block) {
        $certificate = @openssl_x509_read($block);
        if ($certificate === false) {
            return array(
                'status'  => 'error',
                'message' => lang(array(
                    'string' => 'Certificate {var:1} of {var:2} in the downloaded file could not be parsed. Nothing was changed.',
                    'vars'   => array($index + 1, $incoming['count']),
                )),
            );
        }
        // Freed with the variable; openssl_x509_free() is a no-op since
        // PHP 8.0 and deprecated in 8.4.
        unset($certificate);
    }

    // The header dates are compared, not the files' own modification times:
    // a re-downloaded copy of the same list is not an update, and a mirror
    // that still serves last year's file must not overwrite this year's.
    if ($current['stamp'] > 0) {
        if ($incoming['stamp'] < $current['stamp']) {
            return array(
                'status'  => 'error',
                'message' => lang(array(
                    'string' => 'The downloaded bundle is dated {var:1}, older than the installed one dated {var:2}. A downgrade is refused; nothing was changed.',
                    'vars'   => array(pg_ca_bundle_date($incoming['stamp']), pg_ca_bundle_date($current['stamp'])),
                )),
            );
        }

        if ($incoming['stamp'] === $current['stamp']) {
            return array(
                'status'  => 'unchanged',
                'message' => lang(array(
                    'string' => 'The installed bundle is already the current one: Mozilla data as of {var:1}, {var:2} root certificate(s). Nothing was changed.',
                    'vars'   => array(pg_ca_bundle_date($current['stamp']), pg_format_number($current['count'], 0)),
                )),
                'stamp'   => $current['stamp'],
                'count'   => $current['count'],
            );
        }
    }

    // ── Write ────────────────────────────────────────────────────────────
    //
    // The new file is written beside the target and renamed over it, so a
    // request verifying a connection at that moment sees either the whole
    // old file or the whole new one. The mode of the old file is kept: an
    // operator who opened it for the FTP user should not find it closed.
    $temp_directory = PG_FUNCTIONS_DIR . '/data/temp';

    if (!is_dir($temp_directory)) {
        @mkdir($temp_directory, 0755, true);
    }

    $temp_file = @tempnam($temp_directory, 'cacert_');

    // tempnam() falls back to the system temp directory when the one it is
    // given is not writable, and rename() across file systems is a copy
    // rather than an atomic swap. Refuse rather than write somewhere else.
    if (($temp_file === false) || (dirname($temp_file) !== $temp_directory && realpath(dirname($temp_file)) !== realpath($temp_directory))) {
        if ($temp_file !== false) {
            @unlink($temp_file);
        }
        return array(
            'status'  => 'error',
            'message' => lang('data/temp/ is not writable, so the new bundle could not be staged. Nothing was changed.'),
        );
    }

    $written = @file_put_contents($temp_file, $body, LOCK_EX);

    if (($written === false) || ($written !== strlen($body))) {
        @unlink($temp_file);
        return array(
            'status'  => 'error',
            'message' => lang('The new bundle could not be written to data/temp/. Nothing was changed.'),
        );
    }

    $mode = ($current['exists'] && (@fileperms($target) !== false)) ? (fileperms($target) & 0777) : 0644;
    function_exists('chmod') && @chmod($temp_file, $mode);

    if (!@rename($temp_file, $target)) {
        // Some Windows builds refuse to rename over an existing file; a copy
        // is the fallback there, and the staged file is removed either way.
        $copied = ($current['exists'] && is_writable($target)) ? @copy($temp_file, $target) : false;
        @unlink($temp_file);

        if (!$copied) {
            return array(
                'status'  => 'error',
                'message' => lang('data/cacert.pem could not be replaced. Check that the web server may write to data/. Nothing was changed.'),
            );
        }
    }

    clearstatcache(true, $target);

    // The System Status card caches its checks for ten minutes and would
    // keep reporting the old date until then.
    $status_cache = PG_FUNCTIONS_DIR . '/data/temp/system_status_cache.json';

    if (file_exists($status_cache)) {
        @unlink($status_cache);
    }

    return array(
        'status'  => 'success',
        'message' => lang(array(
            'string' => 'data/cacert.pem was updated: Mozilla data as of {var:1}, {var:2} root certificate(s) (previously {var:3}, {var:4}).',
            'vars'   => array(
                pg_ca_bundle_date($incoming['stamp']),
                pg_format_number($incoming['count'], 0),
                ($current['stamp'] > 0) ? pg_ca_bundle_date($current['stamp']) : lang('no header'),
                pg_format_number($current['count'], 0),
            ),
        )),
        'stamp'   => $incoming['stamp'],
        'count'   => $incoming['count'],
    );
}

/**
 * A bundle's Mozilla date the way the rest of the panel writes dates.
 */
function pg_ca_bundle_date($stamp)
{
    $stamp = (int) $stamp;

    if ($stamp <= 0) {
        return '';
    }

    // The installer and the command line reach this before the site's
    // date format is known.
    if (defined('DATE_FORMAT')) {
        return date(get_date_format_code() . '/Y', $stamp);
    }

    return date('Y-m-d', $stamp);
}

/**
 * Which update channel this installation follows: 'stable' or 'beta'.
 *
 * One place decides, because three separate paths ask the update server the
 * same question — the daily check (software_update_check.php), the updater
 * screen (software_update.php) and the updater's own steps (api.php) — and a
 * site that checked one channel and downloaded the other would install a
 * package it never compared against its own version.
 *
 * config.software_update_channel arrives with 2026.4.4. Anything older, or a
 * request that runs before init.php has read the config row (the installer,
 * a job that includes functions.php on its own), reads 'stable': the channel
 * every installation was on before the setting existed.
 *
 * download_assistant.php deliberately stays on stable. It is the hand-run
 * rescue path for a site whose software is already broken, and the answer to
 * "my site is down" is the release everybody else is running.
 */
function pg_update_channel()
{
    if (defined('SOFTWARE_UPDATE_CHANNEL') && SOFTWARE_UPDATE_CHANNEL === 'beta') {
        return 'beta';
    }

    return 'stable';
}

/**
 * The channels whose releases a site on $site_channel installs, most stable
 * first: a beta site also takes the stable releases, so a beta tester reaches
 * the stable release of the version it tested; a stable site takes stable
 * releases only.
 *
 * @param string $site_channel pg_update_channel()
 * @return array
 */
function pg_update_channels_followed($site_channel)
{
    return ((string) $site_channel === 'beta') ? array('stable', 'beta') : array('stable');
}

/**
 * Whether a site on $site_channel installs a release of $release_channel
 * (pg_update_channels_followed()).
 *
 * @param string $site_channel
 * @param mixed  $release_channel
 * @return bool
 */
function pg_update_channel_accepts($site_channel, $release_channel)
{
    return in_array($release_channel, pg_update_channels_followed($site_channel), true);
}

function pg_looks_like_zip($bytes)
{
    if (!is_string($bytes) || strlen($bytes) < 4) {
        return false;
    }

    $magic = substr($bytes, 0, 4);

    return ($magic === "PK\x03\x04" || $magic === "PK\x05\x06" || $magic === "PK\x07\x08");
}

/**
 * Extract an update archive and PROVE every entry landed on disk, in one call
 * or in calls of $options['seconds'] that go on where the last one stopped.
 *
 * ZipArchive::extractTo() stops at the first entry it cannot write and says
 * so only in its return value; a caller that ignored it reported a
 * half-updated installation as a success.
 *
 * The live tree is never extracted over. Requests run while an update writes
 * its files, and a file truncated and rewritten in place is read cut, empty
 * or missing by them. So the archive is unpacked into a staging folder under
 * data/temp, proven there, and only the files that are new or whose content
 * differs from the one on the disk are moved into place by rename(), which a
 * reader sees as the whole old file or the whole new one.
 *
 * In order ('phase' of the state):
 *
 *   start    The archive opens with CHECKCONS, so a truncated or corrupt
 *            download is rejected before a single file is touched. Every
 *            entry name must be a plain relative path under the destination
 *            (pg_update_safe_entry()); one that is not refuses the whole
 *            archive. The disk takes the unpacked package
 *            (pg_update_disk_enough()).
 *   unpack   Each entry is unpacked into the staging folder, has the size and
 *            CRC-32 the archive recorded, and is compared with the file on
 *            the disk, never with a stored list, so a file changed by hand is
 *            rewritten. The staged copy of an unchanged file is not kept.
 *   check    Every changed file can be replaced. A file that exists and
 *            cannot be written to - left behind by another system user, or
 *            made read-only - is taken over (phase take,
 *            pg_extract_archive_take_over()) when its folder takes new files,
 *            since replacing it needs only the directory; it is never missing
 *            on the way. What cannot be replaced is reported BEFORE anything
 *            is placed.
 *   beside   The files are brought next to their targets, all or none
 *            (pg_extract_archive_bring()).
 *   ready    Every live file is looked at again: one that changed since it
 *            was compared is compared again, and unpacked again when it is no
 *            longer the package's.
 *   place    The files are renamed over their targets in
 *            pg_update_write_order() (added files first, entry points last;
 *            $options['reverse'] for a rollback), then each is on disk with
 *            the archive's size and CRC-32. Existence alone was once the
 *            check, and that is what an old copy satisfies. Where a rename is
 *            refused (a file held open on Windows) the file is copied over
 *            the target and counted in 'copied'. This phase is never split:
 *            it begins at the start of a call and goes on when the client
 *            hangs up. A call killed in it goes on with the files not yet
 *            renamed.
 *
 * With 'seconds' the first call only starts the run and answers its id at
 * once, so the screen can go on after any later call that is cut. A call
 * works on units until the time is over and then answers 'done' false.
 *
 * $options:
 *   'staging'  the folder the staging folder is made in (default data/temp)
 *   'reverse'  the rollback order
 *   'free'     the free bytes to assume instead of asking the disk (tests)
 *   'seconds'  working time of this call, 0 (default) runs to the end
 *   'run'      the run id an earlier call answered, '' to start
 *   'key'      the secret of the person's session (pg_update_run_key()); the
 *              state is signed with it, so nobody else can go on with the run
 *   'sha256'   the archive's SHA-256 when the caller has just checked it
 *   'work'     the rollback's working folder name, removed with the run
 *   'keep'     true: the caller ends the run with pg_extract_archive_end()
 *              once it has recorded the result; until then the lock is held
 *              and a killed call can still go on
 *   'now'      the time to tell files just written by (tests)
 *   'log'      callable(string) for the Site Log line (tests)
 *
 * Returns array(
 *     'ok'        => bool,
 *     'done'      => bool    false with ok: call again with 'run',
 *     'run'       => string,
 *     'wait'      => int     seconds to wait before the next call,
 *     'progress'  => string  a line for the screen while not done,
 *     'part'      => float   the share done, 0 to 1,
 *     'message'   => string,
 *     'missing'   => array   entries that did not land on disk,
 *     'stale'     => array   entries that are on disk but are not the archive's,
 *     'blocked'   => array   entries that could not have been replaced (nothing was placed),
 *     'busy'      => bool    set, true, when another run was replacing files (nothing was placed),
 *     'copied'    => int     files copied where a rename was refused,
 *     'unchanged' => int     entries already on the disk as the archive has them,
 *     'files'     => array   absolute paths written, in the order written, on success
 * ).
 */
function pg_extract_archive($archive_path, $destination, array $options = array())
{
    $result = array('ok' => false, 'done' => false, 'run' => '', 'wait' => 0, 'progress' => '', 'part' => 0, 'message' => '', 'missing' => array(), 'stale' => array(), 'blocked' => array(), 'copied' => 0, 'unchanged' => 0);
    $started = microtime(true);
    $seconds = isset($options['seconds']) ? (float) $options['seconds'] : 0;
    $run = isset($options['run']) ? $options['run'] : '';
    $key = (isset($options['key']) && ((string) $options['key'] !== '')) ? (string) $options['key'] : bin2hex(random_bytes(16));

    if (!class_exists('ZipArchive')) {
        $result['message'] = lang('The ZipArchive extension is not available on this server.');
        return $result;
    }

    if (!is_file($archive_path) || filesize($archive_path) < 4) {
        $result['message'] = lang('The downloaded archive is missing or empty.');
        return $result;
    }

    $destination = rtrim($destination, '/\\') . '/';
    $parent = rtrim(isset($options['staging']) ? (string) $options['staging'] : PG_FUNCTIONS_DIR . '/data/temp', '/\\');

    if (!is_dir($parent)) {
        @mkdir($parent, 0755, true);
    }

    $listed = null;

    if ($run === '') {
        $listed = pg_extract_archive_list($archive_path);

        if ($listed['message'] !== '') {
            $result['message'] = $listed['message'];
            $result['blocked'] = $listed['blocked'];
            return $result;
        }
    }

    // One run at a time: a second one would delete the new files the first
    // has waiting next to their targets. The lock is held until this call
    // ends; between two calls the claim file keeps others out.
    $lock = pg_extract_archive_lock($parent);

    if ($lock === false) {
        if ($run !== '') {
            // The last call of this run still works although its answer was
            // cut on the way.
            $result['ok'] = true;
            $result['run'] = (string) $run;
            $result['wait'] = 3;
            $result['progress'] = lang('The server is still working on the last part...');
            return $result;
        }

        return pg_extract_archive_busy($result);
    }

    $sha256 = isset($options['sha256']) ? strtolower((string) $options['sha256']) : (string) @hash_file('sha256', $archive_path);

    if ($run === '') {
        if (pg_extract_archive_claimed(pg_extract_archive_claim($parent), $key, time())) {
            return pg_extract_archive_busy($result);
        }

        pg_extract_archive_sweep($parent, $destination, array_keys($listed['entries']), array(basename($archive_path), isset($options['work']) ? (string) $options['work'] : ''), ($lock !== null), isset($options['log']) ? $options['log'] : null);

        // Asked before anything is written. disk_free_space is on many hosts'
        // disable_functions list; an unknown answer does not refuse.
        if (array_key_exists('free', $options)) {
            $free = $options['free'];
        } else {
            $free = function_exists('disk_free_space') ? @disk_free_space($parent) : false;
        }

        if (!pg_update_disk_enough($free, $listed['needed'])) {
            $result['message'] = lang(array(
                'string' => 'There is not enough free disk space to unpack the update: {var:1} is needed, {var:2} is free. Nothing was changed. Free some disk space and try again.',
                'vars' => array(convert_bytes_to_string($listed['needed'] + max($listed['needed'] / 10, 5 * 1048576), 1), convert_bytes_to_string((float) $free, 1)),
            ));
            return $result;
        }

        $run = bin2hex(random_bytes(6));
        $staging = $parent . '/update_stage_' . $run;

        if (!@mkdir($staging, 0755, true)) {
            $result['message'] = lang(array('string' => 'The folder {var:1} could not be created.', 'vars' => array(basename($parent) . '/' . basename($staging))));
            return $result;
        }

        $state = pg_extract_archive_state_start($run, $sha256, $destination, !empty($options['reverse']), $listed['entries'], array(
            'started' => time(),
            'archive' => basename($archive_path),
            'work'    => isset($options['work']) ? (string) $options['work'] : '',
        ));
        $begun = true;
    } else {
        $staging = $parent . '/update_stage_' . pg_extract_archive_run_id($run);
        $state = (pg_extract_archive_run_id($run) !== '') ? pg_update_state_read($staging . '/' . PG_UPDATE_STATE_FILE, $key) : null;

        // Damaged, another package's, another run's or another person's: it
        // is not followed. Its leftovers go when the next run starts.
        if (!pg_extract_archive_state_ok($state, $run, $sha256, $destination, !empty($options['reverse']))) {
            $result['message'] = lang('The replacement of the files was stopped and cannot go on. Start again from the beginning.');
            return $result;
        }

        $begun = false;
    }

    $save = function () use (&$state, $staging, $parent, $key) {
        pg_extract_archive_claim_write($parent, $state, $key);

        return pg_update_state_write($staging . '/' . PG_UPDATE_STATE_FILE, $state, $key);
    };

    // Every refusal before a file is placed takes back what the run made.
    $fail = function ($message, $extra = array()) use (&$result, &$state, $staging, $destination, $parent) {
        pg_extract_archive_take_back($destination, $state);
        pg_backup_delete_tree($staging);
        @unlink($parent . '/' . PG_UPDATE_CLAIM_FILE);

        return array_merge($result, array('message' => (string) $message), $extra);
    };

    $pending = function () use (&$result, &$state, $run) {
        return array_merge($result, array('ok' => true, 'run' => (string) $run), pg_extract_archive_progress($state));
    };

    $not_saved = lang('The update could not be unpacked into its working folder. The disk may be full. Nothing was changed.');

    if ($begun) {
        if (!$save()) {
            return $fail($not_saved);
        }

        // Answered at once: whatever cuts a later call, the screen has the id
        // to go on with.
        if ($seconds > 0) {
            return $pending();
        }
    }

    $units = 0;
    $now = isset($options['now']) ? (int) $options['now'] : time();
    $saved_at = microtime(true);
    $zip = null;
    $folder_answers = array();

    // Whether the time of this call is over; every call does one unit at
    // least, so a run always comes to its end.
    $late = function () use (&$units, $seconds, $started) {
        return ($seconds > 0) && ($units > 0) && ((microtime(true) - $started) >= $seconds);
    };

    while ($state['phase'] !== 'place') {
        $phase = $state['phase'];

        if ($phase === 'ready') {
            // Placing begins with the whole time of a call before it.
            if (($seconds > 0) && ($units > 0)) {
                return $save() ? $pending() : $fail($not_saved);
            }

            $looked = pg_extract_archive_look_again($destination, $state, $late, $units, $now);

            // Files written this moment are settled two seconds later, so
            // the next call does not read them all again.
            if (!$looked) {
                return $save() ? array_merge($pending(), array('wait' => 2)) : $fail($not_saved);
            }

            if ($state['phase'] !== 'ready') {
                if (++$state['rounds'] > 5) {
                    return $fail(lang('The software files on this server keep changing while the update prepares the new ones, so nothing was replaced. Stop what else is writing them and start again.'));
                }

                continue;
            }

            // All or none: a file that went away since is found here.
            clearstatcache();

            foreach ($state['entries'] as $entry => $file) {
                if (($file['kind'] !== 'same') && (@filesize($destination . $entry . PG_UPDATE_BESIDE_SUFFIX) !== $file['size'])) {
                    return $fail(lang('The replacement of the files was stopped and cannot go on. Start again from the beginning.'));
                }
            }

            $state['phase'] = 'place';

            // Saved first, so a killed call is known to have placed files.
            if (!$save()) {
                return $fail($not_saved);
            }

            break;
        }

        $list = ($phase === 'unpack') ? $state['queue'] : (($phase === 'take') ? $state['take'] : $state['todo']);

        while ($state['next'] < count($list)) {
            if ($late()) {
                return $save() ? $pending() : $fail($not_saved);
            }

            $entry = (string) $list[$state['next']];
            $target = $destination . $entry;

            if ($phase === 'unpack') {
                if ($zip === null) {
                    $zip = new ZipArchive();

                    if ($zip->open($archive_path) !== true) {
                        return $fail(lang('The archive could not be opened. It might be damaged.'));
                    }
                }

                $failed = pg_extract_archive_unpack($zip, $staging, $target, $entry, $state['entries'][$entry], $now);

                if ($failed === 'write') {
                    return $fail($not_saved);
                } elseif ($failed !== '') {
                    $state['wrong'][] = $entry;
                } elseif ($state['entries'][$entry]['kind'] !== 'same') {
                    $state['todo'][] = $entry;
                }
            } elseif ($phase === 'check') {
                $answer = pg_extract_archive_replaceable($target, $folder_answers);

                if ($answer === 'blocked') {
                    $state['blocked'][] = $entry;
                } elseif ($answer === 'take') {
                    $state['take'][] = $entry;
                }
            } elseif ($phase === 'take') {
                $state['blocked'] = pg_extract_archive_take_over($destination, array($entry));
            } elseif (!pg_extract_archive_bring($staging . '/' . $entry, $target, $state['entries'][$entry])) {
                return $fail($not_saved);
            }

            $state['next']++;
            $units++;

            if (count($state['blocked']) >= (($phase === 'take') ? 1 : 25)) {
                break;
            }

            // A killed call loses what it did since the last save, and does
            // that again.
            if (($seconds > 0) && ((microtime(true) - $saved_at) >= 2)) {
                if (!$save()) {
                    return $fail($not_saved);
                }

                $saved_at = microtime(true);
            }
        }

        if ($state['wrong']) {
            return $fail(lang(array(
                'string' => '{var:1} file(s) of the update did not unpack whole in its working folder. Nothing was changed. Free some disk space and try again: {var:2}',
                'vars' => array(count($state['wrong']), implode(', ', array_slice($state['wrong'], 0, 10)) . (count($state['wrong']) > 10 ? ', …' : '')),
            )));
        }

        // A package applied around one file that cannot be replaced is the
        // incident this function exists to prevent.
        if ($state['blocked'] && ($phase !== 'unpack')) {
            return $fail(lang(array(
                'string' => '{var:1} file(s) on this server cannot be replaced or created by the web server - the file or its folder belongs to another system user or is read-only. Nothing was changed. Correct the permissions, or delete the files (FTP or the file manager), and run the update again: {var:2}',
                'vars' => array(count($state['blocked']), implode(', ', array_slice($state['blocked'], 0, 10)) . (count($state['blocked']) > 10 ? ', …' : '')),
            )), array('blocked' => $state['blocked']));
        }

        $following = array('unpack' => 'check', 'check' => 'take', 'take' => 'beside', 'beside' => 'ready');
        $state['phase'] = $following[$phase];
        $state['next'] = 0;

        // Written down before one of them is made, so a run given up can be
        // taken back.
        if ($state['phase'] === 'beside') {
            $state['folders'] = array_values(array_unique(array_merge($state['folders'], pg_extract_archive_new_folders($destination, $state['todo']))));

            if (!$save()) {
                return $fail($not_saved);
            }
        }
    }

    if ($zip !== null) {
        $zip->close();
    }

    // Renames, the proof and what the caller records after them are one
    // piece: they go on when the browser or a proxy hangs up.
    pg_ignore_user_abort(true);

    if (function_exists('set_time_limit')) {
        pg_time_limit(0);
    }

    $changed = array();

    foreach ($state['entries'] as $entry => $file) {
        if ($file['kind'] !== 'same') {
            $changed[$entry] = $file['kind'];
        }
    }

    $order = pg_update_write_order($changed, $state['reverse']);
    $result['unchanged'] = count($state['entries']) - count($order);
    $result['copied'] = pg_extract_archive_place($destination, $order);

    // Prove it: on disk, and the archive's bytes rather than whatever was
    // there before. The size is compared first because it is free; the CRC
    // costs one read of every file and is what actually settles it.
    clearstatcache();

    $missing = array();
    $stale = array();

    foreach ($order as $entry) {
        $target = $destination . $entry;
        $expected = $state['entries'][$entry];

        if (!file_exists($target)) {
            $missing[] = $entry;
        } elseif ((@filesize($target) !== $expected['size']) || (@hash_file('crc32b', $target) !== $expected['crc'])) {
            $stale[] = $entry;
        }

        if ((count($missing) >= 25) || (count($stale) >= 25)) {
            break;
        }
    }

    $result['run'] = (string) $run;
    $result['held'] = array('lock' => $lock, 'parent' => $parent, 'staging' => $staging, 'state' => $state, 'key' => $key);

    if ($missing || $stale) {
        pg_extract_archive_end($result, null);
    }

    if ($missing) {
        $result['message'] = lang(array('string' => '{var:1}+ file(s) from the archive were not written. The installation is now partially updated and should be repaired.', 'vars' => array(count($missing))));
        $result['missing'] = $missing;
        return $result;
    }

    if ($stale) {
        $result['message'] = lang(array(
            'string' => '{var:1} file(s) on disk are not the ones in the package after extraction - the server kept its old copy: {var:2}. Delete them and run the update again.',
            'vars' => array(count($stale), implode(', ', array_slice($stale, 0, 10)) . (count($stale) > 10 ? ', …' : '')),
        ));
        $result['stale'] = $stale;
        return $result;
    }

    // 'files' are the absolute paths that were just written. The caller needs
    // them to invalidate the bytecode cache per file where a full reset is
    // refused (opcache.restrict_api) — the alternative is walking the whole
    // installation to find files that are already known here. A file left as
    // it was keeps its compiled copy, which is still right.
    $result['files'] = array();

    foreach ($order as $entry) {
        $result['files'][] = $destination . $entry;
    }

    $result['ok'] = true;
    $result['done'] = true;

    if (empty($options['keep'])) {
        pg_extract_archive_end($result, null);
    }

    return $result;
}

/**
 * Ends a run whose files are in place: its working folder goes, the lock is
 * let go, and the claim file keeps the answer for a screen that lost it
 * (pg_extract_archive_finished()).
 *
 * @param array       $result  pg_extract_archive()'s; loses its 'held'
 * @param string|null $message the answer to keep, null for none
 * @return void
 */
function pg_extract_archive_end(array &$result, $message = '')
{
    if (empty($result['held'])) {
        return;
    }

    $held = $result['held'];
    unset($result['held']);

    if ($message === null) {
        @unlink($held['parent'] . '/' . PG_UPDATE_CLAIM_FILE);
    } else {
        pg_extract_archive_claim_write($held['parent'], $held['state'], $held['key'], (string) $message);
    }

    pg_backup_delete_tree($held['staging']);

    if ($held['lock']) {
        fclose($held['lock']);
    }
}

/**
 * The answer another run gets while one replaces the files.
 *
 * @param array $result
 * @return array
 */
function pg_extract_archive_busy(array $result)
{
    $result['message'] = lang('Another update is replacing the software files right now, so this one changed nothing. Wait a few minutes, then open the screen again to see whether it is finished.');
    $result['busy'] = true;

    return $result;
}

/**
 * The file entries of an archive, checked before anything is unpacked.
 *
 * @param string $archive_path
 * @return array 'message' ('' when it may be used), 'blocked' (unsafe names),
 *               'needed' (bytes unpacked), 'entries' (name => array(size, crc))
 */
function pg_extract_archive_list($archive_path)
{
    $listed = array('message' => '', 'blocked' => array(), 'needed' => 0, 'entries' => array());
    $zip = new ZipArchive();

    // CHECKCONS makes the consistency of the archive a precondition. Without
    // it a damaged file can open on the strength of its central directory
    // alone and then extract nonsense.
    $opened = $zip->open($archive_path, ZipArchive::CHECKCONS);

    if ($opened !== true) {
        // Fall back to a plain open so an archive that merely fails the strict
        // check still reports a useful error rather than a bare code.
        $opened = $zip->open($archive_path);

        if ($opened !== true) {
            $listed['message'] = lang(array('string' => 'The downloaded archive could not be opened (code {var:1}). It is most likely incomplete — try again.', 'vars' => array((int) $opened)));
            return $listed;
        }
    }

    for ($i = 0; $i < $zip->numFiles; $i++) {
        $stat = $zip->statIndex($i);

        if (!$stat || !isset($stat['name'])) {
            continue;
        }

        $is_directory = (substr($stat['name'], -1) === '/');

        // A name that is not a plain relative path under the destination
        // ('..' or '.' segments, absolute, drive letter, empty segment, NUL)
        // would make the checks and the proof touch a file outside it, while
        // extractTo() rewrites the name on its own terms. The state file's
        // name is taken in the staging folder. The archive is refused whole.
        if ((pg_update_safe_entry($is_directory ? substr($stat['name'], 0, -1) : $stat['name']) === '') || ($stat['name'] === PG_UPDATE_STATE_FILE)) {
            $listed['blocked'][] = $stat['name'];
        } elseif (!$is_directory) {
            // %08x prints the CRC the way hash_file('crc32b') does, on 32-bit
            // builds too, where the value arrives negative.
            $listed['entries'][$stat['name']] = array('size' => (int) $stat['size'], 'crc' => sprintf('%08x', $stat['crc']));
            $listed['needed'] += max(0, (int) $stat['size']);
        }
    }

    $zip->close();

    if ($listed['blocked']) {
        $listed['message'] = lang(array(
            'string' => 'The archive names {var:1} file(s) outside the folder it is unpacked into. Nothing was changed: {var:2}',
            'vars' => array(count($listed['blocked']), implode(', ', array_slice($listed['blocked'], 0, 10)) . (count($listed['blocked']) > 10 ? ', …' : '')),
        ));
    }

    return $listed;
}

/**
 * The state a run starts with. 'queue' are the entries to unpack, 'todo' the
 * ones of them that differ from the disk; both hold only the entries looked
 * at again when a live file changed on the way.
 *
 * @param string $run
 * @param string $sha256      the archive's
 * @param string $destination
 * @param bool   $reverse
 * @param array  $entries     name => array(size, crc)
 * @param array  $about       started, archive, work
 * @return array
 */
function pg_extract_archive_state_start($run, $sha256, $destination, $reverse, array $entries, array $about)
{
    $state = array(
        'format'      => 1,
        'run'         => (string) $run,
        'sha256'      => (string) $sha256,
        'destination' => (string) $destination,
        'reverse'     => (bool) $reverse,
        'phase'       => 'unpack',
        'next'        => 0,
        'rounds'      => 0,
        'queue'       => array_map('strval', array_keys($entries)),
        'again'       => array(),
        'todo'        => array(),
        'take'        => array(),
        'blocked'     => array(),
        'wrong'       => array(),
        'folders'     => array(),
        'entries'     => array(),
    ) + $about;

    foreach ($entries as $entry => $file) {
        $state['entries'][$entry] = array('size' => $file['size'], 'crc' => $file['crc'], 'hash' => '', 'kind' => 'same', 'seen' => '');
    }

    return $state;
}

/**
 * Whether a state read back is this run's, over this archive and folder.
 *
 * @param mixed  $state pg_update_state_read()
 * @param string $run
 * @param string $sha256
 * @param string $destination
 * @param bool   $reverse
 * @return bool
 */
function pg_extract_archive_state_ok($state, $run, $sha256, $destination, $reverse)
{
    return is_array($state) && isset($state['format'], $state['run'], $state['sha256'], $state['destination'], $state['reverse'], $state['phase'], $state['entries'])
        && ($state['format'] === 1) && ($state['run'] === $run) && ($sha256 !== '') && ($state['sha256'] === $sha256)
        && ($state['destination'] === $destination) && ($state['reverse'] === (bool) $reverse) && is_array($state['entries'])
        && in_array($state['phase'], array('unpack', 'check', 'take', 'beside', 'ready', 'place'), true);
}

/**
 * A run id as pg_extract_archive() hands it out, or '' when the value is not
 * one. It names the staging folder, so nothing else may pass.
 *
 * @param mixed $value
 * @return string
 */
function pg_extract_archive_run_id($value)
{
    return (is_string($value) && (preg_match('/^[0-9a-f]{12}$/D', $value) === 1)) ? $value : '';
}

/**
 * The secret a person's session signs its runs with, made on first use. The
 * session that started a run holds it, so no other one can go on with it.
 *
 * @return string
 */
function pg_update_run_key()
{
    if (!isset($_SESSION['software']['update_run_key']) || !is_string($_SESSION['software']['update_run_key']) || ($_SESSION['software']['update_run_key'] === '')) {
        $_SESSION['software']['update_run_key'] = bin2hex(random_bytes(16));
    }

    return $_SESSION['software']['update_run_key'];
}

/**
 * How long one call of the replace step or of a rollback works before it
 * answers, for the reason of pg_update_backup_step_seconds().
 *
 * @return int seconds
 */
function pg_update_replace_step_seconds()
{
    return 20;
}

/**
 * Writes a state file whole, signed with $key: its first line is the HMAC of
 * the rest.
 *
 * @param string $path
 * @param array  $state
 * @param string $key
 * @return bool
 */
function pg_update_state_write($path, array $state, $key)
{
    $json = json_encode($state);

    return ($json !== false) && pg_file_write_whole($path, hash_hmac('sha256', $json, (string) $key) . "\n" . $json);
}

/**
 * Reads a state file back; null when it is missing, damaged or signed with
 * another key.
 *
 * @param string $path
 * @param string $key
 * @return array|null
 */
function pg_update_state_read($path, $key)
{
    $parts = explode("\n", (string) @file_get_contents($path), 2);

    if ((count($parts) !== 2) || !hash_equals(hash_hmac('sha256', $parts[1], (string) $key), $parts[0])) {
        return null;
    }

    $state = json_decode($parts[1], true);

    return is_array($state) ? $state : null;
}

/**
 * Unpacks one entry into the staging folder, proves it and compares it with
 * the live file. What was learned goes into $file: 'hash', 'kind' ('same',
 * 'added' or 'changed') and 'seen', the live file's signature taken before it
 * was read. The staged copy of an unchanged file is removed at once.
 *
 * @param ZipArchive $zip
 * @param string     $staging no trailing slash
 * @param string     $target  the live file
 * @param string     $entry
 * @param array      $file    the entry's row of the state
 * @param int        $now
 * @return string '' when done, 'write' when the disk did not take it, 'proof'
 *                when it is not what the archive recorded
 */
function pg_extract_archive_unpack($zip, $staging, $target, $entry, array &$file, $now)
{
    $source = $staging . '/' . $entry;

    if (!@$zip->extractTo($staging, $entry)) {
        return 'write';
    }

    clearstatcache(true, $source);

    if (!is_file($source) || (@filesize($source) !== $file['size']) || (@hash_file('crc32b', $source) !== $file['crc'])) {
        return 'proof';
    }

    $file['hash'] = (string) @hash_file('sha256', $source);
    $file['seen'] = pg_extract_archive_seen($target, $now);
    $file['kind'] = pg_extract_archive_kind($target, $file);

    if ($file['kind'] === 'same') {
        @unlink($source);
    }

    return '';
}

/**
 * How a live file stands against the package's: 'same', 'added' or 'changed'.
 * It is read only when its size matches: another size is already a
 * difference.
 *
 * @param string $target
 * @param array  $file 'size' and 'hash' of the package's
 * @return string
 */
function pg_extract_archive_kind($target, array $file)
{
    $live = null;

    if (is_file($target)) {
        $size = (int) @filesize($target);
        $live = array('size' => $size, 'hash' => ($size === $file['size']) ? (string) @hash_file('sha256', $target) : '');
    }

    $changed = pg_update_changed_set(array('file' => $file), array('file' => $live));

    return isset($changed['file']) ? $changed['file'] : 'same';
}

/**
 * What tells that a live file was written since it was looked at: its size,
 * times and inode, '-' when it is absent. '' when it was written within the
 * last two seconds: another write in the same second would not show, so such
 * a file is always looked at again.
 *
 * @param string $path
 * @param int    $now
 * @return string
 */
function pg_extract_archive_seen($path, $now)
{
    clearstatcache(true, $path);

    $stat = is_file($path) ? @stat($path) : false;

    if ($stat === false) {
        return '-';
    }

    if (max($stat['mtime'], $stat['ctime']) >= (int) $now - 1) {
        return '';
    }

    return $stat['size'] . ':' . $stat['mtime'] . ':' . $stat['ctime'] . ':' . $stat['ino'];
}

/**
 * Looks at every live file again right before the files are placed. One
 * written since it was compared (a git pull, a file saved by hand) is
 * compared again; one that was the package's and is no longer goes back into
 * the queue, and the phase back to unpacking.
 *
 * @param string   $destination
 * @param array    $state
 * @param callable $late
 * @param int      $units
 * @param int      $now
 * @return bool false when the time of the call was over first
 */
function pg_extract_archive_look_again($destination, array &$state, $late, &$units, $now)
{
    foreach ($state['entries'] as $entry => $file) {
        $target = $destination . $entry;
        $seen = pg_extract_archive_seen($target, $now);

        if (($seen !== '') && ($seen === $file['seen'])) {
            continue;
        }

        if ($late()) {
            return false;
        }

        $kind = pg_extract_archive_kind($target, $file);
        $units++;

        if (($kind !== 'same') && ($file['kind'] === 'same')) {
            // Its staged copy is gone; kept in the state, since the next
            // call may do the rest of the looking.
            $state['again'][] = (string) $entry;
        } elseif ($kind !== 'same') {
            $state['entries'][$entry]['kind'] = $kind;
        }

        // A changed file that is the package's by now keeps its kind: its new
        // copy waits already, and placing it changes nothing.
        $state['entries'][$entry]['seen'] = $seen;
    }

    if ($state['again']) {
        $queue = array_values(array_unique($state['again']));
        $state = array_merge($state, array('phase' => 'unpack', 'next' => 0, 'queue' => $queue, 'again' => array(), 'todo' => array(), 'take' => array()));
    }

    return true;
}

/**
 * Whether the web server can replace a file or create it.
 *
 * A target that refuses - another owner, mode 0444 - would stop the run
 * partway. Replacing needs only write access to the folder, so a file in a
 * folder that takes new files can be taken over instead.
 *
 * @param string $target
 * @param array  $answers folder => bool, asked once per folder and call
 * @return string '' when it can, 'take' when it has to be taken over,
 *                'blocked' when neither
 */
function pg_extract_archive_replaceable($target, array &$answers)
{
    if (is_file($target)) {
        if (is_writable($target)) {
            return '';
        }

        // The mode first, then the folder.
        function_exists('chmod') && @chmod($target, 0644);
        clearstatcache(true, $target);

        if (is_writable($target)) {
            return '';
        }
    } elseif (file_exists($target)) {
        return 'blocked';
    }

    $folder = dirname($target);

    if (!isset($answers[$folder])) {
        // The folder, or its nearest ancestor that exists, must be writable;
        // asked with pg_dir_writable(), not is_writable(): Windows folders
        // (see there).
        $probe = $folder;

        while (!is_dir($probe) && ($probe !== dirname($probe))) {
            $probe = dirname($probe);
        }

        $answers[$folder] = pg_dir_writable($probe);
    }

    if (!$answers[$folder]) {
        return 'blocked';
    }

    return is_file($target) ? 'take' : '';
}

/**
 * The folders that have to be made for the given entries, outermost first.
 *
 * @param string $destination ends with a slash
 * @param array  $entries
 * @return array names below the destination
 */
function pg_extract_archive_new_folders($destination, array $entries)
{
    $folders = array();

    foreach ($entries as $entry) {
        for ($folder = dirname((string) $entry); ($folder !== '.') && !isset($folders[$folder]) && !is_dir($destination . $folder); $folder = dirname($folder)) {
            $folders[$folder] = true;
        }
    }

    $folders = array_map('strval', array_keys($folders));
    sort($folders, SORT_STRING);

    return $folders;
}

/**
 * Where a run stands, for the screen.
 *
 * @param array $state
 * @return array 'progress' (text) and 'part' (0 to 1)
 */
function pg_extract_archive_progress(array $state)
{
    $next = (int) $state['next'];

    if ($state['phase'] === 'unpack') {
        $count = count($state['queue']);

        return array(
            'progress' => lang(array('string' => 'Unpacking the new files and comparing them with the installed ones: {var:1} of {var:2}...', 'vars' => array($next, $count))),
            'part' => 0.6 * $next / max(1, $count),
        );
    }

    if (($state['phase'] === 'check') || ($state['phase'] === 'take')) {
        return array('progress' => lang('Checking that every file can be replaced...'), 'part' => 0.65);
    }

    if ($state['phase'] === 'beside') {
        $count = count($state['todo']);

        return array(
            'progress' => lang(array('string' => 'Bringing the new files next to the old ones: {var:1} of {var:2}...', 'vars' => array($next, $count))),
            'part' => 0.7 + 0.2 * $next / max(1, $count),
        );
    }

    return array('progress' => lang('Everything is ready. The new files are being put in place now, all together. Leave this page open...'), 'part' => 0.95);
}

/**
 * Takes the lock of the run that replaces the software files. It is let go
 * when the returned handle is closed or freed and when the request ends, so
 * a killed run leaves none behind.
 *
 * @param string $staging_parent no trailing slash
 * @return resource|false|null the handle; false while another run holds it;
 *         null where the server cannot lock a file, which stops no update
 */
function pg_extract_archive_lock($staging_parent)
{
    $handle = @fopen($staging_parent . '/update_files.lock', 'c');

    if (!$handle) {
        return null;
    }

    $held = 0;

    if (@flock($handle, LOCK_EX | LOCK_NB, $held)) {
        return $handle;
    }

    fclose($handle);

    return $held ? false : null;
}

/**
 * The claim file: which run is on, whose, and when it last worked. It keeps
 * a second run out between two calls, when no request holds the lock.
 *
 * @param string $parent no trailing slash
 * @return array|null
 */
function pg_extract_archive_claim($parent)
{
    $claim = json_decode((string) @file_get_contents($parent . '/' . PG_UPDATE_CLAIM_FILE), true);

    return (is_array($claim) && isset($claim['run'], $claim['owner'], $claim['beat'], $claim['phase']) && (pg_extract_archive_run_id($claim['run']) !== '')) ? $claim : null;
}

/**
 * Writes the claim of a run; $finished the answer it ended with, null while
 * it is on.
 *
 * @param string      $parent
 * @param array       $state
 * @param string      $key
 * @param string|null $finished
 * @return void
 */
function pg_extract_archive_claim_write($parent, array $state, $key, $finished = null)
{
    @file_put_contents($parent . '/' . PG_UPDATE_CLAIM_FILE, json_encode(array(
        'run'      => $state['run'],
        'owner'    => hash('sha256', (string) $key),
        'started'  => $state['started'],
        'beat'     => time(),
        'phase'    => $state['phase'],
        'archive'  => $state['archive'],
        'work'     => $state['work'],
        'finished' => $finished,
    )), LOCK_EX);
}

/**
 * Whether a claim keeps a new run out: another person's run that is not
 * finished and worked within PG_UPDATE_RUN_IDLE seconds. A person who starts
 * again gives up their own run. Pure.
 *
 * @param array|null $claim
 * @param string     $key
 * @param int        $now
 * @return bool
 */
function pg_extract_archive_claimed($claim, $key, $now)
{
    if (!is_array($claim) || isset($claim['finished']) || hash_equals((string) $claim['owner'], hash('sha256', (string) $key))) {
        return false;
    }

    $age = (int) $now - (int) $claim['beat'];

    return ($age >= -60) && ($age < PG_UPDATE_RUN_IDLE);
}

/**
 * The answer a finished run ended with, for the screen that lost it, or null.
 *
 * @param mixed       $run    the run id, or a rollback's working folder name
 * @param string      $key
 * @param string|null $parent data/temp when null
 * @return string|null
 */
function pg_extract_archive_finished($run, $key, $parent = null)
{
    $claim = pg_extract_archive_claim(($parent === null) ? PG_FUNCTIONS_DIR . '/data/temp' : $parent);

    if (($claim === null) || !isset($claim['finished']) || !is_string($run) || ($run === '')
        || (($run !== $claim['run']) && ($run !== $claim['work'])) || !hash_equals((string) $claim['owner'], hash('sha256', (string) $key))) {
        return null;
    }

    return (string) $claim['finished'];
}

/**
 * Writes the Site Log line of a run that never finished. A request the
 * server or a proxy stopped cannot write one itself.
 *
 * @param array         $claim 'started' and 'phase'
 * @param callable|null $log
 * @return void
 */
function pg_extract_archive_note(array $claim, $log = null)
{
    $started = array(date('Y-m-d ' . pg_time_format_code(), (int) $claim['started']));

    if ($claim['phase'] === 'place') {
        $text = lang(array('string' => 'The replacement of the software files started at {var:1} never finished: it stopped while the files were being put in place, so old and new files may be mixed. Run Software Update or Repair Software to the end.', 'vars' => $started));
    } elseif ($claim['phase'] === '') {
        $text = lang(array('string' => 'The replacement of the software files started at {var:1} never finished. What it left was removed.', 'vars' => $started));
    } else {
        $text = lang(array('string' => 'The replacement of the software files started at {var:1} never finished: it stopped before a file was replaced. What it left is removed when the next update, repair or rollback starts.', 'vars' => $started));
    }

    if ($log !== null) {
        $log($text);
    } elseif (class_exists('db', false) && !empty(db::$con)) {
        log_activity($text);
    }
}

/**
 * Looks for a run that never finished when an update screen opens or an
 * update starts, and writes its Site Log line once. With $remove what it left
 * goes too, unless it stopped while placing: only a whole run mends that.
 *
 * @param string        $key    the person's, pg_update_run_key(); their own
 *                              run counts as given up at once with $remove
 * @param bool          $remove
 * @param string|null   $parent data/temp when null
 * @param callable|null $log
 * @return void
 */
function pg_extract_archive_unfinished($key, $remove = false, $parent = null, $log = null)
{
    $parent = ($parent === null) ? PG_FUNCTIONS_DIR . '/data/temp' : $parent;
    $claim = pg_extract_archive_claim($parent);

    if (($claim === null) || isset($claim['finished']) || pg_extract_archive_claimed($claim, $remove ? $key : '', time())) {
        return;
    }

    $lock = pg_extract_archive_lock($parent);

    if ($lock === false) {
        return;
    }

    if ($remove && ($claim['phase'] !== 'place')) {
        pg_extract_archive_sweep($parent, '', array(), array(), ($lock !== null), $log);
    } elseif (empty($claim['noted'])) {
        pg_extract_archive_note($claim, $log);
        $claim['noted'] = true;
        @file_put_contents($parent . '/' . PG_UPDATE_CLAIM_FILE, json_encode($claim), LOCK_EX);
    }

    if ($lock) {
        fclose($lock);
    }
}

/**
 * Removes what a run that never finished left: its working folder in the
 * staging parent, the new files still waiting next to their targets with the
 * folders made for them, its downloaded package and a rollback's folder, and
 * writes its Site Log line. Called with the lock held and no claim in force,
 * so every staging folder is a dead run's; where the server cannot lock, and
 * for a rollback's folder, whose first part runs without the lock, one
 * younger than PG_UPDATE_REPLACING_MAX stays.
 *
 * @param string        $staging_parent no trailing slash
 * @param string        $destination    ends with a slash; '' for the dead
 *                                      run's own only
 * @param array         $entries        the new package's entry names
 * @param array         $keep           names the new run uses: its package
 *                                      and a rollback's folder
 * @param bool          $locked
 * @param callable|null $log
 * @return void
 */
function pg_extract_archive_sweep($staging_parent, $destination, array $entries, array $keep = array(), $locked = false, $log = null)
{
    $claim = pg_extract_archive_claim($staging_parent);
    $dead = (($claim !== null) && !isset($claim['finished'])) ? $claim : null;
    $noted = ($dead !== null) && !empty($dead['noted']);

    foreach ((array) @scandir($staging_parent) as $name) {
        $path = $staging_parent . '/' . $name;
        $age = time() - (int) @filemtime($path);

        if ((preg_match('/^update_stage_([0-9a-f]{12})$/', (string) $name, $match) === 1) && is_dir($path) && !is_link($path)) {
            if (!$locked && ($age <= PG_UPDATE_REPLACING_MAX)) {
                continue;
            }

            // The state is not trusted here: only names safe under its own
            // folder, and only waiting files and empty folders go.
            $parts = explode("\n", (string) @file_get_contents($path . '/' . PG_UPDATE_STATE_FILE), 2);
            $state = isset($parts[1]) ? json_decode($parts[1], true) : null;

            if (is_array($state) && isset($state['destination'], $state['entries'], $state['folders']) && is_string($state['destination'])
                && (($destination === '') ? (realpath($state['destination']) === realpath(dirname(PG_FUNCTIONS_DIR))) : ($state['destination'] === $destination))) {
                pg_extract_archive_take_back($state['destination'], $state);
            }

            // Without a claim it is a run of a release that wrote none; the
            // folder of a finished run is only one its end did not delete.
            if (($dead === null) && (($claim === null) || ($claim['run'] !== $match[1]))) {
                $dead = array('started' => time() - $age, 'phase' => '', 'archive' => '', 'work' => '');
            }

            pg_backup_delete_tree($path);
        } elseif ((preg_match('/^rollback_\d{14}_[0-9a-f]{8}$/', (string) $name) === 1) && is_dir($path) && !is_link($path)
            && !in_array($name, $keep, true) && ((($dead !== null) && ($name === $dead['work'])) || ($age > PG_UPDATE_REPLACING_MAX))) {
            pg_backup_delete_tree($path);
        } elseif ((preg_match('/^vendor_update_[0-9a-f]{16}\.zip$/', (string) $name) === 1) && !in_array($name, $keep, true)
            && ((($dead !== null) && ($name === $dead['archive'])) || ($age > 86400))) {
            // A package a day old belongs to an update nobody goes on with.
            @unlink($path);
        }
    }

    foreach ($entries as $entry) {
        if (is_file($destination . $entry . PG_UPDATE_BESIDE_SUFFIX)) {
            @unlink($destination . $entry . PG_UPDATE_BESIDE_SUFFIX);
        }
    }

    if (($dead !== null) && !$noted) {
        pg_extract_archive_note($dead, $log);
    }

    @unlink($staging_parent . '/' . PG_UPDATE_CLAIM_FILE);
}

/**
 * Takes back what a run put beside the live files: the waiting new files and
 * the folders made for them. A folder that holds anything stays.
 *
 * @param string $destination ends with a slash
 * @param array  $state
 * @return void
 */
function pg_extract_archive_take_back($destination, array $state)
{
    foreach ((array) $state['entries'] as $entry => $file) {
        $entry = pg_update_safe_entry((string) $entry);

        if (($entry !== '') && is_file($destination . $entry . PG_UPDATE_BESIDE_SUFFIX)) {
            @unlink($destination . $entry . PG_UPDATE_BESIDE_SUFFIX);
        }
    }

    foreach (array_reverse((array) $state['folders']) as $folder) {
        if (pg_update_safe_entry((string) $folder) !== '') {
            @rmdir($destination . $folder);
        }
    }
}

/**
 * Brings a staged file next to the file it replaces, under its target's name
 * with PG_UPDATE_BESIDE_SUFFIX. The staging folder may be on another
 * filesystem than the web root (data/ on its own volume), and PHP's rename()
 * then copies: over the live file that would truncate it and write it piece
 * by piece. Here the copy lands in a file nothing reads yet, and a full disk
 * is found before a live file is touched.
 *
 * @param string $source the staged file
 * @param string $target the live file
 * @param array  $file   'size' and 'crc' of the package's
 * @return bool
 */
function pg_extract_archive_bring($source, $target, array $file)
{
    $beside = $target . PG_UPDATE_BESIDE_SUFFIX;

    if (!is_dir(dirname($target))) {
        @mkdir(dirname($target), 0755, true);
    }

    clearstatcache(true, $source);

    // A call killed after it brought the file and before it said so: the
    // file is taken when it is whole.
    if (!is_file($source)) {
        clearstatcache(true, $beside);

        if (!is_file($beside) || (@hash_file('crc32b', $beside) !== $file['crc'])) {
            return false;
        }
    } elseif (!@rename($source, $beside)) {
        return false;
    }

    clearstatcache(true, $beside);

    if (@filesize($beside) !== $file['size']) {
        return false;
    }

    // The new file takes the mode of the one it replaces, which writing into
    // that one kept: PHP's umask may be stricter than what the web server's
    // user or the FTP group needs.
    $mode = is_file($target) ? @fileperms($target) : false;

    if ($mode !== false) {
        function_exists('chmod') && @chmod($beside, ($mode & 0777) | 0600);
    }

    return true;
}

/**
 * Puts the files pg_extract_archive_bring() brought in place in the given
 * order, each by a rename() inside its own folder: a request reads the whole
 * old file or the whole new one, never one cut mid-write. Where the rename
 * is refused (a file held open on Windows) the file is copied over the
 * target, as extraction did before; a file neither moves is left for the
 * proof after this to name.
 *
 * @param string $destination ends with a slash
 * @param array  $order       entry names, pg_update_write_order()
 * @return int the files copied instead of renamed
 */
function pg_extract_archive_place($destination, array $order)
{
    $copied = 0;

    foreach ($order as $entry) {
        $target = $destination . $entry;
        $beside = $target . PG_UPDATE_BESIDE_SUFFIX;

        if (@rename($beside, $target)) {
            continue;
        }

        if (@copy($beside, $target)) {
            $copied++;
        }

        @unlink($beside);
    }

    return $copied;
}

/**
 * Makes the files pg_extract_archive() may replace but not write the web
 * server's own: each is copied next to itself with its mode and the copy is
 * renamed over it, so a request always finds the file, with the content it
 * had. This proves before anything is placed that the folder lets the file
 * be replaced (a sticky folder or an immutable file does not). A file that
 * cannot be read is renamed aside and back instead, which proves the same.
 * It ends at the first file that refuses; those taken over before it hold
 * what they held.
 *
 * @param string $destination ends with a slash
 * @param array  $entries     entry names under it
 * @return array the entry that refused; empty when none did
 */
function pg_extract_archive_take_over($destination, array $entries)
{
    foreach ($entries as $entry) {
        $target = $destination . $entry;
        $beside = $target . PG_UPDATE_BESIDE_SUFFIX;
        $mode = @fileperms($target);
        $taken = false;

        if (is_file($target) && is_readable($target)) {
            if (@copy($target, $beside) && (@filesize($beside) === @filesize($target))) {
                function_exists('chmod') && @chmod($beside, ($mode & 0777) | 0600);
                $taken = @rename($beside, $target);
            }

            if (!$taken) {
                @unlink($beside);
            }
        } elseif (@rename($target, $beside)) {
            $taken = @rename($beside, $target);
        }

        clearstatcache();

        if (!$taken) {
            return array($entry);
        }
    }

    return array();
}

/**
 * Whether an update package entry is an entry point: a file at the top of
 * the package (index.php, the server files) or directly in its software
 * folder (init.php, functions.php, every URL-called script). A request starts
 * in one of these and reaches the rest through them, so they are written
 * after every file they may require.
 *
 * @param string $entry a package entry name, '/' separated
 * @return bool
 */
function pg_update_entry_is_entry_point($entry)
{
    $parts = explode('/', str_replace('\\', '/', (string) $entry));

    return (count($parts) === 1) || ((count($parts) === 2) && ($parts[0] === 'pinegrap'));
}

/**
 * Which package entries differ from the live tree, in package order: 'added'
 * for a file not on the disk, 'changed' for one whose size or content hash
 * is not the package's. An entry missing from $live counts as added. Repair
 * Software calls this with the files as they are on the disk, never with a
 * stored list, so a file changed by hand is still rewritten.
 *
 * @param array $staged entry => array('size' => int, 'hash' => string)
 * @param array $live   entry => null when absent, or array('size' => int,
 *                      'hash' => string); 'hash' may be '' when the sizes
 *                      already differ and the file was not read
 * @return array entry => 'added'|'changed'
 */
function pg_update_changed_set(array $staged, array $live)
{
    $changed = array();

    foreach ($staged as $entry => $file) {
        $on_disk = array_key_exists($entry, $live) ? $live[$entry] : null;

        if (!is_array($on_disk)) {
            $changed[$entry] = 'added';
        } elseif (((int) $on_disk['size'] !== (int) $file['size'])
            || !hash_equals((string) $file['hash'], (string) $on_disk['hash'])) {
            $changed[$entry] = 'changed';
        }
    }

    return $changed;
}

/**
 * The order the changed files are put in place. Forward (an update, Repair
 * Software): added files first, changed ones next, entry points last, so a
 * file a request requires is there before the file that requires it. Reverse
 * (a rollback): the same states walked back, entry points first, then the
 * other files; pg_update_rollback_delete_order() removes the added ones after
 * that. A file missing on the disk goes before both there too: nothing
 * running requires it yet, and the old entry points may. Package order within
 * each group.
 *
 * The version list, includes/migrations/versions.php, is last both ways.
 * While it is ahead of the database the panel sends every screen to the
 * installer (pg_schema_upgrade_pending()): an update cut before its end
 * keeps the panel, where it is run again, and is not offered the upgrade
 * over a mixed tree; a rollback cut before its end keeps the installer,
 * which offers it again.
 *
 * @param array $changed entry => 'added'|'changed', pg_update_changed_set()
 * @param bool  $reverse
 * @return array entry names
 */
function pg_update_write_order(array $changed, $reverse = false)
{
    $groups = array('added' => array(), 'changed' => array(), 'entry' => array(), 'versions' => array());

    foreach ($changed as $entry => $kind) {
        $entry = (string) $entry;

        if ($entry === 'pinegrap/includes/migrations/versions.php') {
            $groups['versions'][] = $entry;
        } elseif (pg_update_entry_is_entry_point($entry)) {
            $groups['entry'][] = $entry;
        } else {
            $groups[($kind === 'added') ? 'added' : 'changed'][] = $entry;
        }
    }

    return $reverse
        ? array_merge($groups['added'], $groups['entry'], $groups['changed'], $groups['versions'])
        : array_merge($groups['added'], $groups['changed'], $groups['entry'], $groups['versions']);
}

/**
 * The order a rollback deletes the files the update added: the update's own
 * order of writing them, walked back, so an entry point the update added
 * goes first and a file it required last.
 *
 * @param array $added entry names, in package order
 * @return array entry names
 */
function pg_update_rollback_delete_order(array $added)
{
    $kinds = array();

    foreach ($added as $entry) {
        $kinds[(string) $entry] = 'added';
    }

    return array_reverse(pg_update_write_order($kinds));
}

/**
 * Whether the disk takes an update's staging folder: the unpacked package,
 * plus a margin for the files copied where a rename is refused and for what
 * the site writes meanwhile. An unknown free space (disk_free_space()
 * disabled or failing) does not refuse.
 *
 * @param int|float|false|null $free   bytes free, or false/null when unknown
 * @param int|float            $needed bytes of the unpacked package
 * @return bool
 */
function pg_update_disk_enough($free, $needed)
{
    if (($free === false) || ($free === null)) {
        return true;
    }

    return (float) $free >= (float) $needed + max((float) $needed / 10, 5 * 1048576);
}

// ----------------------------------------------------------------------------
// Shared by the update screen and the Repair Software screen
// ----------------------------------------------------------------------------

/**
 * The version the update server offers this installation's channel.
 *
 * The Kodpen API is asked (pg_vendor_release_check()) and the answer also
 * has 'decision', what the release offers in $mode
 * (pg_vendor_release_offer()).
 *
 * 'error' is '' on success, or:
 *   curl_missing      cURL is not installed
 *   curl_error        no answer came ('curl_errno', 'curl_error')
 *   http_error        an error page ('http_status'): another status than
 *                     200 the decision does not read as an answer
 *   invalid_response  the answer could not be used
 *
 * @param string $mode 'update', or 'repair' for Repair Software
 * @return array('ok' => bool, 'version' => string, 'error' => string,
 *               'curl_errno' => int, 'curl_error' => string,
 *               'http_status' => int)
 */
function pg_update_server_version($mode = 'update')
{
    $result = array(
        'ok' => false,
        'version' => '',
        'error' => '',
        'curl_errno' => 0,
        'curl_error' => '',
        'http_status' => 0,
    );

    if (!function_exists('curl_init')) {
        $result['error'] = 'curl_missing';
        return $result;
    }

    $check = pg_vendor_release_check($mode);

    $result['decision'] = $check['decision'];
    $result['curl_errno'] = $check['errno'];
    $result['curl_error'] = $check['error'];

    if ($check['decision']['outcome'] === 'unusable') {
        $result['error'] = pg_update_server_error($check['status'], $check['errno']);
        $result['http_status'] = $check['status'];
        return $result;
    }

    $result['ok'] = true;
    $result['version'] = is_array($check['decision']['release']) ? $check['decision']['release']['version'] : '';

    return $result;
}

/**
 * Why a release check has no usable answer: no answer at all (cURL), an
 * error page (its HTTP status, a server down or failing), or an answer that
 * holds no release. No database or network access.
 *
 * @param int $status the HTTP status, 0 when no answer came
 * @param int $errno  cURL's error number, 0 when none
 * @return string 'curl_error', 'http_error' or 'invalid_response'
 */
function pg_update_server_error($status, $errno)
{
    if ((int) $errno !== 0) {
        return 'curl_error';
    }

    return (((int) $status !== 0) && ((int) $status !== 200)) ? 'http_error' : 'invalid_response';
}

// How long an "up to date" answer of the update server is worth on the
// Software Update tile of System Status: a week, more than twice the three
// days between the periodic checks (init.php), so one missed check does not
// turn the tile, two do.
if (!defined('PG_UPDATE_CHECK_STALE_AGE')) {
    define('PG_UPDATE_CHECK_STALE_AGE', 604800);
}

// The cron_runs row software_update_check() moves when the update server
// answers. config.last_software_update_check_timestamp is stamped before the
// request, so it records an attempt, not an answer.
if (!defined('PG_UPDATE_CHECK_ANSWER_MARK')) {
    define('PG_UPDATE_CHECK_ANSWER_MARK', 'software_update_check_answered');
}

/**
 * What the Software Update tile of System Status may say.
 *
 * "current" (up to date) only when the last check got an answer and that
 * answer is at most PG_UPDATE_CHECK_STALE_AGE old. A failed check stamps the
 * attempt without an answer, so an answer older than the attempt is a failed
 * last check. Before any answer is recorded, the attempt's age decides alone.
 * No database access.
 *
 * @param bool $available the stored "update available" flag
 * @param bool $checks_on SOFTWARE_UPDATE_CHECK is not false
 * @param int  $attempted last_software_update_check_timestamp, 0 never
 * @param int  $answered  the last answer (PG_UPDATE_CHECK_ANSWER_MARK), 0 none
 * @param int  $now
 * @return string 'available', 'off', 'never', 'failed', 'stale' or 'current'
 */
function pg_update_check_state($available, $checks_on, $attempted, $answered, $now)
{
    if ($available) {
        return 'available';
    }

    if (!$checks_on) {
        return 'off';
    }

    $attempted = (int) $attempted;
    $answered = (int) $answered;

    if ($attempted < 1) {
        return 'never';
    }

    // No answer recorded yet: a site that has just been updated to the code
    // that records answers. Judged by the attempt as before, so the first
    // days after the update do not read as a failed check.
    if ($answered < 1) {
        return (((int) $now - $attempted) > PG_UPDATE_CHECK_STALE_AGE) ? 'stale' : 'current';
    }

    if ($answered < $attempted) {
        return 'failed';
    }

    return (((int) $now - $answered) > PG_UPDATE_CHECK_STALE_AGE) ? 'stale' : 'current';
}

/**
 * Record that the update server answered a check (PG_UPDATE_CHECK_ANSWER_MARK).
 * Silent before the cron_runs table exists.
 */
function pg_update_check_answered()
{
    if (!pg_schema_has('cron_runs')) {
        return;
    }

    db("INSERT INTO cron_runs (job_name, last_run_at)
        VALUES ('" . PG_UPDATE_CHECK_ANSWER_MARK . "', UNIX_TIMESTAMP())
        ON DUPLICATE KEY UPDATE last_run_at = VALUES(last_run_at)");
}

/**
 * What an answered check does to the "Software update available" bell rows:
 * while an update is offered the newest row stays as it is, read by whoever
 * read it, and only the extra ones go; one is written only when none is
 * there. An answer offering nothing takes them all.
 *
 * No database or network access.
 *
 * @param bool  $offered      the answer offers an update (or a blocked one)
 * @param array $existing_ids the ids of the software_update rows there now
 * @return array create (bool), delete (int[], newest first)
 */
function pg_update_notice_plan($offered, $existing_ids)
{
    $ids = array();

    foreach ((array) $existing_ids as $id) {
        if ((int) $id > 0) {
            $ids[(int) $id] = (int) $id;
        }
    }

    krsort($ids);
    $ids = array_values($ids);

    if (!$offered) {
        return array('create' => false, 'delete' => $ids);
    }

    return array('create' => empty($ids), 'delete' => array_slice($ids, 1));
}

/**
 * Applies pg_update_notice_plan() to the bell. Rows go through
 * pg_notification_delete(), which takes their read marks with them.
 *
 * @param bool $offered
 */
function pg_update_notice_set($offered)
{
    include_once(PG_FUNCTIONS_DIR . '/includes/notifications.php');

    $plan = pg_update_notice_plan($offered, db_values("SELECT id FROM notifications WHERE action = 'software_update'"));

    foreach ($plan['delete'] as $id) {
        pg_notification_delete($id);
    }

    if ($plan['create']) {
        create_notification(array('action' => 'software_update', 'type' => 'success', 'user' => '[SOFTWARE]', 'title' => 'available'));
    }
}

/**
 * When the update server last answered a check: 0 never, or unknown before
 * the cron_runs table exists.
 *
 * @return int
 */
function pg_update_check_last_answer()
{
    if (!pg_schema_has('cron_runs')) {
        return 0;
    }

    return (int) db_value("SELECT last_run_at FROM cron_runs WHERE job_name = '" . PG_UPDATE_CHECK_ANSWER_MARK . "'");
}

/**
 * The sentence that tells why an update check has no answer, for the Site
 * Log and the screen: one wording for the scheduled and the manual check.
 *
 * No database or network access.
 *
 * @param array $details 'error' ('curl_missing', 'curl_error', 'http_error',
 *                       'invalid_response' or 'checks_off'), 'curl_errno',
 *                       'curl_error', 'http_status'
 * @return string        '' for no error
 */
function pg_update_check_error_text($details)
{
    $error = isset($details['error']) ? (string) $details['error'] : '';

    switch ($error) {
        case 'curl_missing':
            return lang('Software update check could not communicate with the software update server, because cURL is not installed, so it is not known if there is a software update available.');

        case 'curl_error':
            $errno = isset($details['curl_errno']) ? (int) $details['curl_errno'] : 0;

            return lang(array(
                'string' => 'Software update check could not communicate with the software update server, so it is not known if there is a software update available. cURL Error Number: {var:1}. cURL Error Message: {var:2}.',
                'vars' => array($errno, isset($details['curl_error']) ? (string) $details['curl_error'] : ''))) . pg_curl_tls_hint($errno)
                . pg_update_check_host_hint($errno);

        case 'http_error':
            return lang(array(
                'string' => 'The software update server answered with HTTP {var:1}, so it is not known if there is a software update available.',
                'vars' => array(isset($details['http_status']) ? (int) $details['http_status'] : 0)));

        case 'invalid_response':
            return lang('Software update check received an invalid response from the software update server, so it is not known if there is a software update available.');

        case 'checks_off':
            return lang('Software update checks are turned off in data/config.php (SOFTWARE_UPDATE_CHECK), so the update server was not asked.');
    }

    return '';
}

/**
 * What to ask the host for when the update server was not reached at all: its
 * name was not found (cURL 6), the connection was refused (7) or nothing
 * answered in time (28), as behind a host's firewall. Pure but for lang().
 *
 * @param int $errno
 * @return string '' or a sentence with a leading space
 */
function pg_update_check_host_hint($errno)
{
    if (!in_array((int) $errno, array(6, 7, 28), true)) {
        return '';
    }

    return ' ' . lang('If this happens again, the server\'s firewall may be blocking it. Ask your host to allow outgoing HTTPS connections to api.kodpen.com.');
}

/**
 * Why Repair Software is refused while update checks are off in
 * data/config.php (SOFTWARE_UPDATE_CHECK false): the repair talks to the same
 * server the operator chose not to ask. A release that is missing or older
 * than this installation is refused by pg_vendor_release_offer().
 *
 * @return string
 */
function pg_update_repair_checks_off_message()
{
    return lang('Software update checks are turned off in data/config.php (SOFTWARE_UPDATE_CHECK), and the repair uses the same server. Turn them on to repair.');
}

// ----------------------------------------------------------------------------
// The Kodpen API's release check (GET /releases/latest)
// ----------------------------------------------------------------------------
// The cases come from tests/fixtures/vendor_api/update_steps.json.

/**
 * The path of GET /releases/latest for a channel, with from when the
 * installed version may be sent (pg_vendor_api_version()).
 *
 * @param string $channel 'stable' or 'beta'
 * @param string $from    the installed version, '' to leave it out
 * @return string
 */
function pg_vendor_release_path($channel, $from)
{
    $query = array('channel' => (string) $channel);

    if ((string) $from !== '') {
        $query['from'] = (string) $from;
    }

    return '/releases/latest?' . http_build_query($query, '', '&');
}

/**
 * A GET /releases/latest answer in the flat shape the update reads: its
 * status, the code of its problem object, and its release with the update
 * package (release.artifacts.update) as update.
 *
 * A 200 holds a release only as JSON with a release object whose version is
 * a release number and whose channel is stable or beta. A blocked release
 * needs a stepping stone (a release number) and nothing more, since nothing
 * of it is pinned; any other release needs all the check step pins: a build
 * of letters, digits, '.', '_' and '-' ('' when absent), the manifest and
 * signature addresses, the manifest's sha256, the signing key's id and the
 * package's address, size and sha256. Their addresses are checked by the
 * step that fetches them. Anything less is no release, and the answer is
 * unusable.
 *
 * @param array $answer pg_curl_run()'s answer: status, content_type, body
 * @return array status, code ('' without a problem object) and release, null
 *               unless a 200 carried one: version, channel, build,
 *               min_from_version (a release number or null), manifest_url,
 *               signature_url, manifest_sha256, sig_key_id, update (url,
 *               size, sha256) and blocked (reason, stepping_stone, or null)
 */
function pg_vendor_release_read($answer)
{
    $status = isset($answer['status']) ? (int) $answer['status'] : 0;
    $problem = pg_vendor_api_problem($answer);
    $found = array('status' => $status, 'code' => ($problem === null) ? '' : $problem['code'], 'release' => null);

    if (($status !== 200) || (pg_vendor_api_media_type(isset($answer['content_type']) ? $answer['content_type'] : '') !== 'application/json')) {
        return $found;
    }

    $data = json_decode(isset($answer['body']) ? (string) $answer['body'] : '', true);
    $release = (is_array($data) && isset($data['release']) && is_array($data['release'])) ? $data['release'] : array();
    $version = pg_vendor_api_version_value(isset($release['version']) ? $release['version'] : null);
    $channel = isset($release['channel']) ? $release['channel'] : null;

    if (($version === '') || !in_array($channel, array('stable', 'beta'), true)) {
        return $found;
    }

    $blocked = null;

    if (isset($release['blocked'])) {
        $stone = (is_array($release['blocked']) && isset($release['blocked']['stepping_stone'])) ? pg_vendor_api_version_value($release['blocked']['stepping_stone']) : '';

        if ($stone === '') {
            return $found;
        }

        $blocked = array(
            'reason'         => (isset($release['blocked']['reason']) && is_string($release['blocked']['reason'])) ? $release['blocked']['reason'] : '',
            'stepping_stone' => $stone,
        );
    }

    $text = function ($value, $pattern) {
        return (is_string($value) && (preg_match($pattern, $value) === 1)) ? $value : null;
    };

    $update = (isset($release['artifacts']['update']) && is_array($release['artifacts']['update'])) ? $release['artifacts']['update'] : array();
    $build = isset($release['build']) ? $text($release['build'], '/\A[0-9A-Za-z._-]{0,64}\z/') : '';
    $manifest_sha256 = isset($release['manifest_sha256']) ? $text($release['manifest_sha256'], '/\A[0-9a-fA-F]{64}\z/') : null;
    $update_sha256 = isset($update['sha256']) ? $text($update['sha256'], '/\A[0-9a-fA-F]{64}\z/') : null;

    // null marks a value that is missing or not of its form.
    $fields = array(
        'build'           => $build,
        'manifest_url'    => isset($release['manifest_url']) ? $text($release['manifest_url'], '/\A\S+\z/') : null,
        'signature_url'   => isset($release['signature_url']) ? $text($release['signature_url'], '/\A\S+\z/') : null,
        'manifest_sha256' => ($manifest_sha256 === null) ? null : strtolower($manifest_sha256),
        'sig_key_id'      => isset($release['sig_key_id']) ? $text($release['sig_key_id'], '/\A[a-z0-9][a-z0-9._-]{0,15}\z/') : null,
        'url'             => isset($update['url']) ? $text($update['url'], '/\A\S+\z/') : null,
        'size'            => (isset($update['size']) && is_int($update['size']) && ($update['size'] > 0)) ? $update['size'] : null,
        'sha256'          => ($update_sha256 === null) ? null : strtolower($update_sha256),
    );

    if (($blocked === null) && in_array(null, $fields, true)) {
        return $found;
    }

    $defaults = array('build' => '', 'manifest_url' => '', 'signature_url' => '', 'manifest_sha256' => '', 'sig_key_id' => '', 'url' => '', 'size' => 0, 'sha256' => '');

    foreach ($fields as $name => $value) {
        if ($value === null) {
            $fields[$name] = $defaults[$name];
        }
    }

    $min_from = pg_vendor_api_version_value(isset($release['min_from_version']) ? $release['min_from_version'] : null);

    $found['release'] = array(
        'version'          => $version,
        'channel'          => $channel,
        'build'            => $fields['build'],
        'min_from_version' => ($min_from === '') ? null : $min_from,
        'manifest_url'     => $fields['manifest_url'],
        'signature_url'    => $fields['signature_url'],
        'manifest_sha256'  => $fields['manifest_sha256'],
        'sig_key_id'       => $fields['sig_key_id'],
        'update'           => array('url' => $fields['url'], 'size' => $fields['size'], 'sha256' => $fields['sha256']),
        'blocked'          => $blocked,
    );

    return $found;
}

/**
 * What a release answer offers this installation, the check step of an
 * update or a repair:
 *
 *   update     a newer version; or, when the installation records a beta
 *              build of its version, another build of that version: another
 *              beta build on the beta channel, or the stable release of the
 *              version on either channel (Repair Software takes a newer
 *              version as an update too)
 *   repair     Repair Software and the same version
 *   no_update  a release that is not newer (up_to_date), 404
 *              release_not_found, or 403 access_blocked: an access block, not
 *              a refusal of the installed software
 *   blocked    the release needs a stepping stone first, whatever reason the
 *              server names (blocked_min_from_version)
 *   refuse     a release of a channel the site does not follow
 *              (channel_mismatch, pg_update_channel_accepts()); an older
 *              version for Repair Software (older)
 *   unusable   anything else
 *
 * Without a recorded build the same version is never an update: the site may
 * already run the stable release (installing it deletes the build file), or
 * a beta whose place beside it the site cannot tell.
 *
 * @param array  $found     pg_vendor_release_read()
 * @param string $installed VERSION
 * @param string $build     the installed beta build, '' when none is recorded
 * @param string $channel   pg_update_channel()
 * @param string $mode      'update', or 'repair' for Repair Software
 * @return array mode, outcome, reason, release (the flat release of a 200,
 *               else null) and pin: what the later steps of an update or a
 *               repair read, with the site's channel at the check
 *               (site_channel), null for any other outcome
 */
function pg_vendor_release_offer($found, $installed, $build, $channel, $mode)
{
    $status = isset($found['status']) ? (int) $found['status'] : 0;
    $code = isset($found['code']) ? (string) $found['code'] : '';
    $release = (($status === 200) && isset($found['release']) && is_array($found['release'])) ? $found['release'] : null;
    $mode = ($mode === 'repair') ? 'repair' : 'update';

    $decision = function ($outcome, $reason) use ($mode, $release) {
        return array('mode' => $mode, 'outcome' => $outcome, 'reason' => $reason, 'release' => $release, 'pin' => null);
    };

    if (($status === 403) && ($code === 'access_blocked')) {
        return $decision('no_update', 'access_blocked');
    }

    if (($status === 404) && ($code === 'release_not_found')) {
        return $decision('no_update', 'release_not_found');
    }

    if ($release === null) {
        return $decision('unusable', '');
    }

    if (isset($release['blocked']) && is_array($release['blocked'])) {
        return $decision('blocked', 'blocked_min_from_version');
    }

    if (!pg_update_channel_accepts((string) $channel, $release['channel'])) {
        return $decision('refuse', 'channel_mismatch');
    }

    $compare = version_compare($release['version'], (string) $installed);

    if ($mode === 'repair') {
        if ($compare < 0) {
            return $decision('refuse', 'older');
        }

        $outcome = ($compare > 0) ? 'update' : 'repair';
    } else {
        // The build file only ever names a beta build, so a stable release
        // (no build) differs from it too: a stable site switched back from
        // the beta takes the stable release of the version it ran.
        $other_build = ($compare === 0) && ((string) $build !== '') && ($release['build'] !== (string) $build);

        if (($compare <= 0) && !$other_build) {
            return $decision('no_update', 'up_to_date');
        }

        $outcome = 'update';
    }

    $result = $decision($outcome, '');
    $result['pin'] = array(
        'mode'            => $mode,
        'version'         => $release['version'],
        'channel'         => $release['channel'],
        'build'           => $release['build'],
        'package_url'     => $release['update']['url'],
        'size'            => $release['update']['size'],
        'sha256'          => $release['update']['sha256'],
        'manifest_sha256' => $release['manifest_sha256'],
        'sig_key_id'      => $release['sig_key_id'],
        'manifest_url'    => $release['manifest_url'],
        'signature_url'   => $release['signature_url'],
        'site_channel'    => (string) $channel,
    );

    return $result;
}

/**
 * What the update and repair screens say about a decision of
 * pg_vendor_release_offer(): why nothing is installed, or what the steps
 * after the check are about to install. Not for an unusable answer: the
 * screens keep their own texts for an update server that cannot be reached.
 *
 * @param array  $decision  pg_vendor_release_offer()
 * @param string $installed VERSION
 * @return string
 */
function pg_vendor_release_message($decision, $installed)
{
    $release = is_array($decision['release']) ? $decision['release'] : array('version' => '', 'build' => '');

    // A beta build is named with its version.
    $label = pg_update_version_label($release['version'], $release['build']);

    switch ($decision['outcome']) {
        case 'update':
            return ($decision['mode'] === 'repair')
                ? lang(array('string' => 'The server has {var:1}; the files will be replaced with it and the site updated. Downloading...', 'vars' => array($label)))
                : lang('Downloading...');

        case 'repair':
            return lang(array('string' => 'Downloading {var:1}...', 'vars' => array($label)));

        case 'blocked':
            return lang(array(
                'string' => '{var:1} can only be installed over {var:2} or a later version. Update this site to {var:2} first.',
                'vars'   => array($release['version'], $release['blocked']['stepping_stone']),
            ));

        case 'refuse':
            if ($decision['reason'] === 'older') {
                return lang(array(
                    'string' => 'The update server offers {var:1}, which is older than this installation ({var:2}). The software cannot be repaired until the server carries this version or a newer one.',
                    'vars'   => array($label, (string) $installed),
                ));
            }

            return lang('The update server answered for another update channel, so nothing was installed.');

        case 'no_update':
            if ($decision['reason'] === 'access_blocked') {
                return lang('Service access is closed for this site.');
            }

            return ($decision['mode'] === 'repair')
                ? lang('The update server did not offer a version for this channel, so the software cannot be repaired now.')
                : lang('There is no update available.');
    }

    return lang('No response from the update server.');
}

/**
 * Which of the decisions on the channels a site follows the check keeps, as
 * its key in $decisions (pg_update_channels_followed() order, most stable
 * first, the site's own channel last):
 *
 *   - an unusable answer, the first: a decision taken without one channel's
 *     answer could keep an older build of the running version for a repair,
 *     or clear an update another check offered, so the check fails as the
 *     single request did;
 *   - of the decisions that pin a release, the highest version; at the same
 *     version the more stable channel, since a beta of a version is never
 *     built once its release branch is cut, so the stable release holds
 *     every beta of its version;
 *   - with none, a blocked one (the site needs a stepping stone), else the
 *     decision of the site's own channel.
 *
 * @param array $decisions pg_vendor_release_offer() decisions
 * @return int|string|null the key of the decision kept, null when $decisions
 *                         is empty
 */
function pg_vendor_release_pick($decisions)
{
    $best = null;
    $blocked = null;
    $last = null;

    foreach ($decisions as $key => $decision) {
        $last = $key;

        if ($decision['outcome'] === 'unusable') {
            return $key;
        }

        if ($decision['pin'] === null) {
            if (($blocked === null) && ($decision['outcome'] === 'blocked')) {
                $blocked = $key;
            }

            continue;
        }

        if (($best === null) || (version_compare($decision['pin']['version'], $decisions[$best]['pin']['version']) > 0)) {
            $best = $key;
        }
    }

    if ($best !== null) {
        return $best;
    }

    return ($blocked !== null) ? $blocked : $last;
}

/**
 * Asks the Kodpen API for the release of each channel the site follows
 * (pg_update_channels_followed(): stable, then the site's own channel last),
 * decides what each offers (pg_vendor_release_offer()) and keeps one
 * (pg_vendor_release_pick()). An unusable answer ends the check: the
 * channels after it are not asked, since that answer is kept anyway.
 *
 * @param string $mode 'update' or 'repair'
 * @return array decision, status (the kept answer's HTTP status, 0 when
 *               none came), and errno and error: cURL's for the kept answer,
 *               when no answer came
 */
function pg_vendor_release_check($mode)
{
    $channel = pg_update_channel();
    $installed = defined('VERSION') ? (string) VERSION : '';
    $build = pg_update_build_read()['build'];
    $checks = array();

    foreach (pg_update_channels_followed($channel) as $asked) {
        $answer = pg_vendor_api_request('GET', pg_vendor_api_url(pg_vendor_release_path($asked, pg_vendor_api_version())));

        $checks[] = array(
            'decision' => pg_vendor_release_offer(pg_vendor_release_read($answer), $installed, $build, $channel, $mode),
            'status'   => (int) $answer['status'],
            'errno'    => (int) $answer['errno'],
            'error'    => (string) $answer['error'],
        );

        if ($checks[count($checks) - 1]['decision']['outcome'] === 'unusable') {
            break;
        }
    }

    $decisions = array();

    foreach ($checks as $check) {
        $decisions[] = $check['decision'];
    }

    return $checks[pg_vendor_release_pick($decisions)];
}

// ----------------------------------------------------------------------------
// The checks a signed update passes before pg_extract_archive()
// ----------------------------------------------------------------------------
// The download, backup and replace steps read only the release the check step
// pinned in $_SESSION['software']['update']; the cases come from
// tests/fixtures/vendor_api/update_steps.json.

/**
 * The public keys a release manifest is signed with: key id => the pair,
 * ecdsa (ECDSA P-384, PEM) and slh_dsa (SLH-DSA-SHA2-192s, the PEM OpenSSL
 * writes). They ship in the code and change only with a release; never read
 * from config. kp-2027a signs releases; kp-2027b is the spare kept offline,
 * so a release signed with it can retire kp-2027a.
 *
 * @return array
 */
function pg_vendor_release_keys()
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
 * Whether an address the release named may be fetched: https on the API
 * base's host (any case) and effective port (443 when none is written),
 * without user info, and with no backslash, blank or control byte that two
 * URL parsers could read two ways.
 *
 * @param mixed  $url
 * @param string $base pg_vendor_api_base()
 * @return bool
 */
function pg_vendor_update_url_ok($url, $base)
{
    if (!is_string($url) || ($url === '') || (preg_match('/[\x00-\x20\x7f\\\\]/', $url) === 1)) {
        return false;
    }

    $parts = @parse_url($url);
    $home = @parse_url((string) $base);

    if (!is_array($parts) || !is_array($home) || !isset($parts['scheme'], $parts['host'], $home['scheme'], $home['host'])) {
        return false;
    }

    if ((strtolower($parts['scheme']) !== 'https') || (strtolower($home['scheme']) !== 'https') || isset($parts['user']) || isset($parts['pass'])) {
        return false;
    }

    $port = isset($parts['port']) ? (int) $parts['port'] : 443;
    $home_port = isset($home['port']) ? (int) $home['port'] : 443;

    return (strtolower($parts['host']) === strtolower($home['host'])) && ($port === $home_port);
}

/**
 * A release manifest (schema 1) in the vectors' flat shape: version, channel,
 * build ('' when absent), its one artifact of kind update as update (size,
 * sha256 lower-cased) and its language packs as languages
 * (pg_vendor_manifest_languages()).
 *
 * @param string $bytes the manifest as fetched
 * @return array|null null when it is not such a manifest, holds no update
 *                    artifact or more than one, or a language entry of
 *                    another shape
 */
function pg_vendor_manifest_read($bytes)
{
    $data = json_decode((string) $bytes, true);

    if (!is_array($data) || !isset($data['schema']) || ($data['schema'] !== 1) || !isset($data['artifacts']) || !is_array($data['artifacts'])) {
        return null;
    }

    $version = pg_vendor_api_version_value(isset($data['version']) ? $data['version'] : null);
    $channel = isset($data['channel']) ? $data['channel'] : null;
    $build = isset($data['build']) ? $data['build'] : '';
    $git_ref = isset($data['git_ref']) ? $data['git_ref'] : '';

    if (($version === '') || !in_array($channel, array('stable', 'beta'), true) || !is_string($build) || (preg_match('/\A[0-9A-Za-z._-]{0,64}\z/', $build) !== 1)
        || (($git_ref !== '') && !pg_update_build_value_ok($git_ref, 'git_ref'))) {
        return null;
    }

    $updates = array();

    foreach ($data['artifacts'] as $artifact) {
        if (is_array($artifact) && isset($artifact['kind']) && ($artifact['kind'] === 'update')) {
            $updates[] = $artifact;
        }
    }

    if (count($updates) !== 1) {
        return null;
    }

    $update = $updates[0];

    $languages = pg_vendor_manifest_languages($data['artifacts']);

    if (!pg_vendor_manifest_entry_ok($update) || ($languages === null)) {
        return null;
    }

    return array(
        'version'   => $version,
        'channel'   => $channel,
        'build'     => $build,
        'git_ref'   => $git_ref,
        'update'    => array('size' => $update['size'], 'sha256' => strtolower($update['sha256'])),
        'languages' => $languages,
    );
}

/**
 * Whether a manifest entry names its file's size and SHA-256.
 *
 * @param array $entry
 * @return bool
 */
function pg_vendor_manifest_entry_ok($entry)
{
    return isset($entry['size'], $entry['sha256']) && is_int($entry['size']) && ($entry['size'] > 0)
        && is_string($entry['sha256']) && (preg_match('/\A[0-9a-fA-F]{64}\z/', $entry['sha256']) === 1);
}

/**
 * The language packs among a manifest's artifacts: the entries of kind
 * language whose code is a language of pg_software_language_catalog() other
 * than English and Turkish, which the software package itself carries. A
 * well-formed code this software does not know is left out, so a release
 * with one more language still installs here.
 *
 * @param array $artifacts
 * @return array|null code => file, size, sha256 (lower-cased); null when an
 *                    entry has another shape or a code is named twice
 */
function pg_vendor_manifest_languages($artifacts)
{
    $packs = array();

    foreach ($artifacts as $entry) {
        if (!is_array($entry) || !isset($entry['kind']) || ($entry['kind'] !== 'language')) {
            continue;
        }

        $code = isset($entry['code']) ? $entry['code'] : null;

        if (!is_string($code) || (preg_match('/\A[a-z]{2,3}(?:-[a-z0-9]{2,8})?\z/', $code) !== 1) || isset($packs[$code])
            || !isset($entry['file']) || ($entry['file'] !== 'pinegrap_language_' . $code . '.zip')
            || !pg_vendor_manifest_entry_ok($entry)) {
            return null;
        }

        $packs[$code] = array('file' => $entry['file'], 'size' => $entry['size'], 'sha256' => strtolower($entry['sha256']));
    }

    return ($packs === array()) ? $packs : array_diff_key(array_intersect_key($packs, pg_software_language_catalog()), array('en' => true, 'tr' => true));
}

/**
 * openssl_verify() of the manifest bytes against one ECDSA signature: its
 * blanks and line breaks stripped, then strict base64. The digest follows
 * the key: SHA-256 for a P-256 key, SHA-384 for a P-384 key.
 *
 * @param string     $manifest  the manifest bytes as fetched
 * @param string     $signature the signature, base64
 * @param string     $key       the public key, PEM
 * @param array|null $curves    the curves this OpenSSL knows; null asks it
 * @return int|false|string|null openssl_verify()'s answer; false for a key
 *                        neither P-256 nor P-384; 'unverifiable' when this
 *                        OpenSSL lacks the key's curve; null when it is not
 *                        called (no OpenSSL, no signature, not base64)
 */
function pg_vendor_update_verify($manifest, $signature, $key, $curves = null)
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
 * ECDSA P-384 signature, line 2 the base64 of the raw SLH-DSA signature.
 * Blanks inside a line and empty lines are ignored.
 *
 * @param string $file the signature file as fetched
 * @return array|null the two lines, blanks stripped; null for any other
 *                    count of lines
 */
function pg_vendor_update_signature_lines($file)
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
 * Both signatures of a signature file against a key pair of
 * pg_vendor_release_keys(), over the same manifest bytes. Where OpenSSL can
 * be called line 1 is checked with pg_vendor_update_verify(); line 2 always
 * with pg_slh_dsa_verify() (pure form, empty context). Which results are
 * required is pg_vendor_update_steps()'s rule.
 *
 * @param string     $manifest the manifest bytes as fetched
 * @param string     $file     the signature file as fetched
 * @param array      $pair     ecdsa and slh_dsa public keys, PEM
 * @param bool|null  $openssl  whether this server has openssl_verify();
 *                             null asks it
 * @param array|null $curves   the curves this OpenSSL knows; null asks it
 * @return array openssl_verify_result (pg_vendor_update_verify()'s answer;
 *               null without OpenSSL or without two lines) and
 *               slh_dsa_verify_result (true only when line 2 verifies)
 */
function pg_vendor_update_verify_pair($manifest, $file, $pair, $openssl = null, $curves = null)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/slh_dsa.php');

    $result = array('openssl_verify_result' => null, 'slh_dsa_verify_result' => false);
    $lines = pg_vendor_update_signature_lines($file);

    if (($lines === null) || !is_array($pair) || !isset($pair['ecdsa'], $pair['slh_dsa'])) {
        return $result;
    }

    if ($openssl === null) {
        $openssl = function_exists('openssl_verify');
    }

    if ($openssl) {
        $result['openssl_verify_result'] = pg_vendor_update_verify($manifest, $lines[0], $pair['ecdsa'], $curves);
    }

    $raw = base64_decode($lines[1], true);
    $result['slh_dsa_verify_result'] = is_string($raw) && pg_slh_dsa_verify((string) $manifest, $raw, (string) $pair['slh_dsa']);

    return $result;
}

/**
 * The System Status warning of a server that verifies updates with the
 * second signature alone (pg_vendor_update_steps()).
 *
 * @param bool|null $openssl whether this server has openssl_verify(); null
 *                           asks it
 * @return string the English text for lang(); '' when both are verified
 */
function pg_update_one_signature_warning($openssl = null)
{
    if ($openssl === null) {
        $openssl = function_exists('openssl_verify');
    }

    return $openssl ? '' : "Updates are verified with one signature: this server's PHP has no OpenSSL.";
}

/**
 * Where the package of a pin is written: data/temp/<package_file>, only for
 * a name the check step gives (vendor_update_<16 hex>.zip).
 *
 * @param mixed $file
 * @return string '' for any other name
 */
function pg_vendor_update_package_path($file)
{
    if (!is_string($file) || (preg_match('/\Avendor_update_[0-9a-f]{16}\.zip\z/', $file) !== 1)) {
        return '';
    }

    return PG_FUNCTIONS_DIR . '/data/temp/' . $file;
}

/**
 * What the package and zip_version steps read of a package on disk: size,
 * sha256, the first four bytes in hex and the last version of the
 * versions.php it carries (null when it has none or is no ZIP).
 *
 * @param string $path
 * @return array|null null when the file cannot be read
 */
function pg_vendor_update_package_facts($path)
{
    clearstatcache(true, $path);

    if (!is_file($path) || !is_readable($path)) {
        return null;
    }

    $handle = @fopen($path, 'rb');
    $first = ($handle === false) ? '' : (string) fread($handle, 4);

    if ($handle !== false) {
        fclose($handle);
    }

    $last = null;

    if (pg_looks_like_zip($first) && class_exists('ZipArchive')) {
        $zip = new ZipArchive();

        if ($zip->open($path) === true) {
            $error = '';
            $source = pg_zip_entry_contents($zip, 'pinegrap/includes/migrations/versions.php', 1048576, $error);
            $zip->close();

            $versions = ($source === null) ? array() : pg_upgrade_versions_from_source($source);
            $last = $versions ? (string) end($versions) : null;
        }
    }

    return array(
        'size'              => (int) filesize($path),
        'sha256'            => (string) hash_file('sha256', $path),
        'first_bytes_hex'   => bin2hex($first),
        'zip_versions_last' => $last,
    );
}

/**
 * The checks of update_steps.json after the check step, in order: signature,
 * manifest, download, package, zip_magic, zip_version. A check runs on what
 * $observed holds; one whose observation is missing stops the run as
 * pending, so the caller fetches the next thing only once every check before
 * it has passed. "Newer" is judged only at zip_version, against the
 * installed version and build.
 *
 * @param array  $pin      the check step's pin
 * @param array  $site     installed_version, installed_build, update_channel
 *                         (pg_update_channel() now), api_base and
 *                         openssl_verify_exists
 * @param array  $keys     key id => key pair (pg_vendor_release_keys())
 * @param array  $observed manifest_fetch and signature_fetch (http_status,
 *                         bytes: what each address answered; absent when
 *                         not told), openssl_verify_result and
 *                         slh_dsa_verify_result
 *                         (pg_vendor_update_verify_pair()), manifest_sha256,
 *                         manifest
 *                         (pg_vendor_manifest_read(), null when it read
 *                         none), download (url_host, http_status,
 *                         redirected), size, sha256, first_bytes_hex,
 *                         zip_versions_last
 * @param string $from     the first step to run; the replace step checks
 *                         the package again from 'package'
 * @return array outcome (extract, refuse or pending), stopped_at (the step,
 *               null for extract) and reason (null unless refused)
 */
function pg_vendor_update_steps($pin, $site, $keys, $observed, $from = 'signature')
{
    $order = array('signature', 'manifest', 'download', 'package', 'zip_magic', 'zip_version');
    $start = array_search($from, $order, true);
    $base = isset($site['api_base']) ? (string) $site['api_base'] : '';

    $stop = function ($outcome, $step, $reason) {
        return array('outcome' => $outcome, 'stopped_at' => $step, 'reason' => $reason);
    };

    foreach (array_slice($order, ($start === false) ? 0 : $start) as $step) {
        switch ($step) {
            case 'signature':
                if (!pg_vendor_update_url_ok($pin['manifest_url'], $base) || !pg_vendor_update_url_ok($pin['signature_url'], $base)) {
                    return $stop('refuse', $step, 'download_refused');
                }

                if (!is_string($pin['sig_key_id']) || !isset($keys[$pin['sig_key_id']])) {
                    return $stop('refuse', $step, 'unknown_key_id');
                }

                // A file the server did not give is a download failure,
                // told apart from a signature that does not verify.
                foreach (array('manifest', 'signature') as $file) {
                    $fetch = isset($observed[$file . '_fetch']) ? $observed[$file . '_fetch'] : null;

                    if (is_array($fetch) && (((int) $fetch['http_status'] !== 200) || ((int) $fetch['bytes'] === 0))) {
                        return $stop('refuse', $step, $file . '_unavailable');
                    }
                }

                // Both signatures are required where PHP has
                // openssl_verify(); without it the SLH-DSA signature alone,
                // which is verified in plain PHP. A server that has OpenSSL
                // never skips the first line.
                $openssl = !empty($site['openssl_verify_exists']);

                if (($openssl && !array_key_exists('openssl_verify_result', $observed)) || !array_key_exists('slh_dsa_verify_result', $observed)) {
                    return $stop('pending', $step, null);
                }

                if ($openssl && ($observed['openssl_verify_result'] === 'unverifiable')) {
                    return $stop('refuse', $step, 'signature_unverifiable');
                }

                if (($openssl && ($observed['openssl_verify_result'] !== 1)) || ($observed['slh_dsa_verify_result'] !== true)) {
                    return $stop('refuse', $step, 'signature_invalid');
                }
                break;

            case 'manifest':
                if (!array_key_exists('manifest_sha256', $observed) || !array_key_exists('manifest', $observed)) {
                    return $stop('pending', $step, null);
                }

                $manifest = $observed['manifest'];
                // The site still follows the channel it was on at the check,
                // and that channel takes the pinned release's (a beta site
                // also installs stable releases). A pin without the site's
                // channel was made on the release's own channel.
                $checked_on = isset($pin['site_channel']) ? (string) $pin['site_channel'] : (string) $pin['channel'];
                $same = is_string($observed['manifest_sha256']) && hash_equals((string) $pin['manifest_sha256'], strtolower($observed['manifest_sha256']))
                    && is_array($manifest)
                    && ($manifest['version'] === $pin['version'])
                    && ($manifest['channel'] === $pin['channel'])
                    && ((isset($manifest['build']) ? (string) $manifest['build'] : '') === (string) $pin['build'])
                    && ($checked_on === $site['update_channel'])
                    && pg_update_channel_accepts($site['update_channel'], $pin['channel'])
                    && ((int) $manifest['update']['size'] === (int) $pin['size'])
                    && hash_equals((string) $pin['sha256'], strtolower((string) $manifest['update']['sha256']));

                if (!$same) {
                    return $stop('refuse', $step, 'manifest_mismatch');
                }
                break;

            case 'download':
                if (!pg_vendor_update_url_ok($pin['package_url'], $base)) {
                    return $stop('refuse', $step, 'download_refused');
                }

                if (!array_key_exists('download', $observed)) {
                    return $stop('pending', $step, null);
                }

                $download = $observed['download'];
                $home = @parse_url($base);

                if (!is_array($download) || (strtolower((string) $download['url_host']) !== (is_array($home) && isset($home['host']) ? strtolower($home['host']) : ''))
                    || ($download['http_status'] !== 200) || ($download['redirected'] !== false)) {
                    return $stop('refuse', $step, 'download_refused');
                }
                break;

            case 'package':
                if (!array_key_exists('size', $observed) || !array_key_exists('sha256', $observed)) {
                    return $stop('pending', $step, null);
                }

                if (((int) $observed['size'] !== (int) $pin['size']) || !is_string($observed['sha256'])
                    || !hash_equals((string) $pin['sha256'], strtolower($observed['sha256']))) {
                    return $stop('refuse', $step, 'package_mismatch');
                }
                break;

            case 'zip_magic':
                if (!array_key_exists('first_bytes_hex', $observed)) {
                    return $stop('pending', $step, null);
                }

                $hex = (string) $observed['first_bytes_hex'];

                if ((preg_match('/\A(?:[0-9a-fA-F]{2})+\z/', $hex) !== 1) || !pg_looks_like_zip(hex2bin($hex))) {
                    return $stop('refuse', $step, 'not_a_zip');
                }
                break;

            case 'zip_version':
                if (!array_key_exists('zip_versions_last', $observed)) {
                    return $stop('pending', $step, null);
                }

                $inside = $observed['zip_versions_last'];

                if (!is_string($inside) || ($inside !== $pin['version'])) {
                    return $stop('refuse', $step, 'zip_version_mismatch');
                }

                // Another build of the installed version: another beta build,
                // or the stable release (no build) over a recorded beta build.
                $compare = version_compare($inside, (string) $site['installed_version']);
                $other_build = ((string) $pin['build'] !== (string) $site['installed_build']);

                // Repair Software installs the same version again.
                if (($compare < 0) || (($compare === 0) && ($pin['mode'] !== 'repair') && !$other_build)) {
                    return $stop('refuse', $step, 'not_newer');
                }
                break;
        }
    }

    return $stop('extract', null, null);
}

/**
 * What stops an update or a repair on this server whatever the update server
 * offers, '' for nothing: a package cannot be opened without the ZipArchive
 * extension, which the later checks would tell as a package that holds
 * another version.
 *
 * @param bool|null $has_zip class_exists('ZipArchive') when null
 * @return string
 */
function pg_vendor_update_server_error($has_zip = null)
{
    $has_zip = ($has_zip === null) ? class_exists('ZipArchive') : $has_zip;

    return $has_zip ? '' : lang('The ZipArchive extension is not available on this server.');
}

/**
 * Whether a refusal is a security event, logged as one: a complete answer
 * that is not the release the check step pinned. A server that cannot verify
 * and a site already at the version are not.
 *
 * @param string $reason
 * @return bool
 */
function pg_vendor_update_security_event($reason)
{
    return in_array($reason, array('signature_invalid', 'unknown_key_id', 'manifest_mismatch', 'download_refused', 'package_mismatch', 'not_a_zip', 'zip_version_mismatch'), true);
}

/**
 * What the update and repair screens say of a refusal of
 * pg_vendor_update_steps().
 *
 * @param string   $reason
 * @param int|null $http_status what the update server answered, for
 *                              manifest_unavailable, signature_unavailable
 *                              and package_unavailable
 * @return string
 */
function pg_vendor_update_refusal_message($reason, $http_status = null)
{
    switch ($reason) {
        case 'manifest_unavailable':
        case 'signature_unavailable':
        case 'package_unavailable':
            return (($http_status !== null) && ((int) $http_status !== 200))
                ? lang(array('string' => 'The update files could not be downloaded from the update server (HTTP {var:1}). Nothing was installed.', 'vars' => array((int) $http_status)))
                : lang('The update server sent empty update files, so they could not be downloaded. Nothing was installed.');
        case 'signature_unverifiable':
            return lang('The OpenSSL of this server cannot verify the signature of the update (it lacks the P-384 curve), so nothing was installed. Ask your hosting provider to update OpenSSL, then run the update again.');
        case 'unknown_key_id':
            return lang('The update is signed with a key this version does not know, so nothing was installed.');
        case 'signature_invalid':
            return lang('The signature of the update could not be verified, so nothing was installed.');
        case 'manifest_mismatch':
            return lang('The signed manifest does not match the release the update server offered, so nothing was installed.');
        case 'download_refused':
            return lang('The update package was not served from the update server\'s own address, so nothing was installed.');
        case 'package_mismatch':
            return lang('The downloaded package is not the one the signed manifest names, so nothing was installed.');
        case 'not_a_zip':
            return lang('What was downloaded is not a zip archive. A proxy or firewall may have replaced the response.');
        case 'zip_version_mismatch':
            return lang('The downloaded package holds another version than the one offered, so nothing was installed.');
        case 'not_newer':
            return lang('This site already runs the version offered, so nothing was installed.');
    }

    return lang('An error occurred.');
}

/**
 * Whether a refusal at the download check is a package the update server did
 * not give: its own host answered another status than 200 without a
 * redirect. The steps keep it download_refused (update_steps.json); the
 * download step tells it as a file not downloaded (package_unavailable),
 * not as a package served from elsewhere, and logs no security event.
 *
 * @param array $result   pg_vendor_update_steps()
 * @param mixed $download the download observation
 * @param string|null $base pg_vendor_api_base() when null
 * @return bool
 */
function pg_vendor_update_package_not_given($result, $download, $base = null)
{
    if (!is_array($result) || ($result['stopped_at'] !== 'download') || ($result['reason'] !== 'download_refused') || !is_array($download)) {
        return false;
    }

    $home = @parse_url(($base === null) ? pg_vendor_api_base() : (string) $base);
    $host = (is_array($home) && isset($home['host'])) ? strtolower($home['host']) : '';

    return ($host !== '') && (strtolower((string) $download['url_host']) === $host)
        && ($download['redirected'] === false) && ((int) $download['http_status'] !== 200);
}

/**
 * A manifest or signature answer as the signature check reads it. An error
 * page larger than the file's cap (a whole HTML page against the signature's
 * 32 KB) ends the transfer at the cap; under another status than 200 it is
 * that status with no body, a file the server did not give, rather than a
 * transfer that failed. A 200 past the cap stays a failed transfer.
 *
 * @param array $answer pg_vendor_api_request()
 * @return array
 */
function pg_vendor_update_file_answer($answer)
{
    $code = isset($answer['capped_status']) ? (int) $answer['capped_status'] : 0;

    if (((int) $answer['status'] === 0) && !empty($answer['capped']) && ($code > 0) && ($code !== 200)) {
        $answer['status'] = $code;
        $answer['body'] = '';
    }

    return $answer;
}

/**
 * What pg_vendor_update_steps() reads of this installation.
 *
 * @return array
 */
function pg_vendor_update_site()
{
    return array(
        'installed_version'     => defined('VERSION') ? (string) VERSION : '',
        'installed_build'       => pg_update_build_read()['build'],
        'update_channel'        => pg_update_channel(),
        'api_base'              => pg_vendor_api_base(),
        'openssl_verify_exists' => function_exists('openssl_verify'),
    );
}

// How long the package may take: as long as it keeps coming, below the
// ceiling. A limit on the whole transfer alone would refuse every line that is
// slower than size / limit, however often the update is tried.
const PG_UPDATE_DOWNLOAD_SECONDS = 3600;
const PG_UPDATE_DOWNLOAD_STALL_SECONDS = 30;
const PG_UPDATE_DOWNLOAD_STALL_BYTES = 1024;

/**
 * How to update without the panel's download, for a package that did not
 * arrive: the package from the releases page, over the site by FTP, then the
 * installation screen. Never shown for a package that was refused.
 *
 * @return string
 */
function pg_update_by_hand_text()
{
    return lang(array(
        'string' => 'If it does not finish, update by hand: download pinegrap_software_update.zip of the new version from {var:1} to your computer, unpack it over the files of the site with FTP, then open {var:2} in the browser.',
        'vars'   => array(
            'https://github.com/kodpen/PinegrapCMS/releases',
            (defined('PATH') ? PATH : '/') . (defined('SOFTWARE_DIRECTORY') ? SOFTWARE_DIRECTORY : basename(PG_FUNCTIONS_DIR)) . '/install/',
        ),
    ));
}

/**
 * The replace step's check of the package on disk, right before extraction:
 * size, sha256 and in-ZIP version again, so a file changed after the
 * download step is not installed.
 *
 * @param array $pin
 * @return array outcome, stopped_at and reason of pg_vendor_update_steps()
 */
function pg_vendor_update_recheck($pin)
{
    $facts = pg_vendor_update_package_facts(pg_vendor_update_package_path(isset($pin['package_file']) ? $pin['package_file'] : null));

    if ($facts === null) {
        return array('outcome' => 'refuse', 'stopped_at' => 'package', 'reason' => 'package_mismatch');
    }

    return pg_vendor_update_steps($pin, pg_vendor_update_site(), pg_vendor_release_keys(), $facts, 'package');
}

/**
 * Ends the run of a pin: deletes its own package and forgets the pin. Each
 * check starts a new one.
 */
function pg_vendor_update_forget()
{
    $pin = isset($_SESSION['software']['update']) ? $_SESSION['software']['update'] : null;
    $path = is_array($pin) ? pg_vendor_update_package_path(isset($pin['package_file']) ? $pin['package_file'] : null) : '';

    if (($path !== '') && is_file($path)) {
        @unlink($path);
    }

    unset($_SESSION['software']['update']);
}

// ----------------------------------------------------------------------------
// The beta build an installation runs: data/update_build.json
// ----------------------------------------------------------------------------
// A beta build carries the version number of the release it leads to, so the
// version alone cannot tell two builds apart. The file names the build of the
// verified manifest the last update installed; it counts only while its
// version is the code's own, so a site updated past it by any other route
// reads no build.

/**
 * Where the build of the running beta is recorded.
 *
 * @return string
 */
function pg_update_build_path()
{
    return PG_FUNCTIONS_DIR . '/data/update_build.json';
}

/**
 * Whether a value can be a build id or a git ref: a build as the release
 * check reads it, a ref as a tag or commit name without a slash, so it is one
 * path segment of a GitHub URL.
 *
 * @param mixed  $value
 * @param string $kind 'build' or 'git_ref'
 * @return bool
 */
function pg_update_build_value_ok($value, $kind)
{
    $pattern = ($kind === 'git_ref') ? '/\A[0-9A-Za-z][0-9A-Za-z._-]{0,127}\z/' : '/\A[0-9A-Za-z._-]{1,64}\z/';

    return is_string($value) && (preg_match($pattern, $value) === 1) && (strpos($value, '..') === false);
}

/**
 * The build file's contents as this installation reads them: version, build
 * and git_ref, all '' unless the file names a build of $code_version. A
 * git_ref that cannot be a ref is left out, the build kept.
 *
 * @param string $json         the file's contents
 * @param string $code_version pg_code_version()
 * @return array
 */
function pg_update_build_parse($json, $code_version)
{
    $none = array('version' => '', 'build' => '', 'git_ref' => '');
    $data = json_decode((string) $json, true);

    if (!is_array($data) || ((string) $code_version === '') || !isset($data['version'], $data['build'])
        || ($data['version'] !== (string) $code_version) || !pg_update_build_value_ok($data['build'], 'build')) {
        return $none;
    }

    $git_ref = isset($data['git_ref']) ? $data['git_ref'] : '';

    return array(
        'version' => $data['version'],
        'build'   => $data['build'],
        'git_ref' => pg_update_build_value_ok($git_ref, 'git_ref') ? $git_ref : '',
    );
}

/**
 * The build this installation runs (pg_update_build_parse()).
 *
 * @param string|null $path         pg_update_build_path() when null
 * @param string|null $code_version pg_code_version() when null
 * @return array version, build, git_ref
 */
function pg_update_build_read($path = null, $code_version = null)
{
    $path = ($path === null) ? pg_update_build_path() : (string) $path;
    $json = is_file($path) ? (string) @file_get_contents($path) : '';

    return pg_update_build_parse($json, ($code_version === null) ? pg_code_version() : (string) $code_version);
}

/**
 * The build file for the version it names itself, whatever version the code
 * is: once a later version's files are in place the file still tells which
 * build they replaced.
 *
 * @param string|null $path pg_update_build_path() when null
 * @return array version, build, git_ref
 */
function pg_update_build_recorded($path = null)
{
    $path = ($path === null) ? pg_update_build_path() : (string) $path;
    $json = is_file($path) ? (string) @file_get_contents($path) : '';
    $data = json_decode($json, true);

    return pg_update_build_parse($json, (is_array($data) && isset($data['version']) && is_string($data['version'])) ? $data['version'] : '');
}

/**
 * Records a beta build: written to a temporary file next to it and renamed,
 * so a reader never meets half a file.
 *
 * @param string      $version
 * @param string      $build   not empty
 * @param string      $git_ref '' when the manifest names none
 * @param string|null $path    pg_update_build_path() when null
 * @return bool
 */
function pg_update_build_write($version, $build, $git_ref, $path = null)
{
    if (!pg_update_build_value_ok($build, 'build')) {
        return false;
    }

    $path = ($path === null) ? pg_update_build_path() : (string) $path;
    $temporary = $path . '.' . bin2hex(random_bytes(4)) . '.tmp';
    $data = array('version' => (string) $version, 'build' => $build, 'git_ref' => pg_update_build_value_ok($git_ref, 'git_ref') ? $git_ref : '');

    if (@file_put_contents($temporary, json_encode($data, JSON_PRETTY_PRINT)) === false) {
        @unlink($temporary);
        return false;
    }

    // rename() does not replace an existing file on Windows.
    if (!@rename($temporary, $path)) {
        @unlink($path);

        if (!@rename($temporary, $path)) {
            @unlink($temporary);
            return false;
        }
    }

    return true;
}

/**
 * A version as the update screens name it: with its beta build in brackets,
 * so another build of the same version, or its stable release over a beta
 * build, does not read as the same number twice.
 *
 * @param string $version
 * @param string $build '' for a stable release
 * @return string
 */
function pg_update_version_label($version, $build)
{
    return (string) $version . (((string) $build !== '') ? ' (' . $build . ')' : '');
}

/**
 * Whether the "no update" notice names Repair Software: a beta site whose
 * build record is missing or names another version (pg_update_build_parse()
 * leaves the build empty) is never offered a build of its own version
 * (#3204), so Repair Software is the one way to put the beta pointer's build
 * on it and write the record.
 *
 * @param string $channel pg_update_channel()
 * @param string $build   pg_update_build_read()['build']
 * @return bool
 */
function pg_update_no_update_names_repair($channel, $build)
{
    return ((string) $channel === 'beta') && ((string) $build === '');
}

/**
 * Forgets the recorded build.
 *
 * @param string|null $path pg_update_build_path() when null
 * @return bool true when no file is left
 */
function pg_update_build_delete($path = null)
{
    $path = ($path === null) ? pg_update_build_path() : (string) $path;

    if (is_file($path)) {
        @unlink($path);
    }

    return !is_file($path);
}

/**
 * Where an update, a repair or a rollback marks that it is writing the
 * software files (data/temp/update_replacing.json).
 *
 * @return string
 */
function pg_update_replacing_path()
{
    return PG_FUNCTIONS_DIR . '/data/temp/update_replacing.json';
}

/**
 * Marks the start of a file replacement. Between the first file written and
 * the build file naming the new build, the files on disk are neither build,
 * and the hourly integrity check would report hundreds of them as missing or
 * tampered (pg_update_replacing_active()).
 *
 * @param string|null $path pg_update_replacing_path() when null
 * @return bool
 */
function pg_update_replacing_mark($path = null)
{
    $path = ($path === null) ? pg_update_replacing_path() : (string) $path;

    if (!is_dir(dirname($path))) {
        @mkdir(dirname($path), 0755, true);
    }

    return @file_put_contents($path, json_encode(array('started' => time()))) !== false;
}

/**
 * Ends the mark of pg_update_replacing_mark().
 *
 * @param string|null $path pg_update_replacing_path() when null
 * @return void
 */
function pg_update_replacing_clear($path = null)
{
    $path = ($path === null) ? pg_update_replacing_path() : (string) $path;

    if (is_file($path)) {
        @unlink($path);
    }
}

/**
 * Is a mark's start recent enough to count? A replacement that died half way
 * (a fatal error, a killed request) leaves its mark behind; after
 * PG_UPDATE_REPLACING_MAX seconds it no longer holds the checks back. Pure.
 *
 * @param mixed $mark the decoded mark file
 * @param int   $now
 * @return bool
 */
function pg_update_replacing_fresh($mark, $now)
{
    if (!is_array($mark) || !isset($mark['started']) || !is_int($mark['started'])) {
        return false;
    }

    $age = (int) $now - $mark['started'];

    return ($age >= -60) && ($age < PG_UPDATE_REPLACING_MAX);
}

/**
 * Is an update, a repair or a rollback writing the software files now?
 *
 * @param string|null $path pg_update_replacing_path() when null
 * @return bool
 */
function pg_update_replacing_active($path = null)
{
    $path = ($path === null) ? pg_update_replacing_path() : (string) $path;

    if (!is_file($path)) {
        return false;
    }

    return pg_update_replacing_fresh(json_decode((string) @file_get_contents($path), true), time());
}

/**
 * What the build file holds once a pin is installed: its beta build, or null
 * (no file) for a stable package or a beta one without a build.
 *
 * @param array $pin the check step's pin, with the manifest's git_ref
 * @return array|null version, build, git_ref
 */
function pg_update_build_for_pin($pin)
{
    if (!isset($pin['channel'], $pin['build']) || ($pin['channel'] !== 'beta') || ((string) $pin['build'] === '')) {
        return null;
    }

    return array(
        'version' => (string) $pin['version'],
        'build'   => (string) $pin['build'],
        'git_ref' => isset($pin['git_ref']) ? (string) $pin['git_ref'] : '',
    );
}

/**
 * Puts back the build a backup archive recorded, or deletes the file when it
 * recorded none (a stable install, or an archive older than the field).
 *
 * @param array       $manifest the archive's manifest.json
 * @param string|null $path     pg_update_build_path() when null
 * @return bool
 */
function pg_update_build_restore($manifest, $path = null)
{
    $build = isset($manifest['build']) ? $manifest['build'] : '';

    if (!pg_update_build_value_ok($build, 'build')) {
        return pg_update_build_delete($path);
    }

    return pg_update_build_write((string) $manifest['version'], $build, isset($manifest['git_ref']) ? $manifest['git_ref'] : '', $path);
}

/**
 * The pin after the download step: the verified manifest's git_ref joins it,
 * '' when the manifest names none.
 *
 * @param array $pin
 * @param array $manifest pg_vendor_manifest_read()
 * @return array
 */
function pg_vendor_update_pin_manifest($pin, $manifest)
{
    $pin['git_ref'] = isset($manifest['git_ref']) ? (string) $manifest['git_ref'] : '';

    return $pin;
}

/**
 * Whether the running version's upgrade steps must run again once a pin is
 * installed (config.version then goes back one entry): another build of the
 * running version, or Repair Software at the running version. A site with no
 * build file (a snapshot installed by hand or by an older updater) may run
 * code whose later steps never ran; its build cannot tell, so a repair always
 * runs them. The steps ask before they change anything and can run again.
 *
 * @param array  $pin
 * @param string $installed_version VERSION
 * @param string $installed_build   pg_update_build_read()['build']
 * @return bool
 */
function pg_vendor_update_rerun($pin, $installed_version, $installed_build)
{
    if ((string) $pin['version'] !== (string) $installed_version) {
        return false;
    }

    return ((string) $pin['build'] !== (string) $installed_build) || (isset($pin['mode']) && ($pin['mode'] === 'repair'));
}

/**
 * The version whose upgrade steps have to run again once a pin is installed,
 * '' for none: the running one (pg_vendor_update_rerun()), or the version of
 * the recorded beta build a later version replaces. Steps may have joined
 * that version after the build was made; config.version names it already, so
 * an upgrade from there would leave them out for good.
 *
 * @param array  $pin
 * @param string $installed_version VERSION
 * @param string $installed_build   pg_update_build_read()['build']
 * @param array  $recorded          pg_update_build_recorded()
 * @param string $database_version  config.version
 * @return string
 */
function pg_vendor_update_rerun_version($pin, $installed_version, $installed_build, $recorded, $database_version)
{
    // Read from the file, not from VERSION: a replace step that goes on
    // after a cut call may already run the new files.
    if (($recorded['build'] !== '') && ($recorded['version'] === (string) $database_version)
        && version_compare($recorded['version'], (string) $pin['version'], '<')) {
        return $recorded['version'];
    }

    return pg_vendor_update_rerun($pin, $installed_version, $installed_build) ? (string) $pin['version'] : '';
}

/**
 * After the files of a pin are in place: where a version's upgrade steps have
 * to run again (pg_vendor_update_rerun_version()), config.version goes back
 * to the versions.php entry before it, so the upgrade screen runs them; then
 * the build file is written, or deleted for a stable package.
 *
 * @param array  $pin
 * @param string $installed_build the build before the files were replaced
 * @return string '' when done, else the error to show
 */
function pg_vendor_update_record_build($pin, $installed_build)
{
    $rerun = pg_vendor_update_rerun_version($pin, defined('VERSION') ? (string) VERSION : '', $installed_build,
        pg_update_build_recorded(), (string) db_value("SELECT version FROM config LIMIT 1"));

    if ($rerun !== '') {
        $previous = pg_upgrade_previous_version($rerun);
        $written = ($previous !== '') && (mysqli_query(db::$con, "UPDATE config SET version = '" . e($previous) . "'") !== false);

        // The write is read back: without it the upgrade would not run the
        // new build's steps.
        if ($written) {
            $check = mysqli_query(db::$con, "SELECT version FROM config");
            $row = ($check instanceof mysqli_result) ? mysqli_fetch_assoc($check) : null;
            $written = is_array($row) && ((string) $row['version'] === $previous);
        }

        if (!$written) {
            return lang('The files of the new build are in place, but the database could not be prepared for its upgrade steps. Run Repair Software to finish the update.');
        }
    }

    $record = pg_update_build_for_pin($pin);

    if ($record === null) {
        pg_update_build_delete();
    } elseif (!pg_update_build_write($record['version'], $record['build'], $record['git_ref'])) {
        return lang('The files of the new build are in place, but data/update_build.json could not be written. Run Repair Software to finish the update.');
    }

    return '';
}

/**
 * What a finished update or repair leaves behind, written by the replace step
 * itself: the Site Log line, the notice shown after the upgrade, the update
 * flag cleared, the mark of the file replacement ended
 * (pg_update_replacing_mark()) and, for a repair, the System Status and file
 * integrity caches dropped, so they look at the new files. Once the files are in place the
 * code is ahead of config.version (a newer version, or the running one set
 * back an entry to rerun its steps), so validate_user() sends every panel
 * address to the upgrade screen: a completion address the screen opened next
 * would never run.
 *
 * @param array $pin    the release installed
 * @param bool  $repair Repair Software rather than an update
 * @return void
 */
function pg_vendor_update_finish($pin, $repair)
{
    pg_update_replacing_clear();

    if ($repair) {
        $text = lang(array('string' => 'Software repaired with the {var:1} package from the update server.', 'vars' => array((string) $pin['version'])));
        $notice = lang('Software files repaired.');

        foreach (array('system_status_cache.json', 'hash_reference_state.json') as $cache) {
            if (file_exists(PG_FUNCTIONS_DIR . '/data/temp/' . $cache)) {
                @unlink(PG_FUNCTIONS_DIR . '/data/temp/' . $cache);
            }
        }
    } else {
        $text = lang('Software updated successfully');
        $notice = $text;
    }

    log_activity($text);

    db("UPDATE config SET software_update_available = 0");

    $liveform_welcome = new liveform('welcome');
    $liveform_welcome->add_notice($notice);
}

/**
 * The version numbers of includes/migrations/versions.php, oldest first, read
 * from the file's source: the single-quoted numbers of the array it returns.
 *
 * The file cannot be included from the panel. It exits unless
 * INSTALL_OR_UPDATE is defined, and defining that constant in a panel request
 * changes how db() reports a failed query (it throws for the upgrade runner
 * instead of printing the error page).
 *
 * No database access.
 *
 * @param string $source
 * @return array
 */
function pg_upgrade_versions_from_source($source)
{
    $source = (string) $source;

    $start = strpos($source, 'return array(');

    if ($start === false) {
        return array();
    }

    $end = strpos($source, ');', $start);

    $body = ($end === false) ? substr($source, $start) : substr($source, $start, $end - $start);

    preg_match_all("/'(\\d{4}(?:\\.\\d+)*)'/", $body, $matches);

    return $matches[1];
}

/**
 * pg_upgrade_versions_from_source() for this installation's versions.php.
 *
 * @return array
 */
function pg_upgrade_versions_list()
{
    static $versions = null;

    if ($versions === null) {
        $versions = pg_upgrade_versions_from_source((string) @file_get_contents(PG_FUNCTIONS_DIR . '/includes/migrations/versions.php'));
    }

    return $versions;
}

/**
 * The versions the upgrade steps can be run again from: every version from
 * the first 2026 one up to the one before this installation's VERSION, oldest
 * first. Setting config.version to one of them makes the upgrade screen apply
 * every version after it again.
 *
 * The steps from 2026 on ask before they change anything
 * (install_add_column() and its family) and can run any number of times,
 * whatever year they belong to. The steps before 2026, in legacy.php, write
 * plain ALTER TABLE ... ADD and fail on a column that is already there, so
 * those versions are not offered.
 *
 * No database access.
 *
 * @param array|null  $versions  pg_upgrade_versions_list() when null
 * @param string|null $installed VERSION when null
 * @return array version numbers, oldest first; empty when $installed is not
 *               in the list
 */
function pg_upgrade_rerun_choices($versions = null, $installed = null)
{
    $versions = ($versions === null) ? pg_upgrade_versions_list() : array_values((array) $versions);
    $installed = ($installed === null) ? (defined('VERSION') ? (string) VERSION : '') : (string) $installed;

    $position = array_search($installed, $versions, true);

    if ($position === false) {
        return array();
    }

    // The list is in release order: everything from the first 2026 entry on
    // is offered, later years included.
    $first = false;

    foreach ($versions as $key => $version) {
        if (strpos($version, '2026') === 0) {
            $first = $key;
            break;
        }
    }

    if (($first === false) || ($first >= $position)) {
        return array();
    }

    return array_slice($versions, $first, $position - $first);
}

/**
 * The versions.php entry before $version: the version an upgrade starts from
 * to run $version's steps again.
 *
 * @param string     $version
 * @param array|null $versions pg_upgrade_versions_list() when null
 * @return string '' when $version is not listed or is the first entry
 */
function pg_upgrade_previous_version($version, $versions = null)
{
    $versions = ($versions === null) ? pg_upgrade_versions_list() : array_values((array) $versions);
    $position = array_search((string) $version, $versions, true);

    return (($position === false) || ($position === 0)) ? '' : (string) $versions[$position - 1];
}

/**
 * The folders of the software the web server cannot write into, as the block
 * the update and repair screens show above their button.
 *
 * Both screens unpack a package over the tree as the web server, and a folder
 * that refuses keeps its old files through every extraction - the site then
 * runs new code on old files. So the folders are checked before anything is
 * downloaded, the same way the System Status card checks them: while one
 * refuses, the button stays off and a button beside the list opens them (0777
 * folders, 0666 files, see pg_write_permission_repair()). That button changes
 * who may write into the software directory, so it is an administrator's; a
 * manager sees the list and the name of who to ask. Its script is
 * pg_update_permissions_script().
 *
 * @param array $user validate_user()
 * @return array('blocked' => bool, 'html' => string) html is '' when nothing
 *               is blocked
 */
function pg_update_permissions_block($user)
{
    $block = array('blocked' => false, 'html' => '');

    if (!function_exists('pg_write_permission_scan')) {
        return $block;
    }

    // Only the folders are listed here, so no file is asked (see there).
    $permissions = pg_write_permission_scan(false, false);

    if ($permissions['directories_count'] == 0) {
        return $block;
    }

    $block['blocked'] = true;

    $permissions_rows = '';

    foreach (array_slice($permissions['directories'], 0, 12, true) as $permissions_path => $permissions_mode) {
        $permissions_rows .= '<li><code>' . h($permissions_path) . '/</code> <span class="fg-secondary">' . h($permissions_mode) . '</span></li>';
    }

    if ($permissions['directories_count'] > 12) {
        $permissions_rows .= '<li class="fg-secondary">' . h(lang(array('string' => 'and {var:1} more', 'vars' => pg_format_number($permissions['directories_count'] - 12, 0)))) . '</li>';
    }

    if ((int) $user['role'] === 0) {
        $permissions_action = '
                <button type="button" class="btn btn-solid theme-danger" id="write_permissions_fix"
                        data-failed-label="' . h(lang('The permissions could not be changed.')) . '">
                    <i class="bi bi-wrench-adjustable me-1" aria-hidden="true"></i>' . h(lang('Set the file permissions')) . '
                </button>
                <span class="form-text d-block mt-3">' . h(lang('Sets these folders to 0777 and the files in them that refuse to 0666, so that both the web server and your FTP or file manager user can replace them. Folders that belong to another system user cannot be changed from here and are listed afterwards.')) . '</span>
                <div class="form-text mt-3 d-none" id="write_permissions_fix_result" role="status"></div>';
    } else {
        $permissions_action = '<span class="form-text d-block mt-3">' . h(lang('An administrator can open them from this screen, or set them writable over FTP.')) . '</span>';
    }

    $block['html'] = '
            <div class="alert theme-danger">
                <p class="form-text mb-3"><i class="bi bi-folder-x me-1"></i>' . h(lang(array(
                    'string' => 'The web server cannot write into {var:1} folder(s) of the software. The update cannot add or replace files there, so it does not start until they are opened:',
                    'vars' => pg_format_number($permissions['directories_count'], 0)
                ))) . '</p>
                <ul class="mb-3 small">' . $permissions_rows . '</ul>
                ' . $permissions_action . '
            </div>';

    return $block;
}

/**
 * The script that runs the four steps of the software_update action for
 * Software Update and Repair Software: window.pgUpdateRunSteps(options)
 * calls each step when the one before it answered success, calls a step
 * again with its run id while it answers done false (the download, the backup
 * and the replacement, a part at a time: window.pgUpdateGoOn()), and on a request that
 * got no JSON answer shows why (window.pgUpdateFailureText()). A download or
 * replace call that was cut is tried again, then goes on when the button is pressed again.
 *
 * options: steps (array of {step, width}), repair (bool), button, progress,
 * log (jQuery objects), done_url, done_delay (ms), backup_failed (text).
 *
 * @return string a <script> element
 */
function pg_update_steps_script()
{
    return '
<script>
    window.pgUpdateFailureText = function(xhr, base) {
        var status = (xhr && xhr.status) ? xhr.status : 0;
        var body = (xhr && (typeof xhr.responseText == "string")) ? xhr.responseText : "";
        var title = body.match(/<title[^>]*>([\s\S]*?)<\/title>/i);
        var line = "";

        // An HTML error page from a proxy names the fault in its title;
        // anything else is read as text, its first line that is not blank.
        if (title) {
            line = title[1];
        } else {
            body = body.replace(/<(script|style)[^>]*>[\s\S]*?<\/\1>/gi, "").replace(/<(br|\/?(p|div|h[1-6]|li|tr|body|head|html))\b[^>]*>/gi, "\n").replace(/<[^>]*>/g, "");
            line = body.split(/\r?\n/).map(function(part) { return part.trim(); }).filter(function(part) { return part !== ""; })[0] || "";
        }

        line = line.replace(/\s+/g, " ").trim();

        if (line.length > 200) {
            line = line.substr(0, 200) + "…";
        }

        if (!status) {
            return base + " " + "' . escape_javascript(lang('The connection closed before the server answered.')) . '";
        }

        return base + " " + (line
            ? "' . escape_javascript(lang('The server answered with HTTP {var:1}: {var:2}')) . '".replace("{var:1}", status).replace("{var:2}", line)
            : "' . escape_javascript(lang('The server answered with HTTP {var:1}.')) . '".replace("{var:1}", status));
    };

    // Calls one piece of work again and again until it is done. A call that
    // got no JSON answer is tried three times more when there is a run id:
    // the server goes on where the last call stopped.
    // options: send(run_id, success, error), run_id, retry (bool), base
    // (failure text), by_hand (said after it: the way without this step), progress(response), done(response), fail(message,
    // run_id), upgrade() for an answer of the new code, which waits for its
    // database upgrade: the files are in place then.
    window.pgUpdateGoOn = function(options) {
        var waits = [5, 15, 30];

        function call(run_id, tries) {
            options.send(run_id, function(response) {
                if (!response || (response.status != "success")) {
                    options.fail(response ? response.message : "", "");
                    return;
                }
                if (response.done === false) {
                    options.progress(response);
                    if (response.wait) {
                        window.setTimeout(function(){ call(response.run, 0); }, response.wait * 1000);
                    } else {
                        call(response.run, 0);
                    }
                    return;
                }
                options.done(response);
            }, function(xhr) {
                var message = window.pgUpdateFailureText(xhr, options.base);

                if (options.upgrade && run_id && xhr && (xhr.status == 503) && /install\/index\.php/.test(xhr.responseText || "")) {
                    options.upgrade();
                    return;
                }
                // The title of a proxy page ends without a full stop.
                var by_hand = options.by_hand ? " " + options.by_hand : "";
                if (!options.retry || !run_id) {
                    options.fail(by_hand ? message.replace(/([^.!?…])$/, "$1.") + by_hand : message, "");
                    return;
                }
                message = message.replace(/([^.!?…])$/, "$1.");
                if (tries < waits.length) {
                    options.progress({ message: message + " " + "' . escape_javascript(lang('Trying again...')) . '" });
                    window.setTimeout(function(){ call(run_id, tries + 1); }, waits[tries] * 1000);
                    return;
                }
                options.fail(message + by_hand + " " + "' . escape_javascript(lang('What was done is kept: press the button again and it goes on where it stopped.')) . '", run_id);
            });
        }

        call(options.run_id || "", 0);
    };

    window.pgUpdateRunSteps = function(options) {
        var generic = "' . escape_javascript(lang('An error occurred.')) . '";
        // Where a run whose calls were cut goes on when the button is pressed
        // again.
        var stopped = window.pgUpdateStopped || null;

        window.pgUpdateStopped = null;

        function set_width(width) {
            width = Math.round(width);
            options.progress.css("width", width + "%").attr("aria-valuenow", width);
        }

        function fail(message) {
            options.progress.addClass("bg-danger").removeClass("progress-bar-animated");
            set_width(100);
            options.log.text(message || generic);
            options.button.prop("disabled", false);
        }

        function say(response) {
            options.log.text(response.message);
        }

        function finish() {
            // The replace step wrote the Site Log line; the code is ahead of
            // the database now, so the upgrade comes next.
            window.setTimeout(function(){
                window.location.replace(options.done_url);
            }, options.done_delay);
        }

        function run(index, run_id) {
            var step = options.steps[index].step;
            var before = index ? options.steps[index - 1].width : 20;
            var slow = null;
            // The update server gives no parts: the next call fetches the
            // whole package.
            var whole = false;

            window.pgUpdateGoOn({
                run_id: run_id,
                retry: (step == "replace") || (step == "download"),
                base: (step == "backup") ? options.backup_failed : generic,
                by_hand: (step == "download") ? "' . escape_javascript(pg_update_by_hand_text()) . '" : "",
                send: function(run_id, success, error) {
                    var request = {
                        action: "software_update",
                        token: software_token,
                        step: step
                    };

                    if (options.repair) {
                        request.repair = true;
                    }

                    if (run_id) {
                        request.run = run_id;
                    }

                    // A download call without an answer for long: the text
                    // says that a slow line takes minutes.
                    if (step == "download") {
                        slow = window.setTimeout(function() {
                            options.log.text("' . escape_javascript(lang('Still downloading. On a slow connection this takes several minutes; keep this page open.')) . '");
                        }, 20000);
                    }

                    $.ajax({
                        contentType: "application/json",
                        url: "api.php",
                        type: "POST",
                        data: JSON.stringify(request),
                        // Past the server\'s own ceiling no answer comes
                        // any more: the connection was lost unnoticed.
                        timeout: (step == "download") ? (whole ? ' . ((PG_UPDATE_DOWNLOAD_SECONDS + 60) * 1000) . ' : 120000) : 0,
                        success: function(response) {
                            window.clearTimeout(slow);
                            success(response);
                        },
                        error: function(xhr) {
                            window.clearTimeout(slow);
                            error(xhr);
                        }
                    });
                },
                progress: function(response) {
                    whole = !!response.whole;
                    say(response);
                    if (response.part) {
                        set_width(before + (options.steps[index].width - before) * response.part);
                    }
                },
                done: function(response) {
                    say(response);
                    set_width(options.steps[index].width);
                    if (index + 1 < options.steps.length) {
                        run(index + 1, "");
                    } else {
                        finish();
                    }
                },
                fail: function(message, run_id) {
                    if (run_id) {
                        window.pgUpdateStopped = { index: index, run_id: run_id };
                    }
                    fail(message);
                },
                upgrade: function() {
                    set_width(100);
                    options.log.text("' . escape_javascript(lang('Success. Being redirected for Upgrade.')) . '");
                    finish();
                }
            });
        }

        options.button.prop("disabled", true);
        options.progress.addClass("progress-bar-animated").removeClass("bg-danger");

        if (stopped) {
            set_width(options.steps[stopped.index - 1].width);
            options.log.text("' . escape_javascript(lang('Going on where it stopped...')) . '");
            run(stopped.index, stopped.run_id);
            return;
        }

        set_width(20);
        options.log.text("' . escape_javascript(lang('Starting')) . '...");
        run(0, "");
    };
</script>';
}

/**
 * The script behind the button of pg_update_permissions_block(): opens the
 * folders, then reads the screen again - the list and the screen's own
 * button are rendered from the scan, so a reload is what turns the button
 * on. Harmless on a screen without the block.
 *
 * @return string a <script> element
 */
function pg_update_permissions_script()
{
    return '
<script>
    $(function(){
        $("#write_permissions_fix").click(function(){
            var button = $(this),
                result = $("#write_permissions_fix_result");
            if (button.prop("disabled")) {
                return;
            }
            button.prop("disabled", true);
            $.ajax({
                contentType: "application/json",
                url: "api.php",
                type: "POST",
                data: JSON.stringify({
                    action: "write_permissions_repair",
                    token: software_token
                }),
                success: function(response) {
                    result.text(response.message || button.attr("data-failed-label")).removeClass("d-none");
                    if (response.status == "success") {
                        window.setTimeout(function(){
                            window.location.reload();
                        }, 1500);
                    } else {
                        button.prop("disabled", false);
                    }
                },
                error: function() {
                    result.text(button.attr("data-failed-label")).removeClass("d-none");
                    button.prop("disabled", false);
                }
            });
        });
    });
</script>';
}

// ----------------------------------------------------------------------------
// The bytecode cache after files are replaced
// ----------------------------------------------------------------------------

/**
 * Drop what the bytecode cache holds of files that were just replaced.
 *
 * The cache still holds the OLD files. Two reasons this cannot be left to the
 * cache's own timestamp check:
 *
 *  - The update screen sends the browser to install/index.php as soon as the
 *    files are in place. Between the new files landing and the cache noticing
 *    them (opcache.revalidate_freq, two seconds by default) the upgrade would
 *    run the PREVIOUS version's code against the new schema.
 *  - Where the host turned timestamp validation off (opcache.validate_timestamps
 *    = 0) the old code keeps running until someone restarts PHP.
 *
 * extension_loaded() and function_exists() are not the question: the
 * extension can be compiled in while opcache.enable is off, when every call
 * returns false with a warning. The cache is asked whether it runs. A host
 * that blocks opcache.restrict_api answers nothing at all - status is
 * unreadable there but a reset may still be allowed, so "unknown" tries
 * anyway; per-file invalidation of the paths just written is the fallback
 * where a full reset is refused.
 *
 * @param array $files absolute paths that were written
 * @return array array('running' => bool|null (null: unknown), 'cleared' => bool)
 */
function pg_update_clear_opcache(array $files)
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

// ----------------------------------------------------------------------------
// The backup an update takes before it replaces the files, and the rollback
// ----------------------------------------------------------------------------
//
// Before the replace step writes the package over the software, the files it
// is about to overwrite and the database are put into one archive,
// data/backups/pre-update-<version>-<YmdHis>.zip:
//
//   sql.sql        the database, the dump every backup writes
//                  (pg_backup_dump_database()); the installation screen
//                  restores it like any backup archive, and keeps the site's
//                  files because the archive has no files/ folder
//   software.zip   the files the package replaces, as they were, under the
//                  names the package uses (relative to the web root)
//   manifest.json  the version they belong to, and the package's files that
//                  did not exist before the update
//
// A rollback (Repair Software, administrators) writes software.zip back with
// pg_extract_archive() - the update's own verified extraction - deletes the
// files the update added, and sets config.version back to the version of the
// files, so code and recorded version agree again. The database itself is
// put back only by restoring the archive on the installation screen, which
// loses what was written since the update; the screen says so.
//
// The archives sit in data/backups, where a manager can upload a backup. So a
// rollback, which replaces executable code, takes only an archive this site
// made: its SHA-256 is recorded in data/update_backups.json (outside the
// backup folder) when it is written and checked before anything is extracted.

/**
 * Whether an update backs up first (Site Settings › Updates and maintenance › Update Channel).
 * On until the 2026.11.0 column says otherwise.
 *
 * @return bool
 */
function pg_update_backup_enabled()
{
    return defined('UPDATE_BACKUP') ? (bool) UPDATE_BACKUP : true;
}

/**
 * The archive name of a backup taken before an update.
 *
 * @param string $version the installed version, whose files are backed up
 * @param int    $time
 * @return string
 */
function pg_update_backup_name($version, $time)
{
    return 'pre-update-' . preg_replace('/[^0-9.]/', '', (string) $version) . '-' . date('YmdHis', (int) $time) . '.zip';
}

/**
 * Whether a name is one pg_update_backup_name() writes. The gate in front of
 * every read, delete and rollback.
 *
 * @param mixed $name
 * @return bool
 */
function pg_update_backup_is_name($name)
{
    return is_string($name) && (preg_match('/^pre-update-\d{4}(\.\d+)*-\d{14}\.zip$/', $name) === 1);
}

/**
 * An archive entry name made safe to write under the web root, or '' when it
 * is not a plain relative file name: absolute, a drive letter, a directory, a
 * '..' or '.' segment, an empty segment or a NUL byte.
 *
 * @param string $name
 * @return string
 */
function pg_update_safe_entry($name)
{
    $name = str_replace('\\', '/', (string) $name);

    if (($name === '') || (substr($name, -1) === '/') || ($name[0] === '/')
        || (preg_match('#^[a-zA-Z]:#', $name) === 1) || (strpos($name, "\0") !== false)) {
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
 * Where the record of the archives this site made is kept.
 *
 * @return string
 */
function pg_update_backup_records_path()
{
    return PG_FUNCTIONS_DIR . '/data/update_backups.json';
}

/**
 * The record: archive name => array('sha256', 'version', 'build' - the beta
 * build the files were, '' for none -, 'created', 'files',
 * 'added', 'package' - the SHA-256 of the package it was taken before,
 * 'replaced' - when that package's files were in place, 0 while not).
 * Entries that are not well formed are left out.
 *
 * @return array
 */
function pg_update_backup_records()
{
    $decoded = json_decode((string) @file_get_contents(pg_update_backup_records_path()), true);
    $records = array();

    if (!is_array($decoded)) {
        return $records;
    }

    foreach ($decoded as $name => $record) {
        if (pg_update_backup_is_name($name) && is_array($record) && isset($record['sha256'])
            && (preg_match('/^[0-9a-f]{64}$/', (string) $record['sha256']) === 1)) {
            $records[$name] = array(
                'sha256'  => (string) $record['sha256'],
                'version' => isset($record['version']) ? (string) $record['version'] : '',
                'build'   => (isset($record['build']) && pg_update_build_value_ok($record['build'], 'build')) ? $record['build'] : '',
                'created' => isset($record['created']) ? (int) $record['created'] : 0,
                'files'   => isset($record['files']) ? (int) $record['files'] : 0,
                'added'   => isset($record['added']) ? (int) $record['added'] : 0,
                'package' => (isset($record['package']) && (preg_match('/^[0-9a-f]{64}$/', (string) $record['package']) === 1)) ? (string) $record['package'] : '',
                'replaced' => isset($record['replaced']) ? (int) $record['replaced'] : 0,
            );
        }
    }

    return $records;
}

/**
 * The archive a run reuses instead of taking a backup of its own, or ''.
 *
 * A retry after a replace that failed part-way: the files on disk may
 * already be partly the new version's, so a new backup would save a mix under
 * the old version's name. The archive taken before this same package within
 * the last day, by the same version, whose replace never finished, holds the
 * files as they were. Once a run with the package finished, the next one (a
 * second repair, a repair after a beta build) backs up what is there now:
 * the old archive holds the files from before the first run, so undoing the
 * next run with it would put back another state than the one it replaced.
 *
 * @param array  $records      pg_update_backup_records()
 * @param string $version      VERSION
 * @param string $package_hash SHA-256 of the package
 * @param int    $now
 * @return string
 */
function pg_update_backup_reusable(array $records, $version, $package_hash, $now)
{
    if ((string) $package_hash === '') {
        return '';
    }

    foreach ($records as $name => $record) {
        if (($record['version'] === (string) $version) && ($record['package'] !== '') && hash_equals($record['package'], (string) $package_hash)
            && (($now - $record['created']) < 86400) && empty($record['replaced'])) {
            return (string) $name;
        }
    }

    return '';
}

/**
 * The record with every archive taken before a package marked as replaced
 * at $now.
 *
 * @param array  $records      pg_update_backup_records()
 * @param string $package_hash SHA-256 of the package
 * @param int    $now
 * @return array
 */
function pg_update_backup_record_mark(array $records, $package_hash, $now)
{
    foreach ($records as $name => $record) {
        if (((string) $package_hash !== '') && ($record['package'] !== '') && hash_equals($record['package'], (string) $package_hash) && empty($record['replaced'])) {
            $records[$name]['replaced'] = (int) $now;
        }
    }

    return $records;
}

/**
 * Called by the replace step once a package's files are in place: its
 * archives are no longer reused by a later run (pg_update_backup_reusable()).
 *
 * @param string $package_hash SHA-256 of the package
 * @return bool
 */
function pg_update_backup_mark_replaced($package_hash)
{
    $records = pg_update_backup_records();
    $marked = pg_update_backup_record_mark($records, $package_hash, time());

    return ($marked === $records) ? true : pg_update_backup_records_write($marked);
}

/**
 * Write the record, whole, through a temporary file.
 *
 * @param array $records
 * @return bool
 */
function pg_update_backup_records_write(array $records)
{
    $path = pg_update_backup_records_path();
    $temporary = $path . '.' . substr(md5(uniqid('', true)), 0, 8) . '.tmp';

    if (@file_put_contents($temporary, json_encode($records, JSON_PRETTY_PRINT)) === false) {
        @unlink($temporary);
        return false;
    }

    // rename() does not replace an existing file on Windows.
    if (!@rename($temporary, $path)) {
        @unlink($path);

        if (!@rename($temporary, $path)) {
            @unlink($temporary);
            return false;
        }
    }

    return true;
}

/**
 * The manifest.json of a backup archive: the version and beta build the
 * files belong to (build and git_ref '' when none is recorded), so a
 * rollback can put the build file back with them.
 *
 * @param string $version VERSION
 * @param int    $created
 * @param string $package the package's file name
 * @param int    $files   files saved
 * @param array  $added   files the update adds
 * @param array  $build   pg_update_build_read()
 * @return array
 */
function pg_update_backup_manifest($version, $created, $package, $files, $added, $build)
{
    return array(
        'version' => (string) $version,
        'build'   => isset($build['build']) ? (string) $build['build'] : '',
        'git_ref' => isset($build['git_ref']) ? (string) $build['git_ref'] : '',
        'created' => $created,
        'package' => (string) $package,
        'files'   => (int) $files,
        'added'   => $added,
    );
}

/**
 * The file entries of an update package, by safe name.
 *
 * @param string $package path of the downloaded package
 * @return array array('ok' => bool, 'error' => string, 'entries' => array)
 */
function pg_update_package_entries($package)
{
    $result = array('ok' => false, 'error' => '', 'entries' => array());

    $zip = new ZipArchive();

    if (!is_file($package) || ($zip->open($package) !== true)) {
        $result['error'] = lang('The downloaded package could not be opened.');
        return $result;
    }

    for ($index = 0; $index < $zip->numFiles; $index++) {

        $stat = $zip->statIndex($index);

        if (($stat === false) || !isset($stat['name']) || (substr($stat['name'], -1) === '/')) {
            continue;
        }

        $entry = pg_update_safe_entry($stat['name']);

        if ($entry !== '') {
            $result['entries'][] = $entry;
        }
    }

    $zip->close();

    if (!$result['entries']) {
        $result['error'] = lang('The downloaded package holds no files.');
        return $result;
    }

    $result['ok'] = true;

    return $result;
}

/**
 * The archives taken before updates that are in the backup folder, newest
 * first, with what the record says of each.
 *
 * @return array of array('name', 'version', 'created', 'size', 'files', 'added', 'recorded')
 */
function pg_update_backup_list()
{
    $directory = pg_backup_directory();
    $entries = is_dir($directory) ? @scandir($directory) : false;
    $records = pg_update_backup_records();
    $list = array();

    foreach ((array) $entries as $name) {

        if (!pg_update_backup_is_name($name) || !is_file($directory . '/' . $name)) {
            continue;
        }

        $recorded = isset($records[$name]);

        preg_match('/^pre-update-(.+)-(\d{14})\.zip$/', $name, $parts);

        $list[] = array(
            'name'     => $name,
            'version'  => $recorded ? $records[$name]['version'] : $parts[1],
            'build'    => $recorded ? $records[$name]['build'] : '',
            'created'  => $recorded ? $records[$name]['created'] : (int) @filemtime($directory . '/' . $name),
            'size'     => (float) @filesize($directory . '/' . $name),
            'files'    => $recorded ? $records[$name]['files'] : 0,
            'added'    => $recorded ? $records[$name]['added'] : 0,
            'recorded' => $recorded,
            'stamp'    => $parts[2],
        );
    }

    usort($list, function ($a, $b) {
        return strcmp($b['stamp'], $a['stamp']);
    });

    return $list;
}

/**
 * The archives the installation screen offers to roll back to while the code
 * is ahead of the database (an update whose upgrade failed).
 *
 * Only recorded archives, and only those taken of a version the database has
 * reached: putting that version's files back brings the code and the database
 * together again, so the panel opens without the upgrade. Kept in the order
 * of the list (newest first).
 *
 * One archive newer than the database is offered too: one taken before a
 * reinstall of the running version (a repair, another beta build, the stable
 * release over a beta) or before a later version over a beta build, which set
 * config.version back so that version's steps run again
 * (pg_vendor_update_record_build()). The database stands at the entry before
 * its version
 * (pg_update_rollback_same_version()); the rollback then writes the
 * archive's version back.
 *
 * @param array       $list             pg_update_backup_list()
 * @param string      $database_version config.version
 * @param string      $code_version     pg_code_version(); '' offers no reinstall archive
 * @param array|null  $versions         pg_upgrade_versions_list() when null
 * @return array the offered rows of $list
 */
function pg_update_rollback_offers($list, $database_version, $code_version = '', $versions = null)
{
    $offers = array();

    if (!is_string($database_version) || ($database_version === '')) {
        return $offers;
    }

    foreach ((array) $list as $row) {

        if (!is_array($row) || empty($row['recorded']) || !isset($row['version']) || !is_string($row['version']) || ($row['version'] === '')) {
            continue;
        }

        if (version_compare($row['version'], $database_version, '>')
            && !pg_update_rollback_same_version($database_version, $row['version'], $code_version, $versions, isset($row['build']) ? $row['build'] : '')) {
            continue;
        }

        $offers[] = $row;
    }

    return $offers;
}

/**
 * Which recorded archives a retention of $keep removes.
 *
 * Ordered by the time the record gives, never by the name: anyone who may
 * upload into the backup folder chooses names. Kept whatever their place:
 * the archive just written ($protect), and the newest archive of every
 * version, so that repairing the new version three times does not rotate out
 * the only copy of the old version's files.
 *
 * @param array  $records pg_update_backup_records()
 * @param int    $keep
 * @param string $protect
 * @return array names to delete
 */
function pg_update_backup_prune_list(array $records, $keep, $protect = '')
{
    uksort($records, function ($a, $b) use ($records) {
        if ($records[$a]['created'] !== $records[$b]['created']) {
            return ($records[$a]['created'] > $records[$b]['created']) ? -1 : 1;
        }
        return strcmp($b, $a);
    });

    $keep = max(1, (int) $keep);
    $versions = array();
    $position = 0;
    $delete = array();

    foreach ($records as $name => $record) {

        $newest_of_version = !isset($versions[$record['version']]);
        $versions[$record['version']] = true;

        if (($position < $keep) || ($name === $protect) || $newest_of_version) {
            $position++;
            continue;
        }

        $delete[] = $name;
    }

    return $delete;
}

/**
 * Apply the retention to the archives this site recorded, and drop the
 * record of every archive that is no longer in the folder. An archive the
 * site did not record is never deleted here: it is not this code's to judge;
 * the Backup Manager deletes it.
 *
 * @param int    $keep
 * @param string $protect the archive just written
 * @return array the names deleted
 */
function pg_update_backup_prune($keep = 3, $protect = '')
{
    $directory = pg_backup_directory();
    $records = pg_update_backup_records();
    $changed = false;

    foreach (array_keys($records) as $name) {
        if (!is_file($directory . '/' . $name)) {
            unset($records[$name]);
            $changed = true;
        }
    }

    $deleted = array();

    foreach (pg_update_backup_prune_list($records, $keep, $protect) as $name) {

        // Asked again at the point of deletion: nothing but such a name
        // reaches unlink().
        if (pg_update_backup_is_name($name) && @unlink($directory . '/' . $name)) {
            $deleted[] = $name;
            unset($records[$name]);
            $changed = true;
        }
    }

    if ($changed) {
        pg_update_backup_records_write($records);
    }

    return $deleted;
}

/**
 * How long one call of the backup step works before it answers. A proxy in
 * front of the site cuts a request it has waited on for 60 to 100 seconds,
 * so one call stays well inside that and the screen calls again.
 *
 * @return int seconds
 */
function pg_update_backup_step_seconds()
{
    return 20;
}

/**
 * How many files one unit of the backup adds to software.zip before the
 * state is saved again.
 *
 * @return int
 */
function pg_update_backup_file_batch()
{
    return 250;
}

/**
 * A run id as pg_update_backup_create() hands it to the screen, or '' when
 * the value is not one. The id names the working folder
 * data/temp/update_backup_<id>, so nothing else may pass.
 *
 * @param mixed $value
 * @return string
 */
function pg_update_backup_run_id($value)
{
    return (is_string($value) && (preg_match('/^\d{14}_[0-9a-f]{8}$/', $value) === 1)) ? $value : '';
}

/**
 * The state a resumable backup starts with.
 *
 * @param string $version      the installed version
 * @param int    $now
 * @param string $package      the package's file name
 * @param string $package_hash its SHA-256
 * @param array  $tables       the tables to dump, in dump order
 * @param array  $sources      package entries that exist on disk, to save
 * @param array  $added        package entries the update adds
 * @return array
 */
function pg_update_backup_state_start($version, $now, $package, $package_hash, array $tables, array $sources, array $added)
{
    return array(
        'version'      => (string) $version,
        'created'      => (int) $now,
        'name'         => pg_update_backup_name($version, $now),
        'package'      => (string) $package,
        'package_hash' => (string) $package_hash,
        'tables'       => array_values(array_map('strval', $tables)),
        'table_next'   => 0,
        'objects_done' => false,
        'sources'      => array_values(array_map('strval', $sources)),
        'file_next'    => 0,
        'added'        => array_values(array_map('strval', $added)),
        'packed'       => false,
    );
}

/**
 * The next unit of work of a resumable backup: one table's dump, then the
 * views and triggers, then a batch of files into software.zip, then the
 * archive itself. The database goes first: of the two it is what cannot be
 * fetched again.
 *
 * @param array $state pg_update_backup_state_start(), advanced
 * @param int   $batch files a unit adds
 * @return array array('kind' => 'table', 'index' => int, 'table' => string)
 *               | array('kind' => 'objects')
 *               | array('kind' => 'files', 'from' => int, 'to' => int)
 *               | array('kind' => 'pack') | array('kind' => 'done')
 */
function pg_update_backup_state_next(array $state, $batch)
{
    $batch = max(1, (int) $batch);
    $tables = isset($state['tables']) && is_array($state['tables']) ? $state['tables'] : array();
    $sources = isset($state['sources']) && is_array($state['sources']) ? $state['sources'] : array();
    $table_next = isset($state['table_next']) ? max(0, (int) $state['table_next']) : 0;
    $file_next = isset($state['file_next']) ? max(0, (int) $state['file_next']) : 0;

    if ($table_next < count($tables)) {
        return array('kind' => 'table', 'index' => $table_next, 'table' => (string) $tables[$table_next]);
    }

    if (empty($state['objects_done'])) {
        return array('kind' => 'objects');
    }

    if ($file_next < count($sources)) {
        return array('kind' => 'files', 'from' => $file_next, 'to' => min(count($sources), $file_next + $batch));
    }

    if (empty($state['packed'])) {
        return array('kind' => 'pack');
    }

    return array('kind' => 'done');
}

/**
 * The state once a unit of pg_update_backup_state_next() has been written.
 * Saved after every unit, so a call the server stops goes on from the last
 * unit it finished.
 *
 * @param array $state
 * @param array $unit
 * @return array
 */
function pg_update_backup_state_advance(array $state, array $unit)
{
    $kind = isset($unit['kind']) ? $unit['kind'] : '';

    if ($kind === 'table') {
        $state['table_next'] = (int) $unit['index'] + 1;
    } elseif ($kind === 'objects') {
        $state['objects_done'] = true;
    } elseif ($kind === 'files') {
        $state['file_next'] = (int) $unit['to'];
    } elseif ($kind === 'pack') {
        $state['packed'] = true;
    }

    return $state;
}

/**
 * Where a resumable backup stands, for the screen's log line.
 *
 * @param array $state
 * @return string
 */
function pg_update_backup_progress_text(array $state)
{
    $tables = count($state['tables']);

    if ((int) $state['table_next'] < $tables) {
        return lang(array('string' => 'Backing up the database: {var:1} of {var:2} tables...', 'vars' => array((int) $state['table_next'], $tables)));
    }

    return lang(array('string' => 'Backing up the files: {var:1} of {var:2}...', 'vars' => array(min((int) $state['file_next'], count($state['sources'])), count($state['sources']))));
}

/**
 * The working folders a backup leaves under data/temp, by run id.
 *
 * @return array run id => path
 */
function pg_update_backup_work_folders()
{
    $folders = array();

    foreach ((array) glob(PG_FUNCTIONS_DIR . '/data/temp/update_backup_*', GLOB_ONLYDIR) as $path) {
        $folders[substr(basename((string) $path), strlen('update_backup_'))] = (string) $path;
    }

    return $folders;
}

/**
 * Dump one unit of the database into $file: one table, or with $table ''
 * the views and triggers alone (every table left out). The parts are joined
 * into sql.sql when the archive is packed. That last part is dumped after the
 * tables and ends with the file's closing line (pg_backup_dump_closing()); a
 * table dropped since the backup began left an empty part and is not counted.
 *
 * @param string $file
 * @param string $table
 * @param array  $tables every table of the dump
 * @throws Exception when the dump fails
 */
function pg_update_backup_dump_unit($file, $table, array $tables)
{
    include_once(PG_FUNCTIONS_DIR . '/mysqldump.php');

    $settings = pg_backup_dump_settings();

    if ($table === 'config_text') {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_key_check.php');
        pg_site_key_check_renew();
    }

    if ($table !== '') {
        $settings['include-tables'] = array($table);
        $settings['skip-triggers'] = true;
    } else {
        $settings['exclude-tables'] = array_merge($settings['exclude-tables'], $tables);
    }

    try {
        $dump = new \Ifsnop\Mysqldump\Mysqldump('mysql:host=' . DB_HOST . ';dbname=' . DB_DATABASE, DB_USERNAME, DB_PASSWORD, $settings);
        $dump->start($file);

        if ($table === '') {
            $dumped = 0;

            for ($i = 0; $i < count($tables); $i++) {
                clearstatcache(true, dirname($file) . '/' . $i . '.sql');
                $dumped += ((int) @filesize(dirname($file) . '/' . $i . '.sql') > 0) ? 1 : 0;
            }

            $closing = pg_backup_dump_closing($dumped);

            if (@file_put_contents($file, $closing, FILE_APPEND) !== strlen($closing)) {
                throw new \Exception(lang(array('string' => '{var:1} could not be written to disk.', 'vars' => array(basename($file)))));
            }
        }
    } catch (\Exception $e) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/backup_full_disk.php');
        pg_backup_full_disk_look(dirname($file));
        @unlink($file);
        throw $e;
    }
}

/**
 * Join the note and the dumped parts into sql.sql, in dump order.
 *
 * @param string $work  the working folder
 * @param int    $count tables dumped
 * @return bool
 */
function pg_update_backup_join_dump($work, $count)
{
    $out = @fopen($work . '/sql.sql', 'wb');

    if ($out === false) {
        return false;
    }

    $note = pg_backup_dump_note();
    $ok = (@fwrite($out, $note) === strlen($note));
    $parts = array();

    for ($i = 0; $i < $count; $i++) {
        $parts[] = $work . '/sql/' . $i . '.sql';
    }

    $parts[] = $work . '/sql/objects.sql';

    foreach ($parts as $part) {
        clearstatcache(true, $part);
        $size = @filesize($part);
        $in = $ok ? @fopen($part, 'rb') : false;

        // A short copy is what a full disk gives, not false.
        $ok = ($in !== false) && ($size !== false) && (@stream_copy_to_stream($in, $out) === $size);

        if ($in !== false) {
            fclose($in);
        }
    }

    return @fclose($out) && $ok;
}

/**
 * Back up the files an update package is about to replace, and the database,
 * into one archive in the backup folder, a unit at a time.
 *
 * A call without a run id starts a backup: it removes the working folders
 * an earlier call left (a request the server cut), and either reuses an
 * archive of the same package (pg_update_backup_reusable()) or writes the
 * state of a new one into data/temp/update_backup_<id>/state.json. Every
 * call then works unit by unit (pg_update_backup_state_next()) until the
 * backup is done or $seconds have passed, saving the state after each unit,
 * and answers 'done' false with the run id when there is more to do. The
 * archive is moved into the backup folder only when whole, so a stopped
 * backup leaves no half archive behind it.
 *
 * @param string $package path of the downloaded package
 * @param string $run     the run id of an earlier call, '' to start
 * @param int    $seconds working time of this call, 0 for no limit
 * @return array array('ok' => bool, 'error' => string, 'done' => bool,
 *               'run' => string, 'progress' => string, 'name' => string,
 *               'size' => float, 'files' => int, 'added' => int[,
 *               'reused' => true when an earlier archive of the same day and
 *               package was kept instead])
 */
function pg_update_backup_create($package, $run = '', $seconds = 0)
{
    $result = array('ok' => false, 'error' => '', 'done' => false, 'run' => '', 'progress' => '', 'name' => '', 'size' => 0, 'files' => 0, 'added' => 0);
    $started = microtime(true);

    if (!class_exists('ZipArchive')) {
        $result['error'] = lang('The ZipArchive extension of PHP is not available on this server.');
        return $result;
    }

    // The dump goes through PDO; without it the dump would end the request
    // with an Error rather than an answer the screen can show.
    if (!extension_loaded('pdo_mysql')) {
        $result['error'] = lang('The PHP extension pdo_mysql is not available, so the database cannot be backed up.');
        return $result;
    }

    if ($run === '') {
        $begun = pg_update_backup_begin($package);

        if (!$begun['ok'] || !empty($begun['reused'])) {
            return array_merge($result, $begun, array('done' => $begun['ok']));
        }

        $run = $begun['run'];
    }

    $work = PG_FUNCTIONS_DIR . '/data/temp/update_backup_' . pg_update_backup_run_id($run);
    $state = (pg_update_backup_run_id($run) !== '') ? json_decode((string) @file_get_contents($work . '/state.json'), true) : null;

    if (!is_array($state) || !isset($state['package'], $state['tables'], $state['sources']) || ($state['package'] !== basename((string) $package))) {
        $result['error'] = lang('The backup was stopped and cannot go on. Start the update again.');
        return $result;
    }

    $fail = function ($error) use (&$result, $work, $state) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/backup_full_disk.php');
        pg_backup_full_disk_look($work, pg_backup_directory());
        pg_backup_delete_tree($work);
        return pg_update_backup_failed($result, $state['sources'], (string) $error);
    };

    $root = dirname(PG_FUNCTIONS_DIR);

    while (true) {

        $unit = pg_update_backup_state_next($state, pg_update_backup_file_batch());

        if ($unit['kind'] === 'done') {
            break;
        }

        if (($seconds > 0) && ((microtime(true) - $started) >= $seconds)) {
            $result['ok'] = true;
            $result['run'] = $run;
            $result['progress'] = pg_update_backup_progress_text($state);
            return $result;
        }

        if (($unit['kind'] === 'table') || ($unit['kind'] === 'objects')) {
            try {
                pg_update_backup_dump_unit($work . '/sql/' . (($unit['kind'] === 'table') ? $unit['index'] : 'objects') . '.sql', ($unit['kind'] === 'table') ? $unit['table'] : '', $state['tables']);
            } catch (\Throwable $e) {
                return $fail($e->getMessage());
            }
        } elseif ($unit['kind'] === 'files') {
            $zip = new ZipArchive();

            if ($zip->open($work . '/software.zip', ZipArchive::CREATE) !== true) {
                return $fail(lang(array('string' => 'The archive {var:1} could not be written.', 'vars' => array('software.zip'))));
            }

            for ($i = $unit['from']; $i < $unit['to']; $i++) {
                // Checked at the start too; a file that turned unreadable
                // since would be left out of a rollback without a word.
                if (!is_readable($root . '/' . $state['sources'][$i]) || !$zip->addFile($root . '/' . $state['sources'][$i], $state['sources'][$i])) {
                    @$zip->close();
                    return $fail(lang(array('string' => 'These files cannot be read by the web server, so they cannot be backed up: {var:1}', 'vars' => array($state['sources'][$i]))));
                }
            }

            // A failed close() also raises a warning; the return value is what counts.
            if (!@$zip->close()) {
                return $fail(lang(array('string' => 'The archive {var:1} could not be written.', 'vars' => array('software.zip'))));
            }
        } else {
            $packed = pg_update_backup_pack($work, $state);

            if ($packed !== '') {
                return $fail($packed);
            }
        }

        $state = pg_update_backup_state_advance($state, $unit);

        if (@file_put_contents($work . '/state.json', json_encode($state), LOCK_EX) === false) {
            return $fail(lang(array('string' => '{var:1} could not be written to disk.', 'vars' => array('state.json'))));
        }
    }

    pg_backup_delete_tree($work);

    $directory = pg_backup_directory();
    $records = pg_update_backup_records();

    $records[$state['name']] = array(
        'sha256'  => (string) hash_file('sha256', $directory . '/' . $state['name']),
        'version' => $state['version'],
        'build'   => pg_update_build_read()['build'],
        'created' => $state['created'],
        'files'   => count($state['sources']),
        'added'   => count($state['added']),
        'package' => $state['package_hash'],
        'replaced' => 0,
    );

    // Without its record the archive can still be restored as a database
    // backup, but never rolled back to; an update that cannot be undone is
    // not what the operator asked for.
    if (!pg_update_backup_records_write($records)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/backup_full_disk.php');
        pg_backup_full_disk_look(PG_FUNCTIONS_DIR . '/data');
        @unlink($directory . '/' . $state['name']);
        return pg_update_backup_failed($result, $state['sources'], lang(array('string' => '{var:1} could not be written to disk.', 'vars' => array('data/update_backups.json'))));
    }

    foreach (pg_update_backup_prune(3, $state['name']) as $old) {
        log_activity(lang(array('string' => 'Old backup taken before an update {var:1} was deleted.', 'vars' => array($old))), 'SYSTEM');
    }

    $result['ok'] = true;
    $result['done'] = true;
    $result['name'] = $state['name'];
    $result['size'] = (float) @filesize($directory . '/' . $state['name']);
    $result['files'] = count($state['sources']);
    $result['added'] = count($state['added']);

    return $result;
}

/**
 * The files of the running version that a package does not carry, under the
 * package's names: the new version retired them. The update leaves them on
 * the disk, but the Clean Up tool deletes them, so the backup keeps them or
 * a rollback after it would put back files that require missing ones. Pure.
 *
 * @param array $entries   entry names of the package
 * @param array $reference path below the software folder => hash, the files
 *                         of the integrity reference
 * @return array entry names
 */
function pg_update_backup_retired(array $entries, array $reference)
{
    $carried = array_fill_keys($entries, true);
    $retired = array();

    foreach (array_keys($reference) as $path) {
        $entry = pg_update_safe_entry('pinegrap/' . $path);

        if (($entry !== '') && !isset($carried[$entry])) {
            $retired[] = $entry;
        }
    }

    return $retired;
}

/**
 * The first call of a backup: clears what earlier calls left, reuses the
 * archive of a retry, or lists what to save and writes the starting state.
 *
 * @param string $package
 * @return array array('ok' => bool, 'error' => string, 'run' => string[,
 *               'reused' => true, 'name', 'size', 'files', 'added'])
 */
function pg_update_backup_begin($package)
{
    $result = array('ok' => false, 'error' => '', 'run' => '');

    // A working folder is left behind only by a request the server stopped:
    // nothing ever goes on from one started before this try.
    foreach (pg_update_backup_work_folders() as $path) {
        pg_backup_delete_tree($path);
    }

    $listed = pg_update_package_entries($package);

    if (!$listed['ok']) {
        $result['error'] = $listed['error'];
        return $result;
    }

    $now = time();
    $package_hash = (string) @hash_file('sha256', $package);

    // A retry after a replace that failed part-way uses the archive taken
    // before the first try again (pg_update_backup_reusable()).
    $recorded_all = pg_update_backup_records();

    foreach ($recorded_all as $recorded_name => $recorded) {
        if (!is_file(pg_backup_directory() . '/' . $recorded_name)) {
            unset($recorded_all[$recorded_name]);
        }
    }

    $recorded_name = pg_update_backup_reusable($recorded_all, (string) VERSION, $package_hash, $now);

    if ($recorded_name !== '') {
        return array(
            'ok'     => true,
            'error'  => '',
            'run'    => '',
            'reused' => true,
            'name'   => $recorded_name,
            'size'   => (float) @filesize(pg_backup_directory() . '/' . $recorded_name),
            'files'  => $recorded_all[$recorded_name]['files'],
            'added'  => $recorded_all[$recorded_name]['added'],
        );
    }

    $root = dirname(PG_FUNCTIONS_DIR);
    $sources = array();
    $added = array();
    $unreadable = array();

    foreach ($listed['entries'] as $entry) {

        $path = $root . '/' . $entry;

        if (is_file($path)) {
            if (!is_readable($path)) {
                $unreadable[] = $entry;
            }
            $sources[] = $entry;
        } elseif (!file_exists($path)) {
            $added[] = $entry;
        }
    }

    // The release tree the integrity check keeps, when it is this build's.
    $build = pg_update_build_read();
    $reference = json_decode((string) @file_get_contents(PG_FUNCTIONS_DIR . '/data/temp/hash_reference_github.json'), true);

    if (pg_integrity_reference_current($reference, (string) VERSION, $build['git_ref'])) {
        foreach (pg_update_backup_retired($listed['entries'], $reference['files']) as $entry) {
            if (is_file($root . '/' . $entry) && is_readable($root . '/' . $entry)) {
                $sources[] = $entry;
            }
        }
    }

    // The archive writer would skip a file it cannot read, which would leave
    // that file out of a rollback without a word.
    if ($unreadable) {
        $result['error'] = lang(array(
            'string' => 'These files cannot be read by the web server, so they cannot be backed up: {var:1}',
            'vars'   => array(implode(', ', array_slice($unreadable, 0, 10)) . ((count($unreadable) > 10) ? ', …' : '')),
        ));
        return $result;
    }

    // The tables in the order one dump of the whole database writes them,
    // without the ones it leaves out.
    $tables = array();

    foreach (db_items("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'") as $row) {
        $table = (string) reset($row);

        if (!in_array($table, pg_backup_skipped_tables(), true)) {
            $tables[] = $table;
        }
    }

    $run = date('YmdHis', $now) . '_' . substr(md5(uniqid('', true)), 0, 8);
    $work = PG_FUNCTIONS_DIR . '/data/temp/update_backup_' . $run;

    if (!@mkdir($work . '/sql', 0755, true)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/backup_full_disk.php');
        pg_backup_full_disk_look(dirname($work));
        pg_backup_delete_tree($work);
        return pg_update_backup_failed($result, $sources, lang(array('string' => 'The folder {var:1} could not be created.', 'vars' => array('data/temp/' . basename($work)))));
    }

    $state = pg_update_backup_state_start((string) VERSION, $now, basename((string) $package), $package_hash, $tables, $sources, $added);

    if (@file_put_contents($work . '/state.json', json_encode($state), LOCK_EX) === false) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/backup_full_disk.php');
        pg_backup_full_disk_look($work);
        pg_backup_delete_tree($work);
        return pg_update_backup_failed($result, $sources, lang(array('string' => '{var:1} could not be written to disk.', 'vars' => array('state.json'))));
    }

    $result['ok'] = true;
    $result['run'] = $run;

    return $result;
}

/**
 * The last unit of a backup: sql.sql from its parts, manifest.json, the
 * archive of the three, moved into the backup folder.
 *
 * @param string $work
 * @param array  $state
 * @return string '' when done, else the error
 */
function pg_update_backup_pack($work, array $state)
{
    if (!pg_update_backup_join_dump($work, count($state['tables']))) {
        return lang(array('string' => '{var:1} could not be written to disk.', 'vars' => array('sql.sql')));
    }

    $manifest = pg_update_backup_manifest($state['version'], $state['created'], $state['package'], count($state['sources']), $state['added'], pg_update_build_read());

    if (@file_put_contents($work . '/manifest.json', json_encode($manifest, JSON_PRETTY_PRINT)) === false) {
        return lang(array('string' => '{var:1} could not be written to disk.', 'vars' => array('manifest.json')));
    }

    $name = $state['name'];
    $archive = $work . '/' . $name;

    $packed = is_file($work . '/software.zip') && pg_backup_zip_create($archive, array(
        array('path' => $work . '/sql.sql', 'local' => 'sql.sql'),
        array('path' => $work . '/software.zip', 'local' => 'software.zip'),
        array('path' => $work . '/manifest.json', 'local' => 'manifest.json'),
    ));

    $directory = pg_backup_directory();

    if (!is_dir($directory)) {
        @mkdir($directory, 0777, true);
    }

    if (!$packed || !pg_backup_move_in($archive, $directory . '/' . $name)) {
        return lang(array('string' => 'The archive {var:1} could not be written.', 'vars' => array($name)));
    }

    return '';
}

/**
 * Whether an archive is the one taken before an update that set
 * config.version back so a version's steps run again, and stopped there: a
 * reinstall of the running version (the archive's version is the code's), or
 * a later version over a beta build (the archive holds that build, older than
 * the code). config.version is then the versions.php entry before the
 * archive's version, where pg_vendor_update_record_build() set it.
 *
 * @param mixed      $database_version config.version
 * @param string     $files_version    the archive's version
 * @param string     $code_version     pg_code_version()
 * @param array|null $versions         pg_upgrade_versions_list() when null
 * @param string     $files_build      the beta build the archive holds, '' for none
 * @return bool
 */
function pg_update_rollback_same_version($database_version, $files_version, $code_version, $versions = null, $files_build = '')
{
    if (!is_string($database_version) || ($database_version === '') || ((string) $code_version === '')
        || (((string) $files_version !== (string) $code_version)
            && (((string) $files_build === '') || version_compare((string) $files_version, (string) $code_version, '>')))) {
        return false;
    }

    return pg_upgrade_previous_version((string) $files_version, $versions) === $database_version;
}

/**
 * Whether a rollback writes the version of the files it put back into
 * config.version: when the database names a later version (an upgrade that
 * stopped part-way leaves the database between the old files and the new
 * ones, and the old code would then run under a later number), or when the
 * archive was taken before an update that set config.version back and stopped
 * (pg_update_rollback_same_version()): the files are that version's again and
 * the database had run its steps before the update.
 *
 * @param mixed      $database_version config.version, read from the table
 * @param string     $files_version    the archive's version
 * @param string     $code_version     pg_code_version(); '' for none
 * @param array|null $versions         pg_upgrade_versions_list() when null
 * @param string     $files_build      the beta build the archive holds, '' for none
 * @return bool
 */
function pg_update_rollback_version_reset($database_version, $files_version, $code_version = '', $versions = null, $files_build = '')
{
    if (!is_string($database_version) || (preg_match('/^\d{4}(\.\d+)*$/', $database_version) !== 1)) {
        return false;
    }

    return version_compare($database_version, (string) $files_version, '>')
        || pg_update_rollback_same_version($database_version, $files_version, $code_version, $versions, $files_build);
}

/**
 * Put back the software files of an archive taken before an update.
 *
 * Only an archive this site recorded, unchanged since (SHA-256), is used:
 * copied into a private working folder first, and only that copy is hashed
 * and read. Its software.zip is copied out and checked against the archive's
 * own checksum,
 * then written over the software with the update's verified extraction; the
 * files the update added are deleted, the bytecode cache and the caches that
 * remember the old files are cleared, and config.version is set to the
 * version of the files when the database says a later one, or after a
 * reinstall of the running version whose rerun stopped
 * (pg_update_rollback_version_reset()).
 *
 * With 'seconds' in $options it works in calls, the way pg_extract_archive()
 * does: a part of the copy, the hash and software.zip are units of their own,
 * then the extraction goes on with its own run. The state is state.json in
 * the working folder, signed with the person's key.
 *
 * @param string $name    the archive's name in the backup folder
 * @param array  $options 'seconds', 'run' (an earlier call's) and 'key', as in
 *                        pg_extract_archive()
 * @return array array('ok' => bool, 'message' => string, 'version' => string,
 *               'restored' => int, 'removed' => int, 'done' => bool,
 *               'run' => string, 'wait' => int, 'progress' => string)
 */
function pg_update_rollback($name, array $options = array())
{
    $result = array('ok' => false, 'message' => '', 'version' => '', 'restored' => 0, 'removed' => 0, 'done' => false, 'run' => '', 'wait' => 0, 'progress' => '');
    $started = microtime(true);
    $seconds = isset($options['seconds']) ? (float) $options['seconds'] : 0;
    $run = isset($options['run']) ? $options['run'] : '';
    $key = (isset($options['key']) && ((string) $options['key'] !== '')) ? (string) $options['key'] : bin2hex(random_bytes(16));

    if (!pg_update_backup_is_name($name)) {
        $result['message'] = lang('That backup cannot be used.');
        return $result;
    }

    $path = pg_backup_directory() . '/' . $name;
    $records = pg_update_backup_records();

    if (!is_file($path)) {
        $result['message'] = lang('That backup is not in the backup folder any more.');
        return $result;
    }

    if (!isset($records[$name])) {
        $result['message'] = lang('This archive was not made by an update on this site, so it is not used to replace the software files. It can still be restored as a database backup on the installation screen.');
        return $result;
    }

    if (!class_exists('ZipArchive')) {
        $result['message'] = lang('The ZipArchive extension of PHP is not available on this server.');
        return $result;
    }

    if ($run === '') {
        $run = date('YmdHis') . '_' . substr(bin2hex(random_bytes(4)), 0, 8);
        $work = PG_FUNCTIONS_DIR . '/data/temp/rollback_' . $run;

        if (!@mkdir($work, 0755, true)) {
            $result['message'] = lang(array('string' => 'The folder {var:1} could not be created.', 'vars' => array('data/temp/' . basename($work))));
            return $result;
        }

        // The running code's version is read before its versions.php may be
        // replaced.
        $state = array('format' => 1, 'run' => $run, 'name' => $name, 'phase' => 'copy', 'copied' => 0, 'files_run' => '', 'code_version' => pg_code_version(), 'manifest' => null, 'files_sha256' => '');
        $begun = true;
    } else {
        $work = PG_FUNCTIONS_DIR . '/data/temp/rollback_' . pg_update_backup_run_id($run);
        $state = (pg_update_backup_run_id($run) !== '') ? pg_update_state_read($work . '/state.json', $key) : null;

        if (!is_array($state) || !isset($state['format'], $state['run'], $state['name'], $state['phase']) || ($state['format'] !== 1) || ($state['run'] !== $run) || ($state['name'] !== $name)) {
            $result['message'] = lang('The rollback was stopped and cannot go on. Start it again.');
            return $result;
        }

        $begun = false;
    }

    $fail = function ($message) use (&$result, $work) {
        pg_backup_delete_tree($work);
        $result['message'] = (string) $message;
        return $result;
    };

    // Copied into the private working folder first, and only the copy is
    // hashed and read. A manager may write into the backup folder, so the
    // file there could be replaced between a check of it and a read of it,
    // and the entries would then come from an archive nobody checked.
    $archive = $work . '/' . $name;
    $units = 0;

    $pending = function ($progress, $wait = 0) use (&$result, $run) {
        return array_merge($result, array('ok' => true, 'run' => $run, 'progress' => $progress, 'wait' => $wait));
    };

    while (true) {

        if (!pg_update_state_write($work . '/state.json', $state, $key)) {
            return $fail(lang(array('string' => '{var:1} could not be written to disk.', 'vars' => array('state.json'))));
        }

        // The first call answers at once with the id to go on with.
        if (($seconds > 0) && ($begun || (($units > 0) && ((microtime(true) - $started) >= $seconds)))) {
            return $pending(lang('Reading the backup...'));
        }

        if ($state['phase'] === 'copy') {
            $copied = pg_update_rollback_copy_part($path, $archive, $state['copied'], 67108864);

            if ($copied === false) {
                return $fail(lang(array('string' => '{var:1} could not be written to disk.', 'vars' => array('data/temp/' . basename($work) . '/' . $name))));
            }

            $state['phase'] = ($copied - $state['copied'] < 67108864) ? 'hash' : 'copy';
            $state['copied'] = $copied;
        } elseif ($state['phase'] === 'hash') {
            if (!hash_equals($records[$name]['sha256'], (string) @hash_file('sha256', $archive))) {
                return $fail(lang('The archive has changed since the update made it, so it is not used to replace the software files.'));
            }

            $state['phase'] = 'open';
        } elseif ($state['phase'] === 'open') {
            $zip = new ZipArchive();

            if ($zip->open($archive) !== true) {
                return $fail(lang('The archive could not be opened. It might be damaged.'));
            }

            $manifest = json_decode((string) $zip->getFromName('manifest.json'), true);
            $index = $zip->locateName('software.zip');

            if (!is_array($manifest) || !isset($manifest['version']) || (preg_match('/^\d{4}(\.\d+)*$/', (string) $manifest['version']) !== 1) || ($index === false)) {
                $zip->close();
                return $fail(lang('The archive is not a backup taken before an update.'));
            }

            $copied = pg_restore_archive_copy($zip, $index, $work . '/software.zip');

            $zip->close();

            if ($copied !== '') {
                return $fail($copied);
            }

            @unlink($archive);
            $state['manifest'] = $manifest;
            $state['files_sha256'] = (string) @hash_file('sha256', $work . '/software.zip');
            $state['phase'] = 'files';
        } else {
            break;
        }

        $units++;
    }

    $manifest = $state['manifest'];
    $root = dirname(PG_FUNCTIONS_DIR);
    $code_version = $state['code_version'];

    // Each call marks it again, so a slow run does not outlive its mark.
    pg_update_replacing_mark();

    // The update's states walked back: entry points first, so the old
    // init.php is in place before the files it no longer requires go.
    $extract = pg_extract_archive($work . '/software.zip', $root . '/', array(
        'reverse' => true,
        'seconds' => $seconds,
        'run'     => $state['files_run'],
        'key'     => $key,
        'sha256'  => $state['files_sha256'],
        'work'    => basename($work),
        'keep'    => true,
    ));

    if (!$extract['ok']) {
        pg_backup_delete_tree($work);

        // A run refused because of another one leaves the other one's mark.
        if (empty($extract['busy'])) {
            pg_update_replacing_clear();
        }

        log_activity(lang(array('string' => 'software rollback extraction failed: {var:1}', 'vars' => array($extract['message']))), isset($_SESSION['sessionusername']) ? $_SESSION['sessionusername'] : 'SYSTEM');
        $result['message'] = $extract['message'];
        return $result;
    }

    if (!$extract['done']) {
        $state['files_run'] = $extract['run'];

        if (!pg_update_state_write($work . '/state.json', $state, $key)) {
            return $fail(lang(array('string' => '{var:1} could not be written to disk.', 'vars' => array('state.json'))));
        }

        return $pending($extract['progress'], $extract['wait']);
    }

    $result['restored'] = count($extract['files']);

    // The files the update brought that the version rolled back to did not
    // have. Only names the archive recorded, made safe, under the web root.
    // Deleted after every restored file is in place, in the update's order
    // walked back (pg_update_rollback_delete_order()): an added file another
    // added file requires goes last, never before the file requiring it.
    $added_entries = array();

    foreach ((isset($manifest['added']) && is_array($manifest['added'])) ? $manifest['added'] : array() as $added) {
        $entry = pg_update_safe_entry($added);

        if ($entry !== '') {
            $added_entries[] = $entry;
        }
    }

    foreach (pg_update_rollback_delete_order($added_entries) as $entry) {
        if (is_file($root . '/' . $entry) && @unlink($root . '/' . $entry)) {
            $result['removed']++;
        }
    }

    $opcache = pg_update_clear_opcache($extract['files']);

    if (!$opcache['cleared'] && ($opcache['running'] === true)) {
        log_activity(lang('software rollback: the bytecode cache could not be cleared - run Purge Cache if the rollback does not take effect'), 'SYSTEM');
    }

    foreach (array('system_status_cache.json', 'hash_reference_state.json') as $cache) {
        if (file_exists(PG_FUNCTIONS_DIR . '/data/temp/' . $cache)) {
            @unlink(PG_FUNCTIONS_DIR . '/data/temp/' . $cache);
        }
    }

    if (function_exists('pg_schema_cache_clear')) {
        pg_schema_cache_clear();
    }

    $result['version'] = (string) $manifest['version'];

    // The files are the old version's now; the database is told so, or the
    // next update would think the old version's steps already ran. The
    // schema keeps what the newer steps added, which the older code ignores;
    // the next update runs those steps again, and each one asks before it
    // changes anything. The value is read from the table: the installer,
    // where a rollback after a failed upgrade runs, defines VERSION as true.
    // After a reinstall of the running version whose rerun stopped, the
    // database is one entry behind and gets the archive's version back.
    if (pg_update_rollback_version_reset((string) db_value("SELECT version FROM config LIMIT 1"), $result['version'], $code_version, null, isset($manifest['build']) ? (string) $manifest['build'] : '')) {
        db("UPDATE config SET version = '" . e($result['version']) . "'");
    }

    // The update turned the update notice off. The version left behind is on
    // offer again, so the next check asks at once.
    db("UPDATE config SET last_software_update_check_timestamp = 0");

    // The build the files belong to, or none for a stable install.
    pg_update_build_restore($manifest);
    pg_update_replacing_clear();

    $result['ok'] = true;
    $result['done'] = true;
    $result['message'] = lang(array(
        'string' => 'The software files of {var:1} are back ({var:2} files written, {var:3} files of the update removed).',
        'vars'   => array($result['version'], $result['restored'], $result['removed']),
    ));

    // Last: a call killed before this goes on, and does the rest again.
    pg_extract_archive_end($extract, $result['message']);
    pg_backup_delete_tree($work);

    return $result;
}

/**
 * Copies the next part of a file, so a big archive is copied over several
 * calls.
 *
 * @param string $source
 * @param string $target
 * @param int    $from   the bytes copied before; anything after them in the
 *                       target is written again
 * @param int    $length the most to copy
 * @return int|false the bytes copied so far, false when one could not be read
 *                   or written
 */
function pg_update_rollback_copy_part($source, $target, $from, $length)
{
    $in = @fopen($source, 'rb');
    $out = ($in !== false) ? @fopen($target, 'cb') : false;
    $ok = ($out !== false) && (@fseek($in, $from) === 0) && @ftruncate($out, $from) && (@fseek($out, $from) === 0);
    $size = ($in !== false) ? (int) fstat($in)['size'] : 0;
    $expected = max(0, min((int) $length, $size - (int) $from));

    // A short copy is what a full disk gives, not false.
    $ok = $ok && (($expected === 0) || (@stream_copy_to_stream($in, $out, $expected) === $expected));

    if ($in !== false) {
        fclose($in);
    }

    if (($out !== false) && !@fclose($out)) {
        $ok = false;
    }

    return $ok ? ((int) $from + $expected) : false;
}
