<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the one list of ready setups and flow templates
 * (includes/workspace/flow_ready.php) as the Site API and Pinegrap AI name
 * them: nothing in it that the Flows screen's own readers do not say, who is
 * offered which, what is left to give, the search, the short form and one
 * entry whole.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/workspace_flow_quick_test.php');
require_once(__DIR__ . '/workspace_flow_api_templates_test.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_templates.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_quick.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_catalogue.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_scopes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_ready.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_flow_ready.php');

function ws_flow_ready_test_events()
{
	return ws_flow_quick_test_fill()['events'];
}

function ws_flow_ready_test_templates($site = array())
{
	return ws_flow_templates($site + array('me' => 5, 'site' => 'https://example.com/', 'email' => 'owner@example.com', 'today' => '2026-10-27',
		'metrics' => array_keys(ws_scheduled_metrics()), 'recap_ai' => true, 'join' => true, 'events' => ws_flow_quick_test_events(), 'records_mail' => true, 'posts_why' => ''));
}

function ws_flow_ready_test_entries($quick = array(), $templates = array())
{
	return ws_flow_ready_entries(ws_flow_quick_test_catalogue($quick), ws_flow_ready_test_templates($templates), ws_flow_ready_test_events());
}

function ws_flow_ready_test_by_key($entries)
{
	return array_column($entries, null, 'key');
}

// Every setup and template of the screen once, with the screen's own answer
// to whether it can run.
function test_ws_flow_ready_is_the_screens_two_lists()
{
	$quick = ws_flow_quick_test_catalogue();
	$templates = ws_flow_ready_test_templates();
	$entries = ws_flow_ready_test_entries();

	pg_assert_same(count($quick['recipes']) + count($templates), count($entries));
	pg_assert_same(count($entries), count(ws_flow_ready_test_by_key($entries)), 'a key names one entry, a setup or a template');

	$areas = array_keys(ws_flow_quick_areas());

	foreach ($entries as $entry) {
		$row = $entry['row'];

		pg_assert_same(array((string) $row['title'], (string) $row['help'], $row['usable'], (string) $row['unusable_reason']),
			array($entry['title'], $entry['help'], $entry['usable'], $entry['unusable_reason']), $entry['key']);
		pg_assert_true(in_array($entry['area'], $areas, true) && ($entry['area'] !== 'popular'), $entry['key'] . ' stands in an area');
	}
}

// A store that is off: the setup and the template stay, with the sentence
// the screen shows, and ask nothing.
function test_ws_flow_ready_says_why_it_cannot_run()
{
	$events = array_filter(ws_flow_quick_test_fill()['events'], function ($event) {
		return ws_flow_template_need_module('event:' . $event) !== 'store';
	}, ARRAY_FILTER_USE_KEY);
	$site = array('events' => array_keys($events), 'site_events' => array_keys($events), 'metrics' => array(), 'site_metrics' => array(), 'join' => true, 'recap_ai' => true,
		'modules' => array('store' => false, 'erp' => true), 'workspace' => true, 'mail' => true, 'sms' => true, 'whatsapp' => true);
	$entries = ws_flow_ready_entries(ws_flow_quick_test_catalogue(array('events' => $events, 'site' => $site)), ws_flow_ready_test_templates(array('metrics' => array()) + $site), $events);
	$by_key = ws_flow_ready_test_by_key($entries);
	$reason = ws_flow_template_unusable_reason('store');
	$kinds = array();

	pg_assert_same(array(false, 'store', $reason, array(), null), array($by_key['thank_order']['usable'], $by_key['thank_order']['unusable_code'], $by_key['thank_order']['unusable_reason'], $by_key['thank_order']['asks'], $by_key['thank_order']['graph']));
	pg_assert_same('orders', $by_key['thank_order']['area']);

	foreach ($entries as $entry) {
		if ($entry['unusable_code'] === 'store') {
			$kinds[$entry['kind']] = true;
			pg_assert_same(array(), ws_flow_ready_ai_entry($entry, '')['asks'] ?? array(), $entry['key']);
			pg_assert_same($reason, ws_flow_ready_ai_entry($entry, '')['cannot_run'], $entry['key']);
			pg_assert_true(!isset(ws_flow_ready_ai_entry($entry, '')['address']), 'nobody is sent to it');
		}
	}

	pg_assert_same(2, count($kinds), 'a setup and a template');
}

