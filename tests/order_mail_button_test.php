<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The "View your order" button of an order's e-mails: which order's e-mail
 * draws it, how it is taken out of an e-mail's HTML, and who is asked to sign
 * in when the address it opens is visited.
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
require_once(dirname(__DIR__) . '/pinegrap/includes/fn/order_mail_button.php');

function order_mail_button_test_cut($html, $order_id = 12)
{
	return pg_order_mail_button_removed($html, $order_id, array('host' => 'shop.example', 'software' => 'pinegrap', 'order_page' => '/my-order'));
}

function test_order_mail_button_needs_an_account()
{
	pg_assert_true(pg_order_mail_button_has_account(array('user_id' => '7', 'account_id' => '7')), 'an account');
	pg_assert_false(pg_order_mail_button_has_account(array('user_id' => '0', 'account_id' => null)), 'a guest');
	pg_assert_false(pg_order_mail_button_has_account(array('user_id' => '7', 'account_id' => null)), 'an account deleted since');
	pg_assert_false(pg_order_mail_button_has_account(false), 'no order');
	pg_assert_true(pg_order_mail_button_has_account(array('user_id' => '7', 'account_id' => '7', 'type' => '')), 'a site order');
	pg_assert_false(pg_order_mail_button_has_account(array('user_id' => '7', 'account_id' => '7', 'type' => 'local')), 'a counter sale: the account is the cashier\'s');
}

function test_order_mail_button_removed_once_and_twice()
{
	$button = '<p class="my-4" style="margin:24px 0"><a class="btn" href="/order?order_id=12" style="color:#fff">View your order</a></p>';

	pg_assert_same('<div><p>Total 5</p></div>', order_mail_button_test_cut('<div><p>Total 5</p>' . $button . '</div>'), 'once');
	pg_assert_same('<div><p>Total 5</p></div>', order_mail_button_test_cut('<div>' . $button . '<p>Total 5</p>' . $button . '</div>'), 'twice');
}

function test_order_mail_button_not_there()
{
	foreach (array(
		'',
		'<p>Thank you.</p>',
		'<p>All of it is here:</p><a href="/shop">Shop</a>',
		'<a href="/order?order_id=123">Another order</a>',
		'<a href="https://other.example/order?order_id=12">Another site</a>',
		'<a href="/pinegrap/track_shipment.php?order_id=12&amp;k=ab">Track</a>',
		'<a href="/product?id=12">A product</a>',
		'<a href="mailto:a@shop.example?order_id=12">Write</a>',
		'<a name="top">No address</a>',
	) as $html) {
		pg_assert_same($html, order_mail_button_test_cut($html), $html);
	}
}

function test_order_mail_button_addresses()
{
	foreach (array(
		'/order?order_id=12',
		'https://shop.example/en/order?a=1&amp;order_id=12',
		'HTTPS://SHOP.EXAMPLE/order?oid=12#top',
		'/my-order?id=12',
	) as $href) {
		pg_assert_same('<div></div><p>x</p>', '<div></div>' . order_mail_button_test_cut('<p><a href="' . $href . '">View</a></p><p>x</p>'), $href);
	}

	pg_assert_same('<b>x</b>', order_mail_button_test_cut("<b>x</b><A class=k HREF='/order?order_id=12'>View</A>"), 'single quotes, capitals');
}

function test_order_mail_button_takes_the_line_that_led_to_it()
{
	$lead = '<p class="small mb-1">Your order and its receipt are also on the order page:</p>';
	$link = '<a href="/order?order_id=12">View your order</a>';

	pg_assert_same('<div><p>Bye.</p></div>', order_mail_button_test_cut('<div><p>Bye.</p>' . $lead . "\n" . $link . '</div>'), 'the shop templates');
	pg_assert_same('<div><p>Bye.</p></div>', order_mail_button_test_cut('<div><p>Bye.</p>' . $lead . '<p>' . $link . '</p></div>'), 'a button in its paragraph');
	pg_assert_same('<div><p>Bye.</p></div>', order_mail_button_test_cut('<div><p>Bye.</p>' . $link . '</div>'), 'a sentence of its own stays');

	$other = '<p><a href="/shop">Shop</a></p>';
	pg_assert_same('<div>' . $lead . $other . '</div>', order_mail_button_test_cut('<div>' . $lead . $link . $other . '</div>'), 'it leads to another link too');

	$text = '<p>Your invoice comes later.</p>';
	pg_assert_same('<div>' . $lead . $text . '</div>', order_mail_button_test_cut('<div>' . $lead . $link . $text . '</div>'), 'something follows');
}

