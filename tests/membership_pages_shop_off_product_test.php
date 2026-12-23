<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests of what a refused sign-in and an ended membership tell the visitor,
 * and of a designed product page while the shop is switched off: it is no
 * product's page then, so it has no feed and no product in its head.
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

function _mpsop_source($path)
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $path);
}

// The body of a function in $path, up to the next one.
function _mpsop_function($path, $name)
{
	$source = _mpsop_source($path);
	$start = strpos($source, 'function ' . $name . '(');

	if ($start === false) {
		return '';
	}

	$end = strpos($source, "\nfunction ", $start + 1);

	return ($end === false) ? substr($source, $start) : substr($source, $start, $end - $start);
}

function test_mpsop_membership_entrance_takes_a_username()
{
	$cards = _mpsop_function('includes/fn/auth.php', 'pg_membership_entrance_default_cards');

	pg_assert_contains("pg_secure_field_row(h(lang('Email or username')), 'login_email_address'", $cards);
}
