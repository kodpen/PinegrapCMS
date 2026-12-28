<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a channel's own task fields (includes/workspace/task_fields.php)
 * that need no database: the limit of fields, a new field starting on the
 * card, the card parts of tasks of mixed channels, the fixed type, each type's value check (the workflow tables' own), a deleted
 * field's and a moved task's values, the order, the template rows, the
 * export line and the routes.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtables.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_rows.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_screen.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/task_fields.php');

// A channel's fields as ws_task_fields() reads them.
function ws_task_fields_test_fields()
{
	return array(
		array('id' => 1, 'channel_id' => 5, 'name' => 'Note', 'type' => 'text', 'options' => array(), 'position' => 1),
		array('id' => 2, 'channel_id' => 5, 'name' => 'Pages', 'type' => 'number', 'options' => array('decimals' => 1), 'position' => 2),
		array('id' => 3, 'channel_id' => 5, 'name' => 'Budget', 'type' => 'money', 'options' => array('decimals' => 2, 'currency' => 'TRY', 'card' => true), 'position' => 3),
		array('id' => 4, 'channel_id' => 5, 'name' => 'Ends', 'type' => 'date', 'options' => array('time' => false), 'position' => 4),
		array('id' => 5, 'channel_id' => 5, 'name' => 'Owner', 'type' => 'person', 'options' => array(), 'position' => 5),
		array('id' => 6, 'channel_id' => 5, 'name' => 'Stage', 'type' => 'status', 'options' => array('choices' => array(array('key' => 'review', 'label' => 'Review', 'color' => ''))), 'position' => 6),
		array('id' => 7, 'channel_id' => 5, 'name' => 'Signed', 'type' => 'checkbox', 'options' => array(), 'position' => 7),
	);
}

function test_workspace_task_fields_types_and_limits()
{
	pg_assert_same(array('text', 'number', 'money', 'date', 'person', 'status', 'checkbox'), array_keys(ws_task_field_types()), 'the simple types of the workflow tables');
	pg_assert_same(50, WS_TASK_FIELDS_MAX, 'fifty fields a channel');

	$fields = array();

	for ($id = 1; $id <= 50; $id++) {
		$fields[] = array('id' => $id, 'name' => 'Field ' . $id, 'type' => 'text', 'options' => array('card' => true));
	}

	pg_assert_same('limit_reached', ws_task_field_rules($fields, array('name' => 'One more', 'type' => 'text'))['error'], 'the 51st field is refused');
	pg_assert_true(ws_task_field_rules(array_slice($fields, 0, 49), array('name' => 'Fiftieth', 'type' => 'text'))['ok'], 'the fiftieth fits');
	pg_assert_true(ws_task_field_rules($fields, array('name' => 'Renamed'), $fields[0])['ok'], 'a full channel still renames a field');
}

function test_workspace_task_fields_name_turkish_case()
{
	// The capital of i is İ and the capital of ı is I in Turkish: a name in
	// capitals is the name the channel already has.
	$fields = array(
		array('id' => 1, 'name' => 'iade', 'type' => 'text', 'options' => array()),
		array('id' => 2, 'name' => 'Işık', 'type' => 'text', 'options' => array()),
		array('id' => 3, 'name' => 'idea', 'type' => 'text', 'options' => array()),
		array('id' => 4, 'name' => 'kir', 'type' => 'text', 'options' => array()),
	);

	pg_assert_same('name_taken', ws_task_field_rules($fields, array('name' => 'İade', 'type' => 'text'))['error'], 'İade is iade');
	pg_assert_same('name_taken', ws_task_field_rules($fields, array('name' => 'İADE', 'type' => 'text'))['error'], 'İADE is iade');
	pg_assert_same('name_taken', ws_task_field_rules($fields, array('name' => 'IŞIK', 'type' => 'text'))['error'], 'IŞIK is Işık');
	pg_assert_same('name_taken', ws_task_field_rules($fields, array('name' => 'IDEA', 'type' => 'text'))['error'], 'IDEA is still idea');
	pg_assert_same('name_taken', ws_task_field_rules($fields, array('name' => 'İade'), $fields[2])['error'], 'a rename to İade is refused');

	// Two words that differ by a letter stay two names; a field keeps its own name.
	pg_assert_true(ws_task_field_rules($fields, array('name' => 'Kır', 'type' => 'text'))['ok'], 'Kır is not kir');
	pg_assert_true(ws_task_field_rules($fields, array('name' => 'İADE'), $fields[0])['ok'], 'iade may become İADE');
}

