<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the pages a visitor is sent on to by a stored page id: the start
 * page of an account and the page after "add to cart". A page that was
 * deleted or lies in the Recycle Bin has no name to link to
 * (pg_live_page_name()), and the shopper goes to the cart instead
 * (pg_cart_next_page_path()). A start page is also passed over while its
 * person cannot open it (pg_user_start_page_name()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/clock_turn.php');

// Runs $body in a PHP process of its own on a fake database: pages 5 and 6
// are live, page 8 lies in the Recycle Bin under its parked name, 77 is gone. $urls are
// the site's pages by type. Answers the JSON $body prints.
function live_page_name_run($urls, $body)
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pglivepg');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, '<?php' . "\n"
		. 'define("PG_FUNCTIONS_DIR", ' . var_export(PG_FUNCTIONS_DIR, true) . ');' . "\n"
		. 'require_once(PG_FUNCTIONS_DIR . "/../tests/helpers/contact_since_none.php");' . "\n"
		. 'define("PATH", "/");' . "\n"
		. '$GLOBALS["urls"] = ' . var_export($urls, true) . ';' . "\n"
		. <<<'PHP'
function get_page_name($page_id)
{
	$pages = array(5 => 'thank you', 6 => 'blog', 8 => 'pgbin_8_offers');
	return $pages[(int) $page_id] ?? null;
}
function pg_recycle_page_binned($page_id) { return (int) $page_id === 8; }
function encode_url_path($path) { return str_replace(' ', '%20', $path); }
function get_page_type_url($type) { return $GLOBALS['urls'][$type] ?? false; }
require PG_FUNCTIONS_DIR . '/includes/fn/checkout_next_page.php';

PHP
		. $body);

	// The membership dates and the code that judges them each read today's date.
	list($out, $code) = pg_test_in_one(PG_TEST_ONE_DAY, function () use ($file) {
		$out = array();
		$code = 1;
		@exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' 2>&1', $out, $code);

		return array($out, $code);
	});
	@unlink($file);

	return ($code === 0) ? json_decode(implode("\n", $out), true) : array('error' => implode("\n", $out));
}

function test_live_page_name_is_empty_for_a_page_nobody_can_open()
{
	$names = live_page_name_run(array(), 'echo json_encode(array_map("pg_live_page_name", array(5, 8, 77, 0, null, "5")));');

	if ($names === null) {
		return;
	}

	pg_assert_same(array('thank you', '', '', '', '', 'thank you'), $names, 'live, binned, deleted, none, null, a string');
}

function test_cart_next_page_path()
{
	$body = 'echo json_encode(array_map("pg_cart_next_page_path", array(5, 8, 77, 0)));';
	$paths = live_page_name_run(array('shopping cart' => '/cart', 'express order' => '/express'), $body);

	if ($paths === null) {
		return;
	}

	pg_assert_same(array('/thank%20you', '/cart', '/cart', '/'), $paths, 'a missing page: the cart; none set: the home page as before');
	pg_assert_same(array('/thank%20you', '/express', '/express', '/'), live_page_name_run(array('express order' => '/express'), $body), 'no cart page: the express order page');
	pg_assert_same(array('/thank%20you', '/', '/', '/'), live_page_name_run(array(), $body), 'neither: the home page');
}

