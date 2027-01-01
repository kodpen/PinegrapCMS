<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The overdue reminders of the open lines of opening balances: which are
 * announced, to whom, how often, and what the first run after an update says
 * to nobody. The real run on SQLite, its mail noted down.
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
require_once(__DIR__ . '/helpers/erp_opening_lines_world.php');

// Compares what $read, a list of values, answers after $scene.
function erp_overdue_lines_test_is($expected, $scene, $read, $message)
{
	if (!extension_loaded('pdo_sqlite')) {
		pg_assert_true(true, 'PHP has no SQLite');
		return;
	}

	$run = pg_test_php_run(erp_opening_lines_world_code() . <<<'PHP'
define('ERP_ENABLED', 1);
define('ERP_OVERDUE_NOTIFY_DAYS', 7);
define('ERP_OVERDUE_NOTIFY_PANEL', 0);
define('ERP_OVERDUE_NOTIFY_PUSH', 0);
define('ERP_OVERDUE_NOTIFY_EMAIL', 1);
define('ERP_OVERDUE_NOTIFY_CUSTOMER', 1);
define('ECOMMERCE_EMAIL_ADDRESS', 'shop@example.test');
define('EMAIL_ADDRESS', 'site@example.test');
define('ORGANIZATION_NAME', 'Shop');
define('URL_SCHEME', 'https://');
define('HOSTNAME_SETTING', 'example.test');
define('PATH', '/');
define('SOFTWARE_DIRECTORY', 'pinegrap');
define('ENCRYPTION_KEY', 'k');
$pdo->exec("CREATE TABLE config (erp_overdue_notify_checked INTEGER, erp_overdue_notify_sent_at INTEGER)");
require(dirname($pg_dir) . '/tests/helpers/contact_since_none.php');
require(dirname($pg_dir) . '/tests/helpers/contact_account_plain.php');
$stamped = true;
$texts = array();
$mails = array();
function db($sql) { $GLOBALS['pdo']->exec($sql); return true; }
function db_values($sql) { return array(); }
function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'); }
function pg_config_text($name) { return $GLOBALS['texts'][$name] ?? ''; }
function pg_config_text_claim($name, $expected, $value) { $GLOBALS['texts'][$name] = $value; return true; }
function pg_sms_contact_countries($row) { return array(); }
function erp_document_date($date) { return $date; }
function erp_audit_ready() { return false; }
function pg_privacy_shown_address($address) { return (string) $address; }
function erp_account_language($id) { return ''; }
function erp_outsider_lang($code, callable $build) { return $build(); }
function email($mail) { $GLOBALS['mails'][] = $mail; return true; }
// The numbers each mail names, by who gets it.
function told()
{
	$told = array();
	foreach ($GLOBALS['mails'] as $mail) {
		preg_match_all('/\b(?:A|INV)-\d+/', $mail['body'], $found);
		$to = $mail['to'];
		$told[] = (is_array($to) ? implode(',', $to) : $to) . ': ' . implode(' ', array_unique($found[0]));
	}
	$GLOBALS['mails'] = array();
	return $told;
}
function run($days = 0) { erp_overdue_send(array('customers' => array(), 'recipients' => array(), 'email' => null, 'ran' => false, 'reason' => ''), strtotime('+' . $days . ' days')); return told(); }
function stamps($id) { return array_map('intval', array_values(db_item('SELECT overdue_notified_at > 0, overdue_second_notified_at > 0, customer_notified_at > 0 FROM erp_account_transactions WHERE id = ' . $id))); }
// The lines have been read for a year.
function running() { $GLOBALS['texts']['erp_overdue_lines_since'] = day(365); }
foreach (array('email' => "''", 'phone' => "''", 'country_code' => "''", 'contact_id' => 0, 'overdue_notify_days' => 0, 'overdue_notify_customer' => 1) as $column => $default) {
	$pdo->exec('ALTER TABLE erp_accounts ADD COLUMN ' . $column . ' DEFAULT ' . $default);
}
$pdo->exec("CREATE TABLE contacts (id INTEGER PRIMARY KEY, mobile_phone, home_country, business_country)");
$pdo->exec("UPDATE erp_accounts SET email = 'customer' || id || '@example.test'");

PHP
		. $scene . "\n" . 'echo json_encode(array(' . $read . '));');

	pg_assert_same($expected, $run, $message);
}

