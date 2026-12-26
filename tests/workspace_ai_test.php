<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the pictures Pinegrap AI is shown from a channel
 * (includes/workspace/ai_images.php): the asking message's picture is sent
 * as an image_url part, a file the asker may not open is not, the limits
 * hold, and a model that reads no pictures is sent none.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_images.php');

// A candidate: a message's file.
function workspace_ai_test_file($message_id, $name = 'image.png')
{
	return array('message_id' => $message_id, 'file_id' => $message_id + 1000, 'name' => $name);
}

// Every file may be opened and reads as a data: URL naming its message.
function workspace_ai_test_open($candidate)
{
	return true;
}

function workspace_ai_test_read($candidate)
{
	return 'data:image/jpeg;base64,' . base64_encode('m' . (int) $candidate['message_id']);
}

// A picture of the given size written to a temporary file; '' without GD.
function workspace_ai_test_png($width, $height, $alpha = false)
{
	if (!function_exists('imagecreatetruecolor')) {
		return '';
	}

	$image = imagecreatetruecolor($width, $height);

	if ($alpha) {
		imagealphablending($image, false);
		imagesavealpha($image, true);
		imagefill($image, 0, 0, imagecolorallocatealpha($image, 10, 20, 30, 100));
	} else {
		imagefill($image, 0, 0, imagecolorallocate($image, 200, 30, 30));
	}

	$path = tempnam(sys_get_temp_dir(), 'pgimg');
	imagepng($image, $path);
	unset($image);

	return $path;
}

// A JPEG, red on its left half and blue on its right, written to a temporary
// file; $orientation above 0 puts the EXIF tag a phone writes into it.
// '' without GD.
function workspace_ai_test_jpeg($width, $height, $orientation = 0)
{
	if (!function_exists('imagecreatetruecolor') || !function_exists('imagejpeg')) {
		return '';
	}

	$image = imagecreatetruecolor($width, $height);
	imagefill($image, 0, 0, imagecolorallocate($image, 0, 0, 255));
	imagefilledrectangle($image, 0, 0, (int) ($width / 2) - 1, $height - 1, imagecolorallocate($image, 255, 0, 0));

	ob_start();
	imagejpeg($image, null, 95);
	$bytes = (string) ob_get_clean();
	unset($image);

	if ($orientation > 0) {
		$exif = "Exif\x00\x00" . 'II' . pack('v', 42) . pack('V', 8) . pack('v', 1)
			. pack('v', 0x0112) . pack('v', 3) . pack('V', 1) . pack('v', $orientation) . pack('v', 0) . pack('V', 0);
		$bytes = substr($bytes, 0, 2) . "\xFF\xE1" . pack('n', strlen($exif) + 2) . $exif . substr($bytes, 2);
	}

	$path = tempnam(sys_get_temp_dir(), 'pgimg');
	file_put_contents($path, $bytes);

	return $path;
}

// What a data: URL holds: its width and height, and whether its top left and
// bottom right pixels are red or blue.
function workspace_ai_test_seen($url)
{
	$image = imagecreatefromstring((string) base64_decode(substr($url, strpos($url, ',') + 1)));
	$width = imagesx($image);
	$height = imagesy($image);
	$seen = array($width, $height);

	foreach (array(array(2, 2), array($width - 3, $height - 3)) as $at) {
		$color = imagecolorsforindex($image, imagecolorat($image, $at[0], $at[1]));
		$seen[] = ($color['red'] > $color['blue']) ? 'red' : 'blue';
	}

	return $seen;
}

function test_workspace_ai_image_of_the_asking_message_is_sent()
{
	$picked = ws_ai_images_pick(array(workspace_ai_test_file(4713)), true, 'workspace_ai_test_open', 'workspace_ai_test_read');

	pg_assert_same(1, count($picked['shown']), 'the picture is shown');
	pg_assert_same(4713, $picked['shown'][0]['message_id'], 'its message');

	$content = ws_ai_image_content('The request', array($picked['shown'][0]['url']));

	pg_assert_same(array('type' => 'text', 'text' => 'The request'), $content[0], 'the words first');
	pg_assert_same('image_url', $content[1]['type'], 'then an image_url part');
	pg_assert_same('data:image/jpeg;base64,' . base64_encode('m4713'), $content[1]['image_url']['url'], 'with a data: URL');
	pg_assert_same('Only words', ws_ai_image_content('Only words', array()), 'no picture: the text alone');
	pg_assert_contains('image.png (message 4713)', implode("\n", ws_ai_images_lines($picked)), 'the line names what was shown');
}

