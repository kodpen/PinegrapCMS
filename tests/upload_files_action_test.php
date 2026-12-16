<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the panel's upload door (api.php action upload_files,
 * pg_panel_upload_files()): the product and variant set screens and the
 * Pictures card store their files through it with the rules and answers of
 * Upload File. The answer is a pure function in includes/fn/files.php; the order of the handler's refusals is pinned in
 * its source.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/files.php');
require_once(PG_FUNCTIONS_DIR . '/includes/panel/actions.php');

function upload_files_action_source($file)
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
}

function upload_files_action_handler_source()
{
	$src = upload_files_action_source('includes/panel/content.php');
	$start = strpos($src, 'function pg_panel_upload_files(');

	return ($start === false) ? '' : substr($src, $start, (int) strpos($src, "\n}\n", $start) - $start);
}

function test_upload_files_answer_fields()
{
	$file = array('id' => 4, 'name' => 'photo.jpg');
	$failed = array('name' => 'big.jpg', 'message' => 'too big');

	$answer = pg_file_upload_answer(array($file), array($failed), 'product', array('product_min_dimension' => 800));

	pg_assert_same(array('status', 'files', 'failed', 'minimum_dimension'), array_keys($answer), 'the fields the screens read');
	pg_assert_same('success', $answer['status'], 'a handled request, whatever failed in it');
	pg_assert_same(array($file), $answer['files']);
	pg_assert_same(array($failed), $answer['failed']);
	pg_assert_same(800, $answer['minimum_dimension'], 'product photos carry the minimum');

	pg_assert_same(0, pg_file_upload_answer(array(), array(), '', array('product_min_dimension' => 800))['minimum_dimension'], 'no profile, no minimum');
}

function test_upload_files_is_a_listed_exempt_action()
{
	$entry = pg_panel_action('upload_files');

	pg_assert_true(is_array($entry), 'listed');
	pg_assert_same('content.php', $entry['file']);
	pg_assert_same('pg_panel_upload_files', $entry['handler']);
	pg_assert_same('exempt', pg_panel_gate('upload_files'), 'every role reaches the handler, which checks for itself');
}

function test_upload_files_refusals_in_order()
{
	$src = upload_files_action_handler_source();

	pg_assert_true($src !== '', 'no handler');

	$session = strpos($src, 'respond(panel_login_refusal())');
	$discarded = strpos($src, 'if (pg_post_body_discarded())');
	$token = strpos($src, 'validate_token();');
	$empty = strpos($src, "\$refuse(400, lang('Please select a file.'))");
	$folder = strpos($src, "\$refuse(403, lang('Access denied.'))", (int) $empty);
	$store = strpos($src, 'pg_file_store_upload_batch(');

	pg_assert_true($session !== false && $discarded !== false && $session < $discarded, 'session before the body size');
	pg_assert_true($token !== false && $discarded < $token, 'a discarded body is said before the token it lost');
	pg_assert_true($empty !== false && $token < $empty, 'token before the empty batch');
	pg_assert_true($folder !== false && $empty < $folder, 'empty batch before the folder');
	pg_assert_true($store !== false && $folder < $store, 'nothing stored before every check');

	pg_assert_contains('$refuse(413, $message)', $src, 'discarded body not 413');
	pg_assert_contains("'Nothing was uploaded. The request was {var:1} and this server accepts at most {var:2} in one upload.", $src, 'not the Upload File sentence');
	pg_assert_contains("'error'   => \$message", $src, 'refusal has no error key');
	pg_assert_contains('http_response_code($status);', $src);
	pg_assert_contains("pg_upload_image_profile(\$request['image_profile'] ?? '', \$image_settings)", $src, 'asks the one profile function');
	pg_assert_contains('return pg_file_upload_answer(', $src, 'answers through the shared answer');
}

function test_upload_files_discarded_body_reaches_the_handler()
{
	$api = upload_files_action_source('api.php');

	$door = strpos($api, "\$request_upload_door = \$request_multipart && ((\$_GET['action'] ?? '') === 'upload_files');");
	$early = strpos($api, "if ((\$request === null) && (\$raw_request === '')");

	pg_assert_true($door !== false && $early !== false && $door < $early, 'the early size answer would take the request first');
	pg_assert_contains("\$request = array('action' => 'upload_files');", $api);
}

function test_upload_files_callers_post_to_the_door()
{
	$js = upload_files_action_source('assets/js/product_builder.js');

	pg_assert_contains("url:         'api.php?action=upload_files',", $js, 'product screens do not post to the door');
	pg_assert_contains("form.append('action', 'upload_files');", $js);
	pg_assert_false(strpos($js, 'add_file.php') !== false, 'product_builder.js still names add_file.php');
	pg_assert_false(strpos(upload_files_action_source('assets/js/pg_pics_menu.js'), 'add_file.php') !== false, 'pg_pics_menu.js still names add_file.php');
}

function test_upload_files_add_file_shares_the_batch()
{
	$src = upload_files_action_source('add_file.php');

	pg_assert_contains('pg_file_store_upload_batch(', $src, 'Upload File stores its own way');
	pg_assert_contains('pg_file_upload_answer(', $src, 'Upload File answers its own way');
}
