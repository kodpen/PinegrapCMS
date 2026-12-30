<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Whose text a row of the translation store is said to be
 * (includes/translate/context.php: pg_tr_context()): a picture attached to a
 * form record holds that record's texts, and the row says so. The function
 * runs in a PHP process of its own on a small database.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/outside_words.php');
require_once(__DIR__ . '/helpers/function_text.php');

/**
 * The context of the texts 1..n, each used by the owners given for it.
 *
 * @param array $uses  string id => array of array(owner type, owner id)
 * @param int[] $held  the files a form record holds
 * @param bool  $fails the read of the records' files fails
 * @param string $reach the uses the reader may be told of
 * @return array context: string id => row; reads: the reads of the records' files
 */
function translation_row_of_a_record_run(array $uses, array $held = array(), $fails = false, $reach = '')
{
	$file = tempnam(sys_get_temp_dir(), 'pgrowrecord');
	$script = '<?php require_once(' . var_export(__DIR__ . '/helpers/sqlite.php', true) . '); $uses = ' . var_export($uses, true) . '; $held = ' . var_export($held, true) . '; $fails = ' . var_export($fails, true) . '; $reach = ' . var_export($reach, true) . ';' . "\n" . <<<'PHP'
function e($value) { return addslashes((string) $value); }
function lang($text) { return $text; }
function pg_tr_owner_name($type, $label) { return $label; }

$db = pg_test_sqlite();
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
pg_test_sqlite_function($db, 'FIELD', function ($value, ...$list) { $at = array_search($value, $list, true); return ($at === false) ? 0 : $at + 1; });
$db->exec('CREATE TABLE translation_uses (string_id INT, owner_type TEXT, owner_id INT, field TEXT, position INT, prev_string_id INT)');
$db->exec('CREATE TABLE translation_strings (id INT, source_text TEXT)');
$db->exec('CREATE TABLE translations (string_id INT, language TEXT, text TEXT)');
$db->exec('CREATE TABLE form_data (form_id INT, file_id INT)');
$db->exec('CREATE TABLE page (page_id INT, page_name TEXT, page_title TEXT)');
$db->exec('CREATE TABLE custom_form_pages (page_id INT, form_name TEXT)');
$db->exec('CREATE TABLE files (id INT, name TEXT)');
$db->exec('CREATE TABLE folder (folder_id INT, folder_name TEXT)');

foreach ($uses as $id => $owners) {
	$db->exec("INSERT INTO translation_strings VALUES ($id, 'Text $id')");

	foreach ($owners as $owner) {
		$db->exec("INSERT INTO translation_uses VALUES ($id, '$owner[0]', $owner[1], 'text', $id, 0)");
	}
}

foreach ($held as $id) {
	$db->exec("INSERT INTO form_data VALUES (1, $id)");
}

$reads = 0;

function db_items($sql)
{
	global $db, $fails, $reads;

	if (strpos($sql, 'form_data') !== false) {
		$reads++;

		if ($fails) {
			return false;
		}
	}

	return $db->query($sql)->fetchAll(PDO::FETCH_ASSOC);
}
PHP
		. "\n" . pg_test_function_text('includes/translate/context.php', 'pg_tr_context') . "\n"
		. 'echo json_encode(array("context" => pg_tr_context(array_keys($uses), "de", $reach), "reads" => $reads));';

	file_put_contents($file, $script);
	$said = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' 2>&1');
	unlink($file);
	$out = json_decode($said, true);
	pg_assert_true(is_array($out), $said);

	return $out;
}

/**
 * Whether a job given the row of text 1 has words from outside.
 *
 * @param array $run translation_row_of_a_record_run()
 * @return bool
 */
function translation_row_of_a_record_outside(array $run)
{
	require_once(PG_FUNCTIONS_DIR . '/includes/translate/api.php');
	$row = array('id' => 1, 'hash' => 'x', 'format' => 'text', 'kind' => 'text', 'source_text' => 'Text 1', 'text' => null);

	return ws_outside_words_given('read_module', array('kind' => 'translation_strings'), array('read' => array('data' => array(translate_api_string_present($row, $run['context'][1])))));
}

