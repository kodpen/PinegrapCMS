<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs what a person's data copy and an erasure take of the statements of
 * withdrawal, over an in-memory SQLite copy of their tables: the copy's own
 * lines of pg_privacy_export_collect() and the erasure's own condition, for
 * the same request. Prints the ids each takes and how many are left out as
 * JSON. The functions are read from their files and declared in a namespace,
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
define('PG_FUNCTIONS_DIR', $root);
define('ENCRYPTION_KEY', 'a key for the test');

class state { public static $pdo; public static $collect; public static $find; }

// --- stand-ins ---------------------------------------------------------------

function db_items($sql) { return state::$pdo->query($sql)->fetchAll(\PDO::FETCH_ASSOC); }
function db_values($sql) { return state::$pdo->query($sql)->fetchAll(\PDO::FETCH_COLUMN); }
function e($value) { return str_replace("'", "''", (string) $value); }
function pg_email_spellings(array $addresses) { return array_map('mb_strtolower', $addresses); }
function pg_email_addresses_sql($column, array $addresses) { return $column . " IN ('" . implode("', '", array_map(__NAMESPACE__ . '\\e', $addresses)) . "')"; }
function pg_schema_has($table, $column = null) { return in_array($table, array('orders', 'contacts', 'user', 'order_withdrawals', 'order_withdrawal_items'), true) && ($column !== 'type'); }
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

$wanted = array(
	'privacy.php' => array('pg_privacy_normalize_email', 'pg_privacy_person_token', 'pg_privacy_is_person_token', 'pg_privacy_erase_where'),
	'privacy_export.php' => array('pg_privacy_export_seed', 'pg_privacy_export_merge', 'pg_privacy_export_is_empty', 'pg_privacy_export_find', '_pg_privacy_export_users',
		'_pg_privacy_export_in', '_pg_privacy_export_any', '_pg_privacy_export_ids', '_pg_privacy_export_column', '_pg_privacy_export_select'),
	'privacy_people.php' => null,
	'person_marks.php' => null,
);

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
			eval('namespace PgPrivacyPersonsChosen; ' . str_replace("array_map('pg_", "array_map(__NAMESPACE__ . '\\pg_", $code));
		}
	}
}

// --- the tables --------------------------------------------------------------

require_once(__DIR__ . '/sqlite.php');
state::$pdo = pg_test_sqlite();
pg_test_sqlite_function(state::$pdo, 'CONCAT_WS', function () {
	$parts = func_get_args();
	return implode((string) array_shift($parts), $parts);
});

foreach (array(
	'CREATE TABLE contacts (id INT, first_name TEXT, last_name TEXT, email_address TEXT)',
	'CREATE TABLE user (user_id INT, user_username TEXT, user_email TEXT, user_contact INT)',
	'CREATE TABLE orders (id INT, billing_first_name TEXT, billing_last_name TEXT, billing_email_address TEXT, contact_id INT, user_id INT)',
	'CREATE TABLE form_data (form_id INT, data TEXT)',
	'CREATE TABLE order_withdrawals (id INT, order_id INT, user_id INT, name TEXT, email TEXT)',
	'CREATE TABLE order_withdrawal_items (id INT, withdrawal_id INT, order_item_id INT, quantity INT)',
	// Two names at home@, one at solo@.
	"INSERT INTO contacts VALUES (1, 'Ayla', 'Kaya', 'home@example.com'), (2, 'Bora', 'Kaya', 'home@example.com'), (3, 'Cem', 'Ak', 'solo@example.com')",
	"INSERT INTO user VALUES (9, 'ayla', 'ayla@example.com', 1), (10, 'bora', 'bora@example.com', 2)",
	"INSERT INTO orders VALUES (21, 'Ayla', 'Kaya', 'home@example.com', 1, 0), (22, 'Bora', 'Kaya', 'home@example.com', 2, 0)",
	// By name, by account, for the order of each, without a name.
	"INSERT INTO order_withdrawals VALUES (31, 90, 0, 'AYLA kaya', 'home@example.com'), (32, 90, 0, 'Bora Kaya', 'home@example.com'),
		(33, 90, 9, 'A. K.', 'home@example.com'), (34, 90, 10, 'B. K.', 'home@example.com'),
		(35, 21, 0, 'Dilan Su', 'dilan@example.com'), (36, 22, 0, 'Dilan Su', 'dilan@example.com'),
		(37, 90, 0, '', 'home@example.com'),
		(41, 90, 0, 'Cem Ak', 'solo@example.com'), (42, 90, 0, 'C.', 'solo@example.com'), (43, 90, 0, '', 'solo@example.com')",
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

$home = array('email' => 'home@example.com');

echo json_encode(array(
	'ayla'         => ask($home + array('people' => tick('Ayla Kaya'))),
	'bora'         => ask($home + array('people' => tick('Bora Kaya'))),
	'both'         => ask($home + array('people' => array_merge(tick('Ayla Kaya'), tick('Bora Kaya')))),
	'address_only' => ask($home + array('people' => tick('Ayla Kaya'), 'address_only' => true)),
	'solo'         => ask(array('email' => 'solo@example.com')),
));
