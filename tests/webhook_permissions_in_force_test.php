<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that an application's event subscriptions are never sent more than
 * its own calls may read (includes/api/outbound/webhook_permissions.php):
 * when an event is queued, when a waiting one goes out, and on the panel.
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

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/outbound/webhooks.php');

// One request over the real queueing and delivery (helpers/webhook_owner_run.php):
// an application holding orders:read and webhooks:manage, subscribed to
// order.created, whose owner is a designer unless $change says otherwise.
function webhook_permissions_in_force_test_run($change = array())
{
	$ask = $change + array(
		'role' => 1, 'manages_shop' => true, 'shop' => true, 'kind' => 'server', 'told' => false,
		'scopes' => array('orders:read', 'webhooks:manage'), 'events' => array('order.created'),
		'announce' => array('order.created'), 'waiting' => 'order.created'
	);

	$lines = array();

	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/webhook_owner_run.php') . ' ' . escapeshellarg(base64_encode(json_encode($ask))) . ' 2>&1', $lines);

	$answer = json_decode(implode("\n", $lines), true);

	pg_assert_true(is_array($answer), 'the run answers: ' . implode("\n", $lines));

	return (array) $answer;
}

function test_webhook_permissions_an_owner_who_holds_everything_sees_no_change()
{
	foreach (array(0, 1) as $role) {
		$run = webhook_permissions_in_force_test_run(array('role' => $role));

		pg_assert_same(array('order.created'), $run['queued'], 'queued, role ' . $role);
		pg_assert_same('tried', $run['waiting'], 'the waiting row goes out');
		pg_assert_same(array(), $run['bell'], 'nothing to tell');
	}
}

function test_webhook_permissions_an_owner_made_manager_then_user()
{
	foreach (array(array(2, true), array(3, true), array(3, false)) as $case) {
		$run = webhook_permissions_in_force_test_run(array('role' => $case[0], 'manages_shop' => $case[1]));

		pg_assert_same(array(), $run['queued'], 'nothing queued, role ' . $case[0]);
		pg_assert_same('dropped', $run['waiting'], 'the waiting row is dropped');
		pg_assert_same(array(array('webhook_owner', 'webhooks:manage', 7, 3)), $run['bell'], 'one bell line for both');
		pg_assert_false(isset($run['deleted']), 'the subscription stays');
	}
}

// Told once while its bell row is kept; with the role back it is sent again.
function test_webhook_permissions_told_once_and_back_with_the_role()
{
	$run = webhook_permissions_in_force_test_run(array('role' => 2, 'told' => true));

	pg_assert_same(array(), $run['queued']);
	pg_assert_same(array(), $run['bell'], 'told before');

	$run = webhook_permissions_in_force_test_run(array('role' => 1, 'told' => true));

	pg_assert_same(array('order.created'), $run['queued'], 'the role is back');
}

function test_webhook_permissions_the_application_itself_lacks_one()
{
	$run = webhook_permissions_in_force_test_run(array('scopes' => array('webhooks:manage')));

	pg_assert_same(array(), $run['queued']);
	pg_assert_same(array(array('webhook_scope', 'orders:read', 7, 3)), $run['bell'], 'the application lacks the read');

	$run = webhook_permissions_in_force_test_run(array('scopes' => array('orders:write')));

	pg_assert_same(array(), $run['queued'], 'the read alone keeps no subscription');
	pg_assert_same('dropped', $run['waiting']);
	pg_assert_same(array(array('webhook_scope', 'webhooks:manage', 7, 3)), $run['bell']);

	$run = webhook_permissions_in_force_test_run(array('scopes' => array('orders:write', 'webhooks:manage')));

	pg_assert_same(array('order.created'), $run['queued'], 'a write gives its read');
}