// What is left to give: a value, a start, what the graph's check finds.
function test_ws_flow_ready_what_a_setup_asks()
{
	$entries = ws_flow_ready_test_by_key(ws_flow_ready_test_entries());

	pg_assert_same(array(), $entries['thank_order']['asks'], 'ready as it is');
	pg_assert_same('event', $entries['thank_order']['graph']['nodes'][0]['kind']);
	pg_assert_same(1, count($entries['big_order']['asks']));
	pg_assert_same(null, $entries['big_order']['graph'], 'the amount is not guessed');
	pg_assert_same(lang('Choose what starts the flow.'), $entries['task_and_tell']['asks'][0]);
	pg_assert_same(array('', 'workspace', null), array($entries['task_and_tell']['start'], $entries['task_and_tell']['area'], $entries['task_and_tell']['graph']));
	pg_assert_same(2, count($entries['assist_daily']['asks']), 'what it should do and where it reports');
	pg_assert_same(1, count($entries['daily_checkin']['asks']));
	pg_assert_true(in_array(lang('Channel'), $entries['quote_approval']['asks'], true), 'a template by the words of its setup');
}

// The words of a template's setup are the panel's.
function test_ws_flow_ready_setting_labels_are_the_panels()
{
	$strings = ws_flow_js_strings();
	$own = array('page' => 'fl_records_page', 'subject' => 'fl_email_subject');

	foreach (ws_flow_template_setting_types() as $type) {
		pg_assert_same($strings[$own[$type] ?? 'fl_tpl_set_' . $type], ws_flow_ready_setting_label($type), $type);
	}
}

// An application is offered what works with records its scopes read; a
// person, by their own rights, all the screen offers them.
function test_ws_flow_ready_by_the_scopes()
{
	$entries = ws_flow_ready_test_entries();
	$left = function ($scopes) use ($entries) {
		return ws_flow_ready_test_by_key(array_filter($entries, function ($entry) use ($scopes) {
			return ws_flow_ready_readable($entry, $scopes);
		}));
	};

	pg_assert_same(count($entries), count($left(null)));

	$narrow = $left(array('workspace:read'));

	foreach (array('thank_order', 'form_reply', 'welcome_contact', 'booking_tell', 'win_back', 'restock') as $key) {
		pg_assert_true(!isset($narrow[$key]), $key . ' is about records the key does not read');
	}

	pg_assert_true(isset($narrow['weekly_report'], $narrow['hand_task']));
	pg_assert_true(isset($left(array('workspace:read', 'orders:read'))['thank_order']));
	pg_assert_true(!isset($left(array('workspace:read', 'orders:read'))['form_reply']));

	// The setup that reads a contact needs both.
	pg_assert_true(!isset($left(array('workspace:read', 'forms:read'))['form_join_list']));
	pg_assert_true(isset($left(array('workspace:read', 'forms:read', 'customers:read'))['form_join_list']));

	// A module that is off takes its scopes from every key: an entry it
	// keeps from running is judged by what the key was granted, so the key
	// still reads what to turn on.
	$off = array('unusable_code' => 'erp', 'records' => array('invoice'));
	pg_assert_true(ws_flow_ready_readable($off, array('workspace:read'), array('workspace:read', 'erp:read')));
	pg_assert_true(!ws_flow_ready_readable($off, array('workspace:read'), array('workspace:read')));
	pg_assert_true(!ws_flow_ready_readable(array('unusable_code' => '') + $off, array('workspace:read'), array('workspace:read', 'erp:read')), 'the module on: by the scopes in force');

	// With the store off its events are not known here: told by the module.
	pg_assert_same(array('order'), ws_flow_ready_records('event:order.created', array(), array()));
	pg_assert_same(array('invoice'), ws_flow_ready_records('event:erp.invoice.paid', array(), array()));

	// An event no catalogue names is told by its area, never by nothing.
	foreach (array('event:customer.reorder_due' => 'contact', 'event:form.paid' => 'form', 'event:customer.rhythm_stage_changed' => 'contact', 'event:calendar_event.reserved' => 'booking') as $start => $kind) {
		pg_assert_same(array($kind), ws_flow_ready_records($start, array(), array()), $start);
	}

	// Figures of the shop and the ERP, and the records a job goes through.
	foreach (array('orders', 'stock', 'invoices', 'assist_product_texts', 'assist_page_titles') as $key) {
		pg_assert_true(!isset($narrow[$key]), $key);
	}

	// Every kind an event of the site is about has a scope of its own.
	$named = ws_change_named_kinds();

	foreach (ws_flow_ready_test_events() as $event => $info) {
		pg_assert_true(($info['record'] === '') || isset($named[$info['record']]), $event . ' is about ' . $info['record']);
	}
}

function test_ws_flow_ready_search_and_area()
{
	$entries = ws_flow_ready_test_entries();
	$keys = function ($area, $search) use ($entries) {
		return array_column(ws_flow_ready_only($entries, $area, $search), 'key');
	};

	pg_assert_same(count($entries), count($keys('', '')));
	pg_assert_true(in_array('ask_review', $keys('', 'REVIEW ask'), true), 'every word, in any order and case');
	pg_assert_same(array(), $keys('', 'review zebra'));
	pg_assert_true(in_array('thank_order', $keys('orders', ''), true) && !in_array('form_reply', $keys('orders', ''), true));

	$entry = array('title' => 'Siparişe teşekkür', 'help' => '');
	pg_assert_same(array(2, 2), ws_flow_ready_score($entry, '', 'SIPARIS tesekkur'), 'Turkish letters as their plain ones');
}

