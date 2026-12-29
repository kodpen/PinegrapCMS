<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A save that puts a new list in place of the one a record has keeps the old
 * one when the database refuses a new row, and writes the same rows as before
 * when it does not (#23456).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// Runs $script over the small database of helpers/list_rows_world.php.
function _test_list_kept_run($script)
{
	return pg_test_php_run('define("PG_FUNCTIONS_DIR", $pg_dir); require ' . var_export(__DIR__ . '/helpers/list_rows_world.php', true) . ";\n" . $script);
}

// $answer is one test_kept(): the refused save left what there was, and said so.
function _test_list_kept_assert($answer, $saved, $what)
{
	pg_assert_true(!isset($answer['error']), $what . ': ' . json_encode($answer));
	pg_assert_same($saved, $answer['saved'] ?? null, $what . ': a save that goes through');
	pg_assert_same($answer['start'] ?? null, $answer['refused'] ?? null, $what . ': a refused row leaves the list there was');
	pg_assert_true(in_array($answer['said'] ?? '', array('Query failed.', 'false'), true), $what . ': the save says it');
}

function test_list_kept_choices_of_edit_field()
{
	$answers = _test_list_kept_run(<<<'PHP'
eval(test_function('includes/forms/field_form.php', 'pg_field_form_save_options'));
function pg_cf_type_has_options($type) { return $type === 'pick list'; }
function pg_field_form_option_lines($text, $were) {
	$out = array();
	foreach (array_filter(explode("\n", $text)) as $line) { $out[] = array('label' => $line, 'value' => $line, 'email_address' => '', 'default_selected' => 0, 'upload_folder_id' => '', 'invalid_email' => false, 'trigger' => ($line === 'New 1') ? 'town=x,y' : ''); }
	return $out;
}
function pg_cf_stored_choices($id) { return array(); }
function pg_cf_save_option_names($id, $stored, $options) { return array(); }
function pg_field_form_parse_trigger($text) { list($name, $list) = explode('=', $text); return array($name, explode(',', $list)); }
function pg_field_form_pick_by_name($rows, $name) { return $rows ? $rows[0] : null; }
$pdo->exec('CREATE TABLE form_fields (id INTEGER PRIMARY KEY, page_id INT, name TEXT, type TEXT)');
$pdo->exec('CREATE TABLE form_field_options (id INTEGER PRIMARY KEY AUTOINCREMENT, page_id INT, form_field_id INT, label TEXT, value TEXT, email_address TEXT, default_selected INT, sort_order INT, target_form_field_id INT, upload_folder_id INT)');
$pdo->exec('CREATE TABLE target_options (id INTEGER PRIMARY KEY AUTOINCREMENT, page_id INT, trigger_form_field_id INT, trigger_option_id INT, value TEXT)');
$pdo->exec("INSERT INTO form_fields VALUES (1, 3, 'city', 'pick list'), (2, 3, 'town', 'pick list')");
$start = function () {
	db('DELETE FROM form_field_options'); db('DELETE FROM target_options');
	db("INSERT INTO form_field_options (page_id, form_field_id, label, value, sort_order) VALUES (3, 1, 'Old 1', 'Old 1', 1), (3, 1, 'Old 2', 'Old 2', 2), (3, 2, 'x', 'x', 1)");
	db("INSERT INTO target_options (page_id, trigger_form_field_id, trigger_option_id, value) SELECT 3, 1, MIN(id), 'x' FROM form_field_options");
};
$read = function () { return array(
	db_values('SELECT value FROM form_field_options WHERE form_field_id = 1 ORDER BY sort_order, id'),
	db_values('SELECT o.value || t.value FROM target_options t JOIN form_field_options o ON o.id = t.trigger_option_id ORDER BY t.id'),
	(int) db_value('SELECT COUNT(*) FROM target_options'), (int) db_value('SELECT COUNT(*) FROM form_field_options WHERE form_field_id = 2')); };
$save = function ($type) { return function () use ($type) { pg_field_form_save_options(1, $type, "New 1\nNew 2\nNew 3", "page_id = '3'", array('page_id' => 3), 'page_id', 3); }; };
echo json_encode(array(
	test_kept('form_field_options', 1, $start, $save('pick list'), $read),
	test_kept('target_options', 1, $start, $save('pick list'), $read),
	test_kept('target_options', 0, $start, $save('text box'), $read)));
PHP
	);

	if ($answers === null) {
		return;
	}

	$new = array(array('New 1', 'New 2', 'New 3'), array('New 1x', 'New 1y'), 2, 1);
	_test_list_kept_assert($answers[0] ?? $answers, $new, 'the second choice');
	_test_list_kept_assert($answers[1] ?? $answers, $new, 'what the first choice shows');
	pg_assert_same(array(array(), array(), 0, 1), $answers[2]['saved'] ?? null, 'a field of a type without choices keeps none');
}

function test_list_kept_choices_of_a_designed_form()
{
	$answers = _test_list_kept_run(<<<'PHP'
eval(test_function('includes/fn/custom_form.php', 'pg_cf_write_field_options'));
function pg_cf_type_has_options($type) { return $type === 'pick list'; }
function pg_cf_option_list($options) { return $options; }
function pg_cf_stored_choices($id) { return array(); }
function pg_cf_save_option_names($id, $stored, $options) { return array(); }
function pg_email_one_spelling($text) { return $text; }
function pg_cf_clean_field_name($name) { return $name; }
$pdo->exec('CREATE TABLE form_fields (id INTEGER PRIMARY KEY, page_id INT, form_type TEXT, name TEXT, type TEXT)');
$pdo->exec('CREATE TABLE form_field_options (id INTEGER PRIMARY KEY AUTOINCREMENT, page_id INT, form_field_id INT, label TEXT, value TEXT, email_address TEXT, default_selected INT, sort_order INT, target_form_field_id INT, upload_folder_id INT)');
$pdo->exec('CREATE TABLE target_options (id INTEGER PRIMARY KEY AUTOINCREMENT, page_id INT, trigger_form_field_id INT, trigger_option_id INT, value TEXT)');
$pdo->exec("INSERT INTO form_fields VALUES (1, 3, 'custom', 'city', 'pick list'), (2, 3, 'custom', 'town', 'pick list')");
$start = function () {
	db('DELETE FROM form_field_options'); db('DELETE FROM target_options');
	db("INSERT INTO form_field_options (page_id, form_field_id, label, value, sort_order) VALUES (3, 1, 'Old 1', 'Old 1', 1), (3, 1, 'Old 2', 'Old 2', 2)");
	db("INSERT INTO target_options (page_id, trigger_form_field_id, trigger_option_id, value) SELECT 3, 0, MIN(id), 'x' FROM form_field_options");
};
$read = function () { return array(
	db_values("SELECT value || ' ' || default_selected FROM form_field_options WHERE default_selected IS NOT NULL ORDER BY sort_order"),
	db_values('SELECT label FROM form_field_options ORDER BY sort_order, id'),
	db_values('SELECT o.value || t.value FROM target_options t JOIN form_field_options o ON o.id = t.trigger_option_id ORDER BY t.id'),
	(int) db_value('SELECT COUNT(*) FROM target_options')); };
$save = function () { pg_cf_write_field_options(3, 1, 'pick list', array(
	array('label' => 'New 1', 'value' => "O'1", 'trigger' => 'town=x,y'), array('label' => 'New 2', 'value' => '2', 'default' => 1))); };
echo json_encode(array(
	test_kept('form_field_options', 1, $start, $save, $read),
	test_kept('target_options', 1, $start, $save, $read)));
PHP
	);

	if ($answers === null) {
		return;
	}

	$new = array(array("O'1 0", '2 1'), array('New 1', 'New 2'), array("O'1x", "O'1y"), 2);
	_test_list_kept_assert($answers[0] ?? $answers, $new, 'the second choice');
	_test_list_kept_assert($answers[1] ?? $answers, $new, 'what the first choice shows');
}

function test_list_kept_lists_of_an_offer()
{
	$answers = _test_list_kept_run(<<<'PHP'
$file = 'edit_offer_f.php';
foreach (array('_pg_offer_save', '_pg_offer_links_write', '_pg_offer_conditions_write', '_pg_offer_rule_write', '_pg_offer_action_write', '_pg_offer_action_tiers', '_pg_offer_rule_conditions', '_pg_offer_rule_users', '_pg_offer_action_users') as $name) {
	if (strpos(test_list_rows_source($file), 'function ' . $name . '(')) { eval(test_function($file, $name)); }
}
function _pg_offer_conditions_table() { return true; }
function _pg_offer_group_discount_column() { return false; }
function _pg_offer_target_column() { return false; }
function _pg_offer_products() { return array(); }
function _pg_offer_audit_state($id) { return array(); }
function _pg_offer_auto_name($name) { return $name; }
function _pg_offer_conditions_text($conditions, $products) { return 'c'; }
function _pg_offer_action_text($action, $products, $more) { return 'a'; }
function log_activity($text, $who = '') { }
function pg_audit($what, $kind, $id, $before, $after, $name) { }
function pg_announce($event, $payload) { }
$columns = array('code', 'description', 'require_code', 'status', 'start_date', 'end_date', 'offer_rule_id INT', 'upsell', 'upsell_message', 'upsell_trigger_subtotal', 'upsell_trigger_quantity', 'upsell_action_button_label', 'upsell_action_page_id', 'scope', 'multiple_recipients', 'only_apply_best_offer', 'user', 'timestamp');
$pdo->exec('CREATE TABLE offers (id INTEGER PRIMARY KEY AUTOINCREMENT, ' . implode(', ', $columns) . ')');
$pdo->exec('CREATE TABLE offer_rules (id INTEGER PRIMARY KEY AUTOINCREMENT, name, required_subtotal INT, required_quantity INT, user, timestamp)');
$pdo->exec('CREATE TABLE offer_actions (id INTEGER PRIMARY KEY AUTOINCREMENT, name, type, discount_order_amount, discount_order_percentage, discount_product_product_id, discount_product_amount, discount_product_percentage, add_product_product_id, add_product_quantity, add_product_discount_amount, add_product_discount_percentage, discount_shipping_percentage, user, timestamp)');
$pdo->exec('CREATE TABLE offer_conditions (id INTEGER PRIMARY KEY AUTOINCREMENT, offer_id INT, type, int_value INT, text_value)');
$pdo->exec('CREATE TABLE offers_offer_actions_xref (offer_id INT, offer_action_id INT)');
$pdo->exec('CREATE TABLE offer_rules_products_xref (offer_rule_id INT, product_id INT)');
$pdo->exec('CREATE TABLE offer_actions_shipping_methods_xref (offer_action_id INT, shipping_method_id INT)');
$start = function () use ($pdo) {
	foreach (array('offers', 'offer_rules', 'offer_actions', 'offer_conditions', 'offers_offer_actions_xref', 'offer_rules_products_xref', 'offer_actions_shipping_methods_xref', 'sqlite_sequence') as $table) { $pdo->exec("DELETE FROM $table"); }
	$pdo->exec("INSERT INTO offers (id, code, offer_rule_id) VALUES (6, 'X', 8), (7, 'Y', 9)");
	$pdo->exec("INSERT INTO offer_rules (id, name, required_subtotal, required_quantity) VALUES (8, 'r', 500, 1)");
	$pdo->exec("INSERT INTO offer_actions (id, name, type) VALUES (7, 'a', 'discount shipping')");
	$pdo->exec("INSERT INTO offer_conditions (offer_id, type, int_value, text_value) VALUES (6, 'cart quantity', 3, ''), (6, 'usage limit', 5, '1'), (7, 'cart quantity', 4, '')");
	$pdo->exec('INSERT INTO offers_offer_actions_xref VALUES (6, 7)');
	$pdo->exec('INSERT INTO offer_rules_products_xref VALUES (8, 38), (8, 40), (9, 1)');
	$pdo->exec('INSERT INTO offer_actions_shipping_methods_xref VALUES (7, 2)');
};
$user = array('id' => 1);
$rows = array(array('type' => 'products', 'product_ids' => array(38, 31), 'quantity' => 2),
	array('type' => 'usage limit', 'total_limit' => 10, 'customer_limit' => 1), array('type' => 'new customer', 'days' => 5, 'mode' => "o'rders"));
$conditions = test_kept('offer_conditions', 1, $start,
	function () use ($rows) { _pg_offer_conditions_write(6, $rows, array(array('type' => 'discount order', 'tiers' => array()))); },
	function () { return db_values("SELECT offer_id || ' ' || type || ' ' || int_value || ' ' || text_value FROM offer_conditions ORDER BY id"); });
$rule = test_kept('offer_rules_products_xref', 0, $start,
	function () use ($rows, $user) { _pg_offer_rule_write(6, 8, array($rows[0]), 'X', array(), $user); },
	function () { return array(db_values("SELECT required_subtotal || ' ' || required_quantity FROM offer_rules"), db_values("SELECT offer_rule_id || ' ' || product_id FROM offer_rules_products_xref ORDER BY 1")); });
$action = array('id' => 7, 'type' => 'discount shipping', 'value' => 50, 'shipping_method_ids' => array(1, 3));
$methods = test_kept('offer_actions_shipping_methods_xref', 0, $start,
	function () use ($action, $user) { _pg_offer_action_write(6, $action, 'X', array(), $user); },
	function () { return array(db_values('SELECT discount_shipping_percentage FROM offer_actions'), db_values('SELECT shipping_method_id FROM offer_actions_shipping_methods_xref ORDER BY 1')); });
$offer = array('id' => 6, 'code' => 'X', 'enabled' => 1, 'upsell' => array('enabled' => 0, 'message' => '', 'trigger_subtotal' => 0, 'trigger_quantity' => 0, 'button_label' => '', 'page_id' => 0))
	+ array_fill_keys(array('description', 'require_code', 'start_date', 'end_date', 'scope', 'multiple_recipients', 'only_apply_best_offer'), '');
$save = function ($id) use ($offer, $rows, $action, $user) { return function () use ($id, $offer, $rows, $action, $user) {
	$new = array('id' => 0, 'value' => 25) + $action;
	_pg_offer_save(array('offer' => array('id' => $id) + $offer, 'conditions' => $rows, 'actions' => $id ? array($action, $new) : array($new)), $user, 'admin');
}; };
$links = test_kept('offers_offer_actions_xref', 0, $start, $save(6), function () { return db_values("SELECT offer_id || ' ' || offer_action_id FROM offers_offer_actions_xref ORDER BY 1"); });
$fresh = test_kept('offer_conditions', 0, $start, $save(0), function () { return db_values('SELECT offer_action_id FROM offers_offer_actions_xref WHERE offer_id > 7'); });
echo json_encode(array($conditions, $rule, $methods, $links, $fresh));
PHP
	);

	if ($answers === null) {
		return;
	}

	_test_list_kept_assert($answers[0] ?? $answers, array('7 cart quantity 4 ', '6 usage limit 10 1', "6 new customer 5 o'rders"), 'the conditions');
	_test_list_kept_assert($answers[1] ?? $answers, array(array('0 2'), array('8 31', '8 38', '9 1')), 'the products of the rule');
	_test_list_kept_assert($answers[2] ?? $answers, array(array('50'), array('1', '3')), 'the shipping methods of an action');
	_test_list_kept_assert($answers[3] ?? $answers, array('6 7', '6 8'), 'the actions of the offer');
	_test_list_kept_assert($answers[4] ?? $answers, array('8'), 'a new offer without its conditions gives no discount');
}

function test_list_kept_filters_and_browse_fields_of_a_form_list_view()
{
	$answers = _test_list_kept_run(<<<'PHP'
$block = test_block('edit_form_list_view.php', '    // get standard fields in order to determine field type', '    // update last modified for page');
$early = test_block('edit_form_list_view.php', "        'search_advanced_layout' => \$_POST['search_advanced_layout']));", '    // get standard fields in order to determine field type');
$block = substr($early, strpos($early, "\n")) . $block;
function pg_form_list_view_fields() { return array(array('value' => 'complete', 'type' => 'complete')); }
function pg_form_list_view_filter_operators() { return array('is equal to', 'is greater than'); }
function pg_form_list_view_filter_value_for_storage($value, $type) { return $value; }
function pg_form_list_view_days_ago($days) { return (int) $days; }
$pdo->exec('CREATE TABLE form_fields (id INTEGER PRIMARY KEY, page_id INT, type TEXT, sort_order INT)');
$pdo->exec('CREATE TABLE form_list_view_filters (id INTEGER PRIMARY KEY AUTOINCREMENT, page_id INT, standard_field, form_field_id, operator, value, dynamic_value, dynamic_value_attribute)');
$pdo->exec('CREATE TABLE form_list_view_browse_fields (page_id INT, form_field_id INT, number_of_columns INT, sort_order TEXT, shortcut TEXT, date_format TEXT)');
$pdo->exec("INSERT INTO form_fields VALUES (11, 3, 'text box', 1), (12, 3, 'date', 2), (13, 3, 'text box', 3)");
$start = function () {
	db('DELETE FROM form_list_view_filters'); db('DELETE FROM form_list_view_browse_fields');
	db("INSERT INTO form_list_view_filters (page_id, standard_field, operator, value) VALUES (9, 'complete', 'is equal to', 'Old 1'), (9, 'complete', 'is equal to', 'Old 2'), (8, 'complete', 'is equal to', 'Other page')");
	db("INSERT INTO form_list_view_browse_fields VALUES (9, 11, 3, 'ascending', '', ''), (9, 13, 3, 'ascending', '', ''), (8, 13, 3, 'ascending', '', '')");
};
$save = function () use ($block) {
	$page = array('id' => 9); $custom_form_page_id = 3; $last_filter_number = 3;
	$_POST = array('filter_1_operator' => 'is equal to', 'filter_1_field' => 'complete', 'filter_1_value' => 'Complete',
		'filter_2_operator' => '', 'filter_3_operator' => 'is greater than', 'filter_3_field' => '12', 'filter_3_value' => '', 'filter_3_dynamic_value' => 'days ago', 'filter_3_dynamic_value_attribute' => '30',
		'browse_field_11' => '1', 'browse_field_11_number_of_columns' => '0', 'browse_field_11_sort_order' => 'descending', 'browse_field_12' => '1', 'browse_field_12_number_of_columns' => '2', 'browse_field_12_date_format' => 'Y');
	eval($block);
};
$filters = function () { return db_values("SELECT page_id || ' ' || standard_field || ' ' || value || ' ' || COALESCE(form_field_id || operator || dynamic_value || dynamic_value_attribute, '') FROM form_list_view_filters ORDER BY id"); };
$fields = function () { return db_values("SELECT page_id || ' ' || form_field_id FROM form_list_view_browse_fields ORDER BY 1"); };
$whole = function () { return db_values("SELECT form_field_id || ' ' || number_of_columns || ' ' || sort_order || ' ' || date_format FROM form_list_view_browse_fields WHERE page_id = 9 ORDER BY form_field_id"); };
$start(); $save();
echo json_encode(array(
	test_kept('form_list_view_filters', 1, $start, $save, $filters),
	test_kept('form_list_view_browse_fields', 0, $start, $save, $fields), array('whole' => $whole())) + array('columns' => array(($start() ?: $save()) ?: $whole())));
PHP
	);

	if ($answers === null) {
		return;
	}

	_test_list_kept_assert($answers[0] ?? $answers, array('8 complete Other page ', '9 complete Complete 0is equal to', '9   12is greater thandays ago30'), 'the filters');
	_test_list_kept_assert($answers[1] ?? $answers, array('8 13', '9 11', '9 12'), 'the browse fields');
	pg_assert_same(array(array('11 3 descending ', '12 2  Y')), $answers['columns'] ?? null, 'with what was chosen for each');
}

function test_list_kept_cutoffs_of_an_arrival_date()
{
	$answer = _test_list_kept_run(<<<'PHP'
eval(test_function('includes/fn/store_lookups.php', 'pg_store_arrival_date_cutoffs_save'));
$pdo->exec('CREATE TABLE shipping_cutoffs (id INTEGER PRIMARY KEY AUTOINCREMENT, arrival_date_id INT, shipping_method_id INT, date_and_time TEXT)');
$start = function () { db('DELETE FROM shipping_cutoffs'); db("INSERT INTO shipping_cutoffs (arrival_date_id, shipping_method_id, date_and_time) VALUES (2, 1, 'a'), (2, 3, 'b'), (5, 1, 'c')"); };
echo json_encode(test_kept('shipping_cutoffs', 1, $start,
	function () { return pg_store_arrival_date_cutoffs_save(2, array(array(1, 'x'), array(2, 'y'))); },
	function () { return db_values("SELECT arrival_date_id || ' ' || shipping_method_id || ' ' || date_and_time FROM shipping_cutoffs ORDER BY id"); }));
PHP
	);

	if ($answer !== null) {
		_test_list_kept_assert($answer, array('5 1 c', '2 1 x', '2 2 y'), 'the cut-offs');
	}
}

function test_list_kept_addresses_of_the_firewall()
{
	$answer = _test_list_kept_run(<<<'PHP'
$block = test_block('includes/settings/firewall.save.php', '    $waf_ip_columns_ready = (function_exists(', '    // Each list with an invalid entry is named');
function waf_table_has_column($table, $column) { return true; }
function waf_valid_ip_pattern($entry) { return true; }
function pg_waf_list_entries($text) { return explode("\n", $text); }
$pdo->exec("CREATE TABLE banned_ip_addresses (id INTEGER PRIMARY KEY AUTOINCREMENT, ip_address TEXT COLLATE NOCASE, list_type TEXT, source TEXT, created_at INT, hit_count INT DEFAULT 0, UNIQUE (ip_address, list_type, source))");
$start = function () { db('DELETE FROM banned_ip_addresses'); db("INSERT INTO banned_ip_addresses (ip_address, list_type, source) VALUES
	('203.0.113.7', 'block', 'manual'), ('203.0.113.8', 'block', 'manual'), ('198.51.100.9', 'block', 'auto'), ('2001:db8::1', 'allow', 'manual')"); };
$save = function () use ($block) {
	$_POST = array('banned_ip_addresses' => "203.0.113.9\n203.0.113.7\n", 'allowed_ip_addresses' => '2001:DB8::1');
	eval($block);
};
$read = function () { return db_values("SELECT ip_address || ' ' || list_type || ' ' || source FROM banned_ip_addresses ORDER BY id"); };
$out = test_kept('banned_ip_addresses', 1, $start, $save, $read);
$out['lost'] = array_values(array_diff($out['start'], $out['refused']));
$start();
$test_before_delete = $save;
$save();
$out['twice'] = $read();
echo json_encode($out);
PHP
	);

	if ($answer === null) {
		return;
	}

	pg_assert_true(!isset($answer['error']), json_encode($answer));
	pg_assert_same(array('198.51.100.9 block auto', '203.0.113.9 block manual', '203.0.113.7 block manual', '2001:DB8::1 allow manual'), $answer['saved'] ?? null, 'the lists as typed, a ban of its own left alone');
	pg_assert_same($answer['saved'] ?? null, $answer['twice'] ?? null, 'two saves side by side leave the lists whole');
	pg_assert_same(array(array(), 'Query failed.'), array($answer['lost'] ?? null, $answer['said'] ?? ''), 'a refused address leaves every address there was');
}

function test_list_kept_answers_to_a_product_form_in_the_cart()
{
	$answers = _test_list_kept_run(<<<'PHP'
$block = test_block('cart_action.php', '        $store_type = in_array($f_type,', '    // Check boxes and a list with every choice taken off post nothing.');
function prepare_form_data_for_input($value, $type) { return $value; }
function pg_product_form_answer_row($field, $order, $item, $piece, $data, $type) { return array('form_id' => 0, 'form_field_id' => $field['id'], 'data' => $data, 'file_id' => 0, 'order_id' => $order, 'order_item_id' => $item, 'quantity_number' => $piece, 'name' => $field['name'], 'type' => $type, 'ship_to_id' => 0); }
function pg_pfu_remove_files_where($where) { $GLOBALS['files'] = db_values("SELECT data FROM form_data WHERE $where ORDER BY id"); }
class test_form { public $errors = array(); function mark_error($key, $text) { $this->errors[$key] = $text; } }
$pdo->exec('CREATE TABLE form_data (id INTEGER PRIMARY KEY AUTOINCREMENT, form_id INT, form_field_id INT, data TEXT, file_id INT, order_id INT, order_item_id INT, quantity_number INT, name TEXT, type TEXT, ship_to_id INT, part_product_id INT DEFAULT 0)');
$start = function () { $GLOBALS['files'] = array(); db('DELETE FROM form_data'); db("INSERT INTO form_data (form_field_id, data, order_item_id, quantity_number) VALUES (4, 'Old 1', 5, 1), (4, 'Old 2', 5, 1), (4, 'Piece 2', 5, 2)"); };
$save = function ($f_part) use ($block) { return function () use ($block, $f_part) {
	$lf = new test_form(); $_pg_form_saved = 0; $key = 'k'; $oid = 1; $iid = 5; $qn = 1; $fid = 4; $f_part_id = $f_part ? 9 : 0;
	$f_type = 'check box'; $f_meta = array('id' => 4, 'name' => 'colour'); $raw = array("Bl'ue", 'Red');
	eval('foreach (array(1) as $once) {' . $block);
	return json_encode(array($_pg_form_saved, array_keys($lf->errors), $GLOBALS['files']));
}; };
$read = function () { return db_values("SELECT data || ' ' || quantity_number || ' ' || part_product_id FROM form_data ORDER BY id"); };
$out = array(test_kept('form_data', 1, $start, $save(null), $read), test_kept('form_data', 1, $start, $save(array('x' => 1)), $read));
$start(); $out[] = $save(null)();
echo json_encode($out);
PHP
	);

	if ($answers === null) {
		return;
	}

	pg_assert_true(!isset($answers['error']), json_encode($answers));
	pg_assert_same(array('Piece 2 2 0', "Bl'ue 1 0", 'Red 1 0'), $answers[0]['saved'] ?? null, 'one row a choice, the other piece left alone');
	pg_assert_same(array('Piece 2 2 0', "Bl'ue 1 9", 'Red 1 9'), $answers[1]['saved'] ?? null, 'the answer of a part of a set');
	pg_assert_same($answers[0]['start'] ?? null, $answers[0]['refused'] ?? null, 'a refused answer leaves the one there was');
	pg_assert_same("'[0,[\"k\"],[]]'", $answers[0]['said'] ?? null, 'it is not counted as saved, the field says it and no file goes');
	pg_assert_same('[1,[],["Old 1","Old 2"]]', $answers[2] ?? null, 'the files of the old answers alone go with them');
}

function test_list_kept_right_to_a_folder_a_form_gives()
{
	$answers = _test_list_kept_run(<<<'PHP'
eval(test_function('includes/fn/form_gives.php', 'pg_form_give_private'));
function pg_folders_right_refused_ids($ids, $user) { return array(); }
function pg_cf_private_expiry_date($today, $days) { return '2030-01-01'; }
$pdo->exec('CREATE TABLE aclfolder (aclfolder_user INT, aclfolder_folder INT, aclfolder_rights INT, expiration_date TEXT)');
$start = function () { db('DELETE FROM aclfolder'); db("INSERT INTO aclfolder VALUES (4, 70, 1, '2029-01-01'), (4, 71, 2, ''), (5, 70, 1, '2029-01-01')"); };
$give = function ($user) { return function () use ($user) { pg_form_give_private(array('private' => 1, 'private_folder_id' => 70, 'private_days' => 30, 'private_start_page_id' => 0), $user); }; };
$read = function () { return db_values("SELECT aclfolder_user || ' ' || aclfolder_folder || ' ' || aclfolder_rights || ' ' || expiration_date FROM aclfolder ORDER BY 1"); };
echo json_encode(array(test_kept('aclfolder', 0, $start, $give(4), $read), test_kept('aclfolder', 0, $start, $give(6), $read)));
PHP
	);

	if ($answers === null) {
		return;
	}

	$longer = array('4 70 1 2030-01-01', '4 71 2 ', '5 70 1 2029-01-01');
	pg_assert_true(!isset($answers['error']), json_encode($answers));
	pg_assert_same(array($longer, $longer), array($answers[0]['saved'] ?? null, $answers[0]['refused'] ?? null), 'the row the user has is made longer, no row is taken off');
	_test_list_kept_assert($answers[1] ?? $answers, array_merge($longer = array('4 70 1 2029-01-01', '4 71 2 ', '5 70 1 2029-01-01'), array('6 70 1 2030-01-01')), 'a user without one gets it');
}

// A second save of the same list runs in between: $test_before_delete is called
// once, before the first save takes the old rows away.
function test_list_kept_when_two_saves_run_side_by_side()
{
	$answers = _test_list_kept_run(<<<'PHP'
$pdo->exec('CREATE TABLE offer_conditions (id INTEGER PRIMARY KEY AUTOINCREMENT, offer_id INT, type TEXT)');
$pdo->exec('CREATE TABLE links (offer_id INT, product_id INT)');
$pdo->exec('CREATE TABLE form_field_options (id INTEGER PRIMARY KEY AUTOINCREMENT, form_field_id INT, label TEXT)');
$pdo->exec('CREATE TABLE target_options (id INTEGER PRIMARY KEY AUTOINCREMENT, trigger_form_field_id INT, trigger_option_id INT, value TEXT)');
db("INSERT INTO offer_conditions (offer_id, type) VALUES (6, 'old'), (7, 'other')");
db('INSERT INTO links VALUES (6, 1), (6, 9), (7, 1)');
db("INSERT INTO form_field_options (form_field_id, label) VALUES (6, 'old'), (7, 'other')");
db("INSERT INTO target_options (trigger_form_field_id, trigger_option_id, value) VALUES (6, 1, 'old'), (7, 2, 'other')");
$rows = function ($who) { return pg_list_rows_replace('offer_conditions', 'offer_id', 6, array(array('type' => $who . '1'), array('type' => $who . '2'))); };
$links = function ($who) { return pg_list_links_replace('links', 'offer_id', 6, 'product_id', array(1, ($who === 'a') ? 11 : 22)); };
$apart = function ($who) { return pg_list_links_replace('links', 'offer_id', 6, 'product_id', array(($who === 'a') ? 33 : 44)); };
$choices = function ($who) { return pg_form_field_choices_replace(6, array(array('row' => array('label' => $who), 'targets' => array($who . 'x'))), array()); };
$out = array();
foreach (array('conditions' => $rows, 'links' => $links, 'apart' => $apart, 'choices' => $choices) as $name => $save) {
	$test_before_delete = function () use ($save, &$out, $name) { $out[$name][] = $save('b'); };
	$out[$name][] = $save('a');
}
$out['rows'] = db_values('SELECT type FROM offer_conditions ORDER BY id');
$out['products'] = db_values('SELECT DISTINCT product_id FROM links WHERE offer_id = 6 ORDER BY 1');
$out['labels'] = db_values('SELECT o.label || t.value FROM form_field_options o JOIN target_options t ON t.trigger_option_id = o.id ORDER BY o.id');
$out['targets'] = (int) db_value('SELECT COUNT(*) FROM target_options');
echo json_encode($out);
PHP
	);

	if ($answers === null) {
		return;
	}

	pg_assert_true(!isset($answers['error']), json_encode($answers));

	foreach (array('conditions', 'links', 'apart', 'choices') as $name) {
		pg_assert_same(array(true, true), $answers[$name] ?? null, $name . ': both saves went through');
	}

	pg_assert_same(array('other', 'b1', 'b2'), $answers['rows'] ?? null, 'the list written last stands whole');
	pg_assert_same(array(44), array_map('intval', $answers['products'] ?? array()), 'the links written last stand');
	pg_assert_same(array('otherother', 'bbx'), $answers['labels'] ?? null, 'the choices written last, with what they show');
	pg_assert_same(2, $answers['targets'] ?? null, 'nothing is left of the choices before them');
}

function test_list_kept_a_link_that_stands_twice_is_written_once()
{
	$answers = _test_list_kept_run(<<<'PHP'
$pdo->exec('CREATE TABLE links (offer_id INT, product_id INT)');
db('INSERT INTO links VALUES (6, 1), (6, 1), (6, 1), (6, 2), (6, 3), (6, 3), (7, 1), (7, 1)');
$done = pg_list_links_replace('links', 'offer_id', 6, 'product_id', array(1, 2));
echo json_encode(array($done, db_values("SELECT offer_id || ' ' || product_id FROM links ORDER BY 1")));
PHP
	);

	if ($answers === null) {
		return;
	}

	pg_assert_same(array(true, array('6 1', '6 2', '7 1', '7 1')), $answers, 'the link once, another record as it was');
}
