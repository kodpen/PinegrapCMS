<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Page Type pane of the designer's settings modal: the types
 * it handles, the rights it shares with edit_page.php, the layout type a
 * save leaves, and the order of the endpoint's checks.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_type_pane.php');

function test_page_type_pane_has_fields()
{
	pg_assert_false(pg_page_type_pane_has_fields('standard'));
	pg_assert_false(pg_page_type_pane_has_fields('logout'), 'no fields, no layout');
	pg_assert_false(pg_page_type_pane_has_fields('error'));
	pg_assert_true(pg_page_type_pane_has_fields('my account'), 'a layout only');

	foreach (array('email a friend', 'folder view', 'photo gallery', 'search results', 'update address book',
		'custom form', 'custom form confirmation', 'form list view', 'form item view', 'form view directory',
		'calendar view', 'calendar event view', 'catalog', 'catalog detail', 'express order', 'order form',
		'shopping cart', 'shipping address and arrival', 'shipping method', 'billing information', 'order preview',
		'order receipt', 'affiliate sign up form') as $type) {
		pg_assert_true(pg_page_type_pane_has_fields($type), $type);
	}
}

function test_page_type_user_may_set_follows_the_role_ladder()
{
	$basic = array('role' => 3, 'manage_calendars' => 0, 'set_page_type_catalog' => 1, 'set_page_type_photo_gallery' => 0,
		'set_page_type_calendar_event_view' => 1);

	pg_assert_true(pg_page_type_user_may_set(array('role' => 0), 'order preview'), 'administrator');
	pg_assert_true(pg_page_type_user_may_set(array('role' => 2), 'search results'), 'manager');
	pg_assert_true(pg_page_type_user_may_set($basic, 'standard'));
	pg_assert_true(pg_page_type_user_may_set($basic, 'catalog'));
	pg_assert_true(!pg_page_type_user_may_set($basic, 'photo gallery'), 'right off');
	pg_assert_true(!pg_page_type_user_may_set($basic, 'order form'), 'right missing');
	pg_assert_true(!pg_page_type_user_may_set($basic, 'search results'), 'no right exists for it');
	pg_assert_true(!pg_page_type_user_may_set($basic, 'calendar event view'), 'calendars right off');

	$basic['manage_calendars'] = 1;
	pg_assert_true(pg_page_type_user_may_set($basic, 'calendar event view'));
}

function test_page_type_of_a_switched_off_module_is_not_set()
{
	// The type picker (select_page_type()) leaves out the types of a module
	// that is off, so a form drawn for such a page would open, and save, on
	// "Standard" and drop the settings of the page's own type.
	$on = array('forms' => true, 'calendars' => true, 'ecommerce' => true, 'affiliate_program' => true);
	$types = array(
		'forms' => array('custom form', 'custom form confirmation', 'form list view', 'form item view', 'form view directory'),
		'calendars' => array('calendar view', 'calendar event view'),
		'ecommerce' => array('catalog', 'catalog detail', 'express order', 'order form', 'shopping cart', 'shipping address and arrival',
			'shipping method', 'billing information', 'order preview', 'order receipt', 'view order', 'update address book'),
		'affiliate_program' => array('affiliate sign up form', 'affiliate sign up confirmation', 'affiliate welcome'),
	);

	foreach ($types as $module => $module_types) {
		foreach ($module_types as $type) {
			pg_assert_true(pg_page_type_user_may_set(array('role' => 0), $type, $on), $type . ' with its module on');
			pg_assert_false(pg_page_type_user_may_set(array('role' => 0), $type, array($module => false) + $on), $type . ' with ' . $module . ' off');
		}
	}

	$off = array('forms' => false, 'calendars' => false, 'ecommerce' => false, 'affiliate_program' => false);

	foreach (array('standard', 'folder view', 'photo gallery', 'search results', 'my account', 'login') as $type) {
		pg_assert_true(pg_page_type_user_may_set(array('role' => 0), $type, $off), $type . ' belongs to no module');
	}

	// Every type the picker prints inside a module's own block is known here.
	$forms = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/forms.php');
	$picker = substr($forms, strpos($forms, 'function select_page_type('));
	$picker = substr($picker, strpos($picker, 'if (FORMS == true)'));
	$picker = substr($picker, 0, strpos($picker, "\nfunction "));
	preg_match_all('/<option value="([a-z ]+)"/', $picker, $found);
	pg_assert_same(array(), array_values(array_filter($found[1], function ($type) {
		return pg_page_type_module($type) === '';
	})), 'a type the picker hides with its module');
}

