<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the channel bar (assets/js/workspace.js): which chips stand
 * right of the tabs, in which order, the three of a phone and the order in
 * which their words leave (barChips(), catchupCount(), run under node); the
 * four rows it replaced are gone, and every action they had is in its panel.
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

// Runs barChips() over the states and catchupCount() over the lines; null
// when a function is not found, false when node is missing.
function workspace_channel_bar_test_js($states, $lines)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');

	if (!preg_match('/^    function barChips\(state\) \{.*?^    \}$/ms', $source, $chips)
		|| !preg_match('/^    function catchupCount\(line, shown, messages\) \{.*?^    \}$/ms', $source, $count)) {
		return null;
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return false;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgwsbar');

	if ($file === false) {
		return false;
	}

	file_put_contents($file, $chips[0] . "\n" . $count[0] . "\n"
		. 'var states = ' . json_encode($states) . ', lines = ' . json_encode($lines) . ';' . "\n"
		. 'console.log(JSON.stringify([states.map(barChips), lines.map(function (c) { return catchupCount(c[0], c[1], c[2]); })]));');
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	return json_decode(implode("\n", $out), true);
}

function workspace_channel_bar_test_state($state)
{
	return $state + array('row' => 1000, 'shared' => false, 'catchup' => null, 'pin' => false, 'open' => 0, 'mine' => 0);
}

function test_workspace_channel_bar_draws_a_chip_only_for_what_it_has_to_say()
{
	$news = array('count' => 14, 'mention' => true, 'late' => false);
	$all = array('shared' => true, 'catchup' => $news, 'pin' => true, 'open' => 2, 'mine' => 1);
	$result = workspace_channel_bar_test_js(array_map('workspace_channel_bar_test_state', array(
		array(),
		$all,
		array('row' => 575) + $all,
		array('row' => 575, 'pin' => true, 'open' => 3),
		array('catchup' => array('count' => 2, 'mention' => false, 'late' => true)),
		array('open' => 3),
		array('row' => 576, 'shared' => true),
	)), array());

	pg_assert_true($result !== null, 'workspace.js defines barChips() and catchupCount()');

	if ($result === false) {
		return;
	}

	$states = $result[0];

	pg_assert_same(array(), $states[0], 'a quiet channel shows the tabs alone');
	pg_assert_same(array('shared', 'catchup', 'pin', 'open'), array_column($states[1], 'key'), 'the order');
	pg_assert_same(array(0, 14, 1, 1), array_column($states[1], 'count'), 'of the open items the reader\'s own alone, while there is one');
	pg_assert_same(array(true, false, false, true), array_column($states[1], 'amber'), 'amber: something needs the reader');
	pg_assert_same(array(false, true, false, false), array_column($states[1], 'at'), 'the mention dot');
	pg_assert_same(array('shared', 'new', '', 'wait'), array_column($states[1], 'word'));
	pg_assert_same(array(0, 1, 0, 2), array_column($states[1], 'leave'), '"new" leaves first, then "wait for you"; the safety notice keeps its words');

	pg_assert_same(array('shared', 'catchup', 'open'), array_column($states[2], 'key'), 'three on a phone: the pin waits in the panel');
	pg_assert_same(array(3, 1, 2), array_column($states[2], 'leave'), 'under 576 px "Shared outside" leaves too, last');
	pg_assert_same(array('pin', 'open'), array_column($states[3], 'key'), 'the pin stays while there is room for it');

	pg_assert_same(array('key' => 'catchup', 'count' => 2, 'amber' => false, 'at' => false, 'word' => '', 'leave' => 1), $states[4][0], 'late tasks alone: their count, not "new"');
	pg_assert_same(array('key' => 'open', 'count' => 3, 'amber' => false, 'at' => false, 'word' => '', 'leave' => 2), $states[5][0], 'none of them the reader\'s own: quiet, the count alone');
	pg_assert_same(0, $states[6][0]['leave'], 'from 576 px the words stay');
}

function test_workspace_channel_bar_counts_what_the_catch_up_stands_for()
{
	$result = workspace_channel_bar_test_js(array(), array(
		array(null, null, 9),
		array(array('parts' => array('12 new messages', 'a mention')), array('go' => 5, 'mention' => true, 'mentions' => 1), 12),
		array(array('parts' => array('3 mentions')), array('go' => 5, 'mention' => true, 'mentions' => 3), 0),
		array(array('parts' => array('2 overdue tasks')), array('go' => 0, 'mention' => false, 'mentions' => 0), 0),
		array(array('parts' => array('an overdue task')), array('go' => 0, 'mention' => false, 'mentions' => 0), 0),
	));

	if ($result === false) {
		return;
	}

	pg_assert_same(null, $result[1][0], 'nothing left to show');
	pg_assert_same(array('count' => 12, 'mention' => true, 'late' => false), $result[1][1], 'the messages');
	pg_assert_same(3, $result[1][2]['count'], 'mentions when no message is counted');
	pg_assert_same(array('count' => 2, 'mention' => false, 'late' => true), $result[1][3], 'late tasks, read from their words');
	pg_assert_same(1, $result[1][4]['count'], 'one is said without a figure');
}

function test_workspace_channel_bar_keeps_every_action_of_the_rows_it_replaced()
{
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');
	$css = (string) pg_test_css_bundle_text('assets/css/backend.min.css');

	foreach (array('placeCatchup', 'catchupNode', 'drawPinBar', 'drawOpenItems', 'shareBar:', 'ws-strip') as $gone) {
		pg_assert_false(strpos($js, $gone) !== false, $gone . ' is gone');
	}

	foreach (array('.ws-strip', '.ws-pin-bar', '.ws-open-bar', '.ws-share-bar') as $gone) {
		pg_assert_false(strpos($css, $gone) !== false, $gone . ' is gone');
	}

	foreach (array("act('recap', t('brief_recap')", "act('go', t(shown.mention ? 'catchup_mention' : 'catchup_go')", "act('tasks', t('catchup_tasks')", "act('done', t('bar_done')",
		"act('pin-go', t('pin_go')", 'PGWsAcks.pinNode(', "act('pin-hide', t('pin_hide')", 'self.jumpTo(item.message_id, true)', "act('share', t('share_manage')") as $action) {
		pg_assert_contains($action, $js, 'the panel has ' . $action);
	}
}

function test_workspace_channel_bar_leaves_an_earlier_version_its_link_notice_only()
{
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');

	pg_assert_contains("var here = (self.tab === 'messages') && !self.era;", $js, 'the catch-up, the pin and the open items belong to the current conversation');
	pg_assert_contains("            bar: null,\n", $js, 'a discussion beside the channel has no bar of its own');
	pg_assert_contains('var atEnd = !!pane && self.atEnd &&', $js, 'moving the focus on a phone does not stop a jump just begun');
}
