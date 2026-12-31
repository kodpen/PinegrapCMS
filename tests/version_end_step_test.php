<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the last step of 2026.11.0: no other step stands behind it, it
 * asks once for a new search index and once for new pages in the page cache,
 * it writes its notes also where the two functions are not loaded, a second
 * run does the same again, and only a shop with Stripe or PayPal set up reads
 * about its webhook. The step runs in a PHP process of its own.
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

function version_end_test_source()
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/migrations/2026.11.0.php');
}

function test_version_end_step_is_called_last()
{
	pg_assert_same(1, preg_match('/^function upgrade_to_2026_11_0\(\) \{\n(.*?)^\}/ms', version_end_test_source(), $body));
	preg_match_all('/^\t(upgrade_2026_11_0_\w+)\(\);/m', $body[1], $calls);

	pg_assert_same('upgrade_2026_11_0_version_end', end($calls[1]), 'a new step goes in front of the last one');
	pg_assert_same(1, count(array_keys($calls[1], 'upgrade_2026_11_0_version_end', true)), 'called once');
	pg_assert_true(in_array('upgrade_2026_11_0_page_cache_generation', $calls[1], true), 'the page cache number is there before');
}

function test_version_end_step_writes_notes_and_asks_once_each_run()
{
	$run = pg_test_php_run('
define("INSTALL_OR_UPDATE", true);
$said = array("notes" => array(), "index" => 0, "pages" => 0);
function lang($text) { return is_array($text) ? $text["string"] : $text; }
$connect = false;
$services = array();
function install_table_exists($table) { return ($table === "connect_apps") && $GLOBALS["connect"]; }
function db_values($sql) { return $GLOBALS["services"]; }
$type = "Authorize & Capture";
function db_value($sql) { return $GLOBALS["type"]; }
function install_note($text) { $GLOBALS["said"]["notes"][] = $text; }
require $pg_dir . "/includes/migrations/2026.11.0.php";
upgrade_2026_11_0_version_end();
$bare = count($said["notes"]);
eval(\'function pg_search_index_rebuild_soon() { $GLOBALS["said"]["index"]++; return true; }
function pg_page_cache_bump() { $GLOBALS["said"]["pages"]++; return true; }\');
$out = array("bare" => $bare);
foreach (array("first", "second") as $pass) {
	$said = array("notes" => array(), "index" => 0, "pages" => 0);
	upgrade_2026_11_0_version_end();
	$out[$pass] = array(count($said["notes"]), count(array_unique($said["notes"])), $said["index"], $said["pages"]);
}
$connect = true;
foreach (array("none" => array(), "stripe" => array("payment_stripe"), "both" => array("payment_stripe", "payment_paypal")) as $case => $services) {
	$said = array("notes" => array(), "index" => 0, "pages" => 0);
	upgrade_2026_11_0_version_end();
	$out[$case] = array(count($said["notes"]) - $bare, count(preg_grep("/^Stripe: /", $said["notes"])), count(preg_grep("/^PayPal: /", $said["notes"])));
}
$type = "Authorize";
foreach (array("held" => array("payment_stripe"), "held_paypal" => array("payment_paypal")) as $case => $services) {
	$said = array("notes" => array(), "index" => 0, "pages" => 0);
	upgrade_2026_11_0_version_end();
	$out[$case] = array(count($said["notes"]) - $bare, count(preg_grep("/^Stripe: .*payment_intent\\.amount_capturable_updated/", $said["notes"])));
}
echo json_encode($out);');

	if ($run === null) {
		return;
	}

	pg_assert_true($run['bare'] > 0, 'the notes come without the two functions');
	pg_assert_same(array($run['bare'], $run['bare'], 1, 1), $run['first']);
	pg_assert_same($run['first'], $run['second']);
	pg_assert_same(array(0, 0, 0), $run['none'], 'no payment service, no word about its webhook');
	pg_assert_same(array(1, 1, 0), $run['stripe']);
	pg_assert_same(array(2, 1, 1), $run['both']);
	pg_assert_same(array(2, 1), $run['held'], 'a shop that authorizes and captures later is told of the event of a held payment');
	pg_assert_same(array(1, 0), $run['held_paypal']);
}
