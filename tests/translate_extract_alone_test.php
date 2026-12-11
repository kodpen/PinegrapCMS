<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that includes/translate/extract.php works when it is the only
 * translate file a caller loads (the Studio Assistant's page words, the
 * tree search, the Workspace page text assistant): pg_tr_node_fields() on a
 * node with a worded attribute runs in a fresh process with nothing else
 * loaded, so a helper it needs from another translate file is loaded by
 * extract.php itself.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Runs pg_tr_node_fields() in a fresh PHP process that loads extract.php
// alone and returns its fields, or the process output on a failure.
function translate_extract_alone_fields($type, $props)
{
	if (!function_exists('shell_exec')) {
		return 'shell_exec is not available';
	}

	$code = 'define("PG_FUNCTIONS_DIR", ' . var_export(PG_FUNCTIONS_DIR, true) . ');'
		. 'require_once(PG_FUNCTIONS_DIR . "/includes/translate/extract.php");'
		. 'echo "@@RESULT@@" . json_encode(pg_tr_node_fields(' . var_export($type, true) . ', '
		. 'json_decode(' . var_export(json_encode($props), true) . ', true)));';

	$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($code) . ' 2>&1');
	$marker = strrpos($output, '@@RESULT@@');
	$decoded = ($marker === false) ? null : json_decode(substr($output, $marker + 10), true);

	return is_array($decoded) ? $decoded : substr($output, 0, 2000);
}

// An image's alt and a field's placeholder are texts of the node, with
// nothing but extract.php loaded.
function test_translate_extract_alone_reads_worded_attributes()
{
	$fields = translate_extract_alone_fields('element', array(
		'tag'    => 'img',
		'_attrs' => array(
			array('name' => 'alt', 'value' => 'Team photo'),
			array('name' => 'src', 'value' => '/files/team.jpg'),
		),
	));

	pg_assert_same(array(array('_attrs:alt', 'text')), $fields, 'image alt');

	$fields = translate_extract_alone_fields('element', array(
		'tag'    => 'input',
		'_attrs' => array(
			array('name' => 'type', 'value' => 'submit'),
			array('name' => 'placeholder', 'value' => 'Your name'),
			array('name' => 'value', 'value' => 'Send'),
		),
	));

	pg_assert_same(array(array('_attrs:placeholder', 'text'), array('_attrs:value', 'text')), $fields, 'submit input');
}
