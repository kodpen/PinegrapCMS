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

// The picture the file window drew from an SVG for "Convert this SVG to PNG,
// JPEG or WebP", as the browser sent it: a PNG, JPEG or WebP data URL.
// Answers the extension it is stored under and its bytes, or the sentence
// that refuses anything else.
function pg_explorer_svg_raster_decode($data_url)
{
    if (!is_string($data_url) || !preg_match('/^data:image\/(png|jpeg|webp);base64,([A-Za-z0-9+\/=]+)$/D', $data_url, $match)) {
        return array('error' => lang('Invalid image data. Please try again.'));
    }

    $bytes = base64_decode($match[2], true);

    if (($bytes === false) || (strlen($bytes) < 8)) {
        return array('error' => lang('Failed to decode image data.'));
    }

    return array('extension' => ($match[1] === 'jpeg') ? 'jpg' : $match[1], 'bytes' => $bytes);
}

// The name the converted picture is stored under: the SVG's name, as the
// window saves it, with the picture's extension.
function pg_explorer_svg_raster_name($name, $extension)
{
    return prepare_file_name(pg_file_name_stem($name) . '.' . $extension);
}

// Whether a CSS file is a system theme: one whose settings the theme
// designer keeps in system_theme_css_rules. Its Theme switch is on and
// locked, and its editor button reads "Edit Theme".
function pg_explorer_file_is_system_theme($file_id)
{
    return (int) db_value("SELECT COUNT(*) FROM system_theme_css_rules WHERE file_id = '" . e((int) $file_id) . "'") > 0;
}

// The editor a design file of this kind opens in, as Edit Design File drew
// its button: a CSS file the theme's CSS editor ("Edit Theme" for a system
// theme, else "Edit CSS"), a JavaScript file its own editor, JSON, text, SVG
// and XML the plain editor. send_to brings the person back to the file
// window. $base: the panel's address ending in a slash, PATH .
// SOFTWARE_DIRECTORY . '/' when not given. Null for every other kind.
function pg_explorer_design_file_editor($extension, $system_theme, $file_id, $base = null)
{
    $base = ($base === null) ? PATH . SOFTWARE_DIRECTORY . '/' : (string) $base;
    $extension = mb_strtolower((string) $extension);
    $file_id = (int) $file_id;

    if ($extension === 'css') {
        $label = $system_theme ? lang('Edit Theme') : lang('Edit CSS');
        $script = 'edit_theme_css.php';
    } elseif ($extension === 'js') {
        $label = lang('Edit JavaScript');
        $script = 'edit_javascript.php';
    } elseif (in_array($extension, array('json', 'txt', 'svg', 'xml'), true)) {
        $label = lang(array('string' => 'Edit {var:1}', 'vars' => strtoupper($extension)));
        $script = 'editor_edit_file.php';
    } else {
        return null;
    }

    $back = $base . 'view_folders.php?file=' . $file_id . '&window=1';

    return array(
        'label' => $label,
        'url' => $base . $script . '?id=' . $file_id . '&send_to=' . urlencode($back));
}

// What the file window adds for a design file, for Designer and up: the
// Theme switch of a CSS file (checked as stored; on and locked for a system
// theme) and the editor button of its kind. Null for anyone else and for a
// file that is not a design file. $base as pg_explorer_design_file_editor().
function pg_explorer_design_file_tools($file, $user, $system_theme, $base = null)
{
    if (($user['role'] > 1) || ($file['design'] != 1)) {
        return null;
    }

    $extension = pg_explorer_file_type($file);

    return array(
        'theme' => ($extension === 'css')
            ? array('checked' => ($system_theme || (($file['theme'] ?? 0) == 1)), 'locked' => (bool) $system_theme)
            : null,
        'editor' => pg_explorer_design_file_editor($extension, $system_theme, $file['id'], $base));
}

// The Theme value the file window saves, or null to keep the stored one.
// Saved as Edit Design File saved it: by Designer and up, for a design file
// saved under a .css name that is not a system theme, and only when the
// window sent the switch.
function pg_explorer_file_save_theme($request, $user, $file, $extension, $system_theme)
{
    if (
        ($user['role'] > 1)
        || ($file['design'] != 1)
        || (mb_strtolower((string) $extension) !== 'css')
        || $system_theme
        || !isset($request['theme'])
    ) {
        return null;
    }

    return ((string) $request['theme'] === '1') ? '1' : '0';
}

