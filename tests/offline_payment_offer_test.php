<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * When a checkout offers offline payment (includes/fn/offline_payment_offer.php):
 * the rule, the designed checkout page's flag over a database in memory, and
 * the places that ask it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(__DIR__ . '/helpers/php_run.php');

function _offline_offer_source($path)
{
	return pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $path);
}

function _offline_offer_function($path, $name)
{
	$source = _offline_offer_source($path);
	$start = (int) strpos($source, 'function ' . $name . '(');

	return substr($source, $start, (int) strpos($source, "\n}\n", $start) + 3 - $start);
}

function test_offline_offer_rule()
{
	// on, only specific, page always, order allowed => offered
	$cases = array(
		array(false, false, 1, 1, false, 'offline payments are off'),
		array(true, false, 0, 0, true, 'the box is off'),
		array(true, true, 0, 0, false, 'the box is on and nobody allowed it'),
		array(true, true, 1, 0, true, 'the page says always'),
		array(true, true, 0, 1, true, 'staff allowed it for the order'),
		array(true, true, '1', '0', true, 'the page, as text'),
		array(true, true, '0', '1', true, 'the order, as text'),
		array(true, true, '', '', false, 'no page row and no order'),
		array(true, true, null, null, false, 'nothing known'),
	);

	foreach ($cases as $case) {
		pg_assert_same($case[4], pg_offline_payment_offered_decide($case[0], $case[1], $case[2], $case[3]), $case[5]);
	}
}

function test_offline_offer_switch_never_touched_is_not_off()
{
	if (!_offline_offer_ready()) {
		return;
	}

	pg_assert_same(null, pg_offline_payment_widget_choice(null), 'no widget');
	pg_assert_same(null, pg_offline_payment_widget_choice(array('regionType' => 'express_order')), 'no key');
	pg_assert_same(null, pg_offline_payment_widget_choice(array('offline_payment_always_allowed' => null)), 'an empty key');
	pg_assert_same(0, pg_offline_payment_widget_choice(array('offline_payment_always_allowed' => false)), 'turned off');
	pg_assert_same(0, pg_offline_payment_widget_choice(array('offline_payment_always_allowed' => '0')), 'turned off, as text');
	pg_assert_same(1, pg_offline_payment_widget_choice(array('offline_payment_always_allowed' => true)), 'turned on');
}

// Whether this runner can hold the database of _offline_offer_run().
function _offline_offer_ready()
{
	if (extension_loaded('pdo_sqlite')) {
		return true;
	}

	pg_assert_true(true, 'no pdo_sqlite on this runner');

	return false;
}

