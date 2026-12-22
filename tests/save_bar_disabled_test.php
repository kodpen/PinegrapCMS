<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that a disabled button on a floating save bar is drawn solid: no
 * opacity, so the form scrolling under the bar does not show through it.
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

function save_bar_disabled_test_rule($selector)
{
	$css = (string) pg_test_css_bundle_text('assets/css/backend.min.css');

	if (preg_match('/(?:^|\n)' . preg_quote($selector, '/') . '\s*\{([^}]*)\}/', $css, $rule) !== 1) {
		return '';
	}

	return $rule[1];
}

function test_bare_bar_disabled_button_keeps_full_opacity()
{
	$rule = save_bar_disabled_test_rule('nav.buttons.navigation .btn:is(:disabled, .disabled)');

	pg_assert_true($rule !== '', 'the bar has a disabled button rule');
	pg_assert_contains('--bs-btn-disabled-opacity: 1;', $rule, 'no fade');
	pg_assert_contains('--bs-btn-disabled-bg: color-mix(in srgb, var(--pg-fg-body) 6%, var(--pg-surface-1));', $rule, 'a solid fill');
	pg_assert_contains('--bs-btn-disabled-color: var(--pg-fg-3);', $rule, 'muted text');
}

function test_framed_save_bar_disabled_button_is_solid()
{
	$rule = save_bar_disabled_test_rule(".pg-savebar > nav.buttons.navigation .btn:is(:disabled, .disabled),\nbody.pg-measure-edit .row > .order-3 > nav.buttons.navigation .btn:is(:disabled, .disabled)");

	pg_assert_true($rule !== '', 'the framed bar has a disabled button rule');
	pg_assert_contains('opacity: 1;', $rule, 'no fade');
	pg_assert_contains('background: color-mix(in srgb, var(--pg-fg-body) 6%, var(--pg-surface-1));', $rule, 'a solid fill');
	pg_assert_false(strpos($rule, 'opacity: 0.5') !== false, 'the old fade is gone');
}
