<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The names a checkout page's own code reads that submit_order() no longer
 * holds (includes/fn/page_code_names.php): what counts as a read, and how the
 * Site Log is told.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_code_names.php');

function test_page_code_names_what_is_a_read()
{
	$read = array(
		'echo $row["id"];',
		'<?php echo $row["id"];',
		"<?php\n// a note\nif (\$row) { x(); }",
		'echo "Order {$row[\'id\']}";',
		'echo "Order $row[id]";',
		'if (isset($row)) { x(); }',
		'$a = $row ?? 1;',
		'$a = @$row["id"];',
		'$row = $row + 1;',
		'$row .= "x";',
		'$row++;',
		'$a[$row] = 1;',
		'$a = array("id" => $row);',
		'x(1, $row);',
		'foreach ($row as $key => $value) {}',
		'$f = function () use ($row) { return 1; };',
		'preg_match($row, $text, $found);',
		'$a = $$row;',
		'$row->id = 1;',
		'x($row); $row = 1;',
		'$a = function ($row) { return $row; }; echo $row;',
	);
	$fine = array(
		'',
		'$row = x(); echo $row["id"];',
		'$row["id"] = 1; echo $row["id"];',
		'$row[] = 1;',
		'while ($row = mysqli_fetch_assoc($rows)) { echo $row["id"]; }',
		'if (($row = x()) && $row["id"]) {}',
		'list($row, $b) = x(); echo $row;',
		'[$row, $b] = x(); echo $row;',
		'foreach ($rows as $row) { echo $row; }',
		'foreach ($rows as $row => $value) { echo $row; }',
		'foreach ($rows as list($a, $row)) { echo $row; }',
		'global $row; echo $row;',
		'static $row = 1; echo $row;',
		'try { x(); } catch (Exception $row) { echo $row; }',
		'unset($row);',
		'function a($row) { return $row["id"]; }',
		'$f = function ($row) { return $row; };',
		'$f = fn($row) => $row["id"];',
		'$f = function () use (&$row) { $row = 1; };',
		'preg_match("/x/", $text, $row); echo $row[0];',
		'echo Shop::$row;',
		'echo "row"; $rows = $order_row;',
		'class A { public $row = 1; function b() { return $this->row; } }',
		'// echo $row;',
		"use A\\B as C; echo 1;",
	);

	foreach ($read as $code) {
		pg_assert_same(array('row'), pg_page_code_names_used($code, array('row'))['read'], $code);
	}

	foreach ($fine as $code) {
		pg_assert_same(array(), pg_page_code_names_used($code, array('row'))['read'], $code);
	}

	// What follows an import, a class or a function is read too; broken code ends the reading, not the order.
	foreach (array('use A\B as C; echo $row;', 'class A { function b() {} } echo $row;', 'function a() { return 1; } echo $row;', 'abstract class A { abstract function b(); } echo $row;') as $code) {
		pg_assert_same(array('row'), pg_page_code_names_used($code, array('row'))['read'], $code);
	}

	foreach (array('$row = (', 'function', 'list($row', 'foreach ($a as', '"$row', 'fn(', '$a[$b[') as $code) {
		pg_assert_true(is_array(pg_page_code_names_used($code, array('row'))['read']), $code);
	}
}

function test_page_code_names_the_second_code_sees_the_first()
{
	pg_assert_same(array('before' => array('query'), 'after' => array('result')), pg_page_code_names_missed('$row = db_query($query);', 'echo $row; echo $result;'));
	pg_assert_same(array('before' => array(), 'after' => array()), pg_page_code_names_missed('log_activity($minimum_order["minimum"]);', 'echo $order_number, $product["name"], $stock_hold["placed"];'), 'the kept names are not told');
}

// The closed list of submit_order_steps_test.php is the one that is told.
function test_page_code_names_are_the_ones_submit_order_lost()
{
	$source = (string) pg_test_read_source(__DIR__ . '/submit_order_steps_test.php');
	$start = (int) strpos($source, '$not_kept = array(');
	preg_match_all("/^\t\t'(\w+)'\s+=>/m", substr($source, $start, (int) strpos($source, "\n\t);", $start) - $start), $listed);
	$told = pg_page_code_gone_names();
	sort($listed[1]);
	sort($told);

	pg_assert_same(19, count($told));
	pg_assert_same($listed[1], $told);
}

// Told where the codes are read from the page, before either runs, with the page's own id.
function test_page_code_names_are_told_ahead_of_the_code()
{
	$submit = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/submit_order.php');
	$told = strpos($submit, 'pg_page_code_names_tell($settings_page_id, $pre_save_hook_code, $post_save_hook_code);');

	pg_assert_true($told !== false);
	pg_assert_true($told < strpos($submit, 'eval(prepare_for_eval($pre_save_hook_code));'));
	pg_assert_same(1, substr_count($submit, 'pg_page_code_names_tell('));
}

function test_page_code_names_one_line_a_day()
{
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/page_code_names_run.php') . ' 2>&1', $lines);
	$run = json_decode(implode("\n", $lines), true);

	pg_assert_true(is_array($run), implode("\n", $lines));
	pg_assert_same(array('The Pre-Save Hook Code of the page "Pay 7" reads $row, $query.', 'The Post-Save Hook Code of the page "Pay 7" reads $result.'), $run['first']);
	pg_assert_same(array(), $run['same day'], 'once a day');
	pg_assert_same(1, count($run['other page']), 'each page by itself');
	pg_assert_same(2, count($run['next day']));
	pg_assert_same(array(), $run['fine'], 'nothing is told of a code that reads none of them');
	pg_assert_same(array(), $run['taken'], 'of two orders at once one tells it');
	pg_assert_same(array(), $run['no code']);
	pg_assert_same(0, $run['no code asked'], 'a page without code asks nothing');
}
