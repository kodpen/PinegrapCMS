<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - a board brought in from another tool as a new channel. The
 * New channel window talks to this address in steps; every answer is JSON
 * ({status, message, data}):
 *
 *   POST multipart: step=upload, token, files[]
 *        stages one Trello board export and answers the preview: counts,
 *        a row a list with its status, a row a board member with the team
 *        member offered, the labels and what is left out
 *   POST JSON: { step: 'preview', token, stage }
 *        the preview of the stage this session made, again
 *   POST JSON: { step: 'discard', token, stage }
 *        removes the stage, nothing written
 *   POST JSON: { step: 'import', token, stage, lists, members, archived, channel }
 *        the first call makes the channel (the New channel window's fields
 *        in channel), its columns and labels; every call writes the next
 *        cards for a few seconds and answers done, next, total
 *   POST JSON: { step: 'finish', token, stage }
 *        the summary line in the new channel; the stage goes
 *
 * Nothing is written before the import step. The work is done in
 * includes/workspace/board_import.php, board_import_trello.php and
 * board_import_write.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');

$user = validate_user();

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store');

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

/**
 * Answers and stops.
 *
 * @param array $data
 */
function ws_board_import_answer($data)
{
    echo encode_json(array('status' => 'success', 'message' => '', 'data' => $data));
    exit();
}

/**
 * Answers with an error and stops; the screen shows the message.
 *
 * @param string $message
 * @param int    $status
 */
function ws_board_import_refuse($message, $status = 200)
{
    http_response_code($status);
    echo encode_json(array('status' => 'error', 'message' => $message));
    exit();
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    ws_board_import_refuse(lang('Invalid request.'), 405);
}

if (stripos((string) ($_SERVER['CONTENT_TYPE'] ?? ''), 'multipart/form-data') === 0) {
    // A body over post_max_size reaches the script empty.
    if (pg_post_body_discarded()) {
        ws_board_import_refuse(ws_board_import_error_text('too_large'), 413);
    }

    $request = $_POST;
} else {
    $request = json_decode((string) file_get_contents('php://input'), true);
}

if (!is_array($request)) {
    ws_board_import_refuse(lang('Invalid request.'));
}

// The keys read as text; one sent as a list or an object counts as not given.
foreach (array('token', 'step', 'stage', 'archived') as $import_key) {
    if (isset($request[$import_key]) && !is_scalar($request[$import_key])) {
        unset($request[$import_key]);
    }
}

// Neither body fills validate_token_field()'s field the same way, so the
// token is compared here.
$token = (string) ($request['token'] ?? '');

if ((($_SESSION['software']['token'] ?? '') === '') || !hash_equals((string) $_SESSION['software']['token'], $token)) {
    ws_board_import_refuse(lang('Sorry, we could not accept your request because it appears that your session expired or you logged out.'), 403);
}

if (!ws_ready() || !ws_enabled()) {
    ws_board_import_refuse(lang('The workspace is not switched on.'));
}

$viewer = ws_viewer($user);

// Whoever may make a channel may bring a board in as one.
if (!$viewer['member']) {
    ws_board_import_refuse(lang('Access denied.'), 403);
}

if (!ws_channel_stages_ready() || !ws_labels_ready()) {
    ws_board_import_refuse(lang('The workspace is not installed yet: the database has to be updated first.'));
}

$step = (string) ($request['step'] ?? '');

if ($step === 'upload') {
    ws_board_import_sweep();

    // One board import at a time a session: an earlier stage goes.
    $earlier = (string) ($_SESSION['software']['ws_board_import'] ?? '');

    if ($earlier !== '') {
        ws_board_import_remove(ws_board_import_stage_dir($earlier));
    }

    // The name is kept before the file is read, and the session let go: a
    // large board takes a moment, and the person's other requests wait on
    // the session's lock meanwhile.
    $stage_token = bin2hex(random_bytes(16));
    $_SESSION['software']['ws_board_import'] = $stage_token;

    session_write_close();

    if (function_exists('set_time_limit')) {
        @set_time_limit(120);
    }

    $staged = ws_board_import_stage($viewer, ws_board_import_files($_FILES['files'] ?? null), $stage_token);

    if (!$staged['ok']) {
        ws_board_import_refuse($staged['error']);
    }

    ws_board_import_answer(ws_board_import_preview($viewer, ws_board_import_load($viewer, $stage_token), $stage_token));
}

// The steps after it, on the stage this session made.
$stage_token = (string) ($request['stage'] ?? '');
$session_stage = (string) ($_SESSION['software']['ws_board_import'] ?? '');

session_write_close();

$stage = (($session_stage !== '') && hash_equals($session_stage, $stage_token)) ? ws_board_import_load($viewer, $stage_token) : null;

if (!$stage) {
    ws_board_import_refuse(lang('The upload has expired. Start again.'));
}

if ($step === 'discard') {
    ws_board_import_remove($stage['dir']);
    ws_board_import_answer(array());
}

if ($step === 'preview') {
    ws_board_import_answer(ws_board_import_preview($viewer, $stage, $stage_token));
}

if ($step === 'import') {
    if (function_exists('set_time_limit')) {
        @set_time_limit(60);
    }

    // The first call makes the channel; a later one goes on where the
    // progress file says, whatever choices it carries.
    $progress = ws_board_import_progress($stage);

    if ($progress === null) {
        $begun = ws_board_import_begin($viewer, $stage, $request);

        if (!$begun['ok']) {
            echo encode_json(array('status' => 'error', 'message' => $begun['error'], 'field' => $begun['field']));
            exit();
        }

        $progress = $begun['progress'];
    }

    $batch = ws_board_import_batch($viewer, $stage, $progress);

    ws_board_import_answer(array(
        'done'       => $batch['done'],
        'next'       => $batch['next'],
        'total'      => $batch['total'],
        'channel_id' => (int) $progress['channel_id'],
    ));
}

if ($step === 'finish') {
    $progress = ws_board_import_progress($stage);

    if (($progress === null) || ((int) $progress['next'] < count((array) $progress['order']))) {
        ws_board_import_refuse(lang('Invalid request.'));
    }

    ws_board_import_answer(ws_board_import_finish($viewer, $stage, $progress));
}

ws_board_import_refuse(lang('Invalid request.'));
