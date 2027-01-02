<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - editing a picture, a text file, a workbook or a document
 * posted in a conversation.
 *
 * The person who posted the file may edit it: the edited file takes the old
 * one's place in the message, the message reads "edited", and the file it
 * replaced stays in the file manager, listed in ws_file_edits as one of the
 * message's earlier versions. Anybody else who may write in the channel edits
 * a copy instead, which is posted as their own message in reply to the
 * original; the original message and its file stay exactly as they were.
 *
 * Pictures are edited in the panel's image editor (assets/js/pg_image_editor.js,
 * saved through workspace_file_save.php); text files - Markdown, plain text, CSV and the
 * like - in the text window of the channel screen, through ws_file_text and
 * ws_file_text_save; the cells of an Excel workbook and the paragraphs of a
 * Word document in their preview window, through ws_file_office and
 * ws_file_office_save (written into a copy by includes/fn/office_edit.php,
 * never into the file the message carries).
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
 * The largest text file opened for reading or editing, in bytes.
 */
define('WS_FILE_TEXT_MAX', 512 * 1024);

/**
 * Is the history of edited files installed (4.111)?
 *
 * @return bool
 */
function ws_file_edits_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = pg_schema_has('ws_file_edits');
    }

    return $ready;
}

/**
 * The extensions of the files opened as text.
 *
 * @return string[]
 */
function ws_file_text_extensions()
{
    return array('txt', 'md', 'markdown', 'csv', 'tsv', 'log', 'json', 'yaml', 'yml', 'ini');
}

/**
 * Is this a file the text window opens?
 *
 * @param string $name
 * @return bool
 */
function ws_file_is_text($name)
{
    return in_array(strtolower((string) pathinfo((string) $name, PATHINFO_EXTENSION)), ws_file_text_extensions(), true);
}

/**
 * Is this a Markdown file (drawn the way a message is)?
 *
 * @param string $name
 * @return bool
 */
function ws_file_is_markdown($name)
{
    return in_array(strtolower((string) pathinfo((string) $name, PATHINFO_EXTENSION)), array('md', 'markdown'), true);
}

/**
 * The headings of a Markdown file ("# Title") as bold lines, outside blocks
 * of code, so the file reads the way it was meant to in a message's markup.
 *
 * @param string $text
 * @return string
 */
function ws_markdown_headings($text)
{
    $lines = preg_split('/\r\n|\r|\n/', (string) $text);
    // The blocks of code as the conversation draws them (render.php): a line
    // that only starts with backticks opens none, and only a bare fence
    // closes one.
    $code = ws_code_fence_lines($lines);

    foreach ($lines as $index => $line) {
        // A closing run of # counts only after a space, so "# C#" keeps its #.
        if (!isset($code[$index]) && preg_match('/^ {0,3}#{1,6}[ \t]+(.+?)(?:[ \t]+#+)?[ \t]*$/u', $line, $match)) {
            $lines[$index] = '**' . str_replace('*', '\\*', $match[1]) . '**';
        }
    }

    return implode("\n", $lines);
}

/**
 * The words of a text file in the file manager, as UTF-8.
 *
 * @param int  $file_id
 * @param bool $text_only only for the files the text window opens
 * @return string|null null when it is missing, too large or not text
 */
function ws_file_text_read($file_id, $text_only = false)
{
    $row = db_item("SELECT name FROM files WHERE id = '" . (int) $file_id . "'");

    if (!is_array($row) || ($text_only && !ws_file_is_text($row['name']))) {
        return null;
    }

    // The local file, or a copy of one moved to the object store.
    $path = pg_file_reader_path($row['name']);

    if (($path === '') || ((int) @filesize($path) > WS_FILE_TEXT_MAX)) {
        return null;
    }

    $text = @file_get_contents($path);

    return is_string($text) ? ws_file_text_decode($text) : null;
}

/**
 * The encoding a text file in the file manager is written in
 * (ws_file_text_encoding()), so a save writes it back the same way.
 *
 * @param int $file_id
 * @return string utf-8 when the file cannot be read
 */
