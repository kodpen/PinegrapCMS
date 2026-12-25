<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a page that is no checkout any more (pg_checkout_page_now() of
 * includes/fn/checkout_next_page.php) with its settings row left behind:
 * which pages count, that an order from another one gets the site's rule, and
 * where its buyer is led back. The site is a database in memory; each run is
 * a request of its own.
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

function _page_no_longer_run($steps)
{
	if (!extension_loaded('pdo_sqlite')) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');

		return null;
	}

	$out = pg_test_php_run('
define("PG_FUNCTIONS_DIR", $pg_dir);
define("ECOMMERCE_OFFLINE_PAYMENT", true);
define("ECOMMERCE_OFFLINE_PAYMENT_ONLY_SPECIFIC_ORDERS", true);
$_SESSION = array("ecommerce" => array());
$pdo = new PDO("sqlite::memory:");
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_STRINGIFY_FETCHES, true);
$trees_read = array();
function e($v) { return str_replace("\'", "\'\'", (string) $v); }
function lang($v) { return $v; }
function db($sql) { return $GLOBALS["pdo"]->exec($sql) !== false; }
function db_items($sql) { return $GLOBALS["pdo"]->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { $r = db_items($sql); return $r ? $r[0] : null; }
function db_value($sql) { $r = db_item($sql); return $r ? reset($r) : null; }
function pg_multi_page_design_ready() { return true; }
function pg_page_tree_json($id) { $GLOBALS["trees_read"][] = (int) $id; return (string) db_value("SELECT page_tree_json FROM page WHERE page_id = " . (int) $id); }
function pg_sw_tree_shared_ids($json) { return preg_match_all("/\"sharedId\":(\d+)/", $json, $m) ? array_map("intval", $m[1]) : array(); }
function pg_page_off_site_folder_ids() { return array(98, 99); }
function pg_recycle_bin_folder_ids() { return array(99); }
function pg_designer_not_binned_sql_for($ids, $column) { return " AND $column NOT IN (" . implode(",", $ids) . ")"; }
function pg_preview_as_view_access($folder) { return true; }
function pg_preview_as_may_write() { return true; }
function pg_payment_is_return_mode($mode) { return $mode === "stripe_return"; }
function pg_common_regions($names) { $out = array(); foreach ($names as $n) $out[$n] = db_item("SELECT * FROM cregion WHERE cregion_name = \'" . e($n) . "\'"); return $out; }
function pg_common_region_components($ids) { $out = array(); foreach ($ids as $id) $out[$id] = (int) db_value("SELECT id FROM shared_components WHERE category = \'common_region:$id\'"); return $out; }
function _pg_sw_open_widget_page_name($kind, $style = 0) { foreach (db_items("SELECT page_id, page_name FROM page WHERE page_folder <> 99 AND page_tree_json <> \'\'") as $p) if (isset(pg_checkout_page_widgets_read((int) $p["page_id"])[$kind])) return $p["page_name"]; return ""; }
class liveform {
	public $form; function __construct($form) { $this->form = $form; }
	function get_errors() { return array_values($_SESSION["forms"][$this->form]["errors"] ?? array()); }
	function get_notices() { return $_SESSION["forms"][$this->form]["notices"] ?? array(); }
	function mark_error($field, $text) { $_SESSION["forms"][$this->form]["errors"][$field] = $text; }
	function add_notice($text) { $_SESSION["forms"][$this->form]["notices"][] = $text; }
	function unmark_errors() { $_SESSION["forms"][$this->form]["errors"] = array(); }
	function clear_notices() { $_SESSION["forms"][$this->form]["notices"] = array(); }
}
require $pg_dir . "/includes/fn/order_completion.php";
require $pg_dir . "/includes/fn/checkout_next_page.php";
require $pg_dir . "/includes/fn/offline_payment_offer.php";
db("CREATE TABLE page (page_id INTEGER, page_name TEXT, page_type TEXT, page_folder INTEGER, page_style INTEGER, page_tree_json TEXT)");
db("CREATE TABLE style (style_id INTEGER, style_code TEXT)");
db("CREATE TABLE cregion (cregion_id INTEGER, cregion_name TEXT, cregion_designer_type TEXT)");
db("CREATE TABLE shared_components (id INTEGER, tree_json TEXT, system_region_config TEXT, category TEXT)");
foreach (array("express_order", "order_preview") as $t) db("CREATE TABLE {$t}_pages (page_id INTEGER, offline_payment_always_allowed INTEGER)");
db("INSERT INTO style VALUES (1, \'<div><cregion>Plain</cregion></div>\'), (2, \'<div><cregion>Checkout box</cregion></div>\')");
db("INSERT INTO cregion VALUES (1, \'Plain\', \'no\'), (2, \'Checkout box\', \'no\')");
function component($id, $kind, $tree = "{}", $category = "") { db("INSERT INTO shared_components VALUES ($id, \'$tree\', \'" . ($kind ? "{\"regionType\":\"$kind\"}" : "") . "\', \'$category\')"); }
// Every page has a row that offers offline payment on every order.
function page($id, $tree, $type = "standard", $folder = 1, $style = 1, $table = "express_order") { db("INSERT INTO page VALUES ($id, \'p$id\', \'$type\', $folder, $style, \'$tree\')"); if ($table) db("INSERT INTO {$table}_pages VALUES ($id, 1)"); }
function always($id, $kind = "express_order") { return pg_checkout_page_offline_always($kind, $id, 1); }
component(1, "express_order"); component(2, "", "{\"children\":[{\"sharedId\":1}]}"); component(3, "", "{\"children\":[{\"sharedId\":2}]}");
component(4, "faq"); component(5, "order_preview"); component(6, "shopping_cart");
component(7, "", "{\"children\":[{\"sharedId\":1}]}", "common_region:2"); component(8, "", "{\"children\":[{\"type\":\"region\",\"props\":{\"regionType\":\"common\",\"regionName\":\"Checkout box\"}}]}");
$out = array();
' . $steps . '
echo json_encode($out);');

	if (!is_array($out) || isset($out['error'])) {
		throw new Exception('The run failed: ' . (is_array($out) ? $out['error'] : 'no PHP'));
	}

	return $out;
}

