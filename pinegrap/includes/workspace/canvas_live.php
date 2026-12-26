<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The open Artifact Canvas takes an assistant's operations while the
 * assistant still works (change_canvas; Claude's canvas-steps). The call
 * leaves the checked operations as an ask in the request's work file and
 * waits; the talk's sync names the ask, the canvas that sent the line takes
 * it (once: the first canvas that asks holds it), runs the operations as an
 * answer's are run and says what it refused, with its outline, its picture
 * and its document without pictures; the call then answers all of that, and
 * the check of the drawing (canvas_check.php), to the assistant. Nothing is
 * saved by it.
 *
 * What the canvas did not take in time goes with the answer's line as it
 * did before (ws_talk_canvas_line_ops()). Each of those operations carries
 * the ask it came from, by which a canvas that ran it after all passes over
 * it: never lost, never run twice.
 *
 * The work file's keys: canvas_ask (key "<request>:<n>", n, message, state,
 * by, at, taken_at, ops, and once answered rows, found, was, touched,
 * picture), canvas_late (the canvas did not answer, or was closed: the
 * request's later operations go with the answer), canvas_ran (n, drawings).
 * An ask's state: waiting, taken, done, late (not answered in time).
 *
 * Loaded by its callers: the tool's run (assistant_talk_canvas.php), the
 * talk's sync and the canvas's own action (assistant_panel.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_list.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_look_rounds.php');

/** How long an ask waits to be taken: the look at the screen's own wait. */
if (!defined('WS_CANVAS_LIVE_WAIT')) {
    define('WS_CANVAS_LIVE_WAIT', WS_AI_SCREEN_WAIT);
}

/** How long a canvas that took it has to answer (photos, its picture). */
if (!defined('WS_CANVAS_LIVE_RUN')) {
    define('WS_CANVAS_LIVE_RUN', 25);
}

/** The most bytes of the document the check reads, and its layers. */
if (!defined('WS_CANVAS_LIVE_DOC')) {
    define('WS_CANVAS_LIVE_DOC', 1500000);
}

if (!defined('WS_CANVAS_LIVE_LAYERS')) {
    define('WS_CANVAS_LIVE_LAYERS', 1000);
}

/* ---------------------------------------------------------------------------
   The ask, as the work file holds it. Pure.
   ------------------------------------------------------------------------ */

/**
 * Whether a request's operations go to the open canvas now: it said that it
 * takes them, and it has not failed to in this request.
 *
 * @param array $file ws_talk_work_file()
 * @return bool
 */
function ws_canvas_live_on($file)
{
    return !empty($file['canvas_asked']['live']) && empty($file['canvas_late']);
}

/**
 * Whether an ask still waits for its canvas.
 *
 * @param array $file
 * @return bool
 */
function ws_canvas_live_open($file)
{
    return in_array($file['canvas_ask']['state'] ?? '', array('waiting', 'taken'), true);
}

/**
 * The work file with a new ask.
 *
 * @param array   $file
 * @param int     $request_id
 * @param int     $message_id the line the request was asked with
 * @param array[] $operations
 * @param float   $now
 * @return array $file
 */
function ws_canvas_live_asked($file, $request_id, $message_id, $operations, $now)
{
    $n = (int) ($file['canvas_ask']['n'] ?? 0) + 1;
    $file['canvas_ask'] = array('key' => (int) $request_id . ':' . $n, 'n' => $n, 'message' => (int) $message_id, 'state' => 'waiting', 'by' => '',
        'at' => $now, 'taken_at' => 0, 'ops' => array_values($operations));

    return $file;
}

/**
 * An ask's operations as they go with the answer, each with its ask's key.
 *
 * @param array $file
 * @return array[]
 */
function ws_canvas_live_unrun($file)
{
    return array_map(function ($op) use ($file) {
        return array('ask' => (string) $file['canvas_ask']['key']) + $op;
    }, array_values(array_filter((array) ($file['canvas_ask']['ops'] ?? array()), 'is_array')));
}

/**
 * The work file once the canvas did not answer: the ask's operations and
 * every later one go with the answer.
 *
 * @param array $file
 * @return array $file
 */
function ws_canvas_live_left($file)
{
    if (ws_canvas_live_open($file)) {
        $file['canvas'] = array_merge(array_values((array) ($file['canvas'] ?? array())), ws_canvas_live_unrun($file));
        $file['canvas_ask'] = array('was_taken' => ($file['canvas_ask']['state'] === 'taken'), 'state' => 'late', 'ops' => array()) + $file['canvas_ask'];
    }

    $file['canvas_late'] = true;

    return $file;
}

/**
 * A canvas takes the ask: the first that comes, and that one again when its
 * answer was lost on the way.
 *
 * @param array  $file by reference
 * @param string $key
 * @param string $by   the canvas's own mark
 * @param float  $now
 * @return array|null operations, first (nothing was run on it before); null
 *                    when there is nothing for it
 */
function ws_canvas_live_take(&$file, $key, $by, $now)
{
    $ask = $file['canvas_ask'] ?? null;

    if (!is_array($ask) || ($ask['key'] !== $key) || ($by === '') || !ws_canvas_live_open($file) || (($ask['state'] === 'taken') && ($ask['by'] !== $by))) {
        return null;
    }

    if ($ask['state'] === 'waiting') {
        $file['canvas_ask'] = array('state' => 'taken', 'by' => $by, 'taken_at' => $now) + $ask;
    }

    return array('operations' => $ask['ops'], 'first' => empty($file['canvas_ran']));
}

/**
 * What a canvas says of the operations it ran, kept. Said after the wait
 * was given up, it takes them off the answer all the same.
 *
 * @param array  $file by reference
 * @param string $key
 * @param string $by
 * @param array  $said rows, asked (the new outline as
 *                     ws_talk_canvas_asked_of() keeps it, or null), found,
 *                     was, touched, picture (its size and scale, or null)
 * @return bool false when the ask is not this canvas's, or was answered
 */
function ws_canvas_live_done(&$file, $key, $by, $said)
{
    $ask = $file['canvas_ask'] ?? null;

    if (!is_array($ask) || ($ask['key'] !== $key) || ($by === '') || ($ask['by'] !== $by) || !in_array($ask['state'], array('taken', 'late'), true)) {
        return false;
    }

    $ops = (array) $ask['ops'];

    if ($ask['state'] === 'late') {
        $ops = array_filter((array) ($file['canvas'] ?? array()), function ($op) use ($key) {
            return ($op['ask'] ?? '') === $key;
        });
        $file['canvas'] = array_values(array_filter((array) ($file['canvas'] ?? array()), function ($op) use ($key) {
            return ($op['ask'] ?? '') !== $key;
        }));
    }

    $file['canvas_ran'] = array(
        'n'        => (int) ($file['canvas_ran']['n'] ?? 0) + count($ops),
        'drawings' => (int) ($file['canvas_ran']['drawings'] ?? 0) + ws_canvas_live_drawings($ops),
    );

    // A line about the layers chosen stays about them: an outline of another
    // scope is not taken over.
    if (is_array($said['asked']) && ($said['asked']['scope'] === ($file['canvas_asked']['scope'] ?? 'canvas'))) {
        $file['canvas_asked'] = $said['asked'] + array('live' => true)
            + (isset($file['canvas_asked']['picture']) ? array('picture' => $file['canvas_asked']['picture']) : array());

        if (is_array($said['picture'])) {
            $file['canvas_asked']['picture'] = $said['picture'];
        }
    }

    $file['canvas_ask'] = array('state' => 'done', 'ops' => array(), 'rows' => $said['rows'], 'found' => $said['found'], 'was' => $said['was'],
        'touched' => $said['touched'], 'picture' => is_array($said['picture'])) + $ask;

    return true;
}

/**
 * The 3D drawings among operations.
 *
 * @param array[] $ops
 * @return int
 */
function ws_canvas_live_drawings($ops)
{
    return count(array_keys(array_column((array) $ops, 'type'), 'drawing3d', true));
}

/* ---------------------------------------------------------------------------
   The wait
   ------------------------------------------------------------------------ */

/**
 * Waits for the open canvas to run the ask just left.
 *
 * @param int           $request_id
 * @param callable|null $stands whether the request still stands; asked
 *                              every two seconds
 * @param int           $wait   seconds until it is taken
 * @param int           $run    seconds it then has
 * @return array state: done (with the ask's rows, found, was, touched and
 *               picture), or late, taken (it took them and did not answer),
 *               shut (the canvas was closed), over (the request ended)
 */
function ws_canvas_live_wait($request_id, $stands = null, $wait = WS_CANVAS_LIVE_WAIT, $run = WS_CANVAS_LIVE_RUN)
{
    $asked_at = microtime(true);
    $looked = $asked_at;

    while (true) {
        $file = ws_talk_work_file($request_id);
        $ask = (array) ($file['canvas_ask'] ?? array());
        // A file read while it is written says nothing yet.
        $state = (string) ($ask['state'] ?? 'waiting');
        $now = microtime(true);

        if ($state === 'done') {
            return $ask;
        }

        if ($state === 'late') {
            return array('state' => 'shut');
        }

        $over = false;

        if ($stands && ($now - $looked >= 2)) {
            $looked = $now;
            $over = !call_user_func($stands);
        }

        if ($over || (($state === 'taken') ? ($now - (float) $ask['taken_at'] >= $run) : ($now - $asked_at >= $wait))) {
            // Given up under the file's lock: a canvas that took it, or
            // answered, a moment before is heard.
            ws_talk_work_file_change($request_id, function ($file) use (&$state, $over) {
                if ($over || (($file['canvas_ask']['state'] ?? '') === $state)) {
                    $file = ws_canvas_live_left($file);
                    $state = 'gone';
                }

                return $file;
            });

            if ($state === 'gone') {
                return array('state' => $over ? 'over' : (((string) $ask['state'] === 'taken') ? 'taken' : 'late'));
            }

            continue;
        }

        usleep(200000);
    }
}

/**
 * The asks an open canvas of the person may take, for the talk's sync.
 *
 * @param int[] $open the person's own open requests in the talk
 * @return array[] key, message (the line the canvas sent)
 */
function ws_canvas_live_asks($open)
{
    $out = array();

    foreach ((array) $open as $id) {
        $file = ws_talk_work_file((int) $id);

        if (ws_canvas_live_open($file)) {
            $out[] = array('key' => (string) $file['canvas_ask']['key'], 'message' => (int) $file['canvas_ask']['message']);
        }
    }

    return $out;
}

/* ---------------------------------------------------------------------------
   What the canvas says
   ------------------------------------------------------------------------ */

/**
 * The document a canvas sends for the check, without its pictures: each
 * layer's plain fields only as plain values. Null for what is none.
 *
 * @param mixed $json
 * @return array|null
 */
function ws_canvas_live_doc($json)
{
    $doc = (is_string($json) && ($json !== '') && (strlen($json) <= WS_CANVAS_LIVE_DOC)) ? json_decode($json, true, 64) : null;

    if (!is_array($doc) || !is_array($doc['artboard'] ?? null) || !is_array($doc['layers'] ?? null)) {
        return null;
    }

    $count = 0;
    $layers = function ($list) use (&$count) {
        $list = array_values(array_filter((array) $list, 'is_array'));
        $count += count($list);

        return array_map(function ($layer) {
            foreach (array('id', 'type', 'name', 'text', 'markup', 'color', 'clipMask', 'align', 'font', 'kind', 'src', 'x', 'y', 'w', 'h', 'rot', 'size', 'weight', 'spacing', 'lineHeight', 'pad', 'opacity', 'radius', 'stroke') as $key) {
                if (isset($layer[$key]) && !is_scalar($layer[$key])) {
                    unset($layer[$key]);
                }
            }

            return $layer;
        }, $list);
    };
    $number = function ($value) {
        return is_numeric($value) ? (float) $value : 0.0;
    };
    $out = array('artboard' => array('width' => $number($doc['artboard']['width'] ?? 0), 'height' => $number($doc['artboard']['height'] ?? 0)), 'layers' => $layers($doc['layers']));

    if (is_array($doc['scenes'] ?? null)) {
        $out['scene'] = is_scalar($doc['scene'] ?? null) ? (string) $doc['scene'] : '';
        $out['scenes'] = array();

        foreach (array_slice(array_filter($doc['scenes'], 'is_array'), 0, 50) as $scene) {
            $out['scenes'][] = array('id' => is_scalar($scene['id'] ?? null) ? (string) $scene['id'] : '', 'layers' => $layers($scene['layers'] ?? array()));
        }
    }

    foreach (array('svgDefs', 'svgRootId') as $key) {
        if (is_string($doc[$key] ?? null)) {
            $out[$key] = $doc[$key];
        }
    }

    return ($count <= WS_CANVAS_LIVE_LAYERS) ? $out : null;
}

/**
 * The faults of a document the canvas sent, its words measured as the
 * canvas draws them (measured, width and height); null when it sent none
 * that can be read.
 *
 * @param mixed $json
 * @return array[]|null ws_canvas_check()
 */
function ws_canvas_live_found($json)
{
    $doc = ws_canvas_live_doc($json);

    if ($doc === null) {
        return null;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_check.php');

    return array_slice(ws_canvas_check($doc, function ($layer) {
        $size = $layer['measured'] ?? null;

        return (is_array($size) && is_numeric($size[0] ?? null) && is_numeric($size[1] ?? null)) ? array((float) $size[0], (float) $size[1]) : null;
    }), 0, WS_LOOK_KEPT);
}

/**
 * The layers of the new outline an assistant needs to go on with: those the
 * operations named and those that were not there before. Pure.
 *
 * @param array   $outline ws_talk_canvas_check()'s
 * @param array   $asked   the canvas as it was (ws_talk_canvas_asked_of())
 * @param array[] $ops
 * @return string[]
 */
function ws_canvas_live_touched($outline, $asked, $ops)
{
    $named = array_map('strval', array_filter(array_column((array) $ops, 'layer'), 'is_scalar'));
    $before = array_map('strval', array_keys((array) ($asked['layers'] ?? array())));
    $lines = array();

    foreach ((array) $outline['layers'] as $layer) {
        if (in_array((string) $layer['id'], $named, true) || in_array((string) $layer['name'], $named, true) || !in_array((string) $layer['id'], $before, true)) {
            $lines[] = $layer['id'] . ' · ' . $layer['kind'] . ' · "' . $layer['name'] . '" · ' . $layer['box'][0] . ', ' . $layer['box'][1] . ', ' . $layer['box'][2] . ' x ' . $layer['box'][3];
        }
    }

    return array_slice($lines, 0, 40);
}

/**
 * The rows a canvas says, one an operation in their order: ok, and for a
 * refused one the words it shows the person. Pure.
 *
 * @param mixed $rows
 * @param int   $count the operations it was given
 * @return array[] ok, text
 */
function ws_canvas_live_rows($rows, $count)
{
    $out = array();

    foreach (array_slice(is_array($rows) ? array_values($rows) : array(), 0, max(0, (int) $count)) as $row) {
        $ok = is_array($row) && !empty($row['ok']);
        $out[] = array('ok' => $ok, 'text' => $ok ? '' : ws_talk_canvas_words(is_array($row) ? ($row['text'] ?? '') : '', 200));
    }

    return $out;
}

/**
 * assistant_talk_canvas: the canvas the person has open takes an ask of
 * their own request (do take), says what it did (do done) or that it was
 * closed (do gone). Only for the person who asked the request, while it is
 * open and they may read its talk; the canvas holds nothing the server
 * would save.
 *
 * @param array $viewer  ws_viewer()
 * @param array $request do; key, by; for done rows, canvas (the outline
 *                       with its picture), doc, was; for gone messages
 * @return array|null what the canvas is told; null when it is not its ask
 */
function ws_canvas_live_action($viewer, $request)
{
    $do = is_string($request['do'] ?? null) ? $request['do'] : '';

    if ($do === 'gone') {
        return ws_canvas_live_gone($viewer, $request['messages'] ?? null);
    }

    $key = is_string($request['key'] ?? null) ? $request['key'] : '';
    $by = (is_string($request['by'] ?? null) && preg_match('/^[a-z0-9]{8,40}$/', $request['by'])) ? $request['by'] : '';
    $id = preg_match('/^([1-9][0-9]{0,9}):[1-9][0-9]{0,5}$/', $key, $found) ? (int) $found[1] : 0;
    $row = ($id > 0) ? ws_canvas_live_request($viewer, $id) : null;

    if (!$row || ($by === '')) {
        return null;
    }

    if ($do === 'take') {
        $taken = null;
        $kept = ws_talk_work_file_change($id, function ($file) use (&$taken, $key, $by) {
            $taken = ws_canvas_live_take($file, $key, $by, microtime(true));

            return $file;
        });

        return $kept ? $taken : null;
    }

    return ($do === 'done') ? ws_canvas_live_said($row, $key, $by, $request) : null;
}

/**
 * The person's own request while it is open, in a talk they may read.
 *
 * @param array $viewer
 * @param int   $id
 * @return array|null
 */
function ws_canvas_live_request($viewer, $id)
{
    $row = db_item("SELECT * FROM ws_ai_requests WHERE id = '" . (int) $id . "' AND requested_by = '" . (int) $viewer['id'] . "' AND status IN ('queued', 'sent', 'running')");
    $channel = $row ? ws_channel((int) $row['channel_id']) : null;

    return ($channel && ws_channel_is_assistant_talk($channel) && ws_can_read_channel($viewer, $channel)) ? $row : null;
}

/**
 * Keeps what the canvas says of the operations it ran: the refused ones,
 * its new outline and picture in the old ones' place, and the faults the
 * check finds in it.
 *
 * @param array  $row
 * @param string $key
 * @param string $by
 * @param array  $request
 * @return array|null
 */
function ws_canvas_live_said($row, $key, $by, $request)
{
    $id = (int) $row['id'];
    $message_id = (int) $row['message_id'];
    $file = ws_talk_work_file($id);
    $ask = (array) ($file['canvas_ask'] ?? array());

    // Asked before anything is read of it, and again under the lock.
    if ((($ask['key'] ?? '') !== $key) || (($ask['by'] ?? '') !== $by) || !in_array($ask['state'], array('taken', 'late'), true)) {
        return null;
    }

    $ops = $ask['ops'] ?: array_values(array_filter((array) ($file['canvas'] ?? array()), function ($op) use ($key) {
        return ($op['ask'] ?? '') === $key;
    }));
    $checked = ws_talk_canvas_check($request['canvas'] ?? null);
    $outline = $checked['ok'] ? $checked['outline'] : null;
    $picture = is_array($outline['picture'] ?? null) ? $outline['picture'] : null;
    $said = array(
        'rows'    => ws_canvas_live_rows($request['rows'] ?? null, count($ops)),
        'asked'   => $outline ? ws_talk_canvas_asked_of($outline) : null,
        'found'   => ws_canvas_live_found($request['doc'] ?? null),
        'was'     => ws_canvas_live_found($request['was'] ?? null),
        'touched' => $outline ? ws_canvas_live_touched($outline, (array) ($file['canvas_asked'] ?? array()), $ops) : array(),
        'picture' => ws_talk_canvas_picture_meta($picture),
    );

    if ($picture && !ws_talk_canvas_picture_write($message_id, $picture['jpeg'])) {
        $said['picture'] = null;
    }

    $kept = false;
    ws_talk_work_file_change($id, function ($file) use (&$kept, $key, $by, $said) {
        $kept = ws_canvas_live_done($file, $key, $by, $said);

        return $file;
    });

    if ($kept && $outline) {
        ws_canvas_live_line_outline($message_id, $outline);
    }

    return $kept ? array('kept' => true) : null;
}

/**
 * The line's outline is the canvas's as it is now, for a run that starts
 * over (edit_hold.php): it would change the canvas again otherwise. The
 * person's notes stay with it where they still can.
 *
 * @param int   $message_id
 * @param array $outline
 * @return void
 */
function ws_canvas_live_line_outline($message_id, $outline)
{
    unset($outline['picture'], $outline['drawings']);
    $old = ws_talk_canvas_line_read('canvas', $message_id);

    if (is_array($old) && !empty($old['notes'])) {
        $noted = ws_talk_canvas_check(array('notes' => $old['notes']) + $outline);
        $outline = $noted['ok'] ? $noted['outline'] : $outline;
    }

    ws_talk_canvas_outline_write($message_id, $outline);
}

/**
 * The canvas was closed: a call that waits for it ends, and the requests
 * its lines asked wait for it no more.
 *
 * @param array $viewer
 * @param mixed $messages the lines it sent that have no answer yet
 * @return array
 */
function ws_canvas_live_gone($viewer, $messages)
{
    $ids = array_filter(array_map('intval', array_slice(is_array($messages) ? array_filter($messages, 'is_scalar') : array(), 0, 20)));

    foreach ($ids ? (array) db_values("SELECT id FROM ws_ai_requests WHERE message_id IN (" . implode(',', $ids) . ") AND requested_by = '" . (int) $viewer['id'] . "' AND status IN ('queued', 'sent', 'running')") : array() as $id) {
        if (!empty(ws_talk_canvas_asked((int) $id)['live'])) {
            ws_talk_work_file_change((int) $id, function ($file) {
                return array('canvas_shut' => true) + ws_canvas_live_left($file);
            });
        }
    }

    return array('kept' => true);
}

/* ---------------------------------------------------------------------------
   What the assistant is told
   ------------------------------------------------------------------------ */

/**
 * Waits for the operations a call just left with the open canvas, and tells
 * what became of them.
 *
 * @param array   $row   the request
 * @param array   $state by reference: images_asked, canvas_now, look_turns,
 *                       looked
 * @param int     $count how many operations the call left
 * @param bool    $sees  whoever asked reads pictures
 * @param bool    $claude its words name the request's routes
 * @return array ok, operations (how many the canvas ran), refused, layers,
 *               look, faults, mend, shown, looked, note; error when the
 *               canvas was closed
 */
function ws_canvas_live_run($row, &$state, $count, $sees, $claude = false)
{
    $id = (int) $row['id'];
    $said = ws_canvas_live_wait($id, function () use ($id) {
        return (int) db_value("SELECT COUNT(*) FROM ws_ai_requests WHERE id = '" . $id . "' AND status IN ('queued', 'sent', 'running')") === 1;
    });

    if ($said['state'] !== 'done') {
        return ws_canvas_live_shut($id) ? array('error' => ws_canvas_live_unheard('shut'))
            : array('ok' => true, 'operations' => (int) $count, 'note' => ws_canvas_live_unheard($said['state']));
    }

    $version = (int) $said['n'];

    // Whatever is shown from here on, the line's picture is of an older
    // canvas once this one was kept in its place.
    if ($said['picture']) {
        $state['canvas_now'] = $version;
    }

    $refused = array();

    foreach ($said['rows'] as $n => $one) {
        if (!$one['ok']) {
            $refused[] = 'Operation ' . $n . ': ' . (($one['text'] !== '') ? $one['text'] : 'refused.');
        }
    }

    $message_id = (int) $row['message_id'];
    $was = (array) $said['was'];
    $look = ws_look_take($row, $state, 'open:' . $message_id, 'canvas', $version, (array) $said['found'], $said['picture'] && $sees, function () use ($was) {
        return $was;
    });

    if ($look['shown'] && !$claude) {
        $state['images_asked'][] = array('message_id' => $message_id, 'file_id' => 0, 'name' => 'canvas', 'after' => $version);
    }

    return array('ok' => true, 'operations' => count($said['rows']) - count($refused))
        + ($refused ? array('refused' => $refused) : array())
        + ($said['touched'] ? array('layers' => $said['touched']) : array())
        + ws_canvas_live_told($look, $refused, is_array($said['found']), (bool) $said['picture'], $sees, $claude ? $id : 0)
        + array('note' => 'They are on the person\'s open canvas now, each one step they can undo; nothing is saved until they press Save.');
}

/**
 * Whether the person closed the canvas while the request ran.
 *
 * @param int $request_id
 * @return bool
 */
function ws_canvas_live_shut($request_id)
{
    return !empty(ws_talk_work_file($request_id)['canvas_shut']);
}

/**
 * What an assistant is told when the canvas did not say how it went. Pure.
 *
 * @param string $why late, taken, shut or over
 * @return string
 */
function ws_canvas_live_unheard($why)
{
    $why = ($why === 'over') ? 'late' : $why;
    $words = array(
        'late'  => 'The person\'s canvas did not take the operations in time. They are kept and applied to it when your answer arrives, if it is still open; what it then refuses is listed to the person. Do not send them again, and do not say that you have seen the result.',
        'taken' => 'The person\'s canvas took the operations but did not say in time how they went. Do not send them again, and do not say that you have seen the result.',
        'shut'  => 'The person has closed the canvas, so the operations were not applied and nothing on it was saved by you. Send no more of them; say in your answer that the canvas was closed before the change reached it.',
    );

    return $words[$why] ?? $words['late'];
}

/**
 * What an assistant is told of the look at the open canvas. Pure but for
 * lang().
 *
 * @param array    $look     ws_look_take()
 * @param string[] $refused
 * @param bool     $checked  the drawing was checked
 * @param bool     $pictured the canvas sent its picture
 * @param bool     $sees
 * @param int      $request  Claude's request, whose route gives the picture; 0 for one it is shown to
 * @return array look, faults, mend, shown, looked
 */
function ws_canvas_live_told($look, $refused, $checked, $pictured, $sees, $request)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_check_lines.php');

    $told = array();
    $tool = $request ? 'POST /workspace/claude/requests/' . $request . '/canvas-steps' : 'change_canvas';

    if ($refused) {
        $told[] = 'The canvas did not take what "refused" lists; the rest is done.' . ($look['over'] ? ' Say so in your answer.' : ' Send those in a way it takes, or say in your answer what was not done and why.');
    }

    if ($look['shown']) {
        $told[] = ($request ? 'GET /workspace/claude/requests/' . $request . '/canvas-picture reads the canvas as it is now' : 'The canvas is shown to you with the next turn as it is now') . ': look whether it is what was asked and everything on it can be read; answer after that.';
    } elseif (!$sees) {
        $told[] = 'You cannot see this canvas' . ($checked ? ': its layers were checked for you.' : '.');
    } elseif (!$pictured) {
        $told[] = 'No picture of the canvas came back, so it was not looked at.';
    }

    if ($look['mend']) {
        $told[] = 'The check found what "faults" lists. Mend it now with ' . $tool . ', leave what was asked to be so, then answer.';
    } elseif ($look['over'] && $look['found']) {
        $told[] = 'Both rounds of looking and mending are used up: change it no further on your own, and say in your answer, in the person\'s words, what "faults" says is left.';
    } elseif ($checked && !$look['found']) {
        $told[] = 'The check of its layers found no fault.';
    }

    return array('look' => implode(' ', $told))
        + ($look['found'] ? array('faults' => ws_canvas_check_lines($look['found'], true)) : array())
        // Words written before the canvas answered would tell of what is not there.
        + (($look['mend'] || $refused) ? array('mend' => true) : array())
        + ($look['shown'] ? array('shown' => true) : array())
        + array('looked' => 1);
}
