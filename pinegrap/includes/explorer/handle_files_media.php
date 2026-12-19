<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The file manager's sub-actions on files' content: a Word or Excel file
 * read for a preview, an .xls saved beside itself as a copy in .xlsx, a
 * picture turned a quarter to the right, and selected pictures optimized or converted to WebP. Each handler answers through respond(), which ends the request. Called by
 * pg_explorer_handle() and loaded by view_folder_and_files_f.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// Whether a picture can be turned: the formats the image engine can decode
// and encode, by the file name's extension.
function pg_explorer_rotatable($name)
{
    $extension = mb_strtolower(pathinfo($name, PATHINFO_EXTENSION));

    return in_array($extension, array('jpg', 'jpeg', 'png', 'gif', 'bmp', 'tiff', 'tif', 'webp'), true);
}

// The status a batch over selected images answers with: success with no
// errors, partial when some files were done in spite of errors, else error.
function pg_explorer_batch_status($error_count, $done_count)
{
    if ($error_count == 0) {
        return 'success';
    }

    return ($done_count > 0) ? 'partial' : 'error';
}

// The base a WebP copy is named from: the name without its last extension.
function pg_explorer_webp_base_name($name)
{
    $dot = mb_strrpos($name, '.');

    return ($dot === false) ? $name : mb_substr($name, 0, $dot);
}

