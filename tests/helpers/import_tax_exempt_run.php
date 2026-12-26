<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs whole customers files through pg_import_run() and prints, as one JSON
 * object, what the report knows of the customers a file marks tax exempt.
 * Started by import_sms_consent_run.php, whose tables and stubs it uses; read
 * by tests/import_tax_exempt_test.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if ((PHP_SAPI !== 'cli') || !function_exists('pg_test_statement')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/import/write_redirect.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/address_order.php');
eval(preg_match('/^function pg_contact_heading_name\(.*?^}/ms', str_replace("\r", '', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/contacts.php')), $found) ? $found[0] : '');

foreach (array('pg_basename', 'pg_csv_separator', 'pg_csv_read_separator', 'pg_csv_row_lines') as $name) {
	foreach (glob(PG_FUNCTIONS_DIR . '/includes/fn/*.php') as $file) {
		if (!function_exists($name) && preg_match('/^function ' . $name . '\(.*?^}/ms', str_replace("\r", '', (string) file_get_contents($file)), $found)) {
			eval($found[0]);
		}
	}
}

function pg_contact_import_announce_joins($joins) { }

$pdo->$add_function('GET_LOCK', function () { return 1; }, 2);
$pdo->$add_function('RELEASE_LOCK', function () { return 1; }, 1);
$pdo->exec('DROP TABLE imports');
$pdo->exec('CREATE TABLE imports (id INTEGER PRIMARY KEY, kind, file_name, status, mapping, counts, report, cursor, user_id INTEGER, created_at, started_at, finished_at)');
$pdo->exec('CREATE TABLE audit_log (id INTEGER PRIMARY KEY, created_at INTEGER, action, entity_type, entity_id INTEGER, after_json)');

$out = array();

// The ids are this process's own, so that two runs never share a kept file.
$first = 700000000 + getmypid() * 100;

// Uploads the rows as import $number and leaves it started.
$upload = function ($number, $rows, $header = '') use ($first) {
	$id = $first + $number;
	db("INSERT INTO imports VALUES (" . $id . ", 'shopify', 'customers.csv', 'dry_run', '', '', '', '', 1, 1000, 0, 0)");
	file_put_contents(pg_import_source_path($id, 'customers.csv'), (($header !== '') ? $header : 'Customer ID,First Name,Last Name,Email,Default Address Company,Phone,Tax Exempt') . "\n" . implode("\n", $rows) . "\n");
	register_shutdown_function(function () use ($id) {
		@unlink(pg_import_source_path($id, 'customers.csv'));
		@unlink(pg_import_cursor_path($id));
	});

	return $id;
};

$run = function ($id) {
	pg_import_start($id, array());
	pg_import_run($id, 30);

	return pg_import_get($id);
};

// Who a finished import names, and the three figures beside them.
$named = function ($id, $limit = 0) {
	$list = pg_import_tax_exempt_contacts(pg_import_get($id), $limit);

	return array(
		'names'      => array_map('pg_import_tax_exempt_name', $list['contacts']),
		'total'      => (int) $list['total'],
		'gone'       => (int) $list['gone'],
		'no_contact' => (int) $list['no_contact'],
	);
};

// ---- One file with every kind of row ----
db("INSERT INTO contacts (id, first_name, last_name, email_address) VALUES (50, 'On', 'File', 'onfile@x.test')");

$rows = array(
	"'1,Yes,Lower,a@x.test,,,yes",
	"'2,No,Lower,b@x.test,,,no",
	"'3,Empty,Cell,c@x.test,,,",
	"'4,TRUE,Upper,d@x.test,,,TRUE",
	"'5,Other,Name,ONFILE@x.test,,,Yes",
	"'6,,,,,+15550000001,yes",
	"'7,Only,Name,,,,yes",
	"'8,,,,Springfield School,,yes",
	"'9,Same,Address,a@x.test,,,yes",
	"'10,,,shop@x.test,Reseller Ltd,,yes",
);
$one = $upload(1, $rows);
$dry = pg_import_dry_run($one, 20);
$out['dry'] = array('count' => (int) $dry['tax_exempt'], 'details' => array($dry['lines'][0]['detail'], $dry['lines'][1]['detail'], $dry['lines'][5]['detail']), 'title' => $dry['lines'][5]['title']);
$import = $run($one);
$out['first'] = $named($one);
$out['first_two'] = $named($one, 2);
$out['lines'] = array_map(function ($line) { return array($line['title'], $line['reason']); }, $import['report']['lines']);
$out['kept'] = json_encode($import['report']['tax_exempt'] ?? null);
$out['contact_columns'] = array_keys(db_item("SELECT * FROM contacts WHERE email_address = 'a@x.test'"));

// ---- The same file again, and a file cut off ----
$again = $upload(2, $rows);
$run($again);
$out['again'] = $named($again);

$cut = $upload(3, array("'31,Cut,One,cut1@x.test,,,yes", "'32,Cut,Two,,,,yes", "'33,Cut,Three,cut3@x.test,,,yes"));
pg_import_start($cut, array());
$state = array('cursor' => pg_import_shopify_open(pg_import_source_path($cut, 'customers.csv')), 'position' => 0, 'counts' => array(), 'report' => array('lines' => array(), 'more' => 0));
$item = pg_import_shopify_next($state['cursor']);
$state['position'] = 1;
$state['report'] = pg_import_report_tax_exempt($state['report'], pg_import_write(pg_import_get($cut), array($cut), $item)['tax_exempt']);
pg_import_cursor_write($cut, $state);
// The second row was written and its place was not.
$cursor = $state['cursor'];
pg_import_write(pg_import_get($cut), array($cut), pg_import_shopify_next($cursor));
pg_import_run($cut, 30);
$out['cut'] = $named($cut);

// ---- Rows without an id or an address, in two files ----
$bare = 'First Name,Last Name,Email,Tax Exempt';
$run($upload(4, array('Line,Two,,yes'), $bare));
$other = $upload(5, array('Somebody,Else,,yes'), $bare);
$run($other);
$out['other_line'] = $named($other);

// ---- Deleted, and merged into another contact ----
db("DELETE FROM contacts WHERE email_address = 'd@x.test'");
$school = (int) db_value("SELECT id FROM contacts WHERE email_address = 'shop@x.test'");
db("INSERT INTO contacts (id, first_name, last_name, email_address) VALUES (900, 'Stays', 'After', 'stays@x.test')");
db("DELETE FROM contacts WHERE id = '" . $school . "'");
db("INSERT INTO audit_log (created_at, action, entity_type, entity_id, after_json) VALUES (" . (time() + 5) . ", 'merge', 'contact', 900, '{\"merged_ids\":\"12345," . $school . "\"}')");
$out['later'] = $named($one);

// ---- What a cell says ----
foreach (array('yes', 'YES', ' Yes ', 'true', 'TRUE', '1', 'DOĞRU', 'WAHR', 'no', 'No', 'false', 'FALSE', '0', '', 'YANLIŞ', 'maybe') as $cell) {
	$out['cells'][] = array($cell, pg_import_shopify_customer(array('email' => 'z@x.test', 'tax exempt' => $cell), 2)['data']['tax_exempt']);
}

$out['no_column'] = pg_import_shopify_customer(array('email' => 'z@x.test'), 2)['data']['tax_exempt'];

// ---- Four thousand of them, a spreadsheet's file with semicolons ----
$many = array();

for ($i = 1; $i <= 4000; $i++) {
	$many[] = "'9" . $i . ';Many;No' . $i . ';many' . $i . '@x.test;;;TRUE';
}

$pdo->beginTransaction();
$big = $upload(6, $many, "\xEF\xBB\xBFCustomer ID;First Name;Last Name;Email;Default Address Company;Phone;Tax Exempt");
pg_import_start($big, array());

while (pg_import_run($big, 30)['status'] === 'running') {
	continue;
}

$out['many'] = $named($big, 50);
$out['many_all'] = count($named($big)['names']);
$pdo->commit();

echo json_encode($out);
