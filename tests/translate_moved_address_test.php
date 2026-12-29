<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the translations of a site that moved to a new Hostname
 * (pg_tr_moved_spellings(), includes/translate/addresses.php): Find & Replace
 * writes the new address into a paragraph, which made it a text without a
 * translation, and a paragraph translated by hand went back to the source
 * language on every translated page.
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
require_once(PG_FUNCTIONS_DIR . '/includes/translate/content.php');

// The translation of $text on a site that moved from old.example.test to
// shop.example.test, out of a store of old texts.
function translate_moved_address_found($text, $store)
{
	return pg_tr_moved_find($text, array('shop.example.test', 'old.example.test'), function ($spelling) use ($store) {
		return isset($store[$spelling]) ? array($store[$spelling], 'inline') : null;
	});
}

function test_translate_moved_address_keeps_the_translation()
{
	$store = array(
		'Bkz. <a href="http://old.example.test/blog">rehber</a>.'                  => 'See <a href="http://old.example.test/blog">the guide</a>.',
		'Bize <a href="http://old.example.test/">old.example.test</a> adresinden ulaşın.' => 'Reach us at <a href="http://old.example.test/">old.example.test</a>.',
		'Yazın: info@old.example.test'                                              => 'Write to info@old.example.test',
	);

	pg_assert_same('See <a href="http://shop.example.test/blog">the guide</a>.', translate_moved_address_found('Bkz. <a href="http://shop.example.test/blog">rehber</a>.', $store)[0], 'a link');
	pg_assert_same('See <a href="https://shop.example.test/blog">the guide</a>.', translate_moved_address_found('Bkz. <a href="https://shop.example.test/blog">rehber</a>.', $store)[0], 'a link that became https with the move');
	pg_assert_same('Reach us at <a href="http://shop.example.test/">shop.example.test</a>.', translate_moved_address_found('Bize <a href="http://shop.example.test/">shop.example.test</a> adresinden ulaşın.', $store)[0], 'the address in the words too');
	pg_assert_same('Write to info@shop.example.test', translate_moved_address_found('Yazın: info@shop.example.test', $store)[0], 'a plain text');
}

// Only the link moved: the address the visitor reads is still the old one in
// both languages.
function test_translate_moved_address_changes_what_the_text_changed()
{
	$store = array('<a href="http://old.example.test/">old.example.test</a> sitesi' => 'The site <a href="http://old.example.test/">old.example.test</a>');

	pg_assert_same('The site <a href="http://shop.example.test/">old.example.test</a>', translate_moved_address_found('<a href="http://shop.example.test/">old.example.test</a> sitesi', $store)[0]);
}

function test_translate_moved_address_asks_nothing_more_elsewhere()
{
	$moved = array('shop.example.test', 'old.example.test');

	foreach (array('Hızlı kargo.', 'www.shop.example.test', 'shop.example.test.tr', 'shop.example.test:8080', 'myshop.example.test', 'old.example.test') as $text) {
		pg_assert_same(array(), pg_tr_moved_spellings($text, $moved), $text);
	}

	pg_assert_same(array(), pg_tr_moved_spellings('shop.example.test', null), 'a site that never moved');
	pg_assert_same(null, pg_tr_moved_hosts_of('shop.example.test', ''), 'no move kept');
	pg_assert_same(null, pg_tr_moved_hosts_of('shop.example.test', 'shop.example.test|5'), 'back at its own address');
	pg_assert_same($moved, pg_tr_moved_hosts_of('Shop.example.test', 'old.example.test|5'), 'moved');
}

// The next scan stores the new wording: the old text's translation goes to
// it with its reviewer, so nothing is sent to an engine again.
function test_translate_moved_address_is_handed_over()
{
	$old = array('string_id' => 5, 'language' => 'en', 'text' => 'See http://old.example.test/blog', 'engine' => 'manual', 'status' => 'reviewed', 'suspicious' => 0, 'updated_by' => 3, 'created_at' => 1, 'updated_at' => 2, 'used' => 0);
	$spelling = pg_tr_moved_spellings('Bkz. http://shop.example.test/blog', array('shop.example.test', 'old.example.test'))[0];

	pg_assert_same('Bkz. http://old.example.test/blog', $spelling['text']);

	$plan = pg_tr_addresses_hand_over_plan(array(array('id' => 9, 'text' => 'Bkz. http://shop.example.test/blog', 'moved' => $spelling, 'old' => $old)), array());

	pg_assert_same('See http://shop.example.test/blog', $plan['write'][0]['text']);
	pg_assert_same(array(9, 'reviewed', 3), array($plan['write'][0]['string_id'], $plan['write'][0]['status'], $plan['write'][0]['updated_by']));
	pg_assert_same(array(array(5, 'en')), $plan['drop']);
}

function test_translate_moved_address_is_asked_where_a_text_is_drawn()
{
	$content = file_get_contents(PG_FUNCTIONS_DIR . '/includes/translate/content.php');
	$body = substr($content, strpos($content, 'function pg_tr_db_text('), 2600);

	pg_assert_contains('pg_tr_moved_find(', $body, 'a text without a translation is asked for under the earlier address');
}
