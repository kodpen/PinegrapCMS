<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for who opens the list of hours of an invoice and what they get
 * (includes/erp/hours_list.php): the copy kept is the invoice's paper, and
 * nothing written in the channel afterwards reaches it. Run in a PHP process
 * of its own on an SQLite database.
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

/**
 * Invoice 1 is a draft of ninety minutes (entry 1) with a list attached. The
 * person of the tests writes in the ERP and is not in the channel. $body
 * fills $out.
 */
function pg_test_hours_opened_run($body)
{
	$script = <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('PG_ERP_ENTRY', true);
define('WORKSPACE_ENABLED', true);
define('PG_TEST_RUNNER', true);
define('FILE_DIRECTORY_PATH', sys_get_temp_dir() . '/pghours' . bin2hex(random_bytes(6)));
mkdir(FILE_DIRECTORY_PATH);
require $pg_dir . '/../tests/helpers/sqlite.php';

$GLOBALS['pdo'] = pg_test_sqlite();
$GLOBALS['drawn'] = 0;

function db($sql) { return $GLOBALS['pdo']->query($sql); }
function db_items($sql) { return db($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : ''; }
function db_value($sql) { $row = db_item($sql); return $row ? reset($row) : ''; }
function escape($text) { return str_replace("'", "''", (string) $text); }
function e($text) { return escape($text); }
function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'); }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function log_activity() {}
function get_token_field() { return ''; }
function waf_table_has_column() { return true; }
function pg_currency_minor_step() { return 1; }
function pg_round_to_step($amount, $step) { return (int) (round($amount / $step) * $step); }
function pg_photo_location_clean_file() { return true; }
function pg_file_cache_forget() {}
function pg_file_storage() { return ''; }
function pg_file_local_copy($id) { $path = FILE_DIRECTORY_PATH . '/' . db_value("SELECT name FROM files WHERE id = '" . (int) $id . "'"); return is_file($path) ? $path : ''; }
function erp_invoice_lines_have_source() { return true; }
function erp_invoice_public_number($id) { return (string) $id; }
function erp_invoice_template() { return ''; }
function erp_mail_invoice($id) { return db_item("SELECT id, direction, currency FROM erp_invoices WHERE id = '" . (int) $id . "'"); }
function erp_mail_invoice_lang($invoice, $build) { return $build(); }
function erp_invoice_document_data() { return array('label' => array()); }
function erp_template_is_built_in() { return true; }
function erp_template_render($template, $view) { return json_encode($view['rows']); }
function erp_document_date($day) { return (string) $day; }
function erp_invoice_pdf($html) { $GLOBALS['drawn']++; return $html; }
// Loaded by the module; the person here is in no channel.
function ws_channel($id) { return array('id' => $id); }
function ws_viewer($user) { return $user; }
function ws_can_read_channel($viewer) { return !empty($viewer['in_channel']); }

require $pg_dir . '/includes/erp/source_line.php';
require $pg_dir . '/includes/erp/archive.php';

// The two of money.php the list counts with, without what the file loads.
function erp_line_total($price, $quantity) { return (int) round($price * $quantity); }
function erp_allocate($amount, $weights) { return array_map(function ($weight) use ($amount, $weights) { return (int) round($amount * $weight / array_sum($weights)); }, $weights); }
function erp_money_out_currency($amount) { return (string) $amount; }

// The channel's reader is asked through the functions above, so the module
// itself is not loaded.
$source = file_get_contents($pg_dir . '/includes/erp/hours_list.php');
eval('?>' . str_replace("require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');", '', $source));

db("CREATE TABLE files (id INTEGER PRIMARY KEY, name, folder, type, size, user, timestamp, description, design, attachment, optimized, erp_doc_type, erp_doc_id INTEGER)");
db("CREATE TABLE erp_invoices (id INTEGER, full_number, status, direction, doc_type, currency, subtotal, discount_total, tax_total, withholding_total, grand_total)");
db("CREATE TABLE erp_invoice_items (id INTEGER, invoice_id INTEGER, line_no INTEGER, source_line, quantity, unit_code, unit_price, line_total, discount_amount)");
db("CREATE TABLE ws_task_time (id INTEGER PRIMARY KEY, task_id INTEGER, user_id INTEGER, minutes INTEGER, worked_on, note, invoice_id INTEGER)");
db("CREATE TABLE ws_tasks (id INTEGER, channel_id INTEGER)");
db("INSERT INTO ws_tasks VALUES (5, 2)");
db("INSERT INTO erp_invoices VALUES (1, '', 'draft', 'sales', 'invoice', '', 36000, 0, 0, 0, 36000)");
db("INSERT INTO erp_invoice_items VALUES (1, 1, 1, 'task5', '1.5', 'HUR', 24000, 36000, 0)");
db("INSERT INTO ws_task_time VALUES (1, 5, 7, 90, '2026-12-01', 'Claim drafted', 1)");

$member = array('id' => 7, 'role' => 3, 'in_channel' => true);
$outsider = array('id' => 9, 'role' => 3);
$invoice = function () { return db_item('SELECT * FROM erp_invoices WHERE id = 1'); };
$text = function ($opened) { return ($opened['file'] !== null) ? file_get_contents($opened['file']['path']) : ''; };
$choice = array('on' => true, 'names' => false, 'rates' => true);
$out = array('chosen' => erp_hours_list_choose($member, $invoice(), $choice));
PHP;

	$run = pg_test_php_run($script . "\n" . $body . "\n"
		. "array_map('unlink', glob(FILE_DIRECTORY_PATH . '/*'));\nrmdir(FILE_DIRECTORY_PATH);\necho json_encode(\$out);");

	if ($run !== null) {
		pg_assert_same('', $run['error'] ?? '');
		pg_assert_same('', $run['chosen']);
	}

	return $run;
}

// An hour and a note written in the channel after the attaching, then the
// invoice issued by somebody who is not in the channel.
function test_erp_hours_list_later_hours_stay_out_of_the_copy()
{
	$out = pg_test_hours_opened_run(<<<'PHP'
$out['draft'] = $text(erp_hours_list_open($outsider, $invoice()));
$out['to_customer'] = erp_hours_list_file(1)['file'];
db("INSERT INTO ws_task_time VALUES (2, 5, 7, 45, '2026-12-02', 'Written later', 0)");
$out['draft_later'] = $text(erp_hours_list_open($outsider, $invoice()));
$out['drawn_before_issue'] = $GLOBALS['drawn'];
db("UPDATE erp_invoices SET status = 'open', full_number = 'LAW1'");
$out['sealed'] = erp_hours_list_seal(1);
$out['drawn_at_issue'] = $GLOBALS['drawn'];
$out['issued'] = $text(erp_hours_list_open($outsider, $invoice()));
$out['by_member'] = $text(erp_hours_list_open($member, $invoice()));
$out['mailed'] = file_get_contents(erp_hours_list_file(1)['file']['path']);
$out['drawn'] = $GLOBALS['drawn'];
PHP
	);

	if ($out === null) {
		return;
	}

	pg_assert_contains('Claim drafted', $out['draft'], 'the draft\'s copy opens as it was attached');
	pg_assert_same(null, $out['to_customer'], 'and goes to no customer');
	pg_assert_same($out['draft'], $out['draft_later']);
	pg_assert_same(1, $out['drawn_before_issue'], 'opening draws nothing');
	pg_assert_same('', $out['sealed']);
	pg_assert_same(2, $out['drawn_at_issue']);
	pg_assert_contains('Claim drafted', $out['issued']);
	pg_assert_true(strpos($out['issued'], 'Written later') === false, 'time not tied to the invoice stays out');
	pg_assert_same($out['issued'], $out['by_member'], 'one paper for everybody');
	pg_assert_same($out['issued'], $out['mailed'], 'the one that is e-mailed');
	pg_assert_same(2, $out['drawn'], 'neither opening nor sending draws it anew');
}

// Drawing one from the hours, by a preview or a new choice, needs the channel.
function test_erp_hours_list_is_made_by_the_channels_people_alone()
{
	$out = pg_test_hours_opened_run(<<<'PHP'
$options = array('names' => false, 'rates' => true);
$out['preview'] = erp_hours_list_open($outsider, $invoice(), $options);
$out['renewed'] = erp_hours_list_choose($outsider, $invoice(), array('on' => true, 'names' => true, 'rates' => true));
$out['taken_off'] = erp_hours_list_choose($outsider, $invoice(), array('on' => false));
$out['kept'] = $text(erp_hours_list_open($outsider, $invoice()));
$out['by_member'] = erp_hours_list_open($member, $invoice(), $options)['html'];
$out['choice_drawn'] = $GLOBALS['drawn'];
erp_hours_list_choose($member, $invoice(), array('on' => false));
$out['none'] = erp_hours_list_open($outsider, $invoice());
PHP
	);

	if ($out === null) {
		return;
	}

	pg_assert_same('', $out['preview']['html']);
	pg_assert_same(null, $out['preview']['file']);
	pg_assert_same('The hours are seen by the people of their channel alone.', $out['preview']['error']);
	pg_assert_same('Access denied', $out['renewed']);
	pg_assert_same('Access denied', $out['taken_off']);
	pg_assert_contains('Claim drafted', $out['kept']);
	pg_assert_contains('Claim drafted', $out['by_member']);
	pg_assert_same(1, $out['choice_drawn']);
	pg_assert_same('No list of hours goes with this invoice.', $out['none']['error']);
}

function test_erp_hours_list_card_says_who_opens_it()
{
	$out = pg_test_hours_opened_run(<<<'PHP'
$card = function ($user) use ($invoice) { return erp_hours_list_card(erp_hours_list_state($user, $invoice()), $invoice()); };
$out['member'] = $card($member);
$out['outsider'] = $card($outsider);
erp_hours_list_let_go(1);
define('USER_ERP_READONLY', true);
$out['reader'] = $card($member);
PHP
	);

	if ($out === null) {
		return;
	}

	$open = 'href="get_erp_invoice_pdf.php?id=1&amp;hours=1"';
	pg_assert_contains('Whoever can open this invoice can open this list.', $out['member'], 'said where it is attached');
	pg_assert_contains($open, $out['member']);
	pg_assert_contains($open, $out['outsider']);
	pg_assert_contains('Only people who read the channel of these hours can make or replace the list.', $out['outsider']);
	pg_assert_true(strpos($out['outsider'], 'name="hours_list"') === false);
	pg_assert_true(strpos($out['outsider'], 'preview=1') === false);
	pg_assert_contains('No list of hours goes with this invoice.', $out['reader'], 'a card that offers nothing says so');
	pg_assert_true(strpos($out['reader'], 'hours=1') === false);
}

// The copy is that good because tied time stands still: the statements that
// change or delete time name the ones on no invoice.
function test_erp_hours_list_tied_time_stands_still()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/task_time.php');

	$entry = array('id' => 1, 'task_id' => 5, 'user_id' => 7, 'invoice_id' => 1, 'minutes' => 90, 'started_at' => 0, 'worked_on' => '2026-12-01', 'note' => '', 'billable' => 1);
	$manager = array('id' => 7, 'role' => 0);

	pg_assert_true(!ws_task_time_update_check($manager, $entry, array('note' => 'Another'), '2026-12-02')['ok']);
	pg_assert_true(!ws_task_time_delete_check($manager, $entry)['ok']);
	pg_assert_contains('AND invoice_id = 0', pg_test_function_source('ws_task_time_update'));
	pg_assert_contains('AND invoice_id = 0', pg_test_function_source('ws_task_time_delete'));
}

// The send window names the list among what goes along.
function test_erp_hours_list_is_named_where_the_invoice_is_sent()
{
	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_erp_invoice.php');
	$form = substr($screen, (int) strpos($screen, '<form name="mail_form"'));
	$form = substr($form, 0, (int) strpos($form, '</form>'));

	pg_assert_contains("lang('List of hours')", $form);
	pg_assert_true(strpos($screen, '$hours_list = erp_hours_list_state(') < strpos($screen, '<form name="mail_form"'));
	pg_assert_contains('erp_hours_list_open($user, $invoice', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/get_erp_invoice_pdf.php'));
}
