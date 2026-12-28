<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - what an assistant makes when it is asked in a note: a picture,
 * a canvas with free photos, a video, a document and a live page.
 *
 * A note stays text (assistant_task_note.php), so nothing drawn joins it.
 * The tool runs as if the asker had asked in their own talk with that
 * assistant: the file lies in the talk's folder, a piece an open tab still
 * has to draw is the talk's, and the talk's cards stand under the line
 * "Asked in the note ...". That line is written with the first thing made
 * and kept in the request's work file (note_line), so a run that ends undone
 * still shows what it made; the answer goes under the same line.
 *
 * A canvas or a live page is read and changed from a note only when it was
 * made from that note for the same person: others read the answer, and the
 * rest of the talk is private.
 *
 * Loaded by ws_ai_cards_load(). Files only: no table or column.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** The most canvases and live pages of a note its assistant is told of. */
if (!defined('WS_AI_NOTE_DRAWN_TOLD')) {
    define('WS_AI_NOTE_DRAWN_TOLD', 20);
}

/**
 * The tools a note's request runs in the asker's talk, each with whether it
 * makes something new there. Pure.
 *
 * @return array tool name => bool
 */
function ws_ai_note_made_tools()
{
    return array(
        'draw_picture'   => true,
        'make_video'     => true,
        'write_document' => true,
        'draw_canvas'    => true,
        'read_canvas'    => false,
        'edit_canvas'    => false,
        'make_live_page' => true,
        'read_live_page' => false,
        'edit_live_page' => false,
    );
}

/**
 * Why the asker has no talk to keep something in now, '' when they have one:
 * they are of the team, may use the assistants, and this one is on.
 *
 * @param array      $row   ws_ai_requests
 * @param array|null $asker ws_ai_viewer() of the person who asked
 * @return string
 */
function ws_ai_note_talk_refusal($row, $asker)
{
    if (!$asker) {
        return lang('The person who asked is no longer a member of the workspace.');
    }

    $assistant = (string) ($row['agent'] ?? 'claude');

    return ws_talk_open_refusal(ws_talk_ready(), $assistant, !empty($asker['member']), ws_user_may_use_assistants((int) $asker['id']), ws_talk_assistant_on($assistant), ws_talk_closed_reason($assistant));
}

/**
 * Why nothing can be made for a note's request now, '' when it can: the
 * request is open, the asker has their talk and may still read the note,
 * and the note is not locked.
 *
 * @param array      $row   ws_ai_requests, of a note
 * @param array|null $asker
 * @return string
 */
function ws_ai_note_made_refusal($row, $asker)
{
    $refused = ws_ai_note_talk_refusal($row, $asker);

    if ($refused !== '') {
        return $refused;
    }

    if (!in_array((string) db_value("SELECT status FROM ws_ai_requests WHERE id = '" . (int) $row['id'] . "'"), array('queued', 'sent', 'running'), true)) {
        return lang('This request is already closed.');
    }

    $note = ws_note_for($asker, (int) $row['note_id'], 'view');

    return ($note && !ws_note_locked_by_owner($note)) ? '' : lang('The note could not be found.');
}

/**
 * Why a piece asked for in a note may not be kept now, '' when it may, and
 * for a piece of any other request: the run was stopped, or the asker may no
 * longer use the assistants, or add the video's file. A picture's file is in
 * the talk already, and its folder is asked where it is taken. The note
 * itself is not asked: what was made lies in the asker's own talk.
 *
 * @param int   $user_id
 * @param array $piece   request, kind
 * @return string
 */
function ws_ai_note_piece_refusal($user_id, $piece)
{
    $row = db_item("SELECT * FROM ws_ai_requests WHERE id = '" . (int) $piece['request'] . "'");

    if (!is_array($row) || ((int) $row['note_id'] <= 0)) {
        return '';
    }

    if (((string) $row['status'] === 'cancelled') && !ws_talk_piece_of_canvas($piece)) {
        return lang('This request is already closed.');
    }

    $asker = ws_ai_viewer((int) $user_id);
    $refused = ws_ai_note_talk_refusal($row, $asker);

    return (($refused !== '') || ((string) $piece['kind'] !== 'video')) ? $refused : ws_talk_picture_refusal((int) $asker['role'], ((int) $asker['role'] !== 3) || no_acl_check((int) $asker['id']));
}

