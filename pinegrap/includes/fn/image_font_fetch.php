<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The font files of the Artifact Canvas's words, fetched into data/fonts.
 * The image editor's action font fetches one for a person who turns a text
 * into outlines (pg_image_editor_action_font()). The server fetches the
 * faces a canvas document names before it draws it with nobody in the
 * panel (includes/fn/image_draw.php draws a text only from its font's
 * file): the job that draws translated pictures
 * (includes/fn/picture_server_draw.php), an agent's save
 * (includes/workspace/canvas_draw.php) and a picture made for an agent or
 * an assistant (includes/fn/picture_drawing.php). A visitor's request
 * never does.
 *
 * For the server a document chooses only among the families of the
 * editor's own Google Fonts catalogue; the address is made here and is
 * always the font service's. A fetch that failed is noted in
 * data/temp/image_font_fetch.json and not tried again for a while.
 *
 * Loaded where it is used, not by functions.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * The limits of a fetch. Pure.
 *
 * @return array files (kept in the folder), css and font (each its seconds
 *               and bytes), least (the seconds below which the server
 *               starts none), waits (seconds after the first, second and
 *               any later failure), forget (seconds a note is kept)
 */
function pg_image_font_limits()
{
    return array(
        'files'  => 400,
        'css'    => array('timeout' => 15, 'cap' => 262144),
        'font'   => array('timeout' => 30, 'cap' => 16777216),
        'least'  => 3,
        'waits'  => array(3600, 21600, 86400),
        'forget' => 30 * 86400,
    );
}

/**
 * A Google Fonts face as its TrueType file in data/fonts, fetched when it
 * is not there: the stylesheet of the nearest face Google has, then the
 * file it names on Google's font host. No redirect is followed. A family
 * name that is not Google's answers nothing; the folder holds at most a
 * few hundred faces.
 *
 * @param array $face    pg_image_editor_font_face()
 * @param float $until   the time the fetch ends, 0 for the limits alone
 * @param array $options dir (the folder), get (url, options) => an answer
 *                       of pg_curl_run(): the tests' own
 * @return array path ('' when it could not be fetched), down (true when
 *               the service gave no usable answer at all)
 */
function pg_image_font_fetch($face, $until = 0.0, $options = array())
{
    $limits = pg_image_font_limits();
    $dir = isset($options['dir']) ? $options['dir'] : PG_FUNCTIONS_DIR . '/data/fonts';
    $path = $dir . '/' . $face['file'];
    $none = array('path' => '', 'down' => false);

    if ($face['family'] === '') {
        return $none;
    }

    if (is_file($path)) {
        return array('path' => $path) + $none;
    }

    if ((!isset($options['get']) && !function_exists('pg_curl_run')) || (!is_dir($dir) && !@mkdir($dir, 0755, true)) || (count((array) glob($dir . '/*.ttf')) >= $limits['files'])) {
        return $none;
    }

    // One request inside its limits and the time left; null without time.
    $get = function ($url, $limit) use ($until, $options) {
        if ($until > 0) {
            $limit['timeout'] = min($limit['timeout'], (int) floor($until - microtime(true)));

            if ($limit['timeout'] < 1) {
                return null;
            }
        }

        return isset($options['get']) ? call_user_func($options['get'], $url, $limit) : pg_curl_run('GET', $url, $limit);
    };
    $down = function ($answer) {
        return !$answer || (!$answer['ok'] && (($answer['status'] === 0) || ($answer['status'] === 429) || ($answer['status'] >= 500)));
    };
    $bytes = '';

    pg_picture_load();

    foreach (pg_image_editor_font_css_urls($face) as $url) {
        $css = $get($url, $limits['css']);

        // The other stylesheets would only wait as long.
        if ($down($css)) {
            return array('down' => true) + $none;
        }

        $file = $css['ok'] ? pg_image_editor_font_file_url($css['body']) : '';

        if ($file !== '') {
            $font = $get($file, $limits['font']);

            if ($down($font)) {
                return array('down' => true) + $none;
            }

            $bytes = $font['ok'] ? (string) $font['body'] : '';
            break;
        }
    }

    if (!pg_image_editor_font_bytes_ok($bytes)) {
        return $none;
    }

    $temp = $path . '.' . (function_exists('getmypid') ? getmypid() : uniqid()) . '.tmp';

    if ((@file_put_contents($temp, $bytes) !== strlen($bytes)) || !@rename($temp, $path)) {
        @unlink($temp);

        return $none;
    }

    return array('path' => $path) + $none;
}

