<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the 404 log (includes/fn/not_found_log.php): the name an address
 * is logged under, the referrer kept, which requests are logged and as whom,
 * the WHERE of the list, the address that opens the short link screen for a
 * redirect, and the places a 404 hands the request to the log. The runner has
 * no connection: the table reads as missing and nothing is written.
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

function not_found_log_test_source($relative)
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $relative);
}

// escape() reads db::$con; without a connection it falls back to addslashes().
function not_found_log_test_db_stub()
{
	if (!class_exists('db')) {
		class db
		{
			public static $con;
		}
	}
}

// A request that is logged as a visitor, with one key changed.
function not_found_log_test_request($change = array())
{
	return array_merge(array(
		'method' => 'GET',
		'rendering' => false,
		'name' => 'eski-sayfa',
		'live_page' => false,
		'prefetch' => false,
		'waf_rule' => '',
		'automated' => false,
		'verified_crawler' => false,
	), $change);
}

function test_not_found_log_name_is_the_stored_form_of_a_short_link_name()
{
	pg_assert_same('eski-sayfa', pg_not_found_log_name('eski-sayfa'), 'a plain name');
	pg_assert_same('blog/eski-yazi', pg_not_found_log_name('/blog//eski-yazi/'), 'no / at the ends, one between parts');
	pg_assert_same('Eski_Sayfa', pg_not_found_log_name('Eski Sayfa'), 'a space as _');
	pg_assert_same('ürünler/çanta', pg_not_found_log_name('ürünler/çanta'), 'letters of any language');
	pg_assert_same('wp-login.php', pg_not_found_log_name('wp-login.php'), 'a file name is a name');
	pg_assert_same(str_repeat('a', 191), pg_not_found_log_name(str_repeat('a', 191)), 'as long as short_links.name');
}

function test_not_found_log_name_leaves_out_what_no_short_link_can_be()
{
	pg_assert_same('', pg_not_found_log_name(''), 'the home page');
	pg_assert_same('', pg_not_found_log_name('/'), 'only slashes');
	pg_assert_same('', pg_not_found_log_name(str_repeat('a', 192)), 'longer than the column');
	pg_assert_same('', pg_not_found_log_name('eski*'), 'a star would make a pattern');
	pg_assert_same('', pg_not_found_log_name('100%'), 'a character outside the name rule');
	pg_assert_same('', pg_not_found_log_name("<script>"), 'markup');
	pg_assert_same('', pg_not_found_log_name('a/../b'), 'a part a browser resolves');
	pg_assert_same('', pg_not_found_log_name("\xff\xfe"), 'not UTF-8');
	pg_assert_same('', pg_not_found_log_name(array('x')), 'not a string');
}

function test_not_found_log_name_leaves_out_the_software_directory()
{
	pg_assert_same('', pg_not_found_log_name('pinegrap/missing.php', 'pinegrap'), 'a panel address');
	pg_assert_same('', pg_not_found_log_name('Pinegrap/x', 'pinegrap'), 'whatever its case');
	pg_assert_same('', pg_not_found_log_name('pinegrap', '/pinegrap/'), 'the directory itself');
	pg_assert_same('pinegrap-blog', pg_not_found_log_name('pinegrap-blog', 'pinegrap'), 'a name that only starts like it');
	pg_assert_same('pinegrap/x', pg_not_found_log_name('pinegrap/x', ''), 'no software directory given');
}

function test_not_found_log_name_skips_a_language_directory()
{
	// A short link cannot take a name under a language directory
	// (check_name_availability()), and the router only knows a prefix in lower
	// case, so /EN/menu came here as a 404 nobody could redirect.
	pg_assert_same('', pg_not_found_log_name('EN/menumuz', '', array('en', 'pt-br')), 'a prefix in capitals');
	pg_assert_same('', pg_not_found_log_name('En/x', '', array('en')), 'in mixed case');
	pg_assert_same('', pg_not_found_log_name('PT-BR', '', array('en', 'pt-br')), 'the prefix alone');
	pg_assert_same('english/x', pg_not_found_log_name('english/x', '', array('en')), 'a name that only starts like it');
	pg_assert_same('en.png', pg_not_found_log_name('en.png', '', array('en')), 'a file name');
	pg_assert_same('EN/x', pg_not_found_log_name('EN/x', '', array()), 'no language');
	pg_assert_true(pg_not_found_log_reserved('EN/menumuz', array('en')), 'reserved');
	pg_assert_true(!pg_not_found_log_reserved('menumuz/en', array('en')), 'only the first part counts');
}

