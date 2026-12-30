<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a run of the Site keeper tells at once
 * (includes/workspace/site_keeper_tell.php): the closing answer's fields are
 * there for a duty that tells at once alone, a run names no stop of the
 * site's own, a line of a record it did not open is no line, and what it did
 * is read from its changes and not from its words.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_tell.php');
require_once(__DIR__ . '/helpers/function_text.php');

function test_site_keeper_tell_fields_only_where_the_duty_tells_at_once()
{
	$tools = ws_assist_tools(array('order'), array());
	$fields = function ($duty) use ($tools) {
		return array_keys((array) array_column(array_column(ws_keeper_tell_tools($tools, $duty), 'function'), 'parameters', 'name')['answer']['properties']);
	};

	pg_assert_same(array('text', 'tell', 'saw'), $fields(array('report' => 'at_once')));
	pg_assert_same(array('text'), $fields(array('report' => 'summary')));
	pg_assert_same(array('text'), $fields(null));

	$codes = json_decode(json_encode(ws_keeper_tell_tools($tools, array('report' => 'at_once'))), true)[0]['function']['parameters']['properties']['saw']['items']['properties']['code']['enum'];
	pg_assert_same(array(), array_intersect($codes, ws_keeper_report_own()), 'its own stops are the site\'s to say');
	pg_assert_true(in_array('order_late', $codes, true));
	pg_assert_same(array(), array_diff(ws_keeper_report_own(), array_keys(ws_keeper_report_codes()['saw'])));
}

function test_site_keeper_tell_lines_hold_fields_alone()
{
	pg_assert_same(array(array('code' => 'order_late', 'type' => 'order', 'id' => 7, 'count' => 1, 'about' => ''), array('code' => '', 'type' => '', 'id' => 0, 'count' => 1, 'about' => ''),
		array('code' => 'site_alert', 'type' => '', 'id' => 0, 'count' => 2, 'about' => 'disk_low'), array('code' => '', 'type' => '', 'id' => 0, 'count' => 1, 'about' => '')),
		ws_keeper_tell_lines(array(array('code' => 'order_late', 'type' => 'order', 'id' => 7, 'text' => 'Ada waits'), array('code' => 'duty_paused'), array('code' => 'site_alert', 'alert' => 'disk_low', 'count' => 2), 'Ada'), array('disk_low' => array('id' => 1))));
	pg_assert_same('', ws_keeper_tell_lines(array(array('code' => 'site_alert', 'alert' => 'integrity')), array('disk_low' => array('id' => 1)))[0]['about'], 'the site sent no such alert');
	pg_assert_same(array(), ws_keeper_tell_lines('Ada', array()));
}

/**
 * ws_keeper_answer_told() as it stands, with the world answered by $world;
 * what goes to the mail, or null.
 */