/**
 * The faces a canvas document's texts are set in, of every scene: a family
 * of the catalogue, in its spelling, in a weight of whole hundreds from 100
 * to 900; each once. Which weights are drawn is the renderer's to say
 * (pg_image_draw_font_file()). A hidden or empty text and any other font
 * name are left out. Pure.
 *
 * @param mixed    $doc       arrays or objects
 * @param string[] $catalogue lower case family => family
 *                            (ws_canvas_split_google_fonts())
 * @return array[] pg_image_editor_font_face()
 */
function pg_image_font_faces($doc, $catalogue)
{
    $doc = is_object($doc) ? json_decode((string) json_encode($doc), true) : $doc;
    $lists = array(is_array($doc) ? ($doc['layers'] ?? null) : null);
    $faces = array();

    foreach ((is_array($doc) && is_array($doc['scenes'] ?? null)) ? $doc['scenes'] : array() as $scene) {
        $lists[] = is_array($scene) ? ($scene['layers'] ?? null) : null;
    }

    pg_picture_load();

    foreach ($lists as $layers) {
        foreach (is_array($layers) ? $layers : array() as $layer) {
            if (!is_array($layer) || (($layer['type'] ?? '') !== 'text') || !empty($layer['hidden']) || !is_string($layer['text'] ?? null) || (trim($layer['text']) === '')
                || !is_string($layer['font'] ?? null) || (strncmp($layer['font'], 'g:', 2) !== 0)) {
                continue;
            }

            $family = strtolower(substr($layer['font'], 2));
            $weight = $layer['weight'] ?? 400;

            if (!isset($catalogue[$family]) || !(is_int($weight) || is_float($weight)) || ($weight < 100) || ($weight > 900) || (fmod($weight, 100) != 0)) {
                continue;
            }

            $face = pg_image_editor_font_face($catalogue[$family], (int) $weight, !empty($layer['italic']));
            $faces[$face['file']] = $face;
        }
    }

    return array_values($faces);
}

/**
 * Whether a face is left alone for now after a failed fetch: its own note
 * or the service's ('*'). A note from the future (a clock set back) holds
 * nothing. Pure.
 *
 * @param array  $notes file => at, tries
 * @param string $file
 * @param int    $now
 * @return bool
 */
function pg_image_font_waits($notes, $file, $now)
{
    $waits = pg_image_font_limits()['waits'];

    foreach (array($file, '*') as $key) {
        $note = is_array($notes[$key] ?? null) ? $notes[$key] : array();
        $gone = $now - (int) ($note['at'] ?? 0);

        if ($note && ($gone >= 0) && ($gone < $waits[min(count($waits), max(1, (int) ($note['tries'] ?? 1))) - 1])) {
            return true;
        }
    }

    return false;
}

/**
 * The notes with one more failure of a face, old ones dropped. Pure.
 *
 * @param array  $notes file => at, tries
 * @param string $file  '*' for the service
 * @param int    $now
 * @return array
 */
function pg_image_font_note($notes, $file, $now)
{
    $forget = pg_image_font_limits()['forget'];
    $tries = (int) ($notes[$file]['tries'] ?? 0) + 1;
    $notes = array_filter($notes, function ($note) use ($now, $forget) {
        return is_array($note) && ($now - (int) ($note['at'] ?? 0) < $forget);
    });
    $notes[$file] = array('at' => (int) $now, 'tries' => min($tries, 99));

    return $notes;
}

/**
 * Fetches the font files a canvas document lacks, for the server's own
 * drawing: each face of pg_image_font_faces() once, while time is left and
 * no failure holds it. When the service does not answer the rest is left
 * too. The caller draws, or leaves the document, as before.
 *
 * @param mixed $doc     arrays or objects
 * @param float $until   the time the fetching ends
 * @param array $options pg_image_font_fetch()'s, state (the notes' file),
 *                       now: the tests' own
 * @return int the faces fetched
 */
