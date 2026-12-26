<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests the session of an install that shares its host with others
 * (includes/fn/session_install.php): the cookie's name and path, the mark of
 * the install, and that every opener of the session goes through it. The
 * openings themselves run in processes of their own
 * (helpers/session_install_run.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (is_file(PG_FUNCTIONS_DIR . '/includes/fn/session_install.php')) {
	require_once PG_FUNCTIONS_DIR . '/includes/fn/session_install.php';
}

/**
 * One request: opens the session as an install in $folder does.
 *
 * @param string $store  the folder the sessions are kept in
 * @param string $folder PATH
 * @param string $uri    REQUEST_URI
 * @param string $id     the id the browser sends, '' for none
 * @param array  $write  what the request puts into the session
 * @param bool   $fresh  whether the request then goes on in a fresh session
 * @return array name, path, id, session (without the mark), mark, stored (the sent id's file)
 */
function _session_install_request($store, $folder, $uri, $id = '', array $write = array(), $fresh = false)
{
	$lines = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/session_install_run.php') . ' '
		. escapeshellarg(base64_encode(json_encode(compact('store', 'folder', 'uri', 'id', 'write', 'fresh')))) . ' 2>&1', $lines);
	$answer = json_decode(implode("\n", $lines), true);
	pg_assert_true(is_array($answer), 'the request answers: ' . implode(' ', $lines));

	return is_array($answer) ? $answer : array('name' => '', 'path' => '', 'id' => '', 'session' => null, 'mark' => null, 'stored' => null);
}

function _session_install_store()
{
	$store = sys_get_temp_dir() . '/pg_session_install_' . bin2hex(random_bytes(6));
	mkdir($store, 0700);

	return $store;
}

function _session_install_store_remove($store)
{
	foreach ((array) glob($store . '/sess_*') as $file) {
		unlink($file);
	}

	rmdir($store);
}

function test_session_install_root_keeps_the_servers_name_and_path()
{
	foreach (array('/', '', '//') as $folder) {
		pg_assert_same('PHPSESSID', pg_session_install_name('PHPSESSID', $folder), 'the name at "' . $folder . '"');
		pg_assert_same('', pg_session_install_path($folder, '/about'), 'the path at "' . $folder . '" is left alone');
	}

	pg_assert_same('SHOPSID', pg_session_install_name('SHOPSID', '/'), 'the name the server is set up with');
}

function test_session_install_subfolder_has_a_name_of_its_own()
{
	$shop = pg_session_install_name('PHPSESSID', '/shop/');

	pg_assert_same(1, preg_match('/^PHPSESSID_[0-9a-f]{10}$/', $shop), 'a name a cookie may have: ' . $shop);
	pg_assert_same($shop, pg_session_install_name('PHPSESSID', '/Shop/'), 'the letter case the address was typed in does not matter');
	pg_assert_true($shop !== pg_session_install_name('PHPSESSID', '/blog/'), 'another folder, another name');
	pg_assert_true($shop !== pg_session_install_name('PHPSESSID', '/a/shop/'), 'a folder further down is another one');
}

function test_session_install_subfolder_path_is_the_folder_as_asked()
{
	pg_assert_same('/shop/', pg_session_install_path('/shop/', '/shop/about?x=1'));
	pg_assert_same('/Shop/', pg_session_install_path('/shop/', '/Shop/about'), 'spelled as the browser compares it');
	pg_assert_same('/shop/', pg_session_install_path('/shop/', 'https://example.com/shop/about'), 'an address with its host');
	pg_assert_same('/a/shop/', pg_session_install_path('/a/shop/', '/a/shop/'));
	pg_assert_same('/~shop/', pg_session_install_path('/~shop/', '/~shop/pinegrap/index.php'));
}

function test_session_install_path_is_left_where_the_browser_would_not_send_it_back()
{
	pg_assert_same('', pg_session_install_path('/shop/', '/about'), 'a rewrite hides the folder');
	pg_assert_same('', pg_session_install_path('/shop/', '/shopping/about'), 'a longer folder name');
	pg_assert_same('', pg_session_install_path('/shop/', ''), 'no address');
	pg_assert_same('', pg_session_install_path('/my shop/', '/my%20shop/about'), 'percent codes');
	pg_assert_same('', pg_session_install_path('/a;b/', '/a;b/about'), 'a character that ends the attribute');
}

