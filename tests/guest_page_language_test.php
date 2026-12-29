<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A page only somebody outside the panel opens, by a mailed link, draws in
 * the language of its address where it has one, otherwise in the site's
 * language (pg_guest_page_language()). The lists below name every script a
 * link with a token opens: a new one belongs on one of them.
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

/**
 * The pages, each with where it takes the language: 'first' right after
 * init.php, 'later' once it knows who opens it.
 *
 * @return array
 */
function guest_page_language_test_pages()
{
	return array(
		'application_fix.php'         => 'first',
		'application_juror.php'       => 'first',
		'cart_quote.php'              => 'first',
		'confirm_account_address.php' => 'first',
		'confirm_email_address.php'   => 'first',
		'confirm_membership.php'      => 'first',
		'confirm_sign_up.php'         => 'first',
		'confirm_subscription.php'    => 'first',
		'erp_accountant_download.php' => 'first',
		'erp_quote.php'               => 'first',
		'feedback.php'                => 'first',
		'launch_summary.php'          => 'first',
		'open_paid_form.php'          => 'first',
		'payment_return.php'          => 'first',
		'privacy_download.php'        => 'first',
		'proof.php'                   => 'first',
		'subscription_card.php'       => 'first',
		'withdraw.php'                => 'first',
		'workspace_approval.php'      => 'first',
		'workspace_guest.php'         => 'first',
		'workspace_share.php'         => 'first',
		// The invoice itself keeps the language it is printed in.
		'erp_invoice.php'             => 'later',
		// The staff viewer and a link for the team stay in the panel's.
		'prototype.php'               => 'later',
		'prototype_comment.php'       => 'later',
		// Without a recipient's code it is the staff's preview.
		'view_email_campaign.php'     => 'later',
	);
}

/**
 * Pages of this kind that do not call the helper yet.
 *
 * @return string[]
 */
function guest_page_language_test_to_do()
{
	return array();
}

/**
 * Scripts a link with a token or the firewall's sensitive allowance names
 * that are no such page, with the reason.
 *
 * @return array
 */
function guest_page_language_test_others()
{
	$site = 'reached from the site or My Account too: it speaks as the site\'s pages do';
	$action = 'answers a form or a script of a page of the site';
	$panel = 'opened by the staff';
	$machine = 'read by a program';

	return array(
		'booking_manage.php' => $site, 'tickets.php' => $site, 'volunteer.php' => $site, 'volunteer_certificate.php' => $site,
		'certificate.php' => $site, 'privacy_request.php' => $site, 'email_preferences.php' => $site, 'queue.php' => $site,
		'book_with.php' => $site, 'track_shipment.php' => $site, 'reset_password.php' => $site, 'legal_document.php' => $site,
		'support_request.php' => $site, 'index.php' => $site, 'membership_entrance.php' => $site, 'registration_entrance.php' => $site,
		'forgot_password.php' => $site, 'kiosk.php' => $site, 'logout.php' => $site,
		'custom_form.php' => $action, 'cart_action.php' => $action, 'add_to_cart.php' => $action,
		'submit_order.php' => $action, 'get_express_order.php' => $action, 'email_a_friend.php' => $action, 'add_comment.php' => $action,
		'cancel_order.php' => $action, 'retrieve_order.php' => $action, 'order_history_retrieve_order.php' => $action,
		'reorder.php' => $action, 'address_suggest.php' => $action, 'comment_like.php' => $action, 'comment_own.php' => $action, 'record_like.php' => $action,
		'course_action.php' => $action, 'passkey.php' => $action, 'sms_code.php' => $action, 'stock_notify.php' => $action,
		'wishlist.php' => $action, 'get_set_password.php' => $action,
		'volunteer_check_in.php' => $panel,
		'api.php' => $machine, 'router.php' => $machine, 'update_search_index.php' => $machine, 'workspace_ical.php' => $machine,
	);
}

