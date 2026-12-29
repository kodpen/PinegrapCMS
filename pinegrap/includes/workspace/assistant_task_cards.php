<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - what an assistant makes on a task: a picture, a canvas, a
 * video, a document and a live page.
 *
 * Every file joins the task as one a person adds (ws_task_file_add()): it is
 * posted in the task's channel as the assistant's, with the right of the
 * person who asked, and tagged at the end of the task's description. That
 * right is asked again when the file is kept, not only when it was asked
 * for. What an open tab still has to draw is no file yet, only a piece on
 * the asker's list (assistant_talk_pieces.php), so one that ends leaves
 * nothing behind but its sentence. A document stays in the request's work
 * file.
 *
 * The cards stand under the run that made them, for whoever may see the task
 * (ws_ai_made_of(), assistant_channel_cards.php); a live page is the card of
 * the channel's message that carries it.
 *
 * Files only: no table or column.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** How long a tab's finished piece is being kept before another may, seconds. */
if (!defined('WS_AI_TASK_KEEP_SECONDS')) {
    define('WS_AI_TASK_KEEP_SECONDS', 120);
}

/** The most files of a task an assistant is told of. */
if (!defined('WS_AI_TASK_FILES_TOLD')) {
    define('WS_AI_TASK_FILES_TOLD', 30);
}

/* ---------------------------------------------------------------------------
   The right to add a file
   ------------------------------------------------------------------------ */

/**
 * Why the assistant that runs a request may not post in the task's channel;
 * '' when it may. Asked of the request, not of the loop that runs: a tab
 * brings a finished piece after the run ended.
 *
 * @param array $row     ws_ai_requests
 * @param array $task
 * @param array $channel the task's channel
 * @return string
 */
function ws_ai_task_channel_problem($row, $task, $channel)
{
    $agent = (string) ($row['agent'] ?? 'claude');

    if (ws_assistant_is_agent($agent)) {
        return (string) ws_agent_task_problem($agent, $task);
    }

    if ($agent === 'ai') {
        return ws_ai_channel_allowed($channel) ? '' : lang('Pinegrap AI may not be asked in the channel of this task.');
    }

    return ws_claude_channel_allowed($channel) ? '' : lang('Claude may not be asked in the channel of this task.');
}

/**
 * Why nothing drawn for a request can be attached to its task now, '' when
 * it can: the task is there, the person who asked may change it and post in
 * its channel, the assistant may post there, and the tags fit.
 *
 * @param array|null $asker ws_ai_viewer() of the person who asked
 * @param array      $row   ws_ai_requests, of a task
 * @param int        $more  files on their way to the same task
 * @return string
 */
function ws_ai_task_add_refusal($asker, $row, $more = 0)
{
    if (!$asker) {
        return lang('The person who asked is no longer a member of the workspace.');
    }

    $refused = ws_task_file_send_refusal($asker, array('task_id' => (int) $row['task_id'], 'task_files' => (int) $more));

    if ($refused !== '') {
        return $refused;
    }

    $task = ws_task((int) $row['task_id']);
    $channel = ($task && ((int) $task['channel_id'] > 0)) ? ws_channel($task['channel_id']) : null;

    if (!is_array($channel)) {
        return lang('A file is added to a task of a channel: this task stands in none.');
    }

    if (!ws_can_post_channel($asker, $channel)) {
        return lang('You cannot post in that channel.');
    }

    return ws_ai_task_channel_problem($row, $task, $channel);
}

/**
 * How many of a person's pieces wait to join a task.
 *
 * @param int $user_id
 * @param int $task_id
 * @return int
 */
function ws_ai_task_pieces_waiting($user_id, $task_id)
{
    return count(array_filter(ws_talk_pieces_read((int) $user_id), function ($piece) use ($task_id) {
        return ((int) ($piece['task'] ?? 0) === (int) $task_id) && ((int) ($piece['file_id'] ?? 0) === 0);
    }));
}

/**
 * What the assistant is told when nothing can be attached, with what can be
 * done instead. Pure.
 *
 * @param string $error ws_ai_task_add_refusal()'s sentence
 * @return string
 */
