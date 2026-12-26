<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the tax zone form shared by add_tax_zone.php and
 * edit_tax_zone.php (includes/forms/tax_zone_form.php): the country and
 * state options, the posted link ids, the name field of each screen, both
 * screens drawing the one set of cards, a blank name refused with the form
 * drawn again, and the states listed under their country's shown name.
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
require_once(PG_FUNCTIONS_DIR . '/includes/forms/tax_zone_form.php');

function test_tax_zone_form_option_list_keeps_the_order()
{
	$items = array(
		array('id' => '1', 'label' => 'Austria'),
		array('id' => '2', 'label' => 'Belgium'),
		array('id' => '3', 'label' => 'Chile & Peru'),
	);

	pg_assert_same(
		'<option value="1">Austria</option><option value="2">Belgium</option><option value="3">Chile &amp; Peru</option>',
		pg_tax_zone_form_option_list($items, array()),
		'nothing chosen: the given order, labels escaped');

	pg_assert_same(
		'<option value="1">Austria</option><option value="2">Belgium</option><option value="3" selected="selected">Chile &amp; Peru</option>',
		pg_tax_zone_form_option_list($items, array(3)),
		'the chosen one selected in its place; ids compared as text');
}

function test_tax_zone_form_link_ids()
{
	pg_assert_same(array('4', '7'), pg_tax_zone_form_link_ids(array('4', '', '0', 7)), 'empty and zero values are dropped, the rest as text');
	pg_assert_same(array('2'), pg_tax_zone_form_link_ids(array(array('1'), '2')), 'a nested value is skipped');
	pg_assert_same(array(), pg_tax_zone_form_link_ids(null), 'nothing posted');
	pg_assert_same(array(), pg_tax_zone_form_link_ids('5'), 'not a list');
}

function test_tax_zone_form_cards_name_field()
{
	$create = pg_tax_zone_form_cards(null, '', '');
	pg_assert_contains('maxlength="50" value="" placeholder="Tax Zone Name" class="form-control" required />', $create, 'create shows a placeholder, the name required');
	pg_assert_contains('name="tax_rates[]" required aria-label="Rate (%)" class="form-control"', $create, 'create leaves the rate empty');

	$edit = pg_tax_zone_form_cards(array('name' => 'EU "VAT"', 'tax_rate' => '20'), '<option value="1">A</option>', '');
	pg_assert_contains('maxlength="50" value="EU &quot;VAT&quot;" placeholder="Tax Zone Name" class="form-control" required />', $edit, 'edit shows the stored name, escaped');
	pg_assert_contains('name="tax_rates[]" required value="20" aria-label="Rate (%)" class="form-control"', $edit, 'edit shows the stored rate');
	pg_assert_contains('multiple="multiple" aria-describedby="tax_zone_member_warning"><option value="1">A</option></select>', $edit, 'the options go into the country list');

	$zero = pg_tax_zone_form_cards(array('name' => 'Exempt', 'tax_rate' => '0.000'), '', '');
	pg_assert_contains('name="tax_rates[]" required value="0" aria-label="Rate (%)" class="form-control"', $zero, 'a zero rate stays 0, not an empty box');
}

