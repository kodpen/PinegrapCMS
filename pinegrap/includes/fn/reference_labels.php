<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The names of stored product and page answers, read by the ids they hold.
 * A pick list offers the newest 500 (pg_coll_product_options(),
 * pg_coll_page_options()); a stored answer may be older than those.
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
 * The names of the products or pages $ids name, as the pick list of that
 * kind labels them: what it would not offer the visitor is null (a disabled
 * or binned product; a page of an archived or binned folder, or one
 * check_view_access() refuses), and a name two of them share has the id
 * after it (pg_coll_pick_options()). All ids are read together and kept for
 * the request, so a caller with a list hands it over whole.
 *
 * @param string $kind 'product' or 'page'
 * @param array  $ids  ids as stored; what is no id is null
 * @return array id as given => name or null
 */
function pg_reference_labels($kind, $ids)
{
    static $known = array();

    $kind = (string) $kind;
    $ask = array();
    $out = array();

    foreach ((array) $ids as $id) {
        $id = is_scalar($id) ? (string) $id : '';
        $out[$id] = null;

        if (preg_match('/^[1-9][0-9]{0,9}$/', $id) && !isset($known[$kind][$id])) {
            $ask[$id] = $id;
        }
    }

    foreach (array_chunk($ask, 500) as $some) {
        $labels = pg_reference_labels_read($kind, $some);

        foreach ($some as $id) {
            $known[$kind][$id] = array('label' => isset($labels[$id]) ? (string) $labels[$id] : null);
        }
    }

    foreach ($out as $id => $label) {
        if (isset($known[$kind][$id])) {
            $out[$id] = $known[$kind][$id]['label'];
        }
    }

    return $out;
}

/**
 * The names a list of stored answers needs, read in one go before each
 * answer is named on its own (pg_sw_feed_reference_label()). A reference to
 * another form's record is read by its code there, not here.
 *
 * @param array $spec    array('kind', ...) of the field (pg_coll_field_kinds())
 * @param array $answers the stored answers, each one id or several
 */
function pg_reference_labels_prepare($spec, $answers)
{
    $kind = isset($spec['kind']) ? (string) $spec['kind'] : '';

    if (($kind !== 'product') && ($kind !== 'page')) {
        return;
    }

    $ids = array();

    foreach ((array) $answers as $answer) {
        foreach (pg_coll_ref_codes($answer) as $id) {
            $ids[$id] = (string) $id;
        }
    }

    pg_reference_labels($kind, $ids);
}

/**
 * Reads the names for pg_reference_labels(): the rows $ids name, then the
 * others of the same names, so a shared one is told apart.
 *
 * @param string $kind 'product' or 'page'
 * @param array  $ids  digits only
 * @return array id => name, only what the visitor may be told
 */
function pg_reference_labels_read($kind, $ids)
{
    $visible = null;

    if ($kind === 'product') {
        $id = 'products.id';
        $label = "COALESCE(NULLIF(products.short_description, ''), products.name)";
        $sql = "SELECT products.id, $label AS label
            FROM products
            WHERE products.enabled = '1'" . (pg_schema_has('products', 'recycled') ? " AND products.recycled = '0'" : '');
    } elseif ($kind === 'page') {
        $id = 'page.page_id';
        $label = 'page.page_name';
        $sql = "SELECT page.page_id AS id, page.page_name AS label, page.page_folder AS folder
            FROM page
            INNER JOIN folder ON folder.folder_id = page.page_folder
            WHERE folder.folder_archived = '0'" . pg_designer_not_binned_sql('page.page_folder');
        $visible = function ($row) {
            return check_view_access((int) $row['folder']);
        };
    } else {
        return array();
    }

    $rows = (array) db_items("$sql AND $id IN (" . implode(', ', array_map('strval', $ids)) . ')');
    $names = array();

    foreach ($rows as $row) {
        if (trim((string) $row['label']) !== '') {
            $names[(string) $row['label']] = "'" . e((string) $row['label']) . "'";
        }
    }

    if ($names) {
        $rows = array_merge($rows, (array) db_items("$sql AND $label IN (" . implode(', ', $names) . ')'));
    }

    return array_intersect_key(pg_coll_pick_options($rows, $visible), array_flip($ids));
}
