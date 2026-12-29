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
