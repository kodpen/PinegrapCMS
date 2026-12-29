<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The restore file of a correction, imported as new records or not
 * (includes/fn/record_import_screen.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/record_import.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/record_import_screen.php');

function test_record_import_restore_file_corrects_whatever_is_chosen()
{
	$path = tempnam(sys_get_temp_dir(), 'pg');
	file_put_contents($path, "\"reference_code\",\"subject\"\n\"AB12\",\"before\"\n");
	$token = bin2hex(random_bytes(16));
	pg_record_import_directory();
	pg_record_import_state_write($token, array('status' => 'done', 'page_id' => 395, 'hashes' => array(hash_file('sha256', $path))));

	$restore = pg_record_import_screen_corrects('add', 395, $path);
	$other_form = pg_record_import_screen_corrects('add', 396, $path);
	file_put_contents($path, "a changed line\n", FILE_APPEND);
	$changed = pg_record_import_screen_corrects('add', 395, $path);
	$asked = pg_record_import_screen_corrects('correct', 395, $path);

	@unlink(pg_record_import_path($token, 'json'));
	unlink($path);

	pg_assert_true($restore, 'the file a correction is undone with adds no copies');
	pg_assert_false($other_form, 'another form does not know it');
	pg_assert_false($changed, 'a file somebody edited is their own');
	pg_assert_true($asked);
	pg_assert_contains('pg_record_import_screen_corrects($liveform->get_field_value(\'file_does\')', pg_test_read_source(PG_FUNCTIONS_DIR . '/import_submitted_forms.php'));
}
