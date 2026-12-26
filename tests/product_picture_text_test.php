<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the alt texts of products' pictures on the shop's pages
 * (includes/fn/product_picture_text.php and the readers in shop_pictures.php):
 * they stand on every image that shows the picture, a page asks for them
 * once, and a page without one prints what it printed before.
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

/**
 * What the functions answer over a small shop in SQLite, in a process of its
 * own.
 *
 * @return array|null null when this PHP has no SQLite
 */
function product_picture_text_run()
{
	static $answer = false;

	if ($answer !== false) {
		return $answer;
	}

	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		return $answer = null;
	}

	return $answer = pg_test_php_run('
set_error_handler(function ($level, $message, $file, $line) {
	throw new ErrorException($message, 0, $level, $file, $line);
});
define("PG_FUNCTIONS_DIR", $pg_dir);
define("PATH", "/shop/");
define("HOSTNAME_SETTING", "shop.example");
$db = new PDO("sqlite::memory:");
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$db->exec("CREATE TABLE products (id INTEGER, image_name TEXT, image_alt TEXT)");
$db->exec("CREATE TABLE products_images_xref (product INTEGER, file_name TEXT, sort_order INTEGER, alt TEXT)");
$insert = $db->prepare("INSERT INTO products VALUES (?, ?, ?)");
$emoji = "Mug \u{2615} \"red\" <5 cm> & co";
foreach (array(array(1, "Red Mug.jpg", $emoji), array(2, "plain.jpg", ""), array(3, "https://cdn.example/a%20b.jpg?w=9", "Far away"), array(4, "Red Mug.jpg", "The set"), array(5, "long.jpg", str_repeat("\u{15F}", 255))) as $row) $insert->execute($row);
$db->exec("INSERT INTO products_images_xref VALUES (1, \'side.jpg\', 1, \'From the side\'), (1, \'back.jpg\', 2, \'\')");
$ready = true;
$translated = false;
$queries = 0;
function pg_schema_has() { global $ready; return $ready; }
function db_items($sql) { global $db, $queries; $queries++; return $db->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES, "UTF-8"); }
function pg_carousel_image_label($number, $total) { return "Image " . $number . " of " . $total; }
function pg_address_is_outside($url) { return strpos($url, "shop.example") === false; }
function pg_tr_active() { global $translated; return $translated; }
function pg_tr_load() {}
function pg_tr_language() { return "tr"; }
function pg_tr_map_load($language) {}
function pg_tr_data_text($text) { return ($text === "From the side") ? "Yandan" : $text; }
function pg_product_rows_pictures_shown($rows) { return $rows; }
eval(preg_replace("/^(<\\?php|\\s*require_once\\(.*)$/m", "", str_replace("\\r\\n", "\\n", file_get_contents(PG_FUNCTIONS_DIR . "/includes/fn/shop_pictures.php"))));
eval(preg_replace("/^(<\\?php|\\s*require_once\\(.*)$/m", "", str_replace("\\r\\n", "\\n", file_get_contents(PG_FUNCTIONS_DIR . "/includes/fn/product_picture_text.php"))));
$page = "<p>A page <img src=\'/shop/plain.jpg\' alt=\'\'><img src=/shop/plain.jpg></p>";
$out = array("nothing_drawn" => array(pg_shop_html_with_texts($page) === $page, $queries));
pg_shop_rows_pictures(array(array("id" => 2, "name" => "Plain", "image_name" => "plain.jpg")));
$out["no_text"] = array(pg_shop_html_with_texts($page) === $page, $queries);
$rows = array(
	array("id" => 1, "type" => "product", "name" => "MUG-1", "short_description" => "Red Mug", "image_name" => "Red Mug.jpg"),
	array("id" => 3, "type" => "product", "name" => "FAR", "image_name" => "https://cdn.example/a%20b.jpg?w=9"),
	array("id" => 5, "type" => "product group", "name" => "A set", "image_name" => "long.jpg"),
);
$queries = 0;
pg_shop_rows_pictures($rows);
$html = function ($html) { return pg_shop_html_with_texts($html); };
$out["images"] = array_map($html, array(
	"empty" => "<img src=\"/shop/Red%20Mug.jpg?v=12&amp;w=480\" class=\"image\" alt=\"\" />",
	"missing" => "<img src=\"/shop/Red%20Mug.jpg\">",
	"bare" => "<img alt src=/shop/side.jpg>",
	"name" => "<img alt=\"Red Mug\" src=\"/shop/side.jpg\">",
	"code" => "<img alt=\"MUG-1\" src=\"https://shop.example/shop/side.jpg\">",
	"bound" => "<img src=\"/shop/side.jpg\" alt=\"Something\" data-pg-bind=\"src:image_url;alt:name\">",
	"numbered" => "<div class=\"carousel-item\"><img src=\"/shop/side.jpg\" class=\"d-block w-100\" alt=\"Image 2 of 3\"></div>",
	"link" => "<a class=\"pg-carousel-slide-link\" href=\"/shop/side.jpg\" data-fancybox=\"g\" aria-label=\"Image 2 of 3\"><img src=\"/shop/side.jpg\" alt=\"\"></a>",
	"outside" => "<img src=\"https://cdn.example/a%20b.jpg?w=9\" alt=\"\">",
	"twice" => $html("<img src=\"/shop/side.jpg\" alt=\"\">"),
));
$out["queries"] = $queries;
$kept = array(
	"<p><img src=\"/shop/side.jpg\" alt=\"Our workshop\"></p>",
	"<img src=\"/shop/back.jpg\" alt=\"\">",
	"<img src=\"/shop/long.jpg\" alt=\"A set\">",
	"<img src=\"/shop/files/side.jpg\" alt=\"\">",
	"<img src=\"https://other.example/shop/side.jpg\" alt=\"\">",
	"<img data-src=\"/shop/side.jpg\" title=\" src=\'/shop/side.jpg\' \" alt=\"\">",
	"<script>var a = \'<img src=\"/shop/side.jpg\" alt=\"\">\';</script>",
	"<!-- <img src=\"/shop/side.jpg\" alt=\"\"> -->",
	"<a href=\"/shop/side.jpg\" aria-label=\"Download\">x</a><img src=\"/x.png\">",
);
$out["kept"] = array_values(array_diff($kept, array_map($html, $kept)));
$out["long"] = pg_shop_picture_text(5, "LONG.jpg");
$queries = 0;
$out["one"] = array(pg_shop_picture_text(1, "side.jpg"), pg_shop_picture_text(1, "back.jpg"), pg_shop_picture_text(2, "plain.jpg"), pg_shop_picture_text(1, ""), pg_shop_picture_text_field(1, "side.jpg"), pg_shop_picture_text_field(1, "back.jpg"), $queries);
$out["share"] = array(pg_shop_share_image(array("url" => "u", "alt" => "File"), 1, "side.jpg"), pg_shop_share_image(array("url" => "u", "alt" => "File"), 1, "back.jpg"), pg_shop_share_image(null, 1, "side.jpg"), pg_shop_share_image(array("url" => "u", "alt" => ""), 0, "side.jpg"));
$shared = "<img src=\"/shop/Red%20Mug.jpg\" alt=\"\">";
$out["shared"] = array(pg_shop_html_with_texts($shared, array(4)), pg_shop_html_with_texts(pg_shop_html_with_texts($shared), array(4)));
$translated = true;
$out["translated"] = array(pg_shop_html_with_texts("<img src=\"/shop/side.jpg\" alt=\"\">"), pg_shop_picture_text(1, "side.jpg"));
$out["emoji"] = $emoji;
$ready = false;
$state = &pg_shop_pictures_state();
$state = array("unread" => array(), "texts" => array(), "names" => array());
$queries = 0;
pg_shop_rows_pictures($rows);
$out["old"] = array(pg_shop_html_with_texts($shared) === $shared, $queries);
echo json_encode($out);');
}

