<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The file manager's file window sub-actions: read a file for the window
 * and save what the window changed. Each handler answers through respond(),
 * which ends the request.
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

// The design flag the file window saves. It is a designer's decision, and
// the switch is not drawn for anyone else -- so for anyone else the value is
// the one the file already carries.
function pg_explorer_file_save_design($request, $user, $file)
{
    return ($user['role'] <= 1)
        ? ((isset($request['design']) && ((string) $request['design'] == '1')) ? '1' : '0')
        : (($file['design'] == 1) ? '1' : '0');
}

// What edit_file.php was: a file's name, folder, description and
// design flag, and for a text format its contents, in one place --
// now a window on the file manager rather than a screen of its own.
// The text is read here and written by explorer_file_save; every
// other change to a picture goes through the image editor, and the
// conversions go through the actions that already exist for them.
function pg_explorer_handle_file_get($type, $request, $user)
{
    $file_id = (int) (isset($request['id']) ? $request['id'] : 0);
    $file = pg_explorer_file_row($file_id);

    if (!$file) {
        respond(array('status' => 'error', 'message' => lang('Sorry, the file could not be found.')));
    }

    if (pg_explorer_file_editable_by($file, $user) == false) {
        log_activity(lang('access denied because user does not have access to file'), $_SESSION['sessionusername']);
        respond(array('status' => 'error', 'message' => lang('Access denied')));
    }

    $payload = pg_explorer_file_payload($file, $user);
    $extension = mb_strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    // A stored file is read from its cached copy (fetched when missing).
    $path = pg_file_reader_path($file['name']);

    // The signing key is shown as a file with no preview: its
    // content never leaves the server (pg_file_withheld()).
    $payload['editable'] = in_array($extension, pg_explorer_editable_formats(), true);
    // A team chat attachment is listed, its text is not
    // (pg_file_panel_content_verdict()); the folder edit check above
    // already covers a form attachment.
    $payload['viewable'] = in_array($extension, pg_explorer_viewable_formats(), true)
        && (pg_file_withheld($file['name']) == false)
        && pg_file_panel_content_verdict($file['attachment'], true, $user['id'], $user['role'], pg_file_chat_conversations($file['id']));
    $payload['editor_language'] = pg_explorer_editor_language($extension);
    $payload['content'] = null;
    $payload['content_too_large'] = false;
    $payload['content_not_utf8'] = false;
    $payload['on_disk'] = is_file($path);
    // An MP4 or WebM the image editor saved opens again as its project
    // (pg_image_editor_animation_open()); any other video has nothing to edit.
    $payload['editor_project'] = $payload['on_disk'] && in_array($extension, pg_image_editor_clip_types(), true)
        && pg_file_versions_ready() && pg_image_editor_video_project(pg_file_versions_newest((int) $file['id']));

    if ($payload['viewable'] && $payload['on_disk']) {

        if (filesize($path) > pg_explorer_editor_max_bytes()) {
            $payload['content_too_large'] = true;
        } else {
            $content = (string) @file_get_contents($path);

            // Text in another encoding (Windows-1254 from an older Notepad)
            // cannot travel in JSON, and the window would save whatever it
            // was shown back over the file: it gets no text and a note,
            // and the name, folder and description stay open to change.
            if (pg_explorer_text_is_utf8($content)) {
                $payload['content'] = $content;
            } else {
                $payload['content_not_utf8'] = true;
            }
        }
    }

    // A canvas of two scenes or more opens as Slides: its reader may edit
    // the file, so may already open this document in the Artifact Canvas.
    $payload['canvas_doc'] = $payload['on_disk'] ? pg_image_editor_canvas_slides_doc((int) $file['id']) : null;

    $payload['editor_max_label'] = convert_bytes_to_string(pg_explorer_editor_max_bytes());
    $payload['webp_copy'] = pg_explorer_file_webp_copy($file, $extension, $path);

    respond(array('status' => 'success', 'request' => $type, 'file' => $payload));
}

// Whether a text file's bytes are UTF-8 (a byte order mark included), the
// one encoding the file window can show and write back unchanged.
function pg_explorer_text_is_utf8($content)
{
    return mb_check_encoding((string) $content, 'UTF-8');
}

