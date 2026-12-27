<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the marks of a person (includes/fn/person_marks.php): the keys a
 * reset of the encryption key keeps for them, and who reads those keys.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/person_marks.php');

// Cut before or after config.php takes the new key: either key opens all.
function test_person_marks_a_reset_cut_anywhere_loses_no_key()
{
	$first = pg_person_keys_with('', 'one', 'two');
	pg_assert_same(array(), pg_person_keys_open($first, 'one'), 'cut before the file: the key is still the site\'s own');
	pg_assert_same(array('one'), pg_person_keys_open($first, 'two'));

	$second = pg_person_keys_with(pg_person_keys_without($first, 'one'), 'two', 'three');
	pg_assert_same(array('one'), pg_person_keys_open($second, 'two'), 'cut before the file: what it opened, it opens');
	pg_assert_same(array('two', 'one'), pg_person_keys_open($second, 'three'), 'cut after it: every key');

	$tidy = pg_person_keys_without($second, 'two');
	pg_assert_same(array('two', 'one'), pg_person_keys_open($tidy, 'three'));
	pg_assert_same(array(), pg_person_keys_open($tidy, 'two'), 'nothing left of the old seal');
	pg_assert_same(2, count(json_decode($tidy, true)));

	// The new key was not written: what was sealed with it goes.
	pg_assert_same(array('one'), pg_person_keys_open(pg_person_keys_without($second, 'three'), 'two'));
	pg_assert_same(1, count(json_decode(pg_person_keys_without($second, 'three'), true)));
}

function test_person_marks_a_key_is_kept_once()
{
	$row = pg_person_keys_with('', 'one', 'two');
	pg_assert_same($row, pg_person_keys_with($row, 'one', 'two'), 'asked twice');
	pg_assert_same('', pg_person_keys_with('', '', 'two'), 'no key before');
	pg_assert_same('', pg_person_keys_with('', 'two', 'two'), 'the same key');

	// Back to a key the site had: it is the site's own, not a kept one.
	$row = pg_person_keys_without(pg_person_keys_with($row, 'two', 'one'), 'two');
	pg_assert_same(array('two'), pg_person_keys_open($row, 'one'));
}

function test_person_marks_an_entry_that_does_not_open_is_passed_over()
{
	// The key has spaces, which base64 never writes: a short word stands in a
	// sealed value by chance now and then.
	$row = json_decode(pg_person_keys_with('', 'the first key', 'two'), true);
	$row = json_encode(array_merge(array('pgenc2:broken', 'plain', 7, null, pg_sealed_value_seal('else', 'another')), $row));

	pg_assert_same(array('the first key'), pg_person_keys_open($row, 'two'));
	pg_assert_same(array('two', 'the first key'), pg_person_keys_open(pg_person_keys_without(pg_person_keys_with($row, 'two', 'three'), 'two'), 'three'));
	pg_assert_same(array(), pg_person_keys_open('not a list', 'two'));
	pg_assert_same(false, strpos($row, 'the first key'), 'no key stands in it as it is');
	pg_assert_same(null, pg_person_keys_with('', 'one', ''), 'nothing to seal it with');
}

function test_person_marks_no_kept_key_is_the_present_mark_alone()
{
	pg_assert_same(array_values(array_filter(array(pg_privacy_person_token('a@example.com')), 'strlen')), pg_person_marks(array('A@example.com ', '')));
	pg_assert_same('', pg_person_marks_sql(''));
}

// A kept key is opened in one file and its row is named nowhere else.
function test_person_marks_no_other_file_reads_the_kept_keys()
{
	$named = array();

	foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR, FilesystemIterator::SKIP_DOTS)) as $file) {
		$path = str_replace('\\', '/', substr($file->getPathname(), strlen(PG_FUNCTIONS_DIR) + 1));

		if ((substr($path, -4) === '.php') && !preg_match('~^(files|data|vendor|includes/lib)/~', $path) && preg_match('/person_mark_keys|PG_PERSON_KEYS_ROW|pg_person_keys_(open|stored|entries)\(/', (string) file_get_contents($file->getPathname()))) {
			$named[] = $path;
		}
	}

	pg_assert_same(array('includes/fn/person_marks.php'), $named);
}

// Who looks for what a person answered asks for the marks of every key.
function test_person_marks_no_lookup_by_the_present_mark_alone()
{
	foreach (array('fn/marketing_refusal.php', 'fn/form_subscription.php', 'fn/email_answers_unproven.php', 'fn/lone_box_people.php', 'import/write_contact.php') as $file) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/' . $file);
		pg_assert_contains('pg_person_marks', $source, $file);
		pg_assert_same(false, strpos($source, 'pg_privacy_person_token('), $file);
	}

	// A form's answer before the payment is read by pg_email_refused_since().
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/form_gives.php');
	pg_assert_contains('pg_email_refused_since(', $source);
	pg_assert_same(false, strpos($source, 'pg_privacy_person_token('));
}