function ws_ai_task_refused($error)
{
    return (string) $error . ' Nothing was drawn or saved elsewhere. Tell the person so in your answer, and that they can ask you for a document here or for the same in their own talk with you.';
}

/* ---------------------------------------------------------------------------
   A file joins the task
   ------------------------------------------------------------------------ */

/**
 * Attaches what an assistant made to the request's task, as a person's file
 * is, with the asker's rights as they are now.
 *
 * @param array|null $asker
 * @param array      $row   ws_ai_requests, of a task
 * @param array      $file  ws_task_file_add()'s: name and bytes, or name and kept
 * @param string     $words beside it in the channel
 * @return array ok, error, file_id, message_id
 */
function ws_ai_task_file_add($asker, $row, $file, $words = '')
{
    $refused = ws_ai_task_add_refusal($asker, $row);

    if ($refused !== '') {
        return array('ok' => false, 'error' => $refused, 'file_id' => 0, 'message_id' => 0);
    }

    $app = ws_talk_assistant_app((string) ($row['agent'] ?? 'claude'));

    return ws_task_file_add($asker, ws_task((int) $row['task_id']), $file, false, array('app_id' => (int) ($app['id'] ?? 0), 'words' => (string) $words));
}

/**
 * A drawn picture attached to the task with its layers, and named in the
 * request's work file for its card.
 *
 * @param array|null $asker
 * @param array      $row
 * @param array      $picture name, doc (object), png, width, height, texts
 * @return array error ('' when kept), file_id, name, layers, left (names of
 *               the pictures the answer no longer shows)
 */
function ws_ai_task_picture_add($asker, $row, $picture)
{
    $added = ws_ai_task_file_add($asker, $row, array('name' => $picture['name'], 'bytes' => $picture['png']));

    if (!$added['ok']) {
        return array('error' => (string) $added['error'], 'file_id' => 0, 'name' => '', 'layers' => false);
    }

    $file_id = (int) $added['file_id'];
    $name = (string) db_value("SELECT name FROM files WHERE id = '" . $file_id . "'");

    pg_picture_load();

    $layers = pg_image_editor_canvas_keep($file_id, json_decode((string) json_encode($picture['doc'])), (int) $asker['id'], 'agent', false);
    $kept = array('file_id' => $file_id, 'name' => $name, 'width' => (int) $picture['width'], 'height' => (int) $picture['height'], 'texts' => (int) $picture['texts'], 'pending' => false);

    $left = array();

    ws_talk_work_file_change((int) $row['id'], function ($data) use ($kept, &$left) {
        $had = (array) ($data['pictures'] ?? array());
        $data['pictures'] = ws_talk_picture_append($had, $kept);
        $left = ws_talk_pictures_left($had);

        return $data;
    });

    return array('error' => '', 'file_id' => $file_id, 'name' => $name, 'layers' => (bool) $layers, 'left' => $left);
}

/**
 * draw_picture on a task: attached at once when the server drew every part,
 * else its document waits for an open tab of the person who asked.
 *
 * @param array $asker
 * @param array $row
 * @param array $picture ws_ai_task_picture_add()'s, with pending
 * @return array error, or ok: file_id, name, url, width, height, pending, note
 */
