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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/outside_texts.php');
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
 * answered by $world: trial, level, unpaused (the level without the pause), status, run, outside, switch, open, made,
 * read, now, wrote, duty.
 */
function site_keeper_apply_test_why($change, $world = array())
{
	if (!function_exists('PgKeeperApplyTest\ws_keeper_apply_why')) {
		eval('namespace PgKeeperApplyTest; class S { public static $w; } ' . pg_test_function_source('ws_keeper_apply_why') . pg_test_function_source('ws_keeper_held_more') . '
			function ws_site_keeper() { return array("id" => 1, "assistant" => "model:4"); }
			function ws_site_keeper_assistant_refusal($key) { return S::$w["refused"]; }
			function ws_keeper_permission($keeper) { return array("trial_until" => S::$w["trial"]); }
			function ws_keeper_acts_alone($keeper) { return !S::$w["older"]; }
			function ws_keeper_gate_allows($duty) { return S::$w["allows"]; }
			function ws_keeper_duty_of($keeper, $job) { return S::$w["duty"]; }
			function ws_assist_job($id) { return array("id" => 7, "run_id" => 3, "status" => S::$w["status"], "assistant" => "ai", "config" => json_encode(array("keeper_read" => S::$w["read"]))); }
			function db_value($sql) { return S::$w["run"]; }
			function db_items($sql) { return S::$w["wrote"]; }
			function e($text) { return $text; }
			function ws_assist_gate($job) { return empty($job["as_unpaused"]) ? S::$w["level"] : (S::$w["unpaused"] ?: S::$w["level"]); }
			function ws_change_types() { return \site_keeper_apply_test_types(); }
			function ws_outside_words_read($job) { return S::$w["outside"]; }
			function ws_assist_job_settings($job) { return array("outside_texts" => S::$w["switch"]); }
			function ws_keeper_after_web_unheard($duty, $job, $change, $outside) { return S::$w["unheard"]; }
			function ws_keeper_after_web_holds($duty, $job, $change) { return S::$w["web"]; }
			function ws_keeper_record_open($change, $types) { return S::$w["open"]; }
			function ws_keeper_can_tell($type, $action) { return S::$w["told"]; }
			function ws_keeper_made_already($job, $change) { return S::$w["made"]; }
			function ws_keeper_held_why($job, $change, $types, $now) { return S::$w["held"]; }
			function ws_keeper_dismissed_holds($change) { return S::$w["no"]; }
			function ws_keeper_restore_waits($job, $change) { return S::$w["large"]; }
			function ws_keeper_record_marks($type, $id, $types) { return S::$w["now"]; }');
	}

	\PgKeeperApplyTest\S::$w = $world + array('unpaused' => '', 'older' => false, 'allows' => 'apply', 'refused' => '', 'trial' => 0, 'level' => 'apply', 'status' => 'running', 'run' => 'waiting', 'outside' => false, 'switch' => false, 'open' => false, 'made' => false, 'told' => true, 'large' => false, 'held' => '', 'unheard' => false, 'web' => false, 'no' => false,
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
		'dismissed'  => array('no' => true),
		'proposes'   => array('level' => 'propose'),
		'assistant'  => array('refused' => 'no test'),
		'trial'      => array('trial' => 1001),
		'words'      => array('outside' => true),
		'open'       => array('open' => true),
		'untold'     => array('told' => false, 'held' => 'second'),
		'made'       => array('made' => true),
		'large'      => array('large' => true, 'held' => 'second'),
		'unread'     => array('read' => array()),
		'changed'    => array('now' => array('title' => 'm9'), 'held' => 'second'),
		'second'     => array('held' => 'second'),
	) as $why => $world) {
		pg_assert_same($why, site_keeper_apply_test_why($change, $world), $why);
	}

	pg_assert_same('stopped', site_keeper_apply_test_why($change, array('status' => 'stopped')), 'the job was ended');
	pg_assert_same('stopped', site_keeper_apply_test_why($change, array('run' => 'cancelled')), 'the run was ended');
	pg_assert_same('', site_keeper_apply_test_why($change, array('trial' => 1000)), 'the trial week is over at its end');
	pg_assert_same(array(WS_SITE_KEEPER_ALONE ? 'yes' : 'proposes', 'proposes'), array(site_keeper_apply_test_why($change, array('level' => 'propose', 'older' => true)), site_keeper_apply_test_why($change, array('level' => 'propose', 'older' => true, 'allows' => 'propose'))), 'what an older permission allows waits for one yes, what it only proposes for a person each time');
	pg_assert_same('permission', site_keeper_apply_test_why($change, array('level' => 'off')));
	pg_assert_same('', site_keeper_apply_test_why($change, array('outside' => true, 'switch' => true)), 'a person turned the duty\'s switch on');
	pg_assert_same('changed', site_keeper_apply_test_why($change, array('now' => null)), 'the record is gone');
}

