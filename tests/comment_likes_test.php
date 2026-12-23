<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a member's like of a comment (includes/fn/comment_likes.php):
 * who may like which comment (pg_comment_like_refusal()), the switch a
 * comments widget stores, the answer the door gives a script, the count's
 * text, and the 2026.11.0 step that adds the table and the count column.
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

function comment_likes_test_facts($change = array())
{
	return array_merge(array(
		'user_id' => 7,
		'comment' => array('id' => '12', 'page_id' => '3', 'published' => '1', 'created_user_id' => '9'),
		'likes_on' => true,
		'may_read' => true,
	), $change);
}

function test_comment_likes_a_member_may_like_another_members_published_comment()
{
	pg_assert_same('', pg_comment_like_refusal(comment_likes_test_facts()), 'signed in, page readable, switch on');
	pg_assert_same('', pg_comment_like_refusal(comment_likes_test_facts(array('comment' => array('id' => 12, 'page_id' => 3, 'published' => 1, 'created_user_id' => 0)))), 'a comment without an account');
}

function test_comment_likes_a_visitor_who_is_not_signed_in_is_sent_to_sign_in()
{
	pg_assert_same('sign_in', pg_comment_like_refusal(comment_likes_test_facts(array('user_id' => 0))), 'no account');
	pg_assert_same('sign_in', pg_comment_like_refusal(comment_likes_test_facts(array('user_id' => '7'))), 'an id that is not an int');
	pg_assert_same('sign_in', pg_comment_like_refusal(comment_likes_test_facts(array('user_id' => 0, 'comment' => null))), 'asked before the comment');
}

function test_comment_likes_a_missing_comment_or_a_form_reply_is_not_found()
{
	pg_assert_same('not_found', pg_comment_like_refusal(comment_likes_test_facts(array('comment' => null))), 'no row');
	pg_assert_same('not_found', pg_comment_like_refusal(comment_likes_test_facts(array('comment' => array('id' => 12, 'page_id' => 0, 'published' => 1, 'created_user_id' => 9)))), 'a panel reply to a submission sits on no page');
	pg_assert_same('not_found', pg_comment_like_refusal(comment_likes_test_facts(array('comment' => array('id' => 0, 'page_id' => 3, 'published' => 1, 'created_user_id' => 9)))), 'no id');
	pg_assert_same('not_found', pg_comment_like_refusal('nothing'), 'facts that are not an array');
}

function test_comment_likes_a_page_the_member_may_not_read_hides_the_comment()
{
	pg_assert_same('not_found', pg_comment_like_refusal(comment_likes_test_facts(array('may_read' => false))), 'same answer as a missing comment');
	pg_assert_same('not_found', pg_comment_like_refusal(comment_likes_test_facts(array('may_read' => false, 'likes_on' => false))), 'before the switch');
	pg_assert_same('not_found', pg_comment_like_refusal(comment_likes_test_facts(array('may_read' => false, 'comment' => array('id' => 12, 'page_id' => 3, 'published' => 0, 'created_user_id' => 9)))), 'before the published state');
}

function test_comment_likes_a_page_without_the_switch_takes_no_like()
{
	pg_assert_same('off', pg_comment_like_refusal(comment_likes_test_facts(array('likes_on' => false))), 'switch off, classic block');
	pg_assert_same('off', pg_comment_like_refusal(comment_likes_test_facts(array('likes_on' => 1))), 'only true turns it on');
}

function test_comment_likes_a_comment_waiting_for_approval_takes_no_like()
{
	pg_assert_same('not_published', pg_comment_like_refusal(comment_likes_test_facts(array('comment' => array('id' => 12, 'page_id' => 3, 'published' => '0', 'created_user_id' => 9)))), 'pending or scheduled');
}

function test_comment_likes_a_member_never_likes_their_own_comment()
{
	pg_assert_same('own', pg_comment_like_refusal(comment_likes_test_facts(array('comment' => array('id' => 12, 'page_id' => 3, 'published' => 1, 'created_user_id' => '7')))), 'the writer');
}

