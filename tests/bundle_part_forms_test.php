<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the answers to the product forms of the products inside a
 * bundle (includes/fn/bundle_part_forms.php): which part's form an order
 * shows, in which order and how many times, who leaves the parts' answers
 * out, what a subscription's renewal, an exchange order and a changed cart do
 * with them, and that an order without them is shown as ever. No database
 * is reached.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/bundle_part_forms.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_form_uploads.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_follow.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/pack.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/orders.php');

function bundle_part_forms_test_source($file)
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
}

function bundle_part_forms_test_body($file, $function)
{
	$source = bundle_part_forms_test_source($file);
	$start = strpos($source, "\nfunction " . $function . '(');

	return ($start === false) ? '' : substr($source, $start, (int) strpos($source, "\n}\n", $start) - $start);
}

// A row of a line's contents as pg_order_form_part_contents() reads it.
function bundle_part_forms_test_row($id, $each, $type = 'One Form per Quantity', array $more = array())
{
	return $more + array('product_id' => (string) $id, 'quantity' => (string) $each, 'catalog_id' => (string) $id, 'name' => 'P' . $id,
		'short_description' => 'Product ' . $id, 'form_name' => '', 'form_quantity_type' => $type, 'recycled' => '0');
}

// Two cups in a set bought twice are four pieces, in the set's own order
// whatever the order of the answers.
function test_bundle_part_forms_count_over_the_line_in_the_sets_order()
{
	$parts = pg_order_form_parts_ordered(array(3 => 1, 9 => 4),
		array(bundle_part_forms_test_row(9, 2), bundle_part_forms_test_row(5, 1), bundle_part_forms_test_row(3, 1, 'One Form per Product')), 2);

	pg_assert_same(array(9, 3), array_column($parts, 'product_id'), 'the part nobody answered is not there');
	pg_assert_same(array(4, 2), array_column($parts, 'units'));
	pg_assert_same(array(4, 1), array_column($parts, 'pieces'));
	pg_assert_same(array(false, false), array_column($parts, 'gone'));
}

function test_bundle_part_forms_the_same_part_twice_is_one()
{
	$parts = pg_order_form_parts_ordered(array(9 => 6), array(bundle_part_forms_test_row(9, 2), bundle_part_forms_test_row(3, 1), bundle_part_forms_test_row(9, 1)), 2);

	pg_assert_same(1, count($parts));
	pg_assert_same(6, $parts[0]['units'], 'its pieces are counted together');
	pg_assert_same(6, $parts[0]['pieces']);
}

// An answer is never lost: a part that left the catalog, the Recycle Bin's
// and one the contents do not name are shown, said to be no longer sold.
function test_bundle_part_forms_a_part_no_longer_sold_keeps_its_answers()
{
	$parts = pg_order_form_parts_ordered(array(9 => 2, 5 => 1, 77 => 3), array(
		bundle_part_forms_test_row(9, 2, '', array('catalog_id' => null, 'name' => null, 'short_description' => null, 'form_name' => null, 'form_quantity_type' => null)),
		bundle_part_forms_test_row(5, 1, 'One Form per Product', array('recycled' => '1'))), 1);

	pg_assert_same(array(9, 5, 77), array_column($parts, 'product_id'));
	pg_assert_same(array(true, true, true), array_column($parts, 'gone'));
	pg_assert_same(array(2, 1, 3), array_column($parts, 'pieces'));
	pg_assert_same(lang('A removed product'), pg_order_part_form_name($parts[0], true));
	pg_assert_contains('P5', pg_order_part_form_name($parts[1], true));
	pg_assert_same(lang(array('string' => '{var:1} (no longer sold)', 'vars' => array('Blue mug'))),
		pg_order_part_form_name(array('title' => 'Blue mug', 'code' => '', 'gone' => true), true), 'a deleted part goes by the name it was sold under');
	pg_assert_true(pg_order_part_form_name($parts[1], true) !== pg_order_part_form_name(array('gone' => false) + $parts[1], true), 'nothing says it is no longer sold');
}

