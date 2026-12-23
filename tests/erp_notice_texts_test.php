<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the words an ERP bell row keeps as a key
 * (includes/fn/erp_notice_texts.php): written in one language and read in
 * another, a row speaks its reader's language; a row stored before the keys
 * reads as it did; one order and reason tried in two languages rings once.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/notifications.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_bridge.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/alerts.php');

// The bell's sentence of a row for a reader of $language.
function erp_notice_texts_test_read($language, $row)
{
	return pg_tr_hold_language($language, function () use ($row) {
		return pg_notification_display($row)['description'];
	});
}

// $string as the Turkish file words it.
function erp_notice_texts_test_tr($string, $vars = array())
{
	return lang(array('string' => $string, 'vars' => $vars, 'language' => 'tr'));
}

// Money from a sale without an account.
function test_erp_notice_walk_in_sale_reads_in_the_readers_language()
{
	$row = array('action' => 'erp_money', 'order_total' => '$50.00', 'form_id' => '4');
	$row['title'] = pg_tr_hold_language('tr', function () {
		return erp_notice_key('walk_in');
	});

	pg_assert_same('$50.00 from Walk-in sale', erp_notice_texts_test_read('en', $row));
	pg_assert_contains(erp_notice_texts_test_tr('Walk-in sale'), erp_notice_texts_test_read('tr', $row));
	pg_assert_true(erp_notice_texts_test_tr('Walk-in sale') !== 'Walk-in sale', 'the two languages differ');

	// An account's name, and a row stored before the keys, as they are.
	pg_assert_same('$50.00 from Ada &amp; Co', erp_notice_texts_test_read('en', array('title' => 'Ada & Co') + $row));
	pg_assert_same('$50.00 from Perakende satış', erp_notice_texts_test_read('en', array('title' => 'Perakende satış') + $row));
}

// The channel: a key for the web store and for an account that is gone, the
// account's own name otherwise.
function test_erp_notice_channel_reads_in_the_readers_language()
{
	$accounts = array(3 => 'Trendyol');

	pg_assert_same('Trendyol', erp_alert_channel('marketplace:3', $accounts));

	foreach (array('en', 'tr') as $language) {
		pg_tr_hold_language($language, function () use ($accounts, $language) {
			pg_assert_same(lang('Web store'), erp_notice_text(erp_alert_channel('web', $accounts)), $language);
			pg_assert_same(
				lang(array('string' => 'Marketplace account #{var:1}', 'vars' => 7)),
				erp_notice_text(erp_alert_channel('marketplace:7', $accounts)), $language);
		});
	}

	pg_assert_true(strlen(erp_alert_channel('marketplace:4294967295', array())) <= 100, 'fits its column');
}

// The missing fields are named in the reader's language too, and the reason
// is escaped like any other value.
function test_erp_notice_refusal_reads_in_the_readers_language()
{
	$row = array('action' => 'erp_auto_invoice', 'order_id' => '17', 'order_total' => '1172');
	$row['title'] = erp_notice_key('account_fields', array('Paraşüt <b>', array('city', 'tax_office')));

	pg_assert_same('Order #1172: Paraşüt &lt;b&gt; will not take the invoice until these are on the account card: City, Tax office.', erp_notice_texts_test_read('en', $row));

	$turkish = html_entity_decode(erp_notice_texts_test_read('tr', $row), ENT_QUOTES, 'UTF-8');
	pg_assert_contains(erp_notice_texts_test_tr('City') . ', ' . erp_notice_texts_test_tr('Tax office'), $turkish);
	pg_assert_true(strpos($turkish, 'will not take') === false);

	// Stored before the keys.
	pg_assert_same('Order #1172: Paraşüt faturayı almaz.', erp_notice_texts_test_read('en', array('title' => 'Paraşüt faturayı almaz.') + $row));
}

// Every key has a sentence with its values in, and fits the bell's title.
function test_erp_notice_every_key_is_worded()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/erp_notice_texts.php');
	preg_match_all("/case '([a-z_]+)':/", $source, $match);
	pg_assert_true(count($match[1]) >= 25, 'the keys are read from the source');

	$fields = array_keys(erp_edoc_fix_fields());
	$vars = array(
		'account_fields' => array('İşbaşı', $fields),
		'new_account_fields' => array('İşbaşı', $fields),
		'total_mismatch' => array('1.234.567,89 ₺', '1.234.567,88 ₺'),
		'books_locked' => array('2026-11-30', '2026-11-12'),
		'marketplace_account' => array(7),
		'no_rate' => array('EUR'),
		'account_address_long' => array(255),
		'series_unopened' => array('sales_invoice'),
	);

	foreach ($match[1] as $key) {
		$stored = erp_notice_key($key, $vars[$key] ?? array());

		pg_assert_true(mb_strlen($stored) <= 250, $key . ' fits');
		pg_assert_true(erp_notice_text($stored) !== $stored, $key . ' is worded');
		pg_assert_true(strpos(erp_notice_text($stored), '{') === false, $key . ' has its values');
		pg_assert_same($stored, erp_notice_fit($stored, 250), $key);
	}

	// Every key the ERP writes is one of them.
	foreach (array('order_bridge', 'order_flow', 'alerts', 'lock') as $file) {
		preg_match_all("/erp_notice_key\\('([a-z_]+)'/", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/' . $file . '.php'), $used);

		foreach ($used[1] as $key) {
			pg_assert_true(in_array($key, $match[1], true), $file . ': ' . $key);
		}
	}
}