function ws_file_text_source_encoding($file_id)
{
    $name = (string) db_value("SELECT name FROM files WHERE id = '" . (int) $file_id . "'");
    $path = ($name !== '') ? pg_file_reader_path($name) : '';
    $bytes = ($path !== '') ? @file_get_contents($path) : false;

    return is_string($bytes) ? ws_file_text_encoding($bytes) : 'utf-8';
}

/**
 * The encoding ws_file_text_decode() reads a text file's bytes in: a UTF-16
 * byte order mark (little or big endian), a UTF-8 one, valid UTF-8 without
 * one, else the code page of its country (pg_text_file_encoding()).
 *
 * @param string $bytes
 * @return string utf-16le | utf-16be | utf-8-bom | utf-8 | windows-1250 | sjis-win | …
 */
function ws_file_text_encoding($bytes)
{
    $bytes = (string) $bytes;
    $bom = substr($bytes, 0, 2);

    if ($bom === "\xFF\xFE") {
        return 'utf-16le';
    }

    if ($bom === "\xFE\xFF") {
        return 'utf-16be';
    }

    if (substr($bytes, 0, 3) === "\xEF\xBB\xBF") {
        return 'utf-8-bom';
    }

    return strtolower(pg_text_file_encoding($bytes));
}

/**
 * Edited words (UTF-8) as the bytes of a file in the encoding it was read
 * in, its byte order mark kept, and none added to a file that had none, so
 * the program the file came from opens it as before. Pure.
 *
 * @param string $text
 * @param string $encoding ws_file_text_encoding()
 * @return string|null null when a character cannot be written in it
 */
function ws_file_text_encode($text, $encoding)
{
    $text = (string) $text;

    if (!mb_check_encoding($text, 'UTF-8')) {
        return null;
    }

    $marks = array('utf-16le' => "\xFF\xFE", 'utf-16be' => "\xFE\xFF", 'utf-8-bom' => "\xEF\xBB\xBF");
    $charsets = array('utf-16le' => 'UTF-16LE', 'utf-16be' => 'UTF-16BE');

    if (!isset($charsets[$encoding])) {
        return isset($marks[$encoding]) ? $marks[$encoding] . $text : pg_text_file_bytes($text, $encoding);
    }

    $bytes = @mb_convert_encoding($text, $charsets[$encoding], 'UTF-8');

    // A character the encoding has no place for comes out as "?": read
    // back, the words differ.
    if (!is_string($bytes) || (@mb_convert_encoding($bytes, 'UTF-8', $charsets[$encoding]) !== $text)) {
        return null;
    }

    return ($marks[$encoding] ?? '') . $bytes;
}

/**
 * Edited words as the bytes the text window saves: in the encoding the file
 * was read in, or, when one of the letters has no byte there, as UTF-8 once
 * the person has said so. Before that the refusal asks for it (code
 * "encoding").
 *
 * @param string $text
 * @param string $name     the file's name
 * @param string $encoding ws_file_text_encoding()
 * @param bool   $utf8     the person chose UTF-8
 * @param bool   $may      the person may save the file there, so may be asked
 * @return array ok, bytes, error, code
 */
function ws_file_text_save_bytes($text, $name, $encoding, $utf8, $may)
{
    $bytes = ws_file_text_encode($text, $encoding);

    if ($bytes !== null) {
        return array('ok' => true, 'bytes' => $bytes, 'error' => '', 'code' => '');
    }

    $refused = array('ok' => false, 'bytes' => '', 'error' => lang('Some of the characters you wrote cannot be saved in this file\'s encoding. Remove them and save again.'), 'code' => '');

    // Text that is no UTF-8 itself is not cured by saving it as UTF-8.
    if (!$may || !mb_check_encoding((string) $text, 'UTF-8')) {
        return $refused;
    }

    if (!$utf8) {
        return array('error' => lang(array('string' => 'Some of the characters you wrote cannot be saved in this file\'s encoding ({var:1}). Save the file as UTF-8?', 'vars' => pg_text_encoding_label($encoding))), 'code' => 'encoding') + $refused;
    }

    $bytes = ws_file_text_as_utf8($text, $name);

    if ($bytes === null) {
        return array('error' => lang('This file names its own encoding in a way that cannot be changed here. Remove the characters it cannot hold and save again.')) + $refused;
    }

    return array('ok' => true, 'bytes' => $bytes, 'error' => '', 'code' => '');
}

