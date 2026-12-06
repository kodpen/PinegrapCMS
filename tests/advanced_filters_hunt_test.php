<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for faults of the list screens' Advanced Filters: Submitted Forms
 * opening its filters on the form picked meanwhile, and the screen's request
 * loop leaving the toggle to that rule.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_list.php');

function test_advanced_filters_hunt_submitted_forms_open_on_the_picked_form()
{
	$state = array('advanced_filters' => false, 'custom_form' => '9', 'custom_forms' => array('5'));

	$opened = pg_submitted_form_list_advanced_toggle($state, 'true');
	pg_assert_true($opened['advanced_filters'] === true, 'turned on');
	pg_assert_false(isset($opened['custom_forms']), 'the forms ticked last time are dropped, so the picked form is ticked again');

	$_SESSION['software']['forms']['view_submitted_forms'] = $opened;
	unset($_SESSION['software']['list_state']['view_submitted_forms']);
	pg_submitted_form_list_defaults(array(array('id' => '5', 'name' => 'A'), array('id' => '9', 'name' => 'B')));
	pg_assert_same(array('9'), $_SESSION['software']['forms']['view_submitted_forms']['custom_forms'], 'the list opens on the picked form');

	$kept = pg_submitted_form_list_advanced_toggle(array('advanced_filters' => true, 'custom_forms' => array('5')), 'true');
	pg_assert_same(array('5'), $kept['custom_forms'], 'already on: the ticked forms stay');

	$closed = pg_submitted_form_list_advanced_toggle(array('advanced_filters' => true, 'custom_forms' => array('5')), 'false');
	pg_assert_true($closed['advanced_filters'] === false, 'turned off');

	pg_assert_same($state, pg_submitted_form_list_advanced_toggle($state, null), 'no toggle asked: nothing changes');
}

function test_advanced_filters_hunt_submitted_forms_toggle_not_copied_first()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/view_submitted_forms.php');

	pg_assert_true(strpos($source, "pg_submitted_form_list_advanced_toggle(") !== false, 'the screen turns the filters on and off through the rule');
	pg_assert_true(preg_match("/foreach \\(\\\$_REQUEST as \\\$key => \\\$value\\) \\{\\s*\\/\\/[^\\n]*\\n\\s*if \\(\\\$key === 'advanced_filters'\\) \\{\\s*continue;/", $source) === 1, 'the request loop leaves advanced_filters to the rule, which needs the value before');
}
