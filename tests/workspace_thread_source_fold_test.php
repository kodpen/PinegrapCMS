<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for "The message it is about" in a Workspace discussion panel
 * (assets/js/workspace.js): the rule of whether it starts folded
 * (threadSourceFolded(), run under Node) and the panel's wiring of the
 * fold button.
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

// One "function name(" of workspace.js up to the closing brace at its own
// indent.
function workspace_thread_source_fold_test_function($name)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');
	$start = strpos($source, "\n    function " . $name . '(');

	if ($start === false) {
		return '';
	}

	$end = strpos($source, "\n    }\n", (int) $start);

	return (string) substr($source, (int) $start, (int) $end - (int) $start) . "\n    }\n";
}

// The kept choice wins; with none, folded on a phone and open wider; an
// unknown stored value counts as none.
function test_workspace_thread_source_fold_start_state()
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return;
	}

	$text = workspace_thread_source_fold_test_function('threadSourceFolded');
	pg_assert_true($text !== '', 'threadSourceFolded is found');

	$script = "'use strict';\n" . $text . "\nconsole.log(JSON.stringify(["
		. "threadSourceFolded(null, true),"
		. "threadSourceFolded(null, false),"
		. "threadSourceFolded('open', true),"
		. "threadSourceFolded('folded', false),"
		. "threadSourceFolded('folded', true),"
		. "threadSourceFolded('open', false),"
		. "threadSourceFolded('yes', true),"
		. "threadSourceFolded('', false)"
		. "]));\n";

	$file = tempnam(sys_get_temp_dir(), 'pgwssrc');
	file_put_contents($file, $script);
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);

	$printed = implode("\n", $out);
	pg_assert_same(0, $code, $printed);
	$answer = json_decode($printed, true);

	pg_assert_same(true, $answer[0], 'no choice kept: folded on a phone');
	pg_assert_same(false, $answer[1], 'no choice kept: open wider');
	pg_assert_same(false, $answer[2], 'opened by the person: open on a phone too');
	pg_assert_same(true, $answer[3], 'folded by the person: folded wider too');
	pg_assert_same(true, $answer[4], 'folded kept, phone');
	pg_assert_same(false, $answer[5], 'open kept, wide');
	pg_assert_same(true, $answer[6], 'an unknown value: the width decides (phone)');
	pg_assert_same(false, $answer[7], 'an empty value: the width decides (wide)');
}

// The fold button carries aria-expanded and aria-controls, the click keeps
// the choice, and the start state comes from the rule.
function test_workspace_thread_source_fold_wiring()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');

	pg_assert_true(strpos($source, "setFolded(threadSourceStartsFolded());") !== false, 'the panel starts from the rule');
	pg_assert_true(strpos($source, "fold.setAttribute('aria-expanded', folded ? 'false' : 'true');") !== false, 'aria-expanded follows the state');
	pg_assert_true(strpos($source, "fold.setAttribute('aria-controls', quote.id);") !== false, 'the button names the message it folds');
	pg_assert_true(strpos($source, 'keepThreadSource(folded);') !== false, 'a click keeps the choice');
	pg_assert_true(strpos($source, "'(max-width: 575.98px)'") !== false, 'a phone is under 576 px');

	$labels = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/threads.php');

	pg_assert_true(strpos($labels, "'th_about_toggle'   => lang('Show the whole message')") !== false, 'the fold button is named through lang()');
}
