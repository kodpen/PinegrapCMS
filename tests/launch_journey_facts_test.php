<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the launch journey's facts and "Go live": the mail records a
 * sending service signs, each payment way's own test mode (PayPal Express
 * Checkout, the classic Stripe gateway, a driver whose mode was never
 * saved), "Go live" as one statement that a second press cannot repeat, its
 * Site Log lines, and the journey's row written by two requests at once.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/launch_journey.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/launch_journey_site.php');

function test_launch_journey_facts_mail_service_dkim_left_out()
{
	$health = array(
		'spf'   => array('state' => 'ok', 'reason' => 'covered'),
		'dkim'  => array('state' => 'unknown', 'reason' => 'service'),
		'dmarc' => array('state' => 'ok', 'reason' => 'enforced'),
	);
	$facts = pg_launch_journey_mail_facts($health);

	pg_assert_same('ok', $facts['mail_spf']);
	pg_assert_false(array_key_exists('mail_dkim', $facts), 'the sending service signs the mail: not the site\'s record to judge');
	pg_assert_same('done', pg_launch_journey_rule('mail', array('mail_ready' => true) + $facts, 'company')['state'], 'the mail step can be done through a sending service');

	$failed = pg_launch_journey_mail_facts(array('spf' => array('state' => 'unknown', 'reason' => 'lookup')));
	pg_assert_same('unknown', $failed['mail_spf'], 'a failed lookup stays worth a look');
	pg_assert_same('unknown', $failed['mail_dkim'], 'a record not answered is not checked');
}

function test_launch_journey_facts_paypal_express_checkout_own_mode()
{
	$way = pg_launch_journey_payment_classic('PayPal Express Checkout', 'Stripe PaymentIntents', array('paypal_mode' => 'sandbox', 'stripe_key' => ''));

	pg_assert_same('test', pg_launch_journey_payment_live($way['driver'], $way['settings'], 'live'), 'PayPal Express Checkout in sandbox is test whatever the card gateway mode');

	$way = pg_launch_journey_payment_classic('PayPal Express Checkout', '', array('paypal_mode' => 'live', 'stripe_key' => ''));
	pg_assert_same('live', pg_launch_journey_payment_live($way['driver'], $way['settings'], 'test'), 'its live mode is live with the card gateway in test');

	$facts = array('payments' => array(
		pg_launch_journey_payment_classic('PayPal Express Checkout', '', array('paypal_mode' => 'sandbox', 'stripe_key' => '')),
		array('driver' => 'paytr', 'settings' => array('mode' => 'live')),
	), 'gateway_mode' => 'live');
	pg_assert_same('blocker', pg_launch_journey_rule('payment_live', $facts, 'shop')['level'], 'two ways, one in test: a blocker');
}

function test_launch_journey_facts_classic_stripe_by_its_key()
{
	$way = pg_launch_journey_payment_classic('Credit/Debit Card', 'Stripe', array('paypal_mode' => '', 'stripe_key' => 'sk_test_abc'));
	pg_assert_same('test', pg_launch_journey_payment_live($way['driver'], $way['settings'], 'live'), 'the classic Stripe gateway with a test key is test');

	$way = pg_launch_journey_payment_classic('Credit/Debit Card', 'Stripe', array('paypal_mode' => '', 'stripe_key' => 'sk_live_abc'));
	pg_assert_same('live', pg_launch_journey_payment_live($way['driver'], $way['settings'], 'test'));

	$way = pg_launch_journey_payment_classic('Credit/Debit Card', 'Authorize.Net', array('paypal_mode' => '', 'stripe_key' => ''));
	pg_assert_same('test', pg_launch_journey_payment_live($way['driver'], $way['settings'], 'test'), 'another classic gateway goes by the gateway mode');
}

