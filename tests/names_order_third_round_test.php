<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for names in the order of the language (pg_geo_label_compare()) in
 * an application programme's category tabs, the image editor's Save to Files
 * folders, a record's pick lists, the categories of a marketplace price rule
 * and the forms that share the default image.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/application_ranking.php');

// The names the lists below are given, out of order, and the order expected.
function names_third_given()
{
	return array('Zeynep', 'Şule', 'depo 10', 'Çınar', 'İrem', 'Depo 2', 'berk', 'Ömer', 'Ülkü');
}

function names_third_expected()
{
	return array('berk', 'Çınar', 'Depo 2', 'depo 10', 'İrem', 'Ömer', 'Şule', 'Ülkü', 'Zeynep');
}

function test_names_third_round_application_categories()
{
	if (!class_exists('Collator')) {
		return;
	}

	$entries = array(1 => array('category' => '', 'eligible' => 1, 'raw' => 5.0, 'corrected' => 5.0));

	foreach (array('Zeynep', 'Çınar', 'berk', 'Şule') as $category) {
		$entries[] = array('category' => $category, 'eligible' => 1, 'raw' => 4.0, 'corrected' => 4.0);
		$entries[] = array('category' => $category, 'eligible' => 1, 'raw' => 9.0, 'corrected' => 9.0);
	}

	$ranking = pg_application_ranking($entries, 'raw', '', 0);
	pg_assert_same(array('', 'berk', 'Çınar', 'Şule', 'Zeynep'), array_keys($ranking), 'no category first, then the names');
	pg_assert_same(array(3, 2), $ranking['Zeynep']['ranked'], 'the score orders the entries');
}

// A tab shows the option's label, so the label gives its place.
function test_names_third_round_application_categories_by_label()
{
	if (!class_exists('Collator')) {
		return;
	}

	$choices = array('a' => 'Şiir', 'b' => 'Çizim', '3' => 'Belgesel', 'd' => 'Tiyatro');
	$groups = array('a' => 1, 'b' => 2, 'Old' => 3, '' => 4, '3' => 5, 'd' => 6);
	pg_assert_same(array('' => 4, 3 => 5, 'b' => 2, 'Old' => 3, 'a' => 1, 'd' => 6), pg_application_categories_in_order($groups, $choices), 'a category no longer offered goes by its value');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_application_program.php');
	pg_assert_contains('pg_application_categories_in_order($ap_ranking, $ap_choices)', $source, 'the tabs');
}

function test_names_third_round_save_to_files_folders()
{
	if (!class_exists('Collator')) {
		return;
	}

	$folders = array(1 => array('parent' => 0, 'name' => 'Zzz', 'order' => -1));

	foreach (names_third_given() as $name) {
		$folders[] = array('parent' => 0, 'name' => $name, 'order' => 0);
	}

	$choices = pg_image_editor_folder_choices($folders, function () { return true; }, array());
	pg_assert_same(array_merge(array('Zzz'), names_third_expected()), array_column($choices, 'name'), 'the folder\'s own order first, then the name');
}

function test_names_third_round_pick_lists()
{
	if (!class_exists('Collator')) {
		return;
	}

	$options = array_combine(range(11, 19), names_third_given());
	$sorted = pg_coll_reference_labels($options);
	pg_assert_same(names_third_expected(), array_values($sorted));
	pg_assert_same(17, key($sorted), 'a choice keeps its code');
}

// These two read the database, so their source is checked.
function test_names_third_round_lists_from_the_database()
{
	$functions = array(
		'marketplace_pricing_settings.php' => 'mp_pricing_settings_categories',
		'seo.php' => 'pg_record_forms_sharing_default_image',
	);

	foreach ($functions as $file => $function) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/' . $file);
		$start = strpos($source, 'function ' . $function . '(');
		$body = substr($source, $start, strpos($source, "\n}\n", $start) - $start);

		pg_assert_contains('pg_geo_label_compare($a, $b, true)', $body, $function);
		pg_assert_same(0, preg_match('/\b(?:natcase|a)sort\(/', $body), $function . ': no byte order');
	}
}
