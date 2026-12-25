<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the account links of the design templates' footers: Log In and
 * Sign Up are shown to a signed-out visitor alone, and a footer that has them
 * offers My Account, My Orders and Log out to a signed-in one.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The links of the footers under $node, each with the visit condition it
// stands under: 'empty' (signed out), 'not_empty' (signed in) or ''.
function _design_template_footer_links($node, $in_footer = false, $condition = '')
{
	$props = isset($node['props']) && is_array($node['props']) ? $node['props'] : array();
	$in_footer = $in_footer || (($props['tag'] ?? '') === 'footer');

	if (($props['_bindings']['show_if'] ?? '') === '__visit_signed_in') {
		$condition = (string) ($props['_bindParams']['show_if']['op'] ?? '');
	}

	$out = array();

	if ($in_footer && isset($props['href'])) {
		$out[] = array('href' => (string) $props['href'], 'text' => (string) ($props['text'] ?? ''), 'condition' => $condition);
	}

	foreach (isset($node['children']) && is_array($node['children']) ? $node['children'] : array() as $child) {
		$out = array_merge($out, _design_template_footer_links($child, $in_footer, $condition));
	}

	return $out;
}

function test_design_template_footers_offer_sign_in_to_signed_out_visitors_alone()
{
	$with_sign_in = 0;
	$footers = 0;

	foreach (glob(PG_FUNCTIONS_DIR . '/includes/design_templates/*.php') as $file) {
		$tpl = _pg_tpl_include($file);
		$name = basename($file);

		if (!is_array($tpl)) {
			continue;
		}

		foreach (isset($tpl['shared']) && is_array($tpl['shared']) ? $tpl['shared'] : array() as $shared) {
			$links = _design_template_footer_links($shared['tree']);
			$footers += $links ? 1 : 0;
			$sign_in = false;
			$signed_in = array();

			foreach ($links as $link) {
				if (in_array($link['href'], array('{{page:login}}', '{{page:register}}'), true)) {
					$sign_in = true;
					pg_assert_same('empty', $link['condition'], $name . ': ' . $link['text'] . ' is for a signed-out visitor');
				} elseif ($link['condition'] === 'not_empty') {
					$signed_in[] = $link['text'];
				}
			}

			if ($sign_in) {
				$with_sign_in++;
				pg_assert_same(array(lang('My Account'), lang('My Orders'), lang('Log out')), $signed_in, $name . ': the links of a signed-in visitor');
			}
		}
	}

	pg_assert_true($footers > 50, 'the footers were read');
	pg_assert_true($with_sign_in >= 2, 'the footers with a sign-in link were read');
}
