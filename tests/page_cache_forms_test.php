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
	pg_assert_same(2, substr_count($taken, '<input type="hidden" name="token" value="" autocomplete="off"><input name="quantity" value="1"><input type="hidden" name="pg_kept" value="1"></form>'), 'both forms, the mark behind every other field');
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
	pg_assert_same(array(
		'cart' => array('catalog_detail.php', 'stock_notify.php', 'update_currency.php', 'reserve_calendar_event.php'),
		'form' => array('custom_form.php'),
		'comment' => array('add_comment.php'),
	), pg_form_values_kinds());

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
		'get_calendar_event_view_screen_content.php',
		'get_catalog.php',
		'get_catalog_detail.php',
		'get_custom_form_screen_content.php',
		'get_page_content.php',
		'includes/fn/event_ticket_form.php',
		'includes/fn/forms.php',
		'includes/fn/markets_site.php',
		'includes/fn/stock_notify.php',
		'includes/fn/widgets.php',
		'includes/fn/widgets_calendar.php',
		'includes/fn/widgets_cart.php',
		'includes/fn/widgets_catalog.php',
		'includes/fn/widgets_comments.php',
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
	pg_assert_same(array('cart', 'form:12', 'form:7', 'comment:12'), pg_form_values_asked('cart,form:12,form:7,form:12,comment:12'), 'site and comment forms');

	foreach (array('', null, array('cart'), 'login', 'cart,login', 'cart,', ' cart', "cart\n", 'form', 'form:', 'form:0', 'form:012', 'form:x', 'form:12:3', 'form:12345678901', 'cart:12', 'comment', 'comment:0', implode(',', array_fill(0, 11, 'cart'))) as $raw) {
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
	foreach (array('off' => array('setting' => '0'), 'the page cache off' => array('ttl' => 0)) as $label => $change) {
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

// ── The site form ──────────────────────────────────────────────────────────

// A site form as _render_system_widget_custom_form() prints its first fields.
function page_cache_forms_site_form($page_id = 12, $change = array())
{
	return page_cache_forms_form(($change['mark'] ?? ' data-pg-values="form:' . $page_id . '"') . ' method="post" novalidate action="/pinegrap/custom_form.php"',
		page_cache_forms_field() . '<input type="hidden" name="page_id" value="' . $page_id . '">'
		. ($change['issued'] ?? pg_cf_issued_field()) . '<fieldset data-pg-step><input type="file" name="9"></fieldset>');
}

function test_page_cache_forms_site_form_loses_its_drawing()
{
	$issued = '<input type="hidden" name="pg_form_issued" value="1764400000.' . str_repeat('ab', 16) . '">';
	$taken = page_cache_forms_take(page_cache_forms_page(
		page_cache_forms_site_form(12, array('issued' => $issued . pg_cf_drawing_field()))
		. page_cache_forms_site_form(7, array('issued' => pg_cf_drawing_field()))));

	pg_assert_same(false, strpos($taken, page_cache_forms_token()), 'no token');
	pg_assert_same(false, strpos($taken, '1764400000'), 'no drawn time');
	pg_assert_same(0, preg_match('/[0-9a-f]{32}/', $taken), 'no key of a drawing');
	pg_assert_same(1, substr_count($taken, '<input type="hidden" name="pg_form_issued" value="" autocomplete="off">'), 'a form without a signed time gets none');
	pg_assert_same(2, substr_count($taken, '<input type="hidden" name="pg_form_drawing" value="" autocomplete="off">'));
	pg_assert_same(false, strpos($taken, 'replaceState'), 'an empty key does not go into the history');
	pg_assert_same(2, substr_count($taken, 'name="pg_kept"'));
	pg_assert_same(2, substr_count($taken, '<fieldset data-pg-step><input type="file" name="9"></fieldset>'), 'steps and a file box stay');
}

// Whatever is not printed as expected keeps its token, and the page is out.
function test_page_cache_forms_site_form_that_stays_as_drawn()
{
	$field = '<input type="hidden" name="pg_form_issued" value="1.a">';

	foreach (array(
		'a form with a payment, unmarked' => array('mark' => ''),
		'a mark without a page' => array('mark' => ' data-pg-values="form"'),
		'the mark of a cart' => array('mark' => ' data-pg-values="cart"'),
		'no key of the drawing' => array('issued' => $field),
		'two drawn times' => array('issued' => $field . $field . pg_cf_drawing_field()),
		'two keys' => array('issued' => pg_cf_drawing_field() . pg_cf_drawing_field()),
		'a key without its script' => array('issued' => '<input type="hidden" name="pg_form_drawing" value="a">'),
	) as $label => $change) {
		$page = page_cache_forms_page(page_cache_forms_site_form(12, $change));
		pg_assert_same($page, page_cache_forms_take($page), $label);
	}

	$pages = array_map('page_cache_forms_site_form', range(1, PG_FORM_VALUES_MAX + 1));
	pg_assert_same(false, strpos(page_cache_forms_take(page_cache_forms_page(implode('', array_slice($pages, 1)))), page_cache_forms_token()), 'as many as a call asks for');
	pg_assert_true(strpos(page_cache_forms_take(page_cache_forms_page(implode('', $pages))), page_cache_forms_token()) !== false, 'one more');
}

// The renderer marks the form of a visitor, not one with a payment nor the
// staff view, and a signed-in person's page carries no mark at all.
function test_page_cache_forms_site_form_mark()
{
	$render = pg_test_function_source('_render_system_widget_custom_form');

	pg_assert_contains("(\$cf_payment['kind'] === '' && !\$cf_staff) ? pg_form_values_mark('form:' . \$form_page_id) : ''", $render);
	pg_assert_contains('$cf_enctype . $cf_values . \'>\'', $render, 'nothing is added where there is no mark');
	pg_assert_contains('return pg_form_values_for_visitor() ?', pg_test_function_source('pg_form_values_mark'));
	pg_assert_contains("!(defined('USER_LOGGED_IN') && USER_LOGGED_IN) && pg_page_cache_forms_on()", pg_test_function_source('pg_form_values_for_visitor'));
}

// The time that counts is the moment the values are given, however old the
// copy is: neither too fast three seconds later nor too old.
function test_page_cache_forms_site_form_values()
{
	pg_assert_same(array(), pg_form_values_given('cart', 1000));

	$one = pg_form_values_given('form:12', 1764400000);
	$two = pg_form_values_given('form:12', 1764400000);
	pg_assert_same(array('pg_form_issued', 'pg_form_drawing'), array_keys($one));
	pg_assert_same(pg_cf_issued_token(1764400000, pg_cf_issued_key()), $one['pg_form_issued']);
	pg_assert_same(1, preg_match('/^[0-9a-f]{32}\z/', $one['pg_form_drawing']));
	pg_assert_true($one['pg_form_drawing'] !== $two['pg_form_drawing'], 'each its own drawing');

	$answer = json_decode(page_cache_forms_run(page_cache_forms_request(array(), array('post' => array('forms' => 'cart,form:12,form:7'))))['body'], true);
	pg_assert_same(array('cart', 'form:12', 'form:7'), array_keys($answer['forms']));
	// The signature may begin like an exponent ("3e18"): the time alone is read.
	$at = (int) explode('.', $answer['forms']['form:12']['pg_form_issued'])[0];
	pg_assert_same('fast', pg_cf_issued_verdict($answer['forms']['form:12']['pg_form_issued'], $at + 2, 'k'));
	pg_assert_same('ok', pg_cf_issued_verdict($answer['forms']['form:12']['pg_form_issued'], $at + 3, 'k'));
	pg_assert_true($answer['forms']['form:12']['pg_form_drawing'] !== $answer['forms']['form:7']['pg_form_drawing'], 'two forms, two drawings');
}

// Back draws the page the copy stood for: the same answers are the same form.
function test_page_cache_forms_site_form_sent_again_is_one_record()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_sent_once.php');

	$post = array('page_id' => '12', 'pg_form_drawing' => str_repeat('ab', 16), '9' => 'x');
	$kept = array('token' => 'a', 'pg_kept' => '1', 'pg_form_issued' => '1.a') + $post;

	pg_assert_true(pg_form_sent_once_key($post, array()) !== '');
	pg_assert_same(pg_form_sent_once_key($post, array()), pg_form_sent_once_key($kept, array()));
	pg_assert_same(pg_form_sent_once_key($kept, array()), pg_form_sent_once_key(array('token' => 'b', 'pg_form_issued' => '2.b') + $kept, array()),
		'the session ended meanwhile: a new token, the same drawing');

	$tabs = array();

	foreach (array(1, 2) as $tab) {
		$tabs[] = pg_form_sent_once_key(pg_form_values_given('form:12', 1764400000) + $kept, array());
	}

	pg_assert_true($tabs[0] !== $tabs[1], 'two tabs are two forms');
}

// Signed in after the copy was drawn: the open form still gets its values.
function test_page_cache_forms_site_form_of_a_person_signed_in_since()
{
	$answer = page_cache_forms_run(page_cache_forms_request(array(), array('post' => array('forms' => 'form:12'),
		'session' => array('sessionusername' => 'customer', 'software' => array('token' => page_cache_forms_token())))));
	$reply = json_decode($answer['body'], true);

	pg_assert_same(page_cache_forms_token(), $reply['token']);
	pg_assert_true(($reply['forms']['form:12']['pg_form_issued'] !== '') && ($reply['forms']['form:12']['pg_form_drawing'] !== ''));
}

function test_page_cache_forms_site_form_without_scripts()
{
	$post = array('page_id' => '12', 'send_to' => '/en/contact', 'pg_form_issued' => '', 'pg_form_drawing' => '');
	$answer = page_cache_forms_run(page_cache_forms_kept_post($post, array('door' => 'site')));

	pg_assert_same('https://www.example.com/en/contact', $answer['location']);
	pg_assert_same('a@example.com', $answer['forms']['12'][0]['email']['value']);
	pg_assert_same(array('One more step: press the button again.'), $answer['forms']['12'][0]['notices']);

	$file = page_cache_forms_run(page_cache_forms_kept_post($post, array('door' => 'site', 'files' => array('9' => array('name' => ''), '10' => array('name' => 'cv.pdf')))));
	pg_assert_same(array('One more step: choose your file again, then press the button again.'), $file['forms']['12'][0]['notices']);
	$none = page_cache_forms_run(page_cache_forms_kept_post($post, array('door' => 'site', 'files' => array('9' => array('name' => ''), '10' => array('name' => array('x'))))));
	pg_assert_same(array('One more step: press the button again.'), $none['forms']['12'][0]['notices']);

	$bare = page_cache_forms_run(page_cache_forms_kept_post($post, array('door' => 'site', 'cookies' => array())));
	pg_assert_same('https://www.example.com/en/contact?pg_again=1', $bare['location'], 'without cookies');

	$away = page_cache_forms_run(page_cache_forms_kept_post(array('send_to' => '//evil.test/x') + $post, array('door' => 'site')));
	pg_assert_same('https://www.example.com/', $away['location'], 'never to another site');

	$cross = page_cache_forms_kept_post($post, array('door' => 'site'));
	$cross['server']['HTTP_SEC_FETCH_SITE'] = 'cross-site';

	foreach (array('another site' => $cross, 'no page' => page_cache_forms_kept_post(array('page_id' => '') + $post, array('door' => 'site')),
		'a page that is a list' => page_cache_forms_kept_post(array('page_id' => array('12')) + $post, array('door' => 'site')),
		'a name for a page' => page_cache_forms_kept_post(array('page_id' => 'login') + $post, array('door' => 'site'))) as $label => $in) {
		$answer = page_cache_forms_run($in);
		pg_assert_same(array('', null), array($answer['location'], $answer['forms']), $label);
	}
}

// Asked before the token is, and before anything is done with the post.
function test_page_cache_forms_site_form_order()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/custom_form.php');
	$again = strpos($source, 'pg_form_values_again_site($_POST, $_FILES)');

	pg_assert_true(($again !== false) && ($again < strpos($source, "\nvalidate_token_field();")));
}

