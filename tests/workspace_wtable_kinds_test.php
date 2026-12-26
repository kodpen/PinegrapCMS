<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the record kinds of a workflow table's record link column
 * (includes/workspace/wtable_kinds.php): the kinds the column form offers,
 * the one check every way of making or changing a column asks, a column that
 * was stored with a name that is no kind, and the examples of the column
 * form in the panel's language.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/refs.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtables.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_screen.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_screen_grid.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_kinds.php');

function ws_wtable_kinds_test_column($kinds)
{
	return array('id' => 4, 'name' => 'Customer', 'type' => 'link', 'options' => array('kinds' => $kinds));
}

function ws_wtable_kinds_test_viewer($rights = array())
{
	return $rights + array_fill_keys(array('calendars', 'contacts', 'ecommerce', 'erp', 'erp_cash', 'forms', 'users'), false);
}

// The site's kinds with some features on, asked in a process of its own:
// the features are constants.
function ws_wtable_kinds_test_site($features)
{
	$code = 'define("PG_FUNCTIONS_DIR", ' . var_export(PG_FUNCTIONS_DIR, true) . '); function pg_shop_part_open($part) { return false; } function pg_name_search_column($name) { return $name; }';

	foreach (array('ECOMMERCE', 'ERP_ENABLED', 'FORMS', 'CALENDARS') as $feature) {
		$code .= ' define("' . $feature . '", ' . (in_array($feature, $features, true) ? 'true' : 'false') . ');';
	}

	$code .= ' require PG_FUNCTIONS_DIR . "/includes/workspace/refs.php"; require PG_FUNCTIONS_DIR . "/includes/workspace/wtable_kinds.php"; echo "kinds:" . implode(",", ws_wtable_site_kinds());';
	exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=1 -r ' . escapeshellarg($code) . ' 2>&1', $lines);
	$said = implode("\n", $lines);

	return (strpos($said, 'kinds:') === 0) ? explode(',', substr($said, 6)) : $said;
}

function test_workspace_wtable_kinds_of_the_site_follow_its_features()
{
	pg_assert_same(array('contact', 'user_account', 'file', 'page'), ws_wtable_kinds_test_site(array()));

	$shop = ws_wtable_kinds_test_site(array('ECOMMERCE', 'CALENDARS'));
	pg_assert_true(in_array('product', $shop, true) && in_array('booking', $shop, true));
	pg_assert_false(in_array('invoice', $shop, true), 'the ERP is off');
	pg_assert_same(ws_record_type_keys(), ws_wtable_kinds_test_site(array('ECOMMERCE', 'ERP_ENABLED', 'FORMS', 'CALENDARS')));
}

// A plain word was saved as a kind; the column could never hold a record.
function test_workspace_wtable_kinds_a_name_that_is_no_kind_is_refused()
{
	$input = array('name' => 'Customer', 'type' => 'link', 'options' => array('kinds' => array('contact', 'musteri')));
	$refused = ws_wtable_column_input_check($input);

	pg_assert_false($refused['ok']);
	pg_assert_same(array('kinds_invalid', 'options', 422, array('musteri')), array($refused['error'], $refused['field'], $refused['status'], $refused['unknown'] ?? null));
	pg_assert_true(in_array('contact', $refused['kinds'] ?? array(), true), 'the refusal names the kinds there are');

	foreach (array(array('Contact'), array('kişi'), array('task'), array('channel'), array(12), array(array('contact')), 'contact') as $kinds) {
		$refused = ws_wtable_column_input_check(array('options' => array('kinds' => $kinds)) + $input);
		pg_assert_same('kinds_invalid', $refused['error'], json_encode($kinds));
		pg_assert_true(!empty($refused['kinds']), json_encode($kinds) . ' names the kinds');
	}

	foreach (array(array('contact', 'page'), array()) as $kinds) {
		$taken = ws_wtable_column_input_check(array('options' => array('kinds' => $kinds)) + $input);
		pg_assert_true($taken['ok'], json_encode($kinds));
		pg_assert_same($kinds, $taken['sets']['options']['kinds'] ?? null);
	}

	pg_assert_true(ws_wtable_column_input_check(array('name' => 'Any', 'type' => 'link'))['ok'], 'no options: any kind');
}

