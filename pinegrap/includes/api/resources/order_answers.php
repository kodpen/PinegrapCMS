<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// The answers of an order line's product form corrected over the API, as
// "Edit the answers" of View Order corrects them, and what GET /orders/{id}
// says about them for it. Which answers may change, until when, the checks and
// the write are includes/fn/order_line_answers.php; this file reads and writes
// the API's forms of them.

if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL')) {
	exit;
}

require_once(dirname(__FILE__) . '/forms.php');
require_once(dirname(__FILE__) . '/orders.php');

// The HTTP answer of a refusal of pg_order_line_answers_refusal() or of the
// save: array(status, code, message, field). An order never placed and a
// cancelled one have the codes POST /orders/{id}/shipment gives them. Pure.
function api_order_answers_refusal($refusal, $order_status) {

	$text = pg_order_line_answers_refusal_text($refusal);

	switch ($refusal) {

		case 'status':

			return array(409, ((string)$order_status === 'cancelled') ? 'order_cancelled' : 'order_incomplete', $text, null);

		case 'sent':

			return array(409, 'piece_not_waiting', $text, null);

		case 'busy':

			return array(409, 'order_busy', lang('Somebody else is sending this order at the moment. Nothing was saved, send the call again.'), null);

		case 'failed':

			return array(500, 'server_error', $text, null);

	}

	return array(422, 'validation_failed', lang('The line has no such piece.'), 'unit');

}

// The refusal of an answer that is a file or a signature.
function api_order_answers_file_refusal($label) {

	return array(409, 'answer_is_file', lang(array(
		'string' => '{var:1} is a file or a signature of the customer and is not changed here.',
		'vars'   => $label
	)), 'answers');

}

// A field of pg_order_line_answers_from_rows() as GET /orders/{id} tells it to
// whoever wants to write its answer. Pure.
function api_order_answer_field_present($field) {

	$options = array();

	foreach ($field['options'] as $option) {

		$options[] = array('label' => (string)$option['label'], 'value' => (string)$option['value']);

	}

	return array(
		'field_id'   => (int)$field['id'],
		'label'      => (string)$field['label'],
		'type'       => (string)$field['type'],
		'required'   => ((int)$field['required'] === 1),
		'multiple'   => pg_order_line_answers_several($field),
		'rich_text'  => ((int)$field['wysiwyg'] === 1),
		'format'     => api_form_field_format(array('type' => $field['type'])),
		'max_length' => ((int)$field['maxlength'] > 0) ? (int)$field['maxlength'] : null,
		'options'    => $options,
		'changeable' => (bool)$field['editable']
	);

}

// What api_order_answer_field_present() returns.
function api_order_answer_field_schema() {

	return array(
		'field_id'   => 'integer',
		'label'      => 'string',
		'type'       => 'string',
		'required'   => 'boolean',
		'multiple'   => 'boolean',
		'rich_text'  => 'boolean',
		'format'     => 'string?',
		'max_length' => 'integer?',
		'options'    => array(array('label' => 'string', 'value' => 'string')),
		'changeable' => 'boolean'
	);

}

// Whether the answers of one piece may still be changed and, when not, the
// code and the message POST /orders/{id}/answers would refuse them with. Pure.
//
// $line    pg_order_line_answers_line()
// $fields  the piece's pg_order_line_answers_from_rows()
function api_order_answer_unit_present($line, $unit, $fields) {

	$refusal = pg_order_line_answers_refusal($line['status'], $unit, $line['pieces'], $line['units']);

	$reason = ($refusal === '') ? null : api_order_answers_refusal($refusal, $line['status']);

	if (($reason === null) && !array_filter(array_column($fields, 'editable'))) {

		$reason = api_order_answers_file_refusal(implode(', ', array_column($fields, 'label')));

	}

	return array(
		'unit'        => (int)$unit,
		'changeable'  => ($reason === null),
		'reason'      => ($reason === null) ? null : $reason[1],
		'reason_text' => ($reason === null) ? null : $reason[2]
	);

}

// What api_order_answer_unit_present() returns.
function api_order_answer_unit_schema() {

	return array(
		'unit'        => 'integer',
		'changeable'  => 'boolean',
		'reason'      => 'string?',
		'reason_text' => 'string?'
	);

}

