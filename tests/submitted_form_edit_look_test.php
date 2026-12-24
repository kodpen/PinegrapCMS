<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Edit Submitted Form in the panel's look: its pills, status lines, field
 * parts and History, and the classes a script or an error state still reads.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_submitted_form_edit_look_pills_and_lines()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_submitted_form.php');

	foreach (array('teal' => 'Complete', 'amber' => 'Incomplete') as $tone => $word) {
		pg_assert_contains('<span class="pg-pill pg-tone-' . $tone . '">\' . lang(\'' . $word . '\')', $source, $word . ' is a ' . $tone . ' pill, as on the list');
	}

	// The Payment pill is the list's own.
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_list.php');
	pg_assert_contains('$payment_value = pg_submitted_form_list_payment_badge($form_payment);', $source);

	foreach (array('teal' => array('Paid', 1700000000), 'amber' => array('Unpaid', 0)) as $tone => $pill) {
		pg_assert_same('<span class="pg-pill pg-tone-' . $tone . '">' . h(lang($pill[0])) . '</span>',
			pg_submitted_form_list_payment_badge(array('order_id' => 7, 'paid_at' => $pill[1], 'fee_ended' => '')), $pill[0] . ' is a ' . $tone . ' pill');
	}

	pg_assert_false(strpos($source, 'class="badge') !== false, 'no old badge');
	pg_assert_false(strpos($source, '<dl class="mb-0">') !== false, 'every list of lines is a pg-kv');
}

// The button posts its own form through the form attribute and is asked for first.
function test_submitted_form_edit_look_payment_button_still_posts()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_submitted_form.php');

	pg_assert_contains('<button type="submit" form="pg_record_offline_payment" name="record_offline_payment" value="1" class="pg-button pg-button-quiet pg-button-sm" data-confirm-content="', $source);
	pg_assert_contains('<form id="pg_record_offline_payment"', $source);
	pg_assert_contains('trim($output_payment_button . ', $source, 'it is drawn with the Summary\'s buttons');
}

// Return finds Save by its solid success classes (backend.src.js).
function test_submitted_form_edit_look_save_keeps_its_script_classes()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_submitted_form.php');

	pg_assert_same(1, preg_match('/name="save_button" value="Save" class="[^"]*btn-solid theme-success/', $source));
	pg_assert_same(1, preg_match('/name="save_for_later_button" value="Save for Later" class="[^"]*btn-solid theme-success/', $source));
}

// The rose edge of a refused group is on .check, so it stays beside the recipe.
function test_submitted_form_edit_look_field_parts()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/forms/submitted_form_form.php');

	pg_assert_contains("'class'=>'check pg-checkbox'", $source);
	pg_assert_contains("'name'=> \$field['id'] . '_delete_file', 'id'=> \$field['id'] . '_delete_file', 'value'=>'1', 'class'=>'pg-switch no-bs'", $source);
	pg_assert_contains('<a class="pg-button pg-button-quiet max-w-100"', $source);
	pg_assert_contains('<span class="text-truncate">\' . h($attachment[\'name\'])', $source, 'a long file name is cut, not centred past its button');
}

function test_submitted_form_edit_look_history()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/record_revisions.php');

	pg_assert_same(0, preg_match('/class="btn |class="badge/', $source), 'no old button or badge');
	pg_assert_false(strpos($source, 'pg-button-fill') !== false, 'Save is the screen\'s one filled button');
}

// Summary names the contact as the list does: a link for whoever may open
// it, the name alone for others, nothing without one.
function test_submitted_form_edit_look_contact_line()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/forms/submitted_form_form.php');

	pg_assert_same('', pg_submitted_form_contact_row(0, 'Ayse', true));
	pg_assert_contains('<a class="pg-link-secondary" href="edit_contact.php?id=3">Ay&lt;se</a>', pg_submitted_form_contact_row(3, 'Ay<se', true));
	pg_assert_false(strpos(pg_submitted_form_contact_row(3, 'Ayse', false), '<a ') !== false, 'no link without the right');
	pg_assert_contains('[' . lang('No Name') . ']', pg_submitted_form_contact_row(3, ' ', true));
	pg_assert_contains('pg_submitted_form_contact_row(', (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_submitted_form.php'));
}
