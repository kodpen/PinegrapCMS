<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a form's answers summary (includes/fn/form_summary.php): each
 * shape, the list's period and the folder rule carried by every query, an
 * empty form and a period without a submission, over a recorded fake
 * database.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_summary.php');

// A list filter as pg_submitted_form_list_filter() answers it, with a
// period and, when $folders is given, the folder rule of a role-3 viewer.
function form_summary_test_filter($folders = null)
{
	$conditions = array('(forms.submitted_timestamp >= ?)', '(forms.submitted_timestamp <= ?)');
	$params = array(1000, 2000);

	if ($folders !== null) {
		$conditions[] = '(page.page_folder IN (' . implode(', ', array_fill(0, count($folders), '?')) . '))';
		$params = array_merge($params, $folders);
	}

	return array(
		'tables' => 'forms LEFT JOIN page ON forms.page_id = page.page_id',
		'condition' => implode(' AND ', $conditions),
		'params' => $params,
	);
}

// A fake database: answers each query by the first pattern its SQL holds,
// and keeps every query it was asked.
function form_summary_test_run(array $answers, array &$log)
{
	return function ($sql, $params) use ($answers, &$log) {
		$log[] = array('sql' => $sql, 'params' => $params);

		foreach ($answers as $pattern => $rows) {
			if (strpos($sql, $pattern) !== false) {
				return is_callable($rows) ? $rows($params) : $rows;
			}
		}

		return array();
	};
}

function form_summary_test_fields()
{
	return array(
		array('id' => '1', 'name' => 'info', 'label' => '', 'type' => 'information', 'office_use_only' => '0', 'rules' => ''),
		array('id' => '2', 'name' => 'stars', 'label' => 'How was it?', 'type' => 'radio button', 'office_use_only' => '0',
			'rules' => '{"kind":{"is":"rating","count":5}}'),
		array('id' => '3', 'name' => 'colour', 'label' => 'Colour:', 'type' => 'radio button', 'office_use_only' => '0', 'rules' => ''),
		array('id' => '4', 'name' => 'notes', 'label' => 'Notes', 'type' => 'text area', 'office_use_only' => '0', 'rules' => ''),
		array('id' => '5', 'name' => 'day', 'label' => 'Day', 'type' => 'date', 'office_use_only' => '0', 'rules' => ''),
		array('id' => '6', 'name' => 'staff', 'label' => 'Staff note', 'type' => 'text box', 'office_use_only' => '1', 'rules' => ''),
		array('id' => '7', 'name' => 'grid', 'label' => 'Grid', 'type' => 'check box', 'office_use_only' => '0',
			'rules' => '{"kind":{"is":"table"}}'),
	);
}

function form_summary_test_db()
{
	return array(
		'FROM form_fields' => form_summary_test_fields(),
		'FROM form_field_options' => array(
			array('form_field_id' => '3', 'label' => 'Red', 'value' => 'red'),
			array('form_field_id' => '3', 'label' => 'Blue', 'value' => 'blue'),
			array('form_field_id' => '3', 'label' => 'Green', 'value' => 'green'),
			array('form_field_id' => '7', 'label' => 'A', 'value' => 'a'),
		),
		'COUNT(*) AS total' => array(array('total' => '10')),
		'GROUP BY form_data.form_field_id' => array(
			array('field_id' => '4', 'answers' => '2'),
			array('field_id' => '5', 'answers' => '7'),
		),
		'GROUP BY answer' => function ($params) {
			$field = end($params);
			if ($field === '2') {
				return array(array('answer' => '5', 'answers' => '2'), array('answer' => '3', 'answers' => '1'),
					array('answer' => '4', 'answers' => '1'), array('answer' => '9', 'answers' => '3'));
			}
			if ($field === '3') {
				return array(array('answer' => 'blue', 'answers' => '3'), array('answer' => 'red', 'answers' => '1'),
					array('answer' => 'pink', 'answers' => '1'));
			}
			return array();
		},
		'ORDER BY forms.submitted_timestamp DESC' => array(
			array('form_id' => '9', 'submitted' => '1900', 'answer' => 'Lovely'),
			array('form_id' => '8', 'submitted' => '1800', 'answer' => 'Too slow'),
		),
	);
}

function form_summary_test_summary(&$log, $filter = null, $db = null)
{
	$log = array();

	return pg_form_summary(array('role' => 3), 44, array(
		'run' => form_summary_test_run($db === null ? form_summary_test_db() : $db, $log),
		'filter' => ($filter === null) ? form_summary_test_filter() : $filter,
		'rules' => true,
	));
}

