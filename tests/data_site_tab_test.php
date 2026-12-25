<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Site access tab's access grid and reach scale
 * (includes/fn/data_site_tab.php, assets/js/pg_data_site_tab.js,
 * assets/js/pg_reach.js): the
 * fields it posts keep their names and values, a scale's stops and states,
 * the line under a row, the picker and the captcha shown at their levels.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function data_site_tab_test_grid($levels, $named = array(), $search_url = 'user_search_action.php')
{
	$table = array_merge(array('id' => '4', 'site_view' => '0', 'site_add' => '0', 'site_update' => '0', 'site_delete' => '0', 'site_rules' => null), $levels);

	return pg_data_site_access_grid($table, $named, $search_url, pg_data_site_rules_read(null), 'hcaptcha');
}

// The row of one action in the grid's markup.
function data_site_tab_test_row($html, $action)
{
	$start = strpos($html, 'data-ws-site-action="' . $action . '"');
	pg_assert_true($start !== false, 'the grid has the ' . $action . ' row');
	$end = strpos($html, 'data-ws-site-action="', $start + 10);

	// PHP 7.1 reads a null length as 0: the last row takes the rest by strlen().
	return substr($html, $start, (($end === false) ? strlen($html) : $end) - $start);
}

function test_data_site_tab_posts_the_same_level_fields()
{
	$html = data_site_tab_test_grid(array('site_view' => '3', 'site_add' => '1', 'site_update' => '2', 'site_delete' => '0'), array('add' => array(9 => 'Ayşe')));

	foreach (array('view' => array(0, 1, 2, 3), 'add' => array(0, 1, 2, 3), 'update' => array(0, 1, 2), 'delete' => array(0, 1, 2)) as $action => $values) {
		preg_match_all('/<input type="radio" name="site_level\[' . $action . '\]" value="(\d)"/', $html, $found);
		pg_assert_same(array_map('strval', $values), $found[1], $action . ': a radio a level, the values as the select had them');
		pg_assert_same(1, preg_match_all('/name="site_level\[' . $action . '\]" value="\d" checked/', $html), $action . ': one level chosen');
		pg_assert_contains('name="site_people[' . $action . '][]"', $html, $action . ': its people picker');
	}

	foreach (array('view' => 3, 'add' => 1, 'update' => 2, 'delete' => 0) as $action => $level) {
		pg_assert_contains('name="site_level[' . $action . ']" value="' . $level . '" checked', $html, $action . ': the stored level chosen');
	}

	pg_assert_contains('<option value="9" selected>Ayşe</option>', $html, 'a named person stays chosen');
	pg_assert_contains('name="site_captcha" value="1"', $html, 'the captcha switch on the Add row');
	pg_assert_same(1, substr_count($html, 'name="site_captcha"'), 'only once');
}

function test_data_site_tab_reach_scale_states()
{
	$stops = array();

	foreach (array(0, 1, 2, 3) as $value) {
		$stops[] = array('value' => $value, 'label' => 'L' . $value, 'icon' => 'bi-x' . $value);
	}

	$closed = pg_reach_scale('f', $stops, 0, 'n');
	pg_assert_contains('class="pg-reach is-closed" role="radiogroup" aria-labelledby="n"', $closed, 'stop 0: the closed end');
	pg_assert_contains('--pg-reach-at: 0; --pg-reach-stops: 4;', $closed, 'at the first of four');
	pg_assert_same(0, substr_count($closed, 'is-passed'), 'nothing passed');

	$open = pg_reach_scale('f', $stops, 2, 'n');
	pg_assert_contains('class="pg-reach" role="radiogroup"', $open, 'an open scale is not closed');
	pg_assert_contains('--pg-reach-at: 2;', $open, 'the knob at the third stop');
	pg_assert_same(2, substr_count($open, 'is-passed'), 'the stops before it are passed');
	pg_assert_contains('title="L1"', $open, 'a stop\'s full name is its tooltip');
	pg_assert_contains('<span class="visually-hidden">L1</span>', $open, 'and its name for a screen reader');

	$three = pg_reach_scale('f', array_slice($stops, 0, 3), 9, 'n');
	pg_assert_contains('--pg-reach-at: 0; --pg-reach-stops: 3;', $three, 'three stops; a value not offered reads as the closed end');
	pg_assert_contains('value="0" checked', $three, 'and is checked there');

	pg_assert_same(array('bi-lock-fill', 'bi-person-check-fill', 'bi-people-fill', 'bi-globe2'), array_values(pg_data_site_level_icons()), 'the knob\'s icon a level');
	pg_assert_same(array(lang('Nobody'), lang('Named'), lang('Members'), lang('Everyone')), array_values(pg_data_site_stop_names()), 'the head\'s names');
}

