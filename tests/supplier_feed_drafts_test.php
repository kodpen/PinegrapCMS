<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for includes/fn/supplier_feed_drafts.php: a record's pictures, the
 * names a category is looked up by, a variant set's name, the spool file and
 * line of a record, which records become which drafts, and the size, room,
 * memory and time a picture is fetched with.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/supplier_feed_sync.php');
require_once(__DIR__ . '/helpers/php_run.php');

function test_supplier_feed_drafts_record_images()
{
	$record = array(
		'Resimler/Resim'    => 'https://cdn.example.com/a.jpg',
		'Resimler/Resim[2]' => 'http://cdn.example.com/b.jpg',
		'Resimler/Resim[3]' => 'https://cdn.example.com/a.jpg',
		'Resimler/Resimx'   => 'https://cdn.example.com/other.jpg',
	);

	pg_assert_same(array('https://cdn.example.com/a.jpg', 'http://cdn.example.com/b.jpg'), pg_supplier_feed_record_images($record, 'Resimler/Resim'), 'the key and its repeats, each address once');
	pg_assert_same(array(), pg_supplier_feed_record_images($record, ''), 'no mapped field, no pictures');

	$one = array('images' => 'https://x.test/1.jpg, https://x.test/2,3.jpg;//x.test/4.jpg | https://x.test/5.jpg');

	pg_assert_same(array('https://x.test/1.jpg', 'https://x.test/2,3.jpg', '//x.test/4.jpg', 'https://x.test/5.jpg'), pg_supplier_feed_record_images($one, 'images'), 'one value split before each address, a comma inside one kept');
	pg_assert_same(array('https://x.test/1.jpg', 'https://x.test/2,3.jpg'), pg_supplier_feed_record_images($one, 'images', 2), 'at most $max');
	pg_assert_same(array(), pg_supplier_feed_record_images(array('images' => 'resim.jpg javascript:alert(1)'), 'images'), 'no web address, no picture');
}

function test_supplier_feed_drafts_category_names()
{
	pg_assert_same(array('Ev > Mutfak > Tencere', 'Tencere'), pg_supplier_feed_category_names(' Ev > Mutfak > Tencere '), 'the whole path, then its last step');
	pg_assert_same(array('Ev/Mutfak', 'Mutfak'), pg_supplier_feed_category_names('Ev/Mutfak'), 'a slash path');
	pg_assert_same(array('Mutfak'), pg_supplier_feed_category_names('Mutfak'), 'one name');
	pg_assert_same(array(), pg_supplier_feed_category_names('  '), 'none');
	pg_assert_same(array('Ev > Mutfak >', 'Mutfak'), pg_supplier_feed_category_names('Ev > Mutfak >'), 'a trailing separator: the last step that has a name');
	pg_assert_same(array('/Mutfak/', 'Mutfak'), pg_supplier_feed_category_names('/Mutfak/'), 'separators around one name');
}

function test_supplier_feed_drafts_set_name()
{
	pg_assert_same('Pamuk Tişört', pg_supplier_feed_set_name(array('Pamuk Tişört - Kırmızı M', 'Pamuk tişört - Mavi L', 'Pamuk Tişört Siyah')), 'the words all names start with, no trailing separator');
	pg_assert_same('Kupa', pg_supplier_feed_set_name(array('Kupa', 'Bardak')), 'no shared word: the first name');
	pg_assert_same('Kupa Mavi', pg_supplier_feed_set_name(array('Kupa Mavi', 'Kupa Mavi')), 'the same names');
	pg_assert_same('', pg_supplier_feed_set_name(array('', ' ')), 'no names');
}

function test_supplier_feed_drafts_spool_bucket()
{
	pg_assert_same(pg_supplier_feed_spool_bucket('MDL-1', 'A'), pg_supplier_feed_spool_bucket('mdl-1', 'B'), 'one model, one file, whatever the key or case');

	$bucket = pg_supplier_feed_spool_bucket('', 'A-100');

	pg_assert_true(($bucket >= 0) && ($bucket < PG_SUPPLIER_FEED_SPOOL_BUCKETS), 'a file in range');
}

