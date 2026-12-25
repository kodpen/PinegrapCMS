<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the name staff's answer in a customer's form conversation is
 * signed with when the name is left empty: the site's name, on a record page
 * only its sender may open, and for a writer who may type a name and is not
 * that sender (includes/fn/comments.php). Also who is not mailed about a
 * comment of their own.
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

// The organization name, trimmed, else the host; no longer than
// comments.name.
function test_comment_site_name()
{
	pg_assert_same('Çınar Mağaza', pg_comment_site_name(' Çınar Mağaza ', 'example.com'), 'the organization name');
	pg_assert_same('example.com', pg_comment_site_name('  ', 'example.com'), 'no name: the host');
	pg_assert_same('example.com', pg_comment_site_name(null, 'example.com'), 'no setting: the host');
	pg_assert_same(str_repeat('ş', 100), pg_comment_site_name(str_repeat('ş', 120), ''), 'cut by characters to the column');
}

// Only staff's answer in somebody else's conversation.
function test_comment_signed_by_site()
{
	pg_assert_true(pg_comment_signed_by_site(true, 'typed', 1, 7), 'staff in a member\'s conversation');
	pg_assert_true(pg_comment_signed_by_site(true, 'typed', '1', '0'), 'staff in a guest\'s conversation');
	pg_assert_true(pg_comment_signed_by_site(true, 'typed', 1, null), 'a record without a user');
	pg_assert_false(pg_comment_signed_by_site(false, 'typed', 1, 7), 'a page anyone may read');
	pg_assert_false(pg_comment_signed_by_site(true, 'typed', 0, 0), 'a guest in their own conversation');
	pg_assert_false(pg_comment_signed_by_site(true, 'typed', null, 7), 'a guest');
	pg_assert_false(pg_comment_signed_by_site(true, 'typed', 7, 7), 'staff who sent the form themselves');
	pg_assert_false(pg_comment_signed_by_site(true, 'fixed', 9, 7), 'a member, whose name is not typed');
	pg_assert_false(pg_comment_signed_by_site(true, 'chosen', 9, 7), 'a member who picks a name');
}

// A typed name is kept; an empty one gives the site's name for staff's
// answer only.
function test_comment_answer_name()
{
	pg_assert_same('Ayşe', pg_comment_answer_name('Ayşe', true, 'Çınar Mağaza'), 'a typed name is kept');
	pg_assert_same('Çınar Mağaza', pg_comment_answer_name('', true, 'Çınar Mağaza'), 'staff\'s answer');
	pg_assert_same('Çınar Mağaza', pg_comment_answer_name('   ', true, 'Çınar Mağaza'), 'blanks are no name');
	pg_assert_same('', pg_comment_answer_name('', false, 'Çınar Mağaza'), 'any other comment');
}

// Which record pages are a conversation: those only the sender may open.
function test_comment_conversation_access()
{
	pg_assert_true(pg_comment_is_conversation('submitted_form', array('access_control' => 'submitter_only'), 0), 'a record view for the sender');
	pg_assert_false(pg_comment_is_conversation('submitted_form', array('access_control' => 'public'), 1), 'a public record view, as a blog post');
	pg_assert_false(pg_comment_is_conversation('submitted_form', array('access_control' => 'logged_in'), 0), 'a record view for members');
	pg_assert_true(pg_comment_is_conversation('submitted_form', null, '1'), 'a classic page with submitter security');
	pg_assert_false(pg_comment_is_conversation('submitted_form', null, 0), 'a classic page without it');
	pg_assert_false(pg_comment_is_conversation('', null, 1), 'a page\'s own comments');
	pg_assert_false(pg_comment_is_conversation('product', null, 1), 'a product\'s reviews');
}

// The moderators' e-mail about a published comment leaves its writer out.
function test_comment_admin_addresses_without_writer()
{
	pg_assert_same(array('bob@example.com'),
		pg_comment_admin_addresses('Owner@example.com', array('bob@example.com'), 'owner@example.com', ' owner@Example.com '), 'the writer, whatever the case');
	pg_assert_same(array(), pg_comment_admin_addresses('owner@example.com', array(), '', 'owner@example.com'), 'nobody else to tell');
	pg_assert_same(array('owner@example.com'), pg_comment_admin_addresses('owner@example.com', array(), '', ''), 'a guest wrote it');
}

// The comment form's name box says what an empty name gives, and only then.
function test_comment_name_placeholder_in_form()
{
	$draw = function ($ctx) {
		$node = array('type' => 'semantic', 'props' => array('tag' => 'input', 'id' => '', '_attrs' => array(array('name' => 'placeholder', 'value' => 'Own words'))), 'children' => array());
		_pg_comments_wire_control($node, 'comment_name', array('name' => 'name', 'id' => 'comment_name'), $ctx);
		return _pg_cf_node_attrs($node);
	};

	pg_assert_same('^^pg_comment_form_name_hint^^', $draw(array('name_hint' => true))['placeholder'], 'staff in a conversation');
	pg_assert_same('Own words', $draw(array())['placeholder'], 'the design\'s own placeholder stays elsewhere');
}

// A form staff filled in at the counter carries their own id: the conversation
// is the customer's, and their answer is signed by the site.
function test_comment_conversation_sender()
{
	pg_assert_same(7, pg_comment_conversation_sender(3, '7', 1), 'another sender needs no look');
	pg_assert_same(0, pg_comment_conversation_sender(3, 0, 0), 'a guest\'s record');
	pg_assert_contains('pg_comment_form_filled_for_other(', pg_test_function_source('pg_comment_conversation_sender'), 'the rule the e-mail asks');

	foreach (array('add_comment.php', 'get_page_content.php', 'includes/fn/widgets_comments.php') as $file) {
		pg_assert_contains('pg_comment_conversation_sender(', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file), $file);
	}
}