function test_data_site_tab_line_picker_and_captcha_follow_the_level()
{
	$html = data_site_tab_test_grid(array('site_view' => '0', 'site_add' => '3', 'site_update' => '1', 'site_delete' => '2'));

	pg_assert_contains('data-ws-site-price-line hidden', data_site_tab_test_row($html, 'view'), 'a closed row is one line');
	pg_assert_contains(h(pg_data_site_price('add', 3)), data_site_tab_test_row($html, 'add'), 'an open row says its level\'s sentence');
	pg_assert_contains(h(pg_data_site_price('delete', 2)), data_site_tab_test_row($html, 'delete'), 'members on delete: only their own rows');
	pg_assert_contains('class="pg-access-line is-missing"', data_site_tab_test_row($html, 'update'), 'named people with nobody named warns');
	pg_assert_contains(h(lang('No one is named: this permission opens to nobody.')), data_site_tab_test_row($html, 'update'), 'in the drawing\'s words');
	pg_assert_contains('data-ws-site-people>', data_site_tab_test_row($html, 'update'), 'the picker shows at Named people');
	pg_assert_contains('data-ws-site-people hidden', data_site_tab_test_row($html, 'delete'), 'and hides at another stop');
	pg_assert_true(strpos(data_site_tab_test_row($html, 'add'), 'data-ws-site-captcha hidden') === false, 'the captcha shows on Add at Everyone');
	pg_assert_contains('data-ws-site-price="' . h(pg_data_site_price('view', 3)) . '"', $html, 'each stop carries its sentence for the script');

	$named = data_site_tab_test_grid(array('site_update' => '1'), array('update' => array(5 => 'Ali')));
	pg_assert_true(strpos(data_site_tab_test_row($named, 'update'), 'is-missing') === false, 'someone named: the sentence');

	$help = data_site_tab_test_grid(array(), array(), '');
	pg_assert_contains(h(lang('Only someone who may see the site\'s users can name more people.')), $help, 'a manager who may not search the users is told so');
	pg_assert_true(strpos($help, 'data-pg-source') === false, 'and the picker does not search');
}

function test_data_site_tab_script_turns_the_row()
{
	$script = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_data_site_tab.js');

	$scale = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_reach.js');

	foreach (array("ArrowLeft", "ArrowRight", "Home:", "End:", "'--pg-reach-at'", "'is-closed'", "'is-passed'", "'is-mixed'") as $needle) {
		pg_assert_contains($needle, $scale, 'the scale\'s script handles ' . $needle);
	}

	pg_assert_contains('return pg_reach_script_tag() . ', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/data_site_tab.php'), 'the tab brings the scale\'s script');

	foreach (array('window.pgReach.draw(', 'dataset.wsSitePrice', 'dataset.wsSiteMissing', "'is-missing'") as $needle) {
		pg_assert_contains($needle, $script, 'the script handles ' . $needle);
	}

	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/workspace_wtables.php');
	pg_assert_contains('pg_data_site_tab_script()', $screen, 'the screen loads the tab\'s script');
	pg_assert_true(strpos($screen, 'data-ws-site-level') === false, 'its inline lines are gone');
	pg_assert_contains('pg_data_site_tab_script()', (string) file_get_contents(PG_FUNCTIONS_DIR . '/design_examples.php'), 'Design examples moves its scales too');
	pg_assert_contains("'id'      => 'pattern-reach-scale'", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/look_examples.php'), 'the scale is a Design examples pattern');
}