function test_comment_likes_the_switch_is_read_from_the_widget_row()
{
	pg_assert_true(pg_comment_likes_switch(array('regionType' => 'comments', 'likes' => true, 'time' => 'date', 'own_edit' => false)), 'true');
	pg_assert_true(pg_comment_likes_switch(array('regionType' => 'comments', 'likes' => '1')), 'stored as text');
	pg_assert_false(pg_comment_likes_switch(array('regionType' => 'comments')), 'a widget stored before the switch draws as today');
	pg_assert_false(pg_comment_likes_switch(array('regionType' => 'comments', 'likes' => false, 'time' => 'date', 'own_edit' => false)), 'off');
	pg_assert_false(pg_comment_likes_switch(array('regionType' => 'comments', 'likes' => 'yes')), 'anything else');
	pg_assert_false(pg_comment_likes_switch(null), 'no config');
}

function test_comment_likes_a_page_is_on_only_when_every_thread_widget_it_draws_has_the_switch()
{
	$on = array('regionType' => 'comments', 'likes' => true, 'time' => 'date');
	$off = array('regionType' => 'comments');

	pg_assert_true(pg_comment_likes_page_decision(array($on), 0, 'standard'), 'one widget, switch on');
	pg_assert_false(pg_comment_likes_page_decision(array($off), 0, 'standard'), 'switch off');
	pg_assert_false(pg_comment_likes_page_decision(array($on, $off), 0, 'standard'), 'two widgets, one off');
	pg_assert_false(pg_comment_likes_page_decision(array(), 0, 'standard'), 'no widget');
	pg_assert_false(pg_comment_likes_page_decision(array($on), 1, 'standard'), 'a classic block beside it');
	pg_assert_false(pg_comment_likes_page_decision(array($on), 0, 'form item view'), 'a page the classic block draws');
	pg_assert_true(pg_comment_likes_page_decision(array($on, array('regionType' => 'comments', 'mode' => 'recent')), 0, 'standard'), 'a list of recent comments is no thread');
	pg_assert_true(pg_comment_likes_page_decision(array($on, array('regionType' => 'comments', 'shows' => 'questions')), 0, 'catalog detail'), 'nor a product question widget');
}

function test_comment_likes_the_door_reads_like_or_unlike()
{
	pg_assert_same('like', pg_comment_like_action('like'), 'like');
	pg_assert_same('unlike', pg_comment_like_action('unlike'), 'unlike');
	pg_assert_same('', pg_comment_like_action('LIKE'), 'case kept');
	pg_assert_same('', pg_comment_like_action(array('like')), 'an array');
	pg_assert_same('', pg_comment_like_action(null), 'nothing');
}

function test_comment_likes_the_count_is_text()
{
	pg_assert_same('0', pg_comment_like_count_text(0), 'none');
	pg_assert_same('3', pg_comment_like_count_text('3'), 'from the row');
	pg_assert_same('0', pg_comment_like_count_text(-2), 'never below zero');
	pg_assert_same('0', pg_comment_like_count_text(null), 'no row');
}

function test_comment_likes_the_comment_id_is_a_positive_int()
{
	pg_assert_same(12, pg_comment_like_comment_id('12'), 'text');
	pg_assert_same(12, pg_comment_like_comment_id(12), 'int');
	pg_assert_same(0, pg_comment_like_comment_id('12abc'), 'not only digits');
	pg_assert_same(0, pg_comment_like_comment_id('-3'), 'negative');
	pg_assert_same(0, pg_comment_like_comment_id(array(12)), 'an array');
}

function comment_likes_test_source($relative)
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $relative);
}

function comment_likes_test_step()
{
	$source = comment_likes_test_source('includes/migrations/2026.11.0.php');

	if (!preg_match('/^function upgrade_2026_11_0_comment_likes\(\) \{\n(.*?)\n\}\n/ms', $source . "\n", $match)) {
		return '';
	}

	return $match[1];
}

