<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that a discussion open beside a channel keeps looking for new
 * messages after the browser tab was hidden: the panel's timer stops while
 * the page is hidden, and coming back (or focusing the window) must start
 * the panel's looks again along with the channel's (panelLooks()). Without
 * it a message posted into the open discussion, such as an agent question,
 * showed only after a reload. The Node part is skipped where Node cannot
 * run.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The source of workspace.js.
function workspace_thread_wake_test_source()
{
	return str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace.js'));
}

// One "function name(" of workspace.js up to the closing brace at its own
// indent; '' when it is not there.
function workspace_thread_wake_test_function($name)
{
	return preg_match('/\n    function ' . $name . '\([^)]*\) \{\n.*?\n    \}\n/s', workspace_thread_wake_test_source(), $match) ? $match[0] : '';
}

// Runs a script with Node and answers what it printed as JSON; null without
// Node.
function workspace_thread_wake_test_node($script)
{
	if (!function_exists('exec')) {
		return null;
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgthreadwake');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	return ($code === 0) ? json_decode(implode("\n", $out), true) : null;
}

// The discussion panel only while a discussion is open in it.
function test_workspace_panel_looks_takes_the_open_discussion()
{
	$function = workspace_thread_wake_test_function('panelLooks');

	pg_assert_true($function !== '', 'panelLooks() is in workspace.js');

	$result = workspace_thread_wake_test_node($function . '
var main = { name: "main" };
var withPanel = { name: "main", threadView: { name: "thread", channel: { id: 2 } } };
var closedPanel = { name: "main", threadView: { name: "thread", channel: null } };
function names(list) { return list.map(function (view) { return view.name; }); }
console.log(JSON.stringify({
	alone: names(panelLooks(main)),
	open: names(panelLooks(withPanel)),
	closed: names(panelLooks(closedPanel)),
	none: names(panelLooks(null))
}));
');

	if ($result === null) {
		return;
	}

	pg_assert_same(array(), $result['alone'], 'no panel: nothing besides the channel');
	pg_assert_same(array('thread'), $result['open'], 'an open discussion looks too');
	pg_assert_same(array(), $result['closed'], 'a closed panel does not look');
	pg_assert_same(array(), $result['none'], 'no screen: nothing');
}

// Coming back to the tab and focusing the window start the open
// discussion's looks again, not only the channel's.
function test_workspace_tab_return_wakes_the_discussion_panel()
{
	$source = workspace_thread_wake_test_source();
	$at = strpos($source, "document.addEventListener('visibilitychange', function () {");
	$body = ($at === false) ? '' : substr($source, $at, 1200);

	pg_assert_contains('self.schedule();', $body, 'the channel looks again');
	pg_assert_contains("panelLooks(self).forEach(function (view) {\n                    if (!document.hidden) {\n                        view.sync();\n                    }\n\n                    view.schedule();", $body, 'so does the discussion beside it');
	pg_assert_contains("window.addEventListener('focus', function () {\n                self.sync();\n                panelLooks(self).forEach(function (view) { view.sync(); });", $source, 'and both when the window takes focus');
}
