<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Edit Event Location keeps the name the user typed after a refused rename
 * (blank or already in use): the GET branch loads the stored name only when
 * the liveform holds no typed value.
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

function test_calendar_event_location_refused_name_is_kept()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_calendar_event_location.php');

	$guard = strpos($source, "\$typed = \$liveform->field_in_session('name');\n\n    if (!\$typed) {");
	$assign = strpos($source, "pg_form_opened_fill(\$liveform, array('name' => \$row['name']));");
	$select = strpos($source, "FROM calendar_event_locations\n        LEFT JOIN user");

	pg_assert_true($guard !== false, 'the GET branch checks the session for a typed name');
	pg_assert_true($assign !== false && $assign > $guard, 'the stored name is assigned inside the session check');
	pg_assert_true($select !== false && $select < $guard, 'the record is read before the check, for the Summary');
	pg_assert_contains('$liveform->remove_form();', $source, 'the typed values are cleared after they are shown');
}
