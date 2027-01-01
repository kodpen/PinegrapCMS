<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - files posted into a channel, kept in the file manager.
 *
 * Every channel that has had a file gets a folder of its own, named after the
 * channel, inside a private "Workspace" folder at the top of the file
 * manager. A name already taken anywhere in the file manager gets " [1]",
 * " [2]" ... the way the file manager names a copy. The folders are private:
 * staff see them as they see every private folder, and a basic user holds
 * private access to a channel's folder exactly as long as they are in the
 * channel. get_file.php adds the one thing the folder rights cannot say:
 * anyone in the team may open the files of a public channel.
 *
 * What may be uploaded is what the file manager takes (pg_upload_name_blocked:
 * no PHP, no .htaccess or web.config, no shell or Windows programs), less the
 * few documents a browser would run as a page of this site (SVG, HTML, XML,
 * JavaScript) and the Office files that carry macros.
 *
 * The files of personal notes live under the same Workspace folder, in a
 * "Notes" folder with one folder per note (includes/workspace/notes.php).
 * The file manager's flat Files and Pictures views leave the whole Workspace
 * folder out; staff open it folder by folder. Its "Where used" asks
 * ws_file_usage() which messages and tasks a file is part of.
 *
 * Files posted before a channel had a folder (named "ws-<channel>-..." and
 * kept outside the folders) are moved into it when it is made.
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
 * Extensions a channel refuses on top of the file manager's list: documents
 * that a browser opening them from this site would run as its own page, and
 * the Office files that carry macros (ws_upload_macro_extensions()).
 *
 * @return string[]
 */
function ws_upload_refused_extensions()
{
    return array_merge(
        array('svg', 'svgz', 'html', 'htm', 'xhtml', 'xht', 'xml', 'js', 'mjs', 'swf'),
        ws_upload_macro_extensions()
    );
}

/**
 * The Office forms that carry macros: Word, Excel and PowerPoint documents,
 * templates, add-ins, shows and slides. Office runs their macros once the
 * reader enables content, and a channel is a place many people open files
 * from, so it does not pass them on. The legacy binary forms (.doc, .xls,
 * .ppt) and the binary workbook (.xlsb) can carry macros too but are not
 * listed: they are everyday files, and nothing in their name says whether
 * they do.
 *
 * @return string[]
 */
function ws_upload_macro_extensions()
{
    return array('docm', 'dotm', 'xlsm', 'xltm', 'xlam', 'pptm', 'potm', 'ppsm', 'ppam', 'sldm');
}

/**
 * The lower-cased parts after the first dot of a name, as it was sent and
 * as prepare_file_name() stores it. A name is judged as it is stored, not
 * only as sent (the rule dkim.key follows): the stored form turns other
 * characters into underscores and trims them, transliterates, cuts to 100
 * characters and drops trailing dots, so "q3.xlsm!" is kept as "q3.xlsm"
 * and "q3.doçm" as "q3.docm".
 *
 * @param string $name
 * @return string[]
 */
function ws_upload_name_parts($name)
{
    $base = pg_basename(str_replace('\\', '/', (string) $name));
    $names = array($base);

    if (function_exists('prepare_file_name')) {
        $names[] = prepare_file_name(trim($base));
    }

    $parts = array();

    foreach ($names as $one) {
        $one_parts = explode('.', mb_strtolower($one));
        array_shift($one_parts);
        $parts = array_merge($parts, $one_parts);
    }

    return array_values(array_unique($parts));
}

/**
 * Would a channel refuse this name? The file manager's rule is asked of the
 * name as sent only: a name written entirely in another script is stored
 * with "file" in front of its extension and is not a hidden file.
 *
 * @param string $name
 * @return bool
 */
function ws_upload_refused($name)
{
    $name = (string) $name;

    if (function_exists('pg_upload_name_blocked') && pg_upload_name_blocked($name)) {
        return true;
    }

    return (bool) array_intersect(ws_upload_name_parts($name), ws_upload_refused_extensions());
}

/**
 * What a channel says when it refuses a name: a file with macros is told why
 * and what to send instead; any other name, and one the file manager refuses
 * as well ("shell.php.docm" would be refused without its macros too), gets
 * the sentence every door of the file manager says. The name is matched part
 * by part, as sent and as stored, the way ws_upload_refused() matches it.
 *
 * @param string $name
 * @return string
 */
function ws_upload_refused_message($name)
{
    $name = (string) $name;
    $blocked = function_exists('pg_upload_name_blocked') && pg_upload_name_blocked($name);

    if (!$blocked && array_intersect(ws_upload_name_parts($name), ws_upload_macro_extensions())) {
        return lang(array('string' => 'Sorry, {var:1} was not accepted. Office files with macros cannot be added here; save it without macros (.docx, .xlsx or .pptx) and try again.', 'vars' => $name));
    }

    return function_exists('pg_upload_blocked_message') ? pg_upload_blocked_message($name) : lang('This file type is not allowed.');
}

/**
 * What a file is, for the way it is shown: a picture, a video, a sound, a PDF
 * or anything else.
 *
 * @param string $name
 * @return string image | video | audio | pdf | file
 */
function ws_file_kind($name)
{
    $extension = strtolower((string) pathinfo((string) $name, PATHINFO_EXTENSION));

    if (in_array($extension, array('jpg', 'jpeg', 'png', 'gif', 'webp', 'avif', 'bmp'), true)) {
        return 'image';
    }

    if (in_array($extension, array('mp4', 'webm', 'mov', 'm4v', 'ogv'), true)) {
        return 'video';
    }

    if (in_array($extension, array('mp3', 'm4a', 'wav', 'ogg', 'oga', 'opus', 'aac', 'weba'), true)) {
        return 'audio';
    }

    return ($extension === 'pdf') ? 'pdf' : 'file';
}

/**
 * The largest file a channel takes: 20 MB, or less when the server says so.
 *
 * @return int bytes
 */
function ws_upload_max_bytes()
{
    $max = 20 * 1024 * 1024;

    if (function_exists('pg_upload_limits')) {
        // The file travels base64 inside a JSON body, so the JSON ceiling is
        // the one that applies (see pg_upload_limits()).
        $limits = pg_upload_limits();
        $ceiling = (int) ($limits['json_max'] ?? 0);

        if ($ceiling <= 0) {
            $ceiling = (int) ($limits['file_max'] ?? 0);
        }

        if (($ceiling > 0) && ($ceiling < $max)) {
            $max = $ceiling;
        }
    }

    return $max;
}

/**
 * The largest file a channel or a note takes as a form part: the channel's
 * limit, or the server's own upload limit when that is lower.
 *
 * @return int bytes
 */
function ws_upload_form_max_bytes()
{
    $max = ws_upload_max_bytes();
    $limits = function_exists('pg_upload_limits') ? pg_upload_limits() : array();

    if (((int) ($limits['file_max'] ?? 0) > 0) && ((int) $limits['file_max'] < $max)) {
        $max = (int) $limits['file_max'];
    }

    return $max;
}

