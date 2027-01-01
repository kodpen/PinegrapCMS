<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the first and last touch of a lead or a customer and the Lead
 * sources report (includes/fn/lead_touch.php): which visits are the touches,
 * when a contact becomes a lead or a customer, the report's choices, groups,
 * totals and shares; and the pins: the acts' save paths, the report screen,
 * its Excel and its menu entry.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/lead_touch.php');

function test_lead_touch_pick_first_and_last_before_the_act()
{
	$visits = array(
		array('id' => 7, 'started_at' => 300),
		array('id' => 3, 'started_at' => 100),
		array('id' => 9, 'started_at' => 900),
		array('id' => 5, 'started_at' => 300),
	);

	pg_assert_same(array('first' => 3, 'last' => 7), pg_lead_touch_pick($visits, 500), 'the visit after the act is no touch; same second: the higher id is the later');
	pg_assert_same(array('first' => 3, 'last' => 9), pg_lead_touch_pick($visits, 900), 'a visit started at the act counts');
	pg_assert_same(array('first' => 3, 'last' => 3), pg_lead_touch_pick($visits, 100), 'one visit is both touches');
	pg_assert_same(null, pg_lead_touch_pick($visits, 50), 'no visit before the act');
	pg_assert_same(null, pg_lead_touch_pick(array(), 500), 'no visit at all');
	pg_assert_same(null, pg_lead_touch_pick(array(array('id' => 4, 'started_at' => 0)), 500), 'a visit without a time');
}

function test_lead_touch_acts()
{
	pg_assert_same(PG_LEAD_JOURNEY_LEAD, pg_lead_touch_act_kind('form'));
	pg_assert_same(PG_LEAD_JOURNEY_LEAD, pg_lead_touch_act_kind('booking'));
	pg_assert_same(PG_LEAD_JOURNEY_CUSTOMER, pg_lead_touch_act_kind('order'));
	pg_assert_same(PG_LEAD_JOURNEY_CUSTOMER, pg_lead_touch_act_kind('invoice'));
	pg_assert_same(0, pg_lead_touch_act_kind('sign_in'), 'a sign-in makes nobody a lead');
	pg_assert_same(null, pg_lead_journey_row_kind(array('kind' => PG_LEAD_JOURNEY_LEAD, 'detail' => 'form')), 'no journey row of its own: the form is one');
	pg_assert_same(null, pg_lead_journey_row_kind(array('kind' => PG_LEAD_JOURNEY_CUSTOMER, 'detail' => 'order')));
}

function test_lead_touch_verdict_order()
{
	$facts = array('kind' => PG_LEAD_JOURNEY_LEAD, 'contact_id' => 12, 'staff' => false, 'marked' => false, 'earlier' => false, 'touches' => array('first' => 1, 'last' => 2));

	pg_assert_same('mark', pg_lead_touch_verdict($facts));
	pg_assert_same('not_an_act', pg_lead_touch_verdict(array('kind' => 0) + $facts));
	pg_assert_same('no_contact', pg_lead_touch_verdict(array('contact_id' => 0) + $facts));
	pg_assert_same('panel_user', pg_lead_touch_verdict(array('staff' => true) + $facts), 'staff are never counted');
	pg_assert_same('already', pg_lead_touch_verdict(array('marked' => true) + $facts), 'a contact becomes a lead once');
	pg_assert_same('not_first', pg_lead_touch_verdict(array('earlier' => true) + $facts), 'a second form is no new lead');
	pg_assert_same('no_visit', pg_lead_touch_verdict(array('touches' => null) + $facts), 'without a tied visit there is no touch');
	pg_assert_same('panel_user', pg_lead_touch_verdict(array('staff' => true, 'marked' => true, 'touches' => null) + $facts), 'the first reason wins');
}

function test_lead_touch_choices()
{
	pg_assert_same('campaign', pg_lead_sources_choice('campaign', array('channel', 'campaign', 'landing_page')));
	pg_assert_same('channel', pg_lead_sources_choice('', array('channel', 'campaign', 'landing_page')), 'empty: the first');
	pg_assert_same('channel', pg_lead_sources_choice(array('x'), array('channel', 'campaign')), 'not a string');
	pg_assert_same('first', pg_lead_sources_choice('middle', array('first', 'last')));
}

