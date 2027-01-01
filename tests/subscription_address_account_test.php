<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the delivery address of a subscription in My Account
 * (includes/fn/subscription_address_account.php): the words of a row, the
 * address form, what a choice would do to the amount before it is saved, and
 * what the Address Book says of an entry a subscription goes to.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_account.php');

function subscription_address_account_test_choice(array $over = array())
{
	return array_merge(array('entry_id' => 31, 'current' => false, 'title' => 'Work <1>', 'line' => 'Ada Kaya, Rue Neuve 4', 'refusal' => '',
		'amount' => '', 'edit_url' => ''), $over);
}

function subscription_address_account_test_form(array $choices)
{
	return pg_subscription_address_account_html(array('changeable' => true, 'choices' => $choices, 'add_url' => '/book?send_to=x&y=1'), 7,
		'Coffee & Tea', '/s/subscription_action.php', '/account', 'tok"x');
}

// A subscription of 119.00 whose price is 100.00 and whose rate is the one of
// the entry looked at: 20 % in France, 19 % at the first order's.
function subscription_address_account_test_io(array $row, array $notices, &$written)
{
	$read = function ($id) use ($row, $notices) {
		return $row + array('id' => '7', 'status' => 'active', 'period' => 'monthly', 'amount' => '11900', 'currency' => 'EUR',
			'next_charge_at' => (string) mktime(10, 0, 0, 3, 31, 2027), 'created_at' => (string) mktime(10, 0, 0, 1, 31, 2027), 'card_ref' => '',
			'driver' => 'stripe', 'price' => '10000', 'quantity' => '1', 'tax_total' => '1900', 'tax_rate' => '19.000', 'recurring_start_date' => '0000-00-00',
			'recurring_number_of_payments' => '0', 'product_price' => '10000', 'renewed_count' => '1', 'notice_amount' => $notices ? $notices[0]['amount'] : null);
	};
	$writes = function () use (&$written) {
		$written = true;
	};

	return array(
		'lock' => $writes, 'unlock' => $writes, 'event' => $writes, 'mail' => $writes,
		'notice_read' => function ($id) use ($read) {
			$row = $read($id);

			return (in_array($row['status'], array('active', 'past_due'), true) && ((int) $row['next_charge_at'] > 0)) ? $row : null;
		},
		'stopped_read' => $read,
		'price_notice' => function ($id) use ($notices) {
			return $notices;
		},
		'today' => function ($row) {
			$entry = pg_subscription_address_tried()[7] ?? null;

			return array('price' => '10000', 'rate' => (is_array($entry) && ($entry['country'] === 'FR')) ? 20.0 : 19.0, 'step' => 1);
		},
	);
}

function test_subscription_address_words_of_a_row()
{
	$address = array('first_name' => 'Ada', 'last_name' => 'Kaya', 'company' => '', 'address_1' => 'Rue Neuve 4', 'city' => 'Lyon', 'zip_code' => '69001', 'country' => '');
	$words = pg_subscription_address_words(array('source' => 'chosen', 'fell_back' => false, 'address' => $address));

	pg_assert_same(lang('Delivery address:') . ' ' . implode(', ', pg_order_view_address_lines($address)), $words['address'], 'written by the function that writes every order\'s address');
	pg_assert_contains('Rue Neuve 4', $words['address']);
	pg_assert_same('', $words['address_note']);

	pg_assert_contains('address book', pg_subscription_address_words(array('source' => 'first_order', 'fell_back' => true, 'address' => $address))['address_note'], 'a deleted entry is told');
	$none = pg_subscription_address_words(array('source' => 'none', 'fell_back' => false, 'address' => null));
	pg_assert_same('', $none['address']);
	pg_assert_true($none['address_note'] !== '');
}

