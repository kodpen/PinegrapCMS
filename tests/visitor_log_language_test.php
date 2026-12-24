<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What a visitor's request writes in the Site Log is worded in the panel's
 * language. The line is stored as text, and lang() speaks the language of
 * the page the visitor is on (FRONTEND_LANGUAGE, pg_lang), so a log_activity()
 * call a visitor's request can reach takes pg_log_lang(), or pg_staff_lang()
 * round a text built from several lang() calls.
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
 * The files beside the scripts below that a visitor's request, a payment
 * service's message or a customer's own account action writes log lines
 * from. A module that starts to do so is added here.
 *
 * @return string[]
 */
function visitor_log_language_files()
{
	return array(
		'chat.php',
		'custom_form.php',
		'email_a_friend.php',
		'express_order.php',
		'get_form_item_view.php',
		'get_page.php',
		'prototype.php',
		'view_email_campaign.php',
		'includes/erp/accounts.php',
		'includes/erp/auto_receipt_writer.php',
		'includes/erp/edoc/service.php',
		'includes/erp/mail.php',
		'includes/erp/order_bridge.php',
		'includes/erp/order_credit_tie.php',
		'includes/erp/order_flow.php',
		'includes/erp/order_profit.php',
		'includes/erp/quote_links.php',
		'includes/erp/remainder.php',
		'includes/fn/auth.php',
		'includes/fn/base_move.php',
		'includes/fn/base_move_in_flight.php',
		'includes/fn/base_move_told.php',
		'includes/fn/booking_deposit_pay.php',
		'includes/fn/booking_deposits.php',
		'includes/fn/booking_messages.php',
		'includes/fn/booking_move.php',
		'includes/fn/booking_staff_bell.php',
		'includes/fn/campaign_present_text.php',
		'includes/fn/captcha.php',
		'includes/fn/cart_quotes.php',
		'includes/fn/cloudflare_files.php',
		'includes/fn/comment_own.php',
		'includes/fn/connect.php',
		'includes/fn/contacts.php',
		'includes/fn/custom_form_outputs.php',
		'includes/fn/design_later.php',
		'includes/fn/ecommerce.php',
		'includes/fn/email_address_proof.php',
		'includes/fn/feedback_followup.php',
		'includes/fn/feedback_sends.php',
		'includes/fn/feedback_whatsapp.php',
		'includes/fn/files.php',
		'includes/fn/form_payment_step.php',
		'includes/fn/form_subscription.php',
		'includes/fn/forms.php',
		'includes/fn/google_reviews.php',
		'includes/fn/launch_summary.php',
		'includes/fn/mail.php',
		'includes/fn/mail_bounces.php',
		'includes/fn/mail_queue.php',
		'includes/fn/membership_activation.php',
		'includes/fn/mfa.php',
		'includes/fn/order_cancel_subscriptions.php',
		'includes/fn/order_completion.php',
		'includes/fn/order_membership_back.php',
		'includes/fn/order_receipt_notes.php',
		'includes/fn/order_status.php',
		'includes/fn/passkeys.php',
		'includes/fn/password_reset_request.php',
		'includes/fn/payments.php',
		'includes/fn/referral.php',
		'includes/fn/reservation_spots.php',
		'includes/fn/shipping_label_rates.php',
		'includes/fn/signature.php',
		'includes/fn/signin.php',
		'includes/fn/smtp_tls.php',
		'includes/fn/stock_put_back_note.php',
		'includes/fn/stock_waiting.php',
		'includes/fn/store_credit_mails.php',
		'includes/fn/store_credit_points.php',
		'includes/fn/subscription_renewal.php',
		'includes/fn/subscriptions.php',
		'includes/fn/subscriptions_account.php',
		'includes/fn/support_forms.php',
		'includes/fn/support_requests.php',
		'includes/fn/volunteer_programmes.php',
		'includes/fn/whatsapp_forms.php',
		'includes/fn/whatsapp_messages.php',
		'includes/fn/widgets_account.php',
		'includes/payments/callback.php',
		'includes/workspace/approval_guests.php',
	);
}

/**
 * Where plain lang() is right: file => function => why. '' is a script's own
 * code outside a function.
 *
 * @return array
 */
