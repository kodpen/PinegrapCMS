<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * auth_tokens.kind: a row of another kind than a website session signs in no
 * browser, is no device and spares no address a ban, and goes with the
 * person's sessions when they are ended. The product's own functions run over
 * an in-memory copy of the table, with the column and without it (the files
 * arrive before the upgrade step has run); the screens' queries and the
 * 2026.11.0 step (11.0.352) are read in their source.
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

/**
 * @param string $column 'with' or 'without' the kind column
 * @return array|null null without pdo_sqlite
 */
function _session_row_kind_run($column)
{
	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		return null;
	}

	$lines = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/session_row_kind_run.php') . ' ' . $column . ' 2>&1', $lines);
	$answer = json_decode(implode("\n", $lines), true);
	pg_assert_true(is_array($answer), 'the run answers: ' . implode(' ', $lines));

	return is_array($answer) ? $answer : null;
}

function test_session_row_kind_with_the_column()
{
	$got = _session_row_kind_run('with');

	if ($got === null) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');
		return;
	}

	pg_assert_same(1, $got['web_cookie'], 'a website session signs its cookie in');
	pg_assert_same(false, $got['customer_cookie'], 'a row of another kind signs in no cookie');
	pg_assert_same(1, $got['customer_untouched'], 'and is left as it was');
	pg_assert_same('', $got['web_binding'], 'a session on a website row goes on');
	pg_assert_same('session token was revoked', $got['customer_binding'], 'a session on another kind of row ends');

	pg_assert_same(2, $got['devices'], 'only browsers count toward the device limit');
	pg_assert_same(array('a'), $got['evicted'], 'and the oldest browser makes room, no other row');

	pg_assert_same('', $got['password_change_leaves'], 'a password change and an account deletion end every kind');
	pg_assert_same(array(true, false), $got['pinned'], 'only a website session is locked');
	pg_assert_same('ef', $got['sign_out_everywhere_leaves'], 'sign out everywhere spares a locked browser and other people only');
	pg_assert_same('b', $got['mfa_change_leaves'], 'a two-step change keeps this browser alone');
	pg_assert_same('', $got['mfa_change_customer_cookie_leaves'], 'another kind of row is not kept as this browser');
	pg_assert_same('bd', $got['passkey_removed_leaves'], 'a removed passkey ends every kind, a locked browser stays');
	pg_assert_same('bd', $got['passkeys_forgotten_leaves'], 'all passkeys removed: the same');

	pg_assert_same(true, $got['staff_browser_address'], 'the address of a staff member\'s browser is spared');
	pg_assert_same(1, $got['staff_address_queries'], 'with one query');
	pg_assert_same(false, $got['staff_application_address'], 'the address of an application they shopped through is not');
}

function test_session_row_kind_before_the_upgrade_step()
{
	$got = _session_row_kind_run('without');

	if ($got === null) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');
		return;
	}

	pg_assert_same(1, $got['web_cookie'], 'the cookie signs in');
	pg_assert_same('', $got['web_binding'], 'the session goes on');
	pg_assert_same(2, $got['devices'], 'the devices are counted');
	pg_assert_same(array('a'), $got['evicted'], 'the oldest makes room');
	pg_assert_same('', $got['password_change_leaves'], 'a password change ends them');
	pg_assert_same('ef', $got['sign_out_everywhere_leaves'], 'a locked browser stays');
	pg_assert_same('b', $got['mfa_change_leaves'], 'this browser stays');
	pg_assert_same('bd', $got['passkey_removed_leaves'], 'the locked browser stays');
	pg_assert_same(true, $got['staff_browser_address'], 'the staff address is spared');
	pg_assert_same(2, $got['staff_address_queries'], 'asked again without the column');
}

