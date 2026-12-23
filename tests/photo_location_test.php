<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A photo's location data is removed when it is uploaded
 * (includes/fn/photo_location.php): the Exif GPS part and the GPS fields of
 * the XMP packet go, the picture data, the orientation, the date and the
 * camera stay, and a file without a location stays the same byte for byte.
 * The coordinates here are made up.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// A TIFF block: orientation 6, a camera make, an Exif directory with the date
// taken, and on request a GPS directory (latitude 12 34 56).
function photo_location_tiff($big = false, $gps = 'place')
{
	$s = $big ? 'n' : 'v';
	$l = $big ? 'N' : 'V';
	$entry = function ($tag, $type, $count, $value) use ($s, $l) {
		return pack($s . $s . $l, $tag, $type, $count) . $value;
	};
	$entries = ($gps === '') ? 3 : 4;
	$make_at = 8 + 2 + 12 * $entries + 4;
	$exif_at = $make_at + 10;
	$date_at = $exif_at + 2 + 12 + 4;
	$gps_at = $date_at + 20;
	$place_at = $gps_at + 2 + 36 + 4;

	$block = ($big ? "MM\x00*" : "II*\x00") . pack($l, 8) . pack($s, $entries)
		. $entry(0x010F, 2, 10, pack($l, $make_at))
		. $entry(0x0112, 3, 1, pack($s, 6) . "\x00\x00")
		. $entry(0x8769, 4, 1, pack($l, $exif_at));

	if ($gps !== '') {
		$block .= $entry(0x8825, 4, 1, pack($l, $gps_at));
	}

	$block .= pack($l, 0) . "TestMaker\x00"
		. pack($s, 1) . $entry(0x9003, 2, 20, pack($l, $date_at)) . pack($l, 0)
		. "2024:01:02 03:04:05\x00";

	if ($gps === 'version') {
		$block .= pack($s, 1) . $entry(0, 1, 4, "\x02\x03\x00\x00") . pack($l, 0);
	} elseif ($gps === 'place') {
		$block .= pack($s, 3) . $entry(0, 1, 4, "\x02\x03\x00\x00") . $entry(1, 2, 2, "N\x00\x00\x00")
			. $entry(2, 5, 3, pack($l, $place_at)) . pack($l, 0) . photo_location_place($big);
	}

	return $block;
}

function photo_location_place($big = false)
{
	return pack($big ? 'N6' : 'V6', 12, 1, 34, 1, 5678, 100);
}

function photo_location_xmp($place = true)
{
	return '<x:xmpmeta xmlns:x="adobe:ns:meta/"><rdf:Description xmlns:exif="http://ns.adobe.com/exif/1.0/" tiff:Make="TestMaker"'
		. ($place ? ' exif:GPSLatitude="12,34.5678N"' : '') . '>'
		. ($place ? '<exif:GPSLongitude>98,45.4321E</exif:GPSLongitude><exif:GPSVersionID>2.3.0.0</exif:GPSVersionID>' : '')
		. '<dc:title>Holiday</dc:title></rdf:Description></x:xmpmeta>';
}

function photo_location_segment($data)
{
	return "\xFF\xE1" . pack('n', strlen($data) + 2) . $data;
}

function photo_location_drawn($type)
{
	$image = imagecreatetruecolor(24, 16);
	imagefilledrectangle($image, 2, 2, 12, 12, imagecolorallocate($image, 200, 40, 90));
	ob_start();
	call_user_func('image' . $type, $image);

	return (string) ob_get_clean();
}

// A JPEG with these segments after its first marker.
function photo_location_jpeg($segments)
{
	return "\xFF\xD8" . $segments . substr(photo_location_drawn('jpeg'), 2);
}

function photo_location_png($type, $data)
{
	$png = photo_location_drawn('png');

	return substr($png, 0, 33) . pack('N', strlen($data)) . $type . $data . pack('N', crc32($type . $data)) . substr($png, 33);
}

function photo_location_box($type, $data)
{
	return pack('N', strlen($data) + 8) . $type . $data;
}

