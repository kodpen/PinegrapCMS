<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * An order staff take for a customer ("Log in as this user", or a ghost
 * session): the browser is the staff member's, so its click ids, address and
 * name never reach the order's ad conversion rows, and the cart they leave
 * brings the customer no abandoned-order e-mail. Both run against a small
 * SQLite database (helpers/staff_filled_cart_run.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

const STAFF_FILLED_CART_BROWSER = array('fbp', 'fbc', 'client_id', 'gclid', 'ttp', 'ttclid', 'ip', 'user_agent');

/** Runs the steps in a process of its own; null when PHP cannot be started. */
function staff_filled_cart_run(array $steps)
{
	if (!function_exists('shell_exec') || !class_exists('SQLite3')) {
		return null;
	}

	$output = shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/staff_filled_cart_run.php') . ' ' . escapeshellarg((string) json_encode($steps)) . ' 2>&1');
	$seen = json_decode((string) $output, true);
	pg_assert_true(is_array($seen), 'the run answered: ' . $output);

	return is_array($seen) ? $seen : null;
}

/** The ids of a kept row that belong to the browser. */
function staff_filled_cart_browser_ids($ids)
{
	return array_values(array_intersect(array_keys((array) json_decode((string) $ids, true)), STAFF_FILLED_CART_BROWSER));
}

// The payment service's message completes the order later, in a request with
// no session: what the payment step kept is what is sent.
function test_staff_filled_cart_payment_completed_by_the_service()
{
	$pay = array('call' => 'pg_ad_conversion_payment_step', 'args' => array(7));
	$complete = array(array('session' => array()), array('cookies' => array()), array('call' => 'pg_ad_conversion_order_completed', 'args' => array(7, 5000, '1007')));

	$own = staff_filled_cart_run(array_merge(array(array('browser' => array()), $pay), $complete));

	if ($own === null) {
		return;
	}

	$purchases = array_values(array_filter($own['ads'], function ($row) { return $row['event'] === 'purchase'; }));
	pg_assert_same(3, count($purchases), 'the customer\'s own order: a row for each service');

	foreach ($purchases as $row) {
		pg_assert_same(1, intval($row['status']), $row['service'] . ': due');
		pg_assert_true(count(staff_filled_cart_browser_ids($row['ids'])) >= 3, $row['service'] . ': with the customer\'s browser');
	}

	// The staff browser said yes to marketing, the customer never did: nothing
	// of the person leaves, whatever the staff browser answered.
	foreach (array(array('logged_in_as_different_user', array()), array('ghost', array()), array('ghost', array('refused' => '1'))) as $case) {
		$browser = array(array('browser' => array($case[0] => true)));

		if ($case[1]) {
			$browser[] = array('cookies' => $case[1]);
		}

		$staff = staff_filled_cart_run(array_merge($browser, array($pay), $complete));
		pg_assert_same(array('purchase', 'purchase', 'purchase'), array_column($staff['ads'], 'event'), $case[0] . ': the purchase is the customer\'s, its rows are written; no begin checkout');

		foreach ($staff['ads'] as $at => $row) {
			$name = $case[0] . ', ' . $row['service'];
			pg_assert_same(array(0, ''), array(intval($row['person']), (string) $row['ids']), $name . ': without the person');
			pg_assert_same(array(), $staff['users'][$at], $name . ': no hashed e-mail or phone in the event');
			// GA4 is the service whose shop sends purchases without the person.
			pg_assert_same(($row['service'] === 'ga4_mp') ? 1 : 3, intval($row['status']), $name . ': due only where it goes without the person');
		}
	}
}

// The customer paid once themselves and was declined, then staff finish the
// order: the row keeps the customer's own ids; one the customer took back
// stays taken back.
function test_staff_filled_cart_keeps_the_customers_own_row()
{
	$pay = array('call' => 'pg_ad_conversion_payment_step', 'args' => array(7));
	$staff = array('browser' => array('logged_in_as_different_user' => true), 'mark' => 'staff');
	$refuse = array('call' => 'pg_ad_conversion_consent_changed', 'args' => array(array(array('channel' => 'cookies', 'purpose' => 'marketing', 'status' => 'refused'))));
	$run = staff_filled_cart_run(array(array('browser' => array(), 'mark' => 'customer'), $pay, $staff, $pay));

	if ($run === null) {
		return;
	}

	pg_assert_same(6, count($run['ads']), 'no second row beside the customer\'s');

	foreach ($run['ads'] as $row) {
		pg_assert_contains('customer', (string) $row['ids'], $row['service'] . ' ' . $row['event']);
		pg_assert_false(strpos((string) $row['ids'], 'staff') !== false, $row['service'] . ' ' . $row['event']);
	}

	$own = $run['ads'];
	$run = staff_filled_cart_run(array(array('browser' => array(), 'mark' => 'customer'), $pay, $staff, array('cookies' => array('refused' => '1')), $pay, $refuse));
	// The click id carries the moment it was read, and the two runs may fall
	// on either side of a second.
	$ids = function (array $rows) {
		return preg_replace('/"fb\.1\.\d+\.fbcustomer"/', '"fb.1.0.fbcustomer"', array_column($rows, 'ids'));
	};
	pg_assert_same($ids($own), $ids($run['ads']), 'a refusal in the staff browser takes nothing off');
	pg_assert_same(array(1), array_values(array_unique(array_map('intval', array_column($run['ads'], 'person')))), 'nor the person');

	$run = staff_filled_cart_run(array(array('browser' => array(), 'mark' => 'customer'), $pay, $refuse));
	pg_assert_same(array(''), array_values(array_unique(array_map('strval', array_column($run['ads'], 'ids')))), 'the customer\'s own refusal does');

	$run = staff_filled_cart_run(array(array('browser' => array()), $pay, array('sql' => "UPDATE ad_conversion_events SET ids = NULL, person = 0"), $staff, $pay));

	foreach ($run['ads'] as $row) {
		pg_assert_same(array(0, ''), array(intval($row['person']), (string) $row['ids']), $row['service'] . ' ' . $row['event'] . ': the refusal holds');
	}
}

// The other events go on the yes of the browser at hand alone, so a staff
// session writes none: a form's record would carry the customer's address.
function test_staff_filled_cart_visitor_events()
{
	$acts = array(
		array('call' => 'pg_ad_conversion_add_to_cart', 'args' => array(7, 'SKU-1', 1, 5000)),
		array('call' => 'pg_ad_conversion_lead', 'args' => array(12, 'LEADREF001', 'ece@example.com')),
		array('call' => 'pg_ad_conversion_registration', 'args' => array(4, 'ece@example.com')),
	);
	$own = staff_filled_cart_run(array_merge(array(array('browser' => array())), $acts));

	if ($own === null) {
		return;
	}

	pg_assert_same(array('add_to_cart' => 3, 'lead' => 3, 'complete_registration' => 3), array_count_values(array_column($own['ads'], 'event')), 'the visitor');

	$staff = staff_filled_cart_run(array_merge(array(array('browser' => array('logged_in_as_different_user' => true))), $acts));
	pg_assert_same(array(), $staff['ads'], 'staff');
}

/** The rows of the campaigns for orders, without what differs by the clock. */
function staff_filled_cart_campaigns(array $run)
{
	return array_map(function ($row) {
		return array(intval($row['order_id']), $row['action'], $row['type'], $row['status'], intval($row['email_campaign_profile_id']));
	}, $run['campaigns']);
}

// The job's own reading of the carts, before and after staff filled one: the
// customer gets no mail for it, and their own new cart is reminded.
function test_staff_filled_cart_is_not_reminded()
{
	$staff = array('session' => array('software' => array('logged_in_as_different_user' => true)));
	$touch = array('call' => 'pg_cart_staff_unreminded', 'args' => array(7));
	$own = staff_filled_cart_run(array(array('session' => array()), $touch));

	if ($own === null) {
		return;
	}

	pg_assert_same(array(), $own['asked'], 'an ordinary cart asks the database nothing more');
	pg_assert_same(array(7, 8), array_map('intval', $own['due']), 'both carts are reminded');

	$run = staff_filled_cart_run(array($staff, $touch, $touch));
	pg_assert_same(array(8), array_map('intval', $run['due']), 'only the customer\'s own cart');
	pg_assert_same(array(array(7, 'order_abandoned', 'automatic', 'cancelled', 0)), staff_filled_cart_campaigns($run), 'one cancelled reminder, of no profile\'s figures');
	pg_assert_same(array('ece@example.com'), array_column($run['recipients'], 'email_address'), 'it says whose');
	pg_assert_same(array(0), array_map('intval', $run['held_back']), 'a cancelled reminder holds back no other cart of the contact');

	// A reminder that waits for its send time is cancelled, not added to.
	$waiting = array('sql' => "INSERT INTO email_campaigns (order_id, action, type, status, email_campaign_profile_id) VALUES (7, 'order_abandoned', 'automatic', 'ready', 3), (8, 'order_abandoned', 'automatic', 'ready', 3)");
	$run = staff_filled_cart_run(array($waiting, $staff, $touch));
	pg_assert_same(array(array(7, 'order_abandoned', 'automatic', 'cancelled', 3), array(8, 'order_abandoned', 'automatic', 'ready', 3)), staff_filled_cart_campaigns($run), 'this cart\'s alone');

	// One already sent stays as it was sent.
	$run = staff_filled_cart_run(array(array('sql' => "INSERT INTO email_campaigns (order_id, action, type, status) VALUES (7, 'order_abandoned', 'automatic', 'complete')"), $staff, $touch));
	pg_assert_same(array(array(7, 'order_abandoned', 'automatic', 'complete', 0)), staff_filled_cart_campaigns($run), 'sent');
}

function test_staff_filled_cart_what_gets_no_row()
{
	$staff = array('session' => array('software' => array('ghost' => true)));
	$touch = array('call' => 'pg_cart_staff_unreminded', 'args' => array(7));
	$run = staff_filled_cart_run(array(array('sql' => 'DELETE FROM email_campaign_profiles'), $staff, $touch));

	if ($run === null) {
		return;
	}

	pg_assert_same(array(), $run['campaigns'], 'a shop without the reminder');

	// Without a profile a live flow may still remind of the cart.
	$run = staff_filled_cart_run(array(array('flow' => true), array('sql' => 'DELETE FROM email_campaign_profiles'), $staff, $touch));
	pg_assert_same(array(array(7, 'order_abandoned', 'automatic', 'cancelled', 0)), staff_filled_cart_campaigns($run), 'a flow waits');
	pg_assert_same(array(8), array_map('intval', $run['due']), 'the flows are told of the customer\'s own cart alone');

	foreach (array("UPDATE orders SET type = 'local'", "UPDATE orders SET status = 'complete'", 'DELETE FROM orders') as $sql) {
		pg_assert_same(array(), staff_filled_cart_run(array(array('sql' => $sql), $staff, $touch))['campaigns'], $sql);
	}

	// A profile switched off may be switched on within the cart's week.
	$run = staff_filled_cart_run(array(array('sql' => 'UPDATE email_campaign_profiles SET enabled = 0'), $staff, $touch));
	pg_assert_same(1, count($run['campaigns']), 'switched off');

	$run = staff_filled_cart_run(array(array('sql' => "UPDATE contacts SET email_address = ''"), $staff, $touch));
	pg_assert_same(array(1, 0), array(count($run['campaigns']), count($run['recipients'])), 'a contact without an address may get one later');
}

// Every door that starts or changes a cart goes through one of the two; a
// page that only shows the cart does not.
function test_staff_filled_cart_doors()
{
	$read = function ($file) {
		return (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
	};

	$source = $read('includes/fn/ecommerce.php');
	$start = strpos($source, 'function initialize_order(');
	$body = substr($source, $start, strpos($source, "\n}\n", $start) - $start);
	pg_assert_true(strpos($body, 'pg_cart_staff_unreminded(') !== false, 'the cart\'s writers');
	pg_assert_true(strpos($read('order_history_reorder.php'), 'pg_cart_staff_unreminded(') !== false, 'a repeated order');

	$widgets = $read('includes/fn/widgets_cart.php');
	pg_assert_same(2, substr_count($widgets, 'initialize_order(true);'), 'the designed cart and express order pages show it');
	pg_assert_same(0, substr_count($widgets, 'initialize_order();'));

	foreach (array('add_to_cart.php', 'cart_action.php', 'catalog_detail.php', 'order_form.php', 'shopping_cart.php', 'express_order.php', 'shipping_address_and_arrival.php', 'shipping_method.php', 'billing_information.php', 'remove_item_from_cart.php', 'reserve_calendar_event.php', 'includes/fn/cart_quotes.php', 'includes/fn/customer_rhythm_link.php') as $file) {
		pg_assert_contains('initialize_order();', $read($file), $file);
	}
}

// A cancelled reminder has no text: the campaign's screen refuses to release it.
function test_staff_filled_cart_reminder_is_not_released_empty()
{
	pg_assert_true(pg_email_campaign_body_error('plain_text', '') !== '', 'a plain text without a body');
}