function test_translation_row_of_a_record_a_picture_a_record_holds()
{
	pg_assert_true(translation_row_of_a_record_outside(translation_row_of_a_record_run(array(1 => array(array('file', 7))), array(7))), 'attached to a record');
	pg_assert_false(translation_row_of_a_record_outside(translation_row_of_a_record_run(array(1 => array(array('file', 7))), array(8))), 'a picture of the site');
	pg_assert_true(translation_row_of_a_record_outside(translation_row_of_a_record_run(array(1 => array(array('file', 7))), array(), true)), 'it cannot be told');
	pg_assert_false(translation_row_of_a_record_outside(translation_row_of_a_record_run(array(1 => array(array('page', 3))))), 'a page');
	pg_assert_true(translation_row_of_a_record_outside(translation_row_of_a_record_run(array(1 => array(array('form_records', 3))))), 'a record');
	pg_assert_true(translation_row_of_a_record_outside(translation_row_of_a_record_run(array(1 => array(array('file', 7), array('file', 8))), array(8))), 'one of its pictures is a record\'s');
	pg_assert_true(translation_row_of_a_record_outside(translation_row_of_a_record_run(array(1 => array(array('file', 7), array('form_records', 3))))), 'a picture and a record');
	pg_assert_false(translation_row_of_a_record_outside(translation_row_of_a_record_run(array(1 => array(array('page', 3), array('form_records', 3))))), 'the team\'s page uses it too');
}

function test_translation_row_of_a_record_is_one_read_for_all_pictures()
{
	$run = translation_row_of_a_record_run(array(1 => array(array('file', 7)), 2 => array(array('file', 8)), 3 => array(array('file', 9)), 4 => array(array('page', 3))), array(8));
	pg_assert_same(1, $run['reads']);
	pg_assert_same(array(false, true, false, false), array_column($run['context'], 'from_record'));
	pg_assert_same(0, translation_row_of_a_record_run(array(1 => array(array('page', 3))))['reads'], 'no picture, no read');
}

function test_translation_row_of_a_record_and_of_a_picture_is_the_records()
{
	pg_assert_same('form_records', translation_row_of_a_record_run(array(1 => array(array('file', 7), array('form_records', 3))))['context'][1]['owner_type']);
	pg_assert_same('page', translation_row_of_a_record_run(array(1 => array(array('file', 7), array('form_records', 3), array('page', 2))))['context'][1]['owner_type']);
}

// A type the order does not name would come before every other one.
function test_translation_row_of_a_record_every_owner_has_its_place_in_the_order()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/translate/content.php');
	pg_assert_true((bool) preg_match('/ORDER BY FIELD\(u\.owner_type, ([^)]+)\)/', pg_test_function_text('includes/translate/context.php', 'pg_tr_context'), $m));
	$order = explode(', ', str_replace("'", '', $m[1]));

	foreach (pg_tr_owner_groups() as $group) {
		pg_assert_same(array(), array_values(array_diff($group['types'], $order)));
	}

	pg_assert_same(array(), array_values(array_diff(ws_outside_words_team_texts(), $order)));
	pg_assert_true(array_search('file', $order, true) > array_search('form_records', $order, true));
}

// A reader who may not open the records is told of no use there; what the text is told as is not the team's for that.
function test_translation_row_of_a_record_for_a_reader_without_the_records()
{
	$reach = "(u.owner_type <> 'form_records')";
	$told = function ($owners, $held = array()) use ($reach) {
		$run = translation_row_of_a_record_run(array(1 => $owners), $held, false, $reach);
		$row = $run['context'][1];

		return array($row['owner_type'], $row['from_record'], translation_row_of_a_record_outside($run));
	};

	pg_assert_same(array('file', true, true), $told(array(array('file', 7)), array(7)), 'a picture a record holds');
	pg_assert_same(array('file', true, true), $told(array(array('file', 7), array('form_records', 3)), array(7)));
	pg_assert_same(array('file', false, false), $told(array(array('file', 7))), 'a picture of the site');
	pg_assert_same(array('page', false, false), $told(array(array('page', 2), array('form_records', 3))), 'the team\'s page, as for a reader of the records');
	pg_assert_same(array('', null, true), $told(array(array('form_records', 3))), 'no use that may be told');

	foreach (array('gallery_album', 'gallery_photo', 'file', 'ui') as $type) {
		pg_assert_same(array($type, null, true), $told(array(array($type, 7), array('form_records', 3))), $type);
		pg_assert_same(array($type, false, false), $told(array(array($type, 7))), $type . ' alone');
	}
}

// The types the order names after the records are the ones a hidden record's use is asked for.
function test_translation_row_of_a_record_asks_for_every_owner_named_after_the_records()
{
	$source = pg_test_function_text('includes/translate/context.php', 'pg_tr_context');
	pg_assert_true((bool) preg_match('/ORDER BY FIELD\(u\.owner_type, ([^)]+)\)/', $source, $order));
	pg_assert_true((bool) preg_match('/\$after_records = array\(([^)]+)\)/', $source, $after));
	$order = explode(', ', $order[1]);
	pg_assert_same(array_slice($order, array_search("'form_records'", $order, true) + 1), explode(', ', $after[1]));
}