function test_comment_likes_schema_step_is_called_once_under_a_label_of_its_own()
{
	$source = comment_likes_test_source('includes/migrations/2026.11.0.php');

	pg_assert_same(1, substr_count($source, "\tupgrade_2026_11_0_comment_likes();           // 11.0.330\n"), 'called once from upgrade_to_2026_11_0()');

	preg_match('/function upgrade_to_2026_11_0\(\) \{(.*?)\n\}\n/s', $source, $entry);
	preg_match_all('#// (11\.0\.\d+)\n#', isset($entry[1]) ? $entry[1] : '', $labels);

	pg_assert_same(1, count(array_keys($labels[1], '11.0.330', true)), 'no other step carries 11.0.330');
}

function test_comment_likes_schema_step_adds_the_table_and_the_count_through_the_helpers()
{
	$step = comment_likes_test_step();

	pg_assert_true($step !== '', 'the step function is found');
	pg_assert_contains("install_create_table('comment_likes', \"CREATE TABLE comment_likes (", $step, 'the table, guarded');
	pg_assert_contains('PRIMARY KEY (comment_id, user_id),', $step, 'one like a member and comment');
	pg_assert_contains('KEY idx_user (user_id, created_timestamp)', $step, "an account's likes");
	pg_assert_contains(') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci', $step, 'InnoDB, the site character set');
	pg_assert_contains("'like_count' => \"INT UNSIGNED NOT NULL DEFAULT 0\",", $step, 'the count, 0 for every comment');
	pg_assert_contains("if (!install_add_columns_instant('comments', \$columns)) {", $step, 'in place first');
	pg_assert_contains("install_add_column('comments', \$column, \$definition);", $step, 'copied where the server cannot');
	pg_assert_contains('if (install_pass_spent() && !install_column_exists(\'comments\', $column)) {', $step, 'the copy waits for a pass with budget');
	pg_assert_true(stripos($step, 'ALTER TABLE') === false, 'no ALTER of its own');
	pg_assert_true(strpos($step, 'db(') === false, 'no raw statement');
	pg_assert_true(preg_match("/install_note\\('[^']+'\\);\\s*\$/", $step) === 1, 'ends with a note for the operator');
}

function test_comment_likes_the_table_is_one_of_the_software_tables()
{
	pg_assert_contains("\t\t'comment_likes',\n", comment_likes_test_source('install/index.php'), 'get_tables() lists it');
}

// Every statement that deletes comments takes their likes first or with
// them, so no like names a comment that is gone.
function test_comment_likes_every_comment_delete_takes_the_likes()
{
	$files = array(
		'edit_comment.php' => 'pg_comment_likes_forget_ids(',
		'includes/fn/comment_delete.php' => 'pg_comment_likes_forget_ids(array($id))',
		'edit_page.php' => 'pg_comment_likes_forget_comments("page_id = ?"',
		'edit_pages.php' => 'pg_comment_likes_forget_comments("page_id = ?"',
		'includes/explorer/recycle_bin.php' => 'pg_comment_likes_forget_comments("page_id = ?"',
		'includes/api/resources/comments.php' => 'pg_comment_likes_forget_ids(array($id));',
		'includes/workspace/assist_upkeep.php' => 'pg_comment_likes_forget_ids(array(',
		'includes/fn/activitypub_moderation.php' => 'pg_comment_likes_forget_ids($ids);',
		'includes/import/write_comment.php' => 'pg_comment_likes_forget_ids(array($comment_id));',
		'includes/fn/comments.php' => 'pg_comment_likes_forget_comments($thread, $id)',
		'includes/fn/comment_own.php' => 'pg_comment_likes_forget_ids(array((int) $id))',
	);

	foreach ($files as $file => $call) {
		$source = comment_likes_test_source($file);
		pg_assert_same(substr_count($source, 'DELETE FROM comments WHERE'), substr_count($source, $call), $file);
	}

	$questions = comment_likes_test_source('includes/fn/product_questions.php');
	pg_assert_same(2, substr_count($questions, 'DELETE FROM comments WHERE'), 'the two answer deletes');
	pg_assert_contains("pg_comment_likes_forget_comments(\"(answer_of = ?) AND (kind = 'answer')\", \$params)", $questions, 'the answers of a question');
	pg_assert_contains("pg_comment_likes_forget_ids(array((int) \$answer['id']))", $questions, 'one answer');
}

