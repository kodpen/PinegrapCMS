<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for includes/fn/form_opened_values.php: which columns of a save
 * nobody changed since the form was drawn.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (is_file(PG_FUNCTIONS_DIR . '/includes/fn/form_opened_values.php')) {
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_opened_values.php');
}

function test_a_column_compares_as_it_is_stored()
{
	pg_assert_same('number', pg_form_opened_kind('int(10) unsigned', false));
	pg_assert_same('number_null', pg_form_opened_kind('decimal(6,3)', true));
	pg_assert_same('date', pg_form_opened_kind('datetime', false));
	pg_assert_same('text', pg_form_opened_kind('varchar(100)', true));

	foreach (array(
		array('10', '10.000', 'number'), array('', '0', 'number'), array(null, '', 'number_null'), array(true, '1', 'number'),
		array(false, '', 'number'), array('0000-00-00', '', 'date'), array('2027-01-10 00:00:00', '2027-01-10', 'date'),
		array('2027-01-10 14:30:00', '2027-01-10 14:30', 'date'), array("a\r\nb ", "a\nb", 'text'), array(null, '', 'text'),
	) as $same) {
		pg_assert_same(pg_form_opened_digest($same[0], $same[2]), pg_form_opened_digest($same[1], $same[2]), json_encode($same));
	}

	foreach (array(
		array(null, '0', 'number_null'), array('007', '7', 'text'), array('10', '10.001', 'number'),
		array('2027-01-10', '2027-01-11', 'date'), array('', '0', 'text'),
	) as $other) {
		pg_assert_false(pg_form_opened_digest($other[0], $other[2]) === pg_form_opened_digest($other[1], $other[2]), json_encode($other));
	}
}

function test_only_the_columns_left_as_drawn_are_untouched()
{
	$kinds = array('tax_rate' => 'number_null', 'name' => 'text', 'new_column' => 'text');
	$opened = pg_form_opened_text(array('tax_rate' => '20.000', 'name' => 'Shirt'), $kinds);

	pg_assert_same(array('tax_rate'), pg_form_opened_untouched($opened, array('tax_rate' => '20', 'name' => 'Shirts', 'new_column' => '', 'other' => ''), $kinds));
}

function test_a_form_without_the_field_is_written_as_posted()
{
	foreach (array(null, '', array('a'), 'x', 'name:') as $opened) {
		pg_assert_same(array(), pg_form_opened_untouched($opened, array('name' => ''), array('name' => 'text')));
	}
}

function test_columns_that_belong_together_change_together()
{
	$kinds = array('published' => 'number', 'publish_date' => 'date');
	$opened = pg_form_opened_text(array('published' => '0', 'publish_date' => ''), $kinds);
	$groups = array(array('published', 'publish_date', 'without_kind'));

	pg_assert_same(array(), pg_form_opened_untouched($opened, array('published' => '1', 'publish_date' => '', 'without_kind' => 1), $kinds, $groups));
	pg_assert_same(array('published', 'publish_date'), pg_form_opened_untouched($opened, array('published' => '0', 'publish_date' => '', 'without_kind' => 1), $kinds, $groups));
}

function test_the_hidden_field_is_escaped()
{
	pg_assert_contains('value="&quot;&gt;"', pg_form_opened_field('">'));
}

function test_a_posted_form_takes_what_nobody_changed_from_the_record()
{
	$opened = array('name' => 'Domestic', 'base_rate' => '5,00', 'enabled' => true, 'protected' => false, 'days' => 3, 'zones' => array('4', '9'), 'taxes' => array('GST', 'PST'));
	$own = array('base_rate' => 'amount', 'taxes' => 'rows');
	preg_match('/value="([^"]+)"/', pg_form_opened_fields($opened, $own), $match);

	// What the browser sends of that form with one word typed.
	$post = array('name' => 'Domestic mail', 'base_rate' => '5.00', 'enabled' => '1', 'days' => '3', 'zones' => array('9', '4'), 'taxes' => array('GST', 'PST'), 'other' => 'x', 'opened_values' => $match[1]);
	$now = array('name' => 'Home', 'base_rate' => '7,50', 'enabled' => false, 'protected' => true, 'days' => 0, 'zones' => array(), 'taxes' => array('HST'));
	$kept = pg_form_opened_post($post, $now, $own);
	unset($kept['opened_values']);
	ksort($kept);

	pg_assert_same(array('base_rate' => '7,50', 'days' => '0', 'name' => 'Domestic mail', 'other' => 'x', 'protected' => '1', 'taxes' => array('HST'), 'zones' => array()), $kept,
		'the typed word; the rest as the record says now, a box that is off posting nothing');

	// Each one typed is the person's, and so is a list put in another order where that counts.
	foreach (array('base_rate' => '6,00', 'days' => '4', 'zones' => array('4'), 'taxes' => array('PST', 'GST')) as $field => $typed) {
		pg_assert_same($typed, pg_form_opened_post(array($field => $typed) + $post, $now, $own)[$field], $field);
	}

	$off = $post;
	unset($off['enabled'], $off['zones']);
	$kept = pg_form_opened_post($off, array('enabled' => true, 'zones' => array('1')) + $now, $own);
	pg_assert_same(array(false, false), array(isset($kept['enabled']), isset($kept['zones'])), 'a box taken out and a picker emptied stay so');

	unset($post['opened_values']);
	pg_assert_same($post, pg_form_opened_post($post, $now, $own), 'a form opened before the field existed is taken as posted');
}

