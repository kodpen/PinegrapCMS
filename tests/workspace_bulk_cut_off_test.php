<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A bulk change whose request died while a record was being written
 * (ws_bulk_cut_off_told(), includes/workspace/bulk.php): the record is
 * counted and named once the change goes on, not left out unsaid.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bulk.php');

function test_bulk_cut_off_is_counted_and_named()
{
	$state = array('pos' => 3, 'done' => 2, 'skipped' => 0, 'failed' => 0, 'errors' => array(), 'writing' => '#76');
	$told = ws_bulk_cut_off_told($state);

	pg_assert_same(1, $told['failed']);
	pg_assert_same(1, count($told['errors']));
	pg_assert_contains('#76', $told['errors'][0]);
	pg_assert_true(!isset($told['writing']));
	pg_assert_same($told, ws_bulk_cut_off_told($told), 'counted once');
}

function test_bulk_cut_off_leaves_a_whole_slice_alone()
{
	$state = array('pos' => 3, 'done' => 3, 'skipped' => 0, 'failed' => 0, 'errors' => array());

	pg_assert_same($state, ws_bulk_cut_off_told($state));
}

// The mark goes with each save before a write, and is read as a step begins.
function test_bulk_cut_off_is_marked_before_each_write()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/bulk.php');

	pg_assert_same(2, substr_count($source, "\$state + array('writing' => "));
	pg_assert_same(1, substr_count($source, '$state = ws_bulk_cut_off_told($state);'));
}

// A card of pictures or of e-mail conversations keeps the row it is writing
// by name as well, so a killed run does not leave it out of the count.
function test_bulk_pictures_and_conversations_name_the_row_being_written()
{
	foreach (array('bulk_pictures.php' => "rtrim(\$where, ': ')", 'ai_mail_kinds.php' => "lang('E-mail conversation')") as $file => $name) {
		$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/' . $file);
		pg_assert_contains("ws_bulk_save_state(\$change_id, \$state + array('writing' => " . $name . '))', $source, $file);
	}
}
