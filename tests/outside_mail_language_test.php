<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests the language of the e-mails to people outside the panel: which one a
 * person is written to in, the mails built in it, and that no new email()
 * call words its text without saying whose language it is in.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/outside_mail_language.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_requests.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_request_form.php');

function test_outside_mail_language_pick()
{
	$served = array('en', 'pt-BR', 'ar');
	$order = function ($language) {
		return json_encode(array('types' => array()) + (($language !== '') ? array('pg_lang' => $language) : array()));
	};

	pg_assert_same('ar', pg_outside_mail_language_pick('ar', $order('en'), 'pt-BR', 'de', $served), 'the page they wrote from comes first');
	pg_assert_same('en', pg_outside_mail_language_pick('', $order('en'), 'pt-BR', 'de', $served), 'then the latest order');
	pg_assert_same('de', pg_outside_mail_language_pick('', $order(''), 'pt-BR', 'de', $served), 'an order placed in the site\'s own language');
	pg_assert_same('pt-BR', pg_outside_mail_language_pick('', null, 'PT-br', 'de', $served), 'then the account\'s, whatever its letter case');
	pg_assert_same('pt-BR', pg_outside_mail_language_pick('', $order('fr'), 'pt-BR', 'de', $served), 'an order in a language no longer served says nothing');
	pg_assert_same('de', pg_outside_mail_language_pick('fr', 'x', 'it', 'de', $served), 'else the site\'s');
	pg_assert_same('de', pg_outside_mail_language_pick('', '', '', 'de', array()), 'a site of one language');
}

function test_outside_mail_language_gives_the_request_its_own_back()
{
	$site = pg_tr_source_language();
	$other = ($site === 'tr') ? 'en' : 'tr';

	pg_tr_hold_language($other, function () use ($site, $other) {
		pg_assert_same($site, pg_outside_mail_lang(array('contact_id' => 5, 'email' => 'a@example.com'), 'pg_tr_language'), 'not the sender\'s');
		pg_assert_same($other, pg_tr_language(), 'the request goes on in its own');
	});
}

function test_outside_mail_language_of_an_account()
{
	$site = pg_tr_source_language();
	$panel = (string) lang(array('info' => ''));

	pg_assert_same($panel, pg_outside_mail_account_lang(0, function () { return (string) lang(array('info' => '')); }), 'staff');
	pg_assert_same($site, pg_outside_mail_account_lang(3, 'pg_tr_language'), 'a customer');
	pg_assert_same('de', pg_tr_hold_language('de', function () { return pg_outside_mail_account_lang(3, 'pg_tr_language'); }), 'a customer on a translated page');
}

function test_outside_mail_percent()
{
	pg_assert_same('%7,5', pg_tr_hold_language('tr', function () { return pg_outside_mail_percent('7.50'); }));
	pg_assert_same('7.5%', pg_tr_hold_language('en', function () { return pg_outside_mail_percent('7.50'); }));
	pg_assert_same('10%', pg_tr_hold_language('en', function () { return pg_outside_mail_percent('10.00'); }));
}

// The affiliate's welcome, the membership's mails: built inside, sent outside.
function test_outside_mail_language_mails()
{
	$welcome = pg_test_function_source('pg_affiliate_approve');
	pg_assert_true(preg_match('~pg_outside_mail_lang\(array\(\'contact_id\' => \$contact_id.*?lang\(\'Welcome to the Affiliate Program\'\), pg_tr_email\(get_affiliate_welcome_screen\(\)\).*?\}\);\s*email\(~s', $welcome) === 1, 'the affiliate\'s welcome');

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/membership_activation.php');
	$confirmed = pg_test_function_source('pg_membership_activation_confirmed_mail');
	pg_assert_contains('pg_outside_mail_lang(', $confirmed);
	pg_assert_false(strpos($confirmed, 'pg_staff_lang('), 'the member reads it');

	$job = pg_test_read_source(PG_FUNCTIONS_DIR . '/membership_job.php');
	pg_assert_true(preg_match('~pg_outside_mail_lang\(.*?EMAIL_SUBJECT\).*?prepare_form_data_for_output\(.*?get_page_content\(MEMBERSHIP_EXPIRATION_WARNING.*?\}\);.*?email\(~s', $job) === 1, 'the expiry warning');
}

