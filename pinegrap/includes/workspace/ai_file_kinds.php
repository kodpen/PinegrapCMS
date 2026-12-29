<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the files of a channel an assistant proposes as change kinds
 * of ws_change_types(): a file posted in a channel (a copy of a file of the
 * file manager, a text file the assistant writes, an empty workbook or
 * document), and a message's file edited (a workbook's cells, a document's
 * paragraphs, a text file's words) into a copy posted in reply or saved over
 * the person's own file, or an .xls copied as .xlsx. The person who asked
 * applies each in their own name through the functions the channel's
 * paperclip, the preview window and the Site API's routes call, so nothing
 * here reaches further than they do. Claude proposes the same kinds through
 * workspace.changes.propose, beside its own routes.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/library.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/file_edits.php');

// The most cells or paragraphs one change names, and the longest value.
define('WS_AI_WF_CHANGES_MAX', 500);
define('WS_AI_WF_VALUE_MAX', 4000);

/**
 * The permissions of the application these kinds are proposed under: the
 * scope of the Site API's routes that write the same (POST
 * /workspace/channels/{id}/files, …/library-files, …/office-files,
 * /workspace/messages/{id}/file and …/file/office…) and the one read_file
 * reads with. Pure.
 *
 * @return array kind => scopes
 */
function ws_ai_wf_scopes()
{
    return array(
        'channel_file' => array('workspace:read', 'workspace:write'),
        'message_file' => array('workspace:read', 'workspace:write'),
    );
}

/**
 * Why Pinegrap AI may not propose a change of this kind: its application
 * lacks a permission it is written with. The words name the permission and
 * where it is granted, with the hint Claude gets on an insufficient_scope
 * answer. Pure but for the hint.
 *
 * @param string   $type   a kind of ws_change_types()
 * @param string[] $scopes the application's permissions
 * @return string the refusal, '' when it may
 */
function ws_ai_wf_scope_refusal($type, $scopes)
{
    $kinds = ws_ai_wf_scopes();

    if (!isset($kinds[(string) $type])) {
        return '';
    }

    $lacking = array_values(array_diff($kinds[(string) $type], (array) $scopes));

    if (empty($lacking)) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/agent_guide_hints.php');
    $hint = pg_agent_guide_hint('insufficient_scope');

    return 'Pinegrap AI\'s application lacks the permission ' . implode(' and ', $lacking) . ' for a ' . $type . ' change. '
        . 'Tell the person who asked that an administrator grants it on the Pinegrap AI row of Site Settings > Assistants and agents, and propose nothing of this kind.'
        . (is_array($hint) ? ' ' . $hint['hint'] : '');
}

/**
 * The kinds this file adds to ws_change_types(), joined by ws_ai_wk_kinds().
 * Both post or change what the channel's members read, so the leave card
 * asks for each one by one (ws_talk_leave_kinds()).
 *
 * @return array kind => as ws_change_types() holds one
 */
