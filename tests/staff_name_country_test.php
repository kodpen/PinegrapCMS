<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that the panel names a staff member in the order of their own
 * country, not the site's: the functions that write the name, and every
 * SELECT beside one of them, which must read the contact's business_country.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/user_picker.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_settings.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/application_reviewers.php');

function test_staff_name_country_order()
{
	$nagy = array('first_name' => 'János', 'last_name' => 'Nagy', 'business_country' => 'HU');
	$yilmaz = array('first_name' => 'Ayşe', 'last_name' => 'Yılmaz', 'business_country' => 'TR');

	pg_assert_same('Nagy János', pg_user_display_name('János', 'Nagy', 'janos', 'HU'), 'the name beside a change');
	pg_assert_same('Nagy János', pg_user_display_name('János', 'Nagy', 'janos', 'Hungary'), 'the country by its name');
	pg_assert_same('Ayşe Yılmaz', pg_user_display_name('Ayşe', 'Yılmaz', 'ayse', 'TR'));
	pg_assert_same('janos', pg_user_display_name('', '', 'janos', 'HU'), 'no name: the username');
	pg_assert_same('János Nagy', pg_user_display_name('János', 'Nagy', 'janos'), 'no country: the site\'s');

	pg_assert_same('Nagy János (janos)', pg_user_picker_text('János', 'Nagy', 'janos', 'HU'), 'a user picker');
	pg_assert_same('Ayşe Yılmaz (ayse)', pg_user_picker_text('Ayşe', 'Yılmaz', 'ayse', 'TR'));

	pg_assert_same('Nagy János', ws_display_name($nagy + array('username' => 'janos')), 'the Workspace');
	pg_assert_same('Ayşe Yılmaz', ws_display_name($yilmaz + array('username' => 'ayse')));

	pg_assert_same('Nagy János', pg_booking_settings_staff_person($nagy + array('user_username' => 'janos', 'user_id' => 4)), 'a booking staff member');
	pg_assert_same('Nagy János (janos)', pg_application_reviewer_name($nagy + array('username' => 'janos', 'user_id' => 4, 'name' => '')), 'a reviewer');
}

// The account's own screen, and the names joined beside a query of their own.
function test_staff_name_country_screens()
{
	foreach (array(
		'edit_user.php'                                 => 'pg_person_name($first_name, $last_name, $contact_country)',
		'chat.php'                                      => 'pg_person_name($first_name, $last_name, $country)',
		'includes/designer_collab.php'                  => 'contacts.last_name, contacts.business_country',
		'includes/workspace/personal_plan_contact.php'  => 'c.last_name, c.business_country FROM user u',
		'includes/fn/application_reviewers.php'         => 'AS username, contacts.first_name, contacts.last_name, contacts.business_country,',
	) as $file => $text) {
		pg_assert_contains($text, (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file), $file);
	}
}

// Drawn on every panel page: the country comes in the menu's one query of the
// person, not in a query of its own.
function test_staff_name_country_account_menu()
{
	$menu = pg_test_function_source('pg_account_menu');

	pg_assert_contains('contacts.business_country AS contact_country', $menu, 'the country is read beside the name');
	pg_assert_contains("pg_person_name(\$first_name, \$last_name, \$person['contact_country'] ?? '')", $menu, 'and handed on');
	pg_assert_same(1, preg_match_all('/\bdb(?:_\w+)?\((?!\))/', $menu), 'one query for the person');
}

// The callers are found in the source, not listed: a file that names a staff
// member through one of the functions reads the country in every SELECT that
// reads the name of an account's contact, and hands it on in every call.
function test_staff_name_country_every_select_beside_a_caller()
{
	$found = 0;
	$forgot = array();
	$files = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(
		new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR, FilesystemIterator::SKIP_DOTS),
		function ($file) {
			return $file->isDir() ? !in_array($file->getFilename(), array('vendor', 'node_modules', 'assets', 'data', 'language'), true) : ($file->getExtension() === 'php');
		}));

	foreach ($files as $file) {
		$source = (string) file_get_contents($file->getPathname());

		if (!preg_match('/\b(?:pg_user_display_name|pg_user_picker_text|pg_chat_display_name|ws_display_name|pg_application_reviewer_name)\s*\(/', $source)) {
			continue;
		}

		$path = str_replace('\\', '/', substr($file->getPathname(), strlen(PG_FUNCTIONS_DIR) + 1));

		preg_match_all('/(?<!function )\b(?:pg_user_display_name|pg_user_picker_text|pg_chat_display_name)\(((?:[^()]|\([^()]*\))+)\)/', $source, $calls);

		foreach ($calls[1] as $arguments) {
			if (strpos($arguments, 'country') === false) {
				$forgot[] = $path . ': ' . $arguments;
			}
		}

		foreach (preg_split('/\bSELECT\b/', $source) as $i => $query) {
			$query = substr($query, 0, (int) strcspn($query, ';'));

			if (($i > 0) && preg_match('/\bfirst_name\b/', $query) && preg_match('/\.id\s*=\s*\w+\.user_contact\b/', $query)) {
				$found++;

				if (strpos($query, 'business_country') === false) {
					$forgot[] = $path;
				}
			}
		}
	}

	sort($forgot);
	pg_assert_true($found >= 20, 'the SELECTs are found (' . $found . ')');
	pg_assert_same(array(), $forgot, 'a SELECT that names a staff member reads their country, a call hands it on');
}