// The answer to a personal data request, in every part of it.
function test_outside_mail_language_privacy_answer()
{
	if (!defined('ORGANIZATION_NAME')) {
		define('ORGANIZATION_NAME', 'Example Shop');
	}

	$request = array('id' => 0, 'kind' => 'information', 'name' => 'Ana', 'email' => 'ana@example.com', 'contact_id' => 0, 'user_id' => 0);
	$raw = array('counts' => array('orders' => 1234));
	$gathered = array('mode' => 'export', 'status' => 'ok', 'raw' => $raw, 'lists' => pg_tr_hold_language('en', function () use ($raw) {
		return pg_privacy_request_gather_lists('export', $raw);
	}));

	$box = pg_tr_hold_language('en', function () use ($request, $gathered) {
		return pg_privacy_request_answer_box($request, $gathered, '', 'tr');
	});
	$orders = pg_tr_hold_language('tr', function () { return lang('Orders'); });

	pg_assert_contains('- ' . $orders . ': 1.234', $box, 'the list\'s names and figures');
	pg_assert_contains(' lang="tr"', $box);
	pg_assert_contains('form-text', $box, 'staff read which language it is');
	pg_assert_contains('Türkçe', $box);

	$own = pg_tr_hold_language('en', function () use ($request, $gathered) {
		return pg_privacy_request_answer_box($request, $gathered, '', 'en');
	});
	pg_assert_contains('- Orders: 1,234', $own);
	pg_assert_false(strpos($own, 'form-text'), 'the panel\'s own language needs no note');

	// The software has no Arabic wording: the draft is English, and is named so.
	$plain = pg_tr_hold_language('tr', function () use ($request, $gathered) {
		return pg_privacy_request_answer_box($request, $gathered, '', 'ar');
	});
	pg_assert_same(array(), pg_lang_map('ar'));
	pg_assert_contains(' lang="en"', $plain);
	pg_assert_false(strpos($plain, 'dir="rtl"'), 'English words run from left to right');
	pg_assert_contains('English', $plain);

	$send = pg_test_function_source('pg_privacy_request_send');
	pg_assert_true(strpos($send, 'pg_privacy_request_language(') < strpos($send, 'pg_privacy_erase($input, $operator, true'), 'asked before the orders are erased');
}

// The link's page opens in the language of the e-mail.
function test_outside_mail_language_privacy_link()
{
	$site = pg_tr_source_language();
	$other = ($site === 'ar') ? 'en' : 'ar';
	$url = 'https://example.com/privacy_download.php?r=1';

	pg_assert_contains($url . '&pg_lang=' . $other, pg_tr_hold_language($other, function () use ($url) { return pg_privacy_link_mail_lines($url); }));
	pg_assert_false(strpos(pg_tr_hold_language($site, function () use ($url) { return pg_privacy_link_mail_lines($url); }), 'pg_lang'), 'the site\'s own language needs none');
}

function test_outside_mail_language_request_keeps_its_page()
{
	pg_assert_contains("array('language' => pg_tr_language())", pg_test_function_source('pg_privacy_request_submit'), 'kept with the first audit line');
	pg_assert_contains("(action = 'create')", pg_test_function_source('pg_privacy_request_language'), 'and read from it');
}

/**
 * The functions of a PHP file, and what stands outside them, with the
 * comments taken out.
 *
 * @param string $source
 * @return array name => source, '' for the file's own code
 */
function outside_mail_language_test_parts($source)
{
	$parts = array('' => '');
	$name = '';
	$depth = 0;
	$opened = false;
	$tokens = token_get_all($source);

	foreach ($tokens as $i => $token) {
		$text = is_array($token) ? $token[1] : $token;

		if (is_array($token) && in_array($token[0], array(T_COMMENT, T_DOC_COMMENT, T_INLINE_HTML), true)) {
			continue;
		}

		if (($name === '') && is_array($token) && ($token[0] === T_FUNCTION) && isset($tokens[$i + 2]) && is_array($tokens[$i + 2]) && ($tokens[$i + 2][0] === T_STRING)) {
			$name = $tokens[$i + 2][1];
			$parts[$name] = '';
			$depth = 0;
			$opened = false;
		}

		$parts[$name] .= $text;

		if ($name === '') {
			continue;
		}

		if (($text === '{') || ($text === '${')) {
			$depth++;
			$opened = true;
		} elseif ($text === '}') {
			$depth--;

			if ($opened && ($depth === 0)) {
				$name = '';
			}
		}
	}

	return $parts;
}

