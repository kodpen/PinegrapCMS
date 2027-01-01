<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The e-mails to the customer made at the completion of an order, and a
 * form's copy to its sender, speak the language the customer read the site
 * in, else the site's source language; the panel's language is left to the
 * staff's e-mail and the site log.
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
require_once(__DIR__ . '/helpers/php_run.php');

/**
 * Runs a script on a shop with a panel in one language, pages written in
 * $source and served in $second too. email() keeps what it is given in $sent.
 *
 * @param string $panel
 * @param string $source
 * @param string $second
 * @param string $script fills $out
 * @param string $page   the language of the visitor's page, '' for none
 * @return mixed pg_test_php_run()
 */
function order_completion_mails_language_test_run($panel, $source, $second, $script, $page = '')
{
	return pg_test_php_run('list($panel, $source, $second, $page) = ' . var_export(array($panel, $source, $second, $page), true) . ';' . <<<'PHP'

define('PG_FUNCTIONS_DIR', $pg_dir);
define('SOFTWARE_LANGUAGE', $panel);
define('TRANSLATION_READY', true);
define('TRANSLATION_SOURCE_LANGUAGE', $source);
define('TRANSLATION_PREFIXES', $second . '=' . $second);
define('ORGANIZATION_NAME', 'Shop');
define('EMAIL_ADDRESS', 'shop@example.com');
define('PATH', '/');
($page === '') || define('FRONTEND_LANGUAGE', $page);

$sent = array();
function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'); }
function e($text) { return addslashes((string) $text); }
function db_value($sql) { return ''; }
function db_item($sql) { return null; }
function db_items($sql)
{
	if (strpos($sql, 'FROM site_languages') !== false) {
		return array(array('code' => $GLOBALS['second'], 'label' => '', 'enabled' => '1', 'prefix' => $GLOBALS['second']));
	}

	return (strpos($sql, 'FROM page') !== false) ? array(array('page_id' => 7, 'page_name' => 'shop', 'page_home' => 'no')) : array();
}
function pg_schema_has($table, $column = '') { return true; }
function email($properties) { $GLOBALS['sent'][] = $properties; return true; }
function pg_whatsapp_form_message() {}
function pg_support_form_request() {}
function pg_cf_mail_links_context() {}
function pg_cf_mail_link_values() { return array(); }
function pg_cf_mail_links_in() { return false; }
function pg_cf_fill_mail_links($text) { return $text; }
function pg_cf_email_body_or_default($page_id, $body) { return $body; }
function pg_cf_is_field_list() { return false; }
function get_variable_submitted_form_data_for_content($page_id, $form_id, $content) { return $content; }
function pg_cf_new_account_email() { return 'ada@example.com'; }
function pg_cf_new_account_link() { return 'https://shop.example/set'; }
function pg_cf_new_account_link_mailed() { return false; }
function pg_form_account_link_mailed() {}
function pg_form_payment_ready() { return false; }
function pg_cf_new_account_for_submitter() { return true; }
function pg_form_account_note() { return null; }

PHP
	. pg_test_function_source('pg_cf_new_account_plain_text') . "\n"
	. pg_test_function_source('pg_cf_new_account_mailing') . "\n"
	. pg_test_function_source('pg_order_mail_lang') . <<<'PHP'

require $pg_dir . '/includes/fn/lang_files.php';
require $pg_dir . '/includes/fn/language_redirect.php';
require $pg_dir . '/includes/fn/lang.php';
require $pg_dir . '/includes/fn/translate.php';
require $pg_dir . '/includes/fn/order_completion.php';
require $pg_dir . '/includes/fn/form_mails.php';
$out = array();

PHP
	. $script . "\necho json_encode(\$out);");
}

