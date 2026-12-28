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
function pg_preview_as_page_view_access($page_id, $folder) { return true; }
function pg_preview_as_may_write() { return true; }
function pg_payment_is_return_mode($mode) { return $mode === "stripe_return"; }
function pg_common_regions($names) { $out = array(); foreach ($names as $n) $out[$n] = db_item("SELECT * FROM cregion WHERE cregion_name = \'" . e($n) . "\'"); return $out; }
function db_values($sql) { return array_map(function ($r) { return reset($r); }, db_items($sql)); }
function pg_seo_rendering($set = null) { static $on = false; if ($set !== null) $on = $set; return $on; }
$messages_used = 0;
function _render_tree_node($node, $level = 0) { $out = ""; if (!empty($node["messages"]) && !pg_seo_rendering()) $GLOBALS["messages_used"]++; if (isset($node["sharedId"])) $out .= "<!--pg-shared-ref:" . $node["sharedId"] . "-->"; if (isset($node["props"]["regionName"])) $out .= "<cregion>" . $node["props"]["regionName"] . "</cregion>"; foreach ($node["children"] ?? array() as $child) $out .= _render_tree_node($child); return $out; }
function _expand_shared_refs($html) { for ($i = 0; $i < 8; $i++) $html = preg_replace_callback("/<!--pg-shared-ref:(\d+)-->/", function ($m) { $row = db_item("SELECT * FROM shared_components WHERE id = " . $m[1]); return !$row ? "" : (($row["system_region_config"] !== "") ? "<!--pg-system-widget:" . $m[1] . "-->" : _render_tree_node(json_decode($row["tree_json"], true))); }, $html); return $html; }
function get_activated_style($p) { return array("id" => (($p["device_type"] === "mobile") && $p["page_mobile_style_id"]) ? $p["page_mobile_style_id"] : $p["page_style_id"]); }
function pg_experiment_for_page($id) { return $GLOBALS["experiments"][$id] ?? null; }
function pg_experiment_variant_code($id) { return (string) db_value("SELECT page_tree_code FROM page WHERE page_id = " . (int) $id); }
function pg_design_asset_list($code) { return null; }
function pg_hosted() { return false; }
define("DYNAMIC_REGIONS", true); define("ADS", true);
$experiments = array();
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
require $pg_dir . "/includes/fn/auto_dialogs.php";
db("CREATE TABLE page (page_id INTEGER, page_name TEXT, page_type TEXT, page_folder INTEGER, page_style INTEGER, page_tree_json TEXT, page_tree_code TEXT, mobile_style_id INTEGER DEFAULT 0, system_region_header TEXT DEFAULT \'\', system_region_footer TEXT DEFAULT \'\')");
db("CREATE TABLE style (style_id INTEGER, style_code TEXT, collection TEXT DEFAULT \'a\')");
db("CREATE TABLE cregion (cregion_id INTEGER, cregion_name TEXT, cregion_designer_type TEXT, cregion_content TEXT DEFAULT \'\')");
db("CREATE TABLE pregion (pregion_page INTEGER, pregion_content TEXT, pregion_order INTEGER DEFAULT 1, collection TEXT DEFAULT \'a\')");
db("CREATE TABLE dregion (dregion_name TEXT, dregion_code TEXT)");
db("CREATE TABLE ad_regions (id INTEGER, name TEXT)"); db("CREATE TABLE ads (ad_region_id INTEGER, content TEXT, sort_order INTEGER)");
db("CREATE TABLE login_regions (name TEXT, logged_in_header TEXT, logged_in_footer TEXT, not_logged_in_header TEXT, not_logged_in_footer TEXT)");
db("CREATE TABLE form_item_view_pages (page_id INTEGER, layout TEXT, collection TEXT)");
db("CREATE TABLE auto_dialogs (id INTEGER, enabled TEXT, page TEXT, content TEXT, component_id INTEGER, audience TEXT DEFAULT \'all\', url TEXT DEFAULT \'\')");
db("CREATE TABLE shared_components (id INTEGER, tree_json TEXT, system_region_config TEXT, category TEXT)");
foreach (array("express_order", "order_preview") as $t) db("CREATE TABLE {$t}_pages (page_id INTEGER, offline_payment_always_allowed INTEGER)");
db("INSERT INTO style (style_id, style_code) VALUES (1, \'<div><cregion>Plain</cregion></div>\'), (2, \'<div><cregion>Checkout box</cregion></div>\')");
db("INSERT INTO cregion (cregion_id, cregion_name, cregion_designer_type) VALUES (1, \'Plain\', \'no\'), (2, \'Checkout box\', \'no\')");
function component($id, $kind, $tree = "{}", $category = "") { db("INSERT INTO shared_components VALUES ($id, \'$tree\', \'" . ($kind ? "{\"regionType\":\"$kind\"}" : "") . "\', \'$category\')"); }
// Every page has a row that offers offline payment on every order.
function page($id, $tree, $type = "standard", $folder = 1, $style = 1, $table = "express_order") { $code = ($tree === "") ? "" : (_render_tree_node(json_decode($tree, true)) ?: "<div></div>"); db("INSERT INTO page (page_id, page_name, page_type, page_folder, page_style, page_tree_json, page_tree_code) VALUES ($id, \'p$id\', \'$type\', $folder, $style, \'$tree\', \'$code\')"); if ($table) db("INSERT INTO {$table}_pages VALUES ($id, 1)"); }
function always($id, $kind = "express_order") { return pg_checkout_page_offline_always($kind, $id, 1); }
component(1, "express_order"); component(2, "", "{\"children\":[{\"sharedId\":1}]}"); component(3, "", "{\"children\":[{\"sharedId\":2}]}");
component(4, "faq"); component(9, "", "{\"children\":[{\"sharedId\":4},{\"sharedId\":1}]}"); component(5, "order_preview"); component(6, "shopping_cart");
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

