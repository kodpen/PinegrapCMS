<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The 3D drawings of the Kodpen API (/3d): a recipe, a small JSON text that
 * names things, places and colours, goes out and a picture comes back. This
 * file is the one place that calls the address: it orders a drawing, asks
 * how far it is, fetches its files, the catalogue and the pictures of its
 * things, and asks whether the licence includes 3D drawings.
 *
 * A call carries the licence key, the site's mark (a random value that names
 * nothing) and the software's version, an order the recipe beside them. The
 * site's name, a person and the words of a design are never sent, so not
 * pg_vendor_api_request(), which names the site.
 *
 * What is kept lies in data/cache/drawing_3d/ and can all be fetched again:
 * state.json (what the licence includes, the waits asked for), the
 * catalogue, the pictures of things and, for two days, each drawing's
 * answer.
 *
 * Nothing is asked while pg_drawing_3d_offered() says no, but for the status
 * itself. No call here ends the session's lock: a request that waits calls
 * session_write_close() first.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/vendor_api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/problem_report_send.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/push_broker.php');

/** The most seconds the address is left alone, however long a wait it names. */
define('PG_DRAWING_3D_HOLD', 3600);

/** The seconds it is left alone when it names no wait. */
define('PG_DRAWING_3D_PAUSE', 60);

/** The longest wait of a busy address, in seconds, that is waited out once. */
define('PG_DRAWING_3D_SOON', 10);

/** The most bytes of an answer, of the catalogue and of a file. */
define('PG_DRAWING_3D_ANSWER_BYTES', 262144);
define('PG_DRAWING_3D_CATALOGUE_BYTES', 1048576);
define('PG_DRAWING_3D_FILE_BYTES', 20971520);

/** The seconds a drawing's answer is kept here. */
define('PG_DRAWING_3D_KEEP', 172800);

// ── What is kept ─────────────────────────────────────────────────────────────

/**
 * The folder of what is kept.
 *
 * @param array $context
 * @return string
 */
function pg_drawing_3d_folder(array $context = array())
{
    return (string) ($context['path'] ?? (PG_FUNCTIONS_DIR . '/data/cache/drawing_3d'));
}

/**
 * Writes a kept file whole or not at all.
 *
 * @param string $name  below the folder
 * @param string $bytes
 * @param array  $context
 * @return bool
 */
function pg_drawing_3d_keep($name, $bytes, array $context = array())
{
    $path = pg_drawing_3d_folder($context) . '/' . $name;
    $folder = dirname($path);

    if (!is_dir($folder) && !@mkdir($folder, 0755, true) && !is_dir($folder)) {
        return false;
    }

    $temporary = $path . '.' . bin2hex(random_bytes(4)) . '.tmp';

    if (@file_put_contents($temporary, $bytes) !== strlen($bytes)) {
        @unlink($temporary);
        return false;
    }

    if (@rename($temporary, $path)) {
        return true;
    }

    @unlink($temporary);

    return false;
}

/**
 * A kept JSON file, its objects as objects: an empty {} that became [] would
 * be refused when it is sent back.
 *
 * @param string $name
 * @param array  $context
 * @return stdClass|null
 */
function pg_drawing_3d_kept_json($name, array $context = array())
{
    $path = pg_drawing_3d_folder($context) . '/' . $name;
    $data = is_file($path) ? json_decode((string) @file_get_contents($path)) : null;

    return ($data instanceof stdClass) ? $data : null;
}

/**
 * The licence key every call carries.
 *
 * @param array $context
 * @return string '' without a valid one: then nothing is called
 */
function pg_drawing_3d_key(array $context = array())
{
    return (string) ($context['key'] ?? pg_push_broker_license_key());
}

/**
 * The state for the site's licence key:
 *
 * enabled     the licence may draw; available: somebody draws now;
 * version     of the drawing service; daily {draft, final, long: {used,
 *             most}} of the licence, and site_used and site_most, this
 *             site's share, where the address told them; resets_at (time, 0
 *             unknown);
 * asked       when the status last answered; tried: when it was last asked;
 * away_until  the address is left alone; draw_until: nobody draws;
 *             busy_until: too many wait; used_until {draft, final, long}: the
 *             day's number is used up; used_site: it is the site's share;
 * fault       the last call refused for its form, as logged; fault_at;
 *             refused: the last question for the status was, and how;
 * applications  what applications have drawn: until (when that day ends),
 *             draft, final, long (drawing_3d_share.php).
 *
 * One kept for another key counts as none: it is told by a short sum of the
 * key, which the key cannot be read from. Pure.
 *
 * @param mixed  $data the decoded file, objects or arrays
 * @param string $key
 * @return array
 */
function pg_drawing_3d_state_normalize($data, $key)
{
    $data = json_decode((string) json_encode($data), true);
    $mark = ((string) $key === '') ? '' : substr(hash('sha256', 'drawing_3d|' . $key), 0, 16);
    $data = (is_array($data) && (($data['key'] ?? null) === $mark)) ? $data : array();
    $number = function ($value) {
        return is_int($value) ? max(0, $value) : 0;
    };
    $version = $data['version'] ?? null;
    $state = array(
        'key'       => $mark,
        'enabled'   => ($data['enabled'] ?? null) === true,
        'available' => ($data['available'] ?? null) === true,
        'version'   => (is_string($version) && (preg_match('/\A[0-9A-Za-z._-]{1,32}\z/', $version) === 1)) ? $version : '',
        'daily'     => array(),
    );

    foreach (array('resets_at', 'asked', 'tried', 'away_until', 'draw_until', 'busy_until', 'fault_at') as $name) {
        $state[$name] = $number($data[$name] ?? 0);
    }

    foreach (array('fault', 'refused') as $name) {
        $fault = $data[$name] ?? null;
        $state[$name] = (is_string($fault) && (preg_match('/\A[0-9]{3}(?: [a-z][a-z0-9_]{0,63})?\z/', $fault) === 1)) ? $fault : '';
    }

    foreach (array('until', 'draft', 'final', 'long') as $name) {
        $state['applications'][$name] = $number($data['applications'][$name] ?? 0);
    }

    foreach (array('draft', 'final', 'long') as $group) {
        $state['used_site'][$group] = ($data['used_site'][$group] ?? null) === true;
        $state['used_until'][$group] = $number($data['used_until'][$group] ?? 0);

        if (is_int($data['daily'][$group]['used'] ?? null) && is_int($data['daily'][$group]['most'] ?? null)) {
            $state['daily'][$group] = array('used' => $number($data['daily'][$group]['used']), 'most' => $number($data['daily'][$group]['most']));

            if (is_int($data['daily'][$group]['site_used'] ?? null) && is_int($data['daily'][$group]['site_most'] ?? null)) {
                $state['daily'][$group] += array('site_used' => $number($data['daily'][$group]['site_used']), 'site_most' => $number($data['daily'][$group]['site_most']));
            }
        }
    }

    return $state;
}