function test_not_found_log_referrer_keeps_scheme_host_and_path()
{
	pg_assert_same('https://www.google.com/search', pg_not_found_log_referrer('https://WWW.Google.com/search?q=gizli#x'), 'query and fragment go, host in lower case');
	pg_assert_same('http://example.com/', pg_not_found_log_referrer('http://example.com'), 'no path is the root');
	pg_assert_same('https://example.com:8443/a/b', pg_not_found_log_referrer('https://example.com:8443/a/b'), 'a port stays');
	pg_assert_same('https://example.com/ürün', pg_not_found_log_referrer('https://example.com/ürün'), 'letters stay as they came');
	pg_assert_same(512, mb_strlen(pg_not_found_log_referrer('https://example.com/' . str_repeat('ç', 600)), 'UTF-8'), 'at most 512 characters, not cut inside a letter');
}

function test_not_found_log_referrer_refuses_what_is_no_web_address()
{
	pg_assert_same('', pg_not_found_log_referrer(''), 'none');
	pg_assert_same('', pg_not_found_log_referrer('android-app://com.google.android.gm/'), 'an app');
	pg_assert_same('', pg_not_found_log_referrer('javascript:alert(1)'), 'a script');
	pg_assert_same('', pg_not_found_log_referrer('/relative/path'), 'no host');
	pg_assert_same('', pg_not_found_log_referrer("https://example.com/a\x01b"), 'a control character');
	pg_assert_same('', pg_not_found_log_referrer("https://example.com/\xff"), 'not UTF-8');
	pg_assert_same('', pg_not_found_log_referrer(array('https://example.com/')), 'not a string');
}

// The shared check of includes/fn/speculation.php.
function test_not_found_log_prefetch()
{
	pg_assert_true(pg_request_is_prefetch(array('HTTP_SEC_PURPOSE' => 'prefetch;prerender')), 'speculation rules');
	pg_assert_true(pg_request_is_prefetch(array('HTTP_PURPOSE' => 'Prefetch')), 'the older header, any case');
	pg_assert_true(pg_request_is_prefetch(array('HTTP_X_PURPOSE' => 'preview, prefetch')), 'X-Purpose');
	pg_assert_true(pg_request_is_prefetch(array('HTTP_X_MOZ' => 'prefetch')), 'Firefox');
	pg_assert_true(!pg_request_is_prefetch(array('HTTP_SEC_FETCH_MODE' => 'navigate')), 'a click');
	pg_assert_true(!pg_request_is_prefetch(array()), 'no header');
	pg_assert_true(!pg_request_is_prefetch(array('HTTP_PURPOSE' => array('prefetch'))), 'a list is no header');
	pg_assert_false(function_exists('pg_not_found_log_is_prefetch'), 'one check, not two');
}

function test_not_found_log_decides_who_is_logged()
{
	pg_assert_same('visitor', pg_not_found_log_decide(not_found_log_test_request()), 'a person');
	pg_assert_same('visitor', pg_not_found_log_decide(not_found_log_test_request(array('method' => 'head'))), 'HEAD, as for the patterns');
	pg_assert_same('', pg_not_found_log_decide(not_found_log_test_request(array('method' => 'POST'))), 'a form posted to a missing address');
	pg_assert_same('', pg_not_found_log_decide(not_found_log_test_request(array('rendering' => true))), 'a page drawn inside another request');
	pg_assert_same('', pg_not_found_log_decide(not_found_log_test_request(array('name' => ''))), 'no name a short link can have');
	pg_assert_same('', pg_not_found_log_decide(not_found_log_test_request(array('live_page' => true))), 'a record named in the query string of a page that is there');
	pg_assert_same('visitor', pg_not_found_log_decide(not_found_log_test_request(array('live_page' => true, 'name' => 'magaza/eski-urun'))), 'an item under a page that is there');
	pg_assert_same('', pg_not_found_log_decide(not_found_log_test_request(array('prefetch' => true))), 'a prefetch');
	pg_assert_same('', pg_not_found_log_decide(not_found_log_test_request(array('waf_rule' => 'sqli-1'))), 'a request the firewall logged');
	pg_assert_same('', pg_not_found_log_decide(not_found_log_test_request(array('automated' => true))), 'a bot');
	pg_assert_same('crawler', pg_not_found_log_decide(not_found_log_test_request(array('automated' => true, 'verified_crawler' => true))), 'a crawler the firewall verified');
	pg_assert_same('visitor', pg_not_found_log_decide(not_found_log_test_request(array('verified_crawler' => true))), 'verified means nothing for a person');
	pg_assert_same('visitor', pg_not_found_log_decide(array('name' => 'x')), 'missing keys are the plain request');
}

