<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Security Scan section (includes/fn/security_scan_section.php):
 * the severity pill, which findings Quarantine may move, the quarantine
 * file's name, the actions a row offers, the order of the list, the run's
 * state and progress line, the reason and advice of every kind, and the
 * Security Scan row of Firewall and HTTPS.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/firewall_settings_fold.php');

function test_security_section_severity_face()
{
	pg_assert_same(array(lang('Critical'), 'pg-tone-rose'), pg_security_severity_face(PG_SECURITY_SEVERITY_CRITICAL));
	pg_assert_same(array(lang('High'), 'pg-tone-amber'), pg_security_severity_face(PG_SECURITY_SEVERITY_HIGH));
	pg_assert_same(array(lang('Medium'), 'pg-tone-blue'), pg_security_severity_face(PG_SECURITY_SEVERITY_MEDIUM));
	pg_assert_same(array(lang('Low'), 'pg-tone-gray'), pg_security_severity_face(PG_SECURITY_SEVERITY_LOW));
	pg_assert_same(array(lang('Low'), 'pg-tone-gray'), pg_security_severity_face(9), 'an unknown value reads as low');
}

function test_security_section_quarantine_takes_planted_files_only()
{
	pg_assert_true(pg_security_quarantinable('file_php_unknown'));
	pg_assert_true(pg_security_quarantinable('file_php_retired'));
	pg_assert_true(pg_security_quarantinable('file_upload_executable'));
	pg_assert_true(pg_security_quarantinable('file_picture_php'));
	pg_assert_true(pg_security_quarantinable('file_shell_mark'));
	pg_assert_false(pg_security_quarantinable('file_server_config'), 'moving .htaccess away could take the site down');
	pg_assert_false(pg_security_quarantinable('content_redirect'), 'a record cannot be moved');
	pg_assert_false(pg_security_quarantinable('account_new_admin'));
}

function test_security_section_quarantine_name_never_runs()
{
	$name = pg_security_quarantine_name('data/files/shell.php');
	pg_assert_same(sha1('data/files/shell.php') . '.quarantine', $name);
	pg_assert_same($name, pg_security_quarantine_name('./data/files//shell.php'), 'one spelling of the place');
	pg_assert_same('', pg_security_quarantine_name('../config.php'), 'no file place');
	pg_assert_same('', pg_security_quarantine_name(''));
}

function test_security_section_actions_follow_the_state()
{
	$row = array('kind' => 'file_shell_mark', 'state' => PG_SECURITY_STATE_OPEN);
	pg_assert_same(array('quarantine', 'ignore'), pg_security_section_actions($row));

	$row['kind'] = 'file_server_config';
	pg_assert_same(array('ignore'), pg_security_section_actions($row), 'no Quarantine for a server settings file');

	$row['kind'] = 'content_redirect';
	pg_assert_same(array('ignore'), pg_security_section_actions($row), 'Ignore only for a record');

	pg_assert_same(array('restore'), pg_security_section_actions(array('kind' => 'file_php_unknown', 'state' => PG_SECURITY_STATE_QUARANTINED)));
	pg_assert_same(array('reopen'), pg_security_section_actions(array('kind' => 'content_redirect', 'state' => PG_SECURITY_STATE_IGNORED)));
	pg_assert_same(array(), pg_security_section_actions(array('kind' => 'content_redirect', 'state' => PG_SECURITY_STATE_GONE)));
}

// The public System Info page's row turns its switch off; no other finding
// is a switch of the site.
function test_security_section_turn_off_only_for_the_system_info_switch()
{
	$row = array('kind' => 'system_info_public', 'state' => PG_SECURITY_STATE_OPEN);
	pg_assert_same(array('turn_off', 'ignore'), pg_security_section_actions($row), 'Turn it off first, then Ignore');

	$row['state'] = PG_SECURITY_STATE_IGNORED;
	pg_assert_same(array('reopen'), pg_security_section_actions($row), 'an ignored one is reopened first');

	pg_assert_true(pg_security_switchable('system_info_public'));
	pg_assert_false(pg_security_switchable('php_display_errors'), 'a host setting is not the site\'s to turn off');
	pg_assert_same(array('quarantine', 'ignore'), pg_security_section_actions(array('kind' => 'file_shell_mark', 'state' => PG_SECURITY_STATE_OPEN)), 'a file has no Turn it off');

	$html = pg_security_section_row(array('id' => 7, 'kind' => 'system_info_public', 'place' => 'setting:system_info_public', 'detail' => '{}', 'severity' => PG_SECURITY_SEVERITY_CRITICAL, 'state' => PG_SECURITY_STATE_OPEN, 'note' => '', 'acted_at' => 0, 'first_seen' => time()));
	pg_assert_contains('data-pg-scan-act="turn_off" data-pg-scan-id="7"', $html, 'the row draws the button');
	pg_assert_contains(h(lang('Turn it off')), $html, 'with its label');
}

