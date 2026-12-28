<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Commerce settings' Tax and Allow tax-exempt switches turned off while
 * carts are open (includes/fn/open_cart_tax.php): the tax a line was given
 * before, and an exemption already ticked, leave the carts, so the checkout
 * charges what it shows.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/open_cart_tax.php');

function open_cart_tax_test_columns()
{
	return array('tax_rate' => true, 'tax_country' => true, 'tax_reason' => true, 'vat_id' => true);
}

// With Tax off nothing takes the lines' tax again and the pages print no tax
// row, but submit_order.php still adds up order_items.tax_total: the order
// was refused ("the total has changed") at every try, or charged a tax no
// page showed.
function test_open_carts_lose_their_tax_when_tax_is_off()
{
	$statements = pg_open_cart_tax_statements(false, true, open_cart_tax_test_columns(), 1800000000);

	pg_assert_same(1, count($statements));
	list($sql, $params) = $statements[0];

	pg_assert_contains('UPDATE order_items', $sql);
	pg_assert_contains("orders.status = 'incomplete'", $sql, 'a placed order keeps the tax it was charged');
	pg_assert_contains("OR (order_items.tax_reason <> '')", $sql, 'a line without tax has only its reason to lose');
	foreach (array('order_items.tax_total = 0', 'order_items.tax = 0', 'order_items.tax_rate = 0', "order_items.tax_country = ''", "order_items.tax_reason = ''") as $set) {
		pg_assert_contains($set, $sql);
	}
	pg_assert_contains("COALESCE(orders.transaction_id, '') = ''", $sql, 'a cart sent to a payment service keeps the total it was sent with');
	pg_assert_same(array(1800000000 - 86400), $params, 'for a day; an abandoned attempt is cleared');
	pg_assert_same(count($params), substr_count($sql, '?'));

	$sql = pg_open_cart_tax_statements(false, true, array(), 1800000000)[0][0];
	pg_assert_false(strpos($sql, 'tax_rate') !== false, 'columns of a later step are left out before the upgrade');
	pg_assert_false(strpos($sql, 'tax_country') !== false);
	pg_assert_false(strpos($sql, 'tax_reason') !== false);
}

function test_open_carts_keep_their_tax_while_tax_is_on()
{
	pg_assert_same(array(), pg_open_cart_tax_statements(true, true, open_cart_tax_test_columns(), 1800000000));
}

function test_commerce_save_clears_the_open_carts_after_the_switches_are_written()
{
	$save = file_get_contents(PG_FUNCTIONS_DIR . '/includes/settings/commerce.save.php');
	$write = strpos($save, "ecommerce_tax = '\" . escape(");
	$clear = strpos($save, "pg_open_cart_tax_clear((post_value('ecommerce_tax') == 1), (post_value('ecommerce_tax_exempt') == 1));");

	pg_assert_true($clear !== false, 'the save clears them');
	pg_assert_true($clear > $write, 'once no page takes the tax any more');
}

// A cart whose shopper ticked the tax-exempt box stayed without tax to the
// end after the store had stopped offering the box: the tax pass reads
// orders.tax_exempt, whatever the switch says.
function test_open_carts_lose_a_ticked_exemption_when_it_is_no_longer_offered()
{
	$statements = pg_open_cart_tax_statements(true, false, open_cart_tax_test_columns(), 1800000000);

	pg_assert_same(1, count($statements));
	list($sql, $params) = $statements[0];

	pg_assert_contains('UPDATE orders', $sql);
	pg_assert_contains('SET orders.tax_exempt = 0', $sql);
	pg_assert_contains("orders.status = 'incomplete'", $sql);
	pg_assert_contains("orders.vat_id = ''", $sql, 'the reverse charge of a confirmed VAT id is not the box');
	pg_assert_same(array(1800000000 - 86400), $params);

	pg_assert_false(strpos(pg_open_cart_tax_statements(true, false, array(), 1800000000)[0][0], 'vat_id') !== false);
	pg_assert_same(2, count(pg_open_cart_tax_statements(false, false, open_cart_tax_test_columns(), 1800000000)), 'both switches off');
}
