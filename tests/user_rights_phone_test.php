<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the rights rows of Create User, Edit User and Import Users
 * (includes/user_permissions.php) on a phone: the row's title keeps the
 * switch's line, and the Choose button is the look's ghost button.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/user_permissions.php');
require_once(__DIR__ . '/user_rights_ease_test.php');

// The rules of backend.src.css's phone block that holds the rights rows.
function user_rights_phone_test_phone_block()
{
	$css = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/css/backend.src.css');
	$at = strpos($css, '/* ══ Admin screen — user permission rows');
	if ($at === false) {
		return '';
	}

	$start = strpos($css, '@media (max-width: 767.98px) {', $at);
	if ($start === false) {
		return '';
	}

	$open = $start + strlen('@media (max-width: 767.98px) {');
	$depth = 1;
	$length = strlen($css);

	for ($i = $open; $i < $length; $i++) {
		if ($css[$i] === '{') {
			$depth++;
		} elseif ($css[$i] === '}') {
			$depth--;
			if ($depth === 0) {
				return substr($css, $open, $i - $open);
			}
		}
	}

	return '';
}

// The declarations of one selector inside a block, or '' when it has none.
function user_rights_phone_test_rule($block, $selector)
{
	return preg_match('/(?:^|\}|\*\/)\s*' . preg_quote($selector, '/') . '\s*\{([^}]*)\}/', $block, $m) ? $m[1] : '';
}

function test_user_rights_phone_title_keeps_the_switch_line()
{
	$block = user_rights_phone_test_phone_block();

	pg_assert_contains('grid-template-columns', user_rights_phone_test_rule($block, '.pg-perm'), 'on a phone the row is a grid: switch, icon, title, button');
	pg_assert_contains('grid-row: 1', user_rights_phone_test_rule($block, '.pg-perm-text'), 'the title stands on the switch\'s line');
	pg_assert_contains('grid-row: 1', user_rights_phone_test_rule($block, '.pg-perm-open'), 'the Choose button stays on that line');
	pg_assert_contains('grid-row: 2', user_rights_phone_test_rule($block, '.pg-perm-summary'), 'only the selection summary goes under it');
	pg_assert_same(false, strpos($block, '1 1 60%'), 'no basis pushes the title off the switch\'s line');
}

function test_user_rights_phone_switch_has_no_empty_gutter()
{
	$css = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/css/backend.src.css');

	pg_assert_same(1, preg_match('/\.pg-perm-gate-box\s*\{([^}]*)\}/', $css, $m), 'the gate box has its rule');
	pg_assert_same(false, strpos($m[1], 'padding-left: 2.25rem'), 'the switch starts at the row\'s edge, under the section name');
}

function test_user_rights_phone_choose_is_a_ghost_button()
{
	$ui = user_rights_ease_test_ui();

	pg_assert_contains('<button type="button" class="pg-button pg-button-ghost pg-perm-open"', $ui['rows'], 'Choose is drawn with the look\'s ghost button');
	pg_assert_same(0, preg_match('/class="btn[ "]/', $ui['rows']), 'no Bootstrap button class is left in the rows');
}
