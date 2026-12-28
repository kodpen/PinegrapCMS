<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The page a visitor meets while maintenance mode holds: a card with the
 * site's name and the message, and nothing else of the site.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_maintenance_card_names_the_site()
{
	$html = pg_maintenance_card('Back soon.', 'Kaya & Sons');

	pg_assert_same(1, preg_match('~<h1[^>]*>.*?</i>Kaya &amp; Sons</h1>~s', $html), 'the name is the heading, escaped');
	pg_assert_contains('Back soon.', $html, 'the message');
	pg_assert_same(0, preg_match('~<a |<img|<form~', $html), 'no link, picture or form');
}

function test_maintenance_card_without_a_name()
{
	foreach (array('', '  ') as $name) {
		$html = pg_maintenance_card('Back soon.', $name);
		pg_assert_contains(lang('Down for Maintenance') . '</h1>', $html, 'the heading of a site without a name');
	}
}

function test_maintenance_card_is_what_the_503_prints()
{
	$core = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/core.php');
	$from = strpos($core, 'function output_error(');
	$body = substr($core, $from, strpos($core, "\nfunction ", $from + 10) - $from);
	pg_assert_contains('pg_maintenance_card(', $body, 'output_error() prints the card');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/maintenance_mode.php');
	$from = strpos($source, 'function pg_maintenance_card(');
	$body = substr($source, $from, strpos($source, "\n}", $from) - $from);
	pg_assert_same(0, preg_match('/\bdb(_\w+)?\(/', $body), 'the card asks the database nothing');
}