// A sender that words its e-mail itself says whose language it is in. A new
// one that does not is caught here: build the text in pg_outside_mail_lang(),
// pg_order_mail_lang(), pg_site_lang() or, for staff, pg_staff_lang().
function test_outside_mail_language_every_sender_says_whose()
{
	$holders = '~\b(pg_outside_mail_lang|pg_outside_mail_account_lang|pg_order_mail_lang|pg_site_lang|pg_staff_lang|pg_tr_hold_language|pg_tr_in_language)\(~';
	$known = array(
		// Staff read it.
		'chat.php:pg_chat_site_send' => true,
		'mailchimp.php:mailchimp_email_error' => true,
		'includes/workspace/reminders.php:ws_task_reminders_run' => true,
		'includes/workspace/note_lock.php:ws_note_lock_code_send' => true,
		'includes/fn/tax_eu_rates.php:pg_eu_vat_rate_notice_mail' => true,
		'includes/fn/mail_settings.php:pg_mail_settings_send_test' => true,
		'includes/fn/store_zones.php:pg_zone_whole_country_mail' => true,
		'includes/fn/ops_alerts.php:pg_ops_alert' => true,
		'includes/erp/notify.php:erp_overdue_send' => true,
		'includes/erp/accountant.php:erp_accountant_send' => true,
		'submit_order.php:submit_order' => true,
		// The caller, or a function it asks, holds the reader's language.
		'includes/fn/feedback_answer.php:_pg_feedback_message_send' => true,
		'includes/fn/event_tickets.php:pg_event_tickets_order_mail' => true,
		'includes/fn/order_completion.php:pg_order_complete_line_email_page' => true,
		'includes/erp/notify.php:erp_overdue_notify_customers' => true,
		'includes/erp/quotes.php:erp_quote_mail_send' => true,
		'includes/erp/mail.php:erp_mail_invoice_send' => true,
		'includes/erp/purchase_orders.php:erp_purchase_order_mail_send' => true,
		'includes/erp/reconciliation.php:erp_reconciliation_send' => true,
		// Somebody's own words, or a message already built; lang() words a log line or a screen.
		'send_email_campaign.php' => true,
		'includes/fn/form_reply.php:pg_form_reply_send' => true,
		'email_campaign_job.php' => true,
		'includes/fn/mail.php:email' => true,
		'includes/fn/mail_queue.php:pg_mail_queue_run' => true,
		'includes/fn/comment_announce.php:pg_comment_announce_send_row' => true,
		// Still in the language of the request that sends it.
		'includes/fn/referral.php:pg_referral_mail_reward' => true,
		'includes/fn/widgets_account.php:pg_account_email_send_welcome' => true,
		'includes/fn/widgets_account.php:pg_account_email_send_reset' => true,
		'includes/fn/form_subscription.php:pg_fs_send_confirmation' => true,
	);
	$files = array();

	foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR, FilesystemIterator::SKIP_DOTS)) as $file) {
		$path = str_replace('\\', '/', substr($file->getPathname(), strlen(PG_FUNCTIONS_DIR) + 1));

		if ((substr($path, -4) === '.php') && !preg_match('~^(data|includes/local|vendor|includes/vendor|includes/lib)/~', $path)) {
			$files[] = $path;
		}
	}

	foreach ($files as $path) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $path);

		if (preg_match('~(?<![\w>$:])email\(~', $source) !== 1) {
			continue;
		}

		foreach (outside_mail_language_test_parts($source) as $function => $part) {
			if ((preg_match('~(?<![\w>$:])(?<!function )email\((?!\))~', $part) !== 1) || (preg_match('~(?<![\w>$:])lang\(~', $part) !== 1) || (preg_match($holders, $part) === 1)) {
				continue;
			}

			$place = $path . (($function !== '') ? ':' . $function : '');
			pg_assert_true(isset($known[$place]), $place . ' words an e-mail and does not say whose language it is in');
		}
	}
}