function ws_ai_wf_kinds()
{
    if (!function_exists('ws_message_send_file_bytes') || !function_exists('ws_file_office_edited')) {
        return array();
    }

    $id = array(1, 2147483647);
    $text_max = (int) floor(WS_FILE_TEXT_MAX / 4);

    return array(
        'channel_file' => array(
            'label'    => lang('File in a channel'),
            'area'     => 'channels', 'hint' => 'post one, new xlsx or docx',
            'right'    => '',
            'tag'      => '',
            'scope'    => 'workspace:write',
            // "file" lists the formats of a drawing alone, so what is asked for
            // as a workbook or a document starts with this kind's rules.
            'words'    => array('excel', 'xlsx', 'docx', 'workbook', 'spreadsheet', 'çalışma kitabı', 'word document', 'word file', 'word dosya', 'word belge', 'word doküman'),
            'table'    => 'ws_messages',
            'actions'  => array('create'),
            'required' => array('channel_id'),
            // The channel's members may open the file.
            'tier3'    => array('channel_id'),
            'names'    => array('name'),
            'fields'   => array(
                'channel_id' => array('int', $id, lang('Channel'), ''),
                'file_id'    => array('int', $id, lang('File of the file manager'), ''),
                'new'        => array('enum', array('xlsx', 'docx'), lang('New file'), ''),
                'name'       => array('text', 200, lang('Name'), ''),
                'content'    => array('long', $text_max, lang('Text'), '', 'whole'),
                'text'       => array('long', 4000, lang('Message'), ''),
                'parent_id'  => array('int', $id, lang('In reply to'), ''),
            ),
            'guide'    => 'Posts a file as the person who applies it. channel_id: as <#channel:ID> names it. Give one of: file_id (a file search_records gave), new (xlsx an empty workbook, docx an empty document; message_file fills it once posted, note_word posts a document with its text), or name with its extension and content (a whole text file: .txt, .md, .csv). With file_id or new, name is optional: what it is posted as, with the file\'s extension. text: the words beside it; parent_id answers a message there',
        ),
        'message_file' => array(
            'label'    => lang('File of a message'),
            'area'     => 'channels', 'hint' => 'edit one',
            'right'    => '',
            'tag'      => '',
            'scope'    => 'workspace:write',
            'table'    => 'ws_messages',
            'actions'  => array('update'),
            'names'    => array('file_name'),
            'fields'   => array(
                'version'    => array('text', 64, lang('Version'), ''),
                'cells'      => array('answers', array(WS_AI_WF_CHANGES_MAX, WS_AI_WF_VALUE_MAX), lang('Cells'), ''),
                'paragraphs' => array('answers', array(WS_AI_WF_CHANGES_MAX, WS_AI_WF_VALUE_MAX), lang('Paragraphs'), ''),
                'content'    => array('long', $text_max, lang('Text'), '', 'whole'),
                'replace'    => array('bool', 0, lang('Save over the file'), ''),
                'copy'       => array('bool', 0, lang('Save a copy as .xlsx'), ''),
            ),
            'guide'    => 'id is a message whose file read_file read. One of: cells for a workbook (.xlsx), a JSON object of cell => value such as {"B2": "42", "Sheet2!C5": "=SUM(C1:C4)"}, the first shown sheet when no sheet is named; paragraphs for a document (.docx), a JSON object such as {"p3": "new text", "after 5": "a new paragraph", "delete 7": ""} by the [p N] numbers read_file gave; with either, version as read_file gave it. content is the whole new text of a text file, with version when it replaces the file. The changes go into a copy posted in reply; replace true saves over the file instead, only in the person\'s own message (the old file stays as its earlier version). copy true writes an .xls again as .xlsx, posted in reply',
        ),
    );
}

/**
 * Cells named as read_file shows a sheet ("B2", "Sheet2!C5", "'My sheet'!A1")
 * as the edit's list of {sheet, cell, value} (ws_api_office_cell_changes()
 * then checks them against the workbook). Pure.
 *
 * @param array $named cell => value
 * @return array ok, changes; or ok false, error
 */
function ws_ai_wf_cell_list($named)
{
    $changes = array();

    foreach ((array) $named as $name => $value) {
        $name = trim((string) $name);
        $sheet = '';
        $at = strrpos($name, '!');

        if ($at !== false) {
            $sheet = trim(substr($name, 0, $at));
            $name = substr($name, $at + 1);

            if ((strlen($sheet) > 1) && ($sheet[0] === "'") && (substr($sheet, -1) === "'")) {
                $sheet = str_replace("''", "'", substr($sheet, 1, -1));
            }
        }

        $cell = strtoupper(str_replace(array('$', ' '), '', $name));

        if (!preg_match('/^[A-Z]{1,3}[1-9][0-9]{0,6}$/', $cell)) {
            return array('ok' => false, 'error' => lang('Each cell change names a cell such as B2 and its value.'));
        }

        $change = array('cell' => $cell, 'value' => (string) $value);

        if ($sheet !== '') {
            $change['sheet'] = $sheet;
        }

        $changes[] = $change;
    }

    return array('ok' => true, 'changes' => $changes);
}

/**
 * Paragraphs named as the guide asks ("p3", "after 5", "delete 7") as the
 * edit's list of {p, text}, {after, text} and {p, delete}
 * (ws_api_office_paragraph_changes() then checks them). Pure.
 *
 * @param array $named name => text
 * @return array ok, changes; or ok false, error
 */