/**
 * The kept state. It asks nobody.
 *
 * @param array $context
 * @return array pg_drawing_3d_state_normalize()'s
 */
function pg_drawing_3d_state(array $context = array())
{
    return pg_drawing_3d_state_normalize(pg_drawing_3d_kept_json('state.json', $context), pg_drawing_3d_key($context));
}

/**
 * Writes some of the state's values over the kept ones.
 *
 * @param array $values
 * @param array $context
 * @return bool
 */
function pg_drawing_3d_state_set(array $values, array $context = array())
{
    return pg_drawing_3d_state_change(function ($state) use ($values) {
        foreach (array('used_until', 'used_site') as $name) {
            if (isset($values[$name])) {
                $values[$name] += $state[$name];
            }
        }

        return $values;
    }, $context);
}

/**
 * Changes the state as it stands now, one request after another, so that
 * nothing counted meanwhile is lost.
 *
 * @param callable $change  the state => the values to write, none to leave it
 * @param array    $context
 * @return bool
 */
function pg_drawing_3d_state_change($change, array $context = array())
{
    $lock = @fopen(pg_drawing_3d_folder($context) . '/state.lock', 'c');

    if ($lock) {
        flock($lock, LOCK_EX);
    }

    $state = pg_drawing_3d_state($context);
    $values = $change($state);
    $kept = !$values || pg_drawing_3d_keep('state.json', (string) json_encode($values + $state, JSON_PRETTY_PRINT) . "\n", $context);

    if ($lock) {
        fclose($lock);
    }

    return $kept;
}

/**
 * The site's mark: a random value made once and kept in the config_text row
 * drawing_3d, not in the cache folder, which may be emptied. It is derived
 * from nothing, so it names nothing.
 *
 * @param array $context mark: the value a test hands in
 * @return string 32 hex, '' when it could not be kept
 */
function pg_drawing_3d_site_mark(array $context = array())
{
    static $made = '';

    if (isset($context['mark'])) {
        return (string) $context['mark'];
    }

    if ($made !== '') {
        return $made;
    }

    $read = function ($text) {
        $row = json_decode((string) $text, true);

        return (is_array($row) && is_string($row['site'] ?? null) && (preg_match('/\A[0-9a-f]{32}\z/', $row['site']) === 1)) ? $row['site'] : '';
    };
    $text = pg_config_text('drawing_3d');
    $made = $read($text);

    if ($made === '') {
        $row = json_decode($text, true);
        $mark = bin2hex(random_bytes(16));

        if (pg_config_text_claim('drawing_3d', $text, (string) json_encode(array('site' => $mark) + (is_array($row) ? $row : array())))) {
            $made = $mark;
        } elseif (pg_schema_has('config_text')) {
            // Another request made it meanwhile.
            $made = $read(db_value("SELECT value FROM config_text WHERE name = 'drawing_3d'"));
        }
    }

    return $made;
}

// ── The day's number ─────────────────────────────────────────────────────────

/**
 * Whose number of the day is used up. When both are it is the licence's: no
 * other site of it can draw either. Pure.
 *
 * @param array  $state pg_drawing_3d_state()
 * @param string $group draft, final or long
 * @param int    $now
 * @return string licence, site or '' while drawings are left
 */
function pg_drawing_3d_used_by(array $state, $group, $now)
{
    // The numbers of a day that has ended, or whose end is not known, tell
    // nothing of today.
    $count = ($state['resets_at'] > $now) ? ($state['daily'][$group] ?? array()) : array();
    $full = function ($used, $most) use ($count) {
        return (($count[$most] ?? 0) > 0) && ($count[$used] >= $count[$most]);
    };
    $told = ($state['used_until'][$group] ?? 0) > $now;

    if ($full('used', 'most') || ($told && !$state['used_site'][$group])) {
        return 'licence';
    }

    return ($told || $full('site_used', 'site_most')) ? 'site' : '';
}

/**
 * What a person reads when the day's number is used up: the one place of the
 * sentence. Pure but for lang().
 *
 * @param string $by   licence, site or applications
 * @param string $time when it starts again, for people; '' where that is
 *                     said beside it or not known
 * @return string plain text
 */
function pg_drawing_3d_used_text($by, $time = '')
{
    $text = ($by === 'site')
        ? lang('This site\'s share of today\'s 3D drawings is used up.')
        : (($by === 'applications')
            ? lang('The share of today\'s 3D drawings that applications may make is used up.')
            : lang('Today\'s 3D drawings of the licence are used up.'));

    return $text . (($time === '') ? '' : ' ' . lang(array('string' => 'Starts again at {var:1}.', 'vars' => array($time))));
}

// ── Whether 3D is offered ────────────────────────────────────────────────────

/**
 * Whether the site may ask at all: a licence key, no demo site, and its own
 * switch not turned off (the connect_apps row drawing_3d; without one it is
 * on).
 *
 * @param array $context
 * @return bool
 */
