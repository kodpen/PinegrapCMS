<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a customer's subscriptions over the external API: GET
 * /customers/{id}/subscriptions and the pause, resume and cancel moves
 * (includes/api/resources/customers.php), and the subscription.* events a
 * subscription event announces (includes/fn/subscription_renewal.php). No
 * database is used.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/customers.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/outbound/webhooks.php');

function api_customer_subscriptions_test_row(array $over = array())
{
	return array_merge(array(
		'id' => '7', 'user_id' => '17', 'product_id' => '44', 'order_id' => '501', 'order_item_id' => '9001',
		'driver' => 'stripe', 'remote_id' => '', 'status' => 'active', 'period' => 'monthly', 'amount' => '17688',
		'currency' => 'TRY', 'next_charge_at' => '4015551600', 'retry_count' => '0', 'card_last4' => '4242',
		'card_ref' => 'sealed:iv', 'created_at' => '1801213200', 'updated_at' => '1801213200',
		'cancelled_at' => '0', 'ended_at' => '0', 'product_name' => 'Coffee box',
	), $over);
}

function api_customer_subscriptions_test_source($name)
{
	$function = new ReflectionFunction($name);
	$lines = file($function->getFileName());

	return implode('', array_slice($lines, $function->getStartLine() - 1, $function->getEndLine() - $function->getStartLine() + 1));
}

// The rows of the customer's accounts, newest first, paged by id.
function test_api_customer_subscriptions_sql_reads_the_accounts_of_the_customer()
{
	$sql = api_customer_subscriptions_sql(12, 0, 51);

	pg_assert_contains("s.user_id IN (SELECT user_id FROM user WHERE user_contact = '12')", $sql, 'the accounts linked to the record');
	pg_assert_contains('ORDER BY s.id DESC', $sql, 'newest first');
	pg_assert_contains('LIMIT 51', $sql, 'one more than the page');
	pg_assert_true(strpos($sql, 's.id <') === false, 'the first page has no bound');
	pg_assert_contains("(s.id < '90')", api_customer_subscriptions_sql(12, 90, 51), 'a later page');
	pg_assert_true(strpos($sql, 'card_ref') === false, 'the card token is never read');
	pg_assert_contains("user_contact = '0'", api_customer_subscriptions_sql('x', 0, 5), 'a non-number reaches nobody');
}

// The presenter: money in minor units, moments as UTC, the moves the
// customer could make now, never the card token or the driver's ids.
function test_api_customer_subscription_present()
{
	$out = api_subscription_present(api_customer_subscriptions_test_row(), true);

	pg_assert_same(7, $out['id'], 'id');
	pg_assert_same('Coffee box', $out['product_name'], 'product name');
	pg_assert_same(17688, $out['amount'], 'minor units');
	pg_assert_same('2097-03-31T07:00:00Z', $out['next_charge_at'], 'next charge as UTC');
	pg_assert_same(null, $out['cancelled_at'], 'not cancelled');
	pg_assert_same(array('pause', 'cancel'), $out['actions'], 'moves of an active row, no card page');
	pg_assert_true(!array_key_exists('card_ref', $out) && !array_key_exists('remote_id', $out), 'no token, no remote id');
	pg_assert_same(array_keys(api_subscription_schema()), array_keys($out), 'the declared fields in order');

	pg_assert_same(array('resume', 'cancel'), api_subscription_present(api_customer_subscriptions_test_row(array('status' => 'paused')))['actions'], 'paused');
	pg_assert_same(array('cancel'), api_subscription_present(api_customer_subscriptions_test_row(array('status' => 'past_due')))['actions'], 'past due cannot pause');
	pg_assert_same(array(), api_subscription_present(api_customer_subscriptions_test_row(array('status' => 'cancelled')))['actions'], 'cancelled');
}

