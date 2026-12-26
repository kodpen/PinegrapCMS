<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A product paid on the customer's behalf (products.on_behalf) is sold
 * without tax: a fee or a duty the store passes on is not its own sale to
 * tax. Every way of writing a product's tax or its mark asks here after the
 * write, so the checkout charges none and needs no rule of its own.
 *
 * The rate is cleared, not kept aside: taking the mark off leaves the
 * product without tax until somebody sets one.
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
 * The statement that sets the marked products among the given ones to no
 * tax, or '' without a product. Rows already without tax are not touched.
 * Pure.
 *
 * @param array $ids
 * @param bool  $tax_class whether products.tax_class is there
 * @return string
 */
function pg_products_on_behalf_untax_sql($ids, $tax_class)
{
    $ids = array_unique(array_filter(array_map('intval', (array) $ids), function ($id) {
        return $id > 0;
    }));

    if (empty($ids)) {
        return '';
    }

    return "UPDATE products
        SET taxable = '0', tax_rate = NULL" . ($tax_class ? ", tax_class = 'standard'" : '') . "
        WHERE on_behalf = '1' AND id IN (" . implode(',', $ids) . ")
          AND ((taxable <> '0') OR (tax_rate IS NOT NULL)" . ($tax_class ? " OR (tax_class <> 'standard')" : '') . ")";
}

/**
 * Sets the marked products among the given ones to no tax. Called after a
 * product was written; does nothing before the update that adds the mark.
 *
 * @param array $ids
 * @return void
 */
function pg_products_on_behalf_untax($ids)
{
    if (!pg_schema_has('products', 'on_behalf')) {
        return;
    }

    foreach (array_chunk((array) $ids, 500) as $chunk) {
        $sql = pg_products_on_behalf_untax_sql($chunk, pg_schema_has('products', 'tax_class'));

        if ($sql !== '') {
            db($sql);
        }
    }
}

/**
 * What a write of a product is told about its tax: a sentence when it marks
 * the product or sends a tax to a marked one, '' otherwise. Pure.
 *
 * @param array $change the columns written, by name
 * @param bool  $marked whether the product is marked now
 * @return string
 */
function pg_product_on_behalf_note($change, $marked)
{
    $after = array_key_exists('on_behalf', $change) ? !empty($change['on_behalf']) : $marked;

    if (!$after) {
        return '';
    }

    $taxed = !empty($change['taxable']) || ((float) ($change['tax_rate'] ?? 0) > 0)
        || !in_array((string) ($change['tax_class'] ?? ''), array('', 'standard'), true);

    if ($marked && !$taxed) {
        return '';
    }

    return lang('This product is paid on the customer\'s behalf, so it is set to no tax. Taking the mark off does not bring the tax back.');
}
