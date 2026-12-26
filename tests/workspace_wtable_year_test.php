<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a Data table changed after a year of use: a status choice rows
 * still hold is not taken away, a new choice never takes the key of a
 * deleted row's, a text that is a code stays text, an amount keeps its
 * currency, a rollup's conditions follow the type of the column they read
 * and it is empty once they no longer fit, and the key of a row is checked
 * without reading every other row again. The store's reads run in a PHP
 * process of its own with a fake db layer.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_choices.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_import.php');

foreach (array('commands', 'calc', 'wtables', 'wtable_rows', 'wtable_where', 'wtable_query', 'wtable_screen', 'wtable_keys', 'wtable_links', 'wtable_lookup', 'wtable_rollup', 'wtable_import', 'wtable_retype', 'wtable_retype_flows', 'wtable_retype_widgets', 'wtable_choices') as $ws_wtable_year_file) {
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/' . $ws_wtable_year_file . '.php');
}

function ws_wtable_year_test_column($id, $type, $options = array(), $name = '')
{
	return array('id' => $id, 'table_id' => 7, 'name' => ($name !== '') ? $name : 'C' . $id, 'type' => $type, 'options' => ws_wtable_column_options_check($type, $options)['value']);
}

// Runs $body in a PHP process of its own against rows kept in memory
// ($GLOBALS['rows'], $GLOBALS['bin'], $GLOBALS['columns']); returns what it
// leaves in $out, or null where a process cannot be started.
function ws_wtable_year_test_run($body)
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgyear');

	if ($file === false) {
		return null;
	}

	$script = <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('PG_TEST_RUNNER', true);

// ws_fold() below stands in for its file.
require $pg_tests . '/helpers/stand_in_files.php';
pg_test_stand_in_files(array('/includes/workspace/commands.php'));

function lang($text) { return is_array($text) ? (string) $text['string'] : (string) $text; }
function e($value) { return addslashes((string) $value); }
function pg_schema_has($table) { return true; }
function pg_transliterate_to_ascii($text) { return $text; }
function ws_fold($text) { return mb_strtolower((string) $text); }
function ws_members_among($user_ids) { return array_fill_keys($user_ids, true); }

$GLOBALS['cells_read'] = 0;
$GLOBALS['rows'] = $GLOBALS['bin'] = $GLOBALS['columns'] = array();

function db_items($sql)
{
	if (strpos($sql, 'FROM ws_wtable_columns') !== false) {
		return array_values(array_filter($GLOBALS['columns'], function ($column) use ($sql) {
			return (strpos($sql, "type = 'rollup'") !== false) ? ($column['type'] === 'rollup') : ($column['table_id'] === 7);
		}));
	}

	$from = (strpos($sql, 'ws_wtable_row_bin') !== false) ? $GLOBALS['bin'] : $GLOBALS['rows'];

	if (preg_match('/ id IN \(([0-9,]+)\)/', $sql, $match)) {
		$from = array_intersect_key($from, array_flip(explode(',', $match[1])));
	}

	$out = array();

	foreach ($from as $id => $row) {
		$record = array('id' => $id, 'position' => $id, 'number' => $id, 'revision' => $row[0]);

		if ((strpos($sql, 'cells') !== false) || (strpos($sql, 'SELECT *') !== false)) {
			$GLOBALS['cells_read']++;
			$record['cells'] = json_encode((object) $row[1]);
		}

		$out[] = $record;
	}

	return $out;
}

function db($sql)
{
	$GLOBALS['written'][] = trim($sql);

	if (preg_match("/^UPDATE ws_wtable_columns SET (?:type = '([a-z]+)', )?options = '(.*)'\\s+WHERE id = '([0-9]+)'/s", trim($sql), $match)) {
		$GLOBALS['columns'][$match[3]]['options'] = stripslashes($match[2]);
	}

	return true;
}

function db_item($sql) { return null; }
function db_value($sql) { return null; }
// No flow names the table, and no condition holds a value of a run.
function ws_flows_ready() { return false; }
function ws_step_row_value_in($value) { return false; }

require $pg_dir . '/includes/fn/data_tables.php';

foreach (array('calc', 'wtables', 'wtable_rows', 'wtable_bin', 'wtable_where', 'wtable_query', 'wtable_screen', 'wtable_keys', 'wtable_links', 'wtable_lookup', 'wtable_rollup', 'wtable_import', 'wtable_retype', 'wtable_retype_flows', 'wtable_retype_widgets', 'wtable_choices') as $name) {
	require_once $pg_dir . '/includes/workspace/' . $name . '.php';
}

