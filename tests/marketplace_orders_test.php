<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for marketplace order import (includes/api/outbound/orders.php): the
 * parts that decide what happens to a package without touching the database.
 * Writing the order itself is checked on a sandbox.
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

// The outbound files sit behind init.php's gate and only declare functions
// behind it, so the gate is answered here.
if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/outbound/orders.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/outbound/sync.php');

function test_marketplace_orders_stage_follows_the_provider()
{
	$n11 = array('id' => 1, 'provider' => 'n11');

	pg_assert_same('cancelled', mp_order_stage($n11, array('remote_status' => 'Cancelled')));
	pg_assert_same('cancelled', mp_order_stage($n11, array('remote_status' => 'UnSupplied')));
	pg_assert_same('shipped', mp_order_stage($n11, array('remote_status' => 'Shipped')));
	pg_assert_same('delivered', mp_order_stage($n11, array('remote_status' => 'Delivered')));
	pg_assert_same('open', mp_order_stage($n11, array('remote_status' => 'Created')));
	pg_assert_same('open', mp_order_stage($n11, array('remote_status' => 'Picking')));
	pg_assert_same('open', mp_order_stage($n11, array()), 'a package without a status is open');
}

function test_marketplace_orders_stage_is_open_for_a_provider_that_cannot_say()
{
	pg_assert_same('open', mp_order_stage(array('id' => 3, 'provider' => 'nope'), array('remote_status' => 'Cancelled')));
}

// A package split into new ones (UnPacked) gives its stock back like a
// cancelled one: its goods are now in the new packages, which take it again.
function test_marketplace_orders_stage_follows_trendyol()
{
	$trendyol = array('id' => 7, 'provider' => 'trendyol');

	pg_assert_same('cancelled', mp_order_stage($trendyol, array('remote_status' => 'Cancelled')));
	pg_assert_same('cancelled', mp_order_stage($trendyol, array('remote_status' => 'UnSupplied')));
	pg_assert_same('cancelled', mp_order_stage($trendyol, array('remote_status' => 'UnPacked')));
	pg_assert_same('shipped', mp_order_stage($trendyol, array('remote_status' => 'Shipped')));
	pg_assert_same('shipped', mp_order_stage($trendyol, array('remote_status' => 'AtCollectionPoint')));
	pg_assert_same('shipped', mp_order_stage($trendyol, array('remote_status' => 'UnDelivered')));
	pg_assert_same('shipped', mp_order_stage($trendyol, array('remote_status' => 'Returned')));
	pg_assert_same('delivered', mp_order_stage($trendyol, array('remote_status' => 'Delivered')));
	pg_assert_same('open', mp_order_stage($trendyol, array('remote_status' => 'Created')));
	pg_assert_same('open', mp_order_stage($trendyol, array('remote_status' => 'Picking')));
	pg_assert_same('open', mp_order_stage($trendyol, array('remote_status' => 'Invoiced')));
	pg_assert_same('open', mp_order_stage($trendyol, array()), 'a package without a status is open');
}

// Auto-accept sends Picking only for a package still Created: one already
// Picking or Invoiced (accepted by hand in their panel) is refused when it is
// sent Picking again, and the refusal would fill the map row's error.
function test_marketplace_orders_only_a_created_package_is_accepted()
{
	foreach (array('n11', 'trendyol') as $provider) {
		$account = array('id' => 1, 'provider' => $provider);

		pg_assert_true(mp_sync_approvable($account, array('remote_status' => 'Created')), $provider . ' Created');
		pg_assert_false(mp_sync_approvable($account, array('remote_status' => 'Picking')), $provider . ' Picking');
		pg_assert_false(mp_sync_approvable($account, array('remote_status' => 'Shipped')), $provider . ' Shipped');
		pg_assert_false(mp_sync_approvable($account, array('remote_status' => 'Cancelled')), $provider . ' Cancelled');
		pg_assert_false(mp_sync_approvable($account, array('remote_status' => 'created')), $provider . ' the word exactly');
		pg_assert_false(mp_sync_approvable($account, array()), $provider . ' no status');
	}

	pg_assert_false(mp_sync_approvable(array('id' => 1, 'provider' => 'trendyol'), array('remote_status' => 'Invoiced')));
}