function test_bundle_part_forms_no_answer_gives_no_part()
{
	pg_assert_same(array(), pg_order_form_parts_ordered(array(), array(bundle_part_forms_test_row(9, 2)), 2));
	pg_assert_same(array(), pg_order_form_parts_ordered(array(9 => 0), array(bundle_part_forms_test_row(9, 2)), 2));
	pg_assert_same(array(), pg_order_line_part_forms(array(7 => array('own' => 2, 'parts' => array())), 7, true));
	pg_assert_same(array(), pg_order_line_part_forms(array(), 7, true));
}

function test_bundle_part_forms_each_piece_is_headed()
{
	$forms = array(7 => array('own' => 0, 'parts' => pg_order_form_parts_ordered(array(9 => 2, 3 => 1),
		array(bundle_part_forms_test_row(9, 2, 'One Form per Quantity', array('form_name' => 'Cup form')), bundle_part_forms_test_row(3, 1, 'One Form per Product')), 1)));
	$rows = pg_order_line_part_forms($forms, 7, true);

	pg_assert_same(array(array(9, 1), array(9, 2), array(3, 1)), array_map(function ($row) { return array($row['part'], $row['piece']); }, $rows));
	pg_assert_contains('P9', $rows[0]['legend'], 'the staff read the code');
	pg_assert_contains(lang(array('string' => '{var:1} of {var:2}', 'vars' => array(2, 2))), $rows[1]['legend']);
	pg_assert_true(strpos($rows[2]['legend'], '(' . lang(array('string' => '{var:1} of {var:2}', 'vars' => array(1, 1)))) === false, 'a single form has no number');

	$rows = pg_order_line_part_forms($forms, 7, false);
	pg_assert_contains('Cup form', $rows[0]['legend']);
	pg_assert_true(strpos($rows[0]['legend'], 'P9') === false, 'the buyer does not read the code');
}

// The layouts get the very item they got before when no part was answered.
function test_bundle_part_forms_a_line_without_them_reaches_a_layout_as_it_came()
{
	$item = array('id' => 7, 'form' => true, 'forms' => array(array('quantity_number' => 1, 'fields' => array())), 'form_title' => 'Own', 'number_of_forms' => 1);

	pg_assert_same($item, pg_order_line_with_part_reviews($item, array(7 => array('own' => 1, 'parts' => array()))));
	pg_assert_same($item, pg_order_line_with_part_reviews($item, array()));
}

function test_bundle_part_forms_several_values_of_a_field_are_joined()
{
	$row = array('form_field_id' => '4', 'data' => 'Red', 'type' => 'standard', 'label' => 'Colour');
	$fields = pg_order_part_answers_by_field(array($row, array('data' => 'Blue') + $row, array('form_field_id' => '5', 'data' => 'Ada') + $row));

	pg_assert_same(array('Red, Blue', 'Ada'), array_column($fields, 'data'));
	pg_assert_same(array(2, 1), array_column($fields, 'number_of_values'));
}

function test_bundle_part_forms_pack_puts_them_in_the_parts_line()
{
	$answer = function ($text) { return array(array('label' => 'Engraving', 'data' => $text, 'type' => 'standard')); };
	$lines = array(
		array('product_id' => 9, 'items' => array(7)),
		array('product_id' => 3, 'items' => array(7)),
	);
	$forms = pg_pack_line_forms($lines, array(7 => array('count' => 1, 'forms' => array(1 => $answer('own')), 'parts' => array(
		3 => array('count' => 1, 'forms' => array(1 => $answer('card'))),
		88 => array('count' => 1, 'forms' => array(1 => $answer('gone')))))));

	pg_assert_same(array(1 => $answer('own'), 2 => $answer('gone')), $forms[0]['forms'], 'a part without a line is not lost');
	pg_assert_same(array(1 => $answer('card')), $forms[1]['forms']);
}

// -- the cart -----------------------------------------------------------------

