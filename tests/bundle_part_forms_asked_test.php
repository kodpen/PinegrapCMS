<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the product forms of the products inside a bundle on both Express
 * Orders (includes/fn/bundle_part_forms.php, express_order.php): which forms a
 * line asks, in which order and how often, that a line without such a part is
 * drawn as ever, which posted field is read, and that a part's answer is
 * written and cleared as the part's. No database is reached.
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

require_once(PG_FUNCTIONS_DIR . '/includes/fn/bundle_part_forms.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_form_uploads.php');

function bundle_part_forms_asked_test_source($file)
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
}

/** The part of a source file between two of its texts, each found once. */
function bundle_part_forms_asked_test_between($file, $from, $to)
{
	$code = bundle_part_forms_asked_test_source($file);
	pg_assert_same(1, substr_count($code, $from), $file . ': ' . $from);
	$code = substr($code, strpos($code, $from));

	return substr($code, 0, (int) strpos($code, $to));
}

function bundle_part_forms_asked_test_row($line, $part, $quantity, $kind = 'One Form per Quantity', $form_name = '')
{
	return array('order_item_id' => (string) $line, 'product_id' => (string) $part, 'quantity' => (string) $quantity,
		'name' => 'CODE' . $part, 'short_description' => 'Cup <' . $part . '>', 'form_name' => $form_name,
		'form_quantity_type' => $kind, 'form_label_column_width' => '');
}

function bundle_part_forms_asked_test_line($form = 1, $quantity = 2)
{
	return array('id' => '7', 'product_id' => '50', 'form' => (string) $form, 'quantity' => (string) $quantity, 'form_name' => 'Card',
		'form_title' => 'Card', 'form_quantity_type' => 'One Form per Product', 'form_label_column_width' => '20', 'submit_form' => '1');
}

/** A prepared field of a form as get_express_order.php hands it to a layout. */
function bundle_part_forms_asked_test_field($id, $type, $pieces)
{
	$field = array('id' => $id, 'name' => 'f' . $id, 'label' => 'Text ' . $id, 'type' => $type, 'required' => 1, 'information' => '',
		'size' => 0, 'maxlength' => 0, 'title' => '', 'title_label' => '', 'titles' => array(), 'files' => array(), 'file_box' => array(), 'file_line' => array());

	for ($piece = 1; $piece <= $pieces; $piece++) {
		$field['titles'][$piece] = array('title' => '', 'title_label' => '');
		$field['files'][$piece] = array();
		$field['file_box'][$piece] = ' accept=".png"';
		$field['file_line'][$piece] = '<small>2 MB</small>';
	}

	return $field;
}

// A set with no part that asks, and a product that is no set.
function test_bundle_part_forms_asked_a_line_without_them_is_as_ever()
{
	$line = bundle_part_forms_asked_test_line();

	pg_assert_same(array($line), pg_bundle_line_forms($line, array()), 'the line itself, untouched');
	pg_assert_same(array(), pg_bundle_line_forms(bundle_part_forms_asked_test_line(0), array()), 'no form');

	// A layout gets the item it always got.
	$prepared = $line + array('fields' => array(bundle_part_forms_asked_test_field(1, 'text box', 1)), 'number_of_forms' => 1);
	pg_assert_same($prepared, pg_bundle_line_forms_joined($line, array($prepared)));
	pg_assert_same($line, pg_bundle_line_forms_joined($line, array()));

	// The designed page, the fields a save reads and the prefill.
	pg_assert_same('', pg_bundle_item_part_forms_html(array('item_id' => 7, 'quantity' => 2, 'form' => 1), 'f'));
	pg_assert_same('', pg_bundle_item_part_forms_html(array('item_id' => 7, 'quantity' => 2, 'part_forms' => array()), 'f'));
	$field = array('id' => '1', 'name' => 'engraving', 'label' => 'Engraving');
	pg_assert_same($field, pg_bundle_form_field($field, $line));
	$answers = array(7 => array(1 => array(array('id' => 1))));
	pg_assert_same($answers, pg_bundle_part_form_answers($answers, array()));
	pg_assert_same(array(), pg_bundle_part_form_products(array()));
}

