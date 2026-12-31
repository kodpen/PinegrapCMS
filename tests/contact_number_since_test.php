<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the day a contact number became today's holder's and the readers
 * that leave out what was made before it
 * (includes/fn/contact_number_since.php).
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_people.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_number_since.php');

function _contact_since_person($email, $first, $last, $at = 0)
{
	return array('at' => $at, 'email' => $email, 'first_name' => $first, 'last_name' => $last);
}

function test_contact_since_day()
{
	$today = _contact_since_person('ada@example.test', 'Ada', 'Holder');
	$other = _contact_since_person('ben@example.test', 'Ben', 'Before', 500);
	$self = _contact_since_person('ada@example.test', 'ADA', 'Holder', 700);

	pg_assert_same(0, pg_contact_since_day(array(), $today), 'never given again');
	pg_assert_same(500, pg_contact_since_day(array($other), $today), 'somebody else had it');
	pg_assert_same(0, pg_contact_since_day(array($self), $today), 'their own number back');
	pg_assert_same(700, pg_contact_since_day(array($other, $self), $today), 'somebody else among them: the last line');
	pg_assert_same(700, pg_contact_since_day(array($self, $other), $today), 'in any order');
	pg_assert_same(500, pg_contact_since_day(array(_contact_since_person('ada@example.test', 'Eve', 'Holder', 500)), $today), 'a shared address, another name');
	pg_assert_same(500, pg_contact_since_day(array(_contact_since_person('', '', '', 500)), $today), 'an emptied line cannot say who');
	pg_assert_same(500, pg_contact_since_day(array(_contact_since_person('', '', '', 500)), _contact_since_person('', '', '')), 'two without an address are not one person');
}

// The rows left out are those an erasure leaves out for today's holder, a
// merge included: a row the kept contact got from another one is older than
// the day and cannot be told from the earlier holder's.
function test_contact_since_same_rows_as_an_erasure()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_export.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_old_numbers.php');

	$line = function ($id, $at, $action) {
		return array('id' => $id, 'entity_id' => 7, 'created_at' => $at, 'action' => $action);
	};
	$rows = array();

	foreach (array(0, 100, 500, 501, 800, 900) as $index => $made) {
		$rows[] = array('id' => $index + 1, 'contact_id' => 7, 'made' => $made);
	}

	foreach (array('plain' => array(), 'merged' => array($line(2, 850, 'merge'))) as $how => $more) {
		$all = array_merge(array($line(1, 500, 'delete')), $more);
		$spans = pg_privacy_old_spans(array(), $all, array(7), array(7 => array('line' => 1, 'at' => 500, 'live' => true)));
		$spans['joined'] = pg_privacy_old_joined($all);
		$erasure = pg_privacy_old_sort($rows, $spans)['ids'];
		$reader = array();

		foreach ($rows as $row) {
			if ($row['made'] > 500) {
				$reader[] = $row['id'];
			}
		}

		pg_assert_same($erasure, $reader, $how);
	}
}

function test_contact_since_condition()
{
	pg_assert_same(" AND (((orders.contact_id IN (7)) AND (COALESCE(orders.order_date, 0) <= CASE orders.contact_id WHEN 7 THEN 500 END)) IS NOT TRUE)", pg_contact_since_condition('orders', array(7 => 500)));
	pg_assert_same(" AND (((q.contact_id IN (7, 9)) AND (COALESCE(q.created_at, 0) <= CASE q.contact_id WHEN 7 THEN 500 WHEN 9 THEN 600 END)) IS NOT TRUE)", pg_contact_since_condition('cart_quotes', array(7 => 500, 9 => 600), 'q'));
	pg_assert_same(" AND (((email_recipients.contact_id IN (7))) IS NOT TRUE)", pg_contact_since_condition('email_recipients', array(7 => 500)), 'a table without a day');
	pg_assert_contains(" AND ((consent_log.status = 'refused') OR ((", pg_contact_since_condition('consent_log', array(7 => 500), '', "consent_log.status = 'refused'"));
	pg_assert_same('', pg_contact_since_sql('orders', 7), 'no trail, the query as before');
	pg_assert_same('', pg_contact_since_sql('orders', null));
	pg_assert_true(pg_contact_since_holds(7, 0), 'no trail, every record');
	pg_assert_same(array(array('contact_id' => 7, 'order_date' => 1)), pg_contact_since_rows('orders', array(array('contact_id' => 7, 'order_date' => 1))), 'no trail, the rows as read');
}

