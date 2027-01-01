<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for erasing a person (includes/fn/privacy.php): which tables lose
 * the person's rows and which keep them with the personal columns replaced,
 * how the rows are found, the SET list, the token an address becomes and the
 * audit line.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/email_sql.php');

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_accounts.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_erase_state.php');

// escape() asks the connection class; without a database it falls back to
// addslashes() once the class exists.
function privacy_erase_test_db_stub()
{
	if (!class_exists('db')) {
		class db
		{
			public static $con;
		}
	}
}

// A scope with something in every list, as pg_privacy_erase_scope() builds it.
function privacy_erase_test_scope()
{
	return array(
		'user_ids'         => array(7),
		'contact_ids'      => array(12),
		'emails'           => array('ali@example.com'),
		'plain_emails'     => array('ali@example.com'),
		'actors'           => array('https://mastodon.example/users/ali'),
		'remote_comment_ids' => array(43),
		'ap_follower_ids'  => array(44),
		'ap_reaction_ids'  => array(45),
		'tokens'           => array(str_repeat('a', 64)),
		'phones'           => array('905321234567'),
		'order_ids'        => array(30, 31),
		'form_ids'         => array(40, 41),
		'gone_form_ids'    => array(40),
		'kept_form_ids'    => array(41),
		'shared_row_ids'   => array(42),
		'linked_row_ids'   => array(42),
		'account_ids'      => array(50),
		'conversation_ids' => array(60),
		'mail_conversation_ids' => array(61),
		'file_ids'         => array(70),
		'return_ids'       => array(80),
		'audit_ids'        => array(90),
		'cell_ids'         => array(95),
		'revision_form_ids' => array(40, 96),
		'wtable_row_ids'   => array(97),
		'wtable_bin_ids'   => array(98),
		'wtable_added_ids' => array(106),
		'wtable_bin_added_ids' => array(107),
		'application_entry_ids' => array(99),
		'request_ids'      => array(100),
		'feedback_hashes'  => array(str_repeat('b', 40)),
		'volunteer_ids'    => array(102),
		'ad_conversion_ids' => array(101),
		'prototype_link_ids' => array(103),
		'document_mail_ids' => array(104),
		'erp_audit_ids'    => array(105),
		'site_log_ids'     => array(106),
		'product_audit_ids' => array(107),
		'import_report_ids' => array(108),
		'import_item_ids'  => array(111),
		'import_file_ids'  => array(112),
		'key_code_note_ids' => array(113),
		'reconciliation_letter_ids' => array(114),
		'vat_check_ids'    => array(115),
		'vat_note_ids'     => array(116),
		'line_watcher_ids' => array(117),
		'webhook_event_ids' => array(109),
		'ws_item_ids' => array(118),
		'ws_job_ids' => array(119),
		'ws_change_ids' => array(110),
		'ws_channel_ids'   => array(110),
		'ws_guest_ids'     => array(111),
		'ws_room_guest_ids' => array(112),
		'ws_line_ids'      => array(113),
		'public_addresses' => array(),
		'bank_ledger_ids'  => array(109),
		'bank_cash_ids'    => array(110),
		'flow_event_ids'   => array(108),
		'flow_said_run_ids'   => array(109),
		'flow_said_start_ids' => array(110),
		'flow_said_event_ids' => array(111),
		'flow_start_ids'   => array(109),
		'flow_open_ids'    => array(110),
		'flow_run_ids'     => array(110, 111),
		'customer_keys'    => array('e0123456789abcdef0123', 'c7'),
		'bounce_keys'      => array('ali@example.com'),
		'booking_ids'      => array(9),
		'other_booking_ids' => array(14),
		'booking_sms_ids'  => array(13),
		'mail_ids'         => array(14),
	);
}