function test_workspace_task_fields_add_rules()
{
	$fields = ws_task_fields_test_fields();
	$new = ws_task_field_rules($fields, array('name' => ' Client ', 'type' => 'text', 'options' => array('key' => true)));

	pg_assert_true($new['ok'], 'a text field');
	pg_assert_same(array('name' => 'Client', 'type' => 'text', 'options' => array('card' => true)), $new['sets'], 'trimmed, no table key, on the card');

	pg_assert_same('name_taken', ws_task_field_rules($fields, array('name' => 'budget', 'type' => 'text'))['error'], 'a name is unique, case not counted');
	pg_assert_same('name_empty', ws_task_field_rules($fields, array('name' => ' ', 'type' => 'text'))['error'], 'a name is needed');
	pg_assert_same('type_unknown', ws_task_field_rules($fields, array('name' => 'Sum', 'type' => 'formula'))['error'], 'a formula stays with the tables');
	pg_assert_same('type_unknown', ws_task_field_rules($fields, array('name' => 'Rows', 'type' => 'row'))['error'], 'a row link stays with the tables');
	pg_assert_same('choices_empty', ws_task_field_rules($fields, array('name' => 'Phase', 'type' => 'status'))['error'], 'a status needs choices, as a column');
	pg_assert_same('currency_invalid', ws_task_field_rules($fields, array('name' => 'Cost', 'type' => 'money', 'options' => array('currency' => 'lira')))['error'], 'the column\'s option check');
	pg_assert_same(array('decimals' => 2, 'currency' => '', 'card' => true), ws_task_field_rules($fields, array('name' => 'Cost', 'type' => 'money'))['sets']['options'], 'money takes the column\'s defaults');
}

function test_workspace_task_fields_on_the_card()
{
	$fields = ws_task_fields_test_fields();
	$new = function ($data) use ($fields) {
		return ws_task_field_rules($fields, $data + array('name' => 'Client', 'type' => 'text'))['sets']['options'];
	};

	pg_assert_same(array('card' => true), $new(array()), 'a new field starts on the card');
	pg_assert_same(array('card' => true), $new(array('on_card' => true)), 'kept in the options');
	pg_assert_same(array(), $new(array('on_card' => false)), 'made off the card when asked');
	pg_assert_same(array(), ws_task_field_rules($fields, array('name' => 'Remark'), $fields[0])['sets']['options'], 'a field that is there keeps its switch');

	foreach ($fields as $index => $field) {
		$fields[$index]['options']['card'] = true;
	}

	unset($fields[0]['options']['card']);
	pg_assert_same(array('card' => true), ws_task_field_rules($fields, array('on_card' => true), $fields[0])['sets']['options'], 'one more goes on the card beside six');
	pg_assert_true(ws_task_field_rules($fields, array('name' => 'Budget (TRY)'), $fields[2])['ok'], 'a field already on the card keeps its place');
	pg_assert_same(array('decimals' => 2, 'currency' => 'TRY'), ws_task_field_rules($fields, array('on_card' => false), $fields[2])['sets']['options'], 'taken off the card');
	pg_assert_true(ws_task_field_on_card(array('options' => array('card' => true))), 'on the card');
	pg_assert_same(array('type' => 'money', 'options' => array('decimals' => 2, 'currency' => 'TRY')), ws_task_field_column($fields[2]), 'the column the validators read has no card key');
}

function test_workspace_task_fields_type_is_fixed()
{
	$fields = ws_task_fields_test_fields();

	pg_assert_same('type_fixed', ws_task_field_rules($fields, array('type' => 'text'), $fields[1])['error'], 'a number stays a number');
	pg_assert_true(ws_task_field_rules($fields, array('type' => 'number', 'options' => array('decimals' => 3)), $fields[1])['ok'], 'its own type may be sent');
	pg_assert_same(array('decimals' => 3), ws_task_field_rules($fields, array('options' => array('decimals' => 3)), $fields[1])['sets']['options'], 'new options');
	pg_assert_same(array('decimals' => 2, 'currency' => 'EUR', 'card' => true), ws_task_field_rules($fields, array('options' => array('currency' => 'EUR')), $fields[2])['sets']['options'], 'options sent are laid over the field\'s');
}

function test_workspace_task_fields_each_type_validator()
{
	$fields = ws_task_fields_test_fields();
	$team = array(12, 14);
	$ok = function ($asked) use ($fields, $team) {
		$rules = ws_task_field_values_rules($fields, '', $asked, $team);

		return $rules['ok'] ? $rules['values'] : $rules['error'] . ':' . $rules['field_id'];
	};

	pg_assert_same(array('1' => 'Call first'), $ok(array(1 => 'Call first')), 'text');
	pg_assert_same('too_long:1', $ok(array(1 => str_repeat('a', 10001))), 'text too long');
	pg_assert_same(array('2' => 12.3), $ok(array(2 => '12.34')), 'a number rounded to its decimals');
	pg_assert_same('not_number:2', $ok(array(2 => 'twelve')), 'not a number');
	pg_assert_same(array('3' => 1250000), $ok(array(3 => 1250000)), 'money in minor units');
	pg_assert_same('not_minor_units:3', $ok(array(3 => 12.5)), 'money with a fraction is refused, not cut');
	pg_assert_same(array('4' => '2026-12-31'), $ok(array(4 => '2026-12-31')), 'a date');
	pg_assert_same('not_date:4', $ok(array(4 => '2026-02-30')), 'no such day');
	pg_assert_same(array('5' => 12), $ok(array(5 => '12')), 'a team member');
	pg_assert_same('not_person:5', $ok(array(5 => 99)), 'somebody outside the team');
	pg_assert_same(array('6' => 'review'), $ok(array(6 => 'review')), 'a status by its key');
	pg_assert_same('not_status:6', $ok(array(6 => 'done')), 'a key it has not');
	pg_assert_same(array('7' => true), $ok(array(7 => 'true')), 'a ticked checkbox');
	pg_assert_same(array(), $ok(array(7 => false)), 'an unticked checkbox keeps nothing');
	pg_assert_same('field_unknown:9', $ok(array(9 => 'x')), 'a field the channel has not');
	pg_assert_same('fields_invalid:0', $ok('x'), 'not an object');

	$cleared = ws_task_field_values_rules($fields, '{"1":"a","3":500}', array(1 => '', 2 => 4), $team);
	pg_assert_same(array('3' => 500, '2' => 4.0), $cleared['values'], 'empty clears one, the rest is kept, the new one added');

	$kept = ws_task_field_values_rules($fields, '{"5":99}', array(1 => 'x'), $team);
	pg_assert_true($kept['ok'], 'a person who left the team does not block another value');
}

