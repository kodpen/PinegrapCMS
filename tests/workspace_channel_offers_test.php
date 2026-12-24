<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a channel offers a reader who may not write in it
 * (mayWriteIn() in assets/js/workspace.js): no "New task" in the head, the
 * sidebar menu, the Tasks tab and the Board tab, and no strip about guests
 * on an archived channel, which is closed to them.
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

// Evaluates $expression in Node beside the named module functions of a
// script and gives back its value; null without Node.
function workspace_channel_offers_test_run($file, $functions, $expression)
{
	if (!function_exists('exec')) {
		return null;
	}

	$source = str_replace("\r\n", "\n", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/' . $file));
	$script = '';

	foreach ($functions as $name) {
		$start = strpos($source, "\n    function " . $name . '(');

		if ($start === false) {
			return 'no function ' . $name;
		}

		$script .= substr($source, $start, strpos($source, "\n    }\n", $start) - $start + 7);
	}

	$path = @tempnam(sys_get_temp_dir(), 'pgoffersjs');

	if ($path === false) {
		return null;
	}

	file_put_contents($path, $script . "\nconsole.log(JSON.stringify(" . $expression . '));');
	$out = array();
	$code = 1;
	@exec('node ' . escapeshellarg($path) . ' 2>&1', $out, $code);
	@unlink($path);

	if ($code === 127) {
		return null;
	}

	return ($code === 0) ? json_decode(implode("\n", $out), true) : implode("\n", $out);
}

function test_workspace_channel_offers_one_rule_from_the_servers_answer()
{
	$got = workspace_channel_offers_test_run('workspace.js', array('mayWriteIn'), '[
		mayWriteIn({ kind: "public", archived: false, can_post: true }),
		mayWriteIn({ kind: "public", archived: true, can_post: false }),
		mayWriteIn({ kind: "private", archived: false, can_post: false, joined: false }),
		mayWriteIn({ kind: "public", archived: false, joined: false }),
		mayWriteIn({ kind: "public", archived: true, joined: true }),
		mayWriteIn({ kind: "private", archived: false, joined: true }),
		mayWriteIn({ kind: "private", archived: false, joined: false }),
		mayWriteIn({ kind: "mailbox", archived: false, joined: true }),
		mayWriteIn(null)
	]');

	if ($got !== null) {
		pg_assert_same(array(true, false, false, true, false, true, false, false, false), $got, 'can_post where the answer has it; else archived, the kind and the membership of the sidebar\'s row');
	}
}

function test_workspace_channel_offers_every_new_task_reads_the_rule()
{
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');
	$board = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_board_channel.js');

	pg_assert_same(1, preg_match('/if \(mayWriteIn\(channel\)\) \{\s+var addTask = /', $js), 'the head');
	pg_assert_same(1, preg_match("/if \(mayWriteIn\(channel\)\) \{\s+items\.push\(\{ icon: 'bi-check2-square', label: t\('new_task'\)/", $js), 'the sidebar menu');
	pg_assert_same(1, preg_match("/if \(mayWriteIn\(self\.channel\)\) \{\s+var add = button\('pg-button pg-button-fill pg-button-sm', t\('new_task'\)/", $js), 'the Tasks tab');
	pg_assert_contains('mayWriteIn: mayWriteIn,', $js, 'the kit gives it to the Board tab');
	pg_assert_contains('k.mayWriteIn(self.channel)', $board, 'the Board tab');
}

function test_workspace_channel_offers_no_guest_strip_when_archived()
{
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');
	$got = workspace_channel_offers_test_run('workspace.js', array('openShares'), '[
		openShares({ archived: false, shares: { guests: [{ id: 1, open: true }, { id: 2, open: false }] } }).length,
		openShares({ archived: true, shares: { guests: [{ id: 1, open: true }] } }).length,
		openShares({ archived: false, shares: null }).length
	]');

	if ($got !== null) {
		pg_assert_same(array(1, 0, 0), $got, 'an archived channel is closed to its guests');
	}

	pg_assert_contains('shared: channel.guest ? 0 : openShares(channel).length,', $js, 'the chip reads it');
}

function test_workspace_channel_offers_a_table_boards_head_counts_every_row()
{
	$got = workspace_channel_offers_test_run('workspace_board_channel.js', array('held', 'columnCount'), '[
		columnCount({ source: {} }, { items: new Array(100), more: 212 }),
		columnCount({ source: {} }, { items: new Array(99), more: 212 }),
		columnCount({ source: {} }, { items: new Array(312), more: 0 }),
		columnCount({}, { items: new Array(50), unread: 290, more: 40 })
	]');

	if ($got !== null) {
		pg_assert_same(array(312, 311, 312, 340), $got, 'the rows left out are counted, a card moved out is not, and a channel\'s earlier finished tasks keep their own button');
	}

	$board = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_board_channel.js');

	pg_assert_contains('var count = columnCount(self, column);', $board, 'the column\'s head');
	pg_assert_contains("column.title + ' (' + columnCount(self, column) + ')'", $board, 'the phone\'s column picker');
}
