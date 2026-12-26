<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the customer value summary (includes/fn/customer_values.php):
 * which orders count and for how much, the customer's key, the currency an
 * order is counted in, a rebuild in several runs against one in a single
 * run, and a summary that holds no name, address or e-mail.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// One order row as the rebuild reads it.
function _cv_test_order($id, $date, $email, $total, $extra = array())
{
	return array_merge(array(
		'id' => $id,
		'order_date' => $date,
		'order_number' => 1000 + $id,
		'billing_email_address' => $email,
		'contact_id' => 0,
		'total' => $total,
		'refunded_amount' => 0,
		'type' => 'online',
		'currency_code' => 'TRY',
		'status' => 'complete',
		'cancelled_at' => null,
	), $extra);
}

// A rebuild over the given rows in one run, finished at $now.
function _cv_test_summary($rows, $now, $base = 'TRY')
{
	$state = pg_customer_value_state_new($now);
	pg_customer_value_add_rows($state, $rows, $base);

	return pg_customer_value_finish($state, $base);
}

// Only a complete or exported order that is not cancelled counts; a wholly
// refunded order does not, a partly refunded one counts for what is left.
function test_customer_values_what_counts()
{
	pg_assert_true(function_exists('pg_customer_value_order_counts'), 'the counting rule exists');

	pg_assert_true(pg_customer_value_order_counts(_cv_test_order(1, 100, 'a@x.com', 5000)));
	pg_assert_true(pg_customer_value_order_counts(_cv_test_order(1, 100, 'a@x.com', 5000, array('status' => 'exported'))));
	pg_assert_false(pg_customer_value_order_counts(_cv_test_order(1, 100, 'a@x.com', 5000, array('status' => 'cancelled'))), 'a cancelled order');
	pg_assert_false(pg_customer_value_order_counts(_cv_test_order(1, 100, 'a@x.com', 5000, array('cancelled_at' => 1700000000))), 'an order with a cancel time');
	pg_assert_false(pg_customer_value_order_counts(_cv_test_order(1, 100, 'a@x.com', 5000, array('status' => 'incomplete'))), 'a cart');
	pg_assert_false(pg_customer_value_order_counts(_cv_test_order(1, 100, 'a@x.com', 5000, array('refunded_amount' => 5000))), 'a wholly refunded order');
	pg_assert_true(pg_customer_value_order_counts(_cv_test_order(1, 100, 'a@x.com', 0)), 'a free order still counts');

	pg_assert_same(3000, pg_customer_value_order_amount(_cv_test_order(1, 100, 'a@x.com', 5000, array('refunded_amount' => 2000))));
	pg_assert_same(0, pg_customer_value_order_amount(_cv_test_order(1, 100, 'a@x.com', 5000, array('refunded_amount' => 9000))));
}

// A cancelled and a refunded order leave the figures.
function test_customer_values_cancelled_and_refunded_left_out()
{
	$now = mktime(12, 0, 0, 6, 15, 2026);
	$day = 86400;
	$summary = _cv_test_summary(array(
		_cv_test_order(1, $now - 40 * $day, 'a@x.com', 10000),
		_cv_test_order(2, $now - 30 * $day, 'a@x.com', 20000, array('status' => 'cancelled')),
		_cv_test_order(3, $now - 20 * $day, 'a@x.com', 30000, array('refunded_amount' => 30000)),
		_cv_test_order(4, $now - 10 * $day, 'b@x.com', 40000, array('refunded_amount' => 15000)),
	), $now);

	pg_assert_same(2, $summary['orders']);
	pg_assert_same(2, $summary['customers']);
	pg_assert_same(array(2, 0, 2, 35000, 0.0), $summary['tiles']['all']);
}

// The base currency is the unit of a web order whatever it was shown in; a
// marketplace order in another unit leaves the figures and is counted apart.
function test_customer_values_currencies_apart()
{
	pg_assert_same('TRY', pg_customer_value_order_unit(_cv_test_order(1, 100, 'a@x.com', 1, array('currency_code' => 'EUR')), 'TRY'));
	pg_assert_same('TRY', pg_customer_value_order_unit(_cv_test_order(1, 100, 'a@x.com', 1, array('type' => 'marketplace')), 'TRY'));
	pg_assert_same('USD', pg_customer_value_order_unit(_cv_test_order(1, 100, 'a@x.com', 1, array('type' => 'marketplace', 'currency_code' => 'usd')), 'TRY'));

	$now = mktime(12, 0, 0, 6, 15, 2026);
	$summary = _cv_test_summary(array(
		_cv_test_order(1, $now - 86400, 'a@x.com', 10000, array('currency_code' => 'EUR')),
		_cv_test_order(2, $now - 3600, 'm@relay.example', 7000, array('type' => 'marketplace', 'currency_code' => 'USD')),
		_cv_test_order(3, $now - 1800, 'n@relay.example', 3000, array('type' => 'marketplace', 'currency_code' => 'USD')),
	), $now);

	pg_assert_same('TRY', $summary['unit']);
	pg_assert_same(1, $summary['orders'], 'only the web order is in the base figures');
	pg_assert_same(10000, $summary['tiles']['all'][3]);
	pg_assert_same(array('USD' => array(2, 10000)), $summary['apart']);
}

