<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for orders.legal_acceptance on a store with the legal documents and
 * the KVKK notice off: the redirect still keeps the checkout's language, the
 * JSON says no document was shown, and a payment service's message that
 * completes the order reads no acceptance from it and keeps no copies.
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

function legal_acceptance_documents_off_test_function_text($path, $name)
{
	$source = (string) file_get_contents($path);
	$start = strpos($source, 'function ' . $name . '(');

	if ($start === false) {
		return '';
	}

	$end = strpos($source, "\n}\n", $start);

	return substr($source, $start, ($end === false ? strlen($source) : $end + 3) - $start);
}

// With the documents off the JSON keeps the language and says none was shown.
function test_legal_acceptance_documents_off_json()
{
	$json = json_decode(pg_order_legal_acceptance_json(array('preinfo'), '10.0.0.1', 'UA', 1760900000, 'en', false), true);

	pg_assert_same(array(), $json['types'], 'no document shown: no type accepted, whatever was posted');
	pg_assert_same('en', $json['pg_lang'], 'the checkout\'s language is kept');
	pg_assert_same(false, $json['shown'], 'marked as no document shown');
	pg_assert_same('', $json['ip'], 'no document shown: no address kept');
	pg_assert_same('', $json['user_agent'], 'no document shown: no browser kept');

	$json = json_decode(pg_order_legal_acceptance_json(array('preinfo'), '10.0.0.1', 'UA', 1760900000, 'en'), true);
	pg_assert_false(array_key_exists('shown', $json), 'documents shown: the JSON keeps its shape');
}

// Read back: no acceptance, the language, and shown false; NULL stays the
// required two accepted and shown.
function test_legal_acceptance_documents_off_read()
{
	$off = pg_order_legal_acceptance_json(array(), '10.0.0.1', 'UA', 1760900000, 'en', false);
	$read = pg_order_legal_acceptance_read($off, '10.0.0.2', 1, array('en'));

	pg_assert_same(array(), $read['types'], 'nothing read as accepted');
	pg_assert_same('en', $read['language'], 'the language for the receipt');
	pg_assert_false($read['shown'], 'no document was shown');

	pg_assert_true(pg_order_legal_acceptance_read(null, '', 1)['shown'], 'NULL: shown, as before');
	pg_assert_same(array('preinfo', 'contract'), pg_order_legal_acceptance_read(null, '', 1)['types'], 'NULL: the required two, as before');
	pg_assert_true(pg_order_legal_acceptance_read('{"types":[]}', '', 1)['shown'], 'a row written before the key: shown');
	pg_assert_true(pg_order_legal_acceptance_read('{"types":[],"shown":"no"}', '', 1)['shown'], 'only a false value means none shown');
}

// No document shown: the completion keeps no copies.
function test_legal_acceptance_documents_off_keeps_no_copies()
{
	pg_assert_false(pg_order_complete_keeps_legal_documents(array('legal_acceptance' => array('ip' => '10.0.0.1', 'shown' => false))), 'none shown: none kept');
	pg_assert_true(pg_order_complete_keeps_legal_documents(array('legal_acceptance' => array('ip' => '10.0.0.1', 'shown' => true))), 'shown: kept');
	pg_assert_true(pg_order_complete_keeps_legal_documents(array('legal_acceptance' => array('ip' => '10.0.0.1'))), 'no key: kept, as before');

	$completion = legal_acceptance_documents_off_test_function_text(PG_FUNCTIONS_DIR . '/includes/fn/order_completion.php', 'pg_order_complete_from_payment');
	pg_assert_contains("'shown' => \$legal['shown']", $completion, 'the payment message passes whether the documents were shown');
}

// The redirect writes the JSON on every store, not only while a document is on.
function test_legal_acceptance_documents_off_redirect_writes_json()
{
	$submit = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/submit_order.php');

	pg_assert_false(strpos($submit, "'legal_acceptance' => (pg_legal_documents_enabled() || pg_legal_kvkk_enabled())\n") !== false, 'no NULL while the documents are off');
	pg_assert_contains("pg_tr_active() ? pg_tr_language() : '',\n                            pg_legal_documents_enabled() || pg_legal_kvkk_enabled(),\n                            pg_legal_acceptance_source()),\n", $submit, 'the shown flag follows the two switches');
}
