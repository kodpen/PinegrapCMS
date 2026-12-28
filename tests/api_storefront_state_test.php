<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The state a shopper sends to the address book and the profile over the
 * storefront API (helpers/storefront_state_run.php): kept as its code, as the
 * website's list does, since taxes and shipping zones compare codes.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function _storefront_state_run()
{
	static $got = null;

	if ($got === null) {
		exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/storefront_state_run.php') . ' 2>&1', $lines);
		$got = json_decode(implode("\n", $lines), true);
		pg_assert_true(is_array($got), implode("\n", $lines));
	}

	return $got;
}

function _storefront_state_both($expected, $case, $why = '')
{
	$expected = is_array($expected) ? json_encode($expected) : $expected;
	pg_assert_same(array('address' => $expected, 'profile' => $expected), _storefront_state_run()[$case], $case . ' ' . $why);
}

function test_storefront_state_is_kept_as_its_code()
{
	_storefront_state_both(array('country' => 'US', 'state' => 'AL'), 'code');
	_storefront_state_both(array('country' => 'US', 'state' => 'AL'), 'name');
	_storefront_state_both(array('state' => 'TX'), 'alone', 'judged with the stored country');
}

function test_storefront_state_the_shop_does_not_list_is_refused()
{
	_storefront_state_both('422 state', 'unknown');
	_storefront_state_both('422 state', 'alone_unknown');
	_storefront_state_both('422 country', 'bad_country', 'one sentence for a wrong country');
}

function test_storefront_state_is_any_text_where_the_shop_lists_none()
{
	_storefront_state_both(array('country' => 'DE', 'state' => 'Bayern'), 'no_list');
	_storefront_state_both(array('state' => 'Bayern'), 'no_country');
	_storefront_state_both(array('state' => ''), 'emptied', 'whether one is required is the form\'s');
}

function test_storefront_state_is_judged_again_with_a_new_country()
{
	_storefront_state_both('422 state', 'moved');
	_storefront_state_both(array('country' => 'US', 'state' => 'TX'), 'moved_named');
}

function test_storefront_state_of_old_blocks_no_other_change()
{
	_storefront_state_both(array('city' => 'Mobile'), 'old_other_field');
	_storefront_state_both(array('city' => 'Mobile', 'country' => 'US', 'state' => 'Narnia'), 'old_sent_back');
}
