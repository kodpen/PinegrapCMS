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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_tickets.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_requests.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_request_form.php');
require_once(__DIR__ . '/helpers/php_run.php');
require_once(__DIR__ . '/helpers/source_reader.php');
require_once(__DIR__ . '/helpers/outside_mail_shop.php');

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
	pg_assert_same('pt-BR', pg_outside_mail_language_pick('', '{"types":[],"pg_lang":null,"shown":false}', 'pt-BR', 'de', $served), 'an order that says it knows no language says nothing');
	pg_assert_same('de', pg_outside_mail_language_pick('', '{"types":[],"pg_lang":"","shown":false}', 'pt-BR', 'de', $served), 'one that names the site\'s own does');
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

// An order placed on the site's own pages holds no language for its mails.
function test_outside_mail_event_tickets()
{
	$mail = function (array $shop, $request) {
		return \pg_outside_mail_shop\run($shop, $request, 'pg_event_tickets_order_mail', array(7, '1001', 'anna@example.com', 'Anna', 2))['mails'][0];
	};
	$words = function ($language) {
		return pg_tr_hold_language($language, function () { return lang(array('string' => 'Your tickets for order #{var:1}', 'vars' => array('1001'))); });
	};

	$german = $mail(array(), '');
	pg_assert_same($words('de'), $german['subject'], 'the site\'s own language, not the panel\'s');
	pg_assert_contains(pg_tr_hold_language('de', function () { return lang('Open your tickets'); }), $german['body']);
	pg_assert_same($words('en'), $mail(array(), 'en')['subject'], 'the order\'s language');
	pg_assert_same($words('fr'), $mail(array('source' => 'fr', 'served' => array()), '')['subject'], 'a site of one language');
	pg_assert_same($words('en'), $mail(array(), 'ar')['subject'], 'no Arabic wording: English');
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

// "You earned … in store credit": the words, the amounts, the last day and the
// link of the one who recommended, whoever's request gave the reward.
function test_outside_mail_referral_reward()
{
	$words = function ($language) {
		return pg_tr_hold_language($language, function () {
			return array(
				'subject' => lang(array('string' => 'You earned {var:1} in store credit', 'vars' => array(pg_format_money(1234.5, '€')))),
				'balance' => h(lang(array('string' => 'Your store credit balance is now {var:1}.', 'vars' => array(pg_format_money(12345.67, '€'))))),
				'month'   => lang('January'),
			);
		});
	};
	$reward = function (array $shop, $request) {
		return \pg_outside_mail_shop\run($shop, $request, 'pg_referral_mail_reward', array(9, 123450, 30));
	};

	// The buyer's request is English, staff's Turkish; the customer is German.
	foreach (array('en', 'tr') as $request) {
		$shop = $reward(array('order' => \pg_outside_mail_shop\order_in('')), $request);
		$mail = $shop['mails'][0];

		pg_assert_same($words('de')['subject'], $mail['subject'], $request);
		pg_assert_contains("1.234,50\u{00A0}€", $mail['subject'], 'the figure as German writes it');
		pg_assert_contains($words('de')['balance'], $mail['body']);
		pg_assert_contains($words('de')['month'], $mail['body'], 'the last day');
		pg_assert_contains('<html lang="de">', $mail['body']);
		pg_assert_contains('href="https://shop.example.com/my-account"', $mail['body']);
		pg_assert_same($request, $mail['request'], 'sent once the request has its language back');
		pg_assert_same(array('contact_id' => 9, 'user_id' => 3, 'email' => 'anna@example.com'), $shop['person'], 'the request\'s page says nothing of the reader');
	}

	// One who orders on the English pages, rewarded by a request in German.
	$mail = $reward(array('order' => \pg_outside_mail_shop\order_in('en')), 'de')['mails'][0];
	pg_assert_same('You earned €1,234.50 in store credit', $mail['subject']);
	pg_assert_contains('href="https://shop.example.com/en/my-account"', $mail['body'], 'My Account opens in the same language');

	// No Arabic wording: English words from left to right, the Arabic page.
	$mail = $reward(array('order' => \pg_outside_mail_shop\order_in('ar')), 'de')['mails'][0];
	pg_assert_contains('<html lang="en">', $mail['body']);
	pg_assert_contains('.com/ar/my-account"', $mail['body']);

	// A French shop of one language, whoever asks.
	$mail = $reward(array('source' => 'fr', 'served' => array()), 'tr')['mails'][0];
	pg_assert_same($words('fr')['subject'], $mail['subject']);
	pg_assert_contains('.com/my-account"', $mail['body']);
}

// The designed welcome and reset: the page and the subject in one language.
function test_outside_mail_account_pages()
{
	$subject = function ($language, $text) {
		return pg_tr_hold_language($language, function () use ($text) { return lang($text); });
	};
	$welcome = array('string' => 'Welcome to {var:1}', 'vars' => 'Beispiel & Co');
	$link = 'https://shop.example.com/set-password?k=abc';
	$set = array('page_id' => 7, 'subject' => '');
	$staff = array('row' => array('user_email' => 'anna@example.com', 'user_role' => 1));

	foreach (array('' => 'de', 'en' => 'en', 'ar' => 'ar') as $request => $language) {
		$mail = \pg_outside_mail_shop\run(array(), $request, 'pg_account_email_send_welcome', array(3, 'registration', 0))['mails'][0];
		pg_assert_contains('<html lang="' . $language . '">', $mail['body'], 'the welcome asked for on "' . $request . '"');
		pg_assert_same($subject($language, $welcome), $mail['subject']);

		$mail = \pg_outside_mail_shop\run(array(), $request, 'pg_account_email_send_reset', array(3, 'anna@example.com', $link, 'abc', $set, 3))['mails'][0];
		pg_assert_contains('<html lang="' . $language . '">', $mail['body'], 'the reset asked for on "' . $request . '"');
		pg_assert_same($subject($language, 'Reset Password'), $mail['subject']);
		pg_assert_same($request, $mail['request']);

		$drawn = \pg_outside_mail_shop\run(array(), $request, 'pg_account_email_reset_unsent', array($set))['drawn'];
		pg_assert_same(array($language), $drawn, 'an unknown address costs the same page');
	}

	// Staff read the language of their own request.
	$mail = \pg_outside_mail_shop\run($staff, '', 'pg_account_email_send_welcome', array(1, 'registration', 0))['mails'][0];
	pg_assert_same(lang($welcome), $mail['subject'], 'staff');
	$mail = \pg_outside_mail_shop\run($staff, '', 'pg_account_email_send_reset', array(1, 'anna@example.com', $link, 'abc', $set, 1))['mails'][0];
	pg_assert_same(lang('Reset Password'), $mail['subject'], 'staff');

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/password_reset_request.php');
	pg_assert_contains("\$reset_email, \$user['role'])", pg_test_function_source('pg_password_reset_request'), 'the reset is told whose account it is');
}

// A page in the site's own language has no directory of its own: the links of
// an e-mail held in it stay. Another language's lead into its directory.
function test_outside_mail_links_of_the_held_language()
{
	$html = '<a href="/my-account">a</a><a href="https://shop.example.com/shop?x=1">b</a><a href="/pinegrap/set_password.php">c</a>';

	foreach (array(array(), array('en'), array('en', 'ar')) as $served) {
		pg_assert_same($html, \pg_outside_mail_shop\mailed(array('served' => $served), 'de', $html), 'the source language, ' . count($served) . ' beside it');
	}

	pg_assert_same(
		'<a href="/en/my-account">a</a><a href="https://shop.example.com/en/shop?x=1">b</a><a href="/pinegrap/set_password.php">c</a>',
		\pg_outside_mail_shop\mailed(array(), 'en', $html), 'a language it serves');

	// A site in a folder.
	$html = '<a href="/laden/my-account">a</a>';
	pg_assert_same($html, \pg_outside_mail_shop\mailed(array('path' => '/laden/'), 'de', $html));
	pg_assert_same('<a href="/laden/ar/my-account">a</a>', \pg_outside_mail_shop\mailed(array('path' => '/laden/'), 'ar', $html));

	// The set password link and a course's page ask the same question.
	pg_assert_false(pg_tr_hold_language(pg_tr_source_language(), 'pg_tr_active'));
	pg_assert_true(pg_tr_hold_language('ar', 'pg_tr_active'));
}

// A visitor's page in a language the site serves is as it was: active, and
// the source language held for one e-mail of that request is not.
function test_outside_mail_links_of_a_visitors_page()
{
	$out = pg_test_php_run('
		define("PG_FUNCTIONS_DIR", $pg_dir);
		define("FRONTEND_LANGUAGE", "en");
		define("TRANSLATION_SOURCE_LANGUAGE", "de");
		function pg_tr_ready() { return true; }
		function pg_tr_language_row($code) { return array("enabled" => 1); }
		' . implode("\n", array_map('pg_test_function_source', array('pg_tr_language', 'pg_tr_active', 'pg_tr_suspend', 'pg_tr_held_language', 'pg_tr_hold_language', 'pg_tr_source_language'))) . '
		echo json_encode(array(pg_tr_active(), pg_tr_hold_language("de", "pg_tr_active"), pg_tr_hold_language("fr", "pg_tr_active"), pg_tr_active()));');

	if ($out !== null) {
		pg_assert_same(array(true, false, true, true), $out);
	}
}

// The mails that drew a designed page in the source language, with links to
// /<source>/…: the affiliate's welcome, the expiry warning, the switched-off
// subscription. Each hands its page to pg_tr_email() in the language held.
function test_outside_mail_links_of_the_designed_mails()
{
	foreach (array(
		'includes/fn/contacts.php'  => array('pg_outside_mail_lang', 'pg_tr_email(get_affiliate_welcome_screen())'),
		'membership_job.php'        => array('pg_outside_mail_lang', 'pg_tr_email(get_page_content(MEMBERSHIP_EXPIRATION_WARNING_EMAIL_PAGE_ID,'),
		'recurring_payment_job.php' => array('pg_order_mail_lang', "pg_tr_email(get_page_content(\$recurring_profile['recurring_profile_disabled_email_page_id'],"),
	) as $file => $call) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
		pg_assert_true(preg_match('~' . $call[0] . '\((?:(?!\bemail\().)*?' . preg_quote($call[1], '~') . '~s', $source) === 1, $file);
	}

	$page = '<html lang="de"><body><a href="/shop">Laden</a></body></html>';

	foreach (array('de' => '/shop', 'en' => '/en/shop') as $language => $address) {
		// Whom the affiliate's and the member's mail finds by an order.
		$shop = array('order' => \pg_outside_mail_shop\order_in($language === 'de' ? '' : $language));
		$body = \pg_outside_mail_shop\run($shop, 'tr', 'pg_outside_mail_lang', array(array('contact_id' => 9), function () use ($page) {
			return \pg_outside_mail_shop\pg_tr_email($page);
		}))['answer'];
		pg_assert_contains('href="' . $address . '"', $body, 'affiliate, member');

		// The subscription's order, or the site's own language without one.
		$body = \pg_outside_mail_shop\run(array(), ($language === 'de') ? '' : $language, 'pg_site_lang', array(function () use ($page) {
			return \pg_outside_mail_shop\pg_tr_email($page);
		}, true))['answer'];
		pg_assert_contains('href="' . $address . '"', $body, 'subscription');
	}
}

// "Confirm your subscription", and the page its link opens.
function test_outside_mail_subscription()
{
	$url = 'https://shop.example.com/pinegrap/confirm_subscription.php?c=9';
	$send = function (array $shop, $request, $url) {
		return \pg_outside_mail_shop\run($shop, $request, 'pg_fs_send_confirmation', array('anna@example.com', $url, null, '', 0, 9));
	};
	$subject = function ($language) {
		return pg_tr_hold_language($language, function () { return lang('Confirm your subscription'); });
	};

	$shop = $send(array(), '', $url);
	pg_assert_same($subject('de'), $shop['mails'][0]['subject'], 'the site\'s own page');
	pg_assert_contains($url . "\n", $shop['mails'][0]['body']);
	pg_assert_same(array('contact_id' => 9, 'email' => 'anna@example.com', 'language' => ''), $shop['person']);

	$mail = $send(array(), 'en', $url . '&pg_lang=en')['mails'][0];
	pg_assert_same('Confirm your subscription', $mail['subject'], 'a translated page');
	pg_assert_same(1, substr_count($mail['body'], 'pg_lang='), 'the link names its language once');

	$mail = $send(array('order' => \pg_outside_mail_shop\order_in('ar')), '', $url)['mails'][0];
	pg_assert_contains($url . "&pg_lang=ar\n", $mail['body'], 'the page opens in the reader\'s language');

	$mail = $send(array('source' => 'fr', 'served' => array()), '', $url)['mails'][0];
	pg_assert_same($subject('fr'), $mail['subject'], 'a site of one language');
	pg_assert_contains($url . "\n", $mail['body']);

	pg_assert_contains('(int) $form_id, (int) $contact_id)', pg_test_function_source('pg_fs_hold_submission'));
}

// Import Users has one builder of "New Account": a French site's customers
// read French, whatever panel the file was imported from.
function test_outside_mail_import_users()
{
	$import = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/import_users.php');
	pg_assert_contains('pg_user_new_account_mail($user_id,', $import);
	pg_assert_false(strpos($import, "lang('New Account')"), 'no wording of its own');

	$source = pg_test_function_source('pg_user_new_account_mail');
	pg_assert_true(preg_match('~\$panel \? pg_staff_lang\(\$build\) : pg_site_lang\(\$build\)~', $source) === 1);
	pg_assert_same('fr', pg_tr_hold_language('tr', function () {
		$GLOBALS['pg_outside_shop'] = array('source' => 'fr', 'served' => array());

		return \pg_outside_mail_shop\pg_site_lang('pg_tr_language');
	}));
}

// Both mails of the affiliate sign-up are built in the applicant's language,
// and the page the form was sent from comes first.
function test_outside_mail_affiliate_sign_up()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/affiliate_sign_up_form.php');

	pg_assert_contains("'language' => pg_tr_language())", $source);
	pg_assert_contains('pg_auto_campaign_renderer_language();', $source);

	foreach (array('Affiliate Sign Up Confirmation', 'Welcome to the Affiliate Program') as $subject) {
		pg_assert_true(preg_match('~pg_outside_mail_lang\(\$affiliate, function \(\)[^{]*\{(?:(?!\bemail\().)*?lang\(\'' . $subject . '\'\)(?:(?!\bemail\().)*?\}\);~s', $source) === 1, $subject);
		pg_assert_same(0, preg_match('~\'subject\'\s*=>\s*lang\(\'' . $subject . '~', $source), $subject . ' is not worded in the send');
	}

	// The confirmation screen is drawn as a page: its language and direction
	// are written on the e-mail.
	pg_assert_contains('pg_tr_mail_html_lang($body, pg_tr_mail_language())', $source);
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
		'chat.php:pg_chat_site_offline_alert' => true,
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
		'includes/fn/order_completion.php:pg_order_complete_line_email_page' => true,
		'includes/erp/notify.php:erp_overdue_notify_customer' => true,
		'includes/erp/quotes.php:erp_quote_mail_send' => true,
		'includes/erp/mail.php:erp_mail_invoice_send' => true,
		'includes/erp/purchase_orders.php:erp_purchase_order_mail_send' => true,
		'includes/erp/receipt_paper.php:erp_receipt_mail_send' => true,
		'includes/erp/reconciliation.php:erp_reconciliation_send' => true,
		// Somebody's own words, or a message already built; lang() words a log line or a screen.
		'send_email_campaign.php' => true,
		'includes/fn/form_reply.php:pg_form_reply_send' => true,
		'email_campaign_job.php' => true,
		'includes/fn/mail.php:email' => true,
		'includes/fn/mail_queue.php:pg_mail_queue_run' => true,
		'includes/fn/comment_announce.php:pg_comment_announce_send_row' => true,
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
