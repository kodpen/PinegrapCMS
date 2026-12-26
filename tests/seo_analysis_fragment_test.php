<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Pins, by source, that get_seo_analysis.php refuses as a fragment: none of
 * its gates may call a validate_*() helper whose output_error() draws the
 * site's designed error page into the panel the fragment is fetched into.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function seo_analysis_fragment_source()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_seo_analysis.php');

	// Code only: the comments may name the helpers they replace.
	$code = '';
	foreach (token_get_all($source) as $token) {
		if (is_array($token) && in_array($token[0], array(T_COMMENT, T_DOC_COMMENT), true)) {
			continue;
		}
		$code .= is_array($token) ? $token[1] : $token;
	}

	return $code;
}

// A user role with commerce rights and no folder edit rights opens Edit
// Product; validate_area_access($user, 'user') refused it with the designed
// error page inside the SEO card. The commerce refusal did the same.
function test_seo_analysis_fragment_refusals_draw_no_error_page()
{
	$code = seo_analysis_fragment_source();

	foreach (array('validate_area_access(', 'validate_ecommerce_access(', 'validate_token_field(', 'output_error(') as $call) {
		pg_assert_true(strpos($code, $call) === false, $call . ' is not called');
	}
}

// The commerce gate is still there, as a fragment: a manager or above, or a
// user with commerce rights.
function test_seo_analysis_fragment_keeps_commerce_gate()
{
	$code = seo_analysis_fragment_source();

	pg_assert_contains("(\$user['role'] > 2) && !\$user['manage_ecommerce']", $code);
	pg_assert_contains("log_activity(lang('access denied to commerce')", $code);
}

// The fresh score sent back to the list is judged by seo_checked_at: a query
// without it takes a stored but out-of-date score for one never calculated.
function test_seo_analysis_fragment_reads_when_the_score_was_calculated()
{
	$code = seo_analysis_fragment_source();

	pg_assert_same(3, substr_count($code, 'seo_flags, seo_checked_at,'), 'page, product and product group');
}
