<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The line the Workspace shows where a product is on sale, or is about to
 * be put on sale, without a picture of its own: under a proposed change, a
 * bulk change and a new product, and over a product's fields in the record
 * drawer. It never refuses and asks nothing before Apply. What counts as a
 * picture is product_own_picture.php's.
 *
 * A line is text, url and link (the words of the link); url and link are ''
 * while there is no screen to send the person to.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_own_picture.php');

/**
 * What is said of a new product put on sale: it has no screen yet.
 *
 * @return string
 */
function ws_picture_line_new_text()
{
    return lang('It goes on sale without a picture of its own. Add one on its page once it is made.');
}

/**
 * The line of a product that is there, or null when it is off sale or has a
 * picture.
 *
 * @param array|null $record its products row
 * @return array|null text, url, link
 */
function ws_picture_line_product($record)
{
    if (!is_array($record) || empty($record['enabled']) || !empty($record['recycled']) || !pg_products_without_picture(array((int) $record['id']))) {
        return null;
    }

    return array(
        'text' => lang('This product is on sale without a picture of its own.'),
        'url'  => pg_product_pictures_url((int) $record['id']),
        'link' => lang('Add a picture'),
    );
}

/**
 * The line of a proposed change of one product (or a new variant set) that
 * puts it on sale, or null.
 *
 * @param string $type
 * @param string $action
 * @param int    $record_id
 * @param array  $values    field => the value it writes
 * @return array|null text, url, link
 */
function ws_picture_line_change($type, $action, $record_id, $values)
{
    if (empty($values['enabled']) || !in_array($action, array('create', 'update'), true)) {
        return null;
    }

    // The rows of a new set take no pictures.
    if (($type === 'variant_set') && ($action === 'create')) {
        $count = count((array) ($values['variants'] ?? array()));

        return ws_picture_line_many($count, $count);
    }

    if ($type !== 'product') {
        return null;
    }

    // The change's own pictures stand in place of those the product has.
    $none = array_key_exists('images', $values)
        ? pg_product_pictures_none($values['images'])
        : (($action === 'create') || pg_products_without_picture(array((int) $record_id)));

    if (!$none) {
        return null;
    }

    if ($action === 'create') {
        return array('text' => ws_picture_line_new_text(), 'url' => '', 'link' => '');
    }

    return array(
        'text' => lang('It goes on sale without a picture of its own.'),
        'url'  => pg_product_pictures_url((int) $record_id),
        'link' => lang('Add a picture'),
    );
}

/**
 * The one line of a change that puts many products on sale. Pure but for
 * lang().
 *
 * @param int $without how many of them have no picture
 * @param int $count   how many it puts on sale
 * @return array|null text, url, link
 */
function ws_picture_line_many($without, $count)
{
    if ($without <= 0) {
        return null;
    }

    return array(
        'text' => lang(array('string' => 'On sale without a picture of their own once applied: {var:1} of {var:2} products.', 'vars' => array((int) $without, (int) $count))),
        'url'  => pg_product_no_picture_list_url(),
        'link' => lang('Products on sale without a picture'),
    );
}

/**
 * The line of a bulk change that puts products on sale, or null: new
 * products by their rows, products that are there as they are now.
 *
 * @param array      $spec   ws_bulk_input()'s
 * @param array|null $viewer
 * @return array|null text, url, link
 */
function ws_picture_line_bulk($spec, $viewer = null)
{
    if (!is_array($spec) || (($spec['type'] ?? '') !== 'product')) {
        return null;
    }

    if (($spec['action'] ?? '') === 'create') {
        $rows = array_filter((array) ($spec['rows'] ?? array()), function ($row) {
            return !empty($row['enabled']);
        });
        $names = array();

        foreach ($rows as $row) {
            $names = array_merge($names, array_map('strval', (array) ($row['images'] ?? array())));
        }

        // Asked once for the names of every row.
        $tiles = array_map('mb_strtolower', pg_product_placeholder_names($names));
        $without = array_filter($rows, function ($row) use ($tiles) {
            return !array_diff(array_map('mb_strtolower', array_map('strval', (array) ($row['images'] ?? array()))), $tiles);
        });

        return ws_picture_line_many(count($without), count($rows));
    }

    if ((($spec['action'] ?? '') !== 'update') || (($spec['field'] ?? '') !== 'enabled')) {
        return null;
    }

    $values = (array) ($spec['values'] ?? array());

    if ((($spec['operation'] ?? '') === 'set') ? empty($spec['value']) : ((($spec['operation'] ?? '') !== 'values') || !array_filter($values))) {
        return null;
    }

    $ids = ws_bulk_match($spec, $viewer)['ids'];

    if ($spec['operation'] === 'values') {
        $ids = array_values(array_intersect($ids, array_keys(array_filter($values))));
    }

    return ws_picture_line_many(count(pg_products_without_picture($ids)), count($ids));
}
