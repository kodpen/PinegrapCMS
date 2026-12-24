<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Stored pages and the exchange rates: a market's price on a kept page is
 * converted when the page is made, so a refresh that moved a rate makes the
 * kept pages old.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once __DIR__ . '/helpers/source_reader.php';

function test_exchange_rates_refresh_makes_kept_pages_old()
{
	$refresh = pg_test_function_source('pg_store_currency_rates_refresh');
	$moved = strpos($refresh, 'if ($changed !== array()) {');
	$mark = strpos($refresh, 'pg_page_cache_mark_dirty();');

	pg_assert_true(($mark !== false) && ($moved !== false) && ($mark > $moved), 'only when a rate of the store moved');
}
