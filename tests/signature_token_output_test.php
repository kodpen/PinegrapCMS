<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that a signature field's ^^token^^ reads the drawing's file on the
 * form list view (get_form_list_view.php), which reads a submission with its
 * own query. A signature's form_data
 * row holds no text, only the file id, so a query that reads form_data.data
 * prints nothing where the signature should be.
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

// Every select of the list view that reads a file upload's file name for
// printing reads a signature's too.
function test_signature_token_list_view_selects_the_file_name()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/get_form_list_view.php');

	pg_assert_same(0, substr_count($source, "} else if (\$field['type'] == 'file upload') {\n                        \$sql_select"), 'the field list select names the signature too');
	pg_assert_same(0, substr_count($source, "} else if (\$custom_field['type'] == 'file upload') {\n                    \$sql_select"), 'the layout select names the signature too');
	pg_assert_same(2, substr_count($source, "array('file upload', 'signature')"), 'both output selects read the file name of a signature');
}

// The image the token prints for a file name.
function test_signature_token_prints_the_image()
{
	$html = prepare_form_data_for_output('signature_1_2_ab.png', 'signature', true);

	pg_assert_contains('<img src="', $html);
	pg_assert_contains('signature_1_2_ab.png', $html);
	pg_assert_same('', prepare_form_data_for_output('', 'signature', true));
}
