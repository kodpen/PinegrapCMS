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
 * The same line says that the product is in no product group, where the
 * shop's lists and its search do not show it (product_shown_in.php), and what
 * the shop's lists do with a new product or variant set (new_item_lists.php).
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_shown_in.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/new_item_lists.php');

/**
 * A line with a second fact behind it. The line keeps its own link; a fact
 * that stands alone brings its own. Pure.
 *
 * @param array|null $line text, url, link
 * @param string     $text '' when there is no second fact
 * @param string     $url
 * @param string     $link
 * @return array|null text, url, link
 */
function ws_picture_line_and($line, $text, $url = '', $link = '')
{
    if ($text === '') {
        return $line;
    }

    if (!$line) {
        return array('text' => $text, 'url' => $url, 'link' => $link);
    }

    $line['text'] .= ' ' . $text;

    return $line;
}

/**
 * The address of a product's Parent Product Groups card.
 *
 * @param int $product_id
 * @return string
 */
function ws_picture_line_groups_url($product_id)
{
    return OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/edit_product.php?id=' . (int) $product_id . '#pg_pb_sec_groups';
}

/**
 * The address of the products list's view, not escaped.
 *
 * @return string
 */
function ws_picture_line_no_group_list_url()
{
    return OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_products.php?filter=no_group_products';
}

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
 * picture and a product group.
 *
 * @param array|null $record its products row
 * @return array|null text, url, link
 */
function ws_picture_line_product($record)
{
    if (!is_array($record) || empty($record['enabled']) || !empty($record['recycled'])) {
        return null;
    }

    $id = (int) $record['id'];
    $missing = pg_products_picture_missing(array($id));

    return ws_picture_line_and(
        $missing ? array(
            'text' => (current($missing) === 'gone')
                ? lang('This product is on sale without a picture: the file of its picture was deleted.')
                : lang('This product is on sale without a picture of its own.'),
            'url'  => pg_product_pictures_url($id),
            'link' => lang('Add a picture'),
        ) : null,
        pg_products_in_no_group(array($id)) ? pg_product_no_group_text() : '',
        ws_picture_line_groups_url($id),
        lang('Choose product groups'));
}

/**
 * The variants of a new variant set that show no picture: a row without
 * pictures of its own shows the set's. Pure.
 *
 * @param array $values the set, field => value
 * @return array[] the rows
 */
function ws_picture_line_set_bare($values)
{
    return empty($values['images']) ? array_filter((array) ($values['variants'] ?? array()), function ($row) {
        return empty($row['images']);
    }) : array();
}

/**
 * The product group a proposed variant set goes into. Pure.
 *
 * @param array $values the set, field => value
 * @return int 0 when it names none that is there
 */
function ws_picture_line_parent($values)
{
    return (int) (array_values((array) ($values['parent_id'] ?? array()))[0] ?? 0);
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

    if (($type === 'variant_set') && ($action === 'create')) {
        return ws_picture_line_and(
            ws_picture_line_many(count(ws_picture_line_set_bare($values)), count((array) ($values['variants'] ?? array()))),
            pg_new_variant_set_text(ws_picture_line_parent($values)));
    }

    if ($type !== 'product') {
        return null;
    }

    // The change's own pictures stand in place of those the product has.
    if (array_key_exists('images', $values)) {
        $missing = pg_product_pictures_missing($values['images']);
    } else {
        $missing = ($action === 'create') ? 'none' : (string) current(pg_products_picture_missing(array((int) $record_id)));
    }

    // A new variant set files its products itself; a new product is in the
    // groups the change names.
    $no_group = (($action === 'create') ? empty($values['group_ids']) : (bool) pg_products_in_no_group(array((int) $record_id), false))
        ? pg_product_no_group_text()
        : (($action === 'create') ? pg_new_product_text((array) $values['group_ids']) : '');

    if ($missing === '') {
        return ($action === 'create')
            ? ws_picture_line_and(null, $no_group)
            : ws_picture_line_and(null, $no_group, ws_picture_line_groups_url($record_id), lang('Choose product groups'));
    }

    $gone = lang('It goes on sale without a picture: the file of its picture was deleted.');

    if ($action === 'create') {
        return ws_picture_line_and(array('text' => ($missing === 'gone') ? $gone : ws_picture_line_new_text(), 'url' => '', 'link' => ''), $no_group);
    }

    return ws_picture_line_and(array(
        'text' => ($missing === 'gone') ? $gone : lang('It goes on sale without a picture of its own.'),
        'url'  => pg_product_pictures_url((int) $record_id),
        'link' => lang('Add a picture'),
    ), $no_group);
}