function test_contact_since_kept_numbers()
{
	$ids = array(5, 100, 101, 4000000000);
	pg_assert_same(array('line' => 900, 'ids' => $ids), pg_contact_since_kept(pg_contact_since_keep(900, array(101, 4000000000, 5, 100))), 'written and read back in order');
	pg_assert_same(array('line' => 900, 'ids' => array()), pg_contact_since_kept(pg_contact_since_keep(900, array())), 'none deleted');

	foreach (array('', 'x', '9', "9:a\n", '-1:a') as $text) {
		pg_assert_same(array('line' => 0, 'ids' => array()), pg_contact_since_kept($text), 'another text reads the trail whole');
	}
}

function test_contact_since_reads()
{
	$lines = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/contact_number_since_run.php') . ' 2>&1', $lines);
	$got = json_decode(implode("\n", $lines), true);

	if (is_array($got) && !empty($got['skipped'])) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');
		return;
	}

	pg_assert_true(is_array($got), 'the run answers: ' . implode(' ', $lines));

	if (!is_array($got)) {
		return;
	}

	pg_assert_same(array('7' => 500, '12' => 640), $got['list'], 'given again: 7, 12; the same person: 8; nobody now: 9; never: 10');
	pg_assert_same(array('20' => 600, '22' => 650, '24' => 670), $got['erased'], 'the holder before was erased: the day of the erasure; 23 is not erased yet');
	ksort($got['later']);
	ksort($got['another']);
	pg_assert_same($got['list'] + $got['erased'], $got['all'], 'every number given again');
	pg_assert_same(array(500, 0, 0, 0), $got['one']);
	pg_assert_same(array(3, 1, 0), $got['asked'], 'a number never given again costs one query, a second reader none; the erasures are read once a request');
	pg_assert_same(array(3, 4, 5, 8), $got['orders_of_7_or_none'], 'a row without a contact stays, one without a day does not');
	pg_assert_same(array(1, 2, 6, 9), $got['orders_of_10']);
	pg_assert_same(array(false, false, true), $got['holds']);
	pg_assert_same(array(0, 7, 10, 0), $got['rows'], 'the record stays, its contact is nobody');
	pg_assert_same(array(0, 7, 0, 7, 0), $got['unpaid'], 'an unpaid fee order was made with its submission or booking');
	pg_assert_same(array(2, 0), $got['asked_unpaid'], 'read for a number given again alone');
	pg_assert_same(array(10, 0, 7, 0, 0), $got['of'], 'never given again, made before the day, after it, a record that is gone, no contact');
	pg_assert_same(array(1, 0), $got['asked_of'], 'the record is read for a number given again alone');
	pg_assert_same(array(32, 33), $got['channels_of_7'], 'a channel from after the day, and an old one tied by hand after it');
	pg_assert_same(array(32, 33, 39), $got['channels_named']);
	pg_assert_same(array(
		'31' => ' 0|0', '32' => 'contact 7|7', '33' => 'contact 7|7', '34' => ' 0|0', '35' => ' 0|0', '36' => ' 0|0', '37' => ' 0|0',
		'38' => 'user_account 3|0', '39' => 'contact 10|10', '40' => ' 0|0',
	), $got['channel_customers'], 'the opened channel says what the lists say');
	pg_assert_same(array(0, 0, 1), $got['asked_channels'], 'its lines are read for a channel from before the day alone');
	pg_assert_same(array('7' => 500, '10' => 2000, '12' => 640, '20' => 600), $got['later'], 'a number deleted after the last read is found, the kept ones stay');
	pg_assert_true($got['later_from'] > 1, 'without the first lines being read again');
	pg_assert_same(array(31, 32, 33), $got['accounts'], 'an account up to the erasure is an earlier holder\'s');
	pg_assert_same($got['later'], $got['another'], 'a trail shorter than the one read is read whole');
}