function test_launch_journey_facts_driver_mode_default()
{
	$fields = array(
		array('name' => 'client_id', 'default' => ''),
		array('name' => 'mode', 'default' => 'live'),
	);
	$settings = pg_launch_journey_payment_driver_settings(array('values' => array('client_id' => 'x'), 'secrets' => array('client_secret' => 's')), $fields);

	pg_assert_same('live', $settings['mode'], 'a mode never saved is the field default the driver runs on');
	pg_assert_same('s', $settings['client_secret']);
	pg_assert_same('live', pg_launch_journey_payment_live('paypal', $settings, ''));

	$saved = pg_launch_journey_payment_driver_settings(array('values' => array('mode' => 'sandbox'), 'secrets' => array()), $fields);
	pg_assert_same('sandbox', $saved['mode'], 'a saved mode wins');
}

function test_launch_journey_facts_go_live_one_statement()
{
	$closed = "User-agent: *\nDisallow: /";
	$query = pg_launch_journey_golive_query(array('maintenance', 'robots'), $closed, '', 7);

	pg_assert_true(is_array($query), 'both changes are one statement');
	pg_assert_same(1, substr_count($query[0], 'UPDATE config'), 'one UPDATE: both land or neither');
	pg_assert_contains('maintenance_mode', $query[0]);
	pg_assert_contains('additional_robots_content', $query[0]);
	pg_assert_contains('WHERE', $query[0], 'guarded by what was read, so a second press changes nothing');
	pg_assert_true(in_array($closed, $query[1], true), 'the robots text read is the guard');

	pg_assert_same(null, pg_launch_journey_golive_query(array(), '', '', 7), 'nothing to change, no statement');

	$only = pg_launch_journey_golive_query(array('maintenance'), $closed, '', 7);
	pg_assert_false(strpos($only[0], 'additional_robots_content') !== false, 'the robots text is left alone when it is open');
}

function test_launch_journey_facts_go_live_log_once()
{
	$first = pg_launch_journey_golive_log(array('maintenance', 'robots'), true, array());
	pg_assert_same(3, count($first), 'two changes and the went-live line');

	pg_assert_same(array(), pg_launch_journey_golive_log(array(), false, array()), 'a second press changes nothing and logs nothing');

	$left = pg_launch_journey_golive_log(array(), true, array('Legal texts (No personal-data text is set)'));
	pg_assert_same(1, count($left));
	pg_assert_contains('Legal texts', $left[0]);
}

function test_launch_journey_facts_row_written_twice()
{
	// Another request writes the summary link between this request's read
	// and its write: the write is tried again on the fresh row.
	$row = '{"purpose":"shop"}';
	$reads = 0;
	$read = function () use (&$row, &$reads) {
		$reads++;
		if ($reads === 1) {
			$seen = $row;
			$row = '{"purpose":"shop","summary":{"hash":"x"}}';
			return $seen;
		}
		return $row;
	};
	$claim = function ($expected, $value) use (&$row) {
		if ($row !== $expected) {
			return false;
		}
		$row = $value;
		return true;
	};
	$change = function ($json) {
		$data = json_decode($json, true);
		$data['closed'] = true;
		return json_encode($data);
	};

	pg_assert_true(pg_launch_journey_row_write($change, $read, $claim));
	$data = json_decode($row, true);
	pg_assert_true(!empty($data['closed']));
	pg_assert_true(isset($data['summary']), 'the other request\'s link is kept');

	pg_assert_true(pg_launch_journey_row_write(function ($json) { return $json; }, function () { return '{"a":1}'; }, function () { return false; }), 'nothing to change is written');
}

function test_launch_journey_facts_card_stays_while_maintenance_blocks()
{
	$facts = array(
		'https' => true, 'mail_ready' => true, 'kvkk_text' => true, 'consent_enabled' => true,
		'robots_text' => '', 'search_console' => 'connected', 'google_analytics' => 'connected',
		'backup' => 'pass', 'cron' => 'ok', 'team_signed_in' => true, 'broken_links' => 0,
	);

	pg_assert_true(pg_launch_journey_state('company', $facts + array('maintenance' => true), array())['finished'], 'every card step done');
	pg_assert_false(pg_launch_journey_card_closes('company', $facts + array('maintenance' => true), array()), 'maintenance on: the card stays for "Go live"');
	pg_assert_true(pg_launch_journey_card_closes('company', $facts + array('maintenance' => false), array()), 'nothing blocking: it closes');
	pg_assert_false(pg_launch_journey_card_closes('company', array('maintenance' => false) + array_diff_key($facts, array('team_signed_in' => 1)), array()), 'a step not done keeps it');
}

