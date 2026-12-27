<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for "My memory" beside an assistant
 * (includes/workspace/assistant_my_memory.php, assets/js/pg_assistant_memory.js)
 * that need no database: which windows get the link, the addresses of the
 * Memory screen, the switch "Use my memory" kept for the viewer alone with
 * no record touched, a written record's title as a link, and the link's mark
 * "Paused" following the switch in every tab.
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

function assistant_my_memory_test_run($case)
{
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/my_memory_run.php') . ' ' . escapeshellarg(json_encode($case)) . ' 2>&1', $out);
	$result = json_decode(implode("\n", $out), true);
	pg_assert_true(is_array($result), 'the case was played: ' . implode("\n", $out));

	return $result;
}

function test_assistant_my_memory_link()
{
	$view = assistant_my_memory_test_run(array('do' => 'view'));
	pg_assert_same(array('on' => true, 'label' => 'My memory', 'paused' => 'Paused', 'url' => '/pinegrap/workspace.php?view=home&panel=memory&tab=mine'), $view['answer']);
	pg_assert_false(assistant_my_memory_test_run(array('do' => 'view', 'off' => true))['answer']['on'], 'the switch off');

	pg_assert_same(null, assistant_my_memory_test_run(array('do' => 'view', 'member' => false))['answer'], 'nobody of the team');
	pg_assert_same(null, assistant_my_memory_test_run(array('do' => 'view', 'schema' => false))['answer'], 'before the column is there');
	pg_assert_same(null, assistant_my_memory_test_run(array('do' => 'view', 'workspace' => false))['answer'], 'no screen to open');
	pg_assert_true(is_array(assistant_my_memory_test_run(array('do' => 'view', 'workspace' => false, 'direct' => true))['answer']), 'direct messages alone open the screen');
}

function test_assistant_my_memory_addresses()
{
	$urls = assistant_my_memory_test_run(array('do' => 'urls'))['answer'];

	pg_assert_same('/pinegrap/workspace.php?view=home&panel=memory&tab=mine&record=4', $urls['person']);
	pg_assert_same('/pinegrap/workspace.php?channel=5&panel=memory&record=3', $urls['channel']);
	pg_assert_same('/pinegrap/workspace.php?view=home&panel=memory&record=1', $urls['general']);
}

// Only the viewer's own row, only the switch: no record is written.
function test_assistant_my_memory_switch()
{
	foreach (array(false, true) as $on) {
		$kept = assistant_my_memory_test_run(array('do' => 'keep', 'on' => $on));
		pg_assert_same($on, $kept['answer']);
		pg_assert_same(1, count($kept['writes']));
		pg_assert_contains("VALUES ('7', '" . ($on ? 1 : 0) . "'", $kept['writes'][0]);
		pg_assert_contains('INSERT INTO ws_profiles', $kept['writes'][0]);
		pg_assert_contains('ON DUPLICATE KEY UPDATE assistant_memory = VALUES(assistant_memory)', $kept['writes'][0], 'the rest of the profile stays');
	}

	$refused = assistant_my_memory_test_run(array('do' => 'keep', 'on' => false, 'member' => false));
	pg_assert_same(array(null, array()), array($refused['answer'], $refused['writes']));

	$action = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/actions.php');
	$case = substr($action, (int) strpos($action, "case 'ws_memory_use':"), 420);
	pg_assert_contains("ws_my_memory_keep(\$viewer, !empty(\$request['on']))", $case, 'no person is read from the request');
	pg_assert_contains("'ws_memory_use'", pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/panel/actions.php'));
}

// The line of a written record names it as a link; one removed, taken
// back, waiting or not the reader's to see has none.
function test_assistant_my_memory_record_link()
{
	$at = '/pinegrap/workspace.php?view=home&panel=memory&tab=mine&record=4';

	pg_assert_same($at, assistant_my_memory_test_run(array('do' => 'entry'))['answer']['record_url']);
	pg_assert_same($at, assistant_my_memory_test_run(array('do' => 'entry', 'action' => 'update'))['answer']['record_url']);

	foreach (array(array('action' => 'delete'), array('status' => 'pending'), array('status' => 'undone'), array('hidden' => true), array('record' => 0), array('workspace' => false)) as $case) {
		pg_assert_same('', assistant_my_memory_test_run($case + array('do' => 'entry'))['answer']['record_url'], json_encode($case));
	}

	pg_assert_same(array(), assistant_my_memory_test_run(array('do' => 'entry'))['reads'], 'no read a card');

	// What an open Memory screen is told, never the record's words.
	pg_assert_same(array(array('kind' => 'memory_record', 'id' => 4)), assistant_my_memory_test_run(array('do' => 'entry'))['answer']['changed']);
	pg_assert_false(isset(assistant_my_memory_test_run(array('do' => 'entry', 'hidden' => true))['answer']['changed']), 'nothing to who may not read it');
}

function test_assistant_my_memory_script()
{
	exec('node --version 2>&1', $version, $missing);

	if ($missing !== 0) {
		return;
	}

	exec('node ' . escapeshellarg(__DIR__ . '/helpers/my_memory_press.js') . ' ' . escapeshellarg(PG_FUNCTIONS_DIR . '/assets/js') . ' 2>&1', $out);
	$got = json_decode(implode("\n", $out), true);
	pg_assert_true(is_array($got), implode("\n", $out));

	foreach ($got as $name => $held) {
		pg_assert_true($held, $name);
	}
}

// Every window that draws a talk hands the link over: the shared talk (the
// column, the canvas) and the Studio's tab.
function test_assistant_my_memory_windows()
{
	pg_assert_contains("ws_my_memory_view(\$viewer)", pg_test_function_source('pg_assistant_talk_open'));
	pg_assert_contains("pg_design_ai_tab_memory(\$viewer)", pg_test_function_source('pg_design_ai_tab_head'));

	foreach (array('pg_assistant_talk.js', 'designer_ai.js') as $file) {
		pg_assert_contains('pgAssistantMemory.attach(', pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/' . $file), $file);
	}
}

// The assistants' memory has one word in Turkish.
function test_assistant_my_memory_one_word_in_turkish()
{
	foreach (glob(PG_FUNCTIONS_DIR . '/includes/local/tr/*.json') as $file) {
		foreach (json_decode((string) file_get_contents($file), true) as $key => $value) {
			if (is_string($value) && (stripos($key, 'memory') !== false)) {
				pg_assert_false((bool) preg_match('/hafıza/ui', $value), $key);
			}
		}
	}
}