/**
 * Every reader that leaves out what was made before the day: file => its
 * functions, '' for a file's own code. A new reader of a person's records by
 * contact number is added.
 */
function _contact_since_readers()
{
	return array(
		'email_campaign_job.php' => array('email_campaign_job_prepare'),
		'includes/api/resources/cart_quotes.php' => array('api_cart_quote_answer', 'api_cart_quotes_list'),
		'includes/api/resources/customers.php' => array('api_customer_consents_sql'),
		'includes/api/resources/feedback.php' => array('api_feedback_responses_query'),
		'includes/api/resources/orders.php' => array('api_order_present', 'api_orders_list'),
		'includes/api/resources/volunteers.php' => array('api_volunteer_hours_for'),
		'includes/dashboard/widgets/widget_7.php' => array('pg_dashboard_activity_forms'),
		'includes/dashboard/widgets/widget_8.php' => array('pg_dashboard_widget_8', 'pg_dashboard_recent_orders'),
		'includes/erp/notify.php' => array('erp_overdue_notify_candidates'),
		'includes/fn/application_repeats.php' => array('pg_application_repeat_rows'),
		'includes/fn/audiences.php' => array('pg_audience_sql_condition', 'pg_audience_sql_visits'),
		'includes/fn/calendar_event_back.php' => array('pg_calendar_event_back_rows'),
		'includes/fn/calendar_event_changed.php' => array('pg_calendar_event_messages_unreserved'),
		'includes/fn/calendar_event_notice.php' => array('pg_calendar_event_notice_holders'),
		'includes/fn/cart_quotes.php' => array('pg_cart_quote_panel_rows'),
		'includes/fn/cart_recovery.php' => array('pg_cart_recovery_left_cart', 'pg_cart_staff_unreminded'),
		'includes/fn/contact_list.php' => array('pg_contact_list_view'),
		'includes/fn/contact_merge_move.php' => array('pg_contact_merge_keep_sms_answer', 'pg_contact_holder_left', 'pg_contact_merge_holding'),
		'includes/fn/contact_merged_into.php' => array('pg_contact_merged_into'),
		'includes/fn/contact_order_list.php' => array('pg_contact_order_list_source'),
		'includes/fn/courses_admin.php' => array('pg_course_first_orders_sources'),
		'includes/fn/customer_quantity_limit.php' => array('pg_customer_quantity_contact'),
		'includes/fn/customer_rhythm_pass.php' => array('pg_customer_rhythm_job_run'),
		'includes/fn/customer_rhythm_report.php' => array('pg_customer_rhythm_contact_row', '_pg_customer_rhythm_orders_read', 'pg_customer_rhythm_customer_orders'),
		'includes/fn/customer_values.php' => array('pg_customer_value_job_run'),
		'includes/fn/ecommerce.php' => array('pg_offer_customer_orders_sql', 'pg_erp_member_account'),
		'includes/fn/email_campaign_send.php' => array('pg_email_campaign_create_follow_ups'),
		'includes/fn/event_ticket_move.php' => array('pg_event_ticket_move_campaigns', 'pg_event_ticket_move_reminders'),
		'includes/fn/feedback_followup.php' => array('pg_feedback_answered', 'pg_feedback_followup_where'),
		'includes/fn/feedback_report.php' => array('pg_feedback_contact_scores'),
		'includes/fn/feedback_sends.php' => array('pg_feedback_record_facts', 'pg_feedback_periodic_page'),
		'includes/fn/form_gives.php' => array('pg_form_gives_paid'),
		'includes/fn/form_join_mail.php' => array('pg_form_join_mail_groups'),
		'includes/fn/form_mails.php' => array('pg_cf_form_mails_send_for_record'),
		'includes/fn/form_submitted_mail.php' => array('pg_form_submitted_mail_submissions'),
		'includes/fn/form_subscription.php' => array('pg_fs_hold_submission'),
		'includes/fn/lead_journey_view.php' => array('pg_lead_journey_read'),
		'includes/fn/lead_touch.php' => array('pg_lead_touch_earlier', 'pg_lead_became'),
		'includes/fn/lone_box_people.php' => array('pg_lone_box_ticks', 'pg_lone_box_said'),
		'includes/fn/mail.php' => array('pg_auto_campaigns_write', 'pg_send_custom_form_notifications'),
		'includes/fn/membership_activation.php' => array('pg_membership_activation_waiting'),
		'includes/fn/order_completion.php' => array('pg_order_rights_user_id', 'pg_order_account_orders_sql'),
		'includes/fn/order_export.php' => array('pg_order_export_sql', 'pg_order_export_look'),
		'includes/fn/order_group_left.php' => array('pg_order_group_left_notes', 'pg_order_group_left_other_order'),
		'includes/fn/order_list_figures.php' => array('pg_order_list_figures_sql'),
		'includes/fn/order_mail_address.php' => array('pg_order_mail_addresses'),
		'includes/fn/order_membership_back.php' => array('pg_order_membership_bought_lines'),
		'includes/fn/order_page_list.php' => array('pg_order_page_list_from', 'pg_order_page_list_search_tables'),
		'includes/fn/order_ship_mark.php' => array('pg_order_ship_mail_address'),
		'includes/fn/order_view.php' => array('pg_order_view_contact_orders_count'),
		'includes/fn/outside_mail_language.php' => array('pg_outside_mail_language'),
		'includes/fn/referral.php' => array('pg_referral_referrer'),
		'includes/fn/sms.php' => array('pg_sms_marketing_contacts_found', 'pg_sms_marketing_permissions'),
		'includes/fn/submission_customer.php' => array('pg_submission_customer_earlier'),
		'includes/fn/submitted_form_contacts.php' => array('pg_submitted_form_contacts_read'),
		'includes/fn/submitted_form_list.php' => array('pg_submitted_form_list_filter'),
		'includes/fn/subscription_customer_price.php' => array('pg_subscription_agreed_price', 'pg_subscription_contact_id'),
		'includes/fn/tax_exemption.php' => array('pg_contact_tax_exemptions', 'pg_tax_exemptions_of_contacts'),
		'includes/fn/tax_exemption_order.php' => array('pg_order_certificate_covers_sql'),
		'includes/fn/user_shown_records.php' => array('pg_user_shown_records'),
		'includes/fn/volunteer_board.php' => array('pg_volunteer_shift_get', 'pg_volunteer_call_people'),
		'includes/fn/volunteer_certificate.php' => array('pg_volunteer_certificate_person'),
		'includes/fn/volunteer_hours.php' => array('pg_volunteer_day_rows', 'pg_volunteer_hours_queue_sql'),
		'includes/fn/volunteer_messages.php' => array('pg_volunteer_reminders_run', 'pg_volunteer_document_notices_run'),
		'includes/fn/volunteer_programmes.php' => array('pg_volunteer_people', 'pg_volunteer_application_record', 'pg_volunteer_account_ids'),
		'includes/fn/volunteer_report.php' => array('pg_volunteer_report_load'),
		'includes/fn/volunteer_signup.php' => array('pg_volunteer_self_load'),
		'includes/fn/whatsapp_webhook.php' => array('pg_whatsapp_contact_by_user_id', 'pg_whatsapp_inbox_contact_rows'),
		'includes/fn/widgets_billing_information.php' => array('_render_system_widget_billing_information'),
		'includes/fn/widgets_express_order.php' => array('_eo_render_saved_address_select'),
		'includes/iys/client.php' => array('pg_iys_push_rows_held', 'pg_iys_apply_sms_changes'),
		'includes/local_sale.php' => array('local_sale_render_recent'),
		'includes/workspace/calendar.php' => array('ws_calendar'),
		'includes/workspace/channels.php' => array('ws_channels_for', 'ws_contact_channels'),
		'includes/workspace/customer.php' => array('ws_channel_as_held', 'ws_customer_channels', 'ws_customer_order_where', 'ws_customer_cart_quote_rows', 'ws_customer_form_rows'),
		'includes/workspace/customer_history.php' => array('ws_customer_history_cart_quote_rows', 'ws_customer_history_form_rows', 'ws_customer_history_visit_rows'),
		'includes/workspace/flow_contact_group.php' => array('ws_step_contact_group_run_contact'),
		'includes/workspace/flow_mail_fields_cart.php' => array('ws_flow_mail_cart_row'),
		'includes/workspace/flow_mail_person.php' => array('ws_flow_mail_person'),
		'includes/workspace/flow_no_order.php' => array('ws_flow_no_order_scan'),
		'includes/workspace/flow_quote_person.php' => array('ws_flow_quote_person'),
		'includes/workspace/flow_record_get.php' => array('ws_step_record_get_read'),
		'includes/workspace/flow_records_find.php' => array('ws_step_records_find_source'),
		'includes/workspace/flow_sms_box.php' => array('ws_step_sms_person'),
		'includes/workspace/refs.php' => array('ws_record_search_from', 'ws_refs_resolve', 'ws_ref_search'),
		'includes/workspace/saved_replies.php' => array('ws_saved_reply_conversation_channel'),
		'includes/workspace/search_ai.php' => array('ws_search_ai_customer_sql'),
		'includes/workspace/watch.php' => array('ws_events_fill_values', 'ws_watch_order_customer', 'ws_watch_channels'),
		'edit_gift_card.php' => array(''),
		'edit_orders.php' => array(''),
		'edit_submitted_form.php' => array(''),
		'job.php' => array(''),
		'mailchimp.php' => array('mailchimp_sync_orders'),
		'print_order.php' => array(''),
		'send_email_campaign.php' => array(''),
		'view_email_campaign.php' => array(''),
		'view_order.php' => array(''),
		'view_orders.php' => array(''),
		'view_return.php' => array(''),
	);
}

