<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The edit form of a form item view page: a field nobody touched keeps what
 * a colleague stored meanwhile, a value the page's hook code changes is
 * written, and a pick list with several choices can be emptied, there and on
 * Edit Submitted Form.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/liveform.class.php');
require_once(PG_FUNCTIONS_DIR . '/includes/forms/submitted_form_form.php');

function test_page_edit_a_pick_list_with_several_choices_can_be_emptied()
{
	$list = array('id' => 7, 'type' => 'pick list', 'multiple' => 1);

	pg_assert_same('<input type="hidden" name="7" />', pg_submitted_form_group_hidden_field($list, true), 'an emptied list is in the post');
	pg_assert_same('', pg_submitted_form_group_hidden_field(array('multiple' => 0) + $list, true), 'a single one always posts');

	// The post of the hidden field with and without chosen options after it.
	parse_str('7=&7[]=B&7[]=C', $chosen);
	parse_str('7=', $emptied);
	pg_assert_same(array('B', 'C'), $chosen[7], 'the chosen options replace the empty value');
	pg_assert_same('', $emptied[7]);
	pg_assert_true(!pg_submitted_form_not_asked('', array('B', 'C')), 'an emptied list is written, not left alone');
	pg_assert_true(!pg_submitted_form_keeps_stored($list, '', pg_submitted_form_was_value(array('B', 'C')), array('B', 'C')), 'also with its "_was"');
}

function test_page_edit_writes_a_value_the_hook_code_changed()
{
	$liveform = new liveform('page_edit_was_test', 1);
	$liveform->assign_field_value('7', 'Stored by a colleague');
	$liveform->assign_field_value('8', array('A', 'B'));
	$liveform->assign_field_value('9', '');

	$ids = array('7', '8', '9');
	$before = array_map(array($liveform, 'get_field_value'), $ids);

	pg_assert_same($ids, pg_submitted_form_untouched_by_hook($liveform, $ids, $before), 'hook code that changes nothing');

	$liveform->assign_field_value('7', 'Set by the hook');
	$liveform->assign_field_value('9', 'Set too');
	pg_assert_same(array('8'), pg_submitted_form_untouched_by_hook($liveform, $ids, $before), 'the changed ones are written');

	$liveform->remove_form();
}

function test_page_edit_form_posts_what_it_opened_with()
{
	$view = (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_form_item_view.php');

	pg_assert_contains("\$liveform->assign_field_value(\$field['id'] . '_was', pg_submitted_form_was_value(\$shown_answer))", $view);
	pg_assert_contains('pg_submitted_form_was_fields($liveform, $was_names)', $view, 'the form prints them');
	pg_assert_contains('pg_submitted_form_was_editor_script()', $view, 'the rich text editors');
	pg_assert_same(2, substr_count($view, 'pg_submitted_form_group_hidden_field($field, true)'), 'the pick list and the check box group');

	// Only a field the layout draws, and the reader gets, has a "_was".
	$drawn = strpos($view, "escape_regex(\$field['name'])  . '\\^\\^/i', \$layout) != 0");
	pg_assert_true(($drawn !== false) && ($drawn < strpos($view, '$was_names[] =')), 'inside the check of the layout');
}

function test_page_edit_save_asks_the_hook_code_last()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_submitted_form.php');

	$keep = strpos($source, 'pg_submitted_form_keep_stored($liveform, $field,');
	$hook = strpos($source, 'eval(prepare_for_eval($hook_code))');
	$after = strpos($source, 'pg_submitted_form_untouched_by_hook(');
	pg_assert_true(($keep !== false) && ($keep < $hook), 'the hook code reads the kept answers');
	pg_assert_true(($after !== false) && ($hook < $after), 'and what it changed is written');

	$access = strpos($source, "if ((\$field['office_use_only'] != 0) && !\$office_use_only_access)");
	pg_assert_true(($access !== false) && ($access < $keep), 'an office use only field is kept only for whoever may write it');
}
