<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A 3D drawing as a picture layer of a canvas: the layer's field drawing3d
 * (the recipe, the places of its things), what a person is told when nothing
 * is drawn, the Artifact Canvas's three actions, and the full sizes a
 * document still waits for (pg_drawing_3d_settle()). The address itself is
 * asked by includes/fn/drawing_3d.php alone; the editor's side is
 * assets/js/pg_image_editor_drawing3d.js.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/drawing_3d.php');

// The orders one person may send in a minute, and the bytes of one recipe.
if (!defined('PG_DRAWING_3D_PER_MINUTE')) {
    define('PG_DRAWING_3D_PER_MINUTE', 30);
}

if (!defined('PG_DRAWING_3D_SCENE_BYTES')) {
    define('PG_DRAWING_3D_SCENE_BYTES', 60000);
}

// ── The layer's field ────────────────────────────────────────────────────────

/**
 * A thing's names by language: its names where the catalogue carries them,
 * else its en and tr. Pure.
 *
 * @param stdClass $thing an entry of the catalogue's things
 * @return array language code => name
 */
function pg_drawing_3d_thing_names(stdClass $thing)
{
    $names = array();

    foreach (get_object_vars((($thing->names ?? null) instanceof stdClass) ? $thing->names : (object) array('en' => $thing->en ?? null, 'tr' => $thing->tr ?? null)) as $code => $name) {
        if (is_string($name) && ($name !== '') && (preg_match('/\A[a-z]{2,3}(?:-[A-Za-z0-9]{2,8})?\z/', (string) $code) === 1)) {
            $names[$code] = mb_substr($name, 0, 80);
        }
    }

    return $names;
}

/**
 * The drawing's name by language: its first thing the catalogue knows
 * (pg_drawing_3d_thing_names()). Pure.
 *
 * @param mixed         $scene     the recipe, decoded as objects
 * @param stdClass|null $catalogue
 * @return stdClass|null language code => name
 */
function pg_drawing_3d_name($scene, $catalogue)
{
    $things = $catalogue->things ?? null;
    $items = $scene->items ?? null;

    foreach (is_array($items) ? $items : array() as $item) {
        $object = $item->object ?? null;
        $thing = (($things instanceof stdClass) && is_string($object) && ($object !== '')) ? ($things->{$object} ?? null) : null;

        if (!($thing instanceof stdClass)) {
            continue;
        }

        $names = pg_drawing_3d_thing_names($thing);

        if ($names) {
            return (object) $names;
        }
    }

    return null;
}

/**
 * The field drawing3d a finished drawing gives its layer. scene is the
 * recipe's JSON text, not an object: a document is read as arrays in many
 * places, where an empty {} comes back as [], which the address refuses.
 * Pure.
 *
 * @param string        $id
 * @param string        $kind      draft or final
 * @param mixed         $result    the answer's result
 * @param stdClass|null $catalogue for the name
 * @return array|null scene, kind, id, name, items, free, beside; null
 *                    without a recipe or with one too large to keep
 */
