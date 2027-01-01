<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The file manager's tree sidebar, new folder, new file, the New menu's name
 * window, new spreadsheet or document, rename and move sub-actions. Each handler answers through
 * respond(), which ends the request.
 * Called by pg_explorer_handle() and loaded by view_folder_and_files_f.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The extension a kind of the New menu's name window makes: a presentation
// is saved as a .pptx, a slide per scene, a text file ("New File") as .txt
// unless an ending is typed; '' for a kind not made there.
function pg_explorer_new_kind_extension($kind)
{
    if ($kind === 'presentation') {
        return 'pptx';
    }

    return in_array($kind, array('txt', 'docx', 'xlsx', 'png'), true) ? $kind : '';
}

// The ending typed at the end of a "New File" name ("md" of "notes.md"),
// '' when none: letters and digits after the last dot, starting with a
// letter, so "Plan v1.2" has none and becomes "Plan v1.2.txt". Whether the
// ending may be made is the upload rule's to say (pg_upload_name_blocked()).
function pg_explorer_new_typed_ending($typed)
{
    if (!is_string($typed) || !preg_match('/[^.\s]\.([A-Za-z][A-Za-z0-9]{0,9})$/', trim($typed), $match)) {
        return '';
    }

    return $match[1];
}

// The file name a name typed in the New menu's name window gives: the
// kind's extension added (the person does not type it), a copy of it typed
// at the end not doubled; '' for a blank name or a kind not made there.
function pg_explorer_new_kind_file_name($kind, $typed)
{
    $extension = pg_explorer_new_kind_extension($kind);

    if (($extension === '') || !is_string($typed)) {
        return '';
    }

    $base = trim($typed);

    // A text file keeps an ending typed for it: "notes.md" is made as is.
    if (($kind === 'txt') && (pg_explorer_new_typed_ending($base) !== '')) {
        return $base;
    }

    $extension = '.' . $extension;
    $length = mb_strlen($extension);

    if ((mb_strlen($base) >= $length) && (mb_strtolower(mb_substr($base, -$length)) === $extension)) {
        $base = trim(mb_substr($base, 0, -$length));
    }

    return ($base === '') ? '' : $base . $extension;
}

// The name the New menu's name window opens with: the one each entry made
// at once before it asked. '' for a kind not made there.
function pg_explorer_new_kind_default($kind)
{
    if ($kind === 'png') {
        return lang('New image') . '.png';
    }

    if ($kind === 'presentation') {
        return lang('Untitled presentation') . '.pptx';
    }

    if ($kind === 'txt') {
        return lang('New file') . '.txt';
    }

    pg_office_load();

    return pg_office_new_name($kind);
}

// A presentation's title from the name typed in the window: the name
// without a typed ".png", "Untitled presentation" when it is blank. The
// file name is derived from the title by the canvas save, which numbers a
// taken one, so a title is never refused for being taken.
function pg_explorer_new_presentation_title($typed)
{
    // A typed ".png" (the ending the window showed before) is dropped too.
    $typed = is_string($typed) ? preg_replace('/\.png$/i', '', trim($typed)) : '';
    $name = pg_explorer_new_kind_file_name('presentation', $typed);

    return ($name === '') ? lang('Untitled presentation') : mb_substr($name, 0, -5);
}

// Why "New File" does not make a file under this name, '' when it may: it
// writes an empty text file, so only an ending the file window edits as
// text (pg_explorer_editable_formats()) is made. Any other is refused with
// the New menu row that makes that kind, or, without one, sent to upload.
function pg_explorer_new_text_ending_refusal($name)
{
    $ending = mb_strtolower((string) pathinfo((string) $name, PATHINFO_EXTENSION));

    if (in_array($ending, pg_explorer_editable_formats(), true)) {
        return '';
    }

    $rows = array(
        'docx' => lang('New Document'),
        'xlsx' => lang('New Spreadsheet'),
        'png' => lang('New Image'),
        'pptx' => lang('New Presentation'));

    if (isset($rows[$ending])) {
        return lang(array('string' => 'Use {var:1} for a .{var:2} file.', 'vars' => array($rows[$ending], $ending)));
    }

    return lang(array('string' => 'New File makes a text file; upload the .{var:1} file instead.', 'vars' => array($ending)));
}

// A typed name as it will be stored, or the sentence that refuses it. File
// names are addresses, so a name is taken when any file or page has it.
//
// @return array('name' => the stored file name, 'message' => '' or the refusal)
function pg_explorer_new_name_check($kind, $typed)
{
    $name = pg_explorer_new_kind_file_name($kind, $typed);

    if ($name === '') {
        return array('name' => '', 'message' => lang('Please enter a name.'));
    }

    $name = prepare_file_name($name);

    if (pg_upload_name_blocked($name)) {
        return array('name' => '', 'message' => pg_upload_blocked_message($name));
    }

    if ($kind === 'txt') {
        $refusal = pg_explorer_new_text_ending_refusal($name);

        if ($refusal !== '') {
            return array('name' => '', 'message' => $refusal);
        }
    }

    if (pg_file_name_available($name) == false) {
        return array('name' => '', 'message' => lang('That name is already in use. Please choose a different name.'));
    }

    return array('name' => $name, 'message' => '');
}

// What the person is told when the name a file is stored under is not the
// one typed: a file name is its address, so prepare_file_name() turns
// "Toplantı notları.txt" into "Toplanti_notlari.txt". '' when they are
// the same; $typed is the typed name with its ending
// (pg_explorer_new_kind_file_name()).
function pg_explorer_new_created_notice($typed, $stored)
{
    if (!is_string($typed) || !is_string($stored) || ($stored === '') || (trim($typed) === $stored)) {
        return '';
    }

    return lang(array('string' => 'Created as {var:1}.', 'vars' => array($stored)));
}