function ws_ai_wf_paragraph_list($named)
{
    $changes = array();

    foreach ((array) $named as $name => $text) {
        if (!preg_match('/^\s*(p|after|delete)\s*(\d{1,6})\s*$/i', (string) $name, $match)) {
            return array('ok' => false, 'error' => lang('Each paragraph change names one paragraph by p or after, with text, delete, kind or align.'));
        }

        $place = (int) $match[2];

        switch (strtolower($match[1])) {
            case 'p':
                $changes[] = array('p' => $place, 'text' => (string) $text);
                break;

            case 'after':
                $changes[] = array('after' => $place, 'text' => (string) $text);
                break;

            default:
                $changes[] = array('p' => $place, 'delete' => true);
        }
    }

    return array('ok' => true, 'changes' => $changes);
}

/**
 * Which one thing a change of a message's file does: cells, paragraphs,
 * content or copy; '' with the refusal when it names none or more than
 * one, or saves a copy over the file. Pure.
 *
 * @param array $values
 * @return array what, error
 */
function ws_ai_wf_message_move($values)
{
    $moves = array();

    foreach (array('cells', 'paragraphs', 'content') as $field) {
        if (array_key_exists($field, (array) $values)) {
            $moves[] = $field;
        }
    }

    if (!empty($values['copy'])) {
        $moves[] = 'copy';
    }

    if (count($moves) !== 1) {
        return array('what' => '', 'error' => lang('Change a file one way at a time: its cells, its paragraphs, its text, or a copy.'));
    }

    if (($moves[0] === 'copy') && !empty($values['replace'])) {
        return array('what' => '', 'error' => lang('A copy is posted beside the file, never saved over it.'));
    }

    return array('what' => $moves[0], 'error' => '');
}

/**
 * Which file a new channel file is: file_id, new or content; '' with the
 * refusal when none or more than one is given. Pure.
 *
 * @param array $values
 * @return array from, error
 */
function ws_ai_wf_channel_source($values)
{
    $from = array();

    foreach (array('file_id', 'new', 'content') as $field) {
        if (isset($values[$field]) && ((string) $values[$field] !== '')) {
            $from[] = $field;
        }
    }

    if (count($from) !== 1) {
        return array('from' => '', 'error' => lang('Post one file: one of the file manager, a new workbook or document, or a text file.'));
    }

    if (($from[0] === 'content') && !ws_file_is_text((string) ($values['name'] ?? ''))) {
        return array('from' => '', 'error' => lang('A text file needs a name with the extension of a text file, such as notes.txt.'));
    }

    return array('from' => $from[0], 'error' => '');
}

/**
 * Loads the Site API's Office file mappers (api_office_files.php), which
 * the edit of a workbook or a document checks its changes with. False where
 * the file may not be loaded.
 *
 * @return bool
 */
function ws_ai_wf_office_api()
{
    if (function_exists('ws_api_office_cell_changes')) {
        return true;
    }

    if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL') && !defined('PG_INIT_LOADED')) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_office_files.php');

    return function_exists('ws_api_office_cell_changes');
}

/**
 * The edited bytes of a message's workbook or document: the version read,
 * the changes mapped and checked against the file, written into a copy of it
 * (ws_file_office_edited()). The message's file is never written to.
 *
 * @param array  $message
 * @param string $what    cells | paragraphs
 * @param array  $values
 * @return array ok, error, bytes
 */
function ws_ai_wf_office_bytes($message, $what, $values)
{
    pg_office_load();

    $fail = function ($error) {
        return array('ok' => false, 'error' => $error, 'bytes' => '');
    };
    $document = (pg_office_kind((string) $message['file_name']) === 'docx');

    if ($document !== ($what === 'paragraphs')) {
        return $fail($document ? lang('A document is changed by its paragraphs.') : lang('A workbook is changed by its cells.'));
    }

    if (!ws_ai_wf_office_api()) {
        return $fail(lang('That could not be saved.'));
    }

    $path = ws_ai_file_path((int) $message['file_id']);

    if ($path === '') {
        return $fail(lang('The file could not be found.'));
    }

    if (!hash_equals(pg_office_version($path), (string) ($values['version'] ?? ''))) {
        return $fail(lang('The file was changed after it was read. Read it again and send the changes with its new version.'));
    }

    if ($document) {
        $listed = ws_ai_wf_paragraph_list($values['paragraphs']);
        $mapped = $listed['ok'] ? ws_api_office_paragraph_changes($listed['changes']) : $listed;
    } else {
        $listed = ws_ai_wf_cell_list($values['cells']);
        $zip = $listed['ok'] ? pg_office_open($path, $error) : null;

        if ($listed['ok'] && ($zip === null)) {
            return $fail((string) $error);
        }

        $sheets = $zip ? pg_office_xlsx_sheets($zip) : array();

        if ($zip) {
            $zip->close();
        }

        $mapped = $listed['ok'] ? ws_api_office_cell_changes($listed['changes'], $sheets) : $listed;
    }

    if (!$mapped['ok']) {
        return $fail((string) $mapped['error']);
    }

    pg_time_limit(120);
    $edited = ws_file_office_edited($message, $mapped['changes'], (string) $values['version']);

    return $edited['ok'] ? array('ok' => true, 'error' => '', 'bytes' => (string) base64_decode($edited['data'])) : $fail((string) $edited['error']);
}

