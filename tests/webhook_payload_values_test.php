<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for values the outgoing webhook bodies carry that the field list of
 * an event (api_webhook_event_payloads()) promises: the stock writers' source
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
