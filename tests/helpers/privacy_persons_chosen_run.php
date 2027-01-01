<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs what a person's data copy and an erasure take of the statements of
 * withdrawal, over an in-memory SQLite copy of their tables: the copy's own
 * lines of pg_privacy_export_collect() and the erasure's own condition, for
 * the same request; and which ERP accounts are the person's
 * (pg_privacy_person_accounts()). Prints the ids each takes and how many are
 * left out as JSON. The functions are read from their files and declared in a namespace,
 * where stand-ins take the place of the db() family. A process of its own,
 * because the test runner has the real ones.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

namespace PgPrivacyPersonsChosen;

if (PHP_SAPI !== 'cli') {
	exit;
}

$root = dirname(dirname(__DIR__)) . '/pinegrap';
define('ENCRYPTION_KEY', 'a key for the test');
define('ERP_WALKIN_ACCOUNT_ID', 70);

class state { public static $pdo; public static $collect; public static $find; }

// --- stand-ins ---------------------------------------------------------------

function db_items($sql) { return state::$pdo->query($sql)->fetchAll(\PDO::FETCH_ASSOC); }
function pg_contact_since_list(array $contact_ids) { return array(); }
function db_values($sql) { return state::$pdo->query($sql)->fetchAll(\PDO::FETCH_COLUMN); }
function e($value) { return str_replace("'", "''", (string) $value); }
function pg_email_spellings(array $addresses) { return array_map('mb_strtolower', $addresses); }
function pg_email_addresses_sql($column, array $addresses) { return $column . " IN ('" . implode("', '", array_map(__NAMESPACE__ . '\\e', $addresses)) . "')"; }
function pg_schema_has($table, $column = null) { $columns = state::$pdo->query("PRAGMA table_info('" . $table . "')")->fetchAll(\PDO::FETCH_COLUMN, 1); return $columns && (($column === null) || in_array($column, $columns, true)); }
function pg_sms_site_country() { return 'TR'; }
function pg_config_text($key) { return ''; }
function pg_privacy_value_places(array $keys) { return array(); }
function pg_audit_ready() { return false; }
function pg_email_one_spelling($address) { return (string) $address; }
function pg_mail_bounce_spellings_of($addresses) { return $addresses; }
function pg_feedback_person_hashes(array $people) { return array_map('md5', $people); }
function pg_privacy_normalize_actor($actor) { return (string) $actor; }
function pg_privacy_export_clean(array $row, array $mask, array $drop) { return $row; }
function pg_privacy_export_row_limit() { return 1000; }
function pg_privacy_export_phones(array $rows) { return array(); }
function pg_privacy_people_with_numbers(array $found, array $input) { return $found; }

// --- the product's functions -------------------------------------------------

// The pure ones as the product loads them, those that read below.
define('PG_TEST_RUNNER', true);
require_once $root . '/functions.php';
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_gift_recipients.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/person_marks.php');

$wanted = array(
	'privacy.php' => array('pg_privacy_normalize_email', 'pg_privacy_person_token', 'pg_privacy_is_person_token', 'pg_privacy_erase_where', 'pg_privacy_erase_named_orders_where'),
	'privacy_copied_texts.php' => array('pg_privacy_person_names'),
	'privacy_gift_recipients.php' => array('pg_privacy_gift_person'),
	'privacy_export.php' => array('pg_privacy_export_seed', 'pg_privacy_export_merge', 'pg_privacy_export_is_empty', 'pg_privacy_export_find', '_pg_privacy_export_users',
		'_pg_privacy_export_in', '_pg_privacy_export_any', '_pg_privacy_export_ids', '_pg_privacy_export_column', '_pg_privacy_export_select'),
	'privacy_people.php' => null,
	'privacy_tied_records.php' => null,
	'privacy_old_numbers.php' => null,
	'privacy_merged.php' => null,
	'privacy_former.php' => null,
	'contact_merged_into.php' => null,
	'privacy_accounts.php' => null,
	'person_marks.php' => null,
);

$declared = array();

