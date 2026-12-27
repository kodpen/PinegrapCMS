<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the forms of a page the page cache keeps: a marked form loses its
 * token in the copy (includes/fn/page_cache_forms.php), form_values.php hands
 * it out to the page's own request alone, and a post that came without it from
 * the site's own page changes nothing and is asked for again.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_cache_forms.php');
require_once(PG_FUNCTIONS_DIR . '/waf.php');
require_once(__DIR__ . '/helpers/source_reader.php');

function page_cache_forms_token()
{
	return str_repeat('ab', 32);
}

function page_cache_forms_field()
{
	return '<input type="hidden" name="token" value="' . page_cache_forms_token() . '">';
}

function page_cache_forms_form($attributes = 'data-pg-values="cart" method="post" action="/pinegrap/catalog_detail.php"', $inside = null)
{
	return '<form ' . $attributes . '>' . (($inside === null) ? page_cache_forms_field() : $inside) . '<input name="quantity" value="1"></form>';
}

function page_cache_forms_page($forms)
{
	return '<html><body><p>Shop</p>' . $forms . '<footer>x</footer></body></html>';
}

function page_cache_forms_take($page)
{
	return pg_page_cache_forms_take($page, page_cache_forms_token(), '/pinegrap/', '<script src="s.js"></script>');
}

// Runs one of the doors in a process of its own.
function page_cache_forms_run(array $in)
{
	$out = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/form_values_run.php') . ' ' . escapeshellarg((string) json_encode($in)) . ' 2>&1');
	$answer = json_decode($out, true);

	if (!is_array($answer)) {
		throw new RuntimeException('form_values_run.php: ' . substr($out, 0, 600));
	}

	return $answer;
}

// A browser's own request for the values of a cart form.
function page_cache_forms_request(array $server = array(), array $change = array())
{
	return $change + array('post' => array('forms' => 'cart'),
		'server' => $server + array('REQUEST_METHOD' => 'POST', 'HTTP_HOST' => 'www.example.com', 'HTTP_SEC_FETCH_SITE' => 'same-origin'));
}

// ── The copy ───────────────────────────────────────────────────────────────

function test_page_cache_forms_marked_form_loses_its_token()
{
	$taken = page_cache_forms_take(page_cache_forms_page(page_cache_forms_form() . page_cache_forms_form()));

	pg_assert_same(false, strpos($taken, page_cache_forms_token()), 'no token is left');
	pg_assert_same(2, substr_count($taken, '<input type="hidden" name="token" value="" autocomplete="off"><input type="hidden" name="pg_kept" value="1">'), 'both forms');
	pg_assert_contains('<footer>x</footer><script src="s.js"></script></body>', $taken, 'the script, once, at the end');
	pg_assert_same(1, substr_count($taken, 's.js'));
	pg_assert_contains('<input name="quantity" value="1">', $taken, 'the rest of the form stays');

	$quoted = page_cache_forms_form('onsubmit="return 2 > 1" data-pg-values="cart" class="x" method="POST" action="/pinegrap/catalog_detail.php"');
	pg_assert_same(false, strpos(page_cache_forms_take(page_cache_forms_page($quoted)), page_cache_forms_token()), 'a > inside an attribute');
}

