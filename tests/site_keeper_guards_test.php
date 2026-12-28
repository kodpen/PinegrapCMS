<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what the Site keeper leaves alone whatever its permission says
 * (includes/workspace/site_keeper_guards.php): the "Do not touch" lines and
 * the person who takes one off, a page waiting for an approval, a locked
 * layer, an update under way, and a duty whose tool an update changed.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_gate.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_guards.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_plan_difference.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_legal.php');
require_once(__DIR__ . '/helpers/php_run.php');

// Each line holds what stands behind it and nothing else, and one taken off
// opens that line alone. The software's own catalogue names the fields.
function test_site_keeper_guards_each_line_holds_its_own()
{
	$types = ws_change_types();
	$behind = function ($type, $fields, $page = array(), $off = array(), $area = '', $action = 'update') use ($types) {
		return ws_keeper_touch_of($type, $action, $fields, $area, $page, $off, $types);
	};
	$legal = array('legal' => true, 'checkout' => false, 'home' => false);
	$checkout = array('legal' => false, 'checkout' => true, 'home' => false);
	$home = array('legal' => false, 'checkout' => false, 'home' => true);

	foreach (array('price', 'taxable', 'tax_rate', 'vat_exemption_code') as $field) {
		pg_assert_same(array('prices', ''), array($behind('product', array('title', $field)), $behind('product', array('title', $field), array(), array('prices'))), $field);
	}

	pg_assert_same('prices', $behind('product_new', array('price'), array(), array(), '', 'create'));
	pg_assert_same('prices', $behind('offer', array('enabled')), 'an offer is a discount as a whole');
	pg_assert_same(array('', ''), array($behind('product', array('title')), $behind('page', array('title'))));

	foreach (array('page', 'page_text', 'translation', 'page_publish') as $type) {
		pg_assert_same(array('legal', 'checkout', ''), array($behind($type, array('title'), $legal), $behind($type, array('title'), $checkout), $behind($type, array('title'), $home)), $type);
	}

	pg_assert_same(array('home', 'legal'), array($behind('page', array(), $home, array(), 'page_design', 'design'), $behind('page', array(), $legal, array(), 'page_design', 'design')), 'the home page\'s design, not its texts');
	pg_assert_same(array('', 'checkout'), array($behind('page', array('title'), $legal, array('legal')), $behind('page', array('title'), $checkout, array('legal'))), 'one line off leaves the others');
}

// No money field and no tax field of any record slips past the line.
function test_site_keeper_guards_know_every_price_of_the_catalogue()
{
	$missed = array();

	foreach (ws_change_types() as $type => $kind) {
		foreach ((array) ($kind['fields'] ?? array()) + (array) ($kind['create'] ?? array()) as $field => $spec) {
			$says = in_array((string) ($spec[0] ?? ''), array('money', 'market_prices', 'price_rules'), true) || preg_match('/^(tax(able|_rate|_class)|vat_)/', (string) $field);

			if ($says && !ws_keeper_touch_prices($type, array($field), ws_change_types())) {
				$missed[] = $type . '.' . $field;
			}
		}
	}

	pg_assert_same(array(), $missed);
}

/**
 * The page's facts and the approval, read by the real functions from tables
 * in SQLite.
 */
