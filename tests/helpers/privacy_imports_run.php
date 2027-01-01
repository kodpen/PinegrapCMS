<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Imports the customers file of each shop, does what an erasure of one of
 * its people does to the imports, and imports the same file again, through
 * pg_import_run(). Prints one JSON object. Started by
 * import_sms_consent_run.php, whose tables and stubs it uses; read by
 * tests/privacy_imports_test.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if ((PHP_SAPI !== 'cli') || !function_exists('pg_test_statement')) {
	exit;
}

define('ENCRYPTION_KEY', 'a key of the test');
require_once(PG_FUNCTIONS_DIR . '/includes/import/write_redirect.php');
require_once(PG_FUNCTIONS_DIR . '/includes/import/squarespace.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/address_order.php');

foreach (array('pg_basename', 'pg_csv_separator', 'pg_csv_read_separator', 'pg_csv_row_lines', 'pg_csv_row_blank', 'pg_contact_heading_name', '_pg_privacy_export_in', '_pg_privacy_export_ids') as $name) {
	foreach (glob(PG_FUNCTIONS_DIR . '/includes/fn/*.php') as $file) {
		if (!function_exists($name) && preg_match('/^function ' . $name . '\(.*?^}/ms', str_replace("\r", '', (string) file_get_contents($file)), $found)) {
			eval($found[0]);
		}
	}
}

function pg_contact_import_announce_joins($joins) { }

