<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs the reads that used to stop at the first N rows over an in-memory
 * database holding more than N, and prints what each gave as JSON after
 * @@RESULT@@. The functions are taken from their files; what they call beside
 * the database is stood in for here.
 *
 * Not a test file: tests/first_n_rows_test.php runs it as a process of its own.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

namespace PgFirstRows;

if (PHP_SAPI !== 'cli') {
	exit;
}

date_default_timezone_set('UTC');
define('PG_FUNCTIONS_DIR', dirname(__DIR__, 2) . '/pinegrap');
define('WORKSPACE_ENABLED', true);
require __DIR__ . '/sqlite.php';
require __DIR__ . '/contact_since_none.php';

$con = \pg_test_sqlite(array('IF' => function ($if, $then, $else) { return $if ? $then : $else; }));

// MySQL compares a number with a quoted number as numbers, SQLite does not.
function db_items($sql) { return $GLOBALS['con']->query(preg_replace("/(=|>|<) '(\d+)'/", '$1 $2', $sql))->fetchAll(\PDO::FETCH_ASSOC); }
function db_values($sql) { return array_map(function ($row) { return reset($row); }, db_items($sql)); }
function db_value($sql) { $rows = db_items($sql); return $rows ? reset($rows[0]) : ''; }
function escape($value) { return str_replace("'", "''", (string) $value); }
// A name in a string is looked for among the functions here.
function function_exists($name) { return \function_exists(__NAMESPACE__ . '\\' . $name); }
function array_map($does, $list) { return \array_map((is_string($does) && function_exists($does)) ? __NAMESPACE__ . '\\' . $does : $does, $list); }
function e($value) { return escape($value); }
function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'); }
function pg_format_number($number, $decimals) { return number_format($number, $decimals); }
function lang($text)
{
	$out = is_array($text) ? $text['string'] : $text;

	foreach (is_array($text) ? (array) ($text['vars'] ?? array()) : array() as $index => $value) {
		$out = str_replace('{var:' . ($index + 1) . '}', (string) $value, $out);
	}

	return $out;
}

// Fills a table with $count rows, each what $row gives for its number.
function fill($table, $count, $row)
{
	$GLOBALS['con']->beginTransaction();

	for ($i = 1; $i <= $count; $i++) {
		$values = $row($i);
		$GLOBALS['con']->prepare('INSERT INTO ' . $table . ' (' . implode(', ', array_keys($values)) . ') VALUES (' . implode(', ', array_fill(0, count($values), '?')) . ')')->execute(array_values($values));
	}

	$GLOBALS['con']->commit();
}

// Reads some functions of a file into this namespace.
function take($path, array $names)
{
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/' . $path . '.php'));

	foreach ($names as $name) {
		if (preg_match('/^function ' . $name . '\(.*?^\}/ms', $source, $function)) {
			eval('namespace PgFirstRows; ' . preg_replace('/^\s*require_once.*$/m', '', $function[0]));
		}
	}
}

$out = array();

// The repeating invoices: 520 run, 10 stopped; the last 20 are due later.
function erp_invoice_recurring_ready() { return true; }
function erp_invoice_recurrences_today($rows) { return $rows; }
take('erp/invoice_recurring', array('erp_invoice_recurrences', 'erp_invoice_recurrences_count'));
$con->exec('CREATE TABLE erp_accounts (id INT, title TEXT)');
$con->exec('CREATE TABLE erp_invoice_recurrences (id INT, account_id INT, source_invoice_id INT, last_invoice_id INT, status TEXT, next_date TEXT)');
$con->exec('CREATE TABLE erp_invoices (id INT, account_id INT, direction TEXT, doc_type TEXT, full_number TEXT, issue_date TEXT, due_date TEXT, currency TEXT, exchange_rate REAL, grand_total INT, paid_total INT, status TEXT, order_id INT, parent_invoice_id INT)');
fill('erp_invoice_recurrences', 530, function ($i) {
	return array('id' => $i, 'account_id' => 1, 'status' => ($i <= 520) ? 'active' : 'stopped', 'next_date' => ($i <= 500) ? '2027-01-10' : '2027-03-01');
});
$out['repeats'] = array(count(erp_invoice_recurrences(true)), count(erp_invoice_recurrences(true, 0)), count(erp_invoice_recurrences(true, 0, '2027-02-01')), erp_invoice_recurrences_count(true), erp_invoice_recurrences_count(false));

