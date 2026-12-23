<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Making another currency the base converts no amount: prices, gift card
 * balances and the orders already placed keep their figures and are read in
 * the new base. The currency form says so beside the Base switch, the save
 * and the list's quick edit say it once more
 * (pg_store_currency_base_move_note(), includes/fn/store_currencies.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/forms/currency_form.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/currency_list_edit.php');

function test_base_move_note_only_when_the_base_moves()
{
	$note = pg_store_currency_base_move_note('TRY', 'EUR');

	pg_assert_contains('TRY', $note);
	pg_assert_contains('EUR', $note);
	pg_assert_same('', pg_store_currency_base_move_note('', 'EUR'), 'the first base of a store');
	pg_assert_same('', pg_store_currency_base_move_note('eur', 'EUR'), 'the base saved again');
	pg_assert_same('', pg_store_currency_base_move_note('TRY', ''));
}

function test_base_move_note_is_said_on_every_screen()
{
	$form = file_get_contents(PG_FUNCTIONS_DIR . '/includes/forms/currency_form.php');
	pg_assert_contains('id="base_move_note"', $form, 'beside the switch');
	pg_assert_contains('baseNote.hidden = !base.checked;', $form, 'shown while it is ticked');

	foreach (array('edit_currency.php' => 'pg_currency_form_saved_note(', 'add_currency.php' => 'pg_currency_form_saved_note(', 'includes/fn/currency_list_edit.php' => 'pg_store_currency_base_move_note(') as $file => $call) {
		pg_assert_contains($call, file_get_contents(PG_FUNCTIONS_DIR . '/' . $file), $file);
	}
}

function test_base_move_note_after_the_answer()
{
	$saved = array('change' => array('old' => 'TRY', 'new' => 'EUR'), 'move' => false);

	pg_assert_same(pg_store_currency_base_move_note('TRY', 'EUR'), pg_currency_form_saved_note($saved, ''), 'a shop that was not asked');
	pg_assert_contains('EUR', pg_currency_form_saved_note($saved, 'correction'));
	pg_assert_true(pg_currency_form_saved_note($saved, 'correction') !== pg_currency_form_saved_note($saved, ''), 'no prices to enter: they were right');
	pg_assert_same('', pg_currency_form_saved_note(array('move' => true) + $saved, 'move'), 'the move has its own card');
	pg_assert_same('', pg_currency_form_saved_note(array('change' => null) + $saved, ''));
}

function test_quick_edit_answer_carries_the_note()
{
	$cells = array('base' => array('html' => 'x', 'class' => 'y'));

	pg_assert_same('Said once.', pg_currency_quick_saved($cells, 'base', array(), 'Said once.')['notice']);
	pg_assert_false(isset(pg_currency_quick_saved($cells, 'base')['notice']), 'any other edit says nothing');
}
