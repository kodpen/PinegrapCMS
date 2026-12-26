<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for Edit Currency saved after a rate refresh or another base
 * currency (includes/forms/currency_form.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (is_file(PG_FUNCTIONS_DIR . '/includes/fn/form_opened_values.php')) {
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_opened_values.php');
}
require_once(PG_FUNCTIONS_DIR . '/includes/forms/currency_form.php');

function pg_currency_left_open($change)
{
	$opened = pg_form_opened_text(array('exchange_rate' => '0.90000000', 'base' => '0', 'keep_rate' => '0'), pg_currency_form_opened_kinds());

	return pg_currency_form_kept($opened, array_merge(array('name' => 'Euro', 'exchange_rate' => '0.9', 'base' => 0, 'keep_rate' => 0), $change));
}

function test_a_rate_nobody_typed_is_kept()
{
	pg_assert_same(array('exchange_rate', 'base', 'keep_rate'), pg_currency_left_open(array('name' => 'Euro 2')));
}

function test_a_typed_rate_is_written()
{
	pg_assert_same(array('base', 'keep_rate'), pg_currency_left_open(array('exchange_rate' => '1.25')));
}

function test_a_currency_made_the_base_takes_its_rate_with_it()
{
	pg_assert_same(array('keep_rate'), pg_currency_left_open(array('base' => 1)));
}
