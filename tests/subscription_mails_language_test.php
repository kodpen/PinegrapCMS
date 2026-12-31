<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The e-mails of a subscription are written in the language of the customer's
 * order, whoever causes them: words, dates and amounts
 * (pg_subscription_mail_send(), includes/fn/subscription_renewal.php;
 * prepare_form_data_for_output(), includes/fn/forms.php).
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
 * Runs a script on a shop in the United States written in English and also
 * served in German, Arabic and Turkish, in a request whose panel reads Spanish.
 *
 * Subscription 1 was ordered in German (order 1, renewed by order 11),
 * 2 in Arabic (order 2, never renewed), 3 in English (order 3), 4 in German
 * with a last renewal order that keeps no language (order 14), 5 in Turkish.
 *
 * @param string $script fills $out
 * @return mixed pg_test_php_run()
 */
function subscription_mails_language_test_run($script)
{
	return pg_test_php_run(<<<'PHP'
date_default_timezone_set('America/New_York');
define('PG_FUNCTIONS_DIR', $pg_dir);
define('SOFTWARE_LANGUAGE', 'es');
define('TRANSLATION_READY', true);
define('TRANSLATION_SOURCE_LANGUAGE', 'en');
define('TRANSLATION_PREFIXES', 'de=de,ar=ar,tr=tr');
define('DATE_FORMAT', 'month_day');
define('TIME_FORMAT', 'twelve_hours');
define('URL_SCHEME', 'https://');
define('HOSTNAME_SETTING', 'shop.example');
define('PATH', '/');
define('OUTPUT_PATH', '/');
define('SOFTWARE_DIRECTORY', 'pinegrap');
define('OUTPUT_SOFTWARE_DIRECTORY', 'pinegrap');

class written_campaign extends Exception {}

$subject = '^^subscription_product^^|^^subscription_amount^^|^^subscription_next_date^^|^^subscription_next_date^^%%l, j F Y%%';
$currency = 'USD';
$amount = 123450;
$notice = array('amount' => 234500, 'detail' => '2027-05-04 vat_confirmed');

function pg_privacy_is_person_token($token) { return false; }
function pg_privacy_shown_address($email, $as = '') { return (string) $email; }
function e($text) { return addslashes((string) $text); }
function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES); }
function pg_schema_has($table, $column) { return true; }
function log_activity($text) { $GLOBALS['log'][] = $text; }
function db_value($sql)
{
	$languages = array(1 => 'de', 2 => 'ar', 3 => 'en', 4 => 'de', 5 => 'tr', 11 => 'de');

	if (preg_match("/SELECT legal_acceptance FROM orders WHERE id = '(\d+)'/", $sql, $found)) {
		return isset($languages[(int) $found[1]]) ? '{"types":[],"pg_lang":"' . $languages[(int) $found[1]] . '"}' : null;
	}

	if ((strpos($sql, 'SELECT order_id') !== false) && preg_match("/FROM subscription_events\s+WHERE \(?subscription_id = '(\d+)'/", $sql, $found)) {
		return array(1 => '11', 4 => '14')[(int) $found[1]] ?? null;
	}

	if (strpos($sql, "kind = 'skip_taken_back'") !== false) {
		return $GLOBALS['taken_back'] ?? null;
	}

	return (strpos($sql, 'FROM subscriptions AS s') !== false) ? 'Mug' : '';
}
function db_item($sql)
{
	if (strpos($sql, 'FROM translations') !== false) {
		return ((strpos($sql, "t.language = 'de'") !== false) && (strpos($sql, pg_tr_hash('Mug', 'text')) !== false))
			? array('text' => 'Becher', 'engine' => 'manual', 'status' => 'reviewed') : null;
	}

	if (preg_match("/FROM subscriptions WHERE id = '(\d+)'/", $sql, $found)) {
		return array('id' => $found[1], 'order_id' => $found[1], 'order_item_id' => '5', 'product_id' => '7', 'user_id' => '0', 'status' => 'active', 'amount' => (string) $GLOBALS['amount'],
			'currency' => $GLOBALS['currency'], 'next_charge_at' => (string) mktime(10, 0, 0, 3, 31, 2027), 'card_ref' => 'secret', 'driver' => 'stripe', 'quantity' => '1');
	}

	if (preg_match("/^SELECT s.id, s.product_id.*WHERE s.id = '(\d+)'/s", $sql, $found)) {
		return array('id' => $found[1], 'product_id' => '7', 'driver' => 'stripe', 'status' => 'active', 'amount' => (string) $GLOBALS['amount'], 'currency' => $GLOBALS['currency'],
			'next_charge_at' => (string) mktime(10, 0, 0, 3, 31, 2027), 'retry_count' => '0', 'contact_id' => '12', 'product_name' => 'MUG');
	}

	return (strpos($sql, 'SELECT amount, detail FROM subscription_events') !== false) ? $GLOBALS['notice'] : null;
}
function db_items($sql)
{
	if (strpos($sql, 'FROM site_languages') !== false) {
		return array(
			array('code' => 'de', 'label' => 'Deutsch', 'enabled' => '1', 'prefix' => 'de', 'locale_number' => '', 'locale_date' => ''),
			array('code' => 'ar', 'label' => 'Arabic', 'enabled' => '1', 'prefix' => 'ar', 'locale_number' => '', 'locale_date' => ''),
			array('code' => 'tr', 'label' => 'Turkish', 'enabled' => '1', 'prefix' => 'tr', 'locale_number' => '', 'locale_date' => ''),
		);
	}

	if (strpos($sql, 'FROM email_campaign_profiles') !== false) {
		return array(array('id' => '3', 'name' => 'Sent', 'purpose' => 'transactional', 'subject' => 'S:' . $GLOBALS['subject'], 'format' => 'plain_text', 'body' => '', 'page_id' => '0', 'page_name' => null,
			'from_name' => '', 'from_email_address' => '', 'reply_email_address' => '', 'bcc_email_address' => '', 'schedule_time' => '00:00:00', 'schedule_length' => '0', 'schedule_unit' => 'days', 'schedule_period' => 'after', 'schedule_base' => 'action', 'created_user_id' => '1'));
	}

	return array();
}
function db($sql)
{
	if (strpos($sql, 'INSERT INTO email_campaigns') !== false) {
		preg_match("/'S:((?:[^'\\\\]|\\\\.)*)'/", $sql, $found);
		$GLOBALS['written'] = stripslashes($found[1]);
		preg_match_all("/'(\d+)'/", $sql, $numbers);
		$GLOBALS['numbers'] = $numbers[1];
		throw new written_campaign('stop');
	}
}
function pg_encryption_key_own() { return str_repeat('k', 32); }
function encode_url_path($path) { return rawurlencode($path); }

