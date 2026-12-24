<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the page cache on a site of articles (includes/fn/page_cache.php):
 * a session that holds only the CAPTCHA question of a form nobody sent stays
 * anonymous, the page that prints the question is never kept, and the own
 * address of a record the page shows to everybody (/article?r=CODE) is kept
 * while every other query is refused.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/liveform.class.php');

// The session after a page with a CAPTCHA was drawn, as drawing leaves it.
function page_cache_news_drawn_session()
{
	$key = str_repeat('a1', 16);

	return array('token' => str_repeat('b', 64), 'visitor_id' => '12',
		'form_captcha' => array($key => array('answer' => 15, 'issued' => 1798110332)),
		'liveforms' => array('1097' => array(array(
			'captcha_validation' => array('value' => $key),
			'captcha_correct_answer' => array('value' => 16),
			'captcha_submitted_answer' => array('value' => ''),
		))));
}

// A request for an article at its own address that the gate lets through.
function page_cache_news_request(array $change = array())
{
	return array_merge(array(
		'ttl' => 120, 'method' => 'GET', 'status' => 200, 'query_string' => '?r=FTJDI0VS19',
		'get' => array('page' => 'article', 'r' => 'FTJDI0VS19'), 'record' => true,
		'rendered_html_page' => true, 'toolbar' => false, 'access_control_type' => 'public', 'mobile' => false,
		'cookies' => array(), 'session' => array('software' => array('token' => str_repeat('a', 64))),
		'set_cookies' => array('PHPSESSID'), 'session_name' => 'PHPSESSID', 'token_left' => 0, 'personal' => '',
	), $change);
}

// Runs $run with a session of its own and puts the old one back.
function page_cache_news_with_session(array $software, callable $run)
{
	$saved = $_SESSION ?? null;
	$_SESSION = array('software' => $software);

	try {
		return $run();
	} finally {
		$_SESSION = $saved;
	}
}

// What must never break: nothing of one visitor is ever kept, the record's
// own address included.
function test_page_cache_news_nothing_of_one_visitor_is_kept()
{
	pg_assert_true(pg_page_cache_decide(page_cache_news_request())['cacheable'], 'the article itself');

	foreach (array(
		'token' => array('token_left' => 1),
		'personal_captcha' => array('personal' => 'captcha', 'session' => array('software' => page_cache_news_drawn_session())),
		'personal_member_price' => array('personal' => 'member_price'),
		'personal_record_staff_preview' => array('personal' => 'record_staff_preview'),
		'signed_in' => array('cookies' => array('software' => array('auth' => 'x'))),
		'marker' => array('cookies' => array('pg_nc' => '1')),
		'consent' => array('cookies' => array('pg_consent' => 'x')),
		'toolbar' => array('toolbar' => true),
		'access' => array('access_control_type' => 'private'),
		'status' => array('status' => 404),
		'maintenance' => array('maintenance' => true),
		'set_cookie' => array('set_cookies' => array('PHPSESSID', 'other')),
	) as $reason => $change) {
		pg_assert_same(array('cacheable' => false, 'reason' => $reason), pg_page_cache_decide(page_cache_news_request($change)), $reason);
	}

	foreach (array(
		'a cart' => array('software' => array('token' => 'x'), 'ecommerce' => array('order_id' => 4)),
		'signed in' => array('sessionusername' => 'x'),
		'a currency' => array('software' => array('currency_code' => 'EUR')),
		'a form sent' => array('software' => array('submitted_form_reference_codes' => array('FTJDI0VS19'))),
	) as $label => $session) {
		pg_assert_same('session', pg_page_cache_decide(page_cache_news_request(array('session' => $session)))['reason'], $label);
	}
}

