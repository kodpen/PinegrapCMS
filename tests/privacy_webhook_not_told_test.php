<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the line beside the confirmation of an erasure: on which sites
 * staff read that programs connected by webhook are not told
 * (includes/fn/privacy_webhook_queue.php), and that the event catalogue says
 * what no event tells.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_webhook_queue.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/outbound/webhooks.php');

function privacy_webhook_not_told_hook(array $events, array $with = array())
{
	return $with + array('events' => json_encode($events), 'status' => 'active', 'last_success' => '0', 'app_status' => 'active');
}

function test_privacy_webhook_not_told_sites()
{
	$person = array('stock.low', 'customer.created');

	pg_assert_false(pg_privacy_webhook_may_hold_person(array()), 'no subscription');
	pg_assert_true(pg_privacy_webhook_may_hold_person(array(privacy_webhook_not_told_hook($person))), 'active');
	pg_assert_true(pg_privacy_webhook_may_hold_person(array(privacy_webhook_not_told_hook($person, array('status' => 'failing')))), 'failing is still sent');

	// Switched off: what was sent before is still there.
	pg_assert_false(pg_privacy_webhook_may_hold_person(array(privacy_webhook_not_told_hook($person, array('status' => 'disabled')))), 'off, never sent');
	pg_assert_true(pg_privacy_webhook_may_hold_person(array(privacy_webhook_not_told_hook($person, array('status' => 'disabled', 'last_success' => '1767225600')))), 'off, sent before');
	pg_assert_false(pg_privacy_webhook_may_hold_person(array(privacy_webhook_not_told_hook($person, array('app_status' => 'disabled')))), 'application off, never sent');

	// One that hears of things alone holds nobody.
	$things = privacy_webhook_not_told_hook(array('stock.low', 'product.updated', 'page.created'), array('last_success' => '1767225600'));
	pg_assert_false(pg_privacy_webhook_may_hold_person(array($things)), 'things alone');
	pg_assert_true(pg_privacy_webhook_may_hold_person(array($things, privacy_webhook_not_told_hook(array('order.created')))), 'another one hears of orders');
	pg_assert_false(pg_privacy_webhook_may_hold_person(array(privacy_webhook_not_told_hook(array(), array('events' => null)))), 'no events stored');
}

// Which of the core's events are about things: a new one counts as a person's
// until it is placed here on purpose.
function test_privacy_webhook_not_told_events()
{
	$things = array();

	foreach (array_keys(api_webhook_core_events()) as $event) {
		if (!pg_privacy_webhook_may_hold_person(array(privacy_webhook_not_told_hook(array($event))))) {
			$things[strtok($event, '.')] = true;
		}
	}

	$things = array_keys($things);
	sort($things);

	pg_assert_same(array('calendar_day', 'campaign', 'content', 'currency', 'experiment', 'file', 'inventory', 'offer', 'page', 'product', 'product_group', 'shipping_method', 'stock', 'tax_zone', 'zone'), $things, 'events about things');
	pg_assert_true(pg_privacy_webhook_may_hold_person(array(privacy_webhook_not_told_hook(array('product.review.created')))), 'a review has a writer');
}

// The line a receiver starts from names the read that finds the rest.
function test_privacy_webhook_catalogue_says_what_is_left_out()
{
	$events = api_webhook_core_events();

	pg_assert_true(strpos($events['order.created'], 'GET /orders with modified_since') !== false, 'money of an order');
	pg_assert_true(strpos($events['customer.deleted'], 'GET /customers/{id} then answers 404') !== false, 'a deleted customer');
}
