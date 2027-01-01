<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The file manager's upload sub-action: a file dragged from the computer into
 * a folder, written to the file directory and recorded, optionally optimized
 * or turned into WebP on the way in. The handler answers through respond(),
 * which ends the request; the storing itself hands its answer back, so it is
 * kept for the same file sent again (includes/panel/sent_once.php). Called by pg_explorer_handle() and loaded by
 * view_folder_and_files_f.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The options an uploaded picture goes through pg_process_image_file() with.
//
// Optimize means the site's own picture profile -- the same ceiling and
// quality the upload screen applies -- so a file that comes in through the
// file manager and one that comes in through the upload_files action end up the same
// size.
//
// WebP on its own only changes the format: nothing is scaled, because
// "convert to webp" is not a request to make the picture smaller on the page.
function pg_explorer_upload_image_options($image_settings, $optimize, $to_webp, $file_extension)
{
    $image_options = array();

    if ($optimize) {
        $image_options['max_dimension'] = $image_settings['product_max_dimension'];
        $image_options['min_dimension'] = $image_settings['product_min_dimension'];
        $image_options['quality'] = $image_settings['resize_quality'];
    } elseif (isset($image_settings['resize_quality'])) {
        $image_options['quality'] = $image_settings['resize_quality'];
    }

    if ($to_webp && ($file_extension != 'webp')) {
        $image_options['format'] = 'webp';
    }

    return $image_options;
}

// Whether a JPEG ends before its end mark: a card or a connection that
// failed part way. Only the mark after the scan counts, as the small picture
// in the camera's own block carries one too; what a phone writes after it is
// allowed. False for a file that is no JPEG.
function pg_explorer_jpeg_cut_short($path)
{
    $file = @fopen($path, 'rb');

    if (!$file) {
        return false;
    }

    if (fread($file, 2) !== "\xFF\xD8") {
        fclose($file);
        return false;
    }

    // The blocks before the scan, each with its length.
    $scan = false;

    while (!$scan) {
        $mark = (string) fread($file, 4);

        if ((strlen($mark) < 4) || ($mark[0] !== "\xFF")) {
            break;
        }

        // A mark may be led by more than one FF.
        if ($mark[1] === "\xFF") {
            fseek($file, -3, SEEK_CUR);
            continue;
        }

        $length = unpack('n', substr($mark, 2, 2));
        fseek($file, max(0, (int) $length[1] - 2), SEEK_CUR);
        $scan = ($mark[1] === "\xDA");
    }

    $ended = false;
    $last = '';

    while ($scan && !$ended && !feof($file)) {
        $part = $last . (string) fread($file, 65536);
        $ended = (strpos($part, "\xFF\xD9") !== false);
        $last = substr($part, -1);
    }

    fclose($file);

    return !$ended;
}

// What the upload says of a photo that is stored but that visitors will not
// see, or not whole; '' when there is nothing to say. Read from the bytes as
// they came: the image engine writes a cut photo again with a grey rest.
function pg_explorer_upload_picture_warning($path)
{
    if (pg_image_file_heic($path)) {
        return lang('This is a HEIC photo: it is kept as a file to download, but most browsers cannot show it and no gallery lists it. Upload it as a JPEG to show it.');
    }

    return pg_explorer_jpeg_cut_short($path)
        ? lang('The end of this photo is missing, so its lower part may not show. Upload it again from the original.')
        : '';
}

// The largest file the File Manager's upload window takes, in bytes, and
// the figure it prints: the server's ceiling for one JSON request
// (pg_upload_limits()['json_max']; 0 when the server gives no memory figure),
// never above what a browser can send that way. The window reads a file
// into a base64 data URL inside one JSON text, and a JavaScript string holds
// at most 2^29 - 24 characters in Chrome and Edge (Firefox and Safari hold
// more): base64 writes 4 characters for 3 bytes, and 1 MB of the string is
// kept for the data URL's head and the rest of the request, so about
// 383 MB. A larger file is read as an empty string, with no error.
function pg_explorer_upload_max_bytes($json_max)
{
    $browser_max = (int) (floor(((536870888 - 1048576) / 4)) * 3);
    $json_max = (int) $json_max;

    return ($json_max > 0) ? min($json_max, $browser_max) : $browser_max;
}

// ── Upload (drag files from the computer into the folder) ───────
function pg_explorer_handle_upload($type, $request, $user)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/panel/sent_once.php');

    // A file sent again after its answer was lost is given that answer, not
    // stored a second time as "name[1]".
    respond(pg_panel_sent_once('explorer_upload', $request, (int) $user['id'], function () use ($type, $request, $user) {
        return pg_explorer_upload_store($type, $request, $user);
    }));
}