function test_subscription_address_link_and_form()
{
	pg_assert_same('', pg_subscription_address_account_html(array(), 7, 'Box', '/s', '/account', 'tok'), 'a row that delivers nothing offers nothing');

	$link = pg_subscription_address_account_html(array('changeable' => true), 7, 'Coffee & Tea', '/s', '/account', 'tok');
	pg_assert_contains('href="/account?change_address=7#pg-subscription-address-7"', $link);
	pg_assert_contains('<span class="visually-hidden">: Coffee &amp; Tea</span>', $link, 'told apart from the next row\'s');
	pg_assert_false(strpos($link, '<form') !== false);

	$html = subscription_address_account_test_form(array(
		subscription_address_account_test_choice(array('entry_id' => 0, 'current' => true, 'title' => 'First')),
		subscription_address_account_test_choice(array('amount' => 'New amount from 31.03.2027: 120,00 EUR')),
		subscription_address_account_test_choice(array('entry_id' => 32, 'refusal' => 'Not delivered there', 'edit_url' => '/book?id=32&a=1')),
	));
	pg_assert_contains('method="post" action="/s/subscription_action.php" id="pg-subscription-address-7"', $html);
	pg_assert_contains('name="token" value="tok&quot;x"', $html);
	pg_assert_contains('name="action" value="address"', $html);
	pg_assert_contains('<fieldset><legend', $html, 'a labelled group');
	pg_assert_contains('name="entry_id" value="0" required checked>', $html);
	pg_assert_contains('name="entry_id" value="31" required>', $html);
	pg_assert_contains('Work &lt;1&gt;', $html);
	pg_assert_contains('120,00 EUR', $html, 'the new amount stands beside the choice');
	pg_assert_contains('name="entry_id" value="32" required disabled>', $html);
	pg_assert_contains('Not delivered there', $html);
	pg_assert_contains('href="/book?id=32&amp;a=1"', $html);
	pg_assert_contains('href="/book?send_to=x&amp;y=1"', $html);
	pg_assert_same(1, substr_count($html, 'type="submit"'));
	pg_assert_false(strpos($html, '<script') !== false);
}

// Nothing to choose: no button that would save the address it has, a way to
// add one, and an empty address book is named.
function test_subscription_address_form_without_a_choice()
{
	$first = subscription_address_account_test_choice(array('entry_id' => 0, 'current' => true));
	$html = subscription_address_account_test_form(array($first));
	pg_assert_false(strpos($html, 'type="submit"') !== false);
	pg_assert_contains(h(lang('Your address book is empty. Add an address to it, then choose it here.')), $html);
	pg_assert_contains(h(lang('Add an address')), $html);

	$html = subscription_address_account_test_form(array($first, subscription_address_account_test_choice(array('refusal' => 'No'))));
	pg_assert_false(strpos($html, 'type="submit"') !== false, 'an entry that cannot be chosen is no choice');
	pg_assert_false(strpos($html, h(lang('Your address book is empty. Add an address to it, then choose it here.'))) !== false);
}

function test_subscription_address_preview_says_the_notice_without_writing_it()
{
	$now = mktime(9, 0, 0, 3, 5, 2027);
	$france = array('country' => 'FR');
	$written = false;
	$look = function ($entry, array $row = array(), array $notices = array()) use ($now, &$written) {
		return pg_subscription_address_preview(7, $entry, $now, subscription_address_account_test_io($row, $notices, $written));
	};

	pg_assert_same(array('amount' => 12000, 'date' => '2027-03-31', 'stays' => false), $look($france), 'the next charge is 14 days away');
	pg_assert_same(null, $look(null), 'the same tax tells nothing');
	pg_assert_same('2027-04-10', $look($france, array('next_charge_at' => (string) mktime(10, 0, 0, 3, 10, 2027), 'created_at' => (string) mktime(10, 0, 0, 2, 10, 2027)))['date'], 'too near: the charge after');

	$told = array(array('amount' => '12000', 'detail' => '2027-03-31'));
	pg_assert_same(null, $look($france, array(), $told), 'told already');
	pg_assert_same(true, $look(null, array(), $told)['stays'], 'back before the date: the told change is taken back');

	$paused = $look($france, array('status' => 'paused', 'next_charge_at' => (string) mktime(10, 0, 0, 2, 28, 2027)));
	pg_assert_same(array('amount' => 12000, 'date' => '', 'stays' => false), $paused, 'paused: the amount without a date');
	pg_assert_same('', $look($france, array('next_charge_at' => '0'))['date'], 'held');
	pg_assert_same(null, $look(null, array('status' => 'paused')));

	pg_assert_false($written, 'no lock, event or mail');
	pg_assert_same(array(), pg_subscription_address_tried(), 'the entry looked at is forgotten');
}

