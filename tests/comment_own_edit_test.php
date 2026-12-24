<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the writer's own Edit and Delete of a comment
 * (includes/fn/comment_own.php): who may change which comment
 * (pg_comment_own_refusal()), the switch a comments widget stores, the
 * "Edited" mark, the text an edit takes, and the door comment_own.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function comment_own_test_facts($change = array(), $comment = array())
{
	return array_merge(array(
		'user_id' => 7,
		'comment' => array_merge(array('id' => '12', 'page_id' => '3', 'created_user_id' => '7', 'kind' => 'comment'), $comment),
		'may_read' => true,
		'own_on' => true,
		'review' => false,
		'allow_new' => true,
	), $change);
}

function comment_own_test_source($file)
{
	return (string) file_get_contents(dirname(__DIR__) . '/pinegrap/' . $file);
}

function test_comment_own_the_writer_may_change_their_comment()
{
	pg_assert_same('', pg_comment_own_refusal(comment_own_test_facts()), 'signed in, their own, switch on, thread open');
	pg_assert_same('', pg_comment_own_refusal(comment_own_test_facts(array(), array('id' => 12, 'page_id' => 3, 'created_user_id' => 7))), 'numbers as ints');
	pg_assert_same('', pg_comment_own_refusal(comment_own_test_facts(array(), array('kind' => ''))), 'a row read without the kind');
}

function test_comment_own_a_visitor_who_is_not_signed_in_may_not()
{
	pg_assert_same('sign_in', pg_comment_own_refusal(comment_own_test_facts(array('user_id' => 0))), 'no account');
	pg_assert_same('sign_in', pg_comment_own_refusal(comment_own_test_facts(array('user_id' => '7'))), 'an id that is not an int');
	pg_assert_same('sign_in', pg_comment_own_refusal(comment_own_test_facts(array('user_id' => 0, 'comment' => null))), 'asked before the comment');
}

function test_comment_own_a_missing_or_hidden_comment_is_not_found()
{
	pg_assert_same('not_found', pg_comment_own_refusal(comment_own_test_facts(array('comment' => null))), 'no row');
	pg_assert_same('not_found', pg_comment_own_refusal(comment_own_test_facts(array(), array('page_id' => 0))), 'a panel reply sits on no page');
	pg_assert_same('not_found', pg_comment_own_refusal(comment_own_test_facts(array(), array('id' => 0))), 'no id');
	pg_assert_same('not_found', pg_comment_own_refusal(comment_own_test_facts(array('may_read' => false))), 'a page the member may not read');
	pg_assert_same('not_found', pg_comment_own_refusal(comment_own_test_facts(array('may_read' => false, 'own_on' => false))), 'before the switch');
	pg_assert_same('not_found', pg_comment_own_refusal('nothing'), 'facts that are not an array');
}

function test_comment_own_a_page_without_the_switch_takes_no_change()
{
	pg_assert_same('off', pg_comment_own_refusal(comment_own_test_facts(array('own_on' => false))), 'switch off, or the classic block');
	pg_assert_same('off', pg_comment_own_refusal(comment_own_test_facts(array('own_on' => '1'))), 'only true turns it on');
}

function test_comment_own_another_members_comment_is_never_changed()
{
	pg_assert_same('not_own', pg_comment_own_refusal(comment_own_test_facts(array(), array('created_user_id' => '9'))), 'another member wrote it');
	pg_assert_same('not_own', pg_comment_own_refusal(comment_own_test_facts(array(), array('created_user_id' => '0'))), 'written without an account');
	pg_assert_same('not_own', pg_comment_own_refusal(comment_own_test_facts(array(), array('created_user_id' => null))), 'an account deleted since');
	pg_assert_same('not_own', pg_comment_own_refusal(comment_own_test_facts(array('own_on' => true, 'allow_new' => false), array('created_user_id' => '9'))), 'before the closed thread');
}

