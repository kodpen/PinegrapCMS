<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for document numbers and the fiscal year (includes/erp/numbering.php,
 * numbering_start.php): the counter row and the year a yearly number prints
 * for firms whose year starts in January, April or July, and a start that is
 * changed in the middle of a year.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_ERP_ENTRY')) {
	define('PG_ERP_ENTRY', true);
}

foreach (array('fiscal_year', 'numbering', 'numbering_start', 'edoc/service') as $erp_fiscal_year_numbers_file) {
	require_once(PG_FUNCTIONS_DIR . '/includes/erp/' . $erp_fiscal_year_numbers_file . '.php');
}

require_once(__DIR__ . '/helpers/clock_turn.php');
require_once(__DIR__ . '/helpers/php_run.php');

/**
 * Takes numbers from erp_next_number() on a counter table kept in memory, in
 * a process of its own.
 *
 * @param string $style gib | year | continuous
 * @param string $body  PHP that fills $out; $take($date) gives the number a
 *                      document of that date gets, $start($day) saves another
 *                      start of the fiscal year
 * @return mixed $out
 */
function erp_fiscal_year_numbers_test_run($style, $body)
{
	$script = <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('PG_ERP_ENTRY', true);
$GLOBALS['rows'] = array();
class db { public static $con = null; }
function lang($text) { return is_array($text) ? (string) $text['string'] : (string) $text; }
function escape($value) { return addslashes((string) $value); }
function pg_config_text($name) { return ''; }
function waf_table_has_column($table, $column) { return true; }
function db_value($sql) { return $GLOBALS['style']; }
function erp_db_error() { return 'stopped'; }
// The counters by "series|kind|year".
function erp_query($sql)
{
	if (preg_match("/^UPDATE erp_document_series SET last_number = '(\d+)' WHERE id = '(\d+)'/", $sql, $found)) {
		$GLOBALS['rows'][array_keys($GLOBALS['rows'])[(int) $found[2] - 1]] = (int) $found[1];
		return true;
	}
	return false;
}
PHP;
	// The locking read goes through mysqli_fetch_assoc(), which takes only a
	// result of the database: the function that opens and locks a row is the
	// one put in place, the number is counted by the code under test.
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/numbering.php'));
	$from = (int) strpos($source, 'function erp_series_row_lock(');
	$to = (int) strpos($source, "\n}\n", $from) + 3;
	$counting = substr($source, 0, $from) . <<<'PHP'
function erp_series_row_lock($series, $doc_kind, $row_year)
{
	$key = $series . '|' . $doc_kind . '|' . (int) $row_year;
	$GLOBALS['rows'] += array($key => 0);
	return array('row' => array('id' => array_search($key, array_keys($GLOBALS['rows']), true) + 1, 'last_number' => $GLOBALS['rows'][$key], 'prefix' => $series, 'padding' => 9), 'error' => '');
}
PHP
		. "\n" . substr($source, $to);

	$script .= "\n\$GLOBALS['style'] = " . var_export($style, true) . ";\n"
		. "require PG_FUNCTIONS_DIR . '/includes/erp/fiscal_year.php';\n"
		. preg_replace('/^<\?php/', '', $counting) . "\n"
		. "\$take = function (\$date) { \$taken = erp_next_number('PGF', 'sales_invoice', \$date); return \$taken['full'] . ' in ' . \$taken['year']; };\n"
		. "\$start = function (\$day) { erp_fiscal_year_start(\$day); };\n\$out = array();\n"
		. $body . "\necho json_encode(\$out);";

	return pg_test_php_run($script);
}

function test_erp_fiscal_year_numbers_the_day_before_and_the_day_of_the_start()
{
	// start, date, the year printed: a firm in Turkey, India, the United
	// Kingdom and Australia.
	$cases = array(
		array(101, '2026-12-31', 2026),
		array(101, '2027-01-01', 2027),
		array(401, '2027-03-31', 2026),
		array(401, '2027-04-01', 2027),
		array(406, '2027-04-05', 2026),
		array(406, '2027-04-06', 2027),
		array(701, '2027-06-30', 2026),
		array(701, '2027-07-01', 2027),
	);

	foreach ($cases as $case) {
		$place = $case[0] . ' on ' . $case[1];
		$calendar = (int) substr($case[1], 0, 4);
		pg_assert_same(array('shown' => $case[2], 'row' => $case[2]), erp_number_years('year', $case[1], $case[0]), $place);
		pg_assert_same(array('shown' => $calendar, 'row' => $calendar), erp_number_years('gib', $case[1], $case[0]), $place . ', the GİB shape');
		pg_assert_same(array('shown' => $calendar, 'row' => 0), erp_number_years('continuous', $case[1], $case[0]), $place . ', continuous');
	}
}