// Two guest orders with one e-mail, written differently, are one customer; an
// order with no e-mail goes by its contact; one with neither is not placed.
function test_customer_values_customer_key()
{
	pg_assert_same(pg_customer_value_key(array('billing_email_address' => ' Ayse@Example.com ', 'contact_id' => 4)), pg_customer_value_key(array('billing_email_address' => 'ayse@example.com', 'contact_id' => 9)));
	pg_assert_same('c7', pg_customer_value_key(array('billing_email_address' => '', 'contact_id' => 7)));
	pg_assert_same('', pg_customer_value_key(array('billing_email_address' => '', 'contact_id' => 0)));
	pg_assert_false(strpos(pg_customer_value_key(array('billing_email_address' => 'ayse@example.com', 'contact_id' => 0)), 'ayse') !== false, 'the key holds no e-mail');

	$now = mktime(12, 0, 0, 6, 15, 2026);
	$day = 86400;
	$summary = _cv_test_summary(array(
		_cv_test_order(1, $now - 50 * $day, 'Guest@Example.com', 10000, array('contact_id' => 11)),
		_cv_test_order(2, $now - 5 * $day, 'guest@example.com', 6000, array('contact_id' => 12)),
		_cv_test_order(3, $now - 4 * $day, '', 2000, array('contact_id' => 0)),
	), $now);

	pg_assert_same(1, $summary['customers']);
	pg_assert_same(1, $summary['unplaced']);
	pg_assert_same(array(1, 1, 2, 16000, 45.0), $summary['tiles']['all']);
	pg_assert_same(array(array(1002, 16000, 2)), $summary['top']['all'], 'the top customer is kept as its last order number');
}

// A customer who rings first (an order under the contact, no address) and
// gives an e-mail address later was two customers with one order each.
function test_customer_values_address_given_later_is_one_customer()
{
	$now = mktime(12, 0, 0, 6, 15, 2026);
	$summary = _cv_test_summary(array(
		_cv_test_order(1, mktime(12, 0, 0, 3, 3, 2026), '', 1000, array('contact_id' => 7)),
		_cv_test_order(2, mktime(12, 0, 0, 4, 3, 2026), 'a@x.com', 2000, array('contact_id' => 7)),
	), $now);

	pg_assert_same(1, $summary['customers'], 'one contact is one customer');
	pg_assert_same(array(1, 1, 2, 3000, 31.0), $summary['tiles']['all'], 'who ordered twice, 31 days apart');
	pg_assert_same(array(1, 1, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0), $summary['cohorts']['2026-03'], 'the cohort is the month of the first order');
	pg_assert_same(0, $summary['cohorts']['2026-04'][0]);
	pg_assert_same(array(1, 1000, 0, 0), $summary['months']['2026-03']);
	pg_assert_same(array(0, 0, 1, 2000), $summary['months']['2026-04'], 'the order with the address is a returning one');
	pg_assert_same(array(1, 3000), $summary['cells'][1][1], 'two orders, the last 73 days ago');
	pg_assert_same(array(array(1002, 3000, 2)), $summary['top']['all']);
	pg_assert_same(array(array(1002, 3000, 2)), $summary['top']['year']);
}

// An order without an address joins the first address its contact gives, a
// later one the address given last; the two addresses stay two customers.
function test_customer_values_contact_with_two_addresses()
{
	$now = mktime(12, 0, 0, 6, 15, 2026);
	$day = 86400;
	$contact = array('contact_id' => 7);
	$summary = _cv_test_summary(array(
		_cv_test_order(1, $now - 90 * $day, '', 100, $contact),
		_cv_test_order(2, $now - 80 * $day, 'old@x.com', 200, $contact),
		_cv_test_order(3, $now - 70 * $day, '', 400, $contact),
		_cv_test_order(4, $now - 60 * $day, 'new@x.com', 8000, $contact),
		_cv_test_order(5, $now - 50 * $day, '', 16000, $contact),
	), $now);

	pg_assert_same(2, $summary['customers']);
	pg_assert_same(array(array(1005, 24000, 2), array(1003, 700, 3)), $summary['top']['all']);
}