// A price change told but not charged yet stands beside the amount, under the
// names and in the shape the webhook sends it.
function test_api_customer_subscription_present_names_an_announced_price_change()
{
	$pending = array('amount' => 5200, 'date' => '2097-03-31');

	foreach (array('active', 'past_due', 'paused', 'cancelled', 'ended') as $status) {
		foreach (array($pending, null) as $told) {
			$row = api_customer_subscriptions_test_row(array('status' => $status, 'price_pending' => $told));
			$out = api_subscription_present($row, false);
			$sent = pg_subscription_webhook_data($row, 12, 'renewed', 'active', 0);
			$named = ($told !== null) && in_array($status, array('active', 'past_due', 'paused'), true);

			pg_assert_same($named ? array(17688, 5200, '2097-03-31') : array(17688, null, null), array($out['amount'], $out['new_amount'] ?? null, $out['new_amount_date'] ?? null), $status);
			pg_assert_same(array($sent['new_amount'], $sent['new_amount_date']), array($out['new_amount'] ?? null, $out['new_amount_date'] ?? null), $status . ': as the webhook');
		}
	}

	pg_assert_same('integer?', api_subscription_schema()['new_amount'] ?? null);
	pg_assert_same('date?', api_subscription_schema()['new_amount_date'] ?? null);
}

// Every reader of the presenter attaches the announced change first, a list in
// one query.
function test_api_subscription_readers_attach_the_announced_change()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/subscriptions.php');

	foreach (array('api_customers_subscriptions', 'api_customer_subscription_move', 'api_subscriptions_list') as $name) {
		pg_assert_contains('pg_subscription_rows_price_pending(', api_customer_subscriptions_test_source($name), $name);
	}

	pg_assert_contains('pg_subscription_price_pending(', api_customer_subscriptions_test_source('api_subscriptions_get'));
	pg_assert_contains('pg_subscription_rows_price_pending(', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/record_ai_site.php'), 'the Assistant');
}

// The notices of a page of subscriptions, on a real SQL engine.
function test_subscription_price_pending_of_several_rows()
{
	$pdo = new PDO('sqlite::memory:');
	$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
	$pdo->exec("CREATE TABLE subscriptions (id INT, order_id INT, order_item_id INT, product_id INT, created_at INT, period TEXT, next_charge_at INT)");
	$pdo->exec("CREATE TABLE subscription_events (id INTEGER PRIMARY KEY, subscription_id INT, kind TEXT, amount INT, detail TEXT)");
	$pdo->exec("CREATE TABLE order_items (id INT, order_id INT, recurring_start_date TEXT, recurring_number_of_payments INT)");
	$pdo->exec("CREATE TABLE products (id INT, selection_type TEXT)");
	$pdo->exec("INSERT INTO products VALUES (1, 'checkbox'), (2, 'donation')");

	$created = mktime(10, 0, 0, 1, 31, 2027);
	$next = mktime(10, 0, 0, 3, 31, 2027);

	// id => product, number of payments; one renewal was charged of each.
	foreach (array(1 => array(1, 0), 2 => array(1, 3), 3 => array(1, 3), 4 => array(2, 0), 5 => array(1, 0), 6 => array(1, 0), 7 => array(9, 0)) as $id => $line) {
		$pdo->exec("INSERT INTO subscriptions VALUES ($id, $id, $id, $line[0], $created, 'monthly', $next)");
		$pdo->exec("INSERT INTO order_items VALUES ($id, $id, '', $line[1])");
		$pdo->exec("INSERT INTO subscription_events (subscription_id, kind, amount, detail) VALUES ($id, 'renewed', 4500, '')");
	}

	foreach (array(
		array(1, 5200, '2027-03-31'),
		array(2, 5200, '2027-03-31'),
		// Told for the last payment, then replaced by a later one.
		array(3, 5200, '2027-03-31'),
		array(3, 5500, '2027-04-30'),
		array(4, 5200, '2027-03-31'),
		// The price went back before the date.
		array(5, 5200, '2027-03-31'),
		array(5, 4500, '2027-03-31'),
		array(7, 5200, '2027-03-31'),
	) as $notice) {
		$pdo->exec("INSERT INTO subscription_events (subscription_id, kind, amount, detail) VALUES ($notice[0], 'price_notice', $notice[1], '$notice[2]')");
	}

	$told = array();

	foreach ($pdo->query(pg_subscription_price_pending_sql(range(1, 7)))->fetchAll(PDO::FETCH_ASSOC) as $notice) {
		$told[(int) $notice['id']][] = $notice;
	}

	$pending = function ($id, $amount = '4500', $today = '2027-03-10') use ($told) {
		return pg_subscription_price_pending_of(array('id' => $id, 'amount' => $amount), $told[$id] ?? array(), $today);
	};

	$change = array('amount' => 5200, 'date' => '2027-03-31');
	pg_assert_same($change, $pending(1), 'announced');
	pg_assert_same($change, $pending(2), 'the last payment itself');
	pg_assert_same(null, $pending(3), 'the last payment comes before the date');
	pg_assert_same(null, $pending(4), 'a donation');
	pg_assert_same(null, $pending(5), 'withdrawn');
	pg_assert_same(null, $pending(6), 'nothing told');
	pg_assert_same($change, $pending(7), 'a product that is gone');
	pg_assert_same(null, $pending(1, '5200', '2027-03-31'), 'charged');
}