// The start page of an account, on the same fake pages: page 5 is in the
// private folder 20, page 6 in the public folder 10. Account 1 has access
// that runs, account 2 access that ended or was taken back.
function test_start_page_name_is_empty_for_a_page_the_person_cannot_open_now()
{
	$names = live_page_name_run(array(), <<<'PHP'
$GLOBALS['asked'] = 0;
function db_value($sql) { return (strpos($sql, "page_id = '6'") !== false) ? '10' : '20'; }
function get_access_control_type($folder_id) { return ((int) $folder_id === 20) ? 'private' : 'public'; }
function pg_folder_private_access($folder_id, $user_id, $user_role)
{
	$GLOBALS['asked']++;
	return array('access' => ((int) $user_id === 1) || ($user_role < 3), 'expired' => ((int) $user_id === 2));
}
require PG_FUNCTIONS_DIR . '/includes/fn/panel_entry.php';
$names = array(
	'running' => pg_user_start_page_name(1, 3, 5),
	'ended'   => pg_user_start_page_name(2, 3, '5'),
	'public'  => pg_user_start_page_name(2, 3, 6),
);
$names['asked'] = $GLOBALS['asked'];
$names['manager'] = pg_user_start_page_name(2, '2', 5);
$names['asked for a manager'] = $GLOBALS['asked'];
$names['binned'] = pg_user_start_page_name(1, 1, 8);
$names['deleted'] = pg_user_start_page_name(1, 3, 77);
$names['none'] = pg_user_start_page_name(1, 3, 0);
echo json_encode($names);
PHP
	);

	if ($names === null) {
		return;
	}

	pg_assert_same(array(
		'running' => 'thank you', 'ended' => '', 'public' => 'blog', 'asked' => 2,
		'manager' => 'thank you', 'asked for a manager' => 2,
		'binned' => '', 'deleted' => '', 'none' => '',
	), $names);
}

// Page 5 is in the membership folder 30, page 6 in the public folder 10.
function live_page_name_members_run($body)
{
	return live_page_name_run(array('my account' => '/account'), <<<'PHP'
define('SOFTWARE_DIRECTORY', 'pinegrap');
define('MEMBER_ID_LABEL', 'Card <no>');
function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES); }
function lang($text) { return is_array($text) ? str_replace('{var:1}', $text['vars'][0], $text['string']) : $text; }
function pg_date_input_iso($date) { return $date; }
function prepare_form_data_for_output($date, $type, $html = true) { return date('n/j/Y', strtotime($date)); }
function pg_tr_day_text($day) { return prepare_form_data_for_output($day, 'date', false); }
function pg_schema_has($table, $column = null) { return true; }
function pg_my_account_url($url, $path) { return $url ? $url : $path . '/my_account.php'; }
function db_value($sql) { return (strpos($sql, "page_id = '6'") !== false) ? '10' : '30'; }
function db_item($sql) { return null; }
function get_access_control_type($folder_id) { return ((int) $folder_id === 30) ? 'membership' : 'public'; }
function pg_folder_edit_access($folder_id, $user_id, $user_role) { return ($user_role < 3) || ((int) $user_id === 6); }
function pg_load_user_row($user_id)
{
	$rows = array(
		1 => array('M-1', date('Y-m-d', strtotime('+30 days'))),
		2 => array('M-2', date('Y-m-d', strtotime('-1 day'))),
		3 => array('M-3', date('Y-m-d')),
		4 => array('', '0000-00-00'),
		5 => array(null, null),
		6 => array('', '0000-00-00'),
		7 => array('M-7', '0000-00-00'),
	);
	if (!isset($rows[(int) $user_id])) return null;
	return array('role' => 3, 'start_page_id' => $GLOBALS['start_page'] ?? 5, 'member_id' => $rows[(int) $user_id][0], 'expiration_date' => $rows[(int) $user_id][1]);
}
require PG_FUNCTIONS_DIR . '/includes/fn/membership.php';
require PG_FUNCTIONS_DIR . '/includes/fn/panel_entry.php';
PHP
	. "\n" . $body);
}

function test_start_page_for_members_needs_a_membership_that_runs()
{
	$names = live_page_name_members_run(<<<'PHP'
$names = array();
foreach (array('runs' => 1, 'ended yesterday' => 2, 'ends today' => 3, 'no member id' => 4, 'no contact' => 5, 'may edit the folder' => 6, 'lifetime' => 7) as $who => $id) {
	$names[$who] = pg_user_start_page_name($id, 3, 5);
}
$names['a manager'] = pg_user_start_page_name(2, 2, 5);
$names['a public page'] = pg_user_start_page_name(2, 3, 6);
$names['mail, runs'] = pg_user_login_path(1, 3, 5);
$names['mail, ended'] = pg_user_login_path(2, 3, 5);
echo json_encode($names);
PHP
	);

	if ($names === null) {
		return;
	}

	pg_assert_same(array(
		'runs' => 'thank you', 'ended yesterday' => '', 'ends today' => 'thank you', 'no member id' => '', 'no contact' => '',
		'may edit the folder' => 'thank you', 'lifetime' => 'thank you', 'a manager' => 'thank you', 'a public page' => 'blog',
		'mail, runs' => '/thank%20you', 'mail, ended' => '/account',
	), $names);
}

