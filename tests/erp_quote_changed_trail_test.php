<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a changed sales quote in its own audit trail: erp_quote_save()
 * (includes/erp/quotes.php) announces erp.quote.changed once, inside the
 * save's transaction, with the total before the change, and the trail's
 * sentence (includes/erp/audit.php) names that total.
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

foreach (array('money', 'audit', 'quotes', 'api', 'webhook_payloads') as $erp_quote_changed_trail_file) {
	require_once(PG_FUNCTIONS_DIR . '/includes/erp/' . $erp_quote_changed_trail_file . '.php');
}

function test_erp_quote_change_is_announced_in_the_saves_transaction()
{
	$source = pg_test_function_source('erp_quote_save');
	$write = strpos($source, 'UPDATE erp_quotes SET');
	$event = strpos($source, "'erp.quote.changed'");

	pg_assert_true($event !== false, 'a saved change is announced');
	pg_assert_same(1, substr_count($source, "'erp.quote.changed'"), 'once');
	pg_assert_true($write < $event, 'after the quote is written');
	pg_assert_true($event < strpos($source, 'erp_tx_commit()', $write), 'before its commit');
	pg_assert_contains("'previous_grand_total' => (int) \$existing['grand_total']", $source, 'with the total read under the lock');
	pg_assert_contains("'previous_currency' => (string) \$existing['currency']", $source, 'and its currency');
}

function test_erp_quote_change_is_declared_for_the_webhooks()
{
	$scopes = erp_webhook_event_scopes();
	$payloads = erp_webhook_event_payloads();

	pg_assert_true(isset(erp_webhook_events()['erp.quote.changed']), 'in the list of events');
	pg_assert_same('erp:read', $scopes['erp.quote.changed'] ?? '', 'under its scope');
	pg_assert_same(
		array_keys($payloads['erp.quote.changed']['fields'] ?? array()),
		array_keys($payloads['erp.quote.changed']['sample'] ?? array()),
		'its sample carries every declared field'
	);
	pg_assert_true(isset($payloads['erp.quote.changed']['fields']['previous_grand_total']), 'the old total is declared');
}

// The sentences run in a process of their own: the home currency is a constant,
// which would stay set for every test after this one.
function test_erp_quote_change_sentence_names_the_total_before()
{
	$texts = pg_test_php_run(<<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('PG_ERP_ENTRY', true);
define('BASE_CURRENCY_CODE', 'TRY');
define('BASE_CURRENCY_SYMBOL', '₺');
function lang($text) { return is_array($text) ? str_replace('{var:1}', implode('', (array) $text['vars']), $text['string']) : (string) $text; }
function db_items($sql) { return array(array('code' => 'EUR', 'symbol' => '€')); }
require $pg_dir . '/includes/erp/money.php';
require $pg_dir . '/includes/erp/audit.php';

$line = function ($before, $before_currency, $after, $after_currency) {
	return erp_audit_event_text(array('event' => 'erp.quote.changed', 'detail' => json_encode(array(
		'grand_total' => $after, 'currency' => $after_currency, 'previous_grand_total' => $before, 'previous_currency' => $before_currency,
	))));
};
$was = function ($amount, $currency) { return 'Quote changed, total was ' . erp_money_out_currency($amount, $currency); };

echo json_encode(array(
	'total' => $line(66733, 'TRY', 95803, 'TRY') === $was(66733, 'TRY'),
	'currency' => $line(66733, 'EUR', 66733, 'TRY') === $was(66733, 'EUR'),
	'marks' => array(strpos($was(66733, 'TRY'), '₺667') !== false, strpos($was(66733, 'EUR'), '€667') !== false),
	'same' => $line(66733, 'TRY', 66733, 'TRY'),
	'no detail' => erp_audit_event_text(array('event' => 'erp.quote.changed', 'detail' => '')),
));
PHP
	);

	if ($texts === null) {
		return;
	}

	pg_assert_same(array(
		'total' => true,
		'currency' => true,
		'marks' => array(true, true),
		'same' => 'Quote changed',
		'no detail' => 'Quote changed',
	), $texts);
}
