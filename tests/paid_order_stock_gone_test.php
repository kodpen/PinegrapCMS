<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for an order whose stock or event places went while its shopper was
 * paying (#18222): the payment's return takes no line off and lowers no
 * quantity, the order is placed as it was submitted, and the team is told.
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

function test_paid_order_return_checks_neither_stock_nor_places()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/submit_order.php');

	pg_assert_same(1, preg_match('/if \(!\$payment_returned\) \{\s*check_inventory\(\$liveform\);[^{}]*check_reservations\(\$liveform\);\s*\}/', $source),
		'both checks run on a submit and neither on a payment\'s return');
	pg_assert_same(1, substr_count($source, 'check_reservations('), 'nowhere else');
}