// A page that gives no box for a file field prints nothing in its place.
function test_bundle_part_forms_asked_the_template_draws_no_box_of_its_own()
{
	$item = bundle_part_forms_asked_test_line() + array('number_of_forms' => 1);
	$text = bundle_part_forms_asked_test_field(1, 'text box', 1);
	$with = render(array('template' => 'product_form.php', 'item' => $item + array('fields' => array($text, bundle_part_forms_asked_test_field(2, 'file upload', 1)))));
	$unknown = render(array('template' => 'product_form.php', 'item' => $item + array('fields' => array($text, bundle_part_forms_asked_test_field(2, 'no such type', 1)))));

	pg_assert_same($unknown, $with);
	pg_assert_contains('name="order_item_7_quantity_number_1_form_field_1"', $with);
}

// Two cups in a set bought twice: the cup's form four times, after the set's.
function test_bundle_part_forms_asked_order_and_count()
{
	$parts = pg_bundle_part_forms_grouped(array(
		bundle_part_forms_asked_test_row(7, 9, 1, 'One Form per Product', 'Tray form'),
		bundle_part_forms_asked_test_row(7, 3, 1),
		bundle_part_forms_asked_test_row(8, 3, 2),
		bundle_part_forms_asked_test_row(7, 3, 1),
	));
	pg_assert_same(array(7, 8), array_keys($parts));
	pg_assert_same(array(9, 3), array_keys($parts[7]), 'the order of the set, a product listed twice is one part');

	$forms = pg_bundle_line_forms(bundle_part_forms_asked_test_line(), $parts[7]);
	pg_assert_same(array('50', 9, 3), array_column($forms, 'product_id'));
	pg_assert_same(array(9, 3), array_column($forms, 'part_product_id'), 'the own form has no part');
	pg_assert_same(array('Card', 'Cup <9>: Tray form', 'Cup <3>'), array_column($forms, 'form_name'));
	pg_assert_same(array('7', '7', '7'), array_column($forms, 'id'));
	pg_assert_same(1, pg_product_form_pieces($forms[1]['form_quantity_type'], $forms[1]['quantity'], 0), 'asked once a line');
	pg_assert_same(4, pg_product_form_pieces($forms[2]['form_quantity_type'], $forms[2]['quantity'], 0));
	pg_assert_same(array('1', 0, 0), array_column($forms, 'submit_form'), 'a part updates no submitted form');

	// The set without a form of its own, and a part with no kind saved.
	$forms = pg_bundle_line_forms(bundle_part_forms_asked_test_line(0), array(3 => bundle_part_forms_asked_test_row(7, 3, 2, '')));
	pg_assert_same(1, count($forms));
	pg_assert_same('One Form per Product', $forms[0]['form_quantity_type']);
	pg_assert_same(array(9, 3), pg_bundle_part_form_products(array(7 => $parts[7], 8 => $parts[8])));
}

// form_data.quantity_number is a TINYINT: no piece past 100 is drawn or kept.
function test_bundle_part_forms_asked_no_piece_past_a_hundred()
{
	$form = pg_bundle_line_forms(bundle_part_forms_asked_test_line(0, 101), array(3 => bundle_part_forms_asked_test_row(7, 3, 2)));
	pg_assert_same(202, $form[0]['quantity']);
	pg_assert_same(100, min(100, pg_product_form_pieces('One Form per Quantity', 202, 0)));

	foreach (array('express_order.php' => 'foreach (pg_bundle_line_forms($order_item,', 'get_express_order.php' => 'foreach (pg_bundle_line_forms($order_item,') as $file => $from) {
		$block = bundle_part_forms_asked_test_between($file, $from, 'for ($quantity_number = 1;');
		pg_assert_true(preg_match('/\$number_of_forms = 100;/', $block) === 1, $file);
	}
}