// Two contacts with one address are one customer with both contacts' earlier
// orders, put in the order they were placed; a guest with the address is
// that customer too, and an order with neither is not placed.
function test_customer_values_contacts_sharing_an_address()
{
	$now = mktime(12, 0, 0, 6, 15, 2026);
	$rows = array(
		_cv_test_order(1, mktime(12, 0, 0, 1, 5, 2026), '', 100, array('contact_id' => 12)),
		_cv_test_order(2, mktime(12, 0, 0, 2, 4, 2026), 'home@x.com', 200, array('contact_id' => 11)),
		_cv_test_order(3, mktime(12, 0, 0, 3, 6, 2026), '', 400, array('contact_id' => 12)),
		_cv_test_order(4, mktime(12, 0, 0, 4, 5, 2026), 'Home@x.com ', 800),
		_cv_test_order(5, mktime(12, 0, 0, 4, 20, 2026), '', 1600),
		_cv_test_order(6, mktime(12, 0, 0, 5, 5, 2026), 'home@x.com', 3200, array('contact_id' => 12)),
	);
	$summary = _cv_test_summary($rows, $now);

	pg_assert_same(1, $summary['customers']);
	pg_assert_same(1, $summary['unplaced']);
	pg_assert_same(array(1, 1, 5, 4700, 30.0), $summary['tiles']['all'], 'five orders, thirty days apart each');
	pg_assert_same(array(1, 100, 0, 0), $summary['months']['2026-01'], 'the first order of the joined customer');
	pg_assert_same(array(0, 0, 1, 200), $summary['months']['2026-02'], 'no second first-time order');
	pg_assert_same(array(1, 1, 1, 1, 1, 0, 0, 0, 0, 0, 0, 0, 0), $summary['cohorts']['2026-01']);
	pg_assert_same(array(array(1006, 4700, 5)), $summary['top']['all'], 'the last order names the customer');

	// The same when the job is stopped after every order.
	$state = pg_customer_value_state_new($now);

	foreach ($rows as $row) {
		pg_customer_value_add_rows($state, array($row), 'TRY');
		$state = pg_customer_value_state_decode(pg_customer_value_state_encode($state));
	}

	pg_assert_same($summary, pg_customer_value_finish($state, 'TRY'));
	pg_assert_false(strpos(pg_customer_value_state_encode($state), 'x.com'), 'the text between runs holds no address');
}

// Contacts that never give an address stay as they are, and an order that
// does not count tells no address: a cancelled one, or a marketplace order in
// another unit. A market's currency joins at its own rate.
function test_customer_values_what_tells_an_address()
{
	$now = mktime(12, 0, 0, 6, 15, 2026);
	$day = 86400;
	$summary = _cv_test_summary(array(
		_cv_test_order(1, $now - 50 * $day, '', 1000, array('contact_id' => 7)),
		_cv_test_order(2, $now - 40 * $day, 'a@x.com', 1000, array('contact_id' => 7, 'status' => 'cancelled')),
		_cv_test_order(3, $now - 30 * $day, 'b@x.com', 1000, array('contact_id' => 7, 'type' => 'marketplace', 'currency_code' => 'USD')),
		_cv_test_order(4, $now - 20 * $day, '', 1000, array('contact_id' => 7)),
		_cv_test_order(5, $now - 10 * $day, '', 500, array('contact_id' => 8)),
		_cv_test_order(6, $now - 9 * $day, 'c@x.com', 100, array('contact_id' => 8, 'charged_currency' => 'EUR', 'charged_rate' => '40.00000000')),
	), $now);

	pg_assert_same(array(array(1006, 4500, 2), array(1004, 2000, 2)), $summary['top']['all']);
	pg_assert_same(array('USD' => array(1, 1000)), $summary['apart']);
	pg_assert_same(2, $summary['customers']);
}

// A state of the earlier shape has no orders to join: its pass starts again.
function test_customer_values_state_of_an_earlier_shape()
{
	$state = pg_customer_value_state_new(1700000000);
	pg_assert_same($state, pg_customer_value_state_decode(pg_customer_value_state_encode($state)));

	$state['v'] = 2;
	pg_assert_same(null, pg_customer_value_state_decode(pg_customer_value_state_encode($state)));
}

// The top customers of the last twelve months carry the orders of those
// twelve months beside their value, not every order of all time.
function test_customer_values_top_year_counts_its_own_orders()
{
	$now = mktime(12, 0, 0, 6, 15, 2026);
	$day = 86400;
	$summary = _cv_test_summary(array(
		_cv_test_order(1, $now - 700 * $day, 'a@x.com', 10000),
		_cv_test_order(2, $now - 500 * $day, 'a@x.com', 20000),
		_cv_test_order(3, $now - 400 * $day, 'a@x.com', 30000),
		_cv_test_order(4, $now - 20 * $day, 'a@x.com', 4000),
	), $now);

	pg_assert_same(array(array(1004, 64000, 4)), $summary['top']['all']);
	pg_assert_same(array(array(1004, 4000, 1)), $summary['top']['year'], 'one order in the last twelve months');
}

