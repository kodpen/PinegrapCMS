<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * "Not used" on the Site keeper's screen (includes/workspace/
 * site_keeper_rights_screen.php) and the inbox line that leads to it: that
 * each unused right stands alone and in the shape that takes it away, and
 * that the line is known by its number, also after the next look.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

$pg_dir = dirname(__DIR__) . '/pinegrap';

defined('PG_FUNCTIONS_DIR') || define('PG_FUNCTIONS_DIR', $pg_dir);

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_rights_screen.php');

function test_site_keeper_rights_screen_takes_them_one_by_one()
{
	$unused = array('duties' => array('watch' => true, 'pages' => array('areas' => array('comments' => 'off', 'design' => 'off'), 'tier3' => array('page.update.page_name'), 'reads' => array('order'), 'publish' => true)));
	$apart = ws_keeper_rights_apart($unused);

	pg_assert_same(array('watch|', 'pages|areas|comments', 'pages|areas|design', 'pages|tier3|page.update.page_name', 'pages|reads|order', 'pages|publish|'), array_keys($apart));
	pg_assert_same(array('duties' => array('watch' => true)), $apart['watch|']);
	pg_assert_same(array('duties' => array('pages' => array('areas' => array('design' => 'off')))), $apart['pages|areas|design']);
	pg_assert_same(array('duties' => array('pages' => array('tier3' => array('page.update.page_name')))), $apart['pages|tier3|page.update.page_name']);
	pg_assert_same(array('duties' => array('pages' => array('publish' => true))), $apart['pages|publish|']);
	pg_assert_same(array(), ws_keeper_rights_apart(array()));
}

function test_site_keeper_rights_screen_names_what_goes_and_nothing_else()
{
	$plan = ws_keeper_plan(array('v' => WS_KEEPER_PLAN_VERSION, 'assistant' => 'ai', 'duties' => array(
		array('key' => 'pages', 'name' => 'Pages', 'text' => 'Look.', 'can' => true, 'areas' => array('page_info' => 'propose', 'comments' => 'propose'), 'wakes' => array(array('type' => 'at', 'repeat' => 'daily', 'every' => 1, 'time' => '08:00'))),
	)));
	$lines = ws_keeper_rights_lines(array('id' => 1), $plan, array('duties' => array('pages' => array('areas' => array('comments' => 'off', 'files' => 'off')), 'gone' => true)));

	pg_assert_same(array('pages|areas|comments'), array_column($lines, 'key'), 'neither a right it does not hold nor a duty that is gone');
	pg_assert_same('Pages', $lines[0]['duty']);
	pg_assert_contains(lang('Proposes'), $lines[0]['text']);

	$last = ws_keeper_plan_narrow($plan, array('duties' => array('pages' => array('areas' => array('comments' => 'off')))));
	$ends = ws_keeper_rights_lines(array('id' => 1), $last, array('duties' => array('pages' => array('areas' => array('page_info' => 'off')))));
	pg_assert_same(lang('All it may do; the duty goes with it.'), $ends[0]['text']);

	$whole = ws_keeper_rights_lines(array('id' => 1), $plan, array('duties' => array('pages' => true)));
	pg_assert_same(lang('The whole duty; it was paused all this time.'), $whole[0]['text']);
}

function test_site_keeper_rights_screen_line_leads_to_the_permission()
{
	$row = '{"keeper":3,"at":50,"days":90,"told":[7,8]}';
	$line = ws_keeper_rights_look_line($row, 8, '/pg/');

	pg_assert_same('/pg/site_keeper.php#ws-keeper-kept', $line['url']);
	pg_assert_same(lang('Look at the Site keeper\'s permission'), $line['title']);
	pg_assert_same(null, ws_keeper_rights_look_line($row, 9, '/pg/'), 'a flow that did not start');

	foreach (array('', '[]', '{"told":"x"}', '{"told":[[1]]}') as $broken) {
		pg_assert_same(null, ws_keeper_rights_look_line($broken, 1, '/pg/'));
	}

	pg_assert_contains('ws_keeper_rights_look_line(', pg_test_function_source('ws_inbox_flow_missed_said'));
}
