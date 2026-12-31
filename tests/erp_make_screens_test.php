<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the screens of a make: how the typed form is read, which box a
 * refusal is shown on, what the list's cells say, and that the stock screens
 * lead to the make (includes/erp/make_screen.php, includes/fn/erp_make_list.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once dirname(__DIR__) . '/pinegrap/includes/erp/bootstrap.php';
require_once dirname(__DIR__) . '/pinegrap/includes/erp/make_screen.php';
require_once dirname(__DIR__) . '/pinegrap/includes/fn/erp_make_list.php';
require_once __DIR__ . '/helpers/source_reader.php';

function test_erp_make_form_line_writes_a_stored_quantity_as_the_box_is_read()
{
	$line = erp_make_form_line(array('product_id' => 7, 'product_name' => ' Flour ', 'quantity' => 1.125), true);

	pg_assert_same(7, $line['product_id']);
	pg_assert_same('Flour', $line['product_name']);
	// 1.125 read back with a decimal comma would be 1125.
	pg_assert_same('1,125', $line['quantity']);
	pg_assert_same('1.125', erp_make_form_line(array('quantity' => 1.125), false)['quantity']);

	$typed = erp_make_form_line(array('product_id' => '7', 'quantity' => '1.125'));
	pg_assert_same('1.125', $typed['quantity'], 'What was typed comes back as it was typed');
	pg_assert_same(array('product_id' => 0, 'product_name' => '', 'quantity' => ''), erp_make_form_line(array('product_id' => array(1), 'quantity' => array(2))));
}

function test_erp_make_form_lines_keep_what_was_typed_over_what_was_given()
{
	$given = array(array('product_id' => 1, 'product_name' => 'Flour', 'quantity' => '2'));

	pg_assert_same('2', erp_make_form_lines('', $given)[0]['quantity']);
	pg_assert_same('5', erp_make_form_lines(array(4 => array('quantity' => '5')), $given)[0]['quantity']);
	pg_assert_same(1, count(erp_make_form_lines(null)), 'An empty form has a row to type in');
}

// The sizes of a set share one name: three equal rows came back.
function test_erp_make_form_row_carries_the_products_code()
{
	$liveform = new class {
		public function output_field($field)
		{
			return '';
		}
	};
	$row = erp_make_form_line_row($liveform, 'in', 0, array('product_id' => 7, 'product_name' => 'Soap', 'quantity' => '2', 'product_code' => 'SOAP-"L"'));

	pg_assert_contains('data-erp-sku="SOAP-&quot;L&quot;"', $row);
	pg_assert_false(strpos(erp_make_form_line_row($liveform, 'in', '__INDEX__', erp_make_form_line(array())), 'data-erp-sku'), 'an empty row has none');
	pg_assert_contains('erp_make_form_codes(', pg_test_function_source('erp_make_form_card'));
}

function test_erp_make_form_refuses_a_name_that_was_not_picked_only_when_it_is_saved()
{
	$typed = array(array('product_id' => '0', 'product_name' => 'Flo', 'quantity' => ''), array('product_id' => '0', 'product_name' => '', 'quantity' => ''));

	pg_assert_same(array('?', ''), array_column(erp_make_form_input_lines($typed, true), 'quantity'));
	pg_assert_same(array('', ''), array_column(erp_make_form_input_lines($typed, false), 'quantity'));
	pg_assert_same(array(), erp_make_form_input_lines('x', true));
}

function test_erp_make_form_input_keeps_a_date_that_is_none_for_the_check_to_refuse()
{
	pg_assert_same('', erp_make_form_input(array('make_date' => ''), true)['make_date']);
	pg_assert_same('?', erp_make_form_input(array('make_date' => '99/99/2026'), true)['make_date']);
	pg_assert_same('2026-01-02', erp_make_form_input(array('make_date' => prepare_form_data_for_output('2026-01-02', 'date', false)), true)['make_date']);
	pg_assert_same('', erp_make_form_input(array('make_date' => array('x'), 'share_by' => array('x')), true)['share_by']);
}

function test_erp_make_form_cut_by_the_server_is_seen()
{
	pg_assert_true(erp_make_form_cut(array('out' => array())));
	pg_assert_false(erp_make_form_cut(array('lines_end' => '1')));
}

function test_erp_make_refusal_is_shown_on_the_box_it_is_about()
{
	$input = array(
		'out' => array(array('product_id' => 1, 'quantity' => '2'), array('product_id' => 0, 'quantity' => ''), array('product_id' => 0, 'quantity' => '?')),
		'in' => array(array('product_id' => 2, 'quantity' => '1'), array('product_id' => 2, 'quantity' => '3')),
	);

	pg_assert_same('out[0][quantity]', erp_make_form_refused_box($input, 'out', 1));
	pg_assert_same('out[2][product_name]', erp_make_form_refused_box($input, 'out', 0), 'An empty row is no product to choose');
	pg_assert_same('in[1][quantity]', erp_make_form_refused_box($input, 'in', 2), 'The second entry of a product twice');
	pg_assert_same('make_date', erp_make_form_refused_box($input, 'make_date', 0));
	pg_assert_same('', erp_make_form_refused_box($input, 'in', 0), 'A side without products names no box');
	pg_assert_same('', erp_make_form_refused_box($input, 'currency', 0));
}

function test_erp_make_unit_cost_is_exact_and_safe_without_a_quantity()
{
	pg_assert_same(erp_price_from_units(erp_stock_cost_kept(1000 * 10000 / 3), 6), erp_make_unit_cost(1000, 3));
	pg_assert_same(erp_price_from_units(0, 6), erp_make_unit_cost(1000, 0));
}

function test_erp_make_list_cell_names_the_first_products_and_counts_the_rest()
{
	$items = array();

	foreach (array('Flour', 'Sugar', 'Yeast', 'Salt') as $index => $name) {
		$items[] = array('product_name' => $name, 'quantity' => ($index + 1) . '.0000');
	}

	pg_assert_same('1 × Flour', pg_erp_make_list_products_text(array_slice($items, 0, 1)));
	pg_assert_same('1 × Flour, 2 × Sugar ' . lang(array('string' => 'and {var:1} more', 'vars' => 2)), pg_erp_make_list_products_text($items));
	pg_assert_same('', pg_erp_make_list_products_text(array()));
}

function test_erp_make_list_reads_only_its_own_filters()
{
	pg_assert_same('cancelled', pg_erp_make_list_filter('cancelled'));
	pg_assert_same('', pg_erp_make_list_filter("done' OR 1"));
	pg_assert_same('', pg_erp_make_list_filter(array('done')));
	pg_assert_same('12/3', pg_erp_make_list_day_term('12/3'));
	pg_assert_same('', pg_erp_make_list_day_term('flour'));
}

function test_erp_make_screens_are_gated_and_reached()
{
	$source = function ($file) {
		return (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
	};
	$form = $source('add_erp_make.php');
	$one = $source('erp_make.php');

	foreach (array($form, $one, $source('erp_makes.php')) as $screen) {
		pg_assert_true(strpos($screen, 'validate_erp_access($user)') !== false);
	}

	pg_assert_true(strpos($form, "!validate_erp_access(\$user, 'write')") !== false, 'Who may only look gets no form');
	pg_assert_true(strpos($form, 'validate_token_field()') < strpos($form, "isset(\$_POST['preview'])"), 'The preview asks for the token too');
	pg_assert_true(strpos($one, 'pg-button-danger" data-confirm-content=') !== false, 'Undo asks first');
	pg_assert_true(strpos($source('erp_stock.php'), 'href="erp_makes.php"') !== false);
	pg_assert_true(strpos($source('erp_stock.php'), 'href="erp_make.php?id=') !== false);
	pg_assert_true(strpos($source('includes/fn/stock_moves.php'), 'erp_make.php?id=') !== false);
	pg_assert_true(strpos($source('includes/erp/audit.php'), "'erp_make.php?id='") !== false);
}

function test_erp_make_screens_say_what_went_to_waiting_orders()
{
	// Undoing brings the goods used back, saving brings the goods made in.
	foreach (array('add_erp_make.php' => '$liveform_make', 'erp_make.php' => '$liveform') as $screen => $form) {
		pg_assert_contains("foreach (erp_stock_waiting_notices() as \$stock_notice) {\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $screen), $screen);
		pg_assert_contains($form . '->add_notice($stock_notice);', (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $screen), $screen);
	}
}

function test_erp_make_screens_say_the_shortage_a_line_at_a_time()
{
	// The form's warning takes one text: a list of them would read "Array".
	foreach (array('add_erp_make.php', 'erp_make.php') as $screen) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $screen);
		pg_assert_contains('->add_warning($stock_warning);', $source, $screen);
		pg_assert_true(strpos($source, 'add_warning(erp_stock_shortage_texts(') === false, $screen);
	}
}

function test_erp_make_screens_tell_the_sizes_of_one_name_apart_by_their_code()
{
	// The sizes of a set share their name; only the code says which is which.
	$tins = array(
		array('product_id' => 1, 'product_name' => 'Wall paint', 'product_code' => 'PAINT-1', 'quantity' => '1.0000', 'cost_total' => 100, 'unit_cost' => '1.00'),
		array('product_id' => 2, 'product_name' => 'Wall paint', 'product_code' => 'PAINT-10', 'quantity' => '1.0000', 'cost_total' => 1000, 'unit_cost' => '10.00'),
	);

	pg_assert_same('1 × Wall paint (PAINT-1), 1 × Wall paint (PAINT-10)', pg_erp_make_list_products_text($tins));

	pg_assert_contains("erp_line_code_html(\$item['product_code'] ?? '', \$item['product_name'])", pg_test_function_source('erp_make_items_table'), 'The lists of a make');

	// A product without a name is named by its code already; one deleted has none.
	$plain = array('product_id' => 3, 'product_name' => 'TINT', 'product_code' => 'TINT', 'quantity' => '1.0000', 'cost_total' => 0, 'unit_cost' => '0.00');
	pg_assert_same('1 × TINT', pg_erp_make_list_products_text(array($plain)));
	pg_assert_same('1 × TINT', pg_erp_make_list_products_text(array(array('product_code' => null) + $plain)));
	pg_assert_contains("array('expr' => 'p.name', 'in' => 'm.id IN (SELECT s.make_id FROM erp_make_items s INNER JOIN products p", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/erp_make_list.php'), 'A code typed in the search finds its makes');
	pg_assert_contains("erp_line_code_html(\$move['product_sku'], \$name)", (string) file_get_contents(PG_FUNCTIONS_DIR . '/erp_stock.php'), 'Stock movements');
}