function test_lead_touch_group_by_channel()
{
	$rows = array(
		array('kind' => PG_LEAD_JOURNEY_LEAD, 'channel' => 'organic', 'campaign' => '', 'landing_page' => '/', 'converted' => true, 'revenue' => 0),
		array('kind' => PG_LEAD_JOURNEY_LEAD, 'channel' => 'organic', 'campaign' => '', 'landing_page' => '/blog', 'converted' => false, 'revenue' => 0),
		array('kind' => PG_LEAD_JOURNEY_LEAD, 'channel' => 'paid', 'campaign' => 'spring', 'landing_page' => '/', 'converted' => false, 'revenue' => 0),
		array('kind' => PG_LEAD_JOURNEY_CUSTOMER, 'channel' => 'organic', 'campaign' => '', 'landing_page' => '/', 'converted' => false, 'revenue' => 12550),
		array('kind' => PG_LEAD_JOURNEY_CUSTOMER, 'channel' => 'email', 'campaign' => 'news', 'landing_page' => '/shop', 'converted' => false, 'revenue' => 4000),
		array('kind' => PG_LEAD_JOURNEY_CUSTOMER, 'channel' => null, 'campaign' => null, 'landing_page' => null, 'converted' => false, 'revenue' => 100),
	);

	$groups = pg_lead_sources_group($rows, 'channel');

	pg_assert_same(array('organic', 'paid', '', 'email'), array_column($groups, 'key'), 'most leads first, then most customers, then by name');
	pg_assert_same(array('key' => 'organic', 'gone' => false, 'leads' => 2, 'converted' => 1, 'customers' => 1, 'revenue' => 12550, 'share' => 50), $groups[0]);
	pg_assert_same(0, $groups[1]['share'], 'no lead became a customer');
	pg_assert_same(null, $groups[3]['share'], 'no lead: no share');
	pg_assert_same('', $groups[2]['key'], 'a trimmed visit groups as not known');

	$totals = pg_lead_sources_totals($groups);

	pg_assert_same(array('leads' => 3, 'converted' => 1, 'customers' => 3, 'revenue' => 16650, 'share' => 33), $totals);
	pg_assert_same(array('leads' => 0, 'converted' => 0, 'customers' => 0, 'revenue' => 0, 'share' => null), pg_lead_sources_totals(array()));

	$pages = pg_lead_sources_group($rows, 'landing_page');

	pg_assert_same('/', $pages[0]['key']);
	pg_assert_same(2, $pages[0]['leads'], 'two leads landed on the home page');
	pg_assert_same(1, $pages[0]['customers']);
}

function test_lead_touch_share_rounds()
{
	pg_assert_same(67, pg_lead_sources_share(2, 3));
	pg_assert_same(100, pg_lead_sources_share(3, 3));
	pg_assert_same(null, pg_lead_sources_share(0, 0));
}

function test_lead_touch_save_paths_pinned()
{
	$form = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/form_gives.php');
	$order = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/submit_order.php');
	$booking = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/bookings.php');
	$invoice = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/erp/settlement.php');

	pg_assert_contains("pg_lead_became('form'", $form, 'a form sent');
	pg_assert_true(strpos($form, "pg_lead_tie('form'") < strpos($form, "pg_lead_became('form'"), 'after the tie, so the visits tied back are its touches');
	pg_assert_contains("pg_lead_became('order'", $order, 'an order placed');
	pg_assert_true(strpos($order, "pg_lead_tie('order'") < strpos($order, "pg_lead_became('order'"), 'after the tie');
	pg_assert_contains('pg_lead_became_booking(', $booking, 'a booking made on the site');
	pg_assert_contains('pg_lead_became_invoice($invoice_id)', $invoice, 'a sales invoice paid in full');
}

function test_lead_touch_screen_pinned()
{
	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/lead_sources.php');
	$menu = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/output.php');
	$help = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/get_help_url.php');

	pg_assert_contains('validate_visitors_access($user)', $screen, 'the visitor reports\' gate');
	pg_assert_contains('pg_xlsx_write_plain(', $screen, 'Excel as the other reports build it');
	pg_assert_contains('pg-report-tools', $screen);
	pg_assert_contains('pg_report_figures_html(', $screen);
	pg_assert_contains('pg-report-frame', $screen);
	pg_assert_contains("lang('The figures count only visitors who accepted marketing cookies.')", $screen);
	pg_assert_contains("/lead_sources.php", $menu, 'listed under Visitors');
	pg_assert_contains("case 'lead_sources.php':", $menu, 'the Visitors menu is the active one');
	pg_assert_contains("'lead_sources'", $help, 'a help row');
}

function test_lead_touch_became_runs_under_the_contacts_lock()
{
	$name = pg_lead_became_lock_name(42, PG_LEAD_JOURNEY_LEAD, 'shop_db');

	pg_assert_true(strlen($name) <= 64, 'a lock name has at most 64 characters');
	pg_assert_true($name !== pg_lead_became_lock_name(42, PG_LEAD_JOURNEY_CUSTOMER, 'shop_db'), 'a lead and a customer mark lock apart');
	pg_assert_true($name !== pg_lead_became_lock_name(42, PG_LEAD_JOURNEY_LEAD, 'other_db'), 'two sites on one server lock apart');

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/lead_touch.php');
	$body = substr($source, strpos($source, 'function pg_lead_became($act'));
	pg_assert_true(strpos($body, 'GET_LOCK') !== false && strpos($body, 'GET_LOCK') < strpos($body, 'FROM contact_journey'), 'the check and the write run under the lock');
	pg_assert_contains('RELEASE_LOCK', $body);
}

function test_lead_touch_a_cancelled_booking_is_no_earlier_act()
{
	$counted = pg_lead_touch_booking_statuses();

	pg_assert_false(in_array('held', $counted, true), 'a hold is no booking yet');
	pg_assert_false(in_array('cancelled', $counted, true), 'an abandoned deposit hold ends cancelled: no booking, as a cancelled order is none');
	pg_assert_true(in_array('requested', $counted, true) && in_array('confirmed', $counted, true) && in_array('done', $counted, true));
	pg_assert_contains('pg_lead_touch_booking_statuses()', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/lead_touch.php'));
}

function test_lead_touch_a_trimmed_visit_is_not_known_under_campaign()
{
	$rows = array(
		array('kind' => PG_LEAD_JOURNEY_LEAD, 'channel' => 'direct', 'campaign' => '', 'landing_page' => '/', 'converted' => false, 'revenue' => 0, 'gone' => false),
		array('kind' => PG_LEAD_JOURNEY_LEAD, 'channel' => '', 'campaign' => '', 'landing_page' => '', 'converted' => false, 'revenue' => 0, 'gone' => true),
		array('kind' => PG_LEAD_JOURNEY_LEAD, 'channel' => '', 'campaign' => '', 'landing_page' => '', 'converted' => false, 'revenue' => 0, 'gone' => true),
	);

	$groups = pg_lead_sources_group($rows, 'campaign');

	pg_assert_same(2, count($groups), 'a visit without a campaign and a trimmed visit are two rows');
	pg_assert_same(array('', ''), array_column($groups, 'key'));
	pg_assert_same(array(true, false), array_column($groups, 'gone'), 'the trimmed one has more leads here');
	pg_assert_same(2, $groups[0]['leads']);
	pg_assert_same(1, count(pg_lead_sources_group($rows, 'landing_page')) - 1, 'by landing page as before');
}

function test_lead_touch_report_counts_a_contacts_first_row_of_a_kind()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/lead_touch.php');
	$body = substr($source, strpos($source, 'function pg_lead_sources_read('));

	pg_assert_contains('NOT EXISTS (SELECT 1 FROM contact_journey e WHERE e.contact_id = j.contact_id AND e.kind = j.kind', $body, 'a merged contact holding two lead rows is one lead');
	pg_assert_contains('v.id AS visit_id', $body, 'a trimmed visit is marked');
}

