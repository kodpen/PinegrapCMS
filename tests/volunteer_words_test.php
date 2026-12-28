<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The two names of the volunteer screens in Turkish: a volunteer's role is
 * "Görev" and a volunteer is "Gönüllü". "Role" alone is a user's role and
 * "Volunteer" alone the design templates' call to join, so the volunteer
 * screens read a key with the sense in brackets.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/language_map.php');

/**
 * How a volunteer screen reads a word: the key with the sense, else the plain
 * word.
 */
function volunteer_words_read($key, $word)
{
	return "(lang(array('string' => '" . $key . "', 'if_known' => true)) ?? lang('" . $word . "'))";
}

function test_volunteer_words_have_their_own_keys_in_turkish()
{
	$map = pg_test_language_map();

	pg_assert_same('Görev', $map['Role (of a volunteer)'] ?? null, 'a volunteer\'s role');
	pg_assert_same('Gönüllü', $map['Volunteer (a person)'] ?? null, 'a volunteer');
	pg_assert_same('Rol', $map['Role'] ?? null, 'a user\'s role');
	pg_assert_same('Gönüllü Ol', $map['Volunteer'] ?? null, 'the call to join');
}

// A pack without the two keys shows the plain word, and "Volunteer" is the
// call to join there too.
function test_volunteer_words_have_their_own_keys_in_every_pack()
{
	foreach (array(
		'de' => array('Rolle', 'Ehrenamtliche Person'),
		'es' => array('Rol', 'Voluntario'),
		'fr' => array('Rôle', 'Bénévole'),
	) as $language => $words) {
		$map = pg_test_language_map($language);

		pg_assert_same($words[0], $map['Role (of a volunteer)'] ?? null, $language . ': a volunteer\'s role');
		pg_assert_same($words[1], $map['Volunteer (a person)'] ?? null, $language . ': a volunteer');
	}
}

function test_volunteer_screens_read_their_own_keys()
{
	$role = volunteer_words_read('Role (of a volunteer)', 'Role');
	$person = volunteer_words_read('Volunteer (a person)', 'Volunteer');
	$report = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/volunteer_report.php');
	$flows = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/flow_anchors.php');

	pg_assert_same(2, substr_count($report, $role), 'the report\'s role column, on the screen and in the workbook');
	pg_assert_same(2, substr_count($report, $person), 'the report\'s volunteer column, on the screen and in the workbook');
	pg_assert_contains("\$value('role_name', 'text', " . $role . ')', $flows, 'the shift\'s role in a flow');

	$files = array_merge((array) glob(PG_FUNCTIONS_DIR . '/includes/fn/volunteer_*.php'), (array) glob(PG_FUNCTIONS_DIR . '/*volunteer*.php'));

	foreach ($files as $file) {
		$rest = str_replace(array($role, $person), '', (string) file_get_contents($file));

		pg_assert_same(false, strpos($rest, "lang('Role')"), basename($file) . ': no plain Role');
		pg_assert_same(false, strpos($rest, "lang('Volunteer')"), basename($file) . ': no plain Volunteer');
	}
}

// The Page Design Studio's volunteer parts name the role layer and the role
// value as the volunteer screens do, in PHP and in the editor's twin.
function test_studio_volunteer_parts_read_the_role_of_a_volunteer()
{
	$role = volunteer_words_read('Role (of a volunteer)', 'Role');
	$lists = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets_lists_sources.php');
	$parts = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets_volunteering.php');
	$editor = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$js = "_sdT('Role (of a volunteer)', null, 'Role')";

	pg_assert_contains("array('__volunteering_role', " . $role . ')', $lists, 'the value of the shifts list');
	pg_assert_contains("array('__volunteer_shift_role', " . $role . ')', $lists, 'the value of a programme\'s shifts');
	pg_assert_contains("'', " . $role . ", '__volunteer_shift_role')", $parts, 'the layer the site draws');

	pg_assert_same(4, substr_count($editor, $js), 'two layers and two values in the editor');
	pg_assert_same(0, preg_match('/__volunteer(?:ing|_shift)_role\'[^\n]*_sdT\(\'Role\'\)|_sdT\(\'Role\'\)[^\n]*__volunteer(?:ing|_shift)_role/', $editor), 'no plain Role beside a volunteer\'s value');
}

// Every text of the volunteer screens and of the charity template's volunteer
// page: a sentence about a role says "görev", none says "rol".
function test_no_volunteer_text_says_rol_in_turkish()
{
	$map = pg_test_language_map();
	$files = array_merge((array) glob(PG_FUNCTIONS_DIR . '/includes/fn/volunteer_*.php'), (array) glob(PG_FUNCTIONS_DIR . '/*volunteer*.php'),
		array(PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-charity/volunteer.php'));
	$about_a_role = 0;

	foreach ($files as $file) {
		$rest = str_replace(volunteer_words_read('Role (of a volunteer)', 'Role'), '', (string) file_get_contents($file));

		foreach (token_get_all($rest) as $token) {
			if (!is_array($token) || ($token[0] !== T_CONSTANT_ENCAPSED_STRING)) {
				continue;
			}

			$key = stripslashes(substr($token[1], 1, -1));

			if (!isset($map[$key])) {
				continue;
			}

			pg_assert_same(0, preg_match('/\brol(?:\b|ü|e\b|ler|de)/iu', $map[$key]), basename($file) . ': ' . $map[$key]);

			if (preg_match('/\broles?\b/i', $key)) {
				$about_a_role++;
				pg_assert_same(1, preg_match('/görev/iu', $map[$key]), basename($file) . ': ' . $map[$key]);
			}
		}
	}

	pg_assert_true($about_a_role > 10, 'the texts about a role were read');
}
