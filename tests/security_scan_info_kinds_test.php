<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Security Scan's info kinds (pg_security_info_kinds()): a new
 * application key is information, never a problem. One test for every
 * reader of findings: the Security Scan section and the API (section rows
 * and their counts), the Maintenance scan (its lines, counts and head), the
 * Firewall card, System Status and the alert mail (the SQL condition of
 * their counts), and the info line that says the keys instead.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/maintenance_scan.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/maintenance_scan_pane.php');

function security_scan_info_test_row($id, $kind, $place, $state = 0, $severity = 2)
{
	return array(
		'id'         => $id,
		'kind'       => $kind,
		'place'      => $place,
		'severity'   => $severity,
		'state'      => $state,
		'detail'     => json_encode(array('created' => 1800000000)),
		'note'       => '',
		'acted_at'   => 0,
		'first_seen' => 1000 + $id,
		'last_seen'  => 2000 + $id,
	);
}

// A stored open key finding (from before the upgrade, or a scan since) beside
// a new Designer account.
function security_scan_info_test_rows()
{
	return array(
		security_scan_info_test_row(1, 'api_key_new', 'api_app:3', PG_SECURITY_STATE_OPEN),
		security_scan_info_test_row(2, 'api_key_new', 'api_app:4', PG_SECURITY_STATE_IGNORED),
		security_scan_info_test_row(3, 'account_new_designer', 'user:7', PG_SECURITY_STATE_OPEN),
	);
}

function test_security_scan_info_a_new_key_is_not_a_problem_kind()
{
	pg_assert_same(array('api_key_new'), pg_security_info_kinds(), 'the info kinds');
	pg_assert_false(pg_security_kind_is_problem('api_key_new'), 'a new key is information');
	pg_assert_true(pg_security_kind_is_problem('account_new_designer'), 'a new Designer stays a problem');
	pg_assert_true(pg_security_kind_is_problem('account_new_admin'), 'a new Administrator stays a problem');
	pg_assert_same("(kind NOT IN ('api_key_new'))", pg_security_problem_kinds_sql(), 'the SQL condition of the Firewall card, System Status and the mail');
}

function test_security_scan_info_a_stored_key_finding_is_not_listed()
{
	$rows = pg_security_section_sort(security_scan_info_test_rows());

	pg_assert_same(array('account_new_designer'), array_column($rows, 'kind'), 'the section and the API list only the account');

	$counts = pg_security_section_open_counts($rows);
	pg_assert_same(1, array_sum($counts), 'the API counts one open finding');
	pg_assert_same(1, $counts[PG_SECURITY_SEVERITY_MEDIUM], 'the account\'s severity');

	// The Maintenance scan reads findings through pg_maintenance_scan_from_findings()
	// even if a row reaches it unsorted.
	$open = pg_maintenance_scan_from_findings(security_scan_info_test_rows());
	pg_assert_same(array('account_new_designer'), array_column($open, 'kind'), 'only the account is a problem');

	pg_assert_same(0, count(pg_maintenance_scan_kept_rows($rows)), 'an ignored key is not in Quarantine and ignored');
}

function test_security_scan_info_a_new_key_is_not_counted()
{
	$lines = pg_maintenance_scan_merge(array(), array(), array(), pg_maintenance_scan_from_findings(security_scan_info_test_rows()), array(), 3000);
	$counts = pg_maintenance_scan_counts($lines, 0, 0);

	pg_assert_same(1, count($lines), 'one line: the account');
	pg_assert_same('security:account_new_designer:user:7', $lines[0]['id'], 'the account\'s line');
	pg_assert_same(1, $counts['lines'], 'one problem in the head, the row and the warning');

	$face = pg_maintenance_scan_head_face($counts, 3000, '', 'today', array('last_files' => 0, 'last_records' => 0));
	pg_assert_same(lang('1 problem found'), $face['title'], 'the head says one problem');

	// Seven keys alone are no problem at all.
	$keys = array();

	for ($i = 1; $i <= 7; $i++) {
		$keys[] = security_scan_info_test_row($i, 'api_key_new', 'api_app:' . $i);
	}

	pg_assert_same(array(), pg_maintenance_scan_from_findings($keys), 'no line for keys');
	pg_assert_same(0, array_sum(pg_security_section_open_counts(pg_security_section_sort($keys))), 'no open finding for keys');
}

function test_security_scan_info_the_new_key_line()
{
	$now = 1800000000;
	$app = function ($id, $age, $kind = 'server', $status = 'active') use ($now) {
		return array('id' => $id, 'name' => 'App ' . $id, 'kind' => $kind, 'status' => $status, 'created_timestamp' => $now - $age);
	};

	pg_assert_same(0, pg_security_new_key_count(array(), $now), 'no key');
	pg_assert_same('', pg_security_new_key_line(0), 'no line for none');
	pg_assert_false(strpos(pg_maintenance_scan_head_html(array('tone' => 't', 'icon' => 'bi-x', 'title' => 'T', 'line' => 'L', 'running' => false), array(), ''), 'pg_mscan_info') !== false, 'no line drawn');

	$one = array($app(1, 3600), $app(2, 40 * 86400), $app(3, 3600, 'device'), $app(4, 3600, 'server', 'revoked'));
	pg_assert_same(1, pg_security_new_key_count($one, $now), 'one key inside the window');
	pg_assert_same(lang('1 application key was created in the last 30 days'), pg_security_new_key_line(1), 'singular');

	$three = array($app(1, 3600), $app(2, 86400), $app(3, 29 * 86400));
	pg_assert_same(3, pg_security_new_key_count($three, $now), 'three keys');
	pg_assert_same(lang(array('string' => '{var:1} application keys were created in the last 30 days', 'vars' => 3)), pg_security_new_key_line(3), 'plural');

	$html = pg_maintenance_scan_head_html(array('tone' => 't', 'icon' => 'bi-x', 'title' => 'T', 'line' => 'L', 'running' => false), array(), pg_security_new_key_line(3));
	pg_assert_true(strpos($html, 'href="api_settings.php"') !== false, 'the line opens Application Access');
	pg_assert_true(strpos($html, h(pg_security_new_key_line(3))) !== false, 'with its words');
	pg_assert_false(strpos($html, 'type="checkbox"') !== false, 'no checkbox');
}

function test_security_scan_info_a_new_account_is_unchanged()
{
	$now = 1800000000;
	$users = array(array('user_id' => '7', 'user_role' => '1', 'user_created' => (string) ($now - 3600)));
	$apps = array(array('id' => 3, 'name' => 'Sync', 'kind' => 'server', 'status' => 'active', 'created_timestamp' => $now - 3600));
	$kinds = array_column(pg_security_accounts_sightings($users, $apps, $now), 'kind');

	sort($kinds);
	pg_assert_same(array('account_new_designer', 'api_key_new'), $kinds, 'the rules still see both');

	$map = pg_maintenance_scan_fix_map();
	pg_assert_same('ignore', $map['security']['account_new_designer']['action'], 'the account keeps its Ignore fix');
}
