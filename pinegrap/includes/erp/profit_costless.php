<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - the products whose cost is 0, not missing, while none is entered: a
 * gift of money, and what neither ships nor tracks stock (labour, a service,
 * a download). The one rule behind the "no cost known" mark of Profit and
 * loss, the state of an order's profit, Profitability and a product's margin.
 * It is asked only of a product without a cost: one that has a cost is costed
 * as any other.
 *
 * No line keeps the switches it was sold with, so the product is asked as it
 * is now; one deleted since tells nothing and stays of unknown cost.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_ERP_ENTRY')) {
    exit;
}

/**
 * Why a product costs nothing while it has no cost. A bundle's switches are
 * those of its parts, so the parts are asked instead; a gift card is no sale
 * (erp_profit_gift_card_products()). Pure.
 *
 * @param array|null $product  selection_type, shippable, inventory, bundle, gift_card
 * @return string  donation, service, or '' when its cost is not known
 */
function erp_profit_costless_kind($product)
{
    if (!is_array($product) || !isset($product['shippable'], $product['inventory'])) {
        return '';
    }

    if ((string) ($product['selection_type'] ?? '') === 'donation') {
        return 'donation';
    }

    foreach (array('shippable', 'inventory', 'bundle', 'gift_card') as $switch) {
        if ((int) ($product[$switch] ?? 0) !== 0) {
            return '';
        }
    }

    return 'service';
}

/**
 * erp_profit_costless_kind() of several products, in one read for each 500.
 *
 * @param int[] $product_ids
 * @return array  product id => donation or service; the others are left out
 */
function erp_profit_costless_products($product_ids)
{
    $ids = array_values(array_unique(array_filter(array_map('intval', (array) $product_ids))));
    $bundle = pg_schema_has('products', 'bundle') ? ', bundle' : '';
    $kinds = array();

    foreach (array_chunk($ids, 500) as $chunk) {
        foreach ((array) db_items("SELECT id, selection_type, shippable, inventory, gift_card" . $bundle . "
            FROM products WHERE id IN (" . implode(',', $chunk) . ")") as $product) {
            $kinds[(int) $product['id']] = erp_profit_costless_kind($product);
        }
    }

    return array_filter($kinds);
}

/**
 * Order lines with costless on each: the kind of its product, '' when its
 * cost would be missing.
 *
 * @param array $items  order_items rows with product_id
 * @return array
 */
function erp_profit_mark_costless($items)
{
    $items = (array) $items;
    $kinds = erp_profit_costless_products(array_column($items, 'product_id'));

    foreach ($items as $key => $item) {
        $items[$key]['costless'] = $kinds[(int) $item['product_id']] ?? '';
    }

    return $items;
}