function test_product_picture_text_a_page_without_one_is_as_it_was()
{
	$run = product_picture_text_run();

	if ($run === null) {
		return;
	}

	pg_assert_same('', isset($run['error']) ? $run['error'] : '');
	pg_assert_same(array(true, 0), $run['nothing_drawn'], 'a page with no product asks for nothing');
	pg_assert_same(array(true, 1), $run['no_text']);
	pg_assert_same(array(true, 0), $run['old'], 'a site whose update has not run yet');
}

function test_product_picture_text_stands_on_every_image()
{
	$run = product_picture_text_run();

	if ($run === null) {
		return;
	}

	$mug = 'Mug ☕ &quot;red&quot; &lt;5 cm&gt; &amp; co';
	pg_assert_same(array(
		'empty'    => '<img data-pg-alt="" src="/shop/Red%20Mug.jpg?v=12&amp;w=480" class="image" alt="' . $mug . '" />',
		'missing'  => '<img data-pg-alt="" alt="' . $mug . '" src="/shop/Red%20Mug.jpg">',
		'bare'     => '<img data-pg-alt="" alt="From the side" src=/shop/side.jpg>',
		'name'     => '<img data-pg-alt="Red Mug" alt="From the side" src="/shop/side.jpg">',
		'code'     => '<img data-pg-alt="MUG-1" alt="From the side" src="https://shop.example/shop/side.jpg">',
		'bound'    => '<img data-pg-alt="Something" src="/shop/side.jpg" alt="From the side" data-pg-bind="src:image_url;alt:name">',
		'numbered' => '<div class="carousel-item"><img data-pg-alt="Image 2 of 3" src="/shop/side.jpg" class="d-block w-100" alt="From the side"></div>',
		'link'     => '<a data-pg-alt="Image 2 of 3" class="pg-carousel-slide-link" href="/shop/side.jpg" data-fancybox="g" aria-label="From the side"><img data-pg-alt="" src="/shop/side.jpg" alt="From the side"></a>',
		'outside'  => '<img data-pg-alt="" src="https://cdn.example/a%20b.jpg?w=9" alt="Far away">',
		'twice'    => '<img data-pg-alt="" src="/shop/side.jpg" alt="From the side">',
	), $run['images']);
	pg_assert_same(1, $run['queries'], 'one query for all of them');
	pg_assert_same(str_repeat('ş', 255), $run['long']);
}

