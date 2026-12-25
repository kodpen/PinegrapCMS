<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A new installation starts closed to search engines, with the robots.txt
 * rule "Go live" takes away: every start owes the step, a restored backup
 * and an installation begun before the step existed do not, a site that went
 * live or has its own robots text is left alone, and "Set up your site"
 * shows the search engines step as to do until "Go live".
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/install_first_day.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/install_owed.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/launch_journey.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/ai_crawlers.php');
require_once(__DIR__ . '/helpers/source_reader.php');
require_once(__DIR__ . '/helpers/php_run.php');

function test_install_search_closed_every_new_site_owes_it()
{
	$template = array('template' => 'bakery', 'name' => 'Bakery', 'baseline' => true);

	$starts = array(
		'a design template' => pg_install_owed_new('de', array(), 1, true, $template) + array('baseline' => true),
		'the design chosen later' => pg_install_owed_new('tr', array(), 1, true, null) + array('baseline' => true, 'answers' => array('purpose' => '', 'design_later' => true)),
		'the classic sample site and the command line' => pg_install_owed_new('en', array(), 1, true, null) + array('baseline' => false),
	);

	foreach ($starts as $name => $owed) {
		pg_assert_true(in_array('search_closed', pg_install_owed_pending($owed), true), $name);
	}
}

function test_install_search_closed_who_never_owes_it()
{
	$backup = pg_install_owed_new('', array(), 4, true, null);
	pg_assert_false(in_array('search_closed', pg_install_owed_pending($backup), true), 'a restored backup keeps its own value');

	// The state of an installation begun with an older package, still waiting
	// for its design template when the site is updated.
	$older = pg_install_owed_new('en', array(), 1, true, null);
	unset($older['search_closed']);
	pg_assert_false(in_array('search_closed', pg_install_owed_pending($older), true), 'a running site is not closed by an update');

	$done = pg_install_owed_new('en', array(), 1, true, null);
	$done['done'] = array('search_closed');
	pg_assert_false(in_array('search_closed', pg_install_owed_pending($done), true), 'never twice: robots opened by hand stay open');
}

// The step on a site whose robots text and go-live time are given: the
// robots text after it, and whether the screen says it.
function install_search_closed_test_step($robots, $live_at)
{
	return pg_test_php_run(strtr(<<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
$robots = __ROBOTS__;
class db { public static $con = null; }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function install_column_exists($table, $column) { return ($table === 'config') && ($column === 'additional_robots_content'); }
function pg_launch_journey_stored() { return array('live_at' => __LIVE__); }
function db_value($sql) { global $robots; return (strpos($sql, 'additional_robots_content') !== false) ? $robots : null; }
function db_q($sql, $values) {
	global $robots;
	if (($sql === "UPDATE config SET additional_robots_content = ? WHERE additional_robots_content = ''") && ($robots === '')) {
		$robots = $values[0];
	}
	return true;
}
require $pg_dir . '/includes/fn/ai_crawlers.php';
require $pg_dir . '/includes/fn/install_first_day.php';
require $pg_dir . '/includes/fn/install_owed.php';
$step = pg_install_owed_step('search_closed', pg_install_owed_new('en', array(), 1, true, null));
echo json_encode(array('robots' => $robots, 'line' => $step['line']));
PHP
	, array('__ROBOTS__' => var_export($robots, true), '__LIVE__' => (int) $live_at)));
}

function test_install_search_closed_step_writes_the_rule()
{
	$result = install_search_closed_test_step('', 0);

	if ($result === null) {
		return;
	}

	pg_assert_same("User-agent: *\nDisallow: /", isset($result['robots']) ? $result['robots'] : $result, 'what Block All Search Engines writes');
	pg_assert_same('ok', isset($result['line'][2]) ? $result['line'][2] : null, 'the screen says it');

	$live = install_search_closed_test_step('', 1700000000);
	pg_assert_same('', $live['robots'], 'a site that went live is not closed');
	pg_assert_same(null, $live['line'], 'and nothing is said');

	$own = "User-agent: *\nDisallow: /private/";
	$kept = install_search_closed_test_step($own, 0);
	pg_assert_same($own, $kept['robots'], 'a robots text already written stays');
	pg_assert_same(null, $kept['line'], 'and nothing is said');
}

function test_install_search_closed_go_live_opens_it()
{
	$closed = pg_install_search_closed_text();
	$facts = array('robots_text' => $closed, 'home_noindex' => false, 'live_at' => 0);

	pg_assert_true(pg_robots_catch_all_closed($closed), 'closed');

	$before = pg_launch_journey_rule('search_open', $facts, 'other');
	pg_assert_same('todo', $before['state'], 'to do before');
	pg_assert_same(array('robots'), pg_launch_journey_golive_changes($facts), '"Go live" opens it itself');

	$opened = pg_launch_journey_robots_opened($closed);
	pg_assert_same('', $opened, 'nothing of the rule is left');

	$after = pg_launch_journey_rule('search_open', array('robots_text' => $opened, 'home_noindex' => false, 'live_at' => 1700000000), 'other');
	pg_assert_same('done', $after['state'], 'done after');
}

function test_install_search_closed_card_line()
{
	$row = array('key' => 'search_open', 'state' => 'todo', 'reason' => 'robots_closed');

	pg_assert_same('Closed to search engines until "Go live"', pg_launch_journey_step_line($row, array('live_at' => 0)), 'a site that has not gone live');
	pg_assert_same('robots.txt closes the whole site', pg_launch_journey_step_line($row, array('live_at' => 1700000000)), 'a live site closed by hand');
	pg_assert_same('robots.txt closes the whole site', pg_launch_journey_step_line($row, array()), 'the go-live time not read');

	pg_assert_contains("\$facts['live_at']", pg_test_function_source('pg_launch_journey_facts'), 'the facts carry the go-live time');
}

// The step is the one place: neither the baseline nor the classic starter's
// dump carries the rule.
function test_install_search_closed_no_starter_carries_the_rule()
{
	foreach (array('/includes/install/baseline.sql', '/data/backups/english_default/sql.sql') as $file) {
		pg_assert_false(strpos((string) pg_test_read_source(PG_FUNCTIONS_DIR . $file), 'Disallow: /') !== false, $file);
	}
}
