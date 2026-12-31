<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The press of a form's confirmation link as includes/fn/form_join_mail.php
 * hears it, against a small SQLite database; prints the mails made as JSON
 * ("group purpose"). A process of its own, because the test runner has
 * the real db().
 * Usage: php form_join_mail_run.php <json: group (the link's), joined,
 * profiles ("group purpose"), made (mails there before), sql (changes to the
 * record it starts with)>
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
define('REGISTRATION_CONTACT_GROUP_ID', 5);
define('MEMBERSHIP_CONTACT_GROUP_ID', 7);

if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
	echo json_encode(array('skipped' => true));
	exit;
}

$pg_jm = json_decode((string) $argv[1], true) + array('group' => 6, 'joined' => true, 'profiles' => array(), 'made' => array(), 'sql' => '');
$pg_jm_db = new PDO('sqlite::memory:');
$pg_jm_db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pg_jm_now = time();

// Contact 9 sent form 31 an hour ago: it opened an account and made a member.
$pg_jm_db->exec("CREATE TABLE contacts (id INTEGER, email_address TEXT, opt_in INTEGER, member_id TEXT);
	CREATE TABLE contact_groups (id INTEGER, email_subscription INTEGER);
	CREATE TABLE contacts_contact_groups_xref (contact_id INTEGER, contact_group_id INTEGER);
	CREATE TABLE opt_in (contact_id INTEGER, contact_group_id INTEGER, opt_in INTEGER);
	CREATE TABLE user (user_id INTEGER, user_created INTEGER);
	CREATE TABLE forms (id INTEGER, page_id INTEGER, contact_id INTEGER, user_id INTEGER, reference_code TEXT, submitted_timestamp INTEGER, paid_at INTEGER);
	CREATE TABLE custom_form_pages (page_id INTEGER, double_opt_in INTEGER, auto_registration INTEGER, membership INTEGER, contact_group_id INTEGER);
	CREATE TABLE email_campaign_profiles (enabled INTEGER, action TEXT, action_item_id INTEGER, purpose TEXT);
	CREATE TABLE email_campaigns (id INTEGER PRIMARY KEY, action TEXT, action_item_id INTEGER, purpose TEXT);
	CREATE TABLE email_recipients (email_campaign_id INTEGER, contact_id INTEGER);
	INSERT INTO contacts VALUES (9, 'ada@example.com', 1, 'AB12');
	INSERT INTO contact_groups VALUES (5, 0), (6, 1), (7, 0);
	INSERT INTO contacts_contact_groups_xref VALUES (9, 5), (9, 6), (9, 7);
	INSERT INTO user VALUES (3, " . ($pg_jm_now - 3600) . ");
	INSERT INTO forms VALUES (31, 4, 9, 3, 'AB12', " . ($pg_jm_now - 3600) . ", 0);
	INSERT INTO custom_form_pages VALUES (4, 1, 1, 1, 6);" . $pg_jm['sql']);

function db_items($sql) { global $pg_jm_db; return $pg_jm_db->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_values($sql) { return array_map('current', db_items($sql)); }
function db_value($sql) { $values = db_values($sql); return $values ? $values[0] : null; }
function pg_schema_has($table, $column = '') { return true; }
function pg_form_payment_ready() { return true; }
function pg_fs_ttl() { return 604800; }
require_once(__DIR__ . '/contact_since_none.php');
function pg_email_address_outer_sql($column, $outer, $id) { return $column . ' = ' . $outer; }

function jm_mail($group_id, $purpose)
{
	global $pg_jm_db;

	$pg_jm_db->exec("INSERT INTO email_campaigns (action, action_item_id, purpose) VALUES ('contact_group_joined', " . (int) $group_id . ", '" . $purpose . "')");
	$pg_jm_db->exec('INSERT INTO email_recipients VALUES (' . (int) $pg_jm_db->lastInsertId() . ', 9)');
}

// Mails every enabled profile of the action, of the asked purpose.
function create_auto_email_campaigns($properties)
{
	foreach (db_values("SELECT purpose FROM email_campaign_profiles WHERE (enabled = 1) AND (action = '" . $properties['action'] . "') AND (action_item_id = '" . (int) $properties['action_item_id'] . "') AND (purpose = '" . $properties['purpose'] . "')") as $purpose) {
		jm_mail($properties['action_item_id'], $purpose);
	}
}

foreach ($pg_jm['profiles'] as $pg_jm_profile) {
	list($pg_jm_group, $pg_jm_purpose) = explode(' ', $pg_jm_profile);
	$pg_jm_db->exec("INSERT INTO email_campaign_profiles VALUES (1, 'contact_group_joined', " . (int) $pg_jm_group . ", '" . $pg_jm_purpose . "')");
}

foreach ($pg_jm['made'] as $pg_jm_made) {
	jm_mail((int) $pg_jm_made, explode(' ', $pg_jm_made)[1]);
}

preg_match('/^function pg_contact_group_joined_campaign_calls\(.*?^}/ms', str_replace("\r", '', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/mail.php')), $pg_jm_found);
eval($pg_jm_found[0]);
require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_join_mail.php');

pg_form_join_mail_make_up(9, $pg_jm['group'], $pg_jm['joined']);

echo json_encode(array('mails' => db_values("SELECT action_item_id || ' ' || purpose FROM email_campaigns ORDER BY id")));