// A rebuild cut into runs, its state written and read back between them,
// gives the same summary as one run.
function test_customer_values_runs_match_one_run()
{
	$now = mktime(12, 0, 0, 6, 15, 2026);
	$rows = array();
	$seed = 7;

	for ($i = 1; $i <= 400; $i++) {
		$seed = ($seed * 1103515245 + 12345) % 2147483648;
		$email = 'c' . ($seed % 90) . '@example.com';
		$date = $now - 900 * 86400 + $i * 2 * 86400 + ($seed % 5000);
		$extra = (($seed % 13) === 0) ? array('refunded_amount' => 500) : array();
		$rows[] = _cv_test_order($i, $date, $email, 1000 + ($seed % 9000), $extra);
	}

	$whole = _cv_test_summary($rows, $now);

	$state = pg_customer_value_state_new($now);

	foreach (array_chunk($rows, 37) as $chunk) {
		pg_customer_value_add_rows($state, $chunk, 'TRY');
		$state = pg_customer_value_state_decode(pg_customer_value_state_encode($state));
	}

	pg_assert_same($whole, pg_customer_value_finish($state, 'TRY'));
	pg_assert_same($rows[399]['order_date'], $state['date'], 'the place is the last order read');
	pg_assert_same(400, $state['id']);
	pg_assert_same(400, $state['done']);
	pg_assert_true($whole['customers'] > 50);
	pg_assert_same(400 - 0, $whole['orders']);
}

// The groups' cells, the cohorts and the months come from the same orders.
function test_customer_values_cells_cohorts_months()
{
	$now = mktime(12, 0, 0, 6, 15, 2026);
	$day = 86400;
	$may = mktime(12, 0, 0, 5, 10, 2026);
	$summary = _cv_test_summary(array(
		_cv_test_order(1, mktime(12, 0, 0, 3, 3, 2026), 'a@x.com', 1000),
		_cv_test_order(2, mktime(12, 0, 0, 4, 3, 2026), 'a@x.com', 2000),
		_cv_test_order(3, $may, 'a@x.com', 3000),
		_cv_test_order(4, mktime(12, 0, 0, 3, 20, 2026), 'b@x.com', 4000),
		_cv_test_order(5, $now - 400 * $day, 'c@x.com', 5000),
	), $now);

	// a: 3 orders, last 36 days ago; b: 1 order, 87 days; c: 1 order, 400 days.
	pg_assert_same(array(1, 6000), $summary['cells'][1][1]);
	pg_assert_same(array(1, 4000), $summary['cells'][1][0]);
	pg_assert_same(array(1, 5000), $summary['cells'][4][0]);
	pg_assert_same(array(0, 0), $summary['cells'][0][2]);

	pg_assert_same(array(2, 1, 1, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0), $summary['cohorts']['2026-03']);
	pg_assert_same(array(2, 5000, 0, 0), $summary['months']['2026-03']);
	pg_assert_same(array(0, 0, 1, 3000), $summary['months']['2026-05']);
	pg_assert_same(array(0, 0, 0, 0), $summary['months']['2026-06']);

	// The last three whole months are March to May.
	pg_assert_same(array(2, 1, 4, 10000, 34.0), $summary['tiles']['3']);
	pg_assert_same(array(1, 0, 1, 3000, 37.0), $summary['tiles']['1']);
}

// No name, address or e-mail reaches the summary, and it stays small.
function test_customer_values_summary_holds_no_person()
{
	$now = mktime(12, 0, 0, 6, 15, 2026);
	$summary = _cv_test_summary(array(
		_cv_test_order(1, $now - 86400, 'ayse.yilmaz@example.com', 10000, array('billing_first_name' => 'Ayşe', 'billing_last_name' => 'Yılmaz', 'billing_address_1' => 'Atatürk Caddesi 5')),
	), $now);
	$json = pg_customer_value_summary_encode($summary);

	foreach (array('ayse', 'example.com', 'Yılmaz', 'Atatürk', 'Ayşe') as $word) {
		pg_assert_false(stripos($json, $word) !== false, 'the summary holds no ' . $word);
	}

	pg_assert_true(strlen($json) < 65535);
	pg_assert_same($summary, pg_customer_value_summary_decode($json));
}