// A one-time link's address is its token: a link whose page was deleted or
// sits in the Recycle Bin answers 404, and its token must not be kept where
// the panel, the dashboard and GET /seo/not-found show it.
function test_not_found_log_leaves_out_a_one_time_link_token()
{
	$token = rtrim(strtr(base64_encode(str_repeat("\x9b", 32)), '+/', '-_'), '=');

	pg_assert_same(43, strlen($token));
	pg_assert_true(pg_not_found_log_token_shaped($token), 'a token is 43 URL-safe base64 characters');
	pg_assert_false(pg_not_found_log_token_shaped($token . 'a'), 'one more character is a name');
	pg_assert_false(pg_not_found_log_token_shaped(substr($token, 1)), 'one less is a name');
	pg_assert_false(pg_not_found_log_token_shaped('blog/' . substr($token, 5)), 'a / is no token');
	pg_assert_false(pg_not_found_log_token_shaped(str_repeat('ı', 43)), 'only ASCII letters');
	pg_assert_same('', pg_not_found_log_decide(not_found_log_test_request(array('name' => $token, 'token' => true))), 'a short link token is not logged');
	pg_assert_same('visitor', pg_not_found_log_decide(not_found_log_test_request(array('name' => $token, 'token' => false))), 'a name of that shape no link has is');

	$source = not_found_log_test_source('includes/fn/not_found_log.php');
	pg_assert_contains("token_hash = ?", $source, 'the mark asks the hash, as the router does');
	pg_assert_contains('pg_not_found_log_token_rows_sql()', $source, 'the sweep removes token rows recorded before');
	pg_assert_contains('SHA2(not_found_log.path, 256)', pg_not_found_log_token_rows_sql(), 'rows matched by the hash of their path');
	pg_assert_contains("short_links.name = ''", pg_not_found_log_token_rows_sql(), 'only a token link, as the router reads one');
}

// /blog/live-post/ answers 404 where /blog/live-post answers: the stored form
// drops the /, and a short link under it would take the live post over.
function test_not_found_log_leaves_out_a_slash_variant_of_a_live_address()
{
	pg_assert_same('', pg_not_found_log_decide(not_found_log_test_request(array('name' => 'blog/canli-yazi', 'reshaped' => true, 'live_page' => true))), 'a page took part of the address');
	pg_assert_same('', pg_not_found_log_decide(not_found_log_test_request(array('name' => 'sepet', 'reshaped' => true, 'page_answers' => true))), 'a page has the name');
	pg_assert_same('visitor', pg_not_found_log_decide(not_found_log_test_request(array('name' => 'eski-sayfa', 'reshaped' => true))), 'an old address with a / at the end that nothing answers');
	pg_assert_same('visitor', pg_not_found_log_decide(not_found_log_test_request(array('name' => 'magaza/eski-urun', 'live_page' => true))), 'an item under a live page, asked as it is stored');
	pg_assert_same('visitor', pg_not_found_log_decide(not_found_log_test_request(array('page_answers' => true))), 'page_answers counts only for a reshaped name');
}

// /blog/post/ under a live page blog: recorded only when the lookup that
// decides whether /blog/post answers finds no item of that name (#15094); a
// page type with no such lookup keeps it out, as before.
function test_not_found_log_slash_variant_under_a_live_page_asks_the_item_lookup()
{
	$request = array('name' => 'blog/eski-yazi', 'reshaped' => true, 'live_page' => true);

	pg_assert_same('', pg_not_found_log_decide(not_found_log_test_request($request + array('item_named' => true))), 'an item has the name: the slash variant of a live address');
	pg_assert_same('visitor', pg_not_found_log_decide(not_found_log_test_request($request + array('item_named' => false))), 'no item has the name: an old address');
	pg_assert_same('', pg_not_found_log_decide(not_found_log_test_request($request + array('item_named' => null))), 'a page type with no lookup: left out');
	pg_assert_same('', pg_not_found_log_decide(not_found_log_test_request($request)), 'no lookup asked: left out');
	pg_assert_same('', pg_not_found_log_decide(not_found_log_test_request($request + array('item_named' => false, 'page_answers' => true))), 'a page has the name all the same');
	pg_assert_same('visitor', pg_not_found_log_decide(not_found_log_test_request(array('name' => 'blog/eski-yazi', 'live_page' => true, 'item_named' => true))), 'not reshaped: the item answer plays no part');
	pg_assert_same('', pg_not_found_log_decide(not_found_log_test_request($request + array('item_named' => false, 'method' => 'POST'))), 'the other rules still apply');

	pg_assert_true(pg_not_found_log_asks_item('blog/eski-yazi', true, true), 'reshaped under a live page: ask the lookup');
	pg_assert_true(!pg_not_found_log_asks_item('blog/eski-yazi', false, true), 'not reshaped: no query');
	pg_assert_true(!pg_not_found_log_asks_item('eski-sayfa', true, false), 'no live page: no query');
	pg_assert_true(!pg_not_found_log_asks_item('blog', true, true), 'no item part: no query');
	pg_assert_true(!pg_not_found_log_asks_item('', true, true), 'no name: no query');

	pg_assert_same('form_record', pg_not_found_log_item_lookup('form list view'), 'a classic form list view looks its records up by address name');
	pg_assert_same('', pg_not_found_log_item_lookup('standard'), 'a page built in the visual editor has no shared lookup');
	pg_assert_same('', pg_not_found_log_item_lookup('catalog detail'), 'a catalog page answers an unknown item itself');
}

