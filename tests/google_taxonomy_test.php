<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Google product category picker: the search behind
 * google_taxonomy_action.php (pg_pb_google_taxonomy_search() in
 * product_builder.php), searched over a small map or the shipped list.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/product_builder.php');

/**
 * The ids of a search's answer, in order.
 *
 * @param array $matches
 * @return array
 */
function google_taxonomy_test_ids($matches)
{
	$ids = array();

	foreach ($matches as $match) {
		$ids[] = $match['id'];
	}

	return $ids;
}

/**
 * The shipped list of one language, id => path.
 *
 * @param string $locale
 * @return array
 */
function google_taxonomy_test_shipped($locale)
{
	$decoded = decode_json((string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/google_taxonomy/google_taxonomy_' . $locale . '.json'));

	return is_array($decoded) ? $decoded : array();
}

// "garden" listed 5 of the 26 categories named after a garden: the scan
// stopped at 120 matches of any kind, most of them children of "Home &
// Garden", so "Lawn & Garden", further down the list, was never shown.
function test_google_taxonomy_search_scans_on_for_leaf_matches()
{
	$map = array();

	for ($i = 1; $i <= 10; $i++) {
		$map[(string) (1000 + $i)] = 'Home & Garden > Room ' . $i;
	}

	$map['2000'] = 'Home & Garden > Lawn & Garden';

	pg_assert_same(array('2000', '1001'), google_taxonomy_test_ids(pg_pb_google_taxonomy_search('garden', 2, $map)));

	$found = pg_pb_google_taxonomy_search('garden', 30, google_taxonomy_test_shipped('en'));
	$paths = array();

	foreach ($found as $match) {
		$paths[] = $match['path'];
	}

	pg_assert_true(in_array('Home & Garden > Lawn & Garden', $paths, true), '"Lawn & Garden" is offered for "garden"');
}

// Turkish letters and case on both sides, over the shipped Turkish list.
function test_google_taxonomy_search_folds_turkish_case()
{
	$map = google_taxonomy_test_shipped('tr');

	pg_assert_true(count(pg_pb_google_taxonomy_search('İNTERKOM', 30, $map)) > 0, 'İNTERKOM finds İnterkomlar');
	pg_assert_true(count(pg_pb_google_taxonomy_search('canta', 30, $map)) > 0, 'canta finds Çanta');
	pg_assert_same(array(), pg_pb_google_taxonomy_search('a', 30, $map));
	pg_assert_same(array(), pg_pb_google_taxonomy_search('   ', 30, $map));
}

// An id typed or pasted found nothing, though the field's own help says to
// type the category or its number, and Google's list (en-US.txt) is "id -
// path" lines. A number now finds its own category and no other: "12" still
// does not match every path or id holding those digits.
function test_google_taxonomy_search_finds_an_exact_id()
{
	$map = array(
		'1'   => 'Animals & Pet Supplies',
		'12'  => 'Animals & Pet Supplies > Pet Supplies',
		'371' => 'Home & Garden > Kitchen & Dining',
		'512' => 'Room 12',
	);

	pg_assert_same(array('371'), google_taxonomy_test_ids(pg_pb_google_taxonomy_search('371', 30, $map)));
	pg_assert_same(array('12'), google_taxonomy_test_ids(pg_pb_google_taxonomy_search(' 12 ', 30, $map)));
	pg_assert_same(array('371'), google_taxonomy_test_ids(pg_pb_google_taxonomy_search('371 - Home & Garden > Kitchen & Dining', 30, $map)));
	pg_assert_same(array(), pg_pb_google_taxonomy_search('99999', 30, $map));
	pg_assert_same('Home & Garden > Kitchen & Dining', pg_pb_google_taxonomy_search('371', 30, $map)[0]['path']);
}

// A path typed with other spacing round ">" found nothing: the list writes
// every step as " > ".
function test_google_taxonomy_search_reads_a_typed_path()
{
	$map = array(
		'371' => 'Home & Garden > Kitchen & Dining',
		'372' => 'Home & Garden > Kitchen & Dining > Cookware',
	);

	pg_assert_same(array('371', '372'), google_taxonomy_test_ids(pg_pb_google_taxonomy_search('home & garden>kitchen', 30, $map)));
	pg_assert_same(array('372'), google_taxonomy_test_ids(pg_pb_google_taxonomy_search('Kitchen  &   Dining >Cookware', 30, $map)));
}

// A stored id is shown as its path; a value no longer in the list, or typed
// as text, is shown as stored.
function test_google_taxonomy_lookup_keeps_unknown_values()
{
	pg_assert_same('', pg_pb_google_taxonomy_lookup(''));
	pg_assert_same('Some > Typed Path', pg_pb_google_taxonomy_lookup('Some > Typed Path'));
	pg_assert_same('99999999', pg_pb_google_taxonomy_lookup('99999999'));
}

// A signed-out search was sent to the login page, whose HTML the picker
// cannot read, so every search said "No results". The endpoint answers JSON
// with the reason before validate_user() can redirect.
function test_google_taxonomy_action_answers_signed_out_in_json()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/google_taxonomy_action.php');

	$check = strpos($source, "if (!isset(\$_SESSION['sessionuserid'])");
	$validate = strpos($source, '$user = validate_user();');

	pg_assert_true($check !== false && $validate !== false && $check < $validate, 'the session is checked before validate_user()');
	pg_assert_contains("pg_gt_respond(array('error' => lang('You have not logged in", substr($source, $check, $validate - $check));
}
