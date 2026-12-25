<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs includes/fn/email_campaign_pick.php against a small SQLite database
 * and prints the answers and the recipient rows left as JSON. A process of
 * its own, because the test runner has the real db_q(). The rules of a group
 * are stood in for by a row of rule_people for each contact they select now.
 * Usage: php email_campaign_pick_run.php <json: list of steps>; a step is
 * {"sql": "..."}, {"call": name, "args": []} or {"fail": "part of a query"}.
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

$pg_pick_db = new PDO('sqlite::memory:');
$pg_pick_db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pg_pick_db->sqliteCreateFunction('NOW', function () { return '2026-12-25 10:00:00'; });
$pg_pick_db->sqliteCreateFunction('UNIX_TIMESTAMP', 'time');
$pg_pick_fail = '';
$pg_pick_lock = 1;
$pg_pick_log = array();
$pg_pick_worked_out = array();

function db_q($sql, array $params = array())
{
	global $pg_pick_db, $pg_pick_fail;

	if (($pg_pick_fail !== '') && (strpos($sql, $pg_pick_fail) !== false)) {
		return false;
	}

	if ($sql === 'START TRANSACTION') {
		return $pg_pick_db->beginTransaction();
	}

	if (($sql === 'COMMIT') || ($sql === 'ROLLBACK')) {
		return ($sql === 'COMMIT') ? $pg_pick_db->commit() : $pg_pick_db->rollBack();
	}

	$statement = $pg_pick_db->prepare($sql);
	$statement->execute($params);

	return $statement;
}

function db_value($sql)
{
	global $pg_pick_lock;

	if (strpos($sql, '_LOCK(') !== false) {
		return $pg_pick_lock;
	}

	$value = db_q($sql)->fetchColumn();

	return ($value === false) ? null : $value;
}

function pg_email_campaign_pick_rows($sql, array $params = array())
{
	$result = db_q($sql, $params);

	return $result ? $result->fetchAll(PDO::FETCH_ASSOC) : false;
}

function e($value) { return addslashes((string) $value); }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function pg_format_number($number, $decimals) { return (string) $number; }
function log_activity($text, $user) { global $pg_pick_log; $pg_pick_log[] = $text; }
function pg_email_retry_ready() { return true; }
function pg_base_move_waits($part) { return false; }
function pg_config_text_save($name, $value) { return ($value === '') ? db_q('DELETE FROM config_text WHERE name = ?', array($name)) : db_q('INSERT INTO config_text VALUES (?, ?)', array($name, $value)); }

function pg_audience_ready() { return true; }
function pg_audience_dynamic_group_ids() { return pg_audience_ids("SELECT id FROM contact_groups WHERE kind = 'dynamic'", array()); }
function pg_audience_dynamic_rules() { return db_q("SELECT id, rules FROM contact_groups WHERE kind = 'dynamic'")->fetchAll(PDO::FETCH_KEY_PAIR); }
function pg_audience_rules_refs($rules) { return array('contact_group' => array()); }
// Stores who the rules select now as the group's members, as the pass does.
function pg_audience_recompute($id, $budget)
{
	global $pg_pick_worked_out;
	$pg_pick_worked_out[] = (int) $id;
	db_q("DELETE FROM contacts_contact_groups_xref WHERE contact_group_id = ? AND source = 'rule'", array($id));
	db_q("INSERT INTO contacts_contact_groups_xref SELECT rule_people.contact_id, contact_groups.id, 'rule' FROM contact_groups INNER JOIN rule_people ON rule_people.rule = contact_groups.rules WHERE contact_groups.id = ?", array($id));
	db_q('UPDATE contact_groups SET computed_at = ? WHERE id = ?', array(time(), $id));

	return array('done' => true);
}
function pg_email_address_sql($column, $address) { return $column . " = '" . $address . "'"; }
function db_item($sql) { return db_q($sql)->fetch(PDO::FETCH_ASSOC); }

