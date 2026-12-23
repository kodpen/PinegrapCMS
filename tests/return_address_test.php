<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for includes/fn/return_address.php: a link from a membership page
 * carries one return address at most, and an address with membership pages
 * inside one another is sent on to the plain one.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function return_address_flags($urls)
{
	$flags = array();

	foreach ($urls as $url) {
		$parts = pg_return_address_parts($url, '/shop/', 'pinegrap', array('en' => 'en'));
		$flags[] = in_array($parts['script'], pg_membership_scripts(), true)
			|| in_array($parts['page'], array('sign-in', 'forgot', 'register'), true);
	}

	return $flags;
}

function return_address_target($request)
{
	return pg_membership_redirect_target($request, 'return_address_flags');
}

function return_address_nest($pages, $innermost)
{
	$url = $innermost;

	foreach (array_reverse($pages) as $page) {
		$url = $page . '?send_to=' . urlencode($url);
	}

	return $url;
}

function test_return_address_drops_its_own_send_to()
{
	pg_assert_same('/a?r=1#c', pg_url_without_send_to('/a?r=1&send_to=%2Fb#c'));
	pg_assert_same('/a', pg_url_without_send_to('/a?send%5Fto=%2Fb&send_to[]=x&send.to=y'));
	pg_assert_same('/a?send_too=1', pg_url_without_send_to('/a?send_too=1'));
}

function test_return_address_is_added_once()
{
	pg_assert_same('/sign-in', pg_url_with_send_to('/sign-in', ''));
	pg_assert_same('/sign-in?send_to=%2Fa%3Fb%3D1', pg_url_with_send_to('/sign-in', '/a?b=1'));
	pg_assert_same('/sign-in?x=1&send_to=%2Fa#top', pg_url_with_send_to('/sign-in?x=1#top', '/a'));
	pg_assert_same('/sign-in?send_to=%2Fb', pg_url_with_send_to('/sign-in?send_to=%2Fb', '/a'), 'an address with its own keeps it');
	pg_assert_same('', pg_url_with_send_to('', '/a'), 'no link stays no link');
}

function test_return_address_nested_membership_pages_are_sent_on()
{
	$pages = array('/shop/sign-in', '/shop/pinegrap/forgot_password.php', '/shop/en/register', '/shop/pinegrap/', '/shop/forgot');

	foreach ($pages as $page) {
		$account = return_address_nest(array_merge(array($page), $pages), '/shop/account?tab=2');
		pg_assert_same($page . '?send_to=' . urlencode('/shop/account?tab=2'), return_address_target($account), $page);
		pg_assert_same($page, return_address_target(return_address_nest(array($page, '/shop/sign-in'), '')), $page . ' with nothing behind');
		pg_assert_same('', return_address_target(return_address_target($account)), 'the answer is not sent on again');
	}
}

function test_return_address_keeps_the_other_parameters()
{
	pg_assert_same('/shop/pinegrap/set_password.php?k=abc', return_address_target('/shop/pinegrap/set_password.php?k=abc&send_to=%2Fshop%2Fsign-in'));
	pg_assert_same('/shop/register?allow_guest=true&send_to=%2Fshop%2Fa', return_address_target('/shop/register?allow_guest=true&send_to=' . urlencode('/shop/sign-in?send_to=%2Fshop%2Fa')));
}

function test_return_address_drops_the_send_to_of_the_page_it_finds()
{
	$view = '/shop/blog-view?r=A&send_to=' . urlencode('/shop/sign-in?send_to=%2Fshop%2Fx');
	pg_assert_same('/shop/sign-in?send_to=' . urlencode('/shop/blog-view?r=A'), return_address_target(return_address_nest(array('/shop/sign-in', '/shop/forgot'), $view)));
}

function test_return_address_other_requests_stay()
{
	foreach (array(
		'/shop/sign-in',
		'/shop/sign-in?send_to=%2Fshop%2Faccount',
		'/shop/sign-in?send_to[]=%2Fshop%2Fforgot',
		'/shop/account?send_to=%2Fshop%2Fsign-in',
		'/shop/pinegrap/index.php?send_to=' . urlencode('/shop/pinegrap/edit_page.php?id=1&send_to=%2Fshop%2Fsign-in'),
		'/other/sign-in?send_to=%2Fshop%2Fsign-in',
		'//evil.example/sign-in?send_to=%2Fshop%2Fsign-in',
	) as $request) {
		pg_assert_same('', return_address_target($request), $request);
	}
}

function test_return_address_never_leaves_the_site()
{
	foreach (array('//evil.example/x', '/\\evil.example', 'https://evil.example/', 'javascript:alert(1)', "/\t/evil.example", "/x\r\nLocation: y") as $foreign) {
		pg_assert_same('/shop/sign-in', return_address_target(return_address_nest(array('/shop/sign-in', '/shop/forgot'), $foreign)), $foreign);
	}
}

function test_return_address_encoded_twice_or_broken()
{
	pg_assert_same('/shop/sign-in', return_address_target('/shop/sign-in?send_to=' . urlencode('/shop/forgot?send_to=' . urlencode(urlencode('/shop/a')))), 'a value encoded once too often is no address');
	pg_assert_same('/shop/sign-in', return_address_target('/shop/sign-in?send_to=/shop/forgot?send_to=%25'), 'a cut-off percent sign');
	pg_assert_same('/shop/sign-in?send_to=%2Fshop%2Fa%25', return_address_target('/shop/sign-in?send_to=/shop/forgot%3Fsend_to%3D%2Fshop%2Fa%2525'));
	pg_assert_same('', return_address_target('/shop/sign-in?send_to=%2Fshop%2F%FF%FE'), 'bytes that are no UTF-8');
}

