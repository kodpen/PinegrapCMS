<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The product writer of the content import framework. An item's data (see
 * includes/import/woocommerce.php) is a simple product, written by the
 * product screens' pg_pb_create_product(), or a variable one, written as a
 * variant set by pg_catalog_variant_set_create().
 *
 * - A SKU another product holds is not written again: a simple product is
 *   skipped, a variant left out with a note. A product the undo of an import
 *   put into the Recycle Bin holds nothing: it gives its SKU, its address and
 *   its barcode to the new one and stays in the bin with its history.
 * - Brand goes to the product's brand, a barcode to its barcode when the
 *   site uses barcodes; a cost is not kept: a product's cost is worked out
 *   by Accounting from purchase invoices (erp_product_costs).
 * - Tax, shipping, gift card and back order are the file's own where the
 *   reader says them, else what a new product starts with; a tax class this
 *   site keeps no rate for is a note.
 * - Categories become browse product groups under the mapped group, found by
 *   name under their parent first; attributes and their options are found
 *   by name and made when missing.
 * - Pictures are fetched by the import's media fetch (includes/import/
 *   media.php) when this site has it; a picture that fails is a note.
 * - Undo moves the product to the Recycle Bin, the Catalog Manager's delete,
 *   and with it its variant set's group once no product of it is left, and
 *   a category group this import made once it holds nothing.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_attribute_kinds_write.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_attribute_meanings.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_attribute_several.php');

/**
 * Why the writer will not make a product item, '' when it will: the store
 * is off, the row has an error, the type is not simple or variable, or the
 * SKUs are held by other products (the simple one's, or all variations'), or
 * the set's variations differ by an attribute shoppers cannot choose by.
 * The dry run asks it, and there also of the products the file named before;
 * the writer keeps its own checks for its notes.
 *
 * @param array $item
 * @param array $import
 * @return string
 */
function pg_import_precheck_product($item, $import = array())
{
    $data = (array) ($item['data'] ?? array());

    if (!defined('ECOMMERCE') || (ECOMMERCE !== true)) {
        return lang('The store is turned off on this site.');
    }

    if ((string) ($data['error'] ?? '') !== '') {
        return (string) $data['error'];
    }

    if (!in_array($data['type'] ?? '', array('simple', 'variable'), true)) {
        return lang(array('string' => 'Only simple and variable products are imported; this one is {var:1}.', 'vars' => array((string) ($data['source_type'] ?? ''))));
    }

    if ($data['type'] === 'simple') {
        if (pg_import_check_code_held($import, (string) ($data['sku'] ?? ''))) {
            return lang('A product before it in the file has the same SKU.');
        }

        $holder = pg_import_product_holder((string) ($data['sku'] ?? ''));

        return ($holder !== null) ? pg_import_product_held_text($holder) : '';
    }

    $holders = array();
    $free = array();
    $all = (bool) pg_product_attribute_several_ids();

    foreach ((array) ($data['variants'] ?? array()) as $variant) {
        $holder = pg_import_check_code_held($import, (string) ($variant['sku'] ?? '')) ? array('id' => 0) : pg_import_product_variant_holder($variant);

        if ($holder !== null) {
            $holders[] = $holder;
            continue;
        }

        $free[] = $variant;

        // One that can be written is enough where every attribute is a
        // shopper's choice.
        if (!$all) {
            return '';
        }
    }

    return $free ? pg_import_product_axis_refusal($free) : pg_import_product_set_held_text($holders);
}

/**
 * Why a set cannot be made of these variations: one of the shop's own
 * attributes they differ by is no shopper's choice. '' when it can, and for
 * one variation, which becomes a product without a set.
 *
 * @param array[] $variants
 * @return string
 */
function pg_import_product_axis_refusal($variants)
{
    $axes = array();

    foreach ((count($variants) > 1) ? $variants : array() as $variant) {
        foreach (array_keys((array) ($variant['options'] ?? array())) as $axis) {
            $axes[] = "'" . e(mb_substr(trim((string) $axis), 0, 100)) . "'";
        }
    }

    // The first attribute of a name is the one the writer takes.
    return $axes ? pg_product_attribute_several_axis_refusal(db_values("SELECT MIN(id) FROM product_attributes WHERE name IN (" . implode(', ', array_unique($axes)) . ") GROUP BY name")) : '';
}

/**
 * The product that keeps an item from being written under a SKU, null when
 * none does: pg_product_name_holder() but for a product the undo of an
 * import put into the Recycle Bin, which gives way.
 *
 * @param string $sku
 * @return array|null
 */
function pg_import_product_holder($sku)
{
    $holder = pg_product_name_holder($sku);

    if (($holder === null) || !pg_import_undone_gives_way($holder)) {
        return $holder;
    }

    // Behind it another product may hold the code, as its barcode.
    $other = pg_product_name_holder($sku, (int) $holder['id']);

    return (($other === null) || pg_import_undone_gives_way($other)) ? null : $other;
}

/**
 * The product that keeps a variation from being written, null when none
 * does: the holder of its SKU, or the variant an earlier file made of it
 * while it left an attribute empty (opened_skus,
 * pg_import_woocommerce_opened_skus()), which has its name too.
 *
 * @param array $variant
 * @return array|null
 */