function test_workspace_task_fields_deleted_field_and_moved_task()
{
	$fields = ws_task_fields_test_fields();
	$stored = '{"1":"a","3":500,"40":"from a deleted field"}';

	pg_assert_same(array('1' => 'a', '3' => 500), ws_task_field_values_kept($fields, $stored), 'a deleted field\'s value is left out on read');
	pg_assert_same(array('1' => 'b', '3' => 500), ws_task_field_values_rules($fields, $stored, array(1 => 'b'), array())['values'], 'and dropped at the next write');

	$other = array(array('id' => 21, 'channel_id' => 6, 'name' => 'Budget', 'type' => 'money', 'options' => array('decimals' => 2)));

	pg_assert_same(array(), ws_task_field_values_kept($other, $stored), 'a moved task reads none of its old channel\'s values');
	pg_assert_same(array('21' => 700), ws_task_field_values_rules($other, $stored, array(21 => 700), array())['values'], 'its next write keeps only the new channel\'s');
	pg_assert_same(array(), ws_task_field_values_kept($fields, 'not json'), 'an unreadable value is none');
	pg_assert_same(array(), ws_task_field_values($task = array('channel_id' => 5, 'fields' => null)), 'a task without values');
}

function test_workspace_task_fields_move_order()
{
	$fields = ws_task_fields_test_fields();

	pg_assert_same(array(2, 1, 3, 4, 5, 6, 7), ws_task_field_move_order($fields, 2, 'up'), 'up one place');
	pg_assert_same(array(1, 2, 3, 4, 5, 7, 6), ws_task_field_move_order($fields, 6, 'down'), 'down one place');
	pg_assert_same(null, ws_task_field_move_order($fields, 1, 'up'), 'the first cannot go up');
	pg_assert_same(null, ws_task_field_move_order($fields, 7, 'down'), 'the last cannot go down');
	pg_assert_same(null, ws_task_field_move_order($fields, 40, 'up'), 'a field it has not');
}

function test_workspace_task_fields_template_rows()
{
	$rows = ws_task_fields_template_rows(ws_task_fields_test_fields());

	pg_assert_same(array('name' => 'Budget', 'type' => 'money', 'options' => array('decimals' => 2, 'currency' => 'TRY'), 'on_card' => true), $rows[2], 'a template keeps the definition');

	$rows[] = array('name' => 'Sum', 'type' => 'formula', 'options' => array('expression' => '1+1'));
	$rows[] = array('name' => 'Client', 'type' => 'text', 'on_card' => true);
	$rows[] = array('name' => 'Third', 'type' => 'text', 'on_card' => true);
	$clean = ws_task_fields_template_clean($rows);

	pg_assert_same(array('Note', 'Pages', 'Budget', 'Ends', 'Owner', 'Stage', 'Signed', 'Client', 'Third'), array_column($clean, 'name'), 'a field that breaks a rule is left out');
	pg_assert_same(array(false, true), array($clean[0]['on_card'], $clean[8]['on_card']), 'each keeps its switch');
	pg_assert_same(true, ws_task_fields_template_clean(array(array('name' => 'Client', 'type' => 'text')))[0]['on_card'], 'one that does not say starts on the card');
	pg_assert_same(array(), ws_task_fields_template_clean('x'), 'no fields');
}

function test_workspace_task_fields_value_text()
{
	$fields = ws_task_fields_test_fields();

	pg_assert_same('Call first', ws_task_field_value_text($fields[0], 'Call first'), 'text');
	pg_assert_true(in_array(ws_task_field_value_text($fields[2], 1250000), array('12.500,00 TRY', '12,500.00 TRY'), true), 'money in the site\'s figures with its currency');
	pg_assert_same('Ayşe', ws_task_field_value_text($fields[4], 12, array(12 => 'Ayşe')), 'a person by name');
	pg_assert_same('Review', ws_task_field_value_text($fields[5], 'review'), 'a status by its label');
	pg_assert_same('✓', ws_task_field_value_text($fields[6], true), 'a ticked checkbox');
	pg_assert_true(!in_array(ws_task_field_value_text($fields[3], '2026-12-05'), array('', '2026-12-05'), true), 'a date as the site writes one');
}

