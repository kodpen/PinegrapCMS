<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Gives accounts a contact of their own (includes/fn/user_own_contact.php) on
 * a site in memory, beside the consent writers of Create Contact, and prints
 * what became of each case as JSON.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

// Its tables, database functions and consent writers; its answers are not
// this script's.
ob_start();
require(__DIR__ . '/create_contact_opt_in_run.php');
ob_end_clean();

foreach (array(
	'UNIX_TIMESTAMP' => function () { return 2000; },
	'CONCAT' => function () { return implode('', func_get_args()); },
	'MD5' => 'md5',
	'DATABASE' => function () { return 'shop'; },
	'GET_LOCK' => function ($name, $wait) { return empty($GLOBALS['busy']) ? 1 : 0; },
	'RELEASE_LOCK' => function ($name) { return 1; },
) as $name => $does) {
	// PDO's own sqliteCreateFunction() is deprecated from PHP 8.5 on.
	$pdo->{method_exists($pdo, 'createFunction') ? 'createFunction' : 'sqliteCreateFunction'}($name, $does);
}

$pdo->exec("ALTER TABLE contacts ADD COLUMN user INTEGER");
$pdo->exec("ALTER TABLE contacts ADD COLUMN timestamp INTEGER");
$pdo->exec("CREATE TABLE user (user_id INTEGER, user_username TEXT, user_email TEXT, user_contact INTEGER, user_user INTEGER, user_timestamp INTEGER)");
$pdo->exec("CREATE TABLE erp_accounts (id INTEGER, contact_id INTEGER)");

function db_values($sql) { return array_map('current', db_items($sql)); }
function pg_contact_account($id) { return array('state' => db_value("SELECT id FROM erp_accounts WHERE contact_id = '" . (int) $id . "'") ? 'theirs' : 'none'); }
function pg_audit_fetch($table, $id) { return array('id' => $id); }
function pg_audit_record($action, $table, $id, $before = null) { $GLOBALS['steps'][] = $action . ' ' . $table; }
function pg_announce_contact_created($id) { $GLOBALS['steps'][] = 'announced'; }

require(__DIR__ . '/stand_in_files.php');
pg_test_stand_in_files(array('/includes/fn/contact_account.php'));
$source = str_replace("\r", '', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/user_own_contact.php'));
eval(str_replace(array('<?php', PG_TEST_CONTACT_NUMBER_LOAD), '', $source));

// Contact 1 is of the accounts 5 (ada@example.com) and 6 (cem@example.com).
function pair()
{
	foreach (array('contacts', 'consent_log', 'user', 'erp_accounts') as $table) {
		db('DELETE FROM ' . $table);
	}

	on_file(1, 'ada@example.com', 1);
	db("INSERT INTO user (user_id, user_username, user_email, user_contact) VALUES (5, 'ada', 'ada@example.com', 1), (6, 'cem', 'cem@example.com', 1), (7, 'own', 'own@example.com', 2), (8, 'none', 'none@example.com', 0)");
	on_file(2, 'own@example.com', 1);
	$GLOBALS['steps'] = array();
	$GLOBALS['busy'] = false;
}

function give($user_id)
{
	$given = pg_user_own_contact_give($user_id, 9);
	$contact = db_item("SELECT email_address, opt_in, opt_in_unasked, user FROM contacts WHERE id = '" . (int) $given['contact_id'] . "'");

	return array(
		'left'     => (int) $given['left_contact_id'],
		'moved'    => ($given['contact_id'] > 0) && ((int) db_value("SELECT user_contact FROM user WHERE user_id = '" . $user_id . "'") === (int) $given['contact_id']),
		'contact'  => $contact ? array($contact['email_address'], (int) $contact['opt_in'], (int) $contact['opt_in_unasked'], (int) $contact['user']) : null,
		'on_file'  => array_map('intval', db_values('SELECT opt_in FROM contacts WHERE id < 3 ORDER BY id')),
		'contacts' => (int) db_value('SELECT COUNT(*) FROM contacts'),
		'steps'    => implode(', ', $GLOBALS['steps']),
	);
}

$own = array();

pair();
$own['shared'] = array_map('pg_user_shared_contact', array(5, 6, 7, 8, 99));
db('INSERT INTO erp_accounts VALUES (1, 1)');
$own['erp'] = pg_user_shared_contact(5)['erp'];

pair();
$own['lower'] = give(5);
$own['again'] = give(5);
$own['the other one'] = give(6);

pair();
$own['higher'] = give(6);

pair();
$own['alone'] = array(give(7), give(8), give(99));

// The address refused: on the contact it leaves, or only in the consent log.
pair();
db('UPDATE contacts SET opt_in = 0 WHERE id = 1');
$own['refused on file'] = give(5);

// The address holds a refusal and, on the contact it leaves, a yes.
pair();
on_file(3, 'ada@example.com', 0);
$own['refused and agreed'] = give(5);

// Create Contact: an account whose contact is gone, its address refused or not.
pair();
$id = pg_user_contact_make(8, 'none@example.com', 9);
$own['created'] = array(array_map('intval', db_item("SELECT opt_in, opt_in_unasked FROM contacts WHERE id = '" . $id . "'")), implode(', ', $steps));
pair();
on_file(3, 'none@example.com', 0);
on_file(4, 'none@example.com', 1);
$id = pg_user_contact_make(8, 'none@example.com', 9);
$own['created, refused'] = array(array_map('intval', db_item("SELECT opt_in, opt_in_unasked FROM contacts WHERE id = '" . $id . "'")), implode(', ', $steps), (int) db_value('SELECT opt_in FROM contacts WHERE id = 4'));

pair();
said('cem@example.com', 'refused', 'unsubscribe', 900);
$own['refused in the log'] = give(6);

pair();
$GLOBALS['busy'] = true;
$own['busy'] = give(5);

echo json_encode($own);
