<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs the product's own search for a person (pg_privacy_export_find()) over
 * an in-memory SQLite copy of their tables, after contacts that carried the
 * address were deleted, and prints as JSON the records the erasure and the
 * export take. The functions are read from their files and declared in a
 * namespace, where stand-ins take the place of the db() family. A process of
 * its own, because the test runner has the real ones.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

namespace PgPrivacyOldNumbers;

if (PHP_SAPI !== 'cli') {
	exit;
}

$root = dirname(dirname(__DIR__)) . '/pinegrap';
define('PG_FUNCTIONS_DIR', $root);
define('ENCRYPTION_KEY', 'a key for the test');
define('PG_VAT_ID_ERASED', '***');

class state { public static $pdo; }

// --- stand-ins ---------------------------------------------------------------

function db_items($sql) { return state::$pdo->query($sql)->fetchAll(\PDO::FETCH_ASSOC); }
function db_values($sql) { return state::$pdo->query($sql)->fetchAll(\PDO::FETCH_COLUMN); }
function e($value) { return str_replace("'", "''", (string) $value); }
function pg_email_spellings(array $addresses) { return array_map('mb_strtolower', $addresses); }
function pg_email_addresses_sql($column, array $addresses) { return $column . " IN ('" . implode("', '", array_map(__NAMESPACE__ . '\\e', $addresses)) . "')"; }
function pg_schema_has($table, $column = null) { return in_array($table, array('orders', 'contacts', 'user', 'forms', 'email_recipients', 'audit_log', 'ws_channels'), true) && ($column !== 'type'); }
function pg_privacy_value_places(array $keys) { return array(); }
function pg_audit_ready() { return true; }
function db_value($sql) { $values = db_values($sql); return $values ? $values[0] : false; }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function pg_email_one_spelling($address) { return (string) $address; }
function pg_mail_bounce_spellings_of($addresses) { return $addresses; }
function pg_feedback_person_hashes(array $people) { return array_map('md5', $people); }
function pg_privacy_normalize_actor($actor) { return (string) $actor; }
function pg_privacy_export_phones(array $rows) { return array(); }
function pg_software_languages() { return array('en' => 'English'); }
function pg_privacy_people_with_numbers(array $found, array $input) { return $found; }

// --- the product's functions -------------------------------------------------

$wanted = array(
	'privacy.php' => array('pg_privacy_normalize_email', 'pg_privacy_person_token', 'pg_privacy_is_person_token', 'pg_privacy_erase_where', 'pg_privacy_erase_tables'),
	'privacy_export.php' => array('pg_privacy_export_seed', 'pg_privacy_export_merge', 'pg_privacy_export_is_empty', 'pg_privacy_export_find', '_pg_privacy_export_users',
		'_pg_privacy_export_in', '_pg_privacy_export_any', '_pg_privacy_export_ids', '_pg_privacy_export_column', 'pg_privacy_export_orders_where', 'pg_privacy_export_forms_where'),
	'privacy_requests.php' => array('pg_privacy_request_input'),
	'privacy_own_forms.php' => null,
	'privacy_people.php' => null,
	'privacy_tied_records.php' => null,
	'privacy_old_numbers.php' => null,
	'privacy_merged.php' => null,
	'privacy_former.php' => null,
	'contact_merged_into.php' => null,
	'contact_number_since.php' => null,
	'person_marks.php' => null,
	'audit.php' => null,
);

$declared = array();

foreach ($wanted as $file => $names) {
	$source = str_replace("\r\n", "\n", (string) file_get_contents($root . '/includes/fn/' . $file));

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
			$declared[$name] = str_replace("array_map('pg_", "array_map(__NAMESPACE__ . '\\pg_", $code);
		}
	}
}

// In one piece: PHP 7.1 tells the closures of two evals on one line
// apart by where their text lay in memory, and may run one for the other.
eval('namespace PgPrivacyOldNumbers; ' . implode("\n", $declared));

// --- the tables --------------------------------------------------------------

require_once(__DIR__ . '/sqlite.php');