// The open invoices of an account: 210 old ones in dollars, 10 old ones
// returned whole, then 240 in lira.
function erp_fx_money_currency($row) { return (string) $row['currency']; }
take('erp/settlement', array('erp_invoice_open_amount', 'erp_invoices_returned_totals', 'erp_open_invoices'));
fill('erp_invoices', 460, function ($i) {
	return array('id' => $i, 'account_id' => 1, 'direction' => 'sales', 'doc_type' => 'invoice', 'full_number' => 'F' . $i, 'issue_date' => ($i <= 220) ? '2026-01-01' : '2026-06-01',
		'currency' => ($i <= 210) ? 'USD' : 'TRY', 'exchange_rate' => 1, 'grand_total' => 1000, 'paid_total' => 0, 'status' => 'issued', 'parent_invoice_id' => 0);
});
fill('erp_invoices', 10, function ($i) {
	return array('id' => 1000 + $i, 'account_id' => 1, 'direction' => 'sales', 'doc_type' => 'return', 'grand_total' => 1000, 'paid_total' => 0, 'status' => 'issued', 'parent_invoice_id' => 210 + $i);
});
$lira = erp_open_invoices(1, 200, 'sales', 'TRY');
$out['open'] = array(count($lira), (int) ($lira[0]['id'] ?? 0), count(erp_open_invoices(1, 500, 'sales', 'TRY')), count(erp_open_invoices(1, 200)), count(erp_open_invoices(1, 1000)));

// The people of a task e-mail nobody is named in: 80 members of the team.
function ws_team_ids() { return range(1, 80); }
take('workspace/scheduled', array('ws_scheduled_people'));
$out['people'] = array(count(ws_scheduled_people(range(1, 90))), count(ws_scheduled_people(range(1, 90), true)));

// The follow-ups of quotes: 210 tasks written by hand about a quote, then
// 205 the job opened, all of quotes they no longer fit.
function erp_quotes_ready() { return true; }
function waf_table_has_column() { return true; }
function pg_load_user_row($id) { return array('id' => $id); }
function ws_viewer($user) { return array('member' => true); }
function ws_task($id) { return array('id' => $id); }
function ws_task_live_sql($alias) { return '1 = 1'; }
function ws_task_set_status($viewer, $task, $status)
{
	$GLOBALS['con']->exec("UPDATE ws_tasks SET status = '" . $status . "' WHERE id = " . (int) $task['id']);

	return array('ok' => true);
}
function erp_quote_followup_over($row) { return true; }
function erp_quote_followup_own($task, $quote) { return ($task['title'] === 'Follow up') && ((int) $task['created_by'] === (int) $quote['created_by']); }
$con->exec('CREATE TABLE ws_refs (source_type TEXT, source_id INT, ref_type TEXT, ref_id INT)');
$con->exec('CREATE TABLE ws_tasks (id INT, title TEXT, creator_id INT, status TEXT)');
$con->exec('CREATE TABLE erp_quotes (id INT, full_number TEXT, valid_until TEXT, created_by INT, status TEXT, expiry_notified_at INT)');
fill('ws_tasks', 415, function ($i) { return array('id' => $i, 'title' => ($i <= 210) ? 'Call them' : 'Follow up', 'creator_id' => 5, 'status' => 'todo'); });
fill('erp_quotes', 415, function ($i) { return array('id' => $i, 'created_by' => 5, 'status' => 'accepted', 'expiry_notified_at' => 0); });
fill('ws_refs', 415, function ($i) { return array('source_type' => 'task', 'source_id' => $i, 'ref_type' => 'erp_quote', 'ref_id' => $i); });
take('erp/alerts', array('erp_quote_followups_settle'));
$out['settled'] = array(erp_quote_followups_settle(), (int) db_value("SELECT COUNT(*) FROM ws_tasks WHERE status = 'todo'"));

