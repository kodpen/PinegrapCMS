<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Design examples and the WhatsApp template screen fit a phone 390 and
 * 360 px wide in every panel language: the rules that let a long word give
 * way inside its card instead of pushing the page sideways.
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

// The declarations of the rule whose selector is written exactly so.
function design_examples_phone_width_rule($selector)
{
	static $css = null;

	if ($css === null) {
		$css = str_replace("\r\n", "\n", (string) pg_test_read_source(dirname(__DIR__) . '/pinegrap/assets/css/backend.src.css'));
	}

	$found = preg_match('/^[ ]*' . preg_quote($selector, '/') . ' \{\n([^}]*)\}/m', $css, $match);

	return $found ? $match[1] : '';
}

function test_design_examples_phone_width_text_gives_way()
{
	$title = design_examples_phone_width_rule('.pg-card-inner-row > * > .pg-list-row-title');
	pg_assert_contains('white-space: normal;', $title, 'the name of a card\'s row breaks');
	pg_assert_contains('overflow-wrap: anywhere;', $title);

	$middle = design_examples_phone_width_rule('.pg-gather-line > span:not(.pg-gather-line-end)');
	pg_assert_contains('min-width: 0;', $middle, 'a gathered line\'s text shrinks');
	pg_assert_contains('white-space: normal;', $middle);

	pg_assert_contains('white-space: nowrap;', design_examples_phone_width_rule('#notifications .pg-bell-run .pg-bell-title'), 'the bell\'s older run keeps its one line');
}

function test_design_examples_phone_width_boxes_stay_inside()
{
	pg_assert_contains('max-width: 100%;', design_examples_phone_width_rule('.ws-pp'), 'the people picker');
	pg_assert_contains('max-width: 100%;', design_examples_phone_width_rule('.pg-wa-own'), 'the WhatsApp template\'s own value');
	pg_assert_contains('display: none;', design_examples_phone_width_rule('.pg-look-example .ws-chbar-word'), 'the still channel bar drops the chips\' words');
}

function test_design_examples_phone_width_tabs_scroll()
{
	$source = (string) pg_test_read_source(dirname(__DIR__) . '/pinegrap/includes/fn/look_examples.php');
	pg_assert_true((bool) preg_match('/<span class="pg-seg pg-list-seg" role="tablist"[^\n]*\$tabs/', $source), 'the five tabs scroll in their track');
	pg_assert_true((bool) preg_match('/<span class="pg-seg pg-list-seg" role="group" aria-label="\' \. h\(lang\(\'Filter\'\)\)/', $source), 'the filter segments scroll in their track');
}
