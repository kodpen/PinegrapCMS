<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The reason the software writes on a store credit card is read by the
 * customer, on their account and in the credit's e-mail: it is stored in the
 * site's language, never in the panel's.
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
 * The reasons a request stores, worded by the real lang() and packs: a
 * cancelled order's refund, a return's, converted points (the real
 * pg_credit_points_convert() over stand-ins for the database and the card).
 *
 * @param string $site  the site's source language
 * @param string $panel the panel's language
 * @param string $page  the translated page the request is on, '' for none
 * @return array|null cancelled, return, points; null when no process may run
 */
function store_credit_reason_language_test_run($site, $panel, $page = '')
{
	$functions = pg_test_function_source('pg_credit_refund_reason') . "\n" . pg_test_function_source('pg_credit_points_convert');

	return pg_test_php_run('$site = ' . var_export($site, true) . '; $page = ' . var_export($page, true) . ";\n"
		. "define('SOFTWARE_LANGUAGE', " . var_export($panel, true) . ");\n"
		. '$functions = ' . var_export($functions, true) . ";\n" . <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
$held = $page;
class db { public static $con = null; }
class seen { public static $reason = ''; }
function pg_software_languages() { return array('en' => '', 'de' => '', 'es' => '', 'fr' => '', 'tr' => ''); }
function pg_tr_suspend() { return false; }
function pg_tr_held_language() { return $GLOBALS['held']; }
function pg_tr_hold_language($code, $build) { $was = $GLOBALS['held']; $GLOBALS['held'] = $code; try { return $build(); } finally { $GLOBALS['held'] = $was; } }
function pg_tr_source_language() { return $GLOBALS['site']; }
function pg_tr_language() { return $GLOBALS['held']; }
function pg_tr_active() { return $GLOBALS['held'] !== ''; }
function pg_tr_text($text) { return $text; }
function pg_credit_ready() { return true; }
function pg_credit_points_settings() { return array('rate' => 10, 'smallest' => 0); }
function pg_shop_money_step() { return 1; }
function pg_credit_points_check() { return ''; }
function pg_credit_points_take($points) { return array('points' => $points, 'value' => 2000); }
function pg_format_number($number) { return (string) $number; }
function db_value() { return 500; }
function db_q() { return true; }
function pg_credit_issue($user_id, $value, $kind, $reason) { seen::$reason = $reason; return 7; }
require $pg_dir . '/includes/fn/lang_files.php';
require $pg_dir . '/includes/fn/lang.php';
eval('namespace PgReason; use db; function mysqli_affected_rows() { return 1; } ' . $functions);
$out = array(
	'cancelled' => \PgReason\pg_credit_refund_reason('1009'),
	'return'    => \PgReason\pg_credit_refund_reason('1009', 3),
);
\PgReason\pg_credit_points_convert(5, 200);
$out['points'] = seen::$reason;
$out['after'] = $GLOBALS['held'];
echo json_encode($out);
PHP
	);
}

// The four pairs of a Turkish and an English site and panel.
function test_store_credit_reason_is_in_the_sites_language()
{
	$words = array(
		'tr' => array(
			'cancelled' => 'İptal edilen #1009 numaralı siparişin iadesi',
			'return'    => '#1009 numaralı siparişin #3 numaralı iade talebi için para iadesi',
			'points'    => '200 ödül puanı çevrildi',
			'after'     => '',
		),
		'en' => array(
			'cancelled' => 'Refund of cancelled order #1009',
			'return'    => 'Refund of return request #3 of order #1009',
			'points'    => '200 reward points converted',
			'after'     => '',
		),
	);

	foreach (array('tr', 'en') as $site) {
		foreach (array('tr', 'en') as $panel) {
			$stored = store_credit_reason_language_test_run($site, $panel);

			if ($stored === null) {
				return;
			}

			pg_assert_same($words[$site], $stored, 'a ' . $site . ' site with a ' . $panel . ' panel');
		}
	}
}

// Points are converted by the customer who reads the reason: a translated
// page keeps its language. A refund is somebody else's request.
function test_store_credit_reason_on_a_translated_page()
{
	$stored = store_credit_reason_language_test_run('tr', 'en', 'de');

	if ($stored === null) {
		return;
	}

	pg_assert_same('200 Prämienpunkte umgewandelt', $stored['points'], 'the customer\'s own page');
	pg_assert_same('İptal edilen #1009 numaralı siparişin iadesi', $stored['cancelled'], 'the site\'s language');
	pg_assert_same('de', $stored['after'], 'the request gets its language back');
}

// Both refunds given as credit take the reason from the one builder.
function test_store_credit_reason_of_both_refunds()
{
	pg_assert_contains('pg_credit_refund_reason($order_number)', pg_test_function_source('pg_credit_refund_cancelled_order_locked'), 'a cancelled order');

	$returns = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/returns.php');
	pg_assert_contains("pg_credit_refund_reason(\$plan['order']['order_number'], (int) \$return['id'])", $returns, 'a return');
	pg_assert_true(strpos($returns, "'Refund of return request #'") === false, 'no English literal');
}