function test_session_install_folder_before_path_is_known()
{
	pg_assert_same('/', pg_session_install_folder('/pinegrap/prototype.php', 'pinegrap'));
	pg_assert_same('/shop/', pg_session_install_folder('/shop/pinegrap/prototype.php', 'pinegrap'));
	pg_assert_same('/shop/', pg_session_install_folder('/shop/Pinegrap/prototype.php', 'pinegrap'));
	pg_assert_same('/', pg_session_install_folder('/elsewhere.php', 'pinegrap'));
}

function test_session_install_foreign_is_only_another_mark()
{
	pg_assert_same(false, pg_session_install_foreign(array(), 'a'), 'no mark is the own one');
	pg_assert_same(false, pg_session_install_foreign(array('software' => array('token' => 't')), 'a'));
	pg_assert_same(false, pg_session_install_foreign(array(PG_SESSION_INSTALL_KEY => 'a'), 'a'));
	pg_assert_same(true, pg_session_install_foreign(array(PG_SESSION_INSTALL_KEY => 'b'), 'a'));
	pg_assert_same(true, pg_session_install_foreign(array(PG_SESSION_INSTALL_KEY => array('a')), 'a'));
}

function test_session_install_a_session_is_opened_marked_and_kept()
{
	$store = _session_install_store();

	$root = _session_install_request($store, '/', '/cart', '', array('cart' => 5));
	pg_assert_same('PHPSESSID', $root['name']);
	pg_assert_same('/', $root['path']);

	$shop = _session_install_request($store, '/shop/', '/shop/cart', '', array('cart' => 7));
	pg_assert_same(pg_session_install_name('PHPSESSID', '/shop/'), $shop['name']);
	pg_assert_same('/shop/', $shop['path']);

	$again = _session_install_request($store, '/shop/', '/shop/cart', $shop['id']);
	pg_assert_same($shop['id'], $again['id'], 'the same session on the next request');
	pg_assert_same(array('cart' => 7), $again['session']);
	pg_assert_same($shop['mark'], $again['mark']);

	_session_install_store_remove($store);
}

// "Log in as User" keeps the staff person's own session as it is: a request
// that waits for it finds it whole.
function test_session_install_a_fresh_session_leaves_the_old_one_whole()
{
	$store = _session_install_store();

	$old = _session_install_request($store, '/', '/pinegrap/', '', array('sessionuserid' => 76));
	$left = _session_install_request($store, '/', '/pinegrap/login_as_user.php', $old['id'], array('dashboard' => 1), true);
	pg_assert_same(true, $left['fresh'] ?? null, 'the fresh session opens');
	pg_assert_same(array(), $left['fresh_session'] ?? null, 'nothing of the old session follows');
	pg_assert_true($left['id'] !== $old['id'], 'under an id of its own');

	$late = _session_install_request($store, '/', '/pinegrap/view_orders.php', $old['id']);
	pg_assert_same($old['id'], $late['id'], 'a late request keeps the old id');
	pg_assert_same(array('sessionuserid' => 76, 'dashboard' => 1), $late['session'], 'and is still the operator');

	_session_install_store_remove($store);

	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/login_as_user.php');
	pg_assert_contains('pg_session_install_open_fresh()', $screen);
	pg_assert_false(strpos($screen, 'session_destroy()'), 'log in as ends no session');
	pg_assert_false(strpos($screen, 'session_unset()'), 'and empties none');
}

function test_session_install_a_session_without_a_mark_is_taken_and_marked()
{
	$store = _session_install_store();
	$id = str_repeat('a1', 16);
	file_put_contents($store . '/sess_' . $id, 'cart|i:9;');

	$answer = _session_install_request($store, '/', '/cart', $id);
	pg_assert_same($id, $answer['id']);
	pg_assert_same(array('cart' => 9), $answer['session']);
	pg_assert_same(1, preg_match('/pg_install\|/', (string) $answer['stored']), 'the mark is stored');

	_session_install_store_remove($store);
}

function test_session_install_another_installs_session_reads_as_empty_and_stays_whole()
{
	$store = _session_install_store();
	$id = str_repeat('b2', 16);
	$other = 'pg_install|s:16:"0123456789abcdef";cart|i:9;';
	file_put_contents($store . '/sess_' . $id, $other);

	$answer = _session_install_request($store, '/shop/', '/shop/cart', $id, array('cart' => 1));
	pg_assert_true($answer['id'] !== $id, 'a new id');
	pg_assert_same(array(), $answer['session'], 'nothing of it is read');
	pg_assert_same($other, $answer['stored'], 'the other install keeps its session as it was');

	$next = _session_install_request($store, '/shop/', '/shop/cart', $answer['id']);
	pg_assert_same(array('cart' => 1), $next['session'], 'the new session is kept');

	_session_install_store_remove($store);
}

