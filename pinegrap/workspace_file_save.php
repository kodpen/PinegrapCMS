<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - where the image editor writes a picture edited in a
 * conversation. The editor (assets/js/pg_image_editor.js, save.url) posts
 * what it posts for a save, the document and the overlay, as JSON; the
 * picture is drawn here from the message's file (pg_image_editor_render())
 * and the message and what to do with the picture ride in the address:
 *
 *   workspace_file_save.php?message=<id>&as=replace|send
 *     { token, doc, overlay?, colour? } -> { status, mode, name, url, message_id }
 *
 * 'replace' puts the edited picture in the place of the one in the person's
 * own message and keeps the old one as an earlier version; 'send' posts it as
 * the person's own message in reply, the original staying as it is. The rules
 * are in includes/workspace/file_edits.php.
 *
 * A canvas (includes/workspace/canvas.php) is an artboard the editor draws
 * itself: its body carries the PNG (picture) in place of the overlay, and
 * the document is kept beside the file written, so it opens with its layers
 * again:
 *
 *   workspace_file_save.php?channel=<id>   a new canvas posted in a channel
 *     { token, doc, picture, name?, photo? } -> { status, mode: 'new', name, url, message_id }
 *     &table=<id> (the Data screen's "Show on a canvas"): only into the
 *     table's own channel, by someone who reads the table and may post
 *     there; a canvas holding a data layer of it binds it for reading
 *     photo: the layer a photo of Files became when sent as a canvas; its
 *     picture over the Workspace file size is refused before the post
 *   workspace_file_save.php?note=<id>      a new canvas kept for a note
 *     { token, doc, picture, name? } -> { status, mode: 'new', id, name, url }
 *   workspace_file_save.php?note=<id>&file=<stored name>   a canvas of the
 *     note's own folder: { token, action: 'canvas' } -> { status, doc } as
 *     for a message; a save { token, doc, picture } writes the canvas drawn
 *     again as a new file of the note -> { status, mode: 'replace', id,
 *     name, url }, and the screen links it in the old one's place. The old
 *     file stays in the folder, linked from the note's earlier version.
 *   workspace_file_save.php?message=<id>   with doc.artboard: as above, the
 *     canvas drawn again replacing or answering the message's picture
 *   A canvas's pictures from this computer (pictures [{id, data, name}])
 *   are kept as files in its file's folder, their layers pointed at them,
 *   and answered as pictures (layer id => {id, url}).
 *   Every save of a canvas answers kept, why and why_text too: whether its
 *   layers were kept beside the picture, and the reason when not, which the
 *   screen that opened the editor shows.
 *   workspace_file_save.php?message=<id>   { token, action: 'canvas' }
 *     -> { status, file_id, version, doc }: the canvas document the
 *     message's picture was drawn from, or null. &opened=<file_id>&version=
 *     on the save with as=replace: refused when the message holds another
 *     file or a newer version of it by then
 *   workspace_file_save.php?message=<id>   { token, action: 'canvas_data' }
 *     -> { status, reads }: the rows of each table the canvas's data layers
 *     name, read with the reader's rights (a card drawing it again)
 *   workspace_file_save.php?message=<id>   { token, action: 'canvas_picture',
 *     version, picture } -> { status, url }: the PNG a member's browser drew
 *     of an agent's canvas still pending, taken once from a member who may
 *     write in the channel; 409 once drawn or changed since
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');

// Answered in JSON before validate_user(), which sends a signed-out request
// to the sign-in page: the canvas could then only say that it was not saved.
if (!defined('USER_LOGGED_IN') || !USER_LOGGED_IN) {
    http_response_code(401);
    header('Content-Type: application/json; charset=utf-8');
    echo encode_json(array('status' => 'error', 'code' => 'session', 'message' => lang('You are signed out, so nothing was saved. What you wrote stays on this page. Sign in again in a new tab, come back here and save again.')));
    exit();
}

$user = validate_user();

header('Content-Type: application/json; charset=utf-8');

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
pg_picture_load();

/**
 * Answers with an error and stops. Every answer is JSON: the editor shows
 * the message in its footer.
 *
 * @param string $message
 * @param int    $status
 * @param string $code    'token' for a stale form token: the page renews it and sends again
 */
function ws_file_save_refuse($message, $status = 200, $code = '')
{
    http_response_code($status);
    echo encode_json(array('status' => 'error', 'message' => $message) + (($code !== '') ? array('code' => $code) : array()));
    exit();
}

$body = file_get_contents('php://input');

if (trim((string) $body) === '') {
    if ((int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        ws_file_save_refuse(lang(array('string' => 'The file is larger than {var:1} MB.', 'vars' => (int) floor(ws_upload_max_bytes() / 1048576))), 413);
    }

    ws_file_save_refuse(lang('Invalid request.'));
}

$request = json_decode($body, true);
// The document once more as objects, to be kept as the editor sent it (an
// empty {} stays an object).
$objects = json_decode($body);
$doc_object = (is_object($objects) && isset($objects->doc)) ? $objects->doc : null;
unset($body, $objects);

if (!is_array($request)) {
    ws_file_save_refuse(lang('Invalid request.'));
}

// The keys read as text or a number. One sent as a list or an object counts
// as not given, where (string) logged "Array to string conversion" and (int)
// read the version as 1.
foreach (array('token', 'action', 'name', 'photo', 'version', 'picture') as $file_save_key) {
    if (isset($request[$file_save_key]) && !is_scalar($request[$file_save_key])) {
        unset($request[$file_save_key]);
    }
}

// The JSON body never fills $_POST, so the token is compared here.
$token = (string) ($request['token'] ?? '');

if ((($_SESSION['software']['token'] ?? '') === '') || !hash_equals((string) $_SESSION['software']['token'], $token)) {
    ws_file_save_refuse(lang('Sorry, we could not accept your request because it appears that your session expired or you logged out.'), 403, 'token');
}

if (!ws_ready() || !ws_enabled()) {
    ws_file_save_refuse(lang('The workspace is not switched on.'));
}

$viewer = ws_viewer($user);

if (!$viewer['member']) {
    ws_file_save_refuse(lang('Access denied.'), 403);
}

session_write_close();

$canvas = ws_canvas_is_doc($request['doc'] ?? null);

// A new canvas kept for a note: linked in the note by the screen.
if (isset($_GET['note'])) {
    $note = ws_note_for($viewer, (int) $_GET['note'], 'edit');

    if (!$note) {
        ws_file_save_refuse(lang('That note could not be found.'));
    }

    // Behind the person's closed notes lock (includes/workspace/note_lock.php).
    $locked = function_exists('ws_note_lock_gate') ? ws_note_lock_gate($viewer, $note) : '';

    if ($locked !== '') {
        ws_file_save_refuse($locked);
    }

    // A canvas already in the note: only a file of the note's own folder.
    $edited = null;

    if (isset($_GET['file'])) {
        $folder_id = ws_note_folder_id($note, 0, false);
        $edited = ($folder_id > 0)
            ? db_item("SELECT id, name FROM files WHERE name = '" . e((string) $_GET['file']) . "' AND folder = '" . (int) $folder_id . "'")
            : null;

        if (!$edited) {
            ws_file_save_refuse(lang('The file could not be found.'));
        }

        if (($request['action'] ?? '') === 'canvas') {
            echo encode_json(array('status' => 'success', 'doc' => ws_canvas_open_doc((int) $edited['id'])));
            exit();
        }
    }

    $picture = $canvas ? ws_canvas_picture($request) : array('error' => lang('Invalid request.'), 'data' => '');

    if ($picture['error'] !== '') {
        ws_file_save_refuse($picture['error']);
    }

    $result = ws_note_file_store_bytes($viewer, $note, ws_canvas_file_name($request['name'] ?? ''), $picture['data']);

    if (!$result['ok']) {
        ws_file_save_refuse($result['error']);
    }

    $kept = ws_canvas_keep($result['id'], $doc_object, $viewer['id'], $request['pictures'] ?? null, $request['turns'] ?? null);

    echo encode_json(array('status' => 'success', 'mode' => $edited ? 'replace' : 'new', 'id' => (int) $result['id'], 'name' => $result['name'], 'url' => $result['url']) + $kept);
    exit();
}

// A new canvas posted in a channel as the person's own message.
if (isset($_GET['channel'])) {
    $channel = ws_channel((int) $_GET['channel']);

    if (!$channel || !ws_can_read_channel($viewer, $channel)) {
        ws_file_save_refuse(lang('Access denied.'), 403);
    }

    // A table shown on a canvas: refused before anything is posted.
    $shown = isset($_GET['table']) ? (int) $_GET['table'] : 0;

    if (isset($_GET['table'])) {
        $show = pg_image_editor_data_show_check($viewer, $shown, (int) $channel['id']);

        if ($show['code'] !== '') {
            ws_file_save_refuse(pg_image_editor_data_show_text($show['code']), 403);
        }
    }

    $picture = $canvas ? ws_canvas_picture($request) : array('error' => lang('Invalid request.'), 'data' => '');

    if ($picture['error'] !== '') {
        ws_file_save_refuse($picture['error']);
    }

    // A photo sent as a canvas: its picture must be kept beside it, or the
    // canvas would arrive flat; refused before anything is posted.
    $photo = ws_canvas_photo_refusal($request['pictures'] ?? null, (string) ($request['photo'] ?? ''), ws_upload_max_bytes());

    if ($photo !== '') {
        ws_file_save_refuse($photo);
    }

    $result = ws_message_send_file_bytes($viewer, $channel, '', ws_canvas_file_name($request['name'] ?? ''), $picture['data']);

    if (!$result['ok']) {
        ws_file_save_refuse($result['error']);
    }

    $saved = ws_message((int) $result['message_id']);
    $kept = $saved ? ws_canvas_keep((int) $saved['file_id'], $doc_object, $viewer['id'], $request['pictures'] ?? null, $request['turns'] ?? null) : ws_canvas_kept_answer(array(), '');

    if ($saved && ($shown > 0) && pg_image_editor_data_doc_shows($request['doc'] ?? null, $shown)) {
        pg_image_editor_data_show_bind((int) $result['message_id'], $shown, (int) $viewer['id']);
    }

    $stored = $saved ? (string) db_value("SELECT name FROM files WHERE id = '" . (int) $saved['file_id'] . "'") : '';

    echo encode_json(array(
        'status'     => 'success',
        'mode'       => 'new',
        'name'       => $saved ? (string) $saved['file_name'] : '',
        'url'        => ($stored !== '') ? PATH . encode_url_path($stored) : '',
        'message_id' => (int) $result['message_id'],
    ) + $kept);
    exit();
}

$target = ws_file_edit_target($viewer, (int) ($_GET['message'] ?? 0), 'image', (($_GET['part'] ?? '') === 'drawing') ? 'drawing' : '');

if (!is_array($target)) {
    ws_file_save_refuse($target);
}

list($message, $channel) = $target;

// The picture of an agent's canvas, drawn by a member's browser while it is
// pending; taken once (ws_canvas_picture_take()).
if (($request['action'] ?? '') === 'canvas_picture') {
    $taken = ws_canvas_picture_take($viewer, $message, $channel, (int) ($request['version'] ?? 0), $request['picture'] ?? '');

    if (!$taken['ok']) {
        ws_file_save_refuse($taken['error'], $taken['status']);
    }

    echo encode_json(array('status' => 'success', 'url' => $taken['url']));
    exit();
}

// Before the editor opens a picture of the conversation: the canvas it was
// drawn from, if it was one.
if (($request['action'] ?? '') === 'canvas') {
    // The version is read first: a change landing between the two is then
    // refused at the save, not covered by it.
    $opened = ws_canvas_version((int) $message['file_id']);

    echo encode_json(array('status' => 'success', 'file_id' => (int) $message['file_id'], 'version' => $opened, 'doc' => ws_canvas_open_doc((int) $message['file_id'])));
    exit();
}

$as = (($_GET['as'] ?? '') === 'replace') ? 'replace' : 'send';
$newest = ws_canvas_version((int) $message['file_id']);

// Saved over a newer version than the editor was opened on (a connected
// application, an agent, another tab), the edit would replace it unseen.
if (($as === 'replace') && ws_file_edit_stale($message, (int) ($_GET['opened'] ?? 0), (int) ($_GET['version'] ?? 0), $newest)) {
    ws_file_save_refuse(lang('This file was changed meanwhile. Open it again to see its newest version.'));
}

// The rows a canvas card's data layers show, each table read with this
// reader's rights; the card draws the canvas again from them and keeps
// nothing.
if (($request['action'] ?? '') === 'canvas_data') {
    echo encode_json(array('status' => 'success', 'reads' => (object) pg_image_editor_data_card_reads($viewer, ws_canvas_open_doc((int) $message['file_id']))));
    exit();
}

if ($canvas) {
    // The canvas drawn again: its PNG is the picture.
    $picture = ws_canvas_picture($request);
    $picture['extension'] = 'png';
} else {
    $stored_name = (string) db_value("SELECT name FROM files WHERE id = '" . (int) $message['file_id'] . "'");
    // The editor reads the picture it was opened on, which may be a copy of
    // a file in the object store; the result is posted as a new file.
    $picture = pg_image_editor_render(pg_file_reader_path($stored_name), $request);
}

// The pictures from this computer, kept as files once the canvas is written.
$pictures = $request['pictures'] ?? null;
$turns = $request['turns'] ?? null;
unset($request);

if ($picture['error'] !== '') {
    ws_file_save_refuse($picture['error']);
}

$extension = $picture['extension'];
// A canvas has no redaction to burn in.
$redacted = !empty($picture['redacted']);
$mime = array('jpg' => 'jpeg', 'png' => 'png', 'webp' => 'webp', 'gif' => 'gif');
$data = 'data:image/' . $mime[$extension] . ';base64,' . base64_encode($picture['data']);
unset($picture);

$name = ws_file_edit_name($message['file_name'], $extension);

if ($as === 'replace') {
    $result = ws_message_file_replace($viewer, $message, $channel, $name, $data, $redacted);
    $message_id = (int) $message['id'];
} else {
    $result = ws_message_file_send($viewer, $message, $channel, $name, $data);
    $message_id = (int) ($result['message_id'] ?? 0);
}

if (!$result['ok']) {
    ws_file_save_refuse($result['error']);
}

$saved = ws_message($message_id);
$stored = $saved ? (string) db_value("SELECT name FROM files WHERE id = '" . (int) $saved['file_id'] . "'") : '';

$kept = ($canvas && $saved) ? ws_canvas_keep((int) $saved['file_id'], $doc_object, $viewer['id'], $pictures, $turns, ($as === 'replace') ? $newest : 0) : ws_canvas_kept_answer(array(), '');

echo encode_json(array(
    'status'     => 'success',
    'mode'       => $as,
    'name'       => $saved ? (string) $saved['file_name'] : $name,
    'url'        => ($stored !== '') ? PATH . encode_url_path($stored) : '',
    'message_id' => $message_id,
) + $kept);
