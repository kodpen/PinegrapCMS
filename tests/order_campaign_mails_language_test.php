<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * An automatic campaign e-mail about an order is written in the language the
 * customer ordered in, whoever's request writes it
 * (create_auto_email_campaigns(), includes/fn/mail.php); one about no order
 * keeps the language of its request.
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
 * Runs a script in the request of a member of staff who reads Spanish, on a
 * shop in the United States written in English and also served in German.
 * Order 1 was placed in German, order 2 in English, order 3 before the
 * language was kept, order 4 in a language the shop has stopped serving.
 *
 * @param string $script fills $out
 * @param string $page   the language of the visitor's page, '' for none
 * @return mixed pg_test_php_run()
 */
function order_campaign_mails_language_test_run($script, $page = '')
{
	return pg_test_php_run('$page = ' . var_export($page, true) . ';' . <<<'PHP'

define('PG_FUNCTIONS_DIR', $pg_dir);
define('SOFTWARE_LANGUAGE', 'es');
define('TRANSLATION_READY', true);
define('TRANSLATION_SOURCE_LANGUAGE', 'en');
define('TRANSLATION_PREFIXES', 'de=de');
define('URL_SCHEME', 'https://');
define('HOSTNAME_SETTING', 'shop.example');
define('PATH', '/');
define('SOFTWARE_DIRECTORY', 'pinegrap');
($page === '') || define('FRONTEND_LANGUAGE', $page);

class written_campaign extends Exception {}

function pg_privacy_is_person_token($token) { return false; }
function pg_privacy_shown_address($email, $as = '') { return (string) $email; }
function e($text) { return addslashes((string) $text); }
function pg_schema_has($table, $column) { return true; }
function db_value($sql)
{
	$languages = array(1 => '{"types":[],"pg_lang":"de"}', 2 => '{"types":[],"pg_lang":"en"}', 3 => null, 4 => '{"types":[],"pg_lang":"fr"}');

	if (preg_match("/SELECT legal_acceptance FROM orders WHERE id = '(\d+)'/", $sql, $found)) {
		return $languages[(int) $found[1]];
	}

	// Campaign 5n is about order n, 50 about none.
	return preg_match("/SELECT order_id FROM email_campaigns WHERE id = '5(\d)'/", $sql, $found) ? $found[1] : '';
}
// The one text with a translation: the mug's name.
function db_item($sql)
{
	return ((strpos($sql, 'FROM translations') !== false) && (strpos($sql, "t.language = 'de'") !== false) && (strpos($sql, pg_tr_hash('Mug', 'text')) !== false))
		? array('text' => 'Becher', 'engine' => 'manual', 'status' => 'reviewed') : null;
}
function db_items($sql)
{
	if (strpos($sql, 'FROM site_languages') !== false) {
		return array(array('code' => 'de', 'label' => 'Deutsch', 'enabled' => '1', 'prefix' => 'de'));
	}

	if (strpos($sql, 'FROM email_campaign_profiles') !== false) {
		return array(array('id' => '3', 'name' => 'Sent', 'purpose' => 'transactional', 'subject' => 'Order ^^word^^', 'format' => 'plain_text', 'body' => '^^word^^', 'page_id' => '0', 'page_name' => null,
			'from_name' => '', 'from_email_address' => '', 'reply_email_address' => '', 'bcc_email_address' => '', 'schedule_time' => '00:00:00', 'schedule_length' => '0', 'schedule_unit' => 'days', 'schedule_period' => 'after', 'schedule_base' => 'action', 'created_user_id' => '1'));
	}

	return array();
}
function db($sql)
{
	if (strpos($sql, 'INSERT INTO email_campaigns') !== false) {
		preg_match("/'Order ([^']*)'/", $sql, $found);
		throw new written_campaign($found[1]);
	}
}
function encode_url_path($path) { return rawurlencode($path); }
function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES); }
function prepare_form_data_for_output($data) { return $data; }

foreach (array('lang_files', 'language_redirect', 'lang', 'translate', 'order_completion', 'reviews', 'email_campaign_profiles', 'mail') as $module) {
	require_once($pg_dir . '/includes/fn/' . $module . '.php');
}

// The word the subject of the campaign carries, and the word after it.
function campaign_word($order_id, $wrapped = false)
{
	$properties = array(
		'action' => 'order_shipped', 'email_address' => 'kunde@example.test',
		'fields' => function () { return array(array('name' => 'word', 'data' => lang('Save'))); },
	);
	$order_id === null || ($properties['order_id'] = $order_id);

	try {
		$call = function () use ($properties) { create_auto_email_campaigns($properties); };
		$wrapped ? pg_order_mail_lang(array('id' => $order_id, 'legal_acceptance' => db_value("SELECT legal_acceptance FROM orders WHERE id = '$order_id'")), $call) : $call();
	} catch (written_campaign $written) {
		return array($written->getMessage(), pg_tr_held_language(), lang('Save'));
	}

	return 'nothing written';
}

