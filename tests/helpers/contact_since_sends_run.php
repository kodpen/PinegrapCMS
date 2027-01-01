<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs what sends for a record over an in-memory SQLite site where contact
 * number 7 was given again at 500, and prints as JSON whom each would write
 * to: a record of the earlier holder with an address of its own, one without,
 * and one of today's holder. Nothing is sent. A process of its own, because
 * the test runner has the real db() family.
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

// A notice of a newer PHP must not stand before the JSON.
error_reporting(E_ALL & ~E_DEPRECATED);
define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');
define('PG_VOLUNTEER_PASS_ROWS', 50);
define('WS_FLOW_NO_ORDER_WINDOW', 2160000);
define('WS_FLOW_NO_ORDER_PAGE', 500);
define('WS_FLOW_NO_ORDER_PAGES', 10);
define('WS_FLOW_STARTS_HOURLY', 100);
define('WS_FLOW_MAX_OPEN_RUNS', 100);

class db { public static $con; }

$sqlite = class_exists('Pdo\\Sqlite') ? 'Pdo\\Sqlite' : 'PDO';
$pdo = new $sqlite('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->{($sqlite === 'PDO') ? 'sqliteCreateFunction' : 'createFunction'}('UNIX_TIMESTAMP', function () { return 1000; });
$pdo->{($sqlite === 'PDO') ? 'sqliteCreateFunction' : 'createFunction'}('NOW', function () { return '2026-12-03 10:00:00'; });
$pdo->{($sqlite === 'PDO') ? 'sqliteCreateFunction' : 'createFunction'}('IF', function ($test, $yes, $no) { return $test ? $yes : $no; }, 3);
$log = array();
$sent = array();
$kept = '';

function _run($sql) { return $GLOBALS['pdo']->query(str_replace(' <=> ', ' IS ', $sql)); }
function db($sql) { return _run($sql); }
function db_q($sql, $params = array()) { $query = $GLOBALS['pdo']->prepare($sql); $query->execute(array_values($params)); return $query; }
function db_items($sql) { return _run($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { $row = _run($sql)->fetch(PDO::FETCH_ASSOC); return $row ? $row : null; }
function db_values($sql) { return _run($sql)->fetchAll(PDO::FETCH_COLUMN); }
function db_value($sql) { $value = _run($sql)->fetchColumn(); return ($value === false) ? null : $value; }
function e($text) { return str_replace("'", "''", (string) $text); }
function escape($text) { return e($text); }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function pg_log_lang($text) { return lang($text); }
function log_activity($text, $user = '') { $GLOBALS['log'][] = $text; }
function pg_config_text($name) { return $GLOBALS['kept']; }
function pg_config_text_save($name, $value) { $GLOBALS['kept'] = $value; return true; }
function pg_audit_ready() { return true; }
function pg_schema_has($table, $column = null) { return true; }
function pg_privacy_normalize_email($email) { return strtolower(trim((string) $email)); }
function pg_privacy_shown_address($address) { return (string) $address; }
function pg_order_item_active_sql() { return ''; }
function pg_calendar_event_returned_sql($of = '') { return '0'; }
function pg_calendar_event_text_contacts(array $rows) { return $rows; }
function pg_stock_notify_email($value) { return (strpos((string) $value, '@') !== false) ? (string) $value : ''; }
function pg_order_legal_acceptance_read($json, $ip, $now, $served = array()) { return array('language' => ''); }
function pg_tr_served_languages() { return array(); }
function pg_tr_suspend($on) { }
function pg_auto_campaign_words_translated($profile, $order_id) { return $profile; }
function test_insert_id() { return $GLOBALS['pdo']->lastInsertId(); }
function test_affected() { return 1; }

// Volunteers.
function pg_volunteer_send_hour($now) { return true; }
function pg_volunteer_add_days($day, $days) { return date('Y-m-d', strtotime($day . ' ' . $days . ' days')); }
function pg_volunteer_shift_decode($row) { return array('id' => (int) $row['id'], 'programme_id' => 1); }
function pg_volunteer_reminder_due($shift, $now) { return true; }
function pg_volunteer_programme_get($id) { return array('call_channels' => array('email')); }
function pg_volunteer_reminder_allowed($channels) { return $channels; }
function pg_volunteer_sms_provider($allowed) { return ''; }
function pg_volunteer_send($programme, $shift, $person, $what, $allowed, $provider)
{
	$GLOBALS['sent'][(int) $person['id']] = trim($person['first_name'] . ' ' . $person['email_address'] . ' ' . $person['mobile_phone']);

	return (string) $person['email_address'];
}

// Forms.
function pg_fs_contact_email($contact_id) { return ''; }

// A submitted form's WhatsApp message, as it is queued.
function pg_whatsapp_form_options() { return array(); }
function pg_whatsapp_form_normalize($options, $page_id) { return array('on' => true, 'phone_field' => 1, 'template' => 'hello|en', 'vars' => array()); }
function pg_whatsapp_ready() { return true; }
function pg_form_answers_as_text($form_id) { return array(); }
function pg_whatsapp_form_values($rows) { return array('field:1' => '5550000001'); }
function pg_whatsapp_template_find($name, $language) { return array('id' => 1, 'name' => $name, 'language' => $language, 'category' => 'utility'); }
function pg_staff_lang($build) { return $build(); }
function pg_whatsapp_message_components($template, $vars, $values) { return array('ok' => true, 'components' => array()); }
function pg_sms_dial($number) { return $number; }
function pg_whatsapp_enqueue($number, $template, $more) { $GLOBALS['queued'] = $number . '/' . $more['contact_id']; return array('ok' => true); }

// Flows.
function ws_flow_run_context($run) { return array(); }
function ws_flow_mail_person_source($type, $id, $context) { return array($type, $id); }
function ws_flow_reservation_over_line($context, $run = array()) { return ''; }
function ws_flow_address_held_line($context) { return ''; }
function ws_rights_for_id($id) { return array(); }
function ws_can_read_channel($rights, $channel) { return true; }
function ws_step_record_get_read($owner, $kind, $id) { return true; }
function ws_flow_marketplace_buyer($kind, $row) { return false; }
function ws_step_sms_phone_of($kind, $row) { return is_array($row) ? (string) ($row['mobile_phone'] ?? '') : ''; }
function pg_sms_contact_countries($row) { return array_filter(array((string) ($row['home_country'] ?? ''), (string) ($row['business_country'] ?? ''))); }
function pg_sms_number($phone, $countries) { return $phone . implode('', $countries); }
function ws_channel($id) { return array('id' => $id); }

// Customers who have not ordered: who a flow would start about.
function pg_customer_rhythm_disabled_contacts($contacts, $accounts) { return array(); }
function ws_flow_no_order_started_where($order_ids) { return '1 = 1'; }
function ws_flow_no_order_refusal($viewer) { return ''; }
function ws_flow_anchor_normalize($kind, $config) { return array('days' => 30); }
function ws_flow_builder_kind($viewer) { return 'staff'; }
function ws_viewer_contacts_open($viewer, $ids) { return $ids; }
function ws_flow_no_order_start($flow, $version, $trigger, $fill, $pick) { $GLOBALS['started'][] = (int) $pick['contact_id']; return 1; }

// Follow-ups and moved tickets hand their mail to the one function that makes
// automatic e-mails.
function pg_email_campaign_follow_up_action($profile_id, $recipient) { return $recipient + array('action' => 'email_campaign_sent', 'action_item_id' => 9); }
function create_auto_email_campaigns($properties) { pg_auto_campaigns_write($properties); }

// No record here is one a message may come too late for.
function ws_flow_record_not_due($owner, $run) { return ''; }

function pg_email_address_sql($column, $address) { return "LOWER(" . $column . ") = '" . strtolower($address) . "'"; }

/**
 * The named functions of a product file, as they are.
 *
 * @param string   $file
 * @param string[] $functions
 */
function _take($file, array $functions)
{
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file));

	foreach ($functions as $function) {
		$start = strpos($source, "\nfunction " . $function . '(');

		if ($start !== false) {
			eval(str_replace(array('mysqli_insert_id(db::$con)', 'mysqli_affected_rows(db::$con)', "require_once(PG_FUNCTIONS_DIR . '/includes/fn/mail.php');",
				"require_once(PG_FUNCTIONS_DIR . '/includes/fn/whatsapp.php');", "require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_rich_answer.php');"), array('test_insert_id()', 'test_affected()', '', '', ''),
				substr($source, $start, strpos($source, "\n}", $start) + 2 - $start)));
		}
	}
}

require(PG_FUNCTIONS_DIR . '/includes/fn/contact_number_since.php');
require(PG_FUNCTIONS_DIR . '/includes/fn/contact_account.php');
require(PG_FUNCTIONS_DIR . '/includes/fn/submission_customer.php');
_take('includes/fn/mail.php', array('pg_auto_campaigns_write', 'pg_auto_campaign_earlier_log', 'get_submitter_email_address'));
_take('includes/fn/form_subscription.php', array('pg_fs_hold_submission'));
_take('includes/fn/volunteer_messages.php', array('pg_volunteer_reminders_run'));
_take('includes/fn/calendar_event_notice.php', array('pg_calendar_event_notice_holders'));
_take('includes/fn/email_campaign_send.php', array('pg_email_campaign_create_follow_ups'));
_take('includes/fn/order_ship_mark.php', array('pg_order_ship_mail_address'));
_take('includes/fn/event_ticket_move.php', array('pg_event_ticket_move_campaigns', 'pg_event_ticket_move_reminders'));
_take('includes/fn/whatsapp_forms.php', array('pg_whatsapp_form_message'));
_take('includes/workspace/flow_mail_person.php', array('ws_flow_mail_person'));
_take('includes/workspace/flow_sms_box.php', array('ws_step_sms_person'));
_take('includes/workspace/flow_contact_group.php', array('ws_step_contact_group_run_contact'));
_take('includes/fn/calendar_event_changed.php', array('pg_calendar_event_messages_unreserved_sql', 'pg_calendar_event_messages_unreserved', 'pg_calendar_event_messages_cancel_unreserved'));
_take('includes/workspace/flow_no_order.php', array('ws_flow_no_order_scan', 'ws_flow_no_order_last', 'ws_flow_no_order_enabled', 'ws_flow_no_order_pick', 'ws_flow_no_order_budget', 'ws_flow_no_order_start_key', 'ws_flow_no_order_crossed'));

foreach (array(
	'audit_log (id INTEGER PRIMARY KEY, created_at INT, entity_type, entity_id INT, action, label, before_json, after_json)',
	'contacts (id INT, email_address, first_name, last_name, mobile_phone, home_country, business_country, opt_in INT, erp_account_id INT DEFAULT 0)',
	'orders (id INT, contact_id INT, order_date INT, billing_email_address, user_id INT, type, status, legal_acceptance, order_number, follows_kind DEFAULT \'\')',
	'order_items (id INT, order_id INT, calendar_event_id INT, recurrence_number INT, quantity INT)',
	'user (user_id INT, user_email, user_role INT, user_manage_forms, user_contact INT, user_created INT)',
	'forms (id INT, contact_id INT, submitted_timestamp INT, user_id INT, ip_address INT, order_id INT, reference_code)',
	'bookings (id INT, order_id INT, created_at INT)',
	'form_fields (id INT, contact_field, type)',
	'form_data (id INT, form_id INT, form_field_id INT, data)',
	'erp_accounts (id INT, contact_id INT, created_at INT, email, phone, country_code, overdue_notify_days INT)',
	'volunteers (id INT, contact_id INT, applied_at INT, call_channel, link_hash, link_issued_at INT, state)',
	'volunteer_signups (volunteer_id INT, shift_id INT, state)',
	'volunteer_shifts (id INT, programme_id INT, start_time, reminded_at INT)',
	'volunteer_programmes (id INT)',
	'ws_mail_conversations (id INT, contact_id INT, customer_email, channel_id INT, created_at INT)',
	'ws_channels (id INT)',
	'ws_flow_runs (id INT, flow_id INT, status, started_at INT, actor_id INT, start_key)',
	'calendar_events (id INT, name)',
	'page (page_id INT, page_name)',
	"email_campaign_profiles (id INT, name, subject, format DEFAULT 'plain_text', body, page_id INT, from_name, from_email_address, reply_email_address, bcc_email_address,
		schedule_time DEFAULT '00:00:00', schedule_length INT DEFAULT 0, schedule_unit DEFAULT 'days', schedule_period DEFAULT 'after', schedule_base DEFAULT 'action', purpose DEFAULT 'transactional',
		created_user_id INT, enabled INT DEFAULT 1, action, action_item_id)",
	'email_campaigns (id INTEGER PRIMARY KEY, type, email_campaign_profile_id INT, action, action_item_id INT, calendar_event_recurrence_number INT, order_id, from_name, from_email_address, reply_email_address,
		bcc_email_address, subject, format, body, page_id, start_time, status, purpose, created_user_id, created_timestamp INT, last_modified_user_id, last_modified_timestamp)',
	'email_recipients (id INTEGER PRIMARY KEY, email_campaign_id INT, type, email_address, contact_id INT)',
) as $table) {
	$pdo->exec('CREATE TABLE ' . $table);
}