// ── The CAPTCHA question ───────────────────────────────────────────────────

function page_cache_forms_question_page(array $change = array())
{
	return page_cache_forms_run(page_cache_forms_request(array(), $change + array('door' => 'page', 'captcha' => true, 'forms' => array('12' => true, '7' => true))));
}

// The copy has the question's place: the same block, no question, no key.
function test_page_cache_forms_question_leaves_the_copy()
{
	$page = page_cache_forms_question_page();
	$taken = $page['taken'];

	pg_assert_same(2, preg_match_all('/What is \d \+ \d \?/', $page['drawn']), 'drawn with a question each');
	pg_assert_same(0, preg_match('/What is|[0-9a-f]{32}/', $taken), 'no question, no key, no token');
	pg_assert_same(2, substr_count($taken, '<input type="hidden" name="captcha_correct_answer" value="" autocomplete="off">'), 'not the fake answer either');
	pg_assert_same(2, substr_count($taken, '<input type="hidden" name="captcha_validation" value="" autocomplete="off">'));
	pg_assert_same(2, substr_count($taken, '<span class="pg-captcha-place">The question appears when you start filling in the form.</span>'));
	pg_assert_same(2, preg_match_all('~<noscript>.*?The question comes after you press the button\.</noscript>~', $taken));
	pg_assert_same(2, preg_match_all('~<input autocomplete="off" type="number"[^>]* name="captcha_submitted_answer"[^>]* data-pg-required[\s>]~', $taken), 'the form goes without an answer');
	pg_assert_same(0, preg_match('~\s(?:required|readonly|disabled)[\s=>]~', $taken), 'and the box looks as drawn');
	pg_assert_same(array(), $page['reasons'], 'the page may be kept');
	pg_assert_same(true, $page['anonymous']);

	foreach (array('captcha_submitted_answer', 'captcha_submitted_answer_2') as $id) {
		pg_assert_contains('for="' . $id . '" data-pg-captcha>', $taken, 'the label of its own box');
		pg_assert_contains(' id="' . $id . '"', $taken);
	}

	foreach (array('drawn', 'taken') as $what) {
		pg_assert_same(2, substr_count($page[$what], 'software_captcha_label" style="font-weight: bold; margin-bottom: .5em">To prevent spam, please tell us:</div><label class="software_captcha_question"'), $what . ': one look');
	}
}

