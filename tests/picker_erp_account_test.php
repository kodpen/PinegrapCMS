<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the picker's ERP account kind (includes/fn/picker.php): the
 * registry row, who may ask for it, an item, the search's conditions and
 * order, a stored value that is gone or passive, the field, and the script
 * that writes an account opened beside the field.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(__DIR__ . '/picker_js_test.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/picker.php');

function test_picker_erp_account_kind_row()
{
	$kinds = pg_picker_kinds();

	pg_assert_true(isset($kinds['erp_account']), 'the registry has an ERP account kind');
	$kind = $kinds['erp_account'];
	pg_assert_same('erp_accounts', $kind['source']);
	pg_assert_same('id', $kind['value'], 'a pick stores the account id');
	pg_assert_true(!empty($kind['erp']), 'kept to the people with the ERP right');
	pg_assert_false($kind['tree'] || $kind['upload'] || $kind['pictures'], 'no folders, nothing uploaded, no pictures');
	pg_assert_true(in_array('erp_account', pg_picker_config_record_kinds(), true), 'the script knows it is a record kind');
}

function test_picker_erp_account_rights()
{
	// The ERP right is the module's own (validate_erp_access()): folder
	// rights neither open the kind nor are asked for.
	pg_assert_true(pg_picker_erp_rights(array('role' => 2), true), 'a Manager');
	pg_assert_true(pg_picker_erp_rights(array('role' => '3', 'manage_erp' => true), true), 'a User with the ERP right');
	pg_assert_false(pg_picker_erp_rights(array('role' => 3, 'manage_erp' => false), true), 'a User without it');
	pg_assert_false(pg_picker_erp_rights(array('role' => 3), true));
	pg_assert_false(pg_picker_erp_rights(array(), true), 'a user row without a role');
	pg_assert_false(pg_picker_erp_rights(array('role' => 0), false), 'nobody while the module is off');

	pg_assert_same('ok', pg_picker_access_verdict('erp_account', 3, false), 'no folder right is needed');

	// The endpoint asks for the ERP right before it answers.
	$endpoint = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/picker.php');
	pg_assert_true(strpos($endpoint, 'if (!pg_picker_kind_open(') < strpos($endpoint, 'pg_picker_answer($request'), 'the right before the answer');
	pg_assert_false(pg_picker_kind_open('erp_account', array('id' => 7, 'role' => 3, 'manage_erp' => false)), 'refused without the right');
	pg_assert_same(defined('ERP_ENABLED') && ERP_ENABLED, pg_picker_kind_open('erp_account', array('id' => 7, 'role' => 3, 'manage_erp' => true)));
}

function test_picker_erp_account_item()
{
	$item = pg_picker_erp_account_item(array('id' => '42', 'title' => 'Işık Ltd', 'tax_number' => '1234567890', 'city' => 'İzmir'));

	pg_assert_same(array(42, 42, 'Işık Ltd', 'erp_account'), array($item['id'], $item['value'], $item['text'], $item['type']));
	pg_assert_same('1234567890 · İzmir · #42', $item['detail'], 'what tells two accounts of one name apart');
	pg_assert_same('#7', pg_picker_erp_account_item(array('id' => 7, 'title' => 'A', 'tax_number' => '', 'city' => ''))['detail']);
}

function test_picker_erp_account_search()
{
	pg_assert_same(42, pg_picker_erp_account_code('#42'));
	pg_assert_same(42, pg_picker_erp_account_code(' 42 '));
	pg_assert_same(0, pg_picker_erp_account_code('42 Ltd'));
	pg_assert_same(0, pg_picker_erp_account_code('0'));
	pg_assert_same(0, pg_picker_erp_account_code('12345678901'), 'a personal tax number is no account id');

	$rows = array(
		array('id' => 1, 'title' => 'Yeni Işık', 'tax_number' => '1110004200', 'email' => ''),
		array('id' => 2, 'title' => 'IŞIK Aydınlatma', 'tax_number' => '', 'email' => 'info@example.test'),
		array('id' => 42, 'title' => 'Zeytin', 'tax_number' => '', 'email' => ''),
		array('id' => 5, 'title' => 'Boran', 'tax_number' => '4299999999', 'email' => ''),
	);
	$ids = function ($query) use ($rows) {
		return array_column(pg_picker_erp_account_matches($rows, $query), 'id');
	};

	pg_assert_same(array(2, 1), $ids('isik'), 'folded, a name starting with it first');
	pg_assert_same(array(2), $ids('INFO@'), 'the e-mail, as the ERP list searches');
	pg_assert_same(array(42, 5, 1), $ids('42'), 'the account of that number first, then tax numbers');
	pg_assert_same(array(42), $ids('#42'));
	pg_assert_same(array(), $ids('  '));

	$where = pg_picker_erp_account_search_sql('50%_a');
	pg_assert_contains("LOWER(title) LIKE '%", $where);
	pg_assert_contains("tax_number LIKE '%", $where);
	pg_assert_contains("LOWER(email) LIKE '%", $where);
	pg_assert_false(strpos($where, "50%_a") !== false, 'the typed wildcards are text');

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/picker.php');
	pg_assert_contains("\$live = \"status = 'active'\";", $source, 'a passive account is never offered');
}

