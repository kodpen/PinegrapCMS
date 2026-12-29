<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A shop for the tests of e-mails to people outside the panel: the product's
 * own functions, copied into a namespace of their own, where the database, the
 * page renderer and email() are stand-ins. What the copies call that stands
 * here answers from $GLOBALS['pg_outside_shop'], everything else is the
 * product's. Not a test file: a test requires it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

namespace pg_outside_mail_shop;

if (!\defined('PG_TEST_RUNNER')) {
	exit;
}

const ORGANIZATION_NAME = 'Beispiel & Co';
const EMAIL_ADDRESS = 'shop@example.com';
const HOSTNAME_SETTING = 'shop.example.com';
const URL_SCHEME = 'https://';
const SOFTWARE_DIRECTORY = 'pinegrap';

function defined($name)
{
	return \defined(__NAMESPACE__ . '\\' . $name) || \defined($name);
}

// The shop: its source language, the languages beside it, what it knows of
// the person.
function pg_tr_source_language() { return $GLOBALS['pg_outside_shop']['source']; }
function pg_tr_served_languages() { return $GLOBALS['pg_outside_shop']['served']; }
function pg_outside_mail_last_order(array $person)
{
	$GLOBALS['pg_outside_shop']['person'] = $person;

	return $GLOBALS['pg_outside_shop']['order'];
}
function pg_schema_has($table, $column = null) { return false; }
function pg_order_log_currency_symbol() { return $GLOBALS['pg_outside_shop']['symbol']; }
function pg_credit_balance($user_id) { return 1234567; }
function get_page_type_url($type) { return '/my-account'; }
function get_absolute_time($properties) { return lang('January') . ' ' . $properties['timestamp']; }
function db_item($sql) { return $GLOBALS['pg_outside_shop']['row']; }
function db_value($sql) { return $GLOBALS['pg_outside_shop']['row']['user_email']; }
function log_activity($text) { $GLOBALS['pg_outside_shop']['log'][] = $text; }
function pg_account_email_setting($type, $kind, $widget_id) { return array('widget_id' => 1, 'page_id' => 7, 'subject' => '', 'chosen' => 7); }

// The renderer draws the page in the language spoken when it is asked, once
// the request is known to have one (pg_auto_campaign_renderer_language()).
function pg_auto_campaign_renderer_language() { $GLOBALS['pg_outside_shop']['renderer'] = true; }
function get_page_content($page_id, $a = '', $b = '', $mode = 'preview', $email = false, $properties = array())
{
	$language = empty($GLOBALS['pg_outside_shop']['renderer']) ? 'none' : pg_tr_language();
	$GLOBALS['pg_outside_shop']['drawn'][] = $language;

	return '<html lang="' . $language . '"><body><a href="' . ($properties['account_email']['set_password_url'] ?? path() . 'shop') . '">' . lang('Set Password') . '</a></body></html>';
}
function pg_tr_text($text) { return $text; }
function pg_tr_render_db_texts($html) { return $html; }

// The addresses of the shop: its folder, its pages, and the directory of
// each language beside its own.
function path() { return $GLOBALS['pg_outside_shop']['path']; }
function pg_tr_load() { \pg_tr_load(); }
function pg_tr_language_row($code) { return null; }
function pg_tr_prefix_map() { return array_combine($GLOBALS['pg_outside_shop']['served'], $GLOBALS['pg_outside_shop']['served']); }
function pg_tr_page_names() { return array('my-account' => 1, 'set-password' => 2, 'shop' => 3); }
function pg_tr_path_is_file($rest) { return strpos($rest, SOFTWARE_DIRECTORY . '/') === 0; }
function pg_tr_files_read_ahead($walk) {}

// The tickets of an order: their page's address.
function pg_event_tickets_url($order_id) { return 'https://' . HOSTNAME_SETTING . '/tickets?o=' . $order_id; }

// What was sent, and the language the request spoke meanwhile.
function email($mail)
{
	$GLOBALS['pg_outside_shop']['mails'][] = $mail + array('request' => pg_tr_language());

	return true;
}

\pg_tr_load();

foreach (array(
	'pg_outside_mail_language', 'pg_outside_mail_lang', 'pg_outside_mail_account_lang', 'pg_site_lang', 'pg_auto_campaign_translated',
	'pg_order_base_money_text', 'pg_referral_mail_reward', 'pg_referral_mail_body',
	'pg_account_email_drawn', 'pg_account_email_body', 'pg_account_email_send_welcome', 'pg_account_email_reset_unsent', 'pg_account_email_send_reset',
	'pg_tr_script_url', 'pg_fs_send_confirmation',
	'pg_event_tickets_order_mail',
	'pg_tr_active', 'pg_tr_email', 'pg_tr_prefix', 'pg_tr_rewrite_links', 'pg_tr_rewrite_links_pass', 'pg_tr_rewrite_url', 'pg_tr_prefix_path',
) as $function) {
	// The site's folder is a constant: a shop in a folder needs its own. A
	// function handed over by name is looked up outside the namespace.
	eval('namespace ' . __NAMESPACE__ . '; ' . str_replace("'pg_tr_path_is_file'", "'" . __NAMESPACE__ . "\\pg_tr_path_is_file'",
		preg_replace('/\bPATH\b/', 'path()', pg_test_function_source($function))));
}

/**
 * Runs a sender in a request that speaks $request ('' for the site's own page,
 * the panel or a job).
 *
 * @param array    $shop    over the default: a German shop with English and
 *                          Arabic pages that sells in euro
 * @param string   $request
 * @param string   $sender  one of the copied functions
 * @param array    $arguments
 * @return array the shop afterwards: mails, drawn, log, person, answer
 */
function run(array $shop, $request, $sender, array $arguments)
{
	$GLOBALS['pg_outside_shop'] = $shop + array(
		'path' => '/', 'source' => 'de', 'served' => array('en', 'ar'), 'symbol' => '€', 'order' => null,
		'row' => array('user_id' => 3, 'user_email' => 'anna@example.com', 'user_role' => 3, 'email_address' => '', 'first_name' => 'Anna', 'last_name' => ''),
		'mails' => array(), 'drawn' => array(), 'log' => array(), 'person' => array(),
	);

	$answer = pg_tr_hold_language($request, function () use ($sender, $arguments) {
		return \call_user_func_array(__NAMESPACE__ . '\\' . $sender, $arguments);
	});

	return $GLOBALS['pg_outside_shop'] + array('answer' => $answer);
}

/**
 * An e-mail's page drawn with a language held.
 *
 * @param array  $shop     as run()'s
 * @param string $language
 * @param string $html
 * @return string
 */
function mailed(array $shop, $language, $html)
{
	return run($shop, $language, 'pg_tr_email', array($html))['answer'];
}

/**
 * The legal acceptance of an order placed in a language.
 *
 * @param string $language '' for the site's own
 * @return string
 */
function order_in($language)
{
	return json_encode(array('types' => array()) + (($language !== '') ? array('pg_lang' => $language) : array()));
}
