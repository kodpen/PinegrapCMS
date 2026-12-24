<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The upload folders of a new site's forms. A design template names a folder
 * for each file field of its forms (a member's photo, a screenshot sent with
 * a report), and the form's save keeps one only when the signed-in person may
 * edit it. The installer's design step runs without a sign-in, so the rows
 * are written with no folder; includes/install_design_template.php calls
 * pg_install_form_folders_write() after it to store the ones the design
 * names.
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
 * The upload folder of each file field a saved form tree holds: the control's
 * folder (props._cf.upload_folder_id) under the form field rows it was saved
 * as (props._cf.ids, page id => form_fields.id). Pure.
 *
 * @param mixed $node  a tree, or any part of one
 * @param int   $depth
 * @return array form_fields.id => folder id
 */
function pg_install_form_folders($node, $depth = 0)
{
    $folders = array();

    if (!is_array($node) || ($depth > 200)) {
        return $folders;
    }

    $cf = $node['props']['_cf'] ?? null;

    if (is_array($cf) && is_array($cf['ids'] ?? null)) {
        $folder_id = is_scalar($cf['upload_folder_id'] ?? null) ? (int) $cf['upload_folder_id'] : 0;

        foreach (($folder_id > 0) ? $cf['ids'] : array() as $field_id) {
            if (is_scalar($field_id) && ((int) $field_id > 0)) {
                $folders[(int) $field_id] = $folder_id;
            }
        }
    }

    foreach (is_array($node['children'] ?? null) ? $node['children'] : array() as $child) {
        $folders += pg_install_form_folders($child, $depth + 1);
    }

    return $folders;
}

/**
 * Store the upload folders the new design's forms name, on the file fields
 * that were written without one.
 */
function pg_install_form_folders_write()
{
    foreach ((array) db_values("SELECT tree_json FROM shared_components WHERE tree_json LIKE '%upload_folder_id%'") as $tree) {
        foreach (pg_install_form_folders(json_decode((string) $tree, true)) as $field_id => $folder_id) {
            db_q(
                "UPDATE form_fields SET upload_folder_id = ?
                WHERE (id = ?) AND (type = 'file upload') AND (upload_folder_id = '0')
                    AND EXISTS (SELECT 1 FROM folder WHERE folder.folder_id = ?)",
                array((string) $folder_id, (string) $field_id, (string) $folder_id));
        }
    }
}