$viewer = array('id' => 3, 'member' => true);
$table = array('id' => 7, 'user_id' => 3, 'channel_id' => 0);
$column = function ($id, $type, $options, $table_id = 7) {
	$GLOBALS['columns'][$id] = array('id' => $id, 'table_id' => $table_id, 'name' => 'C' . $id, 'type' => $type, 'options' => json_encode((object) $options), 'position' => $id, 'created_at' => 0);
};
PHP;

	file_put_contents($file, '<?php' . "\n" . '$pg_dir = ' . var_export(PG_FUNCTIONS_DIR, true) . ";\n" . '$pg_tests = ' . var_export(__DIR__, true) . ";\n" . $script . "\n" . $body . "\n" . 'echo json_encode($out, JSON_UNESCAPED_UNICODE);' . "\n");

	$lines = array();
	$code = 1;
	@exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=stderr -d error_reporting=-1 ' . escapeshellarg($file) . ' 2>&1', $lines, $code);
	@unlink($file);

	$out = json_decode(implode("\n", $lines), true);

	return (($code === 0) && is_array($out)) ? $out : array('error' => implode("\n", $lines));
}

// A choice rows hold is not taken away: the refusal names it with its rows.
// One nobody holds goes, and a choice given another label keeps its key.
function test_workspace_wtable_year_choice_held()
{
	$run = ws_wtable_year_test_run(<<<'PHP'
$open = array('key' => 's1', 'label' => 'Open', 'color' => '');
$done = array('key' => 's2', 'label' => 'Done', 'color' => '');
$finished = array('key' => 's3', 'label' => 'Finished', 'color' => '');
$column(4, 'status', array('choices' => array($open, $done, $finished)));
$GLOBALS['rows'] = array(1 => array(1, array('4' => 's1')), 2 => array(1, array('4' => 's3')), 3 => array(1, array('4' => 's3')));
$ask = function ($choices) use ($viewer, $table) {
	$check = ws_wtable_column_retype_check($viewer, $table, ws_wtable_columns(7)['4'], array('type' => 'status', 'options' => array('choices' => $choices)));
	return array($check['ok'], $check['error'], $check['status'], $check['choices'] ?? null);
};
$out = array(
	'merged'  => $ask(array($open, $done)),
	'unheld'  => $ask(array($open, $finished)),
	'renamed' => $ask(array($open, $done, array('label' => 'Closed') + $finished)),
);
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array(false, 'choices_held', 409, array(array('key' => 's3', 'label' => 'Finished', 'rows' => 2, 'bin' => 0))), $run['merged'] ?? $run);
	pg_assert_same(array(true, '', 200, null), $run['unheld'] ?? null, 'nobody holds Done');
	pg_assert_same(array(true, '', 200, null), $run['renamed'] ?? null, 'another label, the same key');
	pg_assert_contains('Finished (' . lang(array('string' => '{var:1} row(s)', 'vars' => 2)) . ')', ws_wtable_screen_refusal_text(array('error' => 'choices_held', 'choices' => array(array('label' => 'Finished', 'rows' => 2)))));

	foreach (array('choices_held', 'digits_lost', 'currency_other') as $code) {
		pg_assert_true(ws_wtable_screen_error_text($code) !== ws_wtable_screen_error_text('no_such_code'), $code . ' has its own sentence');
	}

	pg_assert_same('s3 (' . lang(array('string' => '{var:1} row(s), {var:2} of them deleted', 'vars' => array(3, 1))) . ')', ws_wtable_choices_text(array(array('key' => 's3', 'label' => 'Finished', 'rows' => 2, 'bin' => 1)), 'key'), 'an API caller reads the key');
	pg_assert_same('', ws_wtable_choices_text(array()));
	pg_assert_same(1, substr_count(ws_wtable_choices_text(array(array('label' => 'Finished', 'rows' => 2), array('label' => 'Waiting', 'rows' => 1))), '), Waiting ('), 'each with its rows');
}

// The Columns drawer says why a column was not saved, under that column.
function test_workspace_wtable_year_refusal_in_the_drawer()
{
	$refused = ws_wtable_screen_column_refused(array('id' => 7), array('id' => 4), array('error' => 'choices_held', 'choices' => array(array('label' => 'A & B', 'rows' => 2))));

	pg_assert_same(array(7, 4, 0), array($refused['table'], $refused['column'], $refused['count']));
	pg_assert_contains('A &amp; B (', ws_wtable_screen_column_refused_html($refused));
	pg_assert_same(0, ws_wtable_screen_column_refused(array('id' => 7), null, array('error' => 'name_empty'))['column'], 'a new column');
	pg_assert_same('', ws_wtable_screen_column_refused_html(ws_wtable_screen_column_refused(array('id' => 7), array('id' => 4), array('error' => 'cells_not_converted', 'faults' => array(array('label' => 1))))), 'the cells are listed instead');
}