foreach ($wanted as $file => $names) {
	$source = str_replace("\r\n", "\n", (string) file_get_contents($root . '/includes/fn/' . $file));

	if ($names === null) {
		preg_match_all('/^function (\w+)\(/m', $source, $found);
		$names = $found[1];
	}

	foreach ($names as $name) {
		if (!function_exists(__NAMESPACE__ . '\\' . $name) && preg_match('/^function ' . $name . '\(.*?^\}$/ms', $source, $match)) {
			// The files these name are read above; a function named as a
			// string is looked for outside the namespace.
			$code = preg_replace('/^\s*require_once\(.*$/m', '', $match[0]);
			$declared[$name] = str_replace("array_map('pg_", "array_map(__NAMESPACE__ . '\\pg_", $code);
		}
	}
}

// In one piece: PHP 7.1 tells the closures of two evals on one line
// apart by where their text lay in memory, and may run one for the other.
eval('namespace PgPrivacyPersonsChosen; ' . implode("\n", $declared));

// --- the tables --------------------------------------------------------------

require_once(__DIR__ . '/sqlite.php');
state::$pdo = pg_test_sqlite();
pg_test_sqlite_function(state::$pdo, 'CONCAT_WS', function () {
	$parts = func_get_args();
	return implode((string) array_shift($parts), $parts);
});

foreach (array(
	'CREATE TABLE contacts (id INT, first_name TEXT, last_name TEXT, email_address TEXT, erp_account_id INT DEFAULT 0, mobile_phone TEXT DEFAULT \'\', home_address_1 TEXT DEFAULT \'\',
		home_city TEXT DEFAULT \'\', home_country TEXT DEFAULT \'\')',
	'CREATE TABLE user (user_id INT, user_username TEXT, user_email TEXT, user_contact INT)',
	'CREATE TABLE orders (id INT, billing_first_name TEXT, billing_last_name TEXT, billing_email_address TEXT, contact_id INT, user_id INT, erp_account_id INT DEFAULT 0, billing_phone_number TEXT DEFAULT \'\')',
	'CREATE TABLE ship_tos (id INT, order_id INT, ship_to_name TEXT, first_name TEXT, last_name TEXT, phone_number TEXT)',
	'CREATE TABLE address_book (id INT, user INT, ship_to_name TEXT, first_name TEXT, last_name TEXT, phone_number TEXT)',
	'CREATE TABLE form_data (form_id INT, form_field_id INT, data TEXT)',
	'CREATE TABLE order_withdrawals (id INT, order_id INT, user_id INT, name TEXT, email TEXT)',
	'CREATE TABLE order_withdrawal_items (id INT, withdrawal_id INT, order_item_id INT, quantity INT)',
	'CREATE TABLE erp_accounts (id INT, title TEXT, is_person INT, contact_id INT, email TEXT, phone TEXT DEFAULT \'\', address TEXT DEFAULT \'\',
		district TEXT DEFAULT \'\', city TEXT DEFAULT \'\', postcode TEXT DEFAULT \'\', country_code TEXT DEFAULT \'TR\')',
	// Two names at home@, one at solo@.
	"INSERT INTO contacts (id, first_name, last_name, email_address) VALUES (1, 'Ayla', 'Kaya', 'home@example.com'), (2, 'Bora', 'Kaya', 'home@example.com'), (3, 'Cem', 'Ak', 'solo@example.com')",
	"INSERT INTO user VALUES (9, 'ayla', 'ayla@example.com', 1), (10, 'bora', 'bora@example.com', 2)",
	"INSERT INTO orders (id, billing_first_name, billing_last_name, billing_email_address, contact_id, user_id) VALUES (21, 'Ayla', 'Kaya', 'home@example.com', 1, 0), (22, 'Bora', 'Kaya', 'home@example.com', 2, 0)",
	// By name, by account, for the order of each, without a name.
	"INSERT INTO order_withdrawals VALUES (31, 90, 0, 'AYLA kaya', 'home@example.com'), (32, 90, 0, 'Bora Kaya', 'home@example.com'),
		(33, 90, 9, 'A. K.', 'home@example.com'), (34, 90, 10, 'B. K.', 'home@example.com'),
		(35, 21, 0, 'Dilan Su', 'dilan@example.com'), (36, 22, 0, 'Dilan Su', 'dilan@example.com'),
		(37, 90, 0, '', 'home@example.com'),
		(41, 90, 0, 'Cem Ak', 'solo@example.com'), (42, 90, 0, 'CEM  ak', 'solo@example.com'), (43, 90, 0, '', 'solo@example.com')",
	// Ayla's by the contact, the firm of that contact, Bora's, Cem's; then,
	// tied to no contact (99 is deleted): a firm, by title alone, by an
	// address only Ayla has alone, one that says nothing, the walk-in
	// account, and one their contact names.
	"INSERT INTO erp_accounts (id, title, is_person, contact_id, email) VALUES (61, 'Ayla Kaya', 1, 1, 'home@example.com'), (62, 'Kaya Ltd', 0, 1, 'home@example.com'),
		(63, 'Bora Kaya', 1, 2, 'home@example.com'), (64, 'Cem Ak', 1, 3, 'solo@example.com'), (65, 'Firm Ltd', 0, 0, 'firm@example.com'),
		(66, 'AYLA  kaya', 1, 99, ''), (67, 'A.', 1, 0, 'ayla@example.com'), (68, 'Someone', 1, 0, ''), (70, 'Walk-in', 1, 0, ''), (71, '#1', 1, 0, '')",
	// Her name with the address, the number or the postal address; the number
	// and the postal address with another name; her name and a street without
	// its town; her name and address on an account Cem's contact names, and on
	// one linked to Bora; the guest's.
	"INSERT INTO erp_accounts (id, title, is_person, contact_id, email, phone, address, city) VALUES (72, 'AYLA  kaya', 1, 0, 'Home@example.com', '', '', ''),
		(73, 'Kaya Ayla', 1, 99, '', '+90 532 000 00 01', '', ''), (74, 'Ayla Kaya', 1, 0, '', '', 'Deneme Sok. No: 1', 'BURSA'),
		(75, 'Someone', 1, 0, '', '05320000001', '', ''), (76, 'Someone', 1, 0, '', '', 'Deneme Sok. No 1', 'Bursa'), (77, 'Ayla Kaya', 1, 0, '', '', 'Deneme Sok. No 1', ''),
		(78, 'Ayla Kaya', 1, 0, 'ayla@example.com', '', '', ''), (79, 'Ayla Kaya', 1, 2, 'ayla@example.com', '', '', ''),
		(80, 'Dora Yel', 1, 0, 'guest@example.com', '', '', ''), (81, 'Ece Yel', 1, 0, '', '05320000002', '', '')",
	"UPDATE contacts SET erp_account_id = 71, mobile_phone = '0532 000 00 01', home_address_1 = 'Deneme Sok. No:1', home_city = 'Bursa', home_country = 'TR' WHERE id = 1",
	'UPDATE contacts SET erp_account_id = 78 WHERE id = 3',
) as $sql) {
	state::$pdo->exec($sql);
}

