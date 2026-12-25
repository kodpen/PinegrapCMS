<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Source pins for the API applications screen (api_settings.php) on the panel
 * theme: no fixed white on the primary fill, a mixed permission rail that is a
 * tint of the accent and reads in both themes, and controls that carry a name.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function api_settings_theme_source()
{
	return (string) file_get_contents(dirname(__DIR__) . '/pinegrap/api_settings.php')
		. (string) file_get_contents(dirname(__DIR__) . '/pinegrap/includes/api/app_new_view.php')
		. (string) file_get_contents(dirname(__DIR__) . '/pinegrap/includes/api/app_drawer_view.php');
}

function api_settings_theme_style()
{
	$source = api_settings_theme_source();
	pg_assert_true((bool) preg_match('~<style>(.*?)</style>~s', $source, $match), 'no style block');

	return $match[1];
}

function test_api_settings_theme_no_fixed_white_on_primary()
{
	$style = api_settings_theme_style();

	foreach (preg_split('/\}/', $style) as $rule) {
		if (strpos($rule, 'var(--pg-primary)') !== false) {
			pg_assert_true(!preg_match('/(^|[;{\s])color:\s*#fff/i', $rule), 'fixed white on the primary fill: ' . trim($rule));
		}
	}

	// The permission picker's rails take the look's own knob; its rules name
	// no colour of their own.
	$picker = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/app_permissions_view.php');
	pg_assert_true((bool) preg_match('~<style>(.*?)</style>~s', $picker, $match), 'no style block in the picker');
	pg_assert_same(0, preg_match('/:[^;{}]*#[0-9a-f]{3,8}\b/i', $match[1]), 'a fixed colour in the picker');
}

function test_api_settings_theme_mixed_rail_is_a_tint()
{
	pg_assert_true((bool) preg_match('/\.pg-reach\.is-mixed::before \{([^}]*)\}/', pg_reach_style(), $match), 'no rule for the mixed rail');
	pg_assert_contains('color-mix(in srgb, var(--pg-accent)', $match[1]);
	pg_assert_true(strpos($match[1], 'opacity') === false, 'the mixed rail fades what stands on it');
}

function test_api_settings_theme_close_buttons_named()
{
	$source = api_settings_theme_source();
	pg_assert_true(preg_match_all('/<button[^>]*class="btn-close[^"]*"[^>]*>/', $source, $matches) >= 2, 'close buttons not found');

	foreach ($matches[0] as $tag) {
		pg_assert_contains("aria-label=\"' . h(lang('Close')) . '\"", $tag);
	}

	pg_assert_contains("id=\"api_filter\" aria-label=\"' . h(lang('Search application')) . '\"", $source);
}

function test_api_settings_theme_new_application_fields_named()
{
	$source = api_settings_theme_source();

	pg_assert_contains("<label class=\"form-label pg-field-label\" for=\"n_name\">' . lang('Application name') . '</label>", $source);
	pg_assert_contains('name="name" id="n_name" maxlength="190" required', $source);
	pg_assert_contains("<label class=\"form-label pg-field-label\" for=\"n_description\">' . lang('Description') . ' <span class=\"fg-2 fw-normal\">' . lang('optional') . '</span></label>", $source);
	pg_assert_contains('name="description" id="n_description" maxlength="500"', $source);
	pg_assert_true(strpos($source, '<span class="fg-danger">*</span>') === false, 'a hand-written marker doubles the injected one');
}

function test_api_settings_theme_permission_groups_named()
{
	// The rows are drawn by the permission picker (app_permissions_view.php).
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/app_permissions_view.php');

	pg_assert_contains("<b id=\"' . \$id . '_label\">", $source);
	pg_assert_contains("\$group, \$labels, \$id . '_label')", $source);
	pg_assert_contains('role="radiogroup" aria-labelledby="n_scope_x_label"', pg_reach_scale('n_scope[x]', array(array('value' => '', 'label' => 'None', 'icon' => 'bi-lock-fill')), '', 'n_scope_x_label'));
}

function test_api_settings_theme_dialogs_named()
{
	$source = api_settings_theme_source();

	pg_assert_contains('id="api_window" aria-labelledby="d_title"', $source);
	pg_assert_contains('id="d_title"', $source);
	pg_assert_contains('id="api_new" aria-labelledby="api_new_title"', $source);
	pg_assert_contains('<h5 class="drawer-title mb-0" id="api_new_title">', $source);

	// The one-time values are step 3 of the New application sheet, not a
	// dialog of their own.
	pg_assert_contains('<div id="n_step_3" data-step="3">', $source, 'step 3 holds what Create made');
	pg_assert_true(strpos($source, 'api_sheet_secret') === false, 'no separate one-time dialog is left');

	pg_assert_true(preg_match_all('/<dialog\b[^>]*>/', $source, $matches) >= 2, 'dialogs not found');
	foreach ($matches[0] as $tag) {
		pg_assert_contains('aria-labelledby="', $tag);
	}
}

function test_api_settings_theme_toolbar_wraps()
{
	// The screen toolbar (.pg-toolbar) wraps its slots onto more lines.
	pg_assert_contains('pg_screen_toolbar(', api_settings_theme_source());
}
