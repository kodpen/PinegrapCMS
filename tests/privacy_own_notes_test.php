<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * An erased account's Workspace profile and own notes: which notes are its
 * own, that every table kept for a person's notes and profile is reached,
 * and what the export says of a note.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_own_notes.php');

function test_privacy_own_notes_where_takes_only_what_nobody_else_reads()
{
	pg_assert_same('', pg_privacy_own_notes_where(array()), 'no account, no note');
	pg_assert_same('', pg_privacy_own_notes_where(array(0, 'x', -3)), 'not an account');

	$where = pg_privacy_own_notes_where(array('7', 7, '9 OR 1=1'));

	pg_assert_contains('ws_notes.user_id IN (7,9)', $where, 'the accounts, as numbers');
	pg_assert_true(strpos($where, 'OR 1=1') === false, 'numbers only');
	pg_assert_contains('ws_notes.owner_channel_id = 0', $where, 'a channel\'s note stays');
	pg_assert_contains('ws_note_shares s', $where, 'a shared note stays');
	pg_assert_contains('s.user_id NOT IN (7,9)', $where, 'the person\'s two accounts are one reader');
	pg_assert_contains('FROM user u WHERE u.user_id = s.user_id', $where, 'a reader who is gone is no reader');
	pg_assert_contains('FROM ws_channels c WHERE c.id = s.channel_id', $where, 'a channel that is gone is no reader');

	pg_assert_true(strpos(pg_privacy_own_notes_where(array(7), false), 'owner_channel_id') === false, 'a site without the column');
}

// Every table that holds a person's Workspace profile, notes or plans by
// their account is reached by the erasure, so a new one fails here until it
// is.
function test_privacy_own_notes_every_table_of_the_kind_is_reached()
{
	$schema = file_get_contents(PG_FUNCTIONS_DIR . '/includes/install/baseline.sql');
	preg_match_all('/CREATE TABLE (?:IF NOT EXISTS )?`(ws_(?:note|profile|personal)\w*)` \((.*?)\n\)/s', $schema, $found, PREG_SET_ORDER);

	$reached = array_keys(pg_privacy_erase_tables());
	$code = pg_test_function_source('pg_privacy_own_notes_erase')
		. pg_test_function_source('_pg_privacy_own_notes_leftovers')
		. file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/personal_plans.php');
	$seen = array();

	foreach ($found as $table) {
		if (preg_match('/^\s*`user_id` /m', $table[2])) {
			$seen[] = $table[1];
			pg_assert_true(in_array($table[1], $reached, true) || (preg_match('/DELETE FROM ' . $table[1] . '\b|\'' . $table[1] . '\'/', $code) === 1), $table[1] . ' is reached by the erasure');
		}
	}

	foreach (array('ws_profiles', 'ws_notes', 'ws_note_locks', 'ws_note_groups', 'ws_note_places', 'ws_note_sources', 'ws_personal_plans') as $table) {
		pg_assert_true(in_array($table, $seen, true), $table . ' is read from the schema');
	}
}

// The erasure, its dry run and the export ask one condition.
function test_privacy_own_notes_one_condition()
{
	pg_assert_contains('_pg_privacy_own_notes_here(', pg_test_function_source('pg_privacy_own_notes_erase'), 'the erasure and the dry run');
	pg_assert_contains('_pg_privacy_own_notes_here(', pg_test_function_source('pg_privacy_own_notes_export'), 'the export');
	pg_assert_contains('pg_privacy_own_notes_export(', file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/privacy_export.php'), 'the export asks for the notes');
	pg_assert_true(strpos(pg_test_function_source('pg_privacy_own_notes_export'), 'title') === false, 'the title is not read');
	pg_assert_true(strpos(pg_test_function_source('pg_privacy_own_notes_export'), 'body') === false, 'nor the text');
}

// What is found through the note goes before the note's own row.
function test_privacy_own_notes_the_row_goes_last()
{
	$code = pg_test_function_source('pg_privacy_own_notes_erase');
	$row = strpos($code, 'ws_note_delete_rows(');

	pg_assert_true($row !== false, 'the row goes');

	foreach (array("UPDATE ws_notes SET body = ''", 'DELETE FROM ws_note_versions', "ws_blocks_index('note'", 'UPDATE ws_ai_requests', '_pg_privacy_own_note_files_delete(') as $before) {
		$at = strpos($code, $before);
		pg_assert_true(($at !== false) && ($at < $row), $before . ' stands before it');
	}
}

// An export holding own notes says why they come without title and text.
function test_privacy_own_notes_line()
{
	pg_assert_same('', pg_privacy_own_notes_line(array(array('record' => 'channel', 'id' => 3))), 'no own note, no line');
	pg_assert_true(pg_privacy_own_notes_line(array(array('record' => 'note', 'id' => 3))) !== '', 'a note brings the line');

	$document = pg_privacy_export_document(array(), array('workspace' => array('rows' => array(array('record' => 'note', 'id' => 3, 'files' => 2)))), array('time' => 1));

	pg_assert_true(!empty($document['own_notes']), 'the JSON file carries it');
	pg_assert_contains(h($document['own_notes']), pg_privacy_export_summary_html($document), 'the PDF summary too');
	pg_assert_true(!isset(pg_privacy_export_document(array(), array(), array('time' => 1))['own_notes']), 'and not without a note');
}

// A folder that stays for a file in use no longer carries the note's title.
function test_privacy_own_notes_folder_that_stays_is_renamed()
{
	pg_assert_contains('(12)', pg_privacy_own_note_folder_name('12'), 'told from another by its number');
	pg_assert_true(pg_privacy_own_note_folder_name(12) !== pg_privacy_own_note_folder_name(13));
	pg_assert_contains('UPDATE folder SET folder_name', pg_test_function_source('_pg_privacy_own_note_files_delete'));
}
