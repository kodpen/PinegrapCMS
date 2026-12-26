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
require_once(__DIR__ . '/helpers/source_reader.php');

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

	$sources = '';

	foreach (array(
		'scheduled'     => array('ws_scheduled_notice', 'ws_scheduled_notify', 'ws_scheduled_people'),
		'notify'        => array('ws_inbox_place', 'ws_inbox_describe'),
	) as $file => $names) {
		$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/' . $file . '.php');

		foreach ($names as $name) {
			pg_assert_same(1, preg_match('/^function &?' . $name . '\(.*?^\}/ms', $source, $match), $name . ' is in ' . $file . '.php');
			$sources .= ($match[0] ?? '') . "\n";
		}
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
class db { public static $con = null; }
function db($sql) { $GLOBALS['queries']++; return $GLOBALS['pdo']->query(preg_replace('/^REPLACE INTO/', 'INSERT OR REPLACE INTO', $sql)); }
function db_items($sql, $key = '') { $rows = db($sql)->fetchAll(PDO::FETCH_ASSOC); return ($key === '') ? $rows : array_column($rows, null, $key); }
function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : null; }
function db_values($sql) { return db($sql)->fetchAll(PDO::FETCH_COLUMN); }
function db_value($sql) { $rows = db_values($sql); return $rows ? $rows[0] : null; }
function e($text) { return str_replace("'", "''", (string) $text); }
function h($text) { return htmlspecialchars((string) $text); }
function lang($text) { if (!is_array($text)) { return $text; } foreach (array_values((array) $text['vars']) as $index => $value) { $text['string'] = str_replace('{var:' . ($index + 1) . '}', (string) $value, $text['string']); } return $text['string']; }
function pg_schema_has($table, $column = null) { return false; }
function pg_short_time_text($time, $type = '') { return gmdate('Y-m-d', $time); }
function pg_order_charged_ready() { return false; }
function pg_name_search_column($expr, $in = '') { return $expr; }
function pg_person_name($first, $last) { return trim($first . ' ' . $last); }
function pg_contact_heading_name($contact) { return pg_person_name($contact['first_name'], $contact['last_name']); }
function ws_person_edit_url($viewer, $person) { return ''; }
function pg_row_own_name($name) { return $name; }
function encode_url_path($path) { return $path; }
function pg_folder_edit_access($folder, $user, $role) { return false; }
function ws_scheduled_chains_ready() { return true; }
function ws_mail_on() { return false; }
function ws_task_live_sql() { return 'deleted_at = 0'; }
function ws_leave_kinds() { return array('leave_asked'); }
function ws_inbox_flow_missed($id) { return false; }
function ws_inbox_flow_run($id) { return null; }
function ws_inbox_flow_run_line($run, $base) { return array('title' => 'Ended', 'url' => ''); }
function ws_team_ids() { return array(1, 2); }
function ws_task($id) { return null; }
function ws_message($id) { return null; }
function ws_person_name($id) { return 'Person ' . (int) $id; }
function ws_scheduled_fill($text, $context) { return strtr($text, $context); }
function ws_notify($user, $kind, $data) { return line($user, null, $kind); }
function ws_people($ids) { $out = array(); foreach ((array) $ids as $id) { $out[(int) $id] = array('name' => 'Person ' . (int) $id, 'title' => ''); } return $out; }
function api_current_app() { return isset($GLOBALS['app']) ? array('id' => 9) : null; }
function api_current_scopes() { return $GLOBALS['app']; }
foreach (array('access', 'frame', 'refs', 'render', 'rows_ahead', 'customer', 'channel_icons', 'change_names', 'change_scopes') as $file) { require_once($pg_dir . '/includes/workspace/' . $file . '.php'); }
eval(preg_match('/^function ws_ai_type_scope\(.*?^\}/ms', file_get_contents($pg_dir . '/includes/workspace/ai.php'), $code) ? $code[0] : '');
$pdo->exec("CREATE TABLE orders (id INTEGER PRIMARY KEY, order_number INT, status TEXT DEFAULT 'complete', total INT DEFAULT 100, billing_first_name TEXT DEFAULT 'Secret', billing_last_name TEXT DEFAULT '', billing_company TEXT DEFAULT '', billing_country TEXT DEFAULT '');
CREATE TABLE contacts (id INTEGER PRIMARY KEY, first_name TEXT DEFAULT 'Secret', last_name TEXT DEFAULT 'Ada', company TEXT DEFAULT '', email_address TEXT DEFAULT '', mobile_phone TEXT DEFAULT '', business_phone TEXT DEFAULT '', home_phone TEXT DEFAULT '');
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
// The same words for each reader, alone and in a list read ahead.
function told($text) { $out = array(); foreach ($GLOBALS['readers'] as $me => $viewer) { $id = line($me, $text); $alone = said($viewer, $id); ws_inbox_rows_ahead($viewer, array($GLOBALS['inbox'][$id]), true); $ahead = said($viewer, $id); ws_rows_ahead_forget(); $out[$me] = ($alone === $ahead) ? $alone : array('alone' => $alone, 'ahead' => $ahead); } return $out; }
PHP;

	$result = pg_test_php_run($world . "\neval(" . var_export($sources, true) . ");\n" . $scenario);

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