// The words of a new account at the end of a form's two e-mails.
function test_order_completion_mails_language_form_copy()
{
	$script = <<<'PHP'
$settings = array_fill_keys(pg_cf_form_mails_columns(), '');
$settings = array('submitter_email' => 1, 'submitter_email_format' => 'plain_text', 'submitter_email_subject' => 'S',
	'administrator_email' => 1, 'administrator_email_format' => 'plain_text', 'administrator_email_subject' => 'A',
	'administrator_email_to_email_address' => 'staff@example.com') + $settings;
foreach (array(null, array('legal_acceptance' => null), array('legal_acceptance' => json_encode(array('types' => array(), 'pg_lang' => $second)))) as $order) {
	$sent = array();
	pg_cf_form_mails_send(7, 1, $settings, array('submitter_email_address' => 'ada@example.com') + (($order === null) ? array() : array('order' => $order)));
	$out[] = array(explode("\n", $sent[0]['body'])[4], explode("\n", $sent[1]['body'])[4], pg_tr_held_language());
}
PHP;
	$sender = array(
		'de' => 'Wir haben ein neues Konto für Sie auf unserer Website erstellt.',
		'en' => 'We have created a new account for you on our site.',
	);

	// A Turkish panel and a German shop, a German panel and an English shop.
	foreach (array(array('tr', 'de', 'en'), array('de', 'en', 'tr')) as $shop) {
		list($panel, $source, $second) = $shop;
		$sender['tr'] = lang(array('string' => 'We have created a new account for you on our site.', 'language' => 'tr'));
		$staff = lang(array('string' => 'A new account was created with this submission: {var:1}', 'vars' => array('ada@example.com'), 'language' => $panel));
		$run = order_completion_mails_language_test_run($panel, $source, $second, $script);

		if ($run === null) {
			return;
		}

		pg_assert_same(array(
			array($sender[$source], $staff, ''),
			array($sender[$source], $staff, ''),
			array($sender[$second], $staff, ''),
		), $run, $panel . ' panel, ' . $source . ' shop: the shop\'s own page, an order that keeps no language, one placed in ' . $second);
	}

	$run = order_completion_mails_language_test_run('tr', 'de', 'en', $script, 'en');
	pg_assert_same($sender['en'], $run[0][0] ?? null, 'sent from the page in English');
}

// A gift card's built-in text, and the line of the site log beside it.
function test_order_completion_mails_language_gift_card_and_log()
{
	$script = <<<'PHP'
$out = pg_tr_in_language(pg_order_complete_customer_language(array('legal_acceptance' => array('language' => $order))), function () {
	return pg_site_lang(function () {
		return array(
			strtok(pg_order_gift_card_email_line(array('gift_card_email_format' => 'html', 'gift_card_email_body' => ''), false)['gift_card_email_body'], "\n"),
			pg_log_lang(array('string' => 'Order was completed')));
	}, true);
});
PHP;

	foreach (array('' => 'Geschenkkarte', 'en' => 'Gift Card') as $order => $title) {
		$run = order_completion_mails_language_test_run('tr', 'de', 'en', '$order = ' . var_export((string) $order, true) . ";\n" . $script);
		$run === null || pg_assert_same(array($title, lang(array('string' => 'Order was completed', 'language' => 'tr'))), $run, 'an order in ' . (($order === '') ? 'de' : $order));
	}
}

// The site's own language has no directory: a link drawn while it is held
// stays at the root, one of another language goes into its directory.
function test_order_completion_mails_language_links()
{
	$run = order_completion_mails_language_test_run('tr', 'de', 'en', <<<'PHP'
pg_tr_load();
$link = function () { return pg_tr_email('<a href="/">H</a>'); };
$out = array(pg_site_lang($link), pg_tr_in_language('en', $link), $link());
PHP
	);

	$run === null || pg_assert_same(array('<a href="/">H</a>', '<a href="/en/">H</a>', '<a href="/">H</a>'), $run);
}

// Each builder of a customer's e-mail runs in that language, in the checkout,
// a payment service's message and a counter sale alike.
function test_order_completion_mails_language_builders()
{
	$held = '/pg_site_lang\(function \(\) use \([^)]*\) \{\s*';

	foreach (array(
		'pg_order_complete' => array('pg_order_complete_receipt(', 'pg_event_tickets_order_mail('),
		'pg_order_complete_lines' => array('pg_order_complete_line_gift_cards(', 'pg_order_complete_line_email_page('),
	) as $function => $builders) {
		foreach ($builders as $builder) {
			pg_assert_same(1, preg_match($held . preg_quote($builder, '/') . '/', pg_test_function_source($function)), $builder);
		}
	}

	foreach (array('pg_order_complete_rewards' => 'ECOMMERCE_REWARD_PROGRAM_EMAIL_SUBJECT)', 'pg_order_complete_line_form_create' => "pg_tr_text((string) \$custom_form_page['form_name'])") as $function => $inside) {
		pg_assert_same(1, preg_match('/list\(\$subject, \$body[^)]*\) = pg_site_lang\(function \(\)[^{]*\{.*?' . preg_quote($inside, '/') . '.*?\}, true\);.*?email\(array\(/s', pg_test_function_source($function)), $function);
	}

	pg_assert_contains("pg_log_lang(array('string' => 'E-mail Additional Page to Customer'))", pg_test_function_source('pg_order_complete_line_email_page'), 'the log names the page in the panel\'s language');
	pg_assert_contains('orders.legal_acceptance', pg_test_function_source('pg_form_payment_mark_paid'), 'the fee\'s order names the language');
	pg_assert_contains("'legal_acceptance' => \$record['legal_acceptance'] ?? null", pg_test_function_source('pg_cf_form_mails_send_for_record'));
}