// Every page of the list takes the language before its first word.
function test_guest_page_language_every_page_calls_the_helper()
{
	foreach (guest_page_language_test_pages() as $page => $where) {
		$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $page);
		$call = strpos($source, 'pg_guest_page_language(');

		pg_assert_true($call !== false, $page . ' takes the language');

		if ($where !== 'first') {
			continue;
		}

		pg_assert_true(preg_match('~include\(\'init\.php\'\);\s*pg_guest_page_language\(\);~', $source) === 1, $page . ' takes it right after init.php');
	}

	foreach (guest_page_language_test_to_do() as $page) {
		pg_assert_false(strpos(pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $page), 'pg_guest_page_language('), $page . ' is done: move it to the list of pages');
	}
}

// A script that reads a token out of its address and asks for no sign-in is
// on one of the lists.
function test_guest_page_language_no_page_is_forgotten()
{
	$known = array_merge(
		array_keys(guest_page_language_test_pages()),
		guest_page_language_test_to_do(),
		array_keys(guest_page_language_test_others()));
	$forgotten = array_diff(waf_sensitive_scripts(), $known);

	foreach (glob(PG_FUNCTIONS_DIR . '/*.php') as $path) {
		$source = pg_test_read_source($path);

		if ((preg_match('~\$_(?:GET|POST|REQUEST)\[[\'"](?:t|token|link)[\'"]\]~', $source) === 1)
			&& (preg_match('~\bvalidate_(?:user|[a-z_]*access)\(~', $source) !== 1)
			&& !in_array(basename($path), $known, true)) {
			$forgotten[] = basename($path);
		}
	}

	// The firewall names two scripts that are not there any more.
	$forgotten = array_filter(array_unique($forgotten), function ($page) {
		return is_file(PG_FUNCTIONS_DIR . '/' . $page);
	});

	pg_assert_same(array(), array_values($forgotten), 'scripts to put on a list');
	pg_assert_same(array(), array_values(array_filter($known, function ($page) {
		return !is_file(PG_FUNCTIONS_DIR . '/' . $page);
	})), 'a page that is gone leaves the lists');
}

/**
 * Runs the helper in a process of its own, where FRONTEND_LANGUAGE can be
 * defined, on a site in $site with a panel in $panel.
 *
 * @param string $site
 * @param string $panel
 * @return array|null null where a process cannot be started
 */
function guest_page_language_test_run($site, $panel)
{
	if (!function_exists('exec')) {
		return null;
	}

	$code = '
		error_reporting(E_ALL);
		set_error_handler(function ($no, $message) { throw new ErrorException($message); });
		define("PG_FUNCTIONS_DIR", $argv[1]);
		define("SOFTWARE_LANGUAGE", $argv[3]);
		define("TRANSLATION_SOURCE_LANGUAGE", $argv[2]);
		require PG_FUNCTIONS_DIR . "/functions.php";
		$out = array("returned" => pg_guest_page_language());
		$out["again"] = pg_guest_page_language();
		$out["word"] = lang("Approved");
		$out["code"] = lang(array("info" => ""));
		$out["attrs"] = pg_guest_page_html_attrs();
		$out["log"] = pg_log_lang(array("string" => "Approved"));
		$out["staff"] = pg_staff_lang(function () { return lang("Approved"); });
		$out["after"] = lang("Approved");
		$out["active"] = pg_tr_active();
		echo json_encode($out);';
	$lines = array();
	$status = 1;

	exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($code) . ' -- ' . escapeshellarg(PG_FUNCTIONS_DIR)
		. ' ' . escapeshellarg($site) . ' ' . escapeshellarg($panel) . ' 2>&1', $lines, $status);

	$out = json_decode(implode("\n", $lines), true);

	pg_assert_true(($status === 0) && is_array($out), 'the helper ran: ' . implode(' ', $lines));

	return is_array($out) ? $out : null;
}