// --- the copy's lines and the erasure's entry ---------------------------------

$source = str_replace("\r\n", "\n", (string) file_get_contents($root . '/includes/fn/privacy_export.php'));
preg_match("/^    if \(pg_schema_has\('order_withdrawals'\).*?^        \\\$statement_ids = /ms", $source, $match);
state::$collect = preg_replace('/^        \$statement_ids = \z/m', '    }', $match[0]);
$source = str_replace("\r\n", "\n", (string) file_get_contents($root . '/includes/fn/privacy.php'));
preg_match("/^        'order_withdrawals' => array\('find' => (array\([^)]*\))/m", $source, $match);
state::$find = eval('return ' . $match[1] . ';');

/** What a copy and an erasure of the same request take. */
function ask(array $input)
{
	$found = pg_privacy_export_find($input);
	$meant = $found['meant'] ?? null;
	$emails = $found['person']['emails'];
	$user_ids = $found['person']['user_ids'];
	$contact_ids = $found['person']['contact_ids'];
	$order_ids = array_map('intval', db_values('SELECT id FROM orders WHERE ' . _pg_privacy_export_any(array(_pg_privacy_export_in('contact_id', $contact_ids)))));
	$sections = array();

	pg_privacy_address_left(null, array(), true);
	eval('namespace ' . __NAMESPACE__ . '; ' . state::$collect);
	$copy = _pg_privacy_export_column($sections['withdrawals']['rows'], 'id');
	$copy_left = pg_privacy_address_left();

	pg_privacy_address_left(null, array(), true);
	$scope = array('order_ids' => $order_ids, 'user_ids' => $user_ids, 'emails' => $emails, 'meant' => $meant, 'own' => array('emails' => $meant['own'] ?? array()));
	$where = pg_privacy_erase_where(state::$find, $scope, 'order_withdrawals');

	return array(
		'copy'       => array_map('intval', $copy),
		'copy_left'  => $copy_left,
		'erase'      => array_map('intval', db_values('SELECT id FROM order_withdrawals WHERE ' . $where . ' ORDER BY id')),
		'erase_left' => pg_privacy_address_left(),
	);
}

