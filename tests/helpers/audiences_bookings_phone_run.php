<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs the contact group rules about bookings against small SQLite tables
 * with bookings taken by phone, and asks for each contact what Edit Contact's
 * Bookings card says. Prints JSON. A process of its own, because the test
 * runner has the real db_items().
 * Usage: php audiences_bookings_phone_run.php <other phone customers>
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
require_once(__DIR__ . '/contact_since_none.php');

if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
	echo json_encode(array('skipped' => true));
	exit;
}

$pg_phone_others = (int) $argv[1];
$pg_phone_contact_reads = 0;
$pg_phone_db = class_exists('Pdo\\Sqlite') ? new \Pdo\Sqlite('sqlite::memory:') : new PDO('sqlite::memory:');
$pg_phone_db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

// A phone column without its separators: SQLite does not read as many REPLACE()
// inside one another as pg_sms_number_sql() writes.
$pg_phone_bare = function ($phone) { return str_replace(pg_sms_number_separators(), '', (string) $phone); };
($pg_phone_db instanceof \Pdo\Sqlite) ? $pg_phone_db->createFunction('BARE', $pg_phone_bare, 1) : $pg_phone_db->sqliteCreateFunction('BARE', $pg_phone_bare, 1);

class db { public static $con = true; }

function db_items($sql)
{
	global $pg_phone_db, $pg_phone_contact_reads;

	$columns = pg_booking_phone_columns();
	$sql = str_replace(array_map('pg_sms_number_sql', $columns), array_map(function ($column) { return 'BARE(' . $column . ')'; }, $columns), $sql);
	$pg_phone_contact_reads += preg_match('/^\s*SELECT[^()]*FROM contacts\s/', $sql);

	return $pg_phone_db->query(str_replace('AS BINARY)', 'AS BLOB)', $sql))->fetchAll(PDO::FETCH_ASSOC);
}

function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : null; }
function db_value($sql) { $row = db_item($sql); return $row ? reset($row) : null; }
function escape($value) { return str_replace("'", "''", (string) $value); }
function e($value) { return escape($value); }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function pg_booking_ready() { return true; }
// No merge is known; contact_booking_addresses_run.php tries one.
function pg_audit_ready() { return false; }
function pg_schema_has($column, $table = '') { return false; }
function pg_transliterate_to_ascii($text) { return strtr($text, array('ş' => 's', 'ı' => 'i')); }

// A function by its name, out of a file that does more than define functions.
function take($file, $name)
{
	if (!preg_match('/^function &?' . $name . '\(.*?^}/ms', str_replace("\r", '', (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file)), $found)) {
		exit('No function ' . $name);
	}

	eval($found[0]);
}

take('includes/fn/booking_agenda.php', 'pg_booking_agenda_contact_id');

require_once(PG_FUNCTIONS_DIR . '/includes/authentication.php');
take('includes/fn/core.php', 'pg_db_bind');

foreach (array('unspaced_text', 'address_order', 'sms', 'pasted_address', 'contact_of_person', 'booking_phone_person', 'audiences') as $pg_phone_file) {
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/' . $pg_phone_file . '.php');
}

function add($table, array $rows)
{
	global $pg_phone_db;

	foreach ($rows as $row) {
		$pg_phone_db->prepare('INSERT INTO ' . $table . ' VALUES (' . implode(', ', array_fill(0, count($row), '?')) . ')')->execute($row);
	}
}

$pg_phone_now = 1800000000;
$pg_phone_day = 86400;

$pg_phone_db->exec('CREATE TABLE contacts (id INTEGER PRIMARY KEY, first_name TEXT, last_name TEXT, company TEXT, email_address TEXT COLLATE NOCASE, mobile_phone TEXT, home_phone TEXT, business_phone TEXT)');
$pg_phone_db->exec('CREATE TABLE user (user_id INTEGER PRIMARY KEY, user_contact INT)');
$pg_phone_db->exec('CREATE TABLE booking_services (id INTEGER PRIMARY KEY, enabled INT)');
$pg_phone_db->exec('CREATE TABLE bookings (id INTEGER PRIMARY KEY, service_id INT, user_id INT, name TEXT, email TEXT COLLATE NOCASE, phone TEXT, start_at INT, end_at INT, status TEXT)');
$pg_phone_db->exec('INSERT INTO booking_services VALUES (1, 1)');

// 1 and 2 share a phone, 1 and 3 a name, 4 and 5 are one person twice, 6 has
// the number in another box, 7 no number, 8 an address of its own.
add('contacts', array(
	array(1, 'Ayşe', 'Yılmaz', '', 'ayse@example.test', '+90 532 111 22 33', '', ''),
	array(2, 'Can', 'Yılmaz', '', '', '0532 111 22 33', null, null),
	array(3, 'Ayşe', 'Yılmaz', '', '', '0532 999 88 77', '', ''),
	array(4, 'Deniz', 'Ak', '', null, '', '0555 555 55 55', ''),
	array(5, 'Deniz', 'Ak', '', '', '5555555555', '', ''),
	array(6, 'Elif', 'Kaya', '', '', '', '', '0533-444-55-66'),
	array(7, 'Fatma', 'Er', '', '', '', '', ''),
	array(8, 'Gül', 'Tan', '', 'gul@example.test', '0555 555 55 57', '', ''),
));

