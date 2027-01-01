<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs the product's own rule for form submissions that carry only a person's
 * address over an in-memory SQLite copy of its tables, and prints which ones
 * each choice of people takes, and how many are left out, as JSON. The
 * functions are read from their files and declared in a namespace, where
 * stand-ins take the place of the db() family. A process of its own, because
 * the test runner has the real ones.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

namespace PgPrivacyAddressForms;

if (PHP_SAPI !== 'cli') {
	exit;
}

$root = dirname(dirname(__DIR__)) . '/pinegrap';
define('PG_FUNCTIONS_DIR', $root);

class state { public static $pdo; }

// --- stand-ins ---------------------------------------------------------------

function db_items($sql) { return state::$pdo->query($sql)->fetchAll(\PDO::FETCH_ASSOC); }
function pg_contact_since_list(array $contact_ids) { return array(); }
function db_values($sql) { return state::$pdo->query($sql)->fetchAll(\PDO::FETCH_COLUMN); }
function e($value) { return str_replace("'", "''", (string) $value); }
function pg_schema_has($table, $column = null) { return true; }
function pg_audit_ready() { return false; }
function pg_coll_ready() { return true; }
function pg_coll_reference_holds_sql($column, $code) { return "((',' || " . $column . " || ',') LIKE '%," . e($code) . ",%')"; }

// The names of the trial are plain first names.
function pg_person_told_apart($one, $other) { return ((string) $one !== '') && ((string) $other !== '') && (strcasecmp($one, $other) !== 0); }

// The table's addresses are plain ones, which have one spelling.
function pg_email_one_spelling($address) { return (string) $address; }
function pg_email_spellings(array $addresses) { return array_map('mb_strtolower', $addresses); }
function pg_email_addresses_sql($column, array $addresses) { return $column . " IN ('" . implode("', '", array_map(__NAMESPACE__ . '\\e', $addresses)) . "')"; }

// --- the product's functions -------------------------------------------------

$wanted = array(
	'privacy.php' => array('pg_privacy_normalize_email'),
	'privacy_export.php' => array('_pg_privacy_export_in', '_pg_privacy_export_any', '_pg_privacy_export_ids', '_pg_privacy_export_column', 'pg_privacy_export_forms_where'),
	'privacy_own_forms.php' => array('pg_privacy_forms_right', 'pg_privacy_member_accounts', 'pg_privacy_own_forms_sql', 'pg_privacy_own_form_user_id', 'pg_privacy_own_forms_asked', 'pg_privacy_form_sender', 'pg_privacy_address_only_forms', '_pg_privacy_listed_rows', 'pg_privacy_form_names_another', 'pg_privacy_forms_for_another'),
	'privacy_old_numbers.php' => array('pg_privacy_held_contact'),
	'privacy_tied_records.php' => array('pg_privacy_tied_since'),
	'privacy_people.php' => array('pg_privacy_name_fold', 'pg_privacy_row_is_meant', 'pg_privacy_address_owners', 'pg_privacy_address_left', 'pg_privacy_address_left_by', '_pg_privacy_people_live', '_pg_privacy_address_ids', '_pg_privacy_form_rows'),
	'application_repeats.php' => array('pg_application_submitter_address'),
	'collection_rows.php' => array('pg_coll_rows_codes', 'pg_coll_rows_held_sql', 'pg_coll_rows_taken'),
);

foreach ($wanted as $file => $names) {
	$source = str_replace("\r\n", "\n", (string) file_get_contents($root . '/includes/fn/' . $file));

	foreach ($names as $name) {
		if (preg_match('/^function ' . $name . '\(.*?^\}$/ms', $source, $match)) {
			// The files these name are read above.
			eval('namespace PgPrivacyAddressForms; ' . preg_replace('/^\s*require_once\(.*$/m', '', $match[0]));
		}
	}
}

// --- the tables --------------------------------------------------------------

state::$pdo = new \PDO('sqlite::memory:');
state::$pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);