// A HEIF file of an Exif item, in two extents, and an XMP item.
function photo_location_heif($exif, $xmp)
{
	$exif = pack('N', 0) . $exif;
	$make = function ($at) use ($exif, $xmp) {
		$infe = function ($id, $rest) {
			return photo_location_box('infe', "\x02\x00\x00\x00" . pack('nn', $id, 0) . $rest);
		};
		$iinf = photo_location_box('iinf', "\x00\x00\x00\x00" . pack('n', 2) . $infe(1, "Exif\x00") . $infe(2, "mime\x00application/rdf+xml\x00"));
		$iloc = photo_location_box('iloc', "\x00\x00\x00\x00\x44\x00" . pack('n', 2)
			. pack('nnnNNNN', 1, 0, 2, $at, 100, $at + 100, strlen($exif) - 100)
			. pack('nnnNN', 2, 0, 1, $at + strlen($exif), strlen($xmp)));

		return photo_location_box('ftyp', "heic\x00\x00\x00\x00mif1heic") . photo_location_box('meta', "\x00\x00\x00\x00" . $iinf . $iloc);
	};
	$head = $make(0);

	return $make(strlen($head) + 8) . photo_location_box('mdat', $exif . $xmp . 'picture');
}

function photo_location_file($bytes)
{
	$path = tempnam(sys_get_temp_dir(), 'pg_photo_');
	file_put_contents($path, $bytes);

	return $path;
}

function test_photo_location_leaves_a_jpeg_and_nothing_else_does()
{
	foreach (array(false, true) as $big) {
		$photo = photo_location_jpeg(photo_location_segment("Exif\x00\x00" . photo_location_tiff($big)));
		$clean = pg_photo_location_remove($photo);

		pg_assert_true($clean['found'], 'the location was not seen');
		pg_assert_true($clean['whole'], 'something else was lost');
		pg_assert_false(strpos($clean['bytes'], photo_location_place($big)), 'the coordinates are still there');
		pg_assert_same(strlen($photo), strlen($clean['bytes']), 'the length changed');

		$picture = strpos($photo, "\xFF\xDB");
		pg_assert_same(md5(substr($photo, $picture)), md5(substr($clean['bytes'], $picture)), 'the picture data changed');

		if (function_exists('exif_read_data')) {
			$path = photo_location_file($clean['bytes']);
			$exif = exif_read_data($path);
			unlink($path);
			pg_assert_same(6, $exif['Orientation'] ?? null);
			pg_assert_same('TestMaker', $exif['Make'] ?? null);
			pg_assert_same('2024:01:02 03:04:05', $exif['DateTimeOriginal'] ?? null);
			pg_assert_false(isset($exif['GPSLatitude']) || isset($exif['GPSLatitudeRef']), 'a GPS field is still read');
		}

		pg_assert_false(pg_photo_location_remove($clean['bytes'])['found'], 'a second run still finds one');
	}
}

function test_photo_location_absent_leaves_the_file_as_it_is()
{
	$files = array(
		'no metadata' => photo_location_drawn('jpeg'),
		'no GPS part' => photo_location_jpeg(photo_location_segment("Exif\x00\x00" . photo_location_tiff(false, ''))),
		'a GPS version alone' => photo_location_jpeg(photo_location_segment("Exif\x00\x00" . photo_location_tiff(false, 'version'))),
		'XMP without GPS' => photo_location_jpeg(photo_location_segment("http://ns.adobe.com/xap/1.0/\x00" . photo_location_xmp(false))),
		'png' => photo_location_png('eXIf', photo_location_tiff(true, '')),
		'text' => 'exif:GPSLatitude="12,34.5678N"',
		'pdf' => '%PDF-1.4 ' . photo_location_tiff(),
		'empty' => '');

	foreach ($files as $name => $bytes) {
		$clean = pg_photo_location_remove($bytes);
		pg_assert_false($clean['found'], $name . ': a location was seen');
		pg_assert_true($clean['bytes'] === $bytes, $name . ': the bytes changed');

		$path = photo_location_file($bytes);
		touch($path, 1000000000);
		pg_assert_true(pg_photo_location_clean_file($path), $name . ': refused');
		clearstatcache();
		pg_assert_same(1000000000, filemtime($path), $name . ': the file was written');
		unlink($path);
	}
}

