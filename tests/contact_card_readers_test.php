<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that every place that reads a contact by a record's contact number
 * either asks whether the record is of the person who has that number today
 * (includes/fn/contact_number_since.php) or stands in the list below.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

/**
 * The places that do not ask. A place not in it that reads a contact by a
 * record's number asks pg_contact_since_holds(), pg_contact_since_of() or
 * pg_contact_since_sql(); one that asks now is taken out of it.
 *
 * given: the number is the reader's own, was just picked or just stored.
 * fact:  takes no address, number or name from the contact for the record:
 *        that it exists, its country, its membership or its choice, or its
 *        record keeps no day.
 * next:  still to ask.
 *
 * @return array group => file => functions, '' for a file's own code
 */
function _contact_card_readers_listed()
{
	return array(
		'given' => array(
			'add_user.php' => array(''),
			'affiliate_sign_up_form.php' => array(''),
			'edit_user.php' => array(''),
			'includes/api/storefront_cart.php' => array('pg_storefront_with_cart'),
			'includes/fn/auth.php' => array('pg_member_activate_write'),
			'includes/fn/cart_quotes.php' => array('pg_cart_quote_create_check'),
			'includes/fn/chat_requests.php' => array('pg_chat_request_make'),
			'includes/fn/checkout_contact.php' => array('pg_checkout_contact_take'),
			'includes/fn/contact_import.php' => array('pg_contact_import_join_known'),
			'includes/fn/counter_sale.php' => array('pg_counter_sale_phone'),
			'includes/fn/email_address_moved.php' => array('pg_email_move_waiting_mail'),
			'includes/fn/form_gives.php' => array('pg_form_contact_part'),
			'includes/fn/local_order.php' => array('pg_local_order_complete', 'pg_local_order_customer_read'),
			'includes/fn/membership_activation.php' => array('pg_membership_activation_done', 'pg_membership_activation_staff'),
			'includes/fn/order_receipt_notes.php' => array('pg_order_receipt_notes'),
			'includes/fn/person_records.php' => array('pg_person_rows'),
			'includes/fn/widgets_booking.php' => array('pg_booking_widget_visitor'),
			'includes/fn/widgets_express_order.php' => array('_eo_prefill_billing_fields', '_eo_sms_box_shown'),
			'includes/local_sale.php' => array('local_sale_billing_name', 'local_sale_render_customer'),
			'includes/workspace/flow_no_order.php' => array('ws_flow_no_order_start'),
			'includes/workspace/personal_plan_contact.php' => array('ws_personal_plan_contact_save'),
		),
		'fact' => array(
			'includes/api/resources/leads.php' => array('api_lead_hot_page_sql'),
			'includes/api/resources/reports.php' => array('api_customer_rhythm_page_query', 'api_reports_customer_rhythm'),
			'includes/erp/accounts.php' => array('erp_account_link_contact'),
			'includes/erp/api_resources.php' => array('erp_api_accounts_create', 'erp_api_accounts_update'),
			'includes/fn/customer_rhythm_report.php' => array('pg_customer_rhythm_list_from'),
			'includes/fn/feedback_sends.php' => array('pg_feedback_person_disabled'),
			'includes/fn/form_account_mails.php' => array('pg_form_account_gift_missing'),
			'includes/fn/lead_journey_store.php' => array('pg_lead_tie'),
			'includes/fn/lead_tell.php' => array('pg_lead_alert_send'),
			'includes/fn/marketing_refusal.php' => array('pg_marketing_refused_before'),
			'includes/fn/membership_activation.php' => array('pg_membership_activation_follow'),
			'includes/fn/opt_in_confirmation.php' => array('pg_opt_in_confirmation_made'),
			'includes/fn/order_membership_back.php' => array('pg_order_membership_back', 'pg_order_membership_give_again'),
			'includes/fn/payment_return_customer.php' => array('pg_payment_return_customer'),
			'includes/fn/support_forms.php' => array('pg_support_form_request'),
			'includes/fn/whatsapp_forms.php' => array('pg_whatsapp_form_message'),
			'includes/iys/client.php' => array('pg_iys_push_rows'),
			'includes/workspace/ai_campaign_kinds.php' => array('ws_ai_campaign_rows'),
			'includes/workspace/change_erp_account.php' => array('ws_change_ea_save'),
			'includes/workspace/watch.php' => array('ws_starts_there_sql'),
		),
		'next' => array(
			'add_erp_invoice.php' => array(''),
			'edit_gift_card.php' => array(''),
			'edit_orders.php' => array(''),
			'edit_submitted_form.php' => array(''),
			'includes/api/resources/cart_quotes.php' => array('api_cart_quote_select'),
			'includes/api/resources/orders.php' => array('api_order_select'),
			'includes/dashboard/widgets/widget_7.php' => array('pg_dashboard_activity_forms'),
			'includes/dashboard/widgets/widget_8.php' => array('pg_dashboard_recent_orders', 'pg_dashboard_widget_8'),
			'includes/erp/accounts.php' => array('erp_accounts_unlinked_contacts_sql'),
			'includes/erp/books_start.php' => array('erp_order_to_invoice_counts'),
			'includes/erp/notify.php' => array('erp_overdue_notify_candidates'),
			'includes/erp/waybill_addresses.php' => array('erp_waybill_open_orders'),
			'includes/fn/cart_recovery_weak.php' => array('pg_cart_recovery_weak_orders'),
			'includes/fn/ebay.php' => array('pg_ebay_buyer_orders'),
			'includes/fn/erp_account_address.php' => array('pg_erp_account_address', 'pg_erp_account_addresses'),
			'includes/fn/erp_account_list.php' => array('pg_erp_account_list_source'),
			'includes/fn/erp_account_postal.php' => array('pg_erp_postal_rows'),
			'includes/fn/erp_order_invoice_list.php' => array('pg_erp_order_invoice_list_source'),
			'includes/fn/order_export.php' => array('pg_order_export_look', 'pg_order_export_sql'),
			'includes/fn/order_group_left.php' => array('pg_order_group_left_notes', 'pg_order_group_left_take_out'),
			'includes/fn/order_list_figures.php' => array('pg_order_list_figures_sql'),
			'includes/fn/order_page_list.php' => array('pg_order_page_list_from'),
			'includes/fn/order_tax_number.php' => array('pg_order_tax', 'pg_order_tax_fill_range'),
			'includes/fn/parasut.php' => array('_parasut_create_invoice_claimed'),
			'includes/fn/privacy_open_books.php' => array('pg_privacy_orders_to_invoice_sql'),
			'includes/fn/seo.php' => array('pg_submitted_form_author_name'),
			'includes/fn/submitted_form_contacts.php' => array('pg_submitted_form_contacts_read'),
			'includes/fn/submitted_form_list.php' => array('pg_submitted_form_list_filter'),
			'includes/fn/subscription_vat.php' => array('pg_subscription_vat_rows_sql'),
			'includes/fn/volunteer_hours.php' => array('pg_volunteer_day_rows', 'pg_volunteer_hours_queue_sql'),
			'includes/fn/volunteer_report.php' => array('pg_volunteer_report_load'),
			'includes/fn/widgets.php' => array('_render_system_widget_order_view', 'pg_sw_standard_sql'),
			'includes/local_sale.php' => array('local_sale_render_recent'),
			'includes/record_files.php' => array('pg_record_file_page_view_records'),
			'includes/workspace/flow_record_get.php' => array('ws_step_record_get_read'),
			'includes/workspace/flow_records_find.php' => array('ws_step_records_find_source'),
			'includes/workspace/refs.php' => array('ws_record_kinds', 'ws_ref_search', 'ws_refs_resolve'),
			'includes/workspace/schedule.php' => array('ws_event_contact_of'),
			'includes/workspace/search_ai.php' => array('ws_search_ai_customer_sql'),
			'print_order.php' => array(''),
			'shipworks.php' => array(''),
			'view_cart_quotes.php' => array(''),
			'view_order.php' => array(''),
			'view_orders.php' => array(''),
		),
	);
}