function bundle_part_forms_test_cart()
{
	$pdo = new PDO('sqlite::memory:');
	$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
	$pdo->exec('CREATE TABLE form_data (id INTEGER PRIMARY KEY, order_item_id INTEGER, form_id INTEGER DEFAULT 0, form_field_id INTEGER, quantity_number INTEGER, part_product_id INTEGER DEFAULT 0, data TEXT)');
	$pdo->exec('CREATE TABLE order_items (id INTEGER, product_id INTEGER)');
	$pdo->exec('CREATE TABLE product_bundle_items (bundle_id INTEGER, product_id INTEGER, quantity INTEGER)');
	$pdo->exec('INSERT INTO order_items VALUES (7, 50), (8, 50)');
	$pdo->exec('INSERT INTO product_bundle_items VALUES (50, 9, 2), (50, 3, 1)');

	foreach (array(7, 8) as $item) {
		foreach (array(0 => 3, 9 => 6, 3 => 3, 88 => 1) as $part => $pieces) {
			for ($piece = 1; $piece <= $pieces; $piece++) {
				$pdo->exec("INSERT INTO form_data (order_item_id, form_field_id, quantity_number, part_product_id, data) VALUES ($item, " . ($part + 100) . ", $piece, $part, '$part-$piece')");
			}
		}
	}

	return $pdo;
}

function bundle_part_forms_test_left(PDO $pdo, $item)
{
	return $pdo->query('SELECT data FROM form_data WHERE order_item_id = ' . (int) $item . ' ORDER BY part_product_id, quantity_number')->fetchAll(PDO::FETCH_COLUMN);
}

// Two sets left of three: the cup, two in a set, keeps four pieces, not two.
function test_bundle_part_forms_a_lowered_quantity_counts_a_parts_own_pieces()
{
	$pdo = bundle_part_forms_test_cart();
	$pdo->exec('DELETE FROM form_data WHERE ' . pg_pfu_units_above_where(7, 2, true));

	pg_assert_same(array('0-1', '0-2', '3-1', '3-2', '9-1', '9-2', '9-3', '9-4'), bundle_part_forms_test_left($pdo, 7), 'a part the set holds no more has none left');
	pg_assert_same(13, count(bundle_part_forms_test_left($pdo, 8)), 'another line was touched');

	pg_assert_same("(form_data.order_item_id = '7') AND (form_data.quantity_number > '2')", pg_pfu_units_above_where(7, 2), 'before the upgrade as ever');

	$drop = bundle_part_forms_test_body('includes/fn/product_form_uploads.php', 'pg_pfu_drop_units_above');
	pg_assert_contains("pg_pfu_units_above_where(\$order_item_id, \$quantity, pg_schema_has('form_data', 'part_product_id'))", $drop);
	pg_assert_contains("pg_pfu_units_above_where(\$order_item_id, \$quantity, pg_schema_has('form_data', 'part_product_id'))",
		bundle_part_forms_test_body('includes/fn/product_form_uploads.php', 'pg_pfu_remove_unit_files'), 'the files go by the same rule');
}

// The classic cart writes the line's own form again: the parts' stay.
function test_bundle_part_forms_a_cart_save_leaves_them()
{
	$pdo = bundle_part_forms_test_cart();
	$pdo->exec('DELETE FROM form_data WHERE ' . pg_pfu_reset_where(7, array(), 3, false, true));

	pg_assert_same(10, count(bundle_part_forms_test_left($pdo, 7)));
	pg_assert_false(strpos(pg_pfu_reset_where(7, array(), 3), 'part_product_id'), 'asked before the upgrade');
}

function test_bundle_part_forms_a_posted_piece_counts_by_the_part()
{
	pg_assert_true(pg_pfu_unit_in_line(4, 2, 'One Form per Quantity', 2));
	pg_assert_false(pg_pfu_unit_in_line(5, 2, 'One Form per Quantity', 2));
	pg_assert_false(pg_pfu_unit_in_line(2, 2, 'One Form per Product', 2));
	pg_assert_false(pg_pfu_unit_in_line(3, 2, 'One Form per Quantity'));
	pg_assert_false(pg_pfu_unit_in_line(1, 0, 'One Form per Quantity', 2));
}

// -- orders that follow -------------------------------------------------------

function test_bundle_part_forms_a_renewal_copies_the_part()
{
	pg_assert_same(2, substr_count(pg_subscription_renewal_answers_sql(true), 'part_product_id'), 'written and read');
	pg_assert_false(strpos(pg_subscription_renewal_answers_sql(false), 'part_product_id'));

	foreach (array('includes/fn/subscription_renewal.php', 'includes/fn/order_follow.php') as $file) {
		pg_assert_contains("pg_subscription_renewal_answers_sql(pg_schema_has('form_data', 'part_product_id'))", bundle_part_forms_test_source($file), $file);
	}
}