function test_supplier_feed_drafts_spool_line()
{
	$value = array('key' => 'A', 'model' => 'M1', 'name' => 'Kupa');

	pg_assert_same(array('m' => 'M1', 'k' => 'A', 'p' => 0, 'v' => $value), pg_supplier_feed_spool_line($value, array('product_id' => 0, 'dismissed' => 0)), 'a new record with its values');
	pg_assert_same(array('m' => 'M1', 'k' => 'A', 'p' => 7, 'v' => null), pg_supplier_feed_spool_line($value, array('product_id' => 7, 'dismissed' => 0)), 'a matched record of a model, without values');
	pg_assert_same(null, pg_supplier_feed_spool_line(array('key' => 'A', 'model' => ''), array('product_id' => 7, 'dismissed' => 0)), 'a matched record with no model: no line');
	pg_assert_same(null, pg_supplier_feed_spool_line(array('key' => 'A', 'model' => ''), array('product_id' => 0, 'dismissed' => 1)), 'a dismissed record makes no draft');
	pg_assert_same(null, pg_supplier_feed_spool_line($value, array('product_id' => 0, 'dismissed' => 1)), 'a dismissed record of a model: no line');
}

function test_supplier_feed_drafts_groups()
{
	$v = function ($key) {
		return array('key' => $key);
	};

	$rows = array(
		array('m' => 'M1', 'k' => 'A', 'p' => 0, 'v' => $v('A')),
		array('m' => 'm1', 'k' => 'B', 'p' => 0, 'v' => $v('B')),
		array('m' => 'M2', 'k' => 'C', 'p' => 0, 'v' => $v('C')),
		array('m' => 'M2', 'k' => 'D', 'p' => 9, 'v' => null),
		array('m' => '', 'k' => 'E', 'p' => 0, 'v' => $v('E')),
		array('m' => '', 'k' => 'e', 'p' => 0, 'v' => $v('e')),
		array('m' => 'M3', 'k' => 'F', 'p' => 0, 'v' => $v('F')),
		array('m' => 'M4', 'k' => 'G', 'p' => 0, 'v' => $v('G')),
	);
	$items = array(
		'f' => array('product_id' => 12, 'dismissed' => 0),
		'g' => array('product_id' => 0, 'dismissed' => 1),
	);

	pg_assert_same(array(
		array('model' => 'M1', 'new' => array($v('A'), $v('B')), 'products' => array()),
		array('model' => 'M2', 'new' => array($v('C')), 'products' => array(9)),
		array('model' => '', 'new' => array($v('e')), 'products' => array()),
	), pg_supplier_feed_draft_groups($rows, $items), 'a model in any case is one set; a matched record is what a new one joins; a key read twice counts once; a draft made already or a dismissed record makes none');
}

function test_supplier_feed_drafts_record_values()
{
	$values = pg_supplier_feed_record_values(
		array('code' => 'A', 'model' => ' M1 ', 'desc' => '<p>Kupa</p>', 'img' => 'https://x.test/1.jpg', 'img[2]' => 'https://x.test/2.jpg'),
		array('supplier_key' => 'code', 'model_code' => 'model', 'description' => 'desc', 'image' => 'img')
	);

	pg_assert_same('M1', $values['model'], 'the model code, trimmed');
	pg_assert_same('<p>Kupa</p>', $values['description'], 'the description');
	pg_assert_same(array('https://x.test/1.jpg', 'https://x.test/2.jpg'), $values['images'], 'the pictures');
}

function test_supplier_feed_drafts_found_since_apply()
{
	$group = array('model' => 'M1', 'new' => array(array('key' => 'A'), array('key' => 'b'), array('key' => 'C')), 'products' => array(4));

	pg_assert_same(array(
		'group'     => array('model' => 'M1', 'new' => array(array('key' => 'C')), 'products' => array(4, 9)),
		'found'     => array('A' => 9),
		'ambiguous' => array('b'),
	), pg_supplier_feed_draft_found($group, array('a' => 9), array('b' => true)), 'a record a product took since the apply is no draft but joins the model; a code two products hold makes none');

	pg_assert_same(array('group' => $group, 'found' => array(), 'ambiguous' => array()), pg_supplier_feed_draft_found($group, array(), array()), 'nothing found: the group as it was');
}

function test_supplier_feed_drafts_set_ids()
{
	pg_assert_same(array(5, 6), pg_supplier_feed_draft_set_ids(array('group_id' => 3, 'product_ids' => array(5, '6'), 'errors' => array()), 2), 'every variant made');
	pg_assert_same(array(5, 0, 7), pg_supplier_feed_draft_set_ids(array('group_id' => 3, 'product_ids' => array(5, 0, 7), 'errors' => array()), 3), 'a variant not made is 0, the made ones are kept, so the next pull makes no second set');
	pg_assert_same(array(5, 0), pg_supplier_feed_draft_set_ids(array('group_id' => 3, 'product_ids' => array(5), 'errors' => array()), 2), 'a short list is filled with 0');
	pg_assert_same(null, pg_supplier_feed_draft_set_ids(array('group_id' => 0, 'product_ids' => array(), 'errors' => array(array('field' => 'name'))), 2), 'refused: nothing made');
	pg_assert_same(null, pg_supplier_feed_draft_set_ids(array('group_id' => 3, 'product_ids' => array(0, 0), 'errors' => array()), 2), 'no variant made');
}