$pg_phone_booking = function ($name, $phone, $from, $status, $email = '', $user_id = 0) use ($pg_phone_now, $pg_phone_day) {
	static $id = 0;

	return array(++$id, 1, $user_id, $name, $email, $phone, $pg_phone_now + $from * $pg_phone_day, $pg_phone_now + $from * $pg_phone_day + 1800, $status);
};

add('bookings', array(
	$pg_phone_booking('Ayşe Yılmaz', '0532 111 22 33', -7, 'done'),
	$pg_phone_booking('Deniz Ak', '+905555555555', -200, 'confirmed'),
	$pg_phone_booking('Deniz Ak', '0 555 555 55 55', 3, 'confirmed'),
	$pg_phone_booking('Elif Kaya', '05334445566', -5, 'no_show'),
	// Nobody's: the first name alone, a name nobody has at the number, a
	// name with a number nobody has, no number.
	$pg_phone_booking('Can', '0532 111 22 33', -6, 'done'),
	$pg_phone_booking('Hakan Uz', '0533 444 55 66', -6, 'done'),
	$pg_phone_booking('Fatma Er', '0500 000 00 01', -6, 'done'),
	$pg_phone_booking('Fatma Er', '', -6, 'done'),
	// An address nobody has: the number and the name do not count.
	$pg_phone_booking('Gül Tan', '0555 555 55 57', -6, 'done', 'other@example.test'),
));

for ($at = 1; $at <= $pg_phone_others; $at++) {
	$pg_phone_number = '0541' . str_pad((string) $at, 7, '0', STR_PAD_LEFT);
	add('contacts', array(array(100 + $at, 'Kişi', 'No' . $at, '', '', $pg_phone_number, '', '')));
	add('bookings', array($pg_phone_booking('Kişi No' . $at, '+9' . $pg_phone_number, -8, 'done')));
}

// Whose each booking is by Edit Booking's customer card, which Edit Contact's
// card goes by.
$pg_phone_whose = array();

foreach (db_items('SELECT * FROM bookings ORDER BY id') as $pg_phone_row) {
	$pg_phone_whose[] = array(pg_booking_agenda_contact_id($pg_phone_row), $pg_phone_row);
}

$pg_phone_rules = array(
	'visited' => array(array('key' => 'booking_visited', 'op' => 'within', 'value' => 180), array('key' => 'booking_visited', 'op' => 'not_within', 'value' => 180),
		function ($row) use ($pg_phone_now, $pg_phone_day) { return ($row['status'] !== 'no_show') && ($row['end_at'] <= $pg_phone_now) && ($row['end_at'] >= $pg_phone_now - 180 * $pg_phone_day); }),
	'service' => array(array('key' => 'booking_service', 'op' => 'yes', 'value' => 1), array('key' => 'booking_service', 'op' => 'no', 'value' => 1),
		function ($row) use ($pg_phone_now) { return ($row['status'] !== 'no_show') && ($row['end_at'] <= $pg_phone_now); }),
	'ahead' => array(array('key' => 'booking_ahead', 'op' => 'yes'), array('key' => 'booking_ahead', 'op' => 'no'),
		function ($row) use ($pg_phone_now) { return $row['end_at'] > $pg_phone_now; }),
	'missed' => array(array('key' => 'booking_missed', 'op' => 'within', 'value' => 30), array('key' => 'booking_missed', 'op' => 'not_within', 'value' => 30),
		function ($row) { return $row['status'] === 'no_show'; }),
);
$pg_phone_out = array('everybody' => array_map('intval', array_column(db_items('SELECT id FROM contacts ORDER BY id'), 'id')));

foreach ($pg_phone_rules as $pg_phone_key => $pg_phone_rule) {
	$pg_phone_card = array();

	foreach ($pg_phone_whose as $pg_phone_one) {
		if (($pg_phone_one[0] > 0) && $pg_phone_rule[2]($pg_phone_one[1])) {
			$pg_phone_card[$pg_phone_one[0]] = $pg_phone_one[0];
		}
	}

	sort($pg_phone_card);
	$pg_phone_out['rules'][$pg_phone_key]['card'] = $pg_phone_card;
	$pg_phone_contact_reads = 0;

	foreach (array('yes', 'no') as $pg_phone_at => $pg_phone_side) {
		$pg_phone_query = pg_audience_sql(array('match' => 'all', 'conditions' => array($pg_phone_rule[$pg_phone_at])), $pg_phone_now);

		if ($pg_phone_side === 'yes') {
			$pg_phone_out['rules'][$pg_phone_key]['reads'] = $pg_phone_contact_reads;
		}

		$pg_phone_out['rules'][$pg_phone_key][$pg_phone_side] = array_map('intval', array_column(db_items(pg_db_bind($pg_phone_query['sql'], $pg_phone_query['params'], 'escape') . ' ORDER BY contacts.id'), 'id'));
	}
}

echo json_encode($pg_phone_out);