// Which fields are read: those of the line's own form and of the parts the
// set holds now, by the product of the form; nothing goes by a posted name.
function test_bundle_part_forms_asked_only_the_fields_of_the_set_are_read()
{
	$pdo = new PDO('sqlite::memory:');
	$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
	$pdo->exec('CREATE TABLE products (id INTEGER, bundle INTEGER, form INTEGER)');
	$pdo->exec('CREATE TABLE product_bundle_items (id INTEGER PRIMARY KEY, bundle_id INTEGER, product_id INTEGER, quantity INTEGER)');
	$pdo->exec('CREATE TABLE form_fields (id INTEGER, product_id INTEGER, form_type TEXT)');
	// 50 a set, 51 one no longer sold as a set; 3 asks, 4 has its form off, 5 has a form without a field, 6 is in no set.
	$pdo->exec('INSERT INTO products VALUES (50, 1, 1), (51, 0, 1), (3, 0, 1), (4, 0, 0), (5, 0, 1), (6, 0, 1), (7, 0, 1)');
	$pdo->exec('INSERT INTO product_bundle_items (bundle_id, product_id, quantity) VALUES (50, 3, 2), (50, 4, 1), (50, 5, 1), (50, 7, 0), (51, 3, 1)');
	$pdo->exec("INSERT INTO form_fields VALUES (30, 3, 'product'), (40, 4, 'product'), (50, 5, 'custom'), (60, 6, 'product'), (70, 7, 'product')");

	list($joins, $where) = pg_bundle_part_asks_sql();
	pg_assert_same(array('50-3'), $pdo->query("SELECT product_bundle_items.bundle_id || '-' || products.id FROM product_bundle_items " . $joins . ' WHERE ' . $where)->fetchAll(PDO::FETCH_COLUMN));

	$block = bundle_part_forms_asked_test_between('express_order.php', 'foreach (pg_bundle_line_forms($order_item,', '// If shipping is enabled then deal with shipping');
	pg_assert_true(preg_match('/product_id = \?.*?db_q\(\$query, array\(\(string\) \$order_item\[\'product_id\'\]/s', $block) === 1, 'the fields of the form asked');
	pg_assert_contains('$form_fields[] = pg_bundle_form_field($row, $order_item);', $block);
	pg_assert_false(strpos($block, '$_POST'), 'a posted name is never looped over');
	pg_assert_contains("\$html_field_name = 'order_item_' . \$order_item['id'] . '_quantity_number_' . \$quantity_number . '_form_field_' . \$form_field['id'];", $block);
}

function test_bundle_part_forms_asked_an_answer_is_written_as_the_parts()
{
	$form = pg_bundle_line_forms(bundle_part_forms_asked_test_line(0), array(3 => bundle_part_forms_asked_test_row(7, 3, 2)));
	$field = pg_bundle_form_field(array('id' => '30', 'name' => 'engraving', 'label' => 'Engraving'), $form[0]);
	pg_assert_same(3, $field['part_product_id'], 'pg_pfu_keep() writes it');
	pg_assert_same('Cup <3>: Engraving', $field['label'], 'a message names the part');
	pg_assert_same('30', $field['id']);
	$field = pg_bundle_form_field(array('id' => '30', 'name' => 'engraving', 'label' => ' '), $form[0]);
	pg_assert_same('Cup <3>: engraving', $field['label']);

	$block = bundle_part_forms_asked_test_between('express_order.php', 'foreach (pg_bundle_line_forms($order_item,', '// If shipping is enabled then deal with shipping');
	pg_assert_same(substr_count($block, 'INSERT INTO form_data'), substr_count($block, 'type" . $pg_part_column . ")'), 'an INSERT without the part');
	pg_assert_same(2, substr_count($block, '?" . $pg_part_value . ")"'));
	pg_assert_contains('$number_of_forms) > 0, $pg_part);', $block);
	pg_assert_false(strpos($block, 'DELETE FROM form_data'), 'a clear beside pg_pfu_cart_reset()');
}

