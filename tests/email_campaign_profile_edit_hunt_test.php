<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for faults found on the campaign profile create, edit and duplicate
 * screens (includes/forms/email_campaign_profile_form.php): the contact group
 * picker's labels, the store credit actions' commerce check, the stored
 * calendar event kept in its picker, and the profiles that became flows left
 * out of the "campaign sent" picker.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/forms/email_campaign_profile_form.php');

// liveform prints a select option's label as it is, so a group name with
// markup or an ampersand must be escaped by the picker.
function test_email_campaign_profile_group_label_is_escaped()
{
	pg_assert_same('Kids &lt;5 &amp; teens', pg_email_campaign_profile_group_label('Kids <5 & teens', ''), 'static group name escaped');

	$dynamic = pg_email_campaign_profile_group_label('<b>VIP</b>', 'dynamic');
	pg_assert_same(false, strpos($dynamic, '<b>'), 'rule-filled group name escaped');
	pg_assert_contains('&lt;b&gt;VIP&lt;/b&gt;', $dynamic, 'rule-filled group keeps its name');
}

function test_email_campaign_profile_group_options_use_the_label()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/forms/email_campaign_profile_form.php');

	pg_assert_contains('$label = pg_email_campaign_profile_group_label($group[\'name\'], $group[\'kind\']);', $source, 'the group picker builds its labels escaped');
}

// The store credit actions need commerce access like the order actions: the
// import and the API refused them, the form saved them.
function test_email_campaign_profile_credit_actions_need_commerce()
{
	foreach (array('order_completed', 'product_ordered', 'subscription_renewed', 'credit_issued', 'credit_expiring', 'access_ending') as $action) {
		pg_assert_same(true, pg_email_campaign_profile_action_needs_commerce($action), $action);
	}

	foreach (array('', 'calendar_event_reserved', 'custom_form_submitted', 'email_campaign_sent', 'booking_confirmed', 'contact_group_joined') as $action) {
		pg_assert_same(false, pg_email_campaign_profile_action_needs_commerce($action), 'no commerce: ' . $action);
	}

	pg_assert_same(lang('Sorry, you do not have access to that action.'), pg_email_campaign_profile_values_problem(array(
		'name' => 'Credit', 'enabled' => '1', 'action' => 'credit_issued', 'format' => 'plain_text',
		'from_email_address' => 'a@example.com', 'schedule_length' => '1', 'schedule_unit' => 'days', 'purpose' => 'commercial',
	), false), 'the import refuses a credit action without commerce');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/forms/email_campaign_profile_form.php');
	$validate = substr($source, (int) strpos($source, 'function pg_email_campaign_profile_form_validate('));

	pg_assert_contains('pg_email_campaign_profile_action_needs_commerce($liveform->get(\'action\'))', $validate, 'the form checks the credit actions too');
}

// A stored calendar event whose reservations were turned off is not offered
// by get_calendar_event_options(): the picker showed the placeholder and the
// save asked for an event, so it is kept, marked.
function test_email_campaign_profile_calendar_options_keep_the_stored_event()
{
	$options = array(
		array('label' => '-Select calendar event-', 'value' => ''),
		array('label' => 'Open day', 'value' => '4'),
	);

	pg_assert_same($options, pg_email_campaign_profile_calendar_options($options, 4, array('name' => 'Open day', 'short_description' => '')), 'a listed event is not added twice');
	pg_assert_same($options, pg_email_campaign_profile_calendar_options($options, 0, null), 'nothing stored');
	pg_assert_same($options, pg_email_campaign_profile_calendar_options($options, 9, null), 'a deleted event is not invented');

	$kept = pg_email_campaign_profile_calendar_options($options, 9, array('name' => 'Tom & Jerry', 'short_description' => 'Matinee'));
	pg_assert_same(3, count($kept), 'the stored event is added');
	pg_assert_same('9', $kept[2]['value'], 'with its id');
	pg_assert_contains('Tom &amp; Jerry - Matinee', $kept[2]['label'], 'escaped name and description');
	pg_assert_contains(lang('reservations off'), $kept[2]['label'], 'marked');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/forms/email_campaign_profile_form.php');
	pg_assert_contains("'options'=>pg_email_campaign_profile_calendar_options(get_calendar_event_options(array('reservations' => true))", $source, 'the picker keeps the stored event');
}

// A profile a flow was made of cannot be followed (the save refuses it), so
// the picker no longer offers it.
function test_email_campaign_profile_follow_picker_leaves_out_converted()
{
	$follows = array(3 => 2);

	pg_assert_same(array(2, 3, 7), pg_email_campaign_profile_follow_picker_left_out(2, $follows, array(7 => 70)), 'downstream and converted');
	pg_assert_same(array(5, 7), pg_email_campaign_profile_follow_picker_left_out(0, $follows, array(7 => 70, 5 => 50)), 'new profile: converted only');
	pg_assert_same(array(), pg_email_campaign_profile_follow_picker_left_out(0, $follows, array()), 'nothing to leave out');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/forms/email_campaign_profile_form.php');
	pg_assert_contains('pg_email_campaign_profile_follow_picker_left_out($profile_id, pg_email_campaign_profile_follow_map(), pg_profile_flow_converted())', $source, 'the form uses it');
}