function test_product_picture_text_leaves_what_is_not_its_own()
{
	$run = product_picture_text_run();

	if ($run !== null) {
		pg_assert_same(array(), $run['kept'], 'an alt written by hand, a picture without a text, a group\'s, another address, a script and a comment');
	}
}

function test_product_picture_text_for_data_and_the_share_card()
{
	$run = product_picture_text_run();

	if ($run === null) {
		return;
	}

	pg_assert_same(array('From the side', '', '', '', array('image_alt' => 'From the side'), array(), 0), $run['one'], 'read with the page\'s');
	pg_assert_same('From the side', $run['share'][0]['alt']);
	pg_assert_same('File', $run['share'][1]['alt'], 'the file\'s own description stays without one');
	pg_assert_same(null, $run['share'][2]);
	pg_assert_same('', $run['share'][3]['alt'], 'a product group\'s picture has no text');
	pg_assert_same(array_fill(0, 2, '<img data-pg-alt="" src="/shop/Red%20Mug.jpg" alt="The set">'), $run['shared'], 'the page\'s own product before another with the same picture');
	pg_assert_same(array('<img data-pg-alt="" src="/shop/side.jpg" alt="Yandan">', 'Yandan'), $run['translated']);
}

// The places that pass their HTML or their data through these functions.
function test_product_picture_text_is_asked_wherever_a_picture_goes_out()
{
	foreach (array(
		array('includes/fn/designer.php', 'pg_shop_html_with_texts(pg_sw_finish_widget_html($out, $scope))', 1),
		array('includes/fn/content.php', 'return pg_shop_html_with_texts(ob_get_clean());', 1),
		array('includes/fn/widgets_catalog.php', 'pg_shop_html_with_texts(', 2),
		array('includes/fn/widgets_catalog.php', "['picture_texts'][]", 1),
		array('includes/fn/cart_held.php', 'pg_shop_html_with_texts(', 1),
		array('get_catalog.php', 'return pg_shop_html_with_texts(', 1),
		array('get_search_results.php', 'return pg_shop_html_with_texts(', 2),
		array('get_catalog_detail.php', 'pg_shop_html_with_texts(', 2),
		array('get_catalog_detail.php', 'pg_shop_picture_text_field(', 2),
		array('get_cross_sell_items.php', 'pg_shop_picture_text_field(', 1),
		array('get_page_content.php', 'pg_shop_share_image(', 2),
		array('includes/fn/seo.php', 'pg_shop_picture_texts(', 1),
		array('includes/panel/commerce.php', 'pg_shop_picture_texts(', 1),
		array('includes/fn/product_view_shop.php', 'pg_shop_picture_text(', 1),
		array('includes/fn/catalog_list_choice.php', 'pg_shop_picture_text(', 1),
	) as $place) {
		pg_assert_same($place[2], substr_count(pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $place[0]), $place[1]), $place[0] . ': ' . $place[1]);
	}

	foreach (array('assets/js/pg_civ_variants.js', 'assets/js/pg_product_view.js', 'assets/js/pg_catalog_choice.js', 'frontend.src.js', 'cross_sell.src.js') as $script) {
		pg_assert_same(0, preg_match('/alt="\' \+ (?!escAttr\()(?:p|item|product)/', pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $script)), $script . ' sets it as a value');
	}
}
