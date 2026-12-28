<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the proofs on View Order (includes/fn/order_proof_panel.php): a
 * version's row, the reasons a posted order carries, and what order_proof.php
 * asks before it writes.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_proof_panel.php');

function test_order_proof_panel_version_row()
{
	$proof = array('version' => '2', 'file_id' => '5', 'status' => 'changes', 'note' => '<b>Oak</b>', 'sent_by' => '7', 'sent_at' => '1800000000', 'answered_by' => '0', 'answered_at' => '1800000100', 'answer_name' => 'Ada <i>', 'answer_note' => "Bigger\n<script>");
	$data = array('files' => array(5 => array('name' => 'plate.pdf', 'title' => 'Plate "A".pdf')), 'people' => array(7 => 'Deniz'));
	$html = pg_order_proof_version_html($proof, $data);

	pg_assert_contains(lang('Changes asked for in the proof'), $html);
	pg_assert_contains('Plate &quot;A&quot;.pdf</a>', $html);
	pg_assert_contains('Deniz', $html);
	pg_assert_true((strpos($html, '<script>') === false) && (strpos($html, '<b>Oak') === false) && (strpos($html, '<i>,') === false), 'what people typed is text');

	$gone = pg_order_proof_version_html(array('status' => 'replaced', 'answered_at' => '0') + $proof, array('files' => array(), 'people' => array()));
	pg_assert_contains(lang('The file is no longer in Files.'), $gone);
	pg_assert_contains(lang('Replaced by a newer version'), $gone);
	pg_assert_false(strpos($gone, 'Bigger') !== false, 'no answer yet, none drawn');
}

function test_order_proof_panel_posted_reasons()
{
	pg_order_proof_release_posted(array('proof_reason_71' => ' At the counter ', 'proof_reason_72' => '', 'proof_reason_73' => array('x'), 'proof_reason_0' => 'x', 'xproof_reason_74' => 'x'));

	pg_assert_same('At the counter', pg_order_proof_ship_release(71));

	foreach (array(72, 73, 0, 74) as $id) {
		pg_assert_same('', pg_order_proof_ship_release($id));
	}

	pg_order_proof_ship_release(71, '');
}

function test_order_proof_panel_door()
{
	$door = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/order_proof.php'));
	$at = array_map(function ($call) use ($door) { return strpos($door, $call); }, array('pg_post_body_discarded()', 'validate_ecommerce_access($user)', 'validate_token_field()', 'pg_order_ship_mark_lock($order_id)', 'pg_order_proof_panel_send('));
	$sorted = $at;
	sort($sorted);

	pg_assert_false(in_array(false, $at, true));
	pg_assert_same($sorted, $at, 'an empty body, the right, the token and the lock come before the write');

	pg_assert_contains('$untold = pg_order_proof_tell_buyer($result[\'proof\']);', $door, 'both forms mail the buyer');
	pg_assert_contains('$liveform->add_warning(h($untold));', $door, 'and say why no mail went');
}

function test_order_proof_panel_file_is_an_attachment()
{
	$body = function ($path, $function) {
		preg_match('/^function ' . $function . '\(.*?^}/ms', str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/' . $path)), $found);

		return $found[0] ?? '';
	};

	// The rule that opens a proof's file only for who may open the order asks
	// about files.attachment = 1: both ways a file comes in set it.
	pg_assert_contains('$file = $given ? pg_pfu_place($upload, $folder_id, (int) $user[\'id\']) : pg_pfu_copy_file((int) $file_id, $folder_id, (int) $user[\'id\']);', $body('order_proof_panel.php', 'pg_order_proof_panel_file'));

	foreach (array('pg_pfu_place', 'pg_pfu_copy_file') as $function) {
		$source = $body('product_form_uploads.php', $function);
		pg_assert_contains('INSERT INTO files (name, folder, type, size, user, description, design, attachment, timestamp)', $source, $function);
		pg_assert_contains("VALUES (?, ?, ?, ?, ?, ?, '0', '1', UNIX_TIMESTAMP())", $source, $function);
	}
}

function test_order_proof_panel_takes_no_heic_photo()
{
	$file = tempnam(sys_get_temp_dir(), 'pgop');
	$refusal = function ($name, $bytes) use ($file) {
		file_put_contents($file, $bytes);

		return pg_order_proof_panel_file_refusal(array('name' => $name, 'tmp_name' => $file, 'error' => UPLOAD_ERR_OK, 'size' => strlen($bytes)), 0, array('id' => 1));
	};
	$heic = pack('N', 24) . 'ftypheic' . "\0\0\0\0mif1heic" . str_repeat("\0", 40);

	pg_assert_same(pg_image_heic_refusal('image.jpg'), $refusal('image.jpg', $heic), 'an iPhone photo named as a JPEG');
	pg_assert_same(pg_image_heic_refusal('IMG_1.HEIC'), $refusal('IMG_1.HEIC', $heic));
	pg_assert_same('', $refusal('cake.jpg', "\xFF\xD8\xFF\xE0" . str_repeat('x', 40)));
	pg_assert_same('', $refusal('card.pdf', '%PDF-1.4'));
	unlink($file);

	pg_assert_contains('pg_order_proof_panel_heic_refusal($name, pg_file_reader_path($name))', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/order_proof_panel.php'), 'a file picked from Files as well');
}

function test_order_proof_panel_cancelled_order_waits_for_nothing()
{
	$proof = array('version' => '1', 'file_id' => '5', 'status' => 'sent', 'note' => '', 'sent_by' => '7', 'sent_at' => '1800000000', 'answered_by' => '0', 'answered_at' => '0', 'answer_name' => '', 'answer_note' => null);
	$data = array('files' => array(), 'people' => array());

	pg_assert_contains(lang('Waiting for proof approval'), pg_order_proof_version_html($proof, $data + array('open' => true)));

	$html = pg_order_proof_version_html($proof, $data + array('open' => false));
	pg_assert_false(strpos($html, lang('Waiting for proof approval')) !== false);
	pg_assert_contains(lang('Closed'), $html);
}

function test_order_proof_panel_answer_of_an_erased_person()
{
	$proof = array('version' => '1', 'file_id' => '5', 'status' => 'approved', 'note' => '', 'sent_by' => '7', 'sent_at' => '1800000000', 'answered_by' => '0', 'answered_at' => '1800000100', 'answer_name' => '', 'answer_note' => '');
	$data = array('files' => array(), 'people' => array(7 => 'Deniz'), 'open' => true);
	$said = function ($string, $name) { return explode('{var:2}', str_replace('{var:1}', $name, lang($string)))[0]; };

	pg_assert_contains($said('{var:1} answered, {var:2}', lang('Buyer')), pg_order_proof_version_html($proof, $data));
	pg_assert_contains($said('{var:1} approved it for the buyer, {var:2}', 'Deniz'), pg_order_proof_version_html(array('answered_by' => '7') + $proof, $data));
	pg_assert_contains($said('{var:1} approved it for the buyer, {var:2}', lang('Staff')), pg_order_proof_version_html(array('answered_by' => '8') + $proof, $data));
}
