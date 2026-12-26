<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that a stored SEO analysis older than the record, or never made, is
 * told as such by the external API (includes/api/seo.php and the findings
 * list): without a score, a count or a finding. A description filled in since
 * was told as "0 words" by an assistant that read the product. The functions
 * run in a namespace whose schema probes and queries are the stand-ins below.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/seo.php');

function _api_seo_stale_load()
{
	static $loaded = false;

	if ($loaded) {
		return;
	}

	$loaded = true;
	$code = '';

	foreach (array('seo.php', 'resources/seo.php') as $file) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/' . $file);
		$source = preg_replace('/function api_seo_library\(\) \{.*?\n\}\n/s', '', $source);
		$code .= "\n" . preg_replace(array('/^<\?php/', '/if \(!defined\(\'PG_API_ENTRY\'\) && !defined\(\'PG_API_PANEL\'\)\) \{\s*exit;\s*\}/'), '', $source);
	}

	eval('namespace pg_test_api_seo;
		const URL_SCHEME = "https://"; const HOSTNAME_SETTING = "example.com"; const PATH = "/";
		class Rows { public static $sql = array(); public static $stale = 0; }
		function api_seo_library() {}
		function pg_seo_schema_ready() { return true; }
		function pg_seo_structure_schema_ready() { return true; }
		function pg_seo_link_schema_ready() { return true; }
		function pg_seo_load_issues() { return array(array("code" => "thin_content", "severity" => "warning", "occurrences" => 1, "detail" => "0")); }
		function api_time($value) { return $value ? (string) $value : null; }
		function api_rows($sql) { Rows::$sql[] = $sql; return array(array("id" => 7, "name" => "MUG", "stale" => Rows::$stale)); }
		' . $code);
}

function _api_seo_stale_row($more = array())
{
	return $more + array(
		'seo_score' => 19, 'seo_analysis_current' => 1, 'seo_checked_at' => 100, 'seo_meta_score' => 19,
		'seo_struct_score' => 40, 'seo_struct_current' => 1, 'seo_struct_checked_at' => 100, 'seo_link_score' => 50, 'seo_speed_score' => 60,
		'seo_flags' => 32 | 131072, 'timestamp' => 90,
		'seo_analysis' => json_encode(array('checks' => array(
			array('c' => 'desc_present', 's' => 'fail', 'w' => 18, 'e' => 0),
			array('c' => 'description_volume', 's' => 'fail', 'w' => 8, 'e' => 0, 'd' => array('words' => 0)),
		))),
	);
}

function test_api_seo_block_current_is_told()
{
	_api_seo_stale_load();
	$seo = \pg_test_api_seo\api_seo_block('product', 7, _api_seo_stale_row(), true);

	pg_assert_same(19, $seo['score']);
	pg_assert_same(40, $seo['scores']['structure']);
	pg_assert_same(array('meta' => false, 'structure' => false), $seo['stale']);
	pg_assert_same(null, $seo['note']);
	pg_assert_same(array('desc_missing', 'no_h1'), $seo['flags']);
	pg_assert_same(array('desc_present', 'description_volume', 'thin_content'), array_column($seo['issues'], 'code'));
	pg_assert_contains('(meta_description)', $seo['issues'][0]['label'], 'an empty search description is not the long one');
}

function test_api_seo_block_stale_gives_no_figure()
{
	_api_seo_stale_load();
	$seo = \pg_test_api_seo\api_seo_block('product', 7, _api_seo_stale_row(array('seo_analysis_current' => 0, 'timestamp' => 200)), true);

	pg_assert_same(null, $seo['score']);
	pg_assert_same(array(null, null, null), array($seo['scores']['meta'], $seo['scores']['structure'], $seo['scores']['links']));
	pg_assert_same(array(), $seo['flags']);
	pg_assert_same(array(), $seo['issues'], 'no "0 words"');
	pg_assert_contains('Not analysed since the last change', $seo['note']);
}

function test_api_seo_block_never_analysed()
{
	_api_seo_stale_load();
	$seo = \pg_test_api_seo\api_seo_block('product', 7, _api_seo_stale_row(array('seo_analysis_current' => 0, 'seo_checked_at' => 0, 'seo_struct_current' => 0, 'seo_analysis' => '')), true);

	pg_assert_same(null, $seo['score']);
	pg_assert_same(array(), $seo['issues']);
	pg_assert_contains('Not analysed yet', $seo['note']);
}

// The structure pass takes a record saved after its last look as due with no
// mark of its own; the meta half, scored at the save, stands.
function test_api_seo_block_structure_older_than_the_save()
{
	_api_seo_stale_load();

	foreach (array('timestamp', 'page_timestamp') as $column) {
		$seo = \pg_test_api_seo\api_seo_block('page', 7, _api_seo_stale_row(array($column => 101)), true);

		pg_assert_same(array('meta' => false, 'structure' => true), $seo['stale'], $column);
		pg_assert_same(19, $seo['score']);
		pg_assert_same(array(null, null), array($seo['scores']['structure'], $seo['scores']['links']));
		pg_assert_same(array('desc_missing'), $seo['flags']);
		pg_assert_same(array('desc_present', 'description_volume'), array_column($seo['issues'], 'code'));
		pg_assert_contains('structure', $seo['note']);
	}
}

function test_api_seo_issue_list_marks_a_stale_finding()
{
	_api_seo_stale_load();
	$row = array('entity_type' => 'product', 'entity_id' => 7, 'code' => 'thin_content', 'severity' => 'warning', 'occurrences' => 3, 'source' => 'record', 'detail' => '0');
	$tell = function ($row, $stale) {
		\pg_test_api_seo\Rows::$stale = $stale;

		return \pg_test_api_seo\api_seo_issue_present($row, \pg_test_api_seo\api_seo_issue_names(array($row)));
	};

	$fresh = $tell($row, 0);
	pg_assert_same(array(3, '0', false), array($fresh['occurrences'], $fresh['detail'], $fresh['stale']));

	$stale = $tell($row, 1);
	pg_assert_same(array(null, 'Not analysed since the last change.', true), array($stale['occurrences'], $stale['detail'], $stale['stale']));
	pg_assert_contains('seo_struct_checked_at < timestamp', end(\pg_test_api_seo\Rows::$sql));

	// The accessibility report's rows are another job's.
	pg_assert_same(3, $tell(array('code' => 'a11y_img_alt') + $row, 1)['occurrences']);
}

// The page and record scores a report or a submission carries.
function test_api_seo_scores_of_reports_and_records()
{
	$visitors = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/resources/visitors.php');
	pg_assert_contains("empty(\$row['score_stale'])", $visitors);

	$forms = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/resources/forms.php');
	pg_assert_same(2, preg_match_all('/pg_seo_record_scores\(.*, true\);/', $forms));
}
