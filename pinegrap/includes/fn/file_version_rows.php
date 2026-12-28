<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The rows of file_versions: the one place that writes them, and the mark of
 * a version made in the Artifact Canvas (file_versions.artifact), decided
 * from the version's document. Loaded by the functions that write a version
 * (pg_file_versions_add(), ws_page_version_add()) and by the upgrade step
 * that marks the rows there before the column.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Erdal Güral. All rights reserved.
 * @license     Proprietary, see license-editors.txt
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * Whether a version was made in the Artifact Canvas, as the value of
 * file_versions.artifact: a canvas of its own (blank, drawn by an assistant,
 * opened from a design file, a presentation), an animation or a video, or a
 * photo with a layer on it. 0 for a redacted save, a row without a document
 * and a photo that was only cropped, turned, adjusted, filtered or framed.
 * Redactions and areas erased or adjusted are kept among the layers but
 * change the photo's own pixels (M.pictureArea()), so they do not count.
 * Pure.
 *
 * @param string   $json     the version's doc_json
 * @param bool|int $redacted a save that burned a redaction in
 * @return int 1 or 0
 */
function pg_file_version_artifact($json, $redacted = false)
{
    $doc = (!$redacted && ((string) $json !== '')) ? json_decode((string) $json, true) : null;

    if (!is_array($doc)) {
        return 0;
    }

    pg_picture_load();

    if (pg_image_editor_canvas_is_doc($doc) || (isset($doc['animation']) && pg_image_editor_animation_of($json))) {
        return 1;
    }

    foreach ((isset($doc['layers']) && is_array($doc['layers'])) ? $doc['layers'] : array() as $layer) {
        if (is_array($layer) && isset($layer['type']) && !in_array($layer['type'], array('redact', 'adjust', 'erase'), true)) {
            return 1;
        }
    }

    return 0;
}

/**
 * The columns a version row is written with: the caller's and the mark.
 * Pure.
 *
 * @param array $row      column => value, with doc_json and redacted
 * @param bool  $has_mark whether the table has the artifact column
 * @return array column => value
 */
function pg_file_version_values($row, $has_mark)
{
    if ($has_mark) {
        $row['artifact'] = pg_file_version_artifact($row['doc_json'], $row['redacted']);
    }

    return $row;
}

/**
 * Writes a version row. Between the new files and the upgrade the table may
 * lack the artifact column: the row is written without it, and the upgrade
 * marks it with the others.
 *
 * @param array $row file_id, version_no, doc_json, doc_hash, stored_name,
 *                   format, width, height, size, redacted, user_id, source
 * @return int its version_id, 0 when it could not be written
 */
function pg_file_version_insert($row)
{
    $row = pg_file_version_values($row, pg_schema_has('file_versions', 'artifact'));

    $saved = db_q("INSERT INTO file_versions (" . implode(', ', array_keys($row)) . ", created_at) VALUES (" . str_repeat('?, ', count($row)) . "UNIX_TIMESTAMP())", array_values($row));

    return $saved ? (int) mysqli_insert_id(db::$con) : 0;
}

/**
 * Gives a copied file the layers its original opens with: the original's
 * newest version, with the picture it is drawn on, as the copy's own first
 * versions. The older versions stay with the original. Nothing for a file
 * that is no artifact or was changed outside the canvas since: its copy
 * opens flat, as it does.
 *
 * @param int    $file_id the original
 * @param int    $copy_id its copy
 * @param string $path    the copy's bytes
 * @param int    $user_id
 * @return bool the copy opens with its layers
 */
function pg_file_versions_copy($file_id, $copy_id, $path, $user_id)
{
    if (!pg_schema_has('file_versions')) {
        return false;
    }

    $newest = db_item("SELECT * FROM file_versions WHERE file_id = '" . (int) $file_id . "' ORDER BY version_no DESC LIMIT 1");

    if (!$newest || (pg_file_version_artifact($newest['doc_json'], $newest['redacted']) !== 1)) {
        return false;
    }

    pg_picture_load();

    if (!pg_file_versions_matches_file($newest, $path)) {
        return false;
    }

    $json = (string) $newest['doc_json'];
    $base_no = pg_file_versions_base_no($newest);

    // A photo's layers lie on a version kept without a document.
    if ($base_no > 0) {
        $base = db_item("SELECT * FROM file_versions WHERE file_id = '" . (int) $file_id . "' AND version_no = '" . $base_no . "' AND doc_json = '' LIMIT 1");
        $kept = ($base && is_file(pg_file_versions_path($base))) ? pg_file_versions_add($copy_id, pg_file_versions_path($base), '', (string) $base['source'], $user_id) : null;
        $doc = $kept ? json_decode($json) : null;

        if (!is_object($doc)) {
            return false;
        }

        $doc->source->base = (int) $kept['version_no'];
        $doc->source->fileId = (int) $copy_id;
        $json = (string) json_encode($doc, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    $format = in_array($newest['format'], array('jpg', 'png', 'gif', 'webp', 'bmp', 'avif'), true) ? '' : (string) $newest['format'];

    if (($json === '') || !pg_file_versions_add($copy_id, $path, $json, (string) $newest['source'], $user_id, false, $format)) {
        return false;
    }

    // An animation's words are read over its scenes; a PDF of them has none.
    $motion = ((string) $newest['source'] === pg_image_editor_animation_source());

    if (!$motion || pg_image_editor_animation_copied((string) $newest['format'])) {
        pg_picture_tr_saved($copy_id, json_decode($json, true), $user_id, $motion);
    }

    return true;
}
