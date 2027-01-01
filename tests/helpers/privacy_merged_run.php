<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs what a personal data request takes once contacts were merged, over an
 * in-memory SQLite copy of the tables: the erasure's conditions, the export's
 * and what waits in a queue. Prints the ids as JSON. The functions are read
 * from their files and declared in a namespace, where stand-ins take the
 * place of the db() family. A process of its own, because the test runner has
 * the real ones.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

namespace PgPrivacyMerged;

if (PHP_SAPI !== 'cli') {
	exit;
}

$root = dirname(dirname(__DIR__)) . '/pinegrap';
define('ENCRYPTION_KEY', 'a key for the test');
define('PG_TEST_RUNNER', true);
require_once $root . '/functions.php';
require_once(__DIR__ . '/sqlite.php');

class state { public static $pdo; }

// --- stand-ins ---------------------------------------------------------------

function ask($sql) { return state::$pdo->query(str_replace('AS BINARY)', 'AS BLOB)', $sql)); }
function db_items($sql) { return ask($sql)->fetchAll(\PDO::FETCH_ASSOC); }
function db_values($sql) { return ask($sql)->fetchAll(\PDO::FETCH_COLUMN); }
function db_value($sql) { return ask($sql)->fetchColumn(); }
function e($value) { return str_replace("'", "''", (string) $value); }
function pg_schema_has($table, $column = null) { $columns = state::$pdo->query("PRAGMA table_info('" . $table . "')")->fetchAll(\PDO::FETCH_COLUMN, 1); return $columns && (($column === null) || in_array($column, $columns, true)); }
function pg_audit_ready() { return true; }
function pg_config_text($key) { return ''; }
function pg_email_one_spelling($address) { return (string) $address; }
function pg_email_spellings(array $addresses) { return array_map('mb_strtolower', $addresses); }
function pg_email_addresses_sql($column, array $addresses) { return $column . " IN ('" . implode("', '", array_map(__NAMESPACE__ . '\\e', $addresses)) . "')"; }
function pg_mail_bounce_spellings_of($addresses) { return $addresses; }
function pg_feedback_person_hashes(array $people) { return array_map('sha1', array_map('strval', $people)); }
function pg_privacy_normalize_actor($actor) { return (string) $actor; }
function pg_privacy_member_accounts(array $ids) { return array(); }
function pg_coll_ready() { return false; }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function pg_sms_number_sql($column) { return 'PLAIN(' . $column . ')'; }

// --- the product's functions -------------------------------------------------

require_once($root . '/includes/fn/sms.php');
require_once($root . '/includes/fn/person_marks.php');
require_once($root . '/includes/fn/application_repeats.php');
\pg_sms_site_country('DE');

$declared = array();

foreach (array(
	'privacy.php' => array('pg_privacy_normalize_email', 'pg_privacy_person_token', 'pg_privacy_is_person_token', 'pg_privacy_erase_where', 'pg_privacy_erase_named_orders_where', 'pg_privacy_erase_order_ids'),
	'privacy_export.php' => array('pg_privacy_export_seed', 'pg_privacy_export_merge', 'pg_privacy_export_is_empty', 'pg_privacy_export_find', '_pg_privacy_export_users', 'pg_privacy_export_phones',
		'pg_privacy_export_orders_where', 'pg_privacy_export_forms_where', '_pg_privacy_export_in', '_pg_privacy_export_any', '_pg_privacy_export_ids', '_pg_privacy_export_column'),
	'privacy_own_forms.php' => array('pg_privacy_own_form_user_id', 'pg_privacy_form_names_another', 'pg_privacy_forms_for_another', 'pg_privacy_own_forms_asked', 'pg_privacy_address_only_forms', 'pg_privacy_form_sender', '_pg_privacy_listed_rows'),
	'privacy_erase_state.php' => array('pg_privacy_erase_held_requests'),
	'privacy_people.php' => null,
	'privacy_old_numbers.php' => null,
	'privacy_merged.php' => null,
	'privacy_former.php' => null,
	'contact_number_since.php' => null,
	'contact_merged_into.php' => null,
	'privacy_number_talks.php' => null,
	'person_marks.php' => null,
	'privacy_numbers.php' => null,
	'privacy_tied_records.php' => null,
	'privacy_copied_texts.php' => null,
	'privacy_webhook_queue.php' => null,
	'privacy_waiting.php' => null,
) as $file => $names) {
	$source = is_file($root . '/includes/fn/' . $file) ? str_replace("\r\n", "\n", (string) file_get_contents($root . '/includes/fn/' . $file)) : '';

	if ($names === null) {
		preg_match_all('/^function (\w+)\(/m', $source, $found);
		$names = $found[1];
	}

	foreach ($names as $name) {
		if (!function_exists(__NAMESPACE__ . '\\' . $name) && preg_match('/^function ' . $name . '\(.*?^\}$/ms', $source, $match)) {
			// The files these name are read above; a function named as a
			// string is looked for outside the namespace.
			$code = preg_replace('/^\s*require_once\(.*$/m', '', $match[0]);
			// Each site of this run has a trail of its own.
			$code = ($name === 'pg_contact_since_erased') ? str_replace('static $lines', '$lines', $code) : $code;
			$declared[$name] = str_replace(array("array_map('pg_", "array_map('e'"), array("array_map(__NAMESPACE__ . '\\pg_", "array_map(__NAMESPACE__ . '\\e'"), $code);
		}
	}
}

