<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the e-mail campaigns, contact groups and event locations an
 * assistant proposes (includes/workspace/ai_campaign_kinds.php): the
 * permission Pinegrap AI's application needs, what each kind refuses, the
 * columns a campaign change writes, the tiers a leave and a channel agent
 * meet, and the hooks that join them to the change catalogue and to
 * search_records.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/scopes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_campaign_create.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_kind_files.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// Pinegrap AI proposes one only with the kind's read and write permission.
function test_ws_ai_campaign_scope_refusal_names_the_permission()
{
	pg_assert_same('', ws_ai_store_scope_refusal('campaign', array('campaigns:read', 'campaigns:write')), 'a campaign with both');
	pg_assert_contains('campaigns:write', ws_ai_store_scope_refusal('campaign', array('campaigns:read')), 'a campaign without the write');
	pg_assert_contains('contact_groups:read and contact_groups:write', ws_ai_store_scope_refusal('contact_group', array()), 'a contact group');
	pg_assert_same('', ws_ai_store_scope_refusal('event_location', array('calendars:read', 'calendars:write')), 'an event location');

	$types = ws_ai_campaign_kinds();
	pg_assert_same(array('contact_groups:read'), ws_proposal_scopes(array(array('type' => 'contact_group')), $types), 'proposed under the read scope');
}

// A sent campaign stays as it went out; a body only of a plain-text one.
function test_ws_ai_campaign_refusal()
{
	$plain = array('status' => 'paused', 'format' => 'plain_text');

	pg_assert_same('', ws_ai_campaign_refusal('update', $plain, array('status' => 'ready', 'body' => 'Hi')), 'released and corrected');
	pg_assert_true(ws_ai_campaign_refusal('update', array('status' => 'complete') + $plain, array('subject' => 'A')) !== '', 'a sent one');
	pg_assert_true(ws_ai_campaign_refusal('update', array('format' => 'html') + $plain, array('body' => 'Hi')) !== '', 'the body of an HTML one');
	pg_assert_same('', ws_ai_campaign_refusal('update', array('format' => 'html') + $plain, array('subject' => 'New')), 'the subject of an HTML one');
	pg_assert_true(ws_ai_campaign_refusal('update', $plain, array('subject' => '  ')) !== '', 'an empty subject');
	pg_assert_true(ws_ai_campaign_refusal('update', $plain, array('from_email' => 'nobody')) !== '', 'no address');
	pg_assert_same('', ws_ai_campaign_refusal('update', $plain, array('reply_to' => '')), 'no reply-to');
	pg_assert_same('', ws_ai_campaign_refusal('delete', array('status' => 'complete') + $plain, array()), 'a sent one is deleted');
}

// A new group from the manager role up; a free name; a delete only empty.
function test_ws_ai_campaign_group_refusal()
{
	pg_assert_same('', ws_ai_campaign_group_refusal('create', array('name' => 'News'), 2), 'a manager makes one');
	pg_assert_true(ws_ai_campaign_group_refusal('create', array('name' => 'News'), 3) !== '', 'a user does not');
	pg_assert_same('', ws_ai_campaign_group_refusal('update', array('description' => 'x'), 3), 'a user changes one given to it');
	pg_assert_true(ws_ai_campaign_group_refusal('update', array('name' => ''), 1) !== '', 'no name');
	pg_assert_true(ws_ai_campaign_group_refusal('update', array('name' => 'News'), 1, true) !== '', 'a name taken');
	pg_assert_true(ws_ai_campaign_group_refusal('update', array('name' => 'News'), 1, null) !== '', 'unread');
	pg_assert_contains('4', ws_ai_campaign_group_refusal('delete', array(), 1, false, 4), 'members hold it');
	pg_assert_same('', ws_ai_campaign_group_refusal('delete', array(), 1, false, 0), 'an empty one goes');
	pg_assert_true(ws_ai_campaign_group_refusal('delete', array(), 1, false, null) !== '', 'members unread');
}

function test_ws_ai_campaign_location_refusal()
{
	pg_assert_same('', ws_ai_campaign_location_refusal('create', array('name' => 'Hall')), 'a new one');
	pg_assert_true(ws_ai_campaign_location_refusal('create', array('name' => ' ')) !== '', 'no name');
	pg_assert_true(ws_ai_campaign_location_refusal('update', array('name' => 'Hall'), true) !== '', 'a name taken');
	pg_assert_same('', ws_ai_campaign_location_refusal('delete', array(), true), 'a delete');
}

