<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what follows a renamed form field
 * (includes/fn/form_field_rename.php): e-mail and layout variables, the
 * settings of the application and volunteer programmes.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_field_rename.php');

function test_form_field_renames_are_the_changed_names()
{
	pg_assert_same(array('visit' => 'visit_date', 'City' => 'city'), pg_form_field_renames(array(1 => 'visit', 2 => 'phone', 3 => 'City'), array(1 => 'visit_date', 2 => 'phone', 3 => 'city', 4 => 'new')), 'a new field and an unchanged name are no rename');
	pg_assert_same(array(), pg_form_field_renames(array(1 => 'visit'), array()), 'a deleted field neither');
}

function test_form_field_rename_moves_the_variables()
{
	$names = array('visit' => 'visit_date');

	pg_assert_same('On ^^visit_date^^%%d.m.Y%%, ^^visit_date^^ ^^visitor^^', pg_form_field_rename_text('On ^^visit^^%%d.m.Y%%, ^^Visit^^ ^^visitor^^', $names), 'every variable of the field, in any letter case, and no other');
	pg_assert_same('[[^^visit_date^^ visit||no visit]]', pg_form_field_rename_text('[[^^visit^^ visit||no visit]]', $names), 'plain words stay');
	pg_assert_same("{{name: 'visit_date', dynamic: true}} {{name: 'submit_button'}} name: 'visit'", pg_form_field_rename_text("{{name: 'visit', dynamic: true}} {{name: 'submit_button'}} name: 'visit'", $names), 'an advanced search field');
	pg_assert_same('^^b^^ ^^a^^', pg_form_field_rename_text('^^a^^ ^^b^^', array('a' => 'b', 'b' => 'a')), 'two fields that swap their names');
	pg_assert_same("^^guest's^^ {{name: 'x'}}", pg_form_field_rename_text("^^x^^ {{name: 'x'}}", array('x' => "guest's")), 'a quote is not written into a search field');
}

function test_form_field_rename_moves_the_programme_settings()
{
	$moved = pg_form_field_rename_programme(
		array(array('type' => 'range', 'field' => 'age', 'min' => 18), array('type' => 'file', 'field' => 'cv')),
		array('full_name', 'cv'),
		array('age' => 'birth_age', 'full_name' => 'name'));

	pg_assert_same(array(array('type' => 'range', 'field' => 'birth_age', 'min' => 18), array('type' => 'file', 'field' => 'cv')), $moved['eligibility'], 'the rules');
	pg_assert_same(array('name', 'cv'), $moved['blind_fields'], 'the named fields');
}

function test_every_rename_path_lets_the_names_follow()
{
	foreach (array('/edit_field.php', '/includes/fn/field_list.php', '/includes/fn/custom_form.php') as $file) {
		pg_assert_contains('pg_form_fields_renamed(', (string) file_get_contents(PG_FUNCTIONS_DIR . $file), $file);
	}
}
