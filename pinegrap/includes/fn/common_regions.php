<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Common regions: the one write path the create and edit screens
 * (add_common_region.php, edit_common_region.php) and the external API
 * (/design/common-regions) share, so a row written from either place is
 * written the same way.
 *
 * The callers check the name first (pg_region_form_name_refusal(),
 * pg_cregion_name_taken() in includes/forms/common_region_form.php) and keep
 * a region drawn by its shared component (pg_common_region_components())
 * from being deleted or given content. The duplicate of such a region gets a
 * copy of its component (pg_common_region_duplicate_component()). Nothing
 * here checks who is asking:
 * the screens gate on the designer role, the API on design:write.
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
 * Creates (id 0) or updates a row of the cregion table.
 *
 * @param int         $cregion_id
 * @param string      $name
 * @param string|null $content        prepared for the database (site links as
 *                                    {path}); null keeps the stored content
 *                                    (a region drawn by its component)
 * @param string|null $designer_type  'no' common, 'yes' designer region;
 *                                    null keeps the stored type ('no' on create)
 * @param int         $user_id
 * @return int the region's id, 0 when a query failed
 */
function pg_cregion_save($cregion_id, $name, $content, $designer_type, $user_id)
{
    $cregion_id = (int) $cregion_id;
    $designer_type = ($designer_type === null) ? null : (($designer_type === 'yes') ? 'yes' : 'no');

    if ($cregion_id > 0) {
        $set = array('cregion_name = ?');
        $row = array((string) $name);

        if ($content !== null) {
            $set[] = 'cregion_content = ?';
            $row[] = (string) $content;
        }

        if ($designer_type !== null) {
            $set[] = 'cregion_designer_type = ?';
            $row[] = $designer_type;
        }

        $row[] = (int) $user_id;
        $row[] = $cregion_id;

        return db_q("UPDATE cregion SET
                " . implode(', ', $set) . ",
                cregion_user = ?,
                cregion_timestamp = UNIX_TIMESTAMP()
            WHERE cregion_id = ?", $row) ? $cregion_id : 0;
    }

    if (!db_q("INSERT INTO cregion (cregion_name, cregion_content, cregion_designer_type, cregion_user, cregion_timestamp)
            VALUES (?, ?, ?, ?, UNIX_TIMESTAMP())", array(
                (string) $name,
                (string) $content,
                ($designer_type === null) ? 'no' : $designer_type,
                (int) $user_id,
            ))) {
        return 0;
    }

    return (int) mysqli_insert_id(db::$con);
}

/**
 * Deletes a region and the users' access to it. The caller has checked that
 * no shared component draws it (#5516).
 *
 * @param int $cregion_id
 * @return bool
 */
function pg_cregion_delete($cregion_id)
{
    $cregion_id = (int) $cregion_id;

    return db_q("DELETE FROM cregion WHERE cregion_id = ?", array($cregion_id))
        && db_q("DELETE FROM users_common_regions_xref WHERE common_region_id = ?", array($cregion_id));
}

/**
 * The row of the component copy a duplicated converted common region gets:
 * the source component's tree and description under the copy's name, tied to
 * the new region (pg_common_region_component_category()) and opened to
 * content editors as a conversion opens it.
 *
 * @param array  $source      the source component's description and tree_json
 * @param int    $cregion_id  the new region's id
 * @param string $name        the new region's name
 * @return array  a row for pg_shared_component_insert()
 */
function pg_common_region_component_copy_row(array $source, $cregion_id, $name)
{
    return array(
        'name' => (string) $name,
        'description' => isset($source['description']) ? (string) $source['description'] : '',
        'tree_json' => isset($source['tree_json']) ? (string) $source['tree_json'] : '',
        'system_region_config' => null,
        'category' => pg_common_region_component_category($cregion_id),
        'content_editable' => 1,
    );
}

/**
 * Copies the shared component drawing a converted common region for the
 * region's duplicate: a new component tied to the new region, made by the
 * insert the Page Design Studio's copies use (pg_shared_component_insert()),
 * the users granted the source component granted the copy, as a conversion
 * carries a region's grants. The caller deletes the new region when this
 * fails: the duplicate is both rows or neither.
 *
 * @param int    $component_id  the component drawing the source region
 * @param int    $cregion_id    the new region's id
 * @param string $name          the new region's name
 * @param int    $user_id
 * @return array|null  array('id' => int, 'name' => string), null when the copy was not made
 */
function pg_common_region_duplicate_component($component_id, $cregion_id, $name, $user_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/designer_access.php');

    if (!pg_shared_component_content_ready()) {
        return null;
    }

    $component_id = (int) $component_id;
    $source = db_item("SELECT description, tree_json FROM shared_components WHERE id = '" . $component_id . "' LIMIT 1");

    if (!is_array($source) || ((string) $source['tree_json'] === '')) {
        return null;
    }

    $made = pg_shared_component_insert(pg_common_region_component_copy_row($source, $cregion_id, $name), $user_id);

    if ($made === null) {
        return null;
    }

    db_q("INSERT IGNORE INTO users_shared_components_xref (user_id, shared_component_id)
        SELECT user_id, ? FROM users_shared_components_xref WHERE shared_component_id = ?",
        array($made['id'], $component_id));

    return $made;
}
