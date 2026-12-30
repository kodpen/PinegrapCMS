<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - a picture of a "Complete with an assistant" flow box in the
 * place of the picture a file holds: kind file, field picture, which only a
 * job sets (assist_picture.php). The file keeps its id, name and address, so
 * every place that shows it shows the new one; what it held is kept as a
 * version, from which the Undo puts it back. The change names a picture by
 * its bytes' SHA-1. Loaded where such a change is checked, applied or undone.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_picture.php');

/** The kinds of file a job may put another picture into, by extension. */
define('WS_ASSIST_PICTURE_TYPES', 'jpg,jpeg,jpe,png,webp');

/**
 * The file whose picture a change puts another in, as its person may change
 * it now: one of Files they may edit and open, a still JPG, PNG or WebP
 * whose earlier picture can be kept as a version.
 *
 * @param array $viewer id, role
 * @param int   $file_id
 * @return array error, or row, path (where its bytes are read), local (where
 *               they are written)
 */
function ws_assist_picture_target($viewer, $file_id)
{
    pg_picture_load();

    $row = db_item("SELECT id, name, folder, type, design FROM files WHERE id = '" . (int) $file_id . "' LIMIT 1");

    if (!is_array($row) || pg_folder_binned((int) $row['folder'])) {
        return array('error' => lang('Sorry, we could not find the file.'));
    }

    if (pg_files_include_erp_document(array($row['id']))) {
        return array('error' => lang('ERP documents are read-only in the file manager.'));
    }

    if (!pg_folder_edit_access((int) $row['folder'], (int) $viewer['id'], (int) $viewer['role']) || (((int) $row['design'] === 1) && ((int) $viewer['role'] > 1)) || pg_file_refused((int) $row['id'], $viewer)) {
        return array('error' => lang('Access denied'));
    }

    $path = pg_file_local_copy((int) $row['id']);
    $size = (($path !== '') && is_file($path)) ? @getimagesize($path) : false;

    if (!$size || !in_array(strtolower((string) pathinfo((string) $row['name'], PATHINFO_EXTENSION)), explode(',', WS_ASSIST_PICTURE_TYPES), true) || pg_image_is_animated($path)) {
        return array('error' => lang('Only a still JPG, PNG or WebP picture can be given another picture.'));
    }

    if (!pg_file_versions_ready()) {
        return array('error' => lang('Sorry, the file could not be saved.'));
    }

    $local = FILE_DIRECTORY_PATH . '/' . $row['name'];

    return array('row' => $row, 'path' => $path, 'local' => $local);
}

/**
 * The credit the last change of a file's picture put in its description, ''
 * for none: the picture it names is the one that leaves now.
 *
 * @param int $file_id
 * @return string
 */