// Pinegrap AI reads a short list first, then one entry whole.
function test_ws_flow_ready_ai()
{
	$entries = ws_flow_ready_test_entries();
	$all = ws_flow_ready_ai($entries, array('ready' => true));

	pg_assert_same(WS_FLOW_READY_AI_MAX, count($all['ready']));
	pg_assert_same(count($entries), $all['more'] + WS_FLOW_READY_AI_MAX);
	pg_assert_same(count($entries), array_sum(array_column($all['areas'], 'entries')));
	pg_assert_true(strlen((string) json_encode($all, JSON_UNESCAPED_UNICODE)) < 8000, 'a question does not fill the prompt: ' . strlen((string) json_encode($all, JSON_UNESCAPED_UNICODE)));

	$close = ws_flow_ready_ai($entries, array('query' => 'please thank for the zebra'));
	pg_assert_same('thank_order', $close['ready'][0]['key'], 'the closest when none holds every word');
	pg_assert_contains('closest', $close['note']);
	pg_assert_same(array(), ws_flow_ready_ai($entries, array('query' => 'zebra'))['ready']);
	pg_assert_contains('Nothing ready is offered', ws_flow_ready_ai(array(), array())['note']);

	$setup = ws_flow_ready_ai($entries, array('key' => 'daily_checkin'));
	pg_assert_contains('workspace_flows.php?quick=daily_checkin', $setup['address']);
	pg_assert_same(1, count($setup['asks']));

	$template = ws_flow_ready_ai($entries, array('key' => 'quote_approval'));
	pg_assert_true(!isset($template['address']));
	pg_assert_contains('propose_flow', $template['note']);
	pg_assert_true(isset(ws_flow_ready_ai($entries, array('key' => 'nope'))['error']));
	pg_assert_true(isset(ws_flow_ready_ai($entries, array('key' => array('x'), 'query' => array('y')))['ready']), 'an argument of another type is none');
}

// The rows of the Site API: a template's fields as before, the same shape
// for a setup, no boxes in the short form.
function test_ws_flow_ready_api_rows()
{
	$schema = array_keys(ws_api_flow_template_schema());
	sort($schema);

	foreach (ws_flow_ready_test_entries() as $entry) {
		foreach (array(false, true) as $short) {
			$row = ws_api_flow_ready_present($entry, $short);
			$keys = array_keys($row);
			sort($keys);

			pg_assert_same($schema, $keys, $entry['key']);
			pg_assert_same(array($entry['key'], $entry['kind'], $entry['area']), array($row['key'], $row['kind'], $row['area']));
			pg_assert_true(!$short || (($row['graph'] === null) && ($row['roles'] === array())), $entry['key'] . ' short');
			pg_assert_same($entry['kind'] === 'setup', $row['url'] !== null, $entry['key']);
		}

		if ($entry['kind'] === 'template') {
			pg_assert_same(json_encode(ws_api_flow_template_present($entry['row'])), json_encode(ws_api_flow_ready_present($entry, false)), $entry['key']);
		}
	}
}

function test_ws_flow_ready_route_and_tools()
{
	foreach (ws_api_routes() as $route) {
		if ($route['id'] === 'workspace.flow_templates.list') {
			$params = array_column($route['params'], null, 'name');
		}
	}

	pg_assert_same(array_values(array_diff(array_keys(ws_flow_quick_areas()), array('popular'))), $params['area']['values']);

	$tool = function ($name, $description, $properties) {
		return array('name' => $name, 'description' => $description, 'properties' => $properties);
	};

	pg_assert_same(array('id', 'query', 'ready', 'area', 'key'), array_keys(ws_runs_ai_flow_tool($tool)['properties']));

	$propose = ws_flow_ai_tool(ws_flow_kind_catalogue())['function'];

	pg_assert_true(isset($propose['parameters']['properties']->template));
	pg_assert_contains('read_flow with ready', $propose['description']);
}

// Pinegrap AI hands a template over outside any API call, where the file that
// lays it is not loaded yet.
function test_ws_flow_ready_a_template_handed_over()
{
	$row = pg_test_function_source('ws_flow_draft_proposal_row');

	pg_assert_true((strpos($row, '/api_flows.php') !== false) && (strpos($row, '/api_flows.php') < strpos($row, 'ws_api_flow_from_template(')));
	pg_assert_true(strpos($row, "function_exists('ws_api_flow_from_template')") === false, 'a file not loaded is no refusal');
}

// Loaded by the call that lists, not with the module or its routes.
function test_ws_flow_ready_is_loaded_where_it_is_asked()
{
	foreach (array('bootstrap.php', 'api.php', 'parts.php') as $file) {
		pg_assert_true(strpos((string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/' . $file), 'flow_ready.php') === false, $file);
	}
}
