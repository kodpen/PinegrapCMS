<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The package download of Software Updater and Repair Software, a part a
 * request: each call asks the update server for what is still missing (HTTP
 * Range) for some seconds and writes it behind what is on disk, so no request
 * runs long enough for the web server in front of PHP to end it. An update
 * server that gives no parts is asked for the whole package in one request.
 *
 * Loaded by the software_update panel action, not by functions.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// Calls in a row that may stand still before the download ends, and the
// seconds the screen waits before the next one.
const PG_UPDATE_DOWNLOAD_TRIES = 3;
const PG_UPDATE_DOWNLOAD_WAIT = 5;

/**
 * How long one call fetches. Short, so that the bar moves and a web server
 * that gives a request 30 seconds is enough.
 *
 * @return int
 */
function pg_vendor_update_download_seconds()
{
    return 10;
}

/**
 * The run id of a pin's download: the 16 hex of its package's name.
 *
 * @param array $pin
 * @return string
 */
function pg_vendor_update_download_run($pin)
{
    return isset($pin['package_file']) ? substr((string) $pin['package_file'], strlen('vendor_update_'), 16) : '';
}

/**
 * The session's pin after a check: the one it has, with what is on disk of
 * its package, when the check offered the same release again and the download
 * can go on; else the new one under a name of its own, and the package of the
 * one it had is deleted. Packages a day old go too: nobody goes on with them.
 *
 * @param array       $pin    pg_vendor_release_offer()'s
 * @param mixed       $old    the session's pin until now
 * @param string|null $folder data/temp when null
 * @return array
 */
function pg_vendor_update_download_pin($pin, $old, $folder = null)
{
    $folder = ($folder === null) ? PG_FUNCTIONS_DIR . '/data/temp' : $folder;
    $file = (is_array($old) && isset($old['package_file']) && (pg_vendor_update_package_path($old['package_file']) !== '')) ? $old['package_file'] : '';
    $path = $folder . '/' . $file;

    if (($file !== '') && is_file($path)) {
        $state = (isset($old['download']) && is_array($old['download'])) ? $old['download'] : array();
        $mode = isset($state['mode']) ? $state['mode'] : '';
        $handle = @fopen($path, 'r+b');
        $busy = ($handle !== false) && !pg_vendor_update_download_lock($handle);

        if ($handle !== false) {
            fclose($handle);
        }

        // One request cannot be gone on with, only waited for.
        if ((array_intersect_key($old, $pin) === $pin) && ($busy || !empty($state['done']) || ($mode === 'parts'))) {
            if ($state) {
                $old['download']['idle'] = 0;
            }

            return $old;
        }

        @unlink($path);
    }

    foreach ((array) @scandir($folder) as $name) {
        if ((pg_vendor_update_package_path($name) !== '') && ((time() - (int) @filemtime($folder . '/' . $name)) > 86400)) {
            @unlink($folder . '/' . $name);
        }
    }

    return $pin + array('package_file' => 'vendor_update_' . bin2hex(random_bytes(8)) . '.zip');
}

/**
 * Takes the package file for one call. A server that cannot lock files takes
 * it always.
 *
 * @param resource $handle
 * @return bool false while another call writes it
 */
function pg_vendor_update_download_lock($handle)
{
    $held = 0;

    return flock($handle, LOCK_EX | LOCK_NB, $held) || !$held;
}

/**
 * What an answer's header block says of a part: where it begins, how long the
 * whole is, and what tells this package from another at the same address, its
 * strong ETag or else its Last-Modified. A weak ETag tells nothing about the
 * bytes (If-Range refuses it).
 *
 * @param string $headers
 * @return array from and total (-1 when not told), validator ('' for none)
 */
function pg_vendor_update_part_read($headers)
{
    $found = array('from' => -1, 'total' => -1, 'validator' => '');
    $headers = (string) $headers;

    if (preg_match('/^Content-Range:[ \t]*bytes[ \t]+(\d{1,15})-\d{1,15}\/(\d{1,15})[ \t]*\r?$/mi', $headers, $match) === 1) {
        $found['from'] = (int) $match[1];
        $found['total'] = (int) $match[2];
    }

    if ((preg_match('/^ETag:[ \t]*("[\x21\x23-\x7e]{1,300}")[ \t]*\r?$/mi', $headers, $match) === 1)
        || (preg_match('/^Last-Modified:[ \t]*([A-Za-z0-9:, ]{1,60}?)[ \t]*\r?$/mi', $headers, $match) === 1)) {
        $found['validator'] = $match[1];
    }

    return $found;
}