// ── A Word or Excel file, read for a preview ────────────────────
//
// A Word or Excel file read on the server for the file window and
// Quick Look (includes/fn/office.php): rows for a workbook, a safe
// subset of HTML for a document. Reading only, so it is open to
// whoever may view the folder, except what get_file.php keeps closed
// there too: a form or chat attachment (pg_file_panel_content_verdict()),
// and a document the ERP module keeps to whoever may read the ERP.
//
// The file window asks for a workbook's cells or a document's
// paragraphs to be offered for editing (edit): then the answer also
// says which may be changed and carries the version a save must hand
// back -- only for someone who may change the file, never for an ERP
// document. The changes are written by explorer_file_save.
//
// A .csv or .tsv is drawn as a sheet and only looked at; the choice
// above it sends the separator and character set to read it with
// (delimiter, encoding). An .xls is only looked at too; the answer's
// can_copy says whether a copy as .xlsx may be saved beside it
// (explorer_office_copy). A presentation's answer also carries its slides
// as documents (office.design); with slide it answers that slide's
// pictures as data: addresses instead (pg_office_pptx_slide_pictures()).
function pg_explorer_handle_office_preview($type, $request, $user)
{
    $office_file = pg_explorer_file_row((int) (isset($request['id']) ? $request['id'] : 0));
    // Quick Look asks a picture whether it is a canvas of several scenes
    // (canvas): read with the same view rights below.
    $office_canvas = !empty($request['canvas']) && $office_file && pg_image_editor_canvas_slides_named($office_file['name']);

    if (!$office_file || (!$office_canvas && (pg_office_preview_kind($office_file['name']) === ''))) {
        respond(array('status' => 'error', 'message' => lang('There is no preview for this kind of file.')));
    }

    $office_erp = pg_files_include_erp_document(array($office_file['id']));

    if ($office_erp) {
        if (!defined('ERP_ENABLED') || !ERP_ENABLED || (((int) $user['role'] >= 3) && empty($user['manage_erp']))) {
            respond(array('status' => 'error', 'message' => lang('Access denied')));
        }
    } elseif (
        (check_view_access($office_file['folder']) == false)
        || !pg_file_panel_content_verdict($office_file['attachment'], check_edit_access($office_file['folder']), $user['id'], $user['role'], pg_file_chat_conversations($office_file['id']))
    ) {
        respond(array('status' => 'error', 'message' => lang('Access denied')));
    }

    // A canvas of two scenes or more answers its document, drawn as Slides
    // in the browser; any other picture answers none and shows as itself.
    // can_edit offers Edit in Artifact Canvas, which opens through the
    // editor's own open and its own check.
    if ($office_canvas) {
        $canvas_doc = pg_image_editor_canvas_slides_doc((int) $office_file['id']);

        respond(array(
            'status'     => 'success',
            'request'    => $type,
            'canvas_doc' => $canvas_doc,
            'can_edit'   => ($canvas_doc !== null) && !$office_erp && pg_explorer_file_editable_by($office_file, $user),
        ));
    }

    // A presentation's Slides tab asks for one slide's pictures at a time
    // (slide): read with the same view rights, never kept as files; with
    // the stamp of the read that drew it, a file changed since says so.
    if (isset($request['slide']) && (pg_office_preview_kind($office_file['name']) === 'pptx')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/office_pptx_slides.php');
        $pictures = pg_office_pptx_slide_pictures(pg_file_reader_path($office_file['name']), $request['slide'], $request['stamp'] ?? null);

        if (!$pictures['ok']) {
            respond(array('status' => 'error', 'message' => $pictures['error']));
        }

        respond(array('status' => 'success', 'request' => $type, 'pictures' => (object) $pictures['pictures'], 'lost' => $pictures['lost'], 'changed' => $pictures['changed']));
    }

    // The File Manager's right-click "Edit in Artifact Canvas" asks only for
    // the door (canvas_door), without the file being read for its preview.
    if (!empty($request['canvas_door'])) {
        $canvas = (pg_office_preview_kind($office_file['name']) === 'pptx') ? pg_explorer_office_canvas_door($office_file, $office_erp) : null;

        if ($canvas === null) {
            respond(array('status' => 'error', 'message' => lang('Access denied')));
        }

        respond(array('status' => 'success', 'request' => $type, 'canvas' => $canvas));
    }

    $office_edit = !empty($request['edit']) && !$office_erp && pg_explorer_file_editable_by($office_file, $user);

    $office = pg_office_read(pg_file_reader_path($office_file['name']), $office_file['name'], $office_edit, pg_office_csv_choice($request));

    if (!$office['ok']) {
        respond(array('status' => 'error', 'message' => $office['error']));
    }

    unset($office['ok'], $office['error']);

    $answer = array('status' => 'success', 'request' => $type, 'office' => $office);

    if ($office['kind'] === 'xls') {
        $answer['can_copy'] = !$office_erp && pg_explorer_office_copy_allowed($office_file);
    }

    // A presentation the canvas saved, still holding those bytes, plays as
    // the canvas says: only its kept document's play options, for every
    // reader of the preview; any other .pptx gets null.
    if ($office['kind'] === 'pptx') {
        $answer['canvas_present'] = pg_image_editor_canvas_pptx_present((int) $office_file['id']);
    }

    $canvas = ($office['kind'] === 'pptx') ? pg_explorer_office_canvas_door($office_file, $office_erp) : null;

    if ($canvas !== null) {
        $answer['canvas'] = $canvas;
    }

    respond($answer);
}

// A presentation opens in the Artifact Canvas (its design_file action) for
// whoever may add a file to its folder, where the canvases are made, and is
// no ERP document; the canvas reads the file's bytes from its address. One
// the canvas saved, still holding those bytes, opens as its document
// (document). Null when the door is not offered.
function pg_explorer_office_canvas_door($office_file, $office_erp)
{
    if ($office_erp || !pg_explorer_office_copy_allowed($office_file)) {
        return null;
    }

    return array(
        'id'        => (int) $office_file['id'],
        'folder_id' => (int) $office_file['folder'],
        'name'      => (string) $office_file['name'],
        'url'       => pg_explorer_item_address(PATH, $office_file['name']),
        'document'  => pg_image_editor_canvas_open_doc((int) $office_file['id']) !== null,
    );
}

// Whether a copy may be saved beside a file: who may add a file to its
// folder (explorer_create_file's rule), outside the recycle bin.
function pg_explorer_office_copy_allowed($office_file)
{
    return (check_edit_access($office_file['folder']) == true) && !pg_recycle_is_inside((int) $office_file['folder']);
}

