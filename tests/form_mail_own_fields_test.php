<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the subject and the plain text body of a form's e-mails
 * (get_variable_submitted_form_data_for_content(), includes/fn/content.php):
 * the form's own order_number or paid field over the payment column of that
 * name, in [[...]] and in ^^name^^, and a form without such a field; and an
 * answer that points at a record, printed by the record's title.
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
// 'answers' (field id => what the visitor sent, no key for an empty field, a
// list for several stored rows). 'kinds' (field id => kind) are the fields that
// point at records, whose titles are 'titles' (code => title).
// 'texts' answers pg_form_mail_option_texts() for a page.
function _test_fmof_fill($record, $content, $html = false)
{
	static $run = null;
	if ($run === null) {
		$code = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/content.php');
		$found = preg_match('/^function get_variable_submitted_form_data_for_content\([^)]*\)\s*\{(.*?)\n\}/ms', $code, $m);
		pg_assert_same(1, $found, 'the function is found');
		$body = preg_replace(
			array('/\bpg_form_mail_option_texts\(/', '/\bget_standard_fields_for_view\(/', '/\bpg_schema_has\(/', '/\bdb_q\(/', '/\bmysqli_fetch_assoc\(/', '/\bpg_submitted_form_reference_kinds\(/', '/\bpg_form_reference_titles\(/'),
			array('$texts_of(', '$standard_list(', '$schema_has(', '$db_q(', '$fetch(', '$kinds_of(', '$titles_of('),
			$m[1]
		);
		$run = eval('return function ($current_page_id, $submitted_form_id, $content, $prepare_for_html, $standard_list, $schema_has, $db_q, $fetch, $kinds_of, $titles_of, $texts_of) {' . $body . "\n};");
	}

	$standard = array();
	foreach (array('reference_code', 'order_number', 'paid') as $name) {
		$standard[] = array('name' => $name, 'value' => $name, 'sql_name' => 'forms.' . $name, 'type' => '');
	}

	return $run(3, 7, $content, $html, function () use ($standard) {
		return $standard;
	}, function () {
		return true;
	}, function ($sql, $params = array()) use ($record) {
		$rows = array();
		if (preg_match('/SELECT data\s+FROM form_data\b/', $sql)) {
			foreach ($record['answers'][(int) $params[1]] as $data) {
				$rows[] = array('data' => $data);
			}
		} elseif (preg_match('/FROM form_data\b/', $sql)) {
			foreach ($record['fields'] as $field) {
				if (!isset($record['answers'][$field['id']])) continue;
				$given = (array) $record['answers'][$field['id']];
				$rows[] = array('form_field_id' => $field['id'], 'data' => $given[0], 'number_of_values' => count($given),
					'name' => $field['name'], 'type' => $field['type'], 'office_use_only' => 0, 'rules' => null, 'file_name' => $record['files'][$field['id']] ?? null,
					'data_type' => $record['data_types'][$field['id']] ?? 'standard');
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
	}, function ($ids) use ($record) {
		return array_intersect_key($record['kinds'] ?? array(), array_flip($ids));
	}, function ($kind, $values) use ($record) {
		return pg_form_reference_titles($kind, $values, null, function ($kind, $code) use ($record) {
			return $record['titles'][$code] ?? null;
		});
	}, function ($page_id) use ($record) {
		return isset($record['texts']) ? $record['texts']($page_id) : array();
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

// An answer is printed as typed: a ^^name^^ in it is not filled in, and does
// not take the place of the subject's own ^^name^^.
function test_form_mail_answer_is_never_read_as_a_variable()
{
	$fields = array(11 => array('title', 'text box'), 12 => array('city', 'text box'));

	foreach (array('^^city^^', '[[^^city^^||none]]', '^^title^^', '$1 \\1', '<b>"a" & b</b>') as $typed) {
		$record = _test_fmof_record($fields, array(11 => $typed, 12 => 'Izmir'));
		pg_assert_same('New: ' . $typed . ' in Izmir, ' . $typed . ' ^^unknown^^ Izmir',
			_test_fmof_fill($record, 'New[[: ^^title^^]] in ^^city^^, ^^title^^ ^^unknown^^ ^^city^^'), $typed);
	}
}

// An answer of blanks alone names nothing.
function test_form_mail_blank_answer_is_no_answer()
{
	$record = _test_fmof_record(array(11 => array('title', 'text box')), array(11 => " \n "));

	pg_assert_same('New reply', _test_fmof_fill($record, 'New reply[[: ^^title^^]]'), 'no colon with nothing after it');
	pg_assert_same('Zero: 0', _test_fmof_fill(_test_fmof_record(array(11 => array('title', 'text box')), array(11 => '0')), 'Zero[[: ^^title^^]]'), 'a zero is an answer');
}

// An answer that points at a record, a product or a page is printed by its
// title; one that may not be told, or is gone, by what is stored.
function test_form_mail_names_what_an_answer_points_at()
{
	$record = _test_fmof_record(
		array(11 => array('home', 'pick list'), 12 => array('also', 'check box'), 13 => array('gone', 'pick list'), 14 => array('empty', 'pick list'), 15 => array('note', 'text box')),
		array(11 => 'AAA', 12 => array('AAA', 'BBB', 'GONE'), 13 => 'GONE', 15 => 'AAA')
	) + array(
		'kinds'  => array_fill_keys(array(11, 12, 13, 14), array('kind' => 'reference', 'reference_page_id' => 9)),
		'titles' => array('AAA' => 'Flat <b>&</b> "sea" $1 \\1', 'BBB' => 'Taş ev'),
	);
	$title = $record['titles']['AAA'];

	pg_assert_same('Viewing: ' . $title, _test_fmof_fill($record, 'Viewing: ^^home^^'), 'a subject');
	pg_assert_same('<p>' . h($title) . '</p>', _test_fmof_fill($record, '<p>^^home^^</p>', true), 'escaped once in HTML');
	pg_assert_same($title . ', Taş ev, GONE', _test_fmof_fill($record, '^^also^^'), 'several answers');
	pg_assert_same('GONE', _test_fmof_fill($record, '^^gone^^'), 'one that may not be told');
	pg_assert_same('AAA', _test_fmof_fill($record, '^^note^^'), 'a field that points at nothing');
	pg_assert_same('About ' . $title . '|none', _test_fmof_fill($record, '[[About ^^home^^||none]]|[[^^empty^^||none]]'), 'in a conditional');
	pg_assert_same('Yes', _test_fmof_fill($record, '^^also^^%%Yes|No%%'), 'a check box printed as one of two texts');
}

// The mail program has no session, so neither the drawing nor its address
// opens there: the owner's own text says what the form's view says.
function test_form_mail_writes_a_signature_in_words()
{
	$record = array('standard' => array(), 'fields' => array(array('id' => 9, 'name' => 'sign', 'type' => 'signature', 'wysiwyg' => 0)),
		'answers' => array(9 => ''), 'files' => array(9 => 'drawing.png'), 'kinds' => array(), 'titles' => array());

	pg_assert_same('Signed: Signed', _test_fmof_fill($record, 'Signed: ^^sign^^'), 'plain text');
	pg_assert_same('<p>Signed</p>', _test_fmof_fill($record, '<p>^^sign^^</p>', true), 'HTML');
	pg_assert_same('Signed: ', _test_fmof_fill(array('files' => array()) + $record, 'Signed: ^^sign^^'), 'left empty');
}