/** An empty site with the rows given: table => rows. */
function site(array $rows)
{
	state::$pdo = pg_test_sqlite();
	pg_test_sqlite_function(state::$pdo, 'CONCAT_WS', function () {
		$parts = func_get_args();
		return implode((string) array_shift($parts), $parts);
	});

	foreach (array(
		'contacts' => 'id INT, first_name TEXT, last_name TEXT, email_address TEXT',
		'user' => 'user_id INT, user_username TEXT, user_email TEXT, user_contact INT',
		'orders' => 'id INT, contact_id INT, order_date INT, billing_email_address TEXT, user_id INT, billing_first_name TEXT, billing_last_name TEXT',
		'forms' => 'id INT, contact_id INT, submitted_timestamp INT, user_id INT, form_editor_user_id INT',
		'form_data' => 'form_id INT, form_field_id INT, data TEXT',
		'email_recipients' => 'id INT, contact_id INT, email_address TEXT',
		'ws_channels' => 'id INT, contact_id INT, created_at INT',
		'ws_messages' => 'id INTEGER PRIMARY KEY, channel_id INT, kind TEXT, sender_kind TEXT, body TEXT, created_at INT',
		'audit_log' => 'id INTEGER PRIMARY KEY, created_at INT, request_id TEXT, action TEXT, entity_type TEXT, entity_id INT, label TEXT, before_json TEXT, after_json TEXT',
	) as $table => $columns) {
		state::$pdo->exec('CREATE TABLE ' . $table . ' (' . $columns . ')');

		foreach ($rows[$table] ?? array() as $row) {
			state::$pdo->prepare('INSERT INTO ' . $table . ' (' . implode(', ', array_keys($row)) . ') VALUES (' . implode(', ', array_fill(0, count($row), '?')) . ')')->execute(array_values($row));
		}
	}
}

/** A line of the trail about a contact. */
function line($action, $id, $at, $email = '', $first = '', $last = '', $request = '')
{
	return array('created_at' => $at, 'request_id' => $request, 'action' => $action, 'entity_type' => 'contact', 'entity_id' => $id, 'label' => $email,
		'before_json' => json_encode(array('first_name' => $first, 'last_name' => $last, 'email_address' => $email)), 'after_json' => '');
}

function order($id, $contact, $at, $email = 'other@example.com')
{
	return array('id' => $id, 'contact_id' => $contact, 'order_date' => $at, 'billing_email_address' => $email, 'user_id' => 0, 'billing_first_name' => '', 'billing_last_name' => '');
}

function form($id, $contact, $at)
{
	return array('id' => $id, 'contact_id' => $contact, 'submitted_timestamp' => $at, 'user_id' => 0, 'form_editor_user_id' => 0);
}

/** What a request takes: the erasure's condition and the export's. */
function ask(array $input)
{
	$found = pg_privacy_export_find($input);
	$meant = $found['meant'] ?? null;
	$person = $found['person'];
	$old = $found['old']['rows'] ?? array();
	$has = function_exists(__NAMESPACE__ . '\\pg_privacy_old_scope');
	$scope = ($has ? pg_privacy_old_scope($found) : array()) + $person + array('meant' => $meant);
	// The contacts whose number finds a record without asking for its day.
	$plain = function_exists(__NAMESPACE__ . '\\pg_privacy_scope_plain_contacts') ? pg_privacy_scope_plain_contacts($scope) : $person['contact_ids'];
	$read = function ($table, $where) {
		return ($where !== '') ? array_map('intval', db_values('SELECT id FROM ' . $table . ' WHERE ' . $where . ' ORDER BY id')) : array();
	};
	$out = array(
		'names'  => isset($found['people']) ? array_column($found['people']['people'], 'name') : null,
		'choose' => !empty($found['choose']),
		'orders' => $read('orders', pg_privacy_erase_where(array('contact_id' => 'contact_ids', 'billing_email_address' => 'emails'), $scope, 'orders')),
		'forms'  => $read('forms', $has ? pg_privacy_scope_contact_rows('forms', $scope) : _pg_privacy_export_in('contact_id', $person['contact_ids'])),
		'mails'  => $read('email_recipients', pg_privacy_erase_where(array('contact_id' => 'contact_ids'), $scope, 'email_recipients')),
	);
	$out['channels'] = $read('ws_channels', pg_privacy_scope_contact_rows('ws_channels', $scope));
	$out['export'] = array(
		'channels' => $read('ws_channels', pg_privacy_contact_rows_where('ws_channels', $plain, $old)),
		'orders' => $read('orders', _pg_privacy_export_any(array(pg_privacy_export_orders_where($person['user_ids'], $plain, $person['emails'], false, $meant), _pg_privacy_export_in('id', $old['orders'] ?? array())))),
		'forms'  => $read('forms', $has ? pg_privacy_contact_rows_where('forms', $plain, $old) : ''),
	);
	$out['lines'] = function_exists(__NAMESPACE__ . '\\pg_privacy_contact_lines_where') ? $read('audit_log', pg_privacy_contact_lines_where($found)) : null;
	$out['old'] = isset($found['old']);
	$out['texts'] = $has ? pg_privacy_scope_contact_numbers($scope) : $person['contact_ids'];
	$out['contacts'] = $person['contact_ids'];
	$out['numbers'] = $found['old']['numbers'] ?? array();
	$out['old_left'] = (int) ($found['old']['left'] ?? 0);
	$out['left'] = pg_privacy_address_left();

	return $out;
}

