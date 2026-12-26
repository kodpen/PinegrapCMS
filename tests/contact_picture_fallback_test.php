<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for pictures whose file was deleted in the File Manager: a contact
 * picture id without its files row gives no file name
 * (pg_contact_picture_name()), and the order view, print order, Edit User,
 * Edit Contact and the Contacts list then draw their no-picture branch, not
 * an <img> pointing at the site's home page. The Out of stock card and the
 * Create Order cart print a product picture only when its file is on disk.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function contact_picture_fallback_source($path)
{
	return file_get_contents(PG_FUNCTIONS_DIR . '/' . $path);
}

function test_contact_picture_name_from_known_names()
{
	$names = array(7 => 'ayse.jpg', 9 => '');

	pg_assert_same('ayse.jpg', pg_contact_picture_name(7, $names), 'a files row gives its name');
	pg_assert_same('ayse.jpg', pg_contact_picture_name('7', $names), 'a string id is read as a number');
	pg_assert_same('', pg_contact_picture_name(8, $names), 'a deleted files row gives no name');
	pg_assert_same('', pg_contact_picture_name(9, $names), 'an empty name is no picture');
	pg_assert_same('', pg_contact_picture_name(0, $names), 'no picture id, no name');
	pg_assert_same('', pg_contact_picture_name('', $names), 'an empty id, no name');
	pg_assert_same('', pg_contact_picture_name(null, $names), 'a missing id, no name');
}

function test_contact_screens_take_the_no_picture_branch_for_a_deleted_file()
{
	$view_order = contact_picture_fallback_source('view_order.php');
	pg_assert_contains('$contact_picture_name = pg_contact_picture_name($contact_file_id);', $view_order, 'the order view asks the helper');
	pg_assert_true(strpos($view_order, "\$file['name']") === false, 'the order view never reads a missing files row');

	$edit_contact = contact_picture_fallback_source('edit_contact.php');
	$contact_form = contact_picture_fallback_source('includes/forms/contact_form.php');
	pg_assert_contains('pg_contact_form_picture_card($row, $avatar)', $edit_contact, 'Edit Contact draws the picture card with the letters');
	pg_assert_true(strpos($edit_contact . $contact_form, "\$file['name']") === false, 'Edit Contact never reads a missing files row');
	pg_assert_contains("\$photo['state'] = 'gone';", $contact_form, 'a deleted files row is gone: the letters are drawn');
	pg_assert_contains('<input type="hidden" name="file_id" value="\' . (int) $photo[\'file_id\'] . \'" />', $contact_form, 'Edit Contact keeps the stored id so a Save changes nothing');

	$edit_user = contact_picture_fallback_source('edit_user.php');
	pg_assert_contains('$identity_photo = pg_person_contact_photo($person_records[\'contact\']);', $edit_user, 'Edit User asks the helper, which gives \'\' for a missing files row');
	pg_assert_true(strpos($edit_user, 'PATH . db_value("SELECT name FROM files') === false, 'Edit User never prints PATH alone');

	$list = contact_picture_fallback_source('includes/fn/contact_list.php');
	pg_assert_contains('pg_contact_picture_name($contact[\'file_id\'], $files)', $list, 'the Contacts list asks the helper');
	pg_assert_contains("(string) \$file_name !== ''", $list, 'a list row prints an <img> only with a file name');

	$print = contact_picture_fallback_source('print_order.php');
	pg_assert_true(strpos($print, '$output_contact_image') === false, 'print order builds no contact picture it never prints');
	pg_assert_true(strpos($print, "\$row['image']") === false, 'print order reads no column its query lacks');
}

// contacts.image holds the address of a picture with no files row (an
// Unsplash pick); older rows may hold a bare file name. Edit Contact put PATH
// before every address, so an Unsplash picture loaded "/https://…" and showed
// the failure mark; the Contacts list printed a bare name without PATH.
function test_contact_image_address()
{
	$unsplash = 'https://images.unsplash.com/photo-1?ixid=a&w=400';

	pg_assert_same($unsplash, pg_contact_image_address($unsplash, '/site/'), 'an Unsplash address as it is');
	pg_assert_same('http://example.com/a.jpg', pg_contact_image_address('http://example.com/a.jpg', '/site/'), 'an http address as it is');
	pg_assert_same('HTTPS://example.com/a.jpg', pg_contact_image_address('HTTPS://example.com/a.jpg', '/site/'), 'the scheme in capitals');
	pg_assert_same('//cdn.example.com/a.jpg', pg_contact_image_address('//cdn.example.com/a.jpg', '/site/'), 'a scheme-relative address as it is');
	pg_assert_same('/site/a.jpg', pg_contact_image_address('/site/a.jpg', '/site/'), 'a root-relative address as it is');
	pg_assert_same('/site/a.jpg', pg_contact_image_address('a.jpg', '/site/'), 'a bare file name after the base');
	pg_assert_same('', pg_contact_image_address('', '/site/'), 'no address');
	pg_assert_same('', pg_contact_image_address(null, '/site/'), 'a missing address');

	$contact_form = contact_picture_fallback_source('includes/forms/contact_form.php');
	pg_assert_contains("\$photo['src'] = pg_contact_image_address(\$image, \$base);", $contact_form, 'the contact photo draws the address through the helper');
	pg_assert_true(strpos($contact_form, "PATH . h(\$row['image'])") === false, 'no PATH before an address');

	$list = contact_picture_fallback_source('includes/fn/contact_list.php');
	pg_assert_contains("\$lazy . h(pg_contact_image_address(\$contact['image']))", $list, 'the Contacts list draws the address through the helper');
}

// The bytes on the disk tell nothing of a file in the Recycle Bin: both ask
// the File Manager (includes/fn/product_own_picture.php).
function test_product_thumbs_need_their_file()
{
	$widget = contact_picture_fallback_source('includes/dashboard/widgets/widget_9.php');
	pg_assert_contains("pg_product_picture_shown(\$row['image_name'], \$pictures)", $widget, 'the Out of stock card asks for the file');
	pg_assert_true(strpos($widget, 'is_file(') === false, 'and not for its bytes');

	$sale = contact_picture_fallback_source('includes/local_sale.php');
	pg_assert_contains('$lines = pg_product_rows_pictures_shown($lines);', $sale, 'the Create Order cart asks for the file');
	pg_assert_true(strpos($sale, "is_file(FILE_DIRECTORY_PATH . '/' . basename(\$line['image_name']))") === false, 'and not for its bytes');
}