function test_workspace_task_fields_window_count()
{
	pg_assert_same('4 of 50', ws_task_fields_count_text(4), 'the window\'s head');
	pg_assert_same('0 of 50', ws_task_fields_count_text(-2), 'never below none');
}

function test_workspace_task_fields_which_reach_the_card()
{
	$fields = ws_task_fields_test_fields();
	$fields[5]['options']['card'] = true;
	$fields[6]['options']['card'] = true;

	pg_assert_same(array(3, 6, 7), array_map(function ($f) { return (int) $f['id']; }, ws_task_fields_for_card(array_reverse($fields))), 'every marked one, in the channel\'s order');
	pg_assert_same(array(), ws_task_fields_for_card(array($fields[0], $fields[1])), 'none marked, no line');
}

function test_workspace_task_fields_card_line_parts()
{
	$fields = ws_task_fields_test_fields();
	$fields[2]['options']['card'] = false;
	$fields[5]['options']['card'] = true;
	$fields[5]['options']['choices'][0]['color'] = 'amber';
	$fields[6]['options']['card'] = true;

	$parts = ws_task_field_card_parts($fields, array('6' => 'review', '7' => true));
	pg_assert_same(array(
		array('name' => 'Stage', 'text' => 'Review', 'tone' => 'amber', 'status' => true, 'tick' => false, 'type' => 'status', 'user_id' => 0, 'person' => null),
		array('name' => 'Signed', 'text' => '', 'tone' => '', 'status' => false, 'tick' => true, 'type' => 'checkbox', 'user_id' => 0, 'person' => null),
	), $parts, 'a status with its tone, a ticked checkbox as its name');

	pg_assert_same(array(), ws_task_field_card_parts($fields, array('6' => 'gone', '7' => false)), 'an empty value is not drawn');
	pg_assert_same(array(), ws_task_field_card_parts($fields, array('1' => 'Not on the card')), 'a field not marked is not drawn');
}

// Twelve fields marked "On the card" give twelve parts, each with its type;
// a person's part carries who it is and the face the card draws.
function test_workspace_task_fields_card_line_has_no_limit()
{
	$fields = array();
	$values = array();

	for ($id = 1; $id <= 12; $id++) {
		$fields[] = array('id' => $id, 'channel_id' => 5, 'name' => 'Field ' . $id, 'type' => 'text', 'options' => array('card' => true), 'position' => $id);
		$values[(string) $id] = 'Value ' . $id;
	}

	pg_assert_same(12, count(ws_task_field_card_parts($fields, $values)), 'none is left out');

	$owner = array('id' => 5, 'channel_id' => 5, 'name' => 'Owner', 'type' => 'person', 'options' => array('card' => true), 'position' => 5);
	$ayse = array('id' => 12, 'name' => 'Ayşe Kaya', 'avatar' => '/a.png', 'avatar_kind' => 'photo', 'initials' => 'AK', 'tone' => 3, 'username' => 'ayse');
	$parts = ws_task_field_card_parts(array($owner), array('5' => 12), array(12 => $ayse));

	pg_assert_same(array(array('name' => 'Owner', 'text' => 'Ayşe Kaya', 'tone' => '', 'status' => false, 'tick' => false, 'type' => 'person', 'user_id' => 12,
		'person' => array('id' => 12, 'name' => 'Ayşe Kaya', 'avatar' => '/a.png', 'avatar_kind' => 'photo', 'initials' => 'AK', 'tone' => 3, 'gone' => false))), $parts, 'a person with the id and the face');
	pg_assert_same(true, ws_task_field_card_parts(array($owner), array('5' => 13), array(13 => array('id' => 13, 'name' => 'Former member', 'avatar' => '', 'gone' => true)))[0]['person']['gone'], 'a person who left is said so');
}

