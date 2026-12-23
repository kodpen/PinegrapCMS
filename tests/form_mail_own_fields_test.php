<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the subject and the plain text body of a form's e-mails
 * (get_variable_submitted_form_data_for_content(), includes/fn/content.php):
 * the form's own order_number or paid field over the payment column of that
 * name, in [[...]] and in ^^name^^, and a form without such a field.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The function as it stands, its four queries answered from $record:
// 'standard' (the payment columns), 'fields' (the form's fields) and
// 'answers' (field id => what the visitor sent, no key for an empty field).
function _test_fmof_fill($record, $content, $html = false)
{
	static $run = null;
	if ($run === null) {
		$code = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/content.php');
		$found = preg_match('/^function get_variable_submitted_form_data_for_content\([^)]*\)\s*\{(.*?)\n\}/ms', $code, $m);
		pg_assert_same(1, $found, 'the function is found');
		$body = preg_replace(
			array('/\bget_standard_fields_for_view\(/', '/\bpg_schema_has\(/', '/\bdb_q\(/', '/\bmysqli_fetch_assoc\(/'),
			array('$standard_list(', '$schema_has(', '$db_q(', '$fetch('),
			$m[1]
		);
		$run = eval('return function ($current_page_id, $submitted_form_id, $content, $prepare_for_html, $standard_list, $schema_has, $db_q, $fetch) {' . $body . "\n};");
	}

	$standard = array();
	foreach (array('reference_code', 'order_number', 'paid') as $name) {
		$standard[] = array('name' => $name, 'value' => $name, 'sql_name' => 'forms.' . $name, 'type' => '');
	}

	return $run(3, 7, $content, $html, function () use ($standard) {
		return $standard;
	}, function () {
		return true;
	}, function ($sql) use ($record) {
		$rows = array();
		if (preg_match('/FROM form_data\b/', $sql)) {
			foreach ($record['fields'] as $field) {
				if (!isset($record['answers'][$field['id']])) continue;
				$rows[] = array('form_field_id' => $field['id'], 'data' => $record['answers'][$field['id']], 'number_of_values' => 1,
					'name' => $field['name'], 'type' => $field['type'], 'office_use_only' => 0, 'rules' => null, 'file_name' => null);
			}
		} elseif (preg_match('/FROM form_fields\b/', $sql)) {
			$rows = $record['fields'];
		} else {
			$rows[] = array('id' => 7, 'custom_form_page_id' => 3, 'reference_code' => 'REF1') + $record['standard'];
		}
		return new ArrayIterator($rows);
	}, function ($result) {
		$row = $result->current();
		$result->next();
		return $row;
	});
}

// A record paid with order 1042, of a form with the fields given.
function _test_fmof_record($fields, $answers, $standard = array('order_number' => '1042', 'paid' => 'Paid'))
{
	$rows = array();
	foreach ($fields as $id => $field) {
		$rows[] = array('id' => $id, 'name' => $field[0], 'type' => $field[1], 'wysiwyg' => 0);
	}
	return array('fields' => $rows, 'answers' => $answers, 'standard' => $standard);
}

function test_form_mail_prints_the_forms_own_order_number_and_paid()
{
	$own = array(11 => array('order_number', 'text box'), 12 => array('paid', 'text box'));
	$paid = _test_fmof_record($own, array(11 => 'A-77', 12 => 'By bank'));
	$free = _test_fmof_record($own, array(11 => 'A-77', 12 => 'By bank'), array('order_number' => null, 'paid' => ''));

	foreach (array('paid with an order' => $paid, 'without an order' => $free) as $case => $record) {
		pg_assert_same('Order A-77 (By bank)', _test_fmof_fill($record, 'Order ^^order_number^^ (^^paid^^)'), $case . ': the answers');
		pg_assert_same('Order A-77', _test_fmof_fill($record, '[[Order ^^order_number^^||No order]]'), $case . ': in a conditional');
		pg_assert_same('Order A-77', _test_fmof_fill($record, 'Order ^^order_number^^', true), $case . ': prepared for HTML');
	}
}

// The form decides: an own field left empty is not filled by the order.
function test_form_mail_own_field_left_empty_prints_nothing()
{
	$record = _test_fmof_record(array(11 => array('order_number', 'text box')), array());

	pg_assert_same('Order ', _test_fmof_fill($record, 'Order ^^order_number^^'), 'no answer');
	pg_assert_same('No order', _test_fmof_fill($record, '[[Order ^^order_number^^||No order]]'), 'the conditional\'s second part');
	pg_assert_same('Paid', _test_fmof_fill($record, '^^paid^^'), 'the name the form does not have stays the payment\'s');
}

function test_form_mail_without_such_a_field_prints_the_payment()
{
	$fields = array(11 => array('title', 'text box'), 12 => array('paid', 'information'));
	$record = _test_fmof_record($fields, array(11 => 'Hello'));

	pg_assert_same('Hello 1042 Paid', _test_fmof_fill($record, '^^title^^ ^^order_number^^ ^^paid^^'), 'the order it was paid with; an information field holds no answer');
	pg_assert_same('Order 1042', _test_fmof_fill($record, '[[Order ^^order_number^^||No order]]'), 'in a conditional');

	$free = _test_fmof_record($fields, array(11 => 'Hello'), array('order_number' => null, 'paid' => ''));
	pg_assert_same('No order', _test_fmof_fill($free, '[[Order ^^order_number^^||No order]]'), 'no order');
	pg_assert_same('Order  ^^unknown^^', _test_fmof_fill($free, 'Order ^^order_number^^ ^^unknown^^'), 'an unknown name is left as written');
}

// Every other standard field still wins over a form's field of its name.
function test_form_mail_other_standard_fields_still_win()
{
	$record = _test_fmof_record(array(11 => array('reference_code', 'text box')), array(11 => 'mine'));

	pg_assert_same('REF1', _test_fmof_fill($record, '^^reference_code^^'), 'the record\'s code');
}