// A deleted row still holds its choice's key: a new choice takes another
// one, or the row would come back from the bin with the new choice.
function test_workspace_wtable_year_choice_key_of_a_deleted_row()
{
	$run = ws_wtable_year_test_run(<<<'PHP'
$column(4, 'status', array('choices' => array(array('key' => 's1', 'label' => 'Open', 'color' => ''))));
$GLOBALS['rows'] = array(1 => array(1, array('4' => 's1')));
$GLOBALS['bin'] = array(9 => array(1, array('4' => 's2')));
$held = ws_wtable_column_held_values(7, 4);
$out = array('held' => $held, 'keys' => array_column(ws_wtable_screen_status_choices("Open\nPaused", array(array('key' => 's1', 'label' => 'Open')), $held), 'key'));
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array('held' => array('s1', 's2'), 'keys' => array('s1', 's3')), $run);
}

// A phone number or a postal code into a number would lose its first sign.
function test_workspace_wtable_year_codes_stay_text()
{
	$error = function ($to, $value) {
		return ws_wtable_retype_cell(ws_wtable_year_test_column(4, 'text'), $to, $value)['error'];
	};
	$number = ws_wtable_year_test_column(4, 'number', array('decimals' => 2));
	$numbers = ws_wtable_year_test_column(4, 'list', array('of' => 'number'));

	foreach (array('05321234567', '+905321234567', '06100', '532 123 45 67') as $code) {
		pg_assert_same('digits_lost', $error($number, $code), $code);
		pg_assert_same('digits_lost', $error($numbers, "12\n" . $code), $code . ' in a list');
	}

	foreach (array('0', '0.5', '-3', '120', '1 250') as $figure) {
		pg_assert_same('', $error($number, $figure), $figure . ' is a figure');
	}
}

// An amount in another currency than the column's is listed, not taken for
// one in it; a column given no currency takes the one every amount names.
function test_workspace_wtable_year_retype_currency()
{
	$text = ws_wtable_year_test_column(4, 'text');
	$euro = ws_wtable_year_test_column(4, 'money', array('currency' => 'EUR'));
	$rows = function ($values) {
		return array_map(function ($value) {
			return array('id' => 1, 'cells' => array('4' => $value));
		}, $values);
	};

	pg_assert_same('currency_other', ws_wtable_retype_cell($text, $euro, '100 USD')['error']);
	pg_assert_same(10000, ws_wtable_retype_cell($text, $euro, '100 €')['value']);
	pg_assert_same(10000, ws_wtable_retype_cell($text, $euro, '100')['value'], 'no currency named');
	pg_assert_same('EUR', ws_wtable_retype_currency($text, $rows(array('5 €', '', '7 EUR'))));
	pg_assert_same('', ws_wtable_retype_currency($text, $rows(array('5 €', '7'))), 'one names none');
	pg_assert_same('', ws_wtable_retype_currency($text, $rows(array('5 €', '7 USD'))), 'two currencies');
	pg_assert_same('', ws_wtable_retype_currency($text, $rows(array())));
}

// The file import refuses such an amount, and offers no money column for a
// file column of two currencies.
function test_workspace_wtable_year_import_currency()
{
	$euro = ws_wtable_year_test_column(4, 'money', array('currency' => 'EUR'));

	pg_assert_same(array('4' => 'currency_other'), ws_wtable_row_cells_check(array('4' => $euro), array('4' => ws_wtable_import_cell($euro, '$100')))['errors']);
	pg_assert_same(10000, ws_wtable_import_cell($euro, '100 EUR'));
	pg_assert_same('text', ws_wtable_import_guess(array('10 USD', '20 EUR', '30 USD'))['type']);
	pg_assert_same('money', ws_wtable_import_guess(array('10 USD', '20'))['type']);

	$report = ws_wtable_import_rows_check(array('4' => $euro), array(0 => 4), array(array('10'), array('$10')), 100);
	pg_assert_same(array(1, 1, array('C4' => 'currency_other')), array($report['rows'], $report['refused_count'], $report['refused'][0]['errors']));
}