function test_page_no_longer_which_pages_are_a_checkout()
{
	$out = _page_no_longer_run('
page(10, "{\"sharedId\":1}"); page(11, "{\"sharedId\":2}"); page(12, "{\"sharedId\":3}"); page(13, "", "express order");
page(14, "{\"sharedId\":8}"); page(15, "", "standard", 1, 2);
page(20, "{\"sharedId\":4}"); page(21, "{}"); page(22, "", "standard"); page(23, "{\"sharedId\":77}"); page(24, "{\"sharedId\":5}");
page(25, "{\"sharedId\":1}", "standard", 98); page(26, "{\"sharedId\":1}", "standard", 99); page(27, "", "express order", 99); page(28, "", "custom form");
foreach (array(10, 11, 12, 13, 14, 15, 20, 21, 22, 23, 24, 25, 26, 27, 28, 999, 0) as $id) $out[$id] = always($id);
$out["text"] = always("10x"); $out["other type"] = always(10, "order_preview");
$out["note"] = array_column(pg_offline_payment_always_pages(), "page_name");
$out["layouts"] = max(array_count_values($trees_read));');

	if ($out === null) {
		return;
	}

	foreach (array(10 => 'the widget', 11 => 'in a component', 12 => 'in a component inside a component', 13 => 'a classic page', 14 => 'in a common region inside a component', 15 => 'in a common region of the style') as $id => $what) {
		pg_assert_same(1, $out[$id], $what);
	}

	foreach (array(20 => 'another widget now', 21 => 'an empty layout', 22 => 'a plain classic page', 23 => 'its component was deleted', 24 => 'the other checkout widget', 25 => 'a draft', 26 => 'in the Recycle Bin', 27 => 'a classic one in the Recycle Bin', 28 => 'its type was changed', 999 => 'no such page', 0 => 'no page', 'text' => 'no number', 'other type' => 'the other handler') as $id => $what) {
		pg_assert_same(0, $out[$id], $what);
	}

	pg_assert_same(array('p10', 'p11', 'p12', 'p13', 'p14', 'p15'), $out['note'], 'the note names the pages a submit is served by');
	pg_assert_same(1, $out['layouts'], 'a layout is read once a request');
}

function test_page_no_longer_widget_put_back()
{
	$site = 'page(10, "{\"sharedId\":%d}"); $out = array(always(10), array_column(pg_offline_payment_always_pages(), "page_name"), pg_checkout_page_serves("express_order", "10"), (int) db_value("SELECT offline_payment_always_allowed FROM express_order_pages WHERE page_id = 10"));';
	$off = _page_no_longer_run(sprintf($site, 4));

	if ($off === null) {
		return;
	}

	pg_assert_same(array(0, array(), false, 1), $off, 'taken off: the row stays and has no say');
	pg_assert_same(array(1, array('p10'), true, 1), _page_no_longer_run(sprintf($site, 1)), 'put back: its setting counts');
}

function test_page_no_longer_order_already_at_the_payment_service()
{
	$out = _page_no_longer_run('page(10, "{\"sharedId\":4}");
$_SESSION["ecommerce"]["placed_by_page_id"] = 10;
$out[] = pg_checkout_page_serves("express_order", "10");
$_GET["mode"] = "stripe_return"; $out[] = pg_checkout_page_serves("express_order", "10");
$_SESSION["ecommerce"]["placed_by_page_id"] = 0; $out[] = pg_checkout_page_serves("express_order", "10");');

	if ($out !== null) {
		pg_assert_same(array(false, true, false), $out, 'a new submit no; its return as the submit was; an order the site\'s rule began, no');
	}
}

function test_page_no_longer_where_the_buyer_is_led_back()
{
	$plain = 'page(10, "{\"sharedId\":4}"); ';
	$back = '$out[] = (int) pg_checkout_back_page_id("express_order", "10"); $out[] = $_SESSION["ecommerce"]["checkout_page_gone"] ?? "";';
	$out = _page_no_longer_run('page(10, "{\"sharedId\":1}"); page(11, "{\"sharedId\":1}"); ' . $back);

	if ($out === null) {
		return;
	}

	pg_assert_same(array(10, ''), $out, 'a checkout page: itself');
	pg_assert_same(array(11, ''), _page_no_longer_run($plain . 'page(11, "{\"sharedId\":1}"); page(12, "", "express order"); page(13, "{\"sharedId\":6}"); ' . $back), 'the designed checkout');
	pg_assert_same(array(12, ''), _page_no_longer_run($plain . 'page(12, "", "express order"); page(13, "{\"sharedId\":6}"); ' . $back), 'the classic one');
	pg_assert_same(array(13, 'express_order'), _page_no_longer_run($plain . 'page(12, "", "express order", 99); page(13, "{\"sharedId\":6}"); ' . $back), 'the cart');
	pg_assert_same(array(10, ''), _page_no_longer_run($plain . $back), 'a site with neither');

	pg_assert_same(array(array('The selected payment method is not available.'), array('A note'), array(), array('checkout_0' => 'The selected payment method is not available.')), _page_no_longer_run('
$_SESSION["forms"]["express_order"] = array("errors" => array("payment_method" => "The selected payment method is not available."), "notices" => array("A note"));
$_SESSION["ecommerce"]["checkout_page_gone"] = "express_order"; $cart = new liveform("shopping_cart");
pg_checkout_gone_tell($cart); pg_checkout_gone_tell($cart);
$checkout = new liveform("express_order");
$out = array($cart->get_errors(), $cart->get_notices(), $checkout->get_errors(), $_SESSION["forms"]["shopping_cart"]["errors"]);'), 'the cart says it once');
}

// submit_order() and its two doors read the settings by one answer.
function test_page_no_longer_every_setting_of_a_submit_asks()
{
	$submit = pg_test_read_source(PG_FUNCTIONS_DIR . '/submit_order.php');
	pg_assert_contains("\$settings_page_id = pg_checkout_page_serves(\$type_value, \$page_id) ? \$page_id : '';", $submit);
	pg_assert_same(2, substr_count($submit, 'array((string) $settings_page_id)'), 'the custom fields and the settings');
	pg_assert_same(0, substr_count($submit, 'array((string) $page_id)'), 'no row by the posted page');
	pg_assert_contains("'checkout_page_id' => (int) \$settings_page_id,", $submit, 'what the payment service\'s message reads later');
	pg_assert_contains('pg_order_checkout_page_id($settings_page_id)', $submit);
	pg_assert_contains("'basket_id'                => (string) \$posted_page_id,", $submit, 'the same basket at the return');
	pg_assert_same(2, substr_count($submit, "&page_id=' . \$posted_page_id") + substr_count($submit, "&page_id=' . (int) \$posted_page_id"), 'the return names the page the order was sent from');

	$express = pg_test_read_source(PG_FUNCTIONS_DIR . '/express_order.php');
	pg_assert_contains('array($pg_settings_page_id)', $express);
	pg_assert_same(2, substr_count($express, "'page_id' => \$pg_settings_page_id,"), 'the custom forms');

	foreach (array('express_order' => $express, 'order_preview' => pg_test_read_source(PG_FUNCTIONS_DIR . '/order_preview.php')) as $type_value => $source) {
		pg_assert_contains("\$_POST['page_id'] = pg_checkout_back_page_id('" . $type_value . "', \$_POST['page_id'] ?? '');", $source);
	}

	foreach (array('get_shopping_cart.php', 'includes/fn/widgets_cart.php') as $file) {
		pg_assert_contains('pg_checkout_gone_tell(', pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file), $file);
	}
}
