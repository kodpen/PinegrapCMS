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