// The fields and the pieces of the lines that have answers, by line id:
// array('fields' => ..., 'units' => ...). $item_ids are those lines; an order
// without any costs no query. A field stands once, however many pieces
// answered it.
function api_order_answers_correctable($order_id, $item_ids) {

	if (!$item_ids) {

		return array();

	}

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_line_answers.php');

	$order_id = (int)$order_id;

	$units = pg_orders_units_to_send(array($order_id));

	$units = isset($units[$order_id]) ? $units[$order_id] : array();

	$out = array();

	foreach (pg_order_line_answers_read("(form_data.order_id = '" . $order_id . "') AND (form_data.order_item_id > 0)") as $item_id => $pieces) {

		$line = in_array($item_id, $item_ids) ? pg_order_line_answers_line($order_id, $item_id, $units) : null;

		if ($line === null) {

			continue;

		}

		ksort($pieces);

		$out[$item_id] = array('fields' => array(), 'units' => array());

		$seen = array();

		foreach ($pieces as $unit => $fields) {

			$out[$item_id]['units'][] = api_order_answer_unit_present($line, $unit, $fields);

			foreach (array_diff_key($fields, $seen) as $id => $field) {

				// A row that names no field cannot be sent back.
				if ($id > 0) {

					$out[$item_id]['fields'][] = api_order_answer_field_present($field);

				}

				$seen[$id] = true;

			}

		}

	}

	return $out;

}

// The {field_id, value} objects of answers or answers_was as field id => the
// values sent, or the refusal as a string. An object without a value is
// refused: read as empty it would clear the answer. Pure.
function api_order_answers_items($items) {

	$values = array();

	foreach ((array)$items as $item) {

		$id = (is_array($item) && isset($item['field_id']) && is_scalar($item['field_id'])) ? (string)$item['field_id'] : '';

		if ((preg_match('/^[1-9]\d{0,9}$/D', $id) !== 1) || !array_key_exists('value', $item) || is_bool($item['value'])
			|| (!is_scalar($item['value']) && ($item['value'] !== null))) {

			return lang('Each answer must be an object of {field_id, value}.');

		}

		$values[(int)$id][] = (string)$item['value'];

	}

	return $values;

}

// The answer as GET /orders/{id} gives it in answers[].value.
function api_order_answers_value($field) {

	return implode(', ', array_map(function ($data) {
		return api_order_answer_out($data, api_order_answers_base());
	}, $field['stored']));

}

// Values sent for a field as the panel's form would post them: a list for a
// field of several choices, whose choices may also come joined as they are
// read; a rich text answer filtered and with the site's own addresses as the
// editor shows them, so that one sent twice is the stored one the second time.
function api_order_answers_typed($field, $values) {

	if (pg_order_line_answers_several($field)) {

		return pg_order_line_answers_choices($values, array_merge(array_column($field['options'], 'value'), (array)$field['shown']));

	}

	$value = (string)$values[0];

	if ((int)$field['wysiwyg'] !== 1) {

		return $value;

	}

	$base = api_order_answers_base();

	$value = str_replace(array('href="' . $base, 'src="' . $base), array('href="' . PATH, 'src="' . PATH), $value);

	return pg_submitted_form_shown_answer($field, pg_submitted_form_rich_text_in($value, true));

}

