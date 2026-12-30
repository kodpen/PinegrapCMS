<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the name of a product group offered for translation
 * (includes/translate/content.php: pg_tr_catalog_owner_segments(),
 * pg_tr_store_owner_type()): the name whatever the Short Description holds,
 * once where both boxes hold the same words; a product's SKU never. And for
 * the lines that join the name to other words (the filter chip, the classic
 * pick list).
 * The functions run in a PHP process of their own on a small database layer.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/translate/search.php');
require_once(__DIR__ . '/helpers/function_text.php');

/**
 * Runs $code in a PHP process of its own over the catalog $tables and answers
 * what it left in $out, with the statements it sent under "sql".
 *
 * @param array  $tables table => rows, each with the boxes it needs
 * @param string $code
 * @return array
 */
function translate_group_name_run(array $tables, $code)
{
	$file = tempnam(sys_get_temp_dir(), 'pggroupname');

	$script = '<?php' . "\n"
		. 'define("PG_FUNCTIONS_DIR", ' . var_export(PG_FUNCTIONS_DIR, true) . ');' . "\n"
		. '$tables = ' . var_export($tables, true) . ';' . "\n"
		. pg_test_function_text('includes/fn/core.php', 'pg_dom_html') . "\n"
		. <<<'PHP'
define('PATH', '/');
define('HOSTNAME', 'example.com');
define('ECOMMERCE', true);
define('TRANSLATION_READY', true);
define('TRANSLATION_SOURCE_LANGUAGE', 'tr');

$sql_log = array();
$strings = array();
$uses = array();

class db { public static $con = null; }

function e($value) { return addslashes((string) $value); }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function pg_schema_has($table, $column = null) { return true; }

function db_items($sql)
{
	global $tables, $strings, $uses, $sql_log;

	$sql_log[] = $sql = preg_replace('/\s+/', ' ', trim($sql));

	if (preg_match('/^SELECT (.+) FROM (products|product_groups)\b/', $sql, $m)) {
		$rows = array();

		foreach ($tables[$m[2]] ?? array() as $row) {
			if (preg_match("/ id = '(\d+)'/", $sql, $one) && ((int) $one[1] !== (int) $row['id'])) {
				continue;
			}

			// Only the columns asked for, as a database answers.
			$columns = explode(', ', $m[1]);
			$rows[] = array_intersect_key($row + array_fill_keys($columns, ''), array_flip($columns));
		}

		return $rows;
	}

	if (strpos($sql, 'SELECT id, hash FROM translation_strings') === 0) {
		$rows = array();

		foreach ($strings as $hash => $id) {
			if (strpos($sql, "'" . $hash . "'") !== false) {
				$rows[] = array('id' => $id, 'hash' => $hash);
			}
		}

		return $rows;
	}

	if (strpos($sql, 'SELECT owner_id, field, string_id, prev_string_id FROM translation_uses') === 0) {
		return $uses;
	}

	return array();
}

function db_value($sql) { global $sql_log, $uses; $sql_log[] = $sql; if (strpos($sql, 'MAX(id) FROM translation_uses') !== false) { return count($uses); } return (strpos($sql, 'information_schema') !== false) ? 1 : ''; }
function db_values($sql) { global $sql_log; $sql_log[] = $sql; return array(); }

function db_q($sql, $values = array()) { return db($sql); }

function db($sql)
{
	global $strings, $uses, $sql_log;

	$sql_log[] = $sql = preg_replace('/\s+/', ' ', trim($sql));

	if (strpos($sql, 'INSERT INTO translation_strings') === 0) {
		preg_match_all("/\('([0-9a-f]{20,})',/", $sql, $m);

		foreach ($m[1] as $hash) {
			$strings += array($hash => count($strings) + 1);
		}
	}

	// The rows held before the new ones went in.
	if (preg_match('/^DELETE FROM translation_uses .* AND id <= (\d+)$/', $sql, $m)) {
		$uses = array_slice($uses, (int) $m[1]);
	}

	if (strpos($sql, 'INSERT INTO translation_uses') === 0) {
		preg_match_all("/\('(\d+)', '(\w+)', '(\d+)', '\w+', '([^']+)', '\d+', '(\d+)', '\d+'\)/", $sql, $m, PREG_SET_ORDER);

		foreach ($m as $use) {
			$uses[] = array('string_id' => $use[1], 'owner_id' => $use[3], 'field' => $use[4], 'prev_string_id' => $use[5]);
		}
	}

	return true;
}

require PG_FUNCTIONS_DIR . '/includes/fn/translate.php';
require PG_FUNCTIONS_DIR . '/includes/fn/widget_helpers.php';
pg_tr_load();
require_once PG_FUNCTIONS_DIR . '/includes/translate/content.php';

// owner id => array(field => text)
function shown(array $by_owner)
{
	return array_map(function ($segments) { return array_column($segments, 'text', 'field'); }, $by_owner);
}

PHP
		. $code . "\n" . 'echo "\n" . json_encode(array("out" => $out, "sql" => $sql_log));';

	file_put_contents($file, $script);
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' 2>&1', $lines);
	unlink($file);

	$answer = json_decode((string) end($lines), true);

	return is_array($answer) ? $answer : array('out' => implode("\n", $lines), 'sql' => array());
}