function visitor_log_language_allowed()
{
	$gate = 'the gate of a panel screen';
	$panel = 'a panel screen writes it';

	return array(
		// Scripts without validate_user() that no visitor's page posts to.
		'audit_run.php' => array('' => 'the Search Console job'),
		'editor_add_file.php' => array('' => $panel),
		'duplicate_folder_f.php' => array('duplicate_folder' => $panel),
		'job.php' => array('' => 'the general job', 'unpublish_events' => 'the general job'),
		'mailchimp.php' => array('mailchimp_sync' => 'the general job', 'mailchimp_sync_products' => 'the general job', 'mailchimp_sync_orders' => 'the general job', 'mailchimp_request' => 'the general job'),
		'optimize_image.php' => array('optimize_image' => $panel),
		'search_audits_run.php' => array('' => 'the search audits job'),
		'seo_analyze_job.php' => array('' => 'the SEO job'),
		'seo_structure.php' => array('pg_seo_analyze_rendered_page' => 'the SEO check of the panel and its job'),
		'update_imported_items.php' => array('update_imported_items' => $panel),
		'update_order.php' => array('update_order' => $panel),
		'update_product_group_status.php' => array('update_product_group_status' => $panel),
		'update_search_index.php' => array('' => 'the search index job'),
		'view_folder_and_files_f.php' => array('pg_explorer_copy_folder' => $panel),
		'waf_unban.php' => array('' => 'the link in a staff e-mail'),
		// Functions of the files above.
		'get_form_item_view.php' => array('get_form_item_view' => 'still to do'),
		'includes/fn/whatsapp_forms.php' => array('pg_whatsapp_form_message' => 'still to do'),
		'chat.php' => array('pg_chat_delete' => $panel),
		'includes/erp/edoc/service.php' => array('erp_edoc_invoice_redate' => $panel, 'erp_edoc_invoice_party_fix' => $panel),
		'includes/erp/quote_links.php' => array('erp_quote_link_log_issued' => $panel),
		'includes/fn/auth.php' => array(
			'validate_area_access' => $gate,
			'validate_contacts_access' => $gate,
			'validate_erp_access' => $gate,
			'validate_ecommerce_access' => $gate,
			'validate_ecommerce_report_access' => $gate,
			'validate_forms_access' => $gate,
			'validate_calendars_access' => $gate,
			'validate_email_access' => $gate,
		),
		'includes/fn/comment_own.php' => array('pg_comment_own_delete' => 'still to do: the comment\'s line'),
		'includes/fn/connect.php' => array('pg_connect_finish' => $panel, 'pg_connect_paste' => $panel),
		'includes/fn/ecommerce.php' => array('pg_order_gift_card_short_paid' => $panel, 'pg_order_quick_update' => $panel),
		'includes/fn/files.php' => array('pg_top_folder_named' => $panel),
		'includes/fn/form_subscription.php' => array('pg_fs_hold_submission' => 'still to do'),
		'includes/fn/mail.php' => array('pg_auto_campaigns_write' => 'worded while pg_tr_suspend() holds'),
		'includes/fn/membership_activation.php' => array('pg_membership_activation_staff' => $panel),
		'includes/fn/order_status.php' => array('pg_order_export_done' => 'the order export of the panel and ShipWorks'),
		'includes/workspace/approval_guests.php' => array('ws_approval_guest_add' => $panel, 'ws_approval_guest_resend' => $panel, 'ws_approval_guest_mail' => $panel),
	);
}

/**
 * The names of the functions a run of tokens calls as f( … ), without what
 * stands inside pg_staff_lang(): there lang() speaks the panel's language.
 *
 * @param array $tokens
 * @param int   $from
 * @param int   $to   not included
 * @return string[]
 */
function visitor_log_language_calls($tokens, $from, $to)
{
	$names = array();
	$held = -1;
	$depth = 0;

	for ($i = $from; $i < $to; $i++) {
		if ($tokens[$i] === '(') {
			$depth++;
		} elseif ($tokens[$i] === ')') {
			$depth--;

			if ($depth === $held) {
				$held = -1;
			}
		} elseif (is_array($tokens[$i]) && ($tokens[$i][0] === T_STRING)) {
			if ($held >= 0) {
				continue;
			}

			$names[] = $tokens[$i][1];

			if ($tokens[$i][1] === 'pg_staff_lang') {
				$held = $depth;
			}
		}
	}

	return $names;
}