function test_subscription_address_amount_words()
{
	pg_assert_same('', pg_subscription_address_amount_text(null, 11900, 'EUR'));
	pg_assert_contains(pg_money_figure(120, 'EUR') . ' EUR', pg_subscription_address_amount_text(array('amount' => 12000, 'date' => '2027-03-31', 'stays' => false), 11900, 'EUR'));
	pg_assert_contains(pg_money_figure(119, 'EUR') . ' EUR', pg_subscription_address_amount_text(array('amount' => 11900, 'date' => '2027-03-31', 'stays' => true), 11900, 'EUR'));
	pg_assert_contains('14', pg_subscription_address_amount_text(array('amount' => 12000, 'date' => '', 'stays' => false), 11900, 'EUR'));
	// What pg_subscription_price_pending() gives has no 'stays'.
	pg_assert_contains(pg_money_figure(120, 'EUR'), pg_subscription_address_amount_text(array('amount' => 12000, 'date' => '2027-03-31'), 11900, 'EUR'));
}

function test_subscription_address_refusal_speaks_to_the_customer()
{
	pg_assert_same(lang('Please choose a delivery address.'), pg_subscription_address_customer_refusal_text(''));
	pg_assert_same(lang('That address is not in your address book.'), pg_subscription_address_customer_refusal_text('entry'));

	foreach (array('not_found', 'closed', 'not_sent', 'pickup', 'incomplete', 'not_delivered', 'busy') as $code) {
		pg_assert_same(pg_subscription_address_refusal_text($code), pg_subscription_address_customer_refusal_text($code));
	}
}

// The question before an address is removed names the subscription that goes
// there, in the page's dialog and on the server's own page.
function test_address_book_names_the_subscription_before_the_removal()
{
	$used = array('id' => '31', 'ship_to_name' => 'Work', 'subscriptions' => array('Coffee', 'Tea & <b>'));
	$left = pg_subscription_address_book_left_text($used);
	pg_assert_contains('Coffee, Tea & <b>', $left);
	pg_assert_same('', pg_subscription_address_book_left_text(array('id' => '32', 'subscriptions' => array())));
	pg_assert_same('', pg_subscription_address_book_left_text(array('id' => '32')));

	pg_assert_contains(h($left), pg_address_book_remove_question('/r', 'Work', '/a', $left));
	$dialog = pg_address_book_remove_dialog(array($used, array('id' => '32', 'ship_to_name' => 'Home')), 'd1');
	pg_assert_same(1, substr_count($dialog, 'Coffee, Tea'));
	pg_assert_false(strpos($dialog, 'Tea & <b>') !== false, 'a name cannot leave the script');
}

function test_subscription_address_goes_the_road_of_the_other_actions()
{
	$action = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/subscription_action.php');
	$at = strpos($action, '= pg_subscription_address_customer_change(');
	pg_assert_true($at !== false);

	foreach (array("!== 'POST'", 'validate_token_field();', 'if ($subscription_user_id <= 0)') as $gate) {
		pg_assert_true((strpos($action, $gate) !== false) && (strpos($action, $gate) < $at), $gate . ' comes first');
	}

	$account = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/widgets_account.php');
	pg_assert_contains("pg_subscription_address_account_rows(pg_subscription_customer_rows(\$user_id), \$here,", $account, 'the rows of the one account');
	pg_assert_contains("pg_acct_subscriptions_view(\$viewer['id'], ", $account, 'only the customer\'s own rows');
	pg_assert_contains("\$send_to     = _pg_member_query_path('send_to');", $account, 'the Address Book brings the customer back');
}