// The field list is what an erasure promises the person and the operator: a
// table or a column added to it or taken from it changes what is kept, so it
// is pinned here and changed together with this test.
function test_privacy_erase_tables_are_pinned()
{
	$actions = array();
	$fields = array();

	foreach (pg_privacy_erase_tables() as $table => $spec) {
		$actions[$table] = $spec['action'];

		if ($spec['fields']) {
			$fields[$table] = $spec['fields'];
		}
	}

	pg_assert_same(
		array(
			'ship_tos' => 'anonymise', 'order_documents' => 'anonymise',
			'order_returns' => 'anonymise', 'order_refund_attempts' => 'anonymise', 'order_refunds' => 'anonymise', 'shipment_labels' => 'anonymise', 'ad_conversion_events' => 'delete', 'gift_cards' => 'anonymise', 'order_item_gift_cards' => 'anonymise', 'store_credit' => 'anonymise', 'subscriptions' => 'anonymise', 'site_log' => 'anonymise', 'product_audit' => 'anonymise', 'public_addresses' => 'delete', 'import_reports' => 'anonymise', 'import_items' => 'anonymise', 'import_files' => 'delete', 'waiting_imports' => 'delete', 'key_code_notes' => 'anonymise', 'erp_reconciliation_log' => 'anonymise', 'order_vat_ids' => 'anonymise', 'subscription_vat_checks' => 'anonymise', 'invoice_vat_notes' => 'anonymise', 'order_line_watchers' => 'anonymise', 'webhook_queue' => 'anonymise', 'ws_events_in' => 'delete', 'ws_scheduled_queue' => 'delete', 'ws_flow_runs_open' => 'anonymise', 'ws_events_in_said' => 'anonymise', 'ws_scheduled_queue_said' => 'anonymise', 'ws_flow_runs_said' => 'anonymise', 'ws_assist_items' => 'anonymise', 'ws_assist_jobs' => 'anonymise', 'ws_ai_changes' => 'anonymise', 'erp_audit_log' => 'anonymise', 'erp_bank_ledger' => 'anonymise', 'erp_bank_cash' => 'anonymise', 'erp_accounts' => 'anonymise',
			'erp_invoices' => 'anonymise', 'erp_quotes' => 'anonymise', 'erp_invoice_recurrences' => 'anonymise', 'erp_waybills' => 'anonymise', 'erp_cash_transactions' => 'anonymise', 'erp_cheques' => 'anonymise', 'erp_document_mails' => 'anonymise',
			'order_item_proofs' => 'anonymise',
			'order_withdrawals' => 'anonymise',
			'comments' => 'anonymise', 'prototype_comments' => 'anonymise', 'prototype_verdicts' => 'anonymise', 'prototype_link_approvers' => 'anonymise', 'remote_comments' => 'delete', 'ap_followers' => 'delete', 'ap_reactions' => 'delete', 'consent_log' => 'anonymise', 'ws_approval_guests' => 'anonymise', 'ws_events' => 'anonymise', 'ws_mail_conversations' => 'delete', 'ws_own_lines' => 'anonymise', 'ws_guest_sessions' => 'delete', 'ws_channels' => 'anonymise', 'ws_guests' => 'anonymise', 'ws_personal_plans' => 'anonymise', 'cart_quotes' => 'anonymise', 'privacy_requests' => 'anonymise',
			'audit_log' => 'anonymise', 'ws_flow_runs' => 'anonymise', 'ws_wtable_added' => 'delete', 'ws_wtable_bin_added' => 'delete', 'record_revisions' => 'delete', 'record_imports' => 'delete', 'list_imports' => 'delete', 'files' => 'delete', 'form_data_cells' => 'anonymise',
			'form_data' => 'delete', 'form_signatures' => 'delete', 'form_old_address' => 'delete', 'form_old_file' => 'delete', 'seo_record' => 'delete',
			'application_reviews' => 'delete', 'application_entries' => 'delete', 'application_reviewers' => 'anonymise',
			'kept_forms' => 'anonymise', 'shared_rows' => 'anonymise', 'forms' => 'delete',
			'watchers' => 'delete', 'wishlist_items' => 'delete', 'comment_likes' => 'delete', 'record_likes' => 'delete', 'ws_wtable_site_people' => 'delete', 'ws_profiles' => 'delete', 'ws_time_rates' => 'delete', 'ws_standing_leaves' => 'delete', 'ws_notes' => 'delete', 'ws_own_talks' => 'delete', 'ws_wtables' => 'delete', 'membership_activations' => 'delete', 'stock_notify' => 'delete', 'customer_rhythm' => 'delete', 'bookings' => 'anonymise', 'other_bookings' => 'anonymise',
			'feedback_responses' => 'anonymise',
			'ws_channel_memory' => 'delete',
			'volunteer_signups' => 'delete', 'volunteer_documents' => 'delete', 'volunteers' => 'delete',
			'feedback_responses' => 'anonymise', 'waiting_tickets' => 'anonymise',
			'course_progress' => 'delete',
			'email_confirmations' => 'delete',
			'lead_visits' => 'delete', 'contact_journey' => 'delete', 'contact_scores' => 'delete', 'lead_browsers' => 'delete',
			'email_recipients' => 'delete', 'mail_outbox' => 'delete', 'mail_failed_bells' => 'delete', 'mail_bounces' => 'delete', 'sms_outbox' => 'delete', 'whatsapp_outbox' => 'delete', 'whatsapp_inbox' => 'delete',
			'chat_messages' => 'delete', 'chat_conversations' => 'delete', 'address_book' => 'delete',
			'push_subscriptions' => 'delete', 'site_push_subscription' => 'delete', 'user_passkeys' => 'delete', 'user_identities' => 'delete',
			'user_mfa_recovery' => 'delete', 'user_mfa' => 'delete', 'auth_tokens' => 'delete',
			'contact_tax_exemptions' => 'delete', 'opt_in' => 'delete', 'contacts_contact_groups_xref' => 'delete', 'ws_wtable_cells' => 'anonymise', 'ws_wtable_bin_cells' => 'anonymise', 'orders' => 'anonymise', 'contacts' => 'delete',
			'user' => 'delete',
		),
		$actions,
		'tables, actions and order'
	);

	$expected = array(
			'orders' => array(
				'billing_salutation' => '', 'billing_first_name' => '{name}', 'billing_last_name' => '',
				'billing_company' => '', 'billing_address_1' => '', 'billing_address_2' => '',
				'billing_city' => '', 'billing_state' => '', 'billing_zip_code' => '',
				'billing_phone_number' => '', 'billing_fax_number' => '', 'billing_email_address' => '{token}',
				'tax_number' => '', 'tax_office' => '',
				'cardholder' => '', 'card_number' => '', 'expiration_month' => '', 'expiration_year' => '',
				'cancellation_reason' => '', 'po_number' => '',
				'card_verification_number' => '', 'custom_field_1' => '', 'custom_field_2' => '',
				'http_referer' => '', 'ip_address' => 0, 'legal_acceptance' => null, 'notes' => null, 'staff_note' => null, 'key_code' => '', 'user_id' => 0, 'contact_id' => 0,
			),
			'ship_tos' => array(
				'ship_to_name' => '', 'salutation' => '', 'first_name' => '{name}', 'last_name' => '',
				'company' => '', 'address_1' => '', 'address_2' => '', 'district' => '', 'city' => '', 'state' => '',
				'zip_code' => '', 'phone_number' => '',
			),
			'order_documents' => array('ip' => '', 'user_agent' => ''),
			'order_returns' => array('customer_note' => '', 'decision_note' => '', 'requested_by' => 0),
			'order_refund_attempts' => array('message' => ''),
			'order_refunds' => array('notes' => ''),
			'order_vat_ids' => array('vat_id' => '*erased*', 'vat_request_id' => ''),
			'subscription_vat_checks' => array('detail' => '*erased*'),
			'invoice_vat_notes' => array('notes' => ''),
			'order_line_watchers' => array('add_watcher' => ''),
			'shipment_labels' => array('label_file' => ''),
			'order_item_proofs' => array('note' => '', 'answer_name' => '', 'answer_note' => ''),
			'order_withdrawals' => array('name' => '{name}', 'email' => '{token}', 'note' => '', 'staff_note' => '', 'user_id' => 0),
			'gift_cards' => array('from_name' => '', 'message' => '', 'recipient_email_address' => ''),
			'order_item_gift_cards' => array('from_name' => '', 'message' => '', 'recipient_email_address' => ''),
			'store_credit' => array('user_id' => 0),
			'subscriptions' => array('card_ref' => '', 'card_last4' => '', 'user_id' => 0, 'address_book_id' => null, 'line_answers' => null),
			'site_log' => array('log_description' => '{name}'),
			'product_audit' => array('label' => '{name}'),
			'import_reports' => array('report' => ''),
			'import_items' => array('source_key' => ''),
			'key_code_notes' => array('notes' => ''),
			'erp_reconciliation_log' => array('sent_to' => '{token}'),
			'webhook_queue' => array('payload' => '{name}'),
			'ws_assist_items' => array('title' => '{name}', 'question' => '', 'answer' => '', 'note' => ''),
			'ws_assist_jobs' => array('log' => '{name}'),
			'ws_ai_changes' => array('fields' => '', 'snapshot' => '', 'reason' => '', 'error' => ''),
			'erp_audit_log' => array('label' => '{name}'),
			'erp_bank_ledger' => array('description' => 'Bank statement line'),
			'erp_bank_cash' => array('description' => 'Bank statement line'),
			'erp_accounts' => array(
				'title' => '{name}', 'tax_number' => '', 'tax_office' => '', 'email' => '{token}',
				'invoice_email' => '', 'phone' => '', 'address' => '', 'district' => '', 'city' => '',
				'state' => '', 'postcode' => '', 'einvoice_alias' => '', 'einvoice_aliases' => '',
				'notes' => '', 'contact_id' => 0,
			),
			'erp_invoices' => array(
				'account_title' => '{name}', 'account_tax_number' => '', 'account_tax_office' => '',
				'account_address' => '', 'account_district' => '', 'account_city' => '', 'account_state' => '',
				'account_postcode' => '', 'account_email' => '{token}',
			),
			'erp_quotes' => array('form_data' => ''),
			'erp_invoice_recurrences' => array('status' => 'stopped', 'form_data' => '', 'last_error' => ''),
			'erp_waybills' => array(
				'ship_to_title' => '{name}', 'ship_to_address' => '', 'ship_to_district' => '',
				'ship_to_city' => '', 'ship_to_state' => '',
				'account_title' => '{name}', 'account_tax_number' => '', 'account_tax_office' => '',
				'account_address' => '', 'account_district' => '', 'account_city' => '', 'account_state' => '',
				'account_postcode' => '',
			),
			'erp_cash_transactions' => array('account_title' => '{name}', 'account_tax_number' => ''),
			'erp_cheques' => array('account_title' => '{name}', 'account_tax_number' => ''),
			'erp_document_mails' => array('to_address' => '{token}', 'message' => ''),
			'comments' => array('name' => '', 'created_user_id' => 0),
			'prototype_comments' => array('author_name' => '{name}', 'user_id' => 0),
			'prototype_verdicts' => array('author_name' => '{name}', 'note' => ''),
			'prototype_link_approvers' => array('approver_name' => '', 'approver_email' => ''),
			'consent_log' => array('user_id' => 0, 'contact_id' => 0, 'ip' => '', 'user_agent' => ''),
			'ws_approval_guests' => array('name' => '', 'email' => '{token}', 'note' => '', 'decided_ip' => '', 'decided_agent' => ''),
			'ws_events' => array('contact_id' => 0),
			'ws_own_lines' => array('body' => '{name}'),
			'ws_channels' => array('name' => '{name}', 'contact_id' => 0),
			'ws_guests' => array('name' => '{name}'),
			'ws_personal_plans' => array('contact_id' => 0),
			'cart_quotes' => array('contact_id' => 0),
			'privacy_requests' => array('name' => '{name}', 'email' => '{token}', 'message' => '', 'answer' => '', 'contact_id' => 0, 'user_id' => 0),
			'audit_log' => array('label' => ''),
			'ws_flow_runs_open' => array('status' => 'cancelled'),
			'ws_events_in_said' => array('payload' => '{name}'),
			'ws_scheduled_queue_said' => array('context' => '{name}'),
			'ws_flow_runs_said' => array('context' => '{name}'),
			'ws_flow_runs' => array('subject_type' => '', 'subject_id' => 0, 'context' => ''),
			'form_data_cells' => array('data' => ''),
			'kept_forms' => array('user_id' => 0, 'contact_id' => 0, 'ip_address' => 0, 'tracking_code' => '', 'affiliate_code' => '', 'http_referer' => '', 'quiz_score' => 0, 'gives_waiting' => null, 'address_name' => ''),
			'shared_rows' => array('user_id' => 0, 'contact_id' => 0, 'last_modified_user_id' => 0, 'ip_address' => 0, 'tracking_code' => '', 'affiliate_code' => '', 'http_referer' => '', 'gives_waiting' => null),
			'ws_wtable_cells' => array('cells' => ''),
			'ws_wtable_bin_cells' => array('cells' => ''),
			'bookings' => array('name' => '{name}', 'email' => '{token}', 'phone' => '', 'notes' => '', 'manage_token' => '', 'user_id' => 0),
			'other_bookings' => array('user_id' => 0),
			'application_reviewers' => array('name' => '', 'email' => '{token}'),
			'feedback_responses' => array('contact_id' => 0, 'person_hash' => '', 'recipient' => '', 'comment' => null, 'answers' => null, 'token_hash' => null),
			'waiting_tickets' => array('name' => '', 'phone' => '', 'email' => '', 'contact_id' => 0, 'priority' => '', 'token_hash' => ''),
	);

	ksort($expected);
	ksort($fields);
	pg_assert_same($expected, $fields, 'replaced columns');
}