// The history names the application that made the move, within the column.
function test_api_subscription_move_detail_names_the_application()
{
	pg_assert_same('api: Shop app (#5)', api_subscription_move_detail(array('id' => 5, 'name' => 'Shop app')), 'name and id');
	pg_assert_same('api: (#0)', api_subscription_move_detail(array()), 'no application');
	pg_assert_true(mb_strlen(api_subscription_move_detail(array('id' => 5, 'name' => str_repeat('ş', 400)))) <= 255, 'fits the detail column');
}

// The three moves are declared with dry_run, the read without; every
// handler goes through the customer's row rule and the shared move.
function test_api_customer_subscriptions_routes()
{
	$routes = array();

	foreach (api_schema() as $route) {
		$routes[$route['id']] = $route;
	}

	pg_assert_same('GET', $routes['customers.subscriptions']['method'], 'the read');
	pg_assert_same('customers:read', $routes['customers.subscriptions']['scope'], 'read scope');

	foreach (array('pause', 'resume', 'skip', 'unskip', 'cancel') as $action) {
		$route = $routes['customers.subscriptions.' . $action];
		pg_assert_same('POST', $route['method'], $action);
		pg_assert_same('/customers/{id}/subscriptions/{subscription_id}/' . $action, $route['path'], $action . ' path');
		pg_assert_same('customers:write', $route['scope'], $action . ' scope');
		pg_assert_true(!empty($route['dry_run']), $action . ' rehearsable');
		pg_assert_same('Subscription', $route['returns'], $action . ' returns');
	}

	pg_assert_contains('api_customer_subscription_row_or_fail(', api_customer_subscriptions_test_source('api_customer_subscription_move_check'), 'the row');
	pg_assert_contains('api_customer_reachable_or_fail(', api_customer_subscriptions_test_source('api_customer_subscription_row_or_fail'), 'row rule');
	pg_assert_contains('pg_subscription_operator_refusal(', api_customer_subscriptions_test_source('api_customer_subscription_move_check'), 'the status rules');
	pg_assert_contains('pg_subscription_store_move(', api_customer_subscriptions_test_source('api_customer_subscription_move'), 'shared move');

	foreach (array('pause', 'resume', 'skip', 'unskip', 'cancel') as $action) {
		$source = api_customer_subscriptions_test_source('api_customers_subscriptions_' . $action);
		$check = strpos($source, 'api_customer_subscription_move_check(');
		$stop = strpos($source, 'api_dry_run_stop(');
		$write = strpos($source, 'api_customer_subscription_move(');
		pg_assert_true(($check !== false) && ($stop > $check) && ($write > $stop), $action . ': checks, then the rehearsal stop, then the write');
	}
}

