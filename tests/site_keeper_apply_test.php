<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the guard before a write of the Site keeper (includes/workspace/
 * site_keeper_apply.php): what stops a change, in which order, what a run
 * that read words from outside may still write, a record that moved, one a
 * person took over, a new record made twice, and that the write itself asks
 * once more.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_apply.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/content_rules.php');
require_once(__DIR__ . '/helpers/source_reader.php');

function site_keeper_apply_test_types()
{
	$kind = function ($tag, $actions, $fields, $more = array()) {
		return array('label' => ucfirst($tag), 'tag' => $tag, 'right' => '', 'actions' => $actions, 'fields' => $fields) + $more;
	};

	return array(
		'page'    => $kind('page', array('update', 'delete'), array('title' => array('text', 9, 'Title', 'page_title'))),
		'product' => $kind('product', array('update'), array('price' => array('money', 0, 'Price', 'price'), 'name' => array('text', 9, 'Name', 'name'))),
		'task'    => $kind('task', array('update', 'create', 'delete'), array('title' => array('text', 9, 'Title', 'title'))),
	);
}

function site_keeper_apply_test_change($type, $to, $action = 'update', $id = 5)
{
	$fields = array();

	foreach ($to as $name => $value) {
		$fields[] = array('name' => $name, 'from' => 'old', 'to' => $value);
	}

	return array('id' => 9, 'record_type' => $type, 'action' => $action, 'record_id' => $id, 'fields' => json_encode($fields));
}

/**
 * ws_keeper_apply_why() as it stands in the source, with the database
 * answered by $world: trial, level, status, run, outside, switch, open, made,
 * read, now, wrote, duty.
 */
