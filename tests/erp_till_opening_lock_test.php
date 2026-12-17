<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the period lock on a till's opening figure: while the lock
 * covers a movement of the till, the till form refuses another Opening
 * Balance and draws the field read only (erp_till_opening_lock_note(),
 * erp_till_opening_lock_refusal(), includes/erp/till_form.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_ERP_ENTRY')) {
	define('PG_ERP_ENTRY', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/till_form.php');

// Which tills the lock holds: only one with a movement on or before the lock date.
function test_erp_till_opening_lock_note_follows_the_first_movement()
{
	pg_assert_same('', erp_till_opening_lock_note('', '2026-11-10'), 'no lock: the figure is free');
	pg_assert_same('', erp_till_opening_lock_note('2026-11-30', ''), 'no movement: the figure is free');
	pg_assert_same('', erp_till_opening_lock_note('2026-11-30', '2026-12-01'), 'first movement after the lock: free');
	pg_assert_true(erp_till_opening_lock_note('2026-11-30', '2026-11-10') !== '', 'first movement before the lock: held');
	pg_assert_true(erp_till_opening_lock_note('2026-11-30', '2026-11-30') !== '', 'first movement on the lock date: held');
	pg_assert_same('', erp_till_opening_lock_note('0000-00-00', '2026-11-10'), 'the unset lock value holds nothing');
}

// What the POST refuses: a changed figure on a held till, never the same one.
function test_erp_till_opening_lock_refusal_only_refuses_a_change()
{
	$held = erp_till_opening_lock_note('2026-11-30', '2026-11-10');

	pg_assert_same($held, erp_till_opening_lock_refusal('2026-11-30', '2026-11-10', 10000, 12500), 'a changed figure is refused');
	pg_assert_same('', erp_till_opening_lock_refusal('2026-11-30', '2026-11-10', 10000, 10000), 'the same figure saved again passes');
	pg_assert_same('', erp_till_opening_lock_refusal('', '2026-11-10', 10000, 12500), 'no lock: a change passes');
	pg_assert_same('', erp_till_opening_lock_refusal('2026-11-30', '', 10000, 12500), 'no movement: a change passes');
	pg_assert_same('', erp_till_opening_lock_refusal('2026-11-30', '2026-12-01', 10000, 12500), 'movements after the lock: a change passes');
	pg_assert_same($held, erp_till_opening_lock_refusal('2026-11-30', '2026-11-30', 0, -500), 'on the lock date a change is refused');
}

// The sentence names the way out; no correction movement is written.
function test_erp_till_opening_lock_note_names_the_way_out()
{
	$note = erp_till_opening_lock_note('2026-11-30', '2026-11-10');
	pg_assert_contains('receipt or a payment dated after the lock', $note, 'the receipt or payment after the lock');
}

// The edit screen asks the rule on the POST and draws the field read only.
function test_erp_till_opening_lock_wired_on_the_edit_screen()
{
	$edit = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_erp_till.php');
	pg_assert_contains('erp_till_opening_lock_refusal(', $edit, 'the POST asks the rule');
	pg_assert_contains('erp_till_opening_lock_note(', $edit, 'the screen asks for the note');

	$form = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/till_form.php');
	pg_assert_contains('$opening_attributes[\'readonly\'] = \'readonly\'', $form, 'the field is drawn read only');
	pg_assert_contains('opening_balance_lock_note', $form, 'the note is tied to the field');
}