/**
 * The log_activity() calls of a source whose text is not in the panel's
 * language: lang() or bare English in the call, or a variable that the same
 * function fills with lang().
 *
 * @param string $source
 * @return array [line, function name or '', what is wrong]
 */
function visitor_log_language_wrong($source)
{
	$tokens = array_values(array_filter(token_get_all($source), function ($token) {
		return !is_array($token) || !in_array($token[0], array(T_WHITESPACE, T_COMMENT, T_DOC_COMMENT), true);
	}));
	$count = count($tokens);
	$wrong = array();
	$functions = array(array('', 0, -1));
	$depth = 0;
	$next = null;
	// What the function at hand assigned to each variable last.
	$worded = array(array());

	for ($i = 0; $i < $count; $i++) {
		$token = $tokens[$i];
		$id = is_array($token) ? $token[0] : $token;

		if (($id === '{') || ($id === T_CURLY_OPEN) || ($id === T_DOLLAR_OPEN_CURLY_BRACES)) {
			$depth++;

			if ($next !== null) {
				$functions[] = array($next, $i, $depth);
				$worded[] = array();
				$next = null;
			}
		} elseif ($id === '}') {
			if ((count($functions) > 1) && ($functions[count($functions) - 1][2] === $depth)) {
				array_pop($functions);
				array_pop($worded);
			}

			$depth--;
		} elseif ($id === ';') {
			$next = null;
		} elseif ($id === T_FUNCTION) {
			$name = ($tokens[$i + 1] === '(') ? null : (is_array($tokens[$i + 1]) ? $tokens[$i + 1] : $tokens[$i + 2]);
			$next = is_array($name) ? $name[1] : null;
		} elseif (($id === T_VARIABLE) && isset($tokens[$i + 1])
			&& (($tokens[$i + 1] === '=') || (is_array($tokens[$i + 1]) && ($tokens[$i + 1][0] === T_CONCAT_EQUAL)))) {
			$end = $i + 2;
			$level = 0;

			while (($end < $count) && !(($tokens[$end] === ';') && ($level === 0))) {
				$level += in_array($tokens[$end], array('(', '[', '{'), true) ? 1 : (in_array($tokens[$end], array(')', ']', '}'), true) ? -1 : 0);

				if ($level < 0) {
					break;
				}

				$end++;
			}

			$plain = in_array('lang', visitor_log_language_calls($tokens, $i + 2, $end), true);
			$top = count($worded) - 1;
			$worded[$top][$token[1]] = $plain || (($tokens[$i + 1] !== '=') && !empty($worded[$top][$token[1]]));
		} elseif (($id === T_STRING) && ($token[1] === 'log_activity') && ($tokens[$i + 1] === '(')
			&& !(is_array($tokens[$i - 1]) && ($tokens[$i - 1][0] === T_FUNCTION))) {
			$end = $i + 1;
			$level = 0;

			do {
				$level += ($tokens[$end] === '(') ? 1 : (($tokens[$end] === ')') ? -1 : 0);
				$end++;
			} while (($end < $count) && ($level > 0));

			$first = $tokens[$i + 2];
			$what = '';

			if (in_array('lang', visitor_log_language_calls($tokens, $i + 2, $end), true)) {
				$what = 'lang() in the call';
			} elseif (($first === '"') || (is_array($first) && in_array($first[0], array(T_CONSTANT_ENCAPSED_STRING, T_START_HEREDOC), true))) {
				$what = 'bare English';
			} elseif (is_array($first) && ($first[0] === T_VARIABLE) && !empty($worded[count($worded) - 1][$first[1]])) {
				$what = $first[1] . ' is filled with lang()';
			}

			if ($what !== '') {
				$wrong[] = array($token[2], $functions[count($functions) - 1][0], $what);
			}
		}
	}

	return $wrong;
}