function ws_ai_task_picture_keep($asker, $row, $picture)
{
    $size = array('width' => (int) $picture['width'], 'height' => (int) $picture['height']);

    if (!empty($picture['pending'])) {
        $id = bin2hex(random_bytes(8));
        $doc = json_decode((string) json_encode($picture['doc']));
        unset($doc->picture);

        if (!ws_talk_piece_doc_put($id, (string) json_encode($doc))) {
            return array('error' => 'The picture could not be saved.');
        }

        ws_talk_piece_add((int) $asker['id'], array('id' => $id, 'kind' => 'picture', 'channel' => 0, 'task' => (int) $row['task_id'], 'window' => 'task',
            'request' => (int) $row['id'], 'file_id' => 0, 'version' => 0, 'way' => 'tab', 'count' => 1, 'name' => (string) $picture['name'],
            'w' => $size['width'], 'h' => $size['height'], 'texts' => (int) $picture['texts']));

        return array('ok' => true, 'file_id' => 0, 'name' => '', 'url' => '') + $size + array('pending' => true,
            'note' => 'This server cannot draw every part: an open panel tab of the person draws it, and it is attached to the task and shown under your answer when it is done. Say so in your answer; it has no file yet.');
    }

    $kept = ws_ai_task_picture_add($asker, $row, $picture);

    if ($kept['error'] !== '') {
        return array('error' => ws_ai_task_refused($kept['error']));
    }

    return array('ok' => true, 'file_id' => $kept['file_id'], 'name' => $kept['name'], 'url' => PATH . encode_url_path($kept['name'])) + $size + array('pending' => false,
        'note' => 'Attached to this task and shown under your answer: say so.' . ws_talk_pictures_left_told($kept['left']) . ($kept['layers'] ? '' : ' Its layers could not be kept: it opens as one flat picture. Tell the person so.'));
}

/**
 * Names what a request drew in its work file, for the cards under the run or
 * the talk's answer: a canvas (designs) or a live page (pages). One changed
 * again stands there once, as the newest. A channel's message is its own
 * card.
 *
 * @param array $row
 * @param array $message ws_messages
 * @param string $list    designs | pages
 * @return void
 */
function ws_ai_task_made_kept($row, $message, $list)
{
    if (((int) ($row['task_id'] ?? 0) <= 0) && !ws_channel_is_assistant_talk(ws_channel((int) ($row['channel_id'] ?? 0)))) {
        return;
    }

    $one = array('file_id' => (int) $message['file_id'], 'message_id' => (int) $message['id']);

    ws_talk_work_file_change((int) $row['id'], function ($data) use ($one, $list) {
        $kept = array_values(array_filter((array) ($data[$list] ?? array()), function ($had) use ($one) {
            return (int) ($had['file_id'] ?? 0) !== $one['file_id'];
        }));
        $kept[] = $one;
        $data[$list] = array_slice($kept, -WS_TALK_DESIGNS);

        return $data;
    });
}

/**
 * The channel a request on a task draws into, or why it may not: a new file
 * needs the right to attach it, a canvas or a live page read or changed the
 * right to post in the task's channel, where it stands.
 *
 * @param array $row
 * @param array $asker
 * @param bool  $new a new file
 * @return array error, channel
 */
function ws_ai_task_drawing_place($row, $asker, $new)
{
    if ($new) {
        $refused = ws_ai_task_add_refusal($asker, $row, ws_ai_task_pieces_waiting((int) $asker['id'], (int) $row['task_id']));

        if ($refused !== '') {
            return array('error' => ws_ai_task_refused($refused), 'channel' => null);
        }
    }

    $task = ws_task((int) $row['task_id']);
    $channel = ($task && ws_can_see_task($asker, $task) && ((int) $task['channel_id'] > 0)) ? ws_channel($task['channel_id']) : null;

    if (!$channel || !ws_can_post_channel($asker, $channel)) {
        return array('error' => lang('You cannot post in that channel.') . ' Tell the person so in your answer.', 'channel' => null);
    }

    $refused = ws_ai_task_channel_problem($row, $task, $channel);

    return array('error' => $refused, 'channel' => ($refused === '') ? $channel : null);
}

/* ---------------------------------------------------------------------------
   A piece drawn meanwhile
   ------------------------------------------------------------------------ */

/**
 * Why a piece of a task may not be kept now, '' when it may: the run was
 * stopped, or its file can no longer be attached. The picture of a canvas the
 * task holds already does not end with the run: without it the file is blank.
 *
 * @param int   $user_id
 * @param array $piece task, request
 * @return string
 */
function ws_ai_task_piece_refusal($user_id, $piece)
{
    $row = db_item("SELECT * FROM ws_ai_requests WHERE id = '" . (int) $piece['request'] . "'");

    if (!is_array($row) || ((int) $row['task_id'] !== (int) $piece['task']) || (((string) $row['status'] === 'cancelled') && !ws_talk_piece_of_canvas($piece))) {
        return lang('This request is already closed.');
    }

    return ws_ai_task_add_refusal(ws_ai_viewer((int) $user_id), $row);
}