// A shop's checkout page over a database in memory: what the page draws and
// what submit_order.php takes, after each step.
function _offline_offer_run($box, $steps)
{
	$script = '
define("PG_FUNCTIONS_DIR", $pg_dir);
define("ECOMMERCE_OFFLINE_PAYMENT", true);
define("ECOMMERCE_OFFLINE_PAYMENT_ONLY_SPECIFIC_ORDERS", ' . var_export((bool) $box, true) . ');
$pdo = new PDO("sqlite::memory:");
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_STRINGIFY_FETCHES, true);
$widgets = array();
$preview = false;
function e($v) { return str_replace("\'", "\'\'", (string) $v); }
function h($v) { return htmlspecialchars((string) $v, ENT_QUOTES); }
function lang($v) { return $v; }
function db($sql) { return $GLOBALS["pdo"]->exec($sql) !== false; }
function db_items($sql) { return $GLOBALS["pdo"]->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { $r = db_items($sql); return $r ? $r[0] : null; }
function db_value($sql) { $r = db_item($sql); return $r ? reset($r) : null; }
function pg_checkout_page_widget($page_id, $kind) { $w = isset($GLOBALS["widgets"][$page_id]) ? $GLOBALS["widgets"][$page_id] : null; return ($w && $w["regionType"] === $kind) ? $w : null; }
function pg_checkout_page_off_site($page_id) { return (int) db_value("SELECT page_folder FROM page WHERE page_id = $page_id") === 99; }
function pg_checkout_page_now($kind, $page_id) { $w = pg_checkout_page_widget($page_id, $kind); $type = db_value("SELECT page_type FROM page WHERE page_id = " . (int) $page_id); return (!pg_checkout_page_off_site($page_id) && ($w || ($type === str_replace("_", " ", $kind)))) ? array("widget" => $w) : null; }
function pg_preview_as_may_write() { return !$GLOBALS["preview"]; }
function pg_cf_copy_row($row, $over) { unset($row["id"]); return array_merge($row, $over); }
function pg_cf_insert_copied_row($table, $row) { db("INSERT INTO $table (" . implode(",", array_keys($row)) . ") VALUES (\'" . implode("\',\'", array_map("e", $row)) . "\')"); }
function check_for_page_type_properties($type) { return $type !== "standard"; }
function pg_page_copy_list_tables($type) { return array(); }
require $pg_dir . "/includes/fn/offline_payment_offer.php";
' . _offline_offer_function('includes/fn/widgets_express_order.php', 'pg_express_order_page_row_add')
	. _offline_offer_function('includes/fn/page_copy_parts.php', 'pg_page_copy_type_settings') . '
db("CREATE TABLE page (page_id INTEGER, page_name TEXT, page_type TEXT, page_folder INTEGER)");
db("CREATE TABLE orders (id INTEGER, offline_payment_allowed INTEGER)");
foreach (array("express_order", "order_preview") as $t) db("CREATE TABLE {$t}_pages (id INTEGER PRIMARY KEY, page_id INTEGER, shopping_cart_label TEXT, special_offer_code_label TEXT, shipping_form INTEGER, form INTEGER, terms_page_id INTEGER DEFAULT 0, offline_payment_always_allowed INTEGER DEFAULT 0)");
db("INSERT INTO orders VALUES (1, 0), (2, 1)");
function page($id, $name, $cfg = array(), $type = "standard", $folder = 1) { db("INSERT INTO page VALUES ($id, \'$name\', \'$type\', $folder)"); if ($type === "standard") $GLOBALS["widgets"][$id] = $cfg + array("regionType" => "express_order"); }
function row($id, $flag, $table = "express_order") { db("INSERT INTO {$table}_pages (page_id, offline_payment_always_allowed) VALUES ($id, $flag)"); }
function flag($id) { $v = db_value("SELECT offline_payment_always_allowed FROM express_order_pages WHERE page_id = $id"); return ($v === null) ? null : (int) $v; }
function view($id, $order) { $cfg = $GLOBALS["widgets"][$id]; if (!pg_express_order_page_row_add($id, $cfg)) pg_express_order_offline_store($id, $cfg); return pg_express_order_offline_offered($id, $cfg, $order); }
function post($id, $order) { $a = db_value("SELECT offline_payment_allowed FROM orders WHERE id = $order"); return pg_offline_payment_offered(pg_checkout_page_offline_always("express_order", $id, flag($id)), $a); }
function names() { return array_column(pg_offline_payment_always_pages(), "page_name"); }
$out = array();
' . $steps . '
echo json_encode($out);';

	$out = pg_test_php_run($script);

	if (!is_array($out) || isset($out['error'])) {
		throw new Exception('The run failed: ' . (is_array($out) ? $out['error'] : 'no PHP'));
	}

	return $out;
}