// A question left anywhere keeps the page out.
function test_page_cache_forms_question_that_stays()
{
	$mixed = page_cache_forms_question_page(array('forms' => array('12' => true, '7' => false)));
	pg_assert_same(array('captcha'), $mixed['reasons'], 'one of two forms is not marked');
	pg_assert_same(array('captcha'), page_cache_forms_question_page(array('loose' => true))['reasons'], 'one that get_captcha_fields() did not draw');

	$off = page_cache_forms_question_page(array('setting' => '0'));
	pg_assert_same(array(array('captcha'), $off['drawn']), array($off['reasons'], $off['taken']), 'the setting off');

	pg_assert_true(pg_captcha_questions_gone('<p>x</p>', array('ab' => array('html' => 'x'))));
	pg_assert_false(pg_captcha_questions_gone('<p>ab</p>', array('ab' => array('html' => 'x'))));
	pg_assert_false(pg_captcha_questions_gone('<p>x</p>', array('ab' => null)));
}

// A provider's box holds nothing of a visitor and stays; staff see neither.
function test_page_cache_forms_question_of_a_provider_and_of_staff()
{
	$provider = page_cache_forms_question_page(array('provider' => true));
	pg_assert_same(2, substr_count($provider['taken'], 'class="cf-turnstile"'));
	pg_assert_same(array(array(), array()), array($provider['reasons'], $provider['questions']));

	$asked = array('post' => array('forms' => 'form:12', 'captcha' => array('form:12' => '')), 'captcha' => true);

	foreach (array('a provider' => array('provider' => true), 'staff' => array('staff' => true), 'the CAPTCHA off' => array('captcha' => false)) as $label => $change) {
		$reply = json_decode(page_cache_forms_run(page_cache_forms_request(array(), $change + $asked))['body'], true);
		pg_assert_same(array('pg_form_issued', 'pg_form_drawing'), array_keys($reply['forms']['form:12']), $label);
	}
}

