<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the name and Image Editor links of All Design Files: the file
 * name is escaped and no send_to or file_name is left unencoded, so a
 * legacy file name with '&', '+' or '#' reaches the target whole.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function file_list_links_encoding_source($file)
{
	return str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file));
}

function test_file_lists_encode_send_to_and_file_name()
{
	$cases = array(
		'includes/fn/design_file_list_edit.php' => array(
			"data-pg-image-edit=\"' . h(\$file['name']) . '\"",
			"view_folders.php?file=' . \$id . '&amp;window=1\"",
		),
	);

	foreach ($cases as $file => $needles) {
		$source = file_list_links_encoding_source($file);

		foreach ($needles as $needle) {
			pg_assert_true(strpos($source, $needle) !== false, $file . ' encodes ' . $needle);
		}

		pg_assert_true(strpos($source, "send_to=' . h(escape_javascript(REQUEST_URL))") === false, $file . ' has no unencoded send_to');
		pg_assert_true(strpos($source, "file_name=' . h(\$file['name'])") === false, $file . ' has no unencoded file_name');
	}
}
