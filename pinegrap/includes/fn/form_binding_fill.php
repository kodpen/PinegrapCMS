<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Writes a contact binding the layout of a designed form names and the field's
 * row lost: form_fields.contact_field was a fixed list that did not hold
 * opt_in_sms, so the binding was stored empty.
 *
 * Loaded where it is needed (require_once), not by functions.php.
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
 * The rows without a binding whose control names $binding. Pure.
 *
 * @param array  $wanted  _pg_cf_wanted_fields(): what the page's save writes
 * @param array  $fields  the page's rows: id, contact_field
 * @param string $binding
 * @return int[]
 */
function pg_form_binding_lost($wanted, $fields, $binding)
{
    $stored = array();
    $lost = array();

    foreach ((array) $fields as $field) {
        $stored[(int) $field['id']] = (string) $field['contact_field'];
    }

    foreach ((array) $wanted as $field) {
        $id = (int) $field['id'];

        if (((string) $field['contact_field'] === $binding) && isset($stored[$id]) && ($stored[$id] === '')) {
            $lost[] = $id;
        }
    }

    return $lost;
}

/**
 * The pages whose layout holds one of these widgets, or a component that
 * holds one.
 *
 * @param int[] $widgets shared_components ids
 * @return int[]
 */
function pg_form_binding_pages($widgets)
{
    $tree = pg_page_tree_sql_expr();
    $holds = array();

    // A longer id that starts with this one matches too: such a page has no
    // control with the binding, or is one of the pages wanted.
    foreach (pg_shared_component_holders((array) $widgets) as $id) {
        $holds[] = $tree . " LIKE '%\"sharedId\":" . (int) $id . "%'";
        $holds[] = $tree . " LIKE '%\"sharedId\":\"" . (int) $id . "%'";
    }

    return $holds ? array_map('intval', db_values(
        "SELECT page.page_id
        FROM page
        INNER JOIN style ON page.page_style = style.style_id
        WHERE " . implode(' OR ', $holds)) ?: array()) : array();
}

/**
 * Writes $binding to the rows that have none where the page's layout, as
 * visitors get it, names it on that field's control. The row a control
 * belongs to is found as the page's save finds it (_pg_cf_wanted_fields()).
 * A variant of an experiment that is on is drawn as the live page: a field
 * only the variant draws has its row there. A second run finds nothing.
 *
 * @param string $binding a value of pg_cf_contact_fields()
 * @return int the number of rows written
 */
function pg_form_binding_fill($binding)
{
    $binding = (string) $binding;

    if (($binding === '') || !pg_cf_page_form_ready() || !pg_schema_has('shared_components')) {
        return 0;
    }

    $pages = pg_form_binding_pages(array_map('intval', db_values(
        "SELECT id FROM shared_components WHERE tree_json LIKE '%" . escape_like($binding) . "%'") ?: array()));

    if (!$pages) {
        return 0;
    }

    // Each page whose rows are looked at, with the layouts drawn on it.
    $drawn = array();

    foreach ($pages as $page) {
        $drawn[$page] = array($page => $page);
    }

    if (pg_schema_has('experiments') && pg_schema_has('experiment_variants')) {
        foreach (db_items(
            "SELECT experiments.page_id, experiment_variants.draft_page_id
            FROM experiment_variants
            INNER JOIN experiments ON experiments.id = experiment_variants.experiment_id
            WHERE experiments.status IN ('running', 'paused')
                AND experiment_variants.draft_page_id IN (" . implode(', ', $pages) . ")") ?: array() as $variant) {
            $live = (int) $variant['page_id'];
            $drawn[$live] = (isset($drawn[$live]) ? $drawn[$live] : array($live => $live)) + array((int) $variant['draft_page_id'] => (int) $variant['draft_page_id']);
        }
    }

    $written = 0;

    foreach ($drawn as $page => $layouts) {
        $fields = pg_cf_load_page_fields($page);

        foreach ($layouts as $layout) {
            if (!$fields) {
                break;
            }

            $widgets = _pg_cf_page_form_widgets($page, ($layout === $page) ? null : json_decode((string) pg_page_tree_json($layout), true));
            $wanted = _pg_cf_wanted_fields($widgets, $page, $fields);

            foreach (pg_form_binding_lost($wanted, $fields, $binding) as $id) {
                if (db_q("UPDATE form_fields SET contact_field = ? WHERE id = ? AND (contact_field IS NULL OR contact_field = '')", array($binding, (string) $id))) {
                    $written++;
                }
            }

            // The page's own layout decides for the fields it draws.
            $own = array_column($wanted, 'id', 'id');
            $fields = array_filter($fields, function ($field) use ($own) {
                return !isset($own[(int) $field['id']]);
            });
        }
    }

    return $written;
}