function test_comment_own_a_review_or_a_question_is_locked()
{
	pg_assert_same('locked', pg_comment_own_refusal(comment_own_test_facts(array('review' => true))), "a product's review");
	pg_assert_same('locked', pg_comment_own_refusal(comment_own_test_facts(array(), array('kind' => 'question'))), 'a question');
	pg_assert_same('locked', pg_comment_own_refusal(comment_own_test_facts(array(), array('kind' => 'answer'))), 'an answer');
	pg_assert_same('locked', pg_comment_own_refusal(comment_own_test_facts(array('review' => true, 'allow_new' => false))), 'before the closed thread');
}

function test_comment_own_a_closed_thread_takes_no_change()
{
	pg_assert_same('closed', pg_comment_own_refusal(comment_own_test_facts(array('allow_new' => false))), 'no longer takes comments');
}

function test_comment_own_the_switch_is_read_from_the_widget_row()
{
	pg_assert_same(false, pg_comment_own_switch(array()), 'a widget stored before the switch');
	pg_assert_same(false, pg_comment_own_switch(array('own_edit' => false)), 'off');
	pg_assert_same(false, pg_comment_own_switch(array('own_edit' => '0')), "'0'");
	pg_assert_same(false, pg_comment_own_switch('own_edit'), 'not an array');
	pg_assert_same(true, pg_comment_own_switch(array('own_edit' => true)), 'true');
	pg_assert_same(true, pg_comment_own_switch(array('own_edit' => '1')), "'1'");
	pg_assert_same(true, pg_comment_own_switch(array('own_edit' => 1)), '1');
	pg_assert_same(false, pg_comments_widget_options(array())['own_edit'], 'the option is off by default');
	pg_assert_same(true, pg_comments_widget_options(array('own_edit' => '1'))['own_edit'], 'and on when stored');
}

function test_comment_own_a_page_is_on_only_when_every_thread_widget_has_the_switch()
{
	$on = array('regionType' => 'comments', 'own_edit' => true);
	$off = array('regionType' => 'comments');

	pg_assert_same(true, pg_comment_likes_page_decision(array($on), 0, 'standard', 'pg_comment_own_switch'), 'one widget, on');
	pg_assert_same(false, pg_comment_likes_page_decision(array($on, $off), 0, 'standard', 'pg_comment_own_switch'), 'a second without it');
	pg_assert_same(false, pg_comment_likes_page_decision(array($on), 1, 'standard', 'pg_comment_own_switch'), 'a classic block beside it');
	pg_assert_same(false, pg_comment_likes_page_decision(array(), 0, 'standard', 'pg_comment_own_switch'), 'no widget');
	pg_assert_same(false, pg_comment_likes_page_decision(array($on), 0, 'standard'), 'the likes switch is another');
}

function test_comment_own_the_edited_mark()
{
	$row = array('user_id' => '7', 'created_timestamp' => '1000', 'last_modified_user_id' => '7', 'last_modified_timestamp' => '1300');

	pg_assert_same(true, pg_comment_own_edited($row), 'the writer changed it later');
	pg_assert_same(false, pg_comment_own_edited(array('last_modified_timestamp' => '1000') + $row), 'written, never changed');
	pg_assert_same(false, pg_comment_own_edited(array('last_modified_user_id' => '1') + $row), 'staff changed it');
	pg_assert_same(false, pg_comment_own_edited(array('user_id' => '0', 'last_modified_user_id' => '0') + $row), 'no account');
	pg_assert_same(false, pg_comment_own_edited(array('user_id' => null) + $row), 'the account is gone');
	pg_assert_same(false, pg_comment_own_edited(array('id' => '3')), 'read without the columns');
	pg_assert_same(false, pg_comment_own_edited('row'), 'not a row');
}

