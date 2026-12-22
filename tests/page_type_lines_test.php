<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests the one line a page type the Create Page and Edit Page type picker
 * shows under it: every type has one, the picker carries them all and the
 * chosen type's line, and the script swaps it on a change.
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
require_once(PG_FUNCTIONS_DIR . '/includes/forms/page_form.php');

function test_page_type_lines_cover_every_type()
{
	$lines = pg_page_form_type_lines();
	$types = array_keys(get_page_type_names());

	pg_assert_same(array(), array_values(array_diff($types, array_keys($lines))), 'every page type has a line');
	pg_assert_same(array(), array_values(array_diff(array_keys($lines), $types)), 'no line for a type that does not exist');

	foreach ($lines as $type => $line) {
		pg_assert_true(trim($line) !== '' && mb_strlen($line) <= 90, $type . ': one short line');
	}
}

function test_page_type_lines_on_the_picker()
{
	$form = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/forms/page_form.php');
	pg_assert_contains('aria-describedby="page_type_hint" data-pg-type-lines="\' . h(json_encode($type_lines)) . \'"', $form, 'the picker carries every line and names its hint');
	pg_assert_contains('<div class="form-text" id="page_type_hint" aria-live="polite">\' . h($type_lines[$page_type] ?? \'\') . \'</div>', $form, 'the chosen type\'s line is drawn under the picker');

	$script = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/backend.src.js');
	$start = strpos($script, 'function bindPageTypePicker()');
	$body = substr($script, $start, strpos($script, "\nfunction ", $start + 10) - $start);
	pg_assert_contains("hint.textContent = lines[picker.value] || '';", $body, 'a change swaps the line');
}

function test_page_screen_card_names()
{
	foreach (array('add_page.php', 'edit_page.php') as $file) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
		pg_assert_true(strpos($source, "lang('Main Informations')") === false, $file . ': no "Main Informations" card');
		pg_assert_contains("lang('Name and Address')", $source, $file . ': the name card says what it holds');
		pg_assert_contains("lang('Folder and Style')", $source, $file . ': the folder card says what it holds');
	}

	$form = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/forms/page_form.php');
	pg_assert_contains("lang('Page Type Settings')", $form, 'the type\'s settings card is named by the type');
}