// The New menu's name window: without a name, the default it opens with,
// made unique as the create made it; with one, the check of that name.
// Either way the folder's name for the window's line. A presentation answers
// its title (pg_explorer_new_presentation_title()). Writes nothing.
function pg_explorer_handle_new_name($type, $request, $user)
{
    pg_explorer_release_session();

    $parent_id = (int) (isset($request['folder_id']) ? $request['folder_id'] : 0);
    $kind = (string) (isset($request['kind']) ? $request['kind'] : '');

    if (($parent_id <= 0) || (check_edit_access($parent_id) == false) || pg_recycle_is_inside($parent_id)) {
        respond(array('status' => 'error', 'message' => lang('Access denied')));
    }

    if (pg_explorer_new_kind_default($kind) === '') {
        respond(array('status' => 'error', 'message' => lang('Invalid request.')));
    }

    $folder = (string) db_value("SELECT folder_name FROM folder WHERE folder_id = '" . e($parent_id) . "'");

    if ($kind === 'presentation') {
        $title = pg_explorer_new_presentation_title(isset($request['name']) ? $request['name'] : '');
        $file_name = prepare_file_name($title . '.png');

        if (pg_upload_name_blocked($file_name)) {
            respond(array('status' => 'error', 'request' => $type, 'message' => pg_upload_blocked_message($file_name), 'folder' => $folder));
        }

        respond(array('status' => 'success', 'request' => $type, 'name' => $title, 'file_name' => $file_name, 'folder' => $folder));
    }

    if (!isset($request['name'])) {
        $name = get_unique_name(array('name' => prepare_file_name(pg_explorer_new_kind_default($kind)), 'type' => 'file'));
    } else {
        $check = pg_explorer_new_name_check($kind, $request['name']);

        if ($check['message'] !== '') {
            respond(array('status' => 'error', 'request' => $type, 'message' => $check['message'], 'folder' => $folder));
        }

        $name = $check['name'];
    }

    // The field opens on the name without the ending shown beside it; a
    // text file typed with its own ending ("notes.md") answers it whole.
    $ending = '.' . $kind;
    $shown = (mb_strtolower(mb_substr($name, -mb_strlen($ending))) === $ending) ? mb_substr($name, 0, -mb_strlen($ending)) : $name;

    respond(array(
        'status' => 'success',
        'request' => $type,
        'name' => $shown,
        'file_name' => $name,
        'notice' => isset($request['name']) ? pg_explorer_new_created_notice(pg_explorer_new_kind_file_name($kind, $request['name']), $name) : '',
        'folder' => $folder));
}

// A move's answer: success when nothing failed, partial when some items
// moved and some did not, error when none moved and something failed.
function pg_explorer_move_status($moved, $errors)
{
    if (count($errors) == 0) {
        return 'success';
    }

    return ($moved > 0) ? 'partial' : 'error';
}

// A move's items as the screen names them, from the handler's rows of kind,
// id and whether it came out of the bin.
function pg_explorer_moved_items_answer($moved_items)
{
    $items = array();

    foreach ($moved_items as $moved_item) {
        $items[] = array('kind' => (string) $moved_item[0], 'id' => (int) $moved_item[1]);
    }

    return $items;
}

// The tree sidebar's children of one folder, loaded lazily as a branch
// opens: the folders the person may see, with what the tree draws for each.
function pg_explorer_handle_tree($type, $request, $user, $folders_that_user_has_access_to)
{
    // Read-only: nothing below writes to the session.
    pg_explorer_release_session();

    $node_id = (int) (isset($request['node_id']) ? $request['node_id'] : 0);
    $counts = pg_explorer_folder_counts();
    $children = array();

    foreach (pg_explorer_child_folders($node_id, $user, $folders_that_user_has_access_to) as $row) {
        $id = (int) $row['folder_id'];
        $count = isset($counts[$id]) ? $counts[$id] : array('folders' => 0, 'pages' => 0, 'files' => 0);

        $children[] = array(
            'id' => $id,
            'parent_id' => (int) $row['folder_parent'],
            'name' => $row['folder_name'],
            'access_control_type' => get_access_control_type($id),
            'archived' => ($row['folder_archived'] == '1'),
            'has_children' => ($count['folders'] > 0),
            'is_root' => ((int) $row['folder_parent'] == 0),
            'empty' => (($count['folders'] + ($count['pages'] ?? 0) + ($count['files'] ?? 0)) == 0),
            'can_edit' => check_edit_access($id));
    }

    respond(array(
        'status' => 'success',
        'request' => $type,
        'node_id' => $node_id,
        'children' => $children));
}