$pdo->exec("INSERT INTO audit_log VALUES (1, 500, 'contact', 7, 'delete', 'cem@example.test', '{}', NULL)");
$pdo->exec("INSERT INTO contacts VALUES (7, 'ada@example.test', 'Ada', 'Holder', '+905550000007', 'TR', '', 1, 0)");
$pdo->exec("INSERT INTO audit_log VALUES (2, " . (time() - 10 * 86400) . ", 'contact', 8, 'delete', '', '{}', NULL)");
$pdo->exec("INSERT INTO contacts (id, email_address) VALUES (8, 'eight@example.test'), (9, 'nine@example.test')");
$pdo->exec("INSERT INTO user VALUES (1, 'staff@example.test', 1, 'yes', 0, 1)");
// 1: the earlier holder's with an address of its own, 2: without, 3: today's.
$pdo->exec("INSERT INTO orders (id, contact_id, order_date, billing_email_address, user_id, type, status, legal_acceptance, order_number) VALUES (1, 7, 100, 'cem@example.test', 0, 'local', 'complete', '', '1'), (2, 7, 100, '', 0, 'local', 'complete', '', '2'), (3, 7, 900, 'typed@example.test', 0, 'local', 'complete', '', '3')");
$pdo->exec("INSERT INTO order_items VALUES (1, 1, 40, 0, 1), (2, 2, 40, 0, 1), (3, 3, 40, 0, 1)");
$pdo->exec("INSERT INTO forms VALUES (1, 7, 100, 1, 0, 0, 'A'), (2, 7, 100, 1, 0, 0, 'B'), (3, 7, 900, 1, 0, 0, 'C')");
$pdo->exec("INSERT INTO form_fields VALUES (1, '', 'email address')");
$pdo->exec("INSERT INTO form_data VALUES (1, 1, 1, 'cem@example.test')");
$pdo->exec("INSERT INTO volunteers VALUES (2, 7, 100, 'email', '', 0, 'active'), (3, 7, 900, 'email', '', 0, 'active')");
$pdo->exec("INSERT INTO volunteer_signups VALUES (2, 1, 'signed'), (3, 1, 'signed')");
$pdo->exec("INSERT INTO volunteer_shifts VALUES (1, 1, '2026-12-03 15:00:00', 0)");
$pdo->exec("INSERT INTO volunteer_programmes VALUES (1)");
$pdo->exec("INSERT INTO ws_mail_conversations VALUES (1, 7, 'cem@example.test', 1, 100), (2, 7, '', 1, 100), (3, 7, 'ada@example.test', 1, 900)");
$pdo->exec("INSERT INTO erp_accounts VALUES (1, 7, 100, '', '+905550000001', 'TR', 0), (2, 7, 100, '', '', 'TR', 0), (3, 7, 900, '', '', 'TR', 0)");
$pdo->exec("INSERT INTO ws_channels VALUES (1)");
$pdo->exec("INSERT INTO email_campaign_profiles (id, name, subject, body, action, action_item_id) VALUES (1, 'Shipped', 'S', 'B', 'order_shipped', ''), (2, 'After', 'S', 'B', 'email_campaign_sent', '9')");

