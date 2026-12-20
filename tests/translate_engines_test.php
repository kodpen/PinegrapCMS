<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the content translation engines' pure parts: the language codes
 * and the protection Google Cloud Translation is sent
 * (includes/translate/engine_google.php), and how a Pinegrap AI answer is
 * read (includes/translate/engine_ai.php, includes/translate/context.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/translate/store.php');
require_once(PG_FUNCTIONS_DIR . '/includes/translate/engines.php');

// Google's "pt" is Brazilian Portuguese: the site's Portuguese (Portugal)
// asks for pt-PT, and a Brazilian source into Portuguese is no same-language
// pair Google refuses.
function test_translate_engines_google_portuguese_codes()
{
	pg_assert_same('pt-PT', pg_tr_google_code('pt'), 'Portuguese (Portugal) as the target');
	pg_assert_same('pt', pg_tr_google_code('pt-BR'), 'Portuguese (Brazil) as the target');
	pg_assert_same('pt', pg_tr_google_code('pt', 'source'), 'Portuguese as the source');
	pg_assert_same('pt', pg_tr_google_code('pt-BR', 'source'), 'Brazilian Portuguese as the source');
	pg_assert_same('zh-TW', pg_tr_google_code('zh-TW'), 'Traditional Chinese');
	pg_assert_same('de', pg_tr_google_code('de', 'source'), 'any other code as it is');
}

// A token or a kept term inside a tag's attribute is left alone: a span put
// there would end the attribute at its first quote and break the tag.
function test_translate_engines_google_protect_skips_tags()
{
	$keep = array(array('Pinegrap', false));

	pg_assert_same('<a href="https://pinegrap.com/">Visit <span class="notranslate">Pinegrap</span></a>',
		pg_tr_google_protect('<a href="https://pinegrap.com/">Visit Pinegrap</a>', $keep), 'a kept term in an address');
	pg_assert_same('<a href="/cart?n={var:1}">Cart <span class="notranslate">^^cart_count^^</span></a>',
		pg_tr_google_protect('<a href="/cart?n={var:1}">Cart ^^cart_count^^</a>'), 'a token in an address');
	pg_assert_same('Hello <span class="notranslate">{var:1}</span>', pg_tr_google_protect('Hello {var:1}'), 'a plain text');
}

// A kept term is found in stored inline HTML, where its ampersand is &amp;
// and a space may be a no-break space, as well as in plain text.
function test_translate_engines_google_protect_kept_term_in_entity_form()
{
	$keep = array(array('Ben & Jerry', false), array('Kodpen CMS', false));

	pg_assert_same('I like <span class="notranslate">Ben &amp; Jerry</span> and <span class="notranslate">Kodpen&nbsp;CMS</span>',
		pg_tr_google_protect('I like Ben &amp; Jerry and Kodpen&nbsp;CMS', $keep), 'entity forms');
	pg_assert_same('<span class="notranslate">Ben & Jerry</span>, <span class="notranslate">Kodpen CMS</span>',
		pg_tr_google_protect('Ben & Jerry, Kodpen CMS', $keep), 'plain forms');
	pg_assert_same('<span class="notranslate">Kodpen&#160;CMS</span> or <span class="notranslate">Kodpen' . "\u{00A0}" . 'CMS</span> or <span class="notranslate">Kodpen CMS</span>',
		pg_tr_google_protect("Kodpen&#160;CMS or Kodpen\u{00A0}CMS or Kodpen CMS", $keep), 'the term twice and more');
	pg_assert_same('Ben &amp; Jerrys', pg_tr_google_protect('Ben &amp; Jerrys', $keep), 'still a whole word');
}

// The runs splitter and the same-as-source check see a kept term in entity
// form as a fixed piece.
function test_translate_engines_kept_term_in_entity_form_is_fixed()
{
	$keep = array(array('Ben & Jerry', false));
	$pieces = pg_tr_runs_split('<b>Ben &amp; Jerry</b> ice cream and Ben &amp; Jerry', 'inline', $keep);

	pg_assert_same(array('ice cream and'), pg_tr_runs_only($pieces), 'only the words around the term are runs');
	pg_assert_same('<b>Ben &amp; Jerry</b> Eis und Ben &amp; Jerry', pg_tr_runs_join($pieces, array('Eis und'), 'inline'), 'joined back');

	$check = pg_tr_result_check('<b>Ben &amp; Jerry</b>', '<b>Ben &amp; Jerry</b>', 'inline', $keep);
	pg_assert_true(empty($check['suspicious']), 'a text that is only the kept term is not suspicious');
}

// What the protection wraps comes back as it was.
function test_translate_engines_google_unprotect_round_trip()
{
	$text = '<b>Merhaba</b> ^^first_name^^, <a href="https://pinegrap.com/">Pinegrap</a>';
	$keep = array(array('Pinegrap', false));

	pg_assert_same($text, pg_tr_google_unprotect(pg_tr_google_protect($text, $keep)), 'protect then unprotect');
}

// The answer may run as long as the batch's texts: a long product description
// alone in a batch is not cut at a fixed 2,000 tokens, every time it is sent.
function test_translate_engines_ai_max_tokens_follow_the_texts()
{
	$short = array(array('text' => 'Hello'), array('text' => 'Add to cart'));
	$long = array(array('text' => str_repeat('Ürün açıklaması. ', 300)));

	pg_assert_same(2000, pg_tr_ai_max_tokens($short), 'short texts keep the floor');
	pg_assert_true(pg_tr_ai_max_tokens($long) > mb_strlen($long[0]['text']), 'a long text gets a token a character');
	pg_assert_same(8000, pg_tr_ai_max_tokens(array(array('text' => str_repeat('a', 20000)))), 'never past what every provider takes');
}

// A small model often answers in the request's own shape, a list of items:
// its translations are read by id. An answer with nothing readable in it is
// unreadable (null), so the batch is asked once more.
function test_translate_engines_ai_answer_as_a_list()
{
	pg_assert_same(array('12' => 'Merhaba', '15' => 'Sepete ekle'),
		pg_tr_ai_parse_answer('[{"id":"12","text":"Merhaba","format":"text"},{"id":15,"translation":"Sepete ekle"}]'), 'the request\'s shape');
	pg_assert_same(array('12' => 'Merhaba'), pg_tr_ai_parse_answer('```json' . "\n" . '{"12": "Merhaba"}' . "\n```"), 'the object asked for');
	pg_assert_same(null, pg_tr_ai_parse_answer('{"translations": {"12": "Merhaba"}}'), 'nothing readable');
	pg_assert_same(null, pg_tr_ai_parse_answer('[]'), 'an empty list');
}

// Google's error tells whether trying again can help. A bad key (Google sends
// it as 400 API_KEY_INVALID), a refused request or a missing permission is
// lasting; a rate or quota limit is passing even when it comes as 403, and
// 429, 5xx and a lost connection are always passing.
function test_translate_engines_google_error_lasting()
{
	$bad_key = array('error' => array(
		'code' => 400,
		'message' => 'API key not valid. Please pass a valid API key.',
		'errors' => array(array('message' => 'API key not valid. Please pass a valid API key.', 'domain' => 'global', 'reason' => 'badRequest')),
		'status' => 'INVALID_ARGUMENT',
		'details' => array(array('@type' => 'type.googleapis.com/google.rpc.ErrorInfo', 'reason' => 'API_KEY_INVALID', 'domain' => 'googleapis.com')),
	));
	$denied = array('error' => array(
		'code' => 403,
		'message' => 'Permission denied on the service.',
		'errors' => array(array('domain' => 'global', 'reason' => 'forbidden')),
		'status' => 'PERMISSION_DENIED',
	));
	$daily = array('error' => array(
		'code' => 403,
		'message' => 'Daily Limit Exceeded',
		'errors' => array(array('domain' => 'usageLimits', 'reason' => 'dailyLimitExceeded')),
	));
	$user_rate = array('error' => array('code' => 403, 'errors' => array(array('reason' => 'userRateLimitExceeded'))));
	$exhausted = array('error' => array('code' => 403, 'status' => 'RESOURCE_EXHAUSTED'));
	$rate_info = array('error' => array('code' => 403, 'details' => array(array('reason' => 'RATE_LIMIT_EXCEEDED'))));

	pg_assert_same(true, pg_tr_google_error_lasting(400, $bad_key), 'a bad key');
	pg_assert_same(true, pg_tr_google_error_lasting(400, array('error' => array('code' => 400, 'message' => 'Bad language pair: en|zz'))), 'a refused language pair');
	pg_assert_same(true, pg_tr_google_error_lasting(400, null), 'a 400 without a readable body');
	pg_assert_same(true, pg_tr_google_error_lasting(401, null), 'no permission');
	pg_assert_same(true, pg_tr_google_error_lasting(403, $denied), 'the API not allowed for the key');
	pg_assert_same(false, pg_tr_google_error_lasting(403, $daily), 'a daily quota');
	pg_assert_same(false, pg_tr_google_error_lasting(403, $user_rate), 'a per-user rate limit');
	pg_assert_same(false, pg_tr_google_error_lasting(403, $exhausted), 'RESOURCE_EXHAUSTED');
	pg_assert_same(false, pg_tr_google_error_lasting(403, $rate_info), 'RATE_LIMIT_EXCEEDED in the details');
	pg_assert_same(false, pg_tr_google_error_lasting(429, null), 'too many requests');
	pg_assert_same(false, pg_tr_google_error_lasting(500, null), 'a server fault');
	pg_assert_same(false, pg_tr_google_error_lasting(503, $denied), 'unavailable');
	pg_assert_same(false, pg_tr_google_error_lasting(0, null), 'no connection');
}