// A token anywhere but in a marked form that posts to its kind's own script
// stays, and with it the page stays out.
function test_page_cache_forms_every_other_token_stays()
{
	foreach (array(
		'no mark' => page_cache_forms_form('method="post" action="/pinegrap/catalog_detail.php"'),
		'a kind nobody named' => page_cache_forms_form('data-pg-values="login" method="post" action="/pinegrap/catalog_detail.php"'),
		'an empty mark' => page_cache_forms_form('data-pg-values="" method="post" action="/pinegrap/catalog_detail.php"'),
		'another script' => page_cache_forms_form('data-pg-values="cart" method="post" action="/pinegrap/index.php"'),
		'another site' => page_cache_forms_form('data-pg-values="cart" method="post" action="https://evil.test/pinegrap/catalog_detail.php"'),
		'another site without a scheme' => page_cache_forms_form('data-pg-values="cart" method="post" action="//evil.test/pinegrap/catalog_detail.php"'),
		'a query' => page_cache_forms_form('data-pg-values="cart" method="post" action="/pinegrap/catalog_detail.php?x=1"'),
		'no action' => page_cache_forms_form('data-pg-values="cart" method="post"'),
		'not a post' => page_cache_forms_form('data-pg-values="cart" action="/pinegrap/catalog_detail.php"'),
		'two tokens' => page_cache_forms_form('data-pg-values="cart" method="post" action="/pinegrap/catalog_detail.php"', page_cache_forms_field() . page_cache_forms_field()),
		'a token in a link of the form' => page_cache_forms_form('data-pg-values="cart" method="post" action="/pinegrap/catalog_detail.php"', page_cache_forms_field() . '<a href="?token=' . page_cache_forms_token() . '">x</a>'),
	) as $label => $form) {
		pg_assert_true(substr_count(page_cache_forms_take(page_cache_forms_page($form)), page_cache_forms_token()) > 0, $label);
	}

	$mixed = page_cache_forms_take(page_cache_forms_page(page_cache_forms_form() . page_cache_forms_form('method="post" action="/pinegrap/index.php"')));
	pg_assert_same(1, substr_count($mixed, page_cache_forms_token()), 'the unmarked one of two');
}

function test_page_cache_forms_untouched_pages_come_back_letter_for_letter()
{
	foreach (array(
		'nothing marked' => page_cache_forms_page(page_cache_forms_form('method="post" action="/pinegrap/index.php"')),
		'no end of the body' => page_cache_forms_form(),
		'a marked form without a token' => page_cache_forms_page(page_cache_forms_form('data-pg-values="cart" method="post" action="/pinegrap/catalog_detail.php"', '')),
		'no form' => page_cache_forms_page('<p>formula</p>'),
	) as $label => $page) {
		pg_assert_same($page, page_cache_forms_take($page), $label);
	}

	$page = page_cache_forms_page(page_cache_forms_form());
	pg_assert_same($page, pg_page_cache_forms_take($page, '', '/pinegrap/', 's'), 'a session without a token');
}

// The tests' process has no page cache, so the setting reads off.
function test_page_cache_forms_off_changes_nothing()
{
	$page = page_cache_forms_page(page_cache_forms_form());

	pg_assert_same(false, pg_page_cache_forms_on());
	pg_assert_same($page, pg_page_cache_forms_taken($page, page_cache_forms_token()));
	pg_assert_same('', pg_form_values_mark('cart'));
}

function test_page_cache_forms_kinds()
{
	pg_assert_same(array('cart' => array('catalog_detail.php', 'stock_notify.php', 'update_currency.php')), pg_form_values_kinds());

	foreach (pg_form_values_kinds() as $scripts) {
		foreach ($scripts as $script) {
			pg_assert_true(is_file(PG_FUNCTIONS_DIR . '/' . $script), $script);
		}
	}
}