/**
 * How many things a request made, or has on their way: its pictures,
 * videos, documents, canvases and live pages, and the videos still drawn.
 * Pure.
 *
 * @param array   $file   ws_talk_work_file()
 * @param array[] $pieces ws_talk_pieces_read() of the asker
 * @param int     $id     the request
 * @return int
 */
function ws_ai_note_made_count($file, $pieces, $id)
{
    $count = 0;

    foreach (array('pictures', 'videos', 'documents', 'designs', 'pages') as $kind) {
        $count += count((array) ($file[$kind] ?? array()));
    }

    // A picture that waits is counted with the pictures already.
    return $count + count(array_filter((array) $pieces, function ($piece) use ($id) {
        return ((int) ($piece['request'] ?? 0) === (int) $id) && ((string) ($piece['kind'] ?? '') === 'video') && ((string) ($piece['state'] ?? '') === 'waiting');
    }));
}

/**
 * The canvases and live pages made for one person from one note, the newest
 * last.
 *
 * @param array $row ws_ai_requests, of the note
 * @return array[] name, file, message_id
 */
function ws_ai_note_drawn($row)
{
    $messages = array();

    foreach (array_reverse((array) db_values("SELECT id FROM ws_ai_requests WHERE note_id = '" . (int) $row['note_id'] . "' AND requested_by = '" . (int) $row['requested_by'] . "'
        AND agent = '" . e((string) ($row['agent'] ?? 'claude')) . "' ORDER BY id DESC LIMIT 100")) as $id) {
        $file = ws_talk_work_file((int) $id);

        foreach (array_merge((array) ($file['designs'] ?? array()), (array) ($file['pages'] ?? array())) as $one) {
            // One changed later stands where it was changed.
            unset($messages[(int) $one['message_id']]);
            $messages[(int) $one['message_id']] = (int) $one['file_id'];
        }
    }

    $out = array();

    foreach (array_slice($messages, -WS_AI_NOTE_DRAWN_TOLD, null, true) as $message_id => $file_id) {
        $name = (string) db_value("SELECT name FROM files WHERE id = '" . $file_id . "'");

        if ($name !== '') {
            $out[] = array('name' => $name, 'file' => $file_id, 'message_id' => $message_id);
        }
    }

    return $out;
}

/**
 * The line of the asker's talk a note's request makes things under, written
 * when there is none yet. Two calls at once write one.
 *
 * @param array $row ws_ai_requests, of a note
 * @return int the line's message id, 0 when it could not be written
 */
function ws_ai_note_line_open($row)
{
    $lock = 'pg_ws_note_answer_' . (int) $row['id'];

    if ((int) db_value("SELECT GET_LOCK('" . e($lock) . "', 10)") !== 1) {
        return 0;
    }

    try {
        $app = ws_talk_assistant_app((string) ($row['agent'] ?? 'claude'));
        $line = ws_ai_note_talk_post($row, array(), array('app_id' => (int) ($app['id'] ?? 0)));

        if ($line > 0) {
            db("UPDATE ws_ai_requests SET reply_message_id = '" . $line . "' WHERE id = '" . (int) $row['id'] . "' AND status IN ('queued', 'sent', 'running')");
        }

        return $line;
    } finally {
        db_value("SELECT RELEASE_LOCK('" . e($lock) . "')");
    }
}

/**
 * Does a line of a person's talk stand for a request of a note still at
 * work? More may come under it, so an open talk keeps reading until the
 * request is answered.
 *
 * @param int    $user_id
 * @param string $agent   the talk's assistant
 * @return bool
 */
function ws_ai_note_line_grows($user_id, $agent)
{
    return (int) db_value("SELECT id FROM ws_ai_requests WHERE requested_by = '" . (int) $user_id . "' AND agent = '" . e((string) $agent) . "'
        AND note_id > 0 AND reply_message_id > 0 AND status IN ('queued', 'sent', 'running') LIMIT 1") > 0;
}

/**
 * Runs a tool that makes, reads or changes something. A note's request runs
 * it as the asker's own talk's would; any other request's runs as it is.
 *
 * @param array      $row   ws_ai_requests
 * @param array|null $asker
 * @param string     $name  a tool of ws_ai_note_made_tools()
 * @param array      $args
 * @param callable   $run   fn(array row): array what the model is told
 * @return array
 */
function ws_ai_note_made_run($row, $asker, $name, $args, $run)
{
    if ((int) ($row['note_id'] ?? 0) <= 0) {
        return $run($row);
    }

    $refused = ws_ai_note_made_refusal($row, $asker);

    if ($refused !== '') {
        return array('error' => $refused . ' Nothing was drawn. Tell the person so in your answer.');
    }

    $new = !empty(ws_ai_note_made_tools()[$name]);

    // Others read the answer: nothing else of the private talk is opened.
    if (!$new && !in_array((int) ($args['message_id'] ?? 0), array_column(ws_ai_note_drawn($row), 'message_id'), true)) {
        return array('error' => 'message_id is not a canvas or a live page made from this note. Draw a new one instead.');
    }

    $opened = ws_talk_open($asker, (string) ($row['agent'] ?? 'claude'));
    $talk = $opened['ok'] ? ws_channel($opened['channel_id']) : null;
    $line = ($talk && $new) ? ws_ai_note_line_open($row) : 0;

    if (!$talk || ($new && ($line <= 0))) {
        return array('error' => 'It could not be kept in the person\'s talk with you. Nothing was drawn.');
    }

    // What the talk's own request would be: its line is the question.
    $asked = array('note_id' => 0, 'channel_id' => (int) $talk['id'], 'message_id' => $line) + $row;
    $result = ws_talk_answering($talk, function () use ($run, $asked) {
        return $run($asked);
    });

    if (!in_array($name, array('read_canvas', 'read_live_page'), true)) {
        ws_talk_work_tool($asked, $name, $args, $result);
    }

    if ($new && is_array($result) && empty($result['error']) && ((int) ($result['message_id'] ?? 0) > 0)) {
        $result['file'] = (int) (ws_message((int) $result['message_id'])['file_id'] ?? 0);
    }

    return $result;
}

/**
 * What Pinegrap AI is told of drawing for a note. Pure.
 *
 * @param string $name the person who asked
 * @return string
 */
function ws_ai_note_made_rule($name)
{
    return '- What you make here (draw_picture, draw_canvas, make_video, make_live_page, write_document) is kept in the talk of ' . $name
        . ' with you and shown there; the site adds a line with the link to it under your answer. Say in one short sentence what you made, never that it stands in the note, and write no link of your own. read_canvas, edit_canvas, read_live_page and edit_live_page take only what was made from this note.';
}

/**
 * The part of a note's brief that names what was made from it before; none
 * when there is nothing.
 *
 * @param array $row
 * @return string[]
 */
function ws_ai_note_drawn_parts($row)
{
    $drawn = ws_ai_note_drawn($row);
    $documents = ws_ai_earlier_documents($row);

    return array_merge($drawn ? array(
        'Made from this note before, for the same person (file is its id, message_id what reads and changes it):',
        pg_ai_data_block('made', (string) json_encode($drawn, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)),
        '',
    ) : array(), $documents ? array(
        'Documents you wrote from this note before, for the same person, the newest first:',
        pg_ai_data_block('documents', (string) json_encode($documents, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)),
        '',
    ) : array());
}

/**
 * What Claude's brief says of drawing for a note. Pure.
 *
 * @param int $request_id
 * @return string
 */
function ws_claude_note_made_told($request_id)
{
    $base = '/workspace/claude/requests/' . (int) $request_id;

    return 'What is drawn or written for this note is kept in the talk of the person who asked with you, and the site adds a line with the link to it under your answer: say in one short sentence what you made, never that it stands in the note, and write no link of your own. '
        . 'A picture: POST ' . $base . '/picture. A drawing, a diagram, a chart or slides: POST ' . $base . '/canvas (action draw, read, edit), with free photos from GET ' . $base . '/canvas-photos. '
        . 'Something people use (a filter, a calculator): POST ' . $base . '/page (action make, read, edit). A document: POST ' . $base . '/document. '
        . 'Read and edit take only what was made from this note. The routes of a channel (POST /workspace/channels/{id}/canvases and /pages) do not serve a note.';
}
