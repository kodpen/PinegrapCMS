<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs what Edit Contact reads for a list (the group ticks, the folders of
 * the forms, the bookings' people, the contact's accounts) against small
 * SQLite tables: the list's answers, the answers of the one-record functions
 * they stand for, and how many queries the list took. Prints JSON. A process
 * of its own, because the test runner has the real db_items().
 * Usage: php edit_contact_reads_run.php <how many of each>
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

if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
	echo json_encode(array('skipped' => true));
	exit;
}

$pg_reads_many = (int) $argv[1];
$pg_reads_count = 0;
$pg_reads_db = class_exists('Pdo\\Sqlite') ? new \Pdo\Sqlite('sqlite::memory:') : new PDO('sqlite::memory:');
$pg_reads_db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

// A phone column without its separators: SQLite does not read as many REPLACE()
// inside one another as pg_sms_number_sql() writes.
$pg_reads_bare = function ($phone) { return str_replace(pg_sms_number_separators(), '', (string) $phone); };
($pg_reads_db instanceof \Pdo\Sqlite) ? $pg_reads_db->createFunction('BARE', $pg_reads_bare, 1) : $pg_reads_db->sqliteCreateFunction('BARE', $pg_reads_bare, 1);

class db { public static $con = true; }

function db_q($sql, $params = array())
{
	global $pg_reads_db, $pg_reads_count;

	$pg_reads_count++;
	$query = $pg_reads_db->prepare(str_replace(array_map('pg_sms_number_sql', pg_booking_phone_columns()), array_map(function ($column) { return 'BARE(' . $column . ')'; }, pg_booking_phone_columns()), $sql));
	$query->execute($params);

	return new ArrayIterator($query->fetchAll(PDO::FETCH_ASSOC));
}

function db_items($sql) { return iterator_to_array(db_q($sql)); }
function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : null; }
function db_value($sql) { $row = db_item($sql); return $row ? reset($row) : null; }
function db_values($sql) { return array_map(function ($row) { return reset($row); }, db_items($sql)); }
function read_all($sql) { return db_q($sql); }
function next_row($rows) { $row = $rows->current(); $rows->next(); return $row; }
function escape($value) { return str_replace("'", "''", (string) $value); }
function e($value) { return escape($value); }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function output_error($message) { exit($message); }
function pg_folder_hidden($id, $person = null) { return false; }
function pg_audience_ready() { return true; }
// No merge is known; contact_booking_addresses_run.php tries one.
function pg_audit_ready() { return false; }
function pg_transliterate_to_ascii($text) { return strtr($text, array('ş' => 's', 'ı' => 'i')); }

// The functions of a file by their names, out of files that do more than
// define functions.
function take($file, array $names)
{
	$source = str_replace("\r", '', (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file));

	foreach ($names as $name) {
		if (!preg_match('/^function &?' . $name . '\(.*?^}/ms', $source, $found)) {
			exit('No function ' . $name);
		}

		eval(str_replace(
			array('@mysqli_query(db::$con, ', '@mysqli_fetch_assoc(', 'mysqli_fetch_assoc(', '@mysqli_num_rows(', 'mysqli_num_rows('),
			array('read_all(', 'next_row(', 'next_row(', 'count(', 'count('),
			$found[0]));
	}
}

take('includes/fn/auth.php', array('pg_contact_group_rights_kept', 'pg_contact_group_rights_drop', 'pg_contact_group_rights_of', 'validate_contact_group_access', 'validate_contact_access'));
take('includes/forms/contact_form.php', array('pg_contact_form_groups', 'pg_contact_form_group_states', 'pg_contact_form_kind_column'));
take('includes/fn/booking_agenda.php', array('pg_booking_agenda_contact_id'));
take('includes/fn/contact_bookings.php', array('pg_contact_bookings_contact_ids'));
take('includes/fn/lead_journey_view.php', array('pg_lead_journey_contact_accounts', 'pg_lead_journey_editable_folders'));
take('waf.php', array('waf_panel_access_from_row', 'waf_user_id_is_staff'));

require_once(PG_FUNCTIONS_DIR . '/includes/authentication.php');

foreach (array('unspaced_text', 'address_order', 'sms', 'pasted_address', 'contact_of_person', 'booking_phone_person') as $pg_reads_file) {
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/' . $pg_reads_file . '.php');
}

function add($table, array $rows)
{
	global $pg_reads_db;

	foreach ($rows as $row) {
		$query = $pg_reads_db->prepare('INSERT INTO ' . $table . ' VALUES (' . implode(', ', array_fill(0, count($row), '?')) . ')');
		$query->execute($row);
	}
}

// The answer of $does and the queries it took.
function counted($does)
{
	global $pg_reads_count;

	$pg_reads_count = 0;
	$answer = $does();

	return array($answer, $pg_reads_count);
}