// In one piece: PHP 7.1 tells the closures of two evals on one line
// apart by where their text lay in memory, and may run one for the other.
eval('namespace ' . __NAMESPACE__ . '; ' . implode("\n", $declared));

/** The entries the tables here stand for. */
function pg_privacy_erase_tables()
{
	return array(
		'whatsapp_inbox'   => array('find' => array('from_number' => 'phones', 'contact_id' => 'contact_ids')),
		'waiting_tickets'  => array('find' => array('contact_id' => 'contact_ids', 'email' => 'emails', 'phone' => 'phones')),
		'feedback_responses' => array('find' => array('contact_id' => 'contact_ids', 'person_hash' => 'feedback_hashes')),
		'email_recipients' => array('find' => array('contact_id' => 'contact_ids', 'email_address' => 'emails')),
		'bookings'         => array('find' => array('user_id' => 'user_ids', 'email' => 'emails')),
	);
}

// --- the tables --------------------------------------------------------------

/** An empty site with the rows given: table => rows. */
function site(array $rows)
{
	state::$pdo = pg_test_sqlite(array(
		'CONCAT_WS' => function () { $parts = func_get_args(); return implode((string) array_shift($parts), $parts); },
		'PLAIN' => function ($phone) { return str_replace(\pg_sms_number_separators(), '', (string) $phone); },
	));

	foreach (array(
		'contacts' => 'id INT, first_name TEXT, last_name TEXT, email_address TEXT, mobile_phone TEXT DEFAULT \'\', home_phone TEXT DEFAULT \'\', business_phone TEXT DEFAULT \'\', home_country TEXT DEFAULT \'DE\', business_country TEXT DEFAULT \'\'',
		'user' => 'user_id INT, user_username TEXT, user_email TEXT, user_contact INT',
		'orders' => 'id INT, contact_id INT, order_date INT, billing_email_address TEXT DEFAULT \'\', user_id INT DEFAULT 0, billing_first_name TEXT DEFAULT \'\', billing_last_name TEXT DEFAULT \'\', billing_phone_number TEXT DEFAULT \'\', billing_country TEXT DEFAULT \'DE\'',
		'forms' => 'id INT, page_id INT DEFAULT 7, contact_id INT, submitted_timestamp INT, user_id INT DEFAULT 0, ip_address INT DEFAULT 1, reference_code TEXT DEFAULT \'\'',
		'form_fields' => 'id INT, page_id INT, contact_field TEXT, type TEXT',
		'form_data' => 'id INTEGER PRIMARY KEY, form_id INT, order_id INT DEFAULT 0, form_field_id INT, data TEXT',
		'email_recipients' => 'id INT, contact_id INT, email_address TEXT',
		'consent_log' => 'id INT, contact_id INT, user_id INT DEFAULT 0, created_at INT',
		'contact_scores' => 'contact_id INT',
		'erp_accounts' => 'id INT, contact_id INT, email TEXT DEFAULT \'\', title TEXT, created_at INT',
		'whatsapp_inbox' => 'id INT, received_at INT, from_number TEXT DEFAULT \'\', profile_name TEXT, contact_id INT',
		'waiting_tickets' => 'id INT, name TEXT, email TEXT DEFAULT \'\', phone TEXT DEFAULT \'\', contact_id INT, joined_at INT',
		'audit_log' => 'id INTEGER PRIMARY KEY, created_at INT, request_id TEXT, action TEXT, entity_type TEXT, entity_id INT, label TEXT, before_json TEXT, after_json TEXT',
	) as $table => $columns) {
		state::$pdo->exec('CREATE TABLE ' . $table . ' (' . $columns . ')');

		foreach ($rows[$table] ?? array() as $row) {
			state::$pdo->prepare('INSERT INTO ' . $table . ' (' . implode(', ', array_keys($row)) . ') VALUES (' . implode(', ', array_fill(0, count($row), '?')) . ')')->execute(array_values($row));
		}
	}
}