/** The key of a name, as the form of its tick sends it. */
function tick($name)
{
	return array('n' . substr(hash('sha256', pg_privacy_name_fold($name)), 0, 24));
}

$ada = array('email' => 'ada@example.com');
$records = array(
	// 7 was Ada's until 1000. An order with another address, a submission
	// without one, a mail without a day; 90s are written after the delete.
	'orders' => array(order(70, 7, 500), order(71, 0, 500, 'ada@example.com'), order(79, 8, 500), order(90, 7, 1500)),
	'forms' => array(form(170, 7, 600), form(171, 7, 1000), form(179, 8, 600), form(190, 7, 1001)),
	'email_recipients' => array(array('id' => 270, 'contact_id' => 7, 'email_address' => ''), array('id' => 279, 'contact_id' => 8, 'email_address' => '')),
);
$gone = line('delete', 7, 1000, 'ada@example.com', 'Ada', 'Ak');
$out = array();

site($records + array('audit_log' => array($gone)));
$out['deleted'] = ask($ada);
$out['spelt'] = ask(array('email' => ' ADA@example.com '));

// Another address the database may hold for the same, and no line at all.
site($records + array('audit_log' => array(line('delete', 7, 1000, 'adä@example.com', 'Ada', 'Ak'), line('update', 7, 900, 'ada@example.com'))));
$out['no_line'] = ask($ada);

// Came back under a new number, with the same name.
$back = array('id' => 12, 'first_name' => 'Ada', 'last_name' => 'Ak', 'email_address' => 'ada@example.com');
site($records + array('contacts' => array($back), 'audit_log' => array($gone)));
$out['back'] = ask($ada);
$out['back_by_id'] = ask(array('contact_id' => 12));

// Somebody of another name has the address now.
$cem = array('first_name' => 'Cem') + $back;
site($records + array('contacts' => array($cem), 'audit_log' => array($gone)));
$out['shared'] = ask($ada);
$out['shared_cannot_ask'] = ask(array('contact_id' => 12));
$out['shared_name'] = ask($ada + array('people' => tick('Cem Ak')));
$out['shared_ticked'] = ask($ada + array('people' => tick('Cem Ak'), 'address_only' => true));

// Two deleted contacts of two names, nobody left.
site($records + array('audit_log' => array($gone, line('delete', 8, 1000, 'ada@example.com', 'Cem', 'Ak'))));
$out['both_gone'] = ask($ada);
$out['both_gone_ticked'] = ask($ada + array('address_only' => true));

// Merged into a contact of another spelling of the name: staff said who.
site($records + array('contacts' => array($back), 'audit_log' => array(line('delete', 7, 1000, 'ada@example.com', 'A.', 'Ak', 'r1'),
	array('after_json' => json_encode(array('merged_ids' => '7'))) + line('merge', 12, 1000, 'ada@example.com', '', '', 'r1'))));
$out['merged'] = ask($ada);