function test_launch_journey_facts_shop_switched_off()
{
	$rule = pg_launch_journey_rule('payment_live', array('shop' => false, 'payments' => array()), 'shop');
	pg_assert_same('todo', $rule['state'], 'a shop switched off is a known answer');
	pg_assert_same('warning', $rule['level']);
	pg_assert_same('shop_off', $rule['reason']);

	$row = array('key' => 'payment_live') + $rule;
	pg_assert_same('The shop is switched off', pg_launch_journey_step_line($row, array()));
	pg_assert_same('#settings/commerce/pgset-store', pg_launch_journey_step_url($row), '"Do it" opens where the shop is switched on');

	$card = pg_launch_journey_card('shop', array('shop' => false, 'payments' => array()), array());
	$keys = array_column($card['rows'], 'url', 'key');
	pg_assert_same('#settings/commerce/pgset-store', $keys['payment_live']);

	pg_assert_same('no_online_payment', pg_launch_journey_rule('payment_live', array('shop' => true, 'payments' => array()), 'shop')['reason'], 'the shop on with no online way stays as it was');
}

function test_launch_journey_facts_bookings_not_set_up()
{
	$rule = pg_launch_journey_rule('booking_hours', array('booking_setup' => false, 'booking_hours' => false), 'clinic');
	pg_assert_same('warning', $rule['level']);
	pg_assert_same('not_set_up', $rule['reason']);

	$row = array('key' => 'booking_hours') + $rule;
	pg_assert_same('Bookings are not set up', pg_launch_journey_step_line($row, array()));
	pg_assert_same('#settings/bookings/pgset-booking-services', pg_launch_journey_step_url($row));

	pg_assert_same('unknown', pg_launch_journey_rule('booking_hours', array(), 'clinic')['state'], 'tables not there yet: unreadable, unknown');
	pg_assert_same('no_hours', pg_launch_journey_rule('booking_hours', array('booking_setup' => true, 'booking_hours' => false), 'clinic')['reason']);
}

function test_launch_journey_facts_legal_do_it_by_reason()
{
	$facts = array('kvkk_text' => false, 'consent_enabled' => false, 'legal_documents' => false);

	$rule = pg_launch_journey_rule('legal', $facts, 'shop');
	pg_assert_same('no_personal_data_text', $rule['reason']);
	pg_assert_same('#settings/privacy/pgset-kvkk', pg_launch_journey_step_url(array('key' => 'legal') + $rule), 'the KVKK notice card clears it');

	$rule = pg_launch_journey_rule('legal', array('kvkk_text' => true) + $facts, 'shop');
	pg_assert_same('no_consent', $rule['reason']);
	pg_assert_same('#settings/privacy/pgset-cookies', pg_launch_journey_step_url(array('key' => 'legal') + $rule), 'the cookie consent card clears it');

	$rule = pg_launch_journey_rule('legal', array('kvkk_text' => true, 'consent_enabled' => true) + $facts, 'shop');
	pg_assert_same('no_legal_documents', $rule['reason']);
	pg_assert_same('#settings/privacy/pgset-legal', pg_launch_journey_step_url(array('key' => 'legal') + $rule), 'Legal documents clears it');

	pg_assert_same(pg_launch_journey_step_face('legal')['url'], '#settings/privacy/pgset-legal', 'the face stays Legal documents');

	$card = pg_launch_journey_card('shop', $facts, array());
	$urls = array_column($card['rows'], 'url', 'key');
	pg_assert_same('#settings/privacy/pgset-kvkk', $urls['legal'], 'the card row uses the same link');
}

