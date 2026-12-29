<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the part of a link after "#" through a sign-in
 * (includes/sign_in_fragment.php): the sign-in page adds it to the return
 * address it was opened with, and the note of a refused page is still found.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/sign_in_fragment.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_mail_button.php');

// Runs the page's script over a made-up page: two hidden fields, a link and
// the passkey button.
function sign_in_fragment_test_run($search, $hash)
{
	$node = trim((string) @shell_exec('command -v node 2>/dev/null'));

	if ($node === '') {
		return null;
	}

	$program = 'const f=[{value:"/view.php?id=5"},{value:"/my-account"}];'
		. 'const at={"data-send-to":"/view.php?id=5"};'
		. 'const b={getAttribute:k=>at[k],setAttribute:(k,v)=>{at[k]=v;}};'
		. 'const a=[{href:"https://a.test/signin.php?provider=x&send_to=%2Fview.php%3Fid%3D5"},{href:"https://b.test/?send_to=%2Fview.php%3Fid%3D5"}];'
		. 'global.window={location:{hash:' . json_encode($hash) . ',search:' . json_encode($search) . ',origin:"https://a.test"},URLSearchParams};'
		. 'global.document={readyState:"complete",querySelectorAll:q=>q[0]==="i"?f:(q[0]==="["?[b]:a)};'
		. str_repeat(pg_sign_in_fragment_js(), 2)
		. 'console.log(JSON.stringify([f[0].value,f[1].value,at["data-send-to"],a[0].href,a[1].href]));';

	$file = (string) tempnam(sys_get_temp_dir(), 'pgf');
	file_put_contents($file, $program);
	$out = (string) shell_exec(escapeshellarg($node) . ' ' . escapeshellarg($file) . ' 2>&1');
	unlink($file);

	return json_decode($out, true) ?: $out;
}

function test_sign_in_fragment_is_added_to_the_address_asked_for()
{
	$got = sign_in_fragment_test_run('?send_to=%2Fview.php%3Fid%3D5', '#pgset-backup');

	if ($got === null) {
		return;
	}

	pg_assert_same(array(
		'/view.php?id=5#pgset-backup',
		'/my-account',
		'/view.php?id=5#pgset-backup',
		'https://a.test/signin.php?provider=x&send_to=%2Fview.php%3Fid%3D5%23pgset-backup',
		'https://b.test/?send_to=%2Fview.php%3Fid%3D5',
	), $got, 'only what holds the address asked for, once though the script stands twice');
}

function test_sign_in_fragment_leaves_the_rest_alone()
{
	$untouched = array('/view.php?id=5', '/my-account', '/view.php?id=5',
		'https://a.test/signin.php?provider=x&send_to=%2Fview.php%3Fid%3D5', 'https://b.test/?send_to=%2Fview.php%3Fid%3D5');

	foreach (array(array('?send_to=%2Fview.php%3Fid%3D5', ''), array('', '#top'), array('?send_to=%2Fview.php%3Fid%3D5%23one', '#two')) as $page) {
		$got = sign_in_fragment_test_run($page[0], $page[1]);

		if ($got !== null) {
			pg_assert_same($untouched, $got, implode(' ', $page));
		}
	}
}

// The session notes the page as the server saw it, without the "#...".
function test_sign_in_fragment_does_not_hide_the_refused_page()
{
	$kept = $_SESSION ?? null;
	$_SESSION = array('software' => array('sign_in_refused' => array('/blog/post' => array('folder' => 0))));

	pg_assert_same('/blog/post#c-7', pg_order_sign_in_return('/blog/post#c-7', '/my-account'), 'after a refused password');
	pg_assert_same('/my-account', $_SESSION['software']['sign_in_refused']['/blog/post']['else'], 'the widget\'s own next page');
	pg_assert_same('/blog/post#c-7', pg_sign_in_landing('/blog/post#c-7', 3), 'the landing keeps it');
	pg_assert_same(array(), $_SESSION['software']['sign_in_refused'], 'the note led its one sign-in');

	$_SESSION = $kept;
}

function test_sign_in_fragment_stands_on_every_sign_in_screen()
{
	foreach (array('get_login.php', 'get_registration_entrance.php', 'get_membership_entrance.php', 'get_forgot_password.php', 'includes/fn/widgets.php') as $file) {
		pg_assert_contains('pg_sign_in_fragment_script()', (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file), $file);
	}
}