// A save clears one form of the line and no other.
function test_bundle_part_forms_asked_a_save_clears_its_own_form_alone()
{
	$pdo = new PDO('sqlite::memory:');
	$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
	$pdo->exec('CREATE TABLE form_data (order_item_id INTEGER, form_field_id INTEGER, quantity_number INTEGER, part_product_id INTEGER)');
	$rows = array('7-1-1-0', '7-30-1-3', '7-30-2-3', '7-31-1-3', '7-31-5-3', '7-40-1-9', '8-30-1-3');

	foreach ($rows as $row) {
		$pdo->exec('INSERT INTO form_data VALUES (' . str_replace('-', ',', $row) . ')');
	}

	// Field 31 is a File Upload: its file in a piece still asked stays.
	$pdo->exec('DELETE FROM form_data WHERE ' . pg_pfu_reset_where(7, array(31), 4, false, true, 3));
	pg_assert_same(array('7-1-1-0', '7-31-1-3', '7-40-1-9', '8-30-1-3'),
		$pdo->query("SELECT order_item_id || '-' || form_field_id || '-' || quantity_number || '-' || part_product_id FROM form_data ORDER BY rowid")->fetchAll(PDO::FETCH_COLUMN));
	pg_assert_same(pg_pfu_reset_where(7, array(31), 4, false, true), pg_pfu_reset_where(7, array(31), 4, false, true, 0), 'the own form as before');
}

// What a set holds no more goes with its files, before the save reads.
function test_bundle_part_forms_asked_answers_of_a_part_gone()
{
	$code = bundle_part_forms_asked_test_source('includes/fn/bundle_part_forms.php');
	$drop = substr($code, strpos($code, 'function pg_bundle_part_answers_gone_drop('));
	$drop = substr($drop, 0, strpos($drop, "\n}\n"));
	pg_assert_contains('(form_data.part_product_id > 0)', $drop, 'the own form is not touched');
	pg_assert_contains('pg_bundle_part_asks_sql()', $drop, 'the rule of what is asked');
	pg_assert_true(strpos($drop, 'pg_pfu_remove_files_where($gone)') < strpos($drop, 'DELETE FROM form_data WHERE " . $gone'), 'the file first');

	$page = bundle_part_forms_asked_test_source('express_order.php');
	pg_assert_true(strpos($page, 'pg_bundle_part_answers_gone_drop($order_id);') < strpos($page, 'foreach (pg_bundle_line_forms('));
}

// A custom layout prints one field as it is: every form, each with its title.
function test_bundle_part_forms_asked_a_custom_layout_gets_them_as_one()
{
	$line = bundle_part_forms_asked_test_line();
	$forms = pg_bundle_line_forms($line, pg_bundle_part_forms_grouped(array(bundle_part_forms_asked_test_row(7, 3, 1)))[7]);

	foreach ($forms as $key => $form) {
		$pieces = $key ? 2 : 1;
		$forms[$key] = array('number_of_forms' => $pieces, 'fields' => array(
			bundle_part_forms_asked_test_field(30 + $key, 'text box', $pieces), bundle_part_forms_asked_test_field(40 + $key, 'file upload', $pieces))) + $form;
	}

	$item = pg_bundle_line_forms_joined($line, $forms);
	pg_assert_same('50', $item['product_id'], 'the layout still gets the line');
	pg_assert_same(1, $item['number_of_forms']);
	pg_assert_same(1, count($item['fields']));

	$html = render(array('template' => 'product_form.php', 'item' => $item));
	$found = preg_match_all('/<input[^>]*\sname="order_item_7_quantity_number_(\d+)_form_field_(\d+)"/', $html, $names, PREG_SET_ORDER);
	pg_assert_same(6, $found);
	pg_assert_same(array('1-30', '1-40', '1-31', '1-41', '2-31', '2-41'), array_map(function ($name) { return $name[1] . '-' . $name[2]; }, $names));
	pg_assert_contains('Cup &lt;3&gt; (1 of 2)', (string) preg_replace(array('/\s+/', '/\( /'), array(' ', '('), $html));
	pg_assert_false(strpos($html, 'Cup <3>'), 'the name is escaped');
	pg_assert_same(3, substr_count($html, 'type="file"'));

	// A file kept already is not asked again, and its line stands by the box.
	$field = bundle_part_forms_asked_test_field(41, 'file upload', 2);
	$field['files'][1] = array('html' => '<p>photo.png</p>');
	$boxes = pg_bundle_form_file_html(7, $field);
	pg_assert_contains('<p>photo.png</p>', $boxes[1]);
	pg_assert_false(strpos($boxes[1], ' required'));
	pg_assert_contains(' required', $boxes[2]);
	pg_assert_contains('accept=".png"', $boxes[2]);
}