function test_return_address_depth_and_length_are_bounded()
{
	$url = '/shop/a';
	for ($i = 0; $i < 60; $i++) {
		$url = '/shop/sign-in?send_to=' . str_replace(array('%', '&'), array('%25', '%26'), $url);
	}
	pg_assert_same(PG_RETURN_ADDRESS_DEPTH, count(pg_return_address_chain($url)));
	pg_assert_same('/shop/sign-in', return_address_target($url));
	pg_assert_same('/shop/sign-in', return_address_target(return_address_nest(array('/shop/sign-in', '/shop/forgot'), '/shop/' . str_repeat('a', 3000))));
}

function test_return_address_parts()
{
	$parts = function ($url, $base = '/shop/') {
		$parts = pg_return_address_parts($url, $base, 'pinegrap', array('en' => 'en'));
		return $parts['script'] . '|' . $parts['page'];
	};
	pg_assert_same('index.php|', $parts('/shop/pinegrap/'));
	pg_assert_same('index.php|', $parts('/shop/Pinegrap'));
	pg_assert_same('forgot_password.php|', $parts('/shop/pinegrap/Forgot_Password.php?x=1'));
	pg_assert_same('|giriş', $parts('/shop/giri%C5%9F?x=1'));
	pg_assert_same('|sign-in', $parts('/shop/en/sign-in#a'));
	pg_assert_same('|sign-in', $parts('/en/sign-in', '/'));
	pg_assert_same('|', $parts('/shop/en'));
	pg_assert_same('|', $parts('/elsewhere/sign-in'));
}

function test_return_address_membership_page_by_type_or_widget()
{
	pg_assert_true(pg_page_is_membership('login', false, array()));
	pg_assert_true(pg_page_is_membership('standard', false, array('login_region', 'forgot_password', 'custom_form')));
	pg_assert_false(pg_page_is_membership('standard', false, array('login_region')));
	pg_assert_false(pg_page_is_membership('standard', false, array('express_order', 'login_form')), 'a checkout with a sign-in form');
	pg_assert_false(pg_page_is_membership('login', true, array()), 'the home page');
}

// Following the links of every membership page for many hops gives a fixed
// set of addresses, each with one send_to at most.
function test_return_address_hops_stay_bounded()
{
	$pages = array('/shop/sign-in', '/shop/forgot', '/shop/register', '/shop/en/sign-in');

	foreach (array('', '/shop/account?tab=2') as $start) {
		$seen = array();
		$queue = array(pg_url_with_send_to('/shop/sign-in', $start));
		while ($queue && (count($seen) < 100)) {
			$url = array_pop($queue);
			if (isset($seen[$url])) continue;
			$seen[$url] = true;
			pg_assert_true(substr_count(urldecode($url), 'send_to') <= 1, $url);
			foreach ($pages as $page) {
				$queue[] = pg_url_with_send_to($page, pg_url_send_to($url));
			}
		}
		pg_assert_same(count($pages), count($seen));
	}
}

// A link or redirect to a sign-in, registration or password page that puts
// the request's whole address into send_to nests the addresses again.
// remove_recipient.php is no page: its request carries the form token, and
// the address it goes back to once the visitor is signed in.
function test_return_address_no_link_names_the_whole_request()
{
	$found = array();
	$pattern = '/(?:registration_entrance|membership_entrance|forgot_password|logout)\.php[^;\n]{0,80}send_to=\' \. (?:h\()?urlencode\((?:\(string\) ?)?(?:get_request_uri\(\)|REQUEST_URL|\$page_url)/';

	foreach (array_merge(glob(PG_FUNCTIONS_DIR . '/*.php'), glob(PG_FUNCTIONS_DIR . '/includes/fn/*.php')) as $file) {
		if ((basename($file) !== 'remove_recipient.php') && (preg_match($pattern, (string) file_get_contents($file)) === 1)) {
			$found[] = basename($file);
		}
	}

	pg_assert_same(array(), $found);
}

// The router asks before the page cache and every lookup, the screens of the
// software directory after the firewall.
function test_return_address_redirect_comes_early()
{
	$router = (string) file_get_contents(PG_FUNCTIONS_DIR . '/router.php');
	$at = strpos($router, "pg_membership_redirect(REQUEST_URL, 'router_translation_prefixes');");
	pg_assert_true($at !== false);
	pg_assert_true(strpos($router, "waf_run('router');") < $at, 'after the firewall');
	pg_assert_true($at < strpos($router, "\nrouter_page_cache_serve();"), 'before the page cache');

	$init = (string) file_get_contents(PG_FUNCTIONS_DIR . '/init.php');
	pg_assert_true(strpos($init, "waf_run('init');") < strpos($init, "pg_membership_redirect(REQUEST_URL, 'pg_tr_prefix_map', true);"));
}

// Sign Up, Forgot password and "Already have an account? Sign in" carry the
// address the visitor came with, also when the widget has a next page of its
// own ($send_to, the form's) (#18209).
function test_return_address_member_widgets_pass_on_the_visitors_address()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets.php');
	$links = array(
		'login_form'      => array('register_url', 'forgot_url'),
		'forgot_password' => array('back_url'),
		'registration'    => array('login_url'),
		'membership'      => array('login_url'),
	);

	foreach ($links as $widget => $names) {
		$start = strpos($source, 'function _render_system_widget_' . $widget . '(');
		$body = substr($source, (int) $start, (int) strpos($source, "\n}\n", (int) $start) - (int) $start);

		foreach ($names as $name) {
			pg_assert_contains('$' . $name . ' = pg_url_with_send_to($' . $name . ', pg_visitor_return_url());', $body, $widget);
		}
	}
}
