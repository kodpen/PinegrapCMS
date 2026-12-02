<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the "Compress and scale down" switch of the Pictures card's
 * options sheet (pg_pb_render_compress_switch() in product_builder.php,
 * uploadProfile() in pg_pics_menu.js): on when the screen opens, off and
 * greyed when the shop's product pipeline is off, and an upload with the
 * switch off sent without image_profile.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/product_builder.php');

function test_compress_switch_is_on_when_the_shop_compresses()
{
	$state = pg_pb_picture_compress_state(array('product_optimize' => 1, 'product_max_dimension' => 2400));

	pg_assert_same(array('on' => true, 'locked' => false, 'ceiling' => 2400), $state);

	$html = pg_pb_render_compress_switch(array('product_optimize' => 1, 'product_max_dimension' => 2400));

	pg_assert_contains('id="pg_pb_compress"', $html);
	pg_assert_contains(' checked', $html, 'on when the screen opens');
	pg_assert_true(strpos($html, 'disabled') === false, 'may be turned off');
	pg_assert_true(strpos($html, 'is-locked') === false, 'not greyed');
	pg_assert_contains('Compress and scale down', $html);
	pg_assert_contains('2,400 px', $html, 'the help names the shop\'s ceiling');
	pg_assert_contains('aria-describedby="pg_pb_compress_line"', $html, 'the help is the switch\'s description');
	pg_assert_true(strpos($html, 'name=') === false, 'posted nowhere with the product form');
}

function test_compress_switch_is_off_and_greyed_when_the_shop_does_not()
{
	$state = pg_pb_picture_compress_state(array('product_optimize' => 0, 'product_max_dimension' => 2400));

	pg_assert_same(false, $state['on'], 'off');
	pg_assert_same(true, $state['locked'], 'greyed');

	$html = pg_pb_render_compress_switch(array('product_optimize' => 0, 'product_max_dimension' => 2400));

	pg_assert_true(strpos($html, ' checked') === false, 'unchecked');
	pg_assert_contains(' disabled', $html, 'cannot be turned on');
	pg_assert_contains('is-locked', $html, 'the row is greyed');
	pg_assert_contains('Turned off in Image settings', $html, 'says where it was turned off');
}

function test_compress_switch_without_settings_is_on()
{
	$state = pg_pb_picture_compress_state(array());

	pg_assert_same(true, $state['on'], 'the embedded default is on');
	pg_assert_same(false, $state['locked']);
}

function test_compress_switch_sits_first_in_the_options_sheet()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/product_builder.php');
	$card = substr($source, strpos($source, 'function pg_pb_render_image_picker('));
	$sheet = substr($card, strpos($card, 'pg-pics-options">'), 1200);

	pg_assert_true(strpos($sheet, '$output_compress_row') !== false, 'the sheet draws the switch');
	pg_assert_true(strpos($sheet, '$output_compress_row') < strpos($sheet, 'pg_pb_upload_folder'), 'above "Upload to"');
}

// The upload's parameters by the switch, run in node.
function compress_switch_js_run($body)
{
	if (!function_exists('exec')) {
		return null;
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$script = "var window = {};\n"
		. file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_pics_menu.js') . "\n"
		. "var P = window.pgPicsMenu.pure;\n"
		. 'process.stdout.write(JSON.stringify((function () {' . $body . '})()));';

	$file = tempnam(sys_get_temp_dir(), 'pgcompress') . '.js';
	file_put_contents($file, $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	pg_assert_same(0, $code, 'node ran: ' . implode("\n", $out));

	return json_decode(implode("\n", $out), true);
}

function test_compress_switch_decides_the_upload_profile()
{
	$out = compress_switch_js_run('return [
		P.uploadProfile({ checked: true, disabled: false }),
		P.uploadProfile({ checked: false, disabled: false }),
		P.uploadProfile({ checked: false, disabled: true }),
		P.uploadProfile(null)
	];');

	if ($out === null) {
		return;
	}

	pg_assert_same('product', $out[0], 'on: compressed and scaled down');
	pg_assert_same('', $out[1], 'off: stored as sent');
	pg_assert_same('', $out[2], 'greyed: stored as sent');
	pg_assert_same('product', $out[3], 'a card without the switch keeps compressing');
}

function test_compress_switch_off_leaves_the_field_out_and_says_so()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/product_builder.js');
	$send = substr($source, strpos($source, 'function sendBatch('), 2000);

	pg_assert_true((bool) preg_match("/if \\(profile\\) \\{\\s*form\\.append\\('image_profile', profile\\);/", $send), 'image_profile only with a profile');
	pg_assert_true(strpos($send, "form.append('image_profile', 'product')") === false, 'never sent unconditionally');

	$report = substr($source, strpos($source, 'function reportUpload('), 2000);

	pg_assert_contains("label('pics_as_sent')", $report, 'the line says the upload was stored as sent');
	pg_assert_contains('Stored as sent, without compression.', pg_pb_picture_upload_labels()['pics_as_sent']);
}
