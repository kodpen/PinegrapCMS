<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a channel's bar: the chips at the end of its tabs row
 * (barChips()) and the parts of the one panel behind them (barParts()) in
 * assets/js/workspace.js.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// Runs barChips(), or barParts() where a case names the pressed chip, under
// node over the cases; false when node is missing, null when the functions
// are not found.
function workspace_channel_bar_test_js($cases)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');

	if (!preg_match('/^    function barChips\(state\) \{.*?^    \}$/ms', $source, $chips)
		|| !preg_match('/^    function barParts\(state, pressed\) \{.*?^    \}$/ms', $source, $parts)) {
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

	file_put_contents($file, $chips[0] . "\n" . $parts[0] . "\n"
		. 'var cases = ' . json_encode($cases) . ';' . "\n"
		. 'console.log(JSON.stringify(cases.map(function (c) { return (c.pressed === undefined) ? barChips(c) : barParts(c, c.pressed); })));');
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	return json_decode(implode("\n", $out), true);
}

// A channel's state with nothing to say, changed by $more.
function workspace_channel_bar_test_state($more = array())
{
	return $more + array('shared' => 0, 'news' => null, 'pin' => false, 'open' => array(), 'era' => false, 'narrow' => false);
}

function test_workspace_channel_bar_chips_say_only_what_holds()
{
	$news = array('messages' => 14, 'mentions' => 0, 'late' => 0);
	$mine = array(array('kind' => 'poll', 'mine' => true), array('kind' => 'approval', 'mine' => false));
	$all = array('shared' => 1, 'news' => array('messages' => 14, 'mentions' => 2, 'late' => 3), 'pin' => true, 'open' => $mine);

	$result = workspace_channel_bar_test_js(array(
		workspace_channel_bar_test_state(),
		workspace_channel_bar_test_state($all),
		workspace_channel_bar_test_state(array('narrow' => true) + $all),
		workspace_channel_bar_test_state(array('narrow' => true, 'shared' => 0) + $all),
		workspace_channel_bar_test_state(array('era' => true) + $all),
		workspace_channel_bar_test_state(array('news' => $news)),
		workspace_channel_bar_test_state(array('news' => array('messages' => 0, 'mentions' => 1, 'late' => 0))),
		workspace_channel_bar_test_state(array('news' => array('messages' => 0, 'mentions' => 0, 'late' => 3))),
		workspace_channel_bar_test_state(array('open' => array(array('kind' => 'poll', 'mine' => false)))),
		workspace_channel_bar_test_state(array('open' => array(array('kind' => 'poll', 'mine' => true)))),
	));

	pg_assert_true($result !== null, 'workspace.js defines barChips() and barParts()');

	if ($result === false) {
		return;
	}

	$chip = function ($key, $count, $words = '', $amber = false, $mention = false) {
		return array('key' => $key, 'count' => $count, 'words' => $words, 'amber' => $amber, 'mention' => $mention);
	};

	pg_assert_same(array(), $result[0], 'a quiet channel has the tabs alone');
	pg_assert_same(array($chip('shared', 0, 'bar_shared', true), $chip('news', 14, 'bar_new', false, true), $chip('pin', 1), $chip('open', 2, 'bar_waits_many', true)), $result[1], 'all four, in their order');
	pg_assert_same(array('shared', 'news', 'open'), array_column($result[2], 'key'), 'a narrow row holds three: the pin gives way');
	pg_assert_same(array('news', 'pin', 'open'), array_column($result[3], 'key'), 'three of them stay, the pin among them');
	pg_assert_same(array('shared'), array_column($result[4], 'key'), 'an earlier version of the conversation tells only the open link');
	pg_assert_same(array($chip('news', 14, 'bar_new')), $result[5], 'news without a mention has no dot');
	pg_assert_same(array($chip('news', 1, 'bar_new', false, true)), $result[6], 'a mention alone is counted');
	pg_assert_same(array($chip('news', 3)), $result[7], 'late tasks alone: how many are late, nothing "new"');
	pg_assert_same(array($chip('open', 1)), $result[8], 'an open item of others is quiet');
	pg_assert_same(array($chip('open', 1, 'bar_waits_one', true)), $result[9], 'one that waits for the reader');
}

function test_workspace_channel_bar_panel_starts_with_the_pressed_part()
{
	$all = array('shared' => 1, 'news' => array('messages' => 1, 'mentions' => 0, 'late' => 0), 'pin' => true, 'open' => array(array('mine' => false)));

	$result = workspace_channel_bar_test_js(array(
		workspace_channel_bar_test_state(array('pressed' => 'news') + $all),
		workspace_channel_bar_test_state(array('pressed' => 'shared') + $all),
		workspace_channel_bar_test_state(array('pressed' => 'open', 'narrow' => true) + $all),
		workspace_channel_bar_test_state(array('pressed' => 'pin', 'pin' => false) + $all),
		workspace_channel_bar_test_state(array('pressed' => 'news', 'era' => true) + $all),
	));

	pg_assert_true($result !== null, 'workspace.js defines barChips() and barParts()');

	if ($result === false) {
		return;
	}

	pg_assert_same(array('news', 'open', 'pin', 'shared'), $result[0], 'the order of the parts');
	pg_assert_same(array('shared', 'news', 'open', 'pin'), $result[1], 'the pressed one first, the others as they were');
	pg_assert_same(array('open', 'news', 'pin', 'shared'), $result[2], 'the pin stays in the panel where its chip gave way');
	pg_assert_same(array('news', 'open', 'shared'), $result[3], 'a part that no longer holds is not drawn');
	pg_assert_same(array('shared'), $result[4], 'an earlier version of the conversation');
}
