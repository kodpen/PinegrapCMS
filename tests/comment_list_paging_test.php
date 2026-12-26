<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Comments list as the list table driver reads it
 * (includes/fn/comment_list.php): the gate, the condition with the filters
 * and the user's folders, the sort, the search, a batch's own query and the
 * selection Delete Selected reads.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/forms/comment_form.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_table.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/comment_list_edit.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/comment_list.php');

function test_comment_list_paging_is_a_server_list_with_the_screens_gate()
{
	$definition = pg_list_table_definition('view_comments');

	pg_assert_same('includes/fn/comment_list.php', $definition['file'], 'the rows action finds the list');
	pg_assert_same('pg_comment_list_source', $definition['source'], 'and its source');
	pg_assert_false(in_array('view_comments', pg_list_table_printed_lists(), true), 'it is not printed whole any more');

	foreach (array(array(), array('role' => 0), array('role' => 'x', 'id' => 1), array('role' => 4, 'id' => 1)) as $user) {
		pg_assert_same(null, pg_comment_list_source($user, array()), 'no rows');
	}

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/comment_list.php');
	pg_assert_contains("((int) \$user['role'] === 3) && !no_acl_check(\$user['id'])", $source, 'a user without a folder to edit is refused, on every batch');
	pg_assert_contains("check_edit_access(\$comment['page_folder']) == true", $source, 'and each row\'s folder is asked again');
}

function test_comment_list_paging_filters()
{
	pg_assert_same(array('verified' => 'yes', 'questions' => 'unanswered'), pg_comment_list_filters(array('verified' => 'yes', 'questions' => 'unanswered'), true, true));
	pg_assert_same(array('verified' => '', 'questions' => ''), pg_comment_list_filters(array('verified' => 'yes', 'questions' => 'questions'), false, false), 'a site without the columns has no filter');

	foreach (array(null, 'yes', array(), array('verified' => array('yes'), 'questions' => true), array('verified' => 'x', 'questions' => "1' OR 1")) as $input) {
		pg_assert_same(array('verified' => '', 'questions' => ''), pg_comment_list_filters($input, true, true), 'not a choice of the screen');
	}
}

function test_comment_list_paging_where_holds_the_folders()
{
	$none = array('verified' => '', 'questions' => '');

	pg_assert_same('(' . pg_form_reply_out_sql() . ')', pg_comment_list_where($none, true, null), 'every comment but the replies to a form');
	pg_assert_contains(' AND (page.page_folder IN (4, 9))', pg_comment_list_where($none, true, array('4', 9)), 'the folders a user may edit');
	pg_assert_contains(' AND (1 = 0)', pg_comment_list_where($none, true, array()), 'no folder is no comment, never all');

	$where = pg_comment_list_where(array('verified' => 'no', 'questions' => 'unanswered'), true, array(4));
	pg_assert_contains('(comments.verified_order_id = 0) AND (' . pg_product_question_unanswered_sql() . ') AND (page.page_folder IN (4))', $where, 'the filters narrow it together');
}

// The menu's codes and the headings name the same sorts, over the stored
// value of the whole list.
function test_comment_list_paging_sorts()
{
	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_comments.php');

	foreach (pg_comment_list_sorts() as $key => $sql) {
		pg_assert_true(isset(pg_comment_list_columns(true)[$key]), $key . ' is a column');
		pg_assert_true(preg_match("/\n    '" . $key . "' +=> lang\(/", $screen) === 1, $key . ' is in the sort menu');
		pg_assert_contains('comments.', $sql, $key . ' sorts by its column');
	}

	// The zero date of a NOT NULL column counts as NULL in the condition of
	// the next batch, which then never moved on.
	pg_assert_same('CAST(comments.publish_date_and_time AS CHAR)', pg_comment_list_sorts()['scheduled'], 'the schedule as text');

	foreach (pg_comment_list_columns(true) as $key => $column) {
		$sorts = !isset($column['sortable']) && (($column['kind'] ?? '') !== 'actions');
		pg_assert_same($sorts, isset(pg_comment_list_sorts()[$key]), $key);
	}
}

function test_comment_list_paging_search_reads_the_words_shown()
{
	$search = pg_comment_list_search(true, true, array(12));
	$where = pg_list_search_where(array('ekmek'), $search['columns'], $search['labels'], '');

	foreach (array('comments.name LIKE ?', 'comments.message LIKE ?', 'page.page_name) LIKE ?', 'user.user_username LIKE ?') as $part) {
		pg_assert_contains($part, $where['sql']);
	}

	pg_assert_contains('(comments.verified_order_id > 0) IN (?)', pg_list_search_where(array('Verified'), $search['columns'], $search['labels'], '')['sql'], 'a mark by its words');
	pg_assert_contains('(page.page_folder IN (12)) IN (?)', pg_list_search_where(array('Recycle'), $search['columns'], $search['labels'], '')['sql'], 'the Recycle Bin badge');

	$old = pg_comment_list_search(false, false, array());
	pg_assert_same(2, count($old['labels']), 'nothing of the columns a site does not have');
}

// A batch reads its own comments and counts their answers alone.
function test_comment_list_paging_reads_a_batch()
{
	$sql = preg_replace('/\s+/', ' ', pg_comment_list_sql('', array('7', 9), true, true));

	pg_assert_contains('(comments.id IN (7, 9))', $sql, 'the ids of the batch');
	pg_assert_contains('(answers.answer_of IN (7, 9))', $sql, 'and the answers to them');
	pg_assert_true(strpos($sql, 'answer_of > 0') === false, 'not every answer');
	pg_assert_contains('(comments.id IN (NULL))', pg_comment_list_sql('', array(), true, true), 'no id is no comment, never all');
	pg_assert_same(array(), pg_comment_list_rows(array(), array(), array(), true, true), 'an empty batch asks nothing');
}

// Select all goes by the list's condition and the highest id counted, so the
// rows not read yet are in it and a comment written, or imported with an old
// day, since then is not.
function test_comment_list_paging_select_all()
{
	$source = pg_list_table_source(array(
		'list' => 'view_comments',
		'columns' => array('name' => array('heading' => 'Name', 'sort' => 'comments.name')),
		'from' => 'comments',
		'where' => pg_comment_list_where(array('verified' => 'no', 'questions' => ''), true, array(4)),
		'id' => 'comments.id',
	));
	$selection = pg_list_table_selection_parse(array('condition' => array('search' => '', 'params' => array('verified' => 'no')), 'except' => array(3), 'as_of' => 100, 'up_to' => 50), 200);
	$where = pg_list_table_selection_where($source, $selection);

	pg_assert_same('comments.id NOT IN (?) AND (comments.id <= ?)', $where['sql']);
	pg_assert_same(array(3, 50), $where['params']);

	$list = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/comment_list.php');
	pg_assert_same(false, strpos($list, "'created' =>"), 'the day a comment was written does not say when it came');
	pg_assert_contains("(\$selection['mode'] === 'condition') ? \$selection['params'] : array()", $list, 'the whole list carries its filters');

	$delete = (string) file_get_contents(PG_FUNCTIONS_DIR . '/delete_comments.php');
	pg_assert_contains("pg_comment_list_selected_ids(\$user, \$_POST['selection'] ?? '')", $delete);
	pg_assert_contains('$comment_ids === null', $delete, 'more than one action takes is refused, not cut');
	pg_assert_same(array(), pg_comment_list_selected_ids(array('role' => 0, 'id' => 1), 'x'), 'no selection, no comment');
}