/**
 * Takes a finished piece to be kept, once: two tabs, or a tab and the
 * server, that finish the same piece attach one file.
 *
 * @param int    $user_id
 * @param string $id
 * @return bool this call keeps it
 */
function ws_ai_task_piece_claim($user_id, $id)
{
    $mine = false;

    ws_talk_piece_change((int) $user_id, (string) $id, function ($piece) use (&$mine) {
        $mine = ((int) ($piece['kept_at'] ?? 0) + WS_AI_TASK_KEEP_SECONDS < time());

        return $mine ? array('kept_at' => time()) + $piece : $piece;
    });

    return $mine;
}

/**
 * A piece that could not be attached ends with its sentence under the run,
 * and leaves no file.
 *
 * @param int    $user_id
 * @param array  $piece
 * @param string $why
 */
function ws_ai_task_piece_refuse($user_id, $piece, $why)
{
    // The picture of a canvas the task holds already: the canvas stays.
    if ((int) ($piece['file_id'] ?? 0) > 0) {
        ws_talk_piece_close((int) $user_id, $piece, 'piece_failed');

        return;
    }

    $said = ((string) $piece['kind'] === 'video')
        ? lang(array('string' => 'The video was not attached to the task: {var:1}', 'vars' => array((string) $why)))
        : lang(array('string' => 'The picture was not attached to the task: {var:1}', 'vars' => array((string) $why)));

    ws_talk_piece_close((int) $user_id, $piece, 'piece_refused', array(), $said);
}

/**
 * A finished video attached to its task; one that cannot be ends there.
 *
 * @param int    $user_id
 * @param array  $piece
 * @param string $bytes
 * @return bool false when it was not attached
 */
function ws_ai_task_video_keep($user_id, $piece, $bytes)
{
    // Another tab keeps it already.
    if (!ws_ai_task_piece_claim($user_id, $piece['id'])) {
        return true;
    }

    $row = db_item("SELECT * FROM ws_ai_requests WHERE id = '" . (int) $piece['request'] . "'");
    $added = ws_ai_task_file_add(ws_ai_viewer((int) $user_id), $row, array('name' => $piece['name'] . '.' . $piece['format'], 'bytes' => $bytes));

    if (!$added['ok']) {
        ws_ai_task_piece_refuse($user_id, $piece, $added['error']);

        return false;
    }

    ws_talk_piece_close($user_id, $piece, 'piece_drawn', array('file_id' => (int) $added['file_id'], 'width' => (int) $piece['w'], 'height' => (int) $piece['h'],
        'ms' => (int) $piece['ms'], 'size' => strlen($bytes), 'format' => $piece['format'], 'source' => (int) $piece['source']));

    return true;
}

/**
 * A picture a tab drew for a task: painted at its document's size, attached
 * with its layers, once.
 *
 * @param int    $user_id
 * @param array  $piece
 * @param string $picture the PNG as a data address
 * @return array ok, error
 */
function ws_ai_task_picture_take($user_id, $piece, $picture)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas.php');

    $json = (string) @file_get_contents(ws_talk_piece_doc_path($piece['id']));
    $doc = json_decode($json);
    $png = ws_canvas_picture(array('doc' => json_decode($json, true), 'picture' => $picture));

    if (!is_object($doc) || ($png['error'] !== '')) {
        return array('ok' => false, 'error' => ($png['error'] !== '') ? $png['error'] : lang('Invalid request.'));
    }

    if (!ws_ai_task_piece_claim($user_id, $piece['id'])) {
        return array('ok' => true, 'error' => '');
    }

    $row = db_item("SELECT * FROM ws_ai_requests WHERE id = '" . (int) $piece['request'] . "'");
    $kept = ws_ai_task_picture_add(ws_ai_viewer((int) $user_id), $row, array('name' => $piece['name'], 'doc' => $doc, 'png' => $png['data'],
        'width' => (int) $piece['w'], 'height' => (int) $piece['h'], 'texts' => (int) $piece['texts']));

    if ($kept['error'] !== '') {
        ws_ai_task_piece_refuse($user_id, $piece, $kept['error']);

        return array('ok' => false, 'error' => $kept['error']);
    }

    ws_talk_piece_close($user_id, $piece, 'piece_drawn');

    return array('ok' => true, 'error' => '');
}

