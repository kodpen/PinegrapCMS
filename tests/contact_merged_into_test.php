<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for finding the contact a merged contact became
 * (includes/fn/contact_merged_into.php), and for a subscription link pressed
 * after the merge (confirm_subscription.php).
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_merged_into.php');

function test_contact_merged_into_reads_the_merge_line()
{
	$lines = array(
		array('entity_id' => '30', 'after_json' => '{"merged_ids":"1012,7"}'),
		array('entity_id' => '40', 'after_json' => '{"company":"101","merged_ids":"9,101"}'),
	);

	pg_assert_same(40, pg_contact_merged_into_pick(101, $lines), 'whole ids only: 1012 is another contact');
	pg_assert_same(0, pg_contact_merged_into_pick(5, $lines), 'not merged there');
	pg_assert_same(0, pg_contact_merged_into_pick(9, array(array('entity_id' => '40', 'after_json' => 'not json'))), 'an unreadable line');
}

function test_contact_merged_into_follows_a_second_merge()
{
	$next = array(101 => 40, 40 => 77, 8 => 9, 9 => 8, 5 => 6);
	$step = function ($id) use ($next) {
		return $next[$id] ?? 0;
	};
	$there = function ($id) {
		return $id === 77;
	};

	pg_assert_same(77, pg_contact_merged_into_follow(101, $step, $there), 'the contact that stayed was merged as well');
	pg_assert_same(77, pg_contact_merged_into_follow(77, $step, $there), 'a contact that is there is itself');
	pg_assert_same(0, pg_contact_merged_into_follow(5, $step, $there), 'the contact that stayed was deleted');
	pg_assert_same(0, pg_contact_merged_into_follow(8, $step, $there), 'a circle ends');
	pg_assert_same(0, pg_contact_merged_into_follow(0, $step, $there), 'no contact');
}

// The signature stays the one of the link: only the contact written to
// follows the merge, and its address must be the signed one.
function test_confirm_subscription_follows_a_merge()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/confirm_subscription.php');

	pg_assert_contains('$pg_fs_contact_id = pg_contact_merged_into($pg_fs_link[\'c\']);', $source, 'the contact that stayed');
	pg_assert_contains('pg_fs_contact_email($pg_fs_contact_id)', $source, 'its address is checked');
	pg_assert_contains('pg_fs_token($pg_fs_link[\'c\'], $pg_fs_link[\'g\'], $pg_fs_email', $source, 'against the signature of the link');
	pg_assert_contains('pg_fs_confirm($pg_fs_contact_id, $pg_fs_link[\'g\'], $pg_fs_email)', $source, 'and it is subscribed');
	pg_assert_same(false, strpos($source, 'pg_fs_confirm($pg_fs_link[\'c\']'), 'never the contact that is gone');
}