function test_lead_touch_became_customer_only_at_or_after_the_lead()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/lead_touch.php');
	$body = substr($source, strpos($source, 'function pg_lead_sources_read('));

	pg_assert_contains("\$converted = \$converted || (\$at >= (int) \$row['at']);", $body, 'a contact who bought first and sent a form later did not become a customer since');
}

function test_lead_touch_customer_read_a_counting_first_order()
{
	$row = array('at' => 1000, 'detail' => 'order', 'ref_id' => 5);
	$own = array('id' => 5, 'status' => 'complete', 'cancelled_at' => 0, 'total' => 4000, 'refunded_amount' => 0, 'order_date' => 1000);

	pg_assert_same(array('at' => 1000, 'revenue' => 4000), pg_lead_customer_read($row, $own, array()), 'a counting first order is the customer and its total the revenue');
	pg_assert_same(array('at' => 1000, 'revenue' => 4000), pg_lead_customer_read($row, array('status' => 'exported') + $own, array()), 'exported counts');
}

function test_lead_touch_customer_read_a_cancelled_or_fully_refunded_first_order()
{
	$row = array('at' => 1000, 'detail' => 'order', 'ref_id' => 5);
	$own = array('id' => 5, 'status' => 'complete', 'cancelled_at' => 0, 'total' => 4000, 'refunded_amount' => 0, 'order_date' => 1000);

	pg_assert_same(null, pg_lead_customer_read($row, array('cancelled_at' => 1200) + $own, array()), 'a cancelled first order makes no customer');
	pg_assert_same(null, pg_lead_customer_read($row, array('refunded_amount' => 4000) + $own, array()), 'a first order refunded in full makes no customer');
	pg_assert_same(null, pg_lead_customer_read($row, array('refunded_amount' => 4000, 'total' => 4000, 'cancelled_at' => 0) + $own, array(
		array('id' => 9, 'status' => 'complete', 'cancelled_at' => 1500, 'total' => 900, 'refunded_amount' => 0, 'order_date' => 1400),
		array('id' => 8, 'status' => 'incomplete', 'cancelled_at' => 0, 'total' => 900, 'refunded_amount' => 0, 'order_date' => 1300),
	)), 'later orders that do not count take nothing over');
}

function test_lead_touch_customer_read_a_partly_refunded_first_order()
{
	$row = array('at' => 1000, 'detail' => 'order', 'ref_id' => 5);
	$own = array('id' => 5, 'status' => 'complete', 'cancelled_at' => 0, 'total' => 4000, 'refunded_amount' => 1500, 'order_date' => 1000);

	pg_assert_same(array('at' => 1000, 'revenue' => 2500), pg_lead_customer_read($row, $own, array()), 'a partial refund keeps the customer; revenue less the refund');
}

function test_lead_touch_customer_read_a_later_counting_order_takes_over()
{
	$row = array('at' => 1000, 'detail' => 'order', 'ref_id' => 5);
	$own = array('id' => 5, 'status' => 'complete', 'cancelled_at' => 1100, 'total' => 4000, 'refunded_amount' => 0, 'order_date' => 1000);
	$others = array(
		array('id' => 12, 'status' => 'complete', 'cancelled_at' => 0, 'total' => 700, 'refunded_amount' => 0, 'order_date' => 3000),
		array('id' => 5, 'status' => 'complete', 'cancelled_at' => 1100, 'total' => 4000, 'refunded_amount' => 0, 'order_date' => 1000),
		array('id' => 11, 'status' => 'exported', 'cancelled_at' => 0, 'total' => 2000, 'refunded_amount' => 500, 'order_date' => 2000),
		array('id' => 10, 'status' => 'complete', 'cancelled_at' => 0, 'total' => 900, 'refunded_amount' => 900, 'order_date' => 1500),
		array('id' => 4, 'status' => 'complete', 'cancelled_at' => 0, 'total' => 100, 'refunded_amount' => 0, 'order_date' => 900),
	);

	pg_assert_same(array('at' => 2000, 'revenue' => 1500), pg_lead_customer_read($row, $own, $others), 'the next counting order after the first takes the row over, with its own amount');
	pg_assert_same(array('at' => 1000, 'revenue' => 4000), pg_lead_customer_read($row, array('cancelled_at' => 0) + $own, $others), 'an undone cancel brings the first order back');
}