function pg_drawing_3d_allowed(array $context = array())
{
    if ((pg_drawing_3d_key($context) === '') || ($context['demo'] ?? pg_demo())) {
        return false;
    }

    return (bool) ($context['on'] ?? ((string) db_value("SELECT enabled FROM connect_apps WHERE provider = 'drawing_3d'") !== '0'));
}

/**
 * Whether 3D drawing is offered on this site. Every screen, tool list and
 * route reads it; it asks nobody.
 *
 * @param array $context
 * @return bool
 */
function pg_drawing_3d_offered(array $context = array())
{
    return (pg_drawing_3d_key($context) !== '') && pg_drawing_3d_state($context)['enabled'] && pg_drawing_3d_allowed($context);
}

// ── One call ─────────────────────────────────────────────────────────────────

/**
 * pg_curl_run()'s options of a call. Pure.
 *
 * @param string $key     the licence key
 * @param string $mark    pg_drawing_3d_site_mark(); the status and an order
 *                        are refused without it
 * @param string $version pg_vendor_api_version()
 * @param array  $more    body (JSON), etag, timeout, most (bytes)
 * @return array
 */
function pg_drawing_3d_options($key, $mark, $version, array $more = array())
{
    $options = array(
        'headers'          => array('Accept: */*', 'Authorization: Bearer ' . $key, 'X-Pinegrap-Install: ' . $mark),
        'user_agent'       => ((string) $version !== '') ? 'Pinegrap/' . $version : 'Pinegrap',
        'timeout'          => (int) ($more['timeout'] ?? 8),
        'connect_timeout'  => 4,
        'follow'           => 0,
        'max_size'         => (int) ($more['most'] ?? PG_DRAWING_3D_ANSWER_BYTES),
        'response_headers' => true,
    );

    if (isset($more['body'])) {
        $options['body'] = (string) $more['body'];
        $options['headers'][] = 'Content-Type: application/json';
    }

    if (($more['etag'] ?? '') !== '') {
        $options['headers'][] = 'If-None-Match: ' . $more['etag'];
    }

    return $options;
}

/**
 * What an answer means. Pure.
 *
 * running, done, refused, failed, stopped: a drawing's state (a waiting one
 *         is running, one taken away or being stopped is stopped); body
 *         tells the rest.
 * ok      any other 200. same: 304, what is kept still holds.
 * off     403 drawing_off: the licence has no 3D drawings.
 * missing 404 not_found or drawing_not_found of something asked by its name.
 * used    429 quota_exceeded: the day's number is used up; body->reason says
 *         whether the licence's or the site's share of it.
 * busy    any other 429: too many drawings wait.
 * away    503, any other 404 or no answer: nothing can be drawn for now.
 * down    anything else; fault names a 400, 409, 413 or 422, which
 *         say the software built the call wrong.
 *
 * @param array $answer pg_curl_run()'s: status (0 for none), headers, body,
 *                      content_type, errno
 * @param int   $now
 * @param bool  $named  the call names a drawing or a thing the address may
 *                      not know
 * @param bool  $file   the body of a 200 is a file's bytes, not JSON
 * @param bool  $stops  the call takes a drawing away: a 200 or 202 is a yes,
 *                      whatever its body says
 * @return array result, wait (seconds, 0 for none), body (stdClass), fault
 */
function pg_drawing_3d_answer(array $answer, $now, $named = false, $file = false, $stops = false)
{
    $status = (int) ($answer['status'] ?? 0);
    $code = (string) (pg_vendor_api_problem($answer)['code'] ?? '');
    $body = $file && ($status === 200) ? null : json_decode((string) ($answer['body'] ?? ''));
    $body = ($body instanceof stdClass) ? $body : null;
    $read = function ($result, $wait = 0, $fault = '') use ($body) {
        return array('result' => $result, 'wait' => $wait, 'body' => $body ?? new stdClass(), 'fault' => $fault);
    };
    $wait = function ($none, $most) use ($answer, $now) {
        $headers = (string) ($answer['headers'] ?? '');

        return (preg_match('/^Retry-After:[ \t]*0*[1-9A-Z]/mi', $headers) === 1) ? min($most, pg_problem_report_retry_after($headers, $now)) : $none;
    };

    if (($status === 200) || ($status === 202)) {
        $states = array('waiting' => 'running', 'drawing' => 'running', 'done' => 'done', 'refused' => 'refused', 'failed' => 'failed', 'stopped' => 'stopped', 'gone' => 'stopped', 'stopping' => 'stopped');

        if ($stops) {
            return $read('stopped');
        }

        if ($file) {
            return $read(($status === 200) ? 'ok' : 'down');
        }

        if ($body === null) {
            return $read('down');
        }

        if (isset($body->state)) {
            return $read(is_string($body->state) ? ($states[$body->state] ?? 'down') : 'down');
        }

        return $read(($status === 200) ? 'ok' : 'down');
    }

    if ($status === 304) {
        return $read('same');
    }

    if (($status === 403) && ($code === 'drawing_off')) {
        return $read('off');
    }

    if ($status === 404) {
        return ($named && in_array($code, array('not_found', 'drawing_not_found'), true)) ? $read('missing') : $read('away', PG_DRAWING_3D_PAUSE);
    }

    if ($status === 429) {
        return ($code === 'quota_exceeded') ? $read('used', $wait(PG_PROBLEM_REPORT_DAY, PG_PROBLEM_REPORT_DAY)) : $read('busy', $wait(PG_DRAWING_3D_PAUSE, PG_DRAWING_3D_HOLD));
    }

    if ($status === 503) {
        return $read('away', $wait(PG_DRAWING_3D_PAUSE, PG_DRAWING_3D_HOLD));
    }

    if (in_array($status, array(400, 409, 413, 422), true)) {
        return $read('down', 0, trim($status . ' ' . $code));
    }

    // cURL's error 63: the answer is larger than it may be.
    return (($status === 0) && ((int) ($answer['errno'] ?? 0) !== 63)) ? $read('away', PG_DRAWING_3D_PAUSE) : $read('down');
}