function test_supplier_feed_drafts_todo()
{
	$groups = array(array('model' => 'M1'), array('model' => 'M2'), array('model' => ''));

	pg_assert_same($groups, pg_supplier_feed_draft_todo($groups, array()), 'a file worked first: every group');
	pg_assert_same(array(array('model' => 'M2'), array('model' => '')), pg_supplier_feed_draft_todo($groups, array('bucket' => 3, 'left' => 1)), 'a file worked again after a cut: the groups that failed before it are not tried or counted again');
	pg_assert_same(array(), pg_supplier_feed_draft_todo($groups, array('left' => 5)), 'more left than groups: none');
}

/**
 * Makes the drafts of some spool rows in a PHP of its own: the other site, the
 * database and the product writer are stand-ins, PHP takes uploads of 2 MB.
 *
 * @param string $steps PHP that calls $pull($records, $seconds), $records being
 *                      key => addresses, and fills $out
 * @return array|null
 */
function pg_test_supplier_feed_pictures($steps)
{
	return pg_test_php_run(<<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('PG_INIT_LOADED', true);
define('VERSION', '0');
$sizes = $asked = $made = $owners = array();
$wait = $memory = 0;
$room = true;
function lang($text) { return is_array($text) ? str_replace(array('{var:1}', '{var:2}'), array_pad($text['vars'], 2, ''), $text['string']) : $text; }
function convert_bytes_to_string($bytes) { return ($bytes / 1048576) . ' MB'; }
function escape($value) { return addslashes((string) $value); }
function db($sql) { if (strpos($sql, 'UPDATE files') === 0) { $GLOBALS['owners'][] = $sql; } return true; }
function db_value($sql) { return 1; }
function pg_audit_as_brought($on = null) { return false; }
function pg_audit_brought($table, $ids) {}
function pg_basename($path) { return basename($path); }
function pg_upload_limits() { return array('file_max' => 2 * 1048576); }
function pg_explorer_disk_has_room($bytes) { return $GLOBALS['room']; }
function pg_photo_location_memory($size) {}
function pg_ini_bytes($value) { return $GLOBALS['memory']; }
function pg_file_store_upload($path, $name, $size, $options) { return array('ok' => true, 'file' => array('id' => 1, 'name' => $name)); }
function pg_curl_run($method, $url, $options)
{
	$size = $GLOBALS['sizes'][basename($url)] ?? 1000;
	$GLOBALS['asked'][] = basename($url);
	usleep($GLOBALS['wait']);
	fwrite($options['sink'], "\x89PNG\r\n\x1A\n\0\0\0\rIHDR\0\0\0\x01\0\0\0\x01\x08\x02\0\0\0IEND" . str_repeat("\0", min($size, $options['cap'], 6 * 1048576)));

	return array('ok' => $size <= $options['cap'], 'status' => 200, 'received' => min($size, $options['cap']), 'capped' => $size > $options['cap'], 'content_type' => 'image/png');
}
function pg_supplier_feed_lower($text) { return strtolower($text); }
function pg_supplier_feed_match($values, &$ambiguous) { return array(); }
function pg_supplier_feed_items_of($feed_id, $keys) { return $GLOBALS['made'] ? array_fill_keys(array_map('strtolower', array_keys($GLOBALS['made'])), array('product_id' => 1, 'dismissed' => 0)) : array(); }
function pg_catalog_variant_set_create() {}
function pg_pb_create_product($row, $options) { $GLOBALS['made'][$row['name']] = $options['images']; return 1; }
require PG_FUNCTIONS_DIR . '/includes/fn/supplier_feed_drafts.php';
require PG_FUNCTIONS_DIR . '/includes/import/media.php';

// The spool files are this process's own.
$feed = array('id' => 700000000 + getmypid(), 'created_by' => 9);
register_shutdown_function('pg_supplier_feed_spool_clear', $feed['id']);
$pull = function ($records, $seconds = 60) use ($feed) {
	$GLOBALS['asked'] = $GLOBALS['made'] = array();
	$rows = array();

	foreach ($records as $key => $images) {
		$rows[] = array('m' => '', 'k' => $key, 'p' => 0, 'v' => array('key' => $key, 'name' => $key, 'model' => '', 'barcode' => '', 'brand' => '', 'category' => '', 'description' => '', 'stock' => 1, 'buy' => null, 'images' => $images));
	}

	pg_supplier_feed_spool_add($feed['id'], $rows);
	$state = array('bucket' => 0, 'count' => array('added' => 0, 'failed' => 0));
	$lines = array();
	$steps = 1;

	while (pg_supplier_feed_drafts_chunk($feed, $state, array('rules' => null, 'rate' => 1), array(), microtime(true) + $seconds, $lines) && ($steps < 200)) {
		$steps++;
	}

	return array('made' => $GLOBALS['made'], 'count' => $state['count'], 'lines' => $lines, 'asked' => $GLOBALS['asked'], 'steps' => $steps,
		'left' => glob(PG_FUNCTIONS_DIR . '/data/temp/supplier_feed_' . $feed['id'] . '_*'));
};
$out = array();
PHP
	. "\n" . $steps . "\necho json_encode(\$out);");
}