/**
 * Who the campaigns made since the last call go to, "address/contact".
 *
 * @return string[]
 */
function made()
{
	$made = db_values("SELECT email_address || '/' || contact_id FROM email_recipients WHERE email_campaign_id > " . (int) ($GLOBALS['last'] ?? 0) . ' ORDER BY id');
	$GLOBALS['last'] = (int) db_value('SELECT MAX(id) FROM email_campaigns');

	return $made;
}

/**
 * What $run gives for the records 1, 2 and 3.
 *
 * @param callable $run
 * @return array
 */
function each_record($run)
{
	return array($run(1), $run(2), $run(3));
}

$out = array();

$out['automatic'] = each_record(function ($id) {
	$order = db_item('SELECT * FROM orders WHERE id = ' . $id);
	pg_auto_campaigns_write(array('action' => 'order_shipped', 'contact_id' => $order['contact_id'], 'record' => array('orders', $id), 'email_address' => $order['billing_email_address']));

	return made();
});
$out['automatic_log'] = count(preg_grep('/earlier holder/', $log));
$log = array();
pg_auto_campaigns_write(array('action' => 'order_delivered', 'contact_id' => 7, 'record' => array('orders', 2)));
$out['no_profile_log'] = count(preg_grep('/earlier holder/', $log));
$out['ship_line'] = each_record(function ($id) {
	return pg_order_ship_mail_address(db_item('SELECT * FROM orders WHERE id = ' . $id));
});
$out['form'] = each_record(function ($id) { return get_submitter_email_address($id); });
$log = array();
$out['confirm'] = each_record(function ($id) {
	pg_fs_hold_submission($id, 7, 4);

	return strpos(end($GLOBALS['log']), 'earlier holder') !== false;
});
pg_volunteer_reminders_run('2026-12-03 10:00:00');
ksort($sent);
$out['volunteer'] = $sent;
$out['event'] = array_column(pg_calendar_event_notice_holders(40), 'email', 'order_id');