function test_comment_own_the_text_an_edit_takes()
{
	pg_assert_same('New words', pg_comment_own_message("  New words \n"), 'trimmed');
	pg_assert_same("Two\nlines", pg_comment_own_message("Two\r\nlines"), 'line ends as a textarea sends them');
	pg_assert_same('', pg_comment_own_message("   \n "), 'only spaces');
	pg_assert_same('', pg_comment_own_message(array('x')), 'an array');
	pg_assert_same('', pg_comment_own_message(null), 'nothing');
}

function test_comment_own_the_door_reads_edit_or_delete()
{
	pg_assert_same('edit', pg_comment_own_action('edit'), 'edit');
	pg_assert_same('delete', pg_comment_own_action('delete'), 'delete');
	pg_assert_same('', pg_comment_own_action('Delete'), 'case');
	pg_assert_same('', pg_comment_own_action(array('edit')), 'an array');
}

function test_comment_own_the_door_checks_the_token_and_the_rule_before_writing()
{
	$door = comment_own_test_source('comment_own.php');

	$token = strpos($door, 'hash_equals($session_token, $post_token)');
	$rule = strpos($door, '$refusal = pg_comment_own_refusal($facts);');
	$edit = strpos($door, 'pg_comment_own_save(');
	$delete = strpos($door, 'pg_comment_own_delete(');

	pg_assert_true(($token !== false) && ($rule !== false) && ($edit !== false) && ($delete !== false), 'all four are there');
	pg_assert_true(($token < $rule) && ($rule < $edit) && ($rule < $delete), 'token, rule, then the write');
	pg_assert_contains("header('Allow: POST');", $door, 'POST only');
	preg_match_all('/\$_POST\[\'(\w+)\'\]/', $door, $posted);
	$names = array_values(array_unique($posted[1]));
	sort($names);
	pg_assert_same(array('action', 'comment_id', 'message', 'send_to', 'token'), $names, 'the words only: no name, stars, file or parent');
}

function test_comment_own_the_delete_takes_the_likes_the_file_and_the_counters()
{
	$module = comment_own_test_source('includes/fn/comment_own.php');

	pg_assert_same(substr_count($module, 'DELETE FROM comments WHERE'), substr_count($module, 'pg_comment_likes_forget_ids('), 'the likes go with the comment');
	pg_assert_contains('DELETE FROM files WHERE', $module, 'its file, when no other comment shares it');
	pg_assert_contains("pg_notification_delete_for_record('comment_id'", $module, 'its notification');
	pg_assert_contains('pg_comment_refresh_record_info(', $module, "the record's counters");
	pg_assert_contains('AND (created_user_id = ?)', $module, 'only the writer\'s own row is written');
}

function comment_own_test_row_tree()
{
	$link = function ($text, $action) {
		return array('type' => 'content', 'props' => array('contentType' => 'link', 'text' => $text, 'href' => '#', 'cssClass' => '', '_bindings' => array('action' => $action)), 'children' => array());
	};
	$button = function ($text, $action) {
		return array('type' => 'semantic', 'props' => array('tag' => 'button', 'text' => $text, '_bindings' => array('action' => $action)), 'children' => array());
	};

	return array('type' => 'root', 'props' => array(), 'children' => array(
		array('type' => 'semantic', 'props' => array('tag' => 'div'), 'children' => array(
			$link('Edit', 'comment_edit_own'),
			$button('Delete', 'comment_delete_own'),
			array('type' => 'semantic', 'props' => array('tag' => 'span', 'text' => 'Edit span', '_bindings' => array('action' => 'comment_edit_own')), 'children' => array()),
		)),
	));
}