// How each table's rows are found; a find column changed is a different set
// of rows deleted or rewritten.
function test_privacy_erase_find_columns_are_pinned()
{
	$find = array();

	foreach (pg_privacy_erase_tables() as $table => $spec) {
		$find[$table] = $spec['find'];
	}

	$user = array('user_id' => 'user_ids');

	$expected = array(
			'orders' => array('id' => 'order_ids'),
			'ship_tos' => array('order_id' => 'order_ids'),
			'order_documents' => array('order_id' => 'order_ids'),
			'order_returns' => array('order_id' => 'order_ids'),
			'order_refund_attempts' => array('order_id' => 'order_ids'),
			'order_refunds' => array('order_id' => 'order_ids'),
			'order_vat_ids' => array('id' => 'order_ids'),
			'subscription_vat_checks' => array('id' => 'vat_check_ids'),
			'invoice_vat_notes' => array('id' => 'vat_note_ids'),
			'order_line_watchers' => array('id' => 'line_watcher_ids'),
			'shipment_labels' => array('order_id' => 'order_ids'),
			'order_item_proofs' => array('order_id' => 'order_ids'),
			'order_withdrawals' => array('order_id' => 'order_ids', 'user_id' => 'user_ids', 'email' => 'emails'),
			'ad_conversion_events' => array('order_id' => 'order_ids', 'id' => 'ad_conversion_ids'),
			'gift_cards' => array('order_id' => 'order_ids', 'recipient_email_address' => 'emails'),
			'order_item_gift_cards' => array('order_id' => 'order_ids', 'recipient_email_address' => 'emails'),
			'store_credit' => array('user_id' => 'user_ids'),
			'subscriptions' => array('user_id' => 'user_ids', 'order_id' => 'order_ids'),
			'site_log' => array('log_id' => 'site_log_ids'),
			'product_audit' => array('id' => 'product_audit_ids'),
			'public_addresses' => array('id' => 'public_addresses'),
			'import_reports' => array('id' => 'import_report_ids'),
			'import_items' => array('id' => 'import_item_ids'),
			'import_files' => array('id' => 'import_file_ids'),
			'waiting_imports' => array('email' => 'plain_emails'),
			'key_code_notes' => array('id' => 'key_code_note_ids'),
			'erp_reconciliation_log' => array('id' => 'reconciliation_letter_ids'),
			'webhook_queue' => array('id' => 'webhook_event_ids'),
			'ws_assist_items' => array('id' => 'ws_item_ids'),
			'ws_assist_jobs' => array('id' => 'ws_job_ids'),
			'ws_ai_changes' => array('id' => 'ws_change_ids'),
			'erp_audit_log' => array('id' => 'erp_audit_ids'),
			'erp_bank_ledger' => array('id' => 'bank_ledger_ids'),
			'erp_bank_cash' => array('id' => 'bank_cash_ids'),
			'erp_accounts' => array('id' => 'account_ids'),
			'erp_invoices' => array('account_id' => 'account_ids'),
			'erp_quotes' => array('account_id' => 'account_ids'),
			'erp_invoice_recurrences' => array('account_id' => 'account_ids'),
			'erp_waybills' => array('account_id' => 'account_ids'),
			'erp_cash_transactions' => array('account_id' => 'account_ids'),
			'erp_cheques' => array('account_id' => 'account_ids'),
			'erp_document_mails' => array('id' => 'document_mail_ids'),
			'comments' => array('created_user_id' => 'user_ids'),
			'prototype_comments' => $user,
			'prototype_verdicts' => array('link_id' => 'prototype_link_ids'),
			'prototype_link_approvers' => array('approver_email' => 'emails'),
			'remote_comments' => array('id' => 'remote_comment_ids'),
			'ap_followers' => array('id' => 'ap_follower_ids'),
			'ap_reactions' => array('id' => 'ap_reaction_ids'),
			'consent_log' => array('person_token' => 'tokens', 'user_id' => 'user_ids', 'contact_id' => 'contact_ids'),
			'ws_approval_guests' => array('email' => 'emails'),
			'ws_events' => array('contact_id' => 'contact_ids'),
			'ws_mail_conversations' => array('id' => 'mail_conversation_ids'),
			'ws_own_lines' => array('id' => 'ws_line_ids'),
			'ws_guest_sessions' => array('guest_id' => 'ws_room_guest_ids'),
			'ws_channels' => array('id' => 'ws_channel_ids'),
			'ws_guests' => array('id' => 'ws_guest_ids'),
			'ws_personal_plans' => array('contact_id' => 'contact_ids'),
			'cart_quotes' => array('contact_id' => 'contact_ids'),
			'privacy_requests' => array('id' => 'request_ids', 'contact_id' => 'contact_ids', 'user_id' => 'user_ids', 'email' => 'emails'),
			'audit_log' => array('id' => 'audit_ids'),
			'ws_events_in' => array('id' => 'flow_event_ids'),
			'ws_scheduled_queue' => array('id' => 'flow_start_ids'),
			'ws_flow_runs_open' => array('id' => 'flow_open_ids'),
			'ws_events_in_said' => array('id' => 'flow_said_event_ids'),
			'ws_scheduled_queue_said' => array('id' => 'flow_said_start_ids'),
			'ws_flow_runs_said' => array('id' => 'flow_said_run_ids'),
			'ws_flow_runs' => array('id' => 'flow_run_ids'),
			'ws_wtable_added' => array('id' => 'wtable_added_ids'),
			'ws_wtable_bin_added' => array('id' => 'wtable_bin_added_ids'),
			'record_revisions' => array('form_id' => 'revision_form_ids'),
			'record_imports' => array('form_id' => 'revision_form_ids'),
			'list_imports' => array('email' => 'emails'),
			'files' => array('id' => 'file_ids'),
			'form_data_cells' => array('id' => 'cell_ids'),
			'form_data' => array('form_id' => 'gone_form_ids', 'order_id' => 'order_ids'),
			'form_signatures' => array('form_id' => 'form_ids'),
			'form_old_address' => array('form_id' => 'form_ids'),
			'form_old_file' => array('form_id' => 'form_ids'),
			'seo_record' => array('submitted_form_id' => 'form_ids'),
			'application_reviews' => array('entry_id' => 'application_entry_ids'),
			'application_entries' => array('form_id' => 'form_ids'),
			'application_reviewers' => array('user_id' => 'user_ids', 'email' => 'emails'),
			'kept_forms' => array('id' => 'kept_form_ids'),
			'shared_rows' => array('id' => 'linked_row_ids'),
			'forms' => array('id' => 'gone_form_ids'),
			'watchers' => array('user_id' => 'user_ids', 'email_address' => 'emails'),
			'wishlist_items' => $user,
			'comment_likes' => $user,
			'record_likes' => $user,
			'ws_wtable_site_people' => $user,
			'ws_profiles' => $user,
			'ws_time_rates' => $user,
			'ws_standing_leaves' => array('user_id' => 'user_ids', 'given_by' => 'user_ids'),
			'ws_notes' => $user,
			'ws_own_talks' => $user,
			'ws_wtables' => $user,
			'membership_activations' => array('contact_id' => 'contact_ids', 'user_id' => 'user_ids', 'email' => 'emails'),
			'stock_notify' => array('user_id' => 'user_ids', 'email_address' => 'emails'),
			'customer_rhythm' => array('customer_key' => 'customer_keys', 'contact_id' => 'contact_ids'),
			'bookings' => array('user_id' => 'user_ids', 'email' => 'emails', 'id' => 'booking_ids'),
			'other_bookings' => array('id' => 'other_booking_ids'),
			'feedback_responses' => array('contact_id' => 'contact_ids', 'person_hash' => 'feedback_hashes'),
			'ws_channel_memory' => $user,
			'volunteer_signups' => array('volunteer_id' => 'volunteer_ids'),
			'volunteer_documents' => array('volunteer_id' => 'volunteer_ids'),
			'volunteers' => array('id' => 'volunteer_ids', 'contact_id' => 'contact_ids'),
			'waiting_tickets' => array('contact_id' => 'contact_ids', 'email' => 'emails', 'phone' => 'phones'),
			'course_progress' => $user,
			'email_confirmations' => array('user_id' => 'user_ids', 'email' => 'emails'),
			'lead_visits' => array('contact_id' => 'contact_ids'),
			'contact_journey' => array('contact_id' => 'contact_ids'),
			'contact_scores' => array('contact_id' => 'contact_ids'),
			'lead_browsers' => array('contact_id' => 'contact_ids'),
			'email_recipients' => array('contact_id' => 'contact_ids', 'email_address' => 'emails'),
			'mail_outbox' => array('recipient' => 'emails', 'id' => 'mail_ids'),
			'mail_bounces' => array('address' => 'bounce_keys'),
			'mail_failed_bells' => array('order_total' => 'emails'),
			'sms_outbox' => array('recipient' => 'phones', 'id' => 'booking_sms_ids'),
			'whatsapp_outbox' => array('recipient' => 'phones', 'contact_id' => 'contact_ids'),
			'whatsapp_inbox' => array('from_number' => 'phones', 'contact_id' => 'contact_ids'),
			'chat_messages' => array('conversation_id' => 'conversation_ids'),
			'chat_conversations' => array('id' => 'conversation_ids'),
			'address_book' => array('user' => 'user_ids'),
			'push_subscriptions' => $user,
			'site_push_subscription' => $user,
			'user_passkeys' => $user,
			'user_identities' => $user,
			'user_mfa_recovery' => $user,
			'user_mfa' => $user,
			'auth_tokens' => $user,
			'contact_tax_exemptions' => array('contact_id' => 'contact_ids'),
			'opt_in' => array('contact_id' => 'contact_ids'),
			'contacts_contact_groups_xref' => array('contact_id' => 'contact_ids'),
			'ws_wtable_cells' => array('id' => 'wtable_row_ids'),
			'ws_wtable_bin_cells' => array('id' => 'wtable_bin_ids'),
			'contacts' => array('id' => 'contact_ids'),
			'user' => $user,
	);

	ksort($expected);
	ksort($find);
	pg_assert_same($expected, $find, 'find columns');
}

