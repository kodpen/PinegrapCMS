<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Product Launch blocks (style_designer_blocks_launch.js): where a
 * price stands when its two parts do not fit one line.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/designer_family_run.php');

// The price box itself wraps, so the box around it cannot centre its second
// line: a wrapped box is as wide as the card. Each block gives
// its price box the place of the text around it.
function test_designer_blocks_launch_wrapped_price_stays_centred()
{
	$got = pg_test_designer_family_run('launch');
	if ($got === null) {
		pg_assert_true(true, 'Node is not installed: the run is skipped');
		return;
	}
	$box = ' align-items-baseline gap-1 ';
	$centred = $box . 'justify-content-center ';

	$buy = ' ' . implode(' ', $got['blocks']['launch-buy']['classes']) . ' ';
	pg_assert_same(3, substr_count($buy, $box), 'a price box a model');
	pg_assert_same(3, substr_count($buy, $centred), 'each centres its own lines');

	// The hero's text is centred under 992 px, at the start from there up.
	$follows = 'justify-content-center justify-content-lg-start ';
	$hero = ' ' . implode(' ', $got['blocks']['launch-hero']['classes']) . ' ';
	pg_assert_same(1, substr_count($hero, ' text-center text-lg-start '), 'the hero\'s text column');
	pg_assert_same(1, substr_count($hero, $box . $follows), 'its price follows the text');
	pg_assert_same(1, substr_count($hero, ' d-flex flex-wrap gap-3 mt-4 ' . $follows), 'its buttons follow the text');
}