function test_site_keeper_guards_know_a_page_by_what_it_is_now()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$out = pg_test_php_run('define("PG_TEST_RUNNER", 1); define("PG_FUNCTIONS_DIR", $pg_dir); require $pg_dir . "/../tests/helpers/sqlite.php"; require $pg_dir . "/../tests/helpers/function_text.php";' . "\n" . <<<'PHP'
define('COOKIE_CONSENT_POLICY_URL', 'https://shop.example/our%20biscuits'); define('ECOMMERCE_KVKK_PAGE_ID', 5);
$pdo = pg_test_sqlite();
$pdo->exec("CREATE TABLE page (page_id INTEGER, page_name TEXT, page_type TEXT, page_home TEXT)");
foreach (array('express_order', 'order_preview', 'affiliate_sign_up_form', 'shopping_cart', 'shipping_address_and_arrival', 'shipping_method', 'billing_information') as $table) { $pdo->exec("CREATE TABLE {$table}_pages (page_id INTEGER, terms_page_id INTEGER DEFAULT 0)"); }
$pdo->exec("CREATE TABLE ws_approvals (id INTEGER, record_type TEXT, record_id INTEGER, closed_at INTEGER)");
function e($text) { return str_replace("'", "''", (string) $text); }
function lang($text) { return $text; }
function pg_schema_has() { return true; }
function db_item($sql) { return $GLOBALS['pdo']->query($sql)->fetch(PDO::FETCH_ASSOC) ?: ''; }
function db_value($sql) { return $GLOBALS['pdo']->query($sql)->fetchColumn(); }
require $pg_dir . '/includes/workspace/site_keeper_guards.php';
$pages = array(1 => array('home', 'standard', 'yes'), 2 => array('privacy-policy', 'standard', ''), 3 => array('gizlilik-politikasi', 'standard', ''), 4 => array('our-words', 'standard', ''), 5 => array('data', 'standard', ''),
	6 => array('Our Biscuits', 'standard', ''), 7 => array('pay', 'express order', ''), 8 => array('basket', 'standard', ''), 9 => array('about-us', 'standard', ''), 10 => array('iade-kosullari', 'standard', ''));
foreach ($pages as $id => $page) { $pdo->prepare("INSERT INTO page VALUES (?, ?, ?, ?)")->execute(array_merge(array($id), $page)); }
$pdo->exec("INSERT INTO express_order_pages VALUES (7, 4)"); $pdo->exec("INSERT INTO shopping_cart_pages VALUES (8, 0)");
$pdo->exec("INSERT INTO ws_approvals VALUES (1, 'page', 9, 0), (2, 'page', 2, 50)");
foreach (array_merge(array_keys($pages), array(0, 99)) as $id) { $out['facts'][$id] = implode(' ', array_keys(array_filter(ws_keeper_page_facts($id)))); }
$out['held'] = array(ws_keeper_held_for_approval('page', 9), ws_keeper_held_for_approval('page', 2), ws_keeper_held_for_approval('product', 9), ws_keeper_held_for_approval('page', 0));
echo json_encode($out);
PHP
	);

	if ($out === null) {
		return;
	}

	pg_assert_false(isset($out['error']), substr((string) ($out['error'] ?? ''), 0, 900));
	pg_assert_same(array(1 => 'home', 2 => 'legal', 3 => 'legal', 4 => 'legal', 5 => 'legal', 6 => 'legal', 7 => 'checkout', 8 => 'checkout', 9 => '', 10 => 'legal', 0 => '', 99 => ''), $out['facts']);
	pg_assert_same(array(true, false, false, false), $out['held'], 'an open approval alone');
}

// No plan takes a line off, a person does, for the words they read; and it
// is put back like any other right.
function test_site_keeper_guards_a_person_takes_a_line_off()
{
	$duty = array('key' => 'a', 'text' => 'Follow the prices', 'name' => 'Prices', 'can' => true, 'areas' => array('products' => 'apply'), 'wakes' => array(array('type' => 'at', 'repeat' => 'daily')));
	$plan = function ($more = array()) use ($duty) {
		return ws_keeper_plan(array('v' => 1, 'assistant' => 'ai', 'duties' => array($more + $duty)));
	};
	$touch = function ($plan) {
		return $plan['duties'][0]['touch'];
	};

	pg_assert_same(array(), $touch(ws_keeper_plan_over(null, $plan(array('touch' => array('prices'))))), 'an answer that names it brings nothing');

	$on = ws_keeper_plan_switched($plan(), array('touch' => array('a' => array('prices', 'nonsense', 5), 'b' => array('legal'))));
	pg_assert_same(array('prices'), $touch($on));
	pg_assert_same(array(false, array('prices')), array($on['duties'][0]['outside_texts'], $touch(ws_keeper_plan($on))), 'and it reads back as it was kept');
	pg_assert_same(array(array('prices'), array()), array($touch(ws_keeper_plan_over($on, $plan())), $touch(ws_keeper_plan_over($on, $plan(array('text' => 'Follow the prices of the rivals'))))), 'for the same words');
	pg_assert_same(array(), $touch(ws_keeper_plan_narrow($on, array('duties' => array('a' => array('touch' => array('prices')))))));

	$asked = ws_keeper_plan_difference($plan(), $on);
	pg_assert_same(array(array('touch', 'prices')), array_map(function ($item) {
		return array($item['code'], $item['about']);
	}, $asked), 'it is said as a new right');
	pg_assert_same(array(), ws_keeper_plan_difference($on, $plan()), 'putting it back asks nobody');

	$lines = ws_keeper_touch_lines($on['duties'][0]);
	pg_assert_same(array('legal' => false, 'checkout' => false, 'prices' => true, 'home' => false), array_column($lines, 'off', 'key'));
	pg_assert_same(array(), ws_keeper_touch_lines(ws_keeper_duty(array('areas' => array('products' => 'read')) + $duty)), 'a duty that only reads has none');
}

