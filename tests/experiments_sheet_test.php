<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the designer's Experiments sheet in
 * includes/fn/experiments_sheet.php: the form's values cleaned, the actions
 * each status offers, the chip a status draws and when a variant draft is
 * held.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// A full form passes; the values come back trimmed and typed.
function test_experiment_sheet_clean_valid()
{
	$out = pg_experiment_sheet_clean(array(
		'name' => '  Headline test  ',
		'goal_kind' => 'form',
		'goal_target' => '',
		'weight_b' => '30',
	));

	pg_assert_same(array(), $out['errors']);
	pg_assert_same('Headline test', $out['values']['name']);
	pg_assert_same('form', $out['values']['goal_kind']);
	pg_assert_same('', $out['values']['goal_target']);
	pg_assert_same(30, $out['values']['weight_b']);
}

// A missing name, an unknown goal and a weight outside 1-99 are refused.
function test_experiment_sheet_clean_errors()
{
	$out = pg_experiment_sheet_clean(array('name' => ' ', 'goal_kind' => 'bogus', 'weight_b' => '0'));
	pg_assert_same(array('name', 'goal', 'weight'), $out['errors']);

	$out = pg_experiment_sheet_clean(array('name' => 'A', 'goal_kind' => 'order', 'weight_b' => '100'));
	pg_assert_same(array('weight'), $out['errors'], 'a variant needs some visitors');

	$out = pg_experiment_sheet_clean(array('name' => 'A', 'goal_kind' => 'order', 'weight_b' => 'abc'));
	pg_assert_same(array('weight'), $out['errors'], 'not a number');

	$out = pg_experiment_sheet_clean(array('name' => str_repeat('x', 101), 'goal_kind' => 'order', 'weight_b' => 50));
	pg_assert_same(array('name'), $out['errors'], 'name over 100 characters');
}

// A click goal names its element and a page goal its page; the others ignore the target.
function test_experiment_sheet_clean_targets()
{
	$out = pg_experiment_sheet_clean(array('name' => 'A', 'goal_kind' => 'click', 'goal_target' => '', 'weight_b' => 50));
	pg_assert_same(array('target'), $out['errors'], 'click needs a goal name');

	$out = pg_experiment_sheet_clean(array('name' => 'A', 'goal_kind' => 'click', 'goal_target' => ' buy-now ', 'weight_b' => 50));
	pg_assert_same(array(), $out['errors']);
	pg_assert_same('buy-now', $out['values']['goal_target']);

	$out = pg_experiment_sheet_clean(array('name' => 'A', 'goal_kind' => 'click', 'goal_target' => 'buy now!', 'weight_b' => 50));
	pg_assert_same(array('target'), $out['errors'], 'goal names are letters, digits, - and _');

	$out = pg_experiment_sheet_clean(array('name' => 'A', 'goal_kind' => 'page', 'goal_target' => '0', 'weight_b' => 50));
	pg_assert_same(array('target'), $out['errors'], 'page goal needs a page');

	$out = pg_experiment_sheet_clean(array('name' => 'A', 'goal_kind' => 'page', 'goal_target' => '42', 'weight_b' => 50));
	pg_assert_same('42', $out['values']['goal_target']);

	$out = pg_experiment_sheet_clean(array('name' => 'A', 'goal_kind' => 'order', 'goal_target' => 'left over', 'weight_b' => 50));
	pg_assert_same('', $out['values']['goal_target'], 'order goal keeps no target');
}

// The two weights always add up to 100.
function test_experiment_sheet_weights()
{
	pg_assert_same(array('a' => 50, 'b' => 50), pg_experiment_sheet_weights(50));
	pg_assert_same(array('a' => 70, 'b' => 30), pg_experiment_sheet_weights(30));
	pg_assert_same(array('a' => 99, 'b' => 1), pg_experiment_sheet_weights(-5), 'held inside 1-99');
	pg_assert_same(array('a' => 1, 'b' => 99), pg_experiment_sheet_weights(500));
}