// The site's own page after the sign-in is passed over too; the same page
// asked for by the visitor is not.
function test_the_sites_page_after_the_sign_in_is_passed_over_while_closed()
{
	$closed = live_page_name_members_run(<<<'PHP'
$_SESSION = array();
$closed = array('no note' => pg_sign_in_site_page_closed(2, 3, '/thank%20you'));
pg_sign_in_site_page_note(5, '/thank%20you', '');
$closed['ended'] = pg_sign_in_site_page_closed(2, 3, '/thank%20you');
$closed['runs'] = pg_sign_in_site_page_closed(1, 3, '/thank%20you');
$closed['another address'] = pg_sign_in_site_page_closed(2, 3, '/blog');
$closed['a list'] = pg_sign_in_site_page_closed(2, 3, array('/thank%20you'));
pg_sign_in_site_page_note(5, '/thank%20you', '/thank%20you');
$closed['asked for'] = pg_sign_in_site_page_closed(2, 3, '/thank%20you');
pg_sign_in_site_page_note(0, '', '');
$closed['no page chosen'] = isset($_SESSION['software']['sign_in_site_page']);
echo json_encode($closed);
PHP
	);

	if ($closed === null) {
		return;
	}

	pg_assert_same(array('no note' => false, 'ended' => true, 'runs' => false, 'another address' => false, 'a list' => false,
		'asked for' => false, 'no page chosen' => false), $closed);
}

function test_my_account_says_why_member_pages_are_closed()
{
	$notes = live_page_name_members_run(<<<'PHP'
$_SESSION = array();
$notes = array('ended' => pg_membership_account_note(2), 'runs' => pg_membership_account_note(1), 'ends today' => pg_membership_account_note(3),
	'no member id' => pg_membership_account_note(4), 'may edit' => pg_membership_account_note(6), 'nobody' => pg_membership_account_note(99));
$GLOBALS['start_page'] = 6;
$notes['a customer'] = pg_membership_account_note(4);
$notes['ended, public start page'] = pg_membership_account_note(2);
pg_sign_in_site_page_note(5, '/thank%20you', '');
$notes['sent by the site'] = pg_membership_account_note(4);
$notes['order'] = pg_membership_account_note_html('expired', '2026-03-01', 'alert-warning', '12', '/order?id=4&x=1');
$notes['ordered'] = pg_membership_account_note_html('expired', '2026-03-01', 'alert-warning', '', '', 'Ordered <b>already</b>.');
$notes['product'] = pg_membership_account_note_html('expired', '2026-03-01', 'alert-warning', '', '/shop/member');
$notes['yesterday'] = date('n/j/Y', strtotime('-1 day'));
echo json_encode($notes);
PHP
	);

	if ($notes === null) {
		return;
	}

	$open = '<div class="alert alert-warning pg-membership-note" role="status">';
	$ended = $open . 'Your membership ended on ' . $notes['yesterday'] . '. Member pages stay closed until the membership is renewed. Please contact us for more information.</div>';
	$none = $open . 'Your account has no Card &lt;no&gt; yet, so member pages are closed to it. Please contact us for more information.</div>';

	pg_assert_same($ended, $notes['ended'], 'no order: no empty link');
	pg_assert_same($ended, $notes['ended, public start page'], 'whatever the start page');
	pg_assert_same($none, $notes['no member id']);
	pg_assert_same($none, $notes['sent by the site'], 'the site\'s page after the sign-in');
	foreach (array('runs', 'ends today', 'may edit', 'nobody', 'a customer') as $who) {
		pg_assert_same('', $notes[$who], $who);
	}
	pg_assert_contains('ended on 3/1/2026.', $notes['order']);
	pg_assert_contains('renewed. Ordered <b>already</b>.</div>', $notes['ordered']);
	pg_assert_contains('<a class="pg-error-link" href="/order?id=4&amp;x=1">See order #12, where you can buy it again</a>', $notes['order']);
	pg_assert_contains(' <a class="pg-error-link" href="/shop/member">Buy it again</a>.</div>', $notes['product']);
	pg_assert_same(false, strpos($notes['order'], 'contact us'), 'the order says where to renew');
}

