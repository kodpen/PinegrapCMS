<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Site Settings > Maintenance scan (includes/fn/maintenance_scan_pane.php):
 * the head in its four states, the Problems row with nothing wrong, a line
 * with no fix naming where it is settled, a grouped line opening to its
 * findings, one count everywhere, the rows and anchors of the moved cards,
 * the api.php action.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_SETTINGS_MENU')) {
	define('PG_SETTINGS_MENU', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/maintenance_scan_pane.php');
require_once(PG_FUNCTIONS_DIR . '/includes/settings/registry.php');

function maintenance_scan_pane_test_source($file)
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
}

function maintenance_scan_pane_test_check($key, $state, $href = '')
{
	return array('key' => $key, 'job' => false, 'state' => $state, 'icon' => 'bi-circle', 'color' => '', 'title' => $key, 'value' => '', 'message' => $key . ' message', 'href' => $href);
}

function maintenance_scan_pane_test_finding($id, $kind, $place, $severity = 3)
{
	return array('id' => $id, 'kind' => $kind, 'place' => $place, 'severity' => $severity, 'state' => PG_SECURITY_STATE_OPEN, 'detail' => '', 'note' => '', 'acted_at' => 0, 'first_seen' => 1000, 'last_seen' => 1000);
}

function maintenance_scan_pane_test_security($files = 0, $records = 0)
{
	return pg_security_scan_state(array('last_finished' => 100, 'last_files' => $files, 'last_records' => $records));
}

function test_maintenance_scan_pane_nothing_wrong()
{
	$lines = pg_maintenance_scan_merge(pg_maintenance_scan_from_checks(array(maintenance_scan_pane_test_check('SSL Status', 'ok'))), array(), array(), array(), array(), 5000);

	pg_assert_same(array(), $lines, 'a healthy site has no line');
	pg_assert_contains(h(lang('Nothing to do')), pg_maintenance_scan_problems_html($lines, array()), 'the row lists nothing');
	pg_assert_same(false, strpos(pg_maintenance_scan_problems_html($lines, array()), 'data-pg-mscan-line'), 'no line drawn');

	$fold = pg_maintenance_scan_fold_problems($lines, true);
	pg_assert_same(lang('Nothing to do'), $fold['line']);
	pg_assert_same(array(lang('All clean'), 'pg-tone-teal'), $fold['pill']);
	pg_assert_false($fold['attention']);

	$face = pg_maintenance_scan_head_face(pg_maintenance_scan_counts($lines, 26, 0), 100, '', 'today 03:00', maintenance_scan_pane_test_security(6515, 209));
	pg_assert_same(lang('No problem found'), $face['title']);
	pg_assert_same('pg-tone-teal', $face['tone']);
	pg_assert_contains('6,515', $face['line'], 'the files the scan read');
	pg_assert_false($face['running']);
}

function test_maintenance_scan_pane_never_scanned_and_running()
{
	$counts = pg_maintenance_scan_counts(array(), 0, 0);

	$face = pg_maintenance_scan_head_face($counts, 0, '', '', pg_security_scan_state(null));
	pg_assert_same(lang('Not scanned yet'), $face['title']);
	pg_assert_same('pg-tone-gray', $face['tone']);
	pg_assert_same(lang('Not scanned yet'), pg_maintenance_scan_fold_problems(array(), false)['line']);

	$state = pg_maintenance_scan_state(array('started' => 50, 'phase' => 'security'));
	$security = pg_security_scan_state(array('started' => 50, 'phase' => 'files', 'files' => 2140));
	$progress = pg_maintenance_scan_progress($state, $security);
	pg_assert_contains('2,140', $progress, 'the files so far');

	$face = pg_maintenance_scan_head_face($counts, 0, $progress, '', $security);
	pg_assert_true($face['running']);
	pg_assert_same($progress, $face['line']);

	$html = pg_maintenance_scan_head_html($face);
	pg_assert_contains('id="pg_mscan_now" disabled', $html, 'Scan now is off while a scan runs');
	pg_assert_contains(h(lang('Scanning')), $html);
	pg_assert_contains('data-pg-scan-failed=', $html, 'the sentence of a failed request');

	pg_assert_same('', pg_maintenance_scan_progress(pg_maintenance_scan_state(null), $security), 'idle says nothing');
	pg_assert_same(lang('Scanning now: the checks'), pg_maintenance_scan_progress(pg_maintenance_scan_state(array('started' => 5, 'phase' => 'checks')), $security));
}