/**
 * An .xls written again as .xlsx by the shared writer.
 *
 * @param array $message
 * @return array ok, error, bytes
 */
function ws_ai_wf_xls_bytes($message)
{
    pg_office_load();

    if (pg_office_preview_kind((string) $message['file_name']) !== 'xls') {
        return array('ok' => false, 'error' => lang('Only an .xls file is saved as a copy here.'), 'bytes' => '');
    }

    $path = ws_ai_file_path((int) $message['file_id']);
    $target = tempnam(sys_get_temp_dir(), 'pg_xls_copy_');
    // The writer makes the archive itself: an empty file left in its place
    // is no zip.
    @unlink($target);
    $copied = ($path !== '') ? pg_office_xls_copy($path, $target) : array('ok' => false, 'error' => lang('The file could not be found.'));
    $bytes = $copied['ok'] ? (string) @file_get_contents($target) : '';
    @unlink($target);

    return $copied['ok'] ? array('ok' => true, 'error' => '', 'bytes' => $bytes) : array('ok' => false, 'error' => (string) $copied['error'], 'bytes' => '');
}

/**
 * A text file's new words as the preview window writes them: in the
 * encoding and with the byte order mark it came in, never empty. Pure but
 * for lang().
 *
 * @param string $text
 * @param string $encoding ws_file_text_source_encoding()
 * @return array ok, error, bytes
 */
function ws_ai_wf_text_bytes($text, $encoding)
{
    $text = str_replace("\r\n", "\n", (string) $text);

    if (trim($text) === '') {
        return array('ok' => false, 'error' => lang('The file is empty.'), 'bytes' => '');
    }

    $bytes = ws_file_text_encode($text, $encoding);

    if ($bytes === null) {
        return array('ok' => false, 'error' => lang('Some of the characters you wrote cannot be saved in this file\'s encoding. Remove them and save again.'), 'bytes' => '');
    }

    // UTF-16 takes two bytes a letter: the bytes written are measured.
    if (strlen($bytes) > WS_FILE_TEXT_MAX) {
        return array('ok' => false, 'error' => lang(array('string' => 'The file is larger than {var:1} MB.', 'vars' => round(WS_FILE_TEXT_MAX / 1048576, 1))), 'bytes' => '');
    }

    return array('ok' => true, 'error' => '', 'bytes' => $bytes);
}

/**
 * What a card's new words come to for a text file of the file manager. A
 * file whose words could not be read (over WS_FILE_TEXT_MAX, not text) is
 * refused: its card shows it as empty, and all of it would be written over.
 * The rest is written in the encoding the file came in. Pure but for lang().
 *
 * @param string|null $now      ws_file_text_read()
 * @param string      $text     the new words
 * @param string      $encoding ws_file_text_source_encoding()
 * @return array ok, error, bytes
 */
function ws_ai_wf_file_bytes($now, $text, $encoding)
{
    if (!is_string($now)) {
        return array('ok' => false, 'error' => lang('The words of this file cannot be read here, or the file is too large, so they are not changed from here.'), 'bytes' => '');
    }

    // A file may be emptied here; the preview window empties none.
    if (trim((string) $text) === '') {
        return array('ok' => true, 'error' => '', 'bytes' => (string) ws_file_text_encode((substr($now, -1) === "\n") ? "\n" : '', $encoding));
    }

    return ws_ai_wf_text_bytes((string) $text . ((substr($now, -1) === "\n") ? "\n" : ''), $encoding);
}