function test_search_results_page_keeps_its_product_search_while_the_shop_is_off()
{
	// With the shop off the form draws no product search rows, so the post
	// carries none; read as an empty form they switched the product search
	// off and dropped the page's tag cloud keywords.
	$stored = array('search_catalog_items' => '1', 'product_group_id' => '37', 'catalog_detail_page_id' => '986', 'search_folder_id' => '1');
	$posted = array('name' => 'site-search', 'search_results_search_folder_id' => '4');

	pg_assert_same(
		$posted + array('search_results_search_catalog_items' => '1', 'search_results_product_group_id' => '37', 'search_results_catalog_detail_page_id' => '986'),
		pg_page_type_search_results_post($posted, $stored, false), 'the shop off: as stored');
	pg_assert_same($posted, pg_page_type_search_results_post($posted, $stored, true), 'the shop on: the form\'s own answer');
	pg_assert_same($posted, pg_page_type_search_results_post($posted, array(), false), 'no stored row: a new search results page');

	// Before the properties are read, so the tag cloud, which reads the post
	// after the save, sees the same values.
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/page_type_pane.php');
	$body = substr($source, strpos($source, 'function pg_page_type_properties_for_save('));
	$kept = strpos($body, 'pg_page_type_search_results_post(');
	pg_assert_true(($kept !== false) && ($kept < strpos($body, 'pg_page_form_type_properties_from_post(')), 'put back before the properties are read');
}

function test_page_type_pane_layout_type()
{
	pg_assert_same('custom', pg_page_type_pane_layout_type('catalog', 'custom', 'system', 1), 'designer');
	pg_assert_same('system', pg_page_type_pane_layout_type('catalog', 'system', 'custom', 2), 'back to system');
	pg_assert_same('system', pg_page_type_pane_layout_type('catalog', 'custom', 'system', 2), 'manager keeps system');
	pg_assert_same('custom', pg_page_type_pane_layout_type('catalog', null, 'custom', 0), 'not posted');
	pg_assert_same('custom', pg_page_type_pane_layout_type('catalog', 'other', 'custom', 0), 'unknown value');
	pg_assert_same('custom', pg_page_type_pane_layout_type('catalog', array('system'), 'custom', 0), 'not a string');
	pg_assert_same('system', pg_page_type_pane_layout_type('standard', 'custom', 'system', 0), 'no layout');
}

function test_page_type_pane_endpoint_checks_before_it_writes()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/page_type_pane.php');
	$body = substr($source, strpos($source, 'function pg_page_type_pane_request('));

	$token = strpos($body, 'hash_equals(');
	$folder = strpos($body, 'pg_page_edit_access(');
	$right = strpos($body, 'pg_page_type_user_may_set(');
	$types = strpos($body, 'pg_page_type_pane_has_fields(');
	$lock = strpos($body, 'pg_collab_may_edit_page(');
	$form = strpos($body, 'pg_page_type_custom_form_errors(');
	$checked = strpos($body, 'pg_page_type_properties_for_save(');
	$write = strpos($body, 'pg_page_form_save_type_links(');

	pg_assert_true($token !== false && $token < $folder, 'token first');
	pg_assert_true($folder < $right && $right < $types && $types < $lock && $lock < $form && $form < $write, 'every check before the first write');
	pg_assert_true($checked < $write, 'the access rules of edit_page.php before the write');
	pg_assert_true(strpos($body, 'output_error(') === false, 'refuses in JSON');
}

function test_page_type_pane_wiring()
{
	$edit = file_get_contents(PG_FUNCTIONS_DIR . '/edit_page.php');
	$hook = strpos($edit, 'pg_page_type_pane_request(');
	pg_assert_true($hook !== false && $hook < strpos($edit, 'pg_page_is_visual_design('), 'answered before the redirect to the designer');
	pg_assert_same(2, substr_count($edit, 'pg_page_type_user_may_set('), 'the form and the handler share the rights');
	pg_assert_same(1, substr_count($edit, 'pg_page_type_properties_for_save('), 'the handler saves the type through the shared checks');
	pg_assert_same(0, substr_count($edit, 'validate_contact_group_access('), 'no second copy of the checks');

	$screen = file_get_contents(PG_FUNCTIONS_DIR . '/includes/designer_screen.php');
	pg_assert_true(strpos($screen, "\$rail('page-type', 'bi-sliders', lang('Page Type'), 'page', false, true)") !== false, 'pill hidden until a classic page is open');

	$js = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	pg_assert_true(strpos($js, '_sdPageTypeSync(p);') !== false, 'the pill follows the page on screen');
}