function test_erp_fiscal_year_numbers_of_a_shop_in_january_are_as_before()
{
	foreach (array('gib', 'year') as $style) {
		foreach (array('2025-12-31' => 2025, '2026-01-01' => 2026, '2028-02-29' => 2028) as $date => $year) {
			pg_assert_same(array('shown' => $year, 'row' => $year), erp_number_years($style, $date, 101), $style . ' on ' . $date);
		}

		list($year, $without, $empty) = pg_test_in_one(PG_TEST_ONE_DAY, function () use ($style) {
			return array((int) date('Y'), erp_number_years($style, '', 101)['row'], erp_number_years($style, '0000-00-00', 101)['row']);
		});

		pg_assert_same($year, $without, $style . ' without a date is today');
		pg_assert_same($year, $empty, $style . ' with an empty date is today');
	}

	pg_assert_same(
		array('PGF-2026-0001 in 2026', 'PGF-2026-0002 in 2026', 'PGF-2027-0001 in 2027', 'PGF-2026-0003 in 2026'),
		erp_fiscal_year_numbers_test_run('year', '$out = array($take("2026-01-01"), $take("2026-12-31"), $take("2027-01-01"), $take("2026-06-30"));'),
		'counted by the calendar year'
	);
	pg_assert_same(
		array('PGF2026000000001 in 2026', 'PGF2027000000001 in 2027'),
		erp_fiscal_year_numbers_test_run('gib', '$out = array($take("2026-12-31"), $take("2027-01-01"));'),
		'the GİB shape'
	);
}

function test_erp_fiscal_year_numbers_restart_on_the_day_of_the_start()
{
	pg_assert_same(
		array('PGF-2026-0001 in 2026', 'PGF-2026-0002 in 2026', 'PGF-2026-0003 in 2026', 'PGF-2027-0001 in 2027'),
		erp_fiscal_year_numbers_test_run('year', '$start(401); $out = array($take("2026-04-01"), $take("2027-01-01"), $take("2027-03-31"), $take("2027-04-01"));'),
		'India: one run from 1 April to 31 March'
	);
	pg_assert_same(
		array('PGF-2027-0001 in 2027', 'PGF-2026-0001 in 2026', 'PGF-2027-0002 in 2027'),
		erp_fiscal_year_numbers_test_run('year', '$start(701); $out = array($take("2027-07-01"), $take("2027-06-30"), $take("2027-07-02"));'),
		'Australia: a document dated back into the last fiscal year counts there'
	);
	pg_assert_same(
		array('PGF2027000000001 in 2027', 'PGF2027000000002 in 2027'),
		erp_fiscal_year_numbers_test_run('gib', '$start(401); $out = array($take("2027-03-31"), $take("2027-04-01"));'),
		'the GİB shape keeps the calendar year'
	);
	pg_assert_same(
		array('PGF-000001 in 0', 'PGF-000002 in 0'),
		erp_fiscal_year_numbers_test_run('continuous', '$start(401); $out = array($take("2027-03-31"), $take("2027-04-01"));'),
		'continuous numbers never restart'
	);
}

function test_erp_fiscal_year_numbers_never_repeat_when_the_start_is_changed()
{
	pg_assert_same(
		array('PGF-2026-0001 in 2026', 'PGF-2026-0002 in 2026', 'PGF-2026-0003 in 2026', 'PGF-2027-0001 in 2027'),
		erp_fiscal_year_numbers_test_run('year', '$out[] = $take("2026-11-20"); $start(401); $out[] = $take("2026-11-21"); $out[] = $take("2027-02-01"); $out[] = $take("2027-04-01");'),
		'in November: the row of 2026 goes on until the new start'
	);
	pg_assert_same(
		array('PGF-2026-0001 in 2026', 'PGF-2027-0001 in 2027', 'PGF-2026-0002 in 2026', 'PGF-2027-0002 in 2027'),
		erp_fiscal_year_numbers_test_run('year', '$out[] = $take("2026-12-31"); $out[] = $take("2027-01-15"); $start(401); $out[] = $take("2027-02-01"); $out[] = $take("2027-04-01");'),
		'in February: the row of 2026 goes on, and that of 2027 goes on in April'
	);

	// Every start by turns through three years, a document a week.
	$taken = erp_fiscal_year_numbers_test_run('year', '$days = array(101, 401, 701, 406, 1231, 101);'
		. ' for ($week = 0; $week < 156; $week++) { if ($week % 9 === 0) { $start($days[($week / 9) % 6]); }'
		. ' $out[] = $take(gmdate("Y-m-d", gmmktime(0, 0, 0, 1, 1 + ($week * 7), 2026))); }');
	pg_assert_same(156, count(array_unique((array) $taken)), 'no number is given twice');
}

// Two documents saved at once wait for one another on the row of the year the
// number is counted in, so that row has to be known before the lock.
function test_erp_fiscal_year_numbers_lock_the_row_they_count_on()
{
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/numbering.php'));
	$from = (int) strpos($source, 'function erp_next_number(');
	$body = substr($source, $from, (int) strpos($source, "\n}\n", $from) - $from);
	$years = strpos($body, 'erp_number_years($style, $issue_date)');
	$locked = strpos($body, 'erp_series_row_lock($series, $doc_kind, $issue_year)');

	pg_assert_true(($years !== false) && ($locked !== false) && ($years < $locked), 'the year, then the lock of its row');
}

