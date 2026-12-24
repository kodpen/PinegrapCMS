<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the guest parcel lookup (includes/fn/shipment_lookup.php,
 * track_shipment.php): how the typed order number and e-mail are read, the
 * rule that matches them to an order, the answer that keeps only the parcel
 * fields, and the limiter's decision. The queries and the counter itself are
 * checked on a sandbox.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// An order number is read as its digits: spaces and a leading # dropped.
function test_shipment_lookup_order_number_normalised()
{
	pg_assert_same('1042', pg_shipment_lookup_order_number(' 1042 '));
	pg_assert_same('1042', pg_shipment_lookup_order_number('#1042'));
	pg_assert_same('1042', pg_shipment_lookup_order_number('10 42'));
	pg_assert_same('', pg_shipment_lookup_order_number(''));
	pg_assert_same('', pg_shipment_lookup_order_number('0'));
	pg_assert_same('', pg_shipment_lookup_order_number('1042a'));
	pg_assert_same('', pg_shipment_lookup_order_number("1' OR '1'='1"));
	pg_assert_same('', pg_shipment_lookup_order_number(str_repeat('9', 21)));
	pg_assert_same('', pg_shipment_lookup_order_number(array('1042')));
}

// A number copied from an e-mail or a chat may carry marks nobody sees (a
// zero-width space, a direction mark, a byte-order mark): they are dropped,
// as spaces are, rather than turning the right number into "not found".
function test_shipment_lookup_order_number_drops_invisible_marks()
{
	pg_assert_same('1042', pg_shipment_lookup_order_number("1042\u{200B}"));
	pg_assert_same('1042', pg_shipment_lookup_order_number("\u{200E}#1042\u{200F}"));
	pg_assert_same('1042', pg_shipment_lookup_order_number("\u{FEFF}1042"));
	pg_assert_same('1042', pg_shipment_lookup_order_number("10\u{00A0}42"));
	pg_assert_same('', pg_shipment_lookup_order_number("10\u{200B}4x2"));
}

// An e-mail is trimmed and lower-cased; anything that is not one is ''.
function test_shipment_lookup_email_normalised()
{
	pg_assert_same('ayse@example.com', pg_shipment_lookup_email(' Ayse@Example.COM '));
	pg_assert_same('', pg_shipment_lookup_email('ayse'));
	pg_assert_same('', pg_shipment_lookup_email('@example.com'));
	pg_assert_same('', pg_shipment_lookup_email('ayse@'));
	pg_assert_same('', pg_shipment_lookup_email(str_repeat('a', 95) . '@example.com'));
	pg_assert_same('', pg_shipment_lookup_email(array('a@b.c')));
}

// The order matches when its billing address is the one typed, in any
// capitals; an order still being placed never matches.
function test_shipment_lookup_match_rule()
{
	$order = array('id' => '7', 'status' => 'complete', 'billing_email_address' => 'Ayse@Example.com ');

	pg_assert_true(pg_shipment_lookup_matches($order, 'ayse@example.com'));
	pg_assert_true(!pg_shipment_lookup_matches($order, 'other@example.com'));
	pg_assert_true(!pg_shipment_lookup_matches($order, ''));
	pg_assert_true(!pg_shipment_lookup_matches(array('status' => 'complete', 'billing_email_address' => ''), ''));
	pg_assert_true(!pg_shipment_lookup_matches(array('status' => 'incomplete') + $order, 'ayse@example.com'));
	pg_assert_true(!pg_shipment_lookup_matches(array(), 'ayse@example.com'));
	pg_assert_true(!pg_shipment_lookup_matches(false, 'ayse@example.com'));
}

// Of several orders under one number, the one whose address matches is taken.
function test_shipment_lookup_pick_order()
{
	$orders = array(
		array('id' => '9', 'status' => 'complete', 'billing_email_address' => 'b@example.com'),
		array('id' => '4', 'status' => 'complete', 'billing_email_address' => 'a@example.com'),
	);

	pg_assert_same(4, pg_shipment_lookup_pick_order($orders, 'a@example.com'));
	pg_assert_same(0, pg_shipment_lookup_pick_order($orders, 'c@example.com'));
	pg_assert_same(0, pg_shipment_lookup_pick_order(array(), 'a@example.com'));
}