// The address gives a question the server then takes the answer of; one the
// form holds is left alone while it can be answered.
function test_page_cache_forms_question_is_given()
{
	$ask = function ($held, $pending = null) {
		return page_cache_forms_run(page_cache_forms_request(array(), array('captcha' => true, 'post' => array('forms' => 'form:12') + $held,
			'session' => array('software' => array('token' => page_cache_forms_token()) + (($pending === null) ? array() : array('form_captcha' => $pending))))));
	};
	$first = $ask(array('captcha' => array('form:12' => '')));
	$given = json_decode($first['body'], true)['forms']['form:12']['captcha'];
	$entry = $first['pending'][$given['key']];

	pg_assert_same(1, preg_match('/^What is (\d) \+ (\d) \?$/', $given['question'], $number));
	pg_assert_same(array((int) $number[1] + (int) $number[2], '12/0'), array($entry['answer'], $entry['form']));
	pg_assert_true($given['fake'] !== (string) $entry['answer'], 'the answer is not told');
	pg_assert_same(array('question', 'key', 'fake'), array_keys($given));

	$again = $ask(array('captcha' => array('form:12' => $given['key'])), $first['pending']);
	pg_assert_false(isset(json_decode($again['body'], true)['forms']['form:12']['captcha']), 'the form holds one');
	pg_assert_same(1, count($again['pending']), 'none is spent on it');

	foreach (array('spent, or of a session that ended' => array('captcha' => array('form:12' => str_repeat('ab', 16))),
		'a list' => array('captcha' => array('form:12' => array('x')))) as $label => $held) {
		pg_assert_true(isset(json_decode($ask($held, $first['pending'])['body'], true)['forms']['form:12']['captcha']), $label);
	}

	foreach (array('no place in the form' => array(), 'a text' => array('captcha' => 'form:12'), 'another form' => array('captcha' => array('form:7' => ''))) as $label => $held) {
		pg_assert_same(array(), $ask($held)['pending'], $label);
	}

	// Twenty-one tabs: the first one's question is gone, as with drawn pages.
	$pending = array();

	for ($tab = 1; $tab <= 21; $tab++) {
		$pending = $ask(array('captcha' => array('form:12' => '')), $pending)['pending'];
		$oldest = $oldest ?? key($pending);
	}

	pg_assert_same(20, count($pending));
	pg_assert_false(isset($pending[$oldest]));
}