// The page speaks the site's language, what it writes for the staff the
// panel's; the page is not taken for a translated one.
function test_guest_page_language_the_site_and_the_staff()
{
	$sites = array(
		'de' => array('tr', ' lang="de"'),
		'fr' => array('tr', ' lang="fr"'),
		'en' => array('tr', ' lang="en"'),
		'tr' => array('en', ' lang="tr"'),
	);

	foreach ($sites as $site => $case) {
		$out = guest_page_language_test_run($site, $case[0]);

		if ($out === null) {
			return;
		}

		$site_word = lang(array('string' => 'Approved', 'language' => $site));
		$panel_word = lang(array('string' => 'Approved', 'language' => $case[0]));

		pg_assert_true($site_word !== $panel_word, $site . ': the two words differ');
		pg_assert_same($site, $out['returned'], $site . ': the site\'s language is taken');
		pg_assert_same($site, $out['again'], $site . ': a second call changes nothing');
		pg_assert_same($site_word, $out['word'], $site . ': the page\'s word');
		pg_assert_same($case[1], $out['attrs'], $site . ': lang without a direction');
		pg_assert_same($panel_word, $out['log'], $site . ': a trail line');
		pg_assert_same($panel_word, $out['staff'], $site . ': a text for the staff');
		pg_assert_same($site_word, $out['after'], $site . ': the page goes on in its own');
		pg_assert_false($out['active'], $site . ': no translated page');
	}
}

// A language written from right to left, with no pack of its own: the page
// says so and its words fall back as lang() does.
function test_guest_page_language_right_to_left()
{
	$out = guest_page_language_test_run('ar', 'tr');

	if ($out !== null) {
		pg_assert_same(' lang="ar" dir="rtl"', $out['attrs']);
		pg_assert_same(lang(array('string' => 'Approved', 'language' => 'ar')), $out['word'], 'the fallback of lang()');
	}

	pg_assert_same(' lang="he" dir="rtl"', pg_guest_page_html_attrs('he'));
	pg_assert_same(' lang="fa" dir="rtl"', pg_guest_page_html_attrs('fa'));
	pg_assert_same(' lang="de"', pg_guest_page_html_attrs('de'));
	pg_assert_same(' lang="en"', pg_guest_page_html_attrs(''), 'no language named');
	pg_assert_same(' lang="&quot;x"', pg_guest_page_html_attrs('"x'), 'written into an attribute');
}

/**
 * The guest pages output_header_secure() draws.
 *
 * @return string[]
 */
function guest_page_language_test_secure_pages()
{
	return array(
		'application_juror.php',
		'confirm_account_address.php',
		'confirm_email_address.php',
		'confirm_membership.php',
		'confirm_sign_up.php',
		'confirm_subscription.php',
		'erp_invoice.php',
		'feedback.php',
		'launch_summary.php',
		'open_paid_form.php',
		'privacy_download.php',
		'subscription_card.php',
	);
}

/**
 * The head output_header_secure() prints on a site, in another process.
 *
 * @param string $site  the site's language
 * @param string $panel the software's language
 * @param bool   $guest true for a guest's page, false for a screen of the staff
 * @return string|null null where no process can be started
 */
function guest_page_language_test_secure_head($site, $panel, $guest)
{
	if (!function_exists('exec')) {
		return null;
	}

	$code = '
		error_reporting(E_ALL);
		set_error_handler(function ($no, $message) { throw new ErrorException($message); }, E_ALL);
		define("PG_FUNCTIONS_DIR", $argv[1]);
		define("SOFTWARE_LANGUAGE", $argv[3]);
		define("TRANSLATION_SOURCE_LANGUAGE", $argv[2]);
		define("OUTPUT_PATH", "/");
		define("PATH", "/");
		define("OUTPUT_SOFTWARE_DIRECTORY", "pinegrap");
		define("SOFTWARE_DIRECTORY", "pinegrap");
		define("HOSTNAME", "shop.example");
		$_SERVER["SCRIPT_NAME"] = "/pinegrap/feedback.php";
		require PG_FUNCTIONS_DIR . "/functions.php";
		if ($argv[4] === "1") { pg_guest_page_language(); }
		echo output_header_secure();';
	$lines = array();
	$status = 1;

	exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($code) . ' -- ' . escapeshellarg(PG_FUNCTIONS_DIR)
		. ' ' . escapeshellarg($site) . ' ' . escapeshellarg($panel) . ' ' . ($guest ? '1' : '0') . ' 2>&1', $lines, $status);

	$out = implode("\n", $lines);

	pg_assert_true(($status === 0) && (strpos($out, '<html') !== false), 'the head was printed: ' . substr($out, 0, 400));

	return $out;
}