function test_comment_own_the_widget_wires_edit_and_delete_inside_a_comment()
{
	$tree = comment_own_test_row_tree();
	pg_comments_apply_row_bindings($tree, array('own_on' => true));
	$wrap = $tree['children'][0]['children'][0];
	pg_assert_same(array('eo_visible_if' => 'pg_comment_own_ok'), $wrap['props']['_bindings'], 'drawn only on a comment the visitor may change');
	$html = _render_tree_node($tree, 0, 0);
	pg_assert_contains('<a href="^^pg_comment_own_edit_url^^" rel="nofollow" data-pg-comment-edit="^^__comment_id^^" data-pg-comment-own-url="^^pg_comment_own_edit_url^^">Edit</a>', $html, 'the edit link');
	pg_assert_contains('<button type="button" data-pg-comment-delete="^^__comment_id^^" data-pg-comment-own-url="^^pg_comment_own_delete_url^^">Delete</button>', $html, 'the delete button');
	pg_assert_false(strpos($html, 'Edit span'), 'neither a link nor a button');

	$off = comment_own_test_row_tree();
	pg_comments_apply_row_bindings($off, array('own_on' => false));
	$off_html = _render_tree_node($off, 0, 0);
	pg_assert_false(strpos($off_html, '>Edit<') || strpos($off_html, '>Delete<'), 'nothing while the switch is off');

	$thread = comment_own_test_row_tree();
	pg_comments_apply_control_bindings($thread, array('own_on' => true));
	$thread_html = _render_tree_node($thread, 0, 0);
	pg_assert_false(strpos($thread_html, '>Edit<') || strpos($thread_html, '>Delete<'), 'outside a comment they answer none');
}

function test_comment_own_the_form_in_place_of_the_words()
{
	$data = array(
		'action_url' => '/software/comment_own.php',
		'hidden_html' => '<input type="hidden" name="token" value="t">',
		'comment_id' => '12',
		'message' => "Mine </textarea><script>x</script> & ^^__comment_id^^",
		'message_html' => '<p>Mine</p>',
		'cancel_url' => '/blog?a="1"#c-12',
		'comment_url' => '/blog?comment=12#c-12',
		'held' => false,
	);
	$edit = pg_comments_own_form_html('edit', $data);
	pg_assert_contains('<form method="post" action="/software/comment_own.php" class="pg-comment-own-form" data-pg-comment-own-form="12" data-pg-comment-url="/blog?comment=12#c-12">', $edit, 'the form names the comment');
	pg_assert_contains('<input type="hidden" name="token" value="t"><input type="hidden" name="comment_id" value="12"><input type="hidden" name="action" value="edit">', $edit, 'token, id, action');
	pg_assert_contains('>Mine &lt;/textarea&gt;&lt;script&gt;x&lt;/script&gt; &amp; ^^__comment_id^^</textarea>', $edit, 'the words escaped');
	pg_assert_contains('href="/blog?a=&quot;1&quot;#c-12"', $edit, 'Cancel goes back to the comment');
	pg_assert_false(strpos($edit, 'approval'), 'no approval line on a page that publishes at once');
	pg_assert_contains('waits for approval again', pg_comments_own_form_html('edit', array('held' => true) + $data), 'told before saving');

	$delete = pg_comments_own_form_html('delete', $data);
	pg_assert_contains('<input type="hidden" name="action" value="delete">', $delete, 'the delete');
	pg_assert_contains('<div class="mb-2"><p>Mine</p></div><p class="mb-2">Delete this comment?</p>', $delete, 'the words, then the one question');
	pg_assert_false(strpos($delete, 'textarea'), 'no box');
}

function test_comment_own_the_widget_asks_the_rule_for_each_row()
{
	$source = comment_own_test_source('includes/fn/widgets_comments.php');

	pg_assert_contains("\$own_ok = (\$own_user > 0) && (pg_comment_own_refusal(array(", $source, 'the one rule, per row');
	pg_assert_contains("'own' => \$own_ok", $source, 'its answer is the comment_is_mine flag');
	pg_assert_contains("'edited' => pg_comment_own_edited(\$entry['row'])", $source, 'the Edited mark');
	pg_assert_contains("\$read_options['edited'] = true;", $source, 'who changed it last is read');
	pg_assert_contains("&& !\$as['sample']", $source, 'never the sample account of a Preview');
}

