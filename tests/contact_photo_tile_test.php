<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the contact photo on its picture tile
 * (pg_contact_form_picture_card() in includes/forms/contact_form.php, driven
 * by assets/js/pg_contact_photo.js): one tile with its menu and no grid or
 * cover, the dashed tile without a photo, and what the tile posts being the
 * fields the save reads, after Remove and Replace too.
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
require_once(PG_FUNCTIONS_DIR . '/includes/forms/contact_form.php');

function contact_photo_file_row()
{
	return array('id' => 42, 'name' => 'ayse kaya.jpg', 'folder' => 7, 'type' => 'jpg', 'size' => 204800,
		'image_width' => 1200, 'image_height' => 900, 'optimized' => 0, 'timestamp' => 1767225600);
}

// The hidden fields a markup posts, as a browser would send them.
function contact_photo_posted($html)
{
	$post = array();

	preg_match_all('/<input type="hidden" name="([^"]+)" value="([^"]*)"/', $html, $matches, PREG_SET_ORDER);

	foreach ($matches as $match) {
		$post[$match[1]] = html_entity_decode($match[2], ENT_QUOTES, 'UTF-8');
	}

	return $post;
}

function test_contact_photo_facts_by_state()
{
	$file = pg_contact_form_photo_facts(array('file_id' => 42, 'image' => ''), contact_photo_file_row(), true, '/site/');
	pg_assert_same('file', $file['state'], 'a file id with its row is a file');
	pg_assert_same('/site/ayse%20kaya.jpg?v=1767225600', $file['src'], 'drawn from the site with the change stamp');
	pg_assert_same(array('id' => 42, 'folder' => 7, 'width' => 1200, 'height' => 900, 'bytes' => 204800, 'type' => 'jpg', 'optimized' => false, 'edit' => true), $file['facts'], 'its facts for the menu');

	$gone = pg_contact_form_photo_facts(array('file_id' => 42, 'image' => 'x.jpg'), null, true, '/site/');
	pg_assert_same('gone', $gone['state'], 'a file id whose row was deleted is gone');

	$address = pg_contact_form_photo_facts(array('file_id' => 0, 'image' => 'https://images.example.com/p.jpg'), null, false, '/site/');
	pg_assert_same('address', $address['state'], 'an address without a file id');
	pg_assert_same('https://images.example.com/p.jpg', $address['src'], 'drawn as it is');

	$none = pg_contact_form_photo_facts(array(), null, false, '/site/');
	pg_assert_same('none', $none['state'], 'a new contact has no photo');
}

function test_contact_photo_card_with_a_photo()
{
	$photo = pg_contact_form_photo_facts(array('file_id' => 42), contact_photo_file_row(), true, '/site/');
	$html = pg_contact_form_picture_card(array('file_id' => 42), '', $photo);

	pg_assert_same(1, substr_count($html, 'class="item pg-pic"'), 'one tile');
	pg_assert_contains('id="software_image_picker_container" class="pg-pics-one"', $html, 'the picker draws into the card');
	pg_assert_true(strpos($html, 'pg-pics-grid') === false, 'no grid');
	pg_assert_true(strpos($html, 'pg-pic-mark-cover') === false, 'no cover mark');
	pg_assert_true(strpos($html, 'pg-pb-move') === false && strpos($html, 'pg-pic-grip') === false, 'no grip: there is no order');
	pg_assert_contains('class="pg-pic-tool pg-pic-menu" aria-haspopup="menu"', $html, 'the menu\'s dots');
	pg_assert_contains('class="pg-pic-tool pg-pic-remove"', $html, 'Remove');
	pg_assert_contains('data-pg-state="file" data-pg-id="42" data-pg-folder="7" data-pg-w="1200" data-pg-h="900" data-pg-bytes="204800" data-pg-type="jpg" data-pg-edit="1"', $html, 'the facts for the menu');
	pg_assert_contains('src="/site/ayse%20kaya.jpg?v=1767225600"', $html, 'the picture itself, not a thumb');
	pg_assert_true(strpos($html, ' is-none') === false, 'the dashed tile steps aside');
	pg_assert_contains('pg_pics_menu.js', $html, 'the menu comes with the card');
	pg_assert_contains('pg_contact_photo.js', $html, 'its driver comes with the card');
	pg_assert_true(strpos($html, 'btn ') === false, 'no old button');
}

function test_contact_photo_card_without_a_photo()
{
	$html = pg_contact_form_picture_card(array(), '', pg_contact_form_photo_facts(array(), null, false, '/'));

	pg_assert_true(strpos($html, 'class="item pg-pic"') === false, 'no tile');
	pg_assert_contains('pg-pics-single is-none', $html, 'the dashed tile shows');
	pg_assert_contains('data-pg-contact-photo-choose', $html, 'which opens the picker');
	pg_assert_contains('bi-plus-lg', $html, 'with the plus on Add Contact');
	pg_assert_same(array(), contact_photo_posted($html), 'nothing is posted');

	$letters = pg_contact_form_picture_card(array(), '<span class="avatar">AK</span>', pg_contact_form_photo_facts(array(), null, false, '/'));
	pg_assert_contains('<span class="avatar">AK</span><span>', $letters, 'the letters in the dashed tile on Edit Contact');
}

