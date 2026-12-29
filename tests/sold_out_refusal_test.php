<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The refusal of a product that sold out or was disabled while its page was
 * open: one plain sentence with the store name, without the "An error
 * occurred:" heading every other error keeps.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!class_exists('liveform', false)) {
	require_once(PG_FUNCTIONS_DIR . '/liveform.class.php');
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/designer_messages.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// The two boxes a form's errors are printed in: a classic page's and the
// Messages node's. $mark marks the errors on the form it is given.
function sold_out_refusal_test_boxes($mark)
{
	$saved = isset($_SESSION) ? $_SESSION : null;
	$_SESSION = array();

	$form = new liveform('sold_out_refusal_test');
	$mark($form);
	$boxes = array(
		'classic page' => (string) $form->output_errors(),
		'Messages node' => implode('', pg_messages_form_alerts($_SESSION['software']['liveforms']['sold_out_refusal_test'][0])),
	);

	if ($saved === null) {
		unset($_SESSION);
	} else {
		$_SESSION = $saved;
	}

	return $boxes;
}

function test_sold_out_refusal_has_no_heading()
{
	$boxes = sold_out_refusal_test_boxes(function ($form) {
		$form->mark_error('product_id', 'Sorry, Chair is not currently available.', false);
	});

	foreach ($boxes as $name => $html) {
		pg_assert_contains('Sorry, Chair is not currently available.</p>', $html, $name);
		pg_assert_contains('alert-danger', $html, $name . ': the same box');
		pg_assert_false(strpos($html, 'alert-heading') !== false, $name);
		pg_assert_false(strpos($html, lang('An error occurred')) !== false, $name);
	}
}

function test_every_other_error_keeps_its_heading()
{
	$cases = array(
		'an ordinary error' => function ($form) {
			$form->mark_error('quantity', 'Please enter a valid quantity.');
		},
		'a field marked without a sentence' => function ($form) {
			$form->mark_error('quantity');
		},
		'a form error' => function ($form) {
			$form->add_error('Not saved.');
		},
		'an ordinary error beside the refusal' => function ($form) {
			$form->mark_error('product_id', 'Sorry, Chair is not currently available.', false);
			$form->mark_error('quantity', 'Please enter a valid quantity.');
		},
		'the refused field marked again' => function ($form) {
			$form->mark_error('product_id', 'Sorry, Chair is not currently available.', false);
			$form->mark_error('product_id', 'Please choose.');
		},
	);

	foreach ($cases as $case => $mark) {
		foreach (sold_out_refusal_test_boxes($mark) as $name => $html) {
			pg_assert_contains(lang('An error occurred') . ':</h5>', $html, $name . ', ' . $case);
		}
	}
}

// The handler needs a database, so its refusal is read in the source.
function test_sold_out_refusal_names_the_product_as_the_store_does()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/catalog_detail.php');

	pg_assert_contains("'vars' => array(h(pg_tr_data_text(pg_product_store_name(\$short_description, \$name)))))), false);", $source);
	pg_assert_false(strpos($source, "\$product_description") !== false, 'no SKU in front of the name');
}