// The queries that sit in a screen or in a function too wide to run here.
function test_session_row_kind_screens_ask_for_website_sessions()
{
	$web = 'pg_auth_token_web_sql(';
	$reads = array(
		'includes/fn/auth.php' => array(
			"AND expires_at > '\" . time() . \"'\" . pg_auth_token_web_sql() . \"\n                                AND (GREATEST(" => 'over the device limit, the rank',
			'&& pg_auth_token_row_is_web($auth_bind_row)' => 'the cookie of an open session',
		),
		'view_sessions.php' => array(
			"\$where = \"WHERE auth_tokens.expires_at > '\" . time() . \"'\" . pg_auth_token_web_sql('auth_tokens.');" => 'the Sessions screen',
			'WHERE expires_at > ?" . ' . $web => 'its count per account',
			"FROM auth_tokens WHERE expires_at > '\" . time() . \"'\" . " . $web => 'the devices with a live session',
		),
		'view_waf_log.php' => array('AND ip_address IN (" . $in_list . ")" . ' . $web => 'possible false positives'),
	);

	foreach ($reads as $file => $parts) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);

		foreach ($parts as $part => $what) {
			pg_assert_contains($part, $source, $what);
		}
	}

	// My Account and Edit User list a customer session too, by its
	// application's name and never as locked, so each can be ended there.
	foreach (array('includes/fn/auth.php' => '($r)', 'includes/fn/widgets_account.php' => '($d)', 'edit_user.php' => '($edit_user_session)') as $file => $row) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
		// My Account's two lists share pg_account_devices().
		$reads_kind = ($file === 'edit_user.php') ? '(pg_auth_tokens_have_kind() ? ", kind" : "")' : '= pg_account_devices($user_id, $current_selector);';
		pg_assert_contains($reads_kind, $source, $file . ' reads the kind');
		pg_assert_contains('pg_account_session_label' . $row, $source, $file . ' names it');
		pg_assert_contains('pg_auth_token_row_is_web' . $row, $source, $file . ' locks browsers only');
	}

	pg_assert_contains("'kind'       => pg_auth_tokens_have_kind(),", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/auth.php'), 'the shared list reads the kind once the column is there');
	pg_assert_contains('Shop A', pg_account_session_label(array('kind' => 'customer', 'user_agent' => 'Shop A')));
	pg_assert_same(pg_user_agent_label('Firefox/130'), pg_account_session_label(array('user_agent' => 'Firefox/130')), 'a row from before the step is a browser');

	// The blocked e-mail list ends whoever it finds: every kind of row counts.
	$settings = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/settings/security.save.php');
	pg_assert_contains("FROM auth_tokens\n            INNER JOIN user ON auth_tokens.user_id = user.user_id\n            WHERE user.user_role = 3\");", $settings, 'the blocked e-mail list');
	pg_assert_contains('. pg_auth_token_unpinned_sql()));', $settings, 'a two-step rule that covers more accounts');
}

function test_session_row_kind_schema_step()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/migrations/2026.11.0.php');
	pg_assert_true((bool) preg_match('/upgrade_2026_11_0_session_kind\(\);\s*\/\/ 11\.0\.352\n/', $source), 'called and labelled');

	$step = preg_match('/^function upgrade_2026_11_0_session_kind\(\) \{\n(.*?)\n\}\n/ms', $source, $match) ? $match[1] : '';
	pg_assert_contains("install_add_column('auth_tokens', 'kind', \"VARCHAR(16) CHARACTER SET ascii NOT NULL DEFAULT 'web'\")", $step, 'the column');
	pg_assert_contains("install_add_index('auth_tokens', 'idx_user_kind', \"INDEX idx_user_kind (user_id, kind)\")", $step, 'the index');

	$baseline = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/install/baseline.sql');
	$table = substr($baseline, (int) strpos($baseline, 'CREATE TABLE `auth_tokens`'), 1200);
	pg_assert_contains("`kind` varchar(16) CHARACTER SET ascii COLLATE ascii_general_ci NOT NULL DEFAULT 'web'", $table, 'a new site has the column');
	pg_assert_contains('KEY `idx_user_kind` (`user_id`,`kind`)', $table, 'and the index');
}
