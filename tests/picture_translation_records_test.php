<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the pictures of a saved record, product or product group
 * (includes/fn/translate.php: pg_tr_records_saved(),
 * pg_tr_owner_auto_saved(); includes/fn/picture_translation.php): the save
 * writes the waiting rows of the Artifact Canvas pictures its rich texts show
 * and opens their words' job, only with a signed-in user; with "Translate on
 * save" off the rows alone; a save with no picture asks nothing further.
 * The saves run in a PHP process of their own on a fake database layer.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Runs $call in a PHP process of its own. $setup: 'text' the rich text the
// saved item holds, 'auto' whether German translates on save, 'shown'
// whether a page draws the form's records, 'languages' false for a site in
// one language. Answers the statements the call ran, each on one line.
function picture_translation_records_run($call, $setup = array())
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgpicrec');

	if ($file === false) {
		return null;
	}

	$setup += array('text' => '<p>Hello</p><p><img src="{path}banner.png" alt=""></p>', 'auto' => true, 'shown' => true, 'languages' => true);

	$script = '<?php' . "\n"
		. 'define("PG_FUNCTIONS_DIR", ' . var_export(PG_FUNCTIONS_DIR, true) . ');' . "\n"
		. '$GLOBALS["setup"] = ' . var_export($setup, true) . ';' . "\n"
		. <<<'PHP'
define('PATH', '/');
define('HOSTNAME', 'example.com');
define('ECOMMERCE', true);
define('TRANSLATION_READY', true);
define('TRANSLATION_SOURCE_LANGUAGE', 'en');
$GLOBALS['log'] = array();

class db { public static $con = null; }

function e($value) { return addslashes((string) $value); }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function pg_schema_has($table, $column = null) { return true; }
function pg_folder_binned($folder) { return false; }
function pg_regex_replacement($text) { return addcslashes($text, '\\$'); }
function pg_designer_resolve_output_placeholders($html, $path = null) { return str_ireplace('{path}', (string) $path, $html); }

function answer($sql)
{
	$sql = preg_replace('/\s+/', ' ', trim($sql));
	$GLOBALS['log'][] = $sql;
	$setup = $GLOBALS['setup'];

	if (strpos($sql, 'information_schema') !== false) {
		return array(array('COUNT(*)' => 1));
	}
	if (strpos($sql, 'FROM site_languages') !== false) {
		return $setup['languages'] ? array(array('code' => 'de', 'enabled' => 1, 'auto_update' => $setup['auto'] ? 1 : 0, 'engine' => 'google', 'sort_order' => 1)) : array();
	}
	if (strpos($sql, "owner_type = 'form_records' AND owner_id = '14'") !== false) {
		return $setup['shown'] ? array_merge(array(array('used' => 1, 'data' => $setup['text'], 'file_id' => null)), empty($setup['cover']) ? array() : array(array('used' => 1, 'data' => '', 'file_id' => '9'))) : array();
	}
	if (preg_match('/^SELECT .*full_description.* FROM (products|product_groups)/', $sql)) {
		return array(array('id' => 5, 'full_description' => $setup['text'], 'details' => '') + array_fill_keys(array('name', 'short_description', 'keywords', 'title', 'meta_description', 'out_of_stock_message'), ''));
	}
	if (strpos($sql, 'WHERE f.id IN (9)') !== false) {
		return array(array('id' => 9, 'folder' => 3));
	}
	if (strpos($sql, 'FROM files f') !== false) {
		return (strpos($sql, 'banner.png') !== false) ? array(array('id' => 7, 'folder' => 3)) : array();
	}
	return array();
}

function db_items($sql) { return answer($sql); }
function db_value($sql) { $rows = answer($sql); return $rows ? reset($rows[0]) : ''; }
function db($sql) { answer($sql); return true; }