// Each status offers the moves the model allows, and the winner only once it ran.
function test_experiment_sheet_actions()
{
	pg_assert_same(array('start', 'delete'), pg_experiment_sheet_actions('draft'));
	pg_assert_same(array('pause', 'end', 'publish_winner'), pg_experiment_sheet_actions('running'));
	pg_assert_same(array('start', 'end', 'publish_winner'), pg_experiment_sheet_actions('paused'));
	pg_assert_same(array(), pg_experiment_sheet_actions('ended'));
	pg_assert_same(array(), pg_experiment_sheet_actions('bogus'));

	foreach (array('start' => 'running', 'pause' => 'paused', 'end' => 'ended') as $action => $to) {
		pg_assert_same($to, pg_experiment_sheet_action_status($action));
	}
	pg_assert_same('', pg_experiment_sheet_action_status('delete'));
}

// A variant draft is held until its experiment ends.
function test_experiment_sheet_variant_held()
{
	pg_assert_true(pg_experiment_variant_held('draft'), 'set up');
	pg_assert_true(pg_experiment_variant_held('running'), 'running');
	pg_assert_true(pg_experiment_variant_held('paused'), 'paused');
	pg_assert_false(pg_experiment_variant_held('ended'), 'ended');
	pg_assert_false(pg_experiment_variant_held(''), 'none');
}

// The chip's colour per status; an ended experiment draws none.
function test_experiment_sheet_chip_theme()
{
	pg_assert_same('success', pg_experiment_chip_theme('running'));
	pg_assert_same('warning', pg_experiment_chip_theme('paused'));
	pg_assert_same('secondary', pg_experiment_chip_theme('draft'));
	pg_assert_same('', pg_experiment_chip_theme('ended'));
}

// A live page with a replacement waiting in an open release bundle takes no
// experiment: the bundle's publish would write over variant A mid-test. A
// bundle with only a new page, or another page's replacement, leaves it free.
function test_experiment_sheet_bundle_refusal()
{
	$items = array(
		array('bundle_id' => 3, 'bundle_name' => 'Spring', 'draft_page_id' => 41, 'live_page_id' => 0),
		array('bundle_id' => 4, 'bundle_name' => 'New about', 'draft_page_id' => 42, 'live_page_id' => 886),
	);

	pg_assert_true(pg_experiment_sheet_bundle_refusal(886, $items) !== '', 'a replacement waits for the page');
	pg_assert_same('', pg_experiment_sheet_bundle_refusal(887, $items), 'another page is free');
	pg_assert_same('', pg_experiment_sheet_bundle_refusal(886, array()), 'no open bundle');
	pg_assert_same('', pg_experiment_sheet_bundle_refusal(0, $items), 'no page');
}

// A page goal naming the tested page itself is refused: the visit that
// draws the variant would count as its conversion, so every version reads
// close to 100 %. Another page, and the other goal kinds, pass.
function test_experiment_sheet_goal_on_own_page()
{
	pg_assert_true(pg_experiment_sheet_goal_is_own_page(array('goal_kind' => 'page', 'goal_target' => '886'), 886), 'the page itself');
	pg_assert_false(pg_experiment_sheet_goal_is_own_page(array('goal_kind' => 'page', 'goal_target' => '900'), 886), 'another page');
	pg_assert_false(pg_experiment_sheet_goal_is_own_page(array('goal_kind' => 'form', 'goal_target' => ''), 886), 'a form goal');
	pg_assert_false(pg_experiment_sheet_goal_is_own_page(array('goal_kind' => 'click', 'goal_target' => '886'), 886), 'a click goal named 886');
}

// The pages list's Experiments button: a live page opens its own sheet, a
// variant draft its live page's sheet (as the editor's link does), any
// other draft none, since the sheet only answers that drafts have none.
function test_experiment_sheet_page_for_list_row()
{
	$variant = array('role' => 'variant', 'status' => 'running', 'live_page_id' => 886, 'live_page_name' => 'about-us');
	$live = array('role' => 'live', 'status' => 'running', 'live_page_id' => 886, 'live_page_name' => 'about-us');

	pg_assert_same(886, pg_experiment_sheet_page_for_row(886, false, $live), 'the live page');
	pg_assert_same(900, pg_experiment_sheet_page_for_row(900, false, null), 'a page without one');
	pg_assert_same(886, pg_experiment_sheet_page_for_row(1084, true, $variant), 'a variant draft');
	pg_assert_same(0, pg_experiment_sheet_page_for_row(1085, true, null), 'a plain draft');
}

