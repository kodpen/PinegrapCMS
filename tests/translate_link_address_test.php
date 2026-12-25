<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a translated text with a link to a page of the site
 * ({path}page), or with a space or a non-ASCII letter in an address
 * (includes/translate/addresses.php): the DOM serializer of libxml
 * percent-encodes such an address, so the text extraction stored was not the
 * text the page asked for and the paragraph stayed in the source language.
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

// Three link addresses a serializer rewrites, one it does not.
function translate_link_address_values()
{
	return array('{path}contact', 'https://example.de/neue preise', '{path}über-uns', 'https://example.com/a?b=1&amp;c=2');
}

// A serializer that encodes on every libxml, as 2.9 does by itself.
function translate_link_address_encoding_serializer($node)
{
	return preg_replace_callback('~(\s(?:href|src|action)=")([^"]*)(")~', function ($m) {
		return $m[1] . preg_replace_callback('~[^A-Za-z0-9_.!\~*\'()@/:=?;#%&,+-]~', function ($c) {
			return sprintf('%%%02X', ord($c[0]));
		}, $m[2]) . $m[3];
	}, pg_dom_html($node));
}

// A stand-in for the store that writes down what it was asked.
function translate_link_address_store($table, &$asked)
{
	$asked = array();

	return function ($value, $formats) use ($table, &$asked) {
		foreach ($formats as $format) {
			$normalized = pg_tr_normalize($value, $format);
			$asked[] = $normalized;

			if (isset($table[$normalized])) {
				return array($table[$normalized], $format);
			}
		}

		return null;
	};
}

// The text that is stored is the text the page asks for, whatever the
// serializer does to an address, in a leaf block and beside blocks.
function test_translate_link_address_is_stored_as_the_record_holds_it()
{
	foreach (translate_link_address_values() as $address) {
		$link = 'Write <a href="' . $address . '">to us</a> today';

		foreach (array(null, 'translate_link_address_encoding_serializer') as $serializer) {
			$name = $address . ($serializer ? ' (encoding serializer)' : '');

			pg_assert_same(array(array($link, 'inline')), pg_tr_html_text_segments('<ul><li data-id="{path}">' . $link . '</li></ul>', $serializer), $name . ' in a list item');
			pg_assert_same(array(array($link, 'inline'), array('Second', 'text')), pg_tr_html_text_segments('<div>' . $link . '<p>Second</p></div>', $serializer), $name . ' beside a block');
		}
	}
}

// Extraction and drawing meet for every one of them.
function test_translate_link_address_paragraph_is_drawn_translated()
{
	foreach (translate_link_address_values() as $address) {
		$html = '<p>Write <a href="' . $address . '" data-bs-toggle="tooltip" id="c">to us</a> today</p>';
		$table = array();

		foreach (pg_tr_html_text_segments($html, 'translate_link_address_encoding_serializer') as $segment) {
			$table[$segment[0]] = str_replace(array('Write', 'to us', 'today'), array('Schreiben Sie', 'uns', 'heute'), $segment[0]);
		}

		$lookup = translate_link_address_store($table, $asked);

		pg_assert_same('<p>Schreiben Sie <a href="' . $address . '" data-bs-toggle="tooltip" id="c">uns</a> heute</p>', pg_tr_render_db_words($html, $lookup), $address);
		$asked = array();
		pg_tr_render_inline(substr($html, 3, -4), $lookup);
		pg_assert_same(1, count($asked), $address . ': one question');
	}
}

// A site that stored the encoded form draws its translations before the next
// scan, with the page's own address and attributes.
function test_translate_link_address_finds_the_encoded_text()
{
	$lookup = translate_link_address_store(array(
		'See <a href="%7Bpath%7Dprix">prices</a>'               => 'Voir <a href="%7Bpath%7Dprix">les prix</a>',
		'See <a href="{path}%C3%BCber%20uns">about</a>'         => 'Siehe <a href="{path}%C3%BCber%20uns">über uns</a>',
		'<a href="%7Bpath%7Da">One</a> <a href="%7Bpath%7Db">two</a>' => '<a href="%7Bpath%7Db">Zwei</a> <a href="%7Bpath%7Da">eins</a>',
		'See <a href="%7Bpath%7Dold">it</a>'                    => 'Voir <a href="%7Bpath%7Dfr-old">cela</a>',
	), $asked);

	pg_assert_same('Voir <a href="{path}prix" data-x="1">les prix</a>', pg_tr_render_inline('See <a href="{path}prix" data-x="1">prices</a>', $lookup, ''), 'braces');
	pg_assert_same('Siehe <a href="{path}über uns">über uns</a>', pg_tr_render_inline('See <a href="{path}über uns">about</a>', $lookup, ''), 'the longer list of kept letters');
	pg_assert_same('<a href="{path}b" id="b">Zwei</a> <a href="{path}a" id="a">eins</a>', pg_tr_render_inline('<a href="{path}a" id="a">One</a> <a href="{path}b" id="b">two</a>', $lookup, ''), 'links in another order');
	pg_assert_same('Voir <a href="{path}fr-old">cela</a>', pg_tr_render_inline('See <a href="{path}old">it</a>', $lookup, ''), 'an address of the translator\'s own');
	pg_assert_same('Voir <a href="/shop/fr-old">cela</a>', pg_tr_render_inline('See <a href="/shop/old">it</a>', $lookup, '/shop/'), 'an address of the translator\'s own on a finished page');
}

