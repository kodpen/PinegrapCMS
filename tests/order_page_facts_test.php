<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What the classic receipt and My Account order pages say of a placed order
 * when it is opened later (includes/fn/order_page_facts.php): the price
 * struck through beside a discounted line, a cancellation or a refund, the
 * products' receipt messages, and a receipt page opened without an order.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (is_file(PG_FUNCTIONS_DIR . '/includes/fn/order_page_facts.php')) {
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_page_facts.php');
}

function order_page_facts_test_source($file)
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
}

function test_order_page_original_price_is_the_one_of_the_day()
{
	$row = array('price' => '2995', 'currency' => 'USD');

	pg_assert_same(2995, pg_order_line_original_from('complete', 3995, 2500, $row, 'USD'), 'the price of the day, not today\'s');
	pg_assert_same(null, pg_order_line_original_from('complete', 3995, 2500, array(), 'USD'), 'nothing recorded that early');
	pg_assert_same(null, pg_order_line_original_from('complete', 3995, 2500, array('price' => '2995', 'currency' => 'EUR'), 'USD'), 'recorded in another base currency');
	pg_assert_same(null, pg_order_line_original_from('complete', 3995, 2995, $row, 'USD'), 'not above the price sold at');
	pg_assert_same(null, pg_order_line_original_from('cancelled', 3995, 3200, $row, 'USD'), 'below the price sold at');
	pg_assert_same(3995, pg_order_line_original_from('incomplete', 3995.0, 2500, $row, 'USD'), 'a cart keeps today\'s price');
}

function test_order_page_original_price_reads_the_day_of_the_order()
{
	$sql = pg_order_line_original_sql(12, 1700000000);

	pg_assert_contains("product_id = '12'", $sql, 'the product');
	pg_assert_contains("changed_at <= '1700000000'", $sql, 'up to the order');
	pg_assert_contains("channel = 'web'", $sql, 'the shop\'s own price');
	pg_assert_contains("source != 'offer'", $sql, 'never the price an offer made');
	pg_assert_contains('ORDER BY changed_at DESC, id DESC', $sql, 'the newest of them');
}

function test_order_pages_strike_through_the_price_of_the_day()
{
	foreach (array('get_order_receipt.php' => 2, 'get_view_order_screen_content.php' => 2, 'get_order_receipt_in_plain_text.php' => 1) as $file => $count) {
		$source = order_page_facts_test_source($file);

		pg_assert_same($count, substr_count($source, 'pg_order_line_original('), $file);
		pg_assert_same(0, preg_match('/pg_order_line_price_output\(\$(original_product_price|item\[\'product_price\'\])/', $source), $file . ': not today\'s price');
	}
}

function order_page_facts_test_money($minor)
{
	return '$' . number_format($minor / 100, 2);
}

function test_order_page_says_cancelled_and_what_was_given_back()
{
	pg_assert_same('', pg_order_page_state_html(array('status' => 'complete', 'total' => '5000', 'refunded_amount' => '0')), 'nothing to say');
	pg_assert_same('', pg_order_page_state_html(array('status' => 'incomplete', 'total' => '5000', 'refunded_amount' => '900')), 'a cart');
	pg_assert_same('', pg_order_page_state_html(array('status' => 'complete', 'total' => '5000')), 'a schema without the columns');

	$html = pg_order_page_state_html(array('status' => 'cancelled', 'total' => '5000', 'refunded_amount' => '2000', 'refund_status' => 'manual_required', 'cancellation_reason' => 'Out of <stock>'), 'order_page_facts_test_money');

	pg_assert_contains(lang('This order was cancelled.'), $html, 'cancelled');
	pg_assert_contains('Out of &lt;stock&gt;', $html, 'the reason, escaped');
	pg_assert_contains(lang('Refund in progress'), $html, 'the rest is still to come');
	pg_assert_contains(lang('Total Refunded') . ': $20.00', $html, 'the refunded amount');
	pg_assert_contains(lang('Net Total') . ': $30.00', $html, 'the net total');
}

function test_order_page_refund_words()
{
	pg_assert_same('', pg_order_page_refund_words(array('refund_status' => '', 'total' => 5000, 'refunded_amount' => 0)), 'no refund');
	pg_assert_same(lang('Partially refunded'), pg_order_page_refund_words(array('refund_status' => '', 'total' => 5000, 'refunded_amount' => 2000)), 'a return refunded a part');
	pg_assert_same(lang('Refunded'), pg_order_page_refund_words(array('refund_status' => '', 'total' => 5000, 'refunded_amount' => 5000)), 'a return refunded all');
	pg_assert_same(lang('Refunded'), pg_order_page_refund_words(array('refund_status' => 'refunded', 'total' => 5000, 'refunded_amount' => 0)), 'the payment was voided, which writes no amount');
	pg_assert_same(lang('Refund in progress'), pg_order_page_refund_words(array('refund_status' => 'failed', 'total' => 5000, 'refunded_amount' => 0)), 'a refund the shop still owes');

	$html = pg_order_page_state_html(array('status' => 'complete', 'total' => '5000', 'refunded_amount' => '2000', 'refund_status' => ''), 'order_page_facts_test_money');
	pg_assert_contains(lang('Partially refunded'), $html, 'an order not cancelled says it too');
	pg_assert_same(false, strpos($html, lang('This order was cancelled.')), 'and not that it was cancelled');
}