$out = array();
PHP
	. "\n" . $script . "\necho json_encode(\$out);");
}

function test_order_campaign_mails_language_of_the_order()
{
	$run = order_campaign_mails_language_test_run(<<<'PHP'
foreach (array(1, 2, 3, 4) as $order_id) {
	$out[$order_id] = campaign_word($order_id);
}
$out['wrapped'] = campaign_word(1, true);
PHP
	);

	if ($run === null) {
		return;
	}

	// The writer throws each time: the request has its Spanish back.
	pg_assert_same(array('Speichern', '', 'Guardar'), $run[1] ?? $run, 'ordered in German');
	pg_assert_same(array('Save', '', 'Guardar'), $run[2], 'ordered in the shop\'s own English');
	pg_assert_same(array('Save', '', 'Guardar'), $run[3], 'an order that keeps no language');
	pg_assert_same(array('Save', '', 'Guardar'), $run[4], 'a language no longer served');
	pg_assert_same(array('Speichern', '', 'Guardar'), $run['wrapped'], 'a caller that holds the language already');
}

// A form sent, a card issued, a group joined, a booking: as before, the
// language the request has.
function test_order_campaign_mails_language_without_an_order()
{
	$script = <<<'PHP'
$out[] = campaign_word(null)[0];
$out[] = campaign_word('')[0];
$out[] = pg_site_lang(function () { return campaign_word(null)[0]; });
PHP;

	$run = order_campaign_mails_language_test_run($script);
	$run === null || pg_assert_same(array('Guardar', 'Guardar', 'Save'), $run, 'in the panel');

	$run = order_campaign_mails_language_test_run($script, 'de');
	$run === null || pg_assert_same(array('Speichern', 'Speichern', 'Save'), $run, 'on the visitor\'s German page');
}

function test_order_campaign_mails_language_callers_without_an_order()
{
	foreach (array(
		'/custom_form.php'                      => "'action' => 'custom_form_submitted'",
		'/includes/fn/store_credit_mails.php'   => 'create_auto_email_campaigns(',
		'/includes/fn/booking_messages.php'     => 'create_auto_email_campaigns(',
		'/includes/fn/email_campaign_send.php'  => "'email_campaign_sent'",
	) as $file => $call) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . $file);
		$at = strpos($source, $call);

		pg_assert_true($at !== false, $file . ' makes the call');
		$at = strpos($source, 'create_auto_email_campaigns(', max(0, $at - 200));
		pg_assert_false(strpos(substr($source, $at, strpos($source, ';', $at) - $at), "'order_id'"), $file . ' names no order');
	}
}

// The line the send adds to a plain-text commercial campaign, days later and
// in the job's request.
function test_order_campaign_mails_language_preferences_line()
{
	$run = order_campaign_mails_language_test_run('foreach (array(51, 52, 50, 51) as $id) { $out[] = pg_auto_campaign_preferences_label($id); }');

	$run === null || pg_assert_same(array(
		'E-Mail-Einstellungen aktualisieren oder abmelden',
		'Update email preferences or unsubscribe',
		'Update email preferences or unsubscribe',
		'E-Mail-Einstellungen aktualisieren oder abmelden',
	), $run, 'the order\'s language, the site\'s without an order: the job\'s own is the panel\'s');

	foreach (array('/email_campaign_job.php', '/send_email_campaign.php') as $file) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . $file);
		pg_assert_contains('pg_auto_campaign_preferences_label(', $source, $file);
		pg_assert_false(strpos($source, "lang('Update email preferences or unsubscribe')"), $file . ': not the sender\'s language');
	}
}