// The columns a campaign change writes; a cleared time is the column's
// default the e-mail job reads as "now".
function test_ws_ai_campaign_columns()
{
	pg_assert_same(array('status' => 'ready', 'from_email_address' => 'a@b.co', 'start_time' => '1000-01-01 00:00:00'),
		ws_ai_campaign_columns(array('status' => 'ready', 'from_email' => ' a@b.co ', 'send_at' => '')), 'mapped');
	pg_assert_same(array(), ws_ai_campaign_columns(array('bcc' => 'x@y.co')), 'an unknown field writes nothing');
}

// A campaign asks every time; a delete is tier 3; renames go under a leave.
function test_ws_ai_campaign_tiers()
{
	$types = ws_ai_campaign_kinds();
	$leave = ws_talk_leave_kinds();

	pg_assert_same('asks', $leave['campaign'], 'a campaign is classed asks');
	pg_assert_same('may', $leave['contact_group'], 'a contact group is classed may');
	pg_assert_same('may', $leave['event_location'], 'an event location is classed may');
	pg_assert_true(!empty($types['campaign']['ask_always']), 'never at once for a channel agent');
	pg_assert_same(WS_TIER_IRREVERSIBLE, ws_change_tier('campaign', 'update', array('status'), $types), 'a send');
	pg_assert_same(WS_TIER_IRREVERSIBLE, ws_change_tier('campaign', 'update', array('subject'), $types), 'what is sent');
	pg_assert_same(WS_TIER_IRREVERSIBLE, ws_change_tier('contact_group', 'delete', array(), $types), 'a group deleted');
	pg_assert_true(ws_change_tier('contact_group', 'update', array('name', 'description'), $types) < WS_TIER_IRREVERSIBLE, 'a group renamed');
	pg_assert_true(ws_change_tier('event_location', 'update', array('name'), $types) < WS_TIER_IRREVERSIBLE, 'a location renamed');
	pg_assert_same(WS_TIER_IRREVERSIBLE, ws_change_tier('event_location', 'delete', array(), $types), 'a location deleted');
}

// The text limits fit the columns they are written to.
function test_ws_ai_campaign_limits_fit_their_columns()
{
	$types = ws_ai_campaign_kinds();

	pg_assert_same(255, $types['campaign']['fields']['subject'][1], 'email_campaigns.subject');
	pg_assert_same(100, $types['contact_group']['fields']['name'][1], 'contact_groups.name');
	pg_assert_same(255, $types['contact_group']['fields']['description'][1], 'contact_groups.description');
	pg_assert_same(100, $types['event_location']['fields']['name'][1], 'calendar_event_locations.name');
	pg_assert_same(array('create', 'update', 'delete'), $types['campaign']['actions'], 'a campaign is made, changed and deleted');
}

// The catalogue, its rights, its writers and search_records reach them.
function test_ws_ai_campaign_kinds_are_wired()
{
	pg_assert_contains('ws_ai_campaign_kinds()', pg_test_function_source('ws_ai_content_kinds'), 'the catalogue adds them');
	pg_assert_contains('ws_ai_campaign_scopes()', pg_test_function_source('ws_ai_content_scopes'), 'their permissions are asked');
	pg_assert_contains('ws_ai_campaign_allowed(', pg_test_function_source('ws_ai_content_allowed'), 'their rights are asked');
	pg_assert_contains('ws_ai_campaign_rows(', pg_test_function_source('ws_ai_content_rows'), 'search_records reads them');

	foreach (array('campaign', 'contact_group', 'event_location') as $kind) {
		pg_assert_contains('ws_ai_campaign_check(', pg_test_function_source('ws_change_write_' . $kind), $kind . ' is checked again at the write');
	}

	pg_assert_contains('pg_contact_group_delete(', pg_test_function_source('ws_change_write_contact_group'), 'the group goes as on the API');
	pg_assert_contains("status <> 'complete'", pg_test_function_source('ws_change_write_campaign'), 'never a campaign sent meanwhile');
}

