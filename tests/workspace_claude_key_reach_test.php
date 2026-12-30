<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for whether Claude's key works for Claude's requests alone
 * (includes/workspace/claude_key_reach.php): a new choice, a site updated
 * with one, the update's step run twice, the button, what a call without a
 * request reaches before and after, and System Status' line.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/claude_key_reach.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/key_reach_status.php');
require_once(__DIR__ . '/helpers/source_reader.php');
require_once(__DIR__ . '/helpers/migration_step_run.php');

function test_workspace_claude_key_reach_state()
{
	pg_assert_same('', ws_claude_key_state_of('', 0), 'a new site with no choice');
	pg_assert_same('narrow', ws_claude_key_state_of('0', 7), 'chosen since: a new choice writes its row first');
	pg_assert_same('before', ws_claude_key_state_of('7', 7), 'the application the site was updated with');
	pg_assert_same('narrow', ws_claude_key_state_of('7', 8), 'another one chosen since');
	pg_assert_same('before', ws_claude_key_state_of('', 7), 'an old choice the update has not written down yet is never narrow unsaid');
}

// The update writes the choice there is, once; a later choice or the button
// stays; a site without a choice gets no row.
function test_workspace_claude_key_reach_the_step()
{
	$out = pg_test_migration_step_run(<<<'PHP'
$pdo->exec("CREATE TABLE config (ws_claude_app_id INT); INSERT INTO config VALUES (0); CREATE TABLE config_text (name TEXT PRIMARY KEY, value TEXT)");
$row = function () { return db_value("SELECT value FROM config_text WHERE name = 'ws_claude_key_before'"); };
run('upgrade_2026_11_0_ws_claude_key_before');
$out['no choice'] = array($row(), count($writes));
$pdo->exec("UPDATE config SET ws_claude_app_id = 7");
run('upgrade_2026_11_0_ws_claude_key_before');
$out['a choice'] = array($row(), count($writes));
run('upgrade_2026_11_0_ws_claude_key_before');
$out['twice'] = array($row(), count($writes));
$pdo->exec("UPDATE config_text SET value = '0'");
run('upgrade_2026_11_0_ws_claude_key_before');
$out['after the button'] = array($row(), count($writes));
PHP
	);

	if ($out === null) {
		return;
	}

	pg_assert_same(array('no choice' => array(null, 0), 'a choice' => array('7', 1), 'twice' => array('7', 1), 'after the button' => array('0', 1)), $out);
}

// Each way a choice is stored writes the row first, and stores nothing when
// that fails.
function test_workspace_claude_key_reach_every_choice_writes_it()
{
	foreach (array('ws_claude_settings_save' => "db(\"UPDATE config SET \"", 'ws_claude_key_post' => 'api_app_create(lang(\'Claude\')') as $function => $stored) {
		$source = pg_test_function_source($function);
		$written = strpos($source, 'if (!ws_claude_key_narrow_write()) {');
		pg_assert_true(($written !== false) && ($written < strpos($source, $stored)), $function);
	}

	// No other place stores the choice.
	$found = array();

	foreach (glob(PG_FUNCTIONS_DIR . '/includes/workspace/*.php') as $file) {
		$found = array_merge($found, array_fill(0, preg_match_all('/ws_claude_app_id = \'"/', (string) file_get_contents($file)), basename($file)));
	}

	pg_assert_same(array('claude.php', 'claude.php'), $found);
}