// Years late at the update: the panel's digest tells of it once, the customer
// is not written to, and the day is noted.
function test_erp_overdue_lines_first_run_writes_to_no_customer_about_old_lines()
{
	erp_overdue_lines_test_is(array(array('shop@example.test: A-1'), array(), array(1, 1, 0), true), '
		$old = line(7, "A-1", 700, 100000);
	', 'run(), run(1), stamps($old), $texts["erp_overdue_lines_since"] === day(0)', 'the panel once, the customer never');
}

// An invoice of the same customer is asked for as before, without the line.
function test_erp_overdue_lines_first_run_leaves_the_invoices_mail_as_it_was()
{
	erp_overdue_lines_test_is(array(array('customer7@example.test: INV-1', 'shop@example.test: INV-1 A-1')), '
		line(7, "A-1", 20, 100000);
		invoice(1, 7, 30, 25000);
	', 'run()', 'the invoice alone in the customer\'s mail');
}

// Due after the first run: one mail with the invoice in it, once; a month
// later a second one and no third.
function test_erp_overdue_lines_are_asked_for_twice_in_one_mail_with_the_invoices()
{
	erp_overdue_lines_test_is(array(
		array('customer7@example.test: INV-1 A-1', 'shop@example.test: INV-1 A-1'),
		array(),
		array(1, 0, 1),
		array('customer7@example.test: INV-1 A-1', 'shop@example.test: INV-1 A-1'),
		array(),
		array(1, 1, 1),
	), '
		running();
		$line = line(7, "A-1", 10, 100000);
		invoice(1, 7, 12, 25000);
	', 'run(), run(1), stamps($line), run(31), run(70), stamps($line)', 'two notices, each one mail');
}

// A mail of the day, about an invoice or a line, is the only one of the day.
function test_erp_overdue_lines_count_with_the_invoices_for_one_mail_a_day()
{
	erp_overdue_lines_test_is(array(array(), array('customer7@example.test: A-1', 'shop@example.test: A-1')), '
		running();
		line(7, "A-1", 10, 100000);
		invoice(1, 7, 2, 25000);
		$pdo->exec("UPDATE erp_invoices SET customer_notified_at = " . time());
	', 'run(), run(1)', 'an invoice was mailed today: the line waits for tomorrow');

	erp_overdue_lines_test_is(array(array()), '
		running();
		invoice(1, 7, 10, 25000);
		$other = line(7, "A-1", 2, 100000);
		$pdo->exec("UPDATE erp_account_transactions SET customer_notified_at = " . time() . " WHERE id = " . $other);
	', 'run()', 'a line was mailed today: the invoice waits');
}

// Paid, covered by the account's money, put off, not due, under the
// threshold, owed by the shop, or late already on the day it was entered.
function test_erp_overdue_lines_that_are_not_asked_for()
{
	foreach (array(
		'paid' => 'pay(7, line(7, "A-1", 20, 5000), 5000);',
		'covered' => 'line(7, "A-1", 20, 5000); pay(7, 0, 9000);',
		'not due' => 'line(7, "A-1", -3, 5000);',
		'under the threshold' => 'line(7, "A-1", 3, 5000);',
		'the shop\'s own debt' => 'line(7, "A-1", 20, 5000, array("direction" => "credit"));',
		'put off' => 'erp_overdue_line_snooze(7, line(7, "A-1", 20, 5000), day(-5));',
	) as $why => $scene) {
		erp_overdue_lines_test_is(array(array()), 'running(); ' . $scene, 'run()', $why);
	}

	erp_overdue_lines_test_is(array(array('shop@example.test: A-1')), '
		running();
		line(7, "A-1", 20, 5000, array("created_at" => strtotime(day(1))));
	', 'run()', 'entered yesterday, late for weeks: the panel alone');
}

// Without the columns no line is read, and the invoices go on.
function test_erp_overdue_lines_wait_for_their_columns()
{
	erp_overdue_lines_test_is(array(array('customer7@example.test: INV-1', 'shop@example.test: INV-1'), array(), null, array()), '
		$missing = array("customer_notified_at");
		$line = line(7, "A-1", 20, 100000);
		invoice(1, 7, 10, 25000);
	', 'run(), run(1), erp_overdue_line(7, $line), $texts', 'invoices as before, nothing noted');
}

function test_erp_overdue_line_is_put_off_and_resumes()
{
	erp_overdue_lines_test_is(array(
		array(true, false, false, false, false),
		array('snoozed', 'pending'),
		array('covered', 0),
	), '
		running();
		$line = line(7, "A-1", 20, 5000);
		$owed = line(7, "A-2", 20, 5000, array("direction" => "credit"));
		$done = array(erp_overdue_line_snooze(7, $line, day(-5))["success"], erp_overdue_line_snooze(8, $line, day(-5))["success"], erp_overdue_line_snooze(7, $line, day(0))["success"],
			erp_overdue_line_snooze(7, $line, day(-400))["success"], erp_overdue_line_snooze(7, $owed, day(-5))["success"]);
		$pdo->exec("DELETE FROM erp_account_transactions WHERE id = " . $owed);
		$phases = array(erp_overdue_invoice_state(erp_overdue_line(7, $line))["phase"]);
		erp_overdue_line_snooze(7, $line, "");
		$phases[] = erp_overdue_invoice_state(erp_overdue_line(7, $line))["phase"];
		pay(7, 0, 9000);
		$state = erp_overdue_invoice_state(erp_overdue_line(7, $line));
	', '$done, $phases, array($state["phase"], $state["notified_at"])', 'its own line, a later day, within a year, owed by the customer');
}

// The panel's mail links a line to its account, the customer's names it and
// its due date.
function test_erp_overdue_lines_in_the_mails()
{
	erp_overdue_lines_test_is(array(true, true, true, false), '
		running();
		line(7, "A-1", 10, 100000);
		erp_overdue_send(array("customers" => array(), "recipients" => array(), "email" => null), time());
	', 'strpos($mails[0]["body"], erp_document_date(day(10))) !== false, strpos($mails[1]["body"], "/edit_erp_account.php?id=7") !== false,
		strpos($mails[1]["body"], "erp_aging.php?direction=sales") !== false, strpos($mails[1]["body"], "edit_erp_invoice.php?id=0")', 'number, day and link');
}

// A due date moved ahead is reminded of afresh, whoever moves it.
function test_erp_overdue_lines_start_again_with_a_later_due_date()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/erp_opening_change.php');

	pg_assert_contains("\$new['due_date'] > (string) \$entry['opening_due_date']", $source, 'moved ahead');
	pg_assert_contains("implode(', ', \$set) . \$restart", $source, 'cleared with the change');
}