// A question lives an hour, and the values of a form count ten minutes.
function test_page_cache_forms_question_that_runs_out()
{
	$pending = array('k' => array('answer' => 3, 'issued' => 1000));

	pg_assert_true(pg_form_captcha_held($pending, 'k', 1000));
	pg_assert_true(pg_form_captcha_held($pending, 'k', 4000));
	pg_assert_false(pg_form_captcha_held($pending, 'k', 4001));
	pg_assert_false(pg_form_captcha_held($pending, 'x', 1000));
	pg_assert_false(pg_form_captcha_held($pending, array('k'), 1000));
	pg_assert_false(pg_form_captcha_held(null, 'k', 1000));
}

function test_page_cache_forms_question_without_scripts()
{
	$post = array('page_id' => '12', 'send_to' => '/contact', 'captcha_validation' => '', 'captcha_submitted_answer' => '');
	$said = function ($files) use ($post) {
		return page_cache_forms_run(page_cache_forms_kept_post($post, array('door' => 'site', 'files' => $files)))['forms']['12'][0]['notices'];
	};

	pg_assert_same(array('One more step: answer the question and press the button again.'), $said(array()));
	pg_assert_same(array('One more step: choose your file again, answer the question and press the button again.'), $said(array('9' => array('name' => 'cv.pdf'))));
}

// ── The classic pages and the comment form ─────────────────────────────────

// A comment form needs the token and the question, no drawn time and no key.
function test_page_cache_forms_comment_form()
{
	$page = page_cache_forms_question_page(array('forms' => array('12' => 'comment')));

	pg_assert_same(0, preg_match('/What is \d|[0-9a-f]{32}/', $page['taken']), 'no question, no key, no token');
	pg_assert_same(array(array(), true), array($page['reasons'], $page['anonymous']));

	$reply = json_decode(page_cache_forms_run(page_cache_forms_request(array(), array('captcha' => true,
		'post' => array('forms' => 'comment:12', 'captcha' => array('comment:12' => '')))))['body'], true);
	pg_assert_same(array('captcha'), array_keys($reply['forms']['comment:12']));
	pg_assert_same(array(), pg_form_values_given('comment:12', 1000));
}