/**
 * One call and what follows from its answer for the next ones: the waits are
 * kept, a licence without 3D turns the offer off.
 *
 * Tests hand in what a request would ask for itself; every function here
 * takes the same $context.
 *
 * @param string $method  GET or POST
 * @param string $path    '/3d/…'
 * @param array  $more    pg_drawing_3d_options()'s, and named, file,
 *                        stops (pg_drawing_3d_answer()), group (draft, final, long:
 *                        an order), draws (it needs somebody who draws),
 *                        force (asked whatever wait is kept)
 * @param array  $context (all optional) now; path (the folder of what is
 *                        kept); url (the API's base); version; key; mark;
 *                        demo; on (the site's switch); applications (true:
 *                        an order counts in their share of the day,
 *                        drawing_3d_share.php); transport (function
 *                        ($method, $url, $options), pg_curl_run()'s answer);
 *                        sleep (function (seconds)); log (function (text))
 * @return array pg_drawing_3d_answer()'s with bytes (a file's), etag and cut
 *               (the call went out and no answer came)
 */
function pg_drawing_3d_call($method, $path, array $more = array(), array $context = array())
{
    $clock = function () use ($context) {
        return (int) ($context['now'] ?? time());
    };
    $told = function ($result, $wait = 0) {
        return array('result' => $result, 'wait' => $wait, 'body' => new stdClass(), 'fault' => '', 'bytes' => '', 'etag' => '', 'cut' => false);
    };

    // Whose number of the day ran out, in the address's own words, so that a
    // held order and a refused one tell a person the same.
    $reason = function () use ($context, $clock, $more) {
        $by = pg_drawing_3d_used_by(pg_drawing_3d_state($context), $more['group'] ?? 'draft', $clock());

        return ($by === 'site') ? 'daily_site_drawings_used' : 'daily_drawings_used';
    };

    if (empty($more['force'])) {
        $state = pg_drawing_3d_state($context);
        $holds = array(array('away', $state['away_until']));

        if (!empty($more['draws'])) {
            $holds[] = array('away', $state['draw_until']);
        }

        if (isset($more['group'])) {
            $holds[] = array('used', $state['used_until'][$more['group']] ?? 0);
            $holds[] = array('busy', $state['busy_until']);
        }

        foreach ($holds as $hold) {
            if ($hold[1] > $clock()) {
                return array('body' => ($hold[0] === 'used') ? (object) array('reason' => $reason()) : new stdClass()) + $told($hold[0], $hold[1] - $clock());
            }
        }
    }

    $base = (string) ($context['url'] ?? pg_vendor_api_base());
    $mark = pg_drawing_3d_site_mark($context);

    if (($base === '') || ($mark === '')) {
        return $told('away');
    }

    $most = (int) ($more['most'] ?? PG_DRAWING_3D_ANSWER_BYTES);
    $options = pg_drawing_3d_options(pg_drawing_3d_key($context), $mark, (string) ($context['version'] ?? pg_vendor_api_version()), $more);
    $answer = call_user_func($context['transport'] ?? 'pg_curl_run', $method, $base . $path, $options);
    $answer = is_array($answer) ? $answer : array();

    // An older libcurl stops only at an announced length.
    if (strlen((string) ($answer['body'] ?? '')) > $most) {
        $answer = array('status' => 0, 'errno' => 63);
    }

    $status = (int) ($answer['status'] ?? 0);
    $read = pg_drawing_3d_answer($answer, $clock(), !empty($more['named']), !empty($more['file']), !empty($more['stops']));
    $read['bytes'] = (!empty($more['file']) && ($read['result'] === 'ok')) ? (string) $answer['body'] : '';
    $read['etag'] = (preg_match('/^ETag:[ \t]*((?:W\/)?"[\x21\x23-\x7e]{1,128}")[ \t]*\r?$/mi', (string) ($answer['headers'] ?? ''), $match) === 1) ? $match[1] : '';
    $read['cut'] = ($status === 0) && ($read['result'] === 'away') && ((int) ($answer['request_size'] ?? 0) > 0);
    $until = $clock() + $read['wait'];
    $set = array();

    // An answer that repeats what the call carried is not written down.
    foreach (array($mark, strtolower(pg_drawing_3d_key($context))) as $secret) {
        if (($read['fault'] !== '') && (strpos($read['fault'], $secret) !== false)) {
            $read['fault'] = (string) $status;
        }
    }

    if ($read['fault'] !== '') {
        $state = pg_drawing_3d_state($context);

        // The same one is told once a day, however often it is asked.
        if (($state['fault'] !== $read['fault']) || ($state['fault_at'] <= ($clock() - PG_PROBLEM_REPORT_DAY))) {
            $set = array('fault' => $read['fault'], 'fault_at' => $clock());
            call_user_func($context['log'] ?? 'pg_drawing_3d_log', $read['fault']);
        }
    }

    if ($read['result'] === 'off') {
        $set = array('enabled' => false);
    } elseif ($read['result'] === 'away') {
        $drawing = (pg_vendor_api_problem($answer)['code'] ?? '') === 'drawing_away';
        $set = array($drawing ? 'draw_until' : 'away_until' => $until);
    } elseif ($read['result'] === 'used') {
        $group = $more['group'] ?? 'draft';
        $set = array('used_until' => array($group => $until), 'used_site' => array($group => ($read['body']->reason ?? '') === 'daily_site_drawings_used'));
    } elseif (($read['result'] === 'busy') && ($read['wait'] > PG_DRAWING_3D_SOON)) {
        $set = array('busy_until' => $until);
    }

    if ($set) {
        pg_drawing_3d_state_set($set, $context);
    }

    if ($read['result'] === 'used') {
        $read['body']->reason = $reason();
    }

    return $read;
}

/**
 * A call the address refused for its form, in the Site Log: once a request.
 *
 * @param string $fault the status and the answer's code
 * @return void
 */
function pg_drawing_3d_log($fault)
{
    static $logged = false;

    if (!$logged) {
        $logged = true;
        log_activity(lang(array('string' => 'The Kodpen API refused a 3D drawing: {var:1}', 'vars' => array($fault))), 'SYSTEM');
    }
}