$pg_reads_db->exec('CREATE TABLE contact_groups (id INT, name TEXT, email_subscription INT, kind TEXT)');
$pg_reads_db->exec('CREATE TABLE users_contact_groups_xref (user_id INT, contact_group_id INT)');
$pg_reads_db->exec('CREATE TABLE contacts_contact_groups_xref (contact_id INT, contact_group_id INT)');
$pg_reads_db->exec('CREATE TABLE opt_in (contact_id INT, contact_group_id INT, opt_in INT)');
$pg_reads_db->exec('CREATE TABLE folder (folder_id INT, folder_parent INT)');
$pg_reads_db->exec('CREATE TABLE aclfolder (aclfolder_user INT, aclfolder_folder INT, aclfolder_rights INT, expiration_date TEXT DEFAULT "0000-00-00")');
$pg_reads_db->exec('CREATE TABLE contacts (id INT, first_name TEXT, last_name TEXT, company TEXT, email_address TEXT, mobile_phone TEXT, home_phone TEXT, business_phone TEXT)');
$pg_reads_db->exec('CREATE TABLE user (user_id INT, user_contact INT, user_role INT, user_manage_contacts TEXT, manage_erp INT)');

$pg_reads_out = array();

// Groups: user 5 (role 3) has every third, contact 7 is in every second, half
// of the lists answered no, one group answered twice.
for ($at = 1; $at <= $pg_reads_many; $at++) {
	add('contact_groups', array(array($at, 'Group ' . $at, $at % 2, 'static')));
	add('users_contact_groups_xref', ($at % 3 === 0) ? array(array(5, $at)) : array(array(6, $at)));
	add('contacts_contact_groups_xref', ($at % 2 === 0) ? array(array(7, $at)) : array(array(8, $at)));
	add('opt_in', ($at % 4 === 1) ? array(array(7, $at, ($at % 8 === 1) ? 0 : 1), array(7, $at, 1), array(8, $at, 0)) : array(array(8, $at, 0)));
}

foreach (array(0, 2, 3) as $role) {
	$user = array('id' => 5, 'role' => $role);
	list($groups, $group_queries) = counted(function () use ($user) { return pg_contact_form_groups($user); });
	list($states, $state_queries) = counted(function () use ($groups) { return pg_contact_form_group_states(7, $groups); });
	$rule = array();
	$rule_states = array();

	foreach (db_items('SELECT id, email_subscription FROM contact_groups ORDER BY name') as $group) {
		if (validate_contact_group_access($user, $group['id'])) {
			$answer = ((int) $group['email_subscription'] === 1) ? db_item('SELECT opt_in FROM opt_in WHERE contact_id = 7 AND contact_group_id = ' . (int) $group['id']) : null;
			$rule[] = (int) $group['id'];
			$rule_states[] = array((bool) db_items('SELECT contact_id FROM contacts_contact_groups_xref WHERE contact_id = 7 AND contact_group_id = ' . (int) $group['id']), !$answer || ((int) $answer['opt_in'] === 1));
		}
	}

	$pg_reads_out['groups'][$role] = array(
		'list'    => array_map('intval', array_column($groups, 'id')),
		'rule'    => $rule,
		'states'  => array_map(function ($state) { return array($state['in'], $state['opt_in']); }, array_values($states)),
		'rule_states' => $rule_states,
		'queries' => $group_queries + $state_queries,
	);
}

// The contact itself: user 5 is given every third group. Contact 7 is in one
// of them, 8 in one after others, 40 in groups of nobody's, 41 in none.
add('contacts_contact_groups_xref', array_map(function ($at) { return array(40, $at); }, array_values(array_filter(range(1, $pg_reads_many), function ($at) { return $at % 3 !== 0; }))));

foreach (array(array(5, 3), array(6, 3), array(77, 3), array(77, 2)) as $pg_reads_person) {
	foreach (array(7, 8, 40, 41) as $contact_id) {
		$user = array('id' => $pg_reads_person[0], 'role' => $pg_reads_person[1]);
		list($open, $queries) = counted(function () use ($user, $contact_id) { return validate_contact_access($user, $contact_id); });
		$rule = false;

		foreach (db_items('SELECT contact_group_id FROM contacts_contact_groups_xref WHERE contact_id = ' . $contact_id) as $group) {
			$rule = $rule || validate_contact_group_access($user, $group['contact_group_id']);
		}

		$pg_reads_out['contact'][] = array('list' => $open, 'rule' => $rule || ($user['role'] < 3), 'queries' => $queries);
	}
}

// Folders: 1 is the root and each has two below it. Edit rights on 3 and 4,
// a view right on 2 and 5, both of them on 6 (the first row counts), edit
// rights on a deleted folder.
for ($at = 1; $at <= $pg_reads_many * 4; $at++) {
	add('folder', array(array($at, (int) floor($at / 2))));
}

