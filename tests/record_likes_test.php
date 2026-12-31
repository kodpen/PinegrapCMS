<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a member's like of a record (includes/fn/record_likes.php): who
 * may like which record, the door's order of checks, the likes that go with a
 * record, an account and a person's erasure, and the 2026.11.0 step that adds
 * the table.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');

function record_likes_test_facts($change = array())
{
	return array_merge(array(
		'user_id' => 7,
		'record' => array('id' => '12', 'user_id' => '9'),
		'likes_on' => true,
		'may_read' => true,
	), $change);
}

function record_likes_test_source($relative)
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $relative);
}

function test_record_likes_a_member_may_like_a_record_they_did_not_send()
{
	pg_assert_same('', pg_record_like_refusal(record_likes_test_facts()), 'another member\'s record');
	pg_assert_same('', pg_record_like_refusal(record_likes_test_facts(array('record' => array('id' => 12, 'user_id' => 0)))), 'a record without an account');
}

function test_record_likes_a_visitor_who_is_not_signed_in_is_sent_to_sign_in()
{
	pg_assert_same('sign_in', pg_record_like_refusal(record_likes_test_facts(array('user_id' => 0))), 'no account');
	pg_assert_same('sign_in', pg_record_like_refusal(record_likes_test_facts(array('user_id' => '7'))), 'an id that is not an int');
	pg_assert_same('sign_in', pg_record_like_refusal(record_likes_test_facts(array('user_id' => 0, 'record' => null))), 'asked before the record');
}

function test_record_likes_a_record_the_member_may_not_see_answers_as_a_missing_one()
{
	pg_assert_same('not_found', pg_record_like_refusal(record_likes_test_facts(array('record' => null))), 'no record');
	pg_assert_same('not_found', pg_record_like_refusal(record_likes_test_facts(array('may_read' => false))), 'a private page or a hidden record');
	pg_assert_same('not_found', pg_record_like_refusal(record_likes_test_facts(array('may_read' => false, 'likes_on' => false))), 'before the switch');
	pg_assert_same('not_found', pg_record_like_refusal(record_likes_test_facts(array('may_read' => false, 'user_id' => 9))), 'before whose record it is');
	pg_assert_same('not_found', pg_record_like_refusal(record_likes_test_facts(array('may_read' => 1))), 'only true lets in');
	pg_assert_same('not_found', pg_record_like_refusal('nothing'), 'facts that are not an array');
}

function test_record_likes_a_page_without_the_switch_takes_no_like()
{
	pg_assert_same('off', pg_record_like_refusal(record_likes_test_facts(array('likes_on' => false))), 'switch off');
	pg_assert_same('off', pg_record_like_refusal(record_likes_test_facts(array('likes_on' => 1))), 'only true turns it on');
	pg_assert_false(pg_record_likes_switch(array('regionType' => 'form_item_view')), 'a widget stored before the switch');
	pg_assert_true(pg_record_likes_switch(array('regionType' => 'form_item_view', 'likes' => true)), 'on');
}

function test_record_likes_the_last_day_holds_to_its_end_in_the_sites_time_zone()
{
	$zone = date_default_timezone_get();
	$cfg = array('likes' => true, 'likes_until' => '2026-12-30');

	foreach (array('Europe/Istanbul', 'America/Los_Angeles') as $site) {
		date_default_timezone_set($site);
		pg_assert_false(pg_record_likes_ended($cfg, mktime(0, 0, 0, 12, 30, 2026)), $site . ': the day begins');
		pg_assert_false(pg_record_likes_ended($cfg, mktime(23, 59, 59, 12, 30, 2026)), $site . ': its last second');
		pg_assert_true(pg_record_likes_ended($cfg, mktime(0, 0, 0, 12, 31, 2026)), $site . ': the next midnight');
	}

	date_default_timezone_set($zone);

	foreach (array(null, '', 'soon', '2020-02-31', '2020-1-1', "2020-01-01\n", 20200101, array('2020-01-01')) as $none) {
		pg_assert_false(pg_record_likes_ended(array('likes_until' => $none)), 'no end: ' . json_encode($none));
	}

	pg_assert_false(pg_record_likes_ended(array('likes' => true)), 'a widget from before the setting');
}

