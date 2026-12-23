<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the site's e-mails as the person who gets them reads them: the
 * name shown as the sender, the look on a phone and in a dark mail program,
 * the text part and the first line.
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
 * The array of every email(array(…)) call in the product, "file:line" => text.
 *
 * @return array
 */
function site_mails_as_read_calls()
{
	$calls = array();
	$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR, FilesystemIterator::SKIP_DOTS));

	foreach ($files as $file) {
		$path = str_replace('\\', '/', (string) $file);

		if ((substr($path, -4) !== '.php') || preg_match('#/(vendor|phpmailer)/#i', $path)) {
			continue;
		}

		$source = (string) file_get_contents($path);

		if (!preg_match_all('/(?<![\w>$:])email\(\s*(?:array\(|\[)/', $source, $found, PREG_OFFSET_CAPTURE)) {
			continue;
		}

		foreach ($found[0] as $match) {
			$start = $match[1];
			$depth = 0;
			$length = strlen($source);

			for ($at = $start + 5; $at < $length; $at++) {
				$depth += ($source[$at] === '(') ? 1 : (($source[$at] === ')') ? -1 : 0);

				if ($depth === 0) {
					break;
				}
			}

			$calls[substr($path, strlen(PG_FUNCTIONS_DIR) + 1) . ':' . (substr_count($source, "\n", 0, $start) + 1)] = substr($source, $start, $at - $start + 1);
		}
	}

	return $calls;
}

// Without from_name a list of mails shows the bare address as the sender.
// The two of application_jurors.php are known and still to be named.
function test_site_mails_name_their_sender()
{
	$calls = site_mails_as_read_calls();
	$nameless = array();

	foreach ($calls as $place => $call) {
		if ((strpos($call, "'from_name'") === false) && (strpos($place, 'application_jurors.php:') === false)) {
			$nameless[] = $place;
		}
	}

	pg_assert_true(count($calls) > 60, 'the calls are found');
	pg_assert_same(array(), $nameless, 'every e-mail names its sender');
}

// A page drawn for an e-mail has no cookie notice: it lay over the message,
// and its cookie list was the longest part of the plain text.
function test_site_mails_pages_carry_no_cookie_notice()
{
	pg_assert_false(pg_consent_without_notice(), 'a page for a visitor');
	pg_assert_true(pg_consent_without_notice(function () {
		return pg_consent_without_notice();
	}), 'a page for a mail');
	pg_assert_same('<body></body>', pg_consent_without_notice(function () {
		return pg_consent_inject('<body></body>');
	}), 'nothing is added');
	pg_assert_true(pg_staff_lang(function () {
		return pg_consent_without_notice();
	}), 'a staff notice built from a page');

	try {
		pg_consent_without_notice(function () {
			throw new Exception('stopped');
		});
	} catch (Exception $e) {
	}

	pg_assert_false(pg_consent_without_notice(), 'let go when the builder throws');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/affiliate_sign_up_form.php');
	pg_assert_same(1, preg_match('/pg_consent_without_notice\(function \(\) \{\s+return get_affiliate_sign_up_confirmation_screen\(true\);/', $source), 'the applicant\'s confirmation');
}

// Eleven table cells in one row were 470 px wide on a 390 px phone: 9 and 10,
// the happiest answers, were out of sight.
function test_site_mails_survey_buttons_wrap()
{
	$html = pg_feedback_mail_html(PG_FEEDBACK_NPS, 'Q', 'C', array('scores' => array_fill(0, 11, 'https://example.com/')));

	pg_assert_false(strpos($html, '<td') !== false, 'no single row of cells');
	pg_assert_same(10, substr_count($html, '</a> <a '), 'a space to break the row at');
}

function test_site_mails_long_request_address_wraps()
{
	$html = pg_waf_ban_notice_email_html(array('subject' => '192.0.2.1', 'ip' => '192.0.2.1', 'minutes' => 60, 'rule' => 'sqli'),
		array(array('when' => 0, 'method' => 'GET', 'url' => '/' . str_repeat('a', 200), 'hits' => 1, 'rule' => 'sqli')), 'https://example.com/');

	pg_assert_contains('word-break: break-all;">/aaa', $html, 'the request\'s address breaks');
}

function test_site_mails_form_subject_never_empty()
{
	pg_assert_same('Thanks, Ada', pg_cf_form_mail_subject('Thanks, Ada', 'Contact Us'), 'the page\'s own subject');
	pg_assert_same('Contact Us', pg_cf_form_mail_subject('', 'Contact Us'), 'left empty');
	pg_assert_same('Contact Us', pg_cf_form_mail_subject(" \n", ' Contact Us '), 'only empty fields');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/form_mails.php');
	pg_assert_same(2, substr_count($source, "'subject' => pg_cf_form_mail_subject("), 'the sender\'s and the staff\'s');
}
