<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for values the outgoing webhook bodies carry that the field list of
 * an event (api_webhook_event_payloads()) promises: an order.shipped ship
 * date is a day or null, never an empty text, and the stock writers' source
 * keys an inventory.changed subscriber may meet are all named.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/outbound/webhook_payloads.php');

function test_webhook_payload_values_ship_date_is_a_day_or_null()
{
	pg_assert_same('2026-11-17', pg_shipment_event_ship_date('2026-11-17'), 'a day');
	pg_assert_same('2026-11-17', pg_shipment_event_ship_date('2026-11-17 00:00:00'), 'a datetime gives its day');
	pg_assert_same(null, pg_shipment_event_ship_date(''), 'a date cleared on the order screen');
	pg_assert_same(null, pg_shipment_event_ship_date('0000-00-00'), 'the empty DATE');
	pg_assert_same(null, pg_shipment_event_ship_date(null), 'no date');
	pg_assert_same(null, pg_shipment_event_ship_date('2026-02-30'), 'not a day');
}

// Every source a site writer hands pg_product_stock_changed(): the checkout
// and the counter sale, a cancel's put-back (cancel, or marketplace for a
// cancellation a marketplace poll made), the restore's take-again and the
// screens (panel), the barcode screens, the bulk edits and a bundle's save.
function test_webhook_payload_values_inventory_sources_are_named()
{
	$payloads = api_webhook_event_payloads();
	$meaning = $payloads['inventory.changed']['fields']['source'][1];

	foreach (array('checkout', 'local_sale', 'cancel', 'marketplace', 'panel', 'barcode', 'bulk_edit', 'bundle') as $source) {
		pg_assert_true(preg_match('/\b' . $source . '\b/', $meaning) === 1, 'inventory.changed source names ' . $source);
	}
}
