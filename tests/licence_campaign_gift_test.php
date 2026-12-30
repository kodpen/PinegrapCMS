<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the licence's gem while a Pinegrap AI campaign runs: the gift and
 * the name on the licence row (license_check()), and the script that opens
 * the card once for a campaign the browser has not shown
 * (pg_licence_campaign_init(), backend.src.js).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// license_check() with a kept counter holding the campaigns (null: an older
// gateway's answer), in a process of its own (tests/helpers/license_check_run.php).
function licence_campaign_gift_test_run($campaigns, $change = array())
{
	if (!function_exists('exec') || (PHP_BINARY === '')) {
		return null;
	}

	$quota = array('enabled' => true, 'limit' => 5000, 'used' => 1, 'resets_at' => 0, 'checked' => 1);

	if ($campaigns !== null) {
		$quota['campaigns'] = $campaigns;
	}

	$state = array_merge(array('status' => 'success', 'error_code' => '', 'countdown' => 200, 'type' => 'enterprise',
		'sites_used' => 3, 'sites_total' => 5, 'source' => 'v1', 'ends' => 200, 'age' => 10, 'quota' => $quota), $change);
	$lines = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/license_check_run.php') . ' ABCD2345EFGH6789 '
		. escapeshellarg((string) json_encode($state)) . ' 2>&1', $lines);
	$parts = explode('@@RESULT@@', implode("\n", $lines), 2);

	pg_assert_same('', trim($parts[0]), 'no PHP message');

	return isset($parts[1]) ? json_decode($parts[1], true) : array('bar' => '', 'badge' => '', 'campaign' => null);
}

function licence_campaign_gift_test_campaign($id, $title)
{
	return array('id' => $id, 'multiplier' => 5, 'applies_to' => 'all', 'starts_on' => null, 'ends_on' => null,
		'title' => array('tr' => $title, 'en' => $title), 'terms' => array('tr' => '', 'en' => ''));
}

function test_licence_campaign_gift_on_the_row()
{
	$bad = 'A "big" <img src=x onerror=alert(1)> \'gift\'';
	$run = licence_campaign_gift_test_run(array(licence_campaign_gift_test_campaign('x"><b>', $bad), licence_campaign_gift_test_campaign(2, 'Other')));

	if ($run === null) {
		return;
	}

	pg_assert_contains('<i class="bi bi-gift"></i>', $run['bar'], 'the gift');
	pg_assert_same(false, strpos($run['bar'], 'bi-gem'), 'no gem');
	pg_assert_contains('title="' . h($bad . ' +1') . '"', $run['bar'], 'the title, escaped');
	pg_assert_contains('data-pg-campaigns="' . h(json_encode(array('x"><b>', '2'))) . '"', $run['bar'], 'the ids, escaped');
	pg_assert_same(false, strpos($run['bar'], '<img'), 'no tag of the name');
	pg_assert_same(false, strpos($run['bar'], '<b>'), 'no tag of the id');
	pg_assert_contains('<span class="pg-lic-meta">200 ', $run['bar'], 'the days stay');
	pg_assert_same(array('success', $bad . ' +1'), array($run['badge'], $run['campaign']['label']), 'the badge keeps its colour');
}

function test_licence_campaign_gift_only_with_a_campaign_and_a_valid_licence()
{
	$older = licence_campaign_gift_test_run(null);

	if ($older === null) {
		return;
	}

	$none = licence_campaign_gift_test_run(array());
	pg_assert_same($older['bar'], $none['bar'], 'no campaign and an older answer draw the same');
	pg_assert_contains('<i class="bi bi-gem"></i>', $older['bar'], 'the gem');
	pg_assert_same(false, strpos($older['bar'], 'data-pg-campaigns'), 'nothing for the script');
	pg_assert_same(array(null, null), array($older['campaign'], $none['campaign']), 'nothing for the badge');

	$campaigns = array(licence_campaign_gift_test_campaign(1, 'Gift'));

	foreach (array('expired' => array('ends' => -3, 'countdown' => 3), 'suspended' => array('status' => 'error', 'error_code' => 'suspended')) as $state => $change) {
		$run = licence_campaign_gift_test_run($campaigns, $change);
		pg_assert_same(null, $run['campaign'], $state . ': no campaign');
		pg_assert_same(false, strpos($run['bar'], 'bi-gift'), $state . ': no gift');
	}
}

// The script in Node, against a stand-in of the page.
function test_licence_campaign_gift_opens_the_card_once()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/backend.src.js');

	if (!pg_assert_same(1, preg_match('/^function pg_licence_campaign_init\(\) \{.*?^\}/ms', $source, $found), 'the function')) {
		return;
	}

	$node = function_exists('exec') ? trim((string) exec('command -v node 2>/dev/null')) : '';

	if ($node === '') {
		return;
	}

	$script = 'var path = "/", software_directory = "pinegrap";
var store = {}, refuse = false, opened;
var window = { software_user: 7, pgUI: {}, localStorage: {
	getItem: function (k) { if (refuse) { throw new Error("no"); } return (k in store) ? store[k] : null; },
	setItem: function (k, v) { if (refuse) { throw new Error("no"); } store[k] = v; } } };
' . $found[0] . '
function open(ids) {
	var show, attributes = { "aria-expanded": "false", "data-pg-campaigns": ids }, shown = false;
	var row = { getAttribute: function (n) { return attributes[n]; }, setAttribute: function (n, v) { attributes[n] = v; }, classList: { remove: function () {} } };
	var panel = { classList: { add: function (c) { shown = shown || (c === "show"); } } };
	global.document = { getElementById: function (id) { return (id === "pg_license_panel") ? panel : {}; }, querySelector: function () { return (ids === null) ? null : row; } };
	global.pgUI = { menu: { on: function (t, n, f) { show = f; } } };
	pg_licence_campaign_init();
	if (show) { show(); }
	return shown + "/" + attributes["aria-expanded"];
}
var out = [open(\'["1"]\'), open(\'["1"]\'), open(\'["1","2"]\'), open(\'["2"]\'), open(null), open("nonsense")];
window.software_user = 8;
out.push(open(\'["1"]\'));
store["pg.licence.campaigns:/pinegrap:8"] = "{broken";
out.push(open(\'["1"]\'), open(\'["1"]\'));
refuse = true;
out.push(open(\'["9"]\'));
console.log(out.join(" "));';
	$file = tempnam(sys_get_temp_dir(), 'pg_gift_');
	file_put_contents($file, $script);
	$lines = array();
	exec(escapeshellarg($node) . ' ' . escapeshellarg($file) . ' 2>&1', $lines);
	unlink($file);

	$yes = 'true/true';
	$no = 'false/false';
	pg_assert_same(implode(' ', array($yes, $no, $yes, $no, $no, $no, $yes, $yes, $no, $no)), implode("\n", $lines),
		'new, seen, one more, one ended, none, unreadable, another person, a broken store, then kept, storage refused');
}
