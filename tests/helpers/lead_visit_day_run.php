<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs whose the browsers and visits of the visitor journey are by the day of
 * their tie (pg_contact_since_browser_days()) over an in-memory SQLite
 * database: the readers' condition and what a personal data request takes.
 * Prints JSON.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
	exit(json_encode(array('skipped' => true)));
}

define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$asked = 0;

function db_items($sql) { $GLOBALS['asked']++; return $GLOBALS['pdo']->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_values($sql) { $GLOBALS['asked']++; return $GLOBALS['pdo']->query($sql)->fetchAll(PDO::FETCH_COLUMN); }
function db_value($sql) { $GLOBALS['asked']++; return $GLOBALS['pdo']->query($sql)->fetchColumn(); }
function e($text) { return str_replace("'", "''", (string) $text); }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function pg_audit_ready() { return true; }
function pg_config_text($name) { return ''; }
function pg_config_text_save($name, $value) { return true; }
function pg_email_one_spelling($email) { return (string) $email; }
function pg_schema_has($table, $column = null) { return in_array($table, array('lead_browsers', 'lead_visits', 'contact_journey'), true); }
function pg_email_addresses_sql($column, array $addresses) { return $column . " IN ('" . implode("', '", array_map('e', $addresses)) . "')"; }

foreach (array('contact_number_since', 'privacy', 'privacy_people', 'privacy_export', 'privacy_old_numbers') as $file) {
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/' . $file . '.php');
}

foreach (array(
	'audit_log' => 'id INTEGER PRIMARY KEY, created_at INT, request_id TEXT, entity_type TEXT, entity_id INT, action TEXT, label TEXT, before_json TEXT, after_json TEXT',
	'contacts' => 'id INT, email_address TEXT, first_name TEXT, last_name TEXT',
	'lead_browsers' => 'id INT, contact_id INT, tied_at INT, created_at INT',
	'lead_visits' => 'id INT, browser_id INT, contact_id INT, started_at INT',
	'contact_journey' => 'id INTEGER PRIMARY KEY, contact_id INT, kind INT, at INT, visit_id INT',
) as $table => $columns) {
	$pdo->exec('CREATE TABLE ' . $table . ' (' . $columns . ')');
}

// 7 was Ada's until 500 and is Bora's; 8 was deleted at 500 and is the same
// person's again; 9 was Dan's until 500 and is nobody's.
$pdo->exec("INSERT INTO contacts VALUES (7, 'bora@example.test', 'Bora', ''), (8, 'eve@example.test', 'Eve', 'Back')");
$pdo->exec("INSERT INTO audit_log (created_at, request_id, entity_type, entity_id, action, label, before_json) VALUES
	(500, '', 'contact', 7, 'delete', 'ada@example.test', '{\"first_name\":\"Ada\"}'),
	(500, '', 'contact', 8, 'delete', 'eve@example.test', '{\"first_name\":\"Eve\",\"last_name\":\"Back\"}'),
	(500, '', 'contact', 9, 'delete', 'dan@example.test', '{\"first_name\":\"Dan\"}')");

// Browser 1 is Ada's; 2 was Bora's own before the number, tied at 700; 3 was
// used by both, tied at 100 and at 700; 4 Bora's, moved to somebody else
// since; 5 has no day of its tie; 6 is Eve's; 7 is Dan's.
$pdo->exec('INSERT INTO lead_browsers VALUES (1, 7, 100, 50), (2, 7, 700, 50), (3, 7, 700, 50), (4, 99, 900, 50), (5, 7, 0, 50), (6, 8, 100, 50), (7, 9, 100, 50)');
$pdo->exec('INSERT INTO lead_visits VALUES
	(10, 1, 7, 80), (11, 1, 7, 300), (12, 1, 7, 600),
	(20, 2, 7, 300), (21, 2, 7, 750),
	(30, 3, 7, 300), (31, 3, 7, 750),
	(40, 4, 7, 300),
	(50, 5, 7, 300), (51, 5, 7, 600),
	(60, 6, 8, 300), (61, 6, 8, 600),
	(70, 7, 9, 80), (71, 7, 9, 600)');
$pdo->exec('INSERT INTO contact_journey (contact_id, kind, at, visit_id) VALUES (7, 1, 100, 10), (7, 1, 700, 20), (7, 1, 100, 30), (7, 1, 700, 31), (7, 1, 700, 40)');

$ids = function ($table, $contact_id) {
	return array_map('intval', db_values('SELECT id FROM ' . $table . ' WHERE contact_id = ' . $contact_id . pg_contact_since_sql($table, $contact_id) . ' ORDER BY id'));
};
$person = function ($email, array $live) {
	$held = pg_privacy_held_numbers($live, $live);
	$old = pg_privacy_old_records(pg_privacy_old_lines(array($email), array_diff($live, array_keys($held))), $held);

	return array($old['rows']['lead_browsers'] ?? array(), $old['rows']['lead_visits'] ?? array(), $old['left']);
};

$out = array(
	'readers' => array('bora' => array($ids('lead_browsers', 7), $ids('lead_visits', 7)), 'eve' => array($ids('lead_browsers', 8), $ids('lead_visits', 8))),
	'everybody' => array_map('intval', db_values('SELECT v.id FROM lead_visits v WHERE v.contact_id > 0' . pg_contact_since_sql('lead_visits', null, 'v') . ' ORDER BY v.id')),
	'rows' => array_map('intval', array_column(pg_contact_since_rows('lead_visits', db_items('SELECT id, contact_id, started_at FROM lead_visits WHERE id IN (12, 20, 30, 51, 61) ORDER BY id')), 'contact_id')),
	'request' => array('ada' => $person('ada@example.test', array()), 'bora' => $person('bora@example.test', array(7)), 'dan' => $person('dan@example.test', array())),
);
$asked = 0;
pg_contact_since_sql('lead_visits', 8);
$out['asked'] = $asked;

echo json_encode($out);
