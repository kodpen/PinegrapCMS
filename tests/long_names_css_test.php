<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the parts a long name without a space pushed past the screen's
 * edge: each may shrink to its row and breaks inside a word, so neither a
 * phone nor a wide window scrolls sideways for one name.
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

// The declarations of the first rule whose selector is exactly $selector.
function _long_names_css_test_rule($file, $selector)
{
	$css = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/css/' . $file);

	return preg_match('/(?:^|\n|\}|\{|\*\/)\s*' . preg_quote($selector, '/') . '\s*\{([^}]*)\}/', $css, $match) ? $match[1] : '';
}

function test_long_names_contact_group_wraps_beside_its_switch()
{
	$rule = _long_names_css_test_rule('backend.src.css', '[data-pg-contact-group] label');
	pg_assert_contains('min-width: 0', $rule);
	pg_assert_contains('overflow-wrap: anywhere', $rule);
}

function test_long_names_decisions_card_keeps_its_width()
{
	foreach (array('.ws-tl-channel', '.ws-tl-who') as $selector) {
		pg_assert_contains('max-width: 100%', _long_names_css_test_rule('backend.src.css', $selector), $selector);
	}

	pg_assert_contains('overflow-wrap: anywhere', _long_names_css_test_rule('backend.src.css', '.ws-tl-who > :last-child'));
}

function test_long_names_dashboard_comment_writer_wraps()
{
	pg_assert_contains('overflow-wrap: anywhere', _long_names_css_test_rule('pg_dash.src.css', '.pg-dash-bubble-who'));
}

function test_long_names_channel_menu_keeps_to_a_phone()
{
	pg_assert_contains('max-width: calc(100vw - 1rem)', (string) preg_replace('/^.*@media \(max-width: 575\.98px\) \{\s*(\.ws-head-menu [^@]*).*$/s', '$1', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/css/backend.src.css')));
	pg_assert_contains('white-space: normal', _long_names_css_test_rule('backend.src.css', '.ws-head-menu .menu-item'));
}