// The readers of the first order, the account and the webhook have tests of
// their own; a module gives way to what is defined above.
function pg_subscription_renewal_first_order($row) { return array('order' => array('id' => $row['order_id'], 'contact_id' => 0, 'billing_email_address' => 'kunde@example.test'), 'item' => array(), 'vat' => array('id' => 'DE123')); }
function pg_subscription_announce() {}
function pg_subscription_price_pending($row) { return array('amount' => 111, 'date' => '2027-04-01', 'reason' => ''); }
function pg_event_record($event, $payload) {
	$GLOBALS['told'][] = array($event, $payload);
	if (!empty($GLOBALS['event_fails'])) { throw new Exception('no queue'); }
}
function pg_subscription_account_email($row) { return ''; }

foreach (array('lang_files', 'language_redirect', 'lang', 'translate', 'core', 'ecommerce', 'order_currency', 'order_completion', 'forms', 'widget_load', 'widget_helpers', 'widgets', 'email_campaign_profiles', 'mail', 'subscriptions', 'subscription_line', 'subscriptions_operator', 'subscriptions_account', 'subscription_vat', 'subscription_own_currency', 'subscription_customer_price', 'subscription_renewal', 'subscription_card_account', 'subscription_card_move', 'subscription_renewal_ask', 'subscription_skip') as $module) {
	$defined = array_flip(get_defined_functions()['user']);
	eval('?>' . preg_replace_callback('/^function (\w+)\(/m', function ($found) use ($defined) {
		return 'function ' . (isset($defined[strtolower($found[1])]) ? 'module_' : '') . $found[1] . '(';
	}, str_replace('__DIR__', var_export($pg_dir . '/includes/fn', true), file_get_contents($pg_dir . '/includes/fn/' . $module . '.php'))));
}

/** The subject the event's e-mail is written with. */
function mail_of($id, $event, $order_id = 0, $before = 'active', $after = 'active', $detail = '')
{
	$GLOBALS['written'] = 'nothing written';
	$GLOBALS['log'] = array();
	pg_subscription_mail_send($id, 9, $event, $before, $after, $order_id, $detail);

	return ($GLOBALS['written'] === 'nothing written') ? array($GLOBALS['written'], $GLOBALS['log']) : $GLOBALS['written'];
}

