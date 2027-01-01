<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The File Manager's upload limit and its notices. The window states and
 * checks a limit no larger than a browser can send as a data URL inside one
 * JSON request (pg_explorer_upload_max_bytes()), and a file FileReader still
 * reads as nothing is named and not sent, on both the folder and the backup
 * upload paths (#8989). A notice naming a long file wraps the name inside
 * its box, close button included (#8979).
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
require_once(PG_FUNCTIONS_DIR . '/view_folder_and_files_f.php');

// 2^29 - 24 characters less 1 MB, as base64: 401,866,734 bytes, written
// "383.2 MB"; the server's own smaller ceiling wins.
function test_explorer_upload_max_bytes()
{
	$browser = pg_explorer_upload_max_bytes(0);

	pg_assert_same(401866734, $browser, 'the browser ceiling');
	pg_assert_true((int) ceil($browser / 3) * 4 + 1048576 <= 536870888, 'its data URL fits a Chrome string');
	pg_assert_same($browser, pg_explorer_upload_max_bytes(1181116006), 'a 1.1 GB server is capped');
	pg_assert_same(62914560, pg_explorer_upload_max_bytes(62914560), 'a 60 MB server keeps its own');
	pg_assert_same($browser, pg_explorer_upload_max_bytes(-5), 'no figure is the browser ceiling');
	pg_assert_same('383.2 MB', convert_bytes_to_string($browser, 'floor'), 'the figure the window prints');
}

// Every listing that hands the window its limit goes through the cap.
function test_explorer_upload_limit_is_capped_everywhere()
{
	$list = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/explorer/handle_list.php');
	$backups = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/explorer/handle_backups.php');

	pg_assert_same(2, substr_count($list, "\$upload_max_bytes = pg_explorer_upload_max_bytes(\$upload_limits['json_max']);"), 'the folder and the flat listings');
	pg_assert_false(strpos($list, "'upload_max_bytes' => \$upload_limits['json_max']") !== false, 'no raw figure in a listing');
	pg_assert_contains("\$upload_max_bytes = pg_explorer_upload_max_bytes(\$upload_limits['json_max']);", $backups, 'the backup listing');
	pg_assert_contains("'upload_max_label' => convert_bytes_to_string(\$upload_max_bytes, 'floor')),", $backups);
}

// An empty read is a named failure that sends nothing, on both paths.
function test_explorer_upload_empty_read_is_not_sent()
{
	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_folders.php');

	pg_assert_contains("function uploadReadUsable(result) {\n        return (typeof result === 'string') && (result.indexOf('base64,') !== -1);\n    }", $screen);
	pg_assert_contains("if (!uploadReadUsable(reader.result)) {\n                    failed++;\n                    toast(entry.file.name + ': ' + L.upload_read_failed, false);\n                    next();\n                    return;\n                }\n\n                api({\n                    type: 'explorer_backup_upload',", $screen, 'backups');
	pg_assert_contains("if (!uploadReadUsable(reader.result)) {\n                        toast(file.name + ': ' + L.upload_read_failed, false);\n                        next();\n                        return;\n                    }\n\n                    sendUpload([folderId, file.name, file.size,", $screen, 'folders');
	pg_assert_contains("reader.onerror = function () { failed++; toast(entry.file.name + ': ' + L.upload_read_failed, false); next(); };", $screen, 'a backup read error is said');
	pg_assert_contains("reader.onerror = function () { toast(file.name + ': ' + L.upload_read_failed, false); next(); };", $screen, 'a folder read error names the read');
	pg_assert_contains("'upload_read_failed' => lang('The browser could not read the file, so it was not sent.'),", $screen);
}

// A long name without a break wraps inside the notice (#8979): the notice
// is pgToast()'s, whose text takes what is left of the row and breaks inside
// a word, while the action and Close keep their size.
function test_explorer_toast_wraps_a_long_name()
{
	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_folders.php');
	$start = strpos($screen, "\n    function toast(");
	$toast = substr($screen, $start, strpos($screen, "\n    function ", $start + 1) - $start);

	pg_assert_contains('window.pgToast.make({', $toast);
	pg_assert_contains("action: action ? { label: action.label, onClick: action.run } : null,", $toast, 'the action button stays');

	$css = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/css/backend.src.css');
	pg_assert_true((bool) preg_match('/\.pg-toast-text \{[^}]*min-width: 0;[^}]*overflow-wrap: anywhere;/', $css), 'the text breaks inside the toast');
	pg_assert_true((bool) preg_match('/\.pg-toast-action \{[^}]*flex: none;[^}]*white-space: nowrap;/', $css), 'the action keeps its size');
	pg_assert_true((bool) preg_match('/\.pg-toast-close \{[^}]*flex: none;/', $css), 'the close button keeps its size');
}

// nginx refuses a body over its own limit (1 MB by default) with a 413 and an
// HTML page: "Please try again" sent people round in circles. Every upload of
// the screen, and the photos of a product, say that the server takes less.
function test_explorer_upload_server_refusal_says_too_large()
{
	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_folders.php');

	pg_assert_contains("if (status === 413) { return L.upload_too_large_server; }", $screen);
	pg_assert_contains("'upload_too_large_server' => lang(", $screen);
	pg_assert_same(3, substr_count($screen, "+ ': ' + failedText(xhr), false); }"), 'a file, its folder and a backup');
	pg_assert_same(0, preg_match('/uploadAnswerLost\(xhr\)[^\n]*L\.request_failed/', $screen), 'no upload says "try again"');

	pg_assert_contains("(xhr.status === 413)) ? label('too_large_server')", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/product_builder.js'), 'a product\'s photos');
	pg_assert_contains("'too_large_server'", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/product_builder.php'), 'with its sentence');
}

// The limit is the server block's, so the sample names it.
function test_explorer_upload_nginx_sample_names_its_limit()
{
	pg_assert_contains('client_max_body_size', pg_server_config_default('nginx'));
}