/**
 * What the Workspace screen knows of a channel's refusals before it sends a
 * file (BOOT.upload, uploadRefusal() in workspace.js): the form limit and the
 * lists ws_upload_refused() reads, so a file put in the writing box is
 * refused when it is added. The server still asks ws_upload_refused() at the
 * send; a name it refuses only as prepare_file_name() stores it is said then.
 *
 * @return array max (bytes), names, blocked (the file manager's), refused
 *               and macro (a channel's own) extensions
 */
function ws_upload_browser_rules()
{
    return array(
        'max'     => ws_upload_form_max_bytes(),
        'names'   => function_exists('pg_blocked_upload_names') ? pg_blocked_upload_names() : array(),
        'blocked' => function_exists('pg_blocked_upload_extensions') ? pg_blocked_upload_extensions() : array(),
        'refused' => ws_upload_refused_extensions(),
        'macro'   => ws_upload_macro_extensions(),
    );
}

/**
 * Why a file sent as a form part is not taken, read from what PHP says of
 * it: the panel's attachments and the external API's upload say the same.
 *
 * @param int  $error    PHP's upload error code
 * @param bool $uploaded the temporary file is this request's upload
 * @param int  $size     bytes of the temporary file
 * @param int  $max      bytes, ws_upload_form_max_bytes()
 * @return string '' when it is taken
 */
function ws_upload_part_error($error, $uploaded, $size, $max)
{
    $too_large = lang(array('string' => 'The file is larger than {var:1} MB.', 'vars' => (int) floor($max / 1048576)));

    if (in_array((int) $error, array(UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE), true)) {
        return $too_large;
    }

    if (((int) $error !== UPLOAD_ERR_OK) || !$uploaded) {
        return lang('The file could not be read.');
    }

    return ((int) $size > (int) $max) ? $too_large : '';
}

/**
 * The file a panel request carries to a channel or a note: a form part named
 * file, as the screen sends it, or base64 in data, as older screens and
 * scripts do. The name is the request's, else the part's.
 *
 * @param array $request
 * @return array ok, error, name, binary (string, or false when base64 could
 *               not be decoded: the store refuses it)
 */
function ws_upload_request_file($request)
{
    $name = trim((string) ($request['name'] ?? ''));
    $part = (isset($_FILES['file']) && is_array($_FILES['file'])) ? $_FILES['file'] : null;

    if ($part === null) {
        return array('ok' => true, 'error' => '', 'name' => $name, 'binary' => ws_upload_decode((string) ($request['data'] ?? '')));
    }

    $error = is_array($part['error'] ?? null) ? UPLOAD_ERR_NO_FILE : (int) ($part['error'] ?? UPLOAD_ERR_NO_FILE);
    $tmp = is_string($part['tmp_name'] ?? null) ? $part['tmp_name'] : '';
    $uploaded = ($error === UPLOAD_ERR_OK) && ($tmp !== '') && is_uploaded_file($tmp);
    $refusal = ws_upload_part_error($error, $uploaded, $uploaded ? (int) @filesize($tmp) : 0, ws_upload_form_max_bytes());

    if ($refusal !== '') {
        return array('ok' => false, 'error' => $refusal, 'name' => $name, 'binary' => false);
    }

    if ($name === '') {
        $name = is_string($part['name'] ?? null) ? $part['name'] : '';
    }

    $binary = @file_get_contents($tmp);

    return array('ok' => true, 'error' => '', 'name' => $name, 'binary' => ($binary === false) ? false : (string) $binary);
}

/**
 * The largest file an MCP tool call posts: 1 MB, or the channel's own limit
 * when that is lower. The file travels base64 inside one JSON-RPC message
 * the client builds and often its model reads, so the tool is the path for a
 * small file; a larger one goes over the REST route as a form part.
 *
 * @return int bytes
 */
function ws_mcp_upload_max_bytes()
{
    return min(1024 * 1024, ws_upload_max_bytes());
}

/**
 * How many bytes a base64 text decodes to, read from its length alone so a
 * file too large is refused before it is decoded. A data: prefix, line
 * breaks and padding are not the file.
 *
 * @param string $data
 * @return int bytes
 */
function ws_upload_base64_bytes($data)
{
    $parts = explode('base64,', (string) $data, 2);
    $text = rtrim((string) preg_replace('/[\s]+/', '', end($parts)), '=');

    return (int) floor(strlen($text) * 3 / 4);
}

/**
 * Can channels keep their files in folders yet (4.82)?
 *
 * @return bool
 */
function ws_folders_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = pg_schema_has('ws_channels', 'folder_id')
            && pg_schema_has('config', 'ws_folder_id');
    }

    return $ready;
}

/**
 * A new folder, private, under a parent; its name made unique the way the
 * file manager makes it.
 *
 * @param string $name
 * @param int    $parent_id
 * @param int    $user_id
 * @return int the folder id, 0 when it could not be made
 */