function form_summary_test_entry($summary, $id)
{
	foreach ($summary['fields'] as $entry) {
		if ($entry['id'] === $id) {
			return $entry;
		}
	}

	return null;
}

function test_form_summary_shape_by_kind()
{
	pg_assert_same('number', pg_form_summary_shape(array('is' => 'rating', 'count' => 5)));
	pg_assert_same('choice', pg_form_summary_shape(array('is' => 'pick list')));
	pg_assert_same('choice', pg_form_summary_shape(array('is' => 'radio button')));
	pg_assert_same('choice', pg_form_summary_shape(array('is' => 'check box')));
	pg_assert_same('text', pg_form_summary_shape(array('is' => 'text box')));
	pg_assert_same('text', pg_form_summary_shape(array('is' => 'text area')));
	pg_assert_same('text', pg_form_summary_shape(array('is' => 'email address')));
	pg_assert_same('count', pg_form_summary_shape(array('is' => 'date')));
	pg_assert_same('count', pg_form_summary_shape(array('is' => 'file upload')));
	pg_assert_same('count', pg_form_summary_shape(array('is' => 'signature')));
	pg_assert_same('count', pg_form_summary_shape(null));
	// A kind not built yet falls back to its control's shape.
	pg_assert_same('choice', pg_form_summary_shape(pg_cf_field_kind(array('type' => 'check box', 'rules' => '{"kind":{"is":"ranking"}}'))));
}

function test_form_summary_lists_the_fields_in_order_without_staff_or_information()
{
	$summary = form_summary_test_summary($log);

	pg_assert_same(10, $summary['submissions']);
	pg_assert_same(array(2, 3, 4, 5, 7), array_column($summary['fields'], 'id'));
	pg_assert_same('Colour:', form_summary_test_entry($summary, 3)['label']);
	pg_assert_contains('ORDER BY sort_order, id', $log[0]['sql']);
	pg_assert_same(array('44'), $log[0]['params']);
}

function test_form_summary_number_shape()
{
	$entry = form_summary_test_entry(form_summary_test_summary($log), 2);

	pg_assert_same('number', $entry['shape']);
	pg_assert_same(4, $entry['answers'], 'the values in the scale');
	pg_assert_same(5, $entry['scale']);
	pg_assert_same(array(0, 0, 1, 1, 2), array_column($entry['values'], 'count'), 'every value 1..5, 9 left out');
	pg_assert_same(array('1', '2', '3', '4', '5'), array_column($entry['values'], 'value'));
	pg_assert_same(4.25, $entry['average']);

	$none = pg_form_summary_number(array('is' => 'rating', 'count' => 3), array());
	pg_assert_same(null, $none['average']);
	pg_assert_same(array(0, 0, 0), array_column($none['values'], 'count'));
}

function test_form_summary_choice_shape()
{
	$entry = form_summary_test_entry(form_summary_test_summary($log), 3);

	pg_assert_same('choice', $entry['shape']);
	pg_assert_same(array('blue', 'red', 'pink', 'green'), array_column($entry['options'], 'value'), 'most first; an option before a gone value on a tie');
	pg_assert_same(array('Blue', 'Red', 'pink', 'Green'), array_column($entry['options'], 'label'));
	pg_assert_same(array(3, 1, 1, 0), array_column($entry['options'], 'count'));
	pg_assert_same(5, $entry['answers'], 'one answer a submission: the sum of its values');
	pg_assert_same(0.6, $entry['options'][0]['share']);
	pg_assert_false($entry['options'][2]['option'], 'a stored value that is no option');

	$tie = pg_form_summary_choice(array(array('label' => 'X', 'value' => 'x'), array('label' => 'Y', 'value' => 'y')), array(), 0);
	pg_assert_same(array('x', 'y'), array_column($tie, 'value'), 'the form order breaks a tie');
	pg_assert_same(0, $tie[0]['share']);
}

function test_form_summary_text_and_count_shapes()
{
	$summary = form_summary_test_summary($log);
	$text = form_summary_test_entry($summary, 4);
	$date = form_summary_test_entry($summary, 5);

	pg_assert_same('text', $text['shape']);
	pg_assert_same(2, $text['answers']);
	pg_assert_same(array('Lovely', 'Too slow'), array_column($text['latest'], 'text'));
	pg_assert_same(9, $text['latest'][0]['form_id']);
	pg_assert_same('count', $date['shape']);
	pg_assert_same(7, $date['answers']);
	pg_assert_false(isset($date['latest']));

	foreach ($log as $query) {
		if (strpos($query['sql'], 'ORDER BY forms.submitted_timestamp DESC') !== false) {
			pg_assert_contains('LIMIT 5', $query['sql']);
		}
	}
}