// A page that shows the checkout by $open and no more after $close. Each half
// is a request of its own; the page's row offers offline payment.
function _page_no_longer_way($open, $close, $what)
{
	$ask = ' $out = array(always(10), pg_checkout_page_serves("express_order", "10"), array_column(pg_offline_payment_always_pages(), "page_name"));';
	$shown = _page_no_longer_run($open . $ask);

	if ($shown !== null) {
		pg_assert_same(array(1, true, array('p10')), $shown, $what);
		pg_assert_same(array(0, false, array()), _page_no_longer_run($open . ' ' . $close . $ask), $what . ', taken away');
	}
}

function test_page_no_longer_way_classic_page()
{
	_page_no_longer_way('page(10, "", "express order");', 'db("UPDATE page SET page_type = \'standard\'");', 'a classic page of the type');
}

function test_page_no_longer_way_live_layout()
{
	_page_no_longer_way('page(10, "{\"sharedId\":1}");', 'db("UPDATE page SET page_tree_json = \'{}\', page_tree_code = \'<p></p>\'");', 'the widget on the page');
}

function test_page_no_longer_way_shared_component()
{
	_page_no_longer_way('page(10, "{\"sharedId\":3}");', 'db("DELETE FROM shared_components WHERE id = 2");', 'in a component inside a component');
}

function test_page_no_longer_way_inside_another_widget()
{
	_page_no_longer_way('component(20, "faq", "{\"children\":[{\"sharedId\":2}]}"); page(10, "{\"sharedId\":20}");', 'db("UPDATE shared_components SET tree_json = \'{}\' WHERE id = 20");', 'in another widget\'s layout');
}

function test_page_no_longer_way_phone_design()
{
	_page_no_longer_way('page(10, ""); db("UPDATE page SET mobile_style_id = 2");', 'db("UPDATE page SET mobile_style_id = 0");', 'the style phones get');
}

function test_page_no_longer_way_experiment()
{
	_page_no_longer_way('page(10, "{\"sharedId\":4}"); page(11, "{\"sharedId\":1}", "standard", 98, 1, ""); $experiments[10] = array("variants" => array(array("draft_page_id" => 11)));', '$experiments = array();', 'a running experiment\'s variant');
}

function test_page_no_longer_way_pop_up()
{
	$open = 'page(10, "{\"sharedId\":4}"); db("INSERT INTO auto_dialogs (id, enabled, page, content, component_id) VALUES (1, \'1\', \'p1\', \'component\', 9)");';
	_page_no_longer_way($open, 'db("UPDATE auto_dialogs SET enabled = \'0\'");', 'a pop-up that opens on the page');
	_page_no_longer_way($open, 'db("UPDATE auto_dialogs SET page = \'other\'");', 'a pop-up, now for other pages');
	_page_no_longer_way(str_replace("'p1'", "''", $open), 'db("UPDATE auto_dialogs SET component_id = 4");', 'a pop-up of every page');
}

function test_page_no_longer_way_pop_up_for_visitors_with_a_cart()
{
	_page_no_longer_way('page(10, "{}"); db("INSERT INTO auto_dialogs (id, enabled, page, content, component_id, audience) VALUES (1, \'1\', \'\', \'component\', 9, \'cart\')");', 'db("DELETE FROM auto_dialogs");', 'the cart audience');
}

function test_page_no_longer_way_common_region()
{
	_page_no_longer_way('page(10, "", "standard", 1, 2);', 'db("UPDATE shared_components SET category = \'\'");', 'a common region of the style, made a component');
}

// Page regions are filled in after the common ones, so a tag typed into one
// draws nothing: it is no way to the page.
function test_page_no_longer_region_tag_in_a_page_region_draws_nothing()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/get_page_content.php');
	pg_assert_true(strrpos($source, "preg_match_all('/<cregion>") < strpos($source, "preg_match_all('/<pregion>"), 'no common region is filled in after the page regions');
	$out = _page_no_longer_run('page(10, ""); db("UPDATE style SET style_code = \'<pregion></pregion>\'"); db("INSERT INTO pregion (pregion_page, pregion_content) VALUES (10, \'<cregion>Checkout box</cregion>\')"); $out = array(always(10));');

	if ($out !== null) {
		pg_assert_same(array(0), $out);
	}
}

