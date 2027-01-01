<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that GET /seo/issues holds what the panel shows on a record: the
 * stored structure and link rows, then the meta findings of its analysis, and
 * that its filter takes every kind a row may be about. The list runs in a
 * namespace whose tables are the stand-ins below.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/seo.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/seo_record.php');

function _api_seo_list_load()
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

	$response = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/response.php');

	foreach (array('api_cursor_encode', 'api_cursor_decode') as $name) {
		preg_match('/^function ' . $name . '\(.*?^\}$/ms', $response, $found);
		$code .= "\n" . $found[0];
	}

	eval('namespace pg_test_api_seo_list;
		const URL_SCHEME = "https://"; const HOSTNAME_SETTING = "example.com"; const PATH = "/"; const ECOMMERCE = true;
		class Site { public static $issues = array(); public static $kinds = array(); }
		class Answer extends \Exception { public $data; public $next; }
		function api_seo_library() {}
		function escape($value) { return addslashes($value); }
		function pg_schema_has() { return true; }
		function pg_seo_schema_ready() { return true; }
		function pg_seo_structure_schema_ready() { return true; }
		function pg_recycle_bin_folder_ids() { return array(9); }
		function pg_pages_bin_sql($ids, $archive) { return " AND (page.page_folder NOT IN (" . implode(", ", $ids) . "))"; }
		function pg_catalog_bin_live_sql($table) { return " AND (" . $table . ".recycled = \'0\')"; }
		function pg_sw_record_url($page, $code, $name, $pretty, $base) { return $base . $page . "?r=" . $code; }
		function api_ok_list($data, $limit, $next) { $answer = new Answer(); $answer->data = $data; $answer->next = $next; throw $answer; }
		function api_fail($status, $code) { throw new \Exception($code); }
		function api_rows($sql) { return \_api_seo_list_rows($sql); }
		' . $code);
}

// Answers the list's statements from the stand-in tables, each condition read
// out of the statement itself.
function _api_seo_list_rows($sql)
{
	$site = '\pg_test_api_seo_list\Site';
	$limit = preg_match('/LIMIT (\d+)/', $sql, $found) ? (int) $found[1] : 1000;
	$rows = array();

	if (strpos($sql, 'FROM seo_issue') !== false) {
		$from = preg_match("/id > '(\d+)'/", $sql, $found) ? (int) $found[1] : 0;
		$kind = preg_match("/entity_type = '(\w+)'/", $sql, $found) ? $found[1] : '';

		foreach ($site::$issues as $row) {
			if (($row['id'] > $from) && (($kind === '') || ($kind === $row['entity_type']))) {
				$rows[] = $row;
			}
		}

		return array_slice($rows, 0, $limit);
	}

	if (!preg_match("/>= '(\d+)'/", $sql, $found)) {
		// The names of the rows given.
		return (strpos($sql, 'FROM seo_record') !== false)
			? array(array('submitted_form_id' => 5, 'reference_code' => 'AB12', 'page_name' => 'post', 'stale' => 0))
			: array();
	}

	$from = (int) $found[1];
	preg_match('/FROM (\w+)/', $sql, $found);
	$pattern = preg_match("/REGEXP '(.*?)'\)/", $sql, $regexp) ? '/' . $regexp[1] . '/' : '';
	$flags = preg_match('/seo_flags & (\d+)/', $sql, $bits) ? (int) $bits[1] : 0;

	foreach ($site::$kinds[$found[1]] as $row) {
		if (($row['entity_id'] >= $from) && (($pattern === '') ? ($row['seo_flags'] & $flags) : preg_match($pattern, $row['seo_analysis']))) {
			$rows[] = $row;
		}
	}

	return array_slice($rows, 0, $limit);
}

function _api_seo_list_analysis($more = array())
{
	$result = pg_seo_evaluate_meta($more + array(
		'type' => 'product', 'id' => 1, 'name' => 'Mug', 'slug' => 'mug', 'title' => '', 'description' => '', 'keywords' => '', 'searchable' => false,
		'short_description' => 'A mug', 'full_description' => str_repeat('word ', 200), 'picture_missing' => '', 'brand' => 'a', 'gtin' => 'b', 'mpn' => 'c',
	), array('site_title' => '', 'duplicate_titles' => array(), 'duplicate_descriptions' => array()));

	// As pg_seo_recalculate() stores it, with a speed check beside the others.
	$result['analysis']['checks'][] = array('c' => 'speed_server', 'w' => 5, 'e' => 0, 's' => 'fail');

	return encode_json($result['analysis']);
}