// A new folder inside a folder the person may edit; a name already taken
// gets a unique one.
function pg_explorer_handle_create_folder($type, $request, $user)
{
    $parent_id = (int) (isset($request['folder_id']) ? $request['folder_id'] : 0);

    if (($parent_id <= 0) || (check_edit_access($parent_id) == false) || pg_recycle_is_inside($parent_id)) {
        log_activity(lang('access denied because user does not have access to create folder in parent folder'), $_SESSION['sessionusername']);
        respond(array('status' => 'error', 'message' => lang('Access denied')));
    }

    $name = trim(isset($request['name']) ? $request['name'] : '');

    if ($name == '') {
        respond(array('status' => 'error', 'message' => lang('The folder must have a name. Please type in a name for the folder.')));
    }

    // Checked before get_unique_name(), so the '[1]' it may add is not cut
    // off a name already at the column's width.
    if (pg_name_too_long($name)) {
        respond(array('status' => 'error', 'message' => lang(array('string' => 'The name can be at most {var:1} characters long.', 'vars' => array(pg_name_max_length())))));
    }

    $name = get_unique_name(array('name' => $name, 'type' => 'folder'));

    $parent_level = (int) db_value("SELECT folder_level FROM folder WHERE folder_id = '" . e($parent_id) . "'");

    db(
        "INSERT INTO folder (
            folder_name,
            folder_parent,
            folder_level,
            folder_order,
            folder_access_control_type,
            folder_archived,
            folder_style,
            mobile_style_id,
            folder_timestamp,
            folder_user)
        VALUES (
            '" . e($name) . "',
            '" . e($parent_id) . "',
            '" . e($parent_level + 1) . "',
            '0',
            NULL,
            '0',
            '0',
            '0',
            UNIX_TIMESTAMP(),
            '" . e($user['id']) . "')");

    $new_folder_id = mysqli_insert_id(db::$con);
    pg_audit_record('create', 'folder', (int) $new_folder_id);

    log_activity(lang(array('string' => 'folder ({var:1}) was created', 'vars' => array($name))), $_SESSION['sessionusername']);

    pg_tr_owner_auto_saved('gallery_album', $new_folder_id, $user['id']);

    respond(array(
        'status' => 'success',
        'request' => $type,
        'folder' => array('id' => (int) $new_folder_id, 'name' => $name),
        'message' => lang('The folder was created successfully.')));
}

// "New File": an empty text file under the name the New menu's name window
// asked for (pg_explorer_handle_new_name()), ".txt" unless another text
// ending was typed; a taken name is refused, not numbered. The screen opens it in
// the file window.
function pg_explorer_handle_create_file($type, $request, $user)
{
    $parent_id = (int) (isset($request['folder_id']) ? $request['folder_id'] : 0);

    if (($parent_id <= 0) || (check_edit_access($parent_id) == false) || pg_recycle_is_inside($parent_id)) {
        respond(array('status' => 'error', 'message' => lang('Access denied')));
    }

    // Creating "shell.php" is uploading it with an extra step: the check
    // asks the upload rule as well as whether the name is free.
    $check = pg_explorer_new_name_check('txt', isset($request['name']) ? $request['name'] : '');

    if ($check['message'] !== '') {
        respond(array('status' => 'error', 'message' => $check['message']));
    }

    $name = $check['name'];

    $file_path = FILE_DIRECTORY_PATH . '/' . $name;

    if (@file_put_contents($file_path, '') === false) {
        respond(array('status' => 'error', 'message' => lang('The file could not be saved. Check write permission for the file directory.')));
    }

    $file_extension = mb_strtolower(pathinfo($name, PATHINFO_EXTENSION));

    $file_id = pg_file_record_new($file_path, $name, $file_extension, array(
        'folder'    => $parent_id,
        'size'      => 0,
        'design'    => '0',
        'optimized' => '0',
        'user'      => (int) $user['id']));

    if (!$file_id) {
        respond(array('status' => 'error', 'message' => pg_file_not_recorded_message($name)));
    }

    pg_audit_record('create', 'files', $file_id);

    log_activity(lang(array('string' => 'file ({var:1}) was created', 'vars' => $name)), $_SESSION['sessionusername']);

    respond(array(
        'status' => 'success',
        'request' => $type,
        'file' => array('id' => $file_id, 'name' => $name),
        'message' => lang('The file was created successfully.')));
}

// "New spreadsheet" or "New document": an empty workbook or document
// written by the product's own writer (pg_office_new_write()) into a folder
// the person may add a file to, which the screen then opens for editing.
function pg_explorer_handle_create_office($type, $request, $user)
{
    pg_office_load();

    $parent_id = (int) (isset($request['folder_id']) ? $request['folder_id'] : 0);
    $kind = (string) (isset($request['kind']) ? $request['kind'] : '');

    if (($parent_id <= 0) || (check_edit_access($parent_id) == false) || pg_recycle_is_inside($parent_id)) {
        respond(array('status' => 'error', 'message' => lang('Access denied')));
    }

    if (pg_office_new_name($kind) === '') {
        respond(array('status' => 'error', 'message' => lang('Only a spreadsheet or a document is made here.')));
    }

    // The name the window asked for (pg_explorer_handle_new_name()) is made
    // as typed or refused when taken; without one the default is numbered.
    if (isset($request['name'])) {
        $check = pg_explorer_new_name_check($kind, $request['name']);

        if ($check['message'] !== '') {
            respond(array('status' => 'error', 'message' => $check['message']));
        }

        $name = $check['name'];
    } else {
        $name = get_unique_name(array('name' => prepare_file_name(pg_office_new_name($kind)), 'type' => 'file'));
    }

    $file_path = FILE_DIRECTORY_PATH . '/' . $name;

    if (!pg_office_new_write($kind, $file_path)) {
        @unlink($file_path);
        respond(array('status' => 'error', 'message' => lang('The file could not be saved. Check write permission for the file directory.')));
    }

    $file_id = pg_file_record_new($file_path, $name, $kind, array(
        'folder'    => $parent_id,
        'size'      => (int) filesize($file_path),
        'design'    => '0',
        'optimized' => '0',
        'user'      => (int) $user['id']));

    if (!$file_id) {
        respond(array('status' => 'error', 'message' => pg_file_not_recorded_message($name)));
    }

    pg_audit_record('create', 'files', $file_id);

    log_activity(lang(array('string' => 'file ({var:1}) was created', 'vars' => $name)), $_SESSION['sessionusername']);

    respond(array(
        'status' => 'success',
        'request' => $type,
        'file' => array('id' => $file_id, 'name' => $name),
        'message' => lang('The file was created successfully.')));
}