function contact($id, $first, $last, $email, $phone = '')
{
	return array('id' => $id, 'first_name' => $first, 'last_name' => $last, 'email_address' => $email, 'mobile_phone' => $phone);
}

/** A contact's delete line, of the merge of a request where one is given. */
function gone(array $contact, $at, $request = '')
{
	return array('created_at' => $at, 'request_id' => $request, 'action' => 'delete', 'entity_type' => 'contact', 'entity_id' => $contact['id'], 'label' => $contact['email_address'], 'before_json' => json_encode($contact), 'after_json' => '');
}

function merge($kept, $merged, $at, $request)
{
	return array('created_at' => $at, 'request_id' => $request, 'action' => 'merge', 'entity_type' => 'contact', 'entity_id' => $kept, 'label' => '', 'before_json' => '', 'after_json' => json_encode(array('merged_ids' => (string) $merged)));
}

function order($id, $contact, $name = '', $email = '', $at = 500, $user = 0)
{
	return array('id' => $id, 'contact_id' => $contact, 'order_date' => $at, 'billing_email_address' => $email, 'user_id' => $user, 'billing_first_name' => $name, 'billing_last_name' => ($name !== '') ? 'Ak' : '');
}

/** The key of a name, as the form of its tick sends it. */
function tick($name)
{
	return array('n' . substr(hash('sha256', pg_privacy_name_fold($name)), 0, 24));
}

// --- what a request takes ----------------------------------------------------

function read($table, $where)
{
	return ($where !== '') ? array_map('intval', db_values('SELECT id FROM ' . $table . ' WHERE ' . $where . ' ORDER BY id')) : array();
}

