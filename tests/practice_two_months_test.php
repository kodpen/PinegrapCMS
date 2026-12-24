<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a small practice hands from one part to the next: the
 * contact of a form a parent fills in for a second child, the messages of a
 * booking that is cancelled, moved or begun while they wait, a booking made
 * by phone without an e-mail address, and what an erasure leaves of it.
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
require_once(__DIR__ . '/helpers/php_run.php');

function test_practice_form_for_a_second_child_is_someone_else()
{
	pg_assert_true(pg_cf_first_name_is_someone_else('parent@example.com', 'Can', 'Elif'), 'another first name');
	pg_assert_false(pg_cf_first_name_is_someone_else('parent@example.com', 'ELİF', 'Elif'), 'the same one, other case');
	pg_assert_false(pg_cf_first_name_is_someone_else('parent@example.com', 'Elif Nur', 'Elif'), 'a second name');
	pg_assert_false(pg_cf_first_name_is_someone_else('parent@example.com', 'E.', 'Elif'), 'an initial');
	pg_assert_false(pg_cf_first_name_is_someone_else('parent@example.com', '', 'Elif'), 'a form without a first name');
	pg_assert_false(pg_cf_first_name_is_someone_else('parent@example.com', 'Can', ''), 'a contact without one is filled in');
	pg_assert_false(pg_cf_first_name_is_someone_else('', 'Can', 'Elif'), 'a form that asks for no address');
}

function test_practice_form_hands_the_first_name_over()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/custom_form.php');

	pg_assert_contains("if (\$field['contact_field'] == 'first_name') {", $source);
	pg_assert_contains("(\$membership == 1) ? '' : \$connect_to_contact_first_name", $source, 'a membership stays with the account');
}