/**
 * A text file's words as the bytes of a UTF-8 file: a .csv or .tsv with the
 * byte order mark Excel tells UTF-8 by; a text that is XML or HTML with the
 * encoding its XML declaration and meta tags name changed to UTF-8. Pure.
 *
 * @param string $text
 * @param string $name
 * @return string|null null when a name of an encoding is left that is not UTF-8
 */
function ws_file_text_as_utf8($text, $name)
{
    $text = (string) $text;

    if (in_array(strtolower((string) pathinfo((string) $name, PATHINFO_EXTENSION)), array('csv', 'tsv'), true)) {
        return "\xEF\xBB\xBF" . $text;
    }

    // Words about a tag are words: only a text that starts with one names
    // its encoding so, and only before its body.
    if (strncmp(ltrim($text), '<', 1) !== 0) {
        return $text;
    }

    $head_end = stripos($text, '<body');
    $head = ($head_end === false) ? $text : (string) substr($text, 0, $head_end);
    $rest = (string) substr($text, strlen($head));
    $named = array('/^(\s*<\?xml\s[^>]*?\bencoding\s*=\s*["\']\s*)([\w.:-]+)/i', '/(<meta\s[^>]*?\bcharset\s*=\s*["\']?\s*)([\w.:-]+)/i');
    $head = preg_replace($named, '${1}UTF-8', $head);

    if (!is_string($head)
        || preg_match('/^\s*<\?xml\s[^>]*\bencoding\b(?!\s*=\s*["\']\s*UTF-8\s*["\'])/i', $head)
        || preg_match('/<meta\s[^>]*\bcharset\b(?!\s*=\s*["\']?\s*UTF-8\b)/i', $head)) {
        return null;
    }

    return $head . $rest;
}

/**
 * The bytes of a text file as UTF-8. A byte order mark is not part of the
 * text; one of UTF-16 (Notepad's and Excel's "Unicode text") says what the
 * rest is written in; one that is not UTF-8 is read in the code page of its
 * country (pg_text_file_encoding()).
 *
 * @param string $bytes
 * @return string|null null for what is no text (NUL bytes once decoded)
 */
function ws_file_text_decode($bytes)
{
    $text = (string) $bytes;
    $bom = substr($text, 0, 2);

    if (substr($text, 0, 3) === "\xEF\xBB\xBF") {
        $text = substr($text, 3);
    } elseif (($bom === "\xFF\xFE") || ($bom === "\xFE\xFF")) {
        $converted = @mb_convert_encoding(substr($text, 2), 'UTF-8', ($bom === "\xFF\xFE") ? 'UTF-16LE' : 'UTF-16BE');
        $text = is_string($converted) ? $converted : '';
    }

    if (!mb_check_encoding($text, 'UTF-8')) {
        $text = pg_text_file_utf8($text, pg_text_file_encoding($text));
    }

    // Anything with NUL bytes in it is not text.
    if (strpos($text, "\0") !== false) {
        return null;
    }

    return $text;
}

/**
 * The message a file edit is about, checked: readable, not deleted, with a
 * file of the right kind.
 *
 * @param array  $viewer
 * @param int    $message_id
 * @param string $kind image | text | office (a Word document or an Excel workbook)
 * @param string $part '' for the message's own file, drawing for a canvas's
 *                     drawing added beside its page
 * @return array|string [message, channel], or the error
 */
