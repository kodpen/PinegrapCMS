<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the page "3D drawings" of Connections
 * (includes/fn/drawing_3d_page.php): what each state says, the day's numbers
 * with their tones, the numbers of a day that has ended, the row of the
 * registry and that the list and the page ask nobody while they are drawn.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/connections_screen.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/drawing_3d_page.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_windows.php');

const DRAWING_3D_PAGE_TEST_NOW = 1798100000;

// A kept state of a licence with 3D, changed by $more.
function drawing_3d_page_test_state(array $more = array())
{
	$key = str_repeat('0', 16);

	return pg_drawing_3d_state_normalize($more + array(
		'key'       => substr(hash('sha256', 'drawing_3d|' . $key), 0, 16),
		'enabled'   => true,
		'available' => true,
		'daily'     => array('draft' => array('used' => 12, 'most' => 100), 'final' => array('used' => 25, 'most' => 30), 'long' => array('used' => 5, 'most' => 5)),
		'resets_at' => DRAWING_3D_PAGE_TEST_NOW + 3600,
		'asked'     => DRAWING_3D_PAGE_TEST_NOW - 60,
		'tried'     => DRAWING_3D_PAGE_TEST_NOW - 60,
	), $key);
}

function test_drawing_3d_page_says_each_state()
{
	$now = DRAWING_3D_PAGE_TEST_NOW;
	$site = array('key' => true, 'demo' => false, 'on' => true);
	$view = function (array $state, array $more = array()) use ($site, $now) {
		$view = pg_drawing_3d_page_view(drawing_3d_page_test_state($state), $more + $site, $now);

		return $view['is'] . ' ' . $view['state'] . ' ' . $view['tone'];
	};

	pg_assert_same('on connected teal', $view(array()), 'on');
	pg_assert_same('away connected amber', $view(array('available' => false)), 'nobody draws: still on');
	pg_assert_same('away connected amber', $view(array('away_until' => $now + 30)), 'the address does not answer');
	pg_assert_same('away connected amber', $view(array('draw_until' => $now + 30)), 'an order was told nobody draws');
	pg_assert_same('on connected teal', $view(array('away_until' => $now, 'draw_until' => $now)), 'a wait that is over');
	pg_assert_same('not_included off gray', $view(array('enabled' => false)), 'a licence without 3D');
	pg_assert_same('unknown off gray', $view(array('enabled' => false, 'asked' => 0)), 'never answered');
	pg_assert_same('off off gray', $view(array(), array('on' => false)), 'switched off here');
	pg_assert_same('no_key off gray', $view(array(), array('key' => false)), 'no licence key');
	pg_assert_same('no_key off gray', $view(array(), array('key' => false, 'on' => false)), 'the key is the first thing missing');
	pg_assert_same('demo off gray', $view(array(), array('demo' => true)), 'a demonstration site');

	pg_assert_true(
		pg_drawing_3d_page_view(drawing_3d_page_test_state(array('asked' => 0, 'tried' => 0)), $site, $now)['line']
			!== pg_drawing_3d_page_view(drawing_3d_page_test_state(array('asked' => 0)), $site, $now)['line'],
		'not asked yet and not answered are told apart'
	);
}

function test_drawing_3d_page_counts_the_day()
{
	$now = DRAWING_3D_PAGE_TEST_NOW;
	$numbers = function (array $more, $at) {
		$told = array();

		foreach (pg_drawing_3d_page_today(drawing_3d_page_test_state($more), $at)['rows'] as $group => $row) {
			$told[$group] = $row['used'] . '/' . $row['most'] . ' ' . $row['percent'] . ' ' . $row['tone'];
		}

		return $told;
	};

	pg_assert_same(array('draft' => '12/100 12 success', 'final' => '25/30 83 warning', 'long' => '5/5 100 danger'), $numbers(array(), $now), 'each number with its tone');
	pg_assert_same('30/30 100 danger', $numbers(array('used_until' => array('final' => $now + 60)), $now)['final'], 'one the address refused is full, whatever was counted before');
	pg_assert_same('25/30 83 warning', $numbers(array('used_until' => array('final' => $now)), $now)['final'], 'until the time it named');
	pg_assert_same('0/100 0 success', $numbers(array(), $now + 3600)['draft'], 'a day that has ended counts 0');
	pg_assert_same($now + 3600 + 86400, pg_drawing_3d_page_today(drawing_3d_page_test_state(), $now + 3600)['resets_at'], 'and starts again a day later');
	pg_assert_same(array('draft'), array_keys($numbers(array('daily' => array('draft' => array('used' => 1, 'most' => 2))), $now)), 'a number nobody told is not shown');
	pg_assert_same('0/0 0 success', $numbers(array('daily' => array('long' => array('used' => 0, 'most' => 0))), $now)['long'], 'none allowed is no division by zero');
}

