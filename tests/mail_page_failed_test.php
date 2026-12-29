<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for an e-mail whose page throws while it is drawn (custom PHP on the
 * page that no longer runs): it is left out and named in the Site Log once a
 * day, and the job, the order or the campaigns it belongs to go on.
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

/** The source of a file, or of one of its functions, without comments. */
function _mail_page_failed_source($file, $function = '')
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);

	if ($function === '') {
		return $source;
	}

	$start = strpos($source, "\nfunction " . $function . '(');
	pg_assert_true($start !== false, $function . '() found');

	return substr($source, (int) $start, strpos($source, "\n}", (int) $start) - (int) $start);
}

// PHP code that ends in an Error, not in an exception, stopped every
// campaign of the pass, at every tick.
function test_mail_page_drawn_catches_a_php_error()
{
	$level = ob_get_level();
	$drawn = pg_mail_page_drawn(function () {
		ob_start();
		pg_test_function_that_is_not_there();
	});

	pg_assert_same('', $drawn['html']);
	pg_assert_true(strpos($drawn['error'], 'pg_test_function_that_is_not_there') !== false, 'the error is told');
	pg_assert_same($level, ob_get_level(), 'the buffers it opened are closed');
	pg_assert_false(pg_error_throws(), 'the next error is a screen again');
}

function test_mail_page_failure_is_logged_once_a_day()
{
	$code = 'define("PG_FUNCTIONS_DIR", ' . var_export(PG_FUNCTIONS_DIR, true) . ');'
		. '$GLOBALS["log"] = array();'
		. 'function e($t) { return addslashes($t); }'
		. 'function pg_log_lang($t) { return str_replace(array("{var:1}", "{var:2}"), $t["vars"], $t["string"]); }'
		. 'function db_value($sql) { foreach ($GLOBALS["log"] as $l) { if (strpos($sql, "\'" . addslashes($l) . "\'") !== false) { return 1; } } return ""; }'
		. 'function log_activity($t, $u = "") { $GLOBALS["log"][] = $t; }'
		. 'function pg_mail_page_drawn($draw) { try { return array("html" => $draw(), "error" => ""); } catch (Throwable $e) { return array("html" => "", "error" => $e->getMessage()); } }'
		. 'require PG_FUNCTIONS_DIR . "/includes/fn/mail_page_failed.php";'
		. '$bad = function () { throw new Error("it\'s gone"); };'
		. 'echo json_encode(array(pg_mail_page_body("Welcome", $bad), pg_mail_page_body("Welcome", $bad), pg_mail_page_body("Bye", $bad), pg_mail_page_body("Welcome", function () { return ""; }), $GLOBALS["log"]));';

	$out = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($code) . ' 2>&1');

	pg_assert_same(array(
		null, null, null, '',
		array(
			"The page of an e-mail (Welcome) could not be drawn: it's gone",
			"The page of an e-mail (Bye) could not be drawn: it's gone",
		),
	), json_decode($out, true), $out);
}

function test_mail_page_failure_of_an_automatic_campaign_is_logged_once_a_day()
{
	$source = _mail_page_failed_source('includes/fn/mail.php', 'pg_auto_campaigns_write');

	foreach (array('because the page it sends has been deleted', 'because the page it sends could not be drawn') as $line) {
		$at = strpos($source, $line);
		$from = strrpos(substr($source, 0, (int) $at), "\n");
		pg_assert_true(($at !== false) && (strpos(substr($source, $from, $at - $from), 'pg_mail_page_failed_log(') !== false), $line);
	}
}

// The member is not marked as warned, so the warning goes once the page is mended.
function test_mail_page_failure_leaves_out_one_member_of_the_warnings()
{
	$source = _mail_page_failed_source('membership_job.php');
	$drawn = strpos($source, 'pg_mail_page_body(MEMBERSHIP_EXPIRATION_WARNING_EMAIL_SUBJECT');
	$send = strpos($source, '$sent = email(array(');

	pg_assert_true(($drawn !== false) && ($drawn < strpos($source, 'get_page_content(MEMBERSHIP_EXPIRATION_WARNING_EMAIL_PAGE_ID')), 'the warning draws its page this way');
	pg_assert_same(1, preg_match('/if \(\$body === null\) \{\s*continue;/', substr($source, (int) $drawn, $send - (int) $drawn)), 'the job goes on with the next member');
}

function test_mail_page_failure_leaves_out_one_ended_profile()
{
	$source = _mail_page_failed_source('recurring_payment_job.php');
	$drawn = strpos($source, "pg_mail_page_body((string) \$recurring_profile['recurring_profile_disabled_email_subject']");
	$send = strpos($source, '$sent = email(array(');

	pg_assert_true(($drawn !== false) && ($drawn < strpos($source, "get_page_content(\$recurring_profile['recurring_profile_disabled_email_page_id']")), 'the e-mail draws its page this way');
	pg_assert_same(1, preg_match('/if \(\$body === null\) \{\s*continue;/', substr($source, (int) $drawn, $send - (int) $drawn)), 'the job goes on with the next profile');
}

// The page is drawn after the card was charged and the order written: an
// error there left out the later steps and stopped the renewals after it.
function test_mail_page_failure_never_ends_an_order()
{
	foreach (array(
		'pg_order_complete_receipt'           => 1,
		'pg_order_complete_line_gift_cards'   => 1,
		'pg_order_complete_line_form_create'  => 2,
		'pg_order_complete_line_email_page'   => 1,
		'pg_order_complete_rewards'           => 1,
	) as $name => $pages) {
		$source = _mail_page_failed_source('includes/fn/order_completion.php', $name);

		pg_assert_same($pages, substr_count($source, 'get_page_content('), $name . '() draws its pages');
		pg_assert_same($pages, preg_match_all('/pg_mail_page_body\((?:(?!pg_mail_page_body\().)*?get_page_content\(/s', $source), $name . '() draws each of them this way');
		pg_assert_true((strpos($source, '$body === null') !== false) || (strpos($source, '$body !== null') !== false), $name . '() looks whether it was drawn');
	}

	// The buyer still gets a receipt and the recipient the card's code.
	$receipt = _mail_page_failed_source('includes/fn/order_completion.php', 'pg_order_complete_receipt');
	pg_assert_same(1, preg_match('/if \(\$body === null\) \{\s*\$format = \'plain_text\';/', $receipt), 'the receipt goes out as plain text');
	$cards = _mail_page_failed_source('includes/fn/order_completion.php', 'pg_order_complete_line_gift_cards');
	pg_assert_same(1, preg_match('/if \(\$body === null\) \{\s*\$line = pg_order_gift_card_email_line\(\$line, false\);/', $cards), 'the gift card goes out as plain text');
}
