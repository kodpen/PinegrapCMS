<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs includes/fn/email_campaign_right.php against a small SQLite database
 * and prints what it left as JSON. A process of its own, because the test
 * runner has the real db_q().
 * Usage: php email_campaign_right_run.php <json: list of steps>; a step is
 * an SQL statement, "run" (a run of the campaign job's check), "run_sms" (the
 * general job's, for SMS campaigns) or "fail:<part of a query>" (that query
 * fails from then on).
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

$pg_right_db = new PDO('sqlite::memory:');
$pg_right_db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pg_right_db->sqliteCreateFunction('NOW', function () { return '2026-12-25 10:00:00'; });
$pg_right_fail = '';
$pg_right_told = array();

function db_q($sql, array $params = array())
{
	global $pg_right_db, $pg_right_fail;

	if (($pg_right_fail !== '') && (strpos($sql, $pg_right_fail) !== false)) {
		return false;
	}

	$statement = $pg_right_db->prepare($sql);
	$statement->execute($params);

	return $statement;
}

function pg_email_campaign_pick_rows($sql, array $params = array())
{
	$result = db_q($sql, $params);

	return $result ? $result->fetchAll(PDO::FETCH_ASSOC) : false;
}

function pg_email_campaign_right_write($sql, array $params)
{
	$result = db_q($sql, $params);

	return $result ? $result->rowCount() : -1;
}

function lang($text) { return is_array($text) ? $text['string'] : $text; }
function pg_config_text($name) { return (string) db_q('SELECT value FROM config_text WHERE name = ?', array($name))->fetchColumn(); }
function pg_config_text_save($name, $value) { return ($value === '') ? db_q('DELETE FROM config_text WHERE name = ?', array($name)) : db_q('REPLACE INTO config_text VALUES (?, ?)', array($name, $value)); }
function pg_user_id_is_disabled($id) { return (int) db_q('SELECT user_disabled_at FROM user WHERE user_id = ?', array($id))->fetchColumn() > 0; }
function pg_load_user_row($id) { return db_q('SELECT user_id AS id, user_role AS role, user_manage_emails AS manage_emails FROM user WHERE user_id = ?', array($id))->fetch(PDO::FETCH_ASSOC); }
function validate_contact_group_access($user, $group) { return ($user['role'] < 3) || ((int) db_q('SELECT COUNT(*) FROM users_contact_groups_xref WHERE user_id = ? AND contact_group_id = ?', array($user['id'], $group))->fetchColumn() > 0); }
function pg_comment_watcher_can_view($folder, $user) { return (int) $folder !== 66; }
function pg_email_campaign_hold_counts($id) { return db_q("SELECT SUM(complete = 1) AS sent, SUM(complete = 0) AS waiting FROM email_recipients WHERE email_campaign_id = ?", array($id))->fetch(PDO::FETCH_ASSOC); }
function pg_campaign_held_tell($channel, $id, $name, $maker, $late, $counts, $log_user, $reason, $scheduler) { global $pg_right_told; $pg_right_told[] = (($channel === 'sms') ? 'sms:' : '') . $id . ':' . $reason . ':' . $scheduler . ':' . $counts['sent'] . '/' . $counts['waiting']; }
function pg_campaign_held_bell_clear($channel, $id) { }
function pg_sms_campaign_audience($id) { return array('+905301234567' => 1, '+4915112345678' => 2); }

// A function of a product file, for the ones the check itself asks.
function pg_right_source($file, $name)
{
	preg_match('/^function ' . $name . '\(.*?^}/ms', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/' . $file), $match);

	return $match[0] ?? '';
}

foreach (array(
	"CREATE TABLE user (user_id INTEGER PRIMARY KEY, user_role INT, user_manage_emails TEXT DEFAULT 'no', user_disabled_at INT DEFAULT 0)",
	'CREATE TABLE users_contact_groups_xref (user_id INT, contact_group_id INT)',
	'CREATE TABLE contact_groups (id INTEGER PRIMARY KEY, kind TEXT, rules TEXT, email_subscription INT)',
	'CREATE TABLE contact_groups_email_campaigns_xref (contact_group_id INT, email_campaign_id INT, type TEXT)',
	'CREATE TABLE contact_groups_sms_campaigns_xref (contact_group_id INT, sms_campaign_id INT, type TEXT)',
	"CREATE TABLE sms_campaigns (id INTEGER PRIMARY KEY, name TEXT DEFAULT 'Hi', status TEXT DEFAULT 'ready', start_at INT DEFAULT 1000, created_by INT DEFAULT 0, updated_by INT DEFAULT 0)",
	'CREATE TABLE page (page_id INTEGER PRIMARY KEY, page_folder INT)',
	"CREATE TABLE email_campaigns (id INTEGER PRIMARY KEY, subject TEXT DEFAULT 'Hi', status TEXT DEFAULT 'ready', type TEXT DEFAULT 'manual', start_time TEXT DEFAULT '2026-12-25 09:00:00', created_user_id INT DEFAULT 0, last_modified_user_id INT DEFAULT 0, page_id INT DEFAULT 0, action TEXT DEFAULT '', action_item_id INT DEFAULT 0)",
	'CREATE TABLE email_recipients (id INTEGER PRIMARY KEY, email_campaign_id INT, complete INT DEFAULT 0)',
	'CREATE TABLE config_text (name TEXT PRIMARY KEY, value TEXT)',
) as $pg_right_table) {
	$pg_right_db->exec($pg_right_table);
}

eval(pg_right_source('auth.php', 'pg_user_email_access')
	. pg_right_source('email_campaign_pick.php', 'pg_email_campaign_pick_groups')
	. pg_right_source('email_campaign_got.php', 'pg_email_campaign_got_action')
	. pg_right_source('email_campaign_got.php', 'pg_email_campaign_got_source')
	. pg_right_source('email_campaign_got.php', 'pg_email_campaign_got_statuses')
	. pg_right_source('email_campaign_got.php', 'pg_email_campaign_got_allowed')
	. pg_right_source('campaign_hold.php', 'pg_sms_campaign_hold_counts'));

// The module without its loads and its one reader of the connection.
eval('?>' . preg_replace(array('/^require_once.*$/m', '/^function pg_email_campaign_right_write\(.*?^}/ms'), '', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/email_campaign_right.php')));

$pg_right_answers = array();

foreach ((array) json_decode((string) $argv[1], true) as $pg_right_step) {
	if ($pg_right_step === 'run') {
		pg_campaign_held_reasons_prune('email');
		$pg_right_answers[] = pg_email_campaigns_hold_without_right('job');
	} elseif ($pg_right_step === 'run_sms') {
		pg_campaign_held_reasons_prune('sms');
		$pg_right_answers[] = pg_sms_campaigns_hold_without_right(2000, 'job');
	} elseif (strpos($pg_right_step, 'fail:') === 0) {
		$pg_right_fail = substr($pg_right_step, 5);
	} else {
		$pg_right_db->exec($pg_right_step);
	}
}

$pg_right_fail = '';

echo json_encode(array(
	'answers' => $pg_right_answers,
	'status' => db_q('SELECT id, status FROM email_campaigns ORDER BY id')->fetchAll(PDO::FETCH_KEY_PAIR),
	'sms' => db_q('SELECT id, status FROM sms_campaigns ORDER BY id')->fetchAll(PDO::FETCH_KEY_PAIR),
	'kept' => db_q('SELECT name, value FROM config_text ORDER BY name')->fetchAll(PDO::FETCH_KEY_PAIR),
	'told' => $pg_right_told,
));
