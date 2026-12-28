<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what tells which parts of a returned set the buyer kept: the
 * e-mails, My Account, the storefront API, and the webhook's payload. They
 * say what the return invoice says.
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

function returns_kept_told_test_run()
{
	static $out = null;

	if ($out === null) {
		$text = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/returns_kept_told_run.php') . ' 2>&1');
		$at = strpos($text, '@@RESULT@@');
		$out = ($at === false) ? array() : (array) json_decode(substr($text, $at + 10), true);
		pg_assert_true($out !== array(), 'the helper ran: ' . substr($text, 0, 800));
		pg_assert_same('', trim(substr($text, 0, (int) $at)), 'without a warning');
	}

	return $out;
}

function test_returns_kept_told_in_the_mail()
{
	$mail = returns_kept_told_test_run()['mail'];

	pg_assert_contains('<li>Gift set × 1<br>Kept by the buyer: 1 × Mug &lt;blue&gt;</li>', $mail, 'the part, as it was sold');
	pg_assert_contains('<li>Tea box × 1<br>Nothing of it came back. Kept by the buyer: 2 × Tea</li>', $mail, 'a set kept whole');
	pg_assert_contains('<li>Scarf × 1</li>', $mail, 'a line that came back whole reads as before');
}

function test_returns_kept_told_in_the_customers_language()
{
	pg_assert_contains('<li>Gift set × 1<br>Müşteride kalan: 1 × Kupa</li>', returns_kept_told_test_run()['mail_tr']);
}

function test_returns_kept_told_in_my_account()
{
	$out = returns_kept_told_test_run();

	pg_assert_same(array(
		array('<li>Gift set × 1</li>'),
		array('<li>Gift set × 1<br>Kept by the buyer: 1 × Mug &lt;blue&gt;</li>', '<li>Tea box × 1<br>Nothing of it came back. Kept by the buyer: 2 × Tea</li>', '<li>Scarf × 1</li>'),
	), $out['account'], 'each return its own; one nobody has said anything of names nothing');
	pg_assert_same(array('product_id' => 21, 'units' => 1, 'name' => 'Mug <blue>'), $out['kept'][0][0]);
	pg_assert_same(true, $out['reads'] <= 7, 'the parts of all returns in one read: ' . $out['reads']);
}

function test_returns_kept_told_before_the_table()
{
	$mail = returns_kept_told_test_run()['mail_before'];

	pg_assert_contains('<li>Gift set × 1</li>', $mail);
	pg_assert_same(false, strpos($mail, 'Kept by'));
}

function test_returns_kept_told_to_the_webhook()
{
	$events = returns_kept_told_test_run()['events'];

	pg_assert_same(array(
		array('product_id' => 21, 'quantity' => 1, 'kept_quantity' => 1, 'fit_quantity' => 0, 'kept_amount' => 4000),
		array('product_id' => 22, 'quantity' => 1, 'kept_quantity' => 0, 'fit_quantity' => 1, 'kept_amount' => 0),
	), $events[0][1]['items'][0]['parts'], 'as GET /returns/{id} gives them');
	pg_assert_same(array(), $events[0][1]['items'][2]['parts'], 'a product that is no set');
	pg_assert_same(array(), $events[1][1]['items'][0]['parts'], 'nobody has said');
}

// The return invoice and every other text take the names from one place.
function test_returns_kept_told_by_one_function()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/returns_kept.php');

	pg_assert_same('1 × Mug, 2 × Tea', pg_return_kept_list(array(array('units' => 1, 'name' => 'Mug'), array('units' => 2, 'name' => 'Tea'))));
	pg_assert_same('', pg_return_kept_list(array()));
	pg_assert_contains('pg_return_kept_list(', pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/erp/return_kept.php'));
	pg_assert_contains('pg_return_kept_list(', pg_test_function_source('pg_return_pieces_told'));
	pg_assert_same(array('Name: Ada', 'Kept by the buyer: 1 × Mug', 'Wants instead: Size: L'), pg_return_pieces_told(array('forms' => 1, 'texts' => array(1 => 'Name: Ada'),
		'kept' => array(array('units' => 1, 'name' => 'Mug')), 'exchange' => 'Size: L')), 'beside what the line said before');
}