/**
 * Whether an answer is the part asked for, of the package the first part
 * belongs to.
 *
 * @param int    $status
 * @param string $headers
 * @param int    $from
 * @param int    $size      the pinned size
 * @param string $validator pg_vendor_update_part_read()'s of the first part
 * @return bool
 */
function pg_vendor_update_part_fits($status, $headers, $from, $size, $validator)
{
    $part = pg_vendor_update_part_read($headers);

    // An answer to If-Range may leave Last-Modified out, never the ETag.
    $same = ($part['validator'] === $validator) || (($part['validator'] === '') && ($validator !== '') && ($validator[0] !== '"'));

    return ((int) $status === 206) && ($part['from'] === (int) $from) && ($part['total'] === (int) $size) && $same;
}

/**
 * One call of the download step of a pinned release: first the manifest and
 * its signature and one byte of the package, which tells whether the update
 * server gives parts; then a part a call into data/temp/<package_file>; the
 * checks of the whole file once it is complete. Each is fetched only when
 * every check before it has passed.
 *
 * @param array $pin   the check step's pin
 * @param array $state what the last call answered as state, array() at first:
 *                     observed (pg_vendor_update_steps()), mode ('' until the
 *                     first byte came, 'parts' or 'whole'), validator, idle
 *                     (calls in a row without progress), began (the one
 *                     request was started before), done
 * @param array $with  for tests: fetch, site, keys, path, seconds
 * @return array ok, done, busy (another call still writes the file), state,
 *               part (0 to 1), wait (seconds), whole (the next call is the one
 *               request), message, log (the activity log line, '' for none);
 *               done: pin; not ok: reason (a refusal of
 *               pg_vendor_update_steps(), or download_failed: cURL failed, the
 *               body came short or the disk took less), keep (the part stays
 *               for the next try), security (the log line is a security event)
 */
