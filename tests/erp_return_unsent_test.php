<?php
/**
 * Goods an invoice's order did not send yet, on the ERP's return screen
 * (includes/erp/return_unsent.php).
 */

require_once(PG_FUNCTIONS_DIR . '/includes/erp/return_unsent.php');

function erp_return_unsent_test_lines()
{
	return array(
		array('id' => 51, 'remaining_qty' => '2.0000'),
		array('id' => 52, 'remaining_qty' => '3.0000'),
		array('id' => 53, 'remaining_qty' => '1.0000'),
	);
}

function test_erp_return_unsent_goods_open_with_what_has_left()
{
	// Line 53 is the shipping, no order line stands for it.
	$unsent = erp_return_unsent_of(array(7 => 2, 8 => 1), array(7 => 51, 8 => 52), erp_return_unsent_test_lines());

	pg_assert_same(array('units' => 3, 'lines' => array(51 => 2, 52 => 1)), $unsent);
	pg_assert_same(array(0.0, 2.0, 0.0), array(erp_return_unsent_preset($unsent, 51, '2.0000'), erp_return_unsent_preset($unsent, 52, '3.0000'), erp_return_unsent_preset($unsent, 53, '1.0000')));
}

function test_erp_return_unsent_everything_sent_opens_as_before()
{
	$unsent = erp_return_unsent_of(array(7 => 0, 8 => 0), array(7 => 51, 8 => 52), erp_return_unsent_test_lines());

	pg_assert_same(0, $unsent['units']);
	pg_assert_same(array(2.0, 1.0), array(erp_return_unsent_preset($unsent, 51, '2.0000'), erp_return_unsent_preset($unsent, 53, '1.0000')));
}

function test_erp_return_unsent_counts_only_what_the_invoice_still_has()
{
	$lines = erp_return_unsent_test_lines();
	$lines[0]['remaining_qty'] = '0.0000';

	pg_assert_same(0, erp_return_unsent_of(array(7 => 2, 8 => 0), array(7 => 51, 8 => 52), $lines)['units'], 'already returned on the invoice');
}

function test_erp_return_unsent_lines_that_do_not_match_are_named_alone()
{
	$unsent = erp_return_unsent_of(array(7 => 2, 8 => 1), null, erp_return_unsent_test_lines());

	pg_assert_same(array('units' => 3, 'lines' => null), $unsent);
	pg_assert_same(2.0, erp_return_unsent_preset($unsent, 51, '2.0000'), 'which line waits is not known, so none is lowered');
}

function test_erp_return_unsent_note_leads_to_the_order()
{
	pg_assert_same('', erp_return_unsent_html(0, 12, true));

	$note = erp_return_unsent_html(3, 12, true);
	pg_assert_contains('not sent yet: 3.', $note);
	pg_assert_contains('href="add_return.php?order_id=12"', $note);
	pg_assert_false(strpos(erp_return_unsent_html(3, 12, false), 'add_return.php'), 'no way to a screen this person may not open');

	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/add_erp_return.php');
	pg_assert_contains("((\$refund_key === '') && (\$back_order_id < 1)) ? erp_return_unsent(", $screen, 'after a refund on the order nothing is asked again');
	pg_assert_contains('erp_return_unsent_preset($unsent', $screen);
	pg_assert_contains('. $output_unsent .', $screen);
}