// ── An .xls saved as a copy in .xlsx ─────────────────────────────
//
// The .xls preview's Save a copy as .xlsx: every sheet written again by
// the shared xlsx writer (pg_office_xls_copy()) into a new file beside the
// original, named after it with .xlsx, numbered as any new file is when
// the name is taken. For whoever may read the file and add a file to its
// folder; never for an ERP document. The copy is then opened and changed
// as any .xlsx is.
function pg_explorer_handle_office_copy($type, $request, $user)
{
    $office_file = pg_explorer_file_row((int) (isset($request['id']) ? $request['id'] : 0));

    if (!$office_file || (pg_office_preview_kind($office_file['name']) !== 'xls')) {
        respond(array('status' => 'error', 'message' => lang('Only an .xls file is saved as a copy here.')));
    }

    // Read as the preview reads it (pg_explorer_handle_office_preview()):
    // whoever may view the folder, no form or chat attachment they may not
    // open, and never an ERP document.
    if (
        pg_files_include_erp_document(array($office_file['id']))
        || (check_view_access($office_file['folder']) == false)
        || !pg_file_panel_content_verdict($office_file['attachment'], check_edit_access($office_file['folder']), $user['id'], $user['role'], pg_file_chat_conversations($office_file['id']))
        || !pg_explorer_office_copy_allowed($office_file)
    ) {
        respond(array('status' => 'error', 'message' => lang('Access denied')));
    }

    // A large workbook takes a few seconds to write again.
    @set_time_limit(120);

    $name = get_unique_name(array('name' => prepare_file_name(pg_office_xls_copy_name($office_file['name'])), 'type' => 'file'));
    $path = FILE_DIRECTORY_PATH . '/' . $name;
    $copied = pg_office_xls_copy(pg_file_reader_path($office_file['name']), $path);

    if (!$copied['ok']) {
        respond(array('status' => 'error', 'message' => $copied['error']));
    }

    // A submitted form's or a comment's upload stays one in the copy, as a
    // pasted copy does: get_file.php keeps it to whoever may edit its
    // folder, where a plain row would serve it by the folder alone.
    db(
        "INSERT INTO files (
            name,
            folder,
            type,
            size,
            design,
            attachment,
            optimized,
            user,
            timestamp)
        VALUES (
            '" . e($name) . "',
            '" . e($office_file['folder']) . "',
            'xlsx',
            '" . e(filesize($path)) . "',
            '0',
            '" . (((int) $office_file['attachment'] === 1) ? 1 : 0) . "',
            '0',
            '" . e($user['id']) . "',
            UNIX_TIMESTAMP())");

    $file_id = (int) mysqli_insert_id(db::$con);

    if ($file_id <= 0) {
        @unlink($path);
        respond(array('status' => 'error', 'message' => lang('The copy could not be written.')));
    }

    pg_audit_record('create', 'files', $file_id);

    log_activity(lang(array('string' => '{var:1} was saved as a copy in .xlsx ({var:2})', 'vars' => array($office_file['name'], $name))), $_SESSION['sessionusername']);

    respond(array(
        'status' => 'success',
        'request' => $type,
        'file' => array('id' => $file_id, 'name' => $name),
        'message' => lang(array('string' => 'A copy was saved as {var:1}.', 'vars' => $name))));
}

