<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a custom form changed after it has answers: a field added later
 * is shown unanswered on an old submission, and a choice taken out of a list
 * stays on the site's edit form.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/forms/submitted_form_form.php');

// A field with no stored row was not asked when the form was sent: its
// default ("News: Yes") is not an answer. A staff field keeps its default,
// the visitor never saw it.
function test_field_added_later_is_unanswered()
{
	$fields = array(
		array('id' => '1', 'type' => 'text box', 'office_use_only' => '0'),
		array('id' => '2', 'type' => 'check box', 'office_use_only' => '0'),
		array('id' => '3', 'type' => 'pick list', 'office_use_only' => '1'),
		array('id' => '4', 'type' => 'file upload', 'office_use_only' => '0'),
		array('id' => '5', 'type' => 'signature', 'office_use_only' => '0'),
		array('id' => '6', 'type' => 'information', 'office_use_only' => '0'),
		array('id' => '7', 'type' => 'radio button', 'office_use_only' => '0'),
	);

	pg_assert_same(array(2, 7), pg_submitted_form_unanswered_ids($fields, array('1')), 'the fields the submission has no row for');
	pg_assert_same(array(), pg_submitted_form_unanswered_ids($fields, array(1, 2, '7')), 'none when all were answered');

	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_submitted_form.php');
	pg_assert_contains('pg_submitted_form_unanswered_ids(', $screen, 'Edit Submitted Form empties them');
}

// A pick list with no empty choice made the browser choose the first one.
function test_unanswered_pick_list_offers_an_empty_choice()
{
	$options = array(array('id' => '9', 'label' => 'Web', 'value' => 'Web', 'default_selected' => '1'));
	$field = array('id' => '3', 'type' => 'pick list', 'multiple' => '0');

	$blank = pg_submitted_form_empty_choice($options, '', $field);
	pg_assert_same(array('', 'Web'), array_column($blank, 'value'), 'the empty choice comes first');
	pg_assert_same($options, pg_submitted_form_empty_choice($options, 'Web', $field), 'an answered list is as it was');
	pg_assert_same($blank, pg_submitted_form_empty_choice($blank, '', $field), 'a list that has one gets no second');
	pg_assert_same($options, pg_submitted_form_empty_choice($options, '', array('multiple' => '1') + $field), 'a multiple list can be left empty');
	pg_assert_same($options, pg_submitted_form_empty_choice($options, '', array('type' => 'radio button') + $field), 'a radio group too');
}
