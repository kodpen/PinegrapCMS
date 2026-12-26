<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the My Account order screen and the order history actions. A
 * customer opening one of their orders wrote warnings on every visit: the
 * custom field labels come from the billing information page of this
 * visit's checkout, which a customer looking back at an order has not
 * opened, and an order without items left the recurring and offer lists
 * unset. With a custom layout a completed order whose ship to had no
 * tracking number ended in an error page (count() of an unset list). The
 * order history actions answered in English only.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');

// The lists the totals and the layout read are set before either layout runs.
function test_order_view_screen_defaults_before_layouts()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/get_view_order_screen_content.php');
	$layouts = strpos($source, "if (\$layout_type == 'system' || !\$layout_type) {");

	foreach (array("\$recurring_products_exist = false;", "\$applied_offers = array();", "\$output_recurring_products = '';") as $default) {
		$position = strpos($source, $default);
		pg_assert_true(($position !== false) && ($position < $layouts), $default);
	}

	pg_assert_same(2, substr_count($source, "\$_SESSION['ecommerce']['billing_information_page_id'] ?? ''"), 'billing information page of the visit');
	pg_assert_same(0, preg_match("/\\\$_SESSION\['ecommerce'\]\['(billing_information_page_id|shipping_address_and_arrival_page_id)'\]\)/", $source), 'checkout page read without a default');
	pg_assert_same(2, substr_count($source, "\$custom_field_1_label = \$row['custom_field_1_label'] ?? '';"), 'custom field 1 label');
	pg_assert_contains("\$recipient['shipping_tracking_numbers'] = array();", $source, 'tracking numbers list');
	// The account an order opened: always set, from the session or empty.
	pg_assert_contains("\$auto_registration_email_address = pg_order_new_account_email();", $source, 'auto registration e-mail address');
}

// The layout shows the tracking line only when the ship to has a number.
function test_order_view_layout_tracking_line()
{
	pg_assert_contains("<?php if (\$status != 'incomplete' and \$recipient['shipping_tracking_numbers']):?>", pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/templates/view_order.php'));
}

// The order history actions answer through lang().
function test_order_history_messages_translated()
{
	foreach (array('order_history_retrieve_order', 'order_history_reorder', 'order_history_delete_order') as $screen) {
		$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $screen . '.php');

		pg_assert_contains("output_error(lang('The order could not be found.') . ' <a href=\"javascript:history.go(-1)\">' . lang('Go back') . '</a>.');", $source, $screen);
		pg_assert_same(0, preg_match("/output_error\('The order|output_error\('You do not/", $source), $screen . ': English-only message');
	}
}

// The classic order view shows the owner's returns and the answer
// order_return.php leaves in liveform 'order_receipt', after the page's own
// ownership check and outside the custom layout, once prepare() has run.
function test_order_view_screen_returns()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/get_view_order_screen_content.php');
	$owner = strpos($source, 'if (!pg_order_view_owner_matches($order_user_id, $user_id)) {');
	// The whole gate: USER_ID owns the order, and the page is not an e-mail.
	$visible = strpos($source, "if (pg_return_classic_visible(defined('USER_ID') ? USER_ID : 0, \$order_user_id, !empty(\$render_context['email']))) {");
	$block = strpos($source, '$output_returns = pg_return_classic_block($order_id, REQUEST_URL, $return_sent);');
	$layouts = strpos($source, "if (\$layout_type == 'system' || !\$layout_type) {");

	pg_assert_true(($owner !== false) && ($visible !== false) && ($block !== false) && ($layouts !== false), 'all four are there');
	pg_assert_true(($owner < $visible) && ($visible < $block) && ($block < $layouts), 'owner check, visibility, block, layouts');

	$gate_end = strpos($source, "\n    }\n", (int) $visible);
	pg_assert_true(($gate_end !== false) && ($block < $gate_end), 'the block is drawn inside the gate');

	$answer = strpos($source, "new liveform('order_receipt')");
	pg_assert_true(($answer !== false) && ($answer > $visible) && ($answer < $block), 'the answer is read for the owner');
	pg_assert_true(strpos($source, '$return_answer->remove();', (int) $answer) !== false, 'and cleared');
	pg_assert_contains("new liveform('order_receipt')", pg_test_read_source(PG_FUNCTIONS_DIR . '/order_return.php'), 'the endpoint answers there');

	pg_assert_contains('$output_return_messages . $output . $output_proofs . $output_returns', $source, 'system layout');
	pg_assert_contains('$output_return_messages . $content . $output_proofs . $output_returns', $source, 'custom layout');

	// prepare() rewrites inputs named in the 'view_order' session, so it gets
	// only the layout, and the returns forms are added after it.
	$prepare = strpos($source, '$content = $form->prepare($content);');
	pg_assert_true(($prepare !== false) && ($prepare < strrpos($source, '$output_returns')), 'after prepare()');
}
