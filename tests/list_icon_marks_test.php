<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the icon font words of the products, contacts and submitted
 * forms lists: a Material Icons element holds its icon's name as text, so a
 * mark carries a name of its own (Yes) and the icon before a filter is hidden
 * from screen readers, the filter's list being named by itself.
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

require_once(PG_FUNCTIONS_DIR . '/product_builder.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_view_export.php');

foreach (array('BASE_CURRENCY_SYMBOL' => '$') as $list_icon_marks_name => $list_icon_marks_value) {
	if (!defined($list_icon_marks_name)) {
		define($list_icon_marks_name, $list_icon_marks_value);
	}
}

function list_icon_marks_enabled_cell($enabled)
{
	$cells = pg_pb_list_cells(array(
		'short_description' => 'Mug', 'enabled' => $enabled, 'price' => '1250',
		'inventory' => '0', 'inventory_quantity' => '0',
	));

	return $cells['enabled']['html'];
}

function test_list_icon_marks_enabled_product_reads_yes()
{
	$html = list_icon_marks_enabled_cell('1');

	pg_assert_same('<span class="material-icons" role="img" aria-label="' . h(lang('Yes')) . '">task_alt</span>', $html);
	pg_assert_same(lang('Yes'), pg_list_view_export_text($html), 'the exported cell reads Yes too');
	pg_assert_same('', list_icon_marks_enabled_cell('0'), 'a product that is off has no mark');
}

// Every icon font element of the three screens is either named or hidden.
function test_list_icon_marks_no_bare_icon_word()
{
	foreach (array('product_builder.php' => 1, 'view_contacts.php' => 3, 'view_submitted_forms.php' => 2) as $path => $count) {
		$source = file_get_contents(PG_FUNCTIONS_DIR . '/' . $path);

		pg_assert_same($count, preg_match_all('/<\w+ class="[^"]*\bmaterial-(?:icons|symbols)[^>]*>/', $source, $matches), $path . ': icon font elements');

		foreach ($matches[0] as $tag) {
			pg_assert_true(
				(strpos($tag, ' aria-hidden="true"') !== false) || (strpos($tag, ' role="img" aria-label="') !== false),
				$path . ': read as its icon word: ' . $tag
			);
		}
	}
}

// The hidden icon label no longer names anything, so each list names itself.
function test_list_icon_marks_filters_keep_their_name()
{
	$fields = array(
		'view_contacts.php' => array('contact_group' => 'Group', 'filter' => 'Content that viewed'),
		'view_submitted_forms.php' => array('custom_form' => 'Custom Form', 'custom_form_fake' => 'Custom Form'),
	);

	foreach ($fields as $path => $names) {
		$source = file_get_contents(PG_FUNCTIONS_DIR . '/' . $path);

		foreach ($names as $id => $name) {
			pg_assert_same(1, preg_match('/<select id="' . $id . '"[^>]*/', $source, $match), $path . ': ' . $id);
			pg_assert_contains("aria-label=\"' . h(lang('" . $name . "')) . '\"", $match[0], $path . ': ' . $id . ' is named');
		}
	}
}
