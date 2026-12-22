<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a save of Edit Page opened earlier: a field nobody changed on the
 * screen keeps what is stored now, so a page moved to a private folder
 * meanwhile is not moved back out of it (edit_page.php,
 * includes/forms/page_form.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/forms/page_form.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_type_pane.php');

function test_page_opened_earlier_keeps_the_folder_it_was_moved_to()
{
	$post = array('folder' => '5', 'folder_was' => '5', 'title' => 'New');

	pg_assert_same(true, pg_page_form_unmoved($post, 'folder'), 'nobody changed it here');
	$kept = pg_page_form_keep_unmoved($post, array('folder' => 9));
	pg_assert_same('9', $kept['folder'], 'the stored folder stays');
	pg_assert_same('New', $kept['title'], 'the other fields are as posted');

	$post['folder'] = '7';
	pg_assert_same(false, pg_page_form_unmoved($post, 'folder'));
	$kept = pg_page_form_keep_unmoved($post, array('folder' => 9));
	pg_assert_same('7', $kept['folder'], 'a folder chosen here is written, also after a move');

	$kept = pg_page_form_keep_unmoved(array('folder' => '5'), array('folder' => 9));
	pg_assert_same('5', $kept['folder'], 'a form opened before the field existed saves as before');

	pg_assert_same(false, pg_page_form_unmoved(array('folder' => '5', 'folder_was' => array('5')), 'folder'), 'a list is no opening value');
	pg_assert_same(false, pg_page_form_unmoved(array('folder' => array('5'), 'folder_was' => '5'), 'folder'), 'a list is no posted value');
}

function test_page_opened_earlier_keeps_the_switches()
{
	// An unticked box is missing from the post.
	$post = array('search' => '1', 'search_was' => '1', 'noindex_was' => '0', 'home' => 'yes', 'home_was' => 'yes', 'sitemap_was' => '1');
	$kept = pg_page_form_keep_unmoved($post, array('search' => null, 'noindex' => 1, 'home' => '0', 'sitemap' => 1));

	pg_assert_same('0', $kept['search'], 'taken out of the site search meanwhile');
	pg_assert_same('1', $kept['noindex'], 'closed to search engines meanwhile');
	pg_assert_same('no', pg_page_home_value($kept['home']), 'another page became the home page meanwhile');
	pg_assert_true(!isset($kept['sitemap']), 'a box unticked here stays unticked');

	$kept = pg_page_form_keep_unmoved(array('home_was' => '0'), array('home' => 'yes'));
	pg_assert_same('yes', $kept['home'], 'made the home page meanwhile');
}

function test_page_opened_earlier_keeps_the_new_type()
{
	$post = array('type' => 'standard', 'type_was' => 'standard');

	pg_assert_same(false, pg_page_form_type_moved($post, 'standard'), 'the type is as it was opened');
	pg_assert_same(true, pg_page_form_type_moved($post, 'custom form'), 'another type meanwhile: nothing of the old one is written');
	pg_assert_same('custom form', pg_page_form_keep_unmoved($post, array('type' => 'custom form'))['type']);

	$post['type'] = 'catalog';
	pg_assert_same(false, pg_page_form_type_moved($post, 'custom form'), 'a type chosen here is written');
	pg_assert_same('catalog', pg_page_form_keep_unmoved($post, array('type' => 'custom form'))['type']);

	pg_assert_same(false, pg_page_form_type_moved(array('type' => 'standard'), 'custom form'), 'a form opened before the field existed saves as before');
	pg_assert_same(false, pg_page_form_type_moved(array('type_was' => 'standard'), 'custom form'), 'a user who is not shown the type');
}

function test_page_opened_earlier_keeps_the_texts()
{
	$post = array('title' => '', 'title_was' => '', 'meta_description' => "a\r\nb", 'meta_description_was' => "a\nb", 'search_keywords' => 'x', 'search_keywords_was' => 'x');
	$kept = pg_page_form_keep_unmoved($post, array('title' => 'Theirs', 'meta_description' => 'Theirs too', 'search_keywords' => ''));

	pg_assert_same('Theirs', $kept['title']);
	pg_assert_same('Theirs too', $kept['meta_description'], 'a line break posted as CRLF is no change');
	pg_assert_same('', $kept['search_keywords'], 'emptied meanwhile, not stored as 0');

	$kept = pg_page_form_keep_unmoved(array('title' => '', 'title_was' => ''), array('title' => ''));
	pg_assert_same('', $kept['title'], 'stored as posted: nothing to change');

	// Empty is no limit, 0 is no snippet.
	pg_assert_same('0', pg_page_form_keep_unmoved(array('max_snippet' => '0', 'max_snippet_was' => ''), array('max_snippet' => '50'))['max_snippet'], 'typed here');
	pg_assert_same('', pg_page_form_keep_unmoved(array('max_snippet' => '0', 'max_snippet_was' => '0'), array('max_snippet' => ''))['max_snippet'], 'emptied meanwhile');
	pg_assert_contains('name="max_snippet_was" value=""', pg_page_form_was_fields(array('max_snippet' => ''), array()));
}

function page_opened_earlier_test_row($changes = array())
{
	$row = array('page_title' => 'T', 'page_meta_description' => null, 'page_search_keywords' => '', 'canonical_url' => null, 'noarchive' => '0', 'max_snippet' => null);

	foreach (array('comments', 'comments_label', 'comments_message', 'comments_rating', 'comments_allow_new_comments', 'comments_disallow_new_comment_message', 'comments_automatic_publish', 'comments_allow_user_to_select_name', 'comments_require_login_to_comment', 'comments_allow_file_attachments', 'comments_show_submitted_date_and_time', 'comments_administrator_email_to_email_address', 'comments_administrator_email_subject', 'comments_administrator_email_conditional_administrators', 'comments_submitter_email_page_id', 'comments_submitter_email_subject', 'comments_watcher_email_page_id', 'comments_watcher_email_subject', 'comments_watchers_managed_by_submitter') as $column) {
		$row[$column] = '0';
	}

	return $changes + $row;
}

function test_page_opened_earlier_page_fields()
{
	$fields = pg_page_form_page_fields(page_opened_earlier_test_row(array('comments_label' => 'Comment')), true);
	pg_assert_same('T', $fields['title']);
	pg_assert_same('', $fields['max_snippet'], 'no limit is an empty box');
	pg_assert_same('', $fields['comments_label'], 'as the box is drawn');
	pg_assert_same('1', $fields['comments_allow_new_comments'], 'drawn on while comments are off');
	pg_assert_true(!isset(pg_page_form_page_fields(page_opened_earlier_test_row(), false)['canonical_url']), 'not before its column');

	// Comments switched on meanwhile, closed to new ones.
	$post = array('comments_allow_new_comments' => '1');

	foreach ($fields as $field => $value) {
		$post[$field . '_was'] = $value;
	}

	$now = pg_page_form_page_fields(page_opened_earlier_test_row(array('comments' => '1', 'comments_allow_new_comments' => '0')), true);
	$kept = pg_page_form_keep_unmoved($post, $now);
	pg_assert_same('1', $kept['comments']);
	pg_assert_same('0', $kept['comments_allow_new_comments']);

	// Comments switched on here: the switches as the screen showed them.
	$kept = pg_page_form_keep_unmoved(array('comments' => '1') + $post, $fields);
	pg_assert_same('1', $kept['comments']);
	pg_assert_same('1', $kept['comments_allow_new_comments']);
}

function test_page_opened_earlier_type_settings()
{
	$opened = pg_page_form_type_stored_fields('catalog', 5, array('id' => 1, 'page_id' => 5, 'product_group_id' => 7, 'menu' => 1, 'back_button_label' => 'Back', 'not_on_the_form' => 'x'));
	pg_assert_same(array('catalog_product_group_id' => '7', 'catalog_menu' => '1', 'catalog_back_button_label' => 'Back'), $opened, 'the columns the form posts, by field name');
	pg_assert_same(array(), pg_page_form_type_stored_fields('catalog', 5, array()), 'no row yet');
	pg_assert_same('4', pg_page_form_type_stored_fields('photo gallery', 5, array('number_of_columns' => 0))['photo_gallery_number_of_columns'], 'as the box shows it');

	$post = array('catalog_product_group_id' => '7', 'catalog_menu' => '1', 'catalog_back_button_label' => 'Mine');

	foreach ($opened as $field => $value) {
		$post[$field . '_was'] = $value;
	}

	$now = pg_page_form_type_stored_fields('catalog', 5, array('product_group_id' => 9, 'menu' => 0, 'back_button_label' => 'Theirs'));
	$kept = pg_page_form_type_properties_from_post('catalog', 5, pg_page_form_keep_unmoved($post, $now));
	pg_assert_same('9', $kept['product_group_id'], 'changed meanwhile, untouched here');
	pg_assert_same('0', $kept['menu'], 'switched off meanwhile');
	pg_assert_same('Mine', $kept['back_button_label'], 'typed here');
}

function test_page_opened_earlier_rich_text()
{
	$post = array('custom_form_return_message' => "<p>A</p>\r\n\r\n<p>B</p>\r\n", 'custom_form_return_message_was' => '<p>A</p><p>B</p>');
	pg_assert_same(true, pg_page_form_unmoved($post, 'custom_form_return_message'), 'laid out anew by the editor');
	$post['custom_form_return_message'] = '<p>A b</p><p>B</p>';
	pg_assert_same(false, pg_page_form_unmoved($post, 'custom_form_return_message'), 'typed here');
}

function test_page_opened_earlier_ai_marks()
{
	$posted = '["page_title"]';
	pg_assert_same($posted, pg_page_form_kept_ai_fields($posted, array('page_meta_description'), array()), 'nothing kept');
	pg_assert_same(null, pg_page_form_kept_ai_fields(null, array('page_title'), array('page_title')), 'no list posted');
	pg_assert_same('[]', pg_page_form_kept_ai_fields($posted, array(), array('page_title')), 'their text is written by hand');
	pg_assert_same('["page_title","page_meta_description"]', pg_page_form_kept_ai_fields($posted, array('page_meta_description'), array('page_meta_description')), 'their text is a draft');
}

function test_page_opened_earlier_carries_the_first_opening()
{
	$html = pg_page_form_was_fields(array('folder' => 9, 'search' => null, 'name' => 'a"b'), array());
	pg_assert_contains('<input type="hidden" name="folder_was" value="9" />', $html);
	pg_assert_contains('name="search_was" value="0"', $html, 'an empty switch is off');
	pg_assert_contains('name="name_was" value="a&quot;b"', $html);

	$html = pg_page_form_was_fields(array('folder' => 9), array('folder' => '5', 'folder_was' => '5'));
	pg_assert_contains('name="folder_was" value="5"', $html, 'a form drawn again after a refused save');
}

function test_page_opened_earlier_is_wired_into_edit_page()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_page.php');

	pg_assert_contains('pg_page_form_was_fields($opened_values, $posted)', $source, 'the form posts what it opened with');

	pg_assert_contains("+= array('type' => \$page_type, 'layout_type' =>", $source, 'the type with its settings');
	pg_assert_contains('pg_page_form_type_stored_fields($page_type, $page_id, $stored_properties)', $source);
	pg_assert_contains('$may_save_page_type = !$type_moved', $source, 'a type changed meanwhile: neither type nor settings are written');
	pg_assert_contains("(\$_POST['type'] == 'custom form') && !\$type_moved", $source, 'nor are the old settings checked');

	$keep = strpos($source, '$_POST = pg_page_form_keep_unmoved($_POST,');
	pg_assert_true($keep !== false, 'the save keeps the untouched fields');

	foreach (array("(int) \$current_form_folder != (int) (\$_POST['folder'] ?? 0)", "pg_page_form_folder_errors(\$_POST['folder']", "pg_page_form_style_errors(\$_POST", 'pg_page_form_index_flags($sitemap, $_POST)', '$canonical_raw = ', 'pg_page_type_custom_form_errors(', 'pg_page_form_number_errors(', 'pg_page_type_properties_for_save(', "pg_page_home_value(\$_POST['home']", "pg_page_form_folder_write(\$_POST['folder']", 'update_tag_cloud_keywords_for_page($_POST[\'id\'], $_POST[\'search\']') as $reader) {
		pg_assert_true(strpos($source, $reader) > $keep, 'read after it: ' . $reader);
	}
}