// Tasks of mixed channels in one read: each channel's fields and all the
// people are read once, a task shows its own channel's fields alone and a
// deleted field's value is left out.
function test_workspace_task_fields_lines_of_mixed_channels()
{
	$text = function ($id, $channel, $name) {
		return array('id' => $id, 'channel_id' => $channel, 'name' => $name, 'type' => 'text', 'options' => array('card' => true), 'position' => $id);
	};
	$owner = array('type' => 'person') + $text(3, 6, 'Owner');
	$channels = array(5 => array($text(1, 5, 'Client')), 6 => array($text(2, 6, 'Shelf'), $owner), 7 => array());
	$read = array('fields' => array(), 'people' => array());
	$tasks = array(
		array('id' => 10, 'channel_id' => 5, 'fields' => '{"1":"Acme","9":"A deleted field"}'),
		array('id' => 11, 'channel_id' => 6, 'fields' => (object) array('1' => 'Another channel', '2' => 'B4', '3' => 12)),
		array('id' => 12, 'channel_id' => 5, 'fields' => array('1' => 'Beta')),
		array('id' => 13, 'channel_id' => 6, 'fields' => '{"3":14}'),
		array('id' => 14, 'channel_id' => 6, 'fields' => null),
		array('id' => 15, 'channel_id' => 0, 'fields' => '{"1":"No channel"}'),
		array('id' => 16, 'channel_id' => 7, 'fields' => '{"1":"No field"}'),
		array('id' => 17, 'channel_id' => 5, 'fields' => '{"9":"A deleted field"}'),
	);
	$lines = ws_task_field_lines($tasks, function ($channel_id) use ($channels, &$read) {
		$read['fields'][] = $channel_id;

		return $channels[$channel_id];
	}, function ($ids) use (&$read) {
		$read['people'][] = $ids;
		$people = array();

		foreach ($ids as $id) {
			$people[$id] = array('id' => $id, 'name' => 'Person ' . $id, 'avatar' => '');
		}

		return $people;
	});
	$short = array_map(function ($parts) {
		return array_map(function ($part) { return $part['name'] . ': ' . $part['text']; }, $parts);
	}, $lines);

	pg_assert_same(array(10 => array('Client: Acme'), 11 => array('Shelf: B4', 'Owner: Person 12'), 12 => array('Client: Beta'), 13 => array('Owner: Person 14')), $short, 'each task its own channel\'s fields');
	pg_assert_same(array(5, 6, 7), $read['fields'], 'a channel\'s fields are read once');
	pg_assert_same(array(array(12, 14)), $read['people'], 'the people are read once');

	$rows = ws_tasks_with_field_lines(array(array('id' => 14, 'channel_id' => 0, 'fields' => null)));
	pg_assert_same(array(), $rows[0]['_ws_field_line'], 'a task without one is handed an empty line, so it is not read again');
}

// Every read of a task carries the parts: the brief of the lists, the boards
// and the message card, and the API's task object. The shared board's card
// has none.
function test_workspace_task_fields_line_on_every_read()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

	$brief = pg_test_function_source('ws_task_brief');
	pg_assert_true(strpos($brief, "'field_line'") !== false, 'the brief');
	pg_assert_true(strpos(pg_test_function_source('ws_tasks_with_parts'), 'ws_tasks_with_field_lines($rows)') !== false, 'a list reads them for all its rows at once');

	$part = array('name' => 'Client', 'text' => 'Secret client', 'tone' => '', 'status' => false, 'tick' => false, 'type' => 'text', 'user_id' => 0, 'person' => null);
	$card = array('kind' => 'task', 'number' => 'T-1', 'title' => 'Write', 'open' => true, 'field_line' => array($part), 'fields' => array('1' => 'Secret client'));
	$shared = ws_share_link_board_card($card, true);

	pg_assert_true(!isset($shared['field_line']), 'the shared board\'s card has none');
	pg_assert_true(strpos(ws_share_link_board_card_html($shared), 'Secret client') === false, 'nor its page');
}

function test_workspace_task_fields_drawer_rows()
{
	$fields = ws_task_fields_test_fields();
	$fields[5]['options']['choices'][0]['color'] = '#f59e0b';
	$rows = ws_task_field_rows($fields, array('1' => 'Call first', '4' => '2026-12-05', '6' => 'review', '7' => true));

	pg_assert_same(array(1, 2, 3, 4, 5, 6, 7), array_map(function ($row) { return $row['id']; }, $rows), 'a row a field, in the channel\'s order');
	pg_assert_same(array('Call first', 'Call first'), array($rows[0]['text'], $rows[0]['form']), 'a text as it reads and as its field holds it');
	pg_assert_same(array('', ''), array($rows[1]['text'], $rows[1]['form']), 'an empty value reads None on the screen');
	pg_assert_same('2026-12-05', $rows[3]['form'], 'a date as the date box takes it');
	pg_assert_same(array('Review', 'review', '#f59e0b'), array($rows[5]['text'], $rows[5]['form'], $rows[5]['tone']), 'a status with its key and tone');
	pg_assert_same('1', $rows[6]['form'], 'a ticked checkbox');
}

