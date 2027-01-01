<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs whose a booking is once its contact was merged, over an in-memory
 * SQLite copy of the tables: Edit Booking's customer card, Edit Contact's
 * Bookings card, the contact group rules, a personal data request's export
 * and erasure and what keeps a contact from being passive. Prints JSON. A
 * process of its own, because the test runner has the real db_items().
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');
require_once(__DIR__ . '/sqlite.php');

class db { public static $con = true; }
class state { public static $pdo; public static $queries = 0; }

function ask($sql)
{
	state::$queries++;
	$columns = pg_booking_phone_columns();
	$sql = str_replace(array_map('pg_sms_number_sql', $columns), array_map(function ($column) { return 'PLAIN(' . $column . ')'; }, $columns), $sql);

	return state::$pdo->query(str_replace('AS BINARY)', 'AS BLOB)', $sql));
}

function db_items($sql) { return ask($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : null; }
function db_value($sql) { return ask($sql)->fetchColumn(); }
function db_values($sql) { return ask($sql)->fetchAll(PDO::FETCH_COLUMN); }
function escape($value) { return str_replace("'", "''", (string) $value); }
function e($value) { return escape($value); }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function pg_booking_ready() { return true; }
function pg_audit_ready() { return true; }
function pg_config_text($key) { return ''; }
function pg_config_text_save($key, $value) { return true; }
function pg_transliterate_to_ascii($text) { return strtr($text, array('ş' => 's', 'ı' => 'i')); }
function pg_schema_has($table, $column = null) { $columns = state::$pdo->query("PRAGMA table_info('" . $table . "')")->fetchAll(PDO::FETCH_COLUMN, 1); return $columns && (($column === null) || in_array($column, $columns, true)); }

// Functions out of files that do more than define functions, in one piece:
// PHP 7.1 may take the closures of two evals on one line for each other.
$pg_cba_code = '';

foreach (array(
	'core.php' => array('pg_db_bind'),
	'booking_agenda.php' => array('pg_booking_agenda_contact_id'),
	'privacy.php' => array('pg_privacy_normalize_email', 'pg_privacy_is_person_token', 'pg_privacy_erase_where'),
	'privacy_export.php' => array('_pg_privacy_export_in', '_pg_privacy_export_any', '_pg_privacy_export_ids', '_pg_privacy_export_column'),
	'privacy_retention.php' => array('pg_privacy_rule_activity_checks'),
) as $pg_cba_file => $pg_cba_names) {
	$pg_cba_source = str_replace("\r", '', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/' . $pg_cba_file));

	foreach ($pg_cba_names as $pg_cba_name) {
		if (!preg_match('/^function &?' . $pg_cba_name . '\(.*?^}/ms', $pg_cba_source, $pg_cba_match)) {
			exit('No function ' . $pg_cba_name);
		}

		$pg_cba_code .= $pg_cba_match[0] . "\n";
	}
}

eval($pg_cba_code);

require_once(PG_FUNCTIONS_DIR . '/includes/authentication.php');

foreach (array('unspaced_text', 'address_order', 'sms', 'pasted_address', 'contact_of_person', 'booking_phone_person', 'contact_number_since', 'audiences', 'privacy_people', 'contact_bookings') as $pg_cba_file) {
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/' . $pg_cba_file . '.php');
}

// Without the file every booking is as before.
if (is_file(PG_FUNCTIONS_DIR . '/includes/fn/contact_booking_addresses.php')) {
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_booking_addresses.php');
} else {
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_old_numbers.php');
	function pg_contact_booking_of_found(array $found, array $meant) { return array('all' => array(), 'own' => array()); }
	function pg_contact_booking_addresses(array $ids) { return array(); }
}

/** An empty site with the rows given: table => rows. */
function site(array $rows)
{
	state::$pdo = pg_test_sqlite(array(
		'CONCAT_WS' => function () { $parts = func_get_args(); return implode((string) array_shift($parts), $parts); },
		'PLAIN' => function ($phone) { return str_replace(pg_sms_number_separators(), '', (string) $phone); },
	));

	foreach (array(
		'contacts' => 'id INTEGER PRIMARY KEY, first_name TEXT, last_name TEXT, company TEXT DEFAULT \'\', email_address TEXT COLLATE NOCASE, mobile_phone TEXT DEFAULT \'\', home_phone TEXT DEFAULT \'\', business_phone TEXT DEFAULT \'\'',
		'user' => 'user_id INTEGER PRIMARY KEY, user_contact INT',
		'booking_services' => 'id INTEGER PRIMARY KEY, enabled INT',
		'bookings' => 'id INTEGER PRIMARY KEY, service_id INT DEFAULT 1, user_id INT DEFAULT 0, name TEXT, email TEXT COLLATE NOCASE, phone TEXT DEFAULT \'\', start_at INT, end_at INT, status TEXT DEFAULT \'confirmed\', created_at INT DEFAULT 0',
		'audit_log' => 'id INTEGER PRIMARY KEY, created_at INT, request_id TEXT, action TEXT, entity_type TEXT, entity_id INT, label TEXT COLLATE NOCASE, before_json TEXT, after_json TEXT',
	) as $table => $columns) {
		state::$pdo->exec('CREATE TABLE ' . $table . ' (' . $columns . ')');

		foreach ($rows[$table] ?? array() as $row) {
			state::$pdo->prepare('INSERT INTO ' . $table . ' (' . implode(', ', array_keys($row)) . ') VALUES (' . implode(', ', array_fill(0, count($row), '?')) . ')')->execute(array_values($row));
		}
	}
}

function contact($id, $first, $last, $email, $company = '')
{
	return array('id' => $id, 'first_name' => $first, 'last_name' => $last, 'email_address' => $email, 'company' => $company);
}

/** The trail's lines of one merge, with a further key in the merge line. */
function merge($kept, array $gone, $request)
{
	$lines = array();

	foreach ($gone as $contact) {
		$lines[] = array('created_at' => 1000, 'request_id' => $request, 'action' => 'delete', 'entity_type' => 'contact', 'entity_id' => $contact['id'], 'label' => $contact['email_address'], 'before_json' => json_encode($contact), 'after_json' => '');
	}

	$lines[] = array('created_at' => 1000, 'request_id' => $request, 'action' => 'merge', 'entity_type' => 'contact', 'entity_id' => $kept, 'label' => 'kept@example.test', 'before_json' => '', 'after_json' => json_encode(array('first_name' => 'X', 'merged_ids' => implode(',', array_column($gone, 'id')), 'moved_orders' => '4,5,1')));

	return $lines;
}

function booking($id, $name, $email, $user = 0)
{
	return array('id' => $id, 'name' => $name, 'email' => $email, 'user_id' => $user, 'start_at' => 1800086400, 'end_at' => 1800090000);
}

$pg_cba_now = 1800000000;
$pg_cba_out = array();

// --- whose each booking is ---------------------------------------------------

site(array(
	'contacts' => array(
		contact(1, 'Ayşe', 'Yılmaz', 'ayse@example.test'),
		contact(2, 'Can', 'Er', 'can@example.test'),
		contact(3, 'Ela', 'Tan', 'claimed@example.test'),
		contact(4, '', '', 'news@example.test'),
		contact(5, 'Ayşe', 'Kaya', 'kaya@example.test'),
		contact(6, 'Deniz', 'Ak', 'deniz@example.test'),
		contact(7, 'Oya', 'Us', 'oya@example.test'),
		contact(8, 'Pia', 'Yılmaz', 'pia@example.test'),
	),
	'user' => array(array('user_id' => 21, 'user_contact' => 6), array('user_id' => 23, 'user_contact' => 8)),
	'booking_services' => array(array('id' => 1, 'enabled' => 1)),
	'audit_log' => array_merge(
		// 11 went into 12 and 12 into 1; 11's address is asked through both.
		merge(12, array(contact(11, 'Ayşe', 'Yılmaz', 'first@example.test')), 'r1'),
		merge(1, array(contact(12, 'Ayse', 'Yilmaz', 'second@example.test'), contact(13, 'Ayşe', 'Yılmaz', 'claimed@example.test')), 'r2'),
		// A family's address went in two merges.
		merge(2, array(contact(14, 'Can', 'Er', 'family@example.test')), 'r3'),
		merge(5, array(contact(15, 'Ayşe', 'Kaya', 'family@example.test')), 'r4'),
		// A nameless one into a nameless one, a nameless one into a named one.
		merge(4, array(contact(16, '', '', 'nobody@example.test')), 'r5'),
		merge(6, array(contact(17, '', '', 'plain@example.test'), contact(18, '', '', 'firm@example.test', 'Ak Ltd')), 'r6'),
		// The contact that stayed was deleted since; one deleted by itself.
		merge(19, array(contact(20, 'Gül', 'Su', 'gone@example.test')), 'r7'),
		array_slice(merge(0, array(contact(19, 'Gül', 'Su', 'gul@example.test')), 'r8'), 0, 1),
		array_slice(merge(0, array(contact(22, 'Nil', 'Oz', 'nil@example.test')), 'r9'), 0, 1)
	),
	'bookings' => array(
		booking(1, 'Ayşe Yılmaz', 'ayse@example.test'),
		booking(2, 'Ayşe Yılmaz', 'Second@Example.test'),
		booking(3, 'Ayşe Nur Yılmaz', 'first@example.test'),
		booking(4, 'Hakan Yılmaz', 'second@example.test'),
		booking(5, '', 'second@example.test'),
		booking(6, 'Ayşe Yılmaz', 'claimed@example.test'),
		booking(7, 'Can Er', 'family@example.test'),
		booking(8, 'Ayşe Kaya', 'family@example.test'),
		booking(9, 'Mete Kaya', 'family@example.test'),
		booking(10, 'Anyone At All', 'nobody@example.test'),
		booking(11, 'Deniz Ak', 'plain@example.test'),
		booking(12, 'Veli Uz', 'plain@example.test'),
		booking(13, 'Ak Ltd', 'firm@example.test'),
		booking(14, 'Gül Su', 'gone@example.test'),
		booking(15, 'Nil Oz', 'nil@example.test'),
		// With an account: the name leads to the merge, else the account's.
		booking(16, 'Ayşe Yılmaz', 'second@example.test', 21),
		booking(17, 'Hakan Yılmaz', 'second@example.test', 21),
		booking(18, 'Ayşe Yılmaz', 'second@example.test', 23),
	),
));

$pg_cba_rows = db_items('SELECT id, name, email, phone, user_id FROM bookings ORDER BY id');

foreach ($pg_cba_rows as $pg_cba_row) {
	$pg_cba_out['whose'][$pg_cba_row['id']] = pg_booking_agenda_contact_id($pg_cba_row);
}

$pg_cba_out['list'] = pg_contact_bookings_contact_ids($pg_cba_rows);
$pg_cba_out['addresses'] = array_map(function ($some) { return array_column($some, 'email'); }, pg_contact_booking_addresses(array(1, 2, 3, 5, 99)));

// The rule "a booking ahead", both ways.
foreach (array('yes', 'no') as $pg_cba_op) {
	$pg_cba_query = pg_audience_sql(array('match' => 'all', 'conditions' => array(array('key' => 'booking_ahead', 'op' => $pg_cba_op))), $pg_cba_now);
	$pg_cba_out['rule'][$pg_cba_op] = array_map('intval', array_column(db_items(pg_db_bind($pg_cba_query['sql'], $pg_cba_query['params'], 'escape') . ' ORDER BY contacts.id'), 'id'));
}

// --- a personal data request -------------------------------------------------

/** What the export's, the erasure's and the passive rule's conditions find. */
function take(array $found)
{
	$meant = pg_privacy_whose($found);
	$theirs = pg_contact_booking_of_found($found, $meant);
	$scope = array('user_ids' => array(), 'emails' => $found['person']['emails'], 'booking_ids' => $theirs['own'], 'merged_booking_ids' => $theirs['all'], 'other_booking_ids' => array(), 'meant' => $meant);
	$read = function ($where) { return ($where !== '') ? array_map('intval', db_values('SELECT id FROM bookings WHERE ' . $where . ' ORDER BY id')) : array(); };
	$got = array(
		'export'  => $read(_pg_privacy_export_any(array(pg_privacy_address_where('bookings', 'email', $scope['emails'], $meant, 'bookings.'), _pg_privacy_export_in('bookings.id', $scope['booking_ids'])))),
		'erasure' => $read(pg_privacy_erase_where(array('user_id' => 'user_ids', 'email' => 'emails', 'id' => 'booking_ids'), $scope, 'bookings')),
	);

	foreach (pg_privacy_rule_activity_checks($scope) as $check) {
		if (($check[0] === 'bookings') && ($check[1] === 'start_at')) {
			$got['active'] = $read($check[2]);
		}
	}

	return $got;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_tied_records.php');
$pg_cba_ayse = contact(1, 'Ayşe', 'Yılmaz', 'ayse@example.test');
$pg_cba_person = array('user_ids' => array(), 'contact_ids' => array(1), 'emails' => array('ayse@example.test'), 'actors' => array());
$pg_cba_out['request'] = take(array('person' => $pg_cba_person, 'users' => array(), 'contacts' => array(1 => $pg_cba_ayse)));

// Two people became one: asked of the one that stayed, before anybody is
// ticked and after.
site(array(
	'contacts' => array(contact(1, 'Ayşe', 'Yılmaz', 'ayse@example.test')),
	'audit_log' => merge(1, array(contact(11, 'Bora', 'Ak', 'bora@example.test')), 'r1'),
	'bookings' => array(booking(1, 'Bora Ak', 'bora@example.test'), booking(2, 'Ayşe Yılmaz', 'bora@example.test')),
));
$pg_cba_mixed = array('person' => $pg_cba_person, 'users' => array(), 'contacts' => array(1 => $pg_cba_ayse), 'people' => array('people' => array()));
$pg_cba_meant = array('contact_ids' => array(1), 'user_ids' => array(), 'names' => array(), 'address_only' => false, 'own' => array('ayse@example.test'));
$pg_cba_out['mixed_unsaid'] = take($pg_cba_mixed + array('meant' => $pg_cba_meant));
$pg_cba_out['mixed'] = take($pg_cba_mixed + array('meant' => array('names' => array('ayşe yılmaz')) + $pg_cba_meant));

// --- many contacts -----------------------------------------------------------

foreach (array(20, 200) as $pg_cba_many) {
	$pg_cba_site = array();

	for ($at = 1; $at <= $pg_cba_many; $at++) {
		$pg_cba_site['contacts'][] = contact($at, 'Name' . $at, 'Same', 'own' . $at . '@example.test');

		if ($at % 10 === 0) {
			$pg_cba_site['audit_log'] = array_merge($pg_cba_site['audit_log'] ?? array(), merge($at, array(contact(1000 + $at, 'Name' . $at, 'Same', 'old' . $at . '@example.test')), 'r' . $at));
		}

		$pg_cba_site['bookings'][] = booking($at, 'Name' . $at . ' Same', (($at % 10 === 0) ? 'old' : 'own') . $at . '@example.test');
	}

	site($pg_cba_site);
	$pg_cba_rows = db_items('SELECT id, name, email, phone, user_id FROM bookings ORDER BY id');
	state::$queries = 0;
	$pg_cba_ids = pg_contact_bookings_contact_ids($pg_cba_rows);
	$pg_cba_out['many'][] = array('right' => $pg_cba_ids === array_combine(range(1, $pg_cba_many), range(1, $pg_cba_many)), 'queries' => state::$queries);
}

echo json_encode($pg_cba_out);