// The answer holds the parcel fields only, whatever the rows carry.
function test_shipment_lookup_answer_keeps_shipping_fields_only()
{
	$ship_tos = array(
		array('id' => '3', 'shipping_method_code' => 'tr-aras', 'address_1' => 'Street 1', 'phone_number' => '555'),
		array('id' => '5', 'shipping_method_code' => ''),
	);
	$rows = array(
		3 => array(
			array('id' => '11', 'number' => '1234567890', 'carrier' => '', 'tracking_url' => '', 'status' => 'in_transit',
				'status_at' => 1700000500, 'shipped_at' => 1700000000, 'delivered_at' => 0, 'source' => 'panel', 'format_warning' => 1,
				'price' => 999, 'billing_email_address' => 'a@example.com'),
			array('id' => '12', 'number' => '  ', 'status' => 'created'),
		),
		5 => array(
			array('id' => '13', 'number' => 'AB123', 'carrier' => 'ups', 'tracking_url' => '', 'status' => 'bogus',
				'shipped_at' => 0, 'delivered_at' => 1700100000),
		),
	);

	$parcels = pg_shipment_lookup_parcels($ship_tos, $rows, '');

	pg_assert_same(2, count($parcels));

	foreach ($parcels as $parcel) {
		pg_assert_same(array('number', 'carrier_name', 'url', 'status', 'shipped_at', 'delivered_at'), array_keys($parcel));
	}

	pg_assert_same('1234567890', $parcels[0]['number']);
	pg_assert_same('Aras Kargo', $parcels[0]['carrier_name']);
	pg_assert_contains('1234567890', $parcels[0]['url']);
	pg_assert_same('in_transit', $parcels[0]['status']);
	pg_assert_same(1700000000, $parcels[0]['shipped_at']);
	pg_assert_same(0, $parcels[0]['delivered_at']);

	pg_assert_same('created', $parcels[1]['status']);
	pg_assert_same(1700100000, $parcels[1]['delivered_at']);
}

// A parcel row of an address the order does not have is never shown.
function test_shipment_lookup_answer_ignores_foreign_rows()
{
	$parcels = pg_shipment_lookup_parcels(array(array('id' => '3', 'shipping_method_code' => '')), array(8 => array(array('number' => '999'))), '');

	pg_assert_same(array(), $parcels);
}

// Ten lookups an hour pass, the eleventh is refused; a counter that could
// not be written (0) never refuses.
function test_shipment_lookup_limiter_decision()
{
	pg_assert_same(10, PG_SHIPMENT_LOOKUP_LIMIT);
	pg_assert_same(3600, PG_SHIPMENT_LOOKUP_WINDOW);
	pg_assert_true(!pg_shipment_lookup_over_limit(0));
	pg_assert_true(!pg_shipment_lookup_over_limit(1));
	pg_assert_true(!pg_shipment_lookup_over_limit(10));
	pg_assert_true(pg_shipment_lookup_over_limit(11));
}

// Only a public visitor address is counted: a private one or a listed proxy
// would put every visitor in one bucket.
function test_shipment_lookup_counted_address()
{
	pg_assert_true(pg_shipment_lookup_address_counted('8.8.8.8', false));
	pg_assert_true(!pg_shipment_lookup_address_counted('8.8.8.8', true));
	pg_assert_true(!pg_shipment_lookup_address_counted('10.0.0.4', false));
	pg_assert_true(!pg_shipment_lookup_address_counted('', false));
	pg_assert_true(pg_shipment_lookup_address_counted('2a00:1450:4001::1', false));
}

// A public address the firewall has found to be a proxy that Trusted Proxies
// does not list (waf_ip_is_unlisted_proxy()) carries every visitor behind it:
// counted, ten lookups an hour held the whole store's customers to a 429.
function test_shipment_lookup_unlisted_proxy_not_counted()
{
	pg_assert_true(!pg_shipment_lookup_address_counted('8.8.4.4', false, true));
	pg_assert_true(pg_shipment_lookup_address_counted('8.8.8.8', false, false));
}

// The limiter asks the firewall about an unlisted proxy before counting.
function test_shipment_lookup_throttle_asks_unlisted_proxy()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/shipment_lookup.php');

	pg_assert_same(1, preg_match('/waf_ip_is_unlisted_proxy\(\$ip\)/', $source));
}

