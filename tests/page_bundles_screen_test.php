<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Bundles screen (page_bundles.php and
 * includes/fn/page_bundles_screen.php): the status labels and themes, the
 * choices left out when an open bundle has them, the publish time read from
 * the form, and the screen's gates read from its source. No database is
 * used.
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

function _page_bundles_screen_source()
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/page_bundles.php');
}

function test_page_bundle_status_label_and_theme()
{
	foreach (pg_page_bundle_statuses() as $status) {
		pg_assert_true(pg_page_bundle_status_label($status) !== '', $status . ' has a label');
	}

	pg_assert_same('', pg_page_bundle_status_theme('open'), 'an open bundle is the neutral badge');
	pg_assert_same('info', pg_page_bundle_status_theme('scheduled'), 'scheduled');
	pg_assert_same('success', pg_page_bundle_status_theme('published'), 'published');
	pg_assert_same('danger', pg_page_bundle_status_theme('partial'), 'partly published asks for a look');
	pg_assert_same('secondary', pg_page_bundle_status_theme('reverted'), 'taken back');
	pg_assert_same('', pg_page_bundle_status_theme('gone'), 'an unknown status');
}

function test_page_bundle_free_choices()
{
	$rows = array(
		array('page_id' => '3', 'page_name' => 'About'),
		array('page_id' => '5', 'page_name' => 'Home'),
		array('page_id' => '10', 'page_name' => 'Spring offer'),
	);
	$open = array(
		array('bundle_id' => 1, 'bundle_name' => 'Spring', 'draft_page_id' => 10, 'live_page_id' => 0),
		array('bundle_id' => 1, 'bundle_name' => 'Spring', 'draft_page_id' => 11, 'live_page_id' => 3),
	);

	pg_assert_same(array(
		array('page_id' => 5, 'page_name' => 'Home'),
		array('page_id' => 10, 'page_name' => 'Spring offer'),
	), pg_page_bundle_free_choices($rows, $open, 'live'), 'a live page with a replacement waiting is left out');

	pg_assert_same(array(
		array('page_id' => 3, 'page_name' => 'About'),
		array('page_id' => 5, 'page_name' => 'Home'),
	), pg_page_bundle_free_choices($rows, $open, 'draft'), 'a draft in an open bundle is left out');

	pg_assert_same(3, count(pg_page_bundle_free_choices($rows, array(), 'draft')), 'nothing open');
}

function test_page_bundle_time_from_form()
{
	pg_assert_same(0, pg_page_bundle_time_from_form('  '), 'empty is no time');
	pg_assert_same(-1, pg_page_bundle_time_from_form('soon'), 'not a time');
	pg_assert_same(strtotime('2026-12-01 09:30'), pg_page_bundle_time_from_form('2026-12-01 09:30'), 'ISO');
	pg_assert_same(strtotime('2026-12-01 09:30'), pg_page_bundle_time_from_form('2026-12-01T09:30'), 'as a datetime-local field posts it');
}

function test_page_bundles_screen_gates()
{
	$source = _page_bundles_screen_source();

	pg_assert_contains("validate_area_access(\$user, 'designer')", $source, 'designers and administrators');
	pg_assert_contains('validate_token_field()', $source, 'every post checks its token');
	pg_assert_contains('pg_page_bundles_ready()', $source, 'nothing before the upgrade');
	pg_assert_true(strpos($source, 'validate_token_field()') < strpos($source, "pg_page_bundle_create("), 'the token before the first write');
	pg_assert_true(!preg_match('/<tr[^>]*>\s*<td[^>]*>\s*<form/', $source), 'no form inside a table row');
	pg_assert_contains('form="page_bundle_remove"', $source, 'Remove reaches its form through the form attribute');
	pg_assert_contains("\$liveform->remove_form();\n", $source, 'the notices are shown once');
}

function test_page_bundles_screen_says_what_add_a_draft_cleared()
{
	$source = _page_bundles_screen_source();

	pg_assert_contains("\$done['time_cleared']", $source, 'the notice reads the cleared time');
	pg_assert_contains('Its own publish time was cleared', $source, 'and says so');
	pg_assert_contains('Changed since', $source, 'a replacement changed since its copy is marked');
}