function ws_folder_create($name, $parent_id, $user_id)
{
    $parent = db_item("SELECT folder_id, folder_level FROM folder WHERE folder_id = '" . (int) $parent_id . "'");

    if (!is_array($parent)) {
        return 0;
    }

    $name = mb_substr(trim((string) $name), 0, 90);
    $name = ($name === '') ? 'Workspace' : $name;

    if (function_exists('get_unique_name')) {
        $name = get_unique_name(array('name' => $name, 'type' => 'folder'));
    }

    db("INSERT INTO folder (folder_name, folder_parent, folder_level, folder_order, folder_access_control_type, folder_archived, folder_timestamp, folder_user)
        VALUES ('" . e($name) . "', '" . (int) $parent['folder_id'] . "', '" . ((int) $parent['folder_level'] + 1) . "', '0', 'private', '0', UNIX_TIMESTAMP(), '" . (int) $user_id . "')");

    return (int) mysqli_insert_id(db::$con);
}

/**
 * Where a folder the Workspace remembers is now, read afresh: a folder may
 * have been binned, itself or with a folder above it, or taken out since.
 *
 * @param int $folder_id
 * @return string 'live', 'bin', or 'gone' when its row is no longer there
 */
function ws_folder_place($folder_id)
{
    $folder_id = (int) $folder_id;
    $bin_id = (int) pg_recycle_bin_folder_id();
    $rows = array();
    $current = $folder_id;

    while (($current > 0) && !isset($rows[$current])) {
        $row = db_item("SELECT folder_id, folder_parent FROM folder WHERE folder_id = '" . $current . "'");

        if (!is_array($row)) {
            break;
        }

        $rows[$current] = $row;
        $current = (int) $row['folder_parent'];
    }

    if (!isset($rows[$folder_id])) {
        return 'gone';
    }

    return pg_folder_in_bin_chain($rows, $folder_id, $bin_id) ? 'bin' : 'live';
}

/**
 * Why the folder a file was to be written into could not be had, for the
 * answer to who sends the file; '' when nothing went wrong.
 *
 * @param string|null $reason set when given
 * @return string
 */
function ws_folder_fault($reason = null)
{
    static $fault = '';

    if ($reason !== null) {
        $fault = (string) $reason;
    }

    return $fault;
}

/**
 * Takes a folder of the Workspace out of the Recycle Bin, for a file that is
 * written into it. Its number stays, and with it the rule that keeps a direct
 * message's folder from everybody else. Nothing is written into a folder that
 * stays in the bin: it would be deleted with it.
 *
 * @param int $folder_id
 * @param int $home_id where it goes when the folder it came from is not there
 * @param int $user_id
 * @return int the folder id, 0 when it is still in the bin (ws_folder_fault())
 */
function ws_folder_take_out($folder_id, $home_id, $user_id)
{
    if (!function_exists('pg_recycle_take_out_folder')) {
        require_once(PG_FUNCTIONS_DIR . '/view_folder_and_files_f.php');
    }

    $user = array(
        'id'       => (int) $user_id,
        'username' => (string) db_value("SELECT user_username FROM user WHERE user_id = '" . (int) $user_id . "'"),
    );

    if (((int) $home_id > 0) && pg_recycle_take_out_folder($folder_id, $home_id, $user)) {
        return (int) $folder_id;
    }

    // The Workspace folder's own reason is told before this folder's.
    if (ws_folder_fault() === '') {
        ws_folder_fault(lang(array(
            'string' => 'The file was not saved: its folder {var:1} is in the Recycle Bin and could not be taken out. Restore it in the File Manager.',
            'vars'   => array(pg_recycle_display_name('folder', $folder_id)),
        )));
    }

    return 0;
}

/**
 * May an existing top-level folder called Workspace become the Workspace
 * folder? Only when no file sits directly in it and every folder below it
 * is a channel's folder or the notes folder: anything else is the site's own.
 *
 * @param int $files           files directly in the folder
 * @param int $foreign_folders folders below it that are not the Workspace's
 * @return bool
 */
function ws_root_folder_reusable($files, $foreign_folders)
{
    return ((int) $files === 0) && ((int) $foreign_folders === 0);
}

/**
 * The "Workspace" folder at the top of the file manager, made when missing
 * and kept private. Only asked when a file is about to be written, so one
 * that lies in the Recycle Bin is taken out of it.
 *
 * @param int $user_id who is making it, when it is made
 * @return int 0 when the file manager has no top folder, or when it could not
 *             be taken out of the Recycle Bin (ws_folder_fault())
 */
function ws_root_folder_id($user_id = 0)
{
    static $cache = null;

    // A long-running job may outlive the folder's stay outside the bin.
    if (($cache !== null) && (($cache === 0) || (ws_folder_place($cache) === 'live'))) {
        return $cache;
    }

    $stored = (int) db_value("SELECT ws_folder_id FROM config");
    $place = ws_folder_place($stored);

    if ($place === 'bin') {
        $top = (int) db_value("SELECT folder_id FROM folder WHERE folder_parent = '0' ORDER BY folder_id LIMIT 1");

        if (ws_folder_take_out($stored, $top, $user_id) <= 0) {
            return 0;
        }
    }

    if ($place !== 'gone') {
        $open = "folder_id = '" . $stored . "' AND (folder_access_control_type IS NULL OR folder_access_control_type <> 'private')";

        // Asked first: this runs in every Workspace request.
        if ((int) db_value("SELECT COUNT(*) FROM folder WHERE " . $open) > 0) {
            pg_cloudflare_note_files(array(), array($stored));
            db("UPDATE folder SET folder_access_control_type = 'private' WHERE " . $open);
        }

        return $cache = $stored;
    }

    $top = (int) db_value("SELECT folder_id FROM folder WHERE folder_parent = '0' ORDER BY folder_id LIMIT 1");

    if ($top <= 0) {
        return $cache = 0;
    }

    // A folder already called Workspace at the top is taken over rather than
    // doubled, but only when it holds nothing of the site's: taking it over
    // makes it private and closes everything below it as conversation files,
    // so a site's own public "Workspace" folder of page images would answer
    // 403 from the first file posted in a channel. Otherwise a new folder is
    // made beside it (named uniquely by ws_folder_create()).
    $existing = (int) db_value("SELECT folder_id FROM folder WHERE folder_parent = '" . $top . "' AND folder_name = 'Workspace' ORDER BY folder_id LIMIT 1");

    if ($existing > 0) {
        $files = (int) db_value("SELECT COUNT(*) FROM files WHERE folder = '" . $existing . "'");
        $notes = pg_schema_has('config', 'ws_notes_folder_id') ? (int) db_value("SELECT ws_notes_folder_id FROM config") : 0;
        $foreign = (int) db_value("SELECT COUNT(*) FROM folder
            WHERE folder_parent = '" . $existing . "'
                AND folder_id NOT IN (SELECT folder_id FROM ws_channels WHERE folder_id > 0)
                AND folder_id <> '" . $notes . "'");

        if (!ws_root_folder_reusable($files, $foreign)) {
            $existing = 0;
        }
    }

    if ($existing > 0) {
        pg_cloudflare_note_files(array(), array($existing));
        db("UPDATE folder SET folder_access_control_type = 'private' WHERE folder_id = '" . $existing . "'");
        $folder_id = $existing;
    } else {
        $folder_id = ws_folder_create('Workspace', $top, $user_id);
    }

    if ($folder_id > 0) {
        db("UPDATE config SET ws_folder_id = '" . (int) $folder_id . "'");
    }

    return $cache = $folder_id;
}

/**
 * A channel's folder; made on its first file. One in the Recycle Bin is not
 * answered to a reader; for a file to be written it is taken out.
 *
 * @param array $channel
 * @param int   $user_id who is making it
 * @param bool  $create
 * @return int 0 when there is none (and none was to be made), or when it
 *             could not be taken out of the Recycle Bin (ws_folder_fault())
 */
function ws_channel_folder_id($channel, $user_id = 0, $create = true)
{
    if (!ws_folders_ready() || !is_array($channel)) {
        return 0;
    }

    $folder_id = (int) db_value("SELECT folder_id FROM ws_channels WHERE id = '" . (int) $channel['id'] . "'");

    $place = ws_folder_place($folder_id);

    if ($place === 'live') {
        return $folder_id;
    }

    if (!$create) {
        return 0;
    }

    $root = ws_root_folder_id($user_id);

    if ($place === 'bin') {
        return ws_folder_take_out($folder_id, $root, $user_id);
    }

    if ($root <= 0) {
        return 0;
    }

    // A direct message has no name; its folder is named by its number and
    // is hidden from everybody but its two people (pg_explorer_folder_map()).
    // A talk with an assistant likewise, for its one person.
    $folder_name = ((string) ($channel['kind'] ?? '') === 'direct') ? lang('Direct message') . ' ' . (int) $channel['id'] : (string) $channel['name'];

    if ((string) ($channel['kind'] ?? '') === 'assistant') {
        $folder_name = lang('Assistant') . ' ' . (int) $channel['id'];
    }
    $folder_id = ws_folder_create($folder_name, $root, $user_id);

    if ($folder_id <= 0) {
        return 0;
    }

    db("UPDATE ws_channels SET folder_id = '" . $folder_id . "' WHERE id = '" . (int) $channel['id'] . "'");

    // Files posted before the channel had a folder move into it.
    db("UPDATE files f
        INNER JOIN ws_messages m ON m.file_id = f.id AND m.channel_id = '" . (int) $channel['id'] . "'
        SET f.folder = '" . $folder_id . "'
        WHERE f.folder = 0");

    // Everyone already in the channel may open it.
    ws_folder_grant($folder_id, array_map('intval', (array) db_values("SELECT user_id FROM ws_channel_members WHERE channel_id = '" . (int) $channel['id'] . "'")));

    return $folder_id;
}

/**
 * Private access to a folder for the basic users among these people. Staff
 * see every private folder anyway; a right somebody already holds there
 * (edit rights given by hand, say) is left as it is.
 *
 * @param int   $folder_id
 * @param int[] $user_ids
 */
function ws_folder_grant($folder_id, $user_ids)
{
    $folder_id = (int) $folder_id;
    $user_ids = array_values(array_filter(array_map('intval', (array) $user_ids)));

    if (($folder_id <= 0) || empty($user_ids)) {
        return;
    }

    foreach ((array) db_values("SELECT user_id FROM user WHERE user_role = 3 AND user_id IN (" . implode(',', $user_ids) . ")") as $user_id) {
        $held = (int) db_value("SELECT COUNT(*) FROM aclfolder WHERE aclfolder_user = '" . (int) $user_id . "' AND aclfolder_folder = '" . $folder_id . "'");

        if ($held === 0) {
            db("INSERT INTO aclfolder (aclfolder_user, aclfolder_folder, aclfolder_rights, expiration_date)
                VALUES ('" . (int) $user_id . "', '" . $folder_id . "', '1', '0000-00-00')");
        }
    }
}

/**
 * Takes the private access to a folder away again. Only the plain private
 * access the channel gave is taken; edit rights stay.
 *
 * @param int   $folder_id
 * @param int[] $user_ids
 */
function ws_folder_revoke($folder_id, $user_ids)
{
    $folder_id = (int) $folder_id;
    $user_ids = array_values(array_filter(array_map('intval', (array) $user_ids)));

    if (($folder_id <= 0) || empty($user_ids)) {
        return;
    }

    db("DELETE FROM aclfolder
        WHERE aclfolder_folder = '" . $folder_id . "' AND aclfolder_rights = 1
        AND aclfolder_user IN (" . implode(',', $user_ids) . ")");
}

/**
 * What the deletion of a channel or a note does to the folder it leaves
 * behind: the folder and those below it are private, and nobody keeps a right
 * there, an edit right given by hand neither, but a note's author on the
 * note's folder (ws_note_folder_keep_author()). A folder below it that belongs
 * to a record that is there keeps its own. Called in the transaction that
 * deletes the record.
 *
 * @param int $folder_id
 * @param int $author_id the note's author, 0 for a channel or when the author
 *                       does not keep the files
 */
function ws_folder_left_behind($folder_id, $author_id = 0)
{
    $folder_id = (int) $folder_id;
    $author_id = (int) $author_id;

    if (($folder_id <= 0) || (ws_folder_place($folder_id) === 'gone')) {
        return;
    }

    $ids = array($folder_id);

    for ($level = $ids; $level;) {
        $level = array_map('intval', (array) db_values("SELECT folder_id FROM folder WHERE folder_parent IN (" . implode(',', $level) . ")"));

        foreach ($level ? array('ws_channels', 'ws_notes') : array() as $table) {
            $level = ($level && pg_schema_has($table, 'folder_id'))
                ? array_diff($level, array_map('intval', (array) db_values("SELECT folder_id FROM " . $table . " WHERE folder_id IN (" . implode(',', $level) . ")")))
                : $level;
        }

        $level = array_diff($level, $ids);
        $ids = array_merge($ids, $level);
    }

    $in = implode(',', $ids);

    if ($author_id > 0) {
        ws_note_folder_keep_author($folder_id, $author_id);
    }

    db("DELETE FROM aclfolder WHERE aclfolder_folder IN (" . $in . ")"
        . (($author_id > 0) ? " AND NOT (aclfolder_folder = '" . $folder_id . "' AND aclfolder_user = '" . $author_id . "')" : ""));

    pg_cloudflare_note_files(array(), $ids);
    db("UPDATE folder SET folder_access_control_type = 'private'
        WHERE folder_id IN (" . $in . ") AND (folder_access_control_type IS NULL OR folder_access_control_type <> 'private')");
}

/**
 * Keeps a channel's folder rights in step with who is in the channel, and
 * the folders of the notes shared in it (includes/workspace/notes.php). A
 * folder in the Recycle Bin follows too: it comes back with its rights.
 *
 * @param array $channel
 * @param int[] $user_ids
 * @param bool  $in joined (true) or left (false)
 */
function ws_channel_folder_access($channel, $user_ids, $in)
{
    if (function_exists('ws_note_channel_sync')) {
        ws_note_channel_sync((int) $channel['id']);
    }

    $folder_id = ws_folders_ready() ? (int) db_value("SELECT folder_id FROM ws_channels WHERE id = '" . (int) $channel['id'] . "'") : 0;

    if (ws_folder_place($folder_id) === 'gone') {
        return;
    }

    if ($in) {
        ws_folder_grant($folder_id, $user_ids);
    } else {
        ws_folder_revoke($folder_id, $user_ids);
    }
}

/**
 * Renames a channel's folder with the channel.
 *
 * @param array  $channel
 * @param string $name
 */
function ws_channel_folder_rename($channel, $name)
{
    $folder_id = ws_channel_folder_id($channel, 0, false);

    if ($folder_id <= 0) {
        return;
    }

    $current = (string) db_value("SELECT folder_name FROM folder WHERE folder_id = '" . $folder_id . "'");
    $name = mb_substr(trim((string) $name), 0, 90);

    if (($name === '') || ($current === $name)) {
        return;
    }

    if (function_exists('get_unique_name')) {
        $name = get_unique_name(array('name' => $name, 'type' => 'folder'));
    }

    db("UPDATE folder SET folder_name = '" . e($name) . "' WHERE folder_id = '" . $folder_id . "'");
}

/**
 * The bytes of a file the panel sends base64, after a "data:...;base64,"
 * prefix or without one.
 *
 * @param string $data
 * @return string|false false when they could not be decoded
 */
function ws_upload_decode($data)
{
    $parts = explode('base64,', (string) $data, 2);

    return base64_decode(str_replace(' ', '+', end($parts)), true);
}

/**
 * Stores a file posted into a channel, base64 as the panel sends it.
 *
 * @param array  $viewer
 * @param array  $channel
 * @param string $original_name
 * @param string $data
 * @return array ok, error, file_id, name (the name the author gave it)
 */
function ws_store_upload($viewer, $channel, $original_name, $data)
{
    return ws_store_upload_bytes($viewer, $channel, $original_name, ws_upload_decode($data));
}

/**
 * Why the bytes of a file with a picture's name are refused, '' when they are
 * a picture: a phone's HEIC photo named .jpg is told what it is and what to
 * do. HEIC is asked first, as newer PHP versions read its size too.
 *
 * @param string $original_name
 * @param string $binary
 * @return string plain text
 */
function ws_upload_picture_refusal($original_name, $binary)
{
    if (pg_image_bytes_heic(substr((string) $binary, 0, 64))) {
        return pg_image_heic_refusal($original_name);
    }

    return (@getimagesizefromstring((string) $binary) === false) ? lang('This file type is not allowed.') : '';
}

/**
 * What a channel says of a file from its name and its bytes alone, before
 * anything is kept: its name, size and type, and that a picture is a picture
 * and nothing that reads as a page or a program is taken whatever it was
 * called. The bytes are looked at in memory, so a refused file never reaches
 * the disk and the API's dry run meets the same refusals.
 *
 * @param string       $original_name
 * @param string|false $binary false when the bytes could not be decoded
 * @return array ok, error, name (the name cleaned), extension
 */
function ws_upload_inspect($original_name, $binary)
{
    $original_name = trim(preg_replace('/[\x00-\x1F\x7F]/', '', pg_basename(str_replace('\\', '/', (string) $original_name))));
    $extension = strtolower((string) pathinfo($original_name, PATHINFO_EXTENSION));
    $refused = lang('This file type is not allowed.');

    if (($original_name === '') || ws_upload_refused($original_name)) {
        return array('ok' => false, 'error' => ws_upload_refused_message($original_name));
    }

    if (($binary === false) || ((string) $binary === '')) {
        return array('ok' => false, 'error' => lang('The file could not be read.'));
    }

    if (strlen($binary) > ws_upload_max_bytes()) {
        return array('ok' => false, 'error' => lang(array('string' => 'The file is larger than {var:1} MB.', 'vars' => (int) floor(ws_upload_max_bytes() / 1048576))));
    }

    $unread = (ws_file_kind($original_name) === 'image') ? ws_upload_picture_refusal($original_name, $binary) : '';

    if ($unread !== '') {
        return array('ok' => false, 'error' => $unread);
    }

    if (function_exists('finfo_open')) {
        $finfo = @finfo_open(FILEINFO_MIME_TYPE);
        $mime = $finfo ? (string) @finfo_buffer($finfo, $binary) : '';

        if ($finfo) {
            unset($finfo);
        }

        if (preg_match('#^(text/html|application/xhtml|application/x-php|text/x-php|application/x-httpd|application/x-msdownload|application/x-dosexec|application/x-sh|text/x-shellscript|application/x-executable|image/svg|application/javascript|text/javascript)#i', $mime)) {
            return array('ok' => false, 'error' => $refused);
        }
    }

    return array('ok' => true, 'error' => '', 'name' => $original_name, 'extension' => $extension);
}

/**
 * Whether a channel takes this file from this person: the checks of
 * ws_store_upload_bytes(), with nothing kept.
 *
 * @param array        $viewer
 * @param array        $channel
 * @param string       $original_name
 * @param string|false $binary
 * @return array ok, error, name (the name cleaned), extension
 */
function ws_upload_check($viewer, $channel, $original_name, $binary)
{
    if (!ws_can_post_channel($viewer, $channel)) {
        return array('ok' => false, 'error' => lang('You cannot post in that channel.'));
    }

    return ws_upload_inspect($original_name, $binary);
}

/**
 * Stores a file posted into a channel, from its bytes: the panel's base64
 * once decoded, or a file the external API received as a form part.
 *
 * @param array        $viewer
 * @param array        $channel
 * @param string       $original_name
 * @param string|false $binary false when the bytes could not be decoded
 * @return array ok, error, file_id, name (the name the author gave it)
 */
function ws_store_upload_bytes($viewer, $channel, $original_name, $binary)
{
    $checked = ws_upload_check($viewer, $channel, $original_name, $binary);

    if (!$checked['ok']) {
        return array('ok' => false, 'error' => $checked['error']);
    }

    return ws_store_file_bytes($channel, $checked['name'], $checked['extension'], $binary, (int) $viewer['id']);
}

/**
 * Keeps bytes already inspected (ws_upload_inspect()) as a file of a
 * channel: in its folder, made on the first file, under a name a person can
 * read, with a row in the file manager. Shared by an upload and a mail's
 * attachments (mail.php), which have no viewer.
 *
 * @param array  $channel
 * @param string $original_name the name as ws_upload_inspect() cleaned it
 * @param string $extension
 * @param string $binary
 * @param int    $user_id       the owner of the file manager row
 * @return array ok, error, file_id, name (the name the author gave it)
 */
function ws_store_file_bytes($channel, $original_name, $extension, $binary, $user_id)
{
    // A file of a discussion is kept in its channel's folder: the people of
    // a discussion are people who read the channel, and the file stays when
    // the discussion is gone.
    $folder_channel = (function_exists('ws_thread_parent_channel') && ws_thread_parent_channel($channel)) ? ws_thread_parent_channel($channel) : $channel;
    ws_folder_fault('');
    $folder_id = ws_channel_folder_id($folder_channel, (int) $user_id);

    if (($folder_id <= 0) && (ws_folder_fault() !== '')) {
        return array('ok' => false, 'error' => ws_folder_fault());
    }

    return ws_store_file_in($folder_id, (int) $channel['id'], $original_name, $extension, $binary, $user_id);
}

/**
 * Keeps inspected bytes as a new file of one folder, with its row in the
 * file manager. Who may write in the folder is the caller's to ask.
 *
 * @param int    $folder_id     0 for none (the schema not updated yet)
 * @param int    $channel_id    named in the file's name when there is no folder
 * @param string $original_name the name as ws_upload_inspect() cleaned it
 * @param string $extension
 * @param string $binary
 * @param int    $user_id       the owner of the file manager row
 * @return array ok, error, file_id, name (the name the author gave it)
 */
function ws_store_file_in($folder_id, $channel_id, $original_name, $extension, $binary, $user_id)
{
    // In a folder the file keeps a name a person can read; without one (the
    // schema not updated yet) it keeps the old channel-marked name.
    if ($folder_id > 0) {
        $stored_name = function_exists('prepare_file_name') ? prepare_file_name($original_name) : preg_replace('/[^A-Za-z0-9._-]/', '_', $original_name);

        if (function_exists('pg_file_name_free')) {
            $stored_name = pg_file_name_free($stored_name);
        }
    } else {
        $stored_name = 'ws-' . (int) $channel_id . '-' . time() . '-' . bin2hex(random_bytes(6)) . '.' . $extension;
    }

    $stored_path = FILE_DIRECTORY_PATH . '/' . $stored_name;

    if (($stored_name === '') || file_exists($stored_path) || !pg_photo_write_new($stored_path, $binary)) {
        return array('ok' => false, 'error' => lang('The file could not be saved.'));
    }

    // Takes the file back when its record cannot be written.
    $file_id = pg_file_record_new($stored_path, $stored_name, $extension, array(
        'folder'    => (int) $folder_id,
        'size'      => (int) filesize($stored_path),
        'user'      => (int) $user_id,
        'design'    => '0',
        'optimized' => '0',
    ));

    if ($file_id <= 0) {
        return array('ok' => false, 'error' => lang('The file could not be saved.'));
    }

    return array('ok' => true, 'error' => '', 'file_id' => $file_id, 'name' => mb_substr($original_name, 0, 200));
}

/**
 * Takes back a file ws_store_upload_bytes() kept, when the message it was
 * for could not be written after all.
 *
 * @param int $file_id
 */
function ws_upload_discard($file_id)
{
    $stored = (string) db_value("SELECT name FROM files WHERE id = '" . (int) $file_id . "'");

    if ($stored === '') {
        return;
    }

    @unlink(FILE_DIRECTORY_PATH . '/' . basename($stored));
    db("DELETE FROM files WHERE id = '" . (int) $file_id . "'");
}

/**
 * ws_message_send() for a message whose file was just kept: when the write
 * breaks off (a query that fails ends the call by throwing), the file goes
 * with it unless the message was written and carries it.
 *
 * @param array  $viewer
 * @param array  $channel
 * @param string $body
 * @param array  $options ws_message_send()'s, file_id among them
 * @return array ws_message_send()'s answer
 */
function ws_message_send_kept($viewer, $channel, $body, $options)
{
    try {
        return ws_message_send($viewer, $channel, $body, $options);
    } catch (Throwable $thrown) {
        $carried = db_q("SELECT id FROM ws_messages WHERE file_id = ? LIMIT 1", array((int) $options['file_id']));

        if ($carried && (mysqli_num_rows($carried) === 0)) {
            ws_upload_discard($options['file_id']);
        }

        throw $thrown;
    }
}

/**
 * Posts a file into a channel as a message carrying it, base64 as the panel
 * sends it. The file and the message are checked before anything is kept,
 * as the external API's files endpoint does: a message that would be refused
 * (too long, too many too fast) leaves no file on the disk, no row in the
 * file manager and no folder for the channel.
 *
 * @param array  $viewer
 * @param array  $channel
 * @param string $body          the words beside the file, may be empty
 * @param string $original_name
 * @param string $data          base64
 * @param array  $options       as for ws_message_send(), file_id and file_name aside
 * @return array ok, error, message_id
 */
function ws_message_send_file($viewer, $channel, $body, $original_name, $data, $options = array())
{
    return ws_message_send_file_bytes($viewer, $channel, $body, $original_name, ws_upload_decode($data), $options);
}

/**
 * Posts a file into a channel as a message carrying it, from its bytes: the
 * panel's base64 once decoded, or a copy of a file in the file manager
 * (includes/workspace/library.php). Checked the way ws_message_send_file()
 * says.
 *
 * @param array        $viewer
 * @param array        $channel
 * @param string       $body          the words beside the file, may be empty
 * @param string       $original_name
 * @param string|false $binary        false when the bytes could not be decoded
 * @param array        $options       as for ws_message_send(), file_id and file_name aside;
 *                                    voice: duration_ms and peaks a recorder measured;
 *                                    file_group: the message whose group the file joins
 *                                    (ws_file_group_head()), posted alone when it may not
 * @return array ok, error, message_id, file_group (the head joined, 0 alone)
 */
function ws_message_send_file_bytes($viewer, $channel, $body, $original_name, $binary, $options = array())
{
    $checked = ws_upload_check($viewer, $channel, $original_name, $binary);

    if (!$checked['ok']) {
        return array('ok' => false, 'error' => $checked['error'], 'message_id' => 0);
    }

    // The file it is about to carry stands in for its id: words are optional
    // beside a file.
    $message = ws_message_send_check($viewer, $channel, $body, array_merge($options, array('file_id' => PHP_INT_MAX)));

    if (!$message['ok']) {
        return array('ok' => false, 'error' => $message['error'], 'message_id' => 0);
    }

    $stored = ws_store_upload_bytes($viewer, $channel, $original_name, $binary);

    if (!$stored['ok']) {
        return array('ok' => false, 'error' => $stored['error'], 'message_id' => 0);
    }

    // The group it joins is read before the message is written, so the
    // count of the group's files leaves the new one out.
    $app_id = (int) ($options['app_id'] ?? 0);
    $group_head = ((int) ($options['file_group'] ?? 0) > 0) ? ws_file_group_head(array(
        'channel_id'  => (int) $channel['id'],
        'sender_kind' => ($app_id > 0) ? 'app' : 'user',
        'sender_id'   => ($app_id > 0) ? $app_id : (int) $viewer['id'],
        'parent_id'   => (int) ($options['parent_id'] ?? 0),
    ), (int) $options['file_group'], $stored['name']) : 0;

    // Written into its group, so it announces nothing of its own.
    $result = ws_message_send_kept($viewer, $channel, $body, array_merge($options, array(
        'file_id'    => $stored['file_id'],
        'file_name'  => $stored['name'],
        'file_group' => $group_head,
    )));
    $result['file_group'] = 0;
    // The file kept, for a caller that tags it elsewhere (a task's "Files").
    $result['file_id'] = $result['ok'] ? (int) $stored['file_id'] : 0;

    if ($result['ok'] && ($group_head > 0) && ws_file_group_mark($result['message_id'], $group_head)) {
        $result['file_group'] = $group_head;
    }

    // Refused after all (the limit reached in between, the row not written):
    // no message, no file.
    if (!$result['ok']) {
        ws_upload_discard($stored['file_id']);
    } elseif (function_exists('ws_voice_queue')) {
        // A voice message waits to be written out (voice.php), with the
        // length and waveform its recorder measured; the assistants its
        // words ask are asked once it is, or now when it will not be. Any
        // other file's words ask now. An application's or an OAuth
        // connection's words are asked by its own route (files.create,
        // canvases, library-files), Pinegrap AI's by nobody.
        $queued = ws_voice_queue($channel, $result['message_id'], $stored['file_id'], $stored['name'], (array) ($options['voice'] ?? array()));
        // A file joining a group without words of its own asks nobody: the
        // head's request reads every file (ws_file_groups.php), and a
        // discussion's followed agent would drop it for this one.
        // One posted by no hand (unattended) asks nobody either.
        $result['asked'] = (empty($options['app_id']) && empty($options['unattended']) && empty($options['via_client_id']) && (($result['file_group'] === 0) || (trim((string) $body) !== ''))) ? ws_voice_posted($viewer, $channel, $result['message_id'], $body, $stored['name'], $queued) : array();
    }

    return $result;
}

/**
 * How a channel's file is handed out: pictures, sound, video and PDF with
 * their own type, to be shown where they are opened; anything else, and
 * anything a browser could run (HTML, SVG), as plain bytes to be saved.
 *
 * @param string $name the name the author gave it
 * @return array mime, inline (bool)
 */
function ws_file_type($name)
{
    $types = array(
        'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'gif' => 'image/gif', 'webp' => 'image/webp',
        'avif' => 'image/avif', 'bmp' => 'image/bmp', 'pdf' => 'application/pdf',
        'mp4' => 'video/mp4', 'webm' => 'video/webm', 'mov' => 'video/quicktime', 'm4v' => 'video/mp4', 'ogv' => 'video/ogg',
        'mp3' => 'audio/mpeg', 'm4a' => 'audio/mp4', 'wav' => 'audio/wav', 'ogg' => 'audio/ogg', 'oga' => 'audio/ogg',
        'opus' => 'audio/ogg', 'aac' => 'audio/aac', 'weba' => 'audio/webm',
    );

    $extension = strtolower((string) pathinfo((string) $name, PATHINFO_EXTENSION));

    return isset($types[$extension])
        ? array('mime' => $types[$extension], 'inline' => true)
        : array('mime' => 'application/octet-stream', 'inline' => false);
}

/**
 * The longest edge a smaller copy of a channel's picture is made at: the
 * first of a few fixed sizes that is at least the one asked for, the largest
 * of them at most. Fixed sizes keep one copy per picture and size on disk
 * however many screen widths ask, and keep a caller from having a picture
 * redrawn at every size from one to four thousand.
 *
 * @param int $wanted the longest edge the caller would like, in pixels
 * @return int
 */
function ws_file_preview_edge($wanted)
{
    $edges = array(160, 320, 640, 1280, 1920);

    foreach ($edges as $edge) {
        if ((int) $wanted <= $edge) {
            return $edge;
        }
    }

    return end($edges);
}

/**
 * The derivative width a preview edge is answered with: the image
 * derivatives' fixed widths (pg_image_derivative_widths()), so a Workspace
 * preview and a panel list share one copy. 160 and 320 take the 320 rung,
 * 640 takes 960, 1280 takes 1440, 1920 stays.
 *
 * @param int $wanted the longest edge asked for
 * @return int
 */
function ws_file_preview_width($wanted)
{
    $map = array(160 => 320, 320 => 320, 640 => 960, 1280 => 1440, 1920 => 1920);

    return $map[ws_file_preview_edge($wanted)];
}

/**
 * The address a tile draws a channel's picture from: its 320 px copy, which
 * get_file.php makes after its Workspace access checks, in the picture's own
 * format (the copy ws_file_preview() makes for the API at that size), instead
 * of the original. A GIF (it may move), a vector or an address that already
 * asks for a width stays as it is, and so does a picture on another site,
 * which makes no copies.
 *
 * @param string $url the picture's address, with or without a query
 * @return string
 */
function ws_file_thumb_url($url)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/asset_version.php');

    $url = (string) $url;

    if (pg_address_is_outside($url)) {
        return $url;
    }

    $question = strpos($url, '?');
    $path = ($question === false) ? $url : substr($url, 0, $question);
    $query = ($question === false) ? '' : substr($url, $question + 1);

    if (preg_match('/(^|&)(w|f)=/i', $query)) {
        return $url;
    }

    $dot = strrpos($path, '.');
    $extension = ($dot === false) ? '' : strtolower(substr($path, $dot + 1));

    if (!in_array($extension, array('jpg', 'jpeg', 'jpe', 'png', 'webp'), true)) {
        return $url;
    }

    return $url . (($question === false) ? '?' : '&') . 'w=' . ws_file_thumb_width();
}

/**
 * The width of a channel picture's tile copy, in pixels. Pure.
 *
 * @return int
 */
function ws_file_thumb_width()
{
    return 320;
}

/**
 * The address a message's card, a group's tile and the Files tab draw a
 * channel video's frame from: the video's own address with
 * ?w=320&f=webp, which get_file.php answers after the channel file's gate
 * (includes/fn/video_frame.php). '' for a file that gets no frame (only an
 * MP4 or a WebM), an address that already asks for a width or a format, or
 * when this server reads no frames. Pure.
 *
 * @param string $url       the video's address, with or without a query
 * @param bool   $frames    whether this server reads frames (ws_file_frames_read())
 * @return string
 */
function ws_file_frame_url($url, $frames)
{
    $url = (string) $url;
    $question = strpos($url, '?');
    $path = ($question === false) ? $url : substr($url, 0, $question);
    $query = ($question === false) ? '' : substr($url, $question + 1);
    $dot = strrpos($path, '.');
    $extension = ($dot === false) ? '' : strtolower(substr($path, $dot + 1));

    if (!$frames || !in_array($extension, array('mp4', 'm4v', 'webm'), true) || preg_match('/(^|&)(w|f)=/i', $query)) {
        return '';
    }

    return $url . (($question === false) ? '?' : '&') . 'w=' . ws_file_thumb_width() . '&f=webp';
}

/**
 * Whether this server reads a video's frame: the host's ffmpeg read a clip
 * back in its probe (pg_ffmpeg_can(), kept in data/temp/ffmpeg.json). Asked
 * once a request; a list asks for no frame without it, so it draws the
 * video as before.
 *
 * @return bool
 */
function ws_file_frames_read()
{
    static $read = null;

    if ($read === null) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/ffmpeg.php');

        $can = pg_ffmpeg_can();
        $read = !empty($can['clips']);
    }

    return $read;
}

/**
 * A channel video's length in milliseconds, from the facts its frame left
 * in the derivative cache (pg_video_facts_kept()); 0 before the first frame
 * was made, for a file not on this disk (the object store), or one that
 * names no length.
 * Never starts ffmpeg: a list draws the length it has.
 *
 * @param string $stored  the file's name in the files folder
 * @param int    $file_id files.id, the cache folder's name
 * @return int
 */
function ws_file_video_length($stored, $file_id)
{
    if (((int) $file_id < 1) || !function_exists('pg_image_derivative_directory')) {
        return 0;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/video_frame.php');

    // The local file only: a list never fetches a stored file's copy, so a
    // video in the object store shows no length here.
    $path = FILE_DIRECTORY_PATH . '/' . basename((string) $stored);
    $facts = pg_video_facts_kept($path, (int) $file_id);

    return $facts ? max(0, (int) $facts['ms']) : 0;
}

/**
 * A smaller copy of a channel's picture, for a phone that shows a channel's
 * pictures in a list before anyone opens one.
 *
 * The image derivative of the stored file (pg_image_derivative(), keyed by
 * its files id), in the picture's own format, upright and without its
 * metadata: the same cache, signature, encode slots and daily sweep as the
 * pictures get_file.php sends, so a file replaced under the same name gets a
 * new copy and a deleted file's copies go with the sweep. The caller has made
 * the Workspace access checks.
 *
 * Null - send the picture as it is - when it is no wider than the copy would
 * be, when it cannot be drawn smaller here (an animated picture, a format the
 * image library does not read, no image library, not enough memory), when
 * every encode slot is taken or when the copy cannot be kept.
 *
 * @param string $path    the stored file
 * @param int    $wanted  the longest edge asked for
 * @param int    $file_id the stored file's files id
 * @return array|null path, mime
 */
function ws_file_preview($path, $wanted, $file_id)
{
    if (((int) $file_id < 1) || !function_exists('pg_image_derivative')) {
        return null;
    }

    $preview = pg_image_derivative((int) $file_id, $path, array('width' => ws_file_preview_width($wanted), 'format' => ''), pg_image_derivative_directory(), pg_image_delivery());

    if (($preview['status'] !== 'derivative') || !is_file($preview['path'])) {
        return null;
    }

    // The copy's bytes, not its name, say what it is.
    $size = @getimagesize($preview['path']);
    $mime = $size ? image_type_to_mime_type((int) $size[2]) : '';

    if (strpos($mime, 'image/') !== 0) {
        return null;
    }

    return array('path' => $preview['path'], 'mime' => $mime);
}

/**
 * The Workspace messages and tasks a file is part of, for the file manager's
 * "Where used" (explorer_file_usage in view_folder_and_files_f.php): the
 * messages that carry it (ws_messages.file_id, read through idx_file; a
 * discussion's decision, note or task copied into its channel carries the
 * same file) and the messages and tasks that tag it (<#file:ID>, read from
 * ws_refs by ws_record_refs()), newest message first.
 *
 * Only what the reader may see is listed or counted: a message in a channel
 * or a discussion they cannot read (ws_can_read_channel()) and a task they
 * cannot see (ws_can_see_task()) are not admitted to exist; seeing a
 * channel's folder in the file manager opens nothing here. Not counted
 * either: notes, which are their owners' own and point at their files only
 * by the address written in the text; an address or a name pasted into a
 * message as plain text, which only a scan of every body would find; the
 * earlier versions of an edited file, which only ws_file_edits remembers;
 * forwards, which carry the name alone; deleted messages.
 *
 * @param array $viewer  ws_viewer()
 * @param int   $file_id
 * @param int   $limit   the most messages, and the most tasks, listed
 * @return array messages (id, channel_id, channel, sender, kind, excerpt,
 *               file_name, url), tasks (ws_task_brief()), truncated
 */
function ws_file_usage($viewer, $file_id, $limit = 40)
{
    $file_id = (int) $file_id;
    $limit = max(1, (int) $limit);
    $out = array('messages' => array(), 'tasks' => array(), 'truncated' => false);

    if (empty($viewer['member']) || ($file_id <= 0)) {
        return $out;
    }

    $messages = array();
    $channels = array();
    $wheres = array();

    $rows = (array) db_items("SELECT id, channel_id, sender_kind, sender_id, body, kind, file_name, created_at
        FROM ws_messages
        WHERE file_id = '" . $file_id . "' AND deleted_at = 0
        ORDER BY id DESC
        LIMIT 200");
    $rows = ws_rows_as_read($viewer, $rows);

    $senders = ws_record_ref_senders($rows);

    foreach ($rows as $row) {
        $channel_id = (int) $row['channel_id'];

        if (!array_key_exists($channel_id, $channels)) {
            $channels[$channel_id] = ws_channel($channel_id);
        }

        if (!ws_can_read_channel($viewer, $channels[$channel_id])) {
            continue;
        }

        // A direct message's row has no name: it reads as the other person,
        // as the record's Workspace drawer names it; read once per channel.
        if (!array_key_exists($channel_id, $wheres)) {
            $direct = ((string) ($channels[$channel_id]['kind'] ?? '') === 'direct') ? ws_direct_other_id($channels[$channel_id], (int) $viewer['id']) : 0;
            $wheres[$channel_id] = ws_record_ref_where($channels[$channel_id], ($direct > 0) ? ws_person_name($direct) : '');
        }

        $messages[(int) $row['id']] = array(
            'id'         => (int) $row['id'],
            'channel_id' => $channel_id,
            'channel'    => $wheres[$channel_id]['name'],
            'sender'     => ws_record_ref_sender($row, $senders),
            'kind'       => (string) $row['kind'],
            'excerpt'    => ws_plain_excerpt($viewer, $row['body'], 140),
            'file_name'  => (string) $row['file_name'],
            'url'        => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/workspace.php?channel=' . $channel_id . '&message=' . (int) $row['id'],
        );
    }

    // The list keeps the newest messages of both kinds together, so the
    // newest $limit + 1 tagging ones are all it can need; the one more tells
    // that there are more than it shows.
    $tagged = ws_record_refs($viewer, 'file', $file_id, $limit + 1);

    // A message that carries the file and tags it too is listed once, as
    // the one that carries it.
    foreach ($tagged['messages'] as $message) {
        if (!isset($messages[(int) $message['id']])) {
            $messages[(int) $message['id']] = array(
                'id'         => (int) $message['id'],
                'channel_id' => (int) $message['channel_id'],
                'channel'    => (string) $message['channel'],
                'sender'     => (string) $message['sender'],
                'kind'       => (string) $message['kind'],
                'excerpt'    => (string) $message['excerpt'],
                'file_name'  => '',
                'url'        => (string) $message['url'],
            );
        }
    }

    krsort($messages);

    $tasks = array_values($tagged['tasks']);

    $out['truncated'] = (count($messages) > $limit) || (count($tasks) > $limit);
    $out['messages'] = array_slice(array_values($messages), 0, $limit);
    $out['tasks'] = array_slice($tasks, 0, $limit);

    return $out;
}

/**
 * ws_file_usage()'s answer as the groups "Where used" draws: the messages
 * by their channel, with their words or else the name of the file they
 * carry, and the tasks by their title and status; a group with nothing in
 * it is left out. Plain text: the file manager escapes what it draws.
 *
 * @param array $usage messages, tasks
 * @return array[] label, items (name, note, url)
 */
function ws_file_usage_groups($usage)
{
    $groups = array();
    $messages = array();
    $tasks = array();

    foreach ((array) ($usage['messages'] ?? array()) as $message) {
        $note = (string) ($message['excerpt'] ?? '');

        if ($note === '') {
            $note = (string) ($message['file_name'] ?? '');
        }

        $messages[] = array('name' => (string) ($message['channel'] ?? ''), 'note' => $note, 'url' => (string) ($message['url'] ?? ''));
    }

    foreach ((array) ($usage['tasks'] ?? array()) as $task) {
        $tasks[] = array('name' => (string) ($task['title'] ?? ''), 'note' => (string) ($task['status_label'] ?? ''), 'url' => (string) ($task['url'] ?? ''));
    }

    if (!empty($messages)) {
        $groups[] = array('label' => lang('Workspace messages'), 'items' => $messages);
    }

    if (!empty($tasks)) {
        $groups[] = array('label' => lang('Workspace tasks'), 'items' => $tasks);
    }

    return $groups;
}