/**
 * The one line of a change that puts many products on sale. Pure but for
 * lang().
 *
 * @param int $without how many of them have no picture
 * @param int $count   how many it puts on sale
 * @param int $gone    how many of those without had one whose file was deleted
 * @return array|null text, url, link
 */
function ws_picture_line_many($without, $count, $gone = 0)
{
    if ($without <= 0) {
        return null;
    }

    return array(
        'text' => lang(array('string' => 'On sale without a picture of their own once applied: {var:1} of {var:2} product{suffix:2}.', 'vars' => array((int) $without, (int) $count), 'suffix' => array('', ((int) $count === 1) ? '' : 's'))) . pg_product_pictures_gone_text($gone),
        'url'  => pg_product_no_picture_list_url(),
        'link' => lang('Products on sale without a picture'),
    );
}

/**
 * The same line's words on the products in no product group. Pure but for
 * lang().
 *
 * @param int $without how many of them are in none
 * @param int $count   how many the change puts on sale
 * @return string '' when each is in one
 */
function ws_picture_line_no_group_many($without, $count)
{
    return ($without > 0)
        ? lang(array('string' => 'In no product group once applied, so the shop\'s lists and its search do not show them: {var:1} of {var:2} product{suffix:2}.', 'vars' => array((int) $without, (int) $count), 'suffix' => array('', ((int) $count === 1) ? '' : 's')))
        : '';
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
    // New variant sets: their variants counted together.
    if (ws_bulk_sets_is($spec)) {
        $bare = $count = 0;
        $unlisted = array();

        foreach ((array) ($spec['rows'] ?? array()) as $row) {
            if (!empty($row['enabled'])) {
                $count += count((array) $row['variants']);
                $bare += count(ws_picture_line_set_bare($row));
                $parent = ws_picture_line_parent($row);
                $unlisted[$parent] = $unlisted[$parent] ?? pg_new_variant_set_text($parent);
            }
        }

        return ws_picture_line_and(ws_picture_line_many($bare, $count), implode(' ', array_unique(array_filter($unlisted))));
    }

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
        $read = pg_product_pictures_read($names);
        $missing = array_filter(array_map(function ($row) use ($read) {
            return pg_product_pictures_missing($row['images'] ?? array(), $read);
        }, $rows));

        $no_group = array_filter($rows, function ($row) {
            return empty($row['group_ids']);
        });
        $group_ids = array();

        foreach ($rows as $row) {
            $group_ids = array_merge($group_ids, (array) ($row['group_ids'] ?? array()));
        }

        return ws_picture_line_and(ws_picture_line_and(
            ws_picture_line_many(count($missing), count($rows), count(array_keys($missing, 'gone', true))),
            ws_picture_line_no_group_many(count($no_group), count($rows)),
            ws_picture_line_no_group_list_url(),
            lang('On sale, in no group')), pg_new_product_text($group_ids));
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

    $missing = pg_products_picture_missing($ids);

    return ws_picture_line_and(
        ws_picture_line_many(count($missing), count($ids), count(array_keys($missing, 'gone', true))),
        ws_picture_line_no_group_many(count(pg_products_in_no_group($ids, false)), count($ids)),
        ws_picture_line_no_group_list_url(),
        lang('On sale, in no group'));
}