// A custom layout writes the question where it likes: as text it is found.
function test_page_cache_forms_question_in_a_layout()
{
	$box = '<input class="form-control" type="number" name="captcha_submitted_answer" id="captcha_submitted_answer">';
	$page = page_cache_forms_question_page(array('forms' => array('12' => array('layout' => '<label for="captcha_submitted_answer">QUESTION*</label>' . $box))));

	pg_assert_same(1, preg_match('/What is \d \+ \d \?\*/', $page['drawn']));
	pg_assert_same(0, preg_match('/What is \d|[0-9a-f]{32}/', $page['taken']), 'no question, no key, no token');
	pg_assert_same(array(), $page['reasons']);
	pg_assert_contains('<span data-pg-captcha><span class="pg-captcha-place">', $page['taken']);
	pg_assert_same(1, preg_match('~<input autocomplete="off"[^>]* name="captcha_submitted_answer"[^>]* data-pg-required[\s>]~', $page['taken']));
	pg_assert_same(1, substr_count($page['taken'], 'data-pg-captcha-changed="'));

	// The classic sample site's own layout asks in the box.
	$page = page_cache_forms_question_page(array('forms' => array('12' => array('layout' => '<input type="number" name="captcha_submitted_answer" placeholder="QUESTION">'))));
	pg_assert_same(array(0, array()), array(preg_match('/What is \d|[0-9a-f]{32}/', $page['taken']), $page['reasons']));
	pg_assert_contains(' data-pg-captcha type="number" name="captcha_submitted_answer" placeholder="The question appears when you start filling in the form."', $page['taken']);

	foreach (array(
		'in an attribute of something else' => '<div title="QUESTION">' . $box . '</div>',
		'in the box and beside it' => '<p>QUESTION</p><input type="number" name="captcha_submitted_answer" placeholder="QUESTION">',
		'twice' => '<p>QUESTION</p><label>QUESTION</label>' . $box,
		'no box' => '<p>QUESTION</p>',
		'not at all' => $box,
	) as $label => $layout) {
		$page = page_cache_forms_question_page(array('forms' => array('12' => array('layout' => $layout))));
		pg_assert_same(array(array('captcha'), $page['drawn']), array($page['reasons'], $page['taken']), $label);
	}
}

// The classic comment form prints errors and no notices: the line is one.
function test_page_cache_forms_comment_without_scripts()
{
	$post = array('page_id' => '12', 'send_to' => '/product?x=1', 'message' => 'Good', 'captcha_validation' => '');
	$answer = page_cache_forms_run(page_cache_forms_kept_post($post, array('door' => 'comment')));

	pg_assert_same('https://www.example.com/product?x=1#software_add_comment', $answer['location']);
	pg_assert_same(array('add_comment' => array('One more step: answer the question and press the button again.', false, 'Good')), $answer['errors']);

	$bare = page_cache_forms_run(page_cache_forms_kept_post($post, array('door' => 'comment', 'cookies' => array())));
	pg_assert_same('https://www.example.com/product?x=1&pg_again=1#software_add_comment', $bare['location'], 'without cookies');

	$question = page_cache_forms_run(page_cache_forms_kept_post(array('kind' => 'question', 'captcha_validation' => 'x') + $post,
		array('door' => 'comment', 'files' => array('file' => array('name' => 'a.jpg')))));
	pg_assert_same(array('add_question' => array('One more step: choose your file again, then press the button again.', false, 'Good')), $question['errors']);
	pg_assert_contains('#software_add_question', $question['location']);

	$cross = page_cache_forms_kept_post($post, array('door' => 'comment'));
	$cross['server']['HTTP_SEC_FETCH_SITE'] = 'cross-site';
	pg_assert_same(array('', array()), array(page_cache_forms_run($cross)['location'], page_cache_forms_run($cross)['errors']), 'another site');
	pg_assert_same('', page_cache_forms_run(page_cache_forms_kept_post(array('page_id' => array('12')) + $post, array('door' => 'comment')))['location'], 'a page that is a list');
}

