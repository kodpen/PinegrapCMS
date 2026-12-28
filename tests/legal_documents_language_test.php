<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the language the legal documents of an order completed by a
 * payment service's message are kept in: the checkout's language, kept in
 * orders.legal_acceptance at the redirect, and the request's language held
 * around the store and let go again.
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

function legal_documents_language_test_function_text($path, $name)
{
	$source = (string) file_get_contents($path);
	$start = strpos($source, 'function ' . $name . '(');

	if ($start === false) {
		return '';
	}

	$end = strpos($source, "\n}\n", $start);

	return substr($source, $start, ($end === false ? strlen($source) : $end + 3) - $start);
}

// The redirect keeps the checkout's language; the site's own language is ''.
function test_legal_documents_language_kept_at_the_redirect()
{
	$json = json_decode(pg_order_legal_acceptance_json(array('preinfo'), '10.0.0.1', 'UA', 1760900000, 'en'), true);
	pg_assert_same('en', $json['pg_lang'], 'the pg_lang value the form carried');

	$json = json_decode(pg_order_legal_acceptance_json(array('preinfo'), '10.0.0.1', 'UA', 1760900000), true);
	pg_assert_same('', $json['pg_lang'], 'the site\'s own language: empty');

	$submit = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/submit_order.php');
	pg_assert_contains("\$total_at,\n                            pg_tr_active() ? pg_tr_language() : '',", $submit, 'the redirect writes the language the checkout was served in');
}

// Read back: the key when the site still serves the language, else ''.
function test_legal_documents_language_read()
{
	$served = array('en', 'de');
	$with = pg_order_legal_acceptance_json(array('preinfo', 'contract'), '10.0.0.1', 'UA', 1760900000, 'en');

	pg_assert_same('en', pg_order_legal_acceptance_read($with, '', 1, $served)['language'], 'a served language');
	pg_assert_same('', pg_order_legal_acceptance_read($with, '', 1, array('de'))['language'], 'a language no longer served: the site\'s own');
	pg_assert_same('', pg_order_legal_acceptance_read($with, '', 1)['language'], 'nothing served: the site\'s own');

	$without = '{"types":["preinfo"],"ip":"10.0.0.1","user_agent":"UA","at":1760900000}';
	pg_assert_same('', pg_order_legal_acceptance_read($without, '', 1, $served)['language'], 'a row written before the key');
	pg_assert_same('', pg_order_legal_acceptance_read(null, '', 1, $served)['language'], 'NULL');
	pg_assert_same('', pg_order_legal_acceptance_read('{"types":[],"pg_lang":["en"]}', '', 1, $served)['language'], 'not a text');
	pg_assert_same('', pg_order_legal_acceptance_read('{"types":[],"pg_lang":"../en"}', '', 1, array('../en'))['language'], 'not a language code');
}

// The rule a posted pg_lang goes through: an enabled language, not the source.
function test_legal_documents_language_served_code()
{
	$on = array('code' => 'en', 'enabled' => 1);

	pg_assert_same('en', pg_tr_served_code('en', $on, 'tr'), 'an enabled target language');
	pg_assert_same('', pg_tr_served_code('en', array('code' => 'en', 'enabled' => 0), 'tr'), 'turned off');
	pg_assert_same('', pg_tr_served_code('en', null, 'tr'), 'removed');
	pg_assert_same('', pg_tr_served_code('tr', array('code' => 'tr', 'enabled' => 1), 'tr'), 'the source language');
	pg_assert_same('', pg_tr_served_code('', $on, 'tr'), 'empty');
	pg_assert_same('', pg_tr_served_code('e n', $on, 'tr'), 'not a code');

	$define = legal_documents_language_test_function_text(PG_FUNCTIONS_DIR . '/includes/fn/translate.php', 'pg_tr_define_from_request');
	pg_assert_contains('pg_tr_request_language($code)', $define, 'a posted form goes through the same rule');
}

// The hold gives the request the language and gives it back, even on a throw.
function test_legal_documents_language_hold()
{
	pg_assert_same('', pg_tr_language(), 'no language before');
	$own = lang(array('info' => true));

	$seen = pg_tr_hold_language('en', function () {
		return array(pg_tr_language(), lang(array('info' => true)));
	});

	pg_assert_same(array('en', 'en'), $seen, 'held while the builder runs');
	pg_assert_same('', pg_tr_language(), 'let go after');
	pg_assert_same($own, lang(array('info' => true)), 'lang() back to the request\'s');

	$nested = pg_tr_hold_language('de', function () {
		return pg_tr_hold_language('en', 'pg_tr_language') . pg_tr_language();
	});
	pg_assert_same('ende', $nested, 'a hold inside a hold gives the outer one back');

	try {
		pg_tr_hold_language('en', function () {
			throw new RuntimeException('x');
		});
	} catch (RuntimeException $e) {
	}

	pg_assert_same('', pg_tr_language(), 'let go after a throw');
	pg_assert_same('done', pg_tr_hold_language('', function () {
		return 'done';
	}), 'no language: the builder runs as it is');
}

// The completion from a payment message carries the language to the store.
function test_legal_documents_language_completion_carries_it()
{
	$fn = PG_FUNCTIONS_DIR . '/includes/fn/order_completion.php';
	$from_payment = legal_documents_language_test_function_text($fn, 'pg_order_complete_from_payment');

	pg_assert_contains('pg_tr_served_languages())', $from_payment, 'read against the languages the site serves now');
	pg_assert_contains("'language' => \$legal['language']", $from_payment, 'the context carries it');

	$complete = legal_documents_language_test_function_text($fn, 'pg_order_complete');
	pg_assert_contains("pg_tr_in_language((string) (\$legal['language'] ?? ''), function () use (", $complete, 'the store runs in it');
	pg_assert_contains('pg_legal_documents_store(', $complete, 'the store');

	$in = legal_documents_language_test_function_text(PG_FUNCTIONS_DIR . '/includes/fn/translate.php', 'pg_tr_in_language');
	pg_assert_contains('pg_tr_request_language(', $in, 'checked again when drawn');
	pg_assert_contains('pg_tr_hold_language(', $in, 'and held');
}