add('aclfolder (aclfolder_user, aclfolder_folder, aclfolder_rights)', array(array(5, 3, 2), array(5, 4, 2), array(5, 2, 1), array(5, 5, 1), array(5, 900, 2), array(6, 2, 2), array(8, 6, 1), array(8, 6, 2), array(9, 1, 2)));

foreach (array(5, 6, 7, 8, 9, 0) as $user_id) {
	list($open, $queries) = counted(function () use ($user_id) { return pg_lead_journey_editable_folders($user_id); });
	$list = array();
	$rule = array();

	foreach (array_merge(range(0, $pg_reads_many * 4), array(900, 901)) as $folder_id) {
		$list[] = isset($open[$folder_id]);
		$rule[] = pg_folder_edit_access($folder_id, $user_id, 3);
	}

	$pg_reads_out['folders'][$user_id] = array('list' => $list, 'rule' => $rule, 'queries' => $queries);
}

// Bookings: people who share an address, an account's, and by phone alone.
add('contacts', array(
	array(7, 'Ayşe', 'Yılmaz', '', 'home@example.test', '+90 532 111 22 33', '', ''),
	array(8, 'Can', 'Yılmaz', '', 'home@example.test', '', '', ''),
	array(9, 'Can', 'Yılmaz', '', 'can@example.test', '', '0532 111 22 33', ''),
	array(10, 'Deniz', 'Ak', '', '', '', '', '0555 555 55 55'),
));
add('user', array(array(21, 7, 3, 'no', 0), array(22, 8, 3, 'no', 0), array(23, 0, 3, 'no', 0), array(24, 10, 3, 'no', 0), array(25, 10, 3, 'no', 0)));
$pg_reads_bookings = array();

for ($at = 1; $at <= $pg_reads_many; $at++) {
	$pg_reads_bookings[] = array(
		'id'      => $at,
		'name'    => array('Ayşe Yılmaz', 'Can Yılmaz', 'Deniz Ak', 'Nobody ' . $at, '')[$at % 5],
		'email'   => array('home@example.test', ' can@example.test ', 'other' . $at . '@example.test', '', '', '12345')[$at % 6],
		'phone'   => array('0532 111 22 33', '+905321112233', '', '5321112233')[$at % 4],
		'user_id' => array(0, 21, 0, 22, 0, 23, 99)[$at % 7],
	);
}

list($pg_reads_ids, $pg_reads_queries) = counted(function () use ($pg_reads_bookings) { return pg_contact_bookings_contact_ids($pg_reads_bookings); });
$pg_reads_rule = array();

foreach ($pg_reads_bookings as $pg_reads_booking) {
	$pg_reads_rule[] = pg_booking_agenda_contact_id($pg_reads_booking);
}

$pg_reads_out['bookings'] = array('list' => array_values($pg_reads_ids), 'rule' => $pg_reads_rule, 'queries' => $pg_reads_queries);

// Accounts: members of contact 30, then one of each kind of panel work.
$pg_reads_kinds = array('member' => array(3, 'no', 0), 'manager' => array(2, 'no', 0), 'contacts' => array(3, 'yes', 0), 'erp' => array(3, 'no', 1), 'editor' => array(3, 'no', 0), 'viewer' => array(3, 'no', 0));
$pg_reads_contact = 30;
$pg_reads_user = 1000;

foreach ($pg_reads_kinds as $pg_reads_kind => $pg_reads_rights) {
	$ids = array();

	for ($at = 1; $at < $pg_reads_many; $at++) {
		$ids[] = ++$pg_reads_user;
		add('user', array(array($pg_reads_user, $pg_reads_contact, 3, 'no', 0)));
	}

	$ids[] = ++$pg_reads_user;
	add('user', array(array_merge(array($pg_reads_user, $pg_reads_contact), $pg_reads_rights)));

	if (($pg_reads_kind === 'editor') || ($pg_reads_kind === 'viewer')) {
		add('aclfolder (aclfolder_user, aclfolder_folder, aclfolder_rights)', array(array($pg_reads_user, 3, ($pg_reads_kind === 'editor') ? 2 : 1)));
	}

	list($accounts, $queries) = counted(function () use ($pg_reads_contact) { return pg_lead_journey_contact_accounts($pg_reads_contact); });
	$pg_reads_out['accounts'][$pg_reads_kind] = array('ids' => $accounts['user_ids'], 'rule_ids' => $ids, 'staff' => $accounts['staff'], 'rule' => in_array(true, array_map('waf_user_id_is_staff', $ids), true), 'queries' => $queries);
	$pg_reads_contact++;
}

echo json_encode($pg_reads_out);
