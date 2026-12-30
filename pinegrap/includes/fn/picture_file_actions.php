<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The file actions on one stored picture that the File Manager's own screens
 * and a product's Pictures card share: a quarter turn written back to the
 * files row (Edit File's rotate buttons, the picture menu's Rotate left and
 * Rotate right), and the gate and answer of the picture menu's endpoint
 * (api.php action picture_file, includes/panel/explorer.php).
 *
 * Loaded where it is needed: the panel handler and the File Manager's
 * Rotate (includes/explorer/handle_files_media.php).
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
 * The kinds the image engine can decode and encode again, so a turn can be
 * written back in the file's own format.
 *
 * @return string[]
 */
function pg_file_rotatable_types()
{
    return array('jpg', 'jpeg', 'png', 'gif', 'bmp', 'tiff', 'tif', 'webp');
}

/**
 * The sentence for a picture the engine would not turn, per reason, each
 * naming the file. Pure.
 *
 * @param string $reason the engine's reason, or 'type'
 * @param string $name   the file name
 * @return string
 */
function pg_image_rotate_failure_message($reason, $name)
{
    switch ((string) $reason) {

        case 'type':
            return lang('Sorry, that type of file cannot be rotated here.');

        case 'animated':
            return lang(array('string' => 'Sorry, {var:1} is an animated image. Turning it would leave only the first frame, so it was left alone.', 'vars' => $name));

        case 'orientation_unreadable':
            return lang(array('string' => 'Sorry, {var:1} has a rotation tag this server cannot read. Changing it here could leave the picture on its side, so it was left alone.', 'vars' => $name));

        case 'color_profile':
            return lang(array('string' => 'Sorry, {var:1} has a colour profile this server cannot carry over. Changing it here would wash out its colours, so it was left alone.', 'vars' => $name));

        case 'missing':
            return lang(array('string' => 'Sorry, {var:1} is recorded here but is not on the disk.', 'vars' => $name));

        case 'too_large_to_process':
            return lang(array('string' => 'Sorry, {var:1} needs more memory than this server allows. Please resize it on your computer and upload it again.', 'vars' => $name));

        case 'no_library':
            return lang('No image library (Imagick or GD) is installed on this server, so images cannot be optimized or resized.');
    }

    return lang(array('string' => 'Sorry, we could not rotate that image ({var:1}).', 'vars' => $name));
}

/**
 * Turns a stored picture a quarter to the left or right and writes its row.
 *
 * Through the image engine: it reads the file by its detected type, turns a
 * phone photo's EXIF orientation into pixels before the quarter turn, and
 * writes the result back in the file's own format through a temporary
 * file. Encoded at a high quality rather than the optimize ladder: the
 * person asked for the picture the other way up, not for a lighter file,
 * and each turn would otherwise cost another generation of compression. A
 * JPEG saved lower keeps its own quality, so the turn is not heavier.
 *
 * A quarter turn swaps width and height, and those two columns are a cache
 * refilled only when empty, so they are written from what the engine made.
 * The picture was encoded outside the site's image profile, so the
 * optimized mark no longer holds and Optimize is offered again.
 *
 * The caller has checked the person's right to the file.
 *
 * @param array $file    the files row: id, name
 * @param bool  $left    a quarter to the left, else to the right
 * @param int   $user_id who turned it
 * @return array status ('success' or 'error'), reason, message (an error's
 *               sentence), width, height, bytes
 */