// The question of a form nobody sent is no act of the visitor.
function test_page_cache_news_unsent_captcha_is_anonymous()
{
	$drawn = page_cache_news_drawn_session();
	pg_assert_true(pg_page_cache_session_anonymous(array('software' => $drawn)), 'one form');

	$two = $drawn;
	$key = str_repeat('0f', 16);
	$two['form_captcha'][$key] = array('answer' => 0, 'issued' => 1);
	$two['liveforms']['add_comment'][7] = array('captcha_validation' => array('value' => $key),
		'captcha_correct_answer' => array('value' => 3),
		'captcha_submitted_answer' => array('value' => '', 'maxlength' => 2, 'required' => true));
	pg_assert_true(pg_page_cache_session_anonymous(array('software' => $two)), 'two forms, one of a custom layout');

	// A renderer that empties its form once drawn (the comment form).
	$emptied = $drawn;
	$emptied['form_captcha'][$key] = array('answer' => 0, 'issued' => 1, 'form' => 'add_comment/7');
	$emptied['liveforms']['add_comment'] = array();
	pg_assert_true(pg_page_cache_session_anonymous(array('software' => $emptied)), 'a form emptied by its drawing');

	pg_assert_same('', pg_page_cache_marker_action(pg_page_cache_session_anonymous(array('software' => $drawn)), false, false), 'no pg_nc');
}

// Anything the visitor did, or that waits to be shown to them, is personal.
function test_page_cache_news_captcha_with_anything_more_is_personal()
{
	$changes = array(
		'a field typed' => function (&$s) { $s['liveforms']['1097'][0]['12'] = array('value' => 'a@example.com'); },
		'a typed answer' => function (&$s) { $s['liveforms']['1097'][0]['captcha_submitted_answer']['value'] = '15'; },
		'an error' => function (&$s) { $s['liveforms']['1097'][0]['captcha_submitted_answer'] += array('error' => true, 'error_message' => 'x'); },
		'an error taken back' => function (&$s) { $s['liveforms']['1097'][0]['captcha_validation'] += array('error' => false, 'error_message' => ''); },
		'a notice' => function (&$s) { $s['liveforms']['1097'][0]['notices'] = array('Thank you'); },
		'a notice of another form' => function (&$s) { $s['liveforms']['login'][0] = array('notices' => array('x')); },
		'the honeypot' => function (&$s) { $s['liveforms']['1097'][0]['body'] = array('value' => ''); },
		'an emptied form no question was drawn for' => function (&$s) { $s['liveforms']['login'] = array(); },
		'an emptied form index' => function (&$s) { $s['liveforms']['1097'][0] = array(); },
		'every question spent' => function (&$s) { $s['form_captcha'] = array(); },
		'no question' => function (&$s) { unset($s['form_captcha']); },
		'a question with no form' => function (&$s) { unset($s['liveforms']); },
		'a value that is a list' => function (&$s) { $s['liveforms']['1097'][0]['captcha_validation']['value'] = array('x'); },
		'a key that is none' => function (&$s) { $s['liveforms']['1097'][0]['captcha_validation']['value'] = 'typed'; },
		'more in a question' => function (&$s) { $s['form_captcha'][str_repeat('a1', 16)]['email'] = 'x'; },
		'a form sent' => function (&$s) { $s['form_sent'] = 1; },
		'a currency' => function (&$s) { $s['currency_code'] = 'EUR'; },
	);

	foreach ($changes as $label => $change) {
		$session = page_cache_news_drawn_session();
		$change($session);
		pg_assert_false(pg_page_cache_session_anonymous(array('software' => $session)), $label);
	}

	pg_assert_false(pg_page_cache_session_anonymous(array('software' => page_cache_news_drawn_session(), 'ecommerce' => array('order_id' => 1))), 'a cart');
}