// Failed lookups are counted per e-mail address as the lookup reads it, so
// spelling it in capitals or with spaces opens no counter of its own; an
// address that is not one opens none.
function test_shipment_lookup_email_subject()
{
	pg_assert_same('e|ayse@example.com', pg_shipment_lookup_email_subject(pg_shipment_lookup_email(' Ayse@Example.COM ')));
	pg_assert_same('', pg_shipment_lookup_email_subject(''));
	pg_assert_same('', pg_shipment_lookup_email_subject(pg_shipment_lookup_email('not-an-address')));
}

// Ten failed lookups in the day are allowed; the eleventh lookup naming the
// address is refused, right pair or not.
function test_shipment_lookup_email_locked_after_ten_failures()
{
	pg_assert_same(10, PG_SHIPMENT_LOOKUP_EMAIL_LIMIT);
	pg_assert_same(86400, PG_SHIPMENT_LOOKUP_EMAIL_WINDOW);
	pg_assert_false(pg_shipment_lookup_email_over_limit(0));
	pg_assert_false(pg_shipment_lookup_email_over_limit(9));
	pg_assert_true(pg_shipment_lookup_email_over_limit(10));
	pg_assert_true(pg_shipment_lookup_email_over_limit(25));
}

// The refusal lasts until the day's window ends; Retry-After says how long.
function test_shipment_lookup_email_retry_after()
{
	$start = 86400 * 20000;

	pg_assert_same(86400, pg_shipment_lookup_email_retry_after($start, $start));
	pg_assert_same(3600, pg_shipment_lookup_email_retry_after($start, $start + 82800));
	pg_assert_same(1, pg_shipment_lookup_email_retry_after($start, $start + 86400));
	pg_assert_same(86400, pg_shipment_lookup_email_retry_after(0, $start));
}

// The day-long counter is kept by the rate sweep for its whole window.
function test_shipment_lookup_email_scope_swept_daily()
{
	$scopes = waf_rate_long_scopes();

	pg_assert_same(86400, $scopes['shipmail'] ?? null);
}

// The page names the site as a link to its home page, with an answer and
// without one; the name is escaped.
function test_shipment_lookup_page_links_home()
{
	$home = array('name' => 'Rad & Tat', 'url' => '/de/');
	$link = '<a class="pg-track-home" href="/de/">Rad &amp; Tat</a>';

	pg_assert_contains($link, pg_shipment_lookup_page_html('', '', '', 'de', $home), 'before a lookup');
	pg_assert_contains($link, pg_shipment_lookup_page_html('1042', 'a@b.c', '<p>x</p>', 'de', $home), 'after a lookup');
}

// The home page is the visitor's language's own; a site without a title is
// named by its host.
function test_shipment_lookup_home_follows_the_language()
{
	pg_assert_same(array('name' => 'Radhaus', 'url' => '/'), pg_shipment_lookup_home(' Radhaus ', 'example.test', '/', ''));
	pg_assert_same(array('name' => 'Radhaus', 'url' => '/shop/en/'), pg_shipment_lookup_home('Radhaus', 'example.test', '/shop/', '/shop/en/'));
	pg_assert_same(array('name' => 'example.test', 'url' => '/'), pg_shipment_lookup_home('', 'example.test', '/', ''));
}

// The Turkish footer link and heading speak to the visitor formally, as the
// rest of a Turkish shop's footer does.
function test_shipment_lookup_turkish_title_is_formal()
{
	$texts = json_decode((string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/local/tr/t.json'), true);

	pg_assert_same('Kargonuzu Takip Edin', $texts['Track Your Shipment'] ?? null);
}

function test_shipment_lookup_recorded_parcel_reads_shipped()
{
	$parcel = array('number' => '1234567890123', 'carrier_name' => '', 'url' => '', 'status' => 'created', 'shipped_at' => 1700000000, 'delivered_at' => 0);
	$state = function ($parcel) {
		preg_match('#<span class="pg-track-status">(.*?)</span>#', pg_shipment_lookup_result_html(array($parcel)), $m);
		return $m[1];
	};

	pg_assert_same(h(lang('Shipped')), $state($parcel), 'sent, no news from the carrier yet');
	pg_assert_same(h(lang('Recorded')), $state(array('shipped_at' => 0) + $parcel), 'no shipping date: not said to be sent');
	pg_assert_same(h(lang('In transit')), $state(array('status' => 'in_transit') + $parcel), 'the carrier\'s news as it is');
}
