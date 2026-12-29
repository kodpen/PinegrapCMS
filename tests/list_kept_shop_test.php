<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A save of a product's options or pictures, of a product group's attributes,
 * of a product's place in the catalog or of a record's answer keeps what was
 * there when the database refuses a new row, and writes the same rows as
 * before when it does not. An empty list still empties it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// Runs $script, which echoes a list of test_kept(), and compares each with
// what a save that goes through leaves in $saved.
function _test_list_shop($script, $saved, $what)
{
	$answers = pg_test_php_run('define("PG_FUNCTIONS_DIR", $pg_dir); require ' . var_export(__DIR__ . '/helpers/list_half_world.php', true) . ";\n" . $script);

	if ($answers === null) {
		return;
	}

	pg_assert_true(!isset($answers['error']), $what . ': ' . json_encode($answers));

	foreach ($saved as $index => $rows) {
		$answer = $answers[$index] ?? array();
		$name = $what . ' ' . $index;
		pg_assert_same($rows, $answer['saved'] ?? null, $name . ': a save that goes through');
		pg_assert_same($answer['start'] ?? null, $answer['refused'] ?? null, $name . ': a refused row leaves what there was');
		pg_assert_true(in_array($answer['said'] ?? '', array('Query failed.', 'false'), true), $name . ': the save says it');
	}
}

function test_list_shop_options_and_group_attributes()
{
	_test_list_shop(<<<'PHP'
function pg_product_attribute_kinds_ready() { return true; }
function pg_product_attribute_several_ready() { return false; }
function pg_product_attribute_several_ids($fresh = false) { return array(3); }
function decode_json($text) { return json_decode($text, true); }
eval('?>' . test_list_rows_source('includes/fn/product_parts.php'));
$start = test_tables(array('products_attributes_xref' => "product_id INT, attribute_id INT, option_id INT, sort_order INT, image_name TEXT DEFAULT ''", 'product_groups_attributes_xref' => 'product_group_id INT, attribute_id INT, default_option_id INT, sort_order INT'),
	array('products_attributes_xref' => array(array(5, 1, 10, 1, ''), array(5, 7, 71, 2, 'lit.jpg'), array(6, 1, 10, 1, '')), 'product_groups_attributes_xref' => array(array(5, 1, 10, 1), array(5, 2, 0, 2), array(6, 1, 0, 1))));
$options = function ($pairs) { return function () use ($pairs) { pg_product_options_write(5, $pairs); }; };
$group = function ($attributes) { return function () use ($attributes) { $_POST = ($attributes === null) ? array() : array('attributes' => $attributes); $id = 5;
	eval(str_replace("require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_parts.php');", '', test_block('edit_product_group.php', '$several_locked = pg_product', '// If the status of the product group has changed'))); }; };
$read = test_lines('products_attributes_xref', 'product_id, sort_order, attribute_id, option_id, image_name');
$read_group = test_lines('product_groups_attributes_xref', 'product_group_id, sort_order, attribute_id, default_option_id');
$out = array(test_kept('products_attributes_xref', 0, $start, $options(array(array('attribute_id' => 7, 'option_id' => 71), array('attribute_id' => 1, 'option_id' => 11), array('attribute_id' => 2, 'option_id' => 20))), $read),
	test_kept('product_groups_attributes_xref', 0, $start, $group('[{"id":"2","default_option_id":"20"},{"id":"3","default_option_id":""},{"id":"4","default_option_id":""}]'), $read_group));
$after = function ($save, $read) use ($start) { $start(); $save(); return $read(); };
$left = array($after($options(array()), $read), $after($group('[]'), $read_group), $after($group(null), $read_group));
echo json_encode(($left === array(array('6 1 1 10 '), array('6 1 1 0'), array('5 1 1 10', '5 2 2 0', '6 1 1 0'))) ? $out : array('error' => $left));
PHP
	, array(array('5 1 7 71 lit.jpg', '5 2 1 11 ', '5 3 2 20 ', '6 1 1 10 '), array('5 1 2 20', '5 2 4 0', '6 1 1 0')), 'the options and the attributes');
}

