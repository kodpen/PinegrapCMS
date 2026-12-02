<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the file actions of a picture's menu on the product screens'
 * Pictures card (includes/fn/picture_file_actions.php and api.php's
 * picture_file): the gate refuses what the File Manager would refuse, the
 * answer carries the file's facts read again, the quarter turn Edit File
 * shares, and the Scale down ceiling handed to optimize_image().
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/picture_file_actions.php');

function picture_file_actions_handler_body()
{
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/panel/explorer.php'));
	$start = strpos($source, 'function pg_panel_picture_file(');
	pg_assert_true($start !== false, 'the handler is found');
	$end = strpos($source, "\nfunction ", (int) $start + 1);

	return ($end === false) ? (string) substr($source, (int) $start) : (string) substr($source, (int) $start, $end - (int) $start);
}

// The gate: what the File Manager would refuse is refused here too.
function test_picture_file_gate_refuses_what_the_file_manager_refuses()
{
	$row = array('id' => 12, 'name' => 'lamp.jpg', 'folder' => 4, 'design' => 0);
	$design = array('id' => 13, 'name' => 'logo.png', 'folder' => 4, 'design' => 1);

	pg_assert_same('', pg_picture_file_refusal('lamp.jpg', $row, true, 2, false, false), 'edit rights on the folder: allowed');
	pg_assert_same('access', pg_picture_file_refusal('lamp.jpg', $row, false, 0, false, false), 'no right to the folder: refused, whatever the role');
	pg_assert_same('access', pg_picture_file_refusal('logo.png', $design, true, 2, false, false), 'a design file below Designer: refused');
	pg_assert_same('', pg_picture_file_refusal('logo.png', $design, true, 1, false, false), 'a design file for a Designer: allowed');
	pg_assert_same('missing', pg_picture_file_refusal('gone.jpg', null, true, 0, false, false), 'a missing file');
	pg_assert_same('address', pg_picture_file_refusal('https://images.example.com/photo.jpg', null, true, 0, false, false), 'an outside address');
	pg_assert_same('address', pg_picture_file_refusal('//images.example.com/photo.jpg', null, true, 0, false, false), 'an address without its scheme');
	pg_assert_same('erp', pg_picture_file_refusal('invoice.png', $row, true, 0, true, false), 'an ERP document is read-only');
	pg_assert_same('bin', pg_picture_file_refusal('lamp.jpg', $row, true, 0, false, true), 'a file in the Recycle Bin');
}

// The handler: the session, then the token, before anything is read; the
// request's action is one of the list; the gate runs before the action.
function test_picture_file_endpoint_checks_the_token_and_the_gate_first()
{
	$body = picture_file_actions_handler_body();

	$session = strpos($body, 'respond(panel_login_refusal());');
	$user = strpos($body, '= validate_user();');
	$token = strpos($body, 'validate_token();');
	$gate = strpos($body, 'pg_picture_file_refusal(');
	$run = strpos($body, 'pg_picture_file_run(');

	pg_assert_true($session !== false && $session < $user, 'an ended session is refused in JSON first');
	pg_assert_true($token !== false && $token > $user && $token < $gate, 'a bad token is refused before the file is read');
	pg_assert_true($gate !== false && $run !== false && $gate < $run, 'the gate runs before the action');
	pg_assert_contains('check_edit_access($row[\'folder\'])', $body, 'the right to edit the file\'s folder');
	pg_assert_contains('pg_files_include_erp_document(', $body, 'ERP documents are refused');
	pg_assert_contains('in_array($do, pg_picture_file_actions(), true)', $body, 'only the listed actions');

	require_once(PG_FUNCTIONS_DIR . '/includes/panel/actions.php');
	$actions = pg_panel_actions();

	pg_assert_true(isset($actions['picture_file']) && $actions['picture_file']['token'] && $actions['picture_file']['write'], 'the action row asks for the token and writes');
}

function test_picture_file_refusal_messages()
{
	pg_assert_contains('gone.jpg', pg_picture_file_refusal_message('missing', 'gone.jpg'), 'a missing file is named');
	pg_assert_same(lang('Access denied'), pg_picture_file_refusal_message('access', 'lamp.jpg'));
	pg_assert_true(pg_picture_file_refusal_message('address', 'https://x.example/a.jpg') !== '', 'an address is told why');
}