// What the runner and the writer rely on: every scope list named exists, an
// anonymised table replaces something and a deleted one nothing, one e-mail
// column at most per table (written one address at a time), and every table
// has a name on the screen.
function test_privacy_erase_tables_are_consistent()
{
	$scope_keys = array_keys(privacy_erase_test_scope());
	$labels = pg_privacy_erase_labels();

	foreach (pg_privacy_erase_tables() as $table => $spec) {
		pg_assert_true(in_array($spec['action'], array('delete', 'anonymise'), true), $table . ' action');
		pg_assert_same(($spec['action'] === 'anonymise'), (bool) $spec['fields'], $table . ' fields match the action');
		pg_assert_true((bool) $spec['find'], $table . ' is found by something');
		pg_assert_same(array(), array_diff(array_values($spec['find']), $scope_keys), $table . ' scope keys');
		pg_assert_true(count(array_keys($spec['fields'], '{token}', true)) <= 1, $table . ' one token column at most');
		pg_assert_true(isset($labels[$table]) && is_string($labels[$table]) && ($labels[$table] !== ''), $table . ' label');
	}

	pg_assert_same(array_keys(pg_privacy_erase_tables()), array_keys($labels), 'a label for each table, in order');

	// The account and the contact go last, so an erasure stopped half-way
	// still finds the person when it is run again; orders just before them,
	// since the person's other records are found through the orders.
	$order = array_keys(pg_privacy_erase_tables());
	pg_assert_same(array('orders', 'contacts', 'user'), array_slice($order, -3), 'orders, contact and account last');
	pg_assert_same(array('orders', 'contacts', 'user', 'privacy_requests'), array_slice(array_keys(pg_privacy_erase_order(pg_privacy_erase_tables())), -4), 'and as they run, before the requests that hold the address');

	foreach (pg_privacy_erase_tables() as $key => $spec) {
		pg_assert_true(!isset($spec['table']) || (is_string($spec['table']) && ($spec['table'] !== $key)), $key . ' table');
	}
}

