<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests what the kiosk removes from the shared browser between two
 * customers (kiosk.php, includes/fn/kiosk.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (is_file(PG_FUNCTIONS_DIR . '/includes/fn/kiosk.php')) {
	require_once PG_FUNCTIONS_DIR . '/includes/fn/kiosk.php';
}

function test_kiosk_reset_clears_every_cookie_of_the_last_customer()
{
	$sent = 'PHPSESSID=s; pg_ws_guest=a; pg_language=de; pg_data=b; pg_lead=c; pg_wishlist=d; pg_kb_votes=1.2; pg_exp=e; pg_ret=1;'
		. ' software[affiliate_code]=x; software[tracking_code]=y; software[auth]=z:1; software[remember_me]=true; software[device_type]=mobile; lsid=u';

	pg_assert_same(
		array('pg_ws_guest', 'pg_language', 'pg_data', 'pg_lead', 'pg_wishlist', 'pg_kb_votes', 'pg_exp', 'pg_ret',
			'software[affiliate_code]', 'software[tracking_code]', 'software[auth]', 'software[remember_me]', 'software[device_type]', 'lsid'),
		pg_kiosk_cookies_to_clear($sent, 'PHPSESSID'),
		'every visitor cookie of the software'
	);
}

function test_kiosk_reset_keeps_the_consent_answer_and_foreign_cookies()
{
	pg_assert_same(array(), pg_kiosk_cookies_to_clear('pg_consent=1.a; pg_nc=1; pg_sess=s; cf_clearance=x; _ga=1; AWSALB=2', 'pg_sess'), 'consent, cache marker, session and foreign cookies stay');
	pg_assert_same(array(), pg_kiosk_cookies_to_clear('', 'PHPSESSID'), 'no cookie');
	pg_assert_same(array('pg_data'), pg_kiosk_cookies_to_clear("pg_data=a=b; pg_data=c; pg_a b=1;;=x", 'PHPSESSID'), 'named once; a name setcookie() refuses is skipped');
}

function test_kiosk_logout_clears_the_cookies_before_the_session_ends()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/kiosk.php');
	$logout = substr($source, (int) strpos($source, "case 'logout':"));
	$at = strpos($logout, 'pg_kiosk_cookies_clear();');

	pg_assert_true($at !== false, 'the kiosk logout clears the cookies');
	pg_assert_true(($at > (int) strpos($logout, '$kiosk_on')) && ($at < (int) strpos($logout, 'session_destroy();')), 'after the gate, before the session ends');
}

function test_kiosk_reset_page_empties_the_storage_before_it_goes_on()
{
	$page = pg_kiosk_reset_page('/pinegrap/kiosk.php?url=%2Fblog&dialog_message=a"</script><b>\'');
	$go = strpos($page, 'window.location.replace("/pinegrap/kiosk.php?url=%2Fblog');

	pg_assert_true($go !== false, 'goes on to the kiosk start');
	foreach (array('window.localStorage.clear()', 'window.sessionStorage.clear()') as $call) {
		pg_assert_true((strpos($page, $call) !== false) && (strpos($page, $call) < $go), $call . ' first');
	}
	pg_assert_same(1, substr_count($page, '</script>'), 'the address does not end the script');
	pg_assert_contains('content="0;url=/pinegrap/kiosk.php?url=%2Fblog&amp;dialog_message=a&quot;&lt;/script&gt;', $page, 'the way on without scripts is escaped');
}

function test_kiosk_logout_answers_with_the_reset_page()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/kiosk.php');
	$logout = substr($source, (int) strpos($source, "case 'logout':"));
	$header = strpos($logout, "header('Clear-Site-Data: \"cache\", \"storage\"');");

	pg_assert_true(($header !== false) && ($header > (int) strpos($logout, 'pg_session_end_clear_cache();')), 'the storage header replaces the cache one');
	pg_assert_contains('print pg_kiosk_reset_page($init_url);', $logout, 'the reset page is the answer');
}