// The page read keeps its place on the date index and stops at the pass's start.
function test_customer_values_page_query()
{
	list($sql, $params) = pg_customer_value_page_query(1700000000, 1690000000, 42, 500, array());

	pg_assert_contains("status IN ('complete', 'exported')", $sql);
	pg_assert_contains('order_date <= ?', $sql);
	pg_assert_contains('(order_date >= ?) AND ((order_date > ?) OR (id > ?))', $sql);
	pg_assert_contains('ORDER BY order_date, id LIMIT 500', $sql);
	pg_assert_contains('0 AS refunded_amount', $sql, 'a column the site lacks reads as its default');
	pg_assert_same(array(1700000000, 1690000000, 1690000000, 42), $params);
}

// The general job calls the rebuild once, guarded, on a commerce site.
function test_customer_values_job_hook()
{
	$job = (string) file_get_contents(PG_FUNCTIONS_DIR . '/job.php');

	pg_assert_contains("function_exists('pg_customer_value_job_run')", $job);
	pg_assert_same(1, substr_count($job, 'pg_customer_value_job_run('));
	pg_assert_true(function_exists('pg_customer_value_job_run'));
}

// Each tile of the report against a hand-counted set of orders: in March to
// May a orders three times (31 and 37 days apart), b once; c's order is a
// year old and falls in no period but all time.
function test_customer_values_report_tiles()
{
	pg_assert_true(function_exists('pg_customer_value_figures'), 'the tiles exist');

	$now = mktime(12, 0, 0, 6, 15, 2026);
	$summary = _cv_test_summary(array(
		_cv_test_order(1, mktime(12, 0, 0, 3, 3, 2026), 'a@x.com', 1000),
		_cv_test_order(2, mktime(12, 0, 0, 4, 3, 2026), 'a@x.com', 2000),
		_cv_test_order(3, mktime(12, 0, 0, 5, 10, 2026), 'a@x.com', 3000),
		_cv_test_order(4, mktime(12, 0, 0, 3, 20, 2026), 'b@x.com', 4000),
		_cv_test_order(5, $now - 400 * 86400, 'c@x.com', 5000),
	), $now);

	$texts = array_map(function ($figure) {
		return $figure['text'];
	}, pg_customer_value_figures($summary['tiles']['3'], '$'));

	pg_assert_same(pg_format_number(2, 0), $texts[0], 'customers');
	pg_assert_same(lang(array('string' => '{var:1}%', 'vars' => pg_format_number(50, 1))), $texts[1], 'one of two ordered twice');
	pg_assert_same(pg_format_number(2, 2), $texts[2], 'four orders over two customers');
	pg_assert_same(pg_report_view_money(5000, '$'), $texts[3], '100.00 over two customers');
	pg_assert_same(pg_format_number(34, 1), $texts[4], '31 and 37 days apart');

	$all = pg_customer_value_figures($summary['tiles']['all'], '$');
	pg_assert_same(pg_format_number(3, 0), $all[0]['text']);
	pg_assert_same(pg_report_view_money(5000, '$'), $all[3]['text'], '150.00 over three customers');

	$none = pg_customer_value_figures(array(0, 0, 0, 0, 0.0), '$');
	pg_assert_same('–', $none[1]['text'], 'no rate without customers');
	pg_assert_same('–', $none[4]['text']);
}

// The months of a period are the whole months before the summary's month.
function test_customer_values_report_months()
{
	$summary = array('months' => array('2026-03' => array(2, 5000, 0, 0), '2026-04' => array(0, 0, 1, 2000), '2026-05' => array(0, 0, 1, 3000), '2026-06' => array(1, 10, 0, 0)));

	pg_assert_same(array('2026-05'), array_keys(pg_customer_value_period_months($summary, '1')));
	pg_assert_same(array('2026-03', '2026-04', '2026-05'), array_keys(pg_customer_value_period_months($summary, '3')));
	pg_assert_same(array('2026-03', '2026-04', '2026-05', '2026-06'), array_keys(pg_customer_value_period_months($summary, 'all')));

	$chart = pg_customer_value_month_chart(pg_customer_value_period_months($summary, '3'), '$');
	pg_assert_same(array(50.0, 0.0, 0.0), $chart['values']);
	pg_assert_same(array(0.0, 20.0, 30.0), $chart['compare']);
	pg_assert_same(null, pg_customer_value_month_chart(pg_customer_value_period_months($summary, '1'), '$'), 'one month draws no line');

	pg_assert_same('12', pg_customer_value_period_pick('bad', null));
	pg_assert_same('3', pg_customer_value_period_pick('bad', '3'));
	pg_assert_same('all', pg_customer_value_period_pick('all', '3'));
}

