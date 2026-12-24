<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * My Invoices: the badge of an invoice closed by its returns alone, in a widget
 * designed before the state had an element of its own.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function account_invoices_returned_badge_node($flag, $css, $children = array())
{
	return array('type' => 'semantic', 'props' => array('tag' => 'span', 'cssClass' => $css, 'text' => 'Paid',
		'_bindings' => array('eo_visible_if' => $flag)), 'children' => $children);
}

function account_invoices_returned_row($nodes)
{
	return array('type' => 'root', 'props' => array(), 'children' => array(
		array('type' => 'semantic', 'props' => array('tag' => 'div'), 'children' => $nodes),
	));
}

function test_account_invoices_returned_uses_the_paid_badge()
{
	$row = account_invoices_returned_row(array(
		account_invoices_returned_badge_node('invoice_is_paid', 'badge text-bg-success'),
		account_invoices_returned_badge_node('invoice_is_unpaid', 'badge text-bg-secondary'),
	));
	$nodes = _pg_acct_invoices_returned_badge($row)['children'][0]['children'];

	pg_assert_same('invoice_is_returned', $nodes[0]['props']['_bindings']['eo_visible_if']);
	pg_assert_same('__invoice_status', $nodes[0]['props']['_bindings']['text'], 'says the status, not "Paid"');
	pg_assert_same('badge text-bg-secondary', $nodes[0]['props']['cssClass'], 'not the green of a paid one');
	pg_assert_same('invoice_is_unpaid', $nodes[1]['props']['_bindings']['eo_visible_if'], 'the others stay');
}

function test_account_invoices_returned_leaves_other_layouts()
{
	$own = account_invoices_returned_row(array(
		account_invoices_returned_badge_node('invoice_is_paid', 'badge'),
		account_invoices_returned_badge_node('invoice_is_returned', 'badge'),
	));
	pg_assert_same($own, _pg_acct_invoices_returned_badge($own), 'a badge of its own');

	$box = account_invoices_returned_row(array(
		account_invoices_returned_badge_node('invoice_is_paid', 'box', array(array('type' => 'content', 'props' => array('text' => 'Paid')))),
	));
	pg_assert_same($box, _pg_acct_invoices_returned_badge($box), 'an element with words in it');
}