// The sender and reply-to addresses pass the campaign screen's own test
// (validate_email_address()): an address it refuses is refused here too.
function test_ws_ai_campaign_addresses_as_the_screen_checks_them()
{
	$plain = array('status' => 'paused', 'format' => 'plain_text');

	pg_assert_same('', ws_ai_campaign_refusal('update', $plain, array('from_email' => 'news@example.com')), 'an address');
	pg_assert_true(ws_ai_campaign_refusal('update', $plain, array('from_email' => 'news@example.c')) !== '', 'a one-letter ending');
	pg_assert_true(ws_ai_campaign_refusal('update', $plain, array('reply_to' => 'news@[127.0.0.1]')) !== '', 'an address at an IP');
}

// A contact group's description keeps its line breaks, as the contact group
// screen stores them (LF, at most 255 characters).
function test_ws_ai_campaign_group_description_keeps_its_lines()
{
	$field = ws_ai_campaign_kinds()['contact_group']['fields']['description'];

	pg_assert_same("Spring offers\nfor members", ws_change_value($field, "Spring offers\r\nfor members"), 'the line break kept');
	pg_assert_same(255, $field[1], 'the column\'s width');
}

// Refused for a campaign not ready to be stored; the recipients are asked
// by the same check on the route and the change.
function test_ws_ai_campaign_create()
{
	$full = array('subject' => 'Hi', 'body' => 'Text', 'from_email' => 'news@example.com', 'purpose' => 'commercial', 'email_address' => 'me@example.com');
	$user = array('id' => 1, 'role' => 0);

	$checked = pg_email_campaign_text_check($user, $full);
	pg_assert_same('', $checked['error'], 'complete');
	pg_assert_same('paused', $checked['values']['status'], 'kept as a draft');
	pg_assert_same('plain_text', $checked['values']['format']);

	foreach (array('subject' => 'subject', 'body' => 'body', 'from_email' => 'from_email', 'purpose' => 'purpose', 'email_address' => 'contact_group_ids') as $left => $field) {
		$input = $full;
		unset($input[$left]);
		pg_assert_same($field, pg_email_campaign_text_check($user, $input)['field'], 'without ' . $left);
	}

	pg_assert_same('email_address', pg_email_campaign_text_check($user, array('email_address' => 'nobody') + $full)['field']);

	pg_assert_contains('create', ws_ai_campaign_kinds()['campaign']['actions']);
	pg_assert_true(ws_ai_campaign_check($user, 'campaign', 'create', null, $full + array('status' => 'ready')) !== '', 'a new one is not sent by its making');
	pg_assert_same('', ws_ai_campaign_check($user, 'campaign', 'create', null, $full));
	pg_assert_same(array('contact_group_ids', 'excluded_contact_group_ids', 'email_address'), ws_change_decision_left_out('campaign'), 'neither an address nor a group is told to the channel');
	pg_assert_same(lang('Commercial'), ws_change_enum_label('campaign', 'commercial'), 'the purpose in the words of its screen');
	pg_assert_contains('pg_email_campaign_text_create(', pg_test_function_source('ws_ai_cn_campaign_write'), 'made as POST /campaigns makes one');
}

// The recipients are counted as they would be picked, without the contact
// that making the campaign adds for a new address.
function test_ws_ai_campaign_recipients_are_counted()
{
	$user = array('id' => 1, 'role' => 0, 'contacts' => true);
	$full = array('subject' => 'Hi', 'body' => 'Text', 'from_email' => 'news@example.com', 'purpose' => 'commercial', 'email_address' => 'me@example.com');

	pg_assert_same(1, pg_email_campaign_recipient_count($user, pg_email_campaign_text_check($user, $full)));
	pg_assert_same(null, pg_email_campaign_recipient_count($user, pg_email_campaign_text_check($user, array('subject' => '') + $full)), 'one refused is not counted');
	pg_assert_same(array(3 => 'included', 4 => 'excluded'), pg_email_campaign_checked_groups(array('included' => array(3), 'excluded' => array(3, 4))), 'a group in both lists is included');

	$row = ws_ai_cn_recipients_row($user, $full);
	pg_assert_same(array('recipients', lang('Recipients'), '1'), array($row[0]['name'], $row[0]['label'], $row[0]['to']));
	pg_assert_true(strpos(pg_test_function_source('pg_email_campaign_find_recipients'), 'INSERT') === false, 'counting writes nothing');
	pg_assert_contains('pg_email_campaign_find_recipients(', pg_test_function_source('pg_email_campaign_pick_recipients'), 'the same addresses are written');
	pg_assert_contains('pg_email_campaign_recipient_count(', pg_test_function_source('ws_ai_cn_campaign_read'), 'none at all is refused when proposed');
	$waits = array('record_type' => 'campaign', 'action' => 'create', 'status' => 'pending');
	pg_assert_same($row, ws_ai_cn_card_rows($user, $waits, $full), 'the card says it while it waits');
	pg_assert_same(array(), ws_ai_cn_card_rows($user, array('status' => 'applied') + $waits, $full));
	pg_assert_same(array(), ws_ai_cn_card_rows($user, array('action' => 'update') + $waits, $full));
	pg_assert_contains('ws_ai_cn_card_rows(', pg_test_function_source('ws_changes_map'));

	// The fields that would go out as they are written.
	$named = ws_ai_cn_card_rows($user, $waits, array('body' => 'Hi ^^frist_name^^') + $full);
	pg_assert_same(array('recipients', 'unfilled_fields'), array_column($named, 'name'));
	pg_assert_contains('^^frist_name^^', $named[1]['to']);
	pg_assert_contains('^^first_name^^', $named[1]['to'], 'the field meant');
	pg_assert_same(array(), ws_ai_cn_unfilled_row(array('body' => 'Hi ^^order_reference_code^^'), array('type' => 'automatic', 'action' => 'order_abandoned', 'subject' => '', 'format' => 'plain_text')), 'judged by its own kind');
	pg_assert_contains('^^x^^', ws_ai_cn_unfilled_row(array('status' => 'ready'), array('type' => 'manual', 'action' => '', 'subject' => '^^x^^', 'body' => 'Hi', 'format' => 'plain_text'))[0]['to'], 'the stored words of one released');
}