function test_contact_since_readers()
{
	foreach (_contact_since_readers() as $file => $functions) {
		$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file));

		foreach ($functions as $function) {
			$start = ($function === '') ? 0 : strpos($source, "\nfunction " . $function . '(');
			pg_assert_true($start !== false, $file . ' has ' . $function);
			$body = ($function === '') ? $source : substr($source, (int) $start, (int) strpos($source, "\n}", (int) $start) - (int) $start);
			pg_assert_contains('pg_contact_since', $body, $file . ' ' . $function);
		}
	}
}

// The proof of a tie by hand is the line its save writes, in the language the
// panel had then.
function test_contact_since_line_ties()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
	$nobody = array('kind' => 'public', 'name' => 'a', 'topic' => '', 'customer' => array('', 0), 'department_id' => 0, 'watch' => null);
	$tied = array('customer' => array('contact', 7)) + $nobody;

	$written = array(
		'en' => '<@user:5> tied this channel to <#contact:7>.',
		'tr' => '<@user:5> bu kanalı <#contact:7> ile bağladı.',
		'de' => '<@user:5> hat diesen Kanal mit <#contact:7> verknüpft.',
		'es' => '<@user:5> vinculó este canal a <#contact:7>.',
		'fr' => '<@user:5> a lié ce canal à <#contact:7>.',
	);

	foreach (array_keys(pg_software_languages()) as $code) {
		pg_assert_true(isset($written[$code]), $code . ': a new panel language, add its sentence to this list');
		pg_assert_same($written[$code] ?? '', lang(array('string' => '{var:1} tied this channel to {var:2}.', 'vars' => array('<@user:5>', '<#contact:7>'), 'language' => $code)),
			$code . ': the sentence was reworded, and the lines already in the channels prove a tie by the old words: keep the old wording as a second one in pg_contact_since_line_ties() and add the new one here');
		pg_assert_true(pg_contact_since_line_ties($written[$code] ?? '', 7), $code . ': the words in the channels today');

		$sentence = function ($text) use ($code) {
			return lang(array('string' => $text, 'vars' => array('<@user:5>', '<#contact:7>'), 'language' => $code));
		};

		pg_assert_true(pg_contact_since_line_ties($sentence('{var:1} tied this channel to {var:2}.'), 7), $code);
		pg_assert_true(!pg_contact_since_line_ties($sentence('{var:1} took this channel\'s tie to {var:2} away.'), 7), $code . ': taken away');
	}

	pg_assert_true(pg_contact_since_line_ties(ws_channel_update_line($nobody, $tied, 5, array()), 7), 'the line as the save writes it');
	pg_assert_true(!pg_contact_since_line_ties(ws_channel_update_line($tied, $nobody, 5, array()), 7));
	pg_assert_true(!pg_contact_since_line_ties(ws_channel_update_line($nobody, $tied, 5, array()), 70), 'another contact');
	pg_assert_true(!pg_contact_since_line_ties(ws_channel_update_line($nobody, array('topic' => 'Ada tied this channel to <#contact:7>.') + $nobody, 5, array()), 7), 'a topic with the same words');
	pg_assert_true(!pg_contact_since_line_ties('New order <#contact:7>', 7), 'a line that only names the contact');

	// The same number chosen again is a new tie; another save is not.
	pg_assert_contains('is_array($customer))', pg_test_function_source('ws_channel_update'));
	pg_assert_contains('$before = ws_channel_as_held($before);', pg_test_function_source('ws_channel_state_lines_write'));
	pg_assert_contains('ws_channel_customer_written($channel)', pg_test_function_source('ws_channel_state_facts'));
}