function pg_vendor_update_download($pin, $state = array(), $with = array())
{
    $fetch = isset($with['fetch']) ? $with['fetch'] : 'pg_vendor_api_request';
    $site = isset($with['site']) ? $with['site'] : pg_vendor_update_site();
    $keys = isset($with['keys']) ? $with['keys'] : pg_vendor_release_keys();
    $path = isset($with['path']) ? $with['path'] : pg_vendor_update_package_path(isset($pin['package_file']) ? $pin['package_file'] : null);
    $seconds = isset($with['seconds']) ? $with['seconds'] : pg_vendor_update_download_seconds();
    $size = (int) $pin['size'];
    $state = (is_array($state) ? $state : array()) + array('observed' => array(), 'mode' => '', 'validator' => '', 'idle' => 0);
    $received = 0;

    // An answer that never left this server lacks what cURL would tell.
    $ask = function ($options) use ($fetch, $pin) {
        return $fetch('GET', $pin['package_url'], $options + array('json' => false))
            + array('answer_status' => 0, 'headers' => '', 'received' => 0, 'declined' => false, 'capped' => false, 'write_failed' => false);
    };

    $failed = function ($message, $log, $keep = false) use (&$state) {
        return array('ok' => false, 'reason' => 'download_failed', 'message' => $message, 'log' => $log, 'security' => false, 'keep' => $keep, 'state' => $state);
    };

    $refused = function ($result, $http_status = null) use ($pin, &$state) {
        $security = pg_vendor_update_security_event($result['reason']);

        return array(
            'ok'       => false,
            'reason'   => $result['reason'],
            'message'  => pg_vendor_update_refusal_message($result['reason'], $http_status),
            'log'      => 'software update ' . $pin['version'] . ($security ? ' refused as a security event' : ' refused') . ' at the ' . $result['stopped_at'] . ' check: ' . $result['reason']
                . (($http_status !== null) ? ' (HTTP ' . (int) $http_status . ')' : '') . '.',
            'security' => $security,
            'keep'     => false,
            'state'    => $state,
        );
    };

    $fetch_failed = function ($answer) use ($failed) {
        return $failed(
            lang(array('string' => 'Error while get files from the update server.{var:1}', 'vars' => array(pg_curl_tls_hint($answer['errno'], true)))),
            'software update download could not communicate with the update server. cURL Error Number: ' . $answer['errno'] . '. cURL Error Message: ' . $answer['error'] . '.'
        );
    };

    // A body that ended early is a download cut short, not another package.
    $cut_short = function ($received, $why, $keep = false) use ($failed, $size) {
        return $failed(
            lang(array('string' => 'The download was cut short ({var:1} of {var:2} bytes). Please try again.', 'vars' => array($received, $size)))
                . ($keep ? ' ' . lang('What was done is kept: press the button again and it goes on where it stopped.') : '') . ' ' . pg_update_by_hand_text(),
            'software update download was truncated: ' . $received . ' of ' . $size . ' bytes.' . $why,
            $keep
        );
    };

    $go_on = function ($wait = 0, $said = '', $log = '', $busy = false) use (&$state, &$received, $size) {
        return array(
            'ok'      => true,
            'done'    => false,
            'busy'    => $busy,
            'state'   => $state,
            'part'    => ($size > 0) ? min(1, $received / $size) : 0,
            'wait'    => $wait,
            'whole'   => ($state['mode'] === 'whole') && !$busy,
            'message' => lang(array('string' => 'Downloaded {var:1} of {var:2}, {var:3} left.', 'vars' => array(
                convert_bytes_to_string($received, 1), convert_bytes_to_string($size, 1), convert_bytes_to_string(max(0, $size - $received), 1),
            ))) . $said,
            'log'     => $log,
        );
    };

    // Nothing of the parts is used: the next call empties the file.
    $in_one = function ($why) use (&$state, &$received, $go_on) {
        $state['mode'] = 'whole';
        $received = 0;

        return $go_on(0, ' ' . lang('The update server sends the package in one piece, which takes several minutes on a slow connection. Keep this page open.'),
            'software update download goes on in one request: ' . $why . '.');
    };

    $handle = (($path === '') || is_link($path)) ? false : @fopen($path, 'c+b');

    if ($handle === false) {
        return $failed(lang('Could not create the update file. Check write permission for the software directory.'), '');
    }

    if (function_exists('chmod')) {
        @chmod($path, 0600);
    }
    fseek($handle, 0, SEEK_END);
    $received = (int) ftell($handle);

    // A call whose screen or gateway is gone still writes.
    if (!pg_vendor_update_download_lock($handle)) {
        fclose($handle);

        return $go_on(PG_UPDATE_DOWNLOAD_WAIT, '', '', true);
    }

    // Read again under the lock: the call before may have written meanwhile.
    fseek($handle, 0, SEEK_END);
    $received = (int) ftell($handle);

    if (!empty($state['done'])) {
        if ($received === $size) {
            return array('ok' => true, 'done' => true, 'busy' => false, 'state' => $state, 'message' => '', 'log' => '', 'pin' => $pin);
        }

        $state = array('observed' => array(), 'mode' => '', 'validator' => '', 'idle' => 0);
    }

    // No progress: some tries more, then the reason.
    $stands = function ($wait, $give_up) use (&$state, $go_on) {
        $state['idle']++;

        if ($state['idle'] < PG_UPDATE_DOWNLOAD_TRIES) {
            return $go_on($wait, ' ' . lang('Trying again...'));
        }

        $state['idle'] = 0;

        return $give_up();
    };

    // An update server in trouble for a moment, not one without the package.
    $passing = function ($status) {
        return in_array((int) $status, array(429, 500, 502, 503, 504), true);
    };

    if ($state['mode'] === '') {
        if (!$state['observed']) {
            $result = pg_vendor_update_steps($pin, $site, $keys, array());

            if ($result['outcome'] === 'refuse') {
                return $refused($result);
            }

            $manifest = pg_vendor_update_file_answer($fetch('GET', $pin['manifest_url'], array('cap' => 65536)));

            if ($manifest['status'] === 0) {
                return $fetch_failed($manifest);
            }

            // Two signatures: the SLH-DSA one alone is 21,632 base64 characters.
            $signature = pg_vendor_update_file_answer($fetch('GET', $pin['signature_url'], array('json' => false, 'cap' => 32768)));

            if ($signature['status'] === 0) {
                return $fetch_failed($signature);
            }

            // A manifest or signature the server did not give (not 200, or
            // empty) is refused as a download failure; no signature is
            // verified.
            $verified = (($manifest['status'] === 200) && ($signature['status'] === 200))
                ? pg_vendor_update_verify_pair($manifest['body'], $signature['body'], $keys[$pin['sig_key_id']], $site['openssl_verify_exists'])
                : array('openssl_verify_result' => null, 'slh_dsa_verify_result' => false);
            $observed = array(
                'manifest_fetch'        => array('http_status' => $manifest['status'], 'bytes' => strlen((string) $manifest['body'])),
                'signature_fetch'       => array('http_status' => $signature['status'], 'bytes' => strlen((string) $signature['body'])),
                'openssl_verify_result' => $verified['openssl_verify_result'],
                'slh_dsa_verify_result' => $verified['slh_dsa_verify_result'],
                'manifest_sha256'       => hash('sha256', $manifest['body']),
                'manifest'              => pg_vendor_manifest_read($manifest['body']),
            );

            $result = pg_vendor_update_steps($pin, $site, $keys, $observed);

            if ($result['outcome'] === 'refuse') {
                $unavailable = array('manifest_unavailable' => $manifest, 'signature_unavailable' => $signature);

                return $refused($result, isset($unavailable[$result['reason']]) ? $unavailable[$result['reason']]['status'] : null);
            }

            $state['observed'] = $observed;
        }

        // Bytes from before nothing is known of.
        ftruncate($handle, 0);
        $received = 0;

        $answer = $ask(array('headers' => array('Range: bytes=0-0'), 'cap' => 1, 'accept' => function ($status) {
            return ($status === 206);
        }));

        if (($answer['answer_status'] === 0) || ($answer['errno'] && !$answer['declined'] && !$answer['capped'])) {
            return $stands(PG_UPDATE_DOWNLOAD_WAIT, function () use ($fetch_failed, $answer) {
                $answer = $fetch_failed($answer);
                $answer['message'] .= ' ' . pg_update_by_hand_text();

                return $answer;
            });
        }

        $part = pg_vendor_update_part_read($answer['headers']);

        if (($part['validator'] !== '') && pg_vendor_update_part_fits($answer['answer_status'], $answer['headers'], 0, $size, $part['validator'])) {
            $state['mode'] = 'parts';
            $state['validator'] = $part['validator'];
            $state['idle'] = 0;

            return $go_on();
        }

        $one = function () use ($in_one, $answer) {
            return $in_one('the update server gave no part (HTTP ' . $answer['answer_status'] . ')');
        };

        return $passing($answer['answer_status']) ? $stands(PG_UPDATE_DOWNLOAD_WAIT, $one) : $one();
    }

    $capped = false;
    $observed = $state['observed'];
    // A file that came in full: every answer was the package's own address,
    // unredirected.
    $home = array(
        'url_host'    => strtolower((string) @parse_url($pin['package_url'], PHP_URL_HOST)),
        'http_status' => 200,
        'redirected'  => false,
    );

    if ($state['mode'] === 'parts') {
        if ($received > $size) {
            return $in_one('the part on disk is longer than the package');
        }

        if ($received < $size) {
            $from = $received;
            $validator = $state['validator'];

            $answer = $ask(array(
                'headers' => array('Range: bytes=' . $from . '-', 'If-Range: ' . $validator),
                'timeout' => $seconds,
                'sink'    => $handle,
                'cap'     => $size - $from,
                'accept'  => function ($status, $headers) use ($from, $size, $validator) {
                    return pg_vendor_update_part_fits($status, $headers, $from, $size, $validator);
                },
            ));

            if ($answer['write_failed']) {
                return $failed(lang('The update file could not be written completely. The disk may be full.'), '');
            }

            if ($passing($answer['answer_status'])) {
                return $stands(PG_UPDATE_DOWNLOAD_WAIT, function () use ($refused, $answer) {
                    $answer = $refused(array('stopped_at' => 'download', 'reason' => 'package_unavailable'), $answer['answer_status']);
                    $answer['message'] .= ' ' . lang('What was done is kept: press the button again and it goes on where it stopped.');
                    $answer['keep'] = true;

                    return $answer;
                });
            }

            if ($answer['declined'] || $answer['capped'] || !in_array($answer['answer_status'], array(0, 206), true)) {
                return $in_one('the next part was refused or belongs to another package (HTTP ' . $answer['answer_status'] . ')');
            }

            $received += $answer['received'];

            if ($received < $size) {
                if ($answer['received'] >= (PG_UPDATE_DOWNLOAD_STALL_BYTES * $seconds)) {
                    $state['idle'] = 0;

                    return $go_on();
                }

                // 28: the call's own time was up, so it has waited already.
                return $stands(($answer['errno'] === 28) ? 0 : PG_UPDATE_DOWNLOAD_WAIT, function () use ($cut_short, $answer, &$received) {
                    return $cut_short($received, ' cURL Error Number: ' . $answer['errno'] . '. cURL Error Message: ' . $answer['error'] . '.', true);
                });
            }
        }

        $observed['download'] = $home;
    } elseif (!empty($state['began'])) {
        // Begun before and nobody writes: the server ended that call, or it has
        // the whole file and is still checking it.
        if ($received !== $size) {
            return $cut_short($received, ' The web server ended the request.');
        }

        $observed['download'] = $home;
    } else {
        ftruncate($handle, 0);
        rewind($handle);

        // The cap stops a body longer than the pinned size, whatever
        // Content-Length says.
        $answer = $ask(array('timeout' => PG_UPDATE_DOWNLOAD_SECONDS, 'stall' => PG_UPDATE_DOWNLOAD_STALL_SECONDS, 'stall_bytes' => PG_UPDATE_DOWNLOAD_STALL_BYTES, 'sink' => $handle, 'cap' => $size));
        $capped = !empty($answer['capped']);

        if ($answer['status'] === 0) {
            if (!empty($answer['write_failed'])) {
                return $failed(lang('The update file could not be written completely. The disk may be full.'), '');
            }

            if (!$capped) {
                if (!empty($answer['received'])) {
                    return $cut_short((int) $answer['received'], ' cURL Error Number: ' . $answer['errno'] . '. cURL Error Message: ' . $answer['error'] . '.');
                }

                $answer = $fetch_failed($answer);
                $answer['message'] .= ' ' . pg_update_by_hand_text();

                return $answer;
            }
        }

        $observed['download'] = array(
            'url_host'    => $home['url_host'],
            'http_status' => $capped ? 200 : $answer['status'],
            // No redirect is followed: a 3xx is the answer itself.
            'redirected'  => ($answer['status'] >= 300) && ($answer['status'] < 400),
        );

        $result = pg_vendor_update_steps($pin, $site, $keys, $observed);

        if ($result['outcome'] === 'refuse') {
            if (pg_vendor_update_package_not_given($result, $observed['download'], $site['api_base'])) {
                return $refused(array('stopped_at' => 'download', 'reason' => 'package_unavailable'), $observed['download']['http_status']);
            }

            return $refused($result);
        }

        $received = isset($answer['received']) ? (int) $answer['received'] : 0;

        if (!$capped && ($received < $size)) {
            return $cut_short($received, '');
        }
    }

    // Closed first: Windows lets nobody else read a locked file.
    fclose($handle);

    $facts = pg_vendor_update_package_facts($path);

    if ($facts === null) {
        return $failed(lang('The update file could not be written completely. The disk may be full.'), '');
    }

    // The cap ended a body longer than the pinned size.
    if ($capped) {
        $facts['size'] = $size + 1;
    }

    $result = pg_vendor_update_steps($pin, $site, $keys, $observed + $facts);

    if ($result['outcome'] !== 'extract') {
        // Parts that do not make the package (a server that miscounts them)
        // decide nothing: the package in one piece does.
        if (($state['mode'] === 'parts') && ($result['stopped_at'] === 'package')) {
            return $in_one('the parts do not make the package');
        }

        return $refused($result);
    }

    $state = array('observed' => array(), 'mode' => $state['mode'], 'validator' => '', 'idle' => 0, 'done' => true);

    return array('ok' => true, 'done' => true, 'busy' => false, 'state' => $state, 'message' => '', 'log' => '', 'pin' => pg_vendor_update_pin_manifest($pin, $observed['manifest']));
}