function test_lead_touch_customer_read_as_written()
{
	pg_assert_same(array('at' => 1000, 'revenue' => 0), pg_lead_customer_read(array('at' => 1000, 'detail' => 'invoice', 'ref_id' => 3), null, array()), 'a paid-invoice row stays, with no revenue');
	pg_assert_same(array('at' => 1000, 'revenue' => 0), pg_lead_customer_read(array('at' => 1000, 'detail' => 'order', 'ref_id' => 3), null, array()), 'an order that is gone is read as written');
}

function test_lead_touch_report_judges_the_customer_rows_at_read()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/lead_touch.php');
	$body = substr($source, strpos($source, 'function pg_lead_sources_read('));

	pg_assert_contains('pg_lead_customer_read(', $body, 'each customer row is judged by its order');
	pg_assert_contains('$counted = pg_lead_order_counts_sql();', $body, 'a row before the period is read when a counting order of the period may take it over');
}

function test_lead_touch_a_deposit_booking_paid_makes_a_lead()
{
	pg_assert_same(array('site', 'link'), pg_lead_touch_booking_sources(), 'a booking made on the site or through a booking link is the person\'s own act');

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/booking_deposits.php');
	$body = substr($source, strpos($source, 'function pg_booking_deposit_mark_paid('));
	$body = substr($body, 0, strpos($body, "\n}\n"));

	pg_assert_contains('pg_lead_became_booking(', $body, 'a deposit hold paid becomes a booking without pg_booking_confirm(): it makes the lead too, or the next form finds it as an earlier act and makes none');
	pg_assert_contains('pg_lead_touch_booking_sources()', $body, 'only a booking the person made on the site');
	pg_assert_contains('pg_lead_touch_booking_sources()', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/bookings.php'), 'pg_booking_confirm() asks the same sources');
}

function test_lead_touch_an_order_the_payment_service_completed_makes_a_customer()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/order_completion.php');
	$body = substr($source, strpos($source, 'function pg_order_complete_from_payment('));
	$body = substr($body, 0, strpos($body, "\n}\n"));

	pg_assert_contains("pg_lead_became('order'", $body, 'PayTR and a callback that beat the return complete the order here: its contact becomes a customer');

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/submit_order.php');
	$branch = substr($source, strpos($source, 'if ($order_number === null) {'));
	$branch = substr($branch, 0, strpos($branch, 'exit();'));

	pg_assert_contains('pg_lead_order_return($completed_order_id)', $branch, 'the visitor\'s return after the callback completed the order still ties the browser and marks the customer');

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/lead_touch.php');
	$body = substr($source, strpos($source, 'function pg_lead_order_return('));
	$body = substr($body, 0, strpos($body, "\n}\n"));
	pg_assert_true(strpos($body, "pg_lead_tie('order'") !== false && strpos($body, "pg_lead_tie('order'") < strpos($body, "pg_lead_became('order'"), 'the browser is tied first, so its visits are the touches');
}

// Runs pg_lead_touch_earlier() for a lead act of contact 12 (user 5) over
// the given bookings (id, status, source) and complete form ids, with the
// database stubbed in a separate PHP: the query's own status, source and
// "not this act" conditions are applied to the rows. Returns the verdict
// the act gets, or null when PHP cannot be started again.
function lead_touch_test_earlier_verdict($act, $ref_id, array $bookings, array $forms)
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgleadearlier');

	if ($file === false) {
		return null;
	}

	$script = <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);

function pg_booking_ready() { return true; }
function pg_schema_has($table, $column = null) { return true; }

function lead_touch_stub_in($sql, $column)
{
	if (!preg_match('/\b' . $column . " IN \\(([^)]*)\\)/", $sql, $match)) {
		return null;
	}

	return array_map(function ($value) { return trim($value, " '"); }, explode(',', $match[1]));
}

function lead_touch_stub_not($sql)
{
	return preg_match("/id <> '(\\d+)'/", $sql, $match) ? (int) $match[1] : 0;
}

function db_values($sql)
{
	if (strpos($sql, 'FROM user WHERE user_contact') !== false) {
		return array(5);
	}

	throw new Exception('unexpected db_values: ' . $sql);
}

function db_value($sql)
{
	$not = lead_touch_stub_not($sql);

	if (strpos($sql, 'FROM forms') !== false) {
		return count(array_filter($GLOBALS['forms'], function ($id) use ($not) { return $id !== $not; }));
	}

	if (strpos($sql, 'FROM bookings') !== false) {
		$statuses = lead_touch_stub_in($sql, 'status');
		$sources = lead_touch_stub_in($sql, 'source');

		return count(array_filter($GLOBALS['bookings'], function ($row) use ($not, $statuses, $sources) {
			return ($row[0] !== $not)
				&& (($statuses === null) || in_array($row[1], $statuses, true))
				&& (($sources === null) || in_array($row[2], $sources, true));
		}));
	}

	throw new Exception('unexpected db_value: ' . $sql);
}

require dirname($pg_dir) . '/tests/helpers/contact_account_plain.php';
require $pg_dir . '/../tests/helpers/contact_since_none.php';
require $pg_dir . '/includes/fn/lead_touch.php';

$facts = array('kind' => PG_LEAD_JOURNEY_LEAD, 'contact_id' => 12, 'staff' => false, 'marked' => false, 'touches' => array('first' => 1, 'last' => 2));
$facts['earlier'] = pg_lead_touch_earlier(PG_LEAD_JOURNEY_LEAD, 12, $GLOBALS['act'], $GLOBALS['ref_id']);