function test_photo_location_xmp_loses_its_gps_fields_only()
{
	$clean = pg_photo_location_xmp(photo_location_xmp());

	pg_assert_same(strlen(photo_location_xmp()), strlen($clean));
	pg_assert_false(strpos($clean, 'GPS'), 'a GPS field stayed');
	pg_assert_false(strpos($clean, '45.4321'), 'a coordinate stayed');
	pg_assert_contains('tiff:Make="TestMaker"', $clean);
	pg_assert_contains('<dc:title>Holiday</dc:title>', $clean);

	pg_assert_same(false, pg_photo_location_xmp('<exif:GPSLatitude>12,34N'), 'an element never closed');
	pg_assert_same(false, pg_photo_location_xmp((string) mb_convert_encoding(photo_location_xmp(), 'UTF-16LE', 'UTF-8')), 'UTF-16');
}

function test_photo_location_leaves_a_jpeg_xmp_packet_in_parts()
{
	$packet = photo_location_xmp();
	$digest = strtoupper(md5($packet));
	$segments = photo_location_segment("http://ns.adobe.com/xap/1.0/\x00" . '<x xmpNote:HasExtendedXMP="' . $digest . '"/>');

	// The cut falls inside a coordinate.
	$cut = strpos($packet, '34.5678');
	foreach (array(array(0, $cut), array($cut, strlen($packet) - $cut)) as $part) {
		$segments .= photo_location_segment("http://ns.adobe.com/xmp/extension/\x00" . $digest . pack('NN', strlen($packet), $part[0]) . substr($packet, $part[0], $part[1]));
	}

	$clean = pg_photo_location_remove(photo_location_jpeg($segments));
	pg_assert_true($clean['found'] && $clean['whole']);
	pg_assert_false(strpos($clean['bytes'], '34.5678'));
	pg_assert_same(3, substr_count($clean['bytes'], strtoupper(md5(pg_photo_location_xmp($packet)))), 'the digest was not renewed');
}

function test_photo_location_leaves_a_png()
{
	$raw = "Exif\x00\x00" . photo_location_tiff();
	$raw = "\nexif\n" . sprintf('%8d', strlen($raw)) . "\n" . chunk_split(bin2hex($raw), 72, "\n");
	$files = array(
		'eXIf' => array('eXIf', photo_location_tiff(true)),
		'iTXt' => array('iTXt', "XML:com.adobe.xmp\x00\x00\x00\x00\x00" . photo_location_xmp()),
		'packed iTXt' => array('iTXt', "XML:com.adobe.xmp\x00\x01\x00\x00\x00" . gzcompress(photo_location_xmp())),
		'raw profile' => array('zTXt', "Raw profile type exif\x00\x00" . gzcompress($raw)),
		'a field of its own' => array('tEXt', "exif:GPSLatitude\x0012/1, 34/1, 5678/100"));

	foreach ($files as $name => $chunk) {
		$clean = pg_photo_location_remove(photo_location_png($chunk[0], $chunk[1]));
		pg_assert_true($clean['found'] && $clean['whole'], $name . ': not removed');
		pg_assert_false(pg_photo_location_remove($clean['bytes'])['found'], $name . ': still there');

		// Every chunk's checksum holds, and the picture is the same.
		$picture = '';
		for ($at = 8; $at < strlen($clean['bytes']); $at += 12 + $size) {
			$size = unpack('N', substr($clean['bytes'], $at, 4))[1];
			$body = substr($clean['bytes'], $at + 4, 4 + $size);
			pg_assert_same(pack('N', crc32($body)), substr($clean['bytes'], $at + 8 + $size, 4), $name . ': checksum');
			$picture .= (substr($body, 0, 4) === 'IDAT') ? substr($body, 4) : '';
		}
		pg_assert_true(($picture !== '') && (strpos(photo_location_drawn('png'), $picture) !== false), $name . ': picture data');
	}
}

function test_photo_location_leaves_webp_heif_and_tiff()
{
	$exif = photo_location_tiff();
	$xmp = photo_location_xmp();
	$chunk = function ($type, $data) {
		return $type . pack('V', strlen($data)) . $data . ((strlen($data) % 2) ? "\x00" : '');
	};
	$body = 'WEBP' . $chunk('VP8 ', 'picture') . $chunk('EXIF', $exif) . $chunk('XMP ', $xmp);
	$files = array(
		'webp' => 'RIFF' . pack('V', strlen($body)) . $body,
		'heif' => photo_location_heif($exif, $xmp),
		'tiff' => $exif);

	foreach ($files as $name => $bytes) {
		$clean = pg_photo_location_remove($bytes);
		pg_assert_true($clean['found'] && $clean['whole'], $name . ': not removed');
		pg_assert_same(strlen($bytes), strlen($clean['bytes']), $name . ': length');
		pg_assert_false(strpos($clean['bytes'], photo_location_place()), $name . ': Exif coordinates');
		pg_assert_false(strpos($clean['bytes'], '34.5678'), $name . ': XMP coordinates');
		pg_assert_contains('TestMaker', $clean['bytes']);
		pg_assert_contains('2024:01:02 03:04:05', $clean['bytes']);
	}
}

