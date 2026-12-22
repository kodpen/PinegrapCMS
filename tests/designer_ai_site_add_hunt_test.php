<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what the Studio Assistant adds to the site when the design or
 * the site has something of the kind already (includes/fn/designer_ai_site.php):
 * a second plain page or form, the kit pages and folders the site has, a
 * folder's name already taken, addresses in other letters, and an
 * operation named in capitals (includes/fn/designer_ai_place.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');
require_once(__DIR__ . '/helpers/template_threads.php');

// The template an operation opens as beside what the design has open.
function _designer_ai_site_add_hunt_tpl($op, $open, $saved = array())
{
	$check = pg_design_ai_site_check($op, true);
	pg_assert_true($check['ok'], $check['error']);
	$tpl = pg_design_ai_site_template($check['add'], _tpl_threads_tpl(pg_site_kit_source_id()));

	return pg_design_ai_site_link_held($tpl, pg_design_ai_site_held($check['add'], $open, $saved));
}

function test_designer_ai_site_add_hunt_a_second_page_and_form_are_added()
{
	$open = array(
		array('key' => 'page', 'tab' => 'tpla1_page', 'name' => 'about'),
		array('key' => 'form', 'tab' => 'tpla2_form', 'name' => 'recipe'),
		array('key' => 'login', 'tab' => 'tpla3_login', 'name' => 'login'),
	);
	$page = _designer_ai_site_add_hunt_tpl(array('op' => 'add_page', 'title' => 'Team'), $open);
	pg_assert_same(array('team'), array_column($page['pages'], 'name'), 'a plain page is its own, whatever plain page is open');

	$form = _designer_ai_site_add_hunt_tpl(array('op' => 'add_form', 'title' => 'Job', 'fields' => array(array('label' => 'Name'))), $open);
	pg_assert_same(array('job'), array_column($form['pages'], 'name'), 'and so is a form');
	pg_assert_same(array('form'), array_keys($form['widgets']), 'with its widget');

	$login = _designer_ai_site_add_hunt_tpl(array('op' => 'add_page', 'type' => 'login'), $open);
	pg_assert_same(array(), $login['pages'], 'the sign-in page open already is not added twice');
}

function test_designer_ai_site_add_hunt_nothing_added_is_said()
{
	foreach (array(array('op' => 'add_site_part', 'parts' => array('search')), array('op' => 'add_page', 'type' => 'search')) as $op) {
		$tpl = _designer_ai_site_add_hunt_tpl($op, array(array('key' => 'search', 'tab' => 'tpla1_search', 'name' => 'search')));
		pg_assert_same(array(), $tpl['pages']);
		$answer = pg_design_ai_site_nothing($tpl, 'part');
		pg_assert_same(array(true, array()), array($answer['ok'], $answer['pages']));
		pg_assert_same('The site has these pages already; nothing was added.', $answer['note'], 'the person is told why no tab opens');
	}

	$tpl = array('pages' => array(array('key' => 'staff')), 'widgets' => array());
	pg_assert_same(null, pg_design_ai_site_nothing($tpl, 'part'), 'a page without a widget is still a page of a part');
	pg_assert_true(is_array(pg_design_ai_site_nothing($tpl, 'capability')), 'and nothing alone for a capability');
}

function test_designer_ai_site_add_hunt_a_kit_page_reaches_the_saved_pages()
{
	$saved = array(
		array('key' => 'login', 'tab' => '41', 'name' => 'sign-in'),
		array('key' => 'forgot_password', 'tab' => '42', 'name' => 'forgot'),
	);
	$tpl = _designer_ai_site_add_hunt_tpl(array('op' => 'add_page', 'type' => 'forgot_password'), array(), $saved);
	pg_assert_same(array('forgot_password'), array_column($tpl['pages'], 'key'), 'the page asked for is added, a saved one of its kind or not');
	pg_assert_true(strpos(json_encode(array($tpl['pages'], $tpl['widgets'])), '{{tab:login}}') === false, 'its settings name the site\'s sign-in page');
	pg_assert_same('sign-in', $tpl['page_links']['login']);

	$open = array(array('key' => 'login', 'tab' => 'tpla1_login', 'name' => 'login'));
	$tpl = _designer_ai_site_add_hunt_tpl(array('op' => 'add_page', 'type' => 'forgot_password'), $open, $saved);
	pg_assert_true(strpos(json_encode($tpl['widgets']), 'tab:tpla1_login') !== false, 'the open tab comes first');

	$part = _designer_ai_site_add_hunt_tpl(array('op' => 'add_site_part', 'parts' => array('account')), array(), $saved);
	pg_assert_same(array(), array_values(array_intersect(array('login', 'forgot_password'), array_column($part['pages'], 'key'))), 'a part is not added beside the site\'s own');
}
