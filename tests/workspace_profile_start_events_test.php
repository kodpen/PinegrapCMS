<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the start events that stand for the moments an automatic e-mail
 * is due (pg_event_mail_starts(), includes/fn/events.php): a flow's start box
 * lists them, no webhook and no API answer names them, one that carries a
 * record's own key starts a flow once for it, and over the hourly limit they
 * wait instead of being dropped.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(__DIR__ . '/helpers/source_reader.php');

function workspace_profile_start_events_list()
{
	return array(
		'order.abandoned', 'order.review_due', 'order.product_ordered', 'credit.expiring', 'access.ending',
		'subscription.price_changed', 'subscription.updated',
	);
}

/**
 * The events nothing announces yet; the change that announces one takes it
 * out of this list.
 */
function workspace_profile_start_events_unannounced()
{
	return array_values(array_diff(workspace_profile_start_events_list(), array('order.review_due', 'order.product_ordered', 'subscription.price_changed', 'subscription.updated', 'access.ending', 'order.abandoned', 'credit.expiring')));
}

/**
 * The product's PHP files that name one of the events, path => source; read
 * once for all tests.
 */
function workspace_profile_start_events_sources()
{
	static $found = null;

	if ($found !== null) {
		return $found;
	}

	$found = array();
	$pattern = '/\'(?:' . implode('|', array_map('preg_quote', workspace_profile_start_events_list())) . ')\'/';
	$tree = new RecursiveCallbackFilterIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR, FilesystemIterator::SKIP_DOTS), function ($file) {
		return $file->isDir() ? !in_array($file->getFilename(), array('data', 'vendor', 'assets', 'local'), true) : ($file->getExtension() === 'php');
	});

	foreach (new RecursiveIteratorIterator($tree) as $file) {
		$source = (string) file_get_contents($file->getPathname());

		if (preg_match($pattern, $source) === 1) {
			$found[str_replace('\\', '/', substr($file->getPathname(), strlen(PG_FUNCTIONS_DIR) + 1))] = $source;
		}
	}

	return $found;
}

function test_workspace_profile_start_events_are_starts()
{
	$outputs = ws_flow_event_outputs();
	$catalog = pg_test_function_source('ws_events_catalog');

	pg_assert_same(workspace_profile_start_events_list(), pg_event_mail_starts());

	foreach (workspace_profile_start_events_list() as $event) {
		pg_assert_true(in_array($event, pg_event_workspace_events(), true), $event . ' is kept for the Workspace');
		pg_assert_true(in_array($event, pg_event_workspace_on_demand(), true), $event . ' is kept only while a flow waits for it');
		pg_assert_false(pg_event_workspace_awaited($event, array()), $event . ' with no flow waiting');
		pg_assert_true(!empty($outputs[$event]), $event . ' gives the start box values');
		pg_assert_contains("'" . $event . "'", $catalog, $event . ' in ws_events_catalog()');
		pg_assert_false(ws_events_watched($event), $event . ' is not written into watching channels');
	}
}

function test_workspace_profile_start_events_reach_no_webhook()
{
	$sources = workspace_profile_start_events_sources();

	pg_assert_true(isset($sources['includes/fn/events.php']), 'the files are read');

	foreach ($sources as $path => $source) {
		pg_assert_false(strpos($path, 'includes/api/') === 0, $path . ' names an event that is for flows alone');

		// pg_announce() would queue a webhook delivery of a name no webhook has.
		foreach (workspace_profile_start_events_list() as $event) {
			pg_assert_same(0, preg_match('/pg_announce\(\s*\'' . preg_quote($event, '/') . '\'/', $source), $path . ' sends ' . $event . ' to webhooks');
		}
	}
}

function test_workspace_profile_start_events_are_announced_by_nothing_yet()
{
	foreach (workspace_profile_start_events_sources() as $path => $source) {
		foreach (workspace_profile_start_events_unannounced() as $event) {
			pg_assert_same(0, preg_match('/pg_event_record\(\s*\'' . preg_quote($event, '/') . '\'/', $source), $path . ' announces ' . $event);
		}
	}
}