$out = array();
PHP
	. "\n" . $script . "\necho json_encode(\$out);");
}

function test_subscription_mails_language_of_every_event()
{
	$run = subscription_mails_language_test_run(<<<'PHP'
$out['renewed'] = mail_of(1, 'renewed', 11);
$out['failed'] = mail_of(1, 'renewal_failed', 0, 'active', 'past_due');
$out['card'] = mail_of(1, 'confirm_needed', 0, 'active', 'past_due');
$out['cancelled'] = mail_of(1, 'status_cancelled', 0, 'active', 'cancelled');
$out['old renewal'] = mail_of(4, 'renewal_failed', 0, 'active', 'past_due');
$out['arabic'] = mail_of(2, 'renewal_failed', 0, 'active', 'past_due');
$out['english'] = mail_of(3, 'renewal_failed', 0, 'active', 'past_due');
$out['after'] = array(pg_tr_held_language(), lang('Save'));
PHP
	);

	if ($run === null) {
		return;
	}

	$german = 'Becher|1.234,50 USD|31.3.2027|Mittwoch, 31 März 2027';
	pg_assert_same($german, $run['renewed'] ?? $run, 'renewed');
	pg_assert_same($german, $run['failed'], 'failed');
	pg_assert_same($german, $run['card'], 'to be confirmed');
	pg_assert_contains('Becher|1.234,50 USD|', $run['cancelled'], 'cancelled');
	pg_assert_same($german, $run['old renewal'], 'the last order keeps no language: the first one\'s');
	pg_assert_same('Mug|1,234.50 USD|31/3/2027|Wednesday, 31 March 2027', $run['arabic'], 'Arabic, never renewed');
	pg_assert_same('Mug|1,234.50 USD|3/31/2027|Wednesday, 31 March 2027', $run['english'], 'the shop\'s own English, not the panel\'s Spanish');
	pg_assert_same(array('', 'Guardar'), $run['after'], 'the request has its Spanish back');
}