function test_security_section_sort_puts_open_and_worst_first()
{
	$rows = array(
		array('id' => 1, 'state' => PG_SECURITY_STATE_IGNORED, 'severity' => 4, 'last_seen' => 50),
		array('id' => 2, 'state' => PG_SECURITY_STATE_OPEN, 'severity' => 2, 'last_seen' => 90),
		array('id' => 3, 'state' => PG_SECURITY_STATE_OPEN, 'severity' => 4, 'last_seen' => 10),
		array('id' => 4, 'state' => PG_SECURITY_STATE_QUARANTINED, 'severity' => 3, 'last_seen' => 70),
		array('id' => 5, 'state' => PG_SECURITY_STATE_OPEN, 'severity' => 2, 'last_seen' => 95),
		array('id' => 6, 'state' => PG_SECURITY_STATE_GONE, 'severity' => 4, 'last_seen' => 99),
	);

	pg_assert_same(array(3, 5, 2, 4, 1), array_column(pg_security_section_sort($rows), 'id'), 'open by severity then newest; quarantined; ignored; gone left out');
}

function test_security_section_open_counts()
{
	$rows = array(
		array('state' => PG_SECURITY_STATE_OPEN, 'severity' => 4),
		array('state' => PG_SECURITY_STATE_OPEN, 'severity' => 4),
		array('state' => PG_SECURITY_STATE_OPEN, 'severity' => 2),
		array('state' => PG_SECURITY_STATE_IGNORED, 'severity' => 3),
	);

	pg_assert_same(array(4 => 2, 3 => 0, 2 => 1, 1 => 0), pg_security_section_open_counts($rows));
}

function test_security_scan_state_defaults_and_phases()
{
	$state = pg_security_scan_state(null);
	pg_assert_same(0, $state['started']);
	pg_assert_same('', $state['phase']);
	pg_assert_same(null, $state['content']);
	pg_assert_same(0, $state['last_finished']);

	$state = pg_security_scan_state(array('started' => 5, 'phase' => 'content', 'files' => 12, 'stray' => 1));
	pg_assert_same('content', $state['phase']);
	pg_assert_same(12, $state['files']);
	pg_assert_false(isset($state['stray']), 'unknown keys dropped');

	$state = pg_security_scan_state(array('started' => 5, 'phase' => 'elsewhere'));
	pg_assert_same('files', $state['phase'], 'a broken phase starts with the files of the same run');
	pg_assert_same(array('files', 'content', 'accounts'), pg_security_scan_phases());
}

function test_security_scan_progress_line()
{
	pg_assert_same('', pg_security_scan_progress(pg_security_scan_state(null)), 'no run');

	$files = pg_security_scan_progress(pg_security_scan_state(array('started' => 5, 'phase' => 'files', 'files' => 1200)));
	pg_assert_true(strpos($files, '1') !== false, 'the files checked so far');

	pg_assert_same(lang('Checking accounts and settings'), pg_security_scan_progress(pg_security_scan_state(array('started' => 5, 'phase' => 'accounts'))));
}

// A file pass without the release reference says so after the last run, so
// the unknown and retired PHP rows left open are not read as judged.
function test_security_section_run_line_says_files_were_not_judged()
{
	$note = h(pg_security_files_unjudged_text());
	$done = pg_security_scan_state(array('last_finished' => time() - 60, 'last_files' => 10, 'last_records' => 2));

	pg_assert_contains($note, pg_security_section_run_line($done, true));
	pg_assert_false(strpos(pg_security_section_run_line($done), $note) !== false, 'judged run');
	pg_assert_false(strpos(pg_security_section_run_line(pg_security_scan_state(array('started' => 5, 'phase' => 'files')), true), $note) !== false, 'a running scan');
	pg_assert_false(strpos(pg_security_section_run_line(pg_security_scan_state(null), true), $note) !== false, 'no scan yet');
}

function test_security_rule_text_covers_every_kind()
{
	$kinds = array_merge(array_keys(pg_security_file_kinds()), array_keys(pg_security_content_kinds()), pg_security_accounts_kinds());

	foreach ($kinds as $kind) {
		$text = pg_security_rule_text($kind, '{"created":1700000000,"mode":"0777","version":"8.1.0","state":"missing","fixed_in":"8.1.34"}');
		pg_assert_true($text['reason'] !== '', $kind . ': a reason');
		pg_assert_true($text['advice'] !== '', $kind . ': what to do');
	}

	pg_assert_same(array('reason' => '', 'advice' => ''), pg_security_rule_text('nothing_known', ''));
}

