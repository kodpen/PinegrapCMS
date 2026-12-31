<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the ready setups of the shop's automatic e-mails (the starts of
 * pg_event_mail_starts() and a shipped order): each writes to the customer
 * with fields its own start fills, waits where a new campaign profile of the
 * action did, and is where a warning that such an e-mail is not set up leads
 * on a site with no campaign profile left (pg_mail_setup_door()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/workspace_flow_recipes_test.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/mail_setup_door.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/campaign_profile_start.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_ship_mark.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_customer_price.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_mail_fields.php');

// Each recipe: its area, its event, the campaign profile action it stands
// for, its boxes and whether it is marketing.
function flow_recipes_mail_test_list()
{
	return array(
		'cart_left'            => array('carts', 'order.abandoned', 'order_abandoned', array('delay', 'email'), 'marketing'),
		'review_due'           => array('reviews', 'order.review_due', 'order_review_request', array('delay', 'email'), 'marketing'),
		'product_ordered'      => array('orders', 'order.product_ordered', 'product_ordered', array('delay', 'email'), 'marketing'),
		'credit_ending_mail'        => array('customers', 'credit.expiring', 'credit_expiring', array('email'), 'info'),
		'access_ending'        => array('customers', 'access.ending', 'access_ending', array('email'), 'info'),
		'subscription_price'   => array('subscriptions', 'subscription.price_changed', 'subscription_price_changed', array('email'), 'info'),
		'subscription_changed' => array('subscriptions', 'subscription.updated', 'subscription_updated', array('email'), 'info'),
		'order_shipped_mail'   => array('orders', 'order.shipped', 'order_shipped', array('email'), 'info'),
	);
}

function flow_recipes_mail_test_recipes()
{
	return workspace_flow_recipes_test_by_key(array('cart_page' => 'https://shop.example/cart'));
}

function test_flow_recipes_mail_one_for_each_automatic_mail()
{
	$recipes = flow_recipes_mail_test_recipes();
	$events = array();

	foreach (flow_recipes_mail_test_list() as $key => $expected) {
		list($area, $event, $action, $kinds, $purpose) = $expected;
		$recipe = $recipes[$key] ?? array('steps' => array());
		$mail = end($recipe['steps']);
		$events[] = $event;

		pg_assert_same(array($area, 'event:' . $event, $kinds), array($recipe['area'] ?? '', $recipe['start'] ?? '', array_column($recipe['steps'], 'kind')), $key);
		pg_assert_same(array('record_person', $purpose), array($mail['config']['recipient'] ?? '', $mail['config']['purpose'] ?? ''), $key . ' writes to the customer');
		// A notice goes at once; a new profile that follows up waits a day.
		pg_assert_same(pg_campaign_profile_kinds()[$action] === 'notice', $purpose === 'info', $key . ' has the purpose of a new profile');
		pg_assert_same($purpose === 'marketing', in_array('delay', $kinds, true), $key . ' waits where a new profile did');
	}

	pg_assert_same(array(), array_values(array_diff(pg_event_mail_starts(), $events)), 'no automatic e-mail is without a recipe');
}

// Every name in the texts is one the start fills: its own values, the fields
// its family builds as the mail goes, or the contact's name. No value a run
// keeps ({{…}}) is a field built at send, and no link stands in a subject.
function test_flow_recipes_mail_fields_are_filled_by_their_start()
{
	$recipes = flow_recipes_mail_test_recipes();
	$words = ws_flow_mail_family_words();
	$outputs = ws_flow_event_outputs();

	foreach (flow_recipes_mail_test_list() as $key => $expected) {
		$event = $expected[1];
		$steps = $recipes[$key]['steps'] ?? array();
		$mail = $steps ? end($steps)['config'] : array('subject' => '', 'body' => '');
		$start = array_column($outputs[$event] ?? array(), 'key');
		$built = array_column($words[$event] ?? array(), 'key');
		$filled = array_merge($start, $built, array('name', 'first_name', 'last_name'), array_keys(ws_flow_mail_field_aliases()));
		$text = $mail['subject'] . "\n" . $mail['body'];

		preg_match_all('/\^\^([^\^]+)\^\^/', $text, $fields);
		preg_match_all('/\{\{([^}|]+)/', $text, $values);

		pg_assert_same(array(), array_values(array_diff($fields[1], $filled)), $key . ' names only fields its start fills');
		pg_assert_same(array(), array_values(array_diff($values[1], array_map(function ($name) {
			return 'trigger.' . $name;
		}, $start))), $key . ' reads only values its start gives');

		if ($built) {
			pg_assert_true((bool) array_intersect($fields[1], $built), $key . ' uses the fields of its family');
		}

		pg_assert_false((bool) preg_match('/_url|_links|reference_code/', $mail['subject']), $key . ': no link in a subject');
		pg_assert_same(substr_count($text, '[['), substr_count($text, ']]'), $key . ' closes its blocks');
	}
}

// Nothing in the texts goes missing where a field may be empty: each that
// can be stands in a [[…]] block.
function test_flow_recipes_mail_fields_that_may_be_empty_stand_in_a_block()
{
	$recipes = flow_recipes_mail_test_recipes();
	$may = array('name', 'credit_name', 'access_name', 'access_product', 'access_buy_url', 'credit_account_url', 'order_reference_code',
		'subscription_amount', 'subscription_quantity', 'subscription_next_date', 'subscription_change_reason',
		'tracking_numbers', 'tracking_url', 'recipient_names', 'still_to_come');

	foreach (array_keys(flow_recipes_mail_test_list()) as $key) {
		$steps = $recipes[$key]['steps'] ?? array();
		pg_assert_true((bool) $steps, $key . ' is a ready setup');
		$bare = $steps ? preg_replace('/\[\[.*?\]\]/s', '', end($steps)['config']['subject'] . "\n" . end($steps)['config']['body']) : '';

		foreach ($may as $name) {
			pg_assert_false(strpos($bare, '^^' . $name . '^^') !== false, $key . ': ' . $name . ' stands in a block');
		}
	}
}

// The cart's link needs the shop's cart page; without one the mail has none.
function test_flow_recipes_mail_cart_link()
{
	$body = function ($recipes) {
		$steps = $recipes['cart_left']['steps'] ?? array(array('config' => array('body' => '')));
		return end($steps)['config']['body'];
	};

	pg_assert_contains('https://shop.example/cart?r=^^order_reference_code^^', $body(flow_recipes_mail_test_recipes()));

	$without = $body(workspace_flow_recipes_test_by_key());
	pg_assert_true($without !== '');
	pg_assert_same(false, strpos($without, 'order_reference_code'));
	pg_assert_same(false, strpos($without, '?r='));
}

// Which product is asked; nothing else is left to fill.
function test_flow_recipes_mail_graphs_have_nothing_missing()
{
	$catalogue = ws_flow_quick_test_catalogue(array('cart_page' => 'https://shop.example/cart'));
	$recipes = array_column($catalogue['recipes'], null, 'key');

	foreach (flow_recipes_mail_test_list() as $key => $expected) {
		$recipe = $recipes[$key] ?? array('config' => array(), 'only_when' => array(), 'steps' => array());

		pg_assert_same(($key === 'product_ordered') ? array('') : array(), array_column($recipe['only_when'], 'value'), $key);

		$when = array_map(function ($row) {
			return array('value' => 'Tea') + $row;
		}, $recipe['only_when']);
		$built = ws_flow_quick_graph($catalogue, array('start' => 'event:' . $expected[1], 'config' => $recipe['config'], 'only_when' => $when, 'steps' => $recipe['steps']));

		pg_assert_same(array(true, array()), array($built['ok'], $built['ok'] ? ws_flow_problems($built['graph']) : array()), $key);
	}
}

// With a profile left the way is the profiles' screen as before; with none
// it is the recipe, for whoever may open the Flows screen.
function test_flow_recipes_mail_door()
{
	$recipes = flow_recipes_mail_test_recipes();

	foreach (flow_recipes_mail_test_list() as $key => $expected) {
		pg_assert_same('view_email_campaign_profiles.php', pg_mail_setup_door_of($expected[2], 1, true), $key . ' with a profile left');
		pg_assert_same('workspace_flows.php?quick=' . $key, pg_mail_setup_door_of($expected[2], 0, true), $key . ' with none');
		pg_assert_same('view_email_campaign_profiles.php', pg_mail_setup_door_of($expected[2], 0, false), $key . ' for who may not build flows');
		pg_assert_true(isset($recipes[$key]), $key . ' is there to open');
	}

	pg_assert_same('view_email_campaign_profiles.php', pg_mail_setup_door_of('booking_reminder', 0, true), 'an e-mail without a recipe');
}

function test_flow_recipes_mail_warnings_lead_through_the_door()
{
	$quick = 'workspace_flows.php?quick=order_shipped_mail';

	pg_assert_contains('href="view_email_campaign_profiles.php"', pg_order_ship_mark_mail_line('none', true, 'a@example.com'));
	pg_assert_contains('href="' . $quick . '"', pg_order_ship_mark_mail_line('none', true, 'a@example.com', $quick));

	$profiles = pg_subscription_price_unmailed_html('view_email_campaign_profiles.php');
	pg_assert_contains('view_email_campaign_profiles.php">My Campaign Profiles</a>', $profiles);
	pg_assert_contains('no campaign profile with the action Subscription Price Changed is on', $profiles);

	$recipe = pg_subscription_price_unmailed_html('workspace_flows.php?quick=subscription_price');
	pg_assert_contains('workspace_flows.php?quick=subscription_price">Set it up</a>', $recipe);
	pg_assert_same(false, strpos($recipe, 'ampaign'), 'a site without profiles is told of none');

	pg_assert_same(false, strpos(pg_subscription_price_unmailed_html(''), '<a '), 'no way for who may open neither');

	// No screen outside the profiles' own names their address in a warning.
	foreach (array('view_orders.php' => "pg_mail_setup_door('order_shipped', \$user)", 'view_order.php' => "pg_mail_setup_door('order_shipped', \$user)", 'view_subscriptions.php' => 'pg_subscription_price_mail_door($user)') as $file => $call) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
		pg_assert_contains($call, $source, $file);
		pg_assert_same(false, strpos($source, 'view_email_campaign_profiles.php'), $file);
	}
}