// The secure frame says the language of its texts and their direction, and
// turns round what the panel's sheet places by one side.
function test_guest_page_language_secure_frame_says_its_direction()
{
	$cases = array(
		array('ar', 'tr', true, ' lang="ar" dir="rtl"'),
		array('he', 'en', true, ' lang="he" dir="rtl"'),
		array('de', 'tr', true, ' lang="de"'),
		array('en', 'tr', true, ' lang="en"'),
		// A screen of the staff keeps the software's language and its side.
		array('ar', 'tr', false, ' lang="tr"'),
		array('ar', 'en', false, ' lang="en"'),
	);

	foreach ($cases as $case) {
		$head = guest_page_language_test_secure_head($case[0], $case[1], $case[2]);

		if ($head === null) {
			return;
		}

		$name = $case[0] . ' site, ' . $case[1] . ' panel, ' . ($case[2] ? 'guest' : 'staff');
		$rtl = (strpos($case[3], 'rtl') !== false);

		preg_match('/<html\b[^>]*>/', $head, $match);
		pg_assert_same('<html' . $case[3] . ' data-bs-theme="light">', $match[0], $name);
		pg_assert_same($rtl ? 1 : 0, substr_count($head, '/pinegrap/assets/css/secure_rtl.css?v='), $name . ': the sheet that turns the page round');
	}
}

// The sheet comes after the panel's, whose rules it answers.
function test_guest_page_language_secure_frame_sheet_order()
{
	$head = guest_page_language_test_secure_head('ar', 'tr', true);

	if ($head === null) {
		return;
	}

	pg_assert_true(strrpos($head, 'rel="stylesheet"') < strpos($head, 'secure_rtl.css'), 'the last sheet of the head');
}

function test_guest_page_language_secure_frame_pages()
{
	$pages = guest_page_language_test_pages();

	foreach (guest_page_language_test_secure_pages() as $page) {
		pg_assert_true(isset($pages[$page]), $page . ' is in the list of guest pages');
		pg_assert_contains('output_header_secure(', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $page), $page . ' is drawn by the frame');
	}
}

// A page opened in one of the site's other languages keeps it.
function test_guest_page_language_the_address_wins()
{
	$other = (pg_tr_source_language() === 'de') ? 'fr' : 'de';

	pg_assert_same($other, pg_tr_hold_language($other, 'pg_guest_page_language'));
	pg_assert_same(' lang="' . $other . '"', pg_tr_hold_language($other, 'pg_guest_page_html_attrs'));
}

// The shells these pages print carry the direction with the language.
function test_guest_page_language_shells_carry_the_direction()
{
	foreach (array('workspace_approval.php', 'workspace_guest.php', 'cart_quote.php', 'erp_quote.php', 'erp_accountant_download.php',
		'includes/workspace/share_links.php', 'includes/workspace/share_links_board.php', 'includes/fn/prototype.php',
		'includes/fn/prototype_links.php', 'includes/fn/prototype_phone_view.php') as $path) {
		$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $path);

		pg_assert_true(preg_match('~<html\s+lang=~', $source) !== 1, $path . ' writes no lang without its direction');
		pg_assert_contains('<html\' . pg_guest_page_html_attrs(', $source, $path);
	}

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/prototype.php');
	pg_assert_contains('<html lang="ar" dir="rtl">', pg_proto_note_html('x', 'ar'));
	pg_assert_contains('<html lang="en">', pg_proto_note_html('x', ''));
}

// A prototype link opened by an outsider, and one kept for the team.
function test_guest_page_language_prototype_link()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/prototype_links.php');

	pg_assert_true(pg_proto_link_for_guest(array('audience' => 'anyone')));
	pg_assert_true(pg_proto_link_for_guest(null), 'a link nobody made is answered to a guest');
	pg_assert_false(pg_proto_link_for_guest(array('audience' => 'team')));

	// The viewer's own addresses keep the language the link was opened in, and
	// so does the door a comment and an answer go through: the receipt mailed
	// from there is in the page's language.
	$viewer = pg_test_read_source(PG_FUNCTIONS_DIR . '/prototype.php');
	pg_assert_contains('$pg_proto_base = pg_tr_script_url(', $viewer);
	pg_assert_contains("pg_tr_script_url(PATH . SOFTWARE_DIRECTORY . '/prototype_comment.php')", $viewer);
}