function test_comment_own_an_edit_gives_the_bell_its_new_words()
{
	pg_assert_same('Fixed words', pg_comment_own_notification_title('Fixed words'), 'a short comment as it is');
	pg_assert_same(256, mb_strlen(pg_comment_own_notification_title(str_repeat('ğ', 300))), 'cut to the column, by characters');
	pg_assert_same('', pg_comment_own_notification_title(array('x')), 'nothing for a value that is not text');

	$save = pg_test_function_source('pg_comment_own_save');
	pg_assert_contains("UPDATE notifications SET title = ? WHERE (comment_id = ?) AND (action = 'new_comment')", $save, 'the bell line of the comment follows its words');
	pg_assert_contains('pg_comment_own_notification_title($message)', $save, 'cut to the column');
}

function test_comment_own_a_deleted_account_leaves_no_writer_on_its_comments()
{
	// A later account given the same id (MySQL 5.7 hands the highest id out
	// again after a restart) must not become the writer of these comments.
	pg_assert_contains('UPDATE comments SET created_user_id = 0 WHERE created_user_id = ?', pg_test_function_source('pg_user_delete'), 'the account goes from its comments');
}

// A new forum or social site ships with it: under an own comment Reply,
// Share, Edit and Delete, under another's Reply and Share, and the mark on
// one its writer changed; a moderator's own link has another word.
function test_comment_own_the_forum_and_social_templates_draw_it()
{
	require_once(__DIR__ . '/helpers/template_threads.php');

	foreach (array('pinegrap-forum' => 'topic_replies', 'pinegrap-social' => 'post_comments') as $id => $key) {
		$widget = _tpl_threads_tpl($id)['widgets'][$key];
		pg_assert_true(pg_comment_own_switch($widget['config']), $id . ': the switch is on');

		$draw = function ($who, $own_id) use ($widget) {
			$data = _tpl_threads_data($widget['config'], $who);
			$data['controls']['own_on'] = true;
			foreach ($data['rows'] as $i => $row) {
				$own = ($row['id'] === $own_id);
				$data['rows'][$i]['own_ok'] = $own;
				$data['rows'][$i]['flags']['comment_is_mine'] = $own;
				$data['rows'][$i]['flags']['comment_is_edited'] = $own;
				$data['rows'][$i]['values'] += array('pg_comment_own_edit_url' => $own ? '/post?comment_edit=' . $row['id'] : '',
					'pg_comment_own_delete_url' => $own ? '/post?comment_delete=' . $row['id'] : '');
			}
			return _tpl_threads_draw($widget['tree'], $data);
		};

		$member = $draw('member', 2);
		pg_assert_same(1, substr_count($member, 'data-pg-comment-edit="2"'), $id . ': Edit under the own comment');
		pg_assert_same(1, substr_count($member, 'data-pg-comment-delete="2"'), $id . ': and Delete');
		pg_assert_same(1, substr_count($member, 'data-pg-comment-edit='), $id . ': under no other');
		pg_assert_same(1, preg_match_all('#>\s*' . preg_quote(lang('edited'), '#') . '\s*</#', $member), $id . ': the mark once');
		pg_assert_false(strpos($member, '^^'), $id . ': no token left');

		$staff = $draw('staff', 2);
		pg_assert_same(4, preg_match_all('#edit_comment\.php\?id=\d"[^>]*>' . preg_quote(lang('Moderate'), '#') . '<#', $staff), $id . ': a moderator\'s link on every comment');
		pg_assert_same(1, substr_count($staff, 'data-pg-comment-edit='), $id . ': beside the own Edit');

		$out = $draw('out', 0);
		pg_assert_false(strpos($out, 'data-pg-comment-edit=') || strpos($out, 'data-pg-comment-delete='), $id . ': nothing signed out');
	}
}