$pdo->exec("INSERT INTO email_campaigns (id, created_timestamp) VALUES (101, 100), (103, 900)");
$pdo->exec("INSERT INTO email_recipients (email_campaign_id, email_address, contact_id) VALUES (101, 'cem@example.test', 7), (103, 'ada@example.test', 7)");
made();
$out['follow_up'] = array();

foreach (array(101, 103) as $campaign) {
	pg_email_campaign_create_follow_ups($campaign, 2);
	$out['follow_up'][] = made();
}

foreach (array('order', 'form', 'mail') as $kind) {
	$out['flow_' . $kind] = each_record(function ($id) use ($kind) {
		$person = ws_flow_mail_person(array('id' => 1), array('subject_type' => $kind, 'subject_id' => $id));

		return $person['email'] . '/' . $person['contact_id'];
	});
}

foreach (array('order', 'form', 'mail') as $kind) {
	$out['group_' . $kind] = each_record(function ($id) use ($kind) {
		return ws_step_contact_group_run_contact(array('id' => 1), array('subject_type' => $kind, 'subject_id' => $id));
	});
}

foreach (array('form', 'mail') as $kind) {
	$out['sms_' . $kind] = each_record(function ($id) use ($kind) {
		return ws_step_sms_person(array('id' => 1), array('subject_type' => $kind, 'subject_id' => $id))['number'];
	});
}