// What the job does with the recipients the pick left: one who opted out
// since is dropped.
function send_check()
{
	foreach (db_q('SELECT * FROM email_recipients ORDER BY id')->fetchAll(PDO::FETCH_ASSOC) as $row) {
		if (pg_email_campaign_recipient_opted_out($row['email_campaign_id'], 'manual', $row['contact_id'], $row['email_address'])) {
			db_q('DELETE FROM email_recipients WHERE id = ?', array($row['id']));
		}
	}
}
function pg_audience_page_end($after) { return ($after === 0) ? array('upto' => 3, 'last' => false) : array('upto' => 4294967295, 'last' => true); }
function pg_audience_ids($sql, array $params) { $result = db_q($sql, $params); return $result ? array_map('intval', $result->fetchAll(PDO::FETCH_COLUMN)) : null; }
function pg_audience_sql_page($rules, $after, $upto, $now) { return array('sql' => 'SELECT contact_id FROM rule_people WHERE rule = ? AND contact_id > ? AND contact_id <= ?', 'params' => array($rules, $after, $upto)); }

foreach (array(
	'CREATE TABLE contacts (id INTEGER PRIMARY KEY, email_address TEXT, opt_in INT)',
	'CREATE TABLE opt_in (contact_id INT, contact_group_id INT, opt_in INT)',
	'CREATE TABLE contact_groups (id INTEGER PRIMARY KEY, kind TEXT, rules TEXT, email_subscription INT, compute_cursor INT DEFAULT 0, computed_at INT DEFAULT 0)',
	'CREATE TABLE contacts_contact_groups_xref (contact_id INT, contact_group_id INT, source TEXT)',
	'CREATE TABLE contact_groups_email_campaigns_xref (contact_group_id INT, email_campaign_id INT, type TEXT)',
	"CREATE TABLE email_campaigns (id INTEGER PRIMARY KEY, subject TEXT DEFAULT 'Hi', purpose TEXT DEFAULT 'commercial', status TEXT DEFAULT 'paused', type TEXT DEFAULT 'manual', start_time TEXT DEFAULT '2026-12-25 09:00:00', action TEXT DEFAULT '', action_item_id INT DEFAULT 0)",
	"CREATE TABLE email_recipients (id INTEGER PRIMARY KEY, email_campaign_id INT, email_address TEXT, contact_id INT, complete INT DEFAULT 0, claimed_at INT DEFAULT 0, claim_token TEXT DEFAULT '', next_attempt_at INT DEFAULT 0)",
	'CREATE TABLE config_text (name TEXT PRIMARY KEY, value TEXT)',
	'CREATE TABLE rule_people (rule TEXT, contact_id INT)',
) as $pg_pick_table) {
	$pg_pick_db->exec($pg_pick_table);
}

require(PG_FUNCTIONS_DIR . '/includes/fn/email_campaign_send.php');

// The module without its one reader of a mysqli result.
eval('?>' . preg_replace('/^function pg_email_campaign_pick_rows\(.*?^}/ms', '', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/email_campaign_pick.php')));

$pg_pick_answers = array();

foreach ((array) json_decode((string) $argv[1], true) as $pg_pick_step) {
	if (isset($pg_pick_step['sql'])) {
		$pg_pick_db->exec($pg_pick_step['sql']);
	} elseif (isset($pg_pick_step['lock'])) {
		$pg_pick_lock = $pg_pick_step['lock'];
	} elseif (isset($pg_pick_step['fail'])) {
		$pg_pick_fail = $pg_pick_step['fail'];
	} elseif ($pg_pick_step['call'] === 'claim') {
		$pg_pick_ids = pg_audience_ids('SELECT id FROM email_recipients', array());
		$pg_pick_answers[] = db_q(pg_email_campaign_claim_query($pg_pick_ids, 'abc'))->rowCount();
	} else {
		$pg_pick_answers[] = call_user_func_array($pg_pick_step['call'], $pg_pick_step['args']);
	}
}

echo json_encode(array(
	'answers' => $pg_pick_answers,
	'rows' => db_q('SELECT email_address FROM email_recipients ORDER BY email_address')->fetchAll(PDO::FETCH_COLUMN),
	'marks' => db_q("SELECT email_address, claim_token FROM email_recipients WHERE claim_token LIKE 'pick%'")->fetchAll(PDO::FETCH_KEY_PAIR),
	'kept' => (int) db_q('SELECT COUNT(*) FROM config_text')->fetchColumn(),
	'log' => $pg_pick_log,
	'worked_out' => $pg_pick_worked_out,
));