// Each announced event has one place that announces it.
function test_workspace_profile_start_events_are_announced_once()
{
	$sources = implode("\n", workspace_profile_start_events_sources());

	// The two of a subscription are told by one call, by the mail's action.
	$subscription = array('subscription.price_changed', 'subscription.updated');

	foreach (array_diff(workspace_profile_start_events_list(), workspace_profile_start_events_unannounced(), $subscription) as $event) {
		pg_assert_same(1, preg_match_all('/pg_event_record\(\s*\'' . preg_quote($event, '/') . '\'/', $sources), $event);
	}

	pg_assert_same(1, preg_match('/^function pg_subscription_flow_announce\(.*?^\}/ms', str_replace("\r\n", "\n", $sources), $announce));
	pg_assert_same(1, substr_count($announce[0], 'pg_event_record($names[$action], '), 'one call for both');

	foreach ($subscription as $event) {
		pg_assert_same(1, substr_count($announce[0], "=> '" . $event . "'"), $event);
	}
}

function test_workspace_profile_start_events_record_of()
{
	foreach (array('order.abandoned', 'order.review_due', 'order.product_ordered') as $event) {
		pg_assert_same(array('order', 12), ws_events_record_of($event, array('id' => 12)), $event);
	}

	pg_assert_same(array('order', 12), ws_events_record_of('access.ending', array('id' => 4, 'user_id' => 4, 'order_id' => 12)), 'the order that gave the access');
	pg_assert_same(array('', 0), ws_events_record_of('access.ending', array('id' => 4, 'user_id' => 4)), 'no number of another kind is read as an order');
	pg_assert_same(array('contact', 9), ws_events_record_of('credit.expiring', array('id' => 1, 'customer_id' => 9)));
	pg_assert_same(array('contact', 9), ws_events_record_of('subscription.price_changed', array('id' => 1, 'customer_id' => 9)));
	pg_assert_same(array('contact', 9), ws_events_record_of('subscription.updated', array('id' => 1, 'customer_id' => 9)));
}

function test_workspace_profile_start_events_own_key()
{
	pg_assert_same('key:order.abandoned:12', ws_flow_event_own_key('order.abandoned', 12));
	pg_assert_same('key:order.product_ordered:12:7', ws_flow_event_own_key('order.product_ordered', '12:7'));
	pg_assert_same('', ws_flow_event_own_key('order.created', '12'), 'an event that starts a flow each time it comes');
	pg_assert_same('', ws_flow_event_own_key('order.abandoned', ''), 'none given');
	pg_assert_same('', ws_flow_event_own_key('order.abandoned', 'A12'), 'the column tells no capitals apart');
	pg_assert_same('', ws_flow_event_own_key('order.abandoned', array('12')));

	$long = ws_flow_event_own_key('access.ending', str_repeat('1', 80));

	pg_assert_true(strlen($long) <= 64, 'the column holds 64 characters');
	pg_assert_true($long !== ws_flow_event_own_key('access.ending', str_repeat('1', 81)), 'and another key stays another');

	$key = function ($payload, $event = 'order.abandoned') {
		return ws_flow_anchor_start_key(array('id' => 3), 'event', array('event' => $event, 'event_payload' => $payload), 1764500000);
	};

	pg_assert_same('key:order.abandoned:12', $key(array('id' => 12, '_event' => '5-1764500000', '_key' => '12')), 'told again, the same start');
	pg_assert_same('event:5-1764500000', $key(array('id' => 12, '_event' => '5-1764500000')), 'without a key, the event names the start');
	pg_assert_same('event:5-1764500000', $key(array('id' => 12, '_event' => '5-1764500000', '_key' => '12'), 'order.created'));

	$start = pg_test_function_source('ws_events_start');
	pg_assert_contains("unset(\$payload['_depth'], \$payload['_flow'], \$payload['_key']);", $start, 'no value of a scheduled action');
}

function test_workspace_profile_start_events_wait_over_the_limit()
{
	$row = array('source_action_id' => '0', 'depth' => '0');

	foreach (workspace_profile_start_events_list() as $event) {
		pg_assert_true(ws_starts_event_waits($event, 0), $event . ' waits');
		pg_assert_false(ws_starts_event_waits($event, 1), $event . ' of a run is a chain');
		pg_assert_true(ws_starts_row_waits($row + array('context' => json_encode(array('event' => $event, 'payload' => array('id' => 1))))));
		pg_assert_same('', ws_starts_there_sql(array('event' => $event, 'payload' => array('id' => 1))), $event . ' is no membership that may have ended');
	}
}