// Waiting messages about date 0 of event 40, before anybody moves away: the
// earlier holder's, today's.
$pdo->exec("INSERT INTO email_campaigns (id, action, action_item_id, calendar_event_recurrence_number, status, created_timestamp) VALUES
	(201, 'calendar_event_reserved', 40, 0, 'ready', 100), (203, 'calendar_event_reserved', 40, 0, 'ready', 900), (204, 'calendar_event_reserved', 40, 0, 'ready', 950)");
$pdo->exec("INSERT INTO email_recipients (email_campaign_id, email_address, contact_id) VALUES (201, 'cem@example.test', 7), (203, 'ada@example.test', 7), (204, 'cem@example.test', 0)");
$out['moved'] = function_exists('pg_event_ticket_move_campaigns') ? array(
	pg_event_ticket_move_campaigns(array(40, 0), 7, 0, 'cem@example.test'),
	pg_event_ticket_move_campaigns(array(40, 0), 7, 0, ''),
	pg_event_ticket_move_campaigns(array(40, 0), 7, 7, ''),
) : array();

$out['whatsapp'] = each_record(function ($id) {
	pg_whatsapp_form_message(4, $id);

	return $GLOBALS['queued'];
});

// The accounts of the overdue notice, as the function reads them: the numbers
// its text message is chosen from. Asked again once the card names the older.
$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/notify.php'));
$start = strpos($source, '$account_columns = "a.id');
$account_ids = array(1, 2, 3);
$accounts = array();
$followups = false;
$read = substr($source, $start, strpos($source, "\n    }\n", $start) - $start);

foreach (array('overdue' => 0, 'overdue_named' => 2) as $name => $card) {
	$pdo->exec('UPDATE contacts SET erp_account_id = ' . $card . ' WHERE id = 7');
	eval($read);
	$out[$name] = array_map(function ($account) { return $account['phone'] . '/' . $account['contact_mobile']; }, array_values($accounts));
}

// Due messages of dates 1 and 2 of event 41. Date 1: the earlier holder gave
// the place back, today's holds one. Date 2: the other way round.
$pdo->exec("INSERT INTO orders (id, contact_id, order_date, status) VALUES (21, 7, 100, 'cancelled'), (22, 7, 900, 'complete'), (23, 7, 100, 'complete'), (24, 7, 900, 'cancelled')");
$pdo->exec("INSERT INTO order_items VALUES (21, 21, 41, 1, 1), (22, 22, 41, 1, 1), (23, 23, 41, 2, 1), (24, 24, 41, 2, 1)");
$pdo->exec("INSERT INTO email_campaigns (id, action, action_item_id, calendar_event_recurrence_number, status, created_timestamp, start_time) VALUES
	(301, 'calendar_event_reserved', 41, 1, 'ready', 100, '2026-12-01'), (302, 'calendar_event_reserved', 41, 1, 'ready', 900, '2026-12-01'),
	(303, 'calendar_event_reserved', 41, 2, 'ready', 100, '2026-12-01'), (304, 'calendar_event_reserved', 41, 2, 'ready', 900, '2026-12-01')");
$pdo->exec("INSERT INTO email_recipients (email_campaign_id, email_address, contact_id) VALUES (301, 'cem@example.test', 7), (302, 'ada@example.test', 7), (303, 'cem@example.test', 7), (304, 'ada@example.test', 7)");
// Made for the earlier holder after the day, so under no contact number: due
// ones of both dates, one to another address, one not due.
$pdo->exec("UPDATE orders SET billing_email_address = 'cem@example.test' WHERE id IN (21, 23)");
$pdo->exec("INSERT INTO email_campaigns (id, action, action_item_id, calendar_event_recurrence_number, status, created_timestamp, start_time) VALUES
	(311, 'calendar_event_reserved', 41, 1, 'ready', 900, '2026-12-01'), (312, 'calendar_event_reserved', 41, 2, 'ready', 900, '2026-12-01'),
	(313, 'calendar_event_reserved', 41, 1, 'ready', 900, '2026-12-01'), (314, 'calendar_event_reserved', 41, 1, 'ready', 900, '2026-12-09')");
$pdo->exec("INSERT INTO email_recipients (email_campaign_id, email_address, contact_id) VALUES (311, 'cem@example.test', 0), (312, 'cem@example.test', 0), (313, 'other@example.test', 0), (314, 'cem@example.test', 0)");
pg_calendar_event_messages_cancel_unreserved('');
$out['cancelled'] = array_map('intval', db_values("SELECT id FROM email_campaigns WHERE status = 'cancelled' ORDER BY id"));

// The last order of contact 8's number is an earlier holder's, contact 9's
// is their own.
$started = array();
$pdo->exec("INSERT INTO orders (id, contact_id, order_date, status) VALUES (31, 8, " . (time() - 32 * 86400) . ", 'complete'), (32, 9, " . (time() - 32 * 86400) . ", 'complete')");
ws_flow_no_order_scan(array('id' => 1), array('id' => 1, 'name' => 'F'), array(), array('config' => array()), array());
$out['no_order'] = $started;

echo json_encode($out);
