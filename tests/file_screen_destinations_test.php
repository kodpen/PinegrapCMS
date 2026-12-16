<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for where Upload Design Files goes after the back arrow and a
 * finished upload: the send_to it was opened with (a filtered list, the
 * dashboard), never a raw request value; without one, All Design Files.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The source of a panel screen.
function file_screen_destinations_source($file)
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
}

function test_upload_screens_back_arrow_and_success_follow_send_to()
{
	// The screen, where it goes without send_to, its list crumb (label, list).
	$cases = array(
		'add_design_file.php' => array('view_design_files.php', 'All Design Files', 'view_design_files.php'),
	);

	foreach ($cases as $file => $case) {
		list($back, $label, $list) = $case;
		$source = file_screen_destinations_source($file);

		pg_assert_true(strpos($source, "'cancel'=>array('enable'=>'true','url'=>pg_send_to_url('" . $back . "'))") !== false, $file . ': the back arrow goes to send_to');
		pg_assert_true(strpos($source, "array('label' => lang('" . $label . "'), 'url' => pg_send_to_list_url(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/" . $list . "'))") !== false, $file . ': the list crumb keeps a filtered list only');
		pg_assert_true(strpos($source, '$("#send_to").val()') === false, $file . ': the finished upload does not follow the raw request value');
		pg_assert_true(strpos($source, "window.location = ' . json_encode(pg_send_to_url('" . $back . "'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';") !== false, $file . ': the finished upload goes to the server-checked send_to');
	}
}