/**
 * Whether a text file may be saved over: only as the version it was read
 * as, so words written since are not replaced unseen. Pure but for lang().
 *
 * @param bool   $replace saved over the file, not posted as a copy
 * @param string $read    the version read_file gave
 * @param string $now     the file's version now, '' when it cannot be read
 * @return string why not, or ''
 */
function ws_ai_wf_text_version_refusal($replace, $read, $now)
{
    if (!$replace || (((string) $now !== '') && hash_equals((string) $now, (string) $read))) {
        return '';
    }

    return lang('The file was changed after it was read. Read it again and send the changes with its new version.');
}

/**
 * What a change of a message's file comes to for this person, checked as
 * the preview window, the editors' save and the Site API's routes check it:
 * the message and its channel, the name and bytes of the file, whether it
 * takes the old one's place. Nothing is kept.
 *
 * @param array $viewer
 * @param array $record the message
 * @param array $values
 * @return array ok, error, message, channel, name, bytes, replace
 */
function ws_ai_wf_message_plan($viewer, $record, $values)
{
    pg_office_load();

    $fail = function ($error) {
        return array('ok' => false, 'error' => $error);
    };
    $move = ws_ai_wf_message_move($values);

    if ($move['what'] === '') {
        return $fail($move['error']);
    }

    $kinds = array('cells' => 'office', 'paragraphs' => 'office', 'content' => 'text');
    $target = isset($kinds[$move['what']]) ? ws_file_edit_target($viewer, (int) ($record['id'] ?? 0), $kinds[$move['what']]) : null;
    $message = is_array($target) ? $target[0] : ws_message((int) ($record['id'] ?? 0));
    $channel = is_array($target) ? $target[1] : ($message ? ws_channel((int) $message['channel_id']) : null);

    if (is_string($target)) {
        return $fail($target);
    }

    if (!$message || !$channel || ((int) $message['deleted_at'] > 0) || ((int) $message['file_id'] <= 0) || !ws_can_read_channel($viewer, $channel)) {
        return $fail(lang('That message could not be found.'));
    }

    if (function_exists('ws_message_in_past') && ws_message_in_past($message)) {
        return $fail(lang('This message is in an earlier version of the conversation, which is kept as it was.'));
    }

    if (!ws_can_post_channel($viewer, $channel)) {
        return $fail(lang('You cannot post in that channel.'));
    }

    $replace = !empty($values['replace']);

    if ($replace) {
        $ready = ws_message_file_replace_check($viewer, $message, $channel);

        if (!$ready['ok']) {
            return $fail($ready['error']);
        }
    }

    if ($move['what'] === 'copy') {
        $made = ws_ai_wf_xls_bytes($message);
        $name = pg_office_xls_copy_name((string) $message['file_name']);
    } elseif ($move['what'] === 'content') {
        $path = $replace ? ws_ai_file_path((int) $message['file_id']) : '';
        $stale = ws_ai_wf_text_version_refusal($replace, (string) ($values['version'] ?? ''), ($path !== '') ? pg_office_version($path) : '');

        if ($stale !== '') {
            return $fail($stale);
        }

        $made = ws_ai_wf_text_bytes($values['content'], ws_file_text_source_encoding((int) $message['file_id']));
        $name = (string) $message['file_name'];
    } else {
        $made = ws_ai_wf_office_bytes($message, $move['what'], $values);
        $name = (string) $message['file_name'];
    }

    if (!$made['ok']) {
        return $fail($made['error']);
    }

    $checked = ws_ai_wf_post_check($viewer, $channel, $name, $made['bytes'], '', $replace ? -1 : (int) $message['id']);

    return $checked['ok'] ? array('ok' => true, 'error' => '', 'message' => $message, 'channel' => $channel, 'name' => $name, 'bytes' => $made['bytes'], 'replace' => $replace) : $checked;
}

/**
 * The name a posted file goes by: the one given, or the file's own. One the
 * message would carry otherwise is refused: another extension, or a slash,
 * which a stored name loses with all before it. Pure but for the words.
 *
 * @param string $own   the file's own name
 * @param string $given the name proposed, '' for none
 * @return array name, error ('' when it may be used)
 */