function test_list_shop_pictures()
{
	_test_list_shop(<<<'PHP'
eval(test_function('includes/fn/shop_pictures.php', 'pg_product_picture_key'));
eval(test_function('includes/fn/product_pictures_write.php', 'pg_product_images_statements'));
$start = test_tables(array('products' => 'id INT, image_name TEXT, image_alt TEXT', 'products_images_xref' => 'id INTEGER PRIMARY KEY AUTOINCREMENT, product INT, file_name TEXT, sort_order INT, alt TEXT'),
	array('products' => array(array(5, 'a.jpg', 'A')), 'products_images_xref' => array(array(1, 5, 'b.jpg', 1, 'B'), array(2, 5, 'c.jpg', 2, ''), array(3, 6, 'b.jpg', 1, ''))));
$save = function ($images) { return function () use ($images) { foreach (pg_product_images_statements(5, $images, array('b.jpg' => 'B'), 2) as $sql) { db(str_replace(' LIMIT 1', '', $sql)); } }; };
$main = test_lines('products', 'id, image_name, image_alt');
$gallery = test_lines('products_images_xref', 'product, sort_order, file_name, alt');
$read = function () use ($main, $gallery) { return array_merge($main(), $gallery()); };
$out = array(test_kept('products_images_xref', 1, $start, $save(array('c.jpg', 'b.jpg', "d'.jpg")), $read));
$start(); $none = $save(array()); $none();
echo json_encode(($read() === array('5  ', '6 1 b.jpg ')) ? $out : array('error' => $read()));
PHP
	, array(array('5 c.jpg ', '5 1 b.jpg B', "5 2 d'.jpg ", '6 1 b.jpg ')), 'the pictures');
}

function test_list_shop_catalog_paste()
{
	_test_list_shop(<<<'PHP'
function pg_explorer_catalog_product_paste_undo() { return array(); }
function pg_explorer_catalog_paste_listing($item) { return $item['listing'] ?? null; }
$start = test_tables(array('products_groups_xref' => 'product INT, product_group INT, sort_order INT, featured INT, featured_sort_order INT, new_date TEXT'),
	array('products_groups_xref' => array(array(5, 1, 3, 1, 0, '2026-01-02'), array(5, 9, 1, 0, 0, ''), array(6, 2, 4, 0, 0, ''))));
$text = test_list_rows_source('includes/explorer/handle_catalog.php');
$from = strpos($text, '$listing_left = null;');
$to = strpos($text, '// A variant added to a set gets', $from);
$text = preg_replace('/if \(\$exists == 0\) \{\s*$/', '', substr($text, $from, $to - $from));
$text = str_replace('mysqli_affected_rows(db::$con)', '1', $text);
// Before the change the comment stood inside the block of the new row.
$text .= str_repeat('}', substr_count($text, '{') - substr_count($text, '}'));
$paste = function () use ($text) { $exists = 0; $item = array(); $item_id = 5; $source_id = 1; $target_id = 2; $mode = 'cut'; $undo_steps = $listing_groups = array(); eval($text); };
echo json_encode(array(test_kept('products_groups_xref', 0, $start, $paste, test_lines('products_groups_xref', 'product, product_group, sort_order, featured'))));
PHP
	, array(array('5 2 5 0', '5 9 1 0', '6 2 4 0')), 'a product cut and pasted');
}

