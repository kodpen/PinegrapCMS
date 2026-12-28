<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Page design in the Site keeper's permission (site_keeper_plan.php,
 * site_keeper_plan_ask.php): held by the ready duty "Mend the pages" alone,
 * given only by a person who may design pages.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/site_keeper_plan_test.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_plan.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_plan_ask.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_gate.php');

function site_keeper_page_design_test_duty($ready)
{
	return array('key' => 'a', 'ready' => $ready, 'can' => true, 'text' => 'x', 'areas' => array('page_design' => 'apply', 'comments' => 'propose'));
}

function test_site_keeper_page_design_is_one_duty_s()
{
	pg_assert_same(array('page_design' => 'apply', 'comments' => 'propose'), ws_keeper_duty(site_keeper_page_design_test_duty('mend_pages'))['areas']);

	foreach (array('', 'catalogue', 'blog', 'mend_pages_too') as $ready) {
		pg_assert_same(array('comments' => 'propose'), ws_keeper_duty(site_keeper_page_design_test_duty($ready))['areas'], 'not of "' . $ready . '", a stored one neither');
	}
}

function test_site_keeper_page_design_is_offered_with_that_duty_alone()
{
	$lists = array('areas' => array('page_design' => 'apply', 'comments' => 'apply'));

	pg_assert_same(array('comments'), array_keys(ws_keeper_lists_for($lists, array(array('ready' => 'blog'), array('ready' => '')))['areas']));
	pg_assert_same(array('page_design', 'comments'), array_keys(ws_keeper_lists_for($lists, array(array('ready' => 'blog'), array('ready' => 'mend_pages')))['areas']));
}

function test_site_keeper_page_design_another_duty_s_card_says_it_cannot()
{
	$lists = array('areas' => array('page_design' => 'apply'), 'tier3' => array(), 'reads' => array(), 'events' => array(), 'forms' => array(), 'folders' => array(),
		'languages' => array(), 'channels' => array(), 'mcp' => array(), 'search' => false, 'tier3_site' => false);
	$text = 'Every Monday mend the pages and change their look.';
	$entry = array('duty' => 1, 'name' => 'x', 'does' => 'y', 'areas' => array('page_design' => array('level' => 'apply', 'words' => 'change their look')));
	$check = function ($ready) use ($lists, $text, $entry) {
		return ws_keeper_plan_check(array('duties' => array($entry)), array(array('key' => 'a', 'ready' => $ready, 'text' => $text)), $lists, 'ai')['duties'][0];
	};

	pg_assert_same(array('page_design' => 'apply'), $check('mend_pages')['areas']);
	pg_assert_same(array(), $check('catalogue')['areas']);
	pg_assert_true(in_array(array('code' => 'duty', 'about' => 'page_design'), $check('catalogue')['notes'], true), 'left out with a word, never silently');
}

function test_site_keeper_page_design_takes_the_designer_right_to_give()
{
	pg_assert_same('apply', ws_keeper_holder_area('page_design', 'apply', true));
	pg_assert_same('off', ws_keeper_holder_area('page_design', 'apply', false), 'a manager designs no page and gives none');
	pg_assert_same('off', ws_keeper_holder_area('page_design', 'read', false));
	pg_assert_same('apply', ws_keeper_holder_area('comments', 'apply', false), 'another area as before');

	$plan = ws_keeper_plan(array('v' => WS_KEEPER_PLAN_VERSION, 'duties' => array(site_keeper_page_design_test_duty('mend_pages'))));
	$cut = ws_keeper_plan_cut($plan, array('areas' => array('page_design' => 'off', 'comments' => 'apply'), 'scope' => array('folder' => null)))['duties'][0];

	pg_assert_same(array('comments' => 'propose'), $cut['areas'], 'refused at both buttons: each cuts the plan to the person');
	pg_assert_true(in_array(array('code' => 'right', 'about' => 'page_design'), $cut['notes'], true));
}

// The gate reads the stored permission through the same function.
function test_site_keeper_page_design_a_stored_plan_is_held_to_it()
{
	$stored = json_encode(array('v' => WS_KEEPER_PLAN_VERSION, 'duties' => array(site_keeper_page_design_test_duty('catalogue'))));

	pg_assert_same(array('comments' => 'propose'), ws_keeper_plan(json_decode($stored, true))['duties'][0]['areas']);
	pg_assert_same('off', ws_keeper_gate_allows(ws_keeper_duty(site_keeper_page_design_test_duty('catalogue')), 'page', 'design', array('css'), 'page_design'));
	pg_assert_same('apply', ws_keeper_gate_allows(ws_keeper_duty(site_keeper_page_design_test_duty('mend_pages')), 'page', 'design', array('css'), 'page_design'));
}
