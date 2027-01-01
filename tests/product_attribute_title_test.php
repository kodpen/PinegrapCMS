<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for an attribute's shown title (includes/fn/product_attributes.php):
 * the label, or the name without one, and the "Title: option" line the
 * packing list and the pick list print.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/variant_set_whole.php');

function test_product_attribute_title()
{
	pg_assert_same('Colour', pg_product_attribute_title('Colour', 'color'), 'a label is the title');
	pg_assert_same('color', pg_product_attribute_title('', 'color'), 'no label gives the name');
	pg_assert_same('color', pg_product_attribute_title('   ', ' color '), 'a label of spaces only gives the name');
	pg_assert_same('Color:', pg_product_attribute_title('Color:', 'color'), 'a label keeps its closing colon for the layouts');
	pg_assert_same('Size', pg_product_attribute_title(' Size ', 'size'), 'the label is trimmed');
	pg_assert_same('', pg_product_attribute_title(null, null), 'neither gives nothing');
}

function test_product_attribute_choice_text()
{
	pg_assert_same('Color: Green', pg_product_attribute_choice_text('Color:', 'color', 'Green'), 'a closing colon is cut once');
	pg_assert_same('Size: M', pg_product_attribute_choice_text('Size', 'size', 'M'), 'a label without a colon');
	pg_assert_same('size: S', pg_product_attribute_choice_text('', 'size', 'S'), 'no label prints the name');
	pg_assert_same('size: S', pg_product_attribute_choice_text('  ', 'size', 'S'), 'a label of spaces only prints the name');
	pg_assert_same('Color: Green', pg_product_attribute_choice_text('Color : ', 'color', 'Green'), 'spaces around the colon go too');
	pg_assert_same('S', pg_product_attribute_choice_text('', '', 'S'), 'no title prints the option alone');
}

// The readers that cannot run without a database take the title from the
// helper too: a label of spaces only shows the name there as everywhere.
function test_product_attribute_title_readers()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/changes.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/translate/store.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/translate/extract.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/translate/content.php');
	require_once(__DIR__ . '/helpers/source_reader.php');

	pg_assert_contains('pg_product_attribute_title(', pg_test_function_source('pg_variant_whole_shop'), 'a variant set names an attribute by its title, on the Workspace card and in a refusal');
	pg_assert_contains('pg_product_attribute_title(', pg_test_function_source('pg_tr_extract_catalog'), 'translation offers the title the product page shows');
}

// The attributes list says a label of spaces only is none: the shop shows
// the name.
function test_product_attribute_list_blank_label()
{
	$row = array('id' => 4, 'name' => 'Size', 'label' => '   ', 'options' => array('S'), 'created_timestamp' => 1700000000, 'last_modified_timestamp' => 1700000000, 'created_username' => '', 'last_modified_username' => '');
	$cells = pg_product_attribute_list_cells($row, pg_product_attribute_edit_columns());

	pg_assert_contains('No Label', $cells['label']['html'], 'a label of spaces only is said to be missing');
}