function take(array $input)
{
	$found = pg_privacy_export_find($input);
	$person = $found['person'];
	$whose = pg_privacy_whose($found);
	$scope = pg_privacy_former_scope($found) + pg_privacy_old_scope($found) + array('meant' => $whose, 'own' => array('emails' => $whose['own'])) + $person;
	$scope['phones'] = pg_privacy_person_numbers($found);
	$scope['number_meant'] = pg_privacy_number_meant($found, $scope['phones']);
	$scope['feedback_hashes'] = pg_feedback_person_hashes(array_merge($scope['emails'], $scope['phones']));
	$old = $found['old']['rows'] ?? array();
	$plain = pg_privacy_scope_plain_contacts($scope);
	$left = pg_privacy_address_left();
	$by = pg_privacy_address_left_by();
	$scope['order_ids'] = pg_privacy_erase_order_ids($scope);
	$scope['form_ids'] = read('forms', _pg_privacy_export_any(array(pg_privacy_scope_contact_rows('forms', $scope), _pg_privacy_export_in('id', $found['former']['rows']['forms'] ?? array()))));
	$got = array(
		'asked'    => !empty($found['choose']),
		'names'    => array_column($found['people']['people'] ?? array(), 'name'),
		'contacts' => $person['contact_ids'],
		'users'    => $person['user_ids'],
		'emails'   => $person['emails'],
		'orders'   => $scope['order_ids'],
		'copied'   => read('orders', _pg_privacy_export_any(array(pg_privacy_export_orders_where($person['user_ids'], $plain, $person['emails'], false, $whose), _pg_privacy_export_in('id', $old['orders'] ?? array())))),
		'forms'    => $scope['form_ids'],
		'said'     => function_exists(__NAMESPACE__ . '\\pg_privacy_merged_text') && (pg_privacy_merged_text($found) !== ''),
		'left'     => $left,
		'marked'   => count(pg_privacy_address_marks($person['emails'], $whose['own'], $by)),
		'numbers'  => pg_privacy_scope_contact_numbers($scope),
		'lines'    => read('audit_log', pg_privacy_contact_lines_where($found)),
	);

	foreach (array('email_recipients', 'consent_log', 'erp_accounts') as $table) {
		$got[$table] = read($table, pg_privacy_scope_contact_rows($table, $scope));
	}

	foreach (array('whatsapp_inbox', 'waiting_tickets') as $table) {
		$got[$table] = read($table, pg_privacy_erase_where(pg_privacy_erase_tables()[$table]['find'], $scope, $table));
	}

	$got['scores'] = array_map('intval', ($where = pg_privacy_scope_contact_rows('contact_scores', $scope)) !== '' ? db_values('SELECT contact_id FROM contact_scores WHERE ' . $where) : array());

	// What waits in a queue about each order goes as the order does.
	$scope['tokens'] = $scope['usernames'] = $scope['names'] = $scope['prototype_link_ids'] = $scope['account_ids'] = array();
	$scope = pg_privacy_waiting_scope($scope, $found, $input);
	$waits = array();

	foreach (db_items('SELECT id, contact_id, billing_email_address AS email FROM orders ORDER BY id') as $row) {
		if (pg_privacy_waiting_verdict('order.created', $row, $scope)['is'] === 'theirs') {
			$waits[] = (int) $row['id'];
		}
	}

	$got['waits'] = $waits;
	$former = $found['former'] ?? null;
	$got['former'] = is_array($former) ? array('left' => $former['left'], 'named' => $former['named'], 'tied' => $former['tied'], 'days' => $former['values'], 'cells' => $former['rows']['form_data'] ?? array(), 'asked' => isset($found['people']['former']), 'marks' => count(pg_privacy_former_marks($found)), 'plain' => pg_privacy_former_plain($found)) : null;
	$got['card'] = pg_privacy_waiting_verdict('customer.updated', array('id' => 2), $scope)['is'];

	return $got;
}

$ada = contact(1, 'Ada', 'Ak', 'ada@example.com', '0171 1234567');
$bora = contact(2, 'Bora', 'Ak', 'bora@example.com', '0171 1234567');
$cem = contact(3, 'Cem', 'Ak', 'cem@example.com');
$other = contact(9, 'Eda', 'Oz', 'eda@example.com');

// Under the contact that was kept: in Ada's name, in Bora's, in nobody's, in
// a name neither has; somebody else's.
$records = array(
	'orders' => array(order(11, 2, 'Ada'), order(12, 2, 'Bora'), order(13, 2), order(14, 2, 'Filiz'), order(15, 2, '', 'ada@example.com'), order(16, 2, '', 'bora@example.com'), order(19, 9, 'Eda')),
	'forms' => array(array('id' => 21, 'contact_id' => 2, 'submitted_timestamp' => 500), array('id' => 22, 'contact_id' => 2, 'submitted_timestamp' => 500), array('id' => 23, 'contact_id' => 2, 'submitted_timestamp' => 500)),
	'form_fields' => array(array('id' => 1, 'page_id' => 7, 'contact_field' => 'first_name', 'type' => ''), array('id' => 2, 'page_id' => 7, 'contact_field' => 'last_name', 'type' => '')),
	'form_data' => array(array('form_id' => 21, 'form_field_id' => 1, 'data' => 'ADA'), array('form_id' => 21, 'form_field_id' => 2, 'data' => 'ak'), array('form_id' => 22, 'form_field_id' => 1, 'data' => 'Bora'), array('form_id' => 22, 'form_field_id' => 2, 'data' => 'Ak')),
	'email_recipients' => array(array('id' => 31, 'contact_id' => 2, 'email_address' => 'ada@example.com'), array('id' => 32, 'contact_id' => 2, 'email_address' => 'bora@example.com')),
	'consent_log' => array(array('id' => 41, 'contact_id' => 2, 'created_at' => 500)),
	'contact_scores' => array(array('contact_id' => 2)),
	'erp_accounts' => array(array('id' => 51, 'contact_id' => 2, 'title' => 'Ak Ltd', 'created_at' => 500)),
	'whatsapp_inbox' => array(array('id' => 61, 'received_at' => 500, 'from_number' => '491711234567', 'profile_name' => 'ada ak', 'contact_id' => 2), array('id' => 62, 'received_at' => 500, 'from_number' => '491711234567', 'profile_name' => 'Bora Ak', 'contact_id' => 2), array('id' => 63, 'received_at' => 500, 'from_number' => '491711234567', 'profile_name' => 'B', 'contact_id' => 2)),
	'waiting_tickets' => array(array('id' => 71, 'name' => 'Ada Ak', 'phone' => '491711234567', 'contact_id' => 2, 'joined_at' => 500), array('id' => 72, 'name' => 'Bora Ak', 'phone' => '491711234567', 'contact_id' => 2, 'joined_at' => 500)),
);
$merged = array(gone($ada, 1000, 'r1'), merge(2, 1, 1000, 'r1'));
$of_ada = array('email' => 'ada@example.com');
$of_bora = array('email' => 'bora@example.com');
$out = array();

