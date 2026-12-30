<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the number a new contact gets (includes/fn/contact_number.php): a
 * new contact never takes a number used before, two contacts at once get two
 * numbers, and every contact row is inserted by pg_contact_insert().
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

if (is_file(PG_FUNCTIONS_DIR . '/includes/fn/contact_number.php')) {
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_number.php');
}

function test_contact_number_next_is_above_both()
{
	pg_assert_same(1, pg_contact_number_next(0, null), 'the first contact of an empty table');
	pg_assert_same(13, pg_contact_number_next('12', '9'), 'the kept value is higher');
	pg_assert_same(21, pg_contact_number_next('12', '20'), 'the table is higher');
	pg_assert_same(13, pg_contact_number_next(12, 12), 'both are the same');
	pg_assert_same(13, pg_contact_number_next(12, null), 'the table is empty');
}

/**
 * Runs $code over a faked database: contacts 3 and 9 exist and 12 is kept.
 * fake::$second makes a second contact start at the moment the first asks for
 * the lock: it waits there, so it is served whole before the first goes on.
 */
function pg_test_contact_number_run($code)
{
	return pg_test_php_run(<<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
class db { public static $con = null; }
class fake { public static $kept = '12'; public static $rows = array(3, 9); public static $log = array(); public static $second = false; public static $answers = array(); public static $fails = false; public static $tables = array('config_text'); public static $found = array(); public static $counter = 10; }
function lang($text) { return $text; }
function output_error($text) { throw new Exception($text); }
function pg_schema_has($table, $column = null) { return in_array($table, fake::$tables, true); }
function pg_config_text_save($name, $value) { fake::$log[] = 'keep ' . $value; fake::$kept = $value; return true; }
function db_value($sql) {
	if (strpos($sql, 'GET_LOCK') !== false) {
		if (fake::$second) { fake::$second = false; fake::$answers[] = pg_contact_insert("first_name = 'b'"); }
		fake::$log[] = 'lock';
		return '1';
	}
	if (strpos($sql, 'FROM config_text') !== false) { fake::$log[] = 'read'; return fake::$kept; }
	if (strpos($sql, 'MAX(id) FROM contacts') !== false) { return fake::$rows ? (string) max(fake::$rows) : null; }
	foreach (fake::$found as $part => $value) { if (strpos($sql, $part) !== false) { return $value; } }
	throw new Exception('unexpected: ' . $sql);
}
function fake_insert($sql, $by) {
	preg_match('/^INSERT INTO contacts SET id = (\d+), (.*)$/s', $sql, $m);
	fake::$log[] = 'insert ' . $m[1] . ' by ' . $by;
	if (fake::$fails) { return false; }
	fake::$rows[] = (int) $m[1];
	return true;
}
function db($sql) { if (!fake_insert($sql, 'db')) { output_error('Query failed.'); } return true; }
function db_q($sql, $parameters = array()) {
	if (strpos($sql, 'RELEASE_LOCK') !== false) { fake::$log[] = 'release'; return true; }
	if (strpos($sql, 'SHOW CREATE TABLE') !== false) { return false; }
	return fake_insert($sql, 'db_q ' . count($parameters));
}
require $pg_dir . '/includes/fn/contact_number.php';
PHP
		. "\n" . $code . "\necho json_encode(array('answers' => fake::\$answers, 'log' => fake::\$log, 'kept' => fake::\$kept));");
}

function test_contact_number_two_at_once()
{
	$result = pg_test_contact_number_run(<<<'PHP'
fake::$second = true;
fake::$answers[] = pg_contact_insert("first_name = 'a'");
PHP
	);

	if ($result === null) {
		return;
	}

	pg_assert_same(array(13, 14), $result['answers'] ?? $result, 'two contacts, two numbers');
	pg_assert_same(array('lock', 'read', 'keep 13', 'insert 13 by db', 'release', 'lock', 'read', 'keep 14', 'insert 14 by db', 'release'), $result['log'], 'read, kept and written under the lock');
}

