<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for faults found in the content import (includes/import/): the
 * redirect a record gets on a site installed below the host's root, a
 * record kept at its old address, and an attachment whose file an earlier
 * import fetched.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!function_exists('pg_short_link_name_from_address')) {
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/short_link_redirects.php');
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/importers.php');
require_once(PG_FUNCTIONS_DIR . '/includes/import/write_redirect.php');
require_once(PG_FUNCTIONS_DIR . '/includes/import/write_file.php');

function test_content_import_record_url_below_the_site_path()
{
	// A site at /cms/: a link to /blog/... left the site for the host's root.
	pg_assert_same('/cms/blog/hello-world', pg_import_redirect_record_url('blog', 'AB12CD', 'hello-world', true, '/cms/'), 'pretty, below the site path');
	pg_assert_same('/cms/blog?r=AB12CD', pg_import_redirect_record_url('blog', 'AB12CD', '', true, '/cms/'), 'reference code, below the site path');
	pg_assert_same('/blog/hello-world', pg_import_redirect_record_url('blog', 'AB12CD', 'hello-world', true, '/'), 'site at the root');
	pg_assert_same('/blog/hello-world', pg_import_redirect_record_url('blog', 'AB12CD', 'hello-world', true, ''), 'no path given');
}

function test_content_import_record_at_its_old_address_needs_no_redirect()
{
	// A post at /blog/hello-world/ that became the record at /blog/hello-world.
	pg_assert_true(pg_import_redirect_is_own_url('blog/hello-world', '/blog/hello-world', '/'), 'same address');
	pg_assert_true(pg_import_redirect_is_own_url('Blog/Hello-World', '/cms/blog/hello-world', '/cms/'), 'case ignored, below the site path');
	pg_assert_true(!pg_import_redirect_is_own_url('2020/01/hello-world', '/blog/hello-world', '/'), 'a dated address moves');
	pg_assert_true(!pg_import_redirect_is_own_url('blog/hello-world', '/blog?r=AB12CD', '/'), 'reference address');
	pg_assert_true(!pg_import_redirect_is_own_url('blog', '/blog?r=AB12CD', '/'), 'the page of a reference address');
	pg_assert_true(!pg_import_redirect_is_own_url('', '/blog/hello-world', '/'), 'no name');
}

function test_content_import_attachment_fetched_by_an_earlier_import()
{
	$stored = array('ok' => true, 'id' => 41, 'name' => 'photo.jpg', 'reason' => '');

	pg_assert_same('made', pg_import_file_answer($stored, true)['result'], 'a file this import lists is made');
	pg_assert_same(41, pg_import_file_answer($stored, true)['id'], 'with its id');

	// The earlier import holds the file: undoing this one must not delete it.
	$earlier = pg_import_file_answer($stored, false);
	pg_assert_same('skipped', $earlier['result'], 'a file an earlier import fetched is not made again');
	pg_assert_same(0, $earlier['id'], 'no id to undo');

	$failed = pg_import_file_answer(array('ok' => false, 'id' => 0, 'name' => '', 'reason' => 'The old site answered 404.'), false);
	pg_assert_same('failed', $failed['result'], 'a failed fetch');
	pg_assert_same('The old site answered 404.', $failed['reason'], 'its reason');
}

function test_content_import_stopped_run_keeps_its_report_lines()
{
	$line = array('result' => 'failed', 'kind' => 'record', 'key' => 'example.com:post:7', 'title' => 'Hello', 'reason' => 'The form chosen for the posts is not there.');
	$state = array('cursor' => array(), 'position' => 3, 'counts' => array(), 'report' => array('lines' => array($line), 'more' => 0));

	// The lines a running import gathered live in its cursor file until it ends.
	pg_assert_same(array('lines' => array($line), 'more' => 0), pg_import_stopped_report(array(), $state), 'the run\'s lines');
	pg_assert_same(array('lines' => array(), 'more' => 0), pg_import_stopped_report(array(), null), 'no cursor file');
	pg_assert_same(array('lines' => array($line), 'more' => 2), pg_import_stopped_report(array('lines' => array($line), 'more' => 2), null), 'a saved report is kept without a cursor file');
}

function test_content_import_multisite_subsites_get_keys_of_their_own()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/import/wordpress.php');

	// A single site: both addresses are one, the key is its host as before.
	pg_assert_same('old.example.com', pg_import_wp_site_key('https://old.example.com', 'https://old.example.com'), 'single site');
	pg_assert_same('example.com', pg_import_wp_site_key('https://www.example.com/', 'https://example.com'), 'www and a trailing slash');
	pg_assert_same('example.com', pg_import_wp_site_key('https://example.com/wp', 'https://example.com/wp'), 'a single site below a path keeps its host');
	pg_assert_same('example.com', pg_import_wp_site_key('https://example.com', ''), 'no blog address');
	pg_assert_same('', pg_import_wp_site_key('', ''), 'neither');
	pg_assert_same('', pg_import_wp_site_key('', 'https://shop.example.com'), 'no base_site_url: the channel link keys it');

	// A network's subsites number their posts from 1 each: with the
	// network's host as their key, the second subsite's posts were skipped
	// as imported already.
	pg_assert_same('example.com/shop', pg_import_wp_site_key('https://example.com', 'https://example.com/shop'), 'subdirectory subsite');
	pg_assert_same('shop.example.com', pg_import_wp_site_key('https://example.com', 'https://shop.example.com/'), 'subdomain subsite');
	pg_assert_same('example.com', pg_import_wp_site_key('https://example.com', 'http://www.example.com/'), 'the network\'s main site');
}