function test_supplier_feed_drafts_picture_over_the_upload_limit()
{
	$out = pg_test_supplier_feed_pictures('
		$GLOBALS["sizes"] = array("five.png" => 5 * 1048576, "huge.png" => 65 * 1048576);
		$out["five"] = $pull(array("A" => array("https://x.test/five.png")));
		$out["owners"] = $GLOBALS["owners"];
		$out["huge"] = $pull(array("A" => array("https://x.test/huge.png", "https://x.test/small.png")));
	');

	if ($out === null) {
		return;
	}

	pg_assert_same(array('A' => array('five.png')), $out['five']['made'] ?? $out, 'PHP takes 2 MB, a picture of 5 MB is fetched');
	pg_assert_same(array(), $out['five']['lines'], 'and nothing is said of it');
	pg_assert_same(array("UPDATE files SET user = '9' WHERE id = '1'"), $out['owners'], 'it is the feed maker\'s file');
	pg_assert_same(array('A' => array('small.png')), $out['huge']['made'], 'over 64 MB: the product is made with its other picture');
	pg_assert_same(array('added' => 1, 'failed' => 0), $out['huge']['count'], 'no failed record');
	pg_assert_same(array(array('line' => 'A', 'reason' => 'The picture https://x.test/huge.png was not fetched: The file is larger than 64 MB, the largest file that is fetched from another site.')), $out['huge']['lines'], 'one line with the reason');
	pg_assert_same(array(), $out['huge']['left'], 'no temporary file stays');
}

function test_supplier_feed_drafts_picture_without_room_or_memory()
{
	$out = pg_test_supplier_feed_pictures('
		$GLOBALS["room"] = false;
		$out["room"] = $pull(array("A" => array("https://x.test/a.png")));
		$GLOBALS["room"] = true;
		$GLOBALS["sizes"] = array("a.png" => 5 * 1048576);
		$GLOBALS["memory"] = 8 * 1048576;
		$out["memory"] = $pull(array("A" => array("https://x.test/a.png", "https://x.test/b.png")));
	');

	if ($out === null) {
		return;
	}

	pg_assert_same(array('A' => array()), $out['room']['made'] ?? $out, 'no room: the product is made');
	pg_assert_same(array(), $out['room']['asked'], 'nothing is fetched');
	pg_assert_same(array(array('line' => 'A', 'reason' => 'The picture https://x.test/a.png was not fetched: There is not enough room on the server for this file.')), $out['room']['lines'], 'the line of a full disk');
	pg_assert_same(array('A' => array('b.png')), $out['memory']['made'], 'too little memory: the smaller picture comes in');
	pg_assert_same(array(array('line' => 'A', 'reason' => 'The picture https://x.test/a.png was not fetched: The server has too little memory for a picture of this size.')), $out['memory']['lines'], 'the line of the memory');
	pg_assert_same(array(), $out['memory']['left'], 'no temporary file stays');
}

function test_supplier_feed_drafts_pictures_go_on_in_the_next_step()
{
	$out = pg_test_supplier_feed_pictures('
		$GLOBALS["wait"] = 30000;
		$GLOBALS["sizes"] = array("2.png" => 65 * 1048576);
		$out = $pull(array("A" => array("https://x.test/1.png", "https://x.test/2.png", "https://x.test/3.png", "https://x.test/4.png")), 0.02);
	');

	if ($out === null) {
		return;
	}

	pg_assert_same(array('1.png', '2.png', '3.png', '4.png'), $out['asked'] ?? $out, 'cut after each picture, each is asked once');
	pg_assert_same(PG_SUPPLIER_FEED_SPOOL_BUCKETS + 3, $out['steps'], 'the three cuts beside one step a spool file');
	pg_assert_same(array('A' => array('1.png', '3.png', '4.png')), $out['made'], 'the product gets those of every step');
	pg_assert_same(1, count($out['lines']), 'one that failed in an earlier step is told once');
	pg_assert_same(array(), $out['left'], 'what was kept between the steps is gone');
}