// The session drawing really leaves, from the functions that write it; the
// first check of an answer ends it, right or wrong.
function test_page_cache_news_session_as_drawing_writes_it()
{
	page_cache_news_with_session(array('token' => 'x'), function () {
		$form = new liveform('1097');
		$key = pg_form_captcha_issue(7);
		$form->assign_field_value('captcha_validation', $key);
		$form->assign_field_value('captcha_correct_answer', get_fake_captcha_answer(7));
		$form->assign_field_value('captcha_submitted_answer', '');
		pg_assert_true(pg_page_cache_session_anonymous($_SESSION), 'drawn');
		pg_assert_true(pg_page_cache_personal() !== '', 'the page that prints the question is one visitor\'s');

		pg_assert_true(pg_form_captcha_check($key, '7'), 'sent');
		$form->remove();
		pg_assert_false(pg_page_cache_session_anonymous($_SESSION), 'sent and thanked');

		$form->assign_field_value('captcha_validation', pg_form_captcha_issue(3));
		$form->assign_field_value('captcha_correct_answer', 5);
		$form->assign_field_value('captcha_submitted_answer', '');
		pg_assert_false(pg_page_cache_session_anonymous($_SESSION), 'the form drawn again after it');
	});

	// An empty answer is refused before it is compared: sent all the same.
	page_cache_news_with_session(array('token' => 'x'), function () {
		$form = new liveform('register');
		$form->assign_field_value('captcha_validation', pg_form_captcha_issue(7, 'register/0'));
		$form->assign_field_value('captcha_submitted_answer', '');
		validate_captcha_answer($form);
		pg_assert_true($form->check_field_error('captcha_submitted_answer') === true, 'refused');
		$form->remove();
		pg_assert_false(pg_page_cache_session_anonymous($_SESSION), 'sent without an answer');
	});

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/auth.php');
	$issue = substr($source, strpos($source, 'function pg_form_captcha_issue('), 2600);
	pg_assert_true(strpos($issue, "pg_page_cache_personal('captcha')") !== false, 'issuing a question marks the page');
}

// Exactly one parameter, r, with a code's letters; everything else is
// refused as before.
function test_page_cache_news_record_code()
{
	pg_assert_same('FTJDI0VS19', pg_page_cache_record_code('/article?r=FTJDI0VS19'));

	foreach (array('/article', '/article?', '/article?r=', '/article?r', '/article?r[]=AB', '/article?r=AB&x=1', '/article?x=1&r=AB',
		'/article?r=AB&r=CD', '/article?R=AB', '/article?r=A%42', '/article?r=A+B', '/article?r=A-B', '/article?r=AB?r=CD',
		"/article?r=AB\n", '/article?r=' . str_repeat('A', 41), '/article?rss=true', '/article?page=AB') as $uri) {
		pg_assert_same('', pg_page_cache_record_code($uri), $uri);
	}
}

function test_page_cache_news_gate_refuses_other_queries()
{
	foreach (array(
		'not a record everybody sees' => array('record' => false),
		'a second parameter' => array('query_string' => '?r=AB&x=1', 'get' => array('page' => 'a', 'r' => 'AB', 'x' => '1')),
		'a parameter that came from elsewhere' => array('get' => array('page' => 'a', 'r' => 'AB', 'x' => '1')),
		'an encoded code' => array('query_string' => '?r=A%42'),
		'a bare ?' => array('query_string' => '?'),
	) as $label => $change) {
		pg_assert_same('query', pg_page_cache_decide(page_cache_news_request($change))['reason'], $label);
	}

	pg_assert_true(pg_page_cache_decide(page_cache_news_request(array('query_string' => '')))['cacheable'], 'the record by its name');
	pg_assert_same('query', pg_page_cache_decide(page_cache_news_request(array('query_string' => '', 'record' => false)))['reason'], 'a name of no public record');
}