function test_picker_erp_account_field()
{
	$kind = pg_picker_kinds()['erp_account'];
	$item = pg_picker_erp_account_item(array('id' => 42, 'title' => 'Boran <Ltd>', 'tax_number' => '1234567890', 'city' => '')) + array('state' => 'ok');
	$view = pg_picker_field_view($kind, '42', $item);

	pg_assert_same(array('ok', 'Boran <Ltd>', '1234567890 · #42', ''), array($view['state'], $view['text'], $view['meta'], $view['note']));

	$options = array('id' => 'account_id_search', 'browse' => false, 'value_attributes' => array('id' => 'account_id'));
	$html = pg_picker_field_markup('erp_account', 'account_id', '42', $view, $options);
	pg_assert_contains('<input type="hidden" name="account_id" value="42" id="account_id" data-pg-picker-value/>', $html, 'the screen\'s script reads the choice under the select\'s id');
	pg_assert_contains('value="Boran &lt;Ltd&gt;"', $html);

	// As the select that did not list it: a passive or deleted account is
	// not chosen and not posted.
	foreach (array('passive', 'missing') as $state) {
		$gone = pg_picker_field_view($kind, '42', array('value' => 42, 'text' => 'Boran', 'state' => $state));
		pg_assert_same('empty', $gone['state'], $state);
		pg_assert_contains('name="account_id" value=""', pg_picker_field_markup('erp_account', 'account_id', '42', $gone, $options), $state . ' is not posted');
	}
}

function test_picker_erp_account_js()
{
	$out = picker_js_test_run('return {
		erp: P.itemIcon({type: "erp_account"}, false),
		product: P.itemIcon({type: "product"}, false),
		page: P.itemIcon({type: ""}, true),
		file: P.itemIcon({type: "pdf"}, false)
	};');

	if ($out === null) {
		return;
	}

	pg_assert_same(array('erp' => 'bi-person-vcard', 'product' => 'bi-box-seam', 'page' => 'bi-file-earmark-text', 'file' => 'bi-file-earmark-pdf'), $out);
	pg_assert_contains('root.pgPicker = { open: open, clear: clear, set: set, pure: pure };', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_picker.js'), 'a screen may write an account opened beside the field');
}

// The screens of a new document search the account; the select stays on the
// edit screens and on purchase orders, which list suppliers and keep a
// passive account.
function test_picker_erp_account_only_on_new_documents()
{
	$dir = PG_FUNCTIONS_DIR . '/';

	foreach (array('add_erp_manual_invoice.php', 'add_erp_quote.php') as $file) {
		$source = (string) pg_test_read_source($dir . $file);
		pg_assert_contains("'account_picker' => true", $source, $file);
		pg_assert_contains('pg_picker_script()', $source, $file);
	}

	foreach (array('add_erp_purchase_order.php', 'edit_erp_purchase_order.php', 'edit_erp_quote.php', 'edit_erp_invoice_draft.php') as $file) {
		pg_assert_false(strpos((string) pg_test_read_source($dir . $file), 'account_picker') !== false, $file . ' keeps the select');
	}

	$form = (string) pg_test_read_source($dir . 'includes/erp/invoice_form.php');
	pg_assert_contains("\$account_picker ? array() : erp_accounts(", $form, 'the accounts are not read for the picker');
	pg_assert_contains("'type' => 'select', 'id' => 'account_id', 'name' => 'account_id',", $form, 'the select of the other screens');

	$waybill = (string) pg_test_read_source($dir . 'includes/erp/waybill_form.php');
	pg_assert_contains('pg_picker_erp_account_field(', $waybill);
	pg_assert_false(strpos($waybill, 'erp_accounts(') !== false, 'the new delivery note reads no account list');
	pg_assert_contains('pg_picker_script()', (string) pg_test_read_source($dir . 'add_erp_waybill.php'));
}

function test_picker_erp_account_field_of_the_screens()
{
	$html = pg_picker_erp_account_field('', true);

	pg_assert_contains('<input type="hidden" name="account_id" value="" id="account_id" data-pg-picker-value/>', $html, 'posted as before, read by the invoice editor as before');
	pg_assert_contains('id="account_id_search"', $html, 'the box the label names');
	pg_assert_contains('is-error', $html, 'a refused account is marked');
	pg_assert_contains('data-pg-picker-browse="off"', $html);
	pg_assert_contains('window.pgPicker.set(target,', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/erp_account_quick.js'), 'New account lands in the field');
}

function test_erp_waybills_says_its_order_list_is_cut()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/erp_waybills.php');

	pg_assert_contains('$rows_read = $limit + 1;', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/erp/waybill_addresses.php'), 'one more is read, to know there are more');
	pg_assert_contains('if ($open_orders[\'cut\'])', $source);
	pg_assert_contains('Only the newest {var:1} orders are listed', $source);
}