function test_session_install_every_opener_goes_through_it()
{
	$found = array();
	$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR, FilesystemIterator::SKIP_DOTS));

	foreach ($files as $file) {
		$path = str_replace('\\', '/', substr((string) $file, strlen(PG_FUNCTIONS_DIR) + 1));

		if ((substr($path, -4) !== '.php') || preg_match('~^(data|files|layouts)/|(^|/)(phpmailer|vendor|libraries)/~', $path)) {
			continue;
		}

		$source = (string) file_get_contents((string) $file);

		if (stripos($source, 'session_start') === false) {
			continue;
		}

		$tokens = token_get_all($source);

		foreach ($tokens as $i => $token) {
			if (is_array($token) && ($token[0] === T_STRING) && (strtolower($token[1]) === 'session_start')
				&& !(is_array($tokens[$i - 1]) && ($tokens[$i - 1][0] === T_OBJECT_OPERATOR))) {
				$found[$path] = true;
			}
		}
	}

	$found = array_keys($found);
	sort($found);

	// session_payment_bridge.php reads a session of before the update, and
	// opens the install's own through pg_session_install_open().
	pg_assert_same(array('includes/fn/session_install.php', 'includes/fn/session_payment_bridge.php'), $found, 'the only files that call session_start()');
}

function test_session_install_mark_is_no_content_for_the_page_cache()
{
	require_once PG_FUNCTIONS_DIR . '/includes/fn/page_cache.php';

	pg_assert_same(true, pg_page_cache_session_anonymous(array(PG_SESSION_INSTALL_KEY => 'a', 'software' => array('token' => 't'))));
	pg_assert_same(false, pg_page_cache_session_anonymous(array(PG_SESSION_INSTALL_KEY => 'a', 'sessionuserid' => 4)));
}

/**
 * Whether the upgrade address of an older release's updater leads to the
 * plain screen, for the first request after the update of /shop/, with what
 * $change replaces in it.
 */
function _session_install_plain(array $change = array())
{
	$ask = $change + array('method' => 'GET', 'request' => array('automated_upgrade' => 'true'), 'cookies' => array('PHPSESSID' => 'before'), 'folder' => '/shop/', 'behind' => true);

	return pg_session_install_upgrade_plain($ask['method'], $ask['request'], $ask['cookies'], pg_session_install_name('PHPSESSID', $ask['folder']), 'PHPSESSID', $ask['behind']);
}

function test_session_install_old_updaters_address_leads_to_the_plain_screen()
{
	pg_assert_true(_session_install_plain(), 'the first request after the update');
	pg_assert_true(_session_install_plain(array('cookies' => array())), 'the cookie of before is not asked for');
}

function test_session_install_plain_screen_is_for_a_get_alone()
{
	foreach (array('POST', 'HEAD', 'PUT', '') as $method) {
		pg_assert_same(false, _session_install_plain(array('method' => $method)), 'method "' . $method . '"');
	}
}

function test_session_install_plain_screen_is_not_for_a_request_with_a_secret()
{
	foreach (array('', 'wrong', null, array('x')) as $secret) {
		pg_assert_same(false, _session_install_plain(array('request' => array('automated_upgrade' => 'true', 'secret' => $secret))), 'secret ' . json_encode($secret));
	}
}

function test_session_install_plain_screen_is_not_for_an_install_with_its_own_cookie()
{
	$own = pg_session_install_name('PHPSESSID', '/shop/');
	pg_assert_same(false, _session_install_plain(array('cookies' => array($own => 'x'))), 'the own cookie came');
}

function test_session_install_plain_screen_needs_a_database_behind_the_code()
{
	pg_assert_same(false, _session_install_plain(array('behind' => false)), 'level');
}

function test_session_install_plain_screen_is_not_for_a_root_install()
{
	pg_assert_same(false, _session_install_plain(array('folder' => '/')), 'root');
	pg_assert_same(false, _session_install_plain(array('folder' => '/', 'cookies' => array())), 'root, no cookie');
}

function test_session_install_plain_screen_is_asked_before_the_refusal_is_counted()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/install/index.php');
	$asked = strpos($source, 'pg_session_install_upgrade_plain(');
	pg_assert_true($asked !== false, 'the installer asks');
	$rest = substr($source, (int) $asked);
	pg_assert_true(strpos($rest, "header('Location: index.php');") < strpos($rest, 'add_install_attempt();'), 'a relative address, before the attempt is counted');
	pg_assert_true(strpos(substr($source, 0, (int) $asked), 'elseif (($install_site_exists == true) && (check_if_administrator_is_logged_in() == true))') !== false, 'after the key and the administrator');
}