// A live page in the Recycle Bin is parked as pgbin_<id>_<name>: the chip
// and the hold message of its variant name it as the designer knows it.
function test_experiment_live_page_label()
{
	pg_assert_same('about-us', pg_experiment_live_page_label('pgbin_886_about-us', 886), 'a binned page');
	pg_assert_same('about-us', pg_experiment_live_page_label('about-us', 886), 'a page on the site');
	pg_assert_same('pgbin_12_about-us', pg_experiment_live_page_label('pgbin_12_about-us', 886), 'another row\'s prefix stays');
	pg_assert_same('', pg_experiment_live_page_label(null, 886), 'a deleted page');
}

// A variant draft binned after its experiment ended: the sheet and the
// results screen say so instead of printing its parked name.
function test_experiment_page_binned()
{
	pg_assert_true(pg_experiment_page_binned('pgbin_91_home-b', 91), 'parked under its own id');
	pg_assert_false(pg_experiment_page_binned('home-b', 91), 'a draft in Drafts');
	pg_assert_false(pg_experiment_page_binned('pgbin_12_home-b', 91), 'another row\'s prefix');
	pg_assert_false(pg_experiment_page_binned(null, 91), 'a deleted draft');
}

// Publish the winner asks when the live page was changed after the variant
// was made: the variant's design does not have that change.
function test_experiment_live_changed_at()
{
	$rows = array(
		array('tree_hash' => 'a', 'created_at' => 100),
		array('tree_hash' => 'b', 'created_at' => 200),
	);

	pg_assert_same(200, pg_experiment_live_changed_at($rows, 150), 'corrected after the variant was made');
	pg_assert_same(0, pg_experiment_live_changed_at($rows, 200), 'the variant was made from the last state');
	pg_assert_same(0, pg_experiment_live_changed_at(array(), 150), 'a page never published again');

	$rows[] = array('tree_hash' => 'a', 'created_at' => 300);
	pg_assert_same(0, pg_experiment_live_changed_at($rows, 150), 'changed and put back');
	$rows[] = array('tree_hash' => 'c', 'created_at' => 400);
	pg_assert_same(400, pg_experiment_live_changed_at(array_slice($rows, 1), 150), 'the older revisions were trimmed');
}

// The question comes before the live page is written.
function test_experiment_winner_checks_the_change_before_the_save()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/experiments_sheet.php');
	$body = substr($source, strpos($source, 'function pg_experiment_sheet_publish_winner('));
	$check = strpos($body, 'if ($changed > (int) $replace)');

	pg_assert_true(($check !== false) && ($check < strpos($body, 'pg_designer_save_page(')), 'asked before the save');

	foreach (array('/page_experiments.php', '/experiments.php') as $file) {
		pg_assert_contains("\$ask['replace']", (string) file_get_contents(PG_FUNCTIONS_DIR . $file), $file . ' sends the change it showed');
	}
}

// A variant that waits for its approval is shown to no visitor.
function test_experiment_start_asks_the_approval()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/experiments_sheet.php');
	$start = strpos($source, 'function pg_experiment_sheet_move_check(');
	$body = substr($source, $start, strpos($source, 'function pg_experiment_sheet_move(') - $start);

	pg_assert_contains('pg_proto_approval_hold_message(', $body);
}

// Publish the winner, end and delete ask in the panel's own dialog
// (data-confirm-content on the button), never in the browser's.
function test_experiment_screens_ask_in_the_panel_dialog()
{
	foreach (array('page_experiments.php', 'experiments.php') as $file) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);

		pg_assert_same(0, preg_match('/\bconfirm\(/', $source), $file . ' calls no browser confirm()');
		pg_assert_contains('data-confirm-content="\' . h($ask[\'question\']) . \'"', $source, $file . ': Publish the winner carries its question');
	}
}
