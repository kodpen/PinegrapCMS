<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that the external API's pages (includes/api/resources/pages.php) tell
 * a page in the Recycle Bin under its own name, never the parked
 * "pgbin_<id>_" one: in the answers, in the Site Log lines and in the
 * page.updated event. The resource's functions run in a namespace whose
 * database and answer functions are the stand-ins below.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function _api_binned_page_load()
{
	static $loaded = false;

	if ($loaded) {
		return;
	}

	$loaded = true;

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/resources/pages.php');

	// Folder 4 is the Recycle Bin, folder 6 a live one.
	$stand_ins = '
		const URL_SCHEME = "https://";
		const HOSTNAME_SETTING = "example.com";
		const PATH = "/";
		class Answer extends \Exception { public $data; public function __construct($data) { parent::__construct("answer"); $this->data = $data; } }
		class Calls { public static $row = array(); public static $log = array(); public static $events = array(); public static $held = array(); public static $dry = false; }
		function api_seo_library() {}
		function api_seo_columns($prefix, $depth = false) { return ""; }
		function api_seo_block($type, $id, $row, $issues = false) { return array(); }
		function api_time($value) { return (string) $value; }
		function api_row($sql) { return Calls::$row; }
		function api_rows($sql) { return array(Calls::$row); }
		function api_exec($sql) { return true; }
		function api_ok($data) { throw new Answer($data); }
		function api_ok_list($data) { throw new Answer($data); }
		function api_fail($status, $code) { throw new Answer(array("error" => $code)); }
		function api_dry_run_stop($action, $type, $data) { if (Calls::$dry) { throw new Answer($data); } }
		function api_dry_run_requested() { return Calls::$dry; }
		function api_current_scopes() { return array(); }
		function api_has_scope($scopes, $scope) { return in_array($scope, $scopes, true); }
		function pg_explorer_page_mail_flows() { return array(); }
		function pg_explorer_page_mail_flows_first($names) { return array("count" => count($names), "names" => $names); }
		function api_current_app() { return array("name" => "Sync", "api_key" => "k1", "owner" => array("id" => 1, "role" => 0, "username" => "owner")); }
		function escape($value) { return addslashes((string) $value); }
		function log_activity($text) { Calls::$log[] = $text; }
		function pg_announce($event, $data) { Calls::$events[$event] = $data; }
		function pg_audit_fetch() { return array(); }
		function pg_audit_record() {}
		function pg_delete_page_record() { return array("status" => "success", "message" => ""); }
		function pg_experiment_variant_hold_message($id, $name) { Calls::$held[] = $name; return ""; }
		function pg_folder_edit_access() { return true; }
		function pg_page_noindex_ready() { return true; }
		function pg_recycle_bin_folder_id() { return 4; }
		function pg_seo_schema_ready() { return false; }
		function update_tag_cloud_keywords_for_page() {}
		function function_exists($name) { return false; }
		function api_folder_effective_access($id) { return ((int) $id === 4) ? "private" : "public"; }
	';

	eval('namespace PgTestBinnedPage; ' . $stand_ins . substr($source, (int) strpos($source, 'function api_page_sitemap_types(')));
}

// Calls a function of the resource on a stored page and gives its answer.
function _api_binned_page_call($function, array $params, $name, $folder, $dry = false)
{
	_api_binned_page_load();

	\PgTestBinnedPage\Calls::$row = array(
		'page_id' => '12', 'page_name' => $name, 'page_folder' => $folder, 'page_home' => 'no',
		'page_type' => 'standard', 'layout_type' => 'custom', 'page_title' => 'About', 'page_meta_description' => '',
		'page_search' => '0', 'page_search_keywords' => '', 'sitemap' => '0', 'page_meta_keywords' => '',
		'comments' => '0', 'comments_allow_new_comments' => '0', 'comments_automatic_publish' => '0',
		'comments_require_login_to_comment' => '0', 'noindex' => '0', 'nofollow' => '0',
		'page_timestamp' => '1', 'seo_analysis_current' => '0');
	\PgTestBinnedPage\Calls::$log = array();
	\PgTestBinnedPage\Calls::$events = array();
	\PgTestBinnedPage\Calls::$held = array();
	\PgTestBinnedPage\Calls::$dry = $dry;

	try {
		call_user_func('PgTestBinnedPage\\' . $function, $params);
	} catch (\PgTestBinnedPage\Answer $answer) {
		return $answer->data;
	}

	return null;
}

function test_api_page_in_the_bin_is_read_under_its_own_name()
{
	$page = _api_binned_page_call('api_pages_get', array('id' => 12), 'pgbin_12_about', '4');

	pg_assert_same('about', $page['name']);
	pg_assert_contains('pgbin_12_about', $page['url'], 'the address stays the stored one');

	$list = _api_binned_page_call('api_pages_list', array(), 'pgbin_12_about', '4');

	pg_assert_same('about', $list[0]['name'], 'in the listing');
}

function test_api_page_outside_the_bin_keeps_its_stored_name()
{
	$page = _api_binned_page_call('api_pages_get', array('id' => 12), 'about', '6');
	pg_assert_same('about', $page['name']);

	$page = _api_binned_page_call('api_pages_get', array('id' => 12), 'pgbin_12_about', '6');
	pg_assert_same('pgbin_12_about', $page['name'], 'a live page is served under this name');

	$page = _api_binned_page_call('api_pages_get', array('id' => 12), 'pgbin_13_about', '4');
	pg_assert_same('pgbin_13_about', $page['name'], 'the prefix of another page is part of the name');
}

function test_api_update_of_a_binned_page_tells_its_own_name()
{
	$page = _api_binned_page_call('api_pages_update', array('id' => 12, 'title' => 'Team'), 'pgbin_12_about', '4');

	pg_assert_same('about', $page['name'], 'the answer');
	pg_assert_same(1, count(\PgTestBinnedPage\Calls::$log));
	pg_assert_contains('(about)', \PgTestBinnedPage\Calls::$log[0], 'the Site Log line');
	pg_assert_same(array('id' => 12, 'name' => 'about'), \PgTestBinnedPage\Calls::$events['page.updated'], 'the event');
}

// The folder a page is already in, sent alone as GET answered it: the page is
// answered and nothing is written.
function test_api_update_with_the_folder_the_page_is_in_answers_the_page()
{
	$page = _api_binned_page_call('api_pages_update', array('id' => 12, 'folder_id' => 6), 'about', '6');

	pg_assert_same('about', $page['name'] ?? '');
	pg_assert_same(array(), \PgTestBinnedPage\Calls::$log, 'no line in the Site Log');
	pg_assert_same(array(), \PgTestBinnedPage\Calls::$events, 'no event');
}

function test_api_permanent_delete_of_a_binned_page_tells_its_own_name()
{
	$params = array('id' => 12, 'permanent' => true);
	$dry = _api_binned_page_call('api_pages_delete', $params, 'pgbin_12_about', '4', true);

	pg_assert_same('about', $dry['name'], 'the dry run');
	pg_assert_same(array('about'), \PgTestBinnedPage\Calls::$held, 'the refusal of a held draft');

	$done = _api_binned_page_call('api_pages_delete', $params, 'pgbin_12_about', '4');

	pg_assert_true($done['deleted']);
	pg_assert_contains('(about)', \PgTestBinnedPage\Calls::$log[0], 'the Site Log line');
}
