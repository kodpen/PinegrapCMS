<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for who acts in the Site keeper's runs (site_keeper_actor.php): a
 * number that is written once and no account can have, an actor that is
 * there only while a permission lets it act, nobody for whoever looks for a
 * person, and the closed list of a job's tools that do not ask the gate.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_actor.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_making.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/poll_anonymous.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/user_number.php');
require_once(__DIR__ . '/helpers/source_reader.php');
require_once(__DIR__ . '/helpers/php_run.php');

function site_keeper_actor_test_keeper($more = array())
{
	return $more + array('living' => true, 'state' => 'set_up', 'permission' => array('duties' => array(1)), 'allowed_by' => 1, 'allowed_at' => 1000);
}

// The figure stands in one line of the product; every other place names the
// constant. A layer's height in a stylesheet is no account.
function test_site_keeper_number_is_written_once()
{
	$found = array();
	$files = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(
		new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR, FilesystemIterator::SKIP_DOTS),
		function ($file) {
			return !$file->isDir() || !in_array($file->getFilename(), array('data', 'vendor', 'node_modules', 'lib', 'local', 'design_templates'), true);
		}));

	foreach ($files as $file) {
		if (in_array($file->getExtension(), array('php', 'sql'), true) && (preg_match('/(?<!\d)' . PG_SITE_KEEPER_ID . '(?!\d)/', preg_replace('/z-?index["\']?\s*[:=]\s*["\']?\d+/i', '', (string) file_get_contents($file->getPathname()))) === 1)) {
			$found[] = str_replace('\\', '/', substr($file->getPathname(), strlen(PG_FUNCTIONS_DIR) + 1));
		}
	}

	pg_assert_same(array('includes/fn/site_keeper_number.php'), $found);
	pg_assert_same(array(2147483647, PG_SITE_KEEPER_ID + 1), array(WS_POLL_NOBODY, WS_POLL_NOBODY), 'the two reserved numbers: nobody in an anonymous poll, and the keeper below it');
}