// The WebP copy a browser that asks for WebP is sent at the picture's own
// address (get_file.php), when it is made: its size and how much lighter it
// is than the original. Nothing is made here; Prepare WebP or the first
// visit makes it.
function pg_explorer_file_webp_copy($file, $extension, $path)
{
    if (
        !in_array($extension, pg_explorer_webp_source_types(), true)
        || !empty($file['attachment'])
        || !is_file($path)
    ) {
        return null;
    }

    $copy = pg_image_derivative_cached($file['id'], $path, array('width' => 0, 'format' => 'webp'), pg_image_derivative_directory(), pg_image_delivery());
    $original_size = (int) @filesize($path);

    if (($copy === null) || ($original_size < 1)) {
        return null;
    }

    return array(
        'size_label' => convert_bytes_to_string($copy['size']),
        'saving' => (int) round(100 * ($original_size - $copy['size']) / $original_size));
}

// Saves the file window: name, folder, description, design flag, and the
// text or the Office cells and paragraphs it was sent.
function pg_explorer_handle_file_save($type, $request, $user)
{
    $file_id = (int) (isset($request['id']) ? $request['id'] : 0);
    $file = pg_explorer_file_row($file_id);

    if (!$file) {
        respond(array('status' => 'error', 'message' => lang('Sorry, the file could not be found.')));
    }

    if (pg_explorer_file_editable_by($file, $user) == false) {
        log_activity(lang('access denied to modify files because user does not have access to file'), $_SESSION['sessionusername']);
        respond(array('status' => 'error', 'message' => lang('Access denied')));
    }

    // A binned file waits under a name nobody types; a save would give it
    // a live name or new bytes while it sits in the bin.
    if (pg_recycle_is_inside((int) $file['folder'])) {
        respond(array('status' => 'error', 'message' => pg_recycle_binned_message($file['name'], $file_id)));
    }

    $requested_name = trim(isset($request['name']) ? (string) $request['name'] : $file['name']);

    // Checked before prepare_file_name(), which turns a blank name into
    // 'file'.
    if ($requested_name === '') {
        respond(array('status' => 'error', 'message' => lang('Please enter a name.')));
    }

    // Renaming "photo.jpg" to "photo.php" is uploading a PHP file
    // with an extra step, so the window keeps the upload rule.
    if (($requested_name != $file['name']) && pg_upload_name_blocked($requested_name)) {
        respond(array('status' => 'error', 'message' => pg_upload_blocked_message($requested_name)));
    }

    // A changed name gets the same preparation every other way of naming a
    // file applies (ASCII conversion, reserved names, length and character
    // rules); an unchanged one is kept as stored, so a legacy name is not
    // renamed on disk by a save of the description alone.
    $name = pg_file_save_name($requested_name, $file['name']);

    // Under another name the signing key would be served.
    if (($name != $file['name']) && pg_file_withheld($file['name'])) {
        respond(array('status' => 'error', 'message' => lang('Access denied')));
    }

    if (($name != $file['name']) && (check_name_availability(array('name' => $name, 'ignore_item_id' => $file_id, 'ignore_item_type' => 'file')) == false)) {
        respond(array('status' => 'error', 'message' => lang('That name is already in use. Please choose a different name.')));
    }

    $folder_id = (int) (isset($request['folder_id']) ? $request['folder_id'] : $file['folder']);

    if ($folder_id != (int) $file['folder']) {

        if (($folder_id <= 0) || (check_edit_access($folder_id) == false)) {
            respond(array('status' => 'error', 'message' => lang('You do not have access to move items to the folder that you selected.')));
        }

        // The bin is only fed by the delete action, so restore
        // metadata always exists for what sits inside it.
        if (pg_recycle_is_inside($folder_id)) {
            respond(array('status' => 'error', 'message' => lang('You do not have access to move items to the folder that you selected.')));
        }
    }

    $description = isset($request['description']) ? (string) $request['description'] : (string) $file['description'];

    $design = pg_explorer_file_save_design($request, $user, $file);

    $old_path = FILE_DIRECTORY_PATH . '/' . $file['name'];
    $new_path = FILE_DIRECTORY_PATH . '/' . $name;
    $size_sql = '';

    // A save that may write the content compares the content's digest as
    // well, read before anything is written: a change of the same size
    // leaves the row as it was. A save of the name or folder alone does not
    // read the file.
    $audit_content = isset($request['content']) || isset($request['cells']) || isset($request['paragraphs']);

    // A content save changes the bytes in the file directory: a stored
    // file is brought there first, so the digest and an office edit read it.
    if ($audit_content) {
        pg_file_make_local($file['name']);
    }
    $audit_before = $audit_content ? pg_audit_fetch_file($file_id, $old_path) : pg_audit_fetch('files', $file_id);

    // Cell values changed in a workbook's preview, or paragraph texts
    // in a document's (includes/fn/office_edit.php). They go into the
    // file before anything else moves, so a refused edit -- the file
    // changed since it was opened, a cell or a paragraph that may not
    // be changed -- leaves the file, its name and its record exactly
    // as they were.
    if (isset($request['cells']) || isset($request['paragraphs'])) {

        $office_kind = pg_office_kind($file['name']);
        $office_changes = ($office_kind === 'xlsx') ? ($request['cells'] ?? null) : (($office_kind === 'docx') ? ($request['paragraphs'] ?? null) : null);

        if (!is_array($office_changes)) {
            respond(array('status' => 'error', 'message' => lang('This file cannot be edited here.')));
        }

        // A large sheet takes a few seconds to rewrite.
        @set_time_limit(120);

        $office_version = isset($request['office_version']) ? (string) $request['office_version'] : '';
        $office_saved = ($office_kind === 'xlsx')
            ? pg_office_xlsx_save($old_path, $office_changes, $office_version)
            : pg_office_docx_save($old_path, $office_changes, $office_version);

        if (!$office_saved['ok']) {
            respond(array('status' => 'error', 'message' => $office_saved['error']));
        }

        $size_sql = "size = '" . e((int) $office_saved['size']) . "',";
    }

    // The record's name is the address, so the disk file moves first
    // and the row is only told if it did -- a row pointing at nothing
    // is exactly the state this order exists to prevent.
    if ($name != $file['name']) {
        if ((file_exists($old_path) == true) && (@rename($old_path, $new_path) == false)) {
            respond(array('status' => 'error', 'message' => lang('The file could not be renamed on the file system. Check write permission for the file directory.')));
        }
    }

    $extension = mb_strtolower(pathinfo($name, PATHINFO_EXTENSION));

    // Text is written only for a format the editor may write, and only
    // when the window sent some: a window opened on a picture sends
    // none, and a file too large for the editor was never shown.
    if (isset($request['content']) && is_string($request['content']) && in_array($extension, pg_explorer_editable_formats(), true)) {

        if (@file_put_contents($new_path, $request['content']) === false) {
            respond(array('status' => 'error', 'message' => lang('The file could not be written to the file system.')));
        }

        clearstatcache(true, $new_path);
        $size_sql = "size = '" . e((int) filesize($new_path)) . "',";
    }

    db(
        "UPDATE files SET
            name = '" . e($name) . "',
            folder = '" . e($folder_id) . "',
            description = '" . e($description) . "',
            type = '" . e($extension) . "',
            design = '" . e($design) . "',
            " . $size_sql . "
            timestamp = UNIX_TIMESTAMP(),
            user = '" . e($user['id']) . "'
        WHERE id = '" . e($file_id) . "'");

    // A new name or the design flag may have made a stored file one that
    // has to be on the disk.
    pg_file_storage_bring_home(array($file_id));

    // The site-wide pictures that name it keep naming it.
    pg_file_rename_follow_settings((string) $file['name'], $name);

    // A new folder takes its languages' pictures along.
    pg_picture_tr_follow(array($file_id));

    if ($audit_content) {
        pg_audit_record_file($file_id, $audit_before, $new_path);
    } else {
        pg_audit_record('update', 'files', $file_id, $audit_before);
    }

    log_activity(lang(array('string' => 'file ({var:1}) was modified', 'vars' => $name)), $_SESSION['sessionusername']);

    respond(array(
        'status' => 'success',
        'request' => $type,
        'file' => pg_explorer_file_payload(pg_explorer_file_row($file_id), $user),
        'message' => lang('The file was edited successfully.')));
}
