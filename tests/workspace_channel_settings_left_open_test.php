<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a Channel settings window left open while somebody else changes
 * the channel: its save sends only what was changed in it (changedValues()
 * in assets/js/workspace.js).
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

function workspace_channel_settings_left_open_source()
{
	return str_replace("\r\n", "\n", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js'));
}

function test_channel_settings_send_what_changed_since_they_opened()
{
	$node = trim((string) @shell_exec('command -v node 2>/dev/null'));

	if ($node === '') {
		return;
	}

	$source = workspace_channel_settings_left_open_source();
	$from = strpos($source, '    function changedValues(opened, now) {');

	pg_assert_true($from !== false, 'the window compares its values with the ones it opened with');

	if ($from === false) {
		return;
	}

	$js = substr($source, $from, strpos($source, "\n    }\n", $from) + 7 - $from) . <<<'JS'

var opened = {name: 'Sales', topic: '', department_id: 0, customer_type: 'contact', customer_id: 4, watch: 1};
function was(over) { return changedValues(opened, Object.assign({}, opened, over)); }
console.log(JSON.stringify([was({}), was({name: 'Sales team'}), was({customer_id: 9}), was({customer_type: '', customer_id: 0}), was({watch: 0})]));
JS;
	$file = tempnam(sys_get_temp_dir(), 'pgcs');
	file_put_contents($file, $js);
	$out = json_decode((string) shell_exec(escapeshellarg($node) . ' ' . escapeshellarg($file) . ' 2>&1'), true);
	unlink($file);

	pg_assert_same(array(), $out[0], 'nothing changed: nothing is sent');
	pg_assert_same(array('name' => 'Sales team'), $out[1], 'a new name leaves the topic as it is stored');
	pg_assert_same(array('customer_id' => 9, 'customer_type' => 'contact'), $out[2], 'another customer goes with its type');
	pg_assert_same(array('customer_type' => '', 'customer_id' => 0), $out[3], 'the customer taken off');
	pg_assert_same(array('watch' => 0), $out[4], 'a switch turned off is a change');
}

function test_the_window_of_a_channel_keeps_the_values_it_opened_with()
{
	$source = workspace_channel_settings_left_open_source();

	pg_assert_contains('var opened = channel ? formValues() : null;', $source, 'read once, when the window opens');
	pg_assert_contains('var data = opened ? changedValues(opened, formValues()) : formValues();', $source, 'a new channel sends every value');
}