function pg_image_font_fetch_doc($doc, $until, $options = array())
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/image_draw.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_split_parts.php');

    $dir = isset($options['dir']) ? $options['dir'] : PG_FUNCTIONS_DIR . '/data/fonts';
    $state = isset($options['state']) ? $options['state'] : PG_FUNCTIONS_DIR . '/data/temp/image_font_fetch.json';
    $now = isset($options['now']) ? $options['now'] : time();
    $faces = array_filter(pg_image_font_faces($doc, ws_canvas_split_google_fonts()), function ($face) use ($dir) {
        return !is_file($dir . '/' . $face['file']) && (pg_image_draw_font_file('g:' . $face['family'], $face['weight'], $face['italic']) === '');
    });

    if (!$faces) {
        return 0;
    }

    $kept = is_file($state) ? json_decode((string) @file_get_contents($state), true) : array();
    $kept = is_array($kept) ? $kept : array();
    $notes = $kept;
    $fetched = 0;

    foreach ($faces as $face) {
        if (pg_image_font_waits($notes, $face['file'], $now)) {
            continue;
        }

        if ($until - microtime(true) < pg_image_font_limits()['least']) {
            break;
        }

        $got = pg_image_font_fetch($face, $until, $options);

        if ($got['path'] !== '') {
            $fetched++;
            unset($notes[$face['file']], $notes['*']);
        } else {
            $notes = pg_image_font_note($notes, $got['down'] ? '*' : $face['file'], $now);

            if ($got['down']) {
                break;
            }
        }
    }

    if ($notes !== $kept) {
        @file_put_contents($state, (string) json_encode($notes), LOCK_EX);
    }

    return $fetched;
}

/**
 * The seconds a web request may spend on fetching: what is left of its
 * time limit, a minute at most (a proxy in front ends a longer one), less
 * a margin of five and the drawing's own time. Pure.
 *
 * @param float $budget  the seconds wanted
 * @param float $reserve the drawing's
 * @param float $started the request's start
 * @param int   $limit   max_execution_time, 0 for none
 * @param float $now
 * @return float 0 for none
 */
function pg_image_font_request_time($budget, $reserve, $started, $limit, $now)
{
    $limit = ((int) $limit > 0) ? min(60, (int) $limit) : 60;

    return (float) max(0, min($budget, $started + $limit - 5 - $reserve - $now));
}

/**
 * The time a fetch before a drawing of this process ends: a command-line
 * run asks the job's clock (pg_cron_time_left()), a web request its own.
 *
 * @param float $budget  the seconds wanted
 * @param float $reserve the drawing's
 * @return float
 */
function pg_image_font_until($budget, $reserve)
{
    $now = microtime(true);
    $left = (php_sapi_name() === 'cli')
        ? max(0, pg_cron_time_left((int) ($budget + $reserve)) - $reserve)
        : pg_image_font_request_time($budget, $reserve, isset($_SERVER['REQUEST_TIME_FLOAT']) ? (float) $_SERVER['REQUEST_TIME_FLOAT'] : $now, (int) ini_get('max_execution_time'), $now);

    return $now + $left;
}

/**
 * Fetches the font files a canvas document lacks before a request that
 * makes the picture draws it: ten seconds at most, and only while the
 * request keeps the time a drawing needs. Where this server draws no words
 * nothing is asked. For a request of an agent, an assistant or the panel
 * only, never a visitor's.
 *
 * @param mixed $doc     arrays or objects
 * @param array $options pg_image_font_fetch_doc()'s, can (what this server
 *                       draws, pg_image_draw_can()): the tests' own
 * @return int the faces fetched
 */
function pg_image_font_fetch_now($doc, $options = array())
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/image_draw.php');

    $can = isset($options['can']) ? $options['can'] : pg_image_draw_can();

    if (empty($can['shapes']) || empty($can['text'])) {
        return 0;
    }

    return pg_image_font_fetch_doc($doc, pg_image_font_until(10, pg_image_draw_limits()['seconds']), $options);
}
