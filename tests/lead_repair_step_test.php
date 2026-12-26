<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the 2026.11.0 data step that writes the lead and customer rows
 * of the contacts passed over (upgrade_2026_11_0_lead_repair(), 11.0.336):
 * its place and its end are kept in the database, so the passes come to an
 * end and a restored database starts anew. The step runs in PHP processes of
 * its own on contacts kept in memory; which act counts is tested in
 * lead_touch_test.php.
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
 * One pass of the step. A site is contacts (id => 'form', the act that makes
 * it a lead, or '' for one without an act), rows (the ids with their lead
 * row) and texts (config_text).
 *
 * @param array  $site
 * @param int    $seconds what judging one batch of contacts takes; the budget is 30
 * @param string $busy    a contact another request holds
 * @return array|null site, paused, read (whether forms were read); null when
 *                    PHP cannot be started again
 */
function lead_repair_step_test_pass(array $site, $seconds = 0, $busy = '')
{
	return pg_test_php_run('
define("INSTALL_OR_UPDATE", true);
define("PG_LEAD_JOURNEY_LEAD", 3);
define("PG_LEAD_JOURNEY_CUSTOMER", 4);
$site = ' . var_export($site, true) . ';
$busy = ' . var_export($busy, true) . ';
$clock = 0;
$read = 0;
class Paused extends Exception {}
function lang($text) { return is_array($text) ? $text["string"] : $text; }
function install_pass_seconds() { global $clock; return $clock; }
function install_slice_spent($since) { global $clock; return $clock >= 30; }
function install_pause($text, $wait = 0) { throw new Paused($text); }
function install_note($text) {}
function install_ran($text) {}
function install_skipped($text) {}
function install_table_exists($table) { return true; }
function install_place($name) { global $site; return isset($site["texts"][$name]) ? $site["texts"][$name] : ""; }
function install_place_keep($name, $value) { global $site; $site["texts"][$name] = $value; }
function db_value($sql) { return 20001; }
function pg_lead_repair_wanted($after, $limit) {
	global $site;
	$ids = array_slice(array_filter(array_keys($site["contacts"]), function ($id) use ($after) { return $id > $after; }), 0, $limit);
	$wanted = array();
	foreach ($ids as $id) { if (!in_array($id, $site["rows"], true)) { $wanted[$id] = array(3 => true); } }
	return array("last" => $ids ? max($ids) : 0, "wanted" => $wanted);
}
function pg_lead_repair_slice($act, $from, $to) {
	global $site, $read;
	$read++;
	$rows = array();
	if (($act === "form") && ($from === 0)) {
		foreach ($site["contacts"] as $id => $has) { if ($has === "form") { $rows[] = array("act" => "form", "id" => $id, "contact_id" => $id, "at" => 500); } }
	}
	return $rows;
}
function pg_lead_repair_first($kind, $rows) { return $rows[0]; }
function pg_lead_repair_rows($ids) { global $clock; $clock += ' . (int) $seconds . '; return array(); }
function pg_lead_repair_contact($id, $kinds, $records) {
	global $site, $busy;
	if ((string) $id === $busy) { return array(3 => "busy"); }
	if (!$records) { return array(3 => "no_act"); }
	$site["rows"][] = $id;
	return array(3 => "mark");
}
require $pg_dir . "/includes/migrations/2026.11.0.php";
$paused = false;
try { upgrade_2026_11_0_lead_repair(); } catch (Paused $e) { $paused = true; }
echo json_encode(array("site" => $site, "paused" => $paused, "read" => $read > 0));');
}

// 700 contacts, four batches; every seventh has no act and never gets a row.
function lead_repair_step_test_site()
{
	$contacts = array();

	for ($id = 1; $id <= 700; $id++) {
		$contacts[$id] = ($id % 7) ? 'form' : '';
	}

	return array('contacts' => $contacts, 'rows' => array(), 'texts' => array());
}

function test_lead_repair_step_ends_and_reads_nothing_again()
{
	$run = lead_repair_step_test_pass(lead_repair_step_test_site(), 20);

	if ($run === null) {
		return;
	}

	pg_assert_true(isset($run['paused']), 'the step runs: ' . json_encode(isset($run['error']) ? $run['error'] : ''));
	pg_assert_same(true, $run['paused'], 'two batches use the budget up');

	$run = lead_repair_step_test_pass($run['site'], 20);
	pg_assert_same(false, $run['paused'], 'the next pass goes on after them and ends');
	pg_assert_same(600, count($run['site']['rows']), 'every contact with an act has its row');
	pg_assert_same(600, count(array_unique($run['site']['rows'])), 'once');

	$run = lead_repair_step_test_pass($run['site'], 40);
	pg_assert_same(array(false, false), array($run['paused'], $run['read']), 'the pass of a later step reads neither forms nor orders');
}

// A pass pauses, the dump comes back, and the upgrade starts again at once.
function test_lead_repair_step_leaves_no_contact_out_of_a_restored_database()
{
	$run = lead_repair_step_test_pass(lead_repair_step_test_site(), 20);

	if ($run === null) {
		return;
	}

	pg_assert_same(true, $run['paused'], 'the first run pauses');

	$run = lead_repair_step_test_pass(lead_repair_step_test_site());
	pg_assert_same(600, count($run['site']['rows']), 'every contact of the restored database');
}

function test_lead_repair_step_is_not_done_while_a_contact_is_held()
{
	// Held in the first pass; the step ends in the second.
	$run = lead_repair_step_test_pass(lead_repair_step_test_site(), 20, '5');

	if ($run === null) {
		return;
	}

	$run = lead_repair_step_test_pass($run['site'], 0, '5');
	pg_assert_same(599, count($run['site']['rows']), 'one contact is held by another request');

	$run = lead_repair_step_test_pass($run['site']);
	pg_assert_same(600, count($run['site']['rows']), 'the next run writes its row');
}

// A place in a file outlives a restored dump.
function test_lead_repair_step_and_the_block_rules_keep_no_file()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/migrations/2026.11.0.php')
		. (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/designer_block_rule_fixes.php');

	pg_assert_false(strpos($source, 'data/temp/upgrade_') !== false, 'no place in data/temp');
}