function ws_file_edit_target($viewer, $message_id, $kind, $part = '')
{
    $message = ws_message($message_id);
    $channel = $message ? ws_channel($message['channel_id']) : null;

    if (!$message || !$channel || !ws_can_read_channel($viewer, $channel) || ((int) $message['deleted_at'] > 0)) {
        return lang('That message could not be found.');
    }

    // A canvas's drawing added beside its page (canvas_parts.php): the
    // part's file stands for the message's, under its own name.
    if ($part !== '') {
        $message = ws_canvas_part_message($message, $part);

        if (!$message) {
            return lang('The file could not be found.');
        }

        $message['file_name'] = pg_row_own_name((string) db_value("SELECT name FROM files WHERE id = '" . (int) $message['file_id'] . "'"), (int) $message['file_id']);
    }

    if (((int) $message['file_id'] <= 0) || ((string) db_value("SELECT name FROM files WHERE id = '" . (int) $message['file_id'] . "'") === '')) {
        return lang('The file could not be found.');
    }

    if ($kind === 'image') {
        $fits = (ws_file_kind($message['file_name']) === 'image');
    } elseif ($kind === 'office') {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/office.php');
        $fits = (pg_office_kind($message['file_name']) !== '');
    } else {
        $fits = ws_file_is_text($message['file_name']);
    }

    if (!$fits) {
        return lang('This file cannot be edited here.');
    }

    // A macro file posted before channels refused them: its edited copy or
    // replacement would be refused, so a window opened earlier is told now,
    // before the file is rewritten.
    if (($kind === 'office') && ws_upload_refused($message['file_name'])) {
        return ws_upload_refused_message($message['file_name']);
    }

    return array($message, $channel);
}

/**
 * A message's workbook with changed cells written in, or its document with
 * changed paragraphs, as the bytes of a new file. The changes go into a copy
 * (pg_office_xlsx_save() or pg_office_docx_save(), which also check them and
 * the version the person opened); the file the message carries is never
 * written to, so it can stay as the earlier version or as the original
 * somebody else's copy answers.
 *
 * @param array  $message
 * @param mixed  $changes the cells or the paragraphs, as the preview sends them
 * @param string $version what the person opened (pg_office_version())
 * @return array ok, error, data (base64, as the panel sends files)
 */
function ws_file_office_edited($message, $changes, $version)
{
    pg_office_load();

    $fail = function ($error) {
        return array('ok' => false, 'error' => $error, 'data' => '');
    };

    $stored = (string) db_value("SELECT name FROM files WHERE id = '" . (int) $message['file_id'] . "'");
    $path = pg_file_reader_path(basename($stored));

    if (($stored === '') || ($path === '')) {
        return $fail(lang('The file could not be found.'));
    }

    $kind = pg_office_kind($message['file_name']);

    if (!is_array($changes) || empty($changes) || ($kind === '')) {
        return $fail(lang('Nothing was changed.'));
    }

    if ((int) @filesize($path) > ws_upload_max_bytes()) {
        return $fail(lang(array('string' => 'The file is larger than {var:1} MB.', 'vars' => (int) floor(ws_upload_max_bytes() / 1048576))));
    }

    $directory = pg_office_edit_temp_directory();

    if (!is_dir($directory)) {
        @mkdir($directory, 0755, true);
    }

    $copy = $directory . '/office_edit_' . bin2hex(random_bytes(8)) . '.' . $kind;

    if (!@copy($path, $copy)) {
        return $fail(lang('The file could not be saved.'));
    }

    $saved = ($kind === 'xlsx')
        ? pg_office_xlsx_save($copy, $changes, (string) $version, $directory)
        : pg_office_docx_save($copy, $changes, (string) $version, $directory);
    $bytes = $saved['ok'] ? @file_get_contents($copy) : false;
    @unlink($copy);

    if (!$saved['ok']) {
        return $fail($saved['error']);
    }

    if (!is_string($bytes) || ($bytes === '')) {
        return $fail(lang('The file could not be saved.'));
    }

    return array('ok' => true, 'error' => '', 'data' => base64_encode($bytes));
}

/**
 * May the person put an edited file in place of this one? Only in their own
 * message, while they may still write in the channel.
 *
 * @param array $viewer
 * @param array $message
 * @param array $channel
 * @return bool
 */
function ws_file_can_replace($viewer, $message, $channel)
{
    return ($message['sender_kind'] === 'user') && ((int) $message['sender_id'] === (int) $viewer['id'])
        && empty($message['locked']) && ws_can_post_channel($viewer, $channel);
}