// A retired release file's "What to do" links to Clean Up in the Tools row
// of the Maintenance scan; other kinds link nowhere.
function test_security_rule_link_retired_to_clean_up()
{
	$link = pg_security_rule_link('file_php_retired');

	pg_assert_true(is_array($link) && (preg_match('~(^|/)settings_maintenance_scan\.php#pgset-tools$~D', $link['url']) === 1), 'Clean Up in the Tools row');
	pg_assert_true(strpos(pg_security_file_advice('file_php_retired'), 'Clean Up') !== false, 'the advice names it');
	pg_assert_same(null, pg_security_rule_link('file_php_unknown'));
}

// The scan's findings moved from the Firewall pane to the Maintenance scan:
// open ones are Problems lines, quarantined and ignored ones a row of their
// own (includes/fn/maintenance_scan_pane.php).
function test_security_section_findings_in_the_maintenance_scan()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/maintenance_scan_pane.php');

	pg_assert_false(function_exists('pg_firewall_fold_scan'), 'the Firewall row of the scan is gone');

	$rows = array(
		array('id' => 1, 'kind' => 'file_php_unknown', 'place' => 'a.php', 'state' => PG_SECURITY_STATE_IGNORED, 'severity' => 3),
		array('id' => 2, 'kind' => 'file_php_unknown', 'place' => 'b.php', 'state' => PG_SECURITY_STATE_QUARANTINED, 'severity' => 3),
		array('id' => 3, 'kind' => 'file_php_unknown', 'place' => 'c.php', 'state' => PG_SECURITY_STATE_OPEN, 'severity' => 3),
	);

	pg_assert_same(array(2, 1), array_column(pg_maintenance_scan_kept_rows($rows), 'id'), 'quarantined first, then ignored, never an open one');
	pg_assert_same(lang(array('string' => '{var:1} in quarantine', 'vars' => 1)) . ' · ' . lang(array('string' => '{var:1} ignored', 'vars' => 1)), pg_maintenance_scan_fold_kept($rows)['line']);
	pg_assert_same(lang('Nothing in quarantine') . ' · ' . lang('nothing ignored'), pg_maintenance_scan_fold_kept(array())['line']);

	// A finding's buttons are the row's, posting nothing with the pane's Save.
	$own = pg_security_section_buttons(array('id' => 9, 'kind' => 'file_php_unknown', 'state' => PG_SECURITY_STATE_OPEN));
	pg_assert_contains('data-pg-scan-act="quarantine" data-pg-scan-id="9"', $own['buttons']);
	pg_assert_contains('data-pg-scan-act="ignore" data-pg-scan-id="9"', $own['buttons']);
	pg_assert_contains('data-pg-scan-note="9"', $own['note'], 'Ignore asks for its note');
	pg_assert_same(substr_count($own['buttons'], '<button'), substr_count($own['buttons'], 'no-submit'), 'every button is no-submit');
	pg_assert_same('', pg_security_section_buttons(array('id' => 9, 'kind' => 'file_php_unknown', 'state' => PG_SECURITY_STATE_QUARANTINED))['note'], 'no note without Ignore');
}

function test_security_open_count_map()
{
	pg_assert_same(array(4 => 0, 3 => 0, 2 => 0, 1 => 0), pg_security_open_count_map(array()));
	pg_assert_same(
		array(4 => 2, 3 => 0, 2 => 5, 1 => 1),
		pg_security_open_count_map(array(
			array('severity' => '2', 'total' => '5'),
			array('severity' => '4', 'total' => '2'),
			array('severity' => '1', 'total' => '1'),
			array('severity' => '9', 'total' => '7'),
		)),
		'counts by severity, an unknown severity left out'
	);
}

function test_security_card_pills_worst_first()
{
	pg_assert_same(array(), pg_security_card_pills(array(4 => 0, 3 => 0, 2 => 0, 1 => 0)));

	$pills = pg_security_card_pills(array(4 => 0, 3 => 2, 2 => 0, 1 => 3));
	pg_assert_same(2, count($pills), 'only severities with open findings');
	pg_assert_same(array('label' => lang('High'), 'count' => '2', 'tone' => 'pg-tone-amber'), $pills[0]);
	pg_assert_same(array('label' => lang('Low'), 'count' => '3', 'tone' => 'pg-tone-gray'), $pills[1]);
}

