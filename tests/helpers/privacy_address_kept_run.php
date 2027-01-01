<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs the product's own search for a person (pg_privacy_export_find()) and
 * the audit entry of an erasure over an in-memory SQLite copy of their
 * tables, one request after another, and prints what each answers as JSON.
 * The functions are read from their files and declared in a namespace, where
 * stand-ins take the place of the db() family. A process of its own, because
 * the test runner has the real ones.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

namespace PgPrivacyAddressKept;

if (PHP_SAPI !== 'cli') {
	exit;
}

$root = dirname(dirname(__DIR__)) . '/pinegrap';
define('PG_FUNCTIONS_DIR', $root);
define('ENCRYPTION_KEY', 'a key for the test');

class state { public static $pdo; }

// --- stand-ins ---------------------------------------------------------------

function db_items($sql) { return state::$pdo->query($sql)->fetchAll(\PDO::FETCH_ASSOC); }
function db_values($sql) { return state::$pdo->query($sql)->fetchAll(\PDO::FETCH_COLUMN); }
function e($value) { return str_replace("'", "''", (string) $value); }
function pg_email_spellings(array $addresses) { return array_map('mb_strtolower', $addresses); }
function pg_email_addresses_sql($column, array $addresses) { return $column . " IN ('" . implode("', '", array_map(__NAMESPACE__ . '\\e', $addresses)) . "')"; }
function pg_schema_has($table, $column = null) { return in_array($table, array('orders', 'contacts', 'user'), true) && ($column !== 'type'); }
function pg_privacy_value_places(array $keys) { return array(); }
function pg_audit_ready() { return true; }
function pg_contact_since_list(array $contact_ids) { return array(); }
function pg_email_one_spelling($address) { return (string) $address; }
function pg_mail_bounce_spellings_of($addresses) { return $addresses; }
function pg_feedback_person_hashes(array $people) { return array_map('md5', $people); }
function pg_privacy_normalize_actor($actor) { return (string) $actor; }
function pg_privacy_export_phones(array $rows) { return array(); }
function pg_privacy_people_with_numbers(array $found, array $input) { return $found; }

// --- the product's functions -------------------------------------------------

$wanted = array(
	'privacy.php' => array('pg_privacy_normalize_email', 'pg_privacy_person_token', 'pg_privacy_is_person_token', 'pg_privacy_erase_audit_entry'),
	'privacy_export.php' => array('pg_privacy_export_seed', 'pg_privacy_export_merge', 'pg_privacy_export_is_empty', 'pg_privacy_export_find', '_pg_privacy_export_users',
		'_pg_privacy_export_in', '_pg_privacy_export_any', '_pg_privacy_export_ids', '_pg_privacy_export_column'),
	'privacy_people.php' => null,
	'privacy_tied_records.php' => null,
	'privacy_old_numbers.php' => null,
	'privacy_merged.php' => null,
	'privacy_former.php' => null,
	'contact_merged_into.php' => null,
	'contact_number_since.php' => array('pg_contact_since_erased', 'pg_contact_since_erased_ids'),
	'person_marks.php' => null,
	'audit.php' => null,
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
			// Each site of this run has a trail of its own.
			$code = ($name === 'pg_contact_since_erased') ? str_replace('static $lines', '$lines', $code) : $code;
			$declared[$name] = str_replace("array_map('pg_", "array_map(__NAMESPACE__ . '\\pg_", $code);
		}
	}
}

// In one piece: PHP 7.1 tells the closures of two evals on one line
// apart by where their text lay in memory, and may run one for the other.
eval('namespace PgPrivacyAddressKept; ' . implode("\n", $declared));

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
	'CREATE TABLE form_data (form_id INT, form_field_id INT, data TEXT)',
	'CREATE TABLE audit_log (id INTEGER PRIMARY KEY, created_at INT, request_id TEXT, action TEXT, entity_type TEXT, entity_id INT, label TEXT, before_json TEXT, after_json TEXT)',
	// Two names at home@, one of them with an address of their own; solo@
	// has one name; nameless@ a contact that says none.
	"INSERT INTO contacts VALUES (1, 'Ayla', 'Kaya', 'home@example.com'), (2, 'Bora', 'Kaya', 'home@example.com'), (3, 'Cem', 'Ak', 'solo@example.com'),
		(4, 'Deniz', 'Su', 'deniz@example.com'), (5, 'Ece', 'Su', 'flat@example.com'), (6, 'Filiz', 'Er', 'nameless@example.com'), (7, 'Can', 'Er', 'nameless@example.com'), (8, '', '', 'nameless@example.com')",
	"INSERT INTO user VALUES (9, 'deniz', 'flat@example.com', 4)",
	"INSERT INTO orders VALUES (11, '', '', 'home@example.com', 0, 0), (12, '', '', 'home@example.com', 0, 0), (13, 'Bora', 'Kaya', 'home@example.com', 0, 0),
		(14, '', '', 'solo@example.com', 0, 0), (15, '', '', 'flat@example.com', 0, 0), (16, '', '', 'deniz@example.com', 0, 0)",
) as $sql) {
	state::$pdo->exec($sql);
}