function test_page_cache_forms_comment_order()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/add_comment.php');
	$again = strpos($source, 'pg_form_values_again_comment($_POST, $_FILES)');

	pg_assert_true(($again !== false) && ($again < strpos($source, "\nvalidate_token_field();")));
}

// The classic shop's links lose the line of the visitor's own list.
function test_page_cache_forms_classic_catalog_back()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_cache_catalog.php');

	foreach (array(
		'<a class="x" href="/shop/pen?previous_url_id=pg-back">' => '<a class="x" href="/shop/pen" data-pg-catalog-link>',
		'<a href="/shop?1_query=pen&previous_url_id=pg-back">' => '<a href="/shop?1_query=pen" data-pg-catalog-link>',
		'<a href="/shop?a=1&amp;previous_url_id=pg-back&amp;b=2">' => '<a href="/shop?a=1&amp;b=2" data-pg-catalog-link>',
		'<a href="/shop?previous_url_id=pg-back&amp;b=2">' => '<a href="/shop?b=2" data-pg-catalog-link>',
		'<a href="#pg-catalog-back" class="back_button">' => '<a href="" hidden data-pg-catalog-back class="back_button">',
		'<a href="/shop/pen?previous_url_id=3">' => '<a href="/shop/pen?previous_url_id=3">',
		'<a href="/a"><img src="/b">' => '<a href="/a"><img src="/b">',
	) as $drawn => $plain) {
		pg_assert_same($plain, pg_catalog_back_plain($drawn));
	}

	// The tests' process has the setting off: drawn as ever.
	pg_assert_same('<p>x</p>', pg_catalog_back_drawn('<p>x</p>'));
	pg_assert_contains("((string) \$html !== '') && pg_form_values_for_visitor()", pg_test_function_source('pg_catalog_back_drawn'), 'a shop that is off draws no script either');
}

// A form a page only draws leaves the session as the page found it; one that
// was sent, or stood there before, stays.
function test_page_cache_forms_drawn_form_leaves_no_trace()
{
	foreach (array(
		'drawn' => array('GET', array(), null),
		'one was there' => array('GET', array('liveforms' => array('other' => array(array('x' => array('value' => '1'))))), array('other' => array(array('x' => array('value' => '1'))))),
		'its own empty entry was there' => array('GET', array('liveforms' => array('catalog' => array())), array('catalog' => array())),
		'after a post' => array('POST', array(), array('catalog' => array())),
	) as $label => $case) {
		$answer = page_cache_forms_run(array('door' => 'drawn', 'server' => array('REQUEST_METHOD' => $case[0]), 'session' => array('software' => array('token' => 't') + $case[1])));
		pg_assert_same($case[2], $answer['forms'], $label);
	}
}

// ── The setting ────────────────────────────────────────────────────────────

// On wherever the page cache is: a site that never chose has no row. Turned
// off by hand it stays off, which needs a row of its own.
function test_page_cache_forms_is_on_until_it_is_turned_off()
{
	foreach (array('' => 200, '1' => 200, '0' => 404) as $row => $status) {
		pg_assert_same($status, page_cache_forms_run(page_cache_forms_request(array(), array('setting' => (string) $row)))['status'], 'the row "' . $row . '"');
	}

	pg_assert_same(404, page_cache_forms_run(page_cache_forms_request(array(), array('setting' => '', 'ttl' => 0)))['status'], 'without the page cache');
	pg_assert_contains("pg_config_text_save('page_cache_forms', \$on ? '1' : '0')", pg_test_function_source('pg_page_cache_forms_save'));
}

function test_page_cache_forms_speed_card()
{
	$card = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/settings/features.php');
	$save = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/settings/features.save.php');

	pg_assert_contains('id="page_cache_forms" name="page_cache_forms" aria-describedby="page_cache_forms_help"', $card);
	pg_assert_contains("(pg_page_cache_forms_chosen() ? ' checked=\"checked\"' : '')", $card);
	pg_assert_same(false, strpos($card, 'Pages with a form, a cart'), 'the help no longer says that a form keeps a page out');
	pg_assert_contains('if ($page_cache_forms_new !== pg_page_cache_forms_chosen()) {', $save, 'a save that turns nothing writes no row');
}
