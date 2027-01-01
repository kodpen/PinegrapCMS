<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the words of a "Let people know" line
 * (includes/workspace/notice_words.php): a record its text tags is named to a
 * reader who may see it and reads as its kind's word to one who may not, the
 * same in a list read ahead as on its own, and no line shows a tag's code.
 * The tags, the plain words and the line itself run, on an SQLite database.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/php_run.php');
require_once(__DIR__ . '/helpers/function_text.php');

/**
 * Runs $scenario over the product's own tags and lines, in a process of its
 * own.
 *
 * Person 1 is an administrator; 2 is in the team with no right on a module
 * or a folder. Order 1, contact 1, form 1 and page 1 each carry the word
 * "Secret".
 *
 * @param string $scenario
 * @return array|null null without SQLite
 */
function bell_notice_words_run($scenario)
{
	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		return null;
	}

	$world = <<<'PHP'
error_reporting(E_ALL);
set_error_handler(function ($no, $text, $file, $line) { throw new ErrorException($text, 0, $no, $file, $line); });
define('PG_INIT_LOADED', true);
define('PG_FUNCTIONS_DIR', $pg_dir);
define('WORKSPACE_ENABLED', true);
define('ECOMMERCE', true);
define('PG_API_PANEL', true);
define('OUTPUT_PATH', '/');
define('PATH', '/');
define('OUTPUT_SOFTWARE_DIRECTORY', 'pinegrap');
require_once($pg_dir . '/../tests/helpers/sqlite.php');
$pdo = pg_test_sqlite();
$queries = 0;
class db { public static $con = true; }
function db($sql) { $GLOBALS['queries']++; return $GLOBALS['pdo']->query(preg_replace('/^REPLACE INTO/', 'INSERT OR REPLACE INTO', $sql)); }
function db_items($sql, $key = '') { $rows = db($sql)->fetchAll(PDO::FETCH_ASSOC); return ($key === '') ? $rows : array_column($rows, null, $key); }
function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : null; }
function db_values($sql) { return db($sql)->fetchAll(PDO::FETCH_COLUMN); }
function db_value($sql) { $rows = db_values($sql); return $rows ? $rows[0] : null; }
function e($text) { return str_replace("'", "''", (string) $text); }
function h($text) { return htmlspecialchars((string) $text); }
function lang($text) { if (!is_array($text)) { return $text; } if (!empty($text['if_known'])) { return null; } foreach (array_values((array) $text['vars']) as $index => $value) { $text['string'] = str_replace('{var:' . ($index + 1) . '}', (string) $value, $text['string']); } return $text['string']; }
function pg_trim_letters($text, $letters) { return (string) preg_replace('/\A[' . $letters . ']+|[' . $letters . ']+\z/u', '', (string) $text); }
function pg_schema_has($table, $column = null) { return ($column === null) && in_array($table, array('ws_channels', 'ws_messages', 'ws_tasks', 'ws_inbox', 'ws_event_people'), true); }
function pg_user_has_ws_columns() { return true; }
function pg_short_time_text($time, $type = '') { return gmdate('Y-m-d', $time); }
function pg_order_charged_ready() { return false; }
function pg_name_search_column($expr, $in = '') { return $expr; }
function pg_person_name($first, $last) { return trim($first . ' ' . $last); }
function pg_contact_heading_name($contact) { return pg_person_name($contact['first_name'], $contact['last_name']); }
function ws_person_edit_url($viewer, $person) { return ''; }
function pg_row_own_name($name) { return $name; }
function encode_url_path($path) { return $path; }
function pg_page_is_draft($folder) { return false; }
function pg_page_draft_judged_folders() { return array(); }
function pg_folder_edit_access($folder, $user, $role) { return $role < 3; }
function ws_scheduled_chains_ready() { return true; }
function ws_mail_on() { return false; }
function ws_task_live_sql() { return 'deleted_at = 0'; }
function ws_leave_kinds() { return array('leave_asked'); }
function ws_inbox_flow_missed($id) { $ahead = ws_row_ahead('notice', $id); return ($ahead !== false) ? (is_array($ahead) && ((int) $ahead['action_id'] === 0)) : (bool) db_value("SELECT inbox_id FROM ws_scheduled_notices WHERE inbox_id = '" . (int) $id . "' AND action_id = 0"); }
function ws_inbox_flow_missed_said($id, $base) { return array('title' => 'Did not start', 'url' => ''); }
function ws_inbox_flow_run($id) { return null; }
function ws_inbox_flow_run_line($run, $base) { return array('title' => 'Ended', 'url' => ''); }
function ws_team_ids() { return array(1, 2); }
function ws_person_name($id) { return 'Person ' . (int) $id; }
function ws_scheduled_fill($text, $context) { return strtr($text, $context); }
function ws_notify($user, $kind, $data) { return line($user, null, $kind); }
function ws_people($ids) { $out = array(); foreach ((array) $ids as $id) { $out[(int) $id] = array('name' => 'Person ' . (int) $id, 'title' => ''); } return $out; }
function api_current_app() { return isset($GLOBALS['app']) ? array('id' => 9) : null; }
function api_current_scopes() { return $GLOBALS['app']; }
foreach (array('access', 'frame', 'refs', 'render', 'rows_ahead', 'customer', 'channel_icons', 'change_names', 'change_scopes') as $file) { require_once($pg_dir . '/includes/workspace/' . $file . '.php'); }
$pdo->exec("CREATE TABLE orders (id INTEGER PRIMARY KEY, order_number INT, status TEXT DEFAULT 'complete', total INT DEFAULT 100, billing_first_name TEXT DEFAULT 'Secret', billing_last_name TEXT DEFAULT '', billing_company TEXT DEFAULT '', billing_country TEXT DEFAULT '');
CREATE TABLE order_items (id INTEGER PRIMARY KEY, order_id INT);
CREATE TABLE contacts (id INTEGER PRIMARY KEY, first_name TEXT DEFAULT 'Secret', last_name TEXT DEFAULT 'Ada', company TEXT DEFAULT '', email_address TEXT DEFAULT '', mobile_phone TEXT DEFAULT '', business_phone TEXT DEFAULT '', home_phone TEXT DEFAULT '', business_country TEXT DEFAULT '');
CREATE TABLE forms (id INTEGER PRIMARY KEY, page_id INT DEFAULT 1, user_id INT DEFAULT 0, reference_code TEXT DEFAULT 'SecretRef', submitted_timestamp INT DEFAULT 5, complete INT DEFAULT 1);
CREATE TABLE form_data (id INTEGER PRIMARY KEY, form_id INT, form_field_id INT, data TEXT);
CREATE TABLE form_fields (id INTEGER PRIMARY KEY, page_id INT, rss_field TEXT, sort_order INT, office_use_only INT DEFAULT 0);
CREATE TABLE custom_form_pages (page_id INT, form_name TEXT);
CREATE TABLE page (page_id INTEGER PRIMARY KEY, page_name TEXT, page_folder INT DEFAULT 1);
CREATE TABLE aclfolder (aclfolder_user INT, aclfolder_folder INT, aclfolder_rights INT);
CREATE TABLE ws_channels (id INTEGER PRIMARY KEY, name TEXT, kind TEXT DEFAULT 'public', icon TEXT DEFAULT '', topic TEXT DEFAULT '', department_id INT DEFAULT 0, contact_id INT DEFAULT 0, archived_at INT DEFAULT 0, created_by INT DEFAULT 1);
CREATE TABLE ws_channel_members (channel_id INT, user_id INT);
CREATE TABLE ws_scheduled_actions (id INTEGER PRIMARY KEY, name TEXT, channel_id INT, message_id INT);
CREATE TABLE ws_scheduled_notices (inbox_id INTEGER PRIMARY KEY, action_id INT, text TEXT, created_at INT);
INSERT INTO orders (id, order_number) VALUES (1, 501);
INSERT INTO contacts (id) VALUES (1);
INSERT INTO forms (id) VALUES (1);
INSERT INTO page VALUES (1, 'secret-page', 1);
INSERT INTO custom_form_pages VALUES (1, 'SecretForm');
INSERT INTO ws_channels (id, name) VALUES (1, 'sales');");
$last = 0;
$inbox = array();
// A line of person $user with these words beside it (null: written later).
function line($user, $text, $kind = 'scheduled_notice') { $id = ++$GLOBALS['last']; $GLOBALS['inbox'][$id] = array('id' => $id, 'user_id' => $user, 'kind' => $kind, 'channel_id' => 0, 'message_id' => 0, 'task_id' => 0, 'note_id' => 0, 'plan_id' => 0, 'event_id' => 0, 'actor_id' => 0, 'created_at' => 5, 'read_at' => 0); if ($text !== null) { db("INSERT INTO ws_scheduled_notices VALUES ($id, 0, '" . e($text) . "', 5)"); } return $id; }
$modules = array('ecommerce', 'contacts', 'erp', 'erp_cash', 'forms', 'calendars', 'users');
$readers = array(1 => array('id' => 1, 'role' => 0, 'member' => true) + array_fill_keys($modules, true), 2 => array('id' => 2, 'role' => 3, 'member' => true) + array_fill_keys($modules, false));
function said($viewer, $id) { return ws_inbox_describe($viewer, $GLOBALS['inbox'][$id])['body']; }
// The bell as a list draws it: pages are read ahead, then each line is drawn.
$accounts = array(1 => array('id' => 1, 'role' => 0, 'manage_workspace' => 1, 'workspace_excluded' => 0), 2 => array('id' => 2, 'role' => 3, 'manage_workspace' => 1, 'workspace_excluded' => 0));
function pg_load_user_row($id) { return $GLOBALS['accounts'][(int) $id] ?? null; }
function api_current_device() { return $GLOBALS['device'] ?? null; }
function ws_inbox_row_visible($viewer, $row) { return true; }
function ws_inbox_join_url($viewer, $row, $url) { return $url; }
function ws_bell_title($kind, $who, $place) { return array('title' => '', 'place' => ''); }
function ws_bell_fold_key($kind, $run) { return ''; }
function ws_task_number($id) { return 'T-' . (int) $id; }
function ws_task_work_ready() { return true; }
function ws_app_sender($id) { return array('name' => 'App'); }
function ws_voice_transcript_of($row) { return ''; }
function ws_voice_is_recording($name) { return false; }
function ws_mcp_agent_answers_map($ids) { return array_fill_keys($ids, array('mcp_server_id' => 1)); }
function ws_mcp_server($id) { return array('alias' => 'tool'); }
function ws_mcp_agent_answer_split($body) { return array('text' => $body); }
function ws_mcp_agent_identity($server, $id) { return array('icon' => ''); }
function ws_approval_of_message($id) { return array('id' => 1, 'title' => 'Approve the change: Contact', 'created_by' => 1, 'closed_at' => 0); }
function ws_approval_answers($id) { return array(); }
// The titles have a test of their own (workspace_change_title_person_test.php).
function ws_titles_as_read($viewer, $rows, $field = 'title') { return $rows; }
define('WS_FLOW_APPROVAL_WAIT', 'approval');
function ws_flow_approval_key($id) { return 'a' . (int) $id; }
function ws_flow_run($id) { return array('id' => 1, 'flow_id' => 1); }
function ws_flow($id) { return array('id' => 1, 'owner_id' => 1); }
function ws_flow_run_graph($run) { return array(); }
function ws_approval_waits($ids) { return array_fill_keys($ids, array(array('run_id' => 1, 'node_id' => 'n1', 'version_id' => 1))); }
function ws_step_change_sends($action, $record) { return ''; }
function ws_change_record($type, $id) { return array('id' => $id); }
function ws_flow_graph_node($graph, $id) { return array('kind' => 'change', 'config' => array()); }
function ws_step_change_config_now($run, $step, $node, $graph, $owner) { return array('id' => 1); }
function ws_step_change_reach_check($viewer, $kind, $config) { return array('ok' => true, 'action' => array('type' => 'change', 'record' => 'contact', 'id' => 1, 'action' => 'update', 'fields' => $GLOBALS['asked'] ?? array('company' => 'Secret Ltd'))); }
function ws_scheduled_action_text($viewer, $action) { return 'Change Contact “Secret Ada”: ' . json_encode($action['fields']); }
function ws_changes_ready() { return true; }
function ws_change_types() { return array('contact' => array('tag' => 'contact', 'label' => 'Contact', 'fields' => array('company' => array('text', '', 'Company'), 'owner_id' => array('ids', 'user_account', 'Owner')))); }
function ws_change_field($type, $name) { return $type['fields'][$name] ?? null; }
function ws_ai_voice($text, $change) { return $text; }
function ws_change_binned($type) { return false; }
function ws_change_decision_text($types, $type, $action, $fields, $values, $record, $id) { return array('body' => '<#contact:' . $id . '> was changed. Company'); }
$pdo->exec("CREATE TABLE user (user_id INT, user_role INT, manage_workspace INT, manage_workspace_assign INT, manage_workspace_board INT, manage_workspace_settings INT);
CREATE TABLE ws_profiles (user_id INT, excluded INT);
CREATE TABLE ws_inbox (id INTEGER PRIMARY KEY, user_id INT, kind TEXT, channel_id INT, message_id INT, task_id INT, note_id INT DEFAULT 0, plan_id INT DEFAULT 0, event_id INT DEFAULT 0, actor_id INT DEFAULT 0, created_at INT DEFAULT 5, read_at INT DEFAULT 0);
CREATE TABLE ws_ai_changes (id INTEGER PRIMARY KEY, decision_message_id INT, message_id INT DEFAULT 0, record_type TEXT, record_id INT, action TEXT, fields TEXT, snapshot TEXT DEFAULT '');
CREATE TABLE ws_flow_run_steps (id INTEGER PRIMARY KEY, run_id INT, node_id INT, status TEXT, wait_event TEXT, wait_key TEXT);
INSERT INTO ws_flow_run_steps VALUES (1, 1, 1, 'waiting', 'approval', 'a1');
CREATE TABLE ws_messages (id INTEGER PRIMARY KEY, channel_id INT DEFAULT 1, parent_id INT DEFAULT 0, kind TEXT DEFAULT 'message', locked INT DEFAULT 0, sender_kind TEXT DEFAULT 'user', sender_id INT DEFAULT 2, body TEXT, file_id INT DEFAULT 0, file_name TEXT DEFAULT '', deleted_at INT DEFAULT 0, created_at INT DEFAULT 5);
CREATE TABLE ws_tasks (id INTEGER PRIMARY KEY, title TEXT, channel_id INT DEFAULT 1, deleted_at INT DEFAULT 0);
CREATE TABLE ws_task_assignees (task_id INT, user_id INT, assigned_at INT DEFAULT 0);
INSERT INTO ws_tasks (id, title) VALUES (1, 'Call');
CREATE TABLE ws_task_notes (id INTEGER PRIMARY KEY, task_id INT, sender_kind TEXT, sender_id INT, body TEXT, created_at INT DEFAULT 0, deleted_at INT DEFAULT 0);");
// A line of each kind whose words can name contact 1: kind => its number.
function named_lines($user)
{
	$text = 'About <#contact:1>.'; $lines = array();
	$message = function ($body, $kind = 'message') { db("INSERT INTO ws_messages (kind, locked, body) VALUES ('$kind', " . (int) ($kind === 'decision') . ", '" . e($body) . "')"); return (int) db_value('SELECT MAX(id) FROM ws_messages'); };
	$put = function ($kind, $message_id = 0, $task_id = 0) use ($user) { $id = line($user, null, $kind); db("INSERT INTO ws_inbox (id, user_id, kind, channel_id, message_id, task_id) VALUES ($id, $user, '$kind', " . ($message_id ? 1 : 0) . ", $message_id, $task_id)"); return $id; };
	foreach (array('mention', 'question_asked', 'ack_reminder', 'agent_answer') as $kind) { $lines[$kind] = $put($kind, $message($text)); }
	foreach (array('mention', 'ack_reminder') as $kind) {
		$said = $message('Contact Secret Ada was changed. Company: Secret Ltd', 'decision');
		db("INSERT INTO ws_ai_changes (decision_message_id, record_type, record_id, action, fields) VALUES ($said, 'contact', 1, 'update', '" . json_encode(array(array('name' => 'company', 'from' => 'Old Secret', 'to' => 'Secret Ltd'))) . "')");
		$lines[$kind . ' of a decision'] = $put($kind, $said);
	}
	foreach (array('scheduled_notice', 'flow_finished') as $kind) { $lines[$kind] = $put($kind); db("INSERT INTO ws_scheduled_notices VALUES (" . $lines[$kind] . ", 0, '" . e($text) . "', 5)"); }
	db("INSERT INTO ws_task_notes (task_id, sender_kind, sender_id, body) VALUES (1, 'user', 3, '" . e($text) . "')");
	$lines['task_note'] = $put('task_note', 0, 1);
	if ($user === 1) { $lines['approval_requested'] = $put('approval_requested', $message($text)); }
	return $lines;
}
// The bell of a person as it draws these lines, alone and read ahead.
function bell_says($user, $lines)
{
	$alone = array(); $ahead = array();
	foreach ($lines as $kind => $id) { $alone[$kind] = ws_bell_describe($id, $user)['body']; }
	$kept = ws_bell_lines_ahead($user, array_values($lines), true);
	foreach ($lines as $kind => $id) { $ahead[$kind] = ws_bell_describe($id, $user)['body']; }
	if ($kept) { ws_rows_ahead_forget(); }
	return ($alone === $ahead) ? $alone : array('alone' => $alone, 'ahead' => $ahead);
}
// The same words for each reader, alone and in a list read ahead.
function told($text) { $out = array(); foreach ($GLOBALS['readers'] as $me => $viewer) { $id = line($me, $text); $alone = said($viewer, $id); ws_inbox_rows_ahead($viewer, array($GLOBALS['inbox'][$id]), true); $ahead = said($viewer, $id); ws_rows_ahead_forget(); $out[$me] = ($alone === $ahead) ? $alone : array('alone' => $alone, 'ahead' => $ahead); } return $out; }
PHP;

	$sources = pg_test_functions_followed(array(
		'includes/workspace/scheduled.php'     => array('ws_scheduled_notice', 'ws_scheduled_notify', 'ws_scheduled_people'),
		'includes/workspace/notify.php'        => array('ws_inbox_place', 'ws_inbox_describe', 'ws_inbox_row', 'ws_bell_reader', 'ws_bell_viewer', 'ws_bell_lines_ahead', 'ws_bell_describe'),
		'includes/workspace/messages.php'      => array('ws_message'),
		'includes/workspace/tasks.php'         => array('ws_task', 'ws_task_assignees_map'),
		'includes/workspace/voice.php'         => array('ws_voice_excerpt', 'ws_voice_excerpt_text', 'ws_voice_transcript_clean'),
		'includes/workspace/approvals.php'     => array('ws_approval_scheduled', 'ws_approval_inbox_describe'),
		'includes/workspace/mcp_agent.php'     => array('ws_mcp_agent_inbox_describe'),
		'includes/workspace/steps.php'         => array('ws_step_change_asked_whole', 'ws_step_change_asked_box', 'ws_step_change_asked_read'),
		'includes/workspace/personal_plans.php' => array('ws_personal_plan_inbox_describe', 'ws_personal_plan_app_words'),
		'includes/workspace/ai.php'            => array('ws_ai_type_scope'),
		'includes/workspace/api_inbox.php'     => array('ws_api_inbox_present', 'ws_api_inbox_place', 'ws_api_inbox_url'),
	), $world . $scenario);

	$result = pg_test_php_run($world . "\neval(" . var_export(implode("\n", $sources), true) . ");\n" . $scenario);

	if (is_array($result) && isset($result['error'])) {
		pg_assert_same('', $result['error'], 'the scenario ran');
	}

	return $result;
}

function test_bell_notice_words_name_a_record_to_who_may_see_it()
{
	$run = bell_notice_words_run(<<<'PHP'
$out = array();
foreach (array('order', 'form', 'contact', 'page') as $kind) { $out[$kind] = told('Paid: <#' . $kind . ':1>!'); }
$out['gone'] = told('Paid: <#order:99>');
echo json_encode($out);
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same('Paid: Order #501!', $run['order'][1]);
	pg_assert_contains('Secret', $run['form'][1]);
	pg_assert_contains('Secret', $run['contact'][1]);
	pg_assert_same('Paid: secret-page!', $run['page'][1]);

	// An order's number is its kind's word here as in a channel; whose it is
	// and what it comes to are never said.
	pg_assert_same('Paid: Order #501!', $run['order'][2]);
	pg_assert_same('Paid: Form!', $run['form'][2]);
	pg_assert_same('Paid: Contact!', $run['contact'][2]);
	pg_assert_same('Paid: Page!', $run['page'][2]);

	pg_assert_same(array(1 => 'Paid: Deleted record', 2 => 'Paid: Deleted record'), $run['gone'], 'a record that is gone');
}

// An application reads its owner's lines, and a record's name with the
// scope that reads the record alone.
function test_bell_notice_words_of_an_application_keep_to_its_scopes()
{
	$run = bell_notice_words_run(<<<'PHP'
$out = array();
$text = 'Paid: <#contact:1>, <#page:1>, <#order:1>';
$app = array('workspace:read');
$out['narrow'] = told($text)[1];
$app = array('workspace:read', 'customers:read');
$out['contacts'] = told($text)[1];
// A viewer that carries its scopes already keeps them.
unset($app);
$readers = array(1 => ws_viewer_scoped($readers[1], array('workspace:read')));
$out['carried'] = told($text)[1];
echo json_encode($out);
PHP
	);

	if ($run === null) {
		return;
	}

	foreach (array('narrow', 'carried') as $reader) {
		pg_assert_same('Paid: Contact #1, Page #1, Order #1', $run[$reader], $reader);
	}

	pg_assert_same(false, stripos($run['contacts'], 'secret-page'));
	pg_assert_contains('Secret', $run['contacts']);
}

function test_bell_notice_words_show_no_code_of_any_tag()
{
	$run = bell_notice_words_run(<<<'PHP'
echo json_encode(array(
	'mixed' => told("**Look** <@user:7> at <#order:1>\nin <#channel:1>: [the list](https://example.com/list)"),
	'plain' => told('5 < 6 and a@b.com'),
	'cut'   => told(str_repeat('a', 990) . '<#contact:'),
	'cut short' => told(str_repeat('a', 999) . '<'),
	'half in a short text' => told('Write <#contact:'),
	'none'  => told(''),
));
PHP
	);

	if ($run === null) {
		return;
	}

	foreach (array(1, 2) as $me) {
		pg_assert_same('Look @Person 7 at Order #501 in #sales: the list', preg_replace('/ \(https[^)]*\)/', '', $run['mixed'][$me]));
		pg_assert_same('5 < 6 and a@b.com', $run['plain'][$me]);
		pg_assert_same(str_repeat('a', 990), $run['cut'][$me], 'a line stored cut inside a tag');
		pg_assert_same(str_repeat('a', 999), $run['cut short'][$me]);
		pg_assert_same('Write <#contact:', $run['half in a short text'][$me], 'what a person typed stays');
		pg_assert_same('', $run['none'][$me]);
	}
}

// A run's end says a value its box was given, which may be a record's tag.
function test_bell_notice_words_name_a_record_in_the_end_of_a_run()
{
	$run = bell_notice_words_run(<<<'PHP'
$text = 'Run 4 of **my** `flow` failed: the table has no row <#contact:1>.';
$lines = array(line(1, $text, 'flow_finished'), line(2, $text, 'flow_finished'), line(1, 'Run 4 of **my** `flow` failed.', 'flow_finished'));
echo json_encode(array(said($readers[1], $lines[0]), said($readers[2], $lines[1]), said($readers[1], $lines[2])));
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_contains('Secret', $run[0]);
	pg_assert_same(false, strpos($run[0], '<#'));
	pg_assert_contains('no row Contact.', $run[1]);
	pg_assert_same('Run 4 of **my** `flow` failed.', $run[2], 'a sentence without a tag stays as it was written');
}

// The text is stored cut at a length, which may fall inside a tag.
function test_bell_notice_words_never_end_inside_a_tag()
{
	$run = bell_notice_words_run(<<<'PHP'
$out = array();
foreach (array(989, 990, 991, 995, 999, 1000) as $before) {
	ws_scheduled_notify($readers[1], array('id' => 0, 'message_id' => 0), array('text' => str_repeat('ş', $before) . '{{record}}', 'user_ids' => array(1)), array('{{record}}' => '<#order:1>' . str_repeat('b', 5)));
	$out[$before] = str_replace(str_repeat('ş', $before), '', said($readers[1], $last));
}
$out['run'] = said($readers[1], line(1, str_repeat('a', 995) . '<#ord', 'flow_finished'));
echo json_encode($out);
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same('Order #501b', $run[989]);
	pg_assert_same('Order #501', $run[990], 'a tag that ends at the limit is whole');

	foreach (array(991, 995, 999, 1000) as $before) {
		pg_assert_same('', $run[$before], 'the limit falls ' . (1000 - $before) . ' characters into the tag');
	}

	pg_assert_same(str_repeat('a', 995), $run['run'], 'the end of a run');
}

// The records of a whole list are read together, and one reader's names
// never answer for another.
function test_bell_notice_words_cost_does_not_grow_with_the_lines()
{
	$run = bell_notice_words_run(<<<'PHP'
for ($i = 2; $i <= 40; $i++) { db("INSERT INTO orders (id, order_number) VALUES ($i, " . (500 + $i) . ")"); db("INSERT INTO contacts (id) VALUES ($i)"); }
$cost = function ($count) use ($readers) {
	$rows = array(); $said = array();
	for ($i = 1; $i <= $count; $i++) { $rows[] = $GLOBALS['inbox'][line(1, 'Paid: <#order:' . $i . '> of <#contact:' . $i . '>')]; }
	$GLOBALS['queries'] = 0;
	ws_inbox_rows_ahead($readers[1], $rows, true);
	foreach ($rows as $row) { $said[] = said($readers[1], $row['id']); }
	$spent = $GLOBALS['queries'];
	$other = said($readers[2], $rows[0]['id']);
	$GLOBALS['app'] = array('workspace:read');
	$app = said($readers[1], $rows[0]['id']);
	unset($GLOBALS['app']);
	ws_rows_ahead_forget();
	return array($spent, count(array_unique($said)), $other, $app, end($said));
};
echo json_encode(array($cost(2), $cost(30)));
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(30, $run[1][1], 'each line names its own records');
	pg_assert_same($run[0][0], $run[1][0], 'as many queries for 30 lines as for 2');
	pg_assert_same('Paid: Order #501 of Contact', $run[1][2], 'what was read for one is not told to another');
	pg_assert_same('Paid: Order #1 of Contact #1', $run[1][3], 'nor to an application');
	pg_assert_contains('Order #530 of Secret', $run[1][4]);
}

// What an application reads names a record only with the scope that reads it:
// every kind of line whose words can name one, in the bell.
function test_bell_lines_name_a_record_to_an_application_by_its_scopes()
{
	$run = bell_notice_words_run(<<<'PHP'
$lines = named_lines(1);
$out = array('person' => bell_says(1, $lines));
$app = array('workspace:read');
$out['without'] = bell_says(1, $lines);
$app = array('workspace:read', 'customers:read');
$out['with'] = bell_says(1, $lines);
// A value that names a record the scopes do not read.
$asked = array('owner_id' => array(3));
$out['names another'] = ws_bell_describe($lines['approval_requested'], 1)['body'];
$asked = null;
// A person's own team device reads by their rights, whatever it was granted.
$app = array('workspace:read');
$device = array('id' => 4, 'oauth_client_id' => 0);
$out['own device'] = bell_says(1, $lines);
$device = array('id' => 5, 'oauth_client_id' => 7);
$out['connection'] = bell_says(1, $lines);
unset($app, $device);
$out['person again'] = bell_says(1, $lines);
$out['no right'] = bell_says(2, named_lines(2));
echo json_encode($out);
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(10, count($run['person']), 'the kinds of line');

	foreach ($run['person'] as $kind => $said) {
		pg_assert_contains('Secret', $said, $kind . ' names it to a person who may see it');
		pg_assert_same($said, $run['with'][$kind], $kind . ' with the scope');
		pg_assert_same($said, $run['own device'][$kind], $kind . ' on the person\'s own device');
		pg_assert_same($said, $run['person again'][$kind], $kind . ' to the person, after an application read it');

		foreach (array('without', 'connection') as $reader) {
			pg_assert_same(false, stripos($run[$reader][$kind], 'Secret'), $kind . ', ' . $reader . ': ' . $run[$reader][$kind]);
			pg_assert_contains('Contact', $run[$reader][$kind], $kind . ', ' . $reader);
			pg_assert_same(false, strpos($run[$reader][$kind], '<#'), $kind . ', ' . $reader);
		}
	}

	foreach (array('mention', 'question_asked', 'ack_reminder', 'agent_answer', 'task_note', 'scheduled_notice') as $kind) {
		pg_assert_same('About Contact #1.', $run['without'][$kind], $kind);
		pg_assert_same('About Contact.', $run['no right'][$kind], $kind);
	}

	pg_assert_same('Contact #1 was changed. Company', $run['without']['mention of a decision']);
	pg_assert_same('Approve the change: Contact', $run['without']['approval_requested'], 'the request\'s title');
	pg_assert_same('Approve the change: Contact', $run['names another'], 'a value of the change that names one');
}

// Outside a request there is no application: a device's banner and the mails
// are written with the person's own rights.
function test_bell_lines_outside_a_request_keep_to_the_person()
{
	$run = bell_notice_words_run(<<<'PHP'
echo json_encode(array(ws_change_reader_scopes(), isset(ws_bell_viewer(1)['record_scopes']), ws_bell_viewer(1) === ws_viewer($accounts[1]), ws_bell_viewer(9)['member']));
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array(null, false, true, false), $run);
}

// A list costs an application what it costs the person.
function test_bell_lines_of_an_application_cost_what_the_persons_do()
{
	$run = bell_notice_words_run(<<<'PHP'
for ($i = 2; $i <= 50; $i++) { db("INSERT INTO contacts (id) VALUES ($i)"); }
$cost = function ($count) {
	$lines = array();
	for ($i = 1; $i <= $count; $i++) { $id = line(1, 'Paid by <#contact:' . $i . '>'); db("INSERT INTO ws_inbox (id, user_id, kind, channel_id, message_id, task_id) VALUES ($id, 1, 'scheduled_notice', 0, 0, 0)"); $lines[] = $id; }
	$spent = array();
	foreach (array(null, array('workspace:read')) as $scopes) {
		if ($scopes) { $GLOBALS['app'] = $scopes; }
		$GLOBALS['queries'] = 0;
		ws_bell_lines_ahead(1, $lines, true);
		foreach ($lines as $id) { $said = ws_bell_describe($id, 1)['body']; }
		ws_rows_ahead_forget();
		unset($GLOBALS['app']);
		$spent[] = array($GLOBALS['queries'], $said);
	}
	return $spent;
};
echo json_encode(array($cost(2), $cost(50)));
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same($run[0][0][0], $run[1][0][0], 'as many queries for 50 lines as for 2');
	pg_assert_same($run[1][0][0], $run[1][1][0], 'and as many for an application');
	pg_assert_contains('Secret', $run[1][0][1]);
	pg_assert_same('Paid by Contact #50', $run[1][1][1]);
}

function test_a_persons_own_plan_is_read_by_no_application()
{
	$run = bell_notice_words_run(<<<'PHP'
define('URL_SCHEME', 'https://');
define('HOSTNAME_SETTING', 'example.test');
function ws_personal_plan($user, $id) { return array('id' => 7, 'title' => 'Secret visit', 'starts_at' => 86400 * 400, 'ends_at' => 0, 'all_day' => 1); }
function ws_personal_plan_repeat_ready() { return false; }
function api_time($time) { return $time; }
db("INSERT INTO ws_inbox (id, user_id, kind, plan_id) VALUES (900, 1, 'plan_reminder', 7)");
$line = array('id' => 900, 'user_id' => 1, 'kind' => 'plan_reminder', 'channel_id' => 0, 'message_id' => 0, 'task_id' => 0, 'plan_id' => 7, 'actor_id' => 0, 'created_at' => 5, 'read_at' => 0);
$bell = function () { return array_intersect_key(ws_bell_describe(900, 1), array_flip(array('title', 'body', 'url'))); };
$inbox = function () use ($line) { return array_intersect_key(ws_api_inbox_present(ws_bell_viewer(1), $line), array_flip(array('title', 'body', 'url'))); };
$out = array('person' => $bell());
$app = array('workspace:read');
$out['key'] = $bell();
$out['key, inbox'] = $inbox();
$app = array('workspace:read', 'customers:read', 'orders:read', 'forms:read', 'content:read');
$out['key of more scopes'] = $bell();
$device = array('id' => 5, 'oauth_client_id' => 7);
$out['connection'] = $bell();
$device = array('id' => 4, 'oauth_client_id' => 0);
$out['own device'] = $bell();
$out['own device, inbox'] = $inbox();
unset($app, $device);
$out['person again'] = $bell();
$out['day'] = ws_day_label('1971-02-05');
echo json_encode($out);
PHP
	);

	if ($run === null) {
		return;
	}

	$own = array('title' => 'Reminder: Secret visit', 'body' => $run['day'], 'url' => '/pinegrap/workspace_my_calendar.php?view=list&date=1971-02-05&plan=7');

	foreach (array('person', 'own device', 'person again') as $reader) {
		pg_assert_same($own, $run[$reader], $reader);
	}

	$neutral = array('title' => 'A reminder of your own plan', 'body' => '', 'url' => '/pinegrap/workspace_my_calendar.php');

	foreach (array('key', 'key of more scopes', 'connection') as $reader) {
		pg_assert_same($neutral, $run[$reader], $reader);
	}

	$neutral['url'] = 'https://example.test' . $neutral['url'];

	foreach (array('key, inbox', 'own device, inbox') as $reader) {
		pg_assert_same($neutral, $run[$reader], $reader);
	}
}