function test_comment_likes_an_account_takes_its_likes_with_it()
{
	pg_assert_contains('pg_comment_likes_forget_user($user_id);', pg_test_function_source('pg_user_delete'), 'deleting the account');
	pg_assert_contains('pg_comment_likes_forget_user($user_id);', pg_test_function_source('_pg_privacy_erase_apply_comment_likes'), 'erasing the person');

	$forget = pg_test_function_source('pg_comment_likes_forget_user');
	pg_assert_true(strpos($forget, 'UPDATE comments') < strpos($forget, 'DELETE FROM comment_likes'), 'the counts are lowered while the rows still name the comments');
	pg_assert_contains('IF(comments.like_count > 0, comments.like_count - 1, 0)', $forget, 'never below 0');
}

function test_comment_likes_are_part_of_the_data_export_and_the_erasure()
{
	pg_assert_contains("\$sections['comment_likes'] = _pg_privacy_export_select(", comment_likes_test_source('includes/fn/privacy_export.php'), 'the export');
	pg_assert_contains("'comment_likes'                => array('find' => \$user, 'action' => 'delete', 'fields' => array()),", comment_likes_test_source('includes/fn/privacy.php'), 'the erasure');
	pg_assert_contains("'comment_likes' => array('categories' => array('identity')", comment_likes_test_source('includes/fn/privacy_inventory.php'), 'the inventory');
}

function test_comment_likes_a_copied_page_copies_no_like()
{
	$copy = comment_likes_test_source('duplicate_page_f.php');

	pg_assert_true(strpos($copy, 'like_count') === false, 'a copied comment starts at 0');
	pg_assert_true(strpos($copy, 'comment_likes') === false, 'no like rows are copied');
}

function test_comment_likes_the_api_gives_the_count_read_only()
{
	pg_assert_same('integer', api_comment_schema()['like_count'], 'declared');
	pg_assert_contains("'like_count'      => max(0, (int)(\$row['like_count'] ?? 0)),", pg_test_function_source('api_comment_present'), 'from the row, never below 0');
	pg_assert_contains("(pg_comment_likes_ready() ? 'comments.like_count,' : '0 AS like_count,')", pg_test_function_source('api_comment_select'), '0 before the column');

	$write = comment_likes_test_source('includes/api/resources/comments.php');
	pg_assert_true(preg_match('/like_count\s*=/', $write) !== 1, 'never written by the API');
}

function test_comment_likes_the_door_checks_the_token_and_the_rule_before_writing()
{
	$door = comment_likes_test_source('comment_like.php');

	$token = strpos($door, 'hash_equals($session_token, $post_token)');
	$rule = strpos($door, '$refusal = pg_comment_like_refusal($facts);');
	$rate = strpos($door, 'pg_comment_like_throttled(');
	$write = strpos($door, 'pg_comment_like_set(');

	pg_assert_true(($token !== false) && ($rule !== false) && ($rate !== false) && ($write !== false), 'all four are there');
	pg_assert_true(($token < $rule) && ($rule < $rate) && ($rate < $write), 'token, rule, limit, then the write');
	pg_assert_contains("header('Allow: POST');", $door, 'POST only');
	preg_match_all('/\$_POST\[\'(\w+)\'\]/', $door, $posted);
	pg_assert_same(array('action', 'comment_id', 'send_to', 'token'), array_values(array_unique(array_merge(array(), (function ($names) { sort($names); return $names; })($posted[1])))), 'the count is never taken from the request');
}
