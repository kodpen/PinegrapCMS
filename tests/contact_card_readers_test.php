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
 * pg_contact_since_sql(); one that asks now is taken out of it. A join on an
 * ERP account asks when the contact's card has to name the account too.
 *
 * given: the number is the reader's own, was just picked or just stored, or
 *        comes from a function that asked.
 * fact:  takes no address, number or name from the contact for the record:
 *        that it exists, its country, its membership or its choice, or its
 *        record keeps no day.
 * listed: does not ask.
 *
 * @return array group => file => functions, '' for a file's own code
 */
function _contact_card_readers_listed()
{
	return array(
		'given' => array(
			'add_cart_quote.php' => array(''),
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
			'includes/fn/customer_rhythm_tell.php' => array('pg_customer_rhythm_tell'),
			'includes/fn/email_address_moved.php' => array('pg_email_move_waiting_mail'),
			'includes/fn/form_finish.php' => array('pg_form_finish_pay'),
			'includes/fn/form_gives.php' => array('pg_form_contact_part'),
			'includes/fn/local_order.php' => array('pg_local_order_complete', 'pg_local_order_customer', 'pg_local_order_customer_read'),
			'includes/fn/membership_activation.php' => array('pg_membership_activation_confirm', 'pg_membership_activation_done', 'pg_membership_activation_staff'),
			'includes/fn/order_placing.php' => array('pg_order_placing_contact'),
			'includes/fn/person_records.php' => array('pg_person_rows'),
			'includes/fn/tax_exemption.php' => array('pg_checkout_exempt_open'),
			'includes/fn/widgets_booking.php' => array('pg_booking_widget_visitor'),
			'includes/fn/widgets_express_order.php' => array('_eo_prefill_billing_fields', '_eo_sms_box_shown'),
			'includes/local_sale.php' => array('local_sale_account_stands', 'local_sale_billing_name', 'local_sale_render_customer'),
			'includes/workspace/ai_agenda_kinds.php' => array('ws_ai_agenda_form_customer'),
			'includes/workspace/ai_store_kinds.php' => array('ws_ai_store_check'),
			'includes/workspace/flow_mail_campaign.php' => array('ws_flow_mail_campaign_action'),
			'includes/workspace/flow_no_order.php' => array('ws_flow_no_order_start'),
			'includes/workspace/flow_runs.php' => array('ws_flow_run_start_check'),
			'includes/workspace/personal_plan_contact.php' => array('ws_personal_plan_contact_save'),
			'includes/workspace/schedule.php' => array('ws_event_save_check'),
		),
		'fact' => array(
			'includes/api/resources/leads.php' => array('api_lead_hot_page_sql'),
			'includes/api/resources/reports.php' => array('api_customer_rhythm_page_query', 'api_reports_customer_rhythm'),
			'includes/erp/api_resources.php' => array('erp_api_accounts_create', 'erp_api_accounts_update'),
			'includes/fn/customer_rhythm_report.php' => array('pg_customer_rhythm_list_from'),
			'includes/fn/feedback_sends.php' => array('pg_feedback_person_disabled'),
			'includes/fn/lead_journey_store.php' => array('pg_lead_tie'),
			'includes/fn/lead_tell.php' => array('pg_lead_alert_send'),
			'includes/fn/marketing_refusal.php' => array('pg_marketing_refused_before'),
			'includes/fn/membership_activation.php' => array('pg_membership_activation_follow'),
			'includes/fn/opt_in_confirmation.php' => array('pg_opt_in_confirmation_made'),
			'includes/fn/order_membership_back.php' => array('pg_order_membership_back', 'pg_order_membership_give_again'),
			'includes/fn/payment_return_customer.php' => array('pg_payment_return_customer'),
			'includes/fn/record_sender_give.php' => array('pg_record_give_write'),
			'includes/fn/support_forms.php' => array('pg_support_form_request'),
			'includes/iys/client.php' => array('pg_iys_push_rows'),
			'includes/local_sale.php' => array('local_sale_number_held'),
			'includes/workspace/ai_campaign_kinds.php' => array('ws_ai_campaign_rows'),
			'includes/workspace/change_erp_account.php' => array('ws_change_ea_save'),
			'includes/workspace/change_form_reply.php' => array('ws_change_form_contact_now'),
			'includes/workspace/watch.php' => array('ws_starts_there_sql'),
		),
		'listed' => array(
			'add_erp_invoice.php' => array(''),
			'includes/api/resources/cart_quotes.php' => array('api_cart_quote_select'),
			'includes/erp/accounts.php' => array('erp_accounts_unlinked_contacts_sql'),
			'includes/erp/books_start.php' => array('erp_order_to_invoice_counts'),
			'includes/erp/waybill_addresses.php' => array('erp_waybill_open_orders'),
			'includes/fn/erp_account_list.php' => array('pg_erp_account_list_source'),
			'includes/fn/erp_order_invoice_list.php' => array('pg_erp_order_invoice_list_source'),
			'includes/fn/order_group_left.php' => array('pg_order_group_left_take_out'),
			'includes/fn/privacy_open_books.php' => array('pg_privacy_orders_to_invoice_sql'),
			'includes/workspace/refs.php' => array('ws_record_kinds'),
			'view_cart_quotes.php' => array(''),
		),
	);
}

