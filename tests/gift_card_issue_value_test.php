<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for pg_order_gift_card_value() (includes/fn/order_completion.php):
 * the base balance of a gift card an order issues, from the line's price in
 * the order's currency.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// An order in the base currency issues a card worth the line's price.
function test_gift_card_value_base_order_is_the_price()
{
	pg_assert_same(5000, pg_order_gift_card_value(5000, 1.0));
	pg_assert_same(5000, pg_order_gift_card_value('5000', 1.0));
}

// A card bought for 50.00 EUR at 35.12345678 is worth 1,756.18 TRY, not
// 50.00 TRY: the balance is kept in the base currency.
function test_gift_card_value_market_order_is_converted_to_base()
{
	pg_assert_same(175618, pg_order_gift_card_value(5000, 35.12345678));
}

// The card pays its price again in a cart of that currency at that rate.
function test_gift_card_value_pays_its_price_again()
{
	$rate = 35.12345678;

	pg_assert_same(2899, pg_order_card_from_base(pg_order_gift_card_value(2899, $rate), $rate));
}

// With no known rate the price is kept as it is, as before.
function test_gift_card_value_unknown_rate_keeps_the_price()
{
	pg_assert_same(5000, pg_order_gift_card_value(5000, null));
}

// The issuing loop writes the converted value as the card's amount and
// balance, not the line's price.
function test_gift_card_value_issue_writes_the_value()
{
	$source = file_get_contents(dirname(__DIR__) . '/pinegrap/includes/fn/order_completion.php');
	$start = strpos($source, 'function pg_order_complete_line_gift_cards(');
	$body = substr($source, $start, strpos($source, 'INSERT INTO email_campaigns', $start) - $start);

	pg_assert_same(false, strpos($body, "'\" . \$line['price'] . \"'"), 'a card is issued with the line price as its base balance');
	pg_assert_same(1, preg_match('/pg_order_gift_card_value\(/', $body), 'the issuing loop converts the price');
}

// The card e-mail's web version link is in the site's language, as every
// other campaign footer's: it was the only one written in English.
function test_gift_card_email_footer_is_translated()
{
	$source = file_get_contents(dirname(__DIR__) . '/pinegrap/includes/fn/order_completion.php');

	pg_assert_same(false, strpos($source, '>View this email at our site<'), 'the gift card e-mail footer is untranslated');
	pg_assert_contains("lang('View this email at our site')", $source);
}
