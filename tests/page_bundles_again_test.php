<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a release bundle after its first answer
 * (includes/fn/page_bundles_again.php): the changes carried over and the
 * state they are for, who changed what since the copy, and trying a bundle
 * taken back again. No database is used.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function _page_bundles_again_facts($tree, $title, $settings = array())
{
	return array(
		'state' => pg_page_bundle_state_hash($tree, $title, 'D'),
		'seen' => pg_page_bundle_seen_hash($tree, $title, 'D', $settings),
	);
}

function test_page_bundle_answer_covers_the_page_as_it_was_seen()
{
	$conflict = function () {
		return true;
	};
	$copied = _page_bundles_again_facts('{"a":1}', 'Home');
	$corrected = _page_bundles_again_facts('{"a":2}', 'Home', array('canonical_url' => '/home'));
	$item = array('live_page_id' => 3, 'live_state' => $copied['state']);

	pg_assert_true(pg_page_bundle_facts_changed($item, $corrected, $conflict), 'a colleague\'s correction holds the bundle');
	pg_assert_true(pg_page_bundle_facts_changed($item, $copied, $conflict), 'a setting changed on both sides holds it too');

	$item['live_state'] = $corrected['seen'];
	pg_assert_true(!pg_page_bundle_facts_changed($item, $corrected, $conflict), 'answered: the page as it is now holds nothing, its settings included');
	pg_assert_true(pg_page_bundle_facts_changed($item, _page_bundles_again_facts('{"a":3}', 'Home', array('canonical_url' => '/home')), $conflict), 'a later layout holds it again');
	pg_assert_true(pg_page_bundle_facts_changed($item, _page_bundles_again_facts('{"a":2}', 'Home', array('canonical_url' => '/other')), $conflict), 'and a later setting');
	pg_assert_true(pg_page_bundle_facts_changed($item, null, $conflict), 'and a page that left the site');
}

function test_page_bundle_seen_hash_is_its_own_kind_and_ignores_empty_settings()
{
	pg_assert_true(pg_page_bundle_seen_hash('t', 'a', 'b', array()) !== pg_page_bundle_state_hash('t', 'a', 'b'), 'never the copy\'s hash');
	pg_assert_same(pg_page_bundle_seen_hash('t', 'a', 'b', array()), pg_page_bundle_seen_hash('t', 'a', 'b', array('noindex' => '0', 'canonical_url' => '')), 'a setting that is off or empty changes nothing');
	pg_assert_same(pg_page_bundle_seen_hash('t', 'a', 'b', array('page_name' => 'x')), pg_page_bundle_seen_hash('t', 'a', 'b', array('page_name' => 'y')), 'the page\'s name stays its own');
	pg_assert_same(40, strlen(pg_page_bundle_seen_hash('t', 'a', 'b', array('noindex' => '1'))), 'it fits live_state');
}

function test_page_bundle_carried_step_belongs_to_the_state_seen()
{
	$facts = _page_bundles_again_facts('{"a":2}', 'Home');

	pg_assert_same('write', pg_page_bundle_carried_step($facts['seen'], $facts, true), 'the page as the person saw it');
	pg_assert_same('changed', pg_page_bundle_carried_step(_page_bundles_again_facts('{"a":1}', 'Home')['seen'], $facts, true), 'it changed between the screen and the press');
	pg_assert_same('changed', pg_page_bundle_carried_step('', $facts, true), 'no state sent');
	pg_assert_same('gone', pg_page_bundle_carried_step($facts['seen'], null, true), 'not on the site any more');
	pg_assert_same('same', pg_page_bundle_carried_step($facts['seen'], $facts, false), 'a second press writes nothing');
}