// A continued erasure has the kept ids and tokens. Whatever else an entry
// finds by is read anew from the contact, the account, the orders or the
// address asked again, so such an entry runs before those go.
function test_privacy_erase_continues_from_what_is_kept()
{
	$scope = privacy_erase_test_scope();
	$scope += array_fill_keys(array_map(function ($entry) {
		return 'number_' . $entry . '_ids';
	}, array_keys(pg_privacy_erase_number_finds(pg_privacy_erase_tables()))), array(14));
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_old_numbers.php');
	$scope = array_fill_keys(array_keys(pg_privacy_old_scope(array())), array(15)) + $scope;
	$scope = array_fill_keys(preg_grep('/^former_\w+_ids$/', pg_privacy_erase_lone_ids()), array(16)) + $scope;
	pg_assert_same(array(16), $scope['former_bookings_ids'] ?? null, 'the trail that led to a former address goes with the erasure');
	$kept = array_merge(array('tokens'), array_keys(pg_privacy_erase_scope_ids($scope)));
	$again = array('emails', 'plain_emails', 'phones', 'customer_keys', 'feedback_hashes', 'bounce_keys', 'public_addresses');
	$anew = array();

	foreach (pg_privacy_erase_tables() as $key => $spec) {
		$other = array_diff(array_values($spec['find']), $kept);
		pg_assert_same(array(), array_values(array_diff($other, $again)), $key . ': finds by something the state does not keep');

		if ($other && ((int) ($spec['last'] ?? 0) >= 3)) {
			$anew[$key] = array_values(array_intersect($spec['find'], pg_privacy_erase_lone_ids()));
		}
	}

	// It runs after the contact and the account: its ids are written down.
	pg_assert_same(array('privacy_requests' => array('request_ids')), $anew);
	pg_assert_contains("\$scope['request_ids'] = pg_privacy_erase_request_ids(\$scope);", pg_test_function_source('pg_privacy_erase'));

	// A number is not asked for again as an address is: the ids it led to
	// are written down.
	$by_number = pg_privacy_erase_number_finds(pg_privacy_erase_tables());

	foreach (pg_privacy_erase_tables() as $key => $spec) {
		pg_assert_same((bool) array_intersect($spec['find'], array('phones', 'feedback_hashes')), isset($by_number[$key]), $key);
	}

	pg_assert_same(array('recipient' => 'phones'), $by_number['sms_outbox']);
	pg_assert_same(array('number_sms_outbox_ids' => array(4)), pg_privacy_erase_scope_ids(array('number_sms_outbox_ids' => array(4))), 'kept with the others');
	pg_assert_contains("\$scope = pg_privacy_erase_number_ids(\$scope) + \$scope;", pg_test_function_source('pg_privacy_erase'));

	foreach (pg_privacy_erase_lone_ids() as $list) {
		pg_assert_true(in_array($list, $kept, true), $list . ' is kept');
	}
}

// Nothing to match is no condition at all, never one that matches every row.
function test_privacy_erase_where_with_an_empty_scope_is_empty()
{
	$empty = array_fill_keys(array_keys(privacy_erase_test_scope()), array());

	foreach (pg_privacy_erase_tables() as $table => $spec) {
		pg_assert_same('', pg_privacy_erase_where($spec['find'], $empty), $table);
	}

	pg_assert_same('', pg_privacy_erase_where(array('user_id' => 'user_ids'), array()), 'no scope at all');
	pg_assert_same('', pg_privacy_erase_where(array(), privacy_erase_test_scope()), 'no find column');
}

function test_privacy_erase_where_joins_the_find_columns()
{
	privacy_erase_test_db_stub();

	$scope = privacy_erase_test_scope();

	pg_assert_same('(`id` IN (30, 31))', pg_privacy_erase_where(array('id' => 'order_ids'), $scope), 'ids');
	pg_assert_same(
		"(`user_id` IN (7) OR `email_address` = 'ali@example.com')",
		pg_test_email_sql_plain(pg_privacy_erase_where(array('user_id' => 'user_ids', 'email_address' => 'emails'), $scope)),
		'id or address'
	);

	$scope['user_ids'] = array();
	pg_assert_same(
		"(`email_address` = 'ali@example.com')",
		pg_test_email_sql_plain(pg_privacy_erase_where(array('user_id' => 'user_ids', 'email_address' => 'emails'), $scope)),
		'an empty list is left out'
	);

	$scope['emails'] = array("o'neil@example.com");
	pg_assert_contains("o\\'neil@example.com", pg_privacy_erase_where(array('email_address' => 'emails'), $scope), 'an address is escaped');
}

// An address becomes its person token; a token stays, so a second run keeps
// it; anything else becomes empty.
function test_privacy_erase_token()
{
	$token = pg_privacy_person_token('ali@example.com', 'k1');

	pg_assert_same($token, pg_privacy_erase_token('Ali@Example.com', 'k1'), 'an address');
	pg_assert_same($token, pg_privacy_erase_token($token, 'k2'), 'a token stays');
	pg_assert_same('', pg_privacy_erase_token('', 'k1'), 'empty');
	pg_assert_same('', pg_privacy_erase_token(null, 'k1'), 'null');
	pg_assert_same('', pg_privacy_erase_token('not an address', 'k1'), 'not an address');
	pg_assert_same('', pg_privacy_erase_token('ali@example.com', ''), 'no key');
}

function test_privacy_erase_set()
{
	privacy_erase_test_db_stub();

	pg_assert_same(
		"`billing_first_name` = 'Deleted customer', `billing_last_name` = '', `billing_email_address` = 'abc', `user_id` = 0",
		pg_privacy_erase_set(array('billing_first_name' => '{name}', 'billing_last_name' => '', 'billing_email_address' => '{token}', 'user_id' => 0), 'Deleted customer', 'abc'),
		'markers, texts and numbers'
	);

	pg_assert_same("`name` = 'Silinmiş m\\'üşteri'", pg_privacy_erase_set(array('name' => '{name}'), "Silinmiş m'üşteri", ''), 'the name is escaped');
	pg_assert_same("`email` = ''", pg_privacy_erase_set(array('email' => '{token}'), 'x', ''), 'no token');
}

// The audit line names the person by token and ids only, and its counts are
// not taken for secrets (auth_tokens, user_passkeys).
function test_privacy_erase_audit_entry()
{
	$tables = array(
		'orders'      => array('action' => 'anonymise', 'rows' => 2),
		'auth_tokens' => array('action' => 'delete', 'rows' => 3),
		'user'        => array('action' => 'delete', 'rows' => 1),
	);

	$entry = pg_privacy_erase_audit_entry(privacy_erase_test_scope(), $tables);

	pg_assert_same(
		array(
			'person'      => str_repeat('a', 64),
			'user_ids'    => '7',
			'contact_ids' => '12',
			'deleted'     => array('auth_tokens' => 3, 'user' => 1),
			'anonymised'  => array('orders' => 2),
		),
		$entry,
		'entry'
	);

	$several = pg_privacy_erase_audit_entry(array('tokens' => array(str_repeat('a', 64), str_repeat('b', 64))) + privacy_erase_test_scope(), $tables);
	pg_assert_same(array(str_repeat('b', 64)), pg_audit_redact($several)['others'] ?? null, 'the tokens of further addresses');

	pg_assert_same($entry, pg_audit_redact($entry), 'nothing masked');
	pg_assert_false(strpos(json_encode($entry), '@') !== false, 'no address');
}