function test_site_keeper_guards_open_no_lock()
{
	foreach (array(
		'[{"op":"lock","layer":"l2","locked":false}]' => true,
		'[{"op":"text","layer":"l1","text":"x"},{"op":"lock","layer":"l2"}]' => true,
		'{"op":"lock","layer":"l2","locked":0}' => true,
		'[{"op":"lock","layer":"l2","locked":true}]' => false,
		'[{"op":"text","layer":"l1","text":"lock"}]' => false,
		'nonsense' => false,
	) as $operations => $opens) {
		pg_assert_same($opens, ws_keeper_unlocks($operations), $operations);
	}

	pg_assert_same(array(true, false), array(ws_keeper_unlocks(array(array('op' => 'lock', 'locked' => false))), ws_keeper_unlocks(null)));
}

function test_site_keeper_guards_wait_for_an_update()
{
	pg_assert_same(array(true, false, false, false, false), array(ws_keeper_upgrade_waits('2026.10.2', '2026.11.0'), ws_keeper_upgrade_waits('2026.11.0', '2026.11.0'), ws_keeper_upgrade_waits('2026.11.0', '2026.10.2'),
		ws_keeper_upgrade_waits('', '2026.11.0'), ws_keeper_upgrade_waits('2026.11.0', '')));

	// The updater's own claim: at work, silent for longer than it may be, ended.
	$claim = array('run' => 'a', 'owner' => 'b', 'beat' => 10000, 'phase' => 'place');
	pg_assert_same(array(true, false, false), array(pg_extract_archive_claimed($claim, '', 10060), pg_extract_archive_claimed($claim, '', 10000 + PG_UPDATE_RUN_IDLE), pg_extract_archive_claimed(array('finished' => 'ok') + $claim, '', 10060)));
}

// A kind that joins an area, one that goes, and a tier 3 name that goes
// change a duty's tool; a new field does not, nor another duty's area.
function test_site_keeper_guards_see_a_tool_that_changed()
{
	$rows = array('products' => array('kinds' => array('product' => array('update'), 'stock' => array('update')), 'ready' => true), 'comments' => array('kinds' => array('comment' => array('update')), 'ready' => true));
	$duty = ws_keeper_duty(array('key' => 'a', 'can' => true, 'areas' => array('products' => 'apply'), 'tier3' => array('product.update.price'), 'reads' => array('order')));
	$names = array('product.update.price', 'stock.update.count');
	$tools = function ($rows, $names, $types = array('order' => array())) use ($duty) {
		return ws_keeper_duty_tools($duty, $rows, $names, $types);
	};
	$was = $tools($rows, $names);

	pg_assert_same($was, $tools(array('products' => array('kinds' => array_reverse($rows['products']['kinds'], true), 'ready' => true)) + $rows, array_reverse($names)), 'another order is the same');
	pg_assert_same($was, $tools(array('comments' => array('kinds' => array(), 'ready' => false)) + $rows, array_merge($names, array('page.delete'))), 'what the duty has not');

	foreach (array(
		'a kind more'    => $tools(array('products' => array('kinds' => $rows['products']['kinds'] + array('coupon' => array('update')), 'ready' => true)), $names),
		'a kind less'    => $tools(array('products' => array('kinds' => array('product' => array('update')), 'ready' => true)), $names),
		'the area gone'  => $tools(array(), $names),
		'the name gone'  => $tools($rows, array('stock.update.count')),
		'the read gone'  => $tools($rows, $names, array()),
	) as $why => $now) {
		pg_assert_true($now !== $was, $why);
	}

	$kept = array('a' => array('r1', 't1'), 'b' => array('r1', 't1'), 'c' => array('r1', 't1'), 'gone' => array('r1', 't1'));
	pg_assert_same(array('b'), ws_keeper_tools_changed($kept, array('a' => array('r1', 't1'), 'b' => array('r1', 't2'), 'c' => array('r2', 't2'), 'new' => array('r1', 't2'))), 'not one whose own rights changed, nor a new one');
}