// The jobs opened and the engine's state, without the store behind them.
function pg_tr_auto_update($languages, $scope, $user_id = 0)
{
	$GLOBALS['log'][] = 'JOB ' . implode(',', array_keys($languages)) . ' ' . $scope . ' ' . $user_id;

	if (preg_match('/^(product|product_group):(\d+)$/', $scope, $m)) {
		pg_tr_catalog_owner_segments($m[1], (int) $m[2]);
	}
	return 1;
}
function pg_tr_engine($key) { return array('ready' => true); }
function pg_tr_target_languages() { return pg_tr_languages(false); }
function pg_tr_known_languages() { return array('de' => array('German', 'Deutsch', 'de_DE', '', '', 0)); }
function pg_tr_load() {}
function pg_coll_field_kinds($page_id) { return array(); }
function pg_picture_load() {}
function pg_tr_normalize($text, $format = 'text') { return trim((string) $text); }
function pg_tr_field_segments($field, $html, &$position) { return array(); }

// The modules without the functions stood in for above.
foreach (array('includes/fn/translate.php', 'includes/fn/picture_translation.php', 'includes/translate/content.php') as $module) {
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/' . $module);
	$source = preg_replace('/\nfunction (pg_tr_load|pg_tr_field_segments)\(/', "\nfunction real_$1(", $source);
	$source = str_replace('(int) mysqli_affected_rows(db::$con)', '1', $source);
	$source = str_replace("require_once(PG_FUNCTIONS_DIR . '/includes/fn/picture_translation.php');", '', $source);
	$source = str_replace("function pg_picture_tr_mark_set(", "function real_mark_set(", $source);
	eval('?>' . $source);
}
function pg_picture_tr_mark_set($path = null) { $GLOBALS['log'][] = 'MARK'; }

PHP
		. $call . ";\n" . 'echo json_encode($GLOBALS["log"]);';

	file_put_contents($file, $script);

	$out = array();
	$code = 1;
	@exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	$log = ($code === 0) ? json_decode(implode("\n", $out), true) : null;

	return is_array($log) ? $log : array('error' => implode("\n", $out));
}

// The lines of $log that hold $part.
function picture_translation_records_lines($log, $part)
{
	return array_values(array_filter($log, function ($line) use ($part) {
		return strpos($line, $part) !== false;
	}));
}

// A post saved with a cover that has words: its languages wait from the save
// on, and its words get a job of their own.
function test_picture_translation_records_cover_waits()
{
	$log = picture_translation_records_run('pg_tr_records_saved(14, 5)', array('text' => '<p>No picture</p>', 'cover' => true));

	if ($log === null) {
		return;
	}

	pg_assert_true(!isset($log['error']), 'it ran: ' . (isset($log['error']) ? $log['error'] : ''));
	$rows = picture_translation_records_lines($log, 'INSERT IGNORE INTO file_translation');
	pg_assert_same(1, count($rows), 'one insert');
	pg_assert_contains("('9', 'de', 0,", $rows[0], 'the cover waits');
	pg_assert_same(1, count(picture_translation_records_lines($log, 'MARK')), 'the mark is set');

	$read = picture_translation_records_lines($log, "form_fields.type = 'file upload'");
	pg_assert_contains("files.attachment = '0'", $read[0], 'an upload\'s languages would open to more people than it');
	pg_assert_contains("complete = '1'", $read[0], 'a draft waits for nothing');

	$log = picture_translation_records_run('pg_tr_records_saved(14, 5)', array('cover' => true, 'languages' => false));
	pg_assert_same(array(), picture_translation_records_lines($log, 'file_translation'), 'a site in one language');
}

// A blog post saved with a picture that has words: its row waits and the
// words' read for their job follows the records' own job.
function test_picture_translation_records_post_saved()
{
	$log = picture_translation_records_run('pg_tr_records_saved(14, 3)');

	if ($log === null) {
		return;
	}

	pg_assert_false(isset($log['error']), isset($log['error']) ? $log['error'] : 'ran');
	pg_assert_same(1, count(picture_translation_records_lines($log, 'JOB de records:14 3')), 'the records\' own job');

	$rows = picture_translation_records_lines($log, 'INSERT IGNORE INTO file_translation');
	pg_assert_same(1, count($rows), 'one insert');
	pg_assert_contains("('7', 'de', 0,", $rows ? $rows[0] : '', 'the picture waits in German');
	pg_assert_same(1, count(picture_translation_records_lines($log, 'MARK')), 'the queue is told');
	pg_assert_same(1, count(picture_translation_records_lines($log, "u.owner_type = 'file' AND u.owner_id IN (7)")), 'its words are looked at for a job');

	// The one read is of the record this user saved last, only its rich texts.
	$read = picture_translation_records_lines($log, "owner_type = 'form_records'");
	pg_assert_same(1, count($read), 'one read');
	$read[] = '';
	pg_assert_contains("last_modified_user_id = '3'", $read[0], 'the record this user saved');
	pg_assert_contains("complete = '1'", $read[0], 'a complete one');
	pg_assert_contains("translate_values = '1'", $read[0], 'no field switched out of translation');
}