function test_workspace_ai_image_the_asker_may_not_open_is_not_sent()
{
	$read = array();
	$picked = ws_ai_images_pick(array(workspace_ai_test_file(1), workspace_ai_test_file(2)), true, function ($candidate) {
		return (int) $candidate['message_id'] !== 2;
	}, function ($candidate) use (&$read) {
		$read[] = (int) $candidate['message_id'];

		return workspace_ai_test_read($candidate);
	});

	pg_assert_same(array(1), array_column($picked['shown'], 'message_id'), 'only the one the asker may open');
	pg_assert_same(array(), $picked['not_shown'], 'the other is not even named');
	pg_assert_same(array(1), $read, 'and never read');
}

function test_workspace_ai_image_limits_hold()
{
	$candidates = array(
		workspace_ai_test_file(1), workspace_ai_test_file(2, 'b.JPG'), workspace_ai_test_file(3, 'c.gif'),
		workspace_ai_test_file(4, 'report.pdf'), workspace_ai_test_file(5, 'logo.svg'), workspace_ai_test_file(6, 'd.webp'),
		workspace_ai_test_file(7, 'e.jpeg'), workspace_ai_test_file(8), workspace_ai_test_file(1),
	);
	$picked = ws_ai_images_pick($candidates, true, 'workspace_ai_test_open', 'workspace_ai_test_read');

	pg_assert_same(array(1, 2, 3, 6), array_column($picked['shown'], 'message_id'), 'four pictures, PNG, JPEG, GIF and WebP only, each once');
	pg_assert_same(array(7, 8), array_column($picked['not_shown'], 'message_id'), 'the rest named');
	pg_assert_same(array('limit', 'limit'), array_column($picked['not_shown'], 'reason'), 'over the limit');

	$room = ws_ai_images_pick(array(workspace_ai_test_file(9)), true, 'workspace_ai_test_open', 'workspace_ai_test_read', WS_AI_IMAGE_MAX - ws_ai_images_count(array('images' => array(array('at' => 1, 'files' => array(1, 2, 3, 4))))));
	pg_assert_same(array(), $room['shown'], 'view_image finds no room after four');

	$unreadable = ws_ai_images_pick(array(workspace_ai_test_file(10)), true, 'workspace_ai_test_open', function () {
		return '';
	});
	pg_assert_same('unreadable', $unreadable['not_shown'][0]['reason'], 'a file that is not a picture');

	pg_assert_same(array(1568, 784), ws_ai_image_fit(4000, 2000), 'the long side scaled to 1568');
	pg_assert_same(array(784, 1568), ws_ai_image_fit(1000, 2000), 'a tall one too');
	pg_assert_same(array(800, 600), ws_ai_image_fit(800, 600), 'a small one stays');
}

function test_workspace_ai_image_is_scaled_and_sent_as_jpeg_or_png()
{
	$path = workspace_ai_test_png(2000, 1000);

	if ($path === '') {
		pg_assert_true(true, 'no GD here');
		return;
	}

	$url = ws_ai_image_data_url($path);
	unlink($path);

	pg_assert_same(0, strpos($url, 'data:image/jpeg;base64,'), 'an opaque picture as JPEG');
	$size = getimagesizefromstring(base64_decode(substr($url, strlen('data:image/jpeg;base64,'))));
	pg_assert_same(array(1568, 784), array($size[0], $size[1]), 'scaled down');

	$path = workspace_ai_test_png(40, 30, true);
	$url = ws_ai_image_data_url($path);
	unlink($path);
	pg_assert_same(0, strpos($url, 'data:image/png;base64,'), 'a transparent one as PNG');

	$path = tempnam(sys_get_temp_dir(), 'pgtxt');
	file_put_contents($path, 'not a picture');
	pg_assert_same('', ws_ai_image_data_url($path), 'a file that is not a picture');
	unlink($path);
}