// The site's share beside the licence's, and whose of the two ran out.
function test_drawing_3d_page_counts_the_share()
{
	$now = time();
	$rows = function (array $draft, array $more = array(), $at = 0) use ($now) {
		return pg_drawing_3d_page_today(drawing_3d_page_test_state($more + array('resets_at' => $now + 3600, 'daily' => array('draft' => $draft))), $now + $at)['rows']['draft'];
	};
	$told = function (array $row) {
		return $row['used'] . '/' . $row['most'] . ' ' . (($row['site'] === null) ? 'none' : $row['site']['used'] . '/' . $row['site']['most'] . ' ' . $row['site']['tone']) . ' ' . $row['by'];
	};

	pg_assert_same('12/100 8/50 success ', $told($rows(array('used' => 12, 'most' => 100, 'site_used' => 8, 'site_most' => 50))));
	pg_assert_same('60/100 50/50 danger site', $told($rows(array('used' => 60, 'most' => 100, 'site_used' => 50, 'site_most' => 50))));
	pg_assert_same('100/100 8/50 success licence', $told($rows(array('used' => 100, 'most' => 100, 'site_used' => 8, 'site_most' => 50))));
	pg_assert_same('100/100 50/50 danger licence', $told($rows(array('used' => 100, 'most' => 100, 'site_used' => 50, 'site_most' => 50))), 'both');
	pg_assert_same('60/100 50/50 danger site', $told($rows(array('used' => 60, 'most' => 100, 'site_used' => 49, 'site_most' => 50), array('used_until' => array('draft' => $now + 60), 'used_site' => array('draft' => true)))), 'the address said so since');
	pg_assert_same('0/100 0/50 success ', $told($rows(array('used' => 100, 'most' => 100, 'site_used' => 50, 'site_most' => 50), array(), 3600)), 'a day that has ended');
	pg_assert_same('12/100 none ', $told($rows(array('used' => 12, 'most' => 100))), 'an answer without a share');

	$html = function (array $draft) use ($now) {
		return pg_drawing_3d_page_today_html(array('state' => drawing_3d_page_test_state(array('resets_at' => $now + 3600, 'daily' => array('draft' => $draft))), 'site' => array(), 'view' => array('is' => 'on')));
	};
	$share = h(lang(array('string' => 'This site\'s share: {var:1} of {var:2}', 'vars' => array('8', '50'))));

	pg_assert_contains($share, $html(array('used' => 12, 'most' => 100, 'site_used' => 8, 'site_most' => 50)));
	pg_assert_same(0, substr_count($html(array('used' => 12, 'most' => 100)), 'pg-text-meta pg-tabular'), 'no share, no line and no 0');
	pg_assert_contains(h(pg_drawing_3d_used_text('site')), $html(array('used' => 60, 'most' => 100, 'site_used' => 50, 'site_most' => 50)));
	pg_assert_contains(h(pg_drawing_3d_used_text('licence')), $html(array('used' => 100, 'most' => 100, 'site_used' => 50, 'site_most' => 50)));
}