// The newest contacts are deleted and the server has started again: the
// table's counter is back at the highest row plus one, the kept value is not.
function test_contact_number_after_the_counter_fell_back()
{
	$result = pg_test_contact_number_run(<<<'PHP'
fake::$answers[] = pg_contact_insert("first_name = 'a'");
fake::$rows = array(3);
fake::$answers[] = pg_contact_insert("first_name = 'b'");
fake::$rows = array();
fake::$answers[] = pg_contact_insert("first_name = 'c'");
PHP
	);

	if ($result === null) {
		return;
	}

	pg_assert_same(array(13, 14, 15), $result['answers'] ?? $result);
}

// Values with placeholders go through db_q(), which answers 0 on a failure;
// a text without them may hold a question mark and goes through db().
function test_contact_number_failed_insert_skips_the_number_and_frees_the_lock()
{
	$result = pg_test_contact_number_run(<<<'PHP'
fake::$fails = true;
fake::$answers[] = pg_contact_insert('first_name = ?, user = ?', array('a', '1'));
try { pg_contact_insert("first_name = 'Who?'"); } catch (Exception $e) { fake::$answers[] = $e->getMessage(); }
fake::$fails = false;
fake::$answers[] = pg_contact_insert('first_name = ?', array('a'));
PHP
	);

	if ($result === null) {
		return;
	}

	pg_assert_same(array(0, 'Query failed.', 15), $result['answers'] ?? $result);
	pg_assert_same(array('insert 13 by db_q 2', 'insert 14 by db', 'insert 15 by db_q 1'), array_values(preg_grep('/^insert/', $result['log'])));
	pg_assert_same(3, count(preg_grep('/^release$/', $result['log'])), 'the lock is freed each time');
}

// While none is kept, the insert starts above every number the database
// still knows: a deleted contact's number stands in the tables that keep it.
function test_contact_number_first_value_is_found()
{
	foreach (array('FROM audit_log' => 'audit_log', 'FROM `orders`' => 'orders', 'FROM `consent_log`' => 'consent_log') as $part => $table) {
		$result = pg_test_contact_number_run(
			"fake::\$kept = null; fake::\$tables = array('config_text', '" . $table . "'); fake::\$found = array('" . $part . "' => '40');\n"
			. "fake::\$answers[] = pg_contact_insert(\"first_name = 'a'\");");

		if ($result === null) {
			return;
		}

		pg_assert_same(array(41), $result['answers'] ?? $result, $table);
		pg_assert_same('41', $result['kept'], $table);
	}
}

// Every insert into contacts stands in pg_contact_insert(): a new way to
// create a contact calls it instead of writing the row itself.
function test_contact_number_block_grows_with_the_import()
{
	$sizes = array();

	for ($size = 0, $i = 0; $i < 9; $i++) {
		$sizes[] = $size = pg_contact_number_block($size);
	}

	pg_assert_same(array(1, 2, 4, 8, 16, 32, 64, 100, 100), $sizes);
}

// An import takes the lock once a block. A contact made meanwhile by someone
// else gets a number above the block, and the block goes on below it.
function test_contact_number_import_takes_blocks()
{
	$run = pg_test_contact_number_run(<<<'PHP'
pg_contact_numbers_ahead();
$given = array();
for ($i = 0; $i < 7; $i++) { $given[] = pg_contact_insert("first_name = 'a'"); }
$locks = count(array_keys(fake::$log, 'lock'));
$kept = fake::$kept;
$given[] = pg_contact_insert("first_name = 'a'");
// Another request: it knows the kept value and the table alone.
$other = pg_contact_number_next(fake::$kept, max(fake::$rows));
fake::$rows[] = $other;
fake::$kept = (string) $other;
$given[] = pg_contact_insert("first_name = 'a'");
for ($i = 0; $i < 7; $i++) { $given[] = pg_contact_insert("first_name = 'a'"); }
fake::$answers = array($given, $locks, $kept, $other);
PHP
	);

	pg_assert_same(array(array(13, 14, 15, 16, 17, 18, 19, 20, 21, 22, 23, 24, 25, 26, 27, 29), 3, '19', 28), $run['answers'] ?? $run);
	pg_assert_same('44', $run['kept'], 'the next block is above the other contact');
}