// Neither reserved number is taken for the highest account, and an account
// that would come to the keeper's number is not made.
function test_site_keeper_number_is_given_to_no_account()
{
	$out = pg_test_php_run(<<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
$out = array('sql' => array(), 'written' => 0); $kept = '12';
function lang($text) { return $text; }
function output_error($text) { throw new Exception($text); }
function pg_schema_has($table) { return $table !== 'audit_log'; }
function pg_config_text_save($name, $value) { $GLOBALS['out']['written']++; return true; }
function db_value($sql) { return (strpos($sql, 'FROM config_text') !== false) ? $GLOBALS['kept'] : ((strpos($sql, 'MAX(user_id)') !== false) ? '3' : '1'); }
function db($sql) { $GLOBALS['out']['written']++; return true; }
function db_q($sql) { $GLOBALS['out']['sql'][] = $sql; return (strpos($sql, 'information_schema') !== false) ? ((strpos($sql, 'information_schema.TABLES') !== false) ? 'tables' : 'columns') : null; }
// The last column is a view's: only the tables' columns are asked.
function mysqli_row($result) { static $rows = array('tables' => array(array('ws_flows')), 'columns' => array(array('ws_flows', 'owner_id', 'int'), array('flows_view', 'owner_id', 'int'))); return array_shift($rows[$result]); }
PHP
		. str_replace('mysqli_fetch_row(', 'mysqli_row(', preg_replace('/^<\?php/', '', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/user_number.php'))) . "\n" . <<<'PHP'
pg_user_number_found();
$out['sql'] = end($out['sql']);
$kept = (string) (PG_SITE_KEEPER_ID - 2); $out['last'] = pg_user_insert('a', "'b'"); $out['written'] = 0;
$kept = (string) (PG_SITE_KEEPER_ID - 1);
try { pg_user_insert('a', "'b'"); $out['refused'] = false; } catch (Exception $error) { $out['refused'] = true; }
echo json_encode($out);
PHP
	);

	if ($out === null) {
		return;
	}

	pg_assert_same('SELECT MAX(IF(`owner_id` >= ' . PG_SITE_KEEPER_ID . ', 0, `owner_id`)) FROM `ws_flows`', $out['sql'] ?? $out);
	pg_assert_same(array(PG_SITE_KEEPER_ID - 1, true, 0), array($out['last'], $out['refused'], $out['written']));
}

// Living, set up and allowed by a person: anything less and nobody acts.
function test_site_keeper_acts_only_while_it_is_allowed()
{
	pg_assert_true(ws_site_keeper_acts(site_keeper_actor_test_keeper()));

	foreach (array('living' => false, 'state' => 'paused', 'permission' => array(), 'allowed_by' => 0, 'allowed_at' => 0) as $name => $value) {
		pg_assert_same(false, ws_site_keeper_acts(site_keeper_actor_test_keeper(array($name => $value))), $name);
	}

	pg_assert_same(false, ws_site_keeper_acts(null));
}

/**
 * Runs $script with the actor's file, the loaders and the names over a
 * record in $keeper and a user table with nobody in it.
 */
function site_keeper_actor_test_run($script)
{
	$code = '';

	foreach (array('ws_change_viewer_for_id', 'ws_ai_viewer', 'ws_ai_viewers', 'ws_change_person', 'ws_people', 'ws_person_name', 'ws_account_username', 'ws_step_post_box_viewer', 'ws_flow_owners_gone',
		'ws_flow_owner_states', 'ws_flow_start_missed', 'pg_audit_job_name', 'pg_audit_actor', 'ws_viewer_rights') as $name) {
		$code .= pg_test_function_source($name) . "\n";
	}

	$actor = preg_replace('/^<\?php/', '', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_actor.php'));
	$drop = '/^\s*require_once\([^;]*site_keeper(_actor|_channel)?\.php\'\);$/m';

	$out = pg_test_php_run('define("PG_FUNCTIONS_DIR", $pg_dir); require $pg_dir . "/includes/fn/site_keeper_number.php"; define("WS_FLOW_MISSED_QUIET", 60);' . "\n" . <<<'PHP'
define('ECOMMERCE', true); define('PATH', '/'); define('SOFTWARE_DIRECTORY', 'x');
$sql = array(); $told = array(); $team = array(array('id' => 1, 'role' => 0), array('id' => 2, 'role' => 2), array('id' => 4, 'role' => 0)); $off = array();
$keeper = array('living' => true, 'state' => 'set_up', 'permission' => array('duties' => array(1)), 'allowed_by' => 2, 'allowed_at' => 1000);
function lang($text) { return $text; }
function e($text) { return $text; }
function db($sql) { return true; }
function db_item($sql) { $GLOBALS['sql'][] = $sql; return ''; }
function db_items($sql) { $GLOBALS['sql'][] = $sql; return array(); }
function db_value($sql) { $GLOBALS['sql'][] = $sql; return ''; }
function db_values($sql) { return array(); }
function ws_site_keeper() { return $GLOBALS['keeper']; }
function ws_site_keeper_channel_refusal($viewer, $id) { return ($id > 0) ? '' : 'none'; }
function loaded($id) { return array('id' => $id, 'role' => 2, 'member' => true); }
function ws_team_members() { return $GLOBALS['team']; }
function ws_is_team_member($id) { return in_array($id, array_column($GLOBALS['team'], 'id'), true); }
function pg_user_id_is_disabled($id) { return in_array($id, $GLOBALS['off'], true); }
function pg_user_has_disabled_at() { return true; }
function pg_load_user_rows($ids) { return array(); }
function pg_load_user_row($id) { return null; }
function ws_rights_for_ids($ids) { return array(); }
function ws_person_key($id) { return $id . '.0'; }
function ws_people_select() { return 'SELECT'; }
function ws_members_among($ids) { return array(); }
function ws_team_condition() { return '1'; }
function ws_flow_owner_gone_where() { return '1'; }
function ws_flow_tell_of($graph) { return ''; }
function ws_scheduled_chains_ready() { return true; }
function ws_notify($id, $kind, $more) { $GLOBALS['told'][] = $id; return $id; }
function pg_audit_as_job() { return true; }
$id = PG_SITE_KEEPER_ID; $out = array();
PHP
		. "\n" . '$post_box = ' . var_export(pg_test_function_source('ws_step_post_box_viewer'), true) . ";\n" . preg_replace($drop, '', $code) . preg_replace($drop, '', $actor) . "\n" . $script . "\necho json_encode(\$out);");

	if ($out !== null) {
		pg_assert_false(is_array($out) && isset($out['error']), substr((string) ($out['error'] ?? ''), 0, 900));
	}

	return $out;
}

function test_site_keeper_is_loaded_by_its_number_while_it_acts()
{
	$out = site_keeper_actor_test_run('
		foreach (array("set_up", "paused", "ended") as $state) {
			$keeper["state"] = $state;
			$out[$state] = array(ws_change_viewer_for_id($id) !== null, ws_ai_viewer($id) !== null, ws_ai_viewers(array($id))[$id] !== null, ws_step_post_box_viewer($id) !== null, ws_site_keeper_user_row() !== null);
		}
		$keeper["state"] = "set_up"; $viewer = ws_ai_viewer((string) $id);
		$out["viewer"] = array($viewer["id"] === $id, $viewer["role"], $viewer["member"], $viewer["settings"], $viewer["users"], $viewer["designs"], $viewer["of_request"]);
		$out["posts"] = ws_step_post_box_viewer($id)["role"];
		$out["person"] = ws_change_person($id)["role"];
		$out["others"] = array(ws_change_viewer_for_id(0), ws_ai_viewer(0), ws_change_viewer_for_id($id + 1), ws_ai_viewer($id - 1));
		eval(str_replace(array("function ws_step_post_box_viewer(", "ws_change_viewer_for_id("), array("function post_box_viewer(", "loaded("), $post_box));
		$out["not_there"] = post_box_viewer(7);');

	if ($out === null) {
		return;
	}

	pg_assert_same(array_fill(0, 5, true), $out['set_up']);
	pg_assert_same(array_fill(0, 5, false), $out['paused'], 'a pause takes the actor away');
	pg_assert_same(array_fill(0, 5, false), $out['ended']);
	pg_assert_same(array(true, 2, true, false, false, false, true), $out['viewer'], 'never the site\'s settings, people or designs');
	pg_assert_same(array(2, 2), array($out['posts'], $out['person']), 'its role is not read from the user table');
	pg_assert_same(null, $out['not_there'], 'the post box acts for nobody without a row');
	pg_assert_same(array(null, null, null, null), $out['others'], 'nobody else is loaded by it');
}

function test_site_keeper_is_named_and_never_an_owner_who_left()
{
	$out = site_keeper_actor_test_run('
		$out["name"] = array(ws_person_name($id), ws_account_username($id), ws_people(array($id))[$id]["gone"], ws_person_name(9));
		$out["gone"] = array_keys(ws_flow_owners_gone(array(array("owner_id" => $id), array("owner_id" => 7))));
		$out["before"] = pg_audit_actor()["username"]; $was = pg_audit_job_name("Site keeper"); $line = pg_audit_actor();
		$out["line"] = array($line["source"], $line["user_id"], $line["username"]); pg_audit_job_name($was); $out["after"] = pg_audit_actor()["username"];');

	if ($out === null) {
		return;
	}

	pg_assert_same(array('Site keeper', 'Site keeper', true, 'Former member'), $out['name']);
	pg_assert_same(array(7), $out['gone'], 'its flows are offered to nobody');
	pg_assert_same(array('', array('job', 0, 'Site keeper'), ''), array($out['before'], $out['line'], $out['after']));

	foreach (array('ws_flows_gone_rows' => 'f.owner_id <> " . PG_SITE_KEEPER_ID') as $function => $part) {
		pg_assert_contains($part, pg_test_function_source($function));
	}
}

// A start that failed: who allowed it hears, else the administrators.
function test_site_keeper_failure_is_told_to_who_allowed_it()
{
	$out = site_keeper_actor_test_run('
		$flow = array("owner_id" => $id);
		ws_flow_start_missed($flow, null, "x"); $out["allowed"] = $told;
		$told = array(); $off = array(2); ws_flow_start_missed($flow, null, "x"); $out["disabled"] = $told;
		$told = array(); $off = array(4); $keeper["allowed_by"] = 9; ws_flow_start_missed($flow, null, "x"); $out["left"] = $told;');

	if ($out === null) {
		return;
	}

	pg_assert_same(array(2), $out['allowed']);
	pg_assert_same(array(1, 4), $out['disabled'], 'the administrators in their place');
	pg_assert_same(array(1), $out['left'], 'and none whose account is disabled');
}

// A request that names the number as a person finds nobody.
function test_site_keeper_is_nobody_in_a_request()
{
	pg_assert_contains('pg_user_id_is_keeper($assign) ? null', pg_test_function_source('ws_mail_conversation_check'));
	pg_assert_same(0, preg_match('/pg_user_id_is_keeper|PG_SITE_KEEPER_ID/', pg_test_function_source('pg_load_user_rows') . pg_test_function_source('ws_rights') . pg_test_function_source('ws_is_team_member')),
		'those that sign in, hold a key or join a channel are read from the user table alone');
}

/**
 * The tools of a job that its runner answers without asking ws_assist_gate(),
 * each with the reason it may. A tool added to a job that is not named here
 * and does not ask the gate fails the test below.
 */
function site_keeper_actor_test_outside_gate()
{
	return array(
		'hand_over'           => 'makes a task for a person of the team and changes no record of the site; it refuses by its own checks',
		'keeper_note'         => 'writes the keeper\'s own notebook, no record of the site, and refuses by its own checks',
		'load_tools'          => 'names tools the job was given already',
		'name_stuck_cause'    => 'writes a line of its own run and of the keeper\'s notebook, and takes only what read_stuck_pages gave past the gate',
		'note_for_next_time'  => 'writes the box\'s own notes, no record of the site',
		'read_memory'         => 'reads the memory its actor may read; the keeper has none of its own',
		'read_outside_source' => 'reads the addresses and servers the box names, held to that list',
		'set_wake'            => 'wakes the keeper\'s own duty once more, changes no record of the site, and refuses by its own checks',
	);
}

function test_site_keeper_tools_outside_the_gate_are_a_closed_list()
{
	$source = pg_test_function_source('ws_assist_tool_run');
	$asks = function ($code) {
		// A proposal ends in propose_change, which asks the gate itself.
		return (strpos($code, 'ws_assist_gate(') !== false) || (strpos($code, "'propose_change'") !== false) || (strpos($code, '$may(') !== false);
	};

	pg_assert_same(1, preg_match('/^    switch \(\$name\) \{$(.*)^    \}$/ms', $source, $switch));
	$parts = preg_split('/^        (?=case \')/m', $switch[1], -1, PREG_SPLIT_NO_EMPTY);
	$outside = array();
	$seen = array();
	$waiting = array();

	foreach ($parts as $part) {
		if (!preg_match_all('/case \'([a-z_]+)\':/', $part, $names)) {
			continue;
		}

		$waiting = array_merge($waiting, $names[1]);
		$body = preg_replace('/case \'[a-z_]+\':/', '', $part);

		if (trim($body) === '') {
			continue;
		}

		// What the case hands the call to is read with it.
		preg_match_all('/\b(ws_assist_[a-z_]*run|ws_assist_[a-z_]*tool_run)\(/', $body, $calls);

		foreach (array_diff(array_unique($calls[1]), array('ws_assist_tool_run')) as $call) {
			$body .= pg_test_function_source($call);
		}

		foreach ($waiting as $name) {
			$seen[] = $name;

			if (!$asks($body)) {
				$outside[] = $name;
			}
		}

		$waiting = array();
	}

	// The making tools are answered before the switch, by their own runner.
	pg_assert_true($asks(pg_test_function_source('ws_assist_making_run')));
	pg_assert_true(count($seen) >= 25, 'the tools are read: ' . count($seen));

	sort($outside);
	pg_assert_same(array_keys(site_keeper_actor_test_outside_gate()), $outside, 'a new tool of a job asks ws_assist_gate(), or is named here with the reason it need not');

	// Every tool a job is offered is one of them, or ends the job.
	$changes = array('page' => array('update'), 'page_text' => array('update'), 'translation' => array('update'),
		'form_new' => array('create'), 'record_new' => array('create'), 'page_new' => array('create'), 'blog' => array('update'));
	$offered = array_map(function ($tool) {
		return $tool['function']['name'];
	}, ws_assist_tools(array('page', 'blog'), $changes));

	pg_assert_same(array(), array_values(array_diff($offered, $seen, ws_assist_making_names(), array('answer', 'fail'))));
}