function ws_ai_wf_channel_name($own, $given)
{
    $given = trim((string) $given);

    if ($given === '') {
        return array('name' => (string) $own, 'error' => '');
    }

    if (strpbrk($given, '/\\') !== false) {
        return array('name' => '', 'error' => lang('A file name takes no / or \\.'));
    }

    $extension = (string) pathinfo((string) $own, PATHINFO_EXTENSION);

    if (strcasecmp($extension, (string) pathinfo($given, PATHINFO_EXTENSION)) !== 0) {
        return array('name' => '', 'error' => ($extension === '')
            ? lang('The name of this file takes no extension.')
            : lang(array('string' => 'The name of this file ends with .{var:1}, as the file does.', 'vars' => $extension)));
    }

    return array('name' => $given, 'error' => '');
}

/**
 * What a new file of a channel comes to for this person, checked as the
 * paperclip, From the file manager, New spreadsheet and New document and
 * their Site API routes check it. Nothing is kept.
 *
 * @param array $viewer
 * @param array $values
 * @return array ok, error, channel, name, bytes, text, parent_id
 */
function ws_ai_wf_channel_plan($viewer, $values)
{
    pg_office_load();

    $fail = function ($error) {
        return array('ok' => false, 'error' => $error);
    };
    $channel = ws_channel((int) ($values['channel_id'] ?? 0));

    if (!$channel || !ws_can_read_channel($viewer, $channel)) {
        return $fail(lang('Name the channel the file goes into.'));
    }

    if (!ws_can_post_channel($viewer, $channel)) {
        return $fail(lang('You cannot post in that channel.'));
    }

    $source = ws_ai_wf_channel_source($values);
    $text = (string) ($values['text'] ?? '');

    if ($source['from'] === '') {
        return $fail($source['error']);
    }

    if ($source['from'] === 'file_id') {
        $found = ws_library_send_check($viewer, $channel, (int) $values['file_id'], $text);

        if (!$found['ok']) {
            return $fail($found['error']);
        }

        $name = (string) $found['name'];
        $bytes = (string) $found['binary'];
    } elseif ($source['from'] === 'new') {
        $bytes = pg_office_new_bytes((string) $values['new']);
        $name = pg_office_new_name((string) $values['new']);

        if ($bytes === '') {
            return $fail(lang('Only a spreadsheet or a document is made here.'));
        }
    } else {
        $bytes = (string) $values['content'];
        $name = (string) $values['name'];
    }

    // The card shows the name given, so the message carries it. The bytes are
    // a copy: a file of the file manager keeps its own name there.
    $named = ws_ai_wf_channel_name($name, (string) ($values['name'] ?? ''));

    if ($named['error'] !== '') {
        return $fail($named['error']);
    }

    $name = $named['name'];
    $parent_id = (int) ($values['parent_id'] ?? 0);
    $checked = ws_ai_wf_post_check($viewer, $channel, $name, $bytes, $text, $parent_id);

    return $checked['ok'] ? array('ok' => true, 'error' => '', 'channel' => $channel, 'name' => $name, 'bytes' => $bytes, 'text' => $text, 'parent_id' => $parent_id) : $checked;
}

/**
 * The checks a file meets before it is posted (ws_upload_check()) and, when
 * it is posted as a message, the message's (ws_message_send_check(),
 * ws_message_parent_check()).
 *
 * @param array  $viewer
 * @param array  $channel
 * @param string $name
 * @param string $bytes
 * @param string $text      the words beside it
 * @param int    $parent_id the message it answers, 0 for none, -1 when it is
 *                          no new message (a file saved over another)
 * @return array ok, error
 */
function ws_ai_wf_post_check($viewer, $channel, $name, $bytes, $text, $parent_id)
{
    $upload = ws_upload_check($viewer, $channel, $name, $bytes);

    if (!$upload['ok']) {
        return array('ok' => false, 'error' => $upload['error']);
    }

    if ($parent_id < 0) {
        return array('ok' => true, 'error' => '');
    }

    $message = ws_message_send_check($viewer, $channel, $text, array('file_id' => PHP_INT_MAX, 'parent_id' => $parent_id));

    if (!$message['ok']) {
        return array('ok' => false, 'error' => $message['error']);
    }

    $refused = ws_message_parent_check($channel, $parent_id);

    return ($refused !== '') ? array('ok' => false, 'error' => $refused) : array('ok' => true, 'error' => '');
}