function test_a_field_the_form_was_not_drawn_with_is_not_an_emptied_one()
{
	$opened = pg_form_opened_text(array('name' => 'A', 'on' => true), array('name' => 'text', 'on' => 'switch'));
	$now = array('name' => 'B', 'on' => true, 'calendar_9' => true, 'note' => 'kept');
	$kept = pg_form_opened_post(array('name' => 'A', 'opened_values' => $opened), $now);

	pg_assert_same(array('B', '1', 'kept'), array($kept['name'], $kept['calendar_9'], $kept['note']), 'made since the form was drawn: as it is stored');
	pg_assert_same(false, isset($kept['on']), 'one it was drawn with and that is not posted was taken out');
}

function test_a_second_change_before_the_second_save_is_kept_too()
{
	$own = array('rate' => 'amount');
	$first = array('name' => 'A', 'rate' => '1,00', 'days' => 1);
	$second = array('name' => 'A', 'rate' => '2,00', 'days' => 2);
	$third = array('name' => 'A', 'rate' => '3,00', 'days' => 3);
	$post = array('name' => 'Typed', 'rate' => '1,00', 'days' => '1', 'opened_values' => pg_form_opened_text($first, pg_form_opened_field_kinds($first, $own)));

	// Refused, drawn again with what it holds, and saved once more.
	$again = pg_form_opened_post($post, $second, $own);
	pg_assert_same(array('Typed', '2,00', '2'), array($again['name'], $again['rate'], $again['days']));
	pg_assert_contains('value="' . $again['opened_values'] . '"', pg_form_opened_fields($third, $own, $again['opened_values']), 'the form carries on what the refused save left');
	$saved = pg_form_opened_post($again, $third, $own);
	pg_assert_same(array('Typed', '3,00', '3'), array($saved['name'], $saved['rate'], $saved['days']));

	// The typed word taken back before the second save: the name is untouched again.
	$saved = pg_form_opened_post(array('name' => 'A') + $again, array('name' => 'Renamed') + $third, $own);
	pg_assert_same('Renamed', $saved['name']);
}

function test_the_editors_own_spelling_of_a_text_is_no_change()
{
	$stored = '<p>Tea &amp; café "now"</p><p>One<br>two</p>';
	$digest = function ($html) { return pg_form_opened_digest($html, 'html'); };

	pg_assert_same($digest($stored), $digest("<p>Tea&nbsp;&amp; caf&eacute; &quot;now&quot;</p>\r\n\r\n<p>One<br />\r\n\ttwo</p>\r\n"));
	pg_assert_true($digest($stored) !== $digest(str_replace('two', 'two more', $stored)), 'one word more');
	pg_assert_true($digest($stored) !== $digest(str_replace('<p>One', '<p class="lead">One', $stored)), 'another look');
}

function test_the_names_alone_with_groups_and_blank_numbers()
{
	$now = array('all_day' => false, 'start' => '10:00', 'end' => '12:00', 'sort_order' => 0);
	$opened = pg_form_opened_text($now, pg_form_opened_field_kinds($now));
	$groups = array(array('all_day', 'start', 'end'));

	pg_assert_same(array(), pg_form_opened_names($opened, array('start' => '10:00', 'end' => '12:00', 'sort_order' => ''), $now, array(), $groups), 'the record did not change: what is posted is what is stored');
	$now = array('all_day' => true, 'start' => '', 'end' => '', 'sort_order' => 5);
	pg_assert_same(array('all_day', 'start', 'end', 'sort_order'), pg_form_opened_names($opened, array('start' => '10:00', 'end' => '12:00', 'sort_order' => ''), $now, array(), $groups), 'a blank number is 0');
	pg_assert_same(array('sort_order'), pg_form_opened_names($opened, array('start' => '10:00', 'end' => '13:00', 'sort_order' => ''), $now, array(), $groups), 'one of a group changed: the group is written as posted');
	pg_assert_same(array(), pg_form_opened_names(null, array(), $now), 'a form without the hidden field');
}

function test_the_editor_orders_a_tags_attributes()
{
	$digest = function ($html) { return pg_form_opened_digest($html, 'html'); };
	$stored = '<p>See <img src="a.png" alt="A red cup" style="width:10px"> now</p>';

	pg_assert_same($digest($stored), $digest("<p>See <img alt=\"A red cup\" src=\"a.png\" style=\"width:10px\" /> now</p>\r\n"), 'a picture in the text is no change of its own');
	pg_assert_true($digest($stored) !== $digest(str_replace('red', 'blue', $stored)), 'another alt');
	pg_assert_true($digest($stored) !== $digest(str_replace('a.png', 'b.png', $stored)), 'another picture');
}
