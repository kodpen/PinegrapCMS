<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the flow starts an order gives beside its automatic e-mails
 * (includes/fn/order_flow_starts.php): a product was ordered, told once for
 * each product of an order, and a review is due after a late payment on a
 * shop that sends no Order Shipped e-mail. The review's own start is tested
 * with the review request (review_request_left_out_test.php).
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
require_once(__DIR__ . '/helpers/php_run.php');

/**
 * Runs a script with order 12 (number 1012, contact 9): two lines of product
 * 7 (2 and 3 units) and one of product 8, beside a line saved for later.
 * $waits says whether a flow waits, $told collects what it is told, $reads
 * counts the queries, $profiles the calls of create_auto_email_campaigns().
 *
 * @param string $script fills $out
 * @return mixed null without SQLite or a second PHP
 */
function order_flow_starts_run($script)
{
	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		return null;
	}

	return pg_test_php_run(<<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec("CREATE TABLE orders (id INTEGER, order_number INTEGER, contact_id INTEGER)");
$pdo->exec("CREATE TABLE order_items (order_id INTEGER, product_id INTEGER, quantity INTEGER, saved_for_later INTEGER)");
$pdo->exec("CREATE TABLE email_campaigns (action TEXT, order_id INTEGER, status TEXT)");
$pdo->exec("CREATE TABLE email_campaign_profiles (action TEXT, enabled TEXT)");
$pdo->exec("INSERT INTO orders VALUES (12, 1012, 9)");
$pdo->exec("INSERT INTO order_items VALUES (12, 7, 2, 0), (12, 7, 3, 0), (12, 8, 1, 0), (12, 8, 4, 1)");
$waits = true;
$told = $profiles = $asked = $out = array();
$reads = 0;
$shipped = true;

function e($text) { return addslashes((string) $text); }
function db_value($sql) { global $pdo, $reads; $reads++; $row = $pdo->query($sql)->fetch(PDO::FETCH_NUM); return $row ? $row[0] : ''; }
function db($sql) { global $pdo; $pdo->exec($sql); }
function pg_schema_has($table) { return $table === 'ws_events_in'; }
function pg_order_item_active_sql() { return ' AND (order_items.saved_for_later = 0)'; }
function pg_flows_enabled() { return true; }
function pg_event_workspace_waiting_rules($event) { global $waits; return $waits ? array($event) : array(); }
function pg_event_workspace_kept($event, $workspace, $rules) { return in_array($event, $rules, true); }
function pg_event_record($event, $payload) { global $told; $told[] = array($event, $payload); }
function pg_event_number($number) { return (string) $number; }
function create_auto_email_campaigns($properties) { global $profiles; $profiles[] = $properties; }
function pg_review_request_start($order_id, $flows_alone = false) { global $asked; $asked[] = array($order_id, $flows_alone); return true; }
function pg_shipment_correction_state_read($order_id) { global $shipped; return array('shipped' => $shipped, 'delivered' => false); }
function pg_order_state_mails_error($what, $error) { throw $error; }

$read = function ($file, $names) use ($pg_dir) {
	$source = str_replace("\r\n", "\n", (string) file_get_contents($pg_dir . '/includes/fn/' . $file . '.php'));
	foreach ($names as $name) {
		preg_match('/^function ' . $name . '\(.*?^\}/ms', $source, $found);
		eval(preg_replace('/^\s*require_once\(.*shipment_correction\.php.*$/m', '', $found[0]));
	}
};
$read('order_completion', array('pg_order_complete_line_campaigns'));
$read('order_state_mails', array('pg_order_state_review_on_payment', 'pg_order_state_shipped_mail_sql'));
PHP
	. "\n" . $script . "\necho json_encode(\$out);");
}

function order_flow_starts_assert($expected, $script, $message)
{
	$run = order_flow_starts_run($script);

	if ($run === null) {
		pg_assert_true(true, 'SQLite or a second PHP is not available here');
		return;
	}

	pg_assert_same($expected, $run, $message);
}

// Order 12 has product 7 on two lines: one start, with the units of both.
// Nothing names a person: the run asks the order who its customer is.
function test_order_flow_starts_a_product_was_ordered()
{
	$start = function ($product, $name, $units) {
		return array('order.product_ordered', array(
			'product_id' => $product, 'product_name' => $name, 'quantity' => $units, '_key' => '12:' . $product,
			'id' => 12, 'order_number' => '1012', 'follows_kind' => '', 'follows_order_id' => null, 'follows_order_number' => null,
		));
	};

	order_flow_starts_assert(array($start(7, 'Coffee', 5), $start(8, 'M-1', 1)), <<<'PHP'
$done = array();

foreach (array(array(7, 'Coffee', 2), array(7, 'Coffee', 3), array(8, '', 1)) as $line) {
	pg_order_complete_line_campaigns(array('product_id' => (string) $line[0], 'product_name' => ($line[0] === 7) ? 'C-1' : 'M-1', 'short_description' => $line[1], 'quantity' => $line[2]), 9, '12', $done);
}

$out = $told;
PHP
	, 'each product once, with its units in the order');
}