// Every account page prints the note: the classic one outside its layout,
// the built-in screen and the designed widget.
function test_every_account_page_prints_the_membership_note()
{
	foreach (array(
		'get_my_account.php'            => 'pg_membership_account_note(USER_ID) . $output',
		'includes/fn/feature_pages.php' => "pg_membership_account_note((int)\$user['id'], 'theme-warning')",
		'includes/fn/widgets.php'       => "pg_membership_account_note(\$viewer['id'])",
	) as $file => $call) {
		pg_assert_true(strpos((string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file), $call) !== false, $file);
	}

	pg_assert_true(strpos((string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/content.php'),
		"!pg_sign_in_site_page_closed(\$user['id'], \$user['role'], \$send_to)") !== false, 'the sign-in asks');
	pg_assert_true(strpos((string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets.php'),
		'pg_sign_in_site_page_note(') !== false, 'the sign-in form notes it');
}

function test_start_page_readers_skip_a_page_the_person_cannot_open()
{
	$session = 'pg_user_start_page_name(USER_ID, USER_ROLE, USER_START_PAGE_ID)';
	$user = "pg_user_start_page_name(\$user['id'], \$user['role'], \$user['home'])";

	foreach (array(
		'includes/fn/content.php'              => $user,
		'set_password.php'                     => $user,
		'includes/fn/output.php'               => $user,
		'includes/fn/user_write.php'           => "pg_user_login_path(\$user_id, \$fields['role'] ?? 3, \$fields['home_page'])",
		'reset_password.php'                   => 'pg_user_login_path((int) ($_POST[\'user_id\'] ?? 0), $user_role, $user_home)',
		'get_my_account.php'                   => $session,
		'get_folder_view_screen_content.php'   => $session,
		'includes/fn/widgets_folder_view.php'  => $session,
	) as $file => $call) {
		$src = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
		pg_assert_true(strpos($src, $call) !== false, $file . ' asks for a page the person can open');
	}
}

// Both doors go on to My Account from a start page passed over, and the page
// a visitor asked for comes before the start page.
function test_a_start_page_passed_over_leads_to_my_account()
{
	$account = "pg_my_account_url(get_page_type_url('my account'), PATH . SOFTWARE_DIRECTORY)";

	foreach (array('includes/fn/content.php' => "\$_REQUEST['send_to'] != ''", 'set_password.php' => "if (\$send_to != '')") as $file => $asked) {
		$src = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
		$first = strpos($src, $asked);
		$start = strpos($src, "elseif ((\$home_page_name != '')");
		$last = strpos($src, $account, (int) $start);

		pg_assert_true(($first !== false) && ($start !== false) && ($last !== false) && ($first < $start), $file);
	}
}

function test_next_page_readers_skip_a_page_nobody_can_open()
{
	foreach (array(
		'catalog_detail.php'               => 'pg_cart_next_page_path($next_page_id)',
		'order_form.php'                   => 'pg_cart_next_page_path($add_button_next_page_id)',
		'reserve_calendar_event.php'       => "pg_cart_next_page_path(\$calendar_event['next_page_id'])",
		'get_order_form.php'               => 'pg_live_page_name($skip_button_next_page_id)',
		'email_a_friend.php'               => 'pg_live_page_name($next_page_id)',
		'affiliate_sign_up_form.php'       => 'pg_live_page_name($next_page_id)',
		'order_history_retrieve_order.php' => 'pg_live_page_name(ECOMMERCE_RETRIEVE_ORDER_NEXT_PAGE_ID)',
		'order_history_reorder.php'        => 'pg_live_page_name(ECOMMERCE_RETRIEVE_ORDER_NEXT_PAGE_ID)',
	) as $file => $call) {
		$src = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
		pg_assert_true(strpos($src, $call) !== false, $file . ' asks for a page that can be opened');
		pg_assert_same(0, preg_match('/get_page_name\((?:\$next_page_id|\$add_button_next_page_id|\$skip_button_next_page_id|ECOMMERCE_RETRIEVE|\$calendar_event)/', $src), $file . ' has no unchecked next page');
	}
}