foreach (array(
	'CREATE TABLE contacts (id INT, first_name TEXT)',
	'CREATE TABLE user (user_id INT, user_role INT, user_manage_forms TEXT, user_contact INT)',
	'CREATE TABLE forms (id INT, page_id INT, reference_code TEXT, user_id INT, contact_id INT, ip_address INT, last_modified_user_id INT, form_editor_user_id INT)',
	'CREATE TABLE form_fields (id INT, page_id INT, type TEXT, contact_field TEXT, collection_kind TEXT, reference_page_id INT)',
	'CREATE TABLE form_data (id INTEGER PRIMARY KEY, form_id INT, form_field_id INT, data TEXT COLLATE NOCASE)',
	// Contact 8 and account 5 are somebody else; account 2 is staff, 7 the
	// person's own staff account.
	"INSERT INTO contacts VALUES (8, 'Ali'), (40, 'Nour')",
	"INSERT INTO user VALUES (2, 1, 'no', 0), (5, 3, 'no', 0), (7, 1, 'no', 0), (9, 3, 'no', 40)",
	// Page 100 files its address with the contact and has a second e-mail
	// field, 200 has one e-mail field, 300 two, 400 keeps the rows of 500.
	"INSERT INTO form_fields VALUES (1, 100, 'email address', 'email_address', '', 0), (2, 100, 'email address', '', '', 0), (3, 100, 'text box', 'first_name', '', 0),
		(4, 200, 'email address', '', '', 0), (5, 200, 'text box', '', '', 0), (6, 300, 'email address', '', '', 0), (7, 300, 'email address', '', '', 0),
		(8, 400, 'email address', '', '', 0), (9, 500, 'text box', '', 'rows', 400)",
) as $sql) {
	state::$pdo->exec($sql);
}

$her = 'ayse@example.com';
$records = array(
	// id => page, account, contact, visitor address, answers (field => text)
	11 => array(100, 0, 0, 9, array(1 => $her, 2 => 'second@example.com')),
	12 => array(200, 0, 0, 0, array(4 => 'Ayse@Example.com', 5 => 'hello')),
	13 => array(100, 0, 0, 9, array(1 => 'other@example.com', 2 => $her)),
	14 => array(300, 0, 0, 9, array(6 => $her, 7 => '')),
	15 => array(100, 0, 8, 9, array(1 => $her)),
	16 => array(100, 5, 0, 9, array(1 => $her)),
	17 => array(100, 2, 0, 0, array(1 => $her)),
	18 => array(200, 2, 0, 0, array(4 => $her)),
	19 => array(100, 99, 98, 9, array(1 => $her)),
	20 => array(400, 0, 0, 9, array(8 => $her)),
	21 => array(400, 0, 0, 9, array(8 => $her)),
	22 => array(500, 0, 0, 9, array(9 => 'R000000020')),
	23 => array(100, 0, 0, 9, array(1 => $her, 3 => 'Mehmet')),
	24 => array(100, 7, 0, 0, array(1 => $her)),
	25 => array(200, 0, 0, 9, array(4 => 'ayse.new@example.com')),
	31 => array(100, 9, 0, 9, array(1 => 'nour@example.com', 3 => 'NOUR')),
	32 => array(100, 9, 0, 9, array(1 => 'nour@example.com', 3 => 'Zoe')),
	33 => array(100, 9, 0, 9, array(1 => 'nour@example.com', 3 => '')),
	34 => array(100, 9, 8, 9, array(1 => 'nour@example.com', 3 => 'Ali')),
);

foreach ($records as $id => $record) {
	state::$pdo->exec("INSERT INTO forms VALUES (" . $id . ", " . $record[0] . ", '" . sprintf('R%09d', $id) . "', " . $record[1] . ", " . $record[2] . ", " . $record[3] . ", 0, 0)");

	foreach ($record[4] as $field => $data) {
		state::$pdo->exec("INSERT INTO form_data (form_id, form_field_id, data) VALUES (" . $id . ", " . $field . ", '" . $data . "')");
	}
}

$meant = array('contact_ids' => array(30), 'user_ids' => array(), 'names' => array('ayşe'), 'own' => array('ayse.new@example.com'));
$out = array();
$ask = function ($emails, $user_ids, $meant) {
	pg_privacy_address_left(null, array(), true);

	return array('taken' => pg_privacy_address_only_forms($emails, $user_ids, $meant), 'left' => pg_privacy_address_left());
};

$out['one_name'] = $ask(array($her), array(7), null);
$out['not_ticked'] = $ask(array($her), array(), $meant + array('address_only' => false));
$out['ticked'] = $ask(array($her), array(), $meant + array('address_only' => true));
$out['his_name'] = $ask(array($her), array(), array('names' => array('mehmet'), 'address_only' => false) + $meant);
$out['only_theirs'] = $ask(array('ayse.new@example.com'), array(), $meant + array('address_only' => false));
$out['another'] = pg_privacy_forms_for_another(state::$pdo->query('SELECT id, user_id, contact_id FROM forms WHERE user_id = 9 ORDER BY id')->fetchAll(\PDO::FETCH_ASSOC));
$parent = array('contact_ids' => array(40), 'user_ids' => array(9), 'names' => array('nour'), 'own' => array(), 'address_only' => false);
$out['another_not_ticked'] = $ask(array('nour@example.com'), array(9), $parent);
$out['another_ticked'] = $ask(array('nour@example.com'), array(), array('contact_ids' => array(), 'user_ids' => array(), 'names' => array('zoe')) + $parent);
$out['nothing'] = $ask(array(), array(), null);

echo json_encode($out);
