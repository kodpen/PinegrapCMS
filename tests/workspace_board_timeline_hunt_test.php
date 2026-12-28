<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Moving a task on the Board tab's "Timeline" while something else happens:
 * the board read again, a second finger, Esc with the button still down,
 * the reader gone on to another field, a key held down.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/workspace_board_timeline_test.php');

function test_workspace_board_timeline_dates_in_hand_hold_the_board()
{
	$log = 'var log = []; ctx.still = function (item) { log.push(item ? "held" : "free"); }; ctx.move = function () { log.push("saved"); }; ctx.state.said = "";';
	$run = function ($does) use ($log) {
		$out = workspace_board_timeline_carry(1, $log . $does . ' ctx.state.said = log.join(" ");');

		return ($out === null) ? null : $out['said'];
	};
	$drag = $run('drag(60, 0);');

	if ($drag === null) {
		return;
	}

	pg_assert_same('held saved free', $drag, 'a bar dragged keeps the board from being drawn anew until it is let go');
	pg_assert_same('held free', $run('drag(9, 0);'), 'let go on its own day');
	pg_assert_same('held saved free', $run("keys('ArrowRight', 'ArrowRight', 'Enter');"), 'the keys hold it from the first one to the save');
	pg_assert_same('held free', $run("keys('ArrowRight', 'Escape');"), 'Esc lets it go');
	pg_assert_same('', $run('drag(1, 1);'), 'a click holds nothing');

	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_board_channel.js');
	pg_assert_same(1, preg_match('/still: function \(item\) \{\s*self\.drag = item \? \{ item: item \} : null;\s*if \(!item\) \{\s*released\(self\);/', $js), 'what is read meanwhile waits, as for a card in hand');
}