function test_order_page_draws_the_state_above_both_layouts()
{
	$source = order_page_facts_test_source('get_view_order_screen_content.php');

	pg_assert_contains('$output_order_state = pg_order_page_state_html($row);', $source, 'read from the order');
	pg_assert_contains("\$output_order_state . \$output_return_messages . \$output . ", $source, 'the system layout');
	pg_assert_contains("\$output_order_state . \$output_return_messages . \$content . ", $source, 'the custom layout');

	foreach (array('refunded_amount', 'refund_status', 'cancellation_reason') as $column) {
		pg_assert_contains("'" . $column . "'", $source, $column . ' is read once the schema has it');
	}
}

function test_order_page_receipt_messages_wait_for_the_purchase()
{
	pg_assert_same(false, pg_order_page_messages_shown('incomplete'), 'nothing is bought yet');
	pg_assert_same(false, pg_order_page_messages_shown('cancelled'), 'the notice above says it');
	pg_assert_same(true, pg_order_page_messages_shown('complete'), 'a placed order');
	pg_assert_same(true, pg_order_page_messages_shown('exported'), 'a placed order');

	$source = order_page_facts_test_source('get_view_order_screen_content.php');
	pg_assert_same(2, substr_count($source, 'pg_order_page_messages_shown($status)'), 'both layouts ask it');
}

function test_receipt_page_without_an_order_says_when_a_receipt_is_shown()
{
	$html = pg_order_receipt_none_html('/shop');

	pg_assert_contains(h(lang('A receipt is shown on this page only right after an order. Its copy is sent by e-mail.')), $html, 'when a receipt is shown and where its copy is');
	pg_assert_contains('href="/shop"', $html, 'into the shop');
	pg_assert_contains(h(lang('Continue Shopping')), $html, 'by its name');
	pg_assert_contains(h(lang('Visit the site')), pg_order_receipt_none_html(''), 'a site with no shop page');

	$source = order_page_facts_test_source('get_order_receipt.php');
	pg_assert_same(false, strpos($source, 'you have not completed an order yet'), 'never that no order was placed');
	pg_assert_contains('return pg_order_receipt_none_html(', $source, 'the page prints it');
	pg_assert_contains('set_response_code(404);', $source, 'the answer stays 404');
}

function test_order_page_names_the_recurring_totals_in_the_sites_language()
{
	$source = order_page_facts_test_source('get_view_order_screen_content.php');

	foreach (array('Subtotal', 'Tax', 'Total') as $word) {
		pg_assert_contains("h(lang(\$payment_period_name)) . ' ' . h(lang('$word')) . ':", $source, $word . ' as on the receipt');
	}
}

function test_receipt_email_recurring_charges_fit_a_phone()
{
	pg_assert_same('', pg_order_receipt_frequency_line('Monthly', false), 'the page has a column of its own');
	pg_assert_same('', pg_order_receipt_frequency_line('', true), 'nothing for a line without one');
	pg_assert_same('<div>' . h(lang('Frequency')) . ': ' . h(lang('Monthly')) . '</div>', pg_order_receipt_frequency_line('Monthly', true), 'under the description in the e-mail');

	$source = order_page_facts_test_source('get_order_receipt.php');
	pg_assert_contains("\$output_description . pg_order_receipt_frequency_line(\$recurring_payment_period, \$email)", $source, 'the system layout');
	pg_assert_contains("\$recurring_columns = \$email ? 5 : 6;", $source, 'one column fewer in the e-mail');
	pg_assert_contains("'email' => \$email,", $source, 'the custom layout is told');

	$template = order_page_facts_test_source('includes/templates/order_receipt.php');
	pg_assert_contains("pg_order_receipt_frequency_line(\$item['payment_period'], !empty(\$email))", $template, 'the custom layout');
	pg_assert_same(2, substr_count($template, '<?php if (empty($email)): ?>'), 'its heading and its cell');
	pg_assert_same(3, substr_count($template, "h(lang(\$payment_period['name']))"), 'the totals name the period in the site\'s language');
}

// The buyer's printed summary said "Total" alone of an order part of whose
// money had gone back, while the order page beside it named the net total.
function test_order_page_refund_on_the_printed_summary()
{
	$told = pg_order_print_refund(array('status' => 'complete', 'total' => '5000', 'refunded_amount' => '2000', 'refund_status' => ''), 2000);
	pg_assert_same(lang('Partially refunded'), $told['words']);
	pg_assert_same(array(
		array('label' => lang('Total Refunded'), 'amount' => 2000, 'negative' => true, 'grand' => false),
		array('label' => lang('Net Total'), 'amount' => 3000, 'negative' => false, 'grand' => true),
	), $told['rows'], 'a refund of a part');

	$told = pg_order_print_refund(array('status' => 'complete', 'total' => '5000', 'refunded_amount' => '500'), 2000);
	pg_assert_same(array(500, 1500, 3000), array_column($told['rows'], 'amount'), 'goods credited beyond the refund have a row of their own');
	pg_assert_same(lang('Credited on return invoices'), $told['rows'][1]['label']);

	$told = pg_order_print_refund(array('status' => 'cancelled', 'total' => '5000', 'refunded_amount' => '0', 'refund_status' => 'refunded'), 0);
	pg_assert_same(array('words' => lang('Refunded'), 'rows' => array()), $told, 'a void writes no amount');

	pg_assert_same(array('words' => '', 'rows' => array()), pg_order_print_refund(array('status' => 'complete', 'total' => '5000'), 0), 'nothing went back');

	$sheet = order_page_facts_test_source('order_invoice_print.php');
	pg_assert_contains('pg_order_print_refund(pg_order_print_refund_row($order_id) + $order)', $sheet, 'the sheet asks it');
	pg_assert_contains("\$order_refund['words']", $sheet);
	pg_assert_contains("\$order_refund['rows']", $sheet);
}