// A product's own form with a file field: the generated layout and one that
// draws the field get the form with its box; a layout file without a place
// for it (the starter site's) gets the whole form drawn.
function test_bundle_part_forms_asked_a_file_field_is_drawn_by_every_layout()
{
	$line = bundle_part_forms_asked_test_line(1, 2);
	$form = array('number_of_forms' => 2, 'fields' => array(
		bundle_part_forms_asked_test_field(30, 'text box', 2), bundle_part_forms_asked_test_field(40, 'file upload', 2))) + $line;

	$drawn = pg_bundle_line_forms_joined($line, array($form));
	pg_assert_same(2, $drawn['number_of_forms']);
	pg_assert_same(array(1, 2), array_keys($drawn['fields'][1]['file_html']));
	pg_assert_same(2, substr_count(render(array('template' => 'product_form.php', 'item' => $drawn)), 'type="file"'));

	$joined = pg_bundle_line_forms_joined($line, array($form), false);
	pg_assert_same(array('information'), array_column($joined['fields'], 'type'), 'every layout prints this field as it is');
	pg_assert_same(1, $joined['number_of_forms']);
	pg_assert_contains('name="order_item_7_quantity_number_2_form_field_40"', $joined['fields'][0]['information']);
	pg_assert_contains('name="order_item_7_quantity_number_2_form_field_30"', $joined['fields'][0]['information']);

	// A form without a file field stays the layout's own on such a page too.
	$plain = array('number_of_forms' => 2, 'fields' => array(bundle_part_forms_asked_test_field(30, 'text box', 2))) + $line;
	pg_assert_same($plain, pg_bundle_line_forms_joined($line, array($plain), false));

	foreach (array('248', '256', '476', '497') as $page) {
		pg_assert_false(pg_pfu_layout_text_draws_boxes(bundle_part_forms_asked_test_source('data/backups/english_default/layouts/' . $page . '.php')), $page);
	}

	pg_assert_true(pg_pfu_layout_text_draws_boxes("<?php case 'file upload': ?>"));
	pg_assert_true(pg_pfu_layout_text_draws_boxes("render(array('template' => 'product_form.php'))"));

	foreach (array('get_express_order.php', 'get_shopping_cart.php') as $page) {
		pg_assert_contains('pg_bundle_line_forms_joined($pg_line, $pg_line_forms, $pg_layout_file_boxes ?? true)', bundle_part_forms_asked_test_source($page));
	}
}

// The contents of the sets are read once a page, never in the loop of lines.
function test_bundle_part_forms_asked_the_sets_are_read_once()
{
	foreach (array('express_order.php' => 1, 'get_express_order.php' => 2, 'includes/fn/widgets_cart.php' => 2,
		'shopping_cart.php' => 1, 'get_shopping_cart.php' => 2, 'cart_action.php' => 1) as $file => $times) {
		pg_assert_same($times, substr_count(bundle_part_forms_asked_test_source($file), 'pg_bundle_order_part_forms('), $file . ' (system and custom layout are two pages)');
	}
}