function test_page_bundle_changes_name_who_and_what()
{
	$row = function ($no, $user, $hash, $settings = array()) {
		return array('revision_no' => $no, 'created_at' => 1000 + $no, 'user' => $user, 'tree_hash' => $hash,
			'settings' => $settings + array('page_title' => 'Home', 'page_meta_description' => '', 'noindex' => '0', 'page_name' => 'home'));
	};
	$revisions = array($row(6, 'bora', 'h3', array('page_title' => 'Welcome')), $row(5, 'ayse', 'h3', array('page_name' => 'start')), $row(4, 'ayse', 'h3'), $row(3, 'admin', 'h1'));
	$now = array('created_at' => 2000, 'user' => 'cem', 'tree_hash' => 'h3', 'settings' => array('page_title' => 'Welcome', 'page_meta_description' => '', 'noindex' => '1', 'page_name' => 'home'));

	$changes = pg_page_bundle_changes_list($revisions, $now, 3);

	pg_assert_same(array(0, 6, 4), array_column($changes, 'revision_no'), 'newest first, without a revision that changed only the name');
	pg_assert_same(array('cem', 'bora', 'ayse'), array_column($changes, 'user'), 'who');
	pg_assert_same(array(array('page_noindex'), array('page_title'), array('layout')), array_column($changes, 'parts'), 'what');
	pg_assert_same(array(), pg_page_bundle_changes_list(array(), $now, 0), 'a page with no revision names nobody');
}

function test_page_bundle_time_was_held()
{
	$held = array('status' => 'open', 'publish_at' => 0, 'failed_page_id' => 0, 'failed_reason' => '"home" was published again');

	pg_assert_true(pg_page_bundle_time_was_held($held), 'the job gave the time up');
	pg_assert_true(!pg_page_bundle_time_was_held(array('failed_page_id' => 4) + $held), 'a failed write is not a held time');
	pg_assert_true(!pg_page_bundle_time_was_held(array('status' => 'scheduled', 'publish_at' => 9) + $held), 'a time still to come');
	pg_assert_contains(lang('Its publish time has passed: set a new one in Bundle settings, or publish it by hand.'),
		pg_page_bundle_carried_text(array('name' => 'home', 'left' => 0, 'held' => true), $held, ''), 'a new time is asked for');
	pg_assert_contains('9:00', pg_page_bundle_carried_text(array('name' => 'home', 'left' => 0, 'held' => false), array('status' => 'scheduled'), '9:00'), 'a planned bundle says its time');
}

function test_page_bundle_again_items_and_found()
{
	$items = array(
		array('id' => 1, 'status' => 'reverted', 'draft_page_id' => 11, 'live_page_id' => 3),
		array('id' => 2, 'status' => 'reverted', 'draft_page_id' => 12, 'live_page_id' => 0),
		array('id' => 3, 'status' => 'kept', 'draft_page_id' => 13, 'live_page_id' => 5),
		array('id' => 4, 'status' => 'left_out', 'draft_page_id' => 14, 'live_page_id' => 6),
		array('id' => 5, 'status' => 'waiting', 'draft_page_id' => 15, 'live_page_id' => 0),
	);
	$again = pg_page_bundle_again_items($items);
	pg_assert_same(array(1, 2, 5), array_column($again, 'id'), 'what came back and what was never written');

	$row = function ($bundle, $draft, $live) {
		return array('bundle_id' => $bundle, 'draft_page_id' => $draft, 'live_page_id' => $live);
	};
	pg_assert_same(0, pg_page_bundle_again_found($again, array()), 'not tried yet');
	pg_assert_same(0, pg_page_bundle_again_found($again, array($row(8, 11, 0), $row(8, 12, 0))), 'drafts added to a bundle by hand are no second try');
	pg_assert_same(9, pg_page_bundle_again_found($again, array($row(8, 12, 0), $row(9, 11, 3), $row(12, 11, 3))), 'the first bundle whose draft stands for the same page');

	$new = array($items[1], $items[4]);
	pg_assert_same(0, pg_page_bundle_again_found($new, array($row(8, 12, 0))), 'one new page added by hand');
	pg_assert_same(9, pg_page_bundle_again_found($new, array($row(9, 12, 0), $row(9, 15, 0))), 'all of the new pages');
}

