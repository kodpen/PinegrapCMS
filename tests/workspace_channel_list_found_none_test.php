<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Source tests for a channel's List whose filters leave no task: it says so
 * with "Clear" (barEmptyFound()), as My Tasks does; a List nothing narrows
 * keeps its own first words.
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

// Runs clearFilters() and narrowed() of the Board tab's script in Node over
// a toolbar with every filter set. Null without Node.
function workspace_channel_list_found_none_test_node()
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$js = str_replace("\r\n", "\n", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_board_channel.js'));
	$functions = '';

	foreach (array('narrowed', 'clearFilters') as $name) {
		pg_assert_same(1, preg_match('/\n    function ' . $name . '\(self\) \{\n.*?\n    \}\n/s', $js, $match), $name . '() found');
		$functions .= $match[0] ?? '';
	}

	$script = <<<'JS'
var prefs = { mine: false, status: 'closed' }, log = [], out = [];
function load() { log.push('load'); }
function markFigure() { log.push('figure'); }
function state(set) {
	var self = { figure: '', q: '', set: false, search: { value: '', focus: function () { log.push('focus'); } }, mineChip: { show: function () { log.push('mine ' + prefs.mine); } } };
	self.filter = { isSet: function () { return self.set; }, reset: function () { self.set = false; } };
	Object.keys(set).forEach(function (key) { self[key] = set[key]; });
	return self;
}
JS;
	$script .= $functions . <<<'JS'
out.push(narrowed(state({})), narrowed(state({ q: 'x' })), narrowed(state({ figure: 'week' })), narrowed(state({ set: true })));
prefs.mine = true;
out.push(narrowed(state({})));
var self = state({ q: 'x', figure: 'week', set: true, search: { value: 'x', focus: function () { log.push('focus'); } } });
clearFilters(self);
out.push(narrowed(self), self.search.value, prefs.status, log);
console.log(JSON.stringify(out));
JS;
	$file = tempnam(sys_get_temp_dir(), 'pglist');
	file_put_contents($file, $script);
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);
	pg_assert_same(0, $code, 'the script runs: ' . substr(implode("\n", $out), 0, 400));

	return json_decode(implode("\n", $out), true);
}

function test_workspace_channel_list_found_none_clears_every_filter()
{
	$out = workspace_channel_list_found_none_test_node();

	if ($out === null) {
		return;
	}

	pg_assert_same(array(false, true, true, true, true), array_slice($out, 0, 5), 'open or closed alone is no filter; the search, a figure, "Filter" and "Only mine" are');
	pg_assert_same(array(false, '', 'closed'), array_slice($out, 5, 3), 'Clear takes them all off and keeps open or closed');
	pg_assert_same(array('mine false', 'figure', 'load', 'focus'), $out[8], 'the toolbar shows it, the list is read, the search has the focus');
}

function test_workspace_channel_list_found_none_is_offered_only_when_narrowed()
{
	$board = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_board_channel.js');
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');

	pg_assert_contains('onClear: narrowed(self) ? function () {', $board, 'the List view hands the way to clear');
	pg_assert_contains('if (!tasks.length && filters.onClear) {', $js, 'an empty list that is narrowed');
	pg_assert_contains("list.appendChild(barEmptyFound(t('tasks_found_none'), filters.onClear));", $js, 'the shared empty state');
	pg_assert_contains("emptyState('tasks', t('no_tasks'))", $js, 'a channel with no task keeps its first words');
}
