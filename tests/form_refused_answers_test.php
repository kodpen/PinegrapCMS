<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Where a sent field was refused the visitor is told in one sentence, and
 * the Site Log names a page and field once a day.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/clock_turn.php');
require_once(PG_FUNCTIONS_DIR . '/liveform.class.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_refused_answers.php');

function test_form_refused_answers_a_page_says_it_once()
{
	$page = '<html><body class="a>b" id=x><p>Hello</p></body></html>';
	$sentence = pg_form_refused_sentence();
	$form = new liveform('form_item_view');
	$form->add_warning($sentence);
	$form->add_warning('Another one');

	$said = pg_form_refused_said($page);
	$left = $form->get_warnings();
	$form->remove_form();

	pg_assert_same(1, substr_count($said, $sentence));
	pg_assert_same(0, strpos($said, '<html><body class="a>b" id=x>'), 'right after the body tag');
	pg_assert_contains('<p>Hello</p></body></html>', $said);
	pg_assert_same($page, pg_form_refused_said($page), 'the next page says nothing');
	pg_assert_false(strpos($left, $sentence), 'nor a record page opened later');
	pg_assert_contains('Another one', $left, 'the other messages stay');
}

function test_form_refused_answers_a_page_that_prints_it_is_left()
{
	$sentence = pg_form_refused_sentence();
	$page = '<body><p>' . $sentence . '</p></body>';

	pg_assert_same($page, pg_form_refused_said($page));
	pg_assert_same('<body></body>', pg_form_refused_said('<body></body>'), 'said by the page itself');
}

function test_form_refused_answers_what_is_no_page_leaves_it_waiting()
{
	$sentence = pg_form_refused_sentence();

	pg_assert_same('{"a":1}', pg_form_refused_said('{"a":1}'));
	pg_assert_contains($sentence, pg_form_refused_said('<BODY></BODY>'));
}

function test_form_refused_answers_the_sentence_names_nothing_in_every_language()
{
	foreach (array('tr', 'de', 'es', 'fr') as $language) {
		$texts = json_decode((string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/local/' . $language . '/s.json'), true);
		$text = $texts['Some answers could not be changed.'] ?? '';

		pg_assert_true(($text !== '') && ($text !== 'Some answers could not be changed.'), $language);
		pg_assert_false(strpos($text, '{var'), $language);
	}
}

function test_form_refused_answers_a_field_is_named_once_a_day_for_a_page()
{
	list($new, $kept) = pg_form_refused_new_today('', 7, array('3', '4'), '2026-05-01');
	pg_assert_same(array(3, 4), $new);

	list($new, $kept) = pg_form_refused_new_today($kept, 7, array('4', '5'), '2026-05-01');
	pg_assert_same(array(5), $new, 'only the one not named yet');

	list($new, $kept) = pg_form_refused_new_today($kept, 8, array('4'), '2026-05-01');
	pg_assert_same(array(4), $new, 'another page');

	list($new, $kept) = pg_form_refused_new_today($kept, 7, array('3', '4', '5'), '2026-05-01');
	pg_assert_same(array(), $new);

	list($new, $kept) = pg_form_refused_new_today($kept, 7, array('4'), '2026-05-02');
	pg_assert_same(array(4), $new, 'the next day');
	pg_assert_same('{"day":"2026-05-02","seen":["7:4"]}', $kept, 'the day before is let go');

	pg_assert_same(array(4), pg_form_refused_new_today('broken', 7, array('4'), '2026-05-02')[0]);
}

function test_form_refused_answers_the_kept_day_fits_its_row()
{
	list($new, $kept) = pg_form_refused_new_today('', 1234567890, range(1000000001, 1000003000), '2026-05-01');

	pg_assert_same(2500, count($new));
	pg_assert_true(strlen($kept) < 65535);
}

function test_form_refused_answers_two_saves_at_once_name_a_field_once()
{
	if (!function_exists('PgFormRefused\\pg_form_refused_to_log')) {
		eval('namespace PgFormRefused;
			function pg_schema_has($table) { return true; }
			function db_value($sql) { return $GLOBALS["_form_refused_kept"]; }
			function pg_config_text_claim($name, $expected, $value) {
				if ($GLOBALS["_form_refused_other"] !== "") {
					$GLOBALS["_form_refused_kept"] = $GLOBALS["_form_refused_other"];
					$GLOBALS["_form_refused_other"] = "";
				}
				if ($GLOBALS["_form_refused_kept"] !== $expected) { return false; }
				$GLOBALS["_form_refused_kept"] = $value;
				return true;
			}
			function pg_form_refused_new_today($kept, $page_id, $ids, $day) { return \pg_form_refused_new_today($kept, $page_id, $ids, $day); }
			' . pg_test_function_source('pg_form_refused_to_log'));
	}

	$fields = array(array('id' => '3', 'label' => 'A'), array('id' => '4', 'label' => 'B'));
	list($first, $second) = pg_test_in_one(PG_TEST_ONE_DAY, function () use ($fields) {
		$GLOBALS['_form_refused_kept'] = '';
		$GLOBALS['_form_refused_other'] = pg_form_refused_new_today('', 7, array(3), date('Y-m-d'))[1];

		return array(\PgFormRefused\pg_form_refused_to_log(7, $fields), \PgFormRefused\pg_form_refused_to_log(7, $fields));
	});

	pg_assert_same(array($fields[1]), $first, 'the other save named the first');
	pg_assert_same(array(), $second);
}

function test_form_refused_answers_every_way_the_save_answers_says_it()
{
	$save = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_submitted_form.php');
	$told = strpos($save, '$save_warnings[] = pg_form_refused_sentence();');

	pg_assert_true($told !== false);
	pg_assert_same(3, substr_count(substr($save, $told), 'foreach ($save_warnings as $save_warning)'), 'the payment page, the page to go to, the list');
	pg_assert_contains('if ($refused_changes) {', substr($save, $told - 200, 200), 'only where a changed answer was refused');

	$page = (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_page.php');
	pg_assert_true(strpos($page, 'pg_form_refused_said($content)') > strpos($page, 'pg_page_cache_store_page($content'), 'never in the kept copy');
	pg_assert_false(pg_page_cache_session_anonymous(array('software' => array('form_refused_sentence' => 'x'))), 'nor is a kept copy given instead');
}
