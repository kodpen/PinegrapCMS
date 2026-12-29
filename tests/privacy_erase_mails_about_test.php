<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the e-mails about a person's submissions and orders that went to
 * somebody else, such as the notice to the staff (pg_mail_about_ids(),
 * includes/fn/mail_queue.php): found by what they are about, and erased with
 * the person.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}


require_once PG_FUNCTIONS_DIR . '/includes/fn/mail_queue.php';

function test_mail_about_ids_picks_by_kind_and_number()
{
	$rows = array(
		array('id' => 1, 'mail_type' => 'form', 'status' => 'sent', 'about' => '732'),
		array('id' => 2, 'mail_type' => 'form', 'status' => 'failed', 'about' => '733'),
		array('id' => 3, 'mail_type' => 'form', 'status' => 'queued', 'about' => '732'),
		array('id' => 4, 'mail_type' => 'form', 'status' => 'sent', 'about' => '7'),
		array('id' => 5, 'mail_type' => 'order', 'status' => 'sent', 'about' => '732'),
		array('id' => 6, 'mail_type' => 'order', 'status' => 'sent', 'about' => '90'),
	);

	pg_assert_same(array(1, 2, 3, 6), pg_mail_about_pick($rows, array('form' => array(732, 733), 'order' => array(90))));
	pg_assert_same(array(), pg_mail_about_pick($rows, array('form' => array(), 'order' => array())));
}

// An order's message still waiting may be somebody else's ticket or key:
// it goes out, and only what has ended is erased.
function test_mail_about_ids_leaves_an_orders_waiting_message()
{
	$rows = array();

	foreach (array('queued', 'sending', 'sent', 'failed', 'suppressed') as $i => $status) {
		$rows[] = array('id' => $i + 1, 'mail_type' => 'order', 'status' => $status, 'about' => '90');
	}

	pg_assert_same(array(3, 4, 5), pg_mail_about_pick($rows, array('order' => array(90))));
}

function test_mail_about_ids_reach_the_erasure()
{
	$spec = pg_privacy_erase_tables()['mail_outbox'];
	$code = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/privacy.php');

	pg_assert_same('mail_ids', $spec['find']['id'] ?? '');
	pg_assert_same(1, $spec['last'] ?? 0, 'before the submissions and orders it is found by');
	pg_assert_contains("\$scope['mail_ids'] = pg_mail_about_ids(array('form' => \$scope['form_ids'], 'order' => \$scope['order_ids']));", $code);
}
