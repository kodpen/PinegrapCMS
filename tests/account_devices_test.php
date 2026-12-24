<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The devices of My Account (the classic section and the designed widget)
 * are the sessions that still run (pg_account_devices(), includes/fn/auth.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

function _account_devices($user_id, $current)
{
	$db = new PDO('sqlite::memory:');
	$db->exec('CREATE TABLE auth_tokens (selector TEXT, user_id INT, user_agent TEXT, ip_address TEXT, created_at INT, last_used_at INT, expires_at INT)');

	$rows = array(
		array(str_repeat('a', 24), 5, 100, 900, 2000),
		array(str_repeat('b', 24), 5, 100, 950, 999),   // ended
		array(str_repeat('c', 24), 5, 100, 0, 2000),
		array(str_repeat('d', 24), 6, 100, 900, 2000),  // somebody else's
		array(str_repeat('e', 24), 6, 100, 900, 999),   // somebody else's, ended
	);

	foreach ($rows as $r) {
		$db->prepare("INSERT INTO auth_tokens VALUES (?, ?, '', '', ?, ?, ?)")->execute($r);
	}

	$result = $db->query(pg_account_devices_sql($user_id, $current, 1000));
	pg_assert_true($result !== false, 'runs');

	return $result ? array_map(function ($selector) { return $selector[0]; }, $result->fetchAll(PDO::FETCH_COLUMN)) : array();
}

function test_account_devices_leave_ended_sessions_out()
{
	pg_assert_same(array('a', 'c'), _account_devices(5, str_repeat('a', 24)), 'the ended phone is gone, the never used one last');
	pg_assert_same(array('a', 'c'), _account_devices(5, ''), 'no row of its own');
}

function test_account_devices_keep_this_browser()
{
	pg_assert_same(array('b', 'a', 'c'), _account_devices(5, str_repeat('b', 24)), 'this browser stands there whatever its time says');
	pg_assert_same(array('a', 'c'), _account_devices(5, str_repeat('e', 24)), 'an operator\'s own browser is not the member\'s');
	pg_assert_same(array('a', 'c'), _account_devices(5, "x' OR 1=1 -- "), 'a cookie that is no selector');
}

// A browser that keeps no cookie still finds itself by its session.
function test_account_current_selector()
{
	$kept = $_SESSION['software']['auth_selector'] ?? null;
	$_SESSION['software']['auth_selector'] = str_repeat('c', 24);

	pg_assert_same(str_repeat('a', 24), pg_account_current_selector(str_repeat('a', 24)), 'the cookie names it');
	pg_assert_same(str_repeat('c', 24), pg_account_current_selector(''), 'the session does');

	unset($_SESSION['software']['auth_selector']);
	pg_assert_same('', pg_account_current_selector(''), 'neither');

	if ($kept !== null) {
		$_SESSION['software']['auth_selector'] = $kept;
	}
}

function test_account_only_this_device()
{
	$own = str_repeat('a', 24);
	$other = str_repeat('c', 24);

	pg_assert_true(pg_account_only_this_device(array(array('selector' => $own)), $own), 'this browser alone');
	pg_assert_false(pg_account_only_this_device(array(array('selector' => $other)), $own), 'another device alone');
	pg_assert_false(pg_account_only_this_device(array(array('selector' => $own), array('selector' => $other)), $own), 'two');
	pg_assert_false(pg_account_only_this_device(array(), ''), 'none');
	pg_assert_false(pg_account_only_this_device(array(array('selector' => $own)), ''), 'a session without a row');
}

// Both lists read the one statement; the sentence stands in each.
function test_account_devices_serve_both_lists()
{
	$auth = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/auth.php');
	$widget = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets_account.php');
	$designer = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');

	pg_assert_contains('$devices = pg_account_devices($user_id, $current_selector);', $auth, 'the classic section');
	pg_assert_contains('$devices = pg_account_devices($user_id, $current_selector);', $widget, 'the widget');
	pg_assert_true(strpos($widget, 'FROM auth_tokens') === false, 'the widget has no statement of its own');
	pg_assert_contains("'only_this_device'    => pg_account_only_this_device(", $widget, 'the widget\'s flag');
	pg_assert_contains("['only_this_device',", $designer, 'offered as a condition');
	pg_assert_contains("eo_visible_if: 'only_this_device'", $designer, 'the new widget\'s sentence');
}