/**
 * Was the file opened for editing replaced since? Then saving over it would
 * put the outdated words back over the newer version, unseen.
 *
 * @param array $message      as read now (ws_file_edit_target())
 * @param int   $opened_file_id the file id the editor was opened on; 0 when
 *                            the caller does not name one
 * @param int   $opened       the canvas version it was opened on, 0 when none
 *                            is named: a canvas changed by an application
 *                            stays the same file
 * @param int   $newest       the file's newest version now
 * @return bool
 */
function ws_file_edit_stale($message, $opened_file_id, $opened = 0, $newest = 0)
{
    if (((int) $opened_file_id > 0) && ((int) $opened_file_id !== (int) $message['file_id'])) {
        return true;
    }

    return ((int) $opened > 0) && ((int) $opened !== (int) $newest);
}

/**
 * The name the edited file goes by: the old name, with the extension of what
 * it now is.
 *
 * @param string $name
 * @param string $extension
 * @return string
 */
function ws_file_edit_name($name, $extension)
{
    $base = (string) pathinfo((string) $name, PATHINFO_FILENAME);

    return (($base !== '') ? $base : 'file') . '.' . $extension;
}

/**
 * Whether the person may put an edited file in the place of the one a
 * message carries: the checks of ws_message_file_replace() before the file
 * itself (ws_upload_check()), with nothing kept.
 *
 * @param array $viewer
 * @param array $message
 * @param array $channel
 * @return array ok, error
 */
function ws_message_file_replace_check($viewer, $message, $channel)
{
    if (!ws_file_can_replace($viewer, $message, $channel)) {
        return array('ok' => false, 'error' => lang('Only the one who posted a file can replace it. Send an edited copy instead.'));
    }

    if (!ws_file_edits_ready()) {
        return array('ok' => false, 'error' => lang('The workspace is not installed yet: the database has to be updated first.'));
    }

    return array('ok' => true, 'error' => '');
}

/**
 * The kind of edit a message's file takes in place (ws_file_edit_target()):
 * image, office (a Word document or an Excel workbook) or text, from its
 * name; '' for a file no editor opens. Pure but for pg_office_kind().
 *
 * @param string $name
 * @return string image | office | text | ''
 */
