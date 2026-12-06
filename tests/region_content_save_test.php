<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the region content save of the page's edit mode
 * (save_region_content.php): its refusals are translated and answered with
 * an error status, which is all the inline editor reads.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The first argument of every output_error() call of the file.
function region_content_save_test_errors()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/save_region_content.php');
	preg_match_all('/output_error\(\s*([^,;]+?)(?:,|\);)/', $source, $matches);

	return $matches[1];
}

function test_region_content_save_refusals_are_translated()
{
	$errors = region_content_save_test_errors();
	pg_assert_true(count($errors) > 0, 'the save has refusals');

	foreach ($errors as $error) {
		if ($error === "'Query failed.'") {
			continue;
		}

		pg_assert_contains('lang(', $error, 'refusal shown in the user\'s language: ' . $error);
	}
}

// The edit mode's inline editor (frontend.src.js) reads only the answer's
// status: a refusal answered 200 showed "Your updates have been saved".
function test_region_content_save_refusals_answer_an_error_status()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/save_region_content.php');
	preg_match_all('/output_error\((.*?)\)(?: or |;)/', $source, $calls);
	pg_assert_true(count($calls[1]) > 0, 'the save has refusals');

	foreach ($calls[1] as $call) {
		pg_assert_true((bool) preg_match('/, (403|500|\$inline_refusal)$/', $call), 'refusal answered with an error status: ' . $call);
	}

	$guard = strpos($source, 'pg_region_content_inline_refusal(');
	pg_assert_true(($guard !== false) && ($guard < strpos($source, '$user = validate_user()')), 'an inline save is checked before the sign-in redirect');
}

function test_region_content_inline_refusal()
{
	pg_assert_same(0, pg_region_content_inline_refusal('5', 'abc', 'abc'), 'signed in with the token');
	pg_assert_same(403, pg_region_content_inline_refusal('', 'abc', 'abc'), 'signed out');
	pg_assert_same(403, pg_region_content_inline_refusal(null, 'abc', 'abc'), 'no session');
	pg_assert_same(403, pg_region_content_inline_refusal('5', 'abc', 'abd'), 'another token');
	pg_assert_same(403, pg_region_content_inline_refusal('5', '', ''), 'no token in the session');
	pg_assert_same(403, pg_region_content_inline_refusal('5', 'abc', array('abc')), 'token posted as an array');
}

// A page region the edit mode opened empty is saved with no id. The inline
// editor keeps no id after the first save, so a second save of the same
// region inserted a second row of that order, and the page, which fills its
// regions by position, showed every later region one place down.
function test_region_content_page_region_slot_found_by_page_order_and_collection()
{
	$asked = array();
	$lookup = function ($sql, $values) use (&$asked) {
		$asked[] = array($sql, $values);

		return '42';
	};

	pg_assert_same(42, pg_pregion_slot_id('7', '2', 'b', $lookup), 'the stored row of that place');
	pg_assert_same(array('7', '2', 'b'), $asked[0][1], 'page, order and collection asked as values');
	pg_assert_contains('pregion_page = ?', $asked[0][0]);
	pg_assert_contains('pregion_order = ?', $asked[0][0]);
	pg_assert_contains('collection = ?', $asked[0][0]);
	pg_assert_contains('ORDER BY pregion_id', $asked[0][0], 'the first row the page shows');

	$none = function ($sql, $values) {
		return null;
	};
	pg_assert_same(0, pg_pregion_slot_id('7', '2', 'a', $none), 'no row yet');
	pg_assert_same(0, pg_pregion_slot_id('7', '0', 'a', $lookup), 'no place 0');
	pg_assert_same(0, pg_pregion_slot_id('', '1', 'a', $lookup), 'no page');
}

function test_region_content_save_reuses_the_stored_page_region()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/save_region_content.php');
	$slot = strpos($source, 'pg_pregion_slot_id(');

	pg_assert_true(($slot !== false) && ($slot < strpos($source, "switch (\$liveform->get_field_value('region_type'))")), 'a page region with no id looks for its stored row before the save');
}