// One name: the kept contact and everything under it.
$same = contact(2, 'ADA', 'ak', 'ada.new@example.com');
site($records + array('contacts' => array($same, $other), 'audit_log' => $merged, 'user' => array(array('user_id' => 5, 'user_username' => 'ada', 'user_email' => 'ada.new@example.com', 'user_contact' => 2))));
$out['same'] = take($of_ada);
$out['same_kept'] = take(array('contact_id' => 2));

// Two names, asked from both ends.
site($records + array('contacts' => array($bora, $other), 'audit_log' => $merged));
$out['ada_unsaid'] = take($of_ada);
$out['ada'] = take($of_ada + array('people' => tick('Ada Ak')));
$out['ada_all'] = take($of_ada + array('people' => tick('Ada Ak'), 'address_only' => true));
$out['ada_says_bora'] = take($of_ada + array('people' => tick('Bora Ak')));
$out['bora_unsaid'] = take($of_bora);
$out['bora'] = take($of_bora + array('people' => tick('Bora Ak')));
$out['bora_all'] = take($of_bora + array('people' => tick('Bora Ak'), 'address_only' => true));
$out['bora_says_ada'] = take(array('contact_id' => 2, 'people' => tick('Ada Ak')));
$out['cannot_ask'] = take(array('contact_id' => 2));
$out['eda'] = take(array('contact_id' => 9));

// The address belongs to somebody else today.
$deniz = contact(8, 'Deniz', 'Er', 'ada@example.com');
site($records + array('contacts' => array($bora, $deniz), 'audit_log' => $merged));
$out['deniz'] = take($of_ada + array('people' => tick('Deniz Er')));
$out['deniz_cannot_ask'] = take(array('contact_id' => 8));
$out['ada_beside_deniz'] = take($of_ada + array('people' => tick('Ada Ak')));

// An account that came with the merged contact.
site(array('orders' => array_merge($records['orders'], array(order(17, 2, '', '', 500, 6)))) + $records + array('contacts' => array($bora), 'audit_log' => $merged, 'user' => array(array('user_id' => 6, 'user_username' => 'ada', 'user_email' => 'ada@example.com', 'user_contact' => 2))));
$out['account_ada'] = take($of_ada + array('people' => tick('Ada Ak')));
$out['account_bora'] = take($of_bora + array('people' => tick('Bora Ak')));

// One merge after another, the last under one name with the first.
$chain = array(gone($ada, 1000, 'r1'), merge(3, 1, 1000, 'r1'), gone($cem, 2000, 'r2'), merge(2, 3, 2000, 'r2'));
site($records + array('contacts' => array($same), 'audit_log' => $chain));
$out['chain_three'] = take($of_ada);
site($records + array('contacts' => array($same), 'audit_log' => array($chain[0], $chain[1], gone(array('first_name' => 'Ada') + $cem, 2000, 'r2'), $chain[3])));
$out['chain_same'] = take($of_ada);
// Two that name each other.
site($records + array('contacts' => array($other), 'audit_log' => array(gone($ada, 1000, 'r1'), merge(3, 1, 1000, 'r1'), gone($cem, 1000, 'r1'), merge(1, 3, 1000, 'r1'))));
$out['loop'] = take($of_ada);