// The answer carries the facts read again after the action.
function test_picture_file_answer_has_the_facts_after()
{
	$after = array('id' => '12', 'name' => 'lamp.jpg', 'folder' => '4', 'type' => 'JPG', 'size' => '655360', 'image_width' => '3000', 'image_height' => '4000', 'optimized' => '0', 'timestamp' => '1764676800');

	$turned = pg_picture_file_answer('rotate_left', array('status' => 'success', 'width' => 3000, 'height' => 4000, 'bytes' => 655360), $after);

	pg_assert_same('success', $turned['status']);
	pg_assert_same(true, $turned['changed'], 'a turn changed the file');
	pg_assert_same(array('state' => 'file', 'id' => 12, 'folder' => 4, 'width' => 3000, 'height' => 4000, 'bytes' => 655360, 'type' => 'jpg', 'optimized' => false), $turned['facts'], 'the sides swapped, the mark cleared');
	pg_assert_same(1764676800, $turned['version'], 'its change time, to ask for the picture past the cache');

	$optimized = pg_picture_file_answer('optimize', array('status' => 'success', 'bytes_before' => 2936012, 'bytes_after' => 655360, 'changed' => true), array_merge($after, array('optimized' => '1')));

	pg_assert_same(2936012, $optimized['bytes_before']);
	pg_assert_same(655360, $optimized['bytes_after']);
	pg_assert_same(true, $optimized['facts']['optimized'], 'Optimize marks the file');

	$same = pg_picture_file_answer('optimize', array('status' => 'success', 'bytes_before' => 1000, 'bytes_after' => 1000, 'changed' => false), $after);

	pg_assert_same(false, $same['changed'], 'nothing gained');

	$facts = pg_picture_file_answer('facts', array('status' => 'success', 'changed' => false), $after);

	pg_assert_same(false, $facts['changed'], 'reading the facts changes nothing');

	$failed = pg_picture_file_answer('rotate_right', array('status' => 'error', 'message' => 'Sorry, we could not rotate that image (lamp.jpg).'), $after);

	pg_assert_same(array('status' => 'error', 'action' => 'rotate_right', 'message' => 'Sorry, we could not rotate that image (lamp.jpg).'), $failed, 'an error passes its sentence on');
	pg_assert_same('error', pg_picture_file_answer('optimize', array('status' => 'success'), null)['status'], 'a row gone after the action');
}

// The quarter turn Edit File and the picture menu share: refused kinds, a
// file not on the disk, the sentences, and Edit File through it.
function test_picture_file_rotate_refuses_and_turns()
{
	pg_assert_same('type', pg_file_rotate_quarter(array('id' => 1, 'name' => 'drawing.svg'), true, 1)['reason'], 'an SVG has no pixels to turn');
	pg_assert_same('missing', pg_file_rotate_quarter(array('id' => 1, 'name' => 'pg_no_such_' . getmypid() . '.jpg'), true, 1)['reason'], 'a file not on the disk');
	pg_assert_contains('lamp.jpg', pg_image_rotate_failure_message('animated', 'lamp.jpg'), 'the sentence names the file');
	pg_assert_contains('lamp.jpg', pg_image_rotate_failure_message('failed', 'lamp.jpg'), 'an unknown reason still names the file');

	$edit_file = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_file.php');

	pg_assert_contains('pg_file_rotate_quarter(', $edit_file, 'Edit File turns through the shared function');
	pg_assert_true(strpos($edit_file, "'rotate'  => !empty(\$_POST['rotate_left'])") === false, 'its own copy of the turn is gone');
}

// Scale down goes to the shop's product ceiling, not the File Manager's.
function test_picture_file_scale_uses_the_product_ceiling()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/picture_file_actions.php');

	pg_assert_contains("pg_image_settings()['product_max_dimension']", $source);
	pg_assert_contains("optimize_image((int) \$row['id'], 'resize', array('max_dimension' => \$ceiling, 'resize_trigger' => \$ceiling))", $source);

	$optimize = (string) file_get_contents(PG_FUNCTIONS_DIR . '/optimize_image.php');

	pg_assert_contains("function optimize_image(\$file_id, \$mode = 'optimize', \$limits = array())", $optimize);
	pg_assert_contains("isset(\$limits['max_dimension'])", $optimize, 'a caller\'s ceiling replaces the setting');
}
