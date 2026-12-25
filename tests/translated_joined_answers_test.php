<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests of a field's several answers printed as one text on a page in
 * another language (pg_tr_joined_text(), includes/translate/content.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once PG_FUNCTIONS_DIR . '/includes/translate/content.php';

function test_translated_joined_answers()
{
	$en = array('Vejetaryen' => 'Vegetarian', 'Glütensiz' => 'Gluten free', 'Kuruyemiş içerir' => 'Contains nuts');
	$asked = 0;
	$lookup = function ($part) use ($en, &$asked) {
		$asked++;

		return isset($en[$part]) ? array($en[$part], 'text') : null;
	};

	pg_assert_same('Vegetarian, Gluten free, Contains nuts', pg_tr_joined_text('Vejetaryen, Glütensiz, Kuruyemiş içerir', $lookup), 'each answer by its own translation');
	pg_assert_same('Vegetarian, Contains nuts', pg_tr_joined_text(' Vejetaryen, Kuruyemiş içerir ', $lookup), 'the spaces around it are the page\'s');
	pg_assert_same(null, pg_tr_joined_text('Vejetaryen, Acılı', $lookup), 'one without a translation: nothing is half translated');
	pg_assert_same(null, pg_tr_joined_text('Vejetaryen, ', $lookup), 'an empty part is no answer');

	$asked = 0;
	pg_assert_same(null, pg_tr_joined_text('Vejetaryen', $lookup), 'one answer is looked up as it is');
	pg_assert_same(null, pg_tr_joined_text('12,50', $lookup), 'an amount is no list');
	pg_assert_same(null, pg_tr_joined_text(implode(', ', array_fill(0, 31, 'Vejetaryen')), $lookup), 'a long text is no list of answers');
	pg_assert_same(0, $asked, 'and asks for nothing');
}

// The finished page's pass and a widget's own values both ask here.
function test_translated_joined_answers_read_by_the_page_pass()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/translate/content.php');
	$body = substr($source, strpos($source, 'function pg_tr_db_text('), 1600);
	pg_assert_contains('pg_tr_joined_text($value', $body, 'a text without a translation of its own');
}
