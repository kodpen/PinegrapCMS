<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a person's "Dismiss" means to the Site keeper
 * (includes/workspace/site_keeper_dismissed.php): one lesson, no pause, the
 * field only proposed until a person applies one, and the value turned down
 * not proposed again.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/site_keeper_notebook_test.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_dismissed.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_twins.php');
require_once(__DIR__ . '/helpers/source_reader.php');

function site_keeper_dismissed_test_row($status, $to, $job = 1, $action = 'update')
{
	$fields = array();

	foreach ($to as $name => $value) {
		$fields[] = array('name' => $name, 'from' => 'old', 'to' => $value);
	}

	return array('record_type' => 'page', 'action' => $action, 'record_id' => 5, 'status' => $status, 'fields' => json_encode($fields), 'assist_job_id' => $job);
}

function test_site_keeper_dismissed_a_person_who_applies_frees_the_field()
{
	$stand = array('1:page.update' => true, '2:page.update' => true, '1:page.delete' => true);
	$no = site_keeper_dismissed_test_row('dismissed', array('title' => 'A', 'text' => 'T'));
	$yes = site_keeper_dismissed_test_row('applied', array('title' => 'B'));

	pg_assert_same(array('title' => array('A'), 'text' => array('T')), ws_keeper_dismissed_of('update', array($no), $stand));
	pg_assert_same(array('text' => array('T')), ws_keeper_dismissed_of('update', array($yes, $no), $stand), 'the title alone was applied');
	pg_assert_same(array('title' => array('A'), 'text' => array('T')), ws_keeper_dismissed_of('update', array($no, $yes), $stand), 'the newest word counts');
	pg_assert_same(array('title' => array('C', 'A'), 'text' => array('T')), ws_keeper_dismissed_of('update', array(site_keeper_dismissed_test_row('dismissed', array('title' => 'C'), 2), $no), $stand));
	pg_assert_same(array(), ws_keeper_dismissed_of('update', array($no), array()), 'an administrator deleted the line');
	pg_assert_same(array(), ws_keeper_dismissed_of('delete', array($no), $stand));
	pg_assert_same(array('' => array('')), ws_keeper_dismissed_of('delete', array(site_keeper_dismissed_test_row('dismissed', array('title' => 'x'), 1, 'delete')), $stand));
}

function test_site_keeper_dismissed_the_value_turned_down_is_left_out()
{
	$refused = array('title' => array('A'), 'sizes' => array('["s","m"]'));
	$names = function ($to) use ($refused) {
		return array_column(ws_keeper_dismissed_left(site_keeper_dismissed_test_row('', $to), $refused), 'name');
	};

	pg_assert_same(array('text'), $names(array('title' => ' A ', 'text' => 'T')));
	pg_assert_same(array('title'), $names(array('title' => 'B')), 'another value may be proposed');
	pg_assert_same(array(), $names(array('title' => 'A', 'sizes' => array('s', 'm'))));
	pg_assert_same(array(), ws_keeper_dismissed_left(site_keeper_dismissed_test_row('', array('title' => 'x'), 1, 'delete'), array('' => array(''))));
}

