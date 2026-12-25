<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Site Settings > Accounts and sign-in: the rows an administrator changes,
 * judged on the server at the save; a posted value from anybody else is left
 * out and the rest of the pane is saved. Every door that writes one of their
 * values is held to it. Also Deleting many at once: the row's two switches, its line, the texts that name the
 * place, the old place's line and the old anchors.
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

if (!defined('PG_SETTINGS_ENTRY')) {
	define('PG_SETTINGS_ENTRY', true);
}

if (!defined('PG_SETTINGS_MENU')) {
	define('PG_SETTINGS_MENU', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/settings/registry.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/security_settings_fold.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistants_fold.php');

function settings_deletion_gates_test_source($file)
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
}

// What the save writes for one case, null when PHP cannot be started again.
function settings_deletion_gates_test_save($case)
{
	if (!function_exists('shell_exec')) {
		return null;
	}

	$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/security_save_run.php') . ' ' . escapeshellarg(json_encode($case)) . ' 2>&1');
	$at = strpos($output, '@@RESULT@@');

	pg_assert_true($at !== false, 'the save ran: ' . substr($output, 0, 400));

	return ($at === false) ? null : json_decode(substr($output, $at + 10), true);
}

function test_settings_deletion_gates_save_is_an_administrators()
{
	$on = array('mass_deletion_card' => '1', 'mass_deletion' => '1', 'ws_bulk_card' => '1', 'ws_bulk_delete' => '1', 'member_id_label' => 'M');
	$off = array('mass_deletion_card' => '1', 'ws_bulk_card' => '1', 'member_id_label' => 'M');
	$site = array('workspace' => true, 'ready' => true);

	$saved = settings_deletion_gates_test_save($site + array('role' => '0', 'post' => $on, 'stored' => false));

	if ($saved === null) {
		return;
	}

	pg_assert_contains("mass_deletion = '1'", $saved['queries'][0], 'an administrator turns the first on');
	pg_assert_same(array(true), $saved['bulk'], 'and the second');

	$saved = settings_deletion_gates_test_save($site + array('role' => 0, 'post' => $off, 'stored' => true));
	pg_assert_contains("mass_deletion = '0'", $saved['queries'][0], 'an administrator turns the first off');
	pg_assert_same(array(false), $saved['bulk'], 'and the second');

	// Anybody else: neither value is taken, on or off, and the rest is saved.
	foreach (array('a designer' => 1, 'a manager' => '2', 'a user' => 3, 'no role' => null) as $who => $role) {
		foreach (array('on' => $on, 'off' => $off, 'not posted' => array('member_id_label' => 'M')) as $what => $post) {
			$saved = settings_deletion_gates_test_save($site + array('role' => $role, 'post' => $post, 'stored' => ($what !== 'on')));

			pg_assert_false(strpos(implode(' ', $saved['queries']), 'mass_deletion') !== false, $who . ', ' . $what . ': the first stays');
			pg_assert_same(array(), $saved['bulk'], $who . ', ' . $what . ': the second stays');
			pg_assert_contains("member_id_label = 'M'", $saved['queries'][0], $who . ', ' . $what . ': the rest of the pane is saved');
			pg_assert_same(array(), $saved['errors'], $who . ', ' . $what . ': nothing is refused');
		}
	}
}

function test_settings_deletion_gates_save_reads_the_markers()
{
	$site = array('role' => 0, 'workspace' => true, 'ready' => true);
	$saved = settings_deletion_gates_test_save($site + array('post' => array('member_id_label' => 'M'), 'stored' => true));

	if ($saved === null) {
		return;
	}

	pg_assert_false(strpos($saved['queries'][0], 'mass_deletion') !== false, 'a form without the row does not turn the first off');
	pg_assert_same(array(), $saved['bulk'], 'nor the second');

	$both = array('mass_deletion_card' => '1', 'ws_bulk_card' => '1', 'ws_bulk_delete' => '1');
	pg_assert_same(array(), settings_deletion_gates_test_save($site + array('post' => $both, 'stored' => true))['bulk'], 'the second is written only when it differs');
	pg_assert_same(array(), settings_deletion_gates_test_save(array('workspace' => false, 'post' => $both, 'stored' => false) + $site)['bulk'], 'not with the Workspace off');
	pg_assert_same(array(), settings_deletion_gates_test_save(array('ready' => false, 'post' => $both, 'stored' => false) + $site)['bulk'], 'not before the database upgrade');
}

// One row a line of the table: what is posted for it, and what an
// administrator's save writes then.
function settings_deletion_gates_test_rows()
{
	return array(
		'session'    => array(array('strong_password' => '1', 'password_hint' => '1', 'remember_me' => '1', 'forgot_password_link' => '1'), array("strong_password = '1'", "password_hint = '1'", "remember_me = '1'", "forgot_password_link = '1'")),
		'throttle'   => array(array('login_throttle' => '1', 'login_throttle_attempts' => '900', 'login_throttle_minutes' => '7', 'login_throttle_lockout' => '8', 'login_throttle_captcha_after' => '9'), array("login_throttle = '1'", 'login_throttle_attempts = 900', 'login_throttle_minutes = 7', 'login_throttle_lockout = 8', 'login_throttle_captcha_after = 9')),
		'mfa'        => array(array('mfa_required_role' => '99', 'passkey_signin' => '1'), array('mfa_required_role = 99', 'passkey_signin = 1')),
		'device'     => array(array('remember_me_device_limit_enabled' => '1', 'remember_me_device_limit' => '3', 'remember_me_device_limit_strict' => '1'), array("remember_me_device_limit_enabled = '1'", "remember_me_device_limit = '3'", "remember_me_device_limit_strict = '1'")),
		'signin'     => array(array('oauth_google_enabled' => '1', 'signin_microsoft' => '1', 'signin_apple' => '1'), array("oauth_google_enabled = '1'", "signin_providers = 'microsoft,apple'")),
		'audit'      => array(array('audit_log_retention_years' => '5'), array("audit_log_retention_years = '5'")),
		'deletion'   => array(array('mass_deletion_card' => '1', 'mass_deletion' => '1', 'ws_bulk_card' => '1', 'ws_bulk_delete' => '1'), array("mass_deletion = '1'")),
		'encryption' => array(array('ecommerce_reset_encryption_key' => '1', 'ecommerce_reset_encryption_key_confirm' => '1'), array()),
	);
}

function settings_deletion_gates_test_other_rows()
{
	return array('captcha' => '1', 'form_limit_ip_hour' => '11', 'form_limit_recipient_day' => '12', 'form_limit_domain_hour' => '13', 'registration_email_address' => 'a@example.test', 'member_id_label' => 'M');
}

function test_settings_security_rows_are_an_administrators_at_the_save()
{
	$site = array('workspace' => true, 'ready' => true, 'stored' => false, 'upgraded' => true);
	$others = settings_deletion_gates_test_other_rows();
	$rows = settings_deletion_gates_test_rows();
	$kept = array("captcha = '1'", 'form_limit_ip_hour = 11', "registration_email_address = 'a@example.test'", "member_id_label = 'M'");
	$columns = '/\b(strong_password|password_hint|remember_me\w*|forgot_password_link|login_throttle\w*|mfa_required_role|passkey_signin|oauth_google_enabled|signin_providers|audit_log_retention_years|mass_deletion|ws_ai_bulk_delete)\b/';
	$full = array('login_throttle_attempts' => '5', 'login_throttle_minutes' => '5', 'login_throttle_lockout' => '5', 'login_throttle_captcha_after' => '5', 'remember_me_device_limit' => '5');

	foreach ($rows as $row => $parts) {
		$saved = settings_deletion_gates_test_save($site + array('role' => '0', 'post' => $parts[0] + $full + $others));

		if ($saved === null) {
			return;
		}

		$written = implode(' ', $saved['queries']);

		foreach (array_merge($parts[1], $kept) as $value) {
			pg_assert_contains($value, $written, 'an administrator saves ' . $row);
		}

		pg_assert_same($row === 'encryption', $saved['key'], $row . ': the key is asked for by its own row alone');
		pg_assert_same(array(), $saved['logged'], $row . ': nothing is logged for an administrator');

		// By hand, a value of the row and one no range check would take.
		foreach (array('a designer' => '1', 'a manager' => 2) as $who => $role) {
			foreach (array($parts[0], array_fill_keys(array_keys($parts[0]), '99999999')) as $post) {
				$saved = settings_deletion_gates_test_save($site + array('role' => $role, 'post' => $post + $others));
				$written = implode(' ', $saved['queries']);

				pg_assert_same(0, preg_match($columns, $written), $who . ', ' . $row . ': the stored values stay');
				pg_assert_same(array(), $saved['bulk'], $who . ', ' . $row . ': the assistants\' switch stays');
				pg_assert_false($saved['key'], $who . ', ' . $row . ': the key stays');
				pg_assert_same(array(), $saved['errors'], $who . ', ' . $row . ': nothing is refused');
				pg_assert_same(1, count($saved['logged']), $who . ', ' . $row . ': the site log says so once');

				foreach ($kept as $value) {
					pg_assert_contains($value, $written, $who . ', ' . $row . ': the other rows are saved');
				}
			}
		}
	}

	// As the screen posts it for a manager: the other rows alone.
	$saved = settings_deletion_gates_test_save($site + array('role' => 2, 'post' => $others));
	pg_assert_same(0, preg_match($columns, implode(' ', $saved['queries'])), 'an honest save leaves every value');
	pg_assert_same(array(array(), array(), false), array($saved['errors'], $saved['logged'], $saved['key']), 'and is neither refused nor logged');

	// Their own rows are still checked.
	$saved = settings_deletion_gates_test_save($site + array('role' => 2, 'post' => array('form_limit_ip_hour' => '99999999') + $others));
	pg_assert_true(isset($saved['errors']['form_limit_ip_hour']), 'a manager\'s own number is checked');
}

function test_settings_security_rows_are_drawn_locked()
{
	pg_assert_same(array(true, true, false, false, false, false), array_map('pg_security_admin_may', array(array('role' => '0'), array('role' => 0), array('role' => 1), array('role' => '2'), array('role' => ''), array())), 'role 0 alone');
	pg_assert_same(array_keys(settings_deletion_gates_test_rows()), array_keys(pg_security_admin_fields()), 'the table holds every row of the rule');
	pg_assert_same(array('captcha', 'membership'), array_values(array_diff(pg_security_fold_order(), array_keys(pg_security_admin_fields()))), 'the two rows of everybody who may open the category');

	foreach (settings_deletion_gates_test_rows() as $row => $parts) {
		pg_assert_same(array_keys($parts[0]), pg_security_admin_fields()[$row], $row . ': its fields');
	}

	$pane = settings_deletion_gates_test_source('includes/settings/security.php');
	pg_assert_contains("'fieldset class=\"card-body\" disabled=\"disabled\"'", $pane, 'a locked row is a disabled fieldset');
	pg_assert_contains("lang('Only an administrator can change this.')", $pane, 'a line says who changes it');

	foreach (array_keys(pg_security_admin_fields()) as $row) {
		pg_assert_contains("\$security_card('pgset-" . $row . "'", $pane, $row . ': its card carries the row\'s key');
	}

	// A control added to a row has to be named in the rule as well.
	$from = strpos($pane, '// ── Forms and spam ──');
	$others = substr($pane, (int) $from, (int) strpos($pane, '// ── Audit trail ──') - (int) $from);
	$admin = str_replace($others, '', substr($pane, (int) strpos($pane, '// ── Passwords and sessions ──')));
	preg_match_all('/(?:\$security_switch\(\'\w+\', |\$security_number\(|\$signin_connect_row\(| name=")\'?(\w+)/', $admin, $names);
	$fields = call_user_func_array('array_merge', array_values(pg_security_admin_fields()));
	pg_assert_true(count($names[1]) >= 20, 'the names were read');
	pg_assert_same(array(), array_values(array_diff($names[1], $fields)), 'every drawn control is named in the rule');
}

// The save module is the only door: the proposal kind of site settings has no
// such field, and nothing else writes one of the columns.
function test_settings_security_rows_have_one_door()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/settings_fields.php');

	$fields = call_user_func_array('array_merge', array_values(pg_security_admin_fields()));
	$columns = array_merge($fields, array('signin_providers', 'ws_ai_bulk_delete'));

	foreach (pg_settings_field_catalogue() as $name => $field) {
		pg_assert_false(in_array($name, $columns, true) || in_array($field['key'], $columns, true) || ($field['pane'] === 'security'), 'an assistant cannot propose ' . $name);
	}

	$writers = array();

	foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR, FilesystemIterator::SKIP_DOTS)) as $file) {
		$path = str_replace('\\', '/', substr((string) $file, strlen(PG_FUNCTIONS_DIR) + 1));

		if ((substr($path, -4) !== '.php') || preg_match('~^(?:data|install|includes/(?:local|migrations|install))/~', $path)) {
			continue;
		}

		if (preg_match('/\b(?:' . implode('|', $columns) . ')`?\s*=\s*(?:\'"|" \.|\?|[0-9]+\s*[,"])/', (string) file_get_contents((string) $file))
			|| preg_match('/\bws_bulk_settings_save\(\$(?!allowed)/', (string) file_get_contents((string) $file))) {
			$writers[] = $path;
		}
	}

	sort($writers);
	pg_assert_same(array('includes/settings/security.save.php', 'includes/workspace/bulk.php'), $writers, 'the pane\'s save, and the function it calls for the assistants\' switch');
}