function test_workspace_task_fields_window_rows()
{
	$fields = ws_task_fields_test_fields();
	$fields[5]['options']['choices'][] = array('key' => 'done', 'label' => 'Approved', 'color' => '');
	$window = ws_task_field_window($fields);

	pg_assert_same(array(7, '7 of 50', true), array($window['count'], $window['count_text'], $window['can_add']), 'the head\'s count, room for more');
	pg_assert_same("Review\nApproved", $window['fields'][5]['choices_text'], 'a status\'s choices one a line');
	pg_assert_true($window['fields'][2]['on_card'], 'the switch');

	pg_assert_true(!isset($window['card_full']), 'no limit of the card is told');

	$full = array();

	for ($i = 1; $i <= 50; $i++) {
		$full[] = array('id' => $i, 'channel_id' => 5, 'name' => 'F' . $i, 'type' => 'text', 'options' => array('card' => true), 'position' => $i);
	}

	pg_assert_same(false, ws_task_field_window($full)['can_add'], 'no "Add a field" at fifty');
	pg_assert_true(strpos((string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_task_fields.js'), 'tf_card_') === false, 'the window\'s foot says nothing of a limit on the card');
}

function test_workspace_task_fields_window_request()
{
	$fields = ws_task_fields_test_fields();

	pg_assert_same(array('name' => 'Stage', 'type' => 'status', 'options' => array('choices' => array(
		array('key' => 's1', 'label' => 'Draft', 'color' => ''), array('key' => 's2', 'label' => 'Review', 'color' => ''),
	))), ws_task_field_request_data(array('name' => 'Stage', 'type' => 'status', 'options' => '1', 'choices' => "Draft\nReview")), 'a new status field with its choices');
	pg_assert_same(array('on_card' => false), ws_task_field_request_data(array('on_card' => '0'), $fields[2]), 'the switch alone');
	pg_assert_same(array('options' => array('time' => true)), ws_task_field_request_data(array('options' => '1', 'time' => '1'), $fields[3]), 'a date\'s time, no type sent for a made field');
}

function test_workspace_task_fields_export_line()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/channel_export.php');

	pg_assert_same('Task: T-44 · Write the brief · To do · Budget: 12.500,00 TRY · Stage: Review', ws_channel_export_task_line(array(
		'number' => 'T-44', 'title' => 'Write the brief', 'status' => 'To do', 'fields' => array('Budget: 12.500,00 TRY', 'Stage: Review'),
	)), 'the values after the people');
}

function test_workspace_task_fields_routes_and_write_path()
{
	if (!function_exists('ws_task_field_api_routes')) {
		if (!defined('PG_API_PANEL')) {
			define('PG_API_PANEL', true);
		}

		require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_task_fields.php');
	}

	$routes = array();

	foreach (ws_task_field_api_routes() as $route) {
		$routes[$route['id']] = $route;
	}

	pg_assert_same(array('workspace.channels.task_fields.list', 'workspace.channels.task_fields.create', 'workspace.channels.task_fields.update', 'workspace.channels.task_fields.move', 'workspace.channels.task_fields.delete'), array_keys($routes), 'the field routes');

	foreach ($routes as $id => $route) {
		if ($route['method'] !== 'GET') {
			pg_assert_true(!empty($route['dry_run']), $id . ' has a dry run');
		}

		pg_assert_true(!isset($route['mcp']) || $route['mcp'] !== false, $id . ' is an MCP tool');
	}

	$tasks = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/tasks.php');

	pg_assert_true(strpos($tasks, '$fields = ws_task_fields_check($target, $data[\'fields\']);') !== false, 'values are checked on the task\'s own update check');
	pg_assert_true(strpos($tasks, 'ws_task_fields_write(ws_task($task[\'id\']), $clean[\'fields\'], array_keys((array) $data[\'fields\']));') !== false, 'and written by ws_task_update()');
}

// A status choice dropped from the window's "Choices" while tasks still hold
// its key: a choice added later gets a fresh key, so those tasks never read
// as the new choice (the workflow tables' held keys, passed along).
function test_workspace_task_fields_choices_keep_held_keys()
{
	$field = array('id' => 6, 'channel_id' => 5, 'name' => 'Stage', 'type' => 'status', 'options' => array('choices' => array(
		array('key' => 's1', 'label' => 'Open', 'color' => ''),
		array('key' => 's2', 'label' => 'Won', 'color' => ''),
	)), 'position' => 6);
	$data = ws_task_field_request_data(array('options' => '1', 'choices' => "Open\nWon\nLost"), $field, array('s3'));
	$keys = array_column($data['options']['choices'], 'key');

	pg_assert_same(array('s1', 's2'), array_slice($keys, 0, 2), 'the kept choices keep their keys');
	pg_assert_true(!in_array('s3', $keys, true), 'a key tasks still hold is not given to the new choice');
	pg_assert_same(array('s3', 'x'), ws_task_field_held_keys(array('{"6":"s3"}', '{"6":"s3","2":4}', '{"6":"x"}', '{"6":true}', '{"7":"s9"}', 'nope'), 6), 'the held keys, each once');

	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/task_fields.php');
	pg_assert_true(strpos($source, 'ws_task_field_request_data($request, $field, ws_task_field_held_values($field))') !== false, 'the window passes the keys the channel\'s tasks hold');
}

// Esc in the window's "Rename" gives the name up: the window draws its rows
// again, and the browser's blur of the removed name field must not save it.
function test_workspace_task_fields_rename_escape_gives_up()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_task_fields.js');
	$rename = substr($source, strpos($source, 'function rename(field, row)'), 1600);

	pg_assert_true(strpos($rename, 'state.renameStop = function () {') !== false, 'Rename leaves a way to give it up');
	pg_assert_true(preg_match('/if \(state\.renameStop\) \{\s*state\.renameStop\(\);/', $source) === 1, 'Esc gives the name up before the rows are drawn again');
}

