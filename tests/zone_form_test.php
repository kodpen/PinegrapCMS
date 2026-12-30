<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the shipping zone form shared by add_zone.php and edit_zone.php
 * (includes/forms/zone_form.php): a posted rate in minor units, the order
 * and selection of the country and state options, and both screens drawing
 * the one set of cards.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/forms/zone_form.php');

function test_zone_form_rate_in_minor_units()
{
	$decimal = pg_number_separators()['decimal'];

	pg_assert_same(1250, pg_zone_form_rate('12' . $decimal . '50'), 'a rate with cents');
	pg_assert_same(7, pg_zone_form_rate('0' . $decimal . '07'), 'rounded, not truncated');
	pg_assert_same(500, pg_zone_form_rate(' 5 '), 'spaces are dropped');
	pg_assert_same(0, pg_zone_form_rate('0'), 'zero');
}

function test_zone_form_rate_not_a_number_is_zero()
{
	pg_assert_same(0, pg_zone_form_rate(''), 'empty');
	pg_assert_same(0, pg_zone_form_rate('abc'), 'text');
	pg_assert_same(0, pg_zone_form_rate(array('1')), 'an array');
}

function test_zone_form_option_list_puts_the_chosen_first()
{
	$items = array(
		array('id' => '1', 'label' => 'Austria'),
		array('id' => '2', 'label' => 'Belgium'),
		array('id' => '3', 'label' => 'Chile & Peru'),
	);

	pg_assert_same(
		'<option value="1">Austria</option><option value="2">Belgium</option><option value="3">Chile &amp; Peru</option>',
		pg_zone_form_option_list($items, array()),
		'nothing chosen: the given order, labels escaped');

	pg_assert_same(
		'<option selected="selected" value="3">Chile &amp; Peru</option><option value="1">Austria</option><option value="2">Belgium</option>',
		pg_zone_form_option_list($items, array(3)),
		'the chosen one first and selected; ids compared as text');
}

function test_zone_form_both_screens_draw_the_shared_cards()
{
	foreach (array('add_zone.php', 'edit_zone.php') as $file) {
		$source = file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
		pg_assert_contains('pg_zone_form_cards(', $source, $file . ' draws the shared cards');
		pg_assert_contains('pg_zone_form_rate(', $source, $file . ' reads the rates through the shared helper');
	}
}

function test_zone_form_post_values()
{
	$values = pg_zone_form_post_values(array('name' => '  Europe ', 'base_rate' => '1,50', 'allowed_countries' => array('3', '4'), 'allowed_states' => 'x'));
	pg_assert_same('Europe', $values['name'], 'the name is trimmed');
	pg_assert_same('1,50', $values['base_rate'], 'a rate is kept as typed');
	pg_assert_same('', $values['item_rate'], 'a missing rate is empty');
	pg_assert_same(array('3', '4'), $values['allowed_countries'], 'the chosen countries');
	pg_assert_same(array(), $values['allowed_states'], 'a non-list is no choice');
}

function test_zone_form_name_error()
{
	pg_assert_same('', pg_zone_form_name_error('Europe'), 'a name passes');
	pg_assert_same(lang('Enter a name.'), pg_zone_form_name_error(''), 'a blank name is refused');
}

function test_zone_form_screens_refuse_a_blank_name()
{
	foreach (array('add_zone.php', 'edit_zone.php') as $file) {
		$source = file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
		pg_assert_contains('pg_zone_form_name_error(', $source, $file . ' checks the name');
	}

	$html = pg_zone_form_cards(array('name' => '', 'base_rate' => '0', 'primary_weight_rate' => '0', 'secondary_weight_rate' => '0', 'item_rate' => '0'), '', '', array('name' => 'Enter a name.'));
	pg_assert_contains('<div id="name-error" class="invalid-feedback d-block">Enter a name.</div>', $html, 'the message under the name');
	pg_assert_contains(' required', $html, 'the name box is required');
}