/** The key of a name, as the form of its tick sends it. */
function tick($name)
{
	return array('n' . substr(hash('sha256', pg_privacy_name_fold($name)), 0, 24));
}

/** The person's accounts and those left out, their orders billed to some. */
function accounts(array $input, array $billed, array $bill = array())
{
	$found = pg_privacy_export_find($input);
	$bill += array('contact_id' => $found['person']['contact_ids'][0] ?? 0, 'user_id' => 0, 'name' => 'Ayla', 'email' => '', 'phone' => '');
	state::$pdo->exec('DELETE FROM orders WHERE id >= 100');

	foreach ($billed as $index => $account_id) {
		state::$pdo->prepare('INSERT INTO orders VALUES (?, ?, ?, ?, ?, ?, ?, ?)')->execute(array(100 + $index, $bill['name'], 'Yel', $bill['email'], $bill['contact_id'], $bill['user_id'], $account_id, $bill['phone']));
	}

	$ids = $billed ? range(100, 99 + count($billed)) : array();

	return pg_privacy_person_accounts($found, $found['person'] + array('meant' => $found['meant'] ?? null, 'order_ids' => $ids, 'audit_ids' => array()));
}

/** The accounts of Cem, whose number was given again after 64 was opened. */
function held($card)
{
	state::$pdo->exec('UPDATE contacts SET erp_account_id = ' . $card . ' WHERE id = 3');
	state::$pdo->exec("UPDATE erp_accounts SET email = '' WHERE id = 64");
	$found = pg_privacy_export_find(array('email' => 'solo@example.com'));
	$found['old'] = array('held' => array(3 => array('since' => 500, 'live' => true)), 'rows' => array('erp_accounts' => array()));
	state::$pdo->exec('UPDATE contacts SET erp_account_id = 78 WHERE id = 3');

	$own = pg_privacy_person_accounts($found, $found['person'] + array('meant' => null, 'order_ids' => array(), 'audit_ids' => array()))['own'];
	state::$pdo->exec("UPDATE erp_accounts SET email = 'solo@example.com' WHERE id = 64");

	return $own;
}

$home = array('email' => 'home@example.com');
$billed = array(61, 62, 63, 64, 65, 66, 67, 68, 70);
$guest = array('name' => 'Dora', 'email' => 'guest@example.com');

echo json_encode(array(
	'ayla'         => ask($home + array('people' => tick('Ayla Kaya'))),
	'bora'         => ask($home + array('people' => tick('Bora Kaya'))),
	'both'         => ask($home + array('people' => array_merge(tick('Ayla Kaya'), tick('Bora Kaya')))),
	'address_only' => ask($home + array('people' => tick('Ayla Kaya'), 'address_only' => true)),
	'solo'         => ask(array('email' => 'solo@example.com')),
	'accounts'     => array(
		'ayla'     => accounts($home + array('people' => tick('Ayla Kaya')), $billed),
		'bora'     => accounts($home + array('people' => tick('Bora Kaya')), $billed),
		'unbilled' => accounts($home + array('people' => tick('Bora Kaya')), array()),
		'alike'    => accounts($home + array('people' => tick('Ayla Kaya')), range(72, 79)),
		'guest'    => accounts(array('email' => 'guest@example.com'), array(80, 81), $guest),
		'by_user'  => accounts(array('user_id' => 9), array(81), array('contact_id' => 0, 'user_id' => 9, 'name' => 'Ece', 'phone' => '05320000002')),
		'solo'     => accounts(array('email' => 'solo@example.com'), array(61, 64, 65)),
		'held'     => array(held(64), held(0)),
	),
));