function test_tax_zone_form_both_screens_draw_the_shared_cards()
{
	foreach (array('add_tax_zone.php', 'edit_tax_zone.php') as $file) {
		$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
		pg_assert_contains('pg_tax_zone_form_cards(', $source, $file . ' draws the shared cards');
		pg_assert_contains('pg_store_tax_zone_save(', $source, $file . ' writes through the shared tax zone function');
		pg_assert_contains('validate_token_field()', $source, $file . ' checks the token');
		pg_assert_contains('validate_ecommerce_access($user)', $source, $file . ' keeps its gate');
		pg_assert_contains('pg_zone_taxes_typed($values[\'taxes\'])', $source, $file . ' reads the taxes the form has read');
		pg_assert_same(0, substr_count($source, '$_POST[\'tax_rate'), $file . ' never casts a raw posted rate (a list would warn)');
	}
	pg_assert_same(0, substr_count((string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_tax_zone.php'), '(string) ($_POST[\'name\']'), 'a deleted zone name sent as a list is no warning');
}

function test_tax_zone_form_post_values()
{
	$values = pg_tax_zone_form_post_values(array('name' => '  EU VAT ', 'tax_names' => array(''), 'tax_rates' => array('8,25'), 'allowed_countries' => array('3', '', '4'), 'allowed_states' => 'x'));
	pg_assert_same('EU VAT', $values['name'], 'the name is trimmed');
	pg_assert_same(array(array('name' => '', 'rate' => '8,25')), $values['taxes'], 'the rate is kept as typed');
	pg_assert_same(array('3', '4'), $values['allowed_countries'], 'the chosen countries');
	pg_assert_same(array(), $values['allowed_states'], 'a non-list is no choice');

	$missing = pg_tax_zone_form_post_values(array('name' => array('x')));
	pg_assert_same('', $missing['name'], 'a non-scalar name is empty');
	pg_assert_same(array(array('name' => '', 'rate' => '')), $missing['taxes'], 'a missing rate is empty');
}

function test_tax_zone_form_name_error()
{
	pg_assert_same('', pg_tax_zone_form_name_error('EU VAT'), 'a name passes');
	pg_assert_same(lang('Enter a name.'), pg_tax_zone_form_name_error(''), 'a blank name is refused');
	pg_assert_same(lang('Enter a name.'), pg_tax_zone_form_name_error("  \t"), 'spaces only are refused');
}

// A blank name was stored and listed as an empty row of All Tax Zones; both
// screens now draw the form again with what was typed and the message.
function test_tax_zone_form_screens_refuse_a_blank_name()
{
	foreach (array('add_tax_zone.php', 'edit_tax_zone.php') as $file) {
		$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
		pg_assert_contains('pg_tax_zone_form_name_error($values[\'name\'])', $source, $file . ' checks the name');
		pg_assert_contains('pg_tax_zone_form_cards($values, $choices[\'countries\'], $choices[\'states\'], $errors', $source, $file . ' draws the message');
		pg_assert_same(0, substr_count($source, "(string) (\$_POST['name'] ?? ''), \$tax_rate"), $file . ' writes the trimmed name, not the posted one');
	}

	$edit = pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_tax_zone.php');
	pg_assert_contains("if ((\$_POST['submit_delete'] ?? '') != 'Delete') {\n        \$values = pg_tax_zone_form_post_values(\$_POST);", $edit, 'delete is never held back by the name');

	$html = pg_tax_zone_form_cards(array('name' => '', 'tax_rate' => '18'), '', '', array('name' => 'Enter a name.'));
	pg_assert_contains('class="form-control is-invalid" required aria-invalid="true" aria-describedby="name-error" />', $html, 'the name box is marked');
	pg_assert_contains('<div id="name-error" class="invalid-feedback d-block">Enter a name.</div>', $html, 'the message under the name');
	pg_assert_contains('name="tax_rates[]" required value="18" aria-label="Rate (%)" class="form-control"', $html, 'the typed rate is kept');
}

// The screens are laid out as a form column, a sticky status column with a
// Summary that follows the fields and a sticky save bar.
function test_tax_zone_form_wide_layout()
{
	$html = pg_tax_zone_form_cards(array('name' => 'EU <b>', 'tax_rate' => '8.250'), '<option value="1" selected="selected">A</option><option value="2" selected="selected">B</option>', '<option value="3">C</option>');
	pg_assert_contains('<div class="col-12 lg:col-8 2xl:col-9 order-1">', $html, 'the form column');
	pg_assert_contains('<div class="col-12 lg:col-4 2xl:col-3 order-2">', $html, 'the status column');
	pg_assert_contains('<span id="tax_zone_summary_name">EU &lt;b&gt;</span>', $html, 'the Summary names the zone, escaped');
	pg_assert_contains('">' . h(pg_tax_zone_form_rate_label('8.25')) . '</span>', $html, 'the Summary shows the rate as the list writes it');
	pg_assert_contains('data-template="' . h(lang('{var:1}%')) . '"', $html, 'the live Summary has the localized template');
	pg_assert_contains('<span id="tax_zone_summary_rate" data-template="' . h(lang('{var:1}%')) . '" data-decimal="' . h(pg_number_separators()['decimal']) . '"></span>', pg_tax_zone_form_cards(null, '', ''), 'an empty rate leaves the row empty');
	pg_assert_contains('<span id="tax_zone_summary_countries">2</span>', $html, 'the Summary counts the picked countries');
	pg_assert_contains('<span id="tax_zone_summary_states">0</span>', $html, 'the Summary counts the picked states');

	$with_rows = pg_tax_zone_form_cards(null, '', '', array(), pg_tax_zone_form_status_row('Last Modified', 'now'));
	pg_assert_contains('<dt class="fw-normal">Last Modified</dt>', $with_rows, 'the screen adds its own Summary rows');

	$layout = pg_tax_zone_form_layout('CARDS', '<button>X</button>');
	pg_assert_contains('<div class="row">CARDS', $layout, 'the columns go into the row');
	pg_assert_contains('position-sticky" style="bottom:0; z-index:3;"', $layout, 'the save bar sticks to the bottom');
	pg_assert_contains('justify-content-center"><button>X</button>', $layout, 'the buttons go into the bar');

	foreach (array('add_tax_zone.php', 'edit_tax_zone.php') as $file) {
		pg_assert_contains('pg_tax_zone_form_layout(', pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file), $file . ' uses the shared layout');
	}
}

// The pickers name countries and states as the shipping zone form, the
// overlap box and All Tax Zones do (pg_zone_form_labels()): in the panel's
// language, ordered by that name, and two rows of one name told apart.
// Before, the tax form wrote two "Vatikan" rows alike.
function test_tax_zone_form_pickers_tell_twins_apart()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/forms/tax_zone_form.php');
	$choices = substr($source, strpos($source, 'function pg_tax_zone_form_choices('));
	$choices = substr($choices, 0, strpos($choices, "\n}\n"));

	pg_assert_contains('pg_zone_form_labels(', $choices, 'the pickers are named through pg_zone_form_labels()');
	pg_assert_same(0, substr_count($source, 'ORDER BY countries.name'), 'not ordered by the stored country name');

	$labels = pg_zone_form_labels(
		array(array('id' => '1', 'name' => 'Vatikan', 'code' => 'XA'), array('id' => '2', 'name' => 'Vatikan', 'code' => 'XV')),
		array(array('id' => '10', 'name' => 'Roma', 'code' => 'RM', 'country_id' => '1'))
	);
	$countries = array_column($labels['countries'], 'label', 'id');
	pg_assert_true($countries['1'] !== $countries['2'], 'two countries of one name read apart');
}

function test_tax_zone_form_rate_label()
{
	pg_assert_same('', pg_tax_zone_form_rate_label(''), 'no rate, no sign');
	pg_assert_same(lang(array('string' => '{var:1}%', 'vars' => array(pg_format_number(8.25, 2)))), pg_tax_zone_form_rate_label('8.25'), 'the decimals the rate has, in the panel separators');
	pg_assert_same(lang(array('string' => '{var:1}%', 'vars' => array(pg_format_number(20, 0)))), pg_tax_zone_form_rate_label('20'), 'a whole rate has no decimals');
	pg_assert_contains('pg_list_when(', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_tax_zone.php'), 'Last Modified says who, as every list does');
	pg_assert_contains('formnovalidate', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_zone.php'), 'Delete is not held back by an empty name');
}

// The fields carry the Summary's words, not the shipping form's.
function test_tax_zone_form_field_names()
{
	$cards = pg_tax_zone_form_cards(null, '', '');

	pg_assert_contains('<label for="allowed_countries" class="form-label">Countries</label>', $cards, 'Countries');
	pg_assert_contains('<label for="allowed_states" class="form-label">States</label>', $cards, 'States');
	pg_assert_false(strpos($cards, 'Allowed Countries') !== false, 'no Allowed Countries');
	pg_assert_false(strpos($cards, 'Allowed States') !== false, 'no Allowed States');
	pg_assert_contains('data-placeholder="Click to select country(s)"', $cards, 'the placeholder stays');
}

// No country chosen: the shipping zone form's mark with the tax sentence,
// drawn always and hidden while a country is chosen; states do not count.
function test_tax_zone_form_no_country_mark()
{
	$none = pg_tax_zone_form_cards(null, '', '<option value="7" selected="selected">US: WA</option>');
	$some = pg_tax_zone_form_cards(null, '<option value="1" selected="selected">Austria</option>', '');

	pg_assert_contains(pg_zone_no_country_mark('tax_zone_member_warning', pg_tax_zone_form_no_country_text(), false), $none, 'shown with states only, the shared markup');
	pg_assert_contains(pg_zone_no_country_mark('tax_zone_member_warning', pg_tax_zone_form_no_country_text(), true), $some, 'hidden with a country');
	pg_assert_contains('pg-pill pg-tone-amber', $none, 'the amber pill');
	pg_assert_contains('No country is chosen: this zone taxes no address.', $none, 'the tax sentence');
	pg_assert_contains('classList.toggle("d-none", this.selectedOptions.length > 0)', $none, 'the picker toggles it');

	// The shipping form draws the one helper too.
	pg_assert_same(pg_zone_no_country_mark('zone_member_warning', pg_zone_form_no_member_text(), false), pg_zone_form_member_warning(false), 'one helper');
}

function test_tax_zone_form_no_country_notice()
{
	pg_assert_same(pg_tax_zone_form_no_country_text(), pg_tax_zone_form_no_country_notice(array()), 'nothing chosen');
	pg_assert_same(pg_tax_zone_form_no_country_text(), pg_tax_zone_form_no_country_notice(array('0', '')), 'no real id');
	pg_assert_same('', pg_tax_zone_form_no_country_notice(array('3')), 'a country');

	foreach (array('add_tax_zone.php', 'edit_tax_zone.php') as $file) {
		$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
		pg_assert_contains("pg_tax_zone_form_saved_warnings(\$liveform_view_tax_zones", $source, $file . ' leaves the warnings for the list after a save');
	}

	$form = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/forms/tax_zone_form.php');
	$start = strpos($form, 'function pg_tax_zone_form_saved_warnings(');
	$body = substr($form, $start, strpos($form, "\nfunction ", $start + 10) - $start);

	pg_assert_contains("pg_tax_zone_form_no_country_notice(\$values['allowed_countries'] ?? array())", $body, 'the countries checked after a save');
	pg_assert_contains('$liveform->add_warning(', $body, 'the warning left for the list');
}

// Under States the form says how a zone with none of a country's states
// covers the whole country (owner, poll 29).
function test_tax_zone_form_states_help_line()
{
	$html = pg_tax_zone_form_cards(null, '', '');

	pg_assert_contains('id="allowed_states_help"', $html, 'the help line');
	pg_assert_contains('aria-describedby="allowed_states_help"', $html, 'the picker points at it');
	pg_assert_contains(h(pg_tax_zone_form_states_help()), $html, 'its sentence');
	pg_assert_same('Leave a country\'s states unchosen to cover the whole country. Choose states to cover only those.', pg_tax_zone_form_states_help(), 'the words');
}

// A zone covers a country on the whole-country level when it lists none of
// its states, and a state when it lists the state's country too.
function test_tax_zone_form_levels()
{
	// States 40 and 41 are in country 1, 50 in country 2.
	$state_country = array(40 => 1, 41 => 1, 50 => 2);

	pg_assert_same(array('countries' => array(1, 2), 'states' => array()), pg_tax_zone_form_levels(array('1', '2'), array(), $state_country), 'two whole countries');
	pg_assert_same(array('countries' => array(2), 'states' => array(40)), pg_tax_zone_form_levels(array(1, 2), array(40), $state_country), 'a state narrows its country');
	pg_assert_same(array('countries' => array(1), 'states' => array()), pg_tax_zone_form_levels(array(1), array(50), $state_country), 'a state without its country covers nothing');
}

// Another zone on the same level is named with the one charged, the older.
function test_tax_zone_form_overlaps()
{
	$state_country = array(40 => 1, 41 => 1);
	$others = array(
		array('id' => 9, 'name' => 'Later', 'countries' => array(1), 'states' => array()),
		array('id' => 3, 'name' => 'Older', 'countries' => array(1), 'states' => array()),
		array('id' => 4, 'name' => 'Texas', 'countries' => array(1), 'states' => array(40)),
		array('id' => 7, 'name' => 'Self', 'countries' => array(1), 'states' => array()),
	);

	$rows = pg_tax_zone_form_overlaps(7, array(1), array(), $others, $state_country);

	pg_assert_same(2, count($rows), 'two whole-country zones on the same country; the state zone is another level');
	pg_assert_same(array('country', 1, 3, 'Older', true), array_values($rows[0]), 'the older one first, it is charged');
	pg_assert_same(array('country', 1, 9, 'Later', false), array_values($rows[1]), 'this zone is charged over a later one');

	$rows = pg_tax_zone_form_overlaps(2, array(1), array(40), $others, $state_country);

	pg_assert_same(1, count($rows), 'a named state meets the zone naming it');
	pg_assert_same(array('state', 40, 4, 'Texas', false), array_values($rows[0]), 'this zone is older');

	$rows = pg_tax_zone_form_overlaps(0, array(1), array(), $others, $state_country);

	pg_assert_true($rows[0]['other_charged'] && $rows[1]['other_charged'] && $rows[2]['other_charged'], 'a zone not yet saved is the newest');
	pg_assert_same(array(), pg_tax_zone_form_overlaps(7, array(), array(), $others, $state_country), 'no country: nothing');
}

// The sentence names the place, the other zone and the one charged.
function test_tax_zone_form_overlap_text()
{
	$other = pg_tax_zone_form_overlap_text(array('other_charged' => true, 'zone_name' => 'EU'), 'Germany');
	$own = pg_tax_zone_form_overlap_text(array('other_charged' => false, 'zone_name' => 'EU'), 'Germany');

	pg_assert_same('Germany is covered by the tax zone EU too: EU is charged there, as the older zone.', $other, 'the other zone charged');
	pg_assert_same('Germany is covered by the tax zone EU too: this zone is charged there, as the older zone.', $own, 'this zone charged');
	pg_assert_same('', pg_tax_zone_form_overlap_box(array()), 'no box with no overlap');
}

// The list says after Create, Save and Delete, and warns once after a save.
function test_tax_zone_screens_leave_a_notice()
{
	$add = pg_test_read_source(PG_FUNCTIONS_DIR . '/add_tax_zone.php');
	$edit = pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_tax_zone.php');

	pg_assert_contains("add_notice(lang('The tax zone has been created.'))", $add, 'Create');
	pg_assert_contains("add_notice(lang('The tax zone has been saved.'))", $edit, 'Save');
	pg_assert_contains("add_notice(lang('The tax zone has been deleted.'))", $edit, 'Delete');
	pg_assert_contains('pg_tax_zone_form_saved_warnings(', $add, 'Create warns');
	pg_assert_contains('pg_tax_zone_form_saved_warnings(', $edit, 'Save warns');
	pg_assert_contains('pg_tax_zone_form_overlap_box(', $edit, 'Edit shows the overlap');
}

// Delete is formnovalidate, so the name box may hold anything when it is
// pressed: the Site Log line and the tax_zone.deleted webhook name the zone
// as stored, as the API's delete does, never the box's text.
function test_tax_zone_delete_names_the_stored_zone()
{
	$edit = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_tax_zone.php');

	pg_assert_same(0, substr_count($edit, "\$_POST['name']"), 'the delete never reads the name box');
	pg_assert_contains("db_value(\"SELECT name FROM tax_zones WHERE id = '\" . \$id . \"'\")", $edit, 'the delete reads the stored name');
}
