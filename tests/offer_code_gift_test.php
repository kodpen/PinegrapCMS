<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A one-use code is used up only by an order it gave something to, a gift
 * the stock does not cover is not put in the cart, a form makes no key code
 * of an offer that is over, and a cart tells of a code used meanwhile. The
 * stories run in tests/helpers/offer_code_gift_run.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/clock_turn.php');

function _offer_code_gift_run($part)
{
	static $result = null;

	if ($result === null) {
		// The helper and the code it runs each read today's date.
		$output = pg_test_in_one(PG_TEST_ONE_DAY, function () {
			return (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/offer_code_gift_run.php') . ' 2>&1');
		});
		$at = strpos($output, '@@RESULT@@');
		$result = ($at === false) ? null : json_decode(substr($output, $at + 10), true);
		pg_assert_true(is_array($result), 'the stories ran: ' . substr($output, 0, 600));
		pg_assert_same(0, $at, 'no warning on the way: ' . substr($output, 0, 600));
	}

	return $result[$part];
}

function test_offer_code_gift_key_code_used_only_when_it_gave()
{
	$enabled = array_map('intval', _offer_code_gift_run('key after order'));

	pg_assert_same(1, $enabled[1], 'another offer took more off: the code stays good');
	pg_assert_same(0, $enabled[2], 'its offer is the order\'s discount');
	pg_assert_same(0, $enabled[3], 'its offer stands on a line');
	pg_assert_same(1, $enabled[4], 'the order met no condition of it');
}

function test_offer_code_gift_discount_names_its_own_code()
{
	pg_assert_same(array(
		'another offer won'    => '',
		'its own offer'        => 'birthday',
		'a key code'           => 'MINE2',
		'a key code, another'  => '',
		'the offer is deleted' => 'BIRTHDAY',
		'no code'              => '',
	), _offer_code_gift_run('beside the discount'));
}

function test_offer_code_gift_units_follow_the_stock()
{
	pg_assert_same(array(
		'tracks no stock'                => 3,
		'enough'                         => 2,
		'one of two pieces is left'      => 1,
		'a set takes the last ones'      => 0,
		'its own line is not counted'    => 2,
		'saved for later is not counted' => 2,
		'held by another checkout'       => 0,
		'back orders'                    => 1,
		'a set as the gift'              => 1,
		'under its own minimum'          => 0,
		'while the order is paid'        => 1,
	), array_map('intval', _offer_code_gift_run('gift')));
}

// The cart places a gift and prices it again on every page: both ask.
function test_offer_code_gift_cart_asks_the_stock()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/ecommerce.php');
	$body = function ($name) use ($source) {
		$start = strpos($source, "\nfunction " . $name . '(');

		return substr($source, $start, strpos($source, "\n}\n", $start) - $start);
	};

	$place = $body('apply_offer_gift_to_cart');
	pg_assert_true(strpos($place, 'pg_offer_gift_units(') < strpos($place, 'INSERT INTO order_items'), 'before the gift is put in');
	pg_assert_contains('pg_offer_gift_units(', $body('apply_offers_to_cart'), 'and when its line is priced again');
}

function test_offer_code_gift_form_makes_no_dead_code()
{
	$form = _offer_code_gift_run('form');

	pg_assert_same('FORM1', $form['runs'][0]);
	pg_assert_same('FORM4', $form['last day'][0], 'the last day counts');
	pg_assert_same('FORM5', $form['starts later'][0], 'given ahead');

	foreach (array('over', 'switched off', 'deleted') as $name) {
		pg_assert_same('', $form[$name][0], $name);
		pg_assert_same(0, intval($form[$name][1]), $name . ': no key code is kept');
	}

	pg_assert_same(2, intval(_offer_code_gift_run('log')), 'the site log names both offers that still exist');
}

function test_offer_code_gift_cart_tells_a_used_code()
{
	$cart = _offer_code_gift_run('cart');

	pg_assert_same(1, count($cart[5]));
	pg_assert_contains('The code "MINE3" can no longer be used', $cart[5][0], 'used by another order');
	pg_assert_same(1, count($cart[6]));
	pg_assert_contains('The offer "Birthday code" has ended', $cart[6][0], 'past its last day, as before');
	pg_assert_same(array(), $cart[7], 'the cart\'s discount came from another offer');
}
