<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Plain-text e-mails in the site translation: a form's copy to its sender and
 * the header and footer of an order receipt are offered whole, drawn before the
 * fields are filled in, and keep their field names and lines.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/translate/store.php');
require_once(PG_FUNCTIONS_DIR . '/includes/translate/content.php');
require_once(PG_FUNCTIONS_DIR . '/includes/translate/engines.php');
require_once(__DIR__ . '/helpers/source_reader.php');

function translate_plain_text_mails_form($values = array())
{
	return $values + array('submitter_email' => '1', 'submitter_email_format' => 'plain_text',
		'submitter_email_body' => "Dear ^^Full Name^^,\r\n\r\nWe got your message.\r\n<https://example.com/?a=1&amp;b=2>");
}

function test_translate_plain_text_mails_form_body()
{
	$position = 4;
	$segments = pg_tr_form_mail_body_segments(translate_plain_text_mails_form(), $position);

	pg_assert_same(1, count($segments), 'one text, its lines kept');
	pg_assert_same('submitter_email_body', $segments[0]['field']);
	pg_assert_same("Dear ^^Full Name^^,\n\nWe got your message.\n<https://example.com/?a=1&amp;b=2>", $segments[0]['text'], 'not read as HTML');
	pg_assert_same(4, $segments[0]['position']);
	pg_assert_same(5, $position);

	// The hash the e-mail looks up is that of the body as it is stored.
	pg_assert_same(pg_tr_hash(pg_tr_normalize(translate_plain_text_mails_form()['submitter_email_body'], 'text'), 'text'), $segments[0]['hash']);

	// A changed body is another text: pending, not the old translation.
	$changed = pg_tr_form_mail_body_segments(translate_plain_text_mails_form(array('submitter_email_body' => 'Dear ^^Full Name^^, thank you.')), $position);
	pg_assert_true($changed[0]['hash'] !== $segments[0]['hash']);
}

function test_translate_plain_text_mails_only_what_is_sent()
{
	$position = 0;

	foreach (array('off' => array('submitter_email' => '0'), 'an HTML page' => array('submitter_email_format' => 'html'),
		'empty' => array('submitter_email_body' => ''), 'a field alone' => array('submitter_email_body' => '^^message^^')) as $case => $values) {
		pg_assert_same(array(), pg_tr_form_mail_body_segments(translate_plain_text_mails_form($values), $position), $case);
	}

	pg_assert_same(0, $position);
}

function test_translate_plain_text_mails_receipt()
{
	$row = array('order_receipt_email' => '1', 'order_receipt_email_subject' => 'Order Receipt #', 'order_receipt_email_format' => 'plain_text',
		'order_receipt_email_header' => "Thank you!\nYour order:", 'order_receipt_email_footer' => 'See you soon.');
	$position = 0;

	pg_assert_same(array('Order Receipt #', "Thank you!\nYour order:", 'See you soon.'), array_column(pg_tr_receipt_segments($row, $position), 'text'));
	pg_assert_same(array('Order Receipt #'), array_column(pg_tr_receipt_segments(array('order_receipt_email_format' => 'html') + $row, $position), 'text'), 'an HTML receipt is a page');
	pg_assert_same(array(), pg_tr_receipt_segments(array('order_receipt_email' => '0') + $row, $position), 'no receipt');
	pg_assert_same(array(), pg_tr_receipt_segments(null, $position), 'no checkout page');
}

// Whatever a form's owner named the field, and the marks of a block around it.
function test_translate_plain_text_mails_fields_survive()
{
	$source = '[[Dear ^^Full Name^^||Hello]], your e-mail is ^^E-posta adresiniz^^ (^^submitted_date^^%%d.m.Y%%).';
	$good = '[[Sayın ^^Full Name^^||Merhaba]], e-postanız ^^E-posta adresiniz^^ (^^submitted_date^^%%d.m.Y%%).';

	pg_assert_true(pg_tr_result_check($source, $good)['ok']);

	foreach (array(
		'a translated name' => str_replace('^^Full Name^^', '^^Ad Soyad^^', $good),
		'a lost field' => str_replace('^^E-posta adresiniz^^', 'adresinizdir', $good),
		'a lost mark' => str_replace(']]', '', $good),
		'a lost "or else"' => str_replace('||', ' ', $good),
		'a changed date format' => str_replace('d.m.Y', 'Y', $good),
	) as $case => $broken) {
		pg_assert_same('placeholders', pg_tr_result_check($source, $broken)['error'], $case);
	}

	pg_assert_true(pg_tr_result_check('a || b, see [[note]]', 'a veya b, nota bakın')['ok'], 'marks without a field are words');
}

// The engines are given the words alone, line by line.
function test_translate_plain_text_mails_engines()
{
	$text = "Dear ^^Full Name^^,\n\nWe got your message.";
	$pieces = pg_tr_runs_split($text, 'text');

	pg_assert_same(array('Dear', 'We got your message.'), pg_tr_runs_only($pieces));
	pg_assert_same("Sayın ^^Full Name^^,\n\nMesajınızı aldık.", pg_tr_runs_join($pieces, array('Sayın', 'Mesajınızı aldık.')));

	$sent = pg_tr_google_protect($text);
	pg_assert_contains('<span class="notranslate">^^Full Name^^</span>', $sent);
	pg_assert_true(strpos($sent, "\n") === false, 'a line break is a space in HTML');
	pg_assert_same($text, pg_tr_google_unprotect($sent));
	pg_assert_same($text, pg_tr_google_unprotect(str_replace('<br class="pg-line">', ' <br class="pg-line" /> ', $sent)), 'as the service may write it');
}

// Drawn as stored, before the link fields and the answers go in; the
// administrator's e-mail stays in the site's language.
function test_translate_plain_text_mails_drawn_before_the_fields()
{
	$mails = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/form_mails.php');
	$drawn = strpos($mails, '$submitter_email_body = (string) pg_tr_text($submitter_email_body);');

	pg_assert_true(($drawn !== false) && ($drawn < strpos($mails, 'pg_cf_email_body_or_default($page_id, $submitter_email_body, true)')));
	pg_assert_true(strpos($mails, 'pg_tr_text($administrator') === false);

	$orders = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/order_completion.php');
	pg_assert_contains("pg_tr_text((string) \$custom_form_page['submitter_email_body'])", $orders);
	pg_assert_contains('$header = pg_tr_text($header);', $orders);

	pg_assert_contains('pg_tr_receipt_segments(pg_order_checkout_page_row($page_id), $position)', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/translate/extract.php'));
}