// What a guest's answer writes for the staff is written in theirs, and the
// mails these places send to an outsider in the site's.
function test_guest_page_language_what_others_read()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/prototype_links.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/prototype_verdicts.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_request_link.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/membership_activation.php');

	foreach (array('pg_fs_confirm', 'pg_proto_link_password_try') as $function) {
		$source = pg_test_function_source($function);

		pg_assert_contains('log_activity(', $source, $function);
		pg_assert_contains('pg_log_lang(', $source, $function);
		pg_assert_true(preg_match('~(?<!_log_)(?<![a-z_])lang\(~', $source) !== 1, $function . ' writes its line in the panel\'s language');
	}

	pg_assert_contains('pg_site_lang(', pg_test_function_source('pg_membership_activation_send'), 'the mail speaks as the page its links open');

	$launch = pg_test_function_source('pg_launch_summary_folder_id');
	pg_assert_same(substr_count($launch, 'lang(\'From the customer\')'), 1, 'the folder\'s name is worded once');
	pg_assert_contains('pg_staff_lang(', $launch);

	$guests = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/guests.php');
	pg_assert_contains('ws_message_system($channel[\'id\'], pg_log_lang(array(\'string\' => \'{var:1} joined the conversation\'', $guests);

	$approvals = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/approval_guests.php');
	$own = (string) strstr($approvals, 'function ws_approval_guest_evaluate(');
	pg_assert_contains('pg_staff_lang(', substr($own, 0, 200));

	foreach (array('ws_approval_guest_view', 'ws_approval_guest_decide') as $function) {
		$body = (string) strstr($approvals, 'function ' . $function . '(');
		$body = substr($body, 0, (int) strpos($body, "\n}\n"));

		pg_assert_contains('ws_approval_guest_evaluate(', $body, $function);
		pg_assert_false(strpos($body, ' ws_approval_evaluate('), $function . ' settles a request in the staff\'s language');
	}

	pg_assert_contains('pg_site_lang(', pg_test_function_source('pg_proto_verdict_receipt'));
	pg_assert_contains('pg_tr_hold_language(pg_privacy_request_language(', pg_test_function_source('pg_privacy_link_resend'));
}

// A page opened in one of the site's other languages posts to itself and
// comes back to itself in that language.
function test_guest_page_language_own_addresses_keep_it()
{
	$fix = pg_test_read_source(PG_FUNCTIONS_DIR . '/application_fix.php');
	pg_assert_same(2, substr_count($fix, 'pg_tr_script_url($af_page . '), 'the correction page: its form and its redirect');
	pg_assert_same(2, substr_count($fix, '$af_page . \''), 'no address of it without the language');

	$quote = pg_test_read_source(PG_FUNCTIONS_DIR . '/erp_quote.php');
	pg_assert_same(3, substr_count($quote, 'pg_tr_script_url($self'), 'the quote: its form, its answers and its redirect');
	pg_assert_same(4, substr_count($quote, '$self'), 'no address of it without the language');

	$links = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/erp/quote_links.php');
	pg_assert_true(preg_match('~pg_staff_lang\(function \(\) use \(\$quote\) \{\s*return erp_alert_quote_signed\(~', $links) === 1, 'the bell writes the amount as the panel does');
}

// The percent sign stands where the words around it want it.
function test_guest_page_language_percent_sign()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/erp/money.php');

	pg_assert_same('%10', pg_tr_hold_language('tr', function () { return erp_percent_text(10); }));
	pg_assert_same('10%', pg_tr_hold_language('de', function () { return erp_percent_text(10); }));
}

// The staff's preview of a campaign has no recipient's code and stays in the
// panel's language; the language is taken before the first error page.
function test_guest_page_language_campaign_copy_of_a_recipient()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/view_email_campaign.php');
	$call = strpos($source, "if (\$_GET['r'] !== '') {\n    pg_guest_page_language();\n}");

	pg_assert_true(($call !== false) && ($call < strpos($source, 'output_error(')));
	pg_assert_same(1, substr_count($source, 'pg_guest_page_language('));
}
