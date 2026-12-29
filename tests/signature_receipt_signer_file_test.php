<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests what the signature evidence receipt (pg_signature_receipt_html() in
 * includes/fn/signature.php) says about a signer whose account is gone and
 * about a file sent with the form, and that neither changes the document
 * fingerprint a receipt made before is checked against.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The fingerprint of the submission below as it was taken before the receipt
// named an attached file. A record in the field holds this value for good.
define('SIGNATURE_RECEIPT_TEST_HASH', '5c1b799ed0154cd91bfb2592094de58106a0be95075ec1be9c30baa4d35a1862');

// The receipt of one submission, printed in a PHP process of its own whose
// database holds a name (field 1), two uploads (2 and 4), an office-use upload
// (5) and the signature (3). $user_id is the record's, $user the name of
// account 7 ('' once it is gone), $file_id the file of field 2 and $files the
// ids still in files. Null when no process can be started.
function signature_receipt_test_print($user_id, $user, $file_id, array $files)
{
	if (!function_exists('exec')) {
		return null;
	}

	$file = tempnam(sys_get_temp_dir(), 'pgsigreceipt');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, <<<'PHP'
<?php
define('PG_FUNCTIONS_DIR', $argv[1]);
define('PG_API_ENTRY', true);
define('OUTPUT_PATH', '/');
define('OUTPUT_SOFTWARE_DIRECTORY', 'pinegrap');
define('HOSTNAME', 'site.test');
define('ENCRYPTION_KEY', str_repeat('k', 32));
date_default_timezone_set('UTC');
$given = json_decode($argv[2], true);
function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES); }
function e($text) { return addslashes((string) $text); }
function lang($text) {
	if (!is_array($text)) return $text;
	if (isset($text['info'])) return 'en';
	foreach ((array) $text['vars'] as $i => $var) $text['string'] = str_replace('{var:' . ($i + 1) . '}', $var, $text['string']);
	return $text['string'];
}
function get_date_format_code() { return 'j/n'; }
function pg_time_format_code() { return 'H:i'; }
function pg_rtl_isolate($html) { return $html; }
function pg_rtl_block_attr() { return ''; }
function pg_rtl_paper_css() { return ''; }
function pg_tr_dir_attr() { return ''; }
function pg_tr_language_rtl() { return false; }
function pg_row_own_name($name) { return $name; }
function pg_schema_has() { return true; }
function pg_config_text() { return ''; }
function prepare_form_data_for_input($value) { return $value; }
function pg_file_reader_path() { return ''; }
function field($id, $label, $type, $office = 0) {
	return array('id' => $id, 'name' => 'f' . $id, 'label' => $label, 'type' => $type, 'required' => 0, 'information' => '',
		'office_use_only' => $office, 'default_value' => '', 'use_folder_name_for_default_value' => 0, 'wysiwyg' => 0);
}
function db_items($sql) {
	global $given;
	if (strpos($sql, 'FROM form_fields')) {
		return array(field(1, 'Name', 'text box'), field(2, 'Contract', 'file upload'), field(4, 'Other papers', 'file upload'),
			field(5, 'Office copy', 'file upload', 1), field(3, 'I agree', 'signature'));
	}
	if (strpos($sql, 'FROM form_data')) {
		$rows = array();
		foreach (array(1 => 0, 2 => $given['file_id'], 4 => 0, 5 => 91, 3 => 90) as $id => $file_id) {
			$rows[] = array('form_field_id' => $id, 'data' => ($id === 1) ? 'Ada Example' : '', 'type' => 'standard', 'file_id' => $file_id,
				'found_id' => in_array($file_id, $given['files'], true) ? $file_id : null);
		}
		if (strpos($sql, 'file_id > 0')) {
			$rows = array_values(array_filter($rows, function ($row) { return $row['file_id'] > 0; }));
		}
		return $rows;
	}
	return array();
}
function db_item($sql) {
	if (strpos($sql, 'FROM files')) return array('name' => 'secret-address.png');
	if (strpos($sql, 'FROM forms')) return array('reference_code' => 'REF1', 'submitted_timestamp' => 1764590422);
	return array();
}
function db_value($sql) {
	if (strpos($sql, 'FROM user ')) return strpos($sql, "'7'") ? $GLOBALS['given']['user'] : '';
	return strpos($sql, 'FROM page ') ? 'enrolment' : '';
}
require PG_FUNCTIONS_DIR . '/includes/fn/signature.php';
$record = array('id' => 1, 'form_id' => 12, 'form_field_id' => 3, 'page_id' => 34, 'user_id' => $given['user_id'], 'file_id' => 90,
	'image_hash' => '', 'consent_text' => 'I agree', 'document_hash' => $given['hash'], 'strokes' => '[]', 'signed_at' => 1764590422,
	'ip_address' => '192.0.2.1', 'user_agent' => 'Browser', 'seal' => '', 'stamp_token' => '', 'stamp_time' => 0, 'stamp_digest' => '', 'stamp_authority' => '');
