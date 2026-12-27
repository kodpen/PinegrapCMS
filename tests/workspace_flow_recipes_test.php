<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the ready setups of Flows quick setup: one file an area
 * (includes/workspace/flow_recipes/), the parts they are made of
 * (flow_recipes.php), each a graph with no fault of its shape on every start
 * it fits, and which of them a site or a person cannot have, dimmed with one
 * sentence or left out (ws_flow_quick_recipe_usable()).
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/messages_automatic.php');

// What a site that has everything gives; $lacks changes it.
function workspace_flow_recipes_test_site($lacks = array())
{
	$events = ws_flow_quick_test_events();

	return $lacks + array('events' => $events, 'site_events' => $events, 'metrics' => array(), 'site_metrics' => array(), 'join' => true, 'recap_ai' => true,
		'modules' => array('store' => true, 'erp' => true), 'workspace' => true, 'mail' => true, 'sms' => true, 'whatsapp' => true);
}

function workspace_flow_recipes_test_by_key($overrides = array())
{
	return array_column(ws_flow_quick_test_catalogue($overrides + array('site' => workspace_flow_recipes_test_site()))['recipes'], null, 'key');
}

// Each file is an area of the rail with the one function named after it.
function test_workspace_flow_recipes_files_are_areas()
{
	$areas = ws_flow_quick_areas();
	$found = array();

	foreach (glob(PG_FUNCTIONS_DIR . '/includes/workspace/flow_recipes/*.php') as $file) {
		$area = basename($file, '.php');
		$found[] = $area;

		pg_assert_true(isset($areas[$area]) && ($area !== 'popular'), $area . ' is an area');
		pg_assert_contains('function ws_flow_recipes_' . $area . '($make)', (string) file_get_contents($file));
	}

	$listed = array_values(array_unique(array_column(ws_flow_quick_recipes(array('me' => 5)), 'area')));

	sort($found);
	sort($listed);
	pg_assert_same($found, $listed, 'every file gives its recipes');
}

// The shape every recipe has, and a graph without a fault on each start it
// fits, the conditions it asks filled.
function test_workspace_flow_recipes_each_builds_on_each_start()
{
	$catalogue = ws_flow_quick_test_catalogue();
	$keys = array();

	foreach ($catalogue['recipes'] as $recipe) {
		pg_assert_true(preg_match('/^[a-z0-9_]{1,64}$/', $recipe['key']) === 1, $recipe['key'] . ' can stand in an address');
		$keys[] = $recipe['key'];

		foreach ($recipe['fits'] as $fit) {
			$start = ($fit === 'record') ? 'event:order.created' : $fit;
			$when = array_map(function ($row) {
				return array('value' => ($row['value'] !== '') ? $row['value'] : '1') + $row;
			}, $recipe['only_when']);
			$built = ws_flow_quick_graph($catalogue, array('start' => $start, 'config' => $recipe['config'], 'only_when' => $when, 'steps' => $recipe['steps']));

			pg_assert_true($built['ok'], $recipe['key'] . ' builds on ' . $fit . ': ' . $built['error']);
			pg_assert_same(array(), $built['ok'] ? ws_flow_quick_test_shape_problems($built['graph']) : array(), $recipe['key'] . ' on ' . $fit);
		}
	}

	pg_assert_same($keys, array_values(array_unique($keys)), 'a key is one recipe\'s');
	pg_assert_same(count(ws_flow_quick_recipes(array('me' => 5))), count($keys), 'staff on a full site is offered every one');
	pg_assert_same(array(), array_values(array_diff(ws_flow_quick_recipes_first(), $keys)), 'the most used are recipes');
	pg_assert_same(6, count(ws_flow_quick_recipes_first()));
}

// The parts of a schedule start: dates of the site's calendar, whatever
// zone PHP runs in, and settings the start box takes as they are.
function test_workspace_flow_recipes_schedule_parts()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_recipes.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_quick.php');

	// A Friday.
	$make = new WsFlowRecipeParts(array('me' => 5, 'today' => '2026-12-25'));

	pg_assert_same(array('2026-12-26', '09:00', 'daily'), array_slice(array_values($make->daily('09:00')), 0, 3));
	pg_assert_same('2026-12-28', $make->weekly('09:00')['date'], 'the next Monday');
	pg_assert_same(array(1), $make->weekly('09:00')['days']);
	pg_assert_same('2027-01-01', $make->weekly('09:00', 5)['date'], 'today\'s day: a week on');
	pg_assert_same('2027-01-01', $make->monthly('09:00')['date']);

	foreach (array($make->daily('09:00'), $make->weekly('08:30', 3), $make->monthly('10:00')) as $config) {
		$built = ws_flow_quick_graph(ws_flow_quick_test_catalogue(), array('start' => 'schedule', 'config' => $config, 'steps' => array($make->tell('Hello'))));

		pg_assert_same(array(), array_filter(ws_flow_graph_check($built['graph']), function ($problem) {
			return empty($problem['warning']);
		}), $config['repeat'] . ' is a start with nothing missing');
	}

	pg_assert_same("One\n\nTwo", $make->mail('S', array('One', 'Two'))['config']['body']);
	pg_assert_same('Text', $make->sms('Text')['config']['text']);
}

