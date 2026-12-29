<?php
/**
 * A person's own connection looks at the open panel screen and offers values
 * for it from outside the talk (includes/workspace/ai_screen_outside.php,
 * api_screen.php).
 */

if (!defined('PG_API_ENTRY')) {
	define('PG_API_ENTRY', true);
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/assistant_panel.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/response.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/scopes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/missing_permission.php');
require_once(PG_FUNCTIONS_DIR . '/includes/oauth/rules.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php');

const ASSISTANT_SCREEN_OUTSIDE_USER = 987654301;
const ASSISTANT_SCREEN_OUTSIDE_PAGE = 'abcdef12';

function assistant_screen_outside_test_form($screen = 'edit_contact.php', $page = ASSISTANT_SCREEN_OUTSIDE_PAGE)
{
	return json_encode(array('look' => $page . '-1', 'screen' => $screen, 'title' => 'Edit Contact', 'fields' => array(
		array('key' => 'first_name', 'label' => 'First Name', 'type' => 'text'),
		array('key' => 'affiliate_approved', 'label' => 'E-mail', 'type' => 'checkbox'),
		array('key' => 'country', 'label' => 'Country', 'type' => 'select', 'choices' => array(array('TR', 'Turkey'))),
		array('key' => 'pass', 'label' => 'Password', 'type' => 'password'),
		array('key' => 'variants', 'label' => 'Variants', 'type' => 'variants', 'axes' => array(array('Size', array('S')))),
	)));
}

// The person's column open and watching, for as long as $run runs.
function assistant_screen_outside_test_with($run)
{
	$user = ASSISTANT_SCREEN_OUTSIDE_USER;
	$kept = $_SESSION ?? array();
	$_SESSION['pg_assistant_panel_watch'] = 1;
	$_SESSION['pg_assistant_panel_open'] = 1;

	try {
		ws_ai_screen_watch_mark($user, true);
		pg_assistant_panel_mark($user, true);
		$run($user);
	} finally {
		ws_ai_screen_watch_mark($user, false);
		pg_assistant_panel_mark($user, false);
		$_SESSION = $kept;
	}
}

// A look of a connection the column has answered; its id.
function assistant_screen_outside_test_look($user, $device = 5, $screen = 'edit_contact.php', $page = ASSISTANT_SCREEN_OUTSIDE_PAGE)
{
	// Nobody answers while it waits, so the ask is left by hand.
	$id = 's' . $user . '-' . bin2hex(random_bytes(12));
	ws_ai_outside_change($id, function () use ($user, $device) {
		return array('user' => $user, 'device' => $device, 'app' => 'Claude', 'asked' => time());
	}, true);
	ws_ai_outside_change($user, function ($person) use ($id) {
		$person['looks'][$id] = time();

		return $person;
	}, true);
	pg_assert_true(ws_ai_outside_answer($user, array('text' => 'Heading: Edit Contact', 'form' => assistant_screen_outside_test_form($screen, $page), 'title' => 'Edit Contact', 'screen' => $screen)) > 0, 'the look is answered');

	return $id;
}

function assistant_screen_outside_test_values($name = 'Ada')
{
	return array(array('key' => 'first_name', 'value' => $name), array('key' => 'affiliate_approved', 'value' => 'on'));
}

function assistant_screen_outside_test_act($user, $request)
{
	return ws_ai_outside_act(array('id' => $user), $request)['data'];
}

// An id names its person; anything else is no look, a path least of all.
function test_assistant_screen_outside_ids()
{
	$hex = str_repeat('a', 24);
	pg_assert_same(12, ws_ai_outside_user('s12-' . $hex));

	foreach (array('', 's0-' . $hex, 's12-' . $hex . "\n", 's12-../../x', '12', 12, null, array('s12-' . $hex), 's12-' . strtoupper($hex)) as $bad) {
		pg_assert_same(0, ws_ai_outside_user($bad));
	}

	pg_assert_contains('/data/temp/assistant_outside_12_' . $hex, ws_ai_outside_path('s12-' . $hex));
	pg_assert_same('', ws_ai_outside_path('12'));
	pg_assert_same('', ws_ai_outside_path(0));
}

// The reasons: the switch, the column, a tab no longer in front.
function test_assistant_screen_outside_reach()
{
	$user = ASSISTANT_SCREEN_OUTSIDE_USER;
	pg_assert_same('off', ws_ai_outside_reach($user));
	pg_assert_same('off', ws_ai_outside_look($user, 5, 'Claude', 0)['why']);

	assistant_screen_outside_test_with(function ($user) {
		pg_assert_same('', ws_ai_outside_reach($user));
		file_put_contents(ws_ai_screen_path($user, 'watch'), (string) (time() - 300));
		pg_assert_same('away', ws_ai_outside_reach($user), 'the switch was not turned off, the tab went');
		ws_ai_screen_watch_mark($user, true);
		pg_assistant_panel_mark($user, false);
		pg_assert_same('shut', ws_ai_outside_reach($user));
	});

	$said = array_map('ws_ai_outside_refusal', array('off', 'shut', 'away', 'late'));
	pg_assert_same(4, count(array_unique($said)), 'each reason has its words');
}

// Asked and never answered: said as late, and nothing is left behind.
function test_assistant_screen_outside_late()
{
	assistant_screen_outside_test_with(function ($user) {
		$look = ws_ai_outside_look($user, 5, 'Claude', 0);
		pg_assert_same(array('seen' => false, 'why' => 'late'), $look);
		pg_assert_same(array(), glob(ws_ai_outside_path($user) . '_*'));
		pg_assert_same(0, ws_ai_outside_answer($user, array('text' => 'late')), 'an answer that comes afterwards makes no look');
		pg_assert_same(array(), glob(ws_ai_outside_path($user) . '_*'));
	});
}

// The answer: the screen named, its fields, never a password or the table of
// a product's variants.
function test_assistant_screen_outside_answer()
{
	assistant_screen_outside_test_with(function ($user) {
		$file = ws_ai_outside_file(assistant_screen_outside_test_look($user));
		pg_assert_same('Edit Contact', $file['title']);
		pg_assert_same('edit_contact.php', $file['screen']);
		pg_assert_same(array('first_name', 'affiliate_approved', 'country'), array_keys($file['screen_form']['fields']));

		// A closed screen is named and read, no field of it is listed.
		foreach (array('edit_user.php', 'api_settings.php', 'connections.php', 'settings_payment.php') as $screen) {
			$id = assistant_screen_outside_test_look($user, 5, $screen);
			pg_assert_same(null, ws_ai_fill_look_of($id), $screen);
			$sent = ws_ai_outside_fill($user, 5, $id, assistant_screen_outside_test_values());
			pg_assert_same('refused', $sent['code'], $screen);
			pg_assert_same(null, ws_ai_outside_file($user)['fill'] ?? null, $screen . ': no card');
		}
	});
}

// The bell's look: only a session with the switch on and the column open
// hears anything, and a fill shows on the page it was made for alone.
function test_assistant_screen_outside_poll()
{
	assistant_screen_outside_test_with(function ($user) {
		$page = array('page' => ASSISTANT_SCREEN_OUTSIDE_PAGE);
		pg_assert_same(array('look' => false, 'fill' => null, 'looked' => null), ws_ai_outside_poll($user, $page));

		ws_ai_outside_change($user, function ($person) use ($user) {
			$person['looks']['s' . $user . '-' . str_repeat('b', 24)] = time();

			return $person;
		}, true);
		pg_assert_true(ws_ai_outside_poll($user, $page)['look']);
		pg_assert_false(ws_ai_outside_poll($user + 1, $page)['look'], 'another person hears nothing of it');
		pg_assistant_panel_mark($user + 1, false);
		ws_ai_screen_watch_mark($user + 1, false);

		$id = assistant_screen_outside_test_look($user);
		$sent = ws_ai_outside_fill($user, 5, $id, assistant_screen_outside_test_values());
		pg_assert_same('waiting', $sent['state']);
		pg_assert_same(null, ws_ai_outside_poll($user, array('page' => 'zzzzzz99'))['fill'], 'a screen the person went on to');
		pg_assert_same('elsewhere', ws_ai_outside_seen($id, 0));
		pg_assert_same(array('id' => $id, 'rev' => 1), ws_ai_outside_poll($user, $page)['fill']);

		foreach (array('pg_assistant_panel_watch', 'pg_assistant_panel_open') as $key) {
			$_SESSION[$key] = 0;
			pg_assert_same(null, ws_ai_outside_poll($user, $page), $key);
			pg_assert_same(array('gone' => true), assistant_screen_outside_test_act($user, array('do' => 'take', 'id' => $id, 'rev' => 1)), $key);
			$_SESSION[$key] = 1;
		}

		pg_assert_same(null, ws_ai_outside_poll($user, array('page' => '../x')));
		pg_assert_same(null, ws_ai_outside_poll($user, 'x'));
	});
}

// Nothing is handed out before "Fill", and then once.
function test_assistant_screen_outside_fill_and_take()
{
	assistant_screen_outside_test_with(function ($user) {
		$id = assistant_screen_outside_test_look($user);
		$sent = ws_ai_outside_fill($user, 5, $id, array_merge(assistant_screen_outside_test_values(), array(array('key' => 'country', 'value' => 'TR'), array('key' => 'pass', 'value' => 'x'))));
		pg_assert_same(3, $sent['told']['fields']);
		pg_assert_same('pass', $sent['told']['not_written'][0]['key'], 'a field the look does not hold');

		$card = assistant_screen_outside_test_act($user, array('do' => 'card', 'id' => $id, 'rev' => 1))['card'];
		pg_assert_contains('Claude', $card['title']);
		pg_assert_contains('3', $card['title']);
		pg_assert_same('Turkey', $card['rows'][2]['said'], 'a choice by its words');
		pg_assert_false(isset($card['fill']));
		pg_assert_same('shown', ws_ai_outside_seen($id, 0));

		// Another person knows the id and gets nothing.
		pg_assert_same(array('gone' => true), assistant_screen_outside_test_act($user + 1, array('do' => 'take', 'id' => $id, 'rev' => 1)));

		$fill = assistant_screen_outside_test_act($user, array('do' => 'take', 'id' => $id, 'rev' => 1))['fill'];
		pg_assert_same($id, $fill['request']);
		pg_assert_same('Ada', $fill['fields'][0]['value']);
		pg_assert_true(in_array('edit_user.php', $fill['closed']['screens'], true), 'the browser checks the closed screens again');
		pg_assert_same(array('gone' => true), assistant_screen_outside_test_act($user, array('do' => 'take', 'id' => $id, 'rev' => 1)), 'once');

		$report = json_encode(array('state' => 'done', 'rows' => array(array('key' => 'first_name', 'from' => 'Old', 'to' => 'Ada')), 'left' => array(array('key' => 'affiliate_approved', 'why' => 'shut'))));
		pg_assert_same('error', ws_ai_fill_report(array('id' => $user + 1), array('request' => $id, 'report' => $report))['status']);
		pg_assert_same('success', ws_ai_fill_report(array('id' => $user), array('request' => $id, 'report' => $report))['status']);
		$last = ws_ai_outside_last($user, 5);
		pg_assert_same('filled', $last['state']);
		pg_assert_same(1, $last['fields']);
		pg_assert_same('affiliate_approved', $last['not_written'][0]['key']);
		pg_assert_same(null, ws_ai_outside_last($user, 6), 'another connection is told nothing of it');
		pg_assert_false(strpos(file_get_contents(ws_ai_outside_path($id)), 'Old'), 'what stood in the field is not kept');
	});
}

// The same values twice are one card, dismissed ones do not come back, and a
// changed card is shown before it is written.
function test_assistant_screen_outside_twice()
{
	assistant_screen_outside_test_with(function ($user) {
		$id = assistant_screen_outside_test_look($user);
		ws_ai_outside_fill($user, 5, $id, assistant_screen_outside_test_values());
		$again = ws_ai_outside_fill($user, 5, $id, assistant_screen_outside_test_values());
		pg_assert_true($again['repeated']);
		pg_assert_same(1, ws_ai_outside_file($id)['rev']);

		$other = ws_ai_outside_fill($user, 5, $id, array(array('key' => 'first_name', 'value' => 'Grace')));
		pg_assert_false($other['repeated']);
		$answer = assistant_screen_outside_test_act($user, array('do' => 'take', 'id' => $id, 'rev' => 1));
		pg_assert_false(isset($answer['fill']), 'the card the person saw is not the one that waits');
		pg_assert_same(2, $answer['card']['rev']);
		pg_assert_same(array('Grace', lang('On')), array_column($answer['card']['rows'], 'said'), 'laid over the first');

		assistant_screen_outside_test_act($user, array('do' => 'dismiss', 'id' => $id));
		$third = ws_ai_outside_fill($user, 5, $id, array(array('key' => 'first_name', 'value' => 'Grace')));
		pg_assert_same('dismissed', $third['state']);
		pg_assert_true($third['repeated']);
		pg_assert_same(null, ws_ai_outside_poll($user, array('page' => ASSISTANT_SCREEN_OUTSIDE_PAGE))['fill']);
	});
}

// Another person's look, another connection's, one that is gone.
function test_assistant_screen_outside_whose()
{
	assistant_screen_outside_test_with(function ($user) {
		$id = assistant_screen_outside_test_look($user, 5);
		pg_assert_same('unknown', ws_ai_outside_fill($user, 6, $id, assistant_screen_outside_test_values())['code'], 'another connection of the person');
		pg_assert_same('unknown', ws_ai_outside_fill($user, 5, 's' . $user . '-' . str_repeat('c', 24), assistant_screen_outside_test_values())['code']);
		pg_assert_same('unknown', ws_ai_outside_fill($user, 5, '7', assistant_screen_outside_test_values())['code'], 'a talk\'s request');
		pg_assert_same('off', ws_ai_outside_fill($user + 1, 5, $id, assistant_screen_outside_test_values())['code'], 'another member, whose switch is off');
		ws_ai_screen_watch_mark($user + 1, true);
		pg_assistant_panel_mark($user + 1, true);
		$other = ws_ai_outside_fill($user + 1, 5, $id, assistant_screen_outside_test_values());
		ws_ai_screen_watch_mark($user + 1, false);
		pg_assistant_panel_mark($user + 1, false);
		pg_assert_same('unknown', $other['code'], 'another member, watching their own screen');

		// While one connection's values wait another's are held back, the
		// rehearsal too; the same connection's later look takes their place.
		ws_ai_outside_fill($user, 5, $id, assistant_screen_outside_test_values());
		$second = assistant_screen_outside_test_look($user, 6);
		pg_assert_same('busy', ws_ai_outside_fill($user, 6, $second, assistant_screen_outside_test_values(), true)['code']);
		pg_assert_same('busy', ws_ai_outside_fill($user, 6, $second, assistant_screen_outside_test_values())['code']);

		// Its screen is no longer in front: it holds nobody up, and does
		// again once the person is back.
		ws_ai_outside_poll($user, array('page' => 'zzzzzz99'));
		pg_assert_same('', ws_ai_outside_fill($user, 6, $second, assistant_screen_outside_test_values(), true)['code']);
		ws_ai_outside_poll($user, array('page' => ASSISTANT_SCREEN_OUTSIDE_PAGE));
		pg_assert_same('busy', ws_ai_outside_fill($user, 6, $second, assistant_screen_outside_test_values(), true)['code']);

		$third = assistant_screen_outside_test_look($user, 5);
		pg_assert_same('', ws_ai_outside_fill($user, 5, $third, assistant_screen_outside_test_values())['code']);
		pg_assert_same('replaced', ws_ai_outside_state(ws_ai_outside_file($id), time()));
	});
}

// A rehearsal and a wrong shape leave no card.
function test_assistant_screen_outside_writes_nothing()
{
	assistant_screen_outside_test_with(function ($user) {
		$id = assistant_screen_outside_test_look($user);
		$dry = ws_ai_outside_fill($user, 5, $id, assistant_screen_outside_test_values(), true);
		pg_assert_same(array('', 2), array($dry['code'], $dry['told']['fields']));

		foreach (array(array(), 'x', array(array('key' => 'first_name')), array(array('key' => 'first_name', 'value' => 'a', 'user' => 3)), array(array('key' => 'pass', 'value' => 'a')), array(array('key' => 'variants', 'value' => '{"axes":[]}'))) as $bad) {
			$sent = ws_ai_outside_fill($user, 5, $id, $bad);
			pg_assert_same('refused', $sent['code']);
			pg_assert_false(strpos($sent['error'], 'posted'), 'nothing is posted by this road');
		}

		pg_assert_same(null, ws_ai_outside_file($user)['fill'] ?? null);
	});
}

// A fill does not wait for ever, and the switch takes everything with it.
function test_assistant_screen_outside_ends()
{
	assistant_screen_outside_test_with(function ($user) {
		$id = assistant_screen_outside_test_look($user);
		ws_ai_outside_fill($user, 5, $id, assistant_screen_outside_test_values());
		ws_ai_outside_change($id, function ($file) {
			$file['sent'] = time() - WS_AI_OUTSIDE_FILL_TTL - 1;

			return $file;
		});
		pg_assert_same('expired', ws_ai_outside_state(ws_ai_outside_file($id), time()));
		pg_assert_same(array('gone' => true), assistant_screen_outside_test_act($user, array('do' => 'take', 'id' => $id, 'rev' => 1)));

		ws_ai_screen_watch_mark($user, false);
		pg_assert_same(array(), glob(ws_ai_outside_path($user) . '*'));
	});
}

// The routes: both tools, one permission, the person first, the rehearsal
// before the card.
function test_assistant_screen_outside_routes()
{
	$routes = array_column(ws_screen_api_routes(), null, 'id');
	pg_assert_same(array('workspace.screen.get', 'workspace.screen.fill'), array_keys($routes));

	foreach ($routes as $route) {
		pg_assert_same('workspace:screen', $route['scope']);
		pg_assert_false(isset($route['mcp']), $route['id'] . ' is a tool');
		pg_assert_contains('application key gets 403', $route['description']);
		pg_assert_contains('team devices session', $route['details']);
	}

	pg_assert_true($routes['workspace.screen.fill']['dry_run']);
	pg_assert_false(strpos($routes['workspace.screen.fill']['params'][1]['description'], 'variants:'), 'no variants over MCP');
	pg_assert_true(in_array('workspace.screen.fill', array_column(ws_api_routes(), 'id'), true));

	$source = pg_test_function_source('ws_api_screen_caller');
	pg_assert_true(strpos($source, 'ws_api_person_only(') < strpos($source, 'ws_api_viewer('), 'a key is refused first');
}

// Off in every preset, in no assistant's key and no plugin default; a key is
// never sent to tick it.
function test_assistant_screen_outside_permission()
{
	$groups = ws_scope_groups();
	pg_assert_same('', $groups['screen']['read']);
	$groups += api_scope_groups();
	$all = api_assistant_scopes($groups, api_assistant_scopes_left_out());

	foreach (pg_oauth_consent_presets($groups, $all) as $key => $preset) {
		pg_assert_false(strpos(json_encode($preset), 'workspace:screen'), 'preset ' . $key);
	}

	pg_assert_false(in_array('workspace:screen', $all, true));
	pg_assert_false(in_array('workspace:screen', api_plugin_scopes($groups), true));
	pg_assert_true(in_array('workspace:screen', api_missing_never('server'), true));
	pg_assert_false(in_array('workspace:screen', api_missing_never('oauth'), true));
}

// The bell's look answers without the Workspace loaded: every panel screen
// asks it, and only this file is read for it.
function test_assistant_screen_outside_poll_alone()
{
	$user = ASSISTANT_SCREEN_OUTSIDE_USER;
	$code = 'define("PG_FUNCTIONS_DIR", ' . var_export(PG_FUNCTIONS_DIR, true) . ');'
		. '$_SESSION = array("pg_assistant_panel_watch" => 1, "pg_assistant_panel_open" => 1);'
		. 'require PG_FUNCTIONS_DIR . "/includes/workspace/ai_screen.php";'
		. '$user = ' . $user . ';'
		. '$id = "s" . $user . "-" . str_repeat("d", 24);'
		. 'ws_ai_outside_change($id, function () { return array("state" => "waiting", "sent" => time(), "rev" => 1, "screen_form" => array("look" => "abcdef12-1"), "screen_fill" => array("fields" => array(1))); }, true);'
		. 'ws_ai_outside_change($user, function () use ($id) { return array("looks" => array($id => time()), "fill" => $id); }, true);'
		. 'echo json_encode(ws_ai_outside_poll($user, array("page" => "abcdef12")));'
		. 'ws_ai_screen_watch_mark($user, false); pg_assistant_panel_mark($user, false);';
	$said = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=1 -r ' . escapeshellarg($code) . ' 2>&1');
	pg_assert_same(array('look' => true, 'fill' => array('id' => 's' . $user . '-' . str_repeat('d', 24), 'rev' => 1), 'looked' => null), json_decode($said, true), $said);
	pg_assert_same(array(), glob(ws_ai_outside_path($user) . '*'));
}

// A look the column answers while the caller waits: a process beside this
// one plays the column. It may start before the look is asked, so it waits
// for one without an answer. What the caller got.
function assistant_screen_outside_test_waited($user, $device, $answer, $wait = 10)
{
	$code = 'define("PG_FUNCTIONS_DIR", ' . var_export(PG_FUNCTIONS_DIR, true) . ');'
		. 'require PG_FUNCTIONS_DIR . "/includes/workspace/ai_screen.php";'
		. '$until = microtime(true) + 9;'
		. 'do { $ids = array_filter(array_keys((array) (ws_ai_outside_file(' . $user . ')["looks"] ?? array())), function ($id) { return empty(ws_ai_outside_file($id)["answered"]); }); usleep(20000); } while (!$ids && (microtime(true) < $until));'
		. 'foreach ($ids as $id) { ws_ai_outside_change($id, function ($file) { return array_merge($file, ' . var_export($answer, true) . '); }); }';
	$column = proc_open(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($code), array(), $pipes);
	$look = ws_ai_outside_look($user, $device, 'Claude', $wait);
	proc_close($column);

	return $look;
}

// The mark of the last look is made as the text is handed out: the last one
// alone, whichever connection's, and also on a screen that gave no fields.
function test_assistant_screen_outside_looked_kept()
{
	assistant_screen_outside_test_with(function ($user) {
		$answer = array('answered' => time(), 'text' => 'Heading: Orders', 'where' => ws_ai_outside_where('view_orders.php|'), 'session' => ws_ai_outside_session());

		foreach (array(5, 6) as $device) {
			$look = assistant_screen_outside_test_waited($user, $device, $answer);
			pg_assert_true($look['seen']);
			$looked = ws_ai_outside_file($user)['looked'];
			pg_assert_same(array($look['id'], $device), array($looked['id'], $looked['device']));
			pg_assert_true(ws_ai_outside_looked_here($looked, $answer['where'], $answer['session']));
		}

		// Read nothing: no mark, and the one before stands.
		$before = ws_ai_outside_file($user)['looked'];
		pg_assert_same('late', ws_ai_outside_look($user, 7, 'Other', 0)['why']);
		pg_assert_same($before, ws_ai_outside_file($user)['looked']);

		pg_assistant_panel_mark($user, false);
		pg_assert_same('shut', ws_ai_outside_look($user, 7, 'Other', 0)['why']);
		pg_assert_same($before, ws_ai_outside_file($user)['looked']);

		// The switch takes it away, and a look that ends after it makes no
		// file again.
		ws_ai_screen_watch_mark($user, false);
		pg_assert_same('off', ws_ai_outside_look($user, 7, 'Other', 0)['why']);
		pg_assert_false(ws_ai_outside_looked_keep($user, $before['id'], $before));
		pg_assert_same(array(), ws_ai_outside_file($user));
	});
}

// The column's answer names the screen and the session; the names themselves
// are not kept.
function test_assistant_screen_outside_looked_where()
{
	assistant_screen_outside_test_with(function ($user) {
		$id = 's' . $user . '-' . str_repeat('e', 24);
		ws_ai_outside_change($id, function () {
			return array('device' => 5);
		}, true);
		ws_ai_outside_change($user, function () use ($id) {
			return array('looks' => array($id => time()));
		}, true);
		assistant_screen_outside_test_act($user, array('do' => 'look', 'text' => 'x', 'screen' => 'edit_contact.php', 'where' => 'edit_contact.php|contact:7'));
		$file = ws_ai_outside_file($id);
		pg_assert_same(ws_ai_outside_where('edit_contact.php|contact:7'), $file['where']);
		pg_assert_same(ws_ai_outside_session(), $file['session']);
		pg_assert_false(strpos((string) json_encode($file), 'contact:7'), 'the address is not kept');
		ws_ai_outside_forget($user);
	});
}

// On the screen that was looked at alone, and in its session.
function test_assistant_screen_outside_looked_here()
{
	$user = ASSISTANT_SCREEN_OUTSIDE_USER;
	$where = ws_ai_outside_where('edit_contact.php|contact:7');
	$looked = array('id' => 's' . $user . '-' . str_repeat('a', 24), 'device' => 5, 'where' => $where, 'session' => 'one', 'at' => time());

	pg_assert_true(ws_ai_outside_looked_here($looked, $where, 'one'));
	pg_assert_false(ws_ai_outside_looked_here($looked, ws_ai_outside_where('edit_contact.php|contact:8'), 'one'), 'another record');
	pg_assert_false(ws_ai_outside_looked_here($looked, $where, 'two'), 'another session');
	pg_assert_false(ws_ai_outside_looked_here(null, $where, 'one'));
	pg_assert_false(ws_ai_outside_looked_here(array('where' => '') + $looked, ws_ai_outside_where(array('x')), 'one'), 'a screen nobody named');
}

// The line: the connection's own name, whole in the sentence, and the
// parts around it.
function test_assistant_screen_outside_looked_line()
{
	$line = ws_ai_outside_looked_line('s1-x', 'My <b> helper', '14:32');
	pg_assert_same('My <b> helper', $line['name'], 'escaped where it is drawn');
	pg_assert_same($line['before'] . $line['name'] . $line['after'], $line['said']);
	pg_assert_contains('14:32', $line['before'] . $line['after']);
	pg_assert_same(lang('An application'), ws_ai_outside_looked_line('s1-x', ' ', '14:32')['name']);

	$now = strtotime('2026-12-24 12:00:00');
	$today = ws_ai_outside_looked_time($now - 60, $now);
	pg_assert_same(get_absolute_time(array('timestamp' => $now - 60, 'type' => 'time', 'format' => 'plain_text')), $today);
	pg_assert_contains(lang('Yesterday') . ' ', ws_ai_outside_looked_time($now - 86400, $now));
}

// Drawn as text, cut by its width with the whole in the title; one place for
// it, empty or not, and each look spoken once.
function test_assistant_screen_outside_looked_drawn()
{
	$js = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_assistant_panel.js');
	pg_assert_contains('return (reachable() && inFront()) ? {page: me, where: where()} : null;', $js, 'with the call the column makes');
	pg_assert_contains('window.localStorage.getItem(SPOKEN) === looked.id', $js);
	pg_assert_contains('lookedSaid.setAttribute("role", "status");', $js);

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return;
	}

	$script = <<<'JS'
function node(tag) {
	return {tag: tag, className: "", textContent: "", title: "", kids: [], appendChild: function (one) { this.kids.push(one); return one; }, addEventListener: function () {}};
}
global.window = global;
global.document = {readyState: "loading", addEventListener: function () {}, createElement: node, createDocumentFragment: function () { return node("#"); }};
JS;
	$script .= "\n" . pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_assistant_watch_switch.js') . "\n" . $js . "\n" . <<<'JS'
var rows = window.pgAssistantWatching({on: "Watching"}, {id: "a", said: "X <i> looked, 1", before: "", name: "X <i>", after: " looked, 1"}, function () {}).kids;
var empty = window.pgAssistantWatching({on: "Watching"}, null, function () {}).kids[1];
console.log(JSON.stringify([rows[1].title, rows[1].kids.map(function (one) { return one.tag + ":" + one.textContent; }), empty.className, empty.kids.length]));
JS;
	$file = tempnam(sys_get_temp_dir(), 'pglook');
	file_put_contents($file, $script);
	$said = json_decode((string) shell_exec('node ' . escapeshellarg($file) . ' 2>&1'), true);
	unlink($file);
	pg_assert_same(array('X <i> looked, 1', array('span:', 'bdi:X <i>', 'span: looked, 1'), 'pg-text-meta pg-assistant-looked', 0), $said);
	pg_assert_contains('window.pgAssistantWatching(', pg_test_read_source(PG_FUNCTIONS_DIR . '/design_examples.php'));
}

// The connection is asked for in the bell's look, a panel request: a part of
// the API that is closed to the panel would end it with an empty answer.
function test_assistant_screen_outside_looked_in_the_panel()
{
	$user = ASSISTANT_SCREEN_OUTSIDE_USER;
	$code = 'define("PG_FUNCTIONS_DIR", ' . var_export(PG_FUNCTIONS_DIR, true) . '); define("PG_INIT_LOADED", true);'
		. 'function db_value($sql) { return 0; } function pg_schema_has($table, $column = "") { return false; }'
		. 'require PG_FUNCTIONS_DIR . "/includes/workspace/ai_screen.php";'
		. '$looked = array("id" => "s' . $user . '-" . str_repeat("a", 24), "device" => 5, "where" => ws_ai_outside_where("x|1"), "session" => ws_ai_outside_session(), "at" => time());'
		. 'echo json_encode(array("line" => ws_ai_outside_looked(array("id" => ' . $user . '), $looked, "x|1")));';
	$said = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=1 -r ' . escapeshellarg($code) . ' 2>&1');
	pg_assert_same(array('line' => null), json_decode($said, true), $said);
}
