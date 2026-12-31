<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Site keeper's run while its assistant is an application
 * agent (includes/workspace/site_keeper_outside.php): which routes it reads
 * and whose rows they show, that it never deletes, its deadline, what its
 * runs count as, and that every call of it passes the one check of a call.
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

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_assist_jobs.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_outside.php');
require_once(__DIR__ . '/helpers/source_reader.php');

function site_keeper_outside_test_job($set = array())
{
	return $set + array('id' => 9, 'actor_id' => PG_SITE_KEEPER_ID, 'assistant' => 'agent:4', 'node_id' => 'd_a', 'started_at' => 1000, 'config' => '{"time":600}');
}

function test_site_keeper_outside_only_an_agents_keeper_job()
{
	pg_assert_same(true, ws_keeper_outside_is(site_keeper_outside_test_job()));
	pg_assert_same(false, ws_keeper_outside_is(site_keeper_outside_test_job(array('actor_id' => 7))), 'a person\'s flow');

	foreach (array('ai', 'model:4', 'mcp:4', 'claude', '', 'agent:', "agent:4\n") as $assistant) {
		pg_assert_same(false, ws_keeper_outside_is(site_keeper_outside_test_job(array('assistant' => $assistant))), $assistant);
	}
}

// Every read route of the API that is about a kind of record is a kind's list
// or one record of it, or it is refused: a new route is refused until it is
// placed here.
function test_site_keeper_outside_reads_a_closed_list_of_routes()
{
	$routes = ws_keeper_outside_routes();
	$tell_more = array('customers.journey', 'customers.credit', 'customers.hot', 'customers.subscriptions.addresses', 'products.reviews', 'products.marketplaces', 'orders.documents', 'orders.labels.document',
		'orders.proofs.file', 'orders.returns', 'calendars.event_reservations', 'calendars.event_tickets', 'forms.submission_replies', 'forms.submission_revisions', 'erp.invoices.document', 'files.drawings.3d_drafts.get',
		'workspace.tasks.get', 'workspace.tasks.list', 'workspace.tasks.notes.list', 'workspace.site_keeper.get', 'users.list', 'webhooks.list', 'workspace.channels.list');

	foreach ($tell_more as $id) {
		pg_assert_false(isset($routes[$id]), $id);
	}

	foreach ($routes as $id => $tool) {
		$record = ws_assist_api_record($id, array('id' => 5, 'submission_id' => 5));

		pg_assert_true(is_array($record), $id . ' names a kind the gate knows');
		pg_assert_true(in_array($tool, array('read_record', 'search_records'), true), $id);

		// Opened is what one record's own route gives, never a list or a form.
		if ($tool === 'read_record') {
			pg_assert_same(5, $record[1], $id);
		}
	}
}

// A person's rights never stand in the place the keeper has none in.
function test_site_keeper_outside_reads_as_the_keeper_and_nobody_else()
{
	$reader = ws_keeper_outside_reader(array('id' => PG_SITE_KEEPER_ID, 'role' => 2, 'member' => true));

	pg_assert_same(PG_SITE_KEEPER_ID, $reader['id']);
	pg_assert_same(2, $reader['role']);
	pg_assert_same(array(false, false, false), array($reader['manage_ecommerce'], $reader['manage_contacts'], $reader['manage_forms']));

	// The scopes of the kinds the duty names, of those both hold.
	$held = array('orders:read', 'products:read', 'forms:read', 'customers:read', 'workspace:write', 'system:read');
	pg_assert_same(array('orders:read'), ws_keeper_outside_scopes($held, array('order')), 'an order without the forms filled with it');
	pg_assert_same(array('orders:read', 'products:read'), ws_keeper_outside_scopes($held, array('product', 'order')));
	pg_assert_same(array(), ws_keeper_outside_scopes($held, array('page')), 'not the application\'s to read');
	pg_assert_same(array(), ws_keeper_outside_scopes($held, array()));
}

/**
 * ws_keeper_outside_as_keeper() as it stands in the source, with the site
 * answered by $world: viewer, duty, role (the application's owner), kinds.
 */
