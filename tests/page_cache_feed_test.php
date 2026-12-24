<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the page cache keeping a page's public feed (?rss=true,
 * includes/fn/page_cache.php): which address is a feed's own, what is never
 * kept, and one request after another through pg_page_cache_feed_store() and
 * pg_page_cache_feed_read().
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/php_run.php');

// A request for a list's feed that the gate lets through.
function page_cache_feed_request(array $change = array())
{
	return array_merge(array(
		'ttl' => 120, 'method' => 'GET', 'status' => 200, 'query_string' => '?rss=true',
		'get' => array('page' => 'episodes', 'rss' => 'true'), 'feed' => true,
		'access_control_type' => 'public', 'mobile' => false, 'cookies' => array(),
		'session' => array('software' => array('token' => str_repeat('a', 64), 'visitor_id' => '7')),
		'set_cookies' => array('PHPSESSID'), 'session_name' => 'PHPSESSID', 'personal' => '',
	), $change);
}

function test_page_cache_feed_address()
{
	pg_assert_same('rss', pg_page_cache_feed('/episodes?rss=true'));
	pg_assert_same('list=12', pg_page_cache_feed('/home?list=12&rss=true'), 'a further list of the page');

	foreach (array('/episodes', '/episodes?', '/episodes?rss=TRUE', '/episodes?rss=true&', '/episodes?rss=true&x=1',
		'/episodes?tag=x&rss=true', '/home?rss=true&list=12', '/home?list=012&rss=true', '/home?list=&rss=true',
		'/home?list[]=1&rss=true', "/episodes?rss=true\n", '/article?r=AB12') as $uri) {
		pg_assert_same('', pg_page_cache_feed($uri), $uri);
	}
}

function test_page_cache_feed_gate()
{
	pg_assert_true(pg_page_cache_decide(page_cache_feed_request())['cacheable'], 'a public feed');
	pg_assert_true(pg_page_cache_decide(page_cache_feed_request(array('query_string' => '?list=3&rss=true',
		'get' => array('page' => 'home', 'list' => '3', 'rss' => 'true'))))['cacheable'], 'a further list');
	pg_assert_true(pg_page_cache_decide(page_cache_feed_request(array('method' => 'HEAD')))['cacheable'], 'HEAD');

	foreach (array(
		'personal_teaser' => array('personal' => 'teaser'),
		'personal_viewer' => array('personal' => 'viewer'),
		'access' => array('access_control_type' => 'private'),
		'signed_in' => array('cookies' => array('software' => array('auth' => 'x'))),
		'session' => array('session' => array('sessionusername' => 'x')),
		'marker' => array('cookies' => array('pg_nc' => '1')),
		'status' => array('status' => 404),
		'maintenance' => array('maintenance' => true),
		'method' => array('method' => 'POST'),
		'off' => array('ttl' => 0),
		'query' => array('query_string' => '?tag=x&rss=true', 'get' => array('page' => 'tag', 'tag' => 'x', 'rss' => 'true')),
		'not_html' => array('feed' => false, 'query_string' => '', 'get' => array('page' => 'episodes')),
	) as $reason => $change) {
		$decision = pg_page_cache_decide(page_cache_feed_request($change));
		pg_assert_false($decision['cacheable'], $reason);
		pg_assert_same($reason, $decision['reason'], $reason);
	}

	pg_assert_same('query', pg_page_cache_decide(page_cache_feed_request(array('get' => array('page' => 'a/b', 'r' => 'AB12', 'rss' => 'true'))))['reason'],
		'the feed at a record\'s name');
	pg_assert_same('query', pg_page_cache_decide(page_cache_feed_request(array('feed' => false)))['reason'], 'a page drawn at the address');
}

