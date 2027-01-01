<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a classic page keeps once its page type is a widget: the
 * account profile's sign-in and devices part, and the page's comments in the
 * place the classic region printed them.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/layouts.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/layout_convert.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_account.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/legacy_to_designer_plan.php');

function test_cpkb_profile_seed_carries_the_security_part()
{
	pg_assert_same(array('security_section' => true), pg_layout_widget_seed('my account profile', array()));
	pg_assert_same(array(), pg_layout_widget_seed('my account', array()), 'no other account page prints it');
}

function test_cpkb_profile_security_part_only_where_asked()
{
	$me = array('id' => 7, 'sample' => false);
	pg_assert_same(true, pg_sw_profile_security_shown(array('security_section' => true), $me, 7));
	pg_assert_same(false, pg_sw_profile_security_shown(array(), $me, 7), 'a page built in the designer is unchanged');
	pg_assert_same(false, pg_sw_profile_security_shown(array('security_section' => false), $me, 7));
	pg_assert_same(false, pg_sw_profile_security_shown(array('security_section' => true), array('id' => 0, 'sample' => true), 7), 'a Preview never lists the devices of the designer who looks');
	pg_assert_same(false, pg_sw_profile_security_shown(array('security_section' => true), array('id' => 0, 'sample' => false), 0));
}

function test_cpkb_profile_layout_that_prints_the_part_after_its_form()
{
	$code = (string)file_get_contents(PG_FUNCTIONS_DIR . '/includes/templates/my_account_profile.php');
	pg_assert_same(true, strpos($code, '$account_security') !== false, 'the generated layout prints it');
	// Its guard against a direct request is no part of the page.
	$r = pg_layout_convert('my account profile', substr($code, strpos($code, '?>') + 2));
	pg_assert_same(array(true, array()), array($r['ok'], $r['dropped']), 'at the end it is the widget\'s own, nothing is lost');
	pg_assert_same("</form>\n", pg_layout_profile_security_cut("</form>\n<?=\$account_security?>\n"));
	$first = '<?=$account_security?><form></form>';
	pg_assert_same($first, pg_layout_profile_security_cut($first), 'in another place it stays, so the page is not converted');
}