// The second of two sets goes again: its cups were pieces 3 and 4.
function test_bundle_part_forms_an_order_that_follows_takes_the_pieces_of_its_bundles()
{
	pg_assert_same(array(3 => 1, 4 => 2), pg_order_follow_part_pieces(array(2 => 1), 2));
	pg_assert_same(array(1 => 1, 2 => 2), pg_order_follow_part_pieces(array(1 => 1, 2 => 2), 1));
	pg_assert_same(array(), pg_order_follow_part_pieces(array(), 3));
}

// -- who reads what -----------------------------------------------------------

// These read a line's own form: a part's answer there would be a guest's
// name, a return's detail or the label of another product.
function test_bundle_part_forms_readers_of_a_lines_own_form_leave_them_out()
{
	foreach (array(
		'pg_order_line_product_form_fields' => 'includes/fn/order_completion.php',
		'pg_check_in_with_names' => 'includes/fn/event_check_in.php',
		'pg_check_in_search_where' => 'includes/fn/event_check_in_list.php',
		'pg_event_tickets_page_guests' => 'includes/fn/event_tickets_page.php',
		'pg_return_pieces_lines' => 'includes/fn/return_pieces.php',
		'pg_order_line_answers_read' => 'includes/fn/order_line_answers.php',
		'pg_product_form_order_answered' => 'includes/fn/product_form_pieces.php',
		'pg_pfu_copy_to_submission' => 'includes/fn/product_form_uploads.php',
		'pg_cart_form_answers' => 'includes/fn/cart_form_reads.php',
	) as $function => $file) {
		pg_assert_contains('pg_form_data_part_sql(0', bundle_part_forms_test_body($file, $function), $function);
	}
}

function test_bundle_part_forms_every_page_of_an_order_shows_them()
{
	foreach (array('view_order.php', 'print_order.php', 'print_packing_slip.php', 'get_order_receipt.php', 'get_order_receipt_in_plain_text.php',
		'get_view_order_screen_content.php', 'includes/fn/widgets_lists_order.php') as $file) {
		pg_assert_contains('pg_order_form_parts(', bundle_part_forms_test_source($file), $file);
	}
}

function test_bundle_part_forms_the_api_names_the_part()
{
	$row = array('order_item_id' => '7', 'part_product_id' => '0', 'quantity_number' => '1', 'form_field_id' => '3', 'name' => 'text', 'label' => 'Text', 'data' => 'Own',
		'file_id' => '0', 'file_name' => null, 'file_size' => null, 'file_type' => null, 'part_code' => null, 'part_title' => null);
	$answers = api_order_item_answers_present(array($row, array('part_product_id' => '9', 'part_code' => 'CUP', 'part_title' => 'Cup', 'form_field_id' => '4', 'data' => 'Ada') + $row), 'https://shop.example/');

	pg_assert_same(null, $answers[7][0]['part'], 'the line\'s own form');
	pg_assert_same(9, $answers[7][1]['part']['product_id']);
	pg_assert_same(array('Own', 'Ada'), array_column($answers[7], 'value'));
	pg_assert_same('OrderAnswerPart?', api_order_schema()['items'][0]['answers'][0]['part']);
	pg_assert_same(array('product_id', 'name', 'product_title'), array_keys(api_order_answer_part_schema()));
	pg_assert_same(array('product_id' => 9, 'name' => 'CUP', 'product_title' => 'Cup'), $answers[7][1]['part']);
}

// -- the column ---------------------------------------------------------------

function test_bundle_part_forms_column_is_the_same_in_the_step_and_a_new_site()
{
	$step = bundle_part_forms_test_body('includes/migrations/2026.11.0.php', 'upgrade_2026_11_0_form_data_part');
	pg_assert_contains("'part_product_id' => \"INT UNSIGNED NOT NULL DEFAULT 0\"", $step);
	pg_assert_contains("install_add_columns_instant('form_data', \$columns)", $step);

	$baseline = bundle_part_forms_test_source('includes/install/baseline.sql');
	$table = substr($baseline, (int) strpos($baseline, 'CREATE TABLE `form_data` ('), 3000);
	$table = substr($table, 0, (int) strpos($table, 'PRIMARY KEY'));
	pg_assert_true((bool) preg_match('/`part_product_id` int\(10\) unsigned NOT NULL DEFAULT 0,\s*$/', $table), 'last of the columns');
}
