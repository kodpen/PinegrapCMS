<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the panel saves that read a field their request may leave out (a
 * form drawn before an update, a request a program sends): the name, the
 * return address, the layout, the text of a product group. Read bare, each
 * logged "Undefined array key" on every such save.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

/**
 * The screens with the fields their save reads whether or not they are sent.
 *
 * @return array screen => field names
 */
function pg_test_form_missing_fields()
{
	return array(
		'add_product_group.php' => array('full_description', 'details', 'code'),
		'edit_field.php' => array('send_to', 'product_group_id'),
		'add_field.php' => array('send_to'),
		'edit_files.php' => array(),
		'edit_form_item_view.php' => array('layout', 'send_to'),
		'edit_menu.php' => array('from', 'send_to'),
		'edit_menu_item.php' => array('from', 'send_to'),
		'edit_page.php' => array('send_to'),
		'edit_product_group.php' => array('full_description', 'details', 'title', 'meta_description'),
	);
}

function test_form_missing_field_reads_have_a_default()
{
	foreach (pg_test_form_missing_fields() as $screen => $fields) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $screen);

		foreach ($fields as $field) {
			// A read handed on as it is, to a function, a comparison, an array
			// or a variable, with nothing to stand in for a field not sent.
			pg_assert_same(0, preg_match('/(?:urlencode|_for_input|trim|if |strpos|\(int\) |=> |= )\(?\$_POST\[\'' . $field . '\'\](?! *\?\?)/', $source), $screen . ' reads ' . $field . ' with a default');
		}
	}
}

// The name is read before it is checked, so that an absent one is refused as
// a blank one is.
function test_form_missing_field_name_is_refused_as_blank()
{
	foreach (array('add_field.php', 'edit_field.php', 'add_product_group.php', 'edit_product_group.php') as $screen) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $screen);

		pg_assert_same(1, preg_match('/trim\((?:\(string\) \()?\$_POST\[\'name\'\] \?\? \'\'/', $source), $screen . ' reads the name with a default');
	}
}

// Modify Selected Files sent with no file chosen posts no list at all.
function test_form_missing_field_no_file_chosen()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_files.php');

	pg_assert_true(strpos($source, "if (!empty(\$_POST['files'])) {") !== false, 'the files are read only when some were chosen');
}
