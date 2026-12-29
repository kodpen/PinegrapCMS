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
	pg_assert_same(2, preg_match_all('/array\(\'file upload\', \'signature\'\), true\)\) \{\s*\$sql_select \.= "\(SELECT files\.name /', $source), 'both output selects read the file name of a signature');
}

// The image the token prints for a file name.
function test_signature_token_prints_the_image()
{
	$html = prepare_form_data_for_output('signature_1_2_ab.png', 'signature', true);

	pg_assert_contains('<img src="', $html);
	pg_assert_contains('signature_1_2_ab.png', $html);
	pg_assert_same('', prepare_form_data_for_output('', 'signature', true));
}

// What prepare_form_data_for_output() prints for a signature's file, in a PHP
// process of its own whose database holds one record: 'html', 'text' and the
// queries asked. $strokes is the record's strokes column, $stored the name of
// its file; null when no process can be started.
function signature_token_test_print($data, $type, $strokes, $stored)
{
	if (!function_exists('exec')) {
		return null;
	}

	$file = tempnam(sys_get_temp_dir(), 'pgsigtoken');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, <<<'PHP'
<?php
define('PG_FUNCTIONS_DIR', $argv[1]);
define('PG_API_ENTRY', true);
define('OUTPUT_PATH', '/');
define('URL_SCHEME', 'https://');
define('HOSTNAME_SETTING', 'site.test');
$asked = array();
function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES); }
function e($text) { return addslashes((string) $text); }
function encode_url_path($path) { return str_replace('%2F', '/', rawurlencode($path)); }
function lang($text) { return is_array($text) ? str_replace('{var:1}', $text['vars'][0], $text['string']) : $text; }
function pg_schema_has() { return true; }
function db_item($sql) {
	if (strpos($sql, 'SHOW COLUMNS') === 0) return array('Type' => "enum('text box','signature')");
	$GLOBALS['asked'][] = $sql;
	return (strpos($sql, "form_id = '12'") && strpos($sql, "form_field_id = '34'"))
		? array('form_id' => 12, 'form_field_id' => 34, 'file_id' => 56, 'strokes' => $GLOBALS['argv'][4]) : null;
}
function db_value($sql) { $GLOBALS['asked'][] = $sql; return strpos($sql, "'56'") ? $GLOBALS['argv'][5] : ''; }
require PG_FUNCTIONS_DIR . '/includes/fn/signature.php';
require PG_FUNCTIONS_DIR . '/includes/fn/forms.php';
$html = prepare_form_data_for_output($argv[2], $argv[3], true);
$html_asked = count($asked);
$text = prepare_form_data_for_output($argv[2], $argv[3], false);
echo json_encode(array('html' => $html, 'text' => $text, 'asked' => $html_asked));
PHP
	);

	$output = array();
	exec(implode(' ', array_map('escapeshellarg', array(
		PHP_BINARY, $file, PG_FUNCTIONS_DIR, $data, $type, $strokes, $stored))) . ' 2>&1', $output);
	unlink($file);

	$result = json_decode(implode("\n", $output), true);

	return is_array($result) ? $result : array('html' => implode("\n", $output), 'text' => '', 'asked' => -1);
}

// A signature given by typing the name is named beside its picture and beside
// its address, with the sentence of the submitted form screen.
function test_signature_token_says_a_typed_name()
{
	$name = 'signature_12_34_0123456789abcdef.png';
	$result = signature_token_test_print($name, 'signature', pg_signature_typed_strokes('Ada <b>'), $name);

	if ($result === null) {
		return;
	}

	pg_assert_contains('<img src="/' . $name . '"', $result['html']);
	pg_assert_contains('Not drawn: signed by typing the name Ada &lt;b&gt;', $result['html'], 'escaped in HTML');
	pg_assert_same('https://site.test/' . $name . ' (Not drawn: signed by typing the name Ada <b>)', $result['text'], 'one line of plain text');
}

// A plain text e-mail has no page around it to complete a path, so the address
// there names the site; the picture on a page keeps the path alone.
function test_signature_token_plain_text_address_is_whole()
{
	$name = 'signature_12_34_0123456789abcdef.png';
	$result = signature_token_test_print($name, 'signature', '[[[1,2,0]]]', $name);

	if ($result === null) {
		return;
	}

	pg_assert_same('https://site.test/' . $name, $result['text'], 'scheme and host in front');
	pg_assert_contains('src="/' . $name . '"', $result['html'], 'the page keeps the path');
}

// A drawn signature, a file no record holds and a file that is not the
// record's print the picture alone.
function test_signature_token_without_a_typed_name_prints_the_picture()
{
	$name = 'signature_12_34_0123456789abcdef.png';
	$typed = pg_signature_typed_strokes('Ada');
	$cases = array(
		'drawn' => array($name, '[[[1,2,0]]]', $name),
		'no strokes' => array($name, '', $name),
		'no record' => array('signature_99_34_0123456789abcdef.png', $typed, $name),
		'another file' => array($name, $typed, 'signature_12_34_ffffffffffffffff.png'),
		'another name' => array('logo.png', $typed, 'logo.png'),
	);

	foreach ($cases as $case => $values) {
		$result = signature_token_test_print($values[0], 'signature', $values[1], $values[2]);

		if ($result === null) {
			return;
		}

		pg_assert_same('<img src="/' . $values[0] . '" alt="Signature" style="max-width:320px;height:auto;background-color:#ffffff">', $result['html'], $case);
		pg_assert_same('https://site.test/' . $values[0], $result['text'], $case);
	}
}

// The ink is nearly black on a transparent picture, so the picture brings its
// own white ground to a dark page or e-mail. The words under it bring neither a
// ground nor a colour: they keep the page's own.
function test_signature_token_picture_has_a_white_ground()
{
	$name = 'signature_12_34_0123456789abcdef.png';
	$result = signature_token_test_print($name, 'signature', pg_signature_typed_strokes('Ada'), $name);

	if ($result === null) {
		return;
	}

	$parts = explode('<br>', $result['html']);

	pg_assert_same(2, count($parts), 'the picture, then the words');
	pg_assert_contains('background-color:#ffffff', $parts[0], 'the longhand, which mail readers know');
	pg_assert_same(false, strpos($parts[1], 'color'), 'the words keep the colours of the page');
	pg_assert_same(false, strpos($result['text'], '#ffffff'), 'plain text carries no style');
}

// A field of another type asks the database nothing, whatever it holds.
function test_signature_token_asks_nothing_for_other_fields()
{
	$name = 'signature_12_34_0123456789abcdef.png';
	$result = signature_token_test_print($name, 'text box', pg_signature_typed_strokes('Ada'), $name);

	if ($result === null) {
		return;
	}

	pg_assert_same(0, $result['asked']);
	pg_assert_same($name, $result['html']);
}