// A customer is written to once about a product, however many lines of the
// order it is on: with other choices, for another recipient.
function test_order_flow_starts_one_campaign_for_each_product_of_an_order()
{
	order_flow_starts_assert(array(array('12:7'), array('12:7', '12:8'), array('12:7', '13:7')), <<<'PHP'
foreach (array(array(12 => array(7, 7)), array(12 => array(7, 8, '7')), array(12 => array(7), 13 => array(7))) as $orders) {
	$profiles = array();

	foreach ($orders as $order_id => $products) {
		$done = array();

		foreach ($products as $product_id) {
			pg_order_complete_line_campaigns(array('product_id' => $product_id, 'product_name' => 'C-1', 'quantity' => 1), 9, $order_id, $done);
		}
	}

	$out[] = array_map(function ($call) { return $call['order_id'] . ':' . $call['action_item_id']; }, $profiles);
}
PHP
	, 'one product on two lines; two products; one product in two orders');

	// The completion keeps one list for all lines of the order.
	$lines = pg_test_function_source('pg_order_complete_lines');
	$list = strpos($lines, '$campaign_products = array();');
	pg_assert_true(($list !== false) && ($list < strpos($lines, 'foreach ($lines as $product)')), 'the list starts before the lines');
	pg_assert_contains('pg_order_complete_line_campaigns($product, $contact_id, $order_id, $campaign_products);', $lines, 'and every line has it');
}

function test_order_flow_starts_the_profiles_call_stays()
{
	order_flow_starts_assert(array(array(array('action' => 'product_ordered', 'order_id' => 12, 'action_item_id' => 7, 'contact_id' => 9)), array(), 0, 0), <<<'PHP'
$waits = false;
$done = array();
pg_order_complete_line_campaigns(array('product_id' => 7, 'product_name' => 'C-1', 'short_description' => 'Coffee', 'quantity' => 2), 9, 12, $done);
$out = array($profiles, $told, $reads);
$waits = true;
pg_order_complete_line_campaigns(array('product_id' => 0), 9, 12, $done);
$out[] = count($told);
PHP
	, 'no flow waiting: nothing told and nothing read; a line without a product');
}

// A payment recorded after the shipment.
function test_order_flow_starts_a_late_payment_asks_the_flows_alone()
{
	order_flow_starts_assert(array(array(), array(array(12, true)), array(), array(), array(array(12, false)), array(), array()), <<<'PHP'
$pay = function () use (&$out) {
	global $asked;
	$asked = array();
	pg_order_state_review_on_payment(12);
	$out[] = $asked;
};
$waits = false;
$pay();
$waits = true;
$pay();
db("INSERT INTO email_campaign_profiles VALUES ('order_shipped', '1')");
$pay();
db("DELETE FROM email_campaign_profiles");
db("INSERT INTO email_campaigns VALUES ('order_shipped', 12, 'cancelled')");
$pay();
db("UPDATE email_campaigns SET status = 'complete'");
$pay();
$shipped = false;
$pay();
db("DELETE FROM email_campaigns");
$pay();
PHP
	, 'no flow; a flow; a profile that sent nothing; an e-mail withdrawn; one that went out; not shipped, with that e-mail and without');
}

// One place announces each, and a run writes to the address on the order,
// so neither tells a contact number, which may have been given to somebody
// else since.
function test_order_flow_starts_one_place_and_no_person()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/order_flow_starts.php');

	pg_assert_same(2, substr_count($source, 'pg_event_record(\''), 'one line for each event');
	pg_assert_same(0, preg_match('/\'(contact_id|customer_id|user_id|email\w*)\'\s*=>/', $source), 'no person');
	pg_assert_same(0, preg_match('/\'\w*(url|link)\w*\'\s*=>/', $source), 'no address');
}

// A satisfaction survey leaves an order alone whose customer a flow asks for a
// review, as it does for a campaign profile's request.
function test_order_flow_starts_a_run_that_asks_for_the_review()
{
	if (!function_exists('pg_order_review_run_asks')) {
		require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_flow_starts.php');
	}

	$graph = json_encode(array('nodes' => array(
		array('id' => 'start', 'kind' => 'event', 'config' => array('event' => 'order.review_due')),
		array('id' => 'wait', 'kind' => 'delay', 'config' => array()),
		array('id' => 'mail', 'kind' => 'email', 'config' => array('recipient' => 'record_person')),
		array('id' => 'chat', 'kind' => 'whatsapp', 'config' => array('recipient' => 'record_person')),
		array('id' => 'staff', 'kind' => 'email', 'config' => array('recipient' => 'typed', 'to' => 'depot@example.com')))));
	$told = json_encode(array('nodes' => array(array('id' => 'staff', 'kind' => 'email', 'config' => array('recipient' => 'typed')))));
	$step = function ($node, $data) {
		return array('node_id' => $node, 'status' => 'done', 'result' => json_encode(array('text' => '', 'data' => $data)));
	};
	$asks = function ($graph, $status, $steps = array()) {
		return pg_order_review_run_asks($graph, $status, $steps);
	};

	pg_assert_true($asks($graph, 'waiting'), 'the request still waits');
	pg_assert_true($asks($graph, 'done', array($step('mail', array('sent' => 1)), $step('chat', array('sent' => 0)))), 'it went');
	pg_assert_true($asks($graph, 'left', array($step('mail', array('sent' => 1)))), 'it went before the run ended early');
	pg_assert_true($asks($graph, 'done', array($step('mail', array('sent' => 0)), $step('chat', array('sent' => 0, 'emailed' => 1)))), 'an e-mail in a message\'s place');
	pg_assert_false($asks($graph, 'done', array($step('mail', array('sent' => 0)), $step('chat', array('sent' => 0)), $step('staff', array('sent' => 1)))), 'the customer got nothing');
	pg_assert_false($asks($graph, 'waiting', array($step('mail', array('sent' => 0)), $step('chat', array('sent' => 0)))), 'nor will they');
	pg_assert_false($asks($graph, 'cancelled'), 'a run that was cancelled');
	pg_assert_false($asks($graph, 'failed'));
	pg_assert_false($asks($told, 'waiting'), 'a flow that writes to the staff alone');
	pg_assert_false($asks('', 'waiting'));

	pg_assert_contains('pg_order_review_flow_asked(', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/feedback_sends.php'));
}