function test_zone_form_wide_layout()
{
	$values = array('name' => 'EU', 'base_rate' => '0', 'primary_weight_rate' => '0', 'secondary_weight_rate' => '0', 'item_rate' => '0');
	$html = pg_zone_form_layout(pg_zone_form_cards($values, '', '', array(), array('countries' => 3, 'states' => 0)), '<b>BUTTONS</b>');

	$form = strpos($html, '<div class="col-12 lg:col-8 2xl:col-9 order-1">');
	$name = strpos($html, 'id="name"');
	$status = strpos($html, '<div class="col-12 lg:col-4 2xl:col-3 order-2">');
	$sticky = strpos($html, '<div class="position-sticky" style="top:3.3rem;">');
	$bar = strpos($html, '<div class="col-12 order-3 position-sticky" style="bottom:0; z-index:3;">');
	$buttons = strpos($html, '<b>BUTTONS</b>');

	pg_assert_true($form !== false && $name > $form, 'the fields sit in the form column');
	pg_assert_true($status !== false && $status > $name, 'the status column follows the form column');
	pg_assert_true($sticky !== false && $sticky > $status, 'a sticky box inside the status column, below the top bar');
	pg_assert_true($bar !== false && $bar > $sticky && $buttons > $bar, 'the sticky save bar last, with the buttons');
	pg_assert_contains('id="zone_country_count">3</dd>', $html, 'the chosen countries counted');
	pg_assert_contains('id="zone_state_count">0</dd>', $html, 'the chosen states counted');
	pg_assert_true(strpos($html, lang('Shipping Methods')) === false, 'a new zone shows no users');

	$edit = pg_zone_form_cards($values, '', '', array(), array('countries' => 0, 'states' => 0, 'products' => 4, 'methods' => 2));
	pg_assert_contains(lang('Shipping Methods'), $edit, 'an edited zone shows what uses it');
	pg_assert_same(2, substr_count($edit, 'data-pg-combobox'), 'both pickers hooked');

	foreach (array('add_zone.php', 'edit_zone.php') as $file) {
		pg_assert_contains('pg_zone_form_layout(', (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file), $file . ' draws the shared layout');
	}
}

function test_zone_form_selected_count()
{
	$items = array(array('id' => 1), array('id' => 2), array('id' => 3));
	pg_assert_same(2, pg_zone_form_selected_count($items, array('3', 1, '9')), 'only listed items count, ids as text');
	pg_assert_same(0, pg_zone_form_selected_count($items, array()), 'none chosen');
}