/** What a request answers: who is listed, and the orders it takes. */
function ask(array $input)
{
	$found = pg_privacy_export_find($input);
	$meant = $found['meant'] ?? null;
	$where = pg_privacy_address_where('orders', 'billing_email_address', $found['person']['emails'], $meant);
	$kept = $found['people']['kept'] ?? null;

	return array(
		'names'    => isset($found['people']) ? array_column($found['people']['people'], 'name') : null,
		'choose'   => !empty($found['choose']),
		'orders'   => ($where !== '') ? array_map('intval', db_values('SELECT id FROM orders WHERE ' . $where . ' ORDER BY id')) : array(),
		'contacts' => $found['person']['contact_ids'],
		'left'     => pg_privacy_address_left(),
		'at'       => $kept['at'] ?? null,
		'was'      => $kept['left'] ?? null,
	);
}

/** An erasure on a day: the line it writes, then its records are gone. */
function erase(array $input, $day)
{
	$found = pg_privacy_export_find($input);
	$took = ask($input);
	$scope = array('tokens' => array_map(__NAMESPACE__ . '\pg_privacy_person_token', $found['person']['emails']), 'user_ids' => $found['person']['user_ids'], 'contact_ids' => $found['person']['contact_ids']);
	$marks = function_exists(__NAMESPACE__ . '\pg_privacy_address_marks') ? pg_privacy_address_marks($found['person']['emails'], $found['meant']['own'] ?? array(), pg_privacy_address_left_by()) : array();
	$row = pg_audit_row('erase', 'person', 0, array(), pg_privacy_erase_audit_entry($scope, array('contacts' => array('action' => 'delete', 'rows' => 1)), $took['left'], $marks), '', $day);

	state::$pdo->prepare('INSERT INTO audit_log (created_at, action, entity_type, entity_id, after_json) VALUES (?, ?, ?, ?, ?)')->execute(array($row['created_at'], $row['action'], $row['entity_type'], $row['entity_id'], $row['after_json']));

	foreach (array('orders' => array('id', $took['orders']), 'contacts' => array('id', $found['person']['contact_ids']), 'user' => array('user_id', $found['person']['user_ids'])) as $table => $gone) {
		if ($gone[1]) {
			state::$pdo->exec('DELETE FROM ' . $table . ' WHERE ' . _pg_privacy_export_in($gone[0], $gone[1]));
		}
	}

	return array('line' => json_decode($row['after_json'], true)) + $took;
}

/** The key of a name, as the form of its tick sends it. */
function tick($name)
{
	return array('n' . substr(hash('sha256', pg_privacy_name_fold($name)), 0, 24));
}

$home = array('email' => 'home@example.com');
$bora = $home + array('people' => tick('Bora Kaya'));
$out = array(
	'tokens'    => array('home' => pg_privacy_person_token('home@example.com'), 'deniz' => pg_privacy_person_token('deniz@example.com'), 'flat' => pg_privacy_person_token('flat@example.com')),
	'first'     => erase($home + array('people' => tick('Ayla Kaya')), 1000),
	'asked'     => ask($home),
	'by_id'     => ask(array('contact_id' => 2)),
	'invented'  => ask($home + array('people' => array('nabc'))),
	'not_ticked' => ask($bora),
	'by_id_not_ticked' => ask(array('contact_id' => 2) + $bora),
	'second'    => erase($bora, 2000),
	'nobody'    => ask($home),
	'third'     => erase($home + array('address_only' => true), 3000),
	'after'     => ask($home),
	'solo'      => ask(array('email' => 'solo@example.com')),
	'deniz'     => erase(array('email' => 'deniz@example.com') + array('people' => tick('Deniz Su')), 4000),
	'flat'      => ask(array('email' => 'flat@example.com')),
	'filiz'     => erase(array('email' => 'nameless@example.com') + array('people' => tick('Filiz Er')), 5000),
	'can'       => ask(array('email' => 'nameless@example.com')),
);

echo json_encode($out);