// Marketplaces hand out a relay address per order; matching a customer on one
// would file every order from that marketplace under one contact.
function test_marketplace_orders_relay_addresses_are_not_personal()
{
	pg_assert_false(mp_order_email_is_personal('pf+k3j9x2@trendyolmail.com'), 'Trendyol buyer relay');
	pg_assert_false(mp_order_email_is_personal('PF+K3J9X2@TrendyolMail.com'), 'the domain in any case');
	pg_assert_false(mp_order_email_is_personal('buyer@mail.n11.com'));
	pg_assert_false(mp_order_email_is_personal('v2b2V5@chat.seller.tiktok.com'), 'TikTok Shop buyer relay');
	pg_assert_false(mp_order_email_is_personal('buyer@trendyol.com'));
	pg_assert_false(mp_order_email_is_personal('no-at-sign'));
	pg_assert_true(mp_order_email_is_personal('ayse@example.com'));
	pg_assert_true(mp_order_email_is_personal('ayse@nottrendyolmail.com'), 'only the domain itself or its subdomains');
}

// The moment a feed counts, rounded down to the millisecond: the next request
// starts there and must not pass over an entry later in the same second.
function test_marketplace_orders_feed_moment_rounds_down()
{
	pg_assert_same(1792690000123, mp_feed_moment(1792690000123.9), 'milliseconds');
	pg_assert_same(1792690000123, mp_feed_moment('1792690000123'), 'milliseconds as a string');
	pg_assert_same(1792690000000, mp_feed_moment(1792690000), 'seconds');
	pg_assert_same(strtotime('2026-10-24 10:00:00') * 1000, mp_feed_moment('2026-10-24 10:00:00'), 'a date');
	pg_assert_same(0, mp_feed_moment(null));
	pg_assert_same(0, mp_feed_moment('not a date'));
}

function test_marketplace_orders_feed_next_page_starts_again_at_the_last_moment()
{
	pg_assert_same(array(1499, 0), mp_feed_next_page(1000, 0, 1100, 1500), 'just before the last moment, page 0');
	pg_assert_same(array(1499, 0), mp_feed_next_page(1000, 3, 1000, 1500), 'also after pages of one moment');
	pg_assert_same(array(1000, 4), mp_feed_next_page(1000, 3, 1200, 1200), 'a page of one moment: the next page');
	pg_assert_same(array(1000, 1), mp_feed_next_page(1000, 0, 0, 0), 'entries without a moment: the next page');
	pg_assert_same(array(1000, 1), mp_feed_next_page(1000, 0, 1000, 1001), 'a start that would not move: the next page');
}

function test_marketplace_orders_feed_hands_a_package_over_once_per_moment()
{
	$seen = array();

	pg_assert_true(mp_feed_first_time($seen, '42', 1000));
	pg_assert_false(mp_feed_first_time($seen, '42', 1000), 'read again at the same moment');
	pg_assert_true(mp_feed_first_time($seen, '42', 2000), 'changed while the pages were walked');
	pg_assert_true(mp_feed_first_time($seen, '43', 1000));
}

// A split comes back as the old package cancelled and a new one: the
// cancellation gives the stock back before the new order takes it.
function test_marketplace_orders_pass_applies_cancellations_first()
{
	$account = array('id' => 7, 'provider' => 'trendyol');
	$packages = array(
		array('remote_package_id' => 'A', 'remote_status' => 'Created'),
		array('remote_package_id' => 'B', 'remote_status' => 'UnPacked'),
		array('remote_package_id' => 'C', 'remote_status' => 'Shipped'),
		array('remote_package_id' => 'D', 'remote_status' => 'Cancelled'),
		array('remote_package_id' => 'E', 'remote_status' => 'Created'),
	);

	$ids = array();

	foreach (mp_order_cancellations_first($account, $packages) as $package) {
		$ids[] = $package['remote_package_id'];
	}

	pg_assert_same(array('B', 'D', 'A', 'C', 'E'), $ids, 'cancelled first, the rest in the order read');
	pg_assert_same(array(), mp_order_cancellations_first($account, array()));

	// A package that changed while the pages were walked is in the pass twice:
	// only its newest copy is kept, so the older one cannot write its status back.
	$twice = array(
		array('remote_package_id' => 'A', 'remote_status' => 'Created'),
		array('remote_package_id' => 'B', 'remote_status' => 'Created'),
		array('remote_package_id' => 'A', 'remote_status' => 'Cancelled'),
		array('remote_package_id' => 'C', 'remote_status' => 'Created'),
		array('remote_package_id' => 'C', 'remote_status' => 'Shipped'),
	);

	$kept = array();

	foreach (mp_order_cancellations_first($account, $twice) as $package) {
		$kept[] = $package['remote_package_id'] . ':' . $package['remote_status'];
	}

	pg_assert_same(array('A:Cancelled', 'B:Created', 'C:Shipped'), $kept, 'each package once, in its newest copy');

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/api/outbound/sync.php');
	pg_assert_contains('foreach (mp_order_cancellations_first($account, $packages) as $package)', $source,
		'the pass imports in that order');

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/api/outbound/webhook_receiver.php');
	pg_assert_contains('foreach (mp_order_cancellations_first($account, $packages) as $package)', $source,
		'so does a webhook delivery');
}