function site_keeper_apply_test_why($change, $world = array())
{
	if (!function_exists('PgKeeperApplyTest\ws_keeper_apply_why')) {
		eval('namespace PgKeeperApplyTest; class S { public static $w; } ' . pg_test_function_source('ws_keeper_apply_why') . '
			function ws_site_keeper() { return array("id" => 1); }
			function ws_keeper_permission($keeper) { return array("trial_until" => S::$w["trial"]); }
			function ws_keeper_duty_of($keeper, $job) { return S::$w["duty"]; }
			function ws_assist_job($id) { return array("id" => 7, "run_id" => 3, "status" => S::$w["status"], "assistant" => "ai", "config" => json_encode(array("keeper_read" => S::$w["read"]))); }
			function db_value($sql) { return S::$w["run"]; }
			function db_items($sql) { return S::$w["wrote"]; }
			function e($text) { return $text; }
			function ws_assist_gate() { return S::$w["level"]; }
			function ws_change_types() { return \site_keeper_apply_test_types(); }
			function ws_outside_words_read($job) { return S::$w["outside"]; }
			function ws_assist_job_settings($job) { return array("outside_texts" => S::$w["switch"]); }
			function ws_keeper_record_open($change, $types) { return S::$w["open"]; }
			function ws_keeper_made_already($job, $change) { return S::$w["made"]; }
			function ws_keeper_record_marks($type, $id, $types) { return S::$w["now"]; }');
	}

	\PgKeeperApplyTest\S::$w = $world + array('trial' => 0, 'level' => 'apply', 'status' => 'running', 'run' => 'waiting', 'outside' => false, 'switch' => false, 'open' => false, 'made' => false,
		'duty' => array('key' => 'a'), 'wrote' => array(), 'now' => array('title' => 'm1', 'price' => 'm2'), 'read' => array('page:5' => array('title' => 'm1'), 'product:5' => array('price' => 'm2')));

	return \PgKeeperApplyTest\ws_keeper_apply_why(array('id' => 7, 'run_id' => 3), $change, 1000);
}

function test_site_keeper_apply_what_stops_a_change()
{
	$change = site_keeper_apply_test_change('page', array('title' => 'New'));

	pg_assert_same('', site_keeper_apply_test_why($change), 'allowed, read and unchanged: written');

	foreach (array(
		'stopped'    => array('duty' => null),
		'permission' => array('level' => 'read'),
		'proposes'   => array('level' => 'propose'),
		'trial'      => array('trial' => 1001),
		'words'      => array('outside' => true),
		'open'       => array('open' => true),
		'made'       => array('made' => true),
		'unread'     => array('read' => array()),
		'changed'    => array('now' => array('title' => 'm9')),
	) as $why => $world) {
		pg_assert_same($why, site_keeper_apply_test_why($change, $world), $why);
	}

	pg_assert_same('stopped', site_keeper_apply_test_why($change, array('status' => 'stopped')), 'the job was ended');
	pg_assert_same('stopped', site_keeper_apply_test_why($change, array('run' => 'cancelled')), 'the run was ended');
	pg_assert_same('', site_keeper_apply_test_why($change, array('trial' => 1000)), 'the trial week is over at its end');
	pg_assert_same('permission', site_keeper_apply_test_why($change, array('level' => 'off')));
	pg_assert_same('', site_keeper_apply_test_why($change, array('outside' => true, 'switch' => true)), 'a person turned the duty\'s switch on');
	pg_assert_same('changed', site_keeper_apply_test_why($change, array('now' => null)), 'the record is gone');
}

function test_site_keeper_apply_every_reason_has_its_words()
{
	preg_match_all('/return (?:[^;]*? \? )?\'([a-z]+)\'(?: : \'([a-z]*)\')?;/', pg_test_function_source('ws_keeper_apply_why') . pg_test_function_source('ws_keeper_record_moved'), $found);
	$codes = array_diff(array_unique(array_filter(array_merge($found[1], $found[2]))), array('proposes'));
	sort($codes);

	pg_assert_same(array('changed', 'made', 'open', 'permission', 'replaced', 'stopped', 'trial', 'unread', 'words'), $codes);

	foreach ($codes as $code) {
		pg_assert_true(ws_keeper_why_said($code) !== '', $code);
	}

	pg_assert_same('', ws_keeper_why_said('proposes'), 'a duty that only proposes needs no excuse');
}

function test_site_keeper_apply_after_words_from_outside()
{
	$types = site_keeper_apply_test_types();
	$waits = function ($change, $switch = false, $unseen = false) use ($types) {
		return ws_keeper_outside_waits($change, true, $switch, $unseen, $types);
	};

	pg_assert_same(true, $waits(site_keeper_apply_test_change('page', array('title' => 'x'))), 'a text');
	pg_assert_same(true, $waits(site_keeper_apply_test_change('product', array('price' => 1))), 'an amount');
	pg_assert_same(false, $waits(site_keeper_apply_test_change('task', array('title' => 'x'))), 'work inside the team');
	pg_assert_same(true, $waits(site_keeper_apply_test_change('task', array('title' => 'x'), 'delete')), 'but nothing that cannot be undone');
	pg_assert_same(false, $waits(site_keeper_apply_test_change('product', array('price' => 1)), true), 'the switch a person turned on');
	pg_assert_same(true, $waits(site_keeper_apply_test_change('product', array('price' => 1)), true, true), 'which reaches no assistant whose reads are not seen');
	pg_assert_same(false, ws_keeper_outside_waits(site_keeper_apply_test_change('page', array('title' => 'x')), false, false, false, $types), 'a run that read none');
}

// A new kind of change stands in one of the two lists here, by a decision;
// until then the guard holds it, as it knows the team's kinds alone.
function test_site_keeper_apply_every_kind_is_the_teams_or_met_outside()
{
	$met = array('product', 'product_new', 'stock', 'product_group', 'variant_set', 'offer', 'page', 'page_text', 'page_new', 'page_publish', 'form', 'record_new', 'form_new',
		'translation', 'record_translation', 'comment', 'redirect', 'file', 'calendar_event');
	$kinds = array();

	foreach (ws_assist_area_rows() as $row) {
		$kinds = array_merge($kinds, array_keys($row['kinds']));
	}

	pg_assert_same(array(), array_intersect($met, ws_keeper_team_kinds()), 'in one list alone');
	pg_assert_same(array(), array_values(array_diff($kinds, $met, ws_keeper_team_kinds())), 'a kind nobody placed');
	pg_assert_same(array(), array_values(array_diff(ws_keeper_team_kinds(), $kinds)), 'a kind of no area');

	foreach (array('order', 'contact', 'mail_reply', 'campaign', 'a_kind_to_come') as $type) {
		pg_assert_same(true, ws_keeper_outside_waits(site_keeper_apply_test_change($type, array('x' => 1)), true, false, false, site_keeper_apply_test_types()), $type);
	}
}

function test_site_keeper_apply_a_record_that_moved()
{
	$mark = 'ws_keeper_value_mark';
	$change = site_keeper_apply_test_change('product', array('price' => 500));
	$read = array('price' => $mark(100), 'name' => $mark('A'));

	pg_assert_same('', ws_keeper_record_moved($change, $read, $read));
	pg_assert_same('changed', ws_keeper_record_moved($change, $read, array('price' => $mark(200)) + $read));
	pg_assert_same('', ws_keeper_record_moved($change, $read, array('name' => $mark('B')) + $read), 'another field is not this change\'s');
	pg_assert_same('', ws_keeper_record_moved($change, $read, array('price' => $mark(500)) + $read), 'it holds the new value: the check of every proposal answers');
	pg_assert_same('unread', ws_keeper_record_moved($change, null, $read));
	pg_assert_same('changed', ws_keeper_record_moved(site_keeper_apply_test_change('product', array(), 'delete'), $read, array('name' => $mark('B')) + $read), 'a deletion looks at the whole record');
}

function test_site_keeper_apply_never_puts_back_what_a_person_replaced()
{
	$mark = 'ws_keeper_value_mark';
	$change = site_keeper_apply_test_change('page', array('title' => 'Keeper'));
	$wrote = function ($to, $marked = true) use ($mark) {
		return site_keeper_apply_test_change('page', array('title' => $to)) + array('snapshot' => $marked ? json_encode(array('keeper' => array('wrote' => array('title' => $mark($to))))) : null);
	};

	pg_assert_same(false, ws_keeper_replaced($change, array(), array('title' => $mark('Person'))), 'it never wrote here');
	pg_assert_same(true, ws_keeper_replaced($change, array($wrote('Keeper')), array('title' => $mark('Person'))));
	pg_assert_same(true, ws_keeper_replaced(site_keeper_apply_test_change('page', array('title' => 'Third')), array($wrote('Keeper')), array('title' => $mark('Person'))), 'nor writes another value over it');
	pg_assert_same(false, ws_keeper_replaced($change, array($wrote('First')), array('title' => $mark('First'))), 'its own value still stands');
	pg_assert_same(false, ws_keeper_replaced($change, array($wrote('Second'), $wrote('First')), array('title' => $mark('Second'))), 'the last write counts');
	pg_assert_same(false, ws_keeper_replaced($change, array($wrote('Taken', false), $wrote('First')), array('title' => $mark('Taken'))), 'a person applied its proposal: the field is open again');
	pg_assert_same('replaced', site_keeper_apply_test_why($change, array('read' => array('page:5' => array('title' => 'm1')), 'wrote' => array($wrote('Keeper')))));
}

function test_site_keeper_apply_makes_no_record_twice()
{
	$text = json_encode(array(array('name' => 'title', 'to' => 'Call'), array('name' => 'due_date', 'to' => null)));

	pg_assert_same(true, ws_keeper_same_new($text, json_encode(array(array('name' => 'due_date', 'to' => null), array('name' => 'title', 'to' => 'Call')))));
	pg_assert_same(false, ws_keeper_same_new($text, json_encode(array(array('name' => 'title', 'to' => 'Call')))));
}

function test_site_keeper_apply_the_write_asks_once_more()
{
	$apply = pg_test_function_source('ws_change_apply');
	$taken = strpos($apply, "SET status = 'applying'");
	$asked = strpos($apply, 'ws_keeper_write_refused($change)');
	$write = strpos($apply, 'ws_change_write($viewer');

	pg_assert_true(($taken !== false) && ($taken < $asked) && ($asked < $write), 'after the change was taken and before it is written');
	pg_assert_contains("(\$by_kind === 'assist') && pg_user_id_is_keeper(\$change['requested_by'])", $apply, 'a person\'s press is that person\'s');

	$own = pg_test_function_source('ws_assist_apply_at_once');

	pg_assert_true(strpos($own, 'ws_keeper_apply($job') < strpos($own, 'ws_change_apply($actor'), 'a job of the keeper has no other way to the write');
	pg_assert_contains("\$taken ? 'applying' : 'pending'", pg_test_function_source('ws_keeper_leave'), 'what another worker took is not given back');
	pg_assert_contains('ws_change_apply($actor', pg_test_function_source('ws_keeper_apply'), 'the write is the one of a person\'s press');
}
