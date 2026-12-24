<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The upload folders of a template's forms, for a site installed with a
 * design template (install_design_template.php). Saving a form keeps an
 * upload folder only when the signed-in user may edit it, and nobody is
 * signed in while the installer writes the template: every upload field was
 * saved without a folder, so what people sent (a notice's document, a news
 * picture) stood in no folder of the File Manager and in no search. The
 * form's own nodes still name the folder and their field.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_INSTALL_DESIGN_TEMPLATE')) {
    exit;
}

/**
 * The upload folder each field of these pages is given in a stored tree
 * (props._cf: upload_folder_id and ids, page => field). Pure.
 *
 * @param mixed $node     a decoded designer tree, or a part of one
 * @param array $page_ids the pages the template wrote
 * @return array field id => folder id
 */
function pg_idt_tree_upload_folders($node, $page_ids)
{
    if (!is_array($node)) {
        return array();
    }

    $folders = array();
    $cf = (isset($node['props']['_cf']) && is_array($node['props']['_cf'])) ? $node['props']['_cf'] : array();
    $folder = (int) ($cf['upload_folder_id'] ?? 0);

    if (($folder > 0) && isset($cf['ids']) && is_array($cf['ids'])) {
        foreach ($cf['ids'] as $page_id => $field_id) {
            if (((int) $field_id > 0) && in_array((int) $page_id, $page_ids, true)) {
                $folders[(int) $field_id] = $folder;
            }
        }
    }

    foreach ((isset($node['children']) && is_array($node['children'])) ? $node['children'] : array() as $child) {
        $folders += pg_idt_tree_upload_folders($child, $page_ids);
    }

    return $folders;
}

/**
 * Gives the upload fields of the pages just written the folder their form
 * names. A field that has one, and a folder that is not there, are left.
 *
 * @param array $page_ids
 * @return int fields changed
 */
function pg_idt_set_upload_folders($page_ids)
{
    $page_ids = array_values(array_filter(array_map('intval', (array) $page_ids)));

    if (!$page_ids) {
        return 0;
    }

    $in = implode(',', $page_ids);
    $trees = array_merge(
        (array) db_values("SELECT tree_json FROM shared_components WHERE tree_json LIKE '%upload_folder_id%'"),
        (array) db_values("SELECT page_tree_json FROM page WHERE page_id IN (" . $in . ") AND page_tree_json LIKE '%upload_folder_id%'")
    );
    $folders = array();

    foreach ($trees as $tree) {
        $folders += pg_idt_tree_upload_folders(json_decode((string) $tree, true), $page_ids);
    }

    $changed = 0;

    foreach ($folders as $field_id => $folder_id) {
        db("UPDATE form_fields
            SET upload_folder_id = '" . $folder_id . "'
            WHERE id = '" . $field_id . "' AND page_id IN (" . $in . ") AND type = 'file upload' AND upload_folder_id = '0'
                AND EXISTS (SELECT 1 FROM folder WHERE folder_id = '" . $folder_id . "')");
        $changed += max(0, (int) mysqli_affected_rows(db::$con));
    }

    return $changed;
}