function test_subscription_mails_language_price_notice()
{
	$run = subscription_mails_language_test_run(<<<'PHP'
$subject = '^^subscription_new_amount^^|^^subscription_new_date^^|^^subscription_new_date^^%%M Y%%';
$out['de'] = mail_of(1, 'price_notice');
$out['en'] = mail_of(3, 'price_notice');
$currency = 'JPY';
$out['yen'] = mail_of(1, 'price_notice');
$subject = '^^subscription_change_reason^^';
$out['reason'] = array(mail_of(3, 'price_notice'), mail_of(5, 'price_notice'));
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same('2.345,00 USD|4.5.2027|Mai 2027', $run['de'] ?? $run, 'German');
	pg_assert_same('2,345.00 USD|5/4/2027|May 2027', $run['en'], 'English');
	pg_assert_same('2.345 JPY|4.5.2027|Mai 2027', $run['yen'], 'a currency without decimals');
	pg_assert_same('The EU VAT service (VIES) confirms the VAT id DE123, so no VAT is charged.', $run['reason'][0], 'the reason in the shop\'s English');
	pg_assert_contains('DE123', $run['reason'][1], 'the reason in Turkish');
	pg_assert_true($run['reason'][1] !== $run['reason'][0], 'its own words');
}

// Two sentences come from one list of fields: that the card has to be saved
// again, and that a skipped delivery is made after all.
function test_subscription_mails_language_both_reasons_are_written()
{
	$run = subscription_mails_language_test_run(<<<'PHP'
$subject = '^^subscription_card_reason^^|^^subscription_change_reason^^';
$out['card'] = mail_of(3, 'card_unknown');
$out['moved'] = mail_of(3, 'charge_moved', 0, 'active', 'active', '2027-04-30');
$out['refused'] = mail_of(3, 'renewal_failed', 0, 'active', 'past_due');
PHP
	);

	if ($run === null) {
		return;
	}

	$card = 'Your card was not refused. Please save your card again';
	$moved = 'The skipped delivery is made after all: the next charge is on 3/31/2027, not on 4/30/2027. The amount on that day: 1,234.50 USD.';

	pg_assert_contains($card, (string) json_encode($run['card'] ?? $run), 'the card has to be saved again');
	pg_assert_contains($moved, stripslashes((string) json_encode($run['moved'] ?? $run)), 'the skipped delivery is made');
	pg_assert_true(strpos((string) json_encode($run['moved']), $card) === false, 'nothing of the card beside a moved day');
	pg_assert_true(strpos((string) json_encode($run['refused']), $card) === false, 'nothing of it beside a refused card');
}

// The page behind the link speaks the e-mail's language, and its form keeps
// it; the shop's own language needs no mark.
function test_subscription_mails_language_card_link()
{
	$run = subscription_mails_language_test_run(<<<'PHP'
$subject = '^^subscription_card_url^^';
$out[] = mail_of(1, 'renewal_failed', 0, 'active', 'past_due');
$out[] = mail_of(3, 'renewal_failed', 0, 'active', 'past_due');
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_true(preg_match('~^https://shop\.example/pinegrap/subscription_card\.php\?s=1&t=\d+&k=[0-9a-f]{64}&pg_lang=de$~', (string) ($run[0] ?? '')) === 1, json_encode($run));
	pg_assert_true(preg_match('~&k=[0-9a-f]{64}$~', (string) ($run[1] ?? '')) === 1, 'the shop\'s own language');
	pg_assert_contains("pg_tr_script_url(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/subscription_card.php')", pg_test_read_source(PG_FUNCTIONS_DIR . '/subscription_card.php'), 'the form');
}

// With no language held a form or a panel screen writes its dates as before.
function test_subscription_mails_language_dates_elsewhere()
{
	$run = subscription_mails_language_test_run(<<<'PHP'
$dates = function () {
	return array(
		prepare_form_data_for_output('2027-05-04', 'date'),
		prepare_form_data_for_output('2027-05-04 14:05:00', 'date and time'),
		prepare_form_data_for_output('2027-05-04 14:05:00', 'date and time', false, 'D j M, H:i \M\a\y'),
		prepare_form_data_for_output('2027-05-04', 'date', false, 'Y-m-d'),
	);
};
$out['none'] = $dates();
$out['de'] = pg_tr_hold_language('de', $dates);
$out['staff'] = pg_tr_hold_language('de', function () use ($dates) {
	pg_tr_suspend(true);
	$written = $dates();
	pg_tr_suspend(false);
	return $written;
});
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same('5/4/2027', $run['none'][0] ?? $run, 'the site\'s order');
	pg_assert_contains('5/4/2027 2:05', $run['none'][1]);
	pg_assert_same('Tue 4 May, 14:05 May', $run['none'][2]);
	pg_assert_same(array('4.5.2027', '4.5.2027 14:05', 'Di 4 Mai, 14:05 May', '2027-05-04'), $run['de'], 'German');
	pg_assert_same($run['none'], $run['staff'], 'a part written for the site\'s own people');
}

// The two moments a flow can start on are told where the profile is asked,
// each under the id of its subscription event, and to no webhook.
function test_subscription_mails_language_flows_are_told()
{
	$run = subscription_mails_language_test_run(<<<'PHP'
$told = array();
$taken_back = 31;
mail_of(3, 'price_notice');
mail_of(3, 'changed');
mail_of(3, 'charge_moved', 0, 'active', 'active', '2027-04-30');
$out['told'] = $told;
$told = array();
$taken_back = null;
mail_of(3, 'charge_moved', 0, 'active', 'active', '2027-04-30');
mail_of(3, 'renewed', 11);
mail_of(3, 'renewal_failed', 0, 'active', 'past_due');
mail_of(3, 'status_cancelled', 0, 'active', 'cancelled');
pg_subscription_mail_send(3, 0, 'changed', 'active', 'active');
$out['none'] = $told;
$event_fails = true;
$out['fails'] = array(mail_of(3, 'changed'), $log);
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array('subscription.price_changed', 'subscription.updated', 'subscription.updated'), array_column($run['told'] ?? array(array(json_encode($run))), 0));
	list($price, $changed, $moved) = array_column($run['told'], 1);

	pg_assert_same(array('9', '9', '31'), array($price['_key'], $changed['_key'], $moved['_key']), 'a moved charge under the event that moved it');
	pg_assert_same(array(234500, '2027-05-04', 'vat_id_confirmed'), array($price['new_amount'], $price['new_amount_date'], $price['new_amount_reason']), 'the notice\'s own amount, not the next one\'s');
	pg_assert_same(array(3, 12), array($price['id'], $price['customer_id']));
	pg_assert_same('2027-04-30', $moved['moved_from_date'], 'the day told before');
	pg_assert_false(isset($changed['moved_from_date']));
	pg_assert_same(0, count(preg_grep('/url|link|card/', array_keys($price + $moved))), 'no link among them');
	pg_assert_same(array(), $run['none'], 'nothing for another event, one that was not written or a day nothing moved');
	pg_assert_contains('Mug', $run['fails'][0], 'the mail goes whatever became of the event');
}