// Where the value cannot be kept, no number is taken ahead.
function test_contact_number_no_block_without_the_kept_value()
{
	$run = pg_test_contact_number_run(<<<'PHP'
fake::$tables = array();
pg_contact_numbers_ahead();
$given = array();
for ($i = 0; $i < 4; $i++) { $given[] = pg_contact_insert("first_name = 'a'"); }
fake::$answers = array($given, count(array_keys(fake::$log, 'lock')));
PHP
	);

	pg_assert_same(array(array(10, 11, 12, 13), 4), $run['answers'] ?? $run);
}

function test_contact_number_imports_take_blocks()
{
	foreach (array('import_contacts.php', 'import_users.php', 'includes/import/write_contact.php') as $file) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
		$ahead = strpos($source, 'pg_contact_numbers_ahead();');

		pg_assert_true(($ahead !== false) && ($ahead < strpos($source, 'pg_contact_insert(')), $file . ' takes its numbers in blocks');
	}
}

function test_contact_number_one_insert()
{
	$found = array();
	$files = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(
		new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR, FilesystemIterator::SKIP_DOTS),
		function ($file) {
			return !$file->isDir() || !in_array($file->getFilename(), array('data', 'vendor', 'node_modules'), true);
		}));

	foreach ($files as $file) {
		if (!in_array($file->getExtension(), array('php', 'sql'), true)) {
			continue;
		}

		$source = (string) file_get_contents($file->getPathname());

		if (preg_match('/\b(?:INSERT|REPLACE)\b[^;]{0,40}\bcontacts\b/i', $source) !== 1) {
			continue;
		}

		if ($file->getExtension() === 'php') {
			$text = '';

			foreach (token_get_all($source) as $token) {
				$text .= is_array($token) ? (in_array($token[0], array(T_COMMENT, T_DOC_COMMENT), true) ? ' ' : $token[1]) : $token;
			}

			$source = $text;
		}

		$count = preg_match_all('/\b(?:INSERT|REPLACE)(?:\s+(?:LOW_PRIORITY|DELAYED|HIGH_PRIORITY|IGNORE))*(?:\s+INTO)?\s+`?contacts`?\s*(?:\(|SET\b|SELECT\b|VALUES?\b|["\'])/i', $source);

		if ($count) {
			$found[str_replace('\\', '/', substr($file->getPathname(), strlen(PG_FUNCTIONS_DIR) + 1))] = $count;
		}
	}

	pg_assert_same(array('includes/fn/contact_number.php' => 1), $found);
}

// The callers take the number pg_contact_insert() answers: after it the
// connection's last insert id is not the contact's.
function test_contact_number_callers()
{
	$files = array(
		'add_contact.php', 'affiliate_sign_up_form.php', 'email_preferences.php', 'import_contacts.php', 'import_users.php',
		'includes/api/outbound/orders.php', 'includes/api/resources/customers.php', 'includes/fn/auth.php',
		'includes/fn/booking_deposits.php', 'includes/fn/checkout_contact.php', 'includes/fn/contacts.php',
		'includes/fn/email_campaign_create.php', 'includes/fn/form_gives.php', 'includes/fn/member_profile.php',
		'includes/fn/signin.php', 'includes/fn/user_own_contact.php', 'includes/import/write_contact.php',
		'includes/workspace/changes.php',
	);

	foreach ($files as $file) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);

		pg_assert_contains("/includes/fn/contact_number.php'", $source, $file . ' loads the module');
		pg_assert_same(1, preg_match('/(?:=|return) (?:\$\w+ \?: )?pg_contact_insert\(/', $source), $file . ' takes its answer');
	}
}

// The upgrade keeps the first value, once, and changes no table.
function test_contact_number_upgrade_step()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/migrations/2026.11.0.php');
	$start = strpos($source, 'function upgrade_2026_11_0_contact_number()');

	pg_assert_true($start !== false, 'the step exists');
	pg_assert_same(2, substr_count($source, 'upgrade_2026_11_0_contact_number()'), 'the step is called once');

	$end = strpos($source, "\n}", (int) $start);
	$step = substr($source, (int) $start, $end - (int) $start);

	pg_assert_contains('pg_contact_number_kept()', $step, 'a kept value stays');
	pg_assert_contains('pg_config_text_save(PG_CONTACT_NUMBER_ROW, (string) $found)', $step);
	pg_assert_false(stripos($step, 'ALTER TABLE') !== false, 'no table is changed');
}