// ── Turn a picture a quarter to the right ────────────────────────
//
// A photo taken with the phone on its side is the reason this exists:
// one press per quarter turn, from the file window, with no editor to
// open and nothing to save afterwards. To the right only -- a second
// press finishes a half turn, a third the other direction -- because a
// direction switch for a rare need is a control most people would
// never touch.
//
// The pixels go through the same engine as optimize and webp, which
// bakes the EXIF orientation in first, so the turn is a turn of what
// the operator was looking at.
function pg_explorer_handle_rotate($type, $request, $user)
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

    // The formats the engine can decode and encode; svg has no pixels
    // to turn and is not offered the button either.
    if (pg_explorer_rotatable($file['name']) == false) {
        respond(array('status' => 'error', 'message' => lang('Sorry, that type of file cannot be rotated here.')));
    }

    // Turned in the file directory; a stored file is brought there first.
    $path = pg_file_make_local($file['name']);

    if (($path === '') || (is_file($path) == false)) {
        respond(array('status' => 'error', 'message' => lang('The file is recorded here but is not on the disk.')));
    }

    // A large photo takes a couple of seconds to re-encode.
    @set_time_limit(120);

    // Encoded at a high quality rather than the optimize ladder: the
    // operator asked for the picture the other way up, not for a
    // lighter file, and each turn would otherwise cost another
    // generation of compression. A JPEG saved lower keeps its own
    // quality, so the turn is not heavier than the original.
    $report = pg_process_image_file($path, array('rotate' => 90, 'quality' => pg_image_jpeg_start_quality($path)));

    if ($report['status'] !== 'success') {

        if ($report['reason'] === 'animated') {
            $message = lang(array('string' => 'Sorry, {var:1} is an animated image. Optimizing it would leave only the first frame, so it was left alone.', 'vars' => $file['name']));
        } elseif ($report['reason'] === 'color_profile') {
            $message = lang(array('string' => 'Sorry, {var:1} has a colour profile this server cannot carry over. Changing it here would wash out its colours, so it was left alone.', 'vars' => $file['name']));
        } elseif ($report['reason'] === 'orientation_unreadable') {
            $message = lang(array('string' => 'Sorry, {var:1} has a rotation tag this server cannot read. Changing it here could leave the picture on its side, so it was left alone.', 'vars' => $file['name']));
        } elseif ($report['reason'] === 'missing') {
            $message = lang(array('string' => 'Sorry, {var:1} is recorded here but is not on the disk.', 'vars' => $file['name']));
        } elseif ($report['reason'] === 'no_library') {
            $message = lang('No image library (Imagick or GD) is installed on this server, so images cannot be optimized or resized.');
        } else {
            $message = lang(array('string' => 'Sorry, we could not rotate that image ({var:1}).', 'vars' => $file['name']));
        }

        respond(array('status' => 'error', 'message' => $message));
    }

    @clearstatcache(true, $path);

    // Its edges swapped and its bytes changed; and it has been
    // re-encoded outside the site's picture profile, so the optimized
    // mark no longer holds and the button is offered again.
    $audit_before = pg_audit_fetch('files', $file_id);
    db(
        "UPDATE files SET
            size = '" . e((int) filesize($path)) . "',
            image_width = '" . e((int) $report['width']) . "',
            image_height = '" . e((int) $report['height']) . "',
            optimized = '0',
            timestamp = UNIX_TIMESTAMP(),
            user = '" . e($user['id']) . "'
        WHERE id = '" . e($file_id) . "'");
    pg_audit_record('update', 'files', $file_id, $audit_before);

    log_activity(lang(array('string' => 'image ({var:1}) was rotated', 'vars' => $file['name'])), $_SESSION['sessionusername']);

    respond(array(
        'status' => 'success',
        'request' => $type,
        'file' => pg_explorer_file_payload(pg_explorer_file_row($file_id), $user),
        'message' => lang('The image was rotated.')));
}