// The pane's heading names the page's type also when its settings are
// refused; it kept the name of the page looked at before.
function test_page_type_pane_refusal_names_the_type()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/page_type_pane.php');
	$body = substr($source, strpos($source, 'function pg_page_type_pane_request('));
	pg_assert_same(4, substr_count($body, '\'page_type_name\' => $type_name'), 'module off, no right, no settings, the fields');

	$js = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$load = substr($js, strpos($js, 'function _sdPageTypeLoad('), 2500);
	$name = strpos($load, 'data.page_type_name');
	pg_assert_true($name !== false && $name < strpos($load, 'failed(data && data.message)'), 'the name is written before a refusal is drawn');
}

function test_page_type_posted()
{
	pg_assert_same('catalog', pg_page_type_posted('catalog', 'standard'), 'a known type');
	pg_assert_same('standard', pg_page_type_posted('bogus', 'standard'), 'an unknown type');
	pg_assert_same('custom form', pg_page_type_posted(null, 'custom form'), 'not posted');
	pg_assert_same('standard', pg_page_type_posted(array('catalog'), 'standard'), 'not a string');
}

function test_page_type_pane_type_changed()
{
	pg_assert_false(pg_page_type_pane_type_changed('catalog', 'catalog'), 'the type the pane loaded');
	pg_assert_true(pg_page_type_pane_type_changed('catalog', 'custom form'), 'changed elsewhere since the load');
	pg_assert_true(pg_page_type_pane_type_changed(null, 'custom form'), 'not posted');
	pg_assert_true(pg_page_type_pane_type_changed('', 'custom form'), 'empty');
	pg_assert_true(pg_page_type_pane_type_changed(array('custom form'), 'custom form'), 'not a string');
}

function test_page_type_pane_save_names_the_loaded_type()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/page_type_pane.php');
	$body = substr($source, strpos($source, 'function pg_page_type_pane_request('));
	$changed = strpos($body, 'pg_page_type_pane_type_changed(');
	pg_assert_true($changed !== false && $changed < strpos($body, 'pg_page_type_properties_for_save('), 'refused before the fields are read');

	$js = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$save = substr($js, strpos($js, 'function _sdPageTypeSave()'), 3000);
	pg_assert_true(strpos($save, "body.append('page_type', _sdPageType.pageType)") !== false, 'the save posts the loaded type');
}

function test_page_screens_take_checked_type_and_layout()
{
	foreach (array('add_page.php', 'edit_page.php') as $file) {
		$code = file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
		pg_assert_true(strpos($code, 'pg_page_type_pane_layout_type($') !== false, $file . ': the layout type goes through the shared check');
		pg_assert_same(0, substr_count($code, "\$layout_type = \$_POST['layout_type']"), $file . ': no raw layout type');
		pg_assert_true(strpos($code, 'pg_page_type_posted(') !== false, $file . ': the page type goes through the shared check');
	}
}

function test_page_type_change_leftovers()
{
	pg_assert_same(array(), pg_page_type_change_leftovers('calendar view', 'calendar view'), 'same type keeps everything');
	pg_assert_same(array(), pg_page_type_change_leftovers('standard', 'catalog'), 'standard has nothing of its own');
	pg_assert_same(array(array('catalog_pages', 'page_id')), pg_page_type_change_leftovers('catalog', 'standard'));
	pg_assert_same(array(array('calendar_view_pages', 'page_id'), array('calendar_views_calendars_xref', 'page_id')),
		pg_page_type_change_leftovers('calendar view', 'calendar event view'), 'the calendars it showed go');
	pg_assert_same(array(array('calendar_event_view_pages', 'page_id'), array('calendar_event_views_calendars_xref', 'page_id')),
		pg_page_type_change_leftovers('calendar event view', 'standard'));
	pg_assert_same(array(
		array('form_list_view_pages', 'page_id'),
		array('form_view_directories_form_list_views_xref', 'form_list_view_page_id'),
		array('form_list_view_filters', 'page_id'),
		array('form_list_view_browse_fields', 'page_id'),
	), pg_page_type_change_leftovers('form list view', 'standard'), 'its filters and browse fields go with it');
	pg_assert_same(array(array('form_view_directory_pages', 'page_id'), array('form_view_directories_form_list_views_xref', 'form_view_directory_page_id')),
		pg_page_type_change_leftovers('form view directory', 'standard'));
}

function test_page_type_change_screens_share_the_leftovers()
{
	$edit = file_get_contents(PG_FUNCTIONS_DIR . '/edit_page.php');
	pg_assert_same(1, substr_count($edit, 'pg_page_type_change_drop($current_page_type, $_POST[\'type\'], '), 'edit_page.php drops what the old type kept');

	$quick = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/list_table_edit.php');
	pg_assert_same(1, substr_count($quick, 'pg_page_type_change_drop($current, $type, $page_id)'), 'the Pages list quick edit drops it too');
}