function test_page_cache_feed_key_and_meta()
{
	$parts = array('scheme' => 'https', 'forwarded' => '', 'host' => 'example.com', 'path' => '/home', 'version' => '1');
	$keys = array(pg_page_cache_key($parts), pg_page_cache_key(array('feed' => 'rss') + $parts), pg_page_cache_key(array('feed' => 'list=3') + $parts),
		pg_page_cache_key(array('feed' => 'rss', 'path' => '/en/home') + $parts));
	pg_assert_same(4, count(array_unique($keys)), 'the page, its feeds and another language\'s are copies of their own');
	pg_assert_same($keys[0], pg_page_cache_key(array('feed' => '') + $parts), 'the pages keep their keys');

	pg_assert_same(5, pg_page_cache_unpack(pg_page_cache_pack(array('created' => 1, 'newest' => 5), 'x'))['meta']['newest']);
	pg_assert_same(-1, pg_page_cache_unpack(pg_page_cache_pack(array('created' => 1), 'x'))['meta']['newest'], 'a page has none');
	pg_assert_same('size', pg_page_cache_store_check(array('key' => str_repeat('a', 40), 'cacheable' => true, 'bytes' => PG_PAGE_CACHE_MAX_BYTES + 1)));
	pg_assert_same('', pg_page_cache_store_check(array('key' => str_repeat('a', 40), 'cacheable' => true, 'bytes' => PG_PAGE_CACHE_MAX_BYTES + 1,
		'max_bytes' => PG_PAGE_CACHE_FEED_MAX_BYTES)), 'a shop\'s feed is longer than a page');
}

// One process a request: the router's lookup, then what get_page.php calls.
function page_cache_feed_run(array $ask)
{
	return pg_test_php_run('$ask = ' . var_export($ask + array('uri' => '/episodes?rss=true', 'page' => 'episodes', 'access' => 'public',
		'cookies' => array(), 'personal' => '', 'store' => null, 'newest' => 100, 'listed' => false, 'ttl' => 300, 'generation' => 987654321,
		'groups' => array(), 'age' => 0, 'signed_in' => false, 'method' => 'GET'), true) . ';' . <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('PAGE_CACHE_TTL', $ask['ttl']);
define('PATH', '/');
define('REQUEST_URL', $ask['uri']);
define('USER_LOGGED_IN', $ask['signed_in']);
date_default_timezone_set('UTC');
ob_start();
http_response_code(200);
$_SERVER['REQUEST_METHOD'] = $ask['method'];
$_SERVER['REQUEST_URI'] = $ask['uri'];
$_SERVER['HTTP_HOST'] = 'example.com';
$_SERVER['REQUEST_TIME'] = time() - $ask['age'];
parse_str((string) parse_url($ask['uri'], PHP_URL_QUERY), $_GET);
$_GET['page'] = $ask['page'];
$_COOKIE = $ask['cookies'];
$_SESSION = array('software' => array('visitor_id' => '7'));
function e($text) { return addslashes($text); }
function db_values($sql) { global $ask; return $ask['groups']; }
require $pg_dir . '/includes/fn/sign_in_cookie.php';
require $pg_dir . '/includes/fn/page_cache.php';
$lookup = pg_page_cache_lookup(array('page_cache_generation' => $ask['generation'], 'hostname' => 'example.com', 'version' => '1'),
	$_SERVER, $_COOKIE, $ask['uri'], time());
if ($lookup['state'] === 'miss') {
	define('PG_PAGE_CACHE_KEY', $lookup['key']);
	define('PG_PAGE_CACHE_GENERATION', $lookup['generation']);
}
$read = pg_page_cache_feed_read($ask['access']);
if ($ask['store'] !== null) {
	if ($ask['personal'] !== '') { pg_page_cache_personal($ask['personal']); }
	pg_page_cache_feed_store($ask['store'], $ask['newest'], 5, 'episodes', $ask['access'], $ask['listed']);
}
if (!empty($ask['clean'])) { pg_page_cache_remove_tree(pg_page_cache_directory() . '/g' . $ask['generation'], time() + 5); }
$noise = ob_get_clean();
echo json_encode(array('state' => $lookup['state'], 'read' => $read)) . $noise;
PHP
	);
}

