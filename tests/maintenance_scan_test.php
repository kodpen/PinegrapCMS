<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The maintenance scan's model (includes/fn/maintenance_scan.php): only what
 * a check found wrong is a problem line, a check and its tool are one line,
 * more than three findings of one kind are one line, the fix-kind map covers
 * every check, tool and finding kind, a role below a fix gets none, and the
 * state's defaults and a run cut short.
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

function maintenance_scan_test_check($key, $state, $extra = array())
{
	return $extra + array(
		'key'     => $key,
		'job'     => false,
		'state'   => $state,
		'icon'    => 'bi-circle',
		'color'   => 'fg-primary',
		'title'   => $key,
		'value'   => $state,
		'message' => $key . ' message',
		'href'    => '',
	);
}

function maintenance_scan_test_finding($id, $kind, $place, $state = 0, $severity = 3, $first_seen = 1000)
{
	return array(
		'id'         => $id,
		'kind'       => $kind,
		'place'      => $place,
		'severity'   => $severity,
		'state'      => $state,
		'detail'     => '',
		'note'       => '',
		'acted_at'   => 0,
		'first_seen' => $first_seen,
		'last_seen'  => $first_seen,
	);
}

function maintenance_scan_test_merge($checks, $offered = array(), $clean_up = array(), $findings = array())
{
	return pg_maintenance_scan_merge(
		pg_maintenance_scan_from_checks($checks),
		$offered,
		pg_maintenance_scan_clean_up_items($clean_up),
		pg_maintenance_scan_from_findings($findings),
		array(),
		5000
	);
}

/**
 * The titles handed to $makeIcon() in get_system_status_checks(): every
 * check key, read from the tokens as tests/system_status_lang_keys_test.php
 * reads its literals.
 *
 * @return string[]
 */
