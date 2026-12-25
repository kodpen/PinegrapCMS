<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The pictures products still hold on another site, copied into Files by one
 * press on the products list (copy_product_pictures.php). The press only puts
 * the addresses on the waiting list of product_picture_fetch.php; the general
 * job fetches them, and a product shows the old address until its file is
 * here, or for good when the fetch fails.
 *
 * Loaded where it is used, not by functions.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_picture_fetch.php');

// Products read and put on the list at a time.
define('PG_PRODUCT_PICTURE_COPY_PORTION', 500);

/**
 * Why this server cannot copy pictures, '' when it can.
 *
 * @return string plain text
 */
function pg_product_pictures_copy_refusal()
{
    if (!function_exists('curl_init')) {
        return lang('This server cannot copy pictures from another site into Files: the cURL extension of PHP is not installed.');
    }

    return pg_product_picture_fetch_ready() ? '' : lang('Pictures can be copied into Files once the software update is finished.');
}

/**
 * A product's waiting list with the addresses its pictures hold on another
 * site. One that waits already stays as it is, a failed one is asked again.
 * Pure.
 *
 * @param string[]   $pictures the product's pictures now
 * @param array|null $old      its list before
 * @param int        $user_id
 * @param int        $now
 * @return array{row:array|null,asked:int,waiting:int} how many addresses
 *                   were put on the list, and how many stood there
 */
function pg_product_picture_copy_plan($pictures, $old, $user_id, $now)
{
    $pictures = pg_product_picture_list($pictures);
    $plan = array('row' => $old, 'asked' => 0, 'waiting' => 0);
    $busy = pg_product_picture_fetch_has((array) $old, 'waiting');
    $list = (array) ($old['list'] ?? array());
    $copies = array();

    foreach ($list as $index => $slot) {
        if (!empty($slot['copy'])) {
            $copies[$slot['url']] = $index;
        }
    }

    foreach (array_unique(array_filter(array_map('pg_product_picture_fetch_address', $pictures), 'strlen')) as $url) {
        if (isset($copies[$url]) && ($list[$copies[$url]]['state'] === 'waiting')) {
            $plan['waiting']++;
            continue;
        }

        $list[$copies[$url] ?? count($list)] = array('url' => $url, 'state' => 'waiting', 'tries' => 0, 'next' => 0, 'copy' => 1);
        $plan['asked']++;
    }

    if ($plan['asked']) {
        $plan['row'] = array(
            'user'  => $busy ? (int) $old['user'] : (int) $user_id,
            'since' => $busy ? (int) $old['since'] : (int) $now,
            'was'   => ($old === null) ? $pictures : $old['was'],
            'list'  => $list,
        );
    }

    return $plan;
}

/**
 * Puts the outside addresses of some products on their waiting lists. The
 * products are read together: products_images_xref has no index on them.
 *
 * @param int[] $product_ids
 * @param int   $user_id
 * @return array{asked:int,waiting:int,left:int} products: put on the list,
 *                   waiting already, and those whose address cannot be asked
 */
function pg_product_pictures_copy_ask($product_ids, $user_id)
{
    $done = array('asked' => 0, 'waiting' => 0, 'left' => 0);
    $product_ids = array_values(array_unique(array_map('intval', (array) $product_ids)));

    if (!$product_ids) {
        return $done;
    }

    $in = implode(',', $product_ids);
    $pictures = array();

    foreach ((array) db_items('SELECT id, image_name FROM products WHERE id IN (' . $in . ')') as $row) {
        $pictures[(int) $row['id']] = array($row['image_name']);
    }

    foreach ((array) db_items('SELECT product, file_name FROM products_images_xref WHERE product IN (' . $in . ')') as $row) {
        if (isset($pictures[(int) $row['product']])) {
            $pictures[(int) $row['product']][] = $row['file_name'];
        }
    }

    $texts = pg_product_picture_fetch_texts(array_keys($pictures));
    $new = array();

    foreach ($pictures as $product_id => $names) {
        $old = isset($texts[$product_id]) ? pg_product_picture_fetch_read($texts[$product_id]) : null;
        $plan = pg_product_picture_copy_plan($names, $old, $user_id, time());

        if (!$plan['asked']) {
            $done[$plan['waiting'] ? 'waiting' : 'left']++;
            continue;
        }

        $name = PG_PRODUCT_PICTURE_ROW . $product_id;
        $text = pg_product_picture_fetch_text($plan['row']);

        if (!isset($texts[$product_id]) && (strlen($text) <= 65535)) {
            $new[] = "('" . $name . "', '" . e($text) . "')";
        } elseif (pg_config_text_claim($name, $texts[$product_id] ?? '', $text)) {
            $done['asked']++;
        } else {
            // The general job wrote it meanwhile, or it is full.
            $done['left']++;
        }
    }

    foreach (array_chunk($new, 100) as $chunk) {
        // A list somebody else began meanwhile is not written over.
        $written = db('INSERT IGNORE INTO config_text (name, value) VALUES ' . implode(', ', $chunk)) ? max(0, (int) mysqli_affected_rows(db::$con)) : 0;
        $done['asked'] += $written;
        $done['left'] += count($chunk) - $written;
    }

    return $done;
}

/**
 * Goes on with a press until its products are through or its time is up.
 *
 * The products are read in portions by their id with the list's own query and
 * rights, so a whole view of any size is taken; a product stays in the view
 * until its files are here, so nothing is passed over.
 *
 * @param array $source   pg_list_table_source() of the products list
 * @param array $press    selection (pg_list_table_selection_parse()), after
 *                        (the last id read), read, asked, waiting, left
 * @param int   $user_id
 * @param float $deadline microtime(true)
 * @return array|false the press, 'more' => whether products are left; false
 *                     when the query failed
 */
function pg_product_pictures_copy_portions($source, $press, $user_id, $deadline)
{
    $condition = $source['where'];

    do {
        $source['where'] = '(' . $condition . ') AND (products.id > ' . (int) $press['after'] . ')';
        $portion = pg_list_table_selected_ids($source, $press['selection'], PG_PRODUCT_PICTURE_COPY_PORTION);

        if ($portion === false) {
            return false;
        }

        foreach (pg_product_pictures_copy_ask($portion['ids'], $user_id) as $what => $count) {
            $press[$what] += $count;
        }

        $press['read'] += count($portion['ids']);
        $press['after'] = $portion['ids'] ? max($portion['ids']) : $press['after'];
        $press['more'] = $portion['more'];
    } while ($press['more'] && (microtime(true) < $deadline));

    return $press;
}

/**
 * What the products list says after a press.
 *
 * @param int $asked   products put on the list
 * @param int $waiting products that waited already
 * @param int $left    products whose address could not be put on the list
 * @return string plain text
 */
function pg_product_pictures_copy_text($asked, $waiting, $left)
{
    $lines = array();

    if ($asked > 0) {
        $lines[] = lang(array('string' => 'Pictures of {var:1} product(s) are waiting to be copied into Files.', 'vars' => array(pg_format_number($asked, 0))));
    }

    if ($waiting > 0) {
        $lines[] = lang(array('string' => '{var:1} product(s) were waiting for their pictures already.', 'vars' => array(pg_format_number($waiting, 0))));
    }

    if ($left > 0) {
        $lines[] = lang(array('string' => 'The pictures of {var:1} product(s) could not be put on the waiting list.', 'vars' => array(pg_format_number($left, 0))));
    }

    return $lines ? implode(' ', $lines) : lang('No picture was put on the waiting list.');
}