// What is no key is printed as it is; a key too long for its column gives way
// to its sentence.
function test_erp_notice_text_leaves_other_texts_alone()
{
	foreach (array('', 'Web store', '{', '{"key":"', '{"key":"no_such_key"}', '{"key":["x"]}', "Duplicate entry '5' for key") as $text) {
		pg_assert_same($text, erp_notice_text($text));
	}

	pg_assert_same('', erp_notice_text(null));
	pg_assert_same('', erp_notice_text(array('x')));

	$long = erp_notice_key('account_fields', array(str_repeat('ş', 300), array('city')));
	pg_assert_same(str_repeat('ş', 250), erp_notice_fit($long, 250));
	pg_assert_same(250, mb_strlen(erp_notice_fit(str_repeat('x', 400), 250)));
}

// A refusal that arrives as a sentence is known by it, in any language.
function test_erp_notice_key_of_a_sentence()
{
	$keys = array(erp_notice_key('no_series'), erp_notice_key('series_unopened', array('sales_invoice')));

	foreach (array('en', 'tr') as $language) {
		pg_tr_hold_language($language, function () use ($keys) {
			pg_assert_same($keys[0], erp_notice_key_of(lang('No invoice series is set.'), $keys));
			pg_assert_same($keys[1], erp_notice_key_of(erp_notice_text($keys[1]), $keys));
			pg_assert_same('', erp_notice_key_of('Deadlock found', $keys));
			pg_assert_same('', erp_notice_key_of('', $keys));
		});
	}
}

// Refusals of one order written one after the other through
// erp_alert_auto_invoice_refused(), each as array(language, reason): the rows
// left, or null when PHP cannot be started again.
function erp_notice_texts_test_refusals($tries, $rows = array())
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgnotice');

	if ($file === false) {
		return null;
	}

	$script = <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('PG_ERP_ENTRY', true);

function lang($text) { return $GLOBALS['language'] . ': ' . (is_array($text) ? $text['string'] : $text); }
function escape($text) { return addslashes((string) $text); }
function db_value($sql)
{
	if (strpos($sql, '_LOCK(') !== false) {
		return '1';
	}

	foreach ($GLOBALS['rows'] as $id => $title) {
		if (strpos($sql, "'" . escape($title) . "'") !== false) {
			return (string) ($id + 1);
		}
	}

	return null;
}
function create_notification($properties)
{
	$GLOBALS['rows'][] = $properties['title'];
	return 0;
}

$GLOBALS['rows'] = $pg_rows;
$GLOBALS['language'] = 'en';
require PG_FUNCTIONS_DIR . '/includes/erp/alerts.php';

foreach ($pg_tries as $try) {
	$GLOBALS['language'] = $try[0];
	erp_alert_auto_invoice_refused(17, '1172', $try[1]);
}

echo json_encode($GLOBALS['rows']);
PHP;

	file_put_contents($file, "<?php\n\$pg_dir = " . var_export(PG_FUNCTIONS_DIR, true) . ";\n\$pg_rows = " . var_export($rows, true)
		. ";\n\$pg_tries = " . var_export($tries, true) . ";\n" . $script);

	$output = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' 2>&1', $output);
	@unlink($file);

	$answer = json_decode(implode("\n", $output), true);
	pg_assert_true(is_array($answer), 'the script answers: ' . implode("\n", $output));

	return $answer;
}

function test_erp_notice_refusal_rings_once_in_two_languages()
{
	$key = erp_notice_key('order_empty');
	$rows = erp_notice_texts_test_refusals(array(array('en', $key), array('tr', $key)));

	if ($rows === null) {
		return;
	}

	pg_assert_same(array($key), $rows, 'one reason, one row');

	$other = erp_notice_key('no_contact');
	pg_assert_same(array($key, $other), erp_notice_texts_test_refusals(array(array('en', $key), array('en', $other))), 'another reason');
	pg_assert_same(array('en: This order has no items.'),
		erp_notice_texts_test_refusals(array(array('en', $key)), array('en: This order has no items.')), 'a row stored before the keys');
	pg_assert_same(array('Deadlock found'), erp_notice_texts_test_refusals(array(array('en', 'Deadlock found'), array('tr', 'Deadlock found'))), 'a text without a key');
}
