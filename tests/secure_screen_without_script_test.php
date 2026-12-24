<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Unit tests: a screen of output_header_secure() (sign-in, confirm an
 * address, a booking's page) is light without scripts, in a dark system too,
 * and with scripts takes its scheme before the first paint.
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

// Without the attribute :root is color-scheme: light dark, so the text
// follows a dark system while the panel's own tokens stay light.
function test_secure_screen_without_script_is_light()
{
	$header = pg_test_function_source('output_header_secure');

	pg_assert_same(1, preg_match('/<html\b.*/', $header, $match), 'one <html> tag');
	pg_assert_contains(' data-bs-theme="light">', $match[0], 'the server names the light theme');

	$css = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/lib/bootstrap-6/css/bootstrap.css');
	pg_assert_true((bool) preg_match('/\n\[data-bs-theme=light\] \{[^}]*\bcolor-scheme: light;/', $css), 'the attribute declares light alone');
}

// The script replaces the attribute ahead of every stylesheet, so a dark
// page never paints light first.
function test_secure_screen_script_sets_the_theme_before_the_stylesheets()
{
	$head = pg_test_function_source('output_control_panel_header_includes');
	$script = strpos($head, 'document.documentElement.setAttribute("data-bs-theme", theme);');
	$sheet = strpos($head, '<link rel="stylesheet"');

	pg_assert_true($script !== false, 'the head sets the theme');
	pg_assert_true(($sheet !== false) && ($script < $sheet), 'before the first stylesheet');
}

// The "not installed" screen has dark fills of its own: they follow the
// theme on <html>, not the system, or its card is dark under dark text.
function test_secure_screen_not_installed_fills_follow_the_theme()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/not_installed.php');

	pg_assert_false(strpos($source, 'prefers-color-scheme') !== false, 'no fill follows the system alone');
	pg_assert_contains('html[data-bs-theme="dark"] .card{', $source, 'the dark card');
	pg_assert_contains('html[data-bs-theme="dark"] .alert.alert-danger{', $source, 'the dark alert');
}