// The kept contact was deleted since; of its number only the days it had it.
$late = array('orders' => array_merge($records['orders'], array(order(18, 2, 'Ada', '', 4000)))) + $records;
site($late + array('contacts' => array($other), 'audit_log' => array_merge($merged, array(gone($same, 3000)))));
$out['deleted_same'] = take($of_ada);
site($late + array('contacts' => array($other), 'audit_log' => array_merge($merged, array(gone($bora, 3000)))));
$out['deleted'] = take($of_ada + array('people' => tick('Ada Ak')));
$out['deleted_bora'] = take($of_bora + array('people' => tick('Bora Ak')));

// The kept contact's number was somebody else's before.
$early = array('orders' => array_merge($records['orders'], array(order(10, 2, 'Ada', '', 100)))) + $records;
site($early + array('contacts' => array($bora), 'audit_log' => array_merge(array(gone(contact(2, 'Gul', 'Er', 'gul@example.com'), 200)), $merged)));
$out['held'] = take($of_ada + array('people' => tick('Ada Ak')));

// The one of another name was erased since: nobody is named, yet it is asked.
$erased = array('label' => '', 'before_json' => json_encode(array('first_name' => 'Deleted customer', 'last_name' => '', 'email_address' => pg_privacy_person_token('ada@example.com')))) + $merged[0];
site($records + array('contacts' => array($bora), 'audit_log' => array($erased, $merged[1])));
$out['erased'] = take($of_bora);
$out['erased_bora'] = take($of_bora + array('people' => tick('Bora Ak')));

// One address of both: no second person. And no merge at all.
site($records + array('contacts' => array(array('email_address' => 'ada@example.com') + $bora), 'audit_log' => $merged));
$out['one_address'] = take($of_ada);
site($records + array('contacts' => array($bora), 'audit_log' => array()));
$out['no_line'] = take($of_ada);
$out['no_line_bora'] = take($of_bora);

// Records that carry only the address the merged contact had, asked from the
// kept one of the same name; then somebody else has that address, and then
// the kept one's own address is shared.
$alone = array(
	'orders' => array(order(31, 0, '', 'ada@example.com'), order(32, 0, 'Ada', 'ada@example.com'), order(33, 0, '', 'ada.new@example.com'), order(34, 9, '', 'eda@example.com')),
	'waiting_tickets' => array(array('id' => 81, 'name' => '', 'email' => 'ada@example.com', 'contact_id' => 0, 'joined_at' => 500)),
);
$deniz_new = contact(7, 'Deniz', 'Er', 'ada.new@example.com');
site($alone + array('contacts' => array($same, $other), 'audit_log' => $merged));
$out['old_address'] = take(array('contact_id' => 2));
$out['old_address_typed'] = take(array('email' => 'ada.new@example.com'));
site($alone + array('contacts' => array($same, $other, $deniz), 'audit_log' => $merged));
$out['old_address_given'] = take(array('contact_id' => 2));
$out['old_address_given_ada'] = take(array('contact_id' => 2, 'people' => tick('Ada Ak')));
site($alone + array('contacts' => array($same, $other, $deniz_new), 'audit_log' => $merged));
$out['old_address_shared'] = take(array('contact_id' => 2, 'people' => tick('Ada Ak')));
$out['old_address_deniz'] = take(array('contact_id' => 7, 'people' => tick('Deniz Er')));
site($alone + array('contacts' => array($same, $other, contact(6, 'Ada', 'Ak', 'ada@example.com')), 'audit_log' => $merged));
$out['old_address_twice'] = take(array('contact_id' => 2));

// An address and a number that were changed, without a merge.
function changed($type, $id, array $before, $at)
{
	return array('created_at' => $at, 'request_id' => '', 'action' => 'update', 'entity_type' => $type, 'entity_id' => $id, 'label' => '', 'before_json' => json_encode($before), 'after_json' => '');
}