function site_keeper_outside_test_as_keeper($route, $world = array())
{
	if (!function_exists('PgKeeperOutsideTest\ws_keeper_outside_as_keeper')) {
		eval('namespace PgKeeperOutsideTest; class S { public static $w; public static $app; public static $scopes; } ' . pg_test_function_source('ws_keeper_outside_as_keeper') . '
			function ws_site_keeper_viewer() { return S::$w["viewer"]; }
			function ws_keeper_job_duty($job) { return S::$w["duty"]; }
			function ws_keeper_outside_routes() { return \ws_keeper_outside_routes(); }
			function ws_keeper_outside_reader($viewer) { return \ws_keeper_outside_reader($viewer); }
			function ws_keeper_outside_scopes($scopes, $kinds) { return \ws_keeper_outside_scopes($scopes, $kinds); }
			function ws_keeper_readable($readable, $duty) { return array_fill_keys(S::$w["kinds"], ""); }
			function ws_assist_agents_readable($assistant, $viewer) { return array(); }
			function api_effective_scopes($scopes, $owner) { return $scopes; }
			function api_has_scope($scopes, $scope) { return in_array($scope, $scopes, true); }
			function api_route_scope($route, $scopes) { return $route["scope"]; }
			function api_current_app($app = null) { if ($app !== null) { S::$app = $app; } return S::$app; }
			function api_current_scopes($scopes = null) { if ($scopes !== null) { S::$scopes = $scopes; } return S::$scopes; }');
	}

	\PgKeeperOutsideTest\S::$w = $world + array('viewer' => array('id' => PG_SITE_KEEPER_ID, 'role' => 2), 'duty' => array('key' => 'a'), 'role' => 0, 'kinds' => array('order'));
	\PgKeeperOutsideTest\S::$app = array('id' => 3, 'owner' => array('id' => 7, 'role' => \PgKeeperOutsideTest\S::$w['role'], 'manage_ecommerce' => true));
	\PgKeeperOutsideTest\S::$scopes = array('orders:read', 'forms:read', 'users:read');
	$may = \PgKeeperOutsideTest\ws_keeper_outside_as_keeper(site_keeper_outside_test_job(), $route);

	return array($may, \PgKeeperOutsideTest\S::$app['owner']['id'], \PgKeeperOutsideTest\S::$scopes);
}

function test_site_keeper_outside_a_read_reaches_the_smallest_of_three()
{
	$orders = array('id' => 'orders.list', 'scope' => 'orders:read');
	$kept = array('orders:read', 'forms:read', 'users:read');

	pg_assert_same(array(true, PG_SITE_KEEPER_ID, array('orders:read')), site_keeper_outside_test_as_keeper($orders));
	pg_assert_same(array(false, 7, $kept), site_keeper_outside_test_as_keeper($orders, array('viewer' => null)), 'paused');
	pg_assert_same(array(false, 7, $kept), site_keeper_outside_test_as_keeper($orders, array('duty' => null)), 'no such duty');
	pg_assert_same(array(false, 7, $kept), site_keeper_outside_test_as_keeper($orders, array('role' => 3)), 'the owner of the key reads fewer rows');
	pg_assert_same(array(false, 7, $kept), site_keeper_outside_test_as_keeper($orders, array('kinds' => array('product'))), 'the duty names no order');
	pg_assert_same(array(false, 7, $kept), site_keeper_outside_test_as_keeper(array('id' => 'orders.returns', 'scope' => 'orders:read')), 'a route that tells more');
}

// A permission that names a deletion, whoever wrote it there, gives an
// outside agent none.
function test_site_keeper_outside_never_deletes()
{
	$types = array('page' => array('label' => 'Page', 'tag' => 'page', 'right' => '', 'actions' => array('update', 'delete'), 'fields' => array('title' => array('text', 9, 'Title'))));
	$bin = function () {
		return 'site';
	};
	$duty = function ($assistant) {
		return ws_keeper_plan_duty(ws_keeper_plan(array('v' => 1, 'assistant' => $assistant, 'duties' => array(array('key' => 'a', 'can' => true, 'areas' => array('page_info' => 'apply'), 'tier3' => array('page.delete'))))), 'a');
	};

	pg_assert_same(true, in_array('page.delete', $duty('agent:4')['tier3'], true), 'it stands in the stored text');
	pg_assert_same('read', ws_keeper_allows($duty('agent:4'), 'page', 'delete', array(), $types, $bin));
	pg_assert_same('apply', ws_keeper_allows($duty('agent:4'), 'page', 'update', array('title'), $types, $bin), 'what else it names holds');

	foreach (array('mcp:4', 'claude', 'agent:4 ', '') as $assistant) {
		pg_assert_same(false, ws_keeper_may_delete($assistant, 'page', $bin), $assistant);
	}
}

function test_site_keeper_outside_time_runs_from_the_start()
{
	pg_assert_same(false, ws_keeper_run_late(site_keeper_outside_test_job(), 1599));
	pg_assert_same(true, ws_keeper_run_late(site_keeper_outside_test_job(), 1600));
	pg_assert_same(false, ws_keeper_run_late(site_keeper_outside_test_job(array('started_at' => 0)), 9999), 'it waits for the box');
	pg_assert_same(false, ws_keeper_run_late(site_keeper_outside_test_job(array('assistant' => 'ai')), 9999), 'the site\'s own runner ends by its look');
	pg_assert_same(true, ws_keeper_run_late(site_keeper_outside_test_job(array('config' => '{}')), 1000 + WS_ASSIST_TIME));

	pg_assert_true(ws_keeper_outside_late_said(array('claimed_at' => 0)) !== ws_keeper_outside_late_said(array('claimed_at' => 5)), 'never came, or did not end');
}

// An agent that never comes counts as a failure, so the third pauses the duty.
function test_site_keeper_outside_a_missed_run_failed()
{
	pg_assert_same(true, ws_keeper_run_failed('done', 'time', 9, true));
	pg_assert_same(false, ws_keeper_run_failed('done', 'time', 9));
	pg_assert_same(null, ws_keeper_run_failed('done', 'paused', 9, true), 'a pause is no failure of it');
}

// Which calls ask, and that they ask before they do anything.
function test_site_keeper_outside_every_call_asks_first()
{
	$before = function ($function, $first, $then) {
		$text = pg_test_function_source($function);
		pg_assert_true((strpos($text, $first) !== false) && (strpos($text, $then) !== false) && (strpos($text, $first) < strpos($text, $then)), $function . ': ' . $first);
	};

	$before('ws_api_agent_request_claim', 'ws_keeper_outside_stop($row)', "SET status = 'running'");
	$before('ws_assist_agent_api_answer', 'ws_keeper_outside_stop($row, null, true)', 'ws_assist_claude_answer($row');
	$before('ws_assist_api_changes_propose', 'ws_keeper_outside_call(', 'ws_changes_input(');
	$before('ws_assist_api_changes_propose', 'ws_keeper_rows_kept(', 'ws_changes_store(');
	$before('ws_assist_api_gate', 'ws_keeper_outside_call(', 'ws_assist_api_as_person(');
	$before('ws_keeper_outside_call', 'ws_keeper_outside_stop(', 'ws_keeper_call_over(');
	$before('ws_keeper_outside_call', 'ws_keeper_call_over(', 'ws_keeper_outside_calling(');
	$before('ws_keeper_outside_call', 'ws_keeper_outside_calling(', 'ws_keeper_call_refused(');
	$before('ws_assist_agent_api_answer', 'ws_keeper_words_said(', 'ws_assist_claude_answer($row');
	$before('api_send', '$body = ws_keeper_outside_least(', 'ws_keeper_outside_heard(');
	$before('api_send', 'ws_keeper_outside_heard(', '$hook = api_send_hook()');
}

// An agent is told no more of a customer than the site's own runner: the same
// cut, by whatever route a kind about a person is read.
function test_site_keeper_outside_a_customer_is_told_as_little()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_customers.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_assist_jobs.php');
	$order = array('id' => 7, 'staff_note' => 'Difficult', 'notes' => 'Call 0532 123 45 67', 'total' => 59995, 'billing_first_name' => 'Jo', 'items' => array(array('name' => 'Plate')));
	$read = function ($name, $args, $status, $body) {
		ws_keeper_outside_calling($name ? array('job' => 9, 'request' => 5, 'name' => $name, 'args' => $args) : array());
		$told = ws_keeper_outside_least($status, $body);
		ws_keeper_outside_calling(array());

		return $told;
	};
	$least = array('id' => 7, 'notes' => 'Call [covered]', 'total' => 59995, 'items' => array(array('name' => 'Plate')));

	pg_assert_same($least, $read('read_record', array('type' => 'order', 'id' => 7), 200, $order));
	pg_assert_same(array('data' => array($least)), $read('search_records', array('type' => 'order'), 200, array('data' => array($order))));
	pg_assert_same($order, $read('', array(), 200, $order), 'no call of a run');
	pg_assert_same(array('price' => 5, 'notes' => 'x'), $read('read_record', array('type' => 'product', 'id' => 1), 200, array('price' => 5, 'notes' => 'x')), 'the site\'s own');

	foreach (array_keys(ws_keeper_outside_routes()) as $route) {
		$type = ws_assist_api_record($route, array())[0];
		pg_assert_same(isset(ws_keeper_customer_kinds()[$type]), isset(ws_keeper_customer_readings()[$type]), $route);
	}
}