/**
 * The places that read the contacts of many rows at once and give each row
 * its own through one presenter, whose reader of the contact asks.
 *
 * @return array file => function => presenter, the function that asks, and
 *               the file of both
 */
function _contact_card_readers_shown()
{
	$plan_item = array('ws_api_plan_item_present', 'ws_api_plan_item_contact', 'includes/workspace/api_day.php');

	return array(
		'includes/workspace/ai_module_reads.php' => array('ws_ai_module_reads_plan' => $plan_item),
		'includes/workspace/api_day.php' => array('ws_api_plan_item_contacts' => $plan_item),
	);
}

/** The body of a named function of a source, '' without one. */
function _contact_card_body($source, $function)
{
	$at = strpos($source, "\nfunction " . $function . '(');

	return ($at === false) ? '' : _contact_card_function_at($source, $at + 1)[1];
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

/** Whether a function asks whose record it is. */
function _contact_card_asks($body)
{
	return preg_match('~\bpg_contact_since(?:_\w+)?\(|pg_record_file_contact_since_sql\\(|pg_submission_customer_earlier\\(~', $body) === 1;
}

/** A source without its comment lines. */
function _contact_card_code($source)
{
	return (string) preg_replace('~^\s*(//|/?\*).*$~m', '', str_replace("\r\n", "\n", $source));
}

/**
 * The functions of one source that read a contact by the $contact_id they
 * are handed and do not ask themselves: whoever hands them a record's number
 * reads the contact for that record.
 *
 * @param string $source _contact_card_code()
 * @return string[]
 */
function _contact_card_handed_in($source)
{
	$handed = array();
	preg_match_all('~\bFROM\s+contacts\b[^;]{0,200}?\bid\s*(?:=|IN)\s*[\'"(]~', $source, $reads, PREG_OFFSET_CAPTURE);

	foreach ($reads[0] as $read) {
		list($function, $body) = _contact_card_function_at($source, $read[1]);

		if (($function !== '') && !_contact_card_asks($body) && preg_match('~^\s*function &?\w+\([^)]*\$contact_id\b~', $body)) {
			$handed[$function] = $function;
		}
	}

	return array_values($handed);
}

/**
 * The places of one source that hand the contact number of a row to one of
 * those functions. What came with the request, or the reader's own, is no
 * row's.
 *
 * @param string   $source  _contact_card_code()
 * @param string[] $handed
 * @return array function ('' outside one) => whether it asks
 */
function _contact_card_handers_in($source, array $handed)
{
	$found = array();

	if (!$handed || (strpos($source, "['contact_id']") === false)) {
		return $found;
	}

	preg_match_all('~(?<!function )(?<!function &)(?<![>:\w])(?:' . implode('|', $handed) . ')(\((?:[^()]++|(?1))*+\))~', $source, $calls, PREG_OFFSET_CAPTURE);

	foreach ($calls[1] as $call) {
		if (preg_match('~\$(?!_POST|_GET|request\b|params\b|viewer\b)\w+\[\'contact_id\'\]~', $call[0])) {
			list($function, $body) = _contact_card_function_at($source, $call[1]);
			$found[$function] = _contact_card_asks($body);
		}
	}

	return $found;
}

/**
 * The places of one source that read a contact by a record's number: a join
 * on the record's contact_id, or a read by an id taken from a row.
 *
 * @return array function ('' outside one) => whether it asks
 */
function _contact_card_readers_in($source)
{
	$source = _contact_card_code($source);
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
			$named = (bool) preg_match('~\berp_account_id = \w+\.id\b~', $on);
		} else {
			$where = preg_split('~\b(?:ORDER|LIMIT|GROUP)\b|;~', $after)[0];
			$plain = preg_split('~\b(?:LEFT|INNER|JOIN)\b~', $where)[0];
			$reads_record = (preg_match('~\bid\s*(?:=|IN)\W.{0,60}contact_id|contact_id\s*=\s*' . $alias . '\.id~s', $where)
				&& (stripos($where, 'user_contact') === false)
				&& preg_match('~\[\'contact_id\'\]|->contact_id|\bcontact_id\b[^\n;"]{0,200}\bFROM (?!contacts)~', $body))
				|| (preg_match('~\b' . $alias . '\.id\s*=\s*(?!xref|opt_in)[a-z_]+\.contact_id\b|\b(?!xref|opt_in)[a-z_]+\.contact_id\s*=\s*' . $alias . '\.id\b~', $plain) === 1)
				|| (preg_match('~\bid\s*(?:=|IN)\s*[\'"(]~', $where) && (stripos($where, 'user_contact') === false)
					&& preg_match('~\[\'(?:contact_id|subject_id|reference_id)\'\]~', $body));
			$named = (bool) preg_match('~\berp_account_id = \w+\.id\b~', $plain);
		}

		if ($reads_record) {
			$found[$function] = $named || _contact_card_asks($body);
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
	pg_assert_same(array('pg_a' => true), _contact_card_readers_in("\nfunction pg_a()\n{\n\treturn db_items(\"SELECT c.city FROM erp_accounts a JOIN contacts c ON (c.id = a.contact_id) AND (c.erp_account_id = a.id)\");\n}\n"), 'an account the card names');
	pg_assert_same(array('' => false), _contact_card_readers_in("\$row = db_item(\"SELECT * FROM forms LEFT JOIN contacts ON forms.contact_id = contacts.id\");"), 'outside a function');
	pg_assert_same(array(), _contact_card_readers_in("\nfunction pg_a()\n{\n\treturn db_items(\"SELECT id FROM user LEFT JOIN contacts ON contacts.id = user.user_contact\");\n}\n"), 'an account\'s own contact');
	pg_assert_same(array('pg_a' => false), _contact_card_readers_in("\nfunction pg_a()\n{\n\treturn \"(SELECT c.email_address FROM contacts c WHERE c.id = a.contact_id)\";\n}\n"), 'a subquery on the record');
	pg_assert_same(array(), _contact_card_readers_in("\nfunction pg_a()\n{\n\treturn db_items(\"SELECT s.interest FROM contacts LEFT JOIN contact_scores s ON s.contact_id = contacts.id\");\n}\n"), 'what is kept about the contact');
	pg_assert_same(array('pg_a' => false), _contact_card_readers_in("\nfunction pg_a(\$rows)\n{\n\tforeach (\$rows as \$row) \$ids[] = \$row['contact_id'];\n\treturn db_items(\"SELECT * FROM contacts WHERE id IN ('\" . implode(\"','\", \$ids) . \"')\");\n}\n"), 'the contacts of many rows');
}

function test_contact_card_numbers_handed_on_are_found()
{
	$reader = "\nfunction pg_a(\$contact_id)\n{\n\treturn db_item(\"SELECT * FROM contacts WHERE id = '\" . \$contact_id . \"'\");\n}\n";
	$from = function ($given, $before = '') { return "\nfunction pg_b(\$order)\n{\n" . $before . "\treturn pg_a((int) (" . $given . " ?? 0));\n}\n"; };

	pg_assert_same(array('pg_a'), _contact_card_handed_in($reader), 'reads the contact it is handed');
	pg_assert_same(array(), _contact_card_handed_in(str_replace("{\n", "{\n\t\$contact_id = pg_contact_since_of('orders', 1, \$contact_id);\n", $reader)), 'one that asks itself');
	pg_assert_same(array('pg_b' => false), _contact_card_handers_in($from("\$order['contact_id']"), array('pg_a')), 'the number of a row');
	pg_assert_same(array('pg_b' => true), _contact_card_handers_in($from("\$order['contact_id']", "\t\$order = pg_contact_since_rows('orders', array(\$order))[0];\n"), array('pg_a')), 'asked before it is handed on');
	pg_assert_same(array(), _contact_card_handers_in($from("\$_POST['contact_id']"), array('pg_a')), 'just picked');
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
	$sources = array();
	$handed = array();

	foreach ($files as $path) {
		$file = substr(str_replace('\\', '/', (string) $path), strlen($root) + 1);

		if ((substr($file, -4) !== '.php') || preg_match('~^(?:data|languages)/|(?:^|/)(?:vendor|languages)/~', $file)) {
			continue;
		}

		$source = (string) file_get_contents((string) $path);

		if (strpos($source, 'contact') !== false) {
			$sources[$file] = _contact_card_code($source);
			$handed = array_merge($handed, _contact_card_handed_in($sources[$file]));
		}
	}

	pg_assert_true(count($handed) > 30, 'the functions handed a contact number are found');

	foreach ($sources as $file => $source) {
		foreach (_contact_card_readers_in($source) + _contact_card_handers_in($source, $handed) as $function => $asked) {
			$place = $file . ' ' . $function;
			$asks += $asked ? 1 : 0;

			$shown = $asked ? null : (_contact_card_readers_shown()[$file][$function] ?? null);

			if ($shown !== null) {
				$there = $sources[$shown[2]] ?? '';
				pg_assert_true((strpos($source, $shown[0] . '(') !== false)
					&& (strpos(_contact_card_body($there, $shown[0]), $shown[1] . '(') !== false)
					&& _contact_card_asks(_contact_card_body($there, $shown[1])), $place . ' gives each row its contact through a function that asks');
				continue;
			}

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
