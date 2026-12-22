<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the web address start box on the flow canvas
 * (assets/js/workspace_flow.js): the fields it reads, its address with
 * Copy and Renew, the Run button of a flow it starts and its icon in the
 * flow list.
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

// The source of a function of the canvas script, up to its closing brace at
// the module's indentation.
function workspace_flow_web_box_js($name)
{
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow.js'));
	$start = strpos($source, "\n    function " . $name . '(');

	if ($start === false) {
		return '';
	}

	$end = strpos($source, "\n    }\n", $start);

	return ($end === false) ? '' : substr($source, $start, $end - $start + 6);
}

// Run starts a flow by hand: a flow its web address, an event or a channel
// join starts is refused it by the server ("This flow is not started by
// hand"), so the button is not offered for it.
function test_workspace_flow_web_box_no_run_button()
{
	$src = workspace_flow_web_box_js('runnable');

	pg_assert_contains("(flow.start !== 'manual') && (flow.start !== 'time')", $src);
}

// A field name keeps the shape the server keeps (ws_flow_web_normalize()):
// a digit first is taken off as it is typed, not dropped with the field on
// save.
function test_workspace_flow_web_box_field_name_no_digit_first()
{
	$src = workspace_flow_web_box_js('webFields');

	pg_assert_contains(".replace(/^[0-9]+/, '')", $src);
	pg_assert_same(0, preg_match('/^[0-9]/', 'order_no'));
	pg_assert_same(array(), ws_flow_web_normalize(array('fields' => array(array('key' => '2nd', 'type' => 'text'))))['fields'], 'the server drops a digit first');
}

// The row of a field has three parts, not the constants' four: the name
// takes the room the value column would leave empty.
function test_workspace_flow_web_box_field_row_columns()
{
	pg_assert_contains("line.style.gridTemplateColumns = 'minmax(0, 1fr) 6.5rem auto';", workspace_flow_web_box_js('webFields'));
}

// The flow list draws the globe of the web box beside a flow it starts.
function test_workspace_flow_web_box_list_icon()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow.js');

	pg_assert_same(1, preg_match("/var START_BOXES = \\{[^}]*\\bweb: 'web'/", $source));
}

// The address has a Copy button, shown while there is an address.
function test_workspace_flow_web_box_address_copy()
{
	$src = workspace_flow_web_box_js('webAddressField');

	pg_assert_contains('K.copyText(url.value)', $src);
	pg_assert_contains('copy.hidden = !address;', $src, 'Copy only while there is an address');
}

// Renew asks in the workspace's own dialog, never the browser's confirm().
function test_workspace_flow_web_box_address_ask()
{
	$src = workspace_flow_web_box_js('webAddressField');

	pg_assert_contains("K.ask(t('fl_web_address_renew_confirm')", $src);
	pg_assert_same(false, strpos($src, 'window.confirm'), 'no browser confirm');
}