// A phone held upright stores the picture on its side and says so in the
// EXIF orientation; GD reads the pixels alone and writes no tag, so the
// pixels are turned before the picture is sent.
function test_workspace_ai_image_of_a_phone_is_sent_the_right_way_up()
{
	if (workspace_ai_test_jpeg(4, 4) === '') {
		pg_assert_true(true, 'no GD here');
		return;
	}

	$cases = array(
		// width, height, orientation, what the model is sent
		array(120, 80, 0, array(120, 80, 'red', 'blue'), 'no tag: as stored'),
		array(120, 80, 1, array(120, 80, 'red', 'blue'), 'orientation 1: as stored'),
		array(120, 80, 3, array(120, 80, 'blue', 'red'), 'orientation 3: turned half round'),
		array(120, 80, 6, array(80, 120, 'red', 'blue'), 'orientation 6: taller than wide, its left side on top'),
		array(120, 80, 8, array(80, 120, 'blue', 'red'), 'orientation 8: taller than wide, its right side on top'),
		array(2000, 1000, 6, array(784, 1568, 'red', 'blue'), 'orientation 6, scaled down: the sides swapped'),
	);

	foreach ($cases as $case) {
		$path = workspace_ai_test_jpeg($case[0], $case[1], $case[2]);
		$url = ws_ai_image_data_url($path);
		unlink($path);

		pg_assert_same(0, strpos($url, 'data:image/jpeg;base64,'), $case[4] . ', a JPEG');
		pg_assert_same($case[3], workspace_ai_test_seen($url), $case[4]);
	}

	$path = workspace_ai_test_png(60, 40);
	$url = ws_ai_image_data_url($path);
	unlink($path);
	pg_assert_same(array(60, 40), array_slice(workspace_ai_test_seen($url), 0, 2), 'a PNG: as stored');
}

function test_workspace_ai_image_left_out_for_a_model_without_vision()
{
	$read = array();
	$picked = ws_ai_images_pick(array(workspace_ai_test_file(4713), workspace_ai_test_file(4714)), false, 'workspace_ai_test_open', function ($candidate) use (&$read) {
		$read[] = 1;

		return workspace_ai_test_read($candidate);
	});

	pg_assert_same(array(), $picked['shown'], 'nothing shown');
	pg_assert_same(array(), $read, 'nothing read');
	pg_assert_same(array('vision', 'vision'), array_column($picked['not_shown'], 'reason'), 'both named');

	$lines = implode("\n", ws_ai_images_lines($picked));
	pg_assert_contains('image.png (message 4714) not shown', $lines, 'the line says not shown');
	pg_assert_contains('never describe it', $lines, 'and that it is not to be described');
}

function test_workspace_ai_image_named_messages_and_transparency()
{
	pg_assert_same(array(4713, 4714, 12), ws_ai_image_named_ids('mesaj 4713 ve message #4714, <#message:12> ve yine mesaj 4713'), 'the numbers a request names');
	pg_assert_same(array(), ws_ai_image_named_ids('2 messages ago'), 'no number');

	pg_assert_true(ws_ai_image_has_alpha(str_repeat("\0", 25) . chr(6), IMAGETYPE_PNG), 'a PNG with alpha');
	pg_assert_false(ws_ai_image_has_alpha(str_repeat("\0", 25) . chr(2), IMAGETYPE_PNG), 'an RGB PNG');
	pg_assert_true(ws_ai_image_has_alpha('RIFF....WEBPVP8L', IMAGETYPE_WEBP), 'a lossless WebP');
	pg_assert_false(ws_ai_image_has_alpha('RIFF....WEBPVP8 ', IMAGETYPE_WEBP), 'a lossy WebP');
	pg_assert_false(ws_ai_image_has_alpha('', IMAGETYPE_JPEG), 'a JPEG never');
}

// A picture is opened as read_file opens a file: the asker reads the
// message's channel and whoever answers may tell of it, so a private channel
// nobody opened, or one closed on purpose, gives no picture either.
function test_workspace_ai_image_of_a_closed_channel_is_not_sent()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/ai_images.php');
	$start = strpos($source, "\nfunction ws_ai_image_can_open(");
	$body = substr($source, $start, strpos($source, "\n}\n", $start) - $start);

	pg_assert_contains('ws_ai_file_channel_reached($asker, ws_channel((int) $message[\'channel_id\']), $asked_in)', $body, 'the gate of read_file');
	pg_assert_false(strpos($body, 'ws_can_read_channel(') !== false, 'not the asker\'s right alone');
}

// A picture too large to decode in the memory a request may take is not
// decoded: 20 MB of JPEG may be 200 megapixels, and running out of memory
// ended the whole request.
function test_workspace_ai_image_too_large_to_decode_is_not_shown()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/ai_images.php');
	$guard = strpos($source, 'pg_image_ensure_memory((int) $info[0], (int) $info[1])');

	pg_assert_true($guard !== false, 'the picture engine\'s memory check is asked');
	pg_assert_true($guard < strpos($source, 'imagecreatefromstring('), 'before the pixels are decoded');
	pg_assert_false(pg_image_ensure_memory(20000, 20000), 'a 20,000 pixel square is refused');
	pg_assert_contains('too large', implode(' ', ws_ai_images_lines(array('shown' => array(), 'not_shown' => array(workspace_ai_test_file(5) + array('reason' => 'unreadable'))))), 'and the model is told why');
}