function test_page_no_longer_way_region_tag_in_a_designer_region()
{
	_page_no_longer_way('page(10, ""); db("UPDATE style SET style_code = \'<cregion>Outer</cregion>\'"); db("INSERT INTO cregion VALUES (3, \'Outer\', \'yes\', \'<cregion>Inner</cregion>\'), (4, \'Inner\', \'yes\', \'<cregion>Checkout box</cregion>\')");', 'db("UPDATE cregion SET cregion_content = \'\' WHERE cregion_id = 4");', 'a designer region in a designer region');
}

function test_page_no_longer_way_region_tag_in_dynamic_ad_and_login_regions()
{
	$box = '<cregion>Checkout box</cregion>';
	_page_no_longer_way('page(10, ""); db("UPDATE style SET style_code = \'<dregion>D</dregion>\'"); db("INSERT INTO dregion VALUES (\'D\', \'echo 1; ?>' . $box . '<?php\')");', 'db("DELETE FROM dregion");', 'a dynamic region');
	_page_no_longer_way('page(10, ""); db("UPDATE style SET style_code = \'<ad>A</ad>\'"); db("INSERT INTO ad_regions VALUES (1, \'A\')"); db("INSERT INTO ads VALUES (1, \'' . $box . '\', 1)");', 'db("DELETE FROM ads");', 'an ad region');

	foreach (array("'$box', '', '', ''" => 'signed in', "'', '', '', '$box'" => 'not signed in') as $columns => $who) {
		_page_no_longer_way('page(10, ""); db("UPDATE style SET style_code = \'<login>L</login>\'"); db("INSERT INTO login_regions VALUES (\'L\', ' . $columns . ')");', 'db("DELETE FROM login_regions");', 'a login region, ' . $who);
	}
}

function test_page_no_longer_way_system_region_header()
{
	_page_no_longer_way('page(10, ""); db("UPDATE style SET style_code = \'<system></system>\'"); db("UPDATE page SET system_region_footer = \'<cregion>Checkout box</cregion>\'");', 'db("UPDATE page SET system_region_footer = \'\'");', 'the system region\'s header or footer');
}

function test_page_no_longer_way_the_sites_own_code()
{
	$out = _page_no_longer_run('page(10, "{\"sharedId\":4}"); page(11, "{\"sharedId\":1}"); page(12, "{\"sharedId\":4}", "standard", 99);
$out[] = always(10);
foreach (array(10, 11, 12) as $id) pg_checkout_page_drawn_note("express_order", $id);
$out[] = always(10); $out[] = pg_checkout_page_serves("express_order", "10"); $out[] = array_keys($_SESSION["ecommerce"]["checkout_drawn"]["express_order"]); $out[] = always(12); $out[] = always(10, "order_preview");');

	if ($out !== null) {
		pg_assert_same(array(0, 1, true, array(10, 12), 0, 0), $out, 'drawn for this visit; a page whose stored layout says so needs no note, a binned one is none');
	}

	foreach (array('includes/fn/widgets_cart.php' => 'express_order', 'includes/fn/widgets_order_preview.php' => 'order_preview') as $file => $type_value) {
		pg_assert_contains("pg_checkout_page_drawn_note('" . $type_value . "', ", pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file), $file);
	}
}

function test_page_no_longer_reading_the_page_keeps_the_visitors_messages()
{
	$out = _page_no_longer_run('component(20, "express_order", "{\\"messages\\":1,\\"children\\":[]}"); component(21, "", "{\\"children\\":[{\\"sharedId\\":20}]}"); page(10, "{}");
db("INSERT INTO auto_dialogs (id, enabled, page, content, component_id) VALUES (1, \'1\', \'\', \'component\', 21)");
$out = array(always(10), $messages_used, pg_seo_rendering());');

	if ($out !== null) {
		pg_assert_same(array(1, 0, false), $out, 'the errors wait for the page that shows them');
	}
}

function test_page_no_longer_paytr_addresses()
{
	$ask = 'define("URL_SCHEME", "https://"); define("HOSTNAME", "shop.test"); define("PATH", "/"); function get_page_name($id) { return (string) db_value("SELECT page_name FROM page WHERE page_id = " . (int) $id); }
preg_match("/function pg_payment_paytr_return_urls.*?\n}\n/s", file_get_contents($pg_dir . "/includes/payments/paytr.php"), $m); eval($m[0]);
$out = pg_payment_paytr_return_urls(array("basket_id" => "10", "checkout_type" => "express_order"))["fail_url"];$out = array($out);';
	// The next page's row is read through mysqli; a page that serves no order asks for none.
	$gone = _page_no_longer_run('page(10, "{\"sharedId\":4}"); page(11, "{\"sharedId\":1}"); function pg_recycle_page_binned($id) { return false; } ' . $ask);

	if ($gone !== null) {
		pg_assert_same(array('https://shop.test/p11'), $gone, 'the site\'s checkout');
	}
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
