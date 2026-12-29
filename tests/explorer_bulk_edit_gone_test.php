<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The File Manager's bulk edit panels over items somebody else deleted
 * meanwhile (includes/explorer/handle_bulk_edit.php and
 * handle_products_bulk.php): the others are changed, the missing ones are
 * counted aloud, and nothing changed is no success.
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

class explorer_bulk_edit_gone_answer extends Exception
{
	public $answer = array();
}

/**
 * A handler run on items of which only 5 and 6 still exist, copied into a
 * namespace with a small stand-in for the database.
 *
 * @param string $handler the function's name
 * @param int[]  $ids
 * @param array  $set
 * @return array what respond() was given
 */
function explorer_bulk_edit_gone_run($handler, $ids, $set)
{
	if (!function_exists('pg_bulk_edit_gone\respond')) {
		require_once(PG_FUNCTIONS_DIR . '/includes/fn/bulk_result.php');

		$source = '';

		foreach (array('handle_bulk_edit.php', 'handle_products_bulk.php') as $file) {
			$source .= (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/explorer/' . $file);
		}

		$code = 'namespace pg_bulk_edit_gone;
			const USER_ID = 1;
			function respond($answer) { $stop = new \explorer_bulk_edit_gone_answer("answered"); $stop->answer = $answer; throw $stop; }
			function e($value) { return $value; }
			function db($sql) { return true; }
			function db_item($sql) { return (preg_match("/id = \'(\d+)\'/", $sql, $m) && ($m[1] < 7)) ? array("id" => $m[1], "name" => "f" . $m[1], "folder" => 2, "design" => 0) : false; }
			function log_activity($text, $user) {}
			function pg_audit_fetch_many($table, $ids) { return array(); }
			function pg_audit_record_many($what, $table, $before) {}
			function pg_cloudflare_note_files($ids) {}
			function pg_folder_hidden($id) { return false; }
			function check_edit_access($id) { return true; }
			function pg_page_noindex_ready() { return false; }
			function pg_page_edit_access($id, $folder) { return true; }
			function pg_page_bulk_fetch($id, $x) { return ($id < 7) ? array("page_id" => $id, "page_name" => "p" . $id, "page_folder" => 2) : null; }
			function pg_page_bulk_tally_start() { return array("style_skipped" => 0); }
			function pg_page_bulk_tally($tally, $page, $set, $decision) { return $tally; }
			function pg_page_bulk_left_alone($tally) { return array(); }
			function pg_page_bulk_decide($page, $set, $role) { return array("columns" => array("x"), "styles" => array()); }
			function pg_page_bulk_apply($page, $decision, $user) { return true; }
			function pg_catalog_access($user) { return true; }
			function pg_catalog_live_filter($table) { return ""; }';

		foreach (array('pg_explorer_sentence_end', 'pg_explorer_bulk_pages_status', 'pg_explorer_handle_pages_bulk_edit', 'pg_explorer_handle_files_bulk_edit', 'pg_explorer_handle_products_bulk_edit') as $function) {
			$start = strpos($source, 'function ' . $function . '(');
			$code .= "\n" . substr($source, $start, strpos($source, "\n}\n", $start) + 3 - $start);
		}

		eval($code);
	}

	$session = $_SESSION ?? null;
	$_SESSION = array('sessionusername' => 'test');
	$items = array_map(function ($id) { return array('id' => $id); }, $ids);
	$answer = array();

	try {
		call_user_func('pg_bulk_edit_gone\\' . $handler, 'type', array('items' => $items, 'set' => $set), array('id' => 1, 'role' => 0));
	} catch (explorer_bulk_edit_gone_answer $stop) {
		$answer = $stop->answer;
	}

	$_SESSION = $session;

	return $answer;
}

function test_explorer_bulk_edit_counts_the_items_that_are_gone()
{
	$gone = '1 of the selected rows were no longer in this list, so nothing was done to them.';
	$kinds = array(
		'pg_explorer_handle_files_bulk_edit' => array(array('description_mode' => 'clear'), '2 files were updated'),
		'pg_explorer_handle_pages_bulk_edit' => array(array('search' => '1'), '2 pages were updated'),
	);

	foreach ($kinds as $handler => $kind) {
		foreach (array(array(9, 5, 6), array(5, 9, 6), array(5, 6, 9)) as $ids) {
			$answer = explorer_bulk_edit_gone_run($handler, $ids, $kind[0]);

			pg_assert_same(array('partial', 2, $kind[1] . '. ' . $gone), array($answer['status'], $answer['updated'], $answer['message']), $handler . ' ' . implode(',', $ids));
		}

		$answer = explorer_bulk_edit_gone_run($handler, array(8, 9), $kind[0]);

		pg_assert_same('error', $answer['status'], 'nothing changed is no success');
		pg_assert_same('2 of the selected rows were no longer in this list, so nothing was done to them.', $answer['message']);

		$answer = explorer_bulk_edit_gone_run($handler, array(5, 6), $kind[0]);

		pg_assert_same('success', $answer['status'], 'none missing: as before');
		pg_assert_contains($kind[1], $answer['message']);
	}
}

function test_explorer_bulk_product_edit_counts_the_products_that_are_gone()
{
	$answer = explorer_bulk_edit_gone_run('pg_explorer_handle_products_bulk_edit', array(8, 9), array('enabled' => '1'));

	pg_assert_same(array('error', '2 of the selected rows were no longer in this list, so nothing was done to them.'), array($answer['status'], $answer['message']));

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/explorer/handle_products_bulk.php');

	pg_assert_contains("\$message .= ' ' . pg_bulk_result_gone_sentence(\$gone);", $source, 'some missing: said after the count');
	pg_assert_contains('count($left) + $gone)', $source, 'and no plain success');
}