function test_record_likes_after_the_last_day_nobody_likes_or_takes_back()
{
	pg_assert_same('ended', pg_record_like_refusal(record_likes_test_facts(array('likes_ended' => true))));
	pg_assert_same('off', pg_record_like_refusal(record_likes_test_facts(array('likes_ended' => true, 'likes_on' => false))));
	pg_assert_same('not_found', pg_record_like_refusal(record_likes_test_facts(array('likes_ended' => true, 'may_read' => false))), 'a record the member may not see says nothing of the vote');

	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/record_likes.php');
	pg_assert_contains("\$facts['likes_ended'] = is_array(\$widget) && pg_record_likes_ended(\$widget['cfg']);", $source);
	pg_assert_contains("'ended' => array(lang('Voting has ended.'), 403)", file_get_contents(PG_FUNCTIONS_DIR . '/record_like.php'));
}

function test_record_likes_a_member_never_likes_their_own_record()
{
	pg_assert_same('own', pg_record_like_refusal(record_likes_test_facts(array('user_id' => 9))), 'the sender');
}

function test_record_likes_the_facts_ask_the_page_and_the_record_view()
{
	$facts = pg_test_function_source('pg_record_like_facts');

	pg_assert_contains('!pg_page_view_access($page_id, $page[\'page_folder\'])', $facts, 'the page\'s folder');
	pg_assert_contains('pg_sw_record_comment_context($page_id, $record_id)', $facts, 'the widget\'s access setting and filters');
	pg_assert_contains("(\$context['visible'] === true)", $facts, 'a staff preview is not shown');
}

function test_record_likes_the_door_checks_the_token_and_the_rule_before_writing()
{
	$door = record_likes_test_source('record_like.php');
	$token = strpos($door, 'hash_equals($session_token, $post_token)');
	$rule = strpos($door, '$refusal = pg_record_like_refusal($facts);');
	$rate = strpos($door, 'pg_record_like_throttled(');
	$write = strpos($door, 'pg_record_like_set(');

	pg_assert_true(($token !== false) && ($rule !== false) && ($rate !== false) && ($write !== false), 'all four are there');
	pg_assert_true(($token < $rule) && ($rule < $rate) && ($rate < $write), 'token, rule, limit, then the write');
	pg_assert_contains("header('Allow: POST');", $door, 'POST only');
	pg_assert_contains("array('page_id', 'record_id', 'action', 'token', 'send_to')", $door, 'single values');
	pg_assert_true(strpos($door, "\$_POST['count']") === false, 'the count is never taken from the request');
}

function test_record_likes_a_repeated_like_adds_none_and_a_gone_record_gets_none()
{
	$set = pg_test_function_source('pg_record_like_set');

	pg_assert_contains('INSERT IGNORE INTO record_likes', $set, 'a second press changes nothing');
	pg_assert_contains('FROM forms WHERE id = ?', $set, 'the row is written from the record\'s own');
}

function test_record_likes_are_limited_apart_from_likes_of_comments()
{
	pg_assert_contains("pg_like_throttled(\$user_id, 'record')", pg_test_function_source('pg_record_like_throttled'));
	pg_assert_contains("pg_like_throttled(\$user_id, 'comment')", pg_test_function_source('pg_comment_like_throttled'));
	pg_assert_contains("\$what . '_like|' . (int) \$user_id", pg_test_function_source('pg_like_throttled'), 'a bucket of its own');
}

function test_record_likes_schema_step_is_called_once_under_a_label_of_its_own()
{
	$source = record_likes_test_source('includes/migrations/2026.11.0.php');

	pg_assert_same(1, preg_match_all('#^\tupgrade_2026_11_0_record_likes\(\);\s+// (11\.0\.\d+)$#m', $source, $call), 'called once');
	pg_assert_same(1, preg_match_all('#// ' . preg_quote($call[1][0], '#') . '$#m', $source), 'no other call carries the label');

	$step = preg_match('/^function upgrade_2026_11_0_record_likes\(\) \{\n(.*?)\n\}\n/ms', $source . "\n", $match) ? $match[1] : '';
	pg_assert_contains("install_create_table('record_likes', \"CREATE TABLE record_likes (", $step, 'guarded');
	pg_assert_contains('PRIMARY KEY (form_id, user_id),', $step, 'one like a member and record');
	pg_assert_contains('KEY idx_user (user_id, created_timestamp)', $step, 'an account\'s likes');
	pg_assert_contains(') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci', $step);
	pg_assert_contains("\t\t'record_likes',\n", record_likes_test_source('install/index.php'), 'get_tables() lists it');
	pg_assert_contains('CREATE TABLE `record_likes` (', record_likes_test_source('includes/install/baseline.sql'), 'a new site has it');
}

