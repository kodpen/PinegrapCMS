<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a content role reads in the Page Design Studio: what
 * belongs to the pages it may open (pg_designer_pages_open(),
 * pg_designer_components_read(), includes/designer_access.php). The editor's
 * own handlers are run by tests/helpers/designer_read_doors_run.php, which
 * also describes the small site they are asked about.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/designer_access.php');

function designer_read_doors_test_answers()
{
	static $answers = null;

	if ($answers === null) {
		$out = array();
		$code = 1;
		exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/designer_read_doors_run.php') . ' 2>&1', $out, $code);
		$answers = json_decode(implode("\n", $out), true);
		pg_assert_same(0, $code, implode("\n", array_slice($out, 0, 5)));
		pg_assert_true(is_array($answers), 'the handlers answered: ' . substr(implode("\n", $out), 0, 300));
		$answers = is_array($answers) ? $answers : array();
	}

	return $answers;
}

// A page draws with every widget it holds, nested ones and a region's own
// included: closing the read once left a page 2 of its 34 rows.
function test_designer_read_doors_a_page_keeps_all_it_draws()
{
	$got = designer_read_doors_test_answers();

	foreach (array('one' => 'may open the page', 'both' => 'may open both', 'manager' => 'a manager') as $who => $label) {
		pg_assert_same(array(), array_diff(array(10, 11, 50), $got[$who]['prefetch']), $label);
	}

	pg_assert_same(array(10, 11, 40, 41, 50), $got['one']['prefetch'], 'one page, and what was opened to them with what it holds');
	pg_assert_same(array(10, 11, 20, 21, 40, 41, 50), $got['both']['prefetch']);
	pg_assert_same($got['one']['prefetch'], $got['one']['list'], 'the list names the same ones');
	pg_assert_true($got['one']['queries'] <= 8, 'reckoned once for all the ids asked');
}

function test_designer_read_doors_designers_read_everything()
{
	$got = designer_read_doors_test_answers();

	foreach (array('administrator', 'designer') as $who) {
		pg_assert_same(array(10, 11, 20, 21, 30, 40, 41, 50), $got[$who]['prefetch'], $who);
		pg_assert_same(array(1, 2, 3), $got[$who]['usage'][10], $who);
		pg_assert_same('success', $got[$who]['get'], $who);
		pg_assert_same('every page', $got[$who]['peers'], $who);
		pg_assert_same(array(1, 2), $got[$who]['notes'], $who);
		pg_assert_same(array(true, 'Holder'), array(!$got[$who]['presence'][2][0], $got[$who]['presence'][2][1]), $who);
		pg_assert_same(20, $got[$who]['widget_ghosts'][20]['rows']['drawn'], $who);
	}

	pg_assert_same($got['administrator'], $got['designer']);
}

// Every call that takes a page or a component, asked for one that is not
// this person's and one that does not exist.
function test_designer_read_doors_one_answer()
{
	$got = designer_read_doors_test_answers();

	foreach (array('page_load', 'page_clicks', 'page_clicks_records', 'presence', 'ghost_page', 'preview_page') as $door) {
		pg_assert_same($got['one'][$door][98], $got['one'][$door][2], $door);
		pg_assert_same($got['one'][$door][98], $got['one'][$door][3], $door . ', Recycle Bin');
		pg_assert_true($got['one'][$door][1] !== $got['one'][$door][98], $door . ' answers for their own page');
		pg_assert_true($got['both'][$door][2] !== $got['both'][$door][98], $door . ' answers who may open it');
	}

	foreach (array('widget_ghosts', 'preview_widgets', 'preview_widgets_batch', 'preview_records', 'preview_record_open') as $door) {
		foreach (array(20, 21, 30) as $id) {
			pg_assert_same($got['one'][$door][99], $got['one'][$door][$id], $door . ' ' . $id);
		}
		pg_assert_true($got['one'][$door][10] !== $got['one'][$door][99], $door . ' draws their own');
		pg_assert_true($got['one'][$door][40] !== $got['one'][$door][99], $door . ' draws what was opened to them');
		pg_assert_true($got['both'][$door][21] !== $got['both'][$door][99], $door . ' draws for who may open the page');
		pg_assert_same($got['manager'][$door][99], $got['manager'][$door][30], $door . ', on no page');
	}
}