echo json_encode(array('verdict' => pg_lead_touch_verdict($facts)));
PHP;

	file_put_contents($file, '<?php' . "\n"
		. '$pg_dir = ' . var_export(PG_FUNCTIONS_DIR, true) . ";\n"
		. '$GLOBALS[\'act\'] = ' . var_export((string) $act, true) . ";\n"
		. '$GLOBALS[\'ref_id\'] = ' . var_export((int) $ref_id, true) . ";\n"
		. '$GLOBALS[\'bookings\'] = ' . var_export($bookings, true) . ";\n"
		. '$GLOBALS[\'forms\'] = ' . var_export($forms, true) . ";\n"
		. $script . "\n");

	$lines = array();
	$code = 1;
	@exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=stderr -d error_reporting=-1 ' . escapeshellarg($file) . ' 2>&1', $lines, $code);
	@unlink($file);

	$result = json_decode(implode("\n", $lines), true);

	if (($code !== 0) || !is_array($result) || !isset($result['verdict'])) {
		return 'error: ' . implode("\n", $lines);
	}

	return $result['verdict'];
}

// A booking staff made in the panel or through the API makes no lead, so it
// is no earlier lead act either: the person's later form or own site booking
// still makes the lead. A booking the person made on the site stays one.
function test_lead_touch_a_staff_booking_is_no_earlier_act()
{
	$panel = array(array(40, 'confirmed', 'panel'));

	$verdict = lead_touch_test_earlier_verdict('form', 70, $panel, array(70));

	if ($verdict === null) {
		pg_assert_true(true, 'PHP cannot be started again here');
		return;
	}

	pg_assert_same('mark', $verdict, 'a panel booking, then the person\'s form');
	pg_assert_same('mark', lead_touch_test_earlier_verdict('form', 70, array(array(40, 'done', 'api')), array(70)), 'an API booking, then the person\'s form');
	pg_assert_same('not_first', lead_touch_test_earlier_verdict('form', 70, array(array(40, 'confirmed', 'site')), array(70)), 'a site booking, then a form');
	pg_assert_same('not_first', lead_touch_test_earlier_verdict('form', 70, array(array(40, 'requested', 'link')), array(70)), 'a booking-link booking, then a form');
	pg_assert_same('mark', lead_touch_test_earlier_verdict('booking', 41, array(array(40, 'confirmed', 'panel'), array(41, 'confirmed', 'site')), array()), 'a panel booking, then the person\'s own site booking');
	pg_assert_same('not_first', lead_touch_test_earlier_verdict('booking', 41, array(array(40, 'cancelled', 'site'), array(39, 'confirmed', 'site'), array(41, 'confirmed', 'site')), array()), 'an earlier site booking still counts');
	pg_assert_same('mark', lead_touch_test_earlier_verdict('booking', 41, array(array(40, 'cancelled', 'site'), array(41, 'confirmed', 'site')), array()), 'a cancelled booking is still none');
}

// Runs pg_lead_became() for contact 12 over a stubbed database in a separate
// PHP: each step is an order (id, at) that is complete before it asks, at
// the order's own time when given, else now. The visits tied to the
// contact are id => started_at. Returns the verdicts and the journey rows
// written, or null when PHP cannot be started again.
function lead_touch_test_order_steps(array $visits, array $steps)
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgleadorder');

	if ($file === false) {
		return null;
	}

	$script = <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);

$GLOBALS['orders'] = array();
$GLOBALS['journey'] = array();

function pg_lead_ready() { return true; }
function pg_schema_has($table, $column = null) { return true; }
function e($value) { return (string) $value; }

function db_value($sql)
{
	if (strpos($sql, 'GET_LOCK') !== false || strpos($sql, 'RELEASE_LOCK') !== false) {
		return 1;
	}

	if (strpos($sql, 'FROM contact_journey') !== false) {
		return count($GLOBALS['journey']);
	}

	if (strpos($sql, 'FROM orders') !== false) {
		$not = preg_match("/id <> '(\\d+)'/", $sql, $match) ? (int) $match[1] : 0;

		return count(array_filter($GLOBALS['orders'], function ($id) use ($not) { return $id !== $not; }));
	}

	if (strpos($sql, 'FROM erp_invoices') !== false) {
		return 0;
	}

	throw new Exception('unexpected db_value: ' . $sql);
}

function db_items($sql)
{
	if (strpos($sql, 'user.user_contact') !== false) {
		return array();
	}

	if (strpos($sql, 'FROM lead_visits') === false || !preg_match("/started_at <= '(\\d+)'/", $sql, $match)) {
		throw new Exception('unexpected db_items: ' . $sql);
	}

	$rows = array();

	foreach ($GLOBALS['visits'] as $id => $started) {
		if ($started <= (int) $match[1]) {
			$rows[] = array('id' => $id, 'started_at' => $started);
		}
	}

	return $rows;
}

function db_q($sql, array $values)
{
	if (strpos($sql, 'INSERT INTO contact_journey') === false) {
		throw new Exception('unexpected db_q: ' . $sql);
	}

	$GLOBALS['journey'][] = array('at' => (int) $values[2], 'ref_id' => (int) $values[3], 'first' => (int) $values[5], 'last' => (int) $values[6]);

	return true;
}

require dirname($pg_dir) . '/tests/helpers/contact_account_plain.php';
require $pg_dir . '/../tests/helpers/contact_since_none.php';
require $pg_dir . '/includes/fn/lead_touch.php';

$verdicts = array();