// Which renderers mark a form: a new one is named here with its kind.
function test_page_cache_forms_renderers_that_mark()
{
	$found = array();

	foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR, FilesystemIterator::SKIP_DOTS)) as $file) {
		$path = str_replace('\\', '/', substr((string) $file, strlen(PG_FUNCTIONS_DIR) + 1));

		if ((substr($path, -4) !== '.php') || (strpos($path, 'data/') === 0) || ($path === 'includes/fn/page_cache_forms.php')) {
			continue;
		}

		$source = (string) file_get_contents((string) $file);

		if ((strpos($source, 'pg_form_values_mark(') !== false) || (strpos($source, 'data-pg-values') !== false)) {
			$found[] = $path;
		}
	}

	sort($found);
	pg_assert_same(array(
		'includes/fn/widgets_cart.php',
		'includes/fn/widgets_catalog.php',
	), $found);
	pg_assert_same(3, substr_count((string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets_catalog.php'), "pg_form_values_mark('cart')"), 'the card, the product, the back-in-stock form');
	pg_assert_contains("pg_form_values_mark('cart')", pg_test_function_source('pg_sw_currency_form_html'));
}

// ── The gate ───────────────────────────────────────────────────────────────

// The gate asks for the module on every way that calls it, takes the values
// out before it counts the token, and sends a page it refuses as drawn.
function test_page_cache_forms_gate_order()
{
	$apply = pg_test_function_source('pg_page_cache_apply');
	$order = array(
		"require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_cache_forms.php');", 'pg_page_cache_strip_token(', 'pg_page_cache_forms_taken(',
		'pg_page_cache_decide(', 'return $content;', 'return pg_page_cache_back_inject($stripped);');
	$at = -1;

	foreach ($order as $line) {
		$next = strpos($apply, $line, $at + 1);
		pg_assert_true($next !== false, $line);
		$at = $next;
	}
}

// Letting one reason go must not hide the next.
function test_page_cache_forms_every_reason_is_kept()
{
	pg_page_cache_personal('Captcha');
	pg_page_cache_personal('member_price');
	pg_page_cache_personal('captcha');
	$reasons = pg_page_cache_personal_reasons();

	pg_assert_true(in_array('captcha', $reasons, true) && in_array('member_price', $reasons, true), 'both');
	pg_assert_same(array_values(array_unique($reasons)), $reasons, 'each once, a list');
	pg_assert_same($reasons[0], pg_page_cache_personal(), 'the first is the one the header names');
}

// A question form_values.php handed out leaves no form in the session.
function test_page_cache_forms_fetched_question_is_anonymous()
{
	$key = str_repeat('a1', 16);
	$session = array('token' => 'x', 'form_captcha' => array($key => array('answer' => 7, 'issued' => 5, 'form' => '1097/0')));

	pg_assert_true(pg_page_cache_session_anonymous(array('software' => $session)), 'a question alone');
	pg_assert_false(pg_page_cache_session_anonymous(array('software' => $session + array('form_sent' => 1))), 'a form was sent');
	pg_assert_false(pg_page_cache_session_anonymous(array('software' => $session + array('liveforms' => array()))), 'an emptied list of forms');
	pg_assert_false(pg_page_cache_session_anonymous(array('software' => array('form_captcha' => array()))), 'no question');
	pg_assert_false(pg_page_cache_session_anonymous(array('software' => array('form_captcha' => array('x' => array('answer' => 7))))), 'a key that is none');
	pg_assert_false(pg_page_cache_session_anonymous(array('software' => array('form_captcha' => array($key => array('email' => 'x'))))), 'more in a question');
	pg_assert_false(pg_page_cache_session_anonymous(array('software' => $session, 'ecommerce' => array('order_id' => 1))), 'a cart');
}

// Copies made before the setting was turned are old from there on.
function test_page_cache_forms_turning_the_setting_raises_the_generation()
{
	$save = pg_test_function_source('pg_page_cache_forms_save');
	$write = strpos($save, "pg_config_text_save('page_cache_forms'");
	$bump = strpos($save, 'pg_page_cache_bump()');

	pg_assert_true(($write !== false) && ($bump !== false) && ($write < $bump));
}

function test_page_cache_forms_the_values_empty_no_cache()
{
	pg_assert_false(pg_page_cache_request_dirties('POST', '/pinegrap/form_values.php', true, false));
}

// ── The address ────────────────────────────────────────────────────────────

function test_page_cache_forms_kinds_asked()
{
	pg_assert_same(array('cart'), pg_form_values_asked('cart'));
	pg_assert_same(array('cart'), pg_form_values_asked('cart,cart'), 'each once');

	foreach (array('', null, array('cart'), 'login', 'cart,login', 'cart,', ' cart', "cart\n", 'form:12', implode(',', array_fill(0, 11, 'cart'))) as $raw) {
		pg_assert_same(null, pg_form_values_asked($raw), json_encode($raw));
	}
}

function test_page_cache_forms_address_answers_the_page()
{
	$answer = page_cache_forms_run(page_cache_forms_request());

	pg_assert_same(false, $answer['no_session'], 'a session is opened');
	pg_assert_same(array('token' => page_cache_forms_token(), 'forms' => array('cart' => array())), json_decode($answer['body'], true));

	// A browser of before the fetch metadata: Origin alone.
	$old = page_cache_forms_request();
	unset($old['server']['HTTP_SEC_FETCH_SITE']);
	$old['server']['HTTP_ORIGIN'] = 'https://www.example.com';
	pg_assert_contains(page_cache_forms_token(), page_cache_forms_run($old)['body'], 'an old browser');
}

// Refused before the session is opened: nothing of a visitor is there to give.
function test_page_cache_forms_address_refuses_what_is_not_the_page()
{
	$origin = function ($origin) {
		return array('REQUEST_METHOD' => 'POST', 'HTTP_HOST' => 'www.example.com', 'HTTP_ORIGIN' => $origin);
	};

	foreach (array(
		'another site' => array(403, array('server' => array('HTTP_SEC_FETCH_SITE' => 'cross-site') + $origin('https://www.example.com'))),
		'a sibling name' => array(403, array('server' => array('HTTP_SEC_FETCH_SITE' => 'same-site') + $origin('https://shop.example.com'))),
		'typed into the address bar' => array(403, array('server' => array('HTTP_SEC_FETCH_SITE' => 'none') + $origin('https://www.example.com'))),
		'an old browser on another site' => array(403, array('server' => $origin('https://evil.test'))),
		'an old browser on another name of the same installation' => array(403, array('server' => $origin('https://example.com'))),
		'another port' => array(403, array('server' => $origin('https://www.example.com:8443'))),
		'an opaque origin' => array(403, array('server' => $origin('null'))),
		'neither header' => array(403, array('server' => array('REQUEST_METHOD' => 'POST', 'HTTP_HOST' => 'www.example.com'))),
		'a GET' => array(405, array('server' => array('REQUEST_METHOD' => 'GET', 'HTTP_HOST' => 'www.example.com', 'HTTP_SEC_FETCH_SITE' => 'same-origin'))),
	) as $label => $case) {
		$answer = page_cache_forms_run($case[1] + array('post' => array('forms' => 'cart')));
		pg_assert_same($case[0], $answer['status'], $label);
		pg_assert_same(true, $answer['no_session'], $label . ': no session');
		pg_assert_same(true, $answer['init'], $label . ': the firewall still sees it');
		pg_assert_same(false, strpos($answer['body'], 'token'), $label . ': no token');
	}
}

function test_page_cache_forms_address_is_closed_while_the_setting_is_off()
{
	foreach (array('off' => array('setting' => ''), 'another value' => array('setting' => '2'), 'the page cache off' => array('ttl' => 0)) as $label => $change) {
		$answer = page_cache_forms_run(page_cache_forms_request(array(), $change));
		pg_assert_same(404, $answer['status'], $label);
		pg_assert_same(false, strpos($answer['body'], 'token'), $label);
	}

	pg_assert_same(400, page_cache_forms_run(page_cache_forms_request(array(), array('post' => array('forms' => 'login'))))['status'], 'a kind nobody named');
	pg_assert_same(400, page_cache_forms_run(page_cache_forms_request(array(), array('post' => array())))['status'], 'no kind');
}

function test_page_cache_forms_address_headers()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/form_values.php');

	pg_assert_contains("header('Cache-Control: private, no-store');", $source);
	pg_assert_contains("header('X-Robots-Tag: noindex');", $source);
	pg_assert_same(false, stripos($source, 'Access-Control-Allow'), 'no other site may read the answer');
}

// ── The firewall ───────────────────────────────────────────────────────────

// A school's readers share one address: never on the sign-in allowance, and
// the 241st call of a minute is refused.
function test_page_cache_forms_bucket()
{
	pg_assert_false(waf_sensitive_request_counts('POST', 'form_values.php', 'empty', '*/*'));
	pg_assert_true(waf_sensitive_request_counts('POST', 'catalog_detail.php', 'document', '*/*'), 'the form itself still counts');
	pg_assert_same(240, WAF_FORM_VALUES_RATE_LIMIT);
	pg_assert_same('pass', waf_beacon_bucket_answer(240, WAF_FORM_VALUES_RATE_LIMIT));
	pg_assert_same('log', waf_beacon_bucket_answer(241, WAF_FORM_VALUES_RATE_LIMIT));

	// Counted there alone: with the general allowance as well, half as many
	// people behind one address could open a page and touch its form.
	pg_assert_true(waf_counted_alone('form_values.php'));

	foreach (array('page_view.php', 'catalog_detail.php', 'index.php', 'router.php', 'form_values.php.bak', '') as $script) {
		pg_assert_false(waf_counted_alone($script), $script);
	}

	$global = pg_test_function_source('waf_handle_rate_global');
	pg_assert_true(strpos($global, 'waf_counted_alone(waf_script_name())') < strpos($global, 'waf_rate_exceeded('));

	$waf = pg_test_read_source(PG_FUNCTIONS_DIR . '/waf.php');
	pg_assert_same(1, substr_count($waf, 'waf_handle_rate_form_values($ip, $blocking);'), 'asked once a request');
	pg_assert_contains('http_response_code(429)', pg_test_function_source('waf_handle_rate_form_values') . pg_test_function_source('waf_rate_small_bucket'));
}

// ── Without scripts ────────────────────────────────────────────────────────

function page_cache_forms_kept_post(array $post = array(), array $change = array())
{
	return page_cache_forms_request(array(), $change + array('door' => 'form',
		'post' => $post + array('token' => '', 'pg_kept' => '1', 'email' => 'a@example.com', 'card_number' => '4111', 'password' => 'secret')));
}

function test_page_cache_forms_kept_post_is_asked_for_again()
{
	$answer = page_cache_forms_run(page_cache_forms_kept_post());
	$fields = $answer['forms']['1097'][0];

	pg_assert_same(true, $answer['kept_post']);
	pg_assert_same('https://www.example.com/contact?r=AB', $answer['location']);
	pg_assert_same('a@example.com', $fields['email']['value'], 'what was typed is kept');
	pg_assert_same(array('One more step: press the button again.'), $fields['notices']);

	foreach (array('token', 'pg_kept', 'card_number', 'password') as $name) {
		pg_assert_false(isset($fields[$name]), $name . ' is not kept');
	}

	pg_assert_false(isset($answer['post']['pg_kept']) || isset($answer['post']['token']), 'the mark does not go on');

	// The browser sent no cookie: a copy would answer again and say nothing.
	$bare = page_cache_forms_run(page_cache_forms_kept_post(array(), array('cookies' => array())));
	pg_assert_same('https://www.example.com/contact?r=AB&pg_again=1', $bare['location'], 'an address no copy answers');
}

// Everything else goes on to validate_token_field(), and nothing was changed.
function test_page_cache_forms_every_other_post_goes_on()
{
	$cross = page_cache_forms_kept_post();
	$cross['server']['HTTP_SEC_FETCH_SITE'] = 'cross-site';
	$get = page_cache_forms_kept_post();
	$get['server']['REQUEST_METHOD'] = 'GET';

	foreach (array(
		'another site' => $cross,
		'a GET' => $get,
		'a wrong token' => page_cache_forms_kept_post(array('token' => 'x')),
		'the right token' => page_cache_forms_kept_post(array('token' => page_cache_forms_token())),
		'a token that is a list' => page_cache_forms_kept_post(array('token' => array(''))),
		'without the mark' => page_cache_forms_kept_post(array('pg_kept' => '')),
		'a mark that is a list' => page_cache_forms_kept_post(array('pg_kept' => array('1'))),
		'a token in the address' => page_cache_forms_kept_post(array(), array('get' => array('token' => page_cache_forms_token()))),
	) as $label => $in) {
		$answer = page_cache_forms_run($in);
		pg_assert_same(array(false, ''), array($answer['kept_post'], $answer['location']), $label);
		pg_assert_same(null, $answer['forms'], $label . ': nothing in the session');
		pg_assert_same($in['post'], $answer['post'], $label . ': the post as it came');
	}
}