// What was sent, as pg_order_line_answers_save() takes it, or the refusal.
//
// answers_was becomes the mark of the stored answer where the caller read that
// one, and a mark that fits none where it read another: the save compares it
// again under its lock, so a change in between is met there.
//
// $fields  the piece's pg_order_line_answers_fields()
// Returns  posted (field id => value), opened (field id => mark), refusal
//          (null, or array(status, code, message, field))
function api_order_answers_sent($fields, $answers, $answers_was) {

	$out = array('posted' => array(), 'opened' => array(), 'refusal' => null);

	$sent = api_order_answers_items($answers);

	$read = api_order_answers_items($answers_was);

	foreach (array('answers' => $sent, 'answers_was' => $read) as $name => $values) {

		if (is_string($values)) {

			$out['refusal'] = array(422, 'validation_failed', $values, $name);

			return $out;

		}

		foreach (array_keys(array_diff_key($values, $fields)) as $id) {

			$out['refusal'] = array(422, 'validation_failed', lang(array(
				'string' => 'This piece has no answer with the field_id {var:1}.',
				'vars'   => $id
			)), $name);

			return $out;

		}

	}

	if (!$sent) {

		$out['refusal'] = array(422, 'validation_failed', lang('No writable field was sent.'), 'answers');

		return $out;

	}

	foreach ($sent as $id => $values) {

		$field = $fields[$id];

		if (!$field['editable']) {

			$out['refusal'] = api_order_answers_file_refusal($field['label']);

			return $out;

		}

		if ((count($values) > 1) && !pg_order_line_answers_several($field)) {

			$out['refusal'] = array(422, 'validation_failed', lang(array(
				'string' => 'The field {var:1} takes one answer and was sent more than once.',
				'vars'   => $field['label']
			)), 'answers');

			return $out;

		}

		$now = api_order_answers_value($field);

		$same = function ($values) use ($field, $now) {

			return (pg_submitted_form_comparable_answer($field, $values) === pg_submitted_form_comparable_answer($field, $now))
				|| (pg_submitted_form_comparable_answer($field, api_order_answers_typed($field, $values)) === pg_submitted_form_comparable_answer($field, $field['shown']));

		};

		if ($same($values)) {

			// Sent back as it was read, whatever its form.
			$out['posted'][$id] = $field['shown'];

		} else {

			$out['posted'][$id] = api_order_answers_typed($field, $values);

			// The site's own day order says nothing to a program.
			$format = api_form_field_format(array('type' => $field['type']));

			if (($field['type'] !== 'email address') && ($format !== null) && pg_submitted_form_unreadable_answer($field['type'], $out['posted'][$id])) {

				$out['refusal'] = array(422, 'validation_failed', lang(array(
					'string' => 'The answer to {var:1} must be sent as {var:2}.',
					'vars'   => array($field['label'], $format)
				)), 'answers');

				return $out;

			}

		}

		if (isset($read[$id])) {

			$out['opened'][$id] = $same($read[$id]) ? pg_submitted_form_opened_mark($field['shown']) : 'other';

		}

	}

	return $out;

}

// The refusal of answers that were checked, null when there is none: the
// wrong ones each in error.errors, else those somebody changed since they
// were read, with their present text.
//
// $result  pg_order_line_answers_check() or pg_order_line_answers_save()
// $items   answers as it was sent; an error names its place there
// Returns  array(status, code, message, field, errors)
function api_order_answers_checked_refusal($result, $items) {

	if ($result['errors']) {

		$errors = array();

		$places = array_map('intval', array_column(array_values($items), 'field_id'));

		foreach ($result['errors'] as $id => $message) {

			$errors[] = api_field_error('answers[' . (int)array_search((int)$id, $places, true) . ']', 'invalid', html_entity_decode($message, ENT_QUOTES, 'UTF-8'));

		}

		return array(422, 'validation_failed', $errors[0]['message'], 'answers', $errors);

	}

	$changed = array();

	foreach ($result['conflicts'] as $id) {

		$field = $result['fields'][$id];

		$now = api_order_answers_value($field);

		$changed[] = ($now === '')
			? lang(array('string' => '{var:1} was changed in the meantime and is empty now.', 'vars' => $field['label']))
			: lang(array('string' => '{var:1} was changed in the meantime and now reads: {var:2}', 'vars' => array($field['label'], $now)));

	}

	return $changed ? array(409, 'answer_changed', implode(' ', $changed), 'answers_was', null) : null;

}