// One audit line for the whole erasure: a line per row would keep in its
// before side what was just erased.
function test_privacy_erase_writes_no_line_per_row()
{
	$source = '';

	foreach (get_defined_functions()['user'] as $function) {
		if ((strpos($function, 'pg_privacy_erase') === 0) || (strpos($function, '_pg_privacy_erase') === 0)) {
			$source .= pg_test_function_source($function);
		}
	}

	pg_assert_contains('function pg_privacy_erase_run(', $source, 'the runner is read');
	pg_assert_false(strpos($source, 'pg_audit_record') !== false, 'no pg_audit_record()');
	pg_assert_false(strpos($source, 'pg_audit_fetch') !== false, 'no pg_audit_fetch()');
	pg_assert_false(strpos($source, 'pg_delete_file_record') !== false, 'files without their audit line');
	pg_assert_same(1, substr_count($source, 'pg_audit('), 'one pg_audit() call');
}

// What is replaced in the trail's lines about the person: the field list's
// columns inside the JSON, by record type.
function test_privacy_erase_audit_fields_are_pinned()
{
	$tables = pg_privacy_erase_tables();

	pg_assert_same(
		array(
			'user'         => array('user_username' => '{name}', 'user_email' => '{token}', 'user_password_hint' => '', 'user_google_id' => ''),
			'order'        => $tables['orders']['fields'] + $tables['order_vat_ids']['fields'] + array('line_answers' => ''),
			'order_return' => $tables['order_returns']['fields'],
			'order_withdrawal' => $tables['order_withdrawals']['fields'],
			'contact'      => pg_privacy_erase_audit_fields()['contact'],
			'person'       => array(),
			'application_entry' => array(),
		),
		pg_privacy_erase_audit_fields(),
		'audit fields'
	);
}

// A line keeps who did what and when, and its other columns; the person's
// columns are replaced, a user's or an export's label is cleared, an order
// keeps its number, and a second run changes nothing.
function test_privacy_erase_audit_row()
{
	$token = pg_privacy_person_token('ali@example.com', 'k1');

	$user = array(
		'entity_type' => 'user',
		'label'       => 'ali',
		'before_json' => '{"user_username":"ali","user_email":"Ali@example.com","user_role":"3","user_password_hint":"***"}',
		'after_json'  => null,
	);

	$changes = pg_privacy_erase_audit_row($user, 'Deleted customer', 'k1');

	pg_assert_same(array('before_json', 'label'), array_keys($changes), 'user: before side and label');
	pg_assert_same(
		array('user_username' => 'Deleted customer', 'user_email' => $token, 'user_role' => '3', 'user_password_hint' => ''),
		json_decode($changes['before_json'], true),
		'user: replaced columns, the role kept'
	);
	pg_assert_same('', $changes['label'], 'user: label cleared');

	$user = array_merge($user, $changes);
	pg_assert_same(array(), pg_privacy_erase_audit_row($user, 'Deleted customer', 'k1'), 'user: second run');

	$order = array(
		'entity_type' => 'order',
		'label'       => '1001',
		'before_json' => '{"status":"complete","billing_first_name":"Ali","billing_email_address":"ali@example.com","card_number":"***","total":"12345"}',
		'after_json'  => '{"status":"exported"}',
	);

	$changes = pg_privacy_erase_audit_row($order, 'Deleted customer', 'k1');

	pg_assert_same(array('before_json'), array_keys($changes), 'order: only the side that names the person, the number kept');
	pg_assert_same(
		array('status' => 'complete', 'billing_first_name' => 'Deleted customer', 'billing_email_address' => $token, 'card_number' => '', 'total' => '12345'),
		json_decode($changes['before_json'], true),
		'order: replaced columns'
	);

	$long = array('truncated' => true, 'length' => 3000, 'sha1' => 'x', 'start' => 'Ali ...');
	$return = array('entity_type' => 'order_return', 'label' => '1001', 'before_json' => null, 'after_json' => json_encode(array('status' => 'requested', 'customer_note' => $long)));
	pg_assert_same(
		array('status' => 'requested', 'customer_note' => ''),
		json_decode(pg_privacy_erase_audit_row($return, 'x', 'k1')['after_json'], true),
		'return: a compacted note is replaced whole'
	);

	$export = array('entity_type' => 'person', 'label' => 'ali@example.com', 'before_json' => null, 'after_json' => '{"format":"json","person":"' . $token . '"}');
	pg_assert_same(array('label' => ''), pg_privacy_erase_audit_row($export, 'x', 'k1'), 'export: label cleared, token kept');

	$contact = array(
		'entity_type' => 'contact',
		'label'       => 'ali@example.com',
		'before_json' => '{"first_name":"Ali","last_name":"Veli","email_address":"ali@example.com","mobile_phone":"555","opt_in":"1","lead_source":"Web"}',
		'after_json'  => '{"opt_in":"0"}',
	);

	$changes = pg_privacy_erase_audit_row($contact, 'Deleted customer', 'k1');

	pg_assert_same(array('before_json', 'label'), array_keys($changes), 'contact: the side that names the person and the label');
	pg_assert_same(
		array('first_name' => 'Deleted customer', 'last_name' => '', 'email_address' => $token, 'mobile_phone' => '', 'opt_in' => '1', 'lead_source' => 'Web'),
		json_decode($changes['before_json'], true),
		'contact: the token in place of the address, opt-in kept'
	);
	pg_assert_same('', $changes['label'], 'contact: label cleared');
	pg_assert_same(array(), pg_privacy_erase_audit_row(array_merge($contact, $changes), 'Deleted customer', 'k1'), 'contact: second run');

	foreach (array('first_name', 'last_name', 'company', 'email_address', 'mobile_phone', 'home_address_1', 'business_address_1', 'tax_number', 'description', 'image') as $column) {
		pg_assert_true(isset(pg_privacy_erase_audit_fields()['contact'][$column]), 'contact: ' . $column . ' is replaced');
	}

	pg_assert_same(array(), pg_privacy_erase_audit_row(array('entity_type' => 'product', 'label' => 'Shoe', 'before_json' => '{"name":"Shoe"}'), 'x', 'k1'), 'another type');
	pg_assert_same(array(), pg_privacy_erase_audit_row(array('entity_type' => 'order', 'label' => '1', 'before_json' => 'not json', 'after_json' => '[]'), 'x', 'k1'), 'nothing to read');
}

// Whose records the scope takes: a counter sale is the buyer's, not the
// cashier's; a submission is the person's by contact or when their account
// sent it from the site for nobody else, and only the address is cleared from
// somebody else's; the shared walk-in account is never the person's; text
// messages go by the person's own numbers.
function test_privacy_erase_scope_takes_only_the_persons_records()
{
	$scope = pg_test_function_source('pg_privacy_erase_scope');

	pg_assert_contains("\$by_user = \"(\" . \$by_user . \" AND (type <> 'local'))\";", pg_test_function_source('pg_privacy_erase_order_ids'), 'orders by account leave counter sales out');
	pg_assert_contains("pg_privacy_export_forms_where(\$scope['user_ids'], pg_privacy_scope_plain_contacts(\$scope), array(), '', \$scope['member_ids'])", $scope, 'submissions by account: the export\'s condition, sent from the site for nobody else');
	pg_assert_false(strpos($scope, "_pg_privacy_export_in('id', _pg_privacy_export_ids(\$named))") !== false, 'no submission taken whole for a field value');
	pg_assert_contains("SELECT id FROM form_data WHERE \" . _pg_privacy_export_in('data', \$scope['emails'])", $scope, 'fields holding the address');
	pg_assert_contains("(id <> '\" . \$walkin . \"')", pg_test_function_source('pg_privacy_person_accounts'), 'walk-in account left out');
	pg_assert_false(strpos($scope, 'FROM address_book') !== false, 'no address book numbers');
	pg_assert_false(strpos($scope, 'FROM ship_tos') !== false, 'no shipment numbers');
}