// A deleted agent's open requests: 1,120 of them, one that cannot be cancelled.
function ws_agent_activity_keys($agent) { return array($agent['key']); }
function ws_message_touch($id) {}
function ws_agent_request_cancel($id, $why)
{
	if ($id === 3) {
		return false;
	}

	$GLOBALS['con']->exec("UPDATE ws_ai_requests SET status = 'cancelled' WHERE id = " . $id);

	return true;
}
$con->exec('CREATE TABLE ws_ai_requests (id INT, message_id INT, agent TEXT, status TEXT)');
fill('ws_ai_requests', 1121, function ($i) { return array('id' => $i, 'message_id' => $i, 'agent' => ($i <= 1120) ? 'model:7' : 'model:8', 'status' => 'queued'); });
take('workspace/agents_settings', array('ws_agents_settings_close_requests'));
$out['requests'] = array(ws_agents_settings_close_requests(array('key' => 'model:7')), (int) db_value("SELECT COUNT(*) FROM ws_ai_requests WHERE status = 'queued'"));

// The channels of the daily digest: 230 open ones.
function ws_talk_model_id($writer) { return 0; }
function ws_digest_channel_allowed($writer, $channel) { return (int) $channel['ai_access'] !== 2; }
function ws_channel($id) { return db_items("SELECT * FROM ws_channels WHERE id = '" . (int) $id . "'")[0]; }
$con->exec('CREATE TABLE ws_channels (id INT, name TEXT, kind TEXT, archived_at INT, ai_access INT)');
fill('ws_channels', 232, function ($i) { return array('id' => $i, 'name' => sprintf('channel-%03d', $i), 'kind' => 'public', 'archived_at' => ($i === 231) ? 5 : 0, 'ai_access' => ($i === 232) ? 2 : 0); });
take('workspace/digest', array('ws_digest_channels'));
$out['channels'] = count(ws_digest_channels(array('claude'))['claude']);

// The forms a flow's box may read: 350, the first 320 not this person's.
function pg_page_person_edit_access($page_id, $folder, $user_id, $role) { return (int) $folder === 2; }
function pg_row_own_name($name, $id) { return $name; }
function ws_flow_form_answer_fields_of($ids) { return array(); }
function ws_flow_form_answer_outputs($fields) { return array(); }
$con->exec('CREATE TABLE custom_form_pages (page_id INT, form_name TEXT)');
$con->exec('CREATE TABLE page (page_id INT, page_name TEXT, page_folder INT)');
fill('custom_form_pages', 350, function ($i) { return array('page_id' => $i, 'form_name' => sprintf('Form %03d', $i)); });
fill('page', 350, function ($i) { return array('page_id' => $i, 'page_name' => 'form-' . $i, 'page_folder' => ($i <= 320) ? 1 : 2); });
take('workspace/flow_record_get', array('ws_flow_form_answer_forms'));
$out['forms'] = count(ws_flow_form_answer_forms(array('id' => 4, 'role' => 3)));

// The choices of a feedback survey: 1,100 answers to choose from on a page
// that is no form, then the form's; 1,100 site members before the staff.
function pg_schema_has($table) { return $table === 'calendar_events'; }
function pg_user_enabled_sql() { return ' AND (user_disabled_at = 0)'; }
function pg_calendar_event_names_apart($events) { return array_column($events, 'name', 'id'); }
$con->exec('CREATE TABLE form_fields (id INT, page_id INT, name TEXT, label TEXT, type TEXT, sort_order INT)');
$con->exec('CREATE TABLE user (user_id INT, user_username TEXT, user_role INT, manage_workspace INT, user_disabled_at INT)');
$con->exec('CREATE TABLE aclfolder (aclfolder_user INT, aclfolder_rights TEXT)');
$con->exec('CREATE TABLE calendar_events (id INT, name TEXT, start_time TEXT, all_day INT, reservations INT)');
fill('form_fields', 1101, function ($i) { return array('id' => $i, 'page_id' => ($i <= 1100) ? 0 : 350, 'name' => 'f' . $i, 'label' => '', 'type' => 'pick list', 'sort_order' => $i); });
fill('user', 1106, function ($i) {
	return array('user_id' => $i, 'user_username' => sprintf('u%04d', $i), 'user_role' => ($i === 1101) ? 2 : 3, 'manage_workspace' => ($i === 1102) ? 1 : 0, 'user_disabled_at' => ($i === 1105) ? 9 : 0);
});
$con->exec("INSERT INTO aclfolder VALUES (1103, '2'), (1104, '1')");
fill('calendar_events', 520, function ($i) { return array('id' => $i, 'name' => 'Event ' . $i, 'start_time' => '2027-01-01 10:00:00', 'all_day' => 0, 'reservations' => 1); });
take('fn/feedback_surveys', array('pg_feedback_survey_choices'));
$new = pg_feedback_survey_choices();
$out['survey'] = array('fields' => array_keys($new['fields']), 'users' => array_keys($new['users']), 'kept' => array_keys(pg_feedback_survey_choices(array(0, '7', 1105))['users']), 'events' => count($new['events']));

