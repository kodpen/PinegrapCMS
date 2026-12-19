<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the faults a bug hunt found in templates made from a design
 * (includes/fn/design_templates_custom.php and the parts of
 * includes/fn/designer.php that open and discard one): settings that named
 * a page of the source design by its id or its name, and rows a pop-up
 * shows taken for unused.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// A design with three pages, as the export hands its helpers.
function _test_dtch_ctx()
{
	return array(
		'page_urls'            => array('/home' => 'home', '/search' => 'search', '/apply' => 'apply'),
		'page_ids'             => array(11 => 'home', 12 => 'search', 13 => 'apply'),
		'page_names'           => array('home' => 'home', 'search' => 'search', 'apply' => 'apply'),
		'widgets_by_sid'       => array(),
		'shared_by_sid'        => array(),
		'folders_by_id'        => array(),
		'contact_groups_by_id' => array(),
		'site_name'            => 'Acme',
		'site_email'           => 'hello@example.com',
		'year'                 => '2026',
	);
}

// My Account's "one form" (filter_form_id) is the page of that form: a
// design made from the template lists the submissions of its own copy of
// the form, not of the source design's form.
function test_dtc_hunt_my_account_filter_form()
{
	$out = pg_dtc_tokenize_config(array('regionType' => 'my_account', 'show_submissions' => 1, 'filter_form_id' => 13), _test_dtch_ctx());
	pg_assert_same('{{tab:apply}}', $out['filter_form_id'], 'a form page of the design');
	$other = pg_dtc_tokenize_config(array('regionType' => 'my_account', 'filter_form_id' => 500), _test_dtch_ctx());
	pg_assert_same(500, $other['filter_form_id'], 'a form outside the design keeps its id');
	$none = pg_dtc_tokenize_config(array('regionType' => 'my_account', 'filter_form_id' => 0), _test_dtch_ctx());
	pg_assert_same(0, $none['filter_form_id'], 'all forms stays all forms');
}

// A setting that names a page of the design by its name (the Tag Cloud's
// search page, a catalog's listing page, a form widget's source page)
// becomes {{page_name:<key>}}; opening the template gives the name the new
// page got, which differs from the source page's when that one is taken.
function test_dtc_hunt_page_name_settings()
{
	$ctx = _test_dtch_ctx();
	$out = pg_dtc_tokenize_config(array('regionType' => 'tag_cloud', 'search_page_name' => 'search'), $ctx);
	pg_assert_same('{{page_name:search}}', $out['search_page_name']);
	$out = pg_dtc_tokenize_config(array('catalog_listing_page_name' => 'home', 'source_page' => 'apply'), $ctx);
	pg_assert_same('{{page_name:home}}', $out['catalog_listing_page_name']);
	pg_assert_same('{{page_name:apply}}', $out['source_page']);
	$out = pg_dtc_tokenize_config(array('search_page_name' => 'elsewhere', 'form_name' => 'search'), $ctx);
	pg_assert_same('elsewhere', $out['search_page_name'], 'a page outside the design keeps its name');
	pg_assert_same('search', $out['form_name'], 'only the settings that name a page');

	$vars = array('page_names' => array('search' => 'search-2', 'apply' => 'apply'), 'pages' => array(), 'tabs' => array());
	pg_assert_same('search-2', _pg_tpl_fill('{{page_name:search}}', $vars), 'the name the new page got');
	pg_assert_same('', _pg_tpl_fill('{{page_name:missing}}', $vars), 'a page the site did not get names none');
}

// A component a pop-up shows (auto_dialogs.component_id) counts as used:
// deleting the template, leaving its tabs, or opening it again must not
// delete or rewrite it.
function test_dtc_hunt_pop_up_component_in_use()
{
	$used = _pg_tpl_used_shared_ids(array('{"type":"root","children":[{"type":"shared_ref","props":{"sharedId":4}}]}'), array(), array(9, 0, '12'));
	pg_assert_true(isset($used[4]), 'placed on a page');
	pg_assert_true(isset($used[9]), 'shown by a pop-up');
	pg_assert_true(isset($used[12]), 'shown by a pop-up, read as text');
	pg_assert_false(isset($used[0]), 'no id 0');
	pg_assert_false(isset($used[5]), 'neither');
}