// The site lacks something: the recipe stays, dimmed, with one sentence.
function test_workspace_flow_recipes_dimmed_by_the_site()
{
	foreach (workspace_flow_recipes_test_by_key() as $key => $recipe) {
		pg_assert_same(array(true, '', ''), array($recipe['usable'], $recipe['unusable_code'], $recipe['unusable_reason']), $key . ' usable on a full site');
	}

	// No store: no such event, and no customer who stopped ordering.
	$fill = ws_flow_quick_test_fill();
	$left = array_filter($fill['events'], function ($event) {
		return !preg_match('/^(order|stock|inventory|marketplace|shipment|cart_quote|subscription|credit|product\.review)\./', $event);
	}, ARRAY_FILTER_USE_KEY);
	$no_store = array('events' => $left, 'starts' => array('manual', 'schedule', 'mention', 'web', 'join', 'row'),
		'site' => workspace_flow_recipes_test_site(array('events' => array_keys($left), 'site_events' => array_keys($left), 'modules' => array('store' => false, 'erp' => true))));
	$list = workspace_flow_recipes_test_by_key($no_store);

	foreach (array('thank_order', 'ask_review', 'approve_order', 'win_back', 'restock') as $key) {
		pg_assert_same(array(false, 'store', 'Turn on the online store to use this template.', ''),
			array($list[$key]['usable'], $list[$key]['unusable_code'], $list[$key]['unusable_reason'], $list[$key]['start']), $key);
	}

	pg_assert_true($list['form_reply']['usable']);
	pg_assert_true($list['task_and_tell']['usable'], 'a form is a record too');

	$catalogue = ws_flow_quick_test_catalogue($no_store);

	pg_assert_false(in_array('orders', array_column($catalogue['areas'], 'key'), true), 'no start of the area');
	pg_assert_true(in_array('orders', array_column($catalogue['recipe_areas'], 'key'), true), 'the dimmed ones keep their area\'s name');

	// No way for a message to leave.
	$list = workspace_flow_recipes_test_by_key(array('site' => workspace_flow_recipes_test_site(array('mail' => false))));

	pg_assert_same(array('mail', 'Set up how e-mail leaves the site to use this template.'), array($list['thank_order']['unusable_code'], $list['thank_order']['unusable_reason']));
	pg_assert_true($list['restock']['usable'], 'a task and a notice need no e-mail');

	foreach (array('sms' => 'Set up SMS to use this template.', 'whatsapp' => 'Set up WhatsApp to use this template.', 'write_post' => 'Set up Pinegrap AI to use this template.') as $kind => $sentence) {
		$usable = ws_flow_quick_recipe_usable(array('fits' => array('manual'), 'steps' => array(array('kind' => 'condition', 'config' => array(), 'steps' => array(array('kind' => $kind, 'config' => array()))))),
			array('manual' => array('record' => '')), array('events' => array(), 'site' => workspace_flow_recipes_test_site(array('sms' => false, 'whatsapp' => false, 'recap_ai' => false))));

		pg_assert_same(array('off', $sentence), array($usable['state'], $usable['reason']), $kind);
	}

	// The Workspace off: a task needs it, an e-mail does not.
	$list = workspace_flow_recipes_test_by_key(array('kinds' => array_values(array_diff(array_keys(ws_flow_kinds()), ws_flow_kinds_workspace())), 'person_kinds' => null,
		'site' => workspace_flow_recipes_test_site(array('workspace' => false))));

	pg_assert_same('workspace', $list['task_and_tell']['unusable_code']);
	pg_assert_true($list['thank_order']['usable']);
}

// What the person may not have is not shown: a kind of box, an event of the
// site. One of several starts is enough.
function test_workspace_flow_recipes_hidden_from_the_person()
{
	$list = workspace_flow_recipes_test_by_key(array('kinds' => ws_flow_member_kinds()));

	pg_assert_false(isset($list['thank_order']), 'a member sends no e-mail');
	pg_assert_true($list['restock']['usable']);

	$events = array_intersect_key(ws_flow_quick_test_fill()['events'], array_flip(array('booking.confirmed')));
	$list = workspace_flow_recipes_test_by_key(array('events' => $events, 'starts' => array('manual'), 'site' => workspace_flow_recipes_test_site(array('events' => array_keys($events)))));

	pg_assert_same(array('booking_tell', 'task_and_tell', 'hand_task'), array_keys($list), 'the rest wait for what the person may not see');
	pg_assert_same('event:booking.confirmed', $list['booking_tell']['start'], 'the first of its starts they have');
	pg_assert_same('', $list['task_and_tell']['start'], 'chosen in the dialog');
}

// A dimmed one is offered under no start and on no other screen.
function test_workspace_flow_recipes_dimmed_nowhere_else()
{
	$catalogue = ws_flow_quick_test_catalogue(array('site' => workspace_flow_recipes_test_site(array('mail' => false))));

	pg_assert_same(array('big_order', 'task_and_tell'), array_column(ws_flow_quick_recipes_for($catalogue, 'event:order.created'), 'key'));
	pg_assert_same(array(), pg_messages_send_recipes($catalogue['recipes'], $catalogue['starts']), 'Automatic sends');
}
