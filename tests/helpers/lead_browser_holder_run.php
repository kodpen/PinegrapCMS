<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs the visitor journey's store (includes/fn/lead_journey_store.php) over
 * an in-memory SQLite database: page views, ties and a refusal of browsers
 * whose contact is there, gone, back or somebody else now. Prints JSON.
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
$_SESSION = array();

function db_q($sql, $values = array()) { global $pdo, $asked; $asked++; $run = $pdo->prepare(str_replace('INSERT IGNORE', 'INSERT OR IGNORE', $sql)); $run->execute($values); return $run; }
function db_items($sql) { return db_q($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_values($sql) { return db_q($sql)->fetchAll(PDO::FETCH_COLUMN); }
function db_value($sql) { return db_q($sql)->fetchColumn(); }
function _row($result) { $row = $result->fetch(PDO::FETCH_ASSOC); return $row ? $row : null; }
function _last_id() { return (int) $GLOBALS['pdo']->lastInsertId(); }
function e($text) { return str_replace("'", "''", (string) $text); }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function pg_schema_has($table, $column = null) { return true; }
function pg_config_text($name) { return ''; }
function pg_config_text_save($name, $value) { return true; }
function pg_email_one_spelling($email) { return (string) $email; }
function pg_consent_enabled() { return true; }
function pg_consent_choices() { return array('marketing' => $GLOBALS['yes']); }
function pg_ad_conversion_marketing_refused($changes) { return true; }
function pg_lead_keep_months() { return 13; }
function pg_visitor_channel($visit, $flag) { return 'direct'; }

$yes = true;
$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/lead_journey_store.php');
eval('?>' . str_replace(array('mysqli_fetch_assoc(', 'mysqli_insert_id(db::$con)'), array('_row(', '_last_id()'), $source));

foreach (array(
	'audit_log' => 'id INTEGER PRIMARY KEY, created_at INT, entity_type TEXT, entity_id INT, action TEXT, label TEXT, before_json TEXT, after_json TEXT',
	'contacts' => 'id INT, email_address TEXT, first_name TEXT, last_name TEXT',
	'visitors' => 'id INT, referring_host_name TEXT, referring_search_engine TEXT, tracking_code TEXT, utm_medium TEXT, utm_campaign TEXT',
	'lead_browsers' => 'id INTEGER PRIMARY KEY, key_hash TEXT UNIQUE, contact_id INT, consent_at INT, tied_at INT, last_seen_at INT, created_at INT',
	'lead_visits' => 'id INTEGER PRIMARY KEY, browser_id INT, contact_id INT, visitor_id INT, started_at INT, channel TEXT, campaign TEXT, referrer_host TEXT, landing_page TEXT, pages TEXT',
	'contact_journey' => 'id INTEGER PRIMARY KEY, contact_id INT, kind INT, at INT, visit_id INT, ref_id INT, detail TEXT, first_visit_id INT, last_visit_id INT',
) as $table => $columns) {
	$pdo->exec('CREATE TABLE ' . $table . ' (' . $columns . ')');
}

$pdo->exec("INSERT INTO visitors (id) VALUES (1)");
// 5 is there and never was anybody else's; 6 is gone; 7 was Ada's until 500
// and is Bora's; 8 was deleted at 500 and is the same person's again.
$pdo->exec("INSERT INTO contacts VALUES (5, 'cem@example.test', 'Cem', ''), (7, 'bora@example.test', 'Bora', ''), (8, 'eve@example.test', 'Eve', 'Back'), (12, 'ada@example.test', 'Ada', '')");
$pdo->exec("INSERT INTO audit_log (created_at, entity_type, entity_id, action, label, before_json) VALUES
	(500, 'contact', 6, 'delete', 'dan@example.test', '{}'), (500, 'contact', 7, 'delete', 'ada@example.test', '{\"first_name\":\"Ada\"}'), (500, 'contact', 8, 'delete', 'eve@example.test', '{\"first_name\":\"Eve\",\"last_name\":\"Back\"}')");

$browsers = array('there' => array(5, 100), 'gone' => array(6, 100), 'earlier' => array(7, 100), 'since' => array(7, 600), 'back' => array(8, 100), 'nobody' => array(0, 0));
$keys = array();

foreach ($browsers as $name => $browser) {
	$keys[$name] = hash('sha256', 'the key of ' . $name);
	db_q('INSERT INTO lead_browsers (key_hash, contact_id, consent_at, tied_at, last_seen_at, created_at) VALUES (?, ?, 50, ?, 100, 50)', array(pg_lead_key_hash($keys[$name]), $browser[0], $browser[1]));
}

/** A first page of a visit and a second one; what they cost. */
function visit($name)
{
	global $keys, $asked;
	$_COOKIE[PG_LEAD_COOKIE] = $keys[$name];
	pg_lead_session_store(null);
	$asked = 0;
	view(1, 'home');
	$first = $asked;
	$asked = 0;
	view(1, 'shop');

	return array(newest(), $first, $asked);
}

/** pg_lead_page_view() without the browser a request keeps for its own. */
function view($visitor, $page)
{
	static $code = null;
	$name = 'pg_lead_page_view_again';

	if ($code === null) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/lead_journey_store.php');
		preg_match('/^function pg_lead_page_view\(.*?^\}$/ms', $source, $code);
		eval(str_replace(array('function pg_lead_page_view(', 'pg_lead_request_browser()', 'mysqli_fetch_assoc(', 'mysqli_insert_id(db::$con)'),
			array('function ' . $name . '(', 'pg_lead_browser_sync(time())', '_row(', '_last_id()'), $code[0]));
	}

	$name($visitor, $page);
}

function newest() { return (int) db_value('SELECT contact_id FROM lead_visits ORDER BY id DESC LIMIT 1'); }

$out = array();

foreach (array_keys($browsers) as $name) {
	$out['visit'][$name] = visit($name);
}

// A refusal takes the visits no contact holds: those made since it went.
visit('gone');
$yes = false;
pg_lead_consent_changed(array());
$out['refused'] = array((int) db_value('SELECT COUNT(*) FROM lead_visits WHERE browser_id = 2'), (int) db_value('SELECT COUNT(*) FROM lead_browsers WHERE id = 2'));
$yes = true;

// The new holder of a number acts on a browser its earlier holder left.
visit('earlier');
$out['tied'] = array(pg_lead_tie('sign_in', 7), pg_lead_tie('sign_in', 7), newest(), visit('earlier')[0]);
$out['kept'] = array();

foreach (array(600, 100) as $index => $made) {
	db_q('INSERT INTO lead_browsers (key_hash, contact_id, consent_at, tied_at, last_seen_at, created_at) VALUES (?, 7, 50, 0, 100, ?)', array('undated ' . $index, $made));
	$out['kept'][] = pg_lead_browser_find('undated ' . $index)['contact_id'];
}

echo json_encode($out);