// The lookup reads what get_page.php's form list view case reads, with db_q()
// (it runs inside output_error()), and the mark asks it only after the
// decision without it would record the request.
function test_not_found_log_item_lookup_follows_the_form_list_address()
{
	$source = not_found_log_test_source('includes/fn/not_found_log.php');
	$start = strpos($source, 'function pg_not_found_log_item_named(');
	pg_assert_true($start !== false, 'the lookup is there');
	$body = substr($source, $start, strpos($source, "\n}\n", $start) - $start);

	pg_assert_true(strpos($body, "form_list_view_pages.collection = 'a'") !== false, 'the list of collection a, as get_page.php');
	pg_assert_true(strpos($body, 'FROM forms') !== false && strpos($body, 'address_name = ?') !== false, 'a record by address name');
	pg_assert_true(strpos($body, 'FROM form_old_address') !== false, 'a name a record had before is sent on, so it answers');
	pg_assert_true(strpos($body, 'db_item(') === false && strpos($body, 'db_value(') === false, 'no helper that ends in output_error()');

	$start = strpos($source, 'function pg_not_found_log_mark(');
	$body = substr($source, $start, strpos($source, "\n}\n", $start) - $start);
	pg_assert_true(preg_match('/\(\$class !== \'\'\) && pg_not_found_log_asks_item\(/', $body) === 1, 'the lookup waits for a request that would be recorded');
}

// A form item view or calendar event view page may have a / in its own name
// (docs/form-view): /docs/form-view?r=bad is a record named in the query
// string of a page that is there, as /blog?r=bad is.
function test_not_found_log_leaves_out_a_live_page_whose_name_has_a_slash()
{
	pg_assert_same('', pg_not_found_log_decide(not_found_log_test_request(array('name' => 'docs/form-view', 'live_page' => true, 'page_answers' => true))), 'the live page has the name');
	pg_assert_same('visitor', pg_not_found_log_decide(not_found_log_test_request(array('name' => 'magaza/eski-urun', 'live_page' => true, 'page_answers' => false))), 'an item under a live page');
	pg_assert_true(pg_not_found_log_asks_named('docs/form-view', false, true), 'a live page and a name with a /: ask whether a page has it');
	pg_assert_true(!pg_not_found_log_asks_named('blog', false, true), 'a live page and a name without a /: left out without a query');
	pg_assert_true(!pg_not_found_log_asks_named('blog/yazi', true, true), 'reshaped at a live page: left out without a query');
	pg_assert_true(pg_not_found_log_asks_named('sepet', true, false), 'reshaped with no live page: ask');
	pg_assert_true(!pg_not_found_log_asks_named('eski-sayfa', false, false), 'as asked with no live page: no query');
	pg_assert_true(!pg_not_found_log_asks_named('', true, false), 'no name: no query');
}

// /handbook.pdf/ answers 404 where /handbook.pdf is a file: the stored form
// drops the /, and no short link can take a file's name, so the row could
// never be fixed. The named lookup asks the files too.
function test_not_found_log_named_lookup_asks_pages_and_files()
{
	$source = not_found_log_test_source('includes/fn/not_found_log.php');
	$start = strpos($source, 'function pg_not_found_log_page_named(');
	$body = substr($source, $start, strpos($source, "\n}\n", $start) - $start);

	pg_assert_true(strpos($body, 'FROM page WHERE page_name = ?') !== false, 'a page has the name');
	pg_assert_true(strpos($body, 'FROM files WHERE name = ?') !== false, 'a file has the name');
}

function test_not_found_log_ai_fetcher_is_no_search_engine()
{
	if (!function_exists('waf_ai_bots')) {
		return;
	}

	pg_assert_true(pg_not_found_log_ai_fetcher('Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko; compatible; ChatGPT-User/1.0; +https://openai.com/bot)'), 'ChatGPT-User fetches for a person');
	pg_assert_true(pg_not_found_log_ai_fetcher('Mozilla/5.0 (compatible; Claude-User/1.0; +Claude-User@anthropic.com)'), 'Claude-User too');
	pg_assert_true(!pg_not_found_log_ai_fetcher('Mozilla/5.0 (compatible; OAI-SearchBot/1.0; +https://openai.com/searchbot)'), 'an AI search crawler is a crawler');
	pg_assert_true(!pg_not_found_log_ai_fetcher('Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)'), 'Googlebot');
	pg_assert_true(!pg_not_found_log_ai_fetcher('Mozilla/5.0 (X11; Linux x86_64) Chrome/130.0'), 'a person');
}