// The number was given out again: it lives, or lived and was deleted too.
$bora = array('id' => 7, 'first_name' => 'Bora', 'last_name' => 'Su', 'email_address' => 'bora@example.com');
site($records + array('contacts' => array($bora), 'audit_log' => array($gone)));
$out['again'] = ask($ada);
$out['again_holder'] = ask(array('email' => 'bora@example.com'));
// The one before was erased: the trail has the erasure's line, none of theirs.
$erased = array('entity_type' => 'person', 'after_json' => json_encode(array('contact_ids' => '6,7', 'deleted' => array('contacts' => 2)))) + line('erase', 0, 1000);
site($records + array('contacts' => array($bora), 'audit_log' => array($erased)));
$out['erased_holder'] = ask(array('email' => 'bora@example.com'));
$out['erased_then'] = array(pg_privacy_number_then(7, 500), pg_privacy_number_then(7, 1500));
site($records + array('audit_log' => array($gone, line('delete', 7, 2000, 'bora@example.com', 'Bora', 'Su'))));
$out['again_gone'] = ask($ada);
$out['again_gone_holder'] = ask(array('email' => 'bora@example.com'));

// A request is about whoever was tied to it when it came in.
$request = array('id' => 1, 'email' => 'ada@example.com', 'contact_id' => 7, 'user_id' => 0, 'received_at' => 900);
site($records + array('contacts' => array($bora), 'audit_log' => array($gone)));
$out['request'] = ask(pg_privacy_request_input($request));
$out['request_since'] = ask(pg_privacy_request_input(array('email' => 'bora@example.com', 'received_at' => 1600) + $request));
site($records + array('audit_log' => array($gone)));
$out['request_gone'] = ask(pg_privacy_request_input($request));
site($records + array('contacts' => array(array('email_address' => 'ada@example.com') + $bora)));
$out['request_never'] = ask(pg_privacy_request_input($request));

// Nobody had the number before: every record of it is theirs, with a day or not.
site($records + array('contacts' => array($bora), 'audit_log' => array(line('create', 7, 100, 'bora@example.com'), line('update', 7, 900, 'bora@example.com'), line('delete', 8, 1000, 'cem@example.com', 'Cem', 'Ak'))));
$out['never'] = ask(array('email' => 'bora@example.com'));
$out['never_by_id'] = ask(array('contact_id' => 7));

// The same person had it both times.
site($records + array('contacts' => array(array('id' => 7) + $back), 'audit_log' => array($gone)));
$out['same_person'] = ask($ada);

// Somebody else of the same address had it.
site($records + array('contacts' => array(array('id' => 7) + $back), 'audit_log' => array(line('delete', 7, 1000, 'ada@example.com', 'Cem', 'Ak'))));
$out['same_address'] = ask($ada);
$out['same_address_cannot_ask'] = ask(array('contact_id' => 7));
$out['same_address_name'] = ask($ada + array('people' => tick('Ada Ak')));
$named = $records;
$named['orders'][] = array('billing_first_name' => 'Cem', 'billing_last_name' => 'Ak') + order(80, 7, 700, 'ada@example.com');
site($named + array('contacts' => array(array('id' => 7) + $back), 'audit_log' => array(line('delete', 7, 1000, 'ada@example.com', 'Cem', 'Ak'))));
$out['same_address_named'] = ask($ada + array('people' => tick('Ada Ak')));

// A contact merged into it later brought its older records along.
site($records + array('contacts' => array($bora), 'audit_log' => array($gone, line('merge', 7, 1600, 'bora@example.com'))));
$out['joined'] = ask(array('email' => 'bora@example.com'));
$out['joined_before'] = ask($ada);

// A record without a day that carries their own address is found by it.
$mailed = array('email_recipients' => array(array('id' => 270, 'contact_id' => 7, 'email_address' => 'bora@example.com'))) + $records;
site($mailed + array('contacts' => array($bora), 'audit_log' => array($gone)));
$out['addressed'] = ask(array('email' => 'bora@example.com'));

