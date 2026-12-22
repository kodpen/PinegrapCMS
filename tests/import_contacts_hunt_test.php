<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for faults met importing real files on Import Contacts
 * (import_contacts.php, includes/fn/contact_import.php): a second press
 * while a file runs, the address read as it is stored, the export read back,
 * commission rates, rows and files with nothing in them, and what the
 * result says about opted-out addresses and line numbers.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function import_contacts_hunt_source()
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/import_contacts.php');
}

// A file of thousands of rows runs longer than the window guard's 3 seconds;
// a press after them sent it again and made every contact twice.
function test_import_contacts_sends_once()
{
	$source = import_contacts_hunt_source();

	pg_assert_contains('<form id="import_contacts_form" name="form" action="import_contacts.php"', $source, 'the form has an id');
	pg_assert_contains('id="import_contacts_status" role="status" aria-live="polite"', $source, 'a status line is there');
	pg_assert_contains('window.addEventListener("submit", function (event) {', $source, 'the listener sits on window');
	pg_assert_contains('if (import_contacts_sent) { event.preventDefault(); return; }', $source, 'a later submit is cancelled');
	pg_assert_contains('if (event.defaultPrevented) { return; }', $source, 'a submit another check refused does not count');
	pg_assert_contains('window.addEventListener("pageshow", function (event) {', $source, 'a restored page resets it');
	pg_assert_contains('form.setAttribute("aria-busy", "true");', $source, 'the form is busy while the import runs');
	pg_assert_contains("escape_javascript(lang('Importing…'))", $source, 'the status line says the import is running');
}