function test_not_found_log_where()
{
	not_found_log_test_db_stub();

	pg_assert_same("last_seen >= '1000'", pg_not_found_log_where(array('since' => 1000)), 'the retention period always');
	pg_assert_same("last_seen >= '1000' AND hit_count > crawler_hits", pg_not_found_log_where(array('since' => 1000, 'who' => 'visitors')), 'visitors');
	pg_assert_same("last_seen >= '1000' AND crawler_hits > 0", pg_not_found_log_where(array('since' => 1000, 'who' => 'crawlers')), 'crawlers');
	pg_assert_same("last_seen >= '0'", pg_not_found_log_where(array('who' => "x' OR 1=1")), 'an unknown filter is no filter');
	pg_assert_same("last_seen >= '0' AND (path LIKE '%100\\\\%\\\\_x%')", pg_not_found_log_where(array('search' => ' 100%_x ')), 'a search for % and _ as text');
	pg_assert_same("last_seen >= '0' AND (path LIKE '%a\\'b%')", pg_not_found_log_where(array('search' => "a'b")), 'a quote is escaped');
	pg_assert_same("last_seen >= '0'", pg_not_found_log_where(array('search' => array('x'))), 'a list is no search');
	pg_assert_same(191 + strlen("last_seen >= '0' AND (path LIKE '%%')"), strlen(pg_not_found_log_where(array('search' => str_repeat('a', 300)))), 'a search no longer than the column');
	pg_assert_same("last_seen >= '0' AND (path LIKE '%ığdır%')", pg_not_found_log_where(array('search' => '/ığdır', 'turkish' => '')), 'the address as the list shows it, with its leading /');
	pg_assert_same("last_seen >= '0' AND (path LIKE '%ığdır%')", pg_not_found_log_where(array('search' => 'https://example.com/ığdır/?utm=x', 'turkish' => '')), 'a full address pasted from the browser');
	pg_assert_same("last_seen >= '0' AND (path LIKE '%blog/eski\\\\_yazi%')", pg_not_found_log_where(array('search' => '/blog/eski yazi/')), 'in the stored form');
	pg_assert_same("last_seen >= '0'", pg_not_found_log_where(array('search' => '/')), 'only a slash is no search');
	$turkish = pg_not_found_log_where(array('search' => 'KISA', 'turkish' => 'utf8mb4'));
	pg_assert_true(strpos($turkish, "CONVERT(path USING utf8mb4) COLLATE utf8mb4_turkish_ci LIKE '%KISA%'") !== false, 'KISA finds kısa under the Turkish rule');
	pg_assert_true(strpos($turkish, "LIKE '%kisa%'") !== false, 'and the folded spelling');
	pg_assert_true(strpos(pg_not_found_log_where(array('search' => 'IĞDIR', 'turkish' => 'utf8mb4')), 'utf8mb4_turkish_ci') !== false, 'IĞDIR finds ığdır');
	pg_assert_same("last_seen >= '0' AND (path LIKE '%a?b%')", pg_not_found_log_where(array('search' => 'a%3Fb')), 'a ? in the value is no placeholder');
	pg_assert_same(1000 - (90 * 86400), pg_not_found_log_since(1000), 'ninety days');
}

// Who asked, as the log's filter and the dashboard card read it.
function test_not_found_log_who_sql()
{
	pg_assert_same('hit_count > crawler_hits', pg_not_found_log_who_sql('visitors'));
	pg_assert_same('crawler_hits > 0', pg_not_found_log_who_sql('crawlers'));
	pg_assert_same('', pg_not_found_log_who_sql(''), 'everyone');
	pg_assert_same('', pg_not_found_log_who_sql(array('visitors')), 'a list is no filter');
	pg_assert_same('', pg_not_found_log_who_sql("x' OR 1=1"), 'an unknown value is no filter');
}

function test_not_found_log_redirect_url_fills_the_short_link_screen()
{
	pg_assert_same('add_short_link.php?name=eski-sayfa&redirect_code=301', pg_not_found_log_redirect_url('eski-sayfa'), 'name and answer');
	pg_assert_same('add_short_link.php?name=blog%2F%C3%BCr%C3%BCn_a%26b&redirect_code=301', pg_not_found_log_redirect_url('blog/ürün_a&b'), 'encoded, & inside the name stays the name');
	pg_assert_same('add_short_link.php?name=x&redirect_code=301&send_to=%2Fpinegrap%2Fview_not_found_log.php%3Fq%3D%2Fwp-', pg_not_found_log_redirect_url('x', '/pinegrap/view_not_found_log.php?q=/wp-'), 'the filtered log rides along as send_to');
	pg_assert_same('add_short_link.php?name=x&redirect_code=301', pg_not_found_log_redirect_url('x', ''), 'no send_to when none is given');
}

