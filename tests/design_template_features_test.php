<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a design template's `features` list
 * (includes/fn/design_template_publish.php): every shipped template names
 * only switches Publish knows, each name is a row of the Modules board, and
 * the reader keeps the known names once each in the template's order, and a
 * part the template's own `features` will switch on opens with the template.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/design_template_publish.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/features_modules.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/design_template_replace.php');

function test_design_template_features_shipped_templates_name_known_switches()
{
	$files = glob(PG_FUNCTIONS_DIR . '/includes/design_templates/*.php');
	pg_assert_true(is_array($files) && count($files) > 0, 'the shipped templates are found');
	foreach ($files ? $files : array() as $file) {
		$tpl = _pg_tpl_include($file);
		if (!is_array($tpl)) {
			continue;
		}
		pg_assert_same(array(), pg_design_template_features_unknown($tpl), basename($file, '.php') . ': every name in features is a known switch');
	}
}

function test_design_template_features_names_are_board_rows()
{
	$board = pg_features_module_order();
	foreach (pg_design_template_feature_names() as $name) {
		pg_assert_true(in_array($name, $board, true), $name . ' is a row of the Modules board');
	}
	foreach (array('accounting', 'content_approval', 'mobile') as $left_out) {
		pg_assert_false(in_array($left_out, pg_design_template_feature_names(), true), $left_out . ' is not switched on by a template');
	}
}

function test_design_template_features_unknown_names_refused()
{
	pg_assert_same(array(), pg_design_template_features_unknown(array('name' => 'x')), 'no key, nothing unknown');
	pg_assert_same(array(), pg_design_template_features_unknown(array('features' => array('maps', 'forms'))), 'known names');
	pg_assert_same(array('booking', 'Maps', '3'), pg_design_template_features_unknown(array('features' => array('maps', 'booking', 'Maps', 3))), 'unknown, wrong case and a number are refused');
	pg_assert_same(array('maps'), pg_design_template_features_unknown(array('features' => 'maps')), 'a string instead of a list is refused');
}

function test_design_template_features_reader_keeps_order_once()
{
	pg_assert_same(array('tickets', 'calendars', 'maps'),
		pg_design_template_features(array('features' => array('tickets', 'calendars', 'tickets', 'nope', 7, 'maps'))),
		'known names once each, in the template\'s order');
	pg_assert_same(array(), pg_design_template_features(array('features' => 'maps')), 'a string is no list');
	pg_assert_same(array(), pg_design_template_features(null), 'no template');
}

function test_design_template_features_publish_may()
{
	pg_assert_true(pg_design_template_publish_may(array('role' => 0)), 'administrator');
	pg_assert_true(pg_design_template_publish_may(array('role' => 1)), 'designer');
	pg_assert_true(pg_design_template_publish_may(array('role' => 2)), 'manager');
	pg_assert_false(pg_design_template_publish_may(array('role' => 3)), 'user');
	pg_assert_false(pg_design_template_publish_may(array()), 'no role');
	pg_assert_same(array(), pg_design_template_publish_preview(array('features' => array('maps')), array('role' => 3)), 'a user is shown nothing');
}

function test_design_template_features_setups_have_preview_and_run()
{
	$setups = pg_design_template_publish_setups();
	pg_assert_same('features', key($setups), 'the features come first');
	foreach ($setups as $key => $setup) {
		pg_assert_true(is_callable($setup['preview']), $key . ': preview');
		pg_assert_true(is_callable($setup['run']), $key . ': run');
	}
}

function test_design_template_features_items()
{
	$items = pg_design_template_features_items(array('maps', 'tickets'));
	pg_assert_same(2, count($items), 'one item a switch');
	pg_assert_same('features', $items[0]['setup'], 'its set-up');
	pg_assert_same('maps', $items[0]['key'], 'its name');
	pg_assert_same(pg_features_module_face('tickets')['name'], $items[1]['label'], 'the board\'s name');
}

function test_design_template_features_meet_a_requirement_publish_switches_on()
{
	$shop_off = function ($r) { return $r === '' || $r === null; };
	$has = function ($name) { return true; };
	$lacks = function ($name) { return false; };
	$market = array('features' => array('commerce', 'forms'));
	$admin = array('role' => 0);
	$manager = array('role' => 2);
	$user = array('role' => 3);

	pg_assert_true(pg_design_template_requirement_met($market, '', $user, $shop_off, $lacks), 'no requirement is always met');
	pg_assert_true(pg_design_template_requirement_met($market, 'ecommerce', $admin, $shop_off, $has), 'the template switches the shop on: its shop pages open');
	pg_assert_true(pg_design_template_requirement_met($market, 'ecommerce', $manager, $shop_off, $has), 'a manager may run the set-up');
	pg_assert_false(pg_design_template_requirement_met($market, 'ecommerce', $user, $shop_off, $has), 'a user runs no set-up: the shop pages stay out');
	pg_assert_false(pg_design_template_requirement_met(array('features' => array('forms')), 'ecommerce', $admin, $shop_off, $has), 'a template without commerce leaves its shop pages out');
	pg_assert_false(pg_design_template_requirement_met($market, 'ecommerce', $admin, $shop_off, $lacks), 'an install without the shop leaves them out');
	pg_assert_false(pg_design_template_requirement_met($market, 'members', $admin, $shop_off, $has), 'a requirement no feature switches on stays unmet');
	pg_assert_true(pg_design_template_requirement_met(array(), 'ecommerce', $user, function ($r) { return true; }, $lacks), 'met on the site, met for anyone');
}

function test_design_template_features_shipped_shop_templates_open_their_shop_pages()
{
	$shop_off = function ($r) { return $r === '' || $r === null; };
	$has = function ($name) { return true; };
	foreach (array('market', 'courses', 'charity', 'salon') as $id) {
		$tpl = _pg_tpl_include(PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-' . $id . '.php');
		$met = function ($r) use ($tpl, $shop_off, $has) {
			return pg_design_template_requirement_met($tpl, $r, array('role' => 1), $shop_off, $has);
		};
		$all = pg_design_template_page_names($tpl, function () { return true; });
		pg_assert_same(array_keys($all), array_keys(pg_design_template_page_names($tpl, $met)), $id . ': every page opens on a shop-off site');
	}
}
