<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the "Use as a collection" switch outside the Custom Form widget
 * (includes/fn/collections.php): the flags a design save carries for forms
 * shown by Form List View and Form Item View widgets
 * (pg_coll_switch_flags()), who may turn the switch
 * (pg_coll_switch_allowed()), and the wiring of the design save, the forms
 * list, the system region of a classic custom form page, the legacy Custom
 * Form page properties and the layout convert endpoint.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_collections_switch_flags()
{
	pg_assert_same(array(12 => 1, 7 => 0), pg_coll_switch_flags('{"12":1,"7":0}'));
	pg_assert_same(array(12 => 1), pg_coll_switch_flags(array('12' => true)), 'an array already decoded');
	pg_assert_same(array(3 => 0), pg_coll_switch_flags('{"3":"0"}'), 'the string 0 is off');
	pg_assert_same(array(), pg_coll_switch_flags(''), 'nothing posted');
	pg_assert_same(array(), pg_coll_switch_flags('not json'));
	pg_assert_same(array(1 => 0), pg_coll_switch_flags('[1,0]'), 'a list names pages 0 and 1: page 0 is left out');
	pg_assert_same(array(), pg_coll_switch_flags('{"tab:p4":1,"-2":1,"0":1,"x":1}'), 'no positive page id');
	pg_assert_same(array(), pg_coll_switch_flags('{"5":{"a":1}}'), 'an object is no flag');
}

function test_collections_switch_flags_limit()
{
	$many = array();
	for ($i = 1; $i <= 150; $i++) {
		$many[(string) $i] = 1;
	}
	pg_assert_same(100, count(pg_coll_switch_flags(json_encode($many))), 'at most 100 forms');
}

function test_collections_switch_allowed()
{
	pg_assert_true(pg_coll_switch_allowed(0, true, true), 'an administrator');
	pg_assert_true(pg_coll_switch_allowed(3, true, true), 'a user with edit rights to the folder');
	pg_assert_false(pg_coll_switch_allowed(3, false, true), 'a user without edit rights');
	pg_assert_false(pg_coll_switch_allowed(4, true, true), 'a member never');
	pg_assert_false(pg_coll_switch_allowed(0, true, false), 'a page with no form');
}

function test_collections_switch_wiring()
{
	$root = PG_FUNCTIONS_DIR;
	$save = file_get_contents($root . '/includes/designer_screen.php');
	pg_assert_contains("pg_coll_switch_flags((string)\$_POST['form_collections'])", $save, 'the design save reads the switches');
	pg_assert_contains('pg_coll_switch_set($user, $coll_page_id, $coll_on)', $save, 'and writes each through the checked writer');
	pg_assert_contains("'form_collections' => (object)\$coll_written", $save, 'and says which were written');

	$list = file_get_contents($root . '/includes/panel/shared_component.php');
	pg_assert_contains("['may_collection']", $list, 'the forms list says who may turn it');

	$js = file_get_contents($root . '/assets/js/style_designer.src.js');
	pg_assert_contains("_sdFillSwitches(form, 'form_collections', turned.coll)", $js, 'the editor posts the switches');
	pg_assert_contains('class="sd-sw-form-coll"', $js, 'the list and detail widgets draw the switch');
	pg_assert_contains('if (Object.keys(_swFormColl).length) return true;', $js, 'a switch turned is a change to leave; to save: designer_publish_form_switch_test.php');

	pg_assert_contains("+ _sdRegionCollectionHtml(n) : '')", $js, 'a classic custom form page\'s system region draws it');

	$panel = file_get_contents($root . '/includes/panel/designer.php');
	$convert = substr($panel, strpos($panel, "if (\$sub === 'convert')"));
	pg_assert_true(strpos($convert, "require_once(PG_FUNCTIONS_DIR . '/generate_layout_content.php')") < strpos($convert, 'generate_form_layout_content(array('),
		'Convert to design elements loads generate_form_layout_content() before it calls it');

	$form = file_get_contents($root . '/includes/forms/page_form.php');
	pg_assert_contains("\$field('custom_form_collection_shown', '') === '1'", $form, 'the page save writes it only when drawn');
	pg_assert_contains('$custom_form_collection_switch', $form, 'the Custom Form page properties draw it');
}