function test_order_mail_button_in_a_table()
{
	$link = '<a href="/order?order_id=12">View</a>';

	pg_assert_same('<p>x</p>', order_mail_button_test_cut('<p>x</p><table><tbody><tr><td bgcolor="#000">' . $link . '</td></tr></tbody></table>'), 'a table of its own');
	pg_assert_same('<table><tr><td></td><td>y</td></tr></table>', order_mail_button_test_cut('<table><tr><td bgcolor="#000">' . $link . '</td><td>y</td></tr></table>'), 'a cell beside another');
	pg_assert_same('<table><tr><td>y</td><td></td></tr></table>', order_mail_button_test_cut('<table><tr><td>y</td><td bgcolor="#000">' . $link . '</td></tr></table>'), 'the last cell');
}

function test_order_mail_button_words_that_must_stay()
{
	pg_assert_same('<p>See your order here.</p>', order_mail_button_test_cut('<p>See <a href="/order?order_id=12">your order</a> here.</p>'), 'a sentence');
	pg_assert_same('<td>#<b>1042</b></td>', order_mail_button_test_cut('<td>#<a href="/order?order_id=12"><b>1042</b></a></td>'), 'the number in text');
	pg_assert_same('<td>1042</td>', order_mail_button_test_cut('<td><a href="/order?order_id=12">1042</a></td>'), 'the number alone');
}

// Every link to an order in a shipped template leads to its order page with
// order_id, which is what the removal knows it by.
function test_order_mail_button_shipped_templates()
{
	$found = 0;
	$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR . '/includes/design_templates', FilesystemIterator::SKIP_DOTS));

	foreach ($files as $file) {
		if (substr($file->getFilename(), -4) !== '.php') continue;

		foreach (explode("\n", (string) file_get_contents($file->getPathname())) as $line) {
			if (strpos($line, "lang('View your order')") === false || strpos($line, '{{page:order}}') === false) continue;
			$found++;
			pg_assert_contains("'{{page:order}}?order_id=^^__order_id^^'", $line, $file->getFilename());
		}
	}

	pg_assert_true($found >= 23, 'templates with the button: ' . $found);
}

function test_order_sign_in_asked()
{
	pg_assert_true(pg_order_sign_in_asked(false, 12, 0), 'signed out');
	pg_assert_true(pg_order_sign_in_asked(false, 12, 11), 'signed out, another order just placed');
	pg_assert_false(pg_order_sign_in_asked(false, 12, 12), 'the order this session placed');
	pg_assert_false(pg_order_sign_in_asked(true, 12, 0), 'signed in');
	pg_assert_false(pg_order_sign_in_asked(false, 0, 0), 'no order named');
}

function test_order_sign_in_return_only_for_an_order()
{
	$kept = isset($_SESSION) ? $_SESSION : null;

	$_SESSION = array();
	pg_assert_same('', pg_order_sign_in_return('/order?order_id=12'), 'not sent there by an order');
	$_SESSION = array('software' => array('sign_in_refused' => array('/order?order_id=12' => array('folder' => 0))));
	pg_assert_same('/order?order_id=12', pg_order_sign_in_return('/order?order_id=12'), 'sent there by it');
	pg_assert_same('', pg_order_sign_in_return('/shop'), 'another address');
	pg_assert_same('', pg_order_sign_in_return(''), 'none');

	foreach (array('https://other.example/order?order_id=12', '//other.example/order?order_id=12') as $foreign) {
		$_SESSION = array('software' => array('sign_in_refused' => array($foreign => array('folder' => 0))));
		pg_assert_same('', pg_order_sign_in_return($foreign), $foreign);
	}

	$_SESSION = $kept;
}

function test_order_mail_button_is_wired()
{
	$completion = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/order_completion.php');
	$widgets = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/widgets.php');

	pg_assert_contains('pg_order_mail_button_fitted($body, $order_id)', $completion, 'the receipt');
	pg_assert_contains('pg_order_sign_in_first($order_id)', $widgets, 'the order view');
	pg_assert_contains("pg_order_sign_in_return(_pg_member_query_path('send_to'), \$send_to)", $widgets, 'the sign-in widget');
}