// One copy per record and language: only the canonical address, letter for
// letter.
function test_page_cache_news_own_address_only()
{
	$code = array('path' => '/article', 'query' => '?r=AB12');
	$name = array('path' => '/article/' . rawurlencode('güneş'), 'query' => '');

	pg_assert_true(pg_page_cache_record_own_address('/article?r=AB12', '/', $code, '/'));
	pg_assert_true(pg_page_cache_record_own_address('/en/article?r=AB12', '/en/', $code, '/'), 'a language');
	pg_assert_true(pg_page_cache_record_own_address('/site/en/article?r=AB12', '/site/en/', array('path' => '/site/article') + $code, '/site/'), 'a site in a folder');
	pg_assert_true(pg_page_cache_record_own_address('/article/g%C3%BCne%C5%9F', '/', $name, '/'), 'a named record');

	foreach (array('/Article?r=AB12', '/article?r=ab12', '/article/?r=AB12', '/article/x?r=AB12', '/%61rticle?r=AB12', '/article',
		'/en/article?r=AB12', '/article?r=AB12&x=1') as $uri) {
		pg_assert_false(pg_page_cache_record_own_address($uri, '/', $code, '/'), $uri);
	}

	pg_assert_false(pg_page_cache_record_own_address('/article?r=AB12', '/', $name, '/'), 'the code of a record that has a name');
	pg_assert_false(pg_page_cache_record_own_address('/article/G%C3%BCne%C5%9F', '/', $name, '/'), 'another case of the name');
	pg_assert_false(pg_page_cache_record_own_address('/article?r=AB12', '/', null, '/'), 'no public record');
}

// Without a record in the address nothing is asked of the database.
function test_page_cache_news_record_shown_needs_a_code()
{
	$saved = $_GET;
	$_GET = array('page' => 'article');
	pg_assert_false(pg_page_cache_record_shown(array('page_id' => 5, 'page_name' => 'article', 'page_type' => 'standard', 'access_control_type' => 'public')));
	$_GET = array('page' => 'article', 'r' => array('x'));
	pg_assert_false(pg_page_cache_record_shown(array('page_id' => 5, 'page_name' => 'article', 'page_type' => 'standard', 'access_control_type' => 'public')));
	$_GET = $saved;
}

// The router: a code passes to the lookup under a key of its own, the bare
// page's key is what it was.
function test_page_cache_news_router()
{
	$serve = array('ttl' => 120, 'file' => true, 'generation_known' => true, 'method' => 'GET', 'uri' => '/article?r=AB12',
		'host' => 'www.example.com', 'hostname' => 'www.example.com', 'cookies' => array());

	pg_assert_same('', pg_page_cache_serve_check($serve));
	pg_assert_same('query', pg_page_cache_serve_check(array('uri' => '/article?r=AB12&x=1') + $serve));
	pg_assert_same('marker', pg_page_cache_serve_check(array('cookies' => array('pg_nc' => '1')) + $serve));
	pg_assert_same('signed_in', pg_page_cache_serve_check(array('cookies' => array('software' => array('auth' => 'x'))) + $serve));

	$parts = array('scheme' => 'https', 'forwarded' => '', 'host' => 'www.example.com', 'path' => '/article?r=AB12', 'version' => '1');
	$bare = pg_page_cache_key($parts);
	pg_assert_same($bare, pg_page_cache_key($parts + array('record' => '')), 'no record: the page\'s own key');
	pg_assert_true($bare !== pg_page_cache_key($parts + array('record' => 'AB12')), 'a record\'s copy is not the page\'s');
	pg_assert_true(pg_page_cache_key($parts + array('record' => 'AB12')) !== pg_page_cache_key($parts + array('record' => 'ab12')), 'nor another record\'s');
}

// No shared cache keeps a record's page: the copy remembers it, so a hit says
// the same as the drawn answer.
function test_page_cache_news_record_copy_is_private()
{
	$meta = array('created' => 5, 'headers' => array(), 'page_id' => 3);
	pg_assert_same(true, pg_page_cache_unpack(pg_page_cache_pack($meta + array('record' => true), 'x'))['meta']['record']);
	pg_assert_same(false, pg_page_cache_unpack(pg_page_cache_pack($meta, 'x'))['meta']['record'], 'any other page');
	pg_assert_same(false, pg_page_cache_unpack("{\"v\":1,\"created\":5,\"headers\":[]}\nx")['meta']['record'], 'an older copy');
	pg_assert_same('Cache-Control: private, max-age=0', pg_page_cache_headers(120, true)[0]);
}