// Every cut and every changed byte of a metadata block: no warning (the
// runner turns one into an error), no endless loop, the length kept.
function test_photo_location_reads_broken_blocks()
{
	foreach (array(photo_location_tiff(), photo_location_tiff(true), photo_location_heif(photo_location_tiff(), photo_location_xmp())) as $block) {
		for ($i = 0; $i < strlen($block); $i++) {
			pg_photo_location_remove(substr($block, 0, $i));

			foreach (array("\x00", "\x08", "\xFF") as $byte) {
				$broken = $block;
				$broken[$i] = $byte;
				$length = strlen(pg_photo_location_remove($broken)['bytes']);

				if ($length !== strlen($block)) {
					pg_assert_same(strlen($block), $length, 'byte ' . $i);
				}
			}
		}
	}

	// A directory that leads to itself, as the next one and as its Exif part.
	$loop = "II*\x00" . pack('V', 8) . pack('v', 1) . pack('vvVV', 0x8769, 4, 1, 8) . pack('V', 8);
	pg_assert_same($loop, pg_photo_location_remove($loop)['bytes']);

	// A segment that says it is longer than the file.
	$cut = "\xFF\xD8\xFF\xE1\xFF\xFFExif\x00\x00" . photo_location_tiff();
	pg_assert_false(strpos(pg_photo_location_remove($cut)['bytes'], photo_location_place()));
}

function test_photo_location_that_cannot_be_cut_out_goes_through_the_engine()
{
	$photo = photo_location_jpeg(photo_location_segment("http://ns.adobe.com/xap/1.0/\x00" . '<exif:GPSLatitude>12,34.5678N'));
	$asked = null;

	$path = photo_location_file($photo);
	pg_assert_true(pg_photo_location_clean_file($path, function ($path, $options) use (&$asked) {
		$asked = $options;

		return array('status' => 'success', 'data' => photo_location_drawn('jpeg'));
	}));
	pg_assert_same(array('write' => false), $asked);
	pg_assert_true(file_get_contents($path) === photo_location_drawn('jpeg'), 'the engine\'s picture was not stored');

	// An engine that cannot write it: the part goes, the picture stays.
	file_put_contents($path, $photo);
	pg_assert_true(pg_photo_location_clean_file($path, function () {
		return array('status' => 'error', 'reason' => 'x');
	}));
	$stored = file_get_contents($path);
	pg_assert_false(strpos($stored, '34.5678'));
	pg_assert_same(strlen($photo), strlen($stored));

	// The engine itself.
	file_put_contents($path, $photo);
	pg_assert_true(pg_photo_location_clean_file($path));
	pg_assert_false(strpos(file_get_contents($path), '34.5678'));
	pg_assert_true(getimagesize($path) !== false);
	unlink($path);
}

function test_photo_location_copy_stores_the_photo_without_it()
{
	$source = photo_location_file(photo_location_jpeg(photo_location_segment("Exif\x00\x00" . photo_location_tiff())));
	$target = $source . '.jpg';

	pg_assert_true(pg_photo_copy_new($source, $target));
	pg_assert_false(strpos(file_get_contents($target), photo_location_place()));
	pg_assert_contains(photo_location_place(), file_get_contents($source));
	pg_assert_false(pg_photo_copy_new($source . '.none', $source . '.2'), 'a missing file was copied');
	pg_assert_false(file_exists($source . '.2'));

	unlink($source);
	unlink($target);
}

function test_photo_location_placed_upload_keeps_the_rest()
{
	$source = photo_location_file(photo_location_jpeg(photo_location_segment("Exif\x00\x00" . photo_location_tiff())));
	$target = $source . '.jpg';

	pg_assert_true(pg_cf_place_upload(array('error' => UPLOAD_ERR_OK, 'tmp_name' => $source), $target));
	pg_assert_false(strpos(file_get_contents($target), photo_location_place()));
	pg_assert_contains('TestMaker', file_get_contents($target));

	unlink($source);
	unlink($target);
}
