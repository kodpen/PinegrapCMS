<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The bell rows of a repeating expense (erp_alert_expense_repeat(),
 * includes/erp/alerts.php) beside those of a repeating invoice: what is
 * stored, that a date that waits is told once however often it is tried
 * again, and the sentence, link and date the bell draws of each kind. The
 * rows are kept in a database in memory, in a process of their own.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/php_run.php');

// Runs $script with both alerts and the bell's sentence loaded, the site
// writing its dates in the given order. Null when it cannot be run here.
function erp_repeat_bell_run($script, $date_format = 'day_month')
{
	if (!extension_loaded('pdo_sqlite')) {
		return null;
	}

	$run = pg_test_php_run('define("PG_FUNCTIONS_DIR", $pg_dir);
define("PG_ERP_ENTRY", true);
define("DATE_FORMAT", ' . var_export($date_format, true) . ');
' . <<<'PHP'
require $pg_dir . '/../tests/helpers/sqlite.php';

$pdo = pg_test_sqlite();
$pdo->exec("CREATE TABLE notifications (id INTEGER PRIMARY KEY, action TEXT, type TEXT, title TEXT, form_id TEXT, order_total TEXT, user TEXT)");
$pdo->exec("CREATE TABLE erp_expense_recurrences (id INTEGER, source_expense_id INTEGER, supplier TEXT, description TEXT, category_id INTEGER)");
$pdo->exec("CREATE TABLE erp_expense_categories (id INTEGER, name TEXT)");
$pdo->exec("INSERT INTO erp_expense_categories VALUES (2, 'Rent')");
$pdo->exec("INSERT INTO erp_expense_recurrences VALUES (5, 41, 'Smith & Sons', 'Shop rent', 2), (6, 42, '', '', 2)");

function lang($text)
{
	if (!is_array($text)) { return (string) $text; }
	$out = (string) $text['string'];
	foreach (array_values((array) $text['vars']) as $i => $value) { $out = str_replace('{var:' . ($i + 1) . '}', (string) $value, $out); }
	return $out;
}
function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES); }
function escape($text) { return str_replace("'", "''", (string) $text); }
function prepare_form_data_for_output($date, $type)
{
	list($year, $month, $day) = array_map('intval', explode('-', $date));
	return (DATE_FORMAT === 'month_day') ? "$month/$day/$year" : "$day/$month/$year";
}
function waf_table_exists($table) { return false; }
function waf_table_has_column($table, $column) { return false; }
// The device banners' own look at their tables finds none.
function db_value($sql)
{
	if (strpos($sql, 'information_schema') !== false) { return 0; }
	$value = $GLOBALS['pdo']->query($sql)->fetchColumn();
	return ($value === false) ? null : $value;
}
function db_item($sql) { $row = $GLOBALS['pdo']->query($sql)->fetch(PDO::FETCH_ASSOC); return $row ? $row : null; }
function create_notification($row)
{
	$columns = array('action', 'type', 'title', 'form_id', 'order_total', 'user');
	$values = array();
	foreach ($columns as $column) { $values[] = "'" . escape($row[$column]) . "'"; }
	$GLOBALS['pdo']->exec('INSERT INTO notifications (' . implode(', ', $columns) . ') VALUES (' . implode(', ', $values) . ')');
	return (int) $GLOBALS['pdo']->lastInsertId();
}
function bell_rows() { return $GLOBALS['pdo']->query('SELECT action, type, title, form_id, order_total FROM notifications ORDER BY id')->fetchAll(PDO::FETCH_ASSOC); }

require $pg_dir . '/includes/notifications.php';
require $pg_dir . '/includes/erp/alerts.php';

PHP
	. $script);

	pg_assert_true(!isset($run['error']), 'the run answered: ' . (isset($run['error']) ? $run['error'] : ''));

	return $run;
}

function test_erp_repeat_bell_expense_that_waits_is_told_once_a_date()
{
	$run = erp_repeat_bell_run('
$new = array(erp_alert_expense_repeat(5, "failed", "2026-12-05") > 0, erp_alert_expense_repeat(5, "failed", "2026-12-05"),
	erp_alert_expense_repeat(5, "failed", "2027-01-05") > 0, erp_alert_expense_repeat(6, "failed", "2026-12-05") > 0,
	erp_alert_invoice_repeat(5, "failed", "2026-12-05") > 0, erp_alert_invoice_repeat(5, "failed", "2026-12-05"));
print json_encode(array("new" => $new, "rows" => bell_rows()));');

	if ($run === null) {
		return;
	}

	pg_assert_same(array(true, 0, true, true, true, 0), $run['new'], 'the same date again writes nothing; another date, repeat or an invoice does');
	pg_assert_same(4, count($run['rows']), 'four rows');
	pg_assert_same(array('action' => 'erp_expense_repeat', 'type' => 'warning', 'title' => 'failed', 'form_id' => '5', 'order_total' => '2026-12-05'),
		array_map('strval', $run['rows'][0]), 'codes, no sentence');
	pg_assert_same('erp_invoice_repeat', $run['rows'][3]['action'], 'the invoice keeps its own action');
}

function test_erp_repeat_bell_kinds_have_their_type()
{
	$run = erp_repeat_bell_run('
foreach (array("erp_alert_expense_repeat", "erp_alert_invoice_repeat") as $alert) {
	foreach (array("ended", "skipped") as $kind) { $alert(5, $kind, "2026-12-05"); }
}
print json_encode(bell_rows());');

	if ($run === null) {
		return;
	}

	pg_assert_same(array('ended', 'skipped', 'ended', 'skipped'), array_column($run, 'title'), 'both kinds of both');
	pg_assert_same(array('info', 'warning', 'info', 'warning'), array_column($run, 'type'), 'an end is no warning');
}

function test_erp_repeat_bell_expense_sentences()
{
	$script = '
$out = array();
foreach (array("failed", "ended", "skipped") as $kind) {
	$out[$kind] = pg_notification_display(array("action" => "erp_expense_repeat", "title" => $kind, "form_id" => "5", "order_total" => "2026-12-05"));
}
$out["unnamed"] = pg_notification_display(array("action" => "erp_expense_repeat", "title" => "ended", "form_id" => "6", "order_total" => "2026-12-05"));
print json_encode($out);';

	if (($run = erp_repeat_bell_run($script)) === null) {
		return;
	}

	pg_assert_same('A repeating expense was not written', $run['failed']['title']);
	pg_assert_same('Smith &amp; Sons: the expense of 5/12/2026 could not be written and is tried again every day. The reason is on the repeat.', $run['failed']['description']);
	pg_assert_same('A repeating expense has ended', $run['ended']['title']);
	pg_assert_same('Smith &amp; Sons: the last date of the repeat was 5/12/2026. Start it again if the expense goes on.', $run['ended']['description']);
	pg_assert_same('A repeating expense was left out', $run['skipped']['title'], 'a row already in the bell reads as before');
	pg_assert_same('Smith &amp; Sons: the expense of 5/12/2026 was not written, as the books are locked for that day. The repeat goes on without it.', $run['skipped']['description']);
	pg_assert_contains('Rent: the last date', $run['unnamed']['description'], 'without a supplier and a description, its category');

	foreach (array('failed', 'ended', 'skipped') as $kind) {
		pg_assert_same('edit_erp_expense.php?id=41#erp-recurring', $run[$kind]['url'], $kind . ' opens the repeat\'s card');
	}

	$us = erp_repeat_bell_run($script, 'month_day');
	pg_assert_contains('the expense of 12/5/2026', $us['failed']['description'], 'the date in the order of the site');
}