// Each typed name as a rename stores it, in the order sent, for the Bulk
// Rename preview: a page's as pg_explorer_rename_page_name() cleans it, a
// file's as prepare_file_name() makes it. A blank or a value that is not
// text stays blank. At most 500 names, the most a preview asks for at once.
function pg_explorer_rename_preview_names($names, $item_kind = 'file')
{
    $prepared = array();

    if (!is_array($names)) {
        return $prepared;
    }

    foreach (array_slice(array_values($names), 0, 500) as $name) {
        $name = is_string($name) ? trim($name) : '';

        if ($name === '') {
            $prepared[] = '';
        } elseif ($item_kind === 'page') {
            // The page type decides only whether a slash is refused.
            $prepared[] = pg_explorer_rename_page_name($name, '')['name'];
        } else {
            $prepared[] = prepare_file_name($name);
        }
    }

    return $prepared;
}

// A page name typed in the File Manager as the page screens store it
// (pg_page_form_clean_name()): the name is the page's address, so spaces and
// the characters an address cannot carry become underscores, leading slashes
// go and a "." or ".." part is defused. Pure.
//
// @return array('name' => the cleaned name, 'error' => '' or the refusal)
function pg_explorer_rename_page_name($name, $page_type)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/forms/page_form.php');

    $clean = pg_page_form_clean_name(trim((string) $name), (string) $page_type);

    return array('name' => $clean['name'], 'error' => $clean['error']);
}

/**
 * What a file's new name does to its short links: the old address is kept when
 * the rename asked for it ('name_redirect') and the person may make short links
 * (a manager area), and a link that held the new name goes.
 *
 * @param array  $request
 * @param array  $user
 * @param int    $file_id
 * @param string $old_name
 * @param string $new_name
 * @param int    $folder_id The folder the file is in now
 * @return array array('notes' => string[], 'warnings' => string[])
 */
function pg_explorer_file_renamed_links($request, $user, $file_id, $old_name, $new_name, $folder_id)
{
    $redirect = pg_explorer_file_redirect_asked($request, $user['role']);
    $public = ((int) $folder_id > 0)
        && (get_access_control_type($folder_id) === 'public')
        && !pg_files_include_erp_document(array((int) $file_id));

    return pg_short_link_file_renamed_messages(
        pg_short_link_file_renamed($file_id, $old_name, $new_name, $redirect, (int) $user['id'], $public),
        PATH);
}

// Whether a rename asks for the old address and the person may have it: short
// links are a manager area, as on Edit Page. Pure.
function pg_explorer_file_redirect_asked($request, $role)
{
    return ((int) $role < 3) && isset($request['name_redirect']) && is_scalar($request['name_redirect']) && ((string) $request['name_redirect'] === '1');
}