// A person's connection never holds the permission of subscriptions, so an
// application people sign in to is sent nothing, whoever that person is.
function test_webhook_permissions_of_a_connection()
{
	foreach (array('oauth', 'device') as $kind) {
		foreach (array(0, 3) as $role) {
			$run = webhook_permissions_in_force_test_run(array('kind' => $kind, 'role' => $role));

			pg_assert_same(array(), $run['queued'], $kind . ', role ' . $role);
			pg_assert_same('dropped', $run['waiting']);
			pg_assert_same(array(), $run['bell'], 'nobody can give it');
		}
	}

	pg_assert_same(array(), api_webhook_scopes_in_force(array('webhooks:manage'), 'server', null), 'no owner, nothing in force');
}

// A module switched off for the site is refused to every call, and is
// nobody's to repair on the application: no bell line.
function test_webhook_permissions_of_a_module_that_is_off()
{
	$run = webhook_permissions_in_force_test_run(array('shop' => false));

	pg_assert_same(array(), $run['queued']);
	pg_assert_same(array(), $run['bell']);
}

function test_webhook_permissions_the_owner_is_read_once_a_request()
{
	$run = webhook_permissions_in_force_test_run(array('announce' => array('order.created', 'order.created', 'order.created')));

	pg_assert_same(3, count($run['queued']));
	pg_assert_same(1, $run['owner_reads'], 'one read for three events and a delivery');

	$run = webhook_permissions_in_force_test_run(array('announce' => array('customer.created'), 'waiting' => ''));

	pg_assert_same(0, $run['owner_reads'], 'not read for an event nobody listens to');
}

// Why, in the order the way out is looked for.
function test_webhook_permissions_lost_cause()
{
	pg_assert_same('connection', api_webhook_lost_cause('webhooks:manage', 'oauth', array('webhooks:manage'), false));
	pg_assert_same('module', api_webhook_lost_cause('orders:read', 'server', array(), true));
	pg_assert_same('owner', api_webhook_lost_cause('webhooks:manage', 'server', array('orders:read'), false));
	pg_assert_same('application', api_webhook_lost_cause('orders:read', 'server', array('orders:read', 'orders:write'), false));
	pg_assert_same('owner', api_webhook_lost_cause('orders:read', null, array(), false), 'a row older than the kind column');
}

// The panel makes, tries and sends again through the permissions in force,
// never the stored ones.
function test_webhook_permissions_the_panel_asks_the_same()
{
	$panel = pg_test_read_source(PG_FUNCTIONS_DIR . '/api_settings.php');

	foreach (array('webhook_create', 'webhook_sample') as $action) {
		$start = strpos($panel, "\$action === '" . $action . "'");
		$branch = substr($panel, $start, strpos($panel, '} elseif ($action === ', $start + 10) - $start);

		pg_assert_contains('api_webhook_app_scopes(', $branch, $action);
		pg_assert_contains('api_webhook_panel_refusal(', $branch, $action . ' names the way out');
		pg_assert_false(strpos($branch, "json_decode((string)\$owner_app['scopes']") !== false, $action . ' passes no stored permission');
	}

	$start = strpos($panel, "\$action === 'webhook_retry'");

	pg_assert_contains('api_settings_hook_stopped_text(', substr($panel, $start, 2500), 'Send again would throw the held events away');
}

// Every save announces something. The modules' event lists bring the whole
// Workspace, so they are read only for a subscription that listens to the
// event.
function test_webhook_enqueue_leaves_the_modules_alone()
{
	$cases = array(
		array('order.created', array('order.shipped'), false, 'nobody listens to a core event'),
		array('workspace.task.created', array('order.created'), false, 'nobody listens to a module\'s event'),
		array('no.such_event', array('no.such_event'), true, 'a name no list has'),
	);

	foreach ($cases as $case) {
		$run = webhook_permissions_in_force_test_run(array('announce' => array($case[0]), 'events' => $case[1], 'waiting' => ''));

		pg_assert_same($case[2], $run['modules'], $case[3]);
		pg_assert_same(array(), $run['queued'], $case[3] . ': queued');
	}
}
