<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the store credit block of the classic built-in My Account
 * template (includes/templates/my_account_system.php): the block is rendered
 * with a sample view and its markup is checked.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The store credit block of the system template, rendered with $store_credit.
function _test_scat_render(array $store_credit)
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/templates/my_account_system.php');
	$start = strpos($source, "<?php if (!empty(\$store_credit['shown'])): ?>");
	$end = strpos($source, '<?php if ($complete_orders', (int) $start);

	pg_assert_true(($start !== false) && ($end !== false), 'the store credit block is found');

	ob_start();
	eval('?>' . substr($source, $start, $end - $start));

	return (string) ob_get_clean();
}

function _test_scat_view()
{
	return array(
		'shown'        => true,
		'balance_info' => '$1,000,099.99',
		'convert'      => array(
			'shown' => true, 'url' => '/pinegrap/convert_reward_points.php', 'token_field' => '', 'send_to' => '/my-account',
			'minimum' => 50, 'points' => 12345, 'value_info' => '$1,234.50',
			'box_value' => '12345', 'box_invalid' => false,
		),
		'cards'        => array(
			array('kind_label' => 'Given by staff', 'reason' => 'Wrong size', 'amount_info' => '$999,999.99', 'balance_info' => '$999,999.99',
				'last_day_info' => '', 'state_label' => 'Open', 'uses' => array()),
		),
	);
}

function test_store_credit_account_template_convert_button_is_a_text_button()
{
	$html = _test_scat_render(_test_scat_view());

	pg_assert_true(preg_match('/<input type="submit" value="[^"]*" class="([^"]*)"/', $html, $found) === 1, 'the convert button is drawn');
	// software_input_submit_tiny_secondary is the square icon button (the
	// "x" of a list); themes size it 1.25em wide, which cut the label to "M".
	pg_assert_same('software_input_submit_small_secondary', $found[1], 'the convert button carries the text button class');
}

function test_store_credit_account_template_card_columns_keep_apart()
{
	$html = _test_scat_render(_test_scat_view());

	// Six columns, two of them money side by side: without room between the
	// cells "$999,999.99$999,999.99" read as one figure, and on a phone the
	// table ran past the screen's edge.
	pg_assert_true(preg_match('/<div style="overflow-x: auto">\s*<table/', $html) === 1, 'the card table scrolls sideways inside its own box');

	preg_match_all('/<tr[^>]*>(.*?)<\/tr>/s', $html, $rows);
	pg_assert_same(2, count($rows[1]), 'a header row and one card row');

	foreach ($rows[1] as $row) {
		preg_match_all('/<t[hd] style="([^"]*)"/', $row, $cells);
		pg_assert_same(6, count($cells[1]), 'six cells a row');

		foreach (array_slice($cells[1], 1) as $style) {
			pg_assert_true(strpos($style, 'padding-left: 1em') !== false, 'a cell after the first keeps a gap: ' . $style);
		}

		foreach (array(1, 2) as $money) {
			pg_assert_true(strpos($cells[1][$money], 'white-space: nowrap') !== false, 'a money cell stays on one line');
		}
	}
}
