<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Artifact Canvas's files over the Site API (includes/api/
 * resources/files.php): the two filters of GET /files and the three fields a
 * file answers, all of them asked of includes/fn/explorer_artifacts.php, the
 * file the File Manager reads.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_ENTRY')) {
	define('PG_API_ENTRY', true);
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(__DIR__ . '/helpers/php_run.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/router.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/files.php');

function api_files_artifacts_params()
{
	foreach (api_schema() as $route) {
		if ($route['id'] === 'files.list') {
			return array_column($route['params'], null, 'name');
		}
	}

	return array();
}

// files.php's functions beside stand-ins of the database and the settings.
function api_files_artifacts_run($answer)
{
	return pg_test_php_run('define("PG_FUNCTIONS_DIR", $pg_dir); define("PG_API_ENTRY", true); define("PG_INIT_LOADED", true);
		foreach (array("URL_SCHEME" => "https://", "HOSTNAME_SETTING" => "example.com", "PATH" => "/", "SOFTWARE_DIRECTORY" => "pinegrap") as $name => $value) { define($name, $value); }
		$ready = true; $queries = array();
		function pg_schema_has($table, $column) { return $GLOBALS["ready"]; }
		function escape($value) { return addslashes((string) $value); }
		function encode_url_path($value) { return rawurlencode($value); }
		function api_time($value) { return null; }
		function db_items($sql) {
			$GLOBALS["queries"][] = $sql;
			return (strpos($sql, "DISTINCT") !== false)
				? array(array("format" => "png", "source" => "save"), array("format" => "webp", "source" => "animation"))
				: array(array("file_id" => "7", "format" => "pptx", "source" => "save"));
		}
		require_once($pg_dir . "/includes/api/resources/files.php");
		' . $answer);
}

function test_api_files_artifact_filters_are_declared()
{
	$params = api_files_artifacts_params();

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/explorer_artifacts.php');

	pg_assert_same('bool', $params['artifact']['type'] ?? '', 'true or false');
	pg_assert_same('enum', $params['artifact_kind']['type'] ?? '', 'an unknown kind is refused in words, as an unknown sort is');
	pg_assert_same(pg_artifact_kinds(), $params['artifact_kind']['values'] ?? null, 'the kinds of the File Manager\'s chips');
}

function test_api_files_artifact_conditions()
{
	$found = api_files_artifacts_run('
		require_once($pg_dir . "/includes/fn/explorer_artifacts.php");
		$all = pg_artifacts_where_sql("files.id");
		$answer = array(
			"none" => api_files_artifact_where(array()),
			"yes" => (api_files_artifact_where(array("artifact" => true)) === array($all)),
			"no" => (api_files_artifact_where(array("artifact" => false)) === array("NOT (" . $all . ")")),
			"kind" => (api_files_artifact_where(array("artifact_kind" => "animation")) === array(pg_artifacts_where_sql("files.id", "animation"))),
			"both" => count(api_files_artifact_where(array("artifact" => false, "artifact_kind" => "picture"))),
		);
		$ready = false;
		$answer["before the upgrade"] = array(api_files_artifact_where(array("artifact" => true)), api_files_artifact_where(array("artifact" => false)));
		echo json_encode($answer);');

	pg_assert_same(array(
		'none' => array(), 'yes' => true, 'no' => true, 'kind' => true, 'both' => 2,
		'before the upgrade' => array(array('0 = 1'), array('NOT (0 = 1)')),
	), $found, 'the shared file\'s condition, or its opposite');
}

function test_api_file_says_its_artifact()
{
	$found = api_files_artifacts_run('
		$row = array("id" => "7", "name" => "a.pptx", "folder" => "1", "type" => "pptx", "size" => "1", "description" => "", "image_width" => null, "image_height" => null, "design" => "0", "timestamp" => "0");
		$pick = function ($file) { return array($file["artifact"], $file["artifact_kind"], $file["canvas_url"]); };
		$answer = array("one" => $pick(api_file_present($row)), "asked" => count($queries));
		$answer["other"] = $pick(api_file_present(array("id" => "8") + $row));
		$queries = array();
		$answer["listed"] = array_map($pick, api_files_present_rows(array($row, array("id" => "8") + $row, array("id" => "9") + $row)));
		$answer["queries"] = count($queries);
		echo json_encode($answer);');

	$yes = array(true, 'presentation', 'https://example.com/pinegrap/view_folders.php?file=7&canvas=1');
	$no = array(false, null, null);

	pg_assert_same(array('one' => $yes, 'asked' => 1, 'other' => $no, 'listed' => array($yes, $no, $no), 'queries' => 1), $found, 'its kind and the link that opens the canvas; one query a page');
	pg_assert_same(array('boolean', 'string?', 'string?'), array(api_file_schema()['artifact'] ?? '', api_file_schema()['artifact_kind'] ?? '', api_file_schema()['canvas_url'] ?? ''), 'declared');
}