// The site's state, the button and the notice over a site of its own.
function test_workspace_claude_key_reach_the_button()
{
	$source = "namespace wckr_test;\n"
		. 'function lang($text) { return $text; }'
		. 'function ws_claude_schema_ready() { return true; }'
		. 'function ws_claude_config() { return array("app_id" => $GLOBALS["wckr"]["app"]); }'
		. 'function pg_schema_has($table) { return true; }'
		. 'function db_q($sql) { return $GLOBALS["wckr"]["down"] ? false : true; }'
		. 'function mysqli_fetch_assoc($result) { $row = $GLOBALS["wckr"]["row"]; return ($row === null) ? null : array("value" => $row); }'
		. 'function pg_config_text_save($name, $value) { if ($GLOBALS["wckr"]["down"]) { return false; } $GLOBALS["wckr"]["row"] = $value; return true; }'
		. 'function log_activity($text, $who) { $GLOBALS["wckr"]["log"][] = $text; }';

	foreach (array('ws_claude_key_state_of', 'ws_claude_key_state', 'ws_claude_key_narrow_write', 'ws_claude_key_narrow_text', 'ws_claude_key_notice', 'ws_claude_key_narrow_post') as $function) {
		$source .= "\n" . pg_test_function_source($function);
	}

	eval($source);
	$form = new class {
		public $said = array();
		public function add_notice($text) { $this->said[] = $text; }
	};
	$refused = array();
	$refuse = function ($text) use (&$refused) {
		$refused[] = $text;
	};
	$GLOBALS['wckr'] = array('app' => 7, 'row' => '7', 'down' => false, 'log' => array());

	$notice = wckr_test\ws_claude_key_notice();
	pg_assert_same(array('info', 'claude_key_narrow'), array($notice['tone'], $notice['press']['action']));
	pg_assert_contains('A script that uses this key outside Claude\'s requests', $notice['press']['confirm'], 'what stops');
	pg_assert_contains('Use another application for your scripts.', $notice['press']['confirm']);
	pg_assert_contains('This cannot be undone.', $notice['press']['confirm']);

	$GLOBALS['wckr']['down'] = true;
	pg_assert_same(null, wckr_test\ws_claude_key_state(), 'no answer is no state');
	$GLOBALS['wckr']['down'] = false;

	wckr_test\ws_claude_key_narrow_post($form, 'admin', $refuse);
	pg_assert_same(array('narrow', null, 1, 1), array(wckr_test\ws_claude_key_state(), wckr_test\ws_claude_key_notice(), count($form->said), count($GLOBALS['wckr']['log'])));
	wckr_test\ws_claude_key_narrow_post($form, 'admin', $refuse);
	pg_assert_same(array(1, array()), array(count($GLOBALS['wckr']['log']), $refused), 'pressed again nothing is done');
	unset($GLOBALS['wckr']);

	pg_assert_contains("api_fail(503, 'service_unavailable'", pg_test_function_source('ws_api_claude_key_narrow'), 'a state that cannot be read is not guessed');
}

// A call that names no request: before, the whole reach; after, what
// everybody reads.
function test_workspace_claude_key_reach_a_call_without_a_request()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
	$source = "namespace wckr_place_test;\n"
		. 'function ws_api_asked_key() { return "claude"; }'
		. 'function ws_api_asked_agent() { return null; }'
		. 'function ws_api_claude_key_narrow() { return $GLOBALS["wckr_narrow"]; }'
		. "\n" . pg_test_function_source('ws_api_claude_unnamed_place') . "\n" . pg_test_function_source('ws_api_claude_open_place');
	eval($source);

	$GLOBALS['wckr_narrow'] = false;
	pg_assert_same(null, wckr_place_test\ws_api_claude_unnamed_place());
	$GLOBALS['wckr_narrow'] = true;
	$place = wckr_place_test\ws_api_claude_unnamed_place();
	pg_assert_same(array(false, 0, 0, true), array($place['alone'], $place['channel'], $place['told'], $place['claude']));
	unset($GLOBALS['wckr_narrow']);

	foreach (array('/translations/jobs' => true, '/translations/jobs/{id}/items' => true, '/meta' => true, '/files/drawings' => true, '/design/pages/{id}/proposals' => true,
		'/translations/glossary' => false, '/orders' => false, '/design/pages/{id}' => false, '/metals' => false) as $path => $work) {
		pg_assert_same($work, ws_api_claude_site_work(array('path' => $path, 'scope' => 'x:read')), $path);
	}
}

// System Status says it in one grey line that leads to the settings; it is
// not scored and is no alert.
function test_workspace_claude_key_reach_system_status()
{
	pg_assert_same(null, pg_key_reach_status_of(false, array(), 's.php'), 'nothing to say');
	$status = pg_key_reach_status_of(true, array('bot', 'sales'), 's.php');
	pg_assert_same(array(3, array('Claude\'s key', '@bot', '@sales')), array($status['count'], array_column($status['rows'], 'label')));
	pg_assert_same(array('s.php#pgset-ws-claude', 's.php#pgset-ws-permissions', 's.php#pgset-ws-permissions'), array_column($status['rows'], 'href'));

	$checks = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/system_status.php');
	$at = strpos($checks, "'Assistants\\' Keys'");
	pg_assert_contains("'fg-secondary'", substr($checks, $at - 90, 90), 'grey: not scored');
}