foreach ($GLOBALS['steps'] as $step) {
	$GLOBALS['orders'][] = (int) $step[0];
	$verdicts[] = pg_lead_became('order', 12, (int) $step[0], $step[1]);
}

echo json_encode(array('verdicts' => $verdicts, 'journey' => $GLOBALS['journey']));
PHP;

	file_put_contents($file, '<?php' . "\n"
		. '$pg_dir = ' . var_export(PG_FUNCTIONS_DIR, true) . ";\n"
		. '$GLOBALS[\'visits\'] = ' . var_export($visits, true) . ";\n"
		. '$GLOBALS[\'steps\'] = ' . var_export($steps, true) . ";\n"
		. $script . "\n");

	$lines = array();
	$code = 1;
	@exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=stderr -d error_reporting=-1 ' . escapeshellarg($file) . ' 2>&1', $lines, $code);
	@unlink($file);

	$result = json_decode(implode("\n", $lines), true);

	if (($code !== 0) || !is_array($result) || !isset($result['verdicts'])) {
		return array('verdicts' => array('error: ' . implode("\n", $lines)), 'journey' => array());
	}

	return $result;
}

// The body of a function in a source file, up to its closing brace.
function lead_touch_test_function_body($path, $name)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . $path);
	$start = strpos($source, 'function ' . $name . '(');

	if ($start === false) {
		return '';
	}

	$body = substr($source, $start);
	$end = strpos($body, "\n}\n");

	return ($end === false) ? $body : substr($body, 0, $end);
}

// A counter sale (Create Order, POST /orders) to a contact who came through
// the site makes the contact a customer, after the order takes its contact
// and before the ERP invoice; the browser is staff's, so nothing is tied.
function test_lead_touch_a_counter_sale_makes_a_customer()
{
	$body = lead_touch_test_function_body('/includes/fn/local_order.php', 'pg_local_order_complete');
	$asks = strpos($body, "pg_lead_became('order'");

	pg_assert_true($asks !== false, 'a counter sale asks');
	pg_assert_true($asks > strpos($body, 'contact_id = \'" . (int) $contact_id'), 'after the order takes its contact');
	pg_assert_true($asks < strpos($body, 'erp_invoice_from_order('), 'before the ERP invoice, so the row is the order\'s');
	pg_assert_true($asks < strpos($body, 'if (!$erp) {'), 'with the ERP off too');
	pg_assert_true(strpos($body, "pg_lead_tie(") === false, 'no visit is tied: the browser is not the person\'s');
	pg_assert_true((bool) preg_match('/if \(\(\$contact_id > 0\)[^{]*\{\s*pg_lead_became\(\'order\'/', $body), 'a walk-in sale (no contact) does not ask');

	$tied = lead_touch_test_order_steps(array(7 => 1000), array(array(100, null), array(101, null)));

	if ($tied === null) {
		pg_assert_true(true, 'PHP cannot be started again here');
		return;
	}

	pg_assert_same(array('mark', 'already'), $tied['verdicts'], 'a counter sale with a tied visit, then a site order');
	pg_assert_same(100, $tied['journey'][0]['ref_id'] ?? 0, 'the row is the counter sale\'s');

	$untied = lead_touch_test_order_steps(array(), array(array(100, null), array(101, null)));
	pg_assert_same(array('no_visit', 'not_first'), $untied['verdicts'], 'with no tied visit no row; the later site order is not the first');
	pg_assert_same(array(), $untied['journey']);
}

// A marketplace order of a contact who came through the site makes the
// contact a customer at the order's date (a first connection imports
// months-old orders), from the visits up to that date.
function test_lead_touch_a_marketplace_order_makes_a_customer_at_its_date()
{
	$body = lead_touch_test_function_body('/includes/api/outbound/orders.php', 'mp_order_write');
	$asks = strpos($body, "pg_lead_became('order'");

	pg_assert_true($asks !== false, 'a marketplace order asks');
	pg_assert_true($asks > strpos($body, 'INSERT INTO orders'), 'once the order is written');
	pg_assert_contains("pg_lead_became('order', (int)\$contact_id, \$order_id, (int)\$order_date)", $body, 'at the order\'s date');
	pg_assert_true(strpos($body, "pg_lead_tie(") === false, 'no visit is tied');

	$dated = lead_touch_test_order_steps(array(7 => 1000, 8 => 1500, 9 => 3000), array(array(200, 2000), array(201, null)));

	if ($dated === null) {
		pg_assert_true(true, 'PHP cannot be started again here');
		return;
	}

	pg_assert_same(array('mark', 'already'), $dated['verdicts'], 'a marketplace order with a tied visit, then a site order');
	pg_assert_same(array('at' => 2000, 'ref_id' => 200, 'first' => 7, 'last' => 8), $dated['journey'][0] ?? array(), 'the order\'s date; a visit after it is no touch');

	$later = lead_touch_test_order_steps(array(9 => 3000), array(array(200, 2000), array(201, null)));
	pg_assert_same(array('no_visit', 'not_first'), $later['verdicts'], 'only a visit after the order\'s date: no row; the later site order is not the first');
}

