<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs readers of a contact number that was given again over an in-memory
 * SQLite database and prints what they answer as JSON. A process of its own,
 * because the test runner has the real db() family.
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
define('ENCRYPTION_KEY', 'a key of the test');

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$asked = 0;

function _run($sql) { global $pdo, $asked; $asked++; return $pdo->query($sql); }
function db_items($sql) { return _run($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_values($sql) { return _run($sql)->fetchAll(PDO::FETCH_COLUMN); }
function db_value($sql) { return _run($sql)->fetchColumn(); }
function e($text) { return str_replace("'", "''", (string) $text); }
function pg_audit_ready() { return true; }
function pg_config_text($name) { return ''; }
function pg_config_text_save($name, $value) { return true; }
function pg_schema_has($table, $column = null) { return true; }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function pg_email_one_spelling($email) { return (string) $email; }
function pg_consent_category_letters() { return array(); }

require(PG_FUNCTIONS_DIR . '/includes/fn/contact_number_since.php');
require(PG_FUNCTIONS_DIR . '/includes/fn/privacy.php');

$pdo->exec("CREATE TABLE audit_log (id INTEGER PRIMARY KEY, created_at INT, entity_type TEXT, entity_id INT, action TEXT, label TEXT, before_json TEXT, after_json TEXT)");
$pdo->exec("CREATE TABLE contacts (id INT, email_address TEXT, first_name TEXT, last_name TEXT)");
$pdo->exec("CREATE TABLE consent_log (id INTEGER PRIMARY KEY, created_at INT, person_token TEXT, user_id INT, contact_id INT, channel TEXT, purpose TEXT, status TEXT, source TEXT, ip TEXT, user_agent TEXT)");

// 7 was Ada's until 500 and is Bora's since; 8 has been Cem's all along.
$pdo->exec("INSERT INTO audit_log (created_at, entity_type, entity_id, action, label, before_json) VALUES (500, 'contact', 7, 'delete', 'ada@example.test', '{\"first_name\":\"Ada\"}')");
$pdo->exec("INSERT INTO contacts VALUES (7, 'bora@example.test', 'Bora', 'New'), (8, 'cem@example.test', 'Cem', 'Same')");

$row = $pdo->prepare('INSERT INTO consent_log (created_at, person_token, user_id, contact_id, channel, purpose, status, source) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');

foreach (array(
	array(100, pg_privacy_person_token('ada@example.test'), 0, 7, 'sms', 'marketing', 'granted', 'form'),
	array(110, '', 0, 7, 'email', 'group:3', 'refused', 'form'),
	array(120, pg_privacy_person_token('bora@example.test'), 0, 7, 'email', 'marketing', 'granted', 'form'),
	array(130, '', 9, 7, 'contract', 'terms', 'granted', 'checkout'),
	array(100, '', 0, 8, 'sms', 'marketing', 'granted', 'form'),
) as $values) {
	$row->execute($values);
}

$answers = function (array $person) {
	return array_map(function ($one) {
		return $one['status'];
	}, pg_consent_log_current(pg_consent_log_rows($person)));
};
$bora = array('email' => 'bora@example.test', 'user_id' => 9, 'contact_id' => 7);
$out = array(
	'bora'    => $answers($bora),
	'by_id'   => $answers(array('contact_id' => 7)),
	'changes' => pg_consent_log_changes(pg_consent_log_current(pg_consent_log_rows($bora)), array('sms:marketing' => true)),
	'cem'     => $answers(array('contact_id' => 8)),
);

$row->execute(array(600, '', 0, 7, 'sms', 'marketing', 'granted', 'form'));
$out['since'] = $answers(array('contact_id' => 7));
$asked = 0;
pg_consent_log_rows(array('contact_id' => 8));
$out['asked'] = $asked;

// A merge of 7 into another contact: what stays with its earlier holder.
require(PG_FUNCTIONS_DIR . '/includes/fn/contact_merge_move.php');

function pg_contact_holders()
{
	return array(
		'orders'        => array('column' => 'contact_id', 'merge' => 'move'),
		'ws_channels'   => array('column' => 'contact_id', 'merge' => 'move'),
		'lead_browsers' => array('column' => 'contact_id', 'merge' => 'move'),
		'lead_visits'   => array('column' => 'contact_id', 'merge' => 'move'),
	);
}

$pdo->exec("CREATE TABLE orders (id INT, contact_id INT, order_date INT)");
$pdo->exec("CREATE TABLE ws_channels (id INT, contact_id INT, created_at INT)");
$pdo->exec("CREATE TABLE ws_messages (channel_id INT, kind TEXT, sender_kind TEXT, body TEXT, created_at INT)");
$pdo->exec("CREATE TABLE lead_browsers (id INT, contact_id INT, tied_at INT, created_at INT)");
$pdo->exec("CREATE TABLE lead_visits (id INT, browser_id INT, contact_id INT, started_at INT)");
$pdo->exec("CREATE TABLE contact_journey (contact_id INT, kind INT, at INT, visit_id INT)");
$pdo->exec("INSERT INTO orders VALUES (1, 7, 300), (2, 7, 700), (3, 8, 300)");
$pdo->exec("INSERT INTO ws_channels VALUES (11, 7, 300), (12, 7, 300), (13, 7, 700)");
$pdo->exec("INSERT INTO ws_messages VALUES (12, 'system', 'system', '<@user:1> tied this channel to <#contact:7>.', 600)");
$pdo->exec("INSERT INTO lead_browsers VALUES (21, 7, 100, 50), (22, 7, 650, 50)");
$pdo->exec("INSERT INTO lead_visits VALUES (31, 21, 7, 300), (32, 21, 7, 700), (33, 22, 7, 300)");
$out['stays'] = array_map(function ($entry) {
	return $entry['ids'];
}, pg_contact_merge_left(array(7)));
$out['stays_never_again'] = pg_contact_merge_left(array(8));

// Lead sources: Ada was a lead at 200 and never bought; Bora is a lead since
// 700 and a customer since 800. Cem's second lead row is no second lead.
require(PG_FUNCTIONS_DIR . '/includes/fn/lead_touch.php');

function pg_lead_ready() { return true; }

$pdo->exec("DROP TABLE contact_journey");
$pdo->exec("DROP TABLE lead_visits");
$pdo->exec("CREATE TABLE contact_journey (id INTEGER PRIMARY KEY, contact_id INT, kind INT, at INT, visit_id INT, ref_id INT, detail TEXT, first_visit_id INT, last_visit_id INT)");
$pdo->exec("CREATE TABLE lead_visits (id INT, contact_id INT, channel TEXT, campaign TEXT, landing_page TEXT)");
$pdo->exec("INSERT INTO lead_visits VALUES (1, 7, 'email', '', ''), (2, 7, 'direct', '', ''), (3, 8, 'social', '', '')");
$pdo->exec("INSERT INTO contact_journey (contact_id, kind, at, ref_id, detail, first_visit_id, last_visit_id) VALUES
	(7, 3, 200, 0, 'form', 1, 1), (7, 3, 700, 0, 'form', 2, 2), (7, 3, 900, 0, 'form', 1, 1), (7, 4, 800, 0, 'invoice', 2, 2), (8, 3, 200, 0, 'form', 3, 3), (8, 3, 700, 0, 'form', 1, 1)");
$out['sources'] = array_map(function ($row) {
	return array($row['kind'], $row['channel'], $row['converted']);
}, pg_lead_sources_read(0, 1000, 'first'));
sort($out['sources']);

// The orders that hold a contact's deletion: the query as it is asked.
define('ERP_ENABLED', true);

function erp_order_to_invoice_sql($which) { return "(orders.order_date > 0)"; }
function _asked_items($sql) { $GLOBALS['sql'] = $sql; return array(); }

preg_match('/^function pg_contact_orders_to_invoice\(.*?^\}$/ms', str_replace("\r", '', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/contacts.php')), $found);
eval(preg_replace(array('/^\s*require_once\(.*$/m', '/db_items\(/'), array('', '_asked_items('), $found[0]));
$out['waiting'] = array();

foreach (array(array(7), array(8)) as $ids) {
	pg_contact_orders_to_invoice($ids);
	preg_match('/\bWHERE (.*)\bGROUP BY/s', $sql, $where);
	$out['waiting'][] = array_map('intval', db_values('SELECT id FROM orders WHERE ' . $where[1] . ' ORDER BY id'));
}

echo json_encode($out);
