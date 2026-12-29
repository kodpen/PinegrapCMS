<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a gift card e-mail whose page was deleted: it goes out as plain
 * text with the card's code (pg_order_gift_card_email_line()).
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

function test_gift_card_email_of_a_deleted_page_carries_the_code()
{
	$line = array('gift_card_email_format' => 'html', 'gift_card_email_page_id' => 77, 'gift_card_email_body' => '');

	pg_assert_same($line, pg_order_gift_card_email_line($line, true), 'the page is there: the line stays');

	$plain = pg_order_gift_card_email_line($line, false);
	pg_assert_same('plain_text', $plain['gift_card_email_format'], 'a deleted page: plain text');
	foreach (array('^^code^^', '^^amount^^', '[[' . lang('From') . ': ^^from_name^^]]', '[[^^message^^]]') as $part) {
		pg_assert_true(strpos($plain['gift_card_email_body'], $part) !== false, 'the text has ' . $part);
	}

	$line['gift_card_email_body'] = 'Enter ^^code^^ at the checkout.';
	$plain = pg_order_gift_card_email_line($line, false);
	pg_assert_same('Enter ^^code^^ at the checkout.', $plain['gift_card_email_body'], 'the product\'s own plain text, when it has the code');

	$line['gift_card_email_body'] = 'A gift for you.';
	$plain = pg_order_gift_card_email_line($line, false);
	pg_assert_true(strpos($plain['gift_card_email_body'], '^^code^^') !== false, 'not a text without the code');

	$line['gift_card_email_format'] = 'plain_text';
	pg_assert_same($line, pg_order_gift_card_email_line($line, false), 'a plain text e-mail needs no page');
}

// The product form chooses plain text and asks for no body.
function test_gift_card_plain_text_email_without_a_body_carries_the_code()
{
	foreach (array('', " \n", null) as $body) {
		$line = pg_order_gift_card_email_line(array('gift_card_email_format' => 'plain_text', 'gift_card_email_page_id' => 0, 'gift_card_email_body' => $body), true);

		pg_assert_same('plain_text', $line['gift_card_email_format']);
		pg_assert_contains('^^code^^', (string) $line['gift_card_email_body'], 'the mail has content, and the code');
	}
}

function test_gift_card_email_line_is_asked_for_every_format()
{
	$source = pg_test_function_source('pg_order_complete_line_gift_cards');

	pg_assert_contains("pg_order_gift_card_email_line(\$line, (\$line['gift_card_email_format'] == 'plain_text')", $source, 'a plain text e-mail too');
}