function test_visitor_log_language_reader()
{
	$source = "<?php\nlog_activity(lang('a'));\nlog_activity(pg_log_lang(array('string' => 'a')));\n"
		. "function one() {\n\$line = lang('b');\nlog_activity(\$line);\n\$line = pg_log_lang(array('string' => 'b'));\nlog_activity(\$line);\n}\n"
		. "function two() {\nlog_activity(pg_staff_lang(function () { return lang('c'); }), 'x');\nlog_activity('d ' . \$n);\n// log_activity(lang('e'));\n}\n";

	pg_assert_same(array(
		array(2, '', 'lang() in the call'),
		array(6, 'one', '$line is filled with lang()'),
		array(12, 'two', 'bare English'),
	), visitor_log_language_wrong($source));
}

// A root script without validate_user() opens for a visitor, so a new one is
// read without being listed.
function test_visitor_log_language_lines()
{
	$allowed = visitor_log_language_allowed();
	$files = visitor_log_language_files();
	$used = array();
	$found = array();

	foreach (glob(PG_FUNCTIONS_DIR . '/*.php') as $path) {
		$source = (string) file_get_contents($path);

		if ((strpos($source, 'log_activity(') !== false) && (strpos($source, 'validate_user(') === false)) {
			$files[] = basename($path);
		}
	}

	foreach (array_unique($files) as $file) {
		pg_assert_true(is_file(PG_FUNCTIONS_DIR . '/' . $file), $file . ' is listed but gone');

		foreach (visitor_log_language_wrong((string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file)) as $line) {
			if (isset($allowed[$file][$line[1]])) {
				$used[$file . ' ' . $line[1]] = true;
				continue;
			}

			$found[] = $file . ':' . $line[0] . ' ' . $line[1] . '(): ' . $line[2];
		}
	}

	pg_assert_same(array(), $found, 'a visitor\'s request writes these lines in the language of their page: word them with pg_log_lang(array(\'string\' => …)), or build them inside pg_staff_lang(). A function only the panel or a job runs goes to visitor_log_language_allowed() with its reason');

	foreach ($allowed as $file => $functions) {
		foreach ($functions as $function => $why) {
			// One still to be moved over may be moved by another change.
			if (strpos($why, 'still to do') === 0) {
				continue;
			}

			pg_assert_true(isset($used[$file . ' ' . $function]), $file . ' ' . $function . '() needs no exception any more: ' . $why);
		}
	}
}

// Texts kept for the staff, made while a customer's page or mail holds the
// request in another language: the panel's words come out, and the request is
// in the customer's language again after them.
function test_visitor_log_language_kept_texts()
{
	$plain = function () {
		return array(
			pg_order_paid_log_text('1001', 0),
			pg_order_unpaid_log_text('1001', 0),
			pg_mail_transport_failure_sentence(),
			pg_mail_failure_outcome('', false, true)['error'],
			pg_staff_lang('pg_whatsapp_message_events')['order_received']['label'],
		);
	};
	$own = $plain();
	$cancelled = lang(array('string' => 'Order cancelled.', 'language' => 'de'));

	pg_assert_true($cancelled !== lang('Order cancelled.'), 'German has its own wording');

	list($held, $after) = pg_tr_hold_language('de', function () use ($plain) {
		return array($plain(), lang('Order cancelled.'));
	});

	pg_assert_same($own, $held, 'the panel\'s words');
	pg_assert_same($cancelled, $after, 'the customer\'s language is back');
}

// The bell keeps its line as text, whoever's request rings it.
function test_visitor_log_language_bell_and_guest_lines()
{
	require_once(__DIR__ . '/helpers/source_reader.php');

	$notify = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/notify.php');

	pg_assert_same(2, preg_match_all('/pg_staff_lang\(function \(\) use \(\$user_id, \$row\) \{\s*return ws_inbox_describe\(/', $notify), 'a bell row is worded for its reader');
	pg_assert_same(1, preg_match('/pg_staff_lang\(function \(\) use \(\$call, \$now, \$declined_by\) \{\s*return ws_call_line_post_ended\(/', pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/calls.php')), 'a call a guest ends');
	pg_assert_same(1, preg_match('/pg_staff_lang\(function \(\) use \(\$id\) \{\s*return ws_mail_triage_run\(/', pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/mail_triage.php')), 'a suggestion after a customer\'s own answer');
}