// A new name for one folder, page or file.
function pg_explorer_handle_rename($type, $request, $user)
{
    // A preview writes nothing: it answers the names as a rename of that kind
    // would store them, so Bulk Rename shows and compares those before applying.
    if (!empty($request['preview'])) {
        respond(array(
            'status' => 'success',
            'request' => $type,
            'names' => pg_explorer_rename_preview_names(
                isset($request['names']) ? $request['names'] : array(),
                isset($request['item_kind']) ? $request['item_kind'] : 'file')));
    }

    $item_kind = isset($request['item_kind']) ? $request['item_kind'] : '';
    $item_id = (int) (isset($request['item_id']) ? $request['item_id'] : 0);
    $name = trim(isset($request['name']) ? $request['name'] : '');

    if (($item_id <= 0) || ($name == '')) {
        respond(array('status' => 'error', 'message' => lang('Please enter a name.')));
    }

    // The folder and page name columns are varchar(100); a cut page name
    // could also match another page's address the check below never saw.
    if (($item_kind != 'file') && pg_name_too_long($name)) {
        respond(array('status' => 'error', 'message' => lang(array('string' => 'The name can be at most {var:1} characters long.', 'vars' => array(pg_name_max_length())))));
    }

    switch ($item_kind) {

        case 'folder':

            $folder = db_item("SELECT folder_id, folder_name, folder_parent FROM folder WHERE folder_id = '" . e($item_id) . "'");

            if (!$folder || pg_folder_hidden($item_id)) {
                respond(array('status' => 'error', 'message' => lang('Sorry, the folder could not be found.')));
            }

            if (check_edit_access($item_id) == false) {
                log_activity(lang('access denied because user does not have access to modify folder'), $_SESSION['sessionusername']);
                respond(array('status' => 'error', 'message' => lang('Access denied')));
            }

            // Nothing in the bin is renamed: a binned row is parked under a
            // name nobody types, and the bin's menu offers no Rename.
            if (pg_recycle_is_inside($item_id)) {
                respond(array('status' => 'error', 'message' => pg_recycle_binned_message($folder['folder_name'], $item_id)));
            }

            // Two folders of one name side by side cannot be told apart in
            // the tree or a folder picker. The column's collation compares
            // without case or accents, so "Images" beside "images" is taken
            // too; the folder's own row is left out, so it may change case.
            if (pg_folder_name_in_use($folder['folder_parent'], $name, $item_id)) {
                respond(array('status' => 'error', 'message' => lang('That name is already in use. Please choose a different name.')));
            }

            $audit_before = pg_audit_fetch('folder', $item_id);
            db(
                "UPDATE folder SET
                    folder_name = '" . e($name) . "',
                    folder_timestamp = UNIX_TIMESTAMP(),
                    folder_user = '" . e($user['id']) . "'
                WHERE folder_id = '" . e($item_id) . "'");

            pg_audit_record('update', 'folder', (int) $item_id, $audit_before);
            log_activity(lang(array('string' => 'folder ({var:1}) was modified', 'vars' => array($name))), $_SESSION['sessionusername']);

            pg_tr_owner_auto_saved('gallery_album', $item_id, $user['id']);

            respond(array('status' => 'success', 'request' => $type, 'name' => $name));
            break;

        case 'page':

            $page = db_item("SELECT page_id, page_name, page_folder, page_type FROM page WHERE page_id = '" . e($item_id) . "'");

            if (!$page) {
                respond(array('status' => 'error', 'message' => lang('Sorry, the page could not be found.')));
            }

            if (pg_page_edit_access($page['page_id'], $page['page_folder']) == false) {
                log_activity(lang('access denied because user does not have access to modify folder'), $_SESSION['sessionusername']);
                respond(array('status' => 'error', 'message' => lang('Access denied')));
            }

            if (pg_recycle_is_inside((int) $page['page_folder'])) {
                respond(array('status' => 'error', 'message' => pg_recycle_binned_message($page['page_name'], $item_id)));
            }

            // Cleaned as Create Page and Edit Page clean it: "About us"
            // stored as typed is an address no link reaches.
            $clean = pg_explorer_rename_page_name($name, $page['page_type']);

            if ($clean['error'] !== '') {
                respond(array('status' => 'error', 'message' => $clean['error']));
            }

            $name = $clean['name'];

            // Compared as text: "010" and "10" are two addresses.
            if ($name !== (string) $page['page_name']) {

                // Pages and files share the web root namespace, so a
                // page may not take a name that any page or file
                // already answers to. A 301/302 short link of the page's
                // own does not hold its name: the rename deletes it below.
                if (check_name_availability(array('name' => $name, 'ignore_item_id' => $item_id, 'ignore_item_type' => 'page', 'ignore_redirects_to_page' => $item_id)) == false) {
                    respond(array('status' => 'error', 'message' => lang('That name is already in use. Please choose a different name.')));
                }

                $audit_before = pg_audit_fetch('page', $item_id);
                db(
                    "UPDATE page SET
                        page_name = '" . e($name) . "',
                        page_timestamp = UNIX_TIMESTAMP(),
                        page_user = '" . e($user['id']) . "',
                        seo_analysis_current = '0'
                    WHERE page_id = '" . e($item_id) . "'");
                pg_audit_record('update', 'page', $item_id, $audit_before);

                // The router reads short links before pages, so a redirect
                // of the page's own that holds the new name would loop: it
                // goes. No redirect from the old name is added here.
                pg_short_link_page_renamed($item_id, $page['page_name'], $name, false, $user['id'], $page['page_folder']);

                log_activity(lang(array('string' => 'page ({var:1}) was modified', 'vars' => array($name))), $_SESSION['sessionusername']);
            }

            respond(array('status' => 'success', 'request' => $type, 'name' => $name));
            break;

        case 'file':

            $file = db_item(
                "SELECT id, name, folder, design
                FROM files
                WHERE id = '" . e($item_id) . "'");

            if (!$file || pg_folder_hidden($file['folder'])) {
                respond(array('status' => 'error', 'message' => lang('Sorry, the file could not be found.')));
            }

            if (
                (check_edit_access($file['folder']) == false)
                || (($file['design'] == 1) && ($user['role'] > 1))
            ) {
                log_activity(lang('access denied to modify files because user does not have access to file'), $_SESSION['sessionusername']);
                respond(array('status' => 'error', 'message' => lang('Access denied')));
            }

            if (pg_recycle_is_inside((int) $file['folder'])) {
                respond(array('status' => 'error', 'message' => pg_recycle_binned_message($file['name'], $item_id)));
            }

            // Renaming "photo.jpg" to "photo.php" is uploading a
            // PHP file with an extra step, so the rename keeps the
            // upload rule.
            if (($name !== (string) $file['name']) && pg_upload_name_blocked($name)) {
                respond(array('status' => 'error', 'message' => pg_upload_blocked_message($name)));
            }

            // Under another name the signing key would be served.
            if (($name !== (string) $file['name']) && pg_file_withheld($file['name'])) {
                respond(array('status' => 'error', 'message' => lang('Access denied')));
            }

            // Same preparation the file edit screen applies: ASCII
            // conversion, reserved names, length and character rules.
            $name = prepare_file_name($name);

            // Compared as text: "010" and "10" are two names.
            if ($name === (string) $file['name']) {
                respond(array('status' => 'success', 'request' => $type, 'name' => $name));
            }

            // What closes it to this person may go by its name.
            if (pg_files_held_ids(array($item_id), $user)) {
                respond(array('status' => 'error', 'message' => pg_file_held_message($file['name'])));
            }

            // A redirect from the file's own old address, or one another
            // file's rename left, does not hold the name.
            if (pg_file_name_available($name, $item_id) == false) {
                respond(array('status' => 'error', 'message' => lang('That name is already in use. Please choose a different name.')));
            }

            // The record's name is the address, so the disk file must
            // move first — and the row is only updated if it did.
            $old_file_path = FILE_DIRECTORY_PATH . '/' . $file['name'];
            $new_file_path = FILE_DIRECTORY_PATH . '/' . $name;

            if ((file_exists($old_file_path) == true) && (@rename($old_file_path, $new_file_path) == false)) {
                respond(array('status' => 'error', 'message' => lang('The file could not be renamed on the file system. Check write permission for the file directory.')));
            }

            $file_extension = mb_strtolower(pathinfo($name, PATHINFO_EXTENSION));

            $audit_before = pg_audit_fetch('files', $item_id);
            db(
                "UPDATE files SET
                    name = '" . e($name) . "',
                    type = '" . e($file_extension) . "',
                    timestamp = UNIX_TIMESTAMP(),
                    user = '" . e($user['id']) . "'
                WHERE id = '" . e($item_id) . "'");
            pg_audit_record('update', 'files', $item_id, $audit_before);

            // The site-wide pictures that name it keep naming it.
            pg_file_rename_follow_settings($file['name'], $name);

            $links_said = pg_explorer_file_renamed_links($request, $user, $item_id, $file['name'], $name, (int) $file['folder']);

            // Renamed to a style sheet or a script, a stored file has to be
            // on the disk.
            pg_file_storage_bring_home(array($item_id));

            log_activity(lang(array('string' => 'file ({var:1}) was modified', 'vars' => $name)), $_SESSION['sessionusername']);

            respond(array('status' => 'success', 'request' => $type, 'name' => $name, 'notes' => $links_said['notes'],
                'warnings' => array_merge($links_said['warnings'], pg_explorer_address_refused_messages(array($name)))));
            break;
    }

    respond(array('status' => 'error', 'message' => lang('Invalid request.')));
}

// Why a page may not be moved, '' when it may: a draft leaves the Drafts
// folder only through Publish in the Page Design Studio, which reads its
// approval, experiment and bundle holds; a page moved into the Drafts folder
// would be a draft with no folder to return to. No page is filed under the
// Workspace's folder, as the page form refuses it: $in_workspace is
// pg_page_folder_in_workspace() of the target. Pure.
function pg_explorer_move_page_refusal($page_folder, $target_id, $draft_folder, $in_workspace = false)
{
    $draft_folder = (int) $draft_folder;

    if ($draft_folder > 0) {
        if ((int) $page_folder === $draft_folder) {
            return 'draft';
        }

        if ((int) $target_id === $draft_folder) {
            return 'into_drafts';
        }
    }

    return ($in_workspace && ((int) $page_folder !== (int) $target_id)) ? 'workspace' : '';
}

// Why a page may not be copied into a folder (Paste, Duplicate, a folder's
// copy), '' when it may: the move's own rule, since a copy of a draft outside
// the Drafts folder is on the site as a moved one would be. A copy made in
// its original's folder stays what the original is, so a draft copied among
// the drafts is a draft; in the Workspace's folder it would be a new page
// there, so it is refused beside its original too. Pure.
function pg_explorer_copy_page_refusal($page_folder, $target_id, $draft_folder, $in_workspace = false)
{
    if ((int) $page_folder === (int) $target_id) {
        return $in_workspace ? 'workspace' : '';
    }

    return pg_explorer_move_page_refusal($page_folder, $target_id, $draft_folder, $in_workspace);
}

// The words of a move's or a copy's refusal, '' for none; $name is the
// page's name as the person knows it.
function pg_explorer_page_refusal_message($refusal, $name)
{
    if ($refusal === 'draft') {
        return lang(array('string' => '{var:1} is a draft. A draft is published in the Page Design Studio.', 'vars' => array($name)));
    }

    if ($refusal === 'into_drafts') {
        return lang(array('string' => '{var:1} was not moved to the Drafts folder. A page becomes a draft in the Page Design Studio.', 'vars' => array($name)));
    }

    if ($refusal === 'workspace') {
        return pg_page_workspace_text();
    }

    return '';
}

// Why a folder may not be moved, '' when it may: the root folder has no
// parent to leave, and the Recycle Bin stays where Restore and the bin's
// screens look for it. A folder inside the bin is dragged out of it. Pure.
function pg_explorer_move_folder_refusal($folder_id, $folder_parent, $bin_id)
{
    if ((int) $folder_parent === 0) {
        return 'root';
    }

    if (((int) $bin_id > 0) && ((int) $folder_id === (int) $bin_id)) {
        return 'bin';
    }

    return '';
}

// Folders, pages and files moved into another folder (drag & drop, cut and
// paste). Each item is checked on its own; the answer names what failed.
function pg_explorer_handle_move($type, $request, $user)
{
    // A thousand rows may be about to move; nothing below writes to
    // the session, so the lock is not held for the duration.
    pg_explorer_release_session();

    $target_id = (int) (isset($request['target_folder_id']) ? $request['target_folder_id'] : 0);
    $items = isset($request['items']) ? $request['items'] : array();

    if (($target_id <= 0) || (is_array($items) == false) || (count($items) == 0)) {
        respond(array('status' => 'error', 'message' => lang('Invalid request.')));
    }

    if (check_edit_access($target_id) == false) {
        respond(array('status' => 'error', 'message' => lang('You do not have access to move items to the folder that you selected.')));
    }

    // The bin is only fed by the delete action, so restore metadata
    // always exists for what sits inside it.
    if (pg_recycle_is_inside($target_id)) {
        respond(array('status' => 'error', 'message' => lang('You do not have access to move items to the folder that you selected.')));
    }

    $moved = 0;
    $errors = array();
    // What really moved, kind, id and whether it came out of the bin: only
    // these may leave it.
    $moved_items = array();
    $held = pg_explorer_refused_files($items, $user, true);
    $unread = pg_explorer_bin_unread($items, $user, pg_explorer_folder_map());
    $origins = ($unread['file'] || $unread['folder']) ? pg_explorer_restore_origins($items) : array();
    $in_workspace = pg_page_folder_in_workspace($target_id);

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/picture_translation.php');

    foreach ($items as $item) {

        $item_kind = isset($item['kind']) ? $item['kind'] : '';
        $item_id = (int) (isset($item['id']) ? $item['id'] : 0);

        if ($item_id <= 0) {
            continue;
        }

        switch ($item_kind) {

            case 'file':

                $file = db_item("SELECT id, name, folder, design FROM files WHERE id = '" . e($item_id) . "'");

                if (!$file || pg_folder_hidden($file['folder'])) {
                    $errors[] = lang('Sorry, the file could not be found.');
                    break;
                }

                if (
                    (check_edit_access($file['folder']) == false)
                    || (($file['design'] == 1) && ($user['role'] > 1))
                ) {
                    $errors[] = lang(array('string' => 'Access denied for {var:1}.', 'vars' => pg_explorer_own_name($file['name'], $item_id)));
                    break;
                }

                // Out of the bin it goes only where it came from, when this
                // person may not open it.
                $from_bin = pg_recycle_is_inside($file['folder']);
                $unread_refusal = $from_bin ? pg_explorer_bin_unread_refusal('file', pg_explorer_own_name($file['name'], $item_id),
                    $unread['file'][$item_id] ?? '', ($origins['file'][$item_id] ?? 0) === $target_id) : '';

                if ($unread_refusal !== '') {
                    $errors[] = $unread_refusal;
                    break;
                }

                // Closed by the folder it lies in, it would open in another.
                if (!$from_bin && in_array((int) $file['id'], $held, true)) {
                    $errors[] = pg_file_held_message(pg_explorer_own_name($file['name'], $item_id));
                    break;
                }

                if ((int) $file['folder'] != $target_id) {

                    pg_cloudflare_note_files(array($item_id));
                    $audit_before = pg_audit_fetch('files', $item_id);
                    db(
                        "UPDATE files SET
                            folder = '" . e($target_id) . "',
                            timestamp = UNIX_TIMESTAMP(),
                            user = '" . e($user['id']) . "'
                        WHERE id = '" . e($item_id) . "'");
                    pg_audit_record('update', 'files', $item_id, $audit_before);

                    // Its languages' pictures go along.
                    pg_picture_tr_follow(array($item_id));

                    $moved++;
                    $moved_items[] = array('file', $item_id, $from_bin);
                }
                break;

            case 'page':

                $page = db_item("SELECT page_id, page_name, page_folder FROM page WHERE page_id = '" . e($item_id) . "'");

                if (!$page) {
                    $errors[] = lang('Sorry, the page could not be found.');
                    break;
                }

                if (pg_page_edit_access($page['page_id'], $page['page_folder']) == false) {
                    $errors[] = lang(array('string' => 'Access denied for {var:1}.', 'vars' => pg_explorer_own_name($page['page_name'], $item_id)));
                    break;
                }

                $refusal = pg_explorer_move_page_refusal($page['page_folder'], $target_id, pg_page_draft_folder_id(false), $in_workspace);

                if ($refusal !== '') {
                    $errors[] = pg_explorer_page_refusal_message($refusal, pg_explorer_own_name($page['page_name'], $item_id));
                    break;
                }

                if ((int) $page['page_folder'] != $target_id) {

                    $from_bin = pg_recycle_is_inside($page['page_folder']);
                    $audit_before = pg_audit_fetch('page', $item_id);
                    db(
                        "UPDATE page SET
                            page_folder = '" . e($target_id) . "',
                            page_timestamp = UNIX_TIMESTAMP(),
                            page_user = '" . e($user['id']) . "',
                            seo_analysis_current = '0'
                        WHERE page_id = '" . e($item_id) . "'");
                    pg_audit_record('update', 'page', $item_id, $audit_before);

                    $moved++;
                    $moved_items[] = array('page', $item_id, $from_bin);
                }
                break;

            case 'folder':

                $folder = db_item("SELECT folder_id, folder_name, folder_parent, folder_level FROM folder WHERE folder_id = '" . e($item_id) . "'");

                if (!$folder || pg_folder_hidden($item_id)) {
                    $errors[] = lang('Sorry, the folder could not be found.');
                    break;
                }

                $refusal = pg_explorer_move_folder_refusal($item_id, $folder['folder_parent'], pg_recycle_folder_id(false));

                if ($refusal === 'root') {
                    $errors[] = lang('The root folder cannot be moved.');
                    break;
                }

                if ($refusal === 'bin') {
                    $errors[] = lang('The Recycle Bin cannot be moved.');
                    break;
                }

                if (check_edit_access($item_id) == false) {
                    $errors[] = lang(array('string' => 'Access denied for {var:1}.', 'vars' => pg_explorer_own_name($folder['folder_name'], $item_id)));
                    break;
                }

                // A folder cannot move into itself or its own subtree,
                // that would detach the branch from the tree.
                if (pg_explorer_is_self_or_descendant($item_id, $target_id)) {
                    $errors[] = lang(array('string' => 'A folder cannot be moved into itself ({var:1}).', 'vars' => pg_explorer_own_name($folder['folder_name'], $item_id)));
                    break;
                }

                $unread_refusal = pg_explorer_bin_unread_refusal('folder', pg_explorer_own_name($folder['folder_name'], $item_id),
                    $unread['folder'][$item_id] ?? '', ($origins['folder'][$item_id] ?? 0) === $target_id);

                if ($unread_refusal !== '') {
                    $errors[] = $unread_refusal;
                    break;
                }

                // Files of a deleted note or conversation are told by where
                // their folder lies: it is moved only by who may open them,
                // but out of the Recycle Bin to where it came from.
                if (((int) $folder['folder_parent'] != $target_id) && (($origins['folder'][$item_id] ?? 0) !== $target_id) && pg_folder_left_refused($item_id, $user)) {
                    $errors[] = pg_folder_left_message(pg_explorer_own_name($folder['folder_name'], $item_id));
                    break;
                }

                // Its pages would go into the Workspace's folder with it.
                if (((int) $folder['folder_parent'] != $target_id) && pg_folder_brings_pages($item_id, $target_id)) {
                    $errors[] = pg_explorer_own_name($folder['folder_name'], $item_id) . ': ' . pg_page_workspace_text();
                    break;
                }

                // Two folders of one name side by side cannot be told apart,
                // so a folder whose name a child of the target already has
                // stays where it is, compared as Rename compares. Asked per
                // folder, so of two moved together the second is refused.
                if (
                    ((int) $folder['folder_parent'] != $target_id)
                    && pg_folder_name_in_use($target_id, $folder['folder_name'], $item_id)
                ) {
                    $errors[] = lang('That name is already in use. Please choose a different name.');
                    break;
                }

                if ((int) $folder['folder_parent'] != $target_id) {

                    $from_bin = pg_recycle_is_inside($folder['folder_parent']);
                    $target_level = (int) db_value("SELECT folder_level FROM folder WHERE folder_id = '" . e($target_id) . "'");

                    pg_cloudflare_note_files(array(), array($item_id));

                    $audit_before = pg_audit_fetch('folder', $item_id);
                    db(
                        "UPDATE folder SET
                            folder_parent = '" . e($target_id) . "',
                            folder_level = '" . e($target_level + 1) . "',
                            folder_timestamp = UNIX_TIMESTAMP(),
                            folder_user = '" . e($user['id']) . "'
                        WHERE folder_id = '" . e($item_id) . "'");

                    // Before the row gets its own name back from the bin.
                    pg_audit_record($from_bin ? 'restore' : 'update', 'folder', $item_id, $audit_before);

                    // Levels below the moved folder shift with it.
                    pg_explorer_change_level($item_id, $target_level + 1);

                    $moved++;
                    $moved_items[] = array('folder', $item_id, $from_bin);
                }
                break;
        }
    }

    // Moved out of the bin (dragged onto a folder) is restored: the row
    // gets its own name back, or the next free "[1]" form of it, as
    // Restore gives it, then its bin record goes. Dropping the record
    // alone would leave a file live under its parked "pgbin_<id>_" name.
    // The design its pages were built on comes back too when it is in the
    // bin, and a page that was the home page is named, as Restore does. A
    // page inside a binned folder has no record of its own, yet its design
    // may be there.
    $notes = array();
    $home_marks = array();

    if (pg_recycle_ready()) {
        foreach ($moved_items as $moved_item) {
            list($item_kind, $item_id, $from_bin) = $moved_item;

            $entry = db_item(
                "SELECT id" . (pg_recycle_style_ready() ? ", item_data" : "") . "
                FROM recycle_bin
                WHERE (item_type = '" . e($item_kind) . "') AND (item_id = '" . e($item_id) . "')");

            if ($entry) {

                $released = pg_recycle_release_name($item_kind, $item_id, $user);

                if (isset($released['from'], $released['to'])) {
                    $notes = array_merge($notes, pg_explorer_restore_notes($released['from'], '', $released['to']));
                }

                $home_marks = array_merge($home_marks, pg_recycle_home_marks($entry['item_data'] ?? ''));

                db("DELETE FROM recycle_bin WHERE (item_type = '" . e($item_kind) . "') AND (item_id = '" . e($item_id) . "')");
            }

            if ($from_bin) {
                $notes = array_merge($notes, pg_recycle_bring_styles($item_kind, $item_id, $user));
            }
        }

        $home_offer = pg_explorer_restore_home_offer($home_marks, $user);

        if ($home_offer) {
            $notes[] = pg_explorer_restore_home_note($home_offer);
        }
    }

    if ($moved > 0) {
        $target_name = db_value("SELECT folder_name FROM folder WHERE folder_id = '" . e($target_id) . "'");
        log_activity(($moved == 1)
            ? lang(array('string' => '{var:1} item was moved to the folder {var:2}', 'vars' => array($moved, $target_name)))
            : lang(array('string' => '{var:1} items were moved to the folder {var:2}', 'vars' => array($moved, $target_name))), $_SESSION['sessionusername']);
    }

    // The Workspace's sentence names no page: said once for all of them.
    $errors = array_values(array_unique($errors));

    $message = (count($errors) > 0)
        ? implode(' ', $errors)
        : (($moved == 1)
            ? lang(array('string' => '{var:1} item was moved.', 'vars' => $moved))
            : lang(array('string' => '{var:1} items were moved.', 'vars' => $moved)));

    if (count($notes) > 0) {
        $message = rtrim($message, '.') . '. ' . implode(' ', $notes);
    }

    respond(array(
        'status' => pg_explorer_move_status($moved, $errors),
        'request' => $type,
        'moved' => $moved,
        // Which of them, for the screen's Undo: an item that was refused, or
        // was there already, has nothing to go back to.
        'moved_items' => pg_explorer_moved_items_answer($moved_items),
        'errors' => $errors,
        'message' => $message));
}