/**
 * ws_change_check() for this file's kinds: asked when the change is
 * proposed and again when it is applied.
 *
 * @param array      $viewer
 * @param string     $type
 * @param string     $action
 * @param array|null $record
 * @param array      $values
 * @return string why not, or ''
 */
function ws_ai_wf_check($viewer, $type, $action, $record, $values)
{
    if (empty($viewer['member'])) {
        return lang('Only the team\'s members post files in its channels.');
    }

    $plan = ($type === 'channel_file') ? ws_ai_wf_channel_plan($viewer, (array) $values) : ws_ai_wf_message_plan($viewer, (array) $record, (array) $values);

    return $plan['ok'] ? '' : (string) $plan['error'];
}

/**
 * What read_file adds for a workbook or a document an edit can change: the
 * version an edit hands back, and a document's paragraphs numbered as
 * paragraphs takes them ([p N] before each). Empty for every other file.
 *
 * @param string $path the file on disk
 * @param string $name its name
 * @param array  $read pg_office_read()
 * @return array version, text (null to keep the reader's)
 */
function ws_ai_wf_read_extra($path, $name, $read)
{
    pg_office_load();

    $kind = pg_office_kind((string) $name);

    if ($kind === '') {
        return array();
    }

    $extra = array('version' => pg_office_version($path), 'text' => null);

    if (($kind === 'docx') && ws_ai_wf_office_api()) {
        $lines = array();

        foreach (ws_api_office_paragraphs((string) ($read['html'] ?? '')) as $paragraph) {
            $mark = ($paragraph['kind'] === 'heading') ? '# ' : (($paragraph['kind'] === 'list_item') ? '- ' : '');
            $lines[] = (($paragraph['p'] >= 0) ? '[p ' . $paragraph['p'] . '] ' : '') . $mark . str_replace("\n", ' ', $paragraph['text']);
        }

        $extra['text'] = implode("\n", $lines);
    }

    return $extra;
}

/* ---------------------------------------------------------------------------
   The writers (ws_change_write())
   --------------------------------------------------------------------------- */

/**
 * A file posted in a channel as a message carrying it, by the person who
 * applies it.
 *
 * @return array ok, error, id (the message)
 */
function ws_change_write_channel_file($viewer, $action, $record, $values)
{
    $plan = empty($viewer['member']) ? array('ok' => false, 'error' => lang('Only the team\'s members post files in its channels.')) : ws_ai_wf_channel_plan($viewer, (array) $values);

    if (!$plan['ok']) {
        return array('ok' => false, 'error' => $plan['error'], 'id' => 0);
    }

    $sent = ws_message_send_file_bytes($viewer, $plan['channel'], $plan['text'], $plan['name'], $plan['bytes'], array('parent_id' => $plan['parent_id']));

    return empty($sent['ok'])
        ? array('ok' => false, 'error' => (string) $sent['error'], 'id' => 0)
        : array('ok' => true, 'error' => '', 'id' => (int) $sent['message_id']);
}

/**
 * A message's file edited, as the person who applies it: posted as a copy
 * in reply, or saved over their own file, which stays as its earlier
 * version.
 *
 * @return array ok, error, id (the message)
 */
function ws_change_write_message_file($viewer, $action, $record, $values)
{
    $plan = empty($viewer['member']) ? array('ok' => false, 'error' => lang('Only the team\'s members post files in its channels.')) : ws_ai_wf_message_plan($viewer, (array) $record, (array) $values);

    if (!$plan['ok']) {
        return array('ok' => false, 'error' => $plan['error'], 'id' => 0);
    }

    if ($plan['replace']) {
        $done = ws_message_file_replace($viewer, $plan['message'], $plan['channel'], $plan['name'], base64_encode($plan['bytes']));
    } else {
        $done = ws_message_send_file_bytes($viewer, $plan['channel'], '', $plan['name'], $plan['bytes'], array('parent_id' => (int) $plan['message']['id']));
    }

    return empty($done['ok'])
        ? array('ok' => false, 'error' => (string) $done['error'], 'id' => 0)
        : array('ok' => true, 'error' => '', 'id' => (int) $plan['message']['id']);
}