function test_settings_deletion_gates_row_line()
{
	$one = pg_security_fold_deletion(false);
	pg_assert_same('Only selected items in lists', $one['line'], 'off, no Workspace');
	pg_assert_same(array(lang('Off'), 'pg-tone-gray'), $one['pill'], 'one switch has its pill');

	$two = pg_security_fold_deletion(true, false);
	pg_assert_same('Everything a filter matches can be deleted · no bulk deletes by assistants', $two['line'], 'each switch says its own state');
	pg_assert_same(null, $two['pill'], 'one pill does not stand for two switches');
	pg_assert_contains('assistants may propose bulk deletes', pg_security_fold_deletion(false, true)['line'], 'the second on');
}

function test_settings_deletion_gates_row_is_drawn_for_its_reader()
{
	$pane = settings_deletion_gates_test_source('includes/settings/security.php');
	$from = strpos($pane, '// ── Deleting many at once ──');
	$row = substr($pane, (int) $from, (int) strpos($pane, '// ── Encryption key ──') - (int) $from);

	pg_assert_contains('<input type="hidden" name="mass_deletion_card" value="1">', $row, 'the first marker');
	pg_assert_contains('<input type="hidden" name="ws_bulk_card" value="1">', $row, 'the second marker keeps its name');
	pg_assert_contains('pg_security_deletion_assistants_ready()', $row, 'the second only where the Workspace is ready');
}

