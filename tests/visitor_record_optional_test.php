<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for requests that come without a visitor record. The record is made
 * on the first page view of a person (bots never get one), so a currency
 * picker post that comes straight in, or a counter sale rung up from the
 * panel, has no visitor id in the session. The currency picker, the first
 * cart line and the cart, checkout, express order, order history and custom
 * form screens used to update the visitor row with that missing id, which
 * wrote an "Undefined array key" warning and changed no row. They now skip
 * the update. The currency picker also sends the visitor back when the post
 * has no currency (that used to be a blank page).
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

// Every "UPDATE visitors" in these files sits under an if that checks the
// visitor id first.
function test_visitor_record_optional_updates_are_guarded()
{
	$files = array(
		'update_currency.php',
		'includes/fn/ecommerce.php',
		'shopping_cart.php',
		'billing_information.php',
		'express_order.php',
		'includes/fn/cart_link_owner.php',
		'order_history_retrieve_order.php',
		'order_history_reorder.php',
		'custom_form.php',
	);

	foreach ($files as $file) {
		$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
		$offset = 0;
		$updates = 0;

		while (($position = strpos($source, 'UPDATE visitors', $offset)) !== false) {
			$updates++;
			$offset = $position + 1;

			$before = substr($source, 0, $position);
			$if = strrpos($before, 'if (');
			$condition = ($if === false) ? '' : strtok(substr($before, $if), "\n");

			pg_assert_contains("!empty(\$_SESSION['software']['visitor_id'])", $condition, $file . ' update ' . $updates);
		}

		pg_assert_true($updates > 0, $file . ': no visitor update found');
	}
}

// The order's visit is written by pg_order_complete_visitor(), which returns
// before its UPDATE when it is given no visitor id; submit_order() passes the
// session's, optional.
function test_visitor_record_optional_order_completion_is_guarded()
{
	$function = order_completion_test_function_text(PG_FUNCTIONS_DIR . '/includes/fn/order_completion.php', 'pg_order_complete_visitor');

	pg_assert_true(strpos($function, 'empty($visitor_id)') < strpos($function, 'UPDATE visitors'), 'the visitor id checked before the update');
	pg_assert_contains("\$_SESSION['software']['visitor_id'] ?? 0", pg_test_read_source(PG_FUNCTIONS_DIR . '/submit_order.php'), 'submit_order() passes the optional session value');
}

// The redirect is outside the currency branch, so a post without a currency
// goes back to send_to like every other post.
function test_visitor_record_optional_currency_post_always_redirects()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/update_currency.php');

	pg_assert_contains("\nheader('Location: ' . URL_SCHEME . HOSTNAME . pg_safe_redirect_path((\$_REQUEST['send_to'] ?? '')));\nexit();", $source, 'redirect at the top level');
	pg_assert_contains('if ($chosen) {', $source, 'an unknown currency id keeps nothing (pg_visitor_currency_choice())');
}

// The utm tags are in the session only after a page view that found them in
// the URL or the cookie, so the order screens read them as optional.
function test_visitor_record_optional_utm_tags_are_optional()
{
	foreach (array('order_history_retrieve_order.php') as $file) {
		$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);

		pg_assert_contains("if (!empty(\$_SESSION['software']['utm_source'])) {", $source, $file);
		pg_assert_false(strpos($source, "if (\$_SESSION['software']['utm_source']) {") !== false, $file . ': bare utm_source read');
	}

	// The saved-cart link's visit (pg_cart_link_record_visit()) reads each tag with a default.
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/cart_link_owner.php');

	foreach (array('utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content') as $tag) {
		pg_assert_contains("\$_SESSION['software']['" . $tag . "'] ?? ''", $source, 'cart_link_owner.php: ' . $tag);
	}

	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/order_history_reorder.php');
	preg_match_all("/\\\$_SESSION\['software'\]\['(utm_[a-z]+|http_referer)'\]( \?\? '')?/", $source, $reads, PREG_SET_ORDER);

	pg_assert_same(6, count($reads), 'order_history_reorder.php: tracking reads');

	foreach ($reads as $read) {
		pg_assert_true(isset($read[2]) && ($read[2] !== ''), 'order_history_reorder.php: ' . $read[1] . ' has no default');
	}
}