// What was closed because it could not be read is in the run's record, as it is
// for the site's own runner: the number alone, and only this answer's.
function test_site_keeper_outside_what_was_not_read_is_counted()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_customers.php');

	if (!class_exists('PgKeeperLeastTest\\S', false)) {
		$own = '';

		foreach (array('ws_keeper_outside_least', 'ws_keeper_unread_kept') as $function) {
			$own .= preg_replace('/^\s*require_once\([^\n]*\n/m', '', pg_test_function_source($function));
		}

		eval('namespace PgKeeperLeastTest; class S { public static $kept = array(); }
			function ws_assist_config_change($job, $change) { S::$kept[] = array($job, $change(array("keeper" => array("calls" => 1)))["keeper"]); } ' . $own);
	}

	$read = function ($type, $notes) {
		\PgKeeperLeastTest\S::$kept = array();
		ws_keeper_unread(4);
		ws_keeper_outside_calling(array('job' => 9, 'request' => 5, 'name' => 'read_record', 'args' => array('type' => $type, 'id' => 7)));
		$told = \PgKeeperLeastTest\ws_keeper_outside_least(200, array('id' => 7, 'notes' => $notes, 'items' => array(array('name' => $notes))));
		ws_keeper_outside_calling(array());

		return array($told['notes'], \PgKeeperLeastTest\S::$kept);
	};

	pg_assert_same(array('[covered]', array(array(9, array('unread' => 2, 'calls' => 1)))), $read('order', "Ring \xFF me"));
	pg_assert_same(array('Ring me', array()), $read('order', 'Ring me'), 'all read, nothing to keep');
	pg_assert_same(array('x', array()), $read('product', 'x'), 'the site\'s own');
	ws_keeper_unread(null);
}

