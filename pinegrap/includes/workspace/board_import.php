<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - a board brought in from another tool when a channel is made.
 * The upload is read (board_import_trello.php) and staged under data/temp,
 * bound to the person and the session that sent it; the preview answers
 * what the new channel would get (columns with a status each, the board's
 * people with a team member each, labels, counts, what is left out).
 * Nothing is written before the person says yes. The stage follows the
 * notes import (notes_import.php): its folder, its sweep after a day and
 * its safe write of stage.json are shared.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** Seconds a stage nobody came back for is kept. */
if (!defined('WS_BOARD_IMPORT_STAGE_AGE')) {
    define('WS_BOARD_IMPORT_STAGE_AGE', 86400);
}

/**
 * The folder of a stage. The token is checked against its shape before it
 * goes anywhere near a path.
 *
 * @param string $token
 * @return string '' for a token that is not one of ours
 */
function ws_board_import_stage_dir($token)
{
    if (preg_match('/^[a-f0-9]{32}$/', (string) $token) !== 1) {
        return '';
    }

    $directory = ws_note_import_temp_dir();

    return ($directory !== '') ? $directory . '/ws_board_import_' . $token : '';
}

/**
 * Removes a stage and everything in it.
 *
 * @param string $dir
 */
function ws_board_import_remove($dir)
{
    if (($dir === '') || !is_dir($dir)) {
        return;
    }

    foreach ((array) glob($dir . '/*') as $file) {
        if (is_file($file)) {
            @unlink($file);
        }
    }

    @rmdir($dir);
}

/**
 * Removes the stages nobody came back for.
 */
function ws_board_import_sweep()
{
    $directory = ws_note_import_temp_dir();

    if ($directory === '') {
        return;
    }

    foreach ((array) glob($directory . '/ws_board_import_*', GLOB_ONLYDIR) as $dir) {
        $time = @filemtime($dir . '/stage.json');

        if ($time === false) {
            $time = @filemtime($dir);
        }

        if ((time() - (int) $time) > WS_BOARD_IMPORT_STAGE_AGE) {
            ws_board_import_remove($dir);
        }
    }
}

/**
 * Writes stage.json whole or not at all.
 *
 * @param array $stage
 * @return bool
 */