/**
 * The function a place of a source is in.
 *
 * @return array its name and body; '' and the whole source outside one
 */
function _contact_card_function_at($source, $at)
{
	$start = strrpos(substr($source, 0, $at), "\nfunction ");
	$end = ($start === false) ? false : strpos($source, "\n}", $start);

	if (($end === false) || ($end < $at) || !preg_match('/\Gfunction &?(\w+)/', $source, $name, 0, $start + 1)) {
		return array('', $source);
	}

	return array($name[1], substr($source, $start, $end - $start));
}

/**
 * The places of one source that read a contact by a record's number: a join
 * on the record's contact_id, or a read by an id taken from a row.
 *
 * @return array function ('' outside one) => whether it asks
 */
function _contact_card_readers_in($source)
{
	$source = (string) preg_replace('~^\s*(//|/?\*).*$~m', '', str_replace("\r\n", "\n", $source));
	$found = array();
	preg_match_all('~\b(FROM|JOIN)\s+contacts\b(?:\s+(?:AS\s+)?(?!(?:ON|WHERE|LEFT|INNER|SET)\b)([a-z_]+)\b)?~', $source, $reads, PREG_OFFSET_CAPTURE | PREG_SET_ORDER);

	foreach ($reads as $read) {
		$at = $read[0][1];
		$alias = isset($read[2]) ? $read[2][0] : 'contacts';
		$after = substr($source, $at + strlen($read[0][0]), 260);
		list($function, $body) = _contact_card_function_at($source, $at);

		if ($read[1][0] === 'JOIN') {
			$on = preg_split('~\b(?:LEFT|INNER|WHERE|ORDER|GROUP)\b~', $after)[0];
			$reads_record = preg_match('~\bcontact_id\b~', $on) && !preg_match('~(?:xref|opt_in)\.contact_id~', $on);
		} else {
			$where = preg_split('~\b(?:ORDER|LIMIT|GROUP)\b|;~', $after)[0];
			$reads_record = (preg_match('~\bid\s*(?:=|IN)\W.{0,60}contact_id|contact_id\s*=\s*' . $alias . '\.id~s', $where)
				&& (stripos($where, 'user_contact') === false)
				&& preg_match('~\[\'contact_id\'\]|->contact_id|\bcontact_id\b[^\n;"]{0,200}\bFROM (?!contacts)~', $body));
		}

		if ($reads_record) {
			$found[$function] = (strpos($body, 'pg_contact_since_') !== false) || (strpos($body, 'pg_submission_customer_earlier(') !== false);
		}
	}

	return $found;
}