function ws_file_edit_kind($name)
{
    if (ws_file_kind($name) === 'image') {
        return 'image';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/office.php');

    if (pg_office_kind($name) !== '') {
        return 'office';
    }

    return ws_file_is_text($name) ? 'text' : '';
}

/**
 * Puts an edited file in the place of the one a message carries. The old
 * file stays, as the message's earlier version.
 *
 * @param array  $viewer
 * @param array  $message
 * @param array  $channel
 * @param string $name  the name the file goes by
 * @param string $data  base64, as the panel sends files
 * @param bool   $redacted the edit burnt a redaction in: the earlier version
 *                         is then listed for the editor alone
 * @return array ok, error
 */
function ws_message_file_replace($viewer, $message, $channel, $name, $data, $redacted = false)
{
    $checked = ws_message_file_replace_check($viewer, $message, $channel);

    if (!$checked['ok']) {
        return $checked;
    }

    $stored = ws_store_upload($viewer, $channel, $name, $data);

    if (!$stored['ok']) {
        return array('ok' => false, 'error' => $stored['error']);
    }

    $now = time();

    // The message moves off the file it was read with only: of two saves at
    // once, the second finds the file changed and is refused, instead of
    // leaving the first one's file out of the message and its history.
    db("UPDATE ws_messages SET file_id = '" . (int) $stored['file_id'] . "', file_name = '" . e($stored['name']) . "', edited_at = '" . $now . "'
        WHERE id = '" . (int) $message['id'] . "' AND file_id = '" . (int) $message['file_id'] . "'");

    if (mysqli_affected_rows(db::$con) < 1) {
        ws_upload_discard($stored['file_id']);

        return array('ok' => false, 'error' => lang('This file was changed meanwhile. Open it again to see its newest version.'));
    }

    // 11.0.144: before the upgrade runs the row is written without the flag.
    $flag = pg_schema_has('ws_file_edits', 'redacted');

    db("INSERT INTO ws_file_edits (message_id, original_file_id, original_file_name, edited_file_id, edited_by, created_at" . ($flag ? ', redacted' : '') . ")
        VALUES ('" . (int) $message['id'] . "', '" . (int) $message['file_id'] . "', '" . e(mb_substr((string) $message['file_name'], 0, 255)) . "',
            '" . (int) $stored['file_id'] . "', '" . (int) $viewer['id'] . "', '" . $now . "'" . ($flag ? ", '" . ($redacted ? 1 : 0) . "'" : '') . ")");

    ws_message_touch($message['id']);

    return array('ok' => true, 'error' => '');
}

/**
 * Posts an edited copy of somebody's file as the person's own message, in
 * reply to the original.
 *
 * @param array  $viewer
 * @param array  $message
 * @param array  $channel
 * @param string $name
 * @param string $data base64
 * @return array ok, error, message_id
 */
function ws_message_file_send($viewer, $message, $channel, $name, $data)
{
    // No message, no file: a copy nobody can reach is not left behind.
    return ws_message_send_file($viewer, $channel, '', $name, $data, array('parent_id' => (int) $message['id']));
}

/**
 * The rows of ws_file_edits a viewer may see. Every version up to the newest
 * redacted edit - that edit's own earlier version and all older ones - shows
 * what the redaction covers, so only the person who made that edit sees
 * them; versions after it are listed for everyone. The files themselves stay
 * in the file manager under their folder's access.
 *
 * @param array[] $rows      id, edited_by and, from 11.0.144, redacted
 * @param int     $viewer_id
 * @return array[] the visible rows, in their order
 */
function ws_file_edits_visible($rows, $viewer_id)
{
    $cut = null;

    foreach ((array) $rows as $row) {
        if (!empty($row['redacted']) && (($cut === null) || ((int) $row['id'] > (int) $cut['id']))) {
            $cut = $row;
        }
    }

    if (($cut === null) || (((int) $viewer_id > 0) && ((int) $cut['edited_by'] === (int) $viewer_id))) {
        return array_values((array) $rows);
    }

    return array_values(array_filter((array) $rows, function ($row) use ($cut) { return (int) $row['id'] > (int) $cut['id']; }));
}

/**
 * The earlier versions of a message's file the viewer may see, newest first.
 *
 * @param int $message_id
 * @param int $viewer_id
 * @return array[] name, url, by, time, by_id, created_at, stored (the file manager's name)
 */
function ws_file_history($message_id, $viewer_id = 0)
{
    if (!ws_file_edits_ready()) {
        return array();
    }

    $rows = (array) db_items("SELECT e.*, f.name AS stored_name FROM ws_file_edits e
        LEFT JOIN files f ON f.id = e.original_file_id
        WHERE e.message_id = '" . (int) $message_id . "'
        ORDER BY e.id DESC LIMIT 50");
    $rows = ws_file_edits_visible($rows, $viewer_id);

    $people = ws_people(array_map(function ($row) { return (int) $row['edited_by']; }, $rows));
    $out = array();

    foreach ($rows as $row) {
        $out[] = array(
            'name' => (string) $row['original_file_name'],
            'url'  => ((string) $row['stored_name'] !== '') ? PATH . encode_url_path($row['stored_name']) : '',
            'by'   => (string) ($people[(int) $row['edited_by']]['name'] ?? ''),
            'time' => ws_time_label($row['created_at']),
            // For the external API: who and when, as numbers.
            'by_id'      => (int) $row['edited_by'],
            'created_at' => (int) $row['created_at'],
            'stored'     => (string) $row['stored_name'],
        );
    }

    return $out;
}

/**
 * How many earlier versions of each message's file the viewer's history
 * lists (ws_file_history()): a redacted edit's hidden versions are not
 * counted, or the message would offer versions the list then leaves out.
 *
 * @param int[] $message_ids
 * @param int   $viewer_id
 * @return array message id => count
 */
function ws_file_versions_map($message_ids, $viewer_id = 0)
{
    $message_ids = array_filter(array_map('intval', (array) $message_ids));

    if (empty($message_ids) || !ws_file_edits_ready()) {
        return array();
    }

    // 11.0.144: before the upgrade runs no row is redacted.
    $flag = pg_schema_has('ws_file_edits', 'redacted');

    return ws_file_versions_counts((array) db_items("SELECT id, message_id, edited_by" . ($flag ? ', redacted' : '') . " FROM ws_file_edits
        WHERE message_id IN (" . implode(',', array_unique($message_ids)) . ")"), $viewer_id);
}

/**
 * The counts of ws_file_versions_map() from its rows: per message, the rows
 * ws_file_edits_visible() leaves the viewer; a message with none is left
 * out. Pure.
 *
 * @param array[] $rows      id, message_id, edited_by and, from 11.0.144, redacted
 * @param int     $viewer_id
 * @return array message id => count
 */
function ws_file_versions_counts($rows, $viewer_id)
{
    $by_message = array();

    foreach ((array) $rows as $row) {
        $by_message[(int) $row['message_id']][] = $row;
    }

    $out = array();

    foreach ($by_message as $message_id => $list) {
        $count = count(ws_file_edits_visible($list, $viewer_id));

        if ($count > 0) {
            $out[$message_id] = $count;
        }
    }

    ksort($out);

    return $out;
}

/**
 * The texts of the file windows.
 *
 * @return array key => text
 */
function ws_file_edit_js_strings()
{
    return array(
        // The channel's Files tab: the mark beside its name and the
        // gallery's next page; Show more / Show less also open and close a
        // long decision on the Decisions tab.
        'tab_files_count'      => ws_js_template('{var:1} file{suffix:1}', 1),
        'pane_show_more'       => lang('Show more'),
        'pane_show_less'       => lang('Show less'),
        'files_more_pictures'  => ws_js_template('Show {var:1} more picture{suffix:1}', 1),
        'files_older'          => lang('Show older files'),
        'file_edit_image'      => lang('Edit in Artifact Canvas'),
        'file_edit_text'       => lang('Open the text'),
        'file_edit_put'        => lang('Put the edited picture in its place'),
        // Its words on a narrow phone (under 576 px).
        'file_edit_put_short'  => lang('Put in place'),
        'file_edit_send'       => lang('Edit and send'),
        'file_text_save'       => lang('Save'),
        'file_text_send'       => lang('Send the edited copy'),
        'file_text_write'      => lang('Text'),
        'file_text_view'       => lang('As it reads'),
        'file_text_readonly'   => lang('Read only: you cannot write in this channel.'),
        'file_text_mine_help'  => lang('The edited file takes this one\'s place; the earlier version stays in the history.'),
        'file_text_copy_help'  => lang('This file is somebody else\'s: your edited copy is sent as your message in reply, the original stays as it is.'),
        'file_text_utf8'       => lang('Save as UTF-8'),
        'file_text_unchanged'  => lang('Nothing was changed.'),
        'file_replaced'        => lang('The file was replaced. The earlier version stays in the history.'),
        'file_copy_sent'       => lang('Your edited copy was sent.'),
        'file_versions'        => ws_js_template('{var:1} earlier version(s)', 1),
        'file_versions_title'  => lang('Earlier versions'),
        'file_versions_by'     => ws_js_template('replaced by {var:1}', 1),
        // A version whose file was deleted for good in the File Manager.
        'file_versions_gone'   => lang('its file was deleted'),
        'file_editor_loading'  => lang('The Artifact Canvas is loading…'),
        'file_editor_missing'  => lang('The Artifact Canvas could not be loaded.'),
        'file_cells_unsaved'   => lang('The changed cells are not saved. Close the window anyway?'),
        'file_paragraphs_unsaved' => lang('The changed paragraphs are not saved. Close the window anyway?'),
        // "Save as data" in a sheet's preview window: the Data tables'
        // import of the sheet shown (workspace_wtables.php).
        'file_table_save'      => lang('Save as data'),
        'file_table_into'      => lang('Into'),
        'file_table_new'       => ws_js_template('A new table in #{var:1}', 1),
        'file_table_rows'      => lang('Rows added to a table'),
        'file_table_read'      => lang('Read the sheet'),
        'file_table_help'      => lang('The sheet shown becomes the rows of a table; you confirm its columns next. The file stays as it is.'),
    );
}