// The cohort table: newest first, the share of each cohort that ordered in
// each month after its first, nothing for a month not yet begun.
function test_customer_values_report_cohorts()
{
	$now = mktime(12, 0, 0, 6, 15, 2026);
	$summary = _cv_test_summary(array(
		_cv_test_order(1, mktime(12, 0, 0, 3, 3, 2026), 'a@x.com', 1000),
		_cv_test_order(2, mktime(12, 0, 0, 4, 3, 2026), 'a@x.com', 2000),
		_cv_test_order(3, mktime(12, 0, 0, 3, 20, 2026), 'b@x.com', 4000),
		_cv_test_order(4, mktime(12, 0, 0, 5, 20, 2026), 'c@x.com', 4000),
	), $now);
	$rows = pg_customer_value_cohort_rows($summary, 4);

	pg_assert_same(array('2026-06', '2026-05', '2026-04', '2026-03'), array_column($rows, 'month'));

	$march = $rows[3];
	pg_assert_same(2, $march['size']);
	pg_assert_same(lang(array('string' => '{var:1}%', 'vars' => pg_format_number(50, 1))), $march['shares'][0], 'April: one of two');
	pg_assert_same(lang(array('string' => '{var:1}%', 'vars' => pg_format_number(0, 1))), $march['shares'][2], 'June has begun');
	pg_assert_same(null, $march['shares'][3], 'July has not');

	pg_assert_same('', $rows[2]['shares'][0], 'an empty cohort shares nothing out');
	pg_assert_same(null, $rows[0]['shares'][0]);
}

// The cells' bounds at their edges, and the group each cell belongs to.
function test_customer_values_report_cell_bounds()
{
	pg_assert_same(0, pg_customer_value_cell_age(0));
	pg_assert_same(0, pg_customer_value_cell_age(30));
	pg_assert_same(1, pg_customer_value_cell_age(30.01));
	pg_assert_same(1, pg_customer_value_cell_age(90));
	pg_assert_same(2, pg_customer_value_cell_age(91));
	pg_assert_same(2, pg_customer_value_cell_age(180));
	pg_assert_same(3, pg_customer_value_cell_age(365));
	pg_assert_same(4, pg_customer_value_cell_age(365.5));

	pg_assert_same(0, pg_customer_value_cell_band(1));
	pg_assert_same(1, pg_customer_value_cell_band(2));
	pg_assert_same(1, pg_customer_value_cell_band(3));
	pg_assert_same(2, pg_customer_value_cell_band(4));

	// A customer whose last order is exactly 30 days old is in the first row.
	$now = mktime(12, 0, 0, 6, 15, 2026);
	$summary = _cv_test_summary(array(_cv_test_order(1, $now - 30 * 86400, 'a@x.com', 100), _cv_test_order(2, $now - 31 * 86400, 'b@x.com', 100)), $now);
	pg_assert_same(array(1, 100), $summary['cells'][0][0]);
	pg_assert_same(array(1, 100), $summary['cells'][1][0]);

	$groups = array();

	for ($age = 0; $age <= 4; $age++) {
		for ($band = 0; $band <= 2; $band++) {
			$groups[] = pg_customer_value_cell_group($age, $band);
		}
	}

	pg_assert_same(array('new', 'returning', 'loyal', 'new', 'returning', 'loyal', 'at_risk', 'returning', 'loyal', 'at_risk', 'at_risk', 'at_risk', 'lost', 'lost', 'lost'), $groups, 'all fifteen cells');
	pg_assert_same(array_keys(pg_customer_value_group_names()), array_keys(pg_customer_value_group_bounds()), 'every group states its bounds');
	pg_assert_same(array(), array_diff($groups, array_keys(pg_customer_value_group_names())), 'every cell has a named group');
}

// A reader without the contacts right sees the figures but no name and no
// order to open, whatever names were handed in.
function test_customer_values_report_names_hidden()
{
	$top = array(array(1002, 16000, 2), array(1007, 9000, 1));
	$orders = array(1002 => array('id' => 2, 'name' => 'Ayşe Yılmaz'), 1007 => array('id' => 7, 'name' => 'Can Demir'));

	$hidden = pg_customer_value_top_rows($top, $orders, false);
	pg_assert_same(array('', ''), array_column($hidden, 'name'));
	pg_assert_same(array(0, 0), array_column($hidden, 'order_id'));
	pg_assert_same(array(16000, 9000), array_column($hidden, 'value'));
	pg_assert_same(array(1, 2), array_column($hidden, 'rank'));

	$shown = pg_customer_value_top_rows($top, $orders, true);
	pg_assert_same(array('Ayşe Yılmaz', 'Can Demir'), array_column($shown, 'name'));
	pg_assert_same(array(2, 7), array_column($shown, 'order_id'));

	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_customer_report.php');
	pg_assert_contains('validate_contacts_access($user, true)', $screen, 'the screen asks for the contacts right');
	pg_assert_contains('pg_customer_value_top_names($summary)', $screen);
	pg_assert_true(strpos($screen, 'validate_ecommerce_report_access()') !== false, 'commerce reports right');
}

