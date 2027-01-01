<?php
/**
 * Pinegrap - Enterprise Website Platform
 * Tests for the change form of a subscription as it first opens
 * (includes/fn/subscription_change_account.php), in My Account and on
 * edit_subscription.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/functions.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_change_account.php');

function test_subscription_change_form_opens_without_refusing_a_choice_nobody_made()
{
	$refused = pg_subscription_change_refusal_text('product');
	$opened = pg_subscription_change_form_refusal_text('product', null, false);
	pg_assert_true(($opened !== '') && ($opened !== $refused), 'the product renewed now is not offered: another one is asked for');
	pg_assert_same($refused, pg_subscription_change_form_refusal_text('product', null, true), 'a product that was chosen is refused');
	pg_assert_same(pg_subscription_change_refusal_text('gone'), pg_subscription_change_form_refusal_text('gone', null, false), 'any other refusal stays');
	pg_assert_same('', pg_subscription_change_form_refusal_text('', null, false));
}

// "Subscription now" beside the form names the day the subscription's own page
// does: none for one paused past its charge day.
function test_subscription_change_form_names_no_charge_day_that_went_by()
{
	$page = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_subscription.php');

	pg_assert_contains('pg_subscription_operator_next_charge($facts)', $page);
	pg_assert_contains("lang('Next charge if resumed')", $page);
	pg_assert_same(false, strpos($page, "'timestamp' => (int) \$facts['next_charge_at']"), 'the stored day is not printed as it is');
}