function test_maintenance_scan_pane_quiet_lines_under_the_head()
{
	$face = pg_maintenance_scan_head_face(pg_maintenance_scan_counts(array(), 1, 0), 100, '', 'today', maintenance_scan_pane_test_security());
	$html = pg_maintenance_scan_head_html($face, array(pg_security_development_line(), pg_security_files_unjudged_text()));

	pg_assert_contains(h(pg_security_development_line()), $html, 'the development mode line stays');
	pg_assert_contains(h(pg_security_files_unjudged_text()), $html, 'the not judged line stays');

	$view = maintenance_scan_pane_test_source('includes/fn/maintenance_scan_pane.php');
	pg_assert_contains('pg_security_development_line()', $view);
	pg_assert_contains('pg_security_files_unjudged_text()', $view);
}

function test_maintenance_scan_pane_one_count_everywhere()
{
	$checks = pg_maintenance_scan_from_checks(array(
		maintenance_scan_pane_test_check('Web Server Rules', 'fail'),
		maintenance_scan_pane_test_check('Unlisted Proxy', 'warn', 'settings_firewall.php#pgset-proxies'),
	));
	$lines = pg_maintenance_scan_merge($checks, array('Web Server Rules' => true), array(), array(), array(), 5000);
	$counts = pg_maintenance_scan_counts($lines, 26, 2);

	pg_assert_same(2, $counts['lines']);
	pg_assert_same(lang(array('string' => '{var:1} problems found', 'vars' => 2)), pg_maintenance_scan_head_face($counts, 100, '', 'today', maintenance_scan_pane_test_security())['title']);

	$fold = pg_maintenance_scan_fold_problems($lines, true);
	pg_assert_true(strpos($fold['line'], lang(array('string' => '{var:1} problems', 'vars' => 2))) === 0, 'the row counts the same lines');
	pg_assert_same(pg_maintenance_scan_severity_face('high'), $fold['pill'], 'the worst severity');
	pg_assert_true($fold['attention'], 'a high line opens the row');

	$html = pg_maintenance_scan_problems_html($lines, array());
	pg_assert_contains('data-pg-mscan-filter="">' . h(lang('All')) . ' <span class="pg-seg-count">2</span>', $html, 'the filter counts the same lines');
	pg_assert_same(2, substr_count($html, 'data-pg-mscan-line='), 'one row a line');
	pg_assert_same(false, strpos($html, 'data-pg-mscan-filter="critical"'), 'a severity with no line is left out');
	pg_assert_same(1, substr_count($html, 'type="checkbox"'), 'a box on the safe line only');
}

function test_maintenance_scan_pane_line_without_fix_names_where()
{
	$checks = pg_maintenance_scan_from_checks(array(
		maintenance_scan_pane_test_check('Unlisted Proxy', 'warn', 'settings_firewall.php#pgset-proxies'),
		maintenance_scan_pane_test_check('PHP Version', 'warn', 'https://example.com/screen.php'),
	));
	$lines = pg_maintenance_scan_merge($checks, array(), array(), array(), array(), 5000);
	$html = pg_maintenance_scan_problems_html($lines, array());

	pg_assert_contains('data-pg-settings="firewall" data-pg-settings-section="pgset-proxies"', $html, 'a Site Settings row, opened inside the dialog');
	pg_assert_contains(h(lang('Open the setting')), $html);
	pg_assert_contains(h(lang('Open its screen')), $html, 'a screen as Open');
	pg_assert_contains(h(lang('Not fixed with one click: open its screen to settle it.')), $html);

	// A fix above the person's role: who can, no button.
	$limited = pg_maintenance_scan_for_role(pg_maintenance_scan_merge(pg_maintenance_scan_from_checks(array(maintenance_scan_pane_test_check('Web Server Rules', 'fail'))), array('Web Server Rules' => true), array(), array(), array(), 5000), 2);
	$row = pg_maintenance_scan_problem_row($limited[0], array());
	pg_assert_contains(h(lang('An administrator can fix this.')), $row);
	pg_assert_same(false, strpos($row, '<a class="pg-button'), 'no way out to draw');
}

function test_maintenance_scan_pane_grouped_line_opens_to_its_findings()
{
	$findings = array();

	for ($id = 1; $id <= 7; $id++) {
		$findings[$id] = maintenance_scan_pane_test_finding($id, 'file_php_unknown', 'x' . $id . '.php');
	}

	$lines = pg_maintenance_scan_merge(array(), array(), array(), array_values($findings), array(), 5000);
	pg_assert_same(1, count($lines), 'seven findings of one kind are one line');

	$html = pg_maintenance_scan_problems_html($lines, $findings);
	pg_assert_contains(h(lang(array('string' => 'Show the {var:1} findings', 'vars' => 7))), $html);
	pg_assert_contains('x1.php, x2.php, x3.php, x4.php', $html, 'the first four named');
	pg_assert_contains(h(lang(array('string' => 'and {var:1} more', 'vars' => 3))), $html);
	pg_assert_same(7, substr_count($html, 'data-pg-scan-act="quarantine"'), 'each finding with its own Quarantine');
	pg_assert_same(7, substr_count($html, 'data-pg-scan-note="'), 'and its own Ignore');
	pg_assert_contains('aria-expanded="false"', $html);

	// Three or fewer stay single lines, each with its own buttons.
	$single = pg_maintenance_scan_merge(array(), array(), array(), array($findings[1]), array(), 5000);
	$row = pg_maintenance_scan_problems_html($single, $findings);
	pg_assert_contains('data-pg-scan-act="quarantine" data-pg-scan-id="1"', $row);
	pg_assert_contains('<span class="font-monospace text-break">x1.php</span>', $row, 'the place in mono');
}