function ws_assist_picture_credit_before($file_id)
{
    $fields = json_decode((string) db_value("SELECT fields FROM ws_ai_changes WHERE record_type = 'file' AND record_id = '" . (int) $file_id . "' AND status = 'applied'
        AND fields LIKE '%\"put\"%' ORDER BY decided_at DESC, id DESC LIMIT 1"), true);

    foreach ((array) $fields as $item) {
        if (($item['name'] ?? '') === 'picture') {
            return (string) ($item['put'][0]['credit'] ?? '');
        }
    }

    return '';
}

/**
 * The change of a file's picture with a photo's credit in the description:
 * at the end of the words the change or the file has, whole, or not at all.
 * An earlier photo's goes where it stands at the end as it was written.
 *
 * @param array  $fields the change's fields
 * @param array  $values
 * @param array  $record files row
 * @param string $credit '' for a made picture
 * @param string $before ws_assist_picture_credit_before()
 * @return array error, or fields and values
 */
function ws_assist_picture_credited($fields, $values, $record, $credit, $before = '')
{
    $was = trim((string) ($record['description'] ?? ''));
    $words = array_key_exists('description', $values) ? trim((string) $values['description']) : $was;
    $words = (($before !== '') && (substr($words, -strlen($before)) === $before)) ? (string) preg_replace('/ ·\s*$/u', '', rtrim(substr($words, 0, -strlen($before)))) : $words;
    $to = (($credit !== '') && (strpos($words, $credit) !== false)) ? $words : implode(' · ', array_filter(array($words, $credit), 'strlen'));

    if (($credit !== '') && (mb_strlen($to) > (int) ws_change_types()['file']['fields']['description'][1])) {
        return array('error' => lang('The description of this file has no room for the author and the licence of the photo. Shorten it first.'));
    }

    $at = array_search('description', array_column($fields, 'name'), true);

    if ($at !== false) {
        $fields[$at]['to'] = $to;
    } elseif ($to === $was) {
        return array($fields, $values);
    } else {
        $fields[] = array('name' => 'description', 'from' => $was, 'to' => $to);
    }

    return array($fields, array('description' => $to) + $values);
}

/**
 * The bytes made ready for a file's picture, from the check of a change to
 * its writer, by their SHA-1.
 *
 * @param array|null $set sum, bytes, doc; an empty array lets them go
 * @return array
 */
function ws_assist_picture_ready($set = null)
{
    static $ready = array();

    if ($set !== null) {
        $ready = $set;
    }

    return $ready;
}

/**
 * One picture of the job as the bytes a file will hold, in the file's own
 * format, held for its writer.
 *
 * @param int    $job_id
 * @param string $id
 * @param array  $user
 * @param int    $file_id the file it is put in
 * @return array error, or id, name, alt, credit, sum
 */
function ws_assist_picture_bytes_of($job_id, $id, $user, $file_id)
{
    pg_picture_load();

    $one = ws_assist_picture_list($job_id)[$id] ?? null;

    if ($one === null) {
        return array('error' => lang('A picture of this change is no longer there.'));
    }

    $target = ws_assist_picture_target($user, $file_id);

    if (isset($target['error'])) {
        return $target;
    }

    $doc = null;

    if ($id[0] === 'm') {
        $source = ws_assist_picture_made($one, $user);

        if (isset($source['error'])) {
            return $source;
        }

        $bytes = (string) @file_get_contents(pg_file_local_copy((int) $source['file']['id']));
        $doc = pg_image_editor_canvas_open_doc((int) $source['file']['id']);
        // Its name is a private file's: the change is told in words.
        $name = ((string) ($one['alt'] ?? '') !== '') ? (string) $one['alt'] : lang('A picture');
    } else {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_photos.php');
        $found = ws_assist_picture_photo($one, PHP_INT_MAX);
        $picture = isset($found['error']) ? null : ws_canvas_photo_bytes($found['record'], ws_canvas_photo_cap());

        if ($picture === null) {
            return array('error' => $found['error'] ?? lang('The photo could not be kept.'));
        }

        $bytes = (string) $picture[0];
        $name = ((string) $one['alt'] !== '') ? (string) $one['alt'] : lang('Photo');
    }

    $type = strtolower((string) pathinfo((string) $target['row']['name'], PATHINFO_EXTENSION));
    $made = ws_assist_picture_as($bytes, $type);

    if ($made === '') {
        return array('error' => lang('The picture could not be saved in the format of this file.'));
    }

    // Layers open again only over the very picture they draw.
    ws_assist_picture_ready(array('sum' => sha1($made), 'bytes' => $made, 'doc' => ($doc && ($made === $bytes)) ? $doc : null));

    return array('id' => $id, 'name' => $name, 'alt' => (string) ($one['alt'] ?? ''), 'credit' => ws_assist_picture_credit($one), 'sum' => sha1($made));
}

/**
 * A picture's bytes in a file's format: as they are when they already have
 * it, else drawn again, upright; what a JPG cannot hold, a see-through part,
 * becomes white. The size stays within what a site photo has.
 *
 * @param string $bytes
 * @param string $type the file's extension
 * @return string '' when it cannot be done
 */
function ws_assist_picture_as($bytes, $type)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_photos.php');
    $path = tempnam(sys_get_temp_dir(), 'pgp');

    if (($path === false) || (@file_put_contents($path, $bytes) !== strlen($bytes))) {
        return '';
    }

    $format = ($type === 'png') ? 'png' : (($type === 'webp') ? 'webp' : 'jpg');
    $quality = (int) pg_image_settings()['resize_quality'];
    $size = @getimagesize($path);
    $kinds = array(IMAGETYPE_PNG => 'png', IMAGETYPE_JPEG => 'jpg', IMAGETYPE_WEBP => 'webp');
    $out = '';

    if ($size && (max((int) $size[0], (int) $size[1]) > PG_SITE_PHOTOS_EDGE)) {
        pg_site_photos_fit($path, $quality);
        clearstatcache(true, $path);
    }

    if ($size && (($kinds[(int) $size[2]] ?? '') === $format)) {
        $out = pg_photo_location_clean_file($path) ? (string) @file_get_contents($path) : '';
    } elseif ($size && function_exists('imagecreatefromstring') && (($format !== 'webp') || function_exists('imagewebp'))) {
        $image = @imagecreatefromstring((string) @file_get_contents($path));

        if ($image) {
            $image = pg_image_apply_gd_orientation($image, $path);
            $width = imagesx($image);
            $height = imagesy($image);
            $drawn = imagecreatetruecolor($width, $height);

            if ($format === 'jpg') {
                imagefill($drawn, 0, 0, imagecolorallocate($drawn, 255, 255, 255));
            } else {
                imagealphablending($drawn, false);
                imagesavealpha($drawn, true);
                imagefill($drawn, 0, 0, imagecolorallocatealpha($drawn, 0, 0, 0, 127));
            }

            imagecopy($drawn, $image, 0, 0, 0, 0, $width, $height);
            ob_start();
            $written = ($format === 'jpg') ? imagejpeg($drawn, null, $quality) : (($format === 'png') ? imagepng($drawn) : imagewebp($drawn, null, $quality));
            $out = $written ? (string) ob_get_contents() : '';
            ob_end_clean();
            pg_image_destroy($image);
            pg_image_destroy($drawn);
        }
    }

    @unlink($path);

    return $out;
}

/**
 * Writes the picture a file holds, its id, name and address staying: the
 * bytes made ready for it, or, for an Undo, those of the version that holds
 * the sum. What the file held is kept as a version first.
 *
 * @param array  $viewer
 * @param array  $record files row
 * @param string $sum
 * @return string why it was not written, '' when it was
 */
function ws_assist_picture_file_write($viewer, $record, $sum)
{
    pg_picture_load();

    $id = (int) $record['id'];
    $target = ws_assist_picture_target($viewer, $id);

    if (isset($target['error'])) {
        return $target['error'];
    }

    $ready = ws_assist_picture_ready();
    ws_assist_picture_ready(array());
    $back = null;

    if ((string) ($ready['sum'] ?? '') !== (string) $sum) {
        foreach (array_reverse(pg_file_versions_rows($id)) as $row) {
            $path = pg_file_versions_path($row);

            if (is_file($path) && (sha1_file($path) === (string) $sum)) {
                $back = pg_file_versions_row($id, (int) $row['version_id']);
                $ready = array('bytes' => (string) @file_get_contents($path), 'doc' => null);
                break;
            }
        }

        if ($back === null) {
            return lang('The picture this file had before is no longer kept, so it cannot be put back.');
        }
    }

    if (($ready['bytes'] === '') || !pg_file_versions_keep_current($id, $target['path'], (int) $viewer['id']) || !pg_image_editor_put($target['local'], $ready['bytes'])) {
        return lang('Sorry, the file could not be saved.');
    }

    // The row's audit line and log line are ws_change_write()'s own.
    clearstatcache(true, $target['local']);
    $size = @getimagesize($target['local']);
    db_q("UPDATE files SET size = ?, optimized = 0, user = ?, timestamp = " . pg_file_next_stamp_sql()
        . (pg_schema_has('files', 'image_width') ? ", image_width = '" . (int) ($size[0] ?? 0) . "', image_height = '" . (int) ($size[1] ?? 0) . "'" : '') . " WHERE id = ?",
        array(strlen($ready['bytes']), (int) $viewer['id'], $id));
    pg_image_editor_versions_drop((string) $target['row']['name']);

    if ($back !== null) {
        $restore = pg_file_versions_restore_row($back);
        pg_file_versions_add($id, $target['local'], $restore['doc_json'], $restore['source'], (int) $viewer['id'], (int) $back['redacted'] === 1, $restore['format']);
        pg_picture_tr_saved($id, pg_picture_tr_row_doc($back), (int) $viewer['id']);
    } elseif (($ready['doc'] === null) || !pg_image_editor_canvas_keep($id, $ready['doc'], (int) $viewer['id'], 'saved', true)) {
        pg_file_versions_add($id, $target['local'], '', 'save', (int) $viewer['id']);
        pg_picture_tr_saved($id, null, (int) $viewer['id']);
    }

    pg_file_versions_prune($id);

    return '';
}