function test_page_bundle_screen_actions_by_status()
{
	pg_assert_same(array('publish' => 'Publish', 'take_back' => false), pg_page_bundle_screen_actions('open'), 'an open bundle is published');
	pg_assert_same(array('publish' => 'Publish', 'take_back' => false), pg_page_bundle_screen_actions('scheduled'), 'a scheduled one too, before its time');
	pg_assert_same(array('publish' => 'Publish the rest', 'take_back' => true), pg_page_bundle_screen_actions('partial'), 'a partly published one publishes the rest or is taken back');
	pg_assert_same(array('publish' => '', 'take_back' => true), pg_page_bundle_screen_actions('published'), 'a published one is taken back');
	pg_assert_same(array('publish' => '', 'take_back' => false), pg_page_bundle_screen_actions('reverted'), 'a taken back one is closed');
}

function test_page_bundle_screen_posted_choices()
{
	pg_assert_same(array(4 => 'replace', 7 => 'leave'),
		pg_page_bundle_screen_choices(array('4' => 'replace', '7' => 'leave', '9' => 'drop', 'x' => 'leave', '0' => 'replace', '5' => array('leave'))),
		'only replace or leave for an item id');
	pg_assert_same(array(), pg_page_bundle_screen_choices('replace'), 'not a list');
	pg_assert_same(array(3, 8), pg_page_bundle_screen_kept(array('3', '8', 'x', '0', array(2), '3')), 'the kept item ids, once each');
	pg_assert_same(array(), pg_page_bundle_screen_kept(null), 'none posted');
}

function test_page_bundle_screen_outcome()
{
	pg_assert_same(array('ok' => true, 'text' => 'The bundle was published: its pages are on the site.'),
		pg_page_bundle_screen_outcome('publish', array('ok' => true, 'error' => '')), 'published');
	pg_assert_same(array('ok' => true, 'text' => 'The bundle was taken back and its drafts are in Drafts again. Put the design right, then press Try again.'),
		pg_page_bundle_screen_outcome('take_back', array('ok' => true, 'error' => '')), 'taken back');
	pg_assert_same(array('ok' => false, 'text' => 'Busy.'),
		pg_page_bundle_screen_outcome('publish', array('ok' => false, 'error' => 'Busy.', 'busy' => true)), 'the runner\'s own error');
	pg_assert_same(array('ok' => false, 'text' => 'Moved.'),
		pg_page_bundle_screen_outcome('publish', array('ok' => true, 'error' => 'Moved.')), 'written but the status could not move');
	pg_assert_same(array('ok' => false, 'text' => 'The bundle cannot make that change now.'),
		pg_page_bundle_screen_outcome('take_back', array('ok' => false, 'error' => '')), 'a failure without words');
}

function test_page_bundles_screen_publishes_and_takes_back()
{
	$source = _page_bundles_screen_source();

	pg_assert_contains("\$action === 'publish'", $source, 'the screen handles a publish');
	pg_assert_contains("\$action === 'take_back'", $source, 'and a take-back');
	pg_assert_contains('pg_page_bundle_publish($bundle, $user, ', $source, 'through the locked publish');
	pg_assert_contains('pg_page_bundle_take_back($bundle, $user, ', $source, 'and the locked take-back');
	pg_assert_true(strpos($source, 'validate_token_field()') < strpos($source, 'pg_page_bundle_publish($bundle'), 'the token before the publish');
	pg_assert_true(strpos($source, 'validate_token_field()') < strpos($source, 'pg_page_bundle_take_back($bundle'), 'and before the take-back');
	pg_assert_contains('pg_page_bundle_publish_dialog($bundle, $publish_check', $source, 'the publish dialog is printed');
	pg_assert_contains('pg_page_bundle_take_back_dialog($bundle, pg_page_bundle_take_back_check(', $source, 'the take-back dialog is printed');
	pg_assert_contains('pg_page_bundle_screen_actions($bundle[\'status\'])', $source, 'the buttons follow the status');
	pg_assert_contains('pgUI.dialog.show(', $source, 'the dialogs open through pgUI');
}