function pg_drawing_3d_field($id, $kind, $result, $catalogue = null)
{
    $scene = $result->scene ?? null;
    $text = ($scene instanceof stdClass) ? (string) json_encode($scene, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : '';

    if (($text === '') || (strlen($text) > PG_DRAWING_3D_SCENE_BYTES)) {
        return null;
    }

    $field = array('scene' => $text, 'kind' => ($kind === 'final') ? 'final' : 'draft', 'id' => (string) $id);
    $name = pg_drawing_3d_name($scene, $catalogue);

    if ($name !== null) {
        $field['name'] = $name;
    }

    foreach (array('items', 'free', 'beside') as $part) {
        $field[$part] = (($result->{$part} ?? null) instanceof stdClass) ? $result->{$part} : new stdClass();
    }

    return $field;
}

// ── What a person is told ────────────────────────────────────────────────────

/**
 * A moment's time of day in the reader's time zone and the site's clock.
 *
 * @param int $timestamp
 * @return string
 */
function pg_drawing_3d_clock($timestamp)
{
    $zone = pg_time_uses_user_zone(array()) ? (string) USER_TIMEZONE : '';

    if ($zone === '') {
        return pg_short_time_text($timestamp, 'time');
    }

    $date = new DateTime('@' . (int) $timestamp);
    $date->setTimezone(pg_timezone_object($zone));

    return $date->format(pg_short_time_pattern('time'));
}

/**
 * An answer about a drawing as the canvas reads it.
 *
 * @param array    $read    pg_drawing_3d_order()'s or _read()'s
 * @param array    $context pg_drawing_3d_call()'s; clock (function (time))
 * @return array id; state (running, done, refused, failed, used, busy, away,
 *               off); wait (seconds until it may be asked again, 0 for none);
 *               message and details, for a person; field, of a finished one
 */
function pg_drawing_3d_told(array $read, array $context = array())
{
    $body = $read['body'];
    $state = $read['result'];
    $told = array('id' => (string) $read['id'], 'state' => $state, 'wait' => max(0, (int) $read['wait']), 'message' => '', 'details' => '');

    if ($state === 'running') {
        return $told;
    }

    if ($state === 'done') {
        $field = pg_drawing_3d_field($told['id'], (string) ($body->kind ?? ''), $body->result ?? null, pg_drawing_3d_catalogue($context)['body']);

        if ($field !== null) {
            return $told + array('field' => $field);
        }

        $state = 'refused';
    }

    if ($state === 'refused') {
        $reason = $body->reason ?? '';

        return array('state' => 'refused', 'message' => lang('This drawing cannot be made.'), 'details' => is_string($reason) ? mb_substr($reason, 0, 1000) : '') + $told;
    }

    if ($state === 'used') {
        $clock = $context['clock'] ?? 'pg_drawing_3d_clock';

        $by = (($body->reason ?? '') === 'daily_site_drawings_used') ? 'site' : 'licence';

        return array('message' => pg_drawing_3d_used_text($by, (string) call_user_func($clock, (int) ($context['now'] ?? time()) + $told['wait']))) + $told;
    }

    // A call built wrong is a drawing that failed: asking again changes
    // nothing.
    if (in_array($state, array('failed', 'stopped', 'missing'), true) || ($read['fault'] !== '')) {
        return array('state' => 'failed', 'message' => ($read['fault'] !== '') ? lang('3D drawings cannot be made for now. Try again later.') : lang('The drawing was not finished.')) + $told;
    }

    return array('state' => in_array($state, array('off', 'busy'), true) ? $state : 'away', 'message' => lang('3D drawings cannot be made for now. Try again later.')) + $told;
}

// ── A finished drawing's pixels ──────────────────────────────────────────────

/**
 * The picture of a finished drawing: a final's original, else the picture.
 *
 * @param string $id
 * @param array  $context pg_drawing_3d_call()'s
 * @return array result (pg_drawing_3d_file()'s, or how far the drawing is),
 *               bytes, type (the media type)
 */
function pg_drawing_3d_picture($id, array $context = array())
{
    $kept = pg_drawing_3d_kept($id, $context);
    $answer = $kept->answer ?? null;

    if (!is_array($answer->result->files ?? null)) {
        $read = pg_drawing_3d_read($id, 0, $context);
        $answer = $read['body'];

        if (($read['result'] !== 'done') || !is_array($answer->result->files ?? null)) {
            return array('result' => ($read['result'] === 'done') ? 'failed' : $read['result'], 'bytes' => '', 'type' => '');
        }
    }

    $files = array();

    foreach ($answer->result->files as $file) {
        if (($file instanceof stdClass) && is_string($file->what ?? null)) {
            $files[$file->what] = $file;
        }
    }

    $file = $files['original'] ?? $files['picture'] ?? null;

    if ($file === null) {
        return array('result' => 'failed', 'bytes' => '', 'type' => '');
    }

    $read = pg_drawing_3d_file((string) $id, $file, $context);

    return array('result' => $read['result'], 'bytes' => $read['bytes'], 'type' => is_string($file->type ?? null) ? $file->type : '');
}

// ── A document that still waits ──────────────────────────────────────────────

/**
 * The layers of a document, the open scene's and the closed scenes', that
 * wait for a full size. Pure.
 *
 * @param mixed $doc decoded as objects
 * @return stdClass[]
 */
function pg_drawing_3d_wanted($doc)
{
    $lists = array($doc->layers ?? null);
    $wanted = array();

    foreach (is_array($doc->scenes ?? null) ? $doc->scenes : array() as $scene) {
        $lists[] = $scene->layers ?? null;
    }

    foreach ($lists as $layers) {
        foreach (is_array($layers) ? $layers : array() as $layer) {
            $field = $layer->drawing3d ?? null;

            if (($field instanceof stdClass) && is_string($field->want ?? null) && ($field->want !== '') && is_string($field->scene ?? null)) {
                $wanted[] = $layer;
            }
        }
    }

    return $wanted;
}

/**
 * The full sizes a document waits for, put in their drafts' places before
 * the server uses it, in every scene. A refused or failed one leaves the
 * draft as the picture it is; one that is not ready in time, or that the
 * day has no room for, is waited for on.
 *
 * Nothing holds a session while it waits: with one open, only what is ready
 * at once is taken.
 *
 * @param mixed    $doc     decoded as objects; its layers are changed
 * @param callable $keep    keeps a picture: ($bytes, $type, $name) gives id
 *                          and url, or null; type is a media type
 * @param int      $seconds the most it waits, all drawings together
 * @param array    $context pg_drawing_3d_call()'s; session (whether one is
 *                          open)
 * @return int how many layers changed
 */
function pg_drawing_3d_settle($doc, $keep, $seconds = 20, array $context = array())
{
    $wanted = pg_drawing_3d_wanted($doc);

    if (!$wanted || !pg_drawing_3d_offered($context)) {
        return 0;
    }

    $left = ($context['session'] ?? (session_status() === PHP_SESSION_ACTIVE)) ? 0 : max(0, (int) $seconds);
    $orders = array();
    $changed = 0;

    // All are ordered first, so they are drawn while the first is waited for.
    foreach ($wanted as $layer) {
        $key = $layer->drawing3d->scene;
        $orders[$key] = $orders[$key] ?? pg_drawing_3d_order('final', $key, array(), 0, $context);
    }

    foreach ($orders as $key => $read) {
        while (($read['result'] === 'running') && ($left > 0)) {
            $wait = min(5, $left);
            $left -= $wait;
            $read = pg_drawing_3d_read($read['id'], $wait, $context);
        }

        $told = pg_drawing_3d_told($read, $context);
        $file = null;

        if ($told['state'] === 'done') {
            $picture = pg_drawing_3d_picture($told['id'], $context);
            $names = (array) ($told['field']['name'] ?? array());
            $file = ($picture['result'] === 'ok') ? call_user_func($keep, $picture['bytes'], $picture['type'], (string) ($names['en'] ?? reset($names))) : null;
        }

        foreach ($wanted as $layer) {
            if ((string) $layer->drawing3d->scene !== (string) $key) {
                continue;
            }

            if ($file !== null) {
                $layer->src = $file['url'];
                $layer->fileId = (int) $file['id'];
                $layer->drawing3d = (object) $told['field'];
                $changed++;
            } elseif (in_array($told['state'], array('refused', 'failed'), true)) {
                unset($layer->drawing3d->want);
                $changed++;
            }
        }
    }

    return $changed;
}

// ── The Artifact Canvas's side ───────────────────────────────────────────────

/**
 * What the canvas is told of 3D drawings: the panel's language, for the
 * names of things. null while they are not offered: nothing of them shows.
 *
 * @return array|null
 */
function pg_image_editor_drawing3d_config()
{
    return pg_drawing_3d_offered() ? array('lang' => defined('SOFTWARE_LANGUAGE') ? (string) SOFTWARE_LANGUAGE : 'en') : null;
}

/**
 * The part "3D drawing" of a picture's panel: labels.
 *
 * @return array key => translated text
 */
function pg_image_editor_strings_drawing3d()
{
    return array(
        'drawing3dPart'    => lang('3D drawing'),
        'drawing3dDraft'   => lang('Draft'),
        'drawing3dDrawing' => lang('Drawing…'),
        'drawing3dFinal'   => lang('Drawing in full size…'),
        'drawing3dFull'    => lang('Full size'),
        'drawing3dDetails' => lang('Details'),
        'drawing3dAgain'   => lang('Draw again'),
        'drawing3dAway'    => lang('3D drawings cannot be made for now. Try again later.'),
        'drawing3dFailed'  => lang('The drawing was not finished.'),
    ) + pg_image_editor_strings_drawing3d_things();
}

/**
 * An answer of the canvas's 3D actions.
 *
 * @param array $told pg_drawing_3d_told()'s
 * @return array array(payload, HTTP status)
 */
function pg_image_editor_drawing3d_answer($told)
{
    return array(array('status' => 'success', 'drawing' => $told), 200);
}

/**
 * Action drawing3d_order: a drawing ordered, a draft waited for a moment, a
 * full size answered at once with its id. Any signed-in user of the canvas,
 * as a free photo.
 *
 *   { kind: draft|final, scene: JSON text, change?: JSON text }
 *     -> { status, drawing: pg_drawing_3d_told()'s }
 *
 * @return array array(payload, HTTP status)
 */
function pg_image_editor_action_drawing3d_order($request, $user)
{
    $kind = (($request['kind'] ?? '') === 'final') ? 'final' : 'draft';
    $read = array('id' => '', 'result' => 'busy', 'wait' => 60, 'body' => new stdClass(), 'fault' => '');

    if (!function_exists('waf_rate_exceeded') || !waf_rate_exceeded('drawing_3d|' . (int) $user['id'], 'drawing_3d', PG_DRAWING_3D_PER_MINUTE, 60)) {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }

        // Text, never the request's arrays: an empty {} would go out as [].
        $text = function ($name) use ($request) {
            return (is_string($request[$name] ?? null) && (strlen($request[$name]) <= PG_DRAWING_3D_SCENE_BYTES)) ? $request[$name] : '';
        };
        $read = pg_drawing_3d_order($kind, $text('scene'), isset($request['change']) ? array('change' => $text('change')) : array(), ($kind === 'draft') ? 5 : 0);
    }

    return pg_image_editor_drawing3d_answer(pg_drawing_3d_told($read));
}

/**
 * Action drawing3d_read: how far an ordered drawing is, waited for up to
 * five seconds.
 *
 *   { id: string } -> { status, drawing: pg_drawing_3d_told()'s }
 *
 * @return array array(payload, HTTP status)
 */
function pg_image_editor_action_drawing3d_read($request, $user)
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }

    return pg_image_editor_drawing3d_answer(pg_drawing_3d_told(pg_drawing_3d_read($request['id'] ?? null, 5)));
}

/**
 * Action drawing3d_picture: a finished drawing's picture, its bytes.
 *
 *   { id: string } -> the picture
 *
 * @return array array(payload, HTTP status)
 */
function pg_image_editor_action_drawing3d_picture($request, $user)
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }

    $picture = is_string($request['id'] ?? null) ? pg_drawing_3d_picture($request['id']) : array('result' => 'missing');

    if ($picture['result'] !== 'ok') {
        return pg_image_editor_refusal(lang('The drawing was not finished.'));
    }

    return array(array('data' => $picture['bytes'], 'type' => $picture['type']), 200);
}