function _api_seo_list_site()
{
	_api_seo_list_load();
	$flags = pg_seo_flag_defs();
	$issue = function ($id, $kind, $entity, $code) {
		return array('id' => $id, 'entity_type' => $kind, 'entity_id' => $entity, 'code' => $code, 'severity' => 'error', 'occurrences' => 1, 'source' => 'document', 'detail' => '');
	};

	\pg_test_api_seo_list\Site::$issues = array($issue(3, 'product', 7, 'img_no_alt'), $issue(4, 'record', 5, 'h1_missing'), $issue(8, 'page', 2, 'h1_missing'));
	\pg_test_api_seo_list\Site::$kinds = array(
		'page'           => array(),
		'products'       => array(
			array('entity_id' => 6, 'stale' => 0, 'seo_analysis' => _api_seo_list_analysis(array('title' => str_repeat('Mug of a kind ', 4), 'description' => str_repeat('word ', 31)))),
			array('entity_id' => 7, 'stale' => 0, 'seo_analysis' => _api_seo_list_analysis()),
			array('entity_id' => 9, 'stale' => 1, 'seo_analysis' => _api_seo_list_analysis()),
		),
		'product_groups' => array(),
		'seo_record'     => array(array('entity_id' => 5, 'stale' => 0, 'seo_score' => 40, 'seo_checked_at' => 9, 'seo_meta_score' => 40, 'seo_flags' => $flags['desc_missing'] | $flags['title_short'] | $flags['no_h1'])),
	);
}

function _api_seo_list_ask($params)
{
	try {
		\pg_test_api_seo_list\api_seo_issues_list($params);
	} catch (\pg_test_api_seo_list\Answer $answer) {
		return $answer;
	}
}

function _api_seo_list_told($rows)
{
	return array_map(function ($row) {
		return $row['entity_type'] . ':' . $row['entity_id'] . ' ' . $row['code'];
	}, $rows);
}

function test_api_seo_issues_list_holds_the_meta_findings()
{
	_api_seo_list_site();
	$all = _api_seo_list_ask(array('limit' => 50));

	pg_assert_same(array(
		'product:7 img_no_alt', 'record:5 h1_missing', 'page:2 h1_missing',
		'product:7 title_present', 'product:7 desc_present', 'product:9 title_present', 'product:9 desc_present',
		'record:5 desc_present', 'record:5 title_length',
	), _api_seo_list_told($all->data), 'the stored rows in their order, then the meta findings; speed is not listed');
	pg_assert_same(null, $all->next);

	pg_assert_same(array('meta', 'error', 1, false), array($all->data[3]['source'], $all->data[3]['severity'], $all->data[3]['occurrences'], $all->data[3]['stale']));
	pg_assert_same(array(null, true), array($all->data[5]['occurrences'], $all->data[5]['stale']), 'changed since: no figure');
	pg_assert_same(array(null, 'https://example.com/post?r=AB12'), array($all->data[7]['name'], $all->data[7]['url']));
	pg_assert_same(array_keys(\pg_test_api_seo_list\api_seo_issue_schema()), array_keys($all->data[3]));
}

function test_api_seo_issues_list_pages_through_both_parts()
{
	_api_seo_list_site();
	$all = _api_seo_list_told(_api_seo_list_ask(array('limit' => 50))->data);

	foreach (array(1, 2, 3, 4) as $limit) {
		$read = array();
		$cursor = '';
		$turns = 0;

		do {
			$answer = _api_seo_list_ask(array('limit' => $limit, 'cursor' => $cursor));
			$read = array_merge($read, _api_seo_list_told($answer->data));
			$cursor = $answer->next;
			$turns++;
		} while (($cursor !== null) && ($turns < 20));

		pg_assert_same($all, $read, 'limit ' . $limit);
	}

	// A cursor handed out before the meta findings were listed goes on.
	pg_assert_same(array_slice($all, 2), _api_seo_list_told(_api_seo_list_ask(array('limit' => 50, 'cursor' => \pg_test_api_seo_list\api_cursor_encode(4, 4)))->data));
}

function test_api_seo_issues_list_filters_both_parts()
{
	_api_seo_list_site();

	pg_assert_same(array('record:5 h1_missing', 'record:5 desc_present', 'record:5 title_length'), _api_seo_list_told(_api_seo_list_ask(array('limit' => 50, 'entity_type' => 'record'))->data));

	$meta = function ($params) {
		return _api_seo_list_told(\pg_test_api_seo_list\api_seo_meta_rows($params, array('kind' => 0, 'id' => 0, 'check' => 0), 50));
	};
	pg_assert_same(array('product:7 desc_present', 'product:9 desc_present', 'record:5 desc_present'), $meta(array('code' => 'desc_present')));
	pg_assert_same(array('record:5 title_length'), $meta(array('severity' => 'warning')));
	pg_assert_same(array(), $meta(array('severity' => 'notice')));
	pg_assert_same(array(), $meta(array('code' => 'speed_server')));
	pg_assert_same(array(), $meta(array('code' => "a' OR 1")));
}

// The record's own block and the list tell one analysis in the same codes.
function test_api_seo_issues_list_says_what_the_record_says()
{
	_api_seo_list_site();
	$block = \pg_test_api_seo_list\api_seo_meta_issues(_api_seo_list_analysis());

	pg_assert_same(array('title_present', 'desc_present'), array_values(array_column($block, 'code')));
	pg_assert_contains('(meta_description)', array_values($block)[1]['label']);
}

function test_api_seo_issues_filter_takes_every_kind_the_list_gives()
{
	_api_seo_list_load();
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
	$route = substr($source, (int) strpos($source, "'id'      => 'seo.issues'"), 4000);

	pg_assert_same(1, preg_match("/'name' => 'entity_type'.*?'values' => array\((.*?)\)/", $route, $found));
	pg_assert_same(\pg_test_api_seo_list\api_seo_issue_kinds(), explode("', '", trim($found[1], "'")));
}