// orders.order_number has no unique index: an old site can hold two orders
// with one number. A top customer is kept by that number, so a number that
// stands for more than one order gives no name rather than another buyer's;
// only a counted order is read.
function test_customer_values_names_of_a_shared_number()
{
	$names = pg_customer_value_order_names_from_rows(array(
		array('id' => 2, 'order_number' => 1002, 'billing_first_name' => 'Ayşe', 'billing_last_name' => 'Yılmaz', 'billing_company' => ''),
		array('id' => 9, 'order_number' => 1007, 'billing_first_name' => 'Can', 'billing_last_name' => 'Demir', 'billing_company' => ''),
		array('id' => 31, 'order_number' => 1007, 'billing_first_name' => 'Elif', 'billing_last_name' => 'Şahin', 'billing_company' => ''),
		array('id' => 40, 'order_number' => 1010, 'billing_first_name' => '', 'billing_last_name' => '', 'billing_company' => 'Kodpen'),
	));

	pg_assert_same(array(1002 => array('id' => 2, 'name' => 'Ayşe Yılmaz'), 1010 => array('id' => 40, 'name' => 'Kodpen')), $names);

	list($sql, $params) = pg_customer_value_order_names_query(array(1002, '1007', 0, 1002));

	pg_assert_contains("status IN ('complete', 'exported')", $sql, 'only counted orders');
	pg_assert_contains('order_number IN (?, ?)', $sql);
	pg_assert_same(array(1002, 1007), $params);
}

// orders.order_number has no index: looked up by it, the names of a few
// dozen customers read every order of the shop at each opening of the
// report. The rebuild keeps the ids, and the names are read by them.
function test_customer_values_names_are_read_by_order_id()
{
	list($sql, $params) = pg_customer_value_order_names_query(array(1002 => 2, 1007 => 9), 'id');

	pg_assert_contains("status IN ('complete', 'exported')", $sql, 'still only counted orders');
	pg_assert_contains('AND (id IN (?, ?))', $sql, 'found by the primary key');
	pg_assert_true(strpos($sql, 'order_number IN') === false, 'not by the number');
	pg_assert_same(array(2, 9), $params);

	pg_assert_same(array(1002, 1007, 1002), pg_customer_value_top_numbers(array('top' => array('all' => array(array(1002, 16000, 2), array(1007, 9000, 1)), 'year' => array(array(1002, 16000, 2))))));

	$job = cv_test_function_source('pg_customer_value_job_run');
	pg_assert_contains("\$summary['top_orders'] = pg_customer_value_top_orders(\$summary);", $job, 'the rebuild keeps the ids');
	pg_assert_contains("!array_key_exists('top_orders', \$summary)) ? null", $job, 'a summary without them is rebuilt at the next run');

	$names = cv_test_function_source('pg_customer_value_top_names');
	pg_assert_contains("pg_customer_value_order_names_query(\$summary['top_orders'], 'id')", $names);

	$api = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/resources/reports.php');
	pg_assert_contains('pg_customer_value_top_names($summary)', $api, 'the API answers the same way');
}

// An order with no date (order_date 0, as a marketplace order without its
// modification time is written) is not placed in time: it was counted as a
// customer last seen in 1970, a "Lost customer", and made that customer's
// real first order a returning one. The pass's total already left it out,
// so the screen read more orders than it said there were.
function test_customer_values_undated_order_left_out()
{
	$now = mktime(12, 0, 0, 6, 15, 2026);
	$summary = _cv_test_summary(array(
		_cv_test_order(1, 0, 'a@x.com', 5000),
		_cv_test_order(2, $now - 10 * 86400, 'a@x.com', 3000),
	), $now);

	pg_assert_same(1, $summary['customers']);
	pg_assert_same(1, $summary['orders']);
	pg_assert_same(array(1, 3000), $summary['cells'][0][0], 'one order, ten days old');
	pg_assert_same(array(0, 0), $summary['cells'][4][0], 'nobody lost');
	pg_assert_same(array(1, 3000, 0, 0), $summary['months']['2026-06']);

	list($sql) = pg_customer_value_page_query(1700000000, 0, 0, 500, array());
	pg_assert_contains('(order_date > 0)', $sql, 'the walk reads what the total counts');
}