eval('?>' . preg_replace('/^\s*require_once\(PG_FUNCTIONS_DIR \. \'\/includes\/fn\/(?:importers|privacy_imports)\.php\'\);$/m', '', str_replace("\r", '', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/privacy_waiting_imports.php'))));

$pdo->$add_function('GET_LOCK', function () { return 1; }, 2);
$pdo->$add_function('RELEASE_LOCK', function () { return 1; }, 1);
$pdo->exec('CREATE TABLE user (user_id INTEGER PRIMARY KEY)');
$pdo->exec('DROP TABLE imports');
$pdo->exec('CREATE TABLE imports (id INTEGER PRIMARY KEY, kind, file_name, status, mapping, counts, report, cursor, user_id INTEGER, created_at, started_at, finished_at)');
$pdo->exec('CREATE UNIQUE INDEX idx_source ON import_items (import_id, kind, source_key)');

$out = array('secret' => pg_import_erased_key('wix:email:ada@x.test', 'another'));

// The ids are this process's own, so that two runs never share a kept file.
$first = 800000000 + getmypid() * 100;
$number = 0;

$upload = function ($shop, $status, $text) use ($first, &$number) {
	$id = $first + (++$number);
	db("INSERT INTO imports VALUES (" . $id . ", '" . $shop . "', 'customers.csv', '" . $status . "', '', '', '', '', 1, 1000, 1000, 1000)");
	file_put_contents(pg_import_source_path($id, 'customers.csv'), $text);
	register_shutdown_function(function () use ($id) {
		@unlink(pg_import_source_path($id, 'customers.csv'));
		@unlink(pg_import_cursor_path($id));
		@unlink(pg_import_mark_path($id));
	});

	return $id;
};

$has_file = function ($id) {
	clearstatcache();

	return is_file(pg_import_source_path($id, 'customers.csv'));
};

$run = function ($id, $shop, $text) {
	$mapping = array();

	if ($shop === 'wix') {
		foreach (array_filter(pg_import_wix_contact_guess(str_getcsv(strtok($text, "\n"), ',', '"', '\\')), 'strlen') as $part => $column) {
			$mapping['contact_' . $part] = $column;
		}
	}

	pg_import_start($id, $mapping);
	pg_import_run($id, 30);

	return pg_import_get($id);
};

$people = function () {
	return db_values('SELECT email_address FROM contacts ORDER BY email_address');
};

// Cells without a comma: the statements of this test's database.
$files = array(
	'shopify'     => "Customer ID,First Name,Last Name,Email,Accepts Email Marketing,Tax Exempt\n'7001,Ayşe,Demir,ayse@example.com,no,yes\n'7002,John,Smith,john@example.com,yes,no\n",
	'squarespace' => "Account,First Name,Last Name,Email,Total Orders,Total Spent,Average Order Value,Date of Last Order,Customer Since,\"Last used Shipping Name, Address, and Phone Number\",\"Last used Billing Name, Address, and Phone Number\",Tags\n"
		. "Yes,Ayşe,Demir,AYSE@example.com,2,120.00,60.00,,,,,\nNo,John,Smith,john@example.com,0,0.00,0.00,,,,,\n",
	'wix'         => "First Name,Last Name,Email 1,Email subscriber status\nAyşe,Demir,AYSE@example.com,Unsubscribed\nJohn,Smith,john@example.com,Subscribed\n",
);

foreach ($files as $shop => $text) {
	$pdo->exec('DELETE FROM import_items');
	$pdo->exec('DELETE FROM imports');
	$pdo->exec('DELETE FROM contacts');
	$pdo->exec('DELETE FROM consent_log');

	$seen = array();
	$one = $upload($shop, 'dry_run', $text);
	$run($one, $shop, $text);
	$seen['first'] = $people();

	// Files beside it: another finished import that has nothing of the
	// person, one whose file names a longer address, one that waits, one
	// that runs.
	$other = $upload($shop, 'done', "a,b\nbob@example.com,xayse@example.com,ayse@example.com.tr\n");
	$waits = $upload($shop, 'dry_run', $text);
	$runs = $upload($shop, 'running', $text);
	file_put_contents(pg_import_cursor_path($one), '{}');

	$contact = (int) db_value("SELECT id FROM contacts WHERE email_address = 'ayse@example.com'");
	$scope = array('contact_ids' => array($contact), 'user_ids' => array(), 'plain_emails' => array('ayse@example.com'), 'import_report_ids' => array());
	$scope = pg_privacy_import_scope($scope);
	$name = array($one => 'one', $other => 'other', $waits => 'waits', $runs => 'runs');
	$named = function ($ids) use ($name) {
		return array_map(function ($id) use ($name) { return $name[$id]; }, $ids);
	};
	$seen['scope'] = array('items' => count($scope['import_item_ids']), 'files' => $named($scope['import_file_ids']), 'waits' => $named($scope['import_waiting_ids']), 'runs' => $named($scope['import_running_ids']));
	$seen['counted'] = pg_privacy_import_files_delete($scope['import_file_ids'], false);
	$seen['before'] = $has_file($one);
	pg_privacy_import_files_delete(array($one, $waits, $runs), true);
	_pg_privacy_erase_apply_import_items('', array(), $scope, '');
	// Finished later: the rows of the first run come again.
	_pg_privacy_erase_apply_import_items('', array(), $scope, '');
	$seen['files'] = array('one' => $has_file($one), 'place' => is_file(pg_import_cursor_path($one)), 'other' => $has_file($other), 'waits' => $has_file($waits), 'runs' => $has_file($runs));
	db("DELETE FROM contacts WHERE id = '" . $contact . "'");
	$pdo->exec('DELETE FROM consent_log');
	$seen['keys'] = db_values("SELECT source_key FROM import_items WHERE import_id = '" . $one . "' ORDER BY id");
	$seen['again_scope'] = count(pg_privacy_import_scope($scope)['import_item_ids']);
	$pdo->exec('DELETE FROM imports WHERE id IN (' . $waits . ', ' . $runs . ')');

	// The same file once more: checked, then imported.
	$two = $upload($shop, 'dry_run', $text);
	pg_import_dry_run($two, 20);
	$seen['checked'] = pg_import_get($two)['report'];
	$import = $run($two, $shop, $text);
	$seen['second'] = array('people' => $people(), 'counts' => $import['counts'], 'report' => $import['report'], 'consents' => (int) db_value('SELECT COUNT(*) FROM consent_log'));

	// Once the rows of both imports are swept nothing tells who it was, and
	// the person is new to the site.
	$seen['others'] = (int) db_value('SELECT COUNT(*) FROM import_items WHERE import_id NOT IN (' . $one . ', ' . $two . ')');

	foreach (array($one, $two) as $id) {
		db(str_replace(' LIMIT 5000', '', pg_import_sweep_sql($id)));
	}

	$seen['swept'] = (int) db_value('SELECT COUNT(*) FROM import_items');
	$run($upload($shop, 'dry_run', $text), $shop, $text);
	$seen['third'] = $people();

	// An erasure while one import waits to be started, one was stopped after
	// its first lines and one has read the whole file but not ended.
	$pdo->exec('DELETE FROM import_items');
	$pdo->exec('DELETE FROM imports');
	$pdo->exec('DELETE FROM contacts');
	$pdo->exec('DELETE FROM consent_log');
	db("INSERT INTO contacts (email_address) VALUES ('ayse@example.com')");
	$paused = $upload($shop, 'running', $text);
	pg_import_dry_run($paused, 30);
	$mapping = array();

	foreach (($shop === 'wix') ? array_filter(pg_import_wix_contact_guess(str_getcsv(strtok($text, "\n"), ',', '"', '\\')), 'strlen') : array() as $part => $column) {
		$mapping['contact_' . $part] = $column;
	}

	pg_import_start($paused, $mapping);
	$cursor = (array) call_user_func('pg_import_' . $shop . '_open', pg_import_source_path($paused, 'customers.csv'));
	$item = call_user_func_array('pg_import_' . $shop . '_next', array(&$cursor));
	$answer = pg_import_write(pg_import_get($paused), array($paused), $item);
	$report = pg_import_report_add(array('lines' => array(), 'more' => 0), $answer['result'], $item, $answer['reason']);
	pg_import_cursor_write($paused, array('cursor' => $cursor, 'position' => 1, 'counts' => pg_import_counts_empty(), 'report' => $report, 'of' => array(0 => pg_import_item_digests($item))));
	$seen['named'] = $report['lines'][0]['title'];
	$waiting = $upload($shop, 'dry_run', $text);
	$ended = $upload($shop, 'done', $text);
	$marked = pg_privacy_imports_mark(array('AYSE@example.com'));
	$seen['marked'] = array();

	foreach ($marked as $path => $digests) {
		if (strncmp(basename($path), 'import_', 7) === 0) {
			$seen['marked'][] = basename($path);
		} else {
			// A file that waits on the machine the tests run on.
			pg_import_marks_take($path, $digests);
		}
	}

	$seen['names'] = array(basename(pg_import_mark_path($paused)), basename(pg_import_mark_path($waiting)));
	$pdo->exec('DELETE FROM contacts');

	while (pg_import_run($paused, 30)['status'] === 'running');

	$seen['paused'] = array('people' => $people(), 'report' => pg_import_get($paused)['report']);
	$pdo->exec('DELETE FROM contacts');
	$pdo->exec('DELETE FROM consent_log');
	$pdo->exec('DELETE FROM import_items');
	pg_import_dry_run($waiting, 30);
	$seen['waiting_check'] = pg_import_get($waiting)['report'];
	pg_import_start($waiting, $mapping);
	pg_import_run($waiting, 30);
	$seen['waiting'] = array('people' => $people(), 'report' => pg_import_get($waiting)['report'], 'consents' => db_value("SELECT COUNT(*) FROM consent_log WHERE status = 'refused'"), 'mark' => (string) file_get_contents(pg_import_mark_path($waiting)));
	$pdo->exec('DELETE FROM imports WHERE id = ' . $waiting);
	db("INSERT INTO imports VALUES (" . $waiting . ", '" . $shop . "', 'customers.csv', 'dry_run', '', '', '', '', 1, 1000, 1000, 0)");
	pg_import_discard($waiting);
	clearstatcache();
	$seen['mark_after_discard'] = is_file(pg_import_mark_path($waiting));
	db("INSERT INTO imports VALUES (" . $one . ", '" . $shop . "', 'customers.csv', 'done', '', '', '', '', 1, 1000, 1000, 1000)");
	$out[$shop] = $seen;
}

// Rows known by their line, their author's login and their address.
$pdo->exec('DELETE FROM import_items');
$pdo->exec("INSERT INTO import_items VALUES (1, " . $one . ", 'contact', 5, 'wix:line:3'), (2, " . $one . ", 'user', 6, 'http://old.test:author:ayse'), (3, " . $one . ", 'contact', 9, 'wix:email:ayse@example.com'), (4, " . $one . ", 'contact', 7, 'wix:email:other@example.com')");
db("UPDATE imports SET status = 'done', finished_at = " . time() . " WHERE id = '" . $one . "'");
$scope = pg_privacy_import_scope(array('contact_ids' => array(5), 'user_ids' => array(6), 'plain_emails' => array('ayse@example.com')));
_pg_privacy_erase_apply_import_items('', array(), $scope, '');
$out['rows'] = db_items('SELECT id, import_id, source_key FROM import_items ORDER BY id');
$out['author'] = pg_import_item_erased(array($one), array('kind' => 'user', 'source_key' => 'http://old.test:author:ayse'));

// An author of an import older than 30 days and of a younger one.
$pdo->exec('DELETE FROM import_items');
db("UPDATE imports SET finished_at = 1000 WHERE id = '" . $one . "'");
db("INSERT INTO imports VALUES (" . ($first + 90) . ", 'wordpress', 'new.xml', 'done', '', '', '', '', 1, 1000, 1000, " . time() . ")");
$pdo->exec("INSERT INTO import_items VALUES (1, " . $one . ", 'user', 6, 'http://old.test:author:ayse'), (2, " . ($first + 90) . ", 'user', 6, 'http://new.test:author:ayse'), (3, " . $one . ", 'contact', 5, 'wix:line:3'), (4, " . $one . ", 'user', 8, 'http://old.test:author:john')");
_pg_privacy_erase_apply_import_items('', array(), pg_privacy_import_scope(array('contact_ids' => array(5), 'user_ids' => array(6), 'plain_emails' => array())), '');
$out['old_author'] = array_map(function ($key) { return substr($key, 0, 7); }, array_column(db_items('SELECT id, source_key FROM import_items ORDER BY id'), 'source_key', 'id'));

echo json_encode($out);