// Form, API, starters and import make and change a column through one check.
function test_workspace_wtable_kinds_every_door_asks_the_check()
{
	pg_assert_contains('ws_wtable_kinds_refusal(', pg_test_function_source('ws_wtable_column_input_check'));

	foreach (array('ws_wtable_column_create_check', 'ws_wtable_column_update_check') as $check) {
		pg_assert_contains('ws_wtable_column_input_check(', pg_test_function_source($check));
	}

	foreach (array('ws_wtable_column_create' => 'ws_wtable_column_create_check(', 'ws_wtable_column_update' => 'ws_wtable_column_update_check(', 'ws_wtable_starter_create' => 'ws_wtable_column_create(') as $write => $check) {
		require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_starters.php');
		pg_assert_contains($check, pg_test_function_source($write));
	}
}

function test_workspace_wtable_kinds_a_stored_unknown_name_stays_until_changed()
{
	$old = ws_wtable_kinds_test_column(array('musteri'));

	pg_assert_true(ws_wtable_column_input_check(array('name' => 'Client'), $old)['ok'], 'a rename');
	$same = ws_wtable_column_input_check(array('name' => 'Client', 'options' => array('kinds' => array('musteri'))), $old);
	pg_assert_same(array('musteri'), $same['sets']['options']['kinds'] ?? null, 'the form saved with the name still ticked');
	pg_assert_same(array('contact'), ws_wtable_column_input_check(array('options' => array('kinds' => array('contact'))), $old)['sets']['options']['kinds'] ?? null, 'mended');
	pg_assert_same(array('customer'), ws_wtable_column_input_check(array('options' => array('kinds' => array('musteri', 'customer'))), $old)['unknown'] ?? null, 'another wrong name is refused');
}

function test_workspace_wtable_kinds_the_form_offers_kinds_by_label()
{
	$known = array('product', 'contact', 'page');
	$types = array('product' => array('label' => 'Ürün', 'record' => true), 'page' => array('label' => 'Sayfa', 'record' => true), 'task' => array('label' => 'Görev', 'record' => false));
	$labels = $types + array('contact' => array('label' => 'Kişi', 'record' => true));

	$new = ws_wtable_kinds_choices(null, $types, $labels, $known);
	pg_assert_same(array('Ürün', 'Sayfa'), array_column($new, 'label'), 'the kinds a cell picks, no task');
	pg_assert_same(array(false, false), array_column($new, 'chosen'));

	$made = ws_wtable_kinds_choices(ws_wtable_kinds_test_column(array('musteri', 'page', 'contact')), $types, $labels, $known);
	pg_assert_same(array(
		array('product', 'Ürün', false, false),
		array('page', 'Sayfa', true, false),
		array('musteri', 'musteri', true, true),
		array('contact', 'Kişi', true, false),
	), array_map('array_values', $made), 'an unknown name and a kind the person may not see stay ticked');
}

function test_workspace_wtable_kinds_the_form_field()
{
	$html = ws_wtable_kinds_field(null, ws_wtable_kinds_test_viewer(array('contacts' => true)), 'ws_wt_new_link');
	pg_assert_contains('name="options[kind_contact]"', $html);
	pg_assert_contains(h(lang('Contact')), $html);
	pg_assert_true(strpos($html, 'type="text"') === false, 'nothing is typed');
	pg_assert_true(strpos($html, 'kind_user_account') === false, 'a kind the person may not tag');
	pg_assert_true(strpos($html, 'theme-warning') === false);

	$html = ws_wtable_kinds_field(ws_wtable_kinds_test_column(array('musteri')), ws_wtable_kinds_test_viewer(), 'ws_wt_col_4');
	pg_assert_contains('theme-warning', $html, 'the form says what is wrong');
	pg_assert_true((bool) preg_match('/name="options\[kind_musteri\]"[^>]* checked/', $html));
}