// Stores the uploaded file and hands back the answer.
function pg_explorer_upload_store($type, $request, $user)
{
    $folder_id = (int) (isset($request['target_folder_id']) ? $request['target_folder_id'] : 0);

    if (($folder_id <= 0) || (check_edit_access($folder_id) == false) || pg_recycle_is_inside($folder_id)) {
        return array('status' => 'error', 'message' => lang('You do not have access to upload files to this folder.'));
    }

    $name = isset($request['name']) ? $request['name'] : '';

    // The payload stays inside $request the whole way through. Lifting it into
    // a local first, and then trimming the data URL prefix off that local, made
    // two more copies of a file that is already megabytes long.
    if (($name == '') || (isset($request['data']) == false) || ($request['data'] == '')) {
        return array('status' => 'error', 'message' => lang('Invalid request.'));
    }

    // A name the web server would run or read as its own settings is
    // refused, not renamed: the operator should know it did not arrive.
    // Checked before a byte of it is decoded.
    if (pg_upload_name_blocked($name)) {
        log_activity(lang(array('string' => 'upload of {var:1} was refused because files of that type are not allowed', 'vars' => $name)), $_SESSION['sessionusername']);
        return array('status' => 'error', 'message' => pg_upload_blocked_message($name));
    }

    $upload_limits = pg_upload_limits();

    // Measured from the length of the base64 text, so a file that is over the
    // limit is refused before a single byte of it is decoded.
    $expected_size = pg_explorer_base64_length($request['data']);

    if (($upload_limits['json_max'] > 0) && ($expected_size > $upload_limits['json_max'])) {
        return array(
            'status' => 'error',
            'message' => lang(array(
                'string' => 'The file is too large. The maximum allowed size is {var:1}.',
                'vars' => convert_bytes_to_string($upload_limits['json_max'], 'floor'))));
    }

    // Same rules the upload screen applies: URL-safe ASCII name and
    // a unique slot in the shared page/file namespace.
    $name = prepare_file_name($name);
    $name = get_unique_name(array('name' => $name, 'type' => 'file'));

    $file_path = FILE_DIRECTORY_PATH . '/' . $name;

    if (pg_explorer_write_base64($request['data'], $file_path) === false) {
        return array('status' => 'error', 'message' => lang('The file could not be saved. Check write permission for the file directory.'));
    }

    if (!pg_photo_location_clean_file($file_path)) {
        @unlink($file_path);
        return array('status' => 'error', 'message' => lang('The file could not be saved. Check write permission for the file directory.'));
    }

    $picture_warning = pg_explorer_upload_picture_warning($file_path);

    $file_extension = mb_strtolower(pathinfo($name, PATHINFO_EXTENSION));

    $image_types = array('jpg', 'jpeg', 'png', 'gif', 'bmp', 'tiff', 'tif', 'webp');
    $is_image = in_array($file_extension, $image_types, true);

    // What the upload window asked for. Both are off unless somebody
    // turned them on: a file that arrives is the file that was sent,
    // and re-encoding it is not something to do quietly.
    $to_webp = (isset($request['to_webp']) && ($request['to_webp'] == true));
    $optimize = (isset($request['optimize']) && ($request['optimize'] == true));

    $image_report = null;
    $cap_answer = pg_image_upload_cap_answer(null, 0);

    // Without Optimize (which has the product ceiling), a picture is shrunk
    // only when its longest edge is above the site's upload cap, in its own
    // format, before a WebP conversion the window asked for.
    if ($is_image && !$optimize) {

        $image_settings = pg_image_settings();

        $cap_report = pg_image_upload_cap_apply($file_path, $image_settings['upload_max_dimension'], $image_settings['resize_quality']);

        $cap_answer = pg_image_upload_cap_answer($cap_report, $image_settings['upload_max_dimension']);

        if ($cap_answer['shrunk']) {
            $image_report = $cap_report;
        }
    }

    if ($is_image && ($to_webp || $optimize)) {

        // A 24 megapixel photo takes a couple of seconds to resample,
        // and an upload is a queue of them. The same allowance
        // the other upload doors give themselves for the same work.
        pg_time_limit(120);

        $image_options = pg_explorer_upload_image_options(pg_image_settings(), $optimize, $to_webp, $file_extension);

        // A format change is never written over the uploaded name: the
        // engine hands the WebP bytes back, and they are stored under a
        // .webp name (back through the namespace check, as ".webp" may be
        // taken although ".jpg" was free). Written in place and renamed
        // after, a rename that failed left WebP bytes under the .jpg name.
        $convert = isset($image_options['format']);

        if ($convert) {
            $image_options['write'] = false;
        }

        $image_report = pg_process_image_file($file_path, $image_options);

        // The database may have closed the connection while the picture was
        // worked on: it is opened again for the queries below. When it stays
        // away the file goes, as the next query would end the request.
        if (!pg_db_guard_wait_back(20)) {
            @unlink($file_path);
            return array('status' => 'error', 'message' => pg_file_not_recorded_message($name));
        }

        if ($convert && ($image_report['status'] === 'success')) {

            $webp_name = get_unique_name(array(
                'name' => prepare_file_name(pathinfo($name, PATHINFO_FILENAME) . '.webp'),
                'type' => 'file'));

            $webp_path = FILE_DIRECTORY_PATH . '/' . $webp_name;

            if (pg_image_store_converted($file_path, $webp_path, $image_report['data'])) {
                $name = $webp_name;
                $file_path = $webp_path;
                $file_extension = 'webp';
                $image_report['changed'] = true;
            } else {
                $image_report['status'] = 'error';
                $image_report['reason'] = 'write_failed';
            }

            $image_report['data'] = null;
        }

        @clearstatcache(true, $file_path);

    } elseif ($image_report) {

        // Shrinking takes as long; a database that stays away is answered
        // when the record is written.
        pg_db_guard_wait_back(20);
    }

    // Cache image dimensions on insert; getimagesize() reads only the
    // header, and it saves the lazy backfill a full pass later.
    $image_values = array();

    if ($is_image) {

        // The report already measured what it produced, so an image
        // that has just been through it is not measured twice.
        if (($image_report) && ($image_report['status'] === 'success') && ($image_report['width'] > 0)) {
            $image_values = array(
                'image_width'  => (int) $image_report['width'],
                'image_height' => (int) $image_report['height']);
        } else {

            // As shown, EXIF orientation applied (pg_image_display_size()).
            list($image_width, $image_height) = pg_image_display_size($file_path);

            if ($image_width > 0) {
                $image_values = array(
                    'image_width'  => (int) $image_width,
                    'image_height' => (int) $image_height);
            }
        }
    }

    // Flagged optimized so the Files screen does not offer to do it
    // again -- the badge there would promise a saving already taken.
    // Only for a real optimize: a plain format change has not been
    // held to the site's quality profile.
    $optimized_flag = (($optimize) && ($image_report) && ($image_report['status'] === 'success')) ? '1' : '0';

    // A designer's flag, and only a designer's: role 2 and 3 have no
    // say over which files the design owns. Same gate as pg_file_store_upload().
    $design_flag = ((isset($request['design']) && ($request['design'] == true)) && ($user['role'] <= 1)) ? '1' : '0';

    $description = isset($request['description']) ? trim((string) $request['description']) : '';

    $file_id = pg_file_record_new($file_path, $name, $file_extension, array(
        'folder'      => $folder_id,
        'description' => $description,
        'size'        => (int) filesize($file_path),
        'design'      => $design_flag,
        'optimized'   => $optimized_flag) + $image_values + array(
        'user'        => (int) $user['id']));

    if (!$file_id) {
        return array('status' => 'error', 'message' => pg_file_not_recorded_message($name));
    }

    pg_audit_record('create', 'files', (int) $file_id);

    log_activity(lang(array('string' => 'The file, {var:1}, has been uploaded.', 'vars' => $name)), $_SESSION['sessionusername']);

    if ($description !== '') {
        pg_tr_owner_auto_saved('gallery_photo', (int) $file_id, (int) $user['id']);
    }

    // What was done to the picture is worth its own line: the file on
    // the site is no longer byte for byte the one that was sent, and
    // the only place that is recorded is here.
    if (($image_report) && ($image_report['status'] === 'success') && ($image_report['changed'])) {
        log_activity(lang(array(
            'string' => 'image ({var:1}) was optimized on upload ({var:2} -> {var:3})',
            'vars' => array(
                $name,
                convert_bytes_to_string($image_report['bytes_before'], 'auto'),
                convert_bytes_to_string($image_report['bytes_after'], 'auto')))),
            $_SESSION['sessionusername']);
    }

    // An MP4, WebM or MOV whose codec most browsers do not play is kept and
    // listed; the answer carries a warning drawn on the file's own line.
    // The facts are read once here, within the clip read's limit, and kept
    // beside the frames for the lists; no frame is made in this request.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/video_frame.php');

    $codec_warning = pg_video_upload_warning($file_path, (int) $file_id);

    $answer = array(
        'status' => 'success',
        'request' => $type,
        'file' => array(
            'id' => (int) $file_id,
            'name' => $name,
            'size_label' => convert_bytes_to_string(filesize($file_path), 'auto')) + $cap_answer,
        'message' => lang(array('string' => 'The file, {var:1}, has been uploaded.', 'vars' => $name)));

    if ($picture_warning !== '') {
        $answer['warning'] = $picture_warning;
    }

    if ($codec_warning !== '') {
        $answer['warning'] = $codec_warning;
    }

    $address_warning = pg_explorer_address_refused_message($name);

    if ($address_warning !== '') {
        $answer['warning'] = $address_warning;
    }

    return $answer;
}
