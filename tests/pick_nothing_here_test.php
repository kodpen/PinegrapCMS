<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A pick list line with nothing in the shop asks for no tick and does not hold
 * the wave from All picked; goods that come in meanwhile are for the next
 * wave. No database is reached.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/pick_waves.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/pack_line_state.php');

// Lines 1 and 2 have goods (2 only a part), of line 3 nothing is here.
function pick_nothing_here_lines($third = 0)
{
	$lines = array();

	foreach (array(1 => array(3, 3), 2 => array(36, 60), 3 => array($third, 5)) as $id => $units) {
		$lines[] = array('product_id' => $id, 'location_id' => 0, 'units' => $units[1], 'here' => $units[0]);
	}

	return $lines;
}

function test_pick_nothing_here_asks_for_no_tick()
{
	$list = pg_pick_list_ticked(pick_nothing_here_lines(), array('1:0'));
	pg_assert_same(array(1, 2), array($list['done'], $list['total']), 'one of the two that are here');
	pg_assert_same(3, count($list['lines']), 'the line stays on the list');
	$asks = array_column($list['lines'], 'asks', 'product_id');
	pg_assert_same(array(2 => true, 3 => false, 1 => true), $asks, 'a part of the units is picked as any line');

	$list = pg_pick_list_ticked(pick_nothing_here_lines(), array('1:0', '3:0'));
	pg_assert_same(array(2, 3), array($list['done'], $list['total']), 'one ticked before its goods went stays counted');
}

function test_pick_nothing_here_does_not_hold_the_wave()
{
	$lines = pick_nothing_here_lines();
	pg_assert_same(PG_WAVE_OPEN, pg_pick_wave_status_now(PG_WAVE_OPEN, $lines, array('1:0')));
	pg_assert_same(PG_WAVE_PICKED, pg_pick_wave_status_now(PG_WAVE_OPEN, $lines, array('1:0', '2:0')), 'all that is here is ticked');
	pg_assert_same(PG_WAVE_PICKED, pg_pick_wave_status_now(PG_WAVE_PICKED, array($lines[2]), array()), 'the picked orders left, the rest does not open it');
	pg_assert_same(PG_WAVE_OPEN, pg_pick_wave_status_now(PG_WAVE_OPEN, array($lines[2]), array()), 'a wave with nothing here was not picked');
	pg_assert_same(PG_WAVE_CLOSED, pg_pick_wave_status_now(PG_WAVE_CLOSED, $lines, array()));
}

// The list of waves passes over an Open one without a tick: whatever its
// lines are, its status would be worked out as Open again.
function test_pick_nothing_here_unticked_open_wave_cannot_move()
{
	foreach (array(array(), pick_nothing_here_lines(), pick_nothing_here_lines(5), array(pick_nothing_here_lines()[2])) as $lines) {
		pg_assert_same(PG_WAVE_OPEN, pg_pick_wave_status_now(PG_WAVE_OPEN, $lines, array()));
	}

	pg_assert_false(pg_pick_wave_status_may_move('0', '[]'));
	pg_assert_false(pg_pick_wave_status_may_move('0', ''));
	pg_assert_false(pg_pick_wave_status_may_move('0', null));
	pg_assert_true(pg_pick_wave_status_may_move('0', '["1:0"]'), 'a refund may leave only ticked lines');
	pg_assert_true(pg_pick_wave_status_may_move((string) PG_WAVE_PICKED, '[]'), 'a picked list may open again');
}

function test_pick_nothing_here_goods_that_arrive_meanwhile()
{
	$came = pick_nothing_here_lines(5);
	$both = array('1:0', '2:0');
	pg_assert_same(PG_WAVE_PICKED, pg_pick_wave_status_now(PG_WAVE_OPEN, $came, $both, array('3:0')), 'the screen drew the line without a box');
	pg_assert_same(PG_WAVE_OPEN, pg_pick_wave_status_now(PG_WAVE_OPEN, $came, $both), 'a wave drawn after they came asks for them');
	pg_assert_same(PG_WAVE_PICKED, pg_pick_wave_status_now(PG_WAVE_PICKED, $came, $both), 'a finished wave stays finished');

	$line = pg_pick_lines_asked($came, $both, PG_WAVE_PICKED)[2];
	pg_assert_same(array(false, true), array($line['asks'], $line['later']));
	pg_assert_same(array('later'), array_keys(pg_pick_line_texts($line + array('state' => pg_pack_states_sum(array())))), 'and the line says so');
	pg_assert_false(pg_pick_lines_asked(pick_nothing_here_lines(), $both, PG_WAVE_PICKED)[2]['later'], 'nothing came: its own words stand');
}

function test_pick_nothing_here_on_every_screen()
{
	$tick = pg_test_function_source('pg_pick_wave_tick');
	pg_assert_contains('pg_pick_wave_lines_here($wave)', $tick, 'a tick judges what is here');
	pg_assert_contains('$on ? $wave[\'status\'] : PG_WAVE_OPEN', $tick, 'an untick opens the wave');
	pg_assert_contains('pg_pick_wave_lines_here($wave)', pg_test_function_source('pg_pick_wave_status_sync'));
	pg_assert_contains("body.set('none'", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pick_waves.js'), 'the screen names the lines it drew without a box');
	pg_assert_contains("(\$line['asks'] ? '<span class=\"box\"></span>' : '')", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/print_pick_list.php'), 'no box on paper');
}
