<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs the upgrade step that brings the opt-in of the stored contacts to their
 * confirmation, against a small SQLite database, and prints the
 * contacts before and after, a second run and a site without the tables as
 * JSON. A process of its own, because the test runner has the real db().
 * Usage: php opt_in_confirmation_run.php
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

// A notice of a newer PHP must not stand before the JSON.
error_reporting(E_ALL & ~E_DEPRECATED);
define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');
define('ENCRYPTION_KEY', 'test-key');

if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
	echo json_encode(array('skipped' => true));
	exit;
}

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec("CREATE TABLE contacts (id INTEGER PRIMARY KEY, email_address TEXT, opt_in INTEGER, opt_in_unasked INTEGER DEFAULT 0);
	CREATE TABLE contact_groups (id INTEGER, email_subscription INTEGER);
	INSERT INTO contact_groups VALUES (5, 0), (6, 1);
	CREATE TABLE contacts_contact_groups_xref (contact_id INTEGER, contact_group_id INTEGER);
	CREATE TABLE consent_log (id INTEGER PRIMARY KEY, created_at INTEGER, person_token TEXT, user_id INTEGER DEFAULT 0, contact_id INTEGER, channel TEXT, purpose TEXT, status TEXT, source TEXT, ip TEXT DEFAULT '', user_agent TEXT DEFAULT '');
	CREATE TABLE audit_log (id INTEGER PRIMARY KEY, created_at INTEGER, source TEXT, action TEXT, entity_type TEXT, entity_id INTEGER, after_json TEXT);
	CREATE TABLE config_text (name TEXT PRIMARY KEY, value TEXT);");

$writes = 0;
$tables = true;
$said = array();

class db { public static $con = null; }

function db_q($sql, $values = array())
{
	global $pdo, $writes;

	$writes += preg_match('/^\s*(INSERT|UPDATE|DELETE)/', $sql);
	$sql = str_replace('ON DUPLICATE KEY UPDATE value = VALUES(value)', 'ON CONFLICT(name) DO UPDATE SET value = excluded.value', $sql);
	$query = $pdo->prepare($sql);
	$query->execute(array_values($values));

	return $query;
}
function db_items($sql) { return db_q($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_value($sql) { $row = db_q($sql)->fetch(PDO::FETCH_NUM); return $row ? $row[0] : ''; }
function insert_id() { global $pdo; return (int) $pdo->lastInsertId(); }
function e($value) { return str_replace("'", "''", (string) $value); }
function escape($value) { return e($value); }
function lang($text) { return is_array($text) ? strtr($text['string'], array('{var:1}' => ((array) $text['vars'])[0])) : $text; }
function pg_consent_log_ready() { return true; }
function pg_announce_consent_changed($id, $row) { $GLOBALS['said'][] = 'announced'; }
function install_table_exists($table) { return $GLOBALS['tables'] !== $table; }
function install_column_exists($table, $column) { return $GLOBALS['tables'] !== $column; }
function install_ran($text) { $GLOBALS['said'][] = $text; }
function install_skipped($text) { $GLOBALS['said'][] = $text; }
function install_pass_seconds() { return $GLOBALS['slow'] ? 100 : 0; }
function install_pause_budget() { return 50; }
class PauseNow extends Exception { }
function install_pause($text) { throw new PauseNow($text); }

require_once(PG_FUNCTIONS_DIR . '/includes/authentication.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/unspaced_text.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/pasted_address.php');

foreach (array(
	'includes/fn/privacy.php' => array('pg_privacy_normalize_email', 'pg_privacy_person_token', 'pg_privacy_is_person_token', 'pg_consent_log_purposes', 'pg_consent_log_purpose_valid', 'pg_consent_log_statuses', 'pg_consent_log_sources', 'pg_consent_log_source_valid', 'pg_consent_log_submission', 'pg_consent_log_row', 'pg_consent_log_record'),
	'includes/fn/consent.php' => array('pg_consent_category_letters'),
	'includes/migrations/2026.11.0.php' => array('upgrade_2026_11_0_opt_in_confirmation'),
) as $file => $names) {
	$source = str_replace("\r", '', (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file));

	foreach ($names as $name) {
		preg_match('/^function ' . $name . '\(.*?^}/ms', $source, $found);
		eval(str_replace('mysqli_insert_id(db::$con)', 'insert_id()', $found[0]));
	}
}

/** A row of the consent log. */
function said($address, $contact_id, $status, $source, $purpose = 'marketing', $at = 1000)
{
	db_q("INSERT INTO consent_log (created_at, person_token, contact_id, channel, purpose, status, source) VALUES (?, ?, ?, 'email', ?, ?, ?)", array($at, pg_privacy_person_token($address), $contact_id, $purpose, $status, $source));
}

function trail($id, $action, $after, $source = 'site', $at = 1000)
{
	db_q("INSERT INTO audit_log (created_at, source, action, entity_type, entity_id, after_json) VALUES (?, ?, ?, 'contact', ?, ?)", array($at, $source, $action, $id, json_encode($after)));
}

function contact($address, $opt_in = 1, $unasked = 0)
{
	db_q("INSERT INTO contacts (email_address, opt_in, opt_in_unasked) VALUES (?, ?, ?)", array($address, $opt_in, $unasked));

	return insert_id();
}

/** A contact the site made at 1000 and asked for its confirmation a second later. */
function asked($address)
{
	$id = contact($address);
	trail($id, 'create', array('email_address' => $address, 'opt_in' => '1'));
	said($address, $id, 'pending', 'form', 'group:6', 1001);

	return $id;
}

$cases = array(
	'confirmation waits' => function ($a) { return asked($a); },
	'refused before, another contact' => function ($a) { contact($a, 0); return asked($a); },
	'refused before, the log alone' => function ($a) { said($a, 999, 'refused', 'unsubscribe', 'marketing', 500); return asked($a); },
	'another contact nobody asked' => function ($a) { contact($a, 0, 1); return asked($a); },
	'asked by two contacts' => function ($a) { asked($a); return asked($a); },
	'line written, contact not' => function ($a) { $id = asked($a); said($a, $id, 'pending', 'upgrade'); return $id; },
	'pressed the link' => function ($a) { $id = asked($a); said($a, $id, 'granted', 'form', 'marketing', 1100); said($a, $id, 'granted', 'form', 'group:6', 1100); trail($id, 'update', array('opt_in' => '1'), 'site', 1100); return $id; },
	'pressed the link, the group alone logged' => function ($a) { $id = asked($a); said($a, $id, 'granted', 'form', 'group:6', 1100); return $id; },
	'a yes on E-mail Preferences' => function ($a) { $id = asked($a); said($a, $id, 'granted', 'unsubscribe', 'marketing', 1100); return $id; },
	'a yes on another form' => function ($a) { $id = asked($a); said($a, contact($a), 'granted', 'form', 'marketing', 1100); return $id; },
	'a yes on this form' => function ($a) { $id = asked($a); said($a, $id, 'granted', 'form'); return $id; },
	'another form without a question' => function ($a) { $id = asked($a); contact($a); return $id; },
	'a yes at a purchase' => function ($a) { $id = asked($a); said($a, $id, 'granted', 'checkout', 'marketing', 1100); return $id; },
	'a yes set by staff' => function ($a) { $id = asked($a); said($a, $id, 'granted', 'panel', 'marketing', 1100); return $id; },
	'a yes set by staff, in the trail alone' => function ($a) { $id = asked($a); trail($id, 'update', array('opt_in' => '1'), 'panel', 1100); return $id; },
	'a yes of an import' => function ($a) { $id = asked($a); said($a, $id, 'granted', 'import', 'marketing', 1100); return $id; },
	'a yes of an application' => function ($a) { $id = asked($a); said($a, $id, 'granted', 'api', 'marketing', 1100); return $id; },
	'a yes long before' => function ($a) { said($a, 999, 'granted', 'signup', 'marketing', 500); return asked($a); },
	'an answer since' => function ($a) { $id = asked($a); said($a, $id, 'refused', 'unsubscribe', 'marketing', 1100); return $id; },
	'a subscriber who sent the form' => function ($a) { $id = contact($a); said($a, $id, 'pending', 'form', 'group:6', 1001); return $id; },
	'a subscriber of the address, asked too' => function ($a) { $other = contact($a); said($a, $other, 'pending', 'form', 'group:6', 900); return asked($a); },
	'on a mailing list' => function ($a) { $id = asked($a); db_q("INSERT INTO contacts_contact_groups_xref VALUES (" . $id . ", 6)"); return $id; },
	'in a group that is no list' => function ($a) { $id = asked($a); db_q("INSERT INTO contacts_contact_groups_xref VALUES (" . $id . ", 5)"); return $id; },
	'the two records far apart' => function ($a) { $id = contact($a); trail($id, 'create', array('opt_in' => '1')); said($a, $id, 'pending', 'form', 'group:6', 5000); return $id; },
	'made by staff' => function ($a) { $id = contact($a); trail($id, 'create', array('opt_in' => '1'), 'panel'); said($a, $id, 'pending', 'form', 'group:6', 1001); return $id; },
	'the consent log alone' => function ($a) { $id = contact($a); said($a, $id, 'pending', 'form', 'group:6', 1001); return $id; },
	'the audit trail alone' => function ($a) { $id = contact($a); trail($id, 'create', array('opt_in' => '1')); return $id; },
	'the request names another address' => function ($a) { $id = asked($a); db_q("UPDATE contacts SET email_address = 'new-" . $a . "' WHERE id = " . $id); return $id; },
	'merged with another contact' => function ($a) { $id = asked($a); trail($id, 'merge', array('merged_ids' => '77'), 'panel', 1100); return $id; },
);

function state($id)
{
	$row = db_items("SELECT opt_in, opt_in_unasked FROM contacts WHERE id = " . (int) $id)[0];

	return $row['opt_in'] . ($row['opt_in_unasked'] ? ' unasked' : '') . rtrim(' ' . db_value("SELECT status || ' ' || created_at FROM consent_log WHERE source = 'upgrade' AND contact_id = " . (int) $id));
}

function run()
{
	global $writes, $said;

	$writes = 0;
	$said = array();

	try {
		upgrade_2026_11_0_opt_in_confirmation();
	} catch (PauseNow $pause) {
		$said[] = 'pause: ' . $pause->getMessage();
	}

	return array($writes, $said);
}

$slow = false;
$out = array('empty' => run());

foreach (array('consent_log', 'audit_log', 'contacts', 'config_text', 'opt_in_unasked') as $tables) {
	$out['without'][$tables] = run()[0];
}

$tables = true;
$ids = array();

foreach ($cases as $name => $make) {
	$ids[$name] = $make('c' . count($ids) . '@example.com');
}

foreach (array('consent_log', 'opt_in_unasked') as $tables) {
	$out['without_there'][$tables] = run()[0];
}

$tables = true;
$rows = (int) db_value("SELECT COUNT(*) FROM consent_log");
$out['run'] = run();
$out['lines'] = (int) db_value("SELECT COUNT(*) FROM consent_log") - $rows;
$out['states'] = array_map('state', $ids);
$out['again'] = run();

// In portions: two contacts far apart in the log, one a pass.
db_q("DELETE FROM config_text");
$near = asked('near@example.com');
db_q("INSERT INTO consent_log (id, contact_id, channel) VALUES (20000, 0, 'cookie')");
$far = asked('far@example.com');
$slow = true;
$out['pass_1'] = array(run()[1][0], state($near), state($far));
$out['passes'] = 1;

while (((string) db_value("SELECT value FROM config_text WHERE name = 'opt_in_confirmation'") !== 'done') && ($out['passes'] < 20)) {
	run();
	$out['passes']++;
}

$out['pass_last'] = array(state($near), state($far));

echo json_encode($out);