// The volunteer hours waiting for approval: 510 on a shift still running,
// older ones first, then 530 that wait.
function _pg_volunteer_row_name($row) { return $row['first_name']; }
function pg_volunteer_signup_minutes($row, $shift) { return 60; }
$con->exec('CREATE TABLE volunteer_signups (id INT, programme_id INT, volunteer_id INT, shift_id INT, approved_at INT, state TEXT, check_in TEXT, check_out TEXT, worked_on TEXT, minutes INT)');
$con->exec('CREATE TABLE volunteer_shifts (id INT, place TEXT, start_time TEXT, end_time TEXT)');
$con->exec('CREATE TABLE volunteers (id INT, contact_id INT)');
$con->exec('CREATE TABLE contacts (id INT, first_name TEXT, last_name TEXT, business_country TEXT, email_address TEXT)');
$con->exec("INSERT INTO volunteers VALUES (1, 1)");
$con->exec("INSERT INTO contacts VALUES (1, 'Ada', '', '', '')");
$con->exec("INSERT INTO volunteer_shifts VALUES (1, 'Gate', '2026-12-01 08:00:00', '2026-12-31 18:00:00'), (2, 'Gate', '2026-12-02 08:00:00', '2026-12-02 18:00:00')");
fill('volunteer_signups', 1041, function ($i) {
	return array('id' => $i, 'programme_id' => 1, 'volunteer_id' => 1, 'shift_id' => ($i <= 510) ? 1 : (($i <= 1000) ? 2 : null), 'approved_at' => 0, 'state' => 'signed',
		'check_in' => ($i <= 1000) ? '2026-12-02 08:00:00' : null, 'worked_on' => '2026-12-05', 'minutes' => (($i > 1000) && ($i <= 1040)) ? 60 : 0);
});
take('fn/volunteer_hours', array('pg_volunteer_hours_waiting', 'pg_volunteer_hours_queue_sql', 'pg_volunteer_hours_queue_count', 'pg_volunteer_hours_queue'));
$queue = pg_volunteer_hours_queue(1, '2026-12-10 12:00:00');
$out['hours'] = array(count($queue), min(array_keys($queue) ?: array(0)), pg_volunteer_hours_queue_count(1, '2026-12-10 12:00:00'), pg_volunteer_hours_queue_count(1, '2027-01-01 00:00:00'));

// A campaign's recipients: 260, the ten that failed last.
function pg_messages_sends_sid_parts($sid) { return array('branch' => 'email_campaign', 'id' => (int) $sid); }
function pg_messages_sends_states() { return array('sent' => array('Sent', ''), 'failed' => array('Failed', '')); }
function pg_messages_sends_pill($label, $look) { return $label; }
$con->exec('CREATE TABLE email_campaigns (id INT, created_user_id INT)');
$con->exec('CREATE TABLE email_recipients (id INT, email_campaign_id INT, email_address TEXT, complete INT, failed INT, attempts INT, last_error TEXT)');
$con->exec('INSERT INTO email_campaigns VALUES (1, 1), (2, 1)');
fill('email_recipients', 263, function ($i) {
	return array('id' => $i, 'email_campaign_id' => ($i <= 260) ? 1 : 2, 'email_address' => 'a' . $i . '@example.test', 'complete' => 1, 'failed' => (($i > 250) && ($i <= 260)) ? 1 : 0, 'attempts' => 3, 'last_error' => '');
});
take('fn/messages_sends', array('pg_messages_sends_recipients_html', 'pg_messages_sends_campaign_recipient_state'));
$html = pg_messages_sends_recipients_html(array('id' => 1, 'role' => 0), 1);
$out['recipients'] = array(substr_count($html, '<li>'), substr_count($html, 'Failed'), strpos($html, '200 of 260 recipients') !== false, strpos(pg_messages_sends_recipients_html(array('id' => 1, 'role' => 0), 2), 'listed') !== false);

echo '@@RESULT@@' . json_encode($out);