// A reader without the contacts right learns neither the groups' names,
// their numbers nor how many addresses they hold, on the card, in the API's
// answer and in the difference drawer.
function test_ws_ai_campaign_groups_stay_with_their_readers()
{
	$reader = array('id' => 9, 'role' => 3, 'contacts' => false, 'emails' => true);
	$hidden = ws_ai_cn_groups_hidden();
	$fields = array('subject' => 'Hi', 'body' => 'Text', 'from_email' => 'news@example.com', 'purpose' => 'commercial', 'contact_group_ids' => array(12));

	pg_assert_same($hidden, ws_ai_cn_groups_show($reader, array(12)));
	pg_assert_same(array(), ws_ai_cn_recipients_row($reader, $fields), 'no count');
	pg_assert_same(array(), ws_ai_cn_recipients_row($reader, array('contact_group_ids' => array(), 'excluded_contact_group_ids' => array(12)) + $fields), 'nor through a group left out');
	pg_assert_same($hidden, ws_change_show('campaign', 'contact_group_ids', array(12)), 'nobody asked for: not named');
	pg_assert_true(strpos($hidden, '12') === false);

	pg_assert_true(ws_change_reader_field('campaign', 'excluded_contact_group_ids'));
	pg_assert_false(ws_change_reader_field('campaign', 'subject'));
	$shown = ws_change_reader_shown('campaign', array(array('name' => 'subject', 'to' => 'Hi'), array('name' => 'contact_group_ids', 'to' => $hidden), array('label' => 'Line 1', 'to' => 'x')));
	pg_assert_same(array('contact_group_ids' => $hidden), $shown);

	$tabs = ws_assist_diff_tabs('campaign', 'create', array(array('name' => 'contact_group_ids', 'from' => null, 'to' => array(12))), null, 0, array('contact_group_ids' => 'Members'));
	pg_assert_same('Members', implode('', array_column($tabs[0]['diff']['to'], 'text')), 'the drawer as the card');
	pg_assert_contains('ws_change_reader_field($type, $name)', pg_test_function_source('ws_api_change_fields_present'), 'the API as the card');
	pg_assert_contains('ws_ai_cn_groups_show($viewer', pg_test_function_source('ws_changes_map'));
}

function test_ws_ai_campaign_guide_says_who_sends_a_ready_one()
{
	pg_assert_contains('the e-mail job send it', ws_ai_campaign_status_guide(true), 'with the job on the job sends');
	pg_assert_contains('Send Campaign', ws_ai_campaign_status_guide(false), 'with the job off a person presses the button');
	pg_assert_same(false, strpos(ws_ai_campaign_status_guide(false), 'lets the e-mail job'), 'no sending is promised');
	pg_assert_contains(ws_ai_campaign_status_guide(email_campaign_job_enabled()), ws_ai_campaign_kinds()['campaign']['guide'], 'the kind carries it');
}
