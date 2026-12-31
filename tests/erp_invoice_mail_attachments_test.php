<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what an ERP invoice's e-mail carries and what its rehearsal over
 * the API (POST /erp/invoices/{id}/email with X-Dry-Run) says it would carry:
 * one function decides both (erp_mail_invoice_attachments()). Run in a PHP
 * process of its own on an SQLite database, email() put aside.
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
require_once(__DIR__ . '/helpers/source_reader.php');

/**
 * Invoice 1 is a draft of ninety minutes and has no list yet. $ask(true) is
 * the API's rehearsal and $ask(false) its call; both answer status and body,
 * the call with the names email() was given as 'mailed'. $body fills $out.
 */
function pg_test_invoice_mail_files_run($body)
{
	$script = <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('PG_ERP_ENTRY', true);
define('PG_API_ENTRY', true);
define('PG_TEST_RUNNER', true);
define('ORGANIZATION_NAME', 'Shop');
define('FILE_DIRECTORY_PATH', sys_get_temp_dir() . '/pgmailfiles' . bin2hex(random_bytes(6)));
mkdir(FILE_DIRECTORY_PATH);
require $pg_dir . '/../tests/helpers/sqlite.php';

$GLOBALS['pdo'] = pg_test_sqlite();
$GLOBALS['mailed'] = null;
$GLOBALS['dry'] = false;
class db { public static $con = null; }
class pg_test_answer extends Exception { public $body; public function __construct($status, $body) { parent::__construct('', $status); $this->body = $body; } }

function db($sql) { return $GLOBALS['pdo']->query($sql); }
function db_items($sql) { return db($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : ''; }
function db_value($sql) { $row = db_item($sql); return $row ? reset($row) : ''; }
function escape($text) { return str_replace("'", "''", (string) $text); }
function e($text) { return escape($text); }
function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'); }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function pg_log_lang($text) { return lang($text); }
function log_activity() {}
function waf_table_has_column($table, $column) { return in_array($column, array_column(db_items("PRAGMA table_info('" . $table . "')"), 'name'), true); }
function pg_schema_has($table, $column) { return waf_table_has_column($table, $column); }
function pg_photo_location_clean_file() { return true; }
function pg_file_cache_forget() {}
function pg_file_storage() { return ''; }
function pg_file_local_copy($id) { $path = FILE_DIRECTORY_PATH . '/' . db_value("SELECT name FROM files WHERE id = '" . (int) $id . "'"); return is_file($path) ? $path : ''; }
function pg_privacy_shown_address($address) { return (string) $address; }
function pg_email_list_spelling($text) { return (string) $text; }
function pg_mail_failure_sentence($text) { return $text; }
function erp_pdf_letters_log() {}
function erp_pdf_letters_api_warn() {}
function erp_account_language() { return ''; }
function erp_account_country() { return 'GB'; }
function erp_outsider_lang($language, $build) { return $build(); }
function erp_reconciliation_sender() { return 'shop@example.test'; }
function erp_mail_invoice_html() { return 'The covering text'; }
function erp_invoice_lines_have_source() { return true; }
function erp_invoice_public_number($id) { return (string) $id; }
function erp_invoice_template() { return ''; }
function erp_invoice_document_data() { return array('label' => array()); }
function erp_template_is_built_in() { return true; }
function erp_template_render($template, $view) { return json_encode($view['rows']); }
function erp_document_date($day) { return (string) $day; }
function erp_invoice_html($id) { return 'invoice ' . (int) $id; }
function erp_invoice_pdf($html) { return '%PDF ' . $html; }
function email($mail) { $GLOBALS['mailed'] = $mail['attachments']; return true; }
function api_dry_run_requested() { return $GLOBALS['dry']; }
function api_dry_run_stop($would, $resource, $detail = array()) { if ($GLOBALS['dry']) { throw new pg_test_answer(200, $detail); } }
function api_fail($status, $code, $message) { throw new pg_test_answer($status, array('code' => $code, 'message' => $message)); }
function api_fail_validation($message) { api_fail(422, 'validation_failed', $message); }
function api_fail_not_found() { api_fail(404, 'not_found', ''); }
function api_ok($data) { throw new pg_test_answer(200, $data); }
function api_answer_warnings() {}
function erp_api_log() {}
function erp_api_owner() { return array('id' => 9); }

require $pg_dir . '/includes/erp/source_line.php';
require $pg_dir . '/includes/erp/invoice_orders.php';
require $pg_dir . '/includes/erp/money.php';
require $pg_dir . '/includes/erp/archive.php';
require $pg_dir . '/includes/erp/mail.php';
require $pg_dir . '/includes/erp/hours_list.php';
require $pg_dir . '/includes/erp/api_documents.php';

db("CREATE TABLE files (id INTEGER PRIMARY KEY, name, folder, type, size, user, timestamp, description, design, attachment, optimized, erp_doc_type, erp_doc_id INTEGER)");
db("CREATE TABLE erp_accounts (id INTEGER, title, email, invoice_email, invoice_mail)");
db("CREATE TABLE erp_document_mails (id INTEGER PRIMARY KEY, doc_type, doc_id, mode, status, to_address, subject, message, attachments, error, created_by, created_at, sent_at)");
db("CREATE TABLE erp_invoices (id INTEGER, order_id INTEGER, parent_invoice_id INTEGER, full_number, status, direction, doc_type, issue_date, due_date, currency, exchange_rate, subtotal, discount_total, tax_total, withholding_total, grand_total, paid_total, account_id INTEGER, account_title, edoc_provider, edoc_status, gib_number)");
db("CREATE TABLE erp_invoice_items (id INTEGER, invoice_id INTEGER, line_no INTEGER, source_line, quantity, unit_code, unit_price, line_total, discount_amount)");
db("CREATE TABLE ws_task_time (id INTEGER PRIMARY KEY, task_id INTEGER, user_id INTEGER, minutes INTEGER, worked_on, note, invoice_id INTEGER)");
db("INSERT INTO erp_accounts VALUES (3, 'Client', 'client@example.test', '', 1)");
db("INSERT INTO erp_invoices VALUES (1, 0, 0, '', 'draft', 'sales', 'invoice', '2026-12-20', '2026-12-30', '', 1, 36000, 0, 0, 0, 36000, 36000, 3, 'Client', '', '', '')");
db("INSERT INTO erp_invoice_items VALUES (1, 1, 1, 'task5', '1.5', 'HUR', 24000, 36000, 0)");
db("INSERT INTO ws_task_time VALUES (1, 5, 7, 90, '2026-12-01', 'Claim drafted', 1)");

$attach = function () { return erp_hours_list_keep(1, array('names' => false, 'rates' => false)); };
$issue = function () { db("UPDATE erp_invoices SET status = 'open', full_number = 'LAW 1'"); };
// The rows and the folder, to see that a rehearsal leaves them as they are.
$state = function () { return array(db_items('SELECT * FROM files'), db_items('SELECT * FROM erp_document_mails'), array_map('basename', glob(FILE_DIRECTORY_PATH . '/*'))); };
$ask = function ($dry) use ($state) {
	$GLOBALS['dry'] = $dry;
	$GLOBALS['mailed'] = null;
	$before = $state();
	try {
		erp_api_invoices_email(array('id' => 1));
	} catch (pg_test_answer $answer) {
		return array('status' => $answer->getCode(), 'body' => $answer->body, 'untouched' => ($before === $state()),
			'mailed' => ($GLOBALS['mailed'] === null) ? null : array_column($GLOBALS['mailed'], 'name'),
			'carried' => implode("\n", array_column((array) $GLOBALS['mailed'], 'content')));
	}
	return null;
};
$out = array();
PHP;

	// mysqli_insert_id() has no connection here: the row's id is SQLite's. The
	// covering text is not what these tests read, and the invoice is paid, so
	// nothing is looked up for it.
	$script = str_replace("require \$pg_dir . '/includes/erp/mail.php';",
		"eval('?>' . str_replace(array('mysqli_insert_id(db::\$con)', 'function erp_mail_invoice_html('), array('\$GLOBALS[\"pdo\"]->lastInsertId()', 'function pg_test_unread_html('), file_get_contents(\$pg_dir . '/includes/erp/mail.php')));", $script);

	$run = pg_test_php_run($script . "\n" . $body . "\n"
		. "array_map('unlink', glob(FILE_DIRECTORY_PATH . '/*'));\nrmdir(FILE_DIRECTORY_PATH);\necho json_encode(\$out);");

	if ($run !== null) {
		pg_assert_same('', $run['error'] ?? '');
	}

	return $run;
}

// The rehearsal and the call one after the other: the same names, in the
// order the recipient sees them, and nothing written by the rehearsal.
function pg_test_invoice_mail_files_agree($names, $run, $message)
{
	pg_assert_same(200, $run['dry']['status'], $message);
	pg_assert_same($names, $run['dry']['body']['attachments'] ?? null, $message . ': the rehearsal');
	pg_assert_same(null, $run['dry']['mailed'], $message . ': the rehearsal sends nothing');
	pg_assert_true($run['dry']['untouched'], $message . ': the rehearsal writes nothing');
	pg_assert_same(200, $run['sent']['status'], $message);
	pg_assert_same($names, $run['sent']['mailed'], $message . ': the e-mail');
	pg_assert_same($run['dry']['body'], $run['sent']['body'], $message . ': one answer');
}

function test_erp_invoice_mail_rehearsal_names_the_list_of_hours()
{
	$out = pg_test_invoice_mail_files_run(<<<'PHP'
$out['kept'] = $attach();
$issue();
$out['sealed'] = erp_hours_list_seal(1);
$out['dry'] = $ask(true);
$out['sent'] = $ask(false);
$out['row'] = db_item('SELECT status, attachments FROM erp_document_mails');
PHP
	);

	if ($out === null) {
		return;
	}

	pg_assert_same('', $out['kept'] . $out['sealed']);
	pg_test_invoice_mail_files_agree(array('LAW_1.pdf', 'LAW_1-hours.pdf'), $out, 'an invoice with a list');
	pg_assert_same(array('status' => 'sent', 'attachments' => 'LAW_1.pdf, LAW_1-hours.pdf'), $out['row']);
	pg_assert_contains('Claim drafted', $out['sent']['carried']);

	$told = json_encode($out['dry']['body']);
	pg_assert_same(array('invoice_id', 'to', 'official', 'attachments'), array_keys($out['dry']['body']));
	pg_assert_true(strpos($told, 'Claim') === false, 'no hours are told');
	pg_assert_true(strpos($told, 'erp-hours') === false, 'nor where the file is kept');
	pg_assert_true(strpos($told, '://') === false, 'nor a link');
}

function test_erp_invoice_mail_rehearsal_of_an_invoice_without_a_list()
{
	$out = pg_test_invoice_mail_files_run(<<<'PHP'
$issue();
$out['dry'] = $ask(true);
$out['sent'] = $ask(false);
PHP
	);

	if ($out !== null) {
		pg_test_invoice_mail_files_agree(array('LAW_1.pdf'), $out, 'an invoice without a list');
	}
}

// A draft is not e-mailed, with a list or without.
function test_erp_invoice_mail_rehearsal_of_a_draft_with_a_list()
{
	$out = pg_test_invoice_mail_files_run(<<<'PHP'
$out['kept'] = $attach();
$out['dry'] = $ask(true);
$out['sent'] = $ask(false);
$out['goes'] = erp_hours_list_goes(1);
PHP
	);

	if ($out === null) {
		return;
	}

	pg_assert_same('', $out['kept']);
	pg_assert_same(409, $out['dry']['status']);
	pg_assert_same($out['dry']['body'], $out['sent']['body']);
	pg_assert_same(null, $out['sent']['mailed']);
	pg_assert_same(null, $out['goes'], 'its drawing goes to nobody');
}

// Issued, but the list was not drawn for good at that moment: the e-mail
// draws it, or lets go of one that agrees with the invoice no more.
function test_erp_invoice_mail_rehearsal_of_a_list_still_to_be_drawn()
{
	$out = pg_test_invoice_mail_files_run(<<<'PHP'
$attach();
$issue();
$out['dry'] = $ask(true);
$out['sent'] = $ask(false);
PHP
	);

	if ($out !== null) {
		pg_test_invoice_mail_files_agree(array('LAW_1.pdf', 'LAW_1-hours.pdf'), $out, 'a list drawn by the e-mail');
	}

	$out = pg_test_invoice_mail_files_run(<<<'PHP'
$attach();
$issue();
db('UPDATE ws_task_time SET invoice_id = 0');
$out['dry'] = $ask(true);
$out['sent'] = $ask(false);
PHP
	);

	if ($out !== null) {
		pg_test_invoice_mail_files_agree(array('LAW_1.pdf'), $out, 'a list that agrees no more');
	}
}

// An official copy carries the official number; the list keeps the invoice's.
function test_erp_invoice_mail_rehearsal_of_an_official_copy()
{
	$out = pg_test_invoice_mail_files_run(<<<'PHP'
$attach();
$issue();
erp_hours_list_seal(1);
db("UPDATE erp_invoices SET edoc_provider = 'any', edoc_status = 'accepted', gib_number = 'GIB2026000000001'");
erp_archive_store('edoc', 1, '%PDF official', 'LAW 1');
$out['dry'] = $ask(true);
$out['sent'] = $ask(false);
PHP
	);

	if ($out !== null) {
		pg_test_invoice_mail_files_agree(array('GIB2026000000001.pdf', 'LAW_1-hours.pdf'), $out, 'an official copy');
		pg_assert_same(true, $out['dry']['body']['official']);
	}
}

// The invoice does not go without a list that cannot be read, and the
// rehearsal says so.
function test_erp_invoice_mail_rehearsal_of_a_list_that_cannot_be_read()
{
	$out = pg_test_invoice_mail_files_run(<<<'PHP'
$attach();
$issue();
erp_hours_list_seal(1);
unlink(erp_archive_file('hours', 1)['path']);
$out['dry'] = $ask(true);
$out['sent'] = $ask(false);
PHP
	);

	if ($out === null) {
		return;
	}

	pg_assert_same(503, $out['dry']['status']);
	pg_assert_same($out['dry']['body'], $out['sent']['body']);
	pg_assert_same(null, $out['sent']['mailed']);
}

// The document and the MCP tool are written from the route.
function test_erp_invoice_mail_route_says_what_goes_along()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/erp/api.php');
	$route = substr($source, (int) strpos($source, "'id' => 'erp.invoices.email'"));
	$route = substr($route, 0, (int) strpos($route, "'params'"));

	pg_assert_contains("'attachments' => 'string[]'", $route);
	pg_assert_contains('list of hours', $route);
	pg_assert_contains('detail.attachments', $route);
	pg_assert_contains("'scope' => 'erp:write'", $route);
}

// The invoice's screen names the list by the same decision.
function test_erp_invoice_mail_card_asks_the_same_question()
{
	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_erp_invoice.php');
	$form = substr($screen, (int) strpos($screen, '<form name="mail_form"'));

	pg_assert_contains('erp_hours_list_goes($invoice_id)', substr($form, 0, (int) strpos($form, '</form>')));
}