// The commercial footer of a campaign made in a Spanish panel, of a visitor's
// German page and of a flow's e-mail box.
function test_order_campaign_mails_language_footer_without_an_order()
{
	$script = <<<'PHP'
require_once($pg_dir . '/includes/workspace/flow_mail_campaign.php');
require_once($pg_dir . '/includes/workspace/flow_mail_person.php');
$out[] = '';
$out[] = ws_flow_mail_unsubscribe_footer('Hi', 'plain_text', 'p');
$out[] = lang('Save');
PHP;

	$run = order_campaign_mails_language_test_run($script);
	$run === null || pg_assert_same("Hi\n\nUpdate email preferences or unsubscribe:\np", $run[1] ?? $run, 'a flow\'s mail from the panel or the job');
	$run === null || pg_assert_same('Guardar', $run[2], 'the panel keeps its Spanish');

	$run = order_campaign_mails_language_test_run('$out[] = pg_mail_commercial_content_html(array("name" => "Shop", "address_1" => "", "address_2" => "", "city" => "", "state" => "", "zip_code" => "", "country" => ""), "p");');
	$run === null || pg_assert_contains('>Update email preferences</a> or <a', $run[0] ?? '', 'an HTML footer from the panel');

	foreach (array('includes/fn/email_campaign_create.php', 'includes/fn/campaign_present_text.php', 'includes/fn/mail.php') as $file) {
		pg_assert_contains("pg_site_lang(function () { return lang('View this email at our site'); }, true)", (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file), $file);
	}
}

function test_order_campaign_mails_language_review_links()
{
	$run = order_campaign_mails_language_test_run(<<<'PHP'
$targets = array(array('name' => 'Mug', 'address_name' => 'mug'), array('name' => 'Nameless', 'address_name' => ''));
foreach (array(1, 2) as $order_id) {
	$out[] = pg_auto_campaign_lang($order_id, function () use ($targets) { return pg_review_request_links($targets, 'product'); });
}
PHP
	);

	$run === null || pg_assert_same(array(
		array(array('name' => 'Becher', 'url' => 'https://shop.example/de/product/mug#software_add_comment')),
		array(array('name' => 'Mug', 'url' => 'https://shop.example/product/mug#software_add_comment')),
	), $run, 'the name and the page in the order\'s language');
}

// The page's links go to the language's pages; a link to a field, and the
// page of a shop's own language, stay as they are.
function test_order_campaign_mails_language_page_links()
{
	$run = order_campaign_mails_language_test_run(<<<'PHP'
pg_tr_load();
$body = '<a href="^^tracking_url^^">T</a><a class="b" href=\'^^review_url^^\'>R</a><a href="https://carrier.example/1">C</a>';
foreach (array(1, 2) as $order_id) {
	$out[] = pg_auto_campaign_lang($order_id, function () use ($body) { return pg_auto_campaign_page_translated($body) === $body; });
}
$out[] = pg_auto_campaign_page_translated($body) === $body;
$out[] = pg_auto_campaign_lang(1, function () { return pg_auto_campaign_page_translated('<a href="/">H</a>'); });
$out[] = pg_auto_campaign_lang(2, function () { return pg_auto_campaign_page_translated('<a href="/">H</a>'); });
PHP
	);

	$run === null || pg_assert_same(array(true, true, true, '<a href="/de/">H</a>', '<a href="/">H</a>'), $run, 'links');
}

// The page of the profile is drawn and its links rewritten before they are
// made absolute, the same way for a campaign that waits; the staff's log
// keeps the panel's language.
function test_order_campaign_mails_language_places()
{
	$write = pg_test_function_source('pg_auto_campaigns_write');
	pg_assert_true(preg_match('/pg_mail_merge_address_hrefs\(\$body\);\s*\$body = pg_auto_campaign_page_translated\(\$body\);\s*\$body = pg_mail_page_absolute_links\(/', $write) === 1, 'written');
	pg_assert_same(substr_count($write, 'pg_tr_suspend(true)'), substr_count($write, 'pg_tr_suspend(false)'), 'the log\'s hold is let go');
	pg_assert_true(strpos($write, 'pg_tr_suspend(true)') < strpos($write, "lang('order shipped')"), 'the log in the panel\'s language');

	pg_assert_contains('pg_auto_campaign_page_translated(pg_mail_merge_address_hrefs($body))', pg_test_function_source('pg_campaign_present_page_body'), 'waiting');
	pg_assert_contains("pg_auto_campaign_order_language((int) (\$row['order_id'] ?? 0))", pg_test_function_source('pg_campaign_present_language'), 'a waiting campaign keeps the order\'s language');
	pg_assert_contains('pg_review_request_links($targets, $detail_page)', pg_test_function_source('pg_campaign_present_action_data'), 'its review links too');

	pg_assert_contains("'fields'        => function () use (", pg_test_function_source('pg_shipment_delivered_announce'), 'delivered');
	pg_assert_contains("'fields'        => function () use (", pg_test_function_source('pg_review_request_start'), 'review request');
	pg_assert_contains('$fields = function () use ($order, $shipped_ids, $order_new_numbers) {', (string) file_get_contents(PG_FUNCTIONS_DIR . '/update_order.php'), 'shipped');
}