// A group with a name alone offers its name, one with only spaces in the box too.
function test_translate_group_name_offered_without_short_description()
{
	$run = translate_group_name_run(array('product_groups' => array(
		array('id' => 5, 'name' => 'Etkinlik Kaydı', 'short_description' => '', 'full_description' => '<p>Bir metin.</p>'),
		array('id' => 6, 'name' => 'Sınav', 'short_description' => '  '),
		array('id' => 7, 'name' => 'Hediye & Kart', 'short_description' => null),
	)), '$out = shown(pg_tr_catalog_owner_segments("product_group"));');

	pg_assert_same(array(
		5 => array('name' => 'Etkinlik Kaydı', 'full_description' => 'Bir metin.'),
		6 => array('name' => 'Sınav'),
		7 => array('name' => 'Hediye & Kart'),
	), $run['out']);
}

// The tree and the breadcrumb print the name, the card the Short Description:
// both are offered.
function test_translate_group_name_offered_beside_short_description()
{
	$run = translate_group_name_run(array('product_groups' => array(
		array('id' => 44, 'name' => 'Services Project', 'short_description' => 'Support Project', 'title' => 'Support'),
	)), '$out = shown(pg_tr_catalog_owner_segments("product_group"));');

	pg_assert_same(array(44 => array('name' => 'Services Project', 'short_description' => 'Support Project', 'title' => 'Support')), $run['out']);
}

// The same words in both boxes are one text, spaces around them aside.
function test_translate_group_name_same_words_offered_once()
{
	$run = translate_group_name_run(array('product_groups' => array(
		array('id' => 5, 'name' => 'Aksesuarlar', 'short_description' => 'Aksesuarlar'),
		array('id' => 6, 'name' => 'Hediye  Kartı ', 'short_description' => 'Hediye Kartı'),
	)), '$out = array_map(function ($segments) { return array_column($segments, "field"); }, pg_tr_catalog_owner_segments("product_group"));');

	pg_assert_same(array(5 => array('short_description'), 6 => array('short_description')), $run['out']);
}

// A product without a Product Name shows its SKU, which is not offered.
function test_translate_group_name_leaves_products()
{
	$run = translate_group_name_run(array('products' => array(
		array('id' => 1, 'name' => 'SKU kodu', 'short_description' => ''),
		array('id' => 2, 'name' => 'SKU kodu', 'short_description' => 'Kırmızı kalem'),
	)), '$out = shown(pg_tr_catalog_owner_segments("product"));');

	pg_assert_same(array(2 => array('short_description' => 'Kırmızı kalem')), $run['out']);
	pg_assert_false(strpos(implode("\n", $run['sql']), 'name, short_description'), 'the SKU is not read');
}

// One group read on its save, and all of them, take one read of the table.
function test_translate_group_name_one_read()
{
	$groups = array(
		array('id' => 5, 'name' => 'Bir', 'short_description' => ''),
		array('id' => 6, 'name' => 'İki', 'short_description' => ''),
	);

	$run = translate_group_name_run(array('product_groups' => $groups), '$out = shown(pg_tr_catalog_owner_segments("product_group", 6));');
	pg_assert_same(array(6 => array('name' => 'İki')), $run['out']);
	pg_assert_same(1, count(preg_grep('/FROM product_groups/', $run['sql'])), 'one group');

	$run = translate_group_name_run(array('product_groups' => $groups), '$out = shown(pg_tr_catalog_owner_segments("product_group"));');
	pg_assert_same(1, count(preg_grep('/FROM product_groups/', $run['sql'])), 'all groups');
}

// Filling in the Short Description adds its text and keeps the name's; the
// same words typed there keep the one string, so its translation stays.
function test_translate_group_name_stays_when_short_description_changes()
{
	$run = translate_group_name_run(array('product_groups' => array(array('id' => 5, 'name' => 'Sınav', 'short_description' => ''))), <<<'PHP'
$out = array();

foreach (array('', 'Sınav başvurusu', 'Sınav', '') as $typed) {
	$tables['product_groups'][0]['short_description'] = $typed;
	pg_tr_extract_owner('product_group', 5);
	$out[] = array_map(function ($use) {
		return $use['field'] . ' ' . $use['string_id'] . ' < ' . $use['prev_string_id'];
	}, $uses);
}
PHP
	);

	pg_assert_same(array(
		array('name 1 < 0'),
		array('name 1 < 0', 'short_description 2 < 0'),
		array('short_description 1 < 2'),
		array('name 1 < 0'),
	), $run['out']);
}

// The shop's search on a translated page reads the name as a title.
function test_translate_group_name_is_a_title_in_the_search()
{
	$texts = pg_tr_search_catalog_texts(array(
		array('owner_type' => 'product_group', 'owner_id' => 5, 'field' => 'name', 'text' => 'Exam'),
		array('owner_type' => 'product_group', 'owner_id' => 5, 'field' => 'short_description', 'text' => 'Exam entry'),
	));

	pg_assert_same(array('product_group:5' => array('seo' => "Exam\nExam entry", 'body' => '')), $texts);
}

// A line that joins the name to other words is no text of the store: the name
// is translated before it is joined.
function test_translate_group_name_translated_before_it_is_joined()
{
	$listing = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets_catalog.php');
	pg_assert_true(strpos($listing, "'Category: {var:1}', 'vars' => array(pg_tr_data_text(\$active_group_name) ?:") !== false, 'the filter chip');

	$options = pg_test_function_text('includes/fn/forms.php', 'get_product_group_options');
	pg_assert_same(2, substr_count($options, "\$indentation . h(pg_tr_data_text(\$child_product_group['name']))"), 'the pick list');
}