// The role and self checks also cover accounts holding the person's address
// that are not tied to them.
function test_privacy_erase_checks_accounts_holding_the_address()
{
	$erase = pg_test_function_source('pg_privacy_erase');

	pg_assert_contains("_pg_privacy_export_users(_pg_privacy_export_in('user_email', \$found['person']['emails']))", $erase, 'accounts by address');
	pg_assert_contains("pg_privacy_export_allowed(\$operator['role'] ?? 3, \$operator['id'] ?? 0, \$users)", $erase, 'role check over them');
	pg_assert_contains("isset(\$users[(int) (\$operator['id'] ?? 0)])", $erase, 'self check over them');
}

// A workflow table cell names the person when a person cell holds their
// account, or a record link points at their contact, account or a current
// account in the scope; a cell of a column the table no longer has is read
// as either. Other cells, kinds and ids are not theirs.
function test_privacy_wtable_cell_hits()
{
	$scope = privacy_erase_test_scope();
	$types = array('1' => 'person', '2' => 'link', '3' => 'number', '4' => 'text', '5' => 'link', '6' => 'person');

	pg_assert_same(array('1', '2'), pg_privacy_wtable_cell_hits($types, array(
		'1' => 7,
		'2' => array('kind' => 'contact', 'id' => 12),
		'3' => 7,
		'4' => '7',
		'5' => array('kind' => 'order', 'id' => 30),
		'6' => 8,
	), $scope), 'person and contact link');

	pg_assert_same(array('2', '5'), pg_privacy_wtable_cell_hits($types, array(
		'2' => array('kind' => 'user_account', 'id' => 7),
		'5' => array('kind' => 'erp_account', 'id' => 50),
	), $scope), 'account and current account links');

	pg_assert_same(array(), pg_privacy_wtable_cell_hits($types, array(
		'1' => null,
		'2' => array('kind' => 'contact', 'id' => 13),
		'5' => array('kind' => 'erp_account', 'id' => 51),
		'6' => 'x',
	), $scope), 'nobody else');

	pg_assert_same(array('9', '10'), pg_privacy_wtable_cell_hits($types, array(
		'9'  => 7,
		'10' => array('kind' => 'contact', 'id' => 12),
		'11' => 12,
		'12' => 'text',
	), $scope), 'cells of a deleted column');

	$types['13'] = 'list';
	pg_assert_same(array(), pg_privacy_wtable_cell_hits($types, array('13' => array(7, 12), '14' => array(7), '15' => array('7')), $scope), 'a list, its column there or deleted, names nobody');

	$scope['user_ids'] = array();
	pg_assert_same(array(), pg_privacy_wtable_cell_hits($types, array('1' => 7), $scope), 'no account in the scope');
}

// The erasure empties only the cells that name the person; the row and its
// other cells stay with the table's owner.
function test_privacy_wtable_cells_erased()
{
	pg_assert_same(
		array('3' => 7, '4' => 'note'),
		pg_privacy_wtable_cells_erased(array('1' => 7, '2' => array('kind' => 'contact', 'id' => 12), '3' => 7, '4' => 'note'), array('1', '2')),
		'two cells emptied'
	);
	pg_assert_same(array('3' => 1), pg_privacy_wtable_cells_erased(array('3' => 1), array()), 'nothing to empty');
}

// Rows are narrowed in SQL by the ids as JSON writes an integer value (after
// a colon, before a comma or the closing brace), then read in PHP; no id is
// no condition at all.
function test_privacy_wtable_rows_where()
{
	privacy_erase_test_db_stub();

	$scope = privacy_erase_test_scope();
	$where = pg_privacy_wtable_rows_where($scope);

	foreach (array(7, 12, 50) as $id) {
		pg_assert_contains("`cells` LIKE '%:" . $id . ",%'", $where, 'id ' . $id . ' before a comma');
		pg_assert_contains("`cells` LIKE '%:" . $id . "}%'", $where, 'id ' . $id . ' before the brace');
	}

	pg_assert_true(strpos($where, ':30,') === false, 'an order id is not looked for');
	pg_assert_same('', pg_privacy_wtable_rows_where(array('user_ids' => array(), 'contact_ids' => array(), 'account_ids' => array())), 'no ids');
	pg_assert_same('', pg_privacy_wtable_rows_where(array()), 'no scope');
}

// A Lead or sign-up row has no order: the erase finds it by the person's
// e-mail hashed as the queue writes it into ids, while it still holds it.
// A row of an order, or one whose ids were emptied once sent or given up,
// is not matched by the hash.
function test_privacy_erase_finds_ad_conversion_rows_by_the_hashed_email()
{
	privacy_erase_test_db_stub();

	$ids = json_encode(pg_ad_conversion_visitor_ids(array('_fbp' => 'fb.1.2.3'), ' Ali@Example.com '));
	$where = pg_ad_conversion_person_where(array('ali@example.com', 'veli@example.com'));

	$fragment = '"email_sha256":"' . hash('sha256', 'ali@example.com') . '"';
	pg_assert_true(strpos($ids, $fragment) !== false, 'the pending row holds the hash');
	pg_assert_contains("`ids` LIKE '%" . $fragment . "%'", $where, 'matched on the hash the row holds');
	pg_assert_contains('"email_sha256":"' . hash('sha256', 'veli@example.com') . '"', $where, 'each address');
	pg_assert_contains('(`order_id` = 0)', $where, 'only rows without an order');
	pg_assert_same('', pg_ad_conversion_person_where(array()), 'no address, no condition');
	pg_assert_same('', pg_ad_conversion_person_where(array('not an address')), 'nothing hashable, no condition');

	$scope = pg_test_function_source('pg_privacy_erase_scope');
	pg_assert_contains("\$scope['ad_conversion_ids'] = _pg_privacy_export_ids(db_values(\"SELECT id FROM ad_conversion_events WHERE \" . \$by_email))", $scope, 'the rows go into the scope');
}

// Under a kept section the dry run says in words what is replaced: the
// inventory's categories of its table, never the column names.
function test_privacy_erase_section_words()
{
	$tables = pg_privacy_erase_tables();
	$inventory = pg_privacy_inventory();
	$categories = pg_privacy_inventory_categories();
	$same = function ($text) {
		return $text;
	};

	pg_assert_same('Identity, Contact, Address', pg_privacy_erase_section_words('ship_tos', $tables['ship_tos'], $inventory, $categories, $same), 'shipping addresses');
	pg_assert_same('Identity, Contact, Messages and notes', pg_privacy_erase_section_words('privacy_requests', $tables['privacy_requests'], $inventory, $categories, $same), 'a privacy request');

	// An entry keyed otherwise than its table reads its table's line.
	pg_assert_same(
		pg_privacy_erase_section_words('gift_cards', $tables['gift_cards'], $inventory, $categories, $same),
		pg_privacy_erase_section_words('store_credit', $tables['store_credit'], $inventory, $categories, $same),
		'store credit reads gift_cards'
	);

	pg_assert_same('', pg_privacy_erase_section_words('watchers', $tables['watchers'], $inventory, $categories, $same), 'a deleted section has no line');
	pg_assert_same('', pg_privacy_erase_section_words('not_listed', array('action' => 'anonymise', 'fields' => array('name' => '')), $inventory, $categories, $same), 'a table the inventory lacks has no line');

	$upper = function ($text) {
		return strtoupper($text);
	};

	pg_assert_same('IDENTITY, CONTACT, ADDRESS', pg_privacy_erase_section_words('ship_tos', $tables['ship_tos'], $inventory, $categories, $upper), 'the labels are translated');

	foreach ($tables as $key => $spec) {
		$words = pg_privacy_erase_section_words($key, $spec, $inventory, $categories, $same);

		foreach (array_keys($spec['fields']) as $column) {
			pg_assert_false(in_array($column, explode(', ', $words), true), $key . ' names no column');
		}
	}
}