// A caller that hands over a year instead of the date counts a document of
// February on the calendar year's row.
function test_erp_fiscal_year_numbers_every_document_hands_over_its_date()
{
	$calls = 0;

	foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR . '/includes/erp', FilesystemIterator::SKIP_DOTS)) as $file) {
		if (($file->getExtension() !== 'php') || ($file->getFilename() === 'numbering.php')) {
			continue;
		}

		preg_match_all('/= erp_next_number\((.*)\);/', (string) file_get_contents($file->getPathname()), $found);

		foreach ($found[1] as $arguments) {
			$calls++;
			pg_assert_same(1, preg_match('/, (?:\$issue_date|\$header\[\'issue_date\'\]|\$date)$/', $arguments), $file->getFilename() . ' passes the document\'s date: ' . $arguments);
		}
	}

	pg_assert_same(8, $calls, 'invoice, order invoice, invoice for several orders, return, delivery note, quote, purchase order and receipt');
}

function erp_fiscal_year_numbers_test_state(array $over = array())
{
	return $over + array(
		'series' => 'PGF', 'style' => 'year', 'year' => 2026, 'row' => 2026, 'start' => 401,
		'last' => 0, 'used' => array('number' => 0, 'full' => ''), 'error' => '',
	);
}

function test_erp_fiscal_year_numbers_next_number_is_for_the_current_fiscal_year()
{
	$used = array('last' => 12, 'used' => array('number' => 12, 'full' => 'PGF-2026-0012'));

	pg_assert_contains('2026-27', erp_next_number_locked_text(erp_fiscal_year_numbers_test_state($used)), 'the locked box names the fiscal year');
	pg_assert_same(false, strpos(erp_next_number_locked_text(erp_fiscal_year_numbers_test_state(array('start' => 101) + $used)), '2026-27'), 'a January year is one year');
	pg_assert_same(false, strpos(erp_next_number_locked_text(erp_fiscal_year_numbers_test_state(array('style' => 'gib') + $used)), '2026-27'), 'the GİB shape is one year');
}

// The start and the next number stand on one screen. In February 2027 the
// change from January to April moves the box from the counter of 2027 to that
// of 2026.
function test_erp_fiscal_year_numbers_next_number_saved_with_a_new_start()
{
	$state = erp_fiscal_year_numbers_test_state(array('now' => 2027));

	pg_assert_same(array('number' => 148, 'error' => ''), erp_next_number_change('148', 'PGF|2027|1', $state), 'typed in the same save');
	pg_assert_same(array('number' => 148, 'error' => ''), erp_next_number_change('148', 'PGF|2027|148', $state), 'typed before, goes along');
	pg_assert_same(array('number' => null, 'error' => ''), erp_next_number_change('1', 'PGF|2027|1', $state), 'nothing typed, nothing written');
	pg_assert_same(array('number' => null, 'error' => ''), erp_next_number_change('148', 'PGF|2027|148', array('last' => 800, 'used' => array('number' => 800, 'full' => 'PGF-2026-0800')) + $state), 'a counter in use goes on');
	pg_assert_true(erp_next_number_change('148', 'PGF|2025|1', $state)['error'] !== '', 'typed for a year that has ended');

	$start = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/numbering_start.php'));
	$save = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/settings/accounting.save.php'));
	pg_assert_contains("erp_fiscal_year_start_check(\$_POST['erp_fiscal_year_day'], \$_POST['erp_fiscal_year_month'])", $save, 'the pane hands over the start being saved');
	pg_assert_contains("\$state['now'] = ", $start, 'and the save knows the counter the screen drew');
}

function test_erp_fiscal_year_numbers_an_unsent_invoice_moves_inside_its_year()
{
	$own = array('series' => 'PGF', 'number' => 12, 'issue_year' => 2026, 'full_number' => 'PGF-2026-0012');
	$gib = array('full_number' => 'PGF2026000000012') + $own;

	pg_assert_true(erp_number_year_holds($own, '2027-02-01', 401), 'February is still the year that began in April 2026');
	pg_assert_false(erp_number_year_holds($own, '2027-04-01', 401), 'April is the next');
	pg_assert_false(erp_number_year_holds($own, '2027-01-01', 101), 'a January year ends in December');
	pg_assert_false(erp_number_year_holds($gib, '2027-02-01', 401), 'a GİB number carries the calendar year');
	pg_assert_true(erp_number_year_holds($gib, '2026-12-31', 401), 'and stays inside it');
	pg_assert_true(erp_number_year_holds(array('issue_year' => 0, 'full_number' => 'PGF-000012') + $own, '2027-04-01', 401), 'a continuous number belongs to no year');
	pg_assert_contains('erp_number_year_holds($invoice, $today)', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/edoc/service.php'), 'asked before the move');
}