// The mail line names each record with keys of its own: the shared
// "{var:1} found" is the search results' "{var:1} sonuç bulundu".
function test_launch_journey_mail_line_words()
{
	$row = array('key' => 'mail', 'state' => 'todo', 'reason' => 'dns');
	$facts = array('mail_spf' => 'warning', 'mail_dkim' => 'ok', 'mail_dmarc' => 'error');

	pg_assert_same('SPF record needs a look, DKIM record found, DMARC record missing', pg_launch_journey_step_line($row, $facts));
	pg_assert_contains('SPF record not checked', pg_launch_journey_step_line($row, array()), 'a record not read');

	$tr = pg_lang_map('tr');

	foreach (array('{var:1} record found', '{var:1} record missing', '{var:1} record needs a look', '{var:1} record not checked') as $key) {
		pg_assert_true(isset($tr[$key]), 'Turkish for ' . $key);
	}

	pg_assert_same('{var:1} kaydı bulundu', $tr['{var:1} record found']);
}

function test_launch_journey_facts_team_step_counts_accounts_that_can_sign_in()
{
	$facts = pg_test_function_source('pg_launch_journey_facts');

	pg_assert_contains('INNER JOIN user ON user.user_id = dashboard_layout.user_id', $facts, 'a deleted account left its row');
	pg_assert_contains("pg_user_enabled_sql('user')", $facts, 'a switched off account is not in the team');
}

// A template product is a sample while its SKU, its price and its picture (or
// none) are all still the template's.
function test_launch_journey_facts_sample_product()
{
	$catalog = array('groups' => array(
		'bikes' => array('products' => array(
			array('sku' => 'T-ROAD', 'price' => array('USD' => 19.99, 'TRY' => 799)),
			array('sku' => 'T-TRAIL', 'price' => array('USD' => 50)),
		)),
		'empty' => array(),
	));
	$row = array('name' => 'T-ROAD', 'price' => '1999', 'picture' => 'none');
	$sold = function ($change, $currency = 'USD') use ($catalog, $row) {
		return pg_launch_journey_sample_sold(pg_launch_journey_sample_prices($catalog, $currency), array($change + $row));
	};

	pg_assert_same(array('T-ROAD' => 1999, 'T-TRAIL' => 5000), pg_launch_journey_sample_prices($catalog, 'USD'));
	pg_assert_same(array('T-ROAD' => 79900, 'T-TRAIL' => 5000), pg_launch_journey_sample_prices($catalog, 'TRY'), 'the USD figure for a currency not listed');

	pg_assert_true($sold(array()), 'no picture');
	pg_assert_true($sold(array('picture' => 'template')), 'the template\'s own picture');
	pg_assert_true($sold(array('price' => '79900'), 'TRY'), 'the price in the base currency');

	pg_assert_false($sold(array('name' => 'MY-ROAD')), 'another SKU');
	pg_assert_false($sold(array('price' => '2499')), 'another price');
	pg_assert_false($sold(array('picture' => 'own')), 'another picture');
	pg_assert_false($sold(array('name' => 'MY-ROAD', 'price' => '2499', 'picture' => 'own')), 'all three');

	// One left among changed ones is enough; none on sale is none.
	$prices = pg_launch_journey_sample_prices($catalog, 'USD');
	pg_assert_true(pg_launch_journey_sample_sold($prices, array(array('price' => '1') + $row, array('name' => 'T-TRAIL', 'price' => '5000', 'picture' => 'none'))));
	pg_assert_false(pg_launch_journey_sample_sold($prices, array()));

	// A template whose file cannot be read, or without a catalog.
	pg_assert_same(array(), pg_launch_journey_sample_prices(null, 'USD'));
	pg_assert_same(array(), pg_launch_journey_sample_prices(array(), 'USD'));
	pg_assert_same(array(), pg_launch_journey_sample_prices(array('groups' => array('a' => array('products' => array(array('title' => 'No SKU'))))), 'USD'));
	pg_assert_false(pg_launch_journey_sample_sold(array(), array($row)));
}

function test_launch_journey_facts_sample_template_by_its_folder()
{
	pg_assert_same('pinegrap-bikeshop', pg_launch_journey_sample_template('pinegrap_bikeshop_catalog'));
	pg_assert_same('', pg_launch_journey_sample_template('pinegrap_bikeshop'));
	pg_assert_same('', pg_launch_journey_sample_template('my_pinegrap_x_catalog'));
	pg_assert_same('', pg_launch_journey_sample_template('pinegrap_../x_catalog'));
}
