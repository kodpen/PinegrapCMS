<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the share picture of an Order Form page
 * (pg_order_form_share_picture()): the picture of the product group the drawn
 * form lists, or, where the page drew no form, of the group its own settings
 * name. Also that the head of a Catalog page without its region reads the
 * page's own group, and that a head names an item only while it is on.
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
 * What the function answers over a small shop in SQLite, each answer with the
 * number of its queries on the group, in a process of its own where a PHP
 * warning is an error.
 *
 * @return array|null null when this PHP has no SQLite
 */
function order_form_share_picture_run()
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
require_once($pg_dir . "/../tests/helpers/sqlite.php");
$db = pg_test_sqlite();
$db->exec("CREATE TABLE product_groups (id INT, enabled INT, image_name TEXT)");
$db->exec("CREATE TABLE order_form_pages (page_id INT, product_group_id INT)");
$db->exec("INSERT INTO product_groups VALUES (1, 1, \'one.jpg\'), (2, 1, \'two.jpg\'), (3, 1, \'\'), (4, 0, \'four.jpg\')");
$db->exec("INSERT INTO order_form_pages VALUES (11, 1), (13, 3), (14, 4), (10, 0)");
$queries = 0;
$off = false;
function pg_shop_off() { global $off; return $off; }
function pg_shop_picture_given($name) { return (string) $name; }
function db_value($sql) {
	global $db, $queries;
	$queries++;
	$value = $db->query($sql)->fetchColumn();
	return ($value === false) ? null : $value;
}
' . pg_test_function_source('pg_order_form_share_picture') . '
$ask = function ($page_id, $group_id = null) {
	global $queries;
	$queries = 0;
	$name = pg_order_form_share_picture($page_id, $group_id);
	return array($name, $queries);
};
$answer = array(
	"drawn" => $ask(11, "1"),
	"other_form" => $ask(11, "2"),
	"drawn_no_group" => $ask(10, "0"),
	"drawn_group_off" => $ask(14, "4"),
	"not_drawn" => $ask(11),
	"not_drawn_no_group" => $ask(10),
	"not_drawn_no_picture" => $ask(13),
	"not_drawn_group_off" => $ask(14),
	"no_settings" => $ask(99),
);
$off = true;
$answer["shop_off"] = array($ask(11, "1"), $ask(11));
echo json_encode($answer);');
}

function test_order_form_share_picture_of_the_drawn_form()
{
	$run = order_form_share_picture_run();

	if ($run === null) {
		return;
	}

	pg_assert_same('', isset($run['error']) ? $run['error'] : '');
	pg_assert_same(array('one.jpg', 1), $run['drawn']);
	pg_assert_same(array('two.jpg', 1), $run['other_form'], 'a region that draws another order form page shares its group');
	pg_assert_same(array('', 0), $run['drawn_no_group'], 'nothing is asked for a form without a group');
	pg_assert_same(array('', 1), $run['drawn_group_off']);
}

function test_order_form_share_picture_without_a_drawn_form()
{
	$run = order_form_share_picture_run();

	if ($run === null) {
		return;
	}

	pg_assert_same(array('one.jpg', 1), $run['not_drawn'], 'the group of the page\'s own settings, in one query');
	pg_assert_same(array('', 1), $run['not_drawn_no_group']);
	pg_assert_same(array('', 1), $run['not_drawn_no_picture']);
	pg_assert_same(array('', 1), $run['not_drawn_group_off']);
	pg_assert_same(array('', 1), $run['no_settings']);
}

function test_order_form_share_picture_while_the_shop_is_off()
{
	$run = order_form_share_picture_run();

	if ($run === null) {
		return;
	}

	pg_assert_same(array(array('', 0), array('', 0)), $run['shop_off']);
}

function test_a_group_no_region_set_is_known_as_unset()
{
	$content = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/get_page_content.php');
	$loop = strpos($content, "preg_match_all('/<system>.*?<\\/system>/i', \$content, \$regions);");

	pg_assert_true($loop !== false, 'the region loop');

	foreach (array('$catalog_product_group_id = null;', '$order_form_product_group_id = null;') as $start) {
		$at = strpos($content, $start);
		pg_assert_true(($at !== false) && ($at < $loop), $start);
	}

	pg_assert_contains('pg_order_form_share_picture($page_id, $order_form_product_group_id)', $content);
	pg_assert_contains("(\$page_type == 'catalog') && (\$catalog_product_group_id === null)", $content, 'the catalog page reads its own group');
}

function test_the_head_names_an_item_only_while_it_is_on()
{
	$content = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/get_page_content.php');
	$from = strpos($content, '// if there is an item id, then get meta data for item and output it');
	$to = strpos($content, '// The product or product group a visual-editor page shows names the', (int) $from);

	pg_assert_true(($from !== false) && ($to !== false), 'the reading of the item\'s meta data');

	$block = substr($content, $from, $to - $from);
	$gate = strpos($block, "if (\$row && \$row['enabled']) {");

	pg_assert_true($gate !== false, 'the item is asked whether it is switched on');
	pg_assert_same(1, preg_match('/image_name,\s+enabled\s+FROM \$sql_table/', $block), 'in the query that reads its texts');

	foreach (array('$page_title = ', '$page_meta_description = ', '$image_name = ') as $use) {
		pg_assert_same(1, substr_count($block, $use), $use);
		pg_assert_true(strpos($block, $use) > $gate, $use);
	}
}
