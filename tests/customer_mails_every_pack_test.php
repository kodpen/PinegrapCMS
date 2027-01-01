<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A customer's e-mail is built in the customer's language, and lang() prints
 * the English of a text a language pack lacks. New texts come with their
 * Turkish alone, so an e-mail of a German, Spanish or French shop had an
 * English subject: every text of the builders below must stand in every
 * shipped pack.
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
 * The builders of e-mails a customer reads: file => functions. One that is
 * written later is added here with its texts in every pack
 * (php tools/tr_add.php --lang=<code>).
 *
 * @return array
 */
function customer_mails_every_pack_builders()
{
	return array(
		'includes/fn/form_account_mails.php'       => array('pg_form_account_known_mail', 'pg_form_account_paid_mail'),
		'includes/fn/order_paid_mail.php'          => array('pg_order_paid_mail_body', 'pg_order_paid_mail_send'),
		'includes/fn/membership_activation.php'    => array('pg_membership_activation_mail', 'pg_membership_activation_confirmed_mail'),
		'includes/fn/email_confirmation.php'       => array('pg_email_confirmation_tried_text', 'pg_sign_up_sent_message', 'pg_sign_up_text'),
		'includes/fn/calendar_event_notice.php'    => array('pg_calendar_event_notice_mail', 'pg_calendar_event_notice_mail_end', 'pg_calendar_event_notice_mail_day'),
		'includes/fn/calendar_event_text.php'      => array('pg_calendar_event_text_day'),
		'includes/fn/calendar_event_back.php'      => array('pg_calendar_event_back_mail'),
		'includes/fn/booking_mail_profiles.php'    => array('pg_booking_mail_words'),
		'includes/fn/ecommerce.php'                => array('pg_order_payment_confirming_note'),
		'includes/fn/legal_documents.php'          => array('pg_legal_document_preorder_text'),
		'includes/fn/privacy_requests.php'         => array('pg_privacy_request_answer_text'),
		'includes/fn/returns.php'                  => array('pg_return_address_text', 'pg_return_refund_mail_body', 'pg_return_send_refund_mail'),
		'includes/fn/withdrawals.php'              => array('pg_withdrawal_exempt_reasons', 'pg_withdrawal_line_reason', 'pg_withdrawal_refusal'),
		'includes/fn/withdrawal_told.php'          => array('pg_withdrawal_told_label', 'pg_withdrawals_told', 'pg_withdrawals_told_classic_block'),
		'includes/fn/withdrawal_links.php'         => array('pg_withdrawal_exempt_note'),
		'includes/fn/withdrawal_page.php'          => array('pg_withdrawal_door_html', 'pg_withdrawal_lookup_many_text', 'pg_withdrawal_line_html', 'pg_withdrawal_form_html', 'pg_withdrawal_confirm_html', 'pg_withdrawal_receipt_html'),
		'includes/fn/withdrawal_receipt.php'       => array('pg_withdrawal_receipt_rows', 'pg_withdrawal_receipt_body', 'pg_withdrawal_receipt_messages'),
		'includes/fn/withdrawal_staff.php'         => array('pg_withdrawal_refused_messages'),
		'includes/fn/shipping.php'                 => array('pg_shipment_still_to_come_text'),
		'includes/fn/guest_order_lookup.php'       => array('pg_guest_order_lookup'),
		'includes/fn/return_sent.php'              => array('pg_return_none_text'),
		'includes/fn/store_credit_refunds.php'     => array('pg_credit_refund_reason', 'pg_credit_refund_cancel_mail', 'pg_credit_refund_cancel_mail_body'),
		'includes/fn/store_credit_points.php'      => array('pg_credit_points_convert'),
		'includes/fn/referral.php'                 => array('pg_referral_issue_credit'),
		'includes/workspace/flow_templates_ways.php' => array('ws_flow_ways_winback_words', 'ws_flow_ways_return_words', 'ws_flow_ways_application_words',
			'ws_flow_ways_event_words', 'ws_flow_ways_credit_words', 'ws_flow_ways_course_words', 'ws_flow_ways_quote_words'),
		'includes/fn/order_access_account.php'     => array('pg_order_access_receipt_texts'),
		'includes/fn/order_receipt_notes.php'      => array('pg_order_receipt_member_ended_text'),
		'includes/fn/booking_cancel_order.php'     => array('pg_booking_cancel_order_customer_text'),
		'includes/fn/subscription_skip.php'        => array('pg_subscription_skip_refusal_text', 'pg_subscription_skip_amount_text', 'pg_subscription_skip_back_question', 'pg_subscription_skip_moved_text', 'pg_subscription_skip_question'),
		'includes/fn/subscription_skip_ends.php'   => array('pg_subscription_change_ends_text'),
		'includes/fn/subscription_change.php'      => array('pg_subscription_change_refusal_text', 'pg_subscription_change_quantity_text', 'pg_subscription_change_mail_fields'),
		'includes/fn/subscription_change_account.php' => array('pg_subscription_change_form_refusal_text', 'pg_subscription_change_leaves_text', 'pg_subscription_change_words', 'pg_subscription_change_done_text', 'pg_subscription_change_account_html'),
		'includes/erp/quotes.php'                  => array('erp_quote_mail_text'),
		'includes/erp/notify.php'                  => array('erp_overdue_customer_mail_html'),
	);
}