function pg_import_product_variant_holder($variant)
{
    $holder = pg_import_product_holder((string) ($variant['sku'] ?? ''));

    if (($holder !== null) || empty($variant['opened_skus'])) {
        return $holder;
    }

    $sku = (string) db_value("SELECT name FROM products
        WHERE name IN ('" . implode("','", array_map('e', (array) $variant['opened_skus'])) . "')
        AND short_description = '" . e(mb_substr((string) ($variant['name'] ?? ''), 0, 100)) . "' LIMIT 1");

    return ($sku !== '') ? pg_import_product_holder($sku) : null;
}

/**
 * Whether a holder of a SKU lies in the Recycle Bin because an import was
 * undone, and not because somebody deleted it.
 *
 * @param array $holder pg_product_name_holder()
 * @return bool
 */
function pg_import_undone_gives_way($holder)
{
    if ((int) ($holder['recycled'] ?? 0) !== 1) {
        return false;
    }

    $data = json_decode((string) db_value("SELECT item_data FROM recycle_bin
        WHERE item_type = 'product' AND item_id = '" . (int) $holder['id'] . "' ORDER BY id DESC LIMIT 1"), true);

    return is_array($data) && isset($data['import_undone']);
}

/**
 * Marks a Recycle Bin record as made by the undo of an import. Restoring the
 * row deletes the record, and deleting it again by hand writes one without
 * the mark.
 *
 * @param string $item_type 'product' or 'product_group'
 * @param int    $item_id
 * @param int    $import_id
 */
function pg_import_undone_mark($item_type, $item_id, $import_id)
{
    db("UPDATE recycle_bin SET item_data = '" . e(json_encode(array('import_undone' => (int) $import_id))) . "'
        WHERE item_type = '" . e($item_type) . "' AND item_id = '" . (int) $item_id . "'");
}

/**
 * A SKU, name or address with what tells the row of an undone import from
 * the one that took its place, cut to its column. Pure.
 *
 * @param string $text
 * @param int    $id
 * @param int    $length
 * @return string
 */
function pg_import_undone_name($text, $id, $length = 100)
{
    $suffix = '-undone-' . (int) $id;

    return mb_substr((string) $text, 0, $length - strlen($suffix)) . $suffix;
}

/**
 * Takes a SKU, the address and the barcode off the products of an undone
 * import that hold them in the Recycle Bin, right before the new product is
 * written. The rows stay: orders, reviews and stock moves hang on their ids.
 *
 * @param string $sku
 * @param string $barcode the new product's, '' for none
 * @return int the products that gave way
 */
function pg_import_undone_release($sku, $barcode)
{
    $released = 0;

    foreach (array_unique(array_filter(array(trim((string) $sku), trim((string) $barcode)), 'strlen')) as $code) {

        // A product holds a code as its SKU or as its barcode; two rows at most.
        for ($holder = pg_product_name_holder($code), $turn = 0; ($holder !== null) && ($turn < 2); $turn++) {

            $id = (int) $holder['id'];

            if (pg_import_undone_gives_way($holder)) {
                db("DELETE FROM product_barcodes WHERE product_id = '" . $id . "' AND barcode = '" . e($code) . "'");

                if (empty($holder['barcode']) && ($code === trim((string) $sku))) {
                    $before = pg_audit_fetch('products', $id);
                    $address = (string) db_value("SELECT address_name FROM products WHERE id = '" . $id . "'");
                    $address = ($address !== '') ? prepare_catalog_item_address_name(pg_import_undone_name($address, $id, 240), $id, 'product') : '';

                    db("UPDATE products SET name = '" . e(pg_import_undone_name($holder['name'], $id)) . "', address_name = '" . e($address) . "' WHERE id = '" . $id . "'");
                    pg_audit_record('update', 'products', $id, $before);
                    $released++;
                }
            }

            $holder = pg_product_name_holder($code, $id);
        }
    }

    return $released;
}

/**
 * Takes the name and the address off the groups an undone import left in the
 * Recycle Bin, right before a group of the same name is made.
 *
 * @param string $name
 * @param string $short_description
 */
function pg_import_undone_group_release($name, $short_description)
{
    if (!pg_catalog_bin_ready()) {
        return;
    }

    foreach ((array) db_items("SELECT product_groups.id, product_groups.name, product_groups.address_name
        FROM product_groups JOIN recycle_bin ON recycle_bin.item_type = 'product_group' AND recycle_bin.item_id = product_groups.id
        WHERE product_groups.recycled = '1' AND recycle_bin.item_data LIKE '{\"import_undone\"%'
        AND (product_groups.name = '" . e($name) . "' OR product_groups.short_description = '" . e($short_description) . "')
        AND product_groups.name NOT LIKE '%-undone-%'") as $group) {

        $id = (int) $group['id'];
        $address = (string) $group['address_name'];
        $address = ($address !== '') ? prepare_catalog_item_address_name(pg_import_undone_name($address, $id, 240), $id, 'product_group') : '';

        db("UPDATE product_groups SET name = '" . e(pg_import_undone_name($group['name'], $id)) . "', address_name = '" . e($address) . "' WHERE id = '" . $id . "'");
    }
}

/**
 * Why a simple product is skipped for its SKU, and where the product that
 * holds it lies when it is not among the products.
 *
 * @param array $holder pg_import_product_holder()
 * @return string
 */
function pg_import_product_held_text($holder)
{
    $text = lang(array('string' => 'Product {var:1} holds this SKU already.', 'vars' => array((int) $holder['id'])));

    return !empty($holder['recycled'])
        ? $text . ' ' . lang('It is in the Recycle Bin: restore it there, or delete it for good and import the file again.')
        : $text;
}

/**
 * The same for a product none of whose variations can be written.
 *
 * @param array[] $holders one a variation
 * @return string
 */
function pg_import_product_set_held_text($holders)
{
    $text = lang('Other products hold the SKUs of all its variations already.');
    $binned = array_filter($holders, function ($holder) {
        return !empty($holder['recycled']);
    });

    return $binned
        ? $text . ' ' . lang(array('string' => 'Of them, in the Recycle Bin: {var:1}. Restore them there, or delete them for good and import the file again.', 'vars' => array(implode(', ', array_unique(array_map('intval', array_column($binned, 'id')))))))
        : $text;
}

/**
 * Writes one product item.
 *
 * @param array $item
 * @param array $import pg_import_get()
 * @return array{result:string,id:int,reason:string}
 */
function pg_import_write_product($item, $import)
{
    $data = (array) ($item['data'] ?? array());

    if (!defined('ECOMMERCE') || (ECOMMERCE !== true)) {
        return array('result' => 'failed', 'id' => 0, 'reason' => lang('The store is turned off on this site.'));
    }

    if ((string) ($data['error'] ?? '') !== '') {
        return array('result' => 'failed', 'id' => 0, 'reason' => (string) $data['error']);
    }

    if (!in_array($data['type'] ?? '', array('simple', 'variable'), true)) {
        return array('result' => 'skipped', 'id' => 0, 'reason' => lang(array('string' => 'Only simple and variable products are imported; this one is {var:1}.', 'vars' => array((string) ($data['source_type'] ?? '')))));
    }

    if (!function_exists('pg_pb_create_product')) {
        require_once(PG_FUNCTIONS_DIR . '/product_builder.php');
    }

    $data = array_merge($data, pg_import_product_measures($data, (array) ($import['mapping'] ?? array())));
    $notes = array_values((array) ($data['notes'] ?? array()));
    $user_id = (int) ($import['user_id'] ?? 0);
    $variants = array();
    $holders = array();

    foreach ((array) ($data['variants'] ?? array()) as $variant) {
        $holder = pg_import_product_variant_holder($variant);

        if ($holder !== null) {
            $holders[] = $holder;
            $notes[] = lang(array('string' => 'Variation {var:1} is left out: product {var:2} holds its SKU already.', 'vars' => array($variant['name'], (int) $holder['id'])))
                . (!empty($holder['recycled']) ? ' ' . lang('That product is in the Recycle Bin.') : '');
            continue;
        }

        $variants[] = pg_import_product_variant_measures($variant, $data, (array) ($import['mapping'] ?? array()));
    }

    if ($data['type'] === 'simple') {
        $holder = pg_import_product_holder($data['sku']);

        if ($holder !== null) {
            return array('result' => 'skipped', 'id' => 0, 'reason' => pg_import_product_held_text($holder));
        }
    } elseif (!$variants) {
        return array('result' => 'skipped', 'id' => 0, 'reason' => pg_import_product_set_held_text($holders));
    }

    $related = pg_import_related_ids($import);
    $mapped = (int) ($import['mapping']['product_group'] ?? 0);
    $group_ids = array();

    // A set is one product group and stands under one other: only that one is
    // looked for or made, and the rest of its categories are named.
    $paths = (count($variants) > 1)
        ? pg_import_product_set_category((array) ($data['categories'] ?? array()), $notes)
        : (array) ($data['categories'] ?? array());

    foreach ($paths as $path) {
        $group_ids[] = pg_import_product_category($path, $mapped, $user_id, $notes);
    }

    $group_ids = array_values(array_unique(array_filter($group_ids)));

    $images = pg_import_product_images($import, $related, (array) ($data['images'] ?? array()), $notes);

    // One variation left is one product, named as its parent.
    if (($data['type'] === 'variable') && (count($variants) === 1)) {
        $only = $variants[0];
        $data = array_merge($data, array('sku' => $only['sku'], 'price' => $only['price'], 'compare_at' => $only['compare_at'], 'stock' => $only['stock'], 'barcode' => (string) ($only['barcode'] ?? ''),
            'weight' => $only['weight'], 'length' => $only['length'], 'width' => $only['width'], 'height' => $only['height']),
            array_intersect_key($only, array_flip(array('taxable', 'tax_class', 'shippable', 'backorder'))));
        $images = array_merge(pg_import_product_images($import, $related, $only['images'], $notes), $images);
        $variants = array();
    }

    $kept = pg_product_tax_class_drawn() ? array('reduced', 'zero') : array();
    $notes = array_merge($notes, pg_import_product_kind_notes($data, $variants, $kept, defined('ECOMMERCE_GIFT_CARD') && ECOMMERCE_GIFT_CARD));

    foreach ($variants as $index => $variant) {
        $variants[$index]['tax_class'] = pg_import_product_tax_class($variant, $kept);
    }

    $data['tax_class'] = pg_import_product_tax_class($data, $kept);

    if (!$variants) {
        // Without a price the old shop shows a product and does not sell it;
        // on sale here it would be ordered for nothing.
        if (($data['price'] === null) && !empty($data['enabled'])) {
            $data['enabled'] = false;
            $notes[] = lang('It has no price in the file, so the old shop did not sell it. It came in switched off: enter its Unit Price, then switch on Enabled.');
        }

        $row = pg_import_product_row($data, $user_id);
        $row['full_description'] = pg_import_product_html($import, $related, (string) $data['description'], $notes);
        $row['details'] = pg_import_product_html($import, $related, (string) $data['details'], $notes);
        $released = pg_import_undone_release($data['sku'], (string) ($data['barcode'] ?? ''));

        $id = (int) pg_pb_create_product($row, array(
            'images'       => $images,
            'group_ids'    => $group_ids ?: (($mapped > 0) ? array($mapped) : array()),
            'attributes'   => array(),
            'submit_form'  => array(),
            'price_source' => 'import',
        ));

        if ($id <= 0) {
            return array('result' => 'failed', 'id' => 0, 'reason' => lang('The product could not be created.'));
        }

        pg_audit_brought('products', array($id));
        pg_import_product_compare_at($id, $data['compare_at']);
        pg_import_product_barcode($id, (string) ($data['barcode'] ?? ''), $notes);

        return array('result' => 'made', 'id' => $id, 'reason' => implode(' ', $notes), 'counted' => trim(str_repeat('undone_gave_way ', $released)));
    }

    $pairs = array();
    $open = array();
    $pictures = array();

    foreach ($variants as $index => $variant) {
        $pairs[$index] = array();

        foreach ($variant['options'] as $axis => $value) {
            $pairs[$index][] = pg_import_product_option($axis, $value, $user_id, $open);
        }

        // Variants of one row of the file have its pictures: asked for once,
        // and named once when they cannot be fetched.
        $urls = implode("\n", (array) $variant['images']);

        if (!isset($pictures[$urls])) {
            $pictures[$urls] = pg_import_product_images($import, $related, $variant['images'], $notes);
        }

        $variants[$index]['images'] = $pictures[$urls];
    }

    if ($open) {
        $notes[] = lang(array('string' => 'These options are not sent to Google until their value is chosen on Edit Product Attribute: {var:1}.', 'vars' => array(implode(', ', $open))));
    }

    $set = pg_import_product_variant_set($data, $variants, $pairs, $group_ids ? $group_ids[0] : $mapped, $images, $user_id);
    $set['zone_ids'] = pg_pb_new_product_zone_ids();
    $set['full_description'] = pg_import_product_html($import, $related, (string) $data['description'], $notes);
    $set['details'] = pg_import_product_html($import, $related, (string) $data['details'], $notes);

    $released = 0;
    pg_import_undone_group_release($set['name'], $set['short_description']);

    foreach ($variants as $variant) {
        $released += pg_import_undone_release($variant['sku'], (string) ($variant['barcode'] ?? ''));
    }

    $created = pg_catalog_variant_set_create($set, $user_id, array('submit_form' => array(), 'barcode_auto' => false, 'price_source' => 'import'));

    // Told also of a set made in part, which keeps what it made.
    pg_audit_brought('product_groups', array($created['group_id'] ?? 0));
    pg_audit_brought('products', (array) ($created['product_ids'] ?? array()));

    if (!empty($created['errors']) || !$created['product_ids']) {
        return array('result' => 'failed', 'id' => 0, 'reason' => (string) ($created['errors'][0]['message'] ?? lang('The product group could not be created.')));
    }

    if ($created['parent_note'] !== '') {
        $notes[] = $created['parent_note'];
    }

    foreach ($created['product_ids'] as $index => $product_id) {
        pg_import_product_compare_at($product_id, $variants[$index]['compare_at']);
        pg_import_product_barcode($product_id, (string) ($variants[$index]['barcode'] ?? ''), $notes);

        // A variation switched off in the shop stays off.
        if (empty($variants[$index]['enabled']) && !empty($data['enabled'])) {
            db("UPDATE products SET enabled = '0' WHERE id = '" . (int) $product_id . "'");
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/tag_cloud_products.php');
            pg_tag_cloud_follow_products($product_id);
        }

        // The framework lists the first product; the others are listed here,
        // so undo reaches every product of the set.
        if ($index > 0) {
            db("INSERT IGNORE INTO import_items SET
                import_id = '" . (int) $import['id'] . "',
                kind = 'product',
                item_id = '" . (int) $product_id . "',
                source_key = '" . e(mb_substr($variants[$index]['source_key'], 0, 191)) . "'");
        }
    }

    return array('result' => 'made', 'id' => (int) $created['product_ids'][0], 'reason' => implode(' ', $notes), 'counted' => trim(str_repeat('undone_gave_way ', $released)));
}

/**
 * The weight and sizes of a product item or of one of its variations in the
 * pounds and inches products keeps: the reader's own when it knew the file's
 * unit, else the figure the file wrote (weight_figure, length_figure, ...)
 * in the unit the import's plan step asked. An import started before the
 * step asked for a unit has none: its weight is in pounds, its sizes are
 * left out. '' for none. Pure.
 *
 * @param array $data    the item's data, or one of its variants
 * @param array $mapping the import's mapping
 * @return array<string,string> weight, length, width, height
 */
function pg_import_product_measures($data, $mapping)
{
    $measures = array();

    foreach (array('weight' => 'weight_unit', 'length' => 'dimension_unit', 'width' => 'dimension_unit', 'height' => 'dimension_unit') as $field => $asked) {
        $measures[$field] = (string) ($data[$field] ?? '');

        if ($measures[$field] === '') {
            $unit = (string) ($mapping[$asked] ?? '');
            $measures[$field] = pg_import_measure($data[$field . '_figure'] ?? '', (($unit === '') && ($field === 'weight')) ? 'lb' : $unit, $field);
        }
    }

    return $measures;
}

/**
 * A variation with the weight and sizes it is written with: its own, and the
 * product's for one it leaves empty. Pure.
 *
 * @param array $variant
 * @param array $data    the item's data, pg_import_product_measures() among its keys
 * @param array $mapping the import's mapping
 * @return array
 */
function pg_import_product_variant_measures($variant, $data, $mapping)
{
    foreach (pg_import_product_measures($variant, $mapping) as $field => $own) {
        $variant[$field] = ($own !== '') ? $own : (string) ($data[$field] ?? '');
    }

    return $variant;
}

/**
 * The weight and size columns of an item or a variation as they are
 * written, 0 for none. Pure but for the decimal cell reader of the product
 * import.
 *
 * @param array $data pg_import_product_measures() among its keys
 * @return array<string,string|int>
 */
function pg_import_product_measure_cells($data)
{
    $cells = array();

    foreach (array('weight', 'length', 'width', 'height') as $field) {
        $cells[$field] = ((string) ($data[$field] ?? '') !== '') ? pg_products_import_decimal_cell($field, (string) $data[$field]) : 0;
    }

    return $cells;
}

/**
 * The product columns of a simple product item, the starting row the
 * Workspace and the external API write, then the item's own. Pure but for
 * the decimal cell reader of the product import.
 *
 * @param array $data
 * @param int   $user_id
 * @return array
 */
function pg_import_product_row($data, $user_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/new_product_defaults.php');

    $tracked = ($data['stock'] !== null);
    $measures = pg_import_product_measure_cells($data);

    $row = array(
        'name' => (string) $data['sku'], 'short_description' => mb_substr((string) $data['name'], 0, 100),
        'enabled' => !empty($data['enabled']) ? '1' : '0', 'price' => (int) $data['price'],
        'brand' => mb_substr(trim((string) ($data['brand'] ?? '')), 0, 100), 'keywords' => (string) $data['keywords'],
        'weight' => $measures['weight'], 'length' => $measures['length'], 'width' => $measures['width'], 'height' => $measures['height'],
        'inventory' => $tracked ? '1' : '0', 'inventory_quantity' => $tracked ? (int) $data['stock'] : 0,
    );

    foreach (array('title' => 255, 'meta_description' => 255) as $column => $length) {
        $row[$column] = mb_substr(trim(strip_tags((string) ($data[$column] ?? ''))), 0, $length);
    }

    $gift_card = !empty($data['gift_card']);

    if ($gift_card) {
        $defaults = pg_new_product_defaults(true);
        $row['gift_card'] = '1';
        $row['taxable'] = $defaults['taxable'] ? '1' : '0';
        $row['shippable'] = $defaults['shippable'] ? '1' : '0';
    }

    return array_merge(pg_new_product_row($user_id), $row, pg_import_product_kind_cells($data));
}

/**
 * The columns an item or one of its variations says for itself: taxable,
 * shippable and backorder (true or false in the item; left out or null when
 * the file does not say), a tax class kept here and a product sold once an
 * order. Pure.
 *
 * @param array $data
 * @return array<string,string>
 */
function pg_import_product_kind_cells($data)
{
    $cells = array();

    foreach (array('taxable', 'shippable', 'backorder') as $column) {
        if (isset($data[$column])) {
            $cells[$column] = $data[$column] ? '1' : '0';
        }
    }

    if (in_array($data['tax_class'] ?? '', array('reduced', 'zero'), true)) {
        $cells['tax_class'] = $data['tax_class'];
    }

    // Counted for one order, as the old shop did.
    if (!empty($data['one_per_order'])) {
        $cells['maximum_quantity'] = '1';
    }

    return $cells;
}

/**
 * The rate class (products.tax_class) of an item's tax class as the old shop
 * names it, '' for one this site does not keep: WooCommerce's own two extra
 * classes are reduced-rate and zero-rate. Pure.
 *
 * @param array    $data
 * @param string[] $kept the classes this site keeps, none while it has no Rate Class field
 * @return string
 */
function pg_import_product_tax_class($data, $kept)
{
    $class = preg_replace('/-rate$/', '', str_replace(' ', '-', mb_strtolower(trim((string) ($data['tax_class'] ?? '')))));

    return in_array($class, $kept, true) ? $class : '';
}

/**
 * What the report says of a product's tax class and gift card. Pure.
 *
 * @param array    $data
 * @param array[]  $variants      the variations written, none for a simple product
 * @param string[] $kept          pg_import_product_tax_class()
 * @param bool     $gift_cards_on Gift Cards are on in Site Settings
 * @return string[]
 */
function pg_import_product_kind_notes($data, $variants, $kept, $gift_cards_on)
{
    $notes = array();
    $lost = array();

    foreach ($variants ?: array($data) as $row) {
        $class = trim((string) ($row['tax_class'] ?? ''));

        if (($class !== '') && (($row['taxable'] ?? true) !== false) && (pg_import_product_tax_class($row, $kept) === '')) {
            $lost[$class] = $class;
        }
    }

    if ($lost) {
        $notes[] = lang(array('string' => 'Its tax class or tax code ({var:1}) is not carried over: check Tax Rate (%) on the product.', 'vars' => array(implode(', ', $lost))));
    }

    if (!empty($data['gift_card']) && !$gift_cards_on) {
        $notes[] = lang('It is a gift card, and gift cards are turned off in Site Settings: turn them on before it is sold.');
    }

    return $notes;
}

/**
 * The input of pg_catalog_variant_set_create() for a variable product
 * item. Pure but for the decimal cell reader.
 *
 * @param array $data      the item's data
 * @param array $variants  the variations written
 * @param array $pairs     per variation, its attribute_id / option_id pairs
 * @param int   $parent_id the group the set goes under, 0 for the top
 * @param array $images    the stored pictures of the parent
 * @param int   $user_id
 * @return array
 */
function pg_import_product_variant_set($data, $variants, $pairs, $parent_id, $images, $user_id)
{
    $common = pg_import_product_row($data, $user_id);
    $common_title = $common['title'];
    $common_description = $common['meta_description'];

    foreach (array('name', 'short_description', 'price', 'inventory', 'inventory_quantity', 'gtin', 'full_description', 'details', 'title', 'meta_description') as $own) {
        unset($common[$own]);
    }

    $rows = array();
    $axes = array();
    $base = null;

    foreach ($variants as $index => $variant) {
        $tracked = ($variant['stock'] !== null);
        $rows[] = array(
            'name'               => (string) $variant['sku'],
            'short_description'  => mb_substr((string) $variant['name'], 0, 100),
            'price'              => (int) $variant['price'],
            'price_manual'       => true,
            'inventory'          => $tracked ? '1' : '0',
            'inventory_quantity' => $tracked ? (int) $variant['stock'] : 0,
            'images'             => (array) $variant['images'],
            'attributes'         => $pairs[$index],
            'recurring'          => array(),
            'gtin'               => '',
            'barcode'            => '',
        ) + pg_import_product_measure_cells($variant) + pg_import_product_kind_cells($variant);

        foreach ($pairs[$index] as $pair) {
            $axes[$pair['attribute_id']] = array('id' => $pair['attribute_id'], 'default_option_id' => 0);
        }

        $base = ($base === null) ? (int) $variant['price'] : min($base, (int) $variant['price']);
    }

    return array(
        'name'              => (string) $data['sku'],
        'short_description' => mb_substr((string) $data['name'], 0, 100),
        'full_description'  => '',
        'details'           => '',
        'parent_id'         => (int) $parent_id,
        'enabled'           => !empty($data['enabled']),
        'keywords'          => (string) $data['keywords'],
        'images'            => array_values($images),
        'title'             => $common_title,
        'meta_description'  => $common_description,
        'attribute_meta'    => array_values($axes),
        'common'            => $common,
        'zone_ids'          => array(),
        'price_base'        => (int) $base,
        'price_rules'       => null,
        'variants'          => $rows,
    );
}

/**
 * A description as the product stores it: its pictures fetched when this
 * site has the import's media fetch, then cleaned as the panel's editor
 * content is.
 *
 * @param array    $import
 * @param int[]    $related
 * @param string   $html
 * @param string[] $notes   grows by a note on the pictures that stay at their old address
 * @return string
 */
function pg_import_product_html($import, $related, $html, &$notes)
{
    if (trim($html) === '') {
        return '';
    }

    if (pg_import_product_media() && function_exists('pg_import_media_localize')) {
        $local = pg_import_media_localize($import, $related, $html);

        if (is_array($local)) {
            $html = (string) ($local['html'] ?? $html);
            $notes = array_merge($notes, array_filter(array(pg_import_media_notes_line((array) ($local['notes'] ?? array())))));
        }
    }

    return prepare_rich_text_editor_content_for_input(pg_sanitize_rich_text($html, 'staff'));
}

/**
 * The stored names of an item's pictures, in order; a picture that cannot
 * be fetched is a note.
 *
 * @param array    $import
 * @param int[]    $related
 * @param string[] $urls
 * @param string[] $notes
 * @return string[]
 */
function pg_import_product_images($import, $related, $urls, &$notes)
{
    if (!$urls) {
        return array();
    }

    if (!pg_import_product_media()) {
        $notes[] = lang('The pictures were not fetched: this site cannot fetch import media yet.');

        return array();
    }

    $names = array();

    foreach ($urls as $url) {
        // By name: the media fetch comes with its own file, which a site may not have yet.
        $stored = call_user_func('pg_import_media_fetch', $import, $related, $url, array('images_only' => true));

        if (!empty($stored['ok'])) {
            $names[] = (string) $stored['name'];
        } else {
            $notes[] = lang(array('string' => 'The picture {var:1} was not fetched: {var:2}', 'vars' => array($url, (string) ($stored['reason'] ?? ''))));
        }
    }

    return array_values(array_unique($names));
}

// Whether this site has the import's media fetch.
function pg_import_product_media()
{
    $file = PG_FUNCTIONS_DIR . '/includes/import/media.php';

    if (!function_exists('pg_import_media_fetch') && is_file($file)) {
        require_once($file);
    }

    return function_exists('pg_import_media_fetch');
}

/**
 * The one category a variant set goes into: the first the file names that no
 * other of them lies under, as an old shop files a product in "Clothing" and
 * in "Clothing > Tees" alike. Pure but for lang().
 *
 * @param array[]  $paths each category as its path from the top
 * @param string[] $notes grows by the categories left out, an upper one of the
 *                        chosen aside: the set is found there too
 * @return array[] that path alone, none for a product without a category
 */
function pg_import_product_set_category($paths, &$notes)
{
    $under = function ($path, $upper) {
        return (count($path) > count($upper)) && (array_slice($path, 0, count($upper)) === $upper);
    };

    $paths = array_values(array_unique($paths, SORT_REGULAR));
    $ends = array_values(array_filter($paths, function ($path) use ($paths, $under) {
        foreach ($paths as $other) {
            if ($under($other, $path)) {
                return false;
            }
        }

        return true;
    }));

    if (count($ends) > 1) {
        $named = array_map(function ($path) {
            return implode(' > ', $path);
        }, $ends);
        $notes[] = lang(array('string' => 'A product with variations stands in one product group: it is in {var:1}, and not in {var:2}.', 'vars' => array($named[0], implode(', ', array_slice($named, 1)))));
    }

    return array_slice($ends, 0, 1);
}

/**
 * The product group of a category path, each step found by its name under
 * the one above (the mapped group, else the top) or made there. A mapped
 * group that is gone or in the Recycle Bin by now is not used: the path
 * starts at the top, which is a note.
 *
 * @param string[] $path
 * @param int      $mapped
 * @param int      $user_id
 * @param string[] $notes   grows by that note, once an item
 * @return int
 */
function pg_import_product_category($path, $mapped, $user_id, &$notes)
{
    $open = pg_catalog_open_parent(($mapped > 0) ? $mapped : pg_catalog_group_top_id());
    $parent = $open['id'];

    if ($open['reason'] !== '') {
        $note = lang(array('string' => 'The group chosen for this import is gone or in the Recycle Bin: the categories are under {var:1}.', 'vars' => array((string) $open['live'][$parent]['name'])));

        if (!in_array($note, $notes, true)) {
            $notes[] = $note;
        }
    }

    foreach ($path as $name) {
        $name = mb_substr(trim((string) $name), 0, 100);
        $found = (int) db_value("SELECT id FROM product_groups
            WHERE parent_id = '" . (int) $parent . "' AND display_type <> 'select'
            AND ((short_description = '" . e($name) . "') OR (name = '" . e($name) . "'))" . pg_catalog_bin_live_sql('product_groups') . "
            ORDER BY id LIMIT 1");

        if ($found <= 0) {
            pg_import_undone_group_release($name, $name);
            $found = (int) pg_catalog_group_create(array(
                'name'              => get_unique_name(array('name' => $name, 'type' => 'product_group')),
                'enabled'           => '1',
                'parent_id'         => $parent,
                'short_description' => $name,
            ), $user_id);
            pg_audit_brought('product_groups', array($found));
        }

        if ($found <= 0) {
            return 0;
        }

        $parent = $found;
    }

    return $parent;
}

/**
 * The attribute_id / option_id pair of an axis and its value, the attribute
 * and the option found by name or made. An attribute made here gets the
 * meaning its name says; one the shop has is not changed.
 *
 * @param string $axis
 * @param string $value
 * @param int    $user_id
 * @param array  $open the labels of the options made that are tied to none of
 *                     their meaning's fixed values, added to
 * @return array{attribute_id:int,option_id:int}
 */
function pg_import_product_option($axis, $value, $user_id, &$open = array())
{
    $axis = mb_substr(trim((string) $axis), 0, 100);
    $value = mb_substr(trim((string) $value), 0, 100);

    $made = false;
    $attribute_id = (int) db_value("SELECT id FROM product_attributes WHERE name = '" . e($axis) . "' ORDER BY id LIMIT 1");

    if ($attribute_id <= 0) {
        db("INSERT INTO product_attributes (name, label, created_user_id, created_timestamp, last_modified_user_id, last_modified_timestamp)
            VALUES ('" . e($axis) . "', '" . e($axis) . "', '" . (int) $user_id . "', UNIX_TIMESTAMP(), '" . (int) $user_id . "', UNIX_TIMESTAMP())");
        $attribute_id = (int) mysqli_insert_id(db::$con);
        $made = true;
        $meaning = pg_product_meaning_of_name($axis);

        if (($attribute_id > 0) && ($meaning !== '') && pg_product_attribute_kinds_ready()) {
            pg_product_attribute_settings_save($attribute_id, array('meaning' => $meaning));
        }
    }

    $option_id = (int) db_value("SELECT id FROM product_attribute_options
        WHERE product_attribute_id = '" . $attribute_id . "' AND label = '" . e($value) . "' ORDER BY id LIMIT 1");
    $setting = pg_product_attribute_setting($attribute_id);
    $kind = $setting['kind'];

    $no_value = 0;

    // "1.5" of the source is the shop's "1,5". A "yes" is the one option of a
    // yes or no attribute; a "no" has to be told from it as a choice, so it is
    // the option that says no value, which no filter and no text counts.
    if (($option_id <= 0) && in_array($kind, array(PG_ATTRIBUTE_KIND_NUMBER, PG_ATTRIBUTE_KIND_YESNO), true)) {
        $options = (array) db_items("SELECT id, label, amount, no_value FROM product_attribute_options
            WHERE product_attribute_id = '" . $attribute_id . "' ORDER BY sort_order, id");
        $word = mb_strtolower($value);

        if ($kind === PG_ATTRIBUTE_KIND_NUMBER) {
            $option_id = pg_product_attribute_number_option($value, $options);
        } elseif (in_array($word, array('no', 'false', '0', 'n', mb_strtolower(lang('No'))), true)) {
            $no_value = 1;
            $option_id = (int) (array_column($options, 'id', 'no_value')[1] ?? 0);
        } elseif (in_array($word, array('yes', 'true', '1', 'y', mb_strtolower(lang('Yes'))), true)) {
            $option_id = (int) (array_column($options, 'id', 'no_value')[0] ?? 0);
        }
    }

    if ($option_id <= 0) {
        $sort_order = 1 + (int) db_value("SELECT MAX(sort_order) FROM product_attribute_options WHERE product_attribute_id = '" . $attribute_id . "'");
        db("INSERT INTO product_attribute_options (product_attribute_id, label, no_value, sort_order)
            VALUES ('" . $attribute_id . "', '" . e($value) . "', '" . $no_value . "', '" . $sort_order . "')");
        $option_id = (int) mysqli_insert_id(db::$con);

        pg_import_product_option_told($attribute_id, $value, $made);

        // A label the attribute's kind does not read is kept as the source
        // has it: the option is drawn by its label.
        pg_product_attribute_option_fields_write($option_id, array('label' => $value), $kind);

        if (pg_product_attribute_meaning_value_ready()) {
            $open = array_merge($open, array_column(pg_product_attribute_meaning_open($setting['meaning'], array(array('label' => $value))), 'label'));
        }
    }

    return array('attribute_id' => $attribute_id, 'option_id' => $option_id);
}

/**
 * A line of the audit trail for an attribute the import made or gave an
 * option to: one for each attribute in a request, however many options come
 * with it, as each marks the options as a whole.
 *
 * @param int    $attribute_id
 * @param string $label the option added
 * @param bool   $made  the attribute was made for it
 * @return void
 */
function pg_import_product_option_told($attribute_id, $label, $made)
{
    static $told = array();

    if (isset($told[$attribute_id])) {
        return;
    }

    $told[$attribute_id] = true;

    if ($made) {
        pg_audit_brought('product_attributes', array($attribute_id));
        return;
    }

    $was = pg_audit_as_brought(true);
    pg_audit('update', 'product_attribute', $attribute_id, array(), array('options' => array($label)), pg_audit_label_of('product_attributes', pg_audit_fetch('product_attributes', $attribute_id)));
    pg_audit_as_brought($was);
}

/**
 * The barcode of a made product. An EAN or UPC is the product's GTIN, which
 * the product feeds and the product page's structured data read. A site that
 * uses barcodes keeps it also where the product screen does
 * (product_barcodes); a code that does not fit the site's barcode type or
 * another product holds is a note.
 *
 * @param int      $product_id
 * @param string   $barcode
 * @param string[] $notes
 */
function pg_import_product_barcode($product_id, $barcode, &$notes)
{
    $barcode = trim((string) $barcode);

    if ($barcode === '') {
        return;
    }

    $gtin = pg_product_feed_gtin($barcode);

    if ($gtin !== '') {
        db("UPDATE products SET gtin = '" . e($gtin) . "' WHERE id = '" . (int) $product_id . "'");
    }

    if (!defined('BARCODE_ENABLED') || !BARCODE_ENABLED) {
        return;
    }

    // Code 128 would take the text of a number whose digits are lost.
    if (pg_sheet_shortened_number($barcode)) {
        $notes[] = pg_sheet_shortened_number_problem('barcode', $barcode);
        return;
    }

    if (pg_assign_product_barcode((int) $product_id, $barcode) === '') {
        $notes[] = lang(array('string' => 'The barcode {var:1} was not kept: it does not fit this site\'s barcode type or another product holds it.', 'vars' => array($barcode)));
    }
}

// The compare-at price of a made product, when the site has the column.
function pg_import_product_compare_at($product_id, $cents)
{
    if (($cents === null) || !function_exists('pg_compare_at_price_ready') || !pg_compare_at_price_ready()) {
        return;
    }

    $value = pg_compare_at_price_value((int) $cents);

    if (is_int($value)) {
        db("UPDATE products SET compare_at_price = '" . $value . "' WHERE id = '" . (int) $product_id . "'");
    }
}

/**
 * Undo of one made product: into the Recycle Bin, then its variant set's
 * group when no live product is left in it, and a category group this
 * import's person made since the import started when it holds nothing. What
 * goes into the bin is marked, so the same item of a later import takes its
 * place (pg_import_undone_gives_way()).
 *
 * @param int $item_id
 * @return array|null binned: true, or kept and why for a product that stays
 *                    on sale as part of a bundle; null when it was gone or in
 *                    the bin before
 */
function pg_import_unwrite_product($item_id)
{
    $item_id = (int) $item_id;

    if (!pg_catalog_bin_ready()) {
        return null;
    }

    $import = db_item("SELECT imports.id, imports.user_id, imports.started_at FROM import_items
        JOIN imports ON imports.id = import_items.import_id
        WHERE import_items.kind = 'product' AND import_items.item_id = '" . $item_id . "'
        ORDER BY import_items.id DESC LIMIT 1");
    $user_id = (int) ($import['user_id'] ?? 0);
    $groups = (array) db_items("SELECT product_groups.id, product_groups.parent_id, product_groups.display_type, product_groups.user, product_groups.timestamp
        FROM products_groups_xref JOIN product_groups ON product_groups.id = products_groups_xref.product_group
        WHERE products_groups_xref.product = '" . $item_id . "'");

    $answer = null;

    if (pg_catalog_bin_product($item_id, $user_id) !== false) {
        pg_import_undone_mark('product', $item_id, (int) ($import['id'] ?? 0));
        $answer = array('binned' => true);
    } elseif (pg_bundle_is_component($item_id)) {
        $answer = array('kept' => (string) db_value("SELECT short_description FROM products WHERE id = '" . $item_id . "'"), 'why' => lang('It is part of a bundle, so it stays.'));
    }

    while ($groups) {
        $group = array_shift($groups);
        $made = ((int) $group['user'] === $user_id) && is_array($import) && ((int) $group['timestamp'] >= (int) $import['started_at']);

        if (($group['display_type'] !== 'select') && !$made) {
            continue;
        }

        $products = (int) db_value("SELECT COUNT(*) FROM products_groups_xref
            JOIN products ON products.id = products_groups_xref.product
            WHERE products_groups_xref.product_group = '" . (int) $group['id'] . "'" . pg_catalog_bin_live_sql('products'));
        $children = (int) db_value("SELECT COUNT(*) FROM product_groups WHERE parent_id = '" . (int) $group['id'] . "'" . pg_catalog_bin_live_sql('product_groups'));

        if (($products === 0) && ($children === 0) && (pg_catalog_bin_group((int) $group['id'], $user_id) !== false)) {
            pg_import_undone_mark('product_group', (int) $group['id'], (int) ($import['id'] ?? 0));

            // A category made for this group alone may now be empty too.
            $parent = db_item("SELECT id, parent_id, display_type, user, timestamp FROM product_groups WHERE id = '" . (int) $group['parent_id'] . "'");

            if (is_array($parent)) {
                $groups[] = $parent;
            }
        }
    }

    return $answer;
}