// The repair of the contacts passed over reads each record as an act: which
// records make a lead or a customer, and at which moment.
function test_lead_touch_repair_act_reads_each_record()
{
	pg_assert_same(array('act' => 'form', 'id' => 4, 'kind' => PG_LEAD_JOURNEY_LEAD, 'at' => 500), pg_lead_repair_act(array('act' => 'form', 'id' => 4, 'complete' => 1, 'at' => 500)), 'a complete form at its sending');
	pg_assert_same(null, pg_lead_repair_act(array('act' => 'form', 'id' => 4, 'complete' => 0, 'at' => 500)), 'an incomplete form is no act');
	pg_assert_same(500, pg_lead_repair_act(array('act' => 'booking', 'id' => 5, 'status' => 'confirmed', 'source' => 'site', 'created_at' => 500, 'paid_at' => 0))['at'], 'a site booking at its making');
	pg_assert_same(800, pg_lead_repair_act(array('act' => 'booking', 'id' => 5, 'status' => 'confirmed', 'source' => 'link', 'created_at' => 500, 'paid_at' => 800))['at'], 'a deposit booking at its paid deposit');
	pg_assert_same(null, pg_lead_repair_act(array('act' => 'booking', 'id' => 5, 'status' => 'confirmed', 'source' => 'panel', 'created_at' => 500)), 'a booking staff made is no lead act');
	pg_assert_same(null, pg_lead_repair_act(array('act' => 'booking', 'id' => 5, 'status' => 'held', 'source' => 'site', 'created_at' => 500)), 'a hold is no booking yet');
	pg_assert_same(null, pg_lead_repair_act(array('act' => 'booking', 'id' => 5, 'status' => 'cancelled', 'source' => 'site', 'created_at' => 500)), 'a cancelled booking counts for nothing');
	pg_assert_same(array('act' => 'order', 'id' => 6, 'kind' => PG_LEAD_JOURNEY_CUSTOMER, 'at' => 700), pg_lead_repair_act(array('act' => 'order', 'id' => 6, 'status' => 'exported', 'at' => 700)), 'an exported order at its date');
	pg_assert_same(null, pg_lead_repair_act(array('act' => 'order', 'id' => 6, 'status' => 'cancelled', 'at' => 700)), 'a cancelled order is no act');
	pg_assert_same(900, pg_lead_repair_act(array('act' => 'invoice', 'id' => 7, 'direction' => 'sales', 'doc_type' => 'invoice', 'status' => 'paid', 'settled_at' => 900, 'updated_at' => 950))['at'], 'a paid invoice at its last settlement');
	pg_assert_same(950, pg_lead_repair_act(array('act' => 'invoice', 'id' => 7, 'direction' => 'sales', 'doc_type' => 'invoice', 'status' => 'paid', 'settled_at' => 0, 'updated_at' => 950))['at'], 'with no settlement known, its last change');
	pg_assert_same(null, pg_lead_repair_act(array('act' => 'invoice', 'id' => 7, 'direction' => 'purchase', 'doc_type' => 'invoice', 'status' => 'paid', 'settled_at' => 900)), 'a purchase invoice is no act');
	pg_assert_same(null, pg_lead_repair_act(array('act' => 'invoice', 'id' => 7, 'direction' => 'sales', 'doc_type' => 'invoice', 'status' => 'issued', 'settled_at' => 900)), 'an unpaid invoice is no act');
	pg_assert_same(null, pg_lead_repair_act(array('act' => 'order', 'id' => 6, 'status' => 'complete', 'at' => 0)), 'a record without a time is no act');
}

// The contact's first act of a kind is the earliest that counts.
function test_lead_touch_repair_first_act_of_a_kind()
{
	$records = array(
		array('act' => 'form', 'id' => 9, 'complete' => 1, 'at' => 900),
		array('act' => 'booking', 'id' => 3, 'status' => 'done', 'source' => 'panel', 'created_at' => 100),
		array('act' => 'booking', 'id' => 4, 'status' => 'confirmed', 'source' => 'site', 'created_at' => 400, 'paid_at' => 600),
		array('act' => 'order', 'id' => 20, 'status' => 'complete', 'at' => 1200),
		array('act' => 'order', 'id' => 21, 'status' => 'cancelled', 'at' => 300),
		array('act' => 'invoice', 'id' => 30, 'direction' => 'sales', 'doc_type' => 'invoice', 'status' => 'paid', 'settled_at' => 1100),
	);

	pg_assert_same(array('act' => 'booking', 'id' => 4, 'kind' => PG_LEAD_JOURNEY_LEAD, 'at' => 600), pg_lead_repair_first(PG_LEAD_JOURNEY_LEAD, $records), 'the staff booking is passed over; the deposit booking counts at its payment');
	pg_assert_same(array('act' => 'invoice', 'id' => 30, 'kind' => PG_LEAD_JOURNEY_CUSTOMER, 'at' => 1100), pg_lead_repair_first(PG_LEAD_JOURNEY_CUSTOMER, $records), 'the paid invoice is earlier than the first counting order');
	pg_assert_same(null, pg_lead_repair_first(PG_LEAD_JOURNEY_LEAD, array($records[1], $records[3])), 'no lead act');

	$tie = array(
		array('act' => 'booking', 'id' => 1, 'status' => 'done', 'source' => 'site', 'created_at' => 500),
		array('act' => 'form', 'id' => 8, 'complete' => 1, 'at' => 500),
		array('act' => 'form', 'id' => 7, 'complete' => 1, 'at' => 500),
	);
	pg_assert_same(7, pg_lead_repair_first(PG_LEAD_JOURNEY_LEAD, $tie)['id'], 'same second: a form before a booking, then the lower id');
}

// The repair of one contact through pg_lead_became(), with the database
// faked in a child PHP: the row is dated at the first act, its touches are
// the visits up to it, and a second run writes nothing.
function lead_touch_test_repair_steps(array $visits, array $records, array $runs)
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgleadrepair');

	if ($file === false) {
		return null;
	}

	$script = <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);

