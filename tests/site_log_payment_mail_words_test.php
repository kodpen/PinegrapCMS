<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Site Log lines of payments and e-mails carry no stored key or English
 * word: the payment method of a cancelled order and the kind of a bounce are
 * named as the panel names them, in the panel's language, whatever language
 * the visitor's page has.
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
 * The lines of a panel in $panel while the visitor's page is in $page. The
 * panel's language is a constant, so each pair takes a process of its own;
 * null where none can be started.
 */
function site_log_payment_mail_words_lines($panel, $page)
{
	if (!function_exists('exec') || (PHP_BINARY === '')) {
		return null;
	}

	$code = 'define("PG_FUNCTIONS_DIR", ' . var_export(PG_FUNCTIONS_DIR, true) . ');'
		. 'define("SOFTWARE_LANGUAGE", "' . $panel . '");'
		. 'foreach (array("lang_files", "software_languages", "lang", "translate", "payments", "payment_provider", "mail_bounces", "mail_bounce_report") as $module) {'
		. ' $file = PG_FUNCTIONS_DIR . "/includes/fn/" . $module . ".php"; if (is_file($file)) { require_once $file; } }'
		. 'echo json_encode(pg_tr_hold_language("' . $page . '", function () { return array('
		. 'pg_payment_provider_log_method(array("payment_method" => "Offline Payment")),'
		. 'pg_payment_provider_log_method(array("payment_method" => "PayTR")),'
		. 'pg_mail_bounce_stopped_line("a@example.test", "hard"),'
		. 'pg_mail_bounce_stopped_line("a@example.test", "complaint"),'
		. 'lang("Offline Payment")); }));';
	$out = array();
	exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($code) . ' 2>&1', $out);
	$lines = json_decode(implode("\n", $out), true);

	return is_array($lines) ? $lines : implode("\n", $out);
}

function test_site_log_payment_mail_words()
{
	$german = site_log_payment_mail_words_lines('de', 'es');

	if ($german === null) {
		return;
	}

	pg_assert_same(array(
		'Offline-Zahlung',
		'PayTR',
		'E-Mails an a@example.test sind gestoppt: Harter Bounce',
		'E-Mails an a@example.test sind gestoppt: Spam-Beschwerde',
		'Pago fuera de línea',
	), $german, 'a German panel, a Spanish page');

	pg_assert_same(array(
		'Çevrimdışı Ödeme',
		'PayTR',
		'a@example.test adresine e-posta gönderimi durduruldu: Kalıcı geri dönme',
		'a@example.test adresine e-posta gönderimi durduruldu: Spam şikâyeti',
	), array_slice((array) site_log_payment_mail_words_lines('tr', 'de'), 0, 4), 'a Turkish panel, a German page');
}

// One line of an order that waits again, one of an unclear payment and one
// of a mail that did not go: written in German, Spanish and French panels.
function test_site_log_payment_mail_lines_in_every_pack()
{
	foreach (array(
		'Order (#{var:1}) waits for its payment again: Payment Received was taken back.',
		'Order (#{var:1}) waits for its payment again: its invoice is no longer paid.',
		'{var:1} did not answer the payment of order #{var:2} ({var:3}): the money may have been taken. Look for the payment on {var:1}\'s own screen before the customer pays again.',
		'The payment of order #{var:1} got no clear answer from {var:2}: the money may have been taken. Look for the payment on {var:2}\'s own screen before the customer pays again.',
		'Order #{var:1}: its payment was not refunded by itself. {var:2}',
		'Order #{var:1} was already paid by payment {var:2}, whose result had not reached the store: it was not charged again.',
		'Order #{var:1} was restored, but the e-mail that tells the customer could not be sent.',
		'Order (#{var:1}) was paid: receipt #{var:2} was written into {var:3} automatically.',
	) as $line) {
		foreach (array('tr', 'de', 'es', 'fr') as $code) {
			pg_assert_true(lang(array('string' => $line, 'language' => $code, 'if_known' => true)) !== null, $code . ': ' . $line);
		}
	}
}