function test_page_cache_feed_requests()
{
	$feed = '<rss><channel><item>1</item></channel></rss>';
	$first = page_cache_feed_run(array('store' => $feed));

	if ($first === null) {
		return;
	}

	try {
		pg_assert_same(array('state' => 'miss', 'read' => null), $first, 'the first reader: built');
		$kept = array('state' => 'miss', 'read' => array('body' => $feed, 'newest' => 100));
		pg_assert_same($kept, page_cache_feed_run(array()), 'the next one: the kept feed, never sent by the router');
		pg_assert_same($kept, page_cache_feed_run(array('method' => 'HEAD')), 'HEAD');
		pg_assert_same(null, page_cache_feed_run(array('generation' => 987654322))['read'], 'something was saved');
		pg_assert_same(null, page_cache_feed_run(array('access' => 'private'))['read'], 'a private folder');
		pg_assert_same(null, page_cache_feed_run(array('signed_in' => true))['read'], 'a signed-in reader');
		pg_assert_same(null, page_cache_feed_run(array('cookies' => array('pg_nc' => '1')))['read'], 'a session of somebody');
		pg_assert_same(null, page_cache_feed_run(array('uri' => '/en/episodes?rss=true'))['read'], 'another language');
		pg_assert_same(null, page_cache_feed_run(array('ttl' => 0))['read'], 'the page cache off');

		// Kept again, by a request that began longer ago than the lifetime.
		page_cache_feed_run(array('store' => $feed . ' ', 'generation' => 987654322, 'age' => 301));
		pg_assert_same(null, page_cache_feed_run(array('generation' => 987654322))['read'], 'never older than the lifetime');

		foreach (array(
			'a teaser' => array('personal' => 'teaser'),
			'the viewer\'s records' => array('personal' => 'viewer'),
			'no item' => array('store' => '<rss></rss>'),
			'another spelling' => array('uri' => '/Episodes?rss=true', 'page' => 'Episodes'),
			'a made-up part' => array('uri' => '/episodes/x?rss=true', 'page' => 'episodes/x'),
			'a group in another spelling' => array('uri' => '/episodes/shoes?rss=true', 'page' => 'episodes/shoes', 'groups' => array('Shoes')),
			'a list the page does not carry' => array('uri' => '/episodes?list=9&rss=true'),
		) as $why => $ask) {
			$ask['generation'] = 987654323;
			page_cache_feed_run($ask + array('store' => $feed));
			pg_assert_same(null, page_cache_feed_run(array('store' => null) + $ask)['read'], $why);
		}

		foreach (array(
			'a group\'s feed' => array('uri' => '/episodes/Shoes?rss=true', 'page' => 'episodes/Shoes', 'groups' => array('Shoes')),
			'a list of the page' => array('uri' => '/episodes?list=9&rss=true', 'listed' => true),
			'sent without validators' => array('newest' => null),
		) as $why => $ask) {
			page_cache_feed_run($ask + array('store' => $feed, 'generation' => 987654323));
			$read = page_cache_feed_run($ask + array('generation' => 987654323))['read'];
			pg_assert_same(array('body' => $feed, 'newest' => array_key_exists('newest', $ask) ? null : 100), $read, $why);
		}
	} finally {
		foreach (array(987654321, 987654322, 987654323) as $generation) {
			page_cache_feed_run(array('generation' => $generation, 'clean' => true));
		}
	}
}

// get_page.php looks for the kept feed only after the access rules and the
// visit, and leaves its bytes alone.
function test_page_cache_feed_wiring()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/get_page.php');
	$read = strpos($source, 'pg_page_cache_feed_read($access_control_type)');
	pg_assert_true($read > strpos($source, 'init_tracking();') && $read > strpos($source, 'pg_course_gate('), 'after the visit and the gates');
	pg_assert_true(strpos($source, 'pg_page_cache_feed_store($content') > strpos($source, '$content = pg_version_assets($content);'), 'kept as it is sent');
	pg_assert_true(strpos($source, 'pg_page_cache_feed_store($content') < strpos($source, 'pg_feed_conditional_answer($content'), 'before the 304');
	pg_assert_contains("function_exists('pg_tr_finalize') && empty(\$pg_feed_kept)", $source);
	pg_assert_contains("function_exists('pg_version_assets') && empty(\$pg_feed_kept)", $source);
	pg_assert_same(3, preg_match_all("/pg_page_cache_personal\('(?:teaser|viewer)'\)/", $source), 'the classic list names what asks the viewer');
	pg_assert_same(2, preg_match_all("/pg_page_cache_personal\('(?:teaser|viewer)'\)/",
		file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets.php')), 'the designed list too');
}