function test_offline_offer_running_shop_keeps_its_page()
{
	if (!_offline_offer_ready()) {
		return;
	}

	pg_assert_same(array(true, true, 1, array('checkout')), _offline_offer_run(true, '
page(10, "checkout"); row(10, 1);
$out = array(view(10, 1), post(10, 1), flag(10), names());'), 'the box on, the row 1, the switch never touched');
}

function test_offline_offer_flag_is_not_switched_back_on()
{
	if (!_offline_offer_ready()) {
		return;
	}

	pg_assert_same(array(false, false, true, true, 0, array()), _offline_offer_run(true, '
page(10, "checkout"); row(10, 0);
$out = array(view(10, 1), post(10, 1), view(10, 2), post(10, 2), flag(10), names());'), 'the row 0 stays 0; the allowed order is offered it');
}

function test_offline_offer_new_page_starts_by_the_box()
{
	if (!_offline_offer_ready()) {
		return;
	}

	pg_assert_same(array(true, true, 1), _offline_offer_run(false, 'page(10, "checkout"); $out = array(view(10, 1), post(10, 1), flag(10));'), 'the box off');
	pg_assert_same(array(false, false, 0), _offline_offer_run(true, 'page(10, "checkout"); $out = array(view(10, 1), post(10, 1), flag(10));'), 'the box on');
}

function test_offline_offer_switch_turned_off_while_the_page_is_open()
{
	if (!_offline_offer_ready()) {
		return;
	}

	pg_assert_same(array(true, false, 1, array(), false, 0, true, true), _offline_offer_run(true, '
page(10, "checkout"); row(10, 1);
$out[] = view(10, 1);
$widgets[10]["offline_payment_always_allowed"] = false;
$out[] = post(10, 1); $out[] = flag(10); $out[] = names();
$out[] = view(10, 1); $out[] = flag(10);
$out[] = view(10, 2); $out[] = post(10, 2);'), 'refused at once, still taken for the allowed order');
}

function test_offline_offer_two_pages_and_an_imported_widget()
{
	if (!_offline_offer_ready()) {
		return;
	}

	pg_assert_same(array(true, false, true, 1, array('imported', 'one')), _offline_offer_run(true, '
page(10, "one"); row(10, 1); page(11, "two"); row(11, 0); page(12, "imported", array("offline_payment_always_allowed" => true));
$out = array(post(10, 1), post(11, 1), view(12, 1), flag(12), names());'));
}

function test_offline_offer_copied_page_keeps_its_original()
{
	if (!_offline_offer_ready()) {
		return;
	}

	pg_assert_same(array(1, 7, true, 0, null), _offline_offer_run(true, '
page(10, "one"); row(10, 1); db("UPDATE express_order_pages SET terms_page_id = 7"); page(11, "two"); row(11, 0);
page(20, "one-copy"); page(21, "two-copy"); page(22, "plain", array("regionType" => "faq"));
pg_page_copy_type_settings(10, 20, "standard", 1); pg_page_copy_type_settings(11, 21, "standard", 1); pg_page_copy_type_settings(10, 22, "standard", 1);
$out = array(flag(20), (int) db_value("SELECT terms_page_id FROM express_order_pages WHERE page_id = 20"), view(20, 1), flag(21), flag(22));'));
}

function test_offline_offer_pages_the_settings_name()
{
	if (!_offline_offer_ready()) {
		return;
	}

	pg_assert_same(array(array('b-classic', 'c-preview', 'd-designed')), _offline_offer_run(true, '
page(1, "d-designed"); row(1, 1); page(2, "b-classic", array(), "express order"); row(2, 1); page(3, "c-preview", array(), "order preview"); row(3, 1, "order_preview");
page(4, "binned", array(), "express order", 99); row(4, 1); page(5, "widget-gone", array("regionType" => "faq")); row(5, 1); page(6, "no", array(), "express order"); row(6, 0);
$out = array(names());'));
}

function test_offline_offer_page_that_is_no_checkout_any_more()
{
	if (!_offline_offer_ready()) {
		return;
	}

	pg_assert_same(array(true, false, array(), 1, true, array('dealers'), false, true, true), _offline_offer_run(true, '
page(10, "dealers"); row(10, 1);
$out[] = post(10, 1);
$widgets[10]["regionType"] = "faq";
$out[] = post(10, 1); $out[] = names(); $out[] = flag(10);
$widgets[10]["regionType"] = "express_order";
$out[] = post(10, 1); $out[] = names();
$widgets[10]["regionType"] = "faq"; $out[] = post(10, 1); $out[] = post(10, 2);
$widgets[10]["regionType"] = "express_order"; $out[] = view(10, 1);'), 'the row stays, says nothing while the widget is off, and counts again after');
	pg_assert_same(array(true), _offline_offer_run(false, 'page(10, "dealers", array("regionType" => "faq")); row(10, 0); $out = array(post(10, 1));'), 'the box off: every order');
}

function test_offline_offer_draft_draws_what_its_submit_gets()
{
	if (!_offline_offer_ready()) {
		return;
	}

	pg_assert_same(array(false, false, true, true), _offline_offer_run(true, '
page(10, "draft", array(), "standard", 99); row(10, 1);
$out = array(view(10, 1), post(10, 1), view(10, 2)); $preview = true; $out[] = view(10, 1);'), 'the Preview draws the page as it will be on the site');
}

function test_offline_offer_note()
{
	pg_assert_same('', pg_offline_payment_always_note_html(array(), true), 'no page, no note');
	$html = pg_offline_payment_always_note_html(array(array('page_name' => 'a<b', 'url' => 'edit_page.php?id=1&x=2')), true);
	pg_assert_contains('<a href="edit_page.php?id=1&amp;x=2">a&lt;b</a>', $html);
	pg_assert_false(strpos($html, ' hidden') !== false, 'shown while the box is on');
	pg_assert_contains(' hidden>', pg_offline_payment_always_note_html(array(array('page_name' => 'a', 'url' => 'u')), false));
}

// One function answers for every checkout, drawn and posted.
function test_offline_offer_every_checkout_asks_it()
{
	foreach (array('get_express_order.php', 'get_order_preview.php') as $file) {
		$source = _offline_offer_source($file);
		pg_assert_contains('$offline_payment_offered = pg_offline_payment_offered($offline_payment_always_allowed, $offline_payment_allowed);', $source, $file);
		pg_assert_same(0, preg_match('/offline_payment_allowed( == \'[01]\')?\)?\s*(\|\||&&|or|and)\s*\(?\$offline_payment_always_allowed/', $source), $file . ': no rule of its own');
	}

	$submit = _offline_offer_source('submit_order.php');
	pg_assert_contains("'offline_allowed' => pg_offline_payment_offered(\$offline_payment_always_allowed, \$offline_payment_allowed)", $submit);
	pg_assert_contains('pg_checkout_page_offline_always($type_value, (int) $settings_page_id,', $submit);

	$cart = _offline_offer_source('includes/fn/widgets_cart.php');
	pg_assert_false(strpos($cart, 'SET offline_payment_always_allowed = 1') !== false, 'no view switches it on');
	pg_assert_same(2, substr_count($cart, '$_eo_hosted_card_html, $_eo_offline_offered)'), 'both drawings of the methods');
}

// The designed checkout has no check box for staff, so a member of staff who
// submits the order must not take the order's permission away.
function test_offline_offer_staff_submit_keeps_the_order()
{
	$source = _offline_offer_source('express_order.php');
	$at = (int) strpos($source, '$offline_payment_allowed[\'offline_payment_allowed\'] = ');
	pg_assert_contains("(\$pg_checkout_page !== null) && (\$pg_checkout_page['widget'] === null)", substr($source, $at - 300, 300));
}

function test_offline_offer_new_shop_starts_with_the_box_off()
{
	$sql = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/install/baseline.sql');
	preg_match('/INSERT INTO `config` \((.*?)\) VALUES\s*\((.*)/', $sql, $m);
	$columns = explode(',', str_replace('`', '', $m[1]));
	preg_match_all("/'(?:[^'\\\\]|\\\\.)*'|[^,]+/", $m[2], $values);
	$row = array_combine($columns, array_slice($values[0], 0, count($columns)));
	pg_assert_same('1', trim($row['ecommerce_offline_payment'], "'"));
	pg_assert_same('0', trim($row['ecommerce_offline_payment_only_specific_orders'], "'"));
}
