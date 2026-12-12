<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Source pins for the file and theme screens (Create File, Edit File, Edit
 * Design File, Edit Theme): the set of field names each form posts, and the
 * card that holds the name named by what it holds.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function file_screens_field_names_source($path)
{
	$source = file_get_contents(dirname(__DIR__) . '/pinegrap/' . $path);
	pg_assert_true(is_string($source) && $source !== '', $path . ' readable');
	return (string) $source;
}

// Names posted by the form controls of a source: plain markup and the
// liveform's output_field(array('name' => …)).
function file_screens_field_names($source)
{
	preg_match_all('/<(?:input|select|textarea|button)\b[^>]*\bname="([A-Za-z][\w\[\]-]*)"/', $source, $markup);
	preg_match_all('/\'name\'\s*=>\s*\'([A-Za-z][\w\[\]-]*)\'/', $source, $liveform);
	$names = array_values(array_unique(array_merge($markup[1], $liveform[1])));
	sort($names);
	return $names;
}

function test_file_screens_field_names_unchanged()
{
	$expected = array(
		'create_file.php' => array('code', 'description', 'design', 'folder', 'name', 'type'),
		'edit_file.php' => array('code', 'convert_svg_raster', 'convert_webp', 'delete', 'from', 'id', 'name', 'rotate_left', 'rotate_right', 'send_to', 'submit_duplicate', 'submit_save', 'submit_save_and_return', 'svg_convert_create_copy', 'svg_convert_data', 'svg_convert_format', 'svg_convert_height', 'svg_convert_width'),
		'edit_design_file.php' => array('delete', 'from', 'id', 'send_to', 'submit_save'),
		'edit_theme_file.php' => array('activated_desktop_theme', 'activated_mobile_theme', 'delete', 'description', 'from', 'id', 'name', 'submit_save'),
		'includes/forms/design_file_form.php' => array('description', 'design', 'folder', 'name', 'theme'),
	);

	foreach ($expected as $path => $names) {
		pg_assert_same($names, file_screens_field_names(file_screens_field_names_source($path)), $path . ' posts the same fields');
	}
}

function test_file_screens_card_names()
{
	$cards = array(
		'create_file.php' => 'Name and description',
		'includes/forms/design_file_form.php' => 'Name and description',
		'edit_theme_file.php' => 'Name and description',
	);

	foreach ($cards as $path => $card) {
		$source = file_screens_field_names_source($path);
		pg_assert_true(strpos($source, "lang('Main Informations')") === false, $path . ' has no "Main Informations" card');
		pg_assert_true(strpos($source, "lang('" . $card . "')") !== false, $path . ' names its card ' . $card);
	}
}

// Edit File and Edit Design File draw the name in the shared card: the
// card renders the two posted names, and each screen passes its name.
function test_file_screens_name_and_description_in_one_card()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/forms/design_file_form.php');

	pg_assert_same(array('description', 'name'), file_screens_field_names(pg_design_file_form_description_card('', false, 'a.png')), 'the card posts the name and the description');
	pg_assert_same(array('description'), file_screens_field_names(pg_design_file_form_description_card('', true)), 'an upload\'s card posts the description alone');

	foreach (array('edit_file.php', 'edit_design_file.php') as $path) {
		$source = file_screens_field_names_source($path);
		pg_assert_true(strpos($source, "lang('File name')") === false, $path . ' has no card of the name alone');
		pg_assert_true(strpos($source, ', false, $file_name') !== false, $path . ' passes the name to the shared card');
	}
}