function test_zone_form_rate_errors()
{
	$values = array('base_rate' => '12,50', 'primary_weight_rate' => '', 'secondary_weight_rate' => '-5,00', 'item_rate' => 'abc');
	$errors = pg_zone_form_rate_errors($values);

	pg_assert_same(array('secondary_weight_rate', 'item_rate'), array_keys($errors), 'a negative rate and text are named, an amount and a blank box are not');
	pg_assert_contains(lang('Secondary Weight Rate'), $errors['secondary_weight_rate'], 'the message names its field');
	pg_assert_same(array(), pg_zone_form_rate_errors(array('base_rate' => '1.234,56', 'item_rate' => '0')), 'group separators and zero pass');
	pg_assert_same(array(), pg_zone_form_rate_errors(array('base_rate' => '42949672.95')), 'the largest amount the column holds passes');
	$errors = pg_zone_form_rate_errors(array('base_rate' => '42949672.96', 'item_rate' => '99999999999'));
	pg_assert_same(array('base_rate', 'item_rate'), array_keys($errors), 'an amount the column cannot hold is refused');
	pg_assert_contains(lang('Base Rate'), $errors['base_rate'], 'the cap message names its field');

	$form = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/forms/zone_form.php');
	pg_assert_same(false, strpos($form, 'maxlength="12"'), 'the rate boxes do not cut a grouped amount');
	pg_assert_same(false, strpos($form, 'data-inputmask-max='), 'nor does the mask drop the digits of one too large: the save refuses it in words');
	pg_assert_same(array('base_rate'), array_keys(pg_zone_form_rate_errors(array('base_rate' => '184467440737095516160'))), 'an amount no integer holds is too large, not 0');

	foreach (array('add_zone.php', 'edit_zone.php') as $file) {
		pg_assert_contains('pg_zone_form_rate_errors($values', (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file), $file . ': a wrong rate is refused before the save');
	}

	pg_assert_contains('data-inputmask-allowMinus="false"', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/forms/zone_form.php'), 'the rate boxes take no minus sign');
}

function test_zone_form_fee_help_names_the_method_rate_it_adds_to()
{
	$help = pg_zone_form_fee_help();

	foreach (array('base_rate', 'primary_weight_rate', 'secondary_weight_rate', 'item_rate') as $rate) {
		pg_assert_true(isset($help[$rate]) && ($help[$rate] !== ''), $rate . ' has a help line');
	}

	pg_assert_contains('Base Rate', $help['base_rate']);
	pg_assert_contains('Primary Weight Points', $help['primary_weight_rate']);
	pg_assert_contains('Secondary Weight Points', $help['secondary_weight_rate']);
	pg_assert_contains('quantity', $help['item_rate']);
	pg_assert_true(isset($help['sum']) && ($help['sum'] !== ''), 'a line under the card');

	// The zone's rates are charged for every unit: shipping.php reduces only
	// the method's quantities for the first item.
	pg_assert_contains('$zone_cost = ($order_item[\'primary_weight_points\'] * $zone_primary_weight_rate * $order_item[\'quantity\'])', (string) file_get_contents(PG_FUNCTIONS_DIR . '/shipping.php'));
}

function test_zone_form_no_member_notice()
{
	pg_assert_same(pg_zone_form_no_member_text(), pg_zone_form_no_member_notice(array(), array()), 'nothing chosen');
	pg_assert_same(pg_zone_form_no_member_text(), pg_zone_form_no_member_notice(array('0', ''), array()), 'no real id');
	pg_assert_same('', pg_zone_form_no_member_notice(array('3'), array()), 'a country');
	// Checkout matches a zone's states only inside its countries
	// (get_valid_zones_for_destination()): states alone match no address.
	pg_assert_same(pg_zone_form_no_member_text(), pg_zone_form_no_member_notice(array(), array('7')), 'states only');
	pg_assert_same('', pg_zone_form_no_member_notice(array('3'), array('7')), 'a country and a state');
}

function test_zone_form_warning_follows_the_countries_only()
{
	$states_only = pg_zone_form_cards(array('name' => 'X', 'base_rate' => '0', 'primary_weight_rate' => '0', 'secondary_weight_rate' => '0', 'item_rate' => '0'), '', '', array(), array('countries' => 0, 'states' => 2));
	$warning = substr($states_only, strpos($states_only, 'id="zone_member_warning"') - 80, 120);

	pg_assert_true(strpos($warning, 'd-none') === false, 'shown for a zone with states only');
	pg_assert_contains("var chosen = \$('#allowed_countries option:selected').length;", $states_only);

	$nothing = pg_zone_form_cards(array('name' => 'X', 'base_rate' => '0', 'primary_weight_rate' => '0', 'secondary_weight_rate' => '0', 'item_rate' => '0'), '', '', array(), array('countries' => 0, 'states' => 0));
	pg_assert_contains(pg_zone_form_member_warning(false), $nothing, 'shown with nothing chosen');
	pg_assert_contains(pg_zone_form_member_warning(false), $states_only, 'shown with a state and no country');

	$country = pg_zone_form_cards(array('name' => 'X', 'base_rate' => '0', 'primary_weight_rate' => '0', 'secondary_weight_rate' => '0', 'item_rate' => '0'), '', '', array(), array('countries' => 1, 'states' => 2));
	pg_assert_contains(pg_zone_form_member_warning(true), $country, 'hidden with a country');
}

// One sentence on the form, after a save and on the list's pill.
function test_zone_form_no_country_sentence()
{
	pg_assert_same('No country is chosen: this zone matches no address.', pg_zone_form_no_member_text());
}

// The help line under States (owner, poll 29): the tax zone form's words.
function test_zone_form_states_help_line()
{
	$html = pg_zone_form_cards(array('name' => 'X', 'base_rate' => '0', 'primary_weight_rate' => '0', 'secondary_weight_rate' => '0', 'item_rate' => '0'), '', '');

	pg_assert_same('Leave a country\'s states unchosen to cover the whole country. Choose states to cover only those.', pg_zone_form_states_help(), 'the words');
	pg_assert_contains('id="allowed_states_help"', $html, 'the help line');
	pg_assert_contains('aria-describedby="allowed_states_help"', $html, 'the picker points at it');
	pg_assert_contains(h(pg_zone_form_states_help()), $html, 'its sentence');
}

function test_zone_form_member_warning_hidden_while_a_member_is_chosen()
{
	$shown = pg_zone_form_member_warning(false);
	$hidden = pg_zone_form_member_warning(true);

	pg_assert_contains('id="zone_member_warning"', $shown);
	pg_assert_contains('pg-tone-amber', $shown);
	pg_assert_contains(h(pg_zone_form_no_member_text()), $shown);
	pg_assert_true(strpos($shown, 'd-none') === false, 'shown with no member');
	pg_assert_contains('d-none', $hidden);
}

function test_zone_form_labels_tell_twin_countries_apart()
{
	$labels = pg_zone_form_labels(
		array(
			// Codes intl does not know: the stored name is the label.
			array('id' => '1', 'name' => 'Vatikan', 'code' => 'XA'),
			array('id' => '2', 'name' => 'Vatikan', 'code' => 'XV'),
			array('id' => '3', 'name' => 'Almanya', 'code' => ''),
		),
		array(
			array('id' => '10', 'name' => 'Roma', 'code' => 'RM', 'country_id' => '1'),
			array('id' => '11', 'name' => 'Roma', 'code' => 'RO', 'country_id' => '1'),
			array('id' => '12', 'name' => 'Roma', 'code' => 'RM', 'country_id' => '2'),
			array('id' => '13', 'name' => 'Lost', 'code' => '', 'country_id' => '99'),
		)
	);

	$countries = array_column($labels['countries'], 'label', 'id');
	pg_assert_same('Vatikan (XA)', $countries['1']);
	pg_assert_same('Vatikan (XV)', $countries['2']);
	pg_assert_true(strpos($countries['3'], '(') === false, 'a name no other row has stays');

	$states = array_column($labels['states'], 'label', 'id');
	pg_assert_same($countries['1'] . ': Roma (RM)', $states['10'], 'a state under a twin country, its own twin');
	pg_assert_same($countries['1'] . ': Roma (RO)', $states['11']);
	pg_assert_same($countries['2'] . ': Roma', $states['12'], 'the country code tells it apart');
	pg_assert_same(': Lost', $states['13'], 'a state with no country row');

	// Two old rows with one code: the stored name tells them apart.
	$same_code = array_column(pg_zone_form_labels(array(
		array('id' => '5', 'name' => 'Vatikan', 'code' => 'XA'),
		array('id' => '6', 'name' => 'Holy See', 'code' => 'XA'),
		array('id' => '7', 'name' => 'holy see', 'code' => 'XA'),
	), array())['countries'], 'label', 'id');
	pg_assert_same('Vatikan', $same_code['5'], 'a label no other row has');
	pg_assert_same('Holy See (XA) – Holy See', $same_code['6']);
	pg_assert_same('holy see (XA) – holy see', $same_code['7']);
}

// The list says after Create, Save and Delete what happened to the zone, as
// All Tax Zones does; the notices of the first zone and of a zone with no
// country follow it.
function test_zone_form_screens_leave_a_notice()
{
	$add = pg_test_read_source(PG_FUNCTIONS_DIR . '/add_zone.php');
	$edit = pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_zone.php');
	$list = pg_test_read_source(PG_FUNCTIONS_DIR . '/view_zones.php');

	pg_assert_contains("(new liveform('view_zones'))->add_notice(lang('The shipping zone has been created.'))", $add, 'Create');
	pg_assert_contains("(new liveform('view_zones'))->add_notice(lang('The shipping zone has been saved.'))", $edit, 'Save');
	pg_assert_contains("(new liveform('view_zones'))->add_notice(lang('The shipping zone has been deleted.'))", $edit, 'Delete');
	pg_assert_true(strpos($add, 'has been created.') < strpos($add, 'This is the first shipping zone'), 'what was done is said first');
	pg_assert_contains('$liveform->output_notices()', $list, 'the list prints the notices');
}