// The places that ask whether the customer is told by mail count a flow that
// mails them as well as a campaign profile.
function test_workspace_profile_start_events_count_as_a_mail()
{
	require_once(__DIR__ . '/helpers/php_run.php');

	$run = pg_test_php_run(<<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
$profile = '';
$flow = '';
function e($text) { return addslashes((string) $text); }
function db_value($sql) { return (($GLOBALS['profile'] !== '') && (strpos($sql, "'" . $GLOBALS['profile'] . "'") !== false)) ? '1' : '0'; }

foreach (array('fn/subscription_customer_price' => array('pg_subscription_price_mail_on', 'pg_subscription_told_by_mail'), 'fn/subscription_change' => array('pg_subscription_change_mails')) as $file => $names) {
	preg_match_all('/^function (\w+)\(.*?^\}/ms', str_replace("\r\n", "\n", file_get_contents($pg_dir . '/includes/' . $file . '.php')), $found, PREG_SET_ORDER);

	foreach ($found as $function) {
		if (in_array($function[1], $names, true)) {
			eval(preg_replace('/^\s*require_once\(.*$/m', '', $function[0]));
		}
	}
}

function pg_event_flow_mails($event, $surely = false) { return $surely && ($GLOBALS['flow'] === $event); }
$out = array();

foreach (array(array('', ''), array('subscription_updated', ''), array('subscription_price_changed', ''), array('', 'subscription.updated'), array('', 'subscription.price_changed')) as $case) {
	list($profile, $flow) = $case;
	$out[] = array(pg_subscription_change_mails(), pg_subscription_price_mail_on());
}

echo json_encode($out);
PHP
	);

	if ($run !== null) {
		pg_assert_same(array(array(false, false), array(true, false), array(false, true), array(true, false), array(false, true)), $run, 'change, price');
	}
}

// A flow that mails only some customers, and no profile: the panel says that
// no e-mail tells the customer.
function test_workspace_profile_start_events_sure_flow_in_the_panel()
{
	require_once(__DIR__ . '/helpers/php_run.php');

	$run = pg_test_php_run(<<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
$graph = null;
function e($text) { return addslashes((string) $text); }
function db_value($sql) { return '0'; }
function lang($text) { return $text; }

foreach (array(
	'subscription_customer_price' => array('pg_subscription_price_mail_on', 'pg_subscription_told_by_mail'),
	'subscription_change'         => array('pg_subscription_change_mails'),
	'subscription_change_shop'    => array('pg_subscription_change_shop_mail_text'),
	'order_ship_mark'             => array('pg_event_flow_mail_pages', 'pg_event_flow_box_sure', 'pg_event_flow_mails_of'),
) as $file => $names) {
	preg_match_all('/^function (\w+)\(.*?^\}/ms', str_replace("\r\n", "\n", file_get_contents($pg_dir . '/includes/fn/' . $file . '.php')), $found, PREG_SET_ORDER);

	foreach ($found as $function) {
		if (in_array($function[1], $names, true)) {
			eval(preg_replace('/^\s*require_once\(.*$/m', '', $function[0]));
		}
	}
}

function pg_event_flow_mails($event, $surely = false) { return pg_event_flow_mails_of($GLOBALS['graph'], $event, array(), $surely); }
$out = array();

foreach (array('condition', 'start') as $before) {
	$graph = array('nodes' => array(
		array('id' => 'start', 'kind' => 'event', 'config' => array('event' => 'subscription.updated')),
		array('id' => 'condition', 'kind' => 'condition', 'config' => array()),
		array('id' => 'mail', 'kind' => 'email', 'config' => array('recipient' => 'record_person', 'page_id' => 0)),
	), 'edges' => array(array('from' => 'start', 'to' => 'condition', 'on' => 'next'), array('from' => $before, 'to' => 'mail', 'on' => 'yes')));
	$out[] = pg_subscription_change_shop_mail_text(false);
}

echo json_encode($out);
PHP
	);

	if ($run !== null) {
		pg_assert_same(array('No e-mail tells the customer: no campaign profile with the action Subscription Changed is on.', 'The customer is e-mailed.'), $run, 'behind a condition, straight from the start');
	}
}
