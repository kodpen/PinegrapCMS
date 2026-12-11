<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the one form name a shared form widget gives its pages
 * (pg_cf_number_form_name(), pg_cf_widget_tree_page_ids(),
 * pg_cf_widget_form_name(), includes/fn/custom_form.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The pages of one widget hold one name: none of them is numbered.
function test_custom_form_shared_name_is_shared_by_the_widget_pages()
{
	$names = array(12 => 'Contact', 30 => 'Contact');
	pg_assert_same('Contact', pg_cf_number_form_name('Contact', $names, array(12, 30, 41)));
}

// A form outside the widget asking for a taken name is numbered as before,
// in any case.
function test_custom_form_shared_name_stranger_is_numbered()
{
	$names = array(12 => 'Contact', 30 => 'Contact', 7 => 'Contact[2]');
	pg_assert_same('Contact[3]', pg_cf_number_form_name('Contact', $names, array()));
	pg_assert_same('contact[2]', pg_cf_number_form_name('contact', array(12 => 'Contact'), array(30)));
	pg_assert_same('Form', pg_cf_number_form_name('  ', array(), array()));
}

// The widget's name is shared only with its own pages: another form holding
// it numbers the widget's name too.
function test_custom_form_shared_name_held_by_stranger_numbers_the_group()
{
	pg_assert_same('Contact[2]', pg_cf_number_form_name('Contact', array(5 => 'Contact', 12 => 'Contact'), array(12, 30)));
}

// A widget never saved with a name has none: each page keeps its own.
function test_custom_form_shared_name_kept_without_a_save()
{
	pg_assert_same('', pg_cf_widget_form_name(array('regionType' => 'custom_form', 'form_source' => 'page')));
	pg_assert_same('', pg_cf_widget_form_name(array('form_name' => '   ')));
	pg_assert_same('', pg_cf_widget_form_name(null));
	pg_assert_same('Contact', pg_cf_widget_form_name(array('form_name' => ' Contact ')));
	pg_assert_same(100, mb_strlen(pg_cf_widget_form_name(array('form_name' => str_repeat('a', 140)))));
}

// The pages a widget stands on are the `_cf.ids` keys of its controls.
function test_custom_form_shared_name_widget_pages_from_ids()
{
	$tree = array('type' => 'semantic', 'props' => array('tag' => 'form'), 'children' => array(
		array('type' => 'semantic', 'props' => array('tag' => 'input', '_cf' => array('ids' => array('30' => 4, '12' => 3)))),
		array('type' => 'semantic', 'props' => array('tag' => 'textarea', '_cf' => array('ids' => array('12' => 5, '0' => 9)))),
		array('type' => 'semantic', 'props' => array('tag' => 'button')),
	));
	pg_assert_same(array(12, 30), pg_cf_widget_tree_page_ids($tree));
	pg_assert_same(array(), pg_cf_widget_tree_page_ids(array('type' => 'semantic', 'props' => array('_cf' => array('ids' => array())))));
}

// Page settings (Edit Page, the designer's Page Type pane) refuse a form name
// another form holds, but never the one the page's widget shares with its
// other pages: those pages hold it by the same widget.
function test_custom_form_shared_name_not_refused_by_page_settings()
{
	pg_assert_same(array(), pg_cf_form_name_held_by(array(30, 41), array(12, 30, 41)), 'the widget pages');
	pg_assert_same(array(5), pg_cf_form_name_held_by(array('5', 30), array(12, 30)), 'a stranger still holds it');
	pg_assert_same(array(5, 30), pg_cf_form_name_held_by(array(5, 30), array()), 'no widget shares it');

	$check = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/page_type_pane.php');
	pg_assert_true(strpos($check, 'pg_cf_form_name_held_by(') !== false, 'the form name check leaves the widget pages out');
}