// Every place that deletes records takes their likes, so a record id handed
// out again starts with none.
function test_record_likes_every_record_delete_takes_the_likes()
{
	foreach (array('pg_submitted_form_delete', 'pg_import_unwrite_record', '_pg_privacy_erase_apply_forms') as $function) {
		pg_assert_contains('pg_record_likes_forget_records(', pg_test_function_source($function), $function);
	}

	$deletes = array();

	foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR . '/includes', FilesystemIterator::SKIP_DOTS)) as $file) {
		if (($file->getExtension() === 'php') && preg_match('/DELETE FROM forms\b/', (string) file_get_contents($file->getPathname()))) {
			$deletes[] = $file->getFilename();
		}
	}

	sort($deletes);
	pg_assert_same(array('submitted_form_writes.php', 'write_record.php'), $deletes, 'a new place that deletes records takes their likes too');
}

// A record gets its account later than it was sent: a like that member gave
// it before goes, as it could be neither given nor taken back any more.
function test_record_likes_a_record_given_to_a_member_loses_their_like()
{
	$out = pg_test_php_run('$pdo = extension_loaded("pdo_sqlite") ? new PDO("sqlite::memory:") : null;
if (!$pdo) { echo json_encode("skipped"); exit; }
function pg_record_likes_ready() { return true; }
function db_q($sql, $params) { return $GLOBALS["pdo"]->prepare($sql)->execute($params); }
' . pg_test_function_source('pg_record_likes_forget_own') . '
$pdo->exec("CREATE TABLE forms (id INT, user_id INT)");
$pdo->exec("CREATE TABLE record_likes (form_id INT, user_id INT)");
$pdo->exec("INSERT INTO forms VALUES (1, 7), (2, 7), (3, 0)");
$pdo->exec("INSERT INTO record_likes VALUES (1, 7), (1, 8), (2, 7), (3, 7)");
$ok = array(pg_record_likes_forget_own("1"), pg_record_likes_forget_own(3), pg_record_likes_forget_own(0));
echo json_encode(array($ok, $pdo->query("SELECT form_id || \'/\' || user_id FROM record_likes ORDER BY form_id, user_id")->fetchAll(PDO::FETCH_COLUMN)));');

	if ($out !== 'skipped') {
		pg_assert_same(array(array(true, true, true), array('1/8', '2/7', '3/7')), $out);
	}

	foreach (array('record_sender_give', 'form_record_account', 'form_paid_link') as $module) {
		require_once(PG_FUNCTIONS_DIR . '/includes/fn/' . $module . '.php');
	}

	foreach (array('pg_record_give_write', 'pg_form_record_link_open', 'pg_form_paid_link_give') as $function) {
		pg_assert_contains('pg_record_likes_forget_own($form_id)', pg_test_function_source($function), $function);
	}

	// A new place that gives an account must take the like too.
	$writes = array();

	foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR . '/includes/fn', FilesystemIterator::SKIP_DOTS)) as $file) {
		if (($file->getExtension() === 'php') && preg_match('/UPDATE forms SET user_id = \?/', (string) file_get_contents($file->getPathname()))) {
			$writes[$file->getFilename()] = strpos((string) file_get_contents($file->getPathname()), 'pg_record_likes_forget_own(') !== false;
		}
	}

	ksort($writes);
	pg_assert_same(array('form_paid_link.php' => true, 'form_record_account.php' => true, 'record_sender_give.php' => true, 'record_sender_leave.php' => true), $writes);
}

function test_record_likes_go_with_the_account_the_export_and_the_erasure()
{
	pg_assert_contains('pg_record_likes_forget_user($user_id);', pg_test_function_source('pg_user_delete'), 'deleting the account');
	pg_assert_same('delete', pg_privacy_erase_tables()['record_likes']['action'], 'the erasure');
	pg_assert_contains("\$sections['record_likes'] = _pg_privacy_export_select(", record_likes_test_source('includes/fn/privacy_export.php'), 'the export');
	pg_assert_contains("'record_likes' => array('categories' => array('identity')", record_likes_test_source('includes/fn/privacy_inventory.php'), 'the inventory');
}

function test_record_likes_leave_the_stored_pages_alone()
{
	pg_assert_false(pg_page_cache_request_dirties('POST', 'record_like.php', true, false), 'the count follows after the lifetime');
}

// The number a script gets back is written with the separators of the page,
// whose language can be another one than the panel's.
function test_record_likes_the_answer_is_written_as_a_visitors_page()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/record_like.php');
	$told = strpos($source, "\npg_visitor_request(true);");

	pg_assert_true($told !== false, 'the door says that a visitor asks');
	pg_assert_true($told < strpos($source, 'pg_record_like_count_shown('));
}