// Which subscription event is announced as which webhook.
function test_subscription_webhook_event_names()
{
	pg_assert_same('subscription.renewed', pg_subscription_webhook_event('renewed', 'active', 'active'), 'renewed');
	pg_assert_same('subscription.renewed', pg_subscription_webhook_event('renewed', 'past_due', 'active'), 'a retry paid');
	pg_assert_same('subscription.failed', pg_subscription_webhook_event('renewal_failed', 'active', 'past_due'), 'failed');
	pg_assert_same('subscription.failed', pg_subscription_webhook_event('renewal_failed', 'past_due', 'ended'), 'the ladder ran out');
	pg_assert_same('subscription.failed', pg_subscription_webhook_event('confirm_needed', 'active', 'past_due'), 'waits for the customer');
	pg_assert_same('subscription.paused', pg_subscription_webhook_event('status_paused', 'active', 'paused'), 'paused');
	pg_assert_same('subscription.resumed', pg_subscription_webhook_event('status_active', 'paused', 'active'), 'resumed');
	pg_assert_same('subscription.cancelled', pg_subscription_webhook_event('status_cancelled', 'active', 'cancelled'), 'cancelled');
	pg_assert_same('subscription.skipped', pg_subscription_webhook_event('skipped', 'active', 'active'), 'skipped');
	pg_assert_same('subscription.skip_taken_back', pg_subscription_webhook_event('skip_taken_back', 'active', 'active'), 'the skip taken back');
	pg_assert_same('', pg_subscription_webhook_event('status_active', 'past_due', 'active'), 'paid after a failure is the renewed event');
	pg_assert_same('', pg_subscription_webhook_event('status_ended', 'cancelled', 'ended'), 'the end is not announced');
	pg_assert_same('', pg_subscription_webhook_event('price_notice', 'active', 'active'), 'price notice');
	pg_assert_same('', pg_subscription_webhook_event('card_update_opened', 'active', 'active'), 'card page');

	foreach (array('renewed', 'failed', 'cancelled', 'paused', 'resumed', 'skipped', 'skip_taken_back') as $name) {
		pg_assert_true(array_key_exists('subscription.' . $name, api_webhook_events()), 'subscription.' . $name . ' is in the catalogue');
	}
}

// The payload: the identifiers, the move and the money, never the card.
function test_subscription_webhook_data()
{
	$data = pg_subscription_webhook_data(api_customer_subscriptions_test_row(array('status' => 'past_due', 'retry_count' => '1')), 12, 'renewal_failed', 'active', 0);

	pg_assert_same(7, $data['id'], 'subscription id');
	pg_assert_same(12, $data['customer_id'], 'customer');
	pg_assert_same(44, $data['product_id'], 'product');
	pg_assert_same('past_due', $data['status'], 'status after');
	pg_assert_same('active', $data['previous_status'], 'status before');
	pg_assert_same('renewal_failed', $data['kind'], 'event kind');
	pg_assert_same(null, $data['order_id'], 'no renewal order');
	pg_assert_same(17688, $data['amount'], 'amount');
	pg_assert_same('2097-03-31T07:00:00Z', $data['next_charge_at'], 'next charge');
	pg_assert_true(!array_key_exists('card_ref', $data), 'no card token');

	$paid = pg_subscription_webhook_data(api_customer_subscriptions_test_row(), 0, 'renewed', 'active', 812);
	pg_assert_same(812, $paid['order_id'], 'the renewal order');
	pg_assert_same(null, $paid['customer_id'], 'an account with no customer record');
	pg_assert_same('', $paid['order_number'], 'no number read');

	$named = pg_subscription_webhook_data(api_customer_subscriptions_test_row(array('product_name' => 'Tea box', 'order_number' => '1093')), 0, 'renewed', 'active', 812);
	pg_assert_same('Tea box', $named['product_name'], 'the product a subscription mail names');
	pg_assert_same('1093', $named['order_number'], 'the renewal order\'s number');
}

