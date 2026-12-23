<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A visitor's save from a form item view page writes the fields the page
 * offers.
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

function test_page_offers_the_fields_its_layout_names()
{
	$field = array('id' => '12', 'name' => 'title');

	pg_assert_true(pg_submitted_form_page_offers($field, array('<h1>^^title^^</h1>')));
	pg_assert_true(pg_submitted_form_page_offers($field, array('<h1>^^Title^^%%M%%</h1>')), 'in any case, with a format');
	pg_assert_true(pg_submitted_form_page_offers($field, array('[[<b>^^title^^</b>||]]')), 'inside a condition');
	pg_assert_true(pg_submitted_form_page_offers($field, array('^^other^^', '^^title^^')), 'in the second collection only');
	pg_assert_false(pg_submitted_form_page_offers($field, array('^^subtitle^^ title', '')));
	pg_assert_false(pg_submitted_form_page_offers($field, array()));
	pg_assert_true(pg_submitted_form_page_offers(array('id' => '3', 'name' => 'a/b (c)'), array('^^a/b (c)^^')), 'a name with pattern characters');
}

function test_page_offers_the_fields_a_form_in_its_layout_prints()
{
	$field = array('id' => '12', 'name' => 'title');

	foreach (array('<input name="12">', "<select multiple name='12[]'>", '<input name=12>', '<input type="hidden" NAME = "rows_12" />') as $layout) {
		pg_assert_true(pg_submitted_form_page_offers($field, array($layout)), $layout);
	}

	foreach (array('<input name="112">', '<input name="120">', '<input name="12_was">', '<input id="12">', '<input data-n="12">') as $layout) {
		pg_assert_false(pg_submitted_form_page_offers($field, array($layout)), $layout);
	}
}

function test_page_offers_is_asked_by_the_save()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_submitted_form.php');

	pg_assert_contains('$submitted_forms_manager ? null : pg_submitted_form_page_layouts(', $source, 'a forms manager is held to nothing');

	$offers = strpos($source, 'pg_submitted_form_page_offers($field, $page_layouts)');
	pg_assert_true(($offers !== false) && ($offers < strpos($source, 'eval(prepare_for_eval($hook_code))')), 'before the hook code, whose changes are written');
	pg_assert_contains("(isset(\$_FILES[\$field['id']]) == true) && !in_array(\$field['id'], \$not_offered, true)", $source, 'files too');

	$module = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/forms/submitted_form_form.php');
	pg_assert_contains("require_once(PG_FUNCTIONS_DIR . '/includes/fn/layouts.php')", $module, 'loaded only where it is asked');
	pg_assert_contains("'drawn'] ?? '') === 'file'", $module, 'no layout text');
}