$ada_now = contact(1, 'Ada', 'Ak', 'ada.now@example.com', '0171 7654321');
$form = function ($id, $contact, array $answers) use (&$former) {
	$former['forms'][] = array('id' => $id, 'contact_id' => $contact, 'submitted_timestamp' => 500);

	foreach ($answers as $field => $data) {
		$former['form_data'][] = array('id' => $id * 10 + $field, 'form_id' => $id, 'form_field_id' => $field, 'data' => $data);
	}
};
$former = array(
	'orders' => array(order(41, 0, 'Ada', 'ada@example.com'), order(42, 0, '', 'ada@example.com'), order(43, 0, 'Filiz', 'ada@example.com'), order(44, 9, '', 'ada@example.com'), order(45, 0, 'Ada', 'first@example.com'), order(46, 0, '', 'ada.now@example.com'), order(47, 0, 'Ada', 'account@example.com')),
	'form_fields' => array_merge($records['form_fields'], array(array('id' => 3, 'page_id' => 7, 'contact_field' => 'email_address', 'type' => 'email address'), array('id' => 4, 'page_id' => 7, 'contact_field' => '', 'type' => 'email address'))),
	'whatsapp_inbox' => array(array('id' => 61, 'received_at' => 500, 'from_number' => '491711234567', 'profile_name' => 'ada ak', 'contact_id' => 0), array('id' => 62, 'received_at' => 500, 'from_number' => '491711234567', 'profile_name' => 'B', 'contact_id' => 0)),
	'waiting_tickets' => array(array('id' => 81, 'name' => 'Ada Ak', 'phone' => '491711234567', 'contact_id' => 0, 'joined_at' => 500), array('id' => 82, 'name' => 'Filiz Su', 'phone' => '491711234567', 'contact_id' => 0, 'joined_at' => 500), array('id' => 83, 'name' => '', 'email' => 'ada@example.com', 'contact_id' => 0, 'joined_at' => 500)),
	'user' => array(array('user_id' => 5, 'user_username' => 'ada', 'user_email' => 'ada.now@example.com', 'user_contact' => 1)),
	'audit_log' => array(
		// Somebody else had the number of the contact before.
		changed('contact', 1, array('email_address' => 'stranger@example.com'), 50), gone(contact(1, 'Gul', 'Er', 'gul@example.com'), 100),
		changed('contact', 1, array('email_address' => 'first@example.com'), 600), changed('contact', 1, array('email_address' => 'ada@example.com', 'mobile_phone' => '0171 1234567'), 1000), changed('contact', 1, array('company' => 'x'), 1100),
		changed('user', 5, array('user_email' => 'account@example.com'), 1200), changed('contact', 9, array('email_address' => 'eda.old@example.com'), 1200),
	),
);
$form(51, 0, array(1 => 'Ada', 2 => 'Ak', 3 => 'ada@example.com'));
$form(52, 0, array(3 => 'ada@example.com'));
$form(53, 9, array(1 => 'Eda', 2 => 'Oz', 3 => 'ada@example.com'));
$form(54, 9, array(1 => 'Eda', 2 => 'Oz', 3 => 'eda@example.com', 4 => 'ada@example.com'));
$now = array('email' => 'ada.now@example.com');
site($former + array('contacts' => array($ada_now, $other)));
$out['former'] = take($now);
$out['former_ticked'] = take($now + array('former_only' => true));
$out['former_by_id'] = take(array('contact_id' => 1));
$out['former_eda'] = take(array('contact_id' => 9));
site($former + array('contacts' => array($ada_now, $other, $deniz)));
$out['former_given'] = take($now);
$out['former_given_ada'] = take($now + array('people' => tick('Ada Ak')));
$out['former_given_all'] = take($now + array('people' => tick('Ada Ak'), 'address_only' => true));
$out['former_given_cannot_ask'] = take(array('contact_id' => 1));
site($former + array('contacts' => array($ada_now, $other, contact(6, 'ada', 'ak', 'ada@example.com'))));
$out['former_same_name'] = take($now);
// What the erasure left in the trail leads nowhere.
site(array('audit_log' => array(changed('contact', 1, array('email_address' => pg_privacy_person_token('ada@example.com'), 'mobile_phone' => ''), 1000))) + $former + array('contacts' => array($ada_now)));
$out['former_erased'] = take($now);

echo json_encode($out);