// A price change told but not charged yet stands beside the amount, as on My
// Account and the subscriptions screen; amount keeps its meaning.
function test_subscription_webhook_data_names_an_announced_price_change()
{
	$pending = array('amount' => 5200, 'date' => '2097-03-31');
	$data = function ($over) {
		$sent = pg_subscription_webhook_data(api_customer_subscriptions_test_row($over), 12, 'renewed', 'active', 812);

		return array($sent['amount'], $sent['new_amount'], $sent['new_amount_date']);
	};

	foreach (array('active', 'past_due', 'paused') as $status) {
		pg_assert_same(array(17688, 5200, '2097-03-31'), $data(array('status' => $status, 'price_pending' => $pending)), $status);
	}

	foreach (array('cancelled', 'ended') as $status) {
		pg_assert_same(array(17688, null, null), $data(array('status' => $status, 'price_pending' => $pending)), $status . ': the new amount is never charged');
	}

	pg_assert_same(array(17688, null, null), $data(array('price_pending' => null)), 'no change told');
	pg_assert_same(array(17688, null, null), $data(array()), 'not read');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/subscription_renewal.php');
	pg_assert_contains("\$row['price_pending'] = pg_subscription_price_pending(\$row);", $source, 'the announcer reads it');
}

// The stored date stays on a row that is never charged again: the event names
// it only while the subscription runs until it, as the subscriptions screen does.
function test_subscription_webhook_data_names_no_charge_that_will_not_come()
{
	$next = function ($over, $event, $before) {
		return pg_subscription_webhook_data(api_customer_subscriptions_test_row($over), 12, $event, $before, 0)['next_charge_at'];
	};

	pg_assert_same(null, $next(array('status' => 'cancelled', 'retry_count' => '1'), 'status_cancelled', 'past_due'), 'cancelled with a payment due');
	pg_assert_same('2097-03-31T07:00:00Z', $next(array('status' => 'cancelled'), 'status_cancelled', 'active'), 'cancelled in a paid period: the day it runs until');
	pg_assert_same('2097-03-31T07:00:00Z', $next(array('status' => 'past_due', 'retry_count' => '1'), 'renewal_failed', 'active'), 'the next retry');
	pg_assert_same('2097-03-31T07:00:00Z', $next(array('status' => 'paused'), 'status_paused', 'active'), 'paused');
	pg_assert_same(null, $next(array('status' => 'paused', 'next_charge_at' => (string) (time() - 40 * 86400)), 'status_paused', 'active'), 'paused past its day: nothing is charged on a date gone by');
	pg_assert_same(null, $next(array('status' => 'past_due', 'next_charge_at' => '0'), 'confirm_needed', 'active'), 'held');
}

// What a change does is said in full: what is charged first, each amount told
// before, the new one, and the mark the write compares.
function test_api_subscription_change_names_every_amount()
{
	$plan = array(
		'row' => array('id' => '7', 'status' => 'active', 'currency' => 'USD', 'next_charge_at' => (string) strtotime('2027-01-20')),
		'product' => array('id' => '45', 'short_description' => 'Box', 'name' => 'box'), 'quantity' => 2, 'post' => array('state' => 'ab12'),
		'effect' => array('amount' => 3000, 'charged' => 2000, 'until' => 2000, 'from' => strtotime('2027-03-20'), 'reason' => '',
			'steps' => array(array('amount' => 2500, 'date' => '2027-02-20', 'reason' => 'x')), 'ends' => false),
	);
	$got = api_subscription_change_present($plan, true);

	pg_assert_same(array(2000, 3000, '2027-03-20', array(array('amount' => 2500, 'date' => '2027-02-20')), 'ab12'),
		array($got['amount'], $got['new_amount'], $got['new_amount_date'], $got['told_before'], $got['state']));
	pg_assert_same(array_keys(api_subscription_change_schema()), array_keys($got));
	pg_assert_same(array_keys(api_subscription_told_amount_schema()), array_keys($got['told_before'][0]));

	$paused = api_subscription_change_present(array('row' => array('status' => 'paused', 'next_charge_at' => (string) (time() - 5 * 86400)) + $plan['row']) + $plan, true);
	pg_assert_same(null, $paused['next_charge_at'], 'paused past its day: no charge on a date gone by, as the Subscription object says it');

	$write = api_customer_subscriptions_test_source('api_customers_subscriptions_change');
	pg_assert_contains("\$params['state'] !== \$plan['post']['state']", $write, 'another state than was read is a conflict');
}