// ── The status ───────────────────────────────────────────────────────────────

/**
 * What the licence includes and how much of the day is used, asked anew when
 * the kept answer is older than $age seconds.
 *
 * @param int   $age     0 asks at once, whatever wait is kept ("Check again")
 * @param array $context pg_drawing_3d_call()'s
 * @return array pg_drawing_3d_state_normalize()'s
 */
function pg_drawing_3d_status($age = 600, array $context = array())
{
    $now = (int) ($context['now'] ?? time());

    if (!pg_drawing_3d_allowed($context)
        || (($age > 0) && (pg_drawing_3d_state($context)['asked'] > ($now - $age)))
        // Where nothing can be kept every tick would ask again.
        || !pg_drawing_3d_state_set(array('tried' => $now), $context)) {
        return pg_drawing_3d_state($context);
    }

    $read = pg_drawing_3d_call('GET', '/3d/status', array('force' => ($age <= 0)), $context);
    $body = $read['body'];

    if ($read['fault'] !== pg_drawing_3d_state($context)['refused']) {
        pg_drawing_3d_state_set(array('refused' => $read['fault']), $context);
    }

    if (($read['result'] === 'ok') && is_bool($body->enabled ?? null)) {
        $available = ($body->available ?? null) === true;
        $resets = is_string($body->resets_at ?? null) ? (int) strtotime($body->resets_at) : 0;
        $daily = json_decode((string) json_encode($body->daily ?? null), true);
        $set = array(
            'enabled'    => $body->enabled,
            'available'  => $available,
            'version'    => $body->version ?? '',
            'daily'      => is_array($daily) ? $daily : array(),
            'resets_at'  => $resets,
            'asked'      => $now,
            'away_until' => 0,
        );

        if ($available) {
            $set['draw_until'] = 0;
        }

        // A number raised meanwhile, or a new day, ends the wait for it, but
        // not while the site's share of it is still used up.
        foreach ($set['daily'] as $group => $count) {
            if (is_array($count) && (($count['used'] ?? 0) < ($count['most'] ?? 0))
                && (!isset($count['site_used'], $count['site_most']) || ($count['site_used'] < $count['site_most']))) {
                $set['used_until'][$group] = 0;
            }
        }

        pg_drawing_3d_state_set($set, $context);
    }

    return pg_drawing_3d_state($context);
}

/**
 * The general job's daily pass: the status, then the kept drawings past two
 * days and the pictures of things past thirty. A tick with nothing due reads
 * one small file.
 *
 * @param array $context pg_drawing_3d_call()'s
 * @return void
 */
function pg_drawing_3d_daily(array $context = array())
{
    $now = (int) ($context['now'] ?? time());

    if ((pg_drawing_3d_key($context) === '') || (pg_drawing_3d_state($context)['tried'] > ($now - PG_PROBLEM_REPORT_DAY)) || !pg_drawing_3d_allowed($context)) {
        return;
    }

    pg_drawing_3d_status(0, $context);

    foreach (array('' => PG_DRAWING_3D_KEEP, 'things/' => 30 * PG_PROBLEM_REPORT_DAY, 'examples/' => 30 * PG_PROBLEM_REPORT_DAY) as $below => $keep) {
        foreach ((array) glob(pg_drawing_3d_folder($context) . '/' . $below . '*') as $path) {
            // The state and the catalogue stay.
            if (is_file($path) && !in_array(basename($path), array('state.json', 'state.lock', 'catalogue.json'), true) && (filemtime($path) < ($now - $keep))) {
                @unlink($path);
            }
        }
    }
}

// ── A drawing ────────────────────────────────────────────────────────────────

/**
 * The number of the day a kind counts under. Pure.
 *
 * @param string $kind draft, final, turn or loop
 * @return string draft, final or long
 */
function pg_drawing_3d_group($kind)
{
    return in_array($kind, array('draft', 'final'), true) ? $kind : 'long';
}

/**
 * The body of an order. Pure.
 *
 * @param string          $kind  draft, final, turn or loop
 * @param stdClass|string $scene the recipe, decoded as objects or its text
 * @param array           $more  change (as $scene) and the kind's own fields
 * @return string '' when the recipe or the change is no JSON object
 */
function pg_drawing_3d_body($kind, $scene, array $more = array())
{
    $body = array('kind' => (string) $kind, 'scene' => $scene) + $more;

    foreach (array('scene', 'change') as $name) {
        if (array_key_exists($name, $body)) {
            $body[$name] = is_string($body[$name]) ? json_decode($body[$name]) : $body[$name];

            if (!($body[$name] instanceof stdClass)) {
                return '';
            }
        }
    }

    return (string) json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
}

/**
 * A drawing's id: from the bytes as sent, so the same recipe is the same
 * drawing however often it is ordered, and counts once. Pure.
 *
 * @param string $body
 * @return string 32 hex
 */
function pg_drawing_3d_id($body)
{
    return substr(hash('sha256', (string) $body), 0, 32);
}

/**
 * Orders a drawing. A failed or stopped one is taken away and drawn once
 * more, then told.
 *
 * @param string          $kind    draft, final, turn or loop
 * @param stdClass|string $scene   the recipe, decoded as objects or its text
 * @param array           $more    change and the kind's own fields
 * @param int             $wait    the seconds waited for it, 0 to 10; a turn
 *                                 or a loop is never waited for
 * @param array           $context pg_drawing_3d_call()'s
 * @return array pg_drawing_3d_answer()'s with id
 */