// A long value (a status choice holds 60 characters) stays on its line: the
// task page's choice pill ends in an ellipsis with the whole text as its
// title, instead of running past the drawer at phone width. A card's badge:
// tests/workspace_task_field_badges_test.php.
function test_workspace_task_fields_long_value_stays_on_its_line()
{
	$js = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_task_fields.js');
	$css = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/css/backend.src.css');
	$rule = function ($selector) use ($css) {
		return preg_match('/(?:^|\n)' . preg_quote($selector, '/') . ' \{([^}]*)\}/', $css, $m) ? $m[1] : '';
	};

	pg_assert_true(strpos($js, "'ws-tr-status ws-tf-status'") !== false, 'the task page\'s status is the head\'s choice pill with its own class');
	pg_assert_true(strpos($js, "h.el('span', 'ws-tf-ellipsis', row.text)") !== false, 'the pill\'s words are cut with an ellipsis');
	pg_assert_true(strpos($rule('.ws-tf-ellipsis'), 'text-overflow: ellipsis') !== false, 'the ellipsis rule');
	pg_assert_true(strpos($rule('.ws-tf-status.ws-tr-status'), 'max-width: 100%') !== false, 'the pill never runs past its cell');
}

// A date field with the time, its picker on the task page: the calendar drawn open under the
// typed box closes when the box loses focus, so a press on "Save" moved the
// button away before the click and saved nothing; Enter was heard on the
// hidden native field, which never has focus. The foot keeps the focus in
// the box, the typed text is written to the field before it is read, and
// Enter is heard on the picker.
function test_workspace_task_fields_date_picker_saves()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_task_fields.js');
	$pick = substr($source, strpos($source, 'function pickDateTime('));
	// pickDateTime() alone: up to the function after it.
	$pick = substr($pick, 0, strpos($pick, "\n    function ", 10) ?: strlen($pick));

	pg_assert_true(strpos($pick, "foot.addEventListener('mousedown', function (event) {") !== false, 'a press on the foot keeps the focus in the date box');
	pg_assert_true(strpos($pick, 'function typed()') !== false, 'the typed text is written to the field before it is read');
	pg_assert_true(strpos($pick, "box.addEventListener('keydown', function (event) {") !== false, 'Enter is heard on the picker, not on the hidden field');
	pg_assert_true(strpos($pick, "field.addEventListener('keydown'") === false, 'no key listener on the hidden field');
}

// New task's part "Fields": the values come as their controls hold them
// (the column form's text) and are checked as the new task stores them;
// the first refused one names its field, so the window says it under that
// control and stays open.
function test_workspace_task_fields_new_task_values()
{
	$fields = ws_task_fields_test_fields();
	$team = array(12, 14);
	$new = function ($sent) use ($fields, $team) {
		$rules = ws_task_field_new_values($fields, $sent, $team);

		return $rules['ok'] ? $rules['values'] : $rules['error'] . ':' . $rules['field_id'];
	};

	pg_assert_same(array('1' => 'Call first', '3' => 1250, '4' => '2026-12-31', '5' => 12, '6' => 'review', '7' => true),
		$new(array(1 => 'Call first', 2 => '', 3 => '12.50', 4 => '2026-12-31', 5 => '12', 6 => 'review', 7 => '1')), 'each control\'s text as the task stores it, an empty one left out');
	pg_assert_same(array(), $new(array(7 => '', 1 => '  ')), 'an unticked switch and a blank box keep nothing');
	pg_assert_same('not_number:2', $new(array(1 => 'ok', 2 => 'twelve')), 'a refused value names its field');
	pg_assert_same('not_person:5', $new(array(5 => '99')), 'somebody outside the team');
	pg_assert_same('field_unknown:9', $new(array(9 => 'x')), 'a field of another channel');
	pg_assert_same('fields_invalid:0', $new('x'), 'not an object');
	pg_assert_true(in_array('ws_task_field_new', ws_task_field_panel_actions(), true), 'the window\'s action is answered');

	$actions = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/actions.php');

	pg_assert_true(strpos($actions, "ws_task_field_new_check((int) \$fields['channel_id'], (string) \$request['field_values'])") !== false, 'ws_task_save checks the values before the task is made');
	pg_assert_true(strpos($actions, "ws_task_update(\$viewer, \$made, array('fields' => \$field_values));") !== false, 'and writes them on the task\'s own write path');
}

// The window's row menu opens under its "⋯": for the last fields of a long
// list it stood past the window's foot, "Delete the field" out of sight
// until the list was scrolled. The opened menu is brought into view.
function test_workspace_task_fields_row_menu_in_view()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_task_fields.js');
	$menu = substr($source, strpos($source, 'function menuOpen('));
	$menu = substr($menu, 0, strpos($menu, "\n        function ", 10) ?: strlen($menu));

	pg_assert_true(strpos($menu, "menu.scrollIntoView({ block: 'nearest' });") !== false, 'the opened menu is scrolled into the window\'s view');
}

// A text box typed in and left by a press on another field's picker (the
// choice pill, the people picker, the month): the picker opened, then
// closed when the box's save came back and the part was drawn again. The
// picker open on the control focused after the drawing opens again, on the
// task page and in New task.
function test_workspace_task_fields_picker_stays_after_save()
{
	$fields = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_task_fields.js');
	$read = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_task_read.js');
	$save = substr($fields, strpos($fields, 'function save(ctx, parts, row, value, focus)'));
	$save = substr($save, 0, strpos($save, "\n    function ", 10) ?: strlen($save));
	$draw = substr($read, strpos($read, 'function newFieldsDraw(ctx, state)'));
	$draw = substr($draw, 0, strpos($draw, "\n    function ", 10) ?: strlen($draw));
	$hold = substr($read, strpos($read, 'function newFieldParts(ctx)'));
	$hold = substr($hold, 0, strpos($hold, "\n    function ", 10) ?: strlen($hold));

	pg_assert_true(strpos($read, 'function pickerOn(key)') !== false, 'the task page tells whether a control\'s picker is open');
	pg_assert_true(strpos($save, 'reopen: parts.pickerOn(next)') !== false, 'the task page opens the picker again after a save');
	pg_assert_true(strpos($hold, 'reopen: pickerOn(focus)') !== false, 'New task opens the picker again after a value is held');
	pg_assert_true(strpos($draw, "if (target && state.reopen && (target.tagName === 'BUTTON'))") !== false, 'New task\'s part opens it with a press on its control');
}

