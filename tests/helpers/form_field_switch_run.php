<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Writes the "Include in translation" switches of forms' fields with
 * pg_tr_field_switch_set() over an SQLite store and prints as JSON what it
 * said it wrote, the rows afterwards and the forms whose texts were looked
 * through. The person may change the form of page 7 and that of page 9, a
 * product form, but not that of page 8.
 * Usage: php form_field_switch_run.php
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

$pg_switch_db = new PDO('sqlite::memory:');
$pg_switch_db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pg_switch_db->sqliteCreateFunction('UNIX_TIMESTAMP', function () { return 1000; }, 0);
$pg_switch_asked = array();

function e($value) { return str_replace("'", "''", (string) $value); }
function db($sql) { global $pg_switch_db; return $pg_switch_db->exec($sql) !== false; }
function db_items($sql) { global $pg_switch_db; return $pg_switch_db->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_values($sql) { global $pg_switch_db; return $pg_switch_db->query($sql)->fetchAll(PDO::FETCH_COLUMN); }
function db_value($sql) { $values = db_values($sql); return $values ? $values[0] : null; }
function pg_form_person_may_change($user, $page_id) { return in_array($page_id, array(7, 9), true); }

// The store holds no text, so pg_tr_form_fields_saved() stops at asking it.
function pg_schema_has($table, $column = '')
{
	global $pg_switch_asked;

	if ($table === 'translation_uses') {
		$pg_switch_asked[] = 'texts';
		return false;
	}

	return true;
}

require PG_FUNCTIONS_DIR . '/includes/fn/translate.php';

$pg_switch_db->exec('CREATE TABLE form_fields (id INTEGER PRIMARY KEY, page_id INT, form_type TEXT, type TEXT, translate_values INT, user INT DEFAULT 0, timestamp INT DEFAULT 0)');
$pg_switch_db->exec("INSERT INTO form_fields (id, page_id, form_type, type, translate_values) VALUES
	(1, 7, 'custom', 'text box', 1), (2, 7, 'custom', 'text area', 0), (3, 7, 'custom', 'pick list', 1), (4, 7, 'custom', 'text box', 1),
	(5, 8, 'custom', 'text box', 1), (6, 9, 'product', 'text box', 1), (8, 9, 'shipping', 'text box', 1), (9, 9, 'billing', 'text area', 1)");

$user = array('id' => 3, 'role' => 3);
$written = array(
	'own'     => pg_tr_field_switch_set($user, 7, array(1 => 0, 2 => 1, 3 => 0, 5 => 0, 99 => 0)),
	'refused' => pg_tr_field_switch_set($user, 8, array(5 => 0)),
	'product' => pg_tr_field_switch_set($user, 9, array(6 => 0, 8 => 0, 9 => 0)),
	'none'    => pg_tr_field_switch_set($user, 7, array()),
);

$rows = array();

foreach (db_items('SELECT id, translate_values, user FROM form_fields ORDER BY id') as $row) {
	$rows[$row['id']] = array((int) $row['translate_values'], (int) $row['user']);
}

echo json_encode(array('written' => $written, 'rows' => $rows, 'asked' => count($pg_switch_asked)));