// A month of it over the real rows: turned down, left unanswered, deleted
// line, applied by a person.
function test_site_keeper_dismissed_holds_until_a_person_lets_it_go()
{
	$out = site_keeper_notebook_run('
		eval(preg_replace("/^\\s*require_once\\(.*$/m", "", substr((string) file_get_contents($pg_dir . "/includes/workspace/site_keeper_dismissed.php"), 5)));
		require_once($pg_dir . "/../tests/helpers/function_text.php");
		eval(pg_test_function_text("includes/workspace/site_keeper_apply.php", "ws_keeper_same_new"));
		foreach (array("fields TEXT", "requested_by INTEGER", "decided_by INTEGER", "decided_at INTEGER") as $column) { $pdo->exec("ALTER TABLE ws_ai_changes ADD COLUMN " . $column); }
		$put = function ($id, $job, $status, $by, $title, $record = 3, $action = "update", $type = "page") use ($pdo) {
			$pdo->prepare("INSERT INTO ws_ai_changes (id, record_type, action, record_id, assist_job_id, status, fields, requested_by, decided_by, decided_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)")
				->execute(array($id, $type, $action, $record, $job, $status, json_encode(array(array("name" => "title", "from" => "", "to" => $title))), PG_SITE_KEEPER_ID, $by, 2000 + $id)); };
		$row = function ($title, $record = 3, $action = "update", $type = "page") { $kept = ws_keeper_dismissed_row(array("type" => $type, "action" => $action, "record_id" => $record, "fields" => array(array("name" => "title", "from" => "", "to" => $title)))); return $kept ? count($kept["fields"]) : 0; };
		$holds = function ($record = 3) { return ws_keeper_dismissed_holds(array("record_type" => "page", "action" => "update", "record_id" => $record, "fields" => json_encode(array(array("name" => "title", "to" => "Z"))))); };
		$one = job("blog"); $two = job("blog"); $three = job("blog");
		$put(41, $one, "dismissed", 0, "A"); ws_keeper_dismissed_told(0, array(41), 2000); ws_keeper_dismissed_told((int) $admin["id"], array(41), 2000);
		$out["unanswered"] = array(count(page("blog")), $holds(), $row("A"));
		$put(42, $one, "dismissed", (int) $admin["id"], "A"); $put(43, $one, "dismissed", (int) $admin["id"], "A", 4); $put(44, $two, "dismissed", (int) $admin["id"], "New", 0, "create");
		ws_keeper_dismissed_told((int) $admin["id"], array(42, 43), 2000); ws_keeper_dismissed_told((int) $admin["id"], array(44), 2000);
		$out["lines"] = page("blog"); $out["held"] = array($holds(), $holds(4), $holds(5), $row("A"), $row("B"), $row("New", 0, "create"), $row("Other", 0, "create"));
		$put(45, $three, "dismissed", (int) $admin["id"], "C"); ws_keeper_dismissed_told((int) $admin["id"], array(45), 2000);
		$out["paused"] = ws_keeper_paused("blog", "page", "update"); $out["run"] = array(count(page("blog")), $row("C"));
		$put(46, $three, "applied", (int) $admin["id"], "D"); $out["applied"] = array($holds(), $row("A"), $holds(4));
		foreach (ws_keeper_lines(ws_site_keeper(), "blog") as $line) { ws_keeper_notebook_delete($admin, $line["id"]); } $out["deleted"] = array($holds(4), $row("A", 4), $row("New", 0, "create"));');

	if ($out === null) {
		return;
	}

	pg_assert_same(array(0, false, 1), $out['unanswered'], 'a card nobody answered is no "no"');
	pg_assert_same(array('Turned down by a person before: Page · Update', 'Turned down by a person before: Page · Create'), $out['lines'], 'one line a run and kind of change');
	pg_assert_same(array(true, true, false, 0, 1, 0, 1), $out['held']);
	pg_assert_same(false, $out['paused'], 'turned down in two runs pauses nothing');
	pg_assert_same(array(3, 0), $out['run']);
	pg_assert_same(array(false, 1, true), $out['applied']);
	pg_assert_same(array(false, 1, 1), $out['deleted']);
}

// An article a person turned down holds its subject, not its words alone.
function test_site_keeper_dismissed_the_subject_of_an_article_holds()
{
	eval('namespace PgKeeperDismissedTest; class S { public static $log = array(); } ' . preg_replace('/^\s*require_once\(.*$/m', '', pg_test_function_source('ws_keeper_dismissed_twin_refused')) . '
		function ws_keeper_dismissed_new($types) { return array(array("id" => 3, "fields" => json_encode(array("title" => "How to begin a compost heap", "text" => "")))); }
		function ws_keeper_article_words($home, $values) { return array("title" => $values["title"] ?? "", "text" => ""); }
		function ws_keeper_change_words($change) { return json_decode($change["fields"], true); }
		function ws_assist_log($job, $kind, $values) { S::$log[] = $values; }');
	$ask = function ($title) {
		return \PgKeeperDismissedTest\ws_keeper_dismissed_twin_refused(array('id' => 4), 'propose_record', array('type' => 'record_new', 'form' => 12, 'answers' => array('title' => $title)));
	};

	$told = $ask('Begin a compost heap');
	pg_assert_contains('a person turned down', $told);
	pg_assert_same(false, strpos($told, 'compost'), 'never the words turned down');
	pg_assert_same(array(array('why' => 'dismissed_twin', 'what' => '')), \PgKeeperDismissedTest\S::$log);
	pg_assert_same('', $ask('Orchids in winter'));
}

// Each way a person sets a proposal aside reaches it, and the run asks it.
function test_site_keeper_dismissed_is_reached()
{
	$files = array('changes.php' => 'ws_keeper_dismissed_told(', 'assist_deciders.php' => 'ws_keeper_dismissed_told(', 'site_keeper_waiting.php' => 'ws_keeper_dismissed_row(', 'site_keeper_apply.php' => 'ws_keeper_dismissed_holds(',
		'site_keeper_gate.php' => 'ws_keeper_dismissed_twin_refused(');

	foreach ($files as $file => $call) {
		$text = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/' . $file);
		pg_assert_contains('site_keeper_dismissed.php', $text, $file);
		pg_assert_contains($call, $text, $file);
	}
}