function test_not_found_log_short_link_notice_goes_where_the_save_lands()
{
	pg_assert_same('view_not_found_log', pg_short_link_return_form('/pinegrap/view_not_found_log.php?who=crawlers&q=%2Fwp-'), 'back to the log: its notices');
	pg_assert_same('view_not_found_log', pg_short_link_return_form('/pinegrap/view_not_found_log.php'), 'the bare log too');
	pg_assert_same('view_short_links', pg_short_link_return_form('/pinegrap/view_short_links.php'), 'the short link list');
	pg_assert_same('view_short_links', pg_short_link_return_form(''), 'no send_to');
	pg_assert_same('view_short_links', pg_short_link_return_form('/pinegrap/x.php?send_to=view_not_found_log.php'), 'only the path counts');
}

function test_not_found_log_takes_its_turn_at_every_404_that_tries_the_patterns()
{
	$core = not_found_log_test_source('includes/fn/core.php');

	pg_assert_same(2, substr_count($core, "pg_short_link_not_found();\n        pg_not_found_log_mark();"), 'output_error() and error() log after the patterns had their chance');
	pg_assert_contains("pg_short_link_not_found();\n        pg_not_found_log_mark();", not_found_log_test_source('includes/fn/widgets.php'), 'and pg_sw_item_missing()');
	pg_assert_contains("require_once(PG_FUNCTIONS_DIR . '/includes/fn/not_found_log.php');", not_found_log_test_source('functions.php'), 'loaded with the other modules');

	$job = not_found_log_test_source('job.php');

	pg_assert_contains('pg_not_found_log_sweep_due() && pg_not_found_log_sweep_due()', str_replace("function_exists('pg_not_found_log_sweep_due')", 'pg_not_found_log_sweep_due()', $job), 'the general job sweeps it daily');
	pg_assert_contains("upgrade_2026_11_0_not_found_log();          // 11.0.30", not_found_log_test_source('includes/migrations/2026.11.0.php'), 'the step is called');
	pg_assert_contains("'not_found_log',", not_found_log_test_source('install/index.php'), 'a reinstall drops the table with the others');
}

function test_not_found_log_waits_for_the_upgrade()
{
	pg_assert_true(!pg_not_found_log_ready(), 'no table without a connection');
	pg_assert_same(false, pg_not_found_log_sweep_due(), 'nothing to sweep');
	pg_assert_same(0, pg_not_found_log_sweep(), 'and nothing removed');
}

function test_not_found_log_screen_and_the_short_link_screen_it_opens()
{
	$screen = not_found_log_test_source('view_not_found_log.php');

	pg_assert_contains("validate_area_access(\$user, 'manager');", $screen, 'managers and up, as the short link screens');
	pg_assert_contains('validate_token_field();', $screen, 'delete and clear check the token');
	$list = not_found_log_test_source('includes/fn/not_found_log_list.php');

	pg_assert_contains('pg_not_found_log_since()', $list, 'the list shows the retention period only');
	pg_assert_contains('pg_not_found_log_redirect_url($path, $log_url)', $list, 'each row opens the short link screen, coming back to the filtered log');
	pg_assert_contains("'&send_to=' . urlencode(\$log_url)", $list, 'Edit comes back to the filtered log');
	pg_assert_contains('<form id="pg-404-delete-form" method="post" action="\' . h($log_url) . \'"', $screen, 'removing an address posts the filter along');
	pg_assert_contains('go($log_url);', $screen, 'and lands on the filtered log');
	pg_assert_contains("pg_log_clear_item('view_not_found_log.php', ", $screen, 'Clear Log keeps the bare address');
	pg_assert_true(preg_match('#<tr[^>]*>(?:(?!</tr>).)*<form#s', $screen) !== 1, 'no form inside a table row');

	$add = not_found_log_test_source('add_short_link.php');

	pg_assert_contains("\$liveform->assign_field_value('name', pg_short_link_name_from_address(\$_GET['name']));", $add, 'the name is read as a pasted address is');
	pg_assert_contains("in_array((int) \$_GET['redirect_code'], pg_short_link_answer_codes(), true)", $add, 'only an answer the screen offers');
	pg_assert_contains("(\$liveform->get_field_value('name') == '')", $add, 'a form already filled in keeps its values');

	foreach (array('add_short_link.php', 'edit_short_link.php') as $file) {
		$source = not_found_log_test_source($file);

		pg_assert_contains("'cancel'=>array('enable'=>'true','url'=>pg_send_to_url('view_short_links.php'))", $source, $file . ': the arrow goes where Save goes');
		pg_assert_contains('<input type="hidden" name="send_to" value="\' . h(pg_send_to_url(\'\')) . \'">', $source, $file . ': send_to rides the POST');
		pg_assert_contains("new liveform(pg_short_link_return_form(pg_send_to_url('')))", $source, $file . ': the notice waits on the screen it lands on');
		pg_assert_true(strpos($source, "SOFTWARE_DIRECTORY . '/view_short_links.php');") === false, $file . ': no save lands on the bare list');
		pg_assert_contains("header('Location: ' . URL_SCHEME . HOSTNAME . pg_send_to_url(PATH . SOFTWARE_DIRECTORY . '/view_short_links.php'));", $source, $file . ': Save goes to send_to first');
		pg_assert_true(strpos($source, "'?id=' . \$liveform->get_field_value('id'));") === false, $file . ': a refused save keeps send_to');
	}
}

