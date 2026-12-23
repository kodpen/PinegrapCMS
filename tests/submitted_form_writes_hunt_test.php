<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests of the faults found on Add and Edit Submitted Form and their shared
 * write path (includes/forms/submitted_form_form.php,
 * includes/fn/submitted_form_writes.php): a visitor's rich text edit is
 * filtered as on the site's form, and a field without a label is named by
 * its name in every refusal.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/forms/submitted_form_form.php');

function test_submitted_form_writes_hunt_visitor_rich_text_is_filtered()
{
	$html = '<p>Hello</p><script>alert(1)</script><iframe src="https://example.com/x"></iframe>';

	$visitor = pg_submitted_form_rich_text_in($html, true);
	pg_assert_contains('Hello', $visitor, 'the visitor keeps the text');
	pg_assert_false(stripos($visitor, '<script') !== false, 'a visitor\'s script is removed');
	pg_assert_false(stripos($visitor, '<iframe') !== false, 'a visitor\'s frame is removed');

	$staff = pg_submitted_form_rich_text_in('<p>Hello</p>', false);
	pg_assert_contains('<p>Hello</p>', $staff, 'staff text is kept as written');
}

function test_submitted_form_writes_hunt_edit_screen_filters_visitors()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/edit_submitted_form.php');
	pg_assert_contains('pg_submitted_form_save_value($liveform, $id, $field, !$submitted_forms_manager)', $source, 'the edit save filters rich text for anyone who is not a forms manager');
}

function test_submitted_form_writes_hunt_field_caption()
{
	pg_assert_same('Item:', pg_submitted_form_field_caption(array('label' => 'Item:', 'name' => 'item')), 'the label names the field');
	pg_assert_same('notes', pg_submitted_form_field_caption(array('label' => '', 'name' => 'notes')), 'a field without a label is named by its name');
	pg_assert_same('notes', pg_submitted_form_field_caption(array('label' => '  ', 'name' => 'notes')), 'a blank label counts as none');
	pg_assert_same('', pg_submitted_form_field_caption(array('label' => '')), 'no name and no label give nothing');
}

function test_submitted_form_writes_hunt_messages_use_the_caption()
{
	foreach (array('/includes/forms/submitted_form_form.php', '/includes/fn/submitted_form_writes.php', '/edit_submitted_form.php') as $file) {
		$source = file_get_contents(PG_FUNCTIONS_DIR . $file);
		pg_assert_false(strpos($source, "'vars'=>h(\$field['label'])") !== false, $file . ' names a field by its caption, not its bare label');
	}
}

function test_submitted_form_writes_hunt_a_file_not_stored_keeps_the_old_one()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/edit_submitted_form.php');
	$store = strpos($source, 'pg_submitted_form_store_upload($field, $user_id)');
	$refused = strpos($source, 'if ($file_id <= 0) {', (int) $store);
	$replace = strpos($source, 'pg_submitted_form_set_upload($id, $field, $file_id)');

	pg_assert_true(($store !== false) && ($replace !== false) && ($store < $refused) && ($refused < $replace), 'the old file goes only once the new one is stored');
	pg_assert_same(1, substr_count($source, 'pg_submitted_form_remove_upload('), 'the bare removal is only for a file the person deletes');
	pg_assert_contains('array_merge($uploads_failed, pg_coll_rows_screen_write(', $source, 'the page says which file was not stored');
}
