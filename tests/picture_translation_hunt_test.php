<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the faults found in the texts of a Design Canvas picture in the
 * site's translation: a removed language takes its pictures and rows along,
 * a translation emptied from the Workspace assistant turns a drawn picture
 * out of date, and a language's picture drawn in the browser is kept only
 * while its document and words are still the ones it was drawn from.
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

// The source of one function in a file under the software directory.
function picture_translation_hunt_body($file, $function)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
	$start = strpos($source, "\nfunction " . $function . '(');

	if ($start === false) {
		return '';
	}

	$end = strpos($source, "\nfunction ", $start + 1);

	return substr($source, $start, ($end === false) ? strlen($source) : $end - $start);
}

// A removed language's rows go and each of its pictures is deleted; a
// code that is no language code touches nothing.
function test_picture_translation_hunt_language_forget()
{
	$asked = array();
	$deleted = array();
	$query = function ($sql) use (&$asked) {
		$asked[] = $sql;

		return (strpos($sql, 'SELECT') === 0) ? array(array('picture_file_id' => '41'), array('picture_file_id' => '42')) : true;
	};
	$delete = function ($id) use (&$deleted) {
		$deleted[] = $id;
	};

	pg_assert_same(2, pg_picture_tr_language_forget_with('de', $query, $delete), 'two pictures deleted');
	pg_assert_same(array(41, 42), $deleted, 'each picture of the language');
	pg_assert_same(2, count($asked), 'one read and one delete');
	pg_assert_true(strpos($asked[0], "language = 'de'") !== false, 'the pictures of that language are read');
	pg_assert_true(strpos($asked[1], "DELETE FROM file_translation WHERE language = 'de'") === 0, 'the language rows go');

	$asked = array();
	$deleted = array();
	pg_assert_same(0, pg_picture_tr_language_forget_with("de' OR '1", $query, $delete), 'a bad code deletes nothing');
	pg_assert_same(array(), $asked, 'a bad code asks nothing');
}

// Removing a target language removes its pictures with its translations,
// so a language added again never shows a picture drawn with words that
// are gone.
function test_picture_translation_hunt_purge_forgets_pictures()
{
	$body = picture_translation_hunt_body('includes/translate/store.php', 'pg_tr_language_purge');

	pg_assert_true(strpos($body, 'pg_picture_tr_language_forget(') !== false, 'the purge forgets the language pictures');
}

// A translation emptied in the Workspace assistant turns the drawn pictures
// that used it out of date, as an emptied box on the Translations screen does.
function test_picture_translation_hunt_assist_removed()
{
	$body = picture_translation_hunt_body('includes/workspace/assist_translation.php', 'ws_assist_tr_write');
	$delete = strpos($body, 'DELETE FROM translations');
	$removed = strpos($body, 'pg_picture_tr_translations_removed(');

	pg_assert_true($delete !== false, 'the delete is found');
	pg_assert_true(($removed !== false) && ($removed > $delete), 'the pictures go out of date after the delete');
}

// A browser's picture is kept only when the stamp read again after the
// picture was taken is still the posted one, as the server's draw does.
function test_picture_translation_hunt_draw_rechecks_stamp()
{
	$body = picture_translation_hunt_body('includes/fn/picture_translation.php', 'pg_picture_tr_draw_answer');
	$drawn = strpos($body, '$drawn = ');
	$again = strpos($body, 'pg_picture_tr_stamp(', (int) $drawn);
	$keep = strpos($body, 'pg_picture_tr_keep(');

	pg_assert_true($drawn !== false && $keep !== false, 'the draw and the keep are found');
	pg_assert_true(($again !== false) && ($again > $drawn) && ($again < $keep), 'the stamp is read again between the draw and the keep');
}