// How far every route of the subscriptions comes, by owner: the ones that
// change one, or with $reads the ones that read them. They are taken from the
// route table, so a new one is called too.
function api_customer_subscriptions_test_moves($shop, $held = '', $reads = false)
{
	$handlers = array();

	foreach (api_schema() as $route) {
		$returns = is_array($route['returns'] ?? '') ? (string) ($route['returns']['list'] ?? '') : (string) ($route['returns'] ?? '');

		if ((($route['method'] === 'GET') === $reads)
			&& (preg_match('~^(/customers/\{id\})?/subscriptions(/|$)~', $route['path']) || preg_match('~^Subscription~', $returns))) {
			$handlers[$route['id']] = $route['handler'];
		}
	}

	$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/api_subscription_moves_run.php')
		. ' ' . escapeshellarg($shop) . ' ' . escapeshellarg($held) . ' ' . escapeshellarg(base64_encode(json_encode($handlers))) . ' 2>&1');
	$got = json_decode($output, true);

	pg_assert_true(is_array($got), 'ran: ' . substr($output, 0, 600));

	return is_array($got) ? $got : array();
}

// Every route that changes a subscription asks the application's owner for the
// right of the Subscriptions screen before it reads a row, a dry run included.
function test_api_subscription_moves_follow_the_owners_store_right()
{
	$refused = array('refused orders:write', 'refused orders:write');
	$read = array('read', 'read');
	$moves = api_customer_subscriptions_test_moves('on');

	pg_assert_same(7, count($moves), 'pause, resume, skip, unskip, cancel, address, change');

	foreach ($moves as $id => $answers) {
		pg_assert_same(array('administrator' => $read, 'manager' => $read, 'store and contacts' => $read, 'contacts' => $refused), $answers, $id);
	}
}

// While the shop is off the screen stays open as long as a subscription is
// held, with or without orders, and the moves with it.
function test_api_subscription_moves_follow_the_screen_while_the_shop_is_off()
{
	foreach (array('subscriptions', 'orders,subscriptions') as $held) {
		foreach (api_customer_subscriptions_test_moves('off', $held) as $id => $answers) {
			pg_assert_same(array('read', 'read'), $answers['manager'], $id . ', ' . $held . ': the store right');
			pg_assert_same(array('read', 'read'), $answers['store and contacts'], $id . ', ' . $held . ': a user with the store right');
			pg_assert_same(array('refused orders:write', 'refused orders:write'), $answers['contacts'], $id . ', ' . $held . ': without it');
		}
	}

	foreach (api_customer_subscriptions_test_moves('off') as $id => $answers) {
		pg_assert_same('refused orders:write', $answers['manager'][0], $id . ': nothing is owed, the screen is closed');
	}
}

// Every route that reads a subscription asks for the same right before it
// reads a row; the key's own permission is the router's to ask.
function test_api_subscription_reads_follow_the_owners_store_right()
{
	$refused = array('refused orders:write', 'refused orders:write');
	$read = array('read', 'read');
	$reads = api_customer_subscriptions_test_moves('on', '', true);

	pg_assert_same(array('customers.subscriptions', 'customers.subscriptions.addresses', 'customers.subscriptions.choices', 'subscriptions.list', 'subscriptions.get'), array_keys($reads));

	foreach ($reads as $id => $answers) {
		pg_assert_same(array('administrator' => $read, 'manager' => $read, 'store and contacts' => $read, 'contacts' => $refused), $answers, $id);
	}
}

// While the shop is off the reads stay open as the screen does.
function test_api_subscription_reads_follow_the_screen_while_the_shop_is_off()
{
	foreach (api_customer_subscriptions_test_moves('off', 'subscriptions', true) as $id => $answers) {
		pg_assert_same(array('read', 'read'), $answers['manager'], $id . ': the store right');
		pg_assert_same(array('read', 'read'), $answers['store and contacts'], $id . ': a user with the store right');
		pg_assert_same(array('refused orders:write', 'refused orders:write'), $answers['contacts'], $id . ': without it');
	}

	foreach (api_customer_subscriptions_test_moves('off', '', true) as $id => $answers) {
		pg_assert_same('refused orders:write', $answers['manager'][0], $id . ': nothing is owed, the screen is closed');
	}
}