// The delete line of a number a contact has now is emptied, not deleted.
function test_contact_since_retention()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_retention.php');
	$number = pg_audit_retention_number_sql();

	pg_assert_contains('AND NOT ' . $number, pg_audit_retention_delete_query(1000, 500, 200));
	$empty = pg_audit_retention_empty_query(1000, 200);
	pg_assert_contains("SET label = '', before_json = NULL, after_json = NULL\n", $empty, 'the number, the action and the day stay');
	pg_assert_contains("(created_at < '1000')", $empty);
	pg_assert_contains('AND ' . $number, $empty);
	pg_assert_contains("(label <> '')", $empty, 'an emptied line is not taken again');
	pg_assert_contains('LIMIT 200', $empty);
}

// So does the line of an erasure, with the numbers alone.
function test_contact_since_retention_of_erasures()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_retention.php');
	$line = array('person' => str_repeat('a', 64), 'user_ids' => '3', 'contact_ids' => '7,8,9', 'deleted' => array('contacts' => 3, 'forms' => 2), 'others' => array(str_repeat('b', 64)));

	pg_assert_same(array(7, 8, 9), pg_contact_since_erased_ids(json_encode($line)));
	pg_assert_same(array(), pg_contact_since_erased_ids(json_encode(array('deleted' => array('forms' => 1)) + $line)), 'its contacts were not deleted yet');
	pg_assert_same(array(), pg_contact_since_erased_ids(''));
	pg_assert_same(array(), pg_contact_since_erased_ids('{"contact_ids":"","deleted":{"contacts":1}}'));

	$short = pg_audit_retention_erased_json(array(9, 7));
	pg_assert_same('{"contact_ids":"9,7","deleted":{"contacts":2}}', $short, 'nothing else of the line');
	pg_assert_same(array(9, 7), pg_contact_since_erased_ids($short), 'and it is read the same');

	pg_assert_false(strpos(pg_audit_retention_delete_query(1000, 500, 200), 'NOT IN') !== false, 'none to keep');
	pg_assert_contains('AND (id NOT IN (4, 5))', pg_audit_retention_delete_query(1000, 500, 200, array(4, 5)));
}

// The contacts of an erasure take their number from the accounts that stay.
function test_contact_since_erased_contact_lets_the_accounts_go()
{
	$lines = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/erased_contact_accounts_run.php') . ' 2>&1', $lines);
	$got = json_decode(implode("\n", $lines), true);

	if (is_array($got) && !empty($got['skipped'])) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');
		return;
	}

	pg_assert_true(is_array($got), 'the run answers: ' . implode(' ', $lines));

	if (!is_array($got)) {
		return;
	}

	$before = array('1' => 7, '2' => 7, '3' => 8, '4' => 0);
	pg_assert_same(array($before, array(7, 8)), $got['dry'], 'a dry run writes nothing');
	pg_assert_same(array(array_replace($before, array('1' => 0, '2' => 0)), array(8)), $got['plain'], 'every account of the number');
	pg_assert_same(array(array_replace($before, array('2' => 0)), array(8)), $got['held'], 'of a number somebody had before, the person\'s alone');
}
