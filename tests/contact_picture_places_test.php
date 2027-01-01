<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a contact's picture outside the contact screens: the "Connected
 * records" of an ERP account (erp_connected_records(),
 * erp_connected_records_html()) and the faces drawn from
 * contacts.image. They read it as Edit Contact does: the file of
 * contacts.file_id first, then the address or the bare file name in
 * contacts.image. The ERP functions run in a PHP process of their own with a
 * fake db layer.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The picture address and the card's HTML for a contact with this file_id
// and image; null when PHP cannot be started. File 7 exists, file 8 was
// deleted in the File Manager.
function contact_picture_places_card($file_id, $image)
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgcontactpicture');

	if ($file === false) {
		return null;
	}

	$script = <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('PG_ERP_ENTRY', true);
define('PATH', '/site/');
define('OUTPUT_PATH', '/site/');
define('OUTPUT_SOFTWARE_DIRECTORY', 'pinegrap');

function lang($text) { return is_array($text) ? (string) $text['string'] : (string) $text; }
function h($value) { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }
define('ERP_ENABLED', true);
define('MEMBER_ID_LABEL', 'Member ID');
function erp_contact_search_scope($user, $id) { return 'all'; }
function pg_contact_heading_name($contact) { return trim($contact['first_name'] . ' ' . $contact['last_name']); }
function db_items($sql) { return array(); }
function pg_contact_of_account($account_id) { return 0; }
function pg_contact_account_all($contact_id) { return array(); }
function erp_account_country($code = "") { return (string) $code; }
function erp_address_from_checkout($city, $state, $country) { return array('district' => '', 'city' => '', 'state' => ''); }
function pg_contact_picture_address($file_id) { return ((int) $file_id === 7) ? '/site/ayse.jpg?v=12' : ''; }
function db_value($sql) { return 0; }

function db_item($sql)
{
	if (strpos($sql, 'FROM contacts') === false) {
		return null;
	}

	$row = array('id' => 5, 'first_name' => 'Ayşe', 'last_name' => 'Demir', 'company' => '', 'email_address' => '',
		'business_phone' => '', 'mobile_phone' => '', 'business_city' => '', 'business_state' => '',
		'business_country' => '', 'erp_account_id' => 0, 'image' => $GLOBALS['image']);

	// The row holds only what the query asks for.
	return (strpos($sql, 'file_id') !== false) ? $row + array('file_id' => $GLOBALS['file_id']) : $row;
}

// One function of a source file, up to the brace that closes it in column 0.
function one_function($path, $name)
{
	$source = str_replace("\r\n", "\n", file_get_contents(PG_FUNCTIONS_DIR . '/' . $path));
	$start = strpos($source, 'function ' . $name . '(');

	return substr($source, $start, strpos($source, "\n}\n", $start) + 3 - $start);
}

eval(one_function('includes/fn/contacts.php', 'pg_contact_image_address'));
require dirname(PG_FUNCTIONS_DIR) . '/tests/helpers/stand_in_files.php';
pg_test_stand_in_files(array('/includes/fn/contact_account.php'));
require PG_FUNCTIONS_DIR . '/includes/erp/connected_records.php';

echo json_encode(array('html' => erp_connected_records_html(erp_connected_records(3, 5, array('role' => 0)))));
PHP;

	$head = '<?php $pg_dir = ' . var_export(PG_FUNCTIONS_DIR, true) . '; $file_id = ' . var_export($file_id, true)
		. '; $image = ' . var_export($image, true) . ";\n";
	file_put_contents($file, $head . $script);
	$output = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' 2>&1', $output);
	unlink($file);
	$answer = json_decode(implode("\n", $output), true);
	pg_assert_true(is_array($answer), 'the card is drawn: ' . implode("\n", $output));

	return $answer['html'];
}

function test_erp_linked_contact_card_draws_the_picture_as_edit_contact()
{
	$unsplash = 'https://images.unsplash.com/photo-1?ixid=a&w=400';
	$cases = array(
		array('7', '', '/site/ayse.jpg?v=12', 'a picture from the File Manager'),
		array('7', 'old.jpg', '/site/ayse.jpg?v=12', 'the file comes before the stored address'),
		array('0', $unsplash, 'https://images.unsplash.com/photo-1?ixid=a&amp;w=400', 'a full address as it is'),
		array('0', 'old.jpg', '/site/old.jpg', 'a bare file name after the site path'),
	);

	foreach ($cases as $case) {
		$html = contact_picture_places_card($case[0], $case[1]);

		if ($html === null) {
			return;
		}

		pg_assert_contains(' src="' . $case[2] . '"', $html, $case[3]);
	}
}

function test_erp_linked_contact_card_without_a_picture_draws_no_box()
{
	foreach (array(array('0', ''), array('0', null), array('8', ''), array('8', 'old.jpg')) as $case) {
		$html = contact_picture_places_card($case[0], $case[1]);

		if ($html === null) {
			return;
		}

		pg_assert_contains('Ayşe Demir', $html, 'the contact is drawn');
		pg_assert_true(strpos($html, '<img') === false, 'no picture, no box');
	}
}

// Every screen that draws a contact's stored address asks the helper: printed
// raw, a bare file name was asked for inside the software folder, and with
// the site path before it a full address could not load.
function test_contact_image_is_drawn_through_the_helper_everywhere()
{
	$places = array(
		'includes/fn/person_records.php' => "pg_contact_image_address(\$contact['image'] ?? '')",
		'view_order.php' => 'h(pg_contact_image_address($contact_image))',
		'chat.php' => 'return pg_contact_image_address($image);',
		'includes/fn/output.php' => "pg_contact_image_address(\$person['contact_image'])",
		'includes/fn/widgets.php' => "pg_contact_image_address(\$user_row['avatar_image'], \$output_base)",
		'includes/workspace/people.php' => "return pg_contact_image_address(\$row['image']);",
	);

	foreach ($places as $file => $needle) {
		pg_assert_true(strpos((string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file), $needle) !== false, $file . ' draws the address through the helper');
	}
}

// The account widget read only the stored address, never the file.
function test_account_widget_reads_the_file_of_the_picture_first()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets.php');

	pg_assert_true(strpos($source, 'files.timestamp   AS avatar_file_timestamp') !== false, 'the file and its change time are read');
	pg_assert_true(strpos($source, "pg_file_stamped_address(\$output_base, \$user_row['avatar_file_name']") !== false, 'and drawn');
}
