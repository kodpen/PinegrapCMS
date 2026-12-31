<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * My Invoices: how many documents the customer has
 * (erp_storefront_document_count(), includes/erp/storefront.php) and the
 * sentence that says so when the list holds only the newest of them. The
 * counting runs in a PHP process of its own over an in-memory SQLite table.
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

require_once(PG_FUNCTIONS_DIR . '/includes/erp/storefront.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_account.php');

// For each number of documents: the rows listed at most $limit, the count, and
// how many questions the count asked; null when PHP cannot be started again or
// has no SQLite. Every account also holds documents that are never listed.
function erp_my_invoices_count_test_run($sizes, $limit)
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '') || !extension_loaded('pdo_sqlite')) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgerpcount');

	if ($file === false) {
		return null;
	}

	$script = <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('PG_ERP_ENTRY', true);

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec("CREATE TABLE erp_invoices (id INTEGER PRIMARY KEY, account_id INTEGER, direction TEXT, doc_type TEXT, status TEXT, full_number TEXT, issue_date TEXT, due_date TEXT, currency TEXT, grand_total INTEGER, grand_total_base INTEGER, paid_total INTEGER, order_id INTEGER)");
$pdo->exec("CREATE TABLE orders (id INTEGER, order_number TEXT)");
$add = $pdo->prepare("INSERT INTO erp_invoices (account_id, direction, doc_type, status, full_number, issue_date, due_date, currency, grand_total, grand_total_base, paid_total, order_id) VALUES (?, ?, ?, ?, ?, '2026-01-01', '2026-01-31', ?, 1000, 1000, 1000, 0)");
$questions = 0;

function db_items($sql) { return $GLOBALS['pdo']->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_value($sql) { $GLOBALS['questions']++; return $GLOBALS['pdo']->query($sql)->fetchColumn(); }
function erp_aging_invoices() { return array(); }
function erp_aging_as_of($day) { return $day; }
// No opening balance is kept in lines here.
function pg_schema_has($table, $column = null) { return false; }
function erp_aging_due_sql($alias) { return $alias . '.due_date'; }
function erp_overdue_orders() { return array(); }
function erp_overdue_unpaid_documents() { return array(); }

require $pg_dir . '/includes/erp/invoice_orders.php';
require $pg_dir . '/includes/erp/storefront.php';

$out = array();
foreach ($sizes as $index => $size) {
	$account = $index + 1;
	for ($i = 0; $i < $size; $i++) {
		$add->execute(array($account, 'sales', ($i % 5 === 4) ? 'return' : 'invoice', 'issued', 'INV-' . $i, ($i % 2) ? 'EUR' : 'TRY'));
	}
	$add->execute(array($account, 'sales', 'invoice', 'draft', '', 'TRY'));
	$add->execute(array($account, 'sales', 'invoice', 'cancelled', 'INV-X', 'TRY'));
	$add->execute(array($account, 'sales', 'quote', 'issued', 'QUO-1', 'TRY'));
	$add->execute(array($account, 'purchase', 'invoice', 'issued', 'PUR-1', 'TRY'));
	$listed = count(erp_storefront_documents($account, $limit));
	$questions = 0;
	$out[] = array($listed, erp_storefront_document_count($account, $listed, $limit), $questions);
}
echo json_encode($out);
PHP;

	file_put_contents($file, '<?php' . "\n"
		. '$pg_dir = ' . var_export(PG_FUNCTIONS_DIR, true) . ";\n"
		. '$sizes = ' . var_export($sizes, true) . ";\n"
		. '$limit = ' . var_export($limit, true) . ";\n"
		. $script . "\n");

	$lines = array();
	$code = 1;
	@exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=stderr -d error_reporting=-1 ' . escapeshellarg($file) . ' 2>&1', $lines, $code);
	@unlink($file);

	$result = json_decode(implode("\n", $lines), true);

	return (($code === 0) && is_array($result)) ? $result : implode("\n", $lines);
}

// None, one, one short of the list's length, exactly it, one more and many, in
// two currencies: the count is every document, and it is asked for only when
// the list is full.
function test_erp_my_invoices_count_is_every_document()
{
	$run = erp_my_invoices_count_test_run(array(0, 1, 49, 50, 51, 180), 50);

	if ($run === null) {
		pg_assert_true(true, 'PHP cannot be started again here');
		return;
	}

	pg_assert_same(array(
		array(0, 0, 0),
		array(1, 1, 0),
		array(49, 49, 0),
		array(50, 50, 1),
		array(50, 51, 1),
		array(50, 180, 1),
	), $run);
}

// The sentence is there only when something is left out.
function test_erp_my_invoices_count_note()
{
	pg_assert_same('', erp_storefront_documents_note(0, 0));
	pg_assert_same('', erp_storefront_documents_note(1, 1));
	pg_assert_same('', erp_storefront_documents_note(50, 50));
	pg_assert_same(lang(array('string' => 'Showing the newest {var:1} of {var:2} documents.', 'vars' => array(50, 51))), erp_storefront_documents_note(50, 51));
	pg_assert_contains('180', erp_storefront_documents_note(50, 180));
}

// A widget saved before the token gets the sentence right above its documents,
// under the held money note; one that has it is left alone.
function test_erp_my_invoices_count_note_in_a_saved_widget()
{
	$list = array('type' => 'semantic', 'props' => array('_bindings' => array('eo_visible_if' => 'has_documents')), 'children' => array(array('type' => 'loop_area', 'props' => array(), 'children' => array())));
	$head = array('type' => 'content', 'props' => array('text' => 'My Invoices'), 'children' => array());
	$tree = array('type' => 'root', 'children' => array(array('type' => 'container', 'props' => array(), 'children' => array($head, $list))));

	$noted = _pg_acct_invoices_more_note(_pg_acct_invoices_held_note($tree));
	$kids = $noted['children'][0]['children'];
	pg_assert_same(4, count($kids));
	pg_assert_same('__held_money', $kids[1]['props']['_bindings']['text']);
	pg_assert_same(array('text' => '__documents_note', 'eo_visible_if' => 'has_more_documents'), $kids[2]['props']['_bindings']);
	pg_assert_same($list, $kids[3], 'the documents as they were');
	pg_assert_same($noted, _pg_acct_invoices_more_note($noted), 'a tree that has it');
}

// The widget and its twin in the editor name the same token and flag.
function test_erp_my_invoices_count_twins()
{
	$php = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets_account.php');
	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');

	pg_assert_false(strpos($php, "'__document_count' => (string)count(\$documents)") !== false, 'not the rows it read');
	pg_assert_contains("'has_more_documents'", $php);
	pg_assert_contains("['has_more_documents',", $js);
	pg_assert_contains("['__documents_note',", $js);
	pg_assert_contains("_bindings: { text: '__documents_note', eo_visible_if: 'has_more_documents' }", $js);
}