// A new record is the same by its name, a message by all it says; a change of
// a value is no act of this kind. The journal answers for the duty alone.
function test_site_keeper_guards_do_an_act_once()
{
	$key = function ($type, $action, $id, $fields) {
		return ws_keeper_act_key($type, $action, $id, $fields);
	};

	pg_assert_same($key('record_new', 'create', 0, array('title' => 'Spring sale', 'text' => 'One')), $key('record_new', 'create', 0, array('text' => 'Two', 'title' => "  SPRING \n sale ")));
	pg_assert_true($key('record_new', 'create', 0, array('title' => 'Spring sale')) !== $key('record_new', 'create', 0, array('title' => 'Summer sale')));
	pg_assert_true($key('record_new', 'create', 0, array('title' => 'A')) !== $key('product_new', 'create', 0, array('title' => 'A')));
	pg_assert_same($key('form', 'reply', 4, array('a' => 1, 'b' => 2)), $key('form', 'reply', 4, array('b' => 2, 'a' => 1)));
	pg_assert_true($key('form', 'reply', 4, array('a' => 1)) !== $key('form', 'reply', 5, array('a' => 1)));
	pg_assert_same(array('', ''), array($key('product', 'update', 4, array('title' => 'A')), $key('page', 'delete', 4, array())));
	pg_assert_same(array('', '', ''), array($key('task', 'create', 0, array('title' => 'Check the stock')), $key('note', 'create', 0, array('title' => 'A')), $key('calendar_event', 'create', 0, array('title' => 'A'))), 'a daily duty makes the same task every morning');

	// An article just published is mended once and may be published again
	// after it was taken back: none of that is a repeated act.
	foreach (array(array('page_publish', array('published' => true)), array('page_text', array('text' => 'Mended')), array('form', array('complete' => true)), array('form', array('complete' => false))) as $case) {
		pg_assert_same('', $key($case[0], 'update', 7, $case[1]), $case[0]);
	}

	pg_assert_same('', $key('channel_message', 'create', 0, array('text' => 'Good morning')), 'nor a message to the team');
	pg_assert_true($key('contact', 'create', 0, array('title' => 'Mr', 'last_name' => 'A')) !== $key('contact', 'create', 0, array('title' => 'Mr', 'last_name' => 'B')), 'a salutation is no name');

	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$out = pg_test_php_run('define("PG_FUNCTIONS_DIR", $pg_dir); require $pg_dir . "/../tests/helpers/sqlite.php";' . "\n" . <<<'PHP'
$pdo = pg_test_sqlite(); $now = 90 * 86400 + 1000;
$pdo->exec("CREATE TABLE ws_assist_jobs (id INTEGER, flow_id INTEGER, node_id TEXT)"); $pdo->exec("INSERT INTO ws_assist_jobs VALUES (1, 8, 'd_a'), (2, 8, 'd_a'), (3, 9, 'd_b')");
$pdo->exec("CREATE TABLE ws_ai_changes (id INTEGER PRIMARY KEY, assist_job_id INTEGER, record_type TEXT, action TEXT, record_id INTEGER, fields TEXT, status TEXT, created_at INTEGER)");
function e($text) { return str_replace("'", "''", (string) $text); }
function db_items($sql) { return $GLOBALS['pdo']->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
require $pg_dir . '/includes/workspace/site_keeper_guards.php';
$ask = function ($rows, $change = array()) use ($pdo, $now) {
	$pdo->exec("DELETE FROM ws_ai_changes");
	foreach ($rows as $row) { $pdo->prepare("INSERT INTO ws_ai_changes (assist_job_id, record_type, action, record_id, fields, status, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)")->execute(array_values($row + array(1, 'record_new', 'create', 0, '[{"name":"title","from":"","to":"Spring"}]', 'applied', $now - 60))); }
	return ws_keeper_did_before(array('id' => 2, 'flow_id' => 8, 'node_id' => 'd_a'), $change + array('id' => 99, 'record_type' => 'record_new', 'action' => 'create', 'record_id' => 0, 'fields' => '[{"name":"title","from":"","to":"spring"},{"name":"text","from":"","to":"b"}]'), $now);
};
$row = function ($set) { $all = $set + array(1, 'record_new', 'create', 0, '[{"name":"title","from":"","to":"Spring"}]', 'applied', $GLOBALS['now'] - 60); ksort($all); return $all; };
foreach (array('the run before' => array(), 'its number was written since' => array(3 => 71), 'being written' => array(5 => 'applying'), 'only proposed' => array(5 => 'pending'), 'undone' => array(5 => 'undone'), 'another duty' => array(0 => 3), 'another name' => array(4 => '[{"name":"title","from":"","to":"Summer"}]'), 'long ago' => array(6 => 999)) as $why => $set) { $out[$why] = $ask(array($row($set))); }
$out['nothing before'] = $ask(array());
echo json_encode($out);
PHP
	);

	if ($out !== null) {
		pg_assert_same(array('the run before' => true, 'its number was written since' => true, 'being written' => true, 'only proposed' => false, 'undone' => false, 'another duty' => false, 'another name' => false, 'long ago' => false, 'nothing before' => false), $out);
	}

	pg_assert_contains('ws_keeper_did_before($job, $change, $now)', pg_test_function_source('ws_keeper_held_more'), 'asked before each write');
}
