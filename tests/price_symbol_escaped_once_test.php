<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A currency's symbol is stored as HTML (&#8378;, &euro;, &yen;) and a price
 * made as plain_text still carries it. Where such a price is escaped again -
 * the links to the products that open a private page
 * (includes/fn/order_access_sale.php) and the samples of Modify Selected's
 * Price Change Method (includes/fn/product_list.php) - the reader sees the
 * sign, never its code.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_access_sale.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_list.php');

// Stored symbol => the sign a reader sees.
function price_symbol_escaped_once_signs()
{
	return array('&#8378;' => '₺', '&euro;' => '€', '&pound;' => '£', '&yen;' => '¥', '$' => '$');
}

function test_price_symbol_escaped_once_in_the_access_links()
{
	foreach (price_symbol_escaped_once_signs() as $stored => $sign) {
		$sales = array(array('name' => 'Access', 'price' => pg_format_money(50, $stored), 'url' => '/shop/access'));

		foreach (array(pg_order_access_sign_in_html($sales), pg_order_access_refused_html($sales), pg_order_access_came_for_html($sales)) as $html) {
			pg_assert_contains('>Access · ' . pg_format_money(50, $sign) . '</a>', $html, $stored);
			pg_assert_false(strpos($html, '&amp;') !== false, $stored . ' is not escaped twice');
		}
	}
}

// What a person typed stays escaped beside the price, an entity typed into a
// name too, and a symbol typed as markup shows as text.
function test_price_symbol_escaped_once_keeps_typed_text_escaped()
{
	$html = pg_order_access_sales_html(array(array('name' => 'A <b> &euro; &lt;i&gt;', 'price' => pg_format_money(50, '&euro;'), 'url' => '/shop/a')));
	pg_assert_contains('>A &lt;b&gt; &amp;euro; &amp;lt;i&amp;gt; · ' . pg_format_money(50, '€') . '</a>', $html);

	$html = pg_order_access_sales_html(array(array('name' => 'Access', 'price' => pg_format_money(50, '<b>x</b>'), 'url' => '/shop/a')));
	pg_assert_false(strpos($html, '<b>') !== false, 'a symbol typed as markup');
}

function test_price_symbol_escaped_once_in_the_price_change_methods()
{
	foreach (price_symbol_escaped_once_signs() as $stored => $sign) {
		$labels = array_map('strval', array_keys(pg_product_mass_price_method_options($stored)));
		$shown = h(implode("\n", $labels));

		pg_assert_contains('+ ' . pg_format_money(30, $sign), $shown, $stored);
		pg_assert_contains('- ' . pg_format_money(30, $sign), $shown, $stored);
		pg_assert_false(strpos($shown, '&amp;') !== false, $stored . ' is not escaped twice');
	}
}