// A short link in the Recycle Bin does not answer: router.php goes on to the
// page lookup and then to the * patterns. A page, a file or a live pattern
// that has the name answers it, and the row says so instead of the bin.
function test_not_found_log_binned_link_gives_way_to_what_answers()
{
	$binned = pg_not_found_log_answer_take(null, 'short_link', array('id' => 4, 'recycled' => '1'));

	pg_assert_same(array('state' => 'binned', 'id' => 4), $binned, 'a binned link alone holds the name');
	pg_assert_same(array('state' => 'page', 'id' => 0), pg_not_found_log_answer_take($binned, 'page', array('name' => 'x')), 'a page with the name answers');
	pg_assert_same(array('state' => 'file', 'id' => 0), pg_not_found_log_answer_take($binned, 'file', array('name' => 'x')), 'so does a file');

	$live = pg_not_found_log_answer_take(null, 'short_link', array('id' => 5, 'recycled' => '0'));

	pg_assert_same(array('state' => 'redirect', 'id' => 5), $live, 'a live link');
	pg_assert_same($live, pg_not_found_log_answer_take($live, 'short_link', array('id' => 4, 'recycled' => '1')), 'a live link wins over a binned one of the same name');
	pg_assert_same($live, pg_not_found_log_answer_take($live, 'page', array('name' => 'x')), 'a live link answers before the page');

	$reserved = array('state' => 'reserved', 'id' => 0);

	pg_assert_same($reserved, pg_not_found_log_answer_take($reserved, 'page', array('name' => 'x')), 'a language directory stays one');

	$out = array('a' => $binned, 'b' => $live, 'c' => $reserved, 'd' => array('state' => 'page', 'id' => 0));

	pg_assert_same(array('a', 'e'), pg_not_found_log_pattern_open(array('a', 'b', 'c', 'd', 'e'), $out), 'a pattern is asked for a binned name and for a name nothing answers');
}

// A live short link whose page or file was deleted does not answer either:
// router.php drops it (pg_short_link_destination_gone()) and goes on to the
// page lookup and the * patterns, so the address keeps answering 404. The row
// says the link has nothing to show, not that it handles the address.
function test_not_found_log_link_to_a_deleted_destination_does_not_answer()
{
	$gone = pg_not_found_log_answer_take(null, 'short_link', array('id' => 6, 'recycled' => '0', 'destination_type' => 'page', 'page_name' => null));

	pg_assert_same(array('state' => 'gone', 'id' => 6), $gone, 'a page link whose page was deleted');
	pg_assert_same(array('state' => 'gone', 'id' => 7), pg_not_found_log_answer_take(null, 'short_link', array('id' => 7, 'recycled' => '0', 'destination_type' => 'file', 'file_name' => '')), 'a file link whose file was deleted');
	pg_assert_same(array('state' => 'gone', 'id' => 8), pg_not_found_log_answer_take(null, 'short_link', array('id' => 8, 'recycled' => '0', 'destination_type' => 'product', 'page_name' => '')), 'a product link whose page was deleted');
	pg_assert_same(array('state' => 'redirect', 'id' => 9), pg_not_found_log_answer_take(null, 'short_link', array('id' => 9, 'recycled' => '0', 'destination_type' => 'page', 'page_name' => 'about')), 'a page link whose page is there answers');
	pg_assert_same(array('state' => 'redirect', 'id' => 10), pg_not_found_log_answer_take(null, 'short_link', array('id' => 10, 'recycled' => '0', 'destination_type' => 'url')), 'an address link answers');

	pg_assert_same(array('state' => 'page', 'id' => 0), pg_not_found_log_answer_take($gone, 'page', array('name' => 'x')), 'a page with the name answers');
	pg_assert_same(array('state' => 'file', 'id' => 0), pg_not_found_log_answer_take($gone, 'file', array('name' => 'x')), 'so does a file');

	$binned = array('state' => 'binned', 'id' => 4);

	pg_assert_same($gone, pg_not_found_log_answer_take($binned, 'short_link', array('id' => 6, 'recycled' => '0', 'destination_type' => 'page', 'page_name' => '')), 'the live link is the one to edit, not the binned one');
	pg_assert_same($gone, pg_not_found_log_answer_take($gone, 'short_link', array('id' => 4, 'recycled' => '1')), 'a binned link does not take the name from it');

	pg_assert_same(array('g'), pg_not_found_log_pattern_open(array('g'), array('g' => $gone)), 'a pattern is asked for the name');
}