// The marketplace tells its own buyer; this shop does not mail a cancelled
// marketplace order's relay address.
function test_marketplace_orders_cancellation_mails_only_the_shops_own_customers()
{
	pg_assert_false(pg_order_cancellation_mails_customer(array('type' => 'marketplace')));
	pg_assert_true(pg_order_cancellation_mails_customer(array('type' => 'online')));
	pg_assert_true(pg_order_cancellation_mails_customer(array('type' => '')));
	pg_assert_true(pg_order_cancellation_mails_customer(array()));

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/ecommerce.php');
	pg_assert_contains('if ($email_enabled && pg_order_cancellation_mails_customer($order)) {', $source);
	pg_assert_contains("(pg_schema_has('orders', 'type') ? 'type' : \"'' AS type\")", $source,
		'the cancellation reads the order type');
}

// The case-blind fallback of the order import takes a mapping only when it is
// the only one: "ABC-1" and "abc-1" mapped to two products match neither.
function test_marketplace_orders_case_blind_match_needs_a_single_mapping()
{
	pg_assert_same(array('id' => '7'), mp_order_single_match(array(array('id' => '7'))));
	pg_assert_same(null, mp_order_single_match(array(array('id' => '7'), array('id' => '8'))));
	pg_assert_same(null, mp_order_single_match(array()));
	pg_assert_same(null, mp_order_single_match(false), 'a failed query');

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/api/outbound/orders.php');

	$exact = strpos($source, "AND (marketplace_product_map.remote_code = '\" . e(\$code) . \"')");
	$blind = strpos($source, "AND (marketplace_product_map.remote_code COLLATE utf8mb4_unicode_ci = '\" . e(\$code) . \"')");
	$barcode = strpos($source, 'FROM product_barcodes', (int) $blind);

	pg_assert_true(($exact !== false) && ($blind !== false) && ($exact < $blind), 'the exact code is tried first');
	pg_assert_true(($barcode !== false) && ($blind < $barcode), 'the mappings before the catalogue');
}

// A marketplace cancellation puts the stock back only when this call cancelled
// the order. 'already' is a cancellation that landed between the status read
// and the call: a webhook delivery and the job's pull applying the same
// cancelled package (that pass gave the stock back), or the shop's own cancel
// (which puts nothing back). Giving it back again counted the goods twice.
function test_marketplace_orders_cancel_returns_stock_only_for_its_own_cancellation()
{
	pg_assert_true(mp_order_cancel_returns_stock('success'));
	pg_assert_false(mp_order_cancel_returns_stock('already'));
	pg_assert_false(mp_order_cancel_returns_stock('shipped'));
	pg_assert_false(mp_order_cancel_returns_stock('error'));
	pg_assert_false(mp_order_cancel_returns_stock('not_found'));
	pg_assert_false(mp_order_cancel_returns_stock(''));
}

// A failed acceptance is kept on the map row only when the marketplace
// refused it. One worth repeating (their outage, a rate limit) leaves the
// row as it was: last_error takes a package out of the acceptance pass and
// the own-carrier shipment report for good.
function test_marketplace_orders_only_a_refusal_is_kept_on_the_row()
{
	pg_assert_true(mp_sync_refusal_kept(mp_error('That order is already being prepared.')));
	pg_assert_false(mp_sync_refusal_kept(mp_error('Trendyol is not answering.', true)), 'a failure worth repeating');
	pg_assert_false(mp_sync_refusal_kept(mp_ok()), 'an acceptance');
	pg_assert_true(mp_sync_refusal_kept(array('ok' => false, 'error' => 'x')), 'no retry flag is a refusal');

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/api/outbound/sync.php');
	$start = strpos($source, 'function mp_sync_approve(');
	$end = strpos($source, "\nfunction ", $start + 10);
	$body = substr($source, $start, $end - $start);

	pg_assert_contains('if (!mp_sync_refusal_kept($result)) {', $body, 'the auto-accept asks before it writes the error');
}