// A pass whose summary could not be written ends all the same; it is tried
// again after the interval, not at the next tick (it was due at once, so a
// failing write ran the whole rebuild on every tick of the general job).
function test_customer_values_failed_write_waits()
{
	$now = 1800000000;
	$idle = array('lease' => 0, 'started' => 0, 'done' => 0, 'total' => 0);

	pg_assert_true(pg_customer_value_due($idle, null, $now), 'no summary yet');
	pg_assert_true(pg_customer_value_due(array_merge($idle, array('started' => $now - 60)), $now - 10, $now), 'a pass under way goes on');
	pg_assert_false(pg_customer_value_due(array_merge($idle, array('saved' => 0, 'ended' => $now - 600)), null, $now), 'a failed write waits');
	pg_assert_false(pg_customer_value_due(array_merge($idle, array('saved' => 0, 'ended' => $now - 600)), $now - 2 * 86400, $now), 'also with an old summary');
	pg_assert_true(pg_customer_value_due(array_merge($idle, array('saved' => 0, 'ended' => $now - PG_CUSTOMER_VALUE_INTERVAL)), null, $now), 'tried again after the interval');
	pg_assert_true(pg_customer_value_due(array_merge($idle, array('saved' => 1, 'ended' => $now - 600)), $now - 2 * 86400, $now), 'an old summary is due');

	$job = cv_test_function_source('pg_customer_value_job_run');
	pg_assert_contains("'ended' => time()", $job, 'the end of a pass is kept');
}

// The source of a function.
function cv_test_function_source($name)
{
	$function = new ReflectionFunction($name);
	$lines = file($function->getFileName());

	return implode('', array_slice($lines, $function->getStartLine() - 1, $function->getEndLine() - $function->getStartLine() + 1));
}

// A web order charged in a market's currency keeps its total in it: it
// counts at its own rate in the customer's value, the months and the rhythm
// and lead figures that read the same rule, never as if it were base units.
function test_customer_values_a_market_order_counts_at_its_rate()
{
	$now = 1700000000;
	$euro = array('charged_currency' => 'EUR', 'charged_rate' => '40.00000000');

	pg_assert_same(200000, pg_customer_value_order_base(_cv_test_order(1, 100, 'a@x.com', 6000, $euro + array('refunded_amount' => 1000)), 'TRY'), '50.00 euros left at 40');
	pg_assert_same(5000, pg_customer_value_order_base(_cv_test_order(1, 100, 'a@x.com', 5000), 'TRY'), 'a base order as it is');
	pg_assert_same(0, pg_customer_value_order_base(_cv_test_order(1, 100, 'a@x.com', 5000, array('charged_currency' => 'EUR', 'charged_rate' => '0')), 'TRY'), 'no rate known');

	$summary = _cv_test_summary(array(
		_cv_test_order(1, $now - 20 * 86400, 'a@x.com', 10000),
		_cv_test_order(2, $now - 10 * 86400, 'a@x.com', 5000, $euro),
	), $now);

	pg_assert_same(210000, $summary['top']['all'][0][1], 'the customer is worth 100.00 and 50.00 euros at 40');
	pg_assert_same(array(), $summary['apart'], 'no web order is left out');

	list($sql) = pg_customer_value_page_query($now, 0, 0, 500, array('charged_currency', 'charged_rate'));
	pg_assert_contains('charged_currency', $sql, 'the walk reads the currency');
	pg_assert_false(strpos($sql, 'AS charged_currency'), 'read as it is stored');
	list($sql) = pg_customer_value_page_query($now, 0, 0, 500, array());
	pg_assert_contains("'' AS charged_currency, 0 AS charged_rate", $sql, 'a site without the columns reads base');

	$customer = pg_customer_rhythm_customer(array(_cv_test_order(1, $now - 86400, 'a@x.com', 5000, $euro)), null, $now);
	pg_assert_same(200000, $customer['average'], 'the rhythm\'s average order');

	$lead = pg_lead_customer_read(array('at' => 1000, 'detail' => 'order', 'ref_id' => 1), _cv_test_order(1, 1000, 'a@x.com', 5000, $euro), array());
	pg_assert_same(200000, $lead['revenue'], 'the lead sources revenue');
}

// "Total spent" of the contact group rule, the assistant's customer search
// and the Mailchimp customer is the Customers Report's: less the refunds.
function test_customer_values_total_spent_is_less_the_refunds()
{
	pg_assert_same('o.total', pg_customer_value_order_amount_sql('o', false), 'a site without the column');
	pg_assert_same('GREATEST(0, CAST(o.total AS SIGNED) - CAST(COALESCE(o.refunded_amount, 0) AS SIGNED))', pg_customer_value_order_amount_sql('o', true));

	foreach (array('includes/fn/audiences.php' => "'orders'", 'mailchimp.php' => "'orders'", 'includes/workspace/search_ai.php' => "'o'") as $file => $table) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);

		pg_assert_contains('pg_order_base_sql(pg_customer_value_order_amount_sql(' . $table . ", pg_schema_has('orders', 'refunded_amount'))", $source, $file);
	}

	pg_assert_contains('ws_search_ai_customer_sql($query, $filter, $page, $offset, $spent, ', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/search_ai.php'));
}