// With "Translate on save" off the row alone is written.
function test_picture_translation_records_row_alone()
{
	foreach (array('pg_tr_records_saved(14, 3)', "pg_tr_owner_auto_saved('product', 5, 3)", "pg_tr_owner_auto_saved('product_group', 5, 3)") as $call) {
		$log = picture_translation_records_run($call, array('auto' => false));

		if ($log === null) {
			return;
		}

		pg_assert_false(isset($log['error']), isset($log['error']) ? $log['error'] : 'ran');
		pg_assert_same(1, count(picture_translation_records_lines($log, 'INSERT IGNORE INTO file_translation')), $call . ': the row');
		pg_assert_same(0, count(picture_translation_records_lines($log, 'JOB ')), $call . ': no job');
	}
}

// A product and a group hand over the texts their own job has just read.
function test_picture_translation_records_product_saved()
{
	foreach (array('product' => 'products', 'product_group' => 'product_groups') as $type => $table) {
		$log = picture_translation_records_run("pg_tr_owner_auto_saved('" . $type . "', 5, 3)");

		if ($log === null) {
			return;
		}

		pg_assert_false(isset($log['error']), isset($log['error']) ? $log['error'] : 'ran');
		pg_assert_same(1, count(picture_translation_records_lines($log, 'JOB de ' . $type . ':5 3')), $type . ': its own job');
		pg_assert_same(1, count(picture_translation_records_lines($log, 'INSERT IGNORE INTO file_translation')), $type . ': the row');
		pg_assert_same(1, count(picture_translation_records_lines($log, ' FROM ' . $table . ' ')), $type . ': its texts read once');
	}
}

// Nobody signed in writes no row; nor does a form no page draws translated,
// a site in one language or an offer.
function test_picture_translation_records_left_out()
{
	$cases = array(
		array('pg_tr_records_saved(14, 0)', array(), 'a record saved by nobody'),
		array("pg_tr_owner_auto_saved('product', 5, 0)", array(), 'a product saved by nobody'),
		array('pg_tr_records_saved(14, 3)', array('shown' => false), 'a form no page draws translated'),
		array('pg_tr_records_saved(14, 3)', array('languages' => false), 'a site in one language'),
		array("pg_tr_owner_auto_saved('offer', 5, 3)", array('auto' => false), 'an offer'),
	);

	foreach ($cases as $case) {
		$log = picture_translation_records_run($case[0], $case[1]);

		if ($log === null) {
			return;
		}

		pg_assert_false(isset($log['error']), isset($log['error']) ? $log['error'] : 'ran');
		pg_assert_same(0, count(picture_translation_records_lines($log, 'file_translation')), $case[2]);
		pg_assert_same(0, count(picture_translation_records_lines($log, 'FROM files')), $case[2] . ': nothing read');
	}
}

// A save with no picture of the site: the same statements as without this
// pass, one read and the job.
function test_picture_translation_records_no_picture_no_query()
{
	foreach (array('<p>Hello</p>', '<img src="https://cdn.other.com/banner.png">') as $text) {
		foreach (array('pg_tr_records_saved(14, 3)', "pg_tr_owner_auto_saved('product', 5, 3)") as $call) {
			$log = picture_translation_records_run($call, array('text' => $text));

			if ($log === null) {
				return;
			}

			pg_assert_false(isset($log['error']), isset($log['error']) ? $log['error'] : 'ran');

			$statements = array_filter($log, function ($line) {
				return (strpos($line, 'information_schema') === false) && (strpos($line, 'site_languages') === false);
			});
			pg_assert_same(2, count($statements), $call . ': one read and the job');
		}
	}
}