function test_security_alert_text_high_and_critical_only()
{
	pg_assert_same('', pg_security_alert_text(array(4 => 0, 3 => 0, 2 => 4, 1 => 9)), 'medium and low findings send no alert');

	$text = pg_security_alert_text(array(4 => 1, 3 => 2, 2 => 4, 1 => 0));
	pg_assert_true($text !== '', 'a critical or high finding sends one');
	pg_assert_true(strpos($text, '3') !== false, 'the open critical and high findings are counted together');
}

function test_security_alert_new_findings()
{
	$a = str_repeat('a', 40);
	$b = str_repeat('b', 40);
	$c = str_repeat('c', 40);

	pg_assert_same(array(), pg_security_alert_new(array(), array($a), 0), 'nothing open: nothing new');
	pg_assert_same(array(), pg_security_alert_new(array($a => 100, $b => 200), array($a, $b), 0), 'all told: nothing new');
	pg_assert_same(array($c), pg_security_alert_new(array($a => 100, $b => 200, $c => 900), array($a, $b), 500), 'one new among told ones');

	// A told one that went away leaves the set (pg_security_alert_told_open());
	// open again, it is new.
	$told = pg_security_alert_told_open(array($a, $b), array($b => 200));
	pg_assert_same(array($b), $told, 'a told one gone leaves the set');
	pg_assert_same(array($a), pg_security_alert_new(array($a => 100, $b => 200), $told, 500), 'a told one gone and back is new');

	// First pass after the update: no row yet.
	pg_assert_same(array($c), pg_security_alert_new(array($a => 100, $b => 500, $c => 501), null, 500), 'found by the last alert or before counts as told');
	pg_assert_same(array($a, $b), pg_security_alert_new(array($a => 100, $b => 200), null, 0), 'with no earlier alert every open one is new');
	pg_assert_same(array($a), pg_security_alert_new(array($a => 100), array(), 500), 'an empty stored set is a row, not the first pass');

	// Only high and critical findings are in the open set and the told set:
	// a medium one that rose to high was never told.
	pg_assert_same(array($c), pg_security_alert_new(array($a => 100, $c => 50), array($a), 500), 'a severity that rose is new');
}

function test_security_alert_told_row()
{
	$a = str_repeat('a', 40);
	$b = str_repeat('b', 40);

	pg_assert_same(null, pg_security_alert_told_parse(''), 'no row');
	pg_assert_same(array(), pg_security_alert_told_parse('[]'), 'an empty set');
	pg_assert_same(array($a, $b), pg_security_alert_told_parse(pg_security_alert_told_value(array($a, $b, $a))));
	pg_assert_same(array($a), pg_security_alert_told_parse('["' . $a . '","bad",7]'), 'only fingerprints are read');
	pg_assert_same(array(), pg_security_alert_told_parse('{broken'), 'a broken row reads as an empty set');
	pg_assert_true(strlen(pg_security_alert_told_value(array_map(function ($i) { return sha1((string) $i); }, range(1, 5000)))) <= 65535, 'the row fits the column');
}

function test_security_alert_text_counts_the_new_ones()
{
	$one = pg_security_alert_text(array(4 => 0, 3 => 1), 1);
	pg_assert_true(strpos($one, 'Site Settings > Maintenance scan') !== false, 'the text names the Maintenance scan');
	pg_assert_true(strpos($one, 'Firewall') === false, 'not the old place');

	$some = pg_security_alert_text(array(4 => 2, 3 => 3), 1);
	pg_assert_true(strpos($some, '1') !== false && strpos($some, '5') !== false, 'the new ones and all open ones are counted');
}

function test_ops_alerts_security_finding_code()
{
	$codes = pg_ops_alert_codes();
	pg_assert_true(isset($codes['security_finding']));
	pg_assert_same('settings_maintenance_scan.php#pgset-scan', $codes['security_finding']['url']);
	pg_assert_same('pg_ops_alerts_check_security', pg_ops_alert_sources()['security']);
}

function test_security_scan_section_detail_of_a_server_settings_file_with_its_digest()
{
	pg_assert_same(lang('New since the first scan'), pg_security_section_detail('file_server_config', 'new sha1:' . str_repeat('a', 40)));
	pg_assert_same(lang('Changed since the first scan'), pg_security_section_detail('file_server_config', 'changed sha1:' . str_repeat('a', 40)));
	pg_assert_same(lang('New since the first scan'), pg_security_section_detail('file_server_config', 'new'), 'a row stored before the digest');
}