// Two had it, neither has a contact now, and it is asked for by its number.
site($records + array('audit_log' => array($gone, line('delete', 7, 2000, 'bora@example.com', 'Bora', 'Su'))));
$out['by_number_gone'] = ask(array('contact_id' => 7));
if (function_exists(__NAMESPACE__ . '\\pg_privacy_number_then')) {
	$out['then'] = array(pg_privacy_number_then(7, 500), pg_privacy_number_then(7, 1500), pg_privacy_number_then(7, 2500), pg_privacy_number_then(8, 500), pg_privacy_number_then(0, 500));
}

// Channels of a number given out again: 31 from before the day, 32 and 33
// from before it with the line of a tie, after the day and before it, 34 since.
$tie = function ($channel, $at) {
	return array('channel_id' => $channel, 'kind' => 'system', 'sender_kind' => 'system', 'body' => '<@user:2> tied this channel to <#contact:17>.', 'created_at' => $at);
};
site(array(
	'contacts' => array(array('id' => 17) + $bora),
	'audit_log' => array(line('delete', 17, 1000, 'ada@example.com', 'Ada', 'Ak')),
	'ws_channels' => array(array('id' => 31, 'contact_id' => 17, 'created_at' => 500), array('id' => 32, 'contact_id' => 17, 'created_at' => 500),
		array('id' => 33, 'contact_id' => 17, 'created_at' => 500), array('id' => 34, 'contact_id' => 17, 'created_at' => 1500)),
	'ws_messages' => array($tie(32, 1200), $tie(33, 700)),
));
$out['tied_holder'] = ask(array('email' => 'bora@example.com'));
$out['tied_before'] = ask($ada);

// Two holders deleted, and nobody or a third with the number now. Every
// channel but the last is older than the first delete line.
foreach (array('nobody' => array(), 'third' => array(array('first_name' => 'Cem', 'last_name' => 'Su', 'email_address' => 'cem@example.com'))) as $now => $live) {
	$number = ($now === 'nobody') ? 41 : 42;
	$say = function ($channel, $at, $who = null) use ($tie, $number) {
		return array('body' => '<@user:2> tied this channel to <#contact:' . ($who ?? $number) . '>.') + $tie($channel, $at);
	};
	$channel = function ($id, $at = 500) use ($number) {
		return array('id' => $id, 'contact_id' => $number, 'created_at' => $at);
	};
	site(array(
		'contacts' => $live ? array(array('id' => $number) + $live[0]) : array(),
		'audit_log' => array(line('delete', $number, 1000, 'ada@example.com', 'Ada', 'Ak'), line('delete', $number, 2000, 'bora@example.com', 'Bora', 'Er')),
		'ws_channels' => array($channel(1), $channel(2), $channel(3), $channel(4), $channel(5), $channel(6), $channel(7, 1500)),
		// 2 tied in the second's time, 3 in both, 4 in the first's, 5 to
		// another contact, 6 after both.
		'ws_messages' => array($say(2, 1200), $say(3, 1200), $say(3, 700), $say(4, 700), $say(5, 1200, 43), $say(6, 2500)),
	));
	$out['tie_first_' . $now] = ask($ada);
	$out['tie_second_' . $now] = ask(array('email' => 'bora@example.com'));

	if ($live) {
		$out['tie_third_' . $now] = ask(array('email' => 'cem@example.com'));
	}
}

// Another contact was merged into the number of its holder of today. What was
// there before their day may have come with it; one tied by hand since did not.
site(array(
	'contacts' => array(array('id' => 44) + $bora),
	'audit_log' => array(line('delete', 44, 1000, 'ada@example.com', 'Ada', 'Ak'), line('delete', 45, 1100, 'bora@example.com', 'Bora', 'Er', 'm1'),
		array('after_json' => '{"merged_ids":"45"}') + line('merge', 44, 1100, '', '', '', 'm1')),
	'ws_channels' => array(array('id' => 1, 'contact_id' => 44, 'created_at' => 500), array('id' => 2, 'contact_id' => 44, 'created_at' => 500)),
	'ws_messages' => array(array('body' => '<@user:2> tied this channel to <#contact:44>.') + $tie(2, 1200)),
));
$out['tie_merged_first'] = ask($ada);
$out['tie_merged_holder'] = ask(array('email' => 'bora@example.com'));

echo json_encode($out);