// Page 1 is in a public folder: this person sees its tab and may not edit it.
function test_designer_read_doors_lock_is_the_editors()
{
	$got = designer_read_doors_test_answers();

	foreach (array('administrator', 'designer', 'manager', 'both', 'one') as $who) {
		pg_assert_same(array('claimed' => array(1), 'released' => array()), $got[$who]['locks'][1], $who . ' takes the lock');
	}

	pg_assert_same(array('claimed' => array(2), 'released' => array()), $got['both']['locks'][2], 'the other folder too');
	pg_assert_same(array('claimed' => array(), 'released' => array(2)), $got['one']['locks'][2], 'not of a page kept from them');
	pg_assert_same(array('claimed' => array(), 'released' => array(1)), $got['neither']['locks'][1], 'nor of one whose tab they see; one they still hold is given up');
	pg_assert_same(array(true, ''), $got['neither']['presence'][1], 'the open canvas stays as it is; its save is refused');
}

function test_designer_read_doors_people_notes_and_places()
{
	$got = designer_read_doors_test_answers();

	pg_assert_same(array(1), $got['one']['usage'][10], 'only the pages they may open, with no count of others');
	pg_assert_same(array(10, 11, 40, 41, 50), array_keys($got['one']['usage']));
	pg_assert_same(array(1, 2), $got['both']['usage'][10]);
	pg_assert_same(array(1), $got['one']['peers']);
	pg_assert_same(array(1), $got['one']['notes']);
	pg_assert_same('error', $got['one']['get'], 'read by the settings of a widget, a designer\'s work');
}

// The choosers of a widget's settings.
function test_designer_read_doors_choosers()
{
	$got = designer_read_doors_test_answers();

	foreach (array('list_custom_forms', 'list_form_item_view_pages', 'list_calendar_event_pages') as $chooser) {
		pg_assert_same(array(1), $got['one'][$chooser], $chooser . ' names the pages they may open');
		pg_assert_same(array(1, 2), $got['both'][$chooser], $chooser);
		pg_assert_same(array(1, 2), $got['manager'][$chooser], $chooser);
		pg_assert_same(array(1, 2, 3), $got['designer'][$chooser], $chooser);
	}

	foreach (array('list_calendars', 'list_product_groups') as $chooser) {
		pg_assert_same(array('success', 'success', 'error', 'error'), array($got['administrator'][$chooser], $got['designer'][$chooser], $got['manager'][$chooser], $got['one'][$chooser]), $chooser);
	}
}

// A form's fields as a visitor of its page sees them, for the canvas.
function test_designer_read_doors_form_fields()
{
	$got = designer_read_doors_test_answers();
	$seen = $got['one']['form_fields'][6]['fields'];

	pg_assert_same(array('title', 'size', 'who', 'intro'), array_column($seen, 'name'), 'not a field for staff, nor a hidden input');
	pg_assert_same(array(array('label' => 'Small', 'value' => 's')), $seen[1]['options'], 'choices typed on the field');
	pg_assert_same(array(), $seen[2]['options'], 'not the choices read from other records');
	pg_assert_same('Hello', $seen[3]['information']);
	pg_assert_false(strpos((string) json_encode($got['one']['form_fields']), 'secret'), 'no default value, rule or note');

	foreach (array('one', 'both', 'manager') as $who) {
		pg_assert_same($seen, $got[$who]['form_fields'][6]['fields'], $who . ', bound to a widget on their page');
		pg_assert_same($seen, $got[$who]['form_fields'][1]['fields'], $who . ', the form of the page itself');
		pg_assert_same(array(), $got[$who]['form_fields'][97]['fields'], $who);
	}

	pg_assert_same($got['one']['form_fields'][97], $got['one']['form_fields'][7], 'one answer');
	pg_assert_same($seen, $got['both']['form_fields'][7]['fields']);
	pg_assert_same(6, count($got['designer']['form_fields'][7]['fields']), 'a designer reads every field');
	pg_assert_same('secret default', $got['designer']['form_fields'][7]['fields'][0]['default_value']);
	pg_assert_same($got['administrator']['form_fields'], $got['designer']['form_fields']);
}

function test_designer_read_doors_components_within()
{
	pg_assert_same(array(1 => true, 12 => true), pg_designer_components_named('{"sharedId":1},{"sharedId": "12"},{"sharedId":0}'));
	$holds = array(1 => array(2), 2 => array(3, 1), 4 => array(5));
	$within = pg_designer_components_within(array(1 => true), $holds);
	ksort($within);
	pg_assert_same(array(1 => true, 2 => true, 3 => true), $within, 'a loop ends');
	pg_assert_same(array(4 => true, 5 => true), pg_designer_components_within(array(4 => true), $holds, array()));
}