// A marketplace's parcel number is announced shipped (order.shipped and the
// ERP's "when shipped" invoice) only once the package has shipped. Trendyol
// hands its cargo number with a package still Created: recorded then, it is
// announced on the first poll that sees the package shipped, while the
// address has no ship date yet, and never again.
function test_marketplace_orders_parcel_is_announced_once_shipped()
{
	pg_assert_false(mp_order_tracking_announced('open', true, '0000-00-00'), 'a number handed with a Created package');
	pg_assert_false(mp_order_tracking_announced('cancelled', true, '0000-00-00'));
	pg_assert_true(mp_order_tracking_announced('shipped', true, '0000-00-00'), 'a new number of a shipped package');
	pg_assert_true(mp_order_tracking_announced('delivered', true, '0000-00-00'));
	pg_assert_true(mp_order_tracking_announced('shipped', true, '2026-12-01'), 'a second number later');
	pg_assert_true(mp_order_tracking_announced('shipped', false, '0000-00-00'), 'recorded while open, shipped now');
	pg_assert_true(mp_order_tracking_announced('delivered', false, ''), 'no date read');
	pg_assert_false(mp_order_tracking_announced('shipped', false, '2026-12-01'), 'already announced');
	pg_assert_false(mp_order_tracking_announced('shipped', false, null), 'no address to keep the date on');
	pg_assert_true(mp_order_tracking_announced('shipped', true, null));

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/api/outbound/orders.php');

	pg_assert_contains('mp_order_apply_tracking($order_id, $package, $account, $stage);', $source);
}

// An accepted package reads Picking on its map row at once, whichever pass
// accepted it: the automatic acceptance left it Created until the next pull,
// so the invoice the ERP issued for it in the same pass never pushed
// Invoiced (mp_invoice_push_plan() asks for Picking). A status the row moved
// to meanwhile is kept.
function test_marketplace_orders_an_accepted_package_reads_picking()
{
	$sql = mp_sync_accepted_sql(42);

	pg_assert_contains("remote_status = IF(remote_status = 'Created', 'Picking', remote_status)", $sql);
	pg_assert_contains('approved = 1', $sql);
	pg_assert_contains("WHERE id = '42'", $sql);

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/api/outbound/sync.php');

	foreach (array('function mp_sync_approve(', 'function mp_sync_ship_pending(') as $name) {
		$start = strpos($source, $name);
		$end = strpos($source, "\nfunction ", $start + 10);

		pg_assert_contains('db(mp_sync_accepted_sql($map_id));', substr($source, $start, $end - $start), $name);
	}
}

// An imported order is dated by when the buyer placed it, not by when the
// package last changed: placed_at stays the pull cursor's modification time.
function test_marketplace_orders_date_is_the_order_creation_time()
{
	$now = 1800000000;

	pg_assert_same(1790000000, mp_order_date(array('placed_at' => 1790200000, 'ordered_at' => 1790000000), $now),
		'a package shipped two days later keeps the day it was ordered');
	pg_assert_same(1790200000, mp_order_date(array('placed_at' => 1790200000), $now),
		'a feed without a creation time falls back to placed_at');
	pg_assert_same(1790200000, mp_order_date(array('placed_at' => 1790200000, 'ordered_at' => 0), $now));
	pg_assert_same(1790000000, mp_order_date(array('ordered_at' => 1790000000), $now),
		'a creation time without placed_at is still used');
	pg_assert_same($now, mp_order_date(array(), $now), 'no time at all is now');
	pg_assert_same($now, mp_order_date(array('placed_at' => 0, 'ordered_at' => -5), $now));
	pg_assert_same(1790200000, mp_order_date(array('placed_at' => 1790200000, 'ordered_at' => 1790300000), $now),
		'a creation time after the last change is not believed');
	pg_assert_same($now, mp_order_date(array('ordered_at' => $now + 3600), $now),
		'a creation time in the future is not believed');
}

