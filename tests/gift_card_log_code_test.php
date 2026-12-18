<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for pg_gift_card_log_code() (includes/fn/core.php): a gift card's
 * code as a Site Log line names it, only its last four characters readable.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// A 16-character code is spendable by whoever reads it; the log keeps only
// the last group, in the grouping output_gift_card_code() shows.
function test_gift_card_log_code_hides_all_but_last_four()
{
	pg_assert_same('****-****-****-WXYZ', pg_gift_card_log_code('ABCDEFGHJKLMWXYZ'));
}

// The masked form never carries the readable part of the code.
function test_gift_card_log_code_does_not_contain_the_code()
{
	$code = 'ABCDEFGHJKLMWXYZ';

	pg_assert_same(false, strpos(pg_gift_card_log_code($code), 'ABCD'));
	pg_assert_same(false, strpos(pg_gift_card_log_code($code), output_gift_card_code($code)));
}

// A short or empty code shows no characters at all.
function test_gift_card_log_code_short_code()
{
	pg_assert_same('****', pg_gift_card_log_code('ABCD'));
	pg_assert_same('****', pg_gift_card_log_code(''));
}

// A card an order issues is logged as one made by hand is: the order's
// completion wrote the whole code into the Site Log, read by the
// site_log:read API scope, the dashboard feed and the user screen.
function test_gift_card_log_code_order_completion_masks_the_code()
{
	$source = file_get_contents(dirname(__DIR__) . '/pinegrap/includes/fn/order_completion.php');

	pg_assert_same(0, preg_match('/log_activity\([^;]*output_gift_card_code\(/', $source), 'a Site Log line of order completion prints the whole gift card code');
	pg_assert_same(2, preg_match_all('/log_activity\([^;]*pg_gift_card_log_code\(\$code\)/', $source), 'both order completion log lines name the card by its last four characters');
}

// The API's create, change and delete lines name the card as the screens'
// lines do: the site_log:read scope reads them without the gift card scope.
function test_gift_card_log_code_api_masks_the_code()
{
	$source = file_get_contents(dirname(__DIR__) . '/pinegrap/includes/api/resources/gift_cards.php');

	pg_assert_same(0, preg_match('/log_activity\([^;]*output_gift_card_code\(/', $source), 'an API Site Log line prints the whole gift card code');
	pg_assert_same(3, preg_match_all('/log_activity\([^;]*pg_gift_card_log_code\(/', $source), 'the API create, change and delete lines name the card by its last four characters');
}
