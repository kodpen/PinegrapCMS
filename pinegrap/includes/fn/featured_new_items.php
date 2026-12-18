<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Edit Featured & New Items: what its save writes.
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
 * The new_date a New on Date box is stored as: the box converted to
 * YYYY-MM-DD, or the zero date when it is empty. The column is DATE NOT NULL
 * DEFAULT '0000-00-00', and strict mode refuses '' ("Incorrect date value"),
 * so a save of an item without a New on Date failed. Checked with
 * validate_date() before. Pure but for DATE_FORMAT.
 *
 * @param mixed $value the posted box
 * @return string
 */
function pg_featured_new_date_value($value)
{
    $value = trim((string) $value);

    if ($value === '') {
        return '0000-00-00';
    }

    return (string) prepare_form_data_for_input($value, 'date');
}

/**
 * The names of the select-type product groups of Edit Featured & New Items
 * that hold a product as one of their choices, in list order, each once.
 * Such a product has no row of its own (the list walks browse groups only
 * and a catalog page lists the select group, not its choices), so the
 * product field names these groups to feature instead of saying the product
 * is in no group. The root group is left out. Pure.
 *
 * @param array $items     get_items_that_can_be_featured_and_new()
 * @param mixed $group_ids the product's product_group ids (products_groups_xref)
 * @return string[]
 */
function pg_featured_new_product_choice_groups($items, $group_ids)
{
    $wanted = array();

    foreach ((array) $group_ids as $group_id) {
        if (is_scalar($group_id) && (int) $group_id > 0) {
            $wanted[(int) $group_id] = true;
        }
    }

    $names = array();

    foreach ((array) $items as $item) {
        if (
            !is_array($item)
            || (($item['type'] ?? '') !== 'product group')
            || (($item['display_type'] ?? '') !== 'select')
            || ((int) ($item['parent_product_group_id'] ?? 0) === 0)
            || !isset($wanted[(int) ($item['id'] ?? 0)])
        ) {
            continue;
        }

        $names[] = (string) ($item['name'] ?? '');
        unset($wanted[(int) $item['id']]);
    }

    return $names;
}