/**
 * ws_keeper_outside_heard() as it stands in the source: what one call of a
 * run leaves, as job, opened and what the run was told by.
 */
function site_keeper_outside_test_heard($name, $args, $status, $body)
{
	if (!class_exists('PgKeeperHeardTest\S', false)) {
		eval('namespace PgKeeperHeardTest; class S { public static $did = array(); } ' . preg_replace('/^\s*require_once\([^\n]*\n/m', '', pg_test_function_source('ws_keeper_outside_heard')) . '
			function ws_keeper_outside_calling($set = null) { return \ws_keeper_outside_calling($set); }
			function ws_keeper_opened_by($name, $args, $result, $seen) { return \ws_keeper_opened_by($name, $args, $result, $seen); }
			function ws_keeper_call_kept($job, $opened) { S::$did[] = array("kept", $job, $opened); }
			function ws_site_keeper_viewer() { return array(); }
			function ws_assist_record_ref($viewer, $type, $id) { return array("label" => "Order #100234"); }
			function ws_keeper_outside_told($request, $change) { S::$did[] = array("told", $request, $change(array())); }
			function ws_keeper_told_by($told, $name, $args, $result, $opened) { return $result; }
			function ws_keeper_names_keep($job, $name, $args, $result) {}');
	}

	\PgKeeperHeardTest\S::$did = array();
	ws_keeper_outside_calling(array('job' => 9, 'request' => 5, 'name' => $name, 'args' => $args));
	\PgKeeperHeardTest\ws_keeper_outside_heard($status, $body);
	// A second answer of the same request of PHP is no second call.
	\PgKeeperHeardTest\ws_keeper_outside_heard($status, $body);

	return \PgKeeperHeardTest\S::$did;
}

// Each call of an agent counts once, whatever it is answered, and only a
// record read by its id is opened: the run's ceilings and the checks of what
// it writes stand on this.
function test_site_keeper_outside_each_call_is_counted_with_what_it_opened()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_context.php');
	$order = array('type' => 'order', 'id' => 7);

	pg_assert_same(array(array('kept', 9, array('order:7')), array('told', 5, array('name' => 'Order #100234', 'total' => 5000))), site_keeper_outside_test_heard('read_record', $order, 200, array('total' => 5000)));
	pg_assert_same(array(array('kept', 9, array())), site_keeper_outside_test_heard('read_record', $order, 404, array('error' => array('code' => 'not_found'))), 'refused or gone: counted, nothing opened');
	pg_assert_same(array('kept', 9, array()), site_keeper_outside_test_heard('search_records', array('type' => 'order'), 200, array('data' => array(array('id' => 7))))[0], 'a list opens none');
	pg_assert_same(array(array('kept', 9, array())), site_keeper_outside_test_heard('propose_change', $order, 201, array('changes' => array())), 'what it wrote is no reading');

	ws_keeper_outside_calling(array());
	\PgKeeperHeardTest\S::$did = array();
	\PgKeeperHeardTest\ws_keeper_outside_heard(200, array());
	pg_assert_same(array(), \PgKeeperHeardTest\S::$did, 'no call of a run');
}

