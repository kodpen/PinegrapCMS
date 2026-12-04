<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the kind of a designed form field (form_fields.rules `kind`,
 * includes/fn/custom_form_kind.php) and the "Star rating" field: the kind's
 * one shape, what a field is without one, the rating's options and its
 * answer as plain text.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!function_exists('pg_cf_field_kind')) {
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/custom_form_kind.php');
}

function test_custom_form_rating_kind_clean()
{
	pg_assert_same(array('is' => 'rating', 'count' => 5, 'shape' => 'star'),
		pg_cf_kind_clean(array('is' => 'rating')), 'defaults: five stars');
	pg_assert_same(array('is' => 'rating', 'count' => 7, 'shape' => 'heart'),
		pg_cf_kind_clean(array('is' => 'rating', 'count' => '7', 'shape' => 'heart', 'extra' => 1), 'radio button'),
		'count as text, unknown keys dropped');
	pg_assert_same(3, pg_cf_kind_clean(array('is' => 'rating', 'count' => 1))['count'], 'count at least 3');
	pg_assert_same(10, pg_cf_kind_clean(array('is' => 'rating', 'count' => 40))['count'], 'count at most 10');
	pg_assert_same('star', pg_cf_kind_clean(array('is' => 'rating', 'shape' => 'moon'))['shape'], 'unknown shape is a star');
	pg_assert_same(null, pg_cf_kind_clean(array('is' => 'rating'), 'text box'), 'a rating is a radio group only');
	pg_assert_same(null, pg_cf_kind_clean(array('is' => 'slider')), 'unknown kind');
	pg_assert_same(null, pg_cf_kind_clean('rating'), 'not an array');
	pg_assert_same(null, pg_cf_kind_clean(array('count' => 5)), 'no is');
}

function test_custom_form_rating_field_kind()
{
	pg_assert_same(array('is' => 'rating', 'count' => 4, 'shape' => 'number'),
		pg_cf_field_kind(array('type' => 'radio button', 'rules' => '{"kind":{"is":"rating","count":4,"shape":"number"}}')),
		'kind from stored JSON');
	pg_assert_same(array('is' => 'rating', 'count' => 5, 'shape' => 'star'),
		pg_cf_field_kind(array('type' => 'radio button', 'rules' => array('kind' => array('is' => 'rating')))),
		'kind from an array');
	pg_assert_same(array('is' => 'text box'),
		pg_cf_field_kind(array('type' => 'text box', 'rules' => '{"kind":{"is":"rating"}}')),
		'a kind that does not fit the type is ignored');
	pg_assert_same(array('is' => 'radio button'), pg_cf_field_kind(array('type' => 'radio button', 'rules' => null)), 'no rules');
	pg_assert_same(array('is' => 'radio button'), pg_cf_field_kind(array('type' => 'radio button', 'rules' => 'not json')), 'broken JSON');
	pg_assert_same(array('is' => ''), pg_cf_field_kind(null), 'not a field');
}

function test_custom_form_rating_options()
{
	pg_assert_same(array('1', '2', '3', '4', '5'), pg_cf_rating_options(5), 'the numbers as text');
	pg_assert_same(3, count(pg_cf_rating_options(0)), 'at least 3');
	pg_assert_same(10, count(pg_cf_rating_options(99)), 'at most 10');
}

function test_custom_form_rating_answer_text()
{
	$rating = array('type' => 'radio button', 'rules' => '{"kind":{"is":"rating","count":5}}');
	pg_assert_same('4 / 5', pg_cf_kind_answer_text($rating, '4'), 'a rating shows "4 / 5"');
	pg_assert_same('5 / 5', pg_cf_kind_answer_text($rating, ' 5 '), 'spaces around the number');
	pg_assert_same('6', pg_cf_kind_answer_text($rating, '6'), 'past the count stays as stored');
	pg_assert_same('0', pg_cf_kind_answer_text($rating, '0'), 'zero stays as stored');
	pg_assert_same('', pg_cf_kind_answer_text($rating, ''), 'no answer stays empty');
}

// Parity: a field that is not a rating keeps its answer byte for byte.
function test_custom_form_rating_parity()
{
	$plain = array('type' => 'radio button', 'rules' => '{"shown_when":{"field":"a","answers":["b"]}}');
	pg_assert_same('4', pg_cf_kind_answer_text($plain, '4'), 'a plain radio group');
	pg_assert_same("Line 1\nLine 2", pg_cf_kind_answer_text(array('type' => 'text area', 'rules' => null), "Line 1\nLine 2"), 'a text area');
	pg_assert_same('3', pg_cf_kind_answer_text(array('type' => 'text box', 'rules' => '{"kind":{"is":"rating"}}'), '3'), 'a kind on the wrong type');
}
