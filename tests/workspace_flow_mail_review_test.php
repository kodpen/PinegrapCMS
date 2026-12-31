<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the ^^fields^^ a flow's e-mail box builds when an order is ready
 * to be reviewed (includes/workspace/flow_mail_fields_review.php): the
 * addresses of the review forms as the mail goes, kept out of the run, and
 * the customer who is not asked any more.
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
require_once(__DIR__ . '/helpers/flow_mail_review_run.php');

// The mail about an order with coffee and a mug not reviewed, changed by
// $over; null without a second PHP.
function workspace_flow_mail_review_sent(array $over = array())
{
	$world = array_replace(array(
		'order'    => array('status' => 'complete', 'billing_email_address' => 'buyer@example.com', 'bought' => '1'),
		'left'     => array(
			array('item_type' => 'product', 'item_id' => 1, 'name' => 'Coffee', 'address_name' => 'coffee'),
			array('item_type' => 'product', 'item_id' => 2, 'name' => 'Mug', 'address_name' => 'mug'),
		),
		'readable' => true,
		'reviews'  => true,
		'page'     => 'product',
		'refunded' => false,
		'returned' => false,
		'shipped'  => true,
		'numbered' => true,
		'disabled' => array(),
		'language' => '',
	), $over);
	$world['config'] = ($over['config'] ?? array()) + array(
		'subject' => 'Order ^^order_number^^ [[^^review_url^^||tell us]]',
		'body'    => 'first=^^review_url^^ all=[[^^review_links^^||none]] order=^^order_number^^',
	);
	$sent = pg_test_flow_mail_review_run($world);

	if (is_array($sent) && isset($sent['error'])) {
		pg_assert_same('', $sent['error'], 'the box ran');
	}

	return $sent;
}

function test_workspace_flow_mail_review_fills_as_the_profile_does()
{
	$sent = workspace_flow_mail_review_sent();

	if ($sent === null) {
		return;
	}

	$body = $sent['mail']['body'];
	pg_assert_same(array('buyer@example.com'), $sent['mail']['to'], 'the address on the order, not that of who has its contact number now');
	pg_assert_same(1, preg_match('~^first=(https://shop\.example/\S*coffee\S*) all=Coffee: \1\nMug: https://shop\.example/\S*mug\S* order=1012$~', $body), 'the first form, a line for each item, the number: ' . $body);

	$german = workspace_flow_mail_review_sent(array('language' => 'de'));
	pg_assert_contains('Mug (de): ', $german['mail']['body'], 'in the language of the order');

	$copied = workspace_flow_mail_review_sent(array('config' => array('bcc' => 'copy@example.com')));
	pg_assert_same($body, $copied['mail']['body'], 'a public page: a copy takes no address away');
}

function test_workspace_flow_mail_review_addresses_are_in_the_mail_alone()
{
	$sent = workspace_flow_mail_review_sent();

	if ($sent === null) {
		return;
	}

	pg_assert_same('Order 1012 tell us', $sent['mail']['subject'], 'the subject takes the else part');

	foreach (array('result', 'context') as $kept) {
		pg_assert_false(strpos(json_encode($sent[$kept], JSON_UNESCAPED_SLASHES), 'shop.example'), $kept . ' without an address');
	}

	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

	pg_assert_same(array(), preg_grep('/review|url|link/', array_column(ws_flow_event_outputs('order.review_due'), 'key')), 'nor among the start values');
	pg_assert_same(array('review_url', 'review_links'), array_column(ws_flow_mail_family_words()['order.review_due'], 'key'), 'offered in Add value');
	pg_assert_true(!isset(ws_flow_mail_families()['order.product_ordered']), 'an ordered product has no field of its own');
}

// A box after a Wait asks the order as it is then.
function test_workspace_flow_mail_review_not_due()
{
	$bought = array('status' => 'complete', 'billing_email_address' => 'buyer@example.com', 'bought' => '1');
	$cases = array(
		'Nothing in the order is left to review, so nothing was sent.' => array('left' => array()),
		'The site takes no reviews now, so nothing was sent.' => array('reviews' => false),
		'The order was cancelled, so nothing was sent.' => array('order' => array('status' => 'cancelled', 'bought' => '0') + $bought),
		'The order no longer counts as bought, so nothing was sent.' => array('order' => array('bought' => '0') + $bought),
		'Everything in the order was returned, so nothing was sent.' => array('refunded' => true),
		'The order is no longer marked as shipped, so nothing was sent.' => array('shipped' => false, 'numbered' => false),
		'The customer\'s account is disabled, so nothing was sent.' => array('disabled' => array('buyer@example.com')),
	);

	foreach ($cases as $sentence => $over) {
		$sent = workspace_flow_mail_review_sent($over);

		if ($sent === null) {
			return;
		}

		pg_assert_same(null, $sent['mail'], $sentence . ' No mail.');
		pg_assert_same($sentence, $sent['not_due']);

		// A notice to somebody else goes, telling nothing of the request.
		$over['config'] = array('recipient' => 'typed');
		$notice = workspace_flow_mail_review_sent($over);
		pg_assert_same('', $notice['not_due'], 'a typed address: ' . $sentence);
		pg_assert_same(array('staff@example.com'), $notice['mail']['to']);
		pg_assert_same('first= all=none order=1012', $notice['mail']['body'], 'the fields there and empty');
	}

	pg_assert_same('Everything in the order was returned, so nothing was sent.', workspace_flow_mail_review_sent(array('returned' => true))['not_due'], 'the parcels came back');
	pg_assert_same('The site takes no reviews now, so nothing was sent.', workspace_flow_mail_review_sent(array('page' => ''))['not_due'], 'no product page');
	pg_assert_same('', workspace_flow_mail_review_sent(array('shipped' => false))['not_due'], 'a carrier\'s label the shop does not follow');
	pg_assert_contains('may not read the record', workspace_flow_mail_review_sent(array('readable' => false))['person']['error'], 'an order the owner may not read');
	pg_assert_same('first= all=none order=1012', workspace_flow_mail_review_sent(array('config' => array('recipient' => 'typed')))['mail']['body'], 'a typed address while the customer is asked');
}