$record['seal'] = pg_signature_seal($record);
echo json_encode(array('html' => pg_signature_receipt_html($record),
	'hash' => pg_signature_stored_document_hash(34, 12, 3, 'I agree')));
PHP
	);

	$output = array();
	exec(implode(' ', array_map('escapeshellarg', array(PHP_BINARY, $file, PG_FUNCTIONS_DIR, json_encode(array(
		'user_id' => $user_id, 'user' => $user, 'file_id' => $file_id, 'files' => $files, 'hash' => SIGNATURE_RECEIPT_TEST_HASH))))) . ' 2>&1', $output);
	unlink($file);

	$result = json_decode(implode("\n", $output), true);

	return is_array($result) ? $result : array('html' => implode("\n", $output), 'hash' => '');
}

// The value printed beside a label of the receipt.
function signature_receipt_test_value($html, $label)
{
	return preg_match('~<div class="key">' . preg_quote($label, '~') . '</div><div class="value">(.*?)</div></div>~s', $html, $match) ? $match[1] : null;
}

// A signer with an account is named by it, one whose account is gone by its
// number, and only a signature given without an account is a guest's.
function test_signature_receipt_names_a_deleted_signer_by_number()
{
	$cases = array(
		array(7, 'ada', 'ada'),
		array(7, '', 'Deleted user #7'),
		array(0, '', 'Guest'),
	);

	foreach ($cases as $case) {
		$result = signature_receipt_test_print($case[0], $case[1], 0, array(90, 91));

		if ($result === null) {
			return;
		}

		pg_assert_same($case[2], signature_receipt_test_value($result['html'], 'Signed by'), $case[2]);
	}
}

// The row of an attached file says so, and that the fingerprint does not cover
// it; a deleted file is told; an upload left empty keeps the dash.
function test_signature_receipt_says_a_file_was_attached()
{
	$outside = 'The file itself is not part of the signed fingerprint.';
	$dash = '<span class="muted">&mdash;</span>';
	$kept = signature_receipt_test_print(0, '', 60, array(60, 90, 91));

	if ($kept === null) {
		return;
	}

	$gone = signature_receipt_test_print(0, '', 60, array(90, 91));
	$empty = signature_receipt_test_print(0, '', 0, array(90, 91));

	pg_assert_same('A file was attached.<br><small>' . $outside . '</small>', signature_receipt_test_value($kept['html'], 'Contract'), 'attached');
	pg_assert_same('A file was attached; it has been deleted since.<br><small>' . $outside . '</small>', signature_receipt_test_value($gone['html'], 'Contract'), 'deleted since');
	pg_assert_same($dash, signature_receipt_test_value($empty['html'], 'Contract'), 'left empty');
	pg_assert_same($dash, signature_receipt_test_value($kept['html'], 'Other papers'), 'another upload left empty');
	pg_assert_same('Ada Example', signature_receipt_test_value($kept['html'], 'Name'), 'a typed answer');
	pg_assert_same(null, signature_receipt_test_value($kept['html'], 'Office copy'), 'an office-use field stays out');
	pg_assert_same(1, substr_count($kept['html'], 'secret-address.png'), 'only the picture of the signature has an address');
}

// The fingerprint is the one taken before, whoever signed and whatever became
// of the file, and the receipt still says the document is unchanged.
function test_signature_receipt_keeps_the_fingerprint()
{
	foreach (array(array(7, 'ada', 60, array(60, 90)), array(7, '', 60, array(90)), array(0, '', 0, array(90))) as $case) {
		$result = signature_receipt_test_print($case[0], $case[1], $case[2], $case[3]);

		if ($result === null) {
			return;
		}

		pg_assert_same(SIGNATURE_RECEIPT_TEST_HASH, $result['hash']);
		pg_assert_same('Document unchanged', signature_receipt_test_value($result['html'], 'Document'));
		pg_assert_same('Record intact', signature_receipt_test_value($result['html'], 'Record seal'));
	}
}