function ws_board_import_save($stage)
{
    $dir = (string) ($stage['dir'] ?? '');
    unset($stage['dir']);

    if ($dir === '') {
        return false;
    }

    $json = json_encode($stage, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    if (!is_string($json)) {
        ws_note_import_log_failure('encoding the board stage', json_last_error_msg());

        return false;
    }

    $temp = $dir . '/stage.json.' . bin2hex(random_bytes(4));

    if (@file_put_contents($temp, $json) === false) {
        ws_note_import_log_failure('writing the board stage');
        @unlink($temp);

        return false;
    }

    $why = '';

    if (!ws_note_import_replace($temp, $dir . '/stage.json', $json, $why)) {
        ws_note_import_log_failure('putting the board stage in place', $why);
        @unlink($temp);

        return false;
    }

    return true;
}

/**
 * A stage of the person's own.
 *
 * @param array  $viewer
 * @param string $token
 * @return array|null
 */
function ws_board_import_load($viewer, $token)
{
    $dir = ws_board_import_stage_dir($token);

    if (($dir === '') || !is_file($dir . '/stage.json')) {
        return null;
    }

    $stage = json_decode((string) @file_get_contents($dir . '/stage.json'), true);

    if (!is_array($stage) || ((int) ($stage['user'] ?? 0) !== (int) $viewer['id']) || !is_array($stage['board'] ?? null)) {
        return null;
    }

    $stage['dir'] = $dir;

    return $stage;
}

/**
 * The names a label without one gets: its tone's name as the screens read it.
 *
 * @return array tone => name
 */
function ws_board_import_tone_names()
{
    $names = array();

    foreach (ws_label_tones() as $tone) {
        $names[$tone] = ws_label_tone_label($tone);
    }

    return $names;
}

/**
 * The sentence for a refused board file.
 *
 * @param string $error a code of ws_board_import_trello_read() or of the stage
 * @param int    $count the lists or cards counted, for the limits
 * @return string
 */
function ws_board_import_error_text($error, $count = 0)
{
    switch ((string) $error) {
        case 'not_json':
        case 'not_trello':
            return lang('This is not a Trello board export. In Trello, open the board menu and choose Print, export and share, then Export as JSON.');
        case 'no_lists':
            return lang('The board has no open lists to bring in.');
        case 'too_many_lists':
            return lang(array('string' => 'The board has {var:1} open lists; a channel takes at most {var:2} columns. Archive the lists you do not need in Trello and export again.', 'vars' => array((int) $count, WS_BOARD_IMPORT_LISTS_MAX)));
        case 'too_many_cards':
            return lang(array('string' => 'The board has {var:1} cards; one import takes at most {var:2}.', 'vars' => array((int) $count, WS_BOARD_IMPORT_CARDS_MAX)));
        case 'too_large':
            return lang(array('string' => 'The upload is larger than {var:1} MB.', 'vars' => (int) floor(ws_board_import_bytes_max() / 1048576)));
        case 'not_one_file':
            return lang('Choose one board file (.json).');
        default:
            return lang('The file could not be saved.');
    }
}

/**
 * What the preview says the import leaves out or cuts, one sentence a kind.
 *
 * @param array $warnings code => how many (the reader's warnings)
 * @return string[]
 */
function ws_board_import_warning_lines($warnings)
{
    $lines = array();

    foreach (array('archived_lists', 'cards_in_archived_lists', 'cards_without_title', 'labels_over', 'card_labels_over', 'fields_over', 'fields_unusable', 'field_choices_over', 'field_values_left', 'field_values_cut', 'covers', 'stickers', 'votes') as $code) {
        $count = (int) ($warnings[$code] ?? 0);

        if ($count > 0) {
            $lines[] = ws_board_import_warning_text($code, $count);
        }
    }

    return $lines;
}

/**
 * One sentence of the preview's warnings.
 *
 * @param string $code  a warning code of ws_board_import_trello_read()
 * @param int    $count
 * @return string
 */
function ws_board_import_warning_text($code, $count)
{
    switch ((string) $code) {
        case 'archived_lists':
            return lang(array('string' => 'Archived lists are left out: {var:1}.', 'vars' => (int) $count));
        case 'cards_in_archived_lists':
            return lang(array('string' => 'Cards in archived lists are left out: {var:1}.', 'vars' => (int) $count));
        case 'cards_without_title':
            return lang(array('string' => 'Cards without a title are left out: {var:1}.', 'vars' => (int) $count));
        case 'labels_over':
            return lang(array('string' => 'Labels past the channel\'s limit are left out: {var:1}.', 'vars' => (int) $count));
        case 'card_labels_over':
            return lang(array('string' => 'Cards with more labels than a task takes keep the first ones: {var:1}.', 'vars' => (int) $count));
        case 'covers':
            return lang(array('string' => 'Card covers are left out: {var:1}.', 'vars' => (int) $count));
        case 'fields_over':
            return lang(array('string' => 'Custom fields past the channel\'s limit are left out: {var:1}.', 'vars' => (int) $count));
        case 'fields_unusable':
            return lang(array('string' => 'Custom fields of an unknown type or without choices are left out: {var:1}.', 'vars' => (int) $count));
        case 'field_choices_over':
            return lang(array('string' => 'Choices past a field\'s limit are left out: {var:1}.', 'vars' => (int) $count));
        case 'field_values_left':
            return lang(array('string' => 'Custom field values left out: {var:1}.', 'vars' => (int) $count));
        case 'field_values_cut':
            return lang(array('string' => 'Custom field values shortened to fit: {var:1}.', 'vars' => (int) $count));
        case 'stickers':
            return lang(array('string' => 'Stickers are left out: {var:1}.', 'vars' => (int) $count));
        default:
            return lang(array('string' => 'Votes are left out: {var:1}.', 'vars' => (int) $count));
    }
}

/**
 * The largest board file: WS_BOARD_IMPORT_BYTES_MAX, or what the server takes
 * when that is less.
 *
 * @return int bytes
 */
function ws_board_import_bytes_max()
{
    return min(WS_BOARD_IMPORT_BYTES_MAX, ws_note_import_upload_max());
}

/**
 * The rows of the preview: each list with the status it starts with, each
 * board member with the team member offered, and the statuses a list may
 * take (every one but "Cancelled", which keeps its single column). Pure.
 *
 * @param array   $board    the reader's board
 * @param array[] $people   id, name, username: who the importer may give
 *                          tasks to
 * @param array   $statuses status => label (ws_task_statuses())
 * @return array lists, members, statuses
 */
function ws_board_import_preview_rows($board, $people, $statuses)
{
    $lists = array();
    $cards_by_list = array();
    $cards_by_member = array();

    foreach ((array) ($board['cards'] ?? array()) as $card) {
        // An archived card is left out or goes to "Cancelled", never to its
        // list's column: the switch counts it on its own.
        if (empty($card['archived'])) {
            $cards_by_list[$card['list']] = ($cards_by_list[$card['list']] ?? 0) + 1;
        }

        foreach ((array) $card['members'] as $member_key) {
            $cards_by_member[$member_key] = ($cards_by_member[$member_key] ?? 0) + 1;
        }
    }

    foreach ((array) ($board['lists'] ?? array()) as $list) {
        $lists[] = array(
            'key'    => (string) $list['key'],
            'name'   => (string) $list['name'],
            'status' => (string) $list['status'],
            'cards'  => (int) ($cards_by_list[$list['key']] ?? 0),
        );
    }

    $members = array();

    foreach ((array) ($board['members'] ?? array()) as $member) {
        $members[] = array(
            'key'      => (string) $member['key'],
            'name'     => (string) $member['name'],
            'username' => (string) $member['username'],
            'person'   => ws_board_import_member_guess($member, $people),
            'cards'    => (int) ($cards_by_member[$member['key']] ?? 0),
        );
    }

    $options = array();

    foreach ((array) $statuses as $status => $label) {
        if ($status !== 'cancelled') {
            $options[] = array('value' => (string) $status, 'label' => (string) $label);
        }
    }

    $team = array();

    foreach ((array) $people as $person) {
        $team[] = array('id' => (int) $person['id'], 'name' => (string) $person['name']);
    }

    return array('lists' => $lists, 'members' => $members, 'statuses' => $options, 'people' => $team);
}

/**
 * The team members this person may give tasks to, for the member rows.
 *
 * @param array $viewer
 * @return array[] id, name, username
 */
function ws_board_import_people($viewer)
{
    $people = array();

    foreach (ws_team_members() as $person) {
        if (ws_can_assign_to($viewer, array((int) $person['id']))) {
            $people[] = array('id' => (int) $person['id'], 'name' => (string) $person['name'], 'username' => (string) $person['username']);
        }
    }

    return $people;
}

/**
 * Stages one uploaded board file: read through, refused with its reason,
 * else kept as stage.json for the preview and the import.
 *
 * @param array  $viewer
 * @param array  $files the upload, one entry a file: name, tmp_name, size, error
 * @param string $token the stage's name, made by the caller
 * @return array ok, error
 */
function ws_board_import_stage($viewer, $files, $token)
{
    $fail = function ($error, $dir = '') {
        ws_board_import_remove($dir);

        return array('ok' => false, 'error' => $error);
    };

    if (!is_array($files) || (count($files) !== 1)) {
        return $fail(ws_board_import_error_text('not_one_file'));
    }

    $file = $files[0];
    $name = (string) ($file['name'] ?? '');
    $limits = function_exists('pg_upload_limits') ? pg_upload_limits() : array();
    $upload_error = ws_note_import_upload_error($name, (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE), (int) ($limits['file_max'] ?? 0));

    if ($upload_error !== '') {
        return $fail($upload_error);
    }

    if (strtolower(pathinfo($name, PATHINFO_EXTENSION)) !== 'json') {
        return $fail(ws_board_import_error_text('not_one_file'));
    }

    $tmp = (string) ($file['tmp_name'] ?? '');

    if (($tmp === '') || !is_uploaded_file($tmp)) {
        return $fail(ws_board_import_error_text(''));
    }

    $size = (int) @filesize($tmp);

    if ($size > ws_board_import_bytes_max()) {
        return $fail(ws_board_import_error_text('too_large'));
    }

    $read = ws_board_import_trello_read((string) @file_get_contents($tmp), ws_board_import_tone_names());

    if (!$read['ok']) {
        return $fail(ws_board_import_error_text($read['error'], $read['count']));
    }

    return ws_board_import_stage_board($viewer, $read['board'], $name, $token);
}

/**
 * Keeps a board the reader has read as the stage of that name: its folder
 * and stage.json, bound to the person. The panel's upload and the API's
 * POST /workspace/board-imports (which adds app and request) both end here.
 *
 * @param array  $viewer
 * @param array  $board the reader's board
 * @param string $name  the file's name, for the summary
 * @param string $token the stage's name, made by the caller
 * @param array  $extra more keys kept in stage.json
 * @return array ok, error
 */
function ws_board_import_stage_board($viewer, $board, $name, $token, $extra = array())
{
    $dir = ws_board_import_stage_dir($token);

    if (($dir === '') || (!is_dir($dir) && !@mkdir($dir, 0755, true))) {
        ws_note_import_log_failure('creating the board stage folder');

        return array('ok' => false, 'error' => ws_board_import_error_text(''));
    }

    $saved = ws_board_import_save(array_merge((array) $extra, array(
        'dir'     => $dir,
        'user'    => (int) $viewer['id'],
        'created' => time(),
        'file'    => mb_substr((string) $name, 0, 200),
        'board'   => $board,
    )));

    if (!$saved) {
        ws_board_import_remove($dir);

        return array('ok' => false, 'error' => ws_board_import_error_text(''));
    }

    return array('ok' => true, 'error' => '');
}

/**
 * The line that counts what a board brings. The lists beside it count open
 * cards alone, so archived ones among the cards are named. Pure.
 *
 * @param array $counts the reader's counts
 * @return string
 */
function ws_board_import_summary($counts)
{
    $people = (int) $counts['members'];
    $vars = array(
        (int) $counts['lists'],
        (int) $counts['cards'],
        (int) $counts['labels'],
        // "person" has a plural of its own, so its part comes as a whole.
        ($people === 1) ? lang('1 person') : lang(array('string' => '{var:1} people', 'vars' => $people)),
        (int) ($counts['fields'] ?? 0),
    );
    $suffixes = array();

    foreach ($vars as $var) {
        $suffixes[] = ($var === 1) ? '' : 's';
    }

    if (empty($counts['archived'])) {
        return lang(array('string' => '{var:1} list{suffix:1}, {var:2} card{suffix:2}, {var:3} label{suffix:3}, {var:4}, {var:5} field{suffix:5}', 'vars' => $vars, 'suffix' => $suffixes));
    }

    $vars[] = (int) $counts['archived'];

    return lang(array('string' => '{var:1} list{suffix:1}, {var:2} card{suffix:2} ({var:6} archived), {var:3} label{suffix:3}, {var:4}, {var:5} field{suffix:5}', 'vars' => $vars, 'suffix' => $suffixes));
}

/**
 * The preview's answer for a stage: the board's name and topic, counts,
 * the rows to correct, the labels and what is left out.
 *
 * @param array  $viewer
 * @param array  $stage
 * @param string $token
 * @return array
 */
function ws_board_import_preview($viewer, $stage, $token)
{
    $board = $stage['board'];
    $rows = ws_board_import_preview_rows($board, ws_board_import_people($viewer), ws_task_statuses());
    $counts = (array) $board['counts'];

    return array(
        'stage'    => $token,
        'source'   => (string) $board['source'],
        'file'     => (string) ($stage['file'] ?? ''),
        'name'     => (string) $board['name'],
        'topic'    => (string) $board['topic'],
        'counts'   => $counts,
        'summary'  => ws_board_import_summary($counts),
        'lists'    => $rows['lists'],
        'members'  => $rows['members'],
        'statuses' => $rows['statuses'],
        'people'   => $rows['people'],
        'labels'   => array_values((array) $board['labels']),
        'fields'   => array_values((array) ($board['fields'] ?? array())),
        'archived' => (int) $counts['archived'],
        'warnings' => ws_board_import_warning_lines((array) $board['warnings']),
    );
}

/**
 * The files of a multipart upload named files[], one entry a file; parts
 * that carried no file are left out. Pure.
 *
 * @param mixed $field $_FILES['files']
 * @return array[] name, tmp_name, size, error
 */
function ws_board_import_files($field)
{
    if (!is_array($field) || !isset($field['name'])) {
        return array();
    }

    if (!is_array($field['name'])) {
        $field = array(
            'name'     => array($field['name']),
            'tmp_name' => array($field['tmp_name'] ?? ''),
            'size'     => array($field['size'] ?? 0),
            'error'    => array($field['error'] ?? UPLOAD_ERR_NO_FILE),
        );
    }

    $out = array();

    foreach (array_keys($field['name']) as $key) {
        $error = (int) ($field['error'][$key] ?? UPLOAD_ERR_NO_FILE);

        if ($error === UPLOAD_ERR_NO_FILE) {
            continue;
        }

        $out[] = array(
            'name'     => is_scalar($field['name'][$key]) ? (string) $field['name'][$key] : '',
            'tmp_name' => is_scalar($field['tmp_name'][$key] ?? null) ? (string) $field['tmp_name'][$key] : '',
            'size'     => (int) ($field['size'][$key] ?? 0),
            'error'    => $error,
        );
    }

    return $out;
}