function test_page_type_create_reach_errors_refuse_what_a_basic_user_cannot_reach()
{
	$no = function ($id) {
		return false;
	};
	$yes = function ($id) {
		return true;
	};
	$folder_of = function ($page_id) {
		return ($page_id == 7) ? 3 : null;
	};
	$form = array('custom_form_contact_group_id' => '4', 'custom_form_private_folder_id' => '5');

	pg_assert_same(array(), pg_page_type_create_reach_errors('custom form', $form, 2, $no, $no, $folder_of), 'a manager reaches everything');
	pg_assert_same(array(), pg_page_type_create_reach_errors('custom form', $form, 3, $yes, $yes, $folder_of));
	pg_assert_same(array('custom_form_contact_group_id', 'custom_form_private_folder_id'),
		array_keys(pg_page_type_create_reach_errors('custom form', $form, 3, $no, $no, $folder_of)));
	pg_assert_same(array(), pg_page_type_create_reach_errors('custom form', array('custom_form_contact_group_id' => '0', 'custom_form_private_folder_id' => ''), 3, $no, $no, $folder_of), 'none chosen');
	pg_assert_same(array(), pg_page_type_create_reach_errors('custom form', array('custom_form_contact_group_id' => array('4')), 3, $no, $no, $folder_of), 'an array is no choice');

	$asked = array();
	$edit = function ($folder_id) use (&$asked) {
		$asked[] = $folder_id;
		return $folder_id == 3;
	};
	pg_assert_same(array(), pg_page_type_create_reach_errors('form list view', array('form_list_view_custom_form_page_id' => '7'), 3, $no, $edit, $folder_of));
	pg_assert_same(array(3), $asked, 'the form page\'s folder is asked');
	pg_assert_same(array('form_item_view_custom_form_page_id'),
		array_keys(pg_page_type_create_reach_errors('form item view', array('form_item_view_custom_form_page_id' => '8'), 3, $no, $edit, $folder_of)));
	pg_assert_same(array(), pg_page_type_create_reach_errors('form item view', array('form_item_view_custom_form_page_id' => '0'), 3, $no, $no, $folder_of), 'none chosen');
	pg_assert_same(array(), pg_page_type_create_reach_errors('standard', $form, 3, $no, $no, $folder_of));
}

// The editor shows the pane by the page object's page_type, so both places
// that make one from a stored row take it over. They are cut out of
// assets/js/style_designer.src.js and run under Node with stubs for what they
// call; on a machine without Node the test is skipped.
function test_page_type_pane_pages_carry_their_type()
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return;
	}

	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js'));
	$script = <<<'JS'
var opened = null, seen = [];
function _pgAiMarksInit() {} function _backfillIds() {} function _sdTreeObjects() {} function _normalizeToggleableShowState() {}
function reindex() { return 0; } function createDefaultTree() { return {}; }
function _pgTabsPersistActive() {} function _pgTabsInsertAfterActive(p) { opened = p; } function _pgTabsSwitch() {}
function _sdT(s) { return s; } function esc(s) { return s; } function sdToast() {}
JS;

	foreach (array('_pgPageFromRow', '_pgTabsAttachLoaded', '_sdPageTypeShown') as $name) {
		$from = strpos($source, "\n    function " . $name . '(');
		pg_assert_true($from !== false, 'the designer has ' . $name . '()');
		$script .= substr($source, (int) $from, strpos($source, "\n    }\n", (int) $from) - $from + 7);
	}

	$script .= <<<'JS'
['search results', 'standard', undefined].forEach(function (type) {
    var p = _pgPageFromRow({ key: 'p5', page_id: 5, page_type: type });
    _pgTabsAttachLoaded({ page_id: 6, page_type: type }, null);
    seen.push([p.page_type, _sdPageTypeShown(p), opened.page_type, _sdPageTypeShown(opened)]);
});
process.stdout.write(JSON.stringify(seen));
JS;

	$file = tempnam(sys_get_temp_dir(), 'pgtype');
	file_put_contents($file, $script);
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);
	pg_assert_same(0, $code, 'the Node script runs: ' . implode("\n", $out));
	$seen = json_decode(implode("\n", $out), true);

	pg_assert_same(array('search results', true, 'search results', true), $seen[0], 'a classic page of the design, and one brought in from another');
	pg_assert_same(array('standard', false, 'standard', false), $seen[1]);
	pg_assert_same(array('standard', false, 'standard', false), $seen[2], 'a row without a type');
}
