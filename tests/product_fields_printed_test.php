<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for which custom product fields the buyer's papers print
 * (includes/fn/product_fields_printed.php): the stored ticks however broken,
 * the one question the packing slip and Print Order ask, the tick in Site
 * Settings with its save, and the sentence on the product form.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_fields_printed.php');

// The module in a namespace of its own: field 1 and 2 have a label, 3 has
// none, 4 is not defined; the store is $GLOBALS['fields_printed_test'].
function fields_printed_test_module()
{
	$namespace = 'PgProductFieldsPrintedTest';

	if (!function_exists($namespace . '\\pg_product_field_printed')) {
		$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/product_fields_printed.php');
		$source = substr($source, strpos($source, 'const PG_PRODUCT_FIELDS_PRINTED'));
		// constant() reads a full name, so the labels are looked up in the
		// fixture's namespace.
		$source = str_replace("'ECOMMERCE_CUSTOM_PRODUCT_FIELD_'", "'" . $namespace . "\\\\ECOMMERCE_CUSTOM_PRODUCT_FIELD_'", $source, $count);
		pg_assert_same(1, $count, 'the label is read in one place');

		eval('namespace ' . $namespace . ';
			const ECOMMERCE_CUSTOM_PRODUCT_FIELD_1_LABEL = "Colour";
			const ECOMMERCE_CUSTOM_PRODUCT_FIELD_2_LABEL = "Size";
			const ECOMMERCE_CUSTOM_PRODUCT_FIELD_3_LABEL = "";
			function pg_config_text($name) { return $GLOBALS["fields_printed_test"]["text"]; }
			function pg_config_text_save($name, $value) {
				$GLOBALS["fields_printed_test"]["saved"][] = array($name, $value);
				return $GLOBALS["fields_printed_test"]["ok"]; }
			function pg_audit() { $GLOBALS["fields_printed_test"]["audit"][] = func_get_args(); return true; }
			' . $source);
	}

	return $namespace;
}

function test_product_fields_printed_read()
{
	$all = array(1 => true, 2 => true, 3 => true, 4 => true);

	foreach (array('', null, '{broken', '"text"', '5', 'null', '[]', '{}', array('1' => 0), '{"5":0}', '{"1":null,"2":"x"}') as $text) {
		pg_assert_same($all, pg_product_fields_printed_read($text), 'every field prints for ' . json_encode($text));
	}

	pg_assert_same(array(1 => true, 2 => false, 3 => true, 4 => true), pg_product_fields_printed_read('{"1":1,"2":0,"5":0}'), 'a fifth key is left out');
	pg_assert_same(array(1 => false, 2 => false, 3 => false, 4 => true), pg_product_fields_printed_read('{"1":"0","2":false,"3":0}'), 'the ways a tick is off');
}

function test_product_fields_printed_text_round_trip()
{
	$ticks = array(1 => false, 2 => true, 3 => false, 4 => true);

	pg_assert_same('{"1":0,"2":1,"3":0,"4":1}', pg_product_fields_printed_text($ticks));
	pg_assert_same($ticks, pg_product_fields_printed_read(pg_product_fields_printed_text($ticks)));
	pg_assert_same('{"1":1,"2":0,"3":0,"4":0}', pg_product_fields_printed_text(array(1 => true, 5 => true)), 'four keys, never a fifth');
}

function test_product_field_printed_asks_label_and_tick()
{
	$printed = fields_printed_test_module() . '\\pg_product_field_printed';
	$GLOBALS['fields_printed_test'] = array('text' => '');

	pg_assert_true($printed(1), 'no row: a named field prints');
	pg_assert_true($printed('2'), 'a number as text');
	pg_assert_false($printed(3), 'a field with no label does not');
	pg_assert_false($printed(4), 'nor one whose label is not defined');
	pg_assert_false($printed(5), 'there is no fifth field');

	$GLOBALS['fields_printed_test']['text'] = '{"1":0,"2":1,"3":1,"4":1}';
	pg_assert_false($printed(1), 'its tick is off');
	pg_assert_true($printed(2), 'the other still prints');
	pg_assert_false($printed(3), 'a tick prints no field without a label');
}

function test_product_fields_printed_save()
{
	$save = fields_printed_test_module() . '\\pg_product_fields_printed_save';
	$all = array(1 => true, 2 => true, 3 => true, 4 => true);
	$GLOBALS['fields_printed_test'] = array('text' => '', 'saved' => array(), 'audit' => array(), 'ok' => true);

	pg_assert_true($save($all));
	pg_assert_same(array(), $GLOBALS['fields_printed_test']['saved'], 'nothing is written while every tick stays on');
	pg_assert_same(array(), $GLOBALS['fields_printed_test']['audit'], 'and nothing is audited');

	pg_assert_true($save(array(2 => false) + $all));
	pg_assert_same(array(array('product_fields_printed', '{"1":1,"2":0,"3":1,"4":1}')), $GLOBALS['fields_printed_test']['saved']);
	pg_assert_same(array(array('update', 'settings', 0, array('product_fields_printed' => '{"1":1,"2":1,"3":1,"4":1}'),
		array('product_fields_printed' => '{"1":1,"2":0,"3":1,"4":1}'), 'commerce')), $GLOBALS['fields_printed_test']['audit'], 'one audit line with both sides');

	$GLOBALS['fields_printed_test'] = array('text' => '', 'saved' => array(), 'audit' => array(), 'ok' => false);
	pg_assert_false($save(array(1 => false) + $all), 'a failed write is told');
	pg_assert_same(array(), $GLOBALS['fields_printed_test']['audit'], 'and leaves no audit line');
}

// Heading, cell and column count ask the same question, so a paper's columns
// stay in line whichever tick is off.
function test_product_fields_printed_papers_ask()
{
	foreach (array('print_packing_slip.php' => 2, 'print_order.php' => 6) as $file => $times) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);

		pg_assert_contains("/includes/fn/product_fields_printed.php'", $source, $file . ' loads the module');
		pg_assert_same(0, preg_match_all('/FIELD_\d_LABEL\s*!=/', $source), $file . ' asks no label by itself');

		for ($number = 1; $number <= 4; $number++) {
			pg_assert_same($times, substr_count($source, 'if (pg_product_field_printed(' . $number . '))'), $file . ' field ' . $number);
		}
	}
}

function test_product_fields_printed_screens_say_it()
{
	$form = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/product_builder.php');
	$card = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/settings/commerce.php');
	$save = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/settings/commerce.save.php');

	pg_assert_contains('pg_product_field_printed_sentence(pg_product_field_printed($custom_field_number))', $form, 'the product form says it under each field');
	pg_assert_contains('name="product_fields_printed_card" value="1"', $card, 'the card marks that it drew the ticks');
	pg_assert_contains('id="product_fields_printed_help"', $card, 'the sentence stands at the setting');
	pg_assert_contains("if (post_value('product_fields_printed_card') && pg_schema_has('config_text')) {", $save, 'saved only when drawn');

	foreach (array(true, false) as $printed) {
		pg_assert_contains('packing slip', pg_product_field_printed_sentence($printed), 'the first paper is named');
		pg_assert_contains('printed order', pg_product_field_printed_sentence($printed), 'the second paper is named');
	}

	$tick = pg_product_field_printed_tick(3, true);
	pg_assert_contains('name="product_field_3_printed" id="product_field_3_printed" value="1" checked="checked"', $tick);
	pg_assert_contains('for="product_field_3_printed"', $tick);
	pg_assert_false(strpos(pg_product_field_printed_tick(3, false), 'checked="') !== false, 'off when off');
}