function test_contact_photo_gone_file_keeps_its_id()
{
	$photo = pg_contact_form_photo_facts(array('file_id' => 42), null, true, '/');
	$html = pg_contact_form_picture_card(array('file_id' => 42), '', $photo);

	pg_assert_true(strpos($html, 'class="item pg-pic"') === false, 'no tile for a deleted file');
	pg_assert_contains('is-none', $html, 'the letters stand in');
	pg_assert_same('42', pg_contact_form_columns(contact_photo_posted($html), 1)['file_id'], 'a Save keeps the stored id');
}

// What the save reads (pg_contact_form_columns()) from each state of the
// card: kept, removed, replaced by a file or by an Unsplash photo.
function test_contact_photo_posts_the_fields_the_save_reads()
{
	$file = pg_contact_form_photo_tile(pg_contact_form_photo_facts(array('file_id' => 42), contact_photo_file_row(), false, '/'));
	$kept = pg_contact_form_columns(contact_photo_posted($file), 1);
	pg_assert_same('42', $kept['file_id'], 'the photo kept: its file id');
	pg_assert_same('', $kept['image'], 'and no address');

	$address = pg_contact_form_photo_tile(pg_contact_form_photo_facts(array('file_id' => 0, 'image' => 'https://images.example.com/p.jpg?a=1&b=2'), null, false, '/'));
	$kept = pg_contact_form_columns(contact_photo_posted($address), 1);
	pg_assert_same('0', $kept['file_id'], 'an address kept: no file id');
	pg_assert_same('https://images.example.com/p.jpg?a=1&b=2', $kept['image'], 'and its address');
	pg_assert_contains('pg-pic-mark-address', $address, 'marked "Address"');

	// Remove detaches the tile with its inputs: the save reads no photo.
	$removed = pg_contact_form_columns(array(), 1);
	pg_assert_same('0', $removed['file_id'], 'removed: no file id');
	pg_assert_same('', $removed['image'], 'removed: no address');

	// Replace draws the pick through software_image_picker() under the
	// same names: file_id, and image_url beside file_id 0 for Unsplash.
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/backend.src.js');
	pg_assert_contains("if (properties.SingleImage) {\n                    \$tile.find('.pg-pic-tools-start').remove();", $js, 'the pick drops the grip');
	pg_assert_contains('$tile.append(_image_url_input);', $js, 'and posts an Unsplash address');
	pg_assert_contains("_image_url_input = '<input type=\"hidden\" name=\"image_url\" value=\"' + h(properties.image_name) + '\"/>';", $js, 'under image_url');

	$driver = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_contact_photo.js');
	pg_assert_contains("file_input_name: 'file_id',", $driver, 'Replace and Choose post the pick as file_id');
	pg_assert_contains('SingleImage: true,', $driver, 'one picture, the old one emptied out');
	pg_assert_contains('$item.detach();', $driver, 'Remove takes the inputs out with the tile');
}

function test_contact_photo_screens_hand_over_the_contact()
{
	$add = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/add_contact.php');
	$edit = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_contact.php');

	pg_assert_contains('pg_contact_form_picture_card($values)', $add, 'Add Contact keeps a pick after a refused save');
	pg_assert_contains('pg_contact_form_picture_card($row, $avatar)', $edit, 'Edit Contact hands over the contact and its letters');
	pg_assert_true(strpos($edit, 'pg-link-danger bi bi-x-lg') === false, 'the old photo markup is gone');
}

// The driver's pure part, run in node.
function test_contact_photo_js_pure()
{
	if (!function_exists('exec')) {
		return;
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return;
	}

	$script = "var window = {};\n"
		. pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_contact_photo.js') . "\n"
		. "var P = window.pgContactPhoto.pure;\n"
		. 'process.stdout.write(JSON.stringify([P.readableBytes(512), P.readableBytes(655360), P.readableBytes(2936013), '
		. 'P.versioned("/a.jpg", 5), P.versioned("/a.jpg?v=3", 5), P.versioned("/a.jpg?v=3&x=1", 5)]));';

	$file = tempnam(sys_get_temp_dir(), 'pgcontact') . '.js';
	file_put_contents($file, $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	pg_assert_same(0, $code, 'node ran: ' . implode("\n", $out));
	pg_assert_same(array('512 B', '640 KB', '2.8 MB', '/a.jpg?v=5', '/a.jpg?v=5', '/a.jpg?x=1&v=5'), json_decode(implode("\n", $out), true), 'weights and the cache stamp');
}