// The conditions of a rollup are written in the new type of the column.
function test_workspace_wtable_year_rollup_conditions_follow_the_type()
{
	$where = function ($from, $to, $value, $op = 'gte') {
		return ws_wtable_retype_where($from, $to, array(array('column' => 4, 'op' => $op, 'value' => $value), array('column' => 5, 'op' => 'eq', 'value' => '500')));
	};
	$number = ws_wtable_year_test_column(4, 'number', array('decimals' => 2));
	$money = ws_wtable_year_test_column(4, 'money');
	$three = ws_wtable_year_test_column(4, 'money', array('decimals' => 3));

	pg_assert_same(array('50000', '500'), array_column($where($number, $money, '500'), 'value'), '500 stays 500.00, another column\'s value is left');
	pg_assert_same('12.5', $where($money, $number, '1250')[0]['value']);
	pg_assert_same('12500', $where($money, $three, '1250')[0]['value'], 'other decimals');
	pg_assert_same('', $where($three, $money, '1255')[0]['value'], 'never read as 12.55 when it was 1.255');
	pg_assert_same('1', $where($number, ws_wtable_year_test_column(4, 'checkbox'), '1', 'eq')[0]['value']);
	pg_assert_same('many', $where(ws_wtable_year_test_column(4, 'text'), $number, 'many', 'eq')[0]['value'], 'no form in the new type: left, and no longer fits');

	$run = ws_wtable_year_test_run(<<<'PHP'
$column(4, 'number', array('decimals' => 0));
$column(20, 'rollup', array('table' => 7, 'link' => 5, 'op' => 'count', 'column' => 0, 'where' => array(array('column' => 4, 'op' => 'gte', 'value' => '500')), 'match' => 'all'), 9);
$column(21, 'rollup', array('table' => 77, 'link' => 5, 'op' => 'count', 'column' => 0, 'where' => array(array('column' => 4, 'op' => 'gte', 'value' => '500')), 'match' => 'all'), 9);
$GLOBALS['rows'] = array(1 => array(1, array('4' => 700)));
$result = ws_wtable_column_retype($viewer, $table, ws_wtable_columns(7)['4'], array('type' => 'money'));
$out = array($result['ok'], json_decode($GLOBALS['columns'][20]['options'], true)['where'][0]['value'], json_decode($GLOBALS['columns'][21]['options'], true)['where'][0]['value'],
	count(preg_grep("/UPDATE ws_wtables SET revision.*id = '9'/", $GLOBALS['written'])));
PHP
	);

	if ($run !== null) {
		pg_assert_same(array(true, '50000', '500', 1), $run, 'only the rollups over this table, their table told');
	}
}

// Conditions that no longer fit leave the rollup empty, not 0, and its name
// says so.
function test_workspace_wtable_year_rollup_unfit_is_empty()
{
	$orders = array('5' => ws_wtable_year_test_column(5, 'row', array('table' => 9), 'Customer'), '4' => ws_wtable_year_test_column(4, 'number', array(), 'Rate'));
	$customers = array('2' => ws_wtable_year_test_column(2, 'rollup', array('table' => 7, 'link' => 5, 'op' => 'count', 'where' => array(array('column' => 4, 'op' => 'gte', 'value' => '500')))));
	$value = function ($other) use ($customers) {
		return ws_wtable_rollup_values($customers, array(array('id' => 40, 'cells' => array())), array(7 => array('columns' => $other, 'rows' => array(array('id' => 1, 'cells' => array('5' => 40, '4' => 700))))))[0]['cells']['2'] ?? null;
	};

	pg_assert_same(1, $value($orders));
	pg_assert_same(null, $value(array('5' => $orders['5'])), 'the column was deleted');
	pg_assert_same(null, $value(array('4' => ws_wtable_year_test_column(4, 'checkbox')) + $orders), 'its type does not take the comparison');
	pg_assert_contains('with conditions', ws_wtable_rollup_label($customers['2'], 'Jobs', $orders));
	pg_assert_contains('no longer fits', ws_wtable_rollup_label($customers['2'], 'Jobs', array('5' => $orders['5'])));
}

// The key of a written row: its own key asks for no other row; a new row's
// is held against keys read once, a row changed or gone since included.
function test_workspace_wtable_year_key_check_reads_once()
{
	$run = ws_wtable_year_test_run(<<<'PHP'
$column(4, 'text', array('key' => true));
$columns = ws_wtable_columns(7);
for ($i = 1; $i <= 50; $i++) { $GLOBALS['rows'][$i] = array(1, array('4' => 'K' . $i)); }
$ask = function ($key, $row_id = 0, $old = null) use ($columns) {
	$before = $GLOBALS['cells_read'];
	$refused = ws_wtable_key_cells_refusal(7, $columns, array('4' => $key), $row_id, $old);
	return array($refused ? $refused['errors']['4'] : '', $GLOBALS['cells_read'] - $before);
};
$out = array('own' => $ask('k3 ', 3, array('4' => 'K3')), 'new' => $ask('K51'), 'taken' => $ask('k7'));
$GLOBALS['rows'][7] = array(2, array('4' => 'Other'));
unset($GLOBALS['rows'][8]);
$GLOBALS['rows'][60] = array(1, array('4' => 'K60'));
$out += array('freed' => $ask('K7'), 'gone' => $ask('K8'), 'added' => $ask('K60'), 'empty' => $ask(null), 'emptied' => $ask(null, 3, array('4' => 'K3')));
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array('own' => array('', 0), 'new' => array('', 50), 'taken' => array('duplicate_key', 0), 'freed' => array('', 2), 'gone' => array('', 0),
		'added' => array('duplicate_key', 0), 'empty' => array('key_empty', 0), 'emptied' => array('key_empty', 0)), $run);
}