function test_maintenance_scan_pane_category_and_anchors()
{
	$registry = maintenance_scan_pane_test_source('includes/settings/registry.php');
	$category = substr($registry, strpos($registry, "'maintenance_scan' => array("), 2000);

	pg_assert_contains("'group' => 'running'", $category);
	pg_assert_contains("'pgset-scan'      => lang('Problems')", $category);
	pg_assert_contains("'pgset-tools'     => lang('Tools')", $category);
	pg_assert_contains("'pgset-scan-kept' => lang('Quarantine and ignored')", $category);
	pg_assert_true(strpos($registry, "'maintenance_scan' => array(") > strpos($registry, "'maintenance' => array("), 'after Updates and maintenance');

	$anchors = pg_settings_legacy_anchors();
	pg_assert_same(array('maintenance_scan', 'pgset-tools'), $anchors['pgset-tools'], '#pgset-tools lands on the Tools row');
	pg_assert_same(array('maintenance_scan', 'pgset-scan'), $anchors['pgset-scan'], '#pgset-scan lands on the Problems row');

	foreach (array('settings_maintenance_scan.php', 'includes/settings/maintenance_scan.php', 'includes/settings/maintenance_scan.save.php') as $file) {
		pg_assert_true(is_file(PG_FUNCTIONS_DIR . '/' . $file), $file);
	}

	pg_assert_contains("'settings_maintenance_scan' =>", maintenance_scan_pane_test_source('get_help_url.php'), 'the help row');

	$pane = maintenance_scan_pane_test_source('includes/settings/maintenance_scan.php');

	foreach (pg_maintenance_scan_fold_order() as $key) {
		pg_assert_contains('id="pgset-' . $key . '"', $pane, $key . ' is drawn');
	}

	pg_assert_contains('<div id="pg_scan_list">', $pane, 'the findings list keeps its id');
	pg_assert_contains('pg_maintenance_tools_row_part(', $pane, 'the tools drawn as before (pg_maintenance_tools_row_html() through their part)');
	pg_assert_same(false, strpos($pane, 'card-header'), 'the row head names the part');
	pg_assert_same(false, strpos($pane, 'form-text'), 'help as a text line');
}

function test_maintenance_scan_pane_moved_rows()
{
	$row = pg_maintenance_scan_moved_row(lang('The tools moved to Maintenance scan.'), 'pgset-tools');

	pg_assert_same(lang('Moved to Maintenance scan'), $row['line']);
	pg_assert_false($row['attention']);
	pg_assert_contains('data-pg-settings="maintenance_scan" data-pg-settings-section="pgset-tools"', $row['html'], 'opens the row in the dialog');
	pg_assert_contains(h(lang('Open Maintenance scan')), $row['html']);
	pg_assert_contains('pg-button-quiet', $row['html']);
	pg_assert_same(false, strpos($row['html'], 'id="pgset-'), 'no card id of its own: the old anchor goes to the new place');
}

function test_maintenance_scan_pane_step_action()
{
	$actions = maintenance_scan_pane_test_source('includes/panel/actions.php');
	pg_assert_contains("'maintenance_scan_step' => array('file' => 'security.php', 'handler' => 'pg_panel_maintenance_scan_step', 'exempt' => false, 'any_role' => true, 'token' => true, 'write' => true)", $actions);

	$handler = maintenance_scan_pane_test_source('includes/panel/security.php');
	$body = substr($handler, strpos($handler, 'function pg_panel_maintenance_scan_step('));
	pg_assert_contains('pg_panel_security_scan_user()', $body, 'Manager and above');
	pg_assert_contains('validate_token()', $body);
	pg_assert_contains('pg_maintenance_scan_run(PG_SECURITY_SCAN_STEP_SECONDS)', $body, 'eight seconds a request');
	pg_assert_same(false, strpos($body, 'pg_cron_ran('), 'a run by hand moves the schedule through the state row, not a job stamp');

	$script = maintenance_scan_pane_test_source('assets/js/backend.src.js');
	pg_assert_contains("api({ action: 'maintenance_scan_step' })", $script);
	pg_assert_contains('answer.busy ? 3000 : 0', $script, 'every 3 seconds while busy');
}
