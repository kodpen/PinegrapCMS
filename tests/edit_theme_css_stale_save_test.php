<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a stale save on the Edit CSS screen (edit_theme_css.php): the
 * form carries the digest of the file as it was opened, and Save refuses
 * when the file on the disk changed since (another tab, another designer,
 * the theme designer), instead of writing an older copy over the newer one.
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

function test_file_changed_since_opened_compares_the_digest()
{
	$folder = sys_get_temp_dir() . '/pg_stale_' . bin2hex(random_bytes(4));
	mkdir($folder);
	$path = $folder . '/theme.css';

	// A file missing when opened, still missing: unchanged; written since: changed.
	$missing = pg_file_opened_digest($path);
	pg_assert_same('none', $missing, 'a missing file has the digest none');
	pg_assert_false(pg_file_changed_since_opened($path, $missing), 'still missing is unchanged');

	file_put_contents($path, 'body { color: red; }');
	pg_assert_true(pg_file_changed_since_opened($path, $missing), 'written since it was opened missing');

	$opened = pg_file_opened_digest($path);
	pg_assert_same(sha1('body { color: red; }'), $opened, 'the digest is the sha1 of the content');
	pg_assert_false(pg_file_changed_since_opened($path, $opened), 'the same content is unchanged');

	// Another save of the same size changes only the content.
	file_put_contents($path, 'body { color: tan; }');
	pg_assert_true(pg_file_changed_since_opened($path, $opened), 'a newer save is a change');

	unlink($path);
	pg_assert_true(pg_file_changed_since_opened($path, $opened), 'deleted since it was opened');

	// A form opened before the field existed, or a value made up, is no check.
	foreach (array('', 'x', 'NONE', str_repeat('g', 40), null, array('a')) as $value) {
		pg_assert_false(pg_file_changed_since_opened($path, $value), 'no check for ' . var_export($value, true));
	}

	rmdir($folder);
}

function test_edit_theme_css_refuses_a_stale_save()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_theme_css.php');

	pg_assert_contains('<input type="hidden" name="opened_digest" value="\' . h(pg_file_opened_digest(FILE_DIRECTORY_PATH . \'/\' . $file_name)) . \'">', $source, 'the form carries the digest of the file on the disk');

	$check = strpos($source, "pg_file_changed_since_opened(FILE_DIRECTORY_PATH . '/' . \$file_name, \$_POST['opened_digest'] ?? '')");
	$save = strpos($source, "pg_file_write_whole(FILE_DIRECTORY_PATH . '/' . \$file_name, \$_POST['code'])");
	$copy = strpos($source, "pg_file_write_whole(FILE_DIRECTORY_PATH . '/' . \$new_file_name, \$_POST['code'])");

	pg_assert_true(($check !== false) && ($save !== false) && ($check < $save), 'the check runs before the stored file is written');
	pg_assert_true(($copy !== false) && ($copy < $check), 'Duplicate writes a new file and is not checked');
	pg_assert_contains("lang(array('string' => '{var:1} was changed after you opened it. Your text is kept here: save again to write it over that change.', 'vars' => h(\$file_name)))", $source, 'the refusal says what happened and keeps the typed code');
}

// send_to and from are printed with h() into the form and passed to
// urlencode(): sent as a list (send_to[]=x) either was a TypeError on PHP 8
// and an error page instead of the editor or the save.
function test_edit_theme_css_send_to_and_from_are_single_values()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_theme_css.php');
	$single = strpos($source, "pg_request_single_values(array('send_to', 'from'));");

	pg_assert_true($single !== false, 'send_to and from count as not given when sent as a list');
	pg_assert_true($single < strpos($source, "h(\$_REQUEST['send_to'] ?? '')"), 'before the form prints send_to');
	pg_assert_true($single < strpos($source, "urlencode(\$_POST['send_to'] ?? '')"), 'before a redirect carries send_to');
	pg_assert_true($single < strpos($source, "h(\$_REQUEST['from'] ?? '')"), 'before the form prints from');
}

// A file on the disk PHP may not read opened as an empty editor (and its
// digest as a missing file), so Save wrote the empty or typed text over it.
function test_edit_theme_css_does_not_open_an_unreadable_file()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_theme_css.php');
	$read = strpos($source, "\$code = file_get_contents(FILE_DIRECTORY_PATH . '/' . \$file_name);");
	$stop = strpos($source, "if (!is_string(\$code)) {\n            output_error(lang(array('string' => '{var:1} could not be read.', 'vars' => h(\$file_name))) . ' <a href=\"javascript:history.go(-1)\">' . lang('Go back') . '</a>.');");

	pg_assert_true(($read !== false) && ($stop !== false) && ($read < $stop), 'an unreadable file stops the screen instead of opening empty');
}

// A design file moved to the Recycle Bin opened in Edit CSS from an old
// link: Save wrote over the binned file and Duplicate put a copy in the bin
// with no restore record. The record gate leaves the bin out, as Edit
// Design File and Edit JS do, so it is "Record not found." (404).
function test_edit_theme_css_leaves_the_recycle_bin_out()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_theme_css.php');

	pg_assert_contains("db_item(\"SELECT id, name, folder, description, theme FROM files WHERE (id = '\" . \$id . \"') AND (design = '1')\" . pg_design_files_bin_where())", $source, 'the record gate leaves the bin and its sub-folders out');
	pg_assert_true(strpos($source, 'pg_design_files_bin_where()') < strpos($source, 'if (!$_POST)'), 'both opening and saving are gated');
	pg_assert_true(strpos($source, 'pg_design_files_bin_where()') < strpos($source, "output_error(lang('Record not found.')"), 'a binned file is not found');
}