function test_workspace_wtable_kinds_the_form_is_read()
{
	$form = array('kind_contact' => '1', 'kind_page' => '1', 'kind_order' => '0', 'decimals' => '1');

	pg_assert_same(array('kinds' => array('contact', 'page')), ws_wtable_screen_options_from_form('link', $form));
	pg_assert_same(array('kinds' => array('page', 'contact')), ws_wtable_screen_options_from_form('link', $form, ws_wtable_kinds_test_column(array('page', 'musteri', 'contact'))), 'the order the column had');
	pg_assert_same(array('kinds' => array()), ws_wtable_screen_options_from_form('link', array()));
}

function test_workspace_wtable_kinds_the_refusal_names_the_kinds()
{
	$refused = ws_wtable_column_input_check(array('name' => 'Customer', 'type' => 'link', 'options' => array('kinds' => array('musteri'))));

	pg_assert_contains('musteri', ws_wtable_kinds_refusal_text($refused));
	pg_assert_contains('user_account', ws_wtable_kinds_refusal_text($refused), 'the keys the API takes');
	pg_assert_contains(lang('User'), ws_wtable_screen_refusal_text($refused), 'the labels on the screen');
	pg_assert_true(strpos(ws_wtable_screen_refusal_text($refused), 'user_account') === false);
	pg_assert_same('', ws_wtable_kinds_refusal_text(ws_wtable_refusal('name_empty', 'name')));

	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_wtables.php');
	pg_assert_contains('ws_wtable_kinds_refusal_text($result)', pg_test_function_source('ws_api_wtable_refused'));
}

// The row form and the grid's picker say why no record is found.
function test_workspace_wtable_kinds_a_cell_says_why_nothing_is_found()
{
	$known = array('contact', 'page');

	pg_assert_contains('musteri', ws_wtable_kinds_hint(array('kinds' => array('musteri')), $known));
	pg_assert_true(strpos(ws_wtable_kinds_hint(array('kinds' => array('musteri')), $known), 'musteri:12') === false);
	pg_assert_contains('page:12', ws_wtable_kinds_hint(array('kinds' => array('musteri', 'page')), $known));
	pg_assert_contains('contact:12', ws_wtable_kinds_hint(array(), $known));

	$types = array('contact' => array('label' => 'Contact', 'record' => true));
	$note = function ($kinds) use ($types) {
		return ws_wtable_grid_script_config('x', 1, 't', array('4' => ws_wtable_kinds_test_column($kinds)), $types)['columns']['4']['note'] ?? '';
	};
	pg_assert_contains('musteri', $note(array('musteri')));
	pg_assert_same('', $note(array('contact')));
	pg_assert_same('', $note(array('page')), 'a kind of the site this person may not see');
}

// The formula field's example stood in English in every language.
function test_workspace_wtable_kinds_the_formula_example_is_translated()
{
	$screen = file_get_contents(PG_FUNCTIONS_DIR . '/workspace_wtables.php');

	pg_assert_true(strpos($screen, 'placeholder="Price') === false);
	pg_assert_contains("lang('Price * Quantity')", $screen);

	foreach (array('tr', 'de', 'es', 'fr') as $lang) {
		$example = json_decode(file_get_contents(PG_FUNCTIONS_DIR . '/includes/local/' . $lang . '/p.json'), true)['Price * Quantity'] ?? '';
		$error = json_decode(file_get_contents(PG_FUNCTIONS_DIR . '/includes/local/' . $lang . '/w.json'), true)['Write the formula, such as Price * Quantity.'] ?? '';
		pg_assert_true(($example !== '') && (strpos($error, $example) !== false), $lang . ': the example is the one the error names');
	}
}

// The file is loaded by what draws or changes such a column.
function test_workspace_wtable_kinds_is_no_part_of_every_request()
{
	pg_assert_true(strpos(file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php'), 'wtable_kinds.php') === false);
	pg_assert_true(strpos(file_get_contents(PG_FUNCTIONS_DIR . '/functions.php'), 'wtable_kinds.php') === false);
}
