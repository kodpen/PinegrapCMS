<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What an entry point left out without a word because the file that does it
 * was not loaded there: each test runs the function in a process that has
 * only that entry point's files (tests/helpers/silent_loads_run.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function silent_loads_test_run($run, $argument = '')
{
	$out = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/silent_loads_run.php') . ' '
		. escapeshellarg($run) . ' ' . escapeshellarg($argument));
	$at = strpos($out, '@@RESULT@@');

	return ($at === false) ? null : json_decode(substr($out, $at + 10), true);
}

// Saving and publishing a flow do not draw the box's panel, which loaded the
// ready texts: the problem shown there was not found.
function test_silent_loads_flow_check_knows_the_ready_texts()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_templates_assist.php');

	$post = array_column(ws_assist_ready_instructions(), 'text', 'key')['post'];
	$config = function ($instruction) {
		return json_encode(ws_step_assist_normalize(array('assistant' => 'ai', 'instruction' => $instruction, 'channel_id' => 4)));
	};

	pg_assert_same(array('instruction'), silent_loads_test_run('flow', $config($post)), 'a ready text of a list on one job');
	pg_assert_same(array(), silent_loads_test_run('flow', $config('Bring the front page up to date.')), 'a text of its own');
}

// A job whose last step was a person's decision asked no model in that
// request: the rule of what was dismissed was never asked for. The model is
// a stand-in file.
function test_silent_loads_dismissed_changes_offer_a_rule()
{
	$folder = sys_get_temp_dir() . '/pg-silent-loads-' . getmypid() . '-' . mt_rand();
	$files = array(
		'/includes/workspace/contact_values_card.php' => 'function ws_contact_values_masked($text) { return $text; } function ws_contact_values_change_fields($change) { return array(); }',
		'/includes/translate/engine_ai.php' => 'function pg_ai_chat($messages) { return array("ok" => true, "text" => "Leave the prices alone."); }',
	);

	foreach ($files as $file => $code) {
		mkdir(dirname($folder . $file), 0700, true);
		file_put_contents($folder . $file, '<?php ' . $code);
	}

	$written = silent_loads_test_run('notes', $folder);

	foreach (array_keys($files) as $file) {
		unlink($folder . $file);
		rmdir(dirname($folder . $file));
	}

	rmdir($folder . '/includes');
	rmdir($folder);

	pg_assert_same(array(array('rule_offered', array('rule' => 'Leave the prices alone.'))), $written);
}

// Where a page style is used: a folder in the Recycle Bin is named as the
// person knows it, not by the name it is parked under.
function test_silent_loads_style_holder_in_the_bin()
{
	pg_assert_same(array('Summer', 'Winter'), silent_loads_test_run('holder'));
}

// The scan's own answers draw its rows again without the settings screen:
// a manager with no right to the Workspace settings was offered them.
function test_silent_loads_scan_offers_what_the_person_may_open()
{
	pg_assert_same(array(true, false), silent_loads_test_run('scan'));
}

// The Studio's look at a request already answered: its cards are still being
// stored, so it waits. It was shown finished, without them.
function test_silent_loads_studio_waits_for_the_cards()
{
	pg_assert_same(array('running', true), silent_loads_test_run('studio', (string) time()), 'the cards are being stored');
	pg_assert_same(array('answered', false), silent_loads_test_run('studio', (string) (time() - 3600)), 'a mark left by a call that broke off');
}