/**
 * The texts lang() is called with, by function name.
 *
 * @param string $source
 * @return array function name => texts
 */
function customer_mails_every_pack_texts($source)
{
	$tokens = array_values(array_filter(token_get_all($source), function ($token) {
		return !is_array($token) || !in_array($token[0], array(T_WHITESPACE, T_COMMENT, T_DOC_COMMENT), true);
	}));
	$texts = array();
	$depth = 0;
	$function = '';

	foreach ($tokens as $i => $token) {
		$id = is_array($token) ? $token[0] : $token;

		if (($id === '{') || ($id === T_CURLY_OPEN) || ($id === T_DOLLAR_OPEN_CURLY_BRACES)) {
			$depth++;
		} elseif ($id === '}') {
			$depth--;
			$function = ($depth === 0) ? '' : $function;
		} elseif (($id === T_FUNCTION) && ($depth === 0) && is_array($tokens[$i + 1])) {
			$function = $tokens[$i + 1][1];
			$texts[$function] = array();
		} elseif (($id === T_STRING) && ($token[1] === 'lang') && ($function !== '') && ($tokens[$i + 1] === '(')) {
			// lang('text'), or the literals of 'string' => … up to its comma:
			// a condition may choose between two.
			$first = $tokens[$i + 2];

			if (is_array($first) && ($first[0] === T_CONSTANT_ENCAPSED_STRING)) {
				$texts[$function][] = stripslashes(substr($first[1], 1, -1));
				continue;
			}

			for ($at = $i + 3, $level = 0; isset($tokens[$at]) && !((($tokens[$at] === ',') || ($tokens[$at] === ')')) && ($level === 0) && ($at > $i + 4)); $at++) {
				$level += ($tokens[$at] === '(') ? (($at === $i + 3) ? 0 : 1) : (($tokens[$at] === ')') ? -1 : 0);

				if (is_array($tokens[$at]) && ($tokens[$at][0] === T_CONSTANT_ENCAPSED_STRING) && !in_array($tokens[$at][1], array("'string'", "''"), true)) {
					$texts[$function][] = stripslashes(substr($tokens[$at][1], 1, -1));
				}
			}
		}
	}

	return $texts;
}

function test_customer_mails_every_pack_reader()
{
	$source = "<?php\nfunction one() {\n\$a = lang('A');\nreturn lang(array('string' => 'B {var:1}', 'vars' => array('x')));\n}\n"
		. "function two(\$n) {\nreturn array('s' => lang(array(\n'string' => (count(\$n) === 1)\n? 'C'\n: 'D',\n'vars' => \$n)), 't' => \"{\$n}\");\n}\n";

	pg_assert_same(array('one' => array('A', 'B {var:1}'), 'two' => array('C', 'D')), customer_mails_every_pack_texts($source));
}

function test_customer_mails_every_pack_holds_their_texts()
{
	$read = 0;
	$missing = array();

	foreach (customer_mails_every_pack_builders() as $file => $functions) {
		$texts = customer_mails_every_pack_texts((string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file));

		foreach ($functions as $function) {
			if (empty($texts[$function])) {
				$missing[] = $file . ' ' . $function . '(): no text was found, so its name here is out of date';
				continue;
			}

			foreach (array_unique($texts[$function]) as $text) {
				$read++;

				foreach (array_keys(pg_software_language_catalog()) as $code) {
					if (($code !== 'en') && (lang(array('string' => $text, 'language' => $code, 'if_known' => true)) === null)) {
						$missing[] = $code . ': ' . $text . ' (' . $function . ')';
					}
				}
			}
		}
	}

	pg_assert_same(array(), $missing, 'add them with php tools/tr_add.php --lang=<code>');
	pg_assert_true($read > 50, 'the texts of the builders were read (' . $read . ')');
}