function test_page_bundle_screen_failure_names_why_a_publish_stopped()
{
	$open = array('status' => 'open', 'failed_reason' => '"Home" is open in the Page Design Studio.');

	pg_assert_same(array('theme' => 'warning', 'title' => 'Release bundle not published', 'text' => '"Home" is open in the Page Design Studio.'),
		pg_page_bundle_screen_failure($open), 'a bundle held at its time or a failure taken back names its reason');
	pg_assert_same(array('theme' => 'danger', 'title' => 'Release bundle partly published', 'text' => 'A query failed.'),
		pg_page_bundle_screen_failure(array('status' => 'partial', 'failed_reason' => ' A query failed. ')), 'a partly published bundle names it too');
	pg_assert_same('warning', pg_page_bundle_screen_failure(array('status' => 'scheduled', 'failed_reason' => 'x'))['theme'], 'scheduled again after a failure');
	pg_assert_same(null, pg_page_bundle_screen_failure(array('status' => 'open', 'failed_reason' => '')), 'no failure');
	pg_assert_same(null, pg_page_bundle_screen_failure(array('status' => 'published', 'failed_reason' => 'old')), 'a published bundle shows none');
	pg_assert_same(null, pg_page_bundle_screen_failure(array('status' => 'reverted', 'failed_reason' => 'old')), 'nor a taken-back one');

	$source = _page_bundles_screen_source();
	pg_assert_contains('pg_page_bundle_screen_failure($bundle)', $source, 'the bundle screen shows the reason the bell line links to');
}

function test_page_bundle_settings_refusal_comes_before_any_write()
{
	$now = 1800000000;
	$open = array('status' => 'open', 'publish_at' => 0);
	$scheduled = array('status' => 'scheduled', 'publish_at' => $now - 60);

	pg_assert_same('', pg_page_bundle_settings_refusal($open, 'Spring', 0, $now), 'a name and no time');
	pg_assert_same('', pg_page_bundle_settings_refusal($open, 'Spring', $now + 3600, $now), 'a time to come');
	pg_assert_same('', pg_page_bundle_settings_refusal($scheduled, 'Spring', $now - 60, $now), 'a time left as it was, even past, is no change');
	pg_assert_same('Give the bundle a name of up to 100 characters.', pg_page_bundle_settings_refusal($open, ' ', 0, $now), 'no name');
	pg_assert_same('The publish time is not a date and time.', pg_page_bundle_settings_refusal($open, 'Spring', -1, $now), 'not a time');
	pg_assert_same('The publish time must be in the future.', pg_page_bundle_settings_refusal($open, 'Spring', $now - 3600, $now), 'a past time');
	pg_assert_same('A published bundle cannot be changed.', pg_page_bundle_settings_refusal(array('status' => 'published', 'publish_at' => 0), 'Spring', 0, $now), 'published');

	$source = _page_bundles_screen_source();
	$at = strpos($source, "\$action === 'settings'");
	pg_assert_true($at !== false, 'the settings action');
	$refusal = strpos($source, 'pg_page_bundle_settings_refusal(', $at);
	pg_assert_true(($refusal !== false) && ($refusal < strpos($source, 'pg_page_bundle_rename(', $at)), 'a refused save writes no name');
}

function test_page_bundles_screen_tables_fit_a_phone()
{
	$source = _page_bundles_screen_source();

	pg_assert_same(2, substr_count($source, 'pg-card-table pg-card-table-fit'), 'both tables hide their wide columns on a phone instead of scrolling sideways');
	pg_assert_contains('.pg-card-table.pg-card-table-fit', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/css/backend.src.css'), 'the rule that lets them');
}

// A time set on a bundle whose live page changed since: the job would hold
// it back, so the save says so.
function test_page_bundle_time_warning()
{
	$items = array(
		array('live_name' => 'home', 'changed' => true),
		array('live_name' => 'about', 'changed' => false),
	);

	pg_assert_contains('"home"', pg_page_bundle_time_warning($items, 1800000000));
	pg_assert_false(strpos(pg_page_bundle_time_warning($items, 1800000000), 'about'), 'an unchanged page is not named');
	pg_assert_same('', pg_page_bundle_time_warning($items, 0), 'published by hand, the dialog asks');
	pg_assert_same('', pg_page_bundle_time_warning(array($items[1]), 1800000000), 'nothing in the way');

	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/page_bundles.php');
	pg_assert_contains('pg_page_bundle_time_warning(', $screen, 'asked by the settings save');
	pg_assert_contains('$liveform->get_warnings()', $screen, 'and printed');
}