function pg_file_rotate_quarter($file, $left, $user_id)
{
    $name = (string) ($file['name'] ?? '');
    $file_id = (int) ($file['id'] ?? 0);
    $refuse = function ($reason) use ($name) {
        return array('status' => 'error', 'reason' => $reason, 'message' => pg_image_rotate_failure_message($reason, $name), 'width' => 0, 'height' => 0, 'bytes' => 0);
    };

    if (!in_array(mb_strtolower((string) pathinfo($name, PATHINFO_EXTENSION)), pg_file_rotatable_types(), true)) {
        return $refuse('type');
    }

    // Turned in the file directory; a stored file is brought there first.
    $path = function_exists('pg_file_make_local') ? pg_file_make_local($name) : '';

    if (($path === '') && defined('FILE_DIRECTORY_PATH')) {
        $path = FILE_DIRECTORY_PATH . '/' . $name;
    }

    if (($path === '') || !is_file($path)) {
        return $refuse('missing');
    }

    // A large photo takes a couple of seconds to re-encode.
    pg_time_limit(120);

    // The engine turns clockwise, so a quarter to the left is three
    // quarters to the right.
    $report = pg_process_image_file($path, array(
        'rotate'  => $left ? 270 : 90,
        'quality' => pg_image_jpeg_start_quality($path)));

    if ($report['status'] !== 'success') {
        return $refuse((string) $report['reason']);
    }

    @clearstatcache(true, $path);

    $bytes = (int) filesize($path);
    $audit_before = function_exists('pg_audit_fetch') ? pg_audit_fetch('files', $file_id) : null;

    db_q("UPDATE files SET
            size = ?,
            image_width = ?,
            image_height = ?,
            optimized = '0',
            timestamp = " . pg_file_next_stamp_sql() . ",
            user = ?
        WHERE id = ?",
        array((string) $bytes, (string) (int) $report['width'], (string) (int) $report['height'], (string) (int) $user_id, (string) $file_id));

    if (function_exists('pg_audit_record')) {
        pg_audit_record('update', 'files', $file_id, $audit_before);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/picture_translation.php');

    // The languages' pictures were drawn from the picture before the turn.
    pg_picture_tr_forget($file_id);

    log_activity(lang(array('string' => 'file ({var:1}) was rotated', 'vars' => $name)), $_SESSION['sessionusername'] ?? '');

    return array('status' => 'success', 'reason' => '', 'message' => '', 'width' => (int) $report['width'], 'height' => (int) $report['height'], 'bytes' => $bytes);
}

/**
 * The actions the picture menu's endpoint answers: the four that change the
 * file, and facts, which only reads them again (after the Artifact Canvas
 * saved the file in another tab).
 *
 * @return string[]
 */
function pg_picture_file_actions()
{
    return array('optimize', 'scale', 'rotate_left', 'rotate_right', 'facts');
}

/**
 * Why the picture menu's endpoint refuses a picture, or '' when it may act:
 * what the File Manager would refuse. A whole address has no file; a name
 * without a row was deleted; the ERP module's documents are read-only; a
 * file in the Recycle Bin is not changed; and the person needs edit rights
 * on its folder and, for a design file, the Designer role. Pure.
 *
 * @param string     $name            the tile's stored name
 * @param array|null $row             its files row (folder, design), null when none
 * @param bool       $may_edit_folder check_edit_access() on the row's folder
 * @param int        $role            the person's role (0 to 3)
 * @param bool       $erp_document    the row is an ERP module document
 * @param bool       $binned          the row's folder is in the Recycle Bin
 * @return string '', 'address', 'missing', 'erp', 'bin' or 'access'
 */
function pg_picture_file_refusal($name, $row, $may_edit_folder, $role, $erp_document, $binned)
{
    if (preg_match('#^[a-z][a-z0-9+.-]*://#i', (string) $name) || (strpos((string) $name, '//') === 0)) {
        return 'address';
    }

    if (!is_array($row) || !$row) {
        return 'missing';
    }

    if ($erp_document) {
        return 'erp';
    }

    if ($binned) {
        return 'bin';
    }

    if (!$may_edit_folder || (!empty($row['design']) && ((int) $role > 1))) {
        return 'access';
    }

    return '';
}

/**
 * The sentence of a refusal, naming the file where it has one.
 *
 * @param string $reason pg_picture_file_refusal(), or 'busy' (another
 *                       action holds the file)
 * @param string $name   the tile's stored name
 * @return string
 */
function pg_picture_file_refusal_message($reason, $name)
{
    switch ($reason) {
        case 'address':
            return lang('This picture is kept as an address, so there is no file here to change.');
        case 'missing':
            return lang(array('string' => 'Sorry, {var:1} is no longer in the File Manager.', 'vars' => $name));
        case 'busy':
            return lang(array('string' => 'Sorry, {var:1} is being changed already. Please wait a moment and try again.', 'vars' => $name));
        case 'erp':
        case 'bin':
            return lang(array('string' => 'Sorry, {var:1} cannot be changed here.', 'vars' => $name));
    }

    return lang('Access denied');
}

/**
 * The endpoint's answer once an action has run: the file's facts read again
 * (the tile's data-pg-* attributes), its change time to ask for the picture
 * past the cache, and the figures the line under the tiles says. Pure.
 *
 * @param string     $action pg_picture_file_actions()
 * @param array      $result the action's own result: status and message;
 *                           bytes_before, bytes_after, width, height,
 *                           changed where it has them
 * @param array|null $row    the files row read after it (id, folder, type,
 *                           size, image_width, image_height, optimized,
 *                           timestamp), null when it is gone
 * @return array status, action, and on success changed, bytes_before,
 *               bytes_after, facts, version; on an error message
 */
function pg_picture_file_answer($action, $result, $row)
{
    if ((($result['status'] ?? '') !== 'success') || !is_array($row) || !$row) {
        return array('status' => 'error', 'action' => (string) $action, 'message' => (string) ($result['message'] ?? lang('Sorry, we could not accept your request.')));
    }

    $bytes = (int) ($row['size'] ?? 0);

    return array(
        'status'       => 'success',
        'action'       => (string) $action,
        'changed'      => array_key_exists('changed', $result) ? (bool) $result['changed'] : ($action !== 'facts'),
        'bytes_before' => isset($result['bytes_before']) ? (int) $result['bytes_before'] : $bytes,
        'bytes_after'  => isset($result['bytes_after']) ? (int) $result['bytes_after'] : $bytes,
        'facts'        => array(
            'state'     => 'file',
            'id'        => (int) ($row['id'] ?? 0),
            'folder'    => (int) ($row['folder'] ?? 0),
            'width'     => (int) ($row['image_width'] ?? 0),
            'height'    => (int) ($row['image_height'] ?? 0),
            'bytes'     => $bytes,
            'type'      => mb_strtolower((string) ($row['type'] ?? '')),
            'optimized' => !empty($row['optimized'])),
        'version'      => (int) ($row['timestamp'] ?? 0));
}

/**
 * Runs one action of the picture menu on a file the gate let through:
 * optimize_image() in its two modes (Scale down to the shop's product
 * ceiling, image_product_max_dimension) or a quarter turn.
 *
 * @param string $action  pg_picture_file_actions()
 * @param array  $row     the files row: id, name
 * @param int    $user_id the person
 * @return array status and message, and optimize_image()'s figures
 */
function pg_picture_file_run($action, $row, $user_id)
{
    if (($action === 'rotate_left') || ($action === 'rotate_right')) {
        return pg_file_rotate_quarter($row, $action === 'rotate_left', $user_id);
    }

    if (($action === 'optimize') || ($action === 'scale')) {
        require_once(PG_FUNCTIONS_DIR . '/optimize_image.php');

        // A large photo is resampled for seconds; nothing below writes to
        // the session.
        if (function_exists('session_write_close')) {
            @session_write_close();
        }

        if ($action === 'optimize') {
            return optimize_image((int) $row['id'], 'optimize');
        }

        $ceiling = (int) pg_image_settings()['product_max_dimension'];

        // Within the ceiling already (a tile drawn before the file was
        // scaled elsewhere): the engine would re-encode it at the resize
        // quality with nothing to scale, so the file is left alone.
        if (!pg_picture_file_scale_needed($row, $ceiling)) {
            $bytes = (int) ($row['size'] ?? 0);

            return array('status' => 'success', 'message' => '', 'changed' => false, 'bytes_before' => $bytes, 'bytes_after' => $bytes);
        }

        return optimize_image((int) $row['id'], 'resize', array('max_dimension' => $ceiling, 'resize_trigger' => $ceiling));
    }

    return array('status' => 'success', 'message' => '', 'changed' => false);
}


/**
 * Whether Scale down has anything to do: the long edge of the files row is
 * above the ceiling, the engine's own test (pg_process_image_file()'s
 * resize_trigger). A size not measured yet leaves it to the engine. Pure.
 *
 * @param array $row     the files row: image_width, image_height
 * @param int   $ceiling the shop's product ceiling
 * @return bool
 */
function pg_picture_file_scale_needed($row, $ceiling)
{
    $width = (int) ($row['image_width'] ?? 0);
    $height = (int) ($row['image_height'] ?? 0);

    if (($width < 1) || ($height < 1)) {
        return true;
    }

    return max($width, $height) > max(1, (int) $ceiling);
}

/**
 * The version a changed file must be given when its change time did not
 * move: files.timestamp counts seconds, so a second turn in the same second
 * as the first would answer the same version, and the card would ask for
 * the same ?v= address and show the picture the browser cached after the
 * first. Pure.
 *
 * @param int   $before the row's timestamp before the action
 * @param array $answer pg_picture_file_answer()
 * @return int the timestamp to write, 0 when the answer's holds
 */
function pg_picture_file_next_version($before, $answer)
{
    if ((($answer['status'] ?? '') !== 'success') || empty($answer['changed'])) {
        return 0;
    }

    return ((int) ($answer['version'] ?? 0) <= (int) $before) ? (int) $before + 1 : 0;
}

/**
 * The name of the lock one file's action runs under, so a second request
 * (a second click, another tab) does not write the file while the first
 * does. GET_LOCK names belong to the whole database server, so the
 * database is part of the name; hashed, within 64 characters. Pure.
 *
 * @param int    $file_id
 * @param string $database the database and its host
 * @return string
 */
function pg_picture_file_lock_name($file_id, $database)
{
    return 'pg_picture_file_' . md5((string) $database) . '_' . (int) $file_id;
}