function test_drawing_3d_page_cards()
{
	$html = function (array $state, $is = 'on') {
		return pg_drawing_3d_page_today_html(array('state' => drawing_3d_page_test_state($state), 'site' => array(), 'view' => array('is' => $is)));
	};

	// Far ahead: the card reads the clock itself.
	pg_assert_contains(h(lang('Turning objects and loops')), $html(array('resets_at' => time() + 3600)), 'a row a number');
	pg_assert_contains(h(lang('Shared by every site of this licence.')), $html(array('resets_at' => 0)), 'without a time it still says whose they are');
	pg_assert_same('', $html(array('daily' => array())), 'no numbers, no card');
	pg_assert_same('', $html(array(), 'off'), 'nor while it is off here');

	$status = function ($is, array $state = array()) {
		return pg_drawing_3d_page_status_html(array('state' => drawing_3d_page_test_state($state), 'site' => array(), 'view' => array('is' => $is, 'line' => 'A <b>line</b>')));
	};

	pg_assert_contains('A &lt;b&gt;line&lt;/b&gt;', $status('on'), 'escaped');
	pg_assert_contains('data-drawing3d-ask', $status('not_included'), 'a changed licence can be asked for again');
	pg_assert_false(strpos($status('off'), 'data-drawing3d-ask') !== false, 'switched off here, nobody is asked');
	pg_assert_contains('pgset-software', $status('no_key'), 'no key: the way to its field');
	pg_assert_contains(h(lang('the last try got no answer')), $status('on', array('tried' => DRAWING_3D_PAGE_TEST_NOW)), 'a try without an answer is said');
	$refused = $status('unknown', array('asked' => 0, 'tried' => DRAWING_3D_PAGE_TEST_NOW, 'refused' => '422 quite_unknown'));
	pg_assert_contains('422 quite_unknown', $refused, 'a refused try is said with its code, never answered before or not');
	$refused = $status('on', array('tried' => DRAWING_3D_PAGE_TEST_NOW, 'refused' => '422'));
	pg_assert_contains(h(lang(array('string' => 'the last try was refused: {var:1}', 'vars' => array('422')))), $refused);
	pg_assert_false(strpos($refused, h(lang('the last try got no answer'))) !== false, 'and is no try without an answer');
	pg_assert_false(strpos($status('on'), h(lang('the last try got no answer'))) !== false, 'an answered one is not');
}

function test_drawing_3d_page_is_a_row_of_connections()
{
	$row = pg_connections_registry()['drawing_3d'];

	pg_assert_same(array('ai', 'connections.php'), array($row['group'], $row['place']), 'in the group AI, on its own page');
	pg_assert_false(isset($row['found_at']), 'under no Site Settings card\'s gate, the Workspace\'s neither');
	pg_assert_same('includes/fn/drawing_3d.php', pg_connections_screen_reader_file($row['state']['function']), 'its reader is found where nothing loaded it');
	pg_assert_same(array('status', 'details', 'uses'), pg_connections_screen_page_cards('drawing_3d', array()), 'Status, Today, Where it is used');
	pg_assert_true(pg_connections_screen_page_here('drawing_3d', array()), 'its page holds its settings');
	pg_assert_same(lang('3D drawings'), pg_connections_screen_name('drawing_3d', $row), 'its name is translated');

	// The Privacy centre's row (pg_drawing_3d_transfer()) and the registry
	// say the same of what is sent.
	pg_assert_same(array('TR', false), array($row['country'], $row['data'] !== array('none')), 'where to, and no personal data');
}

// The address may take seconds: no list and no page waits for it, and a
// request that asks holds no session.
function test_drawing_3d_page_waits_for_nobody()
{
	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/connections.php');
	$page = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/drawing_3d_page.php');

	pg_assert_same(1, substr_count($screen, 'pg_drawing_3d_status('), 'asked in one place');
	pg_assert_same(0, substr_count($page, 'pg_drawing_3d_status('), 'and never while the page is drawn');
	pg_assert_true(preg_match('/pg_drawing_3d_page_may_open\(\$user\)\) \{\s+session_write_close\(\);\s+pg_drawing_3d_status\(/', $screen) === 1, 'behind the gate, the session let go first');
}

// Whoever may open Connections, whatever the Workspace does: no switch of
// the Workspace is asked, and the row, "Check again" and the switch's post
// ask the one function.
function test_drawing_3d_page_opens_as_connections_does()
{
	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/connections.php');

	foreach (array(0, 1, 2) as $role) {
		pg_assert_true(pg_drawing_3d_page_may_open(array('id' => 7, 'role' => $role)), 'role ' . $role . ' opens Connections');
		pg_assert_true(pg_drawing_3d_page_may_open(array('id' => 7, 'role' => (string) $role)), 'as the database gives it');
	}

	pg_assert_false(pg_drawing_3d_page_may_open(array('id' => 7, 'role' => 3)), 'a user below a manager does not');
	pg_assert_false(pg_drawing_3d_page_may_open(array()), 'nor a person without a role');

	pg_assert_contains("(\$id === 'drawing_3d') && !pg_drawing_3d_page_may_open(\$user)", $screen, 'the row, so its page');
	pg_assert_contains("(\$action === 'drawing_3d_ask') && pg_drawing_3d_page_may_open(\$user)", $screen, 'Check again');
	pg_assert_contains("(\$action === 'drawing_3d_switch') && pg_drawing_3d_page_may_open(\$user)", $screen, 'the switch');
	pg_assert_same(0, substr_count($screen, 'function connections_drawing_3d_may_'), 'and nothing beside it');
}