function test_contact_card_readers_are_found()
{
	$asks = "\nfunction pg_b()\n{\n\t\$id = pg_contact_since_of('orders', 1, \$row['contact_id']);\n\treturn db_item(\"SELECT * FROM contacts WHERE id = '\" . \$contact_id . \"'\");\n}\n";

	pg_assert_same(array('pg_a' => false), _contact_card_readers_in("\nfunction pg_a()\n{\n\treturn db_items(\"SELECT c.email_address FROM orders LEFT JOIN contacts AS c ON c.id = orders.contact_id WHERE orders.id = 1\");\n}\n"), 'a join');
	pg_assert_same(array('pg_a' => false), _contact_card_readers_in("\nfunction pg_a()\n{\n\treturn db_item(\"SELECT * FROM contacts WHERE id = '\" . (int) \$order['contact_id'] . \"'\");\n}\n"), 'by the id of a row');
	pg_assert_same(array('pg_b' => true), _contact_card_readers_in($asks), 'one that asks');
	pg_assert_same(array('' => false), _contact_card_readers_in("\$row = db_item(\"SELECT * FROM forms LEFT JOIN contacts ON forms.contact_id = contacts.id\");"), 'outside a function');
	pg_assert_same(array(), _contact_card_readers_in("\nfunction pg_a()\n{\n\treturn db_items(\"SELECT id FROM user LEFT JOIN contacts ON contacts.id = user.user_contact\");\n}\n"), 'an account\'s own contact');
}

function test_contact_card_readers_ask_or_are_listed()
{
	$listed = array();
	$unlisted = array();
	$root = str_replace('\\', '/', PG_FUNCTIONS_DIR);
	$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));

	foreach (_contact_card_readers_listed() as $group) {
		foreach ($group as $file => $functions) {
			foreach ($functions as $function) {
				$listed[$file . ' ' . $function] = true;
			}
		}
	}

	$asks = 0;

	foreach ($files as $path) {
		$file = substr(str_replace('\\', '/', (string) $path), strlen($root) + 1);

		if ((substr($file, -4) !== '.php') || preg_match('~^(?:data|languages)/|(?:^|/)(?:vendor|languages)/~', $file)) {
			continue;
		}

		$source = (string) file_get_contents((string) $path);

		if (strpos($source, 'contacts') === false) {
			continue;
		}

		foreach (_contact_card_readers_in($source) as $function => $asked) {
			$place = $file . ' ' . $function;
			$asks += $asked ? 1 : 0;

			if (!$asked && !isset($listed[$place])) {
				$unlisted[] = $place;
			} elseif (!$asked) {
				unset($listed[$place]);
			}
		}
	}

	pg_assert_true($asks > 20, 'the readers that ask are found');
	pg_assert_same(array(), $unlisted, 'reads a contact by a record\'s number without asking whose record it is');
	pg_assert_same(array(), array_keys($listed), 'asks now, or is gone: out of the list');
}