// A * pattern whose page or file was deleted, or sits in the Recycle Bin,
// gives pg_short_link_location() no address: pg_short_link_not_found()
// returns and the address answers 404. The row says the wildcard is broken,
// not that it answers.
function test_not_found_log_pattern_to_a_deleted_destination_does_not_answer()
{
	pg_assert_same(array('state' => 'pattern', 'id' => 3), pg_not_found_log_pattern_take(array('id' => 3, 'destination_type' => 'page', 'page_id' => 5, 'page_name' => 'about')), 'a pattern to a page that is there');
	pg_assert_same(array('state' => 'pattern', 'id' => 3), pg_not_found_log_pattern_take(array('id' => 3, 'destination_type' => 'url', 'url' => '/new/$1')), 'a pattern to an address');
	pg_assert_same(array('state' => 'gone', 'id' => 3, 'pattern' => true), pg_not_found_log_pattern_take(array('id' => 3, 'destination_type' => 'page', 'page_id' => 5, 'page_name' => null)), 'its page was deleted');
	pg_assert_same(array('state' => 'gone', 'id' => 3, 'pattern' => true), pg_not_found_log_pattern_take(array('id' => 3, 'destination_type' => 'file', 'file_id' => 8, 'file_name' => '')), 'its file was deleted');
	pg_assert_same(array('state' => 'gone', 'id' => 3, 'pattern' => true), pg_not_found_log_pattern_take(array('id' => 3, 'destination_type' => 'page', 'page_id' => 5, 'page_name' => 'pgbin_5_about')), 'its page is in the Recycle Bin');

	$source = not_found_log_test_source('includes/fn/not_found_log.php');

	pg_assert_contains(pg_test_lf('LEFT JOIN files ON short_links.file_id = files.id
            WHERE short_links.is_pattern'), $source, 'the patterns are read with their page and file');

	pg_assert_contains("!empty(\$answer['pattern'])", not_found_log_test_source('includes/fn/not_found_log_list.php'), 'the screen names the broken wildcard');
}

function test_not_found_log_search_keeps_a_long_pasted_address_whole()
{
	not_found_log_test_db_stub();

	// A browser copies a Turkish address percent-encoded: 70 letters of path
	// are some 200 characters, past the column's 191.
	$name = 'kategori/' . str_repeat('ü', 70);
	$pasted = 'https://www.example.com' . (defined('PATH') ? PATH : '/') . 'kategori/' . str_repeat('%C3%BC', 70);

	pg_assert_true(strlen($pasted) > PG_NOT_FOUND_LOG_PATH_MAX, 'the pasted address is longer than a name');
	pg_assert_same($pasted, pg_not_found_log_search_input('  ' . $pasted . ' '), 'read whole, only trimmed');
	pg_assert_contains("'%" . $name . "%'", pg_not_found_log_where(array('search' => pg_not_found_log_search_input($pasted))), 'searched as the name it stands for');

	pg_assert_same('', pg_not_found_log_search_input(array('x')), 'a list is no search');
	pg_assert_same('', pg_not_found_log_search_input(null), 'nothing given');
	pg_assert_same(PG_NOT_FOUND_LOG_SEARCH_INPUT_MAX, mb_strlen(pg_not_found_log_search_input(str_repeat('a', PG_NOT_FOUND_LOG_SEARCH_INPUT_MAX + 10)), 'UTF-8'), 'still bounded');

	$screen = not_found_log_test_source('view_not_found_log.php');

	pg_assert_contains("pg_not_found_log_search_input(\$input['q'] ?? null)", not_found_log_test_source('includes/fn/not_found_log_list.php'), 'the screen reads the search whole');
	pg_assert_contains('maxlength="\' . (int) PG_NOT_FOUND_LOG_SEARCH_INPUT_MAX . \'"', $screen, 'and the box takes a pasted address whole');
}

function test_not_found_log_export_writes_the_address_and_referrer_as_they_are()
{
	$screen = not_found_log_test_source('includes/fn/not_found_log_list.php');

	// The cell shows the state beside the address and cuts a long referrer;
	// the Excel file writes the address alone and the whole referrer.
	pg_assert_contains("'text', PATH . \$path)", $screen, 'the address without its state note');
	pg_assert_contains("'text', \$referrer)", $screen, 'the whole referrer');
}