function site_keeper_tell_test_told($args, $world = array())
{
	if (!function_exists('PgKeeperTellTest\ws_keeper_answer_told')) {
		eval('namespace PgKeeperTellTest; class S { public static $w; } ' . pg_test_function_text('includes/workspace/site_keeper_tell.php', 'ws_keeper_answer_told') . pg_test_function_text('includes/workspace/site_keeper_tell.php', 'ws_keeper_tell_changes') . pg_test_function_text('includes/workspace/site_keeper_tell.php', 'ws_keeper_checked_told') . pg_test_function_text('includes/workspace/site_keeper_tell.php', 'ws_keeper_yes_told') . pg_test_function_text('includes/workspace/site_keeper_tell.php', 'ws_keeper_boxes_left') . '
			function pg_user_id_is_keeper($id) { return $id === 900; }
			function ws_assist_second_is($row) { return S::$w["check"]; }
			function ws_assist_job($id) { return array("id" => $id); }
			function ws_keeper_job_duty($job) { return S::$w["duty"]; }
			function ws_keeper_matter_read($job, $state, $matter) { $matter["saw"] = array_values(array_filter($matter["saw"], function ($line) { return $line["id"] !== 8; })); return $matter; }
			function ws_assist_item_type($type) { return ($type === "page_text") ? "page" : $type; }
			function pg_ops_alert_recent($days) { return array(); }
			function e($text) { return $text; }
			function ws_keeper_pages_changed($id) { return S::$w["pages"]; }
			function db_value($sql) { return (strpos($sql, "SELECT log") === 0) ? (S::$w["log"] ?? "") : ((strpos($sql, "SELECT config") === 0) ? json_encode(S::$w["config"] ?? array()) : S::$w["checks"]); }
			function ws_assist_log_lines($text) { return \ws_assist_log_lines($text); }
			function ws_assist_config_change($id, $change) { S::$w["config"] = $change(S::$w["config"] ?? array()); }
			function db_items($sql) { return S::$w["changes"]; }
			function ws_keeper_tell_duty($key, $matter, $now) { return array($key, $matter); }');
	}

	\PgKeeperTellTest\S::$w = $world + array('check' => false, 'checks' => 0, 'duty' => array('key' => 'a', 'report' => 'at_once'), 'changes' => array(), 'pages' => array());

	return \PgKeeperTellTest\ws_keeper_answer_told(array('requested_by' => $world['by'] ?? 900, 'assist_job_id' => 1), array('answer_args' => $args), 1000);
}

function test_site_keeper_tell_goes_on_a_yes_alone()
{
	$late = array('code' => 'order_late', 'type' => 'order', 'id' => 7);
	$change = function ($id, $type, $status) { return array('id' => $id, 'record_type' => $type, 'record_id' => 5, 'action' => 'update', 'fields' => '[]', 'status' => $status, 'applied_by_kind' => 'user'); };

	pg_assert_same(null, site_keeper_tell_test_told(array('saw' => array($late))));
	pg_assert_same(null, site_keeper_tell_test_told(array('tell' => 'false', 'saw' => array($late))), 'a word is no yes');
	pg_assert_same(null, site_keeper_tell_test_told(array('tell' => true), array('duty' => array('key' => 'a', 'report' => 'summary'))), 'the permission does not say at once');
	pg_assert_same(null, site_keeper_tell_test_told(array('tell' => true), array('by' => 7)));
	pg_assert_same(null, site_keeper_tell_test_told(array('tell' => true), array('check' => true)), 'the second check tells nobody');

	list($key, $matter) = site_keeper_tell_test_told(array('tell' => true, 'saw' => array($late, array('id' => 8) + $late), 'did' => 'Ada'), array('changes' => array(
		$change(1, 'page_text', 'applied'), $change(2, 'page_publish', 'applied'), $change(4, 'page', 'pending'))));

	pg_assert_same('a', $key);
	pg_assert_same(true, $matter['tell']);
	pg_assert_same(array(7), array_column($matter['saw'], 'id'), 'a record it did not open is no line');
	pg_assert_same(array(array('code' => 'changed', 'type' => 'page', 'id' => 5), array('code' => 'published', 'type' => 'page', 'id' => 5)), $matter['did']);
	pg_assert_same(array(array('code' => 'proposal', 'type' => 'page', 'id' => 5)), $matter['waits']);
	pg_assert_same(1, $matter['run'], 'the mail leads to the run');

	list(, $matter) = site_keeper_tell_test_told(array('tell' => true), array('changes' => array($change(1, 'record_new', 'pending'))));
	pg_assert_same('form', $matter['waits'][0]['type'], 'a new record is told by the kind it has a name for');
}

// What it changed by itself is told by the end of the run: never here, not
// twice, and no empty mail stands for it.
function test_site_keeper_tell_leaves_what_it_did_alone_to_the_runs_end()
{
	$late = array('code' => 'order_late', 'type' => 'order', 'id' => 7);
	$change = function ($id, $type, $record, $by = 'assist', $status = 'applied') { return array('id' => $id, 'record_type' => $type, 'record_id' => $record, 'action' => 'update', 'fields' => '[]', 'status' => $status, 'applied_by_kind' => $by); };
	$world = array('changes' => array($change(1, 'product', 5), $change(2, 'form', 6), $change(3, 'offer', 8, 'user'), $change(4, 'page', 9, '', 'pending')));

	list(, $matter) = site_keeper_tell_test_told(array('tell' => true, 'saw' => array($late)), $world);
	pg_assert_same(array(8), array_column($matter['did'], 'id'), 'what a person applied is said');
	pg_assert_same(array(array(7), array(9)), array(array_column($matter['saw'], 'id'), array_column($matter['waits'], 'id')), 'what was seen goes out at once');
	pg_assert_same(false, isset(\PgKeeperTellTest\S::$w['config']['keeper_tell_waits']), 'and what waits with it');

	list(, $matter) = site_keeper_tell_test_told(array('tell' => true), $world);
	pg_assert_same(false, $matter['tell'], 'its yes is about what the end tells');
	pg_assert_same(1, \PgKeeperTellTest\S::$w['config']['keeper_tell_waits'], 'which says what waits too');

	list(, $matter) = site_keeper_tell_test_told(array('tell' => true), array('pages' => array(array('id' => -5, 'page_id' => 5))));
	pg_assert_same(false, $matter['tell'], 'a design it mended');

	list(, $matter) = site_keeper_tell_test_told(array('tell' => true), array('config' => array('keeper_told' => array(1, 2))) + $world);
	pg_assert_same(true, $matter['tell'], 'all of it was told before');
}

// While the second check reads, nothing goes out; then what became of the
// changes is told with the lines the run gave, once.
function test_site_keeper_tell_waits_for_the_second_check()
{
	$late = array('code' => 'order_late', 'type' => 'order', 'id' => 7);
	$applied = array(array('id' => 1, 'record_type' => 'page', 'record_id' => 5, 'action' => 'update', 'fields' => '[]', 'status' => 'applied', 'applied_by_kind' => 'user'));

	pg_assert_same(null, site_keeper_tell_test_told(array('tell' => true, 'saw' => array($late)), array('checks' => 12, 'changes' => $applied)));

	$job = array('id' => 1, 'config' => json_encode(\PgKeeperTellTest\S::$w['config']));
	list($key, $matter) = \PgKeeperTellTest\ws_keeper_checked_told($job, 1000);

	pg_assert_same(array('a', array(7), array('changed')), array($key, array_column($matter['saw'], 'id'), array_column($matter['did'], 'code')));
	pg_assert_same(array(), \PgKeeperTellTest\S::$w['config'], 'and not a second time');
	pg_assert_same(null, \PgKeeperTellTest\ws_keeper_checked_told(array('id' => 1, 'config' => '{}'), 1000));
}

// A box left empty is told by the record's kind and number, never its label.
function test_site_keeper_tell_names_the_record_whose_box_was_left()
{
	$log = json_encode(array('kind' => 'box_left', 'values' => array('record_id' => 5, 'box' => 'I wrote this'))) . "\n" . json_encode(array('kind' => 'decided', 'values' => array()));
	$change = array('id' => 1, 'record_type' => 'form', 'record_id' => 5, 'action' => 'update', 'fields' => '[]', 'status' => 'applied', 'applied_by_kind' => 'user');
	$did = site_keeper_tell_test_told(array('tell' => true), array('changes' => array($change), 'log' => $log))[1]['did'];

	pg_assert_same(array('code' => 'box_left', 'type' => 'form', 'id' => 5), end($did));
	pg_assert_same(2, count($did));
	pg_assert_same(array('Left a required box empty, as only a person ticks it: Form submission 5'),
		ws_keeper_report_sentences(array(array('code' => 'box_left', 'type' => 'form', 'id' => 5, 'count' => 1, 'about' => '')), ws_keeper_report_codes()['did'], array()));
}
