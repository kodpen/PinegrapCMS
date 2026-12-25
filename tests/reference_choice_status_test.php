<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the System Status line that names the forms whose required
 * reference field offers a visitor nothing
 * (includes/fn/reference_choice_status.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/reference_choice_status.php');

function test_form_choices_looks_at_a_form_and_at_its_rows()
{
	pg_assert_same(
		array(
			array('page_id' => 5, 'label' => 'Tour', 'reference_page_id' => 9),
			array('page_id' => 6, 'label' => 'Room', 'reference_page_id' => 8),
			array('page_id' => 7, 'label' => 'Rooms › Room', 'reference_page_id' => 8),
		),
		pg_reference_choice_fields(
			array(
				array('page_id' => '5', 'label' => 'Tour', 'reference_page_id' => '9'),
				array('page_id' => '6', 'label' => 'Room', 'reference_page_id' => '8'),
			),
			array(
				array('page_id' => '7', 'label' => 'Rooms', 'reference_page_id' => '6'),
				array('page_id' => '7', 'label' => 'Guests', 'reference_page_id' => '66'),
			)));
}

function test_form_choices_names_each_form_once_with_a_link()
{
	$fields = array(
		array('page_id' => 5, 'label' => 'Tour', 'reference_page_id' => 9),
		array('page_id' => 5, 'label' => 'Guide', 'reference_page_id' => 9),
		array('page_id' => 5, 'label' => 'Town', 'reference_page_id' => 8),
		array('page_id' => 6, 'label' => 'Tour', 'reference_page_id' => 9),
	);
	$forms = array(5 => array('name' => 'Book', 'href' => 'edit_page.php?id=5'));

	pg_assert_same(
		array('count' => 1, 'rows' => array(array('label' => 'Book (Tour, Guide)', 'state' => 'warn', 'when' => '', 'href' => '/pinegrap/edit_page.php?id=5'))),
		pg_reference_choice_rows($fields, $forms, array(9 => false, 8 => true), '/pinegrap/'),
		'a form visitors cannot open is not named');
	pg_assert_same(array('count' => 0, 'rows' => array()), pg_reference_choice_rows($fields, $forms, array(9 => true, 8 => true), '/pinegrap/'));
}

function test_form_choices_counts_the_forms_it_does_not_name()
{
	$fields = $forms = array();

	for ($id = 1; $id <= PG_REFERENCE_CHOICE_NAMED + 3; $id++) {
		$fields[] = array('page_id' => $id, 'label' => 'Tour', 'reference_page_id' => 9);
		$forms[$id] = array('name' => 'Form ' . $id, 'href' => 'edit_page.php?id=' . $id);
	}

	$status = pg_reference_choice_rows($fields, $forms, array(9 => false), '/');
	pg_assert_same(PG_REFERENCE_CHOICE_NAMED + 3, $status['count']);
	pg_assert_same(PG_REFERENCE_CHOICE_NAMED + 1, count($status['rows']));
	pg_assert_false(isset($status['rows'][PG_REFERENCE_CHOICE_NAMED]['href']));
}

function test_form_choices_is_a_line_of_system_status()
{
	$read = function ($file) {
		return (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/' . $file);
	};
	$source = $read('system_status.php');
	pg_assert_contains('pg_reference_choice_status()', $source);
	pg_assert_same(0, preg_match("/'Form Choices'\s*=> \\\$weights/", $source), 'reported, not scored');
	pg_assert_contains("'Form Choices'", $read('health_gauge.php'));
	pg_assert_contains("'Form Choices'", $read('maintenance_scan.php'));
	pg_assert_contains('pg_reference_views($target, true, $targets)', $read('reference_choice_status.php'), 'one scan for all the forms');
}
