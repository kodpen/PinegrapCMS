<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what counts as sent by a visitor (includes/fn/form_visitor.php):
 * the records the dashboard's greeting counts, the list its link opens, and
 * the links that take the list's filter off again.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_visitor.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_unread.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/older_waiting.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_own_forms.php');
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/brief.php');

if (!defined('PG_DASHBOARD_V2')) {
	define('PG_DASHBOARD_V2', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/goals.php');
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/pipeline.php');

/**
 * The sample: accounts 1 to 5 and the records below, each named by who made
 * it. All but 'last month' were submitted in the week that starts at 1000,
 * 'just now' alone after 2000.
 */
function _form_visitor_db()
{
	$db = new PDO('sqlite::memory:');
	$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
	$db->exec('CREATE TABLE user (user_id INTEGER PRIMARY KEY, user_role INT, user_contact INT)');
	$db->exec('CREATE TABLE forms (id INTEGER PRIMARY KEY, name TEXT, complete INT, user_id INT, contact_id INT, submitted_timestamp INT)');

	// Administrator without a contact, designer, manager with contact 30,
	// a customer with contact 50, an account whose role is not known.
	$db->exec('INSERT INTO user VALUES (1, 0, NULL), (2, 1, 0), (3, 2, 30), (5, 3, 50), (6, NULL, NULL)');

	$records = array(
		array('no account', 1, 0, 0, 1500),
		array('no account, a contact', 1, 0, 70, 1500),
		array('customer', 1, 5, 50, 1500),
		array('customer without a contact', 1, 5, 0, 1500),
		array('role not known', 1, 6, 0, 1500),
		array('account deleted since', 1, 99, 0, 1500),
		array('template sample', 1, 1, 0, 1500),
		array('import by a designer', 1, 2, 0, 1500),
		array('manager with the own contact', 1, 3, 30, 1500),
		array('manager for a customer', 1, 3, 50, 1500),
		array('administrator for a customer', 1, 1, 50, 1500),
		array('saved for later', 0, 0, 0, 1500),
		array('just now', 1, 0, 0, 2500),
		array('last month', 1, 0, 0, 500),
	);

	$insert = $db->prepare('INSERT INTO forms (name, complete, user_id, contact_id, submitted_timestamp) VALUES (?, ?, ?, ?, ?)');

	foreach ($records as $record) {
		$insert->execute($record);
	}

	return $db;
}

// Whoever has an account above User made the record, unless it names the
// contact of somebody else; everything else a visitor or a customer sent.
function test_form_visitor_which_records_count()
{
	$names = _form_visitor_db()->query('SELECT name FROM forms WHERE ' . pg_form_visitor_sql() . ' ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);

	pg_assert_same(array(
		'no account', 'no account, a contact', 'customer', 'customer without a contact', 'role not known',
		'account deleted since', 'manager for a customer', 'administrator for a customer', 'just now', 'last month',
	), $names);
}

function test_form_visitor_count_reads_the_week_and_the_day()
{
	$db = _form_visitor_db();
	$row = $db->query(pg_form_visitor_count_sql(1000, 2000))->fetch(PDO::FETCH_ASSOC);

	pg_assert_same(array(9, 1), array_map('intval', array($row['number'], $row['recent'])));

	// A week with staff records alone gives no sentence.
	$db->exec("DELETE FROM forms WHERE name NOT IN ('template sample', 'import by a designer')");
	$row = $db->query(pg_form_visitor_count_sql(1000, 2000))->fetch(PDO::FETCH_ASSOC);

	pg_assert_same(array(0, 0), array_map('intval', array($row['number'], $row['recent'])));
}

// The brief and the chip ask this one rule, and so does the list.
function test_form_visitor_one_rule_for_the_count_and_the_list()
{
	$read = function ($file) {
		return (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
	};

	$brief = $read('includes/dashboard/brief.php');
	pg_assert_contains('pg_form_visitor_count($greeting_week_start, $greeting_now - 86400)', $brief);
	pg_assert_contains('pg_form_visitor_list_url($greeting_week_start, $greeting_now)', $brief);

	pg_assert_contains("(\$greeting_forms_count === 1)\n            ? lang(array('string' => '{var:1} came in this week, and the person who filled it in is waiting to hear back.'", str_replace("\r\n", "\n", $brief), 'one form has one sender');

	$figures = $read('includes/dashboard/v2/figures.php');
	pg_assert_contains('pg_form_visitor_count($since)', $figures, 'the chip');

	pg_assert_contains("=== 'visitors') {\n        require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_visitor.php');\n        \$conditions[] = pg_form_visitor_sql();",
		str_replace("\r\n", "\n", $read('includes/fn/submitted_form_list.php')), 'the list');
	pg_assert_contains('view_submitted_forms.php?sender=any', $read('view_submitted_forms.php'), 'the chip that takes it off');
}

// The list keeps the filter in the session, so every other link that opens
// it on counted records takes it off.
function test_form_visitor_other_links_take_the_filter_off()
{
	$now = 1766650000;
	$urls = array(
		'unread'  => pg_form_unread_menu_url($now - 86400, $now),
		'older'   => pg_older_forms_url($now - 9 * 86400, $now),
		'privacy' => pg_privacy_unsure_forms_url(array('username' => 'jane', 'oldest' => $now - 86400), $now),
	);

	foreach ($urls as $name => $url) {
		parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
		pg_assert_same('any', $query['sender'] ?? null, $name);
	}

	foreach (array('cards/forms.php', 'cards/queue.php') as $file) {
		pg_assert_true(preg_match("/'sender'\\s*=> 'any'/", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/' . $file)) === 1, $file);
	}
}

// The tile, a goal, the First week card, the pipeline box and a flow's count
// ask the greeting's rule, so none of them speaks of the team's own posts.
function test_form_visitor_other_counts_ask_the_rule()
{
	$db = _form_visitor_db();
	$db->exec('ALTER TABLE forms ADD COLUMN page_id INT DEFAULT 7');
	$db->exec("UPDATE forms SET page_id = 8 WHERE name IN ('customer', 'import by a designer', 'manager for a customer')");

	// The first record's time and the number since 1000: the tile's figures.
	$row = $db->query(pg_form_visitor_count_sql(1000, 1000))->fetch(PDO::FETCH_ASSOC);
	pg_assert_same(array(9, 1500), array_map('intval', array($row['number'], $row['oldest'])));

	// The second it is counted up to is not in.
	$until = function ($before) use ($db) {
		return intval($db->query(pg_form_visitor_count_sql(1000, 1000, $before))->fetchColumn());
	};
	pg_assert_same(array(0, 1), array($until(1500), min(1, $until(1501))));

	// A goal on one form.
	$count = $db->query(pg_dashboard_v2_goal_sql('forms', 1000, 8, function ($expr) {
		return $expr;
	}))->fetchColumn();
	pg_assert_same(2, intval($count));
	$sql = pg_dashboard_v2_goal_sql('forms', 1000, 7, function ($expr) {
		return $expr;
	});
	pg_assert_same(7, intval($db->query($sql)->fetchColumn()));

	$read = function ($file) {
		return str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/' . $file));
	};
	$figures = $read('dashboard/v2/figures.php');
	pg_assert_contains("return pg_form_visitor_count(\$since)['count'];", $figures, 'goals, chips and the First week card');
	pg_assert_contains("\$forms = pg_form_visitor_count(\$now - 86400);", $figures, 'the tile and the shortcut');
	pg_assert_contains("pg_dashboard_v2_pipeline_spans('forms', 'forms.submitted_timestamp', 'AND ' . pg_form_visitor_sql(), \$edges)", $read('dashboard/v2/cards/pipeline.php'));
	pg_assert_contains("\$value = pg_form_visitor_count(\$from, 0, \$before)['count'];", $read('workspace/scheduled.php'), 'between the bounds of the count');

	foreach (array('dashboard/v2/figures.php', 'dashboard/v2/cards/goals.php', 'dashboard/v2/cards/pipeline.php', 'workspace/scheduled.php') as $file) {
		pg_assert_true(preg_match("/FROM forms WHERE complete = '1'/", $read($file)) === 0, $file);
	}
}

// The number and the list it opens hold the same records: the same period,
// what visitors sent, every form.
function test_form_visitor_counts_open_their_own_records()
{
	$now = 1766650000;
	$query = function ($url) {
		parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
		return $query;
	};

	$tile = $query(pg_dashboard_v2_figure_url('forms', 'view_submitted_forms.php', strtotime(date('Y-m-d', $now)), $now));
	pg_assert_same(array('visitors', '1', '[All]', 'submitted', 'any'), array($tile['sender'], $tile['recent'], $tile['custom_form'], $tile['date_type'], $tile['answered']));
	pg_assert_same(date('Y-m-d', $now - 86400), $tile['start_year'] . '-' . $tile['start_month'] . '-' . $tile['start_day'], 'the 24 hours start the day before');

	$box = $query(pg_dashboard_v2_pipeline_forms_url($now - 6 * 86400, $now));
	pg_assert_same(array('visitors', '0'), array($box['sender'], $box['recent']));

	// The chip and the greeting count from a time of their own.
	$chip = $query(pg_form_visitor_list_url($now - 6 * 86400, $now));
	pg_assert_same($box, $chip);
}