function test_kiosk_page_keeps_its_session_and_restarts_when_it_is_gone()
{
	$script = pg_kiosk_keep_alive_script('/pinegrap/kiosk.php?action=keep_alive', '/pinegrap/kiosk.php?dialog_message=</script>', 1440);

	pg_assert_contains('fetch("/pinegrap/kiosk.php?action=keep_alive"', $script, 'asks the server');
	pg_assert_contains('}, 300000);', $script, 'every five minutes');
	pg_assert_contains('if (text === "restart") { window.location.replace("/pinegrap/kiosk.php?dialog_message=', $script, 'starts the kiosk again');
	pg_assert_same(false, strpos($script, '</script>'), 'the address does not end the script');
	pg_assert_contains('}, 40000);', pg_kiosk_keep_alive_script('a', 'b', 120), 'a third of a shorter session');
	pg_assert_contains('}, 10000);', pg_kiosk_keep_alive_script('a', 'b', 0), 'never a busy loop');

	$page = (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_page_content.php');
	pg_assert_contains(' pg_kiosk_keep_alive_script(', $page, 'printed on the kiosk page');
	$kiosk = (string) file_get_contents(PG_FUNCTIONS_DIR . '/kiosk.php');
	pg_assert_contains("print \$kiosk_on ? 'ok' : 'restart';", $kiosk, 'the answer');
}

function test_kiosk_start_url_names_only_the_settings_that_differ()
{
	$defaults = array('url' => '', 'inactivity_time' => 30, 'dialog_message' => 'Go on?');

	pg_assert_same('/pinegrap/kiosk.php', pg_kiosk_start_url('/pinegrap/kiosk.php', array('enabled' => true, 'inactivity_time' => '30', 'dialog_message' => 'Go on?'), $defaults), 'defaults');
	pg_assert_same('/pinegrap/kiosk.php', pg_kiosk_start_url('/pinegrap/kiosk.php', array('dialog_message' => ''), $defaults), 'a text the link did not set');
	pg_assert_same('/pinegrap/kiosk.php?url=%2Fblog&inactivity_time=90', pg_kiosk_start_url('/pinegrap/kiosk.php', array('url' => '/blog', 'activity' => true, 'inactivity_time' => '90', 'dialog_message' => 'Go on?'), $defaults), 'the others');
}

function test_kiosk_reset_is_not_held_up_by_an_unsaved_text_question()
{
	$script = pg_kiosk_leave_script();

	pg_assert_contains('window.addEventListener("beforeunload"', $script, 'listens before the page leaves');
	pg_assert_contains('if (leaving || document.getElementById("software_kiosk_dialog")) { event.stopImmediatePropagation(); }', $script, 'only for the reset');
	pg_assert_contains(' pg_kiosk_leave_script()', (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_page_content.php'), 'printed on the kiosk page');
}

// A visitor who picks another language read the warning in the language the
// kiosk was started in, over a countdown in their own.
function test_kiosk_words_follow_the_page_unless_the_link_set_them()
{
	$defaults = array('dialog_message' => 'Go on?', 'logout_button_label' => 'Exit');

	pg_assert_same('Go on?', pg_kiosk_text(array('dialog_message' => ''), 'dialog_message', $defaults), 'the default in the language of the page');
	pg_assert_same('Go on?', pg_kiosk_text(array(), 'dialog_message', $defaults), 'a session without the text');
	pg_assert_same('Still there?', pg_kiosk_text(array('dialog_message' => 'Still there?'), 'dialog_message', $defaults), 'the text of the link');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/kiosk.php');
	$page = (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_page_content.php');

	foreach (array('dialog_message', 'continue_button_label', 'logout_button_label') as $name) {
		pg_assert_contains("\$_SESSION['software']['kiosk']['" . $name . "'] = '';", $source, $name . ' is kept empty when the link sets none');
		pg_assert_contains("pg_kiosk_text(\$_SESSION['software']['kiosk'], '" . $name . "', \$kiosk_defaults)", $page, $name . ' is written by the page');
	}
}