// By the time a finished page or an e-mail is translated {path} is the site's
// directory; the text is stored with {path}, whole or encoded.
function test_translate_link_address_on_a_finished_page()
{
	foreach (array('/', '/shop/') as $path) {
		foreach (array('{path}prix', '%7Bpath%7Dprix') as $stored) {
			$lookup = translate_link_address_store(array('See <a href="' . $stored . '">prices</a>' => 'Voir <a href="' . $stored . '">les prix</a>'), $asked);

			pg_assert_same('Voir <a href="' . $path . 'prix">les prix</a>', pg_tr_render_inline('See <a href="' . $path . 'prix">prices</a>', $lookup, $path), $path . ' ' . $stored);
		}
	}

	pg_assert_same(array(), pg_tr_address_twins('<a href="//cdn.example.com/x">x</a>', '/'), 'another host is not a page of the site');
	pg_assert_same(array(), pg_tr_address_twins('<a href="/other/x">x</a>', '/shop/'), 'an address outside the site\'s directory');
}

// The variants of a product stand in a script of the page.
function test_translate_link_address_in_a_variant()
{
	$lookup = translate_link_address_store(array('See <a href="%7Bpath%7Dcare">care</a>' => 'Siehe <a href="%7Bpath%7Dcare">Pflege</a>'), $asked);

	pg_assert_same(array('d' => 'Siehe <a href="{path}care">Pflege</a>'), json_decode(pg_tr_render_json_strings(json_encode(array('d' => 'See <a href="{path}care">care</a>')), $lookup), true), 'inline value');
}

// A text without such an address costs one question, found or not.
function test_translate_link_address_asks_no_more_than_needed()
{
	$lookup = translate_link_address_store(array('A <b>bold</b> word' => 'Ein <b>fettes</b> Wort'), $asked);

	foreach (array('A <b>bold</b> word', 'No <b>translation</b> here', 'An <a href="https://example.com/a?b=1">outside</a> link', 'A <a href="#part">part</a>') as $html) {
		$asked = array();
		pg_tr_render_inline($html, $lookup, '/');
		pg_assert_same(1, count($asked), $html);
	}

	$asked = array();
	pg_tr_render_inline('A <a href="{path}page">page</a>', $lookup, '/');
	pg_assert_same(2, count($asked), 'a page of the site: once more');
}

// What the next scan writes: the old text's translation with its state and
// reviewer goes to the new text, which keeps a better one of its own.
function test_translate_link_address_translation_is_handed_over()
{
	$text = 'See <a href="{path}prix">prices</a>';
	$old = array('string_id' => 5, 'used' => 0, 'language' => 'fr', 'text' => 'Voir <a href="%7Bpath%7Dprix">les prix</a>', 'engine' => 'manual',
		'status' => 'reviewed', 'suspicious' => 0, 'updated_by' => 7, 'created_at' => 100, 'updated_at' => 200);
	$pairs = array(array('id' => 9, 'text' => $text, 'old' => $old));
	$written = array_merge($old, array('string_id' => 9, 'text' => 'Voir <a href="{path}prix">les prix</a>'));
	unset($written['used']);

	pg_assert_same(array('write' => array($written), 'drop' => array(array(5, 'fr'))), pg_tr_addresses_hand_over_plan($pairs, array()), 'none of its own');
	pg_assert_same(array($written), pg_tr_addresses_hand_over_plan($pairs, array('9|fr' => 'machine'))['write'], 'a reviewed one over an engine\'s');
	pg_assert_same(array('write' => array(), 'drop' => array()), pg_tr_addresses_hand_over_plan($pairs, array('9|fr' => 'reviewed')), 'two reviewed ones: neither is lost');

	$pairs[0]['old']['used'] = 1;
	pg_assert_same(array(), pg_tr_addresses_hand_over_plan($pairs, array())['drop'], 'still used by another record');

	$pairs[0]['old'] = array_merge($old, array('status' => 'machine'));
	pg_assert_same(array('write' => array(), 'drop' => array(array(5, 'fr'))), pg_tr_addresses_hand_over_plan($pairs, array('9|fr' => 'machine')), 'an engine\'s stays out of the way');
}

// Every writer that knows the texts hands them over once their uses stand.
function test_translate_link_address_every_writer_hands_over()
{
	$content = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/translate/content.php');
	$extract = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/translate/extract.php');

	pg_assert_same(2, substr_count($content, 'pg_tr_addresses_hand_over('), 'one owner and a whole type');
	pg_assert_same(1, substr_count($extract, 'pg_tr_addresses_hand_over('), 'a page');
}