/* ---------------------------------------------------------------------------
   Under the run
   ------------------------------------------------------------------------ */

/**
 * The files among these a reader may open, as the task's own tiles decide it
 * (ws_task_files_resolve()), and which of them the task still tags.
 *
 * @param array $viewer
 * @param array $task
 * @param int[] $ids
 * @return array id => name, edits, attached
 */
function ws_ai_task_made_files($viewer, $task, $ids)
{
    $ids = array_values(array_unique(array_filter(array_map('intval', (array) $ids))));
    $out = array();

    if (!$ids) {
        return $out;
    }

    $refs = ws_task_files_resolve($viewer, $ids);
    $bin = ws_task_files_bin_folders();

    foreach ((array) db_items("SELECT id, name, folder FROM files WHERE id IN (" . implode(',', $ids) . ")") as $file) {
        $id = (int) $file['id'];

        if (!empty($refs['file:' . $id]['known']) && !in_array((int) $file['folder'], $bin, true)) {
            $out[$id] = array(
                'name'     => (string) $file['name'],
                'edits'    => pg_folder_edit_access((int) $file['folder'], (int) $viewer['id'], (int) $viewer['role']),
                'attached' => strpos((string) $task['description'], '<#file:' . $id . '>') !== false,
            );
        }
    }

    return $out;
}

/**
 * The live pages a run made or changed, as the channel's messages that carry
 * them: only for a reader of that channel, where their frame opens.
 *
 * @param array   $viewer
 * @param array[] $pages file_id, message_id
 * @return array[] ws_message_payloads()
 */
function ws_ai_task_made_pages($viewer, $pages)
{
    $rows = array();

    foreach ((array) $pages as $page) {
        $message = ws_message((int) ($page['message_id'] ?? 0));

        if ($message && ((int) $message['deleted_at'] <= 0) && ws_can_read_channel($viewer, ws_channel((int) $message['channel_id']))) {
            $rows[] = $message;
        }
    }

    return $rows ? ws_message_payloads($viewer, $rows) : array();
}

/**
 * Whether a run made something this reader may not open: it lies in the
 * task's channel. One deleted since is not meant. Pure but for the files
 * still there.
 *
 * @param array $file  ws_talk_work_file()
 * @param array $files ws_ai_task_made_files()
 * @param int   $pages how many of its live pages the reader is shown
 * @return bool
 */
function ws_ai_task_made_hidden($file, $files, $pages)
{
    $made = array_merge((array) ($file['pictures'] ?? array()), (array) ($file['videos'] ?? array()), (array) ($file['designs'] ?? array()));
    $ids = array_diff(array_filter(array_map('intval', array_column($made, 'file_id'))), array_keys((array) $files));

    if ($pages < count((array) ($file['pages'] ?? array()))) {
        $ids = array_merge($ids, array_map('intval', array_column($file['pages'], 'file_id')));
    }

    return $ids && (ws_task_files_alive(ws_task_files_rows($ids), ws_task_files_bin_folders()) !== array());
}

/**
 * Whether the person who asked may have a run's drawings made again now: a
 * new run on the task, by a run's own checks.
 *
 * @param array $viewer
 * @param array $row
 * @param array $task
 * @return bool
 */
function ws_ai_task_made_again_open($viewer, $row, $task)
{
    return ((string) $row['status'] !== 'cancelled') && ws_task_is_open($task['status'])
        && ws_task_delegation_run_check($viewer, $task, (string) ($row['agent'] ?? 'claude'))['ok'];
}

/**
 * The files of a task as its assistant is told of them: the file's id for a
 * tool that takes a file, the message it stands in for one that reads or
 * changes a canvas or a live page.
 *
 * @param array $asker
 * @param array $task
 * @return array[] name, file, message_id
 */