// One reader of a person's open requests: proven, open, by the erase entry's
// find columns, less the request the caller lets through.
function test_privacy_erase_open_requests_query()
{
	privacy_erase_test_db_stub();
	$scope = privacy_erase_test_scope();
	$sql = pg_privacy_erase_open_requests_query($scope, 9);

	pg_assert_contains('FROM privacy_requests WHERE (' . pg_privacy_erase_where(pg_privacy_erase_tables()['privacy_requests']['find'], $scope) . ')', $sql, 'the erase entry\'s scope');
	pg_assert_contains("(status = 'open') AND (received_at > 0)", $sql, 'open and proven');
	pg_assert_contains("(id <> '9')", $sql, 'the one let through');
	pg_assert_same(false, strpos(pg_privacy_erase_open_requests_query($scope), 'id <>'), 'none let through');
	pg_assert_contains("(kind <> 'erasure')", $sql, 'an erasure request let through is not held by another erasure request');
	pg_assert_same(false, strpos(pg_privacy_erase_open_requests_query($scope), 'kind <>'), 'none let through: an erasure request holds too');

	$empty = array_map(function () { return array(); }, $scope);
	pg_assert_same('', pg_privacy_erase_open_requests_query($empty, 0), 'nothing to match: no statement');
}

// The other open erasure requests of the person, answered with the one let
// through: proven, open, erasure only, less that one.
function test_privacy_erase_sibling_erasures_query()
{
	privacy_erase_test_db_stub();
	$scope = privacy_erase_test_scope();
	$sql = pg_privacy_erase_sibling_erasures_query($scope, 9);

	pg_assert_contains('FROM privacy_requests WHERE (' . pg_privacy_erase_where(pg_privacy_erase_tables()['privacy_requests']['find'], $scope) . ')', $sql, 'the erase entry\'s scope');
	pg_assert_contains("(kind = 'erasure') AND (status = 'open') AND (received_at > 0)", $sql, 'open, proven erasure requests');
	pg_assert_contains("(id <> '9')", $sql, 'less the one let through');
	pg_assert_same('', pg_privacy_erase_sibling_erasures_query($scope, 0), 'none let through: none answered with it');

	$empty = array_map(function () { return array(); }, $scope);
	pg_assert_same('', pg_privacy_erase_sibling_erasures_query($empty, 9), 'nothing to match: no statement');
}

// "Erase and send" erases once and closes every other open erasure request
// of the person as erased with the same answer, read before the erasure.
function test_privacy_request_send_closes_sibling_erasures()
{
	$send = pg_test_function_source('pg_privacy_request_send');

	pg_assert_contains('pg_privacy_erase_sibling_erasures($dry[\'scope\'] ?? pg_privacy_erase_scope($dry[\'found\']), (int) $request[\'id\'])', $send, 'the siblings read from the dry run\'s person');
	pg_assert_true(strpos($send, 'pg_privacy_erase_sibling_erasures(') < strpos($send, '$operator, true,'), 'read before the erasure anonymises them');
	pg_assert_same(1, substr_count($send, '$operator, true,'), 'one erasure');
	pg_assert_contains("foreach (\$siblings as \$sibling)", $send, 'each one closed');
}

// The engine refuses a person with an open request on the dry run and on the
// apply, beside refused and self, with the requests found.
function test_privacy_erase_holds_for_an_open_request()
{
	$erase = pg_test_function_source('pg_privacy_erase');

	pg_assert_contains('function pg_privacy_erase(array $input, array $operator, $apply = false, $let_through = 0', $erase, 'a request let through');
	pg_assert_contains('$result[\'requests\'] = pg_privacy_erase_open_requests($scope, $let_through);', $erase, 'the reader');
	pg_assert_contains("\$result['status'] = 'request';", $erase, 'its own status');
	pg_assert_true(strpos($erase, "'request'") < strpos($erase, 'pg_privacy_erase_run($scope, false)'), 'before the dry run, so before the apply');
	pg_assert_true(strpos($erase, "'self'") < strpos($erase, "'request'"), 'after the role checks');
}

// A request never proven holds nothing back and goes with the person: the
// entry counts and anonymises proven rows only, the erasure then deletes the
// unproven ones.
function test_privacy_erase_deletes_unproven_requests()
{
	$unproven = pg_test_function_source('_pg_privacy_erase_unproven_requests');
	$erase = pg_test_function_source('pg_privacy_erase');

	pg_assert_same('(received_at > 0)', pg_privacy_erase_tables()['privacy_requests']['where'], 'proven rows are the request entry\'s');
	pg_assert_contains("\$where = '(' . \$where . ') AND ' . \$spec['where'];", pg_test_function_source('pg_privacy_erase_run'), 'an entry narrows its rows');
	pg_assert_contains('db("DELETE FROM privacy_requests WHERE (" . $where . ") AND (received_at = 0)");', $unproven, 'unproven rows deleted');
	pg_assert_contains("pg_privacy_erase_where(pg_privacy_erase_tables()['privacy_requests']['find'], \$scope, 'privacy_requests')", $unproven, 'found as the entry finds them');
	pg_assert_contains('$work->steps = pg_privacy_erase_steps($scope, $marks);', $erase, 'a step of the erasure');
	pg_assert_contains('_pg_privacy_erase_unproven_requests($scope);', pg_test_function_source('pg_privacy_erase_steps'), 'on the apply only');
}

// The erase screen shows the open requests and no Erase card.
function test_privacy_erase_screen_shows_open_requests()
{
	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/privacy_erase.php');

	pg_assert_contains("\$privacy_erase_result['status'] === 'request'", $screen, 'the status');
	pg_assert_contains("pg_privacy_request_open_links(\$privacy_erase_result['requests'], time())", $screen, 'the links');
	pg_assert_contains("lang('This person has an open privacy request. Answer or refuse it first, then erase.')", $screen, 'the warning');
}

// The scope reads the orders again for their accounting accounts; it asked
// with a variable only pg_privacy_erase_order_ids() has, so the query ended
// in "AND " and the screen stopped for everyone with an order.
function test_privacy_erase_scope_names_the_orders_by_the_person()
{
	$where = pg_privacy_erase_named_orders_where(array('contact_ids' => array(7), 'emails' => array('dora@example.test'), 'meant' => null));

	pg_assert_contains('contact_id', $where, 'an order of the contact');
	pg_assert_contains('billing_email_address', $where, 'an order billed to the address');
	pg_assert_same('', pg_privacy_erase_named_orders_where(array('contact_ids' => array(), 'emails' => array(), 'meant' => null)), 'an account alone names no order here');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/privacy.php');
	$from = strpos($source, 'function pg_privacy_erase_scope(');
	$body = substr($source, $from, strpos($source, "\n}\n", $from) - $from);

	preg_match_all('/\$(\w+)/', $body, $used);
	preg_match_all('/\$(\w+)\s*=(?!=)|(?:\bas|=>)\s+\$(\w+)\s*(?==>|\))/', $body, $set);
	$known = array_merge($set[1], $set[2], array('found'));

	pg_assert_same(array(), array_values(array_diff(array_unique($used[1]), $known)), 'every variable the scope reads is set in it');
}