// ── Bulk optimize selected images ───────────────────────────────
function pg_explorer_handle_optimize($type, $request, $user)
{
    // Recompressing images is the slow part of this screen; nothing
    // below writes to the session, so the lock is not held for it.
    pg_explorer_release_session();

    $items = isset($request['items']) ? $request['items'] : array();

    if ((is_array($items) == false) || (count($items) == 0)) {
        respond(array('status' => 'error', 'message' => lang('Invalid request.')));
    }

    // Recompressing many images takes a while; the same allowance
    // the files screen gives itself.
    @ini_set('max_execution_time', '600');
    @ini_set('memory_limit', '-1');

    require_once(PG_FUNCTIONS_DIR . '/optimize_image.php');

    // 'resize' also scales the longest edge down to the configured
    // ceiling — and, unlike plain optimize, is offered to images
    // that are already optimized (compressed but still oversized is
    // the exact case it exists for).
    $optimize_mode = ((isset($request['mode']) && ($request['mode'] == 'resize')) ? 'resize' : 'optimize');

    $optimizable_types = pg_optimizable_image_types();
    $optimized_count = 0;
    $errors = array();

    // What each file had to say for itself. A run over one file
    // reports that one file's figures -- the sizes before and after
    // and the percentage -- rather than "1 images were optimized",
    // which is what the old optimize.php screen told the operator
    // and what the file manager now tells them in its place.
    $reports = array();
    $skipped = array();

    foreach ($items as $item) {

        $item_id = (int) (isset($item['id']) ? $item['id'] : 0);

        if ($item_id <= 0) {
            continue;
        }

        $file = db_item("SELECT id, name, folder, type, design, optimized FROM files WHERE id = '" . e($item_id) . "'");

        if (!$file) {
            continue;
        }

        if (
            (check_edit_access($file['folder']) == false)
            || (($file['design'] == 1) && ($user['role'] > 1))
        ) {
            $errors[] = lang(array('string' => 'Access denied for {var:1}.', 'vars' => $file['name']));
            continue;
        }

        if (in_array(mb_strtolower($file['type']), $optimizable_types, true) == false) {
            $skipped[] = pg_optimize_unsupported_message($file['name'], $file['type']);
            continue;
        }

        if (($optimize_mode != 'resize') && ($file['optimized'] == 1)) {
            $skipped[] = lang(array('string' => 'Sorry, that image ({var:1}) has already been optimized.', 'vars' => $file['name']));
            continue;
        }

        $result = optimize_image($file['id'], $optimize_mode);

        if ($result['status'] == 'success') {
            $optimized_count++;
            $reports[] = $result['message'];
        } else {
            $errors[] = $result['message'];
        }
    }

    // One file, one answer: its own figures, or the reason it was left
    // alone. Several files get the count, as before.
    if ((count($items) == 1) && (count($errors) == 0)) {

        if (($optimized_count == 1) && (count($reports) == 1)) {
            respond(array(
                'status' => 'success',
                'request' => $type,
                'optimized' => 1,
                'errors' => array(),
                'message' => $reports[0]));
        }

        if (($optimized_count == 0) && (count($skipped) == 1)) {
            respond(array(
                'status' => 'error',
                'request' => $type,
                'optimized' => 0,
                'errors' => array($skipped[0]),
                'message' => $skipped[0]));
        }
    }

    if ($optimized_count > 0) {
        if ($optimized_count > 1) {
            $message = lang(array('string' => '{var:1} images were optimized', 'vars' => $optimized_count));
        } else {
            $message = lang('1 image was optimized');
        }

        log_activity($message, $_SESSION['sessionusername']);
    } else {
        $message = lang(array('string' => '{var:1} images were optimized', 'vars' => 0));
    }

    respond(array(
        'status' => pg_explorer_batch_status(count($errors), $optimized_count),
        'request' => $type,
        'optimized' => $optimized_count,
        'errors' => $errors,
        'message' => (count($errors) > 0) ? implode(' ', $errors) : $message));
}