function test_form_summary_kind_not_built_falls_back_to_its_control()
{
	$entry = form_summary_test_entry(form_summary_test_summary($log), 7);

	pg_assert_same('check box', $entry['kind']);
	pg_assert_same('choice', $entry['shape']);
	pg_assert_same(0, $entry['answers']);
	pg_assert_same(array(0), array_column($entry['options'], 'count'));
}

function test_form_summary_one_query_a_field_at_most()
{
	form_summary_test_summary($log);

	// Fields, total, answers, options, then one for the rating, the choice,
	// the check boxes and the text; the date needs none.
	pg_assert_same(8, count($log));

	// Only the fields not counted by their values are in the answers query.
	pg_assert_contains('(form_data.form_field_id IN (?, ?, ?))', $log[2]['sql']);
	pg_assert_same(array('4', '5', '7'), array_slice($log[2]['params'], -3));
}

function test_form_summary_multiple_answers()
{
	pg_assert_true(pg_form_summary_multiple(array('type' => 'check box')));
	pg_assert_true(pg_form_summary_multiple(array('type' => 'pick list', 'multiple' => '1')));
	pg_assert_false(pg_form_summary_multiple(array('type' => 'pick list', 'multiple' => '0')));
	pg_assert_false(pg_form_summary_multiple(array('type' => 'radio button')));
}

function test_form_summary_period_and_complete_in_every_query()
{
	form_summary_test_summary($log);

	foreach (array_slice($log, 1) as $query) {
		if (strpos($query['sql'], 'FROM form_field_options') !== false) {
			continue;
		}
		pg_assert_contains('(forms.submitted_timestamp >= ?)', $query['sql']);
		pg_assert_contains("(forms.complete = '1')", $query['sql']);
		pg_assert_contains('(forms.page_id = ?)', $query['sql']);
		pg_assert_same(array(1000, 2000, '44'), array_slice($query['params'], 0, 3));
		pg_assert_same(substr_count($query['sql'], '?'), count($query['params']), 'every placeholder bound');
	}
}

function test_form_summary_folder_rule_in_every_query()
{
	form_summary_test_summary($log, form_summary_test_filter(array('3', '8')));

	foreach (array_slice($log, 1) as $query) {
		if (strpos($query['sql'], 'FROM form_field_options') !== false) {
			continue;
		}
		pg_assert_contains('(page.page_folder IN (?, ?))', $query['sql']);
		pg_assert_same(array(1000, 2000, '3', '8', '44'), array_slice($query['params'], 0, 5));
		pg_assert_same(substr_count($query['sql'], '?'), count($query['params']));
	}
}

function test_form_summary_period_from_the_list_filter()
{
	$_SESSION['software']['forms']['view_submitted_forms'] = array();
	unset($_SESSION['software']['list_state']['view_submitted_forms']);
	pg_submitted_form_list_defaults(array());
	$_SESSION['software']['forms']['view_submitted_forms'] = array_merge($_SESSION['software']['forms']['view_submitted_forms'], array(
		'start_month' => '1', 'start_day' => '2', 'start_year' => '2026',
		'stop_month' => '3', 'stop_day' => '4', 'stop_year' => '2026', 'date_type' => 'submitted'));

	$queries = pg_form_summary_queries(pg_submitted_form_list_filter(array('role' => 1, 'id' => 1)), 44);

	pg_assert_contains('(forms.submitted_timestamp >= ?)', $queries['total']['sql']);
	pg_assert_same(array(mktime(0, 0, 0, 1, 2, 2026), mktime(23, 59, 59, 3, 4, 2026)), array_slice($queries['total']['params'], 0, 2));
	pg_assert_same('44', end($queries['total']['params']));
}

function test_form_summary_empty_form_and_empty_period()
{
	$db = form_summary_test_db();
	$db['FROM form_fields'] = array();
	$summary = form_summary_test_summary($log, null, $db);

	pg_assert_same(array(), $summary['fields'], 'a form without fields');
	pg_assert_same(2, count($log), 'only the fields and the total');

	$db = form_summary_test_db();
	$db['COUNT(*) AS total'] = array(array('total' => '0'));
	$summary = form_summary_test_summary($log, null, $db);

	pg_assert_same(0, $summary['submissions']);
	pg_assert_same(array(0, 0, 0, 0, 0), array_column($summary['fields'], 'answers'));
	pg_assert_same(null, form_summary_test_entry($summary, 2)['average']);
	pg_assert_same(array(), form_summary_test_entry($summary, 4)['latest']);
	pg_assert_same(3, count($log), 'fields, total, options: nothing over the answers');
}
