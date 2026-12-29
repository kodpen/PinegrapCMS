<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the language of a page's structured data (includes/fn/seo.php):
 * on a page drawn in another language the product's block, its breadcrumb
 * and the lists' ItemList say the words the visitor reads there, a text with
 * no translation as it is, and the codes and brand never change.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/function_text.php');
require_once(__DIR__ . '/helpers/php_run.php');

/**
 * Runs $code in a PHP process of its own with the store's real lookup over a
 * handful of translations; $active is whether the page is drawn in another
 * language. $reads counts the statements sent.
 *
 * @param string $code
 * @param bool   $active
 * @return array|null
 */
function translated_jsonld_run($code, $active)
{
	$functions = '';

	foreach (array(
		'includes/fn/seo.php' => array('pg_jsonld_page_text', 'pg_jsonld_product_name', 'pg_product_jsonld_description', 'pg_product_jsonld_category',
			'pg_product_breadcrumb_items', 'pg_product_breadcrumb_jsonld', 'pg_item_list_jsonld', 'pg_catalog_list_jsonld', 'pg_catalog_group_list_jsonld'),
		'includes/fn/widgets_catalog.php' => array('_pg_catalog_group_paths', '_pg_catalog_product_group_paths'),
		'includes/fn/widgets.php' => array('pg_sw_submitted_form_rss_text', 'pg_sw_rss_text_of_rows'),
		'includes/fn/widget_helpers.php' => array('_pg_product_rss_title', '_pg_product_rss_description'),
	) as $file => $names) {
		foreach ($names as $name) {
			$functions .= pg_test_function_text($file, $name) . "\n";
		}
	}

	return pg_test_php_run('
set_error_handler(function ($level, $message, $file, $line) {
	throw new ErrorException($message, 0, $level, $file, $line);
});
define("PG_FUNCTIONS_DIR", $pg_dir);
define("URL_SCHEME", "https://");
define("HOSTNAME_SETTING", "shop.example");
define("PATH", "/");
define("TITLE", "Dükkan");
$active = ' . var_export((bool) $active, true) . ';
$reads = 0;
$words = array(
	"Kablosuz Kulaklık" => "Wireless \"Pro\" Headphones </script>",
	"Hoparlör" => "مكبر صوت",
	"Otuz saat pil." => "Thirty hours of battery.",
	"Birinci bölüm." => "First part.",
	"Mağaza" => "Shop",
	"Elektronik" => "Electronics",
	"PGS-1" => "Never",
	"Bakım" => "Care",
	"rehberi" => "guide",
);
function e($value) { return addslashes((string) $value); }
function h($value) { return htmlspecialchars((string) $value, ENT_QUOTES, "UTF-8"); }
function lang($text) { return is_array($text) ? $text["string"] : $text; }
function pg_schema_has() { return false; }
function pg_tr_active() { return $GLOBALS["active"]; }
function pg_tr_load() {}
function pg_tr_language() { return "en"; }
function pg_widget_load() {}
function pg_jsonld_site_name($title) { return $title; }
function encode_url_path($path) { return rawurlencode($path); }
function pg_form_list_view_search_fields($rows) { return $rows; }
function convert_html_to_text($html) { return trim(strip_tags($html)); }
function pg_build_breadcrumb_jsonld($items) { return array_column($items, "name"); }
function db_items($sql) {
	$GLOBALS["reads"]++;
	if (strpos($sql, "FROM translations") !== false) {
		$rows = array();
		foreach ($GLOBALS["words"] as $source => $text) {
			$rows[] = array("hash" => pg_tr_hash($source, "text"), "text" => $text, "engine" => "google", "status" => "machine");
		}
		return $rows;
	}
	if (strpos($sql, "FROM product_groups") !== false) {
		return array(array("id" => 1, "parent_id" => 0, "name" => "Mağaza"), array("id" => 2, "parent_id" => 1, "name" => "Elektronik"), array("id" => 3, "parent_id" => 2, "name" => "Ses"));
	}
	if (strpos($sql, "products_groups_xref") !== false) {
		return array(array("pid" => 7, "gid" => 2), array("pid" => 8, "gid" => 3));
	}
	if (strpos($sql, "FROM form_data") !== false) {
		return array(
			array("data" => "Bakım", "type" => "standard", "rss_field" => "title", "field_name" => "a", "field_id" => 1),
			array("data" => "rehberi", "type" => "standard", "rss_field" => "title", "field_name" => "b", "field_id" => 2),
		);
	}
	throw new RuntimeException($sql);
}
function db_item($sql) { throw new RuntimeException("one text at a time: " . $sql); }
function db_value($sql) { throw new RuntimeException("one text at a time: " . $sql); }
require_once $pg_dir . "/includes/translate/store.php";
require_once $pg_dir . "/includes/translate/extract.php";
require_once $pg_dir . "/includes/translate/render.php";
require_once $pg_dir . "/includes/translate/content.php";
' . $functions . $code);
}

// What each block says on a page in another language and on one in the
// site's own.
function translated_jsonld_blocks($active)
{
	return translated_jsonld_run('
$row = array("id" => 7, "name" => "PGS-1", "short_description" => "Kablosuz Kulaklık", "address_name" => "kulaklik", "meta_description" => "Otuz saat pil.", "full_description" => "");
$rows = array($row, array("id" => 8, "short_description" => "Hoparlör") + $row, array("id" => 9, "short_description" => "Çevrilmemiş") + $row, array("id" => 10, "short_description" => "") + $row);
$names = function ($list) { return array_column($list["itemListElement"], "name"); };
$out = array(
	"name" => pg_jsonld_product_name($row),
	"meta" => pg_product_jsonld_description($row),
	"full" => pg_product_jsonld_description(array("meta_description" => "", "full_description" => "<p>Birinci bölüm.</p> <p>İkinci bölüm.</p>") + $row),
	"category" => array(pg_product_jsonld_category(7, 1), pg_product_jsonld_category(8, 1)),
	"feed" => _pg_catalog_product_group_paths(1)[7],
	"breadcrumb" => pg_product_breadcrumb_jsonld(array("name" => "Mağaza", "page_name" => "magaza"), pg_jsonld_product_name($row), "https://shop.example/x"),
	"catalog" => $names(pg_catalog_list_jsonld($rows, "https://shop.example/", "magaza", "urun")),
	"group" => $names(pg_catalog_group_list_jsonld($rows, "https://shop.example/", "urun")),
	"record" => array(pg_sw_submitted_form_rss_text(1)["title"], pg_sw_submitted_form_rss_text(1, array(), "pg_jsonld_page_text")["title"]),
	"scope" => pg_tr_render_scope(),
	"counted" => pg_tr_render_counter()["machine"],
);
echo json_encode($out);', $active);
}

function test_translated_jsonld_says_what_the_page_says()
{
	$run = translated_jsonld_blocks(true);

	if ($run === null) {
		return;
	}

	pg_assert_same('', isset($run['error']) ? $run['error'] : '');
	pg_assert_same('Wireless "Pro" Headphones </script>', $run['name']);
	pg_assert_same('Thirty hours of battery.', $run['meta']);
	pg_assert_same('First part. İkinci bölüm.', $run['full'], 'a block of the text without a translation stays');
	pg_assert_same(array('Shop > Electronics', 'Shop > Electronics > Ses'), $run['category'], 'each group by its own name');
	pg_assert_same('Mağaza > Elektronik', $run['feed'], 'the feeds keep the site\'s own names');
	pg_assert_same(array('Dükkan', 'Shop', 'Wireless "Pro" Headphones </script>'), $run['breadcrumb']);

	$names = array('Wireless "Pro" Headphones </script>', 'مكبر صوت', 'Çevrilmemiş', 'PGS-1');
	pg_assert_same($names, $run['catalog'], 'a stock code is never translated');
	pg_assert_same($names, $run['group']);
	pg_assert_same(array('Bakım rehberi', 'Care guide'), $run['record'], 'each title field, for the list alone');
	pg_assert_same('own', $run['scope'], 'the words are counted as data');
	pg_assert_same(0, $run['counted'], 'and take no part in the page\'s verdict');
}

function test_translated_jsonld_leaves_the_sites_own_language()
{
	$run = translated_jsonld_blocks(false);

	if ($run === null) {
		return;
	}

	pg_assert_same('', isset($run['error']) ? $run['error'] : '');
	pg_assert_same('Kablosuz Kulaklık', $run['name']);
	pg_assert_same('Otuz saat pil.', $run['meta']);
	pg_assert_same('Birinci bölüm. İkinci bölüm.', $run['full']);
	pg_assert_same(array('Mağaza > Elektronik', 'Mağaza > Elektronik > Ses'), $run['category']);
	pg_assert_same(array('Dükkan', 'Mağaza', 'Kablosuz Kulaklık'), $run['breadcrumb']);
	pg_assert_same(array('Kablosuz Kulaklık', 'Hoparlör', 'Çevrilmemiş', 'PGS-1'), $run['catalog']);
	pg_assert_same(array('Bakım rehberi', 'Bakım rehberi'), $run['record']);
}

// A long list reads the language's translations once, as the page's own pass
// does, and nothing at all in the site's own language.
function test_translated_jsonld_reads_a_long_list_at_once()
{
	$code = '
$rows = array();
for ($i = 1; $i <= 48; $i++) $rows[] = array("id" => $i, "name" => "PGS-" . $i, "short_description" => ($i % 2) ? "Hoparlör" : "Ürün " . $i, "address_name" => "urun-" . $i);
$count = count(pg_catalog_list_jsonld($rows, "https://shop.example/", "magaza", "urun")["itemListElement"]);
$list = $reads;
pg_tr_map_load("en");
echo json_encode(array($count, $list, $reads));';
	$run = translated_jsonld_run($code, true);

	if ($run === null) {
		return;
	}

	pg_assert_same(array(48, 1, 1), $run, 'one statement, the one the page itself needs');
	pg_assert_same(array(48, 0, 1), translated_jsonld_run($code, false), 'none in the site\'s own language');
}

// Both product builders, the form list and the category take these words.
function test_translated_jsonld_wiring()
{
	$page = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/get_page_content.php');

	pg_assert_contains("'name'     => (\$item['short_description'] != '') ? pg_jsonld_page_text(\$item['short_description']) : \$item['name']", $page, 'the classic page');
	pg_assert_contains('pg_jsonld_product_name($product)', pg_test_function_text('includes/fn/widgets_catalog.php', '_pg_build_product_jsonld'), 'the widget');
	pg_assert_contains("pg_sw_submitted_form_rss_text(\$record['id'], array(), 'pg_jsonld_page_text')", pg_test_function_text('includes/fn/widgets.php', 'pg_sw_form_list_jsonld'), 'the form list');
}