// The site writes 599.95 as 59995 to an application: the run read the amount a
// visitor sees, and never the number a hundred times as large.
function test_site_keeper_outside_an_amount_is_read_as_a_visitor_sees_it()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_proof.php');
	ws_keeper_outside_calling(array('job' => 9, 'request' => 5, 'name' => 'read_record', 'args' => array()));
	ws_keeper_outside_money(true);

	foreach (array(59995, 700, 0) as $minor) {
		pg_assert_same($minor, api_money($minor));
	}

	$told = ws_keeper_told_by(array(), 'read_record', array('type' => 'product', 'id' => 35),
		ws_keeper_outside_moneyed(array('price' => 59995, 'stock' => 700, 'lines' => array(array('total' => 700)), 'tax' => 0), ws_keeper_outside_money(true)), array('product:35'));
	$unread = function ($text) use ($told) {
		return ws_keeper_change_unread(array('id' => 9), $told, array('product:35'), array('type' => 'product', 'action' => 'update', 'id' => 35, 'fields' => array('meta_description' => $text)))['about'] ?? '';
	};

	pg_assert_same(array('', '', 'amount', ''), array($unread('599,95 TL'), $unread('$599.95'), $unread('59995 TL'), $unread('7 TL')));
	pg_assert_true(isset($told['figures']['k700']), 'a count of the same number stays read');
	pg_assert_same(array(), ws_keeper_outside_money(true), 'taken once');

	ws_keeper_outside_calling(array());
	api_money(59995);
	pg_assert_same(array(), ws_keeper_outside_money(true), 'no call of a run');
}

function test_site_keeper_outside_a_sentence_names_no_tool_an_agent_lacks()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_notebook.php');
	$settings = ws_keeper_context_settings('');
	$said = ws_keeper_outside_words(ws_keeper_wake_said(array('note' => '', 'page' => 'A line.', 'common' => '', 'size' => ws_keeper_size_words(40)), '', '', '', array(), $settings));
	pg_assert_true(strpos($said, 'A line.') !== false, 'its page is given');

	foreach (array('keeper_note', 'read_record', 'read_site', 'tool call', 'the tools') as $word) {
		pg_assert_false(strpos($said, $word), $word);
	}

	pg_assert_contains((string) $settings['records'] . ' records and ' . $settings['calls'] . ' calls', $said);
}

function test_site_keeper_outside_the_hand_over_names_the_duty()
{
	$text = ws_keeper_outside_handover(ws_assist_claude_handover_text(array('brief' => 'Watch.', 'record' => '', 'job_id' => 9, 'request_id' => 5, 'token' => 'pgj_9_a', 'kinds' => array('order' => ''), 'changes' => array(), 'changes_max' => 3, 'requests' => '/workspace/agent-requests')));

	pg_assert_true(strpos($text, 'a duty of the Site keeper') !== false);
	pg_assert_true(strpos($text, 'the person the flow runs for') === false, 'nobody it runs for');
	pg_assert_true(strpos($text, 'Never delete a record.') !== false);
	pg_assert_true(strpos($text, 'is not taken') !== false);

	$duty = ws_keeper_duty(array('key' => 'a', 'can' => true, 'areas' => array('workspace' => 'read', 'products' => 'read'), 'reads' => array('order')));
	pg_assert_same(array('order', 'product'), array_keys(ws_keeper_outside_kinds(array('order' => '', 'contact' => '', 'product' => '', 'task' => ''), $duty)), 'named, and given by a route');
}

// The MCP version was read in the specification on 2026-12-27; a newer one is
// read before it stands first here.
function test_site_keeper_outside_mcp_version_is_the_one_that_was_read()
{
	foreach (array('/includes/mcp/protocol.php', '/includes/mcp/client.php') as $file) {
		preg_match("/return array\('(\d{4}-\d\d-\d\d)'/", (string) file_get_contents(PG_FUNCTIONS_DIR . $file), $first);
		pg_assert_same('2026-07-28', $first[1] ?? '', $file);
	}
}
