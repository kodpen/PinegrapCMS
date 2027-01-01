<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs what a personal data request finds by an address and a number that
 * one contact has, over an in-memory SQLite copy of the tables: Bora has
 * them, Ayla is another contact that still exists. Prints the ids it takes
 * as JSON. The functions are read from their files and declared in a
 * namespace, where stand-ins take the place of the db() family. A process
 * of its own, because the test runner has the real ones.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

namespace PgPrivacyTiedRecords;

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
function pg_json_encode_answer($value) { return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function pg_sms_number_sql($column) { return 'PLAIN(' . $column . ')'; }

// --- the product's functions -------------------------------------------------

require_once($root . '/includes/fn/sms.php');
require_once($root . '/includes/fn/application_repeats.php');
require_once($root . '/includes/fn/person_marks.php');
\pg_sms_site_country('DE');

$declared = array();

foreach (array(
	'privacy.php' => array('pg_privacy_normalize_email', 'pg_privacy_person_token', 'pg_privacy_is_person_token', 'pg_privacy_erase_where', 'pg_privacy_erase_named_orders_where', 'pg_privacy_erase_order_ids'),
	'privacy_export.php' => array('pg_privacy_export_seed', 'pg_privacy_export_merge', 'pg_privacy_export_is_empty', 'pg_privacy_export_find', '_pg_privacy_export_users', 'pg_privacy_export_phones',
		'pg_privacy_export_orders_where', '_pg_privacy_export_in', '_pg_privacy_export_any', '_pg_privacy_export_ids', '_pg_privacy_export_column'),
	'privacy_own_forms.php' => array('pg_privacy_own_form_user_id', 'pg_privacy_form_names_another', 'pg_privacy_forms_for_another', 'pg_privacy_own_forms_asked'),
	'privacy_people.php' => null,
	'privacy_old_numbers.php' => null,
	'privacy_merged.php' => null,
	'privacy_former.php' => null,
	'contact_merged_into.php' => null,
	'contact_number_since.php' => null,
	'contact_account.php' => null,
	'privacy_number_talks.php' => null,
	'privacy_workspace_names.php' => array('pg_privacy_ws_conversations'),
	'person_marks.php' => null,
	'privacy_numbers.php' => null,
	'privacy_tied_records.php' => null,
	'privacy_copied_texts.php' => null,
	'privacy_webhook_queue.php' => null,
	'privacy_waiting.php' => null,
	'privacy_flows.php' => null,
) as $file => $names) {
	$source = is_file($root . '/includes/fn/' . $file) ? str_replace("\r\n", "\n", (string) file_get_contents($root . '/includes/fn/' . $file)) : '';

	if ($names === null) {
		preg_match_all('/^function (\w+)\(/m', $source, $found);
		$names = $found[1];
		preg_match_all('/^define\(.*$/m', $source, $constants);
		eval(implode("\n", $constants[0]));
	}

	foreach ($names as $name) {
		if (!function_exists(__NAMESPACE__ . '\\' . $name) && preg_match('/^function ' . $name . '\(.*?^\}$/ms', $source, $match)) {
			// The files these name are read above; a function named as a
			// string is looked for outside the namespace.
			$code = preg_replace('/^\s*require_once\(.*$/m', '', $match[0]);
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
		'sms_outbox'         => array('find' => array('recipient' => 'phones')),
		'whatsapp_outbox'    => array('find' => array('recipient' => 'phones', 'contact_id' => 'contact_ids')),
		'whatsapp_inbox'     => array('find' => array('from_number' => 'phones', 'contact_id' => 'contact_ids')),
		'waiting_tickets'    => array('find' => array('contact_id' => 'contact_ids', 'email' => 'emails', 'phone' => 'phones')),
		'feedback_responses' => array('find' => array('contact_id' => 'contact_ids', 'person_hash' => 'feedback_hashes')),
		'email_recipients'   => array('find' => array('contact_id' => 'contact_ids', 'email_address' => 'emails')),
		'mail_outbox'        => array('find' => array('recipient' => 'emails')),
		'watchers'           => array('find' => array('user_id' => 'user_ids', 'email_address' => 'emails')),
		'bookings'           => array('find' => array('user_id' => 'user_ids', 'email' => 'emails')),
		'chat_conversations' => array('find' => array('party_email' => 'emails')),
	);
}

// --- the tables --------------------------------------------------------------

state::$pdo = pg_test_sqlite(array(
	'CONCAT_WS' => function () { $parts = func_get_args(); return implode((string) array_shift($parts), $parts); },
	'PLAIN' => function ($phone) { return str_replace(\pg_sms_number_separators(), '', (string) $phone); },
	'LOCATE' => function ($what, $in) { return (int) strpos(' ' . $in, $what); },
	'SUBSTRING_INDEX' => function ($text, $by, $count) { $parts = explode($by, $text); return implode($by, ($count < 0) ? array_slice($parts, $count) : array_slice($parts, 0, $count)); },
));

$source = '{"to":"x","source":"order:%d"}';

foreach (array(
	'CREATE TABLE contacts (id INT, first_name TEXT, last_name TEXT, email_address TEXT, mobile_phone TEXT, home_phone TEXT DEFAULT \'\', business_phone TEXT DEFAULT \'\', home_country TEXT DEFAULT \'DE\', business_country TEXT DEFAULT \'\', erp_account_id INT DEFAULT 0)',
	'CREATE TABLE user (user_id INT, user_username TEXT, user_email TEXT, user_contact INT)',
	'CREATE TABLE orders (id INT, billing_first_name TEXT, billing_last_name TEXT, billing_email_address TEXT, billing_phone_number TEXT, billing_country TEXT, contact_id INT, user_id INT, order_date INT)',
	'CREATE TABLE sms_outbox (id INT, created_at INT, recipient TEXT, reference TEXT)',
	'CREATE TABLE whatsapp_outbox (id INT, created_at INT, recipient TEXT, contact_id INT, reference TEXT)',
	'CREATE TABLE whatsapp_inbox (id INT, received_at INT, from_number TEXT, profile_name TEXT, contact_id INT)',
	'CREATE TABLE waiting_tickets (id INT, name TEXT, email TEXT, phone TEXT, contact_id INT, joined_at INT)',
	'CREATE TABLE feedback_responses (id INT, person_hash TEXT, contact_id INT, created_at INT)',
	'CREATE TABLE email_recipients (id INT, email_address TEXT, contact_id INT)',
	'CREATE TABLE mail_outbox (id INT, created_at INT, recipient TEXT, properties TEXT)',
	'CREATE TABLE watchers (id INT, user_id INT, email_address TEXT)',
	'CREATE TABLE bookings (id INT, name TEXT, email TEXT, user_id INT)',
	'CREATE TABLE chat_conversations (id INT, party_email TEXT, party_name TEXT, initiator_user_id INT)',
	'CREATE TABLE forms (id INT, page_id INT, contact_id INT, user_id INT, ip_address INT, submitted_timestamp INT)',
	'CREATE TABLE form_fields (id INT, page_id INT, contact_field TEXT, type TEXT)',
	'CREATE TABLE form_data (id INT, form_id INT, order_id INT, form_field_id INT, data TEXT)',
	'CREATE TABLE record_revisions (id INT, form_id INT, values_json TEXT)',
	'CREATE TABLE erp_accounts (id INT, email TEXT, contact_id INT, created_at INT)',
	"INSERT INTO erp_accounts VALUES (401, 'line@example.com', 1, 300), (402, 'line@example.com', 2, 300), (403, 'line@example.com', 0, 300), (404, 'line@example.com', 99, 300), (405, 'ayla@example.com', 1, 300), (406, 'line@example.com', 3, 300), (407, 'line@example.com', 3, 300)",
	'CREATE TABLE audit_log (id INTEGER PRIMARY KEY, created_at INT, request_id TEXT DEFAULT \'\', action TEXT, entity_type TEXT, entity_id INT, label TEXT, before_json TEXT DEFAULT \'\', after_json TEXT DEFAULT \'\')',
	// Contact 3 was somebody else's number until the day 500; 99 is gone.
	"INSERT INTO contacts (id, first_name, last_name, email_address, mobile_phone) VALUES (1, 'Ayla', 'Kaya', 'ayla@example.com', '0171 9999999'), (2, 'Bora', 'Ak', 'line@example.com', '0171 1234567'), (3, 'Cem', 'Su', 'cem@example.com', ''), (4, 'Emre', 'Or', 'name@example.com', ''), (5, 'Gul', 'Ay', 'same@example.com', '')",
	// Both opened before Cem had the number; Cem's card names one.
	'UPDATE contacts SET erp_account_id = 407 WHERE id = 3',
	"INSERT INTO user VALUES (9, 'ayla', 'ayla@example.com', 1), (10, 'bora', 'bora@example.com', 2)",
	"INSERT INTO audit_log (id, created_at, action, entity_type, entity_id, label) VALUES (1, 400, 'update', 'contact', 3, 'line@example.com'), (2, 500, 'delete', 'contact', 3, 'line@example.com'),
		(3, 600, 'update', 'contact', 3, 'line@example.com'), (4, 600, 'update', 'contact', 1, 'line@example.com'), (5, 600, 'update', 'contact', 2, 'line@example.com'), (6, 600, 'delete', 'contact', 99, 'line@example.com')",
	// Ayla's, Bora's, nobody's, a gone contact's, an earlier holder's, Cem's.
	"INSERT INTO orders VALUES (11, '', '', 'line@example.com', '01711234567', 'DE', 1, 0, 300), (12, '', '', 'line@example.com', '01711234567', 'DE', 2, 0, 300), (13, '', '', 'line@example.com', '01711234567', 'DE', 0, 0, 300),
		(14, '', '', 'line@example.com', '01711234567', 'DE', 99, 0, 300), (15, '', '', 'line@example.com', '', '', 3, 0, 450), (16, '', '', 'line@example.com', '', '', 3, 0, 700),
		(17, '', '', 'ayla@example.com', '01719999999', 'DE', 1, 0, 300),
		(501, 'Filiz', 'Ay', 'name@example.com', '', '', 0, 0, 300), (502, 'EMRE ', 'or', 'name@example.com', '', '', 0, 0, 300), (503, '', '', 'name@example.com', '', '', 0, 0, 300), (504, 'Filiz', 'Ay', 'name@example.com', '', '', 4, 0, 300),
		(505, 'Filiz', 'Ay', 'name@example.com', '', '', 1, 0, 300), (511, 'GUL', 'ay', 'same@example.com', '', '', 0, 0, 300), (512, 'Filiz', 'Ay', 'two@example.com', '', '', 0, 0, 300), (513, 'Hale', 'Ay', 'two@example.com', '', '', 0, 0, 300)",
	"INSERT INTO whatsapp_outbox VALUES (21, 300, '491711234567', 1, NULL), (22, 300, '491711234567', 2, NULL), (23, 300, '491711234567', 0, NULL), (24, 300, '491711234567', 99, NULL), (25, 300, '491711234567', 0, 'order:11:received')",
	// A campaign's, an order's; one about Ayla's order that has another number.
	"INSERT INTO sms_outbox VALUES (31, 300, '491711234567', 'smscampaign:5:1'), (32, 300, '491711234567', 'smscampaign:5:2'), (33, 300, '491711234567', NULL), (34, 300, '491711234567', 'order:11:received'),
		(35, 300, '491711234567', 'order:17:shipped'), (36, 300, '491711234567', 'smscampaign:5:3'), (37, 700, '491711234567', 'smscampaign:5:3'), (38, 300, '491711234567', 'flow:1:x:2')",
	"INSERT INTO waiting_tickets VALUES (41, '', 'line@example.com', '', 1, 300), (42, '', '', '491711234567', 1, 300), (43, '', 'line@example.com', '', 0, 300)",
	"INSERT INTO feedback_responses VALUES (51, '" . sha1('line@example.com') . "', 1, 300), (52, '" . sha1('491711234567') . "', 1, 300), (53, '" . sha1('line@example.com') . "', 0, 300)",
	"INSERT INTO email_recipients VALUES (61, 'line@example.com', 1), (62, 'line@example.com', 2), (63, 'line@example.com', 0), (64, 'line@example.com', 99), (65, 'line@example.com', 3)",
	"INSERT INTO mail_outbox VALUES (71, 300, 'line@example.com', '" . sprintf($source, 11) . "'), (72, 300, 'line@example.com', '" . sprintf($source, 17) . "'), (73, 300, 'line@example.com', '{\"to\":\"x\"}'),
		(74, 300, 'line@example.com', '{\"source\":\"form:101\"}')",
	"INSERT INTO watchers VALUES (81, 9, 'line@example.com'), (82, 0, 'line@example.com'), (83, 77, 'line@example.com')",
	// Ayla's account booked for herself, and for Bora.
	"INSERT INTO bookings VALUES (91, 'Ayla Kaya', 'line@example.com', 9), (92, 'BORA  ak', 'line@example.com', 9), (93, '', 'line@example.com', 0)",
	"INSERT INTO chat_conversations VALUES (95, 'line@example.com', '', 9), (96, 'line@example.com', '', 0), (97, 'same@example.com', 'Filiz Ay', 0)",
	// Ayla's form: her own address, and a referee's; one of nobody.
	"INSERT INTO forms VALUES (101, 7, 1, 0, 1, 300), (102, 7, 1, 0, 1, 300), (103, 7, 0, 0, 1, 300), (104, 7, 2, 0, 1, 300)",
	"INSERT INTO form_fields VALUES (201, 7, 'email_address', 'email address'), (202, 7, '', 'email address')",
	"INSERT INTO form_data VALUES (301, 101, 0, 201, 'line@example.com'), (302, 102, 0, 202, 'line@example.com'), (303, 103, 0, 202, 'line@example.com'), (304, 0, 11, 205, 'line@example.com'), (305, 0, 17, 205, 'line@example.com')",
	// Numbers: Berk's, with records in Ayşe's name; Can's alone; Deniz's, with
	// WhatsApp names; Eda's; two without a name; a family's.
	"INSERT INTO contacts (id, first_name, last_name, email_address, mobile_phone) VALUES (6, 'Berk', 'Su', 'berk@example.com', '0171 5000001'), (8, 'Can', 'Tan', 'can@example.com', '0171 5000002'), (9, 'Deniz', 'Ak', 'deniz@example.com', '0171 5000003'),
		(10, 'Eda', 'Oz', 'eda@example.com', '0171 5000004'), (11, '', '', 'nameless@example.com', '0171 5000005'), (12, '', '', 'nobody@example.com', '0171 5000006'), (13, 'Fatma', 'Un', 'fatma@example.com', '0171 5000007'), (14, 'Galip', 'Un', 'galip@example.com', '0171 5000007')",
	"INSERT INTO orders VALUES (701, 'Ayşe', 'Er', 'ayse@example.com', '01715000001', 'DE', 0, 0, 300)",
	"INSERT INTO waiting_tickets VALUES (601, 'Ayşe Er', '', '491715000001', 0, 300), (602, 'BERK  su', '', '491715000001', 0, 300), (603, 'can tan', '', '491715000002', 0, 300), (604, 'Ali Er', '', '491715000005', 0, 300), (605, 'Ali Er', '', '491715000006', 0, 300), (606, 'Veli Er', '', '491715000006', 0, 300)",
	"INSERT INTO sms_outbox VALUES (611, 300, '491715000001', NULL), (612, 300, '491715000001', 'order:701:shipped'), (613, 300, '491715000002', NULL), (614, 300, '491715000002', 'erp_overdue:408'), (615, 300, '491715000005', NULL), (616, 300, '491715000006', NULL)",
	'ALTER TABLE erp_accounts ADD COLUMN title TEXT DEFAULT \'\'',
	"INSERT INTO erp_accounts VALUES (408, '', 0, 300, 'Tan Ltd')",
	"INSERT INTO whatsapp_inbox VALUES (621, 300, '491715000001', '', 0), (622, 300, '491715000002', '', 0), (623, 300, '491715000003', 'Dnz', 9), (624, 300, '491715000003', 'DNZ', 0), (625, 300, '491715000003', 'deniz ak', 0), (626, 300, '491715000003', 'Yildiz AS', 0), (627, 300, '491715000003', '', 0),
		(628, 300, '491719000000', 'eda abla', 10), (629, 300, '491715000004', 'Eda Abla', 0), (630, 300, '491715000007', 'Un ailesi', 13), (631, 300, '491715000007', 'Un ailesi', 14), (632, 300, '491715000007', 'Un ailesi', 0)",
	// Workspace conversations: Hasan's number, whose conversations are also
	// Ayla's, Ayla's account's, a gone contact's and both holders' of Cem's
	// contact number; Ilke's; Jale's; Kaan's; one Lale and Mert share.
	'CREATE TABLE ws_mail_conversations (id INT, box_id INT DEFAULT 1, customer_email TEXT DEFAULT \'\', customer_name TEXT, customer_phone TEXT, contact_id INT, user_id INT, created_at INT)',
	'CREATE TABLE ws_mail_items (id INT, conversation_id INT, direction TEXT, from_name TEXT)',
	"INSERT INTO contacts (id, first_name, last_name, email_address, mobile_phone) VALUES (20, 'Hasan', 'Ay', 'hasan@example.com', '0171 5000010'), (21, 'Ilke', 'Er', 'ilke@example.com', '0171 5000011'), (22, 'Jale', 'Un', 'jale@example.com', '0171 5000012'),
		(23, 'Kaan', 'Su', 'kaan@example.com', '0171 5000013'), (24, 'Lale', 'Oz', 'lale@example.com', '0171 5000014'), (25, 'Mert', 'Oz', 'mert@example.com', '0171 5000014'),
		(26, 'Nihal', 'Er', 'nihal@example.com', '0171 5000015')",
	"INSERT INTO ws_mail_conversations (id, customer_name, customer_phone, contact_id, user_id, created_at) VALUES (801, 'Ayla', '491715000010', 1, 0, 300), (802, 'Haso', '491715000010', 20, 0, 300), (803, 'HASAN ay', '491715000010', 0, 0, 300), (804, 'Zeki', '491715000010', 99, 0, 300),
		(805, '', '491715000010', 0, 9, 300), (806, 'Eski', '491715000010', 3, 0, 450), (807, 'Cem', '491715000010', 3, 0, 700),
		(811, 'Ilk', '491715000011', 21, 0, 300), (812, 'ILK', '491715000011', 0, 0, 300), (813, 'Baska Biri', '491715000011', 0, 0, 300), (814, 'ilk abla', '491715000011', 0, 0, 300), (815, 'Ilk abla', '491719999998', 21, 0, 300),
		(821, '', '491715000012', 0, 0, 300), (822, 'Jale Un', '491715000012', 0, 0, 300),
		(831, 'Kaan', '491715000013', 23, 0, 300), (832, 'Kaan', '491715000013', 23, 0, 300), (833, 'Kaan', '491715000013', 23, 0, 300), (834, 'Ayla', '491715000013', 1, 0, 300),
		(841, '', '491715000014', 24, 0, 300), (842, '', '491715000014', 25, 0, 300), (843, '', '491715000014', 0, 0, 300), (844, 'Zeki', '491715000014', 99, 0, 300),
		(851, 'NIHAL er', '491715000015', 99, 0, 300), (852, '', '491715000015', 99, 0, 300), (853, 'Nihos', '491715000015', 3, 0, 450), (854, 'nihos', '491719999997', 26, 0, 300)",
	"INSERT INTO ws_mail_items VALUES (1, 831, 'in', 'Kaan'), (2, 831, 'in', 'Ali V'), (3, 832, 'in', 'Kaan'), (4, 832, 'out', 'Staff'), (5, 833, 'in', 'Kaan'), (6, 833, 'in', 'kaan  SU'), (7, 833, 'in', 'Kaptan'), (8, 834, 'in', 'Ayla'), (9, 834, 'in', 'Ali V')",
	"INSERT INTO whatsapp_inbox VALUES (640, 300, '491715000013', 'Kaptan', 23), (641, 300, '491715000013', 'Kaan', 23)",
	"INSERT INTO record_revisions VALUES (1, 101, '{\"201\":[\"Line@example.com\"]}'), (2, 102, '{\"201\":[\"line@example.com\"],\"202\":[\"line@example.com\"]}'), (3, 103, '{\"202\":[\"line@example.com\"]}')",
) as $sql) {
	state::$pdo->exec($sql);
}

// --- what a request takes ----------------------------------------------------

function ids($table, $where)
{
	return ($where !== '') ? array_map('intval', db_values('SELECT id FROM ' . $table . ' WHERE ' . $where . ' ORDER BY id')) : array();
}

/** By the erasure's own conditions, with the scope it builds. */
function taken(array $input, $table = '')
{
	$found = pg_privacy_export_find($input);
	$person = $found['person'];
	$whose = function_exists(__NAMESPACE__ . '\\pg_privacy_whose') ? pg_privacy_whose($found) : ($found['meant'] ?? null);
	$scope = array('meant' => $whose, 'contact_ids' => $person['contact_ids'], 'user_ids' => $person['user_ids'], 'emails' => $person['emails'])
		+ (is_array($whose) ? array('own' => array('emails' => $whose['own'])) : array());
	$scope['phones'] = pg_privacy_person_numbers($found);
	$scope['number_meant'] = pg_privacy_number_meant($found, $scope['phones']);
	$scope['feedback_hashes'] = pg_feedback_person_hashes(array_merge($scope['emails'], $scope['phones']));

	if ($table !== '') {
		pg_privacy_address_left(null, array(), true);
		pg_privacy_address_left_by(null, true);

		return array(
			'asked'  => !empty($found['choose']),
			'names'  => array_column($found['people']['people'] ?? array(), 'name'),
			'taken'  => ids($table, pg_privacy_erase_where(array('contact_id' => 'contact_ids', 'billing_email_address' => 'emails'), $scope, $table)),
			'left'   => pg_privacy_address_left(),
			'marked' => is_array($whose) ? count(pg_privacy_address_marks($person['emails'], $whose['own'], pg_privacy_address_left_by())) : 0,
		);
	}

	$got = array(
		'asked'  => !empty($found['choose']) || !empty($found['number']),
		'orders' => pg_privacy_erase_order_ids($scope),
		'copied' => ids('orders', pg_privacy_export_orders_where($person['user_ids'], $person['contact_ids'], $person['emails'], false, $whose)),
	);

	foreach (pg_privacy_erase_tables() as $table => $spec) {
		$got[$table] = ids($table, pg_privacy_erase_where($spec['find'], $scope, $table));
	}

	$got['cells'] = pg_privacy_address_cell_ids(array(301, 302, 303, 304, 305), $whose);
	$got['revised'] = pg_privacy_address_form_ids(array(101, 102, 103), $whose);

	return $got;
}

/** What a number's records come to: those taken, and what is said of the rest. */
function of_number(array $input)
{
	$got = taken($input);
	$number = pg_privacy_export_find($input)['number'] ?? null;

	return array(
		'asked'    => is_array($number),
		'taken'    => array_merge($got['waiting_tickets'], $got['sms_outbox'], $got['whatsapp_inbox']),
		'left'     => $number['left'] ?? 0,
		'named'    => $number['named'] ?? 0,
		'profiles' => $number['profiles'] ?? 0,
		'marked'   => function_exists(__NAMESPACE__ . '\\pg_privacy_number_left') ? pg_privacy_number_left(array('number' => $number)) : array(),
	);
}

/** The key of a name, as the form of its tick sends it. */
function tick($name)
{
	return array('n' . substr(hash('sha256', pg_privacy_name_fold($name)), 0, 24));
}

// Ayla's contact and account have another address and number today: records
// of hers say that those of Bora were not his alone.
$all = array('people' => tick('Bora Ak'), 'address_only' => true, 'number_only' => true);
$got = array(
	'bora_unsaid' => taken(array('contact_id' => 2)),
	'bora_named'  => taken(array('contact_id' => 2, 'people' => tick('Bora Ak'))),
	'bora'        => taken(array('contact_id' => 2) + $all),
	'by_address'  => taken(array('email' => 'line@example.com') + $all),
	'ayla'        => taken(array('contact_id' => 1)),
	'ayla_all'    => taken(array('contact_id' => 1, 'number_only' => true)),
	'bora_names'  => array_map(function ($one) { return array($one['name'], $one['contact_ids'], !empty($one['tied'])); }, array_values(pg_privacy_export_find(array('contact_id' => 2))['people']['people'] ?? array())),
	'bora_number' => array_intersect_key(pg_privacy_export_find(array('contact_id' => 2))['number'] ?? array(), array('shared' => 1, 'ticked' => 1)),
	'signs'       => array(
		'own_name' => pg_privacy_tied_signs(array(array('value' => 'v', 'contact_id' => 1, 'user_id' => 9, 'name' => 'BORA  ak')), array('bora ak')),
		'contact'  => array_column(pg_privacy_tied_signs(array(array('value' => 'v', 'contact_id' => 1, 'user_id' => 0, 'name' => '')), array('bora ak')), 'name'),
		'account'  => array_column(pg_privacy_tied_signs(array(array('value' => 'v', 'contact_id' => 0, 'user_id' => 9, 'name' => '')), array('bora ak')), 'name'),
		'same'     => pg_privacy_tied_signs(array(array('value' => 'v', 'contact_id' => 1, 'user_id' => 0, 'name' => '')), array('ayla kaya')),
	),
);

$got['name'] = array(
	'not_said' => taken(array('contact_id' => 4), 'orders'),
	'emre'     => taken(array('contact_id' => 4, 'people' => tick('Emre Or')), 'orders'),
	'filiz'    => taken(array('email' => 'name@example.com', 'people' => tick('Filiz Ay')), 'orders'),
	'both'     => taken(array('contact_id' => 4, 'people' => array_merge(tick('Emre Or'), tick('Filiz Ay')), 'address_only' => true), 'orders'),
	'same'     => taken(array('contact_id' => 5), 'orders'),
	'two'      => taken(array('email' => 'two@example.com'), 'orders'),
);
$got['lines'] = function_exists(__NAMESPACE__ . '\\pg_privacy_tied_contact_lines') ? pg_privacy_tied_contact_lines(array('line@example.com'), array(2)) : array();
$got['accounts'] = function_exists(__NAMESPACE__ . '\\pg_privacy_tied_accounts')
	? pg_privacy_tied_accounts(array('meant' => pg_privacy_whose(pg_privacy_export_find(array('contact_id' => 2) + $all)), 'emails' => array('line@example.com'))) : array();
/** The Workspace conversations a number finds, and what is said of the rest. */
function of_talks(array $input)
{
	$found = pg_privacy_export_find($input);
	$phones = pg_privacy_person_numbers($found);
	$meant = pg_privacy_number_meant($found, $phones);
	$number = $found['number'] ?? array();

	return array(
		'asked'    => isset($found['number']),
		'taken'    => ids('ws_mail_conversations', pg_privacy_address_where('ws_mail_conversations', 'customer_phone', $phones, $meant)),
		'stays'    => pg_privacy_ws_conversations(array('phones' => $phones, 'number_meant' => $meant)),
		'left'     => $number['left'] ?? 0,
		'profiles' => $number['profiles'] ?? 0,
		'others'   => $found['talks']['others'] ?? 0,
		'counted'  => pg_privacy_number_left($found)['left'],
		'marked'   => pg_privacy_number_left($found)['numbers'],
		'mixed'    => function_exists(__NAMESPACE__ . '\\pg_privacy_talks_mixed') ? pg_privacy_talks_mixed($found) : 0,
	);
}

foreach (array('hasan' => 20, 'ilke' => 21, 'jale' => 22, 'kaan' => 23, 'lale' => 24, 'nihal' => 26) as $who => $id) {
	$got['talks'][$who] = of_talks(array('contact_id' => $id));
	$got['talks'][$who . '_ticked'] = of_talks(array('contact_id' => $id, 'number_only' => true));
}

$got['number'] = array();

foreach (array('berk' => array('contact_id' => 6), 'ayse' => array('email' => 'ayse@example.com'), 'can' => array('contact_id' => 8), 'deniz' => array('contact_id' => 9), 'eda' => array('contact_id' => 10), 'one_name' => array('contact_id' => 11), 'two_names' => array('contact_id' => 12), 'fatma' => array('contact_id' => 13)) as $who => $input) {
	$got['number'][$who] = of_number($input);
	$got['number'][$who . '_ticked'] = of_number($input + array('number_only' => true));
}

// --- what waits in a queue ----------------------------------------------------

$home = 'home@example.com';
$phone = '491716000001';
$booking = function ($id, $name, $email, $user_id = 0) { return array('booking.created', array('id' => $id, 'user_id' => $user_id, 'name' => $name, 'email' => $email)); };
$ticket = function ($id, $name, $number, $contact_id = 0) { return array('queue.joined', array('id' => $id, 'contact_id' => $contact_id, 'name' => $name, 'phone' => $number, 'email' => '')); };
$whatsapp = function ($id, $profile, $number, $contact_id = 0) { return array('whatsapp.received', array('id' => $id, 'from' => $number, 'profile_name' => $profile, 'body' => 'hello', 'contact_id' => $contact_id)); };
$events = array(
	'berk_customer'  => array('customer.updated', array('id' => 31, 'email' => $home)),
	'ayse_customer'  => array('customer.updated', array('id' => 32, 'email' => $home)),
	'berk_order'     => array('order.created', array('id' => 801, 'notes' => 'ring')),
	'ayse_order'     => array('order.created', array('id' => 802, 'notes' => 'write to ' . $home)),
	'nobody_order'   => array('order.created', array('id' => 803, 'notes' => 'ring')),
	'berk_booking'   => $booking(811, 'Berk Su', $home),
	'ayse_booking'   => $booking(812, 'Ayşe Er', $home),
	// Its record is gone.
	'berk_named'     => $booking(891, 'BERK  su', $home),
	'ayse_named'     => $booking(892, 'Ayşe Er', $home),
	'nameless'       => $booking(893, '', $home),
	'berk_ticket'    => $ticket(821, '', $phone, 31),
	'ayse_ticket'    => $ticket(822, '', $phone, 32),
	'nobody_ticket'  => $ticket(823, '', $phone),
	'ayse_by_number' => $ticket(894, 'Ayşe Er', $phone),
	'bounce'         => array('mail.bounced', array('address' => $home, 'contact_id' => 32)),
	// One person's address and number.
	'can_customer'   => array('customer.updated', array('id' => 33, 'email' => 'own@example.com')),
	'can_booking'    => $booking(895, 'Can Tan', 'own@example.com'),
	'can_nameless'   => $booking(896, '', 'OWN@example.com'),
	'can_ticket'     => $ticket(897, '', '491716000002'),
	'can_for_child'  => $booking(813, 'Mini Tan', 'other@example.com', 71),
	'can_linked'     => array('workspace.wtable.row.created', array('cells' => array('4' => array('kind' => 'contact', 'id' => 33)))),
	'can_strange'    => $booking(898, 'Nil Ay', 'own@example.com'),
	'eda_ticket'     => $ticket(824, '', '491716000002', 34),
	'eda_booking'    => $booking(814, 'Eda Oz', 'own@example.com', 72),
	'eda_says_can'   => array('order.created', array('id' => 804, 'notes' => 'Can Tan, own@example.com')),
	'account_says'   => array('erp.receipt.created', array('id' => 1, 'account_id' => 77, 'description' => 'from own@example.com')),
	// A number another contact has too, with no record of it left.
	'last_ticket'    => $ticket(899, '', '491716000003'),
	'last_profile'   => $whatsapp(899, 'Somebody', '491716000003'),
	'product'        => array('product.updated', array('id' => 31, 'name' => 'Tea')),
);

foreach (array(
	"INSERT INTO contacts (id, first_name, last_name, email_address, mobile_phone) VALUES (31, 'Berk', 'Su', 'home@example.com', '0171 6000001'), (32, 'Ayşe', 'Er', 'home@example.com', '0171 6000001'), (33, 'Can', 'Tan', 'own@example.com', '0171 6000002'), (34, 'Eda', 'Oz', 'eda34@example.com', ''),
		(35, 'Lale', 'Ak', 'lale@example.com', '0171 6000003'), (36, 'Mert', 'Ok', 'mert@example.com', '0171 6000003')",
	"INSERT INTO user VALUES (71, 'can', 'own@example.com', 33), (72, 'eda', 'eda34@example.com', 34)",
	"INSERT INTO orders VALUES (801, 'Berk', 'Su', 'home@example.com', '', '', 31, 0, 300), (802, 'Ayşe', 'Er', 'home@example.com', '', '', 32, 0, 300), (803, '', '', 'home@example.com', '', '', 0, 0, 300), (804, 'Eda', 'Oz', 'eda34@example.com', '', '', 34, 0, 300)",
	"INSERT INTO bookings VALUES (811, 'Berk Su', 'home@example.com', 0), (812, 'Ayşe Er', 'home@example.com', 0), (813, 'Mini Tan', 'other@example.com', 71), (814, 'Eda Oz', 'own@example.com', 72)",
	"INSERT INTO waiting_tickets VALUES (821, '', '', '491716000001', 31, 300), (822, '', '', '491716000001', 32, 300), (823, '', '', '491716000001', 0, 300), (824, '', '', '491716000002', 34, 300)",
	'CREATE TABLE api_webhook_queue (id INTEGER, webhook_id INTEGER, event TEXT, payload TEXT)',
	'CREATE TABLE ws_events_in (id INTEGER, event TEXT, payload TEXT)',
	'CREATE TABLE ws_scheduled_queue (id INTEGER, context TEXT)',
	'CREATE TABLE ws_flow_runs (id INTEGER, status TEXT, subject_type TEXT, subject_id INTEGER, context TEXT, start_key TEXT, started_by INTEGER)',
	'CREATE TABLE ws_flow_run_steps (id INTEGER, run_id INTEGER, result TEXT)',
) as $sql) {
	state::$pdo->exec($sql);
}

foreach (array_values($events) as $index => $one) {
	list($event, $data) = $one;
	$id = $index + 1;
	$row = function ($table, array $values) { state::$pdo->prepare('INSERT INTO ' . $table . ' VALUES (' . rtrim(str_repeat('?, ', count($values)), ', ') . ')')->execute($values); };
	$row('api_webhook_queue', array($id, 1, $event, pg_json_encode_answer(array('event' => $event, 'data' => $data))));
	$row('ws_events_in', array($id, $event, pg_json_encode_answer($data)));
	$row('ws_scheduled_queue', array($id, pg_json_encode_answer(array('event' => $event, 'payload' => $data))));
	$row('ws_flow_runs', array($id, 'waiting', '', 0, pg_json_encode_answer(array('event' => $event, 'event_payload' => $data)), '', 0));
	$row('ws_flow_run_steps', array($id, $id, pg_json_encode_answer($data)));
}

/** What an erasure does with each place's rows: theirs, said, and what is counted. */
function waiting(array $input, array $names, array $events)
{
	$found = pg_privacy_export_find($input);
	$whose = pg_privacy_whose($found);
	$person = $found['person'];
	$scope = array('meant' => $whose, 'contact_ids' => $person['contact_ids'], 'user_ids' => $person['user_ids'], 'emails' => $person['emails'], 'names' => $names, 'form_ids' => array(),
		'plain_emails' => $whose['address_only'] ? $person['emails'] : $whose['own'], 'own' => array('emails' => $whose['own']), 'other_booking_ids' => array(813)) + pg_privacy_old_scope($found);
	$scope['order_ids'] = pg_privacy_erase_order_ids($scope);
	$scope['phones'] = pg_privacy_person_numbers($found);
	$scope['number_meant'] = pg_privacy_number_meant($found, $scope['phones']);
	$scope['feedback_hashes'] = array();

	if (function_exists(__NAMESPACE__ . '\\pg_privacy_waiting_scope')) {
		$scope = pg_privacy_waiting_scope($scope, $found, $input);
	}

	$records = pg_privacy_address_left();
	$scope = pg_privacy_webhook_scope(pg_privacy_flow_scope($scope));
	$labels = array_keys($events);
	$label = function (array $ids) use ($labels) {
		$is = array_map(function ($id) use ($labels) { return $labels[$id - 1]; }, $ids);
		sort($is);

		return $is;
	};
	$payloads = array();

	foreach (db_items('SELECT id, webhook_id, event, payload FROM api_webhook_queue') as $row) {
		$new = pg_privacy_webhook_payload($row, $scope, pg_privacy_names_pattern($names), 'Gone');

		if ($new !== null) {
			$payloads[$labels[$row['id'] - 1]] = json_decode($new, true)['data'];
		}
	}

	$found = isset($scope['waiting']) ? pg_privacy_number_with_waiting($found, $scope['waiting']->numbers, !empty($input['number_only'])) : $found;

	return array(
		'events'   => $label($scope['flow_event_ids']),
		'starts'   => $label($scope['flow_start_ids']),
		'runs'     => $label($scope['flow_open_ids']),
		'said'     => array($label($scope['flow_said_event_ids']), $label($scope['flow_said_start_ids']), $label($scope['flow_said_run_ids'])),
		'webhooks' => $label($scope['webhook_event_ids']),
		'payloads' => $payloads,
		'left'     => pg_privacy_address_left() - $records,
		'number'   => array_intersect_key($found['number'] ?? array(), array('left' => 1, 'named' => 1, 'only' => 1, 'ticked' => 1)),
		'asked'    => isset($found['people']['number']),
	);
}

$got['waiting'] = array(
	'berk'        => waiting(array('contact_id' => 31, 'people' => tick('Berk Su')), array('Berk Su'), $events),
	'berk_ticked' => waiting(array('contact_id' => 31, 'people' => tick('Berk Su'), 'address_only' => true, 'number_only' => true), array('Berk Su'), $events),
	'ayse'        => waiting(array('contact_id' => 32, 'people' => tick('Ayşe Er')), array('Ayşe Er'), $events),
	'ayse_ticked' => waiting(array('contact_id' => 32, 'people' => tick('Ayşe Er'), 'address_only' => true, 'number_only' => true), array('Ayşe Er'), $events),
	'can'         => waiting(array('contact_id' => 33, 'people' => tick('Can Tan'), 'address_only' => true, 'number_only' => true), array('Can Tan'), $events),
	'lale'        => waiting(array('contact_id' => 35), array('Lale Ak'), $events),
	'lale_ticked' => waiting(array('contact_id' => 35, 'number_only' => true), array('Lale Ak'), $events),
);

echo json_encode($got);