$GLOBALS['journey'] = array();

function pg_lead_ready() { return true; }
function pg_schema_has($table, $column = null) { return true; }
function e($value) { return (string) $value; }

function db_value($sql)
{
	if (strpos($sql, 'GET_LOCK') !== false || strpos($sql, 'RELEASE_LOCK') !== false) {
		return 1;
	}

	if (preg_match("/FROM contact_journey .* kind = '(\\d+)'/", $sql, $match)) {
		return count(array_filter($GLOBALS['journey'], function ($row) use ($match) { return $row['kind'] === (int) $match[1]; }));
	}

	throw new Exception('unexpected db_value: ' . $sql);
}

function db_items($sql)
{
	if (strpos($sql, 'user.user_contact') !== false) {
		return array();
	}

	if (strpos($sql, 'FROM lead_visits') === false || !preg_match("/started_at <= '(\\d+)'/", $sql, $match)) {
		throw new Exception('unexpected db_items: ' . $sql);
	}

	$rows = array();

	foreach ($GLOBALS['visits'] as $id => $started) {
		if ($started <= (int) $match[1]) {
			$rows[] = array('id' => $id, 'started_at' => $started);
		}
	}

	return $rows;
}

function db_q($sql, array $values)
{
	if (strpos($sql, 'INSERT INTO contact_journey') === false) {
		throw new Exception('unexpected db_q: ' . $sql);
	}

	$GLOBALS['journey'][] = array('kind' => (int) $values[1], 'at' => (int) $values[2], 'ref_id' => (int) $values[3], 'act' => $values[4], 'first' => (int) $values[5], 'last' => (int) $values[6]);

	return true;
}

require dirname($pg_dir) . '/tests/helpers/contact_account_plain.php';
require $pg_dir . '/../tests/helpers/contact_since_none.php';
require $pg_dir . '/includes/fn/lead_touch.php';

$verdicts = array();

for ($run = 0; $run < $GLOBALS['runs']; $run++) {
	$verdicts[] = pg_lead_repair_contact(12, array(PG_LEAD_JOURNEY_LEAD => true, PG_LEAD_JOURNEY_CUSTOMER => true), $GLOBALS['records']);
}

echo json_encode(array('verdicts' => $verdicts, 'journey' => $GLOBALS['journey']));
PHP;

	file_put_contents($file, '<?php' . "\n"
		. '$pg_dir = ' . var_export(PG_FUNCTIONS_DIR, true) . ";\n"
		. '$GLOBALS[\'visits\'] = ' . var_export($visits, true) . ";\n"
		. '$GLOBALS[\'records\'] = ' . var_export($records, true) . ";\n"
		. '$GLOBALS[\'runs\'] = ' . var_export((int) $runs[0], true) . ";\n"
		. $script . "\n");

	$lines = array();
	$code = 1;
	@exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=stderr -d error_reporting=-1 ' . escapeshellarg($file) . ' 2>&1', $lines, $code);
	@unlink($file);

	$result = json_decode(implode("\n", $lines), true);

	if (($code !== 0) || !is_array($result) || !isset($result['verdicts'])) {
		return array('verdicts' => array('error: ' . implode("\n", $lines)), 'journey' => array());
	}

	return $result;
}

function test_lead_touch_repair_writes_the_rows_at_the_first_acts()
{
	// A form refused before (a staff booking came first), a later form, a
	// counter sale and a later site order; visits before and after.
	$records = array(
		array('act' => 'booking', 'id' => 3, 'status' => 'done', 'source' => 'panel', 'created_at' => 100),
		array('act' => 'form', 'id' => 40, 'complete' => 1, 'at' => 1000),
		array('act' => 'form', 'id' => 41, 'complete' => 1, 'at' => 3000),
		array('act' => 'order', 'id' => 70, 'status' => 'complete', 'at' => 2000),
		array('act' => 'order', 'id' => 71, 'status' => 'complete', 'at' => 4000),
	);
	$result = lead_touch_test_repair_steps(array(5 => 500, 6 => 900, 7 => 1500, 8 => 2500), $records, array(2));

	if ($result === null) {
		pg_assert_true(true, 'PHP cannot be started again here');
		return;
	}

	$lead = (string) PG_LEAD_JOURNEY_LEAD;
	$customer = (string) PG_LEAD_JOURNEY_CUSTOMER;

	pg_assert_same(array(array($lead => 'mark', $customer => 'mark'), array($lead => 'already', $customer => 'already')), $result['verdicts'], 'run 1 writes both rows, run 2 nothing');
	pg_assert_same(array(
		array('kind' => PG_LEAD_JOURNEY_LEAD, 'at' => 1000, 'ref_id' => 40, 'act' => 'form', 'first' => 5, 'last' => 6),
		array('kind' => PG_LEAD_JOURNEY_CUSTOMER, 'at' => 2000, 'ref_id' => 70, 'act' => 'order', 'first' => 5, 'last' => 7),
	), $result['journey'], 'each row at its first act, the touches the visits up to it');

	$late = lead_touch_test_repair_steps(array(8 => 2500), $records, array(1));
	pg_assert_same(array(array($lead => 'no_visit', $customer => 'no_visit')), $late['verdicts'], 'no visit started by the first act: no row, even with a visit before a later act');
	pg_assert_same(array(), $late['journey']);

	$none = lead_touch_test_repair_steps(array(5 => 500), array($records[0]), array(1));
	pg_assert_same(array(array($lead => 'no_act', $customer => 'no_act')), $none['verdicts'], 'a staff booking alone makes nothing');
}