function ws_ai_task_files_told($asker, $task)
{
    $refs = ws_task_file_refs_map(array((int) $task['id']));
    $files = ws_task_files_read($asker, $refs)[(int) $task['id']]['files'] ?? array();
    $files = array_slice(array_values(array_filter($files, function ($file) {
        return !empty($file['known']);
    })), -WS_AI_TASK_FILES_TOLD);
    $messages = ws_task_files_messages($asker, array_column($files, 'id'));

    return array_map(function ($file) use ($messages) {
        return array('name' => (string) $file['name'], 'file' => (int) $file['id'], 'message_id' => $messages[(int) $file['id']] ?? null);
    }, $files);
}

/**
 * The documents earlier requests wrote on the same task, or from the same
 * note for the same person with the same assistant, for the brief of the
 * next one: they stand on their cards alone.
 *
 * @param array $row ws_ai_requests, of a task or a note
 * @return array[] title, text, cut
 */
function ws_ai_earlier_documents($row)
{
    $place = ((int) ($row['task_id'] ?? 0) > 0) ? "task_id = '" . (int) $row['task_id'] . "'"
        : "note_id = '" . (int) $row['note_id'] . "' AND requested_by = '" . (int) $row['requested_by'] . "' AND agent = '" . e((string) ($row['agent'] ?? 'claude')) . "'";
    $documents = array();

    foreach ((array) db_values("SELECT id FROM ws_ai_requests WHERE " . $place . " AND id < '" . (int) $row['id'] . "' ORDER BY id DESC LIMIT 20") as $id) {
        $documents = array_merge($documents, array_reverse((array) (ws_talk_work_file((int) $id)['documents'] ?? array())));
    }

    return ws_ai_documents_told($documents, ((int) ($row['ai_attempts'] ?? 0) > 0) ? 1000 : 4000);
}

/**
 * The newest two of these documents, the older one by its start. Pure.
 *
 * @param array[] $documents title, text; the newest first
 * @param int     $most      the most characters of the newest
 * @return array[] title, text, cut
 */
function ws_ai_documents_told($documents, $most)
{
    $out = array();

    foreach (array_slice(array_values((array) $documents), 0, 2) as $i => $document) {
        $room = ($i === 0) ? (int) $most : min(400, (int) $most);
        $text = (string) ($document['text'] ?? '');
        $out[] = array('title' => (string) ($document['title'] ?? ''), 'text' => mb_substr($text, 0, $room), 'cut' => mb_strlen($text) > $room);
    }

    return $out;
}

/**
 * What Pinegrap AI is told of drawing on a task. Pure.
 *
 * @param string $name the person who asked
 * @return string
 */
function ws_ai_task_made_rule($name)
{
    return '- What you draw here (draw_picture, draw_canvas, make_video, make_live_page) is attached to this task as a file, with the right of ' . $name
        . ' to add files, and shown under your answer: say in your answer that it is attached to the task, and never that you only propose it. A document (write_document) stands under your answer as a card. A file of the task is given in the task\'s files: file is its id, message_id the message that read_canvas, edit_canvas, read_live_page and edit_live_page take.';
}

/**
 * What Claude's brief says of drawing on a task. Pure.
 *
 * @param int $request_id
 * @return string
 */
function ws_claude_task_made_told($request_id)
{
    $base = '/workspace/claude/requests/' . (int) $request_id;

    return 'What is drawn on this task is attached to it as a file, with the right of the person who asked to add files, and shown under your answer: say so there. '
        . 'A picture: POST ' . $base . '/picture. A drawing, a diagram, a chart or slides: POST ' . $base . '/canvas (action draw, read, edit), with free photos from GET ' . $base . '/canvas-photos. '
        . 'Something people use (a filter, a calculator): POST ' . $base . '/page (action make, read, edit). A document: POST ' . $base . '/document. '
        . 'A file of the task is given in the task\'s files; message_id is what read and edit take. The routes of a channel (POST /workspace/channels/{id}/canvases and /pages) do not serve a task.';
}