// POST /orders/{id}/answers
function api_orders_answers_update($params) {

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_line_answers.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_answers.php');

	$id = (int)$params['id'];

	$order = api_row("SELECT id, order_number, status FROM orders WHERE id = '" . $id . "' LIMIT 1");

	if ($order === null) {

		api_fail_not_found(lang('Order'));

	}

	$item_id = (int)$params['order_item_id'];

	$line = pg_order_line_answers_line($id, $item_id);

	if ($line === null) {

		api_fail_validation(lang('That line is not one of this order\'s.'), 'order_item_id');

	}

	// Which piece, asked for only where the line has a form for each.
	$unit = isset($params['unit']) ? (int)$params['unit'] : (($line['pieces'] > 1) ? 0 : 1);

	$refuse = function ($refusal) use ($order) {

		$refusal = is_string($refusal) ? api_order_answers_refusal($refusal, $order['status']) : $refusal;

		api_fail($refusal[0], $refusal[1], $refusal[2], $refusal[3], isset($refusal[4]) ? $refusal[4] : null);

	};

	$refusal = pg_order_line_answers_refusal($line['status'], $unit, $line['pieces'], $line['units']);

	if (($refusal === 'missing') && !isset($params['unit'])) {

		api_fail_validation(lang('Every piece of this line has its own answers: say which one with unit.'), 'unit');

	}

	if ($refusal !== '') {

		$refuse($refusal);

	}

	$sent = api_order_answers_sent(pg_order_line_answers_fields($item_id, $unit), $params['answers'], isset($params['answers_was']) ? $params['answers_was'] : array());

	if ($sent['refusal'] !== null) {

		$refuse($sent['refusal']);

	}

	if (api_dry_run_requested()) {

		$checked = pg_order_line_answers_check($id, $item_id, $unit, $sent['posted'], array(), $sent['opened']);

		$refusal = ($checked['refusal'] !== '') ? $checked['refusal'] : api_order_answers_checked_refusal($checked, $params['answers']);

		if ($refusal !== null) {

			$refuse($refusal);

		}

		$left = pg_subscription_answers_left($id, $item_id, $unit, $checked['fields'], $checked['changes']);

		api_dry_run_stop('updated', 'order_answers', array(
			'order_id'      => $id,
			'order_item_id' => $item_id,
			'unit'          => $unit,
			'changed'       => count($checked['changes']),
			'field_ids'     => array_keys($checked['changes']),
			'subscription_id' => ($left > 0) ? $left : null,
			'subscription_notice' => ($left > 0) ? pg_subscription_answers_left_text($left) : null
		));

	}

	$app = api_current_app();

	$saved = pg_order_line_answers_save($id, $item_id, $unit, $sent['posted'], array(), $sent['opened'], lang(array(
		'string' => 'The product form answers of an item in order ({var:1}) were corrected through the API by the application {var:2} (key {var:3}).',
		'vars'   => array($line['order_number'], $app['name'], $app['api_key'])
	)), $app['owner']['username']);

	$refusal = ($saved['refusal'] !== '') ? $saved['refusal'] : api_order_answers_checked_refusal($saved, $params['answers']);

	if ($refusal !== null) {

		$refuse($refusal);

	}

	$answers = api_order_item_answers($id);

	$left = pg_subscription_answers_left($id, $item_id, $unit, $saved['fields'], $saved['changes']);

	api_ok(api_order_answers_present($id, $item_id, $unit, $saved['changed'], isset($answers[$item_id]) ? $answers[$item_id] : array(), $order['order_number'], $left));

}

// The answer of the correction: how many answers it changed, 0 when they
// already read as sent, and the piece's answers as GET /orders/{id} gives
// them, without those about a bundle's products, whose pieces count apart.
// $left: the subscription whose next orders keep the earlier answers
// (pg_subscription_answers_left()), 0 for none. Pure.
function api_order_answers_present($order_id, $item_id, $unit, $changed, $answers, $order_number = '', $left = 0) {

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_answers.php');

	return array(
		'order_id'      => (int)$order_id,
		'order_number'  => ((int)$order_number > 0) ? (string)$order_number : null,
		'order_item_id' => (int)$item_id,
		'unit'          => (int)$unit,
		'changed'       => (int)$changed,
		'answers'       => array_values(array_filter($answers, function ($answer) use ($unit) {
			return ($answer['unit'] === (int)$unit) && empty($answer['part']);
		})),
		'subscription_id' => ((int)$left > 0) ? (int)$left : null,
		'subscription_notice' => ((int)$left > 0) ? pg_subscription_answers_left_text($left) : null
	);

}

// What api_order_answers_present() returns.
function api_order_answers_schema() {

	return array(
		'order_id'      => 'integer',
		'order_number'  => 'string?',
		'order_item_id' => 'integer',
		'unit'          => 'integer',
		'changed'       => 'integer',
		'answers'       => array(api_order_answer_schema()),
		'subscription_id' => 'integer?',
		'subscription_notice' => 'string?'
	);

}