// The pause of a kind undone in two runs is named only where nothing else
// holds the change, and its question lets nothing through.
function test_site_keeper_apply_names_the_pause_and_not_the_permission()
{
	$change = site_keeper_apply_test_change('page', array('title' => 'New'));

	foreach (array('apply' => 'undone', 'propose' => 'undone', 'read' => 'permission', 'off' => 'permission') as $unpaused => $why) {
		pg_assert_same($why, site_keeper_apply_test_why($change, array('level' => 'read', 'unpaused' => $unpaused)), $unpaused);
	}

	pg_assert_same('', site_keeper_apply_test_why($change, array('unpaused' => 'apply')), 'a lesson deleted: written as before');
	pg_assert_same('stopped', site_keeper_apply_test_why($change, array('level' => 'read', 'unpaused' => 'apply', 'status' => 'stopped')));
	$said = ws_keeper_why_said('undone');
	pg_assert_contains('notebook', $said, 'the card names where it is ended');
	pg_assert_contains('this one waits for you', $said, 'deleting a lesson writes no waiting change');

	// ws_keeper_leave() cuts what the card says at 250 characters.
	pg_assert_true(mb_substr($said, 0, 250) === $said, 'en');

	foreach (array('tr', 'de', 'es', 'fr') as $language) {
		$texts = json_decode((string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/local/' . $language . '/p.json'), true);
		$text = (string) ($texts[$said] ?? '');
		pg_assert_true(($text !== '') && (mb_strlen($text) <= 250), $language);
	}

	$asks = array();

	foreach (glob(PG_FUNCTIONS_DIR . '/includes/workspace/*.php') as $file) {
		if (strpos((string) file_get_contents($file), "'as_unpaused' =>") !== false) {
			$asks[] = basename($file);
		}
	}

	pg_assert_same(array('site_keeper_apply.php'), $asks);
	pg_assert_same(1, substr_count(pg_test_function_source('ws_keeper_apply_why'), "'as_unpaused'"), 'asked for the reason alone');
}

// The right to publish after reading the web passes the words from outside,
// and nothing else of the guard.
function test_site_keeper_apply_the_right_after_the_web_passes_the_words_alone()
{
	$change = site_keeper_apply_test_change('page', array('title' => 'New'));
	$web = array('outside' => true, 'web' => true);
	pg_assert_same('', site_keeper_apply_test_why($change, $web));

	foreach (array('address' => array('unheard' => true), 'trial' => array('trial' => 1001), 'permission' => array('level' => 'read'), 'open' => array('open' => true), 'made' => array('made' => true), 'changed' => array('now' => array('title' => 'm9')), 'day' => array('held' => 'day'), 'second' => array('held' => 'second'), 'quiet' => array('held' => 'quiet')) as $why => $world) {
		pg_assert_same($why, site_keeper_apply_test_why($change, $world + $web), $why);
	}

	pg_assert_contains("=== 'day'", pg_test_function_source('ws_keeper_held_more'), 'the day\'s count is asked of every publication');
}

function test_site_keeper_apply_every_reason_has_its_words()
{
	preg_match_all('/(?:\\? |return |: )\'([a-z]+)\'/', pg_test_function_source('ws_keeper_apply_why') . pg_test_function_source('ws_keeper_record_moved') . pg_test_function_source('ws_keeper_held_more') . pg_test_function_source('ws_keeper_own_held') . pg_test_function_source('ws_keeper_before_held') . pg_test_function_source('ws_keeper_held_why') . pg_test_function_source('ws_keeper_facts_why'), $found);
	$codes = array_diff(array_unique($found[1]), array('proposes', 'publish', 'second_waits', 'agent', 'apart', 'sources', 'drawn')); // the last four: site_keeper_second_facts_test.php, site_keeper_second_test.php
	sort($codes);

	pg_assert_same(array('address', 'assistant', 'broken', 'changed', 'day', 'dismissed', 'embed', 'large', 'links', 'made', 'mailed', 'open', 'own', 'permission', 'quiet', 'repeated', 'replaced', 'research', 'second', 'service', 'stopped', 'trial', 'twin', 'unchecked', 'undone', 'unread', 'unseen', 'untold', 'words', 'yes'), $codes);

	foreach ($codes as $code) {
		pg_assert_true(ws_keeper_why_said($code) !== '', $code);
	}

	pg_assert_same('', ws_keeper_why_said('proposes'), 'a duty that only proposes needs no excuse');
}

function test_site_keeper_apply_after_words_from_outside()
{
	$types = site_keeper_apply_test_types();
	$waits = function ($change, $switch = false, $unseen = false) use ($types) {
		return ws_keeper_outside_waits(null, $change, true, $switch, $unseen, $types);
	};

	pg_assert_same(true, $waits(site_keeper_apply_test_change('page', array('title' => 'x'))), 'a text');
	pg_assert_same(true, $waits(site_keeper_apply_test_change('product', array('price' => 1))), 'an amount');
	pg_assert_same(false, $waits(site_keeper_apply_test_change('note', array('title' => 'x'), 'create')), 'work inside the team');
	pg_assert_same(true, $waits(site_keeper_apply_test_change('note', array('title' => 'x'), 'delete')), 'but nothing that cannot be undone');
	pg_assert_same(false, $waits(site_keeper_apply_test_change('product', array('price' => 1)), true), 'the switch a person turned on');
	pg_assert_same(true, $waits(site_keeper_apply_test_change('product', array('price' => 1)), true, true), 'which reaches no assistant whose reads are not seen');
	pg_assert_same(false, ws_keeper_outside_waits(null, site_keeper_apply_test_change('page', array('title' => 'x')), false, false, false, $types), 'a run that read none');
}

// The one list of the kinds (outside_texts.php) says which of them only the
// team meets; a kind nobody placed waits.
function test_site_keeper_apply_every_kind_has_one_answer()
{
	$kinds = ws_outside_texts_kinds();

	foreach ($kinds['team'] as $type) {
		pg_assert_true(isset($kinds['goes'][$type]) && !isset($kinds['waits'][$type]), $type . ' of the team stands in goes');
	}

	foreach ($kinds['room'] as $type) {
		pg_assert_same(false, in_array($type, $kinds['team'], true), $type . ' stands in one of the two');
	}

	$answers = array();

	foreach (ws_assist_area_rows() as $row) {
		foreach (array_keys($row['kinds']) as $type) {
			// The two of a room are asked for their task, which takes a database.
			if (!in_array($type, $kinds['room'], true)) {
				$answers[ws_keeper_outside_why(site_keeper_apply_test_change($type, array('a_text' => 'x')))][] = $type;
			}
		}
	}

	sort($answers['']);
	$team = $kinds['team'];
	sort($team);
	pg_assert_same($team, $answers[''], 'only the team\'s own go on');
	pg_assert_same(array('', 'list', 'met'), array_values(array_intersect(array('', 'list', 'tier3', 'met'), array_keys($answers))));
	pg_assert_same(true, in_array('redirect', $answers['met'], true), 'a redirect writes no text and moves a visitor');
	pg_assert_same('met', ws_keeper_outside_why(site_keeper_apply_test_change('comment', array('published' => false))), 'a comment hidden');
	pg_assert_same('list', ws_keeper_outside_why(site_keeper_apply_test_change('comment', array('published' => true))), 'a comment shown');
	pg_assert_same('tier3', ws_keeper_outside_why(site_keeper_apply_test_change('product', array('price' => 5))));
	pg_assert_same('tier3', ws_keeper_outside_why(site_keeper_apply_test_change('note', array(), 'delete')));

	foreach (array('order', 'contact', 'mail_reply', 'campaign', 'a_kind_to_come') as $type) {
		pg_assert_true(ws_keeper_outside_why(site_keeper_apply_test_change($type, array('x' => 1)), site_keeper_apply_test_types()) !== '', $type);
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
