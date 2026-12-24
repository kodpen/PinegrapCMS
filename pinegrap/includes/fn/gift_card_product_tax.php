<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The tax of a gift card product: a new one starts without it, because tax
 * is taken when the card is spent, and Site health names the gift card
 * products that carry it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// How many products the Site health hint names; the rest are counted.
const PG_GIFT_CARD_TAXED_NAMED = 20;

/**
 * Whether a new product starts with its Taxable box ticked when nobody said:
 * while the shop charges tax, unless the product is a gift card, whose
 * goods are taxed when the card is spent. Every way of making a product that
 * can make a gift card asks this; a value that is sent is kept. Pure.
 *
 * @param bool $tax_on    pg_tax_switched_on()
 * @param bool $gift_card whether the product is a gift card
 * @return bool
 */
function pg_new_product_taxable($tax_on, $gift_card)
{
    return $tax_on && !$gift_card;
}

/**
 * The SQL condition of a gift card product that carries tax: a rate of its
 * own of 0 takes none, an empty one is the buyer's zone rate. Pure.
 *
 * @param bool $bin pg_catalog_bin_ready(): products.recycled exists
 * @return string
 */
function pg_gift_card_taxed_where($bin)
{
    return "(products.gift_card = '1') AND (products.taxable = '1') AND (products.tax_rate IS NULL OR products.tax_rate > 0)"
        . ($bin ? " AND (products.recycled = '0')" : '');
}

/**
 * Whether a products row is one Site health names, as
 * pg_gift_card_taxed_where() asks it of the table. Pure.
 *
 * @param array $row a products row; empty for none
 * @return bool
 */
function pg_gift_card_row_taxed(array $row)
{
    $rate = isset($row['tax_rate']) ? (string) $row['tax_rate'] : '';

    return !empty($row['gift_card']) && !empty($row['taxable']) && empty($row['recycled'])
        && (($rate === '') || ((float) $rate > 0));
}

/**
 * Whether a change to a product changes what Site health says of taxed gift
 * cards: one more, one less, or one named differently. pg_audit_record()
 * then drops the cached answer, so a product put right is not named for ten
 * more minutes. Pure.
 *
 * @param array $before the row before, empty for a new product
 * @param array $after  the row after, empty for a deleted one
 * @return bool
 */
function pg_gift_card_taxed_changed(array $before, array $after)
{
    $was = pg_gift_card_row_taxed($before);
    $is = pg_gift_card_row_taxed($after);

    if ($was !== $is) {
        return true;
    }

    return $is && (($before['name'] !== $after['name']) || ($before['short_description'] !== $after['short_description']));
}

/**
 * The rows of the Site health hint: each product by its name and code, linked
 * to Edit Product, and one row that counts the products not named. Pure.
 *
 * @param array  $products id, name, short_description
 * @param int    $count    how many there are in all
 * @param string $base     the panel's address, with a slash at its end
 * @return array|null null when there is no such product
 */
function pg_gift_card_taxed_hint(array $products, $count, $base)
{
    if (!$products) {
        return null;
    }

    $rows = array();

    foreach ($products as $product) {
        $name = trim((string) $product['short_description']);
        $code = trim((string) $product['name']);

        $rows[] = array(
            'label' => ($name === '') ? $code : (($code === '') ? $name : $name . ' (' . $code . ')'),
            'state' => 'info',
            'when'  => '',
            'href'  => $base . 'edit_product.php?id=' . (int) $product['id'],
        );
    }

    if ($count > count($products)) {
        $rows[] = array(
            'label' => lang(array('string' => '{var:1} more', 'vars' => pg_format_number($count - count($products), 0))),
            'state' => 'info',
            'when'  => '',
        );
    }

    return $rows;
}

/**
 * The gift card products that carry tax, for Site health: nothing for a shop
 * that charges no tax or sells no gift card.
 *
 * @return array|null count and rows (pg_gift_card_taxed_hint())
 */
function pg_gift_card_taxed_status()
{
    if (!pg_tax_switched_on() || !defined('ECOMMERCE_GIFT_CARD') || (ECOMMERCE_GIFT_CARD != true)) {
        return null;
    }

    $where = pg_gift_card_taxed_where(pg_catalog_bin_ready());
    $count = (int) db_value("SELECT COUNT(*) FROM products WHERE " . $where);

    if ($count === 0) {
        return null;
    }

    $rows = pg_gift_card_taxed_hint(
        (array) db_items(
            "SELECT products.id, products.name, products.short_description
            FROM products
            WHERE " . $where . "
            ORDER BY products.short_description, products.name, products.id
            LIMIT " . PG_GIFT_CARD_TAXED_NAMED),
        $count,
        OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/');

    return ($rows === null) ? null : array('count' => $count, 'rows' => $rows);
}
