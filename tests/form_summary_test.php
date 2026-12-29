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

function form_summary_test_summary(&$log, $filter = null, $db = null, $kinds = array())
{
	$log = array();

	return pg_form_summary(array('role' => 3), 44, array(
		'run' => form_summary_test_run($db === null ? form_summary_test_db() : $db, $log),
		'filter' => ($filter === null) ? form_summary_test_filter() : $filter,
		'rules' => true,
		'kinds' => $kinds,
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

function test_form_summary_scale_and_picture_shapes()
{
	pg_assert_same('number', pg_form_summary_shape(array('is' => 'scale', 'from' => 0, 'to' => 10)));
	pg_assert_same('choice', pg_form_summary_shape(array('is' => 'picture')));
	pg_assert_same('table', pg_form_summary_shape(array('is' => 'table', 'table' => 't1', 'row' => 'Speed')));
	pg_assert_same('ranking', pg_form_summary_shape(array('is' => 'ranking', 'options' => array('A', 'B'))));

	$scale = pg_form_summary_number(array('is' => 'scale', 'from' => 0, 'to' => 5),
		array(array('answer' => '0', 'answers' => '1'), array('answer' => '5', 'answers' => '3'), array('answer' => '7', 'answers' => '9')));
	pg_assert_same(array('0', '1', '2', '3', '4', '5'), array_column($scale['values'], 'value'), 'From to To, none skipped');
	pg_assert_same(array(1, 0, 0, 0, 0, 3), array_column($scale['values'], 'count'), 'a value outside the scale left out');
	pg_assert_same(3.75, $scale['average']);
}

function test_form_summary_other_is_one_bar_with_its_texts()
{
	$bars = pg_form_summary_choice(
		array(array('label' => 'Red', 'value' => 'red'), array('label' => 'Blue', 'value' => 'blue')),
		array(array('answer' => 'red', 'answers' => '2'), array('answer' => 'Something else: Teal', 'answers' => '2'),
			array('answer' => 'Something else: Mauve', 'answers' => '1'), array('answer' => 'Something else', 'answers' => '1')),
		6, array('label' => 'Something else'));

	pg_assert_same(array('pg-other', 'red', 'blue'), array_column($bars, 'value'));
	pg_assert_same(4, $bars[0]['count'], 'every "Other" answer in one bar');
	pg_assert_true($bars[0]['other']);
	pg_assert_same('Something else', $bars[0]['label']);

	$db = form_summary_test_db();
	$db['FROM form_fields'] = array(
		array('id' => '3', 'name' => 'colour', 'label' => 'Colour', 'type' => 'radio button', 'office_use_only' => '0',
			'rules' => '{"other":{"label":"Other"}}'),
	);
	// Asked before the text fields' pattern, which the query holds too.
	$db = array('LIKE ?' => array(
		array('form_id' => '9', 'submitted' => '1900', 'answer' => 'Other: Teal'),
		array('form_id' => '8', 'submitted' => '1800', 'answer' => 'Other: '),
	)) + $db;
	$db['GROUP BY answer'] = array(array('answer' => 'blue', 'answers' => '3'), array('answer' => 'Other: Teal', 'answers' => '1'));
	$entry = form_summary_test_summary($log, null, $db)['fields'][0];

	pg_assert_same(array('blue', 'pg-other', 'red', 'green'), array_column($entry['options'], 'value'));
	pg_assert_same(array('Teal'), array_column($entry['other_latest'], 'text'), 'the label taken off, an empty text left out');

	$other = null;
	foreach ($log as $query) {
		if (strpos($query['sql'], 'LIKE ?') !== false) {
			$other = $query;
		}
	}
	pg_assert_contains("ESCAPE '!'", $other['sql']);
	pg_assert_same('Other: %', end($other['params']));
	pg_assert_same(substr_count($other['sql'], '?'), count($other['params']));
	pg_assert_same('50!%!_off: %', pg_form_summary_like_start('50%_off: '));
}

function test_form_summary_table_rows_are_one_card()
{
	$rules = function ($row) {
		return json_encode(array('kind' => array('is' => 'table', 'table' => 'service', 'row' => $row)));
	};
	$db = form_summary_test_db();
	$db['FROM form_fields'] = array(
		array('id' => '11', 'name' => 'speed', 'label' => 'Service · Speed', 'type' => 'radio button', 'office_use_only' => '0', 'rules' => $rules('Speed')),
		array('id' => '12', 'name' => 'care', 'label' => 'Service · Care', 'type' => 'radio button', 'office_use_only' => '0', 'rules' => $rules('Care')),
		array('id' => '4', 'name' => 'notes', 'label' => 'Notes', 'type' => 'text area', 'office_use_only' => '0', 'rules' => ''),
	);
	$db['FROM form_field_options'] = array(
		array('form_field_id' => '11', 'label' => 'Bad', 'value' => 'Bad'), array('form_field_id' => '11', 'label' => 'Good', 'value' => 'Good'),
		array('form_field_id' => '12', 'label' => 'Bad', 'value' => 'Bad'), array('form_field_id' => '12', 'label' => 'Good', 'value' => 'Good'),
	);
	$db['GROUP BY answer'] = function ($params) {
		return (end($params) === '11') ? array(array('answer' => 'Good', 'answers' => '4'), array('answer' => 'Bad', 'answers' => '1'))
			: array(array('answer' => 'Bad', 'answers' => '2'));
	};
	$db['SELECT COUNT(DISTINCT forms.id) AS answers'] = array(array('answers' => '6'));
	$summary = form_summary_test_summary($log, null, $db);

	pg_assert_same(array('table', 'text'), array_column($summary['fields'], 'shape'), 'one card at its first row\'s place');
	$table = $summary['fields'][0];
	pg_assert_same('Service', $table['label']);
	pg_assert_same(6, $table['answers'], 'the submissions that answered any row');
	pg_assert_same(array('Bad', 'Good'), array_column($table['columns'], 'label'), 'the columns in the form\'s order');
	pg_assert_same(array('Speed', 'Care'), array_column($table['rows'], 'label'));
	pg_assert_same(array(1, 4), $table['rows'][0]['counts']);
	pg_assert_same(array(2, 0), $table['rows'][1]['counts']);
	pg_assert_same(array(11, 12), $table['ids']);

	pg_assert_same('Service', pg_form_summary_table_title('Service · Speed', 'Speed'));
	pg_assert_same('', pg_form_summary_table_title('Speed', 'Speed'), 'no legend: no title');
}

function test_form_summary_ranking_by_average_place()
{
	$ranks = pg_form_summary_ranking(array('Price', 'Speed', 'Care'), array(
		array('answer' => "Speed\nPrice\nCare", 'answers' => '3'),
		array('answer' => "Price\nSpeed\nCare", 'answers' => '1'),
		array('answer' => "Care\nNope\nSpeed", 'answers' => '1'),
	));

	pg_assert_same(array('Speed', 'Price', 'Care'), array_column($ranks, 'label'), 'first place first');
	pg_assert_same(array(1.6, 1.75, 2.6), array_column($ranks, 'average'));
	pg_assert_same(array(5, 4, 5), array_column($ranks, 'count'), 'a line that is no option left out');

	$none = pg_form_summary_ranking(array('A', 'B'), array());
	pg_assert_same(array(null, null), array_column($none, 'average'));
	pg_assert_same(array('A', 'B'), array_column($none, 'label'), 'unplaced options in the form\'s order');

	$db = form_summary_test_db();
	$db['FROM form_fields'] = array(
		array('id' => '21', 'name' => 'rank', 'label' => 'Rank them', 'type' => 'text area', 'office_use_only' => '0',
			'rules' => '{"kind":{"is":"ranking","options":["Price","Speed"]}}'),
	);
	// Asked before the values' pattern, which the query holds too.
	$db = array('CAST(form_data.data AS BINARY)' => array(array('answer' => "Speed\nPrice", 'answers' => '2'))) + $db;
	$entry = form_summary_test_summary($log, null, $db)['fields'][0];

	pg_assert_same('ranking', $entry['shape']);
	pg_assert_same(2, $entry['answers']);
	pg_assert_same(array('Speed', 'Price'), array_column($entry['ranks'], 'label'));
	pg_assert_same(3, count($log), 'fields, total, ranks: no answers query for a ranking');
}

function test_form_summary_a_form_name_on_several_pages()
{
	$merged = pg_form_summary_merge(array(44, 45), array(
		array('id' => '1', 'page_id' => '44', 'name' => 'Stars'),
		array('id' => '2', 'page_id' => '44', 'name' => 'notes'),
		array('id' => '7', 'page_id' => '45', 'name' => 'phone'),
		array('id' => '8', 'page_id' => '45', 'name' => ' stars '),
		array('id' => '9', 'page_id' => '45', 'name' => ''),
	));
	pg_assert_same(array('1', '2', '7', '9'), array_column($merged, 'id'), 'the first page\'s order, then the new names');
	pg_assert_same(array(1, 8), $merged[0]['ids'], 'matched by name, trimmed, without case');
	pg_assert_same(array(9), $merged[3]['ids'], 'a field without a name stays its own');

	$db = form_summary_test_db();
	$db['FROM form_fields'] = array(
		array('id' => '3', 'page_id' => '44', 'name' => 'colour', 'label' => 'Colour', 'type' => 'radio button', 'office_use_only' => '0', 'rules' => ''),
		array('id' => '33', 'page_id' => '45', 'name' => 'Colour', 'label' => 'Colour', 'type' => 'radio button', 'office_use_only' => '0', 'rules' => ''),
	);
	$db['GROUP BY answer'] = array(array('answer' => 'blue', 'answers' => '4'));
	$log = array();
	$summary = pg_form_summary(array('role' => 3), array('44', '45'), array(
		'run' => form_summary_test_run($db, $log), 'filter' => form_summary_test_filter(), 'rules' => true, 'kinds' => array()));

	pg_assert_same(1, count($summary['fields']), 'one card for the name');
	pg_assert_same(array(3, 33), $summary['fields'][0]['ids']);
	pg_assert_contains('(page_id IN (?, ?))', $log[0]['sql']);
	pg_assert_contains('(forms.page_id IN (?, ?))', $log[1]['sql']);

	foreach ($log as $query) {
		if (strpos($query['sql'], 'GROUP BY answer') !== false) {
			pg_assert_contains('(form_data.form_field_id IN (?, ?))', $query['sql']);
			pg_assert_same(array('3', '33'), array_slice($query['params'], -2));
		}
		pg_assert_same(substr_count($query['sql'], '?'), count($query['params']));
	}
}

function test_form_summary_tab_pages()
{
	$groups = array(
		array('id' => '44,45', 'gone' => false, 'page_ids' => array('44', '45')),
		array('id' => '50', 'gone' => false, 'page_ids' => array('50')),
		array('id' => '60', 'gone' => true, 'page_ids' => array('60')),
	);

	pg_assert_same(array(), pg_submitted_form_list_summary_pages(null, $groups, ''), 'not narrowed');
	pg_assert_same(array('50'), pg_submitted_form_list_summary_pages(array('50'), $groups, ''));
	pg_assert_same(array('44', '45'), pg_submitted_form_list_summary_pages(array('45', '44'), $groups, ''), 'a form name');
	pg_assert_same(array('45'), pg_submitted_form_list_summary_pages(array('44', '45'), $groups, '45'), 'the Page filter');
	pg_assert_same(array('44'), pg_submitted_form_list_summary_pages(array('44'), $groups, ''), 'a link naming one page');
	pg_assert_same(array(), pg_submitted_form_list_summary_pages(array('44', '50'), $groups, ''), 'two forms');
	pg_assert_same(array(), pg_submitted_form_list_summary_pages(array('60'), $groups, ''), 'a gone page');
	pg_assert_same(array(), pg_submitted_form_list_summary_pages(array('50'), $groups, '', array(50)), 'a content form');

	$tabs = pg_submitted_form_list_view_tabs(true);
	pg_assert_contains('href="view_submitted_forms.php?view=summary"', $tabs);
	pg_assert_contains('pg-seg', $tabs);
	pg_assert_same(1, substr_count($tabs, 'aria-current="page"'));
	pg_assert_true(strpos($tabs, 'nav-tabs') === false);
}

function test_form_summary_cards()
{
	$empty = pg_form_summary_cards_html(array('submissions' => 0, 'fields' => array(array('id' => 2))), 'Last 30 days');
	pg_assert_contains('ws-empty', $empty, 'the look\'s empty state');
	pg_assert_contains('No submissions in this period.', $empty);
	pg_assert_contains('Last 30 days', $empty);
	pg_assert_true(strpos($empty, 'pg-card pg-look-pad') === false, 'no card in an empty period');

	$summary = form_summary_test_summary($log);
	$html = pg_form_summary_cards_html($summary, 'Last 30 days', 'view_submitted_forms.php');

	pg_assert_contains('row-cols-1 lg:row-cols-2', $html, 'two columns from 992 px, one below');
	pg_assert_same(count($summary['fields']), substr_count($html, '<section class="pg-card'), 'one card a question');
	pg_assert_contains('10 submissions', $html);
	pg_assert_contains('<p class="pg-figure-value">' . pg_format_number(4.25, 1), $html, 'the average with one decimal');
	pg_assert_contains('bi-star-fill', $html);
	// Every colour class the cards print is one the panel's Bootstrap has,
	// or the stars beside an average draw in the plain text colour.
	$bs = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/lib/bootstrap-6/css/bootstrap.min.css');
	preg_match_all('/class="([^"]*)"/', $html, $m);
	foreach (array_unique(preg_split('/\s+/', implode(' ', $m[1]))) as $class) {
		if (strpos($class, 'fg-') === 0) {
			pg_assert_true(strpos($bs, '.' . $class . '{') !== false || strpos($bs, '.' . $class . ',') !== false, 'Bootstrap 6 has .' . $class);
		}
	}
	pg_assert_contains('Too slow', $html);
	pg_assert_contains('href="view_submitted_forms.php"', $html, 'All answers opens the list');
	pg_assert_contains('style="width:60%"', $html, 'a bar at its share');
	pg_assert_true(strpos($html, '<script') === false);
	pg_assert_true(strpos($html, 'btn btn-') === false);

	$scale = pg_form_summary_card_body(array('shape' => 'number', 'kind' => 'scale', 'answers' => 0, 'average' => null, 'scale' => 10, 'values' => array()), '');
	pg_assert_contains(h(lang(array('string' => 'of {var:1}', 'vars' => 10))), $scale);

	$table = pg_form_summary_card_body(array('shape' => 'table', 'answers' => 3, 'columns' => array(array('value' => 'a', 'label' => 'A'), array('value' => 'b', 'label' => 'B')),
		'rows' => array(array('label' => 'Speed', 'answers' => 3, 'counts' => array(1, 2)))), '');
	pg_assert_contains('progress-stacked', $table);
	pg_assert_contains('aria-label="A 1, B 2"', $table);
	pg_assert_contains('pg-form-summary-legend', $table);

	$xss = pg_form_summary_card_body(array('shape' => 'text', 'answers' => 1, 'latest' => array(array('text' => '<b>x</b>'))), 'u');
	pg_assert_contains('&lt;b&gt;x&lt;/b&gt;', $xss);
}

// The Status filter "Incomplete" leaves the summary empty (it counts sent
// submissions only): the empty state says so instead of "No submissions in
// this period.", which the list's rows on the other tab contradict.
function test_form_summary_cards_incomplete_filter_says_why_empty()
{
	$empty = pg_form_summary_cards_html(array('submissions' => 0, 'fields' => array(array('id' => 2))), 'Last 30 days', 'view_submitted_forms.php', true);
	pg_assert_contains('ws-empty', $empty);
	pg_assert_contains('The summary counts sent submissions only, and the Status filter shows incomplete ones.', $empty);
	pg_assert_true(strpos($empty, 'No submissions in this period.') === false, 'not the empty period text');

	$plain = pg_form_summary_cards_html(array('submissions' => 0, 'fields' => array(array('id' => 2))), 'Last 30 days', 'view_submitted_forms.php', false);
	pg_assert_contains('No submissions in this period.', $plain);
}

/**
 * The summary's status filter: true only with the advanced filters on and
 * their Status set to Incomplete.
 */
function test_form_summary_incomplete_only()
{
	pg_assert_true(pg_form_summary_incomplete_only(array('advanced_filters' => true, 'status' => 'incomplete')));
	pg_assert_true(!pg_form_summary_incomplete_only(array('advanced_filters' => false, 'status' => 'incomplete')), 'the simple view applies no status');
	pg_assert_true(!pg_form_summary_incomplete_only(array('advanced_filters' => true, 'status' => 'complete')));
	pg_assert_true(!pg_form_summary_incomplete_only(array()));
}

function test_form_summary_rich_text_answer_is_plain()
{
	// A rich-text text area stores its answer as HTML (form_data.type
	// 'html'): the summary shows its words, not its markup.
	pg_assert_same('Hello & welcome back', pg_form_summary_answer_text("<p>Hello&nbsp;&amp; <b>welcome</b></p>\n<p>back</p>", 'html'));
	pg_assert_same('Cut in a', pg_form_summary_answer_text('<p>Cut in a</p><a hre', 'html'), 'a tag cut by the length limit');
	pg_assert_same('<b>typed</b>', pg_form_summary_answer_text('<b>typed</b>', 'standard'), 'a plain answer as typed');

	$db = form_summary_test_db();
	$db['ORDER BY forms.submitted_timestamp DESC'] = array(
		array('form_id' => '9', 'submitted' => '1900', 'answer' => '<p>Lovely <em>food</em></p>', 'type' => 'html'),
		array('form_id' => '8', 'submitted' => '1800', 'answer' => '<p></p>', 'type' => 'html'),
		array('form_id' => '7', 'submitted' => '1700', 'answer' => 'a < b', 'type' => 'standard'),
	);
	$text = form_summary_test_entry(form_summary_test_summary($log, null, $db), 4);

	pg_assert_same(array('Lovely food', 'a < b'), array_column($text['latest'], 'text'), 'an answer with no words left out');

	foreach ($log as $query) {
		if (strpos($query['sql'], 'ORDER BY forms.submitted_timestamp DESC') !== false) {
			pg_assert_contains('form_data.type AS type', $query['sql']);
		}
	}
}

function test_form_summary_values_grouped_by_exact_text()
{
	// The answers column's collation folds case, accents and trailing
	// spaces: an option renamed from "yes" to "Yes" would fold its old and
	// new answers into one group under either spelling, and the option's
	// bar could read 0. The values are grouped by their exact bytes.
	$queries = pg_form_summary_queries(form_summary_test_filter(), 44);

	pg_assert_contains('CAST(LEFT(form_data.data, 255) AS BINARY) AS answer', $queries['values']['sql']);
	pg_assert_contains('GROUP BY answer', $queries['values']['sql']);
	pg_assert_contains('SELECT CAST(form_data.data AS BINARY) AS answer', $queries['ranks']['sql']);
	pg_assert_contains('GROUP BY answer', $queries['ranks']['sql']);
}

function test_form_summary_table_title_of_a_cut_label()
{
	// form_fields.label holds 255 characters: "Legend · Row" with a long row
	// statement is stored cut, and its title is still the legend.
	$row = str_repeat('The delivery was quick and the parcel arrived whole ', 4);
	$row = trim(mb_substr($row, 0, 200, 'UTF-8'));
	$label = mb_substr('How did we do with your last order? · ' . $row, 0, 255, 'UTF-8');

	pg_assert_same('How did we do with your last order?', pg_form_summary_table_title($label, $row));
	pg_assert_same('', pg_form_summary_table_title('Service · Other', 'Speed'), 'a tail that is not the row');
	pg_assert_same('', pg_form_summary_table_title('Service · ', 'Speed'), 'an empty tail');

	// A long legend is cut on the card as any label, the whole in its title.
	$legend = str_repeat('Tell us about our service ', 8);
	$legend = trim($legend);
	$entries = pg_form_summary_tables(array(array(
		'id' => 11, 'ids' => array(11), 'name' => 'speed', 'label' => 'x', 'title' => 'x', 'shape' => 'table',
		'answers' => 1, 'table' => 't', 'row' => 'Speed', 'table_title' => $legend, 'order' => array('a' => 'A'),
		'options' => array(array('value' => 'a', 'label' => 'A', 'count' => 1, 'option' => true)),
	)));

	pg_assert_same(120, mb_strlen($entries[0]['label'], 'UTF-8'));
	pg_assert_same('…', mb_substr($entries[0]['label'], -1, 1, 'UTF-8'));
	pg_assert_same($legend, $entries[0]['title']);
}

function test_form_summary_names_referenced_records()
{
	$label = function ($kind, $code) {
		$titles = array('AAA' => 'Flat by the sea', 'BBB' => 'Flat by the sea', 'CCC' => 'Stone house');

		return ($kind['reference_page_id'] === 95) ? ($titles[$code] ?? null) : null;
	};
	$bars = pg_form_summary_choice(array(), array(
		array('answer' => 'AAA', 'answers' => '3'), array('answer' => 'CCC', 'answers' => '2'),
		array('answer' => 'BBB', 'answers' => '1'), array('answer' => 'GONE', 'answers' => '1')), 7);
	$named = pg_form_summary_reference_labels($bars, array('kind' => 'reference', 'reference_page_id' => 95), $label);

	pg_assert_same(array('Flat by the sea (AAA)', 'Stone house', 'Flat by the sea (BBB)', 'GONE'), array_column($named, 'label'));
	pg_assert_same(array('AAA', 'CCC', 'BBB', 'GONE'), array_column($named, 'value'), 'the stored answer stays the bar\'s value');
	pg_assert_same(array(3, 2, 1, 1), array_column($named, 'count'));
}

// The option reworded from "Other": the texts typed before were a bar each.
function test_form_summary_reworded_other_keeps_its_answers()
{
	$other = array('label' => 'Something else', 'earlier' => array('Other', 'Other: which'));
	$bars = pg_form_summary_choice(
		array(array('label' => 'Red', 'value' => 'red')),
		array(array('answer' => 'red', 'answers' => '2'), array('answer' => 'Other: Teal', 'answers' => '2'),
			array('answer' => 'Other: Mauve', 'answers' => '1'), array('answer' => 'Other', 'answers' => '1'),
			array('answer' => 'Something else: Plum', 'answers' => '1'), array('answer' => 'Others', 'answers' => '1')),
		8, $other);
	pg_assert_same(array('pg-other' => 5, 'red' => 2, 'Others' => 1), array_column($bars, 'count', 'value'), 'one bar for every text the option had');
	pg_assert_same('Something else', $bars[0]['label'], 'named as it is today');

	$db = form_summary_test_db();
	$db['FROM form_fields'] = array(
		array('id' => '3', 'name' => 'colour', 'label' => 'Colour', 'type' => 'radio button', 'office_use_only' => '0',
			'rules' => json_encode(array('other' => $other))),
	);
	$db = array('LIKE ?' => array(
		array('form_id' => '9', 'submitted' => '1900', 'answer' => 'Something else: Plum'),
		array('form_id' => '8', 'submitted' => '1800', 'answer' => 'Other: which: Teal'),
		array('form_id' => '7', 'submitted' => '1700', 'answer' => 'Other: Mauve'),
	)) + $db;
	$db['GROUP BY answer'] = array(array('answer' => 'Other: Mauve', 'answers' => '1'));
	$entry = form_summary_test_summary($log, null, $db)['fields'][0];
	pg_assert_same(array('Plum', 'Teal', 'Mauve'), array_column($entry['other_latest'], 'text'), 'the latest texts, whichever text they stand behind');

	$asked = array_values(array_filter($log, function ($query) { return strpos($query['sql'], 'LIKE ?') !== false; }))[0];
	pg_assert_same(array('Something else: %', 'Other: %', 'Other: which: %'), array_slice($asked['params'], -3));
	pg_assert_same(substr_count($asked['sql'], '?'), count($asked['params']));
}

/**
 * Every count of the tab is written with the language's thousands mark, as
 * the totals and averages beside them are.
 */
function test_form_summary_counts_carry_the_thousands_mark()
{
	pg_assert_same('1,200 · 83%', pg_form_summary_count_text(1200, 0.8276));

	$html = pg_form_summary_card_body(array('id' => 1, 'shape' => 'number', 'kind' => 'scale', 'scale' => 2, 'answers' => 1500, 'average' => 1.8,
		'values' => array(array('value' => '1', 'count' => 300), array('value' => '2', 'count' => 1200))), '');
	pg_assert_contains('1,200', $html, 'a value\'s count');

	$html = pg_form_summary_card_body(array('id' => 1, 'shape' => 'total', 'places' => 0, 'answers' => 9, 'total' => 5, 'average' => 5, 'smallest' => 5,
		'largest' => 5, 'empty' => 0, 'unread' => 1100, 'points' => 1300, 'point' => '1.000'), '');
	pg_assert_contains('1,100 answers left out', $html);
	pg_assert_contains('1,300 answers written like', $html);

	$html = pg_form_summary_cards_html(array('submissions' => 1500, 'fields' => array(array('id' => 1, 'shape' => 'number', 'label' => 'How was it?',
		'kind' => 'scale', 'scale' => 1, 'answers' => 1450, 'average' => 1, 'values' => array()))), 'Last 30 days', '');
	pg_assert_contains('1,500 submissions', $html);
	pg_assert_contains('1,450 answers', $html);
}