function pg_drawing_3d_order($kind, $scene, array $more = array(), $wait = 0, array $context = array())
{
    $body = pg_drawing_3d_body($kind, $scene, $more);

    if ($body === '') {
        return array('id' => '', 'result' => 'refused', 'wait' => 0, 'body' => (object) array('state' => 'refused', 'reason' => 'The recipe is not a JSON object.'), 'fault' => '');
    }

    $send = function () use ($kind, $body, $wait, $context) {
        return pg_drawing_3d_send((string) $kind, $body, $wait, false, $context);
    };

    // An application's order counts in the applications' share of the day.
    if (!empty($context['applications'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/drawing_3d_share.php');

        return pg_drawing_3d_share_order(pg_drawing_3d_id($body), pg_drawing_3d_group($kind), $send, $context);
    }

    return $send();
}

/**
 * Sends an order's body. A call cut off after it went out is sent again with
 * the same id, and a short wait of a busy address is waited out, both once.
 *
 * @param string $kind
 * @param string $body    pg_drawing_3d_body()'s
 * @param int    $wait
 * @param bool   $again   a failed drawing's second try
 * @param array  $context
 * @return array pg_drawing_3d_order()'s
 */
function pg_drawing_3d_send($kind, $body, $wait, $again, array $context)
{
    $id = pg_drawing_3d_id($body);

    if (!pg_drawing_3d_offered($context)) {
        return array('id' => $id, 'result' => 'off', 'wait' => 0, 'body' => new stdClass(), 'fault' => '');
    }

    $group = pg_drawing_3d_group($kind);
    $post = function ($wait) use ($id, $body, $group, $context) {
        return pg_drawing_3d_call('POST', '/3d/drawings/' . $id . '?wait=' . $wait, array('body' => $body, 'group' => $group, 'draws' => true, 'timeout' => $wait + 8), $context);
    };
    $wait = ($group === 'long') ? 0 : max(0, min(10, (int) $wait));
    $kept = pg_drawing_3d_kept($id, $context);
    $now = (int) ($context['now'] ?? time());

    // The day's number is used up, and this one was taken before: it takes
    // nothing of that number, so it is asked for instead of held.
    if (($kept !== null) && empty($kept->held) && !$again && ((pg_drawing_3d_state($context)['used_until'][$group] ?? 0) > $now)) {
        $read = pg_drawing_3d_call('GET', '/3d/drawings/' . $id . '?wait=' . $wait, array('named' => true, 'draws' => true, 'timeout' => $wait + 8), $context);

        if ($read['result'] !== 'missing') {
            return pg_drawing_3d_settled($id, $read, $wait, $context);
        }
    }

    // An order that is held or refused takes nothing from what is kept of
    // the drawing.
    $order = array('kind' => $kind, 'again' => $again, 'sent' => $body) + (isset($kept->answer) ? array('answer' => $kept->answer) : array());
    pg_drawing_3d_keep($id . '.json', (string) json_encode($order, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), $context);
    $read = $post($wait);

    if ($read['cut']) {
        // The cut kept a wait for the address; this one call goes past it.
        $read = pg_drawing_3d_call('POST', '/3d/drawings/' . $id . '?wait=0', array('body' => $body, 'group' => $group, 'force' => true), $context);

        if ($read['result'] !== 'away') {
            pg_drawing_3d_state_set(array('away_until' => 0), $context);
        }
    }

    if (($read['result'] === 'busy') && ($read['wait'] <= PG_DRAWING_3D_SOON) && ($group !== 'long')) {
        call_user_func($context['sleep'] ?? 'sleep', $read['wait']);
        $read = $post($wait);
    }

    // The address never took it: there is nothing to ask for.
    if (($read['result'] === 'used') && !isset($order['answer'])) {
        pg_drawing_3d_keep($id . '.json', (string) json_encode($order + array('held' => true), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), $context);
    }

    return pg_drawing_3d_settled($id, $read, $wait, $context);
}

/**
 * What an answer about a drawing leads to: one that ended is kept, one that
 * failed or was stopped is taken away and sent once more, one the address no
 * longer has is sent again.
 *
 * @param string $id
 * @param array  $read    pg_drawing_3d_call()'s
 * @param int    $wait
 * @param array  $context
 * @return array pg_drawing_3d_order()'s
 */
function pg_drawing_3d_settled($id, array $read, $wait, array $context)
{
    $kept = pg_drawing_3d_kept($id, $context);
    $lost = in_array($read['result'], array('failed', 'stopped'), true);

    if (($kept !== null) && ($read['result'] === 'missing')) {
        return pg_drawing_3d_send($kept->kind, $kept->sent, $wait, $kept->again, $context);
    }

    if (($kept !== null) && $lost && !$kept->again) {
        $gone = pg_drawing_3d_call('POST', '/3d/drawings/' . $id . '/delete', array('named' => true, 'stops' => true), $context);

        if (!in_array($gone['result'], array('away', 'busy', 'used', 'down', 'off'), true)) {
            return pg_drawing_3d_send($kept->kind, $kept->sent, $wait, true, $context);
        }
    }

    if (($kept !== null) && in_array($read['result'], array('done', 'refused'), true)) {
        $kept->answer = $read['body'];
        pg_drawing_3d_keep($id . '.json', (string) json_encode($kept, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), $context);
    }

    // Drawn anew: the files of its earlier answer are gone.
    if (($kept !== null) && isset($kept->answer) && ($read['result'] === 'running')) {
        unset($kept->answer);
        pg_drawing_3d_keep($id . '.json', (string) json_encode($kept, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), $context);
    }

    return array('id' => $id, 'result' => $read['result'], 'wait' => $read['wait'], 'body' => $read['body'], 'fault' => $read['fault']);
}

/**
 * How far an ordered drawing is.
 *
 * @param string $id
 * @param int    $wait    the seconds waited for its end, 0 to 10
 * @param array  $context pg_drawing_3d_call()'s
 * @return array pg_drawing_3d_order()'s; missing when neither the address
 *               nor the site knows it
 */
function pg_drawing_3d_read($id, $wait = 0, array $context = array())
{
    $told = array('id' => '', 'result' => 'missing', 'wait' => 0, 'body' => new stdClass(), 'fault' => '');

    if (!is_string($id) || (preg_match('/\A[0-9a-f]{32}\z/', $id) !== 1)) {
        return $told;
    }

    if (!pg_drawing_3d_offered($context)) {
        return array('id' => $id, 'result' => 'off') + $told;
    }

    $kept = pg_drawing_3d_kept($id, $context);
    $wait = (($kept !== null) && (pg_drawing_3d_group($kept->kind) === 'long')) ? 0 : max(0, min(10, (int) $wait));
    $read = pg_drawing_3d_settled($id, pg_drawing_3d_call('GET', '/3d/drawings/' . $id . '?wait=' . $wait, array('named' => true, 'draws' => true, 'timeout' => $wait + 8), $context), $wait, $context);

    if (!empty($kept->applications)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/drawing_3d_share.php');
        pg_drawing_3d_share_ended($kept, $read, $context);
    }

    return $read;
}

/**
 * What the site kept of a drawing for two days. It asks nobody.
 *
 * @param string $id
 * @param array  $context
 * @return stdClass|null kind, sent (the order's body), again (it was drawn a
 *                       second time), held (the day's number was used up when
 *                       it was ordered) and, once it ended, answer
 */
function pg_drawing_3d_kept($id, array $context = array())
{
    $kept = (preg_match('/\A[0-9a-f]{32}\z/', (string) $id) === 1) ? pg_drawing_3d_kept_json($id . '.json', $context) : null;

    return (($kept !== null) && is_string($kept->kind ?? null) && is_string($kept->sent ?? null) && is_bool($kept->again ?? null)) ? $kept : null;
}

/**
 * Stops a drawing that runs and takes away one that has ended.
 *
 * @param string $id
 * @param array  $context pg_drawing_3d_call()'s
 * @return array pg_drawing_3d_answer()'s
 */
function pg_drawing_3d_stop($id, array $context = array())
{
    $told = array('result' => 'missing', 'wait' => 0, 'body' => new stdClass(), 'fault' => '');

    if (!is_string($id) || (preg_match('/\A[0-9a-f]{32}\z/', $id) !== 1)) {
        return $told;
    }

    // Without what was sent, a later question does not draw it anew.
    @unlink(pg_drawing_3d_folder($context) . '/' . $id . '.json');
    @unlink(pg_drawing_3d_folder($context) . '/' . $id . '.jpg');

    if (!pg_drawing_3d_offered($context)) {
        return array('result' => 'off') + $told;
    }

    return array_intersect_key(pg_drawing_3d_call('POST', '/3d/drawings/' . $id . '/delete', array('named' => true, 'stops' => true), $context), $told);
}

// ── Files and the catalogue ──────────────────────────────────────────────────

/**
 * Whether bytes begin as a file of $type does. Pure.
 *
 * @param string $bytes
 * @param string $type  the media type the answer names
 * @return bool false for a type no drawing has
 */
function pg_drawing_3d_file_fits($bytes, $type)
{
    $patterns = array(
        'image/jpeg'        => '/\A\xff\xd8\xff/',
        'image/png'         => '/\A\x89PNG\r\n\x1a\n/',
        'image/webp'        => '/\ARIFF.{4}WEBP/s',
        'model/gltf-binary' => '/\AglTF/',
        'video/mp4'         => '/\A.{4}ftyp/s',
        'video/webm'        => '/\A\x1a\x45\xdf\xa3/',
    );

    return is_string($type) && isset($patterns[$type]) && (preg_match($patterns[$type], substr((string) $bytes, 0, 16)) === 1);
}

/**
 * A file of a finished drawing. It is taken only when its size, its sum and
 * its first bytes are those the answer names, else asked for once more. The
 * look, the small picture for an assistant's eyes, is kept.
 *
 * @param string   $id
 * @param stdClass $file    an entry of the answer's result->files
 * @param array    $context pg_drawing_3d_call()'s
 * @return array pg_drawing_3d_answer()'s with bytes; ok, or failed when other
 *               bytes came twice
 */
function pg_drawing_3d_file($id, stdClass $file, array $context = array())
{
    $told = array('result' => 'missing', 'wait' => 0, 'body' => new stdClass(), 'fault' => '', 'bytes' => '');
    $name = $file->name ?? null;

    if ((preg_match('/\A[0-9a-f]{32}\z/', (string) $id) !== 1) || !is_string($name) || (preg_match('/\A[A-Za-z0-9][A-Za-z0-9_-]{0,63}\.[a-z0-9]{2,5}\z/', $name) !== 1)) {
        return $told;
    }

    if (!pg_drawing_3d_offered($context)) {
        return array('result' => 'off') + $told;
    }

    $fits = function ($bytes) use ($file) {
        return (strlen($bytes) === ($file->bytes ?? null)) && (hash('sha256', $bytes) === ($file->sha256 ?? null)) && pg_drawing_3d_file_fits($bytes, $file->type ?? '');
    };
    $look = ($file->what ?? '') === 'look';
    $path = pg_drawing_3d_folder($context) . '/' . $id . '.jpg';

    if ($look && is_file($path)) {
        $bytes = (string) @file_get_contents($path);

        if ($fits($bytes)) {
            return array('result' => 'ok', 'bytes' => $bytes) + $told;
        }
    }

    for ($try = 0; $try < 2; $try++) {
        $read = pg_drawing_3d_call('GET', '/3d/drawings/' . $id . '/' . $name, array('named' => true, 'file' => true, 'timeout' => 60, 'most' => PG_DRAWING_3D_FILE_BYTES), $context);

        if ($read['result'] !== 'ok') {
            return array_intersect_key($read, $told);
        }

        if ($fits($read['bytes'])) {
            if ($look) {
                pg_drawing_3d_keep($id . '.jpg', $read['bytes'], $context);
            }

            return array_intersect_key($read, $told);
        }
    }

    return array('result' => 'failed') + $told;
}

/**
 * The catalogue: the things, the guide, the limits and the examples. The
 * kept one is used for a day, or until the status names another version of
 * the drawing service, and as long as no newer one can be had.
 *
 * @param array $context pg_drawing_3d_call()'s
 * @return array pg_drawing_3d_answer()'s; the body is the catalogue
 */
function pg_drawing_3d_catalogue(array $context = array())
{
    $told = array('result' => 'off', 'wait' => 0, 'body' => new stdClass(), 'fault' => '');

    if (!pg_drawing_3d_offered($context)) {
        return $told;
    }

    $now = (int) ($context['now'] ?? time());
    $kept = pg_drawing_3d_kept_json('catalogue.json', $context);
    $kept = (($kept !== null) && (($kept->body ?? null) instanceof stdClass) && is_int($kept->asked ?? null)) ? $kept : null;
    $keep = function ($etag, $body) use ($now, $context) {
        pg_drawing_3d_keep('catalogue.json', (string) json_encode(array('asked' => $now, 'etag' => $etag, 'body' => $body), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), $context);
    };

    if ($kept !== null) {
        $version = pg_drawing_3d_state($context)['version'];
        $age = (($version === '') || ($version === ($kept->body->version ?? ''))) ? PG_PROBLEM_REPORT_DAY : 600;

        if ($kept->asked > ($now - $age)) {
            return array('result' => 'ok', 'body' => $kept->body) + $told;
        }
    }

    $read = pg_drawing_3d_call('GET', '/3d/catalogue', array('most' => PG_DRAWING_3D_CATALOGUE_BYTES, 'timeout' => 20, 'etag' => is_string($kept->etag ?? null) ? $kept->etag : ''), $context);

    if (($read['result'] === 'ok') && (($read['body']->things ?? null) instanceof stdClass)) {
        $keep($read['etag'], $read['body']);

        return array_intersect_key($read, $told);
    }

    if (($kept !== null) && ($read['result'] !== 'off')) {
        if ($read['result'] === 'same') {
            $keep($kept->etag, $kept->body);
        }

        return array('result' => 'ok', 'body' => $kept->body) + $told;
    }

    return array('result' => in_array($read['result'], array('ok', 'same'), true) ? 'down' : $read['result']) + array_intersect_key($read, $told);
}

/**
 * The file name of an example's picture, which is not made from its name:
 * the catalogue gives its address. Only a path of this address's examples is
 * taken, never another host or place.
 *
 * @param string $name
 * @param mixed  $catalogue pg_drawing_3d_catalogue()'s body
 * @param string $base      the API's base
 * @return string '' without one
 */
function pg_drawing_3d_example_file($name, $catalogue, $base)
{
    $list = $catalogue->examples->list ?? null;
    $below = (string) parse_url((string) $base, PHP_URL_PATH) . '/3d/examples/';

    foreach (is_array($list) ? $list : array() as $example) {
        $picture = $example->picture ?? null;

        if (($example->name ?? null) === $name) {
            return (is_string($picture) && (preg_match('~\A' . preg_quote($below, '~') . '([a-z0-9][a-z0-9-]{0,63}\.webp)\z~', $picture, $match) === 1)) ? $match[1] : '';
        }
    }

    return '';
}

/**
 * The small picture of a ready thing or of an example, fetched when it is
 * first shown.
 *
 * @param string $name    the thing's or the example's name in the catalogue
 * @param string $kind    things or examples
 * @param array  $context pg_drawing_3d_call()'s
 * @return array pg_drawing_3d_answer()'s with bytes, a WebP
 */
function pg_drawing_3d_thing($name, $kind = 'things', array $context = array())
{
    $told = array('result' => 'missing', 'wait' => 0, 'body' => new stdClass(), 'fault' => '', 'bytes' => '');

    if (!is_string($name) || (preg_match('/\A[a-z0-9][a-z0-9-]{0,63}\z/', $name) !== 1) || !in_array($kind, array('things', 'examples'), true)) {
        return $told;
    }

    if (!pg_drawing_3d_offered($context)) {
        return array('result' => 'off') + $told;
    }

    $file = $name . '.webp';

    if ($kind === 'examples') {
        $catalogue = pg_drawing_3d_catalogue($context);

        if ($catalogue['result'] !== 'ok') {
            return array_intersect_key($catalogue, $told) + $told;
        }

        $file = pg_drawing_3d_example_file($name, $catalogue['body'], $context['url'] ?? pg_vendor_api_base());

        if ($file === '') {
            return $told;
        }
    }

    $file = $kind . '/' . $file;
    $path = pg_drawing_3d_folder($context) . '/' . $file;
    $bytes = is_file($path) ? (string) @file_get_contents($path) : '';

    if (pg_drawing_3d_file_fits($bytes, 'image/webp')) {
        return array('result' => 'ok', 'bytes' => $bytes) + $told;
    }

    $read = pg_drawing_3d_call('GET', '/3d/' . $file, array('named' => true, 'file' => true, 'most' => PG_DRAWING_3D_CATALOGUE_BYTES), $context);

    if ($read['result'] === 'ok') {
        if (!pg_drawing_3d_file_fits($read['bytes'], 'image/webp')) {
            return array('result' => 'failed') + $told;
        }

        pg_drawing_3d_keep($file, $read['bytes'], $context);
    }

    return array_intersect_key($read, $told);
}

// ── The Privacy centre ───────────────────────────────────────────────────────

/**
 * The drawings as a transfer of the Privacy centre (pg_privacy_transfers()
 * shape). The words are English source text it translates. Pure.
 *
 * @return array
 */
function pg_drawing_3d_transfer()
{
    return array(
        'name'     => 'Pinegrap 3D drawings',
        'group'    => 'other',
        'uses'     => '3D drawings in the Artifact Canvas',
        'country'  => 'TR',
        'data'     => array(),
        'personal' => false,
        'abroad'   => false,
        'unknown'  => false,
        'listed'   => true,
        'note'     => 'Sent to Kodpen when a 3D drawing is made: what the picture shows (the things in it, their places and colours), the licence key, a random installation id and the software version. Whether the licence includes 3D drawings is asked with the key, that id and the version alone. The site\'s name, the person and the words of the design are not sent.',
    );
}