// A box typed in while the save of the box before it is on its way (Tab,
// then typing): the drawing that followed the save removed the box, its
// blur saved the half typed so far, and that save's drawing took the
// focus away, so the rest of the typing was lost. The box being typed in
// keeps its text and the focus over the drawing, and its removal saves
// nothing.
function test_workspace_task_fields_typing_survives_a_save()
{
	$fields = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_task_fields.js');
	$read = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_task_read.js');
	$text = substr($fields, strpos($fields, 'function textControl('));
	$text = substr($text, 0, strpos($text, "\n    function ", 10) ?: strlen($text));

	pg_assert_true(strpos($fields, 'function typedBox(saved)') !== false, 'the box being typed in is read before the drawing');
	pg_assert_true(strpos($fields, 'var typed = typedBox(key);') !== false, 'the box of the value saved shows it as stored');
	pg_assert_true(strpos($text, 'if (field.wsTfStay) {') !== false, 'its blur as it is removed saves nothing');
	pg_assert_true(strpos($text, 'field.value = (typed && (typed.key === rowKey(row))) ? typed.value : row.form;') !== false, 'the new box holds what was typed');
	pg_assert_true(strpos($fields, 'typed: typed') !== false, 'the task page carries it');
	pg_assert_true(strpos($read, "window.PGWsTaskFields.typedBox('tf-' + row.id)") !== false, 'New task carries it');
}

// Two people write different fields of one task at the same moment: a write
// lays only the fields it names over what the task holds by then.
function test_workspace_task_fields_write_keeps_the_other_persons_value()
{
	$fields = ws_task_fields_test_fields();
	$over = ws_task_field_values_over($fields, array('1' => 'Theirs', '7' => true), array('2' => 4, '7' => true), array(2));

	pg_assert_same(array('1' => 'Theirs', '2' => 4, '7' => true), $over, 'the value written meanwhile stays');
	pg_assert_same(array('1' => 'Theirs'), ws_task_field_values_over($fields, array('1' => 'Theirs', '7' => true), array('1' => 'Mine'), array('7')), 'a named field with no value is cleared, a field not named is left');
	pg_assert_same(array(), ws_task_field_values_over($fields, array(), array('99' => 'x'), array(99)), 'a field the channel no longer has takes nothing');

	$write = pg_test_function_source('ws_task_fields_write');

	pg_assert_contains("CAST(COALESCE(fields, '') AS BINARY) = CAST(? AS BINARY)", $write, 'the row takes them only while its text is the one read');
	pg_assert_contains('$before = ws_task($task_id);', $write, 'and is read again when it is not');
}

// A text with a line break, written over the API: the box shows it without
// the break, and leaving the box untouched saved that reading over it.
function test_workspace_task_fields_box_left_untouched_saves_nothing()
{
	$fields = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_task_fields.js');

	pg_assert_contains('var shown = field.value;', $fields, 'what the box makes of the stored value is read back');
	pg_assert_contains('if (sent || (field.value === shown) || (value === String(row.form))) {', $fields, 'a box still showing it saves nothing');
	pg_assert_contains("(event.key === 'Escape') && (field.value !== shown)", $fields, 'and Esc takes it for unchanged');
}

// The same whole number written again: checked it is 5.0, stored it reads 5.
function test_workspace_task_fields_same_figure_is_no_change()
{
	pg_assert_same(array(), ws_task_field_values_changed(array('2' => 5, '7' => true), array('2' => 5.0, '7' => true)), 'the same figure is no change');
	pg_assert_same(array(1, 2, 7), ws_task_field_values_changed(array('1' => 'a', '2' => 5), array('1' => 'A', '2' => 5.5, '7' => true)), 'a letter, a fraction and a new value are');
	pg_assert_same(array(2), ws_task_field_values_changed(array('2' => 0), array()), 'a cleared 0 is');
}

// "Filter" near the window's foot: the box was placed for the list of the
// fields alone, and the longer list of a field's people ran out of the window.
function test_workspace_task_fields_filter_box_is_placed_for_the_values()
{
	$fields = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_task_fields.js');
	$draw = substr($fields, strpos($fields, 'valuesOf(field).forEach(function (item) {'), 700);

	pg_assert_contains("            });\n            place();\n", $draw, 'the box is placed again once the values are drawn');
	pg_assert_contains("var box = list.hidden ? null : node.closest('.ws-ctx');", $fields, 'while its list is open');
}
