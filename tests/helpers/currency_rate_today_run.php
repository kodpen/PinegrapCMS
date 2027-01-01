<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs pg_store_currency_save() on one stored currency with the database and
 * the dated history answered by stand-ins, in a PHP of its own, and prints
 * what the history was given. For tests/currency_rate_today_test.php.
 *
 * First argument, JSON: before (the stored row), history (the newest row of
 * currency_rates: rate, rate_date, source; null for none) and saves (each
 * values and kept). A day written "today" is the day of the run.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

$GLOBALS['run'] = json_decode((string) $argv[1], true);
$GLOBALS['stored'] = array();
$GLOBALS['requeued'] = 0;
$GLOBALS['feeds'] = 0;

define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');
define('PG_INIT_LOADED', true);
define('BASE_CURRENCY_CODE', 'USD');
define('BASE_CURRENCY_ID', 1);

function db_q($sql, $params = array())
{
	if (preg_match('/^UPDATE currencies SET\s+(.*?),\s+last_modified_user_id/s', $sql, $found)) {
		foreach (explode(',', $found[1]) as $index => $set) {
			$GLOBALS['run']['before'][trim(explode('=', $set)[0])] = (string) $params[$index];
		}
	}

	return true;
}
function db_item($sql) { return $GLOBALS['run']['before']; }
function db_value($sql) { return ''; }
function db_items($sql) { return array(); }
function escape($value) { return (string) $value; }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function pg_schema_has($table, $column = null) { return true; }
function pg_config_text($name) { return ''; }
function pg_announce($event, $data = array()) { }
function pg_currency_rates_table_exists() { return true; }
function pg_currency_rate($code, $date, $base = null)
{
	$row = $GLOBALS['run']['history'];

	return $row ? array('rate_date' => str_replace('today', date('Y-m-d'), $row['rate_date'])) + $row : false;
}
function pg_currency_rate_store($date, $base, $code, $rate, $source = '')
{
	$GLOBALS['run']['history'] = array('rate' => (float) number_format((float) $rate, 8, '.', ''), 'rate_date' => $date, 'source' => $source);
	$GLOBALS['stored'][] = array(($date === date('Y-m-d')) ? 'today' : $date, $base, $code, $source);

	return true;
}
function mp_pricing_requeue_rates($codes) { $GLOBALS['requeued']++; }
function pg_supplier_feed_rates_note($moved) { $GLOBALS['feeds']++; }
function pg_base_move_save_refusal($id, $values, $kept) { return ''; }
function pg_base_move_unanswered($id, $values, $kept, $answer) { return false; }

// The functions under test, without the files they load on the way.
$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/store_currencies.php');
eval('?>' . preg_replace('/^\s*require_once\(.*\);$/m', '', $source));

foreach ($GLOBALS['run']['saves'] as $save) {
	pg_store_currency_save(4, $save['values'] + array('name' => 'Lira', 'code' => 'TRY', 'symbol' => '', 'exchange_rate' => '40.00000000', 'base' => 0), 1, $save['kept']);
}

echo json_encode(array('stored' => $GLOBALS['stored'], 'requeued' => $GLOBALS['requeued'], 'feeds' => $GLOBALS['feeds']));