function test_page_bundle_again_name_counts_on()
{
	pg_assert_same('Spring (2)', pg_page_bundle_again_name('Spring'));
	pg_assert_same('Spring (3)', pg_page_bundle_again_name('Spring (2)'));
	pg_assert_same('Spring (1) (2)', pg_page_bundle_again_name('Spring (1)'));
	pg_assert_same(100, mb_strlen(pg_page_bundle_again_name(str_repeat('ş', 100)), 'UTF-8'), 'a long name is cut');
	pg_assert_true(pg_page_bundle_clean_name(pg_page_bundle_again_name(str_repeat('ş', 100))) !== '', 'and is still a name');
}

function test_page_bundle_carried_times_and_words()
{
	$history = array(
		array('at' => 50, 'user' => 'a', 'action' => 'carried_over', 'page' => 'home', 'item' => 4, 'bundle' => ''),
		array('at' => 30, 'user' => 'a', 'action' => 'carried_over', 'page' => 'home', 'item' => 4, 'bundle' => ''),
		array('at' => 20, 'user' => 'a', 'action' => 'try_again', 'page' => '', 'item' => 0, 'bundle' => 'Spring (2)'),
	);
	pg_assert_same(array(4 => 50), pg_page_bundle_carried_times($history), 'the last answer counts');
	pg_assert_contains('home', pg_page_bundle_history_text($history[0]));
	pg_assert_contains('Spring (2)', pg_page_bundle_history_text($history[2]));
	pg_assert_same('', pg_page_bundle_history_text(array('action' => 'other') + $history[0]), 'an unknown line is not shown');
}

function test_page_bundle_changed_row_posts_the_state_it_shows()
{
	$item = array('id' => 4, 'live_name' => 'home');
	$html = pg_page_bundle_screen_changes($item, array('seen' => 'abc123', 'base_no' => 2, 'changes' => array(
		array('revision_no' => 3, 'at' => time() - 60, 'user' => '<b>ayse', 'parts' => array('layout')))), 'edit_system_style.php?id=1&page=3');

	pg_assert_contains('name="seen[4]" value="abc123"', $html, 'the state the person saw');
	pg_assert_contains('&lt;b&gt;ayse', $html, 'who, escaped');
	pg_assert_contains('compare=2', $html, 'a way to see it');
	pg_assert_true(strpos(pg_page_bundle_screen_changes($item, array('seen' => 'abc123', 'base_no' => 2, 'changes' => array(
		array('revision_no' => 3, 'at' => time(), 'user' => 'ayse', 'parts' => array('page_title')))), 'edit_system_style.php?id=1&page=3'), 'compare=') === false, 'the comparison shows no title, so the page is opened');
	pg_assert_contains('form="page_bundle_carried"', $html, 'no form inside the table');
	pg_assert_true(strpos(pg_page_bundle_screen_changes($item, array('seen' => '', 'base_no' => 0, 'changes' => array()), ''), '<button') === false, 'a page that left the site takes no answer');
}

function test_page_bundle_take_back_keeps_the_state_and_restores_the_drafts()
{
	require_once(__DIR__ . '/helpers/source_reader.php');

	$undo = pg_test_function_source('pg_page_bundle_undo_item');
	pg_assert_contains("SET status = 'reverted', live_state = ?", $undo, '"changed since" counts from the page after the take-back');

	$take_back = pg_test_function_source('pg_page_bundle_take_back_locked');
	pg_assert_true(strpos($take_back, "pg_page_bundle_move(\$bundle, 'reverted'") < strpos($take_back, 'pg_page_bundle_restore_drafts('), 'the drafts return once the bundle is taken back');

	$again = pg_test_function_source('pg_page_bundle_try_again_locked');
	pg_assert_true(strpos($again, 'pg_page_bundle_again_check(') < strpos($again, 'pg_page_bundle_create('), 'checked under the lock before a bundle is made');
	pg_assert_contains('pg_page_bundle_user_may(', pg_test_function_source('pg_page_bundle_again_check'), 'who may publish may try again');
}