// A field the person did not move takes the value the file has now, not the
// one the window was opened with: a colleague may have renamed, moved or
// described the file since. The window sends each field as it was opened
// (name_was, folder_id_was, ...); a field sent without it is saved as sent.
function pg_explorer_file_save_unmoved($request, $file)
{
    $stored = array(
        'name'        => (string) $file['name'],
        'folder_id'   => (int) $file['folder'],
        'description' => (string) $file['description'],
        'design'      => ($file['design'] == 1) ? '1' : '0');

    foreach ($stored as $field => $value) {
        if (isset($request[$field], $request[$field . '_was']) && ((string) $request[$field] === (string) $request[$field . '_was'])) {
            $request[$field] = $value;
        }
    }

    return $request;
}

// Whether a text save would write over a file changed on the disk after the
// window read it (the code editor in another tab, another designer): the
// window sends the digest of the text it was given (content_digest), as the
// code editors' forms send opened_digest. No text sent, or no digest (a
// window opened before the field existed), is no check.
function pg_explorer_file_content_stale($request, $path)
{
    if (!isset($request['content']) || !isset($request['content_digest'])) {
        return false;
    }

    return pg_file_changed_since_opened($path, $request['content_digest']);
}

// What the old Edit File screen was: a file's name, folder, description and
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
    // A file this person may not open is listed, its text is not
    // (pg_file_open()).
    $payload['viewable'] = in_array($extension, pg_explorer_viewable_formats(), true)
        && (pg_file_withheld($file['name']) == false)
        && !pg_file_refused($file['id'], $user);
    $payload['editor_language'] = pg_explorer_editor_language($extension);
    $payload['content'] = null;
    $payload['content_too_large'] = false;
    $payload['content_not_utf8'] = false;
    $payload['on_disk'] = is_file($path);

    pg_picture_load();

    // An MP4, WebM or PDF the image editor saved opens again as its project
    // (pg_image_editor_animation_open()); any other has nothing to edit.
    $payload['editor_project'] = $payload['on_disk'] && in_array($extension, array_merge(pg_image_editor_clip_types(), array('pdf')), true)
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

    // The digest of the text shown, sent back with Save
    // (pg_explorer_file_content_stale()).
    $payload['content_digest'] = ($payload['content'] !== null) ? sha1($payload['content']) : null;

    // A canvas of two scenes or more opens as Slides: its reader may edit
    // the file, so may already open this document in the Artifact Canvas.
    $payload['canvas_doc'] = ($payload['on_disk'] && !pg_file_refused($file['id'], $user)) ? pg_image_editor_canvas_slides_doc((int) $file['id']) : null;

    $payload['editor_max_label'] = convert_bytes_to_string(pg_explorer_editor_max_bytes());
    $payload['design_tools'] = pg_explorer_design_file_tools($file, $user, ($extension === 'css') && pg_explorer_file_is_system_theme($file['id']));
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

    $request = pg_explorer_file_save_unmoved($request, $file);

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

    if (($name != $file['name']) && (pg_file_name_available($name, $file_id) == false)) {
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

    // What closes a file to this person may go by its folder or its name.
    if ((($folder_id != (int) $file['folder']) || ($name != $file['name'])) && pg_files_held_ids(array($file_id), $user)) {
        respond(array('status' => 'error', 'message' => pg_file_held_message($file['name'])));
    }

    $description = isset($request['description']) ? (string) $request['description'] : (string) $file['description'];

    $design = pg_explorer_file_save_design($request, $user, $file);

    // "Convert this SVG to PNG, JPEG or WebP": the window draws the SVG and
    // sends the picture with Save. Read and checked here, before anything
    // is written, so a refused picture leaves the file as it was.
    $svg_raster = null;

    if (!empty($request['svg_convert_data'])) {

        if ((pg_explorer_file_type($file) !== 'svg') || pg_file_withheld($file['name'])) {
            respond(array('status' => 'error', 'message' => lang('Access denied')));
        }

        $svg_raster = pg_explorer_svg_raster_decode($request['svg_convert_data']);

        if (isset($svg_raster['error'])) {
            respond(array('status' => 'error', 'message' => $svg_raster['error']));
        }

        $svg_raster['copy'] = !empty($request['svg_convert_create_copy']);
        $svg_raster['name'] = pg_explorer_svg_raster_name($name, $svg_raster['extension']);

        // Replacing the SVG gives the file the picture's name.
        if (!$svg_raster['copy'] && (pg_file_name_available($svg_raster['name'], $file_id) == false)) {
            respond(array('status' => 'error', 'message' => lang(array('string' => '{var:1} already exists. Please choose a different file name.', 'vars' => array($svg_raster['name'])))));
        }
    }

    $saved_message = lang('The file was edited successfully.');
    $created = null;
    // The name of the SVG a picture takes the place of.
    $replaced_name = null;
    // The digest of the text written, which the window's next Save sends.
    $content_digest = null;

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

    // The text the window shows is older than the file: nothing is written,
    // the text stays in the window, and the digest of the file as it now is
    // goes back, so a second Save writes over the change knowingly.
    if (pg_explorer_file_content_stale($request, $old_path)) {
        respond(array(
            'status' => 'error',
            'message' => lang(array('string' => '{var:1} was changed after you opened it. Your text is kept here: save again to write it over that change.', 'vars' => $file['name'])),
            'content_digest' => pg_file_opened_digest($old_path)));
    }

    $audit_before = $audit_content ? pg_audit_fetch_file($file_id, $old_path) : pg_audit_fetch('files', $file_id);

    // Cell values changed in a workbook's preview, or paragraph texts
    // in a document's (includes/fn/office_edit.php). They go into the
    // file before anything else moves, so a refused edit -- the file
    // changed since it was opened, a cell or a paragraph that may not
    // be changed -- leaves the file, its name and its record exactly
    // as they were.
    if (isset($request['cells']) || isset($request['paragraphs'])) {

        pg_office_load();
        $office_kind = pg_office_kind($file['name']);
        $office_changes = ($office_kind === 'xlsx') ? ($request['cells'] ?? null) : (($office_kind === 'docx') ? ($request['paragraphs'] ?? null) : null);

        if (!is_array($office_changes)) {
            respond(array('status' => 'error', 'message' => lang('This file cannot be edited here.')));
        }

        // A large sheet takes a few seconds to rewrite.
        pg_time_limit(120);

        $office_version = isset($request['office_version']) ? (string) $request['office_version'] : '';
        $office_saved = ($office_kind === 'xlsx')
            ? pg_office_xlsx_save($old_path, $office_changes, $office_version)
            : pg_office_docx_save($old_path, $office_changes, $office_version);

        if (!$office_saved['ok']) {
            respond(array('status' => 'error', 'message' => $office_saved['error']));
        }

        $size_sql = "size = '" . e((int) $office_saved['size']) . "',";
    }

    if ($svg_raster && $svg_raster['copy']) {

        // A new file beside the SVG, in the folder and with the description
        // and design flag the window saves; the SVG itself is saved below as
        // any other save. No record for a file that is not whole on the disk.
        $copy_name = get_unique_name(array('name' => $svg_raster['name'], 'type' => 'file'));
        $copy_path = FILE_DIRECTORY_PATH . '/' . $copy_name;

        if (!pg_file_write_whole($copy_path, $svg_raster['bytes'])) {
            respond(array('status' => 'error', 'message' => lang(array('string' => '{var:1} could not be written to disk.', 'vars' => $copy_name))));
        }

        $copy_id = pg_file_record_new($copy_path, $copy_name, $svg_raster['extension'], array(
            'folder'      => $folder_id,
            'description' => $description,
            'size'        => (int) filesize($copy_path),
            'design'      => (string) $design,
            'user'        => (int) $user['id']));

        if (!$copy_id) {
            respond(array('status' => 'error', 'message' => pg_file_not_recorded_message($copy_name)));
        }

        pg_audit_record('create', 'files', $copy_id);
        log_activity(lang(array('string' => 'file ({var:1}) was created', 'vars' => $copy_name)), $_SESSION['sessionusername']);

        $created = pg_explorer_file_payload(pg_explorer_file_row($copy_id), $user);
        $saved_message = lang('SVG was converted and saved as a new file.');

    } elseif ($svg_raster) {

        // The SVG is replaced by the picture: written whole under the
        // picture's name first. The save below stores the picture's name,
        // type and size in the same row, and the SVG is removed only then,
        // so a full disk or a refused save keeps the SVG.
        $raster_path = FILE_DIRECTORY_PATH . '/' . $svg_raster['name'];

        if (!pg_file_write_whole($raster_path, $svg_raster['bytes'])) {
            respond(array('status' => 'error', 'message' => lang(array('string' => '{var:1} could not be written to disk.', 'vars' => $svg_raster['name']))));
        }

        clearstatcache(true, $raster_path);

        $replaced_name = $name;
        $name = $svg_raster['name'];
        $new_path = $raster_path;
        $size_sql = "size = '" . e((int) filesize($raster_path)) . "',";
        $saved_message = lang('SVG was converted successfully.');
    }

    // The record's name is the address, so the disk file moves first
    // and the row is only told if it did -- a row pointing at nothing
    // is exactly the state this order exists to prevent.
    if (($name != $file['name']) && ($replaced_name === null)) {
        if ((file_exists($old_path) == true) && (@rename($old_path, $new_path) == false)) {
            respond(array('status' => 'error', 'message' => lang('The file could not be renamed on the file system. Check write permission for the file directory.')));
        }
    }

    $extension = mb_strtolower(pathinfo($name, PATHINFO_EXTENSION));

    // Text is written only for a format the editor may write, and only
    // when the window sent some: a window opened on a picture sends
    // none, and a file too large for the editor was never shown.
    if (isset($request['content']) && is_string($request['content']) && in_array($extension, pg_explorer_editable_formats(), true)) {

        // Written whole or not at all: a full disk emptied the stored file.
        // The record still has the old name, so a new one is taken back.
        if (!pg_file_write_whole($new_path, $request['content'])) {
            if (($name != $file['name']) && !file_exists($old_path)) {
                @rename($new_path, $old_path);
            }

            respond(array('status' => 'error', 'message' => lang('The file could not be written to the file system.')));
        }

        clearstatcache(true, $new_path);
        $size_sql = "size = '" . e((int) filesize($new_path)) . "',";
        $content_digest = pg_file_opened_digest($new_path);
    }

    // A design CSS file's Theme switch; a system theme keeps its own.
    $theme = pg_explorer_file_save_theme($request, $user, $file, $extension, ($extension === 'css') && pg_explorer_file_is_system_theme($file_id));
    $theme_sql = ($theme === null) ? '' : "theme = '" . e($theme) . "',";

    // db_q() and not db(), which would end the request on a refused save.
    $saved = db_q(
        "UPDATE files SET
            name = ?,
            folder = ?,
            description = ?,
            type = ?,
            design = ?,
            " . $theme_sql . "
            " . $size_sql . "
            timestamp = " . pg_file_next_stamp_sql() . ",
            user = ?
        WHERE id = ?",
        array($name, $folder_id, $description, $extension, (string) $design, (int) $user['id'], (int) $file_id));

    if (!$saved) {

        error_log('Pinegrap: query failed: ' . mysqli_error(db::$con));

        // The record still has the old name: the picture written for it goes,
        // the SVG is still there; a renamed file gets its name back.
        if ($replaced_name !== null) {
            @unlink($new_path);
        } elseif (($name != $file['name']) && !file_exists($old_path)) {
            @rename($new_path, $old_path);
        }

        // The digest of a text already written, so the next Save is not
        // refused as older than the file.
        respond(array(
            'status' => 'error',
            'message' => pg_file_not_recorded_message($name),
            'content_digest' => $content_digest));
    }

    if ($replaced_name !== null) {
        @unlink($old_path);
        log_activity(lang(array('string' => 'file ({var:1}) was converted to {var:2}', 'vars' => array($replaced_name, strtoupper($extension)))), $_SESSION['sessionusername']);
    }

    // A new name or the design flag may have made a stored file one that
    // has to be on the disk.
    pg_file_storage_bring_home(array($file_id));

    // The site-wide pictures that name it keep naming it.
    pg_file_rename_follow_settings((string) $file['name'], $name);

    $links_said = ($name !== (string) $file['name'])
        ? pg_explorer_file_renamed_links($request, $user, $file_id, (string) $file['name'], $name, $folder_id)
        : array('notes' => array(), 'warnings' => array());

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/picture_translation.php');

    // A new folder takes its languages' pictures along.
    pg_picture_tr_follow(array($file_id));

    if ($audit_content) {
        pg_audit_record_file($file_id, $audit_before, $new_path);
    } else {
        pg_audit_record('update', 'files', $file_id, $audit_before);
    }

    log_activity(lang(array('string' => 'file ({var:1}) was modified', 'vars' => $name)), $_SESSION['sessionusername']);

    if (($description !== (string) $file['description']) || ((int) $folder_id !== (int) $file['folder'])) {
        pg_tr_owner_auto_saved('gallery_photo', $file_id, $user['id']);
    }

    // created: the picture a conversion wrote beside the SVG, which the
    // window opens next.
    respond(array(
        'status' => 'success',
        'request' => $type,
        'file' => pg_explorer_file_payload(pg_explorer_file_row($file_id), $user),
        'created' => $created,
        'content_digest' => $content_digest,
        'message' => $saved_message,
        'notes' => $links_said['notes'],
        'warnings' => array_merge($links_said['warnings'], ($name !== (string) $file['name']) ? pg_explorer_address_refused_messages(array($name)) : array())));
}