function maintenance_scan_test_check_keys()
{
	$tokens = array();

	foreach (token_get_all((string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/system_status.php')) as $token) {
		if (!is_array($token) || !in_array($token[0], array(T_WHITESPACE, T_COMMENT, T_DOC_COMMENT), true)) {
			$tokens[] = $token;
		}
	}

	$keys = array();
	$count = count($tokens);

	for ($i = 0; $i < $count - 1; $i++) {
		if (!is_array($tokens[$i]) || ($tokens[$i][0] !== T_VARIABLE) || ($tokens[$i][1] !== '$makeIcon') || ($tokens[$i + 1] !== '(')) {
			continue;
		}

		$depth = 0;
		$arg = 0;

		for ($j = $i + 2; $j < $count; $j++) {
			$token = $tokens[$j];

			if (in_array($token, array('(', '[', '{'), true)) {
				$depth++;
			} elseif (in_array($token, array(')', ']', '}'), true)) {
				if ($depth === 0) {
					break;
				}
				$depth--;
			} elseif (($token === ',') && ($depth === 0)) {
				$arg++;
				continue;
			}

			// Argument 3 is the title.
			if ($arg === 2) {
				pg_assert_true(is_array($token) && ($token[0] === T_CONSTANT_ENCAPSED_STRING), 'a check title is a literal (line ' . $tokens[$i][2] . ')');

				if (is_array($token) && ($token[0] === T_CONSTANT_ENCAPSED_STRING)) {
					$keys[stripcslashes(substr($token[1], 1, -1))] = true;
				}

				break;
			}
		}
	}

	return array_keys($keys);
}

function test_maintenance_scan_nothing_wrong_gives_no_line()
{
	$lines = maintenance_scan_test_merge(array(
		maintenance_scan_test_check('SSL Status', 'ok'),
		maintenance_scan_test_check('Web Server Rules', 'ok', array('job' => true)),
		maintenance_scan_test_check('Directory File Integrity', 'info'),
	), array('Web Server Rules' => false, 'purge_cache' => true, 'database_deep_check' => true));

	pg_assert_same(array(), $lines, 'no line');

	$counts = pg_maintenance_scan_counts($lines, 3, 0);
	pg_assert_same(0, $counts['lines'], 'count 0');
	pg_assert_same(3, $counts['clean'], 'three checks clean');
}

function test_maintenance_scan_healthy_check_gives_no_line()
{
	pg_assert_same(array(), pg_maintenance_scan_from_checks(array(maintenance_scan_test_check('PHP Version', 'ok'))), 'ok');
	pg_assert_same(array(), pg_maintenance_scan_from_checks(array(maintenance_scan_test_check('PHP Version', 'info'))), 'not applicable');
	pg_assert_same(1, count(pg_maintenance_scan_from_checks(array(maintenance_scan_test_check('PHP Version', 'warn')))), 'warn');
}

function test_maintenance_scan_tool_without_its_check_gives_no_line()
{
	// Every tool offered, the CA bundle line even amber in the tool list, and
	// no check wrong: nothing to list.
	$offered = array('database_deep_check' => true, 'purge_cache' => true, 'ca_bundle_update' => true, 'storage' => true, 'push' => true, 'clean_up' => true, 'Web Server Rules' => true);

	pg_assert_same(array(), maintenance_scan_test_merge(array(maintenance_scan_test_check('CA Certificate Bundle', 'ok')), $offered), 'no line from a tool');
}

function test_maintenance_scan_data_temp_alone_gives_no_line()
{
	pg_assert_same(array(), maintenance_scan_test_merge(array(), array(), array('data/temp', 'data/temp/system_status_cache.json')), 'data/temp is never a problem');

	$lines = maintenance_scan_test_merge(array(), array(), array('data/temp/x.json', 'pi.php', 'settings.php'));
	pg_assert_same(1, count($lines), 'retired files make one line');
	pg_assert_same('tool:clean_up', $lines[0]['id'], 'the Clean Up line');
	pg_assert_same('asks', $lines[0]['fix']['kind'], 'its delete asks');
	pg_assert_same(array('pi.php', 'settings.php'), $lines[0]['items'], 'its items, data/temp left out');
}

function test_maintenance_scan_php_error_log_alone_gives_no_line()
{
	// PHP writes error_log beside the script again at its next warning: it
	// is a log, not a retired release file.
	pg_assert_same(array(), maintenance_scan_test_merge(array(), array(), array('error_log', 'install/error_log', '../error_log')), 'an error_log is never a problem');

	$lines = maintenance_scan_test_merge(array(), array(), array('error_log', 'pi.php'));
	pg_assert_same(array('pi.php'), $lines[0]['items'], 'a retired file still makes the line, the log left out');
	pg_assert_contains('1', $lines[0]['title'], 'counted without the log');
}

function test_maintenance_scan_quarantined_or_ignored_finding_gives_no_line()
{
	$lines = maintenance_scan_test_merge(array(), array(), array(), array(
		maintenance_scan_test_finding(1, 'file_php_unknown', 'a.php', PG_SECURITY_STATE_QUARANTINED),
		maintenance_scan_test_finding(2, 'file_php_unknown', 'b.php', PG_SECURITY_STATE_IGNORED),
		maintenance_scan_test_finding(3, 'file_php_unknown', 'c.php', PG_SECURITY_STATE_GONE),
	));

	pg_assert_same(array(), $lines, 'no line');
}

function test_maintenance_scan_missing_rule_gives_one_safe_line()
{
	$lines = maintenance_scan_test_merge(
		array(maintenance_scan_test_check('Web Server Rules', 'fail', array('job' => true, 'value' => '2 missing'))),
		array('Web Server Rules' => true, 'database_deep_check' => true)
	);

	pg_assert_same(1, count($lines), 'one line: the check and its tool');
	pg_assert_same('check:Web Server Rules', $lines[0]['id'], 'stable id');
	pg_assert_same('check', $lines[0]['source'], 'source');
	pg_assert_same('high', $lines[0]['severity'], 'a failed check is high');
	pg_assert_same('safe', $lines[0]['fix']['kind'], 'safe');
	pg_assert_same('server_config_repair', $lines[0]['fix']['action'], 'the tool\'s fix');
	pg_assert_same(0, $lines[0]['fix']['role'], 'an administrator\'s');
	pg_assert_true($lines[0]['fix']['sentence'] !== '', 'says what it does');
	pg_assert_same(5000, $lines[0]['found_at'], 'first seen now');
}

function test_maintenance_scan_check_without_offered_tool_is_none()
{
	// The rules file cannot be read, so the tool offers nothing.
	$lines = maintenance_scan_test_merge(
		array(maintenance_scan_test_check('Web Server Rules', 'fail', array('job' => true))),
		array('Web Server Rules' => false)
	);

	pg_assert_same('none', $lines[0]['fix']['kind'], 'no fix without the tool');
}

function test_maintenance_scan_unknown_php_file_gives_one_asks_line()
{
	$lines = maintenance_scan_test_merge(array(), array(), array(), array(maintenance_scan_test_finding(9, 'file_php_unknown', 'uploads/x.php')));

	pg_assert_same(1, count($lines), 'one line');
	pg_assert_same('security:file_php_unknown:uploads/x.php', $lines[0]['id'], 'id of source, kind and place');
	pg_assert_same('asks', $lines[0]['fix']['kind'], 'asks');
	pg_assert_same('quarantine', $lines[0]['fix']['action'], 'quarantine');
	pg_assert_same(9, $lines[0]['finding'], 'the finding');
	pg_assert_same(1000, $lines[0]['found_at'], 'found when the scan first saw it');
}

function test_maintenance_scan_server_config_finding_is_ignore_only()
{
	$lines = maintenance_scan_test_merge(array(), array(), array(), array(maintenance_scan_test_finding(4, 'file_server_config', '.htaccess', 0, 2)));

	pg_assert_same('ignore', $lines[0]['fix']['action'], 'ignored, never moved');
	pg_assert_same('medium', $lines[0]['severity'], 'medium');

	$map = pg_maintenance_scan_fix_map();

	foreach ($map['security'] as $kind => $entry) {
		pg_assert_same(pg_security_quarantinable($kind), $entry['action'] === 'quarantine', $kind . ': quarantine as pg_security_quarantinable()');
	}
}

function test_maintenance_scan_proxy_warning_gives_none_line_with_where()
{
	$lines = maintenance_scan_test_merge(array(maintenance_scan_test_check('Unlisted Proxy', 'warn', array('job' => true, 'href' => 'settings_firewall.php#pgset-proxies'))));

	pg_assert_same(1, count($lines), 'one line');
	pg_assert_same('warning', $lines[0]['severity'], 'a warning');
	pg_assert_same('none', $lines[0]['fix']['kind'], 'none');
	pg_assert_same('', $lines[0]['fix']['action'], 'no action');
	pg_assert_same('settings_firewall.php#pgset-proxies', $lines[0]['where']['href'], 'names where it is settled');
	pg_assert_true($lines[0]['where']['text'] !== '', 'says so');
}

function test_maintenance_scan_role_below_gets_no_fix()
{
	$lines = maintenance_scan_test_merge(
		array(
			maintenance_scan_test_check('Web Server Rules', 'fail', array('job' => true)),
			maintenance_scan_test_check('Database Health', 'fail'),
		),
		array('Web Server Rules' => true, 'database_deep_check' => true),
		array(),
		array(maintenance_scan_test_finding(9, 'file_php_unknown', 'x.php'))
	);

	$manager = pg_maintenance_scan_for_role($lines, 2);
	$by_id = array();

	foreach ($manager as $line) {
		$by_id[$line['id']] = $line;
	}

	pg_assert_same('none', $by_id['check:Web Server Rules']['fix']['kind'], 'rules: an administrator\'s');
	pg_assert_same('', $by_id['check:Web Server Rules']['fix']['action'], 'no action left');
	pg_assert_same(lang('An administrator can fix this.'), $by_id['check:Web Server Rules']['where']['text'], 'who can');
	pg_assert_same('safe', $by_id['check:Database Health']['fix']['kind'], 'table scan: a manager\'s');
	pg_assert_same('asks', $by_id['security:file_php_unknown:x.php']['fix']['kind'], 'a finding: a manager\'s');

	$user = pg_maintenance_scan_for_role($lines, 3);

	foreach ($user as $line) {
		pg_assert_same('none', $line['fix']['kind'], $line['id'] . ': none for a basic user');
	}

	foreach ($user as $line) {
		if ($line['source'] === 'security') {
			pg_assert_same(lang('A manager can fix this.'), $line['where']['text'], 'a finding: a manager can');
		}
	}

	$admin = pg_maintenance_scan_for_role($lines, 0);
	pg_assert_same($lines, $admin, 'an administrator keeps every fix');
}

function test_maintenance_scan_seven_findings_of_one_kind_are_one_line()
{
	$findings = array();

	for ($i = 1; $i <= 7; $i++) {
		$findings[] = maintenance_scan_test_finding($i, 'account_new_designer', 'user:' . $i, 0, 3, 1000 + $i);
	}

	$lines = maintenance_scan_test_merge(array(), array(), array(), $findings);

	pg_assert_same(1, count($lines), 'one line');
	pg_assert_same('security:account_new_designer', $lines[0]['id'], 'the kind\'s id');
	pg_assert_same(7, $lines[0]['count'], 'with the count');
	pg_assert_same(7, count($lines[0]['items']), 'opened to the single findings');
	pg_assert_same(1001, $lines[0]['found_at'], 'the oldest');
	pg_assert_same(1, pg_maintenance_scan_counts($lines, 0, 0)['lines'], 'count 1');

	$three = maintenance_scan_test_merge(array(), array(), array(), array_slice($findings, 0, 3));
	pg_assert_same(3, count($three), 'three stay single lines');
}

function test_maintenance_scan_sorts_worst_first_then_oldest()
{
	$lines = maintenance_scan_test_merge(
		array(maintenance_scan_test_check('PHP Version', 'warn')),
		array(),
		array(),
		array(
			maintenance_scan_test_finding(1, 'file_php_retired', 'old.php', 0, 2, 900),
			maintenance_scan_test_finding(2, 'file_shell_mark', 'b.php', 0, 4, 1200),
			maintenance_scan_test_finding(3, 'file_shell_mark', 'a.php', 0, 4, 1100),
		)
	);

	$ids = array();

	foreach ($lines as $line) {
		$ids[] = $line['id'];
	}

	pg_assert_same(array('security:file_shell_mark:a.php', 'security:file_shell_mark:b.php', 'security:file_php_retired:old.php', 'check:PHP Version'), $ids, 'order');
}

function test_maintenance_scan_counts_by_severity()
{
	$lines = maintenance_scan_test_merge(
		array(maintenance_scan_test_check('PHP Version', 'warn'), maintenance_scan_test_check('SSL Status', 'fail')),
		array(),
		array(),
		array(maintenance_scan_test_finding(1, 'file_shell_mark', 'a.php', 0, 4), maintenance_scan_test_finding(2, 'php_display_errors', 'setting:display_errors', 0, 1))
	);
	$counts = pg_maintenance_scan_counts($lines, 26, 2);

	pg_assert_same(4, $counts['lines'], 'lines');
	pg_assert_same(1, $counts['critical'], 'critical');
	pg_assert_same(1, $counts['high'], 'high');
	pg_assert_same(0, $counts['medium'], 'medium');
	pg_assert_same(2, $counts['warning'], 'a low finding counts as a warning');
	pg_assert_same(26, $counts['checks'], 'checks read');
	pg_assert_same(24, $counts['clean'], 'checks clean');
}

function test_maintenance_scan_map_covers_every_check_tool_and_kind()
{
	$map = pg_maintenance_scan_fix_map();
	$keys = maintenance_scan_test_check_keys();

	pg_assert_true(count($keys) > 30, 'the check keys are found');

	foreach ($keys as $key) {
		pg_assert_true(isset($map['check'][$key]), 'check "' . $key . '" has an entry');
	}

	$tools = pg_maintenance_tools_list(array(
		'checks'         => array(
			maintenance_scan_test_check('Web Server Rules', 'fail', array('job' => true)),
			maintenance_scan_test_check('Last Backup', 'warn', array('job' => true, 'href' => 'backups.php')),
		),
		'server_rules'   => array('todo' => 1, 'valid' => true),
		'ca_bundle'      => array('exists' => true, 'stamp' => 1700000000, 'mode' => '', 'reason' => '', 'configured' => '', 'count' => 140, 'source' => 'https://curl.se/ca/cacert.pem'),
		'ca_bundle_date' => '14.11.2023',
		'storage'        => array('database' => 1048576, 'files' => 1, 'images' => 0, 'backups' => 2048, 'total' => 1050625),
		'image_formats'  => array(),
		'software_dir'   => 'pinegrap',
		'clean_up_href'  => '/pinegrap/settings_maintenance_scan.php#pgset-tools',
	), 0);
	$tool_keys = array();

	foreach ($tools as $line) {
		$tool_keys[] = $line['key'];
	}

	foreach (array('database_deep_check', 'purge_cache', 'ca_bundle_update', 'storage', 'clean_up', 'push') as $key) {
		pg_assert_true(in_array($key, $tool_keys, true), 'the tool list carries ' . $key);
	}

	foreach ($tools as $line) {
		pg_assert_true(isset($map['tool'][$line['key']]) || isset($map['check'][$line['key']]), 'tool "' . $line['key'] . '" has an entry');
	}

	foreach (array_merge(array_keys(pg_security_file_kinds()), array_keys(pg_security_content_kinds()), pg_security_accounts_kinds()) as $kind) {
		pg_assert_true(isset($map['security'][$kind]), 'finding kind "' . $kind . '" has an entry');
	}

	foreach (array('check', 'tool', 'security') as $source) {
		foreach ($map[$source] as $key => $entry) {
			pg_assert_true(in_array($entry['kind'], array('safe', 'asks', 'none', ''), true), $source . ' ' . $key . ': a known kind');
			pg_assert_true(($entry['kind'] === 'safe' || $entry['kind'] === 'asks') === ($entry['action'] !== ''), $source . ' ' . $key . ': an action exactly when it fixes');
			pg_assert_true(($entry['action'] === '') || (pg_maintenance_scan_fix_sentence($entry['action']) !== ''), $source . ' ' . $key . ': its sentence');
		}
	}
}

function test_maintenance_scan_map_roles()
{
	$map = pg_maintenance_scan_fix_map();

	pg_assert_same(0, $map['check']['Web Server Rules']['role'], 'rules: administrator');
	pg_assert_same(0, $map['check']['Write Permissions']['role'], 'permissions: administrator');
	pg_assert_same(0, $map['check']['CA Certificate Bundle']['role'], 'CA bundle: administrator');
	pg_assert_same(2, $map['check']['Database Health']['role'], 'table scan: manager');
	pg_assert_same(2, $map['tool']['clean_up']['role'], 'Clean Up: manager');
	pg_assert_same('turn_off', $map['security']['system_info_public']['action'], 'System Info is turned off');

	foreach ($map['security'] as $kind => $entry) {
		pg_assert_same(2, $entry['role'], $kind . ': manager and above');
		pg_assert_same('asks', $entry['kind'], $kind . ': asks');
	}
}

function test_maintenance_scan_state_defaults()
{
	$state = pg_maintenance_scan_state(null);

	pg_assert_same('daily', $state['schedule'], 'daily by default');
	pg_assert_same(0, $state['started'], 'not started');
	pg_assert_same('', $state['phase'], 'no phase');
	pg_assert_same(0, $state['finished'], 'never finished');
	pg_assert_same(0, $state['counts']['lines'], 'no line');
	pg_assert_same(array(), $state['lines'], 'no lines');
	pg_assert_same(array(), $state['found_at'], 'no sighting');

	$bad = pg_maintenance_scan_state(array('schedule' => 'hourly', 'phase' => 'x', 'started' => -4, 'lines' => 'no'));
	pg_assert_same('daily', $bad['schedule'], 'an unknown schedule');
	pg_assert_same('', $bad['phase'], 'an unknown phase');
	pg_assert_same(0, $bad['started'], 'a negative time');
	pg_assert_same(array(), $bad['lines'], 'lines that are no list');
}

function test_maintenance_scan_run_cut_short_keeps_its_phase()
{
	$stored = pg_maintenance_scan_state(json_decode(json_encode(array('started' => 4000, 'phase' => 'security', 'work' => array('checks_read' => 26))), true));
	$state = pg_maintenance_scan_begin($stored, 5000);

	pg_assert_same('security', $state['phase'], 'goes on at its phase');
	pg_assert_same(4000, $state['started'], 'the same run');
	pg_assert_same(26, $state['work']['checks_read'], 'with its work');

	$idle = pg_maintenance_scan_begin(pg_maintenance_scan_state(array('finished' => 3000)), 5000);
	pg_assert_same('checks', $idle['phase'], 'an idle scan starts at the checks');
	pg_assert_same(5000, $idle['started'], 'now');
}

function test_maintenance_scan_found_at_kept_and_dropped()
{
	$lines = maintenance_scan_test_merge(array(maintenance_scan_test_check('PHP Version', 'warn')));
	$found = pg_maintenance_scan_found_at($lines, array('check:PHP Version' => 1200, 'check:SSL Status' => 1100), 5000);

	pg_assert_same(array('check:PHP Version' => 1200), $found, 'kept from before; one not seen again dropped');

	$kept = pg_maintenance_scan_merge(pg_maintenance_scan_from_checks(array(maintenance_scan_test_check('PHP Version', 'warn'))), array(), array(), array(), $found, 6000);
	pg_assert_same(1200, $kept[0]['found_at'], 'the merge reads it');
}