// The other rows of the group keep the assistants' gate.
function test_drawing_3d_page_leaves_the_other_gates()
{
	$registry = pg_connections_registry();
	$tools = array('connections.php' => 'Connections');

	$shown = function (array $categories) use ($registry, $tools) {
		$ids = array();

		foreach ($registry as $id => $row) {
			if (($row['group'] === 'ai') && pg_connections_screen_may_see($row['place'], $categories, $tools, true)
				&& (!isset($row['found_at']) || pg_connections_screen_may_see($row['found_at'], $categories, $tools, true))) {
				$ids[] = $id;
			}
		}

		return $ids;
	};

	$off = $shown(array('languages' => true));

	pg_assert_true(in_array('drawing_3d', $off, true), 'with the Workspace off the row is there');
	pg_assert_same(array(), array_values(array_intersect($off, array('pinegrap_ai', 'claude', 'openai', 'anthropic', 'gemini', 'mistral', 'deepseek', 'openrouter', 'azure_openai', 'alibaba', 'perplexity', 'xai'))), 'the assistants\' rows are not');
	pg_assert_true(in_array('drawing_3d', $shown(array('workspace_assistants' => true)), true), 'and with it on');
}

// The searches read the services' names by their place: 3D drawings is found
// at Connections, and at no card of the Workspace's.
function test_drawing_3d_page_is_found_at_connections()
{
	$places = array();

	foreach (pg_connections_place_keys() as $place => $names) {
		if (in_array('3d drawings', $names, true)) {
			$places[] = $place;
		}
	}

	pg_assert_same(array('connections.php'), $places);
}

// The Privacy centre and the registry's state ask the reader, never the
// Workspace.
function test_drawing_3d_page_is_offered_without_the_workspace()
{
	$reader = pg_test_function_source('pg_drawing_3d_offered') . pg_test_function_source('pg_drawing_3d_page_facts') . pg_test_function_source('pg_drawing_3d_switch');

	pg_assert_same(0, preg_match('/WORKSPACE|\bws_/', $reader));
}

function test_drawing_3d_page_links_what_can_draw()
{
	$tools = array('answer', 'draw_canvas', 'draw_3d');
	$routes = array(array('method' => 'POST', 'path' => '/files'), array('method' => 'POST', 'path' => '/files/drawings/3d-drafts'));
	$names = function (array $tools, array $routes, $agents_url = '#agents', $api_url = 'api_settings.php') {
		return array_keys(pg_drawing_3d_page_places($tools, $routes, $agents_url, $api_url));
	};

	pg_assert_same(array('canvas'), $names(array('answer', 'draw_canvas'), array(array('method' => 'POST', 'path' => '/files/drawings'))), 'neither can draw: the canvas stands alone');
	pg_assert_same(array('canvas', 'assistants'), $names($tools, array()), 'the assistants\' tool is there');
	pg_assert_same(array('canvas', 'api'), $names(array(), $routes), 'the API\'s route is there');
	pg_assert_same(array('canvas', 'assistants', 'api'), $names($tools, $routes), 'both');
	pg_assert_same(array('canvas'), $names($tools, $routes, '', ''), 'a person their pages refuse is led to neither');
	pg_assert_same(array('canvas'), $names(array('read_3d_guide'), array(array('method' => 'GET', 'path' => '/files/drawings/3d-guide'), array('method' => 'GET', 'path' => '/files/drawings/3d-drafts'))), 'reading how is not drawing');
}

// Neither list is kept here: the assistants' is the one a request's tools are
// held against, the API's is the one the router answers from.
function test_drawing_3d_page_asks_the_lists()
{
	$source = pg_test_function_source('pg_drawing_3d_page_places_for');

	pg_assert_contains('ws_assistant_abilities()', $source);
	pg_assert_contains('api_schema()', $source);
	pg_assert_contains("pg_settings_may_open(\$category, \$user)", $source, 'the assistants\' settings refuse who may not open them, everybody while the Workspace is off');
}