// A delivery retried after a newer one was applied (a webhook retried while
// the pull or another delivery moved the package on) changes nothing; equal
// times and a feed or row without a time keep being applied.
function test_marketplace_orders_older_delivery_is_not_applied()
{
	pg_assert_true(mp_order_delivery_is_older(array('placed_at' => 1790000000), 1790000600),
		'a Created delivery older than the applied cancellation is older');
	pg_assert_false(mp_order_delivery_is_older(array('placed_at' => 1790000600), 1790000600),
		'the same moment is applied again, as an in-order pass does');
	pg_assert_false(mp_order_delivery_is_older(array('placed_at' => 1790000900), 1790000600),
		'a newer delivery is applied');
	pg_assert_false(mp_order_delivery_is_older(array('placed_at' => 0), 1790000600),
		'a package without a modification time is applied as before');
	pg_assert_false(mp_order_delivery_is_older(array(), 1790000600));
	pg_assert_false(mp_order_delivery_is_older(array('placed_at' => 1790000000), 0),
		'a row without a time is applied as before');
	pg_assert_true(mp_order_delivery_is_older(array('placed_at' => '1790000000'), '1790000600'),
		'database strings compare as numbers');
}

// ship_tos, orders and contacts hold an address line of 50 characters, and a
// marketplace sends the whole street in its first line. What does not fit
// goes on in the second one, cut between two words.
function test_marketplace_orders_long_address_goes_on_in_the_second_line()
{
	$street = 'Atatürk Mahallesi Cumhuriyet Caddesi Gül Apartmanı No:123 Kat:4 Daire:17';
	$lines = mp_order_address_lines($street, 'Caferağa');

	pg_assert_same('Atatürk Mahallesi Cumhuriyet Caddesi Gül Apartmanı', $lines['address_1'], '50 characters, not bytes');
	pg_assert_same('No:123 Kat:4 Daire:17, Caferağa', $lines['address_2']);
	pg_assert_same(false, $lines['cut']);

	$lines = mp_order_address_lines('Moda Cad. 12', 'Caferağa');
	pg_assert_same(array('address_1' => 'Moda Cad. 12', 'address_2' => 'Caferağa', 'cut' => false), $lines, 'an address that fits is left as it was sent');

	$lines = mp_order_address_lines(str_repeat('a', 60), '');
	pg_assert_same(array('address_1' => str_repeat('a', 50), 'address_2' => str_repeat('a', 10), 'cut' => false), $lines, 'a line without a space is cut at the width');

	$lines = mp_order_address_lines('Moda Cad. 12', str_repeat('b', 60));
	pg_assert_same(true, $lines['cut'], 'a second line that does not fit is told');
	pg_assert_same(str_repeat('b', 50), $lines['address_2']);

	$lines = mp_order_address_lines(str_repeat('uzun sokak ', 12), '');
	pg_assert_same(true, $lines['cut'], 'more than the two lines hold');
	pg_assert_true((mb_strlen($lines['address_1']) <= 50) && (mb_strlen($lines['address_2']) <= 50));
}

function test_marketplace_orders_write_the_fitted_address()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/api/outbound/orders.php');

	pg_assert_same(0, preg_match_all('/mb_substr\([^;\n]*\[\'address_[12]\'\]/', $source), 'no address line is cut on its own');
	pg_assert_true(strpos($source, "business_address_2 = '") !== false, 'the contact takes the second line too');
}

// The panel's bell shows order_total as it is written: a web order's row has
// "€144.90", so an imported order's has it too, in the order's own currency.
function test_mp_order_announces_its_total_as_money()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/api/outbound/orders.php');
	$at = strpos($source, "'action'      => 'new_order'");
	$row = substr($source, (int) $at, 700);

	pg_assert_true($at !== false, 'the order is announced');
	pg_assert_contains("'order_total' => pg_order_complete_money_text(\$total, pg_order_money_symbol(array('charged_currency' => \$charged['currency']", $row, 'the total is money text, its currency under the key pg_order_money_symbol() reads');
	pg_assert_same('€144.90', html_entity_decode(pg_order_complete_money_text(14490, array('symbol' => '€', 'suffix' => ''), '$')));
}
