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

	$out = array();
	$code = 1;
	@exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' 2>&1', $out, $code);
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

function test_start_page_readers_skip_a_page_the_person_cannot_open()
{
	$session = 'pg_user_start_page_name(USER_ID, USER_ROLE, USER_START_PAGE_ID)';
	$user = "pg_user_start_page_name(\$user['id'], \$user['role'], \$user['home'])";

	foreach (array(
		'includes/fn/content.php'              => $user,
		'set_password.php'                     => $user,
		'includes/fn/output.php'               => $user,
		'includes/fn/user_write.php'           => "pg_user_start_page_name(\$user_id, \$fields['role'] ?? 3, \$fields['home_page'])",
		'reset_password.php'                   => 'pg_live_page_name($user_home)',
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
