<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * DELETE /pages/{id} in a dry run says how many live flows send the page as an
 * e-mail, and names the first five to a key that may read flows. Runs in a
 * process of its own with stand-ins; no database is reached.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/php_run.php');

// The answer of the handler: its detail, and how often the flows were read.
function api_page_delete_mail_flows_answer($params, $dry, $scopes, $flows)
{
	return pg_test_php_run('define("PG_FUNCTIONS_DIR", $pg_dir); define("PG_API_ENTRY", true);
$dry = ' . var_export($dry, true) . '; $scopes = ' . var_export($scopes, true) . '; $flows = ' . var_export($flows, true) . ';
' . <<<'PHP'
$asked = array();
function answer($detail) { echo json_encode(array('detail' => $detail, 'asked' => $GLOBALS['asked'])); exit; }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function escape($text) { return addslashes($text); }
function log_activity($text) {}
function api_current_app() { return array('name' => 'k', 'api_key' => 'k', 'owner' => array('id' => 5, 'role' => 1, 'username' => 'o')); }
function api_row($sql) { return array('page_id' => 9, 'page_name' => 'thanks', 'page_folder' => 3, 'page_type' => 'standard', 'page_home' => 'no'); }
function api_exec($sql) { return true; }
function api_ok($data) { answer($data); }
function api_fail($status, $code) { answer(array('error' => $code)); }
function api_current_scopes() { return $GLOBALS['scopes']; }
function api_has_scope($scopes, $scope) { return in_array($scope, $scopes, true); }
function api_dry_run_requested() { return $GLOBALS['dry']; }
function api_dry_run_stop($would, $resource, $detail) { if ($GLOBALS['dry']) { answer($detail); } }
function pg_folder_edit_access() { return true; }
function pg_experiment_variant_hold_message() { return ''; }
function pg_recycle_ready() { return true; }
function pg_recycle_folder_id() { return 2; }
function pg_recycle_is_inside() { return false; }
function pg_recycle_park_name() {}
function pg_recycle_keep_home_mark() {}
function pg_recycle_bin_folder_id() { return 2; }
function pg_audit_fetch() { return array(); }
function pg_audit_record() {}
function pg_delete_page_record() { return array('status' => 'success', 'message' => ''); }
function pg_explorer_page_mail_flows($user, $ids) { $GLOBALS['asked'][] = array($user['id'], $ids); return $GLOBALS['flows']; }
$usage = file_get_contents($pg_dir . '/includes/explorer/handle_page_usage.php');
$at = strpos($usage, 'function pg_explorer_page_mail_flows_first(');
eval(substr($usage, $at, strpos($usage, "\n}\n", $at) + 2 - $at));
$source = file_get_contents($pg_dir . '/includes/api/resources/pages.php');
$at = strpos($source, 'function api_page_mail_flows(');
$source = str_replace("require_once(\$directory . '/view_folder_and_files_f.php');", '', substr($source, $at, strpos($source, '// What api_page_present() returns, declared') - $at));
if (!function_exists('api_page_name')) { function api_page_name($page) { return $page['page_name']; } }
if (!function_exists('pg_page_judged_folder')) { function pg_page_judged_folder($page, $folder) { return (int) $folder; } }
if (!function_exists('api_page_system_types')) { function api_page_system_types() { return array(); } }
eval($source);
api_pages_delete(
PHP
	. var_export($params + array('id' => 9), true) . ');');
}

function test_api_page_delete_dry_run_names_the_flows()
{
	$flows = array('F1', 'F2', 'F3', 'F4', 'F5', 'F6', 'F7');
	$reads = array('pages:write', 'workspace:read');

	foreach (array('to the bin' => array(), 'for good' => array('permanent' => true)) as $case => $params) {
		$answer = api_page_delete_mail_flows_answer($params, true, $reads, $flows);

		if ($answer === null) {
			return;
		}

		pg_assert_same(array('count' => 7, 'names' => array('F1', 'F2', 'F3', 'F4', 'F5')), $answer['detail']['mail_flows'] ?? $answer, $case);
		pg_assert_same(array(array(5, array(9))), $answer['asked'], $case . ': as the key\'s owner');
		pg_assert_same(array('count' => 7, 'names' => array()), api_page_delete_mail_flows_answer($params, true, array('pages:write'), $flows)['detail']['mail_flows'], $case . ': a key that may not read flows');
		pg_assert_same(array('count' => 0, 'names' => array()), api_page_delete_mail_flows_answer($params, true, $reads, array())['detail']['mail_flows'], $case . ': no flow sends it');

		$real = api_page_delete_mail_flows_answer($params, false, $reads, $flows);
		pg_assert_same(array(), $real['asked'] ?? $real, $case . ': the delete itself asks nothing');
		pg_assert_same(9, $real['detail']['id'] ?? $real, $case . ': and goes through');
	}
}