// What the switch does not do is said too: ticked rows are still deleted
// together, administrators keep the three logs, the Site Log's delete goes.
function test_settings_deletion_gates_help_follows_the_readers()
{
	$pane = settings_deletion_gates_test_source('includes/settings/security.php');

	pg_assert_contains("lang('On, Contacts and Submitted Forms can delete everything their filters match, and whoever opens the Site Log, the Performance Log, the Firewall Log or the 404 Log can clear it.')", $pane, 'on');
	pg_assert_contains("lang('Off, the rows ticked in a list can still be deleted together, administrators can still clear the last three logs, and nobody can clear the Site Log.')", $pane, 'off');
	pg_assert_true(pg_log_clear_allowed(false, 0), 'administrators clear the three logs with the switch off');
	pg_assert_contains("isset(\$_POST['delete_all_site_logs']) && (MASS_DELETION === true)", settings_deletion_gates_test_source('view_log.php'), 'the Site Log asks for the switch alone');

	foreach (array('view_performance_log.php', 'view_waf_log.php', 'view_not_found_log.php') as $screen) {
		pg_assert_contains('pg_log_clear_allowed(MASS_DELETION', settings_deletion_gates_test_source($screen), $screen);
	}
}

function test_settings_deletion_gates_old_place_leads_here()
{
	$anchors = pg_settings_legacy_anchors();

	foreach (array('ws-bulk', 'pgset-ws-bulk', 'mass_deletion') as $anchor) {
		pg_assert_same(array('security', 'pgset-deletion'), $anchors[$anchor] ?? null, $anchor);
	}

	pg_assert_contains('href="#settings/security/pgset-deletion"', ws_assistants_fold_bulk_line(true), 'the old place links here');
	pg_assert_false(strpos(ws_assistants_fold_bulk_line(false), '<a ') !== false, 'no link for a reader who may not open it');
	pg_assert_contains('ws_assistants_fold_bulk_line(', settings_deletion_gates_test_source('includes/settings/workspace_assistants.php'), 'one line stays there');
	pg_assert_false(strpos(settings_deletion_gates_test_source('includes/settings/workspace_assistants.save.php'), 'ws_bulk') !== false, 'and its save writes the switch no more');

	foreach (array('includes/workspace/bulk.php' => 3, 'includes/workspace/api_proposals.php' => 1) as $file => $times) {
		$source = settings_deletion_gates_test_source($file);
		pg_assert_same($times, substr_count($source, 'Site Settings › Accounts and sign-in › Deleting many at once'), $file . ' names the place');
		pg_assert_false(strpos($source, '› Bulk changes') !== false, $file . ' names the old place no more');
	}

	// "#settings/<old category>/<moved card>" opens the category it is in now.
	$js = settings_deletion_gates_test_source('assets/js/backend.src.js');
	$open = substr($js, (int) strpos($js, "    function open(key, section) {\n\n        if (!ready())"), 1800);
	pg_assert_contains("if (gone && (gone[0] !== String(key || '')) && known(gone[0])) {", $open, 'a moved card is followed');
}