function test_list_shop_record_answers()
{
	_test_list_shop(<<<'PHP'
function api_query_stop($text) { throw new RuntimeException('Query failed.'); }
function api_exec($sql) { db($sql); }
function escape($text) { return e($text); }
function pg_order_form_data_type($type, $wysiwyg) { return 'standard'; }
function pg_order_line_fill_field_values($value, $fields, $form, $field) { return array($value, "O'x"); }
function pg_record_revision_form_fields($page_id) { return array(array('id' => 3, 'name' => 'file', 'type' => 'file upload')); }
function pg_record_revision_decode($json) { return json_decode($json, true); }
function pg_record_revision_file_names($values) { return array(8 => 'x'); }
function pg_record_revision_current_values($id) { return array(); }
function pg_record_revision_restore_plan() { return array(3 => 'file'); }
function pg_record_revision_file_id($value) { return $value ? 8 : 0; }
function pg_record_old_file_replaced() { }
function pg_sanitize_rich_text($text, $kind) { return $text; }
eval(test_function('includes/fn/record_revisions.php', 'pg_record_revision_restore_files'));
eval(preg_replace('/^\s*\$child = .*$/m', '$child = null;', str_replace("require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_writes.php');", '', test_function('includes/fn/collection_rows.php', 'pg_coll_rows_db_ops'))));
$start = test_tables(array('form_data' => "id INTEGER PRIMARY KEY AUTOINCREMENT, form_id INT, form_field_id INT, data TEXT DEFAULT '', name TEXT DEFAULT '', type TEXT DEFAULT 'standard', file_id INT DEFAULT 0"),
	array('form_data' => array(array(1, 5, 2, 'a', 'colors', 'standard', 0), array(2, 5, 2, 'b', 'colors', 'standard', 0), array(3, 5, 3, '', 'file', 'standard', 7), array(4, 6, 2, 'c', 'colors', 'standard', 0))));
$read = test_lines('form_data', 'form_id, form_field_id, data, name, type, file_id');
$file = function () { pg_record_revision_restore_files(5, 1, array('values_json' => '{"3":[{"file_id":8}]}'), array()); };
$rows = function () { $ops = pg_coll_rows_db_ops(array('page_id' => 1), 5, array('id' => 2, 'name' => 'colors'), 1); return $ops['set']('R1, R2'); };
$order = function () { $submitted_form_id = 5; $line = array('quantity' => 1); $variable_fields = $filled_form = $product_form = array(); $submit_form_fields = array(array('form_field_id' => 2, 'value' => 'Sold', 'type' => 'text box', 'wysiwyg' => 0, 'name' => 'colors'));
	eval(test_block('includes/fn/order_completion.php', "foreach (\$submit_form_fields as \$submit_form_field) {\n        \$values = array();\n\n        // ^^quantity^^ counts up", '    if ($pretty_urls == true) {')); };
$api = function () { $id = 5; $field_id = 2; $field = $answers = array(2 => array());
	eval(str_replace('api_form_answer_rows($field, $answers[$field_id])', 'array(array("data" => "x", "name" => "colors", "type" => "standard"), array("data" => "y", "name" => "colors", "type" => "standard"))',
		'{ ' . test_block('includes/api/resources/forms.php', (strpos(test_list_rows_source('includes/api/resources/forms.php'), 'if (!pg_form_answer_replace($id') ? 'if (!pg_form_answer_replace($id' : 'api_exec("DELETE FROM form_data WHERE form_id = \'" . $id . "\' AND form_field_id'), "\n\t}\n\n\t// A replaced or emptied") . ' }')); };
echo json_encode(array(test_kept('form_data', 0, $start, $file, $read), test_kept('form_data', 0, $start, $rows, $read), test_kept('form_data', 1, $start, $order, $read), test_kept('form_data', 1, $start, $api, $read)));
PHP
	, array(array('5 2 a colors standard 0', '5 2 b colors standard 0', '5 3  file standard 8', '6 2 c colors standard 0'), array('5 2 R1, R2 colors standard 0', '5 3  file standard 7', '6 2 c colors standard 0'),
		array("5 2 O'x colors standard 0", '5 2 Sold colors standard 0', '5 3  file standard 7', '6 2 c colors standard 0'), array('5 2 x colors standard 0', '5 2 y colors standard 0', '5 3  file standard 7', '6 2 c colors standard 0')), 'the answers of a record');
}