// ── Prepare the WebP copies of selected pictures ───────────────
//
// A picture keeps its address and its file: the WebP copy is the derivative
// get_file.php sends at that same address to a browser that asks for WebP
// (includes/image_negotiation.php). Made here ahead of the first visitor, in
// the derivative cache, so no file row is renamed, added or removed and no
// link anywhere breaks. Only JPEG and PNG: the formats answered that way.
function pg_explorer_handle_webp($type, $request, $user)
{
    $items = isset($request['items']) ? $request['items'] : array();

    if ((is_array($items) == false) || (count($items) == 0)) {
        respond(array('status' => 'error', 'message' => lang('Invalid request.')));
    }

    @ini_set('max_execution_time', '600');

    $settings = pg_image_delivery();
    $offered = pg_image_delivery_formats();

    if (empty($offered['webp'])) {
        respond(array(
            'status' => 'error',
            'request' => $type,
            'message' => empty($settings['formats']['webp'])
                ? lang('WebP is switched off in Site Settings › Features › Images.')
                : lang('This server cannot produce WebP images (neither Imagick nor GD supports it).')));
    }

    $source_types = pg_explorer_webp_source_types();
    $directory = pg_image_derivative_directory();
    $prepared_count = 0;
    $errors = array();

    foreach ($items as $item) {

        $item_id = (int) (isset($item['id']) ? $item['id'] : 0);

        if ($item_id <= 0) {
            continue;
        }

        $file = db_item("SELECT id, name, folder, type, design, attachment FROM files WHERE id = '" . e($item_id) . "'");

        if (!$file) {
            continue;
        }

        if (
            (check_edit_access($file['folder']) == false)
            || (($file['design'] == 1) && ($user['role'] > 1))
        ) {
            $errors[] = lang(array('string' => 'Access denied for {var:1}.', 'vars' => $file['name']));
            continue;
        }

        // Attachments, ERP documents and withheld files get no derivatives
        // (get_file.php): personal data is not copied into the cache.
        if (
            !pg_explorer_webp_copy_allowed($file, $source_types, pg_files_include_erp_document(array($file['id'])))
            || pg_file_withheld($file['name'])
        ) {
            continue;
        }

        $path = pg_file_reader_path($file['name']);

        if (($path === '') || !is_file($path)) {
            $errors[] = lang(array('string' => 'Sorry, {var:1} is recorded here but is not on the disk.', 'vars' => $file['name']));
            continue;
        }

        $derivative = pg_image_derivative($file['id'], $path, array('width' => 0, 'format' => 'webp'), $directory, $settings);

        if ($derivative['status'] === 'derivative') {
            $prepared_count++;
        } elseif ($derivative['status'] === 'busy') {
            $errors[] = lang(array('string' => 'The WebP copy of {var:1} could not be made now; it is made on its first visit.', 'vars' => $file['name']));
        } else {
            $errors[] = lang(array('string' => '{var:1} keeps no WebP copy: it would not be lighter, or this server cannot read the picture.', 'vars' => $file['name']));
        }
    }

    if ($prepared_count > 0) {
        log_activity(lang(array('string' => 'WebP copies were prepared for {var:1} images', 'vars' => $prepared_count)), $_SESSION['sessionusername']);
    }

    $message = lang(array('string' => 'WebP copies were prepared for {var:1} images', 'vars' => $prepared_count));

    respond(array(
        'status' => pg_explorer_batch_status(count($errors), $prepared_count),
        'request' => $type,
        'converted' => $prepared_count,
        'errors' => $errors,
        'message' => (count($errors) > 0) ? implode(' ', $errors) : $message));
}

// The types whose own address can be answered with WebP
// (pg_image_negotiated_format()).
function pg_explorer_webp_source_types()
{
    return array('jpg', 'jpeg', 'jpe', 'png');
}

// Whether Prepare WebP may make a file's WebP copy: a JPEG or PNG that is
// neither a form or comment attachment nor an ERP document, the files
// get_file.php answers with no derivative (personal data is not copied into
// the image cache). Pure.
function pg_explorer_webp_copy_allowed($file, $source_types, $erp_document)
{
    return is_array($file)
        && in_array(mb_strtolower((string) ($file['type'] ?? '')), (array) $source_types, true)
        && ((int) ($file['attachment'] ?? 0) !== 1)
        && !$erp_document;
}
